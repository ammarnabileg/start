<?php
/** صفحة عامة: تقرير حملات للعميل من رابط. تعرض اللقطة المحفوظة فقط، ولا تطلب شيئًا من منصات الإعلان */
$tok = in_str($_GET, 't', 80);
header('X-Robots-Tag: noindex, nofollow'); header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
$GLOBALS['__pub_head'] = 1; $guess = !isset($_COOKIE['lang']) && preg_match('/^\s*(ar|en)\b/i', (string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), $al); if ($guess) $_COOKIE['lang'] = strtolower($al[1]); // بلا اختيار سابق: لغة المتصفح، ثم لغة الشركة
$l = adr_link($tok); if (!$l && ($x = adr_link($tok, true))) media_msg_page(410, t('انتهت صلاحية هذا الرابط في %s. اطلب رابطًا جديدًا ممن أرسله.', fmt_date((string)$x['expires_at'], 'd/m/Y')));
if (!$l) { // الحد على الروابط الخاطئة وحدها: مكتب خلف عنوان واحد لا يُمنع من رابط صحيح
    if (throttle_count('arl', client_ip(), 15) >= 30) { header('Retry-After: 900'); media_msg_page(429, t('محاولات كثيرة. حاول بعد 15 دقيقة.')); }
    throttle_hit('arl', client_ip()); media_msg_page(404, t('هذا الرابط غير موجود أو انتهت صلاحيته. اطلب رابطًا جديدًا ممن أرسله.')); }
pref_here('ad_share', ['t' => $tok]);
$wst = db()->prepare('SELECT * FROM workspaces WHERE id = ?'); $wst->execute([(int)$l['workspace_id']]); $w = $wst->fetch();
$gone = function () { media_msg_page(410, t('هذا الرابط لم يعد متاحًا. اطلب رابطًا جديدًا ممن أرسله.')); };
if (!$w || ws_closed((int)$l['workspace_id']) || empty(ws_access_state($w)['ok']) || $l['blocked'] || !($s = json_decode((string)$l['snap'], true))) $gone();
if (!ai_as_workspace((int)$w['id'], function () use ($l, $w) { return module_enabled('ads') && adr_creator_ok((int)$l['created_by']) && connections('zernio', (int)$w['id']); })) $gone();
if (!isset($_COOKIE['lang'])) $_COOKIE['lang'] = (string)setting('ws_lang_' . (int)$w['id'], '') ?: platform_default('default_lang', 'en');
$html = adr_html($s, (string)$l['title'], (string)$w['name'], adr_logo((int)$w['id'])); // خارج سياق الشركة: لغة الزائر لا لغتها
// معاينة الرابط في المحادثات وفتح أعضاء الشركة ليسا فتحًا من العميل
$bot = (bool)preg_match('~bot|crawl|spider|preview|whatsapp|facebookexternalhit|telegram|slack|discord|skype|teams|linkedin|twitter|curl|wget|python~i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot')); $cu = current_user(); $mine = $cu && mcp_user_role((int)$w['id'], (int)$cu['id']) !== null;
if (!$bot && !$mine) {
if (empty($_SESSION['arl_seen'][$l['id']])) { $_SESSION['arl_seen'][$l['id']] = 1; db()->prepare('UPDATE ad_report_links SET views = views + 1 WHERE id = ?')->execute([$l['id']]); }
db()->prepare('UPDATE ad_report_links SET last_view_at = NOW() WHERE id = ?')->execute([$l['id']]); }
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; font-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-" . csp_nonce() . "'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
?><!doctype html>
<?= html_open() ?>
<head><meta name="robots" content="noindex,nofollow">
<?php page_head($l['title'] . ' · ' . $w['name']); ?>
</head>
<body class="font-sans bg-ink-50 min-h-screen">
  <main class="max-w-5xl mx-auto px-4 py-6"><div class="flex items-center justify-end gap-2 mb-4"><?= pref_switch('ad_share', ['t' => $tok]) ?><button type="button" class="btn-ghost" data-ux="print"><?= ui_icon('download', 'w-4 h-4') ?><?= e(t('طباعة أو حفظ PDF')) ?></button></div><h1 class="sr-only"><?= e($l['title']) ?></h1><?= $html ?><?php if (!ads_custom_range((string)$l['rng'])): ?><p class="text-center text-xs text-ink-600 mt-4"><?= e(t('تتقدم فترة هذا التقرير تلقائيًا، فقد تختلف الأرقام بين زيارة وأخرى.')) ?></p><?php endif; ?><p class="text-center text-xs text-ink-600 mt-4"><?= e(t('هذا الرابط سارٍ حتى %s.', fmt_date((string)$l['expires_at'], 'd/m/Y'))) ?></p></main>
</body></html>
<?php exit;
