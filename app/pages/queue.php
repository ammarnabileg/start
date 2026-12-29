<?php
/** طوابير النشر: مواعيد أسبوعية ثابتة يُوزَّع عليها ما يُضاف «للطابور». لكل طابور منطقته الزمنية المحفوظة لدى خدمة النشر */
$err = null;
$z = zernio_or_null($err);
$apiError = null;
$queues = [];
$previews = [];
$profileId = null;

/** يحوّل الفورم (slot_day[] / slot_time[]) لقائمة مواعيد مرتبة بلا تكرار */
function queue_slots_from_post(): array
{
    $days = (array)($_POST['slot_day'] ?? []);
    $times = (array)($_POST['slot_time'] ?? []);
    $out = [];
    foreach ($days as $i => $d) {
        $tm = is_string($times[$i] ?? null) ? (string)$times[$i] : '';
        if (!is_string($d) || !preg_match('/^[0-6]$/', $d) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $tm)) continue;
        $out[$d . $tm] = ['dayOfWeek' => (int)$d, 'time' => $tm];
    }
    ksort($out, SORT_STRING);
    return array_values($out);
}
/** منطقة الطابور الزمنية كما حفظتها خدمة النشر، وإلا منطقة الشركة */
$qTz = function (array $q): string { $x = (string)($q['timezone'] ?? ''); return $x !== '' && in_array($x, timezone_identifiers_list(), true) ? $x : site_timezone(); };

if ($z) {
    try {
        $profileId = current_profile_id($z);
    } catch (Throwable $ex) {
        $apiError = ps_err($ex);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $S = function (string $k): string { return is_string($_POST[$k] ?? null) ? trim((string)$_POST[$k]) : ''; };
    $action = $S('action'); $qid = $S('queueId'); $to = url('queue');
    try {
        if (!$z || !$profileId) throw new ZernioException($apiError ?: t('خدمة النشر غير مربوطة.'));
        if (!can('posts.manage')) throw new ZernioException(t('ليست لديك صلاحية لهذه العملية. اطلبها من مالك الشركة.'));
        if (!in_array($action, ['save', 'delete'], true)) throw new ZernioException(t('عملية غير معروفة. حدّث الصفحة وحاول مرة أخرى.'));
        Zernio::$noCache = true;
        if (!ps_lock('queue')) throw new ZernioException(t('طوابير الشركة قيد التعديل الآن. انتظر لحظات ثم حاول مرة أخرى.'));
        $all = pub_queues($z, $profileId); $cur = null;
        foreach ($all as $q) if ((string)$q['_id'] === $qid) $cur = $q;
        if ($qid !== '' && !$cur) throw new ZernioException(t('هذا الطابور غير موجود في شركتك، أو حُذف.'));
        if ($action === 'save') {
            $name = mb_substr(preg_replace('/\s+/u', ' ', $S('name')), 0, 80);
            $slots = queue_slots_from_post();
            $_SESSION['q_old'] = ['id' => $qid, 'name' => $name, 'slots' => $slots, 'active' => !empty($_POST['active']), 'usetz' => !empty($_POST['usetz']), 'reshuffle' => !empty($_POST['reshuffle']), 'setDefault' => !empty($_POST['setDefault'])]; $to = url('queue', $qid !== '' ? ['edit' => $qid] : ['new' => 1]);
            if ($name === '') throw new ZernioException(t('اكتب اسمًا للطابور.'));
            if (!$slots) throw new ZernioException(t('أضف موعدًا واحدًا على الأقل.'));
            if (count($slots) > 168) throw new ZernioException(t('الحد الأقصى 168 موعدًا في الأسبوع للطابور الواحد.'));
            foreach ($all as $q) if ((string)$q['_id'] !== $qid && mb_strtolower(trim((string)($q['name'] ?? ''))) === mb_strtolower($name)) throw new ZernioException(t('يوجد طابور آخر بهذا الاسم. اختر اسمًا مختلفًا.'));
            // تبقى البصمة القديمة حتى يختار: حفظ ثانٍ لا يمحو تعديل الزميل. و«احفظ نسختي» يخص النسخة التي رآها، لا ما يأتي بعدها
            if ($cur && $S('ver') !== pub_queue_ver($cur) && $S('force') !== pub_queue_ver($cur)) { $_SESSION['q_old'] += ['ver' => $S('ver') ?: '-', 'clash' => 1]; throw new ZernioException(t('عدّل شخص آخر هذا الطابور بعد أن فتحته، فلم نحفظ شيئًا. اختر أدناه أي النسختين تبقى.')); }
            // منطقة الطابور لا تتغير خِلسة: كل مواعيده كانت ستنتقل ساعات
            $body = ['profileId' => $profileId, 'name' => $name, 'timezone' => $cur && empty($_POST['usetz']) ? $qTz($cur) : site_timezone(), 'slots' => $slots, 'active' => !empty($_POST['active'])];
            if ($cur) {
                $body['queueId'] = $qid;
                if (!empty($_POST['setDefault'])) { if (empty($body['active'])) throw new ZernioException(t('الطابور الأساسي يجب أن يكون مفعّلًا.')); $body['setAsDefault'] = true; }
                $rs = null; if (!empty($_POST['reshuffle'])) $rs = pub_queue_redistribute($z, $body); else pub_queue_update($z, $body + ['reshuffleExisting' => false]);
                log_activity('queue.update', $name . ' · ' . count($slots));
            } else {
                pub_queue_create($z, $body);
                log_activity('queue.create', $name . ' · ' . count($slots));
            }
            unset($_SESSION['q_old']); $to = url('queue');
            flash('success', t('حُفظ الطابور «%s».', $name) . (!empty($rs) ? ' ' . ($rs['moved'] ? t('منشورات تغيّر موعدها: %s.', $rs['moved']) : t('لم يتغير موعد أي منشور.')) : ''));
            if (!empty($rs) && $rs['failed'] + $rs['left']) flash('error', t('منشورات بقيت على موعدها القديم: %s.', $rs['failed'] + $rs['left']) . ' ' . ($rs['why'] !== '' ? $rs['why'] : t('لم تكفها المواعيد القريبة. أضف مواعيد أكثر أو احفظ مرة أخرى.')));
        } else {
            if (!$cur) throw new ZernioException(t('لم يُحدَّد طابور.'));
            if ($S('ver') !== pub_queue_ver($cur)) throw new ZernioException(t('عدّل شخص آخر هذا الطابور بعد أن فتحت الصفحة، فلم نحذفه. راجع نسخته الحالية ثم احذفه إن أردت.'));
            if (!empty($cur['isDefault']) && count($all) > 1) throw new ZernioException(t('هذا هو الطابور الأساسي. اجعل طابورًا آخر أساسيًا أولًا ثم احذفه.'));
            pub_queue_delete($z, $profileId, $qid);
            log_activity('queue.delete', (string)($cur['name'] ?? $qid));
            flash('success', t('حُذف الطابور «%s».', (string)($cur['name'] ?? '')));
        }
    } catch (Throwable $ex) {
        flash('error', $ex instanceof ZernioException && !ps_sure_fail($ex) && (int)$ex->status >= 500 ? t('لم يصل رد مؤكد من خدمة النشر. راجع الطوابير أدناه قبل أن تعيد المحاولة.') : ps_err($ex));
    }
    redirect($to);
}

if (($_GET['ajax'] ?? '') === 'wait') { // بعد ظهور الصفحة: كم منشورًا ينتظر في كل طابور
    session_write_close(); $r = ['ok' => false]; $dn = [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')];
    if ($z && $profileId) try { Zernio::$noCache = true; $qs = pub_queues($z, $profileId); $w = pub_queue_waiting($z, $profileId, $qs); $r = ['ok' => true, 'q' => []];
        foreach ($qs as $q) { $x = $w[(string)$q['_id']]; $nm = (string)($q['name'] ?? '') !== '' ? (string)$q['name'] : t('بلا اسم');
            $r['q'][(string)$q['_id']] = ['n' => $x['n'], 't' => $x['n'] ? t('منشورات تنتظر: %s. آخرها %s.', $x['n'], ($dn[(int)fmt_date($x['last'], 'w')] ?? '') . ' ' . fmt_date($x['last'], 'd/m')) : t('لا منشورات تنتظر في هذا الطابور.'),
                'del' => $x['n'] ? t('سيُحذف الطابور «%s» نهائيًا، وفيه الآن منشورات تنتظر: %s. راجعها بعد الحذف من صفحة المنشورات. هل تتابع؟', $nm, $x['n']) : t('سيُحذف الطابور «%s» نهائيًا، ولا منشورات تنتظر فيه. هل تتابع؟', $nm)]; }
    } catch (Throwable $ex) { error_log('queue wait: ' . $ex->getMessage()); }
    header('Content-Type: application/json; charset=utf-8'); exit(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

$fxd = getenv('UI_FIXTURES'); $fx = $fxd && is_file($fxd . '/queue.json') ? json_decode((string)file_get_contents($fxd . '/queue.json'), true) : null;
$pvErr = [];
if ($fx) {
    $queues = $fx['queues']; $previews = $fx['previews']; $apiError = null;
} elseif ($z && $profileId && !$apiError) {
    try {
        $queues = pub_queues($z, $profileId);
    } catch (Throwable $ex) {
        $apiError = ps_err($ex);
    }
    if (!isset($_GET['new']) && !isset($_GET['edit'])) foreach ($queues as $q) { // تعذّر معاينة طابور لا يخفي الصفحة كلها
        if (isset($q['active']) && !$q['active']) continue;
        try { $previews[(string)$q['_id']] = pub_queue_preview($z, $profileId, (string)$q['_id'], 5); } catch (Throwable $ex) { $pvErr[(string)$q['_id']] = 1; }
    }
}
$old = $_SESSION['q_old'] ?? null; unset($_SESSION['q_old']);

render(t('طوابير النشر'), 'queue', function () use ($z, $fx, $apiError, $queues, $previews, $pvErr, $qTz, $old) {
    if (!$z && !$fx) { no_api_box(); return; }
    if ($apiError) { ?>
      <div class="ds-state ds-state--error"><div class="ds-state-ico"><?= ui_icon('alert', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e(t('تعذّر جلب الطوابير')) ?></div><div class="ds-state-text"><?= e($apiError) ?></div><div class="ds-state-actions"><a class="btn-primary" href="<?= e(url('queue')) ?>"><?= e(t('أعد المحاولة')) ?></a></div></div>
    <?php return; }
    $days = [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')];
    $editId = is_string($_GET['edit'] ?? null) ? (string)$_GET['edit'] : '';
    $editing = null;
    foreach ($queues as $q) if ((string)$q['_id'] === $editId) $editing = $q;
    $isNew = !$editing && isset($_GET['new']);
    if ($old && $old['id'] !== (string)($editing['_id'] ?? '')) $old = null;
    $site = site_timezone(); $ftz = $editing ? $qTz($editing) : $site;
    $slotN = 0; $on = 0; foreach ($queues as $q) if (!isset($q['active']) || $q['active']) { $on++; $slotN += count((array)($q['slots'] ?? [])); }
    ?>
    <div class="ui-head">
      <div class="min-w-0"><h1><?= e($editing ? t('تعديل الطابور') : ($isNew ? t('طابور جديد') : t('طوابير النشر'))) ?></h1>
        <p><?= e(t('الطابور مواعيد ثابتة كل أسبوع. حين تختار «أضف إلى الطابور» يُوضع المنشور تلقائيًا في أقرب موعد فارغ.')) ?></p></div>
      <?php if (!$editing && !$isNew && !$queues): elseif (!$editing && !$isNew): ?><a href="<?= e(url('queue', ['new' => 1])) ?>" class="btn-primary"><?= ui_icon('plus', 'w-4 h-4') ?> <?= e(t('طابور جديد')) ?></a>
      <?php else: ?><a href="<?= e(url('queue')) ?>" class="btn-ghost"><?= e(t('كل الطوابير')) ?></a><?php endif; ?>
    </div>
    <?php if ($editId !== '' && !$editing): ?><div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-3" role="status"><?= e(t('هذا الطابور غير موجود في شركتك، أو حُذف.')) ?></div><?php endif; ?>

    <?php
      $suggested = (!$editing && module_enabled('analytics') && can('analytics.view') && function_exists('best_slots_local') && $z && !$fx) ? best_slots_local($z, 5) : [];
      if ($suggested && !$isNew): ?>
      <div class="card p-4 mb-4 flex flex-wrap items-center gap-3">
        <div class="flex-1 min-w-[14rem]"><b class="text-ink-900 text-sm"><?= e(t('مواعيد مقترحة من أعلى أوقات التفاعل')) ?></b>
        <div class="flex flex-wrap gap-2 mt-2">
          <?php foreach ($suggested as $s): ?><span class="rounded-full bg-ink-50 px-2.5 py-1 text-xs text-ink-700"><?= e($days[(int)$s['dow']] ?? '') ?> · <bdi><?= e((new DateTime(sprintf('2026-01-01 %02d:00', $s['hour'])))->format('h:i A')) ?></bdi></span><?php endforeach; ?>
        </div></div>
        <a href="<?= e(url('queue', ['new' => 1, 'suggest' => 1])) ?>" class="btn-ghost text-sm"><?= e(t('أنشئ طابورًا بهذه المواعيد')) ?></a>
      </div>
    <?php endif; ?>

    <?php if ($editing || $isNew):
        $slots = $old ? $old['slots'] : (array)($editing['slots'] ?? []);
        if ($isNew && !$old) $slots = !empty($_GET['suggest']) && $suggested ? array_map(function ($s) { return ['dayOfWeek' => $s['dow'], 'time' => sprintf('%02d:00', $s['hour'])]; }, $suggested) : [];
        $init = []; foreach ($slots as $s) if (preg_match('/^(\d{1,2}):(\d{2})/', (string)($s['time'] ?? ''), $m)) $init[] = [(int)($s['dayOfWeek'] ?? 0), sprintf('%02d:%s', $m[1], $m[2])];
        $work = array_values(array_filter(range(0, 6), function ($d) { return !in_array(['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'][$d], (array)cx('weekend'), true); }));
        ?>
      <form method="post" class="card p-5 space-y-4 mb-6" id="queueForm" data-no-ajax>
        <?= csrf_field() ?><input type="hidden" name="action" value="save">
        <input type="hidden" name="queueId" value="<?= e($editing['_id'] ?? '') ?>">
        <?php if ($editing): ?><input type="hidden" name="ver" value="<?= e($old['ver'] ?? pub_queue_ver($editing)) ?>"><input type="hidden" name="force" value=""><?php endif; ?>
        <?php if ($editing && !empty($old['clash'])): $byD = []; foreach ((array)($editing['slots'] ?? []) as $s) if (preg_match('/^(\d{1,2}):(\d{2})/', (string)($s['time'] ?? ''), $m)) $byD[(int)($s['dayOfWeek'] ?? 0)][sprintf('%02d%s', $m[1], $m[2])] = pub_time((new DateTime('2026-01-01'))->setTime((int)$m[1], (int)$m[2])); ksort($byD); ?>
        <section class="rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-4 mb-4" id="q-clash" aria-labelledby="q-clash-h">
          <h2 id="q-clash-h" class="font-bold"><?= e(t('النسخة المحفوظة الآن من زميلك')) ?></h2>
          <p class="mt-1"><bdi><?= e((string)($editing['name'] ?? '')) ?></bdi> · <?= e(!isset($editing['active']) || $editing['active'] ? t('مفعّل') : t('متوقف')) ?> · <bdi dir="ltr"><?= e($ftz) ?></bdi></p>
          <ul class="mt-1 space-y-0.5"><?php foreach ($byD as $d => $ts): ksort($ts); ?><li><b><?= e($days[$d] ?? '') ?>:</b> <?= e(implode('، ', $ts)) ?></li><?php endforeach; ?></ul>
          <p class="mt-2"><?= e(t('نسختك هي الظاهرة في النموذج أدناه، ولم تُحفظ بعد.')) ?></p>
          <div class="flex flex-wrap gap-2 mt-3"><a class="btn-ghost" href="<?= e(url('queue', ['edit' => (string)$editing['_id']])) ?>"><?= e(t('خذ نسخة زميلك')) ?></a>
            <button type="button" class="btn-primary" onclick="this.form.elements.force.value='<?= e(pub_queue_ver($editing)) ?>';this.form.requestSubmit()"><?= e(t('احفظ نسختي بدلها')) ?></button></div>
        </section><?php endif; ?>
        <label class="block"><span class="label"><?= e(t('اسم الطابور')) ?></span>
          <input name="name" class="input" maxlength="80" value="<?= e($old['name'] ?? $editing['name'] ?? '') ?>" placeholder="<?= e(t('مثلًا: منشورات الصباح')) ?>" required></label>
        <div role="group" aria-labelledby="qs-h">
          <div class="flex flex-wrap items-center gap-2"><span class="label !mb-0 me-auto" id="qs-h"><?= e(t('المواعيد')) ?> (<bdi dir="ltr"><?= e($ftz) ?></bdi>)</span>
            <span id="qs-n" class="text-xs rounded-full bg-brand-50 text-brand-700 px-2.5 py-0.5" aria-live="polite"></span></div>
          <?php if ($ftz !== $site): ?><div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-3"><?= e(t('هذا الطابور محفوظ بتوقيت %s، وتوقيت شركتك %s.', $ftz, $site)) ?>
            <label class="flex items-center gap-2 mt-2"><input type="checkbox" name="usetz" value="1" <?= ($old['usetz'] ?? (bool)$editing) ? 'checked' : '' ?>> <?= e(t('استخدم توقيت الشركة عند الحفظ. تبقى الساعات المكتوبة كما هي وتُفهم بتوقيت الشركة.')) ?></label></div><?php endif; ?>
          <div class="flex flex-wrap items-center gap-1.5 mt-2">
            <span class="text-xs text-ink-500"><?= e(t('نماذج جاهزة:')) ?></span>
            <?php foreach (['3w' => t('3 مرات في الأسبوع'), 'daily' => t('كل يوم 7 مساءً'), 'work2' => t('أيام العمل مرتين'), 'clear' => t('امسح الكل')] as $k => $l): ?><button type="button" data-p="<?= $k ?>" class="chip text-xs <?= $k === 'clear' ? '!text-red-600' : '' ?>"><?= e($l) ?></button><?php endforeach; ?>
            <button type="button" id="qs-undo" class="link text-xs hidden"><?= e(t('تراجع')) ?></button>
          </div>
          <p class="text-xs text-ink-500 mt-2"><?= e(t('اضغط أي خانة لإضافة موعد أو إزالته، أو اسحب على عدة خانات معًا.')) ?></p>
          <div class="overflow-x-auto mt-2" dir="ltr">
            <div id="qs-grid" class="select-none" style="min-width:52rem" dir="ltr"></div>
          </div>
          <div id="qs-list" class="flex flex-wrap gap-1.5 mt-3"></div>
          <div class="flex flex-wrap items-center gap-2 mt-3">
            <label for="qs-day" class="text-xs text-ink-500"><?= e(t('موعد بالدقيقة:')) ?></label>
            <select id="qs-day" class="input !mt-0 !py-1.5 !w-auto text-sm"><?php foreach ($days as $i => $dn): ?><option value="<?= $i ?>"><?= e($dn) ?></option><?php endforeach; ?></select>
            <input type="time" id="qs-time" value="10:30" class="input !mt-0 !py-1.5 !w-32 text-sm" dir="ltr" aria-label="<?= e(t('الوقت')) ?>">
            <button type="button" class="btn-ghost !py-1.5 text-xs" id="addSlot"><?= e(t('أضف')) ?></button>
          </div>
          <p id="qs-err" class="text-sm text-red-600 mt-2 hidden" role="alert"></p>
          <div id="qs-inputs"></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="active" value="1" <?= ($old['active'] ?? $editing['active'] ?? true) ? 'checked' : '' ?>> <span><?= e(t('الطابور مفعّل')) ?> <span class="text-xs text-ink-500"><?= e(t('المتوقف لا يستقبل منشورات جديدة.')) ?></span></span></label>
        <?php if (!empty($editing['isDefault'])): ?><p id="qs-defoff" class="text-xs text-amber-800 !mt-1" role="status" hidden><?= e(t('هذا هو الطابور الأساسي. إن أوقفته فلن تُضاف المنشورات إلى الطابور إلا باختيار طابور آخر.')) ?></p><?php endif; ?>
        <?php if ($editing): ?>
          <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="reshuffle" value="1" class="mt-1" <?= !empty($old['reshuffle']) ? 'checked' : '' ?>> <span><?= e(t('أعد توزيع المنشورات الموجودة في الطابور على المواعيد الجديدة')) ?> <span class="block text-xs text-ink-500"><?= e(t('تتغير مواعيد نشرها. وإن لم تختره بقيت على مواعيدها الحالية.')) ?></span></span></label>
          <?php if (empty($editing['isDefault'])): ?><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="setDefault" value="1" <?= !empty($old['setDefault']) ? 'checked' : '' ?>> <?= e(t('اجعله الطابور الأساسي')) ?></label><?php endif; ?>
        <?php endif; ?>
        <div class="flex gap-2">
          <button class="btn-primary" id="qs-save"><?= e(t('احفظ')) ?></button>
          <a href="<?= e(url('queue')) ?>" class="btn-ghost"><?= e(t('إلغاء')) ?></a>
        </div>
      </form>
      <script>window.QSX = <?= json_encode(['days' => $days, 'init' => $init, 'work' => $work, 'dirty' => (bool)$old,
          't' => ['n' => t('%s موعد في الأسبوع'), 'del' => t('احذف موعد %s'), 'need' => t('أضف موعدًا واحدًا على الأقل.'), 'time' => t('اكتب وقتًا صحيحًا.'), 'dup' => t('هذا الموعد موجود بالفعل.'), 'save' => t('جارٍ الحفظ…')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
      <script src="assets/queue.js?v=<?= asset_v('assets/queue.js') ?>"></script>
    <?php return; endif; ?>

    <?php if (!$queues): ?>
      <div class="ds-state"><div class="ds-state-ico"><?= ui_icon('clock', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e(t('لا توجد طوابير بعد')) ?></div><div class="ds-state-text"><?= e(t('أنشئ طابورًا بمواعيدك الأسبوعية، ثم أضف إليه المنشورات من صفحة «منشور جديد».')) ?></div>
        <div class="ds-state-actions"><a class="btn-primary" href="<?= e(url('queue', ['new' => 1])) ?>"><?= e(t('أنشئ أول طابور')) ?></a></div></div>
    <?php return; endif; ?>
    <div class="ui-kpis">
      <div class="ui-kpi"><span><?= e(t('الطوابير')) ?></span><b><?= count($queues) ?></b></div>
      <div class="ui-kpi"><span><?= e(t('المفعّلة')) ?></span><b><?= $on ?></b></div>
      <div class="ui-kpi"><span><?= e(t('مواعيد أسبوعية')) ?></span><b><?= $slotN ?></b></div>
    </div>
    <?php if (!$on): ?><div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-3" role="status"><?= e(t('كل الطوابير متوقفة، فلن تُقبل منشورات جديدة في الطابور.')) ?></div><?php endif; ?>
    <?php $t12 = function (string $v): string { return preg_match('/^(\d{1,2}):(\d{2})/', $v, $m) ? pub_time((new DateTime('2000-01-01'))->setTime((int)$m[1], (int)$m[2])) : $v; }; ?>
    <div class="grid md:grid-cols-2 gap-6">
      <?php foreach ($queues as $q): $qk = (string)$q['_id']; $tzq = $qTz($q); $qn = (string)($q['name'] ?? '') !== '' ? (string)$q['name'] : t('بلا اسم'); $act = !isset($q['active']) || $q['active']; ?>
        <article class="card p-5 space-y-3">
          <div class="flex items-center gap-2 flex-wrap">
            <h2 class="font-bold text-ink-900"><?= e($qn) ?></h2>
            <?php if (!empty($q['isDefault'])): ?><span class="badge badge-green"><?= e(t('الأساسي')) ?></span><?php endif; ?>
            <?php if (!$act): ?><span class="badge"><?= e(t('متوقف')) ?></span><?php endif; ?>
          </div>
          <?php $byD = array_fill(0, 7, []); foreach ((array)($q['slots'] ?? []) as $s) { $d = (int)($s['dayOfWeek'] ?? -1); if (isset($byD[$d])) $byD[$d][] = (string)($s['time'] ?? ''); } ?>
          <div class="grid grid-cols-7 gap-1 text-center">
            <?php foreach ($byD as $d => $ts): sort($ts); ?>
              <div class="rounded-lg <?= $ts ? 'bg-brand-50' : 'bg-ink-50' ?> p-1 min-h-[3.5rem]">
                <div class="text-[10px] font-semibold <?= $ts ? 'text-brand-700' : 'text-ink-500' ?>"><?= e(is_rtl() ? preg_replace('/^ال/u', '', $days[$d]) : mb_substr($days[$d], 0, 3)) ?></div>
                <?php foreach (array_slice($ts, 0, 6) as $tm): ?><div class="q-tm text-[10px] sm:text-[11px] text-ink-700 mt-0.5 leading-tight"><?= e($t12($tm)) ?></div><?php endforeach; ?>
                <?php if (count($ts) > 6): ?><div class="text-[10px] text-ink-500" title="<?= e(implode(is_rtl() ? '، ' : ', ', array_map($t12, $ts))) ?>">+<?= count($ts) - 6 ?></div><?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="text-xs text-ink-500"><?= e(t('%s موعد في الأسبوع', count((array)($q['slots'] ?? [])))) ?> · <bdi dir="ltr"><?= e($tzq) ?></bdi></div>
          <p class="text-sm text-ink-700" data-qw="<?= e($qk) ?>" role="status"><span class="text-ink-500"><?= e(t('جارٍ عدّ المنشورات المنتظرة…')) ?></span></p>
          <?php if (!empty($previews[$qk])): ?>
            <div>
              <p class="text-xs font-semibold text-ink-600 mb-1"><?= e(t('أقرب مواعيد فارغة بتوقيت الشركة:')) ?></p>
              <ul class="text-sm text-ink-700 space-y-0.5">
                <?php foreach ($previews[$qk] as $slot): $sv = is_array($slot) ? (string)($slot['scheduledFor'] ?? $slot['time'] ?? $slot['date'] ?? '') : (string)$slot; if ($sv === '' || !strtotime($sv)) continue; ?><li><?= e($days[(int)fmt_date($sv, 'w')] ?? '') ?> <bdi><?= e(fmt_date($sv, 'd/m h:i A')) ?></bdi></li><?php endforeach; ?>
              </ul>
            </div>
          <?php elseif (isset($pvErr[$qk])): ?><p class="text-xs text-amber-800"><?= e(t('تعذّر جلب المواعيد الفارغة الآن. الطابور نفسه يعمل.')) ?></p>
          <?php elseif (!$act): ?><p class="text-xs text-ink-500"><?= e(t('فعّل الطابور لتظهر مواعيده القادمة.')) ?></p><?php endif; ?>
          <div class="flex gap-2 pt-2">
            <a class="btn-ghost text-sm" href="<?= e(url('queue', ['edit' => $qk])) ?>" aria-label="<?= e(t('عدّل الطابور %s', $qn)) ?>"><?= e(t('تعديل')) ?></a>
            <?php if (empty($q['isDefault']) || count($queues) === 1): ?>
            <form method="post" data-confirm="<?= e(t('سيُحذف الطابور «%s» نهائيًا. راجع بعده المنشورات المجدولة فيه من صفحة المنشورات. هل تتابع؟', $qn)) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="ver" value="<?= e(pub_queue_ver($q)) ?>"><input type="hidden" name="queueId" value="<?= e($qk) ?>">
              <button class="text-sm text-red-600 hover:bg-red-50 px-3 py-1.5 rounded-lg" aria-label="<?= e(t('احذف الطابور %s', $qn)) ?>"><?= e(t('حذف')) ?></button>
            </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <script>(function () { var U = <?= json_encode(url('queue', ['ajax' => 'wait'])) ?>, P = <?= json_encode(can('posts.view') ? url('posts', ['status' => 'scheduled']) : '') ?>, L = <?= json_encode(['open' => t('افتحها'), 'bad' => t('تعذّر عدّ المنشورات المنتظرة الآن.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, all = document.querySelectorAll('[data-qw]');
      function bad() { all.forEach(function (x) { x.textContent = L.bad; }); }
      fetch(U, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) return bad(); all.forEach(function (x) { var q = j.q[x.dataset.qw]; if (!q) return; x.textContent = q.t; if (q.n && P) { var a = document.createElement('a'); a.className = 'link ms-1'; a.href = P; a.textContent = L.open; x.appendChild(a); } var f = x.closest('article').querySelector('form[data-confirm]'); if (f) f.setAttribute('data-confirm', q.del); }); }).catch(bad); })();</script>
    <?php
}, ['hideTitle' => true]);
