<?php
/**
 * البث الحي لفريق الوكلاء: كل أداة تعمل من ChatGPT أو Claude أو واتساب أو المتصفح أو المساعد تُسجَّل هنا لحظة بدئها وانتهائها.
 * نحفظ اسم الأداة ومصدرها ووقتها ونتيجتها فقط. لا نص ولا اسم عميل ولا أي محتوى.
 */

function ail_file(int $wid): string { return dirname(ai_team_seen_file($wid)) . '/ailive_' . $wid . '.json'; }

/** يوم الشركة بتوقيتها، فلا يبدأ العدّ من جديد في منتصف يومها */
function ail_day(): string { try { return (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d'); } catch (Throwable $e) { return date('Y-m-d'); } }
/** قراءة وتعديل تحت قفل واحد: أمران معًا لا يمحو أحدهما الآخر */
function ail_edit(int $wid, callable $fn): void
{
    $h = @fopen(ail_file($wid), 'c+'); if (!$h) return;
    if (flock($h, LOCK_EX)) {
        $s = json_decode((string)stream_get_contents($h), true); $s = is_array($s) ? $s : [];
        if (($s['d'] ?? '') !== ail_day()) $s = ['d' => ail_day(), 'src' => [], 'ag' => [], 'bad' => 0, 'tl' => []] + $s;
        $s = $fn($s); ftruncate($h, 0); rewind($h); fwrite($h, (string)json_encode($s)); fflush($h); flock($h, LOCK_UN);
    }
    fclose($h);
}

/** من طلب العمل: من تعريف التطبيق لنفسه، أو من المسار الذي استدعى الأداة */
function ail_source(string $tool, int $tokenId): string
{
    if (!empty($GLOBALS['__ail_src'])) return (string)$GLOBALS['__ail_src'];
    if (($_GET['p'] ?? '') !== 'mcp') return PHP_SAPI === 'cli' || strpos((string)($_GET['p'] ?? ''), 'wa_') === 0 ? ($tokenId ? 'whatsapp' : 'task') : 'assistant';
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (strpos($tool, 'ext_') === 0 || stripos((string)($_SERVER['HTTP_ORIGIN'] ?? ''), 'chrome-extension://') === 0) return 'browser';
    if (stripos($ua, 'openai') !== false || stripos($ua, 'chatgpt') !== false) return 'chatgpt';
    if (stripos($ua, 'claude') !== false || stripos($ua, 'anthropic') !== false) return 'claude';
    return 'other';
}

function ail_now(string $f): string { return (new DateTime('now', new DateTimeZone(site_timezone())))->format($f); }
/** شريط تقدّم لدفعة طويلة: يتقدّم وحده مع كل عملية ناجحة من التطبيق نفسه */
function ail_batch(string $title, int $total, string $tool, int $done, string $src): void
{
    ail_edit((int)ws('id'), function (array $s) use ($title, $total, $tool, $done, $src) {
        $l = array_values(array_filter((array)($s['bt'] ?? []), function ($b) use ($tool, $src) { return time() - (int)$b['t'] < 86400 && !($b['tool'] === $tool && $b['src'] === $src); }));
        array_unshift($l, ['id' => bin2hex(random_bytes(3)), 'title' => mb_substr($title, 0, 90), 'total' => $total, 'done' => $done, 'tool' => $tool, 'src' => $src, 't' => time()]); $s['bt'] = array_slice($l, 0, 3); return $s;
    });
}
/** بداية أداة. العمليات المتتالية نفسها تُجمع في سطر واحد بعدّاد */
function ail_start(string $tool, string $agent, int $tokenId): string
{
    $wid = (int)(ws('id') ?? 0); if (!$wid) return ''; $src = ail_source($tool, $tokenId); $id = '';
    ail_edit($wid, function (array $s) use ($tool, $agent, $src, &$id) {
        $now = time(); $ev = array_values(array_filter((array)($s['ev'] ?? []), function ($e) use ($now) { return is_array($e) && $now - (int)($e['t'] ?? 0) < 86400; })); $hit = null;
        foreach (array_slice($ev, 0, 10, true) as $i => $e) if ($e['o'] === $tool && $e['s'] === $src && $now - $e['t'] < 180) { $hit = $i; break; }
        if ($hit !== null) { $e = $ev[$hit]; array_splice($ev, $hit, 1); $e['n']++; $e['t'] = $now; $e['r'] = (int)$e['r'] + 1; } else $e = ['i' => bin2hex(random_bytes(4)), 't' => $now, 'k' => $agent, 'o' => $tool, 's' => $src, 'n' => 1, 'r' => 1, 'b' => 0];
        $id = $e['i']; array_unshift($ev, $e); $s['ev'] = array_slice($ev, 0, 24);
        $s['src'][$src] = (int)($s['src'][$src] ?? 0) + 1; $s['ag'][$agent] = (int)($s['ag'][$agent] ?? 0) + 1;
        // لإعادة عرض اليوم (كل 5 دقائق) ولأداء الأسبوع
        $q = (string)intdiv((int)ail_now('G') * 60 + (int)ail_now('i'), 5); $s['tl'][$q][$agent][$src] = (int)($s['tl'][$q][$agent][$src] ?? 0) + 1; $h = (array)($s['h'][$s['d']][$agent] ?? [0, 0, 0]); $h[0]++; $h[2] = round($h[2] + adk_min($tool), 1); $s['h'][$s['d']][$agent] = $h; ksort($s['h']); $s['h'] = array_slice($s['h'], -14, null, true); return $s;
    });
    return $id === '' ? '' : $wid . ':' . $id;
}
function ail_end(string $ref, bool $ok): void
{
    [$wid, $id] = explode(':', $ref . ':'); if (!(int)$wid || $id === '') return;
    ail_edit((int)$wid, function (array $s) use ($id, $ok) {
        foreach ((array)($s['ev'] ?? []) as $i => $e) if (($e['i'] ?? '') === $id) { $s['ev'][$i]['r'] = max(0, (int)$e['r'] - 1); $s['ev'][$i]['t'] = time(); $k = (string)$e['k']; $dd = (string)$s['d']; if ($ok) foreach ((array)($s['bt'] ?? []) as $bi => $bt) if ($bt['tool'] === $e['o'] && $bt['src'] === $e['s'] && $bt['done'] < $bt['total']) { $s['bt'][$bi]['done']++; $s['bt'][$bi]['t'] = time(); break; }
            if (!$ok && isset($s['h'][$dd][$k])) { $s['h'][$dd][$k][1]++; $s['h'][$dd][$k][2] = max(0, round($s['h'][$dd][$k][2] - adk_min((string)$e['o']), 1)); }
            if (!$ok) { $s['ev'][$i]['b'] = (int)$e['b'] + 1; $s['bad'] = (int)($s['bad'] ?? 0) + 1; } }
        return $s;
    });
}

/** ما يفعله الوكيل بهذه الأداة، بعبارة قصيرة مفهومة */
function ail_label(string $o): string
{
    static $m = null;
    if ($m === null) $m = [
        'update_post' => t('يعدّل المنشورات'), 'schedule_post' => t('يجدول منشورًا'), 'delete_post' => t('يحذف منشورًا'), 'get_post' => t('يقرأ منشورًا'), 'list_posts' => t('يراجع المنشورات'), 'publish_content_bank_item' => t('ينشر من المخزون'), 'schedule_content_bank' => t('يجدول المخزون'), 'list_social_accounts' => t('يراجع حسابات التواصل'),
        'create_content_plan' => t('يكتب خطة محتوى'), 'generate_plan_media' => t('يصمّم صور الخطة'), 'list_content_bank' => t('يراجع مخزون المحتوى'), 'list_content_plans' => t('يراجع خطط المحتوى'), 'upload_media' => t('يرفع ملفات إلى المكتبة'), 'list_media' => t('يتصفح المكتبة'), 'manage_design' => t('يرتّب التصاميم'), 'get_company_brief' => t('يقرأ ملف الشركة'), 'get_knowledge' => t('يقرأ ملف الشركة'), 'add_knowledge_note' => t('يضيف معلومة إلى المعرفة'), 'ext_idea_save' => t('يحفظ فكرة محتوى'), 'ext_text' => t('يصوغ نصًّا'),
        'create_ad_campaign' => t('يجهّز حملة إعلانية'), 'launch_ad_campaign' => t('يطلق حملة إعلانية'), 'auto_launch_ad_campaign' => t('يطلق حملة إعلانية'), 'list_ad_campaigns' => t('يراجع الحملات'), 'list_ad_audiences' => t('يراجع الجماهير'), 'ad_performance' => t('يحلّل أداء الإعلانات'),
        'analytics_summary' => t('يحلّل الأداء'), 'best_posting_times' => t('يحسب أفضل أوقات النشر'), 'workspace_overview' => t('يجمع نظرة شاملة'), 'goals_status' => t('يراجع الأهداف'), 'set_goal' => t('يضبط هدفًا'), 'sales_report' => t('يعدّ تقرير المبيعات'),
        'list_tenders' => t('يبحث في المناقصات'), 'tender_details' => t('يقرأ تفاصيل مناقصة'), 'tender_bidders' => t('يراجع المتنافسين'), 'list_tender_awards' => t('يراجع الترسيات'), 'mark_tender' => t('يحدّث حالة مناقصة'), 'market_index' => t('يقرأ مؤشرات السوق'), 'list_competitors' => t('يراجع المنافسين'), 'add_competitor' => t('يضيف منافسًا'), 'list_vendors' => t('يراجع الموردين'), 'save_vendor' => t('يحفظ بيانات مورد'), 'list_rfq_quotes' => t('يقارن عروض الأسعار'), 'record_rfq_quote' => t('يسجّل عرض سعر'),
        'crm_list_leads' => t('يراجع العملاء'), 'crm_get_lead' => t('يفتح ملف عميل'), 'crm_add_lead' => t('يضيف عميلًا'), 'ext_lead' => t('يضيف عميلًا'), 'linkedin_add' => t('يضيف عميلًا من LinkedIn'), 'crm_update_lead' => t('يحدّث بيانات عميل'), 'crm_move_stage' => t('ينقل عميلًا إلى مرحلة'), 'crm_log_activity' => t('يسجّل متابعة'), 'crm_pipeline' => t('يراجع مسار المبيعات'), 'daily_brief' => t('يجهّز ملخص اليوم'), 'add_target_company' => t('يضيف شركة مستهدفة'), 'ext_message' => t('يكتب رسالة لعميل'), 'ext_insight' => t('يبحث عن أرضية مشتركة'),
        'list_automations' => t('يراجع الأتمتة'), 'toggle_automation' => t('يضبط الأتمتة'), 'run_task' => t('ينفّذ مهمة'), 'plan_task' => t('يخطّط مهمة'), 'create_task' => t('ينشئ مهمة'),
        'list_conversations' => t('يراجع المحادثات'), 'list_waiting_replies' => t('يحصر من ينتظر ردًّا'), 'read_conversation' => t('يقرأ محادثة'), 'reply_message' => t('يرد على رسالة'), 'list_comments' => t('يراجع التعليقات'), 'reply_comment' => t('يرد على تعليق'), 'transcribe_audio' => t('يحوّل صوتًا إلى نص'), 'read_attachment' => t('يقرأ مرفقًا'),
    ];
    if (isset($m[$o])) return $m[$o];
    if (preg_match('/(^|_)(delete|remove)_/', $o)) return t('يحذف عنصرًا'); if (preg_match('/(^|_)(save|add|create|update|move)(_|$)/', $o)) return t('يحفظ تغييرًا');
    return t('يراجع البيانات');
}
function ail_sources(): array
{
    return ['chatgpt' => ['ChatGPT', 'openai'], 'claude' => ['Claude', 'claude'], 'whatsapp' => [t('واتساب'), 'whatsapp'], 'assistant' => [t('المساعد الذكي'), ''], 'browser' => [t('إضافة المتصفح'), ''], 'task' => [t('المهام المجدولة'), ''], 'panel' => [t('من المنصة'), ''], 'other' => [t('تطبيق مربوط'), '']];
}
/** الوكلاء الذين يحق للعضو رؤية عملهم: قسمهم يعمل وله صلاحية صفحته */
function ail_agents(): array
{
    $o = []; foreach (agent_meta() as $k => $v) { $pm = page_module($v[1]); $pp = page_permission($v[1]); if ((!$pm || module_enabled($pm)) && (!$pp || can($pp))) $o[] = $k; } return $o;
}
function ail_state(int $wid): array
{
    $s = json_decode((string)@file_get_contents(ail_file($wid)), true); $s = is_array($s) ? $s : []; $now = time(); $see = ail_agents(); $day = ($s['d'] ?? '') === ail_day(); $ev = [];
    foreach ((array)($s['ev'] ?? []) as $e) if (in_array($e['k'] ?? '', $see, true) && $now - (int)$e['t'] < 86400) $ev[] = ['i' => $e['i'], 't' => (int)$e['t'], 'k' => $e['k'], 's' => $e['s'], 'l' => ail_label((string)$e['o']), 'n' => (int)$e['n'], 'b' => (int)$e['b'], 'r' => (int)$e['r'] > 0 && $now - (int)$e['t'] < 120 ? 1 : 0];
    $ag = $day ? array_intersect_key((array)($s['ag'] ?? []), array_flip($see)) : [];
    $last = []; foreach ((array)json_decode((string)@file_get_contents(ai_team_seen_file($wid)), true) as $k => $t) if (in_array($k, $see, true) && $now - (int)$t < 86400) $last[$k] = (int)$t;
    $bt = []; foreach ((array)($s['bt'] ?? []) as $b) if (in_array($k = (string)ai_team_tool_agent((string)$b['tool']), $see, true) && $now - (int)$b['t'] < ($b['done'] >= $b['total'] ? 1800 : 21600)) $bt[] = ['id' => $b['id'], 'k' => $k, 'l' => $b['title'], 'd' => (int)$b['done'], 'n' => (int)$b['total'], 't' => (int)$b['t'], 's' => $b['src']];
    return adk_live($wid, $see) + ['bt' => $bt, 'scr' => (object)adk_screens($wid, $see), 'cel' => adk_wins($wid, $see, (array)($s['ag'] ?? [])), 'last' => (object)$last, 'ev' => array_slice($ev, 0, 12), 'src' => (object)($day && count($see) === 8 ? (array)($s['src'] ?? []) : []), 'ag' => (object)$ag, 'n' => array_sum($ag), 'full' => count($see) === 8];
}

function ail_panel(int $wid): string
{
    static $ic = null; if ($ic === null) $ic = require ROOT_DIR . '/app/brand_icons.php'; $names = ai_team_overlay_names();
    $fb = ['assistant' => 'spark', 'browser' => 'puzzle', 'task' => 'clock', 'other' => 'plug']; $src = ail_sources(); $st = ail_state($wid); $used = (array)$st['src'];
    foreach ($st['ev'] as $e) $used[$e['s']] = $used[$e['s']] ?? 0;
    $J = ['st' => $st, 'names' => $names, 'src' => array_map(function ($x) { return $x[0]; }, $src), 'w' => ['now' => t('الآن'), 'm' => t('قبل %s د'), 'h' => t('قبل %s س'), 'day' => t('%s عملية اليوم'), 'zero' => t('لم يعمل اليوم'), 'work' => t('يعمل الآن'), 'bad' => t('لم تكتمل'), 'done' => t('تم'), 'many' => t('%s وكلاء يعملون الآن'), 'one' => t('وكيل واحد يعمل الآن'), 'last' => t('آخر عمل %s'), 'calm' => t('الفريق جاهز لأول أمر')]];
    ob_start(); ?>
<link rel="stylesheet" href="assets/ai-live.css?v=<?= asset_v('assets/ai-live.css') ?>">
<section id="ai-live" class="card" aria-label="<?= e(t('البث الحي لعمل الوكلاء')) ?>">
  <div class="al-top"><span class="al-dot"></span><div><h2 id="al-h" aria-live="polite"></h2><p><b><?= e((string)ws('name')) ?></b> · <?= e(t('كل أمر من ChatGPT أو Claude أو واتساب يظهر هنا لحظة تنفيذه')) ?></p></div><div class="al-num"><b id="al-n"><?= (int)$st['n'] ?></b><span><?= e(t('عملية اليوم')) ?></span></div></div>
  <div class="al-bar" role="toolbar" aria-label="<?= e(t('أدوات الفريق')) ?>">
    <button type="button" class="al-tb" data-adk="_wait"><?= ui_icon('check', 'w-4 h-4') ?><span><?= e(t('ينتظر موافقتك')) ?></span><em id="al-w" hidden></em></button>
    <button type="button" class="al-tb" data-adk="_fail"><?= ui_icon('alert', 'w-4 h-4') ?><span><?= e(t('لم يكتمل')) ?></span><em id="al-f" hidden></em></button>
    <button type="button" class="al-tb" data-adk="_day"><?= ui_icon('clock', 'w-4 h-4') ?><span><?= e(t('أعد عرض اليوم')) ?></span></button>
    <button type="button" class="al-tb" data-adk="_eve"><?= ui_icon('whatsapp', 'w-4 h-4') ?><span><?= e(t('الملخص المسائي')) ?></span></button>
    <button type="button" class="al-tb" data-adk="_tv" hidden><?= ui_icon('film', 'w-4 h-4') ?><span><?= e(t('شاشة العرض')) ?></span></button>
  </div>
  <div id="al-play" class="al-play" hidden></div><div id="al-bt" class="al-bt" hidden></div><div id="al-tk" class="al-tk" hidden></div>
  <ul class="al-src" id="al-src"><?php foreach ($src as $k => $v): $opt = in_array($k, ['browser', 'task', 'panel', 'other'], true); ?><li data-s="<?= $k ?>"<?= $opt && !isset($used[$k]) ? ' hidden' : '' ?>><i><?= $v[1] !== '' && isset($ic[$v[1]]) ? '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' . $ic[$v[1]] . '"/></svg>' : ui_icon($fb[$k] ?? 'plug', 'w-5 h-5') ?></i><span><b><?= e($v[0]) ?></b><small></small></span></li><?php endforeach; ?></ul>
  <ol class="al-feed" id="al-feed"></ol>
  <div class="al-empty" id="al-empty" hidden><p><?= e(t('اربط ChatGPT أو Claude، ثم اطلب أي شيء من المحادثة وشاهد الوكيل المختص ينفّذه هنا.')) ?></p><?php if (page_permission('connect_ai') === null || can((string)page_permission('connect_ai'))): ?><a class="btn-primary" href="<?= e(url('connect_ai')) ?>"><?= e(t('اربط مساعدك')) ?></a><?php endif; ?></div>
</section>
<script>window.AIL=<?= json_encode($J, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
<script src="assets/ai-live.js?v=<?= asset_v('assets/ai-live.js') ?>"></script>
<?= adk_shell() ?>
<?php return (string)ob_get_clean();
}
