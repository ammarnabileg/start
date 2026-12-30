<?php
/** أرقام غير المقروء للقائمة الجانبية. قراءة فقط، ولا يعيد نص أي رسالة */
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
$uid = (int)(current_user()['id'] ?? 0); $wid = (int)ws('id'); if (!$uid || !empty($_SESSION['impersonator'])) exit('{"mail":null,"teams":null}');
$now = ($_GET['now'] ?? '') === '1'; exit(json_encode(sess_free(function () use ($uid, $wid, $now) { return ['mail' => nu_mail($uid, $wid, $now), 'teams' => nu_teams($uid, $now)] + tm_watch_check($uid); })));
