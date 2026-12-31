<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['impersonator'])) { require __DIR__ . '/impersonate_stop.php'; exit; } // أثناء الدخول كمستخدم: نرجع لحساب الأدمن بدل ما نخرّجه
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    log_activity('logout');
    if (!empty($_SESSION['sk']) && ($lu = current_user())) sess_end_token((int)$lu['id'], (string)$_SESSION['sk']);
    $_SESSION = [];
    $cp = session_get_cookie_params();
    session_destroy(); keep_cookie('');
    setcookie('zin', '', ['expires' => time() - 3600, 'path' => '/']);
    // نمسح كوكي الجلسة عشان مايظهرش «انتهت جلستك» بعد خروج مقصود
    setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $cp['path'], 'domain' => $cp['domain'], 'secure' => $cp['secure'], 'httponly' => $cp['httponly'], 'samesite' => $cp['samesite'] ?: 'Lax']);
}
redirect(url('login'));
