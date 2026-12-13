<?php
/** إدارة البيئة التجريبية (لمدير النظام بس). بتقرا/تكتب قاعدة الديمو بس عبر اتصال منفصل، ومفيش أي خلط بإحصائيات الإنتاج. */
if (!is_admin()) redirect(url('dashboard'));
require_once ROOT_DIR . '/app/demo/industries.php';

$cfg = app_config(); $dc = $cfg['demo'] ?? null; $pdo = null; $err = '';
if (!is_array($dc) || empty($dc['db_name'])) $err = t('البيئة التجريبية غير مُعدّة: أضف قسم demo في config.php (راجع docs/demo/DEPLOYMENT.md).');
elseif (($dc['db_name'] ?? '') === ($cfg['db_name'] ?? '') || ($dc['db_user'] ?? '') === ($cfg['db_user'] ?? '')) $err = t('إعداد غير آمن: قاعدة الديمو أو مستخدمها مطابقان للإنتاج.');
else {
    try { $pdo = new PDO('mysql:host=' . $dc['db_host'] . ';port=' . (int)($dc['db_port'] ?? 3306) . ';dbname=' . $dc['db_name'] . ';charset=utf8mb4', $dc['db_user'], $dc['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_TIMEOUT => 3]); }
    catch (Throwable $e) { $err = t('تعذّر الاتصال بقاعدة الديمو.') . ' ' . mb_substr($e->getMessage(), 0, 120); }
}
$ds = function (string $k, string $def = '') use ($pdo) { if (!$pdo) return $def; try { $s = $pdo->prepare('SELECT value FROM settings WHERE name = ?'); $s->execute([$k]); $v = $s->fetchColumn(); return $v === false ? $def : (string)$v; } catch (Throwable $e) { return $def; } };
$dsSave = function (string $k, string $v) use ($pdo) { $pdo->prepare('REPLACE INTO settings (name, value) VALUES (?, ?)')->execute([$k, $v]); };
$hasTables = false; if ($pdo) { try { $pdo->query('SELECT 1 FROM demo_sessions LIMIT 1'); $hasTables = true; } catch (Throwable $e) {} }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo) {
    check_csrf();
    $a = (string)($_POST['a'] ?? '');
    if ($a === 'save') {
        $dsSave('demo_off', empty($_POST['on']) ? '1' : '0');
        $off = array_values(array_diff(array_keys(demo_industries()), (array)($_POST['ind'] ?? [])));
        $dsSave('demo_disabled_industries', implode(',', $off));
        $dsSave('demo_ttl_hours', (string)max(1, min(168, (int)$_POST['ttl'])));
        $dsSave('demo_max_active', (string)max(1, min(5000, (int)$_POST['max'])));
        $dsSave('demo_pool_size', (string)max(0, min(20, (int)$_POST['pool'])));
        flash('success', t('تم حفظ إعدادات البيئة التجريبية.'));
    }
    if ($a === 'rebuild' && $hasTables) { $pdo->exec('DELETE FROM demo_templates'); $pdo->exec("UPDATE demo_sessions SET status = 'dead' WHERE status = 'pool'"); flash('success', t('هيتم إعادة بناء القوالب والمجموعة الجاهزة في التنظيف الجاي (أو أول زيارة).')); }
    if ($a === 'purge_all' && $hasTables) { $pdo->exec("UPDATE demo_sessions SET status = 'dead'"); flash('success', t('كل التجارب اتعلّمت للحذف، وهتتمسح فعليًا في التنظيف الجاي.')); }
    redirect(url('admin_demo'));
}

$S = ['active' => 0, 'pool' => 0, 'expired' => 0, 'dead' => 0]; $byInd = []; $ev = []; $tpl = []; $size = 0; $events = [];
if ($hasTables) {
    foreach ($pdo->query("SELECT status, (expires_at IS NOT NULL AND expires_at < NOW()) ex, COUNT(*) n FROM demo_sessions WHERE parent_ws IS NULL GROUP BY 1, 2") as $r) { $k = $r['ex'] && $r['status'] === 'active' ? 'expired' : $r['status']; $S[$k] = ($S[$k] ?? 0) + (int)$r['n']; }
    foreach ($pdo->query("SELECT industry, status, COUNT(*) n FROM demo_sessions WHERE parent_ws IS NULL GROUP BY 1, 2") as $r) $byInd[$r['industry']][$r['status']] = (int)$r['n'];
    foreach ($pdo->query("SELECT industry, kind, name, SUM(n) n FROM demo_events WHERE day >= CURDATE() - INTERVAL 30 DAY GROUP BY 1, 2, 3") as $r) $ev[$r['kind']][$r['industry']][$r['name']] = (int)$r['n'];
    $tpl = $pdo->query('SELECT * FROM demo_templates')->fetchAll();
    $size = (float)$pdo->query('SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.TABLES WHERE table_schema = DATABASE()')->fetchColumn();
    $avg = $pdo->query("SELECT AVG(TIMESTAMPDIFF(SECOND, claimed_at, last_seen)) FROM demo_sessions WHERE claimed_at IS NOT NULL AND last_seen IS NOT NULL")->fetchColumn();
}
$sum = function (string $kind, ?string $ind = null, ?string $name = null) use ($ev) { $t = 0; foreach ((array)($ev[$kind] ?? []) as $i => $names) { if ($ind !== null && $i !== $ind) continue; foreach ($names as $n => $v) if ($name === null || $n === $name) $t += $v; } return $t; };
$last = json_decode($ds('demo_cleanup_last'), true) ?: [];
$disabled = array_filter(explode(',', $ds('demo_disabled_industries')));
$host = (string)($_SERVER['HTTP_HOST'] ?? '');

render(t('البيئة التجريبية'), 'admin', function () use ($err, $pdo, $hasTables, $S, $byInd, $sum, $tpl, $size, $last, $disabled, $ds, $host, $avg) { ?>
  <h1 class="text-2xl font-bold mb-1"><?= e(t('البيئة التجريبية (Demo)')) ?></h1>
  <p class="text-sm text-ink-500 mb-5"><?= e(t('قاعدة بيانات منفصلة تمامًا. الإحصائيات هنا مجمّعة ولا تحتوي أي محتوى كتبه الزوار، ولا تدخل في إحصائيات المنصة.')) ?></p>
  <?php if ($err): ?><div class="card p-4 text-red-700 mb-4"><?= e($err) ?></div><?php return; endif; ?>
  <div class="grid grid-cols-2 md:grid-cols-6 gap-3 mb-5">
    <?php foreach ([[t('حالة القاعدة'), $hasTables ? t('متصلة') : t('متصلة (بدون جداول بعد)')], [t('تجارب نشطة'), $S['active']], [t('منتهية بانتظار الحذف'), $S['expired'] + $S['dead']], [t('جاهزة في المجموعة'), $S['pool']], [t('حجم القاعدة'), round($size / 1048576, 1) . ' MB'], [t('متوسط مدة الجلسة'), $avg ? round($avg / 60) . ' ' . t('دقيقة') : '-']] as [$l, $v]): ?>
      <div class="card p-4"><div class="text-xs text-ink-500"><?= e($l) ?></div><div class="text-xl font-bold mt-1"><?= e((string)$v) ?></div></div>
    <?php endforeach; ?>
  </div>
  <div class="grid md:grid-cols-4 gap-3 mb-5">
    <?php $vis = $sum('visit'); $ses = $sum('session'); $cta = $sum('cta'); foreach ([[t('زيارات صفحة الاختيار (30 يوم)'), $vis], [t('تجارب بدأت'), $ses], [t('ضغطات «ابدأ باستخدام AIPush»'), $cta], [t('نسبة التحويل'), $ses ? round($cta / $ses * 100, 1) . '%' : '-']] as [$l, $v]): ?>
      <div class="card p-4"><div class="text-xs text-ink-500"><?= e($l) ?></div><div class="text-xl font-bold mt-1"><?= e((string)$v) ?></div></div>
    <?php endforeach; ?>
  </div>
  <form method="post" class="card p-5 mb-5"><?= csrf_field() ?><input type="hidden" name="a" value="save">
    <label class="flex items-center gap-2 font-semibold mb-4"><input type="checkbox" name="on" value="1" <?= $ds('demo_off') === '1' ? '' : 'checked' ?>> <?= e(t('تشغيل البيئة التجريبية للزوار')) ?></label>
    <div class="overflow-x-auto"><table class="w-full text-sm mb-4"><thead><tr class="text-ink-500 text-start"><th class="text-start p-2"><?= e(t('القطاع')) ?></th><th class="p-2"><?= e(t('نشطة')) ?></th><th class="p-2"><?= e(t('جاهزة')) ?></th><th class="p-2"><?= e(t('تجارب (30 يوم)')) ?></th><th class="p-2"><?= e(t('إعادة ضبط')) ?></th><th class="p-2"><?= e(t('نقرات التسجيل')) ?></th><th class="p-2"><?= e(t('آخر بناء للقالب')) ?></th><th class="p-2"><?= e(t('روابط')) ?></th></tr></thead><tbody>
    <?php $tb = []; foreach ($tpl as $t) $tb[$t['industry']] = $t; foreach (demo_industries() as $k => $I): ?>
      <tr class="border-t border-ink-100"><td class="p-2"><label class="flex items-center gap-2"><input type="checkbox" name="ind[]" value="<?= e($k) ?>" <?= in_array($k, $disabled, true) ? '' : 'checked' ?>> <?= e($I['label_ar']) ?> — <?= e($I['name']) ?></label></td>
        <td class="p-2 text-center"><?= (int)($byInd[$k]['active'] ?? 0) ?></td><td class="p-2 text-center"><?= (int)($byInd[$k]['pool'] ?? 0) ?></td><td class="p-2 text-center"><?= $sum('session', $k) ?></td><td class="p-2 text-center"><?= $sum('reset', $k) ?></td><td class="p-2 text-center"><?= $sum('cta', $k) ?></td>
        <td class="p-2 text-center text-xs"><?= isset($tb[$k]) ? e($tb[$k]['anchor'] . ' · ' . $tb[$k]['ms'] . 'ms') : '-' ?></td>
        <td class="p-2 text-center"><a class="text-brand-600" target="_blank" href="/demo/<?= e($k) ?>"><?= e(t('معاينة')) ?></a></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <div class="grid sm:grid-cols-3 gap-3 mb-4">
      <label class="text-sm"><?= e(t('مدة التجربة (ساعات)')) ?><input class="input mt-1 w-full" type="number" name="ttl" min="1" max="168" value="<?= e($ds('demo_ttl_hours', '24')) ?>"></label>
      <label class="text-sm"><?= e(t('أقصى عدد تجارب متزامنة')) ?><input class="input mt-1 w-full" type="number" name="max" min="1" max="5000" value="<?= e($ds('demo_max_active', '500')) ?>"></label>
      <label class="text-sm"><?= e(t('الشركات الجاهزة لكل قطاع')) ?><input class="input mt-1 w-full" type="number" name="pool" min="0" max="20" value="<?= e($ds('demo_pool_size', '3')) ?>"></label>
    </div>
    <button class="btn btn-primary"><?= e(t('حفظ')) ?></button>
  </form>
  <div class="card p-5 mb-5">
    <h2 class="font-semibold mb-2"><?= e(t('الصفحات الأكثر استخدامًا (30 يوم)')) ?></h2>
    <?php $mods = []; foreach (array_keys(demo_industries()) as $k) foreach (['module'] as $kind) ; $all = []; foreach (array_keys(demo_industries()) as $k) { /* collected below */ } ?>
    <p class="text-sm text-ink-600"><?php $m = []; foreach (array_keys(demo_industries()) as $k) foreach (['dashboard', 'posts', 'compose', 'ads', 'analytics', 'inbox', 'comments', 'prospects', 'crm', 'workflows', 'reports'] as $p) $m[$p] = ($m[$p] ?? 0) + $sum('module', $k, $p); arsort($m); echo e(implode(' · ', array_map(function ($p, $n) { return $p . ': ' . $n; }, array_keys($m), $m))); ?></p>
    <p class="text-xs text-ink-500 mt-3"><?= e(t('عمليات محاكاة (بدون أي اتصال خارجي):')) ?> <?= (int)$sum('sim') ?> · <?= e(t('اتصالات شبكة اتمنعت:')) ?> <?= (int)$sum('net_blocked') ?></p>
  </div>
  <div class="card p-5 flex flex-wrap items-center gap-3">
    <div class="text-sm text-ink-600 me-auto"><?= e(t('آخر تنظيف:')) ?> <?= e($last ? ($last['at'] . ' — ' . t('حُذف %s · جُهّز %s · %s ms', $last['purged'], $last['pool_made'], $last['ms'])) : t('لم يعمل بعد (أضف مهمة cron)')) ?></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="a" value="rebuild"><button class="btn btn-secondary"><?= e(t('إعادة بناء القوالب')) ?></button></form>
    <form method="post" onsubmit="return confirm('<?= e(t('إنهاء كل التجارب الحالية؟')) ?>')"><?= csrf_field() ?><input type="hidden" name="a" value="purge_all"><button class="btn btn-danger"><?= e(t('إنهاء كل التجارب')) ?></button></form>
  </div>
<?php });
