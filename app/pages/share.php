<?php
/** صفحة عامة لفولدر متشارك برابط (من غير تسجيل دخول): عرض + تحميل. التوكن 40 حرف عشوائي وليه تاريخ انتهاء */
$tok = (string)($_GET['t'] ?? '');
$sh = media_share_get($tok);
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
if (!$sh) media_msg_page(404, t('الرابط ده مش موجود أو انتهت صلاحيته.'));
$wid = (int)$sh['workspace_id']; if (ws_closed($wid)) media_msg_page(410, t('هذا الرابط لم يعد متاحًا.')); /* الشركة اتحذفت */ $base = (string)$sh['folder'];
$inShare = function (array $r) use ($base) { return empty($r['deleted_at']) && ($base === '' || $r['folder'] === $base || strpos((string)$r['folder'], $base . '/') === 0); };

// ملف واحد
if (isset($_GET['file'])) {
    $r = media_get($wid, (int)$_GET['file']);
    if (!$r || !$inShare($r)) { http_response_code(404); exit; }
    $p = isset($_GET['thumb']) ? media_thumb_path($wid, $r) : media_file_path($wid, $r);
    if (!is_file($p)) { http_response_code(404); exit; }
    $doc = media_kind($r['mime']) === 'doc' && $r['mime'] !== 'application/pdf';
    if ($doc && !$sh['allow_download']) media_msg_page(403, t('صاحب الرابط أتاح العرض فقط، وهذا النوع من الملفات لا يُعرض في المتصفح.'));
    media_send($p, $r, isset($_GET['thumb']), isset($_GET['dl']) && $sh['allow_download'], 3600);
}

$where = "workspace_id = ? AND deleted_at IS NULL AND (? = '' OR BINARY folder = ? OR BINARY folder LIKE ?)"; $args = [$wid, $base, $base, addcslashes((string)$base, '%_\\') . '/%']; // _ و % في الاسم مايبقوش wildcard
$st = db()->prepare("SELECT COUNT(*) n, COALESCE(SUM(size),0) s FROM media_files WHERE $where"); $st->execute($args); $sum = $st->fetch(); $total = (int)$sum['n'];
$zipMax = 2048 * 1048576; $canZip = $sh['allow_download'] && $total > 0 && class_exists('ZipArchive') && (int)$sum['s'] <= $zipMax;

// الكل كـ ZIP: يُفحص الحجم قبل البدء، ولا يُرسل ملف ناقص بصمت
if (isset($_GET['zip'])) {
    if (!$sh['allow_download']) media_msg_page(403, t('صاحب الرابط أتاح العرض فقط.'));
    if ((int)$sum['s'] > $zipMax) media_msg_page(422, t('حجم الملفات %s، والحد الأقصى للتحميل دفعة واحدة %s. نزّلها على دفعات أصغر.', media_fmt_size((int)$sum['s']), media_fmt_size($zipMax)));
    $st = db()->prepare("SELECT * FROM media_files WHERE $where ORDER BY folder, id"); $st->execute($args);
    $plan = media_zip_plan($wid, $st->fetchAll(), $zipMax, $base); if ($plan['error'] !== '') media_msg_page(422, $plan['error']);
    media_zip_send($plan, $base !== '' ? (trim((string)preg_replace('/[^\w\-]+/', '_', basename($base)), '_') ?: 'files') : 'files');
}
$per = 200; $pages = max(1, (int)ceil($total / $per)); $pn = max(1, min($pages, (int)($_GET['pn'] ?? 1)));
$st = db()->prepare("SELECT * FROM media_files WHERE $where ORDER BY folder, created_at DESC, id DESC LIMIT $per OFFSET " . (($pn - 1) * $per)); $st->execute($args);
$files = $st->fetchAll();
if (empty($_SESSION['share_seen'][$sh['id']])) { $_SESSION['share_seen'][$sh['id']] = 1; db()->prepare('UPDATE media_shares SET views = views + 1 WHERE id = ?')->execute([$sh['id']]); }

$wsName = (string)(db()->query('SELECT name FROM workspaces WHERE id = ' . $wid)->fetchColumn() ?: '');
$title = $base !== '' ? basename($base) : t('ملفات مشتركة');
$u = function (array $q) use ($tok) { return url('share', ['t' => $tok] + $q); };
$groups = []; foreach ($files as $r) { $rel = $base !== '' ? ltrim(substr((string)$r['folder'], strlen($base)), '/') : (string)$r['folder']; $groups[$rel][] = $r; }
?><!doctype html>
<?= html_open() ?>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
<title><?= e($title . ' · ' . $wsName) ?></title>
<link rel="stylesheet" href="assets/app.css?v=<?= asset_v('assets/app.css') ?>">
<style>:root{--ink-50:245 247 251;--ink-100:237 241 248;--ink-200:221 227 238;--ink-300:195 205 223;--ink-400:138 151 176;--ink-500:95 109 136;--ink-600:69 82 109;--ink-700:49 61 87;--ink-800:29 40 66;--ink-900:13 22 48;--brand-50:238 244 255;--brand-100:219 231 255;--brand-500:59 111 240;--brand-600:37 87 224;--brand-700:29 69 189;--cyan-600:8 145 178;--surface:255 255 255}</style>
<link href="https://fonts.googleapis.com/css2?family=Alexandria:wght@300;400;600&display=swap" rel="stylesheet">
</head>
<body class="bg-ink-50 min-h-screen">
  <header class="bg-white border-b border-ink-200">
    <div class="max-w-6xl mx-auto px-4 py-4 flex flex-wrap items-center gap-3">
      <span class="w-10 h-10 rounded-xl bg-gradient-to-l from-brand-600 to-cyan-600 grid place-items-center text-white text-lg"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6a1 1 0 011-1h5l2 2h9a1 1 0 011 1v10a1 1 0 01-1 1H4a1 1 0 01-1-1z"/></svg></span>
      <div class="min-w-0 flex-1"><h1 class="font-semibold text-ink-900 truncate"><?= e($title) ?></h1><p class="text-xs text-ink-500"><?= e(t('من %s · %s ملف', $wsName, $total)) ?><?php if ($sh['expires_at']): ?> · <?= e(t('الرابط صالح لحد %s', fmt_date($sh['expires_at'], 'd/m/Y'))) ?><?php endif; ?></p></div>
      <?php if ($canZip): ?><a href="<?= e($u(['zip' => 1])) ?>" class="btn-primary text-sm">⤓ <?= e(t('تحميل الكل (ZIP)')) ?></a><?php endif; ?>
    </div>
  </header>
  <main class="max-w-6xl mx-auto px-4 py-6 space-y-8">
    <?php if (!$files): ?><p class="text-center text-ink-500 py-20"><?= e(t('الفولدر ده فاضي.')) ?></p><?php endif; ?>
    <?php foreach ($groups as $rel => $list): ?>
      <section>
        <?php if ($rel !== ''): ?><h2 class="text-sm font-semibold text-ink-700 mb-3"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6a1 1 0 011-1h5l2 2h9a1 1 0 011 1v10a1 1 0 01-1 1H4a1 1 0 01-1-1z"/></svg> <?= e($rel) ?></h2><?php endif; ?>
        <div class="grid gap-3 grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
          <?php foreach ($list as $r): $k = media_kind($r['mime']); ?>
            <figure class="card overflow-hidden group">
              <a href="<?= e($u(['file' => $r['id']])) ?>" target="_blank" rel="noopener" aria-label="<?= e($r['name']) ?>" class="block aspect-square bg-ink-100 grid place-items-center overflow-hidden">
                <?php if ($k === 'image'): ?><img src="<?= e($u(['file' => $r['id'], 'thumb' => 1])) ?>" alt="<?= e($r['name']) ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition">
                <?php elseif ($k === 'video'): ?><video src="<?= e($u(['file' => $r['id']])) ?>#t=0.5" preload="metadata" muted class="w-full h-full object-cover"></video>
                <?php else: ?><span class="text-ink-400 text-center"><svg class="w-10 h-10 inline-block shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h6M9 17h6"/></svg><b class="block text-xs mt-1" dir="ltr"><?= e(strtoupper(pathinfo((string)$r['name'], PATHINFO_EXTENSION))) ?></b></span><?php endif; ?>
              </a>
              <figcaption class="p-2.5 flex items-center gap-2 text-xs"><span class="flex-1 truncate text-ink-800" title="<?= e($r['name']) ?>"><?= e($r['name']) ?></span><span class="text-ink-400" dir="ltr"><?= e(media_fmt_size((int)$r['size'])) ?></span>
                <?php if ($sh['allow_download']): ?><a href="<?= e($u(['file' => $r['id'], 'dl' => 1])) ?>" class="text-brand-700 hover:underline min-w-[28px] min-h-[28px] grid place-items-center" aria-label="<?= e(t('تحميل') . ' ' . $r['name']) ?>">⤓</a><?php endif; ?></figcaption>
            </figure>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
    <?php if ($pages > 1): ?><nav class="flex items-center justify-center gap-3 text-sm" aria-label="<?= e(t('صفحات الملفات')) ?>">
      <?php if ($pn > 1): ?><a class="btn-ghost" href="<?= e($u(['pn' => $pn - 1])) ?>"><?= e(t('السابق')) ?></a><?php endif; ?><span class="text-ink-600"><?= e(t('صفحة %s من %s', $pn, $pages)) ?></span>
      <?php if ($pn < $pages): ?><a class="btn-ghost" href="<?= e($u(['pn' => $pn + 1])) ?>"><?= e(t('التالي')) ?></a><?php endif; ?></nav><?php endif; ?>
  </main>
</body></html>
<?php exit;
