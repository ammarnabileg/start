<?php
/* رفع الوسائط من التطبيقات الخارجية (أداة upload_media): مرفق من المحادثة، أو رابط عام، أو base64 صغير، أو رابط رفع مؤقت يستعمله التطبيق مباشرة */

const MCP_UP_MAX = 209715200;     // 200 م.ب للملف
const MCP_UP_TTL = 3600;          // عمر رابط الرفع
const MCP_UP_HOUR = 300;          // أقصى ملفات في الساعة للشركة

/** نوع الملف من محتواه لا من اسمه */
function mcp_up_mime(string $path, string $name): string
{
    $m = (string)(mime_content_type($path) ?: '');
    if (in_array($m, ['application/octet-stream', 'application/zip'], true) && preg_match('/\.(docx|xlsx|pptx)$/i', $name, $x)) $m = (string)(array_search(strtolower($x[1]), media_types(), true) ?: $m);
    return $m;
}

/** يحفظ ملفًا مؤقتًا في المكتبة. يرمي RuntimeException برسالة إنجليزية واضحة للتطبيق */
function mcp_up_save(int $wid, string $path, string $name, string $folder): array
{
    if (!is_file($path) || filesize($path) < 1) throw new RuntimeException('The file is empty.');
    $q = db()->prepare('SELECT COUNT(*) FROM media_files WHERE workspace_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)'); $q->execute([$wid]);
    if ((int)$q->fetchColumn() >= MCP_UP_HOUR) throw new RuntimeException('Too many files in the last hour. Try again later.');
    $free = @disk_free_space(UPLOADS_DIR); if ($free !== false && $free < 2147483648 + filesize($path)) throw new RuntimeException('The server has no room for this file right now.');
    $name = trim((string)preg_replace('/[\x00-\x1f\/\\\\]+/u', ' ', $name)); $mime = mcp_up_mime($path, $name); $ext = media_types()[$mime] ?? '';
    if ($ext === '') throw new RuntimeException('Unsupported file type (' . ($mime ?: 'unknown') . '). Allowed: JPG, PNG, GIF, WebP, MP4, MOV, WebM, MP3, PDF, Word, Excel, PowerPoint, CSV, TXT, ZIP.');
    if ($name === '') $name = 'upload-' . gmdate('Ymd-His');
    if (!preg_match('/\.[a-z0-9]{2,5}$/i', $name)) $name .= '.' . $ext;
    $r = media_store_path($wid, $path, $name, $mime, $folder);
    if ($folder !== '') media_folders_keep($wid, [$folder]);
    if (empty($r['dup'])) { $uid = mcp_actor_id(); if ($uid) db()->prepare('UPDATE media_files SET uploaded_by = ? WHERE id = ? AND workspace_id = ? AND uploaded_by IS NULL')->execute([$uid, (int)$r['id'], $wid]); log_activity('media.upload', '1'); }
    return ['media_id' => (int)$r['id'], 'name' => (string)$r['name'], 'kind' => (string)$r['kind'], 'size' => (int)$r['size'], 'width' => $r['w'], 'height' => $r['h'], 'folder' => (string)$r['folder']] + (!empty($r['dup']) ? ['already_in_library' => true] : []);
}

function mcp_up_folder($f): string
{
    $f = trim((string)preg_replace(['/[\x00-\x1f\\\\]+/u', '~\s*/+\s*~u'], ['', '/'], (string)$f), " /\t"); return mb_substr($f, 0, 120);
}

/** رابط رفع مؤقت: موقّع، ويُعاد فحص الرمز والصلاحية عند كل استعمال */
function mcp_up_link(int $wid, int $uid, int $tid, string $folder): string
{
    $p = rtrim(strtr(base64_encode((string)json_encode([$wid, $uid, $tid, time() + MCP_UP_TTL, $folder], JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=');
    return rtrim(base_url(), '/') . '/index.php?p=mcp&up=' . $p . '.' . substr(hash_hmac('sha256', 'mcpup|' . $p, thumb_key()), 0, 40);
}
function mcp_up_open(string $t): ?array
{
    [$p, $s] = explode('.', $t, 2) + ['', '']; if ($p === '' || !hash_equals(substr(hash_hmac('sha256', 'mcpup|' . $p, thumb_key()), 0, 40), $s)) return null;
    $d = json_decode((string)base64_decode(strtr($p, '-_', '+/')), true); if (!is_array($d) || count($d) !== 5 || (int)$d[3] < time()) return null;
    if ((int)$d[2] > 0) { $q = db()->prepare('SELECT scopes FROM mcp_tokens WHERE id = ? AND workspace_id = ?'); $q->execute([(int)$d[2], (int)$d[0]]); if (!mcp_scope_allows((string)$q->fetchColumn(), 'write')) return null; }
    return ['w' => (int)$d[0], 'u' => (int)$d[1], 'f' => (string)$d[4]];
}

/** نقطة استقبال رابط الرفع: PUT/POST بجسم الملف نفسه، أو نموذج multipart بخانة file */
function mcp_up_endpoint(string $t): void
{
    $out = function (int $c, array $j) { http_response_code($c); echo json_encode($j, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['PUT', 'POST'], true)) { header('Allow: PUT, POST'); $out(405, ['ok' => false, 'error' => 'Send the file with PUT or POST.']); }
    $k = mcp_up_open($t); if (!$k) $out(403, ['ok' => false, 'error' => 'This upload link is invalid or expired. Call upload_media again for a new one.']);
    $q = db()->prepare('SELECT * FROM workspaces WHERE id = ?'); $q->execute([$k['w']]); $ws = $q->fetch() ?: [];
    if (!$ws || !ws_access_state($ws)['ok'] || !mcp_user_tool_ok($k['w'], $k['u'], 'upload_media')) $out(403, ['ok' => false, 'error' => 'Not allowed.']);
    if (session_status() === PHP_SESSION_ACTIVE) session_abort(); $_SESSION = $k['u'] ? ['uid' => $k['u']] : []; $GLOBALS['__mcp_uid'] = $k['u'];
    @set_time_limit(600); $tmp = tempnam(sys_get_temp_dir(), 'mu'); $files = [];
    register_shutdown_function(function () use ($tmp) { @unlink($tmp); });
    foreach ($_FILES as $f) foreach ((array)$f['tmp_name'] as $i => $p) if (is_uploaded_file((string)$p)) $files[] = [(string)$p, (string)((array)$f['name'])[$i]];
    if (!$files) {
        if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > MCP_UP_MAX) $out(413, ['ok' => false, 'error' => 'The file is larger than 200 MB.']);
        $in = fopen('php://input', 'rb'); $o = fopen($tmp, 'wb'); stream_copy_to_stream($in, $o, MCP_UP_MAX + 1); fclose($o); clearstatcache(); $files[] = [$tmp, (string)($_GET['name'] ?? '')];
    }
    if (count($files) > 10) $out(422, ['ok' => false, 'error' => 'Up to 10 files per request.']);
    $ok = []; $bad = [];
    foreach ($files as [$p, $n]) {
        try { if (filesize($p) > MCP_UP_MAX) throw new RuntimeException('The file is larger than 200 MB.'); $ok[] = ai_as_workspace($k['w'], fn() => mcp_up_save($k['w'], $p, $n, $k['f'])); }
        catch (RuntimeException $e) { $bad[] = ['name' => $n, 'error' => $e instanceof PDOException ? 'Could not save the file.' : $e->getMessage()]; }
    }
    $out($ok ? 200 : 422, ['ok' => (bool)$ok, 'media' => $ok] + ($bad ? ['failed' => $bad] : []));
}

/** أداة upload_media نفسها */
function mcp_up_tool(array $args, int $tid): array
{
    $wid = (int)ws('id'); $folder = mcp_up_folder($args['folder'] ?? ''); $name = mb_substr(trim((string)($args['name'] ?? '')), 0, 200); $src = [];
    $fs = (array)($args['files'] ?? []); if (isset($fs['download_url'])) $fs = [$fs];
    foreach ($fs as $f) if (is_array($f) && !empty($f['download_url'])) $src[] = ['u', (string)$f['download_url'], (string)($f['file_name'] ?? '')];
    foreach ((array)($args['urls'] ?? []) as $u) if (is_string($u) && trim($u) !== '') $src[] = ['u', trim($u), ''];
    if (trim((string)($args['data_base64'] ?? '')) !== '') $src[] = ['b', (string)$args['data_base64'], ''];
    if (!$src) return ['upload_url' => mcp_up_link($wid, mcp_actor_id(), $tid, $folder), 'expires_in_seconds' => MCP_UP_TTL, 'max_bytes' => MCP_UP_MAX,
        'how' => 'Send each local file straight to upload_url, no other authentication is needed: curl -F "file=@design.png" "UPLOAD_URL". Repeat -F for up to 10 files per request; the link can be reused until it expires. The JSON reply lists the media_id of each file; pass these ids as media_ids to schedule_post. Keep the link private.'];
    if (count($src) > 10) throw new RuntimeException('Up to 10 files per call.');
    @set_time_limit(280); $end = time() + 200; $ok = []; $bad = [];
    foreach ($src as [$t, $v, $n]) {
        $tmp = ''; $label = $t === 'u' ? mb_substr((string)strtok($v, '?'), 0, 200) : 'data_base64';
        try {
            if (time() > $end) throw new RuntimeException('Not enough time left in this call. Send this file again.');
            if ($t === 'u') {
                if (!preg_match('~^https://~i', $v)) throw new RuntimeException('Only public https links are accepted.');
                $r = safe_fetch($v, ['file' => true, 'max' => MCP_UP_MAX, 'timeout' => 90, 'ua' => 'Mozilla/5.0 (compatible; media-fetch)', 'headers' => []]);
                if (isset($r['err'])) throw new RuntimeException('Could not download the file: the link must be public, direct, and under 200 MB.');
                $tmp = (string)$r['file']; if ($n === '') $n = rawurldecode(basename((string)parse_url($v, PHP_URL_PATH)));
            } else {
                $raw = base64_decode((string)preg_replace(['~^data:[^,]*,~', '/\s+/'], '', $v), true); if ($raw === false) throw new RuntimeException('data_base64 is not valid base64.');
                if (strlen($raw) > 10485760) throw new RuntimeException('data_base64 is limited to 10 MB. Call upload_media without a file to get an upload link.');
                $tmp = tempnam(sys_get_temp_dir(), 'mu'); file_put_contents($tmp, $raw);
            }
            $ok[] = mcp_up_save($wid, $tmp, $name !== '' && count($src) === 1 ? $name : $n, $folder);
        } catch (RuntimeException $e) { $bad[] = ['source' => $label, 'error' => $e instanceof PDOException ? 'Could not save the file.' : $e->getMessage()]; }
        finally { if ($tmp !== '') @unlink($tmp); }
    }
    if (!$ok) throw new RuntimeException(implode(' | ', array_column($bad, 'error')));
    return ['media' => $ok] + ($bad ? ['failed' => $bad] : []);
}
