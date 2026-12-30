<?php
/** التقارير: إنشاء تقرير للطباعة، وإعدادات التقرير المجدول بالإيميل */
$wid = (int)ws('id');
$limited = function_exists('acc_allowed') && acc_allowed() !== null; // عضو مقيّد بحسابات
$canManage = can('settings.manage') && !$limited; // التقرير الدوري والتجربة يحملان أرقام الشركة كلها

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (in_array($pa = in_str($_POST, 'action', 20), ['preset_save', 'preset_del'], true)) { // إعدادات محفوظة: لكل من يفتح الصفحة، والقيد داخل الدالتين
        [$ok, $msg] = $pa === 'preset_save' ? rp_preset_save($wid, $_POST) : rp_preset_del($wid, in_str($_POST, 'id', 20));
        header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => $ok, 'msg' => $msg, 'list' => rp_presets($wid)], JSON_UNESCAPED_UNICODE); exit;
    }
    if (!$canManage) {
        flash('error', t('مالكش صلاحية تعدل الإعدادات دي.'));
        redirect(url('reports'));
    }
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'save_schedule') {
        [$emails, $bad] = rp_parse_emails((string)($_POST['recipients'] ?? ''));
        $freq = in_array($_POST['frequency'] ?? '', ['off', 'weekly', 'monthly'], true) ? $_POST['frequency'] : 'off';
        $lang = ($_POST['lang'] ?? '') === 'ar' ? 'ar' : 'en';
        if (count($emails) > 20) { $_SESSION['rp_old'] = (string)$_POST['recipients']; flash('error', t('الحد الأقصى 20 مستلمًا للتقرير. قلّل القائمة.')); redirect(url('reports')); }
        if ($bad) {
            $_SESSION['rp_old'] = (string)$_POST['recipients']; // لا نضيّع القائمة التي كتبها
            flash('error', t('الإيميلات دي مش صحيحة: %s', implode(', ', array_slice($bad, 0, 5))));
            redirect(url('reports'));
        }
        if ($freq !== 'off' && !$emails) {
            flash('error', t('اكتب إيميل واحد على الأقل.'));
            redirect(url('reports'));
        }
        // ملخص الإدارة فيه أرقام العملاء والصفقات: لا يختاره ولا يغيّر مستلميه إلا من يرى العملاء
        $view = ($_POST['view'] ?? '') === 'exec' ? 'exec' : 'full'; $cur = rp_mail_view($wid);
        if (!can('crm.view')) {
            if ($cur !== 'exec' && $view === 'exec') { flash('error', t('ملخص الإدارة يعرض أرقام العملاء، واختياره يحتاج صلاحية عرض العملاء.')); redirect(url('reports')); }
            $norm = function (array $l) { $l = array_map('mb_strtolower', $l); sort($l); return array_values(array_unique($l)); };
            if ($cur === 'exec' && $norm($emails) !== $norm(rp_parse_emails((string)rp_schedule($wid)['recipients'])[0])) { flash('error', t('لم يُحفظ شيء. التقرير الدوري مضبوط على ملخص الإدارة، وتغيير مستلميه يحتاج صلاحية عرض العملاء.')); redirect(url('reports')); }
            $view = $cur;
        }
        $lk = ai_lock('rpsched', $wid, 5); $same = $lk && hash_equals(rp_sched_base($wid), in_str($_POST, 'base', 40)); // الفحص والحفظ تحت قفل واحد
        if ($same) { rp_save_schedule($wid, implode(', ', $emails), $freq, $lang); save_setting('rp_view_' . $wid, $view); }
        if ($lk) ai_unlock('rpsched', $wid);
        if (!$same) { flash('error', t('لم يُحفظ شيء. تغيّرت إعدادات الإرسال بعد أن فتحت هذه الصفحة. حدّث الصفحة لترى آخر نسخة، ثم أعد تعديلك.')); redirect(url('reports')); }
        log_activity('reports.schedule', $freq . ' ' . implode(',', $emails));
        flash('success', $freq === 'off' ? t('حُفظت الإعدادات. الإرسال الدوري متوقف.') : t('حُفظت إعدادات التقرير الدوري.'));
    } elseif ($action === 'send_test') {
        $s = rp_schedule($wid);
        // التجربة لصاحب الطلب وحده: كانت تصل إلى كل المستلمين، ومنهم عملاء
        $emails = array_filter([(string)(current_user()['email'] ?? '')]);
        if (!$emails) { flash('error', t('لا يوجد بريد في حسابك لإرسال التجربة إليه.')); redirect(url('reports')); }
        if ((int)setting('rp_test_' . $wid, 0) > time() - 60) { flash('error', t('أُرسلت تجربة قبل أقل من دقيقة. انتظر قليلًا ثم أعد المحاولة.')); redirect(url('reports')); }
        save_setting('rp_test_' . $wid, (string)time());
        $kind = $s['frequency'] === 'monthly' ? 'last_month' : 'last_week';
        [$ok, $fail] = rp_send_report($wid, $emails, $kind, (string)$s['lang'], can('crm.view') ? null : 'full'); // التجربة لا تكشف أرقام العملاء لمن لا يراها
        rp_mark_sent($wid, gmdate('Y-m-d H:i') . ' test ok=' . $ok . ' fail=' . $fail, false);
        log_activity('reports.test_email', 'ok=' . $ok . ' fail=' . $fail);
        if ($fail === 0) {
            flash('success', t('السيرفر قبل الإيميل لـ %s. لو ما وصلش، راجع الـ Spam أو إعدادات الإيميل في الاستضافة.', implode(', ', $emails)));
        } else {
            flash('error', t('لم تُرسل التجربة: %s', (string)($GLOBALS['rp_last_mail_error'] ?? t('سبب غير معروف'))));
        }
    }
    redirect(url('reports'));
}

$accErr = null;
$accounts = rp_clients($wid) ? rp_accounts($wid, $accErr) : [];
if ($limited) $accounts = acc_filter($accounts);
$oldRc = $_SESSION['rp_old'] ?? null; unset($_SESSION['rp_old']);
$sched = rp_schedule($wid);
$token = function_exists('is_admin') && is_admin() ? rp_cron_token() : ''; // التوكن عام للمنصة كلها: لمدير المنصة بس

$__sec = function () use ($wid, $accounts, $accErr, $sched, $token, $canManage, $limited, $oldRc) {
    $tz = rp_tz($wid);
    $w = rp_period('last_week', $tz);
    $m = rp_period('last_month', $tz);
    $cm = rp_period('this_month', $tz);
    $cw = rp_period('this_week', $tz);
    // الفترات السريعة تُحسب هنا بتوقيت الشركة، لا بساعة جهاز المستخدم
    $td = new DateTime($cm['today']); $D = function (DateTime $d, string $m) { return (clone $d)->modify($m)->format('Y-m-d'); };
    $qm = intdiv((int)$td->format('n') - 1, 3) * 3 + 1; $qs = new DateTime($td->format('Y') . '-' . sprintf('%02d', $qm) . '-01');
    $quick = ['d7' => [t('آخر 7 أيام'), $D($td, '-7 days'), $D($td, '-1 day')], 'd30' => [t('آخر 30 يوم'), $D($td, '-30 days'), $D($td, '-1 day')],
        'q' => [t('الربع اللي فات'), $D($qs, '-3 months'), $D($qs, '-1 day')], 'ytd' => [t('السنة دي'), $td->format('Y') . '-01-01', $cm['today']]];
    $dmy = function ($d) { return date('d/m/Y', strtotime($d)); };
    ?>
    <div class="grid lg:grid-cols-5 gap-5">
      <form method="get" action="index.php" target="_blank" rel="noopener" class="card p-6 space-y-5 lg:col-span-3" id="rp-form">
        <input type="hidden" name="p" value="report_print">
        <div>
          <h2 class="font-bold text-ink-900"><?= e(t('تقرير جاهز للطباعة')) ?></h2>
          <p class="text-sm text-ink-500 mt-1"><?= e(t('اختار الفترة والحساب، والتقرير هيفتح في صفحة جديدة تقدر تطبعها أو تحفظها PDF.')) ?></p>
        </div>
        <fieldset class="space-y-2">
          <legend class="label"><?= e(t('الفترة')) ?></legend>
          <?php foreach ([['this_month', t('هذا الشهر حتى اليوم'), $cm], ['this_week', t('هذا الأسبوع حتى اليوم'), $cw], ['last_week', t('الأسبوع الماضي'), $w], ['last_month', t('الشهر الماضي'), $m]] as $i => [$k, $l, $p]): ?>
            <label class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-ink-200 px-3 py-2.5 cursor-pointer hover:bg-ink-50">
              <input type="radio" name="period" value="<?= e($k) ?>" <?= $i === 0 ? 'checked' : '' ?> class="w-4 h-4 accent-brand-600">
              <span class="text-sm text-ink-800"><?= e($l) ?></span>
              <span class="text-xs text-ink-500 ms-auto text-end"><bdi dir="ltr" data-n="<?= (int)$p['len'] ?>"><?= e($dmy($p['from']) . ' - ' . $dmy($p['to'])) ?></bdi><span class="block text-[11px] text-ink-500"><?= e(t('مقارنة بـ')) ?> <bdi dir="ltr"><?= e($p['cmp'] ? $dmy($p['cmp']['pfrom']) . ' - ' . $dmy($p['cmp']['pto']) : '-') ?></bdi></span></span>
            </label>
          <?php endforeach; ?>
          <p class="text-xs text-ink-500"><?= e(rp_week_text($wid)) ?></p>
          <label class="flex flex-wrap items-center gap-3 rounded-xl border border-ink-200 px-3 py-2.5 cursor-pointer hover:bg-ink-50">
            <input type="radio" name="period" value="custom" class="w-4 h-4 accent-brand-600" id="rp-custom">
            <span class="text-sm text-ink-800"><?= e(t('فترة مخصصة')) ?></span>
            <span class="flex w-full sm:w-auto items-center gap-2 sm:ms-auto">
              <input type="date" name="from" class="input py-1.5 w-auto min-w-0 flex-1" value="<?= e($w['from']) ?>" max="<?= e($cm['today']) ?>" onfocus="document.getElementById('rp-custom').checked=true" aria-label="<?= e(t('من')) ?>">
              <span class="text-ink-500">-</span>
              <input type="date" name="to" class="input py-1.5 w-auto min-w-0 flex-1" value="<?= e($w['to']) ?>" max="<?= e($cm['today']) ?>" onfocus="document.getElementById('rp-custom').checked=true" aria-label="<?= e(t('إلى')) ?>">
            </span>
          </label>
          <div class="flex flex-wrap items-center gap-1.5 pt-1" id="rp-quick">
            <span class="text-xs text-ink-500"><?= e(t('فترات سريعة:')) ?></span>
            <?php foreach ($quick as $k => [$l, $qf, $qt]): ?>
              <button type="button" data-q="<?= $k ?>" data-f="<?= e($qf) ?>" data-t="<?= e($qt) ?>" aria-pressed="false" class="rounded-full border border-ink-200 px-3 py-1 text-xs hover:border-brand-400 hover:bg-brand-50"><?= e($l) ?></button>
            <?php endforeach; ?>
            <span id="rp-days" class="text-xs text-ink-500 ms-auto"></span>
          </div>
        </fieldset>
        <label class="block"><span class="label"><?= e(t('الحساب')) ?></span>
          <select name="a" class="input">
            <?php if (!$limited): ?><option value=""><?= e(t('كل الحسابات')) ?></option><?php endif; ?>
            <?php foreach ($accounts as $a): ?>
              <option value="<?= e((string)($a['_id'] ?? '')) ?>"><?= e(rp_acc_name($a) . ' · ' . platform_label((string)($a['platform'] ?? ''))) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if ($accErr): ?><span class="text-xs text-red-600"><?= e($accErr) ?></span><?php endif; ?>
        </label>
        <?php if (!rp_clients($wid)): ?>
          <?php no_api_box(); ?>
        <?php else: ?>
          <div class="flex flex-wrap items-center gap-2">
            <button class="btn-primary"><?= e(t('إنشاء التقرير')) ?></button>
            <button class="btn-ghost" name="view" value="exec" title="<?= e(t('الأرقام الرئيسية وسبب تغيّرها والأهداف والمبيعات في صفحة A4 واحدة')) ?>"><?= e(t('ملخص الإدارة (صفحة واحدة)')) ?></button>
            <button type="button" id="rp-save" class="btn-ghost" title="<?= e(t('يراه كل من يفتح التقارير في شركتك')) ?>"><?= e(t('احفظ الإعداد ده')) ?></button>
            <span class="text-xs text-ink-500"><?= e(t('بيفتح في تبويب جديد.')) ?> · <?= e(t('الإعدادات المحفوظة يراها أعضاء الشركة.')) ?></span>
          </div>
          <div id="rp-saved" class="flex flex-wrap gap-1.5"></div>
          <button type="button" id="rp-move" class="btn-ghost text-xs" hidden></button>
        <?php endif; ?>
      </form>

      <div class="lg:col-span-2 space-y-5">
        <?php if (rp_clients($wid) && $accounts): $sel = function (string $n, int $on) use ($accounts, $limited) { $o = '<select name="' . $n . '" class="input" aria-label="' . e(t('الحساب')) . '">' . ($limited ? '' : '<option value="">' . e(t('كل الحسابات')) . '</option>'); foreach (array_values($accounts) as $i => $a) $o .= '<option value="' . e((string)($a['_id'] ?? '')) . '"' . ($i === $on ? ' selected' : '') . '>' . e(rp_acc_name($a) . ' · ' . platform_label((string)($a['platform'] ?? ''))) . '</option>'; return $o . '</select>'; }; ?>
        <form method="get" action="index.php" target="_blank" rel="noopener" class="card p-6 space-y-4" id="rp-cmp">
          <input type="hidden" name="p" value="report_print"><input type="hidden" name="view" value="cmp"><input type="hidden" name="period" value="custom">
          <div><h2 class="font-bold text-ink-900"><?= e(t('قارن حسابين أو فترتين')) ?></h2><p class="text-sm text-ink-500 mt-1"><?= e(t('اختر الحساب نفسه بتاريخين مختلفين، أو حسابين في الفترة نفسها.')) ?></p></div>
          <?php foreach ([['', t('الأول'), $m['from'], $m['to'], 0], ['2', t('الثاني'), $m['pfrom'], $m['pto'], 0]] as [$sx, $sl, $sf, $st, $so]): ?>
          <fieldset class="space-y-2"><legend class="label"><?= e($sl) ?></legend><?= $sel('a' . $sx, $so) ?>
            <span class="flex items-center gap-2"><input type="date" required name="from<?= $sx ?>" class="input min-w-0 flex-1" value="<?= e($sf) ?>" max="<?= e($cm['today']) ?>" aria-label="<?= e($sl . ': ' . t('من')) ?>"><span class="text-ink-500">-</span><input type="date" required name="to<?= $sx ?>" class="input min-w-0 flex-1" value="<?= e($st) ?>" max="<?= e($cm['today']) ?>" aria-label="<?= e($sl . ': ' . t('إلى')) ?>"></span></fieldset>
          <?php endforeach; ?>
          <button class="btn-primary"><?= e(t('قارن')) ?></button>
        </form>
        <?php endif; ?>
        <div class="card p-6">
          <h2 class="font-bold text-ink-900"><?= e(t('التقرير بالإيميل')) ?></h2>
          <?php if (!$canManage): ?>
            <p class="text-sm text-ink-500 mt-2"><?= e(t('صاحب الشركة بس اللي يقدر يظبط التقرير المجدول.')) ?></p>
            <?php if ($sched['frequency'] !== 'off'): ?>
              <p class="text-sm text-ink-700 mt-2"><?= e($sched['frequency'] === 'weekly' ? t('بيتبعت كل اتنين.') : t('بيتبعت أول كل شهر.')) ?></p>
            <?php endif; ?>
          <?php else: ?>
            <form method="post" data-fx-reload action="<?= e(url('reports')) ?>" class="space-y-4 mt-4">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="save_schedule"><input type="hidden" name="base" value="<?= e(rp_sched_base($wid)) ?>">
              <label class="block"><span class="label"><?= e(t('المستلمين')) ?></span>
                <input name="recipients" class="input" dir="ltr" value="<?= e((string)($oldRc ?? $sched['recipients'])) ?>" placeholder="name@company.com, boss@company.com">
                <span class="text-xs text-ink-500"><?= e(t('افصل بين الإيميلات بفاصلة.')) ?></span></label>
              <div class="grid grid-cols-2 gap-3">
                <label class="block"><span class="label"><?= e(t('كل قد إيه')) ?></span>
                  <select name="frequency" class="input">
                    <?php foreach (['off' => t('متوقف'), 'weekly' => t('أسبوعي (كل اتنين)'), 'monthly' => t('شهري (يوم 1)')] as $k => $l): ?>
                      <option value="<?= e($k) ?>" <?= $sched['frequency'] === $k ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                  </select></label>
                <label class="block"><span class="label"><?= e(t('لغة التقرير')) ?></span>
                  <select name="lang" class="input">
                    <option value="en" <?= $sched['lang'] === 'en' ? 'selected' : '' ?>>English</option>
                    <option value="ar" <?= $sched['lang'] === 'ar' ? 'selected' : '' ?>>العربية</option>
                  </select></label>
              </div>
              <label class="block"><span class="label"><?= e(t('المحتوى')) ?></span>
                <select name="view" class="input" <?= can('crm.view') ? '' : 'disabled' ?>><option value="full"><?= e(t('التقرير الكامل')) ?></option><option value="exec" <?= rp_mail_view($wid) === 'exec' ? 'selected' : '' ?>><?= e(t('ملخص الإدارة')) ?></option></select>
                <span class="text-xs text-ink-500"><?= e(t('التقرير الأسبوعي يُرسل يوم الاثنين.') . ' ' . rp_week_text($wid)) ?> <?= e(can('crm.view') ? t('ملخص الإدارة يعرض للمستلمين أيضًا الأهداف وعدد العملاء الجدد والصفقات الرابحة.') : t('اختيار المحتوى يحتاج صلاحية عرض العملاء، لأن ملخص الإدارة يعرض أرقامهم.')) ?></span></label>
              <?php
              $nx = rp_next_send($sched, $tz); $dueNow = (bool)rp_due($sched, $tz);
              ?>
              <?php if ($nx): ?><p class="text-xs rounded-xl bg-brand-50 text-brand-800 px-3 py-2"><?= e($dueNow ? t('التقرير مستحق الآن، وسيُرسل مع أول تشغيل تلقائي قادم.') : t('الإرسال القادم: %1$s بعد الساعة %2$s.', "\u{2066}" . $nx->format('d/m/Y') . "\u{2069}", an_hour_label(RP_HOUR))) ?></p><?php endif; ?>
              <div id="rp-rc" class="flex flex-wrap gap-1"></div>
              <button class="btn-primary"><?= e(t('حفظ')) ?></button>
            </form>
            <form method="post" data-fx-reload action="<?= e(url('reports')) ?>" class="mt-3" data-confirm="<?= e(t('إرسال تقرير تجريبي إلى بريدك %s؟', (string)(current_user()['email'] ?? ''))) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="send_test">
              <button class="btn-ghost w-full"><?= e(t('أرسل تجربة إلى بريدي')) ?></button>
            </form>
            <p class="text-xs text-ink-500 mt-3">
              <?= e(t('آخر إرسال: %s', $sched['last_sent'] ? rp_fmt($sched['last_sent'] . ' UTC', $tz, 'd/m/Y h:i A') : t('لسه'))) ?>
              <?php if ($sched['last_result']): ?><br><span class="text-ink-500"><?= e(rp_result_text((string)$sched['last_result'])) ?></span><?php endif; ?>
            </p>
          <?php endif; ?>
        </div>

        <?php if ($canManage): ?>
          <div class="card p-6 space-y-3">
            <?php $cl = (string)setting('cron_last_run', ''); $age = $cl !== '' ? time() - strtotime($cl . ' UTC') : null; ?>
            <div class="flex items-center gap-2"><h2 class="font-bold text-ink-900 me-auto"><?= e(t('تشغيل تلقائي (Cron)')) ?></h2>
              <?php if ($age === null): ?><span class="rounded-full bg-red-50 text-red-700 text-[11px] px-2.5 py-0.5"><?= e(t('ما اشتغلش ولا مرة')) ?></span>
              <?php elseif ($age < 7200): ?><span class="rounded-full bg-lime-50 text-lime-700 text-[11px] px-2.5 py-0.5"><?= e(t('يعمل · آخر تشغيل منذ %s', an_duration((float)max(60, $age)))) ?></span>
              <?php else: ?><span class="rounded-full bg-amber-50 text-amber-700 text-[11px] px-2.5 py-0.5"><?= e(t('متوقف؟ آخر تشغيل منذ %s', an_duration((float)$age))) ?></span><?php endif; ?></div>
            <?php if ($token !== ''): $cmd = 'curl -s "' . base_url() . '/index.php?p=cron&token=' . $token . '"'; ?>
            <p class="text-sm text-ink-600"><?= e(t('عشان التقارير تتبعت والتنبيهات تتحدث لوحدها، ضيف الأمر ده في Cron Jobs في لوحة الاستضافة يشتغل كل ساعة:')) ?></p>
            <div class="flex items-stretch gap-2">
              <code id="rp-cron" class="flex-1 min-w-0 block rounded-xl bg-ink-100 text-ink-800 text-xs p-3 break-all" dir="ltr"><?= e($cmd) ?></code>
              <button type="button" class="btn-ghost shrink-0" id="rp-cron-copy"><?= e(t('نسخ')) ?></button>
            </div>
            <p class="text-xs text-ink-500"><?= e(t('الرابط ده سري. أي حد معاه يقدر يشغل الإرسال، فما تشاركهوش.')) ?></p>
            <?php else: ?>
            <p class="text-sm text-ink-600"><?= e(t('التشغيل التلقائي يضبطه مدير المنصة. إن كانت الحالة أعلاه «متوقف» فتواصل معه لتعمل التقارير والتنبيهات تلقائيًا.')) ?></p>
            <?php endif; ?>
            <div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-3 text-xs">
              <?php $smc = smtp_config(); if ($smc): ?>
                <?= e($smc['scope'] === 'workspace' ? t('الإيميلات بتتبعت من SMTP الخاص بالشركة (%s).', $smc['host']) : t('الإيميلات بتتبعت عن طريق SMTP (%s).', $smc['host'])) ?>
                <?php if ($smc['scope'] !== 'workspace' && can('integrations.manage')): ?><a class="underline" href="<?= e(url('connectors')) ?>"><?= e(t('استخدم إيميل خاص بالشركة')) ?></a><?php endif; ?>
              <?php else: ?>
                <?= e(t('الإيميلات بتتبعت من الاستضافة مباشرة، وممكن توصل الـ Spam أو ما توصلش. الأضمن تظبط SMTP.')) ?>
                <?php if (is_admin()): ?><a class="underline" href="<?= e(url('admin_integrations')) ?>#smtp"><?= e(t('اظبط SMTP')) ?></a><?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
    <script>
    (function () {
      var f = document.getElementById('rp-form'); if (!f) return;
      var from = f.querySelector('[name=from]'), to = f.querySelector('[name=to]'), cus = document.getElementById('rp-custom'), days = document.getElementById('rp-days');
      var say = function (m) { if (window.fxToast) fxToast(m, 'error'); };
      var T = <?= json_encode(['save' => t('حفظ'), 'days' => t('%s يوم'), 'name' => t('اسم للإعداد ده؟'), 'del' => t('امسح'), 'bad' => t('إيميل مش صحيح'), 'need' => t('اختر تاريخ البداية وتاريخ النهاية.'), 'order' => t('تاريخ النهاية يسبق تاريخ البداية.'), 'long' => t('أقصى فترة سنة واحدة.'), 'copied' => t('اتنسخ'), 'gone' => t('الحساب المحفوظ في هذا الإعداد لم يعد متاحًا.'), 'fail' => t('انقطع الاتصال. حدّث الصفحة لتعرف هل تم الحفظ، ثم حاول مجددًا.'), 'by' => t('أضافه %s'), 'move' => t('انقل الإعدادات المحفوظة في هذا المتصفح إلى الشركة (%s)')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      function count() {
        var r = f.querySelector('[name=period]:checked'), n = 0;
        if (r && r.value === 'custom') {
          var a = Date.parse(from.value), b = Date.parse(to.value); n = a && b ? Math.round((b - a) / 864e5) + 1 : 0;
          var msg = !a || !b ? T.need : (n < 1 ? T.order : (n > 366 ? T.long : '')); to.setCustomValidity(msg); days.textContent = msg || (window.en1 || String)(T.days.replace('%s', n)); days.classList.toggle('text-red-600', !!msg);
        } else { to.setCustomValidity(''); var sp = r && r.closest('label').querySelector('[data-n]'); days.classList.remove('text-red-600'); days.textContent = sp ? (window.en1 || String)(T.days.replace('%s', sp.dataset.n)) : ''; }
        f.querySelectorAll('#rp-quick [data-q]').forEach(function (x) { var on = !!r && r.value === 'custom' && x.dataset.f === from.value && x.dataset.t === to.value; x.classList.toggle('bg-brand-600', on); x.classList.toggle('text-white', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
      }
      document.getElementById('rp-quick').addEventListener('click', function (e) {
        var b = e.target.closest('[data-q]'); if (!b) return;
        from.value = b.dataset.f; to.value = b.dataset.t; cus.checked = true; count();
      });
      f.addEventListener('change', count); count();
      // إعدادات محفوظة للشركة. ما حُفظ في المتصفح من قبل ينتقل بضغطة من صاحبه، لا تلقائيًا
      var KEY = 'rp_saved_<?= (int)$wid ?>', box = document.getElementById('rp-saved'), mv = document.getElementById('rp-move'), L = <?= json_encode(rp_presets($wid), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      function old() { try { var o = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(o) ? o : []; } catch (e) { return []; } }
      function keep(o) { try { o.length ? localStorage.setItem(KEY, JSON.stringify(o)) : localStorage.removeItem(KEY); } catch (e) {} }
      function send(d) {
        var b = new FormData(); b.append('_csrf', <?= json_encode(csrf_token()) ?>); Object.keys(d).forEach(function (k) { b.append(k, d[k] == null ? '' : d[k]); });
        return fetch(<?= json_encode(url('reports')) ?>, { method: 'POST', body: b, headers: { 'X-Requested-With': 'fetch', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (r) { if (r.list) { L = r.list; paint(); } if (!r.ok) say(r.msg || T.fail); return r; }).catch(function () { say(T.fail); return { ok: false }; });
      }
      function paint() {
        if (!box) return;
        box.textContent = ''; // عناصر لا نص HTML: الاسم من المستخدم
        L.forEach(function (x, i) {
          var w = document.createElement('span'), a = document.createElement('button'), d = document.createElement('button');
          w.className = 'inline-flex items-center rounded-full bg-ink-50 text-xs'; a.type = d.type = 'button';
          a.className = 'ps-3 pe-2 py-1.5 hover:text-brand-700'; a.dataset.i = i; a.textContent = x.n + (x.by ? ' · ' + x.by : ''); a.title = x.by ? T.by.replace('%s', x.by) : ''; w.append(a);
          if (x.del) { d.className = 'px-2 py-1.5 text-ink-500 hover:text-red-600'; d.dataset.d = i; d.textContent = '×'; d.title = T.del; d.setAttribute('aria-label', T.del + ': ' + x.n); w.append(d); }
          box.appendChild(w);
        });
        var n = old().length; mv.hidden = !n; mv.textContent = T.move.replace('%s', n);
      }
      if (box) box.addEventListener('click', function (e) {
        var b = e.target.closest('button'); if (!b) return;
        if (b.dataset.d != null) { b.disabled = true; send({ action: 'preset_del', id: L[+b.dataset.d].id }).then(function (r) { if (r.ok) (window.fxToast || function () {})(r.msg, 'success'); else b.disabled = false; }); return; }
        var x = L[+b.dataset.i]; if (!x) return;
        f.querySelectorAll('[name=period]').forEach(function (r) { r.checked = r.value === x.p; });
        if (x.p === 'custom') { var qb = x.q && f.querySelector('#rp-quick [data-q="' + String(x.q).replace(/\W/g, '') + '"]'); from.value = qb ? qb.dataset.f : x.f; to.value = qb ? qb.dataset.t : x.t; } // «آخر 7 أيام» المحفوظة تتحرك مع التاريخ
        var sl = f.querySelector('[name=a]'); sl.value = x.a; if (sl.selectedIndex < 0) { sl.selectedIndex = 0; say(T.gone); } count();
      });
      var sv = document.getElementById('rp-save');
      if (sv) sv.onclick = function () {
        window.fxAsk(T.name, { input: '', ok: T.save }).then(function (n) {
          n = String(n || '').trim(); if (!n) return; var qa = f.querySelector('#rp-quick [aria-pressed=true]');
          sv.disabled = true; send({ action: 'preset_save', n: n, q: qa ? qa.dataset.q : '', period: f.querySelector('[name=period]:checked').value, from: from.value, to: to.value, a: f.querySelector('[name=a]').value }).then(function (r) { sv.disabled = false; if (r.ok) (window.fxToast || function () {})(r.msg, 'success'); });
        });
      };
      if (mv) mv.onclick = function () {
        mv.disabled = true; // واحدًا بعد الآخر، ولا يُحذف من المتصفح إلا ما حُفظ فعلًا
        (function next(i) { var o = old(), x = o[i]; if (!x) { mv.disabled = false; return paint(); }
          send({ action: 'preset_save', n: x.n, q: x.q, period: x.p, from: x.f, to: x.t, a: x.a }).then(function (r) { if (!r.ok) return next(i + 1); o.splice(i, 1); keep(o); next(i); }); })(0);
      };
      paint();
      var cc = document.getElementById('rp-cron-copy');
      if (cc) cc.onclick = function () {
        var el = document.getElementById('rp-cron'), ok = function () { cc.textContent = T.copied; };
        var man = function () { var r = document.createRange(); r.selectNodeContents(el); var g = getSelection(); g.removeAllRanges(); g.addRange(r); if (document.execCommand('copy')) ok(); };
        if (navigator.clipboard) navigator.clipboard.writeText(el.textContent).then(ok, man); else man();
      };
      // المستلمين: عرض كل إيميل كـ chip وتعليم الغلط
      var rc = document.querySelector('[name=recipients]'), rb = document.getElementById('rp-rc');
      if (rc && rb) {
        var pr = function () { rb.innerHTML = rc.value.split(/[,;\s]+/).filter(Boolean).map(function (m) { var ok = /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(m); return '<span class="rounded-full px-2.5 py-0.5 text-[11px] ' + (ok ? 'bg-ink-100 text-ink-700' : 'bg-red-50 text-red-700') + '" dir="ltr" title="' + (ok ? '' : T.bad) + '">' + m.replace(/[<>&"]/g, '') + '</span>'; }).join(''); };
        rc.addEventListener('input', pr); pr();
      }
    })();
    </script>
    <?php
};
// جوه صفحة التحليلات الموحدة: المحتوى بس من غير إطار الصفحة
if (!empty($GLOBALS['AN_INLINE'])) { $__sec(); return; }
render(t('التقارير'), 'reports', $__sec);
