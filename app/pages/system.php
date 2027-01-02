<?php
/** إدارة المنصة: إعدادات المنصة (لمدير النظام). كل قسم نموذج مستقل بإجراء خاص: حفظ قسم لا يمس غيره */
admin_only(); $intg = !empty($intg); $here = $intg ? 'admin_integrations' : 'system'; // الصفحتان تشتركان في المعالجة: الإعدادات هنا، والخدمات الخارجية في «تكاملات المنصة»

// بصمة كل قسم: من فتح الصفحة قبل تعديل مدير آخر لا يمسح تعديله
$sysKeys = ['brand' => ['site_name', 'app_icon', 'app_icon_v', 'default_lang', 'default_theme'], 'csp' => ['csp_mode'], 'access' => ['allow_signup', 'login_link', 'maintenance', 'maintenance_message'], 'announce' => ['announcement', 'announcement_type', 'announcement_until'], 'grow' => ['grow_on', 'grow_ai', 'grow_ai_daily', 'grow_ip', 'grow_apollo_daily', 'grow_ws']];
$sysRev = function (string $s) use ($sysKeys): string { return substr(sha1((string)json_encode(array_map(function ($k) { return (string)setting($k, ''); }, $sysKeys[$s] ?? []))), 0, 12); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = in_str($_POST, 'action', 20); $err = null; $msg = t('حُفظت الإعدادات.'); $sec = 'brand'; $log = '';
    $num = function (string $k, int $min, int $max) use (&$err): string { $v = in_str($_POST, $k, 9); if (!ctype_digit($v) || (int)$v < $min || (int)$v > $max) { $err = $err ?: t('اكتب رقمًا بين %s و%s.', $min, $max); return ''; } return (string)(int)$v; };
    /** سر: فارغ = يبقى كما هو، ومربع «حذف» يمسحه */
    $secret = function (string $field, string $key) { $v = in_str($_POST, $field, 500); if ($v !== '') save_setting($key, encrypt_secret($v)); elseif (!empty($_POST[$field . '_del'])) save_setting($key, ''); };
    /** تغيّر الخادم: السر المحفوظ لا يُرسل إلى غير من أُعطي له، فيُكتب من جديد أو يُحذف */
    $keep = function (array $f): ?string { foreach ($f as $in => $k) if ((string)setting($k, '') !== '' && in_pass($in) === '' && empty($_POST[$in . '_del'])) return t('غيّرت الخادم، فاكتب كلمة المرور أو المفتاح من جديد. لا تُرسل القيمة القديمة إلى خادم آخر. لم يُحفظ شيء.'); return null; };
    /** رابط خدمة: القيمة المحفوظة تبقى مقبولة ولو كانت داخلية، والجديد عام وآمن فقط */
    $link = function (string $field, string $key) use (&$err): string { $u = rtrim(in_str($_POST, $field, 190), '/'); if ($u !== rtrim((string)setting($key, ''), '/')) $err = $err ?: service_url_error($u); return $u; };

    $was0 = []; foreach ($sysKeys[$a] ?? [] as $k) $was0[$k] = (string)setting($k, '');
    if (isset($sysKeys[$a]) && in_str($_POST, '_rev', 12) !== '' && in_str($_POST, '_rev', 12) !== $sysRev($a)) { flash('error', t('عدّل مدير آخر هذا القسم بعد أن فتحت الصفحة، فلم يُحفظ شيء. حدّث الصفحة ثم أعد تعديلك.')); redirect(url($here) . '#' . $a); }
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
            foreach (['default_lang' => ['ar', 'en'], 'default_theme' => ['light', 'dark']] as $k => $ok) if (in_array($v = in_str($_POST, $k, 5), $ok, true)) save_setting($k, $v); // الحقل الغائب لا يغيّر المحفوظ
            break;
        case 'access': $sec = 'access';
            $m = isset($_POST['maintenance']) ? '1' : '0'; $su = isset($_POST['allow_signup']) ? '1' : '0';
            save_setting('allow_signup', $su); save_setting('login_link', isset($_POST['login_link']) ? '1' : '0'); save_setting('maintenance', $m); save_setting('maintenance_message', in_str($_POST, 'maintenance_message', 500));
            $log = t('التسجيل: %s · الصيانة: %s', $su === '1' ? t('مفتوح') : t('مغلق'), $m === '1' ? t('مفعّلة') : t('متوقفة'));
            if ($m === '1') $msg = t('حُفظت الإعدادات، والمنصة الآن مغلقة أمام الجميع ما عدا مديري المنصة.');
            break;
        case 'csp': case 'csp_clear': case 'libs': $sec = 'csp';
            if ($a === 'csp_clear') { save_setting('csp_log', ''); $msg = t('مُسح السجل.'); }
            elseif ($a === 'libs') { $lr = libs_check(); if ($lr === null) $err = t('تعذّر الوصول إلى قاعدة الثغرات. حاول لاحقًا.'); else $msg = $lr ? t('وُجدت ثغرات منشورة: %s', $lr) : t('لا ثغرات منشورة في إصداراتنا.'); }
            else { $cm = in_str($_POST, 'csp_mode', 10) === 'enforce' ? 'enforce' : 'report'; save_setting('csp_mode', $cm); $log = $cm; }
            break;
        case 'links': $sec = 'links'; $on = isset($_POST['clean_urls']) ? '1' : '0';
            save_setting('clean_urls', $on); $log = $on === '1' ? t('مفعّلة') : t('متوقفة');
            $msg = $on === '1' ? t('الروابط المختصرة مفعّلة الآن في كل الصفحات.') : t('عادت الروابط إلى الشكل الأصلي. الروابط المختصرة التي شاركتها تبقى تعمل.');
            break;
        case 'announce': $sec = 'announce';
            $raw = is_string($_POST['announcement'] ?? null) ? $_POST['announcement'] : ''; $txt = trim((string)preg_replace('/^[\s\p{Cf}\p{Z}]+|[\s\p{Cf}\p{Z}]+$/u', '', $raw));
            if (mb_strlen($txt) > 1000) { $err = t('الرسالة أطول من 1000 حرف. اختصرها ثم احفظ.'); break; }
            $dur = in_str($_POST, 'announcement_for', 5); if ($dur !== 'keep') save_setting('announcement_until', in_array($dur, ['1', '3', '7', '30'], true) && $txt !== '' ? (string)(time() + (int)$dur * 86400) : '');
            save_setting('announcement', $txt); save_setting('announcement_type', in_str($_POST, 'announcement_type', 10) === 'warning' ? 'warning' : 'info');
            $msg = $txt !== '' ? t('تظهر الرسالة الآن لكل المستخدمين.') : t('أُخفيت الرسالة العامة.');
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
            $u = $link('wa_url', 'wa_agent_url'); $mv = $u !== rtrim((string)setting('wa_agent_url', ''), '/'); if ($mv && !$err) $err = $keep(['wa_key' => 'wa_agent_key', 'wa_evo_global' => 'wa_evo_global']) ?: admin_password_error(); $no = preg_replace('/\D+/', '', in_str($_POST, 'wa_number', 30)); if ($no !== '' && !preg_match('/^[1-9]\d{7,14}$/', $no)) $err = $err ?: t('اكتب الرقم مع رمز الدولة، بلا أصفار في البداية.');
            if ($err) break;
            save_setting('wa_agent_url', $u); save_setting('wa_agent_instance', in_str($_POST, 'wa_instance', 120)); save_setting('wa_agent_number', $no); save_setting('wa_agent_model', in_str($_POST, 'wa_model', 120));
            $secret('wa_key', 'wa_agent_key'); $secret('wa_evo_global', 'wa_evo_global'); $secret('wa_gemini', 'wa_agent_gemini');
            $msg = t('حُفظت إعدادات واتساب.');
            if ($a === 'wa_hook') {
                if (!wa_agent_ready()) { $err = t('حُفظت القيم، لكن الربط يحتاج إلى الرابط واسم الجلسة والمفتاح والرقم معًا.'); break; }
                try { sess_free(function () { wa_agent_set_webhook(); }); $msg = t('حُفظت الإعدادات، والوكيل جاهز لاستقبال الرسائل.'); } catch (Throwable $ex) { error_log('wa hook: ' . $ex->getMessage()); $err = t('حُفظت القيم، لكن تعذّر الاتصال بخادم واتساب. راجع الرابط والمفتاح. التفاصيل في سجل أخطاء الخادم.'); }
            }
            break;
        case 'stock_save': $sec = isset($_POST['stock_pexels']) ? 'pexels' : 'pixabay';
            foreach (['pixabay' => ['', ['per_page' => 3]], 'pexels' => ['v1/curated', ['per_page' => 1]]] as $sp => [$spath, $sq]) {
                $v = in_str($_POST, 'stock_' . $sp, 200); if ($v === '') { if (!empty($_POST['stock_' . $sp . '_del'])) save_setting('stock_' . $sp . '_key', ''); continue; }
                try { stock_get($sp, $spath, $sq, $v); save_setting('stock_' . $sp . '_key', encrypt_secret($v)); } catch (Throwable $ex) { $err = $err ?: $ex->getMessage(); } // لا يُحفظ مفتاح لا يعمل
            }
            $msg = t('حُفظت الإعدادات، وتسري الآن على كل الشركات.'); break;
        case 'off': // إلغاء ربط خدمة: يمسح مفاتيحها فقط ويبقي بقية القيم لإعادة الربط
            $sec = in_str($_POST, 'svc', 20); $offs = ['pixabay' => ['stock_pixabay_key'], 'pexels' => ['stock_pexels_key'], 'smtp' => ['smtp_host', 'smtp_pass'], 'wa-agent' => ['wa_agent_key'], 'fx' => ['fx_render_url', 'fx_render_token']];
            if (!$intg || !isset($offs[$sec])) { $err = t('إجراء غير معروف.'); break; }
            if ($sec === 'wa-agent' && wa_agent_ready()) { try { sess_free(function () { wa_agent_api('POST', '/webhook/set/{instance}', ['webhook' => ['enabled' => false, 'url' => wa_agent_hook_url(), 'events' => ['MESSAGES_UPSERT']]]); }); } catch (Throwable $ex) { error_log('wa unhook: ' . $ex->getMessage()); } } // يوقف الإرسال من جهة الخادم أيضًا
            foreach ($offs[$sec] as $k) save_setting($k, ''); $log = $sec; $msg = t('أُلغي ربط الخدمة.'); break;
        case 'fx_save': $sec = 'fx';
            $u = $link('fx_render_url', 'fx_render_url'); if (!$err && $u !== rtrim((string)setting('fx_render_url', ''), '/')) $err = $keep(['fx_render_token' => 'fx_render_token']) ?: admin_password_error(); if ($err) break;
            save_setting('fx_render_url', $u); $secret('fx_render_token', 'fx_render_token'); break;
        case 'smtp_save': case 'smtp_test': $sec = 'smtp';
            $host = strtolower(in_str($_POST, 'smtp_host', 190)); $from = in_str($_POST, 'smtp_from', 190); $user = in_str($_POST, 'smtp_user', 190); $port = $host === '' ? '587' : $num('smtp_port', 1, 65535); $scr = in_str($_POST, 'smtp_secure', 5);
            if ($host !== '' && !preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host)) $err = t('اكتب اسم الخادم فقط، مثل smtp.example.com، بلا https.');
            elseif ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) $err = t('بريد المرسل غير صحيح.');
            elseif ($host !== '' && $from === '' && !filter_var($user, FILTER_VALIDATE_EMAIL)) $err = t('اكتب بريد المرسل.');
            elseif (!in_array($scr, ['tls', 'ssl', 'none'], true)) $err = t('اختر نوع التشفير.');
            // روابط استعادة كلمات المرور تمر من هذا الخادم: تغييره يطلب كلمة مرور المدير، ولا تُرسل كلمة مرور الخادم القديم إلى الجديد
            $was = [strtolower((string)setting('smtp_host', '')), (string)setting('smtp_port', '587'), (string)setting('smtp_secure', 'tls'), (string)setting('smtp_user', '')];
            if (!$err && $was !== [$host, $port, $scr, $user]) $err = $keep(['smtp_pass' => 'smtp_pass']) ?: admin_password_error();
            if ($err) break; // لا يُحفظ شيء إن كان أي حقل خاطئًا
            foreach (['smtp_host' => $host, 'smtp_port' => $port, 'smtp_secure' => $scr, 'smtp_user' => $user, 'smtp_from' => $from, 'smtp_from_name' => in_str($_POST, 'smtp_from_name', 120)] as $k => $v) save_setting($k, $v);
            if (($pw = in_pass('smtp_pass')) !== '') save_setting('smtp_pass', encrypt_secret($pw)); elseif (!empty($_POST['smtp_pass_del'])) save_setting('smtp_pass', '');
            $log = $host; $msg = t('حُفظت إعدادات البريد.');
            if ($a === 'smtp_test') {
                $to = in_str($_POST, 'test_to', 190) ?: (string)(current_user()['email'] ?? '');
                if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $err = t('حُفظت الإعدادات، لكن بريد التجربة غير صحيح.'); break; }
                try { sess_free(function () use ($to) { send_mail($to, t('رسالة تجربة من %s', (string)setting('site_name', '')), '<div style="font-family:Tahoma,Arial,sans-serif;padding:20px" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '"><h2>' . e(t('إعدادات البريد تعمل')) . '</h2><p>' . e(t('وصول هذه الرسالة يعني أن التقارير والتنبيهات ستصل أيضًا.')) . '</p></div>', smtp_platform_config()); });
                    $msg = t('أُرسلت رسالة تجربة إلى %s. إن لم تجدها فراجع مجلد الرسائل غير المرغوبة.', $to);
                } catch (Throwable $ex) { $err = t('حُفظت الإعدادات، لكن فشل الإرسال: %s', mb_substr($ex->getMessage(), 0, 300)); }
            }
            break;
        default: $err = t('إجراء غير معروف.');
    }
    if (!$err && $was0 && $log === '') { $lb = ['site_name' => t('الاسم'), 'app_icon' => t('الأيقونة'), 'app_icon_v' => t('الأيقونة'), 'default_lang' => t('اللغة الافتراضية'), 'default_theme' => t('المظهر الافتراضي'), 'announcement' => t('نص الرسالة'), 'announcement_type' => t('النوع'), 'announcement_until' => t('مدة العرض')]; $ch = []; foreach ($was0 as $k => $v) if ($v !== (string)setting($k, '')) $ch[$lb[$k] ?? $k] = 1; $log = implode(' · ', array_keys($ch)); } // أسماء ما تغيّر، بلا القيم
    if (!$err || strpos($a, 'smtp') === 0 || strpos($a, 'wa_') === 0) log_activity('system.' . ($a === 'brand' ? 'update_settings' : ($a ?: 'unknown')), $log);
    if ($intg) setting_json_edit('intg_st', function ($j) use ($sec) { $j = (array)$j; unset($j[$sec]); return $j; }); // تغيّرت القيم: نتيجة الفحص القديمة لا تصح
    flash($err ? 'error' : 'success', $err ?: $msg);
    redirect(url($here) . '#' . $sec);
}

if ($intg) return; // العرض في admin_integrations.php
$wsList = db()->query('SELECT w.id, w.name FROM workspaces w WHERE ' . ws_access_where('w') . ' ORDER BY w.name')->fetchAll();
if (isset($_GET['wsq'])) { $q = mb_strtolower(trim(mb_substr((string)$_GET['wsq'], 0, 80))); $o = array_values(array_filter($wsList, function ($w) use ($q) { return $q === '' || mb_strpos(mb_strtolower((string)$w['name']), $q) !== false; })); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['n' => count($o), 'w' => array_map(function ($w) { return [(int)$w['id'], (string)$w['name']]; }, array_slice($o, 0, 30))], JSON_UNESCAPED_UNICODE)); }
$wsMany = count($wsList) > 60; $wsAll = count($wsList); if ($wsMany) $wsList = array_values(array_filter($wsList, function ($w) { return (int)$w['id'] === (int)setting('grow_ws', '0'); })); // قائمة طويلة: يُحمّل المختار وحده، والباقي بالبحث
render(t('إعدادات المنصة'), 'system', function () use ($wsList, $sysKeys, $sysRev, $wsMany) {
    $gc = grow_cfg(); $gs = grow_stats(); $S = function (string $k, string $d = '') { return (string)setting($k, $d); };
    $in = function (string $n, string $l, string $v, string $attr = '', string $hint = '') { return '<label class="block"><span class="label">' . e($l) . '</span><input name="' . $n . '" value="' . e($v) . '" class="input" ' . $attr . '>' . ($hint !== '' ? '<span class="block text-xs text-ink-500 mt-1">' . e($hint) . '</span>' : '') . '</label>'; };
    $sec = function (string $n, string $l, bool $has) { return '<div><label class="block"><span class="label">' . e($l) . '</span><input name="' . $n . '" type="password" dir="ltr" autocomplete="new-password" class="input" placeholder="' . e($has ? t('محفوظ. اتركه فارغًا للإبقاء عليه') : t('غير محفوظ')) . '"></label>' . ($has ? '<label class="flex items-center gap-1.5 text-xs text-ink-500 mt-1"><input type="checkbox" name="' . $n . '_del" value="1"> ' . e(t('حذف القيمة المحفوظة')) . '</label>' : '') . '</div>'; };
    $open = function (string $id, string $title, string $p, string $extra = '') use ($sysKeys, $sysRev) { echo '<form method="post" id="' . $id . '" class="card p-6 space-y-4 scroll-mt-24 adx-f" aria-labelledby="' . $id . '-h" ' . $extra . '>' . csrf_field() . (isset($sysKeys[$id]) ? '<input type="hidden" name="_rev" value="' . $sysRev($id) . '">' : '') . '<div><h2 id="' . $id . '-h" class="font-bold text-ink-900">' . e($title) . '</h2><p class="text-sm text-ink-500 mt-1">' . e($p) . '</p></div>'; };
    $save = function (string $a) { return '<button name="action" value="' . $a . '" class="btn-primary">' . e(t('حفظ')) . '</button>'; };
    $secs = ['brand' => t('الهوية'), 'access' => t('الدخول والصيانة'), 'csp' => t('الحماية'), 'links' => t('الروابط'), 'announce' => t('رسالة عامة'), 'grow' => t('أداة النمو')];
    ?>
    <header class="ui-head"><div><h1><?= e(t('إعدادات المنصة')) ?></h1><p><?= e(t('تسري على كل الشركات. لكل قسم زر حفظ خاص به.')) ?></p></div><div><a href="setup.php" class="btn-ghost"><?= e(t('صفحة تحديث المنصة')) ?></a></div></header>
    <nav class="ui-tabs mb-5" aria-label="<?= e(t('أقسام الإعدادات')) ?>"><?php foreach ($secs as $k => $l): ?><a href="#<?= $k ?>"><?= e($l) ?></a><?php endforeach; ?></nav>
    <div class="grid xl:grid-cols-2 gap-5 items-start sys-grid">
    <?php $open('brand', t('الهوية والافتراضيات'), t('الاسم والأيقونة، وما يراه من لم يختر لغة أو مظهرًا بنفسه.'), 'enctype="multipart/form-data"'); ?>
      <?= $in('site_name', t('اسم المنصة'), $S('site_name'), 'required maxlength="100"') ?>
      <div class="flex items-center gap-4"><img src="<?= e(url('appicon', ['s' => 96, 'v' => $S('app_icon_v', '1')])) ?>" alt="<?= e(t('أيقونة التطبيق الحالية')) ?>" width="64" height="64" class="w-16 h-16 rounded-2xl border border-ink-200 object-cover">
        <div class="min-w-0 flex-1"><label class="block"><span class="label"><?= e(t('أيقونة التطبيق')) ?></span><input type="file" data-fx-file name="app_icon" accept="image/png,image/jpeg,image/webp" class="block w-full text-sm"></label>
          <span class="block text-xs text-ink-500 mt-1"><?= e(t('مربعة، 512 بكسل أو أكثر، وأقل من 3 ميجابايت. من دونها نرسم أيقونة من أول حرف في الاسم.')) ?></span>
          <?php if ($S('app_icon') === '1'): ?><label class="flex items-center gap-1.5 text-xs text-ink-500 mt-1"><input type="checkbox" name="app_icon_remove" value="1"> <?= e(t('حذف الأيقونة والعودة إلى المولّدة')) ?></label><?php endif; ?></div></div>
      <div class="grid sm:grid-cols-2 gap-3"><?php foreach ([['default_lang', t('اللغة الافتراضية'), 'en', ['en' => 'English', 'ar' => 'العربية']], ['default_theme', t('المظهر الافتراضي'), 'light', ['light' => t('فاتح'), 'dark' => t('داكن')]]] as [$n, $l, $df, $o]): ?>
        <label class="block"><span class="label"><?= e($l) ?></span><select name="<?= $n ?>" class="input"><?php foreach ($o as $k => $x): ?><option value="<?= $k ?>" <?= $S($n, $df) === $k ? 'selected' : '' ?>><?= e($x) ?></option><?php endforeach; ?></select></label><?php endforeach; ?></div>
      <?= $save('brand') ?></form>

    <?php $open('access', t('الدخول والصيانة'), t('من يمكنه إنشاء حساب، ومتى تُغلق المنصة للتحديث.'), $S('maintenance', '0') === '1' ? '' : 'data-confirm="' . e(t('تفعيل وضع الصيانة؟ ستُغلق المنصة أمام كل المستخدمين فورًا، ما عدا مديري المنصة.')) . '" data-confirm-if="[name=maintenance]:checked"'); ?>
      <?php foreach ([['allow_signup', '1', t('السماح لأي شخص بإنشاء حساب'), t('عند إغلاقه لا يسجّل إلا من لديه رابط دعوة.')], ['login_link', '0', t('السماح بالدخول برابط يصل إلى البريد'), smtp_platform_config() ? t('يظهر خياره في صفحة الدخول. الرابط صالح 15 دقيقة ولمرة واحدة، ويبقى رمز التحقق بخطوتين مطلوبًا.') : t('لا يعمل قبل إعداد بريد المنصة.')], ['maintenance', '0', t('وضع الصيانة'), t('تُغلق المنصة أمام الجميع ما عدا مديريها.')]] as [$n, $df, $l, $h]): ?>
        <label class="flex items-start gap-3"><input type="checkbox" name="<?= $n ?>" value="1" <?= $S($n, $df) === '1' ? 'checked' : '' ?> class="mt-1"><span><span class="font-medium text-sm"><?= e($l) ?></span><span class="block text-xs text-ink-500"><?= e($h) ?></span></span></label><?php endforeach; ?>
      <?= $in('maintenance_message', t('رسالة الصيانة (اختيارية)'), $S('maintenance_message'), 'maxlength="500" placeholder="' . e(t('المنصة في وضع الصيانة دلوقتي. جرب بعد شوية.')) . '"') . $save('access') ?></form>

    <?php $cl = csp_log(); $lb = libs_state(); $open('csp', t('الحماية من السكربتات الدخيلة'), t('لا يعمل في الصفحات إلا ما تكتبه المنصة. راقب أسبوعًا، ثم فعّل المنع إن بقي السجل خاليًا.'), csp_mode() === 'enforce' ? '' : 'data-confirm="' . e(t('تفعيل المنع؟ أي سكربت غير معروف سيتوقف فورًا عند كل المستخدمين. يمكنك العودة إلى المراقبة في أي وقت.')) . '" data-confirm-if="[name=csp_mode][value=enforce]:checked"'); ?>
      <?php foreach (['report' => [t('مراقبة'), t('تُسجَّل المخالفة هنا ولا يتوقف شيء.')], 'enforce' => [t('منع'), t('يوقف المتصفح كل سكربت مخالف ويسجّله.')]] as $k => [$l, $h]): ?><label class="flex items-start gap-3"><input type="radio" name="csp_mode" value="<?= $k ?>" <?= csp_mode() === $k ? 'checked' : '' ?> class="mt-1"><span><span class="font-medium text-sm"><?= e($l) ?></span><span class="block text-xs text-ink-500"><?= e($h) ?></span></span></label><?php endforeach; ?>
      <?= $save('csp') ?>
      <div><h3 class="font-semibold text-sm text-ink-900"><?= e(t('المخالفات المسجلة')) ?> <?php if ($cl): ?><bdi>(<?= count($cl) ?>)</bdi><?php endif; ?></h3>
      <?php if (!$cl): ?><p class="text-sm text-ink-500 mt-1"><?= e(t('لا مخالفات مسجلة.')) ?></p><?php else: ?><ul class="divide-y divide-ink-100 max-h-72 overflow-y-auto mt-1"><?php foreach ($cl as $r): ?>
        <li class="py-2 text-xs"><div class="flex gap-2"><bdi dir="ltr" class="font-medium text-ink-800 break-all flex-1"><?= e($r['d'] . ' · ' . $r['b']) ?></bdi><bdi class="text-ink-500">×<?= (int)$r['n'] ?></bdi></div><?php if (($r['x'] ?? '') !== ''): ?><code dir="ltr" class="block text-ink-700 break-all"><?= e($r['x']) ?></code><?php endif; ?><div class="text-ink-500"><?= e(t('الصفحة')) ?>: <bdi dir="ltr"><?= e($r['p']) ?></bdi><?php if ($r['s'] !== ''): ?> · <bdi dir="ltr" class="break-all"><?= e($r['s']) ?></bdi><?php endif; ?> · <?= e(act_ago(gmdate('Y-m-d H:i:s', (int)$r['at']))) ?></div></li><?php endforeach; ?></ul><p class="text-xs text-ink-500 mt-1"><?= e(t('قد تأتي المخالفة من إضافة في متصفح أحد الزوار لا من المنصة. السطر الظاهر هو بداية السكربت المخالف.')) ?></p><button name="action" value="csp_clear" class="btn-ghost text-sm mt-2"><?= e(t('مسح السجل')) ?></button><?php endif; ?></div>
      <div><h3 class="font-semibold text-sm text-ink-900"><?= e(t('ثغرات المكتبات البرمجية')) ?></h3>
        <p class="text-xs text-ink-500 mt-1"><?= e(t('عدد المكتبات: %s. تُفحص كل أسبوع في قاعدة ثغرات عامة، ولا يُرسل إليها إلا اسم المكتبة وإصدارها.', count(libs_list()))) ?> <?= e($lb['at'] ? t('آخر فحص: %s', act_ago(gmdate('Y-m-d H:i:s', $lb['at']))) : t('لم تُفحص بعد.')) ?></p>
        <?php if ($lb['bad']): ?><ul class="mt-2 space-y-1"><?php foreach ($lb['bad'] as $b): ?><li class="text-sm text-red-700"><bdi dir="ltr"><?= e($b['n'] . ' ' . $b['v']) ?></bdi>: <a class="underline" target="_blank" rel="noopener" href="https://osv.dev/vulnerability/<?= e($b['id']) ?>"><bdi dir="ltr"><?= e($b['id']) ?></bdi></a></li><?php endforeach; ?></ul><?php elseif ($lb['at']): ?><p class="text-sm text-brand-700 mt-1"><?= e(t('لا ثغرات منشورة في إصداراتنا.')) ?></p><?php endif; ?>
        <button name="action" value="libs" class="btn-ghost text-sm mt-2"><?= e(t('افحص الآن')) ?></button></div></form>

    <?php $cu = $S('clean_urls', '0') === '1'; $host = preg_replace('#^https?://#', '', base_url());
    $open('links', t('شكل الروابط'), t('يظهر في شريط العنوان وفي كل الروابط التي ينسخها المستخدمون.'), 'data-fx-reload'); ?>
      <input type="hidden" name="action" value="links">
      <label class="flex items-center gap-4 cursor-pointer"><span class="min-w-0 flex-1"><span class="font-medium text-sm"><?= t('إزالة %s من الروابط', '<bdi dir="ltr">index.php?p=</bdi>') ?></span><span class="block text-xs text-ink-500"><?= e(t('الروابط القديمة تبقى تعمل، ولا تتغير عناوين الربط مع الخدمات الخارجية.')) ?></span></span><input type="checkbox" role="switch" name="clean_urls" value="1" id="sys-cu" class="ui-switch" <?= $cu ? 'checked' : '' ?>></label>
      <dl class="text-sm space-y-1.5"><?php foreach ([[t('قبل'), '/index.php?p=tenders'], [t('بعد'), '/tenders']] as [$l, $x]): ?><div class="flex gap-3"><dt class="w-10 shrink-0 text-ink-500"><?= e($l) ?></dt><dd class="min-w-0 break-all"><bdi dir="ltr"><?= e($host . $x) ?></bdi></dd></div><?php endforeach; ?></dl>
      <p id="sys-cu-m" class="text-sm text-red-700" role="alert" hidden><?= e(t('خادمك لا يقبل الروابط المختصرة، فلم يُفعَّل الخيار. فعّل mod_rewrite وملف .htaccess ثم أعد المحاولة.')) ?></p>
      </form>
    <script<?= csp_nz() ?>>(function () { // نتأكد أن الخادم يقبل الشكل المختصر قبل السماح بتفعيله
      var c = document.getElementById('sys-cu'), m = document.getElementById('sys-cu-m'), save = function () { c.form.requestSubmit(); };
      c.addEventListener('change', function () { m.hidden = true; if (!c.checked) return save();
        fetch('clean_check?k=1', { cache: 'no-store' }).then(function (r) { return r.text(); }).then(function (x) { if (x !== 'clean-ok') throw 0; save(); }).catch(function () { c.checked = false; m.hidden = false; }); });
    })();</script>

    <?php $open('announce', t('رسالة عامة لكل المستخدمين'), t('تظهر أعلى كل الصفحات. امسح النص لإخفائها.')); ?>
      <label class="block"><span class="label"><?= e(t('نص الرسالة')) ?></span><textarea name="announcement" dir="auto" data-ai="auto_msg,improve,shorten,translate_en,translate_ar" rows="3" maxlength="1000" class="input" placeholder="<?= e(t('مثال: تحديث للمنصة يوم الجمعة الساعة 10 مساءً.')) ?>"><?= e($S('announcement')) ?></textarea></label>
      <fieldset class="flex flex-wrap gap-4 text-sm"><legend class="label"><?= e(t('النوع')) ?></legend><?php foreach (['info' => t('معلومة'), 'warning' => t('تنبيه مهم')] as $k => $l): ?><label class="flex items-center gap-2"><input type="radio" name="announcement_type" value="<?= $k ?>" <?= $S('announcement_type', 'info') === $k ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?></fieldset>
      <?php $au = (int)$S('announcement_until'); ?><label class="block"><span class="label"><?= e(t('مدة العرض')) ?></span><select name="announcement_for" class="input"><?php if ($au > 0): ?><option value="keep" selected><?= e($au > time() ? t('كما هي: حتى %s', fmt_date('@' . $au, 'd/m/Y H:i')) : t('انتهت في %s', fmt_date('@' . $au, 'd/m/Y H:i'))) ?></option><?php endif; ?><?php foreach (['' => t('حتى أحذفها'), '1' => t('يوم'), '3' => t('3 أيام'), '7' => t('أسبوع'), '30' => t('شهر')] as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
      <?= $save('announce') ?></form>

    <?php if ($wsMany): ?><script<?= csp_nz() ?>>document.addEventListener('DOMContentLoaded', function () { var q = document.getElementById('gw-q'), s = document.getElementById('gw-s'), t, n = 0; if (!q) return; var k = [].slice.call(s.options);
      q.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
      q.addEventListener('input', function () { clearTimeout(t); t = setTimeout(function () { var m = ++n; fetch(<?= json_encode(url('system')) ?> + '&wsq=' + encodeURIComponent(q.value.trim())).then(function (r) { return r.json(); }).then(function (j) { if (m !== n) return; var c = s.value; s.textContent = ''; k.forEach(function (o) { s.appendChild(o); }); j.w.forEach(function (w) { if (![].some.call(s.options, function (o) { return +o.value === w[0]; })) s.appendChild(new Option(w[1], w[0])); }); s.value = c; if (j.w.length === 1) s.value = j.w[0][0]; s.size = 1; }).catch(function () {}); }, 250); }); });</script><?php endif; ?>
    <?php $open('grow', t('أداة خطة النمو المجانية للزوار'), t('أداة عامة على الصفحة الرئيسية، ولها حدود يومية للتحكم في التكلفة.')); ?>
      <?= ui_kpis([[(int)$gs['runs'], t('تشغيلات اليوم')], [(int)$gs['visitors'], t('زوار اليوم')], [(int)$gs['ai'] . ' / ' . (int)$gc['ai_daily'], t('طلبات الذكاء الاصطناعي')], [(int)$gs['apollo'] . ' / ' . (int)$gc['apollo_daily'], t('عمليات بحث Apollo')]]) ?>
      <?php if ($S('grow_apollo_err') !== ''): ?><p class="rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm p-3"><?= e(t('آخر مشكلة في بحث Apollo:')) ?> <?= e($S('grow_apollo_err')) ?></p><?php endif; ?>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="grow_on" value="1" <?= $gc['on'] ? 'checked' : '' ?>> <?= e(t('الأداة متاحة للزوار (عند إيقافها ينقل النموذج إلى التسجيل)')) ?></label>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="grow_ai" value="1" <?= $gc['ai'] ? 'checked' : '' ?>> <?= e(t('استخدام الذكاء الاصطناعي (نتائج أدق بتكلفة لكل زائر)')) ?></label>
      <label class="block"><span class="label"><?= e(t('الشركة التي تتحمل التكلفة وتُستخدم مفاتيحها')) ?></span><?php if ($wsMany): ?><input type="search" class="input mb-2" id="gw-q" maxlength="80" autocomplete="off" placeholder="<?= e(t('ابحث باسم الشركة')) ?>" aria-label="<?= e(t('ابحث باسم الشركة')) ?>"><?php endif; ?><select name="grow_ws" id="gw-s" class="input"><option value="0"><?= e(t('لا شيء (نسخة مجانية بلا ذكاء اصطناعي ولا Apollo)')) ?></option><?php foreach ($wsList as $w): ?><option value="<?= (int)$w['id'] ?>" <?= (int)$w['id'] === $gc['ws'] ? 'selected' : '' ?>><?= e($w['name']) ?></option><?php endforeach; ?></select></label>
      <div class="grid sm:grid-cols-3 gap-3"><?= $in('grow_ai_daily', t('طلبات الذكاء الاصطناعي في اليوم'), (string)$gc['ai_daily'], 'type="number" min="0" max="100000" required dir="ltr"') . $in('grow_ip', t('محاولات كل زائر في اليوم'), (string)$gc['ip'], 'type="number" min="1" max="100" required dir="ltr"') . $in('grow_apollo_daily', t('عمليات بحث Apollo في اليوم'), (string)$gc['apollo_daily'], 'type="number" min="0" max="100000" required dir="ltr"') ?></div>
      <div class="flex gap-3"><?= $save('grow') ?><a href="<?= e(url('grow')) ?>" target="_blank" rel="noopener" class="btn-ghost"><?= e(t('فتح الأداة')) ?></a></div></form>

    </div>
    <script<?= csp_nz() ?>>
      (function () { var l = document.querySelectorAll('.ui-tabs a[href^="#"]'); function s() { l.forEach(function (a) { var on = a.hash === (location.hash || '#brand'); a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); }); } addEventListener('hashchange', s); s();
        // التبويب يتبع القسم الظاهر عند التمرير
        if (window.IntersectionObserver && !matchMedia('(min-width:1280px)').matches) { var io = new IntersectionObserver(function (es) { es.forEach(function (x) { if (x.isIntersecting) l.forEach(function (a) { var on = a.hash === '#' + x.target.id; a.classList.toggle('on', on); if (on) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); }); }); }, { rootMargin: '-20% 0px -70% 0px' }); l.forEach(function (a) { var f = document.querySelector(a.hash); if (f) io.observe(f); }); }
        // لكل قسم زر حفظ: حفظ قسم أو مغادرة الصفحة لا يضيّع تعديلات قسم آخر بصمت
        var dirty = [], sent = null; document.querySelectorAll('form.card').forEach(function (f) { f.addEventListener('input', function () { if (dirty.indexOf(f) < 0) dirty.push(f); }); f.addEventListener('input', function () { sent = null; }); f.addEventListener('submit', function () { sent = f; }); });
        addEventListener('beforeunload', function (e) { if (dirty.some(function (f) { return f !== sent; })) { e.preventDefault(); e.returnValue = ''; } });
      })();
    </script>
    <?= adm_js() ?>
    <?php
}, ['hideTitle' => true]);
