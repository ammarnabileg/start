<?php
/** وكيل AIPush على واتساب: إعدادات الرقم على مستوى المنصة */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['wa_agent_save', 'wa_agent_hook'], true)) {
    save_setting('wa_agent_url', mb_substr(rtrim(trim((string)($_POST['wa_url'] ?? '')), '/'), 0, 190));
    save_setting('wa_agent_instance', mb_substr(trim((string)($_POST['wa_instance'] ?? '')), 0, 120));
    $k = trim((string)($_POST['wa_key'] ?? ''));
    if ($k !== '') save_setting('wa_agent_key', encrypt_secret($k)); // فارغ = يبقى المفتاح القديم
    save_setting('wa_agent_number', preg_replace('/\D+/', '', (string)($_POST['wa_number'] ?? '')));
    save_setting('ms_client_id', mb_substr(trim((string)($_POST['ms_client_id'] ?? '')), 0, 80)); save_setting('ms_tenant', mb_substr(trim((string)($_POST['ms_tenant'] ?? '')), 0, 80)); $ms = trim((string)($_POST['ms_client_secret'] ?? '')); if ($ms !== '') save_setting('ms_client_secret', encrypt_secret($ms));
    $eg = trim((string)($_POST['wa_evo_global'] ?? '')); if ($eg !== '') save_setting('wa_evo_global', encrypt_secret($eg));
    $gk = trim((string)($_POST['wa_gemini'] ?? '')); if ($gk !== '') save_setting('wa_agent_gemini', encrypt_secret($gk));
    save_setting('wa_agent_model', mb_substr(trim((string)($_POST['wa_model'] ?? '')), 0, 120));
    log_activity('system.wa_agent_save', '');
    if ($_POST['action'] === 'wa_agent_hook') {
        $err = '';
        if (!wa_agent_ready()) $err = t('أكمل الحقول أولًا.');
        else { try { wa_agent_set_webhook(); } catch (Throwable $ex) { $err = mb_substr($ex->getMessage(), 0, 300); } }
        if ($err !== '') flash('error', t('تعذّر ضبط الويبهوك:') . ' ' . $err);
        else flash('success', t('ضُبط الويبهوك على Evolution، والوكيل جاهز لاستقبال الرسائل.'));
    } else flash('success', t('حُفظت إعدادات واتساب.'));
    redirect(url('system') . '#wa-agent');
}
/** إدارة المنصة: إعدادات المنصة (لمدير النظام) */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['smtp_save', 'smtp_test'], true)) {
    $host = trim((string)($_POST['smtp_host'] ?? ''));
    save_setting('smtp_host', mb_substr($host, 0, 190));
    save_setting('smtp_port', (string)max(1, min(65535, (int)($_POST['smtp_port'] ?? 587))));
    save_setting('smtp_secure', in_array($_POST['smtp_secure'] ?? '', ['ssl', 'tls', 'none'], true) ? $_POST['smtp_secure'] : 'tls');
    save_setting('smtp_user', mb_substr(trim((string)($_POST['smtp_user'] ?? '')), 0, 190));
    $pw = (string)($_POST['smtp_pass'] ?? '');
    if ($pw !== '') save_setting('smtp_pass', encrypt_secret($pw)); // فاضي = سيب القديم
    $from = trim((string)($_POST['smtp_from'] ?? ''));
    if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) flash('error', t('بريد المرسل غير صحيح، فتم الإبقاء على القديم.')); else save_setting('smtp_from', $from);
    save_setting('smtp_from_name', mb_substr(trim((string)($_POST['smtp_from_name'] ?? '')), 0, 120));
    log_activity('system.smtp_save', $host);
    if ($_POST['action'] === 'smtp_test') {
        $to = trim((string)($_POST['test_to'] ?? '')) ?: (string)(current_user()['email'] ?? '');
        try {
            send_mail($to, t('تجربة إيميل من %s', (string)setting('site_name', '')),
                '<div style="font-family:sans-serif;padding:20px"><h2>✅ ' . e(t('إعدادات الإيميل شغالة')) . '</h2><p>' . e(t('لو الرسالة دي وصلتك، يبقى التقارير والتنبيهات هتوصل كمان.')) . '</p></div>');
            flash('success', t('اتبعت إيميل تجريبي لـ %s. لو ما لقيتوش، بص في الـ Spam.', $to));
        } catch (MailException $ex) {
            flash('error', t('فشل الإرسال: %s', $ex->getMessage()));
        }
    } else {
        flash('success', t('اتحفظت إعدادات الإيميل.'));
    }
    redirect(url('system') . '#smtp');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $siteName = trim((string)($_POST['site_name'] ?? ''));
    if ($siteName !== '') save_setting('site_name', mb_substr($siteName, 0, 100));
    if (isset($_POST['app_icon_remove'])) { @unlink(ROOT_DIR . '/uploads/branding/app-icon.png'); save_setting('app_icon', ''); }
    if (!empty($_FILES['app_icon']['name']) && is_uploaded_file($_FILES['app_icon']['tmp_name'])) {
        $mime = (string)(@mime_content_type($_FILES['app_icon']['tmp_name']) ?: '');
        if (strpos($mime, 'image/') !== 0 || filesize($_FILES['app_icon']['tmp_name']) > 3 * 1048576) flash('error', t('الأيقونة لازم تكون صورة أقل من 3 ميجا.'));
        else { $dir = ROOT_DIR . '/uploads/branding'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
            if (move_uploaded_file($_FILES['app_icon']['tmp_name'], $dir . '/app-icon.png')) { @chmod($dir . '/app-icon.png', 0640); save_setting('app_icon', '1'); clearstatcache(); }
            else flash('error', t('تعذّر حفظ الأيقونة.')); } }
    save_setting('default_lang', ($_POST['default_lang'] ?? '') === 'ar' ? 'ar' : 'en');
    save_setting('default_theme', ($_POST['default_theme'] ?? '') === 'dark' ? 'dark' : 'light');
    save_setting('allow_signup', isset($_POST['allow_signup']) ? '1' : '0');
    save_setting('maintenance', isset($_POST['maintenance']) ? '1' : '0');
    save_setting('maintenance_message', mb_substr(trim((string)($_POST['maintenance_message'] ?? '')), 0, 500));
    save_setting('announcement', mb_substr(trim((string)($_POST['announcement'] ?? '')), 0, 1000));
    save_setting('grow_on', isset($_POST['grow_on']) ? '1' : '0');
    save_setting('grow_ai', isset($_POST['grow_ai']) ? '1' : '0');
    save_setting('grow_ai_daily', (string)max(0, min(100000, (int)($_POST['grow_ai_daily'] ?? 200))));
    save_setting('grow_ip', (string)max(1, min(100, (int)($_POST['grow_ip'] ?? 5))));
    save_setting('grow_apollo_daily', (string)max(0, min(100000, (int)($_POST['grow_apollo_daily'] ?? 400))));
    if (isset($_POST['grow_ws_here']) && ($cw = current_workspace())) save_setting('grow_ws', (string)(int)$cw['id']);
    save_setting('announcement_type', ($_POST['announcement_type'] ?? '') === 'warning' ? 'warning' : 'info');
    log_activity('system.update_settings');
    flash('success', t('اتحفظ.'));
    redirect(url('system'));
}

render(t('إعدادات المنصة'), 'system', function () {
    $sel = function ($name, $value, $current) { return $value === $current ? 'selected' : ''; };
    ?>
    <form method="post" enctype="multipart/form-data" class="grid lg:grid-cols-2 gap-5 max-w-5xl">
      <?= csrf_field() ?>
      <?php $gc = grow_cfg(); $gs = grow_stats(); $gwn = $gc['ws'] ? (string)(db()->query('SELECT name FROM workspaces WHERE id = ' . (int)$gc['ws'])->fetchColumn() ?: '') : ''; ?>
      <div class="card p-5 space-y-3 lg:col-span-2">
        <div class="flex items-center justify-between"><h2 class="font-bold text-ink-900"><?= e(t('أداة خطة النمو المجانية للزوار')) ?></h2><a href="/grow" target="_blank" class="link text-sm"><?= e(t('افتحها')) ?> ↗</a></div>
        <div class="grid sm:grid-cols-4 gap-3 text-center text-sm">
          <div class="rounded-xl bg-ink-50 p-3"><b class="block text-lg"><?= (int)$gs['runs'] ?></b><?= e(t('تشغيل النهارده')) ?></div>
          <div class="rounded-xl bg-ink-50 p-3"><b class="block text-lg"><?= (int)$gs['visitors'] ?></b><?= e(t('زائر')) ?></div>
          <div class="rounded-xl bg-ink-50 p-3"><b class="block text-lg"><?= (int)$gs['ai'] ?> / <?= (int)$gc['ai_daily'] ?></b><?= e(t('طلب ذكاء اصطناعي')) ?></div>
          <div class="rounded-xl bg-ink-50 p-3"><b class="block text-lg"><?= (int)$gs['apollo'] ?> / <?= (int)$gc['apollo_daily'] ?></b><?= e(t('بحث Apollo (مجاني)')) ?></div>
        </div>
        <?php if (($ge = (string)setting('grow_apollo_err', '')) !== ''): ?><div class="rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm p-3"><?= e(t('آخر خطأ من Apollo:')) ?> <?= e($ge) ?></div><?php endif; ?>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="grow_on" value="1" <?= $gc['on'] ? 'checked' : '' ?> class="w-4 h-4"><?= e(t('الأداة شغالة للزوار (ولو مقفولة، الفورم في الرئيسية بيودّي على التسجيل)')) ?></label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="grow_ai" value="1" <?= $gc['ai'] ? 'checked' : '' ?> class="w-4 h-4"><?= e(t('استخدم الذكاء الاصطناعي (نتايج أدق، بتكلفة بسيطة لكل زائر). لو مقفول: نسخة مجانية بقوالب جاهزة.')) ?></label>
        <div class="grid sm:grid-cols-3 gap-3 text-sm">
          <label><?= e(t('حد طلبات الذكاء الاصطناعي في اليوم')) ?><input type="number" min="0" name="grow_ai_daily" value="<?= (int)$gc['ai_daily'] ?>" class="input mt-1"></label>
          <label><?= e(t('محاولات لكل زائر في اليوم')) ?><input type="number" min="1" name="grow_ip" value="<?= (int)$gc['ip'] ?>" class="input mt-1"></label>
          <label><?= e(t('حد بحث Apollo في اليوم')) ?><input type="number" min="0" name="grow_apollo_daily" value="<?= (int)$gc['apollo_daily'] ?>" class="input mt-1"></label>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="grow_ws_here" value="1" class="w-4 h-4"><?= e(t('اصرف الذكاء الاصطناعي من مزوّد الشركة الحالية')) ?> <span class="text-ink-500">(<?= e($gwn !== '' ? t('دلوقتي: %s', $gwn) : t('مش متحدد — الذكاء الاصطناعي مش هيشتغل')) ?>)</span></label>
        <div class="flex justify-end"><button class="btn-primary"><?= e(t('احفظ')) ?></button></div>
      </div>
      <div class="card p-6 space-y-4">
        <h2 class="font-semibold text-ink-900"><?= e(t('الهوية والافتراضيات')) ?></h2>
        <label class="block"><span class="label"><?= e(t('اسم المنصة')) ?></span>
          <input name="site_name" value="<?= e(setting('site_name', '')) ?>" class="input"></label>
        <div><span class="label"><?= e(t('أيقونة التطبيق')) ?></span>
          <div class="flex items-center gap-3 mt-1">
            <img src="<?= e(url('appicon', ['s' => 96, 'v' => time()])) ?>" alt="" class="w-16 h-16 rounded-2xl border border-ink-200 object-cover bg-ink-50">
            <div class="text-sm">
              <label class="btn-ghost !py-1.5 cursor-pointer inline-flex"><input type="file" name="app_icon" accept="image/png,image/jpeg,image/webp,image/svg+xml" class="hidden" onchange="this.nextElementSibling.textContent=this.files[0]?this.files[0].name:''"><?= e(t('اختر صورة مربعة (PNG شفاف مفضّل)')) ?></label><span class="text-xs text-ink-500 ms-2"></span>
              <?php if (setting('app_icon', '') === '1'): ?><label class="flex items-center gap-1.5 text-xs text-ink-500 mt-1"><input type="checkbox" name="app_icon_remove"><?= e(t('احذف الأيقونة وارجع للتوليد التلقائي')) ?></label><?php endif; ?>
            </div>
          </div>
          <p class="text-xs text-ink-500 mt-1"><?= e(t('لو ما رفعتش أيقونة، السيستم يولّد واحدة من أول حرف من اسم التطبيق وألوان الهوية. تظهر في تبويب المتصفح والتطبيق المثبّت.')) ?></p>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <label class="block"><span class="label"><?= e(t('اللغة الافتراضية')) ?></span>
            <select name="default_lang" class="input"><option value="en" <?= $sel('', 'en', setting('default_lang', 'en')) ?>>English</option><option value="ar" <?= $sel('', 'ar', setting('default_lang', 'en')) ?>>العربية</option></select></label>
          <label class="block"><span class="label"><?= e(t('الوضع الافتراضي')) ?></span>
            <select name="default_theme" class="input"><option value="light" <?= $sel('', 'light', setting('default_theme', 'light')) ?>><?= e(t('فاتح')) ?></option><option value="dark" <?= $sel('', 'dark', setting('default_theme', 'light')) ?>><?= e(t('داكن')) ?></option></select></label>
        </div>
        <p class="text-xs text-ink-500"><?= e(t('بيتطبق على أي حد لسه ما اختارش لغة أو وضع بنفسه.')) ?></p>
      </div>

      <div class="card p-6 space-y-4">
        <h2 class="font-semibold text-ink-900"><?= e(t('الدخول والتسجيل')) ?></h2>
        <label class="flex items-start gap-3">
          <input type="checkbox" name="allow_signup" value="1" <?= setting('allow_signup', '1') === '1' ? 'checked' : '' ?> class="mt-1 w-4 h-4">
          <span><span class="font-medium text-sm"><?= e(t('أي حد يقدر يعمل حساب')) ?></span>
          <span class="block text-xs text-ink-500"><?= e(t('لو قفلتها، محدش يقدر يسجل غير اللي معاه لينك دعوة.')) ?></span></span>
        </label>
        <label class="flex items-start gap-3">
          <input type="checkbox" name="maintenance" value="1" <?= setting('maintenance', '0') === '1' ? 'checked' : '' ?> class="mt-1 w-4 h-4">
          <span><span class="font-medium text-sm"><?= e(t('وضع الصيانة')) ?></span>
          <span class="block text-xs text-ink-500"><?= e(t('المنصة بتتقفل على الكل ما عدا مديري النظام. استخدمه وقت التحديثات.')) ?></span></span>
        </label>
        <label class="block"><span class="label"><?= e(t('رسالة الصيانة (اختياري)')) ?></span>
          <input name="maintenance_message" value="<?= e(setting('maintenance_message', '')) ?>" class="input" placeholder="<?= e(t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.')) ?>"></label>
      </div>

      <div class="card p-6 space-y-4 lg:col-span-2">
        <h2 class="font-semibold text-ink-900"><?= e(t('رسالة عامة لكل المستخدمين')) ?></h2>
        <textarea name="announcement" dir="auto" data-ai="auto_msg,improve,shorten,translate_en,translate_ar" rows="3" class="input" placeholder="<?= e(t('مثلاً: هيكون فيه تحديث يوم الجمعة الساعة 10 بالليل.')) ?>"><?= e(setting('announcement', '')) ?></textarea>
        <div class="flex flex-wrap items-center gap-4 text-sm">
          <label class="flex items-center gap-2"><input type="radio" name="announcement_type" value="info" <?= setting('announcement_type', 'info') !== 'warning' ? 'checked' : '' ?>> <?= e(t('معلومة')) ?></label>
          <label class="flex items-center gap-2"><input type="radio" name="announcement_type" value="warning" <?= setting('announcement_type', 'info') === 'warning' ? 'checked' : '' ?>> <?= e(t('تنبيه')) ?></label>
          <span class="text-xs text-ink-500"><?= e(t('بتظهر فوق كل الصفحات. امسح النص عشان تخفيها.')) ?></span>
        </div>
      </div>

      <div class="lg:col-span-2 flex items-center gap-3">
        <button class="btn-primary !px-8"><?= e(t('حفظ')) ?></button>
        <a href="setup.php" class="btn-ghost"><?= e(t('صفحة التحديث')) ?></a>
      </div>
    </form>

    <!-- وكيل AIPush على واتساب -->
    <?php $wc = wa_agent_cfg(); ?>
    <form method="post" id="wa-agent" class="card p-6 space-y-4 max-w-5xl mt-5">
      <?= csrf_field() ?>
      <div><h2 class="font-semibold text-ink-900"><?= e(t('وكيل AIPush على واتساب')) ?></h2>
        <p class="text-xs text-ink-500 mt-1"><?= e(t('الرقم الذي يراسله العملاء ليتحدثوا مع وكيل AIPush بالنص أو بالرسائل الصوتية. يعمل عبر Evolution API.')) ?></p></div>
      <div class="grid sm:grid-cols-2 gap-4">
        <label class="block"><span class="label"><?= e(t('رابط Evolution API')) ?></span><input name="wa_url" dir="ltr" class="input" value="<?= e($wc['url'] ?: 'https://web.hahireai.com') ?>"></label>
        <label class="block"><span class="label"><?= e(t('اسم الـ Instance')) ?></span><input name="wa_instance" dir="ltr" class="input" value="<?= e($wc['instance'] ?: 'aipush') ?>"></label>
        <label class="block"><span class="label"><?= e(t('مفتاح API')) ?></span><input name="wa_key" type="password" dir="ltr" autocomplete="off" class="input" placeholder="<?= e($wc['key'] !== '' ? t('محفوظ. اتركه فارغًا للإبقاء عليه') : '') ?>"></label>
        <label class="block"><span class="label"><?= e(t('المفتاح العام لخادم واتساب (لربط واتساب كل مستخدم)')) ?></span><input name="wa_evo_global" type="password" dir="ltr" autocomplete="off" class="input" placeholder="<?= e(decrypt_secret((string)setting('wa_evo_global', '')) !== '' ? t('محفوظ. اتركه فارغًا لإبقائه.') : 'AUTHENTICATION_API_KEY') ?>"></label>
        <div class="rounded-xl border border-ink-200 p-3 space-y-2"><b class="text-sm"><?= e(t('تسجيل الدخول بحساب Microsoft (لربط بريد الموظفين)')) ?></b>
          <p class="text-xs text-ink-500" dir="auto"><?= e(t('عنوان إعادة التوجيه (Redirect URI) في تطبيق Microsoft Entra:')) ?> <code dir="ltr"><?= e(uc_ms_redirect()) ?></code></p>
          <label class="block"><span class="label">Application (client) ID</span><input name="ms_client_id" dir="ltr" class="input" value="<?= e((string)setting('ms_client_id', '')) ?>"></label>
          <label class="block"><span class="label">Client secret (Value)</span><input name="ms_client_secret" type="password" dir="ltr" autocomplete="off" class="input" placeholder="<?= e(decrypt_secret((string)setting('ms_client_secret', '')) !== '' ? t('محفوظ. اتركه فارغًا لإبقائه.') : '') ?>"></label>
          <label class="block"><span class="label">Tenant ID (<?= e(t('اختياري')) ?>)</span><input name="ms_tenant" dir="ltr" class="input" placeholder="common" value="<?= e((string)setting('ms_tenant', '')) ?>"></label></div>
        <label class="block"><span class="label"><?= e(t('رقم الدعم على واتساب')) ?></span><input name="wa_number" dir="ltr" class="input" value="<?= e($wc['number'] ?: '966553019197') ?>"></label>
        <label class="block sm:col-span-2"><span class="label"><?= e(t('مفتاح Gemini للصوت (اختياري)')) ?></span><input name="wa_gemini" type="password" dir="ltr" autocomplete="off" class="input" placeholder="<?= e(setting('wa_agent_gemini', '') !== '' ? t('محفوظ. اتركه فارغًا للإبقاء عليه') : '') ?>"></label>
        <label class="block sm:col-span-2"><span class="label"><?= e(t('نموذج الذكاء الاصطناعي للوكيل (OpenRouter)')) ?></span><input name="wa_model" dir="ltr" class="input" value="<?= e((string)setting('wa_agent_model', '') ?: 'anthropic/claude-sonnet-5.5') ?>"></label>
      </div>
      <label class="block"><span class="label"><?= e(t('رابط الويبهوك')) ?></span><input readonly dir="ltr" class="input text-xs" value="<?= e(wa_agent_hook_url()) ?>" onclick="this.select()"></label>
      <div class="flex flex-wrap gap-3">
        <button name="action" value="wa_agent_save" class="btn-primary"><?= e(t('حفظ')) ?></button>
        <button name="action" value="wa_agent_hook" class="btn-ghost"><?= e(t('حفظ وضبط الويبهوك')) ?></button>
      </div>
    </form>

    <!-- إعدادات الإيميل (SMTP) -->
    <?php $sm = smtp_platform_config(); ?>
    <form method="post" id="smtp" class="card p-6 space-y-4 max-w-5xl mt-5">
      <?= csrf_field() ?>
      <div class="flex flex-wrap items-center gap-3">
        <div class="flex-1"><h2 class="font-semibold text-ink-900"><?= e(t('إعدادات الإيميل (SMTP)')) ?></h2>
          <p class="text-xs text-ink-500"><?= e(t('بيستخدمه البرنامج لإرسال التقارير والتنبيهات. لو سبته فاضي، الإيميلات بتتبعت من الاستضافة مباشرة وممكن توصل الـ Spam.')) ?></p></div>
        <span class="badge <?= $sm ? 'badge-green' : '' ?>"><?= e($sm ? t('متظبط') : t('مش متظبط')) ?></span>
      </div>
      <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <label class="block lg:col-span-2"><span class="label"><?= e(t('سيرفر SMTP')) ?></span>
          <input name="smtp_host" value="<?= e((string)setting('smtp_host', '')) ?>" class="input" dir="ltr" placeholder="smtp.gmail.com / mail.yourdomain.com"></label>
        <label class="block"><span class="label"><?= e(t('البورت')) ?></span>
          <input name="smtp_port" type="number" value="<?= e((string)setting('smtp_port', '587')) ?>" class="input" dir="ltr"></label>
        <label class="block"><span class="label"><?= e(t('التشفير')) ?></span>
          <select name="smtp_secure" class="input" id="smtpSecure">
            <?php $sec = (string)setting('smtp_secure', 'tls'); foreach (['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', 'none' => t('من غير تشفير (25)')] as $k => $l): ?>
              <option value="<?= $k ?>" <?= $sec === $k ? 'selected' : '' ?>><?= e($l) ?></option>
            <?php endforeach; ?>
          </select></label>
        <label class="block lg:col-span-2"><span class="label"><?= e(t('اسم المستخدم')) ?></span>
          <input name="smtp_user" value="<?= e((string)setting('smtp_user', '')) ?>" class="input" dir="ltr" autocomplete="off" placeholder="reports@yourdomain.com"></label>
        <label class="block lg:col-span-2"><span class="label"><?= e(t('كلمة السر')) ?></span>
          <input name="smtp_pass" type="password" class="input" dir="ltr" autocomplete="new-password" placeholder="<?= e(setting('smtp_pass', '') ? t('•••••••••• متخزن (اكتب جديد لو عاوز تغيره)') : '') ?>"></label>
        <label class="block lg:col-span-2"><span class="label"><?= e(t('إيميل المرسل')) ?></span>
          <input name="smtp_from" type="email" value="<?= e((string)setting('smtp_from', '')) ?>" class="input" dir="ltr" placeholder="reports@yourdomain.com"></label>
        <label class="block lg:col-span-2"><span class="label"><?= e(t('اسم المرسل')) ?></span>
          <input name="smtp_from_name" value="<?= e((string)setting('smtp_from_name', '')) ?>" class="input" placeholder="<?= e((string)setting('site_name', '')) ?>"></label>
      </div>
      <details class="text-xs text-ink-500">
        <summary class="cursor-pointer link"><?= e(t('بجيب البيانات دي منين؟')) ?></summary>
        <ul class="list-disc ps-5 mt-2 space-y-1">
          <li><?= e(t('إيميل على نفس الاستضافة (cPanel): السيرفر mail.دومينك، البورت 465 SSL، واسم المستخدم هو الإيميل كامل وكلمة سره.')) ?></li>
          <li><?= e(t('Gmail / Google Workspace: السيرفر smtp.gmail.com، البورت 587 TLS، وكلمة السر لازم تكون App Password مش كلمة سر الحساب.')) ?></li>
          <li><?= e(t('Outlook / Microsoft 365: السيرفر smtp.office365.com، البورت 587 TLS.')) ?></li>
        </ul>
      </details>
      <div class="flex flex-wrap items-end gap-3 pt-2 border-t border-ink-100">
        <button name="action" value="smtp_save" class="btn-primary"><?= e(t('حفظ')) ?></button>
        <label class="block flex-1 min-w-[14rem]"><span class="label"><?= e(t('ابعت تجربة لـ')) ?></span>
          <input name="test_to" type="email" value="<?= e((string)(current_user()['email'] ?? '')) ?>" class="input" dir="ltr"></label>
        <button name="action" value="smtp_test" class="btn-ghost"><?= e(t('حفظ وإرسال تجربة')) ?></button>
      </div>
      <script>
        document.getElementById('smtpSecure').addEventListener('change', function () {
          var p = document.querySelector('[name=smtp_port]'); var map = {tls: 587, ssl: 465, none: 25};
          if (['587', '465', '25', ''].indexOf(p.value) > -1) p.value = map[this.value];
        });
      </script>
    </form>
    <?php
});
