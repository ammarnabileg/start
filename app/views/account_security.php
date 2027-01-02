<?php
/** «حسابي»: الأجهزة وسجل الدخول، والتحقق بخطوتين */
$pwF = function (string $id) { return '<label class="block" for="' . $id . '"><span class="label">' . e(t('كلمة المرور الحالية')) . '</span><input id="' . $id . '" type="password" name="current" required autocomplete="current-password" class="input" dir="ltr"></label>'; };
$cdF = function (string $id, string $l) { return '<label class="block" for="' . $id . '"><span class="label">' . e($l) . '</span><input id="' . $id . '" name="code" required maxlength="20" autocomplete="one-time-code" class="input" dir="ltr"></label>'; };
$hid = function (string $a) { return csrf_field() . '<input type="hidden" name="action" value="' . $a . '">'; };
$dvRow = function (array $r, bool $live, bool $hide = false) use ($imp, $hid, $pwF) { ?>
  <li class="<?= $r['me'] ? 'me' : '' ?>"<?= $hide ? ' hidden' : '' ?>><i><?= ui_icon($r['dev'][1] ? 'phone' : 'globe', 'w-4 h-4') ?></i>
    <div><b><bdi><?= e($r['dev'][0]) ?></bdi><?php if ($r['n'] > 1): ?><i class="acx-n">×<?= (int)$r['n'] ?></i><?php endif; ?><?php if ($r['me']): ?><em><?= e(t('هذا الجهاز')) ?></em><?php endif; ?></b>
      <small><?= e($live ? ($r['me'] ? t('نشط الآن') : t('آخر نشاط %s', act_ago($r['last_seen']))) : t('انتهت الجلسة')) ?> · <?= e(t('دخل %s', "\u{2066}" . fmt_date($r['created_at'] . 'Z', 'd/m/Y h:i A') . "\u{2069}")) ?><?php if ($r['ip'] !== ''): ?> · <bdi dir="ltr"><?= e($r['ip']) ?></bdi><?php endif; ?></small></div>
    <?php if ($live && !$r['me'] && !$imp): ?><button type="button" class="btn-ghost !py-1.5 text-sm" data-dv="<?= (int)$r['id'] ?>" data-n="<?= e($r['dev'][0]) ?>"><?= e(t('إخراج')) ?></button><?php endif; ?></li>
<?php }; ?>
        <section class="card acx-c<?= $tfaCan ? '' : ' acx-wide' ?>" id="acx-dev" data-s="sec">
          <header><span><?= ui_icon('user', 'w-5 h-5') ?></span><div><h2><?= e(t('أجهزتك وسجل الدخول')) ?></h2><p><?= e(t('الأجهزة المفتوحة على حسابك الآن. أخرج أي جهاز لا تعرفه، ثم غيّر كلمة المرور.')) ?></p></div></header>
          <?php if ($devs['on']): ?><?php $dg = sess_group($devs['on']); ?><ul class="acx-dv"><?php foreach ($dg as $i => $r) $dvRow($r, true, $i >= 5); ?></ul><?php if (count($dg) > 5): ?><button type="button" class="btn-ghost" data-ux="more"><?= e(t('عرض المزيد (%s)', count($dg) - 5)) ?></button><?php endif; ?><?php else: ?><p class="text-sm text-ink-500"><?= e(t('لا توجد أجهزة مسجّلة بعد.')) ?></p><?php endif; ?>
          <?php if ($devs['past']): ?><details class="acx-more-d"><summary><?= e(t('الدخول السابق خلال 90 يومًا (%s)', count($devs['past']))) ?></summary><ul class="acx-dv"><?php foreach (array_slice(sess_group($devs['past']), 0, 30) as $r) $dvRow($r, false); ?></ul></details><?php endif; ?>
          <p class="text-xs text-ink-500"><?= e(t('يبدأ السجل من تاريخ إضافة هذه الميزة. يبقى الجهاز مسجّلًا حتى تخرج منه أو تنهيه من هنا، وجهاز لم يُستخدم منذ سنة يخرج تلقائيًا.')) ?></p>
        </section>
        <dialog id="dv-dlg" class="mk-dlg" aria-labelledby="dv-h"><form method="post" data-no-ajax class="p-6 space-y-4"><?= $hid('sess_end') ?><input type="hidden" name="id">
          <h2 class="font-bold text-lg" id="dv-h"><?= e(t('إخراج جهاز من حسابك')) ?></h2><p class="text-sm text-ink-600"><bdi id="dv-n"></bdi></p>
          <?= $pwF('dv-p') ?><div class="flex justify-end gap-2"><button type="button" class="btn-ghost" data-x><?= e(t('إلغاء')) ?></button><button class="btn-primary"><?= e(t('إخراج الجهاز')) ?></button></div></form></dialog>

        <?php if ($tfaCan): ?>
        <section class="card acx-c" id="acx-2fa" data-s="sec">
          <header><span><?= ui_icon('lock', 'w-5 h-5') ?></span><div><h2><?= e(t('الدخول بتطبيق المصادقة')) ?></h2><p><?= e(t('اربط حسابك بتطبيق Microsoft Authenticator أو أي تطبيق مماثل، ثم ادخل بكلمة المرور أو برمز التطبيق، أيهما شئت.')) ?></p></div></header>
          <p class="tfa-st<?= $tfaRow ? ' on' : '' ?>"><i></i><?= e($tfaRow ? t('مرتبط منذ %s', fmt_date($tfaRow['created_at'] . 'Z', 'd/m/Y')) : t('لا يوجد تطبيق مرتبط')) ?></p>
          <?php if ($tfaCodes): ?>
            <div class="rounded-xl border border-amber-200 bg-amber-50 text-amber-800 text-sm p-3" role="status"><?= e(t('هذه رموزك الاحتياطية، ولن تظهر مرة أخرى. احفظها خارج هاتفك: كل رمز يُدخلك مرة واحدة إذا فقدت الهاتف.')) ?></div>
            <ul class="tfa-rc" id="tfa-rc"><?php foreach ($tfaCodes as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ul>
            <footer class="gap-2"><button type="button" class="btn-ghost" id="tfa-cp" data-ok="<?= e(t('نُسخت')) ?>"><?= e(t('نسخ الرموز')) ?></button><button type="button" class="btn-ghost" id="tfa-dl"><?= e(t('تنزيلها ملفًا')) ?></button></footer>
          <?php elseif ($tfaSet !== ''): $issuer = trim((string)setting('site_name', '')) ?: 'ungiz.com';
            $uri = 'otpauth://totp/' . rawurlencode($issuer) . ':' . rawurlencode((string)$me['email']) . '?secret=' . $tfaSet . '&issuer=' . rawurlencode($issuer); ?>
            <div class="tfa-set"><div class="tfa-qr" id="tfa-qr" data-u="<?= e($uri) ?>" role="img" aria-label="<?= e(t('رمز QR للتطبيق')) ?>"></div>
              <ol><li><?= e(t('ثبّت Microsoft Authenticator على هاتفك، ثم اختر فيه «إضافة حساب» ثم «حساب آخر».')) ?></li><li><?= e(t('امسح الرمز من التطبيق، أو اكتب المفتاح يدويًا:')) ?> <code class="tfa-key"><?= e(trim(chunk_split($tfaSet, 4, ' '))) ?></code></li><li><?= e(t('اكتب الرمز الذي يظهر في التطبيق.')) ?></li></ol></div>
            <form method="post" data-no-ajax class="space-y-3"><?= $hid('tfa_enable') ?><?= $cdF('tfa-c1', t('الرمز من التطبيق (6 أرقام)')) ?><label class="flex items-start gap-2 text-sm"><input type="checkbox" name="both" value="1" class="mt-1"<?= tfa_forced((int)$me['id']) !== null ? ' checked disabled' : '' ?>><span><?= e(t('اطلب كلمة المرور والرمز معًا عند كل دخول')) ?><small class="block text-ink-500"><?= e(t('حماية أقوى. دون هذا الخيار يكفي واحد منهما، فاحمِ هاتفك بقفل.')) ?></small></span></label><footer class="flex justify-end gap-2"><?php /* أول زر في النموذج هو ما يضغطه مفتاح Enter */ ?><button class="btn-primary" style="order:1"><?= e(t('تفعيل')) ?></button><button class="btn-ghost" name="action" value="tfa_drop" formnovalidate><?= e(t('إلغاء')) ?></button></footer></form>
            <script src="<?= e(base_url() . '/assets/vendor/qrcode-generator-1.4.4.js?v=' . asset_v('assets/vendor/qrcode-generator-1.4.4.js')) ?>"></script>
          <?php elseif ($tfaRow): $left = count((array)json_decode((string)$tfaRow['codes'], true)); ?>
            <p class="text-sm <?= $left < 3 ? 'text-amber-700' : 'text-ink-600' ?>"><?= e(t('الرموز الاحتياطية الباقية: %s من 8.', $left)) ?></p>
            <?php $ap = !empty($tfaRow['app_login']); ?><details class="acx-more-d"><summary><?= e(t('طلب كلمة المرور والرمز معًا عند كل دخول')) ?>: <b><?= e($ap ? t('متوقف') : t('مفعّل')) ?></b></summary><form method="post" data-no-ajax class="space-y-3 pt-2"><?= $hid('tfa_app') ?><input type="hidden" name="to" value="<?= $ap ? 0 : 1 ?>"><p class="text-sm text-ink-600"><?= e($ap ? t('الآن يكفي واحد منهما للدخول. بعد التفعيل لن يكفي أحدهما وحده.') : t('بعد الإيقاف يكفي واحد منهما للدخول: كلمة المرور أو رمز التطبيق. احمِ هاتفك بقفل.')) ?></p><?= $pwF('tfa-p4') ?><?= $cdF('tfa-c4', t('رمز التحقق أو رمز احتياطي')) ?><footer class="flex justify-end"><button class="btn-primary"><?= e($ap ? t('تفعيل') : t('إيقاف')) ?></button></footer></form></details>
            <details class="acx-more-d"><summary><?= e(t('إنشاء رموز احتياطية جديدة')) ?></summary><form method="post" data-no-ajax class="space-y-3 pt-2"><?= $hid('tfa_codes') ?><?= $pwF('tfa-p2') ?><?= $cdF('tfa-c2', t('رمز التحقق أو رمز احتياطي')) ?><footer class="flex justify-end"><button class="btn-primary"><?= e(t('إنشاء رموز جديدة')) ?></button></footer></form></details>
            <details class="acx-more-d"><summary><?= e(t('إلغاء ربط التطبيق')) ?></summary><form method="post" data-no-ajax class="space-y-3 pt-2"><?= $hid('tfa_off') ?><?= $pwF('tfa-p3') ?><?= $cdF('tfa-c3', t('رمز التحقق أو رمز احتياطي')) ?><footer class="flex justify-end"><button class="btn-ghost text-red-600"><?= e(t('إلغاء الربط')) ?></button></footer></form></details>
          <?php else: ?>
            <form method="post" data-no-ajax class="space-y-3"><?= $hid('tfa_start') ?><?= $pwF('tfa-p1') ?><footer class="flex justify-end"><button class="btn-primary"><?= e(t('اربط التطبيق')) ?></button></footer></form>
          <?php endif; ?>
        </section>
        <?php endif; ?>
        <script<?= csp_nz() ?>>
        (function () {
          var $ = function (i) { return document.getElementById(i); }, d = $('dv-dlg');
          document.querySelectorAll('[data-dv]').forEach(function (b) { b.onclick = function () { d.querySelector('[name=id]').value = b.dataset.dv; $('dv-n').textContent = b.dataset.n; $('dv-p').value = ''; d.showModal(); }; });
          d.querySelector('[data-x]').onclick = function () { d.close(); };
          var q = $('tfa-qr'); if (q && window.qrcode) { try { var r = window.qrcode(0, 'M'); r.addData(q.dataset.u); r.make(); q.innerHTML = r.createSvgTag({ cellSize: 4, margin: 2, scalable: true }); } catch (e) { q.hidden = true; } }
          var l = $('tfa-rc'); if (!l) return; var tx = [].map.call(l.children, function (x) { return x.textContent; }).join('\n');
          $('tfa-cp').onclick = function () { var b = this; navigator.clipboard && navigator.clipboard.writeText(tx).then(function () { b.textContent = b.dataset.ok; }); };
          $('tfa-dl').onclick = function () { var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([tx + '\n'], { type: 'text/plain' })); a.download = 'backup-codes.txt'; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000); };
        })();
        </script>
