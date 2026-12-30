<?php
/** حفظ ترتيب القائمة الجانبية لصاحب الجلسة وحده */
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
$uid = (int)(current_user()['id'] ?? 0); if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$uid) { http_response_code(405); exit('{"ok":false}'); }
if (!empty($_SESSION['impersonator'])) exit('{"ok":true}'); // الدعم داخل حساب العضو لا يغيّر قائمته
$j = json_decode(is_string($_POST['v'] ?? null) ? $_POST['v'] : '', true); if (!is_array($j)) { http_response_code(422); exit('{"ok":false}'); }
save_setting('nav_ui_u' . $uid, json_encode(np_merge(np_get($uid), $j, np_seen(nav_items())))); exit('{"ok":true}');
