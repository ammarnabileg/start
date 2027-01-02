<?php
/** أداة عامة: تحليل موقع منافس. الموقع يُقرأ بعد ضغط الزائر فقط (POST)، لا مع فتح رابط، والنتيجة تُعرض من الجلسة.
 *  ما لا نعرضه للزائر نذكر عدده فقط، ولا تُرسل قيمته ولا بديل مختلق عنه. الحد: 3 مواقع جديدة في اليوم لكل زائر و150 للأداة كلها. */
$siteName = trim((string)setting('site_name', '')) ?: t('لوحة النشر'); $me = current_user();
$canReg = setting('allow_signup', '1') === '1' && setting('maintenance', '0') !== '1'; $reg = url($canReg ? 'register' : 'login');
$norm = function (string $u): string { // نطاق صغير الحروف، والمسار كما هو
    if ($u !== '' && !preg_match('~^https?://~i', $u)) $u = 'https://' . $u;
    $p = parse_url($u); if (!$p || empty($p['host']) || strpos($p['host'], '.') === false || isset($p['user']) || !filter_var($u, FILTER_VALIDATE_URL)) return '';
    return strtolower($p['scheme']) . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . (int)$p['port'] : '') . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = in_str($_POST, 'u', 300); $u = $norm($raw); $_SESSION['anl'] = ['u' => $raw]; $err = '';
    if ($u === '') $err = t('اكتب رابط موقع صحيحًا، مثل competitor.com');
    else {
        $k = 'anl_' . sha1($u . lang()); $res = mi_cache_get($k, 86400);
        if (!$res) {
            $n = throttle_count('anl', $me ? 'u' . $me['id'] : client_ip(), 1439); $full = false;
            if ($n >= ($me ? 30 : 3)) $err = $me ? t('وصلت إلى حد اليوم. حاول غدًا، أو أضف الموقع إلى صفحة المنافسين.') : t('استخدمت التحليلات المجانية الثلاثة لليوم. أنشئ حسابًا للمتابعة.');
            else {
                day_state_edit('anl_state', function (array $s) use (&$full) { $s = ['d' => $s['d'], 'g' => (int)($s['g'] ?? 0)]; if ($s['g'] >= 150) $full = true; else $s['g']++; return $s; });
                if ($full) $err = t('وصلت الأداة إلى حدها اليومي. حاول غدًا.');
            }
            if ($err === '') {
                throttle_hit('anl', $me ? 'u' . $me['id'] : client_ip()); session_write_close(); set_time_limit(90);
                try { $res = comp_snapshot($u); } catch (Throwable $e) { error_log('analyze: ' . $e->getMessage()); $res = ['ok' => false]; }
                try { $x = anl_extra($u); } catch (Throwable $e) { $x = []; }
                if (empty($res['ok']) && $x) $res = ['ok' => true, 'title' => $x['title'], 'services' => [], 'offers' => [], 'phone' => '', 'hours' => '', 'pages' => 1];
                start_session();
                if (empty($res['ok'])) { $res = null; $err = t('تعذّرت قراءة هذا الموقع. تأكد من الرابط، أو جرّب لاحقًا، فبعض المواقع تمنع القراءة الآلية.'); }
                else { // نحفظ ما يُعرض فقط
                    $svc = array_values((array)($res['services'] ?? []));
                    $res = ['title' => (string)($res['title'] ?? ''), 'n' => count($svc), 'priced' => count(array_filter($svc, function ($s) { return trim((string)($s['price'] ?? '')) !== ''; })), 'svc' => array_map(function ($s) { return (string)($s['name'] ?? ''); }, array_slice($svc, 0, 2)),
                        'off' => count((array)($res['offers'] ?? [])), 'phone' => !empty($res['phone']), 'hours' => !empty($res['hours']),
                        'x' => $x ? ['ms' => (int)$x['ms'], 'kb' => (int)$x['kb'], 'words' => (int)$x['words'], 'ok' => count(array_filter($x['chk'], function ($c) { return $c[1]; })), 'all' => count($x['chk']), 'chk' => array_slice($x['chk'], 0, 5), 'ads' => [count($x['ads']), array_slice($x['ads'], 0, 1)], 'soc' => [count($x['soc']), array_slice($x['soc'], 0, 2)], 'tech' => [count($x['tech']), array_slice($x['tech'], 0, 2)]] : null];
                    mi_cache_put($k, $res);
                }
            }
        }
        if ($res) { $_SESSION['anl'] = ['u' => $u, 'r' => $res]; if (!$me && empty($_SESSION['after_login'])) $_SESSION['after_login'] = 'index.php?p=competitors'; }
    }
    if ($err !== '') $_SESSION['anl']['err'] = $err;
    redirect(url('analyze'));
}
$S = (array)($_SESSION['anl'] ?? []); $err = (string)($S['err'] ?? ''); unset($_SESSION['anl']['err']);
$share = in_str($_GET, 'u', 300); if ($share !== '') { $S = ['u' => $share]; $err = ''; } // رابط مشاركة: يملأ الخانة فقط
$u = (string)($S['u'] ?? ''); $R = $S['r'] ?? null; $host = $R ? (string)parse_url($u, PHP_URL_HOST) : '';
header('X-Robots-Tag: ' . ($R || $share !== '' ? 'noindex' : 'all'));
$list = function (array $p) { if (!$p[0]) return ''; $h = ''; foreach ($p[1] as $x) $h .= '<span class="badge">' . e((string)$x) . '</span> '; return $h . ($p[0] > count($p[1]) ? '<span class="text-sm text-ink-500">' . e(t('و%s غيرها', $p[0] - count($p[1]))) . '</span>' : ''); };
?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head(t('حلّل موقع منافسك مجانًا') . ' · ' . $siteName); ?>
<meta name="description" content="<?= e(t('اكتب رابط موقع منافسك واعرف خدماته وعروضه وحالة موقعه في محركات البحث.')) ?>">
</head>
<body class="font-sans bg-ink-50">
<div class="max-w-3xl mx-auto px-4 py-5">
  <div class="flex items-center justify-between gap-3 mb-6"><a href="<?= e(url($me ? 'dashboard' : 'home')) ?>" class="font-bold text-lg text-ink-900"><?= brand_logo(36) ?: e($siteName) ?></a><div class="flex items-center gap-2"><?= pref_switch() ?><?php if (!$me): ?><a href="<?= e(url('login')) ?>" class="btn-ghost"><?= e(t('تسجيل الدخول')) ?></a><?php endif; ?></div></div>
  <main>
  <header class="ui-head"><div><h1><?= e(t('حلّل موقع منافسك مجانًا')) ?></h1><p><?= e(t('اكتب رابط موقع أي منافس، ونقرأ صفحاته العامة ونلخّص خدماته وعروضه وحالة موقعه. قد يستغرق ذلك دقيقة.')) ?></p></div></header>
  <form class="card p-5" method="post" action="<?= e(url('analyze')) ?>" id="an-f"><?= csrf_field() ?>
    <label class="label" for="an-u"><?= e(t('رابط موقع المنافس')) ?></label>
    <div class="flex flex-wrap gap-2"><input id="an-u" name="u" value="<?= e($u) ?>" placeholder="competitor.com" dir="ltr" inputmode="url" autocapitalize="off" spellcheck="false" maxlength="300" required class="input !mt-0 flex-1 min-w-[14rem]"<?= $err !== '' ? ' aria-invalid="true" aria-describedby="an-e"' : '' ?>><button class="btn-primary"><?= e(t('حلّل الموقع')) ?></button></div>
    <?php if ($err !== ''): ?><p id="an-e" role="alert" class="mt-3 rounded-xl border border-red-200 bg-red-50 text-red-700 text-sm p-3"><?= e($err) ?><?php if (!$me && $canReg): ?> <a class="font-bold underline" href="<?= e($reg) ?>"><?= e(t('إنشاء حساب')) ?></a><?php endif; ?></p><?php endif; ?>
    <p id="an-w" role="status" class="text-sm text-ink-600 mt-3" hidden><?= e(t('نقرأ صفحات الموقع الآن. لا تغلق الصفحة.')) ?></p>
  </form>
  <?php if ($R): $x = $R['x']; ?>
  <section class="card p-5 mt-5" aria-labelledby="an-t">
    <p class="text-sm text-ink-500"><bdi dir="ltr"><?= e($host) ?></bdi></p><h2 id="an-t" class="text-xl font-bold text-ink-900 mb-4" dir="auto"><?= e($R['title'] ?: $host) ?></h2>
    <?= ui_kpis([[(int)$R['n'], t('خدمات معروضة في موقعه')], [(int)$R['priced'], t('منها بسعر معلن')], [(int)$R['off'], t('عروض حالية')], [$x ? round($x['ok'] / max(1, $x['all']) * 100) . '%' : '-', $x ? t('اجتاز من فحوص البحث') : t('فحوص البحث: تعذّرت')]]) ?>
    <?php if ($R['svc']): ?><h3 class="font-bold text-ink-900 mb-2"><?= e(t('من خدماته')) ?></h3><ul class="list-disc ps-5 text-sm space-y-1 mb-5"><?php foreach ($R['svc'] as $s): ?><li dir="auto"><?= e($s) ?></li><?php endforeach; if ($R['n'] > 2): ?><li class="text-ink-500"><?= e(t('و%s خدمات أخرى في التحليل الكامل', $R['n'] - 2)) ?></li><?php endif; ?></ul><?php endif; ?>
    <?php if ($x): ?>
    <h3 class="font-bold text-ink-900 mb-2"><?= e(t('حالة صفحته الرئيسية')) ?></h3>
    <p class="text-sm text-ink-600 mb-3"><?= e(t('زمن الاستجابة: %s ثانية · حجم الصفحة: %s كيلوبايت · عدد الكلمات: %s', number_format($x['ms'] / 1000, 1), $x['kb'], $x['words'])) ?></p>
    <ul class="grid sm:grid-cols-2 gap-2 text-sm mb-2"><?php foreach ($x['chk'] as $c): ?><li class="flex items-center gap-2"><span class="<?= $c[1] ? 'text-brand-700' : 'text-red-600' ?>"><?= ui_icon($c[1] ? 'check' : 'x', 'w-4 h-4') ?><span class="sr-only"><?= e($c[1] ? t('سليم') : t('يحتاج تحسينًا')) ?></span></span><?= e($c[0]) ?></li><?php endforeach; ?></ul>
    <?php if ($x['all'] > count($x['chk'])): ?><p class="text-sm text-ink-500 mb-5"><?= e(t('بقية الفحوص (%s) في التحليل الكامل.', $x['all'] - count($x['chk']))) ?></p><?php endif; ?>
    <dl class="space-y-3 text-sm"><?php foreach ([[t('أدوات إعلانات في موقعه'), $x['ads'], t('لم نجد أداة قياس إعلانات في صفحته الرئيسية. قد يعلن دون أن تظهر.')], [t('حساباته على منصات التواصل'), $x['soc'], t('لا توجد روابط لحساباته في الصفحة الرئيسية.')], [t('التقنيات المستخدمة'), $x['tech'], t('لم نتعرّف على تقنيات معروفة.')]] as [$l, $p, $no]): ?><div><dt class="font-bold text-ink-900 mb-1"><?= e($l) ?></dt><dd class="text-ink-600"><?= $list($p) ?: e($no) ?></dd></div><?php endforeach; ?></dl>
    <?php endif; ?>
    <div class="ds-state mt-6 rounded-2xl border border-ink-200"><span class="ds-state-title"><?= e(t('التحليل الكامل')) ?></span><span class="ds-state-text"><?= e(t('كل الخدمات والأسعار والعروض وبيانات التواصل المنشورة، وتنبيه عند تغيّر سعر أو ظهور عرض جديد.')) ?></span><span class="ds-state-actions"><a class="btn-primary" href="<?= e($me ? url('competitors') : $reg) ?>"><?= e($me ? t('إضافته إلى المنافسين') : ($canReg ? t('إنشاء حساب مجاني') : t('تسجيل الدخول'))) ?></a></span></div>
    <?php $link = (site_base() ?: base_url()) . '/' . url('analyze'); ?><p class="mt-5 text-sm text-ink-600"><?= e(t('شارك الأداة:')) ?> <a class="link" href="<?= e('https://wa.me/?text=' . rawurlencode(t('حلّل موقع منافسك مجانًا') . ' ' . $link)) ?>" target="_blank" rel="noopener">WhatsApp</a> · <a class="link" href="<?= e('https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode($link)) ?>" target="_blank" rel="noopener">LinkedIn</a></p>
  </section>
  <?php endif; ?>
  </main>
</div>
<script<?= csp_nz() ?>>document.getElementById('an-f').addEventListener('submit', function () { this.querySelector('button').disabled = true; document.getElementById('an-w').hidden = false; }); addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });</script>
</body></html>
<?php exit;
