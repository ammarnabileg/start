<?php
/** صفحة عامة لمنافسة واحدة. الزائر: نص البيانات ظاهر والنص الآخر مموّه ويتوجّه للتسجيل. العضو الذي لم تُفعَّل شركته: التفاصيل كاملة.
 *  النص المتموّه بيتولّد عشوائي على السيرفر — البيانات الحقيقية مش موجودة في الـ HTML أصلًا فمحدش يقدر يفكّها من الكود. */
$id = is_scalar($_GET['id'] ?? 0) ? (int)($_GET['id'] ?? 0) : 0;
if (in_array($_GET['lang'] ?? '', ['ar', 'en'], true)) $_COOKIE['lang'] = $_GET['lang']; // رابط اللغة في محركات البحث: لهذا الفتح وحده
$tu = current_user(); if ($tu || !preg_match('/googlebot|bingbot|duckduckbot|yandex|applebot|whatsapp|facebookexternalhit|linkedinbot|twitterbot|telegrambot|slackbot/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) { // من يفتح مئات المنافسات متتابعة ينسخها
    $ip = $tu ? 'u' . $tu['id'] : client_ip(); if (throttle_count('tnd', $ip, 10) >= 120) { http_response_code(429); header('Retry-After: 600'); header('Cache-Control: no-store'); echo '<!doctype html>' . html_open() . '<head>'; page_head(t('طلبات كثيرة')); echo '<meta name="robots" content="noindex"></head><body class="font-sans"><main style="max-width:32rem;margin:12vh auto;padding:0 1rem"><h1 class="sr-only">' . e(t('طلبات كثيرة')) . '</h1>' . ui_empty(t('طلبات كثيرة'), t('فتحت منافسات كثيرة في وقت قصير. حاول بعد 10 دقائق، أو أنشئ حسابًا لتتصفحها كلها.'), 'clock', '<a class="btn-primary" href="' . e(url('register')) . '">' . e(t('أنشئ حسابًا مجانيًّا')) . '</a>') . '</main></body></html>'; exit; }
    throttle_hit('tnd', $ip);
}
$st = db()->prepare('SELECT * FROM tenders WHERE id = ?'); $st->execute([$id]); $t = $st->fetch();
if (!$t) { http_response_code(404); echo '<!doctype html>' . html_open() . '<head>'; page_head(t('المنافسة غير موجودة')); echo '<meta name="robots" content="noindex"></head><body class="font-sans"><main style="max-width:32rem;margin:12vh auto;padding:0 1rem">' . '<h1 class="sr-only">' . e(t('المنافسة غير موجودة')) . '</h1>'
    . ui_empty(t('المنافسة غير موجودة'), t('ربما حُذفت أو كان الرابط غير مكتمل.'), 'search', '<a class="btn-primary" href="' . e(url('home')) . '">' . e(t('الصفحة الرئيسية')) . '</a>') . '</main></body></html>'; exit; }
$full = false; // عضو لم تُفعَّل شركته بعد، أو لا يفتح قسم المنافسات: يرى تفاصيل هذه المنافسة هنا
if (current_user()) {
    $cw = current_workspace(); $pp = $cw ? page_permission('tenders') : null;
    if ($cw && (!empty($cw['__admin_enter']) || ws_access_state($cw)['ok']) && module_enabled('tenders') && ($pp === null || can($pp))) redirect(url('tenders', ['open' => $id, 'all' => 1])); // المنافسة نفسها، لا القائمة العامة
    $full = true;
}
// وجهة ما بعد الدخول تُحفظ عند الضغط على «تسجيل الدخول» في هذه الصفحة، لا عند فتحها: تبويبان لا يختلطان
if (!$full && in_array($_GET['go'] ?? '', ['login', 'register'], true)) { $_SESSION['after_login'] = 'index.php?p=tender&id=' . $id; redirect(url($_GET['go'])); }
$goL = url('tender', ['id' => $id, 'go' => 'login']);
if (isset($_GET['img'])) { tnd_og_image($t); exit; }
if (function_exists('tndf_list')) foreach (tndf_list() as $fk => $ff) if (preg_match('/^f_(bd|ti|ct|tc|cs)_/', (string)$fk)) foreach (['agency', 'branch'] as $k) if (mb_strtolower(trim((string)$t[$k])) === mb_strtolower(trim((string)$ff['name']))) $t[$k] = ''; // اسم موقع تجميع ليس جهة
$siteName = trim((string)setting('site_name', '')) ?: (string)parse_url(base_url(), PHP_URL_HOST);
$co = strtoupper(trim((string)($t['country'] ?? 'SA'))) ?: 'SA';
$d = json_decode((string)($t['detail'] ?? ''), true) ?: []; // المحفوظ فقط: زائر أو روبوت لا يجعلنا نطلب موقع المصدر
if ($full && !$d && throttle_count('tndf', $ip, 10) < 20) { throttle_hit('tndf', $ip); session_write_close(); @set_time_limit(60); try { $d = tnd_detail($id, false); } catch (Throwable $e) { error_log('tender: ' . $e->getMessage()); } } // العضو يطلبها من المصدر مرة، ثم تُحفظ للجميع
$facts = (array)($d['facts'] ?? []);
$story = trim(implode(' ', array_map(function ($x) { return is_array($x) ? (string)end($x) : (string)$x; }, (array)($d['story'] ?? []))));
$dl = $t['deadline'] ? strtotime((string)$t['deadline']) : 0; $over = $dl && $dl <= time(); $left = !$dl ? null : ($over ? -1 : max(0, (int)round((strtotime((new DateTime('@' . $dl))->setTimezone(new DateTimeZone('Asia/Riyadh'))->format('Y-m-d')) - strtotime((new DateTime('now', new DateTimeZone('Asia/Riyadh')))->format('Y-m-d'))) / 86400)));
$lt = $left === null ? '' : ($over ? t('انتهى موعد التقديم') : ($left === 0 ? t('ينتهي اليوم') : ($left === 1 ? t('بقي يوم واحد') : ($left === 2 ? t('بقي يومان') : t($left % 100 >= 3 && $left % 100 <= 10 ? 'بقي %s أيام' : 'بقي %s يومًا', $left)))));
$ri = fn($v) => (new DateTime((string)$v))->setTimezone(new DateTimeZone('Asia/Riyadh'))->format('d/m/Y');
$nm = (string)$t['name']; $V = ['agency' => (string)$t['agency'], 'type' => (string)$t['type'], 'activity' => (string)$t['activity']]; // بالإنجليزية: الترجمة المحفوظة إن وُجدت
$F = []; $ST = []; $LK = []; // تفاصيل العضو: حقول، ونص، وروابط المصدر. لا تُبنى للزائر أصلًا
if ($full) {
    $x = (array)($d['x'] ?? []); if ($t['ref']) $F[] = [t('الرقم المرجعي'), (string)$t['ref']];
    if ($x) foreach (tdx_groups() as [, $m]) { foreach ($m as $f => $n) if (isset($x[$f]) && $f !== 'deadline') { $v = tdx_val($f, $x[$f], $x); $F[] = [$n, is_array($v) ? implode(t('، '), $v) : (string)$v]; } }
    else foreach ($facts as $f) if (is_array($f) && count($f) > 1) $F[] = [(string)$f[0], (string)$f[1]];
    if (!isset($x['price']) && $t['booklet'] !== null) $F[] = [t('قيمة الكراسة'), tdx_val('price', (string)$t['booklet'], ['cur' => tnd_co_cur($co)])];
    if (!isset($x['inq_to']) && $t['inquiry_at']) $F[] = [t('آخر موعد للاستفسارات'), $ri($t['inquiry_at'])];
    $F = array_values(array_filter($F, fn($f) => trim($f[1]) !== ''));
    foreach ((array)($d['story'] ?? []) as $z) if (is_array($z) && trim((string)($z[1] ?? '')) !== '') $ST[] = [$z[0] === 'h2' ? 'h2' : 'p', (string)$z[1]];
    if (($u = tnd_src_url($t)) !== '') $LK[$u] = tnd_src_name($t);
    foreach ((array)($d['sources'] ?? []) as $z) if (is_array($z) && ($u = tnd_http((string)($z[1] ?? ''))) !== '' && !isset($LK[$u])) $LK[$u] = (string)$z[0];
    if (lang() === 'en') { $m = tnl_get(array_merge(array_column($F, 0), array_column($F, 1), array_column($ST, 1))); foreach ($F as $i => $f) $F[$i] = [$m[$f[0]] ?? $f[0], $m[$f[1]] ?? $f[1]]; foreach ($ST as $i => $z) $ST[$i][1] = $m[$z[1]] ?? $z[1]; }
}
if (lang() === 'en') { $m = tnl_get(array_merge([$nm], array_values($V))); $nm = $m[$nm] ?? $nm; foreach ($V as $k => $v) $V[$k] = $m[$v] ?? $v; }
$base = site_base() ?: base_url(); $self = clean_url($base . '/' . url('tender', ['id' => $id]));
$fake = function (int $len) { $w = lang() === 'en' ? ['project', 'supply', 'entity', 'delivery', 'works', 'services', 'phase', 'contract', 'scope', 'warranty', 'site'] : ['المشروع', 'توريد', 'الجهة', 'تنفيذ', 'أعمال', 'الخدمات', 'المرحلة', 'العقد', 'المواصفات', 'التسليم', 'الضمان', 'الكميات', 'الموقع', 'التشغيل', 'الصيانة']; $o = ''; while (mb_strlen($o) < $len) $o .= $w[random_int(0, count($w) - 1)] . ' '; return trim($o); };
$reg = url('tender', ['id' => $id, 'go' => 'register']); $sepL = strpos($self, '?') === false ? '?' : '&'; $desc = mb_substr(($V['agency'] ? $V['agency'] . ' · ' : '') . $nm . ($lt !== '' ? ' · ' . $lt : ''), 0, 155);
$wa = 'https://wa.me/?text=' . rawurlencode($nm . "\n" . $self);
$li = 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode($self);
$xx = 'https://x.com/intent/post?text=' . rawurlencode($nm) . '&url=' . rawurlencode($self);
// منافسات مفتوحة من الدولة نفسها: النشاط نفسه أولًا ثم الأقرب إغلاقًا
$st = db()->prepare('SELECT t.id, t.name, t.activity, t.agency, t.deadline FROM tenders t WHERE ' . TND_ONE . ' AND t.country = ? AND t.deadline > NOW() AND t.id <> ? ORDER BY (t.activity <> \'\' AND t.activity = ?) DESC, t.deadline LIMIT 12'); $st->execute([$co, $id, (string)$t['activity']]);
$sim = []; foreach ($st->fetchAll() as $x) { $k = tnd_key((string)$x['name']); if ($k !== tnd_key((string)$t['name']) && !isset($sim[$k]) && count($sim) < 4) $sim[$k] = $x; } $simT = lang() === 'en' && $sim ? tnl_get(array_column($sim, 'name')) : [];
$ld = ['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => $nm, 'url' => $self, 'inLanguage' => lang(), 'description' => $desc, 'isPartOf' => ['@type' => 'WebSite', 'name' => $siteName, 'url' => $base . '/'], 'mainEntity' => array_filter(['@type' => 'Demand', 'name' => $nm, 'availabilityEnds' => $dl ? gmdate('c', $dl) : '', 'validFrom' => $t['published_at'] ? gmdate('c', strtotime((string)$t['published_at'])) : '', 'areaServed' => ['@type' => 'Country', 'name' => tnd_country_name($co, false), 'identifier' => $co], 'seller' => $V['agency'] !== '' ? ['@type' => 'Organization', 'name' => $V['agency']] : ''])];
if ($full) header('Cache-Control: private, no-store'); elseif (session_status() !== PHP_SESSION_ACTIVE) { header('Cache-Control: public, max-age=300'); header('Vary: Cookie, User-Agent'); }
$row = function ($k, $v, $blur = false) use ($fake) { return '<div class="tp-f"' . ($blur ? ' aria-hidden="true"' : '') . '><dt>' . e($k) . '</dt><dd' . ($blur ? ' class="tp-blur"' : '') . '>' . e($blur ? $fake(max(8, mb_strlen((string)$v))) : $v) . '</dd></div>'; };
?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head(mb_substr($nm, 0, 70) . ' · ' . $siteName); ?>
<meta name="description" content="<?= e($desc) ?>">
<meta property="og:title" content="<?= e($nm) ?>"><meta property="og:site_name" content="<?= e($siteName) ?>"><meta property="og:image" content="<?= e($self . $sepL . 'img=' . substr(md5($nm . $dl), 0, 8) . '&lang=' . lang()) ?>"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta name="twitter:card" content="summary_large_image"><meta property="og:description" content="<?= e($desc) ?>"><meta property="og:url" content="<?= e($self) ?>"><meta property="og:type" content="article">
<?php $old = $dl ? $dl < time() - 30 * 86400 : ($t['published_at'] && strtotime((string)$t['published_at']) < time() - 180 * 86400); if ($old): /* مضى شهر على إغلاقها، أو نصف سنة على نشرها بلا موعد */ ?><meta name="robots" content="noindex, follow">
<?php endif; ?><link rel="canonical" href="<?= e($self) ?>"><?php foreach (['ar', 'en'] as $g): ?><link rel="alternate" hreflang="<?= $g ?>" href="<?= e($self . $sepL . 'lang=' . $g) ?>"><?php endforeach; ?><link rel="alternate" hreflang="x-default" href="<?= e($self) ?>">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<style>
body{background:rgb(var(--ink-50))}
.tp{max-width:760px;margin:0 auto;padding:1.25rem 1rem 4rem}
.tp-card{background:rgb(var(--surface));border:1px solid rgb(var(--ink-100));border-radius:20px;padding:1.4rem;box-shadow:0 10px 30px -20px rgb(15 42 29/.25)}.dark .tp-card{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.08)}
.tp-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem}
.tp-chip{display:inline-flex;align-items:center;gap:.35rem;font-size:.78rem;font-weight:700;padding:.25rem .65rem;border-radius:999px;background:rgb(var(--brand-50));color:rgb(var(--brand-600))}
.tp-chip.red{background:rgb(var(--red-50));color:#b91c1c}.dark .tp-chip.red{color:#fca5a5}.tp-chip.off{background:rgb(var(--ink-100));color:rgb(var(--ink-600))}.tp-l{color:rgb(var(--brand-700));font-weight:600}.tp-l:hover{text-decoration:underline}.tp-lg{display:inline-flex;align-items:center;min-height:40px;padding:0 .35rem}.tp-src{grid-column:1/-1;font-size:.82rem;color:rgb(var(--ink-500))}
.tp-sim{margin-top:1.2rem}.tp-sim h2{font-size:1.02rem;font-weight:800;color:rgb(var(--ink-900));margin-bottom:.6rem}.tp-sim ul{display:grid;gap:.6rem;list-style:none;margin:0;padding:0}.tp-sim a{display:block;padding:.85rem 1rem;border:1px solid rgb(var(--ink-100));border-radius:14px;background:rgb(var(--surface));color:rgb(var(--ink-900));font-size:.9rem;font-weight:600;line-height:1.7}.tp-sim a:hover{border-color:rgb(var(--brand-500))}.tp-sim small{display:block;font-size:.78rem;font-weight:500;color:rgb(var(--ink-500))}
.tp h1{font-size:1.35rem;font-weight:800;line-height:1.6;color:rgb(var(--ink-900));margin:.7rem 0}.dark .tp h1{color:rgb(var(--ink-800))}
.tp-fs{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.7rem;margin:1rem 0}@media(max-width:560px){.tp-fs{grid-template-columns:1fr}}
.tp-f{border:1px solid rgb(var(--ink-100));border-radius:12px;padding:.6rem .8rem}.dark .tp-f{border-color:rgb(255 255 255/.07)}
.tp-f dt{display:block;font-size:.75rem;color:rgb(var(--ink-500));font-weight:700}.tp-f dd{font-size:.9rem;color:rgb(var(--ink-900));margin-top:.15rem;overflow-wrap:anywhere}.dark .tp-f dd{color:rgb(var(--ink-700))}
.tp-blur{filter:blur(6px);user-select:none;pointer-events:none}
.tp-lock{display:grid;margin-top:.5rem}.tp-lock>*{grid-area:1/1;min-width:0}
.tp-lock-o{position:relative;display:grid;padding:.75rem 0;place-items:center;background:linear-gradient(180deg,rgb(var(--surface)/0),rgb(var(--surface)/.85) 35%);border-radius:14px}
.tp-cta{background:rgb(var(--surface));border:1px solid rgb(var(--brand-100));border-radius:16px;padding:1.1rem 1.2rem;text-align:center;box-shadow:0 18px 40px -20px rgb(37 235 136/.45);max-width:420px}.dark .tp-cta{background:rgb(var(--ink-50));border-color:rgb(37 235 136/.4)}
.tp-cta b{display:block;font-size:1.05rem;color:rgb(var(--ink-900));margin-bottom:.3rem}.dark .tp-cta b{color:rgb(var(--ink-800))}
.tp-cta p{font-size:.84rem;color:rgb(var(--ink-500));margin-bottom:.8rem}
.tp-btn{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;font-weight:700;border-radius:12px;padding:.65rem 1.2rem;background:rgb(var(--brand-fill,7 130 72));color:#fff}.tp-btn:hover{background:rgb(var(--brand-700))}.tp a:focus-visible,.tp button:focus-visible{outline:2px solid rgb(var(--brand-500));outline-offset:2px}
.tp-sh{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1.2rem;padding-top:1rem;border-top:1px solid rgb(var(--ink-100))}.dark .tp-sh{border-color:rgb(255 255 255/.07)}
.tp-sh a,.tp-sh button{min-height:40px;display:inline-flex;align-items:center;gap:.35rem;font-size:.82rem;font-weight:700;border-radius:10px;padding:.5rem .85rem;border:1px solid rgb(var(--ink-200));color:rgb(var(--ink-700));background:rgb(var(--surface))}.dark .tp-sh a,.dark .tp-sh button{background:rgb(var(--ink-50));color:rgb(var(--ink-600));border-color:rgb(255 255 255/.1)}
.tp-sh .wa{background:rgb(var(--brand-700));border-color:rgb(var(--brand-700));color:#fff}
.tp-st{margin:1rem 0;color:rgb(var(--ink-700));font-size:.92rem;line-height:1.95;overflow-wrap:anywhere}.tp-st h2{font-size:1rem;font-weight:800;color:rgb(var(--ink-900));margin:.9rem 0 .3rem}.tp-st p{margin:.4rem 0}.tp-go{display:flex;flex-wrap:wrap;align-items:center;gap:.6rem;margin:1rem 0}.tp-go .tp-btn{min-height:44px}
.tp-flag{display:inline-block;width:1.2rem;height:.85rem;border-radius:2px;vertical-align:-1px}
</style>
</head>
<body class="font-sans">
<main class="tp">
  <div class="tp-top"><a href="<?= e(url('home')) ?>" class="font-extrabold text-lg text-ink-900"><?= brand_logo(36) ?: e($siteName) ?></a><?php if ($full): ?><a href="<?= e(url('workspaces')) ?>" class="text-sm tp-l tp-lg"><?= e(t('شركاتي')) ?></a><?php else: ?><a href="<?= e($goL) ?>" rel="nofollow" class="text-sm tp-l tp-lg"><?= e(t('تسجيل الدخول')) ?></a><?php endif; ?></div>
  <article class="tp-card">
    <div class="flex flex-wrap gap-2">
      <span class="tp-chip"><?= tnd_flag_svg($co, 'tp-flag') ?> <?= e(tnd_country_name($co, false)) ?></span>
      <?php if ($left !== null): ?><span class="tp-chip <?= $over ? 'off' : ($left <= 5 ? 'red' : '') ?>"><?= e($lt) ?></span><?php endif; ?>
    </div>
    <h1 dir="auto"><?= e($nm) ?></h1>
    <dl class="tp-fs">
      <?php if ($V['agency'] !== '') echo $row(t('الجهة'), $V['agency']); else echo '<div class="tp-src">' . e(t('لم يذكر المصدر اسم الجهة.')) . '</div>'; ?>
      <?php if ($V['type'] !== '') echo $row(t('النوع'), $V['type']); ?>
      <?php if ($V['activity'] !== '') echo $row(t('النشاط'), $V['activity']); ?>
      <?php if ($t['published_at']) echo $row(t('تاريخ النشر'), $ri($t['published_at'])); ?>
      <?php if ($dl) { $dt = preg_replace('/ (?:00:00|23:59)$/', '', (new DateTime((string)$t['deadline']))->setTimezone(new DateTimeZone('Asia/Riyadh'))->format('d/m/Y H:i')); echo $row(t('آخر موعد لتقديم العروض'), strlen($dt) > 10 ? t('%s بتوقيت السعودية', $dt) : $dt); } // الزائر بلا شركة: توقيت الرياض دائمًا ?>
    </dl>
    <?php if ($full): ?>
    <?php if ($F): ?><dl class="tp-fs" style="margin-top:0"><?php foreach ($F as $f) echo $row($f[0], $f[1]); ?></dl><?php endif; ?>
    <?php if ($ST): ?><div class="tp-st"><?php foreach ($ST as $z): ?><<?= $z[0] ?> dir="auto"><?= e($z[1]) ?></<?= $z[0] ?>><?php endforeach; ?></div><?php endif; ?>
    <?php if (!$F && !$ST): ?><p class="tp-src"><?= e(t('لم ينشر المصدر تفاصيل أخرى حتى الآن.')) ?></p><?php endif; ?>
    <?php if ($LK): ?><div class="tp-go"><?php $i = 0; foreach ($LK as $u => $n): ?><a class="<?= $i++ ? 'tp-l tp-lg' : 'tp-btn' ?>" href="<?= e($u) ?>" target="_blank" rel="noopener nofollow"><?= e(t('افتحها في %s', $n)) ?></a><?php endforeach; ?></div><?php endif; ?>
    <p class="tp-src"><?= e(t('المرجع هو ما تنشره الجهة، فراجع المصدر قبل التقديم. البحث في كل المنافسات والتنبيهات يعملان بعد تفعيل شركتك.')) ?> <a class="tp-l" href="<?= e(url('workspaces')) ?>"><?= e(t('شركاتي')) ?></a></p>
    <?php else: ?>
    <div class="tp-lock">
      <p class="sr-only"><?= e(t('بقية التفاصيل، ومنها الرقم المرجعي وسعر الكراسة، تظهر بعد التسجيل.')) ?></p>
      <div><dl class="tp-fs" style="margin-top:0">
        <?php // لا نعرض مموّهًا إلا ما نملكه فعلًا
          if ($t['ref']) echo $row(t('الرقم المرجعي'), (string)$t['ref'], true); ?>
        <?php if ($t['booklet'] !== null) echo $row(t('قيمة الكراسة'), '00000000', true); if ($t['inquiry_at']) echo $row(t('آخر موعد للاستفسارات'), '00/00/0000', true); ?>
        <?php $i = 0; foreach ($facts as $f) { if (!is_array($f) || count($f) < 2) continue; if ($i++ >= 6) break; echo $row((string)$f[0], (string)$f[1], true); } ?>
      </dl>
      <p class="tp-blur text-sm leading-7 text-ink-700" aria-hidden="true"><?= e($fake(max(260, min(600, mb_strlen($story))))) ?></p></div>
      <div class="tp-lock-o"><div class="tp-cta">
        <b><?= e($over ? t('انتهى موعد هذه المنافسة') : t('اطّلع على تفاصيل المنافسة كاملة مجانًا')) ?></b>
        <p><?= e($over ? t('أنشئ حسابًا مجانيًّا لترى التفاصيل التي نشرها المصدر.') : t('ما نشره المصدر من تفاصيل، ورابط المنافسة في مصدرها، فور إنشاء حسابك.')) ?></p>
        <a class="tp-btn" rel="nofollow" href="<?= e($reg) ?>"><?= e(t('أنشئ حسابًا مجانيًّا')) ?></a>
        <div class="text-xs text-ink-500 mt-2"><?= e(t('لديك حساب؟')) ?> <a class="tp-l tp-lg" rel="nofollow" href="<?= e($goL) ?>"><?= e(t('سجّل الدخول')) ?></a></div>
      </div></div>
    </div>
    <?php endif; ?>
    <div class="tp-sh">
      <span class="text-sm font-bold text-ink-500 self-center"><?= e(t('أرسلها إلى زميلك:')) ?></span>
      <a class="wa" href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a>
      <a href="<?= e($li) ?>" target="_blank" rel="noopener">LinkedIn</a>
      <a href="<?= e($xx) ?>" target="_blank" rel="noopener">X</a>
      <button type="button" id="tp-cp" data-u="<?= e($self) ?>" data-ok="<?= e(t('نُسخ الرابط')) ?>" data-bad="<?= e(t('تعذّر النسخ')) ?>"><?= e(t('انسخ الرابط')) ?></button><span class="sr-only" role="status" id="tp-st"></span>
    </div>
  </article>
  <?php if ($sim): ?><section class="tp-sim"><h2><?= e(t('منافسات مفتوحة أخرى في %s', tnd_country_name($co, false))) ?></h2><ul><?php foreach ($sim as $x): ?><li><a dir="auto" href="<?= e(url('tender', ['id' => (int)$x['id']])) ?>"><?= e(mb_strimwidth((string)($simT[$x['name']] ?? $x['name']), 0, 150, '…')) ?><small><?= e(t('آخر موعد: %s', $ri($x['deadline']))) ?></small></a></li><?php endforeach; ?></ul></section><?php endif; ?>
  <p class="text-center text-xs text-ink-500 mt-6"><?= e(t('منافسات السعودية والخليج كل يوم في مكان واحد')) ?> · <a class="tp-l tp-lg" href="<?= e(url('home')) ?>"><?= e($siteName) ?></a></p>
</main>
<script<?= csp_nz() ?>>(function () { var b = document.getElementById('tp-cp'), o = b.textContent, st = document.getElementById('tp-st'); function say(k) { b.textContent = st.textContent = b.dataset[k]; setTimeout(function () { b.textContent = o; }, 2000); }
  function old() { var t = document.createElement('textarea'), r = false; t.value = b.dataset.u; t.style.cssText = 'position:fixed;opacity:0'; document.body.appendChild(t); t.select(); try { r = document.execCommand('copy'); } catch (e) {} t.remove(); say(r ? 'ok' : 'bad'); }
  b.addEventListener('click', function () { if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(b.dataset.u).then(function () { say('ok'); }, old); else old(); }); })();</script>
</body></html>
<?php exit;
