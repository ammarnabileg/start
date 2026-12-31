<?php
/* «ما يحتاجك الآن» في الرئيسية: بنود عاجلة مرتبة بالأهمية، من البيانات المحفوظة وما جلبته الرئيسية أصلًا، بلا طلب إضافي إلى أي منصة */

/** ما أنهاه هذا العضو أو أجّله: مفتاح => وقت عودة البند */
function home_done_key(): string { return 'home_done_' . (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0); }

/**
 * @param array $d بيانات الرئيسية بعد تصفية حسابات العضو  @param callable $go رابط الصفحة إن كان العضو يستطيع فتحها وإلا ''
 * @return array بنود [k مفتاح يتغيّر بتغيّر الحالة، ic، red، l عنوان، s تفصيل، u رابط، b نص الزر]
 */
function home_todo(array $d, array $bad, array $unread, callable $go): array
{
    $wid = (int)ws('id'); $uid = (int)(current_user()['id'] ?? 0); $o = [];
    $add = function (string $k, string $ic, bool $red, string $l, string $s, string $u, string $b) use (&$o) { if ($u !== '') $o[] = compact('k', 'ic', 'red', 'l', 's', 'u', 'b'); };
    $try = function (callable $f) { try { $f(); } catch (Throwable $e) { error_log('home todo: ' . $e->getMessage()); } }; // تعذّر نوع لا يخفي البقية
    $line = function (string $s, int $n = 90): string { $s = trim((string)preg_replace('/\s+/u', ' ', $s)); return mb_strlen($s) > $n ? mb_substr($s, 0, $n) . '…' : $s; };

    if ($bad) { $ids = array_column($bad, '_id'); sort($ids);
        $add('acc:' . md5(implode(',', $ids)), 'plug', true, t('حسابات تحتاج إعادة ربط: %s', count($bad)), implode(lang() === 'ar' ? '، ' : ', ', array_map(function ($a) { return trim((string)($a['displayName'] ?? $a['username'] ?? '')) ?: platform_label((string)$a['platform']); }, array_slice($bad, 0, 3))), $go('accounts'), t('إعادة الربط')); }
    if ($go('ad_builder') !== '' && can('ads.spend')) $try(function () use ($wid, $add, $go) {
        $q = db()->prepare("SELECT a.id, a.asked_by, b.name, u.name who FROM ad_approvals a JOIN ad_builds b ON b.id = a.build_id AND b.workspace_id = a.workspace_id LEFT JOIN users u ON u.id = a.asked_by WHERE a.workspace_id = ? AND a.state = 'pending' ORDER BY a.id LIMIT 20"); $q->execute([$wid]);
        foreach ($q->fetchAll() as $r) if (ada_can($wid, $r)) $add('ada:' . $r['id'], 'check', true, t('حملة تنتظر اعتمادك: %s', (string)$r['name']), (string)$r['who'] !== '' ? t('طلبها %s', (string)$r['who']) : '', $go('ad_builder', ['view' => 'approvals']), t('مراجعة')); });
    if (can('posts.manage')) $try(function () use ($wid, $add, $go) {
        $q = db()->prepare("SELECT COUNT(*) n, MAX(id) m FROM post_approvals WHERE workspace_id = ? AND status IN ('pending','approving')" . acc_approvals_sql($wid, 'id', true)); $q->execute([$wid]); $r = $q->fetch();
        if ((int)$r['n']) $add('pa:' . $r['m'], 'clock', false, t('منشورات بانتظار موافقتك: %s', (int)$r['n']), '', $go('approvals'), t('مراجعة')); });
    if ($go('prospects') !== '') $try(function () use ($wid, $uid, $add, $go, $line) {
        $q = db()->prepare("SELECT id, name, company, next_at, next_note, COUNT(*) OVER () n FROM crm_leads WHERE workspace_id = ? AND stage NOT IN ('won','lost') AND next_at < NOW()" . (can('crm.manage') ? '' : " AND (owner_id = $uid" . crm_free_sql() . ')') . ' ORDER BY next_at DESC LIMIT 3'); $q->execute([$wid]); $rows = $q->fetchAll(); // الأحدث أولًا: القديم جدًّا غالبًا لم يعد عاجلًا، ويبقى في العدد
        foreach ($rows as $r) $add('ld:' . $r['id'] . ':' . strtotime((string)$r['next_at']), 'phone', true, t('متابعة متأخرة: %s', $line((string)($r['name'] ?: $r['company']), 60)), $line(implode(' · ', array_filter([fmt_date($r['next_at'], 'd/m h:i A'), crm_note_tr((string)$r['next_note'])]))), $go('prospects', ['lead' => (int)$r['id']]), t('فتح العميل'));
        $n = (int)($rows[0]['n'] ?? 0); if ($n > 3) $add('ldn:' . $n . ':' . date('Ymd'), 'phone', false, t('متابعات متأخرة أخرى: %s', $n - 3), '', $go('prospects', ['stat' => 'due']), t('عرض'));
        // المهام المتأخرة تُحسب هنا كما في الموجز اليومي
        $q = db()->prepare('SELECT t.id, t.title, t.due_at, l.id lead_id, l.name lead, COUNT(*) OVER () n FROM crm_tasks t LEFT JOIN crm_leads l ON l.id = t.lead_id AND l.workspace_id = t.workspace_id WHERE t.workspace_id = ? AND t.done_at IS NULL AND t.due_at < NOW()' . (can('crm.manage') ? '' : " AND (t.user_id = $uid OR (t.user_id IS NULL AND (t.created_by = $uid OR t.created_by IS NULL)" . crm_task_sql($uid) . '))') . ' ORDER BY t.due_at DESC LIMIT 3'); $q->execute([$wid]); $rows = $q->fetchAll();
        foreach ($rows as $r) $add('tk:' . $r['id'] . ':' . strtotime((string)$r['due_at']), 'check', true, t('مهمة متأخرة: %s', $line((string)$r['title'], 60)), $line(implode(' · ', array_filter([fmt_date($r['due_at'], 'd/m h:i A'), (string)$r['lead']]))), $r['lead_id'] ? $go('prospects', ['lead' => (int)$r['lead_id']]) : $go('crm_brief', []), t('عرض'));
        if (($n = (int)($rows[0]['n'] ?? 0)) > 3) $add('tkn:' . $n . ':' . date('Ymd'), 'check', false, t('مهام متأخرة أخرى: %s', $n - 3), '', $go('crm_brief', []) . '#bf-late', t('عرض')); });
    if ($unread) { $n = 0; $mx = ''; foreach ($unread as $c) { $n += (int)$c['unreadCount']; $mx = max($mx, (string)($c['updatedTime'] ?? '')); } $c = $unread[0];
        $add('msg:' . md5($mx), 'chat', false, t('رسائل غير مقروءة: %s', $n), $line(trim((string)($c['participantName'] ?? '')) . ': ' . (string)($c['lastMessage'] ?? '')), count($unread) === 1 ? $go('inbox', ['c' => $c['id'], 'a' => $c['accountId']]) : $go('inbox'), t('الرد')); }
    if (module_enabled('analytics') && can('analytics.view')) $try(function () use ($wid, $add, $go, $line) {
        $ads = 0; $pf = []; foreach (rp_alerts_list($wid, 100) as $a) { $ru = (string)$a['rule']; $isAd = strpos($ru, 'ad_') === 0; if ((int)$a['seen'] || !$isAd && $ru !== 'post_failed' || strtotime($a['created_at'] . ' UTC') < time() - 7 * 86400 || $isAd && ++$ads > 3) continue;
            if (!$isAd) { $pf[] = $a; continue; }
            $x = $a['d']; $add('al:' . $a['id'], 'target', $ru === 'ad_rejected', rp_alert_label($ru), $line(rp_alert_text($ru, $x), 120), !empty($x['cid']) ? $go('ad_campaign', array_filter(['id' => (string)$x['cid'], 'pf' => (string)($x['platform'] ?? '')])) : $go('ad_builder'), t('فتح الحملة')); }
        if ($pf) $add('pf:' . $pf[0]['id'], 'alert', true, t('منشورات فشل نشرها: %s', count($pf)), $line((string)($pf[0]['d']['text'] ?? '')), $go('posts', ['view' => 'list', 'status' => 'failed']), t('عرض المنشورات')); });
    if ($go('tenders') !== '') $try(function () use ($add, $line) {
        $ids = array_map('intval', array_column(mi_match()['ids'] ?? [], 0)); if (!$ids) return;
        foreach (db()->query('SELECT id, name, agency, deadline FROM tenders WHERE deadline > NOW() AND deadline < NOW() + INTERVAL 3 DAY AND id IN (' . implode(',', $ids) . ') ORDER BY deadline LIMIT 3')->fetchAll() as $r)
            $add('tn:' . $r['id'], 'file', false, t('منافسة تناسبك تنتهي قريبًا: %s', "\u{2068}" . $line((string)$r['name'], 80) . "\u{2069}"), "\u{2068}" . $line((string)$r['agency'], 50) . "\u{2069} · " . fmt_date($r['deadline'], 'd/m h:i A'), url('tender', ['id' => (int)$r['id']]), t('عرض')); });

    if (can('knowledge.manage')) $try(function () use ($wid, $uid, $add) { if (($kp = gr_kept($uid)) && in_array($kp[1], [0, $wid], true)) $add('gr:' . substr(md5(json_encode($kp[0])), 0, 12), 'file', false, t('تقريرك المجاني جاهز لنقله إلى شركتك'), t('يملأ قاعدة المعرفة ويضيف الشركات المستهدفة'), url('grow') . '#save', t('عرض')); });
    // الأهم أولًا، حسب نوع البند
    $rank = ['acc' => 0, 'ada' => 1, 'pa' => 2, 'ld' => 3, 'tk' => 4, 'ldn' => 5, 'tkn' => 5, 'msg' => 6, 'pf' => 7, 'al' => 8, 'tn' => 9, 'gr' => 10]; usort($o, function ($a, $b) use ($rank) { return $rank[strstr($a['k'], ':', true)] <=> $rank[strstr($b['k'], ':', true)]; });
    $done = json_decode((string)setting(home_done_key(), ''), true); $done = is_array($done) ? $done : [];
    return array_slice(array_values(array_filter($o, function ($x) use ($done) { return (int)($done[$x['k']] ?? 0) < time(); })), 0, 25);
}

/** «تم» يخفي البند حتى تتغيّر حالته (أو 30 يومًا)، و«غدًا» يعيده صباح الغد، و«تراجع» يعيده الآن */
/** توقيع مفتاح البند: لا نقبل إلا مفتاحًا عرضناه نحن لهذا العضو في هذه الشركة */
function home_todo_sig(string $k): string { return substr(hash_hmac('sha256', 'todo|' . (int)ws('id') . '|' . (int)(current_user()['id'] ?? 0) . '|' . $k, thumb_key()), 0, 20); }

function home_todo_set(string $k, string $act, string $sig): bool
{
    if (!hash_equals(home_todo_sig($k), $sig) || !preg_match('/^[a-z]{2,4}:[\w:]{1,60}$/', $k) || !in_array($act, ['done', 'later', 'undo'], true) || $act === 'done' && preg_match('/^(acc|ada|pa):/', $k)) return false; // ما زال معطلًا أو ينتظره غيره: يُؤجَّل ولا يُخفى
    $at = $act === 'done' ? time() + 30 * 86400 : (new DateTime('tomorrow 06:00', new DateTimeZone(site_timezone())))->getTimestamp();
    setting_json_edit(home_done_key(), function (array $v) use ($k, $act, $at) { foreach ($v as $x => $t) if ((int)$t < time()) unset($v[$x]); unset($v[$k]); if ($act !== 'undo') $v[$k] = $at; return array_slice($v, -60, null, true); });
    return true;
}

function home_todo_html(array $items, int $n = 5): string
{
    ob_start(); ?>
    <section class="card ht" data-w="todo" id="home-todo" aria-labelledby="ht-h" data-n="<?= $n ?>">
      <header><b id="ht-h"><?= e(t('ما يحتاجك الآن')) ?></b><span class="ht-c"<?= $items ? '' : ' hidden' ?>><?= count($items) ?></span><?php if (can((string)page_permission('crm_brief')) && (!function_exists('module_enabled') || module_enabled('crm'))): ?><a class="link ht-br" href="<?= e(url('crm_brief')) ?>"><?= e(t('الموجز اليومي')) ?></a><?php endif; ?></header>
      <ul><?php foreach ($items as $i => $x): ?>
        <li data-k="<?= e($x['k']) ?>" data-s="<?= e(home_todo_sig($x['k'])) ?>"<?= $i >= $n ? ' hidden' : '' ?>><span class="ht-i<?= $x['red'] ? ' red' : '' ?>"><?= ui_icon($x['ic'], 'w-4 h-4') ?></span>
          <div class="ht-t"><b dir="auto"><?= e($x['l']) ?></b><?php if ($x['s'] !== ''): ?><small><?= e($x['s']) ?></small><?php endif; ?></div>
          <div class="ht-b"><a class="btn-ghost" href="<?= e($x['u']) ?>"><?= e($x['b']) ?></a><button type="button" data-ht="later" title="<?= e(t('تأجيل إلى الغد')) ?>" aria-label="<?= e(t('تأجيل إلى الغد')) ?>"><?= ui_icon('clock', 'w-4 h-4') ?></button><?php if (!preg_match('/^(acc|ada|pa):/', $x['k'])): ?><button type="button" data-ht="done" title="<?= e(t('تم')) ?>" aria-label="<?= e(t('تم')) ?>"><?= ui_icon('check', 'w-4 h-4') ?></button><?php endif; ?></div></li><?php endforeach; ?></ul>
      <button type="button" class="link ht-more"<?= count($items) > $n ? '' : ' hidden' ?>><?= e(t('عرض الباقي (%s)', max(0, count($items) - $n))) ?></button>
      <p class="ht-e"<?= $items ? ' hidden' : '' ?>><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('لا شيء عاجل.')) ?></p>
    </section>
    <?php return (string)ob_get_clean();
}

/** لقطة إنفاق آخر 7 أيام، مرة كل يوم، لمقارنة الأسبوع بما قبله بلا طلب إضافي. تُحفظ من عضو يرى كل الحسابات فقط */
function home_spend_snap(array $byCur, int $res): void
{
    if (acc_allowed() !== null || getenv('UI_FIXTURES') !== false) return;
    $k = 'adsp.' . (int)ws('id'); $v = mi_cache_get($k, 90 * 86400) ?: []; $d = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d');
    $v[$d] = ['s' => $byCur, 'r' => $res]; ksort($v); mi_cache_put($k, array_slice($v, -30, null, true));
}

/** أرقام آخر 7 أيام مقابل الأسبوع السابق: عملاء جدد وصفقات رابحة وإنفاق. [اسم، نص، قيمة، السابق، رابط، هل الزيادة جيدة] */
function home_pulse_nums(callable $go): array
{
    $wid = (int)ws('id'); $uid = (int)(current_user()['id'] ?? 0); $N = []; $tz = new DateTimeZone(site_timezone()); $day = (new DateTime('now', $tz))->format('Y-m-d');
    if ($go('prospects') !== '') try {
        $own = can('crm.manage') ? '' : " AND (owner_id = $uid" . crm_free_sql() . ')';
        $q = db()->prepare("SELECT SUM(created_at >= NOW() - INTERVAL 7 DAY AND COALESCE(source, '') <> 'import'), SUM(created_at < NOW() - INTERVAL 7 DAY AND created_at >= NOW() - INTERVAL 14 DAY AND COALESCE(source, '') <> 'import'), MIN(created_at) < NOW() - INTERVAL 14 DAY FROM crm_leads WHERE workspace_id = ?$own");
        $q->execute([$wid]); $r = $q->fetch(PDO::FETCH_NUM); $old = (bool)$r[2]; $w7 = date('Y-m-d H:i:s', time() - 7 * 86400); $wN = 0; $wP = 0; foreach (crm_sales($wid, date('Y-m-d H:i:s', time() - 14 * 86400), date('Y-m-d H:i:s', time() + 60), can('crm.manage') ? null : $uid, true) as $x) $x[3] >= $w7 ? $wN++ : $wP++; // شركة أحدث من أسبوعين: لا أسبوع سابق للمقارنة
        $N[] = [ucfirst(t('عملاء جدد')), number_format((int)$r[0]), (float)$r[0], $old ? (float)$r[1] : null, $go('prospects', ['stat' => 'newweek']), true]; $N[] = [t('صفقات رابحة'), number_format($wN), (float)$wN, $old ? (float)$wP : null, $go('prospects', ['stat' => 'wonweek']), true];
    } catch (Throwable $e) { error_log('home pulse: ' . $e->getMessage()); }
    if (can('ads.view') && module_enabled('ads') && acc_allowed() === null) {
        $v = mi_cache_get('adsp.' . $wid, 90 * 86400) ?: []; $last = $v ? array_key_last($v) : ''; $cur = $v[$last]['s'] ?? []; $pv = $last !== '' ? ($v[date('Y-m-d', strtotime($last . ' -7 day'))]['s'] ?? null) : null;
        if (!$cur && $pv && count($pv) === 1 && reset($pv) > 0) $cur = [array_key_first($pv) => 0.0]; // توقّف الإنفاق بعد أسبوع فيه إنفاق
        if ($last >= date('Y-m-d', strtotime($day . ' -1 day')) && count($cur) === 1) { $c = (string)array_key_first($cur); $N[] = [t('إنفاق الإعلانات'), ads_money((float)$cur[$c], $c ?: null), (float)$cur[$c], $pv === null ? null : (float)($pv[$c] ?? 0), $go('ad_builder'), false]; }
    }
    return $N;
}

/** شريط الأرقام الواحد. $wait خانات تنتظر رد المنصة */
function home_strip_html(array $N, int $wait = 0): string
{
    $n = count($N) + $wait; if (!$n) return ''; ob_start(); ?>
    <section class="card dk" data-w="kpis" style="--n:<?= $n ?>" aria-label="<?= e(t('الأرقام')) ?>"<?= $wait ? ' aria-busy="true"' : '' ?>><?php foreach ($N as $x): [$l, $f, $a, $b, $u, $good] = $x; $p = $b === null ? null : ($b > 0 ? (int)round(($a - $b) / $b * 100) : ($a > 0 ? 'new' : 0)); ?>
      <a href="<?= e($u) ?>"><span><?= e($l) ?></span><strong dir="auto"><?= e($f) ?></strong><?= $x[6] ?? '' ?><?php if ($p !== null): ?><small class="<?= $p === 'new' || $p > 0 ? ($good ? 'up' : '') : ($p < 0 && $good ? 'dn' : '') ?>"><?= e($p === 'new' ? t('لا شيء في الأسبوع السابق') : ($p === 0 ? t('مثل الأسبوع السابق') : t('%s عن الأسبوع السابق', "\u{2066}" . ($p > 0 ? '+' : '') . $p . "%\u{2069}"))) ?></small><?php elseif (!isset($x[7]) && !isset($x[6])): ?><small><?= e(t('آخر 7 أيام')) ?></small><?php endif; ?><?php if (($x[7] ?? '') !== ''): ?><small><?= e($x[7]) ?></small><?php endif; ?></a><?php endforeach; for ($i = 0; $i < $wait; $i++): ?><div class="animate-pulse"><i></i><i></i></div><?php endfor; ?></section>
    <?php return (string)ob_get_clean();
}

/** ما بقي من يوم العملاء بترتيب الوقت: اجتماعات ومتابعات قادمة. المتأخر في «ما يحتاجك الآن» فلا يتكرر هنا */
function home_today_html(array $md): string
{
    $R = []; foreach ($md['meet'] as $m) $R[] = [(string)$m['start_at'], 'clock', (int)$m['id'], (string)$m['name'], t('اجتماع')];
    foreach ($md['later'] as $m) $R[] = [(string)$m['next_at'], 'phone', (int)$m['id'], (string)$m['name'], crm_note_tr((string)$m['next_note'])];
    if (!$R && !$md['due'] && !$md['new']) return '';
    usort($R, function ($a, $b) { return strcmp($a[0], $b[0]); }); ob_start(); ?>
    <section class="card d2-c<?= $R ? '' : ' slim' ?>" data-w="myday"><header><b><?= e(t('شغلك النهارده في العملاء')) ?></b><?php if ($md['new']): ?><small><?= e(t('عملاء جدد اليوم: %s', (int)$md['new'])) ?></small><?php elseif (!$R): ?><small><?= e(t('لا مواعيد متبقية اليوم.')) ?></small><?php endif; ?><?php if ($md['due']): ?><a class="btn-ghost" href="<?= e(url('prospects', ['queue' => 1])) ?>"><?= e(t('ابدأ شغل النهارده')) ?></a><?php endif; ?></header>
      <?php foreach (array_slice($R, 0, 6) as [$at, $ic, $id, $nm, $nt]): ?><a class="d2-r" href="<?= e(url('prospects', ['lead' => $id])) ?>"><time><?= e(fmt_date($at, 'h:i A')) ?></time><?= ui_icon($ic, 'w-4 h-4') ?><b dir="auto"><?= e($nm) ?></b><small><?= e($nt) ?></small></a><?php endforeach; ?></section>
    <?php return (string)ob_get_clean();
}

/** «أهداف الشهر»: تقدّم ثلاثة أهداف، أو سطر واحد إن لم تُحدَّد */
function home_goals_html(callable $go): string
{
    $wid = (int)ws('id'); $G = []; $gSet = false; $canG = can('goals.view') && module_enabled('analytics') && $go('goals') !== ''; $m = (new DateTime('now', new DateTimeZone(rp_tz($wid))));
    if ($canG) { $mt = rp_goal_metrics_mine(); $gs = array_intersect_key(rp_goals($wid, $m->format('Y-m')), $mt); $gSet = (bool)$gs; $val = rp_month_crm($wid, $m->format('Y-m')) + (mi_cache_get('goal.' . $wid . '.' . $m->format('Y-m'), 3 * 86400) ?: []);
        $el = max(0.0001, ((int)$m->format('j') - 1 + (int)$m->format('G') / 24) / (int)$m->format('t'));
        foreach ($gs as $k => $g) { $x = $val[$k] ?? null; $x = $x === null ? null : (float)$x; $tg = (float)$g['target']; $st = rp_goal_state($mt[$k]['lower'], $tg, $x, $el); $G[] = [$mt[$k]['label'], $x, $tg, $x === null || $tg <= 0 ? 0 : ($mt[$k]['lower'] ? ($x <= $tg ? 100 : $tg / $x * 100) : min(100, $x / $tg * 100)), $st]; }
        usort($G, function ($a, $b) { return ($a[1] === null) <=> ($b[1] === null) ?: ($b[4] === 'late') <=> ($a[4] === 'late'); }); $G = array_slice($G, 0, 3); }
    if (!$canG || !$G && !can('goals.manage')) return '';
    ob_start(); ?>
    <section class="card d2-c<?= $G ? '' : ' slim' ?>" data-w="pulse"><header><b><?= e(t('أهداف الشهر')) ?></b><?php if ($G): ?><a class="link text-sm" href="<?= e($go('goals')) ?>"><?= e(t('عرض الكل')) ?></a><?php else: ?><small><?= e(t('لم تُحدَّد أهداف لهذا الشهر.')) ?></small><a class="link text-sm" href="<?= e($go('goals')) ?>"><?= e(t('حدّد هدف الشهر')) ?></a><?php endif; ?></header>
      <?php foreach ($G as [$l, $x, $tg, $p, $st]): ?><div class="hp-b"><span><?= e($l) ?></span><bdi><?= $x === null ? e(t('افتح الأهداف لتحديث الرقم')) : e(an_num($x) . ' / ' . an_num($tg)) ?></bdi><i role="progressbar" aria-label="<?= e($l) ?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$p ?>"><u class="<?= $st === 'late' ? 'late' : '' ?>" style="width:<?= (int)$p ?>%"></u></i></div><?php endforeach; ?>
    </section>
    <?php return (string)ob_get_clean();
}

/** ثلاث منافسات مطابقة تنتهي قريبًا، من المخزن. ما ينتهي خلال 3 أيام مذكور في «ما يحتاجك الآن» */
function home_tenders_html(): string
{
    try { $m = mi_match(); $ids = array_map('intval', array_column($m['ids'] ?? [], 0)); if (!$ids) return '';
        $R = db()->query('SELECT id, name, agency, deadline FROM tenders WHERE deadline >= NOW() + INTERVAL 3 DAY AND id IN (' . implode(',', $ids) . ') ORDER BY deadline LIMIT 3')->fetchAll(); } catch (Throwable $e) { return ''; }
    if (!$R) return ''; ob_start(); ?>
      <div class="card" data-w="tenders"><div class="px-5 py-4 flex items-center justify-between"><b class="text-ink-900"><?= e(t('منافسات تناسبك')) ?></b><a class="link text-sm" href="<?= e(url('tenders')) ?>"><?= e(t('عرض الكل')) ?></a></div>
        <?php foreach ($R as $r): ?><a class="block px-5 py-3 border-t border-ink-100" href="<?= e(url('tender', ['id' => (int)$r['id']])) ?>" data-last-l="<?= e(mb_substr((string)$r['name'], 0, 80)) ?>"><span class="block text-sm text-ink-900 line-clamp-2" dir="auto"><?= e((string)$r['name']) ?></span><small class="block text-xs text-ink-500 mt-1"><bdi><?= e(mb_substr((string)$r['agency'], 0, 50)) ?></bdi> · <?= e(t('آخر موعد: %s', fmt_date($r['deadline'], 'd/m'))) ?></small></a><?php endforeach; ?></div>
    <?php return (string)ob_get_clean();
}
