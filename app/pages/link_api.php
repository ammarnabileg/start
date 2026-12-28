<?php
/** نقطة اتصال الأنظمة الخارجية: POST بجسم JSON فيه op، والمفتاح في ترويسة Authorization. التفاصيل في docs/LINK-API.md */
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
$out = function (int $http, array $b) { http_response_code($http); echo json_encode($b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
$fail = function (string $code, int $http) use ($out) { $out($http, ['ok' => false, 'error' => ['code' => $code]]); };
if (DEMO_MODE) $fail('not_found', 404);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $fail('post_only', 405);
if (setting('maintenance', '0') === '1') $fail('maintenance', 503);
if (throttle_count('xlbad', client_ip(), 10) >= 30) $fail('rate_limited', 429);
$auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($auth === '' && function_exists('apache_request_headers')) { $h = array_change_key_case(apache_request_headers()); $auth = (string)($h['authorization'] ?? ''); }
$sys = preg_match('/^Bearer\s+(\S+)$/i', $auth, $m) ? xl_auth($m[1]) : null;
if (!$sys) { throttle_hit('xlbad', client_ip()); $fail('unauthorized', 401); }
$raw = (string)file_get_contents('php://input', false, null, 0, 65537); if (strlen($raw) > 65536) $fail('too_large', 413);
$a = json_decode($raw, true); if (!is_array($a) || !is_string($a['op'] ?? null)) $fail('bad_json', 400);
$op = $a['op']; unset($a['op']);
try { $out(200, ['ok' => true, 'data' => xl_run($sys, $op, $a)]); }
catch (XlError $e) { $fail($e->slug, $e->http); }
catch (Throwable $e) { error_log('link_api ' . $op . ': ' . $e->getMessage()); $fail('server_error', 500); }
