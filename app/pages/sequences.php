<?php
$err = null;
$z = zernio_or_null($err);
$accounts = [];
$acc = null;
$apiError = null;
if ($z) {
    try {
        $accounts = wa_accounts($z);
        $acc = wa_pick_account($accounts);
    } catch (ZernioException $ex) {
        $apiError = $ex->getMessage();
    }
}
$fxd = getenv('UI_FIXTURES'); $fx = $fxd && is_file($fxd . '/sequences.json') ? json_decode((string)file_get_contents($fxd . '/sequences.json'), true) : null;
if ($fx) { $accounts = $fx['accounts']; $acc = wa_pick_account($accounts); $apiError = null; }
$id = (string)($_GET['id'] ?? '');
if ($id !== '' && !wa_valid_id($id)) $id = '';
const WA_SEQ_MAX_STEPS = 5;
$canEdit = can('whatsapp.manage');
$sqKey = 'wa_sq_form_' . (int)ws('id');

/** كل المسجلين في السلسلة، لا آخر 100 فقط: من خارج القائمة قد يُسجَّل مرتين */
function wa_enrollments_all(Zernio $z, string $id, int $max = 5000): array
{
    return wa_pages(function ($l, $s) use ($z, $id) { return wa_enrollments($z, $id, $l, $s); }, 'enrollments', $max, 100, function (array $sk) use ($z, $id) {
        $z->prefetch(array_map(function ($s) use ($id) { return ['/v1/sequences/' . rawurlencode($id) . '/enrollments', ['limit' => 100, 'skip' => $s]]; }, $sk));
    });
}

/** المسجلون بحسب الجهة ثم الرقم: true = ما زال في السلسلة، false = أكملها أو خرج منها فقط */
function wa_seq_who(array $rows): array
{
    $id = []; $ph = [];
    foreach ($rows as $x) {
        $on = !in_array((string)($x['status'] ?? ''), ['completed', 'exited'], true); $c = wa_id($x['contactId'] ?? ''); $d = wa_digits((string)($x['platformIdentifier'] ?? ''));
        if ($c !== '') $id[$c] = !empty($id[$c]) || $on; if ($d !== '') $ph[$d] = !empty($ph[$d]) || $on;
    }
    return [$id, $ph];
}

/** صفوف المسجلين: تُطبع مع الصفحة وتُعاد نفسها لطلبات «المزيد» والبحث */
function wa_seq_rows(array $rows, int $nSteps, string $id, string $acc, bool $canEdit): string
{
    $L = wa_seq_states(); $h = '';
    foreach ($rows as $en) {
        $es = (string)($en['status'] ?? ''); $sent = (int)($en['stepsSent'] ?? 0); [$l, $c] = $L[$es] ?? [$es, 'bg-ink-100']; $nm = (string)(($en['contactName'] ?? '') ?: ($en['platformIdentifier'] ?? ''));
        $h .= '<div class="en flex items-center gap-3 px-4 py-2.5 border-b border-ink-100 last:border-0" data-s="' . e($es) . '" data-q="' . e(mb_strtolower(($en['contactName'] ?? '') . ' ' . preg_replace('/\D/', '', (string)($en['platformIdentifier'] ?? '')))) . '">'
            . '<span class="w-9 h-9 shrink-0 rounded-full bg-ink-100 text-ink-600 flex items-center justify-center font-bold text-sm">' . e(mb_substr((string)(($en['contactName'] ?? '') ?: '?'), 0, 1)) . '</span><div class="min-w-0 flex-1">'
            . '<div class="flex items-center gap-2"><span class="font-medium text-sm text-ink-900 truncate">' . e($nm) . '</span><span class="rounded-full text-[10px] px-2 py-0.5 ' . $c . '">' . e($l) . '</span></div><div class="flex items-center gap-1 mt-1">';
        for ($k = 0; $k < $nSteps; $k++) $h .= '<span class="h-1.5 w-6 rounded-full ' . ($k < $sent ? 'bg-brand-500' : 'bg-ink-100') . '"></span>';
        $h .= '<span class="text-[11px] text-ink-500 ms-1">' . e(!empty($en['nextStepAt']) && $es === 'active' ? t('التالية: %s', fmt_date($en['nextStepAt'], 'd/m h:i A')) : t('أُرسلت %s من %s', $sent, $nSteps)) . '</span></div></div>';
        if ($canEdit && in_array($es, ['active', 'paused', 'pending'], true)) $h .= '<form method="post" data-no-ajax data-confirm="' . e(t('هل تريد إزالة جهة الاتصال هذه من السلسلة؟')) . '">' . csrf_field() . '<input type="hidden" name="action" value="unenroll"><input type="hidden" name="wa" value="' . e($acc) . '"><input type="hidden" name="id" value="' . e($id) . '"><input type="hidden" name="contact" value="' . e(wa_id($en['contactId'] ?? '')) . '"><button class="sq-un btn-danger-ghost !px-2.5 !text-xs" aria-label="' . e(t('إزالة %s', $nm)) . '">' . e(t('إزالة')) . '</button></form>';
        $h .= '</div>';
    }
    return $h;
}
/** نصوص وقت الوصول بتوقيت الشركة، وتنبيه ما يصل ليلًا */
function wa_seq_at(): array
{
    return ['tz' => site_timezone(), 'lang' => lang() === 'en' ? 'en-GB' : 'ar-EG-u-nu-latn', 'now' => t('لو سُجّل الآن تصل: %s'), 'night' => t('تنبيه: لو سُجّل الآن تصل ليلًا: %s. سجّل في وقت أنسب إن أردت.'), 'step' => t('الخطوة %s (%s)')];
}
function wa_seq_states(): array
{
    return ['active' => [t('مستمر'), 'bg-lime-50 text-lime-700'], 'completed' => [t('أكمل السلسلة'), 'bg-brand-50 text-brand-700'], 'exited' => [t('خرج'), 'bg-ink-100 text-ink-600'], 'paused' => [t('متوقف مؤقتًا'), 'bg-amber-50 text-amber-700'],
        'pending' => [t('بانتظار البدء'), 'bg-amber-50 text-amber-700'], 'failed' => [t('تعذّر الإرسال'), 'bg-red-50 text-red-700']];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z) {
    $action = (string)($_POST['action'] ?? '');
    $sid = (string)($_POST['id'] ?? '');
    $here = url('sequences', array_filter(['id' => $sid ?: null, 'wa' => $acc]));
    if (!$canEdit) { flash('error', t('إنشاء السلاسل وتشغيلها وتسجيل جهات الاتصال فيها يتطلب صلاحية إدارة واتساب.')); redirect($here); }
    if ($apiError || !$acc) { flash('error', $apiError ?: t('رقم واتساب المختار لم يعد متاحًا. لم يُنفَّذ شيء؛ اختر الرقم مرة أخرى.')); redirect(url('sequences')); }
    try {
        if ($action === 'create') {
            $_SESSION[$sqKey] = array_intersect_key($_POST, array_flip(['name', 'description', 'steps', 'exitOnReply']));
            if (!wa_once_take()) throw new ZernioException(t('أُرسل هذا النموذج من قبل. راجع القائمة قبل إنشاء سلسلة أخرى.'), 409);
            $name = trim((string)($_POST['name'] ?? ''));
            if ($name === '' || mb_strlen($name) > 120) throw new ZernioException(t('اكتب اسمًا للسلسلة لا يزيد على 120 حرفًا.'), 422);
            $tpls = wa_fresh(function () use ($z, $acc) { return wa_templates($z, $acc, 'APPROVED'); });
            $steps = []; $carry = 0; $total = 0;
            foreach (array_slice(array_values((array)($_POST['steps'] ?? [])), 0, WA_SEQ_MAX_STEPS) as $si => $s) {
                if (!is_array($s)) continue;
                [$tn, $tl] = array_pad(explode('|', (string)($s['template'] ?? ''), 2), 2, '');
                $unit = ['m' => 1, 'h' => 60, 'd' => 1440][(string)($s['unit'] ?? 'd')] ?? 1440;
                $dl = $s['delay'] ?? 0; $okD = is_scalar($dl) && preg_match('/^\d{1,6}$/', trim((string)$dl)) && (int)$dl * $unit <= 525600;
                if (!$okD && ($tn !== '' || !empty($s['on']))) throw new ZernioException(t('مدة الخطوة %s غير صحيحة. اكتب عددًا صحيحًا لا يتجاوز 365 يومًا.', $si + 1), 422);
                $delay = $okD ? (int)$dl * $unit : 0;
                if ($tn === '') { if (!empty($s['on'])) throw new ZernioException(t('اختر قالبًا لكل خطوة ظاهرة، أو احذف الخطوة.'), 422); $carry += $delay; continue; }
                $n = count($steps) + 1; $tpl = wa_find_template($tpls, $tn, $tl);
                if (!$tpl) throw new ZernioException(t('قالب الخطوة %s غير مقبول لدى Meta لهذا الرقم.', $n), 422);
                $map = array_intersect_key(wa_mapping_from_post($s['map'] ?? []), array_flip(wa_template_var_keys($tpl)));
                if (($me = wa_map_error($tpl, $map)) !== '') throw new ZernioException(t('الخطوة %s: %s', $n, $me), 422);
                $delay += $carry; $carry = 0; $total += $delay;
                if ($n > 1 && $delay < 5) throw new ZernioException(t('اترك خمس دقائق على الأقل قبل الخطوة %s حتى لا تصل رسالتان معًا.', $n), 422);
                $one = ['name' => $tn, 'language' => $tl]; if ($map) $one['variableMapping'] = $map;
                $steps[] = ['order' => $n, 'delayMinutes' => $delay, 'template' => $one];
            }
            if (!$steps) throw new ZernioException(t('أضف خطوة واحدة على الأقل.'), 422);
            if ($total > 365 * 1440) throw new ZernioException(t('أقصى مدة للسلسلة كلها 365 يومًا.'), 422);
            $seq = wa_create_sequence($z, [
                'profileId' => current_profile_id($z), 'accountId' => $acc, 'platform' => 'whatsapp', 'name' => $name,
                'description' => mb_substr(trim((string)($_POST['description'] ?? '')), 0, 500), 'steps' => $steps,
                'exitOnReply' => !empty($_POST['exitOnReply']), 'exitOnUnsubscribe' => true,
            ]);
            unset($_SESSION[$sqKey]);
            log_activity('sequence.create', $name);
            flash('success', t('حُفظت السلسلة مسودة. سجّل جهات الاتصال ثم شغّلها.'));
            redirect(url('sequences', array_filter(['id' => wa_id($seq['id'] ?? $seq['_id'] ?? '') ?: null, 'wa' => $acc])));
        }
        if (!wa_valid_id($sid)) throw new ZernioException(t('السلسلة غير موجودة.'), 404);
        $seq = wa_must_own(wa_fresh(function () use ($z, $sid) { return wa_sequence($z, $sid); }), $accounts);
        $st = (string)($seq['status'] ?? ''); $label = (string)($seq['name'] ?? $sid); $sacc = wa_id($seq['accountId'] ?? '') ?: $acc;
        // المستخدم وافق على حالة معينة: لو تغيرت من شخص آخر فالتأكيد الذي قرأه لم يعد صحيحًا
        if (in_array($action, ['activate', 'enroll', 'delete'], true) && (string)($_POST['was'] ?? '') !== $st) throw new ZernioException(t('تغيّرت حالة السلسلة بعد أن فتحت الصفحة. راجعها ثم أعد المحاولة.'), 409);
        if ($action === 'activate') {
            if ($st === 'active') throw new ZernioException(t('السلسلة تعمل بالفعل.'), 409);
            $tpls = wa_fresh(function () use ($z, $sacc) { return wa_templates($z, $sacc, 'APPROVED'); });
            foreach ((array)($seq['steps'] ?? []) as $i => $x) if (!empty($x['template']['name']) && !(defined('DEMO_MODE') && DEMO_MODE) && !wa_find_template($tpls, (string)$x['template']['name'], (string)($x['template']['language'] ?? ''))) throw new ZernioException(t('قالب الخطوة %s غير مقبول لدى Meta لهذا الرقم.', $i + 1), 422);
            // من ألغى الاشتراك والسلسلة متوقفة لا يُستأنف الإرسال إليه
            $en = wa_fresh(function () use ($z, $sid) { return wa_enrollments_all($z, $sid); }); $outs = wa_optouts(); $gone = 0;
            $un = wa_fresh(function () use ($z) { return wa_contacts_all($z, ['isSubscribed' => 'false', 'platform' => 'whatsapp'], 10000); }); $unIds = array_flip(array_map('wa_id', $un['rows']));
            if (!$en['complete'] || !$un['complete']) throw new ZernioException(t('تعذّرت قراءة كل المسجلين للتأكد ممن ألغوا الاشتراك، فلم تُشغّل السلسلة. أعد المحاولة بعد قليل.'), 503);
            foreach ($en['rows'] as $x) { $cid = wa_id($x['contactId'] ?? ''); if (!in_array((string)($x['status'] ?? ''), ['active', 'paused', 'pending'], true) || $cid === '') continue; if (isset($unIds[$cid]) || wa_opted_out((string)($x['platformIdentifier'] ?? ''), $outs)) { wa_unenroll($z, $sid, $cid); $gone++; } }
            wa_sequence_action($z, $sid, 'activate');
            log_activity('sequence.activate', $label);
            flash('success', t('السلسلة تعمل الآن.') . ($gone ? ' ' . t('أُزيل منها %s ألغوا الاشتراك.', $gone) : ''));
        } elseif ($action === 'pause') {
            wa_sequence_action($z, $sid, 'pause');
            log_activity('sequence.pause', $label);
            flash('success', t('أُوقفت السلسلة مؤقتًا. لن تُرسل رسائل حتى تشغّلها.'));
        } elseif ($action === 'enroll') {
            if (!wa_once_take()) throw new ZernioException(t('أُرسل طلب التسجيل هذا من قبل. راجع المسجلين أدناه.'), 409);
            foreach (['contacts', 'again'] as $jk) if (is_string($_POST[$jk . '_json'] ?? null)) $_POST[$jk] = (array)json_decode($_POST[$jk . '_json'], true);
            $ids = array_values(array_unique(array_filter(array_map('strval', array_filter((array)($_POST['contacts'] ?? []), 'is_string')), 'wa_valid_id')));
            if (!$ids) throw new ZernioException(t('اختر جهة اتصال واحدة على الأقل.'), 422);
            if (count($ids) > 1000) throw new ZernioException(t('سجّل 1000 جهة على الأكثر في المرة.'), 422);
            // قفل للسلسلة بين كل الموظفين: قراءة المسجلين والتسجيل عملية واحدة
            if (!wa_send_claim('seq:' . $sid)) throw new ZernioException(t('يُسجّل زميل جهات في هذه السلسلة الآن، أو لم يتأكد آخر تسجيل. راجع المسجلين ثم أعد المحاولة بعد قليل.'), 409);
            $seqLock = true;
            $en = wa_fresh(function () use ($z, $sid) { return wa_enrollments_all($z, $sid); });
            if (!$en['complete']) throw new ZernioException(t('تعذّرت قراءة كل المسجلين، فلم يُسجَّل أحد حتى لا تصل الرسائل مرتين.'), 503);
            [$was, $phones] = wa_seq_who($en['rows']); $again = array_flip(array_filter((array)($_POST['again'] ?? []), 'is_string')); $re = 0; // من أكمل أو خرج يُعاد باختيار صريح فقط
            $all = wa_fresh(function () use ($z) { return wa_contacts_all($z, ['isSubscribed' => 'true', 'platform' => 'whatsapp'], 10000); });
            $byId = []; foreach ($all['rows'] as $c) $byId[wa_id($c)] = $c;
            $outs = wa_optouts(); $go = []; $no = 0; $dup = 0; $picked = [];
            foreach ($ids as $cid) {
                $c = $byId[$cid] ?? null; if (!$c || !wa_can_message($c, $outs)) { $no++; continue; }
                $d = wa_digits(wa_contact_phone($c));
                $old = isset($was[$cid]) || ($d !== '' && isset($phones[$d])); if ($old && (!isset($again[$cid]) || !empty($was[$cid]) || ($d !== '' && !empty($phones[$d])))) { $dup++; continue; }
                if ($d !== '') $phones[$d] = true; if ($old) $re++; $go[] = $cid; $picked[] = $c;
            }
            if (!$go) throw new ZernioException(t('لم يُسجَّل أحد: %s سبق تسجيلهم أو تكرر رقمهم، و%s غير مشتركين.', $dup, $no), 422);
            $enr = true; $r = wa_enroll($z, $sid, $go); wa_send_release('seq:' . $sid); $seqLock = false; $ok = (int)($r['enrolled'] ?? count($go)); $held = max(0, count($go) - $ok - (int)($r['failed'] ?? 0));
            log_activity('sequence.enroll', $label . ' (' . $ok . ')');
            if ($ok) flash('success', $st === 'active' ? t('سُجّل %s، وتبدأ رسائلهم حسب المواعيد.', $ok) : t('سُجّل %s. لن تُرسل الرسائل حتى تشغّل السلسلة.', $ok));
            if ($held) flash('error', $re ? t('لم تقبل خدمة واتساب إعادة تسجيل %s لأنهم ما زالوا في سجل هذه السلسلة. أنشئ سلسلة جديدة لهم.', $held) : t('لم تقبل خدمة واتساب تسجيل %s.', $held));
            if ($dup + $no + (int)($r['failed'] ?? 0)) flash('error', t('لم يُسجَّل %s: سبق تسجيلهم أو غير مشتركين.', $dup + $no + (int)($r['failed'] ?? 0)));
            $mm = []; foreach ((array)($seq['steps'] ?? []) as $x) foreach ((array)($x['template']['variableMapping'] ?? []) as $m) if (is_array($m)) $mm[] = $m;
            if ($miss = wa_missing_fields($picked, $mm)) flash('error', t('%s من المسجلين ينقصهم حقل مستخدم في الرسائل، وقد لا تصل إليهم.', $miss));
        } elseif ($action === 'unenroll') {
            $cid = (string)($_POST['contact'] ?? ''); if (!wa_valid_id($cid)) throw new ZernioException(t('جهة الاتصال غير موجودة.'), 404);
            wa_unenroll($z, $sid, $cid);
            log_activity('sequence.unenroll', $label);
            flash('success', t('أُزيل من السلسلة، ولن تصله رسائلها التالية.'));
        } elseif ($action === 'delete') {
            if ($st === 'active') throw new ZernioException(t('أوقف السلسلة مؤقتًا أولًا ثم احذفها.'), 409);
            wa_delete_sequence($z, $sid);
            log_activity('sequence.delete', $label);
            flash('success', t('حُذفت السلسلة.'));
            redirect(url('sequences', ['wa' => $acc]));
        }
    } catch (ZernioException $ex) {
        if (!empty($seqLock) && (empty($enr) || wa_definite_fail($ex))) wa_send_release('seq:' . $sid); // انقطاع أثناء التسجيل: يبقى القفل دقائق حتى تظهر النتيجة
        flash('error', !wa_definite_fail($ex) && $ex->status !== 503 && in_array($action, ['enroll', 'activate'], true) ? t('انقطع الاتصال، وربما نُفّذ الطلب. راجع الحالة أدناه قبل أي محاولة أخرى.') : $ex->getMessage());
        if ($action === 'create') redirect(url('sequences', ['new' => 1, 'wa' => $acc]));
    }
    redirect($here);
}

$showNew = !empty($_GET['new']) && $canEdit;
$list = [];
$seq = null;
$enrollments = []; $enAll = true; $notFound = false;
$contacts = [];
$templates = [];
$old = $showNew ? (array)($_SESSION[$sqKey] ?? []) : [];
unset($_SESSION[$sqKey]);
if ($fx) {
    if ($id) { $seq = $fx['seq']; $enrollments = $fx['enrollments']; $contacts = $fx['contacts']; $templates = $fx['templates']; }
    elseif ($showNew) $templates = $fx['templates'];
    else $list = $fx['list'];
} elseif ($z && !$apiError && $acc) {
    try {
        if ($id) {
            $seq = wa_sequence($z, $id);
            if (!wa_owned($seq, $accounts)) { $seq = null; $notFound = true; }
            else {
                if (isset($_GET['part'])) wa_seq_part($z, $seq, $id, $acc, $canEdit);
                $tq = ['accountId' => wa_id($seq['accountId'] ?? '') ?: $acc];
                $z->prefetch([['/v1/sequences/' . rawurlencode($id) . '/enrollments', ['limit' => 100]], ['/v1/whatsapp/templates', $tq]]);
                $en = wa_enrollments($z, $id, 100); $enrollments = (array)($en['enrollments'] ?? []); $enAll = isset($en['pagination']['hasMore']) ? empty($en['pagination']['hasMore']) : count($enrollments) < 100;
                try { $templates = wa_templates($z, wa_id($seq['accountId'] ?? '') ?: $acc); } catch (ZernioException $ex) { $templates = []; }
            }
        } elseif ($showNew) {
            $templates = wa_templates($z, $acc, 'APPROVED');
        } else {
            $list = wa_pages(function ($l, $s) use ($z) { return wa_sequences($z, ['limit' => $l, 'skip' => $s ?: null]); }, 'sequences', 300, 50)['rows'];
            $list = array_values(array_filter($list, function ($x) use ($accounts, $acc) { $a = wa_id($x['accountId'] ?? ''); return wa_owned($x, $accounts) && ($a === '' || $a === $acc); }));
        }
    } catch (ZernioException $ex) {
        if ($id && $ex->status === 404) $notFound = true; else $apiError = $ex->getMessage();
    }
}

/** ما يُطلب بعد فتح السلسلة: en صفوف المسجلين، ct جهات للتسجيل، rc نسبة الوصول من كل المسجلين */
function wa_seq_part(Zernio $z, array $seq, string $id, string $acc, bool $canEdit): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); session_write_close(); @set_time_limit(60);
    $J = function (array $a) { exit(json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); };
    $part = (string)$_GET['part']; $q = is_string($_GET['q'] ?? null) ? mb_strtolower(mb_substr(trim($_GET['q']), 0, 80)) : ''; $dg = preg_replace('/\D/', '', strtr($q, array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range(0, 9)))); $num = ltrim($dg, '0') !== '' && !preg_match('/\p{L}/u', $q);
    $hit = function (string $name, string $ph) use ($q, $dg, $num) { return $num ? strpos(preg_replace('/\D/', '', $ph), ltrim($dg, '0')) !== false : mb_strpos(mb_strtolower($name), $q) !== false; };
    try {
        $steps = (array)($seq['steps'] ?? []);
        if ($part === 'rc') {
            $a = wa_enrollments_all($z, $id, 2000); $r = array_fill(0, count($steps), 0);
            foreach ($a['rows'] as $x) for ($i = 0; $i < min(count($steps), (int)($x['stepsSent'] ?? 0)); $i++) $r[$i]++;
            $n = max(1, count($a['rows'])); $J(['ok' => 1, 'r' => array_map(function ($v) use ($n) { return (int)round(100 * $v / $n); }, $r), 'm' => $a['complete'] ? t('نسبة الوصول محسوبة من كل المسجلين.') : t('نسبة الوصول محسوبة من أول %s مسجل فقط.', count($a['rows']))]);
        }
        if ($part === 'en') {
            $s = (string)($_GET['s'] ?? ''); if (!isset(wa_seq_states()[$s])) $s = ''; $skip = max(0, min(100000, (int)($_GET['skip'] ?? 0))); $api = in_array($s, ['active', 'completed', 'exited', 'paused'], true);
            if ($q === '' && ($s === '' || $api)) {
                $r = $z->request('GET', '/v1/sequences/' . rawurlencode($id) . '/enrollments', ['limit' => 100, 'skip' => $skip ?: null, 'status' => $s ?: null]); $rows = (array)($r['enrollments'] ?? []);
                $more = isset($r['pagination']['hasMore']) ? !empty($r['pagination']['hasMore']) : count($rows) >= 100;
                $J(['ok' => 1, 'h' => wa_seq_rows($rows, count($steps), $id, $acc, $canEdit), 'n' => count($rows), 'next' => $more && $rows ? $skip + 100 : 0]);
            }
            $a = wa_enrollments_all($z, $id, 5000);
            $rows = array_values(array_filter($a['rows'], function ($x) use ($s, $q, $hit) { return ($s === '' || (string)($x['status'] ?? '') === $s) && ($q === '' || $hit((string)($x['contactName'] ?? ''), (string)($x['platformIdentifier'] ?? ''))); })); $n = count($rows);
            $J(['ok' => 1, 'h' => wa_seq_rows(array_slice($rows, $skip, 100), count($steps), $id, $acc, $canEdit), 'n' => min(100, max(0, $n - $skip)), 'next' => $n > $skip + 100 ? $skip + 100 : 0, 'm' => $a['complete'] ? '' : t('بحثنا في أول %s مسجل فقط.', count($a['rows']))]);
        }
        if ($part === 'ct' && $canEdit) {
            $f = ['isSubscribed' => 'true', 'platform' => 'whatsapp'];
            if ($num) { $r = wa_contacts_all($z, $f, 5000); $rows = $r['rows']; $more = !$r['complete']; }
            else { $r = wa_contacts($z, $f + ['limit' => 200, 'skip' => 0, 'search' => $q !== '' ? $q : null]); $rows = (array)($r['contacts'] ?? []); $more = !empty($r['pagination']['hasMore']); }
            $a = wa_enrollments_all($z, $id, 5000); [$was, $ph] = wa_seq_who($a['rows']); $outs = wa_optouts(); $out = [];
            foreach ($rows as $c) {
                $p = (string)($c['displayIdentifier'] ?? $c['platformIdentifier'] ?? $c['phone'] ?? ''); $cid = wa_id($c); $d = wa_digits(wa_contact_phone($c));
                if ($num && !$hit('', $p) || !wa_can_message($c, $outs) || !empty($was[$cid]) || ($d !== '' && !empty($ph[$d]))) continue;
                $out[] = [$cid, (string)($c['name'] ?? ''), $p, isset($was[$cid]) || ($d !== '' && isset($ph[$d])) ? 1 : 0];
                if (count($out) >= 300) { $more = true; break; }
            }
            $J(['ok' => 1, 'c' => $out, 'more' => $more]);
        }
        http_response_code(400); $J(['m' => t('طلب غير معروف')]);
    } catch (ZernioException $ex) { http_response_code(502); $J(['m' => $ex->getMessage()]); }
}

function wa_seq_badge(string $s): string
{
    $m = ['draft' => [t('مسودة'), 'bg-ink-100 text-ink-700'], 'active' => [t('تعمل'), 'bg-lime-50 text-lime-700'], 'paused' => [t('متوقفة'), 'bg-amber-50 text-amber-700']];
    [$l, $c] = $m[$s] ?? [$s, 'bg-ink-100 text-ink-700'];
    return '<span class="inline-flex items-center gap-1 rounded-full text-xs px-2.5 py-0.5 ' . $c . '">' . ($s === 'active' ? '<span class="w-1.5 h-1.5 rounded-full bg-lime-500 animate-pulse"></span>' : '') . e($l) . '</span>';
}

render(t('السلاسل التلقائية'), 'sequences', function () use ($z, $fx, $accounts, $acc, $apiError, $id, $showNew, $list, $seq, $enrollments, $contacts, $templates, $canEdit, $enAll, $notFound, $old) {
    if (!$z && !$fx) { no_api_box(); return; }
    if ($apiError) { wa_error_state($apiError, url('sequences', array_filter(['id' => $id ?: null, 'new' => $showNew ? 1 : null, 'wa' => $acc]))); return; }
    if (!$acc) { wa_no_account_box(); return; }
    if ($id && ($notFound || !$seq)) { wa_state_box('search', t('هذه السلسلة غير موجودة'), t('ربما حُذفت، أو تخص رقمًا غير متاح لك.'), '<a class="btn-ghost" href="' . e(url('sequences', ['wa' => $acc])) . '">' . e(t('كل السلاسل')) . '</a>'); return; }
    $bodies = [];
    foreach ($templates as $tp) $bodies[($tp['name'] ?? '') . '|' . ($tp['language'] ?? '')] = (string)(wa_component($tp, 'body')['text'] ?? '');
    $pct = function ($a, $b) { return $b > 0 ? round($a / $b * 100) : 0; };

    /* ================= تفاصيل سلسلة ================= */
    if ($id && $seq) {
        $st = (string)($seq['status'] ?? '');
        $from = ''; $sa = wa_id($seq['accountId'] ?? ''); foreach ($accounts as $a) if ((string)$a['_id'] === $sa) $from = wa_account_label($a);
        $was = '<input type="hidden" name="was" value="' . e($st) . '"><input type="hidden" name="wa" value="' . e($acc) . '">';
        $steps = (array)($seq['steps'] ?? []);
        $tot = (int)($seq['totalEnrolled'] ?? 0); $done = (int)($seq['totalCompleted'] ?? 0); $exit = (int)($seq['totalExited'] ?? 0); $live = max(0, $tot - $done - $exit);
        // كام واحد وصل لكل خطوة (من المسجلين المعروضين)
        $reach = [];
        foreach ($steps as $i => $s) $reach[$i] = count(array_filter($enrollments, function ($e) use ($i) { return (int)($e['stepsSent'] ?? 0) > $i; }));
        $nE = max(1, count($enrollments));
        $stLabel = array_map(function ($x) { return $x[0]; }, wa_seq_states());
        ?>
        <?= wa_back(url('sequences', ['wa' => $acc]), t('كل السلاسل')) ?>
        <div class="card p-6 mt-3 mb-5">
          <div class="flex flex-wrap items-start gap-3">
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-2"><h2 class="text-xl font-bold text-ink-900"><?= e($seq['name'] ?? '') ?></h2><?= wa_seq_badge($st) ?></div>
              <?php if (!empty($seq['description'])): ?><p class="text-sm text-ink-500 mt-1"><?= e($seq['description']) ?></p><?php endif; ?>
              <?php if ($from !== ''): ?><p class="text-sm text-ink-500 mt-1"><?= e(t('من رقم: %s', $from)) ?></p><?php endif; ?>
              <div class="flex flex-wrap gap-2 mt-2 text-xs">
                <?php if (!empty($seq['exitOnReply'])): ?><span class="rounded-full bg-ink-50 px-2.5 py-1"><?= e(t('يخرج من يرد')) ?></span><?php endif; ?>
                <span class="rounded-full bg-ink-50 px-2.5 py-1"><?= e(t('يخرج من يلغي الاشتراك')) ?></span>
              </div>
            </div>
            <?php if ($canEdit): $wait = count(array_filter($enrollments, function ($x) { return in_array((string)($x['status'] ?? ''), ['active', 'paused', 'pending'], true); })); ?><div class="flex flex-wrap gap-2">
              <form method="post" data-no-ajax><?= csrf_field() ?><?= $was ?><input type="hidden" name="id" value="<?= e($id) ?>">
                <?php if ($st === 'active'): ?><button name="action" value="pause" class="btn-ghost"><?= e(t('إيقاف مؤقت')) ?></button>
                <?php else: ?><button name="action" value="activate" class="btn-primary" data-confirm="<?= e(t('تشغيل السلسلة؟ يبدأ الإرسال إلى %s مسجل حسب المواعيد، وتُحاسب على كل رسالة.', $wait)) ?>"><?= e(t('تشغيل')) ?></button><?php endif; ?>
              </form>
              <?php if ($st !== 'active'): ?><form method="post" data-no-ajax data-confirm="<?= e(t('حذف السلسلة «%s» وسجل المسجلين فيها نهائيًا؟', (string)($seq['name'] ?? ''))) ?>"><?= csrf_field() ?><?= $was ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($id) ?>"><button class="btn-danger-ghost"><?= e(t('حذف')) ?></button></form><?php endif; ?>
            </div><?php endif; ?>
          </div>

          <div class="mt-5"><?= wa_kpis([[$tot, t('سُجّلوا')], [$live, t('مستمرون')], [$done, t('أكملوا السلسلة')], [$exit, t('خرجوا (ردّوا أو ألغوا)')]]) ?></div>
          <?php if ($tot): ?>
          <div class="flex h-2 rounded-full overflow-hidden mt-3 bg-ink-100" title="<?= e(t('مستمرون، ثم أكملوا، ثم خرجوا')) ?>">
            <span class="msgx-g" style="width:<?= $pct($live, $tot) ?>%"></span><span class="bg-brand-600" style="width:<?= $pct($done, $tot) ?>%"></span><span class="bg-ink-400" style="width:<?= $pct($exit, $tot) ?>%"></span>
          </div>
          <?php endif; ?>

          <h3 class="font-semibold text-ink-900 mt-6 mb-3"><?= e(t('الخطوات')) ?></h3>
          <ol class="relative space-y-4 ps-2">
            <?php $cum = 0; foreach ($steps as $i => $s): $d = (int)($s['delayMinutes'] ?? 0); $cum += $d; $key = ($s['template']['name'] ?? '') . '|' . ($s['template']['language'] ?? ''); ?>
              <li class="relative flex gap-4">
                <?php if ($i < count($steps) - 1): ?><span class="absolute top-9 bottom-[-1rem] start-[1.05rem] w-0.5 bg-ink-200"></span><?php endif; ?>
                <span class="relative z-[1] w-9 h-9 rounded-full bg-brand-600 text-white flex items-center justify-center text-sm font-bold shrink-0"><?= $i + 1 ?></span>
                <div class="flex-1 min-w-0 rounded-xl border border-ink-200 p-3">
                  <div class="flex flex-wrap items-center gap-2 text-sm"><span class="font-medium text-ink-900"><?= e(wa_delay_label($d)) ?></span>
                    <span class="text-xs text-ink-400"><?= e(t('(من التسجيل: %s)', $cum ? wa_delay_label($cum) : t('فورًا'))) ?></span>
                    <span class="ms-auto text-xs text-ink-500"><span class="sq-rc"><?= e($enAll ? t('وصلت لـ %s%%', $pct($reach[$i] ?? 0, $nE)) : '…') ?></span></span></div>
                  <p class="sq-at text-xs text-ink-500 mt-1" data-m="<?= $cum ?>" hidden></p>
                  <div class="h-1 rounded-full bg-ink-100 mt-2 overflow-hidden"><div class="sq-rb h-full bg-brand-500" style="width:<?= $enAll ? $pct($reach[$i] ?? 0, $nE) : 0 ?>%"></div></div>
                  <div class="text-xs font-mono text-ink-500 mt-2" dir="ltr" style="text-align:start"><?= e($s['template']['name'] ?? '') ?></div>
                  <?php if (!empty($bodies[$key]) || !empty($s['message']['text'])): ?><div class="mt-2 max-w-md rounded-2xl rounded-ss-sm bg-lime-50 border border-lime-200 px-3 py-2 text-sm text-ink-800 whitespace-pre-line" dir="auto"><?= e($bodies[$key] ?? $s['message']['text']) ?></div><?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
          <p class="text-[11px] text-ink-500 mt-3" id="sq-rcn"><?= e($enAll ? t('نسبة الوصول محسوبة من كل المسجلين.') : t('نحسب نسبة الوصول...')) ?></p>
        </div>

        <div class="grid lg:grid-cols-2 gap-5">
          <div class="card overflow-hidden">
            <div class="p-4 border-b border-ink-100 flex flex-wrap items-center gap-2">
              <span class="font-semibold text-ink-900 me-auto"><?= e(t('المسجلين')) ?></span>
              <div id="en-chips" class="flex gap-1 text-xs">
                <?php foreach (['' => t('الكل'), 'active' => t('مستمر'), 'paused' => t('متوقف مؤقتًا'), 'completed' => t('أكمل السلسلة'), 'exited' => t('خرج')] + array_intersect_key($stLabel, $enAll ? array_flip(array_intersect(['pending', 'failed'], array_map(function ($x) { return (string)($x['status'] ?? ''); }, $enrollments))) : ['pending' => 1, 'failed' => 1]) as $k => $l): ?><button type="button" data-s="<?= $k ?>" aria-pressed="<?= $k === '' ? 'true' : 'false' ?>" class="whitespace-nowrap rounded-full px-2.5 py-1 <?= $k === '' ? 'bg-brand-600 text-white' : 'bg-ink-50 text-ink-700 hover:bg-ink-100' ?>"><?= e($l) ?></button><?php endforeach; ?>
              </div>
              <input type="search" id="en-q" class="input !mt-0 !py-1.5 text-sm w-full" placeholder="<?= e(t('ابحث بالاسم أو الرقم')) ?>" aria-label="<?= e(t('ابحث بالاسم أو الرقم')) ?>">
            </div>
            <div class="max-h-[28rem] overflow-y-auto">
            <?php if (!$enrollments): ?><p class="p-6 text-center text-sm text-ink-500"><?= e(t('لا يوجد مسجلون بعد.')) ?></p><?php endif; ?>
            <div id="en-rows"><?= wa_seq_rows($enrollments, count($steps), $id, $acc, $canEdit) ?></div>
            <p id="en-none" class="p-6 text-center text-sm text-ink-500" hidden><?= e(t('لا توجد نتائج')) ?></p>
            <p id="en-msg" class="px-4 py-2 text-center text-xs text-ink-500" role="status" hidden></p>
            <?php if (!$enAll): ?><div class="p-3 text-center"><button type="button" id="en-more" class="btn-ghost !text-sm"><?= e(t('عرض المزيد')) ?></button></div><?php endif; ?>
            </div>
          </div>
          <?php if ($canEdit): ?><form method="post" data-no-ajax class="card overflow-hidden" id="enroll"<?= $st === 'active' ? ' data-confirm="' . e(t('السلسلة تعمل: تسجيل هؤلاء يبدأ إرسال رسائل مدفوعة إليهم. هل تتابع؟')) . '" data-confirm-danger' : '' ?>>
            <?= csrf_field() ?><input type="hidden" name="action" value="enroll"><?= $was ?><?= wa_once_field() ?><input type="hidden" name="id" value="<?= e($id) ?>">
            <div class="p-4 border-b border-ink-100 space-y-2">
              <div class="flex items-center gap-2"><span class="font-semibold text-ink-900 me-auto"><?= e(t('تسجيل جهات اتصال')) ?></span><span id="enr-n" class="text-xs text-ink-500"></span></div>
              <div class="flex gap-2"><input type="search" id="enr-q" class="input !mt-0 !py-1.5 text-sm flex-1" placeholder="<?= e(t('ابحث بالاسم أو الرقم')) ?>" aria-label="<?= e(t('ابحث بالاسم أو الرقم')) ?>"><button type="button" id="enr-all" class="btn-ghost !py-1.5 text-xs"><?= e(t('تحديد الظاهر')) ?></button></div>
            </div>
            <div class="max-h-[24rem] overflow-y-auto p-2">
              <div id="enr-rows"></div>
              <p id="enr-msg" class="p-4 text-center text-sm text-ink-500" role="status"><?= e(t('نحمّل جهات الاتصال...')) ?></p>
            </div>
            <div class="p-4 border-t border-ink-100 space-y-2">
              <p class="text-xs text-ink-600" id="enr-more" hidden><?= e(t('توجد جهات أخرى. ابحث بالاسم أو الرقم للوصول إليها.')) ?></p>
              <p class="text-xs text-ink-600" id="enr-ag" hidden><?= e(t('من أكمل السلسلة أو خرج منها تصله رسائلها من أولها إذا اخترته.')) ?></p>
              <p class="text-xs text-amber-700" id="enr-night" role="status" hidden></p>
              <?php if ($st !== 'active'): ?><p class="text-xs text-amber-700"><?= e(t('السلسلة متوقفة. لن تُرسل رسائل حتى تشغّلها.')) ?></p><?php endif; ?>
              <button class="btn-primary w-full disabled:opacity-50" id="enr-go" disabled><?= e(t('تسجيل')) ?></button>
            </div>
          </form><?php endif; ?>
        </div>
        <script<?= csp_nz() ?>>window.SQX = <?= json_encode(['n' => t('اخترت %s'), 'go' => t('تسجيل %s'), 'url' => url('sequences', ['id' => $id, 'wa' => $acc]), 'all' => $enAll, 'rc' => t('وصلت لـ %s%%', '%s'), 'at' => wa_seq_at(), 'st' => $st,
          'l' => ['nn' => t('بلا اسم'), 'ag' => t('أكمل أو خرج من قبل'), 'no' => t('لا توجد جهات اتصال مشتركة لم تُسجَّل بعد.'), 'nr' => t('لا توجد نتائج'), 'load' => t('نحمّل جهات الاتصال...'), 'err' => t('تعذّر التحميل. أعد المحاولة.'), 're' => t('إعادة المحاولة')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
        <script src="assets/ui-sequences.js?v=<?= asset_v('assets/ui-sequences.js') ?>"></script>
        <?php
        return;
    }

    wa_account_picker($accounts, $acc, 'sequences');

    /* ================= سلسلة جديدة ================= */
    if ($showNew) {
        $opts = wa_template_options($templates);
        ?>
        <form method="post" data-no-ajax id="sq-new" class="grid lg:grid-cols-[minmax(0,1fr)_340px] gap-6 items-start">
          <?= csrf_field() ?><?= wa_once_field() ?><input type="hidden" name="action" value="create"><input type="hidden" name="wa" value="<?= e($acc) ?>">
          <div class="space-y-4 min-w-0">
            <div class="card p-5 space-y-4">
              <div class="flex items-center justify-between"><h2 class="font-bold text-lg text-ink-900"><?= e(t('سلسلة جديدة')) ?></h2><a class="btn-ghost" href="<?= e(url('sequences', ['wa' => $acc])) ?>"><?= e(t('إلغاء')) ?></a></div>
              <div class="grid sm:grid-cols-2 gap-4">
                <label class="block"><span class="label"><?= e(t('الاسم')) ?></span><input name="name" required maxlength="120" class="input" value="<?= e((string)($old['name'] ?? '')) ?>" placeholder="<?= e(t('مثال: ترحيب العملاء الجدد')) ?>"></label>
                <label class="block"><span class="label"><?= e(t('وصف (اختياري)')) ?></span><input name="description" maxlength="500" class="input" value="<?= e((string)($old['description'] ?? '')) ?>"></label>
              </div>
              <label class="flex items-center gap-3 cursor-pointer">
                <input type="checkbox" name="exitOnReply" value="1" <?= $old && empty($old['exitOnReply']) ? '' : 'checked' ?> class="peer sr-only">
                <span class="peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 relative w-10 h-6 shrink-0 rounded-full bg-ink-200 peer-checked:bg-brand-600 transition-colors after:content-[''] after:absolute after:top-1 after:start-1 after:w-4 after:h-4 after:rounded-full after:bg-white after:shadow after:transition-all peer-checked:after:start-5"></span>
                <span class="text-sm"><?= e(t('إيقاف السلسلة عمّن يرد على أي رسالة')) ?></span>
              </label>
              <?php if (!$templates): ?><p class="text-sm text-amber-700"><?= e(t('لا توجد قوالب مقبولة بعد.')) ?> <a class="link" href="<?= e(url('wa_templates', ['wa' => $acc, 'new' => 1])) ?>"><?= e(t('أنشئ قالبًا')) ?></a></p><?php endif; ?>
              <div class="flex flex-wrap items-center gap-1.5"><span class="text-xs text-ink-500"><?= e(t('مواعيد جاهزة:')) ?></span>
                <?php foreach (['0,1440,4320' => t('ترحيب: فورًا، ثم بعد يوم، ثم بعد 3 أيام'), '0,2880' => t('متابعة: فورًا، ثم بعد يومين'), '60,1440,10080' => t('بعد الطلب: ساعة، ثم يوم، ثم أسبوع')] as $k => $l): ?><button type="button" data-preset="<?= $k ?>" class="rounded-full border border-ink-200 px-3 py-1 text-xs hover:border-brand-400 hover:bg-brand-50"><?= e($l) ?></button><?php endforeach; ?>
              </div>
            </div>
            <div id="sq-steps" class="space-y-3">
            <?php for ($i = 0; $i < WA_SEQ_MAX_STEPS; $i++): $os = is_array($old['steps'][$i] ?? null) ? $old['steps'][$i] : []; $shown = $i === 0 || !empty($os['on']); $ou = (string)($os['unit'] ?? 'd'); ?>
              <div class="sq-step card p-4" data-wa-step data-i="<?= $i ?>" <?= $shown ? '' : 'style="display:none"' ?>>
                <input type="hidden" class="sq-on" name="steps[<?= $i ?>][on]" value="<?= $shown ? 1 : '' ?>">
                <div class="flex items-center gap-3 mb-3">
                  <span class="w-8 h-8 rounded-full bg-brand-600 text-white text-sm font-bold flex items-center justify-center"><?= $i + 1 ?></span>
                  <span class="font-semibold text-ink-900 flex-1"><?= e(t('خطوة %s', $i + 1)) ?></span>
                  <?php if ($i > 0): ?><button type="button" class="sq-rm w-8 h-8 rounded-lg text-ink-400 hover:bg-red-50 hover:text-red-600" aria-label="<?= e(t('حذف الخطوة %s', $i + 1)) ?>" title="<?= e(t('حذف الخطوة')) ?>">✕</button><?php endif; ?>
                </div>
                <div class="grid sm:grid-cols-[minmax(0,1fr)_auto] gap-2 items-center">
                  <select name="steps[<?= $i ?>][template]" class="input !mt-0 wa-tpl" aria-label="<?= e(t('قالب الخطوة %s', $i + 1)) ?>" <?= $i === 0 ? 'required' : '' ?>><?= $os ? wa_template_options($templates, (string)($os['template'] ?? '')) : $opts ?></select>
                  <div class="flex items-center gap-2"><span class="text-xs text-ink-500 whitespace-nowrap"><?= e($i === 0 ? t('بعد التسجيل بـ') : t('بعد السابقة بـ')) ?></span>
                    <input type="number" min="0" max="525600" inputmode="numeric" aria-label="<?= e(t('المدة')) ?>" name="steps[<?= $i ?>][delay]" value="<?= (int)($os['delay'] ?? ($i === 0 ? 0 : 1)) ?>" class="sq-d input !mt-0 !w-20">
                    <select name="steps[<?= $i ?>][unit]" class="sq-u input !mt-0 !w-auto" aria-label="<?= e(t('وحدة المدة')) ?>"><?php foreach (['m' => t('دقائق'), 'h' => t('ساعات'), 'd' => t('أيام')] as $k => $l): ?><option value="<?= $k ?>" <?= $ou === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
                </div>
                <?= wa_mapping_fields('steps[' . $i . '][map]', WA_MAX_VARS, (array)($os['map'] ?? [])) ?>
              </div>
            <?php endfor; ?>
            </div>
            <button type="button" id="sq-add" class="w-full rounded-2xl border-2 border-dashed border-ink-200 hover:border-brand-400 hover:bg-brand-50 text-brand-700 py-3 text-sm font-medium transition"><?= e(t('إضافة خطوة')) ?> <span class="text-ink-400 font-normal">(<?= e(t('حتى %s', WA_SEQ_MAX_STEPS)) ?>)</span></button>
          </div>
          <aside class="lg:sticky lg:top-4 card p-5">
            <div class="font-bold text-ink-900 mb-1"><?= e(t('كما ستصل إلى العميل')) ?></div>
            <p class="text-[11px] text-ink-500 mb-4"><?= e(t('من لحظة تسجيله في السلسلة')) ?></p>
            <div id="sq-tl" class="rounded-2xl p-3 space-y-2 min-h-[8rem]"></div>
            <p id="sq-night" class="text-xs text-amber-700 mt-3" role="status" hidden></p>
            <div id="sq-total" class="text-xs text-ink-500 mt-3"></div>
            <button class="btn-primary w-full mt-4"><?= e(t('حفظ السلسلة مسودة')) ?></button>
            <p class="text-[11px] text-ink-400 mt-2"><?= e(t('لا يُرسل شيء حتى تسجّل جهات الاتصال وتشغّل السلسلة.')) ?></p>
          </aside>
        </form>
        <?= wa_mapping_script() ?>
        <script<?= csp_nz() ?>>window.SQX = <?= json_encode(['new' => true, 'and' => t(' و'), 'max' => WA_SEQ_MAX_STEPS, 'at' => wa_seq_at(), 'u' => ['m' => [t('دقيقة واحدة'), t('دقيقتين'), t('%s دقائق'), t('%s دقيقة')], 'h' => [t('ساعة واحدة'), t('ساعتين'), t('%s ساعات'), t('%s ساعة')], 'd' => [t('يوم واحد'), t('يومين'), t('%s أيام'), t('%s يومًا')]], 's' => ['now' => t('فورًا'), 'after' => t('بعد %s'), 'day' => t('يوم %s'), 'pick' => t('اختر قالبًا'), 'total' => t('عدد الخطوات: %s، والمدة: %s'), 'empty' => t('اختر قالبًا للخطوة الأولى لتظهر المعاينة.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
        <script src="assets/ui-sequences.js?v=<?= asset_v('assets/ui-sequences.js') ?>"></script>
        <?php
        return;
    }

    /* ================= القايمة ================= */
    $act = count(array_filter($list, function ($s) { return ($s['status'] ?? '') === 'active'; }));
    $totE = array_sum(array_map(function ($s) { return (int)($s['totalEnrolled'] ?? 0); }, $list));
    $totC = array_sum(array_map(function ($s) { return (int)($s['totalCompleted'] ?? 0); }, $list));
    ?>
    <?php $newBtn = $canEdit ? '<a href="' . e(url('sequences', ['new' => 1, 'wa' => $acc])) . '" class="btn-primary">' . ui_icon('plus', 'w-4 h-4') . e(t('سلسلة جديدة')) . '</a>' : ''; ?>
    <div class="ui-head"><div><p><?= e(t('رسائل واتساب تُرسل وحدها على مراحل إلى كل من تسجّله.')) ?></p></div><?php pa_start(); ?><?= $newBtn ?><?php pa_end(); ?></div>
    <?php if ($list): ?><?= wa_kpis([[count($list), t('السلاسل')], [$act, t('تعمل الآن')], [$totE, t('إجمالي المسجلين')], [$pct($totC, $totE) . '%', t('أكملوا السلسلة')]]) ?>
    <?php else: wa_state_box('timer', t('لا توجد سلاسل بعد'), t('ابدأ بسلسلة ترحيب: رسالة فورية، ثم تذكير بعد يوم، ثم عرض بعد 3 أيام.'), $newBtn); endif; ?>
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
      <?php foreach ($list as $s): $tot = (int)($s['totalEnrolled'] ?? 0); $done = (int)($s['totalCompleted'] ?? 0); $exit = (int)($s['totalExited'] ?? 0); $live = max(0, $tot - $done - $exit); ?>
        <a href="<?= e(url('sequences', ['id' => wa_id($s['id'] ?? $s['_id'] ?? ''), 'wa' => $acc])) ?>" class="card p-5 hover:shadow-md hover:border-brand-300 transition block">
          <div class="flex items-start gap-2 mb-3"><span class="font-bold text-ink-900 flex-1"><?= e($s['name'] ?? '') ?></span><?= wa_seq_badge((string)($s['status'] ?? '')) ?></div>
          <div class="flex items-center gap-1 mb-3"><?php for ($k = 0; $k < min(8, (int)($s['stepsCount'] ?? 0)); $k++): ?><span class="w-6 h-6 rounded-full bg-brand-50 text-brand-700 text-[10px] font-bold flex items-center justify-center"><?= $k + 1 ?></span><?php if ($k < min(8, (int)$s['stepsCount']) - 1): ?><span class="w-3 h-0.5 bg-brand-200"></span><?php endif; ?><?php endfor; ?>
            <span class="text-xs text-ink-500 ms-2 font-mono truncate" dir="ltr"><?= e($s['messagePreview'] ?? '') ?></span></div>
          <div class="flex h-1.5 rounded-full overflow-hidden bg-ink-100"><span class="msgx-g" style="width:<?= $pct($live, $tot) ?>%"></span><span class="bg-brand-600" style="width:<?= $pct($done, $tot) ?>%"></span><span class="bg-ink-400" style="width:<?= $pct($exit, $tot) ?>%"></span></div>
          <div class="flex justify-between text-xs text-ink-500 mt-2"><span><?= e(t('المسجلون: %s', $tot)) ?></span><span><?= e(t('أكملوا %s%%', $pct($done, $tot))) ?></span></div>
        </a>
      <?php endforeach; ?>
    </div>
    <?php
});
