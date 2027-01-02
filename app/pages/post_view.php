<?php
/** صفحة عامة: معاينة منشور للعميل من رابط. تعرض اللقطة المحفوظة فقط، ولا تنشر ولا تعدّل شيئًا */
$tok = in_str($_GET, 't', 80);
header('X-Robots-Tag: noindex, nofollow'); header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
$l = ppv_get($tok); $s = $l ? json_decode((string)$l['snap'], true) : null;
if (!is_array($s)) { if (throttle_count('ppv', client_ip(), 15) >= 30) { header('Retry-After: 900'); media_msg_page(429, t('محاولات كثيرة. حاول بعد 15 دقيقة.')); } throttle_hit('ppv', client_ip()); media_msg_page(404, t('هذا الرابط غير موجود أو انتهت صلاحيته. اطلب رابطًا جديدًا ممن أرسله.')); }
$s = cwz_live($l, $s);
if (empty($_COOKIE['lang'])) $_COOKIE['lang'] = preg_match_all('/[\x{0600}-\x{06FF}]/u', $ppx = (string)($s['x'] ?? '') . ' ' . implode(' ', array_map(fn($g) => (string)$g['x'], (array)($s['g'] ?? [])))) >= preg_match_all('/[a-z]/i', $ppx) ? 'ar' : 'en'; // أول زيارة: لغة الصفحة من لغة المحتوى
if (isset($_GET['m'])) { // الوسائط عبر الرمز وبترتيبها في هذا المنشور وحده، فتتوقف مع الرابط
    $i = in_str($_GET, 'm', 5); $own = ctype_digit($i) && !empty($s['m'][(int)$i]['id']); $u = $own ? 'x' : (preg_match('/^a(\d{1,2})$/', $i, $x) ? (string)($s['p'][(int)$x[1]]['i'] ?? '') : (ctype_digit($i) ? (string)($s['m'][(int)$i]['u'] ?? '') : '')); if ($u === '') { http_response_code(404); exit; }
    $r = ctype_digit($i) && ($mid = (int)($s['m'][(int)$i]['id'] ?? 0) ?: media_by_public((int)$l['workspace_id'], $u)) ? media_get((int)$l['workspace_id'], $mid) : null; if ($r && !empty($r['deleted_at'])) $r = null; // نُقل إلى السلة
    if ($r && is_file($f = media_file_path((int)$l['workspace_id'], $r)) && preg_match('~^(image/(jpeg|png|gif|webp)|video/|application/pdf)~', (string)$r['mime'])) media_send($f, $r, false, false, 300);
    if ($own) { http_response_code(404); exit; } // ملف حُذف من المكتبة
    if (ctype_digit($i) && $s['m'][(int)$i]['t'] !== 'image') { header('Location: ' . $u, true, 302); exit; } // فيديو ليس في مكتبتنا: من خدمة النشر مباشرة
    session_write_close(); $g = safe_fetch($u, ['file' => true, 'max' => 20 * 1048576, 'timeout' => 20, 'ua' => 'Mozilla/5.0 (compatible; media-fetch)']); $f = $g['file'] ?? ''; $mt = $f !== '' ? (string)(new finfo(FILEINFO_MIME_TYPE))->file($f) : '';
    if (!in_array($mt, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) { if ($f !== '') @unlink($f); http_response_code(404); exit; }
    header('Content-Type: ' . $mt); header('Content-Length: ' . filesize($f)); header('Cache-Control: private, max-age=300'); readfile($f); @unlink($f); exit;
}
pref_here('post_view', ['t' => $tok]); $mu = fn($i) => url('post_view', ['t' => $tok, 'm' => $i]);
if (empty($_SESSION['ppv_seen'][$l['id']]) && !preg_match('~bot|crawl|spider|preview|whatsapp|facebookexternalhit|telegram|slack|skype|teams|discord|curl|python|headless~i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) { // زيارات معاينة الروابط لا تُحسب
    $_SESSION['ppv_seen'][$l['id']] = 1; db()->prepare('UPDATE post_links SET views = views + 1 WHERE id = ?')->execute([$l['id']]); }
$ft = function (string $x, bool $wd) use ($s): string { try { $d = new DateTime($x); $d->setTimezone(new DateTimeZone((string)($s['tz'] ?? 'UTC'))); return ($wd ? weekday_name((int)$d->format('w')) . ' ' : '') . $d->format('d/m/Y h:i ') . ($d->format('A') === 'AM' ? t('ص') : t('م')); } catch (Throwable $e) { return ''; } }; // توقيت الشركة صاحبة المنشور
$at = !empty($s['at']) ? $ft((string)$s['at'], true) : '';
$v = []; foreach ((array)$s['p'] as $xi => $x) { $tx = $x['c'] !== '' ? $x['c'] : (string)$s['x']; $k = md5($tx); $v[$k] = $v[$k] ?? ['x' => $tx, 'p' => []]; $v[$k]['p'][] = [$x['p'], $x['n'], $x['i'] !== '' ? 'a' . $xi : '']; } if (!$v) $v[] = ['x' => (string)$s['x'], 'p' => []]; // المنصات ذات النص الواحد في بطاقة واحدة
$pn = is_array($s['g'] ?? null); if ($pn) { $v = []; foreach ($s['g'] as $x) $v[] = ['x' => (string)$x['x'], 's' => (string)$x['s'], 'ig' => (string)($x['ig'] ?? ''), 'h' => t('المنشور %s', (int)$x['n']), 'm' => array_map('intval', (array)$x['m']), 'p' => []]; } // خطة محتوى كاملة
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; media-src 'self' https:; font-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-" . csp_nonce() . "'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
?><!doctype html>
<?= html_open() ?>
<head><meta name="robots" content="noindex,nofollow">
<?php page_head(t('معاينة منشور') . ' · ' . $l['ws_name']); ?>
<style>.ppv-s{display:flex;align-items:flex-start;overflow-x:auto;scroll-snap-type:x mandatory}.ppv-s figure{position:relative;flex:0 0 92%;margin:0;padding-inline-end:6px;scroll-snap-align:start}.ppv-s figure:last-child{flex-basis:100%;padding:0}.ppv-s figcaption{text-align:center;font-size:.75rem;padding:.5rem}</style>
</head>
<body class="font-sans bg-ink-50 min-h-screen">
  <main class="max-w-2xl mx-auto px-4 py-6">
    <header class="flex flex-wrap items-start justify-between gap-3 mb-5"><div class="min-w-0"><h1 class="text-xl font-bold text-ink-900"><?= e($pn ? t('معاينة المنشورات') : t('معاينة منشور')) ?></h1><p class="text-sm text-ink-600 mt-1"><bdi><?= e($l['ws_name']) ?></bdi><?php if ($at !== ''): ?> · <?= e(t('موعد النشر المقرر:')) ?> <bdi><?= e($at) ?></bdi><?php endif; ?></p></div><div class="flex items-center gap-2 shrink-0"><?= pref_switch('post_view', ['t' => $tok]) ?></div></header>
    <?php if ($pn && !$v): ?><div class="card p-6 text-center text-ink-700" role="status"><?= e(t('لا توجد منشورات متاحة في هذا الرابط الآن. اطلب رابطًا جديدًا ممن أرسله.')) ?></div><?php endif; foreach ($v as $c): ?>
    <article class="card p-0 overflow-hidden mb-5">
      <div class="flex flex-wrap items-center gap-2 px-4 py-3 border-b border-ink-100"><?php if (!$c['p']): ?><b class="text-ink-900" dir="auto"><?= e($c['h'] ?? $l['ws_name']) ?></b><?php endif; foreach ($c['p'] as [$pf, $an, $ai]): ?><span class="inline-flex items-center gap-1.5 text-xs text-ink-800 bg-ink-100 rounded-lg px-2 py-1"><?php if ($ai !== ''): ?><img src="<?= e($mu($ai)) ?>" alt="" class="w-6 h-6 rounded-full object-cover" data-ux-err="rm"><?php endif; ?><?= platform_icon((string)$pf, 'w-3.5 h-3.5') ?><bdi><?= e($an !== '' ? $an : platform_label((string)$pf)) ?></bdi></span><?php endforeach; ?></div>
      <?php if (trim($c['x']) !== ''): ?><p class="px-4 py-3 text-ink-900 leading-relaxed" style="white-space:pre-wrap;overflow-wrap:anywhere" dir="auto"><?= e($c['x']) ?></p><?php endif; ?>
      <?php if (trim($c['ig'] ?? '') !== ''): ?><div class="px-4 py-3 border-t border-ink-100"><b class="inline-flex items-center gap-1.5 text-sm text-ink-800"><?= platform_icon('instagram', 'w-3.5 h-3.5') ?><?= e(t('نص إنستغرام')) ?></b><p class="mt-1 text-ink-900 leading-relaxed" style="white-space:pre-wrap;overflow-wrap:anywhere" dir="auto"><?= e($c['ig']) ?></p></div><?php endif; ?>
      <?php $ms = isset($c['m']) ? array_intersect_key((array)$s['m'], array_flip($c['m'])) : (array)$s['m']; $sw = count($ms) > 1 && !array_filter($ms, fn($m) => $m['t'] !== 'image'); if ($sw): ?><div class="ppv-s" tabindex="0" role="group" aria-label="<?= e(t('الشرائح')) ?>"><?php endif; $no = 0; foreach ($ms as $mi => $m): $no++; if ($m['t'] === 'video'): ?><video src="<?= e($mu($mi)) ?>" controls preload="metadata" playsinline class="w-full bg-black" style="max-height:80vh"></video>
      <?php elseif ($m['t'] === 'document'): ?><p class="px-4 py-3"><a class="link" href="<?= e($mu($mi)) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('فتح الملف المرفق')) ?></a></p>
      <?php else: if ($sw): ?><figure><?php endif; ?><img src="<?= e($mu($mi)) ?>" alt="" class="w-full bg-ink-100" loading="lazy" referrerpolicy="no-referrer"><?php if ($sw): ?><figcaption dir="ltr"><?= $no ?> / <?= count($ms) ?></figcaption></figure><?php endif; endif; endforeach; if ($sw): ?></div><?php endif; ?>
    </article>
    <?php endforeach; ?>
    <p class="text-xs text-ink-500 text-center"><?= e(t('هذه نسخة للاطلاع حُفظت يوم %s، ولا تتغير بتعديل المنشور بعدها. قد يختلف الشكل قليلًا على كل منصة.', "\u{2068}" . $ft((string)$l['snap_at'], false) . "\u{2069}")) ?></p>
  </main>
</body></html>
<?php exit;
