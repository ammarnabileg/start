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

$st = $pdo->prepare("SELECT a.action, a.details, a.created_at, w.name ws FROM activity_log a LEFT JOIN workspaces w ON w.id = a.workspace_id WHERE a.user_id = ? ORDER BY a.id DESC LIMIT 12");
$st->execute([$me['id']]);
$recent = $st->fetchAll();
$wsCount = count(user_workspaces(true));

render(t('حسابي'), 'account', function () use ($me, $recent, $wsCount) {
    ?>
    <script src="<?= e(base_url() . '/assets/user-channels.js?v=' . asset_v('assets/user-channels.js')) ?>" defer></script>
    <div class="grid lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-6 items-start max-w-5xl">
      <div class="space-y-6">
        <form method="post" class="card p-6 space-y-4">
          <?= csrf_field() ?><input type="hidden" name="action" value="profile">
          <div class="flex items-center gap-4">
            <span class="w-16 h-16 rounded-2xl bg-gradient-to-br from-brand-500 to-cyan-500 text-white text-2xl font-bold flex items-center justify-center" id="ac-av"><?= e(mb_strtoupper(mb_substr((string)$me['name'], 0, 1))) ?></span>
            <div class="min-w-0"><div class="font-bold text-ink-900 text-lg truncate"><?= e($me['name']) ?></div>
              <div class="text-sm text-ink-500 truncate" dir="ltr" style="text-align:start"><?= e($me['email']) ?></div>
              <div class="text-xs text-ink-400 mt-0.5"><?= e((int)$wsCount === 1 ? t('عضو في شركة واحدة') : t('عضو في %s شركة', $wsCount)) ?></div></div>
          </div>
          <label class="block"><span class="label"><?= e(t('الاسم')) ?></span><input name="name" id="ac-name" value="<?= e($me['name']) ?>" required maxlength="120" class="input"></label>
          <div class="flex justify-end"><button class="btn-primary"><?= e(t('حفظ')) ?></button></div>
        </form>

        <div class="card p-6 space-y-3">
          <span class="label"><?= e(t('لغة الواجهة')) ?></span>
          <div class="flex gap-2">
            <?php foreach (['ar' => t('العربية'), 'en' => 'English'] as $k => $l): ?><a href="<?= e(url('pref', ['lang' => $k])) ?>" class="flex-1 text-center rounded-xl border px-3 py-2 text-sm <?= lang() === $k ? 'border-brand-600 bg-brand-50 text-brand-800 font-medium' : 'border-ink-200 hover:bg-ink-50' ?>"><?= $l ?></a><?php endforeach; ?>
          </div>
        </div>

        <?php $ucm = uc_mail_get((int)$me['id']); $ucw = (string)setting('uc_wa_num_' . (int)$me['id'], ''); $waOn = uc_wa_ready(); ?>
        <div class="card p-6 uc" id="uc" data-url="<?= e(url('account')) ?>" data-csrf="<?= e(csrf_token()) ?>">
          <h2 class="font-bold text-ink-900"><?= e(t('قنوات التواصل الخاصة بك')) ?></h2>
          <p class="text-sm text-ink-500 mt-1 mb-4"><?= e(t('اربط إيميلك وواتسابك، فتخرج الرسائل وطلبات التسعير باسمك ومن حساباتك أنت.')) ?></p>
          <div class="uc-row" id="uc-mail">
            <span class="uc-ic uc-mail"><?= ui_icon('mail', 'w-5 h-5') ?></span>
            <div class="uc-t"><b><?= e(t('البريد الإلكتروني')) ?></b><small data-st><?= $ucm ? e(t('متصل') . ' · ' . $ucm['email'] . ((($ucm['type'] ?? '') === 'ms') ? ' · Microsoft' : '')) : e(t('غير متصل')) ?></small></div>
            <span class="uc-badge<?= $ucm ? ' on' : '' ?>"><?= e($ucm ? t('متصل') : t('غير متصل')) ?></span>
            <button type="button" class="btn-<?= $ucm ? 'ghost' : 'primary' ?> !py-1.5 text-sm" data-uc-open="mail"><?= e($ucm ? t('تعديل') : t('ربط')) ?></button>
          </div>
          <div class="uc-row" id="uc-wa">
            <span class="uc-ic uc-wa"><?= ui_icon('chat', 'w-5 h-5') ?></span>
            <div class="uc-t"><b><?= e(t('واتساب')) ?></b><small data-st><?= $ucw ? e(t('متصل') . ' · +' . $ucw) : e($waOn ? t('غير متصل') : t('غير مفعّل على المنصة بعد')) ?></small></div>
            <span class="uc-badge<?= $ucw ? ' on' : '' ?>"><?= e($ucw ? t('متصل') : t('غير متصل')) ?></span>
            <?php if ($waOn): ?><button type="button" class="btn-<?= $ucw ? 'ghost' : 'primary' ?> !py-1.5 text-sm" data-uc-open="wa"><?= e($ucw ? t('إدارة') : t('ربط')) ?></button><?php endif; ?>
          </div>
        </div>
        <dialog id="uc-mail-dlg" class="mk-dlg uc-dlg"><form id="uc-mf" class="p-6 space-y-3" data-no-ajax>
          <div class="flex items-center justify-between"><h3 class="font-bold text-lg"><?= e(t('ربط بريدك الإلكتروني')) ?></h3><button type="button" class="mk-x" data-close><?= ui_icon('x', 'w-5 h-5') ?></button></div>
          <?php if (uc_ms_ready()): ?><button type="button" class="uc-ms" data-uc-ms><svg viewBox="0 0 23 23" width="18" height="18"><path fill="#f35325" d="M1 1h10v10H1z"/><path fill="#81bc06" d="M12 1h10v10H12z"/><path fill="#05a6f0" d="M1 12h10v10H1z"/><path fill="#ffba08" d="M12 12h10v10H12z"/></svg><?= e(t('سجّل الدخول بحساب Microsoft')) ?></button>
          <div class="uc-or"><span><?= e(t('أو بكلمة مرور (SMTP)')) ?></span></div><?php endif; ?>
          <div class="uc-presets"><?php foreach (uc_mail_presets() as $k => $p): ?><label><input type="radio" name="preset" value="<?= e($k) ?>"<?= (($ucm['preset'] ?? 'gmail') === $k) ? ' checked' : '' ?> data-host="<?= e($p['host']) ?>" data-port="<?= (int)$p['port'] ?>" data-sec="<?= e($p['secure']) ?>" data-help="<?= e($p['help']) ?>" data-steps="<?= e(json_encode(['s' => $p['steps'] ?? [], 'l' => $p['link'] ?? '', 'll' => $p['link_l'] ?? '', 'n' => $p['note'] ?? ''], JSON_UNESCAPED_UNICODE)) ?>"><span><?= e($p['label']) ?></span></label><?php endforeach; ?></div>
          <div class="uc-help" id="uc-help"></div>
          <label class="block"><span class="label"><?= e(t('إيميلك')) ?></span><input name="email" type="email" dir="ltr" required class="input" value="<?= e($ucm['email'] ?? '') ?>"></label>
          <label class="block"><span class="label"><?= e(t('كلمة المرور / كلمة مرور التطبيق')) ?></span><input name="pass" type="password" dir="ltr" autocomplete="new-password" class="input" placeholder="<?= e($ucm ? t('محفوظة. اتركها فارغة لإبقائها.') : '') ?>"></label>
          <label class="block"><span class="label"><?= e(t('الاسم الظاهر للمستلم')) ?></span><input name="name" class="input" value="<?= e($ucm['name'] ?? $me['name']) ?>"></label>
          <details class="uc-adv" id="uc-adv"><summary><?= e(t('إعدادات متقدمة')) ?></summary><div class="grid grid-cols-2 gap-2 mt-2">
            <label class="block col-span-2"><span class="label">SMTP host</span><input name="host" dir="ltr" class="input" value="<?= e($ucm['host'] ?? '') ?>"></label>
            <label class="block"><span class="label">Port</span><input name="port" type="number" dir="ltr" class="input" value="<?= e((string)($ucm['port'] ?? '')) ?>"></label>
            <label class="block"><span class="label"><?= e(t('التشفير')) ?></span><select name="secure" class="input"><option value="ssl">SSL</option><option value="tls">TLS</option><option value="none">—</option></select></label>
            <label class="block col-span-2"><span class="label"><?= e(t('اسم المستخدم (إن اختلف عن الإيميل)')) ?></span><input name="user" dir="ltr" class="input" value="<?= e($ucm['user'] ?? '') ?>"></label></div></details>
          <div class="flex items-center gap-2 pt-1"><button class="btn-primary flex-1"><?= e(t('اختبار وحفظ')) ?></button><?php if ($ucm): ?><button type="button" class="btn-ghost text-red-600" data-uc-del="mail"><?= e(t('إلغاء الربط')) ?></button><?php endif; ?></div>
        </form></dialog>
        <dialog id="uc-wa-dlg" class="mk-dlg uc-dlg"><div class="p-6 text-center">
          <div class="flex items-center justify-between mb-2"><h3 class="font-bold text-lg"><?= e(t('ربط واتساب')) ?></h3><button type="button" class="mk-x" data-close><?= ui_icon('x', 'w-5 h-5') ?></button></div>
          <div id="uc-wa-body"></div>
        </div></dialog>
        <form method="post" class="card p-6 space-y-4" id="ac-pw">
          <?= csrf_field() ?><input type="hidden" name="action" value="password">
          <h2 class="font-bold text-ink-900"><?= e(t('تغيير كلمة السر')) ?></h2>
          <label class="block"><span class="label"><?= e(t('كلمة السر الحالية')) ?></span>
            <span class="relative block"><input type="password" name="current" required autocomplete="current-password" class="input pe-12" dir="ltr"><button type="button" class="ac-eye absolute inset-y-0 end-0 px-3 text-ink-400 hover:text-ink-700" tabindex="-1" aria-label="<?= e(t('إظهار/إخفاء كلمة السر')) ?>" title="<?= e(t('إظهار/إخفاء كلمة السر')) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z"/></svg></button></span></label>
          <label class="block"><span class="label"><?= e(t('كلمة السر الجديدة')) ?></span>
            <span class="relative block"><input type="password" name="new" id="ac-new" required minlength="8" autocomplete="new-password" class="input pe-12" dir="ltr"><button type="button" class="ac-eye absolute inset-y-0 end-0 px-3 text-ink-400 hover:text-ink-700" tabindex="-1" aria-label="<?= e(t('إظهار/إخفاء كلمة السر')) ?>" title="<?= e(t('إظهار/إخفاء كلمة السر')) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12zM12 15a3 3 0 100-6 3 3 0 000 6z"/></svg></button></span></label>
          <div><div class="grid grid-cols-4 gap-1" id="ac-meter"><span></span><span></span><span></span><span></span></div><p id="ac-tip" class="text-[11px] text-ink-500 mt-1"></p></div>
          <label class="block"><span class="label"><?= e(t('اكتبها تاني')) ?></span>
            <input type="password" name="new2" id="ac-new2" required autocomplete="new-password" class="input" dir="ltr"><span id="ac-match" class="text-[11px]"></span></label>
          <div class="flex justify-end"><button class="btn-primary disabled:opacity-50" id="ac-go" disabled><?= e(t('غيّر كلمة السر')) ?></button></div>
        </form>
      </div>

      <div class="card p-6">
        <h2 class="font-bold text-ink-900 mb-1"><?= e(t('آخر نشاط ليك')) ?></h2>
        <p class="text-xs text-ink-500 mb-4"><?= e(t('لو شايف حاجة انت ماعملتهاش، غيّر كلمة السر فورًا.')) ?></p>
        <?php if (!$recent): ?><p class="text-sm text-ink-500"><?= e(t('مفيش نشاط مسجل.')) ?></p><?php endif; ?>
        <ol class="relative border-s border-ink-200 ms-2 space-y-4">
          <?php foreach ($recent as $r): ?>
            <li class="ms-4">
              <span class="absolute -start-1.5 mt-1.5 w-3 h-3 rounded-full bg-brand-500 ring-4 ring-white"></span>
              <div class="text-sm text-ink-800 font-mono" dir="ltr" style="text-align:start"><?= e($r['action']) ?></div>
              <div class="text-xs text-ink-500"><?= e(fmt_date($r['created_at'] . 'Z', 'd/m h:i A')) ?><?php if (!empty($r['ws'])): ?> · <?= e($r['ws']) ?><?php endif; ?><?php if (!empty($r['details'])): ?> · <span dir="auto"><?= e(mb_substr($r['details'], 0, 60)) ?></span><?php endif; ?></div>
            </li>
          <?php endforeach; ?>
        </ol>
      </div>
    </div>
    <script>
    (function () {
      var T = <?= json_encode(['weak' => t('ضعيفة - زوّد الطول وحط أرقام ورموز'), 'ok' => t('مقبولة'), 'good' => t('كويسة'), 'great' => t('قوية جدًا'), 'match' => t('✓ زي بعض'), 'nomatch' => t('مش زي بعض')], JSON_UNESCAPED_UNICODE) ?>;
      var nm = document.getElementById('ac-name'); nm.addEventListener('input', function () { document.getElementById('ac-av').textContent = (nm.value.trim()[0] || '?').toUpperCase(); });
      document.querySelectorAll('.ac-eye').forEach(function (b) { b.onclick = function () { var i = b.previousElementSibling; i.type = i.type === 'password' ? 'text' : 'password'; }; });
      var n = document.getElementById('ac-new'), n2 = document.getElementById('ac-new2'), bars = document.querySelectorAll('#ac-meter span'), tip = document.getElementById('ac-tip'), mt = document.getElementById('ac-match'), go = document.getElementById('ac-go');
      function score(p) { var s = 0; if (p.length >= 8) s++; if (p.length >= 12) s++; if (/[a-z]/.test(p) && /[A-Z]/.test(p)) s++; if (/\d/.test(p)) s++; if (/[^A-Za-z0-9]/.test(p)) s++; if (/^(.)\1+$/.test(p) || /^(1234|password|qwerty)/i.test(p)) s = 0; return Math.min(4, s); }
      function paint() {
        var p = n.value, s = p ? Math.max(1, score(p)) : 0, col = ['#DDE5E0', '#dc2626', '#d97706', '#147A4D', '#147A4D'][s];
        bars.forEach(function (b, i) { b.className = 'h-1.5 rounded-full'; b.style.background = i < s ? col : '#EEF3F0'; });
        tip.textContent = p ? [T.weak, T.weak, T.ok, T.good, T.great][s] : '';
        var m = n2.value && n2.value === p; mt.textContent = n2.value ? (m ? T.match : T.nomatch) : ''; mt.className = 'text-[11px] ' + (m ? 'text-lime-700' : 'text-red-600');
        go.disabled = !(p.length >= 8 && m);
      }
      n.addEventListener('input', paint); n2.addEventListener('input', paint); paint();
    })();
    </script>
    <?php
});
