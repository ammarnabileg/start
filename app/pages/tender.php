<?php
/** صفحة عامة لمنافسة واحدة (من غير تسجيل): نص البيانات ظاهر والنص التاني متموّه، والزائر يتوجّه للتسجيل.
 *  النص المتموّه بيتولّد عشوائي على السيرفر — البيانات الحقيقية مش موجودة في الـ HTML أصلًا فمحدش يقدر يفكّها من الكود. */
$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM tenders WHERE id = ?'); $st->execute([$id]); $t = $st->fetch();
if (!$t) { http_response_code(404); echo '<!doctype html><meta charset="utf-8"><title>404</title><body style="font-family:system-ui;display:grid;place-items:center;height:100vh;color:rgb(var(--ink-600))">' . e(t('المنافسة دي مش موجودة.')) . '</body>'; exit; }
if (current_user()) redirect(url('tenders'));
$_SESSION['after_login'] = 'index.php?p=tenders';
$siteName = setting('site_name', 'Shohad');
$co = strtoupper(trim((string)($t['country'] ?? 'SA'))) ?: 'SA';
$d = []; try { $d = tnd_detail($id, false); } catch (Throwable $e) {}
$facts = (array)($d['facts'] ?? []);
$story = trim(implode(' ', array_map(function ($x) { return is_array($x) ? (string)end($x) : (string)$x; }, (array)($d['story'] ?? []))));
$dl = $t['deadline'] ? strtotime((string)$t['deadline']) : 0; $left = $dl ? (int)ceil(($dl - time()) / 86400) : null;
$self = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'shohad.com') . '/index.php?p=tender&id=' . $id;
$fake = function (int $len) { $w = ['المشروع', 'توريد', 'الجهة', 'تنفيذ', 'أعمال', 'الخدمات', 'المرحلة', 'العقد', 'المواصفات', 'التسليم', 'الضمان', 'الكميات', 'الموقع', 'التشغيل', 'الصيانة']; $o = ''; while (mb_strlen($o) < $len) $o .= $w[random_int(0, count($w) - 1)] . ' '; return trim($o); };
$reg = url('register'); $desc = mb_substr(($t['agency'] ? $t['agency'] . ' — ' : '') . $t['name'], 0, 155);
$wa = 'https://wa.me/?text=' . rawurlencode($t['name'] . "\n" . $self);
$li = 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode($self);
$xx = 'https://twitter.com/intent/tweet?text=' . rawurlencode($t['name']) . '&url=' . rawurlencode($self);
$row = function ($k, $v, $blur = false) use ($fake) { return '<div class="tp-f"><dt>' . e($k) . '</dt><dd' . ($blur ? ' class="tp-blur" aria-hidden="true"' : '') . '>' . e($blur ? $fake(max(8, mb_strlen((string)$v))) : $v) . '</dd></div>'; };
?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head(mb_substr($t['name'], 0, 70) . ' · ' . $siteName); ?>
<meta name="description" content="<?= e($desc) ?>">
<meta property="og:title" content="<?= e($t['name']) ?>"><meta property="og:description" content="<?= e($desc) ?>"><meta property="og:url" content="<?= e($self) ?>"><meta property="og:type" content="article">
<link rel="canonical" href="<?= e($self) ?>">
<style>
body{background:#F6FBF8}.dark body{background:#0B2016}
.tp{max-width:760px;margin:0 auto;padding:1.25rem 1rem 4rem}
.tp-card{background:rgb(var(--surface));border:1px solid rgb(var(--ink-100));border-radius:20px;padding:1.4rem;box-shadow:0 10px 30px -20px rgb(15 42 29/.25)}.dark .tp-card{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.08)}
.tp-top{display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem}
.tp-chip{display:inline-flex;align-items:center;gap:.35rem;font-size:.78rem;font-weight:700;padding:.25rem .65rem;border-radius:999px;background:rgb(var(--brand-50));color:rgb(var(--brand-600))}
.tp-chip.red{background:rgb(var(--red-50));color:#b91c1c}
.tp h1{font-size:1.35rem;font-weight:800;line-height:1.6;color:rgb(var(--ink-900));margin:.7rem 0}.dark .tp h1{color:rgb(var(--ink-800))}
.tp-fs{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.7rem;margin:1rem 0}@media(max-width:560px){.tp-fs{grid-template-columns:1fr}}
.tp-f{border:1px solid rgb(var(--ink-100));border-radius:12px;padding:.6rem .8rem}.dark .tp-f{border-color:rgb(255 255 255/.07)}
.tp-f dt{font-size:.72rem;color:rgb(var(--ink-500));font-weight:700}.tp-f dd{font-size:.9rem;color:rgb(var(--ink-900));margin-top:.15rem;overflow-wrap:anywhere}.dark .tp-f dd{color:rgb(var(--ink-700))}
.tp-blur{filter:blur(6px);user-select:none;pointer-events:none}
.tp-lock{position:relative;margin-top:.5rem}
.tp-lock-o{position:absolute;inset:0;display:grid;place-items:center;background:linear-gradient(180deg,rgb(246 251 248/0),rgb(246 251 248/.85) 35%);border-radius:14px}.dark .tp-lock-o{background:linear-gradient(180deg,rgb(11 32 22/0),rgb(11 32 22/.85) 35%)}
.tp-cta{background:rgb(var(--surface));border:1px solid rgb(var(--brand-100));border-radius:16px;padding:1.1rem 1.2rem;text-align:center;box-shadow:0 18px 40px -20px rgb(37 235 136/.45);max-width:420px}.dark .tp-cta{background:rgb(var(--ink-50));border-color:rgb(37 235 136/.4)}
.tp-cta b{display:block;font-size:1.05rem;color:rgb(var(--ink-900));margin-bottom:.3rem}.dark .tp-cta b{color:rgb(var(--ink-800))}
.tp-cta p{font-size:.84rem;color:rgb(var(--ink-500));margin-bottom:.8rem}
.tp-btn{display:inline-flex;align-items:center;justify-content:center;gap:.4rem;font-weight:700;border-radius:12px;padding:.65rem 1.2rem;background:rgb(var(--brand-600));color:#fff}.tp-btn:hover{background:rgb(var(--brand-600))}
.tp-sh{display:flex;flex-wrap:wrap;gap:.5rem;margin-top:1.2rem;padding-top:1rem;border-top:1px solid rgb(var(--ink-100))}.dark .tp-sh{border-color:rgb(255 255 255/.07)}
.tp-sh a,.tp-sh button{display:inline-flex;align-items:center;gap:.35rem;font-size:.82rem;font-weight:700;border-radius:10px;padding:.5rem .85rem;border:1px solid rgb(var(--ink-200));color:rgb(var(--ink-700));background:rgb(var(--surface))}.dark .tp-sh a,.dark .tp-sh button{background:rgb(var(--ink-50));color:rgb(var(--ink-600));border-color:rgb(255 255 255/.1)}
.tp-sh .wa{background:rgb(var(--brand-700));border-color:rgb(var(--brand-700));color:#fff}
.tp-flag{display:inline-block;width:1.2rem;height:.85rem;border-radius:2px;vertical-align:-1px}
</style>
</head>
<body class="font-sans">
<div class="tp">
  <div class="tp-top"><a href="<?= e(url('home')) ?>" class="font-extrabold text-lg text-ink-900 dark:text-white"><?= e($siteName) ?></a><a href="<?= e(url('login')) ?>" class="text-sm font-semibold text-blue-600"><?= e(t('تسجيل الدخول')) ?></a></div>
  <article class="tp-card">
    <div class="flex flex-wrap gap-2">
      <span class="tp-chip"><?= tnd_flag_svg($co, 'tp-flag') ?> <?= e(tnd_country_name($co, false)) ?></span>
      <?php if ($left !== null): ?><span class="tp-chip <?= $left <= 5 ? 'red' : '' ?>"><?= e($left > 0 ? t('باقي %s يوم', $left) : t('انتهت')) ?></span><?php endif; ?>
    </div>
    <h1 dir="auto"><?= e($t['name']) ?></h1>
    <dl class="tp-fs">
      <?php if ($t['agency']) echo $row(t('الجهة'), $t['agency']); ?>
      <?php if ($t['type']) echo $row(t('النوع'), $t['type']); ?>
      <?php if ($t['activity']) echo $row(t('النشاط'), $t['activity']); ?>
      <?php if ($t['published_at']) echo $row(t('تاريخ النشر'), date('Y-m-d', strtotime((string)$t['published_at']))); ?>
      <?php if ($dl) echo $row(t('آخر موعد لتقديم العروض'), date('Y-m-d', $dl)); ?>
    </dl>
    <div class="tp-lock">
      <dl class="tp-fs" style="margin-top:0">
        <?php echo $row(t('الرقم المرجعي'), (string)($t['ref'] ?: '000000000000'), true); ?>
        <?php echo $row(t('قيمة الكراسة'), '00000 ريال', true); ?>
        <?php $i = 0; foreach ($facts as $f) { if (!is_array($f) || count($f) < 2) continue; if ($i++ >= 6) break; echo $row((string)$f[0], (string)$f[1], true); } ?>
        <?php if (!$facts) { echo $row(t('مكان التنفيذ'), str_repeat('x', 18), true); echo $row(t('آخر موعد للاستفسارات'), '0000-00-00', true); } ?>
      </dl>
      <p class="tp-blur text-sm leading-7 text-ink-700" aria-hidden="true"><?= e($fake(max(260, min(600, mb_strlen($story))))) ?></p>
      <div class="tp-lock-o"><div class="tp-cta">
        <b><?= e(t('شوف كل تفاصيل المنافسة ببلاش')) ?></b>
        <p><?= e(t('الرقم المرجعي، قيمة الكراسة، المواصفات، ورابط التقديم. وكمان تنبيه بكل منافسة جديدة في مجالك.')) ?></p>
        <a class="tp-btn" href="<?= e($reg) ?>"><?= e(t('اعمل حساب ببلاش')) ?></a>
        <div class="text-xs text-ink-500 mt-2"><?= e(t('عندك حساب؟')) ?> <a class="text-blue-600 font-semibold" href="<?= e(url('login')) ?>"><?= e(t('ادخل')) ?></a></div>
      </div></div>
    </div>
    <div class="tp-sh">
      <span class="text-sm font-bold text-ink-500 self-center"><?= e(t('ابعتها لزميلك:')) ?></span>
      <a class="wa" href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a>
      <a href="<?= e($li) ?>" target="_blank" rel="noopener">LinkedIn</a>
      <a href="<?= e($xx) ?>" target="_blank" rel="noopener">X</a>
      <button type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(<?= e(json_encode($self)) ?>).then(()=>{this.textContent=<?= e(json_encode(t('اتنسخ ✓'))) ?>})"><?= e(t('انسخ الرابط')) ?></button>
    </div>
  </article>
  <p class="text-center text-xs text-ink-400 mt-6"><?= e(t('منافسات السعودية والخليج كل يوم في مكان واحد')) ?> · <a class="text-blue-600" href="<?= e($reg) ?>"><?= e($siteName) ?></a></p>
</div>
</body></html>
<?php exit;
