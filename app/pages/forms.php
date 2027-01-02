<?php
/** النماذج: بناء نماذج كاملة (بديل نماذج جوجل) وردودها. الردود يراها مالك النموذج ومدير العملاء فقط. */
$wid = (int)ws('id');
$mgr = can('crm.manage') || is_ws_owner();
$me = (int)(current_user()['id'] ?? 0);
$id = is_scalar($_GET['id'] ?? '') ? (string)($_GET['id'] ?? '') : '';
// تنزيل ملف مرفوع في رد: لمالك النموذج أو مدير العملاء، أو لمن يحق له فتح العميل صاحب الرد
if (isset($_GET['file'])) {
    $fp = is_scalar($_GET['file']) ? (string)$_GET['file'] : '';
    if (!preg_match('#^(\d+)/([a-f0-9]{32}\.[a-z0-9]{2,5})$#', $fp, $m) || (int)$m[1] !== $wid || !is_file(UPLOADS_DIR . '/forms/' . $fp)) { http_response_code(404); exit(t('الملف غير موجود.')); }
    $row = frm_file_row($wid, $m[2]); $ok = $mgr;
    if (!$ok && $row) { $ff = frm_get($wid, (string)$row['form_id']); $ld = (int)$row['lead_id'] ? crm_lead((int)$row['lead_id']) : null; $ok = ($ff && frm_can_edit($ff)) || ($ld && crm_can_edit($ld)); }
    if (!$ok) { http_response_code(403); exit(t('ليس لديك صلاحية على هذا الملف.')); }
    $ext = pathinfo($m[2], PATHINFO_EXTENSION); $mime = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][$ext] ?? 'application/octet-stream';
    $nm = 'file.' . $ext; if ($row) foreach (json_decode((string)$row['answers'], true) ?: [] as $av) if (is_string($av) && strpos($av, $m[2]) !== false && ($x = mb_strpos($av, ' — ')) !== false) $nm = mb_substr($av, 0, $x);
    header('Content-Type: ' . $mime); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, no-store'); header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox"); header('Content-Length: ' . filesize(UPLOADS_DIR . '/forms/' . $fp));
    header('Content-Disposition: ' . ($mime !== 'application/octet-stream' ? 'inline' : 'attachment') . '; filename="file.' . $ext . "\"; filename*=UTF-8''" . rawurlencode($nm));
    readfile(UPLOADS_DIR . '/forms/' . $fp); exit;
}

/** صف الردود كما تعرضه الصفحة: الوقت بتوقيت الشركة، ورابط العميل لمن يحق له فتحه فقط */
$rowsJson = function (array $rows, array $cur) use ($wid, $mgr, $me) {
    $own = []; $ids = array_values(array_unique(array_filter(array_map(function ($r) { return (int)$r['lead_id']; }, $rows))));
    if ($ids) { $st = db()->prepare('SELECT id, owner_id FROM crm_leads WHERE workspace_id = ? AND id IN (' . implode(',', $ids) . ')'); $st->execute([$wid]); foreach ($st->fetchAll() as $l) $own[(int)$l['id']] = (int)$l['owner_id']; }
    return array_map(function ($r) use ($own, $mgr, $me, $cur) { $l = (int)$r['lead_id']; $see = isset($own[$l]) && ($mgr || !$own[$l] || $own[$l] === $me);
        $p = isset($own[$l]) ? null : frm_person($cur, $r['answers']);
        return ['id' => (int)$r['id'], 'at' => fmt_date((string)$r['created_at'], 'Y-m-d H:i'), 'lead' => $see ? url('crm_leads', ['lead' => $l]) : '', 'add' => $p && ($p['phone'] !== '' || $p['email'] !== '') ? 1 : 0, 'done' => (int)$r['done'], 'a' => (object)$r['answers']]; }, $rows);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $P = array_filter($_POST, 'is_scalar'); $a = (string)($P['action'] ?? ''); $ajax = !empty($P['_ajax']);
    $out = function (bool $ok, string $msg, string $to = '', array $more = []) use ($ajax) {
        if ($ajax) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); exit(json_encode(['ok' => $ok] + ($ok ? ['message' => $msg] : ['error' => $msg]) + $more, JSON_UNESCAPED_UNICODE)); }
        if ($msg !== '') flash($ok ? 'success' : 'error', $msg); redirect($to !== '' ? $to : url('forms'));
    };
    $tid = $a === 'save' ? $id : (string)($P['id'] ?? '');
    $find = function (array $l) use ($tid) { foreach ($l as $x) if ((string)$x['id'] === $tid) return frm_norm($x); return null; };
    $tgt = in_array($a, ['new', 'spam_ok', 'spam_del'], true) ? null : $find(in_array($a, ['restore', 'purge'], true) ? frm_deleted($wid) : frm_all($wid));
    if (in_array($a, ['spam_ok', 'spam_del'], true)) {
        $row = null; foreach (frm_spam_list($wid) as $x) if ((int)$x['id'] === (int)($P['id'] ?? 0)) $row = $x;
        if (!$row || !frm_spam_can($wid, $row)) $out(false, t('لم يعد هذا الرد في القائمة.'));
        try { if ($a === 'spam_ok') frm_spam_ok($wid, $row, !empty($P['force'])); else db()->prepare('DELETE FROM frm_spam WHERE id = ? AND workspace_id = ?')->execute([(int)$row['id'], $wid]); } catch (CrmException $e) { $out(false, $e->getMessage()); } catch (Throwable $e) { error_log('spam ok: ' . $e->getMessage()); $out(false, t('تعذّر الحفظ الآن. حاول مرة أخرى.')); }
        log_activity('form.update', note_list([note($a === 'spam_ok' ? 'مشتبه به نُقل إلى الردود' : 'مشتبه به حُذف'), ': ', (string)($row['d']['name'] ?? '') !== '' ? note_raw((string)$row['d']['name']) : note('بلا اسم')], '')); $out(true, $a === 'spam_ok' ? t('نُقل إلى الردود.') : t('حُذف.'));
    }
    if (!in_array($a, ['new', 'dup', 'save', 'delete', 'restore', 'purge', 'toggle', 'site', 'r_done', 'r_undone', 'r_del', 'r_restore', 'r_purge', 'r_lead', 'ver'], true)) $out(false, t('طلب غير صحيح.'));
    if ($a !== 'new' && !$tgt) $out(false, t('هذا النموذج غير موجود. ربما حُذف من نافذة أخرى.'));
    if (!in_array($a, ['new', 'dup'], true) && !frm_can_edit($tgt)) $out(false, t('ليس لديك صلاحية على هذا النموذج.'));
    if ($a === 'site' && !$mgr) $out(false, t('هذا الإجراء متاح لمدير العملاء فقط.'));
    if (in_array($a, ['purge', 'r_purge'], true) && !$mgr) $out(false, t('الحذف النهائي لمدير العملاء فقط.'));
    try {
        if ($a === 'new') {
            $tp = (string)($P['tpl'] ?? ''); foreach (frm_all($wid) as $x) if ((string)($x['tpl'] ?? '') === $tp && (int)($x['owner'] ?? 0) === $me && (int)($x['rev'] ?? 0) === 1 && time() - (int)($x['created'] ?? 0) < 10) redirect(url('forms', ['id' => $x['id']])); // ضغطتان متتاليتان لا تنشئان نموذجين
            // يبدأ متوقفًا (new)، ويستقبل الردود من أول حفظ
            $T = frm_templates(); if (!isset($T[$tp])) $tp = '';
            $f = frm_put($wid, ['owner' => $me, 'title' => $tp === '' ? t('نموذج بدون عنوان') : $T[$tp][0], 'q' => $T[$tp][1], 'on' => 0, 'new' => 1, 'tpl' => $tp] + ($tp === 'rate' ? ['contact' => 'opt', 'thanks' => t('شكرًا لتقييمك.')] : []));
            log_activity('form.create', $f['title']); redirect(url('forms', ['id' => $f['id']]));
        }
        if ($a === 'dup') {
            $src = $tgt; unset($src['id'], $src['rev']); $src['title'] = mb_substr(t('نسخة من %s', $src['title']), 0, 150); $src['created'] = time(); $src['owner'] = $me; $src['on'] = 0; $src['new'] = 1; if ((string)$src['close_at'] !== '' && $src['close_at'] < gmdate('Y-m-d')) $src['close_at'] = '';
            $f = frm_put($wid, $src); log_activity('form.create', $f['title']); flash('success', t('تم نسخ النموذج.')); redirect(url('forms', ['id' => $f['id']]));
        }
        if ($a === 'delete') { frm_delete($wid, $tid); log_activity('form.delete', $tgt['title']); $out(true, t('حُذف النموذج «%s»، ويمكنك استعادته من النماذج المحذوفة.', $tgt['title'])); }
        if ($a === 'site') { save_setting('frm_site_' . $wid, $tid); log_activity('form.update', $tgt['title']); $out(true, t('رابط الموقع يفتح الآن النموذج «%s».', $tgt['title'])); }
        if ($a === 'restore') { if (!frm_restore($wid, $tid)) $out(false, t('حذف زميل هذا النموذج نهائيًا قبل استعادته.')); log_activity('form.restore', $tgt['title']); $out(true, t('استُعيد النموذج «%s» مع ردوده.', $tgt['title'])); }
        if ($a === 'purge') { $n = frm_purge($wid, $tid); if ($n === null) $out(false, t('لم يُحذف شيء، فقد استعاد زميل هذا النموذج أو حذفه قبلك.')); log_activity('form.purge', $tgt['title'] . ' (' . $n . ')'); $out(true, t('حُذف النموذج نهائيًا مع %s من ردوده.', $n)); }
        if ($a === 'toggle') { if (empty($tgt['on']) && empty($tgt['q'])) $out(false, t('أضف سؤالًا واحدًا على الأقل، أو أوقف استقبال الردود.')); $tgt['on'] = empty($tgt['on']) ? 1 : 0; unset($tgt['new']); frm_put($wid, $tgt, (int)$tgt['rev']); log_activity('form.update', $tgt['title']); $out(true, $tgt['on'] ? t('عاد النموذج «%s» لاستقبال الردود.', $tgt['title']) : t('توقف النموذج «%s» عن استقبال الردود.', $tgt['title'])); }
        // إجراءات الردود: رد واحد أو المحدد (حتى 500)
        if (strpos($a, 'r_') === 0) {
            $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($P['ids'] ?? '')))))), 0, 500); if (!$ids) $out(false, t('لم تحدد أي رد.')); frm_db(); $in = implode(',', $ids);
            if ($a === 'r_lead') { $c = ['new' => 0, 'link' => 0, 'none' => 0, 'had' => 0]; foreach ($ids as $x) $c[frm_to_lead($wid, $tgt, $x)]++; $n = $c['new'] + $c['link'];
                $m = array_filter([$c['new'] ? t('أُضيف إلى العملاء: %s', $c['new']) : '', $c['link'] ? t('رُبط بعميل مسجّل من قبل: %s', $c['link']) : '', $c['had'] ? t('مسجّل في العملاء من قبل: %s', $c['had']) : '', $c['none'] ? t('بلا رقم أو بريد صالح: %s', $c['none']) : '']); if ($n) log_activity('form.update', act_line((string)$tgt['title'], note('أُضيف إلى العملاء: %s', $n))); $out($n > 0, implode('. ', $m) . '.', '', ['n' => $n]); }
            if ($a === 'r_purge') { $q = db()->prepare("SELECT id FROM frm_responses WHERE workspace_id = ? AND form_id = ? AND id IN ($in)"); $q->execute([$wid, $tid]); $n = frm_resp_purge($wid, $q->fetchAll(PDO::FETCH_COLUMN)); }
            else { $q = db()->prepare('UPDATE frm_responses SET ' . ['r_done' => 'done = 1', 'r_undone' => 'done = 0', 'r_del' => 'deleted_at = NOW()', 'r_restore' => 'deleted_at = NULL'][$a] . " WHERE workspace_id = ? AND form_id = ? AND id IN ($in) AND deleted_at IS " . ($a === 'r_restore' ? 'NOT NULL' : 'NULL')); $q->execute([$wid, $tid]); $n = $q->rowCount(); }
            $m = ['r_done' => 'عُلّم «تمت معالجته»: %s', 'r_undone' => 'أُعيد إلى «بلا معالجة»: %s', 'r_del' => 'حُذف من الردود: %s', 'r_restore' => 'استُعيد من الردود: %s', 'r_purge' => 'حُذف نهائيًا من الردود: %s'][$a]; if ($n && $a !== 'r_done' && $a !== 'r_undone') log_activity($a === 'r_purge' ? 'form.purge' : 'form.update', act_line((string)$tgt['title'], note($m, $n)));
            $out(true, $n || in_array($a, ['r_done', 'r_undone'], true) ? t($m, $n ?: count($ids)) : t('لم يتغير شيء. ربما سبقك زميل إلى هذا الرد.'), '', ['n' => $n]);
        }
        if ($a === 'ver') {
            $v = null; foreach (frm_revs($wid, $tid) as $x) if ((int)$x['id'] === (int)($P['ver'] ?? 0)) $v = $x; if (!$v) $out(false, t('هذه النسخة لم تعد محفوظة.'));
            $n = array_diff_key((array)$v['d'], array_flip(['id', 'on', 'new', 'owner', 'created', 'rev'])) + $tgt; if (!frm_norm($n)['q']) $n['on'] = 0; $f = frm_put($wid, $n, (int)($P['rev'] ?? -1));
            log_activity('form.update', act_line((string)$f['title'], note('استعادة نسخة %s', fmt_date((string)$v['created_at'], 'd/m/Y H:i')))); $out(true, t('استُعيدت النسخة. النسخة التي كانت قبلها محفوظة في القائمة نفسها.'));
        }
        // حفظ المحرر
        $f = $tgt; $back = url('forms', ['id' => $tid]);
        $q = json_decode((string)($P['questions'] ?? ''), true);
        if (!is_array($q)) $out(false, t('لم تصل الأسئلة كاملة، فلم يُحفظ شيء. حاول مرة أخرى.'), $back);
        if (count($q) > 40) $out(false, t('الحد الأقصى 40 سؤالًا في النموذج الواحد. احذف %s منها ثم احفظ.', count($q) - 40), $back);
        foreach ($q as $i => $x) if (is_array($x) && (!is_scalar($x['q'] ?? '') || in_array(trim((string)($x['q'] ?? '')), ['', t('سؤال بدون عنوان'), 'سؤال بدون عنوان', 'Untitled question'], true))) $out(false, t('اكتب نص السؤال رقم %s ثم احفظ.', $i + 1), $back, ['badQ' => $i]);
        $ns = 0; foreach ($q as $x) { if (!is_array($x)) $out(false, t('طلب غير صحيح.'), $back);
            if (in_array($x['t'] ?? '', ['choice', 'multi', 'select'], true) && !array_filter(array_map(function ($v) { return is_scalar($v) ? trim((string)$v) : ''; }, (array)($x['o'] ?? [])), 'strlen')) $out(false, t('أضف خيارًا واحدًا على الأقل في السؤال: %s', mb_substr((string)($x['q'] ?? ''), 0, 80)), $back);
            if (($x['t'] ?? '') === 'slot') { if ($ns++) $out(false, t('يكفي سؤال موعد واحد في النموذج.'), $back); $b = frm_slot_cfg($x); if (strtotime('2000-01-01 ' . $b['from'] . ' +' . $b['len'] . ' minutes') > strtotime('2000-01-01 ' . $b['to'])) $out(false, t('في سؤال الموعد: وقت النهاية يجب أن يكون بعد البداية بمدة موعد واحد على الأقل.'), $back); } }
        if ($ns && empty($P['lead'])) $out(false, t('حجز الموعد يحتاج تفعيل «إضافة المُرسِل إلى العملاء».'), $back);
        $f['title'] = mb_substr(trim((string)($P['title'] ?? '')), 0, 150) ?: t('نموذج بدون عنوان');
        $f['desc'] = mb_substr(trim((string)($P['desc'] ?? '')), 0, 1500); $f['thanks'] = mb_substr(trim((string)($P['thanks'] ?? '')), 0, 500);
        $f['color'] = (string)($P['color'] ?? '#078248'); $f['on'] = !empty($P['on']) ? 1 : 0; $f['lead'] = !empty($P['lead']) ? 1 : 0; $f['nt'] = array_values(array_intersect(array_map('intval', array_filter((array)($_POST['nt'] ?? []), 'is_scalar')), array_map('intval', array_column(crm_members(), 'id'))));
        if ($mgr && isset($P['owner'])) { $ow = (int)$P['owner']; if ($ow && !isset(frm_user_names()[$ow])) $out(false, t('هذا الشخص لم يعد عضوًا في الفريق.'), $back); $f['owner'] = $ow; }
        $lm = strtr(trim((string)($P['limit'] ?? '')), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٬' => '', ',' => '']); if ($lm !== '' && (!ctype_digit($lm) || (int)$lm > 100000)) $out(false, t('أقصى عدد للردود: اكتب عددًا صحيحًا من 0 إلى 100000.'), $back); $f['limit'] = (int)$lm; foreach (['nm', 'cf'] as $k) $f[$k] = !empty($P[$k]) ? 1 : 0;
        if ($f['nm'] && !$f['nt']) $out(false, t('اختر من يصله التنبيه أولًا، ثم فعّل «بريد عند وصول رد».'), $back);
        $cl = (string)($P['close_at'] ?? ''); if ($cl !== '' && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $cl, $dm) || !checkdate((int)$dm[2], (int)$dm[3], (int)$dm[1]))) $out(false, t('تاريخ الإغلاق غير صحيح.'), $back); $f['close_at'] = $cl;
        $new = !empty($f['new']); if ($new && $q) { $f['on'] = 1; unset($f['new']); }
        if (!$q && $f['on']) { if (empty($f['new'])) $out(false, t('أضف سؤالًا واحدًا على الأقل، أو أوقف استقبال الردود.'), $back); $f['on'] = 0; }
        $f['q'] = $q; $f = frm_put($wid, $f, empty($P['force']) ? (int)($P['rev'] ?? 0) : null); $df = frm_changes($tgt, $f, frm_user_names()); log_activity('form.update', $df !== '' ? act_line((string)$f['title'], $df) : (string)$f['title']);
        $warn = !$q ? t('النموذج مسودة: أضف سؤالًا واحدًا على الأقل ليبدأ استقبال الردود.') : ($f['on'] ? frm_closed_reason($wid, $f) : '');
        $out(true, $new && $f['on'] ? t('حُفظ النموذج، وبدأ استقبال الردود.') : t('تم حفظ النموذج.'), $back, ['live' => $new && $f['on'] ? 1 : 0, 'rev' => (int)$f['rev'], 'q' => $f['q'], 'warn' => $warn]);
    } catch (CrmException $e) { $out(false, $e->getMessage(), $a === 'save' ? url('forms', ['id' => $tid]) : '', ['conflict' => $e->getCode() === 409]); }
    catch (Throwable $e) { error_log('forms ' . $a . ': ' . $e->getMessage()); $out(false, t('تعذّر الحفظ الآن. حاول مرة أخرى.'), $a === 'save' ? url('forms', ['id' => $tid]) : ''); }
}

$cur = $id !== '' ? frm_get($wid, $id) : null;
if ($id !== '' && !$cur) { flash('error', t('هذا النموذج غير موجود.')); redirect(url('forms')); }
$edit = $cur ? frm_can_edit($cur) : false;
if ($cur && !$edit) { flash('error', t('هذا النموذج لزميل آخر. يمكنك فتح رابطه أو نسخه.')); redirect(url('forms')); }
// الردود: القائمة والملخص يُطلبان عند فتح التبويب، والبحث والتصفية على كل الردود
$flt = frm_flt(array_filter($_GET, 'is_scalar')); $aj = is_scalar($_GET['ajax'] ?? '') ? (string)($_GET['ajax'] ?? '') : '';
if ($cur && in_array($aj, ['rows', 'sum', 'ans'], true)) {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); sess_pause();
    try { if ($aj === 'rows') { $bf = max(0, (int)($_GET['before'] ?? 0)); $rs = []; frm_scan($wid, $id, $flt, function ($r) use (&$rs) { $rs[] = $r; return count($rs) <= 100; }, $bf, $flt['q'] === '' ? 101 : 1000); $o = ['rows' => $rowsJson(array_slice($rs, 0, 100), $cur), 'more' => count($rs) > 100] + ($bf ? [] : ['total' => frm_found($wid, $id, $flt)]); }
        elseif ($aj === 'sum') $o = frm_sum($wid, $cur, $flt); else $o = frm_sum($wid, $cur, $flt, 500, (int)($_GET['i'] ?? 0)); $o = ['ok' => true] + $o; }
    catch (Throwable $e) { error_log('forms ajax: ' . $e->getMessage()); http_response_code(500); $o = ['ok' => false]; }
    exit(json_encode($o, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}
// تصدير CSV بالتصفية نفسها (على دفعات، بلا حد)
if ($cur && ($_GET['export'] ?? '') === 'csv') {
    log_activity('form.export', $cur['title'] . ($flt['from'] . $flt['to'] !== '' ? ' (' . ($flt['from'] ?: '…') . ' - ' . ($flt['to'] ?: '…') . ')' : '')); @set_time_limit(120); $cols = []; $bf = 0;
    foreach ($cur['q'] as $qq) $cols[$qq['q']] = 1; while ($rows = frm_responses($wid, $id, 2000, $bf, $flt)) { foreach ($rows as $r) foreach (array_keys($r['answers']) as $k) $cols[$k] = 1; $bf = (int)end($rows)['id']; } $cols = array_map('strval', array_keys($cols));
    $fn = trim((string)preg_replace('/[^\p{L}\p{N}_-]+/u', '-', $cur['title']), '-') ?: 'form';
    header('Content-Type: text/csv; charset=utf-8'); header('Cache-Control: private, no-store'); header('Content-Disposition: attachment; filename="form.csv"; filename*=UTF-8\'\'' . rawurlencode($fn . '-' . fmt_date(gmdate('c'), 'Y-m-d') . '.csv'));
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); fputcsv($o, csv_safe(array_merge([t('التاريخ')], $cols))); $bf = 0;
    while ($rows = frm_responses($wid, $id, 2000, $bf, $flt)) { foreach ($rows as $r) { $line = [fmt_date((string)$r['created_at'], 'Y-m-d H:i')]; foreach ($cols as $c) $line[] = (string)($r['answers'][$c] ?? ''); fputcsv($o, csv_safe($line)); } $bf = (int)end($rows)['id']; }
    fclose($o); exit;
}

$forms = frm_all($wid); usort($forms, function ($a, $b) { return (int)($b['updated'] ?? 0) <=> (int)($a['updated'] ?? 0); });
$gone = $cur ? [] : array_values(array_filter(frm_deleted($wid), function ($f) { return frm_can_edit(frm_norm($f)); }));
$counts = frm_counts($wid); $site = $cur ? '' : frm_site_id($wid); $names = frm_user_names(); $st4 = null; $spam = $cur ? [] : array_values(array_filter(frm_spam_list($wid), function ($r) use ($wid) { return frm_spam_can($wid, $r); }));
if ($cur) {
    $tz = new DateTimeZone(site_timezone()); $now = new DateTime('now', $tz); $days = [];
    for ($i = 13; $i >= 0; $i--) $days[(clone $now)->modify("-$i days")->format('Y-m-d')] = 0;
    $q = db()->prepare('SELECT COUNT(*) n, SUM(IF(lead_id IS NULL, 0, 1)) l FROM frm_responses WHERE workspace_id = ? AND form_id = ? AND deleted_at IS NULL'); $q->execute([$wid, $id]); $tt = $q->fetch() ?: [];
    $q = db()->prepare('SELECT created_at FROM frm_responses WHERE workspace_id = ? AND form_id = ? AND deleted_at IS NULL AND created_at >= ?'); $q->execute([$wid, $id, gmdate('Y-m-d H:i:s', time() - 15 * 86400)]);
    while (($c = $q->fetchColumn()) !== false) { $dk = fmt_date((string)$c, 'Y-m-d'); if (isset($days[$dk])) $days[$dk]++; }
    $st4 = ['n' => (int)($tt['n'] ?? 0), 'l' => (int)($tt['l'] ?? 0), 'today' => end($days), 'w' => array_sum(array_slice($days, -7)), 'days' => $days]; $q = db()->prepare('SELECT 1 FROM frm_responses WHERE workspace_id = ? AND form_id = ? AND deleted_at IS NOT NULL LIMIT 1'); $q->execute([$wid, $id]); $st4['del'] = (bool)$q->fetchColumn();
}

render(t('النماذج'), 'forms', function () use ($site, $forms, $gone, $cur, $spam, $st4, $counts, $mgr, $wid, $names, $me) {
    $IC = function ($n) { return ui_icon($n, 'w-4 h-4'); };
    $TYPES = ['name' => t('الاسم'), 'phone' => t('رقم الجوال'), 'slot' => t('موعد'), 'text' => t('إجابة قصيرة'), 'para' => t('فقرة'), 'choice' => t('اختيار من متعدد'), 'multi' => t('مربعات اختيار'), 'select' => t('قائمة منسدلة'), 'bool' => t('نعم / لا'), 'number' => t('قيمة رقمية'), 'date' => t('تاريخ'), 'email' => t('بريد إلكتروني'), 'file' => t('رفع ملف')];
    if ($cur) echo '<i hidden data-last="' . e((string)($cur['title'] ?? '') ?: t('نموذج')) . '" data-last-u="' . e(url('forms', ['id' => (string)$cur['id']])) . '" data-last-g="form"></i>';
    if (!$cur): ?>
  <header class="ui-head">
    <div><p><?= e(t('أنشئ نماذج بأي أسئلة، وشارك رابطها، واستقبل الردود هنا وفي سجل العملاء.')) ?></p></div>
    <?php pa_start(); ?><form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="new"><details class="fm-more"><summary class="btn-primary"><?= $IC('plus') ?> <?= e(t('نموذج جديد')) ?></summary><div class="fm-menu"><?php foreach (frm_templates() as $tk => $tv): ?><button class="fm-mi" name="tpl" value="<?= e($tk) ?>"><?= e($tv[0]) ?></button><?php endforeach; ?></div></details></form><?php pa_end(); ?>
  </header>
  <?php if (!$forms): ?><div class="ds-state"><span class="ds-state-ico"><?= ui_icon('file', 'w-6 h-6') ?></span><b class="ds-state-title"><?= e(t('لا توجد نماذج بعد')) ?></b><p class="ds-state-text"><?= e(t('ابدأ نموذجًا فارغًا وأضف أسئلتك: استبيان، تسجيل فعالية، طلب عرض سعر، حجز موعد، أو أي استخدام آخر.')) ?></p><form method="post" data-no-ajax class="ds-state-actions"><?= csrf_field() ?><input type="hidden" name="action" value="new"><button class="btn-primary"><?= $IC('plus') ?> <?= e(t('نموذج جديد')) ?></button></form></div><?php endif; ?>
  <?php $spN = count($spam); if ($spN): ?><p class="text-sm mb-3"><a href="#fm-spam" class="link inline-flex items-center gap-1.5" id="fm-spl"><?= ui_icon('alert', 'w-4 h-4') ?><?= e(t('ردود مشتبه بها تنتظر مراجعتك: %s', $spN)) ?></a></p><script<?= csp_nz() ?>>document.getElementById('fm-spl').addEventListener('click', function () { var d = document.getElementById('fm-spam'); if (d) d.open = true; });</script><?php endif; ?>
  <?php if (count($forms) > 6): ?><div class="sl-fbar"><label class="mk-search"><?= ui_icon('search', 'w-4 h-4') ?><input type="search" id="fm-find" aria-label="<?= e(t('ابحث باسم النموذج أو المالك')) ?>" placeholder="<?= e(t('ابحث باسم النموذج أو المالك')) ?>"></label><span class="text-xs text-ink-500" id="fm-fn" role="status"><?= e(t('عدد النماذج: %s', count($forms))) ?></span></div>
  <div class="ds-state" id="fm-none" hidden><b class="ds-state-title"><?= e(t('لا توجد نتائج مطابقة.')) ?></b><div class="ds-state-actions"><button type="button" class="btn-ghost" id="fm-clr"><?= e(t('مسح البحث')) ?></button></div></div><?php endif; ?>
  <div class="fm-grid">
    <?php foreach ($forms as $f): $f = frm_norm($f); $u = frm_url($wid, $f['id']); $ce = frm_can_edit($f); $on = (string)($names[(int)$f['owner']] ?? ''); $cr = empty($f['q']) ? t('أضف سؤالًا واحدًا على الأقل ليستقبل النموذج الردود.') : frm_closed_reason($wid, $f); $go = $ce ? url('forms', ['id' => $f['id']]) : $u; $nw = $ce ? '' : ' target="_blank" rel="noopener"'; ?>
    <div class="fm-card" data-q="<?= e(mb_strtolower($f['title'] . ' ' . $on)) ?>">
      <a class="fm-cover" href="<?= e($go) ?>"<?= $nw ?> style="--fc:<?= e($f['color']) ?>"><b dir="auto"><?= e($f['title']) ?></b><span><?= e(t('عدد الأسئلة: %s', count($f['q']))) ?></span></a>
      <div class="fm-meta">
        <span class="fm-st <?= $cr === '' ? 'on' : '' ?>"<?= $cr !== '' ? ' title="' . e($cr) . '"' : '' ?>><i></i><?= e($cr === '' ? t('يستقبل الردود') : ($f['on'] ? t('مغلق') : (!empty($f['new']) ? t('مسودة') : t('متوقف')))) ?></span>
        <?php if ($f['id'] === $site): ?><span class="badge" title="<?= e(t('يفتحه رابط الموقع الذي لا يحدد نموذجًا')) ?>"><?= e(t('نموذج الموقع')) ?></span><?php endif; ?>
        <?php if ($ce): ?><a class="fm-n sl-n" href="<?= e($go) ?>#fm-res"><small><?= e(t('الردود')) ?></small> <?= number_format((int)($counts[$f['id']] ?? 0)) ?></a><?php else: ?><span class="fm-n"><small><?= e(t('الردود')) ?></small> <?= number_format((int)($counts[$f['id']] ?? 0)) ?></span><?php endif; ?>
      </div>
      <div class="fm-own"><span class="fm-qr" data-qr="<?= e($u) ?>" role="img" aria-label="<?= e(t('رمز QR لنموذج %s', $f['title'])) ?>"></span><div><small><?= e(t('المالك')) ?></small><b><?= e($on !== '' ? $on : t('غير محدد')) ?></b><small><?= e(t('آخر تعديل: %s', fmt_date(gmdate('c', (int)$f['updated']), 'd/m/Y'))) ?></small></div></div>
      <div class="fm-acts">
        <?php if ($ce): ?><a class="btn-ghost !py-1 !text-xs" href="<?= e($go) ?>"><?= e(t('تعديل')) ?></a><?php endif; ?>
        <button type="button" class="btn-ghost !py-1 !text-xs" data-copy="<?= e($u) ?>"><?= e(t('نسخ الرابط')) ?></button>
        <details class="fm-more"><summary class="btn-ghost !py-1 !px-2" aria-label="<?= e(t('المزيد من الإجراءات على «%s»', $f['title'])) ?>"><?= $IC('dots') ?></summary><div class="fm-menu">
        <a class="fm-mi" href="<?= e($u) ?>" target="_blank" rel="noopener"><?= e(t('فتح')) ?></a>
        <form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="dup"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="fm-mi"><?= e(t('إنشاء نسخة')) ?></button></form>
        <?php if ($ce): ?><form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="fm-mi"><?= e($f['on'] ? t('إيقاف الاستقبال') : t('تشغيل الاستقبال')) ?></button></form>
        <?php if ($mgr && $f['id'] !== $site): ?><form method="post" data-no-ajax data-confirm="<?= e(t('سيفتح رابط الموقع النموذج «%s» بدل النموذج الحالي. هل تريد المتابعة؟', $f['title'])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="site"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="fm-mi"><?= e(t('اجعله نموذج الموقع')) ?></button></form><?php endif; ?>
        <form method="post" data-no-ajax data-confirm-danger data-confirm="<?= e(t('حذف النموذج «%s»؟ رابطه يتوقف فورًا، وتبقى ردوده محفوظة ويمكنك استعادته.', $f['title']) . ($f['id'] === $site ? ' ' . t('وهو نموذج الموقع، فيتوقف في موقعك أيضًا حتى تختار غيره.') : '')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="fm-mi fm-del"><?= e(t('حذف')) ?></button></form><?php endif; ?>
        </div></details>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <script<?= csp_nz() ?>>document.addEventListener('click', function (e) { document.querySelectorAll('.fm-more[open]').forEach(function (d) { if (!d.contains(e.target)) d.open = false; }); }); document.addEventListener('keydown', function (e) { if (e.key === 'Escape') document.querySelectorAll('.fm-more[open]').forEach(function (d) { d.open = false; d.firstElementChild.focus(); }); });</script>
  <?php $sp = $spam; if ($sp): $ttl = array_column($forms, 'title', 'id'); $full = []; foreach ($forms as $x) if ((int)($x['limit'] ?? 0) > 0 && (int)($counts[$x['id']] ?? 0) >= (int)$x['limit']) $full[$x['id']] = 1; ?><details class="card p-4 mt-5" id="fm-spam"><summary class="cursor-pointer font-semibold text-sm"><?= e(t('ردود مشتبه بها (%s)', count($sp))) ?></summary>
    <p class="text-xs text-ink-500 mt-2"><?= e(t('امتلأت فيها خانة مخفية لا يراها الزائر، وقد تملؤها إضافة في متصفحه. لم يُنشأ منها عميل ولم يُحجز موعد، وتُحذف بعد 30 يومًا.')) ?></p>
    <ul class="mt-3 space-y-3"><?php foreach ($sp as $r): $d = $r['d']; ?><li class="flex flex-wrap items-start gap-2 text-sm border-t border-ink-100 pt-3"><div class="flex-1 min-w-0" style="flex-basis:220px"><b dir="auto"><?= e($d['name'] ?? '') ?: e(t('بلا اسم')) ?></b> <small class="text-ink-500"><?= e((string)$r['form_id'] === '' ? t('حجز موعد') : (string)($ttl[$r['form_id']] ?? t('نموذج محذوف'))) ?> · <?= e(fmt_date((string)$r['created_at'], 'd/m/Y H:i')) ?></small>
      <div class="text-xs text-ink-600 break-words"><?php $ln = array_filter([empty($d['a']) ? trim(($d['phone'] ?? '') . ' ' . ($d['email'] ?? '')) : '', !empty($d['slot']) ? t('الموعد المطلوب: %s', $d['slot']) : '', $d['note'] ?? '']); foreach ((array)($d['a'] ?? []) as $q => $v) $ln[] = $q . ': ' . $v; foreach ($ln as $x) echo '<div><bdi>' . e(mb_substr((string)$x, 0, 300)) . '</bdi></div>'; ?></div></div>
      <?php foreach (['spam_ok' => t('ليس مزعجًا'), 'spam_del' => t('حذف')] as $k => $l): $fu = $k === 'spam_ok' && isset($full[$r['form_id']]); ?><form method="post" data-no-ajax<?= $k === 'spam_del' ? ' data-confirm-danger data-confirm="' . e(t('حذف هذا الرد نهائيًا؟ لا يمكن التراجع.')) . '"' : ($fu ? ' data-confirm="' . e(t('اكتمل العدد المحدد لردود هذا النموذج. هل تضيف هذا الرد فوق العدد؟')) . '"' : '') ?>><?php if ($fu): ?><input type="hidden" name="force" value="1"><?php endif; ?><?= csrf_field() ?><input type="hidden" name="action" value="<?= $k ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn-ghost !py-1 !text-xs"><?= e($l) ?></button></form><?php endforeach; ?></li><?php endforeach; ?></ul></details><?php endif; ?>
  <?php if ($gone): ?><details class="card p-4 mt-5"><summary class="cursor-pointer font-semibold text-sm"><?= e(t('النماذج المحذوفة (%s)', count($gone))) ?></summary>
    <ul class="mt-3 space-y-2"><?php foreach ($gone as $f): $f = frm_norm($f); ?><li class="flex flex-wrap items-center gap-2 text-sm"><b dir="auto" class="me-auto"><?= e($f['title']) ?> <small class="font-normal text-ink-500"><?= e(t('الردود: %s', (int)($counts[$f['id']] ?? 0))) ?></small></b>
      <form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="btn-ghost !py-1 !text-xs"><?= e(t('استعادة')) ?></button></form>
      <?php if ($mgr): ?><form method="post" data-no-ajax data-confirm-danger data-confirm="<?= e(t('حذف «%s» نهائيًا مع كل ردوده وملفاته؟ لا يمكن التراجع.', $f['title'])) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="purge"><input type="hidden" name="id" value="<?= e($f['id']) ?>"><button class="btn-ghost !py-1 !text-xs !text-red-600"><?= e(t('حذف نهائي')) ?></button></form><?php endif; ?></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php else: $f = $cur; $u = frm_url($wid, $f['id']); ?>
  <form method="post" id="fm-ed" class="fm-ed" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="rev" id="fm-rev" value="<?= (int)$f['rev'] ?>"><input type="hidden" name="questions" id="fm-q" value="<?= e(json_encode($f['q'], JSON_UNESCAPED_UNICODE)) ?>">
  <header class="ui-head">
    <div><h2 dir="auto" id="fm-h1"><?= e($f['title']) ?></h2><p><a class="link sl-tap" href="<?= e(url('forms')) ?>"><?= e(t('كل النماذج')) ?></a> <span class="fm-saved" id="fm-saved" role="status" aria-live="polite"></span></p></div>
    <div class="flex flex-wrap gap-2"><button type="button" class="btn-ghost" data-copy="<?= e($u) ?>"><?= e(t('نسخ الرابط')) ?></button>
    <a class="btn-ghost" href="<?= e($u) ?>" target="_blank" rel="noopener"><?= e(t('معاينة')) ?></a>
    <button class="btn-primary" id="fm-save"><?= e(t('حفظ')) ?></button></div>
  </header>
  <nav class="ui-tabs fm-nav" role="tablist" aria-label="<?= e(t('أقسام النموذج')) ?>"><?php foreach (['fm-qs' => t('الأسئلة'), 'fm-set' => t('الإعدادات'), 'fm-res' => t('الردود') . ' (' . number_format($st4['n']) . ')'] as $tk => $tl): ?><button type="button" role="tab" id="tab-<?= $tk ?>" data-tab="<?= $tk ?>" aria-controls="<?= $tk ?>" aria-selected="<?= $tk === 'fm-qs' ? 'true' : 'false' ?>"><?= e($tl) ?></button><?php endforeach; ?></nav>
  <div class="fm-layout">
    <div class="fm-col">
      <div class="fm-head" style="--fc:<?= e($f['color']) ?>">
        <input name="title" class="fm-title" dir="auto" aria-label="<?= e(t('عنوان النموذج')) ?>" maxlength="150" value="<?= e($f['title']) ?>" placeholder="<?= e(t('عنوان النموذج')) ?>">
        <textarea name="desc" class="fm-desc" dir="auto" aria-label="<?= e(t('وصف النموذج (اختياري)')) ?>" rows="2" maxlength="1500" placeholder="<?= e(t('وصف النموذج (اختياري)')) ?>"><?= e($f['desc']) ?></textarea>
      </div>
      <div id="fm-qs" class="fm-qs" role="tabpanel" aria-labelledby="tab-fm-qs"></div>
      <div class="fm-addrow" role="group" aria-label="<?= e(t('إضافة سؤال')) ?>"><?php foreach (['name', 'phone', 'slot', 'choice', 'text', 'bool', 'multi', 'select', 'para', 'number', 'date', 'email', 'file'] as $tk): $pre = in_array($tk, ['name', 'phone', 'slot'], true); ?><button type="button" data-add="<?= $tk ?>"<?= $pre ? ' class="fm-pre" title="' . e(t('سؤال جاهز بإعداد مسبق')) . '"' : '' ?>><?= $IC('plus') ?> <?= e($TYPES[$tk]) ?></button><?php endforeach; ?></div>

      <section id="fm-set" class="fs-wrap" role="tabpanel" aria-labelledby="tab-fm-set" hidden>
        <?php $isMgr = can('crm.manage') || is_ws_owner(); $own = (string)($names[(int)$f['owner']] ?? '');
          $SV = function ($d) { return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . $d . '</svg>'; };
          $sw = function ($n, $on, $title, $hint) { return '<label class="fs-tg"><span class="fs-tgt"><b>' . e($title) . '</b><small>' . e($hint) . '</small></span><input type="checkbox" name="' . $n . '" value="1"' . ($on ? ' checked' : '') . '><i></i></label>'; }; ?>
        <div class="fs-card fs-share">
          <div class="fs-qr"><span class="fm-qr fm-qr-lg" data-qr="<?= e($u) ?>" role="img" aria-label="<?= e(t('رمز QR للنموذج')) ?>"></span></div>
          <div class="fs-sh">
            <div class="fs-hd"><span class="fs-ic"><?= $SV('<path d="M10 14a4 4 0 005.7 0l3-3a4 4 0 00-5.7-5.7l-1 1M14 10a4 4 0 00-5.7 0l-3 3a4 4 0 005.7 5.7l1-1"/>') ?></span><div><b><?= e(t('المشاركة')) ?></b><small><?= e(t('شارك الرابط أو اطبع رمز QR ليصل الناس إلى النموذج مباشرة.')) ?></small></div>
              <span class="fs-pill <?= $f['on'] ? 'on' : '' ?>" data-on="<?= e(t('يستقبل الردود')) ?>" data-off="<?= e(t('متوقف')) ?>"><i></i><span><?= e($f['on'] ? t('يستقبل الردود') : t('متوقف')) ?></span></span></div>
            <div class="fs-url"><code dir="ltr"><?= e($u) ?></code><button type="button" class="fs-btn fs-pri" data-copy="<?= e($u) ?>"><?= e(t('نسخ الرابط')) ?></button></div>
            <div class="fs-acts"><button type="button" class="fs-btn" data-qrdl="<?= e($f['title']) ?>"><?= e(t('تنزيل QR')) ?></button><a class="fs-btn" href="<?= e($u) ?>" target="_blank" rel="noopener"><?= e(t('فتح النموذج')) ?></a>
              <a class="fs-btn" href="https://wa.me/?text=<?= rawurlencode($f['title'] . ' ' . $u) ?>" target="_blank" rel="noopener"><?= e(t('مشاركة عبر واتساب')) ?></a>
              <button type="button" class="fs-btn" data-copy="<?= e('<iframe src="' . e($u) . '" title="' . e($f['title']) . '" style="width:100%;height:720px;border:0" loading="lazy"></iframe>') ?>"><?= e(t('نسخ كود التضمين')) ?></button></div>
          </div>
        </div>

        <div class="fs-grid">
          <div class="fs-card">
            <div class="fs-hd"><span class="fs-ic"><?= $SV('<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/>') ?></span><div><b><?= e(t('الملكية')) ?></b><small><?= e(t('المالك ومدير العملاء فقط يعدّلان النموذج ويريان ردوده.')) ?></small></div></div>
            <?php if ($isMgr): ?><select name="owner" class="input" aria-label="<?= e(t('مالك النموذج')) ?>"><option value="0"><?= e(t('غير محدد')) ?></option><?php foreach ($names as $ui => $un): ?><option value="<?= (int)$ui ?>" <?= (int)$f['owner'] === (int)$ui ? 'selected' : '' ?>><?= e($un) ?></option><?php endforeach; ?></select>
            <?php else: ?><div class="fs-own"><span><?= e(mb_substr($own !== '' ? $own : '?', 0, 1)) ?></span><b><?= e($own !== '' ? $own : t('غير محدد')) ?></b></div><?php endif; ?>
          </div>
          <div class="fs-card">
            <div class="fs-hd"><span class="fs-ic"><?= $SV('<circle cx="13.5" cy="6.5" r="1.5"/><circle cx="17.5" cy="10.5" r="1.5"/><circle cx="8.5" cy="7.5" r="1.5"/><circle cx="6.5" cy="12.5" r="1.5"/><path d="M12 22a10 10 0 110-20c5.5 0 10 4 10 9a5 5 0 01-5 5h-1.8a1.7 1.7 0 00-1.2 2.9A1.7 1.7 0 0112 22z"/>') ?></span><div><b><?= e(t('المظهر')) ?></b><small><?= e(t('لون الشريط والأزرار في النموذج.')) ?></small></div></div>
            <div class="fs-sw"><?php foreach (['#078248', '#0F766E', '#1D4ED8', '#7C3AED', '#DB2777', '#EA580C', '#111827'] as $sc): ?><button type="button" data-sc="<?= $sc ?>" style="--s:<?= $sc ?>" aria-label="<?= e(t('اللون %s', $sc)) ?>" aria-pressed="<?= strcasecmp($sc, $f['color']) === 0 ? 'true' : 'false' ?>" class="<?= strcasecmp($sc, $f['color']) === 0 ? 'on' : '' ?>"></button><?php endforeach; ?><label class="fs-cc" title="<?= e(t('لون مخصص')) ?>"><input type="color" name="color" aria-label="<?= e(t('لون مخصص')) ?>" value="<?= e($f['color']) ?>"><span>＋</span></label></div>
          </div>
        </div>

        <div class="fs-card">
          <div class="fs-hd"><span class="fs-ic"><?= $SV('<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1L2 12v6a2 2 0 002 2h16a2 2 0 002-2v-6l-3.5-6.9A2 2 0 0016.7 4H7.3a2 2 0 00-1.8 1.1z"/>') ?></span><div><b><?= e(t('استقبال الردود')) ?></b><small><?= e(t('تحكّم في متى يتوقف النموذج عن الاستقبال.')) ?></small></div></div>
          <?= $sw('on', $f['on'], t('يستقبل الردود'), t('عند إيقافه يرى الزائر رسالة بأن النموذج مغلق.')) ?>
          <div class="fs-row">
            <label class="fs-f"><span><?= e(t('أقصى عدد للردود')) ?></span><input name="limit" inputmode="numeric" maxlength="7" autocomplete="off" class="input" value="<?= (int)$f['limit'] ?>"><small><?= e(t('0 = بلا حد')) ?></small></label>
            <label class="fs-f"><span><?= e(t('يُغلق تلقائيًا في')) ?></span><input type="date" name="close_at" class="input" value="<?= e($f['close_at']) ?>"><small><?= e(t('بنهاية هذا اليوم بتوقيت الشركة. اتركه فارغًا ليبقى مفتوحًا')) ?></small></label>
          </div>
        </div>

        <div class="fs-card">
          <div class="fs-hd"><span class="fs-ic"><?= $SV('<path d="M20 6L9 17l-5-5"/>') ?></span><div><b><?= e(t('بعد الإرسال')) ?></b><small><?= e(t('ماذا يحدث عندما يرسل أحدهم النموذج.')) ?></small></div></div>
          <?= $sw('lead', $f['lead'], t('إضافة المُرسِل إلى العملاء'), t('يُنشأ عميل من أسئلة الاسم والجوال والبريد، وتُحفظ إجاباته في سجله.')) ?>
          <fieldset class="fs-f fs-nt"><legend><?= e(t('تنبيه عند وصول رد')) ?></legend><div class="fq-ifv"><?php foreach (crm_members() as $mb): ?><label><input type="checkbox" name="nt[]" value="<?= (int)$mb['id'] ?>" <?= in_array((int)$mb['id'], $f['nt'], true) ? 'checked' : '' ?>><span><bdi><?= e((string)$mb['name']) ?></bdi></span></label><?php endforeach; ?></div><small><?= e(t('يصل التنبيه إلى الجرس داخل المنصة لمن تختاره. اتركه فارغًا إن لم ترد تنبيهًا.')) ?></small></fieldset>
          <?= $sw('nm', $f['nm'], t('بريد عند وصول رد'), t('يصل بريد لمن اخترته أعلاه، بلا إجابات، ومعه رابط الردود.')) ?>
          <?= $sw('cf', $f['cf'], t('رسالة تأكيد للمُرسِل'), t('يصل المُرسِل بريد فيه رسالة الشكر إذا كتب بريده. رسالة واحدة في اليوم لكل بريد.')) ?>
          <label class="fs-f"><span><?= e(t('رسالة الشكر')) ?></span><textarea name="thanks" class="input" rows="2" dir="auto" maxlength="500" placeholder="<?= e(t('شكرًا! سنتواصل معك قريبًا.')) ?>"><?= e($f['thanks']) ?></textarea></label>
        </div>
        <?php if ($vs = frm_revs($wid, (string)$f['id'])): ?><details class="fs-card" id="fm-vers" data-id="<?= e($f['id']) ?>"><summary class="cursor-pointer font-semibold text-sm"><?= e(t('النسخ السابقة (%s)', count($vs))) ?></summary><small class="text-ink-500"><?= e(t('آخر 10 نسخ حُفظت من هذا النموذج. الاستعادة تعيد الأسئلة والإعدادات، ولا تغيّر المالك ولا الردود.')) ?></small>
          <ul class="space-y-2"><?php foreach ($vs as $v): ?><li class="flex flex-wrap items-center gap-2 text-sm"><span class="me-auto min-w-0"><b dir="auto"><?= e((string)($v['d']['title'] ?? '')) ?></b> <small class="text-ink-500"><?= e(fmt_date((string)$v['created_at'], 'd/m/Y H:i')) ?><?= isset($names[(int)$v['user_id']]) ? ' · ' . e($names[(int)$v['user_id']]) : '' ?> · <?= e(t('عدد الأسئلة: %s', count((array)($v['d']['q'] ?? [])))) ?></small></span><button type="button" class="fs-btn" data-ver="<?= (int)$v['id'] ?>"><?= e(t('استعادة')) ?></button></li><?php endforeach; ?></ul></details><?php endif; ?>
      </section>

      <section id="fm-res" class="fr-wrap" role="tabpanel" aria-labelledby="tab-fm-res" hidden>
        <?php $days = $st4['days']; $mx = max(1, max($days)); ?>
        <div class="ui-kpis">
          <div class="ui-kpi"><b><?= number_format($st4['n']) ?></b><span><?= e(t('إجمالي الردود')) ?></span></div>
          <div class="ui-kpi"><b><?= number_format($st4['today']) ?></b><span><?= e(t('اليوم')) ?></span></div>
          <div class="ui-kpi"><b><?= number_format($st4['w']) ?></b><span><?= e(t('آخر 7 أيام')) ?></span></div>
          <div class="ui-kpi"><b><?= number_format($st4['l']) ?></b><span><?= e(t('سُجّلوا في العملاء (%s%%)', $st4['n'] ? round($st4['l'] / $st4['n'] * 100) : 0)) ?></span></div>
        </div>
        <?php if ($ht = frm_hits($wid, (string)$f['id'])): $pc = function ($x) use ($ht) { return round($x / $ht['v'] * 100); }; ?><section class="fr-fun mb-3"><h3><?= e(t('من الفتح إلى الإرسال')) ?></h3>
          <?php foreach ([[t('مرات الفتح'), $ht['v']], [t('بدأ التعبئة'), $ht['s']], [t('أُرسل'), $ht['d']]] as [$hl, $hn]): ?><div><span><?= e($hl) ?></span><i><u style="width:<?= $hn ? max(1, $pc($hn)) : 0 ?>%"></u></i><b><?= number_format($hn) ?> <small><?= $pc($hn) ?>%</small></b></div><?php endforeach; ?>
          <p><?= e(t('العدّ منذ %s، ولا يشمل أعضاء فريقك.', fmt_date($ht['from'] . ' 12:00:00', 'd/m/Y'))) ?></p></section><?php endif; ?>
        <?php if ($qh = frm_qhits($wid, (string)$f['id'])): ?><section class="fr-fun fr-drop mb-3"><h3><?= e(t('أين يتوقف الزائر')) ?></h3>
          <?php foreach ($f['q'] as $qi => $qx): $hn = (int)($qh['q'][$qx['k']] ?? 0); $hp = round($hn / $qh['n'] * 100); ?><div><span title="<?= e($qx['q']) ?>"><bdi><?= e(($qi + 1) . '. ' . $qx['q']) ?></bdi><?php if (isset($qx['if'])): ?><small><?= e(t('مشروط')) ?></small><?php elseif (empty($qx['r'])): ?><small><?= e(t('اختياري')) ?></small><?php endif; ?></span><?php if (isset($qx['if'])): ?><i class="nb"></i><b><?= number_format($hn) ?></b><?php else: ?><i><u style="width:<?= $hn ? max(1, $hp) : 0 ?>%"></u></i><b><?= number_format($hn) ?> <small><?= $hp ?>%</small></b><?php endif; ?></div><?php endforeach; ?>
          <p><?= e(t('نسبة من أجاب عن كل سؤال ممن بدؤوا الإجابة (%s) منذ %s. السؤال المشروط لا يراه الجميع، فيظهر عدده بلا نسبة. ويبدأ العدّ من جديد إذا غيّرت الأسئلة.', number_format($qh['n']), fmt_date($qh['since'], 'd/m/Y'))) ?></p></section><?php endif; ?>
        <?php if ($st4['n']): ?><div class="fr-k fr-spark mb-3"><small><?= e(t('الردود في آخر 14 يومًا')) ?></small><div role="img" aria-label="<?= e(t('الردود في آخر 14 يومًا: %s', implode('، ', $days))) ?>"><?php foreach ($days as $dk => $dn): ?><i style="height:<?= max(6, round($dn / $mx * 100)) ?>%" title="<?= e($dk . ': ' . $dn) ?>" class="<?= $dn ? 'on' : '' ?>"></i><?php endforeach; ?></div></div><?php endif; ?>
        <?php if (!$st4['n'] && !$st4['del']): ?>
        <div class="ds-state"><span class="ds-state-ico"><?= ui_icon('inbox', 'w-6 h-6') ?></span><b class="ds-state-title"><?= e(t('لا توجد ردود بعد')) ?></b><p class="ds-state-text"><?= e(t('شارك رابط النموذج أو رمز QR من قسم الإعدادات، وستظهر الردود هنا.')) ?></p><div class="ds-state-actions"><button type="button" class="btn-primary" data-copy="<?= e($u) ?>"><?= e(t('نسخ رابط النموذج')) ?></button></div></div>
        <?php else: ?>
        <div class="fr-bar">
          <div class="fr-seg" id="fr-seg" role="group" aria-label="<?= e(t('طريقة العرض')) ?>"><button type="button" data-v="sum" class="on" aria-pressed="true"><?= e(t('ملخص')) ?></button><button type="button" data-v="one" aria-pressed="false"><?= e(t('فردي')) ?></button><button type="button" data-v="tbl" aria-pressed="false"><?= e(t('جدول')) ?></button></div>
          <input type="search" id="fr-q" class="input fr-search" aria-label="<?= e(t('ابحث في الردود…')) ?>" placeholder="<?= e(t('ابحث في الردود…')) ?>">
          <select id="fr-st" class="input fr-st" aria-label="<?= e(t('حالة الرد')) ?>"><option value=""><?= e(t('كل الردود')) ?></option><option value="new"><?= e(t('بلا معالجة')) ?></option><option value="done"><?= e(t('تمت معالجته')) ?></option><option value="del"><?= e(t('المحذوفة')) ?></option></select>
          <label class="fr-dt"><span><?= e(t('من تاريخ')) ?></span><input type="date" id="fr-from" class="input"></label><label class="fr-dt"><span><?= e(t('إلى تاريخ')) ?></span><input type="date" id="fr-to" class="input"></label>
          <a class="fs-btn" id="fr-csv" href="<?= e(url('forms', ['id' => $f['id'], 'export' => 'csv'])) ?>"><?= e(t('تصدير CSV')) ?></a>
        </div>
        <div class="fr-acts" id="fr-bulk" hidden><b id="fr-bn"></b><span class="fr-ab"></span></div>
        <p class="text-xs text-ink-500" id="fr-info" role="status"></p>
        <div id="fr-view" aria-live="polite"></div><div class="text-center mt-3 text-sm" id="fr-mw" hidden><span id="fr-mn"></span> <button type="button" class="btn-ghost" id="fr-more"><?= e(t('تحميل ردود أقدم')) ?></button></div>
        <script<?= csp_nz() ?>>window.FR = <?= json_encode(['u' => url('forms', ['id' => $f['id'], 'ajax' => '']), 'id' => $f['id'], 'mgr' => $mgr ? 1 : 0, 'fp' => base_url() . '/index.php?p=forms&file=' . $wid . '/', 'Q' => array_map(function ($q) { return ['q' => $q['q'], 't' => $q['t'], 'o' => $q['o']]; }, $f['q']),
          'L' => ['of' => t('من'), 'resp' => t('رد'), 'prev' => t('السابق'), 'next' => t('التالي'), 'lead' => t('فتح العميل'), 'none' => t('لا توجد نتائج'), 'empty' => t('بدون إجابة'), 'answers' => t('عدد الإجابات: %s'), 'date' => t('التاريخ'), 'latest' => t('أحدث الإجابات'), 'file' => t('ملف'), 'shown' => t('المعروض %s من %s'), 'fail' => t('تعذّر التحميل. حاول مرة أخرى.'), 'all' => t('عرض كل الإجابات (%s)'), 'open' => t('عرض الرد'), 'load' => t('جارٍ التحميل…'), 'undo' => t('تراجع'), 'retry' => t('إعادة المحاولة'), 'found' => t('الردود المطابقة: %s'), 'top' => t('أحدث %s من %s إجابة. الباقي في ملف CSV.'), 'done' => t('تمت معالجته'), 'undone' => t('إلغاء المعالجة'), 'add' => t('أضفه إلى العملاء'), 'del' => t('حذف'), 'res' => t('استعادة'), 'purge' => t('حذف نهائي'), 'sel' => t('المحدد: %s'), 'one' => t('تحديد الرد %s'), 'allp' => t('تحديد كل المعروض'), 'delQ' => t('حذف %s من الردود؟ تنتقل إلى «المحذوفة» ويمكنك استعادتها خلال 30 يومًا.'), 'purQ' => t('حذف %s من الردود نهائيًا مع ملفاتها؟ لا يمكن التراجع.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
        <?php endif; ?>
      </section>
    </div>
    <aside class="fm-pv"><div class="fm-pvh"><b><?= e(t('معاينة حية')) ?></b><button type="button" class="btn-ghost !py-1 !text-xs" id="fm-rl"><?= e(t('تحديث')) ?></button></div><div class="fm-phone"><iframe id="fm-if" src="<?= e($u . '&pv=1') ?>" title="<?= e(t('معاينة النموذج')) ?>"></iframe></div></aside>
  </div>
  </form>
  <script<?= csp_nz() ?>>window.FM = <?= json_encode(['types' => $TYPES, 'ro' => false, 'L' => ['pre' => t('إعداد مسبق'), 'days' => [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')], 'bf' => t('من'), 'bt' => t('إلى'), 'blen' => t('مدة الموعد (دقيقة)'), 'bah' => t('متاح لعدد أيام قادمة'), 'bnt' => t('أقل مهلة قبل الموعد (ساعات)'), 'bhint' => t('يختار الزائر يومًا ووقتًا من المواعيد المتاحة، ولا تتعارض مع مواعيد النماذج الأخرى.'), 'q' => t('السؤال'), 'h' => t('وصف السؤال (اختياري)'), 'o' => t('الخيار'), 'addO' => t('إضافة خيار'), 'req' => t('إجابة مطلوبة'), 'up' => t('أعلى'), 'down' => t('أسفل'), 'dup' => t('نسخ'), 'del' => t('حذف'), 'none' => t('لا توجد أسئلة بعد. أضف سؤالك الأول من الأزرار بالأسفل.'), 'saved' => t('تم الحفظ'), 'unsaved' => t('تعديلات غير محفوظة'), 'yes' => t('نعم'), 'no' => t('لا'), 'ans' => t('إجابة المستخدم'), 'untitled' => t('سؤال بدون عنوان'), 'saving' => t('جارٍ الحفظ…'), 'fail' => t('لم يُحفظ التعديل. تحقق من الاتصال ثم اضغط «حفظ» مرة أخرى، وما كتبته باقٍ كما هو.'), 'conf' => t('حفظ شخص آخر تعديلًا على هذا النموذج بعد أن فتحته. هل تحفظ نسختك فوق نسخته؟'), 'confOk' => t('حفظ نسختي'), 'verQ' => t('استعادة هذه النسخة؟ النسخة الحالية تُحفظ في القائمة، ويمكنك الرجوع إليها.'), 'verD' => t('لديك تعديلات لم تُحفظ وستضيع. هل تستعيد هذه النسخة؟'), 'verOk' => t('استعادة'), 'verC' => t('حفظ زميل تعديلًا بعد أن فتحت الصفحة. حدّث الصفحة ثم استعد النسخة.'), 'delQ' => t('حذف السؤال «%s»؟ إجاباته السابقة تبقى محفوظة في الردود.'), 'delO' => t('حذف الخيار %s'), 'max' => t('الحد الأقصى 40 سؤالًا.'), 'oneSlot' => t('يكفي سؤال موعد واحد في النموذج.'), 'type' => t('نوع السؤال'), 'ifAlways' => t('يظهر دائمًا'), 'ifWhen' => t('يظهر إذا كانت إجابة: %s'), 'ifShow' => t('ظهور السؤال'), 'ifAny' => t('أي من هذه الإجابات'), 'ifGone' => t('أُزيل شرط ظهور السؤال «%s» لأن السؤال أو الخيار المرتبط به تغيّر.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<?php endif; ?>
  <script<?= csp_nz() ?>>window.FMC = <?= json_encode(['copied' => t('تم النسخ'), 'copyFail' => t('تعذّر النسخ. انسخ الرابط يدويًا: ')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
  <script src="assets/vendor/qrcode-generator-1.4.4.js?v=1.4.4"></script>
  <script src="assets/forms.js?v=<?= asset_v('assets/forms.js') ?>"></script>
<?php
}, ['full' => true]);
