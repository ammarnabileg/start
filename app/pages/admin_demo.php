<?php
/** إدارة البيئة التجريبية (لمدير النظام بس). بتقرا/تكتب قاعدة الديمو بس عبر اتصال منفصل، ومفيش أي خلط بإحصائيات الإنتاج. */
admin_only();
require_once ROOT_DIR . '/app/demo/industries.php';

$cfg = app_config(); $dc = $cfg['demo'] ?? null; $pdo = null; $err = '';
if (!is_array($dc) || empty($dc['db_name'])) $err = t('البيئة التجريبية غير مُعدّة: أضف قسم demo في config.php (راجع docs/demo/DEPLOYMENT.md).');
elseif (($dc['db_name'] ?? '') === ($cfg['db_name'] ?? '') || ($dc['db_user'] ?? '') === ($cfg['db_user'] ?? '')) $err = t('إعداد غير آمن: قاعدة الديمو أو مستخدمها مطابقان للإنتاج.');
else {
    try { $pdo = new PDO('mysql:host=' . $dc['db_host'] . ';port=' . (int)($dc['db_port'] ?? 3306) . ';dbname=' . $dc['db_name'] . ';charset=utf8mb4', $dc['db_user'], $dc['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 3]); }
    catch (Throwable $e) { $err = t('تعذّر الاتصال بقاعدة البيئة التجريبية. التفاصيل في سجل أخطاء الخادم.'); error_log('admin_demo: ' . $e->getMessage()); }
}
$ds = function (string $k, string $def = '') use ($pdo) { if (!$pdo) return $def; try { $s = $pdo->prepare('SELECT value FROM settings WHERE name = ?'); $s->execute([$k]); $v = $s->fetchColumn(); return $v === false ? $def : (string)$v; } catch (Throwable $e) { return $def; } };
$dsSave = function (string $k, string $v) use ($pdo) { $pdo->prepare('REPLACE INTO settings (name, value) VALUES (?, ?)')->execute([$k, $v]); };
$hasTables = false; if ($pdo) { try { $pdo->query('SELECT 1 FROM demo_sessions LIMIT 1'); $hasTables = true; } catch (Throwable $e) {} }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = in_str($_POST, 'a', 20);
    try {
        if (!$pdo) flash('error', $err);
        elseif ($a === 'save') {
            $all = array_keys(demo_industries()); $pick = array_values(array_intersect($all, array_filter((array)($_POST['ind'] ?? []), 'is_string')));
            $num = function (string $k, int $min, int $max) { $v = in_str($_POST, $k, 6); return ctype_digit($v) && (int)$v >= $min && (int)$v <= $max ? (string)(int)$v : null; };
            $ttl = $num('ttl', 1, 168); $mx = $num('max', 1, 5000); $pool = $num('pool', 0, 20);
            if (!$pick && !empty($_POST['on'])) flash('error', t('اختر قطاعًا واحدًا على الأقل، أو أوقف البيئة التجريبية.'));
            elseif ($ttl === null || $mx === null || $pool === null) flash('error', t('راجع الأرقام: المدة من 1 إلى 168 ساعة، والتجارب من 1 إلى 5000، والجاهزة من 0 إلى 20.'));
            else {
                $pdo->beginTransaction();
                foreach (['demo_off' => empty($_POST['on']) ? '1' : '0', 'demo_disabled_industries' => implode(',', array_diff($all, $pick)), 'demo_ttl_hours' => $ttl, 'demo_max_active' => $mx, 'demo_pool_size' => $pool] as $k => $v) $dsSave($k, $v);
                $pdo->commit(); log_activity('admin.demo_save', empty($_POST['on']) ? t('متوقفة') : t('تعمل'));
                flash('success', t('حُفظت إعدادات البيئة التجريبية.'));
            }
        } elseif (!$hasTables) flash('error', t('جداول البيئة التجريبية لم تُنشأ بعد. افتح أي تجربة مرة واحدة أولًا.'));
        elseif ($a === 'rebuild') {
            $pdo->beginTransaction(); $pdo->exec('DELETE FROM demo_templates'); $n = $pdo->exec("UPDATE demo_sessions SET status = 'dead' WHERE status = 'pool'"); $pdo->commit();
            log_activity('admin.demo_rebuild', (string)$n); flash('success', t('سيُعاد بناء القوالب والتجارب الجاهزة في التنظيف القادم أو عند أول زيارة.'));
        } elseif ($a === 'purge_all') {
            $n = $pdo->exec("UPDATE demo_sessions SET status = 'dead' WHERE status <> 'dead'"); log_activity('admin.demo_purge', (string)$n);
            flash('success', t('أُنهيت %s تجربة، وستُحذف بياناتها في التنظيف القادم.', (int)$n));
        } else flash('error', t('إجراء غير معروف.'));
    } catch (Throwable $e) { if ($pdo && $pdo->inTransaction()) $pdo->rollBack(); error_log('admin_demo: ' . $e->getMessage()); flash('error', t('تعذّر الحفظ، ولم يتغير شيء. حاول مرة أخرى.')); }
    redirect(url('admin_demo'));
}

$S = ['active' => 0, 'pool' => 0, 'expired' => 0, 'dead' => 0]; $byInd = []; $ev = []; $tpl = []; $size = 0; $avg = null;
if ($hasTables) try {
    foreach ($pdo->query("SELECT status, (expires_at IS NOT NULL AND expires_at < NOW()) ex, COUNT(*) n FROM demo_sessions WHERE parent_ws IS NULL GROUP BY 1, 2") as $r) { $k = $r['ex'] && $r['status'] === 'active' ? 'expired' : $r['status']; $S[$k] = ($S[$k] ?? 0) + (int)$r['n']; }
    foreach ($pdo->query("SELECT industry, status, COUNT(*) n FROM demo_sessions WHERE parent_ws IS NULL GROUP BY 1, 2") as $r) $byInd[$r['industry']][$r['status']] = (int)$r['n'];
    foreach ($pdo->query("SELECT industry, kind, name, SUM(n) n FROM demo_events WHERE day >= CURDATE() - INTERVAL 30 DAY GROUP BY 1, 2, 3") as $r) $ev[$r['kind']][$r['industry']][$r['name']] = (int)$r['n'];
    $tpl = $pdo->query('SELECT * FROM demo_templates')->fetchAll();
    $size = (float)$pdo->query('SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.TABLES WHERE table_schema = DATABASE()')->fetchColumn();
    $avg = $pdo->query("SELECT AVG(TIMESTAMPDIFF(SECOND, claimed_at, last_seen)) FROM demo_sessions WHERE claimed_at IS NOT NULL AND last_seen IS NOT NULL")->fetchColumn();
} catch (Throwable $e) { error_log('admin_demo stats: ' . $e->getMessage()); $err = t('تعذّرت قراءة إحصائيات البيئة التجريبية. التفاصيل في سجل أخطاء الخادم.'); }
$sum = function (string $kind, ?string $ind = null, ?string $name = null) use ($ev) { $t = 0; foreach ((array)($ev[$kind] ?? []) as $i => $names) { if ($ind !== null && $i !== $ind) continue; foreach ($names as $n => $v) if ($name === null || $n === $name) $t += $v; } return $t; };
$last = json_decode($ds('demo_cleanup_last'), true) ?: [];
$disabled = array_filter(explode(',', $ds('demo_disabled_industries')));

render(t('البيئة التجريبية'), 'admin_demo', function () use ($err, $hasTables, $S, $byInd, $sum, $ev, $tpl, $size, $last, $disabled, $ds, $avg) {
    $en = lang() === 'en'; $inds = demo_industries(); $vis = $sum('visit'); $ses = $sum('session'); $cta = $sum('cta'); ?>
  <header class="ui-head"><div><h1><?= e(t('البيئة التجريبية')) ?></h1><p><?= e(t('قاعدة بيانات منفصلة تمامًا. الأرقام مجمّعة ولا تحتوي على ما كتبه الزوار، ولا تدخل في إحصائيات المنصة.')) ?></p></div>
    <div><a class="btn-ghost" target="_blank" rel="noopener" href="/demo"><?= ui_icon('eye', 'w-4 h-4') ?> <?= e(t('فتح صفحة التجربة')) ?></a></div></header>
  <?php if ($err) { echo '<div class="ds-state ds-state--error card"><span class="ds-state-ico">' . ui_icon('alert', 'w-7 h-7') . '</span><span class="ds-state-title">' . e(t('البيئة التجريبية غير متاحة')) . '</span><span class="ds-state-text">' . e($err) . '</span></div>'; return; } ?>
  <?= ui_kpis([[$ds('demo_off') === '1' ? t('متوقفة') : t('تعمل'), t('الحالة للزوار'), null, $hasTables ? '' : t('لم تُنشأ جداولها بعد')], [$S['active'], t('تجارب نشطة')], [$S['pool'], t('تجارب جاهزة للبدء')], [$S['expired'] + $S['dead'], t('بانتظار الحذف')]]) ?>
  <?= ui_kpis([[$vis, t('زيارات صفحة الاختيار (30 يومًا)')], [$ses, t('تجارب بدأت (30 يومًا)'), null, $avg ? t('متوسط المدة: %s دقيقة', (string)round((float)$avg / 60, 1)) : ''], [$cta, t('طلبات تسجيل من التجربة'), null, $ses ? t('من كل 100 تجربة: %s', (string)round($cta / $ses * 100, 1)) : ''], [round($size / 1048576, 1) . ' MB', t('حجم القاعدة')]]) ?>
  <form method="post" class="card p-5 mb-5"><?= csrf_field() ?><input type="hidden" name="a" value="save">
    <h2 class="font-bold text-ink-900 mb-3"><?= e(t('الإعدادات')) ?></h2>
    <label class="flex items-center gap-2 mb-4"><input type="checkbox" name="on" value="1" <?= $ds('demo_off') === '1' ? '' : 'checked' ?>> <?= e(t('تشغيل البيئة التجريبية للزوار')) ?></label>
    <div class="overflow-x-auto mb-4" tabindex="0" role="region" aria-label="<?= e(t('القطاعات')) ?>"><table class="w-full text-sm"><thead class="text-xs text-ink-500"><tr><?php foreach ([t('القطاع'), t('نشطة'), t('جاهزة'), t('تجارب (30 يومًا)'), t('إعادة ضبط'), t('طلبات تسجيل'), t('آخر بناء للقالب'), t('معاينة')] as $h): ?><th scope="col" class="text-start p-2 font-medium"><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody>
    <?php $tb = array_column($tpl, null, 'industry'); foreach ($inds as $k => $I): ?>
      <tr class="border-t border-ink-100"><th scope="row" class="p-2 text-start font-normal"><label class="flex items-center gap-2"><input type="checkbox" name="ind[]" value="<?= e($k) ?>" <?= in_array($k, $disabled, true) ? '' : 'checked' ?>> <span><?= e($en ? $I['label'] : $I['label_ar']) ?><span class="block text-xs text-ink-500"><?= e($en ? $I['name'] : ($I['name_ar'] ?? $I['name'])) ?></span></span></label></th>
        <?php foreach ([$byInd[$k]['active'] ?? 0, $byInd[$k]['pool'] ?? 0, $sum('session', $k), $sum('reset', $k), $sum('cta', $k)] as $v): ?><td class="p-2 tabular-nums"><?= (int)$v ?></td><?php endforeach; ?>
        <td class="p-2 text-xs text-ink-500"><bdi><?= isset($tb[$k]) ? e(adm_day((string)$tb[$k]['anchor'])) : e(t('لم يُبنَ بعد')) ?></bdi></td>
        <td class="p-2"><a class="link" target="_blank" rel="noopener" href="/demo/<?= e($k) ?>" aria-label="<?= e(t('معاينة %s', $en ? $I['label'] : $I['label_ar'])) ?>"><?= e(t('معاينة')) ?></a></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <div class="grid sm:grid-cols-3 gap-3 mb-4"><?php foreach ([['ttl', t('مدة التجربة بالساعات'), 1, 168, $ds('demo_ttl_hours', '24')], ['max', t('أقصى عدد تجارب في الوقت نفسه'), 1, 5000, $ds('demo_max_active', '500')], ['pool', t('التجارب الجاهزة لكل قطاع'), 0, 20, $ds('demo_pool_size', '3')]] as [$n, $l, $a, $b, $v]): ?>
      <label class="block"><span class="label"><?= e($l) ?></span><input class="input" type="number" required name="<?= $n ?>" min="<?= $a ?>" max="<?= $b ?>" value="<?= e($v) ?>" dir="ltr"></label><?php endforeach; ?></div>
    <button class="btn-primary"><?= e(t('حفظ الإعدادات')) ?></button>
  </form>
  <section class="card p-5 mb-5"><h2 class="font-bold text-ink-900 mb-3"><?= e(t('الصفحات الأكثر استخدامًا (30 يومًا)')) ?></h2>
    <?php $m = []; foreach ((array)($ev['module'] ?? []) as $names) foreach ((array)$names as $p => $v) $m[$p] = ($m[$p] ?? 0) + (int)$v; arsort($m); $m = array_slice($m, 0, 12, true); $mx = $m ? max($m) : 0;
    $nm = []; foreach (nav_items() as $it) { $nm[$it['key']] = $it['label']; foreach ((array)($it['tabs'] ?? []) as $tk => $tl) $nm[$tk] = $tl; }
    if (!$m) echo ui_empty(t('لا يوجد استخدام بعد'), '', 'chart'); foreach ($m as $p => $v): ?><div class="mb-2"><div class="flex justify-between text-sm mb-1"><span><?= e($nm[$p] ?? $p) ?></span><span class="text-ink-500"><?= number_format($v) ?></span></div><?= an_hbar((float)$v, (float)$mx) ?></div><?php endforeach; ?>
    <p class="text-xs text-ink-500 mt-3"><?= e(t('عمليات محاكاة بلا اتصال خارجي: %s · اتصالات خارجية مُنعت: %s', $sum('sim'), $sum('net_blocked'))) ?></p></section>
  <section class="card p-5 flex flex-wrap items-center gap-3"><div class="text-sm text-ink-600 me-auto"><b class="block text-ink-900"><?= e(t('آخر تنظيف')) ?></b><?= e(!empty($last['at']) ? t('%s · حُذف: %s · جُهّز: %s', adm_time((string)$last['at']), (int)($last['purged'] ?? 0), (int)($last['pool_made'] ?? 0)) : t('لم يعمل بعد. أضف مهمة التنظيف إلى المهام المجدولة.')) ?></div>
    <form method="post" data-confirm="<?= e(t('إعادة بناء القوالب؟ ستُحذف التجارب الجاهزة ويُعاد تجهيزها، ولا تتأثر التجارب الجارية.')) ?>"><?= csrf_field() ?><input type="hidden" name="a" value="rebuild"><button class="btn-ghost"><?= e(t('إعادة بناء القوالب')) ?></button></form>
    <form method="post" data-confirm-danger data-confirm="<?= e(t('إنهاء كل التجارب الحالية؟ سيفقد الزوار الموجودون الآن تجاربهم.')) ?>"><?= csrf_field() ?><input type="hidden" name="a" value="purge_all"><button class="btn-danger"><?= e(t('إنهاء كل التجارب')) ?></button></form></section>
<?php }, ['hideTitle' => true]);
