<?php
/** تغيير اللغة أو وضع الألوان، والرجوع لنفس الصفحة */
if (in_array($_GET['lang'] ?? '', ['ar', 'en'], true)) {
    set_pref('lang', $_GET['lang'] === 'ar' ? 'ar' : 'en');
}
if (in_array($_GET['theme'] ?? '', ['dark', 'light'], true)) {
    set_pref('theme', $_GET['theme'] === 'dark' ? 'dark' : 'light');
}
$back = (string)($_SERVER['HTTP_REFERER'] ?? '');
$host = (string)parse_url($back, PHP_URL_HOST);
redirect($back !== '' && $host === (string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')) ? $back : url(in_array($_GET['to'] ?? '', ['grow', 'analyze', 'login', 'register', 'forgot'], true) ? $_GET['to'] : (current_user() ? 'dashboard' : 'home')));
