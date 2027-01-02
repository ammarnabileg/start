<?php
/** صفحة عامة لفولدر متشارك برابط (من غير تسجيل دخول): عرض + تحميل. التوكن 40 حرف عشوائي وليه تاريخ انتهاء */
$tok = in_str($_GET, 't', 80); // التخمين بلا جدوى (40 حرفًا)، ومع ذلك نوقف من يجرّب كثيرًا
if (throttle_count('sh', client_ip(), 15) >= 30) { header('Retry-After: 900'); media_msg_page(429, t('محاولات كثيرة. حاول بعد 15 دقيقة.')); }
$sh = media_share_get($tok);
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
if (!$sh) { throttle_hit('sh', client_ip()); media_msg_page(404, t('هذا الرابط غير موجود أو انتهت صلاحيته. اطلب رابطًا جديدًا ممن أرسله.')); }
pref_here('share', ['t' => $tok]);
$wid = (int)$sh['workspace_id']; $wst = db()->prepare('SELECT name, status FROM workspaces WHERE id = ?'); $wst->execute([$wid]); $wsRow = $wst->fetch(); if (ws_closed($wid) || !$wsRow || ($wsRow['status'] ?? 'active') !== 'active') media_msg_page(410, t('هذا الرابط لم يعد متاحًا.')); /* الشركة محذوفة أو موقوفة */ $base = (string)$sh['folder'];
$only = $base === MEDIA_SHARE_FILES ? array_map('intval', array_filter(explode(',', (string)($sh['files'] ?? '')))) : null;
$inShare = function (array $r) use ($base, $only) { if ($only !== null) return empty($r['deleted_at']) && in_array((int)$r['id'], $only, true); return empty($r['deleted_at']) && ($base === '' || $r['folder'] === $base || strpos((string)$r['folder'], $base . '/') === 0); };

// ملف واحد
if (isset($_GET['file'])) {
    $r = media_get($wid, (int)in_str($_GET, 'file', 12));
    if (!$r || !$inShare($r)) media_msg_page(404, t('هذا الملف لم يعد متاحًا في الرابط.'));
    $p = isset($_GET['thumb']) ? media_thumb_path($wid, $r) : (!$sh['allow_download'] ? media_view_path($wid, $r) : media_clean_path($wid, $r));
    if (!is_file($p)) media_msg_page(404, t('هذا الملف لم يعد متاحًا في الرابط.'));
    $doc = media_kind($r['mime']) === 'doc' && $r['mime'] !== 'application/pdf';
    if ($doc && !$sh['allow_download']) media_msg_page(403, t('صاحب الرابط أتاح العرض فقط، وهذا النوع من الملفات لا يُعرض في المتصفح.'));
    if (!preg_match('~^(image/(jpeg|png|gif|webp)|video/|audio/|application/pdf)~', (string)$r['mime'])) header("Content-Security-Policy: default-src 'none'; sandbox"); // SVG وغيره قد يحمل سكربت
    media_send($p, $r, isset($_GET['thumb']), isset($_GET['dl']) && $sh['allow_download'], 300); // مدة قصيرة: إلغاء الرابط يسري بسرعة
}

$where = "workspace_id = ? AND deleted_at IS NULL AND (? = '' OR BINARY folder = ? OR BINARY folder LIKE ?)"; $args = [$wid, $base, $base, addcslashes((string)$base, '%_\\') . '/%']; // _ و % في الاسم مايبقوش wildcard
if ($only !== null) { $where = 'workspace_id = ? AND deleted_at IS NULL AND id IN (' . implode(',', $only ?: [0]) . ')'; $args = [$wid]; $base = ''; }
$q = trim(in_str($_GET, 'q', 80)); $aw = $where; $aa = $args; if ($q !== '' && !isset($_GET['zip'])) { $sw = []; media_q($q, $sw, $args, ['name']); $where .= ' AND ' . $sw[0]; }
$pick = array_slice(array_filter(array_map('intval', explode(',', in_str($_GET, 'ids', 3000)))), 0, 300); if ($pick && isset($_GET['zip'])) $where .= ' AND id IN (' . implode(',', $pick) . ')'; // ملفات مختارة، من داخل الرابط نفسه فقط
$st = db()->prepare("SELECT COUNT(*) n, COALESCE(SUM(size),0) s FROM media_files WHERE $where"); $st->execute($args); $sum = $st->fetch(); $total = (int)$sum['n'];
$zipMax = 2048 * 1048576; $canZip = $sh['allow_download'] && $total > 0 && class_exists('ZipArchive') && (int)$sum['s'] <= $zipMax;

// الكل كـ ZIP: يُفحص الحجم قبل البدء، ولا يُرسل ملف ناقص بصمت
if (isset($_GET['zip'])) {
    if (!$sh['allow_download']) media_msg_page(403, t('صاحب الرابط أتاح العرض فقط.'));
    if (throttle_count('zip', client_ip(), 60) >= 10) media_msg_page(429, t('محاولات كثيرة. حاول بعد ساعة.')); throttle_hit('zip', client_ip());
    if ((int)$sum['s'] > $zipMax) media_msg_page(422, t('حجم الملفات %s، والحد الأقصى للتحميل دفعة واحدة %s. نزّلها على دفعات أصغر.', media_fmt_size((int)$sum['s']), media_fmt_size($zipMax)));
    $st = db()->prepare("SELECT * FROM media_files WHERE $where ORDER BY folder, id"); $st->execute($args);
    $plan = media_zip_plan($wid, $st->fetchAll(), $zipMax, $base, true); if ($plan['error'] !== '') media_msg_page(422, $plan['error']);
    try { db()->prepare("INSERT INTO activity_log (user_id, workspace_id, action, details) VALUES (NULL, ?, 'media.share_zip', ?)")->execute([$wid, note_list([$base !== '' ? note_raw($base) : note('ملفات مشتركة'), ': ' . count($plan['files'])], '')]); } catch (Throwable $e) { error_log('share zip log: ' . $e->getMessage()); }
    media_zip_send($plan, $base !== '' ? (trim((string)preg_replace('/[^\w\-]+/', '_', basename($base)), '_') ?: 'files') : 'files');
}
$per = 60; $pages = max(1, (int)ceil($total / $per)); $pn = max(1, min($pages, (int)in_str($_GET, 'pn', 6)));
$st = db()->prepare("SELECT * FROM media_files WHERE $where ORDER BY folder, created_at DESC, id DESC LIMIT $per OFFSET " . (($pn - 1) * $per)); $st->execute($args);
$files = $st->fetchAll(); $all = $total; if ($q !== '') { $st = db()->prepare("SELECT COUNT(*) FROM media_files WHERE $aw"); $st->execute($aa); $all = (int)$st->fetchColumn(); }
// زائر حقيقي مرة واحدة: معاينات الروابط (واتساب وغيره) وأعضاء الشركة لا يُحسبون
$ua = (string)($_SERVER['HTTP_USER_AGENT'] ?? ''); $bot = $ua === '' || stripos((string)($_SERVER['HTTP_SEC_PURPOSE'] ?? $_SERVER['HTTP_PURPOSE'] ?? ''), 'prefetch') !== false || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|whatsapp|telegram|headless|curl|wget|python|monitor/i', $ua);
if (!$bot && !ql_member($wid) && empty($_SESSION['share_seen'][$sh['id']])) { $_SESSION['share_seen'][$sh['id']] = 1; db()->prepare('UPDATE media_shares SET views = views + 1 WHERE id = ?')->execute([$sh['id']]); }

$wsName = (string)$wsRow['name'];
$title = $base !== '' ? basename($base) : t('ملفات مشتركة');
$u = function (array $q) use ($tok) { return url('share', ['t' => $tok] + $q); };
$groups = []; foreach ($files as $r) { $rel = $only !== null ? '' : ($base !== '' ? ltrim(substr((string)$r['folder'], strlen($base)), '/') : (string)$r['folder']); $groups[$rel][] = $r; }
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-" . csp_nonce() . "'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
?><!doctype html>
<?= html_open() ?>
<head><meta name="robots" content="noindex,nofollow">
<?php page_head($title . ' · ' . $wsName); ?>
<meta property="og:type" content="website"><meta property="og:title" content="<?= e($title) ?>"><meta property="og:site_name" content="<?= e($wsName) ?>"><meta property="og:description" content="<?= e(t('ملفات من %s', $wsName)) ?>">
<link rel="stylesheet" href="<?= e(base_url() . '/assets/share.css?v=' . asset_v('assets/share.css')) ?>">
</head>
<body class="font-sans bg-ink-50 min-h-screen">
  <main class="max-w-6xl mx-auto px-4 py-6">
    <header class="ui-head sh-hd"><?= pub_logo($wid, $wsName) ?><div class="min-w-0 flex-1"><h1 class="break-words" dir="auto"><?= e($title) ?></h1><p><?= e(t('من %s · عدد الملفات: %s · %s', $wsName, $total, "\u{2068}" . ($total ? media_fmt_size((int)$sum['s']) : '0 KB') . "\u{2069}")) ?><?php if ($sh['expires_at']): ?> · <?= e(t('الرابط صالح حتى %s', fmt_date($sh['expires_at'] . 'Z', 'd/m/Y'))) ?><?php endif; ?></p></div>
      <div class="flex items-center gap-2"><?= pref_switch('share', ['t' => $tok]) ?><?php if ($canZip && $q === ''): ?><a href="<?= e($u(['zip' => 1])) ?>" class="btn-primary"><?= ui_icon('download', 'w-4 h-4') ?> <?= e(t('تحميل الكل (ZIP)')) ?></a><?php endif; ?></div></header>
    <?php if ($all > 12 || $q !== ''): ?><form class="sh-find" method="get" action="<?= e(url('share')) ?>" role="search"><input type="hidden" name="p" value="share"><input type="hidden" name="t" value="<?= e($tok) ?>"><input type="search" name="q" value="<?= e($q) ?>" class="input" placeholder="<?= e(t('ابحث باسم الملف')) ?>" aria-label="<?= e(t('ابحث باسم الملف')) ?>"><button class="btn-ghost"><?= e(t('بحث')) ?></button><?php if ($q !== ''): ?><a class="btn-ghost" href="<?= e($u([])) ?>"><?= e(t('كل الملفات')) ?></a><?php endif; ?></form><?php endif; ?>
    <?php if ($sh['allow_download'] && !$canZip && $total): ?><p class="text-sm text-ink-600 mb-4"><?= e(t('حجم الملفات أكبر من أن يُحمّل دفعة واحدة. اختر ملفات الصفحة وحمّلها على دفعات.')) ?></p><?php endif; ?>
    <?php if (!$files && $q !== '') echo '<div class="card">' . ui_empty(t('لا يوجد ملف بهذا الاسم'), t('جرّب جزءًا من الاسم.'), 'search') . '</div>'; elseif (!$files) echo '<div class="card">' . ui_empty(t('لا توجد ملفات في هذا المجلد'), t('قد يكون صاحب الرابط نقلها أو حذفها.'), 'folder') . '</div>'; ?>
    <?php foreach ($groups as $rel => $list): ?>
      <section class="mb-8">
        <?php if ($rel !== '' || count($groups) > 1): ?><h2 class="font-semibold text-ink-800 mb-3 flex items-center gap-2"><?= ui_icon('folder', 'w-4 h-4') ?> <span dir="auto"><?= e($rel !== '' ? $rel : t('المجلد الرئيسي')) ?></span></h2><?php endif; ?>
        <ul class="sh-g">
          <?php foreach ($list as $r): $k = media_kind($r['mime']); $view = in_array($k, ['image', 'video'], true); $see = $k !== 'doc' || $r['mime'] === 'application/pdf'; $dl = (bool)$sh['allow_download'];
            $box = 'block aspect-square bg-ink-100 grid place-items-center overflow-hidden'; ?>
            <li class="card overflow-hidden sh-li"><?php if ($dl): ?><label class="sh-ck"><input type="checkbox" value="<?= (int)$r['id'] ?>" data-s="<?= (int)$r['size'] ?>" aria-label="<?= e(t('اختيار %s', $r['name'])) ?>"></label><?php endif; ?>
              <?php if ($see || $dl): ?><a href="<?= e($u(['file' => $r['id']] + ($see ? [] : ['dl' => 1]))) ?>" <?= $see ? 'target="_blank" rel="noopener"' : '' ?> aria-label="<?= e($see ? t('فتح %s', $r['name']) : t('تحميل %s', $r['name'])) ?>" class="<?= $box ?> sh-box"<?= $view ? ' data-v="' . $k . '" data-n="' . e($r['name']) . '"' . ($dl ? ' data-dl="' . e($u(['file' => $r['id'], 'dl' => 1])) . '"' : '') : '' ?>><?php else: ?><span class="<?= $box ?>"><?php endif; ?>
                <?php if ($k === 'image'): ?><img src="<?= e($u(['file' => $r['id'], 'thumb' => 1])) ?>" alt="" loading="lazy" class="w-full h-full object-cover">
                <?php elseif ($k === 'video'): ?><video data-src="<?= e($u(['file' => $r['id']])) ?>#t=0.5" preload="none" muted playsinline class="w-full h-full object-cover" aria-hidden="true"></video><span class="sh-play" aria-hidden="true"></span><bdi class="sh-dur" hidden></bdi>
                <?php else: ?><span class="text-ink-500 text-center"><?= ui_icon('file', 'w-10 h-10') ?><b class="block text-xs mt-1" dir="ltr"><?= e(strtoupper(pathinfo((string)$r['name'], PATHINFO_EXTENSION))) ?></b></span><?php endif; ?>
              <?= $see || $dl ? '</a>' : '</span>' ?>
              <div class="p-2.5 flex items-center gap-2 text-xs"><span class="flex-1 min-w-0"><span class="sh-nm text-ink-800" title="<?= e($r['name']) ?>" dir="auto"><?= e($r['name']) ?></span><bdi class="text-ink-500"><?= e(media_fmt_size((int)$r['size'])) ?></bdi><?= !$see && !$dl ? '<span class="block text-ink-500">' . e(t('لا يُعرض في المتصفح')) . '</span>' : '' ?></span>
                <?php if ($dl): ?><a href="<?= e($u(['file' => $r['id'], 'dl' => 1])) ?>" class="text-brand-700 grid place-items-center" style="min-width:36px;min-height:36px" aria-label="<?= e(t('تحميل %s', $r['name'])) ?>"><?= ui_icon('download', 'w-4 h-4') ?></a><?php endif; ?></div>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endforeach; ?>
    <?= pager_html('share', ['t' => $tok] + ($q !== '' ? ['q' => $q] : []), $pn, $pages, 'pn') ?>
  </main>
  <?php if ($sh['allow_download'] && class_exists('ZipArchive')): ?><div class="sh-bar" id="sh-bar" hidden data-u="<?= e($u(['zip' => 1])) ?>" data-max="<?= $zipMax ?>"><span id="sh-n" role="status"></span><button type="button" class="btn-ghost" id="sh-all"><?= e(t('تحديد كل ملفات الصفحة')) ?></button><button type="button" class="btn-ghost" id="sh-x"><?= e(t('إلغاء التحديد')) ?></button><button type="button" class="btn-primary" id="sh-go"><?= e(t('تحميل المحدد')) ?></button></div><?php endif; ?>
  <dialog id="sh-dlg" class="sh-dlg" aria-label="<?= e(t('عارض الملفات')) ?>"><div class="sh-top"><b id="sh-t" dir="auto"></b><span id="sh-c" dir="ltr"></span><a id="sh-d" hidden><?= e(t('تحميل')) ?></a><button type="button" id="sh-cl" aria-label="<?= e(t('إغلاق')) ?>">✕</button></div><button type="button" class="sh-ar sh-p" aria-label="<?= e(t('السابق')) ?>"></button><div id="sh-m"></div><button type="button" class="sh-ar sh-n" aria-label="<?= e(t('التالي')) ?>"></button></dialog>
  <script type="application/json" id="sh-j"><?= json_encode(['n' => t('المحدد: %s', '{n}'), 'big' => t('حجم المحدد أكبر من الحد لدفعة واحدة. ألغِ تحديد بعض الملفات.'), 'err' => t('تعذّر عرض الملف.')], JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?></script>
  <script src="<?= e(base_url() . '/assets/share.js?v=' . asset_v('assets/share.js')) ?>" defer></script>
</body></html>
<?php exit;
