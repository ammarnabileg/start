<?php
/* استقبال الويبهوك من تطبيق SMS Gateway على الموبايل (رسالة جاية + حالة الرسايل اللي اتبعتت).
   الحماية: توكن سري في الرابط لكل شركة + توقيع HMAC لو مفتاح التوقيع متسجل. */
header('Content-Type: application/json; charset=utf-8');
$deny = function (int $code, string $msg) { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $deny(405, 'POST only');
$wid = (int)($_GET['w'] ?? 0);
if (ws_closed($wid)) { http_response_code(200); exit('closed'); } // الشركة اتحذفت: مانشتغلش (والخدمة ماتعيدش المحاولة)
$tok = (string)($_GET['t'] ?? '');
$c = $wid ? (connections('sms_gate', $wid)[0] ?? null) : null;
if (!$c || $tok === '' || !hash_equals((string)($c['settings']['hook_token'] ?? ''), $tok)) $deny(403, 'bad token');

$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 512 * 1024) $deny(413, 'too large');
$key = (string)($c['credentials']['signing'] ?? '');
if ($key !== '') {
    $sig = (string)($_SERVER['HTTP_X_SIGNATURE'] ?? '');
    $ts = (string)($_SERVER['HTTP_X_TIMESTAMP'] ?? '');
    if ($sig === '' || !ctype_digit($ts) || abs(time() - (int)$ts) > 300 || !hash_equals(hash_hmac('sha256', $raw . $ts, $key), strtolower($sig))) $deny(401, 'bad signature');
}
$j = json_decode($raw, true);
if (!is_array($j)) $deny(400, 'bad json');
$ev = (string)($j['event'] ?? '');
$p = (array)($j['payload'] ?? []);
$mid = mb_substr((string)($p['messageId'] ?? $p['id'] ?? ''), 0, 64);

if ($ev === 'sms:received') {
    $from = $p['sender'] ?? $p['phoneNumber'] ?? ''; $from = is_scalar($from) ? (string)$from : '';
    $text = $p['message'] ?? $p['text'] ?? ''; $text = is_scalar($text) ? (string)$text : '';
    if ($mid === '' && $from !== '' && !empty($p['receivedAt']) && is_scalar($p['receivedAt'])) $mid = 'h' . substr(sha1($from . '|' . $text . '|' . $p['receivedAt']), 0, 40); // بلا معرّف: بصمة تمنع حفظ إعادة التسليم مرتين
    if ($from !== '' && $text !== '') {
        // التطبيق يعيد المحاولة لو تأخر الرد: القفل يمنع حفظ الرسالة نفسها مرتين من طلبين متزامنين
        $lk = 'smsg_' . substr(sha1($wid . '|' . $mid), 0, 40);
        if ($mid !== '') { try { $q = db()->prepare('SELECT GET_LOCK(?, 5)'); $q->execute([$lk]); $q->fetchColumn(); } catch (Throwable $e) {} }
        $dup = false;
        if ($mid !== '') { $st = db()->prepare('SELECT 1 FROM sms_gate_messages WHERE workspace_id = ? AND ext_id = ? AND direction = \'in\' LIMIT 1'); $st->execute([$wid, $mid]); $dup = (bool)$st->fetchColumn(); }
        if (!$dup) {
            $at = !empty($p['receivedAt']) && strtotime((string)$p['receivedAt']) && strtotime((string)$p['receivedAt']) <= time() + 300 ? date('Y-m-d H:i:s', strtotime((string)$p['receivedAt'])) : null;
            smsgate_log($wid, 'in', $from, $text, $mid, 'received', isset($p['simNumber']) && (int)$p['simNumber'] >= 1 && (int)$p['simNumber'] <= 9 ? (int)$p['simNumber'] : null, null, $at);
        }
        if ($mid !== '') { try { $q = db()->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$lk]); $q->fetchColumn(); } catch (Throwable $e) {} }
    }
} elseif (in_array($ev, ['sms:sent', 'sms:delivered', 'sms:failed'], true) && $mid !== '') {
    $state = substr($ev, 4);
    $err = $ev === 'sms:failed' ? mb_substr((string)($p['reason'] ?? $p['error'] ?? ''), 0, 250) : null;
    // "delivered" مايرجعش لـ "sent" لو الترتيب اتلخبط
    db()->prepare("UPDATE sms_gate_messages SET state = ?, error = ? WHERE workspace_id = ? AND ext_id = ? AND direction = 'out' AND NOT (state IN ('delivered', 'failed') AND ? = 'sent') AND NOT (state = 'delivered' AND ? = 'failed')")
        ->execute([$state, $err, $wid, $mid, $state, $state]); // الحالة النهائية ماترجعش لورا
}
echo json_encode(['ok' => true]);
exit;
