<?php
/** #47 سجل النشر: من نشر أو عدّل أو جدول، ومتى - بنص المنشور والمنصات والطريقة والموعد ورابط المنشور. للعرض فقط */
$wid = (int)ws('id');
$G = function (string $k): string { return is_string($_GET[$k] ?? null) ? trim((string)$_GET[$k]) : ''; };
$plats = ['facebook', 'instagram', 'linkedin', 'twitter', 'tiktok', 'youtube', 'threads', 'pinterest', 'googlebusiness', 'reddit', 'bluesky', 'telegram', 'snapchat'];
$modes = ['now' => [t('نُشر فورًا'), 'bg-lime-100 text-lime-800'], 'schedule' => [t('مجدول'), 'bg-sky-100 text-sky-800'], 'queue' => [t('في الطابور'), 'bg-violet-100 text-violet-800'], 'draft' => [t('مسودة'), 'bg-ink-100 text-ink-700']];
$kinds = ['post' => t('المنشورات'), 'comment' => t('التعليقات'), 'queue' => t('الطوابير')];
$F = ['u' => (int)$G('u'), 'k' => isset($kinds[$G('k')]) ? $G('k') : '', 'm' => isset($modes[$G('m')]) ? $G('m') : '', 'pl' => in_array($G('pl'), $plats, true) ? $G('pl') : '',
    'q' => mb_substr($G('q'), 0, 80), 'd' => in_array($G('d'), ['7', '30', '90', 'all'], true) ? $G('d') : '30'];
$per = 50; $pg = max(1, min(2000, (int)$G('pg')));
$labels = [
    'post.create_pro' => t('أنشأ منشورًا'), 'post.bulk' => t('رفع جماعي'), 'post.bulk_direct' => t('رفع جماعي'), 'post.duplicate' => t('نسخ منشورًا'), 'post.reschedule_failed' => t('تعذّر عليه تغيير موعد منشور'),
    'post.approval_request' => t('طلب موافقة'), 'post.approve' => t('وافق على منشور'), 'post.reject' => t('رفض منشورًا'), 'post.evergreen' => t('ضبط إعادة النشر'), 'post.evergreen_run' => t('إعادة نشر تلقائية'),
    'post.signature' => t('غيّر توقيع الشركة'), 'post.tags' => t('أضاف وسومًا'), 'post.note' => t('أضاف ملاحظة على منشور'), 'post.preview_link' => t('أنشأ رابط معاينة للعميل'), 'post.preview_revoke' => t('ألغى رابط معاينة'), 'post.goals' => t('عدّل الأهداف'), 'post.delete' => t('حذف منشورًا'), 'post.edit' => t('عدّل منشورًا'),
    'post.approval_withdrawn' => t('سحب طلب موافقة'), 'post.approved' => t('وافق على منشور'), 'post.rejected' => t('رفض منشورًا'), 'post.reschedule' => t('غيّر موعد منشور'), 'post.shift' => t('أزاح مواعيد منشورات'), 'post.replace' => t('استبدل نصًّا في منشورات'),
    'post.update' => t('عدّل منشورًا'), 'post.edit_published' => t('عدّل منشورًا بعد نشره'), 'post.unpublish' => t('حذف منشورًا من المنصة'), 'post.repost' => t('أعاد نشر منشور'), 'post.retry' => t('أعاد محاولة النشر'), 'post.copy_week' => t('نسخ منشورات أسبوع'), 'post.fill_gap' => t('ملأ موعدًا فارغًا'),
    'post.partial' => t('نشر منشورًا على بعض الحسابات'), 'content_bank.now' => t('نشر من المخزون'), 'content_bank.queue' => t('أضاف من المخزون إلى الطابور'), 'content_bank.schedule' => t('جدول من المخزون'),
    'comment.reply' => t('ردّ على تعليق'), 'comment.like' => t('تفاعل مع تعليق'), 'comment.unlike' => t('أزال تفاعله مع تعليق'), 'comment.reply_bulk' => t('ردّ على تعليقات'), 'comment.delete' => t('حذف تعليقًا'), 'comment.hide' => t('أخفى تعليقًا'), 'comment.hide_bulk' => t('أخفى تعليقات'), 'comment.autohide' => t('إخفاء تلقائي لتعليقات'), 'comment.autohide_cfg' => t('غيّر إعداد الإخفاء التلقائي'),
    'queue.create' => t('أنشأ طابور نشر'), 'queue.update' => t('عدّل طابور نشر'), 'queue.delete' => t('حذف طابور نشر'),
];
$noText = ['post.goals', 'post.evergreen', 'comment.autohide_cfg', 'post.bulk']; // تفاصيلها أرقام تقنية لا تفيد القارئ

/** تفاصيل العملية: الجديدة JSON، والقديمة سطر مثل «now 2 accounts x25» أو «رقم_المنشور منصة نص» */
$asSch = function (string $act): bool { return in_array($act, ['post.repost', 'post.copy_week', 'post.fill_gap', 'post.evergreen_run'], true); }; // تنشئ منشورًا مجدولًا دون أن تذكر طريقته: قاعدة واحدة للبطاقات والفلتر والقائمة
$parse = function (string $act, string $d) use ($plats, $noText, $asSch): array {
    $o = ['mode' => $asSch($act) ? 'schedule' : '', 'n' => 0, 'x' => 1, 'plat' => [], 'text' => '', 'id' => '', 'at' => '', 'media' => 0, 'from' => '', 'to' => ''];
    if (strpos($act, 'content_bank.') === 0) $o['mode'] = substr($act, 13);
    $j = json_decode($d, true);
    if (is_array($j) && ($j['v'] ?? 0) === 2) {
        foreach (['mode', 'text', 'id', 'at', 'from', 'to'] as $k) if (is_scalar($j[$k] ?? null) && (string)$j[$k] !== '') $o[$k] = (string)$j[$k];
        foreach (['n', 'media'] as $k) $o[$k] = (int)($j[$k] ?? 0); $o['x'] = max(1, (int)($j['x'] ?? 1)); $o['plat'] = array_values(array_filter((array)($j['plat'] ?? []), 'is_string'));
        return $o;
    }
    if (preg_match('/^(now|schedule|queue|draft) (\d+) accounts(?: x(\d+))?/', $d, $m)) return ['mode' => $m[1], 'n' => (int)$m[2], 'x' => max(1, (int)($m[3] ?? 1))] + $o;
    if (preg_match('/^(\d+)\/(\d+)$/', $d, $m)) { $o['text'] = t('%s من %s سطر', $m[1], $m[2]); return $o; }
    if (note_dec($d) !== null) { $o['text'] = note_text($d); return $o; }
    if (strpos($act, 'content_bank.') === 0 && preg_match('/^#\d+ (.*?)(?: @ (\d{4}-\d\d-\d\dT[\d:]+))?$/su', $d, $m)) { $o['text'] = $m[1]; $o['at'] = (string)($m[2] ?? ''); return $o; }
    if ($act === 'post.partial') return $o; // الأقدم: أرقام حسابات لا تفيد القارئ
    if ($act === 'post.approval_request') { $o['text'] = $d; return $o; } // بداية النص وحدها، فلا تُقرأ رقمًا
    if (preg_match('/^((?=[\w-]*\d)[A-Za-z0-9_-]{12,64})(?:\s+(.*))?$/su', $d, $m)) { // رقم المنشور: حروف لاتينية فيها رقم
        $o['id'] = $m[1]; $rest = (string)($m[2] ?? '');
        if (preg_match('/^([a-z]+)(?:\s+[\w-]{12,64})?(?:\s+(.*))?$/su', $rest, $r) && in_array($r[1], $plats, true)) { $o['plat'] = [$r[1]]; $rest = (string)($r[2] ?? ''); }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $rest)) { $o['at'] = $rest; $rest = ''; }
        $o['text'] = in_array($act, $noText, true) || in_array($act, ['post.shift', 'post.replace'], true) ? '' : $rest;
        return $o;
    }
    if (!in_array($act, $noText, true)) $o['text'] = $d;
    return $o;
};
$like = function (string $s): string { return addcslashes($s, '%_\\'); };

// العضو المقيَّد بحسابات محددة: السجل القديم لا يذكر الحساب، فيرى عملياته هو وحدها بدل كشف منشورات حسابات غيره
$mine = acc_allowed() !== null; $me = (int)(current_user()['id'] ?? 0);
$bankIn = "'content_bank.now', 'content_bank.queue', 'content_bank.schedule'"; // ما خرج من مخزون المحتوى منشور كغيره
$base = "a.workspace_id = ? AND (a.action LIKE 'post.%' OR a.action IN ($bankIn) OR a.action LIKE 'comment.%' OR a.action LIKE 'queue.%')"; $bArgs = [$wid];
if ($mine) { $base .= ' AND a.user_id = ?'; $bArgs[] = $me; }
$w = $base; $args = $bArgs;
if ($F['u'] && !$mine) { $w .= ' AND a.user_id = ?'; $args[] = $F['u']; } elseif ($mine) $F['u'] = 0;
if ($F['k'] === 'post') $w .= " AND (a.action LIKE 'post.%' OR a.action IN ($bankIn))"; elseif ($F['k'] !== '') { $w .= ' AND a.action LIKE ?'; $args[] = $F['k'] . '.%'; }
if ($F['d'] !== 'all') { $w .= ' AND a.created_at >= NOW() - INTERVAL ' . (int)$F['d'] . ' DAY'; }
if ($F['q'] !== '') { // في نص المنشور وحده داخل JSON، لا في أسماء حقوله
    $w .= " AND ((a.details LIKE '{%' AND a.details LIKE ?) OR (a.details NOT LIKE '{%' AND a.details LIKE ?))";
    $args[] = '%"text":"%' . $like(substr((string)json_encode($F['q'], JSON_UNESCAPED_UNICODE), 1, -1)) . '%'; $args[] = '%' . $like($F['q']) . '%';
}
if ($F['m'] !== '') { $w .= ' AND (a.details LIKE ? OR a.details LIKE ?' . (in_array($F['m'], ['now', 'queue', 'schedule'], true) ? " OR a.action = 'content_bank.{$F['m']}'" : '') . ($F['m'] === 'schedule' ? " OR a.action IN ('post.repost', 'post.copy_week', 'post.fill_gap', 'post.evergreen_run')" : '') . ')'; $args[] = '%"mode":"' . $F['m'] . '"%'; $args[] = $F['m'] . ' %'; }
if ($F['pl'] !== '') { $w .= ' AND (a.details LIKE ? OR a.details LIKE ?)'; $args[] = '%"plat":[%"' . $F['pl'] . '"%'; $args[] = '% ' . $F['pl'] . '%'; }

$rows = []; $total = 0; $users = []; $dbErr = false; $sum = ['posts' => 0, 'by' => [], 'mode' => []];
try {
    if ($G('csv') === '1') {
        $st = db()->prepare("SELECT a.action, a.details, a.created_at, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE $w ORDER BY a.id DESC LIMIT 10000"); $st->execute($args);
        header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="post-log-' . fmt_date('now', 'Y-m-d') . '.csv"'); header('X-Content-Type-Options: nosniff');
        $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
        $safe = function ($s) { $s = (string)$s; return preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s; }; // نص يبدأ بـ = لا يعمل معادلة في Excel
        fputcsv($o, [t('التاريخ'), t('العضو'), t('العملية'), t('الطريقة'), t('المنصات'), t('موعد النشر'), t('النص'), t('رقم المنشور')], ',', '"', '');
        while ($r = $st->fetch()) { $x = $parse((string)$r['action'], (string)$r['details']); fputcsv($o, array_map($safe, [fmt_date($r['created_at'], 'Y-m-d H:i'), $r['name'] ?: t('النظام'), $labels[$r['action']] ?? $r['action'], $modes[$x['mode']][0] ?? '', implode(' | ', array_map('platform_label', $x['plat'])), $x['at'], $x['text'], $x['id']]), ',', '"', ''); }
        fclose($o); exit;
    }
    $st = db()->prepare("SELECT COUNT(*) FROM activity_log a WHERE $w"); $st->execute($args); $total = (int)$st->fetchColumn();
    $pages = max(1, (int)ceil($total / $per)); $pg = min($pg, $pages);
    $st = db()->prepare("SELECT a.id, a.action, a.details, a.created_at, a.user_id, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE $w ORDER BY a.id DESC LIMIT $per OFFSET " . (($pg - 1) * $per)); $st->execute($args); $rows = $st->fetchAll();
    if (!$mine) { $st = db()->prepare("SELECT DISTINCT u.id, u.name FROM activity_log a JOIN users u ON u.id = a.user_id WHERE $base ORDER BY u.name"); $st->execute($bArgs); $users = $st->fetchAll(); }
    // ملخص الفترة المختارة: كل ما أنشأ منشورًا، ومنه الرفع الجماعي والموافقات وإعادة النشر
    $st = db()->prepare("SELECT a.action, a.details, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE $w AND a.action IN ('post.create_pro','post.bulk_direct','post.bulk','post.approve','post.approved','post.repost','post.copy_week','post.fill_gap','post.evergreen_run',$bankIn) ORDER BY a.id DESC LIMIT 20000"); $st->execute($args);
    while ($r = $st->fetch()) {
        $x = $parse((string)$r['action'], (string)$r['details']); $k = $x['x']; $m = $x['mode'];
        if (in_array($r['action'], ['post.bulk', 'post.bulk_direct'], true) && preg_match('/^(\d+)\/\d+/', (string)$r['details'], $mm)) { $k = (int)$mm[1]; if (!$k) continue; }
        $sum['posts'] += $k; $nm = $r['name'] ?: t('النظام'); $sum['by'][$nm] = ($sum['by'][$nm] ?? 0) + $k; if ($m !== '') $sum['mode'][$m] = ($sum['mode'][$m] ?? 0) + $k;
    }
    arsort($sum['by']);
} catch (Throwable $e) { error_log('post_log: ' . $e->getMessage()); $dbErr = true; $pages = 1; }

// منشور حُذف بعد عمليته: رابطه يفتح صفحة خطأ
$gone = [];
if ($rows) { try {
    $ids = []; foreach ($rows as $r) { $x = $parse((string)$r['action'], (string)$r['details']); if ($x['id'] !== '') $ids[$x['id']] = 1; }
    if ($ids) { $ids = array_map('strval', array_keys($ids)); $st = db()->prepare("SELECT details FROM activity_log WHERE workspace_id = ? AND action = 'post.delete' AND details IN (" . implode(',', array_fill(0, count($ids), '?')) . ')'); $st->execute(array_merge([$wid], $ids)); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $g) $gone[(string)$g] = 1; }
} catch (Throwable $e) { error_log('post_log gone: ' . $e->getMessage()); } }
$may = function (string $p): bool { $pp = page_permission($p); return !$pp || can((string)$pp); };

render(t('سجل النشر'), 'post_log', function () use ($gone, $may, $rows, $users, $F, $labels, $modes, $kinds, $plats, $parse, $sum, $total, $pg, $pages, $dbErr, $mine) {
    $tz = new DateTimeZone(site_timezone()); $today = (new DateTime('now', $tz))->format('Y-m-d'); $yest = (new DateTime('yesterday', $tz))->format('Y-m-d');
    $wd = [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')];
    $n2 = function (int $n): string { return $n === 1 ? t('حساب واحد') : ($n === 2 ? t('حسابان') : ($n % 100 >= 3 && $n % 100 <= 10 ? t('%s حسابات', $n) : t('%s حسابًا', $n))); };
    $periods = ['7' => t('آخر 7 أيام'), '30' => t('آخر 30 يومًا'), '90' => t('آخر 90 يومًا'), 'all' => t('كل الوقت')];
    $qs = array_filter($F, function ($v) { return $v !== '' && $v !== 0; }); if ($F['d'] === '30') unset($qs['d']); // الفترة الافتراضية ليست فلترًا
    $sel = function (string $n, string $lab, string $all, array $opts) use ($F) { echo '<select name="' . $n . '" class="input !mt-0 !py-1.5 !w-auto text-sm" aria-label="' . e($lab) . '">' . ($all !== '' ? '<option value="">' . e($all) . '</option>' : '');
        foreach ($opts as $k => $l) echo '<option value="' . e($k) . '"' . ((string)$F[$n] === (string)$k ? ' selected' : '') . '>' . e($l) . '</option>'; echo '</select>'; };
    ?>
  <div class="ui-head">
    <div class="min-w-0"><h1><?= e(t('سجل النشر')) ?></h1><p><?= e($mine ? t('حسابك مقيَّد بحسابات محددة، فيعرض السجل عملياتك أنت.') : t('من نشر أو عدّل أو جدول، ومتى. الأوقات بتوقيت الشركة.')) ?></p></div>
    <?php if ($total): ?><a class="btn-ghost text-sm" href="<?= e(url('post_log', $qs + ['csv' => 1])) ?>" download><?= ui_icon('download', 'w-4 h-4') ?> <?= e(t('تصدير CSV')) ?></a><?php endif; ?>
  </div>
  <?php if ($dbErr): ?><div class="ds-state ds-state--error"><div class="ds-state-ico"><?= ui_icon('alert', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e(t('تعذّر جلب السجل')) ?></div><div class="ds-state-actions"><a class="btn-primary" href="<?= e(url('post_log', $qs)) ?>"><?= e(t('أعد المحاولة')) ?></a></div></div><?php return; endif; ?>
  <div class="ui-kpis" aria-label="<?= e($periods[$F['d']]) ?>">
    <div class="ui-kpi"><span><?= e(t('منشورات أُنشئت')) ?> · <?= e($periods[$F['d']]) ?></span><b><?= number_format($sum['posts']) ?></b></div>
    <?php foreach (['now', 'schedule', 'queue'] as $mk): ?>
      <div class="ui-kpi"><span><?= e($modes[$mk][0]) ?></span><b><?= number_format($sum['mode'][$mk] ?? 0) ?></b></div>
    <?php endforeach; $rest = $sum['posts'] - array_sum(array_intersect_key($sum['mode'] ?? [], ['now' => 1, 'schedule' => 1, 'queue' => 1])); if ($rest > 0): ?>
      <div class="ui-kpi"><span><?= e(t('مسودات وغير محدد')) ?></span><b><?= number_format($rest) ?></b></div>
    <?php endif; ?>
  </div>

  <form class="card p-3 mb-4 flex flex-wrap items-center gap-2 text-sm" id="pl-f" role="search"><input type="hidden" name="p" value="post_log"><?php if (is_embed()): ?><input type="hidden" name="embed" value="1"><?php endif; ?>
    <label class="mk-search flex-1"><?= ui_icon('search') ?><input type="search" name="q" maxlength="80" value="<?= e($F['q']) ?>" placeholder="<?= e(t('ابحث في نص المنشورات…')) ?>" aria-label="<?= e(t('ابحث في نص المنشورات…')) ?>"></label>
    <?php $fc = count(array_diff_key($qs, ['q' => 1])); ?>
    <button type="button" class="btn-ghost adx-fb" aria-expanded="false" aria-controls="pl-more" data-adx><?= ui_icon('gear', 'w-4 h-4') ?><?= e(t('الفلاتر')) ?><?= $fc ? ' <span class="badge">' . $fc . '</span>' : '' ?></button>
    <div class="adx-more" id="pl-more">
    <?php $sel('d', t('الفترة'), '', $periods);
    if (count($users) > 1) $sel('u', t('العضو'), t('كل الفريق'), array_column($users, 'name', 'id'));
    $sel('k', t('نوع العملية'), t('كل العمليات'), $kinds);
    $sel('m', t('طريقة النشر'), t('كل الطرق'), array_map(function ($x) { return $x[0]; }, $modes));
    $sel('pl', t('المنصة'), t('كل المنصات'), array_combine($plats, array_map('platform_label', $plats))); ?>
    <button class="btn-ghost text-sm"><?= e(t('بحث')) ?></button>
    </div>
    <?php if ($qs): ?><a href="<?= e(url('post_log')) ?>" class="link text-xs whitespace-nowrap"><?= e(t('مسح الفلاتر')) ?></a><?php endif; ?>
    <?php if (count($sum['by']) > 1): ?><div class="w-full flex flex-wrap gap-1.5 text-xs pt-1"><span class="text-ink-500"><?= e(t('منشورات كل عضو:')) ?></span><?php foreach (array_slice($sum['by'], 0, 8, true) as $n => $c): ?><span class="rounded-full bg-ink-100 px-2 py-0.5 text-ink-700"><?= e($n) ?> · <b><?= (int)$c ?></b></span><?php endforeach; ?></div><?php endif; ?>
  </form>
  <script<?= csp_nz() ?>>document.getElementById('pl-f').addEventListener('change', function (e) { if (e.target.tagName === 'SELECT') this.submit(); });
    document.querySelector('[data-adx]').addEventListener('click', function () { var on = document.getElementById('pl-more').classList.toggle('on'); this.setAttribute('aria-expanded', on ? 'true' : 'false'); });</script>

  <?php if (!$rows): ?>
    <div class="ds-state"><div class="ds-state-ico"><?= ui_icon('list', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e($qs ? t('لا توجد عمليات مطابقة.') : t('لا توجد عمليات في هذه الفترة')) ?></div><div class="ds-state-text"><?= e($qs ? t('غيّر الفلاتر أو وسّع الفترة.') : t('تظهر هنا كل عملية نشر أو تعديل أو رد يقوم بها الفريق.')) ?></div>
      <?php if ($qs): ?><div class="ds-state-actions"><a href="<?= e(url('post_log')) ?>" class="btn-ghost"><?= e(t('مسح الفلاتر')) ?></a></div><?php endif; ?></div>
  <?php return; endif; ?>
  <div class="card overflow-hidden">
    <?php $lastDay = ''; foreach ($rows as $r): $act = (string)$r['action']; $x = $parse($act, (string)$r['details']); $day = fmt_date($r['created_at'], 'Y-m-d');
      if ($day !== $lastDay): $lastDay = $day; ?>
        <h2 class="adx-day"><?= e($day === $today ? t('اليوم') : ($day === $yest ? t('أمس') : $wd[(int)fmt_date($r['created_at'], 'w')] . ' ' . fmt_date($r['created_at'], 'd/m/Y'))) ?></h2>
      <?php endif; $m = $act === 'post.approval_request' ? '' : $x['mode']; $dt1 = function (string $v) use ($tz): string { if ($v === '') return ''; try { $s = (new DateTime($v, $tz))->setTimezone($tz)->format('d/m/Y h:i A'); return lang() === 'ar' ? strtr($s, ['AM' => 'ص', 'PM' => 'م']) : $s; } catch (Throwable $e) { return ''; } }; $at = $dt1($x['at']); $fr = $dt1($x['from']);
      $who = $r['name'] ?: t('النظام'); $isP = strpos($act, 'post.') === 0 || strpos($act, 'content_bank.') === 0; ?>
      <div class="flex items-start gap-3 px-4 py-3 text-sm border-t border-ink-100">
        <?= $r['name'] ? avatar(null, $r['name'], 'w-8 h-8') : '<span class="w-8 h-8 rounded-full bg-ink-100 text-ink-500 grid place-items-center shrink-0">' . ui_icon('gear', 'w-4 h-4') . '</span>' ?>
        <div class="flex-1 min-w-0">
          <div class="flex flex-wrap items-center gap-1.5">
            <b class="text-ink-900"><?= e($who) ?></b> <span class="text-ink-600"><?= e($labels[$act] ?? t('عملية أخرى')) ?></span>
            <?php if (isset($modes[$m])): ?><span class="rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $modes[$m][1] ?>"><?= e($modes[$m][0]) ?></span><?php endif; ?>
            <?php foreach ($x['plat'] as $pl): if ($pl === '') continue; ?><span title="<?= e(platform_label($pl)) ?>" role="img" aria-label="<?= e(platform_label($pl)) ?>"><?= platform_icon($pl, 'w-4 h-4', 'color') ?></span><?php endforeach; ?>
            <?php if ($x['n'] > 0): ?><span class="text-[11px] text-ink-500"><?= e($n2($x['n'])) ?></span><?php endif; ?>
            <?php if ($x['x'] > 1): ?><span class="rounded-full bg-amber-100 text-amber-800 px-2 py-0.5 text-[11px] font-semibold" title="<?= e(t('عدد المنشورات في العملية')) ?>">×<?= $x['x'] ?></span><?php endif; ?>
            <?php if ($x['media'] > 0): ?><span class="inline-flex items-center gap-1 text-[11px] text-ink-500" title="<?= e(t('صور أو فيديو')) ?>"><?= ui_icon('image', 'w-3.5 h-3.5') ?> <?= $x['media'] ?></span><?php endif; ?>
          </div>
          <?php if (trim($x['text']) !== '' && !ctype_digit(trim($x['text']))): ?><p class="mt-1 text-ink-700 line-clamp-2 break-words"><bdi><?= e(mb_substr($x['text'], 0, 300)) ?></bdi></p><?php endif; ?>
          <?php if ($x['to'] !== ''): ?><p class="mt-0.5 text-[11px] text-ink-600"><?= e(t('وصل إلى: %s', $x['to'])) ?></p><?php endif; ?>
          <?php if ($at !== ''): ?><p class="mt-0.5 text-[11px] text-sky-700"><?= e($fr !== '' ? t('نُقل الموعد من %1$s إلى %2$s', $fr, $at) : t('موعد النشر: %s', $at)) ?></p><?php endif; ?>
        </div>
        <div class="flex flex-col items-end gap-1 shrink-0">
          <span class="text-xs text-ink-500 whitespace-nowrap" dir="ltr"><?= e(fmt_date($r['created_at'], 'h:i A')) ?></span>
          <?php if ($x['id'] !== '' && $isP && $act !== 'post.delete' && isset($gone[$x['id']])): ?><span class="text-xs text-ink-500"><?= e(t('المنشور محذوف')) ?></span>
          <?php elseif ($x['id'] !== '' && $isP && $act !== 'post.delete'): ?><a href="<?= e(url('post_edit', ['id' => $x['id'], 'ret' => 'index.php?' . http_build_query(['p' => 'post_log'] + $qs + ($pg > 1 ? ['pg' => $pg] : []))])) ?>" class="text-xs link adx-sum"><?= e(t('افتح المنشور')) ?></a>
          <?php elseif (in_array($act, ['post.approval_request', 'post.reject', 'post.approval_withdrawn'], true) && $may('approvals')): ?><a href="<?= e(url('approvals')) ?>" class="text-xs link adx-sum"><?= e(t('افتح الموافقات')) ?></a>
          <?php elseif (strpos($act, 'comment.') === 0 && $may('comments')): ?><a href="<?= e(url('comments')) ?>" class="text-xs link adx-sum"><?= e(t('التعليقات')) ?></a>
          <?php elseif (strpos($act, 'queue.') === 0 && $may('queue')): ?><a href="<?= e(url('queue')) ?>" class="text-xs link adx-sum"><?= e(t('الطوابير')) ?></a><?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <nav class="flex flex-wrap items-center justify-between gap-2 mt-3 text-sm" aria-label="<?= e(t('صفحات السجل')) ?>">
    <span class="text-ink-500"><?= e(t('%s-%s من %s عملية', number_format(($pg - 1) * 50 + 1), number_format(($pg - 1) * 50 + count($rows)), number_format($total))) ?><?php if ($total > 10000): ?> · <?= e(t('يشمل التصدير أحدث %s سجل. ضيّق المدة لتصدير الأقدم.', number_format(10000))) ?><?php endif; ?></span>
    <?php if ($pages > 1): ?><span class="flex gap-2">
      <?php if ($pg > 1): ?><a class="btn-ghost !py-1.5 text-sm" rel="prev" href="<?= e(url('post_log', $qs + ['pg' => $pg - 1])) ?>"><?= e(t('السابق')) ?></a><?php endif; ?>
      <?php if ($pg < $pages): ?><a class="btn-ghost !py-1.5 text-sm" rel="next" href="<?= e(url('post_log', $qs + ['pg' => $pg + 1])) ?>"><?= e(t('التالي')) ?></a><?php endif; ?></span><?php endif; ?>
  </nav>
<?php }, ['hideTitle' => true]);
