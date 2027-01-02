<?php
/**
 * دورة التحديث التلقائي في الرسائل والتعليقات (assets/live.js) تحتاج القائمة والمحادثة فقط، لا الصفحة كلها.
 * الترويسة X-Live-Poll تحمل بصمة آخر رد طُبّق: إن لم يتغير شيء يكون الرد 204 بلا محتوى.
 */
function live_polling(): bool { return isset($_SERVER['HTTP_X_LIVE_POLL']) && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'; }

/** علامة حول جزء يتحدث: live_mark('list') ثم live_mark('/list') */
function live_mark(string $k): string { return live_polling() ? '<!--lp:' . $k . '-->' : ''; }

/** يُستدعى من render(): يرسل الأجزاء المعلّمة وحدها. false = لا علامات، فتُرسل الصفحة كاملة */
function live_poll_reply(string $html): bool
{
    if (!preg_match('/<div data-live-root([^>]*)>/', $html, $r)) return false;
    $p = [];
    foreach (['list', 'thread'] as $k) {
        $a = strpos($html, '<!--lp:' . $k . '-->'); $b = $a === false ? false : strpos($html, '<!--lp:/' . $k . '-->', $a);
        if ($b !== false) { $a += strlen('<!--lp:' . $k . '-->'); $p[$k] = substr($html, $a, $b - $a); }
    }
    if (!isset($p['list'])) return false;
    $out = '<div data-live-root' . $r[1] . '><div data-live="list">' . $p['list'] . '</div>' . (isset($p['thread']) ? '<div id="thread">' . $p['thread'] . '</div>' : '') . '</div>';
    $out = clean_links($out); $tag = md5(csp_bare($out)); // رمز السكربت يتغير مع كل طلب، فلا يدخل في البصمة
    header('Cache-Control: no-store'); header('X-Live-Tag: ' . $tag);
    if (hash_equals($tag, (string)$_SERVER['HTTP_X_LIVE_POLL'])) { http_response_code(204); return true; }
    header('Content-Type: text/html; charset=utf-8'); echo $out;
    return true;
}
