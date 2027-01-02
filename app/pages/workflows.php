<?php
$err = null;
$z = zernio_or_null($err);
$viewId = (string)($_GET['id'] ?? '');
$isNew = !empty($_GET['new']);
$wid0 = (int)ws('id');

/** المتغيرات التي يستبدلها المزوّد؛ غيرها يصل إلى العميل كما هو */
function wf_bad_vars(string $text): array
{
    preg_match_all('/\{\{\s*([^{}]*?)\s*\}\}/u', $text, $m);
    return array_values(array_unique(array_filter($m[1], function ($v) { return $v !== 'contact.name'; })));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? ''); $id = (string)($_POST['id'] ?? ''); $json = in_array($action, ['toggle_json', 'overlap'], true); $home = url('workflows');
    $J = function (array $d, int $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
    $fail = function (string $m, ?string $to = null, int $code = 422) use ($json, $J, $home) { if ($json) $J(['ok' => false, 'error' => $m], $code); flash('error', $m); redirect($to ?? $home); };
    if (!can('automations.manage')) $fail(t('ليست لديك صلاحية إدارة الردود التلقائية.'), null, 403);
    if (!$z) $fail(t('اربط حساب النشر من صفحة التكاملات أولًا.'));
    $back = $action === 'create' ? url('workflows', ['new' => 1]) : ($id !== '' ? url('workflows', ['id' => $id]) : $home);
    try {
        if ($action === 'overlap') { // قراءة فقط
            $ac = (string)($_POST['account_id'] ?? ''); if (!acr_acc_ok($ac)) $J(['ok' => true, 'ask' => '']);
            $J(['ok' => true, 'ask' => acr_overlap_ask(acr_overlaps($wid0, $z, $ac, acr_keywords((string)($_POST['keywords'] ?? '')), (string)($_POST['match_type'] ?? 'contains'), !empty($_POST['stop_old']) ? [(string)($_POST['stop_from'] ?? '')] : []))]);
        }
        $name = $id;
        if ($id !== '') {
            $cur = ip_workflow($z, $id); if (!$cur) $fail(t('هذا الرد التلقائي لم يعد موجودًا.'), $home, 404);
            if (!acr_item_ok($z, $cur)) $fail(t('هذا الحساب غير متاح لك. اطلب الصلاحية من مدير الشركة.'), $home, 403);
            $name = (string)($cur['name'] ?? $id);
        }
        if ($json && $id !== '') {
            $on = ($_POST['on'] ?? '') === '1';
            if ($on && empty($_POST['force'])) { // رد آخر يعمل على الرسائل نفسها؟ يُسأل المستخدم قبل التشغيل
                $w0 = ip_workflow($z, $id); $t0 = null; foreach ((array)($w0['nodes'] ?? []) as $x) if (($x['type'] ?? '') === 'trigger') { $t0 = (array)($x['config'] ?? []); break; }
                if ($t0 !== null && ($t0['triggerType'] ?? 'inbound_message') === 'inbound_message' && ($ask = acr_overlap_ask(acr_overlaps($wid0, $z, acr_item_acc($w0), (array)($t0['keywords'] ?? []), (string)($t0['matchType'] ?? 'contains'), [$id]))) !== '') $J(['ok' => false, 'ask' => $ask]);
            }
            $r = ip_workflow_action($z, $id, $on ? 'activate' : 'pause');
            $name = (string)($r['workflow']['name'] ?? $name); $now = (string)($r['workflow']['status'] ?? '');
            log_activity('workflow.' . ($on ? 'activate' : 'pause'), $name);
            $J(['ok' => true, 'on' => $on, 'status' => in_array($now, ['active', 'paused', 'draft'], true) ? $now : ($on ? 'active' : 'paused')]);
        }
        if ($action === 'delete' && $id !== '') {
            ip_delete_workflow($z, $id); log_activity('workflow.delete', $name);
            flash('success', t('تم حذف المحادثة التلقائية.')); redirect($home);
        }
        if ($action === 'create') {
            $accountId = (string)($_POST['account_id'] ?? ''); $account = null;
            foreach (ip_accounts($z, ip_workflow_platforms()) as $a) if ((string)$a['_id'] === $accountId && acr_acc_ok($accountId)) $account = $a;
            $name = trim((string)($_POST['name'] ?? '')); $text = trim(preg_replace('/(?<!\{)\{\s*(?:name|الاسم)\s*\}(?!\})|\{\{\s*(?:name|الاسم)\s*\}\}/iu', '{{contact.name}}', (string)($_POST['text'] ?? ''))); // {name} معتمد في الحملات: يُحوّل إلى ما يفهمه المزوّد
            $match = ($_POST['match_type'] ?? '') === 'exact' ? 'exact' : 'contains';
            if (!$account) $fail(t('اختر الحساب.'), $back);
            if ($name === '' || $text === '') $fail(t('الاسم ونص الرسالة مطلوبان.'), $back);
            if (mb_strlen($name) > 100) $fail(t('الاسم أطول من 100 حرف.'), $back);
            if (mb_strlen($text) > 1000) $fail(t('نص الرسالة أطول من 1000 حرف.'), $back);
            if ($bad = wf_bad_vars($text)) $fail(t('هذا المتغير غير مدعوم وسيصل إلى العميل كما هو: %s', '{{' . implode('}}، {{', $bad) . '}}'), $back);
            $profileId = is_string($account['profileId'] ?? null) ? $account['profileId'] : (string)($account['profileId']['_id'] ?? '');
            $r = []; $mk = 'wf:' . $accountId . ':' . md5(json_encode([$name, $text, $match, acr_keywords((string)($_POST['keywords'] ?? ''))], JSON_UNESCAPED_UNICODE));
            $had = function () use ($z, $name, $accountId) { foreach (ip_workflows($z) as $w) if ((string)($w['name'] ?? '') === $name && acr_item_acc($w) === $accountId) return true; return false; };
            $rs = mo_send($mk, function () use (&$r, $z, $profileId, $account, $name, $match, $text) { $r = $z->request('POST', '/v1/workflows', [], ip_simple_workflow_body($profileId !== '' ? $profileId : current_profile_id($z), $account, $name, 'inbound_message', acr_keywords((string)($_POST['keywords'] ?? '')), $match, $text)); }, 120, $had);
            if ($rs === 'busy') $fail(t('تُنشأ هذه المحادثة الآن. انتظر لحظات ثم راجع القائمة.'), $home, 409);
            if ($rs === 'dup') { flash('info', t('أُنشئت هذه المحادثة من قبل، فلم تُنشأ مرة أخرى. راجع حالتها في القائمة.')); redirect($home); }
            if ($rs === 'unsure') $fail(t('انقطع الاتصال، وربما حُفظت المحادثة. راجع القائمة قبل إعادة المحاولة.'), $back, 504);
            $newId = (string)($r['workflow']['id'] ?? $r['workflow']['_id'] ?? ''); $to = $newId !== '' ? url('workflows', ['id' => $newId]) : $home;
            log_activity('workflow.create', $name);
            if (!empty($_POST['run']) && $newId !== '') {
                try { ip_workflow_action($z, $newId, 'activate'); log_activity('workflow.activate', $name); $msg = t('تم إنشاء المحادثة التلقائية وتشغيلها.');
                    $of = (string)($_POST['stop_from'] ?? '');
                    if ($of !== '' && !empty($_POST['stop_old'])) try { // تعديل = نسخة جديدة والأصل يتوقف، حتى لا يصل ردان
                        $o = ip_workflow($z, $of); if ($o && acr_item_ok($z, $o) && ($o['status'] ?? '') === 'active') { ip_workflow_action($z, $of, 'pause'); log_activity('workflow.pause', (string)($o['name'] ?? $of)); $msg .= ' ' . t('وأُوقف الأصل: «%s».', (string)($o['name'] ?? '')); }
                    } catch (ZernioException $ex) { $msg .= ' ' . t('لكن تعذّر إيقاف الأصل، فأوقفه من القائمة حتى لا يصل ردان.'); }
                    flash('success', $msg); }
                catch (ZernioException $ex) { flash('info', t('حُفظت المحادثة التلقائية مسودةً، لكن تعذّر تشغيلها. %s', acr_error_text($ex))); } // حُفظت: لا نعرضها خطأً حتى لا تُنشأ مرتين
                redirect($to);
            }
            flash('success', t('حُفظت المحادثة التلقائية مسودةً. اضغط «تشغيل» لتبدأ العمل.')); redirect($to);
        }
        $fail(t('إجراء غير معروف.'), $home, 400);
    } catch (ZernioException $ex) { $fail(acr_error_text($ex), $back, 502); }
}

$list = []; $cms = []; $wf = null; $runs = []; $runsErr = ''; $accounts = []; $apiErrors = []; $missing = false; $copy = null;
$fixture = getenv('WORKFLOWS_FIXTURE'); // بيئة الاختبار فقط
if ($z) {
    $fromId = $isNew ? (string)($_GET['from'] ?? '') : '';
    if ($fixture && is_file($fixture)) {
        $fx = json_decode((string)file_get_contents($fixture), true) ?: [];
        $list = $fx['workflows'] ?? []; $accounts = $fx['accounts'] ?? []; $cms = $fx['automations'] ?? []; if (!empty($fx['error'])) $apiErrors[] = (string)$fx['error'];
        foreach ($list as $it) { if (($it['id'] ?? '') === $viewId) { $wf = $it; $runs = $it['runs'] ?? []; } if ($fromId !== '' && ($it['id'] ?? '') === $fromId) $copy = $it; }
    } else {
        try { $list = ip_workflows($z, null); } catch (ZernioException $ex) { $apiErrors[] = acr_error_text($ex); }
        try { $cms = ip_automations($z); } catch (ZernioException $ex) { $apiErrors[] = acr_error_text($ex); }
        if ($viewId !== '') {
            try { $wf = ip_workflow($z, $viewId) ?: null; if ($wf && !acr_item_ok($z, $wf)) $wf = null; } catch (ZernioException $ex) { if ((int)$ex->status !== 404) $apiErrors[] = acr_error_text($ex); }
            if ($wf) try { $runs = ip_workflow_runs($z, $viewId)['executions'] ?? []; } catch (ZernioException $ex) { $runsErr = acr_error_text($ex); }
        }
        if ($isNew) {
            try { $accounts = ip_accounts($z, ip_workflow_platforms()); } catch (ZernioException $ex) { $apiErrors[] = acr_error_text($ex); }
            if ($fromId !== '') try { $copy = ip_workflow($z, $fromId) ?: null; if ($copy && !acr_item_ok($z, $copy)) $copy = null; } catch (ZernioException $ex) { $apiErrors[] = acr_error_text($ex); }
        }
    }
    foreach (acr_all($wid0) as $r0) $cms[] = acr_as_item($r0); // القواعد المحفوظة لدينا: القائمة نفسها في الصفحتين
    $ok = function ($i) { return acr_acc_ok(acr_item_acc((array)$i)); };
    $list = array_values(array_filter($list, $ok)); $cms = array_values(array_filter($cms, $ok));
    $accounts = array_values(array_filter($accounts, function ($a) { return acr_acc_ok((string)($a['_id'] ?? '')); }));
    if ($wf && !$ok($wf)) { $wf = null; $runs = []; } if ($copy && !$ok($copy)) $copy = null;
    $missing = $viewId !== '' && !$wf;
}

/** مدة الانتظار بصيغة مقروءة */
function wf_duration(array $c): string
{
    $d = (float)($c['duration'] ?? $c['seconds'] ?? $c['delaySeconds'] ?? $c['amount'] ?? 0); $u = strtolower((string)($c['unit'] ?? ''));
    if (strncmp($u, 'min', 3) === 0) $d *= 60; elseif (strncmp($u, 'hour', 4) === 0) $d *= 3600; elseif (strncmp($u, 'day', 3) === 0) $d *= 86400;
    if ($d <= 0) return t('مدة محددة في لوحة التكامل');
    foreach ([86400 => t('يوم'), 3600 => t('ساعة'), 60 => t('دقيقة')] as $s => $l) if ($d >= $s) return rtrim(rtrim(number_format($d / $s, 1), '0'), '.') . ' ' . $l;
    return (int)$d . ' ' . t('ثانية');
}

function wf_node_label(string $type): string
{
    return ['trigger' => t('يبدأ عندما'), 'send_message' => t('يرسل رسالة'), 'delay' => t('ينتظر'), 'wait' => t('ينتظر'), 'wait_for_reply' => t('ينتظر رد العميل'), 'condition' => t('شرط'), 'branch' => t('شرط'), 'webhook' => t('يرسل البيانات إلى نظام آخر'), 'http_request' => t('يرسل البيانات إلى نظام آخر'),
        'add_tag' => t('يضيف وسمًا'), 'remove_tag' => t('يزيل وسمًا'), 'handoff' => t('يحوّل إلى الفريق'), 'assign' => t('يحوّل إلى الفريق'), 'end' => t('النهاية')][$type] ?? t('خطوة مخصصة');
}

/** وصف الخطوة بكلام مفهوم؛ وما لا نعرفه نقول إنه من لوحة التكامل بدل عرض بيانات خام */
function wf_node_summary(array $n): string
{
    $c = (array)($n['config'] ?? []); $str = function ($v): string { return is_scalar($v) ? trim((string)$v) : ''; };
    switch ($n['type'] ?? '') {
        case 'trigger':
            $tt = (string)($c['triggerType'] ?? 'inbound_message'); $src = $tt === 'comment' ? (array)($c['comment'] ?? []) : $c; $kw = array_filter(array_map($str, (array)($src['keywords'] ?? [])));
            $types = ['inbound_message' => t('تصل رسالة خاصة'), 'comment' => t('يُكتب تعليق'), 'api_call' => t('يطلبه نظام آخر'), 'referral' => t('يأتي العميل من إعلان أو رابط'), 'story_mention' => t('يُذكر الحساب في قصة'), 'reaction' => t('يتفاعل العميل'), 'whatsapp_event' => t('تتغير حالة رسالة واتساب')];
            $o = $types[$tt] ?? t('يقع حدث محدد في لوحة التكامل');
            if ($kw) return $o . "\n" . (($src['matchType'] ?? '') === 'exact' ? t('النص يطابق: %s', implode('، ', $kw)) : t('النص يحتوي: %s', implode('، ', $kw)));
            return $o . ($tt === 'inbound_message' ? ' · ' . t('أي رسالة') : ($tt === 'comment' ? ' · ' . t('أي تعليق') : ''));
        case 'send_message':
            $x = $str($c['text'] ?? ''); if ($x !== '') return $x;
            if (($x = $str($c['template']['name'] ?? '')) !== '') return t('قالب واتساب: %s', $x);
            return ['image' => t('صورة'), 'video' => t('فيديو'), 'audio' => t('مقطع صوتي'), 'file' => t('ملف'), 'interactive' => t('رسالة بأزرار')][$str($c['messageType'] ?? '')] ?? t('محتوى محدد في لوحة التكامل');
        case 'delay': case 'wait': return wf_duration($c);
        case 'condition': case 'branch':
            $p = array_filter([$str($c['field'] ?? $c['variable'] ?? ''), $str($c['operator'] ?? ''), $str($c['value'] ?? '')], 'strlen');
            return $p ? implode(' ', $p) : t('شرط محدد في لوحة التكامل');
        case 'add_tag': case 'remove_tag': return $str($c['tag'] ?? $c['name'] ?? '');
        default: return $str($n['label'] ?? '') !== '' ? $str($n['label']) : t('إعداداتها في لوحة التكامل');
    }
}

/** الخطوات شجرةً: كل مخرج من الشرط فرع مستقل؛ وما زاره الرسم مرة لا يتكرر */
function wf_tree(array $wf): array
{
    $nodes = []; foreach ((array)($wf['nodes'] ?? []) as $n) $nodes[(string)($n['id'] ?? '')] = (array)$n;
    $next = []; foreach ((array)($wf['edges'] ?? []) as $e) $next[(string)($e['source'] ?? '')][] = [(string)($e['target'] ?? ''), trim((string)($e['label'] ?? $e['sourceHandle'] ?? $e['condition']['label'] ?? ''))];
    $start = (string)($wf['entryNodeId'] ?? ''); if (!isset($nodes[$start])) $start = (string)array_key_first($nodes);
    $seen = [];
    $walk = function (string $id) use (&$walk, &$seen, $nodes, $next): array {
        $line = [];
        while ($id !== '' && isset($nodes[$id])) {
            if (isset($seen[$id])) { $line[] = ['back' => (string)(wf_node_label((string)($nodes[$id]['type'] ?? '')))]; break; }
            $seen[$id] = 1; $out = $next[$id] ?? []; $step = ['node' => $nodes[$id], 'branches' => []];
            if (count($out) > 1) { foreach ($out as $i => [$t, $l]) $step['branches'][] = [in_array(strtolower($l), ['true', 'yes'], true) ? t('إذا تحقق الشرط') : (in_array(strtolower($l), ['false', 'no', 'else'], true) ? t('إذا لم يتحقق الشرط') : ($l !== '' ? $l : t('المسار %s', $i + 1))), $walk($t)]; $line[] = $step; break; }
            $line[] = $step; $id = $out[0][0] ?? '';
        }
        return $line;
    };
    $tree = $nodes ? $walk($start) : []; $rest = [];
    foreach ($nodes as $id => $n) if (!isset($seen[$id])) $rest[] = ['node' => $n, 'branches' => []];
    return [$tree, $rest];
}

function wf_steps_html(array $steps): string
{
    $ico = ['trigger' => 'zap', 'send_message' => 'chat', 'delay' => 'clock', 'wait' => 'clock', 'wait_for_reply' => 'clock']; $h = '<ol>';
    foreach ($steps as $i => $s) {
        $h .= '<li>' . ($i ? '<div class="wf-link" aria-hidden="true"></div>' : '');
        if (isset($s['back'])) { $h .= '<p class="text-xs text-ink-500 text-center">' . e(t('يعود إلى خطوة سابقة: %s', $s['back'])) . '</p></li>'; continue; }
        $tp = (string)($s['node']['type'] ?? '');
        $tx = preg_replace('/\{\{\s*contact\.name\s*\}\}/', '<span class="wf-var">' . e(t('اسم العميل')) . '</span>', e(wf_node_summary($s['node'])));
        $h .= '<div class="rounded-2xl border ' . ($tp === 'trigger' ? 'border-brand-300 bg-brand-50' : 'border-ink-200 bg-white') . ' p-4"><div class="flex items-center gap-2.5"><span class="w-8 h-8 rounded-xl bg-ink-100 text-ink-600 flex items-center justify-center shrink-0" aria-hidden="true">' . ui_icon($ico[$tp] ?? 'puzzle', 'w-4 h-4') . '</span><b class="text-sm text-ink-900">' . e(wf_node_label($tp)) . '</b></div>'
            . '<p class="text-sm text-ink-700 mt-2.5 whitespace-pre-wrap break-words" dir="auto">' . $tx . '</p></div>';
        foreach ($s['branches'] as [$l, $sub]) $h .= '<div class="wf-br"><p dir="auto">' . e($l) . '</p>' . ($sub ? wf_steps_html($sub) : '<span class="text-xs text-ink-500">' . e(t('ينتهي هنا')) . '</span>') . '</div>';
        $h .= '</li>';
    }
    return $h . '</ol>';
}

/** محادثة بسيطة (رسالة خاصة ثم رد نصي) يمكن نسخها إلى نموذج الإنشاء */
function wf_simple(?array $wf): ?array
{
    $n = array_values((array)($wf['nodes'] ?? [])); if (count($n) !== 2) return null;
    $t = null; $m = null; foreach ($n as $x) { if (($x['type'] ?? '') === 'trigger') $t = (array)($x['config'] ?? []); if (($x['type'] ?? '') === 'send_message') $m = (array)($x['config'] ?? []); }
    if ($t === null || $m === null || ($t['triggerType'] ?? 'inbound_message') !== 'inbound_message' || !is_string($m['text'] ?? null) || $m['text'] === '') return null;
    return ['name' => (string)($wf['name'] ?? ''), 'acc' => acr_item_acc($wf), 'kw' => implode(', ', array_map('strval', (array)($t['keywords'] ?? []))), 'match' => ($t['matchType'] ?? '') === 'exact' ? 'exact' : 'contains', 'text' => $m['text']];
}

render(t('المحادثات التلقائية'), 'workflows', function () use ($z, $list, $cms, $wf, $runs, $runsErr, $accounts, $isNew, $viewId, $apiErrors, $missing, $copy) {
    if (!$z) { no_api_box(); return; }
    $rows = array_merge(array_map(function ($w) use ($viewId) { return au_row_flow((array)$w, $viewId); }, $list), array_map(function ($i) { return au_row_rule((array)$i); }, $cms));
    $total = count($rows); $c = array_count_values(array_column($rows, 'st')) + ['active' => 0, 'paused' => 0, 'draft' => 0]; $msg = array_count_values(array_column($rows, 'kind'))['msg'] ?? 0;
    $viewing = !$isNew && $viewId !== '' && $wf; $open = $isNew || $viewing; $newUrl = url('workflows', ['new' => 1]); $old = wf_simple($copy) ?? ['name' => '', 'acc' => '', 'kw' => '', 'match' => 'contains', 'text' => ''];
    if ($old['name'] !== '') $old['name'] = mb_substr(t('نسخة من %s', $old['name']), 0, 100);
    $newBtn = '<a href="' . e($newUrl) . '" class="btn-primary">' . ui_icon('plus', 'w-4 h-4') . e(t('محادثة تلقائية جديدة')) . '</a>';
    $step = function (int $n, string $l) { return '<div class="flex items-center gap-2"><span class="au-step" aria-hidden="true">' . $n . '</span><h3 class="text-sm font-semibold text-ink-900">' . e($l) . '</h3></div>'; };
    $backLink = '<a href="' . e(url('workflows')) . '" class="lg:hidden p-2 -ms-2 rounded-lg hover:bg-ink-100" aria-label="' . e(t('العودة إلى القائمة')) . '"><svg class="w-5 h-5 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg></a>';
    ?>
    <div class="ui-head">
      <div><p><?= e(t('محادثات تبدأ تلقائيًا عندما يرسل العميل رسالة خاصة، ومعها كل الردود على التعليقات في قائمة واحدة.')) ?></p></div>
      <?php if ($rows || $open || $apiErrors): ?><div class="<?= $open ? 'hidden lg:flex' : 'flex' ?> flex-wrap gap-2"><?= $newBtn ?><a href="<?= e(url('automations', ['new' => 1])) ?>" class="btn-ghost"><?= e(t('رد تلقائي على التعليقات')) ?></a></div><?php endif; ?>
    </div>
    <?php foreach (array_unique($apiErrors) as $er): ?><div class="mb-4"><?= au_state('alert', t('تعذّر تحميل جزء من الردود التلقائية'), $er, '<a class="btn-ghost" href="' . e(url('workflows', $viewId !== '' ? ['id' => $viewId] : [])) . '">' . e(t('إعادة المحاولة')) . '</a>', true) ?></div><?php endforeach; ?>
    <?php if ($missing && !$apiErrors): ?><div class="mb-4"><?= au_state('search', t('هذه المحادثة التلقائية غير موجودة'), t('ربما حُذفت، أو أن حسابها غير متاح لك. اختر من القائمة.'), '<a class="btn-ghost" href="' . e(url('workflows')) . '">' . e(t('كل الردود التلقائية')) . '</a>') ?></div><?php endif; ?>
    <?php if (!$open && $rows): ?><?= au_kpis([[$total, t('ردود تلقائية')], [$c['active'], t('تعمل الآن')], [$c['draft'], t('مسودات')], [(int)array_sum(array_column($rows, 'runs')), t('مرات التشغيل')]]) ?><?php endif; ?>
    <?php if ($rows): ?><div class="<?= $open ? 'hidden lg:block' : '' ?>"><?= au_kind_tabs($total - $msg, $msg) ?><?= au_toolbar(['all' => [t('الكل'), $total], 'active' => [t('تعمل'), $c['active']], 'paused' => [t('متوقفة'), $c['paused']], 'draft' => [t('مسودات'), $c['draft']]]) ?></div><?php endif; ?>

    <?php if (!$rows && !$open): if (!$apiErrors): ?>
      <div class="card p-6 sm:p-8" id="wf">
        <?= au_state('chat', t('لا توجد محادثات تلقائية بعد'), t('مثال: عندما يرسل العميل كلمة «مرحبًا»، يصله رد ترحيب تلقائي.'), $newBtn . '<a href="' . e(url('automations', ['new' => 1])) . '" class="btn-ghost">' . e(t('رد تلقائي على التعليقات')) . '</a>') ?>
        <h2 class="text-sm font-semibold text-ink-900 mt-8 mb-4 pt-6 border-t border-ink-100"><?= e(t('طريقة العمل')) ?></h2>
        <ol class="adx-how"><?php foreach ([[t('اختر الحساب والكلمات'), t('مثل «السعر» أو «طلب». وإن تركتها فارغة عمل الرد على كل رسالة.')], [t('اكتب الرد وجرّبه'), t('تعرض المعاينة ما سيصل إلى العميل قبل التشغيل.')], [t('شغّله وتابع النتائج'), t('المسودة لا ترسل شيئًا إلى أن تشغّلها.')]] as $hi => [$ht, $hd]): ?><li><i aria-hidden="true"><?= $hi + 1 ?></i><span><b><?= e($ht) ?></b><?= e($hd) ?></span></li><?php endforeach; ?></ol>
        <p class="text-xs text-ink-500 mt-5"><?= e(t('تسمح معظم المنصات بالرد خلال 24 ساعة من آخر رسالة للعميل.')) ?> <?= e(t('الفروع والشروط وانتظار الرد تُعدّ من لوحة التكامل، ثم تظهر هنا.')) ?></p>
      </div>
    <?php endif; else: ?>
    <div class="au-grid" id="wf">
      <!-- القائمة -->
      <div class="card au-col flex flex-col min-h-0 overflow-hidden <?= $open ? 'hidden lg:flex' : 'flex' ?>">
        <div class="flex items-center gap-2 px-4 h-12 border-b border-ink-200 shrink-0"><h2 class="text-sm font-semibold text-ink-900"><?= e(t('المحادثات التلقائية')) ?></h2><span class="text-xs text-ink-500 tabular-nums" id="au-vis" dir="ltr" aria-live="polite"></span></div>
        <div class="flex-1 min-h-0 overflow-y-auto">
          <?php if (!$rows && !$apiErrors): ?><div class="p-4"><?= au_state('chat', t('لا توجد محادثات تلقائية بعد'), t('مثال: عندما يرسل العميل كلمة «مرحبًا»، يصله رد ترحيب تلقائي.'), $isNew ? '' : $newBtn) ?></div><?php endif; ?>
          <?php foreach ($rows as $r) echo au_row_html($r); ?>
          <div id="au-empty" class="hidden p-4"><?= au_state('search', t('لا توجد نتائج'), t('غيّر كلمة البحث أو امسح التصفية.'), '<button type="button" class="btn-ghost" id="au-clear">' . e(t('مسح التصفية')) . '</button>') ?></div>
        </div>
      </div>

      <!-- الوسط -->
      <div class="card au-col flex flex-col min-h-0 overflow-hidden <?= $open ? 'flex' : 'hidden lg:flex' ?>">
        <?php if ($isNew): ?>
          <form method="post" id="wf-form" class="flex flex-col min-h-0 flex-1" data-fx-reload novalidate>
            <?= csrf_field() ?><input type="hidden" name="action" value="create">
            <div class="px-4 min-h-[3.5rem] py-2 border-b border-ink-200 flex flex-wrap items-center gap-3 shrink-0"><?= $backLink ?>
              <label for="wf-name" class="shrink-0 text-xs text-ink-500"><?= e(t('الاسم')) ?> <span class="text-red-600" aria-hidden="true">*</span></label>
              <input id="wf-name" name="name" required maxlength="100" value="<?= e($old['name']) ?>" class="au-nm-in flex-1 min-w-0 bg-transparent border-0 p-0 text-base font-semibold text-ink-900 focus:ring-0 focus:outline-none placeholder:text-ink-400" placeholder="<?= e(t('مثال: رد الترحيب')) ?>" dir="auto">
            </div>
            <div class="au-scroll flex-1 min-h-0 overflow-y-auto p-5 space-y-6">
              <section class="space-y-3">
                <?= $step(1, t('الحساب')) ?>
                <div class="grid sm:grid-cols-2 gap-2" id="wf-accs" role="radiogroup" aria-label="<?= e(t('الحساب')) ?>">
                  <?php $has = in_array($old['acc'], array_map('strval', array_column($accounts, '_id')), true); foreach ($accounts as $i => $acc): $aid = (string)$acc['_id']; ?>
                    <label class="au-acc"><input type="radio" name="account_id" value="<?= e($aid) ?>" class="sr-only" <?= ($has ? $aid === $old['acc'] : $i === 0) ? 'checked' : '' ?>><?= platform_icon((string)($acc['platform'] ?? ''), 'w-5 h-5') ?><span class="text-sm truncate" dir="auto"><?= e(ip_account_label($acc)) ?></span></label>
                  <?php endforeach; ?>
                </div>
                <?php if (!$accounts && !$apiErrors): ?><?= au_state('plug', t('لا يوجد حساب مربوط يدعم الرسائل الخاصة'), t('اربط واتساب أو إنستجرام أو فيسبوك. أما لينكدإن فلا يسمح بالرد على الرسائل الخاصة، ويمكنك الرد على تعليقاته.'), '<a class="btn-primary" href="' . e(url('accounts')) . '">' . e(t('ربط حساب')) . '</a><a class="btn-ghost" href="' . e(url('automations', ['new' => 1])) . '">' . e(t('أنشئ ردًا على التعليقات')) . '</a>') ?><?php endif; ?>
              </section>
              <section class="space-y-3">
                <?= $step(2, t('الكلمات التي تشغّل الرد (اختياري)')) ?>
                <input type="hidden" name="keywords" id="au-kw" value="<?= e($old['kw']) ?>">
                <div id="au-chips" class="flex flex-wrap items-center gap-1.5 rounded-xl border border-ink-200 bg-white px-2 py-2 min-h-[2.75rem] focus-within:border-brand-400 focus-within:ring-4 focus-within:ring-brand-500/10 transition cursor-text"><input id="au-kwin" maxlength="300" class="flex-1 min-w-[8rem] border-0 bg-transparent p-1 text-sm focus:ring-0 focus:outline-none" aria-label="<?= e(t('إضافة كلمة')) ?>" aria-describedby="au-kwhint" placeholder="<?= e(t('اكتب كلمة ثم اضغط Enter')) ?>" dir="auto"></div>
                <div class="flex flex-wrap gap-1.5" id="au-sugg"></div>
                <p class="text-xs text-ink-500" id="au-kwhint" aria-live="polite"></p>
                <input type="hidden" name="match_type" id="wf-mt" value="<?= e($old['match']) ?>">
                <div class="grid sm:grid-cols-2 gap-2" id="wf-mts" role="group" aria-label="<?= e(t('طريقة المطابقة')) ?>">
                  <button type="button" data-m="contains" class="au-kc text-start"><b><?= e(t('الرسالة تحتوي الكلمة')) ?></b><small><?= e(t('«أريد معرفة السعر» تشغّل كلمة «السعر»')) ?></small></button>
                  <button type="button" data-m="exact" class="au-kc text-start"><b><?= e(t('الرسالة هي الكلمة تمامًا')) ?></b><small><?= e(t('يجب أن يكتب العميل «السعر» فقط')) ?></small></button>
                </div>
              </section>
              <section class="space-y-3">
                <?= $step(3, t('الرد')) ?>
                <div class="flex flex-wrap items-center gap-2"><label for="wf-text" class="text-xs text-ink-600"><?= e(t('نص الرسالة')) ?></label><button type="button" data-var="{{contact.name}}" class="au-sg">+ <?= e(t('اسم العميل')) ?></button><span class="ms-auto au-cnt text-xs text-ink-500 tabular-nums" data-for="text" dir="ltr"></span></div>
                <textarea id="wf-text" data-ai="auto_msg,improve" name="text" required rows="4" maxlength="1000" class="input" dir="auto" placeholder="<?= e(t('أهلًا {{contact.name}}! كيف نساعدك؟')) ?>"><?= e($old['text']) ?></textarea>
                <p id="wf-badvar" class="hidden text-xs text-red-600" role="alert"></p>
                <p class="text-xs text-ink-500"><?= e(t('تسمح معظم المنصات بالرد خلال 24 ساعة من آخر رسالة للعميل.')) ?></p>
              </section>
              <?php if ($copy && ($copy['status'] ?? '') === 'active'): ?><section><input type="hidden" name="stop_from" value="<?= e((string)($copy['id'] ?? $copy['_id'] ?? '')) ?>"><label class="flex items-start gap-2.5 text-sm text-ink-800"><input type="checkbox" name="stop_old" value="1" checked class="mt-1"><span><?= e(t('إيقاف الأصل «%s» عند تشغيل النسخة', (string)($copy['name'] ?? ''))) ?><small class="block text-xs text-ink-500"><?= e(t('لو بقي الاثنان يعملان، فقد يصل العميل ردان على الرسالة نفسها.')) ?></small></span></label></section><?php endif; ?>
            </div>
            <div class="px-4 py-3 border-t border-ink-200 flex flex-wrap items-center gap-3 shrink-0 bg-white">
              <span id="au-dirty" class="hidden text-xs text-amber-700" role="status"><?= e(t('تعديلات غير محفوظة')) ?></span><span id="au-err" class="text-xs text-red-600" role="alert"></span>
              <span class="ms-auto flex flex-wrap gap-2"><button class="btn-ghost"><?= e(t('حفظ مسودة')) ?></button><button class="btn-primary" name="run" value="1"><?= e(t('إنشاء وتشغيل')) ?></button></span>
            </div>
          </form>
        <?php elseif ($viewing): $st = (string)($wf['status'] ?? ''); [$tree, $rest] = wf_tree($wf); $wid = (string)($wf['id'] ?? $viewId); ?>
          <div class="px-4 min-h-[3.5rem] py-2 border-b border-ink-200 flex flex-wrap items-center gap-3 shrink-0"><?= $backLink ?><?= platform_icon((string)($wf['platform'] ?? ''), 'w-5 h-5') ?>
            <div class="min-w-0 flex-1 adx-tt"><h2 class="text-sm font-semibold text-ink-900 truncate" dir="auto"><?= e($wf['name'] ?? '') ?></h2><p class="text-xs text-ink-500 truncate"><span id="wf-stbadge"><?= wf_status_badge($st) ?></span> <bdi><?= e(platform_label((string)($wf['platform'] ?? '')) . (!empty($wf['accountName']) ? ' · ' . $wf['accountName'] : '') . (!empty($wf['description']) ? ' · ' . $wf['description'] : '')) ?></bdi></p></div>
            <button type="button" id="wf-run" data-id="<?= e($wid) ?>" data-st="<?= e($st) ?>" class="<?= $st === 'active' ? 'btn-ghost' : 'btn-primary' ?>"><?= e($st === 'active' ? t('إيقاف') : t('تشغيل')) ?></button>
            <?php if (wf_simple($wf)): ?><a class="btn-ghost" href="<?= e(url('workflows', ['new' => 1, 'from' => $wid])) ?>"><?= e(t('نسخ وتعديل')) ?></a><?php endif; ?>
            <form method="post" data-fx-reload data-confirm="<?= e(t('حذف «%s»؟ لا يمكن التراجع عن الحذف.', (string)($wf['name'] ?? ''))) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= e($wid) ?>"><button class="btn-danger-ghost"><?= e(t('حذف')) ?></button></form>
          </div>
          <div class="flex-1 min-h-0 overflow-y-auto p-5 bg-ink-50">
            <div class="max-w-md mx-auto">
              <?= $tree ? wf_steps_html($tree) : au_state('puzzle', t('لا توجد خطوات'), t('أضف الخطوات من لوحة التكامل.')) ?>
              <?php if ($rest): ?><div class="wf-br"><p><?= e(t('خطوات غير متصلة بالبداية، ولن تعمل')) ?></p><?= wf_steps_html($rest) ?></div><?php endif; ?>
              <p class="text-xs text-ink-500 text-center mt-6"><?= e(t('الفروع والشروط وانتظار الرد تُعدّ من لوحة التكامل، ثم تظهر هنا.')) ?></p>
            </div>
          </div>
        <?php else: ?>
          <div class="flex-1 flex flex-col items-center justify-center p-6"><?= au_state('chat', t('اختر محادثة تلقائية لعرض خطواتها، أو أنشئ واحدة'), t('عندما يرسل العميل رسالة فيها كلمة معيّنة، يصله الرد الذي حددته.'), $newBtn) ?></div>
        <?php endif; ?>
      </div>

      <!-- التجربة أو السجل -->
      <aside class="card au-side flex flex-col min-h-0" aria-label="<?= e($isNew ? t('التجربة والمعاينة') : ($viewing ? t('الإحصائيات') : t('طريقة العمل'))) ?>">
        <?php if ($isNew): ?>
          <div class="p-4 border-b border-ink-100" data-mpv><label class="text-sm font-semibold text-ink-900" for="wf-try"><?= e(t('جرّب رسالة')) ?></label><input id="wf-try" class="input mt-2 text-sm" dir="auto" placeholder="<?= e(t('اكتب رسالة كما سيكتبها العميل')) ?>"><div id="wf-res" class="hidden" role="status"></div></div>
          <div class="p-4 space-y-3" data-mpv>
            <h3 class="text-sm font-semibold text-ink-900"><?= e(t('المعاينة')) ?></h3>
            <div class="rounded-2xl bg-ink-50 border border-ink-200 p-3 space-y-2 text-sm">
              <div class="flex justify-end"><div class="max-w-[85%] rounded-2xl rounded-se-md bg-white border border-ink-200 px-3 py-1.5 text-ink-800 break-words" id="pv-in" dir="auto"></div></div>
              <div class="flex justify-start" id="pv-ow"><div class="max-w-[85%] rounded-2xl rounded-ss-md bg-brand-600 text-[#fff] px-3 py-1.5 whitespace-pre-wrap break-words" id="pv-out" dir="auto"></div></div>
            </div>
            <p id="pv-none" class="hidden text-xs text-ink-500"><?= e(t('هذا النص لا يشغّل الرد، فلن يُرسل شيء.')) ?></p>
            <p class="text-xs text-ink-500"><?= e(t('التجربة تقريبية: المطابقة النهائية تجريها خدمة الرد. والاسم في المعاينة مثال.')) ?></p>
          </div>
        <?php elseif ($viewing): $bs = (int)($wf['totalStarted'] ?? 0); $bc = (int)($wf['totalCompleted'] ?? 0); $rate = $bs ? min(100, (int)round(100 * $bc / $bs)) : 0;
            $rows2 = array_map(function ($r) { $e0 = $r['lastError'] ?? ''; $e0 = is_array($e0) ? (string)($e0['message'] ?? t('خطأ غير محدد')) : (string)$e0; $s0 = (string)($r['status'] ?? '');
                return ['st' => $e0 !== '' && acr_status_label($s0)[1] !== 'bad' && $s0 !== 'completed' ? 'failed' : $s0, 'who' => au_mask((string)($r['contactName'] ?? $r['platformIdentifier'] ?? '')), 'in' => '', 'out' => $s0 === 'completed' ? '' : $e0, 'at' => $r['createdAt'] ?? $r['startedAt'] ?? null]; }, $runs);
            $bad = count(array_filter($rows2, function ($l) { return acr_status_label($l['st'])[1] === 'bad'; })); ?>
          <div class="p-4 border-b border-ink-100"><h3 class="text-sm font-semibold text-ink-900"><?= e(t('الإحصائيات')) ?></h3>
            <dl class="grid grid-cols-2 gap-2 mt-3"><?php foreach ([[$bs, t('بدأت')], [$bc, t('اكتملت')]] as [$v, $l]): ?><div class="ui-kpi au-dl"><dt><span><?= e($l) ?></span></dt><dd class="text-xl font-bold tabular-nums text-ink-900"><?= number_format($v) ?></dd></div><?php endforeach; ?></dl>
            <?php if ($bs): ?><p class="flex justify-between text-xs text-ink-500 mt-3"><span><?= e(t('نسبة الاكتمال')) ?></span><b class="text-ink-900"><?= $rate ?>%</b></p><div class="h-1.5 rounded-full bg-ink-100 mt-1 overflow-hidden" aria-hidden="true"><div class="h-full rounded-full bg-lime-500" style="width:<?= $rate ?>%"></div></div><?php endif; ?></div>
          <div class="p-4">
            <div class="flex items-center gap-2"><h3 class="text-sm font-semibold text-ink-900 flex-1"><?= e(t('آخر التشغيلات')) ?></h3><?php if ($bad): ?><button type="button" id="au-onlyfail" aria-pressed="false" class="au-tag bg-red-50 text-red-700"><?= e(t('الفاشلة فقط (%s)', $bad)) ?></button><?php endif; ?></div>
            <?php if ($runsErr !== ''): ?><p class="text-xs text-red-600 mt-2" role="alert"><?= e(t('تعذّر تحميل السجل.')) ?> <?= e($runsErr) ?></p><?php elseif (!$rows2): ?><p class="text-xs text-ink-500 mt-2"><?= e(t('لم تعمل بعد.')) ?></p><?php endif; ?>
            <ul class="mt-2 space-y-2"><?php foreach ($rows2 as $l) echo au_log_html($l); ?></ul>
          </div>
        <?php else: ?>
          <div class="p-5 text-sm text-ink-600 space-y-2"><h3 class="font-semibold text-ink-900"><?= e(t('طريقة العمل')) ?></h3>
            <p><?= e(t('المسودة لا ترسل شيئًا إلى أن تشغّلها.')) ?></p><p><?= e(t('تسمح معظم المنصات بالرد خلال 24 ساعة من آخر رسالة للعميل.')) ?></p><p><?= e(t('الفروع والشروط وانتظار الرد تُعدّ من لوحة التكامل، ثم تظهر هنا.')) ?></p></div>
        <?php endif; ?>
      </aside>
    </div>
    <?php endif; ?>
    <script<?= csp_nz() ?>>window.WFX = <?= au_json(['mpv' => t('التجربة والمعاينة'), 'go' => t('تشغيل مع ذلك'), 'id' => $viewing ? $viewId : '', 'st' => ['active' => wf_status_badge('active'), 'paused' => wf_status_badge('paused'), 'draft' => wf_status_badge('draft')], 'run' => t('تشغيل'), 'stop' => t('إيقاف'),
      'toggled_on' => t('تم تشغيل الرد التلقائي.'), 'toggled_off' => t('تم إيقاف الرد التلقائي.'), 'err' => t('تعذّر الاتصال. أعد المحاولة.'), 'kwN' => t('عدد الكلمات: %s. أي رسالة تحتوي إحداها تشغّل الرد.'), 'kwAny' => t('إذا تركتها فارغة، فسيعمل الرد على كل رسالة جديدة.'), 'kwMax' => t('الحد الأقصى 30 كلمة، و60 حرفًا للكلمة.'), 'rm' => t('حذف الكلمة %s'),
      'sugg' => lang() === 'en' ? ['price', 'order', 'hello', 'support', 'details', 'available'] : ['سعر', 'طلب', 'مرحبا', 'استفسار', 'تفاصيل', 'متاح'], 'match' => t('سيعمل: تطابق مع «%s»'), 'nomatch' => t('لن يعمل: لا توجد كلمة مطابقة'), 'any' => t('سيعمل: أي رسالة تشغّله'), 'sampleIn' => t('مرحبًا، أريد معرفة التفاصيل'), 'sampleName' => t('أحمد'), 'emptyOut' => t('(اكتب الرسالة)'),
      'needName' => t('الاسم ونص الرسالة مطلوبان.'), 'needAcc' => t('اختر الحساب.'), 'badVar' => t('هذا المتغير غير مدعوم وسيصل إلى العميل كما هو: %s'), 'leave' => t('لديك تعديلات غير محفوظة. هل تريد المغادرة من دون حفظ؟'), 'keysTitle' => t('اختصارات لوحة المفاتيح'), 'close' => t('إغلاق'), 'keys' => au_keys()]) ?>;</script>
    <script src="assets/automation-common.js?v=<?= asset_v('assets/automation-common.js') ?>"></script>
    <script src="assets/workflows.js?v=<?= asset_v('assets/workflows.js') ?>"></script>
    <?php
}, ['full' => true]);
