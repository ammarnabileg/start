<?php
/** #52 صفحة هبوط الحملة (عامة): index.php?p=lp&w=ID&s=slug - عنوان ووصف وصورة وزر واتساب ونموذج */
$wid = is_scalar($_GET['w'] ?? 0) ? (int)($_GET['w'] ?? 0) : 0;
if (!isset($_COOKIE['lang']) && $wid) { $wl = (string)setting('ws_lang_' . $wid, ''); if ($wl !== '') $_COOKIE['lang'] = $wl === 'en' ? 'en' : 'ar'; } // لغة الشركة ما لم يختر الزائر لغة
if (ws_closed($wid)) pub_notice(410, t('هذه الصفحة لم تعد متاحة.'));
$slug = preg_replace('/[^a-z0-9-]/', '', strtolower(pub_str($_GET, 's', 60)));
$pg = null; foreach (lp_list($wid) as $x) if (is_array($x) && $slug !== '' && ($x['slug'] ?? '') === $slug && !empty($x['on'])) { $pg = $x; break; }
if (!$pg && $slug !== '') foreach (lp_list($wid) as $x) if (is_array($x) && in_array($slug, (array)($x['was'] ?? []), true) && !empty($x['on'])) { $pg = $x; $slug = (string)$x['slug']; break; } // رابط سابق للصفحة
$tok = $wid ? (string)setting('crm_form_token_' . $wid, '') : '';
if (!$pg || $tok === '') pub_notice(404, t('الصفحة غير موجودة'), t('تأكد من الرابط، أو اطلبه من الشركة مرة أخرى.'));
$g = function (string $k, int $m = 3000) use ($pg) { return is_scalar($pg[$k] ?? '') ? mb_substr(trim((string)($pg[$k] ?? '')), 0, $m) : ''; };
// عدّاد الزيارات: زائر واحد في اليوم، بلا روبوتات ولا معاينات الروابط ولا أعضاء الفريق. وهو منفصل وذرّي فلا يكتب فوق تعديلات المدير.
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? ''); $ck = 'lpv_' . substr(sha1($wid . ':' . $slug), 0, 12);
$pre = (string)($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? '');
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !isset($_COOKIE[$ck]) && !current_user() && $ua !== '' && stripos($pre, 'prefetch') === false && !preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|headless|curl|wget|python|monitor/i', $ua)) {
    setcookie($ck, '1', ['expires' => time() + 86400, 'path' => '/', 'secure' => stripos(base_url(), 'https') === 0, 'httponly' => true, 'samesite' => 'Lax']);
    lp_hit('lpv', $wid, $slug); lp_hit('lpt', $wid, $slug);
}
$color = preg_match('/^#[0-9a-f]{6}$/i', $g('color', 7)) ? $g('color', 7) : '#078248';
// النموذج: المختار للصفحة وحده، فإن أُغلق أو حُذف فالتسجيل مغلق ولا تظهر أسئلة حملة أخرى. وبلا اختيار: أول نموذج مفتوح، وإلا نموذج التواصل العام
$forms = frm_all($wid); $fid = ''; $has = false;
$pick = $g('form', 20);
foreach ($pick === '' ? $forms : array_filter($forms, function ($f) use ($pick) { return (string)($f['id'] ?? '') === $pick; }) as $f) { $f = frm_norm($f); if (ai_as_workspace($wid, function () use ($wid, $f) { return frm_closed_reason($wid, $f); }) === '') { $fid = (string)$f['id']; $has = true; break; } }
if ($pick === '' && !$forms && setting('crm_form_on_' . $wid, '1') === '1') $has = true;
$q = ['p' => 'lead_form', 'w' => $wid, 't' => $tok, 'emb' => 1, 'lp' => $slug, 'utm_source' => 'landing', 'utm_campaign' => $slug] + ($fid !== '' ? ['f' => $fid] : []);
foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_id'] as $u) if (($v = pub_str($_GET, $u, 60)) !== '') $q[$u] = $v;
$form = base_url() . '/index.php?' . http_build_query($q);
$wa = preg_replace('/\D/', '', $g('wa', 30)); if (strlen($wa) < 8 || strlen($wa) > 15) $wa = '';
$waUrl = $wa === '' ? '' : ($g('wa_url', 600) !== '' && strpos($g('wa_url', 600), base_url() . '/') === 0 ? $g('wa_url', 600) : 'https://wa.me/' . $wa . '?text=' . rawurlencode($g('title', 160)));
$img = filter_var($g('img', 600), FILTER_VALIDATE_URL) && preg_match('~^https://~i', $g('img', 600)) ? $g('img', 600) : '';
$st = db()->prepare('SELECT name FROM workspaces WHERE id = ?'); $st->execute([$wid]); $co = (string)$st->fetchColumn();
$title = $g('title', 160) ?: ($co ?: t('سجّل اهتمامك')); $sub = $g('sub', 300); $desc = mb_substr($sub !== '' ? $sub : (string)preg_replace('/\s+/u', ' ', $g('body')), 0, 160);
$canon = clean_url(base_url() . '/index.php?' . http_build_query(['p' => 'lp', 'w' => $wid, 's' => $slug])); $rtl = is_rtl();
pub_headers(true); header("Content-Security-Policy: default-src 'none'; font-src 'self'; img-src https: data:; style-src 'unsafe-inline'; script-src 'self' 'nonce-" . csp_nonce() . "'; frame-src 'self'; base-uri 'none'; form-action 'self'");
?><!doctype html>
<html lang="<?= $rtl ? 'ar' : 'en' ?>" dir="<?= $rtl ? 'rtl' : 'ltr' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><script src="assets/acts.js?v=<?= asset_v('assets/acts.js') ?>"></script>
<title><?= e($title . ($co !== '' && $co !== $title ? ' · ' . $co : '')) ?></title><meta name="description" content="<?= e($desc) ?>"><link rel="canonical" href="<?= e($canon) ?>"><meta name="theme-color" content="<?= e($color) ?>">
<meta property="og:type" content="website"><meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>"><meta property="og:url" content="<?= e($canon) ?>"><meta property="og:locale" content="<?= $rtl ? 'ar_AR' : 'en_US' ?>"><?php if ($co !== ''): ?><meta property="og:site_name" content="<?= e($co) ?>"><?php endif; ?><?php if ($img): ?><meta property="og:image" content="<?= e($img) ?>"><meta name="twitter:card" content="summary_large_image"><?php endif; ?>
<style>
<?= pub_font() ?>:root{color-scheme:light dark;--c:<?= e($color) ?>;--ci:<?= pub_ink($color) ?>;--bg:#F6F8F6;--sf:#fff;--ink:#081510;--mut:#424E48;--ln:#DDE5E0}*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;font-family:"Pub",system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;background:var(--bg);color:var(--ink);line-height:1.7}
.w{max-width:1140px;margin:0 auto;padding:20px 16px 56px}.co{display:flex;align-items:center;gap:12px;margin:0 0 24px;font-weight:700;font-size:17px}<?= pub_logo_css() ?>
.form{border-radius:20px;overflow:hidden;border:1px solid var(--ln)}
.hero img{width:100%;height:auto;aspect-ratio:16/9;object-fit:cover;display:block;background:var(--ln);border-radius:20px;margin-bottom:24px}h1{margin:0 0 12px;font-size:clamp(28px,6vw,46px);line-height:1.3;text-wrap:balance;overflow-wrap:anywhere}.sub{color:var(--mut);font-size:18px;margin:0 0 14px;overflow-wrap:anywhere}
.body{max-width:62ch;font-size:16.5px;line-height:1.9;white-space:pre-line;overflow-wrap:anywhere}.cta{display:flex;flex-wrap:wrap;gap:10px;margin-top:20px}.btn{display:inline-flex;align-items:center;justify-content:center;min-height:48px;border-radius:12px;padding:10px 22px;font-weight:700;text-decoration:none;color:var(--ci);background:var(--c)}
.btn.wa{background:transparent;color:var(--ink);border:1.5px solid var(--ink)}.btn:focus-visible{outline:3px solid var(--c);outline-offset:3px}.form{margin-top:20px;scroll-margin-top:12px;background:#fff}iframe{display:block;width:100%;border:0;min-height:430px;color-scheme:light}@media (max-width:480px){.btn{flex:1 1 100%}}
@media (min-width:980px){.w{padding-top:32px}.two{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,500px);gap:56px;align-items:start}.two .hero{position:sticky;top:32px}.two .form{margin-top:0}.two .btn.fo{display:none}}
@media (prefers-color-scheme:dark){:root{--bg:#0B1511;--sf:#13201A;--ink:#E8EFEA;--mut:#A6B4AC;--ln:#31443A}}@media (prefers-reduced-motion:reduce){html{scroll-behavior:auto}}
</style></head><body><main class="w">
<?php if ($co !== ''): ?><header class="co"><?= pub_logo($wid, $co) ?><span dir="auto"><?= e($co) ?></span></header><?php endif; ?>
<div<?= $has ? ' class="two"' : '' ?>>
<div class="hero"><?php if ($img): ?><img src="<?= e($img) ?>" alt="" width="1200" height="675" referrerpolicy="no-referrer" fetchpriority="high" data-ux-err="rm"><?php endif; ?><div class="in">
<h1 dir="auto"><?= e($title) ?></h1><?php if ($sub !== ''): ?><p class="sub" dir="auto"><?= e($sub) ?></p><?php endif; ?>
<?php if ($g('body') !== ''): ?><div class="body" dir="auto"><?= e($g('body')) ?></div><?php endif; ?>
<?php if ($has || $waUrl): ?><div class="cta"><?php if ($has): ?><a class="btn fo" href="#form"><?= e($g('cta', 60) ?: t('سجّل اهتمامك')) ?></a><?php endif; ?><?php if ($waUrl): ?><a class="btn wa" href="<?= e($waUrl) ?>" target="_blank" rel="noopener"><?= e(t('تواصل عبر واتساب')) ?></a><?php endif; ?></div><?php endif; ?>
</div></div>
<?php if ($has): ?><section class="form" id="form" aria-label="<?= e(t('نموذج التسجيل')) ?>"><iframe id="lf" src="<?= e($form) ?>" title="<?= e(t('نموذج التسجيل')) ?>"></iframe></section>
<script<?= csp_nz() ?>>(function(){var f=document.getElementById('lf');window.addEventListener('message',function(e){if(e.source!==f.contentWindow||e.origin!==location.origin||!e.data)return;var h=+e.data.aipushFormH;if(h>100&&h<20000)f.style.height=Math.ceil(h)+'px';if(e.data.aipushLead)setTimeout(function(){document.getElementById('form').scrollIntoView({block:'start'});},60);});})();</script>
<?php elseif (!$waUrl || $pick !== ''): ?><p class="sub" style="text-align:center;margin-top:24px"><?= e(t('التسجيل مغلق حاليًا.')) ?></p><?php endif; ?>
</div>
</main></body></html>
<?php exit;
