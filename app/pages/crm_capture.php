<?php
require_once __DIR__ . '/../partials/hubx_t.php';
/** المصادر والإعدادات: أدوات جمع العملاء، وإعدادات المتابعة لمدير العملاء */
$wid = (int)ws('id'); $uid = (int)(current_user()['id'] ?? 0);
$mgr = can('crm.manage') || is_ws_owner();
$J = function (array $d, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
$S = function (string $k, int $max = 255) { $v = $_POST[$k] ?? ''; return is_scalar($v) ? mb_substr(trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$v)), 0, $max) : ''; };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = $S('action', 30); $ajax = !empty($_POST['ajax']) || stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') !== false;
    $end = function (bool $ok, string $msg, string $to, array $x = []) use ($J, $ajax) { if ($ajax) $J(['ok' => $ok] + ($ok ? ['msg' => $msg] : ['error' => $msg]) + $x, $ok ? 200 : 422); flash($ok ? 'success' : 'error', $msg); redirect(url('crm_capture') . '#' . $to); };
    // إعدادات الشركة لمدير العملاء، أما البطاقة وروابط واتساب والإحالة فلكل من يرى العملاء
    $mgrOnly = ['lp_save' => 'lp', 'lp_del' => 'lp', 'sheet_save' => 'sheet', 'sheet_map' => 'sheet', 'sheet_run' => 'sheet', 'ref_cfg' => 'ref', 'ref_paid' => 'ref', 'wa_edit' => 'wa'];
    if (isset($mgrOnly[$a]) && !$mgr) $end(false, t('هذا الإجراء متاح لمدير العملاء فقط.'), $mgrOnly[$a]);
    try {
        if ($a === 'lp_save') {
            $slug = substr(trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($S('slug', 80))), '-'), 0, 40); $slug = trim($slug, '-') ?: 'p' . bin2hex(random_bytes(3));
            $row = ['slug' => $slug, 'on' => !empty($_POST['on']) ? 1 : 0, 'title' => $S('title', 140), 'sub' => $S('sub', 240), 'body' => $S('body', 3000), 'img' => $S('img', 601), 'cta' => $S('cta', 60), 'form' => $S('form', 20),
                'color' => preg_match('/^#[0-9a-f]{6}$/i', $S('color', 7)) ? $S('color', 7) : '#078248', 'wa' => '', 'wa_url' => ''];
            if ($row['title'] === '') $end(false, t('اكتب عنوان الصفحة.'), 'lp');
            if ($row['img'] !== '' && (strlen($row['img']) > 600 || !preg_match('~^https://~i', $row['img']) || !filter_var($row['img'], FILTER_VALIDATE_URL))) $end(false, t('رابط الصورة غير صحيح. يجب أن يبدأ بـ https:// ولا يتجاوز 600 حرف.'), 'lp');
            if ($row['form'] !== '' && !frm_get($wid, $row['form'])) $end(false, t('النموذج المختار لم يعد موجودًا. اختر نموذجًا آخر.'), 'lp');
            // صفحة جديدة: الضغطة الثانية والطلب المعاد بعد انقطاع يجدان الصفحة التي أنشأها الأول. القفل يمنع أن يمرّا معًا
            if ($S('old', 60) === '') {
                if (!ai_lock('lp_new', $wid, 10)) $end(false, t('حفظ سابق ما زال يعمل. حاول بعد لحظات.'), 'lp');
                $rid = preg_match('/^[a-z0-9]{8,40}$/i', $S('rid', 40)) ? $S('rid', 40) : '';
                if ($rid !== '') foreach (setting_json_edit('crm_lp_' . $wid, function (array $all) { return $all; }) as $x) if (is_array($x) && ($x['rid'] ?? '') === $rid) $end(true, t('حُفظت الصفحة.'), 'lp');
                $row['rid'] = $rid;
            }
            if ($S('wa', 40) !== '') { $wl = cap_wa_link($S('wa', 40), mb_substr($row['title'], 0, 70), 'LP /' . $slug); $row['wa_url'] = $wl['short']; preg_match('~wa\.me/(\d+)~', $wl['url'], $m); $row['wa'] = $m[1] ?? ''; }
            $old = $S('old', 60); $rev = $S('rev', 20); $now = '';
            setting_json_edit('crm_lp_' . $wid, function (array $all) use ($row, $old, $slug, $rev, &$now) {
                $all = array_values(array_filter($all, 'is_array')); $at = null;
                foreach ($all as $i => $x) { $s = (string)($x['slug'] ?? ''); if ($s === $slug && $s !== $old) throw new CrmException(t('هذا الرابط مستخدم في صفحة أخرى. اختر اسمًا آخر.')); if ($old !== '' && $s === $old) $at = $i; }
                if ($old !== '' && $at === null) throw new CrmException(t('هذه الصفحة حُذفت أو تغيّر رابطها. حدّث القائمة ثم أعد المحاولة.')); // لا نعيد إنشاء صفحة حذفها زميل
                if ($at !== null && $rev !== '' && ($cur = lp_rev($all[$at])) !== $rev) { $now = $cur; throw new CrmException(t('عدّل زميل هذه الصفحة بعد أن فتحتها، ولم يُحفظ تعديلك. ما كتبته باقٍ في النموذج.')); }
                if ($at === null) { if (count($all) >= 30) throw new CrmException(t('وصلت إلى الحد الأقصى (30 صفحة). احذف صفحة قديمة أولًا.')); $all[] = $row; }
                else { $row['rid'] = (string)($all[$at]['rid'] ?? ''); $row['views'] = (int)($all[$at]['views'] ?? 0); $was = (array)($all[$at]['was'] ?? []); if ($old !== $slug) $was[] = $old; $row['was'] = array_values(array_slice(array_diff(array_unique($was), [$slug]), -5)); $all[$at] = $row; } // الروابط السابقة تبقى تعمل
                return $all;
            });
            if ($old !== '' && $old !== $slug) lp_hits_move($wid, $old, $slug);
            log_activity('crm.lp_save', $slug); $end(true, t('حُفظت الصفحة.'), 'lp');
        }
        if ($a === 'lp_del') {
            $s = $S('slug', 60); $hit = false;
            setting_json_edit('crm_lp_' . $wid, function (array $all) use ($s, &$hit) { return array_values(array_filter($all, function ($x) use ($s, &$hit) { if (!is_array($x)) return false; if ($s !== '' && ($x['slug'] ?? '') === $s) { $hit = true; return false; } return true; })); });
            if (!$hit) $end(false, t('الصفحة محذوفة من قبل.'), 'lp');
            lp_hits_move($wid, $s, ''); log_activity('crm.lp_del', $s); $end(true, t('حُذفت الصفحة.'), 'lp');
        }
        if ($a === 'wa_make') {
            $r = cap_wa_link($S('phone', 40), $S('msg', 600), $S('label', 160)); if (!$r['dup']) log_activity('crm.wa_link', $r['code']);
            $J(['ok' => true, 'short' => $r['short'], 'dup' => $r['dup']]);
        }
        if ($a === 'wa_edit') { // الاسم والأرشفة فقط: الرابط نفسه منشور في الإعلانات ولا يتغير
            $code = $S('code', 16); $st = db()->prepare("SELECT id, label, archived FROM crm_links WHERE workspace_id = ? AND code = ? AND url LIKE 'https://wa.me/%'"); $st->execute([$wid, $code]); $w = $st->fetch(PDO::FETCH_ASSOC);
            if (!$w) $J(['ok' => false, 'error' => t('هذا الرابط لم يعد موجودًا.')], 404);
            if (isset($_POST['label'])) { $lb = $S('label', 160); if ($lb === '') $J(['ok' => false, 'error' => t('اكتب اسم الرابط.')], 422); db()->prepare('UPDATE crm_links SET label = ? WHERE id = ?')->execute([$lb, (int)$w['id']]); log_activity('crm.wa_link_edit', ($w['label'] ?: '#' . $code) . ' → ' . $lb); $J(['ok' => true, 'label' => $lb]); }
            $ar = $S('arch', 1) === '1' ? 1 : 0; db()->prepare('UPDATE crm_links SET archived = ? WHERE id = ?')->execute([$ar, (int)$w['id']]); log_activity('crm.wa_link_edit', ($w['label'] ?: '#' . $code) . ' · ' . ($ar ? 'archived' : 'restored')); $J(['ok' => true]);
        }
        if ($a === 'ref_cfg') {
            if (mb_strpos($S('msg', 1000), '{link}') === false) $J(['ok' => false, 'error' => t('أضف {link} إلى رسالة المشاركة، فبدونه لا يصل الرابط إلى العميل.')], 422);
            $c = ['on' => !empty($_POST['on']) ? 1 : 0, 'give' => $S('give', 120), 'get' => $S('get', 120), 'when' => $S('when', 10) === 'lead' ? 'lead' : 'won', 'msg' => $S('msg', 1000)];
            save_setting('crm_ref_cfg_' . $wid, json_encode($c, JSON_UNESCAPED_UNICODE)); log_activity('crm.ref_cfg', $c['on'] ? 'on' : 'off'); $J(['ok' => true]);
        }
        if ($a === 'ref_paid') {
            $id = (int)$S('lead', 12); $l = crm_lead($id); if (!$l) $J(['ok' => false, 'error' => t('هذا العميل لم يعد موجودًا.')], 404);
            // العدد المستحق يُحسب هنا لا من المتصفح، والقفل يمنع تسجيل المكافأة مرتين
            $st = db()->prepare('SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND referred_by = ?' . (cap_ref_cfg($wid)['when'] === 'lead' ? '' : " AND stage = 'won'")); $st->execute([$wid, $id]); $due = (int)$st->fetchColumn(); $was = 0;
            $p = setting_json_edit('crm_ref_paid_' . $wid, function (array $p) use ($id, $due, &$was) { $was = (int)($p[(string)$id] ?? 0); $p[(string)$id] = max($was, $due); return $p; });
            $n = (int)$p[(string)$id]; if ($n === $was) $J(['ok' => false, 'error' => t('لا توجد مكافأة مستحقة لهذا العميل. ربما سجّلها زميل قبلك.'), 'n' => $n], 409);
            crm_act_add($id, 'note', note('سُلّمت مكافأة الإحالة (%s)', $n - $was)); log_activity('crm.ref_paid', (string)$id); $J(['ok' => true, 'n' => $n]);
        }
        if ($a === 'c_read' || $a === 'c_match') $J(vcd_lead_act($a, $wid));
        if ($a === 'card_parse') {
            $txt = mb_substr(is_scalar($_POST['text'] ?? '') ? (string)($_POST['text'] ?? '') : '', 0, 4000); $c = crm_extract_contacts($txt);
            $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\n/', $txt)), function ($x) { return mb_strlen($x) >= 2; }));
            $name = $company = $title = $site = '';
            foreach ($lines as $ln) {
                if (preg_match('~(https?://|www\.)\S+~i', $ln, $m)) { $site = $site ?: $m[0]; continue; }
                if (preg_match('/@|\d{5,}/', $ln)) continue;
                if ($title === '' && preg_match('/\b(manager|director|ceo|cto|cfo|founder|owner|sales|engineer|consultant|head|supervisor)\b|مدير|مؤسس|مهندس|مستشار|مسؤول|رئيس|مندوب|مشرف/iu', $ln)) { $title = mb_substr($ln, 0, 255); continue; }
                if ($company === '' && preg_match('/\b(co|company|ltd|llc|inc|group|est)\b|شركة|مؤسسة|مجموعة|للتجارة|للمقاولات/iu', $ln)) { $company = mb_substr(trim((string)preg_replace('/[+\d][\d\s()-]{6,}/', '', $ln)), 0, 255); continue; }
                if ($name === '' && mb_strlen($ln) <= 40 && preg_match('/^[\p{L}\s.\'-]+$/u', $ln)) $name = $ln;
            }
            $J(['ok' => true, 'name' => $name, 'phone' => $c['phone'], 'email' => $c['email'], 'company' => $company, 'title' => $title, 'site' => $site]);
        }
        if ($a === 'card_save') {
            $em = mb_strtolower($S('email')); $ph = $S('phone', 40);
            if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) $J(['ok' => false, 'error' => t('البريد الإلكتروني غير صحيح.')], 422); // كان يُحذف بصمت
            if ($ph !== '' && strlen(preg_replace('/\D/', '', crm_norm_phone($ph))) < 8) $J(['ok' => false, 'error' => t('رقم الجوال غير صحيح.')], 422);
            if ($em === '' && $ph === '') $J(['ok' => false, 'error' => t('اكتب رقم الجوال أو البريد على الأقل.')], 422);
            $lk = ['name' => 'الاسم', 'company' => 'الشركة', 'title' => 'المسمى الوظيفي', 'phone' => 'الجوال', 'email' => 'البريد الإلكتروني']; $lb = array_map('t', $lk); $pn = crm_norm_phone($ph); $more = [];
            $byP = $pn !== '' ? crm_dup_lead(0, $pn, '') : null; $byE = $em !== '' ? crm_dup_lead(0, '', $em) : null; $to = (int)$S('to', 12);
            // الرقم لعميل والبريد لعميل آخر: لا نختار عن المستخدم ولا نُسقط أحدهما بصمت
            if ($byP && $byE && (int)$byP['id'] !== (int)$byE['id']) {
                $ce = [crm_can_edit($byP), crm_can_edit($byE)];
                if ($ce[0] && $ce[1] && !empty($_POST['merge'])) {
                    if (!crm_merge_leads((int)$byP['id'], (int)$byE['id'], [])) $J(['ok' => false, 'error' => t('تعذّر دمج العميلين.')], 409);
                    log_activity('crm.merge', $byP['id'] . ' <- ' . $byE['id']); crm_push_ad_stage(crm_lead((int)$byP['id'])); $byE = $byP = crm_lead((int)$byP['id']);
                } elseif ($to === (int)$byP['id'] && $ce[0]) { $more[] = t('البريد %s مسجّل لعميل آخر، فلم يُضف إلى هذا العميل.', $em); $em = ''; $byE = null; }
                elseif ($to === (int)$byE['id'] && $ce[1]) { $more[] = t('الرقم %s مسجّل لعميل آخر، فلم يُضف إلى هذا العميل.', $ph); $ph = $pn = ''; $byP = null; }
                elseif (!$ce[0] && !$ce[1]) $J(['ok' => false, 'error' => t('هذا الشخص مسجّل بالفعل كعميل لزميل آخر.')], 409);
                else $J(['ok' => false, 'ask' => 'two', 'error' => t('البيانات تخص عميلين.'), 'h' => t('البيانات تخص عميلين'), 'p' => t('الرقم مسجّل لعميل، والبريد مسجّل لعميل آخر. اختر ما تريده.'),
                    'rows' => [[$lb['phone'], $ph, $ce[0] ? (string)$byP['name'] : t('عميل لدى زميل')], [$lb['email'], $em, $ce[1] ? (string)$byE['name'] : t('عميل لدى زميل')]],
                    'acts' => array_values(array_filter([$ce[0] && $ce[1] ? ['l' => t('دمج العميلين'), 'd' => ['merge' => 1], 'm' => 1] : null, $ce[0] ? ['l' => t('حفظ لدى %s', (string)$byP['name']), 'd' => ['to' => (int)$byP['id']]] : null, $ce[1] ? ['l' => t('حفظ لدى %s', (string)$byE['name']), 'd' => ['to' => (int)$byE['id']]] : null])),
                    'n' => $ce[0] && $ce[1] ? t('يمكن التراجع عن الدمج خلال 30 يومًا من المحذوفات.') : '', 'no' => t('إلغاء')], 409);
            }
            // عميل مسجّل ببيانات مختلفة: يختار المستخدم ما يُستبدل، وما لا يختاره يُكتب في الملاحظة
            if (($cu = $byP ?: $byE) && crm_can_edit($cu)) {
                $in = ['name' => $S('name'), 'company' => $S('company'), 'title' => $S('title'), 'phone' => $pn, 'email' => $em]; $diff = []; $sm = function ($v) { return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', (string)$v))); };
                foreach ($in as $k => $v) { $was = trim((string)$cu[$k]); if ($v === '' || $was === '' || $sm($v) === $sm($was)) continue; if (in_array($v, (array)json_decode((string)($cu[$k . 's'] ?? ''), true), true)) continue; $diff[$k] = [$was, $v]; }
                if ($diff && empty($_POST['seen'])) $J(['ok' => false, 'ask' => 'diff', 'error' => t('هذا الشخص مسجّل ببيانات مختلفة.'), 'h' => t('%s مسجّل من قبل', (string)$cu['name']), 'p' => t('اختر ما تريد استبداله. ما لا تختاره يُحفظ في ملاحظة على العميل.'),
                    'use' => array_map(function ($k, $d) use ($lb) { return ['k' => $k, 'l' => $lb[$k], 'a' => $d[0], 'b' => $d[1]]; }, array_keys($diff), $diff), 'was' => t('الحالي'), 'now' => t('في البطاقة'), 'acts' => [['l' => t('حفظ'), 'd' => ['seen' => 1, 'to' => (int)$cu['id']], 'm' => 1]], 'n' => '', 'no' => t('إلغاء')], 409);
                $use = array_flip(explode(',', $S('use', 80))); $set = [];
                foreach ($diff as $k => [$was, $v]) {
                    if (!isset($use[$k])) { $more[] = note('في البطاقة: %s: %s', note($lk[$k]), note_raw($k === 'phone' ? $ph : $v)); continue; }
                    $set[$k] = $v; $more[] = note('استُبدل %s، وكان: %s', note($lk[$k]), note_raw($was));
                    if ($k === 'company') $set['company_id'] = null; if ($k === 'email') $set['email_status'] = null; if ($k === 'phone') $set['phone_pending'] = 0;
                    if (($k === 'phone' || $k === 'email') && array_key_exists($k . 's', $cu)) $set[$k . 's'] = json_encode(array_slice(array_values(array_unique(array_merge([$was], (array)json_decode((string)$cu[$k . 's'], true)))), 0, 10)); // القديم يبقى رقمًا أو بريدًا إضافيًا
                }
                if ($set) db()->prepare('UPDATE crm_leads SET ' . implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($set))) . ' WHERE id = ? AND workspace_id = ?')->execute(array_merge(array_values($set), [(int)$cu['id'], $wid]));
            }
            $l = crm_lead_upsert(['respect_owner' => 1, 'source' => 'manual', 'name' => $S('name') ?: ($S('company') ?: t('بطاقة عمل')), 'phone' => $ph, 'email' => $em, 'company' => $S('company'), 'title' => $S('title'), 'owner_id' => $uid]);
            if (!empty($l['locked'])) $J(['ok' => false, 'error' => t('هذا الشخص مسجّل بالفعل كعميل لزميل آخر.')], 409);
            crm_act_add((int)$l['id'], 'note', note_list([note_list(array_filter([note('أُضيف من بطاقة عمل'), note_raw($S('event', 120)), note_raw($S('site', 200))], 'strlen'), ' · '), $more ? "\n" : '', $more ? note_list($more, "\n") : ''], '')); log_activity('crm.card_save', (string)$l['id']);
            if (empty($l['merged']) && $S('pl', 40) !== 'sales' && isset(crm_pipelines()[$S('pl', 40)])) { db()->prepare('UPDATE crm_leads SET pipeline = ? WHERE id = ? AND workspace_id = ?')->execute([$S('pl', 40), (int)$l['id'], $wid]); crm_pipe_settle((int)$l['id']); }
            // موقع البطاقة لا يُنسب إلى شركة أخرى أبقاها المستخدم على العميل
            $co = tg_link_lead((int)$l['id'], mb_strtolower(trim((string)$l['company'])) === mb_strtolower($S('company')) ? $S('site', 200) : ''); $new = empty($l['merged']); $nm = (string)$l['name'];
            $J(['ok' => true, 'new' => $co['new'] ?? false, 'p' => $new ? 'new' : 'fill', 't' => !$new ? t('حُدّثت بيانات «%s»', $nm) : (!$co ? t('أُضيف العميل') : ($co['new'] ? t('أُضيف العميل وشركته «%s»', $co['name']) : t('أُضيف العميل إلى شركة «%s»', $co['name']))), 'id' => (int)$l['id'], 'merged' => !empty($l['merged']), 'url' => url('prospects', ['lead' => (int)$l['id']])]);
        }
        if ($a === 'sheet_save') {
            $u = $S('url', 700);
            if ($u !== '' && !cap_sheet_valid($u)) $end(false, t('ضع رابط جدول من Google Sheets يبدأ بـ https://docs.google.com/spreadsheets/d/'), 'sheet');
            $cu = (string)cap_sheet_cfg()['url']; $new = $cu !== $u;
            // الجدول والورقة نفسهما بصيغة أخرى للرابط: يتغير الرابط وحده، ويبقى سجل ما سُحب فلا يعود من حُذف عمدًا
            if ($new && $u !== '' && $cu !== '' && cap_sheet_key($cu) === cap_sheet_key($u)) { setting_json_edit('crm_sheet_' . $wid, function (array $c) use ($u) { $c['url'] = $u; $c['err'] = ''; return $c; }); $new = false; log_activity('crm.sheet_save', 'url'); }
            if ($new) { save_setting('crm_sheet_seen_' . $wid, ''); save_setting('crm_sheet_' . $wid, json_encode(['url' => $u, 'seen' => $u !== '' && !empty($_POST['skip_old']) ? 1000000000 : 0, 'last' => '', 'err' => ''], JSON_UNESCAPED_UNICODE)); log_activity('crm.sheet_save', $u === '' ? 'off' : 'on'); }
            if ($u === '') $end(true, t('أُلغي ربط الجدول. العملاء المضافون منه باقون.'), 'sheet');
        }
        if ($a === 'sheet_map') {
            $cf = cap_sheet_cfg(); if ($cf['url'] === '') $end(false, t('اربط جدولًا أولًا.'), 'sheet');
            $mp = []; $in = is_array($_POST['map'] ?? null) ? $_POST['map'] : []; foreach (cap_sheet_fields() as $k => $_) { $v = isset($in[$k]) && is_scalar($in[$k]) ? (string)$in[$k] : ''; $mp[$k] = in_array($v, (array)$cf['heads'], true) ? $v : '-'; }
            if ($mp['phone'] === '-' && $mp['email'] === '-') $end(false, t('اختر عمود الجوال أو عمود البريد على الأقل.'), 'sheet');
            $us = array_filter($mp, function ($v) { return $v !== '-'; }); if (count($us) !== count(array_unique($us))) $end(false, t('اخترت العمود نفسه لحقلين. لكل حقل عمود واحد.'), 'sheet');
            // تغيّر عمود الجوال أو البريد يغيّر بصمة كل صف: القديم يُسحب أو يُتجاهل كما اختار المدير
            $re = ($cf['cols']['phone'] ?? '-') !== $mp['phone'] || ($cf['cols']['email'] ?? '-') !== $mp['email']; $sk = !empty($_POST['skip_old']) ? 1000000000 : 0;
            setting_json_edit('crm_sheet_' . $wid, function (array $c) use ($mp, $re, $sk) { $c['map'] = $mp; $c['err'] = ''; if ($re) $c['seen'] = $sk; return $c; }); if ($re) save_setting('crm_sheet_seen_' . $wid, ''); log_activity('crm.sheet_save', 'map');
        }
        if ($a === 'sheet_save' || $a === 'sheet_run' || $a === 'sheet_map') {
            if (cap_sheet_cfg()['url'] === '') $end(false, t('اربط جدولًا أولًا.'), 'sheet');
            @set_time_limit(180); if ($ajax) session_write_close(); // السحب قد يطول: لا نعطّل بقية صفحات المستخدم
            $n = cap_sheet_tick(20); $c = cap_sheet_cfg(); if ($c['err'] !== '') $end(false, cap_sheet_err((string)$c['err']), 'sheet', $c['err'] === 'cols' || $a === 'sheet_map' ? ['map' => 1] : []);
            if ($ajax && (int)$c['left'] > 0) $J(['ok' => true, 'left' => (int)$c['left'], 'n' => $n]); // المتصفح يطلب الدفعة التالية حتى ينتهي الجدول
            $n += max(0, min(100000, (int)$S('got', 7)));
            $end(true, t('تم السحب. عملاء جدد: %s.', $n) . ((int)$c['left'] > 0 ? ' ' . t('بقي %s صف، تُسحب في المرات القادمة.', (int)$c['left']) : '') . ((int)$c['bad'] > 0 ? ' ' . t('صفوف بلا رقم أو بريد صحيح: %s.', (int)$c['bad']) : ''), 'sheet');
        }
        $end(false, t('طلب غير صحيح.'), '');
    } catch (CrmException $e) { $end(false, $e->getMessage(), $mgrOnly[$a] ?? 'ov', !empty($now) ? ['rev' => $now] : []); }
    catch (Throwable $e) { error_log('crm_capture ' . $a . ': ' . get_class($e) . ' ' . $e->getMessage()); $end(false, t('حدث خطأ غير متوقع. حاول مرة أخرى.'), $mgrOnly[$a] ?? 'ov'); }
}

/* ---------- بيانات الصفحة ---------- */
$own = function (string $al = '') use ($mgr, $uid) { $c = ($al !== '' ? $al . '.' : '') . 'owner_id'; return $mgr ? '' : " AND ($c = $uid" . crm_free_sql($c) . ')'; }; // العضو يرى عملاءه وغير المسندين فقط
$all = function (string $sql, array $p) { try { $st = db()->prepare($sql); $st->execute($p); return $st->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { error_log('crm_capture data: ' . $e->getMessage()); return []; } };
$d30 = date('Y-m-d H:i:s', time() - 30 * 86400); $d60 = date('Y-m-d H:i:s', time() - 60 * 86400);

/* المرشّحون: بحث وتصفية وصفحات من الخادم، ومعها أرقام البرنامج في الطلب الأول */
if (($_GET['ajax'] ?? '') === 'amb') {
    session_write_close(); $q = is_scalar($_GET['q'] ?? '') ? mb_substr(trim((string)($_GET['q'] ?? '')), 0, 80) : ''; $f = (string)(is_scalar($_GET['f'] ?? '') ? ($_GET['f'] ?? '') : ''); $off = max(0, min(1000000, (int)(is_scalar($_GET['off'] ?? 0) ? ($_GET['off'] ?? 0) : 0))); $PG = 50;
    $cfg = cap_ref_cfg($wid); $paid = cap_ref_paid($wid); $aw = [$wid];
    $rj = "SELECT referred_by, COUNT(*) n, SUM(CASE WHEN stage = 'won' THEN 1 ELSE 0 END) w, COALESCE(SUM(CASE WHEN stage = 'won' THEN deal_value END), 0) v FROM crm_leads WHERE workspace_id = " . $wid . ' AND referred_by IS NOT NULL GROUP BY referred_by';
    $w = 'l.workspace_id = ?' . $own('l') . " AND (r.n IS NOT NULL OR l.stage IN ('won','proposal','qualified'))";
    if ($q !== '') { $w .= ' AND (l.name LIKE ? OR l.company LIKE ?'; $aw[] = like_q($q); $aw[] = like_q($q); $dg = ltrim((string)preg_replace('/\D/', '', strtr($q, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])), '0'); if (strlen($dg) >= 4) { $w .= " OR REPLACE(REPLACE(l.phone, ' ', ''), '-', '') LIKE ?"; $aw[] = '%' . $dg . '%'; } $w .= ')'; }
    if ($f === 'new') $w .= ' AND r.n IS NULL';
    if ($f === 'due') { $ids = []; foreach ($all($rj, []) as $r) if ((int)$r[$cfg['when'] === 'lead' ? 'n' : 'w'] > (int)($paid[(string)$r['referred_by']] ?? 0)) $ids[] = (int)$r['referred_by']; $w .= ' AND l.id IN (' . ($ids ? implode(',', $ids) : '0') . ')'; }
    $from = "FROM crm_leads l LEFT JOIN ($rj) r ON r.referred_by = l.id WHERE $w"; $tot = (int)($all("SELECT COUNT(*) c $from", $aw)[0]['c'] ?? 0);
    $rows = array_map(function ($r) { return ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'co' => (string)$r['company'], 'wa' => crm_wa_digits((string)$r['phone']), 'stage' => (string)$r['stage'], 'n' => (int)$r['n'], 'w' => (int)$r['w'], 'v' => (float)$r['v'], 'link' => cap_ref_link((int)$r['id'])]; },
        $all("SELECT l.id, l.name, l.company, l.phone, l.stage, COALESCE(r.n, 0) n, COALESCE(r.w, 0) w, COALESCE(r.v, 0) v $from ORDER BY n DESC, CASE WHEN l.stage = 'won' THEN 0 ELSE 1 END, l.id DESC LIMIT $PG OFFSET $off", $aw));
    $o = ['ok' => true, 'amb' => $rows, 'total' => $tot, 'more' => $off + count($rows) < $tot, 'paid' => (object)array_intersect_key($paid, array_column($rows, 'id', 'id'))];
    if (!empty($_GET['first'])) {
        $cv = $all("SELECT CASE WHEN referred_by IS NULL THEN 0 ELSE 1 END r, COUNT(*) a, SUM(CASE WHEN stage = 'won' THEN 1 ELSE 0 END) w FROM crm_leads WHERE workspace_id = ?" . $own() . ' GROUP BY r', [$wid]);
        $cvR = ['a' => 0, 'w' => 0]; $cvO = $cvR; foreach ($cv as $r) { $x = ['a' => (int)$r['a'], 'w' => (int)$r['w']]; if ((int)$r['r']) $cvR = $x; else $cvO = $x; }
        $feed = $all("SELECT x.name, x.stage, x.created_at, r.name rn, r.owner_id ro FROM crm_leads x JOIN crm_leads r ON r.id = x.referred_by AND r.workspace_id = x.workspace_id WHERE x.workspace_id = ?" . $own('x') . ' ORDER BY x.id DESC LIMIT 8', [$wid]);
        $o += ['all' => $cvR, 'oth' => $cvO, 'rev' => (float)($all("SELECT COALESCE(SUM(r.v), 0) v FROM crm_leads l JOIN ($rj) r ON r.referred_by = l.id WHERE l.workspace_id = ?" . $own('l'), [$wid])[0]['v'] ?? 0), 'stages' => crm_stages(), 'cur' => (string)setting('crm_currency_' . $wid, ''),
            'feed' => array_map(function ($r) use ($mgr, $uid) { return ['n' => (string)$r['name'], 'by' => $mgr || !(int)$r['ro'] || (int)$r['ro'] === $uid ? (string)$r['rn'] : t('عميل لدى زميل'), 'st' => (string)$r['stage'], 'at' => fmt_date($r['created_at'], 'd/m/Y')]; }, $feed)];
    }
    $J($o);
}

$lps = array_values(array_filter(lp_list(), function ($x) { return is_array($x) && ($x['slug'] ?? '') !== ''; })); foreach ($lps as &$lpx) { $lpx['rev'] = lp_rev($lpx); $lpx['views'] = (int)($lpx['views'] ?? 0) + (int)setting('lpv_' . $wid . '_' . $lpx['slug'], '0'); $lpx['got'] = (int)setting('lpc_' . $wid . '_' . $lpx['slug'], '0'); $lpx['seen'] = (int)setting('lpt_' . $wid . '_' . $lpx['slug'], '0'); $lpx += ['title' => '', 'on' => 0]; } unset($lpx);
$forms = frm_all($wid); $frmWhy = []; foreach (array_unique(array_filter(array_map(function ($x) { return (string)($x['form'] ?? ''); }, $lps), 'strlen')) as $fi) { $fx = frm_get($wid, $fi); $frmWhy[$fi] = $fx ? frm_closed_reason($wid, frm_norm($fx)) : t('النموذج المختار حُذف.'); }
$waTot = ($all("SELECT COUNT(*) n, COALESCE(SUM(clicks), 0) c, (SELECT COUNT(*) FROM crm_leads x JOIN crm_links k ON k.workspace_id = x.workspace_id AND k.code = x.link_code WHERE x.workspace_id = ? AND k.url LIKE 'https://wa.me/%') l , COALESCE(SUM(archived), 0) ar FROM crm_links WHERE workspace_id = ? AND url LIKE 'https://wa.me/%'", [$wid, $wid])[0] ?? []) + ['n' => 0, 'c' => 0, 'l' => 0, 'ar' => 0];
$waLinks = $all("SELECT l.label, l.code, l.clicks, l.archived, COUNT(x.id) leads FROM crm_links l LEFT JOIN crm_leads x ON x.workspace_id = l.workspace_id AND x.link_code = l.code WHERE l.workspace_id = ? AND l.url LIKE 'https://wa.me/%' GROUP BY l.id, l.label, l.code, l.clicks, l.archived ORDER BY l.archived, l.id DESC LIMIT 100", [$wid]);

// برنامج الإحالة: قائمته وأرقامه تُطلب عند فتح القسم، وهنا العدد الذي يظهر في النظرة العامة وحده
$refM = (int)($all('SELECT COUNT(*) m FROM crm_leads WHERE workspace_id = ? AND referred_by IS NOT NULL AND created_at >= ?' . $own(), [$wid, $d30])[0]['m'] ?? 0);
$refData = ['api' => url('crm_capture', ['ajax' => 'amb']), 'cfg' => cap_ref_cfg($wid), 'T' => cap_ref_t()];

// مصادر العملاء: آخر 30 يومًا مقارنة بالثلاثين التي قبلها
$srcL = crm_sources(); $srcStat = array_map(function ($r) use ($srcL) { return ['k' => (string)$r['source'], 'l' => (string)($srcL[$r['source']] ?? $r['source']), 'a' => (int)$r['a'], 'b' => (int)$r['b']]; },
    $all("SELECT source, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) a, SUM(CASE WHEN created_at < ? THEN 1 ELSE 0 END) b FROM crm_leads WHERE workspace_id = ? AND created_at >= ?" . $own() . " GROUP BY source", [$d30, $d30, $wid, $d60]));

$hub = ['api' => url('crm_leads'), 'self' => url('crm_capture'), 'csrf' => csrf_token(), 'manage' => $mgr, 'ref' => $refData, 'T' => hubx_t()]; $sheet = ['url' => ''];
if ($mgr) { // إعدادات الشركة ورموزها لا تُطبع لغير المدير
    $sheet = cap_sheet_cfg(); $members = []; foreach (crm_members() as $m) $members[(int)$m['id']] = (string)$m['name'];
    $sla = crm_sla_cfg(); $mins = max(5, (int)$sla['mins']); $cut = date('Y-m-d H:i:s', time() - $mins * 60);
    $v = ($all('SELECT COUNT(*) v, COALESCE(SUM(hot), 0) h, COUNT(DISTINCT lead_id) l, MAX(created_at) m FROM crm_visits WHERE workspace_id = ? AND created_at > ?', [$wid, $d30])[0] ?? []) + ['v' => 0, 'h' => 0, 'l' => 0, 'm' => null];
    $top = $all("SELECT SUBSTRING_INDEX(SUBSTRING_INDEX(url, '#', 1), '?', 1) url, COUNT(*) n FROM crm_visits WHERE workspace_id = ? AND created_at > ? GROUP BY SUBSTRING_INDEX(SUBSTRING_INDEX(url, '#', 1), '?', 1) ORDER BY n DESC LIMIT 5", [$wid, $d30]); // نفس الصفحة بوسوم حملات مختلفة صف واحد
    $q = ($all("SELECT COUNT(*) n, SUM(CASE WHEN f IS NOT NULL OR created_at < ? THEN 1 ELSE 0 END) d, SUM(CASE WHEN f IS NOT NULL AND TIMESTAMPDIFF(MINUTE, created_at, f) <= ? THEN 1 ELSE 0 END) ok, AVG(GREATEST(0, TIMESTAMPDIFF(MINUTE, created_at, f))) a
        FROM (SELECT l.created_at, COALESCE((SELECT MIN(a.created_at) FROM crm_acts a WHERE a.lead_id = l.id AND a.workspace_id = l.workspace_id AND a.kind IN ('call','wa','email','meet')), l.last_contact_at) f FROM crm_leads l WHERE l.workspace_id = ? AND l.created_at > ?) x", [$cut, $mins, $wid, $d30])[0] ?? []) + ['n' => 0, 'd' => 0, 'ok' => 0, 'a' => null];
    $late = (int)($all("SELECT COUNT(*) c FROM crm_leads WHERE workspace_id = ? AND " . crm_late_sql() . ' AND created_at < ?', [$wid, $cut])[0]['c'] ?? 0);
    $up = ($all('SELECT COUNT(*) n, MIN(start_at) m FROM crm_bookings WHERE workspace_id = ? AND start_at >= ?', [$wid, date('Y-m-d H:i:s')])[0] ?? []) + ['n' => 0, 'm' => null];
    $ccs = []; foreach (countries() as $k => $x) $ccs[] = [$k, (string)($x[lang() === 'ar' ? 'ar' : 'en'] ?? $k)]; usort($ccs, function ($a, $b) { return strcmp($a[1], $b[1]); });
    $fcfg = (json_decode((string)setting('crm_form_cfg_' . $wid, ''), true) ?: []) + ['title' => '', 'thanks' => '', 'company' => 1, 'message' => 1, 'color' => '#078248', 'qualify' => 0];
    $hub += ['tpl' => crm_templates(), 'sla' => $sla + ['hide' => crm_free_hidden() ? 1 : 0, 'rr' => (int)crm_prefs()['auto_assign']], 'routes' => array_map(function ($r) { if (($r['field'] ?? '') === 'country' && ($c = crm_country_iso((string)($r['value'] ?? ''))) !== '') $r['value'] = $c; return $r; }, crm_route_rules()),
        'srcs' => $srcL, 'ccs' => $ccs, 'wsCc' => strtoupper(ws_country()), 'probs' => crm_stage_probs(), 'stages' => crm_stages(), 'members' => $members ?: (object)[], 'auto' => crm_auto_capture_on($wid), 'cta' => crm_cta_words(), 'track' => crm_track_cfg($wid),
        'trStat' => ['v' => (int)$v['v'], 'h' => (int)$v['h'], 'l' => (int)$v['l'], 'm' => $v['m'] ? fmt_date($v['m'], 'd/m/Y h:i A') : '', 'top' => $top],
        'slStat' => ['n' => (int)$q['n'], 'd' => (int)$q['d'], 'pct' => (int)$q['d'] ? (int)round(100 * (int)$q['ok'] / (int)$q['d']) : null, 'avg' => $q['a'] !== null ? (int)round((float)$q['a']) : null, 'late' => $late, 'lateU' => url('prospects', ['stat' => 'slalate'])],
        'site' => (string)setting('crm_site_url_' . $wid, ''), 'trackJs' => crm_site_script(),
        'book' => crm_book_cfg(), 'bookOn' => setting('crm_book_on_' . $wid, '0') === '1', 'bookUrl' => crm_book_url(), 'up' => ['n' => (int)$up['n'], 'm' => $up['m'] ? fmt_date($up['m'], 'd/m/Y h:i A') : ''],
        'form' => $fcfg, 'formQ' => count(cap_questions($fcfg)), 'formOn' => setting('crm_form_on_' . $wid, '1') === '1', 'formUrl' => crm_form_url(), 'formsN' => count($forms), 'formsUrl' => url('forms'), 'tz' => site_timezone()];
}
$setU = function (string $h) { return url('crm_settings', ['embed' => 1]) . '#' . $h; };
$on = t('مفعّل'); $off = t('متوقف'); $lk1 = t('متصل'); $lk0 = t('غير متصل');
// s: ‏1 يعمل، 0 لا يعمل، null بلا حالة. كانت تُستنتج من نص الوصف فتخطئ
$tiles = array_values(array_filter([
    ['g' => 'cap', 'id' => 'links', 'go' => 1, 'u' => url('forms'), 'i' => 'file', 'n' => t('النماذج'), 'd' => t('أنشئ نماذج مستقلة، لكل نموذج رابط ورمز QR وأسئلة وردود.'), 'm' => t('%s نموذج', count($forms)), 's' => $forms ? 1 : 0],
    $mgr ? ['g' => 'cap', 'x' => 1, 'id' => 'book', 'i' => 'calendar', 'n' => t('الحجز ونموذج التواصل'), 'd' => t('صفحة الحجز العامة، ونموذج التواصل البسيط.'), 'm' => $hub['bookOn'] ? $on : $off, 's' => (int)$hub['bookOn']] : null,
    ['g' => 'cap', 'id' => 'lp', 'i' => 'layers', 'n' => t('صفحات الهبوط'), 'd' => t('صفحة لكل حملة من غير الحاجة إلى موقع.'), 'm' => t('%s صفحة', count($lps)), 's' => array_filter(array_column($lps, 'on')) ? 1 : 0],
    ['g' => 'cap', 'id' => 'wa', 'i' => 'chat', 'n' => t('روابط واتساب المتتبعة'), 'd' => t('رابط لكل إعلان، ليُعرف مصدر كل عميل.'), 'm' => t('%s رابط', (int)$waTot['n']), 's' => (int)$waTot['n'] ? 1 : 0],
    ['g' => 'cap', 'x' => 1, 'id' => 'ref', 'i' => 'heart', 'n' => t('برنامج الإحالة'), 'd' => t('عملاؤك يرشّحون معارفهم مقابل مكافأة.'), 'm' => !empty($refData['cfg']['on']) ? $on : $off, 's' => (int)!empty($refData['cfg']['on'])],
    ['g' => 'cap', 'id' => 'card', 'i' => 'camera', 'n' => t('بطاقة عمل بالكاميرا'), 'd' => t('صوّر البطاقة، وراجع البيانات، ثم احفظها عميلًا.'), 'm' => '', 's' => null],
    $mgr ? ['g' => 'cap', 'id' => 'sheet', 'i' => 'grid', 'n' => 'Google Sheets', 'd' => t('كل صف جديد في الجدول يصبح عميلًا.'), 'm' => $sheet['url'] !== '' ? $lk1 : $lk0, 's' => $sheet['url'] !== '' ? ($sheet['err'] !== '' ? 2 : 1) : 0] : null,
    $mgr ? ['g' => 'cap', 'x' => 1, 'id' => 'auto', 'i' => 'spark', 'n' => t('الالتقاط من الرسائل'), 'd' => t('من يكتب كلمة تدل على الاهتمام يُسجّل عميلًا تلقائيًا.'), 'm' => $hub['auto'] ? $on : $off, 's' => (int)$hub['auto']] : null,
    $mgr ? ['g' => 'cap', 'x' => 1, 'id' => 'track', 'i' => 'globe', 'n' => t('تتبع الموقع'), 'd' => t('اعرف من زار صفحة الأسعار.'), 'm' => $hub['site'] !== '' ? $lk1 : $lk0, 's' => (int)($hub['site'] !== '')] : null,
    can('ads.view') && module_enabled('ads') ? ['g' => 'ads', 'u' => url('leads', ['embed' => 1]), 'id' => 'adforms', 'i' => 'megaphone', 'n' => t('نماذج الإعلانات'), 'd' => t('نماذج Lead Ads وتنزيلها بصيغة CSV.'), 'm' => '', 's' => null] : null,
    $mgr ? ['g' => 'set', 'u' => $setU('stages,pipes'), 'id' => 's-stages', 'i' => 'layers', 'n' => t('مراحل البيع ومساراته'), 'd' => t('مراحل العميل ومسارات البيع.'), 'm' => t('%s مرحلة', count(crm_stages())), 's' => null] : null,
    $mgr ? ['g' => 'set', 'u' => $setU('mail'), 'id' => 's-mail', 'i' => 'mail', 'n' => t('البريد الإلكتروني'), 'd' => t('الإرسال والتتبع والتذكير اليومي.'), 'm' => '', 's' => null] : null,
    $mgr ? ['g' => 'set', 'x' => 1, 'id' => 'tpl', 'i' => 'copy', 'n' => t('رسائل واتساب الجاهزة'), 'd' => t('القوالب التي تظهر في نافذة العميل.'), 'm' => t('%s قالب', count(crm_templates())), 's' => null] : null,
    $mgr ? ['g' => 'set', 'x' => 1, 'id' => 'sla', 'i' => 'clock', 'n' => t('سرعة الرد والتوزيع'), 'd' => t('مهلة الرد، وتوزيع العملاء، واحتمالات الإغلاق.'), 'm' => t('%s دقيقة', (int)$hub['sla']['mins']), 's' => null] : null,
]));

render(t('المصادر والإعدادات'), 'crm_capture', function () use ($wid, $mgr, $lps, $forms, $sheet, $waLinks, $waTot, $srcStat, $refM, $hub, $tiles, $frmWhy) {
    $js = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE; $B = '!py-1 !text-xs';
    $qrBtn = function (string $u, string $name) use ($B) { return '<button type="button" class="btn-ghost ' . $B . '" data-qr="' . e($u) . '" data-qrn="' . e($name) . '">QR</button>'; };
    $copy = function (string $u) use ($B) { return '<button type="button" class="btn-ghost ' . $B . '" data-copy="' . e($u) . '">' . e(t('نسخ')) . '</button>'; };
    $empty = function (string $ic, string $t, string $d) { return '<div class="ds-state"><div class="ds-state-ico">' . ui_icon($ic, 'w-6 h-6') . '</div><div class="ds-state-title">' . e($t) . '</div><div class="ds-state-text">' . e($d) . '</div></div>'; };
    $sec = 'card p-5 scroll-mt-24'; ?>
  <header class="ui-head"><div><p><?= e($mgr ? t('أدوات جمع العملاء من كل القنوات، وإعدادات المتابعة والتوزيع.') : t('أدوات جمع العملاء. الإعدادات متاحة لمدير العملاء.')) ?></p></div></header>
  <div id="cap-ov"></div>
  <div id="hub" class="hub"></div>
  <aside id="hub-dr"></aside>
  <noscript><div class="ds-state ds-state--error"><div class="ds-state-title"><?= e(t('هذه الصفحة تحتاج إلى تفعيل JavaScript في المتصفح.')) ?></div></div></noscript>
  <script<?= csp_nz() ?>>window.HUBX = <?= json_encode($hub, $js) ?>;
    window.HUB = <?= json_encode(['T' => ['ov' => t('نظرة عامة'), 'ovD' => t('مصادر عملائك في آخر 30 يومًا.'), 'nav' => t('أقسام الصفحة'), 'find' => t('ابحث في الأقسام'), 'noHit' => t('لا يوجد قسم بهذا الاسم.'), 'fail' => t('تعذّر تحميل هذا القسم.'), 'retry' => t('إعادة المحاولة'), 'full' => t('فتح في صفحة مستقلة')], 'tiles' => $tiles, 'G' => ['cap' => t('أدوات جمع العملاء'), 'ads' => t('الإعلانات'), 'set' => t('الإعدادات')]], $js) ?>;
    window.HUB_ST = <?= json_encode(['book' => [t('متوقف'), t('مفعّل')], 'ref' => [t('متوقف'), t('مفعّل')], 'auto' => [t('متوقف'), t('مفعّل')], 'track' => [t('غير متصل'), t('متصل')]], $js) ?>;
    window.CAPU = <?= json_encode(['src' => $srcStat, 'ref' => $refM, 'lpViews' => array_sum(array_column($lps, 'views')), 'lpN' => count($lps), 'waClicks' => (int)$waTot['c'], 'waLeads' => (int)$waTot['l'], 'prospects' => url('prospects'),
      'T' => ['title' => t('مصادر العملاء في آخر 30 يومًا'), 'new' => t('عميل جديد'), 'vs' => t('عن الثلاثين يومًا السابقة'), 'was' => t('مقابل %s في الثلاثين يومًا السابقة'), 'lp' => t('زيارات صفحات الهبوط'), 'lpN' => t('في %s صفحة'), 'wa' => t('ضغطات روابط واتساب'), 'waConv' => t('أصبح %s منهم عملاء (%s)'), 'co' => $mgr ? '' : t('أرقام الشركة كلها'), 'ref' => t('عملاء بالإحالة'), 'refD' => t('آخر 30 يومًا'), 'ever' => t('منذ البداية'),
        'none' => t('لا يوجد عملاء في آخر 60 يومًا. ابدأ بنموذج أو برابط واتساب متتبع.'), 'best' => t('أقوى مصدر: %s'), 'all' => t('عرض الكل (%s)'), 'less' => t('عرض أقل'), 'find' => t('ابحث في القائمة'), 'noHit' => t('لا توجد نتائج مطابقة.'), 'open' => t('فتح العملاء'), 'fresh' => t('جديد'), 'channels' => t('أدوات تحتاج إلى إعداد أو مراجعة'),
        's0' => t('لا يعمل'), 's1' => t('يعمل'), 's2' => t('يحتاج إلى مراجعة')]], $js) ?>;</script>
  <div id="cap-grid" class="hidden">
    <section id="lp" class="<?= $sec ?>"><div class="flex flex-wrap items-center gap-2 mb-1"><h2 class="font-semibold text-ink-900 flex-1"><?= e(t('صفحات الهبوط')) ?></h2></div>
      <div class="flex flex-wrap items-center gap-2 mb-3"><p class="text-xs text-ink-500 flex-1 min-w-[240px]"><?= e(t('صفحة لكل حملة: عنوان ووصف وصورة وزر واتساب ونموذج. ضع رابطها في الإعلان أو في حسابك، وكل من يسجّل منها يُحفظ باسم الحملة.')) ?></p>
      <?php if ($mgr): ?><?php if (count($lps) >= 30): ?><span class="text-xs text-ink-600" id="lp-max"><?= e(t('30 من 30 صفحة. احذف صفحة قديمة لإضافة جديدة.')) ?></span><?php endif; ?><button type="button" class="btn-primary !py-1.5 !text-xs" data-lp-new<?= count($lps) >= 30 ? ' disabled aria-describedby="lp-max"' : '' ?>><?= e(t('صفحة جديدة')) ?></button><?php endif; ?></div>
      <?php if (!$lps) echo $empty('file', t('لا توجد صفحات بعد'), $mgr ? t('أنشئ أول صفحة لحملتك من زر «صفحة جديدة».') : t('يستطيع مدير العملاء إنشاء الصفحات.')); ?>
      <div class="divide-y divide-ink-100">
        <?php foreach ($lps as $x): $u = lp_url($x['slug']); $live = !empty($x['on']); ?>
          <div class="cap-row flex flex-wrap items-center gap-2 py-2.5 text-sm" data-v="<?= (int)$x['views'] ?>" data-q="<?= e(mb_strtolower($x['title'] . ' ' . $x['slug'])) ?>"><span class="ds-dot <?= $live ? 'ds-dot--ok' : 'ds-dot--muted' ?>" aria-hidden="true"></span>
            <span class="flex-1 min-w-[180px]"><b class="text-ink-900" dir="auto"><?= e($x['title']) ?></b> <span class="text-xs text-ink-500" dir="ltr">/<?= e($x['slug']) ?></span> <span class="text-xs text-ink-500"> · <?= e($live ? t('منشورة') : t('متوقفة')) ?> · <?= e(t('%s زيارة', number_format((int)$x['views']))) ?><?php if ($x['got'] || $x['seen']): ?> · <?= e(t('سجّل منها %s', number_format($x['got']))) ?><?php if ($x['seen'] >= 1): ?> · <span title="<?= e(t('من الزيارات منذ بدء حساب التسجيلات: %s', number_format($x['seen']))) ?>"><?= e(t('تحويل %s', min(100, (int)round(100 * $x['got'] / $x['seen'])) . '%')) ?></span><?php endif; ?><?php endif; ?></span>
              <?php if ($live && ($fw = (string)($frmWhy[(string)($x['form'] ?? '')] ?? '')) !== ''): ?><span class="block text-xs text-amber-700"><?= e(t('التسجيل مغلق في هذه الصفحة: %s', $fw)) ?></span><?php endif; ?></span>
            <?php if ($live): ?><?= $copy($u) ?><a href="<?= e($u) ?>" target="_blank" rel="noopener" class="btn-ghost <?= $B ?>"><?= e(t('فتح')) ?></a><?= $qrBtn($u, $x['title']) ?><?php endif; ?>
            <?php if ($mgr): ?><button type="button" class="btn-ghost <?= $B ?>" data-lp-edit="<?= e(json_encode(array_diff_key($x, ['views' => 1, 'was' => 1, 'rid' => 1, 'got' => 1, 'seen' => 1]), $js)) ?>"><?= e(t('تعديل')) ?></button>
            <form method="post" data-confirm="<?= e(t('سيتوقف رابط هذه الصفحة في كل إعلان يستخدمه. هل تريد حذفها؟')) ?>" data-confirm-danger><?= csrf_field() ?><input type="hidden" name="action" value="lp_del"><input type="hidden" name="slug" value="<?= e($x['slug']) ?>"><button class="btn-danger-ghost !py-1 !px-2.5 !text-xs"><?= e(t('حذف')) ?></button></form><?php endif; ?></div>
        <?php endforeach; ?>
      </div>
      <?php if ($mgr): $kbAll = function_exists('kb_get') ? (array)kb_get($wid) : []; $kbS = array_values(array_filter((array)($kbAll['services']['rows'] ?? []), function ($s) { return is_array($s) && trim((string)($s['name'] ?? '')) !== ''; })); ?>
      <form method="post" id="lp-form" data-no-ajax class="hidden mt-3 grid md:grid-cols-2 gap-3 text-sm"><?= csrf_field() ?><input type="hidden" name="action" value="lp_save"><input type="hidden" name="old"><input type="hidden" name="rev"><input type="hidden" name="rid">
        <?php if ($kbS): ?>
        <label class="label md:col-span-2"><?= e(t('املأ الصفحة من خدمة في ملف الشركة')) ?>
          <select id="lp-from" class="input text-sm"><option value=""><?= e(t('اختر خدمة')) ?></option><?php foreach ($kbS as $i => $sv): ?><option value="<?= $i ?>"><?= e($sv['name'] . (!empty($sv['price']) ? ' · ' . $sv['price'] : '')) ?></option><?php endforeach; ?></select></label>
        <script<?= csp_nz() ?>>window.LPKB = <?= json_encode(['svc' => array_map(function ($s) { return ['name' => (string)$s['name'], 'price' => (string)($s['price'] ?? ''), 'details' => (string)($s['details'] ?? '')]; }, $kbS), 'tagline' => (string)($kbAll['company']['tagline'] ?? ''), 'about' => (string)($kbAll['company']['about'] ?? ''), 'delivery' => (string)($kbAll['company']['delivery'] ?? ''), 'area' => (string)($kbAll['company']['service_area'] ?? ''), 'wa' => preg_replace('/\D/', '', (string)($kbAll['contact']['whatsapp'] ?? $kbAll['contact']['phone'] ?? '')), 'price' => t('السعر: %s'), 'cta' => t('اطلب الآن'), 'area2' => t('نخدم: %s'), 'over' => t('سيُستبدل ما كتبته ببيانات الخدمة. هل تريد المتابعة؟')], $js) ?>;</script>
        <?php endif; ?>
        <label class="label"><?= e(t('العنوان')) ?><input name="title" required maxlength="140" class="input text-sm" dir="auto"></label>
        <label class="label"><?= e(t('اسم الرابط (حروف إنجليزية وأرقام)')) ?><input name="slug" maxlength="40" pattern="[A-Za-z0-9\-]*" class="input text-sm" dir="ltr" placeholder="ramadan-offer"><small class="block text-ink-500 mt-1" data-lp-slug hidden><?= e(t('إذا غيّرت الاسم، يبقى الرابط السابق يعمل ويفتح الصفحة نفسها.')) ?></small></label>
        <label class="label md:col-span-2"><?= e(t('سطر تحت العنوان')) ?><input name="sub" maxlength="240" class="input text-sm" dir="auto"></label>
        <label class="label md:col-span-2"><?= e(t('التفاصيل')) ?><textarea name="body" data-ai="improve,shorten,cta,translate_en" rows="4" maxlength="3000" class="input text-sm" dir="auto"></textarea></label>
        <label class="label"><?= e(t('رابط الصورة (https)')) ?><input name="img" type="url" maxlength="600" class="input text-sm" dir="ltr" placeholder="https://"></label>
        <label class="label"><?= e(t('النموذج الذي يظهر في الصفحة')) ?><select name="form" class="input text-sm"><option value=""><?= e(t('تلقائي (أول نموذج مفتوح)')) ?></option><?php foreach ($forms as $f): ?><option value="<?= e((string)$f['id']) ?>"><?= e(((string)($f['title'] ?? '')) ?: t('نموذج بلا اسم')) ?></option><?php endforeach; ?></select></label>
        <label class="label"><?= e(t('رقم واتساب مع رمز الدولة (اختياري)')) ?><input name="wa" type="tel" maxlength="20" class="input text-sm" dir="ltr" placeholder="9665xxxxxxxx"></label>
        <label class="label"><?= e(t('نص الزر')) ?><input name="cta" maxlength="60" class="input text-sm" dir="auto" placeholder="<?= e(t('سجّل اهتمامك')) ?>"></label>
        <label class="label"><?= e(t('اللون')) ?><input type="color" name="color" value="#078248" class="input !h-11 !p-1"></label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="on" value="1" checked> <?= e(t('الصفحة منشورة')) ?></label>
        <div class="flex gap-2 justify-end md:col-span-2"><button type="button" class="btn-ghost" data-lp-cancel><?= e(t('إلغاء')) ?></button><button class="btn-primary"><?= e(t('حفظ')) ?></button></div>
      </form><?php endif; ?></section>

    <section id="wa" class="<?= $sec ?>"><h2 class="font-semibold text-ink-900 mb-1"><?= e(t('روابط واتساب المتتبعة')) ?></h2>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('رابط لكل إعلان أو منشور. تتضمن الرسالة رمزًا قصيرًا مثل #Ab12Cd3، فإذا أرسلها العميل وأُضيف إلى القائمة ظهر مصدره. وتُحسب الضغطات أيضًا.')) ?></p>
      <form id="wa-form" data-no-ajax class="grid sm:grid-cols-2 gap-3 text-sm"><label class="label"><?= e(t('رقم واتساب مع رمز الدولة')) ?><input id="wa-ph" type="tel" required maxlength="20" class="input text-sm" dir="ltr" placeholder="9665xxxxxxxx"></label><label class="label"><?= e(t('اسم الرابط')) ?><input id="wa-lb" maxlength="160" class="input text-sm" dir="auto" placeholder="<?= e(t('مثل: إعلان العيد')) ?>"></label>
        <label class="label sm:col-span-2"><?= e(t('الرسالة التي يرسلها العميل')) ?><input id="wa-msg" maxlength="200" class="input text-sm" dir="auto" value="<?= e(t('السلام عليكم، أريد معرفة المزيد من التفاصيل')) ?>"></label><button id="wa-go" class="btn-primary sm:col-span-2"><?= e(t('إنشاء الرابط')) ?></button></form>
      <div id="wa-out" class="mt-2" aria-live="polite"></div>
      <?php if (!$mgr): ?><p class="text-xs text-ink-500 mt-3"><?= e(t('الأرقام هنا للشركة كلها، لا لعملائك وحدهم.')) ?></p><?php endif; ?>
      <?php if ($waLinks): ?><div class="mt-3 divide-y divide-ink-100 text-sm"><?php foreach ($waLinks as $w): $u = crm_link_short((string)$w['code']); ?><div class="cap-row flex flex-wrap items-center gap-2 py-2" data-v="<?= (int)$w['clicks'] ?>" data-l="<?= (int)$w['leads'] ?>" data-code="<?= e($w['code']) ?>"<?= $w['archived'] ? ' data-arch="1"' : '' ?> data-q="<?= e(mb_strtolower($w['label'] . ' ' . $w['code'])) ?>"><span class="flex-1 min-w-[140px] truncate" dir="auto" data-wn><?= e($w['label'] ?: '#' . $w['code']) ?></span><span class="text-xs text-ink-500"><?= e(t('%s ضغطة', number_format((int)$w['clicks']))) ?></span><span class="text-xs text-lime-700 font-semibold"><?= e(t('%s عميل', number_format((int)$w['leads']))) ?></span><?= $copy($u) . $qrBtn($u, (string)($w['label'] ?: $w['code'])) ?><?php if ($mgr): ?><button type="button" class="btn-ghost <?= $B ?>" data-wa-name><?= e(t('تعديل الاسم')) ?></button><button type="button" class="btn-ghost <?= $B ?>" data-wa-arch><?= e($w['archived'] ? t('استعادة') : t('أرشفة')) ?></button><?php endif; ?></div><?php endforeach; ?></div>
        <?php if ((int)$waTot['ar'] > 0): ?><button type="button" class="link text-xs mt-2 sl-tap" data-wa-old aria-expanded="false"><?= e(t('عرض المؤرشفة (%s)', (int)$waTot['ar'])) ?></button><?php endif; ?>
        <?php if ((int)$waTot['n'] > count($waLinks)): ?><p class="text-xs text-ink-500 mt-2"><?= e(t('يظهر هنا أحدث %s رابط من أصل %s.', count($waLinks), (int)$waTot['n'])) ?></p><?php endif; ?>
      <?php else: echo $empty('link', t('لا توجد روابط بعد'), t('أنشئ رابطًا لكل إعلان لتعرف أيها يجلب عملاء.')); endif; ?>
    </section>

    <section id="card" class="<?= $sec ?>"><h2 class="font-semibold text-ink-900 mb-1"><?= e(t('بطاقة عمل بالكاميرا')) ?></h2>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('صوّر البطاقة من الجوال. يُقرأ النص داخل المتصفح ولا تُرفع الصورة، ثم تراجع البيانات قبل الحفظ.')) ?></p>
      <label class="btn-ghost !text-xs cursor-pointer"><input type="file" id="card-f" accept="image/*" capture="environment" class="sr-only"></label>
      <p id="card-st" class="text-sm text-ink-600 mt-2" role="status"></p>
      <form id="card-form" data-no-ajax class="hidden mt-3 grid sm:grid-cols-2 gap-3 text-sm"><input type="hidden" name="site">
        <?php foreach (['name' => [t('الاسم'), 'text', 'auto'], 'phone' => [t('الجوال'), 'tel', 'ltr'], 'email' => [t('البريد الإلكتروني'), 'email', 'ltr'], 'company' => [t('الشركة'), 'text', 'auto'], 'title' => [t('المسمى الوظيفي'), 'text', 'auto'], 'event' => [t('مكان اللقاء (اختياري)'), 'text', 'auto']] as $k => [$v, $ty, $dir]): ?><label class="label"><?= e($v) ?><input name="<?= $k ?>" type="<?= $ty ?>" maxlength="<?= $k === 'phone' ? 40 : ($k === 'event' ? 120 : 255) ?>" class="input text-sm" dir="<?= $dir ?>"></label><?php endforeach; ?>
        <div class="sm:col-span-2 flex gap-2 justify-end"><button type="button" class="btn-ghost" data-card-cancel><?= e(t('إلغاء')) ?></button><button class="btn-primary"><?= e(t('إضافة إلى العملاء')) ?></button></div></form></section>

    <?php if ($mgr): $sOn = $sheet['url'] !== ''; ?>
    <section id="sheet" class="<?= $sec ?>"><h2 class="font-semibold text-ink-900 mb-1"><?= e(t('ربط Google Sheets')) ?></h2>
      <p class="text-xs text-ink-500 mb-2"><?= e(t('كل صف جديد في الجدول يصبح عميلًا، ويُسحب مرة كل ساعة. مناسب لنماذج Google Forms ولأي جدول تجمع فيه الأرقام.')) ?></p>
      <ol class="hx-steps hx-steps-d mb-3"><?php foreach ([[t('جهّز الجدول'), t('الصف الأول لأسماء الأعمدة: الاسم، الجوال، البريد.')], [t('انشره بصيغة CSV'), t('من: ملف ← مشاركة ← النشر على الويب، ثم اختر CSV.')], [t('ضع الرابط هنا'), t('الصفوف الجديدة تُسحب تلقائيًا كل ساعة.')]] as $i => [$h, $d]): ?><li class="<?= $sOn ? 'done' : ($i === 0 ? 'on' : '') ?>"><b><?= $i + 1 ?></b><span><?= e($h) ?><small><?= e($d) ?></small></span></li><?php endforeach; ?></ol>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('تنبيه: الجدول المنشور على الويب يستطيع فتحه كل من لديه رابطه.')) ?></p>
      <form method="post" class="space-y-3" data-no-ajax data-sheet<?= $sOn ? ' data-linked' : '' ?>><?= csrf_field() ?><input type="hidden" name="action" value="sheet_save">
        <label class="label"><?= e(t('رابط الجدول')) ?><input name="url" type="url" maxlength="600" class="input text-sm" dir="ltr" value="<?= e($sheet['url']) ?>" placeholder="https://docs.google.com/spreadsheets/d/e/…/pub?output=csv"></label>
        <label class="flex items-center gap-2 text-sm" data-skip<?= $sOn ? ' hidden' : '' ?>><input type="checkbox" name="skip_old" value="1"> <?= e(t('تجاهل الصفوف الموجودة الآن، وابدأ من الصفوف الجديدة')) ?></label>
        <div class="flex flex-wrap gap-2 justify-end"><?php if ($sOn): ?><button type="button" class="btn-ghost" data-sheet-run><?= e(t('سحب الآن')) ?></button><button type="button" class="btn-danger-ghost" data-sheet-off><?= e(t('إلغاء الربط')) ?></button><?php endif; ?><button class="btn-primary"><?= e(t('حفظ وسحب')) ?></button></div></form>
      <?php if ($sOn): ?><p class="text-xs mt-3 <?= $sheet['err'] !== '' ? 'text-red-600' : 'text-ink-500' ?>"><?= e($sheet['err'] !== '' ? cap_sheet_err((string)$sheet['err']) : ($sheet['last'] ? t('آخر سحب: %s · صفوف الجدول: %s', fmt_date($sheet['last'], 'd/m/Y h:i A'), number_format((int)$sheet['rows'])) : '')) ?><?= (int)$sheet['left'] > 0 ? ' · ' . e(t('بقي %s صف، تُسحب في المرات القادمة.', (int)$sheet['left'])) : '' ?></p><?php endif; ?>
      <?php if ($sOn && (int)$sheet['bad'] > 0): ?><p class="text-xs mt-1 text-amber-700"><?= e(t('صفوف لم تُسحب لأنها بلا رقم أو بريد صحيح: %s. أرقامها في الجدول: %s', (int)$sheet['bad'], implode(lang() === 'ar' ? '، ' : ', ', array_map('intval', (array)$sheet['badRows'])) . ((int)$sheet['bad'] > count((array)$sheet['badRows']) ? '…' : ''))) ?></p><?php endif; ?>
      <?php if ($sOn && $sheet['heads']): $mo = $sheet['err'] === 'cols'; ?>
      <details class="mt-3 rounded-xl border border-ink-200 p-3" data-sheet-map<?= $mo ? ' open' : '' ?>><summary class="cursor-pointer text-sm font-semibold text-ink-900"><?= e(t('أعمدة الجدول')) ?></summary>
        <p class="text-xs text-ink-500 mt-2"><?= e(t('اختر العمود الذي يُقرأ منه كل حقل. يكفي الجوال أو البريد.')) ?></p>
        <form method="post" class="mt-3 space-y-3" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="sheet_map">
          <div class="grid sm:grid-cols-2 gap-3"><?php foreach (cap_sheet_fields() as $k => $lb): $cur = (string)($sheet['cols'][$k] ?? ''); ?><label class="label"><?= e($lb) ?><select name="map[<?= $k ?>]" class="input text-sm"><option value="-"><?= e(t('لا يوجد')) ?></option><?php foreach ((array)$sheet['heads'] as $h): ?><option value="<?= e($h) ?>"<?= $h === $cur ? ' selected' : '' ?>><?= e($h) ?></option><?php endforeach; ?></select></label><?php endforeach; ?></div>
          <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="skip_old" value="1"<?= $mo && (int)$sheet['seen'] < 1000000000 ? '' : ' checked' ?>> <?= e(t('إن تغيّر عمود الجوال أو البريد: تجاهل الصفوف الموجودة الآن')) ?></label>
          <div class="flex justify-end"><button class="btn-primary"><?= e(t('حفظ الأعمدة وسحب')) ?></button></div></form></details><?php endif; ?>
    </section><?php endif; ?>
  </div>

  <dialog id="qr-dlg" aria-labelledby="qr-n" class="p-0 rounded-2xl border border-ink-200 bg-white shadow-2xl backdrop:bg-ink-900/40"><div class="p-5 text-center space-y-3"><b id="qr-n" class="block text-ink-900 max-w-xs mx-auto break-words"></b><img id="qr-img" class="mx-auto w-64 h-64" alt="<?= e(t('رمز QR')) ?>"><div class="flex gap-2 justify-center"><a id="qr-dl" class="btn-primary !py-1.5 !text-xs" download="qr.png"><?= e(t('تنزيل الصورة')) ?></a><button type="button" class="btn-ghost !py-1.5 !text-xs" data-qr-close><?= e(t('إغلاق')) ?></button></div></div></dialog>
  <script<?= csp_nz() ?>>window.CAP = <?= json_encode(['waName' => t('اسم الرابط'), 'waArchQ' => t('يختفي الرابط من القائمة، ويبقى يعمل في كل إعلان يستخدمه. هل تريد أرشفته؟'), 'arch' => t('أرشفة'), 'saved0' => t('تم الحفظ.'), 'save' => t('حفظ'), 'waShow' => t('عرض المؤرشفة (%s)', (int)$waTot['ar']), 'waHide' => t('إخفاء المؤرشفة'), 'left' => t('جارٍ السحب. بقي %s صف…'), 'over' => t('هل تريد استبدال تعديل زميلك بما كتبته؟'), 'overY' => t('استبدال تعديله'), 'hits' => t('%s ضغطة'), 'copy' => t('نسخ'), 'copied' => t('تم النسخ'), 'copyErr' => t('تعذّر النسخ. انسخ الرابط يدويًا.'), 'err' => t('تعذّر الاتصال بالخادم. حاول مرة أخرى.'), 'reading' => t('جارٍ قراءة البطاقة…'), 'none' => t('لم نجد نصًا واضحًا. جرّب صورة أوضح، أو اكتب البيانات يدويًا.'), 'big' => t('حجم الصورة أكبر من 15 ميجابايت.'), 'img' => t('اختر صورة للبطاقة.'), 'review' => t('راجع البيانات ثم احفظها.'), 'saved' => t('أُضيف العميل.'), 'merged' => t('العميل موجود من قبل، واكتملت بياناته الناقصة.'), 'open' => t('فتح العميل'), 'dup' => t('هذا الرابط موجود من قبل.'),
      'qrErr' => t('الرابط أطول من أن يوضع في رمز QR.'), 'offQ' => t('سيتوقف سحب الصفوف الجديدة. العملاء المضافون يبقون. هل تريد إلغاء الربط؟'), 'pull' => t('جارٍ السحب. قد يستغرق ذلك دقيقة.'), 'leave' => t('لم تُحفظ الصفحة. هل تريد إغلاقها؟'), 'self' => url('crm_capture'), 'csrf' => csrf_token()], $js) ?>;</script>
  <script src="assets/vendor/qrcode-generator-1.4.4.js?v=1.4.4"></script>
  <?php foreach (['extract', 'hub-ui', 'card-ask', 'crm-capture', 'cap-ux', 'hub'] as $f): ?><script src="assets/<?= $f ?>.js?v=<?= asset_v('assets/' . $f . '.js') ?>"></script>
  <?php endforeach; ?>
<?php });
