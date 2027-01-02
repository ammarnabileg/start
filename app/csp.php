<?php
/**
 * ترويسات الأمان: سياسة أمان المحتوى (CSP)، وHSTS، وصلاحيات المتصفح.
 * كل سكربت مكتوب داخل الصفحة يحمل رمزًا يتغير مع كل طلب (csp_nz)، وما يُدسّ في الصفحة من نص مستخدم لا يحمله فلا يعمل.
 * الوضع من إعداد المنصة csp_mode: report يسجّل المخالفة ولا يمنعها، وenforce يمنعها.
 */

function csp_nonce(): string { static $n = null; return $n ?? ($n = rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')); }
/** سمة الرمز داخل وسم السكربت: <script<?= csp_nz() ?>> */
function csp_nz(): string { return ' nonce="' . csp_nonce() . '"'; }
/** محتوى الصفحة بلا الرمز: لمقارنة نسختين من الصفحة نفسها */
function csp_bare(string $h): string { return str_replace(csp_nz(), '', $h); }

/** صفحات تُضمَّن في مواقع العملاء عمدًا */
const CSP_EMBED = ['lead_form', 'crm_book', 'lp', 'crm_js', 'crm_go', 'crm_t', 'crm_v', 'go', 'share', 'ext_app'];
function csp_mode(): string { try { return setting('csp_mode', 'report') === 'enforce' ? 'enforce' : 'report'; } catch (Throwable $e) { return 'report'; } }
function csp_https(): bool { return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; }

function csp_policy(bool $embed): string
{
    return "default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "' 'report-sample'; script-src-attr 'none'"
        . "; style-src 'self' 'unsafe-inline'; font-src 'self' data:"
        . "; img-src 'self' data: blob: https:; media-src 'self' data: blob: https:" // صور المنشورات والإعلانات من خوادم المنصات
        . "; connect-src 'self' blob: data: https:" // الرفع المباشر إلى روابط يحددها مزوّد النشر، والمكالمات الصوتية
        . "; worker-src 'self' blob:; frame-src 'self' blob: data:; object-src 'none'; base-uri 'self'; form-action 'self' https:"
        . ($embed ? '' : "; frame-ancestors 'self'") . '; report-uri index.php?p=csp_report';
}

function security_headers(string $page): void
{
    if (headers_sent()) return;
    $embed = in_array($page, CSP_EMBED, true);
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('X-Content-Type-Options: nosniff');
    if (!$embed) header('X-Frame-Options: SAMEORIGIN');
    // نبدأ بيوم، ونرفعها إلى سنة بعد أسبوع بلا مشكلات. للنطاق نفسه دون الفرعية
    if (csp_https()) header('Strict-Transport-Security: max-age=86400');
    header('Permissions-Policy: camera=(self), microphone=(self), display-capture=(self), fullscreen=(self), clipboard-write=(self), geolocation=(), payment=(), usb=(), serial=(), bluetooth=(), hid=(), midi=(), magnetometer=(), gyroscope=(), accelerometer=(), browsing-topics=()');
    $p = csp_policy($embed);
    if (csp_mode() === 'enforce') header('Content-Security-Policy: ' . $p);
    else { header('Content-Security-Policy-Report-Only: ' . $p); if (!$embed) header("Content-Security-Policy: frame-ancestors 'self'"); }
}

/* ---------- سجل المخالفات ---------- */

const CSP_LOG_MAX = 40;
/** يصل من المتصفح عند كل مخالفة. يُحفظ النوع والمصدر والصفحات وأول 40 حرفًا من السكربت (وبها يُعرف صاحبه)، بلا عنوان كامل: قد يحمل الرابط رمزًا أو بيانات عميل */
function csp_report(): void
{
    $end = function () { http_response_code(204); header('Cache-Control: no-store'); exit; };
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || (defined('DEMO_MODE') && DEMO_MODE)) $end();
    $j = json_decode((string)file_get_contents('php://input', false, null, 0, 8192), true); $r = is_array($j) ? ($j['csp-report'] ?? null) : null; if (!is_array($r)) $end();
    $s = function (string $k) use ($r): string { return is_string($r[$k] ?? null) ? $r[$k] : ''; };
    $own = (string)parse_url(base_url(), PHP_URL_HOST); $doc = $s('document-uri'); if (strcasecmp((string)parse_url($doc, PHP_URL_HOST), $own) !== 0) $end(); // ليست صفحة من عندنا
    $row = csp_row($s('effective-directive') ?: $s('violated-directive'), $s('blocked-uri'), $s('source-file'), (int)($r['line-number'] ?? 0), $doc, $own); if (!$row) $end();
    $row[4] = mb_substr(trim((string)preg_replace('/[\p{C}\s]+/u', ' ', $s('script-sample'))), 0, 40);
    try {
        if (throttle_count('csp', client_ip(), 10) >= 20) $end(); throttle_hit('csp', client_ip());
        setting_json_edit('csp_log', function ($l) use ($row) {
            $k = substr(sha1($row[0] . '|' . $row[1] . '|' . $row[2] . '|' . $row[4]), 0, 12); $l = (array)$l;
            if (isset($l[$k])) { $l[$k]['n'] = min(99999, (int)$l[$k]['n'] + 1); $l[$k]['at'] = time(); $l[$k]['p'] = implode(', ', array_slice(array_unique(array_merge([$row[3]], explode(', ', (string)$l[$k]['p']))), 0, 8)); return $l; }
            if (count($l) >= CSP_LOG_MAX) { uasort($l, function ($a, $b) { return $a['at'] <=> $b['at']; }); array_shift($l); }
            $l[$k] = ['d' => $row[0], 'b' => $row[1], 's' => $row[2], 'p' => $row[3], 'x' => $row[4], 'n' => 1, 'at' => time()]; return $l;
        });
    } catch (Throwable $e) { error_log('csp_report: ' . $e->getMessage()); }
    $end();
}
/** [السياسة، المحجوب، مكانه، الصفحة]، أو null لما تسببه إضافات المتصفح لا المنصة */
function csp_row(string $dir, string $blocked, string $src, int $line, string $doc, string $own): ?array
{
    if (preg_match('~^(chrome|moz|safari|safari-web|ms-browser|webkit-masked)-extension|^(about|blob-extension)~i', $blocked . ' ') || preg_match('~extension:~i', $src)) return null;
    $c = function (string $v, int $n): string { return mb_substr((string)preg_replace('/[^\w.:\/-]+/', '', $v), 0, $n); };
    $d = $c(explode(' ', trim($dir))[0], 40); if ($d === '') return null;
    $b = preg_match('~^https?://~i', $blocked) ? (string)parse_url($blocked, PHP_URL_HOST) : explode(':', $blocked)[0];
    $sh = (string)parse_url($src, PHP_URL_HOST); $sp = $sh === '' ? '' : (strcasecmp($sh, $own) === 0 ? basename((string)parse_url($src, PHP_URL_PATH)) : $sh); if ($sp !== '' && $line > 0) $sp .= ':' . $line;
    parse_str((string)parse_url($doc, PHP_URL_QUERY), $q); $p = is_string($q['p'] ?? null) ? $q['p'] : basename((string)parse_url($doc, PHP_URL_PATH));
    return [$d, $c($b, 80), $c($sp, 80), mb_substr((string)preg_replace('/[^a-z_]/', '', $p), 0, 40) ?: 'dashboard'];
}
function csp_log(): array { $l = json_decode((string)setting('csp_log', ''), true) ?: []; uasort($l, function ($a, $b) { return $b['at'] <=> $a['at']; }); return $l; }
