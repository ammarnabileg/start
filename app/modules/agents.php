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
    return "Weekly social media content for {$name}, written from the company knowledge base. "
        . 'Mix of: value and tips for the audience, the company services and products, proof (results, reviews, behind the scenes), and engagement posts (questions, polls). '
        . 'Every post must be specific to this company and its customers, with a clear call to action. Do not invent prices, numbers or offers that are not in the knowledge base.';
}

/**
 * وكيل المحتوى (من الكرون): لو متفعّل والنهارده يومه ولسه معملش خطة الأسبوع ده، يعمل خطة.
 * بيرجّع 1 لو عمل خطة. الخطة بتتولد في الخلفية (cpl_tick) وبتقف «للمراجعة»: مفيش نشر من غير موافقة.
 */
function agent_content_tick(int $wid, bool $force = false): int
{
    $c = agent_cfg($wid);
    if (!$force && !$c['content_on']) return 0;
    if (!function_exists('cpl_create')) return 0;
    $now = new DateTime('now', new DateTimeZone(site_timezone()));
    if (!$force && ((int)$now->format('w') !== $c['content_day'] || (int)$now->format('G') < 8)) return 0;
    $week = $now->format('o-W');
    if (!$force && (string)setting('agent_content_week_' . $wid, '') === $week) return 0;
    // نعلّم الأسبوع الأول: لو حصل خطأ منكررش المحاولة كل دقيقة ونصرف رصيد
    save_setting('agent_content_week_' . $wid, $week);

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
            'name' => t('خطة الأسبوع %s', $now->format('d/m')),
            'lang_li' => $c['content_lang'], 'lang_x' => $c['content_lang'], 'lang_img' => $c['content_lang'], 'lang_vo' => $c['content_lang'],
            'video' => false,
        ]);
    } catch (Throwable $e) {
        agent_log_add($wid, 'content', 'وكيل المحتوى معرفش يعمل خطة الأسبوع: %s', [mb_substr($e->getMessage(), 0, 160)]);
        return 0;
    }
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
        $q = db()->prepare("SELECT status, COUNT(*) FROM cp_items WHERE workspace_id = ? AND updated_at >= ? AND linkedin IS NOT NULL GROUP BY status");
        $q->execute([$wid, $sinceSql]);
        $st = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        $add('content', 'كتب %s منشور', (int)($st['draft'] ?? 0) + (int)($st['approved'] ?? 0));
        $add('publishing', 'جدول %s منشور', (int)($st['scheduled'] ?? 0) + (int)($st['queued'] ?? 0));
        $add('publishing', 'نشر %s منشور', (int)($st['published'] ?? 0));
    } catch (Throwable $e) {
    }

    // العملاء: عملاء جداد النهارده
    try {
        $q = db()->prepare('SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND created_at >= ?');
        $q->execute([$wid, $sinceSql]);
        $add('crm', 'ضاف %s عميل محتمل جديد', (int)$q->fetchColumn());
    } catch (Throwable $e) {
    }

    // المناقصات: مناقصات جديدة ظهرت النهارده
    try {
        if (!function_exists('module_enabled') || module_enabled('tenders')) {
            $q = db()->prepare('SELECT COUNT(*) FROM tenders WHERE first_seen >= ?');
            $q->execute([$sinceSql]);
            $add('tenders', 'لقى %s مناقصة جديدة', (int)$q->fetchColumn());
        }
    } catch (Throwable $e) {
    }

    // باقي الوكلاء (الإعلانات، التحليلات، الأتمتة): من سجل النشاط
    try {
        $map = function_exists('ai_team_action_map') ? ai_team_action_map() : [];
        $q = db()->prepare('SELECT action, COUNT(*) AS n FROM activity_log WHERE workspace_id = ? AND created_at >= ? GROUP BY action');
        $q->execute([$wid, $sinceSql]);
        $acts = ['ads' => 0, 'analytics' => 0, 'automation' => 0];
        foreach ($q->fetchAll() as $r) {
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

/** كارت «فريقك النهارده» للرئيسية */
function agent_today_card(int $wid): string
{
    $today = agent_today($wid);
    $names = function_exists('ai_team_overlay_names') ? ai_team_overlay_names() : [];
    $cfg = agent_cfg($wid);
    $log = array_values(array_filter(agent_log($wid), function ($r) { return (int)($r['t'] ?? 0) > time() - 7 * 86400; }));
    $days = [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')];
    $total = array_sum(array_column($today['lines'], 'n'));
    ob_start(); ?>
<section class="card p-5 mt-4" id="agent-today">
  <div class="flex items-center justify-between gap-3 flex-wrap">
    <div>
      <h2 class="text-lg font-bold"><?= e(t('فريقك النهارده')) ?></h2>
      <p class="text-sm text-slate-500"><?= e($total ? t('الوكلاء خلصوا %s مهمة النهارده.', $total) : t('لسه مفيش شغل النهارده. أول ما الوكلاء يشتغلوا هتلاقي الأرقام هنا.')) ?></p>
    </div>
  </div>
  <?php if ($today['lines']): ?>
  <ul class="mt-4 grid gap-2 sm:grid-cols-2">
    <?php foreach ($today['lines'] as $l): ?>
    <li class="flex items-center gap-3 rounded-xl border border-slate-200 dark:border-slate-700 px-3 py-2">
      <span class="text-xs font-bold rounded-full px-2 py-0.5 bg-slate-100 dark:bg-slate-800 shrink-0"><?= e($names[$l['agent']] ?? $l['agent']) ?></span>
      <span class="text-sm"><?= e(t($l['text'], $l['n'])) ?></span>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <?php if ($log): ?>
  <div class="mt-4">
    <h3 class="text-sm font-bold text-slate-600 dark:text-slate-300"><?= e(t('آخر حاجات عملها الوكلاء لوحدهم')) ?></h3>
    <ul class="mt-2 space-y-1.5">
      <?php foreach (array_slice($log, 0, 5) as $r): ?>
      <li class="text-sm flex items-start gap-2">
        <span class="text-slate-400 shrink-0" dir="ltr"><?= e(date('d/m H:i', (int)$r['t'])) ?></span>
        <?php $txt = t((string)$r['text'], ...array_map('strval', (array)($r['args'] ?? []))); ?>
        <?php if (!empty($r['link'])): ?><a class="text-brand-600 hover:underline" href="<?= e((string)$r['link']) ?>"><?= e($txt) ?></a><?php else: ?><span><?= e($txt) ?></span><?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>
  <?php if (can('posts.create')): ?>
  <form method="post" class="mt-5 rounded-xl bg-slate-50 dark:bg-slate-800/50 p-4 flex items-center gap-3 flex-wrap text-sm">
    <?= csrf_field() ?><input type="hidden" name="action" value="agent_content">
    <label class="flex items-center gap-2 font-semibold">
      <input type="checkbox" name="content_on" value="1" <?= $cfg['content_on'] ? 'checked' : '' ?>>
      <?= e(t('وكيل المحتوى: اكتب خطة محتوى كل أسبوع لوحدك')) ?>
    </label>
    <label class="flex items-center gap-1"><?= e(t('يوم')) ?>
      <select name="content_day" class="rounded-lg border-slate-300 dark:bg-slate-900 py-1">
        <?php foreach ($days as $i => $dn): ?><option value="<?= $i ?>" <?= $cfg['content_day'] === $i ? 'selected' : '' ?>><?= e($dn) ?></option><?php endforeach; ?>
      </select></label>
    <label class="flex items-center gap-1"><?= e(t('عدد المنشورات')) ?>
      <input type="number" name="content_count" min="3" max="14" value="<?= (int)$cfg['content_count'] ?>" class="w-16 rounded-lg border-slate-300 dark:bg-slate-900 py-1"></label>
    <button class="btn-primary px-3 py-1.5 rounded-lg"><?= e(t('حفظ')) ?></button>
    <button name="run_now" value="1" class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600"><?= e(t('اكتب خطة دلوقتي')) ?></button>
    <span class="text-xs text-slate-500 basis-full"><?= e(t('الخطة بتتكتب من ملف شركتك وبتستنى موافقتك في «خطة المحتوى». مفيش حاجة بتتنشر من غير ما توافق.')) ?></span>
  </form>
  <?php endif; ?>
</section>
<?php
    return (string)ob_get_clean();
}
