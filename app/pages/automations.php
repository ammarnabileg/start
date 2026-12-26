<?php
$err = null;
$z = zernio_or_null($err);
$editId = (string)($_GET['id'] ?? '');
$isNew = !empty($_GET['new']);

/** Build the shared part of the automation body from POST; returns [body, error]. */
function ca_form_body(string $platform, bool $isCreate): array
{
    $name = trim((string)($_POST['name'] ?? ''));
    $keywords = ip_split_keywords((string)($_POST['keywords'] ?? ''));
    $match = (string)($_POST['match_mode'] ?? 'contains');
    if (!in_array($match, ['exact', 'contains', 'word'], true)) $match = 'contains';
    $dm = trim((string)($_POST['dm_message'] ?? ''));
    $reply = trim((string)($_POST['comment_reply'] ?? ''));
    if ($name === '') return [null, t('اكتب اسمًا للرد التلقائي.')];
    $canDm = ip_automation_dm_platform($platform);
    if ($canDm && $dm === '') return [null, t('اكتب الرسالة الخاصة اللي هتتبعت.')];
    if (!$canDm && $reply === '') return [null, t('المنصة دي بتدعم الرد العام بس، فاكتب الرد العام.')];
    $body = ['name' => mb_substr($name, 0, 100), 'keywords' => $keywords, 'matchMode' => $match];
    if ($canDm) $body['dmMessage'] = $dm;
    if ($reply !== '' || !$isCreate) $body['commentReply'] = $reply;
    $body['isActive'] = !empty($_POST['is_active']);
    return [$body, null];
}

// ردود بالذكاء الاصطناعي: القاعدة بتتخزن عندنا والمنصة بتشغلها (app/modules/ai_cmrules.php)
$acrId = (string)($_POST['id'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && function_exists('acr_put') && (isset($_POST['targets']) || ($_POST['reply_mode'] ?? '') === 'ai' || ($_POST['dm_mode'] ?? '') === 'ai' || ($_POST['trigger'] ?? '') === 'dm' || acr_is_id($acrId))) {
    $wid0 = (int)ws('id'); $act = (string)($_POST['action'] ?? '');
    $J = function ($d) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
    $setOn = function (array $r, bool $on) { if ($on && empty($r['on'])) $r['since'] = time(); $r['on'] = $on ? 1 : 0; return $r; }; // التشغيل من جديد = الجديد من دلوقتي بس
    if ($act === 'toggle_json' || $act === 'toggle') {
        $r = acr_get($wid0, $acrId); $on = $act === 'toggle_json' ? (($_POST['on'] ?? '') === '1') : !empty($_POST['on']);
        if ($r) { acr_put($wid0, $setOn($r, $on)); log_activity('automation.' . ($on ? 'enable' : 'disable'), $acrId); }
        if ($act === 'toggle_json') $J(['ok' => (bool)$r, 'on' => $on]);
        flash('success', $on ? t('تم تشغيل الرد التلقائي.') : t('تم إيقاف الرد التلقائي.')); redirect(url('automations'));
    }
    if ($act === 'delete') {
        if (!can('automations.manage')) flash('error', t('الحذف لصاحب الشركة بس.'));
        else { acr_delete($wid0, $acrId); log_activity('automation.delete', $acrId); flash('success', t('تم حذف الرد التلقائي.')); }
        redirect(url('automations'));
    }
    if ($act === 'create' && isset($_POST['targets'])) {
        // إنشاء موحّد: نفس الإعدادات للتعليقات والرسائل، وتُنشأ قاعدة لكل نوع مربوطتين ببعض
        $back = url('automations', ['new' => 1]);
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100);
        if ($name === '') { flash('error', t('اكتب اسمًا للرد التلقائي.')); redirect($back); }
        $tg = array_values(array_intersect(['comment', 'dm'], (array)$_POST['targets']));
        $tg = $tg ? [$tg[0]] : []; // نوع واحد فقط لكل رد تلقائي
        if (!$tg) { flash('error', t('اختر التعليقات أو الرسائل.')); redirect($back); }
        $want = array_values(array_unique(array_map('strval', (array)($_POST['account_ids'] ?? ($_POST['account_id'] ?? [])))));
        $accs = [];
        if ($z) foreach (ip_accounts($z, array_values(array_unique(array_merge(ip_automation_platforms(), acr_dm_platforms())))) as $x) if (in_array($x['_id'], $want, true)) {
            $okp = $tg[0] === 'comment' ? in_array((string)$x['platform'], ip_automation_platforms(), true) : in_array((string)$x['platform'], acr_dm_platforms(), true);
            if ($okp) $accs[] = $x;
        }
        if (!$accs) { flash('error', t('اختر حسابًا واحدًا على الأقل يدعم ما اخترته.')); redirect($back); }
        $mode = (($_POST['reply_mode'] ?? '') === 'ai') ? 'ai' : 'fixed';
        $dmode = (($_POST['dm_mode'] ?? '') === 'ai') ? 'ai' : 'fixed';
        $dmText = mb_substr(trim((string)($_POST['dm_message'] ?? '')), 0, 1000); $dIns = mb_substr(trim((string)($_POST['dm_instructions'] ?? '')), 0, 500);
        $cReply = mb_substr(trim((string)($_POST['comment_reply'] ?? '')), 0, 1000);
        if (in_array('dm', $tg, true) && $dmode === 'fixed' && $dmText === '') { flash('error', t('اكتب نص الرسالة الخاصة.')); redirect($back); }
        if ((($mode === 'ai' && in_array('comment', $tg, true)) || $dmode === 'ai') && (!function_exists('ai_connection') || !ai_connection())) { flash('error', t('اربط الذكاء الاصطناعي من صفحة التكاملات أولًا.')); redirect($back); }
        $match = (string)($_POST['match_mode'] ?? 'contains'); if (!in_array($match, ['exact', 'contains', 'word'], true)) $match = 'contains';
        $kw = ip_split_keywords((string)($_POST['keywords'] ?? '')); $on = !empty($_POST['is_active']);
        $firstId = '';
        foreach ($accs as $acc) { $accId = (string)$acc['_id']; $pl = (string)$acc['platform'];
        $base = ['acc' => $accId, 'plat' => $pl, 'acc_name' => (string)($acc['displayName'] ?? $acc['username'] ?? ''), 'name' => $name, 'kw' => $kw, 'match' => $match, 'n' => 0, 'log' => [], 'created' => time()];
        $ids = []; foreach ($tg as $k) $ids[$k] = 'ai_' . bin2hex(random_bytes(5));
        foreach ($tg as $k) {
            $r = $base + ['id' => $ids[$k], 'trig' => $k];
            if ($k === 'comment') { $r += ['post' => trim((string)($_POST['platform_post_id'] ?? '')), 'mode' => $mode, 'ins' => mb_substr(trim((string)($_POST['ai_instructions'] ?? '')), 0, 500), 'reply' => $cReply, 'dmode' => ip_automation_dm_platform($pl) ? $dmode : 'none', 'dtext' => $dmText, 'dins' => $dIns]; }
            else { $r += ['post' => '', 'mode' => $dmode, 'text' => $dmText, 'ins' => $dIns]; }
            acr_put($wid0, $setOn($r, $on));
        }
        if ($firstId === '') $firstId = $ids[$tg[0]];
        }
        log_activity('automation.create', $name);
        flash('success', count($accs) > 1 ? t('تم إنشاء الرد التلقائي على %s حسابات.', count($accs)) : t('تم إنشاء الرد التلقائي.'));
        redirect(url('automations', ['id' => $firstId]));
    }
    if ($act === 'create' || $act === 'update') {
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 100);
        $back = $act === 'create' ? url('automations', ['new' => 1]) : url('automations', ['id' => $acrId]);
        if ($name === '') { flash('error', t('اكتب اسمًا للرد التلقائي.')); redirect($back); }
        $rule0 = $act === 'update' ? (acr_get($wid0, $acrId) ?? []) : [];
        $isDm = $act === 'create' ? (($_POST['trigger'] ?? '') === 'dm') : (($rule0['trig'] ?? '') === 'dm');
        $mode = $act === 'create' ? ((($_POST['reply_mode'] ?? '') === 'ai') ? 'ai' : 'fixed') : (string)($rule0['mode'] ?? 'ai');
        $dmText = mb_substr(trim((string)($_POST['dm_message'] ?? '')), 0, 1000);
        if ($isDm && $mode === 'fixed' && $dmText === '') { flash('error', t('اكتب الرد اللي هيتبعت في المحادثة.')); redirect($back); }
        $dmode = $act === 'create' ? ((($_POST['dm_mode'] ?? '') === 'ai') ? 'ai' : 'fixed') : (string)($rule0['dmode'] ?? 'none');
        if (($mode === 'ai' || (!$isDm && $dmode === 'ai')) && (!function_exists('ai_connection') || !ai_connection())) { flash('error', t('اربط الذكاء الاصطناعي من صفحة التكاملات أولًا.')); redirect($back); }
        $match = (string)($_POST['match_mode'] ?? 'contains'); if (!in_array($match, ['exact', 'contains', 'word'], true)) $match = 'contains';
        $rule = $act === 'update' ? (acr_get($wid0, $acrId) ?? []) : [];
        if ($act === 'create') {
            $accId = (string)($_POST['account_id'] ?? ''); $acc = null;
            if ($z) foreach (ip_accounts($z, $isDm ? acr_dm_platforms() : ip_automation_platforms()) as $x) if ($x['_id'] === $accId) $acc = $x;
            if (!$acc) { flash('error', t('اختار الحساب.')); redirect($back); }
            $rule = ['id' => 'ai_' . bin2hex(random_bytes(5)), 'acc' => $accId, 'plat' => (string)$acc['platform'], 'acc_name' => (string)($acc['displayName'] ?? $acc['username'] ?? ''),
                'post' => $isDm ? '' : trim((string)($_POST['platform_post_id'] ?? '')), 'trig' => $isDm ? 'dm' : 'comment', 'mode' => $mode, 'n' => 0, 'log' => [], 'created' => time()];
        }
        if (!$rule) { flash('error', t('الرد التلقائي ده مش موجود.')); redirect(url('automations')); }
        $rule['name'] = $name; $rule['kw'] = ip_split_keywords((string)($_POST['keywords'] ?? '')); $rule['match'] = $match;
        if (isset($_POST['ai_instructions'])) $rule['ins'] = mb_substr(trim((string)$_POST['ai_instructions']), 0, 500);
        if ($isDm) $rule['text'] = $dmText;
        else { $rule['reply'] = mb_substr(trim((string)($_POST['comment_reply'] ?? '')), 0, 1000); $rule['dmode'] = $dmode; $rule['dtext'] = $dmText; $rule['dins'] = mb_substr(trim((string)($_POST['dm_instructions'] ?? '')), 0, 500); }
        $rule = $setOn($rule, !empty($_POST['is_active']));
        acr_put($wid0, $rule);
        if ($act === 'update' && !empty($rule['pair']) && ($sib = acr_get($wid0, (string)$rule['pair']))) { // القاعدة المرتبطة تأخذ الإعدادات المشتركة
            $sib['name'] = $rule['name']; $sib['kw'] = $rule['kw']; $sib['match'] = $rule['match'];
            if ($isDm) { $sib['dtext'] = $rule['text'] ?? ''; if (isset($rule['ins'])) $sib['dins'] = $rule['ins']; if (($sib['dmode'] ?? 'none') !== 'none') $sib['dmode'] = $rule['mode'] ?? 'fixed'; }
            else { if (($rule['dmode'] ?? 'none') !== 'none') { $sib['mode'] = $rule['dmode']; $sib['text'] = $rule['dtext'] ?? ''; $sib['ins'] = $rule['dins'] ?? ''; } }
            acr_put($wid0, $setOn($sib, !empty($rule['on'])));
        }
        log_activity('automation.' . $act, $rule['name']);
        flash('success', $act === 'create' ? ($isDm ? t('تم إنشاء الرد التلقائي على الرسائل الخاصة. سيرد على الرسائل الجديدة فقط من الآن.') : t('تم إنشاء الرد التلقائي بالذكاء الاصطناعي. هيرد على التعليقات الجديدة بس من دلوقتي.')) : t('تم حفظ التعديلات.'));
        redirect(url('automations', ['id' => $rule['id']]));
    }
}

// تشغيل/إيقاف من القائمة من غير تحميل الصفحة
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_json') {
    header('Content-Type: application/json; charset=utf-8');
    if (!$z) { http_response_code(422); exit(json_encode(['error' => t('اربط حساب النشر من صفحة التكاملات أولًا.')], JSON_UNESCAPED_UNICODE)); }
    $id = (string)($_POST['id'] ?? ''); $on = ($_POST['on'] ?? '') === '1';
    try {
        ip_update_automation($z, $id, ['isActive' => $on]);
        log_activity('automation.' . ($on ? 'enable' : 'disable'), $id);
        exit(json_encode(['ok' => true, 'on' => $on]));
    } catch (ZernioException $ex) { http_response_code(502); exit(json_encode(['error' => $ex->getMessage()], JSON_UNESCAPED_UNICODE)); }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z) {
    $action = (string)($_POST['action'] ?? '');
    $id = (string)($_POST['id'] ?? '');
    $back = url('automations');
    try {
        if ($action === 'create') {
            $accountId = (string)($_POST['account_id'] ?? '');
            $account = null;
            foreach (ip_accounts($z, ip_automation_platforms()) as $a) {
                if ($a['_id'] === $accountId) $account = $a;
            }
            if (!$account) {
                flash('error', t('اختار الحساب.'));
                redirect(url('automations', ['new' => 1]));
            }
            [$body, $error] = ca_form_body($account['platform'], true);
            if ($error) {
                flash('error', $error);
                redirect(url('automations', ['new' => 1]));
            }
            $pp = trim((string)($_POST['platform_post_id'] ?? ''));
            $profileId = is_string($account['profileId'] ?? null) ? $account['profileId'] : (string)($account['profileId']['_id'] ?? '');
            $body = ['profileId' => $profileId !== '' ? $profileId : current_profile_id($z), 'accountId' => $accountId, 'trigger' => 'comment'] + $body;
            if ($pp !== '') $body['platformPostId'] = $pp;
            ip_create_automation($z, $body);
            log_activity('automation.create', $body['name']);
            flash('success', t('تم إنشاء الرد التلقائي.'));
        } elseif ($action === 'update' && $id !== '') {
            $platform = (string)($_POST['platform'] ?? '');
            [$body, $error] = ca_form_body($platform, false);
            if ($error) {
                flash('error', $error);
                redirect(url('automations', ['id' => $id]));
            }
            ip_update_automation($z, $id, $body);
            log_activity('automation.update', $id);
            flash('success', t('تم حفظ التعديلات.'));
        } elseif ($action === 'toggle' && $id !== '') {
            $on = !empty($_POST['on']);
            ip_update_automation($z, $id, ['isActive' => $on]);
            log_activity('automation.' . ($on ? 'enable' : 'disable'), $id);
            flash('success', $on ? t('تم تشغيل الرد التلقائي.') : t('تم إيقاف الرد التلقائي.'));
        } elseif ($action === 'delete' && $id !== '') {
            if (!can('automations.manage')) {
                flash('error', t('الحذف لصاحب الشركة بس.'));
            } else {
                ip_delete_automation($z, $id);
                log_activity('automation.delete', $id);
                flash('success', t('تم حذف الرد التلقائي.'));
            }
        }
    } catch (ZernioException $ex) {
        flash('error', $ex->getMessage());
        if ($action === 'create') $back = url('automations', ['new' => 1]);
        if ($action === 'update') $back = url('automations', ['id' => $id]);
    }
    redirect($back);
}

$list = [];
$wfs = [];
$accounts = [];
$current = null;
$logs = [];
$apiError = null;
// بيئة الاختبار فقط: بيانات تجريبية من ملف (المتغير ده مش موجود على أي سيرفر حقيقي)
$fixture = getenv('AUTOMATIONS_FIXTURE');
if ($z) {
    try {
        if ($fixture && is_file($fixture)) {
            $fx = json_decode((string)file_get_contents($fixture), true) ?: [];
            $list = $fx['automations'] ?? [];
            foreach ($list as $it) if (($it['id'] ?? '') === $editId) { $current = $it; $logs = $it['recentLogs'] ?? []; }
            $accounts = $fx['accounts'] ?? []; $wfs = $fx['workflows'] ?? [];
        } else {
            $list = ip_automations($z);
            try { $wfs = ip_workflows($z, null); } catch (ZernioException $ex) { $wfs = []; } // الردود على الرسائل الخاصة: نفس القائمة
            if ($editId !== '' && !(function_exists('acr_is_id') && acr_is_id($editId))) { // ردود الذكاء الاصطناعي محفوظة عندنا مش في Zernio
                $r = ip_automation($z, $editId);
                $current = $r['automation'] ?? null;
                $logs = $r['logs'] ?? $r['recentLogs'] ?? $current['recentLogs'] ?? [];
            }
            if ($isNew) $accounts = ip_accounts($z, function_exists('acr_dm_platforms') ? array_values(array_unique(array_merge(ip_automation_platforms(), acr_dm_platforms()))) : ip_automation_platforms());
        }
    } catch (ZernioException $ex) {
        $apiError = $ex->getMessage();
    }
}

if (function_exists('acr_all') && $z) {
    foreach (acr_all((int)ws('id')) as $r0) { $it0 = acr_as_item($r0); $list[] = $it0; if ($editId !== '' && $editId === $r0['id']) { $current = $it0; $logs = array_map(function ($l) { return ['status' => (string)($l['st'] ?? ''), 'commenterName' => (string)($l['who'] ?? ''), 'commentText' => trim((string)($l['in'] ?? '') . (($l['out'] ?? '') !== '' ? ' → ' . $l['out'] : '')), 'createdAt' => !empty($l['at']) ? gmdate('c', (int)$l['at']) : null]; }, $it0['recentLogs']); } }
}
render(t('الردود التلقائية'), 'automations', function () use ($z, $list, $wfs, $accounts, $current, $logs, $editId, $isNew, $apiError) {
    if (!$z) { no_api_box(); return; }
    if ($apiError) { error_box($apiError); }
    $modesDm = ['contains' => t('أي رسالة تحتوي الكلمة، ولو كانت جزءًا من كلمة أطول.'), 'word' => t('يجب أن تكون الكلمة مستقلة، لا جزءًا من كلمة أخرى.'), 'exact' => t('يجب أن تتكوّن الرسالة من هذه الكلمة فقط.')];
    $modes = ['contains' => [t('يحتوي على الكلمة'), t('أي تعليق فيه الكلمة، حتى لو جزء من كلمة أطول.')], 'word' => [t('كلمة مستقلة'), t('الكلمة لازم تكون لوحدها، مش جزء من كلمة تانية.')], 'exact' => [t('مطابق تمامًا'), t('التعليق كله لازم يكون الكلمة دي بس.')]];
    $editing = $isNew || $current;
    $a = $current ?? [];
    $trig = $current ? ((($a['trigger'] ?? '') === 'dm') ? 'dm' : 'comment') : 'comment'; // الإنشاء موحّد للتعليقات والرسائل
    $plat = (string)($a['platform'] ?? '');
    $on = 0; foreach ($list as $it) if (!empty($it['isActive'])) $on++; foreach ($wfs as $w) if (($w['status'] ?? '') === 'active') $on++; $total = count($list) + count($wfs);
    ?>
    <div class="flex flex-wrap items-center gap-2 mb-4">
      <div class="relative flex-1 min-w-[14rem] max-w-md">
        <svg class="w-4 h-4 absolute top-1/2 -translate-y-1/2 start-3 text-ink-400" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5"/></svg>
        <input type="search" id="au-q" class="input !mt-0 !h-10 !py-0 ps-9 text-sm" placeholder="<?= e(t('ابحث بالاسم أو الكلمة...')) ?> (/)" dir="auto">
      </div>
      <div class="tb p-0.5 gap-0.5" id="au-f">
        <button type="button" data-f="all" class="on h-9 px-3 rounded-lg text-xs"><?= e(t('الكل')) ?> <span class="tabular-nums text-ink-400"><?= $total ?></span></button>
        <button type="button" data-f="on" class="h-9 px-3 rounded-lg text-xs"><?= e(t('شغالة')) ?> <span class="tabular-nums text-ink-400" id="au-non"><?= $on ?></span></button>
        <button type="button" data-f="off" class="h-9 px-3 rounded-lg text-xs"><?= e(t('متوقفة')) ?> <span class="tabular-nums text-ink-400" id="au-noff"><?= $total - $on ?></span></button>
      </div>
      <div class="tb p-0.5 gap-0.5" id="au-k">
        <button type="button" data-k="all" class="on h-9 px-3 rounded-lg text-xs bg-white shadow-sm text-ink-900 font-medium"><?= e(t('كل الأنواع')) ?></button>
        <button type="button" data-k="cmt" class="h-9 px-3 rounded-lg text-xs"><?= e(t('على التعليقات')) ?> <span class="tabular-nums text-ink-400"><?= count($list) - ($nDmL = count(array_filter($list, function ($x) { return ($x['trigger'] ?? '') === 'dm'; }))) ?></span></button>
        <button type="button" data-k="msg" class="h-9 px-3 rounded-lg text-xs"><?= e(t('على الرسائل الخاصة')) ?> <span class="tabular-nums text-ink-400"><?= count($wfs) + $nDmL ?></span></button>
      </div>
      <button type="button" id="au-help" class="tb w-10 justify-center text-sm font-semibold text-ink-500" title="<?= e(t('اختصارات الكيبورد')) ?> (?)">?</button>
      <a href="<?= e(url('automations', ['new' => 1])) ?>" class="btn-primary ms-auto"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg><?= e(t('رد تلقائي جديد')) ?> <kbd class="hidden sm:inline text-[10px] opacity-70">N</kbd></a>
    </div>

    <div class="grid lg:grid-cols-[22rem_1fr] xl:grid-cols-[20rem_1fr_18rem] gap-4 lg:h-[calc(100vh-13rem)] min-h-[560px]" id="au">
      <!-- القائمة -->
      <div class="card flex flex-col min-h-0 overflow-hidden <?= $editing ? 'hidden lg:flex' : 'flex' ?>">
        <div class="flex items-center gap-2 px-4 h-12 border-b border-ink-200 shrink-0"><b class="text-sm text-ink-900"><?= e(t('الردود التلقائية')) ?></b><span class="text-xs text-ink-400" id="au-vis"></span></div>
        <div class="flex-1 min-h-0 overflow-y-auto" id="au-list">
          <?php if (!$list && !$wfs): ?>
            <div class="p-8 text-center">
              <div class="w-14 h-14 mx-auto mb-3 rounded-2xl bg-gradient-to-br from-brand-600/10 to-cyan-500/10 text-brand-600 flex items-center justify-center"><svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M13 3L4 14h7l-1 7 9-11h-7z"/></svg></div>
              <p class="text-sm font-medium text-ink-900"><?= e(t('لا توجد ردود تلقائية بعد')) ?></p>
              <p class="text-xs text-ink-500 mt-1"><?= e(t('أنشئ أول رد تلقائي: كلمة مثل "بكم" في تعليق = رد تلقائي في الرسائل الخاصة.')) ?></p>
            </div>
          <?php endif; ?>
          <?php foreach ($list as $it): $io = !empty($it['isActive']); $s = $it['stats'] ?? []; $sel = ($it['id'] ?? '') === $editId; $kw = (array)($it['keywords'] ?? []); ?>
            <div class="au-item group relative border-b border-ink-100 transition <?= $sel ? 'bg-brand-50/70' : 'hover:bg-ink-50' ?>" data-id="<?= e($it['id'] ?? '') ?>" data-on="<?= $io ? 1 : 0 ?>" data-kind="<?= ($it['trigger'] ?? '') === 'dm' ? 'msg' : 'cmt' ?>" data-q="<?= e(mb_strtolower(($it['name'] ?? '') . ' ' . implode(' ', $kw))) ?>">
              <?php if ($sel): ?><span class="absolute inset-y-0 start-0 w-1 bg-brand-600 rounded-e"></span><?php endif; ?>
              <a href="<?= e(url('automations', ['id' => $it['id'] ?? ''])) ?>" class="flex gap-3 p-3.5 pe-16">
                <span class="relative shrink-0 w-10 h-10 rounded-xl <?= $io ? 'bg-brand-50 text-brand-600' : 'bg-ink-100 text-ink-400' ?> flex items-center justify-center">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M13 3L4 14h7l-1 7 9-11h-7z"/></svg>
                  <span class="absolute -bottom-1 -end-1"><?= platform_icon((string)($it['platform'] ?? ''), 'w-[16px] h-[16px]', 'badge') ?></span>
                </span>
                <div class="flex-1 min-w-0">
                  <div class="flex items-center gap-2"><?php $isDmIt = ($it['trigger'] ?? '') === 'dm'; ?><span class="au-name text-sm font-medium text-ink-900 truncate"><?= e($it['name'] ?? '') ?></span><span class="au-dot w-1.5 h-1.5 rounded-full shrink-0 <?= $io ? 'bg-lime-500 animate-pulse' : 'bg-ink-300' ?>"></span></div>
                  <div class="flex flex-wrap items-center gap-1 mt-1.5">
                    <span class="au-kind <?= $isDmIt ? 'msg' : 'cmt' ?>"><?= e($isDmIt ? t('رسالة') : t('تعليق')) ?></span><?php if (!empty($it['ai'])): ?><span class="rounded-md bg-brand-50 text-brand-700 px-1.5 py-0.5 text-[10px] font-semibold">✦ <?= e(t('ذكاء اصطناعي')) ?></span><?php endif; ?>
                    <?php foreach (array_slice($kw, 0, 4) as $k): ?><span class="rounded-md bg-ink-100 text-ink-600 px-1.5 py-0.5 text-[10px]"><?= e($k) ?></span><?php endforeach; ?>
                    <?php if (count($kw) > 4): ?><span class="text-[10px] text-ink-400">+<?= count($kw) - 4 ?></span><?php endif; ?>
                    <?php if (!$kw): ?><span class="rounded-md bg-amber-50 text-amber-700 px-1.5 py-0.5 text-[10px]"><?= e(($it['trigger'] ?? '') === 'dm' ? t('بلا كلمات محددة') : t('بلا كلمات محددة')) ?></span><?php endif; ?>
                  </div>
                  <div class="flex items-center gap-3 mt-1.5 text-[11px] text-ink-500 tabular-nums">
                    <span title="<?= e(t('مرات التشغيل')) ?>">⚡ <?= (int)($s['triggered'] ?? 0) ?></span>
                    <span title="<?= e(t('رسائل اتبعتت')) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18v12H3zM3 7l9 7 9-7"/></svg> <?= (int)($s['dmsSent'] ?? 0) ?></span>
                    <?php if ((int)($s['dmsFailed'] ?? 0)): ?><span class="text-red-600" title="<?= e(t('رسائل فشلت')) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4l9 16H3zM12 10v4M12 17.5v.01"/></svg> <?= (int)$s['dmsFailed'] ?></span><?php endif; ?>
                    <span class="truncate"><?= e(($it['trigger'] ?? '') === 'dm' ? t('الرسائل الخاصة') : (!empty($it['platformPostId']) ? t('منشور واحد') : t('كل المنشورات'))) ?></span>
                  </div>
                </div>
              </a>
              <label class="absolute top-4 end-3.5 inline-flex cursor-pointer" title="<?= e($io ? t('إيقاف') : t('تشغيل')) ?>">
                <input type="checkbox" class="au-toggle sr-only peer" <?= $io ? 'checked' : '' ?>>
                <span class="w-9 h-5 rounded-full bg-ink-300 peer-checked:bg-lime-500 transition relative after:absolute after:top-0.5 after:start-0.5 after:w-4 after:h-4 after:rounded-full after:bg-[#fff] after:shadow after:transition peer-checked:after:translate-x-4 rtl:peer-checked:after:-translate-x-4"></span>
              </label>
            </div>
          <?php endforeach; ?>
          <?php foreach ($wfs as $w): $st = (string)($w['status'] ?? ''); $io = $st === 'active'; ?>
            <div class="au-item group relative border-b border-ink-100 transition hover:bg-ink-50" data-id="<?= e($w['id'] ?? '') ?>" data-on="<?= $io ? '1' : '0' ?>" data-kind="msg" data-url="index.php?p=workflows" data-q="<?= e(mb_strtolower(($w['name'] ?? '') . ' ' . t('رسالة'))) ?>">
              <a href="<?= e(url('workflows', ['id' => $w['id'] ?? ''])) ?>" class="flex gap-3 p-3.5 pe-16">
                <span class="relative shrink-0 w-10 h-10 rounded-xl <?= $io ? 'bg-violet-50 text-violet-600' : 'bg-ink-100 text-ink-400' ?> flex items-center justify-center">
                  <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4zM8 9h8M8 12h5"/></svg>
                  <span class="absolute -bottom-1 -end-1"><?= platform_icon((string)($w['platform'] ?? ''), 'w-[16px] h-[16px]', 'badge') ?></span>
                </span>
                <div class="flex-1 min-w-0">
                  <div class="flex items-center gap-2"><span class="au-kind msg"><?= e(t('رسالة')) ?></span><span class="au-name text-sm font-medium text-ink-900 truncate"><?= e($w['name'] ?? '') ?></span><span class="au-dot w-1.5 h-1.5 rounded-full shrink-0 <?= $io ? 'bg-lime-500 animate-pulse' : 'bg-ink-300' ?>"></span></div>
                  <p class="text-[11px] text-ink-500 mt-1 truncate"><?= e(($w['accountName'] ?? platform_label((string)($w['platform'] ?? ''))) . ' · ' . ($st === 'draft' ? t('مسودة') : ($io ? t('شغالة') : t('متوقفة')))) ?></p>
                  <div class="flex items-center gap-3 mt-1.5 text-[11px] text-ink-500 tabular-nums"><span title="<?= e(t('مرات التشغيل')) ?>">⚡ <?= (int)($w['totalStarted'] ?? 0) ?></span></div>
                </div>
              </a>
              <label class="absolute top-4 end-3.5 inline-flex cursor-pointer" title="<?= e($io ? t('إيقاف') : t('تشغيل')) ?>">
                <input type="checkbox" class="au-toggle sr-only peer" <?= $io ? 'checked' : '' ?>>
                <span class="w-9 h-5 rounded-full bg-ink-300 peer-checked:bg-lime-500 transition relative after:absolute after:top-0.5 after:start-0.5 after:w-4 after:h-4 after:rounded-full after:bg-[#fff] after:shadow after:transition peer-checked:after:translate-x-4 rtl:peer-checked:after:-translate-x-4"></span>
              </label>
            </div>
          <?php endforeach; ?>
          <div id="au-empty" class="hidden p-8 text-center text-sm text-ink-500"><?= e(t('مفيش نتائج.')) ?></div>
        </div>
      </div>

      <!-- المحرر -->
      <div class="card flex flex-col min-h-0 overflow-hidden <?= $editing ? 'flex' : 'hidden lg:flex' ?>">
        <?php if (!$editing): ?>
          <div class="flex-1 flex flex-col items-center justify-center text-center p-8">
            <div class="w-16 h-16 rounded-3xl bg-gradient-to-br from-brand-600/10 to-cyan-500/10 text-brand-600 flex items-center justify-center mb-4"><svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M13 3L4 14h7l-1 7 9-11h-7z"/></svg></div>
            <p class="font-medium text-ink-900"><?= e(t('اختر ردًا تلقائيًا لتعديله، أو أنشئ ردًا جديدًا')) ?></p>
            <p class="text-xs text-ink-500 mt-1 max-w-sm"><?= e(t('لما حد يكتب كلمة معينة في تعليق، يوصله رد تلقائي في الخاص و/أو رد عام تحت تعليقه. الرسائل الخاصة متاحة على إنستجرام وفيسبوك بس.')) ?></p>
            <a href="<?= e(url('automations', ['new' => 1])) ?>" class="btn-primary mt-4"><?= e(t('رد تلقائي جديد')) ?></a>
          </div>
        <?php else: ?>
          <form method="post" id="au-form" class="flex flex-col min-h-0 flex-1">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $current ? 'update' : 'create' ?>">
            <?php if ($current): ?><input type="hidden" name="id" value="<?= e($a['id'] ?? '') ?>"><input type="hidden" name="platform" value="<?= e($plat) ?>"><?php endif; ?>
            <div class="px-4 h-14 border-b border-ink-200 flex items-center gap-3 shrink-0">
              <a href="<?= e(url('automations')) ?>" class="lg:hidden p-2 -ms-2 rounded-lg hover:bg-ink-100"><svg class="w-5 h-5 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></svg></a>
              <label for="au-name" class="hidden sm:block shrink-0 text-xs text-ink-500"><?= e(t('اسم الرد')) ?> <span class="text-red-600">*</span></label><input id="au-name" name="name" required maxlength="100" class="au-nm-in flex-1 min-w-0 bg-transparent border-0 p-0 text-base font-semibold text-ink-900 focus:ring-0 focus:outline-none placeholder:text-ink-400" value="<?= e($a['name'] ?? '') ?>" placeholder="<?= e(t('اسم الرد التلقائي، مثلًا: السعر في الخاص')) ?>" dir="auto">
              <label class="inline-flex items-center gap-2 text-xs text-ink-600 cursor-pointer"><input type="checkbox" name="is_active" value="1" class="sr-only peer" <?= ($a['isActive'] ?? true) ? 'checked' : '' ?>><span class="w-9 h-5 rounded-full bg-ink-300 peer-checked:bg-lime-500 transition relative after:absolute after:top-0.5 after:start-0.5 after:w-4 after:h-4 after:rounded-full after:bg-[#fff] after:shadow after:transition peer-checked:after:translate-x-4 rtl:peer-checked:after:-translate-x-4"></span><span class="au-onlbl"></span></label>
            </div>
            <div class="au-scroll flex-1 min-h-0 overflow-y-auto p-5 space-y-6">
              <?php if (!$current): ?>
              <section class="space-y-2">
                <b class="text-sm text-ink-900"><?= e(t('يعمل على')) ?></b>
                <div class="grid sm:grid-cols-2 gap-2" id="au-tg">
                  <label class="au-kc on"><input type="radio" name="targets[]" value="comment" class="sr-only" checked><b><?= e(t('التعليقات')) ?></b><small><?= e(t('رد عام تحت التعليق، ورسالة خاصة لصاحبه')) ?></small></label>
                  <label class="au-kc"><input type="radio" name="targets[]" value="dm" class="sr-only"><b><?= e(t('الرسائل الخاصة')) ?></b><small><?= e(t('رد تلقائي في المحادثة')) ?></small></label>
                </div>
                <p class="text-[11px] text-ink-500"><?= e(t('اختر نوعًا واحدًا لكل رد تلقائي. ويمكنك اختيار أكثر من حساب، فتُنشأ قاعدة مستقلة لكل حساب.')) ?></p>
              </section>
              <?php endif; ?>
              <?php if ($trig === 'dm'): ?><input type="hidden" name="trigger" value="dm"><?php endif; ?>
              <!-- 1 المكان -->
              <section class="space-y-3">
                <div class="flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-brand-600 text-[#fff] text-xs font-semibold flex items-center justify-center">1</span><b class="text-sm text-ink-900"><?= e(t('فين؟')) ?></b></div>
                <?php if (!$current): ?>
                  <div class="grid sm:grid-cols-2 gap-2" id="au-accs">
                    <?php foreach ($accounts as $i => $acc): ?>
                      <label class="flex items-center gap-2.5 rounded-xl border border-ink-200 px-3 py-2.5 cursor-pointer hover:bg-ink-50 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 has-[:checked]:ring-2 has-[:checked]:ring-brand-500/20 transition">
                        <input type="<?= $current ? 'radio' : 'checkbox' ?>" name="<?= $current ? 'account_id' : 'account_ids[]' ?>" value="<?= e($acc['_id']) ?>" data-plat="<?= e($acc['platform'] ?? '') ?>" data-c="<?= in_array((string)($acc['platform'] ?? ''), ip_automation_platforms(), true) ? 1 : 0 ?>" data-d="<?= in_array((string)($acc['platform'] ?? ''), acr_dm_platforms(), true) ? 1 : 0 ?>" class="sr-only" <?= $i === 0 ? 'checked' : '' ?>>
                        <?= platform_icon((string)($acc['platform'] ?? ''), 'w-5 h-5') ?><span class="text-sm truncate"><?= e(ip_account_label($acc)) ?></span>
                      </label>
                    <?php endforeach; ?>
                  </div>
                  <?php if (!$accounts): ?><p class="text-xs text-red-600"><?= e(t('لا يوجد حساب مربوط يدعم الردود التلقائية (إنستجرام، فيسبوك، تيك توك، ثريدز، لينكدإن، يوتيوب).')) ?></p><?php endif; ?>
                  <details class="text-sm<?= $trig === 'dm' ? ' hidden' : '' ?>"><summary class="cursor-pointer text-xs text-brand-700"><?= e(t('على منشور واحد بس؟ (اختياري)')) ?></summary>
                    <input name="platform_post_id" class="input mt-2" dir="ltr" placeholder="<?= e(t('رقم المنشور على المنصة. سيبه فاضي عشان تشتغل على كل المنشورات')) ?>"></details>
                <?php else: ?>
                  <p class="flex items-center gap-2 text-sm text-ink-700"><?= platform_icon($plat, 'w-5 h-5') ?><?= e(platform_label($plat)) ?> · <?= e($trig === 'dm' ? t('الرسائل الخاصة') : (!empty($a['platformPostId']) ? t('منشور واحد: %s', $a['postTitle'] ?? $a['platformPostId']) : t('كل المنشورات'))) ?></p>
                <?php endif; ?>
                <p id="au-acchint" class="hidden text-[11px] text-ink-500" data-c="<?= e(t('الحسابات التي لا تدعم الرد على التعليقات مخفية (%s).')) ?>" data-d="<?= e(t('الحسابات التي لا تدعم الرد على الرسائل الخاصة مخفية (%s).')) ?>"></p>
                <?php if ($trig !== 'dm'): ?><div id="au-nodm" class="hidden rounded-xl bg-amber-50 border border-amber-200 px-3 py-2 text-xs text-amber-800"><?= e(t('هذه المنصة لا تدعم الرسائل الخاصة، فسيُرسَل الرد العام وحده.')) ?></div><?php endif; ?>
              </section>
              <!-- 2 الكلمات -->
              <section class="space-y-3">
                <div class="flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-brand-600 text-[#fff] text-xs font-semibold flex items-center justify-center">2</span><b class="text-sm text-ink-900" data-swt="<?= e(t('عندما تحتوي الرسالة على...')) ?>"><?= e($trig === 'dm' ? t('عندما تحتوي الرسالة على...') : t('لما التعليق فيه...')) ?></b></div>
                <input type="hidden" name="keywords" id="au-kw" value="<?= e(implode(', ', (array)($a['keywords'] ?? []))) ?>">
                <div id="au-chips" class="flex flex-wrap items-center gap-1.5 rounded-xl border border-ink-200 bg-white px-2 py-2 min-h-[2.75rem] focus-within:border-brand-400 focus-within:ring-4 focus-within:ring-brand-500/10 transition cursor-text">
                  <input id="au-kwin" class="flex-1 min-w-[8rem] border-0 bg-transparent p-1 text-sm focus:ring-0" placeholder="<?= e(t('اكتب كلمة واضغط Enter')) ?>" dir="auto">
                </div>
                <div class="flex flex-wrap gap-1.5" id="au-sugg"></div>
                <p class="text-xs text-ink-500" id="au-kwhint"><?= e($trig === 'dm' ? t('إذا تركتها فارغة، فستُشغّلها أي رسالة جديدة.') : t('لو سبتها فاضية، أي تعليق هيشغلها.')) ?></p>
                <input type="hidden" name="match_mode" id="au-mode" value="<?= e($a['matchMode'] ?? 'contains') ?>">
                <div class="grid sm:grid-cols-3 gap-2" id="au-modes">
                  <?php foreach ($modes as $mk => [$ml, $md]): ?>
                    <button type="button" data-mode="<?= $mk ?>" class="text-start rounded-xl border border-ink-200 px-3 py-2 hover:bg-ink-50 transition"><b class="block text-xs text-ink-900"><?= e($ml) ?></b><span class="block text-[11px] text-ink-500 mt-0.5" data-swt="<?= e($modesDm[$mk]) ?>"><?= e($trig === 'dm' ? $modesDm[$mk] : $md) ?></span></button>
                  <?php endforeach; ?>
                </div>
              </section>
              <!-- 3 الرد -->
              <section class="space-y-3" id="au-s3">
                <div class="flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-brand-600 text-[#fff] text-xs font-semibold flex items-center justify-center">3</span><b class="text-sm text-ink-900"><?= e($trig === 'dm' ? t('يرد بـ...') : t('يرد تحت التعليق بـ...')) ?></b></div>
                <?php $isAi = !empty($a['ai']); $aiOk = function_exists('ai_connection') && ai_connection(); ?>
                <?php if (!$current || $isAi): ?>
                <div class="grid grid-cols-2 gap-2" id="au-rmode">
                  <label class="cursor-pointer rounded-xl border px-3 py-2 has-[:checked]:border-brand-400 has-[:checked]:bg-brand-50"><input type="radio" name="reply_mode" value="fixed" class="sr-only" <?= $isAi ? '' : 'checked' ?> <?= $current ? 'disabled' : '' ?>><b class="block text-xs text-ink-900"><?= e(t('نص ثابت')) ?></b><span class="block text-[11px] text-ink-500"><?= e(t('نفس الرد لكل تعليق')) ?></span></label>
                  <label class="cursor-pointer rounded-xl border px-3 py-2 has-[:checked]:border-brand-400 has-[:checked]:bg-brand-50 <?= $aiOk ? '' : 'opacity-50' ?>"><input type="radio" name="reply_mode" value="ai" class="sr-only" <?= $isAi ? 'checked' : '' ?> <?= $aiOk ? '' : 'disabled' ?>><b class="block text-xs text-ink-900">✦ <?= e(t('بالذكاء الاصطناعي')) ?></b><span class="block text-[11px] text-ink-500"><?= e($aiOk ? t('رد مختلف لكل تعليق من ملف الشركة') : t('اربط الذكاء الاصطناعي أولًا')) ?></span></label>
                </div>
                <?php endif; ?>
                <div id="au-aiwrap" class="<?= $isAi ? '' : 'hidden' ?> space-y-2">
                  <label class="label !mb-0"><?= e(t('تعليمات للرد (اختياري)')) ?></label>
                  <textarea name="ai_instructions" data-ai="auto_msg,improve,shorten" rows="2" maxlength="500" class="input" dir="auto" placeholder="<?= e(t('مثال: رد باختصار، واطلب منه يبعت رسالة خاصة لتفاصيل الوظيفة')) ?>"><?= e($a['instructions'] ?? '') ?></textarea>
                  <p class="text-[11px] text-ink-500"><?= e($trig === 'dm' ? t('يرد في المحادثة من ملف شركتك، وعلى الرسائل الجديدة فقط (من وقت التشغيل). الرسائل التي تحتاج إنسانًا تُحوَّل إليك بدل الرد.') : t('بيرد رد عام تحت التعليق من ملف شركتك، وعلى التعليقات الجديدة بس (من وقت التشغيل). التعليقات اللي محتاجة إنسان بتتحول لك بدل الرد.')) ?></p>
                </div>
                <div id="au-fixedwrap" class="<?= $isAi ? 'hidden' : '' ?> space-y-3">
                <?php if ($trig === 'dm'): ?><div id="au-dmwrap" class="<?= ($trig !== 'dm' && $current && !ip_automation_dm_platform($plat)) ? 'hidden' : '' ?>">
                  <div class="flex items-center justify-between"><label class="label !mb-0"><?= e($trig === 'dm' ? t('الرد في المحادثة') : t('رسالة في الخاص (DM)')) ?></label><span class="au-cnt text-[11px] text-ink-400 tabular-nums" data-for="dm_message"></span></div>
                  <textarea data-ai="auto_msg,improve" name="dm_message" rows="3" maxlength="1000" class="input" dir="auto" placeholder="<?= e(t('أهلاً! السعر ... وللطلب ابعتلنا هنا')) ?>"><?= e($a['dmMessage'] ?? '') ?></textarea>
                  <?php if ($trig !== 'dm'): ?><p class="text-[11px] text-ink-500 mt-1"><?= e(t('متاحة على إنستجرام وفيسبوك بس، ومطلوبة فيهم.')) ?></p><?php endif; ?>
                </div>
                <div id="au-nodm" class="hidden"></div><?php endif; ?>
                
                <div class="<?= $trig === 'dm' ? 'hidden' : '' ?>">
                  <div class="flex items-center justify-between"><label class="label !mb-0"><?= e(t('رد عام تحت التعليق')) ?> <span class="text-ink-400 font-normal" id="au-reqlbl"><?= e(t('(اختياري)')) ?></span></label><span class="au-cnt text-[11px] text-ink-400 tabular-nums" data-for="comment_reply"></span></div>
                  <textarea data-ai="auto_msg,polish_reply" name="comment_reply" rows="2" maxlength="1000" class="input" dir="auto" placeholder="<?= e(t('بعتنالك التفاصيل في الخاص')) ?>"><?= e($a['commentReply'] ?? '') ?></textarea>
                </div>
                </div><!-- /au-fixedwrap -->
              </section>
              <?php if ($trig !== 'dm'): $dmAi = !empty($a['dmAi']); ?>
              <!-- 4 الرسالة الخاصة -->
              <section class="space-y-3" id="au-dmwrap" data-s4>
                <div class="flex items-center gap-2"><span class="w-6 h-6 rounded-full bg-brand-600 text-[#fff] text-xs font-semibold flex items-center justify-center" data-sw="3">4</span><b class="text-sm text-ink-900" data-sw="<?= e(t('يرد في المحادثة بـ...')) ?>"><?= e(t('والرسالة الخاصة تحتوي على...')) ?></b></div>
                <div class="grid grid-cols-2 gap-2" id="au-dmode">
                  <label class="cursor-pointer rounded-xl border px-3 py-2 has-[:checked]:border-brand-400 has-[:checked]:bg-brand-50"><input type="radio" name="dm_mode" value="fixed" class="sr-only" <?= $dmAi ? '' : 'checked' ?> <?= $current ? 'disabled' : '' ?>><b class="block text-xs text-ink-900"><?= e(t('نص ثابت')) ?></b><span class="block text-[11px] text-ink-500" data-sw="<?= e(t('نفس الرد لكل رسالة')) ?>"><?= e(t('نفس الرسالة لكل شخص')) ?></span></label>
                  <label class="cursor-pointer rounded-xl border px-3 py-2 has-[:checked]:border-brand-400 has-[:checked]:bg-brand-50 <?= $aiOk ? '' : 'opacity-50' ?>"><input type="radio" name="dm_mode" value="ai" class="sr-only" <?= $dmAi ? 'checked' : '' ?> <?= ($aiOk && !$current) ? '' : 'disabled' ?>><b class="block text-xs text-ink-900">✦ <?= e(t('بالذكاء الاصطناعي')) ?></b><span class="block text-[11px] text-ink-500" data-sw="<?= e(t('رد مختلف لكل رسالة من ملف الشركة')) ?>"><?= e(t('رسالة مختلفة لكل شخص من ملف الشركة')) ?></span></label>
                </div>
                <div id="au-dmfixed" class="<?= $dmAi ? 'hidden' : '' ?>">
                  <div class="flex items-center justify-between"><label class="label !mb-0" data-sw="<?= e(t('نص الرد')) ?>"><?= e(t('نص الرسالة')) ?></label><span class="au-cnt text-[11px] text-ink-400 tabular-nums" data-for="dm_message"></span></div>
                  <textarea data-ai="auto_msg,improve" name="dm_message" rows="3" maxlength="1000" class="input" dir="auto" placeholder="<?= e(t('أهلًا! السعر ... وللطلب راسلنا هنا')) ?>"><?= e($a['dmMessage'] ?? '') ?></textarea>
                </div>
                <div id="au-dmai" class="<?= $dmAi ? '' : 'hidden' ?> space-y-2">
                  <label class="label !mb-0" data-sw="<?= e(t('تعليمات للرد (اختياري)')) ?>"><?= e(t('تعليمات للرسالة (اختياري)')) ?></label>
                  <textarea name="dm_instructions" rows="2" maxlength="500" class="input" dir="auto" placeholder="<?= e(t('مثال: أرسل السعر وتفاصيل الطلب، واطلب رقم الهاتف')) ?>"><?= e($a['dmInstructions'] ?? '') ?></textarea>
                  <p class="text-[11px] text-ink-500 hidden" data-dmonly><?= e(t('يرد في المحادثة من ملف شركتك، وعلى الرسائل الجديدة فقط (من وقت التشغيل). الرسائل التي تحتاج إنسانًا تُحوَّل إليك بدل الرد.')) ?></p>
                </div>
                <p class="text-[11px] text-ink-500" data-cmonly><?= e(t('متاحة على إنستجرام وفيسبوك فقط.')) ?></p>
              </section>
              <script>(function(){var g=document.getElementById('au-tg');if(!g)return;var A=document.getElementById('au-accs');var f=function(){var c=g.querySelector('[value=comment]').checked;g.querySelectorAll('label').forEach(function(l){l.classList.toggle('on',l.querySelector('input').checked)});var s3=document.getElementById('au-s3');if(s3)s3.classList.toggle('hidden',!c);var s4=document.querySelector('[data-s4]');if(s4){s4.querySelectorAll('[data-sw]').forEach(function(e){if(e.dataset.sw0==null)e.dataset.sw0=e.textContent;e.textContent=c?e.dataset.sw0:e.dataset.sw;});s4.querySelectorAll('[data-dmonly]').forEach(function(e){e.classList.toggle('hidden',c);});s4.querySelectorAll('[data-cmonly]').forEach(function(e){e.classList.toggle('hidden',!c);});}document.querySelectorAll('[data-swt]').forEach(function(e){if(e.dataset.sw0==null)e.dataset.sw0=e.textContent;e.textContent=c?e.dataset.sw0:e.dataset.swt;});var p=document.querySelector('details:has([name=platform_post_id])');if(p)p.classList.toggle('hidden',!c);
if(A){var k=c?'c':'d',any=false;A.querySelectorAll('input[name="account_ids[]"]').forEach(function(i){var ok=i.dataset[k]==='1';i.closest('label').classList.toggle('hidden',!ok);if(!ok)i.checked=false;if(i.checked)any=true;});if(!any){var x=A.querySelector('label:not(.hidden) input');if(x)x.checked=true;}var hid=A.querySelectorAll('label.hidden').length,vis=A.querySelectorAll('label:not(.hidden)').length,h=document.getElementById('au-acchint');A.classList.toggle('sm:grid-cols-2',vis>1);if(h){h.classList.toggle('hidden',!hid);h.textContent=(c?h.dataset.c:h.dataset.d).replace('%s',hid);}}};
g.addEventListener('change',f);f();
var fm=g.closest('form');if(fm)fm.addEventListener('submit',function(e){if(A&&!A.querySelector('input[name="account_ids[]"]:checked')){e.preventDefault();alert(<?= json_encode(t('اختر حسابًا واحدًا على الأقل.'), JSON_UNESCAPED_UNICODE) ?>);}});})();</script>
              <script>(function(){var g=document.getElementById('au-dmode');if(!g)return;var p=function(){var ai=!!g.querySelector('input[value=ai]:checked');document.getElementById('au-dmai').classList.toggle('hidden',!ai);document.getElementById('au-dmfixed').classList.toggle('hidden',ai);};g.addEventListener('change',p);p();})();</script>
              <?php endif; ?>
            </div>
            <div class="px-4 py-3 border-t border-ink-200 flex items-center gap-3 shrink-0 bg-white">
              <span id="au-dirty" class="hidden text-xs text-amber-700">● <?= e(t('تعديلات مش محفوظة')) ?></span>
              <span id="au-err" class="text-xs text-red-600"></span>
              <?php if ($current && can('automations.manage')): ?>
                <button type="submit" form="au-del" class="btn-danger-ghost !py-1 !px-2.5 !text-xs"><?= e(t('حذف')) ?></button>
              <?php endif; ?>
              <button class="btn-primary <?= $current && can('automations.manage') ? '' : 'ms-auto' ?>"><?= e($current ? t('حفظ') : t('إنشاء')) ?> <kbd class="hidden sm:inline text-[10px] opacity-70">Ctrl S</kbd></button>
            </div>
          </form>
          <?php if ($current && can('automations.manage')): ?>
            <form method="post" id="au-del" class="hidden" data-confirm="<?= e(t('حذف هذا الرد التلقائي؟')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($a['id'] ?? '') ?>"></form>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <!-- المعاينة والإحصائيات -->
      <aside class="hidden xl:flex card flex-col min-h-0 overflow-y-auto">
        <?php if ($editing): ?>
          <div class="p-4 border-b border-ink-100">
            <b class="text-sm text-ink-900" id="au-tryl"><?= e(t('جرّب تعليق')) ?></b>
            <input id="au-try" class="input mt-2 text-sm" dir="auto" placeholder="<?= e(t('اكتب تعليق زي ما العميل هيكتبه...')) ?>">
            <div id="au-res" class="mt-2 rounded-xl px-3 py-2 text-xs hidden"></div>
          </div>
          <div class="p-4 border-b border-ink-100 space-y-3">
            <b class="text-sm text-ink-900"><?= e(t('هيظهر كده')) ?></b>
            <div class="rounded-2xl bg-ink-50 border border-ink-200 p-3 space-y-2.5 text-sm">
              <div class="flex gap-2"><span class="w-7 h-7 rounded-full bg-ink-200 shrink-0"></span><div class="rounded-2xl rounded-ss-md bg-white border border-ink-200 px-3 py-1.5"><b class="block text-[11px] text-ink-900"><?= e(t('عميل')) ?></b><span id="pv-c" class="text-ink-700" dir="auto"></span></div></div>
              <div id="pv-rw" class="flex gap-2 ms-9"><span class="w-6 h-6 rounded-full bg-gradient-to-br from-brand-600 to-cyan-500 shrink-0"></span><div class="rounded-2xl rounded-ss-md bg-brand-50 border border-brand-200 px-3 py-1.5"><b class="block text-[11px] text-ink-900"><?= e(ws('name')) ?></b><span id="pv-r" class="text-ink-700 whitespace-pre-wrap" dir="auto"></span></div></div>
            </div>
            <div id="pv-dw" class="rounded-2xl bg-ink-50 border border-ink-200 p-3">
              <div class="text-[11px] text-ink-500 mb-2 flex items-center gap-1.5"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 5h16v11H9l-5 4z"/></svg><?= e(t('في الخاص')) ?></div>
              <div class="flex justify-start"><div class="max-w-[90%] rounded-2xl rounded-ss-md bg-gradient-to-br from-brand-600 to-brand-700 text-[#fff] px-3 py-2 text-sm whitespace-pre-wrap" id="pv-d" dir="auto"></div></div>
            </div>
          </div>
        <?php endif; ?>
        <?php if ($current): $s = $current['stats'] ?? []; $tr = (int)($s['triggered'] ?? 0); $ok = (int)($s['dmsSent'] ?? 0); $fl = (int)($s['dmsFailed'] ?? 0); ?>
          <div class="p-4 border-b border-ink-100">
            <b class="text-sm text-ink-900"><?= e(t('الإحصائيات')) ?></b>
            <div class="grid grid-cols-2 gap-2 mt-3">
              <?php foreach ([[$tr, t('مرات التشغيل'), 'text-ink-900'], [$ok, t('رسائل اتبعتت'), 'text-lime-700'], [$fl, t('رسائل فشلت'), $fl ? 'text-red-600' : 'text-ink-900'], [(int)($s['uniqueContacts'] ?? 0), t('أشخاص'), 'text-ink-900']] as [$v, $l, $c]): ?>
                <div class="rounded-xl bg-ink-50 border border-ink-200 p-3"><div class="text-xl font-bold tabular-nums <?= $c ?>" data-count="<?= $v ?>">0</div><div class="text-[11px] text-ink-500"><?= e($l) ?></div></div>
              <?php endforeach; ?>
            </div>
            <?php if ($ok + $fl): $rate = round(100 * $ok / ($ok + $fl)); ?>
              <div class="mt-3"><div class="flex justify-between text-[11px] text-ink-500"><span><?= e(t('نسبة النجاح')) ?></span><b class="text-ink-900"><?= $rate ?>%</b></div><div class="h-1.5 rounded-full bg-ink-100 mt-1 overflow-hidden"><div class="h-full rounded-full bg-gradient-to-l from-lime-500 to-brand-600" style="width:<?= $rate ?>%"></div></div></div>
            <?php endif; ?>
          </div>
          <div class="p-4">
            <b class="text-sm text-ink-900"><?= e(t('آخر التشغيلات')) ?></b>
            <?php if (!$logs): ?><p class="text-xs text-ink-500 mt-2"><?= e(t('لسه ماشتغلتش.')) ?></p><?php endif; ?>
            <ul class="mt-2 space-y-2">
              <?php foreach (array_slice($logs, 0, 15) as $l): $stt = (string)($l['status'] ?? ''); ?>
                <li class="rounded-xl border border-ink-200 p-2.5">
                  <div class="flex items-center gap-2"><b class="text-xs text-ink-900 truncate flex-1"><?= e($l['commenterName'] ?? $l['commenterUsername'] ?? '') ?></b><span class="rounded-md px-1.5 py-0.5 text-[10px] <?= in_array($stt, ['sent', 'success', 'ok'], true) ? 'bg-lime-100 text-lime-700' : (in_array($stt, ['failed', 'error'], true) ? 'bg-red-100 text-red-700' : 'bg-ink-100 text-ink-600') ?>"><?= e($stt) ?></span></div>
                  <p class="text-xs text-ink-600 mt-1 line-clamp-2" dir="auto"><?= e($l['commentText'] ?? '') ?></p>
                  <p class="text-[10px] text-ink-400 mt-0.5"><?= e(fmt_date($l['createdAt'] ?? null, 'd/m h:i A')) ?></p>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php elseif (!$editing): ?>
          <div class="p-5 text-sm text-ink-600 space-y-2">
            <b class="text-ink-900"><?= e(t('إزاي بتشتغل؟')) ?></b>
            <p><?= e(t('لما حد يكتب تعليق فيه واحدة من الكلمات دي، البرنامج بيبعتله الرسالة الخاصة أوتوماتيك، وممكن كمان يرد عليه رد عام تحت التعليق.')) ?></p>
            <p><?= e(t('كل شخص يستلم الرسالة مرة واحدة فقط لكل رد تلقائي.')) ?></p>
          </div>
        <?php endif; ?>
      </aside>
    </div>
    <script>window.AUX = <?= json_encode(['dm' => array_values(array_filter(ip_automation_platforms(), 'ip_automation_dm_platform')), 'plat' => $plat, 'editing' => (bool)$editing,
      'on' => t('شغالة'), 'off' => t('متوقفة'), 'match' => t('هتشتغل ✓ - اتطابقت مع: %s'), 'nomatch' => t('مش هتشتغل - مفيش كلمة مطابقة'), 'any' => t('هتشتغل ✓ - أي تعليق بيشغلها'), 'sampleC' => t('بكام ده؟'), 'emptyR' => t('(من غير رد عام)'), 'emptyD' => t('(اكتب الرسالة الخاصة)'),
      'kwNd' => t('%s كلمة · تُشغّلها أي رسالة تحتوي إحداها'), 'kwAnyD' => t('إذا تركتها فارغة، فستُشغّلها أي رسالة جديدة.'), 'kwN' => t('%s كلمة · أي تعليق فيه واحدة منهم يشغلها'), 'kwAny' => t('لو سبتها فاضية، أي تعليق هيشغلها.'), 'sugg' => lang() === 'en' ? ['price', 'how much', 'details', 'available', 'order', 'offer', 'info'] : ['سعر', 'كم السعر', 'تفاصيل', 'متاح', 'طلب', 'عرض', 'توصيل'], 'suggD' => lang() === 'en' ? ['price', 'order', 'hello', 'support', 'details', 'available'] : ['سعر', 'طلب', 'مرحبا', 'استفسار', 'تفاصيل', 'متاح'], 'aiPv' => t('رد يكتبه الذكاء الاصطناعي من ملف شركتك'), 'phR' => t('بعتنالك التفاصيل في الخاص'), 'phNoDm' => t('شكرًا لتعليقك! التفاصيل: ...'), 'tryC' => t('جرّب تعليق'), 'tryPhC' => t('اكتب تعليق زي ما العميل هيكتبه...'), 'tryPhD' => t('اكتب رسالة كما سيكتبها العميل...'), 'tryD' => t('جرّب رسالة'), 'optional' => t('(اختياري)'), 'required' => t('(مطلوب)'),
      'needName' => t('اكتب اسمًا للرد التلقائي.'), 'needDm' => t('اكتب الرسالة الخاصة اللي هتتبعت.'), 'needReply' => t('المنصة دي بتدعم الرد العام بس، فاكتب الرد العام.'), 'leave' => t('فيه تعديلات مش محفوظة. تخرج من غير حفظ؟'), 'err' => t('حصلت مشكلة في الاتصال. جرب تاني.'),
      'toggled_on' => t('تم تشغيل الرد التلقائي.'), 'toggled_off' => t('تم إيقاف الرد التلقائي.'), 'keysTitle' => t('اختصارات الكيبورد'),
      'keys' => [['j k', t('الرد التلقائي التالي / السابق')], ['n', t('رد تلقائي جديد')], ['/', t('البحث')], ['t', t('تشغيل / إيقاف المحددة')], ['Ctrl S', t('حفظ')], ['?', t('الاختصارات')]]], JSON_UNESCAPED_UNICODE) ?>;</script>
    <script src="assets/automations.js?v=<?= (int)@filemtime(__DIR__ . "/../../assets/automations.js") ?>"></script>
    <?php
}, ['full' => true]);
