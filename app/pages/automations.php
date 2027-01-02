<?php
$err = null;
$z = zernio_or_null($err);
$editId = (string)($_GET['id'] ?? '');
$isNew = !empty($_GET['new']);
$wid0 = (int)ws('id');

/** الحقول المشتركة من النموذج، بحدودها: [الحقول، خطأ] */
function au_post_fields(): array
{
    $cut = function (string $k, int $n): string { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $n); };
    $match = (string)($_POST['match_mode'] ?? 'contains');
    $f = ['name' => $cut('name', 100), 'kw' => acr_keywords((string)($_POST['keywords'] ?? '')), 'match' => in_array($match, ['exact', 'contains', 'word'], true) ? $match : 'contains',
        'cmode' => ($_POST['reply_mode'] ?? '') === 'ai' ? 'ai' : 'fixed', 'reply' => $cut('comment_reply', 1000), 'cins' => $cut('ai_instructions', 500),
        'dmode' => ($_POST['dm_mode'] ?? '') === 'ai' ? 'ai' : 'fixed', 'dm' => $cut('dm_message', 1000), 'dins' => $cut('dm_instructions', 500), 'on' => !empty($_POST['is_active']),
        'sug' => ($_POST['send_mode'] ?? '') === 'send' ? 0 : 1, 'hf' => '', 'ht' => '', 'hd' => [], 'cap' => max(0, min(1000, (int)($_POST['cap'] ?? 0)))];
    if (!empty($_POST['hours_on'])) { $hr = function (string $k) { $v = (string)($_POST[$k] ?? ''); return ctype_digit($v) && (int)$v < 24 ? (string)(int)$v : ''; }; $f['hf'] = $hr('hf'); $f['ht'] = $hr('ht');
        $f['hd'] = array_values(array_unique(array_filter(array_map('intval', array_filter((array)($_POST['hd'] ?? []), 'is_scalar')), function ($d) { return $d >= 0 && $d < 7; }))); if (count($f['hd']) === 7) $f['hd'] = [];
        if ($f['hf'] === '' || $f['ht'] === '' || $f['hf'] === $f['ht']) return [$f, t('اختر بداية ونهاية مختلفتين لساعات العمل.')]; if (!is_array($_POST['hd'] ?? null) || !$_POST['hd']) return [$f, t('اختر يوم عمل واحدًا على الأقل.')]; }
    if (is_scalar($_POST['cap'] ?? 0) && (int)($_POST['cap'] ?? 0) > 1000) return [$f, t('الحد الأقصى للردود في اليوم 1000. اكتب رقمًا أقل، أو اترك الخانة فارغة بلا حد.')];
    return [$f, $f['name'] === '' ? t('اكتب اسمًا للرد التلقائي.') : null];
}

/** إعدادات القاعدة المحلية من الحقول: [الإعدادات، خطأ] */
function au_local_rule(array $f, bool $isDm, string $plat): array
{
    $base = ['name' => $f['name'], 'kw' => $f['kw'], 'match' => $f['match'], 'sug' => $f['sug'], 'hf' => $f['hf'], 'ht' => $f['ht'], 'hd' => $f['hd'], 'cap' => $f['cap']];
    if ($isDm) {
        if ($f['dmode'] === 'fixed' && $f['dm'] === '') return [null, t('اكتب نص الرسالة الخاصة.')];
        return [$base + ['mode' => $f['dmode'], 'text' => $f['dm'], 'ins' => $f['dins']], null];
    }
    $canDm = ip_automation_dm_platform($plat);
    $dm = $canDm && ($f['dmode'] === 'ai' || $f['dm'] !== '');
    if ($f['cmode'] === 'fixed' && $f['reply'] === '' && !$dm) return [null, $canDm ? t('اكتب ردًا عامًا أو رسالة خاصة على الأقل.') : t('%s تدعم الرد العام فقط، فاكتب الرد العام.', platform_label($plat))];
    return [$base + ['mode' => $f['cmode'], 'reply' => $f['reply'], 'ins' => $f['cins'], 'dmode' => $canDm ? $f['dmode'] : 'none', 'dtext' => $f['dm'], 'dins' => $f['dins']], null];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? ''); $id = (string)($_POST['id'] ?? ''); $local = acr_is_id($id); $json = in_array($action, ['toggle_json', 'sug_send', 'sug_drop', 'try_real', 'overlap', 'posts'], true);
    $home = url('automations'); $self = $id !== '' ? url('automations', ['id' => $id]) : url('automations', ['new' => 1]);
    $J = function (array $d, int $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
    $fail = function (string $m, ?string $to = null, int $code = 422) use ($json, $J, $self) { if ($json) $J(['ok' => false, 'error' => $m], $code); flash('error', $m); redirect($to ?? $self); };
    if (!can('automations.manage')) $fail(t('ليست لديك صلاحية إدارة الردود التلقائية.'), $home, 403);
    if (!$local && !$z) $fail(t('اربط حساب النشر من صفحة التكاملات أولًا.'), $home);
    if (in_array($action, ['sug_send', 'sug_drop'], true)) {
        $sid = (string)($_POST['sid'] ?? '');
        if ($action === 'sug_drop') { $x = acr_sug_take($wid0, $sid); if ($x) { acr_note($wid0, (string)$x['rule'], (string)$x['who'], '', (string)$x['in'], '', 'skipped'); log_activity('automation.sug_drop', (string)$x['name']); } $J(['ok' => true, 'n' => count(acr_sug_all($wid0))]); }
        $er = acr_sug_send($wid0, $z, $sid, mb_substr(trim((string)($_POST['rt'] ?? '')), 0, 1000), mb_substr(trim((string)($_POST['dt'] ?? '')), 0, 1000));
        $has = (bool)array_filter(acr_sug_all($wid0), function ($x) use ($sid) { return $x['id'] === $sid; }); $J(['ok' => $er === '', 'error' => $er, 'gone' => !$has], $er === '' || !$has ? 200 : 422);
    }
    if ($action === 'overlap' || $action === 'posts') { // قراءة فقط: هل يعمل رد آخر على الرسائل نفسها؟ ومنشورات الحساب للاختيار منها
        $acs = array_slice(array_values(array_filter(array_map('strval', array_filter((array)($_POST['account_ids'] ?? []), 'is_scalar')), 'acr_acc_ok')), 0, 20); session_write_close(); $o = [];
        try {
            if ($action === 'overlap') { foreach ($acs as $ac) $o = array_merge($o, acr_overlaps($wid0, $z, $ac, acr_keywords((string)($_POST['keywords'] ?? '')), (string)($_POST['match_mode'] ?? 'contains'), [$id])); $J(['ok' => true, 'ask' => acr_overlap_ask(array_values(array_unique($o)))]); }
            if ($acs) foreach ((array)($z->commentedPosts(['limit' => 50, 'profileId' => zernio_profile(), 'accountId' => $acs[0]])['data'] ?? []) as $p) { if ((string)($p['accountId'] ?? '') !== $acs[0]) continue; $pi = (string)($p['platformPostId'] ?? '') ?: (string)($p['id'] ?? ''); if ($pi === '') continue;
                $th = (string)($p['picture'] ?? $p['thumbnail'] ?? $p['image'] ?? ''); $o[] = ['id' => $pi, 'tx' => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($p['content'] ?? $p['message'] ?? ''))), 0, 90), 'img' => strncmp($th, 'https://', 8) === 0 ? $th : '', 'at' => ($d0 = (string)($p['createdTime'] ?? $p['createdAt'] ?? '')) !== '' ? fmt_date($d0, 'd/m/Y') : '', 'n' => (int)($p['commentCount'] ?? 0)]; }
            $J(['ok' => true, 'items' => $o]);
        } catch (Throwable $ex) { $J(['ok' => false, 'error' => acr_error_text($ex)], 502); }
    }
    if ($action === 'try_real') { // قراءة فقط: لا يُرسل شيء ولا يُستدعى الذكاء الاصطناعي
        [$f] = au_post_fields(); $r0 = $id !== '' ? acr_get($wid0, $id) : null; $isDm = $r0 ? ($r0['trig'] ?? '') === 'dm' : in_array('dm', (array)($_POST['targets'] ?? []), true);
        $ac = $r0 ? (string)$r0['acc'] : (string)(((array)($_POST['account_ids'] ?? []))[0] ?? ''); if ($ac === '' || !acr_acc_ok($ac)) $J(['ok' => false, 'error' => t('اختر حسابًا واحدًا على الأقل.')], 422);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        try { $rec = acr_recent($z, $ac, $isDm, $isDm ? '' : (string)($r0['post'] ?? trim((string)($_POST['platform_post_id'] ?? ''))), $part); } catch (Throwable $ex) { $J(['ok' => false, 'error' => acr_error_text($ex)], 502); }
        $J(['ok' => true, 'part' => $part, 'items' => array_map(function ($x) use ($f) { return ['who' => $x['who'], 'tx' => mb_substr($x['tx'], 0, 300), 'at' => $x['at'] ? fmt_date(gmdate('c', $x['at']), 'd/m h:i A') : '', 'hit' => acr_match(['kw' => $f['kw'], 'match' => $f['match']], $x['tx'])]; }, $rec)]);
    }
    $gone = t('هذا الرد التلقائي لم يعد موجودًا.'); $aiOk = function_exists('ai_connection') && ai_connection();
    try {
        // العنصر الحالي: للتأكد من وجوده ومن أن حسابه مسموح لهذا العضو
        $cur = null; $name = '';
        if ($id !== '') {
            if ($local) { $cur = acr_get($wid0, $id); $acc = (string)($cur['acc'] ?? ''); }
            else { $cur = ip_automation($z, $id)['automation'] ?? null; $acc = acr_item_acc((array)$cur); }
            if ($cur === null) $fail($gone, $home, 404);
            if ($local ? !acr_acc_ok($acc) : !acr_item_ok($z, (array)$cur)) $fail(t('هذا الحساب غير متاح لك. اطلب الصلاحية من مدير الشركة.'), $home, 403);
            $name = (string)($cur['name'] ?? $id);
        }
        if (($json || $action === 'toggle') && $id !== '') {
            $on = $json ? ($_POST['on'] ?? '') === '1' : !empty($_POST['on']);
            if ($on && $local && !$aiOk && ((($cur['mode'] ?? 'ai') === 'ai') || ($cur['dmode'] ?? '') === 'ai')) $fail(t('اربط الذكاء الاصطناعي من صفحة التكاملات أولًا.'), $home);
            if ($json && $on && $local && ($cur['trig'] ?? '') === 'dm' && empty($_POST['force'])) { try { $ask = acr_overlap_ask(acr_overlaps($wid0, $z, (string)$cur['acc'], (array)($cur['kw'] ?? []), (string)($cur['match'] ?? 'contains'), [$id])); } catch (Throwable $ex) { $ask = ''; } if ($ask !== '') $J(['ok' => false, 'ask' => $ask]); }
            if ($local) { if (!acr_set_on($wid0, $id, $on)) $fail($gone, $home, 404); } else ip_update_automation($z, $id, ['isActive' => $on]);
            log_activity('automation.' . ($on ? 'enable' : 'disable'), $name);
            if ($json) $J(['ok' => true, 'on' => $on, 'status' => $on ? 'active' : 'paused']);
            flash('success', $on ? t('تم تشغيل الرد التلقائي.') : t('تم إيقاف الرد التلقائي.')); redirect($home);
        }
        if ($action === 'delete' && $id !== '') {
            if ($local) { if (!acr_delete($wid0, $id)) $fail($gone, $home, 404); } else ip_delete_automation($z, $id);
            log_activity('automation.delete', $name); flash('success', t('تم حذف الرد التلقائي.')); redirect($home);
        }
        if ($action === 'create') {
            if (!$z) $fail(t('اربط حساب النشر من صفحة التكاملات أولًا.'), $home);
            [$f, $e1] = au_post_fields(); if ($e1) $fail($e1);
            $tg = array_values(array_intersect(['comment', 'dm'], (array)($_POST['targets'] ?? [])))[0] ?? ''; $isDm = $tg === 'dm'; // نوع واحد لكل رد تلقائي
            if ($tg === '') $fail(t('اختر التعليقات أو الرسائل.'));
            $want = array_map('strval', (array)($_POST['account_ids'] ?? []));
            $accs = array_values(array_filter(ip_accounts($z, $isDm ? acr_dm_platforms() : ip_automation_platforms()), function ($a) use ($want) { return in_array((string)$a['_id'], $want, true) && acr_acc_ok((string)$a['_id']); }));
            if (!$accs) $fail(t('اختر حسابًا واحدًا على الأقل يدعم ما اخترته.'));
            $post = $isDm ? '' : mb_substr(trim((string)($_POST['platform_post_id'] ?? '')), 0, 200);
            if ($post !== '' && count($accs) > 1) $fail(t('المنشور المحدد يخص حسابًا واحدًا. اختر حسابًا واحدًا أو اترك خانة المنشور فارغة.'));
            if (!$aiOk && ($f['dmode'] === 'ai' || (!$isDm && $f['cmode'] === 'ai'))) $fail(t('اربط الذكاء الاصطناعي من صفحة التكاملات أولًا.'));
            // نتحقق من كل الحسابات أولًا حتى لا يُحفظ بعضها ويفشل الباقي
            $new = [];
            foreach ($accs as $a) {
                [$cfg, $e2] = au_local_rule($f, $isDm, (string)$a['platform']); if ($e2) $fail($e2);
                $new[] = acr_on($cfg + ['id' => 'ai_' . bin2hex(random_bytes(5)), 'trig' => $tg, 'acc' => (string)$a['_id'], 'plat' => (string)$a['platform'], 'acc_name' => (string)($a['displayName'] ?? $a['username'] ?? ''), 'post' => $post, 'n' => 0, 'log' => [], 'created' => time()], $f['on']);
            }
            // القاعدة نفسها (الحساب والمنشور والكلمات والمواعيد) موجودة؟ الفحص والحفظ داخل القفل نفسه: نقرتان = قاعدة واحدة
            $sig = function (array $r) { $k = array_values(array_unique(array_map(function ($x) { return acr_norm((string)$x); }, (array)($r['kw'] ?? [])))); sort($k); return json_encode([$r['trig'] ?? 'comment', (string)($r['acc'] ?? ''), (string)($r['post'] ?? ''), $k, $k ? ($r['match'] ?? 'contains') : '', $r['hf'] ?? '', $r['ht'] ?? '', $r['hd'] ?? '']); };
            $twin = null;
            acr_edit($wid0, function (array $all) use ($new, $sig, &$twin) { $have = []; foreach ($all as $r) $have[$sig($r)] = $r; foreach ($new as $r) if (isset($have[$sig($r)])) { $twin = $have[$sig($r)]; return $all; } return array_merge($all, $new); });
            if ($twin) $fail(t('يوجد رد تلقائي للحساب والكلمات نفسها: «%s». عدّله بدل إنشاء رد آخر.', (string)($twin['name'] ?? '')), url('automations', ['id' => (string)$twin['id']]), 409);
            log_activity('automation.create', $f['name']);
            flash('success', count($new) > 1 ? t('تم إنشاء الرد التلقائي. عدد الحسابات: %s.', count($new)) : t('تم إنشاء الرد التلقائي.'));
            redirect(url('automations', ['id' => $new[0]['id']]));
        }
        if ($action === 'update' && $id !== '') {
            [$f, $e1] = au_post_fields(); if ($e1) $fail($e1);
            if ($local) {
                $isDm = ($cur['trig'] ?? '') === 'dm';
                [$cfg, $e2] = au_local_rule($f, $isDm, (string)$cur['plat']); if ($e2) $fail($e2);
                // إيقاف قاعدة أو تعديلها وهي متوقفة لا يحتاج إلى ربط الذكاء الاصطناعي
                if ($f['on'] && !$aiOk && ($cfg['mode'] === 'ai' || ($cfg['dmode'] ?? '') === 'ai')) $fail(t('اربط الذكاء الاصطناعي من صفحة التكاملات أولًا، أو أوقف الرد ثم احفظ.'));
                acr_put($wid0, acr_on(array_merge($cur, $cfg), $f['on']));
            } else {
                $canDm = ip_automation_dm_platform((string)($cur['platform'] ?? '')); // المنصة من المزوّد لا من النموذج
                if ($canDm && $f['dm'] === '') $fail(t('اكتب نص الرسالة الخاصة.'));
                if (!$canDm && $f['reply'] === '') $fail(t('%s تدعم الرد العام فقط، فاكتب الرد العام.', platform_label((string)($cur['platform'] ?? ''))));
                ip_update_automation($z, $id, ['name' => $f['name'], 'keywords' => $f['kw'], 'matchMode' => $f['match'], 'commentReply' => $f['reply'], 'isActive' => $f['on']] + ($canDm ? ['dmMessage' => $f['dm']] : []));
            }
            log_activity('automation.update', $f['name']); flash('success', t('تم حفظ التعديلات.')); redirect($self);
        }
        $fail(t('إجراء غير معروف.'), $home, 400);
    } catch (ZernioException $ex) { $fail(acr_error_text($ex), null, 502); }
}

$list = []; $wfs = []; $accounts = []; $current = null; $logs = []; $apiErrors = []; $missing = false;
// بيئة الاختبار فقط: بيانات تجريبية من ملف (هذا المتغير غير موجود على أي خادم حقيقي)
$fixture = getenv('AUTOMATIONS_FIXTURE');
if ($z) {
    if ($fixture && is_file($fixture)) {
        $fx = json_decode((string)file_get_contents($fixture), true) ?: [];
        $list = $fx['automations'] ?? []; $accounts = $fx['accounts'] ?? []; $wfs = $fx['workflows'] ?? []; if (!empty($fx['error'])) $apiErrors[] = (string)$fx['error'];
        foreach ($list as $it) if (($it['id'] ?? '') === $editId) { $current = $it; $logs = $it['recentLogs'] ?? []; }
    } else {
        // كل مصدر على حدة: تعطّل واحد لا يخفي الباقي
        try { $list = ip_automations($z); } catch (ZernioException $ex) { $apiErrors[] = acr_error_text($ex); }
        try { $wfs = ip_workflows($z, null); } catch (ZernioException $ex) { $apiErrors[] = acr_error_text($ex); }
        if ($editId !== '' && !acr_is_id($editId)) try {
            $r = ip_automation($z, $editId); $current = $r['automation'] ?? null; $logs = $r['logs'] ?? $r['recentLogs'] ?? $current['recentLogs'] ?? [];
        } catch (ZernioException $ex) { if ((int)$ex->status !== 404) $apiErrors[] = acr_error_text($ex); }
        if ($isNew) try { $accounts = ip_accounts($z, array_values(array_unique(array_merge(ip_automation_platforms(), acr_dm_platforms())))); } catch (ZernioException $ex) { $apiErrors[] = acr_error_text($ex); }
    }
    foreach (acr_all($wid0) as $r0) { $it0 = acr_as_item($r0); $list[] = $it0; if ($editId !== '' && $editId === $r0['id']) { $current = $it0; $logs = $it0['recentLogs']; } }
    // عضو محدود بحسابات معيّنة لا يرى غيرها
    $list = array_values(array_filter($list, function ($i) { return acr_acc_ok(acr_item_acc((array)$i)); }));
    $wfs = array_values(array_filter($wfs, function ($i) { return acr_acc_ok(acr_item_acc((array)$i)); }));
    $accounts = array_values(array_filter($accounts, function ($a) { return acr_acc_ok((string)($a['_id'] ?? '')); }));
    if ($current && !($z && empty($current['local']) ? acr_item_ok($z, (array)$current) : acr_acc_ok(acr_item_acc($current)))) { $current = null; $logs = []; }
    // بلا اختيار: يُفتح أول رد في القائمة على الشاشات الواسعة بدل عمود فارغ
    if ($editId === '' && !$isNew && $list && !empty($list[0]['local'])) { $GLOBALS['au_auto'] = true; $current = $list[0]; $editId = (string)$current['id']; $logs = $current['recentLogs'] ?? []; }
    $missing = $editId !== '' && !$current;
    $logs = array_map(function ($l) { $l = (array)$l; return isset($l['st']) ? ['st' => (string)$l['st'], 'who' => (string)($l['who'] ?? ''), 'in' => (string)($l['in'] ?? ''), 'out' => (string)($l['out'] ?? ''), 'at' => !empty($l['at']) ? gmdate('c', (int)$l['at']) : null]
        : ['st' => (string)($l['status'] ?? ''), 'who' => (string)($l['commenterName'] ?? $l['commenterUsername'] ?? ''), 'in' => (string)($l['commentText'] ?? ''), 'out' => (string)($l['error'] ?? ''), 'at' => $l['createdAt'] ?? null]; }, (array)$logs);
}

render(t('الردود التلقائية'), 'automations', function () use ($z, $list, $wfs, $accounts, $current, $logs, $editId, $isNew, $apiErrors, $missing) {
    $auto = !empty($GLOBALS['au_auto']); // فُتح تلقائيًا: الجوال يبقى على القائمة
    if (!$z) { no_api_box(); return; }
    $rows = array_merge(array_map(function ($i) use ($editId) { return au_row_rule((array)$i, $editId); }, $list), array_map(function ($w) { return au_row_flow((array)$w); }, $wfs));
    $total = count($rows); $st = array_count_values(array_column($rows, 'st')); $on = $st['active'] ?? 0; $draft = $st['draft'] ?? 0; $msg = array_count_values(array_column($rows, 'kind'))['msg'] ?? 0;
    $editing = $isNew || $current; $a = (array)$current; $local = !$current || !empty($a['local']); $isDm = $current && ($a['trigger'] ?? '') === 'dm'; $plat = (string)($a['platform'] ?? '');
    $newUrl = url('automations', ['new' => 1]); $newBtn = '<a href="' . e($newUrl) . '" class="btn-primary">' . ui_icon('plus', 'w-4 h-4') . e(t('رد تلقائي جديد')) . '</a>';
    // نص يتبدّل عند اختيار الرسائل الخاصة بدل التعليقات (السكربت يقرأ data-dm)
    $sw = function (string $cm, string $dm) use ($isDm): string { return 'data-cm="' . e($cm) . '" data-dm="' . e($dm) . '">' . e($isDm ? $dm : $cm); };
    $modes = ['contains' => [t('يحتوي على الكلمة'), t('أي تعليق يحتوي الكلمة، ولو كانت جزءًا من كلمة أطول.'), t('أي رسالة تحتوي الكلمة، ولو كانت جزءًا من كلمة أطول.')], 'word' => [t('كلمة مستقلة'), t('يجب أن تكون الكلمة مستقلة، لا جزءًا من كلمة أخرى.'), t('يجب أن تكون الكلمة مستقلة، لا جزءًا من كلمة أخرى.')], 'exact' => [t('مطابق تمامًا'), t('يجب أن يتكوّن التعليق من هذه الكلمة فقط.'), t('يجب أن تتكوّن الرسالة من هذه الكلمة فقط.')]];
    $aiOk = function_exists('ai_connection') && ai_connection();
    $step = function (string $n, string $attrs) { return '<div class="flex items-center gap-2"><span class="au-step" aria-hidden="true">' . $n . '</span><h3 class="text-sm font-semibold text-ink-900" ' . $attrs . '</h3></div>'; };
    // اختيار «نص ثابت / ذكاء اصطناعي»
    $modePick = function (string $field, bool $ai, string $label, string $fx, string $aiTx) use ($aiOk): string {
        $h = '<div class="grid sm:grid-cols-2 gap-2" role="radiogroup" aria-label="' . e($label) . '">';
        foreach (['fixed' => [t('نص ثابت'), $fx, false], 'ai' => [t('بالذكاء الاصطناعي'), $aiOk ? $aiTx : t('اربط الذكاء الاصطناعي أولًا'), !$aiOk && !$ai]] as $v => [$l, $d, $dis])
            $h .= '<label class="au-kc' . ($dis ? ' opacity-50' : '') . '"><input type="radio" name="' . $field . '" value="' . $v . '" class="sr-only"' . (($v === 'ai') === $ai ? ' checked' : '') . ($dis ? ' disabled' : '') . '><b>' . e($l) . '</b><small>' . e($d) . '</small></label>';
        return $h . '</div>' . ($aiOk ? '' : '<p class="text-xs text-ink-500"><a class="link" href="' . e(url('connectors')) . '">' . e(t('ربط الذكاء الاصطناعي')) . '</a></p>');
    };
    $aiC = $current && !$isDm && !empty($a['ai']); $aiD = $current && ($isDm ? !empty($a['ai']) : !empty($a['dmAi'])); $dIns = (string)($isDm ? ($a['instructions'] ?? '') : ($a['dmInstructions'] ?? ''));
    ?>
    <div class="ui-head">
      <div><p><?= e(t('ردّ تلقائيًا على التعليقات والرسائل الخاصة حسب الكلمات التي يكتبها العميل، بنص ثابت أو بالذكاء الاصطناعي.')) ?></p></div>
      <?php pa_start(); ?><div class="flex flex-wrap gap-2"><button type="button" class="btn-ghost" popovertarget="au-how"><?= ui_icon('bulb', 'w-4 h-4') ?><?= e(t('طريقة العمل')) ?></button><?= $newBtn ?></div><?php pa_end(); ?>
      <div id="au-how" popover class="m-auto w-[min(440px,94vw)] rounded-2xl border border-ink-200 bg-white p-5 shadow-2xl text-sm text-ink-700 space-y-2"><h2 class="font-semibold text-ink-900"><?= e(t('طريقة العمل')) ?></h2>
        <p><?= e(t('تختار الحساب والكلمات والرد. وعندما يكتب عميل إحدى الكلمات، يصله الرد خلال دقائق.')) ?></p><p><?= e(t('كل تعليق يُرَدّ عليه مرة واحدة. وفي الرسائل الخاصة لا يتجاوز الرد التلقائي 10 ردود للمحادثة في الساعة.')) ?></p><p><?= e(t('لا يشمل الرد ما كُتب قبل تشغيله.')) ?></p></div>
    </div>
    <?php foreach (array_unique($apiErrors) as $er): ?><div class="mb-4"><?= au_state('alert', t('تعذّر تحميل جزء من الردود التلقائية'), $er, '<a class="btn-ghost" href="' . e(url('automations', $editId !== '' ? ['id' => $editId] : [])) . '">' . e(t('إعادة المحاولة')) . '</a>', true) ?></div><?php endforeach; ?>
    <?php if ($missing && !$apiErrors): ?><div class="mb-4"><?= au_state('search', t('هذا الرد التلقائي غير موجود'), t('ربما حُذف، أو أن حسابه غير متاح لك. اختر ردًا آخر من القائمة.'), '<a class="btn-ghost" href="' . e(url('automations')) . '">' . e(t('كل الردود التلقائية')) . '</a>') ?></div><?php endif; ?>
    <?php $sg = can('automations.manage') ? array_reverse(array_values(array_filter(acr_sug_all((int)ws('id')), function ($x) { return acr_acc_ok((string)$x['acc']); }))) : []; if ($sg): ?>
    <details class="card au-sgs mb-4" id="au-sgs" <?= $editing && !$auto ? '' : 'open' ?>><summary><b><?= e(t('ردود مقترحة تنتظر موافقتك')) ?></b> <span class="au-tag bg-amber-100 text-amber-800 tabular-nums" id="au-sgn"><?= count($sg) ?></span><small><?= e(t('لا يصل شيء إلى العميل قبل أن تضغط «إرسال».')) ?></small></summary>
      <?php if (count(acr_sug_all((int)ws('id'))) >= 100 && (int)setting('acr_sug_full_' . (int)ws('id'), '0') > 0): ?><p class="px-4 pt-3 text-xs text-amber-800" role="note"><?= e(t('القائمة ممتلئة: نحتفظ بآخر 100 اقتراح ونحذف الأقدم. أرسل أو تجاهل ما أمامك.')) ?></p><?php endif; ?>
      <div class="au-sgl"><?php foreach ($sg as $x): $late = acr_sug_late($x); ?><article class="au-sg" data-sid="<?= e($x['id']) ?>">
        <header><?= platform_icon((string)$x['plat'], 'w-4 h-4') ?><b dir="auto"><?= e($x['who'] !== '' ? $x['who'] : t('عميل')) ?></b><span><?= e(($x['kind'] === 'dm' ? t('رسالة خاصة') : t('تعليق')) . ' · ' . act_ago(gmdate('Y-m-d H:i:s', (int)($x['mt'] ?? $x['at'])))) ?></span></header>
        <p class="in" dir="auto"><?= e($x['in']) ?></p><?php if (!empty($x['why'])): ?><p class="text-xs text-amber-800"><?= e(t('راجع قبل الإرسال: %s', (string)$x['why'])) ?></p><?php endif; ?>
        <?php if ($x['rt'] !== '' || $x['kind'] === 'dm'): ?><label><?= e($x['kind'] === 'dm' ? t('الرد') : t('الرد العام')) ?><textarea class="input" data-kb-snips data-k="rt" rows="2" maxlength="1000" dir="auto"><?= e($x['rt']) ?></textarea></label><?php endif; ?>
        <?php if ($x['dt'] !== ''): ?><label><?= e(t('الرسالة الخاصة')) ?><textarea class="input" data-kb-snips data-k="dt" rows="2" maxlength="1000" dir="auto"><?= e($x['dt']) ?></textarea></label><?php endif; ?>
        <footer><span class="er" role="alert"><?= $late ? e(t('مضى أكثر من 24 ساعة على رسالة العميل، فلا تقبل المنصة هذا الرد. افتح المحادثة.')) : '' ?></span><?php if ($x['kind'] === 'dm'): ?><a class="btn-ghost" href="<?= e(url('inbox', ['c' => $x['conv'], 'a' => $x['acc']])) ?>"><?= e(t('المحادثة')) ?></a><?php endif; ?><button type="button" class="btn-ghost" data-sg="drop"><?= e(t('تجاهل')) ?></button><button type="button" class="btn-primary" data-sg="send"<?= $late ? ' disabled' : '' ?>><?= e(t('إرسال')) ?></button></footer></article><?php endforeach; ?></div></details>
    <?php endif; ?>
    <?php if ((!$editing || $auto) && $rows): ?>
      <?= au_kpis([[$total, t('ردود تلقائية')], [$on, t('تعمل الآن')], [(int)array_sum(array_column($rows, 'runs')), t('مرات التشغيل')], [(int)array_sum(array_column($rows, 'fails')), t('رسائل خاصة فشلت')]]) ?>
    <?php endif; ?>
    <?php if ($rows): ?>
    <div class="<?= $editing && !$auto ? 'hidden lg:block' : '' ?>">
      <?= au_kind_tabs($total - $msg, $msg) ?>
      <?= au_toolbar(['all' => [t('الكل'), $total], 'active' => [t('تعمل'), $on], 'paused' => [t('متوقفة'), $total - $on - $draft]] + ($draft ? ['draft' => [t('مسودات'), $draft]] : [])) ?>
    </div>
    <?php endif; ?>

    <div class="au-grid" id="au">
      <!-- القائمة -->
      <div class="card au-col flex flex-col min-h-0 overflow-hidden <?= $editing && !$auto ? 'hidden lg:flex' : 'flex' ?>">
        <div class="flex items-center gap-2 px-4 h-12 border-b border-ink-200 shrink-0"><h2 class="text-sm font-semibold text-ink-900"><?= e(t('الردود التلقائية')) ?></h2><span class="text-xs text-ink-500 tabular-nums" id="au-vis" dir="ltr" aria-live="polite"></span></div>
        <div class="flex-1 min-h-0 overflow-y-auto" id="au-list">
          <?php if (!$rows && !$apiErrors): ?><div class="p-4 lg:hidden"><?= au_state('zap', t('لا توجد ردود تلقائية بعد'), t('أنشئ أول رد تلقائي: كلمة مثل "بكم" في تعليق = رد تلقائي في الرسائل الخاصة.'), $isNew ? '' : $newBtn) ?></div><p class="hidden lg:block p-4 text-sm text-ink-500"><?= e(t('تظهر ردودك هنا بعد إنشائها.')) ?></p><?php endif; ?>
          <?php foreach ($rows as $r) echo au_row_html($r); ?>
          <div id="au-empty" class="hidden p-4"><?= au_state('search', t('لا توجد نتائج'), t('غيّر كلمة البحث أو امسح التصفية.'), '<button type="button" class="btn-ghost" id="au-clear">' . e(t('مسح التصفية')) . '</button>') ?></div>
        </div>
      </div>

      <!-- المحرر -->
      <div class="card au-col flex flex-col min-h-0 overflow-hidden <?= $editing && !$auto ? 'flex' : 'hidden lg:flex' ?>">
        <?php if (!$editing): ?>
          <div class="flex-1 flex flex-col items-center justify-center p-6"><?= !$rows && !$apiErrors ? au_state('zap', t('لا توجد ردود تلقائية بعد'), t('أنشئ أول رد تلقائي: كلمة مثل "بكم" في تعليق = رد تلقائي في الرسائل الخاصة.'), $newBtn) : au_state('zap', t('اختر ردًا تلقائيًا لتعديله، أو أنشئ ردًا جديدًا'), t('عندما يكتب شخص كلمة معيّنة في تعليق أو رسالة، يصله رد تلقائي. الرسالة الخاصة لصاحب التعليق متاحة على إنستجرام وفيسبوك فقط.'), $newBtn) ?></div>
        <?php else: ?>
          <form method="post" id="au-form" class="flex flex-col min-h-0 flex-1" data-fx-reload data-local="<?= $local ? 1 : 0 ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $current ? 'update' : 'create' ?>">
            <?php if ($current): ?><input type="hidden" name="id" value="<?= e($a['id'] ?? '') ?>"><?php endif; ?>
            <div class="px-4 min-h-[3.5rem] py-2 border-b border-ink-200 flex flex-wrap items-center gap-3 shrink-0">
              <a href="<?= e(url('automations')) ?>" class="lg:hidden p-2 -ms-2 rounded-lg hover:bg-ink-100" aria-label="<?= e(t('العودة إلى القائمة')) ?>"><svg class="w-5 h-5 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></a>
              <label for="au-name" class="shrink-0 text-xs text-ink-500"><?= e(t('اسم الرد')) ?> <span class="text-red-600" aria-hidden="true">*</span></label><input id="au-name" name="name" required maxlength="100" class="au-nm-in flex-1 min-w-0 bg-transparent border-0 p-0 text-base font-semibold text-ink-900 focus:ring-0 focus:outline-none placeholder:text-ink-400" value="<?= e($a['name'] ?? '') ?>" placeholder="<?= e(t('مثال: السعر في الخاص')) ?>" dir="auto">
              <label class="inline-flex items-center gap-2 text-xs text-ink-600 cursor-pointer"><?= au_switch('name="is_active" value="1"', (bool)($a['isActive'] ?? true), t('تشغيل هذا الرد')) ?><span class="au-onlbl"></span></label>
            </div>
            <div class="au-scroll flex-1 min-h-0 overflow-y-auto p-5 space-y-6">
              <?php if (!$current): ?>
              <section class="space-y-2">
                <h3 class="text-sm font-semibold text-ink-900"><?= e(t('يعمل على')) ?></h3>
                <div class="grid sm:grid-cols-2 gap-2" id="au-tg" role="radiogroup" aria-label="<?= e(t('يعمل على')) ?>">
                  <label class="au-kc"><input type="radio" name="targets[]" value="comment" class="sr-only" checked><b><?= e(t('التعليقات')) ?></b><small><?= e(t('رد عام تحت التعليق، ورسالة خاصة لصاحبه')) ?></small></label>
                  <label class="au-kc"><input type="radio" name="targets[]" value="dm" class="sr-only"><b><?= e(t('الرسائل الخاصة')) ?></b><small><?= e(t('رد تلقائي في المحادثة')) ?></small></label>
                </div>
                <p class="text-xs text-ink-500"><?= e(t('اختر نوعًا واحدًا لكل رد تلقائي. ويمكنك اختيار أكثر من حساب، فتُنشأ قاعدة مستقلة لكل حساب.')) ?></p>
              </section>
              <?php endif; ?>
              <!-- 1 المكان -->
              <section class="space-y-3">
                <?= $step('1', '>' . e(t('الحساب'))) ?>
                <?php if (!$current): ?>
                  <div class="grid sm:grid-cols-2 gap-2" id="au-accs" role="group" aria-label="<?= e(t('الحسابات')) ?>">
                    <?php foreach ($accounts as $acc): $p = (string)($acc['platform'] ?? ''); ?>
                      <label class="au-acc"><input type="checkbox" name="account_ids[]" value="<?= e($acc['_id']) ?>" data-plat="<?= e($p) ?>" data-c="<?= in_array($p, ip_automation_platforms(), true) ? 1 : 0 ?>" data-d="<?= in_array($p, acr_dm_platforms(), true) ? 1 : 0 ?>" class="sr-only"><?= platform_icon($p, 'w-5 h-5') ?><span class="text-sm truncate" dir="auto"><?= e(ip_account_label($acc)) ?></span></label>
                    <?php endforeach; ?>
                  </div>
                  <?php if (!$accounts && !$apiErrors): ?><?= au_state('plug', t('لا يوجد حساب مربوط يدعم الردود التلقائية'), t('اربط حسابًا على إنستجرام أو فيسبوك أو واتساب أو غيرها ثم عُد إلى هنا.'), '<a class="btn-primary" href="' . e(url('accounts')) . '">' . e(t('ربط حساب')) . '</a>') ?><?php endif; ?>
                  <p id="au-acchint" class="hidden text-xs text-ink-500" data-c="<?= e(t('الحسابات التي لا تدعم الرد على التعليقات مخفية (%s).')) ?>" data-d="<?= e(t('الحسابات التي لا تدعم الرد على الرسائل الخاصة مخفية (%s).')) ?>"></p>
                  <details class="text-sm" data-cmonly><summary class="cursor-pointer text-xs text-brand-700"><?= e(t('على منشور واحد فقط؟ (اختياري)')) ?></summary>
                    <div id="au-posts" class="mt-2" aria-live="polite"></div><label class="block text-xs text-ink-600 mt-2" for="au-post"><?= e(t('أو اكتب رقم المنشور على المنصة')) ?></label><input id="au-post" name="platform_post_id" maxlength="200" class="input mt-1" dir="ltr">
                    <p class="text-xs text-ink-500 mt-1"><?= e(t('اتركه فارغًا ليعمل على كل المنشورات. المنشور المحدد يحتاج إلى اختيار حساب واحد.')) ?></p></details>
                <?php else: ?>
                  <p class="flex flex-wrap items-center gap-2 text-sm text-ink-700"><?= platform_icon($plat, 'w-5 h-5') ?><bdi><?= e(trim((string)($a['accountName'] ?? '')) !== '' ? platform_label($plat) . ' · ' . $a['accountName'] : platform_label($plat)) ?></bdi> · <?= e($isDm ? t('الرسائل الخاصة') : (!empty($a['platformPostId']) ? t('منشور واحد: %s', $a['postTitle'] ?? $a['platformPostId']) : t('كل المنشورات'))) ?></p>
                  <p class="text-xs text-ink-500"><?= e(t('لا يمكن تغيير الحساب بعد الإنشاء. أنشئ ردًا جديدًا لحساب آخر.')) ?></p>
                <?php endif; ?>
                <p id="au-nodm" class="hidden rounded-xl bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-800"><?= e(t('هذه المنصة لا تدعم الرسائل الخاصة، فسيُرسَل الرد العام وحده.')) ?></p>
              </section>
              <?php if (!empty($a['stop']) && empty($a['isActive'])): ?><p class="rounded-xl bg-red-50 border border-red-200 px-3 py-2 text-xs text-red-700"><?= e(t('توقّف هذا الرد من نفسه بعد 3 أخطاء متتالية (%s). راجع سبب الفشل في «آخر التشغيلات»، ثم شغّله واحفظ.', fmt_date(gmdate('c', (int)$a['stop']), 'd/m h:i A'))) ?></p><?php endif; ?>
              <!-- 2 الكلمات -->
              <section class="space-y-3">
                <?= $step('2', $sw(t('عندما يحتوي التعليق على...'), t('عندما تحتوي الرسالة على...'))) ?>
                <input type="hidden" name="keywords" id="au-kw" value="<?= e(implode(', ', (array)($a['keywords'] ?? []))) ?>">
                <div id="au-chips" class="flex flex-wrap items-center gap-1.5 rounded-xl border border-ink-200 bg-white px-2 py-2 min-h-[2.75rem] focus-within:border-brand-400 focus-within:ring-4 focus-within:ring-brand-500/10 transition cursor-text">
                  <input id="au-kwin" maxlength="300" class="flex-1 min-w-[8rem] border-0 bg-transparent p-1 text-sm focus:ring-0 focus:outline-none" aria-label="<?= e(t('إضافة كلمة')) ?>" aria-describedby="au-kwhint" placeholder="<?= e(t('اكتب كلمة ثم اضغط Enter')) ?>" dir="auto">
                </div>
                <div class="flex flex-wrap gap-1.5" id="au-sugg"></div>
                <p class="text-xs text-ink-500" id="au-kwhint" aria-live="polite"></p>
                <input type="hidden" name="match_mode" id="au-mode" value="<?= e($a['matchMode'] ?? 'contains') ?>">
                <div class="grid sm:grid-cols-3 gap-2" id="au-modes" role="group" aria-label="<?= e(t('طريقة المطابقة')) ?>">
                  <?php foreach ($modes as $mk => [$ml, $md, $mm]): ?><button type="button" data-mode="<?= $mk ?>" class="au-kc text-start"><b><?= e($ml) ?></b><small <?= $sw($md, $mm) ?></small></button><?php endforeach; ?>
                </div>
              </section>
              <?php if (!$isDm): ?>
              <!-- 3 الرد العام -->
              <section class="space-y-3" data-cmonly>
                <?= $step('3', '>' . e(t('الرد العام تحت التعليق'))) ?>
                <?php if ($local) echo $modePick('reply_mode', $aiC, t('طريقة الرد العام'), t('الرد نفسه لكل تعليق'), t('رد مختلف لكل تعليق من ملف الشركة')); ?>
                <div data-for-mode="reply_mode:ai" class="hidden space-y-2">
                  <label class="label !mb-0" for="au-cins"><?= e(t('تعليمات للرد (اختياري)')) ?></label>
                  <textarea id="au-cins" name="ai_instructions" data-ai="auto_msg,improve,shorten" rows="2" maxlength="500" class="input" dir="auto" placeholder="<?= e(t('مثال: ردّ باختصار، واطلب من العميل إرسال رسالة خاصة للتفاصيل')) ?>"><?= e($a['instructions'] ?? '') ?></textarea>
                  <p class="text-xs text-ink-500"><?= e(t('يكتب ردًا عامًا من ملف شركتك على التعليقات الجديدة فقط (من وقت التشغيل). التعليق الذي يحتاج إنسانًا لا يُرَدّ عليه، ويصل تنبيه إلى المديرين.')) ?></p>
                </div>
                <div data-for-mode="reply_mode:fixed">
                  <div class="flex items-center justify-between"><label class="label !mb-0" for="au-reply"><?= e(t('نص الرد العام')) ?> <span class="text-ink-500 font-normal" id="au-reqlbl"></span></label><span class="au-cnt text-xs text-ink-500 tabular-nums" data-for="comment_reply" dir="ltr"></span></div>
                  <textarea id="au-reply" data-kb-snips data-ai="auto_msg,polish_reply" name="comment_reply" rows="2" maxlength="1000" class="input" dir="auto"><?= e($a['commentReply'] ?? '') ?></textarea>
                  <p class="text-xs text-ink-500 mt-1"><?= e(t('اكتب {name} في أي مكان وسيُستبدل باسم العميل.')) ?></p>
                </div>
              </section>
              <?php endif; ?>
              <!-- الرسالة الخاصة -->
              <section class="space-y-3 hidden" id="au-dmwrap">
                <div class="flex items-center gap-2"><span class="au-step" aria-hidden="true" data-cm="4" data-dm="3"><?= $isDm ? 3 : 4 ?></span><h3 class="text-sm font-semibold text-ink-900" <?= $sw(t('الرسالة الخاصة لصاحب التعليق'), t('الرد في المحادثة')) ?></h3></div>
                <?php if ($local) echo $modePick('dm_mode', $aiD, t('طريقة كتابة الرسالة الخاصة'), t('الرسالة نفسها لكل شخص'), t('رسالة مختلفة لكل شخص من ملف الشركة')); ?>
                <div data-for-mode="dm_mode:fixed">
                  <div class="flex items-center justify-between"><label class="label !mb-0" for="au-dm"><?= e(t('نص الرسالة')) ?></label><span class="au-cnt text-xs text-ink-500 tabular-nums" data-for="dm_message" dir="ltr"></span></div>
                  <textarea id="au-dm" data-kb-snips data-ai="auto_msg,improve" name="dm_message" rows="3" maxlength="1000" class="input" dir="auto" placeholder="<?= e(t('أهلًا! السعر ... وللطلب راسلنا هنا')) ?>"><?= e($a['dmMessage'] ?? '') ?></textarea>
                  <p class="text-xs text-ink-500 mt-1"><?= e(t('اكتب {name} في أي مكان وسيُستبدل باسم العميل.')) ?></p>
                  <p class="text-xs text-ink-500 mt-1 <?= $isDm ? '' : 'hidden' ?>" data-dmonly><?= e(t('من دون كلمات محددة، لا يتكرر النص الثابت في المحادثة نفسها قبل مرور 12 ساعة.')) ?></p>
                </div>
                <div data-for-mode="dm_mode:ai" class="hidden space-y-2">
                  <label class="label !mb-0" for="au-dins"><?= e(t('تعليمات للرسالة (اختياري)')) ?></label>
                  <textarea id="au-dins" name="dm_instructions" rows="2" maxlength="500" class="input" dir="auto" placeholder="<?= e(t('مثال: أرسل السعر وتفاصيل الطلب، واطلب رقم الهاتف')) ?>"><?= e($dIns) ?></textarea>
                  <p class="text-xs text-ink-500"><?= e(t('تُكتب من ملف شركتك، وعلى الجديد فقط (من وقت التشغيل). ما يحتاج إنسانًا لا يُرَدّ عليه، ويصل تنبيه إلى المديرين.')) ?></p>
                </div>
                <?php if (!$isDm): ?><p class="text-xs text-ink-500" data-cmonly><?= e(t('متاحة على إنستجرام وفيسبوك فقط.')) ?></p><?php endif; ?>
              </section>
              <?php if ($local): $sugOn = !$current || !empty($a['sug']); $hOn = ($a['hf'] ?? '') !== ''; $hd = (array)($a['hd'] ?? []);
                $hSel = function (string $n, string $v, string $l) { $h = '<label class="text-xs text-ink-600">' . e($l) . '<select name="' . $n . '" class="input !w-auto">'; for ($i = 0; $i < 24; $i++) $h .= '<option value="' . $i . '"' . ((int)$v === $i ? ' selected' : '') . '>' . (($i % 12) ?: 12) . ' ' . e($i < 12 ? t('ص') : t('م')) . '</option>'; return $h . '</select></label>'; }; ?>
              <!-- الإرسال وحدوده -->
              <section class="space-y-3">
                <h3 class="text-sm font-semibold text-ink-900"><?= e(t('الإرسال')) ?></h3>
                <div class="grid sm:grid-cols-2 gap-2" role="radiogroup" aria-label="<?= e(t('الإرسال')) ?>">
                  <label class="au-kc"><input type="radio" name="send_mode" value="suggest" class="sr-only"<?= $sugOn ? ' checked' : '' ?>><b><?= e(t('اقترح ولا ترسل')) ?></b><small><?= e(t('يُجهَّز الرد وينتظر موافقتك في أعلى هذه الصفحة.')) ?></small></label>
                  <label class="au-kc"><input type="radio" name="send_mode" value="send" class="sr-only"<?= $sugOn ? '' : ' checked' ?>><b><?= e(t('أرسل مباشرة')) ?></b><small><?= e(t('يصل الرد إلى العميل من دون مراجعة.')) ?></small></label>
                </div>
                <div id="au-lim" class="space-y-3">
                  <label class="flex items-center gap-2 text-sm text-ink-700"><input type="checkbox" name="hours_on" value="1"<?= $hOn ? ' checked' : '' ?>><?= e(t('أرسل في ساعات العمل فقط')) ?></label>
                  <div id="au-hrs" class="space-y-2"><div class="flex flex-wrap gap-3"><?= $hSel('hf', $hOn ? (string)$a['hf'] : '9', t('من')) . $hSel('ht', $hOn ? (string)$a['ht'] : '18', t('إلى')) ?></div>
                    <div class="flex flex-wrap gap-1.5"><?php foreach ([t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')] as $di => $dn): ?><label class="au-day"><input type="checkbox" name="hd[]" value="<?= $di ?>"<?= !$hd || in_array($di, $hd, true) ? ' checked' : '' ?>><?= e($dn) ?></label><?php endforeach; ?></div>
                    <p class="text-xs text-ink-500" <?= $sw(t('بتوقيت الشركة. ما يصل خارجها يُرَدّ عليه عند بدء الدوام، ما لم يمر عليه أكثر من 3 أيام.'), t('بتوقيت الشركة. ما يصل خارجها يُرَدّ عليه عند بدء الدوام، ما لم يمر عليه أكثر من 24 ساعة.')) ?></p><p class="text-xs text-ink-500"><?= e(t('توقيت الشركة: %s', '')) ?><bdi><?= e(site_timezone()) ?></bdi> · <a class="link" href="<?= e(url('settings')) ?>"><?= e(t('تغيير التوقيت')) ?></a></p></div>
                  <label class="flex flex-wrap items-center gap-2 text-sm text-ink-700"><?= e(t('أقصى عدد ردود في اليوم')) ?><input type="number" name="cap" min="0" max="1000" class="input !mt-0 !w-32" value="<?= !empty($a['cap']) ? (int)$a['cap'] : '' ?>" placeholder="<?= e(t('بلا حد')) ?>"></label>
                </div>
                <p class="text-xs text-ink-500"><?= e(t('بعد 3 أخطاء متتالية يتوقف الرد من نفسه ويصل تنبيه إلى المديرين.')) ?></p>
              </section>
              <?php endif; ?>
            </div>
            <div class="px-4 py-3 border-t border-ink-200 flex flex-wrap items-center gap-3 shrink-0 bg-white">
              <?php if ($current): ?><button type="submit" form="au-del" class="btn-danger-ghost !py-1 !px-2.5 !text-xs"><?= e(t('حذف')) ?></button><?php endif; ?>
              <span id="au-dirty" class="hidden text-xs text-amber-700" role="status"><?= e(t('تعديلات غير محفوظة')) ?></span>
              <span id="au-err" class="text-xs text-red-600" role="alert"></span>
              <button class="btn-primary ms-auto"><?= e($current ? t('حفظ') : t('إنشاء')) ?></button>
            </div>
          </form>
          <?php if ($current): ?><form method="post" id="au-del" class="hidden" data-fx-reload data-confirm="<?= e(t('حذف «%s»؟ لا يمكن التراجع عن الحذف.', (string)($a['name'] ?? ''))) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($a['id'] ?? '') ?>"></form><?php endif; ?>
        <?php endif; ?>
      </div>

      <!-- التجربة والمعاينة والأرقام -->
      <aside class="card au-side <?= $auto ? 'hidden lg:flex' : 'flex' ?> flex-col min-h-0 overflow-y-auto" aria-label="<?= e($editing ? t('التجربة والمعاينة') : t('طريقة العمل')) ?>">
        <?php if ($editing): ?>
          <div class="p-4 border-b border-ink-100" data-mpv>
            <label class="text-sm font-semibold text-ink-900" for="au-try" <?= $sw(t('جرّب تعليقًا'), t('جرّب رسالة')) ?></label>
            <input id="au-try" class="input mt-2 text-sm" dir="auto">
            <div id="au-res" class="hidden" role="status"></div>
            <?php if ($local): ?><button type="button" class="btn-ghost mt-3 w-full" id="au-real"><span <?= $sw(t('جرّبه على آخر 10 تعليقات'), t('جرّبه على آخر 10 رسائل')) ?></span></button><p class="text-xs text-ink-500 mt-1"><?= e(t('قراءة فقط، ولا يُرسل شيء.')) ?></p><div id="au-rl" class="mt-2 space-y-2" aria-live="polite"></div><?php endif; ?>
          </div>
          <div class="p-4 border-b border-ink-100 space-y-3" data-mpv>
            <h3 class="text-sm font-semibold text-ink-900"><?= e(t('المعاينة')) ?></h3>
            <div class="rounded-2xl bg-ink-50 border border-ink-200 p-3 space-y-2.5 text-sm">
              <div class="flex gap-2"><span class="w-7 h-7 rounded-full bg-ink-200 shrink-0" aria-hidden="true"></span><div class="rounded-2xl rounded-ss-md bg-white border border-ink-200 px-3 py-1.5"><b class="block text-xs text-ink-900"><?= e(t('عميل')) ?></b><span id="pv-c" class="text-ink-700" dir="auto"></span></div></div>
              <div id="pv-rw" class="flex gap-2 ms-9"><span class="w-6 h-6 rounded-full bg-brand-600 shrink-0" aria-hidden="true"></span><div class="rounded-2xl rounded-ss-md bg-brand-50 border border-brand-200 px-3 py-1.5"><b class="block text-xs text-ink-900"><?= e(ws('name')) ?></b><span id="pv-r" class="text-ink-700 whitespace-pre-wrap" dir="auto"></span></div></div>
            </div>
            <div id="pv-dw" class="rounded-2xl bg-ink-50 border border-ink-200 p-3">
              <p class="text-xs text-ink-500 mb-2"><?= e(t('في الرسائل الخاصة')) ?></p>
              <div class="flex justify-start"><div class="max-w-[90%] rounded-2xl rounded-ss-md bg-brand-600 text-[#fff] px-3 py-2 text-sm whitespace-pre-wrap break-words" id="pv-d" dir="auto"></div></div>
            </div>
            <p id="pv-none" class="hidden text-xs text-ink-500"><?= e(t('هذا النص لا يشغّل الرد، فلن يُرسل شيء.')) ?></p>
          </div>
        <?php endif; ?>
        <?php if ($current): $s = (array)($current['stats'] ?? []); $ok = (int)($s['dmsSent'] ?? 0); $fl = (int)($s['dmsFailed'] ?? 0); $people = (int)($s['uniqueContacts'] ?? 0); $bad = count(array_filter($logs, function ($l) { return acr_status_label($l['st'])[1] === 'bad'; })); ?>
          <div class="p-4 border-b border-ink-100">
            <h3 class="text-sm font-semibold text-ink-900"><?= e(t('الإحصائيات')) ?></h3>
            <dl class="grid grid-cols-2 gap-2 mt-3">
              <?php foreach ([[(int)($s['triggered'] ?? 0), t('مرات التشغيل'), 'text-ink-900'], [$ok, t('رسائل خاصة أُرسلت'), 'text-ink-900'], [$fl, t('رسائل خاصة فشلت'), $fl ? 'text-red-600' : 'text-ink-900'], [$people, t('أشخاص'), 'text-ink-900']] as [$v, $l, $c]): ?>
                <div class="ui-kpi au-dl"><dt><span><?= e($l) ?></span></dt><dd class="text-xl font-bold tabular-nums <?= $c ?>"><?= number_format($v) ?></dd></div>
              <?php endforeach; ?>
            </dl>
            <?php if ($ok + $fl): $rate = (int)round(100 * $ok / ($ok + $fl)); ?><p class="flex justify-between text-xs text-ink-500 mt-3"><span><?= e(t('نسبة وصول الرسائل الخاصة')) ?></span><b class="text-ink-900"><?= $rate ?>%</b></p><div class="h-1.5 rounded-full bg-ink-100 mt-1 overflow-hidden" aria-hidden="true"><div class="h-full rounded-full bg-lime-500" style="width:<?= $rate ?>%"></div></div><?php endif; ?>
          </div>
          <div class="p-4">
            <div class="flex items-center gap-2"><h3 class="text-sm font-semibold text-ink-900 flex-1"><?= e(t('آخر التشغيلات')) ?></h3><?php if ($bad): ?><button type="button" id="au-onlyfail" aria-pressed="false" class="au-tag bg-red-50 text-red-700"><?= e(t('الفاشلة فقط (%s)', $bad)) ?></button><?php endif; ?></div>
            <?php if (!$logs): ?><p class="text-xs text-ink-500 mt-2"><?= e(t('لم يعمل هذا الرد بعد.')) ?></p><?php endif; ?><?php if (!empty($current['local'])): ?><p class="text-xs text-ink-600 mt-2"><?= e(acr_seen_text(acr_seen((int)ws('id'))[$current['id']] ?? [], ($current['trigger'] ?? '') === 'dm')) ?></p><?php endif; ?>
            <ul class="mt-2 space-y-2"><?php foreach (array_slice($logs, 0, 30) as $l) echo au_log_html($l); ?></ul>
          </div>
        <?php elseif (!$editing): ?>
          <div class="p-5 text-sm text-ink-600 space-y-2">
            <h3 class="font-semibold text-ink-900"><?= e(t('طريقة العمل')) ?></h3>
            <p><?= e(t('تختار الحساب والكلمات والرد. وعندما يكتب عميل إحدى الكلمات، يصله الرد خلال دقائق.')) ?></p>
            <p><?= e(t('كل تعليق يُرَدّ عليه مرة واحدة. وفي الرسائل الخاصة لا يتجاوز الرد التلقائي 10 ردود للمحادثة في الساعة.')) ?></p>
            <p><?= e(t('لا يشمل الرد ما كُتب قبل تشغيله.')) ?></p>
          </div>
        <?php endif; ?>
      </aside>
    </div>
    <script<?= csp_nz() ?>>window.AUX = <?= au_json(['mpv' => t('التجربة والمعاينة'), 'go' => t('تشغيل مع ذلك'), 'pAll' => t('كل المنشورات'), 'pWait' => t('يجري تحميل المنشورات...'), 'pNone' => t('لا منشورات عليها تعليقات على هذا الحساب.'), 'pOne' => t('اختر حسابًا واحدًا لتظهر منشوراته.'), 'pNoTx' => t('منشور بلا نص'), 'pN' => t('التعليقات: %s'), 'capMax' => t('الحد الأقصى للردود في اليوم 1000. اكتب رقمًا أقل، أو اترك الخانة فارغة بلا حد.'), 'plat' => $plat, 'dm' => array_values(array_filter(ip_automation_platforms(), 'ip_automation_dm_platform')), 'isDm' => $isDm, 'id' => $current ? $editId : '', 'newUrl' => $newUrl, 'st' => ['active' => wf_status_badge('active'), 'paused' => wf_status_badge('paused'), 'draft' => wf_status_badge('draft')],
      'on' => t('يعمل'), 'off' => t('متوقف'), 'match' => t('سيعمل: تطابق مع «%s»'), 'nomatch' => t('لن يعمل: لا توجد كلمة مطابقة'), 'anyC' => t('سيعمل: أي تعليق يشغّله'), 'anyD' => t('سيعمل: أي رسالة تشغّله'), 'sampleC' => t('كم السعر؟'), 'emptyR' => t('(من دون رد عام)'), 'emptyD' => t('(من دون رسالة خاصة)'),
      'kwN' => t('عدد الكلمات: %s. أي تعليق يحتوي إحداها يشغّل الرد.'), 'kwNd' => t('عدد الكلمات: %s. أي رسالة تحتوي إحداها تشغّل الرد.'), 'kwAny' => t('إذا تركتها فارغة، فسيعمل الرد على كل تعليق جديد.'), 'kwAnyD' => t('إذا تركتها فارغة، فسيعمل الرد على كل رسالة جديدة.'), 'kwMax' => t('الحد الأقصى 30 كلمة، و60 حرفًا للكلمة.'), 'rm' => t('حذف الكلمة %s'),
      'sugg' => lang() === 'en' ? ['price', 'how much', 'details', 'available', 'order', 'offer', 'info'] : ['سعر', 'كم السعر', 'تفاصيل', 'متاح', 'طلب', 'عرض', 'توصيل'], 'suggD' => lang() === 'en' ? ['price', 'order', 'hello', 'support', 'details', 'available'] : ['سعر', 'طلب', 'مرحبا', 'استفسار', 'تفاصيل', 'متاح'],
      'aiPv' => t('رد يكتبه الذكاء الاصطناعي من ملف شركتك'), 'phR' => t('أرسلنا إليك التفاصيل في رسالة خاصة'), 'phNoDm' => t('شكرًا لتعليقك! التفاصيل: ...'), 'tryPhC' => t('اكتب تعليقًا كما سيكتبه العميل'), 'tryPhD' => t('اكتب رسالة كما سيكتبها العميل'), 'optional' => t('(اختياري)'), 'required' => t('(مطلوب)'),
      'needName' => t('اكتب اسمًا للرد التلقائي.'), 'needDm' => t('اكتب نص الرسالة الخاصة.'), 'needReply' => t('هذه المنصة تدعم الرد العام فقط، فاكتب الرد العام.'), 'needAny' => t('اكتب ردًا عامًا أو رسالة خاصة على الأقل.'), 'needAcc' => t('اختر حسابًا واحدًا على الأقل.'), 'onePost' => t('المنشور المحدد يخص حسابًا واحدًا. اختر حسابًا واحدًا أو اترك خانة المنشور فارغة.'),
      'leave' => t('لديك تعديلات غير محفوظة. هل تريد المغادرة من دون حفظ؟'), 'err' => t('تعذّر الاتصال. أعد المحاولة.'), 'toggled_on' => t('تم تشغيل الرد التلقائي.'), 'toggled_off' => t('تم إيقاف الرد التلقائي.'), 'keysTitle' => t('اختصارات لوحة المفاتيح'), 'close' => t('إغلاق'), 'keys' => au_keys()]) ?>;</script>
    <script src="assets/automation-common.js?v=<?= asset_v('assets/automation-common.js') ?>"></script>
    <script<?= csp_nz() ?>>window.AUS = <?= au_json(['part' => t('تأخرت المنصة، فهذا ما وصل خلال 10 ثوانٍ. أعد المحاولة لقراءة الباقي.'), 'csrf' => csrf_token(), 'id' => $current ? $editId : '', 'hit' => t('سيرد'), 'no' => t('لن يرد'), 'none' => t('لا توجد تعليقات أو رسائل حديثة على هذا الحساب.'), 'sum' => t('سيرد على %a من %b'), 'wait' => t('جارٍ القراءة...'), 'err' => t('تعذّر الاتصال. أعد المحاولة.'), 'sent' => t('أُرسل الرد.'), 'cust' => t('عميل')]) ?>;</script>
    <script src="assets/automations-real.js?v=<?= asset_v('assets/automations-real.js') ?>"></script>
    <script src="assets/automations.js?v=<?= asset_v('assets/automations.js') ?>"></script>
    <?php
}, ['full' => true]);
