<?php
/** طلبات نافذة OneDrive في البريد، وصفحة الرجوع بعد الموافقة */
$uid = (int)(current_user()['id'] ?? 0); $aj = is_string($_GET['ajax'] ?? null) ? $_GET['ajax'] : ''; $post = $_SERVER['REQUEST_METHOD'] === 'POST';
$out = function (array $a, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); };
header('Cache-Control: no-store, private'); $s = function (string $k): string { return is_string($_GET[$k] ?? null) ? $_GET[$k] : ''; };
if (!empty($_SESSION['impersonator'])) { $m = t('ملفات OneDrive لا تُفتح أثناء الدخول بحساب شخص آخر.'); if ($post || $aj !== '') $out(['error' => $m], 403); flash('error', $m); redirect(url('dashboard')); }
if ($post) {
    $act = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if ($act === 'on') { try { $u = od_on($uid, ($_POST['ro'] ?? '') !== '1'); } catch (Throwable $e) { $out(['error' => uc_ms_say($e)]); } $out(['ok' => true, 'url' => $u]); }
    if ($act === 'off') { od_forget($uid); log_activity('account.drive_off', 'Microsoft OneDrive'); $out(['ok' => true]); }
    if ($act === 'add') {
        if (!can('posts.create')) $out(['error' => t('لا تملك صلاحية إضافة ملفات إلى المكتبة.')], 403); $wid = (int)ws('id'); $id = is_string($_POST['id'] ?? null) ? $_POST['id'] : ''; session_write_close(); @set_time_limit(120);
        try { $out(['ok' => true, 'id' => od_add($uid, $wid, $id)]); } catch (RuntimeException $e) { $out(['error' => uc_ms_say($e), 'off' => $e->getCode() === 401]); } catch (Throwable $e) { error_log('ms_drive add: ' . get_class($e)); $out(['error' => t('تعذّر حفظ الملف. حاول مرة أخرى.')]); }
    }
    $wid = (int)ws('id'); if ($act === 'lib' && !can('posts.view')) $out(['error' => t('لا تملك صلاحية عرض المكتبة.')], 403); session_write_close(); @set_time_limit($act === 'lib' ? 600 : 150);
    try { $out(['ok' => true] + od_act($uid, $wid, $act, $_POST)); } catch (RuntimeException $e) { $out(['error' => uc_ms_say($e), 'off' => $e->getCode() === 401, 'ro' => $e->getCode() === 402, 'dup' => $e->getCode() === 409, 'again' => $e->getCode() === 503]); } catch (Throwable $e) { error_log('ms_drive act: ' . get_class($e)); $out(['error' => t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.')]); }
}
if ($aj !== '') {
    session_write_close(); @set_time_limit(100);
    try {
        if ($aj === 'list') $out(['ok' => true, 'em' => (string)(od_get($uid)['email'] ?? ''), 'rw' => od_rw(od_get($uid))] + od_list($uid, $s('id'), $s('q'), $s('skip'), $s('th') === '1'));
        if ($aj === 'dl') { header('Referrer-Policy: no-referrer'); header('Location: ' . od_link($uid, $s('id')), true, 302); exit; }
        if ($aj === 'file') { od_send($uid, $s('id')); exit; }
    } catch (RuntimeException $e) { $out(['error' => uc_ms_say($e), 'off' => $e->getCode() === 401], $aj === 'file' || $aj === 'dl' ? 422 : 200); }
    catch (Throwable $e) { error_log('ms_drive: ' . get_class($e)); $out(['error' => t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.')], $aj === 'file' ? 422 : 200); }
    $out(['error' => t('طلب غير صحيح.')], 400);
}
if (!isset($_GET['done'])) redirect(url('mail'));
$on = (bool)od_get($uid); $why = ''; if (!$on) foreach ((array)($_SESSION['flash'] ?? []) as $f) if (($f['type'] ?? '') === 'error') $why = (string)($f['msg'] ?? ''); // السبب يظهر هنا وفي النافذة التي بدأ منها الربط
render('OneDrive', 'mail', function () use ($on, $why) { ?>
  <div class="card"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('folder', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e($on ? t('OneDrive مربوط') : t('لم يكتمل ربط OneDrive')) ?></div><?php if ($why !== ''): ?><div class="ds-state-text"><?= e($why) ?></div><?php endif; ?><div class="ds-state-text"><?= e(t('أغلق هذه الصفحة وارجع إلى الصفحة السابقة.')) ?></div></div></div>
  <script>try { new BroadcastChannel('ms_drive').postMessage(<?= $on ? 1 : json_encode($why, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>); } catch (e) {}<?php if ($on): ?> setTimeout(function () { window.close(); }, 700);<?php endif; ?></script>
<?php });
