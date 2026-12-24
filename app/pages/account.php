<?php
/** حسابي: الاسم، كلمة السر، وآخر نشاطك */
$pdo = db();
$me = current_user();

// قنوات التواصل الشخصية (إيميل + واتساب) — طلبات JSON
if ($_SERVER['REQUEST_METHOD'] === 'POST' && strpos((string)($_POST['action'] ?? ''), 'uc_') === 0) {
    $J = function (array $a) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    $uid = (int)$me['id']; $a = (string)$_POST['action'];
    if ($a === 'uc_mail_save') {
        $pr = uc_mail_presets()[(string)($_POST['preset'] ?? 'custom')] ?? uc_mail_presets()['custom'];
        $em = mb_strtolower(trim((string)($_POST['email'] ?? ''))); if (!filter_var($em, FILTER_VALIDATE_EMAIL)) $J(['ok' => false, 'error' => t('اكتب إيميلًا صحيحًا.')]);
        $old = uc_mail_get($uid); $pass = (string)($_POST['pass'] ?? ''); if ($pass === '' && $old) $pass = (string)$old['pass'];
        if ($pass === '') $J(['ok' => false, 'error' => t('اكتب كلمة المرور.')]);
        $m = ['preset' => (string)($_POST['preset'] ?? 'custom'), 'email' => $em, 'name' => mb_substr(trim((string)($_POST['name'] ?? '')) ?: (string)$me['name'], 0, 120),
            'host' => trim((string)($_POST['host'] ?? '')) ?: $pr['host'], 'port' => (int)($_POST['port'] ?? 0) ?: $pr['port'], 'secure' => in_array($_POST['secure'] ?? '', ['ssl', 'tls', 'none'], true) ? $_POST['secure'] : $pr['secure'],
            'user' => trim((string)($_POST['user'] ?? '')) ?: $em, 'pass' => $pass];
        if ($m['host'] === '') $J(['ok' => false, 'error' => t('اكتب عنوان خادم SMTP.')]);
        $c = ['host' => $m['host'], 'port' => $m['port'], 'secure' => $m['secure'], 'user' => $m['user'], 'pass' => $m['pass'], 'from' => $em, 'from_name' => $m['name']];
        try { smtp_check($c); } catch (Throwable $e) { $J(['ok' => false, 'error' => t('تعذّر الدخول إلى بريدك: %s', $e->getMessage())]); }
        save_setting('uc_mail_' . $uid, encrypt_secret(json_encode($m, JSON_UNESCAPED_UNICODE)));
        $sent = true; try { uc_mail_send($uid, $em, t('تم ربط بريدك بـ %s', (string)setting('site_name', 'AIPush')), '<p>' . e(t('تم ربط بريدك بنجاح، وستُرسل منه طلبات التسعير والرسائل.')) . '</p>'); } catch (Throwable $e) { $sent = false; }
        log_activity('account.mail_connect', $em); $J(['ok' => true, 'email' => $em, 'test' => $sent]);
    }
    if ($a === 'uc_ms_start') { if (!uc_ms_ready()) $J(['ok' => false, 'error' => t('تسجيل الدخول بحساب Microsoft غير مفعّل على المنصة بعد.')]); $J(['ok' => true, 'url' => uc_ms_auth_url($uid)]); }
    if ($a === 'uc_mail_del') { save_setting('uc_mail_' . $uid, ''); $J(['ok' => true]); }
    if ($a === 'uc_wa_connect') { try { $J(['ok' => true] + uc_wa_connect($uid)); } catch (Throwable $e) { $J(['ok' => false, 'error' => $e->getMessage()]); } }
    if ($a === 'uc_wa_state') $J(['ok' => true] + uc_wa_state($uid));
    if ($a === 'uc_wa_del') { uc_wa_disconnect($uid); $J(['ok' => true]); }
    $J(['ok' => false]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'password');
    if ($action === 'profile') {
        // تغيير الاسم مش محتاج كلمة السر
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '') {
            flash('error', t('اكتب اسمك.'));
        } else {
            $pdo->prepare("UPDATE users SET name = ? WHERE id = ?")->execute([mb_substr($name, 0, 120), $me['id']]);
            log_activity('account.profile');
            flash('success', t('اتحفظ.'));
        }
    } elseif ($action === 'others_out') {
        // بصمة الجلسات مبنية على تشفير كلمة المرور: إعادة تشفير الكلمة نفسها تُخرج كل جهاز آخر وتُبقي هذا الجهاز
        $cur = (string)($_POST['current'] ?? '');
        $st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?'); $st->execute([$me['id']]);
        if (!empty($_SESSION['impersonator'])) flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.'));
        elseif (!password_verify($cur, (string)$st->fetchColumn())) flash('error', t('كلمة المرور غير صحيحة.'));
        else {
            $nh = password_hash($cur, PASSWORD_DEFAULT); $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$nh, $me['id']]);
            session_regenerate_id(true); $_SESSION['pwfp'] = substr(hash('sha256', $nh), 0, 16);
            log_activity('account.others_out'); flash('success', t('أُخرجت كل الأجهزة الأخرى من حسابك.'));
        }
    } else {
        $cur = (string)($_POST['current'] ?? '');
        $new = (string)($_POST['new'] ?? '');
        $new2 = (string)($_POST['new2'] ?? $new);
        $st = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
        $st->execute([$me['id']]);
        if (!password_verify($cur, (string)$st->fetchColumn())) {
            flash('error', t('كلمة السر الحالية غلط.'));
        } elseif (!empty($_SESSION['impersonator'])) {
            flash('error', t('لا يمكن تغيير كلمة السر أثناء الدخول كمستخدم آخر.'));
        } elseif (mb_strlen($new) < 8) {
            flash('error', t('كلمة السر الجديدة لازم تكون 8 حروف على الأقل.'));
        } elseif ($new !== $new2) {
            flash('error', t('كلمتين السر الجداد مش زي بعض.'));
        } elseif ($pwe = pwned_password_error($new)) {
            flash('error', $pwe);
        } elseif (password_verify($new, (string)$pdo->query("SELECT password_hash FROM users WHERE id = " . (int)$me['id'])->fetchColumn())) {
            flash('error', t('كلمة السر الجديدة هي نفس القديمة.'));
        } else {
            $nh = password_hash($new, PASSWORD_DEFAULT); $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$nh, $me['id']]); try { $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$me['id']]); } catch (Throwable $e) {}
            session_regenerate_id(true); $_SESSION['pwfp'] = substr(hash('sha256', $nh), 0, 16); // الجلسة دي تفضل، والباقي يخرج
            log_activity('account.password');
            flash('success', t('كلمة السر اتغيرت.'));
        }
    }
    redirect(url('account'));
}

$st = $pdo->prepare("SELECT a.action, a.details, a.created_at, w.name ws FROM activity_log a LEFT JOIN workspaces w ON w.id = a.workspace_id WHERE a.user_id = ? ORDER BY a.id DESC LIMIT 150");
$st->execute([$me['id']]);
$acts = [];
foreach ($st->fetchAll() as $r) { // الإجراءات المتتالية المتطابقة في اليوم نفسه تُجمع في سطر واحد
    $l = act_label((string)$r['action']); $d = act_detail((string)$r['action'], (string)$r['details']); $day = fmt_date($r['created_at'] . 'Z', 'Y-m-d');
    $k = $day . '|' . $l['t'] . '|' . $d . '|' . $r['ws']; $n = count($acts);
    if ($n && $acts[$n - 1]['k'] === $k) { $acts[$n - 1]['n']++; continue; }
    $acts[] = ['k' => $k, 'day' => $day, 'l' => $l, 'd' => $d, 'ws' => (string)$r['ws'], 'at' => fmt_date($r['created_at'] . 'Z', 'h:i A'), 'n' => 1];
}
$acts = array_slice($acts, 0, 60);
$one = function (string $sql, array $p) use ($pdo) { try { $q = $pdo->prepare($sql); $q->execute($p); return $q->fetchColumn() ?: null; } catch (Throwable $e) { return null; } };
$prevLogin = $one("SELECT created_at FROM activity_log WHERE user_id = ? AND action = 'login' ORDER BY id DESC LIMIT 1 OFFSET 1", [$me['id']]);
$pwAt = $one("SELECT MAX(created_at) FROM activity_log WHERE user_id = ? AND action = 'account.password'", [$me['id']]);
try { $rs = $one('SELECT MAX(used_at) FROM password_resets WHERE user_id = ?', [$me['id']]); if ($rs && $rs > (string)$pwAt) $pwAt = $rs; } catch (Throwable $e) {}
$mine = user_workspaces(true);

render(t('حسابي'), 'account', function () use ($me, $acts, $prevLogin, $pwAt, $mine) {
    ?>
    <script src="<?= e(base_url() . '/assets/user-channels.js?v=' . asset_v('assets/user-channels.js')) ?>" defer></script>
    <?php
    $uid = (int)$me['id']; $ucm = uc_mail_get($uid); $ucw = (string)setting('uc_wa_num_' . $uid, ''); $waOn = uc_wa_ready();
    $cur = current_workspace(); $nw = count($mine);
    $todo = [
        [trim((string)$me['name']) !== '', t('اسمك مكتوب'), '#acx-me'],
        [(bool)$ucm, $ucm ? t('بريدك الشخصي مربوط') : t('اربط بريدك الشخصي'), '#uc'],
        [$ucw !== '', $ucw !== '' ? t('واتسابك مربوط') : t('اربط واتسابك'), '#uc'],
        [strtotime(($pwAt ?: $me['created_at']) . ' UTC') > time() - 86400 * 180, t('كلمة المرور حديثة (أقل من ستة أشهر)'), '#ac-pw', t('جدّد كلمة المرور، فلم تُغيَّر منذ ستة أشهر')],
    ];
    $done = count(array_filter($todo, fn($x) => $x[0])); $pct = (int)round($done / count($todo) * 100);
    ?>
    <div class="acx">
      <section class="acx-hero">
        <span class="acx-av" id="ac-av"><?= e(mb_strtoupper(mb_substr((string)$me['name'], 0, 1))) ?></span>
        <div class="acx-who">
          <h2 id="ac-nm"><?= e($me['name']) ?></h2>
          <p dir="ltr"><?= e($me['email']) ?></p>
          <div class="acx-tags">
            <?php if (($me['role'] ?? '') === 'admin'): ?><span class="on"><?= ui_icon('key', 'w-3.5 h-3.5') ?><?= e(t('مدير المنصة')) ?></span><?php endif; ?>
            <span><?= ui_icon('calendar', 'w-3.5 h-3.5') ?><?= e(t('عضو منذ %s', fmt_date($me['created_at'] . 'Z', 'd/m/Y'))) ?></span>
          </div>
        </div>
        <dl class="acx-kpi">
          <div><dt><?= e(t('شركاتك')) ?></dt><dd><?= $nw ?></dd></div>
          <div><dt><?= e(t('القنوات المتصلة')) ?></dt><dd><?= ($ucm ? 1 : 0) + ($ucw !== '' ? 1 : 0) ?><small> / 2</small></dd></div>
          <div><dt><?= e(t('الدخول السابق')) ?></dt><dd class="s"><?= e($prevLogin ? act_ago($prevLogin) : t('هذا أول دخول')) ?></dd></div>
          <div><dt><?= e(t('آخر تغيير لكلمة المرور')) ?></dt><dd class="s"><?= e($pwAt ? act_ago($pwAt) : t('لا تغيير مسجَّل')) ?></dd></div>
        </dl>
      </section>

      <div class="acx-main">
        <form method="post" class="card acx-c" id="acx-me">
          <?= csrf_field() ?><input type="hidden" name="action" value="profile">
          <header><span><?= ui_icon('user', 'w-5 h-5') ?></span><div><h3><?= e(t('بياناتك')) ?></h3><p><?= e(t('يظهر اسمك لفريقك وفي الرسائل التي ترسلها.')) ?></p></div></header>
          <label class="block"><span class="label"><?= e(t('الاسم')) ?></span><input name="name" id="ac-name" value="<?= e($me['name']) ?>" data-was="<?= e($me['name']) ?>" required maxlength="120" class="input"></label>
          <label class="block"><span class="label"><?= e(t('البريد الإلكتروني للدخول')) ?></span><input value="<?= e($me['email']) ?>" class="input acx-ro" dir="ltr" readonly tabindex="-1"></label>
          <footer><button class="btn-primary" id="ac-save" disabled><?= e(t('حفظ')) ?></button></footer>
        </form>

        <section class="card acx-c" id="acx-look">
          <header><span><?= ui_icon('palette', 'w-5 h-5') ?></span><div><h3><?= e(t('اللغة والمظهر')) ?></h3><p><?= e(t('يخصّان حسابك وحدك، ولا يؤثران في فريقك.')) ?></p></div></header>
          <span class="label"><?= e(t('لغة الواجهة')) ?></span>
          <div class="acx-opt"><?php foreach (['ar' => ['ع', 'العربية'], 'en' => ['EN', 'English']] as $k => [$g, $l]): ?><a href="<?= e(url('pref', ['lang' => $k])) ?>" class="<?= lang() === $k ? 'on' : '' ?>"<?= lang() === $k ? ' aria-current="true"' : '' ?>><i><?= $g ?></i><b><?= $l ?></b><?= ui_icon('check', 'w-4 h-4') ?></a><?php endforeach; ?></div>
          <span class="label"><?= e(t('المظهر')) ?></span>
          <div class="acx-opt acx-th"><?php foreach (['light' => t('فاتح'), 'dark' => t('داكن')] as $k => $l): ?><a href="<?= e(url('pref', ['theme' => $k])) ?>" data-th="<?= $k ?>"><i class="acx-sw <?= $k ?>"></i><b><?= e($l) ?></b><?= ui_icon('check', 'w-4 h-4') ?></a><?php endforeach; ?></div>
        </section>

        <div class="acx-col">
        <section class="card acx-c uc" id="uc" data-url="<?= e(url('account')) ?>" data-csrf="<?= e(csrf_token()) ?>">
          <header><span><?= ui_icon('plug', 'w-5 h-5') ?></span><div><h3><?= e(t('قنوات التواصل الخاصة بك')) ?></h3><p><?= e(t('اربط إيميلك وواتسابك، فتخرج الرسائل وطلبات التسعير باسمك ومن حساباتك أنت.')) ?></p></div></header>
          <div class="acx-ch<?= $ucm ? ' on' : '' ?>">
            <span class="uc-ic uc-mail"><?= ui_icon('mail', 'w-5 h-5') ?></span>
            <div class="uc-t"><b><?= e(t('البريد الإلكتروني')) ?></b><small<?= $ucm ? ' dir="ltr"' : '' ?>><?= $ucm ? e($ucm['email']) : e(t('غير متصل')) ?></small></div>
            <button type="button" class="btn-<?= $ucm ? 'ghost' : 'primary' ?> !py-1.5 text-sm" data-uc-open="mail"><?= e($ucm ? t('تعديل') : t('ربط')) ?></button>
          </div>
          <div class="acx-ch<?= $ucw !== '' ? ' on' : '' ?>">
            <span class="uc-ic uc-wa"><?= ui_icon('chat', 'w-5 h-5') ?></span>
            <div class="uc-t"><b><?= e(t('واتساب')) ?></b><small<?= $ucw !== '' ? ' dir="ltr"' : '' ?>><?= $ucw !== '' ? '+' . e($ucw) : e($waOn ? t('غير متصل') : t('غير مفعّل على المنصة بعد')) ?></small></div>
            <?php if ($waOn): ?><button type="button" class="btn-<?= $ucw !== '' ? 'ghost' : 'primary' ?> !py-1.5 text-sm" data-uc-open="wa"><?= e($ucw !== '' ? t('إدارة') : t('ربط')) ?></button><?php endif; ?>
          </div>
        </section>

        <details class="card acx-c acx-out"><summary><span><?= ui_icon('lock', 'w-5 h-5') ?></span><div><h3><?= e(t('إخراج بقية الأجهزة')) ?></h3><p><?= e(t('يبقى هذا الجهاز وحده داخل حسابك.')) ?></p></div><?= ui_icon('chevron-down', 'w-4 h-4') ?></summary>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="others_out"><span class="acx-pw"><input type="password" name="current" required autocomplete="current-password" class="input" dir="ltr" placeholder="<?= e(t('كلمة المرور الحالية')) ?>"><button type="button" class="ac-eye" tabindex="-1" aria-label="<?= e(t('إظهار/إخفاء كلمة السر')) ?>" title="<?= e(t('إظهار/إخفاء كلمة السر')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button></span><button class="btn-ghost"><?= e(t('أخرجها الآن')) ?></button></form></details>
        </div>

        <form method="post" class="card acx-c" id="ac-pw">
          <?= csrf_field() ?><input type="hidden" name="action" value="password">
          <header><span><?= ui_icon('lock', 'w-5 h-5') ?></span><div><h3><?= e(t('كلمة المرور')) ?></h3><p><?= e(t('تغييرها يُخرج كل الأجهزة الأخرى من حسابك.')) ?></p></div></header>
          <label class="block"><span class="label"><?= e(t('كلمة المرور الحالية')) ?></span><span class="acx-pw"><input type="password" name="current" required autocomplete="current-password" class="input" dir="ltr"><button type="button" class="ac-eye" tabindex="-1" aria-label="<?= e(t('إظهار/إخفاء كلمة السر')) ?>" title="<?= e(t('إظهار/إخفاء كلمة السر')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button></span></label>
          <div class="acx-two">
            <label class="block"><span class="label"><?= e(t('كلمة المرور الجديدة')) ?></span><span class="acx-pw"><input type="password" name="new" id="ac-new" required minlength="8" autocomplete="new-password" class="input" dir="ltr"><button type="button" class="ac-eye" tabindex="-1" aria-label="<?= e(t('إظهار/إخفاء كلمة السر')) ?>" title="<?= e(t('إظهار/إخفاء كلمة السر')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button></span></label>
            <label class="block"><span class="label"><?= e(t('أعد كتابتها')) ?></span><span class="acx-pw"><input type="password" name="new2" id="ac-new2" required autocomplete="new-password" class="input" dir="ltr"><button type="button" class="ac-eye" tabindex="-1" aria-label="<?= e(t('إظهار/إخفاء كلمة السر')) ?>" title="<?= e(t('إظهار/إخفاء كلمة السر')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button></span></label>
          </div>
          <div class="acx-meter" id="ac-meter"><span></span><span></span><span></span><span></span></div>
          <ul class="acx-rules" id="ac-rules">
            <?php foreach (['len' => t('8 أحرف على الأقل'), 'case' => t('حرف كبير وحرف صغير'), 'num' => t('رقم واحد على الأقل'), 'sym' => t('رمز مثل ! أو #'), 'same' => t('الكلمتان متطابقتان')] as $k => $l): ?><li data-r="<?= $k ?>"><?= ui_icon('check', 'w-3 h-3') ?><?= e($l) ?></li><?php endforeach; ?>
          </ul>
          <footer><button class="btn-primary disabled:opacity-50" id="ac-go" disabled><?= e(t('غيّر كلمة المرور')) ?></button></footer>
        </form>

        <section class="card acx-c acx-wide" id="acx-ws">
          <header><span><?= ui_icon('building', 'w-5 h-5') ?></span><div><h3><?= e(t('شركاتك')) ?></h3><p><?= e(t('دورك في كل شركة، والانتقال إليها بضغطة واحدة.')) ?></p></div><a href="<?= e(url('workspaces')) ?>" class="btn-ghost !py-1.5 text-sm"><?= e(t('إدارة الشركات')) ?></a></header>
          <div class="acx-wsl"><?php foreach ($mine as $w): $on = $cur && (int)$cur['id'] === (int)$w['id']; $ok = ws_access_state($w)['ok'] ?? true; ?>
            <div class="acx-w<?= $on ? ' on' : '' ?>"><i><?= e(mb_strtoupper(mb_substr($w['name'], 0, 1))) ?></i><div><b dir="auto"><?= e($w['name']) ?></b><small><?= e(role_label((string)$w['my_role'])) ?></small></div>
              <?php if ($on): ?><em><?= e(t('المفتوحة الآن')) ?></em><?php elseif (!$ok): ?><a href="<?= e(url('ws_status', ['id' => (int)$w['id']])) ?>"><?= e(t('متابعة الحالة')) ?></a><?php else: ?><form method="post" action="<?= e(url('switch')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$w['id'] ?>"><button><?= e(t('افتح')) ?></button></form><?php endif; ?></div>
          <?php endforeach; ?></div>
        </section>
      </div>

      <aside class="acx-side">
        <?php if ($pct < 100): ?><section class="card acx-c acx-rd">
          <header><span class="acx-ring" style="--p:<?= $pct ?>"><b><?= $pct ?>%</b></span><div><h3><?= e(t('جاهزية حسابك')) ?></h3><p><?= e(t('أكمل الخطوات الباقية لتعمل كل المزايا باسمك.')) ?></p></div></header>
          <ul><?php foreach ($todo as $x): [$ok, $l, $h] = $x; if (!$ok && isset($x[3])) $l = $x[3]; ?><li class="<?= $ok ? 'ok' : '' ?>"><?= ui_icon($ok ? 'check' : 'plus', 'w-3.5 h-3.5') ?><?php if ($ok): ?><span><?= e($l) ?></span><?php else: ?><a href="<?= $h ?>"><?= e($l) ?></a><?php endif; ?></li><?php endforeach; ?></ul>
        </section><?php endif; ?>
        <section class="card acx-c acx-act" id="acx-act">
          <header><span><?= ui_icon('clock', 'w-5 h-5') ?></span><div><h3><?= e(t('آخر نشاطك')) ?></h3><p><?= e(t('إن رأيت نشاطًا لم تقم به، فغيّر كلمة المرور فورًا.')) ?></p></div></header>
          <?php if (!$acts): ?><p class="text-sm text-ink-500"><?= e(t('لا يوجد نشاط مسجَّل.')) ?></p><?php else: ?>
          <div class="acx-seg" role="tablist"><?php foreach (['' => t('الكل'), 'sec' => t('الدخول والأمان'), 'work' => t('العمل')] as $k => $l): ?><button type="button" data-g="<?= $k ?>" class="<?= $k === '' ? 'on' : '' ?>"><?= e($l) ?></button><?php endforeach; ?></div>
          <div class="acx-log" id="acx-log"><?php $day = ''; $today = fmt_date(gmdate('Y-m-d H:i:s') . 'Z', 'Y-m-d'); $yes = fmt_date(gmdate('Y-m-d H:i:s', time() - 86400) . 'Z', 'Y-m-d');
            foreach ($acts as $a): if ($a['day'] !== $day): $day = $a['day']; ?><h4><?= e($day === $today ? t('اليوم') : ($day === $yes ? t('أمس') : date('d/m/Y', strtotime($day)))) ?></h4><?php endif; ?>
            <div class="acx-l" data-g="<?= $a['l']['g'] ?>"><span class="<?= $a['l']['g'] ?>"><?= ui_icon($a['l']['ic'], 'w-4 h-4') ?></span><div><b><?= e($a['l']['t']) ?><?php if ($a['n'] > 1): ?><i>×<?= $a['n'] ?></i><?php endif; ?></b><?php if ($a['ws'] !== '' || $a['d'] !== ''): ?><small><?php if ($a['ws'] !== ''): ?><bdi><?= e($a['ws']) ?></bdi><?php endif; ?><?= $a['ws'] !== '' && $a['d'] !== '' ? ' · ' : '' ?><?php if ($a['d'] !== ''): ?><bdi><?= e($a['d']) ?></bdi><?php endif; ?></small><?php endif; ?></div><time dir="ltr"><?= e($a['at']) ?></time></div><?php endforeach; ?></div>
          <button type="button" class="acx-more" id="acx-more"><?= e(t('عرض المزيد')) ?></button><?php endif; ?>
        </section>
      </aside>
    </div>
        <dialog id="uc-mail-dlg" class="mk-dlg uc-dlg ucm"><form id="uc-mf" data-no-ajax>
          <header class="ucm-h"><span class="ucm-hi"><?= ui_icon('mail', 'w-5 h-5') ?></span>
            <div class="ucm-ht"><h3><?= e(t('ربط بريدك الإلكتروني')) ?></h3><p><?= e($ucm ? t('مربوط الآن: %s', (string)($ucm['email'] ?? '')) : t('لتُرسَل رسائلك وطلبات التسعير من عنوانك وباسمك.')) ?></p></div>
            <button type="button" class="mk-x" data-close aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></header>
          <div class="ucm-b">
            <div class="ucm-f">
              <?php if (uc_ms_ready()): ?><button type="button" class="uc-ms" data-uc-ms><svg viewBox="0 0 23 23" width="18" height="18"><path fill="#f35325" d="M1 1h10v10H1z"/><path fill="#81bc06" d="M12 1h10v10H12z"/><path fill="#05a6f0" d="M1 12h10v10H1z"/><path fill="#ffba08" d="M12 12h10v10H12z"/></svg><?= e(t('سجّل الدخول بحساب Microsoft')) ?></button>
              <div class="uc-or"><span><?= e(t('أو بكلمة مرور (SMTP)')) ?></span></div><?php endif; ?>
              <div class="ucm-lbl"><?= e(t('مزوّد البريد')) ?></div>
              <div class="uc-presets ucm-pv"><?php $ucG = ['gmail' => ['G', '#ea4335'], 'outlook' => ['O', '#0a66c2'], 'zoho' => ['Z', '#e8a400'], 'custom' => ['@', '#64748b']]; foreach (uc_mail_presets() as $k => $p): ?><label><input type="radio" name="preset" value="<?= e($k) ?>"<?= (($ucm['preset'] ?? 'gmail') === $k) ? ' checked' : '' ?> data-host="<?= e($p['host']) ?>" data-port="<?= (int)$p['port'] ?>" data-sec="<?= e($p['secure']) ?>" data-help="<?= e($p['help']) ?>" data-steps="<?= e(json_encode(['s' => $p['steps'] ?? [], 'l' => $p['link'] ?? '', 'll' => $p['link_l'] ?? '', 'n' => $p['note'] ?? ''], JSON_UNESCAPED_UNICODE)) ?>"><span><i style="--c:<?= e($ucG[$k][1] ?? '#64748b') ?>"><?= e($ucG[$k][0] ?? '@') ?></i><?= e($p['label']) ?></span></label><?php endforeach; ?></div>
              <label class="block"><span class="label"><?= e(t('إيميلك')) ?></span><input name="email" type="email" dir="ltr" required class="input" autocomplete="email" value="<?= e($ucm['email'] ?? '') ?>"><small class="ucm-det" id="ucm-det" hidden></small></label>
              <label class="block"><span class="label"><?= e(t('كلمة المرور / كلمة مرور التطبيق')) ?></span><span class="ucm-pw"><input name="pass" type="password" dir="ltr" autocomplete="new-password" class="input" placeholder="<?= e($ucm ? t('محفوظة. اتركها فارغة لإبقائها.') : '') ?>"><button type="button" class="ucm-eye" data-ucm-eye aria-label="<?= e(t('إظهار كلمة المرور')) ?>"><?= ui_icon('eye', 'w-4 h-4') ?></button></span></label>
              <label class="block"><span class="label"><?= e(t('الاسم الظاهر للمستلم')) ?></span><input name="name" class="input" value="<?= e($ucm['name'] ?? $me['name']) ?>"></label>
              <details class="uc-adv" id="uc-adv"><summary><?= e(t('إعدادات متقدمة')) ?></summary><div class="grid grid-cols-2 gap-2 mt-2">
                <label class="block col-span-2"><span class="label">SMTP host</span><input name="host" dir="ltr" class="input" value="<?= e($ucm['host'] ?? '') ?>"></label>
                <label class="block"><span class="label">Port</span><input name="port" type="number" dir="ltr" class="input" value="<?= e((string)($ucm['port'] ?? '')) ?>"></label>
                <label class="block"><span class="label"><?= e(t('التشفير')) ?></span><select name="secure" class="input"><option value="ssl">SSL</option><option value="tls">TLS</option><option value="none">—</option></select></label>
                <label class="block col-span-2"><span class="label"><?= e(t('اسم المستخدم (إن اختلف عن الإيميل)')) ?></span><input name="user" dir="ltr" class="input" value="<?= e($ucm['user'] ?? '') ?>"></label></div></details>
              <div class="ucm-msg" id="ucm-msg" role="alert" hidden></div>
            </div>
            <aside class="ucm-g"><div class="ucm-gt"><?= ui_icon('bulb', 'w-4 h-4') ?><b><?= e(t('خطوات الربط')) ?></b><span id="ucm-gn"></span></div>
              <div class="uc-help" id="uc-help"></div>
              <p class="ucm-safe"><?= ui_icon('lock', 'w-4 h-4') ?><span><?= e(t('تُحفظ كلمة المرور مشفّرة، ونختبر الاتصال برسالة تجربة تصلك أنت فقط.')) ?></span></p></aside>
          </div>
          <footer class="ucm-ft"><?php if ($ucm): ?><button type="button" class="btn-ghost text-red-600" data-uc-del="mail"><?= e(t('إلغاء الربط')) ?></button><?php endif; ?><span class="ucm-sp"></span><button type="button" class="btn-ghost" data-close><?= e(t('إلغاء')) ?></button><button class="btn-primary" id="ucm-go"><?= e(t('اختبار وحفظ')) ?></button></footer>
        </form></dialog>
        <dialog id="uc-wa-dlg" class="mk-dlg uc-dlg"><div class="p-6 text-center">
          <div class="flex items-center justify-between mb-2"><h3 class="font-bold text-lg"><?= e(t('ربط واتساب')) ?></h3><button type="button" class="mk-x" data-close><?= ui_icon('x', 'w-5 h-5') ?></button></div>
          <div id="uc-wa-body"></div>
        </div></dialog>
    <script>
    (function () {
      var $ = function (i) { return document.getElementById(i); }, nm = $('ac-name'), sv = $('ac-save');
      nm.addEventListener('input', function () { var v = nm.value.trim(); $('ac-av').textContent = (v[0] || '?').toUpperCase(); $('ac-nm').textContent = v || '…'; sv.disabled = !v || v === nm.dataset.was; });
      document.querySelectorAll('.ac-eye').forEach(function (b) { b.onclick = function () { var i = b.previousElementSibling, sh = i.type === 'password'; i.type = sh ? 'text' : 'password'; b.classList.toggle('on', sh); }; });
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
      var g = '', lim = 8, more = $('acx-more');
      function draw() {
        var c = 0, tot = 0; [].forEach.call(log.children, function (x) { if (!x.dataset.g) return; var m = !g || x.dataset.g === g; if (m) tot++; x.hidden = !m || ++c > lim; });
        [].forEach.call(log.children, function (h) { if (h.tagName !== 'H4') return; var x = h.nextElementSibling, any = false; while (x && x.tagName !== 'H4') { if (!x.hidden) any = true; x = x.nextElementSibling; } h.hidden = !any; });
        more.hidden = tot <= lim;
      }
      document.querySelectorAll('.acx-seg button').forEach(function (b) { b.onclick = function () { document.querySelectorAll('.acx-seg button').forEach(function (x) { x.classList.toggle('on', x === b); }); g = b.dataset.g; lim = 8; draw(); }; });
      more.onclick = function () { lim += 15; draw(); }; draw();
    })();
    </script>
    <?php
});
