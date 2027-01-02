<?php
/** إعدادات الذكاء الاصطناعي: الموديلات والميزات والرد الذكي والاستهلاك. المحادثة نفسها في اللوحة الجانبية (ai_task). */
$wid = (int)ws('id');
unset($_SESSION['ai_chat']); // محادثات صفحة قديمة لم تعد تُعرض
$connected = ai_connection() !== null;
require_once __DIR__ . '/../views/ai_agent.php';
$tab_req = is_string($_GET['ajax'] ?? null) ? $_GET['ajax'] : '';
if (strpos($tab_req, 'agent_') === 0) {
    if ($tab_req !== 'agent_state') { http_response_code(405); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => t('طلب غير صحيح.')], JSON_UNESCAPED_UNICODE)); }
    ai_agent_ajax($tab_req);
}
if ($tab_req === 'models') { header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: private, no-store'); ai_model_rows(); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if (strpos($action, 'agent_') === 0) ai_agent_ajax($action);
    if ($action === 'ai_feature') ai_feature_post();
    if (strpos($action, 'ai_') === 0) ai_settings_post($action);
    else flash('error', t('طلب غير صحيح.'));
    redirect(ai_back());
}

render(t('الذكاء الاصطناعي'), 'assistant', function () use ($connected) {
    $wid = (int)ws('id');
    $reg = connector_registry();
    $owner = is_ws_owner(); $kpi = ai_can_usage(); $budget = ai_budget($wid);
    $spend = $kpi ? ai_month_spend($wid) : 0.0;
    $ftTotal = count(ai_presets()) + count(ai_insights()) + count(ai_special_features());
    $ftOn = $ftTotal - count(array_intersect(ai_feature_keys(), ai_disabled($wid)));
    $agent = can('inbox.reply') || $owner; $replyOn = ai_auto_enabled($wid, 'reply') && ai_feature_on('auto_reply'); // المفتاح الفعلي، لا وجود الإعدادات
    $kbEmpty = $GLOBALS['kb_empty'][$wid] = trim(ai_kb($wid)) === ''; // تقرؤه لوحة الرد الذكي في الصفحة نفسها
    $conn = $connected ? ai_connection() : null;
    $provName = $conn ? ($reg[$conn['provider']]['name'] ?? $conn['provider']) : '';
    $spaces = ['overview' => t('نظرة عامة'), 'models' => t('الموديلات والتوجيه'), 'features' => t('الميزات'), 'agent' => t('الرد الذكي'), 'usage' => t('الاستهلاك والإعدادات')];
    if (!$agent) unset($spaces['agent']);
    ?>
    <div class="ui-head">
      <div><h1><?= e(t('الذكاء الاصطناعي')) ?></h1><p><?= e(t('اختر الموديلات والميزات، وشغّل الرد الذكي، وتابع الاستهلاك.')) ?></p></div>
      <div class="flex flex-wrap gap-2">
        <?php if ($connected && can('integrations.manage')): ?><a href="<?= e(url('connectors')) ?>" class="btn-ghost border border-ink-200"><?= ui_icon('plug', 'w-4 h-4') ?><?= e(t('ربط المزودين')) ?></a><?php endif; ?>
        <?php if ($connected && ai_feature_on('assistant')): ?><button type="button" data-cp-toggle class="btn-primary"><?= ai_icon('spark', 'w-4 h-4') ?><?= e(t('افتح المحادثة')) ?></button><?php endif; ?>
      </div>
    </div>
      <div class="ui-tabs" role="tablist" aria-label="<?= e(t('أقسام الذكاء الاصطناعي')) ?>">
        <?php foreach ($spaces as $k => $lbl): ?><button type="button" role="tab" id="ait-<?= $k ?>" aria-controls="aip-<?= $k ?>" aria-selected="<?= $k === 'overview' ? 'true' : 'false' ?>" data-space="<?= $k ?>" class="ai-navbtn"><?= e($lbl) ?></button><?php endforeach; ?>
      </div>

      <div class="min-w-0">
        <!-- نظرة عامة -->
        <section data-space-panel="overview" id="aip-overview" role="tabpanel" aria-labelledby="ait-overview" class="space-y-5">
          <div class="ui-kpis">
            <button type="button" data-space="models" class="ui-kpi text-start"><b class="ax-prov"><?= $connected ? e($provName) : e(t('غير مربوط')) ?></b><span><?= e(t('المزود')) ?><?= $connected ? ' · ' . e(ai_mode() === 'manual' ? t('توجيه يدوي') : t('توجيه تلقائي')) : '' ?></span></button>
            <?php if ($kpi): ?><button type="button" data-space="usage" class="ui-kpi text-start"><b><bdi dir="ltr"><?= e(ai_money($spend)) ?></bdi></b><span><?= e(t('استهلاك الشهر')) ?><?= $budget > 0 ? ' · ' . e(t('الحد %s', "\u{2066}" . ai_money($budget) . "\u{2069}")) : '' ?></span></button><?php endif; ?>
            <button type="button" data-space="features" class="ui-kpi text-start"><b><bdi dir="ltr"><?= (int)$ftOn ?> / <?= (int)$ftTotal ?></bdi></b><span><?= e(t('الميزات المفعّلة')) ?><?= $connected ? '' : ' · ' . e(t('تعمل بعد ربط المزود')) ?></span></button>
            <?php if ($agent): ?><button type="button" data-space="agent" class="ui-kpi text-start"><b><?= e($replyOn ? t('يعمل') : t('متوقف')) ?></b><span><?= e(t('الرد الذكي')) ?></span></button><?php endif; ?>
          </div>
          <?php if ($connected && $kbEmpty): ?><div class="card p-4 flex flex-wrap items-center gap-3 border-amber-200 bg-amber-50/50"><p class="flex-1 min-w-[14rem] text-sm text-ink-700"><?= e(t('قاعدة المعرفة فارغة، فتأتي الردود عامة. أضف معلومات الشركة أولًا.')) ?></p><a class="btn-ghost border border-ink-200" href="<?= e(url('knowledge')) ?>"><?= e(t('افتح قاعدة المعرفة')) ?></a></div><?php endif; ?>
          <?php if ($kpi && $budget > 0 && $spend >= $budget): ?><div class="card p-4 border-red-200 bg-red-50 text-sm text-red-700"><?= e(t('وصلت للحد. ميزات الذكاء الاصطناعي متوقفة حتى بداية الشهر أو حتى ترفع الحد.')) ?></div><?php endif; ?>
          <?php if (!$connected): ?>
          <div class="card p-6 flex flex-col sm:flex-row items-center gap-4 text-center sm:text-start border-amber-200 bg-amber-50/50">
            <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-brand-600 via-cyan-500 to-lime-400 text-[#fff] flex items-center justify-center shrink-0"><?= ai_icon('spark', 'w-6 h-6') ?></div>
            <div class="flex-1"><h2 class="font-semibold text-ink-900"><?= e(t('ابدأ بربط مزود ذكاء اصطناعي')) ?></h2><p class="text-sm text-ink-600 mt-0.5"><?= e(t('يوفر OpenRouter وGemini استخدامًا مجانيًا. يمكنك ضبط بقية الإعدادات من هنا الآن.')) ?></p></div>
            <?php if (can('integrations.manage')): ?><a href="<?= e(url('connectors')) ?>" class="btn-primary shrink-0"><?= e(t('اربط الآن')) ?></a><?php else: ?><span class="text-xs text-ink-500 shrink-0"><?= e(t('اطلب من مالك الشركة ربط المزود.')) ?></span><?php endif; ?>
          </div>
          <?php endif; ?>
          <div>
            <h2 class="font-semibold text-ink-900 mb-3"><?= e(t('إعدادات الذكاء الاصطناعي')) ?></h2>
            <?php $kbp = page_permission('knowledge'); $mcpP = page_permission('connect_ai');
            $cards = [
              ['models', '', 'spark', t('الموديلات والتوجيه'), t('الموديل المستخدم في كل مهمة: الكتابة والردود والتحليل.'), $connected ? 'ok' : 'warn', $connected ? $provName . ' · ' . (ai_mode() === 'manual' ? t('توجيه يدوي') : t('توجيه تلقائي')) : t('بانتظار ربط مزود')],
              ['features', '', 'zap', t('الميزات'), t('شغّل ما يحتاجه فريقك، وأوقف الباقي.'), '', t('%s من %s مفعّلة', $ftOn, $ftTotal)]];
            if ($agent) $cards[] = ['agent', '', 'chat', t('الرد الذكي'), t('يرد على العملاء من معلومات شركتك، ويحوّل إلى الفريق عند الحاجة.'), $replyOn ? 'ok' : '', $replyOn ? t('يعمل') : t('متوقف')];
            if (!$kbp || can((string)$kbp)) $cards[] = ['', url('knowledge'), 'bulb', t('قاعدة المعرفة'), t('معلومات شركتك التي تعتمد عليها الكتابة والردود.'), $kbEmpty ? 'warn' : 'ok', $kbEmpty ? t('فارغة') : t('جاهزة')];
            $cards[] = ['usage', '', 'wallet', t('الاستهلاك والإعدادات'), t('حد الإنفاق الشهري وأسلوب الكتابة والتنبيهات.'), '', !$kpi ? '' : ($budget > 0 ? t('الحد %s', "\u{2066}" . ai_money($budget) . "\u{2069}") : t('بلا حد شهري'))];
            if (!$mcpP || can((string)$mcpP)) $cards[] = ['', url('connect_ai'), 'plug', t('Claude وChatGPT'), t('اربط مساعدك المفضل ببيانات شركتك.'), '', '']; ?>
            <div class="adx-cards">
              <?php foreach ($cards as [$sp, $href, $ic, $tt, $ds, $cl, $stt]): $in = '<span>' . ui_icon($ic) . e($tt) . '</span><small>' . e($ds) . '</small>' . ($stt !== '' ? '<em class="' . $cl . '">' . e($stt) . '</em>' : '');
                echo $sp !== '' ? '<button type="button" data-space="' . e($sp) . '" class="adx-card">' . $in . '</button>' : '<a href="' . e($href) . '" class="adx-card">' . $in . '</a>'; endforeach; ?>
            </div>
          </div>
        </section>

        <!-- الموديلات والتوجيه -->
        <section data-space-panel="models" id="aip-models" role="tabpanel" aria-labelledby="ait-models" class="space-y-5" hidden><?php ai_settings_render('models'); ?></section>
        <!-- الميزات -->
        <section data-space-panel="features" id="aip-features" role="tabpanel" aria-labelledby="ait-features" hidden><?php ai_features_render(); ?></section>
        <!-- الرد الذكي -->
        <?php if ($agent): ?><section data-space-panel="agent" id="aip-agent" role="tabpanel" aria-labelledby="ait-agent" hidden><?php ai_agent_render(); ?></section><?php endif; ?>
        <!-- الاستهلاك والتكاليف -->
        <section data-space-panel="usage" id="aip-usage" role="tabpanel" aria-labelledby="ait-usage" hidden><?php ai_settings_render('usage'); ?></section>
      </div>
    <script<?= csp_nz() ?>>
    (function () {
      var panels = [].slice.call(document.querySelectorAll('[data-space-panel]'));
      var navs = [].slice.call(document.querySelectorAll('.ai-navbtn'));
      function show(key, push) {
        if (!panels.some(function (p) { return p.dataset.spacePanel === key; })) key = 'overview';
        panels.forEach(function (p) { p.hidden = p.dataset.spacePanel !== key; });
        navs.forEach(function (n) { var on = n.dataset.space === key; n.setAttribute('aria-selected', on ? 'true' : 'false'); n.tabIndex = on ? 0 : -1; if (on && push) n.scrollIntoView({ block: 'nearest', inline: 'nearest' }); });
        if (push) { try { var u = new URL(location.href); if (key === 'overview') u.searchParams.delete('tab'); else u.searchParams.set('tab', key); history.pushState(null, '', u); } catch (e) {} }
        document.dispatchEvent(new CustomEvent('ai-tab', { detail: key }));
      }
      function cur() { return new URLSearchParams(location.search).get('tab') || 'overview'; }
      window.addEventListener('popstate', function () { show(cur(), false); });
      navs.forEach(function (n, i) { n.addEventListener('keydown', function (e) {
        var rtl = document.documentElement.dir === 'rtl', d = e.key === 'ArrowRight' ? (rtl ? -1 : 1) : e.key === 'ArrowLeft' ? (rtl ? 1 : -1) : 0, j = e.key === 'Home' ? 0 : e.key === 'End' ? navs.length - 1 : d ? (i + d + navs.length) % navs.length : -1;
        if (j > -1) { e.preventDefault(); show(navs[j].dataset.space, true); navs[j].focus(); } }); });
      document.addEventListener('click', function (e) { var n = e.target.closest('[data-space]'); if (n) { e.preventDefault(); show(n.dataset.space, true); window.scrollTo({ top: 0 }); } });
      show(cur(), false);
      navs.forEach(function (n) { if (n.getAttribute('aria-selected') === 'true') n.scrollIntoView({ block: 'nearest', inline: 'center' }); }); // الجوال: التبويب المفتوح ظاهر
    })();
    </script>
    <?php
}, ['hideTitle' => true]);
