<?php
/** Webhook من Evolution API لوكيل واتساب. نرد 200 فورًا ثم نعالج الرسالة. */
$cfg = wa_agent_cfg();
if ($cfg['secret'] === '' || !hash_equals($cfg['secret'], (string)($_GET['k'] ?? ''))) { http_response_code(403); exit; }
$ev = json_decode((string)file_get_contents('php://input'), true);
http_response_code(200); header('Content-Type: application/json'); echo '{"ok":true}';
$GLOBALS['ai_bg'] = true; if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); else { @ob_end_flush(); @flush(); }
if (!is_array($ev)) exit;
if (!wa_agent_ready()) { error_log('wa_agent: message dropped, agent settings incomplete'); exit; }
$evt = strtolower(str_replace('_', '.', (string)($ev['event'] ?? '')));
if ($evt !== 'messages.upsert') exit;
@set_time_limit(180); ignore_user_abort(true);
// Evolution قد يرسل data كمصفوفة رسائل
$items = isset($ev['data'][0]) ? $ev['data'] : [$ev['data'] ?? []];
foreach ($items as $d) {
    if (!is_array($d)) continue;
    $msg = wa_agent_parse(['data' => $d]);
    if (!$msg || $msg['phone'] === $cfg['number']) continue;
    try { wa_agent_handle($msg); } catch (Throwable $e) { error_log('wa_agent ' . $e->getMessage()); }
}
exit;
