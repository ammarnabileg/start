<?php
/** طوابير النشر: مواعيد أسبوعية ثابتة يُوزَّع عليها ما يُضاف «للطابور». لكل طابور منطقته الزمنية المحفوظة لدى خدمة النشر */
$err = null;
$z = zernio_or_null($err);
$apiError = null;
$queues = [];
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
        if (!in_array($action, ['save', 'delete', 'toggle'], true)) throw new ZernioException(t('عملية غير معروفة. حدّث الصفحة وحاول مرة أخرى.'));
        Zernio::$noCache = true;
        if (!ps_lock('queue')) throw new ZernioException(t('طوابير الشركة قيد التعديل الآن. انتظر لحظات ثم حاول مرة أخرى.'));
        $all = pub_queues($z, $profileId); $cur = null;
        foreach ($all as $q) if ((string)$q['_id'] === $qid) $cur = $q;
        if ($qid !== '' && !$cur) throw new ZernioException(t('هذا الطابور غير موجود في شركتك، أو حُذف.'));
        $mvn = prq_moving(); // النقل يستغرق دقائق: يُمنع ما يمس الطابورين وحدهما، وبقية الطوابير تُعدّل
        if ($mvn && (in_array($qid, $mvn, true) || !empty($_POST['reshuffle'])) || $S('posts') === 'move' && $action === 'delete' && prq_active()) throw new ZernioException(t('ننقل منشورات بين الطوابير أو نوزّعها الآن. انتظر حتى ينتهي ذلك ثم أعد المحاولة.'));
        if ($action === 'save') {
            $name = mb_substr(preg_replace('/\s+/u', ' ', $S('name')), 0, 80);
            $slots = queue_slots_from_post();
            $_SESSION['q_old'] = ['id' => $qid, 'name' => $name, 'slots' => $slots, 'active' => !empty($_POST['active']), 'usetz' => !empty($_POST['usetz']), 'reshuffle' => !empty($_POST['reshuffle']), 'scope' => $S('scope'), 'setDefault' => !empty($_POST['setDefault'])]; $to = url('queue', $qid !== '' ? ['edit' => $qid] : ['new' => 1]);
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
                pub_queue_update($z, $body + ['reshuffleExisting' => false]); $again = !empty($_POST['reshuffle']) && !empty($body['active']);
                log_activity('queue.update', $name . ' · ' . count($slots));
            } else {
                if (!empty($_POST['setDefault']) && empty($body['active'])) throw new ZernioException(t('الطابور الأساسي يجب أن يكون مفعّلًا.'));
                $had = array_map(function ($q) { return (string)$q['_id']; }, $all); pub_queue_create($z, $body);
                if (!empty($_POST['setDefault']) && $all) try { // الإنشاء لا يقبل «الأساسي»: نضبطه بتعديل بعده
                    foreach (pub_queues($z, $profileId) as $q) if (!in_array((string)$q['_id'], $had, true) && (string)($q['name'] ?? '') === $name) { pub_queue_update($z, $body + ['queueId' => (string)$q['_id'], 'setAsDefault' => true, 'reshuffleExisting' => false]); $isDef = true; break; }
                    if (empty($isDef)) throw new RuntimeException('new queue not listed');
                } catch (Throwable $ex) { error_log('queue default: ' . $ex->getMessage()); flash('error', t('أُنشئ الطابور، لكن لم نتمكن من جعله الأساسي. افتح تعديله واختر «اجعله الطابور الأساسي».')); }
                log_activity('queue.create', $name . ' · ' . count($slots));
            }
            unset($_SESSION['q_old']); $to = url('queue');
            flash('success', t('حُفظ الطابور «%s».', $name));
            if (!empty($again)) { // قد تطول: الحفظ تم، والتوزيع يكمل بعد الرد وتعرض الصفحة نتيجته
                $st = ['s' => 'run', 'at' => time(), 'n' => $name, 'by' => (int)$_SESSION['uid']]; pub_queue_rs($st); header('Location: ' . clean_url($to)); response_finish(); @set_time_limit(280);
                try { prq_start($z, $body, $S('scope') === 'all' ? 'all' : 'queue', $st); ps_unlock('queue'); prq_run($z); }
                catch (Throwable $ex) { error_log('queue redistribute: ' . $ex->getMessage()); pub_queue_rs(['s' => 'cut', 'at' => time()] + $st); }
                exit;
            }
        } elseif ($action === 'toggle') {
            if (!$cur) throw new ZernioException(t('لم يُحدَّد طابور.'));
            if ($S('ver') !== pub_queue_ver($cur)) throw new ZernioException(t('عدّل شخص آخر هذا الطابور بعد أن فتحت الصفحة، فلم نغيّره. راجع نسخته الحالية ثم أعد المحاولة.'));
            $on = !(!isset($cur['active']) || $cur['active']); $nm = (string)($cur['name'] ?? '');
            pub_queue_update($z, ['profileId' => $profileId, 'queueId' => $qid, 'name' => $nm, 'timezone' => $qTz($cur), 'slots' => (array)($cur['slots'] ?? []), 'active' => $on, 'reshuffleExisting' => false]);
            log_activity('queue.update', $nm . ' · ' . ($on ? 'on' : 'off'));
            flash('success', $on ? t('فُعّل الطابور «%s».', $nm) : t('أُوقف الطابور «%s». المنشورات التي دخلته قبل ذلك تبقى على مواعيدها.', $nm));
        } else {
            if (!$cur) throw new ZernioException(t('لم يُحدَّد طابور.'));
            if ($S('ver') !== pub_queue_ver($cur)) throw new ZernioException(t('عدّل شخص آخر هذا الطابور بعد أن فتحت الصفحة، فلم نحذفه. راجع نسخته الحالية ثم احذفه إن أردت.'));
            if (!empty($cur['isDefault']) && count($all) > 1) throw new ZernioException(t('هذا هو الطابور الأساسي. اجعل طابورًا آخر أساسيًا أولًا ثم احذفه.'));
            $nm = (string)($cur['name'] ?? $qid);
            if ($S('posts') === 'move') { // النقل أولًا، ولا يُحذف الطابور إلا بعد أن يفرغ
                $tq = null; foreach ($all as $q) if ((string)$q['_id'] === $S('to') && (string)$q['_id'] !== $qid) $tq = $q;
                if (!$tq || (isset($tq['active']) && !$tq['active']) || empty($tq['slots'])) throw new ZernioException(t('اختر طابورًا مفعّلًا له مواعيد لتنتقل إليه المنشورات. لم نحذف شيئًا.'));
                $st = ['s' => 'run', 'op' => 'mv', 'at' => time(), 'n' => $nm, 'to' => (string)($tq['name'] ?? ''), 'by' => (int)$_SESSION['uid']]; pub_queue_rs($st); header('Location: ' . clean_url($to)); response_finish(); @set_time_limit(280);
                try { prq_mv_start($z, $profileId, $cur, (string)$tq['_id'], $st); ps_unlock('queue'); prq_run($z); }
                catch (Throwable $ex) { error_log('queue move: ' . $ex->getMessage()); pub_queue_rs(['s' => 'cut', 'at' => time()] + $st); }
                exit;
            }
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
    if (isset($_GET['rs'])) { session_write_close(); $x = pub_queue_rs(); header('Content-Type: application/json; charset=utf-8'); echo json_encode(['s' => $x['s'] ?? '', 'a' => (int)($x['n1'] ?? 0), 'b' => (int)($x['n2'] ?? 0)]); if ($z && prq_stalled()) { response_finish(); prq_run($z); } exit; }
    session_write_close(); $r = ['ok' => false]; $dn = [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')];
    if ($z && $profileId) try { Zernio::$noCache = true; $qs = pub_queues($z, $profileId); Zernio::$noCache = false; $cut = false; $w = pub_queue_waiting($z, $profileId, $qs, false, $cut); $r = ['ok' => true, 'q' => []]; $act = array_filter($qs, function ($q) { return !isset($q['active']) || $q['active']; }); $pv = []; $site = site_timezone(); $yr = date('Y');
        if (method_exists($z, 'prefetch')) try { $z->prefetch(array_map(function ($q) use ($profileId) { return ['/v1/queue/preview', ['profileId' => $profileId, 'queueId' => (string)$q['_id'], 'count' => 5]]; }, array_values($act))); } catch (Throwable $ex) {}
        foreach ($act as $q) { $k = (string)$q['_id']; $tz = $qTz($q); $pv[$k] = []; // بساعة الطابور كجدوله أعلاه، ومعها ساعة الشركة إن اختلفت. تعذّر معاينة طابور لا يخفي غيره
            try { foreach (pub_queue_preview($z, $profileId, $k, 5) as $s) { $v = is_array($s) ? (string)($s['scheduledFor'] ?? $s['time'] ?? $s['date'] ?? '') : (string)$s; if ($v === '' || !strtotime($v)) continue;
                $a = new DateTime('@' . strtotime($v)); $b = clone $a; $a->setTimezone(new DateTimeZone($tz)); $b->setTimezone(new DateTimeZone($site)); $dt = function (DateTime $d) use ($yr) { return $d->format($d->format('Y') === $yr ? 'd/m' : 'd/m/Y'); };
                $pv[$k][] = $dn[(int)$a->format('w')] . ' ' . $dt($a) . ' ' . pub_time($a) . ($a->format('YmdHi') === $b->format('YmdHi') ? '' : ' (' . t('%s بتوقيت الشركة', ($a->format('Ymd') === $b->format('Ymd') ? '' : $dn[(int)$b->format('w')] . ' ') . pub_time($b)) . ')'); }
            } catch (Throwable $ex) { $pv[$k] = null; } }
        foreach ($qs as $q) { $x = $w[(string)$q['_id']]; $xn = $cut && $x['n'] ? t('أكثر من %s', $x['n']) : $x['n']; $nm = (string)($q['name'] ?? '') !== '' ? (string)$q['name'] : t('بلا اسم');
            $r['q'][(string)$q['_id']] = ['c' => $x['n'] ? t('منشورات تنتظر في الطابور «%s»: %s.', "\u{2068}$nm\u{2069}", $xn) : t('سيُحذف الطابور «%s» نهائيًا، ولا منشورات تنتظر فيه. هل تتابع؟', $nm), 'pv' => array_key_exists((string)$q['_id'], $pv) ? $pv[(string)$q['_id']] : [], 'n' => $x['n'], 't' => $x['n'] ? t($cut ? 'منشورات تنتظر: %s. آخر ما قرأناه منها %s.' : 'منشورات تنتظر: %s. آخرها %s.', $xn, ($dn[(int)fmt_date($x['last'], 'w')] ?? '') . ' ' . fmt_date($x['last'], fmt_date($x['last'], 'Y') === fmt_date(gmdate('c'), 'Y') ? 'd/m' : 'd/m/Y')) : t('لا منشورات تنتظر في هذا الطابور.')]; }
    } catch (Throwable $ex) { error_log('queue wait: ' . $ex->getMessage()); }
    header('Content-Type: application/json; charset=utf-8'); exit(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

$fxd = getenv('UI_FIXTURES'); $fx = $fxd && is_file($fxd . '/queue.json') ? json_decode((string)file_get_contents($fxd . '/queue.json'), true) : null;
if ($fx) {
    $queues = $fx['queues']; $apiError = null;
} elseif ($z && $profileId && !$apiError) {
    try {
        $queues = pub_queues($z, $profileId);
    } catch (Throwable $ex) {
        $apiError = ps_err($ex);
    }
}
/** أوقات التفاعل تتغير ببطء: تُحسب مرة كل ساعة للشركة، لا عند كل فتح */
$best = function ($z): array { $k = 'q_best_' . (int)ws('id'); $c = json_decode((string)setting($k, ''), true); if (is_array($c) && time() - (int)($c['at'] ?? 0) < 3600) return (array)$c['s']; $n = null; $s = best_slots_local($z, 5, null, $n); if ($n === null) return (array)($c['s'] ?? []); save_setting($k, json_encode(['at' => time(), 's' => $s])); return $s; }; // فشل القراءة لا يُحفظ: تبقى آخر مواعيد معروفة
$old = $_SESSION['q_old'] ?? null; unset($_SESSION['q_old']);

render(t('طوابير النشر'), 'queue', function () use ($z, $fx, $apiError, $queues, $qTz, $old, $best) {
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
    $copy = null; if ($isNew && !$old && is_string($_GET['copy'] ?? null)) foreach ($queues as $q) if ((string)$q['_id'] === $_GET['copy']) $copy = $q;
    $site = site_timezone(); $ftz = $editing ? $qTz($editing) : $site;
    // ما يحدث فعلًا إن توقف الأساسي: تذهب المنشورات إلى أول طابور آخر مفعّل
    $sub = pub_queue_ready(array_filter($queues, function ($q) { return empty($q['isDefault']); }));
    $offMsg = $sub ? t('هذا هو الطابور الأساسي. إن أوقفته تذهب المنشورات الجديدة إلى الطابور «%s».', (string)($sub['name'] ?? '') !== '' ? (string)$sub['name'] : t('بلا اسم')) : t('هذا هو الطابور الأساسي، ولا يوجد طابور آخر مفعّل. إن أوقفته فلن تُقبل منشورات جديدة في الطابور.');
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
      $suggested = (!$editing && module_enabled('analytics') && can('analytics.view') && function_exists('best_slots_local') && $z && !$fx) ? $best($z) : [];
      if ($suggested && !$isNew): ?>
      <div class="card p-4 mb-4 flex flex-wrap items-center gap-3">
        <div class="flex-1 min-w-[14rem]"><b class="text-ink-900 text-sm"><?= e(t('مواعيد مقترحة من أعلى أوقات التفاعل')) ?></b>
        <div class="flex flex-wrap gap-2 mt-2">
          <?php foreach ($suggested as $s): ?><span class="rounded-full bg-ink-50 px-2.5 py-1 text-xs text-ink-700"><?= e($days[(int)$s['dow']] ?? '') ?> · <bdi><?= e(pub_time(new DateTime(sprintf('2026-01-01 %02d:00', $s['hour'])))) ?></bdi></span><?php endforeach; ?>
        </div></div>
        <a href="<?= e(url('queue', ['new' => 1, 'suggest' => 1])) ?>" class="btn-ghost text-sm"><?= e(t('أنشئ طابورًا بهذه المواعيد')) ?></a>
      </div>
    <?php endif; ?>

    <?php if ($editing || $isNew):
        $slots = $old ? $old['slots'] : (array)($editing['slots'] ?? $copy['slots'] ?? []);
        if ($isNew && !$old && !$copy) $slots = !empty($_GET['suggest']) && $suggested ? array_map(function ($s) { return ['dayOfWeek' => $s['dow'], 'time' => sprintf('%02d:00', $s['hour'])]; }, $suggested) : [];
        $cpTz = $copy && $qTz($copy) !== $site ? $qTz($copy) : ''; // النسخة على توقيت الشركة: ننقل الساعات فتبقى اللحظات نفسها
        if ($cpTz !== '') { $sf = intdiv((new DateTime('now', new DateTimeZone($cpTz)))->getOffset() - (new DateTime('now', new DateTimeZone($site)))->getOffset(), 60);
            $slots = array_map(function ($s) use ($sf) { if (!preg_match('/^(\d{1,2}):(\d{2})/', (string)($s['time'] ?? ''), $m)) return $s; $x = (((int)($s['dayOfWeek'] ?? 0) * 1440 + (int)$m[1] * 60 + (int)$m[2] - $sf) % 10080 + 10080) % 10080; return ['dayOfWeek' => intdiv($x, 1440), 'time' => sprintf('%02d:%02d', intdiv($x % 1440, 60), $x % 60)]; }, $slots); }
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
          <p class="mt-1"><bdi><?= e((string)($editing['name'] ?? '')) ?></bdi> · <?= e(!isset($editing['active']) || $editing['active'] ? t('مفعّل') : t('متوقف')) ?> · <?= e(pub_tz_label($ftz)) ?></p>
          <ul class="mt-1 space-y-0.5"><?php foreach ($byD as $d => $ts): ksort($ts); ?><li><b><?= e($days[$d] ?? '') ?>:</b> <?= e(implode('، ', $ts)) ?></li><?php endforeach; ?></ul>
          <p class="mt-2"><?= e(t('نسختك هي الظاهرة في النموذج أدناه، ولم تُحفظ بعد.')) ?></p>
          <div class="flex flex-wrap gap-2 mt-3"><a class="btn-ghost" href="<?= e(url('queue', ['edit' => (string)$editing['_id']])) ?>"><?= e(t('خذ نسخة زميلك')) ?></a>
            <button type="button" class="btn-primary" onclick="this.form.elements.force.value='<?= e(pub_queue_ver($editing)) ?>';this.form.requestSubmit()"><?= e(t('احفظ نسختي بدلها')) ?></button></div>
        </section><?php endif; ?>
        <label class="block"><span class="label"><?= e(t('اسم الطابور')) ?></span>
          <input name="name" class="input" maxlength="80" value="<?= e($old['name'] ?? $editing['name'] ?? ($copy ? mb_substr(t('نسخة من %s', (string)($copy['name'] ?? '')), 0, 80) : '')) ?>" placeholder="<?= e(t('مثلًا: منشورات الصباح')) ?>" required></label>
        <div role="group" aria-labelledby="qs-h">
          <div class="flex flex-wrap items-center gap-2"><span class="label !mb-0 me-auto" id="qs-h"><?= e(t('المواعيد')) ?> <span class="font-normal text-ink-500"><?= e(pub_tz_label($ftz)) ?></span></span>
            <span id="qs-n" class="text-xs rounded-full bg-brand-50 text-brand-700 px-2.5 py-0.5" aria-live="polite"></span></div>
          <?php if ($ftz !== $site): ?><div class="mt-2 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-3"><?= e(t('هذا الطابور محفوظ على %s، وشركتك على %s.', pub_tz_label($ftz), pub_tz_label($site))) ?>
            <label class="flex items-center gap-2 mt-2"><input type="checkbox" name="usetz" value="1" <?= !empty($old['usetz']) ? 'checked' : '' ?>> <?= e(t('استخدم توقيت الشركة عند الحفظ. تبقى الساعات المكتوبة كما هي وتُفهم بتوقيت الشركة.')) ?></label></div><?php endif; ?>
          <?php if ($cpTz !== ''): ?><p class="mt-2 rounded-xl border border-brand-200 bg-brand-50 text-brand-800 text-sm p-3" role="status"><?= e(t('الطابور الأصلي على %s. حوّلنا مواعيده إلى %s، فتُنشر في اللحظات نفسها.', pub_tz_label($cpTz), pub_tz_label($site))) ?></p><?php endif; ?>
          <div class="flex flex-wrap items-center gap-1.5 mt-2">
            <span class="text-xs text-ink-500"><?= e(t('نماذج جاهزة:')) ?></span>
            <?php foreach (['3w' => t('3 مرات في الأسبوع'), 'daily' => t('كل يوم 7 مساءً'), 'work2' => t('أيام العمل مرتين'), 'clear' => t('امسح الكل')] as $k => $l): ?><button type="button" data-p="<?= $k ?>" class="chip text-xs <?= $k === 'clear' ? '!text-red-600' : '' ?>"><?= e($l) ?></button><?php endforeach; ?>
            <button type="button" id="qs-undo" class="link text-xs hidden"><?= e(t('تراجع')) ?></button>
          </div>
          <p class="text-xs text-ink-500 mt-2 qs-wide"><?= e(t('اضغط أي خانة لإضافة موعد أو إزالته، أو اسحب على عدة خانات معًا.')) ?></p>
          <div class="overflow-x-auto mt-2 qs-wide" dir="ltr">
            <div id="qs-grid" class="select-none" style="min-width:52rem" dir="ltr"></div>
          </div>
          <div id="qs-list" class="flex flex-wrap gap-1.5 mt-3 qs-wide"></div>
          <div id="qs-days" class="mt-3"></div>
          <div class="flex flex-wrap items-center gap-2 mt-3" id="qs-add">
            <label for="qs-day" class="text-xs text-ink-500"><?= e(t('موعد بالدقيقة:')) ?></label>
            <select id="qs-day" class="input !mt-0 !py-1.5 !w-auto text-sm"><?php foreach ($days as $i => $dn): ?><option value="<?= $i ?>"><?= e($dn) ?></option><?php endforeach; ?></select>
            <span class="inline-flex items-center gap-1" role="group" aria-label="<?= e(t('الوقت')) ?>">
              <select id="qs-hh" class="input !mt-0 !py-1.5 !w-auto text-sm" aria-label="<?= e(t('الساعة')) ?>"><?php foreach (range(1, 12) as $h): ?><option <?= $h === 10 ? 'selected' : '' ?>><?= $h ?></option><?php endforeach; ?></select>
              <select id="qs-mm" class="input !mt-0 !py-1.5 !w-auto text-sm" aria-label="<?= e(t('الدقيقة')) ?>"><?php foreach (range(0, 59) as $m): ?><option <?= $m === 30 ? 'selected' : '' ?>><?= sprintf('%02d', $m) ?></option><?php endforeach; ?></select>
              <select id="qs-ap" class="input !mt-0 !py-1.5 !w-auto text-sm" aria-label="<?= e(t('صباحًا أو مساءً')) ?>"><option value="0"><?= e(is_rtl() ? 'ص' : 'AM') ?></option><option value="12"><?= e(is_rtl() ? 'م' : 'PM') ?></option></select></span>
            <button type="button" class="btn-ghost !py-1.5 text-xs" id="addSlot"><?= e(t('أضف')) ?></button>
          </div>
          <div id="qs-warn" class="hidden mt-2 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-3 space-y-1" role="status"></div>
          <p id="qs-err" class="text-sm text-red-600 mt-2 hidden" role="alert"></p>
          <div id="qs-inputs"></div>
        </div>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="active" value="1" <?= ($old['active'] ?? $editing['active'] ?? true) ? 'checked' : '' ?>> <span><?= e(t('الطابور مفعّل')) ?> <span class="text-xs text-ink-500"><?= e(t('المتوقف لا يستقبل منشورات جديدة.')) ?></span></span></label>
        <?php if (!empty($editing['isDefault'])): ?><p id="qs-defoff" class="text-xs text-amber-800 !mt-1" role="status" hidden><?= e($offMsg) ?></p><?php endif; ?>
        <?php if ($editing): ?>
          <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="reshuffle" value="1" class="mt-1" <?= !empty($old['reshuffle']) ? 'checked' : '' ?>> <span><?= e(t('أعد توزيع المنشورات المجدولة على المواعيد الجديدة')) ?> <span class="block text-xs text-ink-500"><?= e(t('تتغير مواعيد نشرها. وإن لم تختره بقيت على مواعيدها الحالية.')) ?></span></span></label>
          <fieldset class="qs-scope ps-6 space-y-2 text-sm"><legend class="sr-only"><?= e(t('أي المنشورات نوزّع؟')) ?></legend>
            <label class="flex items-start gap-2"><input type="radio" name="scope" value="queue" class="mt-1" <?= ($old['scope'] ?? '') !== 'all' ? 'checked' : '' ?>> <span><?= e(t('منشورات الطابور فقط')) ?> <span class="block text-xs text-ink-500"><?= e(t('المنشورات التي أُضيفت بخيار «أضف إلى الطابور». وما جُدول لوقت محدد يبقى في وقته.')) ?></span></span></label>
            <label class="flex items-start gap-2"><input type="radio" name="scope" value="all" class="mt-1" <?= ($old['scope'] ?? '') === 'all' ? 'checked' : '' ?>> <span><?= e(t('كل المنشورات المجدولة')) ?> <span class="block text-xs text-ink-500"><?= e(t('حتى المجدولة لوقت محدد. تُنشر بترتيبها الحالي، منشور واحد في كل موعد، وقد يمتد الجدول أيامًا أكثر. لا يمكن التراجع.')) ?></span></span></label>
          </fieldset>
        <?php endif; ?>
        <?php if ($editing ? empty($editing['isDefault']) : $queues): ?><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="setDefault" value="1" <?= !empty($old['setDefault']) ? 'checked' : '' ?>> <?= e(t('اجعله الطابور الأساسي')) ?></label><?php endif; ?>
        <div class="flex gap-2">
          <button class="btn-primary" id="qs-save"><?= e(t('احفظ')) ?></button>
          <a href="<?= e(url('queue')) ?>" class="btn-ghost"><?= e(t('إلغاء')) ?></a>
        </div>
      </form>
      <script>window.QSX = <?= json_encode(['days' => $days, 'init' => $init, 'work' => $work, 'dirty' => $old || $copy,
          'off' => intdiv((new DateTime('now', new DateTimeZone($ftz)))->getOffset() - (new DateTime('now', new DateTimeZone($site)))->getOffset(), 60), 'black' => json_decode((string)setting('ps_blackout_' . (int)ws('id'), '[]'), true) ?: [], 'nf' => pub_queue_nf(),
          'other' => array_values(array_map(function ($q) use ($qTz, $site) { return ['n' => (string)($q['name'] ?? ''), 'off' => intdiv((new DateTime('now', new DateTimeZone($qTz($q))))->getOffset() - (new DateTime('now', new DateTimeZone($site)))->getOffset(), 60), 's' => array_map(function ($s) { return [(int)($s['dayOfWeek'] ?? 0), (string)($s['time'] ?? '')]; }, (array)($q['slots'] ?? []))]; }, array_filter($queues, function ($q) use ($editing) { return (string)$q['_id'] !== (string)($editing['_id'] ?? '') && (!isset($q['active']) || $q['active']); }))),
          't' => ['dup2' => t('%s موجود أيضًا في طابور «%s»، فيُنشر منشوران في الدقيقة نفسها.'), 'blk' => t('%s يقع في وقت منعت الشركة النشر فيه.'), 'blkC' => t('وقت ممنوع'), 'more' => t('ومواعيد أخرى مثلها: %s.'), 'add' => t('أضف وقتًا'), 'none' => t('لا مواعيد بعد'), 'del' => t('احذف موعد %s'), 'need' => t('أضف موعدًا واحدًا على الأقل.'), 'dup' => t('هذا الموعد موجود بالفعل.'), 'save' => t('جارٍ الحفظ…')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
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
    <?php $can2 = array_values(array_filter($queues, function ($q) { return (!isset($q['active']) || $q['active']) && !empty($q['slots']); })); ?>
    <dialog id="q-del" class="q-del" aria-labelledby="q-del-t"><form method="post" data-fx-reload><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="ver"><input type="hidden" name="queueId">
      <h2 id="q-del-t" class="text-base font-bold text-ink-900"><?= e(t('حذف الطابور')) ?></h2><p class="text-sm text-ink-600 mt-1" data-c></p>
      <fieldset class="mt-4 space-y-3 text-sm"><legend class="font-semibold text-ink-800 mb-2"><?= e(t('ماذا نفعل بهذه المنشورات؟')) ?></legend>
        <label class="flex items-start gap-2"><input type="radio" name="posts" value="keep" class="mt-1" checked><span><?= e(t('أبقها مجدولة في مواعيدها الحالية')) ?><span class="block text-xs text-ink-500"><?= e(t('راجعها بعد الحذف من صفحة المنشورات، فخدمة النشر لا توضّح ما يحدث لها.')) ?></span></span></label>
        <label class="flex items-start gap-2"><input type="radio" name="posts" value="move" class="mt-1"><span><?= e(t('انقلها إلى طابور آخر')) ?><span class="block text-xs text-ink-500"><?= e(t('تتغير مواعيدها إلى أقرب المواعيد الفارغة فيه. وإن تعذّر نقل أي منشور فلن يُحذف الطابور.')) ?></span></span></label>
        <select name="to" class="input w-full" aria-label="<?= e(t('الطابور الذي تنتقل إليه المنشورات')) ?>" hidden><?php foreach ($can2 as $q): ?><option value="<?= e((string)$q['_id']) ?>"><?= e((string)($q['name'] ?? '') !== '' ? (string)$q['name'] : t('بلا اسم')) ?></option><?php endforeach; ?></select></fieldset>
      <div class="flex flex-wrap justify-end gap-2 mt-6"><button type="button" class="btn-ghost" data-x><?= e(t('إلغاء')) ?></button><button class="btn bg-red-600 text-[#fff]"><?= e(t('احذف الطابور')) ?></button></div></form></dialog>
    <?php $rs = $fx ? null : pub_queue_rs(); $rsS = (string)($rs['s'] ?? ''); if ($rs && ($rsS === 'run' || time() - (int)$rs['at'] < 900)): $fs = function ($x) { return "\u{2068}" . $x . "\u{2069}"; }; $rn = $fs((string)($rs['n'] ?? '')); ?>
    <div class="mb-4 rounded-xl border text-sm p-3 <?= $rsS === 'cut' || !empty($rs['bad']) ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-brand-200 bg-brand-50 text-brand-800' ?>" role="status" id="q-rs" data-s="<?= e($rsS) ?>"><?php
      if (($rs['op'] ?? '') === 'mv') { $to = $fs((string)($rs['to'] ?? ''));
        if ($rsS === 'run') echo e(t('ننقل منشورات الطابور «%s» إلى «%s»، ثم نحذفه. يمكنك متابعة عملك.', $rn, $to)) . ' <b data-p>' . (!empty($rs['n2']) ? e(t('تم %s من %s.', (int)$rs['n1'], (int)$rs['n2'])) : '') . '</b>';
        elseif ($rsS === 'cut') echo e(t('لم يكتمل نقل منشورات الطابور «%s». راجع الطوابير أدناه، ثم أعد حذفه إن بقي.', $rn));
        else { echo e(t('منشورات نُقلت إلى الطابور «%s»: %s.', $to, (int)($rs['moved'] ?? 0)) . ' ' . (!empty($rs['del']) ? t('حُذف الطابور «%s».', $rn) : t('لم نحذف الطابور «%s»، ففيه منشورات لم تُنقل: %s.', $rn, (int)($rs['bad'] ?? 0)))); if (empty($rs['del']) && (string)($rs['why'] ?? '') !== '') echo ' ' . e((string)$rs['why']); }
      } elseif ($rsS === 'run') echo e(t('نوزّع منشورات الطابور «%s» على المواعيد الجديدة. يمكنك متابعة عملك.', $rn)) . ' <b data-p>' . (!empty($rs['n2']) ? e(t('تم %s من %s.', (int)$rs['n1'], (int)$rs['n2'])) : '') . '</b>';
      elseif ($rsS === 'cut') echo e(t('لم يكتمل توزيع منشورات الطابور «%s». افتح تعديله واحفظه مع إعادة التوزيع مرة أخرى.', $rn));
      else { echo e(t('اكتمل توزيع منشورات الطابور «%s».', $rn) . ' ' . (!empty($rs['moved']) ? t('منشورات تغيّر موعدها: %s.', $rs['moved']) : t('لم يتغير موعد أي منشور.')) . (!empty($rs['last']) ? ' ' . t('ينتهي الجدول في %s.', fmt_date(gmdate('c', (int)$rs['last']), 'd/m/Y')) : ''));
        if (!empty($rs['rest'])) echo ' ' . e(t('منشورات مجدولة لوقت محدد ولم ننقلها: %s. لنقلها اختر «كل المنشورات المجدولة» عند إعادة التوزيع.', (int)$rs['rest']));
        if (!empty($rs['bad'])) echo ' ' . e(t('منشورات بقيت على موعدها القديم: %s.', $rs['bad']) . ' ' . ((string)($rs['why'] ?? '') !== '' ? $rs['why'] : t('نُشرت أو عدّلها أحد أثناء التوزيع.'))); } ?></div>
    <?php endif; ?>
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
                <div class="q-dn font-semibold <?= $ts ? 'text-brand-700' : 'text-ink-500' ?>"><?= e(is_rtl() ? $days[$d] : mb_substr($days[$d], 0, 3)) ?></div>
                <?php foreach ($ts as $ti => $tm): ?><div class="q-tm text-[10px] sm:text-[11px] text-ink-700 mt-0.5 leading-tight"<?= $ti > 5 ? ' hidden' : '' ?>><?= e(str_replace("\u{A0}", " ", $t12($tm))) ?></div><?php endforeach; ?>
                <?php if (count($ts) > 6): ?><button type="button" class="q-more" aria-label="<?= e(t('اعرض كل مواعيد يوم %s', $days[$d])) ?>" onclick="this.parentNode.querySelectorAll('[hidden]').forEach(function(x){x.hidden=false});this.remove()">+<?= count($ts) - 6 ?></button><?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="text-xs text-ink-500"><?= e(pub_queue_n(count((array)($q['slots'] ?? [])))) ?> · <?= e(pub_tz_label($tzq)) ?></div>
          <p class="text-sm text-ink-700" data-qw="<?= e($qk) ?>" role="status"><span class="text-ink-500"><?= e(t('جارٍ عدّ المنشورات المنتظرة…')) ?></span></p>
          <?php if ($act): ?>
            <div data-qp="<?= e($qk) ?>"><p class="text-xs font-semibold text-ink-600 mb-1"><?= e(t('أقرب مواعيد فارغة:')) ?></p><ul class="text-sm text-ink-700 space-y-0.5"><li class="text-ink-500"><?= e(t('جارٍ التحميل…')) ?></li></ul></div>
          <?php else: ?><p class="text-xs text-ink-500"><?= e(t('فعّل الطابور لتظهر مواعيده القادمة.')) ?></p><?php endif; ?>
          <div class="flex flex-wrap items-center gap-2 pt-2 q-act">
            <a class="btn-ghost text-sm" href="<?= e(url('queue', ['edit' => $qk])) ?>" aria-label="<?= e(t('عدّل الطابور %s', $qn)) ?>"><?= e(t('تعديل')) ?></a>
            <form method="post" data-fx-reload<?= $act && !empty($q['isDefault']) ? ' data-confirm="' . e($offMsg) . '"' : '' ?>>
              <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="ver" value="<?= e(pub_queue_ver($q)) ?>"><input type="hidden" name="queueId" value="<?= e($qk) ?>">
              <button class="btn-ghost text-sm" aria-label="<?= e($act ? t('أوقف الطابور %s', $qn) : t('فعّل الطابور %s', $qn)) ?>"><?= e($act ? t('إيقاف') : t('تفعيل')) ?></button>
            </form>
            <a class="btn-ghost text-sm" href="<?= e(url('queue', ['new' => 1, 'copy' => $qk])) ?>" aria-label="<?= e(t('انسخ الطابور %s', $qn)) ?>"><?= e(t('نسخ')) ?></a>
            <?php if (empty($q['isDefault']) || count($queues) === 1): ?>
            <form method="post" data-qdel data-c="<?= e(t('سيُحذف الطابور «%s» نهائيًا. لم نعرف بعد كم منشورًا ينتظر فيه، فاختر ما يحدث لها إن وُجدت.', $qn)) ?>">
              <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="ver" value="<?= e(pub_queue_ver($q)) ?>"><input type="hidden" name="queueId" value="<?= e($qk) ?>">
              <button class="text-sm text-red-600 hover:bg-red-50 px-3 py-1.5 rounded-lg" aria-label="<?= e(t('احذف الطابور %s', $qn)) ?>"><?= e(t('حذف')) ?></button>
            </form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
    <script>(function () { var U = <?= json_encode(url('queue', ['ajax' => 'wait'])) ?>, P = <?= json_encode(can('posts.view') ? url('posts', ['status' => 'scheduled']) : '') ?>, L = <?= json_encode(['open' => t('افتحها'), 'bad' => t('تعذّر عدّ المنشورات المنتظرة الآن.'), 'pv' => t('تعذّر جلب المواعيد الفارغة الآن. الطابور نفسه يعمل.'), 'no' => t('لا مواعيد فارغة قريبة.'), 'pr' => t('تم %s من %s.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, all = document.querySelectorAll('[data-qw]');
      function bad() { all.forEach(function (x) { x.textContent = L.bad; }); document.querySelectorAll('[data-qp]').forEach(function (x) { fill(x, null); }); }
      function fill(x, l) { var u = x.querySelector('ul'); u.textContent = ''; (l && l.length ? l : [l ? L.no : L.pv]).forEach(function (v) { var i = document.createElement('li'); i.textContent = v; if (!l) i.className = 'text-amber-800'; u.appendChild(i); }); }
      var R = document.getElementById('q-rs'); if (R && R.dataset.s === 'run') { var n = 0, tick = function () { if (!R.isConnected) return; n++; fetch(U + (U.indexOf('?') < 0 ? '?' : '&') + 'rs=1', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j.s && j.s !== 'run') location.reload(); else { var p = R.querySelector('[data-p]'); if (p && j.b) p.textContent = L.pr.replace('%s', j.a).replace('%s', j.b); setTimeout(tick, n < 40 ? 4000 : 10000); } }).catch(function () { setTimeout(tick, 8000); }); }; setTimeout(tick, 3000); }
      var G = document.getElementById('q-del'), gf = G.querySelector('form'), gs = gf.elements.to;
      function gsync() { var m = gf.elements.posts.value === 'move'; gs.hidden = !m; gs.disabled = !m; }
      gf.addEventListener('change', gsync); G.querySelector('[data-x]').onclick = function () { G.close(); };
      if (window.qDel) window.removeEventListener('submit', window.qDel, true); // إعادة رسم الصفحة لا تكرر المستمع
      window.addEventListener('submit', window.qDel = function (e) { var f = e.target, n0 = f.dataset.c0 === '1'; if (!f.hasAttribute('data-qdel') || !G.isConnected) return; e.preventDefault(); e.stopImmediatePropagation(); // النافذة نفسها دائمًا: يختار مصير المنشورات، إلا إن تأكد أن الطابور فارغ
        gf.elements.ver.value = f.elements.ver.value; gf.elements.queueId.value = f.elements.queueId.value; G.querySelector('[data-c]').textContent = f.dataset.c; G.querySelector('fieldset').hidden = n0; var n = 0;
        [].forEach.call(gs.options, function (o) { o.hidden = o.disabled = o.value === f.elements.queueId.value; if (!o.hidden && !n++) gs.value = o.value; }); gf.querySelector('[value=move]').disabled = !n; gf.querySelector('[value=keep]').checked = true; gsync(); G.showModal(); }, true);
      fetch(U, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) return bad(); document.querySelectorAll('[data-qp]').forEach(function (x) { var q = j.q[x.dataset.qp]; fill(x, q ? q.pv : null); }); all.forEach(function (x) { var q = j.q[x.dataset.qw]; if (!q) return; x.textContent = q.t; if (q.n && P) { var a = document.createElement('a'); a.className = 'link ms-1'; a.href = P + (P.indexOf('?') < 0 ? '?' : '&') + 'queue=' + encodeURIComponent(x.dataset.qw); a.textContent = L.open; x.appendChild(a); } var f = x.closest('article').querySelector('form[data-qdel]'); if (f) { f.dataset.c = q.c; f.dataset.c0 = q.n ? '' : '1'; } }); }).catch(bad); })();</script>
    <?php
}, ['hideTitle' => true]);
