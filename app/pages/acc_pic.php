<?php
/** يحفظ صورة حساب مرتبط ويعرضها. الرابط موقّع من الخادم، فلا يُجلب عنوان يختاره الزائر */
$id = $_GET['id'] ?? ''; $u = $_GET['u'] ?? ''; $s = $_GET['s'] ?? '';
$ok = current_user() && is_string($id) && is_string($u) && is_string($s) && $id !== '' && preg_match(ACC_PIC_HOSTS, (string)parse_url($u, PHP_URL_HOST)) && hash_equals(acc_pic_sig($id, $u), $s);
session_write_close(); while (ob_get_level()) ob_end_clean();
$f = $ok ? acc_pic_save($id, $u) : ''; $b = $f !== '' ? (string)@file_get_contents($f) : ''; $t = $b !== '' ? co_logo_type($b) : '';
header('X-Content-Type-Options: nosniff');
if ($t === '') { http_response_code($ok ? 404 : 403); header('Cache-Control: no-store'); exit; }
header('Content-Type: ' . $t); header('Content-Length: ' . strlen($b)); header('Cache-Control: private, max-age=3600'); echo $b; exit;
