<?php
/**
 * الوكلاء الحقيقيين: شغل بيتعمل لوحده من غير ما حد يدوس.
 * - وكيل المحتوى: مرة في الأسبوع بيعمل خطة محتوى من ملف الشركة وبيسيبها «للمراجعة» (مش بينشر حاجة لوحده).
 * - «فريقك النهارده»: أرقام حقيقية لكل وكيل من السجلات (ردود، مسودات، تحويل للفريق، عملاء، مناقصات...).
 */

/** إعدادات الوكلاء لكل شركة */
function agent_cfg(int $wid): array
{
    $c = json_decode((string)setting('agent_cfg_' . $wid, ''), true) ?: [];
    return [
        'content_on' => !empty($c['content_on']),
        'content_day' => max(0, min(6, (int)($c['content_day'] ?? 0))), // 0 = الأحد
        'content_count' => max(3, min(14, (int)($c['content_count'] ?? 5))),
        'content_lang' => in_array($c['content_lang'] ?? '', ['ar', 'en', 'ar_en', 'en_ar'], true) ? (string)$c['content_lang'] : 'ar',
    ];
}

function agent_cfg_save(int $wid, array $in): void
{
    $c = agent_cfg($wid);
    foreach (['content_on', 'content_day', 'content_count', 'content_lang'] as $k) if (array_key_exists($k, $in)) $c[$k] = $in[$k];
    save_setting('agent_cfg_' . $wid, json_encode($c));
}

/** سجل شغل الوكلاء (آخر 40): كل سطر = حاجة عملها وكيل لوحده، مع رابط */
function agent_log(int $wid): array
{
    $l = json_decode((string)setting('agent_log_' . $wid, ''), true);
    return is_array($l) ? $l : [];
}

function agent_log_add(int $wid, string $agent, string $text, array $args = [], string $link = ''): void
{
    $l = agent_log($wid);
    // نفس الرسالة في آخر ساعة: منكررهاش (زرار «دلوقتي» أو الكرون)
    if ($l && ($l[0]['text'] ?? '') === $text && ($l[0]['args'] ?? []) === array_map('strval', $args) && (int)($l[0]['t'] ?? 0) > time() - 3600) return;
    array_unshift($l, ['t' => time(), 'agent' => $agent, 'text' => $text, 'args' => array_map('strval', $args), 'link' => $link]);
    save_setting('agent_log_' . $wid, json_encode(array_slice($l, 0, 40), JSON_UNESCAPED_UNICODE));
}

/** هدف خطة الأسبوع: الخطة نفسها بتتكتب من قاعدة معرفة الشركة جوه cpl_create */
function agent_content_goal(int $wid): string
{
    $name = (string)(ws('name') ?? '');
    $head = "Weekly social media content for {$name}. STRICT RULE: every topic and every post must come from the company facts below (its real services, products, sector, audience and proof). "
        . 'Never write generic topics that do not mention this company\'s actual services or sector (for example generic customer-service or marketing tips). '
        . 'Mix: the company services and products, value for its real audience in its own sector, proof (projects, results, certifications), and engagement. '
        . "Do not invent prices, numbers or offers.\n\nCOMPANY FACTS:\n";
    $kb = function_exists('kb_compile') ? trim(kb_compile($wid, '', true)) : '';
    if ($kb === '' && function_exists('ai_kb_brief_text')) $kb = trim(ai_kb_brief_text($wid));
    return $head . mb_substr($kb, 0, 3000 - mb_strlen($head) - 5);
}

/** خدمات الشركة وجمهورها من قاعدة المعرفة، عشان الخطة تتبني عليهم */
function agent_content_kb(int $wid): array
{
    $k = function_exists('kb_get') ? kb_get($wid) : [];
    $svc = [];
    foreach ((array)($k['services']['rows'] ?? []) as $r) { $n = trim((string)($r['name'] ?? '')); if ($n !== '') $svc[] = $n; if (count($svc) >= 20) break; }
    $aud = trim(implode("\n", array_filter(array_map(function ($v) { return is_string($v) ? trim($v) : ''; }, (array)($k['audience'] ?? [])))));
    $about = trim(implode("\n", array_filter(array_map(function ($v) { return is_string($v) ? trim($v) : ''; }, (array)($k['company'] ?? [])))));
    return ['services' => $svc, 'audience' => $aud, 'about' => $about];
}

/**
 * وكيل المحتوى (من الكرون): لو متفعّل والنهارده يومه ولسه معملش خطة الأسبوع ده، يعمل خطة.
 * بيرجّع 1 لو عمل خطة. الخطة بتتولد في الخلفية (cpl_tick) وبتقف «للمراجعة»: مفيش نشر من غير موافقة.
 */
function agent_content_tick(int $wid, bool $force = false): int
{
    $c = agent_cfg($wid);
    if (!$force && !$c['content_on']) return 0;
    // قفل واحد للزر والتشغيل الدوري معًا: لا خطة ثانية والأولى ما زالت تُكتب. -1 = جارية بالفعل
    @mkdir(UPLOADS_DIR . '/cache', 0750, true); $lk = @fopen(UPLOADS_DIR . '/cache/agent_run_' . $wid . '.lock', 'c+');
    if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) { if ($lk) fclose($lk); return -1; }
    try {
        if ((int)stream_get_contents($lk) > time() - 180) return -1;
        try { $q = db()->prepare("SELECT 1 FROM cp_plans WHERE workspace_id = ? AND status = 'generating' AND goal LIKE 'Weekly social media content for%' AND updated_at > NOW() - INTERVAL 15 MINUTE LIMIT 1"); $q->execute([$wid]); if ($q->fetchColumn()) return -1; } catch (Throwable $e) {}
        $n = agent_content_run($wid, $force);
        if ($n) { rewind($lk); ftruncate($lk, 0); fwrite($lk, (string)time()); fflush($lk); }
        return $n;
    } finally { flock($lk, LOCK_UN); fclose($lk); }
}

function agent_content_run(int $wid, bool $force): int
{
    $c = agent_cfg($wid);
    if (!$force && !$c['content_on']) return 0;
    if (!function_exists('cpl_create')) return 0;
    $now = new DateTime('now', new DateTimeZone(site_timezone()));
    if (!$force && ((int)$now->format('w') !== $c['content_day'] || (int)$now->format('G') < 8)) return 0;
    $week = $now->format('o-W');
    if (!$force && (string)setting('agent_content_week_' . $wid, '') === $week) return 0;
    // نعلّم الأسبوع الأول: لو حصل خطأ منكررش المحاولة كل دقيقة ونصرف رصيد
    if (!$force) save_setting('agent_content_week_' . $wid, $week);

    if (function_exists('ai_kb_brief_text') && function_exists('kb_compile') && ai_kb_brief_text($wid) === '' && trim(kb_compile($wid, '', true)) === '') {
        agent_log_add($wid, 'content', 'وكيل المحتوى مستناك: ضيف معلومات الشركة في قاعدة المعرفة عشان يقدر يكتب خطة الأسبوع.', [], 'index.php?p=knowledge');
        return 0;
    }
    if (function_exists('ai_budget') && function_exists('ai_month_spend')) {
        $b = ai_budget($wid);
        if ($b > 0 && ai_month_spend($wid) >= $b) {
            agent_log_add($wid, 'content', 'وكيل المحتوى وقف خطة الأسبوع: ميزانية الذكاء الاصطناعي للشهر خلصت.', [], 'index.php?p=connectors');
            return 0;
        }
    }
    try {
        $pid = cpl_create([
            'goal' => agent_content_goal($wid), 'count' => $c['content_count'],
            'services' => ($kbx = agent_content_kb($wid))['services'], 'audience' => $kbx['audience'], 'about' => $kbx['about'],
            'name' => t('خطة الأسبوع %s', $now->format('d/m')),
            'lang_li' => $c['content_lang'], 'lang_x' => $c['content_lang'], 'lang_img' => $c['content_lang'], 'lang_vo' => $c['content_lang'],
            'video' => false,
        ]);
    } catch (Throwable $e) {
        agent_log_add($wid, 'content', 'وكيل المحتوى معرفش يعمل خطة الأسبوع: %s', [mb_substr($e->getMessage(), 0, 160)]);
        return 0;
    }
    if ($force) save_setting('agent_content_week_' . $wid, $week); // الطلب اليدوي يُحسب بعد نجاحه فقط
    log_activity('content.agent_plan', 'plan #' . $pid);
    agent_log_add($wid, 'content', 'وكيل المحتوى كتب خطة الأسبوع (%s منشورات) وهي مستنية موافقتك.', [(string)$c['content_count']], 'index.php?p=content_plan&plan=' . $pid);
    return 1;
}

/** بداية النهارده بتوقيت الشركة (timestamp) */
function agent_today_start(): int
{
    $d = new DateTime('today', new DateTimeZone(site_timezone()));
    return $d->getTimestamp();
}

/**
 * «فريقك النهارده»: أرقام حقيقية لكل وكيل.
 * بيرجّع ['agents' => [key => عدد], 'lines' => [['agent' => key, 'text' => نص أصلي, 'n' => عدد], ...]]
 */
function agent_today(int $wid): array
{
    static $cache = [];
    if (isset($cache[$wid])) return $cache[$wid];
    $keys = function_exists('ai_team_keys') ? ai_team_keys() : [];
    $agents = array_fill_keys($keys, 0);
    $lines = [];
    $since = agent_today_start();
    $sinceSql = date('Y-m-d H:i:s', $since);
    $add = function (string $agent, string $text, int $n) use (&$agents, &$lines) {
        if ($n <= 0) return;
        if (isset($agents[$agent])) $agents[$agent] += $n;
        $lines[] = ['agent' => $agent, 'text' => $text, 'n' => $n];
    };

    // التواصل: من سجل الرد الذكي (ردود اتبعتت، مسودات، تحويل للفريق)
    $sent = $drafts = $hand = 0;
    $alog = json_decode((string)setting('ai_agent_log_' . $wid, ''), true); // نفس سجل views/ai_agent.php (مش متحمّل في الرئيسية)
    foreach (is_array($alog) ? $alog : [] as $r) {
        if ((int)($r['t'] ?? 0) < $since) continue;
        if (!empty($r['handoff'])) $hand++;
        elseif (trim((string)($r['out'] ?? '')) !== '') { if (!empty($r['draft'])) $drafts++; else $sent++; }
    }
    $add('communications', 'رد على %s رسالة وتعليق', $sent);
    $add('communications', 'جهّز %s رد للمراجعة', $drafts);
    $add('communications', 'حوّل %s محادثة للفريق', $hand);

    // المحتوى والنشر: منشورات خطط المحتوى اللي اتكتبت/اتجدولت النهارده
    try {
        $q = db()->prepare("SELECT i.status, COUNT(*) FROM cp_items i WHERE i.workspace_id = ? AND i.updated_at >= ? AND i.linkedin IS NOT NULL AND (i.status NOT IN ('draft', 'approved') OR EXISTS (SELECT 1 FROM cp_plans p WHERE p.id = i.plan_id AND p.created_at >= ?)) GROUP BY i.status"); // «كُتبت»: من خطط أُنشئت اليوم، لا منشور قديم عُدّل اليوم
        $q->execute([$wid, $sinceSql, $sinceSql]);
        $st = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        $add('content', 'كتب %s منشور', (int)($st['draft'] ?? 0) + (int)($st['approved'] ?? 0));
        $add('publishing', 'نشر %s منشور', (int)($st['published'] ?? 0));
    } catch (Throwable $e) {
    }

    // العملاء: ما جمعه النظام وحده من الرسائل والتعليقات والنماذج، لا ما أضافه عضو بيده
    try {
        $q = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND created_at >= ? AND created_by IS NULL AND source NOT IN ('manual','import','sheet')");
        $q->execute([$wid, $sinceSql]);
        $add('crm', 'ضاف %s عميل محتمل جديد', (int)$q->fetchColumn());
    } catch (Throwable $e) {
    }

    // المناقصات: مناقصات جديدة ظهرت النهارده
    try {
        if (!function_exists('module_enabled') || module_enabled('tenders')) {
            $ids = function_exists('mi_match') ? array_column(mi_match()['ids'] ?? [], 0) : []; // المطابقة لكلمات الشركة فقط (محفوظة ساعة، بلا ذكاء اصطناعي)
            if ($ids) { $q = db()->prepare('SELECT COUNT(*) FROM tenders WHERE first_seen >= ? AND id IN (' . implode(',', array_map('intval', $ids)) . ')'); $q->execute([$sinceSql]);
                $add('tenders', 'لقى %s مناقصة جديدة', (int)$q->fetchColumn()); }
        }
    } catch (Throwable $e) {
    }

    // الإعلانات والأتمتة: ما سُجّل بلا عضو فقط (نفّذه النظام). ما فعله عضو بنفسه ليس إنجاز وكيل
    try {
        $map = function_exists('ai_team_action_map') ? ai_team_action_map() : [];
        $q = db()->prepare('SELECT action, COUNT(*) AS n FROM activity_log WHERE workspace_id = ? AND created_at >= ? AND user_id IS NULL GROUP BY action');
        $q->execute([$wid, $sinceSql]);
        $acts = ['ads' => 0, 'analytics' => 0, 'automation' => 0];
        $qa = db()->prepare('SELECT COUNT(*) FROM alerts WHERE workspace_id = ? AND created_at >= ?'); $qa->execute([$wid, gmdate('Y-m-d H:i:s', $since)]); $acts['analytics'] = (int)$qa->fetchColumn();
        foreach ($q->fetchAll() as $r) {
            if (ai_team_passive((string)$r['action'])) continue; // فتح صفحة أو حفظ إعداد ليس عملًا
            foreach ($acts as $k => $_) {
                foreach ($map[$k] ?? [] as $p) if (strpos((string)$r['action'], $p) === 0) { $acts[$k] += (int)$r['n']; break 2; }
            }
        }
        $add('ads', 'نفّذ %s مهمة في الإعلانات', $acts['ads']);
        $add('analytics', 'جهّز %s تقرير وتنبيه', $acts['analytics']);
        $add('automation', 'شغّل %s أتمتة', $acts['automation']);
    } catch (Throwable $e) {
    }

    return $cache[$wid] = ['agents' => $agents, 'lines' => $lines];
}

/** معلومات عرض كل وكيل: لون، صفحة، وصف قصير لما يكون مفيش شغل */
function agent_meta(): array
{
    return [
        'content'        => ['#078248', 'content_plan', 'بيكتب المحتوى ويخطط الأسبوع'],
        'publishing'     => ['#078248', 'posts', 'بيجدول وينشر على حساباتك'],
        'ads'            => ['#078248', 'ads', 'بيتابع حملاتك الإعلانية'],
        'analytics'      => ['#078248', 'analytics', 'بيقرا الأرقام ويطلّع التنبيهات'],
        'tenders'        => ['#078248', 'tenders', 'بيدوّر على المناقصات المناسبة'],
        'crm'            => ['#078248', 'prospects', 'بيجمع العملاء المحتملين'],
        'automation'     => ['#078248', 'automations', 'بيشغّل المهام التلقائية'],
        'communications' => ['#078248', 'inbox', 'بيرد على الرسايل والتعليقات'],
    ];
}

/** كارت «فريقك النهارده» للرئيسية */
function agent_today_card(int $wid): string
{
    $today = agent_today($wid);
    $names = function_exists('ai_team_overlay_names') ? ai_team_overlay_names() : [];
    $meta = agent_meta();
    $cfg = agent_cfg($wid);
    // عمليات التطبيقات المربوطة (ChatGPT وClaude وغيرهما): الأكبر من العددين، فلا يُحسب العمل نفسه مرتين
    foreach ((array)ail_state($wid)['ag'] as $k => $c) if ((int)$c > (int)($today['agents'][$k] ?? 0)) { $today['agents'][$k] = (int)$c; $today['lines'] = array_values(array_filter($today['lines'], function ($l) use ($k) { return $l['agent'] !== $k; })); $today['lines'][] = ['agent' => $k, 'n' => (int)$c, 'text' => '%s عملية بطلب من المساعدين']; }
    $by = [];
    foreach ($today['lines'] as $l) $by[$l['agent']][] = $l;
    // السجل: آخر 7 أيام، ومن غير تكرار نفس الرسالة ورا بعض
    $log = []; $prev = null;
    foreach (agent_log($wid) as $r) {
        if ((int)($r['t'] ?? 0) < time() - 7 * 86400) continue;
        $sig = ($r['text'] ?? '') . '|' . implode(',', (array)($r['args'] ?? []));
        if ($sig === $prev) continue;
        $prev = $sig; $log[] = $r;
        if (count($log) >= 5) break;
    }
    $days = [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')];
    $canEdit = can('posts.create') && can('ai.use') && module_enabled('studio');
    // لا نعرض وكيل قسم متوقف أو بلا صلاحية
    foreach ($meta as $mk => $mv) { $pm = function_exists('page_module') ? page_module($mv[1]) : null; $pp = function_exists('page_permission') ? page_permission($mv[1]) : null; if (($pm && !module_enabled($pm)) || ($pp && !can($pp))) unset($meta[$mk]); }
    $total = 0; foreach ($today['lines'] as $l) if (isset($meta[$l['agent']])) $total += (int)$l['n'];
    ob_start(); ?>
<style>
/* امتداد للوحة البث: العدد الكلي هناك وحده، وهنا نصيب كل وكيل في صف واحد */
.dh-team #ai-live{border-end-start-radius:0!important;border-end-end-radius:0!important;border-bottom:0!important;padding-bottom:12px}
#agent-today{padding:0 22px 14px;border-top:0!important;border-start-start-radius:0!important;border-start-end-radius:0!important}
#agent-today .at-grid{display:grid;grid-template-columns:repeat(var(--n),minmax(0,1fr));border-top:1px solid rgb(var(--ink-100));padding-top:10px;gap:4px}
#agent-today .at-tile{display:block;min-width:0;padding:8px 10px;border-radius:10px;font-size:13px;color:rgb(var(--ink-500))}
#agent-today .at-tile:hover{background:rgb(var(--ink-50))}#agent-today .at-tile:focus-visible{outline:2px solid rgb(var(--brand-500));outline-offset:-2px}
#agent-today .at-top{display:flex;align-items:center;gap:7px}#agent-today .at-top span{flex:1;min-width:0}
#agent-today .at-dot{flex:none;width:8px;height:8px;border-radius:50%;background:rgb(var(--ink-300))}#agent-today .on .at-dot{background:#078248}
#agent-today .on .at-top{font-weight:700;color:rgb(var(--ink-900))}#agent-today .at-top b{font-size:16px;font-weight:800;font-variant-numeric:tabular-nums}
#agent-today .at-lines{display:block;font-size:12px;line-height:1.5;margin-top:2px;color:rgb(var(--ink-600))}
#agent-today .at-more>summary{display:flex;flex-wrap:wrap;align-items:center;gap:8px;min-height:40px;margin-top:6px;cursor:pointer;list-style:none;font-size:13px;font-weight:600;color:rgb(var(--ink-700))}#agent-today .at-more>summary::-webkit-details-marker{display:none}
#agent-today .at-more>summary>svg:last-child{margin-inline-start:auto;transform:rotate(90deg);transition:transform .16s}#agent-today .at-more[open]>summary>svg:last-child{transform:rotate(-90deg)}
#agent-today .at-bottom{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:20px 32px;padding:10px 0 8px}
#agent-today h3{font-size:14px;font-weight:700;color:rgb(var(--ink-900));margin-bottom:10px}
#agent-today .at-log li{display:flex;gap:10px;padding-bottom:10px;font-size:13px}#agent-today .at-log .at-dot{margin-top:6px;background:#078248}
#agent-today .at-log time{display:block;font-size:12px;color:rgb(var(--ink-500));text-align:start}#agent-today .at-log a{color:rgb(var(--brand-700));font-weight:500}
#agent-today .at-empty,#agent-today .at-note{font-size:12.5px;line-height:1.6;color:rgb(var(--ink-500))}
#agent-today .at-status{font-size:12px;font-weight:600;padding:3px 9px;border-radius:999px;background:rgb(var(--ink-100));color:rgb(var(--ink-600))}#agent-today .at-status.on{background:rgb(var(--brand-600)/.12);color:rgb(var(--brand-700))}
#agent-today form{display:grid;gap:12px}#agent-today .at-row,#agent-today .at-btns{display:flex;align-items:center;gap:10px;flex-wrap:wrap;font-size:13px;color:rgb(var(--ink-700))}
#agent-today .at-row select,#agent-today .at-row input[type=number]{border:1px solid rgb(var(--ink-200));border-radius:10px;padding:5px 10px;font-size:13px}#agent-today .at-row input[type=number]{width:70px}
#agent-today .at-sw{position:relative;display:inline-flex;align-items:center;gap:10px;cursor:pointer;font-size:13px;font-weight:600;color:rgb(var(--ink-900))}
#agent-today .at-sw input{position:absolute;opacity:0;pointer-events:none}
#agent-today .at-sw i{width:40px;height:22px;border-radius:999px;background:rgb(var(--ink-300));position:relative;transition:background .16s;flex:none}
#agent-today .at-sw i::after{content:"";position:absolute;top:3px;inset-inline-start:3px;width:16px;height:16px;border-radius:50%;background:#fff;transition:inset-inline-start .16s}
#agent-today .at-sw input:checked+i{background:#078248}#agent-today .at-sw input:checked+i::after{inset-inline-start:21px}#agent-today .at-sw input:focus-visible+i{outline:2px solid #078248;outline-offset:2px}
@media(max-width:1279px){#agent-today .at-grid{grid-template-columns:repeat(4,minmax(0,1fr))}}
@media(max-width:640px){#agent-today{padding-inline:16px}#agent-today .at-grid{grid-template-columns:repeat(2,minmax(0,1fr))}#agent-today .at-tile{padding:10px 6px}}
</style>
<section class="card" id="agent-today" aria-label="<?= e(t('فريقك النهارده')) ?>">
  <div class="at-grid" style="--n:<?= max(1, count($meta)) ?>">
    <?php foreach ($meta as $k => [$color, $page, $desc]): $n = (int)($today['agents'][$k] ?? 0); /* من لم يعمل اليوم: اسمه فقط، بلا صفر */ ?>
    <a class="at-tile<?= $n ? ' on' : '' ?>" href="<?= e(url($page)) ?>" title="<?= e(t($desc)) ?>"><span class="at-top"><i class="at-dot"></i><span class="truncate"><?= e($names[$k] ?? $k) ?></span><?php if ($n): ?><b><?= $n ?></b><?php endif; ?></span><?php foreach ($by[$k] ?? [] as $l): if ($l['text'] === '%s عملية بطلب من المساعدين') continue; /* العدد نفسه بجوار الاسم */ ?><span class="at-lines"><?= e(t($l['text'], $l['n'])) ?></span><?php endforeach; ?></a>
    <?php endforeach; ?>
  </div>
  <details class="at-more"><summary><?= ui_icon('sliders', 'w-4 h-4') ?><?= e($canEdit ? t('سجل الوكلاء ووكيل المحتوى') : t('سجل الوكلاء')) ?><?php if ($canEdit): ?><span class="at-status<?= $cfg['content_on'] ? ' on' : '' ?>"><?= e($cfg['content_on'] ? t('شغّال · كل %s', $days[$cfg['content_day']]) : t('متوقف')) ?></span><?php endif; ?><?= ui_icon('chevron', 'w-4 h-4') ?></summary>
  <div class="at-bottom">
    <div>
      <h3><?= e(t('آخر حاجات عملها الوكلاء لوحدهم')) ?></h3>
      <?php if ($log): ?>
      <ul class="at-log">
        <?php foreach ($log as $r): $txt = t((string)$r['text'], ...array_map('strval', (array)($r['args'] ?? []))); ?>
        <li><i class="at-dot"></i>
          <div><?php if (!empty($r['link'])): ?><a href="<?= e((string)$r['link']) ?>"><?= e($txt) ?></a><?php else: ?><span><?= e($txt) ?></span><?php endif; ?>
          <time dir="ltr"><?= e(fmt_date(gmdate('c', (int)$r['t']), 'd/m · H:i')) ?></time></div>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?>
      <p class="at-empty"><?= e($canEdit && !$total ? t('لسه الوكلاء معملوش حاجة لوحدهم. شغّل وكيل المحتوى وهيبدأ يكتب لك كل أسبوع.') : t('لم ينفّذ الوكلاء شيئًا وحدهم في آخر 7 أيام.')) ?></p>
      <?php endif; ?>
    </div>

    <?php if ($canEdit): ?><div>
      <h3><?= e(t('وكيل المحتوى')) ?></h3>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="action" value="agent_content">
        <label class="at-sw"><input type="checkbox" name="content_on" value="1" <?= $cfg['content_on'] ? 'checked' : '' ?>><i></i><?= e(t('يكتب خطة محتوى كل أسبوع لوحده')) ?></label>
        <div class="at-row">
          <label><?= e(t('يوم النشر')) ?> <select name="content_day"><?php foreach ($days as $i => $dn): ?><option value="<?= $i ?>" <?= $cfg['content_day'] === $i ? 'selected' : '' ?>><?= e($dn) ?></option><?php endforeach; ?></select></label>
          <label><?= e(t('عدد المنشورات')) ?> <input type="number" name="content_count" min="3" max="14" value="<?= (int)$cfg['content_count'] ?>"></label>
        </div>
        <div class="at-btns">
          <button class="btn-primary"><?= e(t('حفظ')) ?></button>
          <button name="run_now" value="1" class="btn-ghost" data-ctpl="<?= e(t('ستُكتب الآن خطة من %s منشورات بالذكاء الاصطناعي، وتُخصم تكلفتها من رصيدك. هل تتابع؟')) ?>" data-confirm="<?= e(t('ستُكتب الآن خطة من %s منشورات بالذكاء الاصطناعي، وتُخصم تكلفتها من رصيدك. هل تتابع؟', (int)$cfg['content_count'])) ?>"><?= e(t('اكتب خطة دلوقتي')) ?></button>
        </div>
        <p class="at-note"><?= e(t('الخطة بتتكتب من ملف شركتك وبتستنى موافقتك في «خطة المحتوى». مفيش حاجة بتتنشر من غير ما توافق.')) ?></p>
      </form>
    </div><?php endif; ?>
  </div></details>
</section>
<?php
    return (string)ob_get_clean();
}

/**
 * طبقة تصميم موحّدة لباقي أقسام الرئيسية (نفس لغة «فريقك النهارده»):
 * كروت أنعم، عناوين أوضح، وبطاقات داخلية بشريط لون لكل عنصر. CSS بس، من غير ما نغيّر منطق الأقسام.
 */
function dash_v2_style(): string
{
    return <<<'CSS'
<style>
/* سطح واحد هادئ لكل البطاقات، ومسافة واحدة بين الأقسام */
main{--dg:16px}
:is(.dk,.ht,.d2-c,.dj,.hs,[data-dv=setup],#dash-grid>.card){border-radius:16px!important;box-shadow:none!important}
:is([data-dv=setup],.hs){margin-bottom:var(--dg)!important}.hs{padding:18px 20px!important}.dh-team{margin-bottom:var(--dg)!important}
:is(.d2-c,.dj)>header{display:flex;flex-wrap:wrap;align-items:center;gap:4px 10px;margin-bottom:10px}:is(.d2-c,.dj)>header>b{flex:1 1 auto;font-size:16px;font-weight:700;color:rgb(var(--ink-900))}:is(.d2-c,.dj)>header>small{font-size:13px;color:rgb(var(--ink-500))}
.d2-c>header .btn-ghost{padding:6px 12px!important;font-size:13px}

/* خطوات الإعداد: ما بقي منها فقط */
[data-dv=setup]{padding:16px 20px!important}[data-dv=setup]>div:first-child{margin-bottom:12px!important}[data-dv=setup] .bg-gradient-to-l{background:#078248!important}[data-dv=setup] a{padding:8px 14px!important}

/* شريط الأرقام الواحد */
.dk{display:grid;grid-template-columns:repeat(var(--n),minmax(0,1fr));margin-bottom:var(--dg);overflow:hidden}
.dk>:not(.dash-tg){position:relative;display:flex;flex-direction:column;gap:3px;min-width:0;padding:16px 20px;border-inline-start:1px solid rgb(var(--ink-100));transition:background .16s}.dk>:first-child{border-inline-start:0!important}.dk>a:hover{background:rgb(var(--ink-50))}.dk>a:focus-visible{outline:2px solid rgb(var(--brand-500));outline-offset:-3px;border-radius:14px}
.dk span{font-size:13px;color:rgb(var(--ink-500))}.dk strong{font-size:26px;line-height:1.3;font-weight:700;color:rgb(var(--ink-900));align-self:flex-start;max-width:100%;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}.dk small{font-size:12.5px;color:rgb(var(--ink-500))}.dk small.up{color:rgb(var(--lime-700))}.dk small.dn{color:rgb(var(--red-600))}
.dk>a>svg{position:absolute;inset-inline-end:16px;top:40px;width:64px;height:26px;color:rgb(var(--brand-600))}.dk div i{display:block;height:14px;width:60%;border-radius:6px;background:rgb(var(--ink-100));margin:5px 0}.dk div i+i{height:24px;width:40%}
@media(max-width:1279px){.dk>a>svg{display:none}}
@media(max-width:1023px){.dk{grid-template-columns:repeat(2,minmax(0,1fr))}.dk>:not(.dash-tg){padding:14px 16px;border-inline-start:0;border-top:1px solid rgb(var(--ink-100))}.dk>:nth-child(-n+2){border-top:0}.dk>:nth-child(even){border-inline-start:1px solid rgb(var(--ink-100))}.dk>:nth-child(odd):nth-last-child(1 of :not(.dash-tg)){grid-column:1/-1}.dk strong{font-size:22px}}
body.dash-editing .dk{overflow:visible}

/* العمودان: ما يحتاج إجراءً في الأوسع، والتقويم والأهداف في الأضيق. آخر بطاقة في كل عمود تكمل ارتفاعه */
#dash-2{display:grid;gap:var(--dg);margin-bottom:var(--dg)}#dash-2>div{display:flex;flex-direction:column;gap:var(--dg);min-width:0}#dash-2>div:not(:has(>[data-w]:not(.dash-off))){display:none}body.dash-editing #dash-2>div:has(>[data-w]){display:flex}
@media(min-width:1024px){#dash-2:not(.lite):has(>.d2-a>[data-w]:not(.dash-off)):has(>.d2-b>[data-w]:not(.dash-off)){grid-template-columns:minmax(0,1.75fr) minmax(0,1fr)}#dash-2:not(.lite)>div>:nth-last-child(1 of [data-w]:not(.dash-off)){flex:1 0 auto}#dash-2.lite>.d2-b:not(:has(>.slim)){flex-direction:row}#dash-2.lite>.d2-b:not(:has(>.slim))>*{flex:1 1 0;min-width:0}}
.d2-c{padding:18px 20px!important}.d2-c.slim{padding-block:12px!important}.d2-c.slim>header{margin:0}
.d2-c #dash-week{gap:4px!important}#dash-week>div{border-radius:10px!important;padding:6px 0!important;border-color:transparent!important;background:none!important}#dash-week>div:first-child{background:rgb(var(--brand-500)/.1)!important}#dash-week .wk-l{display:none}#dash-week .wk-s{display:inline!important}
.d2-p{display:flex;align-items:center;gap:12px;padding:10px 0;border-top:1px solid rgb(var(--ink-100))}#dash-week+.d2-p{margin-top:12px}.d2-p>span{flex:1;min-width:0}.d2-p b{display:block;font-size:14px;font-weight:500;color:rgb(var(--ink-900));overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:start}.d2-p:hover b,.d2-r:hover b{color:rgb(var(--brand-700))}.d2-p small{font-size:12.5px;color:rgb(var(--ink-500))}.d2-p i{display:flex;gap:4px}
.d2-n{margin-top:10px;font-size:13px;color:rgb(var(--ink-500))}.d2-p+.d2-n{margin-top:0;padding-top:10px;border-top:1px solid rgb(var(--ink-100))}
.d2-r{display:flex;align-items:center;gap:10px;min-height:42px;border-top:1px solid rgb(var(--ink-100));font-size:14px;color:rgb(var(--ink-500))}.d2-r time{flex:none;min-width:72px;font-weight:600;color:rgb(var(--ink-900));font-variant-numeric:tabular-nums}.d2-r svg{flex:none}.d2-r b{font-weight:500;color:rgb(var(--ink-900));white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0}.d2-r small{flex:1;min-width:0;font-size:12.5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:end}

/* رحلة الشركة: خطوات في سطر واحد، بلا أرقام مكررة */
.dj{padding:16px 20px!important;margin-top:var(--dg)}.dj>header{flex-wrap:nowrap}.dj>header>b{flex:none!important}.dj .dash-fb{margin-inline-start:auto}.dj ol{display:grid;grid-auto-flow:column;grid-auto-columns:minmax(0,1fr);gap:4px}.dj li>*{display:flex;align-items:center;gap:10px;padding:8px;border-radius:10px;min-width:0}.dj li>a:hover{background:rgb(var(--ink-50))}
.dj i{flex:none;display:grid;place-items:center;width:28px;height:28px;border-radius:50%;font-style:normal;font-size:13px;font-weight:700;background:rgb(var(--ink-100));color:rgb(var(--ink-700))}.dj .ok i{background:#078248;color:#fff}.dj .nx>*{background:rgb(var(--brand-500)/.08)}.dj .nx i{background:rgb(var(--ink-900));color:rgb(var(--surface))}
.dj li span span,.dj li a>span{min-width:0}.dj li b{display:block;font-size:14px;font-weight:600;color:rgb(var(--ink-900))}.dj li small{display:block;font-size:12.5px;color:rgb(var(--ink-500))}.dj .nx small{color:rgb(var(--brand-700))}
@media(max-width:1023px){.dj ol{grid-auto-flow:row;grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:640px){.dj ol{grid-template-columns:minmax(0,1fr)}}

/* شبكة البطاقات: كل صف يملأ عرضه، والفارغة سطر واحد في آخر الشبكة */
#dash-grid{display:grid;gap:var(--dg);align-items:stretch}
@media(min-width:768px){#dash-grid{grid-template-columns:repeat(6,minmax(0,1fr))}#dash-grid>*{grid-column:span 3}#dash-grid>.dgo{grid-column:1/-1}}
@media(min-width:1024px){#dash-grid>*,#dash-grid>.dgo{grid-column:span 2}#dash-grid>.dg3{grid-column:span 3}#dash-grid>.dg6{grid-column:1/-1}}
#dash-grid>.card>div:first-child{padding:16px 20px 12px!important}#dash-grid>.card>div:first-child>b{font-size:16px!important;font-weight:700!important;color:rgb(var(--ink-900))!important}
body:not(.dash-editing) #dash-grid>.dash-z{order:9;display:flex;flex-wrap:wrap;align-items:center;gap:0 12px;padding:12px 20px}body:not(.dash-editing) #dash-grid>.dash-z>*{padding:0!important}#dash-grid>.dash-z>div:first-child{gap:12px}#dash-grid>.dash-z>:nth-child(n+2){flex:1;min-width:160px}#dash-grid>.dash-z .link{white-space:nowrap}

/* كروت الشبكة: صفوف أوضح وخط زمني لنشاط الفريق */
#dash-grid>.card>.border-t{padding-inline:20px!important;transition:background .15s}
#dash-grid>.card>a:hover{background:rgb(var(--ink-50))}
#dash-grid>.card>p.text-ink-500{padding-inline:20px!important}

/* شريط «لم يتم الربط» */
.no-api-wrap>*{border-radius:20px!important}

/* ما يحتاجك الآن */
.ht{padding:18px 20px!important}.ht:has(>.ht-e:not([hidden])){display:flex;flex-wrap:wrap;align-items:center;gap:0 14px;padding-block:12px!important}.ht:has(>.ht-e:not([hidden]))>header{margin:0;order:0}.ht:has(>.ht-e:not([hidden]))>ul:not(:has(li:not([hidden]))){display:none}#dash-2 .ht:has(>.ht-e:not([hidden])){flex-grow:0!important}
.ht>header{display:flex;align-items:center;gap:8px;margin-bottom:6px}.ht>header b{font-size:16px;font-weight:700;color:rgb(var(--ink-900))}
.ht-c{min-width:24px;text-align:center;border-radius:999px;background:rgb(var(--ink-100));color:rgb(var(--ink-700));font-size:12px;font-weight:700;padding:2px 8px}
.ht li{display:flex;align-items:center;gap:12px;padding:8px 0;border-top:1px solid rgb(var(--ink-100))}.ht li[hidden]{display:none}.ht li:first-child{border-top:0}
.ht-i{flex:none;width:36px;height:36px;border-radius:12px;display:grid;place-items:center;background:rgb(var(--ink-100));color:rgb(var(--ink-600))}.ht-i.red{background:rgb(var(--red-500)/.12);color:rgb(var(--red-600))}
.ht-t{flex:1;min-width:0}.ht-t b{display:block;font-size:14px;font-weight:600;color:rgb(var(--ink-900));overflow-wrap:anywhere;text-align:start}.ht-t small{display:block;font-size:12.5px;color:rgb(var(--ink-500));overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:start}
.ht-b{display:flex;align-items:center;gap:6px;flex:none}.ht-b a{padding:7px 14px!important;font-size:13px}.ht-b button{width:36px;height:36px;border-radius:10px;display:grid;place-items:center;color:rgb(var(--ink-500))}.ht-b button:hover{background:rgb(var(--ink-100));color:rgb(var(--ink-900))}
.ht-e{display:flex;align-items:center;gap:8px;font-size:14px;color:rgb(var(--lime-700));padding:6px 0}.ht-e[hidden]{display:none}
.ht-u{flex:1;font-size:13px;color:rgb(var(--ink-500))}
/* الجوال: الصف كله يفتح المهمة، ويبقى التأجيل والإنجاز بجانبه */
@media(max-width:640px){.ht{padding:16px!important}.ht li{position:relative;gap:10px;padding:10px 0}.ht li>.ht-t small{white-space:nowrap}.ht li>.ht-b{gap:0}.ht li>.ht-b a{position:static;min-height:0;width:0;padding:0!important;border:0!important;background:none!important;box-shadow:none!important;font-size:0;outline:0}.ht li>.ht-b a::after{content:"";position:absolute;inset:2px -6px;border-radius:10px}.ht li>.ht-b a:focus-visible::after{outline:3px solid #0cd273}.ht li>.ht-b a:active::after{background:rgb(var(--ink-900)/.06)}.ht li>.ht-b button{position:relative;z-index:1;width:40px;height:44px}}
@media(max-width:640px){.dv-pr{width:100%;order:3}[data-dv=setup] .flex-1{min-width:0}}
/* أهداف الشهر */
.hp-b{display:grid;grid-template-columns:1fr auto;gap:4px 12px;font-size:13px;color:rgb(var(--ink-700));margin-bottom:12px}.hp-b:last-child{margin-bottom:0}.hp-b bdi{color:rgb(var(--ink-500));font-variant-numeric:tabular-nums}.hp-b i{grid-column:1/-1;height:8px;border-radius:99px;background:rgb(var(--ink-100));overflow:hidden}.hp-b u{display:block;height:100%;border-radius:99px;background:#078248}.hp-b u.late{background:#f59e0b}
.dqa{position:relative}.dqa>summary{list-style:none;cursor:pointer;display:inline-flex;align-items:center;gap:6px}.dqa>summary::-webkit-details-marker{display:none}.dqa>div{position:absolute;z-index:30;top:calc(100% + 6px);inset-inline-start:0;min-width:190px;padding:6px;border-radius:14px;border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));box-shadow:0 12px 32px rgb(0 0 0/.14)}.dqa>div a{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;font-size:14px;color:rgb(var(--ink-800))}.dqa>div a:hover{background:rgb(var(--ink-100))}
@media(min-width:641px){.dqa>div{inset-inline-start:auto;inset-inline-end:0}}
#home-last a{display:flex;align-items:center;gap:10px;padding:10px 22px;border-top:1px solid rgb(var(--ink-100));font-size:14px;color:rgb(var(--ink-800))}#home-last a span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}#home-last a small{font-size:12px;color:rgb(var(--ink-500))}
/* فريق الوكلاء: مطوي على الجوال */
.dh-team>summary{display:none;list-style:none}.dh-team>summary::-webkit-details-marker{display:none}
@media(max-width:767px){.dh-team>summary{display:flex;align-items:center;gap:8px;padding:14px 16px;border:1px solid rgb(var(--ink-200));border-radius:16px;background:rgb(var(--surface));cursor:pointer;margin-bottom:12px}.dh-ch{margin-inline-start:auto;transform:rotate(90deg);transition:transform .2s}.dh-team[open] .dh-ch{transform:rotate(-90deg)}}
.dash-am{display:grid;grid-template-columns:repeat(auto-fit,minmax(104px,1fr));gap:8px}.dash-am>div>div:last-child{overflow-wrap:anywhere}
/* لا نص أصغر من 12 بكسل في الرئيسية */
main .text-\[10px\],main .text-\[11px\],#ai-workforce .aw-tag,#ai-workforce .aw-tst{font-size:12px!important}
</style>
CSS;
}
