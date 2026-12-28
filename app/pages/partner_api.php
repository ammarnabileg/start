<?php
/** نقطة دخول API الشركاء: POST بجسم JSON فيه op وبقية الحقول، والمفتاح في ترويسة Authorization فقط. التفاصيل في docs/PARTNER-API.md */
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
$out = function (int $http, array $b) { http_response_code($http); echo json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
$fail = function (string $code, int $http, string $msg = '') use ($out) { $out($http, ['ok' => false, 'error' => ['code' => $code, 'message' => $msg]]); };
if (DEMO_MODE) $fail('not_found', 404);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $fail('post_only', 405);
if (setting('maintenance', '0') === '1') $fail('maintenance', 503);

$auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($auth === '' && function_exists('apache_request_headers')) { $h = array_change_key_case(apache_request_headers()); $auth = (string)($h['authorization'] ?? ''); }
$who = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? partner_auth($m[1]) : null;
if (!$who) $fail('unauthorized', 401);

$raw = (string)file_get_contents('php://input', false, null, 0, 12582912 + 1); if (strlen($raw) > 12582912) $fail('too_large', 413);
$a = json_decode($raw, true); if (!is_array($a) || !is_string($a['op'] ?? null)) $fail('bad_json', 400);
$op = $a['op']; unset($a['op']);
try { $out(200, ['ok' => true, 'data' => partner_run($who, $op, $a)]); }
catch (PartnerError $e) { $fail($e->slug, $e->http, $e->getMessage() === $e->slug ? '' : $e->getMessage()); }
catch (Throwable $e) { error_log('partner_api ' . $op . ': ' . $e->getMessage()); $fail('server_error', 500); }
