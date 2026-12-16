<?php
/** أداة عامة ببلاش: "حلّل موقع منافسك". بتقرا الموقع وتطلع ملخص؛ نص النتيجة ظاهر والباقي متموّه والزائر يتوجّه للتسجيل.
 *  القيم المتموّهة نص عشوائي من السيرفر (الحقيقية مش في الـ HTML). حد: 3 تحليلات في اليوم لكل IP و150 للموقع كله. */
$siteName = setting('site_name', 'Shohad');
$u = trim((string)($_GET['u'] ?? ''));
if ($u !== '' && !preg_match('~^https?://~i', $u)) $u = 'https://' . $u;
$res = null; $err = '';
if ($u !== '') {
    // كل عدّادات اليوم + كاش النتايج في إعداد واحد (جدول الإعدادات بيتحمّل كله في كل طلب، فمانفرقعهوش بمفاتيح لكل IP)
    $st = json_decode((string)setting('anl_state', ''), true); if (!is_array($st) || ($st['d'] ?? '') !== date('Ymd')) $st = ['d' => date('Ymd'), 'g' => 0, 'ip' => [], 'c' => []];
    $iph = substr(sha1(client_ip()), 0, 12); $n = (int)($st['ip'][$iph] ?? 0); $g = (int)$st['g']; $uh = substr(sha1(strtolower($u)), 0, 12);
    if (isset($st['c'][$uh]['x'])) $res = $st['c'][$uh];
    elseif (!current_user() && $n >= 3) $err = t('خلصت التحليلات المجانية النهارده (3). اعمل حساب ببلاش وحلّل براحتك.');
    elseif ($g >= 150) $err = t('الأداة عليها ضغط النهارده، جرّب بكرة أو اعمل حساب.');
    else {
        $st['ip'][$iph] = $n + 1; $st['g'] = $g + 1; save_setting('anl_state', json_encode($st, JSON_UNESCAPED_UNICODE));
        try { $res = comp_snapshot($u); } catch (Throwable $e) { $res = ['ok' => false, 'err' => t('مش قادرين نقرا الموقع ده.')]; }
        try { $x = anl_extra($u); if ($x) { if (empty($res['ok'])) $res = ['ok' => true, 'title' => $x['title'], 'services' => [], 'offers' => [], 'phone' => '', 'hours' => '', 'pages' => 1]; $res['x'] = $x; } } catch (Throwable $e) {}
        if (!empty($res['ok'])) { $st['c'][$uh] = $res; if (count($st['c']) > 25) $st['c'] = array_slice($st['c'], -25, null, true); save_setting('anl_state', json_encode($st, JSON_UNESCAPED_UNICODE)); }
        else { $err = (string)($res['err'] ?? t('مش قادرين نقرا الموقع ده.')); $res = null; }
    }
}
$_SESSION['after_login'] = 'index.php?p=competitors';
$reg = url('register');
$fake = function (int $len) { $w = ['خدمة', 'باقة', 'عرض', 'سعر', 'خصم', 'التوصيل', 'العميل', 'الاشتراك', 'المميز', 'الشهري']; $o = ''; while (mb_strlen($o) < $len) $o .= $w[random_int(0, count($w) - 1)] . ' '; return trim($o); };
$score = 0; $tips = [];
if ($res) {
    $svc = array_values((array)($res['services'] ?? [])); $off = (array)($res['offers'] ?? []);
    $score = min(100, 20 + min(30, count($svc) * 5) + min(20, count($off) * 10) + ($res['phone'] ? 10 : 0) + ($res['hours'] ? 10 : 0) + min(10, (int)$res['pages'] * 2));
    $priced = count(array_filter($svc, function ($s) { return trim((string)$s['price']) !== ''; }));
}
?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head(t('حلّل موقع منافسك ببلاش') . ' · ' . $siteName); ?>
<meta name="description" content="<?= e(t('اكتب رابط موقع منافسك واعرف خدماته وأسعاره وعروضه في ثواني. ببلاش.')) ?>">
<style>
body{background:#F6FBF8}.dark body{background:#0B2016}
.an{max-width:760px;margin:0 auto;padding:1.25rem 1rem 4rem}
.an-card{background:#fff;border:1px solid #EAEFEB;border-radius:20px;padding:1.4rem;box-shadow:0 10px 30px -20px rgb(15 42 29/.25);margin-top:1rem}.dark .an-card{background:#081510;border-color:rgb(255 255 255/.08)}
.an h1{font-size:1.6rem;font-weight:800;color:#081510;line-height:1.5}.dark .an h1{color:#F0F4F1}
.an-in{display:flex;gap:.5rem;margin-top:1rem}.an-in input{flex:1;min-width:0;border:1px solid #CCD7D0;border-radius:12px;padding:.7rem .9rem;background:#fff;color:#081510}.dark .an-in input{background:#081510;color:#F0F4F1;border-color:rgb(255 255 255/.12)}
.an-btn{display:inline-flex;align-items:center;justify-content:center;font-weight:700;border-radius:12px;padding:.7rem 1.2rem;background:#078A4C;color:#fff;white-space:nowrap}.an-btn:hover{background:#078A4C}
.an-k{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:.6rem;margin:1rem 0}@media(max-width:560px){.an-k{grid-template-columns:repeat(2,minmax(0,1fr))}}
.an-k div{border:1px solid #F0F4F1;border-radius:12px;padding:.7rem;text-align:center}.dark .an-k div{border-color:rgb(255 255 255/.07)}
.an-k b{display:block;font-size:1.4rem;font-weight:800;color:#078A4C}.an-k span{font-size:.75rem;color:#5C6862}
.an-row{display:flex;justify-content:space-between;gap:1rem;padding:.55rem 0;border-bottom:1px solid #F0F4F1;font-size:.9rem}.dark .an-row{border-color:rgb(255 255 255/.06)}
.an-blur{filter:blur(6px);user-select:none;pointer-events:none}
.an-lock{position:relative}.an-lock-o{position:absolute;inset:0;display:grid;place-items:center;background:linear-gradient(180deg,rgb(255 255 255/0),rgb(255 255 255/.9) 30%)}.dark .an-lock-o{background:linear-gradient(180deg,rgb(15 42 29/0),rgb(15 42 29/.9) 30%)}
.an-cta{border:1px solid #CFF6E1;border-radius:16px;padding:1rem 1.2rem;text-align:center;background:#fff;box-shadow:0 18px 40px -20px rgb(37 235 136/.45);max-width:420px}.dark .an-cta{background:#081510}
.an-cta b{display:block;font-size:1.05rem;color:#081510}.dark .an-cta b{color:#F0F4F1}.an-cta p{font-size:.84rem;color:#5C6862;margin:.3rem 0 .8rem}
.an-err{margin-top:1rem;border:1px solid #fecaca;background:#fef2f2;color:#b91c1c;border-radius:12px;padding:.7rem .9rem;font-size:.88rem}
.an-h{font-weight:800;font-size:1rem;color:#081510;margin:1.4rem 0 .6rem}.dark .an-h{color:#F0F4F1}
.an-chk{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.4rem}@media(max-width:560px){.an-chk{grid-template-columns:1fr}}.an-chk div{display:flex;gap:.5rem;align-items:center;font-size:.86rem;padding:.45rem .6rem;border:1px solid #F0F4F1;border-radius:10px}.an-chk .ok,.an-chk .no{display:grid;place-items:center;width:1.3rem;height:1.3rem;border-radius:999px;font-size:.75rem;font-weight:800;flex:none}.an-chk .ok{background:#dcfce7;color:#15803d}.an-chk .no{background:#fee2e2;color:#b91c1c}
.an-tags{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center}.an-tags span{font-size:.82rem;font-weight:700;padding:.35rem .7rem;border-radius:999px;background:#F0F4F1;color:#2C3A33}.an-tags .hot{background:#fef3c7;color:#92400e}.an-tags .muted{background:none;font-weight:500;color:#5C6862}
.an-sh a{display:inline-flex;font-size:.82rem;font-weight:700;border-radius:10px;padding:.45rem .8rem;border:1px solid #DDE5E0;margin-inline-end:.4rem}
</style>
</head>
<body class="font-sans">
<div class="an">
  <div class="flex items-center justify-between"><a href="<?= e(url('home')) ?>" class="font-extrabold text-lg text-ink-900 dark:text-white"><?= e($siteName) ?></a><a href="<?= e(url('login')) ?>" class="text-sm font-semibold text-blue-600"><?= e(t('تسجيل الدخول')) ?></a></div>
  <div class="an-card">
    <h1><?= e(t('حلّل موقع منافسك ببلاش')) ?></h1>
    <p class="text-ink-500 text-sm mt-1"><?= e(t('اكتب رابط موقع أي منافس، وهنقولك خدماته وأسعاره وعروضه في ثواني.')) ?></p>
    <form class="an-in" method="get" action="index.php"><input type="hidden" name="p" value="analyze"><input name="u" value="<?= e($u) ?>" placeholder="competitor.com" dir="ltr" required><button class="an-btn"><?= e(t('حلّل')) ?></button></form>
    <?php if ($err): ?><div class="an-err"><?= e($err) ?> <?php if (!current_user()): ?><a class="font-bold underline" href="<?= e($reg) ?>"><?= e(t('اعمل حساب')) ?></a><?php endif; ?></div><?php endif; ?>
  </div>
  <?php if ($res): ?>
  <div class="an-card">
    <div class="text-sm text-ink-500" dir="ltr"><?= e(parse_url($u, PHP_URL_HOST) ?: $u) ?></div>
    <h2 class="text-xl font-extrabold text-ink-900 dark:text-white mt-1"><?= e($res['title'] ?: (parse_url($u, PHP_URL_HOST) ?: '')) ?></h2>
    <div class="an-k">
      <div><b><?= (int)$score ?>/100</b><span><?= e(t('قوة الموقع')) ?></span></div>
      <div><b><?= count($svc) ?></b><span><?= e(t('خدمة')) ?></span></div>
      <div><b><?= (int)$priced ?></b><span><?= e(t('بسعر معلن')) ?></span></div>
      <div><b><?= count($off) ?></b><span><?= e(t('عرض حالي')) ?></span></div>
    </div>
    <?php foreach (array_slice($svc, 0, 2) as $s): ?><div class="an-row"><span dir="auto"><?= e($s['name']) ?></span><span class="an-blur"><?= e($s['price'] !== '' ? '000 ر.س' : '—') ?></span></div><?php endforeach; ?>
    <div class="an-lock">
      <?php for ($i = 0; $i < max(5, min(8, count($svc) - 2)); $i++): ?><div class="an-row an-blur" aria-hidden="true"><span><?= e($fake(random_int(10, 24))) ?></span><span>000 ر.س</span></div><?php endfor; ?>
      <div class="an-row an-blur" aria-hidden="true"><span><?= e(t('العروض')) ?></span><span><?= e($fake(20)) ?></span></div>
      <div class="an-row an-blur" aria-hidden="true"><span><?= e(t('التليفون')) ?></span><span>+966 00 000 0000</span></div>
      <div class="an-row an-blur" aria-hidden="true"><span><?= e(t('مواعيد العمل')) ?></span><span><?= e($fake(16)) ?></span></div>
      <div class="an-lock-o"><div class="an-cta">
        <b><?= e(t('شوف التحليل كامل ببلاش')) ?></b>
        <p><?= e(t('كل الخدمات والأسعار والعروض، ونبهك أول ما المنافس يغيّر سعر أو ينزّل عرض جديد.')) ?></p>
        <a class="an-btn" href="<?= e($reg) ?>"><?= e(t('اعمل حساب ببلاش')) ?></a>
      </div></div>
    </div>
    <?php $x = (array)($res['x'] ?? []); if ($x): $ok = count(array_filter($x['chk'], function ($c) { return $c[1]; })); $seo = (int)round($ok / max(1, count($x['chk'])) * 100); ?>
    <h3 class="an-h"><?= e(t('السيو والأداء')) ?></h3>
    <div class="an-k">
      <div><b><?= $seo ?>%</b><span><?= e(t('درجة السيو')) ?></span></div>
      <div><b><?= number_format($x['ms'] / 1000, 1) ?>s</b><span><?= e(t('وقت التحميل')) ?></span></div>
      <div><b><?= (int)$x['kb'] ?>KB</b><span><?= e(t('حجم الصفحة')) ?></span></div>
      <div><b><?= (int)$x['words'] ?></b><span><?= e(t('كلمة في الرئيسية')) ?></span></div>
    </div>
    <div class="an-chk">
      <?php foreach ($x['chk'] as $i => $c): $bl = $i >= 5; ?><div class="<?= $bl ? 'an-blur' : '' ?>"<?= $bl ? ' aria-hidden="true"' : '' ?>><span class="<?= ($bl ? random_int(0, 1) : $c[1]) ? 'ok' : 'no' ?>"><?= ($bl ? 1 : $c[1]) ? '✓' : '✕' ?></span><?= e($bl ? $fake(18) : $c[0]) ?></div><?php endforeach; ?>
    </div>
    <h3 class="an-h"><?= e(t('بيعلن فين؟')) ?></h3>
    <div class="an-tags">
      <?php if (!$x['ads']): ?><span class="muted"><?= e(t('مالقيناش بكسلات إعلانات، يعني غالبًا مش بيعلن أو بيقيس بطريقة تانية.')) ?></span><?php else: ?>
      <span class="hot"><?= e($x['ads'][0]) ?></span><?php foreach (array_slice($x['ads'], 1) as $a2): ?><span class="an-blur" aria-hidden="true"><?= e($fake(10)) ?></span><?php endforeach; ?>
      <span class="muted"><?= e(t('%s منصة إعلانية', count($x['ads']))) ?></span><?php endif; ?>
    </div>
    <h3 class="an-h"><?= e(t('السوشيال ميديا')) ?></h3>
    <div class="an-tags"><?php if (!$x['soc']): ?><span class="muted"><?= e(t('مفيش لينكات سوشيال في الصفحة الرئيسية.')) ?></span><?php else: foreach ($x['soc'] as $i => $so): ?><span<?= $i >= 2 ? ' class="an-blur" aria-hidden="true"' : '' ?>><?= e($i >= 2 ? $fake(8) : $so) ?></span><?php endforeach; ?><span class="muted"><?= e(t('%s منصة', count($x['soc']))) ?></span><?php endif; ?></div>
    <h3 class="an-h"><?= e(t('التقنيات اللي مستخدمها')) ?></h3>
    <div class="an-tags"><?php if (!$x['tech']): ?><span class="muted">—</span><?php else: foreach ($x['tech'] as $i => $te): ?><span<?= $i >= 2 ? ' class="an-blur" aria-hidden="true"' : '' ?>><?= e($i >= 2 ? $fake(9) : $te) ?></span><?php endforeach; endif; ?></div>
    <h3 class="an-h"><?= e(t('فرص تتفوّق عليه فيها')) ?></h3>
    <div class="an-lock">
      <?php for ($i = 0; $i < 4; $i++): ?><div class="an-row an-blur" aria-hidden="true"><span><?= e($fake(random_int(30, 60))) ?></span></div><?php endfor; ?>
      <div class="an-lock-o"><div class="an-cta"><b><?= e(t('خطة تتفوّق بيها على المنافس ده')) ?></b><p><?= e(t('نقاط ضعفه، الكلمات اللي بيظهر بيها، وأفكار محتوى وإعلانات تسحب عملاءه.')) ?></p><a class="an-btn" href="<?= e($reg) ?>"><?= e(t('اعمل حساب ببلاش')) ?></a></div></div>
    </div>
    <?php endif; ?>
    <?php $self = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'shohad.com') . '/index.php?p=analyze'; ?>
    <div class="an-sh mt-5 pt-4 border-t border-ink-100"><span class="text-sm font-bold text-ink-500 me-2"><?= e(t('ابعت الأداة لزميلك:')) ?></span><a href="<?= e('https://wa.me/?text=' . rawurlencode(t('حلّل موقع منافسك ببلاش') . ' ' . $self)) ?>" target="_blank" rel="noopener">WhatsApp</a><a href="<?= e('https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode($self)) ?>" target="_blank" rel="noopener">LinkedIn</a></div>
  </div>
  <?php endif; ?>
</div>
</body></html>
<?php exit;
