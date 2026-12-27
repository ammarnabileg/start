<?php
/** إدارة المنصة: إعدادات المنصة (لمدير النظام). كل قسم نموذج مستقل بإجراء خاص: حفظ قسم لا يمس غيره */
admin_only(); $intg = !empty($intg); $here = $intg ? 'admin_integrations' : 'system'; // الصفحتان تشتركان في المعالجة: الإعدادات هنا، والخدمات الخارجية في «تكاملات المنصة»

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = in_str($_POST, 'action', 20); $err = null; $msg = t('حُفظت الإعدادات.'); $sec = 'brand'; $log = '';
    $num = function (string $k, int $min, int $max) use (&$err): string { $v = in_str($_POST, $k, 9); if (!ctype_digit($v) || (int)$v < $min || (int)$v > $max) { $err = $err ?: t('اكتب رقمًا بين %s و%s.', $min, $max); return ''; } return (string)(int)$v; };
    /** سر: فارغ = يبقى كما هو، ومربع «حذف» يمسحه */
    $secret = function (string $field, string $key) { $v = in_str($_POST, $field, 500); if ($v !== '') save_setting($key, encrypt_secret($v)); elseif (!empty($_POST[$field . '_del'])) save_setting($key, ''); };
    /** رابط خدمة: القيمة المحفوظة تبقى مقبولة ولو كانت داخلية، والجديد عام وآمن فقط */
    $link = function (string $field, string $key) use (&$err): string { $u = rtrim(in_str($_POST, $field, 190), '/'); if ($u !== rtrim((string)setting($key, ''), '/')) $err = $err ?: service_url_error($u); return $u; };

    switch ($a) {
        case 'brand':
            $name = in_str($_POST, 'site_name', 100); if ($name === '') { $err = t('اكتب اسم المنصة.'); break; }
            $dir = ROOT_DIR . '/uploads/branding'; $icon = $dir . '/app-icon.png'; $f = $_FILES['app_icon'] ?? null;
            if ($f && ($f['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) {
                $info = ($f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name']) && filesize($f['tmp_name']) <= 3 * 1048576) ? @getimagesize($f['tmp_name']) : false;
                if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) { $err = t('الأيقونة يجب أن تكون صورة PNG أو JPG أو WebP أقل من 3 ميجابايت.'); break; }
                if (min($info[0], $info[1]) < 128 || max($info[0], $info[1]) > 4096) { $err = t('مقاس الأيقونة يجب أن يكون بين 128 و4096 بكسل.'); break; }
                $src = @imagecreatefromstring((string)file_get_contents($f['tmp_name'])); if (!$src) { $err = t('تعذّرت قراءة الصورة. جرّب صورة أخرى.'); break; }
                // نرسمها من جديد مربعة 512: لا يبقى من الملف المرفوع أي محتوى آخر
                $w = imagesx($src); $h = imagesy($src); $s = min($w, $h); $im = imagecreatetruecolor(512, 512); imagealphablending($im, false); imagesavealpha($im, true);
                imagecopyresampled($im, $src, 0, 0, (int)(($w - $s) / 2), (int)(($h - $s) / 2), 512, 512, $s, $s);
                if (!is_dir($dir)) @mkdir($dir, 0750, true);
                $tmp = $dir . '/.icon-' . bin2hex(random_bytes(4)); $ok = @imagepng($im, $tmp) && @rename($tmp, $icon); if (!$ok) { @unlink($tmp); $err = t('تعذّر حفظ الأيقونة. تأكد أن مجلد الرفع قابل للكتابة.'); break; }
                @chmod($icon, 0640); save_setting('app_icon', '1'); save_setting('app_icon_v', (string)time());
            } elseif (isset($_POST['app_icon_remove'])) { @unlink($icon); save_setting('app_icon', ''); save_setting('app_icon_v', (string)time()); }
            save_setting('site_name', $name);
            save_setting('default_lang', in_str($_POST, 'default_lang', 2) === 'ar' ? 'ar' : 'en'); save_setting('default_theme', in_str($_POST, 'default_theme', 5) === 'dark' ? 'dark' : 'light');
            break;
        case 'access': $sec = 'access';
            $m = isset($_POST['maintenance']) ? '1' : '0'; $su = isset($_POST['allow_signup']) ? '1' : '0';
            save_setting('allow_signup', $su); save_setting('maintenance', $m); save_setting('maintenance_message', in_str($_POST, 'maintenance_message', 500));
            $log = t('التسجيل: %s · الصيانة: %s', $su === '1' ? t('مفتوح') : t('مغلق'), $m === '1' ? t('مفعّلة') : t('متوقفة'));
            if ($m === '1') $msg = t('حُفظت الإعدادات، والمنصة الآن مغلقة أمام الجميع ما عدا مديري المنصة.');
            break;
        case 'announce': $sec = 'announce';
            save_setting('announcement', in_str($_POST, 'announcement', 1000)); save_setting('announcement_type', in_str($_POST, 'announcement_type', 10) === 'warning' ? 'warning' : 'info');
            $msg = in_str($_POST, 'announcement', 5) !== '' ? t('تظهر الرسالة الآن لكل المستخدمين.') : t('أُخفيت الرسالة العامة.');
            break;
        case 'grow': $sec = 'grow';
            $d = $num('grow_ai_daily', 0, 100000); $ip = $num('grow_ip', 1, 100); $ap = $num('grow_apollo_daily', 0, 100000);
            $gw = (int)in_str($_POST, 'grow_ws', 12);
            if ($gw) { $st = db()->prepare('SELECT 1 FROM workspaces w WHERE id = ? AND ' . ws_access_where('w')); $st->execute([$gw]); if (!$st->fetchColumn()) $err = t('الشركة المختارة غير نشطة.'); }
            if (!$err && isset($_POST['grow_ai']) && !$gw) $err = t('اختر الشركة التي تتحمل تكلفة الذكاء الاصطناعي أولًا.');
            if ($err) break;
            foreach (['grow_on' => isset($_POST['grow_on']) ? '1' : '0', 'grow_ai' => isset($_POST['grow_ai']) ? '1' : '0', 'grow_ai_daily' => $d, 'grow_ip' => $ip, 'grow_apollo_daily' => $ap, 'grow_ws' => (string)$gw] as $k => $v) save_setting($k, $v);
            break;
        case 'wa_save': case 'wa_hook': $sec = 'wa-agent';
            $u = $link('wa_url', 'wa_agent_url'); $no = preg_replace('/\D+/', '', in_str($_POST, 'wa_number', 30)); if ($no !== '' && !preg_match('/^[1-9]\d{7,14}$/', $no)) $err = $err ?: t('اكتب الرقم مع رمز الدولة، بلا أصفار في البداية.');
            if ($err) break;
            save_setting('wa_agent_url', $u); save_setting('wa_agent_instance', in_str($_POST, 'wa_instance', 120)); save_setting('wa_agent_number', $no); save_setting('wa_agent_model', in_str($_POST, 'wa_model', 120));
            $secret('wa_key', 'wa_agent_key'); $secret('wa_evo_global', 'wa_evo_global'); $secret('wa_gemini', 'wa_agent_gemini');
            $msg = t('حُفظت إعدادات واتساب.');
            if ($a === 'wa_hook') {
                if (!wa_agent_ready()) { $err = t('حُفظت القيم، لكن الربط يحتاج إلى الرابط واسم الجلسة والمفتاح والرقم معًا.'); break; }
                try { wa_agent_set_webhook(); $msg = t('حُفظت الإعدادات، والوكيل جاهز لاستقبال الرسائل.'); } catch (Throwable $ex) { error_log('wa hook: ' . $ex->getMessage()); $err = t('حُفظت القيم، لكن تعذّر الاتصال بخادم واتساب. راجع الرابط والمفتاح. التفاصيل في سجل أخطاء الخادم.'); }
            }
            break;
        case 'stock_save': $sec = 'stock';
            foreach (['pixabay' => ['', ['per_page' => 3]], 'pexels' => ['v1/curated', ['per_page' => 1]]] as $sp => [$spath, $sq]) {
                $v = in_str($_POST, 'stock_' . $sp, 200); if ($v === '') { if (!empty($_POST['stock_' . $sp . '_del'])) save_setting('stock_' . $sp . '_key', ''); continue; }
                try { stock_get($sp, $spath, $sq, $v); save_setting('stock_' . $sp . '_key', encrypt_secret($v)); } catch (Throwable $ex) { $err = $err ?: $ex->getMessage(); } // لا يُحفظ مفتاح لا يعمل
            }
            $msg = t('حُفظت الإعدادات، وتسري الآن على كل الشركات.'); break;
        case 'ms_save': $sec = 'ms';
            $id = in_str($_POST, 'ms_client_id', 80); $tn = in_str($_POST, 'ms_tenant', 80);
            if (($id !== '' && !preg_match('/^[0-9a-f-]{36}$/i', $id)) || ($tn !== '' && !preg_match('/^[a-z0-9.-]+$/i', $tn))) { $err = t('معرّف التطبيق أو المستأجر غير صحيح. انسخه كما هو من Microsoft Entra.'); break; }
            save_setting('ms_client_id', $id); save_setting('ms_tenant', $tn); $secret('ms_client_secret', 'ms_client_secret');
            break;
        case 'fx_save': $sec = 'fx';
            $u = $link('fx_render_url', 'fx_render_url'); if ($err) break;
            save_setting('fx_render_url', $u); $secret('fx_render_token', 'fx_render_token'); break;
        case 'smtp_save': case 'smtp_test': $sec = 'smtp';
            $host = strtolower(in_str($_POST, 'smtp_host', 190)); $from = in_str($_POST, 'smtp_from', 190); $user = in_str($_POST, 'smtp_user', 190); $port = $host === '' ? '587' : $num('smtp_port', 1, 65535); $scr = in_str($_POST, 'smtp_secure', 5);
            if ($host !== '' && !preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host)) $err = t('اكتب اسم الخادم فقط، مثل smtp.example.com، بلا https.');
            elseif ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) $err = t('بريد المرسل غير صحيح.');
            elseif ($host !== '' && $from === '' && !filter_var($user, FILTER_VALIDATE_EMAIL)) $err = t('اكتب بريد المرسل.');
            elseif (!in_array($scr, ['tls', 'ssl', 'none'], true)) $err = t('اختر نوع التشفير.');
            if ($err) break; // لا يُحفظ شيء إن كان أي حقل خاطئًا
            foreach (['smtp_host' => $host, 'smtp_port' => $port, 'smtp_secure' => $scr, 'smtp_user' => $user, 'smtp_from' => $from, 'smtp_from_name' => in_str($_POST, 'smtp_from_name', 120)] as $k => $v) save_setting($k, $v);
            if (($pw = in_pass('smtp_pass')) !== '') save_setting('smtp_pass', encrypt_secret($pw)); elseif (!empty($_POST['smtp_pass_del'])) save_setting('smtp_pass', '');
            $log = $host; $msg = t('حُفظت إعدادات البريد.');
            if ($a === 'smtp_test') {
                $to = in_str($_POST, 'test_to', 190) ?: (string)(current_user()['email'] ?? '');
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $err = t('حُفظت الإعدادات، لكن بريد التجربة غير صحيح.'); break; }
                try { send_mail($to, t('رسالة تجربة من %s', (string)setting('site_name', '')), '<div style="font-family:Tahoma,Arial,sans-serif;padding:20px" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><h2>' . e(t('إعدادات البريد تعمل')) . '</h2><p>' . e(t('وصول هذه الرسالة يعني أن التقارير والتنبيهات ستصل أيضًا.')) . '</p></div>', smtp_platform_config());
                    $msg = t('أُرسلت رسالة تجربة إلى %s. إن لم تجدها فراجع مجلد الرسائل غير المرغوبة.', $to);
                } catch (Throwable $ex) { $err = t('حُفظت الإعدادات، لكن فشل الإرسال: %s', mb_substr($ex->getMessage(), 0, 300)); }
            }
            break;
        default: $err = t('إجراء غير معروف.');
    }
    if (!$err || strpos($a, 'smtp') === 0 || strpos($a, 'wa_') === 0) log_activity('system.' . ($a === 'brand' ? 'update_settings' : ($a ?: 'unknown')), $log);
    flash($err ? 'error' : 'success', $err ?: $msg);
    redirect(url($here) . '#' . $sec);
}

$wsList = db()->query('SELECT w.id, w.name FROM workspaces w WHERE ' . ws_access_where('w') . ' ORDER BY w.name')->fetchAll();
render($intg ? t('تكاملات المنصة') : t('إعدادات المنصة'), $here, function () use ($wsList, $intg) {
    $gc = grow_cfg(); $gs = grow_stats(); $wc = wa_agent_cfg(); $sm = smtp_platform_config(); $S = function (string $k, string $d = '') { return (string)setting($k, $d); };
    $in = function (string $n, string $l, string $v, string $attr = '', string $hint = '') { return '<label class="block"><span class="label">' . e($l) . '</span><input name="' . $n . '" value="' . e($v) . '" class="input" ' . $attr . '>' . ($hint !== '' ? '<span class="block text-xs text-ink-500 mt-1">' . e($hint) . '</span>' : '') . '</label>'; };
    $sec = function (string $n, string $l, bool $has) { return '<div><label class="block"><span class="label">' . e($l) . '</span><input name="' . $n . '" type="password" dir="ltr" autocomplete="new-password" class="input" placeholder="' . e($has ? t('محفوظ. اتركه فارغًا للإبقاء عليه') : t('غير محفوظ')) . '"></label>' . ($has ? '<label class="flex items-center gap-1.5 text-xs text-ink-500 mt-1"><input type="checkbox" name="' . $n . '_del" value="1"> ' . e(t('حذف القيمة المحفوظة')) . '</label>' : '') . '</div>'; };
    $open = function (string $id, string $title, string $p, string $extra = '') { echo '<form method="post" id="' . $id . '" class="card p-6 space-y-4 scroll-mt-24" aria-labelledby="' . $id . '-h" ' . $extra . '>' . csrf_field() . '<div><h2 id="' . $id . '-h" class="font-bold text-ink-900">' . e($title) . '</h2><p class="text-sm text-ink-500 mt-1">' . e($p) . '</p></div>'; };
    $save = function (string $a) { return '<button name="action" value="' . $a . '" class="btn-primary">' . e(t('حفظ')) . '</button>'; };
    $secs = $intg ? ['stock' => t('الصور والفيديو'), 'smtp' => t('البريد'), 'wa-agent' => t('واتساب'), 'ms' => 'Microsoft', 'fx' => t('مؤثرات النص')]
        : ['brand' => t('الهوية'), 'access' => t('الدخول والصيانة'), 'announce' => t('رسالة عامة'), 'grow' => t('أداة النمو')];
    $vidOn = (bool)stock_sources('video');
    ?>
    <?php if ($intg): ?>
    <header class="ui-head"><div><h1><?= e(t('تكاملات المنصة')) ?></h1><p><?= e(t('خدمات تربطها مرة واحدة فتعمل لكل الشركات. لا ترى الشركات هذه الصفحة ولا أسماء المصادر.')) ?></p></div></header>
    <div class="ig-grid"><?php foreach ([['stock', 'image', t('صور مجانية'), t('بحث وحفظ في المكتبة والمصمم.'), true, t('تعمل دون مفتاح')], ['stock', 'film', t('فيديوهات مجانية'), t('تظهر للشركات بعد إضافة مفتاح واحد مجاني.'), $vidOn, ''], ['smtp', 'mail', t('البريد'), t('التقارير والتنبيهات واستعادة كلمة المرور.'), (bool)$sm, ''], ['wa-agent', 'chat', t('واتساب'), t('الوكيل الذي يراسله العملاء.'), wa_agent_ready(), ''], ['ms', 'users', 'Microsoft', t('ربط بريد الموظفين بتسجيل الدخول.'), $S('ms_client_id') !== '' && $S('ms_client_secret') !== '', ''], ['fx', 'spark', t('مؤثرات النص'), t('عناوين بمؤثرات في المصمم.'), $S('fx_render_url') !== '', '']] as [$k, $ic, $l, $d, $on, $st]): ?>
      <a href="#<?= $k ?>" class="ig-c <?= $on ? 'on' : '' ?>"><b><?= ui_icon($ic, 'w-5 h-5') ?><?= e($l) ?></b><p><?= e($d) ?></p><small><?= e($st ?: ($on ? t('مضبوط') : t('غير مضبوط'))) ?></small></a>
    <?php endforeach; ?></div>
    <?php else: ?>
    <header class="ui-head"><div><h1><?= e(t('إعدادات المنصة')) ?></h1><p><?= e(t('تسري على كل الشركات. لكل قسم زر حفظ خاص به.')) ?></p></div><div><a href="setup.php" class="btn-ghost"><?= e(t('صفحة تحديث المنصة')) ?></a></div></header>
    <?php endif; ?>
    <nav class="ui-tabs mb-5" aria-label="<?= e(t('أقسام الإعدادات')) ?>"><?php foreach ($secs as $k => $l): ?><a href="#<?= $k ?>"><?= e($l) ?></a><?php endforeach; ?></nav>
    <div class="space-y-5 max-w-4xl">
    <?php if (!$intg): ?>
    <?php $open('brand', t('الهوية والافتراضيات'), t('الاسم والأيقونة، وما يراه من لم يختر لغة أو مظهرًا بنفسه.'), 'enctype="multipart/form-data"'); ?>
      <?= $in('site_name', t('اسم المنصة'), $S('site_name'), 'required maxlength="100"') ?>
      <div class="flex items-center gap-4"><img src="<?= e(url('appicon', ['s' => 96, 'v' => $S('app_icon_v', '1')])) ?>" alt="<?= e(t('أيقونة التطبيق الحالية')) ?>" width="64" height="64" class="w-16 h-16 rounded-2xl border border-ink-200 object-cover">
        <div class="min-w-0 flex-1"><label class="block"><span class="label"><?= e(t('أيقونة التطبيق')) ?></span><input type="file" name="app_icon" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm"></label>
          <span class="block text-xs text-ink-500 mt-1"><?= e(t('مربعة، 512 بكسل أو أكثر، وأقل من 3 ميجابايت. من دونها نرسم أيقونة من أول حرف في الاسم.')) ?></span>
          <?php if ($S('app_icon') === '1'): ?><label class="flex items-center gap-1.5 text-xs text-ink-500 mt-1"><input type="checkbox" name="app_icon_remove" value="1"> <?= e(t('حذف الأيقونة والعودة إلى المولّدة')) ?></label><?php endif; ?></div></div>
      <div class="grid sm:grid-cols-2 gap-3"><?php foreach ([['default_lang', t('اللغة الافتراضية'), 'en', ['en' => 'English', 'ar' => 'العربية']], ['default_theme', t('المظهر الافتراضي'), 'light', ['light' => t('فاتح'), 'dark' => t('داكن')]]] as [$n, $l, $df, $o]): ?>
        <label class="block"><span class="label"><?= e($l) ?></span><select name="<?= $n ?>" class="input"><?php foreach ($o as $k => $x): ?><option value="<?= $k ?>" <?= $S($n, $df) === $k ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select></label><?php endforeach; ?></div>
      <?= $save('brand') ?></form>

    <?php $open('access', t('الدخول والصيانة'), t('من يمكنه إنشاء حساب، ومتى تُغلق المنصة للتحديث.'), $S('maintenance', '0') === '1' ? '' : 'data-confirm="' . e(t('تفعيل وضع الصيانة؟ ستُغلق المنصة أمام كل المستخدمين فورًا، ما عدا مديري المنصة.')) . '" data-confirm-if="[name=maintenance]:checked"'); ?>
      <?php foreach ([['allow_signup', '1', t('السماح لأي شخص بإنشاء حساب'), t('عند إغلاقه لا يسجّل إلا من لديه رابط دعوة.')], ['maintenance', '0', t('وضع الصيانة'), t('تُغلق المنصة أمام الجميع ما عدا مديريها.')]] as [$n, $df, $l, $h]): ?>
        <label class="flex items-start gap-3"><input type="checkbox" name="<?= $n ?>" value="1" <?= $S($n, $df) === '1' ? 'checked' : '' ?> class="mt-1"><span><span class="font-medium text-sm"><?= e($l) ?></span><span class="block text-xs text-ink-500"><?= e($h) ?></span></span></label><?php endforeach; ?>
      <?= $in('maintenance_message', t('رسالة الصيانة (اختيارية)'), $S('maintenance_message'), 'maxlength="500" placeholder="' . e(t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.')) . '"') . $save('access') ?></form>

    <?php $open('announce', t('رسالة عامة لكل المستخدمين'), t('تظهر أعلى كل الصفحات. امسح النص لإخفائها.')); ?>
      <label class="block"><span class="label"><?= e(t('نص الرسالة')) ?></span><textarea name="announcement" dir="auto" data-ai="auto_msg,improve,shorten,translate_en,translate_ar" rows="3" maxlength="1000" class="input" placeholder="<?= e(t('مثال: تحديث للمنصة يوم الجمعة الساعة 10 مساءً.')) ?>"><?= e($S('announcement')) ?></textarea></label>
      <fieldset class="flex flex-wrap gap-4 text-sm"><legend class="label"><?= e(t('النوع')) ?></legend><?php foreach (['info' => t('معلومة'), 'warning' => t('تنبيه مهم')] as $k => $l): ?><label class="flex items-center gap-2"><input type="radio" name="announcement_type" value="<?= $k ?>" <?= $S('announcement_type', 'info') === $k ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?></fieldset>
      <?= $save('announce') ?></form>

    <?php else: ?>
    <?php $open('stock', t('مكتبة الصور والفيديو المجانية'), t('تظهر للشركات كميزة من المنصة في مكتبة الوسائط والمصمم، دون اسم المصدر. الصور تعمل دون مفتاح، والفيديو يحتاج مفتاحًا واحدًا على الأقل.')); ?>
      <div class="grid sm:grid-cols-2 gap-3"><?= $sec('stock_pixabay', t('مفتاح %s', 'Pixabay'), stock_key('pixabay') !== '') . $sec('stock_pexels', t('مفتاح %s', 'Pexels'), stock_key('pexels') !== '') ?></div>
      <p class="text-sm text-ink-600"><?= e(t('المفتاح مجاني من')) ?> <a class="link" dir="ltr" href="https://pixabay.com/api/docs/" target="_blank" rel="noopener">pixabay.com/api/docs</a>. <?= e(t('نجرّب المفتاح قبل حفظه.')) ?></p>
      <p class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm px-4 py-2.5"><?= e(t('تنبيه: شروط Pixabay وPexels تطلب ذكر المصدر عند عرض نتائج البحث. الصور التي تعمل دون مفتاح من الملكية العامة ولا تتطلب ذلك.')) ?></p>
      <?= $save('stock_save') ?></form>

    <?php $open('smtp', t('إعدادات البريد (SMTP)'), $sm ? t('مضبوطة. تُستخدم لإرسال التقارير والتنبيهات وروابط استعادة كلمة المرور.') : t('غير مضبوطة: تُرسل الرسائل من الاستضافة مباشرة، وقد تصل إلى الرسائل غير المرغوبة.')); ?>
      <div class="grid sm:grid-cols-2 gap-3">
        <?= $in('smtp_host', t('خادم SMTP'), $S('smtp_host'), 'dir="ltr" maxlength="190" placeholder="smtp.example.com"') ?>
        <div class="grid grid-cols-2 gap-3"><?= $in('smtp_port', t('المنفذ'), $S('smtp_port', '587'), 'type="number" min="1" max="65535" dir="ltr"') ?>
          <label class="block"><span class="label"><?= e(t('التشفير')) ?></span><select name="smtp_secure" class="input" id="smtpSecure"><?php foreach (['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', 'none' => t('بلا تشفير (25)')] as $k => $l): ?><option value="<?= $k ?>" <?= $S('smtp_secure', 'tls') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label></div>
        <?= $in('smtp_user', t('اسم المستخدم'), $S('smtp_user'), 'dir="ltr" autocomplete="off" maxlength="190"') . $sec('smtp_pass', t('كلمة المرور'), $S('smtp_pass') !== '') . $in('smtp_from', t('بريد المرسل'), $S('smtp_from'), 'type="email" dir="ltr" maxlength="190"') . $in('smtp_from_name', t('اسم المرسل'), $S('smtp_from_name'), 'maxlength="120" placeholder="' . e($S('site_name')) . '"') ?></div>
      <details class="text-sm text-ink-600"><summary class="cursor-pointer"><?= e(t('من أين أحصل على هذه البيانات؟')) ?></summary><ul class="list-disc ps-5 mt-2 space-y-1"><li><?= e(t('بريد على الاستضافة نفسها: الخادم mail متبوعًا بنطاقك، والمنفذ 465 مع SSL، واسم المستخدم هو البريد كاملًا.')) ?></li><li><?= e(t('Google Workspace وGmail: الخادم smtp.gmail.com، والمنفذ 587 مع TLS، وكلمة مرور تطبيق (App Password) لا كلمة مرور الحساب.')) ?></li><li><?= e(t('Microsoft 365: الخادم smtp.office365.com، والمنفذ 587 مع TLS.')) ?></li></ul></details>
      <div class="flex flex-wrap items-end gap-3 pt-3 border-t border-ink-100"><?= $save('smtp_save') . '<div class="flex-1 min-w-[14rem]">' . $in('test_to', t('إرسال رسالة تجربة إلى'), (string)(current_user()['email'] ?? ''), 'type="email" dir="ltr"') . '</div>' ?><button name="action" value="smtp_test" class="btn-ghost"><?= e(t('حفظ وإرسال تجربة')) ?></button></div></form>

    <?php $open('wa-agent', t('وكيل المنصة على واتساب'), t('الرقم الذي يراسله العملاء ليتحدثوا مع الوكيل بالنص أو بالصوت، ويعمل عبر Evolution API.')); ?>
      <div class="grid sm:grid-cols-2 gap-3"><?= $in('wa_url', t('رابط Evolution API'), $wc['url'], 'dir="ltr" maxlength="190" placeholder="https://"') . $in('wa_instance', t('اسم الجلسة (Instance)'), $wc['instance'], 'dir="ltr" maxlength="120"') . $sec('wa_key', t('مفتاح الجلسة'), $wc['key'] !== '') . $sec('wa_evo_global', t('المفتاح العام للخادم (لربط واتساب كل مستخدم)'), $S('wa_evo_global') !== '')
        . $in('wa_number', t('رقم الدعم على واتساب'), $wc['number'], 'dir="ltr" inputmode="tel" maxlength="30" placeholder="9665XXXXXXXX"', t('مع رمز الدولة. يظهر أيضًا في صفحة حالة طلب الشركة.')) . $sec('wa_gemini', t('مفتاح Gemini لتحويل الصوت (اختياري)'), $S('wa_agent_gemini') !== '') . $in('wa_model', t('نموذج الذكاء الاصطناعي (OpenRouter)'), $S('wa_agent_model'), 'dir="ltr" maxlength="120"', t('اتركه فارغًا لاستخدام النموذج الافتراضي.')) ?></div>
      <div class="block"><span class="label"><?= e(t('رابط استقبال الرسائل (سري)')) ?></span><button type="button" class="btn-ghost" data-copy="<?= e(wa_agent_hook_url()) ?>" data-done="<?= e(t('نُسخ')) ?>"><?= e(t('نسخ الرابط')) ?></button></div>
      <div class="flex flex-wrap gap-3"><?= $save('wa_save') ?><button name="action" value="wa_hook" class="btn-ghost"><?= e(t('حفظ وربط الاستقبال')) ?></button></div></form>

    <?php $open('ms', t('ربط بريد الموظفين بحساب Microsoft'), t('يتيح لكل موظف ربط بريده بتسجيل الدخول بدل كلمة المرور.')); ?>
      <p class="text-sm text-ink-600"><?= e(t('عنوان إعادة التوجيه الذي تضعه في تطبيق Microsoft Entra:')) ?> <code dir="ltr" class="break-all"><?= e(uc_ms_redirect()) ?></code> <button type="button" class="link text-sm" data-copy="<?= e(uc_ms_redirect()) ?>" data-done="<?= e(t('نُسخ')) ?>"><?= e(t('نسخ')) ?></button></p>
      <div class="grid sm:grid-cols-2 gap-3"><?= $in('ms_client_id', 'Application (client) ID', $S('ms_client_id'), 'dir="ltr" maxlength="80"') . $sec('ms_client_secret', 'Client secret (Value)', $S('ms_client_secret') !== '') . $in('ms_tenant', t('Tenant ID (اختياري)'), $S('ms_tenant'), 'dir="ltr" placeholder="common" maxlength="80"') ?></div><?= $save('ms_save') ?></form>

    <?php endif; if (!$intg): ?>
    <?php $open('grow', t('أداة خطة النمو المجانية للزوار'), t('أداة عامة على الصفحة الرئيسية، ولها حدود يومية للتحكم في التكلفة.')); ?>
      <?= ui_kpis([[(int)$gs['runs'], t('تشغيلات اليوم')], [(int)$gs['visitors'], t('زوار اليوم')], [(int)$gs['ai'] . ' / ' . (int)$gc['ai_daily'], t('طلبات الذكاء الاصطناعي')], [(int)$gs['apollo'] . ' / ' . (int)$gc['apollo_daily'], t('عمليات بحث Apollo')]]) ?>
      <?php if ($S('grow_apollo_err') !== ''): ?><p class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm p-3"><?= e(t('آخر مشكلة في بحث Apollo:')) ?> <?= e($S('grow_apollo_err')) ?></p><?php endif; ?>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="grow_on" value="1" <?= $gc['on'] ? 'checked' : '' ?>> <?= e(t('الأداة متاحة للزوار (عند إيقافها ينقل النموذج إلى التسجيل)')) ?></label>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="grow_ai" value="1" <?= $gc['ai'] ? 'checked' : '' ?>> <?= e(t('استخدام الذكاء الاصطناعي (نتائج أدق بتكلفة لكل زائر)')) ?></label>
      <label class="block"><span class="label"><?= e(t('الشركة التي تتحمل التكلفة وتُستخدم مفاتيحها')) ?></span><select name="grow_ws" class="input"><option value="0"><?= e(t('لا شيء (نسخة مجانية بلا ذكاء اصطناعي ولا Apollo)')) ?></option><?php foreach ($wsList as $w): ?><option value="<?= (int)$w['id'] ?>" <?= (int)$w['id'] === $gc['ws'] ? 'selected' : '' ?>><?= e($w['name']) ?></option><?php endforeach; ?></select></label>
      <div class="grid sm:grid-cols-3 gap-3"><?= $in('grow_ai_daily', t('طلبات الذكاء الاصطناعي في اليوم'), (string)$gc['ai_daily'], 'type="number" min="0" max="100000" required dir="ltr"') . $in('grow_ip', t('محاولات كل زائر في اليوم'), (string)$gc['ip'], 'type="number" min="1" max="100" required dir="ltr"') . $in('grow_apollo_daily', t('عمليات بحث Apollo في اليوم'), (string)$gc['apollo_daily'], 'type="number" min="0" max="100000" required dir="ltr"') ?></div>
      <div class="flex gap-3"><?= $save('grow') ?><a href="<?= e(url('grow')) ?>" target="_blank" rel="noopener" class="btn-ghost"><?= e(t('فتح الأداة')) ?></a></div></form>

    <?php else: ?>
    <?php $open('fx', t('خدمة مؤثرات النص'), t('خادم يرسم عناوين التصاميم بمؤثرات مثل الذهبي والنيون. اتركه فارغًا لاستخدام الرسم الأساسي.')); ?>
      <div class="grid sm:grid-cols-2 gap-3"><?= $in('fx_render_url', t('رابط الخدمة'), $S('fx_render_url'), 'dir="ltr" maxlength="190" placeholder="https://fx.example.com"') . $sec('fx_render_token', t('رمز الوصول'), $S('fx_render_token') !== '') ?></div><?= $save('fx_save') ?></form>
    <?php endif; ?>
    </div>
    <script>
      var ss = document.getElementById('smtpSecure'); if (ss) ss.addEventListener('change', function () { var p = this.form.smtp_port, m = { tls: '587', ssl: '465', none: '25' }; if (['587', '465', '25', ''].indexOf(p.value) > -1) p.value = m[this.value]; });
      (function () { var l = document.querySelectorAll('.ui-tabs a[href^="#"]'); function s() { l.forEach(function (a) { var on = a.hash === (location.hash || '#brand'); a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); }); } addEventListener('hashchange', s); s(); })();
    </script>
    <?= adm_js() ?>
    <?php
}, ['hideTitle' => true]);
