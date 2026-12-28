<?php
/** طوارئ: إيقاف التحقق بخطوتين لحساب فقد صاحبه هاتفه ورموزه. من سطر الأوامر على الخادم فقط: php app/tools/tfa_reset.php البريد */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__, 2)); $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require 'app/core.php'; require_once 'app/modules/acct_security.php';
$st = db()->prepare('SELECT id FROM users WHERE email = ?'); $st->execute([strtolower(trim((string)($argv[1] ?? '')))]); $id = (int)$st->fetchColumn();
if (!$id) { fwrite(STDERR, "no such user\n"); exit(1); }
$ok = tfa_disable($id);
if ($ok) db()->prepare("INSERT INTO activity_log (user_id, action, details) VALUES (?, 'account.tfa_off', 'cli')")->execute([$id]);
echo $ok ? "two-step verification turned off\n" : "it was not on\n";
