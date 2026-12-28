<?php
/**
 * نقطة اتصال MCP (JSON-RPC 2.0 عبر HTTP) لتطبيقات ChatGPT / Claude.
 * المصادقة: ترويسة Authorization: Bearer <token>. التوكن بيحدّد الشركة والصلاحيات.
 */
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Authorization, Content-Type');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

$rpc = function ($id, $result) { echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
$rpcErr = function ($id, int $code, string $msg, int $http = 200) { http_response_code($http); echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE); exit; };

// التوكن
$auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($auth === '' && function_exists('apache_request_headers')) { $h = apache_request_headers(); $auth = (string)($h['Authorization'] ?? $h['authorization'] ?? ''); }
$token = preg_match('/Bearer\s+(\S+)/i', $auth, $m) ? $m[1] : (string)($_GET['token'] ?? '');
$tok = $token !== '' ? mcp_token_resolve($token) : null;
if (!$tok) { header('WWW-Authenticate: Bearer'); $rpcErr(null, -32001, 'Unauthorized: provide a valid Bearer token from the panel (المساعد الخارجي).', 401); }
$wid = (int)$tok['workspace_id']; $scopes = (string)$tok['scopes'];

// بوابة الوصول: الشركة لازم تكون معتمدة + اشتراكها سليم + مش موقوفة، وإلا نرفض كل استدعاءات الـ API
$wsRow = db()->prepare("SELECT * FROM workspaces WHERE id = ?"); $wsRow->execute([$wid]); $wsRow = $wsRow->fetch() ?: [];
$wsGate = $wsRow ? ws_access_state($wsRow) : ['ok' => false, 'label' => 'Workspace not found'];
if (!$wsGate['ok']) { $rpcErr(null, -32003, 'Workspace not active: ' . $wsGate['label'], 403); }

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') { http_response_code(200); echo json_encode(['ok' => true, 'server' => 'watad-mcp']); exit; }

$body = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($body)) $rpcErr(null, -32700, 'Parse error');
// دعم الدفعات غير مطلوب؛ نتعامل مع رسالة واحدة
$id = $body['id'] ?? null; $method = (string)($body['method'] ?? ''); $params = (array)($body['params'] ?? []);

// إشعارات (بدون id) مفيش رد
if ($method === 'notifications/initialized' || strpos($method, 'notifications/') === 0) { http_response_code(202); exit; }

switch ($method) {
    case 'initialize':
        $rpc($id, ['protocolVersion' => '2024-11-05', 'capabilities' => ['tools' => new stdClass()], 'serverInfo' => ['name' => (string)setting('site_name', 'Watad'), 'version' => defined('APP_VERSION') ? APP_VERSION : '1.0']]);
        break;
    case 'ping':
        $rpc($id, new stdClass());
        break;
    case 'tools/list':
        // أدوات الأقسام المتوقفة في إعدادات الشركة لا تُعلَن
        $rpc($id, ['tools' => ai_as_workspace($wid, function () { return array_values(array_filter(mcp_tools(), function ($tl) { return module_enabled(mcp_tool_module((string)$tl['name'])); })); }) ?: []]);
        break;
    case 'tools/call':
        $name = (string)($params['name'] ?? ''); $args = (array)($params['arguments'] ?? []);
        $tid = (int)$tok['id']; $GLOBALS['__mcp_uid'] = (int)($tok['user_id'] ?? 0); 
        if (session_status() === PHP_SESSION_ACTIVE) session_abort(); $_SESSION = !empty($tok['user_id']) ? ['uid' => (int)$tok['user_id']] : []; // هوية لهذا الطلب وحده: الرمز لا يفتح جلسة متصفح أبدًا
        if (!mcp_user_tool_ok($wid, (int)($tok['user_id'] ?? 0), $name)) $rpc($id, ['content' => [['type' => 'text', 'text' => 'Your role in this company does not allow this tool.']], 'isError' => true]);
        if (setting('mcp_used_' . $wid, '') === '') save_setting('mcp_used_' . $wid, gmdate('Y-m-d H:i:s')); // خطوة «أول عملية»: القراءة تكفي
        // الرد الذكي قد يتجاوز 30 ثانية، وكروم يقطع طلب الإضافة إن لم يصله شيء قبلها: نبدأ الرد بمسافات (لا تؤثر في JSON)
        if ($name === 'ext_insight') { header('X-Accel-Buffering: no'); echo str_repeat(' ', 4096); while (ob_get_level() > 0) @ob_end_flush(); flush(); }
        $res = ai_as_workspace($wid, function () use ($name, $args, $scopes, $tid) { return mcp_call($name, $args, $scopes, $tid); });
        // فريق الوكلاء: شغل الـMCP بيشعّل وكيل القسم المناسب (المساعد الخارجي «بيشتغل» لحظيًا)
        if (function_exists('ai_team_mark') && function_exists('ai_team_mcp_tool_map')) {
            $ak = ai_team_mcp_tool_map()[$name] ?? null;
            if ($ak) { try { ai_team_mark($wid, $ak); } catch (Throwable $e) {} }
        }
        $rpc($id, $res);
        break;
    default:
        $rpcErr($id, -32601, 'Method not found: ' . $method);
}
