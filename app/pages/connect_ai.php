<?php
/** ربط المساعد الخارجي: ChatGPT / Claude بالمنصة عبر MCP (رموز وتعليمات). */
$wid = (int)ws('id'); $myId = (int)(current_user()['id'] ?? 0); $isOwner = is_ws_owner(); $imp = imp_lim();
$SC = ['read' => t('قراءة فقط'), 'write' => t('قراءة وإعداد خطط'), 'publish' => t('نشر وجدولة'), 'admin' => t('إدارة كاملة')];
// أعلى نطاق يسمح به دور هذا العضو: يُطبَّق عند كل استخدام، فلا نعرض ما لن يعمل
$maxScope = mcp_cap_scope($wid, (string)(mcp_user_role($wid, $myId) ?? ''), 'admin');
// الرمز الجديد يُعرض مرة واحدة، لصاحبه وفي شركته فقط، ولعشر دقائق
$nt = $_SESSION['mcp_new_token'] ?? null; unset($_SESSION['mcp_new_token']);
$newToken = is_array($nt) && (int)$nt['ws'] === $wid && (int)$nt['uid'] === $myId && time() - (int)$nt['at'] < 600 ? (string)$nt['t'] : '';
if ($newToken !== '') header('Cache-Control: no-store, private');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? ''); $id = (int)($_POST['id'] ?? 0);
    $back = function (string $kind, string $msg) { flash($kind, $msg); redirect(url('connect_ai')); };
    $keep = function (string $plain) use ($wid, $myId) { $_SESSION['mcp_new_token'] = ['t' => $plain, 'ws' => $wid, 'uid' => $myId, 'at' => time()]; };
    if ($imp && $a !== '') $back('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.'));
    $sc = isset($SC[(string)($_POST['scope'] ?? '')]) ? (string)$_POST['scope'] : 'read';
    if ($a === 'create') {
        $rk = in_str($_POST, 'rk', 40); if ($rk !== '' && $rk === ($_SESSION['mcp_rk'] ?? '')) { if ($nt) $_SESSION['mcp_new_token'] = $nt; redirect(url('connect_ai')); } // ضغطة مكررة: الرمز أُنشئ في الأولى، وقيمته ما زالت تنتظر العرض
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        if ($name === '') $back('error', t('اكتب اسمًا يميّز الرمز، مثل اسم التطبيق الذي ستربطه.'));
        if (!mcp_scope_allows($maxScope, $sc)) $back('error', t('دورك في الشركة لا يسمح برمز بهذه الصلاحية.'));
        if (count(array_filter(mcp_tokens_list($wid), function ($x) use ($myId) { return (int)$x['user_id'] === $myId; })) >= 20) $back('error', t('لديك 20 رمزًا. احذف ما لا تستخدمه أولًا.'));
        $dy = in_str($_POST, 'days', 4); $keep(mcp_token_create($wid, $myId, $name, $sc, in_array($dy, ['30', '90', '365'], true) ? (int)$dy : 0)); $_SESSION['mcp_rk'] = $rk;
        log_activity('mcp.token_create', $name . ' · ' . $sc);
        $back('success', t('أُنشئ الرمز. انسخه الآن، فلن يظهر مرة أخرى.'));
    }
    if ($a === 'delete_all') { // المالك يحذف كل رموز الشركة، وغيره يحذف رموزه فقط
        $n = $isOwner ? mcp_tokens_delete_all($wid) : mcp_tokens_delete_user($wid, $myId);
        wa_agent_prune($wid); if ($n) log_activity('mcp.token_delete', $isOwner ? 'all (' . $n . ')' : 'own (' . $n . ')');
        $back($n ? 'success' : 'info', $n ? t('حُذفت الرموز (%s)، وتوقف كل اتصال يستخدمها.', $n) : t('لا توجد رموز لحذفها.'));
    }
    if (in_array($a, ['delete', 'scope', 'regen'], true)) {
        $tk = mcp_token_row($wid, $id); $mine = $tk && (int)$tk['user_id'] === $myId;
        if (!$tk) $back('error', t('هذا الرمز لم يعد موجودًا.'));
        if (!$mine && !$isOwner) $back('error', t('هذا الرمز لعضو آخر، ولا يديره إلا صاحبه أو مالك الشركة.'));
        if ($a === 'delete') {
            if (mcp_token_delete($wid, $id)) log_activity('mcp.token_delete', (string)$tk['name']);
            wa_agent_prune($wid);
            $back('success', t('حُذف الرمز، وتوقف كل اتصال يستخدمه.'));
        }
        if ($a === 'scope') {
            if ($sc === $tk['scopes']) $back('info', t('هذه هي صلاحية الرمز الحالية، فلم يتغير شيء.'));
            // الرمز يعمل باسم صاحبه: غيره يخفّض صلاحيته ولا يرفعها
            if (!$mine && !mcp_scope_allows((string)$tk['scopes'], $sc)) $back('error', t('يمكنك خفض صلاحية رمز عضو آخر أو حذفه، ولا يرفعها إلا صاحبه.'));
            if ($mine && !mcp_scope_allows($maxScope, $sc)) $back('error', t('دورك في الشركة لا يسمح برمز بهذه الصلاحية.'));
            if (mcp_token_set_scope($wid, $id, $sc)) log_activity('mcp.token_scope', $tk['name'] . ' · ' . $tk['scopes'] . ' -> ' . $sc);
            $back('success', t('تغيّرت صلاحية الرمز إلى: %s', $SC[$sc]));
        }
        if (!$mine) $back('error', t('إعادة إصدار الرمز متاحة لصاحبه فقط، لأنه يعمل باسمه.'));
        $plain = mcp_token_regen($wid, $id, $myId);
        if ($plain === '') $back('error', t('هذا الرمز لم يعد موجودًا.'));
        $keep($plain); log_activity('mcp.token_regen', (string)$tk['name']);
        $back('success', t('صدر الرمز من جديد وتوقف القديم. انسخه الآن، فلن يظهر مرة أخرى.'));
    }
    redirect(url('connect_ai'));
}
$recent = mcp_actions_recent($wid, 12);
$tokens = mcp_tokens_list($wid);
$mcpUrl = base_url() . (clean_on() ? '/mcp' : '/index.php?p=mcp'); // العنوان القديم يبقى يعمل لمن ربط به

render(t('المساعد الخارجي'), 'connect_ai', function () use ($tokens, $mcpUrl, $newToken, $recent, $SC, $maxScope, $myId, $isOwner, $imp) {
    $when = function ($d) { return $d ? "\u{2068}" . fmt_date($d . 'Z', 'd/m/Y h:i A') . "\u{2069}" : ''; };
    $step = function (int $n, string $title) { return '<div class="flex items-center gap-2 mb-3"><span class="w-7 h-7 rounded-full bg-brand-600 text-[#fff] grid place-items-center text-sm font-bold shrink-0">' . $n . '</span><b class="text-ink-900">' . e($title) . '</b></div>'; };
    ?>
    <?php $lastU = ''; foreach ($tokens as $tk0) if ($tk0['last_used_at'] && $tk0['last_used_at'] > $lastU) $lastU = (string)$tk0['last_used_at']; ?>
    <?php $st1 = (bool)$tokens; $st2 = $lastU !== ''; $st3 = $recent || setting('mcp_used_' . (int)ws('id'), '') !== ''; $cur0 = !$st1 ? 1 : (!$st2 ? 2 : (!$st3 ? 3 : 0)); ?>
    <div class="ui-head">
      <div><h1><?= e(t('المساعد الخارجي')) ?></h1><p><?= e(t('اربط ChatGPT أو Claude أو أي تطبيق يدعم MCP، فيقرأ حساباتك ومنشوراتك ويبدأ خطط المحتوى من داخل المحادثة.')) ?></p>
        <p role="status"><?= e($tokens ? ($lastU ? t('آخر استخدام: %s', $when($lastU)) : t('أُنشئ رمز ولم يُستخدم بعد.')) : t('غير مربوط بعد')) ?></p></div>
    </div>
    <ol class="cax-prog adx-prog mb-4" aria-label="<?= e(t('خطوات الربط')) ?>"><?php foreach ([1 => [t('إنشاء رمز'), $st1], [t('ربط التطبيق'), $st2], [t('أول عملية'), $st3]] as $i => [$l, $ok]): ?><li class="<?= $ok ? 'ok' : ($cur0 === $i ? 'cur' : '') ?>" <?= $cur0 === $i ? 'aria-current="step"' : '' ?>><i aria-hidden="true"><?= $ok ? '✓' : $i ?></i><?= e($l) ?><?php if ($ok): ?><span class="sr-only"> (<?= e(t('تم')) ?>)</span><?php endif; ?></li><?php endforeach; ?></ol>
    <div class="cax-grid"><div class="cax-steps">

    <div class="space-y-4">
      <div class="card p-5 cax-step">
        <?= $step(1, t('أنشئ رمز ربط')) ?>
        <?php if ($newToken): ?>
        <div class="rounded-xl border border-brand-300 bg-brand-50/60 p-3 mb-4">
          <b class="text-ink-900 block mb-1 text-sm" id="newtok-l"><?= e(t('هذا رمزك. انسخه الآن، فلن يظهر مرة أخرى:')) ?></b>
          <div class="flex gap-2 items-center"><code id="newtok" tabindex="0" aria-labelledby="newtok-l" class="flex-1 min-w-0 text-xs bg-white border border-ink-200 rounded-lg p-2" style="overflow-wrap:anywhere" dir="ltr"><?= e($newToken) ?></code>
            <button type="button" class="btn-primary" data-cp="#newtok"><?= e(t('نسخ')) ?></button></div>
          <p class="text-xs text-ink-600 mt-2"><?= e(t('احفظه في التطبيق مباشرة ولا ترسله في محادثة: من يملكه يعمل باسمك داخل الشركة. إن انكشف فأعد إصداره من قائمة الرموز.')) ?></p>
        </div>
        <?php endif; ?>
        <?php if ($imp): ?><p class="text-sm text-ink-600"><?= e(t('إنشاء الرموز غير متاح أثناء الدخول بحساب مستخدم آخر.')) ?></p><?php else: ?>
        <form method="post" data-no-ajax class="space-y-3" id="ca-new">
          <?= csrf_field() ?><input type="hidden" name="action" value="create"><input type="hidden" name="rk" value="<?= bin2hex(random_bytes(8)) ?>">
          <label class="block"><span class="label"><?= e(t('اسم للتمييز')) ?></span><input name="name" class="input" placeholder="<?= e(t('مثال: ChatGPT الخاص بي')) ?>" maxlength="120" required></label>
          <fieldset><legend class="label"><?= e(t('الصلاحية')) ?></legend>
<span class="cax-scopes" id="ca-scope">
              <?php foreach (['read' => t('الأكثر أمانًا: يعرض البيانات دون تغيير'), 'write' => t('يبدأ خطط المحتوى ويحفظ المسودات'), 'publish' => t('ينشر ويجدول مباشرة'), 'admin' => t('كل ما سبق، مع صرف الإعلانات والحذف')] as $v => $d): $can1 = mcp_scope_allows($maxScope, $v); ?>
              <label class="cax-sc <?= $v === 'admin' ? 'danger' : '' ?>" <?= $can1 ? '' : 'style="opacity:.55"' ?>><input type="radio" name="scope" value="<?= $v ?>" <?= $v === 'read' ? 'checked' : '' ?> <?= $can1 ? '' : 'disabled' ?>><b><?= e($SC[$v]) ?></b><small><?= e($can1 ? $d : t('لا يسمح بها دورك في الشركة')) ?></small></label>
              <?php endforeach; ?></span></fieldset>
          <label class="block"><span class="label"><?= e(t('مدة الرمز')) ?></span><select name="days" class="input"><option value="0"><?= e(t('بلا انتهاء')) ?></option><option value="30"><?= e(t('30 يومًا')) ?></option><option value="90"><?= e(t('90 يومًا')) ?></option><option value="365"><?= e(t('سنة')) ?></option></select></label>
          <p id="ca-warn" role="status" class="text-xs text-red-700 hidden"><?= e(t('تنبيه: رمز «إدارة كاملة» يطلق حملات إعلانية بمصروف فعلي، ويحذف المنشورات والخطط مباشرة دون موافقة. أنشئه عند الحاجة فقط، واحذفه بعدها.')) ?></p>
          <div><button class="btn-primary"><?= e(t('إنشاء الرمز')) ?></button></div>
        </form><?php endif; ?>
              </div>

      <div class="card p-5 cax-step">
        <?= $step(2, t('أضِف الرابط في تطبيقك')) ?>
        <div class="flex gap-2 items-center mb-2"><code id="mcpurl" class="flex-1 text-xs bg-ink-50 border border-ink-200 rounded-lg p-2 overflow-x-auto" dir="ltr"><?= e($mcpUrl) ?></code>
          <button type="button" class="btn-ghost" data-cp="#mcpurl"><?= e(t('نسخ')) ?></button></div>
        <p class="text-xs text-ink-500 mb-3"><?= e(t('القاعدة واحدة في كل التطبيقات: الصق الرابط أعلاه، وأضِف ترويسة مصادقة: Authorization بقيمة «Bearer» ثم مسافة ثم الرمز. التطبيقات التي تدعم MCP عبر رابط (Streamable HTTP):')) ?></p>
        <?php $SN = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower((string)setting('site_name', ''))), '-') ?: 'aipush'; $APPS = [
            ['ChatGPT', t('من صفحة chatgpt.com/plugins اضغط علامة + ثم Add custom MCP server، والصق الرابط الذي في الأسفل كما هو: ينتهي بالرمز، فاختر «No authentication»، ثم ثبّت الإضافة. إن ربطته سابقًا فافتح تفاصيله واضغط Refresh ليأخذ الأدوات الجديدة. هذا الرابط سرّي مثل كلمة المرور، فلا تشاركه، ويكفي له رمز «قراءة فقط» إن لم تحتج إلى أكثر.')],
            ['Claude', t('الإعدادات ← Connectors ← Add ← Add custom connector، ثم الصق السطر الأول من الأسفل في خانة الرابط. في خيارات الدخول اختر «API key» والصق الرمز وحده مع «Authorization: Bearer». إن لم يظهر هذا الخيار فاختر «No sign-in»، ثم أضف ترويسة authorization من «Request headers» (وقد تجدها داخل Advanced)، وقيمتها كلمة Bearer ثم مسافة ثم الرمز. إن أضفته سابقًا برابط فيه الرمز فاحذفه وأضفه من جديد.')],
            [t('Claude Code (الطرفية)'), t('نفّذ: claude mcp add --transport http aipush «الرابط» --header "Authorization: Bearer «الرمز»".')],
            ['Cursor', t('Settings ← MCP ← Add new server، النوع HTTP، الصق الرابط وأضِف ترويسة Authorization: Bearer «الرمز».')],
            ['Windsurf', t('Settings ← Cascade ← MCP Servers ← أضف خادمًا بالرابط وترويسة Authorization: Bearer «الرمز».')],
            [t('VS Code (Copilot)'), t('لوحة الأوامر ← «MCP: Add Server» ← HTTP ← الصق الرابط وأضِف ترويسة Authorization: Bearer «الرمز».')],
            [t('Cline (إضافة VS Code)'), t('MCP Servers ← Remote ← الصق الرابط وأضِف ترويسة Authorization: Bearer «الرمز».')],
            ['Zed', t('في settings.json ضمن context_servers أضِف: {"source":"custom","url":"الرابط","headers":{"Authorization":"Bearer الرمز"}}.')],
            ['Raycast', t('Settings ← AI ← Model Context Protocol ← أضف خادمًا بالرابط والرمز (Bearer).')],
            ['n8n', t('عقدة MCP Client ← نوع الاتصال Streamable HTTP ← ضع الرابط وترويسة Authorization: Bearer «الرمز».')],
          ]; ?>
        <div class="cax-apps adx-apps" id="cax-apps" role="tablist" aria-label="<?= e(t('اختر تطبيقك')) ?>"><?php foreach ($APPS as $i => $row): ?><button type="button" role="tab" id="cax-t<?= $i ?>" aria-controls="cax-p<?= $i ?>" aria-selected="<?= $i ? 'false' : 'true' ?>" tabindex="<?= $i ? '-1' : '0' ?>" class="<?= $i ? '' : 'on' ?>" data-a="<?= $i ?>"><span aria-hidden="true"><?= e(mb_strtoupper(mb_substr($row[0], 0, 1))) ?></span><?= e($row[0]) ?></button><?php endforeach; ?></div>
        <?php $TK = $newToken ?: 'YOUR_TOKEN'; $HD = ['Authorization' => 'Bearer ' . $TK]; $js = function (array $a) { return json_encode($a, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES); }; // لكل تطبيق صيغته: المفاتيح تختلف بينها
          $mcpT = $mcpUrl . (strpos($mcpUrl, '?') === false ? '?' : '&') . 'token=' . $TK; $SNIP = [0 => $mcpT, 1 => $mcpUrl . "\nAuthorization: Bearer " . $TK, 4 => $js(['mcpServers' => [$SN => ['serverUrl' => $mcpUrl, 'headers' => $HD]]]), 5 => $js(['servers' => [$SN => ['type' => 'http', 'url' => $mcpUrl, 'headers' => $HD]]]),
          6 => $js(['mcpServers' => [$SN => ['type' => 'streamableHttp', 'url' => $mcpUrl, 'headers' => $HD]]]), 9 => $mcpUrl . "\nAuthorization: Bearer " . $TK, 2 => 'claude mcp add --transport http ' . $SN . ' "' . $mcpUrl . '" --header "Authorization: Bearer ' . $TK . '"',
          7 => json_encode(['context_servers' => [$SN => ['source' => 'custom', 'url' => $mcpUrl, 'headers' => ['Authorization' => 'Bearer ' . $TK]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)];
          $SNIPD = json_encode(['mcpServers' => [$SN => ['url' => $mcpUrl, 'headers' => ['Authorization' => 'Bearer ' . $TK]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES); ?>
        <?php foreach ($APPS as $i => $row): $sn = $SNIP[$i] ?? $SNIPD; ?><div class="cax-how" role="tabpanel" id="cax-p<?= $i ?>" aria-labelledby="cax-t<?= $i ?>" data-ah="<?= $i ?>" <?= $i ? 'hidden' : '' ?>><p dir="auto"><?= e($row[1]) ?></p>
          <div class="cax-code"><button type="button" class="cax-cpb" data-cp="next"><?= e(t('نسخ')) ?></button><pre dir="ltr"><?= e($sn) ?></pre></div></div><?php endforeach; ?>
        
      </div>

      <div class="card p-5 cax-step">
        <?= $step(3, t('استخدمه من داخل المحادثة')) ?>
        <p class="text-sm text-ink-600 mb-2"><?= e(t('اكتب للمساعد بالعربية أو الإنجليزية. اضغط أي مثال لنسخه:')) ?></p>
        <div class="cax-prompts">
          <?php foreach ([t('ابدأ خطة محتوى عن عروض رمضان، 10 منشورات'), t('اعرض مخزون المحتوى الجاهز وجدوله على الأسبوع القادم'), t('ما أداء منشوراتي في آخر 30 يومًا، وماذا أحسّن؟'), t('اعرض العملاء المتأخرين في المتابعة اليوم'), t('ما المنافسات الجديدة المناسبة لشركتنا؟'), t('من فاز بأكبر عقود هذا الشهر؟'), t('رد على الرسائل التي تنتظر ردًا'), t('أنشئ مسودة حملة إعلانية على لينكدإن لمدراء التقنية')] as $pr): ?>
          <button type="button" class="cax-pr" data-cp-text="<?= e($pr) ?>" aria-label="<?= e(t('نسخ المثال: %s', $pr)) ?>"><span aria-hidden="true">“</span><?= e($pr) ?></button>
          <?php endforeach; ?>
        </div>
        <?php $CAT = [[t('المحتوى'), 'layers', '/content|media|knowledge|company_brief|plan/'], [t('النشر والجدولة'), 'calendar', '/schedule|publish|posts|social_accounts|delete_post/'], [t('العملاء والمبيعات'), 'users', '/crm_/'], [t('المنافسات والترسيات'), 'trophy', '/tender/'], [t('الرسائل والتعليقات'), 'chat', '/conversation|message|comment|attachment|transcribe/'], [t('الإعلانات'), 'megaphone', '/ad_/'], [t('التحليلات'), 'chart', '/analytics|performance/']];
          $tools = function_exists('mcp_tools') ? array_column(mcp_tools(), 'name') : []; ?>
        <div class="cax-caps"><b><?= e(t('ما يستطيع المساعد فعله')) ?> <em><?= e(t('%s أداة', count($tools))) ?></em></b>
          <div><?php foreach ($CAT as [$cl, $ci, $rx]): $n = count(array_filter($tools, function ($x) use ($rx) { return preg_match($rx, $x); })); if (!$n) continue; ?>
            <span class="cax-cap"><?= ui_icon($ci, 'w-4 h-4') ?><?= e($cl) ?><em><?= $n ?></em></span><?php endforeach; ?></div></div>
      </div>
    </div>

    </div><div class="cax-side">
    <div class="card p-5">
      <div class="flex items-center gap-3 mb-3"><h2 class="font-bold text-ink-900 flex-1"><?= e(t('رموز الوصول')) ?></h2>
        <?php $nMine = count(array_filter($tokens, function ($x) use ($myId) { return (int)$x['user_id'] === $myId; })); if (!$imp && ($isOwner ? $tokens : $nMine)): ?><form method="post" data-no-ajax data-confirm="<?= e($isOwner ? t('حذف كل رموز الشركة (%s)؟ يتوقف كل تطبيق مربوط بها فورًا، ومنها رموز بقية الأعضاء، ولا يمكن التراجع.', count($tokens)) : t('حذف كل رموزك (%s)؟ يتوقف كل تطبيق مربوط بها فورًا، ولا يمكن التراجع.', $nMine)) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete_all"><button class="btn-ghost text-red-700"><?= e($isOwner ? t('حذف كل الرموز') : t('حذف رموزي')) ?></button></form><?php endif; ?>
      </div>
      <?php if (!$tokens): ?><p class="text-sm text-ink-500"><?= e(t('لا توجد رموز بعد.')) ?></p><?php else: ?>
      <?php $scopeLbl = $SC; $roles = []; $sameN = array_count_values(array_map('strval', array_column($tokens, 'name'))); ?>
      <div class="divide-y divide-ink-100">
        <?php foreach ($tokens as $tk): $sid = (int)$tk['id']; $cur = isset($scopeLbl[$tk['scopes']]) ? $tk['scopes'] : 'read'; $mine = (int)$tk['user_id'] === $myId;
          $tu = (int)$tk['user_id']; $role0 = $tu ? (array_key_exists($tu, $roles) ? $roles[$tu] : ($roles[$tu] = mcp_user_role((int)ws('id'), $tu))) : 'owner'; $eff = $role0 === null ? null : mcp_cap_scope((int)ws('id'), $role0, $cur); $canT = !$imp && ($mine || $isOwner); ?>
        <div class="cax-tk">
          <span class="cax-tki <?= $tk['last_used_at'] ? 'on' : '' ?>"><?= ui_icon('key', 'w-4 h-4') ?></span>
          <div class="flex-1 min-w-0"><b class="block truncate text-ink-900"><?= e($tk['name']) ?></b>
            <span class="text-xs text-ink-500"><span class="cax-scb s-<?= e($cur) ?>"><?= e($scopeLbl[$cur]) ?></span> <?= e($mine ? t('رمزك') : ($tk['user_name'] ?: t('عضو سابق'))) ?> · <?= e($tk['last_used_at'] ? t('آخر استخدام %s', $when($tk['last_used_at'])) : t('لم يُستخدم')) ?><?php if (strtotime(($tk['last_used_at'] ?: ($tk['created_at'] ?: 'now')) . ' UTC') < time() - 30 * 86400): ?><span class="block text-amber-700"><?= e(t('لم يُستخدم منذ أكثر من 30 يومًا. إن لم تعد تحتاجه فاحذفه.')) ?></span><?php endif; ?><?php if (($sameN[$tk['name']] ?? 0) > 1): // رمزان بالاسم نفسه: التاريخ يميّزهما ?> · <?= e(t('أُنشئ')) ?> <bdi><?= e($when($tk['created_at'] ?? '')) ?></bdi><?php endif; ?></span>
            <?php if ((int)$tk['dead']): ?><span class="block text-xs text-red-700"><?= e(t('لا يعمل: انتهت مدته. أعد إصداره أو احذفه.')) ?></span><?php elseif ($eff === null): ?><span class="block text-xs text-red-700"><?= e(t('لا يعمل: صاحبه لم يعد عضوًا في الشركة.')) ?></span><?php elseif ($eff !== $cur): ?><span class="block text-xs text-amber-700"><?= e(t('يعمل الآن بصلاحية «%s» فقط، بحسب دور صاحبه.', $SC[$eff])) ?></span><?php endif; ?></div>
          <?php if ($canT): ?><button type="button" class="btn-ghost" data-dlg="tkd-<?= $sid ?>" aria-label="<?= e(t('إدارة الرمز %s', $tk['name'])) ?>"><?= e(t('إدارة')) ?></button><?php endif; ?>
        </div>
        <?php if ($canT): ?><dialog id="tkd-<?= $sid ?>" class="wsx-dlg" aria-labelledby="tkh-<?= $sid ?>">
          <div class="flex items-center gap-2 px-5 py-3.5 border-b border-ink-100"><b class="flex-1 truncate" id="tkh-<?= $sid ?>"><?= e($tk['name']) ?></b>
            <button type="button" class="text-ink-600 hover:text-ink-900 w-10 h-10 rounded-lg grid place-items-center text-xl leading-none" data-x aria-label="<?= e(t('إغلاق')) ?>">×</button></div>
          <div class="p-5 space-y-4 text-sm">
            <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
              <dt class="text-ink-500"><?= e(t('الصلاحية الحالية')) ?></dt><dd class="text-ink-800"><?= e($scopeLbl[$cur]) ?></dd>
              <dt class="text-ink-500"><?= e(t('أُنشئ')) ?></dt><dd class="text-ink-800" dir="ltr"><?= e($when($tk['created_at'] ?? '')) ?></dd>
              <dt class="text-ink-500"><?= e(t('آخر استخدام')) ?></dt><dd class="text-ink-800" dir="ltr"><?= e($tk['last_used_at'] ? $when($tk['last_used_at']) : t('لم يُستخدم')) ?></dd>
              <dt class="text-ink-500"><?= e(t('ينتهي')) ?></dt><dd class="text-ink-800" dir="ltr"><?= e($tk['expires_at'] ? $when($tk['expires_at']) : t('بلا انتهاء')) ?></dd>
            </dl>
            <form method="post" data-no-ajax data-scope-f data-cur="<?= e($cur) ?>" class="space-y-2 pt-2 border-t border-ink-100"><?= csrf_field() ?><input type="hidden" name="action" value="scope"><input type="hidden" name="id" value="<?= $sid ?>">
              <label class="block"><span class="text-xs text-ink-500"><?= e(t('تغيير الصلاحية')) ?></span>
                <select name="scope" class="input !mt-1">
                  <?php foreach ($SC as $sv => $sl): $okS = $mine ? mcp_scope_allows($maxScope, $sv) : mcp_scope_allows($cur, $sv); if (!$okS && $sv !== $cur) continue; ?><option value="<?= $sv ?>" <?= $cur === $sv ? 'selected' : '' ?>><?= e($sl) ?></option><?php endforeach; ?>
                </select></label>
              <?php if (!$mine): ?><p class="text-xs text-ink-500"><?= e(t('رمز عضو آخر: يمكنك خفض صلاحيته أو حذفه.')) ?></p><?php endif; ?>
              <button class="btn-primary w-full"><?= e(t('حفظ الصلاحية')) ?></button>
            </form>
            <?php if ($mine): ?><form method="post" data-no-ajax data-confirm="<?= e(t('إعادة إصدار الرمز؟ يتوقف الرمز الحالي فورًا، وستحتاج إلى تحديثه في تطبيقك.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="regen"><input type="hidden" name="id" value="<?= $sid ?>">
              <button class="btn-ghost w-full"><?= e(t('إعادة إصدار الرمز')) ?></button></form><?php endif; ?>
            <form method="post" data-no-ajax data-confirm="<?= e(t('حذف الرمز؟ يتوقف كل اتصال يستخدمه.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $sid ?>">
              <button class="btn-ghost w-full text-red-700"><?= e(t('حذف الرمز')) ?></button></form>
          </div>
        </dialog><?php endif; ?>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <div class="card p-5">
      <h2 class="font-bold text-ink-900"><?= e(t('سجل عمليات المساعد')) ?></h2>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('يُسجَّل هنا ما يغيّر البيانات فقط، مثل النشر والتعديل والحذف. القراءة لا تُسجَّل.')) ?></p>
      <?php if (!$recent): ?><p class="text-sm text-ink-500"><?= e(t('لا توجد عمليات بعد.')) ?></p><?php else: ?>
      <div class="divide-y divide-ink-100 text-sm">
        <?php foreach ($recent as $ac): [$stL, $stC] = ['done' => [t('نُفذت'), 'text-lime-700'], 'pending' => [t('بانتظار موافقتك'), 'text-amber-700'], 'approved' => [t('جارٍ التنفيذ'), 'text-amber-700'], 'rejected' => [t('رُفضت'), 'text-ink-500'], 'failed' => [t('فشلت'), 'text-red-700']][$ac['status']] ?? [(string)$ac['status'], 'text-ink-500']; ?>
        <div class="flex items-center gap-3 py-2">
                    <div class="flex-1 min-w-0"><div class="truncate text-ink-800" dir="auto"><?= e($ac['summary']) ?></div>
            <span class="text-xs text-ink-500"><b class="<?= $stC ?>"><?= e($stL) ?></b> · <?= ($ac['tk_name'] ?? '') !== '' ? '<bdi>' . e(($ac['user_name'] ? $ac['user_name'] . ', ' : '') . $ac['tk_name']) . '</bdi> · ' : '' ?><?= e($when($ac['resolved_at'] ?: ($ac['created_at'] ?? ''))) ?><?= $ac['result'] ? ' · ' . e($ac['result']) : '' ?></span></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    </div></div>
    <div class="cax-ext" id="ext">
      <span class="cax-ext-ic"><?= ui_icon('download', 'w-5 h-5') ?></span>
      <div class="flex-1 min-w-0"><h2 class="font-bold"><?= e(t('إضافة ungiz.com لمتصفح كروم')) ?> <small class="font-normal text-ink-500" dir="ltr"><?= e(EXT_VER) ?></small></h2>
        <p><?= e(t('ابحث عن بيانات التواصل المهنية من صفحة لينكدإن وأضفها إلى عملائك. وفي واتساب وMessenger وإنستجرام ترى بيانات العميل بجانب المحادثة. وعلى Facebook وX وTikTok وYouTube تحفظ المنافسين وإعلاناتهم، وتقترح الردود والأفكار. وفي أي موقع: حدّد نصًا واضغط الزر الأيمن لتلخيصه أو شرحه أو إعادة صياغته.')) ?></p>
        <ol><li><?= e(t('نزّل الملف وفك ضغطه في مجلد ثابت، ولا تنقله أو تحذفه بعد التثبيت، لأن كروم يقرأ الإضافة منه.')) ?></li><li><?= e(t('افتح chrome://extensions وفعّل «وضع المطوّر» (Developer mode).')) ?></li><li><?= e(t('اضغط «تحميل إضافة غير مضغوطة» (Load unpacked) واختر المجلد.')) ?></li><li><?= e(t('أنشئ رمزًا بصلاحية «قراءة وإعداد خطط» من هذه الصفحة، والصقه في نافذة الإضافة.')) ?></li><li><?= e(t('للتحديث: ضع محتوى الملف الجديد مكان القديم في المجلد نفسه، ثم اضغط زر إعادة التحميل على بطاقة الإضافة. لا يتغير مفتاح الربط.')) ?></li></ol></div>
      <a class="btn-primary shrink-0" href="<?= e(base_url() . '/assets/ungiz-extension.zip?v=' . asset_v('assets/ungiz-extension.zip')) ?>" download><?= ui_icon('download', 'w-4 h-4') ?><?= e(t('تنزيل الإضافة')) ?></a>
      <a class="link text-sm shrink-0" href="<?= e(url('ext_privacy')) ?>" target="_blank" rel="noopener"><?= e(t('خصوصية الإضافة')) ?></a>
    </div>
    <section class="card" id="ext-up" aria-labelledby="h"><h2 id="h" class="font-bold"></h2><p id="p" class="text-sm"></p><div id="b"></div><p id="s" role="status"></p><p id="f"></p></section>
    <script src="assets/ext-up.js?v=<?= asset_v('assets/ext-up.js') ?>"></script>
    <script>
    (function () {
      var L = <?= json_encode(['ok' => t('نُسخ'), 'no' => t('تعذر النسخ التلقائي. حدّد النص وانسخه يدويًا.'), 'admT' => t('صلاحية إدارة كاملة'), 'admNew' => t('إنشاء الرمز'), 'admSave' => t('حفظ الصلاحية'), 'adm' => t('هذا الرمز سيطلق إعلانات بمصروف فعلي ويحذف المنشورات دون موافقة. هل تتابع؟')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
      function copy(txt, el) {
        function bad() { toast(L.no, 'error'); if (el) { var r = document.createRange(); r.selectNodeContents(el); var s = getSelection(); s.removeAllRanges(); s.addRange(r); } }
        if (!navigator.clipboard) { var t = document.createElement('textarea'), y = false; t.value = txt; t.style.position = 'fixed'; document.body.appendChild(t); t.select(); try { y = document.execCommand('copy'); } catch (e) {} t.remove(); return y ? toast(L.ok) : bad(); }
        navigator.clipboard.writeText(txt).then(function () { toast(L.ok); }, bad);
      }
      document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-cp],[data-cp-text],[data-dlg],[data-x]'); if (!b) return;
        if (b.dataset.cpText) return copy(b.dataset.cpText, b);
        if (b.dataset.cp) { var el = b.dataset.cp === 'next' ? b.nextElementSibling : document.querySelector(b.dataset.cp); return copy(el.textContent, el); }
        if (b.dataset.dlg) return document.getElementById(b.dataset.dlg).showModal();
        var d = b.closest('dialog'); if (d) d.close();
      });
      document.querySelectorAll('dialog[id^=tkd-]').forEach(function (d) { d.addEventListener('mousedown', function (e) { if (e.target === d) d.close(); }); });
      var s = document.getElementById('ca-scope'), w = document.getElementById('ca-warn');
      if (s) s.addEventListener('change', function (e) { w.classList.toggle('hidden', e.target.value !== 'admin'); });
      function isNew(f) { return f.elements.scope.value === 'admin'; }
      function ask(f, need) { f.addEventListener('submit', function (e) { if (need(f) && window.fxGate && !fxGate(e, L.adm, { danger: true, title: L.admT, ok: need === isNew ? L.admNew : L.admSave })) e.preventDefault(); }); }
      var nf = document.getElementById('ca-new'); if (nf) ask(nf, isNew);
      document.querySelectorAll('[data-scope-f]').forEach(function (f) { ask(f, function (x) { return x.elements.scope.value === 'admin' && x.dataset.cur !== 'admin'; }); });
      var g = document.getElementById('cax-apps'), tabs = [].slice.call(g.querySelectorAll('[role=tab]'));
      function pick(b, focus) { tabs.forEach(function (x) { var on = x === b; x.classList.toggle('on', on); x.setAttribute('aria-selected', on ? 'true' : 'false'); x.tabIndex = on ? 0 : -1; document.getElementById(x.getAttribute('aria-controls')).hidden = !on; }); if (focus) b.focus(); }
      g.addEventListener('click', function (e) { var b = e.target.closest('[role=tab]'); if (b) pick(b); });
      g.addEventListener('keydown', function (e) { var i = tabs.indexOf(document.activeElement), d = { ArrowRight: document.dir === 'rtl' ? -1 : 1, ArrowLeft: document.dir === 'rtl' ? 1 : -1 }[e.key]; if (i < 0 || (!d && e.key !== 'Home' && e.key !== 'End')) return; e.preventDefault(); pick(e.key === 'Home' ? tabs[0] : e.key === 'End' ? tabs[tabs.length - 1] : tabs[(i + d + tabs.length) % tabs.length], true); });
    })();
    </script>
<?php }, ['hideTitle' => true]);
