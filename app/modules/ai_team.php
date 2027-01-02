<?php
/**
 * فريق الوكلاء على الصفحة الرئيسية: 8 وكلاء، كل وكيل = فانكشن.
 * المشهد = رسمة الوكلاء (assets/workspace_signal.webp) فوقها طبقة SVG لشبكة الإشارات المتحرّكة،
 * والقسم بيشتغل (إشاراته بتتحرّك + كارت الوكيل بينوّر) لما تكون موجود على صفحته أو بتستخدمها فعليًا.
 */

/** مفاتيح الوكلاء الثمانية (مطابقة لمجموعات agent-<key> في الـ SVG). */
function ai_team_keys(): array
{
    return ['content', 'publishing', 'ads', 'analytics', 'tenders', 'crm', 'automation', 'communications'];
}

/** بادئات أحداث activity_log لكل وكيل. */
function ai_team_action_map(): array
{
    return [
        'content'        => ['post.create', 'post.update', 'post.duplicate', 'post.create_pro', 'ai.image', 'designer', 'studio', 'content', 'cpl'],
        'publishing'     => ['queue', 'post.retry', 'post.schedule', 'calendar'],
        'ads'            => ['ads', 'ad_builder', 'ad.', 'pixel'],
        'analytics'      => ['analytics', 'reports', 'goals', 'alerts'],
        'tenders'        => ['tender'],
        'crm'            => ['contact', 'lead', 'crm', 'deal', 'prospect'],
        'automation'     => ['automation', 'workflow'],
        'communications' => ['inbox', 'comment', 'review', 'ai.auto_reply', 'broadcast', 'sequence', 'wa_', 'campaign', 'call', 'sms', 'phone'],
    ];
}

/** عملية لا تعني أن الوكيل يعمل: فتح صفحة أو حفظ إعدادات */
/** وكيل العملية: ما يخرج من بنك المحتوى إلى النشر عمل وكيل النشر لا وكيل الكتابة */
function ai_team_agent(string $act): ?string
{
    if (preg_match('/^content_bank\.(?:now|queue|schedule)$/', $act)) return 'publishing';
    foreach (ai_team_action_map() as $k => $ps) foreach ($ps as $p) if (strpos($act, $p) === 0) return $k;
    return null;
}
function ai_team_passive(string $a): bool { return (bool)preg_match('/\.(?:view|cfg|agent_settings|settings|export)$/', $a); }

/** خريطة صفحات المنصة → الوكيل المسؤول. */
function ai_team_page_map(): array
{
    return [
        'content_plan' => 'content', 'content_bank' => 'content', 'designer' => 'content', 'media' => 'content', 'knowledge' => 'content',
        'posts' => 'publishing', 'calendar' => 'publishing', 'queue' => 'publishing', 'compose' => 'publishing', 'post_log' => 'publishing', 'approvals' => 'publishing', 'bulk' => 'publishing', 'post_edit' => 'publishing', 'post_view' => 'publishing',
        'ad_builder' => 'ads', 'ads' => 'ads', 'ad_campaign' => 'ads', 'audiences' => 'ads', 'ad_audiences' => 'ads', 'ad_create' => 'ads', 'ad_report' => 'ads', 'leads' => 'ads',
        'analytics' => 'analytics', 'inbox_analytics' => 'analytics', 'reports' => 'analytics', 'report_print' => 'analytics', 'goals' => 'analytics', 'alerts' => 'analytics', 'analyze' => 'analytics',
        'tenders' => 'tenders', 'tender_awards' => 'tenders', 'market_index' => 'tenders', 'market_party' => 'tenders', 'tender' => 'tenders', 'competitors' => 'tenders', 'vendors' => 'tenders',
        'crm' => 'crm', 'crm_leads' => 'crm', 'prospects' => 'crm', 'crm_find' => 'crm', 'contacts' => 'crm', 'crm_reports' => 'crm', 'crm_brief' => 'crm', 'crm_capture' => 'crm', 'crm_settings' => 'crm', 'crm_doc' => 'crm', 'quote' => 'crm', 'forms' => 'crm', 'lp' => 'crm',
        'workflows' => 'automation', 'automation' => 'automation', 'automations' => 'automation', 'auto_replies' => 'automation',
        'inbox' => 'communications', 'messages' => 'communications', 'comments' => 'communications', 'broadcasts' => 'communications', 'sequences' => 'communications', 'wa_templates' => 'communications', 'calls' => 'communications', 'sms' => 'communications', 'sms_mine' => 'communications', 'phone_numbers' => 'communications', 'wa_profile' => 'communications', 'my_wa' => 'communications', 'mail' => 'communications', 'ms_teams' => 'communications', 'gmb_reviews' => 'communications', 'gmb_media' => 'communications', 'gmb_location' => 'communications',
    ];
}

/** مسار ملف «آخر زيارة» لكل وكيل في شركة. */
function ai_team_seen_file(int $wid): string
{
    $dir = UPLOADS_DIR . '/cache'; @mkdir($dir, 0750, true);
    return $dir . '/aiteam_seen_' . $wid . '.json';
}

/** تحديث وقت «آخر شغل» لوكيل بمفتاحه مباشرة. */
function ai_team_mark(int $wid, string $key): void
{
    if (!in_array($key, ai_team_keys(), true)) return;
    $f = ai_team_seen_file($wid);
    $h = @fopen($f, 'c+'); if (!$h) return;
    if (flock($h, LOCK_EX)) { // القفل يشمل القراءة والكتابة: نبضتان معًا لا تمحو إحداهما الأخرى
        $seen = json_decode((string)stream_get_contents($h), true) ?: []; $now = time();
        if ($now - (int)($seen[$key] ?? 0) >= 10) { $seen[$key] = $now; ftruncate($h, 0); rewind($h); fwrite($h, (string)json_encode($seen)); fflush($h); }
        flock($h, LOCK_UN);
    }
    fclose($h);
}

/** تسجيل دخول/وجود على صفحة: بيشعّل وكيل الصفحة (أي عضو في الفريق). */
function ai_team_touch(int $wid, string $page): void
{
    $k = ai_team_page_map()[$page] ?? null;
    if ($k !== null) ai_team_mark($wid, $k);
}

/** وكيل أداة الربط الخارجي: استثناءات بالاسم، ثم القسم الذي تتبعه الأداة، فتُشعل كل أداة جديدة وكيلها دون إضافة يدوية */
function ai_team_tool_agent(string $tool): ?string
{
    // فحص صامت تجريه إضافة المتصفح مع كل صفحة أو قبل كل رسالة: ليس عملًا
    if (in_array($tool, ['ext_status', 'ext_wa_check'], true)) return null;
    $own = ['list_social_accounts' => 'publishing', 'publish_content_bank_item' => 'publishing', 'schedule_content_bank' => 'publishing', 'daily_brief' => 'crm', 'workspace_overview' => 'analytics', 'plan_task' => 'automation', 'create_task' => 'automation', 'run_task' => 'automation', 'list_vendors' => 'tenders', 'save_vendor' => 'tenders', 'save_vendor_contact' => 'tenders', 'delete_vendor' => 'tenders', 'list_rfq_quotes' => 'tenders', 'record_rfq_quote' => 'tenders', 'ext_text' => 'content'];
    if (isset($own[$tool])) return $own[$tool];
    return ['studio' => 'content', 'media' => 'content', 'knowledge' => 'content', 'publishing' => 'publishing', 'ads' => 'ads', 'analytics' => 'analytics', 'tenders' => 'tenders', 'competitors' => 'tenders', 'crm' => 'crm', 'automations' => 'automation', 'inbox' => 'communications'][(string)mcp_tool_module($tool)] ?? null;
}
/** الأداة بدأت العمل: وكيلها يضيء الآن. لا يوقف الأداة إن تعذّر */
function ai_team_tool_mark(string $tool, int $tokenId = 0): void
{
    try { if (($w = (int)(ws('id') ?? 0)) && ($k = ai_team_tool_agent($tool))) { ai_team_mark($w, $k); $GLOBALS['__ail_ref'] = ail_start($tool, $k, $tokenId); } } catch (Throwable $e) {}
}

/** حالة كل وكيل: active فقط وقت الوجود على صفحته أو استخدامه فعليًا للتوّ. */
function ai_team_states(int $wid): array
{
    $states = [];
    foreach (ai_team_keys() as $k) $states[$k] = ['active' => false];
    $now = time();
    // 1) حضور فعلي على صفحة الفانكشن (آخر 75 ثانية، تتجدد بنبضة كل دقيقة)
    $f = ai_team_seen_file($wid);
    if (is_file($f)) {
        $seen = json_decode((string)@file_get_contents($f), true) ?: [];
        foreach ($seen as $sk => $ts) {
            if (isset($states[$sk]) && $now - (int)$ts <= 75) $states[$sk]['active'] = true;
        }
    }
    // 2) استخدام فعلي للتوّ (حدث في activity_log آخر ~دقيقة ونص)
    try {
        $st = db()->prepare("SELECT action, TIMESTAMPDIFF(SECOND, MAX(created_at), NOW()) AS ago FROM activity_log WHERE workspace_id = ? AND created_at > NOW() - INTERVAL 5 MINUTE GROUP BY action");
        $st->execute([$wid]);
        foreach ($st->fetchAll() as $r) {
            $act = (string)$r['action']; $ago = (int)$r['ago'];
            if ($ago > 90 || ai_team_passive($act)) continue;
            if ($k = ai_team_agent($act)) $states[$k]['active'] = true;
        }
    } catch (Throwable $t) {
    }
    return $states;
}

/** الحالة نفسها لكل أعضاء الشركة: تُحسب مرة كل ثانيتين مهما كثرت النوافذ المفتوحة */
function ai_team_states_shared(int $wid): string
{
    $f = UPLOADS_DIR . '/cache/aiteam_st_' . $wid . '.json';
    if (is_file($f) && filemtime($f) > time() - 2 && ($v = (string)@file_get_contents($f)) !== '') return $v;
    $v = (string)json_encode(array_map(function ($s) { return $s['active'] ? 1 : 0; }, ai_team_states($wid)));
    @file_put_contents($f, $v, LOCK_EX); return $v;
}

/** عناوين كل وكيل بالعربي (للتعريب داخل الـ SVG). */
function ai_team_labels_ar(): array
{
    return [
        'AI OPERATIONS TEAM' => 'فريق عمليات الذكاء', '8 MODULES / 1 WORKSPACE' => '٨ أقسام / مساحة واحدة',
        'AI WORKSPACE' => 'منصّة الذكاء', 'Eight agents. One engine.' => 'ثمانية وكلاء · محرّك واحد',
        'CONNECTED SYSTEM' => 'نظام متصل', 'AGENTS' => 'وكلاء',
        'LIVE' => 'يعمل', 'READY' => 'جاهز',
        'CREATIVE' => 'إبداع', 'DELIVERY' => 'تسليم', 'GROWTH' => 'نمو', 'INSIGHTS' => 'رؤى',
        'OPPORTUNITY' => 'فرص', 'REVENUE' => 'إيرادات', 'SYSTEMS' => 'أنظمة', 'ENGAGEMENT' => 'تفاعل',
        'CONTENT STUDIO' => 'المحتوى', 'WRITE · DESIGN' => 'كتابة · تصميم',
        'PUBLISHING' => 'النشر', 'QUEUE · SCHEDULE' => 'طابور · جدولة',
        'AD CAMPAIGNS' => 'الإعلانات', 'PAID · CREATIVE' => 'مموّل · إبداع',
        'ANALYTICS' => 'التحليلات', 'PERFORMANCE · DATA' => 'أداء · بيانات',
        'TENDER INTELLIGENCE' => 'المناقصات', 'PROJECTS · AWARDS' => 'مشاريع · ترسيات',
        'CRM &amp; LEADS' => 'العملاء', 'PIPELINE · CLIENTS' => 'مسار · عملاء',
        'AUTOMATION' => 'الأتمتة', 'WORKFLOWS · AGENTS' => 'مهام · وكلاء',
        'COMMUNICATIONS' => 'التواصل', 'INBOX · MESSAGING' => 'رسائل · محادثات',
        'INTERACTIVE WORKSPACE VISUALIZATION' => 'عرض تفاعلي للمنصّة',
    ];
}

function ai_team_apply_active(string $svg, string $tagRegex, bool $on): string
{
    return preg_replace_callback($tagRegex, function ($m) use ($on) {
        $tag = $m[0];
        if (!preg_match('/class="([^"]*)"/', $tag, $cm)) return $tag;
        $cls = trim(preg_replace('/\s*\bactive\b/', '', $cm[1]));
        if ($on) $cls = trim($cls . ' active');
        return str_replace('class="' . $cm[1] . '"', 'class="' . $cls . '"', $tag);
    }, $svg, 1);
}

/**
 * يبني مشهد فريق الوكلاء: يحمّل الـ SVG، يعرّب العناوين (وقت العربي)،
 * ويضبط كلاس active لكل وكيل حسب الحالة الحقيقية.
 */
/** أسماء الوكلاء القصيرة للطبقة العلوية. */
function ai_team_overlay_names(): array
{
    $ar = function_exists('lang') && lang() === 'ar';
    return $ar ? [
        'content' => 'المحتوى', 'publishing' => 'النشر', 'ads' => 'الإعلانات', 'analytics' => 'التحليلات',
        'tenders' => 'السوق', 'crm' => 'العملاء', 'automation' => 'الأتمتة', 'communications' => 'التواصل',
    ] : [
        'content' => 'Content', 'publishing' => 'Publishing', 'ads' => 'Ads', 'analytics' => 'Analytics',
        'tenders' => 'Market', 'crm' => 'CRM', 'automation' => 'Automation', 'communications' => 'Comms',
    ];
}

function ai_team_svg(string $wsName, array $states): string
{
    $file = ROOT_DIR . '/assets/workspace_signal.webp';
    if (!is_file($file)) return '';
    $ver = defined('APP_VERSION') ? APP_VERSION : (string)@filemtime($file);
    $ar = function_exists('lang') && lang() === 'ar';

    // ألوان كل وكيل (من تصميم الروبوتات الجديد - تُستخدم في شارة كل قسم)
    $colors = [
        'content' => '#A2F7CC', 'publishing' => '#77F4B6', 'ads' => '#8FF6C2', 'analytics' => '#64F2AB',
        'tenders' => '#A7F8D0', 'crm' => '#73ECD5', 'automation' => '#6FF3B1', 'communications' => '#AAF8D1',
    ];

    // مشهد الوكلاء المتحرّك (الرسمة + طبقة الإشارات SMIL + محرّكها) - نفس تصميم الديمو «multi»،
    // بنحمّله ونربطه بالحالة الحقيقية، والصورة بتُحمَّل كأصل خارجي.
    $sceneFile = ROOT_DIR . '/assets/ai_team_scene.html';
    if (!is_file($sceneFile)) return '';
    $svg = str_replace(['__VER__', '<' . 'script>'], [e($ver), '<script' . csp_nz() . '>'], (string)file_get_contents($sceneFile));

    // الحالة المبدئية (أي وكيل شغّال دلوقتي حسب النشاط الحقيقي)
    $init = [];
    foreach (array_keys($colors) as $k) $init[$k] = !empty($states[$k]['active']);
    $initJson = json_encode($init);

    // أسماء الأقسام (ثنائية اللغة) لشارة كل روبوت
    $labels = ai_team_overlay_names(); // الأسماء نفسها في البطاقات أسفل المشهد
    // مراكز كل محطة فوق الرسمة (مطابقة لمواضع الروبوتات ÷ عرض الرسمة 2048)
    $centers = [152, 400, 648, 903, 1152, 1401, 1653, 1900];
    $order = array_keys($labels);
    $live = $ar ? 'يعمل' : 'LIVE'; $ready = $ar ? 'جاهز' : 'READY'; $todayT = $ar ? 'اليوم' : 'TODAY';
    // عدد الشغل الحقيقي لكل وكيل النهارده (بدل «جاهز» الثابتة)
    $counts = function_exists('agent_today') && function_exists('ws') ? (agent_today((int)ws('id'))['agents'] ?? []) : [];
    $tags = '';
    $meta = function_exists('agent_meta') ? agent_meta() : [];
    foreach ($order as $i => $k) {
        $pg = (string)($meta[$k][1] ?? ''); $pm = $pg !== '' ? page_module($pg) : null; $pp = $pg !== '' ? page_permission($pg) : null;
        if (($pm && !module_enabled($pm)) || ($pp && !can($pp))) continue; // قسم متوقف أو بلا صلاحية
        $lab = $labels[$k];
        $on = !empty($states[$k]['active']);
        $left = round($centers[$i] / 2048 * 100, 3);
        $nm = $lab;
        $cnt = (int)($counts[$k] ?? 0);
        $idle = $cnt > 0 ? $cnt . ' ' . $todayT : $ready;
        $tags .= '<a class="aw-tag' . ($on ? ' on' : '') . '" data-role="' . $k . '" data-n="' . $cnt . '" href="' . e($pg !== '' ? url($pg) : '#') . '" style="--accent:' . $colors[$k] . ';left:' . $left . '%">'
            . '<span class="aw-tdot"></span><b>' . e($nm) . '</b><span class="aw-tst">' . e($on ? $live : $idle) . '</span></a>';
    }

    $css = <<<CSS
<style>
#ai-workforce{--awp:#fff;--awb:#D5F0E2;--awl:#F9FEFC;--awm:#64957D;--awink:#15442D;direction:ltr;position:relative}
html.dark #ai-workforce{--awp:#113423;--awb:#285740;--awl:#123D28;--awm:#91C0A8;--awink:#EFFEF6}
#ai-workforce .aw-frame{border:1px solid var(--awb);border-radius:23px;background:linear-gradient(180deg,var(--awl),transparent 90%);padding:12px 15px 7px;position:relative;overflow:hidden}
#ai-workforce .aw-visual{position:relative;overflow:hidden;width:100%;padding:9px 0 0;border-radius:18px;background:radial-gradient(ellipse 72% 62% at 50% 44%,rgba(36,125,81,.10),transparent 72%)}
html.dark #ai-workforce .aw-visual{background:radial-gradient(ellipse 72% 62% at 50% 44%,rgba(36,125,81,.34),transparent 74%)}
#ai-workforce .aw-visual svg{width:100%;height:auto;display:block;pointer-events:none}
#ai-workforce .aw-tags{position:absolute;inset:0;pointer-events:none;z-index:4}
#ai-workforce .aw-tag{position:absolute;top:2%;transform:translateX(-50%);pointer-events:auto;cursor:pointer;display:flex;align-items:center;gap:5px;font-family:inherit;font-size:11.5px;font-weight:800;color:var(--awm);background:var(--awp);border:1px solid var(--awb);border-radius:999px;padding:4px 10px;white-space:nowrap;box-shadow:0 3px 12px rgba(8,21,16,.14);transition:border-color .25s,box-shadow .25s,color .25s,transform .15s}
#ai-workforce .aw-tag:hover{transform:translateX(-50%) translateY(-1px)}
#ai-workforce .aw-tag .aw-tdot{width:8px;height:8px;border-radius:50%;background:#F59E0B;opacity:1;flex:none;box-shadow:0 0 0 3px rgba(245,158,11,.22);transition:background .25s,box-shadow .25s}
#ai-workforce .aw-tag b{color:var(--awink);font-weight:800}
#ai-workforce .aw-tag .aw-tst{font-size:11px;font-weight:850;letter-spacing:.4px;color:#D97706}
#ai-workforce .aw-tag.on{border-color:var(--accent);box-shadow:0 0 0 1px var(--accent),0 6px 18px -6px var(--accent)}
#ai-workforce .aw-tag.on .aw-tdot{background:var(--accent);box-shadow:0 0 0 4px color-mix(in srgb,var(--accent) 24%,transparent);animation:awBlink 1.4s infinite}
#ai-workforce .aw-tag.on .aw-tst{color:var(--awm)}
#ai-workforce .aw-tag.was:not(.on) .aw-tdot{background:#34B27B;box-shadow:0 0 0 3px rgba(52,178,123,.2)}#ai-workforce .aw-tag.was:not(.on) .aw-tst{color:var(--awm)}
@keyframes awBlink{0%,100%{opacity:1}50%{opacity:.35}}
#ai-workforce .aw-cap{display:flex;align-items:center;justify-content:space-between;gap:12px;color:var(--awm);font-size:11px;padding:6px 11px 12px;flex-wrap:wrap}
#ai-workforce .aw-cap .mark{color:#52D091;font-weight:750}
#ai-workforce .aw-frame{container-type:inline-size}
@container (max-width:1300px){#ai-workforce .aw-tag .aw-tst{display:none}}
@container (max-width:1000px){#ai-workforce .aw-visual{overflow-x:auto;overflow-y:hidden;-webkit-overflow-scrolling:touch;scrollbar-width:none;cursor:grab}#ai-workforce .aw-visual.drag{cursor:grabbing;user-select:none}#ai-workforce .aw-visual::-webkit-scrollbar{display:none}#ai-workforce .aw-visual svg{width:1320px;max-width:none}#ai-workforce .aw-tags{right:auto;width:1320px}#ai-workforce .aw-tag .aw-tst{display:inline}}
@container (max-width:560px){#ai-workforce .aw-visual svg,#ai-workforce .aw-tags{width:1040px}#ai-workforce .aw-tag{font-size:11px;padding:3px 8px;gap:4px}#ai-workforce .aw-tag .aw-tst{display:none}}
@media(max-width:780px){#ai-workforce .aw-frame{padding:10px 6px}}
@media(prefers-reduced-motion:reduce){#ai-workforce .aw-tag.on .aw-tdot{animation:none}}
</style>
CSS;

    $js = '<script' . csp_nz() . '>' . <<<JS

(function(){
  var root=document.getElementById('ai-workforce'); if(!root)return;
  /* الصورة لا تُطلب والمشهد مطوي، والجوال يأخذ مقاسًا أصغر */
  var im=root.querySelector('#original-art'), fold=root.closest('details');
  function art(){ if(im && !im.getAttribute('href') && (!fold || fold.open)) im.setAttribute('href', im.getAttribute(innerWidth<560?'data-s':'data-h')); }
  art(); if(fold) fold.addEventListener('toggle', art);
  if(window.__awInit)return; window.__awInit=true;
  var roleKeys=['content','publishing','ads','analytics','tenders','crm','automation','communications'];
  var LIVE_T='$live', READY_T='$ready', TODAY_T='$todayT';
  var tags=[].slice.call(root.querySelectorAll('.aw-tag'));
  var INIT=$initJson; var active=[];
  roleKeys.forEach(function(k){ if(INIT[k]) active.push(k); });
  function paintTags(){ tags.forEach(function(b){ var on=active.indexOf(b.getAttribute('data-role'))>=0; b.classList.toggle('on',on); var st=b.querySelector('.aw-tst'); var n=+(b.getAttribute('data-n')||0); if(st) st.textContent=on?LIVE_T:(n>0?n+' '+TODAY_T:b.dataset.ago||READY_T); }); }
  function drive(){ var api=window.aiTeamNetwork; if(!api){ setTimeout(drive,160); return; } if(active.length && !(window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches)) api.cycleMany(active.slice()); else if(api.stop) api.stop(); }
  function apply(){ paintTags(); drive(); }
  window.AIWorkforceSignals={
    setStates:function(s){ var was=active.join(); active=[]; roleKeys.forEach(function(k){ var v=s&&s[k]; if(v===true||v===1||(v&&v.active)) active.push(k); }); if(was===active.join()) paintTags(); else apply(); },
    setActive:function(r,on){ var i=active.indexOf(r); if(on&&i<0)active.push(r); if(!on&&i>=0)active.splice(i,1); apply(); },
    getState:function(){ return active.slice(); }
  };
  paintTags();
  drive();
  // إعادة تشغيل نبضة الإشارات للأقسام النشطة باستمرار (المحرّك بيهدأ بعد كل دورة)
  var RM=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)');
  setInterval(function(){ if(!(RM&&RM.matches) && active.length && window.aiTeamNetwork && !document.hidden) window.aiTeamNetwork.cycleMany(active.slice()); }, 4800);
  // المساحة الضيقة: المشهد يتحرك يمينًا ويسارًا، ويقف عند المرور فوقه أو لمسه، ويُسحب بالماوس، ولا يتحرك تلقائيًّا مع تقليل الحركة
  var vis=root.querySelector('.aw-visual');
  if(vis){
    var dir=1, lastT=0, pos=0, hold=0, over=false, SPEED=45, D=null, moved=false;
    function rest(ms){ hold=Math.max(hold,performance.now()+ms); }
    function room(){ return vis.scrollWidth-vis.clientWidth; }
    vis.addEventListener('mouseenter',function(){ over=true; }); vis.addEventListener('mouseleave',function(){ over=false; });
    vis.addEventListener('focusin',function(){ rest(8000); });
    ['touchstart','touchmove','wheel'].forEach(function(ev){ vis.addEventListener(ev,function(){ rest(5000); },{passive:true}); });
    vis.addEventListener('dragstart',function(e){ e.preventDefault(); });
    vis.addEventListener('mousedown',function(e){ moved=false; if(e.button||room()<=8)return; D={x:e.clientX,s:vis.scrollLeft}; });
    window.addEventListener('mousemove',function(e){ if(!D)return; if(!moved&&Math.abs(e.clientX-D.x)<5)return; moved=true; vis.classList.add('drag'); vis.scrollLeft=D.s-(e.clientX-D.x); rest(4000); });
    window.addEventListener('mouseup',function(){ D=null; vis.classList.remove('drag'); });
    vis.addEventListener('click',function(e){ if(moved){ e.preventDefault(); e.stopPropagation(); moved=false; } },true);
    // الحلقة تعمل والمشهد ظاهر ويحتاج تحريكًا فقط، وتتوقف تمامًا فيما عدا ذلك
    var seen=!window.IntersectionObserver, raf=0;
    function wake(){ if(!raf && seen && !document.hidden && !(RM&&RM.matches) && room()>8){ lastT=0; raf=requestAnimationFrame(tick); } }
    if(window.IntersectionObserver) new IntersectionObserver(function(es){ seen=es[es.length-1].isIntersecting; wake(); }).observe(vis);
    document.addEventListener('visibilitychange',wake); window.addEventListener('resize',wake); if(fold) fold.addEventListener('toggle',function(){ setTimeout(wake,50); });
    if(RM&&RM.addEventListener) RM.addEventListener('change',wake);
    wake();
    function tick(ts){
      raf=0; if(!vis.isConnected||!seen||document.hidden||RM&&RM.matches||room()<=8) return;
      raf=requestAnimationFrame(tick);
      var max=room(), dt=lastT?Math.min(.1,(ts-lastT)/1000):0; lastT=ts;
      if(over||D||performance.now()<hold){ pos=vis.scrollLeft; return; }
      pos+=dir*SPEED*dt; if(pos>=max){ pos=max; dir=-1; } else if(pos<=0){ pos=0; dir=1; }
      vis.scrollLeft=pos;
    }
  }
})();
</script>
JS;

    return '<div id="ai-workforce">' . $css
        . '<div class="aw-frame"><div class="aw-visual">' . $svg . '<div class="aw-tags">' . $tags . '</div></div>'
        . '</div>'
        . $js . '</div>';
}
