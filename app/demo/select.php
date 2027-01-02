<?php
/** صفحة اختيار القطاع: /demo */
$ar = !preg_match('/^en/i', (string)($_GET['lang'] ?? (lang() === 'en' ? 'en' : 'ar')));
demo_track('visit', 'select');
$disabled = demo_cfg()['disabled'];
$icons = ['ecommerce' => '🛋️', 'real-estate' => '🏙️', 'restaurants' => '☕', 'education' => '🎓', 'healthcare' => '🩺', 'technology' => '☁️', 'agency' => '🪐'];
header('Content-Type: text/html; charset=utf-8');
?><!doctype html>
<html lang="<?= $ar ? 'ar' : 'en' ?>" dir="<?= $ar ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title><?= $ar ? 'جرّب ungiz.com في قطاعك' : 'Experience ungiz.com in Your Industry' ?></title>
<style>@font-face{font-family:Alexandria;font-weight:400 700;font-display:swap;src:url(/assets/fonts/alexandria/alexandria-arabic.woff2) format('woff2');unicode-range:U+0600-06FF,U+0750-077F,U+0870-08FF,U+FB50-FDFF,U+FE70-FEFC}@font-face{font-family:Alexandria;font-weight:400 700;font-display:swap;src:url(/assets/fonts/alexandria/alexandria-latin.woff2) format('woff2');unicode-range:U+0000-00FF,U+2000-206F}</style>
<style>
:root{--bg:#f8fafc;--card:#fff;--ink:#0f172a;--mut:#64748b;--line:#e2e8f0}
@media (prefers-color-scheme:dark){:root{--bg:#0b1120;--card:#111827;--ink:#f1f5f9;--mut:#94a3b8;--line:#1f2937}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font-family:Alexandria,system-ui,sans-serif}
.wrap{max-width:1180px;margin:0 auto;padding:40px 16px 64px}
h1{font-size:clamp(28px,4vw,44px);margin:0 0 10px;letter-spacing:-.02em}
.lead{color:var(--mut);max-width:720px;line-height:1.8;margin:0 0 30px}
.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:34px}
.top a{color:var(--mut);text-decoration:none;font-size:14px}
.grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:18px}
.card{background:var(--card);border:1px solid var(--line);border-radius:20px;overflow:hidden;display:flex;flex-direction:column;transition:transform .2s,box-shadow .2s}
.card:hover{transform:translateY(-3px);box-shadow:0 18px 40px -20px rgba(15,23,42,.35)}
.hero{height:132px;position:relative;display:flex;align-items:flex-end;padding:16px;color:#fff}
.hero .ic{position:absolute;inset-inline-end:16px;top:14px;font-size:40px;opacity:.9}
.hero .sec{font-size:12px;background:rgba(255,255,255,.18);padding:4px 10px;border-radius:99px}
.body{padding:16px 18px 18px;display:flex;flex-direction:column;gap:12px;flex:1}
.co{font-weight:700;font-size:18px}.desc{color:var(--mut);font-size:13px;line-height:1.7;margin:0}
.kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.kpi{border:1px solid var(--line);border-radius:12px;padding:8px}.kpi b{display:block;font-size:15px}.kpi span{font-size:11px;color:var(--mut)}
.act{display:flex;gap:8px;margin-top:auto}
.btn{flex:1;text-align:center;border-radius:12px;padding:11px 12px;font-weight:600;text-decoration:none;font-size:14px;border:0;cursor:pointer;font-family:inherit}
.pri{color:#fff}.sec2{background:transparent;color:var(--ink);border:1px solid var(--line);flex:0 0 auto}
.note{margin-top:28px;color:var(--mut);font-size:13px;line-height:1.8}
.off{opacity:.5;pointer-events:none}
</style>
</head>
<body>
<div class="wrap">
  <div class="top"><strong>ungiz.com</strong><span><a href="/demo?lang=<?= $ar ? 'en' : 'ar' ?>"><?= $ar ? 'English' : 'العربية' ?></a> · <a href="/demo/go-register"><?= $ar ? 'إنشاء حساب' : 'Create account' ?></a></span></div>
  <h1><?= $ar ? 'جرّب ungiz.com في قطاعك' : 'Experience ungiz.com in Your Industry' ?></h1>
  <p class="lead"><?= $ar ? 'اختر قطاعًا وادخل إلى المنصة الحقيقية بشركة افتراضية جاهزة: منشورات، حملات، محادثات، عملاء، أتمتة وتقارير. كل تعديلاتك محفوظة مؤقتًا لك وحدك لمدة 24 ساعة، ولا يُرسل أي شيء للخارج.' : 'Pick an industry and step into the real platform with a ready-made sample company: posts, campaigns, conversations, leads, automation and reports. Your changes are private to you for 24 hours, and nothing is ever sent outside.' ?></p>
  <div class="grid">
  <?php foreach (demo_industries() as $k => $I): $off = in_array($k, $disabled, true); ?>
    <div class="card <?= $off ? 'off' : '' ?>">
      <div class="hero" style="background:linear-gradient(135deg,<?= e($I['color']) ?>,<?= e($I['color2']) ?>)"><span class="ic"><?= $icons[$k] ?? '✨' ?></span><span class="sec"><?= e($ar ? $I['label_ar'] : $I['label']) ?></span></div>
      <div class="body">
        <div class="co"><?= e($ar ? $I['name_ar'] : $I['name']) ?></div>
        <p class="desc"><?= e($ar ? $I['desc_ar'] : $I['desc']) ?></p>
        <div class="kpis"><?php foreach ($I['card'] as [$l, $v]): ?><div class="kpi"><b><?= e($v) ?></b><span><?= e($l) ?></span></div><?php endforeach; ?></div>
        <div class="act">
          <a class="btn pri" style="background:<?= e($I['color']) ?>" href="/demo/<?= e($k) ?>"><?= $off ? ($ar ? 'غير متاح حاليًا' : 'Unavailable') : ($ar ? 'ابدأ التجربة' : 'Start demo') ?></a>
          <button class="btn sec2" type="button" data-copy="<?= e(demo_public_url($k)) ?>" title="<?= $ar ? 'نسخ الرابط' : 'Copy link' ?>">🔗</button>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
  <p class="note"><?= $ar ? 'كل الشركات والأشخاص والأرقام افتراضية بالكامل. الأرقام المعروضة أعلاه أهداف القالب، وأرقام المنصة الفعلية تُحسب من السجلات داخل التجربة. لا تُدخل بيانات شخصية أو حساسة حقيقية.' : 'All companies, people and numbers are entirely fictional. Card figures are template targets; in-app numbers are computed from the demo records. Do not enter real personal or sensitive data.' ?></p>
</div>
<script<?= csp_nz() ?>>
document.querySelectorAll('[data-copy]').forEach(function(b){b.addEventListener('click',function(){var u=b.getAttribute('data-copy');(navigator.clipboard?navigator.clipboard.writeText(u):Promise.reject()).then(function(){b.textContent='✓';setTimeout(function(){b.textContent='🔗'},1500)},function(){prompt('',u)})})});
</script>
</body></html>
