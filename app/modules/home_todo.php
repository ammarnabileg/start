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
        $q = db()->prepare("SELECT id, name, company, next_at, next_note, COUNT(*) OVER () n FROM crm_leads WHERE workspace_id = ? AND stage NOT IN ('won','lost') AND next_at < NOW()" . (can('crm.manage') ? '' : " AND (owner_id = $uid OR owner_id IS NULL)") . ' ORDER BY next_at DESC LIMIT 3'); $q->execute([$wid]); $rows = $q->fetchAll(); // الأحدث أولًا: القديم جدًّا غالبًا لم يعد عاجلًا، ويبقى في العدد
        foreach ($rows as $r) $add('ld:' . $r['id'] . ':' . strtotime((string)$r['next_at']), 'phone', true, t('متابعة متأخرة: %s', $line((string)($r['name'] ?: $r['company']), 60)), $line(implode(' · ', array_filter([fmt_date($r['next_at'], 'd/m h:i A'), crm_note_tr((string)$r['next_note'])]))), $go('prospects', ['lead' => (int)$r['id']]), t('فتح العميل'));
        $n = (int)($rows[0]['n'] ?? 0); if ($n > 3) $add('ldn:' . $n . ':' . date('Ymd'), 'phone', false, t('متابعات متأخرة أخرى: %s', $n - 3), '', $go('prospects', ['stat' => 'due']), t('عرض')); });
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

    // الأهم أولًا، حسب نوع البند
    $rank = ['acc' => 0, 'ada' => 1, 'pa' => 2, 'ld' => 3, 'ldn' => 4, 'msg' => 5, 'pf' => 6, 'al' => 7, 'tn' => 8]; usort($o, function ($a, $b) use ($rank) { return $rank[strstr($a['k'], ':', true)] <=> $rank[strstr($b['k'], ':', true)]; });
    $done = json_decode((string)setting(home_done_key(), ''), true); $done = is_array($done) ? $done : [];
    return array_slice(array_values(array_filter($o, function ($x) use ($done) { return (int)($done[$x['k']] ?? 0) < time(); })), 0, 25);
}

/** «تم» يخفي البند حتى تتغيّر حالته (أو 30 يومًا)، و«غدًا» يعيده صباح الغد، و«تراجع» يعيده الآن */
function home_todo_set(string $k, string $act): bool
{
    if (!preg_match('/^[a-z]{2,4}:[\w:]{1,60}$/', $k) || !in_array($act, ['done', 'later', 'undo'], true) || $act === 'done' && preg_match('/^(acc|ada|pa):/', $k)) return false; // ما زال معطلًا أو ينتظره غيره: يُؤجَّل ولا يُخفى
    $at = $act === 'done' ? time() + 30 * 86400 : (new DateTime('tomorrow 06:00', new DateTimeZone(site_timezone())))->getTimestamp();
    setting_json_edit(home_done_key(), function (array $v) use ($k, $act, $at) { foreach ($v as $x => $t) if ((int)$t < time()) unset($v[$x]); unset($v[$k]); if ($act !== 'undo') $v[$k] = $at; return array_slice($v, -60, null, true); });
    return true;
}

function home_todo_html(array $items): string
{
    ob_start(); ?>
    <section class="card mb-6 ht" data-w="todo" id="home-todo" aria-labelledby="ht-h" data-n="7">
      <header><b id="ht-h"><?= e(t('ما يحتاجك الآن')) ?></b><span class="ht-c"<?= $items ? '' : ' hidden' ?>><?= count($items) ?></span></header>
      <ul><?php foreach ($items as $i => $x): ?>
        <li data-k="<?= e($x['k']) ?>"<?= $i >= 7 ? ' hidden' : '' ?>><span class="ht-i<?= $x['red'] ? ' red' : '' ?>"><?= ui_icon($x['ic'], 'w-4 h-4') ?></span>
          <div class="ht-t"><b dir="auto"><?= e($x['l']) ?></b><?php if ($x['s'] !== ''): ?><small><?= e($x['s']) ?></small><?php endif; ?></div>
          <div class="ht-b"><a class="btn-ghost" href="<?= e($x['u']) ?>"><?= e($x['b']) ?></a><button type="button" data-ht="later" title="<?= e(t('تأجيل إلى الغد')) ?>" aria-label="<?= e(t('تأجيل إلى الغد')) ?>"><?= ui_icon('clock', 'w-4 h-4') ?></button><?php if (!preg_match('/^(acc|ada|pa):/', $x['k'])): ?><button type="button" data-ht="done" title="<?= e(t('تم')) ?>" aria-label="<?= e(t('تم')) ?>"><?= ui_icon('check', 'w-4 h-4') ?></button><?php endif; ?></div></li><?php endforeach; ?></ul>
      <p class="ht-e"<?= $items ? ' hidden' : '' ?>><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('لا شيء عاجل.')) ?></p>
    </section>
    <?php return (string)ob_get_clean();
}
