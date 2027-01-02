<?php
/** حسابي: الاسم وكلمة المرور والقنوات الشخصية وآخر نشاطك */
$pdo = db();
$me = current_user();

$imp = imp_lim(); $asAdm = !empty($_SESSION['impersonator']); // مالك المنصة داخل بحساب غيره: له كل الصلاحيات، ويؤكد بكلمة مروره هو. أي مدير آخر لا يفتحها
if ($imp) { flash('error', t('صفحة الحساب الشخصية لا تُفتح أثناء الدخول بحساب آخر: فيها القنوات والأجهزة وسجل الدخول.')); redirect(url('dashboard')); }

/** كلمة المرور الحالية صحيحة؟ بحد للمحاولات الخاطئة، مثل صفحة الدخول. null = صحيحة، وإلا رسالة الخطأ */
$pwCheck = function (string $cur) use ($pdo, $me): ?string {
    if (too_many_attempts($pdo)) return t('محاولات كثيرة بكلمة مرور خاطئة. حاول بعد 15 دقيقة.');
    $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?'); $st->execute([pw_uid()]);
    if (password_verify($cur, (string)$st->fetchColumn())) return null;
    record_failed_attempt($pdo); return t('كلمة المرور الحالية غير صحيحة.');
};

// قنوات التواصل الشخصية (بريد وواتساب): طلبات JSON
if ($_SERVER['REQUEST_METHOD'] === 'POST' && strpos((string)($_POST['action'] ?? ''), 'uc_') === 0) {
    $J = function (array $a) { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
    $uid = (int)$me['id']; $a = (string)$_POST['action'];
    if ($imp) $J(['ok' => false, 'error' => t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.')]);
    if ($a === 'uc_mail_save') {
        $pk = (string)($_POST['preset'] ?? 'custom'); if (!isset(uc_mail_presets()[$pk])) $pk = 'custom'; $pr = uc_mail_presets()[$pk];
        $em = mb_strtolower(trim((string)($_POST['email'] ?? ''))); if (!filter_var($em, FILTER_VALIDATE_EMAIL)) $J(['ok' => false, 'error' => t('اكتب بريدًا إلكترونيًا صحيحًا.')]);
        $one = function (string $k, int $n) { return mb_substr(trim((string)preg_replace('/[\r\n\0]+/', ' ', (string)($_POST[$k] ?? ''))), 0, $n); };
        $m = ['preset' => $pk, 'email' => $em, 'name' => $one('name', 120) ?: (string)$me['name'],
            'host' => mb_strtolower($one('host', 253)) ?: $pr['host'], 'port' => (int)($_POST['port'] ?? 0) ?: $pr['port'], 'secure' => in_array($_POST['secure'] ?? '', ['ssl', 'tls'], true) ? $_POST['secure'] : $pr['secure'],
            'user' => $one('user', 190) ?: $em, 'pass' => ''];
        if ($m['host'] === '') $J(['ok' => false, 'error' => t('اكتب عنوان خادم SMTP.')]);
        // كلمة المرور المحفوظة لا تُرسل إلى خادم أو حساب غير الذي حُفظت له
        $was = mb_strtolower(trim((string)($_POST['was'] ?? ''))); if ($was !== '' && !uc_mail_get($uid, $was)) $was = ''; $old = $was !== '' ? uc_mail_get($uid, $was) : uc_mail_get($uid, $em); $n0 = count(uc_mail_all($uid));
        if (!$old && $n0 >= UC_MAX) $J(['ok' => false, 'error' => t('يمكنك ربط %s كحد أقصى. ألغِ ربط أحدها أولًا.', UC_MAX)]);
        $pass = (string)($_POST['pass'] ?? ''); if ($pk === 'gmail') $pass = str_replace(' ', '', $pass);
        if ($pass === '' && $old && ($old['host'] ?? '') === $m['host'] && ($old['user'] ?? '') === $m['user'] && ($m['secure'] === ($old['secure'] ?? ''))) $pass = (string)$old['pass'];
        if ($pass === '') $J(['ok' => false, 'error' => $old ? t('غيّرت بيانات البريد أو الخادم، فاكتب كلمة المرور من جديد.') : t('اكتب كلمة المرور.')]);
        $m['pass'] = $pass;
        $rk = 'uc_smtp_try'; $tries = array_filter((array)($_SESSION[$rk] ?? []), function ($x) { return $x > time() - 600; });
        if (count($tries) >= 8) $J(['ok' => false, 'error' => t('محاولات كثيرة. انتظر عشر دقائق ثم حاول مرة أخرى.')]);
        $tries[] = time(); $_SESSION[$rk] = array_values($tries); session_write_close(); // الاختبار قد يستغرق ثواني: لا يحجز بقية الصفحات
        $c = ['host' => $m['host'], 'port' => $m['port'], 'secure' => $m['secure'], 'user' => $m['user'], 'pass' => $m['pass'], 'from' => $em, 'from_name' => $m['name'], 'scope' => 'user'];
        try { smtp_check($c); } catch (Throwable $e) { $J(['ok' => false, 'error' => mb_substr($e->getMessage(), 0, 400)]); }
        try { uc_mail_put($uid, $m, $was); } catch (Throwable $e) { $J(['ok' => false, 'error' => $e->getMessage()]); }
        $sent = true; try { uc_mail_send($uid, $em, t('تم ربط بريدك بـ %s', (string)setting('site_name', 'ungiz.com')), '<p>' . e(t('تم ربط بريدك بنجاح، وستُرسل منه طلبات التسعير والرسائل.')) . '</p>', [], $em); } catch (Throwable $e) { $sent = false; }
        log_activity('account.mail_connect', $em); $J(['ok' => true, 'email' => $em, 'test' => $sent]);
    }
    if ($a === 'uc_ms_all') { @set_time_limit(120); try { [$u, $bad] = msa_on($uid); } catch (Throwable $e) { $J(['ok' => false, 'error' => uc_ms_say($e)]); } if ($u === '') flash($bad ? 'info' : 'success', msa_say($uid, $bad)); $J(['ok' => true, 'url' => $u]); }
    if ($a === 'uc_ms_start') { if (!uc_ms_ready()) $J(['ok' => false, 'error' => t('لم تفعّل شركتك تكامل Microsoft بعد.')]); $J(['ok' => true, 'url' => uc_ms_auth_url($uid)]); }
    if ($a === 'uc_mail_del') { $em = trim((string)($_POST['id'] ?? '')); if ($em !== '' && uc_mail_rm($uid, $em)) log_activity('account.mail_disconnect', $em); $J(['ok' => true]); }
    if ($a === 'uc_mail_main') { $em = trim((string)($_POST['id'] ?? '')); $ok = uc_mail_main($uid, $em); if ($ok) log_activity('account.mail_main', $em); $J($ok ? ['ok' => true] : ['ok' => false, 'error' => t('لم يعد هذا البريد مربوطًا. أعد تحميل الصفحة.')]); }
    if ($a === 'uc_wa_main') { $ln = (string)($_POST['id'] ?? ''); foreach (uc_wa_mine($uid) as $x) if ($x['id'] === $ln) { save_setting('uc_wa_main_' . $uid, $ln); log_activity('account.wa_main', '+' . $x['number']); $J(['ok' => true]); } $J(['ok' => false, 'error' => t('لم يعد هذا الرقم مربوطًا. أعد تحميل الصفحة.')]); }
    if (strpos($a, 'uc_wa_') === 0) {
        // الخط المطلوب، أو أول خط فارغ عند ربط رقم جديد
        $ln = (string)($_POST['id'] ?? ''); $sl = uc_wa_slots($uid);
        if ($ln === '') { foreach ($sl as $x) if ((string)setting('uc_wa_num_' . $x, '') === '') { $ln = $x; break; } if ($ln === '') $J(['ok' => false, 'error' => t('يمكنك ربط %s كحد أقصى. ألغِ ربط أحدها أولًا.', UC_MAX)]); }
        if (!in_array($ln, $sl, true)) $J(['ok' => false, 'error' => t('إجراء غير معروف.')]);
        session_write_close();
        try {
            if ($a === 'uc_wa_connect') { $r = uc_wa_connect($ln); if ($r['state'] !== 'open') $J(['ok' => true, 'id' => $ln] + $r); $a = 'uc_wa_state'; }
            if ($a === 'uc_wa_state') {
                $had = (string)setting('uc_wa_num_' . $ln, ''); $s = uc_wa_state($ln);
                if ($s['state'] === 'open' && $had === '' && !empty($s['number'])) {
                    foreach (uc_wa_mine($uid) as $x) if ($x['id'] !== $ln && $x['number'] === $s['number']) { uc_wa_disconnect($ln); $J(['ok' => false, 'dup' => true, 'error' => t('الرقم %s مربوط بحسابك من قبل. امسح الرمز من هاتف الرقم الآخر.', '+' . $s['number'])]); }
                    log_activity('account.wa_connect', '+' . $s['number']);
                }
                $J(['ok' => true, 'id' => $ln] + $s);
            }
            if ($a === 'uc_wa_del') { $had = (string)setting('uc_wa_num_' . $ln, ''); uc_wa_disconnect($ln); if ((string)setting('uc_wa_main_' . $uid, '') === $ln) save_setting('uc_wa_main_' . $uid, ''); log_activity('account.wa_disconnect', $had !== '' ? '+' . $had : ''); $J(['ok' => true]); }
        } catch (Throwable $e) { $J(['ok' => false, 'error' => uc_ms_say($e)]); }
    }
    $J(['ok' => false, 'error' => t('إجراء غير معروف.')]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($imp) { flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.')); redirect(url('account')); }
    if ($action === 'profile') {
        $name = mb_substr(trim((string)preg_replace('/[\p{Cc}\s]+/u', ' ', (string)($_POST['name'] ?? ''))), 0, 120);
        if (preg_replace('/[\p{Cf}\p{Cc}\p{Z}\s]+/u', '', $name) === '') flash('error', t('اكتب اسمك.'));
        elseif ($name === (string)$me['name']) flash('info', t('لم يتغير شيء.'));
        else {
            $pdo->prepare("UPDATE users SET name = ? WHERE id = ?")->execute([$name, $me['id']]);
            log_activity('account.profile');
            flash('success', t('حُفظ اسمك.'));
        }
    } elseif ($action === 'email_start') {
        $new = strtolower(in_str($_POST, 'email', 200)); $uid = (int)$me['id']; $er = null;
        if (!ec_on()) flash('error', t('تغيير البريد غير متاح الآن: بريد المنصة غير معدّ. تواصل مع إدارة المنصة.'));
        elseif (!filter_var($new, FILTER_VALIDATE_EMAIL) || strlen($new) > 190) flash('error', t('اكتب بريدًا إلكترونيًا صحيحًا.'));
        elseif ($new === strtolower((string)$me['email'])) flash('info', t('هذا هو بريدك الحالي.'));
        elseif (throttle_count('emc', (string)$uid, 60) >= 5) flash('error', t('طلبات كثيرة. انتظر ساعة ثم حاول مرة أخرى.'));
        elseif ($er = $pwCheck(in_pass('current'))) flash('error', $er);
        elseif (tfa_on($uid) && !tfa_verify($uid, strtolower((string)$me['email']), in_str($_POST, 'code', 40), $er)) flash('error', (string)$er);
        else {
            throttle_hit('emc', (string)$uid); $q = $pdo->prepare('SELECT 1 FROM users WHERE email = ?'); $q->execute([$new]);
            if ($q->fetchColumn()) flash('error', t('هذا البريد مستخدم في حساب آخر.'));
            else { ec_start($me, $new); log_activity('account.email_request', $new); flash('success', t('أرسلنا رابطين إلى بريدك الحالي والجديد. يتغير البريد بعد تأكيدهما معًا.')); }
        }
        redirect(url('account') . '#acx-me');
    } elseif ($action === 'email_drop') { ec_cancel((int)$me['id']); flash('success', t('أُلغي طلب تغيير البريد.')); redirect(url('account') . '#acx-me');
    } elseif ($action === 'others_out') {
        // بصمة الجلسات مبنية على تشفير كلمة المرور: إعادة تشفير الكلمة نفسها تُخرج كل جهاز آخر وتُبقي هذا الجهاز
        $cur = (string)($_POST['current'] ?? '');
        if ($er = $pwCheck($cur)) flash('error', $er);
        else {
            $nh = password_hash($cur, PASSWORD_DEFAULT); $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$nh, $me['id']]);
            session_regenerate_id(true); $_SESSION['pwfp'] = substr(hash('sha256', $nh), 0, 16); sess_end((int)$me['id'], null, (string)($_SESSION['sk'] ?? ''));
            log_activity('account.others_out'); flash('success', t('أُخرجت كل الأجهزة الأخرى من حسابك.'));
        }
    } elseif ($action === 'sess_end') {
        $id = (int)in_str($_POST, 'id', 12); $mineNow = array_filter(sess_list((int)$me['id'])['on'], function ($r) use ($id) { return (int)$r['id'] === $id; }); $r = reset($mineNow);
        if (!$r) flash('info', t('هذا الجهاز خرج من حسابك من قبل.'));
        elseif ($r['me']) flash('error', t('هذا جهازك الحالي. استخدم «تسجيل الخروج» للخروج منه.'));
        elseif ($er = $pwCheck(in_pass('current'))) flash('error', $er);
        else { foreach (sess_group(sess_list((int)$me['id'])['on']) as $g) if (in_array($id, $g['ids'], true)) foreach ($g['ids'] as $x) sess_end((int)$me['id'], $x); log_activity('account.session_end', $r['dev'][0]); flash('success', t('خرج هذا الجهاز من حسابك: %s', $r['dev'][0])); }
        redirect(url('account') . '#acx-dev');
    } elseif (strpos($action, 'tfa_') === 0) {
        $uid = (int)$me['id']; $on = tfa_on($uid); $er = null; $set = (array)($_SESSION['tfa_set'] ?? []);
        if (!tfa_allowed($me)) flash('error', t('الدخول بتطبيق المصادقة غير متاح لهذا الحساب.'));
        elseif ($action === 'tfa_drop') unset($_SESSION['tfa_set']);
        elseif ($action === 'tfa_start') {
            if ($on) flash('info', t('تطبيق المصادقة مرتبط بحسابك بالفعل.'));
            elseif ($er = $pwCheck(in_pass('current'))) flash('error', $er);
            else $_SESSION['tfa_set'] = ['s' => encrypt_secret(b32_enc(random_bytes(20))), 'at' => time()];
        } elseif ($action === 'tfa_enable') {
            $sec = $set && time() - (int)$set['at'] < 900 ? decrypt_secret((string)$set['s']) : '';
            if ($on || $sec === '') { unset($_SESSION['tfa_set']); flash('info', $on ? t('تطبيق المصادقة مرتبط بحسابك بالفعل.') : t('انتهت مهلة التفعيل. ابدأ من جديد.')); }
            elseif (throttle_count('tfaset', (string)$uid, 15) >= 10) flash('error', t('محاولات كثيرة برمز خاطئ. انتظر 15 دقيقة ثم حاول مرة أخرى.'));
            elseif (!($s = totp_match($sec, tfa_clean(in_str($_POST, 'code', 40))))) { throttle_hit('tfaset', (string)$uid); flash('error', t('الرمز غير صحيح. تأكد أن ساعة هاتفك مضبوطة تلقائيًا، ثم اكتب الرمز الظاهر الآن.')); }
            else {
                $both = !empty($_POST['both']) || tfa_forced($uid) !== null; $_SESSION['tfa_codes'] = tfa_enable($uid, $sec, $s, !$both); unset($_SESSION['tfa_set']);
                log_activity('account.tfa_on'); flash('success', $both ? t('ارتبط التطبيق، وسنطلب كلمة المرور والرمز معًا. احفظ الرموز الاحتياطية الآن.') : t('ارتبط التطبيق. ادخل بكلمة المرور أو برمز التطبيق، أيهما شئت. احفظ الرموز الاحتياطية الآن.'));
                if ($both) sec_mail($me, t('فُعّل التحقق بخطوتين في حسابك'), t('فُعّل التحقق بخطوتين في حسابك، وسيُطلب رمز من هاتفك عند كل دخول. إن لم تكن أنت من فعّله فغيّر كلمة مرورك وتواصل مع إدارة المنصة.'));
                else sec_mail($me, t('فُعّل الدخول برمز التطبيق في حسابك'), t('صار بالإمكان دخول حسابك ببريدك ورمز تطبيق المصادقة دون كلمة المرور. إن لم تكن أنت من فعّل ذلك فغيّر كلمة مرورك وتواصل مع إدارة المنصة.'));
            }
        } elseif ($action === 'tfa_off' || $action === 'tfa_codes' || $action === 'tfa_app') {
            if (!$on) flash('info', t('تطبيق المصادقة غير مرتبط بحسابك.'));
            elseif ($er = $pwCheck(in_pass('current'))) flash('error', $er);
            elseif (!tfa_verify($uid, strtolower((string)$me['email']), in_str($_POST, 'code', 40), $er)) flash('error', (string)$er);
            elseif (($action === 'tfa_off' || ($action === 'tfa_app' && in_str($_POST, 'to', 1) === '1')) && ($fw = tfa_forced($uid)) !== null) flash('error', t('شركة %s تُلزم أعضاءها بالتحقق بخطوتين، فلا يمكن إيقافه.', $fw));
            elseif ($action === 'tfa_app') {
                $to = in_str($_POST, 'to', 1) === '1' ? 1 : 0; tfa_col(); $pdo->prepare('UPDATE user_2fa SET app_login = ? WHERE user_id = ?')->execute([$to, $uid]); log_activity($to ? 'account.app_on' : 'account.app_off');
                flash('success', $to ? t('يكفي الآن واحد منهما للدخول: كلمة المرور أو رمز التطبيق.') : t('سنطلب كلمة المرور والرمز معًا عند كل دخول.'));
                if ($to) sec_mail($me, t('فُعّل الدخول برمز التطبيق في حسابك'), t('صار بالإمكان دخول حسابك ببريدك ورمز تطبيق المصادقة دون كلمة المرور. إن لم تكن أنت من فعّل ذلك فغيّر كلمة مرورك وتواصل مع إدارة المنصة.'));
            } elseif ($action === 'tfa_off') {
                tfa_disable($uid); log_activity('account.tfa_off'); flash('success', t('أُلغي ربط التطبيق. صار الدخول بكلمة المرور فقط.'));
                sec_mail($me, t('أُلغي ربط تطبيق المصادقة بحسابك'), t('أُلغي ربط تطبيق المصادقة بحسابك. إن لم تكن أنت من ألغاه فغيّر كلمة مرورك فورًا وتواصل مع إدارة المنصة.'));
            } else {
                [$ct, $ch] = tfa_new_codes($uid); $pdo->prepare('UPDATE user_2fa SET codes = ? WHERE user_id = ?')->execute([json_encode($ch), $uid]); $_SESSION['tfa_codes'] = $ct;
                log_activity('account.tfa_codes'); flash('success', t('أُنشئت رموز احتياطية جديدة، وتوقفت القديمة عن العمل.'));
            }
        }
        redirect(url('account') . '#acx-2fa');
    } elseif ($action === 'password') {
        $cur = (string)($_POST['current'] ?? ''); $new = (string)($_POST['new'] ?? ''); $new2 = (string)($_POST['new2'] ?? '');
        if (mb_strlen($new) < 8) flash('error', t('كلمة المرور الجديدة 8 أحرف على الأقل.'));
        elseif (strlen($new) > 72) flash('error', t('كلمة المرور الجديدة طويلة جدًا. الحد 72 حرفًا إنجليزيًا أو 36 حرفًا عربيًا.')); // bcrypt يتجاهل ما بعد 72 بايت
        elseif ($new !== $new2) flash('error', t('كلمتا المرور الجديدتان غير متطابقتين.'));
        elseif ($new === $cur) flash('error', t('كلمة المرور الجديدة هي نفسها الحالية.'));
        elseif (!app_in((int)$me['id']) && ($er = $pwCheck($cur))) flash('error', $er);
        elseif ($pwe = pwned_password_error($new)) flash('error', $pwe);
        else {
            $nh = password_hash($new, PASSWORD_DEFAULT); $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$nh, $me['id']]); try { $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$me['id']]); } catch (Throwable $e) {}
            session_regenerate_id(true); $_SESSION['pwfp'] = substr(hash('sha256', $nh), 0, 16); // تبقى هذه الجلسة ويخرج الباقي
            sess_end((int)$me['id'], null, (string)($_SESSION['sk'] ?? ''));
            unset($_SESSION['app_in']); log_activity('account.password');
            flash('success', t('تغيّرت كلمة المرور، وخرجت كل الأجهزة الأخرى من حسابك.'));
            // تنبيه بالبريد بعد إرسال الصفحة: من لم يغيّرها بنفسه يعرف فورًا
            $sub = t('تغيّرت كلمة مرور حسابك'); $dir = lang() === 'ar' ? 'rtl' : 'ltr'; $line = t('تغيّرت كلمة مرور حسابك الآن. إن لم تكن أنت من غيّرها فاستعد حسابك فورًا من «نسيت كلمة المرور» في صفحة الدخول.');
            register_shutdown_function(function () use ($me, $sub, $line, $dir) {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                try { send_mail((string)$me['email'], $sub, '<div dir="' . $dir . '" style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#1f2937"><p>' . e($line) . '</p></div>'); } catch (Throwable $e) {}
            });
        }
    }
    redirect(url('account'));
}

// الدخول والأمان باستعلام وحده: يوم عمل طويل لا يزيح دخولًا من جهاز غريب خارج القائمة
$sel = "SELECT a.id, a.action, a.details, a.created_at, a.workspace_id, a.acted_by, w.name ws FROM activity_log a LEFT JOIN workspaces w ON w.id = a.workspace_id WHERE a.user_id = ?"; $ar = [];
$st = $pdo->prepare($sel . ' ORDER BY a.id DESC LIMIT 150'); $st->execute([$me['id']]); foreach ($st->fetchAll() as $r) $ar[(int)$r['id']] = $r;
$st = $pdo->prepare($sel . ' AND (a.action IN (' . rtrim(str_repeat('?,', count(ACT_SEC[0]) + count(ACT_SEC[1])), ',') . ')' . str_repeat(' OR a.action LIKE ?', count(ACT_SEC[0])) . ') ORDER BY a.id DESC LIMIT 60');
$st->execute(array_merge([$me['id']], ACT_SEC[0], ACT_SEC[1], array_map(function ($x) { return $x . '.%'; }, ACT_SEC[0]))); foreach ($st->fetchAll() as $r) $ar[(int)$r['id']] = $r;
krsort($ar); $ar = array_values($ar); $acts = []; act_acted($ar);
foreach ($ar as $r) { // الإجراءات المتتالية المتطابقة في اليوم نفسه تُجمع في سطر واحد
    $l = act_label((string)$r['action']); $d = act_detail((string)$r['action'], (string)$r['details'], (int)$r['workspace_id'] ?: null); if ($r['acted'] !== '') $d = trim($d . ' · ' . t('نفّذها مدير المنصة %s', $r['acted']), ' ·'); $day = fmt_date($r['created_at'] . 'Z', 'Y-m-d');
    $k = $day . '|' . $l['t'] . '|' . $d . '|' . $r['ws']; $n = count($acts);
    if ($n && $acts[$n - 1]['k'] === $k) { $acts[$n - 1]['n']++; continue; }
    $acts[] = ['k' => $k, 'day' => $day, 'l' => $l, 'd' => $d, 'ws' => (string)$r['ws'], 'at' => fmt_date($r['created_at'] . 'Z', 'h:i A'), 'n' => 1];
}
$nw = $ns = 0; $acts = array_values(array_filter($acts, function ($a) use (&$nw, &$ns) { return $a['l']['g'] === 'sec' ? $ns++ < 40 : $nw++ < 60; }));
$one = function (string $sql, array $p) use ($pdo) { try { $q = $pdo->prepare($sql); $q->execute($p); return $q->fetchColumn() ?: null; } catch (Throwable $e) { return null; } };
$prevLogin = $one("SELECT created_at FROM activity_log WHERE user_id = ? AND action = 'login' ORDER BY id DESC LIMIT 1 OFFSET 1", [$me['id']]);
$pwAt = $one("SELECT MAX(created_at) FROM activity_log WHERE user_id = ? AND action IN ('account.password', 'auth.password_reset')", [$me['id']]);
$mine = user_workspaces(true);
$devs = sess_list((int)$me['id']); $tfaRow = tfa_row((int)$me['id']); $tfaCan = !$imp && tfa_allowed($me);
$tfaSet = ''; if (!$imp && !$tfaRow && !empty($_SESSION['tfa_set']) && time() - (int)$_SESSION['tfa_set']['at'] < 900) $tfaSet = decrypt_secret((string)$_SESSION['tfa_set']['s']); else unset($_SESSION['tfa_set']);
$tfaCodes = $imp ? [] : (array)($_SESSION['tfa_codes'] ?? []); unset($_SESSION['tfa_codes']); // تُعرض مرة واحدة

render(t('حسابي'), 'account', function () use ($asAdm, $me, $acts, $prevLogin, $pwAt, $mine, $imp, $devs, $tfaRow, $tfaCan, $tfaSet, $tfaCodes) {
    ?>
    <script src="<?= e(base_url() . '/assets/user-channels.js?v=' . asset_v('assets/user-channels.js')) ?>" defer></script>
    <?php
    $uid = (int)$me['id']; $ucms = uc_mail_all($uid); $ucm = $ucms[0] ?? null; $ucws = uc_wa_mine($uid); $ucw = $ucws[0]['number'] ?? ''; $waOn = uc_wa_ready();
    $cur = current_workspace(); $nw = count($mine);
    $todo = [
        [trim((string)$me['name']) !== '', t('اسمك مكتوب'), '#acx-me'],
        [(bool)$ucm, $ucm ? t('بريدك الشخصي مربوط') : t('اربط بريدك الشخصي'), '#uc'],
        [strtotime(($pwAt ?: $me['created_at']) . ' UTC') > time() - 86400 * 180, t('كلمة المرور حديثة (أقل من ستة أشهر)'), '#ac-pw', t('جدّد كلمة المرور، فلم تُغيَّر منذ ستة أشهر')],
    ];
    if ($waOn || $ucw !== '') array_splice($todo, 2, 0, [[$ucw !== '', $ucw !== '' ? t('واتسابك مربوط') : t('اربط واتسابك'), '#uc']]); // لا نطلب ما لا تتيحه المنصة
    $done = count(array_filter($todo, fn($x) => $x[0])); $pct = (int)round($done / count($todo) * 100);
    ?>
    <div class="acx" id="acx">
      <div class="acx-top">
        <div class="ui-head">
          <div><h1><?= e(t('حسابي')) ?></h1><p><bdi id="ac-nm"><?= e($me['name']) ?></bdi> · <bdi dir="ltr"><?= e($me['email']) ?></bdi><?= ($me['role'] ?? '') === 'admin' ? ' · ' . e(t('مدير المنصة')) : '' ?> · <?= e(t('عضو منذ %s', fmt_date($me['created_at'] . 'Z', 'd/m/Y'))) ?></p></div>
        </div>
        <?php if ($asAdm): ?><p class="rounded-xl border border-amber-200 bg-amber-50 text-amber-800 text-sm p-3 mb-4" role="status"><?= e(t('هذا حساب مستخدم آخر. حين تُطلب كلمة المرور الحالية اكتب كلمة مرورك أنت.')) ?></p><?php endif; ?>
      </div>

      <nav class="stx-nav acx-nav" id="acx-nav" aria-label="<?= e(t('أقسام حسابك')) ?>"><?php foreach (array_filter(['me' => ['user', t('بياناتي')], 'ch' => ['plug', t('البريد وواتساب')], 'ms' => uc_ms_ready() ? ['grid', 'Microsoft 365'] : null, 'sec' => ['lock', t('الأمان')], 'ws' => ['building', t('شركاتي')], 'act' => ['clock', t('سجل النشاط')]]) as $k => [$i, $l]): ?>
        <a href="#s-<?= $k ?>" data-go="<?= $k ?>"><?= ui_icon($i, 'w-4 h-4') ?><?= e($l) ?></a><?php endforeach; ?></nav>
      <div class="acx-body">
        <div class="ui-kpis !mb-0" data-s="me">
          <div class="ui-kpi"><b><?= $nw ?></b><span><?= e(t('شركاتك')) ?></span></div>
          <div class="ui-kpi"><b><?= count($ucms) + count($ucws) ?></b><span><?= e(t('القنوات المربوطة')) ?></span></div>
          <div class="ui-kpi"><b class="!text-base !leading-8"><?= e($prevLogin ? act_ago($prevLogin) : t('هذا أول دخول')) ?></b><span><?= e(t('الدخول السابق')) ?></span></div>
          <div class="ui-kpi"><b class="!text-base !leading-8"><?= e(act_ago($pwAt ?: $me['created_at'])) ?></b><span><?= e($pwAt ? t('آخر تغيير لكلمة المرور') : t('كلمة المرور منذ إنشاء الحساب (%s)', fmt_date($me['created_at'] . 'Z', 'd/m/Y'))) ?></span></div>
        </div>
      <div class="acx-main">
        <form method="post" class="card acx-c" id="acx-me" data-s="me" data-guard>
          <?= csrf_field() ?><input type="hidden" name="action" value="profile">
          <header><span><?= ui_icon('user', 'w-5 h-5') ?></span><div><h2><?= e(t('بياناتك')) ?></h2><p><?= e(t('يظهر اسمك لفريقك وفي الرسائل التي ترسلها.')) ?></p></div></header>
          <label class="block"><span class="label"><?= e(t('الاسم')) ?></span><input name="name" id="ac-name" value="<?= e($me['name']) ?>" data-was="<?= e($me['name']) ?>" required maxlength="120" class="input"></label>
          <label class="block"><span class="label"><?= e(t('البريد الإلكتروني للدخول')) ?></span><input value="<?= e($me['email']) ?>" class="input acx-ro" dir="ltr" readonly aria-describedby="ac-em-h"></label>
          <?php $ec = $imp ? null : ec_row((int)$me['id']); $ecOn = !$imp && ec_on(); if ($ec): ?><div class="rounded-xl border border-amber-200 bg-amber-50 text-amber-800 text-sm p-3" id="ac-em-h" role="status"><?= e(t('طلبت تغيير البريد إلى:')) ?> <bdi dir="ltr"><?= e($ec['new_email']) ?></bdi><br><?= e(t('بريدك الحالي: %1$s · البريد الجديد: %2$s', $ec['ok_old'] ? t('أُكّد') : t('بانتظار التأكيد'), $ec['ok_new'] ? t('أُكّد') : t('بانتظار التأكيد'))) ?><br><?= e(t('ينتهي الطلب %s.', "\u{2066}" . fmt_date($ec['expires_at'] . 'Z', 'd/m/Y h:i A') . "\u{2069}")) ?> <button class="font-bold underline" form="ec-drop"><?= e(t('إلغاء الطلب')) ?></button></div>
          <?php elseif ($ecOn): ?><p class="text-xs text-ink-500" id="ac-em-h"><button type="button" class="link acx-em" id="ec-open"><?= e(t('تغيير بريد الدخول')) ?></button></p>
          <?php else: ?><p class="text-xs text-ink-500" id="ac-em-h"><?= e(t('لتغيير بريد الدخول تواصل مع إدارة المنصة.')) ?></p><?php endif; ?>
          <footer><button class="btn-primary" id="ac-save" disabled><?= e(t('حفظ')) ?></button></footer>
        </form>

        <?php if ($ec): ?><form method="post" id="ec-drop" data-no-ajax hidden><?= csrf_field() ?><input type="hidden" name="action" value="email_drop"></form>
        <?php elseif ($ecOn): ?><dialog id="ec-dlg" class="mk-dlg" aria-labelledby="ec-h"><form method="post" data-no-ajax class="p-6 space-y-4"><?= csrf_field() ?><input type="hidden" name="action" value="email_start">
          <div><h2 class="font-bold text-lg" id="ec-h"><?= e(t('تغيير بريد الدخول')) ?></h2><p class="text-sm text-ink-600 mt-1"><?= e(t('نرسل رابطًا إلى بريدك الحالي ورابطًا إلى الجديد. تبقى تدخل ببريدك الحالي حتى تؤكد الاثنين.')) ?></p></div>
          <label class="block"><span class="label"><?= e(t('البريد الجديد')) ?></span><input type="email" name="email" required maxlength="190" autocomplete="email" class="input" dir="ltr"></label>
          <label class="block"><span class="label"><?= e(t('كلمة المرور الحالية')) ?></span><input type="password" name="current" required autocomplete="current-password" class="input" dir="ltr"></label>
          <?php if ($tfaRow): ?><label class="block"><span class="label"><?= e(t('رمز التحقق أو رمز احتياطي')) ?></span><input name="code" required maxlength="20" autocomplete="one-time-code" class="input" dir="ltr"></label><?php endif; ?>
          <div class="flex justify-end gap-2"><button type="button" class="btn-ghost" data-x><?= e(t('إلغاء')) ?></button><button class="btn-primary"><?= e(t('إرسال الرابطين')) ?></button></div></form></dialog>
        <script<?= csp_nz() ?>>(function () { var d = document.getElementById('ec-dlg'); document.getElementById('ec-open').onclick = function () { d.showModal(); }; d.querySelector('[data-x]').onclick = function () { d.close(); }; })();</script><?php endif; ?>

        <section class="card acx-c" id="acx-look" data-s="me">
          <header><span><?= ui_icon('palette', 'w-5 h-5') ?></span><div><h2><?= e(t('اللغة والمظهر')) ?></h2><p><?= e(t('يخصّان حسابك وحدك، ولا يؤثران في فريقك.')) ?></p></div></header>
          <span class="label"><?= e(t('لغة الواجهة')) ?></span>
          <div class="acx-opt"><?php foreach (['ar' => ['ع', 'العربية'], 'en' => ['EN', 'English']] as $k => [$g, $l]): ?><a href="<?= e(url('pref', ['lang' => $k])) ?>" class="<?= lang() === $k ? 'on' : '' ?>"<?= lang() === $k ? ' aria-current="true"' : '' ?>><i><?= $g ?></i><b><?= $l ?></b><?= ui_icon('check', 'w-4 h-4') ?></a><?php endforeach; ?></div>
          <span class="label"><?= e(t('المظهر')) ?></span>
          <div class="acx-opt acx-th"><?php foreach (['light' => t('فاتح'), 'dark' => t('داكن')] as $k => $l): ?><a href="<?= e(url('pref', ['theme' => $k])) ?>" data-th="<?= $k ?>"><i class="acx-sw <?= $k ?>"></i><b><?= e($l) ?></b><?= ui_icon('check', 'w-4 h-4') ?></a><?php endforeach; ?></div>
        </section>

        <div class="acx-col">
        <section class="card acx-c uc" id="uc" data-s="ch ms" data-url="<?= e(url('account')) ?>" data-csrf="<?= e(csrf_token()) ?>" data-name="<?= e($me['name']) ?>" data-mails="<?= e(json_encode(array_map(function ($x) { return ['email' => $x['email'], 'name' => $x['name'] ?? '', 'preset' => $x['preset'] ?? (($x['type'] ?? '') === 'ms' ? 'outlook' : 'custom'), 'host' => $x['host'] ?? '', 'port' => (string)($x['port'] ?? ''), 'secure' => $x['secure'] ?? '', 'user' => $x['user'] ?? '', 'pw' => !empty($x['pass'])]; }, $ucms), JSON_UNESCAPED_UNICODE)) ?>">
          <header><span><?= ui_icon('plug', 'w-5 h-5') ?></span><div><h2><?= e(t('قنوات التواصل الخاصة بك')) ?></h2><p><?= e(t('اربط بريدك وواتسابك، فتخرج الرسائل وطلبات التسعير باسمك ومن حساباتك أنت.')) ?></p></div></header>
          <?php $ucDis = $imp ? ' disabled' : ''; $ucRow = function (string $k, string $id, string $txt, bool $main, bool $multi) use ($ucDis) { ?>
            <div class="acx-ch on"><span class="uc-ic <?= $k === 'mail' ? 'uc-mail' : 'uc-wa' ?>"><?= ui_icon($k === 'mail' ? 'mail' : 'chat', 'w-5 h-5') ?></span>
              <div class="uc-t"><b dir="ltr" class="uc-id"><?= e($txt) ?></b><small><?php if ($main): ?><span class="uc-main">★ <?= e($k === 'mail' ? t('البريد الرئيسي') : t('الرقم الرئيسي')) ?></span><?php elseif ($multi): ?><button type="button" class="uc-mk" data-uc-main="<?= $k ?>" data-id="<?= e($id) ?>"<?= $ucDis ?>><?= e(t('اجعله الرئيسي')) ?></button><?php endif; ?></small></div>
              <button type="button" class="btn-ghost !py-1.5 text-sm" data-uc-open="<?= $k ?>" data-id="<?= e($id) ?>" aria-label="<?= e(t('إدارة %s', $txt)) ?>"<?= $ucDis ?>><?= e(t('إدارة')) ?></button></div>
          <?php }; ?>
          <div class="uc-g"><div class="uc-gh"><b><?= e(t('البريد الإلكتروني')) ?></b><small><?= e(count($ucms) > 1 ? t('تُرسل رسائلك وطلبات التسعير من البريد الرئيسي.') : t('تُرسل منه رسائلك وطلبات التسعير.')) ?></small></div>
            <?php foreach ($ucms as $i => $x) $ucRow('mail', (string)$x['email'], (string)$x['email'], $i === 0, count($ucms) > 1); ?>
            <?php if (count($ucms) < UC_MAX): ?><button type="button" class="uc-add" data-uc-open="mail" data-id=""<?= $ucDis ?>><?= ui_icon('plus', 'w-4 h-4') ?><?= e($ucms ? t('ربط بريد آخر') : t('ربط بريدك')) ?></button><?php endif; ?></div>
          <?php if (uc_ms_ready()): $msS = msa_state($uid); $msN = count(array_filter($msS, function ($x) { return $x[2]; })); $msT = msa_note(); ?><div class="uc-g ms-a" id="ms-all"><div class="uc-gh"><b>Microsoft 365</b><small><?= e(t('طلب واحد يشمل كل الصلاحيات، بدل طلب لكل ميزة.')) ?></small></div>
            <ul class="ms-l"><?php foreach ($msS as $x): ?><li<?= $x[2] ? ' class="on"' : '' ?>><?= ui_icon($x[1], 'w-4 h-4') ?><span><?= e($x[0]) ?></span><small><?= e($x[2] ? t('مفعّلة') : t('غير مفعّلة')) ?></small></li><?php endforeach; ?></ul>
            <?php if ($msN < count($msS)): ?><div class="ms-b"><button type="button" class="btn-primary" data-uc-msall<?= $ucDis ?>><?= e(t('تفعيل كل المزايا')) ?></button><span role="status"></span></div>
            <details><summary><?= e(t('هل تطلب Microsoft موافقة المسؤول؟')) ?></summary><p><?= e(t('أرسل هذا الطلب إلى مسؤول Microsoft 365 مرة واحدة. يوافق على كل الصلاحيات لكل الموظفين، ولا يحتاج إلى طلبات أخرى.')) ?></p><div class="ms-b"><button type="button" class="btn-primary" data-ms-cp="<?= e($msT) ?>"><?= e(t('نسخ الطلب')) ?></button><?php if (function_exists('mi_boxes') && mi_boxes((int)$me['id'])): ?><a class="btn-ghost" href="<?= e(url('mail') . '#new=' . rawurlencode((string)json_encode(['to' => '', 'subject' => t('طلب موافقة على صلاحيات Microsoft 365'), 'body' => $msT], JSON_UNESCAPED_UNICODE))) ?>"><?= e(t('إرساله بالبريد')) ?></a><?php endif; ?><button type="button" class="btn-ghost" data-ms-cp="<?= e(msa_admin_url()) ?>"><?= e(t('نسخ الرابط وحده')) ?></button><a class="btn-ghost" href="<?= e(msa_admin_url()) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('أنا المسؤول، فتح صفحة الموافقة')) ?></a></div>
              <details class="ms-p"><summary><?= e(t('الصلاحيات المطلوبة (%s)', count(msa_perms()))) ?></summary><p dir="ltr"><?php foreach (msa_perms() as $x): ?><code><?= e($x) ?></code> <?php endforeach; ?></p></details></details><?php endif; ?></div><?php endif; ?>
          <div class="uc-g"><div class="uc-gh"><b><?= e(t('واتساب')) ?></b><small><?= e(!$waOn && !$ucws ? t('غير مفعّل على المنصة بعد') : (count($ucws) > 1 ? t('تُفتح محادثاتك على الرقم الرئيسي، ويمكنك التبديل بين أرقامك.') : t('تظهر محادثاته في صفحة «واتساب الشخصي».'))) ?></small></div>
            <?php foreach ($ucws as $x) $ucRow('wa', $x['id'], '+' . $x['number'], $x['main'], count($ucws) > 1); ?>
            <?php if ($waOn && count($ucws) < UC_MAX): ?><button type="button" class="uc-add" data-uc-open="wa" data-id=""<?= $ucDis ?>><?= ui_icon('plus', 'w-4 h-4') ?><?= e($ucws ? t('ربط رقم آخر') : t('ربط رقمك')) ?></button><?php endif; ?></div>
        </section>

        <details class="card acx-c acx-out" data-s="sec"><summary><span><?= ui_icon('lock', 'w-5 h-5') ?></span><div><h2><?= e(t('إخراج بقية الأجهزة')) ?></h2><p><?= e(t('يبقى هذا الجهاز وحده داخل حسابك.')) ?></p></div><?= ui_icon('chevron-down', 'w-4 h-4') ?></summary>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="others_out"><span class="acx-pw"><input type="password" name="current" required autocomplete="current-password" class="input" dir="ltr" aria-label="<?= e(t('كلمة المرور الحالية')) ?>" placeholder="<?= e(t('كلمة المرور الحالية')) ?>"><button type="button" class="ac-eye" aria-pressed="false" aria-label="<?= e(t('إظهار كلمة المرور')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button></span><button class="btn-ghost"><?= e(t('أخرجها الآن')) ?></button></form></details>
        </div>

        <form method="post" class="card acx-c" id="ac-pw" data-s="sec">
          <?= csrf_field() ?><input type="hidden" name="action" value="password">
          <header><span><?= ui_icon('lock', 'w-5 h-5') ?></span><div><h2><?= e(t('كلمة المرور')) ?></h2><p><?= e(t('تغييرها يُخرج كل الأجهزة الأخرى من حسابك، ويصلك تنبيه بالبريد. الروابط الخارجية (مثل ربط Claude) تُلغى من صفحة «الربط الخارجي».')) ?></p></div></header>
          <?php if (!$imp && app_in((int)$me['id'])): ?><p class="rounded-xl border border-amber-200 bg-amber-50 text-amber-800 text-sm p-3" role="status"><?= e(t('دخلت برمز التطبيق، فاختر كلمة مرور جديدة دون كتابة القديمة.')) ?></p><?php else: ?><label class="block"><span class="label"><?= e(t('كلمة المرور الحالية')) ?></span><span class="acx-pw"><input type="password" name="current" required autocomplete="current-password" class="input" dir="ltr"><button type="button" class="ac-eye" aria-pressed="false" aria-label="<?= e(t('إظهار كلمة المرور')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button></span></label><?php endif; ?>
          <div class="acx-two">
            <label class="block"><span class="label"><?= e(t('كلمة المرور الجديدة')) ?></span><span class="acx-pw"><input type="password" name="new" id="ac-new" required minlength="8" maxlength="72" aria-describedby="ac-rules" autocomplete="new-password" class="input" dir="ltr"><button type="button" class="ac-eye" aria-pressed="false" aria-label="<?= e(t('إظهار كلمة المرور')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button></span></label>
            <label class="block"><span class="label"><?= e(t('أعد كتابتها')) ?></span><span class="acx-pw"><input type="password" name="new2" id="ac-new2" required maxlength="72" autocomplete="new-password" class="input" dir="ltr"><button type="button" class="ac-eye" aria-pressed="false" aria-label="<?= e(t('إظهار كلمة المرور')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button></span></label>
          </div>
          <div class="acx-meter" id="ac-meter" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
          <ul class="acx-rules" id="ac-rules">
            <?php foreach (['len' => t('8 أحرف على الأقل (إلزامي)'), 'case' => t('حرف كبير وحرف صغير'), 'num' => lang() === 'en' ? 'A number' : 'رقم', 'sym' => t('رمز مثل ! أو #'), 'same' => t('الكلمتان متطابقتان (إلزامي)')] as $k => $l): ?><li data-r="<?= $k ?>"><?= ui_icon('check', 'w-3 h-3') ?><?= e($l) ?></li><?php endforeach; ?>
          </ul>
          <footer><button class="btn-primary disabled:opacity-50" id="ac-go" disabled><?= e(t('غيّر كلمة المرور')) ?></button></footer>
        </form>

        <?php require __DIR__ . '/../views/account_security.php'; ?>
          <?php if (wa_agent_ready() && !xl_made((int)$me['id'])): $wsv = wr_user_phones((int)$me['id']); ?><section class="card acx-c acx-rc" data-s="sec"><div class="acx-ch<?= $wsv ? ' on' : '' ?>"><span class="uc-ic uc-wa"><?= ui_icon('lock', 'w-5 h-5') ?></span><div class="min-w-0 flex-1"><b class="block"><?= e(t('استعادة كلمة المرور من واتساب')) ?></b><small class="block"><?= e($wsv ? t('رقمك مربوط، وتستطيع استعادة كلمة المرور منه.') : t('اربط رقمك برسالة واحدة، لتستعيد كلمة المرور من واتساب إن نسيتها.')) ?></small></div><a class="btn-ghost" href="<?= e(url('link_wa', ['from' => 'account'])) ?>"><?= e($wsv ? t('إدارة') : t('ربط الرقم')) ?></a></div></section><?php endif; ?>

        <section class="card acx-c acx-wide" id="acx-ws" data-s="ws">
          <header><span><?= ui_icon('building', 'w-5 h-5') ?></span><div><h2><?= e(t('شركاتك')) ?></h2><p><?= e(t('دورك في كل شركة، والانتقال إليها بضغطة واحدة.')) ?></p></div><a href="<?= e(url('workspaces')) ?>" class="btn-ghost !py-1.5 text-sm"><?= e(t('إدارة الشركات')) ?></a></header>
          <div class="acx-wsl"><?php foreach ($mine as $w): $on = $cur && (int)$cur['id'] === (int)$w['id']; $ok = ws_access_state($w)['ok'] ?? true; ?>
            <div class="acx-w<?= $on ? ' on' : '' ?>"><i><?= e(mb_strtoupper(mb_substr($w['name'], 0, 1))) ?></i><div><b dir="auto"><?= e($w['name']) ?></b><small><?= e(role_label((string)$w['my_role'], (int)$w['id'])) ?></small></div>
              <?php if ($on): ?><em><?= e(t('المفتوحة الآن')) ?></em><?php elseif (!$ok): ?><a href="<?= e(url('ws_status', ['id' => (int)$w['id']])) ?>"><?= e(t('متابعة الحالة')) ?></a><?php else: ?><form method="post" action="<?= e(url('switch')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button aria-label="<?= e(t('فتح شركة %s', $w['name'])) ?>"><?= e(t('فتح')) ?></button></form><?php endif; ?></div>
          <?php endforeach; ?></div>
          <?php if (!$mine): ?><p class="text-sm text-ink-500"><?= e(t('ليست لديك شركات بعد')) ?></p><?php endif; ?>
        </section>
      </div>

      <aside class="acx-side">
        <?php if ($pct < 100): ?><section class="card acx-c acx-rd" data-s="me">
          <header><span class="acx-ring" style="--p:<?= $pct ?>"><b><?= $pct ?>%</b></span><div><h2><?= e(t('جاهزية حسابك')) ?></h2><p><?= e(t('أكمل الخطوات الباقية لتعمل كل المزايا باسمك.')) ?></p></div></header>
          <ul><?php foreach ($todo as $x): [$ok, $l, $h] = $x; if (!$ok && isset($x[3])) $l = $x[3]; ?><li class="<?= $ok ? 'ok' : '' ?>"><?= ui_icon($ok ? 'check' : 'plus', 'w-3.5 h-3.5') ?><?php if ($ok): ?><span><?= e($l) ?></span><?php else: ?><a href="<?= $h ?>"><?= e($l) ?></a><?php endif; ?></li><?php endforeach; ?></ul>
        </section><?php endif; ?>
        <section class="card acx-c acx-act" id="acx-act" data-s="act">
          <header><span><?= ui_icon('clock', 'w-5 h-5') ?></span><div><h2><?= e(t('آخر نشاطك')) ?></h2><p><?= e(t('إن رأيت نشاطًا لم تقم به، فغيّر كلمة المرور فورًا.')) ?></p></div></header>
          <?php if (!$acts): ?><p class="text-sm text-ink-500"><?= e(t('لا يوجد نشاط مسجَّل.')) ?></p><?php else: ?>
          <div class="acx-seg" role="group" aria-label="<?= e(t('تصفية النشاط')) ?>"><?php foreach (['' => t('الكل'), 'sec' => t('الدخول والأمان'), 'work' => t('العمل')] as $k => $l): ?><button type="button" data-g="<?= $k ?>" aria-pressed="<?= $k === '' ? 'true' : 'false' ?>" class="<?= $k === '' ? 'on' : '' ?>"><?= e($l) ?></button><?php endforeach; ?></div>
          <div class="acx-log" id="acx-log"><?php $day = ''; $today = fmt_date(gmdate('Y-m-d H:i:s') . 'Z', 'Y-m-d'); $yes = fmt_date(gmdate('Y-m-d H:i:s', time() - 86400) . 'Z', 'Y-m-d');
            foreach ($acts as $a): if ($a['day'] !== $day): $day = $a['day']; ?><h4><?= e($day === $today ? t('اليوم') : ($day === $yes ? t('أمس') : implode('/', array_reverse(explode('-', $day))))) ?></h4><?php endif; ?>
            <div class="acx-l" data-g="<?= $a['l']['g'] ?>"><span class="<?= $a['l']['g'] ?>"><?= ui_icon($a['l']['ic'], 'w-4 h-4') ?></span><div><b><?= e($a['l']['t']) ?><?php if ($a['n'] > 1): ?><i>×<?= $a['n'] ?></i><?php endif; ?></b><?php if ($a['ws'] !== '' || $a['d'] !== ''): ?><small><?php if ($a['ws'] !== ''): ?><bdi><?= e($a['ws']) ?></bdi><?php endif; ?><?= $a['ws'] !== '' && $a['d'] !== '' ? ' · ' : '' ?><?php if ($a['d'] !== ''): ?><bdi><?= e($a['d']) ?></bdi><?php endif; ?></small><?php endif; ?></div><time dir="ltr"><?= e($a['at']) ?></time></div><?php endforeach; ?></div>
          <p class="text-sm text-ink-500" id="acx-none" role="status" hidden><?= e(t('لا يوجد نشاط من هذا النوع.')) ?></p>
          <button type="button" class="acx-more" id="acx-more"><?= e(t('عرض المزيد')) ?></button><?php endif; ?>
        </section>
      </aside>
      </div>
      <script<?= csp_nz() ?>>/* الأقسام: من الرابط، ثم آخر قسم فُتح. تعمل قبل الرسم الأول */
      (function () { var r = document.getElementById('acx'), A = [].slice.call(document.querySelectorAll('#acx-nav a')), has = function (k) { return A.some(function (a) { return a.dataset.go === k; }); };
        function go(k, keep) { if (!has(k)) k = 'me'; r.dataset.on = k; try { sessionStorage.setItem('acx', k); } catch (e) {}
          [].forEach.call(r.querySelectorAll('[data-s]'), function (x) { x.classList.toggle('acx-off', x.dataset.s.split(' ').indexOf(k) < 0); });
          A.forEach(function (a) { var on = a.dataset.go === k; a.classList.toggle('on', on); if (on) { a.setAttribute('aria-current', 'page'); var n = a.parentNode; n.scrollLeft += a.getBoundingClientRect().left - n.getBoundingClientRect().left - (n.clientWidth - a.offsetWidth) / 2; } else a.removeAttribute('aria-current'); });
          if (!keep) window.scrollTo({ top: 0 }); }
        function hash() { var h = location.hash.slice(1); if (!h) return ''; if (h.slice(0, 2) === 's-') return h.slice(2); if (h === 'ms-all') return 'ms'; var e = document.getElementById(h), c = e && e.closest('[data-s]'); return c ? c.dataset.s.split(' ')[0] : ''; }
        var s = ''; try { s = sessionStorage.getItem('acx') || ''; } catch (e) {} go(hash() || s, true);
        addEventListener('hashchange', function () { var k = hash(); if (k) go(k, location.hash.slice(0, 3) !== '#s-'); }); })();
      </script>
    </div>
        <dialog id="uc-mail-dlg" class="mk-dlg uc-dlg ucm" aria-labelledby="uc-mail-h"><form id="uc-mf" data-no-ajax>
          <header class="ucm-h"><span class="ucm-hi"><?= ui_icon('mail', 'w-5 h-5') ?></span>
            <div class="ucm-ht"><h2 id="uc-mail-h"><?= e(t('ربط بريدك الإلكتروني')) ?></h2><p><?= e(t('لتُرسَل رسائلك وطلبات التسعير من عنوانك وباسمك.')) ?></p></div>
            <button type="button" class="mk-x" data-close aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></header>
          <div class="ucm-b">
            <div class="ucm-f">
              <div class="ucm-lbl"><?= e(t('مزوّد البريد')) ?></div>
              <div class="uc-presets ucm-pv"><?php $ucG = ['gmail' => ['G', '#ea4335'], 'outlook' => ['O', '#0a66c2'], 'zoho' => ['Z', '#e8a400'], 'custom' => ['@', '#64748b']]; foreach (uc_mail_presets() as $k => $p): ?><label><input type="radio" name="preset" value="<?= e($k) ?>"<?= $k === 'gmail' ? ' checked' : '' ?> data-host="<?= e($p['host']) ?>" data-port="<?= (int)$p['port'] ?>" data-sec="<?= e($p['secure']) ?>" data-help="<?= e($p['help']) ?>" data-steps="<?= e(json_encode(['s' => $p['steps'] ?? [], 'l' => $p['link'] ?? '', 'll' => $p['link_l'] ?? '', 'n' => $p['note'] ?? '', 'ms' => $k !== 'outlook' ? [] : (uc_ms_ready() ? [t('اضغط «تسجيل الدخول بحساب Microsoft».'), t('اختر حسابك في صفحة Microsoft، ثم اضغط «قبول».'), t('تعود إلى هنا تلقائيًّا وبريدك مربوط.')] : [])], JSON_UNESCAPED_UNICODE)) ?>"><span><i style="--c:<?= e($ucG[$k][1] ?? '#64748b') ?>"><?= e($ucG[$k][0] ?? '@') ?></i><?= e($p['label']) ?></span></label><?php endforeach; ?></div>
              <div class="ucm-ms" id="ucm-ms" data-ready="<?= uc_ms_ready() ? 1 : 0 ?>" hidden>
                <?php if (uc_ms_ready()): ?>
                <b><?= e(t('اربط بريدك بضغطة واحدة')) ?></b><p><?= e(t('تفتح صفحة Microsoft الرسمية، فتختار حسابك وتوافق، ثم تعود إلى هنا. لا نرى كلمة مرورك ولا نحفظها.')) ?></p>
                <button type="button" class="uc-ms" data-uc-ms><svg viewBox="0 0 23 23" width="18" height="18"><path fill="#f35325" d="M1 1h10v10H1z"/><path fill="#81bc06" d="M12 1h10v10H12z"/><path fill="#05a6f0" d="M1 12h10v10H1z"/><path fill="#ffba08" d="M12 12h10v10H12z"/></svg><?= e(t('تسجيل الدخول بحساب Microsoft')) ?></button>
                <?php endif; ?>
                <button type="button" class="ucm-alt" id="ucm-alt"><?= e(t('لديّ بريد شركة وأريد استخدام كلمة المرور')) ?></button>
              </div>
              <div class="ucm-tip" id="ucm-tip" hidden><b><?= e(t('تريد الربط بضغطة واحدة دون كلمة مرور؟')) ?></b> <?php if (can('integrations.manage')): ?><?= e(t('فعّل Microsoft مرة واحدة لشركتك، ثم يربط كل موظف بريده بضغطة.')) ?> <a href="<?= e(url('connectors')) ?>#microsoft"><?= e(t('فتح تكاملات الشركة')) ?></a><?php else: ?><?= e(t('اطلب من مدير شركتك تفعيل Microsoft من صفحة التكاملات.')) ?><?php endif; ?></div>
              <label class="block"><span class="label"><?= e(t('بريدك الإلكتروني')) ?></span><input name="email" type="email" dir="ltr" required class="input" autocomplete="email" value=""><small class="ucm-det" id="ucm-det" hidden></small></label>
              <label class="block"><span class="label"><?= e(t('كلمة المرور / كلمة مرور التطبيق')) ?></span><span class="ucm-pw"><input name="pass" type="password" dir="ltr" autocomplete="new-password" class="input" data-kept="<?= e(t('محفوظة. اتركها فارغة لإبقائها.')) ?>"><button type="button" class="ucm-eye" data-ucm-eye aria-label="<?= e(t('إظهار كلمة المرور')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button></span></label>
              <label class="block"><span class="label"><?= e(t('الاسم الظاهر للمستلم')) ?></span><input name="name" class="input" value="<?= e($me['name']) ?>"></label>
              <details class="uc-adv" id="uc-adv"><summary><?= e(t('إعدادات متقدمة')) ?></summary><div class="grid grid-cols-2 gap-2 mt-2">
                <label class="block col-span-2"><span class="label"><?= e(t('خادم الإرسال (SMTP)')) ?></span><input name="host" dir="ltr" class="input" value=""></label>
                <label class="block"><span class="label"><?= e(t('المنفذ')) ?></span><input name="port" type="number" min="1" max="65535" list="uc-ports" dir="ltr" class="input" value=""></label>
                <label class="block"><span class="label"><?= e(t('التشفير')) ?></span><select name="secure" class="input"><option value="ssl">SSL</option><option value="tls">TLS (STARTTLS)</option></select></label><datalist id="uc-ports"><option value="465"><option value="587"><option value="2525"><option value="25"></datalist>
                <label class="block col-span-2"><span class="label"><?= e(t('اسم المستخدم (إن اختلف عن البريد)')) ?></span><input name="user" dir="ltr" class="input" value=""></label></div></details>
              <div class="ucm-msg" id="ucm-msg" role="alert" hidden></div>
            </div>
            <aside class="ucm-g"><div class="ucm-gt"><?= ui_icon('bulb', 'w-4 h-4') ?><b><?= e(t('خطوات الربط')) ?></b><span id="ucm-gn"></span></div>
              <div class="uc-help" id="uc-help"></div>
              <p class="ucm-safe" id="ucm-safe"><?= ui_icon('lock', 'w-4 h-4') ?><span><?= e(t('تُحفظ كلمة المرور مشفّرة، ونختبر الاتصال برسالة تجربة تصلك أنت فقط.')) ?></span></p></aside>
          </div>
          <footer class="ucm-ft"><button type="button" class="btn-ghost text-red-600" id="ucm-del" data-uc-del="mail" hidden><?= e(t('إلغاء الربط')) ?></button><span class="ucm-sp"></span><button type="button" class="btn-ghost" data-close><?= e(t('إلغاء')) ?></button><button class="btn-primary" id="ucm-go"><?= e(t('اختبار وحفظ')) ?></button></footer>
        </form></dialog>
        <dialog id="uc-wa-dlg" class="mk-dlg uc-dlg" aria-labelledby="uc-wa-h"><div class="p-6 text-center">
          <div class="flex items-center justify-between mb-2"><h2 class="font-bold text-lg" id="uc-wa-h"><?= e(t('ربط واتساب')) ?></h2><button type="button" class="mk-x" data-close aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
          <div id="uc-wa-body" aria-live="polite"></div>
        </div></dialog>
    <script<?= csp_nz() ?>>
    (function () {
      var $ = function (i) { return document.getElementById(i); }, nm = $('ac-name'), sv = $('ac-save');
      nm.addEventListener('input', function () { var v = nm.value.trim(); $('ac-nm').textContent = v || '…'; sv.disabled = !v || v === nm.dataset.was; });
      document.querySelectorAll('.ac-eye').forEach(function (b) { b.onclick = function () { var i = b.previousElementSibling, sh = i.type === 'password'; i.type = sh ? 'text' : 'password'; b.classList.toggle('on', sh); b.setAttribute('aria-pressed', sh ? 'true' : 'false'); }; });
      var n = $('ac-new'), n2 = $('ac-new2'), bars = $('ac-meter').children, rules = $('ac-rules').children, go = $('ac-go');
      function paint() {
        var p = n.value, r = { len: p.length >= 8, case: /[a-z]/.test(p) && /[A-Z]/.test(p), num: /\d/.test(p), sym: /[^A-Za-z0-9]/.test(p), same: !!p && p === n2.value };
        var s = (r.len ? 1 : 0) + (r.case ? 1 : 0) + (r.num ? 1 : 0) + (r.sym ? 1 : 0); if (p && (/^(.)\1+$/.test(p) || /^(1234|password|qwerty)/i.test(p))) s = 1; if (p && !s) s = 1;
        [].forEach.call(bars, function (b, i) { b.className = p && i < s ? 'l' + s : ''; });
        [].forEach.call(rules, function (l) { l.classList.toggle('ok', r[l.dataset.r]); });
        go.disabled = !(r.len && r.same);
      }
      n.addEventListener('input', paint); n2.addEventListener('input', paint); paint();
      document.querySelectorAll('.acx-th a').forEach(function (a) { a.addEventListener('click', function (e) { var tg = document.querySelector('[data-theme-toggle]'); if (!tg) return; e.preventDefault(); if ((a.dataset.th === 'dark') !== document.documentElement.classList.contains('dark')) tg.click(); }); });
      var log = $('acx-log'); if (!log) return;
      var g = '', lim = 8, more = $('acx-more'), none = $('acx-none');
      function draw() {
        var c = 0, tot = 0; [].forEach.call(log.children, function (x) { if (!x.dataset.g) return; var m = !g || x.dataset.g === g; if (m) tot++; x.hidden = !m || ++c > lim; });
        [].forEach.call(log.children, function (h) { if (h.tagName !== 'H4') return; var x = h.nextElementSibling, any = false; while (x && x.tagName !== 'H4') { if (!x.hidden) any = true; x = x.nextElementSibling; } h.hidden = !any; });
        more.hidden = tot <= lim; none.hidden = tot > 0;
      }
      document.querySelectorAll('.acx-seg button').forEach(function (b) { b.onclick = function () { document.querySelectorAll('.acx-seg button').forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); g = b.dataset.g; lim = 8; draw(); }; });
      more.onclick = function () { lim += 15; draw(); }; draw();
    })();
    </script>
    <?php
}, ['hideTitle' => true]);
