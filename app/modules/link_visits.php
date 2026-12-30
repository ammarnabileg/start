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
    exit('<!doctype html><html lang="' . lang() . '" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><meta name="color-scheme" content="light dark"><title>' . e(t('هذا الرابط لم يعد يعمل')) . '</title><style>'
        . 'body{margin:0;min-height:100vh;display:grid;place-items:center;padding:16px;background:#F0F4F1;color:#081510;font:16px/1.7 system-ui,Tahoma,sans-serif;text-align:center}h1{margin:0 0 8px;font-size:22px}p{margin:0;color:#424E48}@media(prefers-color-scheme:dark){body{background:#0B120F;color:#F1F5F3}p{color:#B4C0BA}}'
        . '</style></head><body><main><h1>' . e(t('هذا الرابط لم يعد يعمل')) . '</h1><p>' . e(t('اطلب رابطًا جديدًا ممن أرسله إليك.')) . '</p></main></body></html>');
}
