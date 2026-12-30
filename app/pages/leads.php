<?php
/** العملاء المحتملين (Lead Gen): الفورمات والـ Leads وتنزيلهم CSV */
$err = null;
$z = zernio_or_null($err);
$ldG = function (string $k): string { return is_string($_GET[$k] ?? null) ? mb_substr($_GET[$k], 0, 500) : ''; };
$connSel = $ldG('c');
$adAcc = $ldG('acc');
if ($ldG('src') !== '') { $sp = explode('|', $ldG('src'), 2); $connSel = $sp[0]; $adAcc = (string)($sp[1] ?? ''); }
$formId = $ldG('form');
$cursor = $ldG('cursor');

$canCrm = can('crm.view') || can('crm.manage');
$canEdit = $canCrm || can('ads.spend');
$crmCur = strtoupper((string)setting('crm_currency_' . (int)ws('id'), '')); if (!preg_match('/^[A-Z]{3}$/', $crmCur)) $crmCur = ''; // عملة الصفقات في قائمة العملاء الموحدة، وإن لم تُضبط فعملة الحملة
$ldKey = 'ld_known_' . (int)ws('id'); // العملاء الذين عُرضوا على هذا العضو: الحفظ والإضافة يقبلان هؤلاء فقط
$ldRev = function (?array $m): string { return $m ? substr(md5($m['stage'] . '|' . (float)$m['deal_value'] . '|' . $m['note']), 0, 10) : '0'; };
$stages = ['new' => t('جديد'), 'contacted' => t('اتكلمنا معاه'), 'qualified' => t('مهتم'), 'converted' => t('بقى عميل'), 'lost' => t('مش مناسب')];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $J = function (array $a, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
    if (!$canEdit) $J(['ok' => false, 'error' => t('تعديل العملاء يتطلب صلاحية إدارة العملاء.')], 403);
    if (($_POST['action'] ?? '') === 'import') { // كانت الإضافة تتم بمجرد فتح الصفحة (GET)
        if (!module_enabled('crm')) $J(['ok' => true, 'n' => 0]);
        $pk = 'ld_page_' . (int)ws('id'); $pg = (array)($_SESSION[$pk] ?? []); if (!$pg) $J(['ok' => true, 'n' => 0]);
        // القفل يمنع الإضافة مرتين معًا، والقائمة تُمسح بعد النجاح فقط حتى تنجح إعادة المحاولة
        if (!ai_lock('ld_import', (int)ws('id'), 10)) $J(['ok' => false, 'error' => t('تُنفَّذ إضافة أخرى الآن. أعد المحاولة بعد لحظات.')]);
        try { session_write_close(); $nw = crm_import_ad_leads($pg)[0]; @session_start(); if (($_SESSION[$pk] ?? null) == $pg) unset($_SESSION[$pk]); $J(['ok' => true, 'n' => $nw]); } catch (Throwable $e) { error_log('leads import: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّرت إضافة العملاء إلى قائمة العملاء الموحدة. حدّث الصفحة للمحاولة مرة أخرى.')]); }
    }
    if (($_POST['action'] ?? '') !== 'lead_save') $J(['ok' => false, 'error' => t('طلب غير معروف.')], 400);
    $wid = (int)ws('id'); $s = function (string $k, int $n): string { return is_string($_POST[$k] ?? null) ? mb_substr(trim($_POST[$k]), 0, $n) : ''; };
    $lid = $s('lead_id', 120); $stage = $s('stage', 20); $known = (array)($_SESSION[$ldKey] ?? []);
    if ($lid === '' || !isset($stages[$stage])) $J(['ok' => false, 'error' => t('بيانات ناقصة')]);
    if (!isset($known[$lid])) $J(['ok' => false, 'error' => t('هذا العميل لم يعد معروضًا. حدّث الصفحة ثم عدّله.')], 404);
    $ow = db()->prepare('SELECT * FROM crm_leads WHERE workspace_id = ? AND ext_id = ?'); $ow->execute([$wid, mb_substr('ad:' . $lid, 0, 64)]); $crm = $ow->fetch() ?: null;
    if (!can('crm.manage') && $crm && $crm['owner_id'] !== null && (int)$crm['owner_id'] !== (int)(current_user()['id'] ?? 0)) $J(['ok' => false, 'error' => t('هذا العميل مسند لزميل آخر.')], 403);
    // قيمة الصفقة قد تتجاوز سقف ميزانيات الإعلانات: نقرؤها بالسقف الأعلى
    // غير الصالح يُرفض في كل مرحلة، فلا تُمحى القيمة المحفوظة
    $val = null; if ($s('value', 40) !== '') { $val = ads_amount($s('value', 40), 'INR', $er); if ($val === null) { if (!preg_match('/^[0٠.,٫]+$/u', $s('value', 40))) $J(['ok' => false, 'field' => 'value', 'error' => t('قيمة الصفقة: %s', $er)]); $val = 0.0; } }
    $dec3 = function (?float $v, string $c) use ($s): ?float { if ($v === null || !vendors_dec3($c)) return $v; $y = crm_num($s('value', 40), 3); return $y !== null && $y !== false && abs($y - $v) < 0.011 ? $y : $v; }; // الدينار والريال العماني: ثلاث منازل
    $note = $s('note', 500);
    db()->beginTransaction();
    try {
        $q = db()->prepare('SELECT stage, deal_value, deal_cur, note FROM lead_meta WHERE workspace_id = ? AND lead_id = ? FOR UPDATE'); $q->execute([$wid, $lid]); $old = $q->fetch() ?: null;
        $new = ['stage' => $stage, 'deal_value' => $val, 'note' => $note]; $defCur = $crmCur ?: (string)($known[$lid]['cur'] ?? ''); $vCur = $old && $old['deal_value'] !== null && (string)$old['deal_cur'] !== '' ? (string)$old['deal_cur'] : $defCur; $new['deal_value'] = $val = $dec3($val, $vCur);
        // إعادة إرسال بعد رد ضائع: المحفوظ هو المرسل نفسه، فلا تعارض
        if ($old && $s('rev', 20) !== $ldRev($old) && $ldRev($new) === $ldRev($old)) { db()->rollBack(); $J(['ok' => true, 'rev' => $ldRev($old), 'cur' => $vCur]); }
        if ($s('rev', 20) !== $ldRev($old)) { db()->rollBack(); $J(['ok' => false, 'conflict' => true, 'error' => t('عدّل زميل هذا العميل بعد أن فتحت الصفحة. حدّث الصفحة لترى آخر نسخة.')], 409); }
        $st = db()->prepare("INSERT INTO lead_meta (workspace_id, lead_id, campaign_id, stage, deal_value, deal_cur, note, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE stage = VALUES(stage), deal_value = VALUES(deal_value), deal_cur = VALUES(deal_cur), note = VALUES(note), campaign_id = COALESCE(VALUES(campaign_id), campaign_id), updated_by = VALUES(updated_by)");
        $st->execute([$wid, $lid, $known[$lid]['c'] !== '' ? mb_substr($known[$lid]['c'], 0, 120) : null, $stage, $val, $val !== null && preg_match('/^[A-Z]{3}$/', $vCur) ? $vCur : null, $note ?: null, (int)(current_user()['id'] ?? 0) ?: null]);
        if ($crm) { // القائمة الموحدة: ما تغيّر فقط. حفظ ملاحظة لا يعيد «عرض سعر» إلى «مهتم»
            if ((float)$val !== (float)($old['deal_value'] ?? 0) || ($val === null) !== (($old['deal_value'] ?? null) === null)) db()->prepare('UPDATE crm_leads SET deal_value = ? WHERE workspace_id = ? AND id = ?')->execute([$val, $wid, (int)$crm['id']]);
            if ($stage !== ($old['stage'] ?? 'new')) { $crm['deal_value'] = $val; crm_stage_set($crm, crm_stage_from_ad($stage)); } // تاريخ المرحلة وسبب الخسارة يُسجلان من مكان واحد
        }
        db()->commit();
    } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); error_log('lead_save: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('ما اتحفظش، جرّب تاني')], 500); }
    if ($stage !== ($old['stage'] ?? 'new')) log_activity('leads.stage', $lid . ' ' . ($old['stage'] ?? 'new') . ' → ' . $stage); // لا سطر في السجل لكل حرف في الملاحظة
    $J(['ok' => true, 'rev' => $ldRev($new), 'cur' => $vCur]);
}

$conns = [];
// الهيكل يظهر فورًا، ثم تُجلب البيانات من المنصات بطلب ثانٍ (full=1) فلا ينتظر العضو صفحة فارغة
if ($z && !isset($_GET['csv']) && !isset($_GET['full'])) {
    render(t('العملاء المحتملين'), 'leads', function () { ?>
    <div id="ld-root" class="space-y-5" aria-busy="true" data-err="<?= e(t('تعذّر تحميل العملاء. تحقق من الاتصال ثم أعد المحاولة.')) ?>" data-retry="<?= e(t('إعادة المحاولة')) ?>">
      <p class="card p-4 text-sm text-ink-600" role="status"><?= e(t('نجلب عملاء إعلاناتك من المنصات…')) ?></p>
      <?php for ($i = 0; $i < 4; $i++): ?><div class="card p-4 flex items-center gap-3 animate-pulse" aria-hidden="true"><span class="w-10 h-10 rounded-full bg-ink-100"></span><span class="flex-1 space-y-2"><span class="block h-3 w-1/3 rounded bg-ink-100"></span><span class="block h-3 w-1/2 rounded bg-ink-100"></span></span></div><?php endfor; ?>
      <noscript><a class="btn-primary" href="<?= e(url('leads', ['full' => 1] + array_filter($_GET, function ($v, $k) { return is_string($v) && $k !== 'p'; }, ARRAY_FILTER_USE_BOTH))) ?>"><?= e(t('عرض')) ?></a></noscript>
    </div>
    <script src="assets/leads-load.js?v=<?= asset_v('assets/leads-load.js') ?>"></script>
    <?php }, ['full' => true]);
    return;
}

$forms = [];
$leads = [];
$recent = [];
$campMap = [];
$meta = [];
$next = null;
$apiError = null;
$campId = preg_match('/^[\w:.\-]{1,80}$/', $ldG('camp')) ? $ldG('camp') : ''; $campCut = false; $campSince = (int)strtotime($ldG('since')); /* لا عملاء قبل بدء الحملة */ $formsError = null; $campErr = null; $accErrs = []; $partial = false;
$current = null;
$adAccounts = [];
$srcTree = [];
if ($z) {
    try {
        foreach (ads_connections($z) as $c) {
            if (in_array($c['platform'] ?? '', ['facebook', 'metaads', 'linkedin', 'linkedinads'], true)) $conns[] = $c;
        }
        foreach ($conns as $c) if ((string)$c['_id'] === $connSel) $current = $c;
        if (!$current && $connSel !== '') { $formId = ''; $cursor = ''; } // مصدر لم يعد متاحًا: فلاتره لا تنطبق على غيره
        if (!$current && $conns) $current = $conns[0];
        // شجرة المصادر للنافذة الموحّدة: كل حساب مربوط وتحته حسابات الإعلانات (لينكدإن)
        $srcTree = [];
        $pf = []; foreach ($conns as $c) if (strpos((string)$c['platform'], 'linkedin') === 0 && (int)(($_SESSION['ads_acc_' . (int)ws('id') . '_' . $c['_id']] ?? [])['t'] ?? 0) <= time() - 600) $pf[] = ['/v1/ads/accounts', ['accountId' => $c['_id']]];
        if (count($pf) > 1 && method_exists($z, 'prefetch')) try { $z->prefetch($pf); } catch (Throwable $ex) {}
        foreach ($conns as $c) { $acs = [];
            if (strpos((string)$c['platform'], 'linkedin') === 0) { try { $acs = array_values(array_filter(ads_ad_accounts($z, $c['_id']), 'ads_account_usable')); } catch (Throwable $ex) { $acs = []; $accErrs[] = ($c['displayName'] ?? '') . ': ' . ads_err($ex); } }
            $srcTree[] = ['c' => $c, 'acs' => $acs]; }
        if ($current) {
            $isLi = strpos((string)$current['platform'], 'linkedin') === 0;
            if ($isLi) {
                foreach ($srcTree as $sn) if ($sn['c']['_id'] === $current['_id']) $adAccounts = $sn['acs'];
                $ids = array_map(function ($a) { return (string)$a['id']; }, $adAccounts);
                if (!in_array($adAcc, $ids, true)) $adAcc = $ids[0] ?? '';
            } else {
                $adAcc = '';
            }
            $filters = ['accountId' => $current['_id'], 'adAccountId' => $adAcc ?: null, 'formId' => $formId ?: null, 'platform' => $isLi ? 'linkedin' : 'meta'];
            // عملاء آخر 30 يومًا بلا بيانات شخصية (المعرّف والحملة والتاريخ)، في المخزن المؤقت لا في الجلسة
            $all30 = ['formId' => null] + $filters; $ck = 'ld30_' . (int)ws('id') . '_' . md5(json_encode($all30)); $c30 = isset($_GET['refresh']) ? null : mi_cache_get($ck, 600);
            // أول طلب من كل نوع يُجلب معًا: زمن الصفحة أبطأ طلب لا مجموعها
            if (!isset($_GET['csv'])) try {
                [$pF, $pT] = ads_date_range('30'); $pf = [['/v1/ads/lead-forms', ['accountId' => $current['_id'], 'adAccountId' => $adAcc ?: null, 'limit' => 100]], ['/v1/ads/campaigns', ['page' => 1, 'limit' => 100, 'fromDate' => $pF, 'toDate' => $pT, 'profileId' => zernio_profile()]]];
                $pf[] = ['/v1/ads/leads', $campId !== '' ? $filters + ($adAcc === '' ? ['campaignId' => $campId] : []) + ['limit' => 100] : $filters + ['limit' => 50, 'cursor' => $cursor ?: null]];
                if ($campId === '' && !$c30) $pf[] = ['/v1/ads/leads', $all30 + ['limit' => 100]];
                $z->prefetch($pf);
            } catch (Throwable $ex) {}
            if (!isset($_GET['csv'])) try {
                $forms = ads_lead_forms($z, $current['_id'], $adAcc ?: null)['forms'] ?? [];
            } catch (Throwable $ex) {
                $formsError = ads_err($ex);
            }
            // تنزيل CSV
            if (isset($_GET['csv'])) {
                if (!$canCrm) { flash('error', t('تنزيل بيانات العملاء يتطلب صلاحية العملاء.')); redirect(url('leads', array_filter(['c' => $current['_id'], 'acc' => $adAcc, 'form' => $formId]))); }
                session_write_close(); @set_time_limit(180); // التنزيل الطويل لا يوقف باقي الصفحات
                $all = [];
                $cur = null;
                for ($i = 0; $i < 200; $i++) {
                    $r = ads_leads($z, $filters + ['limit' => 100, 'cursor' => $cur]);
                    $all = array_merge($all, $r['leads'] ?? []);
                    $cur = ($r['pagination']['hasMore'] ?? false) ? ($r['pagination']['cursor'] ?? null) : null;
                    if (!$cur) break;
                }
                $cols = [];
                foreach ($all as $l) foreach (array_keys((array)($l['fields'] ?? [])) as $k) $cols[$k] = true;
                $cols = array_keys($cols);
                log_activity('ads.leads_export', count($all) . ' leads' . ($cur ? ' (partial)' : ''));
                $tzl = new DateTimeZone(site_timezone());
                header('Content-Type: text/csv; charset=utf-8');
                header('Content-Disposition: attachment; filename="leads-' . (new DateTime('now', $tzl))->format('Y-m-d') . ($cur ? '-partial' : '') . '.csv"'); header('Cache-Control: no-store');
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, csv_safe(array_merge([t('التاريخ') . ' (' . site_timezone() . ')', t('الفورم'), t('حالة العميل'), t('رقم الحملة'), t('رقم الإعلان')], array_map(function ($k) { return str_replace('_', ' ', (string)$k); }, $cols))));
                foreach ($all as $l) {
                    $ct = strtotime((string)($l['createdTime'] ?? '')); $row = [$ct ? (new DateTime('@' . $ct))->setTimezone($tzl)->format('Y-m-d H:i') : '', (string)($l['formName'] ?? $l['formId'] ?? ''), (string)($l['status'] ?? ''), (string)($l['campaignId'] ?? ''), (string)($l['adId'] ?? '')];
                    foreach ($cols as $k) {
                        $v = $l['fields'][$k] ?? '';
                        $row[] = is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE);
                    }
                    foreach ($row as $ri => $rv) if (preg_match('/^\+?\d{8,}$/', $rv)) $row[$ri] = "\t" . $rv; // Excel يحوّل أرقام الجوال والمعرّفات الطويلة إلى صيغة أسية
                    fputcsv($out, array_map(function ($v) { return $v !== '' && $v[0] === "\t" && preg_match('/^\t\+?\d+$/', $v) ? $v : csv_safe([$v])[0]; }, $row));
                }
                if ($cur) fputcsv($out, [t('الملف يضم أحدث %s عميل فقط. نزّل كل نموذج وحده للحصول على الباقي.', count($all))]);
                fclose($out);
                exit;
            }

            $fxd = getenv('UI_FIXTURES'); $fx = $fxd && is_file($fxd . '/leads.json') ? json_decode((string)file_get_contents($fxd . '/leads.json'), true) : null;
            if ($fx) {
                $forms = $fx['forms'] ?? [];
                $leads = array_values(array_filter($fx['leads'] ?? [], function ($l) use ($formId, $campId) { return (!$formId || ($l['formId'] ?? '') === $formId) && ($campId === '' || (string)($l['campaignId'] ?? '') === $campId); }));
                $recent = $leads;
            } else {
                if ($campId !== '') { // Meta تصفّي بالحملة في الخدمة. LinkedIn لا: نقرأ الأحدث ونُبقي عملاءها
                    $cur = null;
                    for ($i = 0; $i < 10; $i++) { $r = ads_leads($z, $filters + (empty($filters['adAccountId']) ? ['campaignId' => $campId] : []) + ['limit' => 100, 'cursor' => $cur]); $old = false; foreach ((array)($r['leads'] ?? []) as $l) { if ((string)($l['campaignId'] ?? '') === $campId) $leads[] = $l; $lt = strtotime((string)($l['createdAt'] ?? $l['createdTime'] ?? '')); if ($campSince && $lt && $lt < $campSince) $old = true; } if ($old) { $cur = null; break; } $cur = ($r['pagination']['hasMore'] ?? false) ? ($r['pagination']['cursor'] ?? null) : null; if (!$cur) break; }
                    $campCut = (bool)$cur; $next = null;
                } else {
                $r = ads_leads($z, $filters + ['limit' => 50, 'cursor' => $cursor ?: null]);
                $leads = $r['leads'] ?? [];
                $next = ($r['pagination']['hasMore'] ?? false) ? ($r['pagination']['cursor'] ?? null) : null;
                }
                // حسب الحملة: كل عملاء آخر 30 يومًا من كل النماذج، لأن الصرف المقابل لهم هو صرف الحملة كاملًا. مخزنة 10 دقائق
                $edge = strtotime(ads_date_range('30')[0] . ' 00:00:00 ' . site_timezone());
                if (is_array($c30) && isset($c30['d'])) {
                    $recent = $c30['d']; $partial = !empty($c30['p']);
                } else {
                    $cur = null; $partial = true;
                    for ($i = 0; $i < 10; $i++) {
                        $r2 = ads_leads($z, $all30 + ['limit' => 100, 'cursor' => $cur]); $pg = (array)($r2['leads'] ?? []);
                        foreach ($pg as $l) $recent[] = ['id' => $l['id'] ?? $l['leadId'] ?? '', 'campaignId' => $l['campaignId'] ?? '', 'createdTime' => $l['createdTime'] ?? '', 'isOrganic' => !empty($l['isOrganic'])];
                        $cur = ($r2['pagination']['hasMore'] ?? false) ? ($r2['pagination']['cursor'] ?? null) : null; $lt = $pg ? strtotime((string)(end($pg)['createdTime'] ?? '')) : 0;
                        if (!$cur || ($lt && $lt < $edge)) { $partial = false; break; }
                    }
                    foreach (array_keys($_SESSION) as $sk) if (strpos((string)$sk, 'leads30_') === 0 || strpos((string)$sk, 'leads_recent_') === 0) unset($_SESSION[$sk]); // بقايا التخزين القديم
                    mi_cache_put($ck, ['d' => $recent, 'p' => $partial]);
                }
            }
            // صرف الحملات آخر 30 يوم (قراءة بس) عشان تكلفة الـ lead
            [$cFrom, $cTo] = ads_date_range('30');
            try {
                $cr = ($fxd && is_file($fxd . '/ads.json')) ? json_decode((string)file_get_contents($fxd . '/ads.json'), true) : ['campaigns' => ads_campaigns_all($z, ['fromDate' => $cFrom, 'toDate' => $cTo], $cMore)];
                foreach ($cr['campaigns'] ?? [] as $c) $campMap[(string)$c['platformCampaignId']] = ['name' => (string)($c['campaignName'] ?? ''), 'spend' => (float)($c['metrics']['spend'] ?? 0), 'cur' => (string)($c['currency'] ?? ''), 'pf' => (string)($c['platform'] ?? '')];
            } catch (Throwable $ex) { $campErr = ads_err($ex); }
        }
    } catch (Throwable $ex) {
        if (isset($_GET['csv'])) { flash('error', t('لم يكتمل التنزيل: %s', ads_err($ex))); redirect(url('leads', array_filter(['c' => $connSel, 'acc' => $adAcc, 'form' => $formId]))); }
        $apiError = ads_err($ex);
    }
}

// المعروض الآن يُضاف إلى قائمة العملاء الموحدة بطلب POST بعد فتح الصفحة، ويُسمح بتعديله
$kn = (array)($_SESSION[$ldKey] ?? []);
foreach ($leads as $l) if (($k = (string)($l['id'] ?? $l['leadId'] ?? '')) !== '') { unset($kn[$k]); $kn[$k] = ['c' => (string)($l['campaignId'] ?? ''), 'cur' => (string)($campMap[(string)($l['campaignId'] ?? '')]['cur'] ?? '')]; }
$_SESSION[$ldKey] = array_slice($kn, -500, null, true);
$doImport = $leads && $canEdit && module_enabled('crm'); if ($doImport) { // الموجود في القائمة الموحدة يكفيه رقم حملته: لا تبقى بياناته الشخصية في الجلسة
    $eid = []; foreach ($leads as $l) if (($k = (string)($l['id'] ?? $l['leadId'] ?? '')) !== '') $eid[] = 'ad:' . $k; $hv = [];
    foreach (array_chunk($eid, 400) as $ch) { $q = db()->prepare('SELECT ext_id FROM crm_leads WHERE workspace_id = ? AND ext_id IN (' . implode(',', array_fill(0, count($ch), '?')) . ')'); $q->execute(array_merge([(int)ws('id')], $ch)); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $x) $hv[$x] = 1; }
    $_SESSION['ld_page_' . (int)ws('id')] = array_map(function ($l) use ($hv) { $k = (string)($l['id'] ?? $l['leadId'] ?? ''); return isset($hv['ad:' . $k]) ? ['id' => $k, 'campaignId' => (string)($l['campaignId'] ?? '')] : array_intersect_key($l, array_flip(['id', 'leadId', 'campaignId', 'createdTime', 'createdAt', 'formId', 'formName', 'platform', 'fields'])); }, $leads);
}
// حالات الـ leads المحفوظة عندنا
$ids = array_values(array_unique(array_filter(array_merge(array_map(function ($l) { return (string)($l['id'] ?? $l['leadId'] ?? ''); }, $leads), array_map(function ($l) { return (string)($l['id'] ?? ''); }, $recent)))));
if ($ids) {
    try {
        foreach (array_chunk($ids, 400) as $ids) { $st = db()->prepare("SELECT lead_id, stage, deal_value, deal_cur, note, updated_at FROM lead_meta WHERE workspace_id = ? AND lead_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")");
        $st->execute(array_merge([(int)ws('id')], $ids));
        foreach ($st->fetchAll() as $r) $meta[$r['lead_id']] = $r; }
    } catch (Throwable $e) { /* الجدول لسه ما اتعملش: شغّل setup.php */ }
}
// التحليل حسب الحملة (آخر 30 يوم)
$attr = [];
$since = strtotime(ads_date_range('30')[0] . ' 00:00:00 ' . site_timezone()); // الأيام نفسها التي حُسب عليها الصرف
foreach ($recent as $l) {
    $t = strtotime((string)($l['createdTime'] ?? '')) ?: 0; if ($t < $since) continue;
    $cid = (string)($l['campaignId'] ?? ''); $lid = (string)($l['id'] ?? $l['leadId'] ?? '');
    $a = &$attr[$cid]; $a['leads'] = ($a['leads'] ?? 0) + 1;
    $m = $meta[$lid] ?? null;
    if ($m && $m['stage'] === 'converted') { $a['won'] = ($a['won'] ?? 0) + 1; if ((float)$m['deal_value'] > 0) { $vc = (string)($m['deal_cur'] ?? '') ?: ($crmCur ?: (string)($campMap[$cid]['cur'] ?? '')); $a['value'][$vc] = ($a['value'][$vc] ?? 0) + (float)$m['deal_value']; } }
    if ($m && in_array($m['stage'], ['qualified', 'converted'], true)) $a['qual'] = ($a['qual'] ?? 0) + 1;
    if (!empty($l['isOrganic'])) $a['org'] = ($a['org'] ?? 0) + 1;
    unset($a);
}
uasort($attr, function ($x, $y) { return ($y['leads'] ?? 0) <=> ($x['leads'] ?? 0); });

render(t('العملاء المحتملين'), 'leads', function () use ($stages, $meta, $attr, $campMap, $z, $apiError, $formsError, $conns, $current, $adAccounts, $srcTree, $adAcc, $forms, $formId, $leads, $next, $cursor, $campErr, $accErrs, $partial, $doImport, $canEdit, $canCrm, $ldRev, $campId, $campCut, $crmCur) {
    if (!$z) { no_api_box(); return; }
    $base = ['c' => $current['_id'] ?? null, 'acc' => $adAcc ?: null, 'form' => $formId ?: null];
    $campUrl = function ($cid) use ($campMap) { return url('ad_campaign', ['id' => $cid, 'pf' => $campMap[$cid]['pf'] ?? 'facebook']); };
    // خانات النماذج القياسية في المنصات تصل بأسماء إنجليزية ثابتة
    $fLbl = ['city' => t('المدينة'), 'company_name' => t('الشركة'), 'company' => t('الشركة'), 'job_title' => t('المسمى الوظيفي'), 'country' => t('الدولة'), 'full_name' => t('الاسم'), 'email' => t('البريد الإلكتروني'), 'phone_number' => t('رقم الهاتف')];
    $statuses = ['new' => t('جديد'), 'contacted' => t('اتكلمنا معاه'), 'unreachable' => t('مش بيرد'), 'qualified' => t('مهتم'), 'converted' => t('بقى عميل'), 'disqualified' => t('مش مناسب')];
    ?>
    <div class="space-y-5" id="ld-root">
      <?php if (!is_embed()): ?><div class="ui-head"><p><?= e(t('من أرسلوا نماذج إعلاناتك على فيسبوك ولينكدإن: تواصل معهم وسجّل نتيجة كل واحد.')) ?></p></div><?php endif; ?>
      <?php if ($apiError) error_box($apiError); foreach ($accErrs as $ae): ?><p class="text-sm rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-2.5" role="status"><?= e($ae) ?></p><?php endforeach; ?>
      <?php if (module_enabled('crm') && can('crm.view') && $leads): ?>
        <div class="rounded-xl border border-lime-200 bg-lime-50/60 px-4 py-2.5 text-sm text-ink-700 flex flex-wrap items-center gap-2">
          <span id="ld-imp" role="status"><?= ui_icon('link', 'w-4 h-4 inline') ?> <?= e($canEdit ? t('هؤلاء العملاء مرتبطون بقائمة العملاء الموحدة، والمرحلة تتحدّث في المكانين.') : t('تتبّع هؤلاء العملاء من قائمة العملاء الموحدة.')) ?></span>
          <a class="link ms-auto ld-lk" target="_top" href="<?= e(url('prospects', ['stat' => 'ads'])) ?>"><?= e(t('عملاء الإعلانات في صفحة العملاء')) ?> <?= is_rtl() ? '←' : '→' ?></a>
        </div>
      <?php endif; ?>
      <?php if (!$conns && !$apiError): ?>
        <div class="card p-6"><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('users', 'w-7 h-7') ?></div>
          <div class="ds-state-title"><?= e(t('لا يوجد حساب فيسبوك أو لينكدإن متصل')) ?></div>
          <div class="ds-state-text"><?= e(t('يصل العملاء هنا من نماذج إعلاناتك على فيسبوك ولينكدإن. صِل الحساب أولًا.')) ?></div>
          <a href="<?= e(url('ad_builder')) ?>" target="_top" class="btn-primary mt-3"><?= e(t('صفحة الإعلانات')) ?></a></div></div>
      <?php elseif ($current): ?>
      <?php if ($campId !== ''): ?><p class="rounded-xl border border-ink-200 bg-ink-50 px-4 py-2.5 text-sm text-ink-700 flex flex-wrap items-center gap-2" role="status"><?= e(t('عملاء حملة «%s» فقط: %s', $campMap[$campId]['name'] ?? $campId, count($leads))) ?><?php if ($campCut): ?> · <?= e(t('من أحدث 1000 عميل')) ?><?php endif; ?><a class="link ms-auto" href="<?= e(url('leads', array_filter($base))) ?>"><?= e(t('عرض كل العملاء')) ?></a></p><?php endif; ?>
      <form method="get" class="card p-4 flex flex-wrap items-end gap-3">
        <input type="hidden" name="p" value="leads">
        <?php $curName = ($current['displayName'] ?? '') ; $curAcc = ''; foreach ($adAccounts as $a) if ((string)$a['id'] === $adAcc) $curAcc = (string)($a['name'] ?? $a['id']); ?>
        <div>
          <span class="label block" id="ld-srcl"><?= e(t('المصدر')) ?></span>
          <button type="button" class="af-btn on !h-11" aria-haspopup="dialog" aria-describedby="ld-srcl" onclick="document.getElementById('ld-src').showModal()"><span class="af-ics"><span><?= platform_icon((string)$current['platform'], 'w-4 h-4') ?></span></span><span class="truncate"><?= e($curName . ($curAcc !== '' ? ' · ' . $curAcc : '')) ?></span><?= ui_icon('chevron-down', 'w-3.5 h-3.5 opacity-60') ?></button>
        </div>
        <dialog id="ld-src" class="af-dlg" aria-label="<?= e(t('مصدر العملاء')) ?>" onclick="if(event.target===this)this.close()">
          <div class="af-form">
            <header class="af-head"><div><b><?= e(t('مصدر العملاء')) ?></b><small><?= e(t('اختر الحساب وحساب الإعلانات')) ?></small></div><button type="button" class="af-x" aria-label="<?= e(t('إغلاق')) ?>" onclick="this.closest('dialog').close()">✕</button></header>
            <div class="af-body">
              <?php foreach ($srcTree as $n): $c = $n['c']; $isCur = $c['_id'] === $current['_id']; ?>
                <section class="af-grp">
                  <?php if (!$n['acs']): ?>
                    <label class="af-pf"><input type="radio" name="src" value="<?= e($c['_id']) ?>" <?= $isCur ? 'checked' : '' ?>><span class="af-pfi"><?= platform_icon((string)$c['platform'], 'w-5 h-5') ?></span><b><?= e($c['displayName'] ?? '') ?></b><em><?= e(ads_platform_label($c['platform'] ?? '')) ?></em></label>
                  <?php else: ?>
                    <div class="af-pf"><span class="af-pfi"><?= platform_icon((string)$c['platform'], 'w-5 h-5') ?></span><b><?= e($c['displayName'] ?? '') ?></b><em><?= e(ads_platform_label($c['platform'] ?? '')) ?></em></div>
                    <?php foreach ($n['acs'] as $a): ?>
                      <label class="af-acc"><input type="radio" name="src" value="<?= e($c['_id'] . '|' . $a['id']) ?>" <?= $isCur && (string)$a['id'] === $adAcc ? 'checked' : '' ?>><span class="min-w-0"><b class="truncate"><?= e($a['name'] ?? $a['id']) ?></b><small dir="ltr"><?= e($a['id'] . (!empty($a['currency']) ? ' · ' . $a['currency'] : '')) ?></small></span></label>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </section>
              <?php endforeach; ?>
            </div>
            <div class="p-4 flex justify-end"><button type="submit" class="btn-primary" onclick="if(this.form.elements.form)this.form.elements.form.value=''"><?= e(t('عرض')) ?></button></div>
          </div>
        </dialog>
        <div>
          <label class="label" for="ld-form"><?= e(t('الفورم')) ?></label>
          <select id="ld-form" name="form" class="input" onchange="this.form.submit()">
            <option value=""><?= e(t('كل الفورمات')) ?></option><?php if ($formId !== '' && !array_filter($forms, function ($f) use ($formId) { return (string)($f['id'] ?? $f['formId'] ?? '') === $formId; })): ?><option value="<?= e($formId) ?>" selected><?= e($formId) ?></option><?php endif; ?>
            <?php foreach ($forms as $f): $fid = (string)($f['id'] ?? $f['formId'] ?? ''); ?><option value="<?= e($fid) ?>" <?= $fid === $formId ? 'selected' : '' ?>><?= e($f['name'] ?? $fid) ?></option><?php endforeach; ?>
          </select>
        </div>
        <noscript><button class="btn-primary"><?= e(t('عرض')) ?></button></noscript>
        <?php if ($canCrm): ?><a href="<?= e(url('leads', array_filter($base + ['csv' => 1]))) ?>" class="btn-ghost ms-auto"><?= ui_icon('download', 'w-4 h-4') ?> <?= e(t('تنزيل CSV')) ?></a><?php endif; ?>
      </form>

      <?php if ($campErr): ?><p class="text-sm rounded-xl border border-amber-200 bg-amber-50 text-amber-900 px-4 py-2.5" role="status"><?= e(t('تعذّر جلب صرف الحملات، لذلك لا تظهر التكلفة: %s', $campErr)) ?></p><?php endif; ?>
      <?php if ($attr): $tl = array_sum(array_column($attr, 'leads')); $tq = array_sum(array_column($attr, 'qual')); $tw = array_sum(array_column($attr, 'won')); ?>
      <div class="ui-kpis"><div class="ui-kpi"><span><?= e(t('عملاء آخر 30 يومًا')) ?></span><b><?= $partial ? '+' : '' ?><?= ads_num($tl) ?></b></div><div class="ui-kpi"><span><?= e(t('مهتمين')) ?></span><b><?= ads_num($tq) ?></b></div><div class="ui-kpi"><span><?= e(t('بقوا عملاء')) ?></span><b><?= ads_num($tw) ?></b></div><div class="ui-kpi"><span><?= e(t('نسبة التحول إلى عملاء')) ?></span><b dir="ltr"><?= $tl ? round($tw / $tl * 100, 1) : 0 ?>%</b></div></div>
      <section class="card overflow-hidden" id="ld-attr">
        <div class="p-4 border-b border-ink-200 flex flex-wrap items-center gap-2">
          <h2 class="font-bold text-ink-900 me-auto"><?= e(t('العملاء حسب الحملة')) ?> <span class="text-xs font-normal text-ink-500"><?= e(t('آخر 30 يوم')) ?></span></h2>
          <span class="text-xs text-ink-500"><?= e(($partial ? t('العدد أكبر مما حمّلناه، لذلك لا نعرض التكلفة ولا العائد حتى لا يكونا مضللين.') : t('كل نماذج هذا المصدر. العائد من قيمة الصفقات التي سجّلتها هنا، ويظهر عندما تكون عملتها هي عملة الصرف.'))) ?></span>
        </div>
        <div class="overflow-x-auto" tabindex="0" role="region" aria-label="<?= e(t('العملاء حسب الحملة')) ?>"><table class="w-full text-sm t-stack">
          <thead class="bg-ink-50 text-ink-600 text-xs"><tr>
            <th scope="col" class="text-start p-3"><?= e(t('الحملة')) ?></th><th scope="col" class="text-end p-3"><?= e(t('العملاء المحتملين')) ?></th><th scope="col" class="text-end p-3"><?= e(t('الصرف')) ?></th>
            <th scope="col" class="text-end p-3"><?= e(t('تكلفة العميل المحتمل')) ?></th><th scope="col" class="text-end p-3"><?= e(t('مهتمين')) ?></th><th scope="col" class="text-end p-3"><?= e(t('بقوا عملاء')) ?></th><th scope="col" class="text-end p-3"><?= e(t('قيمة الصفقات')) ?></th><th scope="col" class="text-end p-3"><?= e(t('العائد على الصرف')) ?></th>
          </tr></thead>
          <tbody class="divide-y divide-ink-100">
          <?php foreach ($attr as $cid => $a): $c = $campMap[$cid] ?? null; $sp = $c['spend'] ?? 0; $cur = $c['cur'] ?? ''; $paid = $a['leads'] - ($a['org'] ?? 0); $vals = (array)($a['value'] ?? []); $curDiff = $vals && array_keys($vals) !== [$cur]; $roas = !$partial && $sp > 0 && $vals && !$curDiff ? $vals[$cur] / $sp : null; ?>
            <tr class="ld-arow hover:bg-ink-50" data-camp="<?= e($cid) ?>">
              <td class="p-3"><?php if ($cid === ''): ?><span class="text-ink-500"><?= e(t('بدون حملة معروفة')) ?></span><?php else: ?><b class="text-ink-900"><?= e($c['name'] ?? $cid) ?></b><?php if ($c): ?> <a href="<?= e($campUrl($cid)) ?>" class="link text-xs ld-lk"><?= e(t('التفاصيل')) ?></a><?php endif; ?><?php endif; ?><?php if (!is_embed()): ?> <button type="button" class="ld-cf link text-xs ld-lk" aria-pressed="false"><?= e(t('اعرض عملاءها')) ?></button><?php endif; ?></td>
              <td class="p-3 text-end tabular-nums font-semibold"><?= (int)$a['leads'] ?></td>
              <td class="p-3 text-end tabular-nums whitespace-nowrap"><bdi dir="ltr"><?= $c ? e(ads_money($sp, $cur)) : '-' ?></bdi></td>
              <td class="p-3 text-end tabular-nums font-semibold whitespace-nowrap"><bdi dir="ltr"><?= !$partial && $c && $sp > 0 && $paid > 0 ? e(ads_money($sp / $paid, $cur)) : '-' ?></bdi></td>
              <td class="p-3 text-end tabular-nums"><?= (int)($a['qual'] ?? 0) ?></td>
              <td class="p-3 text-end tabular-nums"><?= (int)($a['won'] ?? 0) ?><?php if (!empty($a['won'])): ?> <span class="text-xs text-ink-500">(<?= round($a['won'] / $a['leads'] * 100) ?>%)</span><?php endif; ?></td>
              <td class="p-3 text-end tabular-nums whitespace-nowrap"><bdi dir="ltr"><?= $vals ? e(implode(' + ', array_map(function ($k, $v) { return ads_money($v, (string)$k ?: null); }, array_keys($vals), $vals))) : '-' ?></bdi></td>
              <td class="p-3 text-end tabular-nums"><?php if ($roas !== null): ?><span class="rounded px-1.5 py-0.5 font-semibold <?= $roas >= 1 ? 'bg-lime-100 text-lime-800' : 'bg-red-50 text-red-700' ?>" dir="ltr"><?= e(number_format($roas, 1)) ?>×</span><?php elseif ($curDiff && $sp > 0): ?><span class="text-xs text-ink-500"><?= e(t('عملة الصفقات غير عملة الصرف')) ?></span><?php else: ?>-<?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div>
      </section>
      <?php endif; ?>

      <section class="card overflow-hidden<?= is_embed() ? ' hidden' : '' ?>" id="ld-list">
        <div class="p-4 border-b border-ink-200 flex flex-wrap items-center gap-2">
          <h2 class="font-bold text-ink-900 me-auto"><?= e(t('العملاء المحتملين')) ?> <span class="text-xs font-normal text-ink-500">(<span id="ld-count"><?= count($leads) ?></span><?= $next ? ' ' . e(t('في هذه الصفحة')) : '' ?>)</span></h2>
          <?php if ($leads): ?>
          <input id="ld-q" type="search" class="input !mt-0 !h-9 !py-0 w-60 text-sm" placeholder="<?= e(t('ابحث في هذه الصفحة')) ?> (/)" aria-label="<?= e(t('ابحث في عملاء هذه الصفحة بالاسم أو الرقم أو البريد')) ?>">
          <?php if ($canCrm && module_enabled('crm') && can('crm.view')): ?><a id="ld-all" class="link text-sm ld-lk" target="_top" hidden href="<?= e(url('prospects')) ?>"><?= e(t('ابحث في كل العملاء')) ?></a><?php endif; ?>
          <div id="ld-chips" class="w-full flex flex-wrap gap-1.5"></div>
          <?php endif; ?>
        </div>
        <?php if ($leads && !$canCrm): ?><p class="px-4 py-2.5 text-sm text-ink-600 border-b border-ink-200"><?= e(t('الأسماء وبيانات التواصل تظهر لمن يملك صلاحية العملاء.')) ?></p><?php endif; ?>
        <?php if (!$leads): ?>
          <?php if (!$apiError): ?><div class="ds-state"><div class="ds-state-ico"><?= ui_icon('users', 'w-7 h-7') ?></div><div class="ds-state-title"><?= e($formId !== '' ? t('لا يوجد عملاء من هذا النموذج') : t('لا يوجد عملاء بعد')) ?></div><div class="ds-state-text"><?= e($formId !== '' ? t('اختر «كل النماذج» لترى عملاء النماذج الأخرى.') : t('سيظهر هنا كل من يرسل نموذجًا من إعلاناتك.')) ?></div><a class="btn-ghost mt-3" href="<?= e($formId !== '' ? url('leads', array_filter(['form' => null] + $base)) : url('ad_builder')) ?>"><?= e($formId !== '' ? t('كل النماذج') : t('صفحة الإعلانات')) ?></a></div><?php endif; ?>
        <?php else: ?>
          <div class="divide-y divide-ink-100">
            <?php foreach ($leads as $l):
              $lid = (string)($l['id'] ?? $l['leadId'] ?? ''); $m = $meta[$lid] ?? null; $stage = $m['stage'] ?? 'new';
              $fl = []; foreach ((array)($l['fields'] ?? []) as $k => $v) $fl[mb_strtolower((string)$k)] = is_scalar($v) ? (string)$v : '';
              $dm = crm_ad_lead_map($l); $name = $dm['name'] === '-' ? '' : $dm['name']; $co = $dm['company']; // نفس قراءة القائمة الموحدة: «company_name» ليست اسم العميل
              $phone = $dm['phone']; $mail = $dm['email']; if (!$canCrm) { $name = $co = $phone = $mail = ''; $l['fields'] = $fl = []; } // عرض الإعلانات وحده لا يكشف بيانات التواصل
              $cid = (string)($l['campaignId'] ?? ''); $cur = isset($m['deal_value']) && (string)$m['deal_cur'] !== '' ? (string)$m['deal_cur'] : ($crmCur ?: (string)($campMap[$cid]['cur'] ?? ''));
              ?>
              <div class="ld-row p-4" data-id="<?= e($lid) ?>" data-camp="<?= e($cid) ?>" data-stage="<?= e($stage) ?>" data-rev="<?= e($ldRev($m)) ?>" data-mail="<?= e($mail) ?>" data-t="<?= e((string)($l['createdTime'] ?? '')) ?>" data-phone-raw="<?= e($phone) ?>" data-q="<?= e(mb_strtolower(implode(' ', $fl) . ' ' . ($l['formName'] ?? '') . ' ' . ($campMap[$cid]['name'] ?? ''))) ?>">
                <div class="flex flex-wrap items-start gap-3 mb-2">
                  <div class="w-10 h-10 shrink-0 rounded-full bg-brand-100 text-brand-700 grid place-items-center font-bold"><?= e(mb_substr($name ?: '?', 0, 1)) ?></div>
                  <div class="ld-who min-w-0 flex-1">
                    <div class="font-semibold text-ink-900"><bdi><?= e($name ?: ($canCrm ? t('بدون اسم') : t('عميل محتمل'))) ?></bdi></div>
                    <div class="text-xs text-ink-500 flex flex-wrap gap-x-2" dir="auto"><?php if ($phone): ?><span dir="ltr" class="ld-ph"><?= e($phone) ?></span><?php endif; ?><?php if ($mail): ?><span dir="ltr"><?= e($mail) ?></span><?php endif; ?>
                      <?php if ($cid !== '' && isset($campMap[$cid])): ?><a href="<?= e($campUrl($cid)) ?>" class="link ld-lk"><?= e(t('من حملة: %s', $campMap[$cid]['name'])) ?></a><?php endif; ?></div>
                  </div>
                  <div class="ld-acts flex items-center gap-1.5"></div>
                  <div class="flex items-center gap-2">
                    <select <?= $canEdit ? '' : 'disabled' ?> class="ld-stage input !mt-0 !h-9 !py-0 !w-auto text-sm" aria-label="<?= e(t('حالة العميل')) ?>"><?php foreach ($stages as $k => $lbl): ?><option value="<?= e($k) ?>" <?= $k === $stage ? 'selected' : '' ?>><?= e($lbl) ?></option><?php endforeach; ?></select>
                    <input class="ld-val input !mt-0 !h-9 !py-0 !w-32 text-sm <?= $stage === 'converted' ? '' : 'hidden' ?>" type="text" maxlength="20" inputmode="decimal" dir="ltr" <?= $canEdit ? '' : 'disabled' ?> placeholder="<?= e(t('قيمة الصفقة') . ($cur ? ' (' . $cur . ')' : '')) ?>" aria-label="<?= e(t('قيمة الصفقة') . ($cur ? ' (' . $cur . ')' : '')) ?>" value="<?= e(isset($m['deal_value']) ? (string)(float)$m['deal_value'] : '') ?>"><?php if ($cur): ?><span class="ld-cur text-xs text-ink-500 <?= $stage === 'converted' ? '' : 'hidden' ?>" dir="ltr"><?= e($cur) ?></span><?php endif; ?><span class="ld-sv text-xs" role="status"></span>
                  </div>
                </div>
                <?php $nt = (string)($m['note'] ?? ''); if ($nt === '' && $canEdit): ?><button type="button" class="ld-addn link text-xs ld-lk"><?= e(t('أضف ملاحظة')) ?></button><?php endif; ?>
                <input <?= $canEdit ? '' : 'disabled' ?><?= $nt === '' ? ' hidden' : '' ?> class="ld-note input !mt-0 !py-1.5 text-sm mb-2" maxlength="500" placeholder="<?= e(t('ملاحظة (اختياري)، مثال: طلب معاودة الاتصال غدًا')) ?>" value="<?= e($m['note'] ?? '') ?>" aria-label="<?= e(t('ملاحظة')) ?>">
                <div class="flex flex-wrap items-center gap-2 text-xs text-ink-500">
                  <span><?= e(fmt_date($l['createdTime'] ?? null, 'd/m/Y h:i A')) ?></span>
                  <span>· <?= e($l['formName'] ?? $l['formId'] ?? '') ?></span>
                  <?php if (!empty($l['status'])): ?><span class="badge"><?= e($statuses[strtolower((string)$l['status'])] ?? $l['status']) ?></span><?php endif; ?>
                  <?php if (!empty($l['isOrganic'])): ?><span class="badge"><?= e(t('بدون إعلان مدفوع')) ?></span><?php endif; ?>
                </div>
                <dl class="mt-2 grid sm:grid-cols-2 lg:grid-cols-3 gap-x-4 gap-y-1 text-sm">
                  <?php foreach ((array)($l['fields'] ?? []) as $k => $v): if ($v === null || $v === [] || (is_scalar($v) && trim((string)$v) === '')) continue; if (is_scalar($v) && in_array((string)$v, array_filter([$name, $phone, $mail]), true)) continue; ?>
                    <div class="min-w-0"><dt class="inline text-ink-500"><?= e($fLbl[mb_strtolower(trim((string)$k))] ?? utrim(str_replace('_', ' ', (string)$k), ' :؟?')) ?>:</dt> <dd class="inline text-ink-900 break-words"><?= e(is_scalar($v) ? (string)$v : implode('، ', array_filter((array)$v, 'is_scalar'))) ?></dd></div>
                  <?php endforeach; ?>
                </dl>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <?php if ($next || $cursor !== ''): ?><nav class="flex justify-between gap-3 p-3 text-sm border-t border-ink-200" aria-label="<?= e(t('صفحات العملاء')) ?>"><?php if ($cursor !== ''): ?><a href="<?= e(url('leads', array_filter($base))) ?>" class="link"><?= e(t('الأحدث')) ?></a><?php endif; ?><?php if ($next): ?><a href="<?= e(url('leads', array_filter($base + ['cursor' => $next]))) ?>" class="link ms-auto"><?= e(t('الأقدم')) ?></a><?php endif; ?></nav><?php endif; ?>
      </section>

      <details class="card p-0 overflow-hidden group" id="ld-forms"<?= $formsError || !$leads ? ' open' : '' ?>>
        <summary class="cursor-pointer list-none flex items-center gap-2 p-4 font-bold text-ink-900"><h2 class="text-base"><?= e(t('نماذج الإعلانات')) ?></h2> <span class="text-xs font-normal text-ink-500"><?= $forms ? '(' . count($forms) . ')' : '' ?></span><?= ui_icon('chevron-down', 'w-4 h-4 ms-auto text-ink-500 transition group-open:rotate-180') ?></summary>
        <div class="p-4 border-t border-ink-200">
        <?php if ($formsError): ?><p class="text-sm text-red-700" role="alert"><?= e(t('تعذّر جلب النماذج: %s', $formsError)) ?></p>
        <?php elseif (!$forms): ?><p class="text-sm text-ink-500"><?= e(t('مفيش فورمات على الحساب ده. الفورمات بتتعمل من مدير الإعلانات في المنصة.')) ?></p>
        <?php else: ?>
          <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2">
            <?php foreach ($forms as $f): $fid = (string)($f['id'] ?? $f['formId'] ?? ''); ?>
              <a href="<?= e(url('leads', array_filter(['form' => $fid] + $base))) ?>" class="rounded-lg border p-3 hover:bg-ink-50 <?= $fid === $formId ? 'border-brand-500 bg-brand-50' : 'border-ink-200' ?>"<?= $fid === $formId ? ' aria-current="true"' : '' ?>>
                <div class="font-medium text-sm text-ink-900"><?= e($f['name'] ?? $fid) ?></div>
                <div class="text-xs text-ink-500 mt-1"><?php $fs = strtoupper((string)($f['status'] ?? '')); echo e(['ACTIVE' => t('نشط'), 'PUBLISHED' => t('نشط'), 'ARCHIVED' => t('مؤرشف'), 'DELETED' => t('محذوف'), 'DRAFT' => t('مسودة'), 'PAUSED' => t('متوقف')][$fs] ?? ($f['status'] ?? '')); if (isset($f['leadsCount']) || isset($f['leads_count'])): ?> · <?= e(t('%s عميل', ads_num($f['leadsCount'] ?? $f['leads_count']))) ?><?php endif; ?></div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        </div>
      </details>

      <?php endif; ?>
    </div>
    <script>window.LDX = <?= json_encode(['csrf' => csrf_token(), 'url' => url('leads'), 'stages' => $stages, 'all' => t('الكل'), 'saved' => t('اتحفظ'), 'err' => t('ما اتحفظش، جرّب تاني'),
      'wa' => t('واتساب'), 'call' => t('اتصال'), 'mail' => t('إيميل'), 'copy' => t('انسخ الرقم'), 'copied' => t('اتنسخ'), 'imp' => $doImport, 'impN' => t('أُضيف %s عميل جديد إلى قائمة العملاء الموحدة.'), 'unsaved' => t('لم يُحفظ'), 'retry' => t('إعادة المحاولة'), 'impErr' => t('تعذّرت إضافة العملاء إلى قائمة العملاء الموحدة.'), 'saving' => t('جارٍ الحفظ…'), 'now' => t('الآن'), 'fresh' => t('آخر 24 ساعة'), 'empty' => t('مفيش نتايج'), 'campEmpty' => t('عملاء هذه الحملة ليسوا في هذه الصفحة. اضغط «الأقدم» لعرض المزيد.'),
      'filterCamp' => t('بيعرض عملاء حملة واحدة'), 'clear' => t('إلغاء'), 'ago' => ['m' => t('من %s دقيقة'), 'h' => t('من %s ساعة'), 'd' => t('من %s يوم')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <?php $hasPh = false; if ($canCrm) foreach ($leads as $l) if (crm_ad_lead_map($l)['phone'] !== '') { $hasPh = true; break; } if ($hasPh): /* مكتبة الأرقام كبيرة: مع الأرقام فقط */ ?><script>window.__phoneLoad = 1;</script><script src="assets/vendor/libphonenumber-max.js?v=1.11.12"></script><script src="assets/phone.js?v=<?= asset_v('assets/phone.js') ?>"></script><?php endif; ?>
    <script src="assets/ui-leads.js?v=<?= asset_v('assets/ui-leads.js') ?>"></script>
    <script>(function () { var t = document.querySelector('#ld-attr table'); if (!t) return; var hs = [].map.call(t.querySelectorAll('thead th'), function (h) { return h.textContent.trim(); });
      t.querySelectorAll('tbody tr').forEach(function (r) { [].forEach.call(r.children, function (td, i) { td.setAttribute('data-l', hs[i] || ''); }); }); })();
    if (window.self !== window.top) document.querySelectorAll('main a[href]').forEach(function (a) { if (!a.target) a.target = '_top'; });</script>
    <?php
}, ['full' => true]);
