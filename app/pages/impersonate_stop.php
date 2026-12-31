<?php
/** الرجوع لحساب مدير النظام بعد "ادخل كـ" */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['impersonator'])) {
    $back = (int)$_SESSION['impersonator'];
    $as = current_user();
    if (!$as || empty($_SESSION['impersonator'])) { redirect(url('login')); } // الأدمن نفسه اتوقف أو اتشال: مايرجعش
    $isk = (string)($_SESSION['imp_sk'] ?? '');
    unset($_SESSION['grow']); session_login($back); // جلسة جديدة: لا تبقى بصمات أو شركات من حساب المستخدم
    if ($isk !== '') $_SESSION['sk'] = $isk;
    db()->prepare("INSERT INTO activity_log (user_id, action, details) VALUES (?, 'admin.impersonate_stop', ?)")
        ->execute([$back, (string)($as['email'] ?? '')]);
    redirect(url('admin_users'));
}
redirect(url('dashboard'));
