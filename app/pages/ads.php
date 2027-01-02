<?php
// العنوان القديم ?p=ads يحوّل إلى الصفحة الموحّدة ?p=ad_builder بنفس الفلاتر
if (($_GET['p'] ?? '') === 'ads' && $_SERVER['REQUEST_METHOD'] !== 'POST' && empty($_GET['ajax'])) { $qq = $_GET; unset($qq['p']); redirect(url('ad_builder', $qq)); }
/** الإعلانات: حسابات الإعلانات + قائمة الحملات بالأرقام، وإيقاف/تشغيل حملة */
$err = null;
$z = zernio_or_null($err);

$platform = is_string($_GET['pf'] ?? null) ? $_GET['pf'] : '';
if ($platform !== '' && !in_array($platform, ads_campaign_platforms(), true)) $platform = '';
$accRaw = $_GET['acc'] ?? '';
$accList = array_values(array_unique(array_filter(array_map('trim', is_array($accRaw) ? array_map('strval', $accRaw) : explode(',', (string)$accRaw)), 'strlen')));
$adAcc = implode(',', $accList);
$accOne = count($accList) === 1 ? $accList[0] : '';
$status = is_string($_GET['st'] ?? null) ? $_GET['st'] : '';
if ($status !== '' && !in_array($status, ['active', 'paused', 'pending_review', 'rejected', 'completed', 'error'], true)) $status = '';
$range = is_string($_GET['r'] ?? null) ? $_GET['r'] : '30';
if (!ads_range_ok($range)) $range = '30';
$cmp = is_string($_GET['c'] ?? null) && ads_custom_range($_GET['c']) ? $_GET['c'] : ''; // فترة المقارنة التي اختارها العضو
$pg = max(1, (int)($_GET['pg'] ?? 1));
$sq = mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 100);
$sortKeys = ['spend', 'impressions', 'clicks', 'ctr', 'cpc', 'results'];
$sort = in_array($_GET['sort'] ?? '', $sortKeys, true) ? (string)$_GET['sort'] : ''; $asc = ($_GET['dir'] ?? '') === 'asc';
$mine = !empty($_GET['mine']); $tag = mb_substr(trim(is_string($_GET['tag'] ?? null) ? $_GET['tag'] : ''), 0, 30); // المسندة إليّ، والوسم
$back = url('ad_builder', array_filter(['mine' => $mine ? 1 : null, 'tag' => $tag, 'pf' => $platform, 'acc' => $adAcc, 'st' => $status, 'r' => $range, 'c' => $cmp, 'pg' => $pg > 1 ? $pg : null, 'q' => $sq, 'sort' => $sort, 'dir' => $asc ? 'asc' : null]));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ai_analyze') {
    header('Content-Type: application/json; charset=utf-8');
    if (!can('ai.use')) exit(json_encode(['ok' => false, 'error' => t('ليست لديك صلاحية.')], JSON_UNESCAPED_UNICODE));
    if (!ai_connection()) exit(json_encode(['ok' => false, 'error' => t('اربط مزود ذكاء اصطناعي أولًا من التكاملات.'), 'connect' => url('connectors')], JSON_UNESCAPED_UNICODE));
    $d = json_decode((string)($_POST['data'] ?? '{}'), true) ?: [];
    $lines = [];
    foreach (['name', 'platform', 'status', 'currency', 'budget', 'spend', 'impressions', 'clicks', 'ctr', 'cpc', 'results', 'prev_spend', 'prev_clicks', 'prev_results', 'account_avg_ctr', 'account_avg_cpc', 'period'] as $k) {
        if (isset($d[$k]) && $d[$k] !== '') $lines[] = $k . ': ' . mb_substr(is_scalar($d[$k]) ? (string)$d[$k] : json_encode($d[$k], JSON_UNESCAPED_UNICODE), 0, 200);
    }
    try {
        $r = ai_chat([
            ['role' => 'system', 'content' => 'أنت خبير إعلانات ممولة (Meta وLinkedIn) تعمل لصالح صاحب شركة. حلّل أداء الحملة بالأرقام المعطاة فقط، ولا تخترع أرقامًا. اكتب بالعربية الفصحى المبسطة، باختصار، بهذا الشكل: '
                . '1) الحكم في سطر واحد (جيدة / متوسطة / ضعيفة) مع السبب الرئيسي. 2) أهم 3 ملاحظات مبنية على الأرقام ومقارنتها بمتوسط الحساب والفترة السابقة. 3) أهم 3 خطوات عملية مرتبة بالأولوية. '
                . 'لو البيانات غير كافية للحكم (ظهور قليل جدًا مثلًا) قل ذلك صراحة. لا تقترح زيادة الميزانية إلا لو الأرقام تبرر ذلك بوضوح.' . ai_country_note() . (lang() === 'en' ? ' Write every sentence of your answer in English, including the JSON text values.' : '')],
            ['role' => 'user', 'content' => implode("\n", $lines)],
        ], 700, 'ads_analyze');
        echo json_encode(['ok' => true, 'text' => $r['text']], JSON_UNESCAPED_UNICODE);
    } catch (Throwable $ex) {
        echo json_encode(['ok' => false, 'error' => ads_err($ex)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (($_GET['view'] ?? '') === 'plan') { adg_plan_render($z, $err); return; } // خطة الإنفاق الشهرية
if (($_GET['view'] ?? '') === 'approvals') { ada_render(); return; } // اعتماد الحملات قبل الإطلاق
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? ''); $ajax = !empty($_POST['ajax']); $out = ['ok' => false, 'msg' => t('طلب غير صحيح.')];
    // العمليات الجماعية تغلق الجلسة قبل طلبات المنصة، وما يُسجَّل فيها يُجمع في $after ويُكتب مع الرد
    $freed = false; $after = []; $free = function () use (&$freed) { if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) { session_write_close(); $freed = true; } };
    $back1 = function () use (&$freed, &$after) { if ($freed) { $freed = false; sess_resume(true); } foreach ($after as $fn) $fn(); $after = []; };
    $say = function (bool $ok, string $m, array $more = []) use (&$out, $ajax, $back1) { $back1(); $out = ['ok' => $ok, 'msg' => $m] + $more; if (!$ajax) flash($ok ? 'success' : 'error', $m); };
    // نتيجة جماعية: كم نجح، وأي الحملات لم تتغيّر ولماذا
    $sum = function (int $ok, array $fail, string $okText) use ($say) {
        $m = $ok ? $okText : ''; if ($fail) { $x = []; foreach (array_slice($fail, 0, 5, true) as $n => $why) $x[] = '«' . $n . '»: ' . $why; $m = trim($m . ' ' . t('حملات لم تتغيّر: %s. %s', count($fail), implode(' ', $x))); }
        $say(!$fail && $ok > 0, $m !== '' ? $m : t('لم تتغيّر أي حملة.'));
    };
    $bad = function (array &$fail, string $n, string $id, string $why) { $fail[isset($fail[$n]) ? $n . ' (' . $id . ')' : $n] = $why; }; // حملتان بالاسم نفسه لا تُحسبان واحدة
    $confirmed = !empty($_POST['confirm_spend']);
    try {
        if (!$z) {
            $say(false, $err ?: t('خدمة الربط غير متاحة الآن.'));
        } elseif ($action === 'ui_pref') { // الأعمدة والعرض والتجميع لكل عضو على كل أجهزته
            $v = json_decode(is_string($_POST['v'] ?? null) ? $_POST['v'] : '', true); $keep = ['colkeys' => [], 'view' => '', 'grp' => '', 'ord' => [], 'dense' => empty($v['dense']) ? 0 : 1];
            $ck = ['status', 'budget', 'spend', 'imp', 'clicks', 'ctr', 'cpc', 'results', 'cpm', 'cpr', 'use']; if (is_array($v)) { $keep['colkeys'] = array_values(array_intersect($ck, array_filter((array)($v['colkeys'] ?? []), 'is_string')));
                $keep['ord'] = array_values(array_unique(array_intersect(array_filter((array)($v['ord'] ?? []), 'is_string'), $ck)));
                $keep['view'] = in_array($v['view'] ?? '', ['table', 'cards'], true) ? $v['view'] : ''; $keep['grp'] = in_array($v['grp'] ?? '', ['accn', 'pf', 'st'], true) ? $v['grp'] : ''; }
            save_setting('ads_ui_' . (int)($_SESSION['uid'] ?? 0), json_encode($keep)); $say(true, '');
        } elseif ($action === 'stages_on' || $action === 'stages_off') { // إرسال مرحلة العميل إلى Meta
            $back = url('ad_builder', ['view' => 'results']);
            try { if ($action === 'stages_on') { adst_on($z, (int)ws('id'), is_string($_POST['pick'] ?? null) ? $_POST['pick'] : '', !empty($_POST['agree'])); $say(true, t('فُعّل الإرسال. تُرسل المراحل التي تتغيّر من الآن.')); } else { adst_off($z, (int)ws('id')); $say(true, t('أُوقف الإرسال.')); } }
            catch (RuntimeException $ex) { $say(false, $ex->getMessage()); }
        } elseif ($action === 'fin') { // رصيد حساب Meta: قراءة فقط
            try { $say(true, '', ['fin' => ads_finance($z, is_string($_POST['conn'] ?? null) ? $_POST['conn'] : '', is_string($_POST['acc'] ?? null) ? $_POST['acc'] : '')]); }
            catch (RuntimeException $ex) { if ($ex instanceof ZernioException) throw $ex; $say(false, $ex->getMessage()); }
        } elseif ($action === 'pin') {
            $me = ads_me(); $k = mb_substr(is_string($_POST['k'] ?? null) ? $_POST['k'] : '', 0, 120); $on = !empty($_POST['on']);
            if ($on && !in_array($k, $me['pins'], true) && count($me['pins']) >= 20) { // عند الحد: يُسقط أقدم تثبيت لحملة لم تعد تظهر، وإلا يبقى مشغولًا بلا نجمة تزيله
                $kn = (array)($_SESSION['ads_known_' . (int)ws('id')] ?? []); foreach ($me['pins'] as $i => $x) if (!isset($kn[(string)substr($x, (int)strpos($x, '|') + 1)])) { array_splice($me['pins'], $i, 1); break; } }
            if (!preg_match('/^[a-z]+\|[\w:.\-]+$/', $k)) $say(false, t('طلب غير صحيح.'));
            elseif ($on && !in_array($k, $me['pins'], true) && count($me['pins']) >= 20) $say(false, t('يمكنك تثبيت 20 حملة. أزل تثبيت واحدة أولًا.'));
            else { $me['pins'] = array_values(array_diff($me['pins'], [$k])); if ($on) $me['pins'][] = $k; ads_me($me); $say(true, $on ? t('ثُبّتت الحملة. تظهر أول القائمة عند فتحها.') : t('أُزيل التثبيت.')); }
        } elseif ($action === 'view_add') { // التصفية الحالية باسم يختاره العضو
            $me = ads_me(); $n = mb_substr(trim(is_string($_POST['n'] ?? null) ? $_POST['n'] : ''), 0, 40); $v = array_filter(['pf' => $platform, 'acc' => $adAcc, 'st' => $status, 'r' => $range === '30' ? '' : $range, 'c' => $cmp, 'q' => $sq, 'sort' => $sort, 'dir' => $asc && $sort !== '' ? 'asc' : ''], 'strlen');
            $old = array_values(array_filter($me['views'], function ($x) use ($n) { return ($x['n'] ?? '') !== $n; }));
            if ($n === '') $say(false, t('اكتب اسمًا للتصفية.')); elseif (!$v) $say(false, t('اختر تصفية أولًا ثم احفظها.')); elseif (count($old) >= 12) $say(false, t('لديك 12 تصفية محفوظة. احذف واحدة أولًا.'));
            else { $old[] = ['n' => $n, 'v' => $v]; $me['views'] = $old; ads_me($me); $say(true, t('حُفظت التصفية «%s».', $n)); }
        } elseif ($action === 'view_del') {
            $me = ads_me(); $n = is_string($_POST['n'] ?? null) ? $_POST['n'] : ''; $me['views'] = array_values(array_filter($me['views'], function ($x) use ($n) { return ($x['n'] ?? '') !== $n; })); ads_me($me); $say(true, t('حُذفت التصفية.'));
        } elseif ($action === 'fx_save' && can('ads.spend')) { // أسعار الصرف مشتركة بين أعضاء الشركة
            $fx = []; foreach (array_slice((array)(json_decode(is_string($_POST['v'] ?? null) ? $_POST['v'] : '', true) ?: []), 0, 30, true) as $k => $v) if (preg_match('/^[A-Z]{3}$/', (string)$k) && is_numeric($v) && $v > 0 && $v < 1e6) $fx[$k] = (float)$v;
            save_setting('ads_fx_' . (int)ws('id'), json_encode(['r' => $fx, 't' => time()])); $say(true, t('حُفظت أسعار الصرف.'));
        } elseif (in_array($action, ['bulk_budget', 'stop_all', 'bulk_status', 'connect', 'status'], true) && !can('ads.spend')) {
            // الإيقاف أيضًا يغيّر الحملة: كل الإجراءات تتطلب صلاحية الإنفاق
            $say(false, $action === 'connect' ? t('ربط حساب الإعلانات يتطلب صلاحية إدارة الإنفاق الإعلاني.') : t('تشغيل الحملات وإيقافها وتعديل ميزانيتها يتطلب صلاحية إدارة الإنفاق الإعلاني.'));
        } elseif ($action === 'bulk_budget') {
            // items[] = "id|platform|amount|type". مع transfer=1 يتولى ads_transfer الحملتين معًا
            // تعديلان في اللحظة نفسها: الثاني ينتظر الأول ثم يقارن بنتيجته
            if ($confirmed && empty($_POST['transfer']) && !ai_lock('adtransfer', (int)ws('id'), 20)) throw new ZernioException(t('تعديل آخر للميزانية قيد التنفيذ الآن. انتظر لحظات ثم راجعها.'), 409);
            $rows = []; $fail = []; $its = array_slice(array_filter((array)($_POST['items'] ?? []), 'is_string'), 0, 50); $kn = [];
            foreach ($its as $it) { [$cid, $cpf] = array_pad(explode('|', $it, 3), 2, ''); $kn[$cid . '|' . $cpf] = in_array($cpf, ads_campaign_platforms(), true) ? ads_known($z, $cid, $cpf) : null; }
            // من هنا لا نحجز الجلسة: طلبات المنصة لا توقف بقية صفحات العضو
            if (empty($_POST['transfer'])) $free();
            foreach ($its as $it) {
                [$cid, $cpf, $amt, $bt, $seen, $seenT] = array_pad(explode('|', $it, 6), 6, ''); $bt = $bt === 'lifetime' ? 'lifetime' : 'daily';
                if (!($k = $kn[$cid . '|' . $cpf])) { $fail[$cid ?: '-'] = t('هذه الحملة غير متاحة لك.'); continue; }
                // القرار من ميزانية المنصة الآن لا من نسخة الجلسة: قد يكون زميل أو مدير الإعلانات غيّرها. النقل يقرؤها بنفسه
                $was = $k;
                if ($confirmed && empty($_POST['transfer'])) { @set_time_limit(60); $k = ads_live($z, $cid, $cpf); if (!$k) { $bad($fail, $was['n'] ?: $cid, $cid, t('تعذّرت قراءة ميزانيتها الحالية، فلم تُعدّل. حاول بعد قليل.')); continue; } }
                $n = $k['n'] ?: $cid;
                if (!$k['cbo']) { $bad($fail, $n, $cid, t('ميزانيتها على مستوى المجموعات.')); continue; }
                if (!in_array($bt, ads_budget_types($cpf, (string)$k['bt']), true)) { $bad($fail, $n, $cid, ads_budget_types($cpf, (string)$k['bt']) ? t('هذه المنصة لا تسمح بتغيير نوع الميزانية بعد إنشاء الحملة.') : t('هذه المنصة لا تتيح تعديل ميزانية الحملة من هنا. عدّلها من مدير الإعلانات.')); continue; }
                $why = null; $a = ads_amount($amt, $k['c'], $why, ads_budget_min($cpf, (string)$k['c'])); if ($a === null) { $bad($fail, $n, $cid, (string)$why); continue; }
                $sb = $seen !== '' ? (float)$seen : (float)$was['b']; $st0 = $seenT !== '' ? $seenT : $was['bt']; // ما رآه العضو حين قرر
                if (abs($sb - (float)$k['b']) > 0.005 || ($st0 === 'lifetime') !== ($k['bt'] === 'lifetime')) { $bad($fail, $n, $cid, t('تغيّرت ميزانيتها بعد فتح الصفحة. حدّث الصفحة ثم أعد التعديل.')); continue; }
                if (empty($_POST['transfer']) && ($ab = ada_block_raise((int)ws('id'), (float)$k['b'], (string)$k['bt'], $a, $bt)) !== '') { $bad($fail, $n, $cid, $ab); continue; }
                $rows[$cid] = ['id' => $cid, 'pf' => $cpf, 'a' => $a, 't' => $bt, 'k' => $k, 'n' => $n, 'big' => ads_big_change($k['b'], $k['bt'], $a, $bt, $k['c'])];
            }
            $big = array_filter(array_map(function ($x) { return $x['big'] !== '' ? '«' . $x['n'] . '»: ' . $x['big'] : ''; }, $rows));
            $tr = !empty($_POST['transfer']);
            if (!$confirmed) $say(false, t('أكّد موافقتك على الإنفاق أولًا.'));
            elseif ($tr && ($fail || count($rows) !== 2)) $say(false, t('لم يُنفَّذ النقل ولم يتغيّر شيء: %s', $fail ? implode(' ', array_map(function ($n, $w) { return '«' . $n . '»: ' . $w; }, array_keys($fail), $fail)) : t('إحدى الحملتين غير متاحة.')));
            elseif ($big && empty($_POST['confirm_big'])) $say(false, implode("\n", $big), ['need' => 'big']);
            elseif ($tr) { [$ok1, $m1] = ads_transfer($z, $rows); $say($ok1, $m1); }
            else {
                $ok = 0;
                foreach ($rows as $x) {
                    try {
                        try { ads_update_campaign_budget($z, $x['id'], $x['pf'], $x['a'], $x['t']); }
                        catch (ZernioException $ex) { // بلا تأكيد: نقرأ الميزانية من المنصة ونقول ما وجدناه
                            if (!ads_unknown($ex) || !($now = ads_live($z, $x['id'], $x['pf']))) throw $ex;
                            if (abs($now['b'] - $x['a']) > 0.005 || ($now['bt'] === 'lifetime') !== ($x['t'] === 'lifetime')) { $after[] = function () use ($x, $now) { ads_known_budget($x['id'], (float)$now['b'], (string)$now['bt']); }; $bad($fail, $x['n'], $x['id'], t('لم يصلنا تأكيد من المنصة، وميزانيتها الآن %s. راجعها بعد دقائق قبل أن تعيد التعديل.', ads_budget_text(['amount' => $now['b'], 'type' => $now['bt']], $now['c'] ?: $x['k']['c']))); continue; }
                        }
                        $after[] = function () use ($x) { ads_known_budget($x['id'], $x['a'], $x['t']); $_SESSION['ads_done'][] = $x['id'] . '|' . $x['pf']; }; $ok++;
                        log_activity('ads.budget', $x['n'] . ' (' . $x['id'] . '): ' . ads_money($x['k']['b'], $x['k']['c']) . ' ' . $x['k']['bt'] . ' => ' . ads_money($x['a'], $x['k']['c']) . ' ' . $x['t']);
                    } catch (ZernioException $ex) { $bad($fail, $x['n'], $x['id'], ads_err($ex, true)); }
                }
                $sum($ok, $fail, t('حملات عُدّلت ميزانيتها: %s.', $ok));
            }
        } elseif ($action === 'stop_all') {
            // طوارئ: إيقاف كل الحملات النشطة في كل الحسابات المتاحة لهذا العضو، لا الصفحة الحالية وحدها
            if (($_POST['confirm_text'] ?? '') !== 'STOP') $say(false, t('اكتب STOP كما هي لإيقاف كل الحملات.'));
            else {
                @set_time_limit(0); ignore_user_abort(true); $ok = 0; $fail = []; $list = []; $miss = []; // إغلاق الصفحة لا يوقف الإيقاف في منتصفه
                $free(); if (isset($z->partial)) $z->partial = false;
                $al = ads_allowed_ids($z, $aErr); foreach ($aErr as $m) $miss[] = $m; // حساب تعذّر جلبه: حملاته لا نعرفها، فلا نقول إن كل شيء توقف
                foreach (['active', 'pending_review'] as $sx) {
                    $more = false;
                    try { foreach (ads_fresh($z, function () use ($z, $sx, &$more) { return ads_campaigns_all($z, ['status' => $sx], $more, 50); }) as $c) if ($al === null || in_array((string)($c['platformAdAccountId'] ?? ''), $al, true)) $list[($c['platform'] ?? '') . '|' . ($c['platformCampaignId'] ?? '')] = $c; }
                    catch (ZernioException $ex) { $miss[] = ($sx === 'active' ? t('الحملات النشطة') : t('الحملات قيد المراجعة')) . ': ' . ads_err($ex); }
                    if ($more) $miss[] = t('يوجد أكثر من %s حملة. أعد الإيقاف مرة أخرى.', 5000);
                }
                if (!empty($z->partial)) $miss[] = t('أحد حسابات الربط لم يرد.');
                $stop = function (array $cs) use ($z, &$ok): array { // معًا لا واحدة بعد الأخرى: كل ثانية هنا إنفاق
                    $bad = []; foreach (ads_set_status_many($z, array_map(function ($c) { return [(string)$c['platformCampaignId'], (string)$c['platform']]; }, $cs), 'paused') as $k => $ex) { if ($ex) { $bad[$k] = $ex; continue; } $ok++; log_activity('ads.campaign_paused', ($cs[$k]['campaignName'] ?? $cs[$k]['platformCampaignId']) . ' (' . $cs[$k]['platformCampaignId'] . ')'); }
                    return $bad;
                };
                $left = $stop($list);
                // الإيقاف لا يضر تكراره: محاولة ثانية بعد انقطاع أو ازدحام
                if ($again = array_filter($left, function ($x) { return ads_unknown($x) || (int)$x->status === 429; })) { sleep(2); $left = $stop(array_intersect_key($list, $again)) + array_diff_key($left, $again); }
                foreach ($left as $k => $ex) { $c = $list[$k]; $bad($fail, (string)($c['campaignName'] ?? $c['platformCampaignId'] ?? '-'), (string)$c['platformCampaignId'], ads_err($ex, true)); }
                log_activity('ads.stop_all', $ok . ' / ' . ($ok + count($fail)) . ($miss ? ' (incomplete)' : ''));
                if ($miss) { $n5 = []; foreach (array_slice($fail, 0, 5, true) as $n => $why) $n5[] = '«' . $n . '»: ' . $why; $say(false, trim(t('حملات أُوقفت: %s. قد تبقى حملات تعمل لأننا لم نستطع جلبها كلها. %s أعد المحاولة أو أوقفها من مدير الإعلانات.', $ok, implode(' ', $miss)) . ($fail ? ' ' . t('حملات لم تتغيّر: %s. %s', count($fail), implode(' ', $n5)) : ''))); }
                elseif (!$ok && !$fail) $say(true, t('لا توجد حملات نشطة لإيقافها.')); else $sum($ok, $fail, t('حملات أُوقفت: %s.', $ok));
            }
        } elseif ($action === 'bulk_status' || $action === 'status') {
            $toS = in_array($_POST['to'] ?? '', ['active', 'paused'], true) ? $_POST['to'] : '';
            $ids = $action === 'status' ? [(string)($_POST['campaign_id'] ?? '') . '|' . (string)($_POST['platform'] ?? '')] : array_slice(array_unique(array_filter((array)($_POST['ids'] ?? []), 'is_string')), 0, 50);
            if (!$ids || $toS === '') $say(false, t('اختر حملة واحدة على الأقل.'));
            elseif ($toS === 'active' && !$confirmed) $say(false, t('أكّد موافقتك على الإنفاق قبل التشغيل.'));
            else {
                $ok = 0; $fail = []; $kn = [];
                foreach ($ids as $pair) { [$cid, $cpf] = array_pad(explode('|', $pair, 2), 2, ''); $kn[$pair] = in_array($cpf, ads_campaign_platforms(), true) ? ads_known($z, $cid, $cpf) : null; }
                @set_time_limit(180); ignore_user_abort(true); // إغلاق الصفحة لا يقطع التنفيذ في منتصفه
                $free(); $go = []; $res = [];
                foreach ($ids as $pair) {
                    [$cid, $cpf] = array_pad(explode('|', $pair, 2), 2, '');
                    if (!($k = $kn[$pair])) { $fail[$cid ?: '-'] = $res[$pair] = t('هذه الحملة غير متاحة لك.'); continue; }
                    if ($toS === 'active' && ($ab = ada_block_run((int)ws('id'), $cid)) !== '') { $res[$pair] = $ab; $bad($fail, $k['n'] ?: $cid, $cid, $ab); continue; }
                    $go[$pair] = [$cid, $cpf];
                }
                foreach (ads_set_status_many($z, $go, $toS) as $pair => $ex) {
                    [$cid, $cpf] = $go[$pair]; $k = $kn[$pair];
                    if (!$ex) { $res[$pair] = ''; log_activity('ads.campaign_' . $toS, ($k['n'] ?: $cid) . ' (' . $cid . ')'); $ok++; $after[] = function () use ($cid, $cpf) { $_SESSION['ads_done'][] = $cid . '|' . $cpf; }; }
                    else { $res[$pair] = ads_err($ex, true); $bad($fail, $k['n'] ?: $cid, $cid, $res[$pair]); }
                }
                $sum($ok, $fail, $toS === 'active' ? t('حملات شُغّلت: %s.', $ok) : t('حملات أُوقفت: %s.', $ok)); $out['res'] = $res;
            }
        } elseif ($action === 'connect') {
            $pfm = (string)($_POST['platform'] ?? ''); $aid = (string)($_POST['account_id'] ?? '');
            if (!isset(ads_connect_platforms()[$pfm])) $say(false, t('اختر منصة صحيحة.'));
            elseif ($aid !== '' && !array_filter(ads_connections($z), function ($a) use ($aid) { return (string)($a['_id'] ?? '') === $aid; })) $say(false, t('الحساب المختار غير متاح لك.'));
            else {
                $r = ads_connect_url($z, $pfm, base_url() . '/' . url('ad_builder', ['refresh' => 1]), $aid);
                $au = (string)($r['authUrl'] ?? '');
                if (preg_match('~^https://~i', $au)) {
                    log_activity('ads.connect', $pfm);
                    header('Location: ' . $au);
                    exit;
                }
                $say(true, t('حساب الإعلانات مربوط بالفعل.'));
            }
        } else $say(false, t('طلب غير صحيح.'));
    } catch (ZernioException $ex) {
        $msg = ads_err($ex, true);
        if ($action === 'connect') $msg = (int)($ex->status ?? 0) === 402 || stripos($ex->getMessage(), 'payment method') !== false
            ? t('لا يمكن ربط حساب الإعلانات لأن باقة خدمة الربط بلغت حد الحسابات المسموح. افصل حسابًا لا تستخدمه، أو رقِّ الباقة، ثم أعد المحاولة.') : ads_err($ex);
        $say(false, $msg);
    }
    if ($ajax) { header('Content-Type: application/json; charset=utf-8'); echo json_encode($out, JSON_UNESCAPED_UNICODE); exit; }
    redirect($back);
}

if (($_GET['syncs'] ?? '') === '1') { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $o = []; try { if ($z) foreach (adw_syncs($z) as $k => $v) $o[$k] = $v ? t('آخر وصول للأرقام: %s', fmt_date('@' . $v, 'j/n H:i')) : t('لا توجد إعلانات في هذا الحساب'); } catch (ZernioException $e) {} echo json_encode((object)$o, JSON_UNESCAPED_UNICODE); exit; } // حالة الربط: وقت آخر مزامنة
$connections = [];
$adAccounts = [];   // [ ['conn'=>..., 'accounts'=>[...], 'error'=>?] ]
$campaigns = [];
if (($_GET['view'] ?? '') === 'results') { adg_results_render($z, $err, $range); return; } // العملاء من كل حملة
if (($_GET['view'] ?? '') === 'library') { adlib_render($z, $err); return; } // مكتبة إعلانات المنافسين
if (($_GET['view'] ?? '') === 'ads') { ad_gallery_render($z, $err, ['pf' => $platform, 'acc' => $accList, 'st' => $status, 'r' => $range]); return; } // معرض الإعلانات
$prev = [];
$pagination = [];
$apiError = null;
[$from, $to] = ads_date_range($range); [$pFrom, $pTo] = $cmp !== '' ? ads_custom_range($cmp) : ads_prev_range($range);
$all = []; $more = false; $prevMore = false; $prevOk = false;
$fresh = isset($_GET['refresh']); if ($fresh && $z) { Zernio::$noCache = true; if (method_exists($z, 'freshen')) $z->freshen(); }
if ($z) {
    try {
        $connections = ads_connections($z);
        foreach ($connections as $c) {
            $row = ['conn' => $c, 'accounts' => [], 'error' => null];
            try { $row['accounts'] = ads_ad_accounts($z, $c['_id'], isset($_GET['refresh'])); }
            catch (ZernioException $ex) { $row['error'] = ads_err($ex); }
            $adAccounts[] = $row;
        }
        $fxd = (string)getenv('UI_FIXTURES'); $uiFx = $fxd !== '' && is_file($fxd . '/ads.json') ? (json_decode((string)file_get_contents($fxd . '/ads.json'), true) ?: null) : null;
        // كل حملات الفترة: الإجماليات وأعداد الحالات والبحث والترتيب تشمل كل الصفحات لا الصفحة المعروضة وحدها
        $flt = ['platform' => $platform ?: null, 'adAccountId' => $accOne ?: null];
        $all = $uiFx ? (array)($uiFx['campaigns'] ?? []) : ads_campaigns_all($z, $flt + ['fromDate' => $from, 'toDate' => $to], $more);
        $al = ads_allowed_ids($z);
        $keep = function ($c) use ($platform, $accList, $al) { $a = (string)($c['platformAdAccountId'] ?? ''); return ($platform === '' || ($c['platform'] ?? '') === $platform) && (!$accList || in_array($a, $accList, true)) && ($al === null || in_array($a, $al, true)); };
        $all = array_values(array_filter($all, $keep)); ads_remember($all);
        if ($all) {
            try {
                $pr = $uiFx ? (is_file($fxd . '/ads_prev.json') ? (array)(json_decode((string)file_get_contents($fxd . '/ads_prev.json'), true)['campaigns'] ?? []) : []) : ads_campaigns_all($z, $flt + ['fromDate' => $pFrom, 'toDate' => $pTo], $prevMore);
                foreach (array_filter($pr, $keep) as $pc) { $m = $pc['metrics'] ?? []; $im = (float)($m['impressions'] ?? 0); $ck = (float)($m['clicks'] ?? 0); $m['ctr'] = $im > 0 ? $ck / $im * 100 : 0; $m['cpc'] = $ck > 0 ? (float)($m['spend'] ?? 0) / $ck : 0; $prev[(string)($pc['platformCampaignId'] ?? '')] = $m; }
                $prevOk = (bool)$prev;
            } catch (ZernioException $ex) { /* المقارنة اختيارية */ }
        }
    } catch (ZernioException $ex) {
        $apiError = ads_err($ex);
    }
}
$dataAt = Zernio::$oldest ?: time(); if ($fresh) Zernio::$noCache = false;
// النسب تُحسب من الأرقام نفسها، فلا تعتمد على طريقة تقريب كل منصة
foreach ($all as &$c) { $m = $c['metrics'] ?? []; $im = (float)($m['impressions'] ?? 0); $ck = (float)($m['clicks'] ?? 0); $m['ctr'] = $im > 0 ? $ck / $im * 100 : 0; $m['cpc'] = $ck > 0 ? (float)($m['spend'] ?? 0) / $ck : 0; $c['metrics'] = $m; } unset($c);

$wk = (int)ws('id'); $ref = []; $read = ads_watch(ads_read($all), $all, $prevOk && !$prevMore && $cmp === '' ? $prev : [], $from, $to); // تنبيهات التراجع تخص الفترة السابقة مباشرة
$sumOf = function (array $l) use ($prev, $read): array { $T = []; foreach ($l as $c) {
    $m = $c['metrics']; $cur = (string)($c['currency'] ?? '');
    $x = $T[$cur] ?? ['spend' => 0.0, 'impressions' => 0, 'clicks' => 0, 'conversions' => 0.0, 'engagement' => 0.0, 'prev' => 0.0, 'p' => ['impressions' => 0.0, 'clicks' => 0.0, 'conversions' => 0.0, 'engagement' => 0.0], 'rs' => 0.0, 'rn' => 0.0, 'prs' => 0.0, 'prn' => 0.0];
    $x['spend'] += (float)($m['spend'] ?? 0); $x['impressions'] += (int)($m['impressions'] ?? 0); $x['clicks'] += (int)($m['clicks'] ?? 0);
    $x['conversions'] += (float)($m['conversions'] ?? 0); $x['engagement'] += (float)($m['engagement'] ?? 0); // نوعان لا يُجمعان
    $x['prev'] += (float)($prev[(string)($c['platformCampaignId'] ?? '')]['spend'] ?? 0);
    $pm = $prev[(string)($c['platformCampaignId'] ?? '')] ?? []; foreach ($x['p'] as $k => $_) $x['p'][$k] += (float)($pm[$k] ?? 0);
    if (($read[(string)($c['platform'] ?? '') . '|' . (string)($c['platformCampaignId'] ?? '')]['g'] ?? '') === 'result') { $x['rs'] += (float)($m['spend'] ?? 0); $x['rn'] += (float)ads_results($m); $x['prs'] += (float)($pm['spend'] ?? 0); $x['prn'] += $pm ? (float)ads_results($pm) : 0; } // تكلفة النتيجة لحملات النتائج وحدها
    $T[$cur] = $x;
} return $T; };
foreach ($all as $c) { $b = $c['campaignBudget'] ?? $c['budget'] ?? null; if ($b && ($b['type'] ?? '') === 'daily' && (float)($b['amount'] ?? 0) > 0) $ref[(string)($c['currency'] ?? '')][] = (float)$b['amount']; }
$totals = $sumOf($all);
foreach ($ref as $k => $arr) { sort($arr); $_SESSION['ads_budget_ref_' . $wk][$k] = $arr[intdiv(count($arr), 2)]; }
foreach ($totals as $k => $x) if ($x['impressions'] >= 1000 && $x['spend'] > 0) $_SESSION['ads_cpm_ref_' . $wk][$k] = round($x['spend'] / $x['impressions'] * 1000, 2);

// الحالة والبحث والترتيب ثم الصفحة
$found = $sq === '' ? $all : array_values(array_filter($all, function ($c) use ($sq) { return mb_stripos(($c['campaignName'] ?? '') . ' ' . ($c['platformAdAccountName'] ?? '') . ' ' . ($c['platformCampaignId'] ?? ''), $sq) !== false; }));
$mineN = 0; $mineI = adt_mine(); if ($mineI) { $mf = array_values(array_filter($found, function ($c) use ($mineI) { return isset($mineI[(string)($c['platformCampaignId'] ?? '')]); })); $mineN = count($mf); } if ($mine) $found = $mf ?? [];
$tagL = adt_tags(); $inAll = array_fill_keys(array_map(function ($c) { return (string)($c['platformCampaignId'] ?? ''); }, $all), true); $tagL = array_filter(array_map(function ($m) use ($inAll) { return count(array_intersect_key($m, $inAll)); }, $tagL)); // وسوم الحملات الظاهرة لهذا العضو فقط
if ($tag !== '') { $tm0 = adt_tags()[$tag] ?? []; $found = array_values(array_filter($found, function ($c) use ($tm0) { return isset($tm0[(string)($c['platformCampaignId'] ?? '')]); })); }
$stc = ['' => count($found)]; foreach ($found as $c) { $sx = strtolower((string)($c['status'] ?? '')); $stc[$sx] = ($stc[$sx] ?? 0) + 1; } // الأعداد داخل البحث كما في الجدول
$list = $status === '' ? $found : array_values(array_filter($found, function ($c) use ($status) { return strtolower((string)($c['status'] ?? '')) === $status; }));
if (count($list) !== count($all)) $totals = $sumOf($list); // البطاقات والجدول يعرضان الحملات نفسها
if ($sort !== '') usort($list, function ($x, $y) use ($sort, $asc) { $v = function ($c) use ($sort) { return $sort === 'results' ? ads_results($c['metrics']) : (float)($c['metrics'][$sort] ?? 0); }; return ($v($x) <=> $v($y)) * ($asc ? 1 : -1); });
if (($_GET['csv'] ?? '') === '1' && $z && !$apiError) { // كل الحملات المطابقة للتصفية، لا الصفحة المعروضة وحدها
    header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename="campaigns-' . fmt_date('now', 'Y-m-d') . '.csv"'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); $safe = function ($s) { return is_string($s) && preg_match('/^[=+\-@\t\r]/', $s) ? "'" . $s : $s; };
    fputcsv($o, [t('الحملة'), t('الحساب'), t('المنصة'), t('الحالة'), t('العملة'), t('الميزانية'), t('نوع الميزانية'), t('الإنفاق'), t('مرات الظهور'), t('النقرات'), t('نسبة النقر') . ' %', t('تكلفة النقرة'), t('النتائج'), t('تكلفة الألف ظهور'), t('تكلفة النتيجة'), t('درجة الصحة')], ',', '"', '');
    foreach ($list as $c) { $m = $c['metrics']; $b = $c['campaignBudget'] ?? $c['budget'] ?? []; $sp = (float)($m['spend'] ?? 0); $im = (int)($m['impressions'] ?? 0); $rs = (float)ads_results($m); $ba = (float)($b['amount'] ?? 0);
        fputcsv($o, array_map($safe, [(string)($c['campaignName'] ?? $c['platformCampaignId'] ?? ''), (string)($c['platformAdAccountName'] ?? $c['platformAdAccountId'] ?? ''), ads_platform_label((string)($c['platform'] ?? '')), html_entity_decode(strip_tags(ads_status_badge((string)($c['status'] ?? '')))), (string)($c['currency'] ?? ''), $ba > 0 ? $ba : '', $ba > 0 ? (($b['type'] ?? 'daily') === 'lifetime' ? t('إجمالية') : t('يومية')) : '',
            round($sp, 2), $im, (int)($m['clicks'] ?? 0), round((float)$m['ctr'], 4), round((float)$m['cpc'], 4), $rs, $im ? round($sp / $im * 1000, 2) : '', $rs > 0 ? round($sp / $rs, 2) : '', $read[(string)($c['platform'] ?? '') . '|' . (string)($c['platformCampaignId'] ?? '')]['score'] ?? '']), ',', '"', ''); }
    fclose($o); exit;
}
$pins = ads_me()['pins']; if ($pins) { $pk = function ($c) use ($pins) { return in_array(($c['platform'] ?? '') . '|' . ($c['platformCampaignId'] ?? ''), $pins, true); }; $list = array_merge(array_filter($list, $pk), array_filter($list, function ($c) use ($pk) { return !$pk($c); })); } // المثبتة أولًا مهما كان الترتيب
$perPage = 50; $pages = max(1, (int)ceil(count($list) / $perPage)); $pg = min($pg, $pages);
$campaigns = array_slice($list, ($pg - 1) * $perPage, $perPage);
$pagination = ['total' => count($list), 'pages' => $pages];

// ما تحتاجه الواجهة عن كل الحملات المطابقة: التنبيهات، والتوزيع، والتجميع، وصفوف المستشار
$href = function ($c) use ($range, $back) { return url('ad_campaign', ['id' => (string)($c['platformCampaignId'] ?? ''), 'pf' => (string)($c['platform'] ?? ''), 'r' => $range, 'ret' => $back]); };
$attn = []; foreach ($all as $c) { $k = (string)($c['platform'] ?? '') . '|' . (string)($c['platformCampaignId'] ?? ''); if (empty($read[$k]['iss'])) continue; $red = 0; foreach ($read[$k]['iss'] as $x) $red = max($red, $x[0]);
    $attn[] = ['id' => (string)($c['platformCampaignId'] ?? ''), 'n' => (string)($c['campaignName'] ?? $c['platformCampaignId'] ?? ''), 'red' => $red, 's' => (float)($c['metrics']['spend'] ?? 0), 't' => array_column($read[$k]['iss'], 1), 'do' => (string)(array_column(array_filter($read[$k]['iss'], function ($x) use ($red) { return $x[0] === $red; }), 2)[0] ?? ''), 'h' => $href($c)]; }
usort($attn, function ($x, $y) { return [$y['red'], $y['s']] <=> [$x['red'], $x['s']]; }); $attnN = count($attn); $attn = array_slice($attn, 0, 40);
$dist = []; $kindC = array_sum(array_column($totals, 'conversions')) > 0 ? 'conversions' : 'engagement'; // نوع نتيجة واحد لا يُخلط بغيره
foreach (count($totals) === 1 ? ['spend', 'clicks', $kindC] : ['clicks', $kindC] as $mk) {
    $x = []; foreach ($list as $c) if (($v = (float)($c['metrics'][$mk] ?? 0)) > 0) $x[] = [(string)($c['platformCampaignId'] ?? ''), (string)($c['campaignName'] ?? $c['platformCampaignId'] ?? ''), $v, $href($c)];
    usort($x, function ($a, $b) { return $b[2] <=> $a[2]; }); $dist[$mk] = ['tot' => array_sum(array_column($x, 2)), 'n' => count($x), 'top' => array_slice($x, 0, 5)]; if ($dist[$mk]['tot'] > 0 && array_sum(array_column($dist[$mk]['top'], 2)) < .25 * $dist[$mk]['tot']) unset($dist[$mk]); // إنفاق موزّع على حملات كثيرة: الشريط كله «البقية»
}
$grpT = []; foreach ($list as $c) foreach (['accn' => (string)($c['platformAdAccountName'] ?? ''), 'pf' => (string)($c['platform'] ?? ''), 'st' => (string)($c['status'] ?? '')] as $gk => $gv) {
    $cu = (string)($c['currency'] ?? ''); $grpT[$gk][$gv]['n'] = ($grpT[$gk][$gv]['n'] ?? 0) + 1; $grpT[$gk][$gv]['t'][$cu] = round(($grpT[$gk][$gv]['t'][$cu] ?? 0) + (float)($c['metrics']['spend'] ?? 0), 2); }
if ($z && !$apiError) ads_names_put($all); $since = $z && !$apiError ? adw_since($all) : null;
$bad = 0; $alw0 = $adAccounts && $z ? ads_allowed_ids($z) : null; $hRows = $adAccounts; foreach ($hRows as &$hr) { $hr['accounts'] = array_values(array_filter((array)$hr['accounts'], function ($a) use ($alw0) { return $alw0 === null || in_array((string)($a['id'] ?? ''), $alw0, true); })); if ($hr['error']) $bad++; foreach ($hr['accounts'] as $a) if (adw_state($a)[0]) $bad++; } unset($hr);
$usableCount = 0;
foreach ($adAccounts as $row) {
    foreach ($row['accounts'] as $a) if (ads_account_usable($a)) $usableCount++;
}

render(t('الحملات الإعلانية'), 'ads', function () use ($since, $bad, $hRows, $href, $tag, $tagL, $mine, $mineN, $z, $apiError, $adAccounts, $campaigns, $pagination, $platform, $adAcc, $accList, $status, $range, $cmp, $pg, $totals, $usableCount, $from, $to, $prev, $prevOk, $prevMore, $pFrom, $pTo, $more, $stc, $sq, $sort, $asc, $connections, $all, $list, $read, $attn, $attnN, $dist, $kindC, $grpT, $dataAt, $pins, $back) {
    if (!$z) { no_api_box(); return; }
    $q = function (array $over = []) use ($platform, $adAcc, $status, $range, $cmp, $sq, $sort, $asc, $mine, $tag) {
        return url('ad_builder', array_filter($over + ['mine' => $mine ? 1 : null, 'tag' => $tag, 'pf' => $platform, 'acc' => $adAcc, 'st' => $status, 'r' => $range, 'c' => $cmp, 'q' => $sq, 'sort' => $sort, 'dir' => $asc && $sort !== '' ? 'asc' : null], function ($v) { return $v !== '' && $v !== null; }));
    };
    $pager = function (bool $top) use ($pagination, $pg, $q): string {
        $n = (int)($pagination['pages'] ?? 1); if ($n < 2) return ''; $h = '<nav class="ads-pg' . ($top ? ' top' : '') . '" aria-label="' . e(t('صفحات الحملات')) . '">';
        $h .= $pg > 1 ? '<a href="' . e($q(['pg' => $pg - 1])) . '">' . e(t('السابق')) . '</a>' : '<span class="off">' . e(t('السابق')) . '</span>';
        for ($i = 1; $i <= $n; $i++) { if ($i === 1 || $i === $n || abs($i - $pg) < 2) $h .= $i === $pg ? '<b aria-current="page">' . $i . '</b>' : '<a href="' . e($q(['pg' => $i])) . '" aria-label="' . e(t('صفحة %s', $i)) . '">' . $i . '</a>'; elseif (abs($i - $pg) === 2) $h .= '<span>…</span>'; }
        return $h . ($pg < $n ? '<a href="' . e($q(['pg' => $pg + 1])) . '">' . e(t('التالي')) . '</a>' : '<span class="off">' . e(t('التالي')) . '</span>') . '</nav>';
    };
    ?>
    <div class="space-y-5">
      <div class="ui-head">
        <p class="!mt-0"><?= e(t('كل حملاتك على المنصات المربوطة: الإنفاق والنتائج والحالة في مكان واحد.')) ?></p>
        <div class="flex flex-wrap gap-2">
          <?php pa_start(); ?><?php if ($all): ?><a href="<?= e(url('ad_report', ['r' => $range])) ?>" class="btn-ghost"><?= ui_icon('file', 'w-4 h-4') ?><?= e(t('تقرير')) ?></a><a href="<?= e(url('ad_builder', array_filter(['view' => 'ads', 'r' => $range, 'pf' => $platform, 'acc' => $adAcc], 'strlen'))) ?>" class="btn-ghost"><?= ui_icon('image', 'w-4 h-4') ?><?= e(t('معرض الإعلانات')) ?></a><?php endif; ?>
          <?php if (ada_on((int)ws('id')) || ada_owner((int)ws('id'))): $apN = ada_on((int)ws('id')) ? ada_pending((int)ws('id')) : 0; ?><a href="<?= e(url('ad_builder', ['view' => 'approvals'])) ?>" class="btn-ghost"><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('اعتماد الحملات')) ?><?php if ($apN): ?> <b class="rounded-full bg-amber-100 text-amber-900 px-2 text-xs"><?= $apN ?></b><?php endif; ?></a><?php endif; ?>
          <a href="<?= e(url('ad_builder', ['view' => 'plan'])) ?>" class="btn-ghost"><?= ui_icon('money', 'w-4 h-4') ?><?= e(t('خطة الإنفاق')) ?></a>
          <?php if ($all && ads_sales_ok()): ?><a href="<?= e(url('ad_builder', ['view' => 'results', 'r' => $range])) ?>" class="btn-ghost"><?= ui_icon('users', 'w-4 h-4') ?><?= e(t('العملاء من كل حملة')) ?></a><?php endif; ?>
          <a href="<?= e(url('ad_builder', ['view' => 'library'])) ?>" class="btn-ghost"><?= ui_icon('search', 'w-4 h-4') ?><?= e(t('إعلانات المنافسين')) ?></a>
          <button type="button" data-cp-toggle class="btn-ghost cp-inline"><?= ui_icon('spark', 'w-4 h-4') ?><?= e(t('المساعد الذكي')) ?></button>
          <a href="<?= e(url('leads')) ?>" class="btn-ghost"><?= e(t('العملاء المحتملون من الإعلانات')) ?></a>
          <?php if (can('ads.spend')): ?><a href="<?= e(url('ad_builder', ['new' => 1])) ?>" class="btn-primary"><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('حملة جديدة')) ?></a><?php endif; ?><?php pa_end(); ?>
        </div>
      </div>
      <?php if ($apiError) error_box($apiError); ?>
      <?= ads_notes_html(array_map(function ($row) { return $row['error'] ? ($row['conn']['displayName'] ?? $row['conn']['username'] ?? ads_platform_label((string)$row['conn']['platform'])) . ': ' . $row['error'] : ''; }, array_values($adAccounts))) ?>


      <?php $oz = []; foreach ($hRows as $row) $oz += ads_other_zones(array_filter((array)$row['accounts'], function ($a) use ($accList) { return ads_account_usable($a) && (!$accList || in_array((string)$a['id'], $accList, true)); }), site_timezone()); if ($oz && $all): $o3 = []; foreach (array_slice($oz, 0, 3, true) as $on => $ot) $o3[] = '«' . $on . '»: ' . $ot; ?><p id="ads-tz" class="text-sm rounded-xl border border-ink-200 bg-ink-50 text-ink-700 px-4 py-2.5"><?= e(t('توقيت شركتك %s، وتوقيت حسابات الإعلانات مختلف (%s). تحسب المنصة اليوم بتوقيت الحساب، لذلك قد يختلف رقم «اليوم» و«أمس» عن مدير الإعلانات.', site_timezone(), implode('، ', $o3) . (count($oz) > 3 ? '…' : ''))) ?></p><?php endif; ?>
      <?php if (!$all && !$apiError && !$usableCount) { ads_empty_state($connections); if (!$adAccounts || !$platform && !$accList) { echo '</div>'; return; } } ?>

      <!-- الفلاتر -->
      <div class="sticky top-16 z-30 -mx-1 px-1 py-2 bg-ink-50/85 backdrop-blur" id="ads-bar">
        <div class="card px-3 py-2 flex flex-wrap items-center gap-2">
          <div class="tb p-0.5 gap-0.5 ads-rng">
            <?php foreach (ads_date_presets() as $k => $v): ?><a href="<?= e($q(['r' => $k, 'pg' => null])) ?>" class="h-8 px-3 rounded-lg text-xs flex items-center whitespace-nowrap <?= (string)$k === $range ? 'bg-white shadow-sm text-ink-900 font-medium' : 'text-ink-600 hover:bg-ink-100' ?>"><?= e($v) ?></a><?php endforeach; ?>
          </div>
          <?= ads_range_form(['p' => 'ad_builder', 'c' => $cmp, 'pf' => $platform, 'acc' => $adAcc, 'st' => $status, 'q' => $sq, 'sort' => $sort, 'dir' => $asc && $sort !== '' ? 'asc' : ''], $range, $from, $to) ?>
<?php
            // فلتر واحد: المنصات والحسابات معًا في نافذة منبثقة
            $grp = []; $gSeen = []; foreach ($adAccounts as $row) { $pfk = (string)($row['conn']['platform'] ?? ''); foreach ($row['accounts'] as $a) { if (!ads_account_usable($a) && !in_array((string)$a['id'], $accList, true)) continue; if (isset($gSeen[(string)$a['id']])) continue; $gSeen[(string)$a['id']] = 1; $grp[$pfk][] = $a; } }
            $nAll = array_sum(array_map('count', $grp)); $nSel = count($accList);
            $selPf = []; foreach ($grp as $pfk => $as) foreach ($as as $a) if (in_array((string)$a['id'], $accList, true)) $selPf[$pfk] = 1;
            $lbl = !$nSel && !$platform ? t('كل الحسابات') : ($nSel ? t('%s من %s حسابات', $nSel, $nAll) : ads_platform_label($platform));
          ?>
          <?php if ($nAll || $nSel || $platform): /* القائمة لحسابات الإعلانات فقط: تختفي إن لم يوجد حساب إعلانات */ ?>
          <button type="button" class="af-btn<?= $nSel || $platform ? ' on' : '' ?>" data-ux="open" data-ux-to="#af-dlg">
            <span class="af-ics"><?php foreach ($nSel ? array_keys($selPf) : ($platform ? [$platform] : array_keys($grp)) as $pfk): ?><span><?= platform_icon($pfk, 'w-4 h-4') ?></span><?php endforeach; ?></span>
            <span class="truncate"><?= e($lbl) ?></span><?= ui_icon('chevron-down', 'w-3.5 h-3.5 opacity-60') ?>
          </button>
          <dialog id="af-dlg" class="af-dlg" aria-label="<?= e(t('تصفية الحملات')) ?>" data-ux="shade">
            <form method="get" class="af-form">
              <input type="hidden" name="p" value="ad_builder"><input type="hidden" name="r" value="<?= e($range) ?>"><?php if ($cmp !== ''): ?><input type="hidden" name="c" value="<?= e($cmp) ?>"><?php endif; ?><?php if ($sort !== ''): ?><input type="hidden" name="sort" value="<?= e($sort) ?>"><?php if ($asc): ?><input type="hidden" name="dir" value="asc"><?php endif; endif; if ($sq !== ''): ?><input type="hidden" name="q" value="<?= e($sq) ?>"><?php endif; if ($status): ?><input type="hidden" name="st" value="<?= e($status) ?>"><?php endif; ?>
              <header class="af-head"><div><b><?= e(t('تصفية الحملات')) ?></b><small><?= e(t('اختر منصة كاملة أو حسابات بعينها')) ?></small></div><button type="button" class="af-x" data-ux="close" aria-label="<?= e(t('إغلاق')) ?>">✕</button></header>
              <?php if ($nAll > 6): ?><input type="search" class="input af-q" aria-label="<?= e(t('ابحث عن حساب…')) ?>" placeholder="<?= e(t('ابحث عن حساب…')) ?>"><?php endif; ?>
              <div class="af-body">
                <?php foreach ($grp as $pfk => $as): $allOn = !array_diff(array_map(function ($a) { return (string)$a['id']; }, $as), $accList) && $nSel; ?>
                  <section class="af-grp">
                    <label class="af-pf"><input type="checkbox" class="af-all" <?= $allOn ? 'checked' : '' ?>><span class="af-pfi"><?= platform_icon($pfk, 'w-5 h-5') ?></span><b><?= e(ads_platform_label($pfk)) ?></b><em><?= e(t('%s حساب', count($as))) ?></em></label>
                    <?php foreach ($as as $a): ?>
                      <label class="af-acc"><input type="checkbox" name="acc[]" value="<?= e($a['id']) ?>" <?= in_array((string)$a['id'], $accList, true) ? 'checked' : '' ?>><span class="min-w-0"><b class="truncate"><?= e($a['name'] ?? $a['id']) ?></b><small dir="ltr"><?= e($a['id'] . (!empty($a['currency']) ? ' · ' . $a['currency'] : '')) ?></small></span></label>
                    <?php endforeach; ?>
                  </section>
                <?php endforeach; if (!$grp): ?><p class="text-sm text-ink-500 p-4"><?= e(t('لا توجد حسابات إعلانات مربوطة.')) ?></p><?php endif; ?>
              </div>
              <footer class="af-foot"><span class="af-n" data-all="<?= e(t('كل الحسابات')) ?>" data-fmt="<?= e(t('%s محدد')) ?>"></span><a class="btn-ghost" href="<?= e($q(['acc' => null, 'pf' => null, 'pg' => null])) ?>"><?= e(t('مسح')) ?></a><button class="btn-primary"><?= e(t('تطبيق')) ?></button></footer>
            </form>
          </dialog>
          <?php endif; ?>
          <script<?= csp_nz() ?>>function afCount(f){var n=f.querySelectorAll('.af-acc input:checked').length,s=f.querySelector('.af-n');s.textContent=n?s.dataset.fmt.replace('%s',n):s.dataset.all;}(function(f){if(!f)return;afCount(f);
            f.addEventListener('change',function(e){var g=e.target.closest('.af-grp'),a=g&&g.querySelector('.af-all');if(!a)return;if(e.target===a)g.querySelectorAll('.af-acc input').forEach(function(c){c.checked=a.checked});else a.checked=!g.querySelector('.af-acc input:not(:checked)');afCount(f)});
            f.addEventListener('submit',function(){if(!f.querySelector('.af-acc input:not(:checked)'))f.querySelectorAll('.af-acc input').forEach(function(c){c.disabled=true})});
            var s=f.querySelector('.af-q');if(s)s.addEventListener('input',function(){var v=s.value.toLowerCase();f.querySelectorAll('.af-acc').forEach(function(l){l.hidden=!!v&&l.textContent.toLowerCase().indexOf(v)<0})});
          })(document.querySelector('#af-dlg form'));</script>
          <?php $vw = ads_me()['views']; $has = $platform !== '' || $accList || $status !== '' || $sq !== '' || $cmp !== '' || $sort !== '' || $range !== '30'; if ($vw || $has): ?>
          <details class="ads-cr ads-vw"><summary><?= ui_icon('filter', 'w-4 h-4') ?><span><?= e(t('تصفياتي')) ?><?= $vw ? ' (' . count($vw) . ')' : '' ?></span></summary><div>
            <?php foreach ($vw as $x): $xn = (string)($x['n'] ?? ''); $xv = array_filter(array_intersect_key((array)($x['v'] ?? []), array_flip(['pf', 'acc', 'st', 'r', 'c', 'q', 'sort', 'dir'])), 'is_string'); ?><div class="flex items-center gap-1"><a href="<?= e(url('ad_builder', $xv)) ?>" dir="auto" class="flex-1 min-w-0 truncate rounded-lg px-2 py-2 text-sm hover:bg-ink-100"><?= e($xn) ?></a><form method="post" action="<?= e(str_replace('p=ad_builder', 'p=ads', $back)) ?>" data-no-ajax data-confirm="<?= e(t('حذف التصفية «%s»؟', $xn)) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="view_del"><input type="hidden" name="n" value="<?= e($xn) ?>"><button class="grid place-items-center w-9 h-9 rounded-lg text-ink-500 hover:bg-ink-100" aria-label="<?= e(t('حذف %s', $xn)) ?>">✕</button></form></div><?php endforeach; ?>
            <?php if ($has): ?><form method="post" action="<?= e(str_replace('p=ad_builder', 'p=ads', $back)) ?>" data-no-ajax class="grid gap-2<?= $vw ? ' border-t border-ink-100 pt-3' : '' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="view_add"><label><?= e(t('اسم التصفية الحالية')) ?><input name="n" class="input" maxlength="40" required></label><button class="btn-primary"><?= e(t('حفظ')) ?></button></form><?php else: ?><p class="text-xs text-ink-600"><?= e(t('اختر تصفية أو ترتيبًا، ثم عُد هنا لحفظه.')) ?></p><?php endif; ?>
          </div></details><?php endif; ?>
          <span class="text-xs text-ink-500 ms-auto"><?= e(ads_period_text($from, $to)) ?></span>
          <span class="text-xs text-ink-500 inline-flex items-center gap-1" id="ads-upd" data-at="<?= (int)$dataAt ?>"><span><?= e(t('آخر تحديث: %s', fmt_date('@' . (int)$dataAt, 'H:i'))) ?></span><a href="<?= e($q(['refresh' => 1, 'pg' => $pg > 1 ? $pg : null])) ?>" class="inline-grid place-items-center w-8 h-8 rounded-lg hover:bg-ink-100" title="<?= e(t('تحديث الأرقام الآن')) ?>" aria-label="<?= e(t('تحديث الأرقام الآن')) ?>"><?= ui_icon('refresh', 'w-4 h-4') ?></a></span>
          <?php if ($hRows): ?><button type="button" class="tb h-9 px-3 text-xs inline-flex items-center gap-1.5" id="adw-o" data-u="<?= e(url('ad_builder', ['syncs' => 1])) ?>" data-err="<?= e(t('لم نعرف وقت آخر وصول')) ?>"><?= ui_icon($bad ? 'alert' : 'plug', 'w-4 h-4' . ($bad ? ' text-amber-700' : '')) ?><?= e(t('حالة الربط')) ?><?php if ($bad): ?> <b class="tabular-nums"><?= (int)$bad ?></b><?php endif; ?></button><?php endif; ?>
          <button type="button" id="ads-help" class="tb !hidden lg:!inline-flex w-9 h-9 justify-center text-sm font-semibold text-ink-500" aria-label="<?= e(t('اختصارات لوحة المفاتيح')) ?>" title="<?= e(t('اختصارات لوحة المفاتيح')) ?> (?)">?</button>
        </div>
      </div>

      <?php if ($hRows) adw_dialog($hRows, $q); ?>
      <?= adw_since_html($since, $href) ?>
      <!-- أرقام الفترة لكل الحملات المطابقة للحساب والمنصة، ثم التصفية بالحالة -->
      <?php if ($all):
        $byCur = $totals; uasort($byCur, function ($x, $y) { return $y['spend'] <=> $x['spend']; });
        $sum = ['impressions' => 0, 'clicks' => 0, 'conversions' => 0, 'engagement' => 0]; $psum = $sum; foreach ($totals as $tt) foreach ($sum as $k => $_) { $sum[$k] += $tt[$k]; $psum[$k] += $tt['p'][$k]; }
        $ctr = $sum['impressions'] > 0 ? 100 * $sum['clicks'] / $sum['impressions'] : 0; ?>
      <?php if ($more): ?><p class="text-sm rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-2.5" role="status"><?= e(t('لديك أكثر من %s حملة، والأرقام أدناه لأولها فقط. اختر حسابًا أو منصة لأرقام كاملة.', count($all))) ?></p><?php endif; ?>
      <?php if (count($list) !== count($all)): ?><p class="text-xs text-ink-500" role="status"><?= e(t('الأرقام للحملات المطابقة فقط: %s من %s.', count($list), count($all))) ?></p><?php endif; ?>
      <div class="ui-kpis" id="ads-kpi">
        <div class="ui-kpi"><span><?= e(t('الإنفاق')) ?> <button type="button" class="adq" data-adq="spend" data-t="<?= e(t('الإنفاق')) ?>" title="<?= e(t('شرح الرقم')) ?>" aria-label="<?= e(t('شرح الرقم') . ': ' . t('الإنفاق')) ?>">?</button></span>
          <?php foreach ($byCur as $cur => $tt): // كل عملة في سطر: لا تُجمع ولا تُخفى ?><b dir="ltr" class="text-start" <?= count($byCur) > 1 ? 'style="font-size:1.1rem"' : '' ?>><?= e(ads_money($tt['spend'], $cur ?: null)) ?></b><?php endforeach; if (!$byCur): ?><b>0</b><?php endif; ?>
          <?php $cmpOk = $prevOk && !$prevMore && !$more; if ($cmpOk && count($byCur) === 1): $tt = reset($byCur); ?><span title="<?= e(t($cmp !== '' ? 'فترة المقارنة: %s' : 'الفترة السابقة: %s', ads_money($tt['prev'], (string)key($byCur)))) ?>"><?= ads_delta_html($tt['spend'], $tt['prev'], 0) ?></span><?php endif; ?></div>
        <div class="ui-kpi"><span><?= e(t('مرات الظهور')) ?> <button type="button" class="adq" data-adq="impressions" data-t="<?= e(t('مرات الظهور')) ?>" title="<?= e(t('شرح الرقم')) ?>" aria-label="<?= e(t('شرح الرقم') . ': ' . t('مرات الظهور')) ?>">?</button></span><b><?= e(ads_num($sum['impressions'])) ?></b><?php if ($cmpOk): ?><span><?= ads_delta_html($sum['impressions'], $psum['impressions'], 0) ?></span><?php endif; ?></div>
        <div class="ui-kpi"><span><?= e(t('النقرات')) ?> <button type="button" class="adq" data-adq="clicks" data-t="<?= e(t('النقرات')) ?>" title="<?= e(t('شرح الرقم')) ?>" aria-label="<?= e(t('شرح الرقم') . ': ' . t('النقرات')) ?>">?</button></span><b><?= e(ads_num($sum['clicks'])) ?></b><?php if ($cmpOk): ?><span><?= ads_delta_html($sum['clicks'], $psum['clicks'], 1) ?></span><?php endif; ?><span><?= e(t('نسبة النقر')) ?> <bdi dir="ltr"><?= e(number_format($ctr, 2)) ?>%</bdi></span></div>
        <div class="ui-kpi"><span><?= e(t('التحويلات')) ?> <button type="button" class="adq" data-adq="conversions" data-t="<?= e(t('التحويلات')) ?>" title="<?= e(t('شرح الرقم')) ?>" aria-label="<?= e(t('شرح الرقم') . ': ' . t('التحويلات')) ?>">?</button></span><b><?= e(ads_num($sum['conversions'])) ?></b><?php if ($cmpOk): ?><span><?= ads_delta_html($sum['conversions'], $psum['conversions'], 1) ?></span><?php endif; ?><span><?= e(t('والتفاعلات %s', ads_num($sum['engagement']))) ?></span></div>
        <?php $cprs = array_filter($byCur, function ($x) { return $x['rn'] > 0; }); ?>
        <div class="ui-kpi" title="<?= e(t('إنفاق حملات النتائج ÷ نتائجها. حملات الوعي والزيارات لا تدخل فيها.')) ?>"><span><?= e(t('تكلفة النتيجة')) ?> <button type="button" class="adq" data-adq="cpr" data-t="<?= e(t('تكلفة النتيجة')) ?>" title="<?= e(t('شرح الرقم')) ?>" aria-label="<?= e(t('شرح الرقم') . ': ' . t('تكلفة النتيجة')) ?>">?</button></span><?php if (!$cprs): ?><b>-</b><span><?= e(t('لا نتائج في هذه الفترة')) ?></span><?php endif; ?>
          <?php foreach ($cprs as $cur => $tt): ?><b dir="ltr" class="text-start" <?= count($cprs) > 1 ? 'style="font-size:1.1rem"' : '' ?>><?= e(ads_money($tt['rs'] / $tt['rn'], $cur ?: null)) ?></b><?php endforeach; ?>
          <?php if ($cmpOk && count($cprs) === 1 && ($tt = reset($cprs))): ?><span><?= ads_delta_html($tt['rs'] / $tt['rn'], $tt['prn'] > 0 ? $tt['prs'] / $tt['prn'] : 0, -1) ?></span><?php endif; ?></div>
      </div>
      <?php if ($cmpOk || $cmp !== ''): $dl = function ($a, $b) { return (int)(new DateTime($a))->diff(new DateTime($b))->days; }; ?>
      <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-500 !mt-2"><span><?= e($cmpOk ? t('النسب مقارنة بالفترة %s.', ads_period_text($pFrom, $pTo)) : t('لا توجد أرقام كاملة للفترة %s، فلا مقارنة.', ads_period_text($pFrom, $pTo))) ?><?= $cmpOk && $cmp !== '' && $dl($from, $to) !== $dl($pFrom, $pTo) ? ' ' . e(t('الفترتان مختلفتا الطول، فقارن نسبة النقر والتكلفة لا المجاميع.')) : '' ?></span>
        <?= ads_cmp_form(['p' => 'ad_builder', 'r' => $range, 'pf' => $platform, 'acc' => $adAcc, 'st' => $status, 'q' => $sq, 'sort' => $sort, 'dir' => $asc && $sort !== '' ? 'asc' : ''], $cmp, $pFrom, $pTo, $q(['c' => null, 'pg' => null])) ?><?php $ya = ads_year_ago($from, $to); if ($cmp !== $ya): ?><a class="link inline-flex items-center min-h-[32px]" href="<?= e($q(['c' => $ya, 'pg' => null])) ?>"><?= e(t('قارن بالسنة الماضية')) ?></a><?php endif; ?></div><?php endif; ?>
      <?php if ($finA = ads_fin_accounts($hRows)): ?><div class="!mt-1"><button type="button" id="ads-fin" class="link text-sm min-h-[32px]"><?= e(t('رصيد حسابات Meta')) ?></button></div><?php endif; ?>
      <nav class="ui-tabs" id="ads-st" aria-label="<?= e(t('حالة الحملة')) ?>">
        <?php $tabs = ['' => t('كل الحملات'), 'active' => t('نشطة'), 'paused' => t('متوقفة'), 'pending_review' => t('قيد المراجعة'), 'rejected' => t('مرفوضة'), 'completed' => t('منتهية'), 'error' => t('بها خطأ')];
        foreach ($tabs as $k => $l): if (!in_array($k, ['', 'active', 'paused', $status], true) && empty($stc[$k])) continue; ?>
          <a href="<?= e($q(['st' => $k ?: null, 'pg' => null])) ?>" <?= $k === $status ? 'aria-current="page"' : '' ?>><?= e($l) ?> <span class="text-ink-500 tabular-nums"><?= (int)($stc[$k] ?? 0) ?></span></a>
        <?php endforeach; if ($mineN || $mine): ?>
          <a href="<?= e($q(['mine' => $mine ? null : 1, 'st' => null, 'pg' => null])) ?>" aria-pressed="<?= $mine ? 'true' : 'false' ?>" class="ads-mine"><?= ui_icon('user', 'w-4 h-4') ?><?= e(t('المسندة إليّ')) ?> <span class="text-ink-500 tabular-nums"><?= (int)$mineN ?></span></a>
        <?php endif; ?>
      </nav>
      <?php if ($tagL || $tag !== ''): ?><div class="flex flex-wrap items-center gap-2 !mt-2 text-xs text-ink-600"><span><?= e(t('الوسوم')) ?></span><?php foreach (array_slice($tagL + ($tag !== '' ? [$tag => 0] : []), 0, 15, true) as $g => $gn): $g = (string)$g; ?><a class="ads-tag !min-h-[32px]" aria-pressed="<?= $g === $tag ? 'true' : 'false' ?>" href="<?= e($q(['tag' => $g === $tag ? null : $g, 'st' => null, 'pg' => null])) ?>"><bdi><?= e($g) ?></bdi>&nbsp;<?= (int)$gn ?></a><?php endforeach; ?></div><?php endif; ?>
      <?php endif; ?>

      <!-- محتاج انتباهك -->
      <section id="ads-attn" class="card p-4 hidden"></section>

      <!-- الحملات -->
      <section class="card overflow-hidden">
        <div id="ads-bulk" class="hidden sticky top-0 z-20 p-3 bg-brand-600 text-white flex flex-wrap items-center gap-2 text-sm"></div>
        <div class="p-4 border-b border-ink-200 flex items-center justify-between">
          <h2 class="font-bold text-ink-900"><?= e(t('الحملات')) ?> <span class="text-xs font-normal text-ink-500"><?= e(ads_count((int)($pagination['total'] ?? count($campaigns)), 'camp')) ?></span></h2>
          <?php if ($campaigns || $sq !== ''): ?><form method="get" class="relative w-64 max-w-full" role="search"><?php foreach (['p' => 'ad_builder', 'r' => $range, 'c' => $cmp, 'pf' => $platform, 'acc' => $adAcc, 'st' => $status, 'sort' => $sort, 'dir' => $asc ? 'asc' : ''] + ['mine' => $mine ? '1' : '', 'tag' => $tag] as $k => $v) if ($v !== ''): ?><input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>"><?php endif; ?><svg class="w-4 h-4 absolute top-1/2 -translate-y-1/2 start-3 text-ink-400" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24"><circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5"/></svg><input type="search" id="ads-q" name="q" value="<?= e($sq) ?>" maxlength="100" class="input !mt-0 !h-9 !py-0 ps-9 text-sm" aria-label="<?= e(t('ابحث في كل الحملات')) ?>" placeholder="<?= e(t('ابحث ثم اضغط Enter')) ?> (/)"></form><?php endif; ?>
        </div>
          <?php $newC = []; if (!$apiError) { $st = db()->prepare("SELECT name, platform, progress, data FROM ad_builds WHERE workspace_id = ? AND state = 'launched' AND updated_at > DATE_SUB(NOW(), INTERVAL 1 HOUR) ORDER BY updated_at DESC LIMIT 5"); $st->execute([(int)ws('id')]);
            $have = array_flip(array_map(function ($c) { return (string)($c['platformCampaignId'] ?? ''); }, $all)); $alw = acc_allowed() === null ? null : ads_allowed_ids($z);
            foreach ($st->fetchAll() as $r) { $id = (string)((json_decode((string)$r['progress'], true) ?: [])['ids']['campaign'] ?? ''); if ($alw !== null && !in_array((string)((json_decode((string)$r['data'], true) ?: [])['adAccountId'] ?? ''), $alw, true)) continue; if ($id !== '' && !isset($have[$id])) $newC[] = [$r['name'], url('ad_campaign', ['id' => $id] + ($r['platform'] === 'meta' ? [] : ['pf' => $r['platform'] === 'x' ? 'twitter' : $r['platform']]))]; } } ?>
          <?php foreach ($newC as $n): ?><p class="m-4 rounded-xl border border-brand-200 bg-brand-50 text-brand-800 px-4 py-3 text-sm" role="status"><?= e(t('أُطلقت «%s» وتظهر في القائمة خلال دقائق.', "\u{2068}" . $n[0] . "\u{2069}")) ?> <a class="link font-semibold" href="<?= e($n[1]) ?>"><?= e(t('افتحها الآن')) ?></a></p><?php endforeach; ?>
        <?php if (!$campaigns): ?>
          <?php $fil = $mine || $tag !== '' || $status !== '' || $platform !== '' || $accList || $sq !== ''; ?>
          <div class="ds-state m-4"><div class="ds-state-ico"><?= ui_icon('megaphone', 'w-7 h-7') ?></div>
            <div class="ds-state-title"><?= e($apiError ? t('تعذّر جلب الحملات') : ($fil ? t('لا توجد حملات تطابق التصفية') : t('لا توجد حملات في هذه الفترة'))) ?></div>
            <div class="ds-state-text"><?= e($apiError ? t('لا يعني هذا أن حملاتك توقفت. أعد المحاولة بعد قليل.') : t('الفترة: %s', ads_period_text($from, $to))) ?></div>
            <div class="mt-3 flex flex-wrap items-center justify-center gap-3"><?php if ($apiError): ?><a href="<?= e($q()) ?>" class="btn-ghost"><?= e(t('إعادة المحاولة')) ?></a><?php elseif ($fil): ?><a href="<?= e(url('ad_builder', array_filter(['r' => $range, 'c' => $cmp]))) ?>" class="btn-ghost"><?= e(t('مسح التصفية')) ?></a><?php elseif (can('ads.spend')): ?><a href="<?= e(url('ad_builder', ['new' => 1])) ?>" class="btn-primary"><?= e(t('أنشئ حملة')) ?></a><?php endif; ?></div>
          </div>
        <?php else: ?>
          <?= $pager(true) ?>
          <div class="overflow-x-auto">
            <table class="w-full text-sm" id="ads-table">
              <thead class="bg-ink-50 text-ink-600 text-xs">
                <tr>
                  <th class="p-3 w-8"><input type="checkbox" id="ads-all" aria-label="<?= e(t('اختر الكل')) ?>"></th>
                  <th class="text-start p-3"><?= e(t('الحملة')) ?></th>
                  <th class="text-start p-3"><?= e(t('الحالة')) ?></th>
                  <th class="text-start p-3"><?= e(t('الميزانية')) ?></th>
                  <?php foreach (['spend' => t('الإنفاق'), 'impressions' => t('الظهور'), 'clicks' => t('النقرات'), 'ctr' => t('نسبة النقر'), 'cpc' => t('تكلفة النقرة'), 'results' => t('النتائج')] as $k => $l): $on = $sort === $k; ?>
                  <th class="text-end p-3 whitespace-nowrap ads-th" <?= $on ? 'aria-sort="' . ($asc ? 'ascending' : 'descending') . '"' : '' ?>><a class="hover:text-ink-900 <?= $on ? 'text-brand-700' : '' ?>" href="<?= e($q(['sort' => $k, 'dir' => $on && !$asc ? 'asc' : null, 'pg' => null])) ?>"><?= e($l) ?><span aria-hidden="true"> <?= $on ? ($asc ? '↑' : '↓') : '↕' ?></span></a></th>
                  <?php endforeach; ?>
                  <th class="p-3"><span class="sr-only"><?= e(t('إجراءات')) ?></span></th>
                </tr>
              </thead>
              <tbody class="divide-y divide-ink-100">
              <?php $tmS = adt_summary(array_column($campaigns, 'platformCampaignId')); $sal = []; if (ads_sales_ok()) try { [$sal] = ads_sales(array_column($campaigns, 'platformCampaignId'), $from, $to); } catch (Throwable $ex) { error_log('ads sales: ' . $ex->getMessage()); } ?>
              <?php foreach ($campaigns as $c):
                $m = $c['metrics'] ?? [];
                $cur = $c['currency'] ?? null;
                $cid = (string)($c['platformCampaignId'] ?? '');
                $cpf = (string)($c['platform'] ?? '');
                $budget = $c['campaignBudget'] ?? $c['budget'] ?? null;
                $st = (string)($c['status'] ?? '');
                $detail = url('ad_campaign', ['id' => $cid, 'pf' => $cpf, 'r' => $range, 'ret' => $q(['pg' => $pg > 1 ? $pg : null])]);
                ?>
                <?php $pm = $prev[$cid] ?? null; $bAmt = (float)($budget['amount'] ?? 0); $bT = ($budget['type'] ?? 'daily') === 'lifetime' ? 'lifetime' : 'daily'; $bTs = ads_budget_types($cpf, $bT); $rd = $read[$cpf . '|' . $cid] ?? ['g' => '', 'score' => null, 'ctr' => 0, 'cpc' => 0, 'hl' => '']; ?>
                <tr class="ads-row align-top hover:bg-ink-50 transition cursor-pointer" data-id="<?= e($cid) ?>" data-pf="<?= e($cpf) ?>" data-st="<?= e($st) ?>" data-cur="<?= e((string)$cur) ?>" data-name="<?= e($c['campaignName'] ?? $cid) ?>" data-acc="<?= e((string)($c['platformAdAccountId'] ?? '')) ?>" data-kind="<?= e(ads_result_kind($m)) ?>" data-accn="<?= e((string)($c['platformAdAccountName'] ?? '')) ?>"
                  data-m="<?= e(json_encode([(float)($m['spend'] ?? 0), (int)($m['impressions'] ?? 0), (int)($m['clicks'] ?? 0), (float)($m['ctr'] ?? 0), (float)($m['cpc'] ?? 0), (float)ads_results($m)])) ?>" data-detail="<?= e($detail) ?>"
                  data-b="<?= e(json_encode($budget && $bAmt > 0 ? [$bAmt, $bT, !empty($c['campaignBudget']) && $bTs, $bTs, ads_budget_min($cpf, (string)$cur), !empty($c['campaignBudget'])] : null)) ?>" data-x="<?= e(json_encode(['score' => $rd['score'], 'ctr' => $rd['ctr'], 'cpc' => $rd['cpc'], 'hl' => $rd['hl'], 'g' => $rd['g'], 'life' => ads_whole_life($c, $from)])) ?>" data-p="<?= e(json_encode($pm ? [(float)($pm['spend'] ?? 0), (int)($pm['impressions'] ?? 0), (int)($pm['clicks'] ?? 0), (float)($pm['ctr'] ?? 0), (float)($pm['cpc'] ?? 0), ads_results($pm)] : null)) ?>" data-href="<?= e($detail) ?>" data-q="<?= e(mb_strtolower(($c['campaignName'] ?? '') . ' ' . ($c['platformAdAccountName'] ?? ''))) ?>" data-v="<?= e(json_encode([(float)($m['spend'] ?? 0), (int)($m['impressions'] ?? 0), (int)($m['clicks'] ?? 0), (float)($m['ctr'] ?? 0), (float)($m['cpc'] ?? 0), ads_results($m)])) ?>">
                  <td class="p-3"><input type="checkbox" class="ads-sel" value="<?= e($cid . '|' . $cpf) ?>" aria-label="<?= e(t('اختر %s', $c['campaignName'] ?? $cid)) ?>"></td>
                  <td class="p-3 min-w-[14rem]">
                    <?php $pn = in_array($cpf . '|' . $cid, $pins, true); ?><button type="button" class="ads-pin" data-pin="<?= e($cpf . '|' . $cid) ?>" aria-pressed="<?= $pn ? 'true' : 'false' ?>" aria-label="<?= e(t('تثبيت %s', $c['campaignName'] ?? $cid)) ?>" title="<?= e(t('تثبيت أول القائمة')) ?>"><?= ui_icon('star', 'w-4 h-4') ?></button><a href="<?= e($detail) ?>" class="font-semibold text-ink-900 hover:underline" dir="auto"><?= e($c['campaignName'] ?? $cid) ?></a>
                    <div class="text-xs text-ink-500 mt-0.5"><bdi><?= e(ads_platform_label($cpf)) ?></bdi> · <bdi><?= e($c['platformAdAccountName'] ?? $c['platformAdAccountId'] ?? '') ?></bdi> · <bdi><?= e(ads_count((int)($c['adCount'] ?? 0))) ?></bdi></div>
                    <?php if ($tm = $tmS[$cid] ?? null): ?><div class="ads-tm"><?php if ($tm['who'] !== ''): ?><span title="<?= e(t('مسؤول الحملة')) ?>"><?= ui_icon('user', 'w-3.5 h-3.5') ?><bdi><?= e($tm['who']) ?></bdi></span><?php endif; if ($tm['n']): ?><span<?= $tm['late'] ? ' class="late"' : '' ?>><?= ui_icon('check', 'w-3.5 h-3.5') ?><?= e($tm['late'] ? t('مهام مفتوحة: %s، متأخرة: %s', $tm['n'], $tm['late']) : t('مهام مفتوحة: %s', $tm['n'])) ?></span><?php endif; foreach ($tm['tags'] as $g): ?><a class="ads-tag" href="<?= e($q(['tag' => $g, 'pg' => null])) ?>"><bdi><?= e($g) ?></bdi></a><?php endforeach; ?></div><?php endif; ?>
                  </td>
                  <td class="p-3"><?= ads_status_badge($st) ?></td>
                  <td class="p-3 whitespace-nowrap"><span class="ads-budget"><?= e(ads_budget_text($budget, $cur)) ?></span></td>
                  <td class="p-3 text-end whitespace-nowrap font-medium"><?= e(ads_money($m['spend'] ?? 0, $cur)) ?></td>
                  <td class="p-3 text-end"><?= e(ads_num($m['impressions'] ?? 0)) ?></td>
                  <td class="p-3 text-end"><?= e(ads_num($m['clicks'] ?? 0)) ?></td>
                  <td class="p-3 text-end"><span class="ads-ctr rounded-md px-1.5 py-0.5" data-ctr="<?= (float)($m['ctr'] ?? 0) ?>"><?= e(number_format((float)($m['ctr'] ?? 0), 2)) ?>%</span></td>
                  <td class="p-3 text-end whitespace-nowrap"><?= (float)$m['cpc'] > 0 ? e(ads_money($m['cpc'], $cur)) : '-' ?></td>
                  <td class="p-3 text-end"><?= e(ads_num(ads_results($m))) ?><?php if (ads_result_kind($m) === 'engagement'): ?><div class="text-[11px] text-ink-500"><?= e(t('تفاعل')) ?></div><?php endif; ?><?php if (($sx = $sal[$cid] ?? null) && $sx['n']): ?><div class="text-xs text-ink-600 whitespace-nowrap"><?= e(t('محفوظون %s · مؤهلون %s · صفقات %s', $sx['n'], $sx['q'], $sx['w'])) ?></div><?php endif; ?></td>
                  <td class="p-3 whitespace-nowrap">
                    <?php if (($st === 'active' || $st === 'pending_review') && can('ads.spend')): ?>
                      <form method="post" data-confirm="<?= e(t('إيقاف هذه الحملة؟')) ?>">
                        <?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="paused">
                        <input type="hidden" name="campaign_id" value="<?= e($cid) ?>"><input type="hidden" name="platform" value="<?= e($cpf) ?>">
                        <button class="btn-ghost !py-1 !px-3"><?= e(t('إيقاف')) ?></button>
                      </form>
                    <?php elseif ($st === 'paused'): ?>
                      <?php if (can('ads.spend')): ?>
                        <details class="relative">
                          <summary class="btn-ghost !py-1 !px-3 cursor-pointer list-none"><?= e(t('تشغيل')) ?></summary>
                          <form method="post" class="absolute end-0 z-10 mt-1 w-72 card p-3 space-y-2 text-start">
                            <?= csrf_field() ?><input type="hidden" name="action" value="status"><input type="hidden" name="to" value="active">
                            <input type="hidden" name="campaign_id" value="<?= e($cid) ?>"><input type="hidden" name="platform" value="<?= e($cpf) ?>">
                            <?= ads_spend_confirm(t('أوافق على أن تبدأ هذه الحملة الإنفاق فعليًا. الميزانية: %s', ads_budget_text($budget, $cur))) ?>
                            <button class="btn-primary w-full"><?= e(t('تشغيل الحملة')) ?></button>
                          </form>
                        </details>
                      <?php else: ?>
                        <span class="text-xs text-ink-400"><?= e(t('التشغيل يتطلب صلاحية الإنفاق')) ?></span>
                      <?php endif; ?>
                    <?php endif; ?>
                    <a href="<?= e($detail) ?>" class="link text-xs block mt-1"><?= e(t('التفاصيل')) ?></a>
                    <?php if (can('ads.spend') && in_array($cpf, ['facebook', 'instagram'], true)): ?><a href="<?= e(url('ad_create', array_filter(['dup' => 1, 'dup_name' => $c['campaignName'] ?? '', 'dup_acc' => (string)($c['platformAdAccountId'] ?? ''), 'dup_cur' => $bAmt ? (string)($c['currency'] ?? '') : null, 'dup_budget' => $bAmt ?: null, 'dup_bt' => $budget['type'] ?? null]))) ?>" class="link text-xs block mt-1"><?= e(t('حملة جديدة بنفس الحساب والميزانية')) ?></a><?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div id="ads-empty" class="hidden p-6 text-center text-sm text-ink-600" role="status"><?= e(t('لا نتائج في هذه الصفحة. اضغط Enter للبحث في كل الحملات.')) ?></div>
          <?= $pager(false) ?>
        <?php endif; ?>
      </section>
      <!-- الإنفاق بكل عملة -->
      <?php if (count($totals) > 1): ?>
      <details class="card p-0 overflow-hidden group" id="ads-totals"><summary class="cursor-pointer list-none flex items-center gap-2 px-4 py-3 text-sm font-semibold text-ink-900"><?= e(t('الأرقام بكل عملة')) ?><?= ui_icon('chevron-down', 'w-4 h-4 ms-auto text-ink-400 transition group-open:rotate-180') ?></summary>
        <div class="overflow-x-auto"><table class="w-full text-sm"><thead class="bg-ink-50 text-ink-600 text-xs"><tr><?php foreach ([t('العملة'), t('الإنفاق'), t('مرات الظهور'), t('النقرات'), t('التحويلات'), t('التفاعلات')] as $h): ?><th class="text-start px-4 py-2"><?= e($h) ?></th><?php endforeach; ?></tr></thead><tbody class="divide-y divide-ink-100">
        <?php foreach ($totals as $cur => $tt): ?><tr><th class="text-start px-4 py-3" dir="ltr"><?= e($cur ?: '-') ?></th><?php foreach ([ads_money($tt['spend'], $cur ?: null), ads_num($tt['impressions']), ads_num($tt['clicks']), ads_num($tt['conversions']), ads_num($tt['engagement'])] as $v): ?><td class="px-4 py-3 tabular-nums"><bdi dir="ltr"><?= e($v) ?></bdi></td><?php endforeach; ?></tr><?php endforeach; ?>
        </tbody></table></div>
      </details>
      <?php endif; ?>

    </div>
    <script<?= csp_nz() ?>><?php $dn = (array)($_SESSION['ads_done'] ?? []); unset($_SESSION['ads_done']); ?>window.ADX2 = <?= json_encode(['done' => $dn, 'pages' => (int)($pagination['pages'] ?? 1), 'csvUrl' => $q(['csv' => 1, 'pg' => null]), 'csrf' => csrf_token(), 'canSpend' => can('ads.spend'), 'ui' => json_decode((string)setting('ads_ui_' . (int)($_SESSION['uid'] ?? 0), ''), true) ?: null, 'fx' => (json_decode((string)setting('ads_fx_' . (int)ws('id'), ''), true) ?: [])['r'] ?? null, 'pageN' => count($campaigns), 'range' => $range, 'period' => ads_date_presets()[$range] ?? ads_period_text($from, $to),
      'tot' => array_map(function ($x) use ($kindC) { return ['s' => $x['spend'], 'i' => $x['impressions'], 'c' => $x['clicks'], 'r' => $x[$kindC]]; }, $totals) ?: new stdClass(),
      'attn' => $attn, 'attnN' => $attnN, 'allN' => count($all), 'sure' => !$more && !$apiError && !array_filter(array_column($adAccounts, 'error')), 'grp' => $grpT ?: new stdClass(), 'n' => count($list), 'ws' => (int)ws('id'), 'today' => (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d'), 'pages' => (int)$pagination['pages'],
      'myCur' => countries()[ws_country()]['cur'] ?? 'USD', 'aiUrl' => url('ads'), 'repUrl' => url('ad_report', ['r' => $range]), 'bulkUrl' => url('ads', array_filter(['pf' => $platform, 'acc' => $adAcc, 'st' => $status, 'r' => $range, 'c' => $cmp])), 'campUrl' => url('ad_campaign'),
      's' => ['close' => t('إغلاق'), 'edit' => t('تعديل'), 'showAll' => t('عرض الكل (%s)'), 'attn' => t('ابدأ بهذه الحملات'), 'attnNone' => $all && !array_filter($all, function ($c) { return ($c['metrics']['impressions'] ?? 0) > 0 || strtolower((string)($c['status'] ?? '')) === 'active'; }) ? t('حملاتك متوقفة ولم تظهر لأحد في هذه الفترة. افتح الحملة لمراجعتها ثم شغّلها.') : t('لا ملاحظات على حملاتك (%s) في هذه الفترة', count($all)), 'attnPart' => t('لا ملاحظات على الحملات التي وصلتنا (%s). بعض الحملات لم تُجلب.', count($all)), 'attnCut' => t('أهم %s من %s'), 'grpN' => t('عدد الحملات: %s'), 'grpHere' => t('%s في هذه الصفحة'), 'useNo' => t('بدأت الحملة قبل هذه الفترة، فإنفاق الفترة وحده لا يكفي لحساب النسبة.'),
        'selected' => t('%s مختارة'), 'selPage' => t('اخترت حملات هذه الصفحة (%s من %s). انتقل بين الصفحات لتضيف غيرها، فالاختيار يبقى.'), 'selOther' => t('منها %s في صفحات أخرى'), 'selMax' => t('الحد 50 حملة في المرة الواحدة.'), 'moreCards' => t('عرض المزيد (%s)'), 'isNew' => t('جديد'), 'updAgo' => t('آخر تحديث قبل %s دقيقة'), 'updNow' => t('آخر تحديث الآن'), 'fxShared' => t('السعر محفوظ لكل أعضاء شركتك.'), 'pause' => t('إيقاف'), 'activate' => t('تشغيل…'), 'compare' => t('قارن'), 'clear' => t('إلغاء الاختيار'),
        'pauseOff' => t('خارج الصفحة الحالية:'), 'pauseQ' => t('إيقاف الحملات المختارة (%s)؟'), 'actTitle' => t('تشغيل الحملات المختارة'), 'actConfirm' => t('أوافق على أن تبدأ الحملات المختارة (%s) الإنفاق فعليًا.'), 'prog' => t('تم %s من %s'), 'left' => t('بقي ولم يُرسل. الشبكة انقطعت.'), 'unsure' => t('لم يصلنا تأكيد من المنصة. راجع حالتها بعد تحديث الصفحة.'), 'okd' => t('تم'), 'wait' => t('جارٍ التنفيذ…'), 'done' => t('حدّث الصفحة'), 'run' => t('تشغيل'), 'cancel' => t('إلغاء'),
        'cmpTitle' => t('مقارنة الحملات'), 'cmpMax' => t('اختار من 2 لـ 4 حملات للمقارنة'), 'metric' => t('المؤشر'),
        'cols' => [t('الصرف'), t('الظهور'), t('النقرات'), t('نسبة النقر'), t('تكلفة النقرة'), t('النتائج')], 'costRes' => t('تكلفة النتيجة'),
        'vsPrev' => $cmp !== '' ? t('عن فترة المقارنة') : t('مقارنة بالفترة اللي قبلها'), 'share' => t('%s من صرف حملات %s'),
        'quick' => t('نظرة سريعة'), 'open' => t('افتح التفاصيل كاملة'), 'loading' => t('بيحمّل...'), 'loadErr' => t('ما قدرناش نحمّل التفاصيل'),
        'ai' => t('حلّل الحملة دي بالذكاء الاصطناعي'), 'aiWait' => t('بيحلل الأرقام...'), 'aiErr' => t('التحليل فشل'),
        'budget' => t('الميزانية'), 'daily' => t('يوميًا'), 'lifetime' => t('إجمالي'), 'save' => t('حفظ'), 'editLater' => t('متابعة'),
        'score' => t('درجة الصحة'), 'scoreTip' => t('محسوبة بمقارنة الحملة بحملاتك على المنصة نفسها: نسبة النقر وتكلفة النقرة ووجود نتائج. وحملات الوعي والمشاهدات تُقاس بتكلفة الألف ظهور.'),
        'group' => t('تجميع'), 'gNone' => t('من غير تجميع'), 'gAcc' => t('بالحساب'), 'gPf' => t('بالمنصة'), 'gSt' => t('بالحالة'),
        'view' => t('العرض'), 'vTable' => t('جدول'), 'vCards' => t('كروت'), 'colsBtn' => t('الأعمدة'), 'csv' => t('تصدير CSV'),
        'cpm' => t('تكلفة الألف ظهور'), 'cpr' => t('تكلفة النتيجة'), 'use' => t('المصروف من الميزانية'),
        'bBudget' => t('الميزانية ±%'), 'bBudTitle' => t('تعديل ميزانية الحملات المختارة'), 'bBudSkip' => t('حملات لم تشملها لأن ميزانيتها على مستوى المجموعات: %s'), 'bBudConfirm' => t('أوافق على تعديل ميزانية الحملات المختارة (%s).'),
        'moreMenu' => t('المزيد'), 'stopAll' => t('وقّف كل الحملات'), 'stopTitle' => t('إيقاف طوارئ'), 'stopText' => t('ده هيوقف كل الحملات الشغالة في كل حسابات الإعلانات، مش بس اللي ظاهرة هنا. اكتب STOP للتأكيد.'),
        'fxTitle' => t('الإجمالي بعملة واحدة'), 'fxRate' => t('1 %s = كام %s؟'), 'fxTotal' => t('إجمالي الصرف تقريبًا'), 'fxNote' => t('بسعر الصرف اللي كتبته، مش سعر السوق'),
        
        'noCbo' => t('الميزانية على مستوى المجموعات'), 
        
        'gl' => ['ctr' => t('نسبة النقر (CTR): كم مرة نُقر إعلانك من كل 100 ظهور. متوسط حملاتك: %s. كلما ارتفعت كان إعلانك أكثر جذبًا.'),
          'cpc' => t('تكلفة النقرة (CPC): متوسط ما تدفعه مقابل كل نقرة. متوسط حملاتك بعملة %s: %s. الأقل أفضل.'),
          'cpm' => t('تكلفة الألف ظهور (CPM): بتدفع كام عشان إعلانك يظهر 1000 مرة. بتقيس غلاء الجمهور، مش جودة الإعلان.'),
          'cpr' => t('تكلفة النتيجة: الصرف ÷ النتايج (شراء، رسالة، تفاعل حسب هدف الحملة). ده أهم رقم لو هدفك مبيعات.'),
          'res' => t('النتايج: اللي الحملة اتعملت عشانه (تحويل أو تفاعل). إجمالي حملاتك: %s.'),
          'imp' => t('الظهور: عدد المرات اللي الإعلان ظهر فيها، حتى لو لنفس الشخص أكتر من مرة.')],
        'kSel' => t('اختيار الصف'), 'kQuick' => t('نظرة سريعة على الحملة')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script<?= csp_nz() ?>>window.ADS_SM = <?= json_encode(['T' => ads_small_strings($prevOk && !$prevMore && !$more), 'why' => ads_why($list, $prev, $prevOk && !$prevMore && !$more, $href, $read), 'accs' => ads_fin_accounts($hRows), 'csrf' => csrf_token(), 'url' => url('ads')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;</script>
    <script src="assets/ad-small.js?v=<?= asset_v('assets/ad-small.js') ?>"></script>
    <script<?= csp_nz() ?>>window.ADX = <?= json_encode(['keysTitle' => t('اختصارات الكيبورد'), 'keys' => array_merge([['/', t('البحث في الحملات')]], can('ads.spend') ? [['n', t('حملة جديدة')]] : [], [['?', t('الاختصارات')]]), 'create' => can('ads.spend') ? url('ad_builder', ['new' => 1]) : '', 'close' => t('إغلاق'), 'best' => t('أعلى نسبة نقر بين حملات المنصة نفسها'), 'low' => t('أقل نسبة نقر بين حملات المنصة نفسها')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-ads.js?v=<?= asset_v('assets/ui-ads.js') ?>"></script>
    <script src="assets/ui-ads2.js?v=<?= asset_v('assets/ui-ads2.js') ?>"></script>
    <script src="assets/ui-ads3.js?v=<?= asset_v('assets/ui-ads3.js') ?>"></script>
    <script src="assets/ui-ads4.js?v=<?= asset_v('assets/ui-ads4.js') ?>"></script>
    <script<?= csp_nz() ?>>window.ADX5 = <?= json_encode(['pause' => t('إيقاف الحملة'), 'resume' => t('تشغيل الحملة'), 'ownerOnly' => t('التشغيل لصاحب الشركة بس'), 'type' => t('نوع الميزانية'), 'lifeWarn' => t('الميزانية الإجمالية تحتاج تاريخ نهاية للحملة. إن لم يكن لها تاريخ نهاية فسترفضها المنصة.'), 'budget' => t('الميزانية'), 'daily' => t('يومية'), 'lifetime' => t('إجمالية'), 'save' => t('حفظ'),
      'confirm' => t('أوافق إن ده هيصرف فلوس من حساب الإعلانات'), 'needConf' => t('علّم على خانة الموافقة الأول'), 'busy' => t('بنبعت للمنصة…'), 'done' => t('اتعمل ✓'), 'err' => t('حصلت مشكلة. جرب تاني.'), 'badAmt' => t('المبلغ غير صحيح. اكتب رقمًا مثل 50 أو 1,250.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-ads5.js?v=<?= asset_v('assets/ui-ads5.js') ?>"></script>
    <script<?= csp_nz() ?>>window.ADX6 = <?= json_encode(['dist' => $dist, 'cur' => count($totals) === 1 ? (string)key($totals) : '', 'csrf' => csrf_token(), 'api' => url('ad_campaign'), 'range' => $range, 'spend' => can('ads.spend'), 'T' => ['undoB' => t('إعادة الميزانية إلى %s؟'), 'close' => t('إغلاق'), 'active' => t('نشطة'), 'paused' => t('متوقفة'), 'pending_review' => t('قيد المراجعة'), 'rejected' => t('مرفوضة'), 'completed' => t('منتهية'), 'error' => t('بها خطأ'), 'unknown' => t('حالة غير معروفة'),
      'pauseQ' => t('توقف «%s»؟'), 'pauseHint' => t('الإعلانات هتقف عن الظهور فورًا، وتقدر ترجعها في أي وقت.'), 'pause' => t('إيقاف'), 'resume' => t('تشغيل'), 'resumeQ' => t('تشغيل «%s»'), 'spendOk' => t('موافق إن ده هيبدأ يصرف فلوس فعلًا. الميزانية: %s'),
      'ownerOnly' => t('التشغيل وتعديل الميزانية متاحان لمن لديه صلاحية الإنفاق.'), 'cancel' => t('إلغاء'), 'save' => t('حفظ الميزانية'), 'budgetT' => t('تعديل الميزانية'), 'budgetOk' => t('راجعت المبلغ الجديد وموافق إنه ممكن يزوّد الصرف.'),
      'daily' => t('يومي'), 'lifetime' => t('إجمالي'), 'perDay' => t('/يوم'), 'delta' => t('%s عن الحالية'), 'perMonth' => t('≈ %s في الشهر'), 'now' => t('الحالية: %s'), 'bySets' => t('الميزانية على مستوى المجموعات. عدّلها من التفاصيل.'),
      'saved' => t('اتحفظ ✓'), 'err' => t('حصلت مشكلة.'), 'loading' => t('جاري التنفيذ…'), 'details' => t('التفاصيل'), 'dup' => t('حملة جديدة بنفس الحساب والميزانية (بلا نسخ الإعلانات)'), 'more' => t('خيارات'), 'pausedMsg' => t('اتوقفت الحملة ✓'),
      'dm' => ['spend' => t('الإنفاق'), 'clicks' => t('النقرات'), 'conversions' => t('التحويلات'), 'engagement' => t('التفاعلات')], 'shareAll' => t('لكل الحملات المطابقة (%s)', count($list)), 'undo' => t('تراجع'), 'noType' => t('هذه المنصة لا تسمح بتغيير نوع الميزانية بعد إنشاء الحملة.'), 'noEdit' => t('هذه المنصة لا تتيح تعديل ميزانية الحملة من هنا. عدّلها من مدير الإعلانات.'), 'lifeWarn' => t('الميزانية الإجمالية تحتاج تاريخ نهاية للحملة. إن لم يكن لها تاريخ نهاية فسترفضها المنصة.'), 'min' => t('أقل مبلغ: %s'),
      'share' => t('توزيع الأداء'), 'shareHint' => t('اضغط على أي حملة لتصل إليها.'), 'otherCur' => t('+ %s حملة بعملات تانية'), 'others' => t('الباقي'),
      'report' => t('تقرير'), 'compare' => t('قارن'), 'compareT' => t('مقارنة الحملات'), 'pick2' => t('اختار من 2 لـ 4 حملات للمقارنة.'), 'winner' => t('الأفضل'),
      'spend' => t('الإنفاق'), 'imp' => t('مرات الظهور'), 'clicks' => t('النقرات'), 'ctr' => t('نسبة النقر'), 'cpc' => t('تكلفة النقرة'), 'res' => t('النتائج'), 'cpr' => t('تكلفة النتيجة'), 'vH' => t('هل الفرق حقيقي أم صدفة؟'), 'vCtr' => t('نسبة النقر:'), 'vCr' => t('نسبة التحويل من النقرات:'), 'vYes' => t('الأرجح أن الفرق حقيقي لصالح «%s»، بثقة 95%.'), 'vNo' => t('قد يكون الفرق صدفة، فلا تعتمد عليه في قرارك بعد.'), 'vNeed' => t('تحتاج كل حملة إلى نحو %s ظهور لحسمه.'), 'vNeedC' => t('تحتاج كل حملة إلى نحو %s نقرة لحسمه.'), 'vFew' => t('الأرقام قليلة للحكم: أقل حملة لديها %s، والمطلوب 30 على الأقل لكل حملة.'), 'vNote' => t('هذه مقارنة لا اختبار A/B كامل: قد يختلف الجمهور والتوقيت والميزانية بين الحملات. الاختبار الذي يقسم الجمهور عشوائيًا يُنشأ من مدير إعلانات Meta نفسه.'), 'mixed' => t('العملات مختلفة، فالمقارنة بالأرقام مش بالفلوس.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-ads6.js?v=<?= asset_v('assets/ui-ads6.js') ?>"></script>
    <script<?= csp_nz() ?>>window.ADTREE = <?= json_encode(['api' => url('ad_campaign'), 'range' => $range, 'csrf' => csrf_token(), 'T' => ['show' => t('المجموعات والإعلانات'), 'load' => t('تُجلب المجموعات والإعلانات…'), 'err' => t('تعذّر جلب هيكل الحملة.'), 'retry' => t('إعادة المحاولة')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ad-tree.js?v=<?= asset_v('assets/ad-tree.js') ?>"></script>
    <?php
}, ['full' => true]);
