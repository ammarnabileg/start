<?php
/**
 * إشعار فوري من Zernio (message.received / comment.received): الرد الذكي بيرد على طول من غير cron.
 * الحماية: رقم الشركة + توكن في الرابط + توقيع HMAC-SHA256 للجسم (X-Zernio-Signature).
 * لازم نرد 2xx خلال 5 ثواني، فبنقفل الاتصال الأول وبعدين نشغّل الرد.
 */
$wid = (int)($_GET['w'] ?? 0);
if (ws_closed($wid)) { http_response_code(200); exit('closed'); } // الشركة اتحذفت: مانشتغلش (والخدمة ماتعيدش المحاولة)
if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 2 * 1024 * 1024) { http_response_code(413); exit('too large'); }
$raw = (string)file_get_contents('php://input');
$cfg = json_decode((string)setting('ai_hook_' . $wid, ''), true) ?: [];
$ok = $wid && !empty($cfg['token']) && hash_equals((string)$cfg['token'], (string)($_GET['k'] ?? ''));
$sig = (string)($_SERVER['HTTP_X_ZERNIO_SIGNATURE'] ?? $_SERVER['HTTP_X_LATE_SIGNATURE'] ?? '');
if ($ok && !empty($cfg['secret']) && $sig !== '') $ok = hash_equals(hash_hmac('sha256', $raw, (string)$cfg['secret']), strtolower($sig));
elseif ($ok && !empty($cfg['secret'])) $ok = false;
if (!$ok) { http_response_code(401); exit('no'); }

$ev = json_decode($raw, true); if (!is_array($ev) || !$ev) { http_response_code(400); error_log('zernio_hook: invalid body, ws ' . $wid . ', ' . strlen($raw) . ' bytes'); exit('bad body'); }
$type = (string)($ev['event'] ?? ($_SERVER['HTTP_X_ZERNIO_EVENT'] ?? ''));
// تكرار نفس الحدث (Zernio بيبعت مرة أو أكتر): نتجاهله
$eid = (string)($ev['id'] ?? ($_SERVER['HTTP_X_ZERNIO_EVENT_ID'] ?? ''));
$dup = false; if ($eid === '') $eid = 'h' . substr(sha1($raw), 0, 32); // بلا معرّف: الجسم نفسه مرتين حدث واحد
if ($eid !== '') setting_json_edit('ai_hook_seen_' . $wid, function (array $s) use ($eid, &$dup) { $dup = isset($s[$eid]); if (!$dup) $s[$eid] = time(); return array_slice($s, -300, null, true); }); // تحت قفل: أحداث متزامنة لا يمحو بعضها بعضًا

// رد سريع وقفل الاتصال
http_response_code(200); header('Content-Type: text/plain'); header('Connection: close'); $body = 'ok'; header('Content-Length: ' . strlen($body)); echo $body;
$GLOBALS['ai_bg'] = true; if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); else { @ob_end_flush(); @flush(); }
ignore_user_abort(true); @set_time_limit(120);

$incoming = ($type === 'message.received' && ($ev['message']['direction'] ?? 'incoming') === 'incoming')
    || ($type === 'comment.received' && empty($ev['comment']['author']['isOwnAccount']));
save_setting('ai_hook_last_' . $wid, json_encode(['t' => time(), 'event' => $type]));
if ($dup || !$incoming) exit;
$wq = db()->prepare('SELECT * FROM workspaces WHERE id = ?'); $wq->execute([$wid]); $wr = $wq->fetch(); if (!$wr || !ws_access_state($wr)['ok']) exit; // شركة موقوفة أو منتهية: لا رد ذكي (كما في التشغيل الدوري)
// رسالة صادرة من التطبيق نفسه بتيجي message.sent: مش بنرد عليها (الإيقاف بعد الرد البشري بيتحسب من سجل المحادثة)
if (!function_exists('ai_auto_enabled') || !ai_auto_enabled($wid, 'reply') || !ai_feature_on('auto_reply', $wid)) {
    if (function_exists('ai_skip')) ai_skip($wid, (string)($ev['message']['sender']['name'] ?? $ev['comment']['author']['name'] ?? ''), (string)($ev['message']['platform'] ?? $ev['comment']['platform'] ?? ''), (string)($ev['message']['text'] ?? $ev['comment']['text'] ?? ''), 'الرد الذكي متوقف (زر التشغيل أو ميزة الرد التلقائي في الأقسام)', []);
    exit;
}

// كل إشعار بيتعالج من بياناته هو (قائمة Zernio بتتأخر). القفل لكل محادثة/تعليق بس، فكذا رسالة تترد في نفس الوقت
$handle = function (string $type, array $ev) use ($wid) {
    $acc = (string)($ev['account']['accountId'] ?? $ev['account']['id'] ?? $ev['conversation']['accountId'] ?? '');
    if ($type === 'message.received') {
        $m = (array)($ev['message'] ?? []);
        $c = ['id' => (string)($m['conversationId'] ?? $ev['conversation']['id'] ?? ''), 'accountId' => $acc, 'lastMessage' => (string)($m['text'] ?? ''), 'platform' => (string)($m['platform'] ?? $ev['account']['platform'] ?? ''),
            'participantName' => (string)($m['sender']['name'] ?? $m['sender']['username'] ?? $ev['conversation']['participantName'] ?? ''), 'unreadCount' => 1, 'lastMessageAt' => (string)($m['sentAt'] ?? $ev['timestamp'] ?? '')];
        return ai_auto_reply($wid, false, $c);
    }
    $cm = (array)($ev['comment'] ?? []);
    return ai_auto_reply($wid, false, null, ['id' => (string)($cm['id'] ?? ''), 'postId' => (string)($cm['postId'] ?? $ev['post']['id'] ?? $cm['platformPostId'] ?? $ev['post']['platformPostId'] ?? ''), 'accountId' => $acc,
        'text' => (string)($cm['text'] ?? ''), 'platform' => (string)($cm['platform'] ?? $ev['account']['platform'] ?? ''), 'name' => (string)($cm['author']['name'] ?? $cm['author']['username'] ?? '')]);
};
// تجميع: العميل بيبعت كذا رسالة ورا بعض. كل رسالة بتتسجل، وبعد ثواني آخر رسالة بس هي اللي بترد على الكل (طلب ذكاء واحد بدل كذا)
if ($type === 'message.received' && function_exists('ai_reply_cfg') && ai_reply_cfg($wid)['save']['batch'] && trim((string)($ev['message']['text'] ?? '')) !== '') {
    $pk = 'ai_hook_pend_' . $wid . '_' . md5((string)($ev['message']['conversationId'] ?? $ev['conversation']['id'] ?? '')) . '_';
    $me = $pk . sprintf('%.4f', microtime(true)) . '_' . substr(md5($eid . $raw), 0, 6);
    save_setting($me, (string)$ev['message']['text']);
    sleep((int)(getenv('AI_BATCH_WAIT') ?: 8));
    $q = db()->prepare('SELECT name, value FROM settings WHERE name LIKE ? ORDER BY name');
    $q->execute([$pk . '%']); $rows = $q->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!$rows || array_key_last($rows) !== $me) exit; // فيه رسالة أحدث هي اللي هترد
    db()->prepare('DELETE FROM settings WHERE name IN (' . implode(',', array_fill(0, count($rows), '?')) . ')')->execute(array_keys($rows)); // ما قُرئ فقط: رسالة وصلت الآن تبقى لطلبها
    $ev['message']['text'] = implode("\n", array_values(array_filter($rows, function ($v, $k) { return (float)preg_replace('/^.*_(\d+\.\d+)_\w+$/', '$1', $k) > microtime(true) - 300; }, ARRAY_FILTER_USE_BOTH)));
}
$key = $type === 'message.received' ? 'c:' . (string)($ev['message']['conversationId'] ?? $ev['conversation']['id'] ?? '') : 'cm:' . (string)($ev['comment']['id'] ?? '');
$lk = 'ai_hook_lock_' . $wid . '_' . md5($key);
if ((int)setting($lk, '0') > time() - 60) { usleep(1500000); } // رسالتين ورا بعض في نفس المحادثة: نستنى الأولى تخلص
save_setting($lk, (string)time());
try { ai_as_workspace($wid, function () use ($handle, $type, $ev) { return $handle($type, $ev); }); } catch (Throwable $e) { if (function_exists('ai_skip')) ai_skip($wid, '', '', (string)($ev['message']['text'] ?? $ev['comment']['text'] ?? ''), 'خطأ: %s', [mb_substr($e->getMessage(), 0, 160)]); }
save_setting($lk, '0');
exit;
