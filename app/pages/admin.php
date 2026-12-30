<?php
/** إدارة المنصة: نظرة عامة (لمدير النظام) */
$pdo = db();

admin_only();

$live = "COALESCE(status, 'active') <> 'deleted'";
$row = function (string $sql) use ($pdo): array { return array_map('intval', (array)$pdo->query($sql)->fetch()); };
$stats = $row("SELECT COUNT(*) users, COALESCE(SUM(COALESCE(status, 'active') <> 'active'), 0) users_suspended, COALESCE(SUM(last_login_at > NOW() - INTERVAL 7 DAY), 0) active7, COALESCE(SUM(created_at > NOW() - INTERVAL 30 DAY), 0) new30 FROM users")
    + $row("SELECT COUNT(*) workspaces, COALESCE(SUM(status = 'suspended'), 0) ws_suspended, COALESCE(SUM(approval_status = 'pending_review'), 0) ws_pending FROM workspaces WHERE $live")
    + $row("SELECT COUNT(DISTINCT w.id) ws_connected, COUNT(c.id) connections FROM workspaces w JOIN connectors c ON c.workspace_id = w.id WHERE COALESCE(w.status, 'active') <> 'deleted'")
    + $row("SELECT COUNT(*) actions24 FROM activity_log WHERE created_at > NOW() - INTERVAL 1 DAY AND action <> 'system.auto_update'")
    + $row("SELECT (SELECT COUNT(*) FROM workspace_users wu JOIN workspaces w ON w.id = wu.workspace_id AND COALESCE(w.status, 'active') = 'active' WHERE wu.status = 'pending' AND wu.created_at > NOW() - INTERVAL 30 DAY)
        + (SELECT COUNT(*) FROM workspace_invites i JOIN workspaces w ON w.id = i.workspace_id AND COALESCE(w.status, 'active') = 'active' WHERE i.expires_at > NOW()) invites");

// نشاط آخر 30 يوم: عمليات في اليوم + تسجيلات دخول
$tz = new DateTimeZone(site_timezone()); $days = [];
$off = null; foreach ($tz->getTransitions(time() - 32 * 86400, time()) as $x) { $m = (int)($x['offset'] / 60); $off = $off === null ? (string)$m : "IF(created_at < '" . gmdate('Y-m-d H:i:s', $x['ts']) . "', $off, $m)"; } $off = $off ?? '0'; // كل يوم بفرق توقيته، ولو تغيّر التوقيت الصيفي خلال المدة
for ($i = 29; $i >= 0; $i--) $days[(new DateTime("-$i day", $tz))->format('Y-m-d')] = ['actions' => 0, 'logins' => 0];
$st = $pdo->query("SELECT DATE(created_at + INTERVAL $off MINUTE) d, COUNT(*) c, SUM(action = 'login') l FROM activity_log WHERE created_at > NOW() - INTERVAL 31 DAY AND action <> 'system.auto_update' GROUP BY d");
foreach ($st as $r) if (isset($days[$r['d']])) $days[$r['d']] = ['actions' => (int)$r['c'], 'logins' => (int)$r['l']];

// أكتر الشركات نشاطاً
$topWs = $pdo->query("SELECT w.id, w.name, COUNT(a.id) c FROM workspaces w JOIN activity_log a ON a.workspace_id = w.id AND a.created_at > NOW() - INTERVAL 30 DAY WHERE COALESCE(w.status, 'active') <> 'deleted' GROUP BY w.id, w.name ORDER BY c DESC, w.name LIMIT 6")->fetchAll();
$recent = $pdo->query("SELECT a.*, u.name uname, w.name wname FROM activity_log a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN workspaces w ON w.id = a.workspace_id ORDER BY a.id DESC LIMIT 40")->fetchAll();
// العملية نفسها من الشخص نفسه متتالية: سطر واحد وعددها، بدل قائمة من «تسجيل دخول»
$grp = []; foreach ($recent as $a) { $k = implode('|', [$a['action'], (string)$a['user_id'], (string)$a['workspace_id'], (string)$a['details']]); $l = count($grp) - 1; if ($l >= 0 && $grp[$l]['_k'] === $k) $grp[$l]['_n']++; elseif ($l >= 11) break; else $grp[] = $a + ['_k' => $k, '_n' => 1]; }
$recent = $grp;

// صحة السيرفر
$dbSize = 0;
try {
    $dbSize = (int)$pdo->query("SELECT SUM(data_length + index_length) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn();
} catch (Throwable $t) {
}
$mysql = (string)$pdo->query("SELECT VERSION()")->fetchColumn();
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$bytes = function (string $v): int { $m = ['g' => 1073741824, 'm' => 1048576, 'k' => 1024]; return (int)((float)$v * ($m[strtolower(substr(trim($v), -1))] ?? 1)); };
$upMax = min($bytes((string)ini_get('upload_max_filesize')), $bytes((string)ini_get('post_max_size')) ?: PHP_INT_MAX);
$health = [
    [t('إصدار البرنامج'), APP_VERSION, true],
    [t('قاعدة البيانات محدثة'), setting('app_version') === APP_VERSION ? t('نعم') : t('لا، شغّل التحديث'), setting('app_version') === APP_VERSION],
    ['PHP', PHP_VERSION, version_compare(PHP_VERSION, '8.0', '>=')],
    ['MySQL / MariaDB', $mysql, true],
    [t('حجم قاعدة البيانات'), number_format($dbSize / 1048576, 1) . ' MB', true],
    [t('أقصى حجم رفع ملفات'), round($upMax / 1048576) . ' MB', $upMax >= 20 * 1048576],
    [t('اتصال آمن (HTTPS)'), $https ? t('يعمل') : t('لا يعمل'), $https],
    [t('مفتاح التشفير'), !empty(app_config()['app_key']) ? t('موجود') : t('ناقص'), !empty(app_config()['app_key'])],
    [t('ملف config.php محمي من الكتابة'), is_writable(CONFIG_FILE) ? t('قابل للكتابة') : t('محمي'), !is_writable(CONFIG_FILE)],
];
// تشغيل الـ Cron: من غيره التقارير المجدولة والتنبيهات والحملات مش بتشتغل لوحدها
$cl = (string)setting('cron_last_run', ''); $cAge = $cl !== '' ? time() - strtotime($cl . ' UTC') : null;
$health[] = [t('المهام المجدولة (Cron)'), $cAge === null ? t('لم تعمل بعد') : ($cAge < 7200 ? t('تعمل، آخرها قبل %s دقيقة', max(1, (int)round($cAge / 60))) : t('متوقفة منذ %s ساعة', (int)round($cAge / 3600))), $cAge !== null && $cAge < 7200];
$smc = smtp_platform_config(); // بريد المنصة، لا بريد الشركة المفتوحة
$health[] = [t('إرسال الإيميل (SMTP)'), $smc ? (string)$smc['host'] : t('من الاستضافة مباشرة، وقد يصل إلى الرسائل غير المرغوبة'), (bool)$smc];
if ($ml = mail_last_status()) $health[] = [t('آخر رسالة من بريد المنصة'), $ml[1], $ml[0]];
$adn = (int)db()->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND COALESCE(status, 'active') = 'active'")->fetchColumn();
if ($adn < 2) $health[] = [t('مدير واحد للمنصة'), t('إن فُقد حسابه تعذّر الدخول إلى الإدارة. عيّن مديرًا ثانيًا تثق به.'), false];
$up = dirname(__DIR__, 2) . '/uploads';
$health[] = [t('مجلد الرفع قابل للكتابة'), is_writable($up) ? t('نعم') : t('لا'), is_writable($up)];
$free = @disk_free_space(dirname(__DIR__, 2));
if ($free !== false) $health[] = [t('المساحة المتاحة على الخادم'), number_format($free / 1073741824, 1) . ' GB', $free > 1073741824];
$health[] = ['cURL', function_exists('curl_init') ? t('موجود') : t('ناقص'), function_exists('curl_init')];

$cst = po_cron_state(); $costs = po_ai_costs(); po_spikes_refresh(); po_seen(); $idle = (int)$pdo->query('SELECT COUNT(*) FROM workspaces w WHERE ' . ws_access_where('w') . ' AND ' . po_idle_where())->fetchColumn();
$wsn = $pdo->query('SELECT id, name FROM workspaces')->fetchAll(PDO::FETCH_KEY_PAIR);
render(t('نظرة عامة'), 'admin', function () use ($stats, $days, $topWs, $recent, $health, $cst, $costs, $idle, $wsn) {
    $max = max(1, max(array_column($days, 'actions'))); $bad = count(array_filter($health, function ($h) { return !$h[2]; }));
    ?>
    <header class="ui-head"><div><h1><?= e(t('إدارة المنصة')) ?></h1><p><?= e(t('حالة المنصة والشركات والمستخدمين في مكان واحد.')) ?></p></div>
      <div><a class="btn-ghost" href="<?= e(url('system')) ?>"><?= ui_icon('gear', 'w-4 h-4') ?> <?= e(t('إعدادات المنصة')) ?></a></div></header>
    <?php if ($xlN = xl_pending_n()): ?>
      <a href="<?= e(url('admin_links')) ?>" class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 mb-6">
        <span class="text-amber-800"><?= ui_icon('link', 'w-6 h-6') ?></span>
        <span class="min-w-0 flex-1"><b class="block text-amber-900"><?= e(t('شركات تطلب دخول مستخدميها من نظام آخر: %s', $xlN)) ?></b><span class="text-xs text-amber-800"><?= e(t('لا يعمل أي طلب قبل موافقتك.')) ?></span></span>
        <span class="btn-ghost"><?= e(t('مراجعة الطلبات')) ?></span></a>
    <?php endif; ?>
    <?php if ($stats['ws_pending']): ?>
      <a href="<?= e(url('admin_workspaces', ['tab' => 'requests'])) ?>" class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 mb-6">
        <span class="text-amber-800"><?= ui_icon('clock', 'w-6 h-6') ?></span>
        <span class="min-w-0 flex-1"><b class="block text-amber-900"><?= e(t('طلبات شركات بانتظار المراجعة: %s', $stats['ws_pending'])) ?></b><span class="text-xs text-amber-800"><?= e(t('راجع الطلبات واعتمدها أو ارفضها من إدارة الشركات.')) ?></span></span>
        <span class="btn-ghost"><?= e(t('مراجعة الطلبات')) ?></span></a>
    <?php endif; ?>
    <?php $fixU = [t('إرسال الإيميل (SMTP)') => [url('admin_integrations') . '#smtp', t('ربط البريد')], t('آخر رسالة من بريد المنصة') => [url('admin_integrations') . '#smtp', t('إرسال رسالة تجربة')], t('مدير واحد للمنصة') => [url('admin_users'), t('المستخدمون')]]; if ($bad): ?>
    <section class="card p-4 mb-6 border border-amber-200" aria-label="<?= e(t('عناصر تحتاج إلى مراجعة: %s', $bad)) ?>"><b class="block text-ink-900 mb-1"><?= e(t('عناصر تحتاج إلى مراجعة: %s', $bad)) ?></b>
      <?php foreach ($health as [$l, $v, $ok]) if (!$ok): ?><div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 text-sm border-t border-ink-100 first-of-type:border-0"><span class="text-amber-700"><?= ui_icon('alert', 'w-4 h-4') ?></span><span class="flex-1" style="min-width:220px"><b class="font-medium text-ink-900"><?= e($l) ?></b> <span class="text-ink-600"><bdi><?= e($v) ?></bdi></span></span><?php if (isset($fixU[$l])): ?><a class="btn-ghost !py-1.5 text-xs" href="<?= e($fixU[$l][0]) ?>"><?= e($fixU[$l][1]) ?></a><?php endif; ?></div><?php endif; ?>
    </section><?php endif; ?>
    <?= ui_kpis([
        [number_format($stats['users']), t('المستخدمون'), url('admin_users'), t('نشط خلال 7 أيام: %s · موقوف: %s', $stats['active7'], $stats['users_suspended'])],
        [number_format($stats['workspaces']), t('الشركات'), url('admin_workspaces', ['tab' => 'all']), t('بلا تكاملات: %s · موقوفة: %s', $stats['workspaces'] - $stats['ws_connected'], $stats['ws_suspended'])],
        [number_format($stats['connections']), t('التكاملات المربوطة'), null, t('مفاتيحها محفوظة مشفّرة')],
        [number_format($stats['actions24']), t('العمليات خلال 24 ساعة'), url('admin_activity', ['h' => 24]), t('مستخدمون جدد خلال 30 يومًا: %s · دعوات سارية: %s', $stats['new30'], $stats['invites'])],
    ]) ?>
    <?php if ($idle): ?><a class="flex items-center gap-3 card p-4 mb-6" href="<?= e(url('admin_workspaces', ['tab' => 'idle'])) ?>"><span class="text-amber-700"><?= ui_icon('clock', 'w-5 h-5') ?></span><span class="flex-1 min-w-0 text-sm"><b class="text-ink-900"><?= e(t('شركات لم يستخدمها فريقها منذ %s يومًا: %s', PO_IDLE_DAYS, $idle)) ?></b></span><span class="btn-ghost"><?= e(t('عرض')) ?></span></a><?php endif; ?>
    <div class="grid lg:grid-cols-3 gap-4 mb-6">
      <section class="card p-5 lg:col-span-2" aria-labelledby="ad-ch">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4"><h2 id="ad-ch" class="font-bold text-ink-900"><?= e(t('النشاط خلال 30 يومًا')) ?></h2>
          <span class="text-xs text-ink-500 flex items-center gap-3"><span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm bg-brand-500"></span><?= e(t('كل العمليات')) ?></span><span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-sm adx-login"></span><?= e(t('منها تسجيلات الدخول')) ?></span></span></div>
        <div class="flex items-end gap-1 h-40" dir="ltr" role="img" aria-label="<?= e(t('إجمالي العمليات خلال 30 يومًا: %s، وأعلى يوم: %s', array_sum(array_column($days, 'actions')), max(array_column($days, 'actions')))) ?>">
          <?php foreach ($days as $d => $v): $h = (int)round($v['actions'] / $max * 100); $hl = (int)round($v['logins'] / $max * 100); ?>
            <div class="flex-1 h-full flex flex-col justify-end relative" title="<?= e(t('%s: %s عملية، منها %s دخول', adm_day($d), $v['actions'], $v['logins'])) ?>"><div class="w-full rounded-t bg-brand-500" style="height:<?= max($h, $v['actions'] ? 2 : 0) ?>%"></div><div class="absolute bottom-0 inset-x-0 rounded-t adx-login" style="height:<?= max($hl, $v['logins'] ? 2 : 0) ?>%"></div></div>
          <?php endforeach; ?></div>
        <div class="flex justify-between text-xs text-ink-500 mt-2" dir="ltr"><span><?= e(adm_day((string)array_key_first($days))) ?></span><span><?= e(adm_day((string)array_key_last($days))) ?></span></div>
        <details class="mt-3 text-xs"><summary class="cursor-pointer text-ink-600 adx-sum"><?= e(t('عرض الأرقام في جدول')) ?></summary><table class="w-full mt-2" data-no-search><thead><tr><th scope="col" class="text-start p-1"><?= e(t('اليوم')) ?></th><th scope="col" class="text-start p-1"><?= e(t('العمليات')) ?></th><th scope="col" class="text-start p-1"><?= e(t('تسجيلات الدخول')) ?></th></tr></thead><tbody><?php foreach (array_reverse($days, true) as $d => $v): ?><tr class="border-t border-ink-100"><td class="p-1"><bdi><?= e(adm_day($d)) ?></bdi></td><td class="p-1"><?= $v['actions'] ?></td><td class="p-1"><?= $v['logins'] ?></td></tr><?php endforeach; ?></tbody></table></details>
      </section>
      <section class="card p-5"><h2 class="font-bold text-ink-900 mb-4"><?= e(t('أنشط الشركات (30 يومًا)')) ?></h2>
        <?php $tmax = max(1, (int)($topWs[0]['c'] ?? 1)); foreach ($topWs as $w): ?>
          <a class="block mb-3 group" href="<?= e(url('admin_activity', ['w' => '#' . (int)$w['id']])) ?>"><span class="flex justify-between gap-2 text-sm mb-1"><span class="truncate group-hover:underline"><?= e($w['name']) ?></span><span class="text-ink-500"><?= number_format((int)$w['c']) ?></span></span><?= an_hbar((float)$w['c'], (float)$tmax) ?></a>
        <?php endforeach; if (!$topWs) echo ui_empty(t('لا يوجد نشاط بعد'), '', 'chart'); ?></section>
    </div>
    <?php include __DIR__ . '/../views/admin_ops.php'; ?>
    <div class="grid lg:grid-cols-3 gap-4">
      <section class="card lg:col-span-2"><div class="px-5 py-4 flex items-center justify-between"><h2 class="font-bold text-ink-900"><?= e(t('آخر النشاط')) ?></h2><a class="link text-sm adx-sum" href="<?= e(url('admin_activity')) ?>"><?= e(t('عرض الكل')) ?></a></div>
        <?php foreach ($recent as $a): $al = act_label((string)$a['action']); $dt = act_detail((string)$a['action'], (string)$a['details'], (int)$a['workspace_id'] ?: null); ?>
          <div class="px-5 py-3 border-t border-ink-100 flex items-center gap-3 text-sm"><span class="text-ink-500 shrink-0"><?= ui_icon($al['ic'], 'w-4 h-4') ?></span>
            <span class="flex-1 min-w-0"><b class="font-medium text-ink-900"><?= e($al['t']) ?></b><?php if ($a['_n'] > 1): ?> <span class="badge" title="<?= e(t('مرات متتالية: %s', $a['_n'])) ?>">×<?= (int)$a['_n'] ?></span><?php endif; ?><span class="block text-xs text-ink-500 truncate"><?= e(implode(' · ', array_filter([$a['uname'] ?? ($a['user_id'] ? t('حساب محذوف') : t('المنصة')), $a['wname'], $dt]))) ?></span></span>
            <span class="text-xs text-ink-500 whitespace-nowrap" title="<?= e(adm_time((string)$a['created_at'])) ?>"><?= e(act_ago((string)$a['created_at'])) ?></span></div>
        <?php endforeach; if (!$recent) echo ui_empty(t('لا يوجد نشاط بعد'), '', 'list'); ?></section>
      <section class="card p-5"><h2 class="font-bold text-ink-900 mb-1"><?= e(t('حالة الخادم')) ?></h2><p class="text-xs text-ink-500 mb-3"><?= e($bad ? t('عناصر تحتاج إلى مراجعة: %s', $bad) : t('كل شيء يعمل كما يجب.')) ?></p>
        <dl><?php foreach ($health as [$l, $v, $ok]): ?><div class="flex items-center gap-2 py-1.5 text-sm"><dt class="flex-1 text-ink-600 flex items-center gap-2"><span class="<?= $ok ? 'text-brand-600' : 'text-amber-700' ?>"><?= ui_icon($ok ? 'check' : 'alert', 'w-4 h-4') ?><span class="sr-only"><?= e($ok ? t('سليم') : t('يحتاج مراجعة')) ?></span></span><?= e($l) ?></dt><dd class="text-ink-900 font-medium text-end" style="max-width:60%;overflow-wrap:anywhere"><bdi><?= e($v) ?></bdi></dd></div><?php endforeach; ?></dl>
        <a href="setup.php" class="btn-ghost w-full mt-4"><?= e(t('صفحة تحديث المنصة')) ?></a></section>
    </div>
    <?php
}, ['hideTitle' => true]);
