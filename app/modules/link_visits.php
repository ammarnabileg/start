<?php
/* الروابط العامة المتتبعة: متى تُحسب الزيارة، وصفحة الرابط الذي لم يعد يعمل */

/** زيارة عميل حقيقي؟ لا فحص روابط ولا معاينة ولا عضو من الشركة نفسها. $img: صورة فتح البريد، تجلبها خوادم البريد نيابة عن القارئ */
function lv_real(int $wid, bool $img = false): bool
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') return false;
    if (stripos((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? ''), 'prefetch') !== false) return false;
    $ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
    if (!$img && ($ua === '' || preg_match('~bot\b|crawl|spider|slurp|preview|facebookexternalhit|whatsapp/|telegrambot|skypeuri|headless|curl/|wget|python|monitor~i', $ua))) return false;
    $u = current_user(); if (!$u) return true;
    $st = db()->prepare('SELECT 1 FROM workspace_users WHERE workspace_id = ? AND user_id = ? LIMIT 1'); $st->execute([$wid, (int)$u['id']]);
    return !$st->fetchColumn();
}

/** صفحة قصيرة بلغة الزائر بدل سطر إنجليزي خام */
function lv_dead(int $code, int $wid = 0): void
{
    if (!isset($_COOKIE['lang'])) $_COOKIE['lang'] = ($wid ? (string)setting('ws_lang_' . $wid, '') : '') ?: (stripos((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 'ar') === 0 ? 'ar' : 'en');
    http_response_code($code); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    exit(pub_msg_html($code, t('هذا الرابط لم يعد يعمل'), t('اطلب رابطًا جديدًا ممن أرسله إليك.')));
}

/** صفحة رسالة عامة واحدة لكل الروابط المشتركة: بلا اسم المنصة لأن القارئ عميل لغيرنا، وبلا ملفات خارجية */
function pub_msg_html(int $code, string $title, string $text = ''): string
{
    if ($text === '' && preg_match('~^(.{8,}?[^\d])\.\s+(\S.*)$~su', $title, $m)) { $title = $m[1]; $text = $m[2]; }
    $title = preg_replace('~(?<!\.)\.$~u', '', $title);
    $ic = $code === 429 ? '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>' : ($code === 403 ? '<rect x="5" y="11" width="14" height="9" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>' : ($code >= 400 && in_array($code, [404, 410], true)
        ? '<path d="M10 14a4 4 0 0 0 5.7 0l2.8-2.8a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-2.8 2.8a4 4 0 0 0 5.7 5.7l1-1M4 4l16 16"/>' : '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5v.01"/>'));
    return '<!doctype html><html lang="' . lang() . '" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="color-scheme" content="light dark"><title>' . e($title) . '</title><style>'
        . 'body{margin:0;min-height:100vh;min-height:100dvh;display:grid;place-items:center;padding:24px;box-sizing:border-box;background:#F6F8F6;color:#081510;font:16px/1.75 system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif}'
        . 'main{width:100%;max-width:27rem;text-align:center}svg{width:28px;height:28px;padding:18px;border-radius:50%;background:#E6EDE8;color:#33443B;margin-bottom:20px}h1{margin:0 0 8px;font-size:1.35rem;line-height:1.5;text-wrap:balance}p{margin:0;color:#4A5650;text-wrap:pretty}'
        . '@media(prefers-color-scheme:dark){body{background:#0B120F;color:#F1F5F3}svg{background:#1A2620;color:#C5D1CB}p{color:#B4C0BA}}'
        . '</style></head><body><main role="alert"><svg fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">' . $ic . '</svg><h1>' . e($title) . '</h1>' . ($text !== '' ? '<p>' . e($text) . '</p>' : '') . '</main></body></html>';
}
