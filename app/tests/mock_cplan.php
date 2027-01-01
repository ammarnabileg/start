<?php
// خدمة صور ونصوص وهمية لاختبار خطة المحتوى. ملف الحالة: طلبات، وأمر SQL يُنفذ أثناء الطلب (تعديل المستخدم في المنتصف)، والرد المطلوب
if (PHP_SAPI !== 'cli-server') exit;
$f = getenv('MOCK_CPLAN'); $s = json_decode((string)@file_get_contents($f), true) ?: []; $u = (string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH); $b = file_get_contents('php://input'); header('Content-Type: application/json');
file_put_contents($f . '.log', json_encode([$u, $b !== '' ? $b : $_POST], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
if (!empty($s['sql'])) { $c = require __DIR__ . '/../../config.php'; $d = new PDO("mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4", $c['db_user'], $c['db_pass']); foreach ((array)$s['sql'] as $q) $d->exec($q); unset($s['sql']); file_put_contents($f, json_encode($s, JSON_UNESCAPED_UNICODE)); }
if (strpos($u, '/images/') !== false) {
    if (!empty($s['code'])) { http_response_code((int)$s['code']); exit(json_encode(['error' => ['message' => 'mock ' . $s['code']]])); }
    $z = ($_POST['size'] ?? null) ?: (json_decode($b, true)['size'] ?? '1024x1024'); [$w, $h] = array_map('intval', explode('x', $z)); $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, random_int(30, 90), random_int(30, 90), random_int(30, 90)));
    ob_start(); imagepng($im); exit(json_encode(['data' => [['b64_json' => base64_encode(ob_get_clean())]]]));
}
$fin = 'stop'; if (!empty($s['seq'])) { $x = array_shift($s['seq']); file_put_contents($f, json_encode($s, JSON_UNESCAPED_UNICODE)); if (is_int($x)) { http_response_code($x); exit(json_encode(['error' => ['message' => 'mock ' . $x]])); } $s['text'] = $x[0]; $fin = $x[1]; } // ردود متتابعة
$t = (string)($s['text'] ?? '{}');
echo json_encode(['model' => 'm', 'choices' => [['message' => ['role' => 'assistant', 'content' => $t], 'finish_reason' => $fin]], 'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1], 'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $t]]]], 'output_text' => $t, 'data' => [['id' => 'gpt-5']]], JSON_UNESCAPED_UNICODE);
