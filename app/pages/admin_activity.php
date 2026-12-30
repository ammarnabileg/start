<?php
/** إدارة المنصة: سجل النشاط (لمدير النظام) */
admin_only();
$pdo = db();
$uq = in_str($_GET, 'u', 190); $wq = in_str($_GET, 'w', 120); // رقم أو بريد / رقم أو اسم
$act = in_str($_GET, 'act', 100); $sys = !empty($_GET['sys']); // تحديثات النظام مخفية ما لم تُطلب
$from = in_date($_GET, 'from'); $to = in_date($_GET, 'to'); $all = !empty($_GET['all']); $h24 = in_str($_GET, 'h', 3) === '24';
$badDate = array_values(array_filter([!$from ? in_str($_GET, 'from', 20) : '', !$to ? in_str($_GET, 'to', 20) : ''], 'strlen'));
if ($from && $to && $from > $to) [$from, $to] = [$to, $from];
if ($from || $to) $all = $h24 = false; elseif ($h24) $all = false;
$dflt = !$from && !$to && !$all && !$h24; // بلا مدة مختارة: آخر 30 يومًا، فالبحث في السجل كله أبطأ ويُطلب صراحة
if ($dflt) $from = (new DateTime('-29 days', new DateTimeZone(site_timezone())))->format('Y-m-d');

$where = []; $args = [];
if ($uq !== '') { if (preg_match('/^#(\d{1,9})$/', $uq, $m)) { $where[] = 'a.user_id = ?'; $args[] = (int)$m[1]; } else { $where[] = '(a.user_id = ? OR a.user_id IN (SELECT id FROM users WHERE email LIKE ? OR ' . ar_like('name') . '))'; array_push($args, preg_match('/^\d{1,9}$/', $uq) ? (int)$uq : -1, like_q($uq), ar_like_q($uq)); } }
if ($wq !== '') { if (preg_match('/^(?:#|REQ[\s_-]*)0*(\d{1,9})$/i', vxl_digits($wq), $m)) { $where[] = 'a.workspace_id = ?'; $args[] = (int)$m[1]; } else { $where[] = '(a.workspace_id = ? OR a.workspace_id IN (SELECT id FROM workspaces WHERE ' . ar_like('name') . '))'; array_push($args, preg_match('/^\d{1,9}$/', vxl_digits($wq)) ? (int)vxl_digits($wq) : -1, ar_like_q($wq)); } }
if ($act !== '') { // الاسم المعروض («تسجيل دخول») يُحوَّل إلى رموزه الداخلية
    $codes = array_values(array_filter($pdo->query('SELECT DISTINCT action FROM activity_log')->fetchAll(PDO::FETCH_COLUMN), function ($c) use ($act) { return mb_stripos(act_label((string)$c)['t'], $act) !== false; }));
    $keys = crm_note_likes($act, ACT_LOG_KEYS); // جمل النظام تُحفظ بمفتاحها، فيُبحث عنها بلغة القارئ
    $where[] = '(a.action LIKE ? OR a.details LIKE ?' . str_repeat(' OR a.details LIKE ?', count($keys)) . ($codes ? ' OR a.action IN (' . implode(',', array_fill(0, count($codes), '?')) . ')' : '') . ')'; array_push($args, like_q($act), like_q($act), ...$keys, ...$codes);
}
// اليوم بتوقيت العرض نفسه، لا بتوقيت الخادم
$utc = function (string $d, string $add) { return (new DateTime($d . ' ' . $add, new DateTimeZone(site_timezone())))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'); };
if ($from) { $where[] = 'a.created_at >= ?'; $args[] = $utc($from, '00:00:00'); }
if ($h24) $where[] = 'a.created_at > NOW() - INTERVAL 1 DAY';
if ($to) { $where[] = 'a.created_at < ?'; $args[] = $utc($to, '00:00:00 +1 day'); }
$hid = 0; if (!$sys && $act === '') { $q = $pdo->prepare('SELECT COUNT(*) FROM activity_log a WHERE ' . implode(' AND ', array_merge($where, ["a.action = 'system.auto_update'"]))); $q->execute($args); $hid = (int)$q->fetchColumn(); if ($hid) $where[] = "a.action <> 'system.auto_update'"; }
$base = 'FROM activity_log a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN workspaces ws ON ws.id = a.workspace_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
$filters = array_filter(['all' => $all ? '1' : '', 'h' => $h24 ? '24' : '', 'sys' => $sys ? '1' : '', 'u' => $uq, 'w' => $wq, 'act' => $act, 'from' => $dflt ? '' : (string)$from, 'to' => (string)$to], 'strlen');
$cap = 50000; $st = $pdo->prepare("SELECT COUNT(*) FROM (SELECT 1 $base LIMIT " . ($cap + 1) . ') x'); $st->execute($args); $total = (int)$st->fetchColumn(); // يكفي أن نعرف أنه أكثر من حد التصدير

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_str($_POST, 'action', 10) === 'export') { // يُسجَّل في السجل، فلا ينفّذه رابط
    log_activity('admin.activity_export', note('%s سجل', min($cap, $total))); // التصدير نفسه يُسجَّل
    session_write_close(); set_time_limit(300);
    $st = $pdo->prepare("SELECT a.id, a.created_at, u.name uname, u.email, ws.name wname, a.action, a.details, a.acted_by $base" . ($where ? ' AND' : ' WHERE') . ' a.id < ? ORDER BY a.id DESC LIMIT 2000');
    header('Content-Type: text/csv; charset=utf-8'); header('Cache-Control: no-store'); header('Content-Disposition: attachment; filename="activity-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w'); fwrite($out, "\xEF\xBB\xBF"); // عشان Excel يفهم العربي
    fputcsv($out, [t('الوقت'), t('المستخدم'), t('البريد الإلكتروني'), t('الشركة'), t('العملية'), t('الرمز'), t('التفاصيل')], ',', '"', '');
    $last = PHP_INT_MAX; $n = 0; // دفعات صغيرة: الملف الكبير لا يُحمَّل في الذاكرة
    do { $st->execute(array_merge($args, [$last])); $rows = $st->fetchAll(); act_acted($rows);
        foreach ($rows as $r) { if (++$n > $cap) break; $last = (int)$r['id']; fputcsv($out, csv_safe([adm_time((string)$r['created_at'], 'Y-m-d H:i:s'), (string)$r['uname'] . ($r['acted'] !== '' ? ' (' . t('نفّذها مدير المنصة %s', $r['acted']) . ')' : ''), (string)$r['email'], (string)$r['wname'], act_label((string)$r['action'])['t'], (string)$r['action'], act_tr((string)$r['action'], (string)$r['details'])]), ',', '"', ''); }
        flush();
    } while (count($rows) === 2000 && $n < $cap);
    exit;
}

// التنقل بآخر رقم معروض: الصفحة المئة بسرعة الأولى، ولا يتكرر سطر إذا أُضيف نشاط أثناء التصفح
$bf = (int)in_str($_GET, 'before', 12); $af = $bf ? 0 : (int)in_str($_GET, 'after', 12);
$st = $pdo->prepare("SELECT a.*, u.name uname, u.email uemail, ws.name wname, ws.status wstatus $base" . ($bf || $af ? ($where ? ' AND' : ' WHERE') . ($bf ? ' a.id < ' . $bf : ' a.id > ' . $af) : '') . ' ORDER BY a.id ' . ($af ? 'ASC' : 'DESC') . ' LIMIT 51');
$st->execute($args); $rows = $st->fetchAll(); $more1 = count($rows) > 50; $rows = array_slice($rows, 0, 50); if ($af) $rows = array_reverse($rows); act_acted($rows);
$older = $rows && ($af || $more1) ? (int)$rows[count($rows) - 1]['id'] : 0; $newer = $rows && ($bf || ($af && $more1)) ? (int)$rows[0]['id'] : 0;

render(t('سجل النشاط'), 'admin_activity', function () use ($rows, $total, $older, $newer, $dflt, $all, $h24, $badDate, $uq, $wq, $act, $from, $to, $filters, $cap, $hid, $sys) {
    // عمليات النشر تُحفظ JSON: يُعرض نصها ومنصاتها، والملف المصدَّر يبقى كما خُزّن
    $show = function (string $d): string { $j = $d !== '' && $d[0] === '{' ? json_decode($d, true) : null; if (!is_array($j)) return $d;
        $o = array_filter([is_string($j['text'] ?? null) ? $j['text'] : '', implode(is_rtl() ? '، ' : ', ', array_map('platform_label', array_filter((array)($j['plat'] ?? []), 'is_string'))), is_scalar($j['id'] ?? null) ? (string)$j['id'] : ''], 'strlen'); return $o ? implode(' · ', $o) : $d; };
    $in = function (string $name, string $l, string $v, string $ph = '', string $type = 'text') { return '<label class="block"><span class="label">' . e($l) . '</span><input type="' . $type . '" name="' . $name . '" value="' . e($v) . '" class="input" placeholder="' . e($ph) . '"' . ($type === 'date' ? ' dir="ltr"' : ' maxlength="120"') . '></label>'; };
    ?>
    <header class="ui-head"><div><h1><?= e(t('سجل النشاط')) ?></h1><p><?= e(t('كل ما حدث في المنصة: من فعله، وفي أي شركة، ومتى. التوقيت: %s.', site_timezone())) ?></p></div>
      <div><?php if ($total): ?><form method="post" action="<?= e(url('admin_activity', $filters)) ?>" data-no-ajax><?= csrf_field() ?><button class="btn-ghost" name="action" value="export"><?= ui_icon('download', 'w-4 h-4') ?> <?= e(t('تصدير إلى Excel')) ?></button></form><?php endif; ?></div></header>
    <?php $more = count(array_diff_key($filters, ['act' => 1, 'sys' => 1, 'all' => 1, 'h' => 1])); $tz = new DateTimeZone(site_timezone()); $td = (new DateTime('now', $tz))->format('Y-m-d');
    $quick = [[t('آخر 24 ساعة'), ['h' => '24'], $h24], [t('اليوم'), ['from' => $td, 'to' => $td], (string)$from === $td && (string)$to === $td], [t('آخر 7 أيام'), ['from' => $d7 = (new DateTime('-6 days', $tz))->format('Y-m-d'), 'to' => $td], (string)$from === $d7 && (string)$to === $td], [t('آخر 30 يومًا'), [], $dflt], [t('كل الوقت'), ['all' => '1'], $all]]; $keep = array_diff_key($filters, ['from' => 1, 'to' => 1, 'h' => 1, 'all' => 1]); ?>
    <form method="get" class="card p-4 mb-4 grid sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end adx-ff" role="search">
      <input type="hidden" name="p" value="admin_activity"><?php foreach (['sys' => $sys, 'all' => $all] as $hk => $hv) if ($hv) echo '<input type="hidden" name="' . $hk . '" value="1">'; if ($h24) echo '<input type="hidden" name="h" value="24">'; ?>
      <?= $in('act', t('العملية أو التفاصيل'), $act, t('مثال: تسجيل دخول')) ?>
      <button type="button" class="btn-ghost adx-fb" aria-expanded="false" aria-controls="aa-more" data-adx><?= e(t('الفلاتر')) ?><?= $more ? ' <span class="badge">' . $more . '</span>' : '' ?></button>
      <div class="adx-more" id="aa-more">
      <?= $in('u', t('المستخدم'), $uq, t('الاسم أو البريد')) . $in('w', t('الشركة'), $wq, t('اسم الشركة')) . $in('from', t('من تاريخ'), $dflt ? '' : (string)$from, '', 'date') . $in('to', t('إلى تاريخ'), (string)$to, '', 'date') ?>
      </div>
      <button class="btn-primary"><?= e(t('عرض')) ?></button>
    </form>
    <script>document.querySelector('[data-adx]').addEventListener('click', function () { var on = document.getElementById('aa-more').classList.toggle('on'); this.setAttribute('aria-expanded', on ? 'true' : 'false'); });</script>
    <nav class="flex gap-2 overflow-x-auto mb-3" style="scrollbar-width:none" aria-label="<?= e(t('الفترة')) ?>"><?php foreach ($quick as [$ql, $qp, $qon]): ?><a class="chip shrink-0 <?= $qon ? 'on' : '' ?>"<?= $qon ? ' aria-current="true"' : '' ?> href="<?= e(url('admin_activity', $qp + $keep)) ?>"><?= e($ql) ?></a><?php endforeach; ?></nav>
    <?php if ($badDate): ?><p class="text-sm text-red-700 mb-3" role="alert"><?= e(t('هذا التاريخ غير صحيح، ولم يُستخدم: %s', implode(is_rtl() ? '، ' : ', ', $badDate))) ?></p><?php endif; ?>
    <p class="text-sm text-ink-500 mb-3" role="status"><?= e(t('عدد السجلات: %s', $total > $cap ? t('أكثر من %s', number_format($cap)) : number_format($total))) ?><?php if ($dflt): ?> · <?= e(t('المعروض آخر 30 يومًا.')) ?><?php endif; ?><?php if ($filters): ?> · <a class="link" href="<?= e(url('admin_activity')) ?>"><?= e(t('مسح التصفية')) ?></a><?php endif; ?><?php if ($hid): ?> · <?= e(t('تحديثات النظام المخفية: %s', number_format($hid))) ?> <a class="link" href="<?= e(url('admin_activity', $filters + ['sys' => 1])) ?>"><?= e(t('إظهارها')) ?></a><?php elseif ($sys): ?> · <a class="link" href="<?= e(url('admin_activity', array_diff_key($filters, ['sys' => 1]))) ?>"><?= e(t('إخفاء تحديثات النظام')) ?></a><?php endif; ?><?php if ($total > $cap): ?> · <?= e(t('يشمل التصدير أحدث %s سجل. ضيّق المدة لتصدير الأقدم.', number_format($cap))) ?><?php endif; ?></p>
    <div class="card overflow-x-auto" tabindex="0" role="region" aria-label="<?= e(t('سجل النشاط')) ?>">
      <?php if (!$rows): echo ui_empty(t('لا يوجد نشاط مطابق'), $filters ? t('وسّع المدة أو امسح التصفية.') : '', 'list'); else: ?>
      <table class="w-full text-sm t-stack aa-t" data-no-search><thead class="text-ink-500 text-xs border-b border-ink-200"><tr><?php foreach ([t('الوقت'), t('المستخدم'), t('الشركة'), t('العملية'), t('التفاصيل')] as $h): ?><th scope="col" class="text-start font-medium px-4 py-3"><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody>
        <?php foreach ($rows as $r): $al = act_label((string)$r['action']); $det = preg_match('/^(team\.|reports?\.view$|settings\.update$|security\.new_device$|account\.session_end$)/', (string)$r['action']) ? act_detail((string)$r['action'], (string)$r['details'], (int)($r['workspace_id'] ?? 0) ?: null) : $show(act_tr((string)$r['action'], (string)$r['details'])); ?>
          <tr class="border-b border-ink-100 last:border-0 align-top">
            <td data-l="<?= e(t('الوقت')) ?>" class="px-4 py-2.5 text-xs text-ink-500 whitespace-nowrap"><bdi><?= e(adm_time((string)$r['created_at'])) ?></bdi></td>
            <td data-l="<?= e(t('المستخدم')) ?>" class="px-4 py-2.5"><?php if ($r['uname'] !== null): ?><span class="min-w-0"><a class="hover:underline" title="<?= e(t('كل نشاط هذا المستخدم')) ?>" href="<?= e(url('admin_activity', ['u' => '#' . (int)$r['user_id']])) ?>"><?= e($r['uname']) ?></a><span class="block text-xs text-ink-500 break-all"><bdi dir="ltr"><?= e((string)$r['uemail']) ?></bdi></span><?php if ($r['acted'] !== ''): ?><span class="block text-xs text-amber-700"><?= e(t('نفّذها مدير المنصة %s', $r['acted'])) ?></span><?php endif; ?></span><?php else: ?><span class="text-ink-500"><?= e($r['user_id'] ? t('حساب محذوف') : t('المنصة')) ?></span><?php endif; ?></td>
            <td<?= $r['wname'] !== null ? ' data-l="' . e(t('الشركة')) . '"' : '' ?> class="px-4 py-2.5 text-ink-600<?= $r['wname'] === null ? ' adx-e' : '' ?>"><?php if ($r['wname'] !== null): ?><a class="hover:underline" href="<?= e(url('admin_activity', ['w' => '#' . (int)$r['workspace_id']])) ?>"><?= e($r['wname']) ?></a><?= $r['wstatus'] === 'deleted' ? ' <span class="text-xs text-ink-500">(' . e(t('محذوفة')) . ')</span>' : '' ?><?php endif; ?></td>
            <td data-l="<?= e(t('العملية')) ?>" class="px-4 py-2.5"><span class="min-w-0"><span class="font-medium text-ink-900" title="<?= e($r['action']) ?>"><?= e($al['t']) ?></span></span></td>
            <td class="px-4 py-2.5 text-ink-600 text-xs max-w-md break-words<?= $det === '' ? ' adx-e' : '' ?>"><?php if (mb_strlen($det) > 90): ?><details><summary class="cursor-pointer"><?= e(mb_substr($det, 0, 90)) ?>…</summary><p class="mt-1" dir="auto"><?= e($det) ?></p><p class="mt-1 text-ink-500"><?= e(t('الرمز')) ?>: <bdi dir="ltr"><?= e($r['action']) ?></bdi></p></details><?php else: ?><span dir="auto"><?= e($det) ?></span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?></tbody></table><?php if (count($rows) > 15): ?><button type="button" class="btn-ghost w-full aa-more" onclick="this.previousElementSibling.classList.add('all');this.remove()"><?= e(t('عرض المزيد')) ?></button><?php endif; ?><?php endif; ?>
    </div>
    <?php if ($older || $newer): ?><nav class="flex gap-2 justify-center mt-5 items-center" aria-label="<?= e(t('صفحات النتائج')) ?>"><?php if ($newer): ?><a class="btn-ghost" href="<?= e(url('admin_activity', $filters)) ?>"><?= e(t('الأحدث')) ?></a><a class="btn-ghost" href="<?= e(url('admin_activity', $filters + ['after' => $newer])) ?>"><?= e(t('السابق')) ?></a><?php endif; ?><?php if ($older): ?><a class="btn-ghost" href="<?= e(url('admin_activity', $filters + ['before' => $older])) ?>"><?= e(t('التالي')) ?></a><?php endif; ?></nav><?php endif; ?>
    <?php
}, ['hideTitle' => true]);
