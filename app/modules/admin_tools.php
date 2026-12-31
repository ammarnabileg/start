<?php
/**
 * أدوات مشتركة لصفحات إدارة المنصة وصفحات الدخول: قراءة المدخلات، والعدّادات، وتأكيد هوية المدير، والحذف الآمن.
 */

/** قيمة نصية من النموذج أو الرابط: مصفوفة مرسلة عمدًا تُعامل كقيمة فارغة بدل خطأ */
function in_str(array $src, string $k, int $max = 1000): string
{
    $v = $src[$k] ?? '';
    return is_string($v) ? mb_substr(trim(mb_scrub($v, 'UTF-8')), 0, $max) : '';
}
/** كلمة مرور كما كُتبت (لا تُقص مسافاتها) */
function in_pass(string $k): string { $v = $_POST[$k] ?? ''; return is_string($v) ? $v : ''; }
/** تاريخ صحيح فعلًا بصيغة YYYY-MM-DD، أو null */
function in_date(array $src, string $k): ?string
{
    $v = in_str($src, $k, 10);
    return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && (int)$m[1] >= 1970 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : null;
}
/** نص بحث داخل LIKE: الرموز % و _ تُقرأ حرفيًا */
/** بحث يوحّد الحروف العربية: «شركه» تجد «شركة». العمود من الكود لا من المستخدم */
function ar_like(string $col): string { foreach (['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي'] as $a => $b) $col = "REPLACE($col, '$a', '$b')"; return $col . ' LIKE ?'; }
function ar_like_q(string $q): string { return like_q(crm_ar_norm($q)); }
/** خطأ اسم كتبه المدير: فارغ أو من أحرف لا تُرى أو أطول من الحد، بدل أن يُقص بصمت */
function name_error(string $k, int $max, string $empty): ?string
{
    $v = in_str($_POST, $k, 5000); if (preg_replace('/[\p{Cf}\p{Cc}\p{Z}\s]+/u', '', $v) === '') return $empty;
    return mb_strlen($v) > $max ? t('الاسم أطول من المسموح. اكتبه في %s حرفًا على الأكثر.', $max) : null;
}
function like_q(string $q): string { return '%' . addcslashes($q, '%_\\') . '%'; }

/** بصمة قصيرة لا يمكن عكسها دون مفتاح المنصة (عنوان الزائر أو بريده لا يُحفظ كما هو) */
function priv_hash(string $v): string { return substr(hash_hmac('sha256', $v, (string)(app_config()['app_key'] ?? 'shohad')), 0, 32); }

/* ---------- عدّادات المحاولات (جدول login_attempts، بمفتاح يخص كل نوع) ---------- */
function throttle_count(string $kind, string $id, int $minutes): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND created_at > (NOW() - INTERVAL ' . max(1, $minutes) . ' MINUTE)');
    $st->execute([$kind . ':' . priv_hash($id)]);
    return (int)$st->fetchColumn();
}
function throttle_hit(string $kind, string $id): void { db()->prepare('INSERT INTO login_attempts (ip) VALUES (?)')->execute([$kind . ':' . priv_hash($id)]); }
/** إلغاء آخر محاولة محسوبة: فشلت لسبب من عندنا أو من موقع لا يُقرأ */
function throttle_undo(string $kind, string $id): void { db()->prepare('DELETE FROM login_attempts WHERE ip = ? ORDER BY id DESC LIMIT 1')->execute([$kind . ':' . priv_hash($id)]); }
function throttle_clear(string $kind, string $id): void { db()->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$kind . ':' . priv_hash($id)]); }

/* ---------- كلمات المرور والجلسة ---------- */
/** قواعد كلمة المرور الجديدة نفسها في التسجيل والاستعادة وإدارة المستخدمين. الفحص الخارجي آخر خطوة */
function password_rule_error(string $p): ?string
{
    if (mb_strlen($p) < 8) return t('كلمة السر لازم تكون 8 حروف على الأقل.');
    if (strpos($p, "\0") !== false) return t('كلمة المرور تحتوي رمزًا غير مسموح.');
    if (strlen($p) > 72) return t('كلمة المرور أطول من الحد المسموح (72 حرفًا إنجليزيًا أو 36 حرفًا عربيًا تقريبًا).'); // bcrypt يتجاهل ما بعدها بصمت
    if (trim($p) === '' || count(array_unique(mb_str_split($p))) < 3) return t('كلمة المرور سهلة التخمين. استخدم حروفًا متنوعة.');
    return pwned_password_error($p);
}
/** تحقق بزمن واحد سواء وُجد الحساب أو لا */
function password_check(?array $u, string $p): bool
{
    $dummy = '$2y$' . sprintf('%02d', PASSWORD_BCRYPT_DEFAULT_COST) . '$vThJ135o1j48bzQZI4e04OtHwuSVVXz70x7hTQN9/AGXQFUTYHz16';
    $ok = password_verify($p, $u ? (string)$u['password_hash'] : $dummy);
    return $u !== null && $ok;
}
/** جلسة جديدة لمستخدم دخل للتو: لا يرث شيئًا من مستخدم سابق على الجهاز نفسه، إلا وجهته ودعوته وتقريره المجاني */
function session_login(int $uid): void
{
    $keep = array_intersect_key($_SESSION, array_flip(['invite_token', 'after_login', 'grow', 'flash']));
    session_regenerate_id(true);
    $_SESSION = $keep; $_SESSION['uid'] = $uid;
}
/** علامة جهاز دخل منه الحساب من قبل: محاولات الغرباء على البريد نفسه لا تقفل صاحبه */
function device_token(string $email): string { return hash_hmac('sha256', 'dev|' . $email, (string)(app_config()['app_key'] ?? 'shohad')); }
function device_known(string $email): bool { $c = $_COOKIE['zdev'] ?? ''; return is_string($c) && in_array(device_token($email), array_slice(explode('.', $c), 0, 5), true); }
function device_remember(string $email): void
{
    $t = device_token($email); $c = $_COOKIE['zdev'] ?? ''; $l = is_string($c) ? array_filter(explode('.', $c), function ($x) use ($t) { return $x !== $t && preg_match('/^[a-f0-9]{64}$/', $x); }) : [];
    setcookie('zdev', implode('.', array_slice(array_merge([$t], array_values($l)), 0, 5)), ['expires' => time() + 180 * 86400, 'path' => '/', 'secure' => strpos(base_url(), 'https://') === 0, 'httponly' => true, 'samesite' => 'Lax']);
}

/* ---------- إدارة المنصة ---------- */
/** حماية ثانية داخل الصفحة نفسها، بجانب فحص الموجّه */
function admin_only(): void { if (!is_admin() || !empty($_SESSION['impersonator'])) redirect(url('dashboard')); }

/** الإجراءات التي لا رجعة فيها تطلب كلمة مرور المدير نفسه: رسالة خطأ أو null */
function admin_password_error(): ?string
{
    $id = (int)(current_user()['id'] ?? 0);
    if (throttle_count('adm', (string)$id, 15) >= 5) return t('محاولات كثيرة بكلمة مرور خاطئة. انتظر 15 دقيقة.');
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?'); $st->execute([$id]); $h = (string)$st->fetchColumn();
    if ($h !== '' && password_verify(in_pass('admin_password'), $h)) return null;
    throttle_hit('adm', (string)$id);
    return t('كلمة مرور حسابك أنت (%s) غير صحيحة، ولم يُنفَّذ الإجراء.', (string)(current_user()['email'] ?? ''));
}
function admin_password_field(string $id): string
{
    // البريد المخفي يجعل المتصفح يقترح كلمة مرور المدير نفسه، لا كلمة مرور الحساب الذي يعدّله
    $m = (string)(current_user()['email'] ?? '');
    return '<div class="adm-pw"><input type="email" value="' . e($m) . '" autocomplete="username" readonly hidden><label class="block" for="' . e($id) . '"><span class="label">' . e(t('كلمة مرور حسابك أنت')) . '</span><input id="' . e($id) . '" name="admin_password" type="password" required autocomplete="current-password" class="input" dir="ltr" aria-describedby="' . e($id) . '-h"></label>'
        . '<p id="' . e($id) . '-h" class="text-xs text-ink-500 mt-1">' . e(t('كلمة المرور التي تدخل بها إلى المنصة، لنتأكد أنك صاحب الطلب. حسابك:')) . ' <bdi dir="ltr">' . e($m) . '</bdi></p></div>';
}

/** عدد مديري المنصة النشطين مع حجز صفوفهم داخل المعاملة: يمنع مديرَين من إلغاء أحدهما الآخر في اللحظة نفسها */
function admins_lock_count(): int { return count(db()->query("SELECT id FROM users WHERE role = 'admin' AND COALESCE(status, 'active') = 'active' FOR UPDATE")->fetchAll()); }

/** الشركات التي لا مالك نشطًا لها غير هذا المستخدم */
function user_sole_owner_of(int $uid): array
{
    $st = db()->prepare("SELECT w.id, w.name FROM workspace_users wu JOIN workspaces w ON w.id = wu.workspace_id AND COALESCE(w.status, 'active') <> 'deleted'
        WHERE wu.user_id = ? AND wu.role = 'owner' AND wu.status = 'active' AND NOT EXISTS (SELECT 1 FROM workspace_users x JOIN users xu ON xu.id = x.user_id AND COALESCE(xu.status, 'active') = 'active'
            WHERE x.workspace_id = wu.workspace_id AND x.user_id <> wu.user_id AND x.role = 'owner' AND x.status = 'active') ORDER BY w.name");
    $st->execute([$uid]);
    return $st->fetchAll();
}

/** حذف مستخدم: كل الخطوات معًا أو لا شيء. يرجع رسالة خطأ أو null */
function user_delete(int $uid): ?string
{
    $pdo = db(); $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT id, email, role FROM users WHERE id = ? FOR UPDATE'); $st->execute([$uid]); $u = $st->fetch();
        if (!$u) { $pdo->rollBack(); return t('هذا الحساب لم يعد موجودًا.'); }
        if ($u['role'] === 'admin') { $pdo->rollBack(); return t('أزل صلاحية مدير المنصة من هذا الحساب قبل حذفه.'); }
        $ow = $pdo->prepare("SELECT workspace_id FROM workspace_users WHERE user_id = ? AND role = 'owner' AND status = 'active'"); $ow->execute([$uid]);
        foreach ($ow->fetchAll(PDO::FETCH_COLUMN) as $wid) owners_lock_count((int)$wid);
        $sole = array_column(user_sole_owner_of($uid), 'name');
        if ($sole) { $pdo->rollBack(); return t('لا يمكن حذف الحساب لأنه المالك الوحيد في: %s. عيّن مالكًا آخر من صفحة الشركات أولًا.', implode('، ', $sole)); }
        $pdo->prepare('DELETE FROM mcp_tokens WHERE user_id = ?')->execute([$uid]); // رموز المساعد الخارجي باسمه
        $ucn = ['mi_card_' . $uid, 'tm_rd_' . $uid, 'tm_rdx_' . $uid, 'uc_cop_' . $uid, 'uc_tm_' . $uid, 'uc_od_' . $uid, 'uc_mgmail_' . $uid, 'uc_mgcal_' . $uid, 'ma_day_' . $uid, 'uc_mail_' . $uid, 'uc_mails_' . $uid, 'uc_mail0_' . $uid, 'uc_wa_main_' . $uid]; foreach (uc_wa_slots($uid) as $s1) { $ucn[] = 'uc_wa_num_' . $s1; $ucn[] = 'uc_wa_lid_' . $s1; } $pdo->prepare('DELETE FROM settings WHERE name IN (' . implode(',', array_fill(0, count($ucn), '?')) . ')')->execute($ucn); // بيانات دخول بريده الشخصي
        // محادثاته مع المساعد الذكي تُحذف مع حسابه
        if (setting('copilot_db_v1', '') === '1') { $pdo->prepare('DELETE m FROM copilot_msgs m JOIN copilot_convs c ON c.id = m.conv_id WHERE c.user_id = ?')->execute([$uid]); $pdo->prepare('DELETE FROM copilot_convs WHERE user_id = ?')->execute([$uid]); }
        if (setting('copilot_acts_v1', '') === '1') $pdo->prepare('DELETE FROM copilot_acts WHERE user_id = ?')->execute([$uid]);
        gr_keep_drop($uid);
        $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
        $pdo->commit();
        return null;
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('user_delete: ' . $e->getMessage()); return t('تعذّر الحذف، ولم يتغير شيء. حاول مرة أخرى.'); }
}

/** بريد إلى مالكي الشركة عند تغير حالة طلبها أو وصولها. يُرسل بعد وصول الرد إلى المتصفح، وفشله لا يوقف القرار */
function ws_owner_mail(int $wid, string $subjectKey, array $lineKeys, string $wsName): void
{
    $st = db()->prepare("SELECT u.email FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.role = 'owner' AND wu.status = 'active' AND COALESCE(u.status, 'active') = 'active'");
    $st->execute([$wid]); $to = $st->fetchAll(PDO::FETCH_COLUMN); if (!$to) return;
    $l = (string)setting('ws_lang_' . $wid, '') ?: (string)setting('default_lang', 'en');
    [$sub, $html] = with_lang($l, function () use ($subjectKey, $lineKeys, $wsName) {
        $h = '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.8;color:#081510" dir="' . (is_rtl() ? 'rtl' : 'ltr') . '">';
        foreach ($lineKeys as $k) $h .= '<p>' . e(is_array($k) ? t(...$k) : t($k)) . '</p>';
        if (site_base() !== '') $h .= '<p><a href="' . e(site_base() . '/' . url('workspaces')) . '" style="display:inline-block;background:#078248;color:#fff;padding:10px 20px;border-radius:10px;text-decoration:none">' . e(t('فتح شركاتي')) . '</a></p>';
        return [t($subjectKey, $wsName), $h . '</div>'];
    });
    mail_after_response($to, $sub, $html);
}
/** إنهاء الرد فورًا والعمل يكمل بعده: مع PHP-FPM مباشرة، ومع غيره بإغلاق الاتصال في الردود الفارغة (التحويلات) */
function response_finish(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    ignore_user_abort(true);
    if (function_exists('fastcgi_finish_request')) { @fastcgi_finish_request(); return; }
    if (!headers_sent() && !(int)ob_get_length()) { header('Connection: close'); header('Content-Length: 0'); }
    while (ob_get_level() > 0) @ob_end_flush(); flush();
}
/** إرسال بريد بعد انتهاء الرد: صفحة المدير لا تنتظر خادم البريد، وزمن الرد لا يكشف شيئًا */
function mail_after_response(array $to, string $subject, string $html): void
{
    register_shutdown_function(function () use ($to, $subject, $html) {
        response_finish();
        foreach ($to as $x) { try { send_mail((string)$x, $subject, $html, smtp_platform_config()); } catch (Throwable $e) { error_log('mail: ' . $e->getMessage()); } }
    });
}

/** ترقيم صفحات موحد: [الصفحة، عدد الصفحات، الإزاحة] */
function pager(int $total, int $per, string $key = 'n'): array
{
    $pages = max(1, (int)ceil($total / $per)); $n = max(1, min($pages, (int)in_str($_GET, $key, 9)));
    return [$n, $pages, ($n - 1) * $per];
}
function pager_html(string $page, array $q, int $n, int $pages, string $key = 'n'): string
{
    if ($pages < 2) return '';
    $a = function (int $i, string $l) use ($page, $q, $key) { return '<a class="btn-ghost" href="' . e(url($page, $q + [$key => $i])) . '">' . e($l) . '</a>'; };
    return '<nav class="flex gap-2 justify-center mt-5 items-center" aria-label="' . e(t('صفحات النتائج')) . '">' . ($n > 1 ? $a($n - 1, t('السابق')) : '')
        . '<span class="text-sm text-ink-500">' . e(t('صفحة %s من %s', $n, $pages)) . '</span>' . ($n < $pages ? $a($n + 1, t('التالي')) : '') . '</nav>';
}
/** وقت مخزن (UTC) بتوقيت المتصفح للمنصة، بشكل واحد في كل صفحات الإدارة */
function adm_time(?string $utc, string $f = 'd/m/Y h:i A'): string { return $utc ? fmt_date($utc . (preg_match('/[Z+]/', $utc) ? '' : 'Z'), $f) : t('لا يوجد'); }
/** تاريخ بلا وقت (لا يُحوَّل بين المناطق الزمنية) */
function adm_day(string $d): string { return $d !== '' ? date('d/m/Y', (int)strtotime($d)) : ''; }
/** بطاقات أرقام موحدة: [[القيمة، الوصف، الرابط؟، تفاصيل؟]] */
function ui_kpis(array $items): string
{
    $h = '<div class="ui-kpis mb-6">';
    foreach ($items as $i) { $in = '<b><bdi>' . e((string)$i[0]) . '</bdi></b><span>' . e((string)$i[1]) . '</span>' . (!empty($i[3]) ? '<small class="block text-xs text-ink-500 mt-1">' . e((string)$i[3]) . '</small>' : '');
        $h .= !empty($i[2]) ? '<a class="ui-kpi" href="' . e($i[2]) . '">' . $in . '</a>' : '<div class="ui-kpi">' . $in . '</div>'; }
    return $h . '</div>';
}
/** سر محفوظ مشفّرًا، مع قراءة القيم القديمة المحفوظة دون تشفير */
function secret_setting(string $k): string { $v = (string)setting($k, ''); return preg_match('/^v[12]:/', $v) ? decrypt_secret($v) : $v; }
/** رابط خدمة خارجية يكتبه المدير: https بعنوان عام فقط، بلا بيانات دخول أو أجزاء زائدة. فارغ = مسموح */
function service_url_error(string $u): ?string
{
    if ($u === '') return null;
    $p = parse_url($u); $h = strtolower((string)($p['host'] ?? ''));
    if (!filter_var($u, FILTER_VALIDATE_URL) || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['query']) || isset($p['fragment'])) return t('اكتب رابطًا كاملًا يبدأ بـ https://');
    if ($h === 'localhost' || strpos($h, '.') === false || filter_var(trim($h, '[]'), FILTER_VALIDATE_IP) || preg_match('/\.(local|internal|lan)$/', $h)) return t('استخدم اسم نطاق عامًا، لا عنوانًا داخليًا.');
    return null;
}
/** حالة فراغ موحدة */
function ui_empty(string $title, string $text = '', string $icon = 'inbox', string $action = ''): string
{
    return '<div class="ds-state"><span class="ds-state-ico">' . ui_icon($icon, 'w-7 h-7') . '</span><span class="ds-state-title">' . e($title) . '</span>' . ($text !== '' ? '<span class="ds-state-text">' . e($text) . '</span>' : '')
        . ($action !== '' ? '<span class="ds-state-actions">' . $action . '</span>' : '') . '</div>';
}
/** نافذة إدارية موحدة: تُفتح بزر data-dlg، وتُملأ حقولها من data-v-الاسم (assets/admin.js) */
function adm_dialog(string $id, string $title, string $action, string $body, string $submit, bool $danger = false, string $intro = ''): string
{
    return '<dialog id="' . e($id) . '" class="wsx-dlg" aria-labelledby="' . e($id) . '-h"><form method="post" class="p-6 space-y-4">' . csrf_field()
        . '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="id" value="">'
        . '<h2 id="' . e($id) . '-h" class="font-bold text-lg text-ink-900">' . e($title) . ' <bdi data-t="name"></bdi></h2>' . ($intro !== '' ? '<p class="text-sm text-ink-600">' . e($intro) . '</p>' : '')
        . $body . '<div class="flex gap-2 justify-end pt-1"><button type="button" class="btn-ghost" data-close>' . e(t('إلغاء')) . '</button><button class="' . ($danger ? 'btn-danger' : 'btn-primary') . '">' . e($submit) . '</button></div></form></dialog>';
}
function adm_js(): string { return '<script src="assets/admin.js?v=' . asset_v('assets/admin.js') . '" defer></script>'; }

/* ---------- عدّادات الأدوات العامة (خطة النمو وتحليل الموقع) ---------- */
/** تعديل حالة اليوم المشتركة تحت قفل: زائران في اللحظة نفسها لا يمحو أحدهما عدّاد الآخر */
function day_state_edit(string $name, callable $fn): array
{
    return setting_json_edit($name, function ($st) use ($fn) { if (!is_array($st) || ($st['d'] ?? '') !== date('Ymd')) $st = ['d' => date('Ymd')]; return $fn($st); });
}
