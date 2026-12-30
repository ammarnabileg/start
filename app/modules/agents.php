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
    $idleN = count(array_filter(array_keys($meta), function ($k) use ($today) { return empty($today['agents'][$k]); }));
    $busy = count(array_filter(array_intersect_key($today['agents'], $meta)));
    ob_start(); ?>
<style>
#agent-today{--at-b:rgb(var(--ink-200));--at-mut:rgb(var(--ink-500));--at-ink:rgb(var(--ink-900));--at-soft:rgb(var(--ink-50));padding:22px;margin-top:16px}
#agent-today .at-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:18px}
#agent-today .at-title{font-size:19px;font-weight:800;color:var(--at-ink)}
#agent-today .at-sub{font-size:13px;color:var(--at-mut);margin-top:3px}
#agent-today .at-total{display:flex;align-items:center;gap:12px}
#agent-today .at-kpi{display:flex;flex-direction:column;align-items:center;min-width:86px;padding:8px 14px;border:1px solid var(--at-b);border-radius:14px;background:var(--at-soft)}
#agent-today .at-kpi b{font-size:24px;line-height:1.1;font-weight:800;color:var(--at-ink)}
#agent-today .at-kpi span{font-size:11px;color:var(--at-mut)}
#agent-today .at-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}
#agent-today .at-tile{position:relative;display:flex;flex-direction:column;gap:6px;padding:14px 14px 12px;border:1px solid var(--at-b);border-radius:16px;background:rgb(var(--surface));overflow:hidden;transition:border-color .2s,box-shadow .2s,transform .15s}
#agent-today .at-tile::before{content:"";position:absolute;inset-inline-start:0;top:0;bottom:0;width:4px;background:var(--ac);opacity:.18}
#agent-today .at-tile.on::before{opacity:1}
#agent-today .at-tile:hover{border-color:color-mix(in srgb,var(--ac) 45%,transparent);box-shadow:0 8px 22px -14px var(--ac);transform:translateY(-1px)}
#agent-today .at-top{display:flex;align-items:center;justify-content:space-between;gap:8px}
#agent-today .at-name{display:flex;align-items:center;gap:7px;font-size:13px;font-weight:700;color:var(--at-ink)}
#agent-today .at-dot{width:9px;height:9px;border-radius:50%;background:var(--ac);box-shadow:0 0 0 3px color-mix(in srgb,var(--ac) 20%,transparent)}
#agent-today .at-tile:not(.on) .at-dot{background:rgb(var(--ink-300));box-shadow:none}
#agent-today .at-n{font-size:26px;font-weight:800;line-height:1;color:var(--ac)}
#agent-today .at-tile:not(.on) .at-n{color:rgb(var(--ink-500))}
#agent-today .at-lines{display:flex;flex-direction:column;gap:2px;font-size:12px;color:rgb(var(--ink-700))}
#agent-today .at-desc{font-size:12px;color:var(--at-mut)}
#agent-today .at-bottom{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:12px;margin-top:14px}
#agent-today .at-box{border:1px solid var(--at-b);border-radius:16px;padding:16px;background:var(--at-soft)}
#agent-today .at-box h3{font-size:14px;font-weight:700;color:var(--at-ink);margin-bottom:10px;display:flex;align-items:center;gap:8px}
#agent-today .at-log{display:flex;flex-direction:column;gap:0}
#agent-today .at-log li{position:relative;display:flex;gap:10px;padding:0 0 12px;font-size:13px}
#agent-today .at-log li:last-child{padding-bottom:0}
#agent-today .at-log li::before{content:"";position:absolute;inset-inline-start:5px;top:14px;bottom:-2px;width:2px;background:var(--at-b)}
#agent-today .at-log li:last-child::before{display:none}
#agent-today .at-log .at-ldot{flex:none;width:12px;height:12px;margin-top:3px;border-radius:50%;background:var(--ac);border:2px solid rgb(var(--surface));box-shadow:0 0 0 1px var(--ac)}
#agent-today .at-log time{display:block;font-size:11px;color:var(--at-mut)}
#agent-today .at-log a{color:rgb(var(--brand-700));font-weight:500}
#agent-today .at-log a:hover{text-decoration:underline}
#agent-today .at-empty{font-size:13px;color:var(--at-mut)}
#agent-today .at-agent{display:flex;flex-direction:column;gap:12px}
#agent-today .at-status{font-size:11px;font-weight:700;padding:3px 9px;border-radius:999px;background:rgb(var(--ink-100));color:var(--at-mut)}
#agent-today .at-status.on{background:color-mix(in srgb,#078248 14%,transparent);color:#078248}
#agent-today .at-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;font-size:13px;color:rgb(var(--ink-700))}
#agent-today .at-row select,#agent-today .at-row input[type=number]{border:1px solid var(--at-b);border-radius:10px;padding:5px 10px;font-size:13px}
#agent-today .at-row input[type=number]{width:70px}
#agent-today .at-sw{position:relative;display:inline-flex;align-items:center;gap:10px;cursor:pointer;font-weight:600;color:var(--at-ink)}
#agent-today .at-sw input{position:absolute;opacity:0;pointer-events:none}
#agent-today .at-sw i{width:40px;height:22px;border-radius:999px;background:rgb(var(--ink-300));position:relative;transition:background .2s;flex:none}
#agent-today .at-sw i::after{content:"";position:absolute;top:3px;inset-inline-start:3px;width:16px;height:16px;border-radius:50%;background:rgb(var(--surface));transition:inset-inline-start .2s;box-shadow:0 1px 3px rgba(0,0,0,.25)}
#agent-today .at-sw input:checked+i{background:#078248}
#agent-today .at-sw input:checked+i::after{inset-inline-start:21px}
#agent-today .at-sw input:focus-visible+i{outline:2px solid #078248;outline-offset:2px}
#agent-today .at-note{font-size:12px;color:var(--at-mut);line-height:1.6}
#agent-today .at-btns{display:flex;gap:8px;flex-wrap:wrap}
@media(max-width:1100px){#agent-today .at-grid{grid-template-columns:repeat(2,minmax(0,1fr))}#agent-today .at-bottom{grid-template-columns:1fr}}
@media(max-width:520px){#agent-today{padding:16px}#agent-today .at-grid{gap:8px}#agent-today .at-tile{padding:12px}#agent-today .at-n{font-size:22px}}
#agent-today .at-sw{gap:.6rem;align-items:center}#agent-today .at-idle{display:none;font-size:12px;color:var(--at-mut);margin-top:8px}
@media(max-width:640px){#agent-today .at-tile:not(.on){display:none}#agent-today .at-idle{display:block}}
</style>
<section class="card" id="agent-today">
  <div class="at-head">
    <div>
      <h2 class="at-title"><?= e(t('فريقك النهارده')) ?></h2>
      <p class="at-sub"><?= e($total ? t('ملخص اللي عمله كل وكيل من بداية اليوم.') : t('لسه مفيش شغل النهارده. أول ما الوكلاء يشتغلوا هتلاقي الأرقام هنا.')) ?></p>
    </div>
    <div class="at-total">
      <div class="at-kpi"><b><?= (int)$total ?></b><span><?= e(t('مهمة النهارده')) ?></span></div>
      <div class="at-kpi"><b><?= (int)$busy ?>/<?= count($meta) ?></b><span><?= e(t('وكيل اشتغل')) ?></span></div>
    </div>
  </div>

  <div class="at-grid">
    <?php foreach ($meta as $k => [$color, $page, $desc]): $n = (int)($today['agents'][$k] ?? 0); ?>
    <a class="at-tile<?= $n ? ' on' : '' ?>" style="--ac:<?= e($color) ?>" href="<?= e(url($page)) ?>">
      <div class="at-top">
        <span class="at-name"><span class="at-dot"></span><?= e($names[$k] ?? $k) ?></span>
        <span class="at-n"><?= $n ?></span>
      </div>
      <?php if (!empty($by[$k])): ?>
        <div class="at-lines"><?php foreach ($by[$k] as $l): ?><span><?= e(t($l['text'], $l['n'])) ?></span><?php endforeach; ?></div>
      <?php else: ?>
        <div class="at-desc"><?= e(t($desc)) ?></div>
      <?php endif; ?>
    </a>
    <?php endforeach; ?>
  </div>

  <?php if ($idleN): ?><p class="at-idle"><?= e(t('وكلاء بلا مهام اليوم: %s', $idleN)) ?></p><?php endif; ?>
  <div class="at-bottom"<?= $canEdit ? '' : ' style="grid-template-columns:minmax(0,1fr)"' ?>>
    <div class="at-box">
      <h3><?= e(t('آخر حاجات عملها الوكلاء لوحدهم')) ?></h3>
      <?php if ($log): ?>
      <ul class="at-log">
        <?php foreach ($log as $r): $ac = $meta[$r['agent'] ?? '']['0'] ?? '#5C6862'; $txt = t((string)$r['text'], ...array_map('strval', (array)($r['args'] ?? []))); ?>
        <li style="--ac:<?= e($ac) ?>"><span class="at-ldot"></span>
          <div><?php if (!empty($r['link'])): ?><a href="<?= e((string)$r['link']) ?>"><?= e($txt) ?></a><?php else: ?><span><?= e($txt) ?></span><?php endif; ?>
          <time dir="ltr"><?= e(fmt_date(gmdate('c', (int)$r['t']), 'd/m · H:i')) ?></time></div>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php else: ?>
      <p class="at-empty"><?= e($total ? t('سجل اليوم: %s', implode(' · ', array_map(function ($l) { return t($l['text'], $l['n']); }, array_slice(array_values(array_filter($today['lines'], function ($l) use ($meta) { return isset($meta[$l['agent']]); })), 0, 4)))) : ($canEdit ? t('لسه الوكلاء معملوش حاجة لوحدهم. شغّل وكيل المحتوى وهيبدأ يكتب لك كل أسبوع.') : t('لم ينفّذ الوكلاء شيئًا وحدهم في آخر 7 أيام.'))) ?></p>
      <?php endif; ?>
    </div>

    <?php if ($canEdit): ?><div class="at-box at-agent">
      <h3><?= e(t('وكيل المحتوى')) ?> <span class="at-status<?= $cfg['content_on'] ? ' on' : '' ?>"><?= e($cfg['content_on'] ? t('شغّال · كل %s', $days[$cfg['content_day']]) : t('متوقف')) ?></span></h3>
      <details class="at-set"><summary class="btn-ghost"><?= ui_icon('sliders', 'w-4 h-4') ?><?= e(t('إعداد')) ?></summary>
      <form method="post" class="at-agent">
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
      </form></details>
    </div><?php endif; ?>
  </div>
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
/* الألوان اللي بتتوزع على البطاقات الداخلية بالترتيب (نفس ألوان الوكلاء) */
[data-w=journey] a:nth-child(8n+1),[data-dv=setup] a:nth-child(8n+1),[data-w=kpis]>a:nth-child(4n+1){--ac:#078248}
[data-w=journey] a:nth-child(8n+2),[data-dv=setup] a:nth-child(8n+2),[data-w=kpis]>a:nth-child(4n+2){--ac:#078248}
[data-w=journey] a:nth-child(8n+3),[data-dv=setup] a:nth-child(8n+3),[data-w=kpis]>a:nth-child(4n+3){--ac:#078248}
[data-w=journey] a:nth-child(8n+4),[data-dv=setup] a:nth-child(8n+4),[data-w=kpis]>a:nth-child(4n+4){--ac:#078248}
[data-w=journey] a:nth-child(8n+5),[data-dv=setup] a:nth-child(8n+5){--ac:#078248}

/* الكروت الأساسية */
[data-w=journey],[data-dv=setup],[data-w=myday],[data-w=brief]>.card,#dash-grid>.card{border-radius:20px!important;box-shadow:none!important}
[data-w=journey],[data-dv=setup],[data-w=myday]{padding:22px!important}
[data-w=brief]>.card{padding:22px!important}

/* العناوين */
[data-w=journey]>div:first-child>b,[data-dv=setup] b.text-ink-900,[data-w=myday]>div:first-child>b,[data-w=brief]>.card>b,#dash-grid>.card>div:first-child>b{font-size:17px!important;font-weight:800!important;color:rgb(var(--ink-900))!important}
#dash-grid>.card>div:first-child{padding:18px 22px 12px!important}
[data-w=journey]>div:first-child{margin-bottom:16px!important;flex-wrap:wrap}

/* البطاقات الداخلية بشريط لون (رحلة الشركة + خطوات البداية) */
[data-w=journey] a,[data-dv=setup] a{position:relative;overflow:hidden;border-radius:16px!important;background:rgb(var(--surface))!important;border-color:rgb(var(--ink-200))!important;padding:14px 16px!important;transition:border-color .2s,box-shadow .2s,transform .15s!important}
[data-w=journey] a::before,[data-dv=setup] a::before{content:"";position:absolute;inset-inline-start:0;top:0;bottom:0;width:4px;background:var(--ac,#078248);opacity:.25}
[data-w=journey] a:hover,[data-dv=setup] a:hover{border-color:color-mix(in srgb,var(--ac) 45%,transparent)!important;box-shadow:none!important;transform:translateY(-1px)}
[data-w=journey] a.ring-2,[data-dv=setup] a:not(.border-lime-200):first-of-type{border-color:color-mix(in srgb,var(--ac) 55%,transparent)!important;box-shadow:none!important}
[data-w=journey] a.ring-2::before,[data-w=journey] a.border-lime-200::before,[data-dv=setup] a.border-lime-200::before{opacity:1}
[data-w=journey] a .text-2xl{font-size:26px!important;font-weight:800!important;color:var(--ac)!important}
[data-w=journey] a .bg-lime-500,[data-dv=setup] a .bg-lime-500{background:var(--ac)!important}
[data-w=journey] a .text-\[11px\]:last-child{color:rgb(var(--brand-700))!important}
[data-dv=setup] a .w-6{background:color-mix(in srgb,var(--ac) 14%,transparent)!important;color:var(--ac)!important;font-weight:800}
[data-dv=setup] a.border-lime-200{color:rgb(var(--ink-600))!important}
[data-dv=setup] .h-2.rounded-full{height:8px!important}
[data-dv=setup] .h-2.rounded-full>div{background:linear-gradient(90deg,#078248,#078248)!important}

/* الأرقام */
[data-w=kpis]>a{position:relative;overflow:hidden;border-radius:20px!important;padding:20px 22px!important}
[data-w=kpis]>a::before{content:"";position:absolute;inset-inline-start:0;top:0;bottom:0;width:4px;background:var(--ac)}
[data-w=kpis]>a .text-3xl{font-weight:800!important;color:var(--ac)!important}

/* شرائح «النهارده» وأيام الأسبوع */
[data-w=brief] .flex-wrap>a{border-radius:999px!important;padding:8px 14px!important}
#dash-week>div{border-radius:14px!important}

/* شغل اليوم (المتابعات) */
[data-w=myday] .ld-stat{border-radius:999px;background:rgb(var(--ink-50))}
[data-w=myday] .divide-y>a,[data-w=myday] .grid>div>a{border-radius:10px}

/* كروت الشبكة: صفوف أوضح وخط زمني لنشاط الفريق */
#dash-grid>.card>.border-t,#dash-grid>.card>a.border-t{padding-inline:22px!important;transition:background .15s}
#dash-grid>.card>a:hover{background:rgb(var(--ink-50))}
#dash-grid>[data-w=activity]>div.border-t{position:relative;border-top:0!important;padding-block:10px!important}
#dash-grid>[data-w=activity]>div.border-t::before{content:"";position:absolute;inset-inline-start:35px;top:44px;bottom:-10px;width:2px;background:rgb(var(--ink-200))}
#dash-grid>[data-w=activity]>div.border-t:last-of-type::before{display:none}
#dash-grid>[data-w=activity]>div.border-t>:first-child{position:relative;z-index:1;box-shadow:0 0 0 3px rgb(var(--surface))}
#dash-grid>.card>p.text-ink-500{padding-inline:22px!important}

/* شريط «لم يتم الربط» */
.no-api-wrap>*{border-radius:20px!important}

/* ما يحتاجك الآن */
.ht{border-radius:20px!important;padding:18px 22px!important;box-shadow:none!important}
.ht>header{display:flex;align-items:center;gap:8px;margin-bottom:6px}.ht>header b{font-size:17px;font-weight:800;color:rgb(var(--ink-900))}
.ht-c{min-width:24px;text-align:center;border-radius:999px;background:rgb(var(--ink-100));color:rgb(var(--ink-700));font-size:12px;font-weight:700;padding:2px 8px}
.ht li{display:flex;align-items:center;gap:12px;padding:10px 0;border-top:1px solid rgb(var(--ink-100))}.ht li[hidden]{display:none}.ht li:first-child{border-top:0}
.ht-i{flex:none;width:36px;height:36px;border-radius:12px;display:grid;place-items:center;background:rgb(var(--ink-100));color:rgb(var(--ink-600))}.ht-i.red{background:rgb(var(--red-500)/.12);color:rgb(var(--red-600))}
.ht-t{flex:1;min-width:0}.ht-t b{display:block;font-size:14px;font-weight:600;color:rgb(var(--ink-900));overflow-wrap:anywhere;text-align:start}.ht-t small{display:block;font-size:12.5px;color:rgb(var(--ink-500));overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-align:start}
.ht-b{display:flex;align-items:center;gap:6px;flex:none}.ht-b a{padding:7px 14px!important;font-size:13px}.ht-b button{width:36px;height:36px;border-radius:10px;display:grid;place-items:center;color:rgb(var(--ink-500))}.ht-b button:hover{background:rgb(var(--ink-100));color:rgb(var(--ink-900))}
.ht-e{display:flex;align-items:center;gap:8px;font-size:14px;color:rgb(var(--lime-700));padding:6px 0}.ht-e[hidden]{display:none}
.ht-u{flex:1;font-size:13px;color:rgb(var(--ink-500))}
@media(max-width:640px){.ht{padding:16px!important}.ht li{flex-wrap:wrap;gap:8px 12px}.ht-t{flex-basis:calc(100% - 48px)}.ht-t small{white-space:normal}.ht-b{width:100%;padding-inline-start:48px}.ht-b a{margin-inline-end:auto}.ht-b button{width:40px;height:40px}}
.dash-k{grid-template-columns:repeat(2,minmax(0,1fr))}.dash-k.k1{grid-template-columns:minmax(0,1fr)}@media(max-width:1279px){.dash-k.k3>:last-child{grid-column:1/-1}}@media(min-width:1280px){.dash-k.k3{grid-template-columns:repeat(3,minmax(0,1fr))}.dash-k.k4{grid-template-columns:repeat(4,minmax(0,1fr))}}
/* أسبوعك وأهدافك */
.hp{display:flex;flex-wrap:wrap;gap:20px 32px;border-radius:20px!important;padding:20px 22px!important;box-shadow:none!important}
.hp>div{flex:1 1 280px;min-width:0}.hp-n{flex-grow:1.6!important}.hp-h{display:block;font-size:17px;font-weight:800;color:rgb(var(--ink-900));margin-bottom:10px}.hp-h2{display:flex;justify-content:space-between;align-items:baseline}
.hp-n>div{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:12px}.hp-n a{display:block;padding:10px 12px;border-radius:14px;background:rgb(var(--ink-50))}.hp-n a:hover{background:rgb(var(--ink-100))}
.hp-n span,.hp-n small{display:block;font-size:12.5px;color:rgb(var(--ink-500))}.hp-n strong{display:block;font-size:22px;color:rgb(var(--ink-900));text-align:start;font-variant-numeric:tabular-nums}.hp-n small.up{color:rgb(var(--lime-700))}.hp-n small.dn{color:rgb(var(--red-600))}
.hp-g p{font-size:13.5px;color:rgb(var(--ink-500));margin-bottom:10px}.hp-g .btn-ghost{display:inline-flex;gap:6px;align-items:center}
.hp-b{display:grid;grid-template-columns:1fr auto;gap:4px 12px;font-size:13px;color:rgb(var(--ink-700));margin-bottom:12px}.hp-b bdi{color:rgb(var(--ink-500));font-variant-numeric:tabular-nums}.hp-b i{grid-column:1/-1;height:8px;border-radius:99px;background:rgb(var(--ink-100));overflow:hidden}.hp-b u{display:block;height:100%;border-radius:99px;background:#078248}.hp-b u.late{background:#f59e0b}
.dqa{position:relative}.dqa>summary{list-style:none;cursor:pointer;display:inline-flex;align-items:center;gap:6px}.dqa>summary::-webkit-details-marker{display:none}.dqa>div{position:absolute;z-index:30;top:calc(100% + 6px);inset-inline-start:0;min-width:190px;padding:6px;border-radius:14px;border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));box-shadow:0 12px 32px rgb(0 0 0/.14)}.dqa>div a{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;font-size:14px;color:rgb(var(--ink-800))}.dqa>div a:hover{background:rgb(var(--ink-100))}
@media(min-width:641px){.dqa>div{inset-inline-start:auto;inset-inline-end:0}}
#home-last a{display:flex;align-items:center;gap:10px;padding:10px 22px;border-top:1px solid rgb(var(--ink-100));font-size:14px;color:rgb(var(--ink-800))}#home-last a span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}#home-last a small{font-size:12px;color:rgb(var(--ink-500))}
/* فريق الوكلاء: مطوي على الجوال */
.dh-team>summary{display:none;list-style:none}.dh-team>summary::-webkit-details-marker{display:none}
@media(max-width:767px){.dh-team>summary{display:flex;align-items:center;gap:8px;padding:14px 16px;border:1px solid rgb(var(--ink-200));border-radius:16px;background:rgb(var(--surface));cursor:pointer;margin-bottom:12px}.dh-ch{margin-inline-start:auto;transform:rotate(90deg);transition:transform .2s}.dh-team[open] .dh-ch{transform:rotate(-90deg)}}
.at-set>summary{display:inline-flex;align-items:center;gap:6px;cursor:pointer;list-style:none;width:fit-content}.at-set>summary::-webkit-details-marker{display:none}.at-set[open]>summary{margin-bottom:12px}
.dash-am{display:grid;grid-template-columns:repeat(auto-fit,minmax(104px,1fr));gap:8px}.dash-am>div>div:last-child{overflow-wrap:anywhere}
@media(min-width:1024px){#dash-grid>.dg2{grid-column:span 2}#dash-grid>.dg3{grid-column:span 3}#dash-grid>.dgr{grid-row:span 2}}
@media(max-width:640px){[data-w=journey] a .items-baseline{flex-direction:column;align-items:flex-start!important;gap:0!important}[data-w=myday] .divide-y>a,[data-w=myday] .grid>div>a{padding-inline:8px!important;flex-wrap:wrap}[data-w=myday] .divide-y>a>.truncate{white-space:normal}}
/* لا نص أصغر من 12 بكسل في الرئيسية */
main .text-\[10px\],main .text-\[11px\],#agent-today .at-kpi span,#agent-today .at-log time,#agent-today .at-status,#ai-workforce .aw-tag,#ai-workforce .aw-tst{font-size:12px!important}
</style>
CSS;
}
