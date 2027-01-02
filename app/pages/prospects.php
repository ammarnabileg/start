<?php
require_once __DIR__ . '/../partials/lead_popup.php';
/** العملاء المستهدفين: كل حد اتعامل معانا (رسالة، تعليق، فورم، حجز، حملة، إعلان) أو ضفناه بنفسنا (يدوي، استيراد، Apollo، واتساب) */
$wid = (int)ws('id');
$uid = (int)(current_user()['id'] ?? 0);
$canManage = can('crm.manage') || is_ws_owner();
$J = function (array $a, int $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
$err = function (Throwable $ex, string $msg) use ($J) { $own = $ex instanceof CrmException || $ex instanceof MailException || $ex instanceof ZernioException; if (!$own) error_log('prospects: ' . $ex->getMessage()); $J(['ok' => false, 'error' => $own ? $ex->getMessage() : $msg], 400); };
$eodDb = crm_eod(); /* نهاية اليوم بتوقيت الشركة */
$getLead = function (int $id) use ($wid, $uid, $canManage) { $st = db()->prepare('SELECT * FROM crm_leads WHERE id = ? AND workspace_id = ?'); $st->execute([$id, $wid]); $l = $st->fetch();
    return $l && ($_SERVER['REQUEST_METHOD'] === 'POST' ? crm_can_edit($l) : crm_can_see($l)) ? $l : null; }; // من يرى الكل دون إدارة يقرأ ولا يعدّل
$kinds = crm_act_kinds();
$viewClean = function (array $st): array { $c = []; foreach (['q', 'stat', 'src', 'stage', 'owner', 'country', 'from', 'to', 'pl', 'sort', 'dir'] as $f) if (isset($st[$f]) && is_scalar($st[$f]) && (string)$st[$f] !== '') $c[$f] = mb_substr((string)$st[$f], 0, 120); return $c; };
$viewsAll = function () use ($wid, $uid): array { $g = function (string $k) { return array_values(array_filter(json_decode((string)setting($k, ''), true) ?: [], 'is_array')); }; return array_merge($g('crm_views_' . $wid . '_' . $uid), array_map(function ($x) { return $x + ['sh' => 1]; }, $g('crm_views_' . $wid . '_team'))); };
$actDay = strtotime(fmt_date(date('Y-m-d H:i:s'), 'Y-m-d'));
$actOut = function (array $a) use ($kinds, $actDay) { return ['id' => (int)$a['id'], 'ts' => (int)strtotime((string)$a['created_at']), 'dn' => (int)round(($actDay - strtotime(fmt_date($a['created_at'], 'Y-m-d'))) / 86400), 'kind' => $a['kind'], 'label' => $kinds[$a['kind']][1] ?? $a['kind'], 'body' => crm_act_tr((string)$a['body']), 'who' => (string)$a['who'], 'at' => fmt_date($a['created_at'], 'd/m/Y H:i')]; };
/* السجل بصفحات: الأحدث أولًا، وعدد كل نوع من قاعدة البيانات لا من المحمّل */
$actPage = function (int $id, int $before = 0, string $kind = '') use ($wid, $actOut) { $w = ($before ? ' AND a.id < ' . $before : '') . ($kind !== '' ? ' AND a.kind = ' . db()->quote($kind) : '');
    $st = db()->prepare("SELECT a.id, a.kind, a.body, a.created_at, u.name AS who FROM crm_acts a LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND a.lead_id = ?$w ORDER BY a.id DESC LIMIT 30"); $st->execute([$wid, $id]); $r = array_map($actOut, $st->fetchAll());
    $q = db()->prepare('SELECT kind, COUNT(*) FROM crm_acts WHERE workspace_id = ? AND lead_id = ? GROUP BY kind'); $q->execute([$wid, $id]); return ['acts' => $r, 'acts_n' => (object)array_map('intval', $q->fetchAll(PDO::FETCH_KEY_PAIR))]; };
$nextOut = function (array $l) { return crm_next_out($l) + ['next_note' => crm_note_tr((string)$l['next_note'])]; };
// تنبيهات المتابعة لأي صفحة مفتوحة (كل دقيقة): بيشغّل الفحص وبيرجع تنبيهات المتابعة الجديدة بتاعتي
if (($_GET['ajax'] ?? '') === 'due') {
    try { crm_followup_tick(false); } catch (Throwable $e) {}
    $st = db()->prepare("SELECT n.*, l.name who FROM crm_notifs n LEFT JOIN crm_leads l ON l.id = n.lead_id WHERE n.workspace_id = ? AND n.user_id = ? AND n.kind = 'followup' AND n.seen = 0 AND n.id > ? AND n.created_at > NOW() - INTERVAL 1 DAY AND l.id IS NOT NULL" . ($canManage ? '' : ' AND (l.owner_id = ' . $uid . crm_free_sql('l.owner_id') . ')') . " ORDER BY n.id LIMIT 10");
    $st->execute([$wid, $uid, max(0, (int)($_GET['after'] ?? 0))]);
    // متى أقرب موعد قادم؟ الصفحة تسأل عنده بالضبط بدل السؤال كل دقيقة
    $nq = db()->prepare("SELECT TIMESTAMPDIFF(SECOND, NOW(), MIN(next_at)) FROM crm_leads l WHERE workspace_id = ? AND stage NOT IN ('won','lost') AND next_at > NOW()" . ($canManage ? '' : ' AND (l.owner_id = ' . $uid . crm_free_sql('l.owner_id') . ')')); $nq->execute([$wid]); $nx = $nq->fetchColumn();
    $J(['ok' => true, 'next' => $nx === null || $nx === false ? null : (int)$nx, 'items' => array_map(function ($n) { return ['id' => (int)$n['id'], 'body' => notif_text($n), 'who' => (string)($n['who'] ?? ''), 'url' => url('prospects', ['lead' => (int)$n['lead_id']])]; }, $st->fetchAll()), 'unseen' => crm_notifs_unseen($wid, $uid)]);
}
// كارت العميل للنافذة المشتركة من أي صفحة
if (($_GET['ajax'] ?? '') === 'card') {
    $l = $getLead((int)($_GET['id'] ?? 0)); if (!$l) $J(['ok' => false], 404);
    $q = db()->prepare('SELECT COUNT(*) FROM crm_acts WHERE lead_id = ? AND workspace_id = ?'); $q->execute([(int)$l['id'], $wid]);
    $J(['ok' => true, 'd' => crm_lead_card($l, (int)$q->fetchColumn())]);
}
if (($_GET['ajax'] ?? '') === 'peek') { $l = $getLead((int)($_GET['id'] ?? 0)); if (!$l) $J(['ok' => false], 404); $J(peek_lead($l)); }
if (($_GET['ajax'] ?? '') === 'tags') { /* اقتراحات التاجات: عند أول فتح لخانتها فقط */
    $st = db()->prepare('SELECT tags FROM crm_leads WHERE workspace_id = ?' . ($canManage ? '' : ' AND (owner_id = ' . $uid . crm_free_sql('owner_id') . ')') . " AND tags IS NOT NULL AND tags <> '' ORDER BY id DESC LIMIT 1500"); $st->execute([$wid]); $c = [];
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $x) foreach (explode(',', $x) as $tg) { $tg = trim($tg); if ($tg !== '') $c[$tg] = ($c[$tg] ?? 0) + 1; }
    arsort($c); $J(['ok' => true, 'tags' => array_map('strval', array_slice(array_keys($c), 0, 200))]);
}
if (($_GET['ajax'] ?? '') === 'acts') {
    $l = $getLead((int)($_GET['id'] ?? 0)); if (!$l) $J(['ok' => false], 404); $k = (string)($_GET['kind'] ?? '');
    $J(['ok' => true] + $actPage((int)$l['id'], max(0, (int)($_GET['before'] ?? 0)), isset($kinds[$k]) ? $k : ''));
}
// اختيار عميل لنقل صفقة إليه
if (($_GET['ajax'] ?? '') === 'pick') {
    $q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : ''; if (mb_strlen($q) < 2) $J(['ok' => true, 'rows' => []]); $k = '%' . addcslashes($q, '%_\\') . '%';
    $st = db()->prepare('SELECT id, name, company FROM crm_leads WHERE workspace_id = ? AND id <> ? AND (name LIKE ? OR company LIKE ?)' . ($canManage ? '' : ' AND (owner_id = ' . (int)$uid . crm_free_sql('owner_id') . ')') . ' ORDER BY id DESC LIMIT 8'); $st->execute([$wid, (int)($_GET['not'] ?? 0), $k, $k]);
    $J(['ok' => true, 'rows' => array_map(function ($r) { return ['id' => (int)$r['id'], 'n' => (string)$r['name'], 'c' => (string)$r['company']]; }, $st->fetchAll())]);
}
if (($_GET['ajax'] ?? '') === 'fresh') $J(lj_fresh($wid, $uid));
if (in_array($_GET['ajax'] ?? '', ['journey', 'net'], true)) { $l = $getLead((int)($_GET['id'] ?? 0)); if (!$l) $J(['ok' => false], 404); $J($_GET['ajax'] === 'journey' ? lj_journey($l) : lj_net($l, $uid)); }
// بوب أب العميل: سجل التواصل والمتابعة
if (($_GET['ajax'] ?? '') === 'lead') {
    $l = $getLead((int)($_GET['id'] ?? 0)); if (!$l) $J(['ok' => false], 404);
    $raw = crm_acts((int)$l['id']); $lid = (int)$l['id'];
    $tq = db()->prepare('SELECT t.id, t.title, t.due_at, t.user_id, u.name who FROM crm_tasks t LEFT JOIN users u ON u.id = t.user_id WHERE t.workspace_id = ? AND t.lead_id = ? AND t.done_at IS NULL ORDER BY (t.due_at IS NULL), t.due_at, t.id DESC LIMIT 30'); $tq->execute([$wid, $lid]);
    $tasks = array_map(function ($t) { return ['id' => (int)$t['id'], 'title' => (string)$t['title'], 'due' => $t['due_at'] ? fmt_date($t['due_at'], 'd/m/Y H:i') : '', 'over' => $t['due_at'] && strtotime($t['due_at']) < time() ? 1 : 0, 'who' => (string)($t['who'] ?? '')]; }, $tq->fetchAll());
    $mails = array_map(function ($m) { return ['subject' => (string)$m['subject'], 'opens' => (int)$m['opens'], 'clicks' => (int)$m['clicks'], 'at' => fmt_date($m['created_at'], 'd/m/Y H:i'), 'opened' => $m['opened_at'] ? fmt_date($m['opened_at'], 'd/m/Y H:i') : '']; }, crm_mails($lid));
    $deals = opp_list($lid);
    $J(['ok' => true] + $actPage($lid) + ['note' => (string)$l['note'],
        'deals' => $deals, 'sib' => opp_siblings($l), 'nd' => opp_note_dates($l, $deals), 'mails' => $mails, 'tasks' => $tasks, 'run' => null, 'intel' => crm_intel($l, $raw), 'value' => crm_num_out($l['deal_value']),
        'mv' => crm_move_state($l), 'pl' => (string)($l['pipeline'] ?? 'sales'), 'cf' => json_decode((string)($l['custom'] ?? ''), true) ?: (object)[], 'lost' => (string)($l['lost_reason'] ?? ''), 'unsub' => (int)($l['unsub'] ?? 0),
        'src_url' => preg_match('#^(https?://|/index\.php\?|index\.php\?)#i', (string)($l['src_url'] ?? '')) ? (string)$l['src_url'] : '', 'company' => $l['company_id'] ? url('crm', ['open' => (int)$l['company_id']]) : ''] + $nextOut($l));
}
$canExport = can('crm.export') || is_ws_owner(); $isExp = $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'export';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isExp) {
    $a = (string)($_POST['action'] ?? '');
    /* عميل من لينكدإن (Apollo) */
    if ($a === 'li_pull') {
        if (!crm_has_key()) $J(['ok' => false, 'error' => t('اربط حساب Apollo.io من التكاملات أولًا.')], 400);
        if (!can('crm.reveal')) $J(['ok' => false, 'error' => t('ليست لديك صلاحية كشف البيانات.')], 403);
        session_write_close(); /* الجلب يطول: بقية صفحات المستخدم لا تنتظره */
        $pf = crm_prefs(); try { $r = crm_reveal_guard($pf, function () use ($pf) { return crm_li_pull((string)($_POST['url'] ?? ''), ($_POST['what'] ?? '') === 'both', $pf); }); } /* كان يتجاوز الحد اليومي للكشف */
        catch (Throwable $e) { $err($e, t('تعذّر جلب البيانات. حاول مرة أخرى.')); }
        if (empty($r['id'])) $J(['ok' => false, 'error' => t('تعذّر جلب البيانات. حاول مرة أخرى.')], 400);
        $J(['ok' => true, 'open' => url('prospects', ['lead' => $r['id']])] + $r);
    }
    /* تسجيل تواصل (مكالمة، واتساب، إيميل، اجتماع، ملاحظة) */
    if ($a === 'log') {
        $l = $getLead((int)($_POST['id'] ?? 0)); $k = (string)($_POST['kind'] ?? '');
        if (!$l || !isset($kinds[$k]) || $k === 'stage') $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $body = trim((string)($_POST['body'] ?? '')); if ($k === 'note' && $body === '') $J(['ok' => false, 'error' => t('اكتب الملاحظة.')], 400);
        if (!crm_act_again((int)$l['id'], $k, $body)) { crm_act_add((int)$l['id'], $k, $body); if ($k === 'note') crm_mentions($body, (int)$l['id']); }
        $mv = in_array($k, ['call', 'wa', 'email', 'meet'], true) && $l['stage'] === 'new' && crm_stage_set($l, 'contacted'); /* نفس سلوك التسجيل من نافذة العميل */
        if (!in_array($k, ['note', 'task'], true)) db()->prepare('UPDATE crm_leads SET last_contact_at = NOW() WHERE id = ?')->execute([(int)$l['id']]);
        if ($mv) crm_sync_won();
        $J(['ok' => true, 'stage' => $mv ? 'contacted' : (string)$l['stage'], 'last' => !in_array($k, ['note', 'task'], true) ? fmt_date(date('Y-m-d H:i:s'), 'd/m/Y') : ''] + $actPage((int)$l['id']));
    }
    // تعديل سريع من البوب أب: الاسم والمسمى والشركة
    if ($a === 'edit') {
        $l = $getLead((int)($_POST['id'] ?? 0)); if (!$l) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $n = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 255); if ($n === '') $J(['ok' => false, 'error' => t('اكتب الاسم.')], 422);
        $ti = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 255); $co = mb_substr(trim((string)($_POST['company'] ?? '')), 0, 255);
        db()->prepare('UPDATE crm_leads SET name = ?, title = ?, company = ? WHERE id = ?')->execute([$n, $ti !== '' ? $ti : null, $co !== '' ? $co : null, (int)$l['id']]);
        if ([$n, $ti, $co] !== [(string)$l['name'], (string)$l['title'], (string)$l['company']]) log_activity('crm.edit', (string)$l['id']);
        if ($n !== (string)$l['name']) crm_act_add((int)$l['id'], 'note', note('تغيّر الاسم من «%s» إلى «%s»', note_raw((string)$l['name']), note_raw($n)));
        if ($co !== (string)$l['company']) crm_act_add((int)$l['id'], 'note', note('تغيّرت الشركة من «%s» إلى «%s»', note_raw((string)$l['company']) ?: '-', note_raw($co) ?: '-'));
        $J(['ok' => true, 'name' => $n, 'title' => $ti, 'company' => $co]);
    }
    // حقل واحد من تاب البيانات: قيمة الصفقة، الـ Pipeline، أو حقل مخصص (بيتحفظ لوحده)
    if ($a === 'field') { crm_lead_lock((int)($_POST['id'] ?? 0));
        $l = $getLead((int)($_POST['id'] ?? 0)); if (!$l) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $f = (string)($_POST['f'] ?? ''); $v = trim((string)($_POST['v'] ?? '')); $lid = (int)$l['id'];
        if ($f === 'value') { $n = crm_num($v); if ($n === false) $J(['ok' => false, 'error' => t('اكتب القيمة رقمًا صحيحًا.')], 422); if (crm_deals($lid)) $J(['ok' => false, 'error' => t('القيمة محسوبة من الصفقات. عدّلها من الصفقات.')], 422);
            db()->prepare('UPDATE crm_leads SET deal_value = ? WHERE id = ?')->execute([$n, $lid]); crm_push_ad_stage(crm_lead($lid)); }
        elseif ($f === 'pipeline') { if (!isset(crm_pipelines()[$v])) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400); if ($v !== (string)($l['pipeline'] ?? 'sales')) { db()->prepare('UPDATE crm_leads SET pipeline = ? WHERE id = ?')->execute([$v, $lid]); crm_pipe_settle($lid); crm_act_add($lid, 'note', note('نُقل إلى المسار: %s', note_by(function () use ($v) { return (string)(crm_pipelines()[$v] ?? $v); }))); } }
        elseif (strpos($f, 'cf.') === 0) { $cf = json_decode((string)($l['custom'] ?? ''), true) ?: []; $cf[substr($f, 3)] = $v; $cf = crm_custom_clean($cf);
            db()->prepare('UPDATE crm_leads SET custom = ? WHERE id = ?')->execute([$cf ? json_encode($cf, JSON_UNESCAPED_UNICODE) : null, $lid]); }
        else $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        log_activity('crm.field', $lid . ' ' . mb_substr($f, 0, 60)); $J(['ok' => true]);
    }
    // شيل تاج
    if ($a === 'untag') { crm_lead_lock((int)($_POST['id'] ?? 0));
        $l = $getLead((int)($_POST['id'] ?? 0)); if (!$l) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $rm = mb_strtolower(trim((string)($_POST['tag'] ?? '')));
        $keep = array_values(array_filter(array_map('trim', explode(',', (string)$l['tags'])), function ($x) use ($rm) { return $x !== '' && mb_strtolower($x) !== $rm; }));
        db()->prepare('UPDATE crm_leads SET tags = ? WHERE id = ?')->execute([$keep ? implode(', ', $keep) : null, (int)$l['id']]);
        $J(['ok' => true, 'tags' => implode(', ', $keep)]);
    }
    // إضافة رقم أو إيميل لعميل ناقص بيانات التواصل
    /* فحص التكرار أثناء كتابة عميل جديد: في كل العملاء لا في المحمّل */
    if ($a === 'dupc') {
        $em = mb_strtolower(trim((string)($_POST['email'] ?? ''))); $ph = crm_norm_phone(trim((string)($_POST['phone'] ?? ''))); $d = $ph !== '' || $em !== '' ? crm_dup_lead(0, $ph, filter_var($em, FILTER_VALIDATE_EMAIL) ? $em : '') : null;
        $J(['ok' => true, 'dup' => $d ? (crm_can_edit($d) ? t('مسجّل بالفعل: %s', (string)$d['name']) : t('هذا الشخص مسجّل بالفعل كعميل لزميل آخر.')) : '']);
    }
    if ($a === 'contact') { crm_lead_lock((int)($_POST['id'] ?? 0));
        $l = $getLead((int)($_POST['id'] ?? 0)); if (!$l) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $em = mb_strtolower(trim((string)($_POST['email'] ?? ''))); if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) $J(['ok' => false, 'error' => t('الإيميل مش صحيح.')], 422);
        $rp = trim((string)($_POST['phone'] ?? '')); $ph = $rp !== '' ? crm_norm_phone($rp, (string)$l['country']) : '';
        if ($rp !== '' && $ph === '') $J(['ok' => false, 'error' => t('الرقم غير صحيح.')], 422);
        if ($ph === '' && $em === '') $J(['ok' => false, 'error' => t('اكتب رقم أو إيميل.')], 422);
        if (($dup = crm_dup_lead((int)$l['id'], $ph, $em))) $J(['ok' => false, 'error' => crm_dup_msg($dup)], 422);
        /* الموجود لا يُستبدل: الجديد يصبح أساسيًا فقط إن لم يوجد أساسي، وإلا يُضاف إلى القائمة */
        $set = []; $v = []; $main = ['phone' => (string)$l['phone'], 'email' => (string)$l['email']];
        foreach (['phone' => $ph, 'email' => $em] as $k => $x) { if ($x === '') continue; $rest = array_values(array_filter(json_decode((string)($l[$k . 's'] ?? ''), true) ?: []));
            if ($main[$k] === '') { $main[$k] = $x; $set[] = "$k = ?"; $v[] = $x; $set[] = $k === 'phone' ? 'phone_pending = 0' : 'email_status = NULL'; }
            elseif ($main[$k] !== $x && !in_array($x, $rest, true)) { if (count($rest) >= 9) $J(['ok' => false, 'error' => t('الحد الأقصى 10.')], 422); $rest[] = $x; $set[] = $k . 's = ?'; $v[] = json_encode($rest); } }
        if ($set) { $v[] = (int)$l['id']; db()->prepare('UPDATE crm_leads SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($v); log_activity('crm.contact', (string)$l['id']); }
        $J(['ok' => true, 'phone' => $main['phone'], 'email' => $main['email'], 'wa' => crm_wa_digits($main['phone'])]);
    }
    // إيميل جماعي: لكل إيميلات كل عميل محدد (دفعات صغيرة من المتصفح)
    if ($a === 'bmail') {
        $sub = mb_substr(trim((string)($_POST['subject'] ?? '')), 0, 255); $body = trim((string)($_POST['body'] ?? ''));
        if ($sub === '') $J(['ok' => false, 'error' => t('اكتب عنوان الرسالة.')], 422);
        if ($body === '') $J(['ok' => false, 'error' => t('اكتب نص الرسالة.')], 422);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        if (!$ids) $J(['ok' => false, 'error' => t('لم تحدد أي عميل.')], 422);
        if (count($ids) > 25) $J(['ok' => false, 'error' => t('الحد الأقصى 25 عميلًا في الدفعة الواحدة.')], 422);
        if (function_exists('smtp_config') && !smtp_config((int)ws('id'))) $J(['ok' => false, 'error' => t('لإرسال الإيميلات اربط بريدك (SMTP) أولًا، وGmail يصلح مجانًا.'), 'connect_url' => url('connectors')]);
        session_write_close(); @set_time_limit(120);
        $sent = 0; $leads = 0; $skip = 0; $had = 0; $errs = []; $op = preg_match('/^[a-z0-9]{12,40}$/', (string)($_POST['op'] ?? '')) ? (string)$_POST['op'] : ''; /* رقم عملية الإرسال: الدفعة المعادة لا تصل مرتين */
        foreach ($ids as $id) { $l = $getLead($id); if (!$l) { $skip++; continue; }
            if (!crm_can_edit($l) || !$l['email'] || !empty($l['unsub'])) { $skip++; continue; }
            try { $r = crm_send_email($l, crm_fill_vars($sub, $l), crm_fill_vars($body, $l), '', $op !== '' ? 'bm' . $wid . $op . $id : ''); if (!empty($r['had']) && !$r['sent']) { $had++; continue; } $sent += (int)($r['sent'] ?? 1); $leads++; }
            catch (Throwable $ex) { if (!($ex instanceof CrmException) && !($ex instanceof MailException)) error_log('prospects bmail: ' . $ex->getMessage()); $errs[] = $ex instanceof CrmException || $ex instanceof MailException ? $ex->getMessage() : t('تعذّر إرسال الرسالة. راجع إعدادات البريد ثم حاول.'); if ($ex instanceof MailException && !$sent && $ex->getCode() === 99) break; /* السيرفر مش بيرد: مانستناش 20 ثانية لكل عميل */ } }
        if (!$sent && !$had && $errs) $J(['ok' => false, 'error' => $errs[0]]);
        if ($sent) log_activity('crm.email_bulk', $sent . ' / ' . $leads . ' leads');
        $J(['ok' => true, 'sent' => $sent, 'leads' => $leads, 'skip' => $skip, 'fail' => count($errs), 'had' => $had]);
    }
    // قايمة واتساب: كل أرقام العملاء المحددين
    if ($a === 'walist') {
        $out = []; $ids = array_values(array_unique(array_map('intval', (array)($_POST['ids'] ?? [])))); $over = max(0, count($ids) - 500);
        $by = []; $in = array_slice($ids, 0, 500); if ($in) { $q = db()->prepare('SELECT id, name, company, phone, phones, owner_id FROM crm_leads WHERE workspace_id = ? AND id IN (' . implode(',', $in) . ')'); $q->execute([$wid]); foreach ($q->fetchAll() as $x) $by[(int)$x['id']] = $x; }
        foreach ($in as $id) { $l = $by[$id] ?? null; if (!$l || !crm_can_see($l)) continue;
            $ph = array_values(array_unique(array_filter(array_merge([(string)$l['phone']], json_decode((string)($l['phones'] ?? ''), true) ?: []))));
            $n = []; foreach ($ph as $p) { $w = crm_wa_digits($p); if ($w !== '') $n[] = ['n' => $p, 'wa' => $w]; }
            if ($n) $out[] = ['id' => (int)$l['id'], 'name' => (string)$l['name'], 'first' => first_name((string)$l['name']), 'company' => (string)$l['company'], 'nums' => $n]; }
        $J(['ok' => true, 'list' => $out, 'over' => $over]);
    }
    // أكتر من رقم وأكتر من إيميل: الأساسي في phone/email والباقي في phones/emails
    if ($a === 'contacts') { crm_lead_lock((int)($_POST['id'] ?? 0));
        $l = $getLead((int)($_POST['id'] ?? 0)); if (!$l) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $k = (string)($_POST['k'] ?? '') === 'email' ? 'email' : 'phone'; $op = (string)($_POST['op'] ?? 'add'); $v = trim((string)($_POST['v'] ?? ''));
        if ($k === 'email') { $v = mb_strtolower($v); if ($op === 'add' && !filter_var($v, FILTER_VALIDATE_EMAIL)) $J(['ok' => false, 'error' => t('البريد الإلكتروني غير صحيح.')], 422); }
        elseif ($op === 'add') { $v = crm_norm_phone($v, (string)$l['country']); if ($v === '') $J(['ok' => false, 'error' => t('الرقم غير صحيح.')], 422); }
        $all = array_values(array_unique(array_filter(array_merge([(string)$l[$k]], json_decode((string)($l[$k . 's'] ?? ''), true) ?: []))));
        if ($op === 'add') { if (in_array($v, $all, true)) $J(['ok' => false, 'error' => t('موجود بالفعل.')], 422); if (count($all) >= 10) $J(['ok' => false, 'error' => t('الحد الأقصى 10.')], 422); if (($dup = crm_dup_lead((int)$l['id'], $k === 'phone' ? $v : '', $k === 'email' ? $v : ''))) $J(['ok' => false, 'error' => crm_dup_msg($dup)], 422); $all[] = $v; }
        elseif ($op === 'del') { if (!in_array($v, $all, true)) $J(['ok' => false, 'error' => t('هذه البيانات لم تعد موجودة. حدّث الصفحة.')], 422); $all = array_values(array_filter($all, function ($x) use ($v) { return $x !== $v; })); }
        elseif ($op === 'main') { if (!in_array($v, $all, true)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400); $all = array_merge([$v], array_values(array_filter($all, function ($x) use ($v) { return $x !== $v; }))); }
        else $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $main = $all[0] ?? null; $rest = array_slice($all, 1);
        db()->prepare("UPDATE crm_leads SET $k = ?, {$k}s = ?" . ($k === 'phone' && $main ? ', phone_pending = 0' : ($k === 'email' && (string)$main !== (string)$l['email'] ? ', email_status = NULL' : '')) . ' WHERE id = ?')->execute([$main, $rest ? json_encode($rest) : null, (int)$l['id']]); log_activity('crm.contacts', $l['id'] . ' ' . $op . ' ' . $k);
        $J(['ok' => true, 'list' => $all, 'main' => (string)$main, 'wa' => $k === 'phone' && $main ? crm_wa_digits($main) : '']);
    }
    // المتابعة الجاية: النهارده، بكرة، بعد 3 أيام، الأسبوع الجاي، تاريخ محدد، أو مفيش
    if ($a === 'view_update') { /* اسم وتصفية ومشاركة، دون حذف وإعادة */
        $vid = (string)($_POST['id'] ?? ''); $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 40); if ($name === '') $J(['ok' => false, 'error' => t('اكتب اسم للفلتر.')], 422);
        $st = ($_POST['state'] ?? '') !== '' ? json_decode((string)$_POST['state'], true) : null; $kM = 'crm_views_' . $wid . '_' . $uid; $kT = 'crm_views_' . $wid . '_team';
        $own = json_decode((string)setting($kM, ''), true) ?: []; $team = json_decode((string)setting($kT, ''), true) ?: []; $has = function ($v) use ($vid) { foreach ($v as $x) if (($x['id'] ?? '') === $vid) return $x; return null; };
        $was = $has($own); $inT = false; if (!$was) { $was = $has($team); $inT = true; } if (!$was) $J(['ok' => false, 'error' => t('هذا الفلتر لم يعد موجودًا. حدّث الصفحة.')], 404);
        $toT = $canManage ? !empty($_POST['team']) : $inT; if ($inT && !$canManage) $J(['ok' => false, 'error' => t('هذا الإجراء متاح لمدير العملاء فقط.')], 403);
        foreach (array_merge($own, $team) as $x) if (($x['id'] ?? '') !== $vid && mb_strtolower((string)($x['name'] ?? '')) === mb_strtolower($name)) $J(['ok' => false, 'error' => t('يوجد فلتر بهذا الاسم.')], 422);
        if ($toT !== $inT && count($toT ? $team : $own) >= 12) $J(['ok' => false, 'error' => t('الحد الأقصى 12 فلترًا محفوظًا. احذف واحدًا أولًا.')], 422);
        $n = ['id' => $vid, 'name' => $name, 's' => is_array($st) ? $viewClean($st) : (array)$was['s']];
        $put = function (array $v) use ($vid, $n) { $f = 0; foreach ($v as &$x) if (($x['id'] ?? '') === $vid) { $x = $n; $f = 1; } unset($x); if (!$f) $v[] = $n; return array_values($v); }; $cut = function (array $v) use ($vid) { return array_values(array_filter($v, function ($x) use ($vid) { return ($x['id'] ?? '') !== $vid; })); };
        setting_json_edit($toT ? $kT : $kM, $put); if ($toT !== $inT) setting_json_edit($inT ? $kT : $kM, $cut);
        $J(['ok' => true, 'views' => $viewsAll()]);
    }
    if ($a === 'view_save' || $a === 'view_del') {
        $k = 'crm_views_' . $wid . '_' . $uid; $add = null; $vid = (string)($_POST['id'] ?? '');
        if ($a === 'view_save') { $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 40); $st = json_decode((string)($_POST['state'] ?? ''), true);
            if ($name === '' || !is_array($st)) $J(['ok' => false, 'error' => t('اكتب اسم للفلتر.')], 422);
            $add = ['id' => bin2hex(random_bytes(4)), 'name' => $name, 's' => $viewClean($st)]; }
        elseif ($canManage) foreach ($viewsAll() as $x) if ($x['id'] === $vid && !empty($x['sh'])) $k = 'crm_views_' . $wid . '_team';
        $why = ''; $v = setting_json_edit($k, function (array $v) use ($add, $vid, &$why) { /* تعديل ذرّي: تبويبان لا يمسح أحدهما فلتر الآخر */
            if (!$add) return array_values(array_filter($v, function ($x) use ($vid) { return ($x['id'] ?? '') !== $vid; }));
            foreach ($v as $x) if (mb_strtolower((string)($x['name'] ?? '')) === mb_strtolower($add['name'])) { $why = t('يوجد فلتر بهذا الاسم.'); return $v; }
            if (count($v) >= 12) { $why = t('الحد الأقصى 12 فلترًا محفوظًا. احذف واحدًا أولًا.'); return $v; }
            $v[] = $add; return $v; });
        if ($why !== '') $J(['ok' => false, 'error' => $why], 422);
        $J(['ok' => true, 'views' => $viewsAll()]);
    }
    /* «ليسا مكررين»: لا يظهر الزوج مرة أخرى */
    if ($a === 'nodup') {
        $x = $getLead((int)($_POST['a'] ?? 0)); $y = $getLead((int)($_POST['b'] ?? 0)); if (!$x || !$y || $x['id'] === $y['id']) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $pk = min((int)$x['id'], (int)$y['id']) . '-' . max((int)$x['id'], (int)$y['id']);
        setting_json_edit('crm_nodup_' . $wid, function (array $v) use ($pk) { return array_slice(array_values(array_unique(array_merge($v, [$pk]))), -2000); }); $J(['ok' => true]);
    }
    if ($a === 'next') {
        $w = (string)($_POST['when'] ?? ''); $tz = new DateTimeZone(site_timezone()); $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 255); $n = 0; $last = null; $skip = 0;
        $d = null;
        if ($w === 'today') { $d = new DateTime('today 16:00', $tz); if ($d < new DateTime('now', $tz)) { $d = (new DateTime('now', $tz))->modify('+1 hour'); if ($d->format('Y-m-d') !== (new DateTime('now', $tz))->format('Y-m-d')) $d = new DateTime('today 23:59', $tz); } } /* بعد 23:00 يبقى اليوم اليوم */
        elseif (isset(['1d' => 1, '3d' => 1, 'week' => 1][$w])) $d = (new DateTime('today 11:00', $tz))->modify('+' . ['1d' => 1, '3d' => 3, 'week' => 7][$w] . ' days');
        elseif ($w === 'at') { $x = crm_local_dt($_POST['at'] ?? ''); if (!$x) $J(['ok' => false, 'error' => t('التاريخ مش صحيح.')], 400); $d = new DateTime($x); if ($d->getTimestamp() < time() - 3600) $J(['ok' => false, 'error' => t('اختر موعدًا قادمًا.')], 422); }
        elseif ($w === 'note') { $l = $getLead((int)($_POST['ids'][0] ?? $_POST['id'] ?? 0)); if (!$l) $J(['ok' => false], 404);
            if (!$l['next_at']) $J(['ok' => false, 'error' => t('حدّد موعد المتابعة أولًا.')], 422);
            db()->prepare('UPDATE crm_leads SET next_note = ? WHERE id = ? AND next_at IS NOT NULL')->execute([crm_next_in($note, $l['next_note']), (int)$l['id']]); $J(['ok' => true, 'n' => 1] + $nextOut($getLead((int)$l['id']))); }
        elseif ($w !== 'none') $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $at = $d ? $d->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s') : null;
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [$_POST['id'] ?? 0])))));
        if (count($ids) > 500) $J(['ok' => false, 'error' => t('الحد الأقصى 500 عميل في الطلب الواحد.')], 422);
        foreach ($ids as $id) { $l = $getLead($id); if (!$l) { $skip++; continue; }
            db()->prepare('UPDATE crm_leads SET next_at = ?, next_note = ? WHERE id = ?')->execute([$at, $at ? ($note !== '' ? crm_next_in($note, $l['next_note']) : $l['next_note']) : null, (int)$l['id']]); if ((string)$l['next_at'] !== (string)$at) log_activity('crm.next', $l['id'] . ' ' . ($at ?? '-')); $n++; $last = (int)$l['id']; }
        $one = $last ? $getLead($last) : null;
        if (!$n) $J(['ok' => false, 'error' => t('مش مسموحلك تعدّل العميل ده.')], 403);
        $J(['ok' => true, 'n' => $n, 'skip' => $skip] + ($one ? $nextOut($one) : []));
    }
    // ملف Excel: السيرفر بيقرا الشيتات، والمتصفح بيكمّل ربط الأعمدة زي CSV
    if ($a === 'parse_xlsx') {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 10 * 1048576) $J(['ok' => false, 'error' => t('الملف كبير أو مارفعش (الحد 10 ميجا).')]);
        try { $J(['ok' => true, 'sheets' => xlsx_sheets($f['tmp_name'])]); } catch (RuntimeException $e) { $J(['ok' => false, 'error' => $e->getMessage()], 422); } catch (Throwable $e) { $err($e, t('تعذّرت قراءة الملف. احفظه بصيغة CSV ثم حاول.')); }
    }
    // جمع كل اللي اتعاملوا معانا من الرسائل والتعليقات وواتساب والإعلانات
    if ($a === 'sync') {
        $la = explode('|', (string)setting('tg_sync_' . $wid, ''))[0]; if ($la !== '' && strtotime($la) > time() - 20 * 60) $J(['ok' => true, 'new' => 0]); /* الخادم هو من يفرض المدة لا المتصفح */
        $lk = null; try { $q = db()->prepare('SELECT GET_LOCK(?, 0)'); $q->execute(['tgs_' . $wid]); $lk = $q->fetchColumn(); } catch (Throwable $e) {} if ($lk !== null && (string)$lk === '0') $J(['ok' => true, 'new' => 0]);
        session_write_close(); @set_time_limit(180);
        $fxd = getenv('UI_FIXTURES'); $z = $fxd && is_file($fxd . '/inbox_fake_z.php') ? require $fxd . '/inbox_fake_z.php' : zernio_or_null();
        if (!$z) $J(['ok' => true, 'new' => 0]);
        try { $n = tg_capture_all($z); } catch (Throwable $e) { $err($e, t('تعذّر جلب الجديد من القنوات.')); }
        $J(['ok' => true, 'new' => $n]);
    }
    $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}

crm_country_normalize($wid);
if (setting('crm_ph_norm_' . $wid, '') !== '1') { try { if (crm_fix_stored_phones() === 0) save_setting('crm_ph_norm_' . $wid, '1'); } catch (Throwable $e) {} } /* أرقام محلية قديمة: مرة واحدة */
$where = 'workspace_id = ?'; $args = [$wid];
if (!crm_sees_all()) { $where .= ' AND (owner_id = ?' . crm_free_sql('owner_id') . ')'; $args[] = $uid; }
// الـ Pipelines: كل واحد قايمته لوحده (تابات فوق الصفحة)
$pipes = crm_pipelines(); $plSel = array_values(array_filter(explode(',', (string)($_GET['pl'] ?? '')), function ($k) use ($pipes) { return isset($pipes[$k]); }));
if (count($plSel) >= count($pipes)) $plSel = []; // الكل
$pl = count($plSel) === 1 ? $plSel[0] : 'sales'; $plCnt = [];
$whereAll = $where; $argsAll = $args;
if ($plSel) { $where .= " AND COALESCE(NULLIF(pipeline, ''), 'sales') IN (" . implode(',', array_fill(0, count($plSel), '?')) . ')'; array_push($args, ...$plSel); }
$sources = crm_sources(); $stages = crm_stages();
$members = []; foreach (crm_members() as $m) $members[(int)$m['id']] = $m['name'];
$week = date('Y-m-d H:i:s', time() - 7 * 86400); $eodS = $eodDb; $coldS = date('Y-m-d H:i:s', time() - 7 * 86400);
$open = function ($r) { return !in_array($r['stage'], ['won', 'lost'], true); };
// الأرقام والقوايم كلها من SQL (مش بنحمّل كل العملاء في الذاكرة)
$SQ = ['phone' => "phone IS NOT NULL AND phone <> ''", 'email' => "email IS NOT NULL AND email <> ''", 'none' => "(phone IS NULL OR phone = '') AND (email IS NULL OR email = '')",
    'new' => 'created_at >= ' . db()->quote($week), 'due' => "stage NOT IN ('won','lost') AND next_at IS NOT NULL AND next_at <= " . db()->quote($eodS),
    'cold' => "stage NOT IN ('won','lost') AND next_at IS NULL AND COALESCE(last_contact_at, created_at) < " . db()->quote($coldS), 'ads' => "source = 'ads'", 'nonext' => "stage NOT IN ('won','lost') AND next_at IS NULL",
    'noimp' => "COALESCE(source, '') <> 'import'", // «عملاء جدد» في تقارير المبيعات لا تعد المستورد
    'openlost' => "stage = 'lost' AND id IN (SELECT lead_id FROM crm_deals WHERE workspace_id = " . (int)$wid . " AND status = 'open')",
    'late' => "stage NOT IN ('won','lost') AND next_at IS NOT NULL AND next_at < " . db()->quote(date('Y-m-d H:i:s'))];
// "جديد من آخر زيارة": آخر مرة المستخدم فتح الصفحة (بيتحدّث بعد ما الصفحة تتعرض)
$lvKey = 'crm_lastvisit_' . $wid . '_' . $uid; $now = date('Y-m-d H:i:s'); $lvAct = (string)setting($lvKey, ''); $lastVisit = (string)setting($lvKey . '_p', '') ?: ($lvAct ?: $now);
/* الزيارة تبدأ بعد نصف ساعة بلا نشاط: تحديث الصفحة أو الرجوع إليها لا يصفّر «الجديد» */
if (empty($_GET['ajax'])) { if ($lvAct !== '' && strtotime($lvAct) < time() - 1800) $lastVisit = $lvAct; if ($lastVisit !== (string)setting($lvKey . '_p', '')) save_setting($lvKey . '_p', $lastVisit); }
if ((empty($_GET['ajax']) || $_GET['ajax'] === 'rows') && ($lvAct === '' || strtotime($lvAct) < time() - 60)) save_setting($lvKey, $now);
if (($_GET['stat'] ?? '') === 'newweek') $SQ['newweek'] = "created_at >= NOW() - INTERVAL 7 DAY AND COALESCE(source, '') <> 'import'"; // الرقمان نفساهما في «آخر 7 أيام» بالرئيسية
if (($_GET['stat'] ?? '') === 'wonweek') $SQ['wonweek'] = 'id IN (' . implode(',', array_merge([0], array_map('intval', array_column(crm_sales((int)$wid, date('Y-m-d H:i:s', time() - 7 * 86400), date('Y-m-d H:i:s', time() + 60), can('crm.manage') ? null : (int)$uid, true), 1)))) . ')';
crm_moves_db(); $SQ['moves'] = 'id IN (' . crm_moves_sql() . ')';
$SQ['since'] = 'created_at > ' . db()->quote($lastVisit);
$SQ['slalate'] = crm_late_sql() . ' AND created_at < ' . db()->quote(date('Y-m-d H:i:s', time() - max(5, (int)crm_sla_cfg()['mins']) * 60)); // «متأخرون الآن» في سرعة الرد
$PAGE = 100;
/** فلترة وترتيب وصفحات على السيرفر */
$buildWhere = function (array $g) use ($where, $args, $SQ, $stages) {
    $w = $where; $a = $args; $g = array_filter($g, 'is_scalar');
    if (trim((string)($g['sel'] ?? '')) !== '') { $ids = array_slice(array_filter(array_map('intval', explode(',', (string)$g['sel']))), 0, 50000); $w .= ' AND id IN (' . ($ids ? implode(',', $ids) : '0') . ')'; } // تصدير المحدد فقط
    if (isset($SQ[$g['stat'] ?? ''])) $w .= ' AND ' . $SQ[$g['stat']];
    // البحث بيتجاهل فروق الكتابة: أ/إ/آ=ا، ة=ه، ى=ي، ؤ=و، ئ=ي، والتشكيل؛ والأرقام بتتدوّر في الرقم من غير مسافات
    $q = trim((string)($g['q'] ?? '')); if ($q !== '') { $col = "CONCAT_WS(' ', name, company, title, email, emails, tags)";
        foreach (['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي'] as $f => $r) $col = "REPLACE($col, '$f', '$r')";
        $ph = "REPLACE(REPLACE(REPLACE(CONCAT_WS(' ', phone, phones), ' ', ''), '-', ''), '+', '')"; $q = strtr($q, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
        // رقم مكتوب بفواصل يُبحث عنه كاملًا. وغيره كلمة كلمة بأي ترتيب، وكل كلمة يجب أن تطابق
        foreach (preg_match('/^[\d\s()+.\-]+$/', $q) ? [$q] : array_slice(preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY), 0, 8) as $wd) {
            $dg = preg_match('/^[\d\s()+.\-]+$/', $wd) ? ltrim(preg_replace('/\D/', '', $wd), '0') : ''; $w .= " AND (LOWER($col) LIKE ?" . (strlen($dg) >= 3 ? " OR $ph LIKE ?" : '') . (mb_strlen($wd) >= 3 ? ' OR id IN (SELECT lead_id FROM crm_deals WHERE workspace_id = ' . (int)ws('id') . ' AND (title LIKE ? OR ref LIKE ? OR our_ref LIKE ? OR ref_key = ?))' : '') . ')';
            $a[] = '%' . addcslashes(mb_strtolower(crm_ar_norm($wd)), '%_\\') . '%'; if (strlen($dg) >= 3) $a[] = '%' . $dg . '%'; if (mb_strlen($wd) >= 3) { $dl = '%' . addcslashes($wd, '%_\\') . '%'; array_push($a, $dl, $dl, $dl, opp_key($wd) ?: '-'); } } } // والفرص باسمها ورقمها
    foreach (['src' => 'source', 'stage' => 'stage', 'country' => 'country'] as $k => $col) { $v = trim((string)($g[$k] ?? '')); if ($v !== '') { $w .= " AND $col = ?"; $a[] = $v; } }
    if (($g['owner'] ?? '') !== '') { $w .= ' AND COALESCE(owner_id, 0) = ?'; $a[] = (int)$g['owner']; }
    if (($fd = crm_local_dt($g['from'] ?? ''))) { $w .= ' AND created_at >= ?'; $a[] = $fd; } /* اليوم بتوقيت الشركة */
    if (($td = crm_local_dt($g['to'] ?? ''))) { $w .= ' AND created_at < ?'; $a[] = date('Y-m-d H:i:s', strtotime($td . ' +1 day')); }
    $sorts = ['name' => 'name', 'company' => 'company', 'src' => 'source', 'stage' => 'FIELD(stage, ' . implode(', ', array_map(function ($k) { return db()->quote((string)$k); }, array_keys($stages))) . ')', /* ترتيب القمع لا الأبجدية */ 'last' => 'COALESCE(last_contact_at, created_at)', 'added' => 'created_at'];
    /* «آخر ملاحظة» بتاريخ آخر سجل كما يظهر في العمود، ومن لا سجل له آخرًا في الاتجاهين */
    $lastAct = "COALESCE((SELECT la.created_at FROM crm_acts la WHERE la.workspace_id = crm_leads.workspace_id AND la.lead_id = crm_leads.id AND la.kind <> 'stage' ORDER BY la.id DESC LIMIT 1), last_contact_at)";
    $dirS = (int)($g['dir'] ?? 1) < 0 ? ' DESC' : ' ASC'; $nullLast = ['next' => 'next_at', 'note' => $lastAct, 'value' => 'NULLIF(deal_value, 0)'][$g['sort'] ?? ''] ?? '';
    $ord = $nullLast !== '' ? "$nullLast IS NULL, $nullLast$dirS, id DESC"
        : (isset($sorts[$g['sort'] ?? '']) ? $sorts[$g['sort']] . $dirS . ', id DESC' : 'pinned DESC, id DESC');
    return [$w, $a, $ord];
};
$fetchRows = function (array $g) use ($buildWhere, $PAGE) {
    [$w, $a, $ord] = $buildWhere($g);
    $st = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE $w"); $st->execute($a); $total = (int)$st->fetchColumn();
    $off = max(0, (int)($g['page'] ?? 0)) * $PAGE; $GLOBALS['pr_by_stage'] = []; $GLOBALS['pr_qn'] = null;
    if (!$off) { $st = db()->prepare("SELECT stage, COUNT(*) n, COALESCE(SUM(deal_value), 0) v, SUM(phone IS NOT NULL AND phone <> '') p FROM crm_leads WHERE $w GROUP BY stage"); $st->execute($a);
        foreach ($st->fetchAll() as $x) { $GLOBALS['pr_by_stage'][(string)$x['stage']] = ['n' => (int)$x['n'], 'v' => (float)$x['v']]; if (!in_array($x['stage'], ['won', 'lost'], true)) $GLOBALS['pr_qn'] = (int)$GLOBALS['pr_qn'] + (int)$x['p']; } $GLOBALS['pr_qn'] = (int)$GLOBALS['pr_qn']; }
    /* الدرجة تُحسب ولا تُخزَّن: تُرتَّب أحدث 5000 عميل مطابق */
    if (($g['sort'] ?? '') === 'score') { $st = db()->prepare("SELECT id, stage, pipeline, source, phone, email, email_status, title, deal_value, last_contact_at, created_at, q_when, q_budget, referred_by FROM crm_leads WHERE $w ORDER BY id DESC LIMIT 5000"); $st->execute($a); $all = $st->fetchAll(); $sc = [];
        $q = db()->prepare('SELECT lead_id, COUNT(*) FROM crm_acts WHERE workspace_id = ? GROUP BY lead_id'); $q->execute([(int)ws('id')]); $an = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($all as $r) $sc[(int)$r['id']] = $r['stage'] === 'won' ? 100 : ($r['stage'] === 'lost' ? 0 : crm_score($r, (int)($an[$r['id']] ?? 0))[0]);
        $dn = (int)($g['dir'] ?? 1) < 0; uksort($sc, function ($x, $y) use ($sc, $dn) { return ($dn ? $sc[$y] <=> $sc[$x] : $sc[$x] <=> $sc[$y]) ?: $y <=> $x; }); $ids = array_slice(array_keys($sc), $off, $PAGE); if (!$ids) return [[], min($total, 5000)];
        $in = implode(',', $ids); return [db()->query("SELECT * FROM crm_leads WHERE id IN ($in) ORDER BY FIELD(id, $in)")->fetchAll(), min($total, 5000)]; }
    $st = db()->prepare("SELECT * FROM crm_leads WHERE $w ORDER BY $ord LIMIT $PAGE OFFSET $off"); $st->execute($a);
    return [$st->fetchAll(), $total];
};
$cols = 'pr-g';
$hasApollo = crm_has_key();
$syncAt = explode('|', (string)setting('tg_sync_' . $wid, ''))[0];
$syncDue = $syncAt === '' || strtotime($syncAt) < time() - 20 * 60;
$nexts = ['today' => t('النهارده'), '1d' => t('بكرة'), '3d' => t('بعد 3 أيام'), 'week' => t('الأسبوع الجاي'), 'none' => t('من غير متابعة')];
$srcIcon = ['inbox' => 'chat', 'comments' => 'chat', 'form' => 'file', 'ads' => 'megaphone', 'whatsapp' => 'chat', 'reveal' => 'eye', 'import' => 'upload', 'sheet' => 'grid', 'manual' => 'pencil', 'tender' => 'file'];

$ago = function ($d) { if (!$d) return ''; $n = (int)round((strtotime(fmt_date(date('Y-m-d H:i:s'), 'Y-m-d')) - strtotime(fmt_date($d, 'Y-m-d'))) / 86400); return $n <= 0 ? t('النهارده') : ($n === 1 ? t('امبارح') : t('من %s يوم', $n)); };
$canReveal = $hasApollo && can('crm.reveal');
// أيقونات الصفوف بتشاور على sprite واحد في الصفحة بدل ما كل صف يكرر الـ SVG (الصف بقى أخف بكتير)
$ri = function (string $n, string $c = 'w-5 h-5') { $n = isset(ui_icon_paths()[$n]) ? $n : 'chat'; return '<svg class="pi ' . $c . '"><use href="#pi-' . $n . '"/></svg>'; };
$ja = function (array $j) { return str_replace(['&', "'", '<'], ['&amp;', '&#39;', '&lt;'], (string)json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)); }; // بين علامتين مفردتين: الاقتباس لا يتضخم
$rowsHtml = function (array $rows) use ($open, $ja, $ri, $canReveal, $cols, $ago, $sources, $stages, $srcIcon, $wid, $lastVisit, $members, $canManage, $kinds) {
    if (!$rows) return '';
    $actN = []; $ids = array_map(function ($r) { return (int)$r['id']; }, $rows); $mvs = crm_moves_open($ids); $q = db()->prepare("SELECT DISTINCT lead_id FROM crm_deals WHERE workspace_id = ? AND status = 'open' AND lead_id IN (" . implode(',', $ids) . ')'); $q->execute([$wid]); $odl = array_flip($q->fetchAll(PDO::FETCH_COLUMN)); $q = db()->prepare('SELECT lead_id, COUNT(*) FROM crm_acts WHERE workspace_id = ? AND lead_id IN (' . implode(',', $ids) . ') GROUP BY lead_id'); $q->execute([$wid]); foreach ($q->fetchAll(PDO::FETCH_NUM) as $x) $actN[(int)$x[0]] = (int)$x[1];
    $wqL = can('inbox.reply') && function_exists('wq_leads') ? wq_leads($wid) : []; $lastAct = []; $q = db()->prepare("SELECT a.lead_id, a.kind, a.body, a.created_at FROM crm_acts a JOIN (SELECT lead_id, MAX(id) mid FROM crm_acts WHERE workspace_id = ? AND kind <> 'stage' AND lead_id IN (" . implode(',', $ids) . ") GROUP BY lead_id) m ON m.mid = a.id"); $q->execute([$wid]);
    foreach ($q->fetchAll() as $x) $lastAct[(int)$x['lead_id']] = ['kind' => (string)$x['kind'], 'body' => trim(preg_replace('/\s+/u', ' ', crm_act_tr((string)$x['body']))), 'created_at' => (string)$x['created_at']];
    ob_start(); ?>
      <?php foreach ($rows as $r): $r['name'] = crm_name_of($r); $late = !empty($r['phone_pending']) && !crm_phone_waiting($r); if ($late) $r['phone_pending'] = 0; $has = $r['phone'] || $r['email']; $wa = $r['phone'] ? crm_wa_digits($r['phone']) : '';
          $j = crm_lead_card($r, $actN[(int)$r['id']] ?? 0); ?>
        <div class="mk-row <?= $cols ?>" data-mk-row data-id="<?= (int)$r['id'] ?>" data-stage="<?= e($r['stage']) ?>" data-j='<?= $ja($j) ?>'>
          <input type="checkbox" data-mk-check aria-label="<?= e(t('تحديد') . ' ' . $r['name']) ?>">
          <?php $la = $lastAct[(int)$r['id']] ?? null; if ($la) $la['body'] = preg_match('/^🎙 voice:/u', (string)$la['body']) ? t('ملاحظة صوتية') : (string)preg_replace('/^[\x{2600}-\x{27BF}\x{1F300}-\x{1FAFF}]\x{FE0F}?\s+/u', '', (string)$la['body']); $due = $open($r) && $j['due']; $tg = array_slice(array_filter(array_map('trim', explode(',', (string)$r['tags']))), 0, 2); $sub = array_filter([(string)$r['company'], $sources[$r['source']] ?? $r['source']]); ?>
          <span class="pr-cn min-w-0">
            <b class="pr-nm <?= $has ? '' : 'dim' ?>"><?php if ((string)$r['created_at'] > $lastVisit): ?><i class="pr-newdot" title="<?= e(t('جديد من آخر زيارة')) ?>"></i><?php endif; ?><bdi dir="auto"><?= e($r['name'] === '-' ? t('عميل بلا اسم') : $r['name']) ?></bdi><button class="pr-pin<?= !empty($r['pinned']) ? ' on' : '' ?>" data-qpin></button><span class="pr-ownw"><?php if (can('crm.assign') && $members): $on = (int)$r['owner_id']; $onm = $members[$on] ?? ''; ?><button class="pr-own<?= $onm ? '' : ' none' ?>" data-qown<?= $onm ? ' title="' . e($onm) . '"' : '' ?>><?= $onm ? e(mb_strtoupper(mb_substr($onm, 0, 1))) : '' ?></button><?php endif; ?></span><?php if ($r['company']): ?><small class="pr-co"><?= $ri('building', 'w-3.5 h-3.5') ?><bdi title="<?= e($r['company']) ?>"><?= e($r['company']) ?></bdi></small><?php endif; ?><small class="pr-sub"><?= e(implode(' · ', array_filter([(string)$r['title'], $sources[$r['source']] ?? $r['source']]))) ?></small></b>
            <span data-c="next" class="<?= $r['next_at'] ? ($due ? 'pr-late' : 'pr-soon') : '' ?>"><?php if ($r['next_at']): ?><?= $ri($due ? 'alert' : 'calendar', 'w-3 h-3 inline -mt-0.5') ?> <?= e(!$open($r) && $j['due'] ? fmt_date($r['next_at'], 'd/m') : $j['next_s']) ?><?php elseif (!in_array($r['stage'], ['won', 'lost'], true)): ?><i class="pr-nx"><?= e(!$r['last_contact_at'] && empty($wqL[(string)$r['ext_id']]) ? t('لم يُتواصل معه بعد') : t('بلا موعد متابعة')) ?></i><?php endif; ?></span>
            <?= crm_move_strip($mvs[(int)$r['id']] ?? null) ?><?php if (($wa1 = (int)($wqL[(string)$r['ext_id']] ?? 0)) && $wa1 > (int)strtotime((string)$r['last_contact_at'])): ?><span class="pr-wait" title="<?= e(t('كتب إليكم: %s', act_ago(gmdate('Y-m-d H:i:s', $wa1)))) ?>"><?= $ri('chat', 'w-3.5 h-3.5') ?><?= e(t('ينتظر ردًّا')) ?></span><?php endif; ?><span class="pr-ctx"><?php foreach ($tg as $x): ?><i>#<?= e($x) ?></i><?php endforeach; ?><button class="pr-tagadd" data-qtag></button></span>
          </span>
          <span class="pr-cct"><?php $phs = array_values(array_filter(array_merge([(string)$r['phone']], json_decode((string)($r['phones'] ?? ''), true) ?: []))); $ems = array_values(array_filter(array_merge([(string)$r['email']], json_decode((string)($r['emails'] ?? ''), true) ?: []))); ?>
            <?php foreach ($phs as $i => $ph): $w = crm_wa_digits($ph); ?><span class="pr-cl" dir="ltr" data-k="phone" data-v="<?= e($ph) ?>"<?= $w ? ' data-w="' . e($w) . '"' : '' ?><?= $i ? ' data-x' : '' ?>><span class="pr-num<?= $i ? ' x' : '' ?>"><?= e($ph) ?></span></span><?php endforeach; ?>
            <?php if (!$phs && $late): ?><span class="pr-cl text-xs text-ink-500"><?= e(t('لم يجد Apollo رقمًا')) ?></span><?php endif; ?><?php if (!$phs && !empty($r['phone_pending'])): ?><span class="pr-cl pend"><?= $ri('refresh', 'w-3.5 h-3.5') ?><?= e(t('بنجيب الرقم من Apollo…')) ?></span><?php endif; ?>
            <?php foreach ($ems as $i => $em): ?><span class="pr-cl" dir="ltr" data-k="email" data-v="<?= e($em) ?>"<?= $i ? ' data-x' : '' ?>><?= $ri('mail', 'w-3.5 h-3.5') ?><a class="truncate pr-em" data-log="email" href="mailto:<?= e($em) ?>" title="<?= e($em) ?>"><?= e($em) ?></a><?php if (!$i && ($r['email_status'] ?? '') === 'verified'): ?><i class="pr-ver" title="<?= e(t('متأكد منه (Apollo)')) ?>"><?= $ri('check', 'w-3 h-3') ?></i><?php endif; ?></span><?php endforeach; ?>
            <?php if (preg_match('~^https?://~i', (string)$r['linkedin'])): ?><a class="pr-cl pr-li" href="<?= e($r['linkedin']) ?>" target="_blank" rel="noopener" data-mk-stop>in · LinkedIn</a><?php endif; ?>
            <span class="pr-cbtns"><button class="pr-cadd" data-qcadd></button><?php if ((!$phs || !$ems) && empty($r['phone_pending']) && $canReveal): ?><button type="button" class="pr-reveal" data-qreveal data-mk-stop title="<?= e(t('اكشف البيانات من Apollo')) ?>"><?= $ri('spark', 'w-3.5 h-3.5') ?><?= e(!$phs && !$ems ? t('اكشف') : (!$phs ? t('اكشف الرقم') : t('اكشف الإيميل'))) ?></button><?php endif; ?></span>
          </span>
          <span><button type="button" class="pr-st pr-st-<?= e($r['stage']) ?>" data-stage-pill data-qstage><?= e(crm_stage_name($r)) ?></button><?php if ($open($r) || $j['value']): ?><small class="pr-vs"><?php if ($j['value']): ?><b title="<?= e(t('قيمة الصفقة')) ?>"><?= e(number_format((float)$j['value'], fmod((float)$j['value'], 1) ? 2 : 0)) ?></b><?php endif; ?><?php if ($open($r)): ?><i title="<?= e(t('درجة الاهتمام من 100') . ($j['why'] ? ': ' . implode('، ', $j['why']) : '')) ?>"><?= (int)$j['score'] ?></i><?php endif; ?></small><?php endif; ?></span>
          <span class="pr-notec"><span class="pr-note" data-c="note" dir="auto" title="<?= e($la['body'] ?? '') ?>"><?= $la ? (preg_match('/^“(.+)” - (.{1,60})$/us', (string)$la['body'], $qm) ? '<bdi>' . e($qm[1]) . '</bdi> <small class="text-ink-500"><bdi>' . e($qm[2]) . '</bdi></small>' : e($la['body'] !== '' ? $la['body'] : ($kinds[$la['kind']][1] ?? $la['kind']))) : '<em>' . e(t('لسه مفيش')) . '</em>' ?></span><?php if ($la || $r['last_contact_at']): ?><small class="pr-nd"><?= $ri('calendar', 'w-3.5 h-3.5') ?><span data-c="ago"><?= $la ? e(fmt_date($la['created_at'], 'd/m/Y')) : e(fmt_date($r['last_contact_at'], 'd/m/Y')) ?></span></small><?php else: ?><small class="pr-nd hidden"><?= $ri('calendar', 'w-3.5 h-3.5') ?><span data-c="ago"></span></small><?php endif; ?></span>
                    <span class="pr-ufw"></span>
          <span class="pr-acts2"></span>
        </div>
      <?php endforeach; ?>
<?php return preg_replace('/>\s+</', '> <', (string)ob_get_clean()); };
// صفحات القايمة (بحث/فلاتر/ترتيب/تمرير)
if (($_GET['ajax'] ?? '') === 'rows') { [$rs, $tot] = $fetchRows($_GET); $J(['ok' => true, 'html' => $rowsHtml($rs), 'total' => $tot, 'n' => count($rs), 'stages' => $GLOBALS['pr_by_stage'] ?? [], 'qn' => $GLOBALS['pr_qn'] ?? null]); }
// "تحديد الكل": كل الـ ids اللي ماشية على الفلتر الحالي (للعمليات بالجملة)
if (($_GET['ajax'] ?? '') === 'ids') { [$w, $a, $ord] = $buildWhere($_GET); $st = db()->prepare("SELECT id FROM crm_leads WHERE $w ORDER BY $ord LIMIT 50001"); $st->execute($a); $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)); $J(['ok' => true, 'ids' => array_slice($ids, 0, 50000), 'more' => count($ids) > 50000]); }
// تصدير كل اللي ماشيين على الفلتر (CSV بيتكتب على طول من غير ما يتحمّل في الذاكرة)
if ($isExp || ($_GET['ajax'] ?? '') === 'export') {
    if (!$canExport) { http_response_code(403); header('Content-Type: text/plain; charset=utf-8'); exit(t('لا تملك صلاحية تصدير بيانات العملاء.')); }
    [$w, $a, $ord] = $buildWhere($isExp ? ['sel' => $_POST['sel'] ?? '0'] : $_GET); $q = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE $w"); $q->execute($a); log_activity('crm.export', (string)(int)$q->fetchColumn()); /* يُسجَّل قبل البدء: إلغاء التنزيل كان يُسقط السجل */
    $st = db()->prepare("SELECT * FROM crm_leads WHERE $w ORDER BY $ord"); $st->execute($a); session_write_close(); @set_time_limit(300); $dt = function ($v) { return $v ? fmt_date((string)$v, 'Y-m-d H:i') : ''; };
    header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store'); header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="leads-' . fmt_date(date('Y-m-d H:i:s'), 'Y-m-d') . '.csv"'); $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
    fputcsv($o, csv_safe([t('الاسم'), t('الرقم'), t('الإيميل'), t('أرقام إضافية'), t('إيميلات إضافية'), t('الشركة'), t('المسمى'), t('الدولة'), t('المصدر'), t('المرحلة'), t('المسؤول'), t('التاجات'), t('القيمة'), t('اتضاف'), t('آخر تواصل'), t('المتابعة الجاية')]));
    while ($r = $st->fetch()) fputcsv($o, csv_safe([$r['name'], $r['phone'], $r['email'], implode(' | ', json_decode((string)($r['phones'] ?? ''), true) ?: []), implode(' | ', json_decode((string)($r['emails'] ?? ''), true) ?: []), $r['company'], $r['title'], crm_country_label((string)$r['country']), $sources[$r['source']] ?? $r['source'], crm_stage_name($r), $members[(int)$r['owner_id']] ?? '', $r['tags'], crm_num_out($r['deal_value']), $dt($r['created_at']), $dt($r['last_contact_at']), $dt($r['next_at'])]));
    fclose($o); exit;
}
// طابور الاتصال: كل اللي ليهم رقم ومش مقفولين (مش بس اللي اتحمّلوا في الصفحة)
if (($_GET['ajax'] ?? '') === 'queue') {
    [$w, $a] = $buildWhere($_GET); $w .= " AND phone IS NOT NULL AND phone <> '' AND stage NOT IN ('won','lost')"; $q = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE $w"); $q->execute($a);
    $st = db()->prepare("SELECT * FROM crm_leads WHERE $w ORDER BY (next_at IS NOT NULL AND next_at <= ?) DESC, next_at IS NULL, next_at, id DESC LIMIT 300");
    $st->execute(array_merge($a, [$eodS])); $J(['ok' => true, 'total' => (int)$q->fetchColumn(), 'leads' => array_map(function ($r) { return crm_lead_card($r); }, $st->fetchAll())]);
}
// المكررين على كل العملاء: نفس آخر 9 أرقام في الرقم أو نفس الإيميل
if (($_GET['ajax'] ?? '') === 'dups') {
    /* لا يُعاد الفحص ما لم يتغير عميل: العدد وآخر رقم وآخر تعديل */
    $st = db()->prepare("SELECT CONCAT_WS('.', COUNT(*), MAX(id), UNIX_TIMESTAMP(MAX(updated_at))) FROM crm_leads WHERE $where"); $st->execute($args); $dk = 'crm_dups_' . $wid . '_' . (crm_sees_all() ? 0 : $uid); $sig = md5($st->fetchColumn() . '|' . implode(',', $plSel) . '|' . setting('crm_nodup_' . $wid, ''));
    $dc = json_decode((string)setting($dk, ''), true); $hit = is_array($dc) && ($dc['k'] ?? '') === $sig;
    $pairs = $hit ? $dc['p'] : []; $ids = []; foreach ($pairs as $p) foreach ($p as $i) $ids[(int)$i] = 1;
    if (!$hit) { $no = array_flip(json_decode((string)setting('crm_nodup_' . $wid, ''), true) ?: []);
    $st = db()->prepare("SELECT id, phone, phones, email, emails FROM crm_leads WHERE $where AND (phone <> '' OR email <> '' OR phones IS NOT NULL OR emails IS NOT NULL) ORDER BY id DESC LIMIT 20000"); $st->execute($args); // أحدث 20 ألف عميل بس: الكشف كان بيقرا الكل في الذاكرة
    $by = [];
    while ($r = $st->fetch()) { $id = (int)$r['id'];
        foreach (array_merge([(string)$r['phone']], json_decode((string)($r['phones'] ?? ''), true) ?: []) as $p) { $d = substr(preg_replace('/\D/', '', (string)$p), -9); if (strlen($d) >= 6) $by['p' . $d][$id] = 1; }
        foreach (array_merge([(string)$r['email']], json_decode((string)($r['emails'] ?? ''), true) ?: []) as $e) { $e = mb_strtolower(trim((string)$e)); if (strlen($e) >= 6) $by['e' . $e][$id] = 1; } }
    foreach ($by as $g) { if (count($g) < 2) continue; $x = array_keys($g);
        for ($i = 1; $i < count($x) && count($pairs) < 100; $i++) { $pk = min($x[0], $x[$i]) . '-' . max($x[0], $x[$i]); if (!isset($pairs[$pk]) && !isset($no[$pk])) { $pairs[$pk] = [$x[0], $x[$i]]; $ids[$x[0]] = 1; $ids[$x[$i]] = 1; } }
        if (count($pairs) >= 100) break; }
    save_setting($dk, json_encode(['k' => $sig, 'p' => array_values($pairs)])); }
    $leads = []; if ($ids) { $st = db()->prepare('SELECT * FROM crm_leads WHERE workspace_id = ? AND id IN (' . implode(',', array_keys($ids)) . ')'); $st->execute([$wid]); foreach ($st->fetchAll() as $r) $leads[(int)$r['id']] = crm_lead_card($r); }
    $J(['ok' => true, 'pairs' => array_values($pairs), 'more' => count($pairs) >= 100, 'leads' => $leads]);
}
/* أرقام الرأس لفتح الصفحة ولطلب stats بعد إجراء يغيّرها */
if (count($pipes) > 1) { $st = db()->prepare("SELECT COALESCE(NULLIF(pipeline, ''), 'sales') k, COUNT(*) n FROM crm_leads WHERE $whereAll GROUP BY k"); $st->execute($argsAll); $plCnt = array_column($st->fetchAll(), 'n', 'k'); }
$st = db()->prepare('SELECT COUNT(*) a, ' . implode(', ', array_map(function ($k, $c) { return "COALESCE(SUM($c), 0) `$k`"; }, array_keys($SQ), $SQ)) . " FROM crm_leads WHERE $where"); $st->execute($args);
$stat = array_map('intval', $st->fetch()); $stat['all'] = $stat['a']; unset($stat['a']);
if (($_GET['ajax'] ?? '') === 'stats') $J(['ok' => true, 'stat' => $stat, 'late' => $stat['late'] ? t('منها متأخرة: %s', number_format($stat['late'])) : '']);
$cnt = ['src' => [], 'stage' => [], 'country' => []];
foreach (['src' => 'source', 'stage' => 'stage', 'country' => 'country'] as $k => $col) { $st = db()->prepare("SELECT $col v, COUNT(*) n FROM crm_leads WHERE $where AND $col IS NOT NULL AND $col <> '' GROUP BY $col ORDER BY n DESC"); $st->execute($args); foreach ($st->fetchAll() as $x) $cnt[$k][(string)$x['v']] = (int)$x['n']; }
$st = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE $where AND created_at > ?"); $st->execute(array_merge($args, [$lastVisit])); $sinceN = (int)$st->fetchColumn();
[$rows, $total] = $fetchRows([]); $byStage = $GLOBALS['pr_by_stage'] ?? [];
$st = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE $where AND phone IS NOT NULL AND phone <> '' AND stage NOT IN ('won','lost')"); $st->execute($args); $qN = (int)$st->fetchColumn();

render(t('العملاء'), 'prospects', function () use ($sinceN, $uid, $wid, $byStage, $qN, $rowsHtml, $total, $PAGE, $cols, $pipes, $pl, $plSel, $plCnt, $ago, $rows, $sources, $stages, $members, $cnt, $stat, $hasApollo, $canReveal, $canManage, $syncDue, $srcIcon, $nexts, $kinds, $canExport, $viewsAll) {
    $sel = function (string $id, string $label, array $opts) { $h = '<label class="block text-xs text-ink-600">' . e($label) . '<select id="' . $id . '" class="input !mt-1 text-sm"><option value="">' . e(t('الكل')) . '</option>';
        foreach ($opts as $v => $l) $h .= '<option value="' . e((string)$v) . '">' . e($l) . '</option>'; return $h . '</select></label>'; };
    ?>
    <div id="pr" data-mk data-mk-total="<?= (int)$total ?>" data-mk-page="<?= (int)$PAGE ?>">
    <header class="ui-head"><div><p><?= e(t('كل العملاء من كل مكان في المنصة')) ?></p></div><?php pa_start(); ?>      <button type="button" popovertarget="pr-add-menu" class="btn-primary sl-new"><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('عميل جديد')) ?><?= ui_icon('chevron-down', 'w-3.5 h-3.5 opacity-60') ?></button>
      <div id="pr-add-menu" popover class="pr-menu"><button type="button" id="pr-add-btn"><span style="--c:#078248"><?= ui_icon('plus', 'w-5 h-5') ?></span><b><?= e(t('إضافة يدوي')) ?><small><?= e(t('اكتب الاسم والرقم')) ?></small></b></button>
        <button type="button" id="pr-card-btn"><span style="--c:#ea580c"><?= ui_icon('camera', 'w-5 h-5') ?></span><b><?= e(t('بطاقات العمل')) ?><small><?= e(t('صوّر بطاقة أو عدة بطاقات')) ?></small></b></button>
        <?php if ($canReveal): ?><button type="button" id="pr-li-btn"><span style="--c:#0a66c2"><?= ui_icon('link', 'w-5 h-5') ?></span><b><?= e(t('من لينكدإن')) ?><small><?= e(t('الصق الرابط ويجلب Apollo البيانات')) ?></small></b></button><?php endif; ?>
        <button type="button" id="pr-import-btn"><span style="--c:#147A4D"><?= ui_icon('upload', 'w-5 h-5') ?></span><b><?= e(t('استيراد ملف')) ?><small><?= e(t('Excel أو CSV، كذا عميل مرة واحدة')) ?></small></b></button></div>
<?php pa_end(); ?></header>
    <?php if ($hasApollo || crm_apollo_connected()) echo crm_key_banner(); ?>
    <?php if (count($pipes) > 1): $plAll = array_sum(array_map('intval', $plCnt)); $plLbl = $plSel ? implode('، ', array_map(function ($k) use ($pipes) { return $pipes[$k]; }, $plSel)) : t('كل الـ Pipelines'); ?>
    <div class="pr-plw"><button type="button" popovertarget="pr-plm" class="pr-plb"><?= ui_icon('route', 'w-4 h-4') ?><span><?= e($plLbl) ?></span><b><?= number_format($plSel ? array_sum(array_map(function ($k) use ($plCnt) { return (int)($plCnt[$k] ?? 0); }, $plSel)) : $plAll) ?></b><?= ui_icon('chevron-down', 'w-4 h-4 opacity-60') ?></button>
      <div id="pr-plm" popover class="pr-menu pr-plm"><form method="get" data-no-ajax><input type="hidden" name="p" value="prospects">
        <label class="pr-pla"><input type="checkbox" data-plall <?= $plSel ? '' : 'checked' ?>><span><?= e(t('الكل')) ?></span><b><?= number_format($plAll) ?></b></label>
        <?php foreach ($pipes as $k => $v): ?><label><input type="checkbox" value="<?= e($k) ?>" data-plk <?= !$plSel || in_array($k, $plSel, true) ? 'checked' : '' ?>><span><?= e($v) ?></span><b><?= number_format((int)($plCnt[$k] ?? 0)) ?></b></label><?php endforeach; ?>
        <input type="hidden" name="pl" value="<?= e(implode(',', $plSel)) ?>"><div class="flex gap-2 mt-2"><button class="pr-plgo btn-primary flex-1 !py-1.5 !text-xs"><?= e(t('عرض')) ?></button><?php if ($canManage): ?><a href="<?= e(url('crm_capture')) ?>#s-stages" class="btn-ghost !py-1.5 !text-xs" title="<?= e(t('إدارة الـ Pipelines')) ?>"><?= ui_icon('sliders', 'w-4 h-4') ?></a><?php endif; ?></div></form></div></div>
    <?php endif; ?>
    <button type="button" class="hidden" data-mk-stat="since" data-mk-test="" aria-hidden="true"></button>
    <?php $hs = ['newweek' => t('العملاء الجدد في آخر 7 أيام'), 'wonweek' => t('الصفقات الرابحة في آخر 7 أيام')][(string)($_GET['stat'] ?? '')] ?? ''; if ($hs !== ''): ?><button type="button" class="pr-since mb-3" data-mk-stat="<?= e((string)$_GET['stat']) ?>" data-mk-test=""><?= e($hs) ?></button><?php endif; ?>
    <?php $mvN = (int)db()->query('SELECT COUNT(*) FROM (' . crm_moves_sql() . ') x')->fetchColumn(); ?><button type="button" class="pr-since mb-3" data-mk-stat="moves" data-mk-test="" style="gap:.4rem"<?= $mvN || ($_GET['stat'] ?? '') === 'moves' ? '' : ' hidden' ?>><?= ui_icon('users', 'w-4 h-4') ?> <?= e(can('crm.assign') ? t('طلبات نقل تنتظر قرارك: %s', $mvN) : t('طلبات نقل أرسلتها: %s', $mvN)) ?></button>
    <?php if (($_GET['stat'] ?? '') === 'slalate'): ?><button type="button" class="pr-since mb-3" data-mk-stat="slalate" data-mk-test=""><?= e(t('تجاوزوا مهلة الرد ولم يُتواصل معهم')) ?></button><?php endif; ?>
    <div class="ui-kpis sl-strip" role="group" aria-label="<?= e(t('أرقام العملاء')) ?>">
      <?php foreach ([['_all', '', t('الكل'), $stat['all']], ['due', 'due=1', t('متابعات مستحقة'), $stat['due']],
          ['cold', 'cold=1', t('محتاجين اهتمام'), $stat['cold']], ['new', 'new=1', t('جدد آخر 7 أيام'), $stat['new']]] as [$k, $test, $l, $n]): ?>
        <button type="button" class="ui-kpi<?= $k === '_all' ? ' mk-on' : '' ?>" aria-pressed="<?= $k === '_all' ? 'true' : 'false' ?>" data-mk-stat="<?= $k ?>" data-mk-test="<?= e($test) ?>"><b data-stn="<?= $k === '_all' ? 'all' : e($k) ?>"><?= number_format($n) ?></b><span><?= e($l) ?><?php if ($k === 'due'): ?> <em class="pr-late" data-stlate><?= $stat['late'] ? e(t('منها متأخرة: %s', number_format($stat['late']))) : '' ?></em><?php endif; ?></span></button>
      <?php endforeach; ?>
    </div>

    <div class="mk-tools">
      <label class="mk-search"><?= ui_icon('search') ?><input type="search" data-mk-q maxlength="120" placeholder="<?= e(t('اسم، شركة، رقم، إيميل، تاج…')) ?>" aria-label="<?= e(t('اسم، شركة، رقم، إيميل، تاج…')) ?>"><kbd>/</kbd></label>
      <button type="button" popovertarget="pr-filters" class="btn-ghost"><?= ui_icon('filter', 'w-4 h-4') ?><?= e(t('فلاتر')) ?><span id="pr-fn" class="hidden rounded-full bg-brand-600 text-[#fff] text-[11px] px-1.5"></span></button>
      <label class="pr-sortw"><span class="sr-only"><?= e(t('ترتيب حسب')) ?></span><select id="pr-sort" class="input" title="<?= e(t('ترتيب حسب')) ?>"><?php foreach (['' => t('الأحدث إضافة'), 'name|1' => t('الاسم'), 'next|1' => t('أقرب متابعة'), 'last|-1' => t('أحدث تواصل'), 'last|1' => t('أقدم تواصل'), 'note|-1' => t('أحدث ملاحظة'), 'stage|1' => t('المرحلة'), 'value|-1' => t('أعلى قيمة صفقة'), 'score|-1' => t('أعلى درجة اهتمام'), 'added|1' => t('الأقدم إضافة')] as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
      <button type="button" id="pr-tight" class="btn-ghost pr-tightb" aria-pressed="false" title="<?= e(t('عرض مضغوط')) ?>" aria-label="<?= e(t('عرض مضغوط')) ?>"><?= ui_icon('list', 'w-4 h-4') ?></button>
      <span class="pr-shown text-xs text-ink-500 tabular-nums" title="<?= e(t('معروض')) ?>"><span data-mk-shown></span></span>
      <span id="pr-sync" class="text-xs text-ink-400 hidden"><?= ui_icon('refresh', 'w-3.5 h-3.5 inline animate-spin') ?> <?= e(t('بنجيب الجديد…')) ?></span>
      <span class="ms-auto"></span>
      <button type="button" id="pr-dups" class="pr-pill hidden"><?= ui_icon('users', 'w-4 h-4') ?><span></span></button>
      <div class="pr-view" role="group"><button type="button" data-view="list" aria-pressed="true" class="on" title="<?= e(t('قايمة')) ?>"><?= ui_icon('list', 'w-4 h-4') ?><span><?= e(t('قايمة')) ?></span></button><button type="button" data-view="board" aria-pressed="false" title="<?= e(t('لوحة المراحل')) ?>"><?= ui_icon('grid', 'w-4 h-4') ?><span><?= e(t('لوحة')) ?></span></button></div>
      <?php if ($fn = lj_fresh_n($wid, $uid)): ?><button type="button" id="pr-deck" class="btn-ghost" data-u="<?= e(url('crm_leads')) ?>"><?= ui_icon('users', 'w-4 h-4') ?><?= e(t('راجع الجدد')) ?><b class="pr-qn" data-fresh><?= $fn ?></b></button><?php endif; ?>
      <button type="button" id="pr-queue" class="btn-ghost"><?= ui_icon('phone', 'w-4 h-4') ?><?= e(t('طابور الاتصال')) ?><b class="pr-qn"></b></button>
      <?php if ($canManage || can('ads.view')): ?><button type="button" popovertarget="pr-more-menu" class="btn-ghost sl-more" aria-label="<?= e(t('المزيد')) ?>" title="<?= e(t('المزيد')) ?>"><?= ui_icon('dots', 'w-4 h-4') ?></button><div id="pr-more-menu" popover class="pr-menu"><form method="post" action="<?= e(url('crm_leads')) ?>" class="m-0 sl-sync" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="sync_ads"><button><span style="--c:#147A4D"><?= ui_icon('refresh', 'w-5 h-5') ?></span><b><?= e(t('مزامنة الإعلانات')) ?><small><?= e(t('هات عملاء فورمات الإعلانات الجداد')) ?></small></b></button></form></div><?php endif; ?>
    </div>

    <div id="pr-filters" popover class="m-0 w-[min(560px,94vw)] rounded-2xl border border-ink-200 bg-white p-4 shadow-2xl">
      <div class="pr-fq" role="group" aria-label="<?= e(t('بيانات العميل')) ?>"><?php foreach ([['phone', 'phone=1', t('لديهم رقم'), $stat['phone']], ['email', 'email=1', t('لديهم بريد'), $stat['email']], ['none', 'none=1', t('دون بيانات تواصل'), $stat['none']], ['ads', 'src=ads', t('من الإعلانات'), $stat['ads']], ['nonext', 'nonext=1', t('بلا خطوة تالية'), $stat['nonext']], ['openlost', 'openlost=1', t('خسرناهم وصفقاتهم مفتوحة'), $stat['openlost']]] as [$k, $test, $l, $n]): if ($k === 'openlost' && !$n) continue; ?><button type="button" class="pr-pill" aria-pressed="false" data-mk-stat="<?= $k ?>" data-mk-test="<?= e($test) ?>"><?= e($l) ?> <b data-stn="<?= e($k) ?>"><?= number_format($n) ?></b></button><?php endforeach; ?></div>
      <div class="grid sm:grid-cols-2 gap-3">
        <?= $sel('pf-src', t('المصدر'), array_combine(array_keys($cnt['src']), array_map(function ($k) use ($sources, $cnt) { return ($sources[$k] ?? $k) . ' (' . $cnt['src'][$k] . ')'; }, array_keys($cnt['src'])))) ?>
        <?= $sel('pf-stage', t('المرحلة'), array_combine(array_keys($cnt['stage']), array_map(function ($k) use ($stages, $cnt) { return ($stages[$k] ?? $k) . ' (' . $cnt['stage'][$k] . ')'; }, array_keys($cnt['stage'])))) ?>
        <?php if (crm_sees_all()): ?><?= $sel('pf-owner', t('المسؤول'), ['0' => t('من غير مسؤول')] + $members) ?><?php endif; ?>
        <?= $sel('pf-country', t('الدولة'), array_combine(array_map('strval', array_keys($cnt['country'])), array_map(function ($k) use ($cnt) { return crm_country_label((string)$k) . ' (' . $cnt['country'][$k] . ')'; }, array_keys($cnt['country'])))) ?>
        <label class="block text-xs text-ink-600"><?= e(t('اتضاف من')) ?><input type="date" id="pf-from" class="input !mt-1 text-sm"></label>
        <label class="block text-xs text-ink-600"><?= e(t('لحد')) ?><input type="date" id="pf-to" class="input !mt-1 text-sm"></label>
      </div>
      <div class="flex justify-between items-center mt-3"><button type="button" id="pf-reset" class="text-xs link"><?= e(t('امسح الفلاتر')) ?></button><button type="button" id="pf-save" class="btn-ghost !py-1 !text-xs"><?= ui_icon('star', 'w-4 h-4') ?><?= e(t('احفظ الفلتر ده')) ?></button></div>
    </div>

    <div class="mk-table">
      <div class="mk-head <?= $cols ?>"><input type="checkbox" data-mk-all aria-label="<?= e(t('تحديد الكل')) ?>"><span class="pr-all" aria-hidden="true"><?= e(t('تحديد الكل')) ?></span>
        <span role="button" tabindex="0" data-mk-sort="name"><?= e(t('العميل')) ?></span><span><?= e(t('التواصل')) ?></span><span role="button" tabindex="0" data-mk-sort="stage"><?= e(t('الحالة')) ?></span><span role="button" tabindex="0" data-mk-sort="note"><?= e(t('آخر ملاحظة')) ?></span><span role="button" tabindex="0" data-mk-sort="next" title="<?= e(t('رتّب بالمتابعة الجاية')) ?>"><?= e(t('متابعة سريعة')) ?></span><span></span></div>
      <div data-mk-body>
      <?= $rowsHtml($rows) ?>
      </div>
      <div data-mk-empty class="hidden"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('users', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e($rows ? t('لا توجد نتائج مطابقة') : t('لا يوجد عملاء بعد')) ?></div>
        <div class="ds-state-text"><?= e($rows ? t('غيّر البحث أو الفلاتر.') : t('يظهر هنا كل من يراسلك أو يعلّق أو يسجّل في نماذجك وإعلاناتك، ويمكنك أيضًا إضافة عميل أو استيراد ملف.')) ?></div>
        <div class="ds-state-actions"><?php if ($rows): ?><button type="button" class="btn-ghost" data-pr-clear><?= e(t('مسح البحث والتصفية')) ?></button><?php else: ?><button type="button" class="btn-primary" data-pr-first><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('عميل جديد')) ?></button><?php endif; ?></div></div></div>
    </div>
    <template id="pr-row-t">
      <div data-t="uf"><button type="button" class="pr-ufbtn" data-qufo data-mk-stop aria-expanded="false"><?= ui_icon('pencil', 'w-4 h-4') ?><?= e(t('إضافة متابعة')) ?></button><form class="pr-uf" data-no-ajax data-mk-stop><input name="note" dir="auto" autocomplete="off" placeholder="<?= e(t('ماذا حدث؟')) ?>" aria-label="<?= e(t('ماذا حدث؟')) ?>" maxlength="2000"><div><input type="datetime-local" data-dp-now name="at" aria-required="true" title="<?= e(t('المتابعة الجاية')) ?>" aria-label="<?= e(t('المتابعة الجاية')) ?>"><select name="stage" title="<?= e(t('المرحلة')) ?>" aria-label="<?= e(t('المرحلة')) ?>"><?php foreach ($stages as $sk => $sl): ?><option value="<?= e($sk) ?>"><?= e($sl) ?></option><?php endforeach; ?></select></div><div class="pr-uts"></div><div class="pr-ub"><button type="button" class="pr-utb" data-utadd data-ph="<?= e(t('عنوان المهمة')) ?>">+ <?= e(t('مهمة')) ?></button><button class="pr-us"><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('حفظ')) ?></button></div></form></div><div data-t="acts"><button type="button" class="pr-bview" data-qview data-mk-stop title="<?= e(t('عرض')) ?>" aria-label="<?= e(t('عرض')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button><button type="button" class="pr-bedit" data-qedit data-mk-stop title="<?= e(t('تعديل')) ?>" aria-label="<?= e(t('تعديل')) ?>"><?= ui_icon('pencil', 'w-4 h-4') ?></button>
            <span class="pr-bsm"><button type="button" class="pr-bexp" data-qexp data-mk-stop aria-expanded="false" title="<?= e(t('المتابعات السابقة')) ?>" aria-label="<?= e(t('المتابعات السابقة')) ?>"><?= ui_icon('chevron-down', 'w-4 h-4') ?></button></span></div>
      <div data-t="call"><a class="mk-act" data-log="call" title="<?= e(t('اتصال')) ?>" aria-label="<?= e(t('اتصال')) ?>"><?= ui_icon('phone', 'w-3.5 h-3.5') ?></a></div>
      <div data-t="wa"><a class="mk-act" data-log="wa" target="_blank" rel="noopener" title="<?= e(t('واتساب')) ?>" aria-label="<?= e(t('واتساب')) ?>"><?= ui_icon('chat', 'w-3.5 h-3.5') ?></a></div>
      <div data-t="main"><button type="button" class="pr-cdel pr-cmk" data-qcmain data-mk-stop title="<?= e(t('اجعله الأساسي')) ?>"><?= ui_icon('star', 'w-3 h-3') ?></button></div>
      <div data-t="del"><button type="button" class="pr-cdel" data-qcdel data-mk-stop title="<?= e(t('حذف')) ?>"><?= ui_icon('x', 'w-3 h-3') ?></button></div>
      <div data-t="own"><button title="<?= e(t('عيّن مسؤول')) ?>" aria-label="<?= e(t('المسؤول')) ?>" data-none="<?= e(t('من غير مسؤول')) ?>"><?= ui_icon('user_plus', 'w-3.5 h-3.5') ?></button></div>
      <div data-t="tag"><button title="<?= e(t('ضيف تاج')) ?>">+ <?= e(t('تاج')) ?></button></div><div data-t="cadd"><button><?= ui_icon('plus', 'w-3.5 h-3.5') ?><?= e(t('رقم أو إيميل')) ?></button></div><div data-t="stage"><button title="<?= e(t('غيّر المرحلة')) ?>"></button></div>
      <div data-t="pin"><button type="button" title="<?= e(t('ثبّته فوق')) ?>"><?= ui_icon('star', 'w-3.5 h-3.5') ?></button></div>
    </template><?php /* ما يتكرر في كل صف يصل مرة واحدة، وprospects.js يضعه في الصفوف */ ?>
    <div id="pr-board" class="pr-board hidden"></div>

    <div class="mk-bar" data-mk-bar>
      <span class="text-sm"><b data-mk-nsel>0</b> <?= e(t('محدد')) ?></span>
      <button type="button" data-mk-selall class="mk-selall hidden" data-t-all="<?= e(t('اختار كل الـ %s')) ?>" data-t-on="<?= e(t('كل الـ %s متحددين - إلغاء')) ?>"></button>
      <select id="pb-stage" aria-label="<?= e(t('المرحلة')) ?>"><option value=""><?= e(t('غيّر المرحلة…')) ?></option><?php foreach (count($plSel) === 1 ? crm_stages_in($plSel[0]) : $stages as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
      <?php if (can('crm.assign')): ?><select id="pb-owner" aria-label="<?= e(t('المسؤول')) ?>"><option value=""><?= e(t('عيّن مسؤول…')) ?></option><?php foreach ($members as $k => $l): ?><option value="<?= (int)$k ?>"><?= e($l) ?></option><?php endforeach; ?></select><?php endif; ?>
      <select id="pb-next" aria-label="<?= e(t('المتابعة')) ?>"><option value=""><?= e(t('حدد متابعة…')) ?></option><?php foreach ($nexts as $k => $l): ?><option value="<?= e($k) ?>"><?= e($l) ?></option><?php endforeach; ?></select>
      <button type="button" id="pb-tag"><?= ui_icon('hash', 'w-4 h-4 inline') ?> <?= e(t('تاج')) ?></button>
      <?php if ($hasApollo && can('crm.reveal')): ?><button type="button" id="pb-enrich"><?= ui_icon('spark', 'w-4 h-4 inline') ?> <?= e(t('اكشف بياناتهم')) ?></button><button type="button" id="pb-seq"><?= ui_icon('mail', 'w-4 h-4 inline') ?> Sequence</button><?php endif; ?>
      <button type="button" id="pb-mail"><?= ui_icon('mail', 'w-4 h-4 inline') ?> <?= e(t('إيميل')) ?></button>
      <button type="button" id="pb-wa"><?= ui_icon('chat', 'w-4 h-4 inline') ?> <?= e(t('واتساب')) ?></button>
      <select id="pb-more" aria-label="<?= e(t('المزيد')) ?>"><option value=""><?= e(t('المزيد…')) ?></option><option value="untag"><?= e(t('إزالة تاج')) ?></option><?php if (count($pipes) > 1) foreach ($pipes as $k => $l): ?><option value="pl:<?= e($k) ?>"><?= e(t('نقل إلى مسار: %s', $l)) ?></option><?php endforeach; ?><?php if ($canManage): ?><option value="del"><?= e(t('حذف')) ?></option><?php endif; ?></select>
      <?php if ($canExport): ?><button type="button" id="pb-csv"><?= ui_icon('download', 'w-4 h-4 inline') ?> <?= e(t('تصدير')) ?></button><?php endif; ?>
      <button type="button" data-mk-clear class="!px-2" title="<?= e(t('إلغاء التحديد')) ?>" aria-label="<?= e(t('إلغاء التحديد')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button>
    </div>
    </div>

    <svg width="0" height="0" style="position:absolute" aria-hidden="true"><?php foreach (ui_icon_paths() as $k => $d): ?><symbol id="pi-<?= e($k) ?>" viewBox="0 0 24 24"><path d="<?= e($d) ?>"/></symbol><?php endforeach; ?></svg>
    <?= lead_popup() ?>

    <dialog id="pr-add" aria-labelledby="pr-add-h" class="mk-dlg wsx-dlg !w-[min(520px,96vw)]">
      <div class="mk-dlg-head"><b id="pr-add-h" class="flex-1 text-ink-900"><?= e(t('عميل جديد')) ?></b><button type="button" data-close aria-label="<?= e(t('إغلاق')) ?>" class="p-2 rounded-xl text-ink-400 hover:bg-ink-100"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <form id="pr-add-f" class="p-5 grid grid-cols-2 gap-3 text-sm" data-no-ajax>
        <label class="col-span-2 pr-fl"><input name="name" required maxlength="255" placeholder=" " dir="auto"><span><?= e(t('الاسم')) ?> *</span></label>
        <label class="pr-fl"><input name="phone" maxlength="40" placeholder=" " dir="ltr" inputmode="tel"><span><?= e(t('الرقم')) ?></span></label>
        <label class="pr-fl"><input name="email" type="email" maxlength="255" placeholder=" " dir="ltr"><span><?= e(t('الإيميل')) ?></span></label>
        <label class="pr-fl"><input name="company" maxlength="255" placeholder=" " dir="auto"><span><?= e(t('الشركة')) ?></span></label>
        <label class="pr-fl"><input name="title" maxlength="255" placeholder=" " dir="auto"><span><?= e(t('المسمى')) ?></span></label>
        <p id="pr-add-dup" class="col-span-2 hidden rounded-xl bg-amber-50 p-2 text-xs text-amber-800"></p>
        <p class="col-span-2 text-[11px] text-ink-500"><?= e(t('لازم رقم أو إيميل. لو العميل موجود هيتدمج معاه بدل ما يتكرر.')) ?></p>
        <button class="btn-primary col-span-2"><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('أضف وافتح ملفه')) ?></button>
      </form>
    </dialog>

    <?php if ($canReveal): ?>
    <dialog id="pr-li" aria-labelledby="pr-li-h" class="mk-dlg wsx-dlg !w-[min(520px,96vw)]">
      <div class="mk-dlg-head"><b id="pr-li-h" class="flex-1 text-ink-900"><?= e(t('عميل من لينكدإن')) ?></b><button type="button" data-close aria-label="<?= e(t('إغلاق')) ?>" class="p-2 rounded-xl text-ink-400 hover:bg-ink-100"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <form id="pr-li-f" class="p-5 space-y-4" data-no-ajax>
        <label class="pr-fl"><input name="url" type="text" inputmode="url" dir="ltr" required placeholder=" " autocomplete="off"><span><?= e(t('رابط حساب لينكدإن')) ?></span></label>
        <div class="li-what">
          <label><input type="radio" name="what" value="email" checked><b><?= ui_icon('mail', 'w-4 h-4') ?> <?= e(t('الإيميل فقط')) ?></b><small><?= e(t('أسرع، ويستهلك رصيدًا أقل')) ?></small></label>
          <label><input type="radio" name="what" value="both"><b><?= ui_icon('phone', 'w-4 h-4') ?> <?= e(t('الإيميل ورقم الجوال')) ?></b><small><?= e(t('الرقم يصل خلال دقائق إن توفر')) ?></small></label>
        </div>
        <p class="li-msg hidden" role="alert"></p>
        <button type="submit" class="btn-primary w-full justify-center"><?= ui_icon('spark', 'w-4 h-4') ?> <?= e(t('اسحب البيانات بـ Apollo')) ?></button>
      </form>
    </dialog>
    <script<?= csp_nz() ?>>(function(){var d=document.getElementById('pr-li'),f=document.getElementById('pr-li-f'),b=document.getElementById('pr-li-btn');if(!d||!b)return;
      b.addEventListener('click',function(){var m=document.getElementById('pr-add-menu');if(m&&m.hidePopover)try{m.hidePopover()}catch(e){}f.reset();f.querySelector('.li-msg').classList.add('hidden');d.showModal();setTimeout(function(){f.url.focus()},50)});
      d.addEventListener('click',function(e){if(e.target===d||e.target.closest('[data-close]'))d.close()});
      f.addEventListener('submit',function(e){e.preventDefault();var btn=f.querySelector('[type=submit]'),msg=f.querySelector('.li-msg'),old=btn.innerHTML;btn.disabled=true;btn.innerHTML=<?= json_encode(t('يبحث Apollo…'), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>;msg.classList.add('hidden');
        var fd=new FormData(f);fd.append('action','li_pull');fd.append('_csrf',<?= json_encode(csrf_token()) ?>);
        fetch(<?= json_encode(url('prospects'), JSON_HEX_TAG) ?>,{method:'POST',body:fd,credentials:'same-origin',headers:{'X-CSRF-Token':<?= json_encode(csrf_token()) ?>}}).then(function(r){return r.text()}).then(function(t){return JSON.parse(t.slice(t.indexOf('{')))}).then(function(j){
          if(!j.ok)throw new Error(j.error||'');if(window.fxToast)fxToast(j.pending?<?= json_encode(t('أُضيف العميل، والرقم سيصل خلال دقائق إن توفر.')) ?>:<?= json_encode(t('أُضيف العميل ✓')) ?>,'success');location.href=j.open;
        }).catch(function(x){msg.textContent=x.message||<?= json_encode(t('تعذّر جلب البيانات.')) ?>;msg.classList.remove('hidden');btn.disabled=false;btn.innerHTML=old});});})();</script>
    <?php endif; ?>
    <dialog id="pr-merge" aria-labelledby="pr-merge-h" class="mk-dlg wsx-dlg !w-[min(760px,96vw)]">
      <div class="mk-dlg-head"><b id="pr-merge-h" class="flex-1 text-ink-900"><?= e(t('دمج العملاء المكررين')) ?></b><span id="pr-mg-pos" class="text-xs text-ink-500 tabular-nums" dir="ltr"></span><button type="button" data-close aria-label="<?= e(t('إغلاق')) ?>" class="p-2 rounded-xl text-ink-400 hover:bg-ink-100"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="p-5"><p class="text-xs text-ink-500 mb-3"><?= e(t('اختار النسخة اللي هتفضل، واضغط على أي قيمة من التانية عشان تاخدها. السجل والصفقات والمهام بتتجمع في عميل واحد.')) ?></p><div id="pr-mg"></div>
        <div class="flex items-center gap-2 mt-4"><button type="button" id="pr-mg-skip" class="btn-ghost"><?= e(t('مش مكررين، اللي بعده')) ?></button><button type="button" id="pr-mg-go" class="btn-primary ms-auto"><?= ui_icon('users', 'w-4 h-4') ?><?= e(t('ادمجهم')) ?></button></div></div>
    </dialog>

    <dialog id="pr-seq" aria-labelledby="pr-seq-h" class="mk-dlg wsx-dlg !w-[min(480px,96vw)]">
      <div class="mk-dlg-head"><b id="pr-seq-h" class="flex-1 text-ink-900"><?= e(t('أضفهم إلى تسلسل في Apollo')) ?></b><button type="button" data-close aria-label="<?= e(t('إغلاق')) ?>" class="p-2 rounded-xl text-ink-400 hover:bg-ink-100"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="p-5 space-y-3 text-sm"><div id="pr-seq-l" class="space-y-1.5"></div><label class="block text-xs text-ink-600"><?= e(t('هيتبعت من')) ?><select id="pr-seq-acc" class="input !mt-1 text-sm"></select></label>
        <p class="text-[11px] text-ink-500"><?= e(t('اللي مالهوش إيميل هيتشال لوحده.')) ?></p><button type="button" id="pr-seq-go" class="btn-primary w-full" disabled><?= e(t('ضيفهم')) ?></button></div>
    </dialog>

    <dialog id="pr-import" aria-labelledby="pr-import-h" class="mk-dlg wsx-dlg !w-[min(620px,96vw)]">
      <div class="mk-dlg-head"><b id="pr-import-h" class="flex-1 text-ink-900"><?= e(t('استيراد عملاء أو فرص من ملف')) ?></b><button type="button" data-close aria-label="<?= e(t('إغلاق')) ?>" class="p-2 rounded-xl text-ink-400 hover:bg-ink-100"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="p-5 space-y-3 text-sm">
        <p class="text-xs text-ink-500"><?= e(t('ملف Excel (.xlsx أو .xls) أو CSV فيه سطر للعناوين. الأعمدة بتتعرف لوحدها: الاسم، الموبايل، الإيميل، الشركة، المسمى، الدولة، تاجات، ملاحظة. أي صف من غير رقم ولا إيميل بيتشال، والمكرر بيتدمج.')) ?></p>
        <p class="text-xs text-ink-500"><?= e(t('وإن كان الملف فيه فرص أو طلبات عروض، عرفنا أعمدتها وعرضنا ما سيحدث قبل أن تؤكد.')) ?></p>
        <label tabindex="0" class="block rounded-2xl border-2 border-dashed border-ink-200 p-6 text-center cursor-pointer hover:border-brand-400 hover:bg-brand-50/40 transition"><input type="file" id="pr-file" accept=".csv,.xlsx,.xls,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" class="hidden"><?= ui_icon('upload', 'w-6 h-6 mx-auto text-ink-400') ?><span class="block mt-2 text-ink-600" id="pr-file-l"><?= e(t('اختار الملف أو اسحبه هنا')) ?></span></label>
        <div id="pr-map" class="hidden space-y-2"></div>
        <div id="pr-imp-res" class="hidden space-y-2" role="status"></div>
        <button type="button" id="pr-import-go" class="btn-primary w-full hidden"></button>
      </div>
    </dialog>

<style>
#pr .mk-head,#pr .mk-head span{color:rgb(var(--ink-600))}#pr .mk-row a[href^="mailto:"],#pr .mk-row a[href^="tel:"],#pr .mk-row [data-qreveal]{color:rgb(var(--brand-700))}#pr .mk-row [data-c=note],#pr .mk-row [data-c=note] em,#pr .mk-row .pr-nx{color:rgb(var(--ink-600))}#pr .ui-kpi{text-align:start;cursor:pointer}#pr .ui-kpi:hover{border-color:rgb(var(--brand-500))}#pr .ui-kpi.mk-on{border-color:rgb(var(--brand-600));background:rgb(var(--brand-50))}
.pr-vw{display:inline-flex;align-items:center}.pr-views .pr-vx{padding-inline:.45rem;margin-inline-start:-.35rem}.mk-head [role=button]:focus-visible{outline:2px solid rgb(var(--brand-600));outline-offset:2px;border-radius:4px}
.pr-cst{max-width:7rem;border:1px solid rgb(var(--ink-200));border-radius:.5rem;background:rgb(var(--surface));color:rgb(var(--ink-700));font-size:.75rem;padding:.15rem .3rem;min-height:1.75rem}
.pr-uf .pr-uts{display:grid;gap:.35rem}.pr-uf .pr-uts:empty{display:none}.pr-uf .pr-ut{display:flex;gap:.3rem;align-items:center}.pr-uf .pr-ut button{flex:none;width:2rem!important;height:2rem!important;padding:0!important;display:grid;place-items:center;border-radius:9px;background:transparent!important;box-shadow:none!important;color:rgb(var(--ink-400));border:1px solid rgb(var(--ink-200));font-size:1rem}.pr-uf .pr-ut button:hover{color:#dc2626;border-color:#fca5a5}.pr-uf>div input[type=datetime-local],.pr-uf>div select{height:2rem!important}
.pr-uf .pr-ut input{flex:1;min-width:0;height:2rem;border-radius:9px;border:1px solid rgb(var(--ink-200));background:rgb(var(--ink-50));font-size:.8rem;padding:0 .55rem;outline:none}
.pr-uf .pr-ub{display:flex;gap:.4rem}
.pr-uf .pr-ub .pr-utb{flex:none;width:auto;background:transparent!important;color:rgb(var(--ink-600));border:1px dashed rgb(var(--ink-300));border-radius:9px;height:2rem;padding:0 .7rem;font-size:.8rem;font-weight:700}
.pr-uf .pr-ub .pr-utb:hover{color:rgb(var(--brand-600));border-color:rgb(var(--brand-600))}.pr-uf .pr-ub .pr-utb.on{color:rgb(var(--brand-600));border-color:rgb(var(--brand-200));background:rgb(var(--brand-50))!important}
.pr-uf .pr-ub .pr-us,.pr-uf .pr-ub .pr-us:hover{background:linear-gradient(135deg,rgb(var(--brand-600,37 99 235)),rgb(var(--brand-600)));box-shadow:0 2px 6px -2px rgb(37 235 136/.5)}.pr-uf .pr-ub .pr-us{flex:1;display:flex;align-items:center;justify-content:center;gap:.35rem;height:2rem;border-radius:9px;font-size:.85rem;font-weight:800;color:#fff}
.dark .pr-uf .pr-ut input{background:rgb(var(--ink-50));border-color:rgba(255,255,255,.1);color:rgb(var(--ink-700))}.dark .pr-uf .pr-ub .pr-utb{color:rgb(var(--ink-600));border-color:rgba(255,255,255,.2)}
</style>
    <script<?= csp_nz() ?>>window.PR = <?= json_encode(['csrf' => csrf_token(), 'oc' => crm_call_outcomes(), 'sinceN' => $sinceN, 'members' => (object)$members, 'nexts' => $nexts, 'stages' => $stages, 'views' => $viewsAll(), 'manage' => $canManage, 'nxNone' => t('بلا موعد متابعة'), 'plSel' => implode(',', $plSel), 'pl' => $pl, 'byStage' => (object)$byStage, 'qN' => $qN, 'importUrl' => url('crm_leads'), 'P' => ['api' => url('crm_leads'), 'stages' => $stages, 'queue' => !empty($_GET['queue']), 'T' => ['due' => t('متابعة النهارده'), 'drop' => t('اسحب هنا'), 'empty' => t('مفيش'), 'qNone' => t('مفيش عملاء ليهم رقم في القايمة المعروضة.'), 'dups' => t('%s مكررين'), 'undo' => t('تراجع'), 'delAskN' => t('حذف %s من العملاء؟ يمكن استعادتهم خلال 30 يومًا.'), 'delDoneN' => t('حُذف %s من العملاء.'), 'backN' => t('استُرجع %s من العملاء.'), 'undone' => t('تم التراجع.'), 'plAsk' => t('نقل %s من العملاء إلى مسار «%s»؟ من كانت مرحلته غير موجودة فيه يبدأ من «جديد».'), 'untagQ' => t('اكتب التاج الذي تريد إزالته'), 'vEdit' => t('تعديل الفلتر'), 'vNameL' => t('اسم الفلتر'), 'vNow' => t('حفظ التصفية المعروضة الآن فيه'), 'vTeam' => t('يظهر لكل الفريق'), 'vShared' => t('مشترك مع الفريق'), 'vDelB' => t('حذف الفلتر'), 'save' => t('حفظ'), 'mailStop' => t('الإرسال لم يكتمل. هل توقفه الآن؟'), 'mailStopB' => t('إيقاف الإرسال'), 'mailPart' => t('أُرسلت الرسالة إلى %s من %s.'), 'mailRetry' => t('انقطع الاتصال بعد %s من %s. اضغط «إرسال» للإكمال، ولن تصل الرسالة مرتين إلى أحد.'), 'impDone' => t('النتيجة: %s جديد، و%s دُمج، و%s لم يُستورد.'), 'impMate' => t('%s منها مسجّل لزميل آخر.'), 'impBad' => t('تنزيل الصفوف المرفوضة'), 'impWhy' => t('سبب الرفض'), 'impOk' => t('عرض العملاء'), 'bad' => ['contact' => t('لا رقم ولا بريد صحيح'), 'mate' => t('مسجّل لزميل آخر'), 'err' => t('تعذّر حفظ الصف')], 'tight' => t('عرض مضغوط'), 'qOver' => t('تعرض القائمة أول %s من %s عميل. أكملهم ثم افتحها من جديد للبقية.'), 'idsOver' => t('سيُطبَّق على أول 50,000 عميل فقط. ضيّق التصفية للبقية.'), 'more' => t('عرض المزيد (%s)'), 'colErr' => t('تعذّر تحميل بقية العمود.'), 'again' => t('أعد المحاولة'), 'ocQ' => t('المكالمة كانت إزاي؟'), 'bmT' => t('إيميل جماعي'), 'bmTo' => t('سيُرسل إلى كل عناوين البريد لـ %s عميل محدد'), 'bmSub' => t('العنوان'), 'bmBody' => t('الرسالة'), 'bmHint' => t('{name} الاسم الأول، {company} الشركة'), 'bmSend' => t('إرسال'), 'connect' => t('اربط الآن'), 'bmProg' => t('جارٍ الإرسال… %s من %s'), 'bmDone' => t('تم إرسال %s إيميل لـ %s عميل'), 'bmSkip' => t('تم تخطي %s (بلا بريد أو ألغى الاشتراك)'), 'bmFail' => t('فشل %s'),
        'waT' => t('قائمة واتساب'), 'waMsg' => t('الرسالة (اختياري)'), 'waN' => t('%s رقم لـ %s عميل'), 'waOpen' => t('افتح'), 'waCopy' => t('انسخ كل الأرقام'), 'waNone' => t('لا توجد أرقام للعملاء المحددين.'), 'waNote' => t('لا يسمح واتساب بالإرسال الآلي من رقمك الشخصي، لذلك يُفتح كل رقم في محادثة والرسالة جاهزة.'), 'cAddQ' => t('أضف رقمًا أو بريدًا إلكترونيًا'), 'cPh' => t('رقم'), 'cEm' => t('إيميل'), 'cPhP' => t('مثال: 01001234567'), 'cEmP' => t('name@company.com'), 'cDelQ' => t('حذف %s؟'), 'cAdded' => t('تمت الإضافة ✓'), 'cMkDone' => t('تم تعيينه أساسيًا ✓'), 'cSave' => t('إضافة'), 'revealing' => t('بنكشف من Apollo…'), 'revealed' => t('اتكشفت البيانات ✓'), 'xNote' => t('ملاحظة سريعة…'), 'xWhen' => t('المتابعة الجاية'), 'xStage' => t('المرحلة'), 'xSave' => t('حفظ'), 'xNeedAt' => t('حدد موعد المتابعة القادمة'), 'xHist' => t('آخر المتابعات'), 'xPrev' => t('المتابعات السابقة'), 'xNone' => t('لسه مفيش متابعات.'), 'xOpen' => t('افتح ملفه'), 'xPart' => t('حُفظ جزء، وبقي في النموذج ما لم يُحفظ.'), 'xEmpty' => t('اكتب ملاحظة أو حدد ميعاد أو غيّر المرحلة'), 'tagQ' => t('ضيف تاج'), 'tagPh' => t('اكتب تاج واضغط Enter'), 'pinned' => t('اتثبّت فوق'), 'unpinned' => t('اتشال التثبيت'), 'waQ' => t('ابعت رسالة'), 'waEmpty' => t('رسالة فاضية'), 'waEdit' => t('عدّل القوالب'), 'waDone' => t('واتساب'), 'since' => t('%s جديد من آخر زيارة'), 'qOwn' => t('المسؤول'), 'noOwn' => t('من غير مسؤول'), 'qNext' => t('المتابعة'), 'qStage' => t('المرحلة'), 'qDone' => t('اتحدّث ✓'), 'showNew' => t('اعرضهم الآن'), 'vName' => t('اسم الفلتر (مثلًا: مهتمين من الإعلانات)'), 'vSaved' => t('اتحفظ الفلتر ⭐'), 'vDel' => t('امسح الفلتر ده؟'), 'vEmpty' => t('اختار فلتر أو اكتب بحث الأول'), 'vTitle' => t('فلاتر محفوظة'), 'working' => t('بنشتغل… %s / %s'), 'bigAsk' => t('سيُطبَّق الإجراء على %s من العملاء. هل تريد المتابعة؟'),
        'keep' => t('دي اللي هتفضل'), 'merged' => t('اتدمج ✓'), 'mgUndo' => t('دُمج العميلان. يمكنك التراجع خلال 30 يومًا.'), 'mgAsk' => t('دمج «%a» في «%b»؟ تنتقل إليه الصفقات والمهام والمواعيد والسجل والأرقام والعناوين الإضافية، ثم تُنقل نسخة «%a» إلى المحذوفات. يمكنك التراجع خلال 30 يومًا.'), 'mgDrop' => t('قيم لن تبقى في البطاقة وتُكتب في السجل: %s'), 'mgOk' => t('دمج العميلين'), 'mgDone' => t('خلصنا الدمج'), 'dupFound' => t('موجود قبل كده: %s - هيتدمج معاه.'), 'seqLoad' => t('بنجيب الـ Sequences…'), 'noSeq' => t('مفيش Sequences في Apollo.'), 'enriched' => t('اتكشف %s'), 'added' => t('اتضاف ✓'), 'addDup' => t('هذه البيانات مسجّلة باسم «%s». هل نفتح ملفه ونكمل خاناته الفارغة بما كتبته؟'), 'addOpen' => t('افتح ملفه'), 'f' => ['name' => t('الاسم'), 'phone' => t('الرقم'), 'email' => t('الإيميل'), 'company' => t('الشركة'), 'title' => t('المسمى'), 'stage' => t('المرحلة'), 'country' => t('الدولة')]]], 'selfUrl' => url('prospects'), 'findUrl' => url('crm_find'), 'leadUrl' => url('crm_leads'), 'syncDue' => $syncDue,
        'xlsLib' => 'assets/vendor/xlsx-0.20.3.full.min.js?v=' . APP_VERSION, 'stages' => $stages, 'board' => count($plSel) === 1 ? crm_stages_in($plSel[0]) : $stages, 'members' => $members,
        'L' => ['close' => t('إغلاق'), 'call' => t('اتصال'), 'wa' => t('واتساب'), 'moveTo' => t('انقل إلى مرحلة'), 'mailAsk' => t('سترسل الرسالة إلى %s من العملاء المحددين. هل تريد المتابعة؟'), 'mailCut' => t('انقطع الاتصال. لم يُرسل إلى %s بعد.'), 'badFile' => t('الملف غير مدعوم. استخدم CSV أو Excel.'), 'xNoMap' => t('اربط عمود الرقم أو البريد على الأقل.'), 'revAsk' => t('سيُستهلك رصيد Apollo لكشف بيانات %s من العملاء. هل تريد المتابعة؟'), 'revOver' => t('يُكشف 25 عميلًا في كل مرة. أكمل الباقي بعد التحديث.'), 'partial' => t('نُفّذ على %s، وتُخطّي %s.'), 'waOver' => t('عُرض أول 500 عميل فقط. المتبقي: %s.'), 'impOver' => t('استورد %s من %s…'), 'card' => t('افتح ملف %s'), 'seqOver' => t('أُضيف %s إلى التسلسل، وتُخطّي %s.'), 'vDelL' => t('احذف الفلتر')] + lead_popup_L()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/mk-list.js?v=<?= asset_v('assets/mk-list.js') ?>"></script>
    <script src="assets/lead-popup.js?v=<?= asset_v('assets/lead-popup.js') ?>"></script>
    <script src="assets/prospects.js?v=<?= asset_v('assets/prospects.js') ?>"></script>
    <script src="assets/extract.js?v=<?= asset_v('assets/extract.js') ?>"></script>
    <script<?= csp_nz() ?>>window.PCARD = <?= json_encode(['api' => url('crm_capture'), 'csrf' => csrf_token(), 'pl' => $pl, 'W' => vcd_lead_words()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/card-ask.js?v=<?= asset_v('assets/card-ask.js') ?>"></script>
    <script src="assets/pr-card.js?v=<?= asset_v('assets/pr-card.js') ?>"></script>
    <script src="assets/biz-cards.js?v=<?= asset_v('assets/biz-cards.js') ?>"></script>
    <script type="application/json" id="lj-w"><?= lj_words() ?></script>
    <script src="assets/prospects-pro.js?v=<?= asset_v('assets/prospects-pro.js') ?>"></script>
    <link rel="stylesheet" href="assets/deck.css?v=<?= asset_v('assets/deck.css') ?>"><link rel="stylesheet" href="assets/lead-journey.css?v=<?= asset_v('assets/lead-journey.css') ?>">
    <script src="assets/deck.js?v=<?= asset_v('assets/deck.js') ?>"></script><script src="assets/lead-journey.js?v=<?= asset_v('assets/lead-journey.js') ?>"></script>
    <?php
});
