<?php
require_once __DIR__ . '/head.php';

/** يلف محتوى الصفحة بالتصميم العام */
function render(string $title, string $active, callable $body, array $opts = []): void
{
    $hideTitle = !empty($opts['hideTitle']);
    $fullWidth = !empty($opts['full']);
    ob_start();
    $body();
    $content = ob_get_clean();
    if (live_polling() && live_poll_reply($content)) exit;
    if (clean_on()) ob_start('clean_links');
    require __DIR__ . (is_embed() ? '/embed.php' : '/layout.php');
    exit;
}

/** أزرار الصفحة الرئيسية: ما بين pa_start و pa_end يُطبع بجانب العنوان في layout.php، فوق كل التنبيهات (داخل النافذة المضمنة يبقى مكانه) */
function pa_start(): void { ob_start(); }
function pa_end(): void { $h = (string)ob_get_clean(); if (is_embed()) { echo $h; return; } $GLOBALS['__pa'] = ($GLOBALS['__pa'] ?? '') . $h; }

/** شكل موحد لصندوق خطأ */
function error_box(string $msg): void
{
    echo '<div class="bg-red-50 border border-red-200 text-red-800 rounded-xl p-4 text-sm">' . e($msg) . '</div>';
}

function no_api_box(): void
{
    // رسالة على حسب الصفحة: المستخدم يفهم هو محتاج يربط إيه وليه، من غير كلام تقني
    $pg = (string)($_GET['p'] ?? '');
    $why = [
        'inbox' => t('لتصلك رسائل العملاء هنا، اربط حسابات التواصل أولًا.'), 'comments' => t('لعرض التعليقات والرد عليها، اربط حسابات التواصل أولًا.'),
        'calls' => t('لتفعيل المكالمات، اربط خدمة الاتصال أولًا.'), 'phone_numbers' => t('لشراء الأرقام وإدارتها، اربط خدمة الاتصال أولًا.'), 'sms' => t('لإرسال الرسائل النصية، اربط خدمة الرسائل أو خط جوالك أولًا.'),
        'ads' => t('لعرض الحملات الإعلانية وإنشائها، اربط حسابات الإعلانات أولًا.'), 'ad_builder' => t('لإنشاء إعلان، اربط حسابات الإعلانات أولًا.'), 'ad_create' => t('لإنشاء إعلان، اربط حسابات الإعلانات أولًا.'),
        'gmb_reviews' => t('لعرض تقييمات Google والرد عليها، اربط حساب Google Business أولًا.'), 'gmb_location' => t('لإدارة فرعك على Google، اربط حساب Google Business أولًا.'),
        'broadcasts' => t('لإرسال رسائل جماعية، اربط حسابات التواصل أولًا.'), 'contacts' => t('لإدارة جهات الاتصال، اربط واتساب أولًا.'), 'workflows' => t('لتشغيل الأتمتة، اربط حسابات التواصل أولًا.'),
    ][$pg] ?? t('للنشر ومتابعة حساباتك، اربط حسابات التواصل أولًا.');
    echo '<div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-5 flex flex-wrap items-center gap-3">';
    echo '<div class="flex-1 min-w-[14rem]"><p class="font-bold mb-1">' . e(t('لم يتم الربط بعد')) . '</p><p class="text-sm">' . e($why) . '</p></div>';
    $prov = ['sms' => 'sms_gate', 'sms_mine' => 'sms_gate'][$pg] ?? 'zernio';
    if (can('integrations.manage') || is_ws_owner()) echo '<a class="btn-primary" href="' . e(url('connectors')) . '#' . $prov . '">' . e(t('اربط الآن')) . '</a>';
    else echo '<p class="text-sm">' . e(t('اطلب من مالك الشركة ربط الحسابات.')) . '</p>';
    echo '</div>';
}

function avatar(?string $src, string $name, string $size = 'w-10 h-10'): string
{
    if ($src) {
        return '<img src="' . e($src) . '" alt="" class="' . $size . ' rounded-full object-cover bg-slate-200" loading="lazy" referrerpolicy="no-referrer" data-l="' . e(mb_substr(trim($name) ?: '?', 0, 1)) . '" data-c="' . e($size) . '" onerror="var d=document.createElement(\'div\');d.className=this.dataset.c+\' rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold\';d.textContent=this.dataset.l;this.replaceWith(d)">'; // صورة تعذّر فتحها: الحرف الأول
    }
    $letter = mb_substr(trim($name) ?: '?', 0, 1);
    return '<div class="' . $size . ' rounded-full bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold">' . e($letter) . '</div>';
}

function card_open(string $extra = ''): string
{
    return '<div class="bg-white rounded-xl border border-slate-200 ' . $extra . '">';
}

/**
 * Shell of the account pages: sign in, sign up, forgot / reset password, invite and maintenance.
 * Wide screens get two panels (the form, and what the platform does); phones get one column
 * with a compact brand header. $opts['sub'] is an optional line under the title;
 * $opts['tall'] marks a long form (sign up) so that it starts higher on the screen.
 * Styles live in assets/auth.css and the optional enhancements in assets/auth.js.
 */
function auth_page(string $title, callable $body, array $opts = []): void
{
    $siteName = trim((string)setting('site_name', '')) ?: t('لوحة النشر');
    $sub = trim((string)($opts['sub'] ?? ''));
    // one banner per kind of message; several messages of one kind become a list
    $flashes = ['error' => [], 'success' => [], 'info' => []];
    foreach (take_flashes() as $f) {
        $kind = (string)($f['type'] ?? '');
        $flashes[isset($flashes[$kind]) ? $kind : 'info'][] = (string)($f['msg'] ?? '');
    }
    $flashIcon = [
        'error' => ui_icon('alert', 'auth-alert-i'),
        'success' => ui_icon('check', 'auth-alert-i'),
        'info' => '<svg class="auth-alert-i" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21a9 9 0 100-18 9 9 0 000 18zM12 11v5M12 7.5v.01"/></svg>',
    ];
    // what the platform does today (the modules of app/navigation.php): one honest line each, no figures
    $areas = [
        ['trophy', t('المنافسات وترسيات العقود'), t('منافسات مطابقة لنشاطك، وترسيات العقود بأسماء الفائزين وقيمها المعلنة.')],
        ['tag', t('الموردون وطلبات التسعير'), t('إدارة الموردين والموزعين، وطلبات تسعير ترسلها إليهم وتتابع ردودهم.')],
        ['users', t('العملاء والمبيعات'), t('متابعة الشركات المستهدفة والعملاء عبر المراحل والصفقات، مع تقارير المبيعات.')],
        ['megaphone', t('المحتوى والنشر'), t('إنشاء المحتوى وتصميمه، ثم جدولته ونشره على منصات التواصل.')],
        ['chat', t('واتساب'), t('رسائل جماعية وقوالب ورسائل متتابعة وجهات اتصال.')],
        ['spark', t('المساعد الذكي'), t('يكتب ويحلّل ويجيب عن أسئلتك من بيانات شركتك.')],
    ];
    if (clean_on()) ob_start('clean_links');
    ?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head($title . ' · ' . $siteName); ?>
<?php if (in_array((string)($GLOBALS['page'] ?? ''), ['reset', 'invite', 'forgot'], true)): ?><meta name="robots" content="noindex"><?php endif; ?>
<?php foreach (is_rtl() ? ['arabic', 'latin'] : ['latin'] as $subset): /* the page's own font, fetched early so the text does not reflow when it arrives */ ?>
<link rel="preload" href="assets/fonts/alexandria/alexandria-<?= $subset ?>.woff2" as="font" type="font/woff2" crossorigin>
<?php endforeach; ?>
<link rel="stylesheet" href="assets/auth.css?v=<?= asset_v('assets/auth.css') ?>">
<script>document.documentElement.classList.add('auth-js');</script>
</head>
<body class="auth">
<div class="auth-shell">
  <div class="auth-pane">
    <header class="auth-top">
      <a class="lgw" href="<?= e(url('home')) ?>"><span class="auth-logo"><?php if (($bl = brand_logo(44)) !== ''): ?><?= $bl ?><?php else: ?><span class="auth-logo-mark" aria-hidden="true"><?= e(mb_substr($siteName, 0, 1)) ?></span><span class="auth-logo-name"><?= e($siteName) ?></span><?php endif; ?></span><span class="pwb" dir="ltr">by <b>Navid</b></span></a>
      <div class="auth-prefs"><?= pref_switch() ?></div>
    </header>
    <main class="auth-main<?= !empty($opts['tall']) ? ' auth-main--tall' : '' ?>">
      <div class="auth-box">
        <div class="auth-head">
          <h1 class="auth-title"><?= e($title) ?></h1>
          <?php if ($sub !== ''): ?><p class="auth-sub"><?= e($sub) ?></p><?php endif; ?>
        </div>
        <?php foreach ($flashes as $kind => $msgs): if (!$msgs) continue; ?>
        <div class="auth-alert auth-alert--<?= $kind ?>" role="<?= $kind === 'error' ? 'alert' : 'status' ?>">
          <?= $flashIcon[$kind] ?>
          <?php if (count($msgs) === 1): ?><p><?= e($msgs[0]) ?></p><?php else: ?><ul><?php foreach ($msgs as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="auth-body"><?php $body(); ?></div>
      </div>
    </main>
    <footer class="auth-foot"><span>© <?= date('Y') ?> <?= e($siteName) ?></span><a class="pwf" href="https://navid.sa" target="_blank" rel="noopener" dir="ltr" aria-label="Powered by Navid"><span>Powered by</span><img class="pw-l" src="<?= e(base_url()) ?>/assets/navid-d.png" width="55" height="26" alt="" loading="lazy"><img class="pw-d" src="<?= e(base_url()) ?>/assets/navid-w.png" width="55" height="26" alt="" loading="lazy"></a></footer>
  </div>
  <aside class="auth-aside" aria-labelledby="auth-pitch">
    <div class="auth-aside-in">
      <div class="auth-aside-body">
        <h2 class="auth-pitch" id="auth-pitch"><span><?= e(t('الفرص والمبيعات والتسويق والتواصل')) ?></span> <em><?= e(t('في منصة واحدة')) ?></em></h2>
        <ul class="auth-feats">
          <?php foreach ($areas as [$icon, $name, $what]): ?>
          <li class="auth-feat"><span class="auth-feat-i"><?= ui_icon($icon, 'auth-feat-svg') ?></span><div class="auth-feat-t"><b><?= e($name) ?></b><span><?= e($what) ?></span></div></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </aside>
</div>
<script src="assets/app.js?v=<?= asset_v('assets/app.js') ?>"></script>
<script src="assets/auth.js?v=<?= asset_v('assets/auth.js') ?>"></script>
</body>
</html>
<?php
    exit;
}

/**
 * One labelled field of an account form: a real <label>, the input, and the places where
 * assets/auth.js shows its hints (the server still validates everything; the hints are extras).
 * $o: 'new' => true      a password being chosen: the server rule (8+ characters), strength meter and checklist
 *     'match' => 'name'  this field must repeat the field with that name (confirm password)
 *     'hint' => '...'    a line of help under the field
 *     'autocomplete'     overrides the default token
 */
function auth_input(string $name, string $label, string $type = 'text', string $value = '', bool $ltr = false, array $o = []): string
{
    $page = (string)($GLOBALS['page'] ?? '');
    $slug = function (string $s): string { return 'auth-' . preg_replace('/[^A-Za-z0-9_-]/', '', $s); };
    $id = $slug($name);
    $isPw = $type === 'password';
    $isNew = $isPw && !empty($o['new']);
    $match = $isPw ? trim((string)($o['match'] ?? '')) : '';
    $hint = trim((string)($o['hint'] ?? ''));

    if (isset($o['autocomplete'])) $ac = (string)$o['autocomplete'];
    elseif ($isPw) $ac = $page === 'login' ? 'current-password' : 'new-password';
    elseif ($type === 'email') $ac = $page === 'login' ? 'username' : 'email';
    else $ac = ['email' => 'email', 'name' => 'name'][$name] ?? 'on';

    // the same sentences the server answers with, shown next to the field before the form is sent
    if ($type === 'email') $msg = ['required' => t('اكتب بريدًا إلكترونيًا صحيحًا.'), 'type' => t('اكتب بريدًا إلكترونيًا صحيحًا.')];
    elseif ($isNew) $msg = ['required' => t('كلمة السر لازم تكون 8 حروف على الأقل.'), 'short' => t('كلمة السر لازم تكون 8 حروف على الأقل.')];
    elseif ($match !== '') $msg = ['required' => t('أعد كتابة كلمة المرور للتأكيد.'), 'mismatch' => t('كلمتين السر مش متطابقين.'), 'match' => t('كلمتا المرور متطابقتان.')];
    elseif ($isPw) $msg = ['required' => t('أدخل كلمة المرور.')];
    elseif ($name === 'name') $msg = ['required' => t('اكتب اسمك.')];
    else $msg = ['required' => t('هذا الحقل مطلوب.')];

    $described = array_filter([$hint !== '' ? $id . '-hint' : '', $isNew ? $id . '-rules' : '', $id . '-msg']);
    $attrs = ' id="' . e($id) . '" type="' . e($type) . '" name="' . e($name) . '" value="' . e($value) . '" required autocomplete="' . e($ac) . '"'
        . ' class="input auth-input" placeholder=" "' . ($ltr ? ' dir="ltr"' : '')
        . ($type === 'email' ? ' inputmode="email"' : '')
        . ($type === 'email' || $isPw ? ' autocapitalize="none" autocorrect="off" spellcheck="false"' : '')
        . ($isNew ? ' minlength="8" data-min="8"' : '')
        . ($match !== '' ? ' data-match="' . e($slug($match)) . '"' : '')
        . ' aria-describedby="' . e(implode(' ', $described)) . '"';
    foreach ($msg as $k => $v) $attrs .= ' data-msg-' . $k . '="' . e($v) . '"';

    $svg = function (string $cls, string $path, string $width = '1.6'): string {
        return '<svg class="' . $cls . '" fill="none" stroke="currentColor" stroke-width="' . $width . '" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="' . $path . '"/></svg>';
    };
    $h = '<div class="auth-field"><label class="auth-label" for="' . e($id) . '">' . e($label) . '</label>'
        . '<div class="auth-control' . ($isPw ? ' auth-control--pw' : '') . '"><input' . $attrs . '>';
    if ($isPw) {
        // the button stays hidden until auth.js is there to make it work
        $show = t('إظهار كلمة المرور');
        $eye = 'M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z';
        $h .= '<button type="button" class="auth-eye" hidden aria-controls="' . e($id) . '" aria-label="' . e($show) . '" title="' . e($show) . '" data-show="' . e($show) . '" data-hide="' . e(t('إخفاء كلمة المرور')) . '">'
            . $svg('auth-eye-on', $eye) . $svg('auth-eye-off', $eye . 'M4 4l16 16') . '</button>';
    }
    $h .= '</div>';
    if ($isPw) $h .= '<p class="auth-caps" role="status" hidden>' . e(t('الـ Caps Lock شغال')) . '</p>';
    $h .= '<p class="auth-msg" id="' . e($id) . '-msg" hidden></p>';
    if ($isNew) {
        $dot = '<svg class="auth-r-dot" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3.5"/></svg>';
        $h .= '<div class="auth-meter" data-l1="' . e(t('قوة كلمة المرور: ضعيفة')) . '" data-l2="' . e(t('قوة كلمة المرور: مقبولة')) . '" data-l3="' . e(t('قوة كلمة المرور: جيدة')) . '" data-l4="' . e(t('قوة كلمة المرور: قوية')) . '">'
            . '<div class="auth-meter-bars" aria-hidden="true"><i></i><i></i><i></i><i></i></div>'
            . '<p class="auth-meter-text" aria-live="polite" data-l0="' . e(t('قوة كلمة المرور')) . '">' . e(t('قوة كلمة المرور')) . '</p></div>'
            . '<ul class="auth-rules" id="' . e($id) . '-rules">'
            . '<li class="auth-rule" data-rule="len">' . $dot . $svg('auth-r-ok', 'M5 12.5l4.5 4.5L19 7.5', '2.4') . '<span>' . e(t('8 أحرف على الأقل')) . '</span></li>'
            . '<li class="auth-rule">' . $dot . '<span>' . e(t('لم تظهر في تسريبات بيانات معروفة (نتحقق عند الإرسال)')) . '</span></li>'
            . '</ul>';
    }
    if ($hint !== '') $h .= '<p class="auth-hint" id="' . e($id) . '-hint">' . e($hint) . '</p>';
    return $h . '</div>';
}

/** بعد الدخول: لو كان جاي من لينك دعوة، رجّعه ليه */
function after_login_redirect(): void
{
    if (!empty($_SESSION['invite_token'])) {
        redirect(url('invite', ['t' => $_SESSION['invite_token']]));
    }
    $to = (string)($_SESSION['after_login'] ?? ''); unset($_SESSION['after_login']);
    if ($to !== '' && preg_match('#^index\.php\?p=[a-z0-9_]+(&[^\s<>"\\\\]*)?$#i', $to) && !preg_match('#[?&]p=(login|logout|register)\b#', $to) && !preg_match('#[?&](ajax|action|export|download|dl)=#i', $to)) redirect($to);
    redirect(url('dashboard'));
}
