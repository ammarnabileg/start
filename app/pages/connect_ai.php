<?php
/** ربط المساعد الخارجي: ChatGPT / Claude بالمنصة عبر MCP (توكنات وتعليمات). */
$wid = (int)ws('id');
// التوكن الجديد بيتخزّن في الجلسة لمرة واحدة ويُقرأ بعد الـredirect (PRG)، فبيظهر مع رسالة النجاح بثبات
// (قبل كده كان متغير محلي بيضيع لو حصل أي redirect/تحديث، فالرسالة تظهر من غير التوكن)
$newToken = $_SESSION['mcp_new_token'] ?? null; unset($_SESSION['mcp_new_token']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $a = (string)($_POST['action'] ?? '');
    if ($a === 'create') {
        $sc = in_array($_POST['scope'] ?? '', ['read', 'write', 'publish', 'admin'], true) ? $_POST['scope'] : 'read';
        $_SESSION['mcp_new_token'] = mcp_token_create($wid, (int)(current_user()['id'] ?? 0), (string)($_POST['name'] ?? ''), $sc);
        flash('success', t('أُنشئ توكن جديد. انسخه الآن، فلن يظهر مرة أخرى.'));
        redirect(url('connect_ai'));
    } elseif ($a === 'delete') {
        mcp_token_delete($wid, (int)($_POST['id'] ?? 0));
        flash('success', t('حُذف التوكن.'));
        redirect(url('connect_ai'));
    } elseif ($a === 'delete_all') {
        $n = mcp_tokens_delete_all($wid);
        flash('success', t('حُذفت كل التوكنات (%s). سيتوقف أي اتصال قائم فورًا.', $n));
        redirect(url('connect_ai'));
    } elseif ($a === 'scope') {
        $sc = in_array($_POST['scope'] ?? '', ['read', 'write', 'publish', 'admin'], true) ? $_POST['scope'] : 'read';
        mcp_token_set_scope($wid, (int)($_POST['id'] ?? 0), $sc);
        flash('success', t('تم تغيير صلاحية التوكن.'));
        redirect(url('connect_ai'));
    } elseif ($a === 'regen') {
        $t = mcp_token_regen($wid, (int)($_POST['id'] ?? 0));
        if ($t !== '') { $_SESSION['mcp_new_token'] = $t; flash('success', t('أُعيد توليد التوكن. انسخه الآن، فلن يظهر مرة أخرى؛ والتوكن القديم بطل فورًا.')); }
        else flash('error', t('التوكن غير موجود.'));
        redirect(url('connect_ai'));
    }
}
$recent = mcp_actions_recent($wid, 12);
$tokens = mcp_tokens_list($wid);
$mcpUrl = base_url() . '/index.php?p=mcp';

render(t('المساعد الخارجي'), 'connect_ai', function () use ($tokens, $mcpUrl, $newToken, $recent) {
    $step = function (int $n, string $title) { return '<div class="flex items-center gap-2 mb-3"><span class="w-7 h-7 rounded-full bg-brand-600 text-[#fff] grid place-items-center text-sm font-bold shrink-0">' . $n . '</span><b class="text-ink-900">' . e($title) . '</b></div>'; };
    ?>
    <?php $lastU = ''; foreach ($tokens as $tk0) if ($tk0['last_used_at'] && $tk0['last_used_at'] > $lastU) $lastU = (string)$tk0['last_used_at']; ?>
    <div class="cax-ext">
      <span class="cax-ext-ic"><?= ui_icon('download', 'w-5 h-5') ?></span>
      <div class="flex-1 min-w-0"><b><?= e(t('إضافة AIPush لمتصفح كروم')) ?></b>
        <p><?= e(t('اكشف إيميل ورقم أي شخص من صفحته على لينكدإن وأضفه لعملائك، وأضف الشركات كمستهدفة أو موردين أو منافسين بضغطة.')) ?></p>
        <ol><li><?= e(t('نزّل الملف وفك ضغطه في مجلد.')) ?></li><li><?= e(t('افتح chrome://extensions وفعّل «وضع المطوّر» (Developer mode).')) ?></li><li><?= e(t('اضغط «تحميل إضافة غير مضغوطة» (Load unpacked) واختر المجلد.')) ?></li><li><?= e(t('أنشئ مفتاحًا جديدًا بالأسفل بصلاحية «قراءة وتعديل»، والصقه في نافذة الإضافة.')) ?></li></ol></div>
      <a class="btn-primary shrink-0" href="<?= e(base_url() . '/assets/aipush-extension.zip?v=' . asset_v('assets/aipush-extension.zip')) ?>" download><?= ui_icon('download', 'w-4 h-4') ?><?= e(t('تنزيل الإضافة')) ?></a>
    </div>
    <div class="cax-hero">
      <span class="cax-ic"><?= ui_icon('spark', 'w-6 h-6') ?></span>
      <div class="flex-1 min-w-0"><h2><?= e(t('اربط مساعدك الذكي بالمنصة')) ?></h2>
    <p class="cax-sub"><?= e(t('اربط ChatGPT أو Claude بمنصتك فيدير العمل من داخل المحادثة: يقرأ حساباتك ومنشوراتك ومخزون المحتوى، ويبدأ خطط محتوى جديدة. ثلاث خطوات:')) ?></p>
        <?php $st1 = (bool)$tokens; $st2 = $lastU !== ''; $st3 = (bool)$recent; ?>
        <ol class="cax-prog"><li class="<?= $st1 ? 'ok' : 'cur' ?>"><i><?= $st1 ? '✓' : '1' ?></i><?= e(t('إنشاء توكن')) ?></li><li class="<?= $st2 ? 'ok' : ($st1 ? 'cur' : '') ?>"><i><?= $st2 ? '✓' : '2' ?></i><?= e(t('ربط التطبيق')) ?></li><li class="<?= $st3 ? 'ok' : ($st2 ? 'cur' : '') ?>"><i><?= $st3 ? '✓' : '3' ?></i><?= e(t('أول عملية')) ?></li></ol>
        <div class="cax-st"><span class="<?= $tokens ? 'on' : '' ?>"><i></i><?= e($tokens ? t('%s توكن فعّال', count($tokens)) : t('غير مربوط بعد')) ?></span><?php if ($lastU): ?><span><?= e(t('آخر استخدام: %s', $lastU)) ?></span><?php endif; ?><span><?= e(t('يدعم ChatGPT و Claude و Cursor وغيرها')) ?></span></div>
      </div>
      <div class="cax-chat" aria-hidden="true">
        <div class="cax-b u"><?= e(t('ابدأ خطة محتوى عن عروض رمضان، 10 منشورات')) ?></div>
        <div class="cax-tool"><?= ui_icon('spark', 'w-3.5 h-3.5') ?><code>create_content_plan</code><span><?= e(t('تم')) ?></span></div>
        <div class="cax-b a"><?= e(t('بدأتُ الخطة «عروض رمضان» بعشرة منشورات، وستجدها في صفحة إنشاء المحتوى خلال دقائق.')) ?></div>
      </div>
    </div>
    <div class="cax-grid"><div class="cax-steps">

    <div class="space-y-4">
      <div class="card p-5 cax-step">
        <?= $step(1, t('أنشئ توكنًا')) ?>
        <?php if ($newToken): ?>
        <div class="rounded-xl border border-brand-300 bg-brand-50/60 p-3 mb-4">
          <b class="text-ink-900 block mb-1 text-sm"><?= e(t('هذا توكنك. انسخه الآن، فلن يظهر مرة أخرى:')) ?></b>
          <div class="flex gap-2 items-center"><code id="newtok" class="flex-1 text-xs bg-white border border-ink-200 rounded-lg p-2 overflow-x-auto" dir="ltr"><?= e($newToken) ?></code>
            <button type="button" class="btn-ghost !py-1.5" onclick="navigator.clipboard.writeText(document.getElementById('newtok').textContent);this.textContent='✓'"><?= e(t('نسخ')) ?></button></div>
        </div>
        <?php endif; ?>
        <form method="post" data-no-ajax class="space-y-3">
          <?= csrf_field() ?><input type="hidden" name="action" value="create">
          <label class="block"><span class="label"><?= e(t('اسم للتمييز')) ?></span><input name="name" class="input" placeholder="<?= e(t('مثال: ChatGPT الخاص بي')) ?>" maxlength="120"></label>
          <label class="block"><span class="label"><?= e(t('الصلاحية')) ?></span>
<span class="cax-scopes" id="ca-scope">
              <?php foreach ([['read', t('قراءة فقط'), t('الأكثر أمانًا: يعرض البيانات دون تغيير')], ['write', t('قراءة وخطط'), t('يبدأ خطط المحتوى')], ['publish', t('نشر'), t('ينشر ويجدول مباشرة')], ['admin', t('مدير'), t('كل شيء مع صرف الإعلانات والحذف')]] as $i => [$v, $l, $d]): ?>
              <label class="cax-sc <?= $v === 'admin' ? 'danger' : '' ?>"><input type="radio" name="scope" value="<?= $v ?>" <?= $i === 0 ? 'checked' : '' ?>><b><?= e($l) ?></b><small><?= e($d) ?></small></label>
              <?php endforeach; ?></span></label>
          <p id="ca-warn" class="text-[11px] text-red-700 hidden"><?= e(t('تنبيه: توكن «مدير» يطلق حملات إعلانية بمصروف فعلي، ويحذف منشورات وخططًا، مباشرةً ودون موافقة. أنشئه عند الحاجة فقط، واحذفه إذا تسرّب. تُسجَّل كل عملية في الأسفل.')) ?></p>
          <div><button class="btn-primary"><?= e(t('أنشئ التوكن')) ?></button></div>
        </form>
        <script>(function(){var s=document.getElementById('ca-scope'),w=document.getElementById('ca-warn');if(s&&w)s.addEventListener('change',function(e){w.classList.toggle('hidden',e.target.value!=='admin');});})();</script>
      </div>

      <div class="card p-5 cax-step">
        <?= $step(2, t('أضِف الرابط في تطبيقك')) ?>
        <div class="flex gap-2 items-center mb-2"><code id="mcpurl" class="flex-1 text-xs bg-ink-50 border border-ink-200 rounded-lg p-2 overflow-x-auto" dir="ltr"><?= e($mcpUrl) ?></code>
          <button type="button" class="btn-ghost !py-1.5" onclick="navigator.clipboard.writeText(document.getElementById('mcpurl').textContent);this.textContent='✓'"><?= e(t('نسخ')) ?></button></div>
        <p class="text-[11px] text-ink-400 mb-3"><?= e(t('القاعدة واحدة في كل التطبيقات: الصق الرابط أعلاه، وأضِف ترويسة مصادقة: Authorization بقيمة «Bearer» ثم مسافة ثم التوكن. التطبيقات التي تدعم MCP عبر رابط (Streamable HTTP):')) ?></p>
        <?php $APPS = [
            ['ChatGPT', t('الإعدادات ← Connectors ← Add custom MCP server. ChatGPT يوفّر «OAuth or no authentication» فقط (لا توجد خانة Bearer)، فضع التوكن في الرابط: في خانة Server URL الصق الرابط أعلاه وأضِف في آخره «&token=التوكن»، وسيب Authentication على «No authentication».')],
            ['Claude', t('الإعدادات ← Connectors ← Add custom connector، الصق الرابط، والتوكن بصيغة Bearer.')],
            [t('Claude Code (الطرفية)'), t('نفّذ: claude mcp add --transport http watad «الرابط» --header "Authorization: Bearer «التوكن»".')],
            ['Cursor', t('Settings ← MCP ← Add new server، النوع HTTP، الصق الرابط وأضِف ترويسة Authorization: Bearer «التوكن».')],
            ['Windsurf', t('Settings ← Cascade ← MCP Servers ← أضف خادمًا بالرابط وترويسة Authorization: Bearer «التوكن».')],
            [t('VS Code (Copilot)'), t('لوحة الأوامر ← «MCP: Add Server» ← HTTP ← الصق الرابط وأضِف ترويسة Authorization: Bearer «التوكن».')],
            [t('Cline (إضافة VS Code)'), t('MCP Servers ← Remote ← الصق الرابط وأضِف ترويسة Authorization: Bearer «التوكن».')],
            ['Zed', t('في settings.json ضمن context_servers أضِف: {"source":"custom","url":"الرابط","headers":{"Authorization":"Bearer التوكن"}}.')],
            ['Raycast', t('Settings ← AI ← Model Context Protocol ← أضف خادمًا بالرابط والتوكن (Bearer).')],
            ['n8n', t('عقدة MCP Client ← نوع الاتصال Streamable HTTP ← ضع الرابط وترويسة Authorization: Bearer «التوكن».')],
          ]; ?>
        <div class="cax-apps" id="cax-apps"><?php foreach ($APPS as $i => $row): ?><button type="button" class="<?= $i ? '' : 'on' ?>" data-a="<?= $i ?>"><span><?= e(mb_strtoupper(mb_substr($row[0], 0, 1))) ?></span><?= e($row[0]) ?></button><?php endforeach; ?></div>
        <?php $TK = $newToken ?: 'YOUR_TOKEN'; $SNIP = [0 => $mcpUrl . '&token=' . $TK, 2 => 'claude mcp add --transport http watad "' . $mcpUrl . '" --header "Authorization: Bearer ' . $TK . '"',
          7 => json_encode(['context_servers' => ['watad' => ['source' => 'custom', 'url' => $mcpUrl, 'headers' => ['Authorization' => 'Bearer ' . $TK]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)];
          $SNIPD = json_encode(['mcpServers' => ['watad' => ['url' => $mcpUrl, 'headers' => ['Authorization' => 'Bearer ' . $TK]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES); ?>
        <?php foreach ($APPS as $i => $row): $sn = $SNIP[$i] ?? $SNIPD; ?><div class="cax-how" data-ah="<?= $i ?>" <?= $i ? 'hidden' : '' ?>><p dir="auto"><?= e($row[1]) ?></p>
          <div class="cax-code"><button type="button" onclick="navigator.clipboard.writeText(this.nextElementSibling.textContent);this.textContent='✓'"><?= e(t('نسخ')) ?></button><pre dir="ltr"><?= e($sn) ?></pre></div></div><?php endforeach; ?>
        <script>(function(){var g=document.getElementById('cax-apps');g.addEventListener('click',function(e){var b=e.target.closest('[data-a]');if(!b)return;g.querySelectorAll('button').forEach(function(x){x.classList.toggle('on',x===b);});document.querySelectorAll('[data-ah]').forEach(function(h){h.hidden=h.dataset.ah!==b.dataset.a;});});})();</script>
      </div>

      <div class="card p-5 cax-step">
        <?= $step(3, t('استخدمه من داخل المحادثة')) ?>
        <p class="text-sm text-ink-600 mb-2"><?= e(t('اكتب للمساعد بالعربية أو الإنجليزية. اضغط أي مثال لنسخه:')) ?></p>
        <div class="cax-prompts">
          <?php foreach ([t('ابدأ خطة محتوى عن عروض رمضان، 10 منشورات'), t('اعرض مخزون المحتوى الجاهز وجدوله على الأسبوع القادم'), t('ما أداء منشوراتي في آخر 30 يومًا، وماذا أحسّن؟'), t('اعرض العملاء المتأخرين في المتابعة اليوم'), t('ما المنافسات الجديدة المناسبة لشركتنا؟'), t('من فاز بأكبر عقود هذا الشهر؟'), t('رد على الرسائل التي تنتظر ردًا'), t('أنشئ مسودة حملة إعلانية على لينكدإن لمدراء التقنية')] as $pr): ?>
          <button type="button" class="cax-pr" data-pr="<?= e($pr) ?>"><span>“</span><?= e($pr) ?></button>
          <?php endforeach; ?>
        </div>
        <?php $CAT = [[t('المحتوى'), 'layers', '/content|media|knowledge|company_brief|plan/'], [t('النشر والجدولة'), 'calendar', '/schedule|publish|posts|social_accounts|delete_post/'], [t('العملاء والمبيعات'), 'users', '/crm_/'], [t('المنافسات والترسيات'), 'trophy', '/tender/'], [t('الرسائل والتعليقات'), 'chat', '/conversation|message|comment|attachment|transcribe/'], [t('الإعلانات'), 'megaphone', '/ad_/'], [t('التحليلات'), 'chart', '/analytics|performance/']];
          $tools = function_exists('mcp_tools') ? array_column(mcp_tools(), 'name') : []; ?>
        <div class="cax-caps"><b><?= e(t('ما يستطيع المساعد فعله')) ?> <em><?= e(t('%s أداة', count($tools))) ?></em></b>
          <div><?php foreach ($CAT as [$cl, $ci, $rx]): $n = count(array_filter($tools, function ($x) use ($rx) { return preg_match($rx, $x); })); if (!$n) continue; ?>
            <span class="cax-cap"><?= ui_icon($ci, 'w-4 h-4') ?><?= e($cl) ?><em><?= $n ?></em></span><?php endforeach; ?></div></div>
        <script>document.querySelectorAll('.cax-pr').forEach(function(b){b.addEventListener('click',function(){navigator.clipboard&&navigator.clipboard.writeText(b.dataset.pr);b.classList.add('ok');setTimeout(function(){b.classList.remove('ok');},1200);window.fxToast&&fxToast(<?= json_encode(t('نُسخ المثال'), JSON_UNESCAPED_UNICODE) ?>,'success');});});</script>
      </div>
    </div>

    </div><div class="cax-side">
    <div class="card p-5">
      <div class="flex items-center gap-3 mb-3"><b class="text-ink-900 flex-1"><?= e(t('التوكنات')) ?></b>
        <?php if ($tokens): ?><form method="post" data-no-ajax onsubmit="return confirm('<?= e(t('حذف كل التوكنات؟ سيتوقف أي اتصال مع ChatGPT أو Claude فورًا، ولا يمكن التراجع.')) ?>')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_all"><button class="btn-ghost !py-1.5 text-red-600"><?= e(t('امسح كل التوكنات')) ?></button></form><?php endif; ?>
      </div>
      <?php if (!$tokens): ?><p class="text-sm text-ink-500"><?= e(t('لا توجد توكنات بعد.')) ?></p><?php else: ?>
      <?php $scopeLbl = ['read' => t('قراءة فقط'), 'write' => t('قراءة + كتابة'), 'publish' => t('نشر مباشر'), 'admin' => t('مدير (كامل)')]; ?>
      <div class="divide-y divide-ink-100">
        <?php foreach ($tokens as $tk): $sid = (int)$tk['id']; $cur = isset($scopeLbl[$tk['scopes']]) ? $tk['scopes'] : 'read'; ?>
        <div class="cax-tk">
          <span class="cax-tki <?= $tk['last_used_at'] ? 'on' : '' ?>"><?= ui_icon('key', 'w-4 h-4') ?></span>
          <div class="flex-1 min-w-0"><b class="block truncate text-ink-900"><?= e($tk['name']) ?></b>
            <span class="text-xs text-ink-500"><span class="cax-scb s-<?= e($cur) ?>"><?= e($scopeLbl[$cur]) ?></span> <?= e($tk['last_used_at'] ? t('آخر استخدام %s', substr((string)$tk['last_used_at'], 0, 16)) : t('لم يُستخدم')) ?></span></div>
          <button type="button" class="btn-ghost !py-1" onclick="document.getElementById('tkd-<?= $sid ?>').showModal()"><?= e(t('تفاصيل')) ?></button>
        </div>
        <dialog id="tkd-<?= $sid ?>" class="w-[min(460px,94vw)] p-0 rounded-2xl border border-ink-200 bg-white text-ink-900 shadow-2xl backdrop:bg-black/30">
          <div class="flex items-center gap-2 px-5 py-3.5 border-b border-ink-100"><b class="flex-1 truncate"><?= e($tk['name']) ?></b>
            <button type="button" class="text-ink-400 hover:text-ink-700 w-8 h-8 rounded-lg grid place-items-center text-xl leading-none" onclick="this.closest('dialog').close()" aria-label="<?= e(t('إغلاق')) ?>">×</button></div>
          <div class="p-5 space-y-4 text-sm">
            <dl class="grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-xs">
              <dt class="text-ink-500"><?= e(t('الصلاحية الحالية')) ?></dt><dd class="text-ink-800"><?= e($scopeLbl[$cur]) ?></dd>
              <dt class="text-ink-500"><?= e(t('أُنشئ')) ?></dt><dd class="text-ink-800" dir="ltr"><?= e((string)($tk['created_at'] ?? '')) ?></dd>
              <dt class="text-ink-500"><?= e(t('آخر استخدام')) ?></dt><dd class="text-ink-800" dir="ltr"><?= e($tk['last_used_at'] ? (string)$tk['last_used_at'] : t('لم يُستخدم')) ?></dd>
            </dl>
            <form method="post" data-no-ajax class="space-y-2 pt-2 border-t border-ink-100"><?= csrf_field() ?><input type="hidden" name="action" value="scope"><input type="hidden" name="id" value="<?= $sid ?>">
              <label class="block"><span class="text-xs text-ink-500"><?= e(t('تغيير الصلاحية')) ?></span>
                <select name="scope" class="input !mt-1">
                  <option value="read" <?= $cur === 'read' ? 'selected' : '' ?>><?= e(t('قراءة فقط (الأكثر أمانًا)')) ?></option>
                  <option value="write" <?= $cur === 'write' ? 'selected' : '' ?>><?= e(t('قراءة وبدء خطط المحتوى')) ?></option>
                  <option value="publish" <?= $cur === 'publish' ? 'selected' : '' ?>><?= e(t('نشر: قراءة وخطط ونشر وجدولة مباشرة')) ?></option>
                  <option value="admin" <?= $cur === 'admin' ? 'selected' : '' ?>><?= e(t('مدير (خطر): كل ما سبق مع صرف الإعلانات والحذف')) ?></option>
                </select></label>
              <button class="btn-primary !py-1.5 w-full"><?= e(t('حفظ الصلاحية')) ?></button>
            </form>
            <form method="post" data-no-ajax onsubmit="return confirm('<?= e(t('إعادة توليد التوكن؟ سيتوقف التوكن الحالي فورًا، وستحتاج إلى تحديث الرابط أو التوكن في تطبيقك.')) ?>')"><?= csrf_field() ?><input type="hidden" name="action" value="regen"><input type="hidden" name="id" value="<?= $sid ?>">
              <button class="btn-ghost !py-1.5 w-full"><?= e(t('إعادة توليد التوكن')) ?></button></form>
            <form method="post" data-no-ajax onsubmit="return confirm('<?= e(t('حذف التوكن؟ سيتوقف أي اتصال يستخدمه.')) ?>')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $sid ?>">
              <button class="btn-ghost !py-1.5 w-full text-red-600"><?= e(t('حذف التوكن')) ?></button></form>
          </div>
        </dialog>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <div class="card p-5">
      <b class="text-ink-900 block mb-3"><?= e(t('سجل النشر عبر المساعد')) ?></b>
      <?php if (!$recent): ?><p class="text-sm text-ink-500"><?= e(t('لا توجد عمليات بعد.')) ?></p><?php else: ?>
      <div class="divide-y divide-ink-100 text-sm">
        <?php foreach ($recent as $ac): $okA = $ac['status'] === 'done'; ?>
        <div class="flex items-center gap-3 py-2">
          <span class="<?= $okA ? 'text-lime-600' : 'text-red-600' ?>"><?= $okA ? '✓' : '✕' ?></span>
          <div class="flex-1 min-w-0"><div class="truncate text-ink-800" dir="auto"><?= e($ac['summary']) ?></div>
            <span class="text-xs text-ink-400"><?= e((string)$ac['resolved_at']) ?><?= $ac['result'] ? ' · ' . e($ac['result']) : '' ?></span></div>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    </div></div>
<?php });
