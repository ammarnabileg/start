<?php
/** الموردون: شركات توفّر نفس خدمات/منتجات الشركة (من قاعدة المعرفة)، ولكل شركة أكثر من شخص تواصل */
if (!can('vendors.view')) redirect(url('dashboard'));
$wid = (int)ws('id');
$canEdit = can('vendors.edit'); $canRfq = can('vendors.rfq');
$canManage = can('vendors.manage'); $me = (int)(current_user()['id'] ?? 0); // الحذف والاستيراد والتصدير: لمن يدير العملاء، أو لصاحب السجل نفسه
$mine = function ($owner) use ($canManage, $me) { return $canManage || ($me && (int)$owner === $me); };
vendors_db17(); vb_db();

// Excel: تنزيل ملف واحد فيه الشركات والأشخاص وروابط المورد بالموزّع وقائمة الخدمات
if (($_GET['xl'] ?? '') === 'export') {
    if (!$canManage) { flash('error', t('ليست لديك صلاحية تصدير بيانات الموردين.')); redirect(url('vendors')); }
    [$bin, $xc, $xp, $xl] = vxl_export($wid); log_activity('vendors.export', $xc . ' · ' . $xp . ' · ' . $xl);
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
    header('Content-Disposition: attachment; filename="vendors-' . fmt_date(gmdate('Y-m-d H:i:s') . ' UTC', 'Y-m-d') . '.xlsx"'); header('Content-Length: ' . strlen($bin));
    echo $bin; exit;
}

if (!$canRfq && (isset($_GET['rfq_file']) || isset($_GET['rfq_qfile']) || isset($_GET['rfq_report']) || in_array($_GET['ajax'] ?? '', ['rfq', 'rfqs', 'rfq_logo', 'rfq_plus', 'rfq_hist', 'rfq_tpls'], true))) { http_response_code(403); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => t('طلبات التسعير غير متاحة لدورك. اطلبها من مالك الشركة.')], JSON_UNESCAPED_UNICODE)); }
// خدمات ومنتجات الشركة من قاعدة المعرفة
$kbSvc = []; $kbSec = []; // $kbSec: قطاعات كل خدمة من خانة «النطاق» في قاعدة المعرفة
if (function_exists('kb_get')) foreach ((array)(kb_get($wid)['services']['rows'] ?? []) as $r) { $n = trim((string)($r['name'] ?? '')); if ($n === '') continue; $kbSvc[$n] = true; $sc = trim((string)($r['scope'] ?? '')); $sk = mb_strtolower($n, 'UTF-8'); if ($sc !== '' && !in_array($sc, $kbSec[$sk] ?? [], true)) $kbSec[$sk][] = $sc; }
$kbSvc = array_keys($kbSvc);

$J = function (array $d, int $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
$getV = function (int $id) use ($wid) { $st = db()->prepare('SELECT * FROM vendors WHERE id = ? AND workspace_id = ?'); $st->execute([$id, $wid]); return $st->fetch() ?: null; };
$clean = function ($v, int $max = 255) { return mb_substr(trim((string)$v), 0, $max); };
$vpFill = function (int $vid) use ($wid) { vendors_phones_fill($wid, [$vid]); }; // أرقام وصلت من Apollo قبل حفظ الشخص أو بعده
// عملة عرض الشركة: المرسلة مع الطلب، وإلا المحفوظة
$curOf = function (int $rid, int $cid) use ($wid): string { $c = is_string($_POST['cur'] ?? null) ? trim($_POST['cur']) : ''; if ($c !== '') return $c;
    $q = db()->prepare('SELECT results FROM vendor_rfqs WHERE id = ? AND workspace_id = ?'); $q->execute([$rid, $wid]); foreach (json_decode((string)$q->fetchColumn(), true) ?: [] as $x) if ((int)($x['id'] ?? 0) === $cid) return (string)($x['cur'] ?? ''); return ''; };
$contacts = function (int $vid) use ($wid, $getV) { return vendors_people_of($wid, [$vid => (string)($getV($vid)['country'] ?? '')])[$vid]; };
$lock = function () use ($wid, $J) { if (!ai_lock('vendor_dom', $wid, 5)) $J(['ok' => false, 'error' => t('يحفظ زميل شركة أخرى الآن. أعد المحاولة بعد لحظات.')], 429); }; // نافذتان لا تنشئان الشركة نفسها مرتين
// هاتف مكتوب في نموذج: يُقبل كما هو إن لم يتغيّر، وإلا فلا بد أن يكون رقمًا
$phone = function ($raw, $old = '') use ($clean, $J) { $p = vendors_phone_in($raw); if ($p === null && $clean($raw, 40) === (string)$old) return (string)$old; if ($p === null) $J(['ok' => false, 'field' => 'phone', 'error' => t('اكتب رقم هاتف صحيحًا، من 7 إلى 15 رقمًا.')], 422); return $p; };
// رابط توزيع معكوس: كل شركة موزّع للأخرى، فيُسأل قبل الحفظ
$rev = function (int $v, int $d, string $vn, string $dn) use ($J) { if (!empty($_POST['force'])) return; $q = db()->prepare('SELECT 1 FROM vendor_links WHERE vendor_id = ? AND dist_id = ?'); $q->execute([$d, $v]); if ($q->fetchColumn()) $J(['ok' => false, 'reverse' => 1, 'error' => t('«%1$s» مسجّلة موزّعًا لـ«%2$s». هل تربط «%2$s» موزّعًا لـ«%1$s» أيضًا؟', $vn, $dn)], 409); };
// حفظ من نافذة فُتحت قبل تعديل زميل: لا يُكتب فوقه إلا بعد عرض الفروق وتأكيد صاحب النافذة
$clash = function (array $cur, array $new) use ($J) { $rev = is_string($_POST['rev'] ?? null) ? $_POST['rev'] : ''; if ($rev === '' || $rev === vendors_rev($cur)) return; $df = vendors_diff($cur, $new); if (!$df) return;
    $J(['ok' => false, 'clash' => $df, 'rev' => vendors_rev($cur), 'now' => ['services' => vendors_svc_names($cur['services'])] + array_map('strval', array_intersect_key($cur, array_flip(['name', 'domain', 'email', 'phone', 'country', 'city', 'status', 'rating', 'notes']))), 'error' => t('عدّل زميلك هذه الشركة بعد أن فتحتها.')], 409); };

// التسعيرات السابقة: القائمة والتفاصيل وتنزيل الملف
if (isset($_GET['rfq_file'])) {
    $q = db()->prepare('SELECT file_path, file_name FROM vendor_rfqs WHERE id = ? AND workspace_id = ?'); $q->execute([(int)$_GET['rfq_file'], $wid]); $r = $q->fetch();
    if (!$r || !$r['file_path'] || !preg_match('#^\d+/[a-f0-9]{32}\.[a-z0-9]{1,5}$#', $r['file_path']) || !is_file(UPLOADS_DIR . '/rfq/' . $r['file_path'])) { http_response_code(404); exit(t('الملف غير موجود.')); }
    $nm = preg_replace('/[\r\n"]/', '', (string)$r['file_name']) ?: 'rfq';
    header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($nm)); header('Cache-Control: private, no-store'); header('Content-Length: ' . filesize(UPLOADS_DIR . '/rfq/' . $r['file_path']));
    readfile(UPLOADS_DIR . '/rfq/' . $r['file_path']); exit;
}
// طلبات الصفحة (التحليل بالذكاء الاصطناعي، والإرسال، والبحث) لا تكتب في الجلسة: نحرّرها فورًا
// حتى لا تنتظر بقية صفحات المستخدم وطلباته حتى تنتهي عملية طويلة (كتحليل ملف قد يستغرق دقيقة)
if (($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['ajax']) || isset($_GET['rfq_file']) || isset($_GET['rfq_qfile'])) && session_status() === PHP_SESSION_ACTIVE) { csrf_token(); session_write_close(); }
if (($_GET['ajax'] ?? '') === 'logo') { $lv = $getV((int)($_GET['id'] ?? 0)); co_logo_send($lv ? tg_domain((string)$lv['domain']) : ''); } // شعار الشركة من نطاقها
if (($_GET['ajax'] ?? '') === 'peek') { $pv = $getV((int)($_GET['id'] ?? 0)); if (!$pv) $J(['ok' => false], 404); $J(peek_vendor($wid, $pv)); }
if (($_GET['ajax'] ?? '') === 'brief') { // نبذة الشركة من موقعها، بلا ذكاء اصطناعي
    $bv = $getV((int)($_GET['id'] ?? 0)); $bd = $bv ? tg_domain((string)$bv['domain']) : ''; if (!$bv) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404);
    if ($bd === '') $J(['ok' => true, 'none' => 1]); @set_time_limit(60);
    $J(['ok' => true, 'dom' => $bd] + vb_brief($bd, !empty($_GET['re'])));
}
if (($_GET['ajax'] ?? '') === 'rfq_logo') { // صورة شعار معدّل أو مرفوع لرسائل التسعير
    $lf = vendors_rfq_lg_path($wid, (string)($_GET['h'] ?? '')); if (!$lf || !is_file($lf)) { http_response_code(404); exit; }
    header('Content-Type: image/png'); header('Content-Length: ' . filesize($lf)); header('X-Content-Type-Options: nosniff'); header('Cache-Control: private, max-age=2592000, immutable'); readfile($lf); exit;
}
if (($_GET['ajax'] ?? '') === 'file') { $fv = $getV((int)($_GET['id'] ?? 0)); if (!$fv) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); $J(vendors_file($wid, $fv, $me, $canManage, $canRfq)); }
if (($_GET['ajax'] ?? '') === 'doc') vendors_doc_send($wid, (int)($_GET['id'] ?? 0));
if (($_GET['ajax'] ?? '') === 'act') { // سجل نشاط الشركة أو الطلب، يُجلب عند فتحه
    $k = ($_GET['t'] ?? '') === 'r' ? 'r' : 'v'; if ($k === 'r' && !$canRfq) $J(['ok' => false, 'error' => t('طلبات التسعير غير متاحة لدورك. اطلبها من مالك الشركة.')], 403);
    $J(['ok' => true, 'items' => vendors_activity($wid, $k, (int)($_GET['id'] ?? 0))]);
}
if (($_GET['ajax'] ?? '') === 'rfqs') {
    $all = !empty($_GET['all']) && $canManage; [$ids, $tot] = vendors_rfq_ids($wid, $_GET, $all ? 0 : max(50, min(300, (int)($_GET['n'] ?? 50)))); $out = array_fill_keys($ids, null);
    foreach (array_chunk($ids, 200) as $ch) { $q = db()->query('SELECT r.id, r.title, r.client, r.deadline, r.file_name, r.sent_n, r.total_n, r.status, IF(r.status = \'draft\' AND r.step = \'analyzing\' AND r.created_at < NOW() - INTERVAL 7 MINUTE, \'failed\', r.step) step, r.created_at, r.brief, u.name AS by_name FROM vendor_rfqs r LEFT JOIN users u ON u.id = r.user_id WHERE r.workspace_id = ' . (int)$wid . ' AND r.id IN (' . implode(',', $ch) . ')');
    foreach ($q->fetchAll() as $r) { $bf = json_decode((string)$r['brief'], true) ?: [];
        $out[(int)$r['id']] = ['id' => (int)$r['id'], 'title' => (string)$r['title'], 'client' => (string)$r['client'], 'deadline' => (string)$r['deadline'], 'file' => (string)$r['file_name'], 'sent' => (int)$r['sent_n'], 'total' => (int)$r['total_n'], 'status' => (string)$r['status'], 'step' => (string)$r['step'], 'at' => (string)$r['created_at'], 'by' => (string)$r['by_name'], 'items' => (int)($bf['items'] ?? 0), 'cos' => array_slice($bf['names'] ?? [], 0, 6), 'replied' => (int)($bf['replied'] ?? 0), 'best' => $bf['best'] ?? null, 'winner' => (string)($bf['win'] ?? '')]; } }
    $J(['ok' => true, 'items' => array_values(array_filter($out)), 'n' => $tot] + ($all || (int)($_GET['off'] ?? 0) ? [] : ['sum' => vendors_rfq_sum($wid)]));
}
// تنزيل ملف عرض سعر مستلم (داخل شركة المستخدم فقط)
if (isset($_GET['rfq_qfile'])) {
    $q = db()->prepare('SELECT file_path, file_name FROM vendor_rfq_quotes WHERE id = ? AND workspace_id = ?'); $q->execute([(int)$_GET['rfq_qfile'], $wid]); $r = $q->fetch();
    if (!$r || !$r['file_path'] || !preg_match('#^\d+/q_[a-f0-9]{32}\.[a-z0-9]{1,5}$#', $r['file_path']) || !is_file(UPLOADS_DIR . '/rfq/' . $r['file_path'])) { http_response_code(404); exit(t('الملف غير موجود.')); }
    $nm = str_replace(["\r", "\n", '"', '/', '\\'], '', (string)$r['file_name']) ?: 'quote';
    header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff'); header('Content-Disposition: attachment; filename="quote"; filename*=UTF-8\'\'' . rawurlencode($nm)); header('Content-Length: ' . filesize(UPLOADS_DIR . '/rfq/' . $r['file_path']));
    readfile(UPLOADS_DIR . '/rfq/' . $r['file_path']); exit;
}
if (($_GET['ajax'] ?? '') === 'rfq_plus') { $p = vrq_info($wid, (int)($_GET['id'] ?? 0), $me, $canManage); $J($p ? ['ok' => true] + $p : ['ok' => false, 'error' => t('الطلب غير موجود.')], $p ? 200 : 404); }
if (($_GET['ajax'] ?? '') === 'rfq_hist') { $hs = vrq_set($wid); $J(['ok' => true, 'base' => $hs['base'], 'set' => $hs, 'pts' => vrq_history($wid, mb_substr((string)(is_string($_GET['item'] ?? null) ? $_GET['item'] : ''), 0, 300), $hs)]); }
if (($_GET['ajax'] ?? '') === 'pub') { $pi = $canEdit ? vpb_info($wid, (int)($_GET['id'] ?? 0)) : null; $J($pi ? ['ok' => true] + $pi : ['ok' => false, 'error' => t('الشركة غير موجودة.')], $pi ? 200 : 404); } // رابط تحديث البيانات وما ينتظر الاعتماد
if (($_GET['ajax'] ?? '') === 'pubs') $J($canManage ? ['ok' => true, 'set' => vpb_set($wid), 'items' => vpb_lists($wid)] : ['ok' => false, 'error' => t('هذه الروابط يديرها مدير الموردين فقط.')], $canManage ? 200 : 403);
if (($_GET['ajax'] ?? '') === 'dash') $J(['ok' => true] + vdb_board($wid, $canEdit, $canManage, $canRfq)); // لوحة الموردين، تُحسب عند فتحها
if (($_GET['ajax'] ?? '') === 'cmp') { $cx = vdb_compare($wid, explode(',', is_string($_GET['ids'] ?? null) ? $_GET['ids'] : ''), $canRfq); $J(count($cx) > 1 ? ['ok' => true, 'items' => $cx] : ['ok' => false, 'error' => t('حدّد من شركتين إلى أربع للمقارنة.')], count($cx) > 1 ? 200 : 404); }
if (($_GET['ajax'] ?? '') === 'rfq_tpls') $J(['ok' => true, 'items' => vrq_tpls($wid, $me, $canManage)]);
if (isset($_GET['rfq_report'])) vrq_report($wid, (int)$_GET['rfq_report'], $me, $canManage);
$rfqBox = function ($res): string { foreach (json_decode((string)$res, true) ?: [] as $c) if (!empty($c['box'])) return (string)$c['box']; return ''; }; // بصمة الصندوق الشخصي أو المشترك الذي أُرسل منه الطلب
if (($_GET['ajax'] ?? '') === 'rfq') {
    $q = db()->prepare('SELECT r.*, u.name AS by_name FROM vendor_rfqs r LEFT JOIN users u ON u.id = r.user_id WHERE r.id = ? AND r.workspace_id = ?'); $q->execute([(int)($_GET['id'] ?? 0), $wid]); $r = $q->fetch();
    if (!$r) $J(['ok' => false, 'error' => t('الطلب غير موجود.')], 404);
    $rib = vi_status($wid, (int)$r['user_id'], (string)$r['sender'], $rfqBox($r['results'] ?? ($n['results'] ?? ''))); if ($r['sender'] === 'personal' && (int)$r['user_id'] !== $me) $rib['box'] = ''; // البريد الشخصي لعضو آخر لا يُعرض عنوانه
    $J(['ok' => true, 'can_del' => $mine($r['user_id']), 'r' => ['id' => (int)$r['id'], 'title' => (string)$r['title'], 'client' => (string)$r['client'], 'deadline' => (string)$r['deadline'], 'file' => (string)$r['file_name'], 'has_file' => (bool)$r['file_path'], 'sender' => (string)$r['sender'], 'sent' => (int)$r['sent_n'], 'total' => (int)$r['total_n'], 'status' => (string)$r['status'], 'note' => (string)$r['note'], 'at' => (string)$r['created_at'], 'by' => (string)$r['by_name'],
        'items' => json_decode((string)$r['items'], true) ?: [], 'results' => json_decode((string)$r['results'], true) ?: [], 'quotes' => vendors_q_list($wid, (int)$r['id']), 'inbox' => $rib, 'dl' => url('vendors', ['rfq_file' => (int)$r['id']])]]);
}

// أهم الأشخاص في شركة المورد/الموزّع من Apollo (البحث لا يصرف رصيدًا، والكشف يصرف)
if (($_GET['ajax'] ?? '') === 'apollo') {
    $v = $getV((int)($_GET['id'] ?? 0)); if (!$v) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404);
    if (!crm_has_key()) $J(['ok' => true, 'noapollo' => 1]);
    if (empty($v['domain'])) $J(['ok' => true, 'nodomain' => 1]);
    try { $r = tg_people(['domain' => $v['domain'], 'ext_id' => 'dom:' . $v['domain']], max(1, (int)($_GET['page'] ?? 1))); }
    catch (Throwable $e) { $J(['ok' => false, 'error' => vendors_err($e, t('تعذّر جلب الأشخاص من Apollo. أعد المحاولة بعد قليل.'))]); }
    $h = db()->prepare('SELECT ext_id FROM vendor_contacts WHERE vendor_id = ? AND ext_id IS NOT NULL'); $h->execute([(int)$v['id']]); $have = array_flip($h->fetchAll(PDO::FETCH_COLUMN));
    $r['people'] = array_values(array_filter($r['people'], function ($p) use ($have) { return !isset($have[$p['id']]); }));
    $J(['ok' => true] + $r + ['reveal' => can('crm.reveal')]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? '');
    if (!$canEdit && in_array($a, ['save', 'del', 'restore', 'bulk', 'link', 'unlink', 'dist', 'contact', 'contact_del'], true)) $J(['ok' => false, 'error' => t('دورك يسمح بعرض الموردين فقط. اطلب صلاحية التعديل من مالك الشركة.')], 403);
    if (!$canRfq && strncmp($a, 'rfq_', 4) === 0) $J(['ok' => false, 'error' => t('طلبات التسعير غير متاحة لدورك. اطلبها من مالك الشركة.')], 403);
    if (in_array($a, ['xl_preview', 'xl_apply'], true) && !$canManage) $J(['ok' => false, 'error' => t('استيراد الموردين متاح لمن يدير الموردين فقط.')], 403);
    if ($a === 'xl_preview' || $a === 'xl_apply') { // Excel: معاينة ملف الاستيراد، ثم حفظه بعد التأكيد
        $f = $_FILES['file'] ?? null; $fe = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
        if (!$f || $fe !== UPLOAD_ERR_OK) $J(['ok' => false, 'error' => in_array($fe, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) ? t('حجم الملف أكبر من المسموح على الخادم.') : t('تعذّر رفع الملف.')]);
        if (!preg_match('/\.xlsx$/i', (string)$f['name'])) $J(['ok' => false, 'error' => t('ارفع الملف بصيغة Excel (xlsx). إن كان بصيغة أخرى فاحفظه من Excel بهذه الصيغة أولًا.')]);
        @set_time_limit(120);
        // القفل قبل قراءة البيانات: حفظان معًا للملف نفسه كانا يجتازان فحص البصمة ويكرران الشركات. وقفل الدومين يمنع إضافة الشركة نفسها من النافذة أثناء الحفظ
        if ($a === 'xl_apply' && (!ai_lock('vendors_xl', $wid) || !ai_lock('vendor_dom', $wid, 5))) $J(['ok' => false, 'error' => t('يوجد استيراد آخر يُحفظ الآن. انتظر لحظات ثم أعد المحاولة.')], 409);
        try { $plan = vxl_plan($wid, $f['tmp_name']); } catch (Throwable $e) { error_log('vxl_plan: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّرت قراءة الملف. تأكد أنه ملف Excel سليم.')]); }
        if (empty($plan['ok'])) $J(['ok' => false, 'error' => (string)($plan['error'] ?? t('حدثت مشكلة.'))]);
        if ($a === 'xl_preview') $J(vxl_public($plan));
        if (!hash_equals((string)$plan['sig'], (string)($_POST['sig'] ?? ''))) $J(['stale' => true] + vxl_public($plan)); // تغيّرت البيانات منذ المعاينة: نعرض معاينة جديدة ولا نحفظ
        if (!$plan['total']) $J(['ok' => true, 'done' => $plan['sum']]);
        try { $done = vxl_apply($wid, $plan); } catch (Throwable $e) { error_log('vxl_apply: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر حفظ التغييرات، ولم يُحفظ منها شيء. أعد المحاولة.')]); }
        $s = $plan['sum']; log_activity('vendors.import', '+' . $s['c']['new'] . ' ~' . $s['c']['upd'] . ' · +' . $s['p']['new'] . ' ~' . $s['p']['upd'] . ' · +' . $s['l']['new']);
        $J(['ok' => true, 'done' => $done]);
    }
    if ($a === 'rfq_analyze' || $a === 'rfq_reanalyze') { // تسعير RFQ: تحليل الملف وترشيح الموردين لكل بند (أو إعادة تحليل ملف مسودة تعذّر تحليلها)
        @set_time_limit(180);
        if (!ai_connection()) $J(['ok' => false, 'error' => t('اربط مزود ذكاء اصطناعي أولًا من التكاملات.')]);
        if ($a === 'rfq_reanalyze') {
            $did = (int)($_POST['id'] ?? 0); $q = db()->prepare("SELECT file_name, state FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND status = 'draft' AND (step IN ('failed', 'items') OR (step = 'analyzing' AND created_at < NOW() - INTERVAL 7 MINUTE))"); $q->execute([$did, $wid]); $row = $q->fetch();
            $st0 = $row ? (json_decode((string)$row['state'], true) ?: []) : []; $tok = (string)($st0['J']['tok'] ?? ''); $sf = $row ? vendors_rfq_file($wid, $tok) : null;
            if (!$sf) $J(['ok' => false, 'error' => t('الملف لم يعد متاحًا. ارفعه من جديد.')]);
            $f = ['name' => (string)($st0['J']['file'] ?? $row['file_name']), 'type' => $sf['mime'], 'size' => (int)($st0['J']['size'] ?? @filesize($sf['path']))]; $ct = vendors_rfq_pin_base($wid, $tok) . '.txt'; $cl = is_file($ct) ? ['text' => (string)@file_get_contents($ct), 'method' => 'browser'] : null; $uid0 = (int)(current_user()['id'] ?? 0);
            $uq = db()->prepare("UPDATE vendor_rfqs SET step = 'analyzing', created_at = NOW() WHERE id = ? AND workspace_id = ? AND status = 'draft' AND (step IN ('failed', 'items') OR (step = 'analyzing' AND created_at < NOW() - INTERVAL 7 MINUTE))"); $uq->execute([$did, $wid]); if (!$uq->rowCount()) $J(['ok' => false, 'error' => t('يُحلَّل هذا الملف الآن بالفعل.')], 409); // ضغطتان متتاليتان لا تصرفان تحليلين
        } else {
        $f = $_FILES['file'] ?? null; if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) $J(['ok' => false, 'error' => t('تعذّر رفع الملف.')]);
        if (!vendors_rfq_ext_ok((string)$f['name'])) $J(['ok' => false, 'error' => t('نوع الملف غير مدعوم. ارفع PDF أو Excel أو Word أو صورة.')]);
        if ((int)$f['size'] > 20 * 1024 * 1024) $J(['ok' => false, 'error' => t('حجم الملف أكبر من 20 ميجابايت.')]);
        $bz = db()->prepare("SELECT COUNT(*) FROM vendor_rfqs WHERE workspace_id = ? AND status = 'draft' AND step = 'analyzing' AND created_at > NOW() - INTERVAL 7 MINUTE"); $bz->execute([$wid]); if ((int)$bz->fetchColumn() >= 3) $J(['ok' => false, 'error' => t('ثلاثة ملفات تُحلَّل الآن. انتظر انتهاء أحدها ثم أعد المحاولة.')], 429);
        $cl = isset($_POST['client_text']) ? ['text' => mb_substr((string)$_POST['client_text'], 0, 400000), 'method' => (string)($_POST['client_method'] ?? '')] : null; // نص استخرجه المتصفح (PDF.js / OCR) دون ذكاء اصطناعي
        // التحليل قد يتجاوز مهلة الخادم (60 ثانية): نحفظ الملف ونردّ فورًا برقم مهمة، ثم نحلّل في الخلفية والصفحة تسأل عن النتيجة
        $tok = vendors_rfq_store($wid, $f['tmp_name'], (string)$f['name'], (string)($f['type'] ?? '')); $sf = $tok ? vendors_rfq_file($wid, $tok) : null;
        if (!$sf) $J(['ok' => false, 'error' => t('تعذّر رفع الملف.')]);
        // مسودة في السجل منذ لحظة الرفع: لو أُغلقت النافذة أثناء التحليل تبقى النتيجة محفوظة ويكمل منها لاحقًا
        vendors_rfq_pin($wid, $tok); if ($cl) @file_put_contents(vendors_rfq_pin_base($wid, $tok) . '.txt', $cl['text']); $uid0 = (int)(current_user()['id'] ?? 0);
        db()->prepare("INSERT INTO vendor_rfqs (workspace_id, user_id, file_name, items, results, status, step, state) VALUES (?, ?, ?, '[]', '[]', 'draft', 'analyzing', ?)")->execute([$wid, $uid0 ?: null, mb_substr((string)$f['name'], 0, 255), json_encode(['J' => ['tok' => $tok, 'file' => (string)$f['name'], 'size' => (int)$f['size']]], JSON_UNESCAPED_UNICODE)]);
        $did = (int)db()->lastInsertId();
        }
        $run = function () use ($wid, $sf, $f, $kbSvc, $cl, $tok, $did) { $r = vendors_rfq_analyze($wid, $sf['path'], (string)$f['name'], (string)($f['type'] ?? ''), $kbSvc, $cl); if (!empty($r['ok'])) { $r['size'] = (int)$f['size']; $r['tok'] = $tok; $r['file'] = (string)$f['name']; }
            $r['draft'] = $did; $ok = !empty($r['ok']);
            db()->prepare("UPDATE vendor_rfqs SET step = ?, state = ?, title = ?, client = ?, deadline = ? WHERE id = ? AND workspace_id = ? AND status = 'draft' AND step = 'analyzing'")
                ->execute([$ok ? 'items' : 'failed', json_encode($ok ? ['J' => $r] : ['J' => ['tok' => $tok, 'file' => (string)$f['name'], 'size' => (int)$f['size']], 'err' => (string)($r['error'] ?? '')], JSON_UNESCAPED_UNICODE), $ok ? (mb_substr((string)($r['title'] ?? ''), 0, 255) ?: null) : null, $ok ? (mb_substr((string)($r['client'] ?? ''), 0, 190) ?: null) : null, $ok ? (mb_substr((string)($r['deadline'] ?? ''), 0, 60) ?: null) : null, $did, $wid]); vendors_rfq_dirty($did);
            return $r; };
        if (!function_exists('fastcgi_finish_request')) $J($run());
        $jf = vendors_rfq_dir() . '/' . $wid . '_' . $tok . '.job'; $t0 = time(); @file_put_contents($jf, json_encode(['st' => 'run', 'at' => $t0]));
        $GLOBALS['rfq_prog'] = function ($p) use ($jf, $t0) { @file_put_contents($jf, json_encode(['st' => 'run', 'at' => $t0, 'p' => $p], JSON_UNESCAPED_UNICODE)); };
        header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true, 'job' => $tok, 'draft' => $did]); ignore_user_abort(true); fastcgi_finish_request(); $GLOBALS['ai_bg'] = true;
        @set_time_limit(300); try { $r = $run(); } catch (Throwable $e) { $r = ['ok' => false, 'error' => t('تعذّر تحليل الملف.'), 'draft' => $did]; }
        @file_put_contents($jf, json_encode(['st' => 'done', 'r' => $r], JSON_UNESCAPED_UNICODE)); exit;
    }
    if ($a === 'rfq_dsave') { // حفظ المسودة تلقائيًا عند كل تعديل أو انتقال بين الخطوات
        $id = (int)($_POST['id'] ?? 0); $st = (string)($_POST['state'] ?? ''); $stp = in_array($_POST['step'] ?? '', ['items', 'prep'], true) ? $_POST['step'] : 'items';
        if ($st === '' || strlen($st) > 3000000 || !is_array(json_decode($st, true))) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 422);
        preg_match_all('/"tok":"([a-f0-9]{24})"/', $st, $m); foreach (array_unique($m[1]) as $t) vendors_rfq_pin($wid, $t);
        $its = []; foreach (array_slice((array)((json_decode($st, true) ?: [])['J']['items'] ?? []), 0, 200) as $it) if (is_array($it) && trim((string)($it['item'] ?? '')) !== '') $its[] = ['item' => mb_substr((string)$it['item'], 0, 300), 'qty' => mb_substr((string)($it['qty'] ?? ''), 0, 60), 'spec' => mb_substr((string)($it['spec'] ?? ''), 0, 600)];
        $pd = db(); $pd->beginTransaction(); $cq = $pd->prepare("SELECT state, status, step FROM vendor_rfqs WHERE id = ? AND workspace_id = ? FOR UPDATE"); $cq->execute([$id, $wid]); $cr = $cq->fetch();
        if (!$cr || $cr['status'] !== 'draft' || $cr['step'] === 'analyzing') { $pd->rollBack(); $J(['ok' => false, 'gone' => true, 'error' => t('هذه المسودة لم تعد متاحة.')], 409); }
        $rv = (string)($_POST['rev'] ?? ''); if ($rv !== '' && !hash_equals(vendors_rfq_rev((string)$cr['state']), $rv)) { $pd->rollBack(); $J(['ok' => false, 'conflict' => true, 'error' => t('عُدّلت هذه المسودة من نافذة أخرى. أعد فتحها من «التسعيرات السابقة» لترى آخر نسخة.')], 409); }
        $q = $pd->prepare("UPDATE vendor_rfqs SET state = ?, step = ?, items = ?, title = ?, client = ?, deadline = ? WHERE id = ? AND workspace_id = ? AND status = 'draft'");
        $q->execute([$st, $stp, json_encode($its, JSON_UNESCAPED_UNICODE), $clean($_POST['title'] ?? '', 255) ?: null, $clean($_POST['client'] ?? '', 190) ?: null, $clean($_POST['deadline'] ?? '', 60) ?: null, $id, $wid]); vendors_rfq_dirty($id); $pd->commit();
        $J(['ok' => true, 'rev' => vendors_rfq_rev($st)]);
    }
    if ($a === 'rfq_dnew') { // مسودة لطلب يدوي (دون ملف)
        $uid0 = (int)(current_user()['id'] ?? 0);
        db()->prepare("INSERT INTO vendor_rfqs (workspace_id, user_id, items, results, status, step, state) VALUES (?, ?, '[]', '[]', 'draft', 'items', '{}')")->execute([$wid, $uid0 ?: null]);
        $J(['ok' => true, 'id' => (int)db()->lastInsertId(), 'rev' => vendors_rfq_rev('{}')]);
    }
    if ($a === 'rfq_dload') { // فتح مسودة للمتابعة
        db()->prepare("UPDATE vendor_rfqs SET step = 'failed' WHERE workspace_id = ? AND status = 'draft' AND step = 'analyzing' AND created_at < NOW() - INTERVAL 7 MINUTE")->execute([$wid]);
        $q = db()->prepare("SELECT id, status, step, state, file_name FROM vendor_rfqs WHERE id = ? AND workspace_id = ?"); $q->execute([(int)($_POST['id'] ?? 0), $wid]); $r = $q->fetch();
        if (!$r || $r['status'] !== 'draft') $J(['ok' => false, 'error' => t('هذه المسودة لم تعد متاحة.')], 404);
        $stt = json_decode((string)$r['state'], true) ?: []; $miss = [];
        if ($r['step'] === 'analyzing') { $jf = vendors_rfq_dir() . '/' . $wid . '_' . (string)($stt['J']['tok'] ?? '') . '.job'; $jj = is_file($jf) ? (json_decode((string)@file_get_contents($jf), true) ?: []) : []; $J(['ok' => true, 'id' => (int)$r['id'], 'step' => 'analyzing', 'p' => $jj['p'] ?? null, 'el' => isset($jj['at']) ? time() - (int)$jj['at'] : 0, 'file' => (string)$r['file_name']]); } $sto = json_decode((string)$r['state']) ?: new stdClass(); // كائنات JSON تبقى كائنات ({} لا تتحوّل إلى [])
        preg_match_all('/"tok":"([a-f0-9]{24})","name":"((?:[^"\\\\]|\\\\.)*)"/', (string)$r['state'], $m, PREG_SET_ORDER);
        foreach ($m as $x) if (!vendors_rfq_file($wid, $x[1])) $miss[$x[1]] = json_decode('"' . $x[2] . '"');
        if (!empty($stt['J']['tok']) && !vendors_rfq_file($wid, (string)$stt['J']['tok'])) $miss[(string)$stt['J']['tok']] = (string)($stt['J']['file'] ?? '');
        $J(['ok' => true, 'id' => (int)$r['id'], 'step' => (string)$r['step'], 'state' => $sto, 'rev' => vendors_rfq_rev((string)$r['state']), 'missing' => (object)$miss]);
    }
    if ($a === 'rfq_job') { // نتيجة تحليل يعمل في الخلفية
        $tok = (string)($_POST['job'] ?? ''); if (!preg_match('/^[a-f0-9]{24}$/', $tok)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')]);
        $jf = vendors_rfq_dir() . '/' . $wid . '_' . $tok . '.job'; $j = is_file($jf) ? (json_decode((string)@file_get_contents($jf), true) ?: []) : null;
        if ($j === null) $J(['ok' => false, 'error' => t('انتهت مهلة التحليل. أعد المحاولة.')]);
        if (($j['st'] ?? '') === 'done') { @unlink($jf); $J((array)($j['r'] ?? ['ok' => false])); }
        if (time() - (int)($j['at'] ?? 0) > 330) { @unlink($jf); $J(['ok' => false, 'error' => t('استغرق التحليل وقتًا أطول من المتوقع. جرّب ملفًا أصغر أو أعد المحاولة.')]); }
        $J(['ok' => true, 'wait' => true, 'p' => $j['p'] ?? null, 'el' => time() - (int)($j['at'] ?? time())]);
    }
    if ($a === 'rfq_att') { // مرفق إضافي للطلب (للجميع أو لشركة واحدة)
        $f = $_FILES['file'] ?? null; if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) $J(['ok' => false, 'error' => t('تعذّر رفع الملف.')]);
        if (!vendors_rfq_ext_ok((string)$f['name'], true)) $J(['ok' => false, 'error' => t('لا يمكن إرفاق هذا النوع من الملفات.')]);
        if ((int)$f['size'] > 15 * 1024 * 1024) $J(['ok' => false, 'error' => t('حجم الملف أكبر من 15 ميجابايت.')]);
        $tok = vendors_rfq_store($wid, $f['tmp_name'], (string)$f['name'], (string)($f['type'] ?? '')); if ($tok === '') $J(['ok' => false, 'error' => t('تعذّر رفع الملف.')]);
        $J(['ok' => true, 'tok' => $tok, 'name' => (string)$f['name'], 'size' => (int)$f['size']]);
    }
    if ($a === 'rfq_logo_up') { // المتصفح يجهّز الشعار PNG (رفع أو تأثير) ونحفظه كما ظهر في المعاينة
        $f = $_FILES['file'] ?? null; $h = $f && ($f['error'] ?? 1) === UPLOAD_ERR_OK ? vendors_rfq_lg_put($wid, $f['tmp_name']) : '';
        $J($h !== '' ? ['ok' => true, 'h' => $h] : ['ok' => false, 'error' => t('تعذّر حفظ الشعار. جرّب صورة أخرى.')]);
    }
    if ($a === 'rfq_logo_def') { // اعتماد الشعار الحالي لكل الطلبات القادمة (أو الرجوع لشعار ملف الشركة)
        if (!$canManage) $J(['ok' => false, 'error' => t('الشعار الافتراضي لكل الطلبات يغيّره من يدير الموردين فقط.')], 403);
        $c = vendors_rfq_lg_clean($wid, json_decode((string)($_POST['cfg'] ?? ''), true)); save_setting('rfq_logo_' . $wid, $c ? json_encode($c) : ''); $J(['ok' => true, 'def' => $c]);
    }
    if ($a === 'rfq_prep') { // إيميلات كل شركة مختارة + المرسِل المتاح
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? []))))); $out = [];
        if ($ids) { $in = implode(',', array_fill(0, count($ids), '?')); $st = db()->prepare("SELECT id, name, email FROM vendors WHERE workspace_id = ? AND id IN ($in)"); $st->execute(array_merge([$wid], $ids));
            $vs = $st->fetchAll(); $em = vendors_emails_of($vs); foreach ($vs as $v) $out[] = ['id' => (int)$v['id'], 'name' => $v['name'], 'emails' => $em[(int)$v['id']]]; }
        $lg = function_exists('kb_logo') ? kb_logo($wid) : null; $J(['logo_id' => $lg ? (int)$lg['id'] : 0, 'logo_def' => vendors_rfq_lg_clean($wid, json_decode((string)setting('rfq_logo_' . $wid, ''), true)), 'ok' => true, 'companies' => $out, 'senders' => vendors_rfq_senders($wid, (int)(current_user()['id'] ?? 0)), 'connect' => url('connectors'), 'account' => url('account'), 'logo' => $lg ? url('media', ['file' => $lg['id']]) : '', 'kb' => url('knowledge')]);
    }
    if ($a === 'rfq_upd') { $st = in_array($_POST['status'] ?? '', ['waiting', 'quoted', 'won', 'lost', 'closed'], true) ? $_POST['status'] : null;
        $id = (int)($_POST['id'] ?? 0); $ed = null; $need = false;
        if (isset($_POST['status']) && $st === null) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 422);
        $q = db()->prepare('SELECT 1 FROM vendor_rfqs WHERE id = ? AND workspace_id = ?'); $q->execute([$id, $wid]); if (!$q->fetchColumn()) $J(['ok' => false, 'error' => t('الطلب غير موجود.')], 404);
        if ($st !== null) { $was = ''; $lk = !$canManage && vrq_set($wid)['appr']; $no = false; $ed = vendors_rfq_edit($wid, $id, function (array &$rs, string &$cs) use ($st, &$need, &$was, $lk, &$no) { $was = $cs;
                if ($lk && !in_array($st, ['won', 'closed'], true) && array_filter($rs, function ($x) { return !empty($x['award']); })) { $no = true; return false; }
                if ($st === 'won' && !array_filter($rs, function ($x) { return !empty($x['award']); })) { $need = true; return false; } // لا ترسية بلا شركة فائزة
                if (!in_array($st, ['won', 'closed'], true)) foreach ($rs as $k => $x) if (!empty($x['award'])) $rs[$k]['award'] = false;
                $cs = $st; return true; });
            if ($no) $J(['ok' => false, 'error' => t('اعتمد المدير هذه الترسية، فلا يغيّرها إلا هو.')], 403);
            if ($need) $J(['ok' => false, 'need' => 'winner', 'error' => t('اختر الشركة الفائزة أولًا بزر «ترسية» في بطاقتها، فتتغيّر الحالة تلقائيًّا.')], 422);
            if (!$ed) $J(['ok' => false, 'error' => t('الطلب غير موجود.')], 404); if ($was !== $st) log_activity('vendors.rfq_status', '#' . $id . ' · ' . $was . '>' . $st); }
        if (isset($_POST['note'])) db()->prepare('UPDATE vendor_rfqs SET note = ? WHERE id = ? AND workspace_id = ?')->execute([$clean($_POST['note'], 2000) ?: null, $id, $wid]);
        $J(['ok' => true] + ($ed ? ['results' => $ed[0], 'status' => $ed[1]] : [])); }
    if ($a === 'rfq_prev') { $n = json_decode((string)($_POST['names'] ?? ''), true); session_write_close(); $J(['ok' => true, 'p' => (object)vendors_prev_prices($wid, array_slice(is_array($n) ? $n : [], 0, 300), (int)($_POST['rid'] ?? 0))]); }
    if ($a === 'rfq_find') { // تسعير RFQ: اختيار أي شركة لبند، من تخصصه أو من خارجه (بالاسم أو الدومين أو التخصص)
        $q0 = mb_substr(trim((string)($_POST['q'] ?? '')), 0, 80); $qq = vendors_like($q0); // أو شركات بأرقامها، من المحدد في القائمة
        $ids = array_slice(array_values(array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? ''))))), 0, 100); $pick = $ids ? 'v.id IN (' . implode(',', $ids) . ')' : '(v.name LIKE ? OR v.domain LIKE ? OR v.services LIKE ?)';
        $st = db()->prepare("SELECT v.id, v.name, v.domain, v.status, v.services, (v.email IS NOT NULL AND v.email <> '') OR EXISTS (SELECT 1 FROM vendor_contacts c WHERE c.vendor_id = v.id AND c.email <> '') reach FROM vendors v WHERE v.workspace_id = ? AND $pick ORDER BY (v.name LIKE ? OR v.domain LIKE ?) DESC, reach DESC, FIELD(v.status, 'paused'), FIELD(v.status, 'active') DESC, v.name LIMIT " . ($ids ? 100 : 30));
        $st->execute($ids ? [$wid, $qq, $qq] : [$wid, $qq, $qq, $qq, $qq, $qq]); $out = [];
        foreach ($st->fetchAll() as $v) $out[(int)$v['id']] = ['id' => (int)$v['id'], 'name' => $v['name'], 'domain' => (string)$v['domain'], 'status' => (string)$v['status'], 'reach' => (int)$v['reach'], 'brand' => false, 'dists' => [], 'svc' => vendors_svc_names($v['services'])];
        if ($out) { $in = implode(',', array_fill(0, count($out), '?'));
            $dq = db()->prepare("SELECT l.vendor_id, d.id, d.name, d.status, (d.email IS NOT NULL AND d.email <> '') OR EXISTS (SELECT 1 FROM vendor_contacts c WHERE c.vendor_id = d.id AND c.email <> '') reach FROM vendor_links l JOIN vendors d ON d.id = l.dist_id WHERE d.workspace_id = ? AND l.vendor_id IN ($in) ORDER BY d.name");
            $dq->execute(array_merge([$wid], array_keys($out))); foreach ($dq->fetchAll() as $r) $out[(int)$r['vendor_id']]['dists'][] = ['id' => (int)$r['id'], 'name' => $r['name'], 'status' => (string)$r['status'], 'reach' => (int)$r['reach']]; }
        $J(['ok' => true, 'items' => array_values($out)]);
    }
    if ($a === 'rfq_svcs') { // كل التخصصات المتاحة لبند، مع عدد الشركات التي تقدّم كلًّا منها
        $q = db()->prepare('SELECT services FROM vendors WHERE workspace_id = ?'); $q->execute([$wid]); $n = []; $lk = []; foreach ($kbSvc as $x) { $lk[mb_strtolower((string)$x)] = (string)$x; $n[(string)$x] = 0; }
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $x) foreach (array_unique(array_map('mb_strtolower', $sn = vendors_svc_names($x))) as $i => $z) { $nm = $lk[$z] ?? ($lk[$z] = $sn[$i]); $n[$nm] = ($n[$nm] ?? 0) + 1; }
        uksort($n, 'strnatcasecmp'); $o = []; foreach ($n as $k => $v) $o[] = [(string)$k, $v]; $J(['ok' => true, 'items' => $o]);
    }
    if ($a === 'rfq_bysvc') $J(['ok' => true, 'items' => vendors_rfq_by_svc($wid, (array)($_POST['services'] ?? []))]); // الشركات التي تقدّم تخصص البند
    if ($a === 'rfq_addsvc') { // إضافة تخصص (خدمة) إلى شركة اختيرت من خارج تخصص البند، دون المساس ببقية بياناتها
        $id = (int)($_POST['id'] ?? 0); db()->beginTransaction(); $vq = db()->prepare('SELECT * FROM vendors WHERE id = ? AND workspace_id = ? FOR UPDATE'); $vq->execute([$id, $wid]); $v = $vq->fetch(); if (!$v) { db()->rollBack(); $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); }
        $cur = json_decode((string)$v['services'], true) ?: []; $have = array_map('mb_strtolower', vendors_svc_names($v['services'])); $add = [];
        foreach (array_slice((array)($_POST['services'] ?? []), 0, 10) as $x) { $x = is_scalar($x) ? mb_substr(trim((string)$x), 0, 80) : ''; if ($x === '' || in_array(mb_strtolower($x), $have, true)) continue; $have[] = mb_strtolower($x); $cur[] = $x; $add[] = $x; }
        if ($add) { db()->prepare('UPDATE vendors SET services = ? WHERE id = ? AND workspace_id = ?')->execute([json_encode(array_values($cur), JSON_UNESCAPED_UNICODE), $id, $wid]); vendors_roles_sync($id); log_activity('vendors.save', '#' . $id); }
        db()->commit();
        $vq = db()->prepare('SELECT * FROM vendors WHERE id = ? AND workspace_id = ?'); $vq->execute([$id, $wid]); $v = $vq->fetch() ?: $v; $J(['ok' => true, 'added' => $add, 'svc' => vendors_svc_names(json_encode($cur)), 'rev' => vendors_rev($v)]);
    }
    // ===== استقبال عروض الأسعار =====
    if ($a === 'rfq_q_up') { // ملف عرض سعر وصل من شركة: يُحفظ، ويُقرأ نصه دون ذكاء اصطناعي، وتُعلَّم الشركة «ردّت بعرض»
        @set_time_limit(120); $id = (int)($_POST['id'] ?? 0); $cid = (int)($_POST['cid'] ?? 0); $f = $_FILES['f'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) $J(['ok' => false, 'error' => t('تعذّر رفع الملف. الحد الأقصى لحجمه %s ميجابايت.', vendors_q_max_mb())]);
        if ($f['size'] > vendors_q_max_mb() * 1048576) $J(['ok' => false, 'error' => t('تعذّر رفع الملف. الحد الأقصى لحجمه %s ميجابايت.', vendors_q_max_mb())]);
        $name = mb_substr(basename((string)$f['name']), 0, 200); $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'xlsx', 'xls', 'csv', 'docx', 'doc', 'txt', 'png', 'jpg', 'jpeg', 'webp', 'eml', 'msg'], true)) $J(['ok' => false, 'error' => t('نوع الملف غير مدعوم. ارفع PDF أو Excel أو Word أو صورة.')]);
        $q = db()->prepare("SELECT results FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND status <> 'draft'"); $q->execute([$id, $wid]); $row = $q->fetch(); if (!$row) $J(['ok' => false, 'error' => t('الطلب غير موجود.')], 404);
        if (!array_filter(json_decode((string)$row['results'], true) ?: [], function ($x) use ($cid) { return (int)($x['id'] ?? 0) === $cid; })) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404);
        $n = db()->prepare('SELECT COUNT(*) FROM vendor_rfq_quotes WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ?'); $n->execute([$wid, $id, $cid]); if ((int)$n->fetchColumn() >= 10) $J(['ok' => false, 'error' => t('الحد الأقصى 10 ملفات لكل شركة في الطلب الواحد.')]);
        $dir = UPLOADS_DIR . '/rfq/' . $wid; if (!is_dir($dir)) @mkdir($dir, 0775, true); $rel = $wid . '/q_' . bin2hex(random_bytes(16)) . '.' . $ext;
        if (!@move_uploaded_file($f['tmp_name'], UPLOADS_DIR . '/rfq/' . $rel)) $J(['ok' => false, 'error' => t('تعذّر حفظ الملف.')]);
        $txt = vendors_q_text(UPLOADS_DIR . '/rfq/' . $rel, $name);
        $pv = db()->prepare('SELECT total, cur, valid, `lead`, items FROM vendor_rfq_quotes WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ? ORDER BY id DESC LIMIT 1'); $pv->execute([$wid, $id, $cid]); $pv = $pv->fetch() ?: ['total' => null, 'cur' => null, 'valid' => null, 'lead' => null, 'items' => null]; // الأسعار المسجَّلة تنتقل إلى أحدث ملف
        db()->prepare("INSERT INTO vendor_rfq_quotes (workspace_id, rfq_id, vendor_id, file_name, file_path, txt, src, created_by, total, cur, valid, `lead`, items) VALUES (?, ?, ?, ?, ?, ?, 'upload', ?, ?, ?, ?, ?, ?)")->execute([$wid, $id, $cid, $name, $rel, $txt !== '' ? $txt : null, (int)(current_user()['id'] ?? 0) ?: null, $pv['total'], $pv['cur'], $pv['valid'], $pv['lead'], $pv['items']]);
        $qid = (int)db()->lastInsertId(); $sy = vendors_q_sync($wid, $id, $cid); log_activity('vendors.rfq_quote', '#' . $id . ' · ' . $cid);
        $J(['ok' => true, 'qid' => $qid, 'quotes' => vendors_q_list($wid, $id), 'results' => $sy ? $sy[0] : [], 'status' => $sy ? $sy[1] : '', 'guess' => vendors_q_guess($txt), 'read' => $txt !== '']);
    }
    if ($a === 'rfq_q_save') { // أسعار البنود وصلاحية العرض لشركة (على آخر عرض مستلم منها، أو عرض يدوي جديد)
        $id = (int)($_POST['id'] ?? 0); $cid = (int)($_POST['cid'] ?? 0);
        $cu = $curOf($id, $cid); $li = json_decode((string)($_POST['items'] ?? '[]'), true) ?: []; $bp = vendors_price($_POST['total'] ?? '', $cu) === null ? [($_POST['total'] ?? '')] : []; foreach ($li as $x) if (is_array($x) && vendors_price($x['p'] ?? '', $cu) === null) $bp[] = $x['p'];
        if ($bp) $J(['ok' => false, 'error' => t('السعر «%s» غير واضح. اكتبه مثل 1234.50', mb_substr((string)$bp[0], 0, 30))], 422);
        $sy = vendors_q_save($wid, $id, $cid, ['total' => $_POST['total'] ?? '', 'cur' => $cu, 'valid' => $_POST['valid'] ?? '', 'lead' => $_POST['lead'] ?? '', 'items' => $li], (int)(current_user()['id'] ?? 0));
        if (!$sy) $J(['ok' => false, 'error' => t('الطلب غير موجود.')], 404);
        $J(['ok' => true, 'quotes' => vendors_q_list($wid, $id), 'results' => $sy[0], 'status' => $sy[1]]);
    }
    if ($a === 'rfq_inbox') { // «افحص البريد الآن»: يسحب ردود الموردين على طلبات هذه الشركة المفتوحة
        $id = (int)($_POST['id'] ?? 0); session_write_close(); @set_time_limit(120);
        $q = db()->prepare('SELECT user_id, sender, results FROM vendor_rfqs WHERE id = ? AND workspace_id = ?'); $q->execute([$id, $wid]); $r = $q->fetch(); if (!$r) $J(['ok' => false, 'error' => t('الطلب غير موجود.')], 404);
        $sum = vi_tick($wid, true, $r['sender'] === 'personal' ? (int)$r['user_id'] : ($rfqBox($r['results']) !== '' ? uc_shared_id($wid) : 0)); $q = db()->prepare('SELECT results, status FROM vendor_rfqs WHERE id = ? AND workspace_id = ?'); $q->execute([$id, $wid]); $n = $q->fetch();
        $J(['ok' => true, 'added' => $sum['added'], 'quotes' => vendors_q_list($wid, $id), 'results' => json_decode((string)$n['results'], true) ?: [], 'status' => (string)$n['status'], 'inbox' => ($r['sender'] === 'personal' && (int)$r['user_id'] !== $me ? ['box' => ''] : []) + vi_status($wid, (int)$r['user_id'], (string)$r['sender'], $rfqBox($r['results'] ?? ($n['results'] ?? '')))]);
    }
    if ($a === 'rfq_q_gclr') { // اعتماد القراءة المعلّقة أو تجاهلها يزيلها
        db()->prepare('UPDATE vendor_rfq_quotes SET guess = NULL WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ?')->execute([$wid, (int)($_POST['id'] ?? 0), (int)($_POST['cid'] ?? 0)]);
        $J(['ok' => true, 'quotes' => vendors_q_list($wid, (int)($_POST['id'] ?? 0))]);
    }
    if ($a === 'rfq_q_del') { // حذف ملف عرض مستلم (لا يغيّر ردّ الشركة ولا سعرها المسجّل)
        $q = db()->prepare('SELECT id, rfq_id, vendor_id, created_by, (SELECT user_id FROM vendor_rfqs WHERE id = rfq_id) sender, file_path, total, cur, valid, `lead`, items, msg_id, part FROM vendor_rfq_quotes WHERE id = ? AND workspace_id = ?'); $q->execute([(int)($_POST['qid'] ?? 0), $wid]); $r = $q->fetch(); if (!$r) $J(['ok' => false, 'error' => t('الملف غير موجود.')], 404);
        if (!$mine($r['sender']) && !$mine($r['created_by'])) $J(['ok' => false, 'error' => t('يحذف ملف العرض من رفعه أو من أرسل الطلب أو من يدير الموردين فقط.')], 403);
        if ($r['msg_id'] && $r['part']) db()->prepare('INSERT IGNORE INTO vendor_rfq_mail_skip (workspace_id, rfq_id, msg_id, part) VALUES (?, ?, ?, ?)')->execute([$wid, (int)$r['rfq_id'], $r['msg_id'], $r['part']]); // لا يعيده السحب التالي
        if ($r['file_path'] && preg_match('#^\d+/q_[a-f0-9]{32}\.[a-z0-9]{1,5}$#', (string)$r['file_path'])) @unlink(UPLOADS_DIR . '/rfq/' . $r['file_path']);
        // الأسعار المسجَّلة لا تُحذف مع الملف: إن كان هذا أحدث عرض للشركة تنتقل أسعاره إلى العرض الباقي، وإن لم يبقَ غيره يبقى سجلًّا يدويًّا بلا ملف
        $nx = db()->prepare('SELECT MAX(id) mx, (SELECT id FROM vendor_rfq_quotes WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ? AND id <> ? ORDER BY id DESC LIMIT 1) other FROM vendor_rfq_quotes WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ?');
        $nx->execute([$wid, (int)$r['rfq_id'], (int)$r['vendor_id'], (int)$r['id'], $wid, (int)$r['rfq_id'], (int)$r['vendor_id']]); $nx = $nx->fetch(); $has = $r['total'] !== null || !in_array((string)$r['items'], ['', '[]'], true) || $r['valid'];
        if ((int)$nx['mx'] === (int)$r['id'] && $has && !$nx['other']) db()->prepare("UPDATE vendor_rfq_quotes SET file_name = NULL, file_path = NULL, txt = NULL, src = 'manual', msg_id = NULL, part = NULL, guess = NULL WHERE id = ? AND workspace_id = ?")->execute([(int)$r['id'], $wid]);
        else { if ((int)$nx['mx'] === (int)$r['id'] && $nx['other']) db()->prepare('UPDATE vendor_rfq_quotes SET total = ?, cur = ?, valid = ?, `lead` = ?, items = ? WHERE id = ? AND workspace_id = ?')->execute([$r['total'], $r['cur'], $r['valid'], $r['lead'], $r['items'], (int)$nx['other'], $wid]);
            db()->prepare('DELETE FROM vendor_rfq_quotes WHERE id = ? AND workspace_id = ?')->execute([(int)$r['id'], $wid]); }
        $J(['ok' => true, 'quotes' => vendors_q_list($wid, (int)$r['rfq_id'])]);
    }
    if ($a === 'rfq_co') { // ردّ شركة على الطلب: هل ردّت، وبكم، وهل رسا عليها
        $id = (int)($_POST['id'] ?? 0); $cid = (int)($_POST['cid'] ?? 0); $pr = vendors_price($_POST['price'] ?? '', isset($_POST['price']) ? $curOf($id, $cid) : '');
        if ($pr === null || ($pr !== '' && (float)$pr <= 0)) $J(['ok' => false, 'field' => 'price', 'error' => preg_match('/^\D*[1-9]\d{0,2}[.]\d{3}\D*$/', (string)$_POST['price']) ? t('السعر «%s» غير واضح. اكتبه مثل 1234.50', mb_substr((string)$_POST['price'], 0, 30)) : t('اكتب سعرًا أكبر من صفر، مثل 1234.50')], 422);
        $lock = !$canManage && vrq_set($wid)['appr']; // الترسية باعتماد المدير
        if ($lock && ($_POST['award'] ?? '') === '1') $J(['ok' => false, 'appr' => true, 'error' => t('الترسية تحتاج اعتماد المدير. اطلبها من زر «طلب اعتماد الترسية».')], 403);
        $no = false; $chg = []; $ed = vendors_rfq_edit($wid, $id, function (array &$rs, string &$st) use ($cid, $pr, &$chg, $lock, &$no) { $hit = false;
        if ($lock) foreach ($rs as $x) if ((int)($x['id'] ?? 0) === $cid && !empty($x['award']) && (isset($_POST['award']) || (isset($_POST['reply']) && $_POST['reply'] !== 'replied'))) { $no = true; return false; }
        foreach ($rs as $k => $x) { if ((int)($x['id'] ?? 0) !== $cid) continue; $hit = true;
            if (isset($_POST['reply'])) $rs[$k]['reply'] = in_array($_POST['reply'], ['replied', 'declined'], true) ? $_POST['reply'] : '';
            if (($rs[$k]['reply'] ?? '') !== 'replied' && !empty($x['award'])) { $rs[$k]['award'] = false; if ($st === 'won') $st = 'waiting'; } // الفائز اعتذر أو أُلغي ردّه: تزول الترسية، والحالة تُحسب أدناه
            if (isset($_POST['price'])) { $rs[$k]['price'] = $pr; if ($pr !== '' && ($rs[$k]['reply'] ?? '') === '') $rs[$k]['reply'] = 'replied'; }
            if (isset($_POST['cur'])) $rs[$k]['cur'] = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', (string)$_POST['cur']), 0, 3));
            if (isset($_POST['lead'])) $rs[$k]['lead'] = mb_substr(trim((string)$_POST['lead']), 0, 40);
            if (isset($_POST['award'])) { $aw = (int)$_POST['award'] === 1; foreach ($rs as $k2 => $x2) { $rs[$k2]['award'] = false; unset($rs[$k2]['awd']); } $rs[$k]['award'] = $aw; if ($aw) { $rs[$k]['reply'] = 'replied'; $st = 'won'; } elseif ($st === 'won') $st = 'quoted'; }
            foreach (['price', 'lead', 'reply'] as $f) if (isset($_POST[$f]) && (string)($x[$f] ?? '') !== (string)($rs[$k][$f] ?? '')) $chg[] = $f . ':' . str_replace(' · ', ' ', (string)($rs[$k][$f] ?? '')) . ($f === 'price' && $pr !== '' ? ' ' . ((string)($rs[$k]['cur'] ?? '') ?: 'SAR') : '');
        }
        if ($st === 'waiting' && array_filter($rs, function ($x) { return ($x['reply'] ?? '') === 'replied'; })) $st = 'quoted'; // أول عرض يصل: «وصلت عروض»
        return $hit; });
        if ($no) $J(['ok' => false, 'error' => t('اعتمد المدير هذه الترسية، فلا يغيّرها إلا هو.')], 403);
        if (!$ed) $J(['ok' => false, 'error' => t('الطلب غير موجود.')], 404);
        if ($chg) log_activity('vendors.rfq_reply', '#' . $id . ' · ' . $cid . ' · ' . implode(' · ', $chg));
        if (isset($_POST['award'])) log_activity('vendors.rfq_award', '#' . $id . ' · ' . $cid . ' · ' . (int)$_POST['award']);
        $J(['ok' => true, 'results' => $ed[0], 'status' => $ed[1]]);
    }
    if (strncmp($a, 'rfq_', 4) === 0 && ($pr = vrq_act($a, $wid, $me, $canManage)) !== null) $J($pr, $pr['ok'] ? 200 : 422);
    if ($a === 'rfq_del') { $id = (int)($_POST['id'] ?? 0); $q = db()->prepare('SELECT user_id, results FROM vendor_rfqs WHERE id = ? AND workspace_id = ?'); $q->execute([$id, $wid]); $dr = $q->fetch();
        if (!$dr) $J(['ok' => false, 'error' => t('الطلب غير موجود.')], 404);
        if (!$mine($dr['user_id'])) $J(['ok' => false, 'error' => t('يحذف الطلب من أرسله أو من يدير الموردين فقط.')], 403);
        if (array_filter(json_decode((string)$dr['results'], true) ?: [], 'vendors_rfq_sending')) $J(['ok' => false, 'error' => t('رسائل هذا الطلب تُرسل الآن. انتظر انتهاءها ثم احذفه.')], 409);
        db()->beginTransaction(); try { $tid = vendors_trash_put($wid, 'rfq', $id, $me); db()->commit(); } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); error_log('rfq trash: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر الحذف، ولم يتغيّر شيء.')], 500); }
        log_activity('vendors.rfq_del', (string)$id); $J(['ok' => true, 'trash' => [$tid]]); }
    if ($a === 'trash') $J(['ok' => true] + vendors_trash_list($wid, $me, $canManage, (int)($_POST['off'] ?? 0)));
    if ($a === 'restore') { $er = []; $n = 0; foreach (array_slice(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? ''))))), 0, 500) as $i) { $m = vendors_trash_back($wid, $i, $me, $canManage); if ($m === '') $n++; else $er[] = $m; }
        $J($n ? ['ok' => true, 'n' => $n, 'failed' => count($er), 'error' => $er[0] ?? ''] : ['ok' => false, 'error' => $er[0] ?? t('طلب غير صحيح.')], $n ? 200 : 409); }
    if ($a === 'rfq_draft') { // صياغة نص الطلب بالذكاء الاصطناعي
        @set_time_limit(90); $u = current_user(); if (!ai_lock('rfq_draft', $wid)) $J(['ok' => false, 'error' => t('تُصاغ رسالة أخرى الآن. انتظر لحظات ثم أعد المحاولة.')], 429);
        $sys = 'Write a short, professional Request for Quotation email to vendors/distributors on behalf of the sender company. Language: ' . 'English' . '. Do NOT list the items (a table of items is appended automatically). Mention the attached RFQ document, ask for unit prices, availability/lead time, warranty and validity, and give the deadline if known. Sign with the sender name and company. Reply with JSON only: {"subject":"","body":"plain text with line breaks"}';
        $ctx = 'Sender: ' . ($u['name'] ?? '') . ' · ' . ws('name') . "\nRFQ: " . mb_substr((string)($_POST['title'] ?? ''), 0, 200) . "\nClient: " . mb_substr((string)($_POST['client'] ?? ''), 0, 200) . "\nDeadline: " . mb_substr((string)($_POST['deadline'] ?? ''), 0, 100) . "\nItems: " . mb_substr((string)($_POST['items'] ?? ''), 0, 3000);
        $GLOBALS['__kb_skip'] = 1;
        $ms = [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $ctx]];
        try { $r = mc_chat((int)($u['id'] ?? 0), $ms, 'compose', fn() => ai_chat($ms, 900, 'compose')); } catch (Throwable $e) { $J(['ok' => false, 'error' => vendors_err($e, t('تعذّرت الصياغة، حاول مرة أخرى.'))]); }
        $d = agent_json_extract((string)($r['text'] ?? '')); if (!$d || empty($d['body'])) $J(['ok' => false, 'error' => t('تعذّرت الصياغة، حاول مرة أخرى.')]);
        $J(['ok' => true, 'subject' => mb_substr((string)($d['subject'] ?? ''), 0, 200), 'body' => mb_substr((string)$d['body'], 0, 5000), 'note' => !empty($r['cop']) ? t('كتبها Copilot من حسابك في Microsoft، دون استهلاك رصيد المنصة.') : (!empty($r['nolic']) ? t('كُتبت برصيد المنصة، لأن رخصة Microsoft 365 Copilot غير مخصصة لحسابك.') : '')]);
    }
    // تسعير RFQ: يُنشأ سجل الطلب أولًا، ثم تُرسل كل شركة في طلب مستقل (تقدّم ظاهر، وإعادة المحاولة لا تكرّر ما أُرسل)
    $rfqSh = ''; // بصمة البريد المشترك إن اختير للإرسال
    $rfqSender = function () use ($wid, $J, &$rfqSh) { $uid = (int)(current_user()['id'] ?? 0); $sender = ($_POST['sender'] ?? '') === 'personal' ? 'personal' : 'company'; $sk = (string)($_POST['sender'] ?? '');
        $sd = vendors_rfq_senders($wid, $uid); if (strncmp($sk, 'm:', 2) === 0) { if (empty($sd[$sk])) $J(['ok' => false, 'error' => t('لم يعد هذا البريد مشتركًا في شركتك.')]); $rfqSh = substr($sk, 2); return ['company', $uid]; }
        if (empty($sd[$sender])) $J(['ok' => false, 'error' => $sender === 'personal' ? t('اربط إيميلك من «حسابي» أولًا.') : t('اربط إيميل الشركة من التكاملات أولًا.')]);
        return [$sender, $uid]; };
    $rfqOne = function (array $p, string $sender, int $uid) use ($wid, $getV, &$rfqSh) {
            $v = $getV((int)($p['id'] ?? 0)); if (!$v) return ['id' => (int)($p['id'] ?? 0), 'name' => '', 'ok' => false, 'error' => t('الشركة غير موجودة.')];
            $to = []; foreach ((array)($p['to'] ?? []) as $e) { $e = strtolower(trim((string)$e)); if ($e !== '' && !filter_var($e, FILTER_VALIDATE_EMAIL)) return ['id' => (int)$v['id'], 'name' => $v['name'], 'ok' => false, 'error' => t('العنوان «%s» غير صحيح. صحّحه أو احذفه ثم أرسل.', mb_substr($e, 0, 80))]; if (filter_var($e, FILTER_VALIDATE_EMAIL) && !in_array($e, $to, true)) $to[] = $e; } $to = array_slice($to, 0, 5);
            $subject = trim(mb_substr((string)($p['subject'] ?? ''), 0, 200)); $body = trim(mb_substr((string)($p['body'] ?? ''), 0, 8000)); $foot = trim(mb_substr((string)($p['footer'] ?? ''), 0, 4000));
            if (!$to) { return ['id' => (int)$v['id'], 'name' => $v['name'], 'ok' => false, 'error' => t('لا يوجد إيميل لهذه الشركة')]; }
            if ($subject === '' || $body === '') { return ['id' => (int)$v['id'], 'name' => $v['name'], 'ok' => false, 'error' => t('اكتب عنوان الرسالة ونصها.')]; }
            $rtl = 'ltr'; /* رسائل التسعير بالإنجليزية دائمًا */ $rows = ''; $n = 0; $td = 'padding:6px 10px;border:1px solid #e5e7eb';
            foreach (array_slice((array)($p['items'] ?? []), 0, 80) as $it) { $n++; $rows .= '<tr><td style="' . $td . ';text-align:center">' . $n . '</td><td style="' . $td . '">' . e(mb_substr((string)($it['item'] ?? ''), 0, 200)) . (trim((string)($it['spec'] ?? '')) !== '' ? '<div style="color:#6b7280;font-size:12px">' . e(mb_substr((string)$it['spec'], 0, 300)) . '</div>' : '') . '</td><td style="' . $td . ';text-align:center">' . e(mb_substr((string)($it['qty'] ?? ''), 0, 40)) . '</td></tr>'; }
            try { $logo = vendors_rfq_logo($wid, (array)($p['logo'] ?? [])); } catch (Throwable $e) { return ['id' => (int)$v['id'], 'name' => $v['name'], 'ok' => false, 'error' => $e->getMessage()]; }
            $html = '<div dir="' . $rtl . '" style="font-family:Arial,Tahoma,sans-serif;font-size:14px;line-height:1.7;color:#111">' . ($logo ? '<div style="margin:0 0 18px"><img src="cid:' . $logo['cid'] . '" alt="' . e((string)ws('name')) . '"' . ($logo['w'] ? ' width="' . $logo['w'] . '" height="' . $logo['h'] . '"' : '') . ' style="' . ($logo['w'] ? 'width:' . $logo['w'] . 'px;height:' . $logo['h'] . 'px;' : 'max-height:56px;max-width:200px;') . 'display:block;border:0"></div>' : '') . nl2br(e($body))
                . ($rows ? '<table style="border-collapse:collapse;margin:16px 0;font-size:13px;min-width:60%"><tr style="background:#f3f4f6"><th style="' . $td . '">#</th><th style="' . $td . '">' . 'Item</th><th style="' . $td . '">Qty</th></tr>' . $rows . '</table>' : '')
                . ($foot !== '' ? '<div style="margin-top:12px">' . nl2br(e($foot)) . '</div>' : '') . '</div>';
            $atts = []; foreach (array_slice((array)($p['atts'] ?? []), 0, 10) as $tk) if ($fa = vendors_rfq_file($wid, (string)$tk)) $atts[] = $fa;
            $its = array_values(array_map(function ($x) { return mb_substr((string)($x['item'] ?? ''), 0, 200); }, array_slice((array)($p['items'] ?? []), 0, 80)));
            $an = array_map(function ($x) { return $x['name']; }, $atts);
            $ref = vi_code(); // رمز مرجعي في العنوان يعود مع ردّ المورد فنعرف طلبه وشركته
            $GLOBALS['rfq_mail_bad'] = []; try { $mid = vendors_rfq_mail($sender, $uid, $wid, $to, [], $subject . ' [' . $ref . ']', $html, $atts, $logo, $rfqSh); $to = array_values(array_diff($to, $GLOBALS['rfq_mail_bad'])); return ['bad' => $GLOBALS['rfq_mail_bad'], 'id' => (int)$v['id'], 'name' => $v['name'], 'ok' => true, 'to' => $to, 'atts' => count($atts), 'att_names' => $an, 'subject' => $subject, 'items' => $its, 'ref' => $ref, 'mid' => $mid] + ($rfqSh !== '' ? ['box' => $rfqSh] : []) + ($sender === 'personal' && ($bm = uc_mail_get($uid)) ? ['box' => uc_mail_key((string)$bm['email'])] : []); }
            catch (Throwable $e) { return ['id' => (int)$v['id'], 'name' => $v['name'], 'ok' => false, 'error' => mb_substr($e->getMessage(), 0, 200), 'to' => $to, 'subject' => $subject, 'items' => $its]; }
    };
    if ($a === 'rfq_send') $J(['ok' => false, 'error' => t('تحدّثت الصفحة. أعد تحميلها ثم أرسل مجددًا.')]); // تبويب مفتوح على النسخة القديمة
    if ($a === 'rfq_begin') {
        [$sender, $uid] = $rfqSender();
        [$fp, $fnm] = vendors_rfq_keep($wid, (string)($_POST['file_tok'] ?? ''));
        $items = []; foreach (array_slice((array)(json_decode((string)($_POST['items'] ?? '[]'), true) ?: []), 0, 200) as $it) $items[] = ['item' => mb_substr((string)($it['item'] ?? ''), 0, 300), 'qty' => mb_substr((string)($it['qty'] ?? ''), 0, 60), 'spec' => mb_substr((string)($it['spec'] ?? ''), 0, 600)];
        $did = (int)($_POST['draft_id'] ?? 0);
        if ($did) { $q = db()->prepare("UPDATE vendor_rfqs SET user_id = ?, title = ?, client = ?, deadline = ?, file_name = ?, file_path = COALESCE(file_path, ?), sender = ?, items = ?, results = '[]', sent_n = 0, total_n = ?, status = 'waiting', step = NULL, created_at = NOW() WHERE id = ? AND workspace_id = ? AND status = 'draft'");
            $q->execute([$uid ?: null, $clean($_POST['title'] ?? '', 255) ?: null, $clean($_POST['client'] ?? '', 190) ?: null, $clean($_POST['deadline'] ?? '', 60) ?: null, $fnm ?: null, $fp ?: null, $sender, json_encode($items, JSON_UNESCAPED_UNICODE), max(0, min(100, (int)($_POST['total'] ?? 0))), $did, $wid]);
            if ($q->rowCount()) { vendors_rfq_dirty($did); $J(['ok' => true, 'id' => $did]); }
            if ($fp) @unlink(UPLOADS_DIR . '/rfq/' . $fp); $J(['ok' => false, 'error' => t('أُرسل هذا الطلب أو حُذف من نافذة أخرى. راجعه في «التسعيرات السابقة».')], 409); }
        db()->prepare('INSERT INTO vendor_rfqs (workspace_id, user_id, title, client, deadline, file_name, file_path, sender, items, results, sent_n, total_n) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)')
            ->execute([$wid, $uid ?: null, $clean($_POST['title'] ?? '', 255) ?: null, $clean($_POST['client'] ?? '', 190) ?: null, $clean($_POST['deadline'] ?? '', 60) ?: null, $fnm ?: null, $fp ?: null, $sender, json_encode($items, JSON_UNESCAPED_UNICODE), '[]', max(0, min(100, (int)($_POST['total'] ?? 0)))]);
        $J(['ok' => true, 'id' => (int)db()->lastInsertId()]);
    }
    if ($a === 'rfq_send_one') {
        @set_time_limit(120); [$sender, $uid] = $rfqSender();
        $rid = (int)($_POST['rfq_id'] ?? 0);
        $p = json_decode((string)($_POST['p'] ?? ''), true); if (!is_array($p)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 422);
        $cid = (int)($p['id'] ?? 0); $cv = $getV($cid); if (!$cv) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404);
        // نحجز الشركة في سجل الطلب قبل الإرسال: نافذتان أو ضغطتان لا ترسلان الرسالة مرتين
        $claim = ['id' => $cid, 'name' => (string)$cv['name'], 'ok' => false, 'sending' => time(), 'error' => t('لم تكتمل محاولة الإرسال. تأكد من صندوق المرسل قبل إعادتها.')]; $why = ''; $dup = null; $seen = false;
        $ed = vendors_rfq_edit($wid, $rid, function (array &$rs) use ($cid, $claim, &$why, &$dup, &$seen) { $seen = true;
            foreach ($rs as $k => $x) { if ((int)($x['id'] ?? 0) !== $cid) continue; if (!empty($x['ok'])) { $dup = $x; return false; } if (vendors_rfq_sending($x)) { $why = t('تُرسل رسالة هذه الشركة الآن من نافذة أخرى.'); return false; } $rs[$k] = $claim; return true; }
            if (count($rs) >= 100) { $why = t('الحد الأقصى 100 شركة في الطلب الواحد.'); return false; }
            $rs[] = $claim; return true; });
        if ($dup) $J(['ok' => true, 'r' => $dup, 'dup' => true]); // أُرسلت من قبل: لا نكرّر
        if (!$ed) $J(['ok' => false, 'error' => $why ?: t('الطلب غير موجود.')], $seen ? 409 : 404);
        ignore_user_abort(true); // أُغلقت الصفحة أثناء الإرسال: نكمل ونسجّل النتيجة
        try { $r = $rfqOne($p, $sender, $uid); } catch (Throwable $e) { error_log('rfq_send_one: ' . $e->getMessage()); $r = ['id' => $cid, 'name' => (string)$cv['name'], 'ok' => false, 'error' => t('تعذّر الإرسال')]; }
        vendors_rfq_edit($wid, $rid, function (array &$rs) use ($cid, $r) { foreach ($rs as $k => $x) if ((int)($x['id'] ?? 0) === $cid) { $rs[$k] = $r + array_intersect_key($x, ['reply' => 1, 'price' => 1, 'cur' => 1, 'lead' => 1, 'award' => 1]); return true; } $rs[] = $r; return true; });
        $J(['ok' => true, 'r' => $r]);
    }
    if ($a === 'rfq_finish') { // لم تُرسل أي رسالة: لا نُبقي الطلب في السجل
        $rid = (int)($_POST['rfq_id'] ?? 0); $q = db()->prepare("SELECT sent_n, total_n, file_path, state, results FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND status <> 'draft'"); $q->execute([$rid, $wid]); $row = $q->fetch();
        if ($row && array_filter(json_decode((string)$row['results'], true) ?: [], 'vendors_rfq_sending')) $J(['ok' => true, 'kept' => true]); // نافذة أخرى ما زالت ترسل: لا نعيده مسودة ولا نحذفه
        // طلب بدأ من مسودة ولم تُرسل منه أي رسالة: يعود مسودة كما كان، ولا يضيع شيء مما أعدّه المستخدم
        if ($row && (int)$row['sent_n'] === 0 && !empty($row['state'])) { db()->prepare("UPDATE vendor_rfqs SET status = 'draft', step = 'prep', results = '[]', sent_n = 0, total_n = 0 WHERE id = ? AND workspace_id = ? AND sent_n = 0 AND results = ?")->execute([$rid, $wid, (string)$row['results']]); vendors_rfq_dirty($rid); $J(['ok' => true, 'kept' => false, 'draft' => true]); }
        if ($row && (int)$row['sent_n'] > 0 && (int)$row['sent_n'] >= (int)$row['total_n'] && !empty($row['state'])) { /* أُرسل الكل: لا حاجة للملفات المثبّتة؛ عند إرسال جزئي تبقى لإعادة المحاولة */ vendors_rfq_unpin($wid, (string)$row['state']); db()->prepare('UPDATE vendor_rfqs SET state = NULL WHERE id = ? AND workspace_id = ?')->execute([$rid, $wid]); }
        if ($row && (int)$row['sent_n'] === 0) { $dq = db()->prepare('DELETE FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND sent_n = 0 AND results = ?'); $dq->execute([$rid, $wid, (string)$row['results']]); if ($dq->rowCount() && $row['file_path'] && preg_match('#^\\d+/[a-f0-9]{32}\\.[a-z0-9]{1,5}$#', (string)$row['file_path'])) @unlink(UPLOADS_DIR . '/rfq/' . $row['file_path']); $J(['ok' => true, 'kept' => false]); }
        if ($row) log_activity('vendors.rfq_send', $row['sent_n'] . ' · #' . $rid);
        $J(['ok' => true, 'kept' => (bool)$row]);
    }
    if ($a === 'tabs_set') { $o = array_values(array_unique(array_intersect(explode(',', (string)($_POST['o'] ?? '')), ['info', 'ppl', 'dist', 'of', 'rfq']))); save_setting('vd_tabs_' . $me, implode(',', $o)); $J(['ok' => true]); } // ترتيب العضو وحده
    if ($a === 'get') { $v = $getV((int)($_POST['id'] ?? 0)); if (!$v) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); $v['rev'] = vendors_rev($v); $v['brief'] = vb_own($v['brief'] ?? ''); $v['can_del'] = $mine($v['created_by']); $v['wa'] = vendors_wa($v['phone'], $v['country']); $v['made'] = fmt_date((string)$v['created_at'], 'Y-m-d'); $v['services'] = json_decode((string)$v['services'], true) ?: []; $dq0 = db()->prepare('SELECT dist_id FROM vendor_links WHERE vendor_id = ?'); $dq0->execute([(int)$v['id']]); vendors_phones_fill($wid, array_merge([(int)$v['id']], $dq0->fetchAll(PDO::FETCH_COLUMN)));
        $ds = db()->prepare('SELECT d.id, d.name, d.domain, d.email, d.phone, d.country, d.city, d.status, d.rating, d.notes, d.services, d.created_by, (SELECT COUNT(*) FROM vendor_links x WHERE x.dist_id = d.id) nv FROM vendor_links l JOIN vendors d ON d.id = l.dist_id WHERE l.vendor_id = ? AND d.workspace_id = ? ORDER BY d.name'); $ds->execute([(int)$v['id'], $wid]); $dist = $ds->fetchAll(); $pp = vendors_people_of($wid, array_column($dist, 'country', 'id') + [(int)$v['id'] => (string)$v['country']]); foreach ($dist as &$d) { $d['rev'] = vendors_rev($d); $d['contacts'] = $pp[(int)$d['id']]; $d['cn'] = vendors_country_name($d['country']); $d['wa'] = vendors_wa($d['phone'], $d['country']); $d['can_del'] = $mine($d['created_by']); unset($d['created_by'], $d['services']); } unset($d);
        $of = db()->prepare('SELECT v.id, v.name, v.domain, v.country, v.city, v.status, v.rating, v.services, v.email, v.phone, (SELECT COUNT(*) FROM vendor_contacts c WHERE c.vendor_id = v.id) ppl FROM vendor_links l JOIN vendors v ON v.id = l.vendor_id WHERE l.dist_id = ? AND v.workspace_id = ? ORDER BY v.name'); $of->execute([(int)$v['id'], $wid]); $of = $of->fetchAll(); foreach ($of as &$d) { $d['wa'] = vendors_wa($d['phone'], $d['country']); $d['cn'] = vendors_country_name($d['country']); } unset($d); $v['cn'] = vendors_country_name($v['country']);
        // طلبات التسعير التي وصلت هذه الشركة، ورّدها وسعرها
        $rfq = []; try { $rq = db()->prepare('SELECT r.id, r.title, r.client, r.deadline, r.status, r.created_at, r.results FROM vendor_rfq_co c JOIN vendor_rfqs r ON r.id = c.rfq_id WHERE c.workspace_id = ? AND c.vendor_id = ? ORDER BY r.created_at DESC LIMIT 200'); vendors_rfq_sync($wid); $rq->execute([$wid, (int)$v['id']]); // طلبات هذه الشركة فقط، لا آخر 200 طلب لكل الشركات
            foreach ($rq->fetchAll() as $x) foreach ((array)json_decode((string)$x['results'], true) as $c) { if ((int)($c['id'] ?? 0) !== (int)$v['id']) continue;
                $rfq[] = ['id' => (int)$x['id'], 'title' => (string)$x['title'], 'client' => (string)$x['client'], 'deadline' => (string)$x['deadline'], 'status' => (string)$x['status'], 'at' => (string)$x['created_at'], 'day' => fmt_date((string)$x['created_at'], 'Y-m-d'),
                    'ok' => !empty($c['ok']), 'err' => (string)($c['error'] ?? ''), 'n' => count((array)($c['items'] ?? [])), 'items' => array_slice(array_map('strval', (array)($c['items'] ?? [])), 0, 6), 'reply' => (string)($c['reply'] ?? ''), 'price' => (string)($c['price'] ?? ''), 'cur' => (string)($c['cur'] ?? ''), 'lead' => (string)($c['lead'] ?? ''), 'award' => !empty($c['award'])]; break; } } catch (Throwable $e) {}
        $J(['ok' => true, 'v' => $v, 'contacts' => $pp[(int)$v['id']], 'dist' => $dist, 'of' => $of, 'rfq' => $rfq]); }
    if ($a === 'dsearch') { // بحث عن موزّع موجود (أو مورد، من جهة الموزّع) لربطه
        $mev = empty($_POST['id']) ? ['id' => 0] : $getV((int)$_POST['id']); if (!$mev) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); $q = vendors_like(mb_substr(trim((string)($_POST['q'] ?? '')), 0, 80)); $wantDist = ($_POST['dir'] ?? 'dist') !== 'of';
        $st = db()->prepare('SELECT id, name, domain, country FROM vendors WHERE workspace_id = ? AND ? >= 0 AND id <> ? AND (name LIKE ? OR domain LIKE ?) AND id NOT IN (SELECT ' . ($wantDist ? 'dist_id FROM vendor_links WHERE vendor_id' : 'vendor_id FROM vendor_links WHERE dist_id') . ' = ?) ORDER BY name LIMIT 12');
        $st->execute([$wid, $wantDist ? 1 : 0, (int)$mev['id'], $q, $q, (int)$mev['id']]); $J(['ok' => true, 'items' => $st->fetchAll()]); }
    if ($a === 'link' || $a === 'unlink') { $vv = $getV((int)($_POST['vendor_id'] ?? 0)); $dd = $getV((int)($_POST['dist_id'] ?? 0)); if (!$vv || !$dd) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); if ((int)$vv['id'] === (int)$dd['id']) $J(['ok' => false, 'error' => t('لا يمكن ربط الشركة بنفسها.')], 422);
        if ($a === 'link') { $rev((int)$vv['id'], (int)$dd['id'], (string)$vv['name'], (string)$dd['name']); db()->prepare('UPDATE vendors SET is_dist = 1 WHERE id = ? AND workspace_id = ?')->execute([(int)$dd['id'], $wid]); db()->prepare('UPDATE vendors SET is_vendor = 1 WHERE id = ? AND workspace_id = ?')->execute([(int)$vv['id'], $wid]); db()->prepare('INSERT IGNORE INTO vendor_links (vendor_id, dist_id) VALUES (?, ?)')->execute([(int)$vv['id'], (int)$dd['id']]); }
        else db()->prepare('DELETE FROM vendor_links WHERE vendor_id = ? AND dist_id = ?')->execute([(int)$vv['id'], (int)$dd['id']]);
        vendors_roles_sync((int)$vv['id']); vendors_roles_sync((int)$dd['id']);
        log_activity('vendors.' . $a, '#' . $vv['id'] . ' · #' . $dd['id'] . ' · ' . $vv['name'] . ' ↔ ' . $dd['name']); $J(['ok' => true]); }
    if ($a === 'dist') { // موزّع (شركة تابعة للمورد)
        $pid = (int)($_POST['parent_id'] ?? 0); if (!$getV($pid)) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); $id = (int)($_POST['id'] ?? 0); $ov = $id ? $getV($id) : null; if ($id && !$ov) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); $ph = $phone($_POST['phone'] ?? '', $ov['phone'] ?? '');
        $name = $clean($_POST['name'] ?? '', 190); $dom = vendors_dom($_POST['domain'] ?? ''); if ($dom === null) $J(['ok' => false, 'field' => 'domain', 'error' => t('اكتب الدومين بشكل صحيح، مثل company.com')], 422); $nm0 = $name;
        $em0 = mb_strtolower($clean($_POST['email'] ?? '', 190)); if ($em0 !== '' && !filter_var($em0, FILTER_VALIDATE_EMAIL)) $J(['ok' => false, 'field' => 'email', 'error' => t('اكتب البريد الإلكتروني بشكل صحيح.')], 422);
        $city = $clean($_POST['city'] ?? '', 80);
        if ($name === '' && $dom === '') $J(['ok' => false, 'field' => 'name', 'error' => t('اكتب اسم الشركة أو دومينها على الأقل.')], 422);
        if ($name === '') $name = ucfirst(preg_replace('~\..*$~', '', $dom));
        $stt = isset(vendors_st()[is_string($_POST['status'] ?? null) ? $_POST['status'] : '']) ? $_POST['status'] : 'potential';
        $vals = [$name, $dom ?: null, mb_strtolower($clean($_POST['email'] ?? '', 190)) ?: null, $ph ?: null, $clean($_POST['country'] ?? '', 80) ?: null, $stt, $id ? (int)($getV($id)['rating'] ?? 0) : 0, $clean($_POST['notes'] ?? '', 3000) ?: null];
        if ($id && !empty($_POST['merge'])) { $nt = $clean($_POST['notes'] ?? '', 3000); // تحديث شركة مسجّلة بما كُتب فقط: الخانة الفارغة لا تمحو شيئًا، والملاحظة تُضاف
            $w = array_filter(['name' => $nm0, 'email' => $em0, 'phone' => $ph, 'country' => $clean($_POST['country'] ?? '', 80), 'city' => $clean($_POST['city'] ?? '', 80), 'notes' => $nt === '' || mb_strpos((string)$ov['notes'], $nt) !== false ? '' : mb_substr(trim($ov['notes'] . "\n" . $nt), 0, 4000), 'rating' => max(0, min(5, (int)($_POST['rating'] ?? 0)))]);
            if ($w) db()->prepare('UPDATE vendors SET ' . implode(' = ?, ', array_keys($w)) . ' = ? WHERE id = ? AND workspace_id = ?')->execute(array_merge(array_values($w), [$id, $wid])); log_activity('vendors.save', '#' . $id); $J(['ok' => true]); }
        $lock();
        if ($id && $dom !== '') { $q = db()->prepare('SELECT name FROM vendors WHERE workspace_id = ? AND domain = ? AND id <> ?'); $q->execute([$wid, $dom, $id]); $dn = $q->fetchColumn(); if ($dn !== false) $J(['ok' => false, 'field' => 'domain', 'error' => t('الدومين مسجّل بالفعل لشركة «%s».', (string)$dn)], 409); }
        if ($id) { $clash($getV($id), array_combine(['name', 'domain', 'email', 'phone', 'country', 'status', 'rating', 'notes'], $vals) + (isset($_POST['city']) ? ['city' => $city ?: null] : [])); if (isset($_POST['city'])) db()->prepare('UPDATE vendors SET city = ? WHERE id = ? AND workspace_id = ?')->execute([$city ?: null, $id, $wid]); db()->prepare('UPDATE vendors SET name = ?, domain = ?, email = ?, phone = ?, country = ?, status = ?, rating = ?, notes = ? WHERE id = ? AND workspace_id = ?')->execute(array_merge($vals, [$id, $wid])); log_activity('vendors.save', '#' . $id); $J(['ok' => true]); }
        // القفل أعلاه: نافذتان لا تنشئان الشركة نفسها مرتين
        // نفس الدومين موجود؟ نربطه بدل إنشاء نسخة ثانية
        $ex = null; if ($dom !== '') { $q0 = db()->prepare('SELECT id FROM vendors WHERE workspace_id = ? AND domain = ? LIMIT 1'); $q0->execute([$wid, $dom]); $ex = $q0->fetchColumn() ?: null; }
        $old = $ex ? $getV((int)$ex) : null; if ($old && (int)$ex !== $pid) $rev($pid, (int)$ex, (string)$getV($pid)['name'], (string)$old['name']);
        if (!$ex) { db()->prepare("INSERT INTO vendors (workspace_id, is_vendor, is_dist, name, domain, email, phone, country, status, rating, notes, services, created_by) VALUES (?, 0, 1, ?, ?, ?, ?, ?, ?, ?, ?, '[]', ?)")->execute(array_merge([$wid], $vals, [$me ?: null])); $ex = (int)db()->lastInsertId(); if ($city !== '') db()->prepare('UPDATE vendors SET city = ? WHERE id = ?')->execute([$city, $ex]); log_activity('vendors.save', (string)$ex); }
        if ((int)$ex === $pid) $J(['ok' => false, 'error' => t('لا يمكن ربط الشركة بنفسها.')], 422);
        db()->prepare('INSERT IGNORE INTO vendor_links (vendor_id, dist_id) VALUES (?, ?)')->execute([$pid, (int)$ex]); vendors_roles_sync((int)$pid); vendors_roles_sync((int)$ex);
        $df = false; if ($old) foreach (['name' => $nm0, 'email' => $em0, 'phone' => $ph, 'country' => $clean($_POST['country'] ?? '', 80), 'notes' => $clean($_POST['notes'] ?? '', 3000)] as $k => $x) if ($x !== '' && mb_strtolower($x) !== mb_strtolower((string)$old[$k])) $df = true;
        $J(['ok' => true, 'linked' => true] + ($old ? ['existed' => (string)$old['name'], 'id' => (int)$ex, 'differs' => $df] : []));
    }
    if ($a === 'save') {
        $id = (int)($_POST['id'] ?? 0); $name = $clean($_POST['name'] ?? '', 190);
        $dom = vendors_dom($_POST['domain'] ?? ''); $em0 = mb_strtolower($clean($_POST['email'] ?? '', 190));
        if ($em0 !== '' && !filter_var($em0, FILTER_VALIDATE_EMAIL)) $J(['ok' => false, 'field' => 'email', 'error' => t('اكتب البريد الإلكتروني بشكل صحيح.')], 422);
        if ($dom === null) $J(['ok' => false, 'field' => 'domain', 'error' => t('اكتب الدومين بشكل صحيح، مثل company.com')], 422);
        if ($name === '' && $dom === '') $J(['ok' => false, 'field' => 'name', 'error' => t('اكتب اسم الشركة أو دومينها على الأقل.')], 422);
        if ($name === '') $name = ucfirst(preg_replace('~\..*$~', '', $dom));
        $cv = $id ? $getV($id) : null; $ph = $phone($_POST['phone'] ?? '', $cv['phone'] ?? ''); $sv0 = $_POST['services'] ?? []; if (is_string($sv0)) $sv0 = json_decode($sv0, true) ?: []; // قائمة فارغة تصل نصًّا "[]"
        $svc = array_values(array_unique(array_filter(array_map(function ($x) { return is_scalar($x) ? mb_substr(trim((string)$x), 0, 80) : ''; }, (array)$sv0), function ($x) { return $x !== '' && $x !== '[]'; })));
        $st = isset(vendors_st()[is_string($_POST['status'] ?? null) ? $_POST['status'] : '']) ? $_POST['status'] : 'potential';
        $vals = [$name, $dom ?: null, $clean($_POST['country'] ?? '', 80) ?: null, $clean($_POST['city'] ?? '', 80) ?: null, json_encode($svc, JSON_UNESCAPED_UNICODE), $st, (int)($cv['rating'] ?? 0), $clean($_POST['notes'] ?? '', 4000) ?: null, $em0 ?: null, $ph ?: null];
        $rv = isset($_POST['role_v']) ? (int)!empty($_POST['role_v']) : null; $rd = isset($_POST['role_d']) ? (int)!empty($_POST['role_d']) : null; if ($rv === 0 && $rd === 0) $rv = 1;
        $lock(); if ($dom !== '') { $q = db()->prepare('SELECT name FROM vendors WHERE workspace_id = ? AND domain = ? AND id <> ?'); $q->execute([$wid, $dom, $id]); $dn = $q->fetchColumn(); if ($dn !== false) $J(['ok' => false, 'field' => 'domain', 'error' => t('الدومين مسجّل بالفعل لشركة «%s».', (string)$dn)], 409); }
        $twin = null; if ($name !== (string)($cv['name'] ?? '')) { $q = db()->prepare('SELECT id, name FROM vendors WHERE workspace_id = ? AND name = ? AND id <> ? ORDER BY id LIMIT 1'); $q->execute([$wid, $name, $id]); $twin = $q->fetch() ?: null; } // تنبيه لا يمنع الحفظ
        if ($id) { if (!$cv) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); $clash($cv, array_combine(['name', 'domain', 'country', 'city', 'services', 'status', 'rating', 'notes', 'email', 'phone'], $vals)); db()->prepare('UPDATE vendors SET name = ?, domain = ?, country = ?, city = ?, services = ?, status = ?, rating = ?, notes = ?, email = ?, phone = ? WHERE id = ? AND workspace_id = ?')->execute(array_merge($vals, [$id, $wid]));
            vendors_roles_sync($id); }
        else {
            db()->prepare('INSERT INTO vendors (workspace_id, name, domain, country, city, services, status, rating, notes, email, phone, created_by, is_dist, is_vendor) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge([$wid], $vals, [(int)(current_user()['id'] ?? 0) ?: null, $rd ?? (($_POST['kind'] ?? '') === 'dist' ? 1 : 0), $rv ?? (($_POST['kind'] ?? '') === 'dist' ? 0 : 1)]));
            $id = (int)db()->lastInsertId(); vendors_roles_sync($id);
        }
        $df = vendors_log_diff($cv, array_combine(['name', 'domain', 'country', 'city', 'services', 'status', 'rating', 'notes', 'email', 'phone'], $vals)); log_activity('vendors.save', '#' . $id . ($df !== '' ? ' · ' . $df : ''));
        $J(['ok' => true, 'id' => $id, 'rev' => vendors_rev($getV($id))] + ($twin ? ['twin' => ['id' => (int)$twin['id'], 'name' => (string)$twin['name']]] : []));
    }
    if (($fa = vendors_file_act((string)$a, $wid, $me, $canEdit, $canManage, $canRfq, $getV)) !== null) { $c = (int)($fa['_c'] ?? 200); unset($fa['_c']); $J($fa, $c); }
    if (($ba = vb_act((string)$a, $wid, $canEdit, $getV)) !== null) { $c = (int)($ba['_c'] ?? 200); unset($ba['_c']); $J($ba, $c); }
    if (($da = vcd_act((string)$a, $wid, $me, $canEdit)) !== null) { $c = (int)($da['_c'] ?? 200); unset($da['_c']); $J($da, $c); }
    if (($da = vpb_act((string)$a, $wid, $me, $canEdit, $canManage)) !== null) { $c = (int)($da['_c'] ?? 200); unset($da['_c']); $J($da, $c); }
    if (($da = vdb_act((string)$a, $wid, $me, $canEdit, $canManage)) !== null) { $c = (int)($da['_c'] ?? 200); unset($da['_c']); $J($da, $c); }
    if (($ui = vendors_ui_act((string)$a, $wid, $me, $canEdit, $getV)) !== null) { $c = (int)($ui['_c'] ?? 200); if (!empty($ui['_css'])) $ui['css'] = vendors_cols_css($ui['cols'], vendors_has($wid)); unset($ui['_c'], $ui['_css']); $J($ui, $c); }
    if ($a === 'csv') { // بيانات الشركات المحددة (أو كل شركات التبويب) لملف CSV
        if (!$canManage) $J(['ok' => false, 'error' => t('ليست لديك صلاحية تصدير بيانات الموردين.')], 403);
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? '')))))), 0, 10000); $k0 = (string)($_POST['k'] ?? '');
        $q = db()->prepare('SELECT v.id, v.name, v.domain, v.email, v.phone, v.services, v.country, v.city, (SELECT COUNT(*) FROM vendor_contacts c WHERE c.vendor_id = v.id) ppl, v.status, v.rating FROM vendors v WHERE v.workspace_id = ?' . ($ids ? ' AND v.id IN (' . implode(',', $ids) . ')' : ($k0 === 'dist' ? ' AND v.is_dist = 1' : ($k0 === 'v' ? ' AND v.is_vendor = 1' : ''))) . ' ORDER BY v.name'); $q->execute([$wid]); $out = [];
        $sn = vendors_st_names();
        foreach ($q->fetchAll() as $r) $out[] = [(string)$r['name'], (string)$r['domain'], (string)$r['email'], (string)$r['phone'], implode(' / ', vendors_svc_names($r['services'])), (string)$r['country'], (string)$r['city'], (int)$r['ppl'], $sn[$r['status']] ?? (string)$r['status'], (int)$r['rating'] ?: ''];
        log_activity('vendors.export', count($out) . ' · CSV'); $J(['ok' => true, 'head' => [t('الشركة'), t('الدومين'), t('الإيميل'), t('الهاتف'), t('الخدمات والمنتجات'), t('الدولة'), t('المدينة'), t('عدد الأشخاص'), t('الحالة'), t('التقييم')], 'rows' => $out]); }
    if ($a === 'del') { $ids = array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? $_POST['id'] ?? '')))); $done = 0; $names = []; $deny = 0; $tr = []; $ids = array_slice(array_values(array_unique($ids)), 0, 500); db()->beginTransaction();
        try { $ok = []; if ($ids) { $q = db()->prepare('SELECT id, name, created_by FROM vendors WHERE workspace_id = ? AND id IN (' . implode(',', $ids) . ')'); $q->execute([$wid]); foreach ($q->fetchAll() as $vd) { if (!$mine($vd['created_by'])) { $deny++; continue; } $ok[(int)$vd['id']] = '#' . $vd['id'] . ' ' . $vd['name']; } }
            $mv = $ok ? vendors_trash_vendors($wid, array_keys($ok), $me) : []; $tr = array_values($mv); $done = count($mv); $names = array_values(array_intersect_key($ok, $mv)); db()->commit(); }
        catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); error_log('vendor trash: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر الحذف، ولم يتغيّر شيء.')], 500); }
        if ($done) log_activity('vendors.del', mb_substr(implode(' · ', $names), 0, 480));
        if (!$done) $J(['ok' => false, 'error' => $deny ? t('يحذف الشركة من أضافها أو من يدير الموردين فقط.') : t('الشركة غير موجودة.')], $deny ? 403 : 404);
        $J(['ok' => true, 'n' => $done, 'denied' => $deny, 'trash' => $tr]); }
    if ($a === 'bulk') { // عملية واحدة على الشركات المحددة: الحالة، أو إضافة خدمة، أو الربط بمورد
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? '')))))), 0, 500); $op = (string)($_POST['op'] ?? ''); $x = $clean($_POST['v'] ?? '', 80); $done = 0; $skip = 0;
        if (!$ids) $J(['ok' => false, 'error' => t('حدّد شركة واحدة على الأقل.')], 422);
        $in = implode(',', $ids); $tv = null;
        if ($op === 'status' && !isset(vendors_st()[$x]) || $op === 'svc' && $x === '' || !in_array($op, ['status', 'svc', 'link'], true)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 422);
        if ($op === 'link') { $tv = $getV((int)$x); if (!$tv) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); }
        db()->beginTransaction();
        try {
            $q = db()->prepare("SELECT id, status, services FROM vendors WHERE workspace_id = ? AND id IN ($in) FOR UPDATE"); $q->execute([$wid]); $rs = $q->fetchAll();
            if ($op === 'status') { $q = db()->prepare("UPDATE vendors SET status = ? WHERE workspace_id = ? AND id IN ($in) AND status <> ?"); $q->execute([$x, $wid, $x]); $done = $q->rowCount(); $skip = count($rs) - $done; }
            if ($op === 'svc') { $up = db()->prepare('UPDATE vendors SET services = ?, is_vendor = 1 WHERE id = ? AND workspace_id = ?'); foreach ($rs as $r) { $s0 = json_decode((string)$r['services'], true) ?: []; if (in_array(mb_strtolower($x), array_map('mb_strtolower', vendors_svc_names($r['services'])), true)) { $skip++; continue; } $s0[] = $x; $up->execute([json_encode(array_values($s0), JSON_UNESCAPED_UNICODE), (int)$r['id'], $wid]); $done++; } }
            if ($op === 'link') { $l = db()->prepare('SELECT dist_id FROM vendor_links WHERE vendor_id = ? UNION SELECT vendor_id FROM vendor_links WHERE dist_id = ?'); $l->execute([(int)$tv['id'], (int)$tv['id']]); $has = array_flip($l->fetchAll(PDO::FETCH_COLUMN)); // مرتبطة من قبل في أي اتجاه: تُترك كما هي
                $ins = db()->prepare('INSERT IGNORE INTO vendor_links (vendor_id, dist_id) VALUES (?, ?)'); foreach ($rs as $r) { if ((int)$r['id'] === (int)$tv['id'] || isset($has[$r['id']])) { $skip++; continue; } $ins->execute([(int)$tv['id'], (int)$r['id']]); vendors_roles_sync((int)$r['id']); $done++; } if ($done) vendors_roles_sync((int)$tv['id']); }
            db()->commit();
        } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); error_log('vendor bulk: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر الحفظ، ولم يتغيّر شيء.')], 500); }
        if ($done) log_activity('vendors.bulk', $done . ' · ' . $op . ' · ' . str_replace(' · ', ' ', $tv ? (string)$tv['name'] : $x) . ' · ' . implode(',', array_map(function ($i) { return '#' . $i; }, array_slice(array_column($rs, 'id'), 0, 180))));
        $J(['ok' => true, 'n' => $done, 'skip' => $skip]);
    }
    if ($a === 'contact') {
        $vid = (int)($_POST['vendor_id'] ?? 0); if (!$getV($vid)) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); $cid = (int)($_POST['id'] ?? 0);
        $old = null; if ($cid) { $ck = db()->prepare('SELECT * FROM vendor_contacts WHERE id = ? AND vendor_id = ? AND workspace_id = ?'); $ck->execute([$cid, $vid, $wid]); $old = $ck->fetch(); if (!$old) $J(['ok' => false, 'error' => t('هذا الشخص لم يعد موجودًا.')], 404); }
        $em0 = mb_strtolower($clean($_POST['email'] ?? '', 190)); if ($em0 !== '' && !filter_var($em0, FILTER_VALIDATE_EMAIL)) $J(['ok' => false, 'field' => 'email', 'error' => t('اكتب البريد الإلكتروني بشكل صحيح.')], 422);
        $li = vendors_linkedin_in($_POST['linkedin'] ?? ''); if ($li === null && $old && $clean($_POST['linkedin']) === (string)$old['linkedin']) $li = (string)$old['linkedin']; if ($li === null) $J(['ok' => false, 'field' => 'linkedin', 'error' => t('اكتب رابط LinkedIn كاملًا، مثل linkedin.com/in/name')], 422);
        $ph = $phone($_POST['phone'] ?? '', $old['phone'] ?? ''); $n = $clean($_POST['name'] ?? '', 160);
        if (trim((string)($_POST['email'] ?? '')) === '' && trim((string)($_POST['phone'] ?? '')) === '') $J(['ok' => false, 'field' => 'email', 'error' => t('أضف إيميل الشخص أو رقمه.')], 422);
        $vals = [$n, $clean($_POST['title'] ?? '', 160) ?: null, mb_strtolower($clean($_POST['email'] ?? '', 190)) ?: null, $ph ?: null, $li ?: null, $clean($_POST['notes'] ?? '', 1000) ?: null];
        if (!isset($_POST['notes'])) unset($vals[5]); // النموذج لا يعرض ملاحظات الشخص: لا نمسح ما استُورد من Excel
        $vals = array_values($vals);
        // الشخص نفسه في الشركة نفسها: بالبريد، ثم بالرقم. ضغطتان لا تضيفانه مرتين
        if (!ai_lock('vendor_ct_' . $vid, $wid, 5)) $J(['ok' => false, 'error' => t('يُحفظ شخص آخر الآن. أعد المحاولة بعد لحظات.')], 429);
        $dg = function ($p) use ($vid, $getV) { static $co = null; $co = $co ?? (string)($getV($vid)['country'] ?? ''); return preg_replace('/\D/', '', crm_norm_phone((string)$p, $co)); };
        $q = db()->prepare('SELECT id, name, title, email, phone, linkedin FROM vendor_contacts WHERE vendor_id = ? AND workspace_id = ? AND id <> ? ORDER BY id'); $q->execute([$vid, $wid, $cid]); $twin = null; $all = $q->fetchAll();
        if ($em0 !== '') foreach ($all as $x) if (mb_strtolower(trim((string)$x['email'])) === $em0) { $twin = $x; break; }
        if (!$twin && $ph !== '' && $em0 === '') foreach ($all as $x) if ((string)$x['phone'] !== '' && $dg($x['phone']) === $dg($ph)) { $twin = $x; break; }
        if ($twin) { if (!$cid && [(string)$twin['name'], (string)$twin['title'], (string)$twin['phone'], (string)$twin['linkedin']] === [$n, (string)$vals[1], (string)$vals[3], (string)$vals[4]]) $J(['ok' => true, 'contacts' => $contacts($vid)]);
            $J(['ok' => false, 'field' => $em0 !== '' ? 'email' : 'phone', 'dup' => (int)$twin['id'], 'error' => t('هذا الشخص مسجّل في الشركة باسم «%s». عدّل بياناته بدل إضافته مرة ثانية.', trim((string)$twin['name'], ' -') ?: ((string)$twin['email'] ?: (string)$twin['phone']))], 409); }
        if ($cid) { db()->prepare('UPDATE vendor_contacts SET name = ?, title = ?, email = ?, phone = ?, linkedin = ?' . (count($vals) > 5 ? ', notes = ?' : '') . ' WHERE id = ? AND vendor_id = ?')->execute(array_merge($vals, [$cid, $vid])); }
        else db()->prepare('INSERT INTO vendor_contacts (vendor_id, workspace_id, name, title, email, phone, linkedin, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge([$vid, $wid], array_pad($vals, 6, null)));
        log_activity('vendors.contact', '#' . $vid . ' · ' . ($n !== '' ? $n : ($em0 ?: $ph)));
        $J(['ok' => true, 'contacts' => $contacts($vid)]);
    }
    if ($a === 'reveal') {
        if (!can('crm.reveal')) $J(['ok' => false, 'error' => t('ليست لديك صلاحية كشف البيانات.')], 403);
        $v = $getV((int)($_POST['id'] ?? 0)); $pid = is_string($_POST['pid'] ?? null) ? $_POST['pid'] : ''; $tel = ($_POST['mode'] ?? '') !== 'email'; vendors_ph_db(); // البريد وحده، أو البريد والهاتف
        if (!$v || !preg_match('/^[\w.-]{1,64}$/', $pid)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        $prefs = crm_prefs(); $uid = (int)(current_user()['id'] ?? 0);
        if (!ai_lock('vendor_reveal_' . $uid, $wid, 15)) $J(['ok' => false, 'error' => t('يُكشف شخص آخر الآن. انتظر لحظات.')], 429); // ضغطتان متتاليتان لا تصرفان رصيدًا مرتين
        $hv = db()->prepare('SELECT id, phone, email, ph_req FROM vendor_contacts WHERE vendor_id = ? AND workspace_id = ? AND ext_id = ? LIMIT 1'); $hv->execute([(int)$v['id'], $wid, $pid]); $had = $hv->fetch() ?: null; if ($had && (!$tel || (string)$had['phone'] !== '' || (int)$had['ph_req'])) $J(['ok' => true, 'contacts' => $contacts((int)$v['id'])]);
        if ((int)$prefs['daily_limit'] - crm_reveals_today($uid) <= 0) $J(['ok' => false, 'error' => t('انتهى حد الكشف اليومي (%s). يتجدد غدًا.', (int)$prefs['daily_limit'])], 429);
        try { $p = (array)(crm_api('/people/match', ['id' => $pid, 'reveal_personal_emails' => false] + ($tel ? ['reveal_phone_number' => true, 'webhook_url' => crm_hook_url($prefs)] : []))['person'] ?? []); }
        catch (Throwable $e) { $J(['ok' => false, 'error' => vendors_err($e, t('تعذّر كشف البيانات من Apollo. أعد المحاولة بعد قليل.'))], 400); }
        if (!$p) $J(['ok' => false, 'error' => t('لم يجد Apollo بيانات لهذا الشخص.')], 404);
        db()->prepare('INSERT INTO crm_reveals (workspace_id, user_id, person_ext_id) VALUES (?, ?, ?)')->execute([$wid, $uid ?: null, mb_substr($pid, 0, 64)]);
        $em = (string)($p['email'] ?? ''); if (stripos($em, 'not_unlocked') !== false) $em = '';
        $nm = trim((string)($p['name'] ?? (($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? ''))));
        if ($had) db()->prepare("UPDATE vendor_contacts SET ph_req = 1, phone = IF(COALESCE(phone, '') = '', ?, phone), email = IF(COALESCE(email, '') = '', ?, email) WHERE id = ? AND workspace_id = ?")->execute([crm_pick_phone($p) ?: null, mb_strtolower($em) ?: null, (int)$had['id'], $wid]);
        else db()->prepare('INSERT INTO vendor_contacts (vendor_id, workspace_id, name, title, email, phone, linkedin, ext_id, ph_req) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ' . (int)$tel . ')')->execute([(int)$v['id'], $wid, mb_substr($nm, 0, 160), mb_substr((string)($p['title'] ?? ''), 0, 160) ?: null, mb_strtolower($em) ?: null, crm_pick_phone($p) ?: null, (string)($p['linkedin_url'] ?? '') ?: null, $pid]);
        for ($k = 0; $tel && $k < 6 && !crm_pick_phone($p); $k++) { sleep(1); $vpFill((int)$v['id']); $cq = db()->prepare('SELECT phone FROM vendor_contacts WHERE vendor_id = ? AND ext_id = ?'); $cq->execute([(int)$v['id'], $pid]); if ((string)$cq->fetchColumn() !== '') break; }
        log_activity('vendors.reveal', $pid);
        $J(['ok' => true, 'contacts' => $contacts((int)$v['id'])]);
    }
    if ($a === 'contact_del') { $vid = (int)($_POST['vendor_id'] ?? 0); $vd = $getV($vid); if (!$vd) $J(['ok' => false, 'error' => t('الشركة غير موجودة.')], 404); if (!$mine($vd['created_by'])) $J(['ok' => false, 'error' => t('يحذف أشخاص الشركة من أضافها أو من يدير الموردين فقط.')], 403); $dq = db()->prepare('DELETE FROM vendor_contacts WHERE id = ? AND vendor_id = ? AND workspace_id = ?'); $dq->execute([(int)($_POST['id'] ?? 0), $vid, $wid]); if (!$dq->rowCount()) $J(['ok' => false, 'gone' => 1, 'error' => t('هذا الشخص لم يعد موجودًا.')], 404); log_activity('vendors.contact_del', '#' . $vid . ' · ' . (int)$_POST['id']); $J(['ok' => true, 'contacts' => $contacts($vid)]); }
    $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}

$kind = ($_GET['k'] ?? '') === 'dist' ? 1 : 0; $allV = !in_array($_GET['k'] ?? '', ['dist', 'v'], true);
$gaps = []; if ($kind) { $g = db()->prepare('SELECT v.id, v.name FROM vendors v WHERE v.workspace_id = ? AND v.is_vendor = 1 AND NOT EXISTS (SELECT 1 FROM vendor_links l WHERE l.vendor_id = v.id) ORDER BY v.name LIMIT 40'); $g->execute([$wid]); $gaps = $g->fetchAll(); }
$st = db()->prepare('SELECT v.*, COALESCE(c.ppl, 0) ppl, COALESCE(c.phones, 0) phones, COALESCE(c.emails, 0) emails FROM vendors v LEFT JOIN (SELECT vendor_id, COUNT(*) ppl, SUM(phone <> \'\') phones, SUM(email <> \'\') emails FROM vendor_contacts WHERE workspace_id = ? GROUP BY vendor_id) c ON c.vendor_id = v.id WHERE v.workspace_id = ? AND ' . ($allV ? '1' : ($kind ? 'v.is_dist' : 'v.is_vendor')) . ' = ? ORDER BY FIELD(v.status, \'active\', \'review\', \'potential\', \'paused\'), v.name');
$st->execute([$wid, $wid, 1]); $rows = $st->fetchAll();
// روابط المورد بالموزّع باستعلام واحد (أسماء الشركات قد تحوي | أو : أو تطول)
$ofM = []; $dsN = []; $q = db()->prepare('SELECT l.vendor_id, l.dist_id, o.name FROM vendor_links l JOIN vendors o ON o.id = l.vendor_id WHERE o.workspace_id = ? ORDER BY o.name'); $q->execute([$wid]); foreach ($q->fetchAll() as $x) { $ofM[(int)$x['dist_id']][(int)$x['vendor_id']] = (string)$x['name']; $dsN[(int)$x['vendor_id']] = ($dsN[(int)$x['vendor_id']] ?? 0) + 1; }
$q = db()->prepare('SELECT COUNT(*) a, COALESCE(SUM(is_dist = 1), 0) d, COALESCE(SUM(is_vendor = 1), 0) v, (SELECT COUNT(*) FROM vendor_contacts c JOIN vendors x ON x.id = c.vendor_id WHERE x.workspace_id = ?) p, (SELECT COUNT(*) FROM vendor_links l JOIN vendors x ON x.id = l.vendor_id WHERE x.workspace_id = ?) l FROM vendors WHERE workspace_id = ?'); $q->execute([$wid, $wid, $wid]); $x = $q->fetch(); $nAll = (int)$x['a']; $nDist = (int)$x['d']; $nVend = (int)$x['v']; $xlN = [$nAll, (int)$x['p'], (int)$x['l']];
$svcCount = []; foreach ($rows as &$r) { $r['ofi'] = $ofM[(int)$r['id']] ?? []; $r['dists'] = $dsN[(int)$r['id']] ?? 0; $r['ofl'] = array_values($r['ofi']); $r['svc'] = $kind ? $r['ofl'] : array_values(array_filter((array)(json_decode((string)$r['services'], true) ?: []), function ($x) { return is_string($x) && trim($x) !== '' && $x !== '[]'; })); foreach ($r['svc'] as $s) $svcCount[$s] = ($svcCount[$s] ?? 0) + 1; } unset($r);
$allSvc = array_values(array_unique(array_merge($kbSvc, array_keys($svcCount))));
// سجل التسعير لكل شركة: كم طلبًا وصلها، وكم ردّت، وكم رُسّي عليها
$rq = vendors_rfq_stats($wid); vendors_ui_rows($wid, $me, $rows, $rq, $kbSec); $vui = vendors_ui($wid, $me); $vtags = vendors_tags($wid);
$n = ['active' => 0, 'review' => 0, 'potential' => 0, 'none' => 0, 'multi' => 0, 'orphan' => 0]; foreach ($rows as $r) { if (isset($n[$r['status']])) $n[$r['status']]++; if (!(int)$r['ppl']) $n['none']++; if (count($r['ofl']) > 1) $n['multi']++; if (!$r['ofl']) $n['orphan']++; }
$stl = vendors_st(); $attN = $nAll && !isset($_GET['ajax']) ? count(vdb_attention($wid, $canManage, $canRfq)) : 0;

$hasLoc = false; $hasPpl = (bool)$rows && crm_has_key(); // زر «ابحث» يبقى ظاهرًا حتى قبل إضافة أول شخص
 $hasRq = false; $ctry = [];
foreach ($rows as $r) { if (trim((string)$r['city'] . (string)$r['country']) !== '') $hasLoc = true; if ((int)$r['ppl']) $hasPpl = true; if (isset($rq[(int)$r['id']])) $hasRq = true; $c0 = vendors_country_key($r['country']); if ($c0 !== '') $ctry[$c0] = ($ctry[$c0] ?? 0) + 1; }
arsort($ctry); $GLOBALS['vd_cols'] = [$hasLoc, $hasPpl, $hasRq, $ctry];
if (($_GET['ajax'] ?? '') === 'board') { // لوحة الحالات: أول 60 شركة في كل عمود، بالتصفية نفسها
    $o = []; foreach (vendors_st() as $k => $x) $o[$k] = ['n' => 0, 'l' => []];
    foreach (vendors_pick($rows, $rq, ['svc' => is_string($_GET['svc'] ?? null) && $_GET['svc'] !== '' ? (json_decode($_GET['svc'], true) ?: []) : []] + $_GET) as $r) { $k = isset($o[$r['status']]) ? $r['status'] : 'potential'; if (++$o[$k]['n'] <= 60) $o[$k]['l'][] = ['id' => (int)$r['id'], 'n' => (string)$r['name'], 'd' => (string)$r['domain'], 'c' => vendors_country_name($r['country']), 'r' => (int)$r['rating'], 's' => (int)$r['star'], 't' => $r['tg'], 'v' => count($r['svc'])]; }
    $J(['ok' => true, 'cols' => $o]); }
if (in_array($_GET['ajax'] ?? '', ['rows', 'ids'], true)) { // البحث والتصفية والترتيب من الخادم، 50 شركة في كل مرة
    $hit = vendors_pick($rows, $rq, ['svc' => is_string($_GET['svc'] ?? null) && $_GET['svc'] !== '' ? (json_decode($_GET['svc'], true) ?: []) : []] + $_GET); if ($_GET['ajax'] === 'ids') $J(['ok' => true, 'ids' => array_map('intval', array_column($hit, 'id'))]);
    if (is_string($_GET['ids'] ?? null)) { $only = array_flip(array_map('intval', explode(',', $_GET['ids']))); $hit = array_values(array_filter($rows, function ($r) use ($only) { return isset($only[(int)$r['id']]); })); $_GET['gr'] = ''; } // صفوف بعينها بعد تعديلها
    $gr = in_array($_GET['gr'] ?? '', ['sector', 'country', 'status'], true) ? $_GET['gr'] : ''; $gn = []; if ($gr !== '') foreach ($hit as $r) { $k = vendors_ui_group($r, $gr)[1]; $gn[$k] = ($gn[$k] ?? 0) + 1; }
    $cols = 'vd-grid'; $lim = max(50, min(500, (int)($_GET['n'] ?? 50))); $vRows = array_slice($hit, max(0, (int)($_GET['off'] ?? 0)), $lim); ob_start(); include __DIR__ . '/../views/vendor_rows.php'; $out = json_encode(['ok' => true, 'total' => count($hit), 'html' => preg_replace('/>\s+</', '> <', (string)ob_get_clean())], JSON_UNESCAPED_UNICODE);
    $et = '"' . md5($out) . '"'; header('ETag: ' . $et); header('Cache-Control: private, no-cache'); if (strpos((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? ''), md5($out)) !== false) { http_response_code(304); exit; } // لم يتغير شيء: لا يُرسل المحتوى ثانية
    header('Content-Type: application/json; charset=utf-8'); exit($out); }
vendors_docs_tick($wid);
render(($_GET['k'] ?? '') === 'dist' ? t('الموزعون') : (($_GET['k'] ?? '') === 'v' ? t('الموردون') : t('الموردون والموزعون')), 'vendors', function () use ($canRfq, $vui, $vtags, $me, $allV, $nAll, $gaps, $rows, $kbSec, $kbSvc, $allSvc, $svcCount, $n, $stl, $canEdit, $canManage, $mine, $kind, $nDist, $nVend, $rq, $xlN) {
    $cols = 'vd-grid'; [$hasLoc, $hasPpl, $hasRq, $ctry] = $GLOBALS['vd_cols'];
    ?>
    <style id="vd-colcss"><?= vendors_cols_css($vui['cols'], ['loc' => $hasLoc, 'ppl' => $hasPpl, 'rfq' => $hasRq, 'last' => $hasRq]) ?></style>
    <div id="vd" data-mk data-mk-total="<?= count($rows) ?>" data-kind="<?= $kind ? 'dist' : 'vendor' ?>">
    <nav class="ui-tabs" aria-label="<?= e(t('نوع الشركات')) ?>"><a href="<?= e(url('vendors')) ?>"<?= $allV ? ' aria-current="page"' : '' ?>><?= ui_icon('layers', 'w-4 h-4') ?><?= e(t('كل الشركات')) ?><b><?= $nAll ?></b></a><a href="<?= e(url('vendors', ['k' => 'v'])) ?>" <?= $kind || $allV ? '' : 'aria-current="page"' ?>><?= ui_icon('building', 'w-4 h-4') ?><?= e(t('الموردون')) ?><b><?= $nVend ?></b></a><a href="<?= e(url('vendors', ['k' => 'dist'])) ?>" <?= $kind ? 'aria-current="page"' : '' ?>><?= ui_icon('users', 'w-4 h-4') ?><?= e(t('الموزعون')) ?><b><?= $nDist ?></b></a></nav>
    <div class="ui-kpis" role="group" aria-label="<?= e(t('تصفية سريعة')) ?>">
      <button type="button" class="ui-kpi mk-on vd-stat-all" aria-pressed="true" data-mk-stat="_all" data-mk-test=""><b><?= count($rows) ?></b><span><?= e($allV ? t('كل الشركات') : ($kind ? t('كل الموزعين') : t('كل الموردين'))) ?></span></button>
      <button type="button" class="ui-kpi" aria-pressed="false" data-mk-stat="active" data-mk-test="st=active"><b><?= (int)$n['active'] ?></b><span><?= e(t('نتعامل معهم')) ?></span></button>
      <?php if ($kind): ?>
      <button type="button" class="ui-kpi" aria-pressed="false" data-mk-stat="multi" data-mk-test="multi=1"><b><?= (int)$n['multi'] ?></b><span><?= e(t('يخدمون أكثر من مورد')) ?></span></button>
      <button type="button" class="ui-kpi" aria-pressed="false" data-mk-stat="orphan" data-mk-test="of=0"><b><?= (int)$n['orphan'] ?></b><span><?= e(t('غير مربوطين بمورد')) ?></span></button>
      <?php else: ?>
      <button type="button" class="ui-kpi" aria-pressed="false" data-mk-stat="review" data-mk-test="st=review"><b><?= (int)$n['review'] ?></b><span><?= e(t('تحت التقييم')) ?></span></button>
      <button type="button" class="ui-kpi" aria-pressed="false" data-mk-stat="potential" data-mk-test="st=potential"><b><?= (int)$n['potential'] ?></b><span><?= e(t('محتملون')) ?></span></button><?php endif; ?>
      <button type="button" class="ui-kpi" aria-pressed="false" data-mk-stat="none" data-mk-test="ppl=0"><b><?= (int)$n['none'] ?></b><span><?= e(t('دون أشخاص تواصل')) ?></span><?php if ((int)$n['none']): ?><small class="vd-kgo"><?= e(t('ابحث عن جهات تواصل')) ?></small><?php endif; ?></button>
    </div>
    <?php if ($n['none']): ?><div class="vd-nonehint" id="vd-nonehint" role="status" hidden><?= ui_icon('alert', 'w-4 h-4') ?><span><?= e($canManage ? t('هذه الشركات بلا شخص للتواصل. اضغط «ابحث» بجانب الشركة لعرض أهم الأشخاص فيها، أو أضفهم دفعة واحدة من ملف Excel.') : t('هذه الشركات بلا شخص للتواصل. اضغط «ابحث» بجانب الشركة لعرض أهم الأشخاص فيها.')) ?></span><?php if ($canManage): ?><button type="button" class="btn-ghost !py-1.5 !text-xs" data-xl-open><?= e(t('إضافة من Excel')) ?></button><?php endif; ?></div><?php endif; ?>
    <?php if ($kbSvc && !$kind): $cov = count(array_filter($kbSvc, function ($x) use ($svcCount) { return !empty($svcCount[$x]); })); $pct = (int)round($cov * 100 / max(1, count($kbSvc))); ?>
    <details class="vd-cov" id="vd-cov">
      <summary><span class="vd-cov-ic"><?= ui_icon('layers', 'w-4 h-4') ?></span><span class="flex-1 min-w-0"><b><?= e(t('تغطية خدماتك ومنتجاتك')) ?></b><small><?= e(t('%s من %s خدمة لها مورد واحد على الأقل', $cov, count($kbSvc))) ?><?php $miss = array_values(array_filter($kbSvc, function ($x) use ($svcCount) { return empty($svcCount[$x]); })); if ($miss): ?><em class="vd-cov-miss"> · <?= e(lang() === 'en' ? count($miss) . (count($miss) === 1 ? ' service' : ' services') . ' without a vendor' : (count($miss) === 1 ? 'خدمة واحدة' : (count($miss) === 2 ? 'خدمتان' : count($miss) . ' ' . (count($miss) % 100 >= 3 && count($miss) % 100 <= 10 ? 'خدمات' : 'خدمة'))) . ' بلا مورد') ?></em><?php endif; ?></small></span>
        <span class="vd-cov-bar"><i style="width:<?= $pct ?>%"></i></span><b class="vd-cov-pct"><?= $pct ?>%</b><?= ui_icon('chevron-down', 'w-4 h-4 text-ink-400 vd-cov-chev') ?></summary>
      <div class="vd-cov-all"><?php $ks = $kbSvc; usort($ks, function ($x, $y) use ($svcCount) { return ($svcCount[$x] ?? 0) <=> ($svcCount[$y] ?? 0); });
      // كل قطاع (النطاق في قاعدة المعرفة) وتحته خدماته، وما بلا نطاق في الآخر
      $sec = []; foreach (array_merge([], ...array_values($kbSec)) as $sc) $sec[$sc] = []; $rest = []; foreach ($ks as $sv) { $lk = mb_strtolower($sv, 'UTF-8'); $in = $kbSec[$lk] ?? []; foreach ($in as $sc) $sec[$sc][$lk] = $sv; if (!$in) $rest[$lk] = $sv; }
      if ($rest) $sec[$sec ? t('أخرى') : ''] = array_merge($sec[t('أخرى')] ?? [], $rest);
      foreach ($sec as $sc => $list): $has = count(array_filter($list, function ($x) use ($svcCount) { return !empty($svcCount[$x]); })); ?>
      <section class="vd-cov-s"><?php if ($sc !== ''): ?><h3><bdi><?= e((string)$sc) ?></bdi><small><?= e(t('%s من %s لها مورد', $has, count($list))) ?></small></h3><?php endif; ?>
      <div class="vd-cov-grid"><?php foreach ($list as $sv): $c = (int)($svcCount[$sv] ?? 0); ?>
        <button type="button" class="<?= $c ? '' : 'none' ?>" data-cov="<?= e(mb_strtolower($sv)) ?>"><span dir="auto"><?= e($sv) ?></span><b><?= $c ? e(lang() === 'en' ? ($c === 1 ? '1 vendor' : $c . ' vendors') : ($c === 1 ? 'مورد واحد' : ($c === 2 ? 'موردان' : ($c <= 10 ? $c . ' موردين' : $c . ' موردًا')))) : e(t('بلا مورد')) ?></b></button><?php endforeach; ?></div></section><?php endforeach; ?></div>
    </details>
    <?php endif; ?>
    <?php if ($kind && $gaps): ?><div class="vd-gap"><span class="vd-gap-t"><?= ui_icon('alert', 'w-4 h-4') ?><?= e(t('موردون بلا موزّع')) ?> <b><?= count($gaps) ?></b></span><span class="vd-gap-l"><?php foreach ($gaps as $g): ?><button type="button" data-vopen="<?= (int)$g['id'] ?>" data-vtab="dist"><?= e($g['name']) ?></button><?php endforeach; ?></span></div><?php endif; ?>
    <div class="vu-views" id="vu-views" role="group" aria-label="<?= e(t('العروض المحفوظة')) ?>"></div>
    <div class="mk-tools">
      <label class="mk-search"><?= ui_icon('search') ?><input type="search" data-mk-q aria-label="<?= e(t('بحث')) ?>" placeholder="<?= e($kind ? t('ابحث بالاسم أو المورد أو الدولة أو الشخص…') : t('ابحث بالاسم أو الخدمة أو الدولة أو الشخص…')) ?>"><kbd>/</kbd></label>
      <?php if ($allSvc): usort($allSvc, function ($x, $y) use ($svcCount) { return ($svcCount[$y] ?? 0) <=> ($svcCount[$x] ?? 0) ?: strcmp($x, $y); }); ?>
      <div class="relative" id="vd-ms"><button type="button" class="btn-ghost" id="vd-ms-btn" aria-haspopup="true" aria-expanded="false" aria-controls="vd-ms-pop"><?= ui_icon('filter', 'w-4 h-4') ?><span><?= e($kind ? t('الموردون') : t('الخدمات والمنتجات')) ?></span><span id="vd-ms-n" class="mk-pill bg-brand-600 text-white hidden"></span><?= ui_icon('chevron-down', 'w-3.5 h-3.5') ?></button>
        <div id="vd-ms-pop" class="vd-ms-pop hidden">
          <label class="vd-ms-q"><?= ui_icon('search', 'w-4 h-4') ?><input type="search" placeholder="<?= e($kind ? t('ابحث في الموردين…') : t('ابحث في الخدمات…')) ?>" dir="auto"></label>
          <div class="vd-ms-list"><?php foreach ($allSvc as $sv): ?><label data-t="<?= e(mb_strtolower($sv)) ?>"><input type="checkbox" value="<?= e(mb_strtolower($sv)) ?>"><span><?= e($sv) ?></span><b><?= (int)($svcCount[$sv] ?? 0) ?></b></label><?php endforeach; ?></div>
          <div class="vd-ms-foot"><button type="button" data-ms-clear><?= e(t('مسح')) ?></button><button type="button" class="btn-primary !py-1.5 !text-xs" data-ms-done><?= e(t('تم')) ?></button></div>
        </div></div>
      <?php endif; ?>
      <button type="button" class="btn-ghost vd-fbtn" id="vd-fbtn" aria-expanded="false"><?= ui_icon('filter', 'w-4 h-4') ?><span><?= e(t('تصفية')) ?></span><b id="vd-fbtn-n" hidden></b></button>
      <label class="vd-fsel" hidden><select id="vd-f-reach" aria-label="<?= e(t('وسيلة التواصل')) ?>"><option value=""><?= e(t('كل وسائل التواصل')) ?></option><option value="em"><?= e(t('لها بريد')) ?></option><option value="ph"><?= e(t('لها رقم')) ?></option><option value="no"><?= e(t('بلا بريد ولا رقم')) ?></option></select></label>
      <?php if (count($ctry) > 1): ?><label class="vd-fsel"><select id="vd-f-co" aria-label="<?= e(t('الدولة')) ?>"><option value=""><?= e(t('كل الدول')) ?></option><?php foreach ($ctry as $cn => $cc): ?><option value="<?= e(mb_strtolower((string)$cn)) ?>"><?= e(isset(countries()[$cn]) ? vendors_country_name($cn) : $cn) ?> (<?= $cc ?>)</option><?php endforeach; ?></select></label><?php endif; ?>
      <button type="button" class="btn-ghost vu-f" id="vu-f" aria-haspopup="dialog" aria-expanded="false"><?= ui_icon('filter', 'w-4 h-4') ?><span><?= e(t('تصفية أكثر')) ?></span></button>
      <span class="text-xs text-ink-500 tabular-nums vd-shown"><?= e(t('المعروض')) ?> <span data-mk-shown></span></span>
      <span class="ms-auto"></span>
      <div class="vd-view" role="group" aria-label="<?= e(t('طريقة العرض')) ?>"><button type="button" class="on" data-view="table" aria-pressed="true" title="<?= e(t('جدول')) ?>" aria-label="<?= e(t('جدول')) ?>"><?= ui_icon('list', 'w-4 h-4') ?></button><button type="button" data-view="cards" aria-pressed="false" title="<?= e(t('بطاقات')) ?>" aria-label="<?= e(t('بطاقات')) ?>"><?= ui_icon('grid', 'w-4 h-4') ?></button><button type="button" data-view="board" aria-pressed="false" title="<?= e(t('لوحة الحالات')) ?>" aria-label="<?= e(t('لوحة الحالات')) ?>"><?= ui_icon('layers', 'w-4 h-4') ?></button></div>
      <button type="button" class="btn-ghost vu-o" id="vu-o" aria-haspopup="dialog" aria-expanded="false" title="<?= e(t('شكل القائمة')) ?>" aria-label="<?= e(t('شكل القائمة')) ?>"><?= ui_icon('sliders', 'w-4 h-4') ?></button>
      <?php if ($canEdit): ?><button type="button" id="vd-new" class="btn-primary"><?= ui_icon('plus', 'w-4 h-4') ?><span><?= e($kind ? t('موزّع جديد') : ($allV ? t('شركة جديدة') : t('مورد جديد'))) ?></span></button><button type="button" id="vd-card" class="btn-ghost" title="<?= e(t('بطاقات العمل')) ?>" aria-label="<?= e(t('بطاقات العمل')) ?>"><?= ui_icon('camera', 'w-4 h-4') ?></button><?php endif; ?>
    </div>

    <div class="vu-chips" id="vu-chips" hidden></div>
    <div class="vu-board" id="vu-board" hidden></div>
    <div class="mk-table">
      <div class="mk-head <?= $cols ?>"><input type="checkbox" data-mk-all aria-label="<?= e(t('تحديد الكل')) ?>">
        <span data-mk-sort="name"><?= e(t('الشركة')) ?></span><span<?= $kind ? ' data-mk-sort="of"' : '' ?>><?= e($kind ? t('يوزّع لـ') : t('الخدمات والمنتجات')) ?></span><span data-mk-sort="loc"><?= e(t('الدولة والمدينة')) ?></span>
        <span data-mk-sort="ppl"><?= e(t('الأشخاص')) ?></span><span data-mk-sort="rfq"><?= e(t('التسعير')) ?></span><span data-mk-sort="last"><?= e(t('آخر تعامل')) ?></span><span data-mk-sort="st"><?= e(t('الحالة')) ?></span><span></span></div>
      <div data-mk-body<?= $rows ? ' data-remote' : '' ?>>
      <?php $vRows = array_slice(vendors_pick($rows, $rq, []), 0, 50); $gr = ''; $gn = []; include __DIR__ . '/../views/vendor_rows.php'; // البقية من الخادم مع التمرير، والبحث والتصفية والترتيب عليه ?>
      </div>
      <div data-mk-empty class="<?= $rows ? 'hidden ' : '' ?>ds-state">
        <span class="ds-state-ico"><?= ui_icon('users', 'w-7 h-7') ?></span>
        <b class="ds-state-title"><?= e($rows ? ($kind ? t('لا يوجد موزعون بهذه الفلاتر.') : t('لا يوجد موردون بهذه الفلاتر.')) : ($kind ? t('أضف أول موزّع') : ($allV ? t('أضف أول شركة') : t('أضف أول مورد')))) ?></b>
        <?php if (!$rows && $kind): ?><small class="ds-state-text"><?= e(t('سجّل الموزّع مرة واحدة، ثم اربطه بكل الموردين الذين يوزّع لهم. ويمكنك أيضًا إضافته من داخل نافذة أي مورد.')) ?></small>
          <?php if ($canEdit): ?><button type="button" class="btn-primary mt-2" data-vd-new><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('موزّع جديد')) ?></button><?php endif; ?>
        <?php elseif (!$rows && !$nAll && $canEdit): ?><ol class="vd-st3">
          <li class="<?= $kbSvc ? 'done' : '' ?>"><b><?= e(t('1. خدماتك ومنتجاتك')) ?></b><?= e($kbSvc ? t('جاهزة في قاعدة المعرفة: %s', count($kbSvc)) : t('أضفها في قاعدة المعرفة لتربط كل مورد بما يوفّره.')) ?><?php if (!$kbSvc && can('knowledge.view')): ?><a class="btn-ghost" href="<?= e(url('knowledge')) ?>"><?= e(t('قاعدة المعرفة')) ?></a><?php endif; ?></li>
          <li><b><?= e(t('2. أول مورد')) ?></b><?= e($canManage ? t('أضفه يدويًا، أو ارفع كل شركاتك من ملف Excel.') : t('أضف الشركة وأشخاص التواصل فيها.')) ?><button type="button" class="btn-primary" data-vd-new><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('شركة جديدة')) ?></button><?php if ($canManage): ?><button type="button" class="btn-ghost" data-st-xl><?= e(t('استيراد من Excel')) ?></button><?php endif; ?></li>
          <li><b><?= e(t('3. أول طلب تسعير')) ?></b><?= e(t('ارفع ملف الطلب أو اكتب بنوده، وأرسله إلى الموردين المناسبين وقارن عروضهم.')) ?></li></ol>
        <?php elseif (!$rows): ?><small class="ds-state-text"><?= e($kbSvc ? t('سجّل الشركات التي توفّر خدماتك ومنتجاتك، وأضف لكل شركة أكثر من شخص للتواصل.') : t('أضف خدماتك ومنتجاتك في قاعدة المعرفة أولًا، لتربط كل مورد بما يوفّره.')) ?></small>
          <?php if ($canEdit): ?><button type="button" class="btn-primary mt-2" data-vd-new><?= ui_icon('plus', 'w-4 h-4') ?><?= e($allV ? t('شركة جديدة') : t('مورد جديد')) ?></button><?php endif; ?><?php endif; ?>
      </div>
    </div>

    <div class="mk-bar" data-mk-bar>
      <span class="text-sm"><b data-mk-nsel>0</b> <?= e(t('محدد')) ?></span>
      <button type="button" data-mk-selall class="mk-selall hidden" data-t-all="<?= e(t('تحديد كل النتائج (%s)')) ?>" data-t-on="<?= e(t('كل النتائج محددة (%s)، إلغاء التحديد')) ?>"></button>
      <?php if ($canEdit || $canRfq): ?><select id="vd-bk-b" class="vd-bk-sel" aria-label="<?= e(t('إجراء على الشركات المحددة')) ?>"><option value=""><?= e(t('إجراء…')) ?></option><?php if ($canEdit): ?><option value="status"><?= e(t('تغيير الحالة')) ?></option><option value="svc"><?= e(t('إضافة خدمة')) ?></option><option value="link"><?= e(t('ربط بمورد')) ?></option><option value="tag"><?= e(t('الوسوم')) ?></option><?php endif; ?><?php if ($canRfq): ?><option value="rfq"><?= e(t('طلب تسعير للمحددة')) ?></option><?php endif; ?></select><?php endif; ?>
      <button type="button" id="vd-cmp"><?= ui_icon('layers', 'w-4 h-4 inline') ?> <?= e(t('مقارنة')) ?></button>
      <?php if ($canManage): ?><button type="button" id="vd-share"><?= ui_icon('share', 'w-4 h-4 inline') ?> <?= e(t('مشاركة')) ?></button><?php endif; ?>
      <?php if ($canManage): ?><button type="button" id="vd-csv"><?= ui_icon('download', 'w-4 h-4 inline') ?> CSV</button><?php endif; ?>
      <?php if ($canManage): ?><button type="button" id="vd-rm-sel"><?= ui_icon('trash', 'w-4 h-4 inline') ?> <?= e(t('حذف')) ?></button><?php endif; ?>
      <button type="button" data-mk-clear class="!px-2" title="<?= e(t('إلغاء التحديد')) ?>" aria-label="<?= e(t('إلغاء التحديد')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button>
    </div>
    </div>

    <dialog id="vd-rfq" class="rfq-dlg rfq-big" aria-labelledby="rfq-t">
      <div class="rfq-hd"><span class="rfq-ic"><?= ui_icon('file', 'w-5 h-5') ?></span><div class="min-w-0"><h2 id="rfq-t"><?= e(t('تسعير RFQ')) ?></h2><p><?= e(t('ارفع ملف طلب التسعير، ويستخرج الذكاء الاصطناعي بنوده ويرشّح الموردين المناسبين.')) ?></p></div><button type="button" class="rfq-x" data-rfq-close aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <?php $rfqAi = (bool)ai_connection(); ?>
      <div class="rfq-body rfq-upb" id="rfq-up"><div>
        <?php if (!$rfqAi): ?><div class="rfq-need"><b><?= e(t('قراءة الملف تحتاج ربط ذكاء اصطناعي')) ?></b><span><?= e(t('يمكنك إدخال البنود يدويًا الآن، أو ربط مزود ذكاء اصطناعي لقراءة الملفات تلقائيًا.')) ?></span><a class="btn-ghost" href="<?= e(url('connectors')) ?>"><?= e(t('اذهب إلى التكاملات')) ?></a></div><?php endif; ?>
        <label class="rfq-drop" id="rfq-drop" role="button" tabindex="0"<?= $rfqAi ? '' : ' style="display:none"' ?>><input type="file" id="rfq-file" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.png,.jpg,.jpeg" hidden><?= ui_icon('upload', 'w-7 h-7') ?><b><?= e(t('اسحب الملف إلى هنا أو اضغط للاختيار')) ?></b><span>PDF · Word · Excel · CSV · <?= e(t('صورة')) ?></span></label>
        <div class="rfq-chosen" id="rfq-chosen" hidden><?= ui_icon('file', 'w-5 h-5') ?><span id="rfq-fn"></span><button type="button" class="rfq-x" id="rfq-clear" aria-label="<?= e(t('إزالة')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button></div>
        </div><div class="rfq-how"<?= $rfqAi ? '' : ' style="display:none"' ?>><div><span>1</span><b><?= e(t('ارفع الملف')) ?></b><small><?= e(t('نقرأ بنوده وكمياته تلقائيًا')) ?></small></div><div><span>2</span><b><?= e(t('اختر الشركات')) ?></b><small><?= e(t('نرشّح لكل بند مورديه وموزّعيه')) ?></small></div><div><span>3</span><b><?= e(t('راجع وأرسل')) ?></b><small><?= e(t('رسالة مستقلة لكل شركة ببنودها')) ?></small></div></div>
        <p class="rfq-or"><?= $rfqAi ? e(t('لا يوجد ملف؟')) : '' ?> <button type="button" id="rfq-manual"<?= $rfqAi ? '' : ' class="rfq-man1"' ?>><?= e(t('أدخل البنود يدويًا')) ?></button></p>
      </div>
      <div class="rfq-body rfq-res" id="rfq-res" hidden></div>
      <div class="rfq-ft"><button type="button" class="btn-ghost" id="rfq-back" hidden><?= e(t('ملف آخر')) ?></button><button type="button" class="btn-ghost" data-rfq-close><?= e(t('إلغاء')) ?></button><button type="button" class="btn-primary"<?= $rfqAi ? '' : ' style="display:none"' ?> id="rfq-next" disabled><?= e(t('حلّل الملف')) ?></button></div>
    </dialog>
    <dialog id="vd-rfqh" class="rfq-dlg rfq-wide rfqh rfqh-xl rfq-big" aria-labelledby="rfqh-t">
      <div class="rfq-hd"><span class="rfq-ic"><?= ui_icon('clock', 'w-5 h-5') ?></span><div class="min-w-0"><h2 id="rfqh-t"><?= e(t('التسعيرات السابقة')) ?></h2><p id="rfqh-sub"><?= e(t('كل طلبات التسعير التي أُرسلت للموردين والموزعين، وحالة كل طلب.')) ?></p></div><button type="button" class="rfq-x" data-rfqh-close aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="rfq-body" id="rfqh-body"></div>
    </dialog>
    <?php if ($canEdit || $canRfq): ?><dialog id="vd-bk" class="rfq-dlg vd-bk" aria-labelledby="vd-bk-t"><div class="rfq-hd"><div class="min-w-0"><h2 id="vd-bk-t"></h2></div><button type="button" class="rfq-x" data-bk-x aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div><div class="rfq-body" id="vd-bk-c"></div><div class="rfq-ft"><button type="button" class="btn-ghost" data-bk-x><?= e(t('إلغاء')) ?></button><button type="button" class="btn-primary" id="vd-bk-go" disabled><?= e(t('تطبيق')) ?></button></div></dialog><?php endif; ?>
    <dialog id="vd-tr" class="rfq-dlg" aria-labelledby="vtr-t">
      <div class="rfq-hd"><span class="rfq-ic"><?= ui_icon('trash', 'w-5 h-5') ?></span><div class="min-w-0"><h2 id="vtr-t"><?= e(t('المحذوفات')) ?></h2><p><?= e((vendors_trash_auto() ? t('الشركات وطلبات التسعير المحذوفة خلال آخر 30 يومًا. بعدها تُمسح نهائيًا مع ملفاتها.') : t('الشركات وطلبات التسعير المحذوفة. يمكنك استعادة أي منها.'))) ?></p></div><button type="button" class="rfq-x" data-tr-close aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="rfq-body"><ul class="cs-trash !max-h-none" id="vtr-l"></ul><button type="button" class="link text-xs mt-2" id="vtr-more" hidden><?= e(t('عرض المزيد')) ?></button></div>
    </dialog>
    <?php if ($canManage): ?>
    <dialog id="vd-xl" class="rfq-dlg rfq-wide xl-dlg" aria-labelledby="xl-t">
      <div class="rfq-hd"><span class="rfq-ic"><?= ui_icon('grid', 'w-5 h-5') ?></span><div class="min-w-0"><h2 id="xl-t"><?= e(t('تصدير واستيراد Excel')) ?></h2><p><?= e(t('نزّل الشركات وأشخاصها في ملف واحد، عدّله أو أضف إليه، ثم ارفعه ليتحدّث النظام دون تكرار.')) ?></p></div><button type="button" class="rfq-x" data-xl-close aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <ol class="rfq-steps" id="xl-steps"><li class="on"><span>1</span><b><?= e(t('الملف')) ?></b></li><li><span>2</span><b><?= e(t('مراجعة التغييرات')) ?></b></li><li><span>3</span><b><?= e(t('تم الحفظ')) ?></b></li></ol>
      <div class="rfq-body" id="xl-a">
        <div class="xl-two">
          <section class="xl-card">
            <span class="xl-ic"><?= ui_icon('download', 'w-5 h-5') ?></span>
            <h3><?= e(t('التصدير')) ?></h3>
            <p><?= e(t('ملف واحد فيه الشركات والأشخاص وروابط المورد بالموزّع وقائمة الخدمات، ولكل شركة وشخص كود ثابت.')) ?></p>
            <ul class="xl-meta"><li><b><?= (int)$xlN[0] ?></b><?= e(t('الشركات')) ?></li><li><b><?= (int)$xlN[1] ?></b><?= e(t('الأشخاص')) ?></li><li><b><?= (int)$xlN[2] ?></b><?= e(t('روابط التوزيع')) ?></li></ul>
            <a class="btn-primary" id="xl-dl" href="<?= e(url('vendors', ['xl' => 'export'])) ?>"><?= ui_icon('download', 'w-4 h-4') ?><?= e(t('تنزيل ملف Excel')) ?></a>
          </section>
          <section class="xl-card">
            <span class="xl-ic"><?= ui_icon('upload', 'w-5 h-5') ?></span>
            <h3><?= e(t('الاستيراد')) ?></h3>
            <p><?= e(t('ارفع الملف بعد تعديله. نقارنه بما في النظام ونعرض عليك كل تغيير قبل حفظه.')) ?></p>
            <label class="rfq-drop xl-drop" id="xl-drop" tabindex="0"><input type="file" id="xl-file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" hidden><?= ui_icon('upload', 'w-6 h-6') ?><b><?= e(t('اسحب الملف إلى هنا أو اضغط للاختيار')) ?></b><span dir="ltr">Excel (.xlsx)</span></label>
          </section>
        </div>
        <ul class="xl-rules">
          <li><?= ui_icon('key', 'w-4 h-4') ?><span><?= e(t('الكود هو المرجع الذي نطابق به: لا تغيّره، واترك كود الصف الجديد فارغًا.')) ?></span></li>
          <li><?= ui_icon('pencil', 'w-4 h-4') ?><span><?= e(t('الخانة الفارغة تُبقي القيمة الحالية، ولمسح قيمة اكتب علامة - في خانتها.')) ?></span></li>
          <li><?= ui_icon('lock', 'w-4 h-4') ?><span><?= e(t('حذف صف من الملف لا يحذف شيئًا من النظام.')) ?></span></li>
          <li><?= ui_icon('eye', 'w-4 h-4') ?><span><?= e(t('لا يُحفظ شيء قبل أن تراجع التغييرات وتؤكّدها.')) ?></span></li>
        </ul>
      </div>
      <div class="rfq-body xl-b" id="xl-b" hidden></div>
      <div class="rfq-ft"><button type="button" class="btn-ghost" id="xl-back" hidden><?= e(t('ملف آخر')) ?></button><button type="button" class="btn-ghost" data-xl-close id="xl-cancel"><?= e(t('إغلاق')) ?></button><button type="button" class="btn-primary" id="xl-go" hidden></button></div>
    </dialog>
    <?php endif; ?>
    <?php $star = function (int $i) { return lang() === 'en' ? $i . ' star' . ($i === 1 ? '' : 's') : ($i === 1 ? 'نجمة واحدة' : ($i === 2 ? 'نجمتان' : $i . ' نجوم')); }; ?>
    <dialog id="vd-dlg" class="mk-dlg vd-drawer" aria-labelledby="vd-t">
      <div class="mk-dlg-head"><span class="vd-nav" id="vd-nav"><button type="button" data-nav="-1" title="<?= e(t('السابق')) ?> (Alt ↑)" aria-label="<?= e(t('السابق')) ?>"><?= ui_icon('chevron-down', 'w-4 h-4 rotate-180') ?></button><button type="button" data-nav="1" title="<?= e(t('التالي')) ?> (Alt ↓)" aria-label="<?= e(t('التالي')) ?>"><?= ui_icon('chevron-down', 'w-4 h-4') ?></button><small id="vd-pos"></small></span><span id="vd-av" class="mk-av !w-12 !h-12 !text-lg"></span><div class="flex-1 min-w-0"><b id="vd-t" tabindex="-1" class="outline-none block text-lg text-ink-900 truncate"></b><span id="vd-sub" class="text-sm text-ink-500"></span></div>
        <button type="button" id="vd-cplink" hidden class="p-2 -m-1 rounded-xl text-ink-500 hover:text-ink-900 hover:bg-ink-100" title="<?= e(t('نسخ الرابط')) ?>" aria-label="<?= e(t('نسخ رابط الشركة')) ?>"><?= ui_icon('link', 'w-5 h-5') ?></button><button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="vd-kp" id="vd-kp" hidden></div>
      <div class="p-5 space-y-5">
        <nav class="vd-tabs" id="vd-tabs" role="tablist" aria-label="<?= e(t('أقسام الشركة')) ?>"><button type="button" role="tab" aria-selected="true" class="on" id="vd-tb-info" aria-controls="vd-p-info" data-tab="info"><?= ui_icon('building', 'w-4 h-4') ?><?= e(t('بيانات الشركة')) ?></button><button type="button" role="tab" aria-selected="false" id="vd-tb-ppl" aria-controls="vd-p-ppl" data-tab="ppl" disabled><?= ui_icon('users', 'w-4 h-4') ?><?= e(t('الأشخاص')) ?> <b id="vd-ppl-n"></b></button><button type="button" role="tab" aria-selected="false" id="vd-tb-dist" aria-controls="vd-p-dist" data-tab="dist" disabled><?= ui_icon('layers', 'w-4 h-4') ?><span class="vd-tl"><?= e(t('الموزعون')) ?></span> <b id="vd-dist-n"></b></button><button type="button" role="tab" aria-selected="false" id="vd-tb-of" aria-controls="vd-p-dist" data-tab="of" disabled><?= ui_icon('building', 'w-4 h-4') ?><span><?= e(t('الموردون')) ?></span> <b id="vd-of-n"></b></button><button type="button" role="tab" aria-selected="false" id="vd-tb-rfq" aria-controls="vd-p-rfq" data-tab="rfq" disabled><?= ui_icon('file', 'w-4 h-4') ?><span><?= e(t('التسعير')) ?></span> <b id="vd-rfq-n"></b></button><button type="button" id="vd-tord" aria-haspopup="dialog" title="<?= e(t('ترتيب الأقسام')) ?>" aria-label="<?= e(t('ترتيب الأقسام')) ?>"><?= ui_icon('sliders', 'w-4 h-4') ?></button></nav>
        <div data-pane="info" id="vd-p-info" role="tabpanel" aria-labelledby="vd-tb-info">
        <form id="vd-f" class="vd-form" data-no-ajax>
          <input type="hidden" name="id">
          <div class="vd-cs"><div>
          <section class="vd-sec"><h4><?= ui_icon('building', 'w-4 h-4') ?><?= e(t('الهوية والتواصل')) ?></h4>
          <div class="grid sm:grid-cols-2 gap-3">
            <label class="pr-fl"><input name="name" maxlength="190" placeholder=" " dir="auto"><span><?= e(t('اسم الشركة')) ?></span></label>
            <label class="pr-fl"><input name="domain" maxlength="190" placeholder=" " dir="ltr" inputmode="url"><span><?= e(t('دومين الشركة')) ?></span></label>
            <p class="sm:col-span-2 -mt-1 text-[11px] text-ink-500"><?= e(t('يجب إدخال اسم الشركة أو دومينها على الأقل.')) ?></p>
            <label class="pr-fl"><input name="email" type="email" maxlength="190" placeholder=" " dir="ltr"><span><?= e(t('إيميل الشركة')) ?></span></label>
            <label class="pr-fl"><input name="phone" maxlength="40" placeholder=" " dir="ltr" inputmode="tel"><span><?= e(t('رقم جوال الشركة')) ?></span></label>
            <label class="pr-fl"><input name="country" maxlength="80" placeholder=" " dir="auto"><span><?= e(t('الدولة')) ?></span></label>
            <label class="pr-fl"><input name="city" maxlength="80" placeholder=" " dir="auto"><span><?= e(t('المدينة')) ?></span></label>
          </div></section>
          <section class="vd-sec"><h4><?= ui_icon('layers', 'w-4 h-4') ?><?= e(t('الخدمات والمنتجات')) ?></h4>
          <div><p class="vd-lbl"><?= e(t('ماذا يوفّر من خدماتك ومنتجاتك؟')) ?></p>
            <div class="relative" id="vd-pk">
              <div class="vd-pk-box" id="vd-pk-box" tabindex="0" role="button" aria-haspopup="true" aria-expanded="false" aria-label="<?= e(t('اختر الخدمات والمنتجات…')) ?>"><span id="vd-pick" class="vd-pk-sel"></span><span class="vd-pk-ph"><?= e(t('اختر الخدمات والمنتجات…')) ?></span><?= ui_icon('chevron-down', 'w-4 h-4 text-ink-400 shrink-0') ?></div>
              <div id="vd-pk-pop" class="vd-ms-pop hidden !w-full">
                <label class="vd-ms-q"><?= ui_icon('search', 'w-4 h-4') ?><input id="vd-svc-new" type="search" placeholder="<?= e(t('ابحث، أو اكتب خدمة جديدة واضغط Enter…')) ?>" dir="auto"></label>
                <div class="vd-ms-list" id="vd-pk-list"></div>
                <button type="button" id="vd-svc-add" class="vd-pk-add hidden"></button>
              </div></div><div class="vd-via" id="vd-via" hidden></div></div></section>
          </div><div>
          <section class="vd-sec vb" id="vd-brief" aria-labelledby="vb-t" hidden><h4 id="vb-t"><?= ui_icon('building', 'w-4 h-4') ?><?= e(t('نبذة عن الشركة')) ?><span class="vb-tb"><?php if ($canEdit): ?><button type="button" class="vb-bt" id="vb-ed"><?= ui_icon('pencil', 'w-4 h-4') ?><?= e(t('تعديل')) ?></button><?php if (can('ai.use')): ?><button type="button" class="vb-bt ai" id="vb-ai" title="<?= e(t('يبحث في الويب ويكتب نبذة بمصادرها. يستهلك من رصيد الذكاء الاصطناعي.')) ?>">AI</button><?php endif; ?><?php endif; ?><button type="button" id="vb-re" hidden title="<?= e(t('قراءة الموقع من جديد')) ?>" aria-label="<?= e(t('قراءة الموقع من جديد')) ?>"><?= ui_icon('refresh', 'w-4 h-4') ?></button></span></h4><div id="vb-b" aria-live="polite"></div></section>
          <section class="vd-sec"><h4><?= ui_icon('star', 'w-4 h-4') ?><?= e(t('التقييم والملاحظات')) ?></h4>
          <div>
            <div><p class="vd-lbl"><?= e(t('الحالة')) ?></p><div class="vd-seg"><?php foreach ($stl as $k => $x): ?><label><input type="radio" name="status" value="<?= e($k) ?>"<?= $k === 'potential' ? ' checked' : '' ?>><span><?= e($x[0]) ?></span></label><?php endforeach; ?></div></div>
            <input type="hidden" name="rating" value="0"><div id="vd-rt" class="vd-rtb" hidden></div>
          </div>
          <label class="pr-fl block w-full"><textarea name="notes" rows="3" maxlength="4000" class="w-full" placeholder=" " dir="auto"></textarea><span><?= e(t('ملاحظات (الأسعار، المدة، الجودة…)')) ?></span></label>
          </section>
          </div></div>
          <p class="vd-meta" id="vd-meta"></p>
        </form>
        <div id="vd-p-over"></div>
        <details class="vd-act" id="vd-act"><summary><?= ui_icon('clock', 'w-4 h-4') ?><span><?= e(t('سجل النشاط')) ?></span><?= ui_icon('chevron-down', 'w-4 h-4') ?></summary><div id="vd-act-l" aria-live="polite"></div></details>
          <div class="vd-foot"><button form="vd-f" class="btn-primary" title="Ctrl+S"><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('حفظ')) ?></button><span class="vd-dirty" id="vd-dirty" role="status" hidden><?= e(t('تغييرات غير محفوظة')) ?></span><button type="button" id="vd-del" class="ms-auto text-xs text-ink-400 hover:text-red-600 hidden"><?= e(t('حذف الشركة')) ?></button></div>
        </div>
        <div data-pane="ppl" id="vd-p-ppl" role="tabpanel" aria-labelledby="vd-tb-ppl" class="hidden"><div class="vd-psum" id="vd-psum"></div><div id="vd-ppl" class="space-y-2"></div><div id="vd-ppl-add"></div></div>
        <div data-pane="rfq" id="vd-p-rfq" role="tabpanel" aria-labelledby="vd-tb-rfq" class="hidden"><div id="vd-rfqp"></div></div>
        <div data-pane="dist" id="vd-p-dist" role="tabpanel" aria-labelledby="vd-tb-dist" class="hidden">
          <div class="vd-dmode" id="vd-dmode" hidden><button type="button" data-dm="dist" class="on"></button><button type="button" data-dm="of"></button></div>
          <p class="text-xs text-ink-500 mb-3" id="vd-dist-hint"><?= e(t('الشركات التي توزّع منتجات هذا المورد. الموزّع الواحد يمكن ربطه بأكثر من مورد.')) ?></p>
          <div class="vd-link" id="vd-link"><?= ui_icon('search', 'w-4 h-4') ?><input type="search" id="vd-link-q" autocomplete="off" placeholder="<?= e(t('أضف موزّعًا موجودًا أو جديدًا: اكتب الاسم أو الدومين…')) ?>" dir="auto"><div class="vd-link-r" id="vd-link-r" hidden></div></div>
          <details class="vd-dadd" id="vd-dadd"><summary><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('أضف موزّعًا')) ?></summary>
            <form id="vd-df" class="grid sm:grid-cols-2 gap-2 mt-3" data-no-ajax><input type="hidden" name="id">
              <label class="pr-fl"><input name="name" maxlength="190" placeholder=" " dir="auto"><span><?= e(t('اسم الشركة')) ?></span></label><label class="pr-fl"><input name="domain" maxlength="190" placeholder=" " dir="ltr" inputmode="url"><span><?= e(t('دومين الشركة')) ?></span></label>
              <label class="pr-fl"><input name="email" maxlength="190" placeholder=" " type="email" dir="ltr"><span><?= e(t('إيميل الشركة')) ?></span></label><label class="pr-fl"><input name="phone" maxlength="40" placeholder=" " dir="ltr" inputmode="tel"><span><?= e(t('رقم جوال الشركة')) ?></span></label>
              <label class="pr-fl"><input name="country" maxlength="80" placeholder=" " dir="auto"><span><?= e(t('الدولة')) ?></span></label><label class="pr-fl"><input name="city" maxlength="80" placeholder=" " dir="auto"><span><?= e(t('المدينة')) ?></span></label>
              <div class="sm:col-span-2 flex flex-wrap items-center gap-3"><span class="text-xs font-bold text-ink-600"><?= e(t('الحالة')) ?></span>
                <div class="vd-dst"><?php foreach (vendors_st_names() as $k => $lb): ?><label><input type="radio" name="status" value="<?= $k ?>"<?= $k === 'potential' ? ' checked' : '' ?>><span><?= e($lb) ?></span></label><?php endforeach; ?></div>
              </div>
              <label class="vd-dnote sm:col-span-2"><span><?= e(t('ملاحظات (الأسعار، المدة، الجودة…)')) ?></span><textarea name="notes" rows="2" maxlength="3000" class="input !mt-1 text-sm" dir="auto"></textarea></label>
              <div class="sm:col-span-2 flex gap-2"><button class="btn-primary flex-1 !py-2 text-sm"><?= e(t('حفظ الموزّع')) ?></button><button type="button" class="btn-ghost !py-2 text-sm" data-pcancel><?= e(t('إلغاء')) ?></button></div></form></details>
          <div id="vd-dist" class="space-y-3 mt-4"></div>
        </div>
      </div>
    </dialog>
    <?php $vd = ['kbS' => (object)$kbSec, 'kbM' => vb_kb_can(), 'url' => url('vendors'), 'csrf' => csrf_token(), 'uid' => (int)$me, 'R' => array_combine(["قاعدة المعرفة", "أضفه من قاعدة المعرفة ليظهر في أعلى كل رسالة.", "لا يوجد شعار في ملف الشركة", "من ملف الشركة في قاعدة المعرفة", "شعار الشركة في أعلى كل رسالة", "عدّلتَها", "هذا آخر بند في الرسالة. حذفه يستبعد هذه الشركة من الإرسال. هل تتابع؟", "أضف بندًا لهذه الرسالة", "البنود في هذه الرسالة", "احفظ البند الذي تعدّله أولًا.", "اكتب عنوان الطلب أولًا.", "ابدأ من جديد", "آخر موعد للعروض","أضف بندًا","أضف شركة","إلغاء","ابحث باسم الشركة أو الدومين","الموعد في الملف","تعديل","حذف","حذف هذا البند من الطلب؟","حفظ","سيُلغى التحليل الحالي وما عدّلته. هل تبدأ من جديد؟","عنوان الطلب","لا توجد شركة بهذا الاسم. أضفها من «شركة جديدة» أولًا.","لا يوجد مورد مسجّل لهذا البند بعد. أضف شركة بالبحث.","مثال: Cisco Catalyst 9300 48-port","مثال: توريد أجهزة شبكات","مضافة","معاينة كما تصل", "طلب التسعير", "أفضل عرض","أقرب موعد","أقل سعر","إلغاء الترسية","اعتذر","الأحدث أولًا","الأقدم أولًا","التاريخ","التالي","الردود","الرسائل المرسلة","السابق","السعر","الطلب","العملة","الفائز","الكل","المرسل","الملف","الملف الأصلي","اليوم","امسح البحث والتصفية","تسعير RFQ","تصدير CSV","تعذّر الحفظ","تفاصيل الطلب ومقارنة العروض","حُذف الطلب","حُفظت الحالة","ردّ بعرض","ردّت","رسا على","ترسية","سجّل ردّ كل شركة وسعرها، ثم اختر العرض الفائز.","فات الموعد","كل الطلبات","إجراءات","العروض","لم يردّ","مدة التوريد","مفتوحة","مقارنة العروض","نسبة الترسية","نسبة الردود", "نقرأ الملف…","نقرأ النص من الصور…","إغلاق", "اختر لكل بند الشركات التي سيصلها الطلب.","راجع رسالة كل شركة قبل الإرسال.","نرسل لكل شركة رسالتها المستقلة.","رفع الملف","البنود والشركات","مراجعة الرسائل","الإرسال","التالي: مراجعة الرسائل","دون شركة","مختارة","لم تُختر شركة","الشركات المختارة","تفاصيل الطلب","تظهر هنا الشركات التي تختارها، وما سيُطلب من كل منها.","إزالة من الطلب","اختر الكل","إلغاء الاختيار","المستلم","عنوان الرسالة","غير مربوط","اربطه","رسالة جاهزة","بلا إيميل ولن تُرسل","تعذّر الإرسال","تعذّر الاتصال، أعد المحاولة.","لم تُرسل أي رسالة","أعد إرسال ما تعذّر", "التسعيرات السابقة","بانتظار الردود","وصلت عروض","تمت الترسية","لم تُرسَ","مغلق","كل الحالات","ابحث بعنوان الطلب أو العميل أو الشركة","لا توجد تسعيرات سابقة بعد","أرسل أول طلب تسعير من زر «تسعير RFQ»، وسيظهر هنا.","لا توجد نتائج مطابقة","بند","شركة","أُرسل","لم يُرسل","العميل","آخر موعد","أرسله","نزّل الملف الأصلي","ملاحظات","اكتب ملاحظاتك عن العروض والأسعار…","حذف الطلب","هل تحذف هذا الطلب؟ يمكنك استعادته من «المحذوفات».","رجوع","البنود","الشركات","الكمية","المواصفات","بإيميل الشركة","بإيميلي الشخصي","المرفقات","حُفظ","الحالة","عرض في التسعيرات السابقة","طلب بدون عنوان","تعذّر التحميل.","طلبات","أرسل إلى","المرسِل","حاول مرة أخرى", "آخر موعد", "أرسل الرسائل", "أضف مرفقًا للجميع", "أو إيميلك من «حسابي»", "أُرسل", "أُرسلت", "إلى", "إيميل الشركة", "إيميلي الشخصي", "بريد مشترك", "اختر لكل بند الشركات التي سيصلها الطلب. كل شركة تصلها رسالة مستقلة بالبنود المطلوبة منها فقط.", "اربط إيميل الشركة من التكاملات", "استخدم النص العام", "الإرسال من", "البند", "التالي: معاينة الرسائل", "السادة الكرام في", "العنوان", "الكمية", "المرفقات", "النص الختامي", "بلا إيميل", "بلا مورد", "بند", "تحية طيبة، وبعد،", "تعذّر تحليل الملف.", "تعذّر رفع الملف.", "حدثت مشكلة.", "رجوع", "رسالة", "رسالة لكل شركة", "صياغة بالذكاء الاصطناعي", "طلب جديد", "طلب عرض سعر RFQ", "عرض كل الشركات", "فتح", "قد يستغرق ذلك حتى دقيقة.", "كل شركة تصلها رسالة مستقلة بالبنود المطلوبة منها فقط. يمكنك تعديل أي رسالة أو مرفقاتها أو نصها الختامي.", "لا يوجد إيميل", "لا يوجد إيميل مربوط للإرسال.", "لا يوجد مورد مسجّل لهذا البند بعد", "للجميع", "لم يُرسل", "مذكور في الملف", "مرفق لهذه الشركة فقط", "مرفقات لكل الرسائل", "مع خالص الشكر،", "ملف آخر", "مورد مرشّح", "موزّع", "نأمل استلام العرض قبل:", "نجهّز الرسائل…", "نحلّل الملف ونطابق بنوده مع مورديك…", "نرجو تزويدنا بعرض سعر للبنود الموضحة في الجدول أدناه وفي الملفات المرفقة، متضمنًا سعر الوحدة، ومدة التوريد، والضمان، ومدة صلاحية العرض.", "نرسل الرسائل…", "نرفع…", "نص الرسالة", "نص يُضاف في آخر كل الرسائل", "نصيغ…", "قد يستغرق ذلك دقيقة أو أكثر للملفات الكبيرة، أبقِ النافذة مفتوحة.", "حجم الملف أكبر من المسموح على الخادم.", "تعذّر الاتصال بالخادم مؤقتًا. أعد المحاولة بعد قليل.", "انتهت جلستك، سجّل الدخول مرة أخرى للمتابعة.","بعض الملفات المرفقة لم تعد متاحة فأُزيلت:","نفتح المسودة…","هل تحذف هذه المسودة؟ يمكنك استعادتها من «المحذوفات».","يُحلَّل الملف…","احذف","احذف المسودة","حُذفت المسودة.","يُحفظ هذا الطلب مسودة في «التسعيرات السابقة» لتكمله متى شئت. هل تبدأ طلبًا جديدًا؟","أكمل","تعذّر التحليل","وقف عند","أدخل البنود يدويًا لتكمل الطلب.","مسودات","مسودة","أقسام وعناوين في الملف","موردون من سجلّك مذكورون بالاسم:","نحلّل طلب التسعير","كلمة","مراجعة البنود واختيار الشركات","قراءة سريعة لمحتوى الملف","لم يُذكر أيّ من مورديك بالاسم، وسنرشّحهم حسب الخدمات.","حرف","تواريخ في الملف (قد يكون بينها آخر موعد):","خدمات من قاعدة المعرفة وردت في الملف:","أرسلنا الملف لعدة نماذج في الوقت نفسه، ونأخذ أول إجابة صحيحة. يمكنك إغلاق النافذة، والنتيجة تُحفظ مسودة في «التسعيرات السابقة».","رُفع الملف","قرأنا الملف","نقرأ نص الملف…","الذكاء الاصطناعي يستخرج البنود ويرشّح الموردين لكل بند…","أعد تحليل الملف","سيحلّ التحليل الجديد محل البنود التي أدخلتها. هل تتابع؟","أعد التحليل","أعد تحليل الملف، أو أدخل البنود يدويًا.","لم تُستخرج بنود من هذا الملف بعد. أعد تحليل الملف، أو أدخل البنود يدويًا.","أبيض","أبيض بالكامل","أبيض وأسود","أرسل الرسائل بدون شعار","أسود","أسود بالكامل","إخفاء","إزالة الشعار المرفوع","إزالة لون الخلفية من صورة الشعار","ارفع شعارًا","ارفع شعارًا آخر","ارفع شعارًا ليظهر في أعلى كل رسالة.","اعتمده لكل الطلبات القادمة","اعتُمد للطلبات القادمة","الأبيض يصبح أسود","الأسود يصبح أبيض","الأصلي","التأثير","الحجم","الخلفية خلف الشعار","الرجوع لشعار ملف الشركة","الرسائل ستُرسل بدون شعار.","بدون شعار","تعديل الشعار","تعذّر حفظ الشعار. جرّب صورة أخرى.","تعذّر قراءة الصورة. جرّب PNG أو JPG.","شعار مرفوع لهذه الرسائل","شفاف","صغير","عكس كل الألوان","كبير","لون آخر","متوسط","أضف التخصص إلى الشركة","اختر أي شركة، أو ابحث بالاسم أو الدومين أو التخصص","اختيرت للبند، لكنها غير مسجّلة بتخصصه. لو أضفت التخصص إليها، سنرشّحها تلقائيًا في الطلبات القادمة.","خارج التخصص","لا، أكمل دون إضافة","نعم، أضف التخصص","هل تضيف التخصص إلى الشركة؟","أضف تخصصًا آخر…","اختر التخصص","اختر التخصص أو ابحث عنه…","اختر تخصص البند لنعرض الشركات التي تقدّمه، أو أضف شركة بالبحث.","التخصص","بعد الحفظ نعرض الشركات التي تقدّم هذا التخصص لتختار منها.","لا توجد شركة مسجّلة بهذا التخصص بعد. أضف أي شركة بالبحث.","لا يوجد تخصص بهذا الاسم في قاعدة المعرفة.","نبحث عن الشركات التي تقدّم هذا التخصص…","نحمّل التخصصات…","جزء من شعارك أبيض، ولن يظهر على خلفية الرسالة البيضاء.","اجعل الأبيض أسود","ضع خلفية سوداء"], array_map('t', ["قاعدة المعرفة", "أضفه من قاعدة المعرفة ليظهر في أعلى كل رسالة.", "لا يوجد شعار في ملف الشركة", "من ملف الشركة في قاعدة المعرفة", "شعار الشركة في أعلى كل رسالة", "عدّلتَها", "هذا آخر بند في الرسالة. حذفه يستبعد هذه الشركة من الإرسال. هل تتابع؟", "أضف بندًا لهذه الرسالة", "البنود في هذه الرسالة", "احفظ البند الذي تعدّله أولًا.", "اكتب عنوان الطلب أولًا.", "ابدأ من جديد", "آخر موعد للعروض","أضف بندًا","أضف شركة","إلغاء","ابحث باسم الشركة أو الدومين","الموعد في الملف","تعديل","حذف","حذف هذا البند من الطلب؟","حفظ","سيُلغى التحليل الحالي وما عدّلته. هل تبدأ من جديد؟","عنوان الطلب","لا توجد شركة بهذا الاسم. أضفها من «شركة جديدة» أولًا.","لا يوجد مورد مسجّل لهذا البند بعد. أضف شركة بالبحث.","مثال: Cisco Catalyst 9300 48-port","مثال: توريد أجهزة شبكات","مضافة","معاينة كما تصل", "طلب التسعير", "أفضل عرض","أقرب موعد","أقل سعر","إلغاء الترسية","اعتذر","الأحدث أولًا","الأقدم أولًا","التاريخ","التالي","الردود","الرسائل المرسلة","السابق","السعر","الطلب","العملة","الفائز","الكل","المرسل","الملف","الملف الأصلي","اليوم","امسح البحث والتصفية","تسعير RFQ","تصدير CSV","تعذّر الحفظ","تفاصيل الطلب ومقارنة العروض","حُذف الطلب","حُفظت الحالة","ردّ بعرض","ردّت","رسا على","ترسية","سجّل ردّ كل شركة وسعرها، ثم اختر العرض الفائز.","فات الموعد","كل الطلبات","إجراءات","العروض","لم يردّ","مدة التوريد","مفتوحة","مقارنة العروض","نسبة الترسية","نسبة الردود", "نقرأ الملف…","نقرأ النص من الصور…","إغلاق", "اختر لكل بند الشركات التي سيصلها الطلب.","راجع رسالة كل شركة قبل الإرسال.","نرسل لكل شركة رسالتها المستقلة.","رفع الملف","البنود والشركات","مراجعة الرسائل","الإرسال","التالي: مراجعة الرسائل","دون شركة","مختارة","لم تُختر شركة","الشركات المختارة","تفاصيل الطلب","تظهر هنا الشركات التي تختارها، وما سيُطلب من كل منها.","إزالة من الطلب","اختر الكل","إلغاء الاختيار","المستلم","عنوان الرسالة","غير مربوط","اربطه","رسالة جاهزة","بلا إيميل ولن تُرسل","تعذّر الإرسال","تعذّر الاتصال، أعد المحاولة.","لم تُرسل أي رسالة","أعد إرسال ما تعذّر", "التسعيرات السابقة","بانتظار الردود","وصلت عروض","تمت الترسية","لم تُرسَ","مغلق","كل الحالات","ابحث بعنوان الطلب أو العميل أو الشركة","لا توجد تسعيرات سابقة بعد","أرسل أول طلب تسعير من زر «تسعير RFQ»، وسيظهر هنا.","لا توجد نتائج مطابقة","بند","شركة","أُرسل","لم يُرسل","العميل","آخر موعد","أرسله","نزّل الملف الأصلي","ملاحظات","اكتب ملاحظاتك عن العروض والأسعار…","حذف الطلب","هل تحذف هذا الطلب؟ يمكنك استعادته من «المحذوفات».","رجوع","البنود","الشركات","الكمية","المواصفات","بإيميل الشركة","بإيميلي الشخصي","المرفقات","حُفظ","الحالة","عرض في التسعيرات السابقة","طلب بدون عنوان","تعذّر التحميل.","طلبات","أرسل إلى","المرسِل","حاول مرة أخرى", "آخر موعد", "أرسل الرسائل", "أضف مرفقًا للجميع", "أو إيميلك من «حسابي»", "أُرسل", "أُرسلت", "إلى", "إيميل الشركة", "إيميلي الشخصي", "بريد مشترك", "اختر لكل بند الشركات التي سيصلها الطلب. كل شركة تصلها رسالة مستقلة بالبنود المطلوبة منها فقط.", "اربط إيميل الشركة من التكاملات", "استخدم النص العام", "الإرسال من", "البند", "التالي: معاينة الرسائل", "السادة الكرام في", "العنوان", "الكمية", "المرفقات", "النص الختامي", "بلا إيميل", "بلا مورد", "بند", "تحية طيبة، وبعد،", "تعذّر تحليل الملف.", "تعذّر رفع الملف.", "حدثت مشكلة.", "رجوع", "رسالة", "رسالة لكل شركة", "صياغة بالذكاء الاصطناعي", "طلب جديد", "طلب عرض سعر RFQ", "عرض كل الشركات", "فتح", "قد يستغرق ذلك حتى دقيقة.", "كل شركة تصلها رسالة مستقلة بالبنود المطلوبة منها فقط. يمكنك تعديل أي رسالة أو مرفقاتها أو نصها الختامي.", "لا يوجد إيميل", "لا يوجد إيميل مربوط للإرسال.", "لا يوجد مورد مسجّل لهذا البند بعد", "للجميع", "لم يُرسل", "مذكور في الملف", "مرفق لهذه الشركة فقط", "مرفقات لكل الرسائل", "مع خالص الشكر،", "ملف آخر", "مورد مرشّح", "موزّع", "نأمل استلام العرض قبل:", "نجهّز الرسائل…", "نحلّل الملف ونطابق بنوده مع مورديك…", "نرجو تزويدنا بعرض سعر للبنود الموضحة في الجدول أدناه وفي الملفات المرفقة، متضمنًا سعر الوحدة، ومدة التوريد، والضمان، ومدة صلاحية العرض.", "نرسل الرسائل…", "نرفع…", "نص الرسالة", "نص يُضاف في آخر كل الرسائل", "نصيغ…", "قد يستغرق ذلك دقيقة أو أكثر للملفات الكبيرة، أبقِ النافذة مفتوحة.", "حجم الملف أكبر من المسموح على الخادم.", "تعذّر الاتصال بالخادم مؤقتًا. أعد المحاولة بعد قليل.", "انتهت جلستك، سجّل الدخول مرة أخرى للمتابعة.","بعض الملفات المرفقة لم تعد متاحة فأُزيلت:","نفتح المسودة…","هل تحذف هذه المسودة؟ يمكنك استعادتها من «المحذوفات».","يُحلَّل الملف…","احذف","احذف المسودة","حُذفت المسودة.","يُحفظ هذا الطلب مسودة في «التسعيرات السابقة» لتكمله متى شئت. هل تبدأ طلبًا جديدًا؟","أكمل","تعذّر التحليل","وقف عند","أدخل البنود يدويًا لتكمل الطلب.","مسودات","مسودة","أقسام وعناوين في الملف","موردون من سجلّك مذكورون بالاسم:","نحلّل طلب التسعير","كلمة","مراجعة البنود واختيار الشركات","قراءة سريعة لمحتوى الملف","لم يُذكر أيّ من مورديك بالاسم، وسنرشّحهم حسب الخدمات.","حرف","تواريخ في الملف (قد يكون بينها آخر موعد):","خدمات من قاعدة المعرفة وردت في الملف:","أرسلنا الملف لعدة نماذج في الوقت نفسه، ونأخذ أول إجابة صحيحة. يمكنك إغلاق النافذة، والنتيجة تُحفظ مسودة في «التسعيرات السابقة».","رُفع الملف","قرأنا الملف","نقرأ نص الملف…","الذكاء الاصطناعي يستخرج البنود ويرشّح الموردين لكل بند…","أعد تحليل الملف","سيحلّ التحليل الجديد محل البنود التي أدخلتها. هل تتابع؟","أعد التحليل","أعد تحليل الملف، أو أدخل البنود يدويًا.","لم تُستخرج بنود من هذا الملف بعد. أعد تحليل الملف، أو أدخل البنود يدويًا.","أبيض","أبيض بالكامل","أبيض وأسود","أرسل الرسائل بدون شعار","أسود","أسود بالكامل","إخفاء","إزالة الشعار المرفوع","إزالة لون الخلفية من صورة الشعار","ارفع شعارًا","ارفع شعارًا آخر","ارفع شعارًا ليظهر في أعلى كل رسالة.","اعتمده لكل الطلبات القادمة","اعتُمد للطلبات القادمة","الأبيض يصبح أسود","الأسود يصبح أبيض","الأصلي","التأثير","الحجم","الخلفية خلف الشعار","الرجوع لشعار ملف الشركة","الرسائل ستُرسل بدون شعار.","بدون شعار","تعديل الشعار","تعذّر حفظ الشعار. جرّب صورة أخرى.","تعذّر قراءة الصورة. جرّب PNG أو JPG.","شعار مرفوع لهذه الرسائل","شفاف","صغير","عكس كل الألوان","كبير","لون آخر","متوسط","أضف التخصص إلى الشركة","اختر أي شركة، أو ابحث بالاسم أو الدومين أو التخصص","اختيرت للبند، لكنها غير مسجّلة بتخصصه. لو أضفت التخصص إليها، سنرشّحها تلقائيًا في الطلبات القادمة.","خارج التخصص","لا، أكمل دون إضافة","نعم، أضف التخصص","هل تضيف التخصص إلى الشركة؟","أضف تخصصًا آخر…","اختر التخصص","اختر التخصص أو ابحث عنه…","اختر تخصص البند لنعرض الشركات التي تقدّمه، أو أضف شركة بالبحث.","التخصص","بعد الحفظ نعرض الشركات التي تقدّم هذا التخصص لتختار منها.","لا توجد شركة مسجّلة بهذا التخصص بعد. أضف أي شركة بالبحث.","لا يوجد تخصص بهذا الاسم في قاعدة المعرفة.","نبحث عن الشركات التي تقدّم هذا التخصص…","نحمّل التخصصات…","جزء من شعارك أبيض، ولن يظهر على خلفية الرسالة البيضاء.","اجعل الأبيض أسود","ضع خلفية سوداء"])), 'me' => (string)(current_user()['name'] ?? ''), 'ws' => (string)ws('name'), 'kb' => $kbSvc, 'edit' => $canEdit, 'reveal' => can('crm.reveal'),
        'X' => ['max' => (int)min(function_exists('ini_get') ? (int)ini_get('upload_max_filesize') ?: 2 : 2, 20), 'reading' => t('نقرأ الملف ونقارنه بما في النظام…'), 'saving' => t('نحفظ التغييرات…'), 'only' => t('ارفع ملف Excel بصيغة xlsx.'), 'big' => t('حجم الملف أكبر من %s ميجابايت.'),
          'kNew' => t('إضافة'), 'kUpd' => t('تعديل'), 'kSame' => t('بلا تغيير'), 'kRej' => t('مرفوض'), 'tabs' => ['c' => t('الشركات'), 'p' => t('الأشخاص'), 'l' => t('المورد والموزّع'), 'r' => t('المرفوضة')],
          'u' => ['c' => t('الشركات'), 'p' => t('الأشخاص'), 'l' => t('روابط التوزيع')], 'bNew' => t('جديد'), 'bUpd' => t('تعديل'), 'row' => t('الصف %s'), 'q' => t('ابحث في التغييرات…'), 'all' => t('الكل'),
          'none' => t('الملف مطابق لما في النظام. لا توجد تغييرات للحفظ.'), 'noneRej' => t('لا توجد تغييرات صالحة للحفظ. أصلح الصفوف المرفوضة في الملف ثم ارفعه من جديد.'),
          'keep' => t('الصفوف المحذوفة من الملف لا تحذف شيئًا من النظام، والخانات الفارغة تُبقي القيم الحالية.'), 'go' => t('احفظ التغييرات (%s)'), 'more' => t('و%s أخرى لا تظهر هنا، وستُحفظ معها.'), 'emptyTab' => t('لا شيء في هذا القسم.'), 'noHit' => t('لا نتائج مطابقة لبحثك.'),
          'done' => t('تم حفظ التغييرات'), 'doneSub' => t('حدّث الصفحة لترى الجديد.'), 'added' => t('المضاف'), 'edited' => t('المعدَّل'), 'reload' => t('تحديث الصفحة'), 'stale' => t('تغيّرت البيانات في النظام منذ المعاينة. راجع المعاينة الجديدة ثم احفظ.'),
          'rejHint' => t('هذه الصفوف لن تُحفظ. أصلحها في الملف ثم ارفعه مرة أخرى.'), 'rejRest' => t('بقية التغييرات تُحفظ الآن بلا مشكلة.'), 'vend' => t('المورد'), 'dist' => t('الموزّع'), 'empty' => t('فارغ'), 'file' => t('الملف')],
        'N' => lang() === 'en' ? ['ppl' => ['No people', 'person', 'people'], 'dist' => ['No distributors', 'distributor', 'distributors'], 'vend' => ['No vendors', 'vendor', 'vendors'], 'item' => ['No items', 'item', 'items'], 'co' => ['No companies', 'company', 'companies'], 'msg' => ['No emails', 'email', 'emails']]
          : ['ppl' => ['دون أشخاص', 'شخص واحد', 'شخصان', 'أشخاص', 'شخصًا', 'شخص'], 'dist' => ['بلا موزّعين', 'موزّع واحد', 'موزّعان', 'موزّعين', 'موزّعًا', 'موزّع'], 'vend' => ['بلا موردين', 'مورد واحد', 'موردان', 'موردين', 'موردًا', 'مورد'], 'item' => ['بلا بنود', 'بند واحد', 'بندان', 'بنود', 'بندًا', 'بند'], 'co' => ['لا شركات', 'شركة واحدة', 'شركتان', 'شركات', 'شركة', 'شركة'], 'msg' => ['لا رسائل', 'رسالة واحدة', 'رسالتين', 'رسائل', 'رسالة', 'رسالة']],
        'B' => ['sec' => t('القطاعات'), 'sIn' => t('ضمن خدماتنا'), 'sOut' => t('خارج خدماتنا'), 'sHas' => t('مسجّلة لهذه الشركة'), 'sLink' => t('أضف «%s» إلى خدمات هذه الشركة'), 'sNew' => t('أضف «%s» إلى خدماتنا'), 'sT' => t('إضافة إلى خدماتنا'), 'sN' => t('اسم الخدمة'), 'sS' => t('قطاع الخدمة'), 'sS0' => t('اختر القطاع'), 'sSn' => t('قطاع جديد…'), 'sSi' => t('اسم القطاع الجديد'), 'sL' => t('أضفها إلى خدمات هذه الشركة أيضًا'), 'sOk' => t('إضافة'), 'sDone' => t('أُضيفت الخدمة إلى قاعدة المعرفة.'), 'sLd' => t('أُضيفت الخدمة إلى هذه الشركة.'), 'sNo' => t('إضافتها تحتاج إلى صلاحية تعديل قاعدة المعرفة.'), 'secAdd' => t('حدد خدمات الشركة ليظهر قطاعها'), 'load' => t('نقرأ موقع الشركة...'), 'none' => t('أضف دومين الشركة واحفظه، فتظهر هنا نبذة من موقعها.'), 'blocked' => t('لم نتمكن من قراءة موقع الشركة. قد يكون متوقفًا أو يمنع القراءة الآلية.'), 'empty' => t('فُتح الموقع، لكن لا توجد فيه نبذة يمكن قراءتها.'), 'busy' => t('نقرأ مواقع أخرى الآن. أعد المحاولة بعد لحظات.'), 'err' => t('تعذّر تحميل النبذة.'), 'retry' => t('إعادة المحاولة'), 'site' => t('فتح الموقع'), 'more' => t('عرض المزيد'), 'less' => t('عرض أقل'), 'founded' => t('سنة التأسيس'), 'staff' => t('عدد الموظفين'), 'countries' => t('عدد الدول'), 'address' => t('العنوان'), 'email' => t('الإيميل'), 'phone' => t('الهاتف'), 'products' => t('المنتجات والحلول في الموقع'), 'use' => t('أضفه إلى البيانات'), 'used' => t('أُضيف. احفظ الشركة لتثبيته.'), 'from' => t('من موقع %1$s · قُرئ %2$s'), 'stale' => t('تعذّر تحديثها، وهذه آخر نسخة قُرئت في %s.'), 'ta' => t('نص النبذة'), 'ph' => t('ماذا تقدّم الشركة، ومن عملاؤها، وأين توجد؟'), 'save' => t('حفظ النبذة'), 'cancel' => t('إلغاء'), 'saved' => t('حُفظت النبذة.'), 'byM' => t('كتبها %1$s · %2$s'), 'byG' => t('كتبها الذكاء الاصطناعي، ولم يراجعها أحد بعد · %2$s'), 'byA' => t('من بحث الويب بالذكاء الاصطناعي، واعتمدها %1$s · %2$s'), 'srcs' => t('المصادر'), 'rst' => t('الرجوع إلى نبذة الموقع'), 'rstQ' => t('تُحذف النبذة المكتوبة وتعود نبذة موقع الشركة. هل تتابع؟'), 'w' => [t('نبحث عن الشركة في الويب...'), t('نقرأ المصادر ونقارنها...'), t('نكتب النبذة...')], 'chk' => t('راجعها وعدّل ما تريد، ثم احفظها.'), 'cost' => t('التكلفة: %s$'), 'ow' => t('استبدال نسخة زميلك'), 'leave' => t('لديك نبذة لم تُحفظ. هل تتجاهلها؟')],
        'L' => ['actNo' => t('لا يوجد نشاط مسجّل بعد.'), 'actErr' => t('تعذّر تحميل السجل.'), 'actT' => t('سجل النشاط'), 'twin' => t('حُفظت. توجد شركة أخرى مسجّلة بالاسم نفسه: «%s».'), 'openIt' => t('افتحها'), 'revY' => t('اربط في الاتجاهين'), 'ofN' => t('%1$s من %2$s'), 'delQ' => t('هل تحذف «%s»؟'), 'delQd' => t('هل تحذف الموزّع «%s» من كل مورديه؟'), 'delPpl' => t('يُحذف معها أشخاص التواصل: %s.'), 'delLk' => t('يُزال ارتباطها، وتبقى الشركات الأخرى: %s.'), 'delBack' => vendors_trash_auto() ? t('يمكنك استعادتها خلال 30 يومًا.') : t('يمكنك استعادتها من «المحذوفات».'),
          'bkT' => ['status' => t('تغيير الحالة'), 'svc' => t('إضافة خدمة'), 'link' => t('ربط بمورد')], 'bkSvc' => t('ابحث، أو اكتب خدمة جديدة'), 'bkVend' => t('ابحث عن المورد بالاسم أو الدومين'), 'bkDone' => t('تم التطبيق: %s.'), 'bkSkip' => t('ولم تتغيّر: %s.'), 'rq' => ['none' => t('لم يُرسَل لهذه الشركة أي طلب تسعير بعد.'), 'noneSub' => t('أرسل لها أول طلب من زر «تسعير RFQ»، وسيظهر هنا ردّها وسعرها.'), 'send' => t('أرسل طلب تسعير'), 'sent' => t('طلبات وصلتها'), 'replied' => t('ردّت'), 'rate' => t('نسبة الرد'), 'won' => t('رُسّي عليها'), 'last' => t('آخر طلب'), 'wait' => t('بانتظار الرد'), 'declined' => t('اعتذرت'), 'failed' => t('تعذّر الإرسال'), 'award' => t('رُسّي عليها 🏆'), 'lead' => t('مدة التوريد'), 'open' => t('افتح في التسعيرات السابقة'), 'items' => t('%s بنود'), 'item1' => t('بند واحد'), 'all' => t('كل تسعيراتها')],
        'new' => $kind ? t('موزّع جديد') : ($allV ? t('شركة جديدة') : t('مورد جديد')), 'saved' => t('تم الحفظ ✓'), 'err' => t('حدثت مشكلة.'), 'net' => t('تعذّر الاتصال بالخادم. لم يُحفظ شيء، أعد المحاولة.'), 'unsavedQ' => t('لديك تغييرات غير محفوظة في بيانات الشركة. هل تغلق دون حفظها؟'), 'leave' => t('أغلق دون حفظ'), 'copied' => t('نُسخ'), 'rmSvc' => t('إزالة %s'), 'denied' => t('لم تُحذف %s شركة أضافها غيرك.'), 'sep' => lang() === 'en' ? ', ' : '، ', 'confirmRm' => (vendors_trash_auto() ? t('هل تحذف هذه الشركة وكل أشخاصها؟ يمكنك استعادتها خلال 30 يومًا.') : t('هل تحذف هذه الشركة وكل أشخاصها؟ يمكنك استعادتها من «المحذوفات».')), 'confirmRmN' => (vendors_trash_auto() ? t('هل تحذف الشركات المحددة (%s) وكل أشخاصها؟ يمكنك استعادتها خلال 30 يومًا.') : t('هل تحذف الشركات المحددة (%s) وكل أشخاصها؟ يمكنك استعادتها من «المحذوفات».')),
          'noPpl' => t('لا يوجد أشخاص بعد. أضف أول شخص للتواصل.'),
          'clashT' => t('عدّل زميلك هذه الشركة بعد أن فتحتها.'), 'clashL' => t('%1$s: المحفوظ الآن «%2$s»، وما كتبته «%3$s»'), 'clashQ' => t('هل تحفظ ما كتبته بدل المحفوظ الآن؟'), 'clashY' => t('احفظ ما كتبته'), 'clashN' => t('لم يُحفظ. أعد فتح الشركة لترى آخر تعديل.'), 'empty' => t('فارغ'),
          'delN' => t('حُذف %s'), 'more' => t('عرض المزيد'), 'undo' => t('تراجع'), 'back1' => t('استعادة'), 'backOk' => t('تمت الاستعادة.'), 'trNo' => t('لا توجد محذوفات.'), 'trRfq' => t('طلب تسعير'), 'trCo' => t('شركة'), 'trPp' => t('شخص'), 'openCo' => t('فتح الشركة'), 'trDays' => t('يُمسح بعد %s يوم'), 'noName' => t('بدون اسم'), 'k0' => in_array($_GET['k'] ?? '', ['v', 'dist'], true) ? $_GET['k'] : '', 'confirmP' => t('حذف هذا الشخص؟'), 'edit' => t('تعديل'), 'del' => t('حذف'), 'saveFirst' => t('احفظ المورد أولًا، ثم أضف أشخاصه.'), 'st' => vendors_st_names(), 'psum' => t('%1$s شخص · %2$s برقم جوال · %3$s بإيميل'), 'copy' => t('نسخ'), 'addedOn' => t('أُضيفت في %s'), 'noVend' => t('لا توجد شركات يوزّع لها بعد.'), 'addAsV' => t('أضف «%s» كمورد جديد'), 'addAsVS' => t('تُنشأ الشركة وتُربط فورًا، ثم تكمل بياناتها من نافذتها'), 'unlinkT' => t('يزيل الربط بين الشركتين فقط، وتبقى كل شركة محفوظة'), 'viaNone' => t('لم تُحدَّد خدمات لمورديه بعد.'), 'unsaved' => t('لديك تغييرات غير محفوظة. الانتقال دون حفظ؟'), 'both' => t('مورد وموزّع'), 'dmDist' => t('موزعوه'), 'dmOf' => t('يوزّع لـ'), 'linkBtn' => t('ربط'), 'addAs' => t('أضف «%s» كموزّع جديد'), 'addAsS' => t('تفتح خانات الموزّع لتكمل بياناته'), 'noCt' => t('لا توجد بيانات تواصل'), 'pplW' => t('شخص'), 'pFind' => t('ابحث في الأشخاص…'), 'cancel' => t('إلغاء'), 'kpD' => t('موزّع'), 'delD' => t('حذف الموزّع'), 'kpV' => t('مورد'), 'kpVend' => t('%s مورد'), 'kpDist' => t('%s موزّع'), 'kpPpl' => t('%s شخص'), 'via' => t('يوفّر عبر مورديه'), 'site' => t('الموقع'), 'ppl0' => t('دون أشخاص'), 'apShow' => t('عرض أهم الأشخاص في الشركة'), 'unlink' => t('فك الربط'), 'confirmUn' => t('فك ربط هذا الموزّع من المورد؟ يبقى الموزّع وأشخاصه محفوظين.'), 'confirmDd' => t('حذف هذا الموزّع نهائيًّا من كل الموردين وأشخاصه؟'), 'shared' => t('موزّع لـ %s'), 'ofT' => t('يوزّع لهؤلاء الموردين'), 'vendorsTab' => t('الموردون'), 'distTab' => t('الموزعون'), 'linkV' => t('أضف موردًا موجودًا أو جديدًا: اكتب الاسم أو الدومين…'), 'linkD' => t('أضف موزّعًا موجودًا أو جديدًا: اكتب الاسم أو الدومين…'), 'noRes' => t('لا نتائج'), 'kind' => $kind ? 'dist' : 'vendor', 'noDist' => t('لا يوجد موزّعون بعد.'), 'addP' => t('+ أضف شخصًا'), 'pName' => t('الاسم (اختياري)'), 'pTitle' => t('المسمى الوظيفي'), 'pEmail' => t('الإيميل'), 'pPhone' => t('رقم الجوال أو واتساب'), 'pHint' => t('يكفي الإيميل أو الرقم.'), 'pSave' => t('حفظ الشخص'), 'confirmD' => t('حذف هذا الموزّع وأشخاصه؟'), 'apT' => t('أهم الأشخاص في الشركة'), 'apMore' => t('عرض 5 آخرين'), 'noApollo' => t('اربط Apollo من التكاملات لعرض أهم الأشخاص في الشركة.'), 'noDomain' => t('أضف دومين الشركة لعرض أهم الأشخاص فيها.'), 'nobody' => t('لم يجد Apollo أشخاصًا آخرين.'), 'reveal' => t('كشف البيانات'), 'rvE' => t('كشف البريد فقط'), 'rvB' => t('كشف البريد ورقم الهاتف'), 'rvP' => t('كشف رقم الهاتف'), 'rvN' => t('كشف رقم الهاتف يستهلك من رصيد Apollo أكثر من كشف البريد.'), 'pAll' => t('الكل'), 'pTel' => t('لديه هاتف'), 'pMail' => t('لديه بريد إلكتروني'), 'pHead' => t('أشخاص الشركة'), 'pFindA' => t('البحث عن أشخاص'), 'noHit' => t('لا أحد يطابق البحث أو التصفية.'), 'cName' => t('الشخص'), 'cMail' => t('البريد الإلكتروني'), 'cTel' => t('الهاتف'), 'busy' => t('جارٍ الكشف…'), 'revealed' => t('تم كشف البيانات وإضافة الشخص ✓'), 'hasPhone' => t('فيه رقم'), 'hasEmail' => t('فيه إيميل'), 'people' => t('الأشخاص'), 'call' => t('اتصال'),
          'existed' => t('«%s» مسجّلة من قبل، فربطناها بهذه الشركة.'), 'existedQ' => t('«%s» مسجّلة من قبل، فربطناها بهذه الشركة. هل تُحدَّث بياناتها بما كتبته؟ الخانات الفارغة تبقى كما هي، وملاحظتك تُضاف إلى ملاحظاتها.'), 'existedY' => t('حدّث بياناتها'), 'k' => $allV ? '' : ($kind ? 'dist' : 'v')]];
    $vd['R'] = ['عدّلتَ %s، والصياغة الجديدة ستحل محل ما كتبته. هل تتابع؟' => t('عدّلتَ %s، والصياغة الجديدة ستحل محل ما كتبته. هل تتابع؟'), 'استبدل النصوص' => t('استبدل النصوص'), 'عنوان غير صحيح: %s' => t('عنوان غير صحيح: %s'), 'يصل طلب التسعير إلى 100 شركة في المرة الواحدة، فاخترنا أول 100.' => t('يصل طلب التسعير إلى 100 شركة في المرة الواحدة، فاخترنا أول 100.'), 'نسخ الرابط' => t('نسخ الرابط'), 'عن الأقل' => t('عن الأقل'), 'إجمالي الشركات' => t('إجمالي الشركات'), 'مجموع البنود %s لا يساوي السعر الإجمالي %t. راجع الضريبة أو الخصم.' => t('مجموع البنود %s لا يساوي السعر الإجمالي %t. راجع الضريبة أو الخصم.'), 'صحّح عناوين البريد المعلّمة بالأحمر أو احذفها قبل الإرسال.' => t('صحّح عناوين البريد المعلّمة بالأحمر أو احذفها قبل الإرسال.'), 'ترتيب الطلبات' => t('ترتيب الطلبات'), 'حذف ملف %s' => t('حذف ملف %s'), 'الطلب السابق' => t('الطلب السابق'), 'الطلب التالي' => t('الطلب التالي'), 'رد %s' => t('رد %s'), 'سعر %s' => t('سعر %s'), 'عملة %s' => t('عملة %s'), 'مدة توريد %s' => t('مدة توريد %s'), 'لم يُحفظ' => t('لم يُحفظ'), 'أعد المحاولة' => t('أعد المحاولة'), 'حُفظت المسودة' => t('حُفظت المسودة'), 'نحفظ المسودة…' => t('نحفظ المسودة…'), 'تعذّر حفظ المسودة' => t('تعذّر حفظ المسودة'), 'سعر غير واضح. اكتبه مثل 1234.50' => t('سعر غير واضح. اكتبه مثل 1234.50'), 'أغلق دون حفظ' => t('أغلق دون حفظ'), 'آخر تعديلاتك على المسودة لم تُحفظ لتعذّر الاتصال. هل تغلق وتفقدها؟' => t('آخر تعديلاتك على المسودة لم تُحفظ لتعذّر الاتصال. هل تغلق وتفقدها؟'), 'اختر الشركة الفائزة أولًا بزر «ترسية» في بطاقتها، فتتغيّر الحالة تلقائيًّا.' => t('اختر الشركة الفائزة أولًا بزر «ترسية» في بطاقتها، فتتغيّر الحالة تلقائيًّا.'), 'هذه الشركة هي الفائزة. تغيير ردّها يلغي الترسية. هل تتابع؟' => t('هذه الشركة هي الفائزة. تغيير ردّها يلغي الترسية. هل تتابع؟'), 'تغيير الحالة يلغي اختيار الشركة الفائزة. هل تتابع؟' => t('تغيير الحالة يلغي اختيار الشركة الفائزة. هل تتابع؟'), 'متابعة' => t('متابعة'), 'آخر سعر للوحدة' => t('آخر سعر للوحدة'), 'سعر بند مشابه' => t('سعر بند مشابه'), 'استلام عرض السعر' => t('استلام عرض السعر'), 'أسعار البنود' => t('أسعار البنود'), 'قرأنا من الملف' => t('قرأنا من الملف'), 'اعتمد' => t('اعتمد'), 'تجاهل' => t('تجاهل'), 'سعر الوحدة' => t('سعر الوحدة'), 'ملاحظة' => t('ملاحظة'), 'الإجمالي' => t('الإجمالي'), 'صلاحية العرض' => t('صلاحية العرض'), 'إجمالي العرض' => t('إجمالي العرض'), 'حفظ الأسعار' => t('حفظ الأسعار'), 'يُرفع الملف…' => t('يُرفع الملف…'), 'استُلم العرض' => t('استُلم العرض'), 'استُلم العرض. لم نستطع قراءة نصه، فأدخل الأسعار يدويًّا.' => t('استُلم العرض. لم نستطع قراءة نصه، فأدخل الأسعار يدويًّا.'), 'مقارنة أسعار البنود' => t('مقارنة أسعار البنود'), 'أقل سعر لكل بند مظلَّل. الإجمالي = سعر الوحدة × الكمية.' => t('أقل سعر لكل بند مظلَّل. الإجمالي = سعر الوحدة × الكمية.'), 'عملات العروض مختلفة، فلا نظلّل الأقل.' => t('عملات العروض مختلفة، فلا نظلّل الأقل.'), 'هل تحذف ملف العرض هذا؟' => t('هل تحذف ملف العرض هذا؟'), 'حُذف الملف' => t('حُذف الملف'), 'احذف' => t('احذف'), 'إلغاء' => t('إلغاء'), 'حذف' => t('حذف'), 'مدة التوريد' => t('مدة التوريد'), 'البند' => t('البند'), 'الكمية' => t('الكمية'), 'حُفظ' => t('حُفظ'), 'تعذّر الحفظ' => t('تعذّر الحفظ'), 'رد بالبريد' => t('رد بالبريد'), 'الرد بلا نص.' => t('الرد بلا نص.'), 'قرأنا من رد المورد' => t('قرأنا من رد المورد'), 'يُفحص البريد…' => t('يُفحص البريد…'), 'وصلت ردود جديدة' => t('وصلت ردود جديدة'), 'لا ردود جديدة في البريد' => t('لا ردود جديدة في البريد'), 'تعذّر فحص البريد' => t('تعذّر فحص البريد'), 'أُرسل هذا الطلب قبل تفعيل سحب الردود، فارفع عروضه يدويًّا.' => t('أُرسل هذا الطلب قبل تفعيل سحب الردود، فارفع عروضه يدويًّا.'), 'تُسحب ردود الموردين تلقائيًّا كل ساعة من' => t('تُسحب ردود الموردين تلقائيًّا كل ساعة من'), 'آخر فحص' => t('آخر فحص'), 'افحص البريد الآن' => t('افحص البريد الآن'), '__big' => t('تعذّر رفع الملف. الحد الأقصى لحجمه %s ميجابايت.', vendors_q_max_mb())] + $vd['R']; $vd['mng'] = $canManage ? 1 : 0; $vd['maxUp'] = vendors_q_max_mb();
    $vd['U'] = ['views' => $vui['views'], 'cols' => $vui['cols'], 'tags' => vendors_tags_js((int)ws('id'))];
    $vd['tabs'] = (string)setting('vd_tabs_' . $me, ''); $vd['TW'] = ['t' => t('ترتيب الأقسام'), 'h' => t('اسحب القسم إلى مكانه، أو استخدم السهمين. الترتيب يخصك وحدك.'), 'up' => t('تقديم %s'), 'dn' => t('تأخير %s'), 'def' => t('الترتيب الأصلي'), 'x' => t('إغلاق')]; $vd['UL'] = vendors_ui_words(); $vd['FL'] = vendors_file_words(); if ($canRfq) $vd['RQ'] = vrq_words(); $vd['PB'] = vpb_words(); if ($canEdit) $vd['CD'] = vcd_words(); $vd['DB'] = vdb_words() + ['mapJs' => 'assets/arab-map-data.js?v=' . asset_v('assets/arab-map-data.js')];
    echo js_shared('VD', $vd, ['U', 'csrf', 'uid', 'me', 'ws', 'kb', 'kbS', 'kbM', 'edit', 'reveal', 'mng']); // النصوص في ملف يحفظه المتصفح، وما يخص المستخدم وحده داخل الصفحة ?>
    <script src="assets/mk-list.js?v=<?= asset_v('assets/mk-list.js') ?>"></script>
    <link rel="stylesheet" href="assets/vendors-ui.css?v=<?= asset_v('assets/vendors-ui.css') ?>"><link rel="stylesheet" href="assets/vendors-file.css?v=<?= asset_v('assets/vendors-file.css') ?>"><link rel="stylesheet" href="assets/vendors-dash.css?v=<?= asset_v('assets/vendors-dash.css') ?>"><?php if ($canRfq): ?><link rel="stylesheet" href="assets/vendors-rfq.css?v=<?= asset_v('assets/vendors-rfq.css') ?>"><?php endif; ?>
    <script src="assets/extract.js?v=<?= asset_v('assets/extract.js') ?>"></script>
    <script src="assets/vendors.js?v=<?= asset_v('assets/vendors.js') ?>" data-more="assets/vendors-more.js?v=<?= asset_v('assets/vendors-more.js') ?>"></script>
    <script src="assets/vendors-ui.js?v=<?= asset_v('assets/vendors-ui.js') ?>"></script>
    <script src="assets/mention.js?v=<?= asset_v('assets/mention.js') ?>"></script><script src="assets/vendors-file.js?v=<?= asset_v('assets/vendors-file.js') ?>"></script><?php if ($canRfq): ?><script src="assets/vendors-rfq.js?v=<?= asset_v('assets/vendors-rfq.js') ?>"></script><?php endif; ?><script src="assets/vendors-dash.js?v=<?= asset_v('assets/vendors-dash.js') ?>"></script><script src="assets/vendors-pub.js?v=<?= asset_v('assets/vendors-pub.js') ?>"></script><?php if ($canEdit): ?><script src="assets/biz-cards.js?v=<?= asset_v('assets/biz-cards.js') ?>"></script><?php endif; ?>
    <?php
}, ['actions' => ($nAll ? '<button type="button" class="btn-ghost" id="vd-dash-btn">' . ui_icon('chart', 'w-4 h-4') . '<span>' . e(t('لوحة الموردين')) . '</span>' . ($attN ? '<b class="vd-nb" title="' . e(t('يحتاج انتباهك')) . '">' . $attN . '</b>' : '') . '</button>' : '') . ($canManage ? '<button type="button" class="btn-ghost" id="vd-xl-btn">' . ui_icon('grid', 'w-4 h-4') . '<span>' . e(t('تصدير واستيراد')) . '</span></button>' : '') . (!$canEdit ? '' : '<button type="button" class="btn-ghost" id="vd-tr-btn">' . ui_icon('trash', 'w-4 h-4') . '<span>' . e(t('المحذوفات')) . '</span></button>') . (!$canRfq ? '' : '<button type="button" class="btn-ghost" id="vd-rfqh-btn">' . ui_icon('clock', 'w-4 h-4') . e(t('التسعيرات السابقة')) . '</button><button type="button" class="btn-primary" id="vd-rfq-btn">' . ui_icon('file', 'w-4 h-4') . e(t('تسعير RFQ')) . '</button>')]);
