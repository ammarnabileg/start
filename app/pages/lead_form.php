<?php
/**
 * فورم الموقع (عام، من غير تسجيل دخول): index.php?p=lead_form&w=ID&t=TOKEN
 * GET  → فورم صغير يتحط في iframe على موقعك (أو يتفتح كصفحة لوحده)
 * POST → يضيف Lead (فورم عادي، أو JSON من أي أداة فورمز زي Elementor/WPForms/Zapier)
 * الحماية: توكن سري لكل شركة + خانة فخ للروبوتات + حد للطلبات من نفس الـ IP.
 */
$wid = is_scalar($_GET['w'] ?? 0) ? (int)($_GET['w'] ?? 0) : 0;
// الفورم المضمّن يتبع لغة مساحة العمل (عربي/إنجليزي) ما لم يختر الزائر لغة صراحةً
if (!isset($_COOKIE['lang']) && $wid) { $wl = (string)setting('ws_lang_' . $wid, ''); if ($wl !== '') $_COOKIE['lang'] = $wl === 'en' ? 'en' : 'ar'; }
if (ws_closed($wid)) pub_notice(410, t('هذه الصفحة لم تعد متاحة.'));
$tok = pub_str($_GET, 't', 80);
$real = $wid ? (string)setting('crm_form_token_' . $wid, '') : '';
$isJson = stripos((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'json') !== false || ($_GET['format'] ?? '') === 'json';
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] !== 'OPTIONS') pub_headers();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
$at = ''; // خانة السؤال الذي يُفحص الآن: يُعرض الخطأ عندها
$fail = function (int $code, string $msg) use ($isJson, &$at) {
    http_response_code($code);
    if ($isJson || $_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['_ajax'])) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => false, 'error' => $msg] + ($at !== '' ? ['at' => $at] : []), JSON_UNESCAPED_UNICODE); }
    else pub_notice($code, $msg);
    exit;
};
if ($real === '' || $tok === '' || !hash_equals($real, $tok)) $fail(403, t('هذا النموذج غير متاح.'));
// نظام النماذج: كل نموذج له أسئلته وإعداداته (بدون f = النموذج الأول)
$F = null;
if (function_exists('frm_all')) {
    $F = ai_as_workspace($wid, function () use ($wid) { $fid = pub_str($_GET, 'f', 20); if ($fid !== '') return frm_get($wid, $fid); $sid = frm_site_id($wid); return $sid === '' ? null : (frm_get($wid, $sid) ?: ['gone' => 1]); });
    if (!empty($F['gone'])) $fail(410, t('هذا النموذج غير متاح.')); // نموذج الموقع حُذف: لا نعرض نموذجًا غيره مكانه
    if (!$F && !empty($_GET['f'])) $fail(404, t('هذا النموذج غير موجود.'));
}
if (!$F && setting('crm_form_on_' . $wid, '1') !== '1') $fail(403, t('هذا النموذج غير متاح.'));
// عدّاد الفتح والبدء يصل من المتصفح نفسه، فلا تُحسب روبوتات معاينة الروابط ولا أعضاء الفريق
$count = $F && !current_user();
if (isset($_GET['hit'])) { if ($count && $_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_GET['hit'], ['v', 's'], true)) ai_as_workspace($wid, function () use ($wid, $F) { if (frm_hit_ok($wid)) frm_hit($wid, (string)$F['id'], (string)$_GET['hit']); });
    if ($count && $_SERVER['REQUEST_METHOD'] === 'POST' && $_GET['hit'] === 'a') ai_as_workspace($wid, function () use ($wid, $F) { if (frm_hit_ok($wid, 'a:')) frm_qhit($wid, $F, explode(',', pub_str($_POST, 'ks', 600)), !empty($_POST['first'])); }); http_response_code(204); exit; }
$closed = $F ? ai_as_workspace($wid, function () use ($wid, $F) { return frm_closed_reason($wid, $F); }) : '';
$cfg = json_decode((string)setting('crm_form_cfg_' . $wid, ''), true) ?: [];
$cfg += ['title' => '', 'thanks' => '', 'company' => 1, 'message' => 1, 'color' => '#078248', 'qualify' => 0, 'budgets' => ''];
$mode = ($_GET['m'] ?? '') === 'call' ? 'call' : 'form'; // #58 "اتصل بيا"
$ref = pub_str($_GET, 'ref', 40); // #54 إحالة
$refLead = 0; if ($ref !== '') $refLead = crm_lead_from_token($wid, $ref);
$questions = $cfg['qualify'] ? ai_as_workspace($wid, function () use ($cfg) { return cap_questions($cfg); }) : [];
$contact = 'req';
if ($F) { $cfg['title'] = $F['title']; $cfg['thanks'] = $F['thanks']; $cfg['color'] = $F['color']; $cfg['company'] = 0; $cfg['message'] = 0; $cfg['desc'] = $F['desc']; $questions = $F['q']; $contact = 'off'; }
// النموذج الموحّد: المواعيد تظهر داخله إذا كان الحجز مفعّلًا
$slotQi = null; foreach ($questions as $i => $qq) $questions[$i]['n'] = 'q_' . ($qq['k'] ?? $i); // الاسم من معرّف السؤال: تعديل النموذج أثناء تعبئته لا ينقل إجابة إلى سؤال آخر
foreach ($questions as $i => $qq) if (($qq['t'] ?? '') === 'slot') { $slotQi = $i; break; }
$bookOn = $F ? $slotQi !== null : (setting('crm_book_on_' . $wid, '0') === '1' && (($_GET['m'] ?? '') !== 'call'));
$bk = $bookOn ? ai_as_workspace($wid, function () use ($F, $questions, $slotQi) { $c = ($F && $slotQi !== null) ? frm_slot_cfg($questions[$slotQi], (string)$F['color']) + crm_book_cfg() : crm_book_cfg(); return ['cfg' => $c, 'slots' => crm_book_slots($c), 'tz' => site_timezone()]; }) : null;
$slots = $bk ? $bk['slots'] : [];
$color = preg_match('/^#[0-9a-f]{6}$/i', (string)$cfg['color']) ? $cfg['color'] : '#078248';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($closed !== '') $fail(410, $closed);
    if (!empty($_GET['pv'])) $fail(403, t('هذه معاينة. افتح رابط النموذج لإرسال رد حقيقي.')); // المعاينة لا تُنشئ عميلًا
    if (!$isJson && !$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { header('Content-Type: application/json; charset=utf-8'); http_response_code(413); exit(json_encode(['ok' => false, 'error' => t('حجم الملفات أكبر من المسموح. الحد لكل ملف %s ميجابايت.', frm_max_mb())], JSON_UNESCAPED_UNICODE)); }
    $in = $_POST;
    if ($isJson) { $in = json_decode((string)file_get_contents('php://input', false, null, 0, 262144), true); if (!is_array($in)) $fail(400, t('صيغة البيانات غير صحيحة. أرسل JSON لا يتجاوز 256 كيلوبايت.')); }
    // أدوات الفورمز بتبعت أسماء خانات مختلفة؛ بندوّر بالأسماء الشائعة
    $pick = function (array $keys) use ($in) {
        $norm = []; foreach ($in as $k => $v) if (!is_array($v) && substr((string)$k, 0, 1) !== '_') $norm[mb_strtolower(preg_replace('/[\s_\-\[\]]+/u', '', (string)$k))] = trim((string)$v);
        foreach ($keys as $want) if (isset($norm[$want]) && $norm[$want] !== '') return $norm[$want]; // اسم الخانة بالظبط الأول
        foreach ($norm as $kk => $v) { if ($v === '' || ($keys[0] === 'name' && preg_match('/company|org|شركة|user/u', $kk))) continue; foreach ($keys as $want) if (mb_strpos($kk, $want) !== false) return $v; }
        return '';
    };
    $isAjax = $isJson || !empty($in['_ajax']); $isCall = ($in['_mode'] ?? '') === 'call';
    // خانة الفخ: لا نخبر الروبوت أنه كُشف، ونحفظ الرد «مشتبه به» لأن إضافة متصفح قد تملؤها لزائر حقيقي. أدوات الربط (JSON) لا ترى الخانة فلا تنطبق عليها
    $trap = !$isJson && pub_str($in, 'website_url', 200) !== ''; $trapEnd = function () use ($isAjax) { if ($isAjax) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => true, 'message' => t('شكرًا لك. وصلنا ردك.')], JSON_UNESCAPED_UNICODE)); } pub_notice(200, t('شكرًا لك. وصلنا ردك.')); };
    // الرد نفسه وصل من قبل (انقطع الاتصال قبل التأكيد): رسالة النجاح نفسها بلا حفظ ثانٍ
    $sid = $isJson ? '' : pub_sid(pub_str($in, '_sid', 24)); $okEnd = function () use ($cfg, $isAjax) { $m = trim((string)$cfg['thanks']) ?: t('شكرًا لك. وصلنا ردك.'); if ($isAjax) { header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => true, 'message' => $m], JSON_UNESCAPED_UNICODE)); } pub_notice(200, $m); };
    if (pub_sid_done($wid, $sid)) $okEnd();
    if (isset($in['_ts']) && pub_ts_bad($wid, pub_str($in, '_ts', 40)) === 'fast') $fail(429, t('أُرسل النموذج بسرعة كبيرة. انتظر ثانيتين وأرسله مرة أخرى.'));
    $clean = function ($v, $m) { return mb_substr(trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string)$v)), 0, $m); };
    $name = $clean($pick(['name', 'fullname', 'الاسم', 'اسم']), 255);
    $phone = $clean($pick(['phone', 'mobile', 'tel', 'whatsapp', 'رقم', 'موبايل', 'هاتف', 'جوال']), 40);
    $email = mb_strtolower($clean($pick(['email', 'mail', 'ايميل', 'إيميل', 'البريد']), 255));
    $company = $clean($pick(['company', 'organization', 'الشركة', 'شركة']), 255);
    $msg = $clean($pick(['message', 'msg', 'comment', 'notes', 'details', 'رسالة', 'ملاحظات', 'تفاصيل']), 1500);
    $page = $clean(is_scalar($in['_page'] ?? '') ? ($in['_page'] ?? $_SERVER['HTTP_REFERER'] ?? '') : '', 500); if (!preg_match('~^https?://~i', $page)) $page = '';
    if ($contact === 'req') {
        if ($phone === '' && $email === '') $fail(422, t('اكتب رقم جوالك أو بريدك الإلكتروني.'));
        if ($isCall && $phone === '') $fail(422, t('اكتب رقم جوالك.'));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { if ($phone === '') $fail(422, t('البريد الإلكتروني غير صحيح.')); $email = ''; }
        if ($phone !== '' && $email === '' && ai_as_workspace($wid, function () use ($phone) { return crm_norm_phone($phone); }) === '') $fail(422, t('رقم الجوال غير صحيح. اكتبه مع رمز الدولة، مثل: +9665xxxxxxxx'));
    }
    $utm = []; $q = []; parse_str((string)parse_url($page, PHP_URL_QUERY), $q);
    foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $u) { $v = pub_str($in, $u, 60) ?: pub_str($q, $u, 60) ?: pub_str($_GET, $u, 60); if ($v !== '') $utm[] = $u . '=' . $v; }
    $adc = adi_known((int)$wid, adi_camp(pub_str($in, 'utm_id', 60) ?: pub_str($q, 'utm_id', 60) ?: pub_str($_GET, 'utm_id', 60))); // رقم حملة Meta من رابط الإعلان
    if (strpos($page, 'p=lead_form') !== false || preg_match('~^[^?#]*/lead_form(\?|$)~', $page)) $page = ''; // النموذج فُتح لوحده: لا نسجّل رابطه لأن فيه الرمز
    // الإجابات: نتحقق من كلها أولًا، ولا نحفظ أي ملف قبل قبول الطلب كله
    $ans = []; $files = []; $fv = []; $pick1 = [];
    foreach ($questions as $qi => $qq) {
        // سؤال مشروط لم يتحقق شرطه: لا يُطلب ولا تُقبل إجابته. والمخفي لا يحقق شرط غيره
        if (!$isJson && isset($qq['if']) && !array_intersect($pick1[$qq['if']['k']] ?? [], $qq['if']['v'])) { if (($qq['t'] ?? '') === 'slot') unset($in['slot']); continue; }
        $t = $qq['t'] ?? 'select'; $at = $nm = $qq['n']; $raw = $in[$nm] ?? ($in['q_' . $qi] ?? ''); $v = '';
        if ($t !== 'multi' && !is_scalar($raw)) $raw = ''; $s1 = is_scalar($raw) ? trim((string)$raw) : '';
        if ($t === 'multi') $v = implode('، ', array_values(array_intersect($qq['o'], array_map('strval', array_filter((array)$raw, 'is_scalar')))));
        elseif (in_array($t, ['choice', 'select'], true)) $v = in_array($s1, $qq['o'], true) ? $s1 : '';
        elseif ($t === 'bool') { $en = (string)setting('ws_lang_' . $wid, '') === 'en'; $v = $s1 === 'yes' ? ($en ? 'Yes' : 'نعم') : ($s1 === 'no' ? ($en ? 'No' : 'لا') : ''); } // تُحفظ بلغة الشركة لا بلغة الزائر، فلا تختلط في السجل
        elseif ($t === 'number') { $nv = strtr($s1, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => ',', '،' => ',', ' ' => '']); // 1,000 ألف، و1,5 واحد ونصف. وأي تجميع آخر يُرفض ولا يُخمَّن
            if (preg_match('/^[-+]?\d{1,3}(,\d{2,3})*,\d{3}(\.\d+)?$/', $nv)) $nv = str_replace(',', '', $nv); elseif (preg_match('/^[-+]?\d+,\d+$/', $nv)) $nv = str_replace(',', '.', $nv);
            if ($s1 !== '' && (!is_numeric($nv) || strlen($nv) > 30 || !is_finite((float)$nv))) $fail(422, t('اكتب رقمًا صحيحًا في: %s', $qq['q'])); $v = $s1 === '' ? '' : $nv; }
        elseif ($t === 'date') { $v = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s1, $dm) && checkdate((int)$dm[2], (int)$dm[3], (int)$dm[1]) ? $s1 : ''; if ($s1 !== '' && $v === '') $fail(422, t('التاريخ غير صحيح في: %s', $qq['q'])); }
        elseif ($t === 'email') { $v = filter_var($s1, FILTER_VALIDATE_EMAIL) ? mb_strtolower($s1) : ''; if ($s1 !== '' && $v === '') $fail(422, t('البريد الإلكتروني غير صحيح في: %s', $qq['q'])); if ($email === '') $email = $v; }
        elseif ($t === 'phone') { $v = preg_match('/^\+?[\d\s()٠-٩.-]{6,24}$/u', $s1) ? $s1 : ''; if ($s1 !== '' && ($v === '' || !ai_as_workspace($wid, function () use ($v) { return crm_phone_ok($v); }))) $fail(422, t('رقم الجوال غير صحيح: %s', $qq['q'])); if ($phone === '') $phone = $v; }
        elseif ($t === 'file') { $fl = $_FILES[$nm] ?? null; if (is_array($fl) && ($fl['error'] ?? 4) !== UPLOAD_ERR_NO_FILE) { if (($fe = frm_check_file($fl)) !== '') $fail(422, $qq['q'] . ': ' . $fe); $files[$qi] = $fl; $v = '…'; } }
        elseif ($t === 'name') { $v = $clean($s1, 120); if (!$isJson && preg_match('~https?://|www\.|[<>]~iu', $v)) $fail(422, t('اكتب اسمك فقط، بلا روابط.')); if ($name === '') $name = $v; }
        elseif ($t === 'slot') $v = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', pub_str($in, 'slot', 16)) ? pub_str($in, 'slot', 16) : '';
        else $v = $clean($s1, $t === 'para' ? 2000 : 300);
        if ($v !== '') $pick1[$qq['k'] ?? ''] = $t === 'multi' ? array_values(array_intersect($qq['o'], array_map('strval', array_filter((array)$raw, 'is_scalar')))) : [$t === 'bool' ? $s1 : $v];
        if ($v !== '') $fv[$qi] = $v; elseif (!empty($qq['r']) && !$isCall && !$isJson) $fail(422, t('أجب عن: %s', $qq['q']));
        // النماذج القديمة تسأل عن الاسم والرقم والشركة بخانة نص عادية
        if ($F && $v !== '' && $t === 'text') { $qt = mb_strtolower($qq['q']);
            if ($phone === '' && preg_match('/جوال|هاتف|موبايل|تليفون|واتس|phone|mobile|whatsapp/u', $qt) && preg_match('/^\+?[\d\s()٠-٩.-]{6,24}$/u', $v)) { if (!ai_as_workspace($wid, function () use ($v) { return crm_phone_ok($v); })) $fail(422, t('رقم الجوال غير صحيح: %s', $qq['q'])); $phone = $v; }
            elseif ($company === '' && preg_match('/شرك|مؤسس|company/u', $qt)) $company = mb_substr($v, 0, 150);
            elseif ($name === '' && preg_match('/اسم|name/u', $qt)) $name = mb_substr($v, 0, 120); }
    }
    $at = ''; $slot = pub_str($in, 'slot', 16);
    if (!pub_lock($wid)) $fail(503, t('الخدمة مشغولة الآن. انتظر لحظات وأرسل مرة أخرى، وإجاباتك باقية.'));
    if (pub_sid_done($wid, $sid)) $okEnd(); // وصل أثناء انتظارنا
    if ($slot !== '' && (!$bk || !in_array($slot, $slots ? array_merge(...array_values($slots)) : [], true))) $fail(409, t('هذا الموعد محجوز أو غير متاح. اختر موعدًا آخر.'));
    $noLead = $F && (empty($F['lead']) || ($phone === '' && $email === ''));
    if ($noLead && $slot !== '') $fail(422, $phone === '' && $email === '' ? t('اكتب رقم جوالك أو بريدك لحجز الموعد.') : t('هذا النموذج لا يستقبل حجوزات حاليًا.'));
    $np = $phone !== '' ? ai_as_workspace($wid, function () use ($phone) { return crm_norm_phone($phone); }) : '';
    if ($slot !== '' && ai_as_workspace($wid, function () use ($wid, $np, $email) { return pub_upcoming($wid, $np, $email); }) >= 2) $fail(422, t('تعذّر حجز موعد آخر بهذه البيانات. تواصل معنا مباشرة.'));
    if (!$F && !$ans && !$fv && $phone === '' && $email === '') $fail(422, t('النموذج فارغ.'));
    if (pub_rate($wid, $isJson ? [] : [$np, $email], $isJson ? 60 : 8)) $fail(429, t('وصلتنا طلبات كثيرة من جهتك. حاول مرة أخرى بعد ساعة.')); // أدوات الربط ترسل كل ردودها من عنوان واحد
    if ($trap) {
        $a = $k = []; foreach ($fv as $qi => $v) { $qq = $questions[$qi]; $ty = $qq['t'] ?? ''; $a[$qq['q']] = $ty === 'slot' ? pub_when(new DateTime($v)) : ($ty === 'file' ? t('ملف لم يُحفظ') : $v); $k[$qq['q']] = $qq['k'] ?? ''; }
        ai_as_workspace($wid, function () use ($wid, $F, $name, $phone, $email, $company, $msg, $slot, $a, $k) { frm_spam_add($wid, $F ? (string)$F['id'] : '', ['name' => $name, 'phone' => $phone, 'email' => $email, 'company' => $company, 'note' => $msg, 'slot' => $slot, 'a' => $a, 'k' => $k]); }); $trapEnd();
    }
    // حد الردود: القفل يمنع تجاوز العدد عند إرسال نموذجين معًا
    $flk = $F && (int)$F['limit'] > 0 ? substr('frm_' . $wid . '_' . $F['id'], 0, 60) : '';
    if ($flk !== '') { try { $g = db()->prepare('SELECT GET_LOCK(?, 8)'); $g->execute([$flk]); $g->fetchColumn(); } catch (Throwable $e) {} $c2 = ai_as_workspace($wid, function () use ($wid, $F) { return frm_closed_reason($wid, $F); }); if ($c2 !== '') $fail(410, $c2); }
    $stored = []; $undo = function () use (&$stored, $wid) { foreach ($stored as $u) if (preg_match('/([a-f0-9]{32}\.[a-z0-9]{2,5})$/', $u, $m)) @unlink(UPLOADS_DIR . '/forms/' . $wid . '/' . $m[1]); };
    foreach ($files as $qi => $fl) { $v = ai_as_workspace($wid, function () use ($wid, $fl) { return frm_store_file($wid, $fl); }); if (strpos($v, '!') === 0) { $undo(); $fail(422, substr($v, 1)); } $stored[] = $fv[$qi] = $v; }
    $wl0 = (string)setting('ws_lang_' . $wid, '') ?: lang(); // سجل الشركة بلغتها لا بلغة الزائر
    ksort($fv); $resp = []; $keys = []; foreach ($fv as $qi => $v) { $qq = $questions[$qi]; if (($qq['t'] ?? '') === 'slot') $v = with_lang($wl0, function () use ($v) { return pub_when(new DateTime($v)); }); $ans[] = $qq['q'] . ': ' . $v; $resp[$qq['q']] = $v; $keys[$qq['q']] = $qq['k'] ?? ''; }
    try {
        if ($F) frm_db(); // قبل المعاملة
        $err1 = ai_as_workspace($wid, function () use ($name, $phone, $email, $company, $msg, $page, $utm, $adc, $isCall, $refLead, $ans, $slot, $bk, $wid, $F, $noLead, $resp, $keys, $stored, $sid, $wl0) { return with_lang($wl0, function () use ($name, $phone, $email, $company, $msg, $page, $utm, $adc, $isCall, $refLead, $ans, $slot, $bk, $wid, $F, $noLead, $resp, $keys, $stored, $sid) {
            if ($F && !$stored) { // إعادة إرسال الرد نفسه بعد انقطاع الشبكة: لا نسجله مرتين
                $dq = db()->prepare('SELECT r.answers, r.lead_id, l.phone, l.email FROM frm_responses r LEFT JOIN crm_leads l ON l.id = r.lead_id AND l.workspace_id = r.workspace_id WHERE r.workspace_id = ? AND r.form_id = ? AND r.created_at > ? ORDER BY r.id DESC LIMIT 5'); $dq->execute([$wid, (string)$F['id'], date('Y-m-d H:i:s', time() - 120)]);
                $np0 = $phone !== '' ? crm_norm_phone($phone) : '';
                if ($phone . $email !== '') foreach ($dq->fetchAll(PDO::FETCH_ASSOC) as $a0) {
                    if ($a0['answers'] !== json_encode($resp + ['_k' => $keys], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)) continue;
                    // شخصان قد يختاران الإجابات نفسها: الرد مكرر فقط إن كان من الرقم أو البريد نفسه
                    if (!$a0['lead_id'] || ($np0 !== '' && crm_norm_phone((string)$a0['phone']) === $np0) || ($email !== '' && mb_strtolower((string)$a0['email']) === $email)) return 'dup';
                }
            }
            $nLid = 0; $save = function (int $bid = 0, string $start = '') use ($name, $phone, $email, $company, $msg, $page, $utm, $adc, $isCall, $refLead, $ans, $slot, $bk, $wid, $F, $noLead, $resp, $keys, $sid, &$nLid) {
                $lid = 0; pub_sid_put($wid, $sid);
                if (!$noLead) {
                    $l = crm_lead_upsert(['public' => 1, 'source' => $adc !== '' ? 'ads' : 'form', 'name' => $name !== '' ? $name : ($email ?: $phone), 'phone' => $phone, 'email' => $email, 'company' => $company, 'owner_id' => null]);
                    $lid = (int)($l['id'] ?? 0); if (!$lid) throw new RuntimeException('no lead');
                    if ($page !== '' && empty($l['src_url'])) db()->prepare('UPDATE crm_leads SET src_url = ? WHERE id = ? AND workspace_id = ?')->execute([$page, $lid, $wid]);
                    if ($adc !== '') db()->prepare('UPDATE crm_leads SET ad_campaign = COALESCE(ad_campaign, ?) WHERE id = ? AND workspace_id = ?')->execute([$adc, $lid, $wid]);
                    $camp = ''; foreach ($utm as $u) if (strpos($u, 'utm_campaign=') === 0) $camp = (string)preg_replace('/[^A-Za-z0-9]/', '', substr($u, 13));
                    if ($camp !== '') db()->prepare('UPDATE crm_leads SET link_code = COALESCE(link_code, ?) WHERE id = ? AND workspace_id = ?')->execute([substr($camp, 0, 16), $lid, $wid]);
                    db()->prepare('UPDATE crm_leads SET next_at = COALESCE(next_at, NOW()), next_note = COALESCE(next_note, ?) WHERE id = ? AND workspace_id = ?')->execute([$isCall ? note('📞 طلب مكالمة. اتصل به الآن') : note('أرسل نموذج الموقع. تواصل معه'), $lid, $wid]);
                    // الإحالة تُحسب لعميل جديد فقط، والبرنامج مفعّل، والمُحيل موجود
                    $rn = $refLead && $refLead !== $lid && empty($l['merged']) && !empty(cap_ref_cfg($wid)['on']) ? crm_lead($refLead) : null;
                    if ($rn) { $ru = db()->prepare('UPDATE crm_leads SET referred_by = ? WHERE id = ? AND workspace_id = ? AND referred_by IS NULL'); $ru->execute([$refLead, $lid, $wid]); if (!$ru->rowCount()) $rn = null; }
                    if ($rn) { crm_act_add($lid, 'note', note_list(['🤝 ', note('جاء بإحالة من %s', note_raw((string)($rn['name'] ?? '')))], '')); crm_act_add($refLead, 'note', note_list(['🤝 ', note('أحال عميلًا جديدًا: %s', note_raw($name !== '' ? $name : $phone))], '')); }
                    if (($dn = pub_diff_note($l, $name, $phone, $email)) !== '') crm_act_add($lid, 'note', $dn);
                    if ($ans) crm_act_add($lid, 'note', note_list(['🎯 ', !empty($F['title']) ? note_raw((string)$F['title']) : note('أسئلة التأهيل'), "\n" . implode("\n", $ans)], ''));
                    if ($bid) pub_book_lead($wid, $bid, $l, $start, new DateTime($slot, new DateTimeZone($bk['tz'])), (int)$bk['cfg']['len']);
                    crm_act_add($lid, 'note', note_list(['🌐 ', note('نموذج الموقع'), ($msg !== '' ? ': “' . $msg . '”' : '') . ($page !== '' ? "\n" . $page : '') . ($utm ? "\n" . implode(' · ', $utm) : '')], ''));
                }
                if ($F) frm_add_response($wid, (string)$F['id'], $lid, $resp, $keys); $nLid = $lid;
            };
            if ($slot !== '') { if (!pub_reserve($wid, $bk['cfg'], $slot, $save)) return 'slot'; if ($F) { frm_notify($F, $nLid); frm_mails($wid, $F, $email); } return ''; }
            db()->beginTransaction(); try { $save(); db()->commit(); } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); throw $e; }
            if ($F) { frm_notify($F, $nLid); frm_mails($wid, $F, $email); }
            return '';
        }); });
    } catch (Throwable $e) { $undo(); error_log('lead_form: ' . $e->getMessage()); $fail(500, t('تعذّر حفظ ردك الآن. لم يُرسل شيء، حاول مرة أخرى.')); }
    if ($err1 === 'slot') { $undo(); $fail(409, t('حُجز هذا الموعد قبل لحظات. اختر موعدًا آخر.')); }
    if ($flk !== '') { try { $g = db()->prepare('SELECT RELEASE_LOCK(?)'); $g->execute([$flk]); $g->fetchColumn(); } catch (Throwable $e) {} }
    $lps = pub_str($_GET, 'lp', 40); if ($err1 !== 'dup' && $lps !== '' && !current_user() && in_array($lps, array_column(array_filter(lp_list($wid), 'is_array'), 'slug'), true)) lp_hit('lpc', $wid, $lps); // تسجيل من صفحة هبوط
    if ($err1 !== 'dup' && $count && !$isJson && isset($in['_ts'])) ai_as_workspace($wid, function () use ($wid, $F) { frm_hit($wid, (string)$F['id'], 'd'); });
    $thanks = trim((string)$cfg['thanks']) ?: ($phone === '' && $email === '' ? t('شكرًا لك. وصلنا ردك.') : t('شكرًا لك! سنتواصل معك قريبًا.'));
    if ($isJson || !empty($in['_ajax'])) { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok' => true, 'message' => $thanks], JSON_UNESCAPED_UNICODE); exit; }
    $done = $thanks;
}
$lang = is_rtl() ? 'ar' : 'en';
?><!doctype html>
<html lang="<?= e($lang) ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title><?= e($cfg['title'] ?: t('تواصل معنا')) ?></title>
<style>
<?= pub_font() ?>:root{--c:<?= e($color) ?>;--ci:<?= pub_ink($color) ?>;--ct:<?= pub_ink_on_white($color) ?>}*{box-sizing:border-box}body{margin:0;font-family:"Pub",system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif;background:transparent;color:#081510}
form,.done{max-width:440px;margin:0 auto;padding:16px;display:grid;gap:10px}h1,h2{margin:0 0 4px;font-size:18px}
input,textarea,select{width:100%;border:1px solid #CCD7D0;border-radius:10px;padding:10px 12px;font:inherit;font-size:16px;background:#fff}input:focus,textarea:focus{outline:2px solid var(--c);border-color:transparent}
button{border:0;border-radius:10px;padding:11px;font:inherit;font-weight:600;color:var(--ci);background:var(--c);cursor:pointer}button:disabled{opacity:.6}
.bk{display:grid;gap:8px;border:1px solid #DDE5E0;border-radius:12px;padding:12px}.bk b{font-size:14px}
.days{display:flex;gap:6px;overflow-x:auto;padding-bottom:2px}.day{flex:none;display:grid;gap:2px;justify-items:center;min-width:58px;padding:7px 8px;border:1px solid #DDE5E0;border-radius:10px;background:#fff;color:#081510;font-size:13px;font-weight:600}.day small{font-weight:400;color:#5C6862}.day.on{border-color:var(--c);background:var(--c);color:var(--ci)}.day.on small{color:var(--ci)}
.slots{display:grid;grid-template-columns:repeat(auto-fill,minmax(84px,1fr));gap:6px}.slots[hidden]{display:none}.slots label{border:1px solid #DDE5E0;border-radius:9px;padding:7px;text-align:center;font-size:13px;cursor:pointer;background:#fff}.slots label{position:relative}.slots input{position:absolute;inset:0;opacity:0;margin:0;padding:0;cursor:pointer}.slots label:has(input:focus-visible),.day:focus-visible,button:focus-visible{outline:3px solid var(--c);outline-offset:2px}.sr{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}.slots label:has(input:checked){background:var(--c);border-color:var(--c);color:var(--ci)}
.hp{position:fixed;top:0;inset-inline-start:0;opacity:0;pointer-events:none;width:1px;height:1px;overflow:hidden}.err{color:#b91c1c;font-size:13px;min-height:1em}.done{text-align:center;font-size:16px;padding:32px 16px}
.lfd{margin:-2px 0 6px;font-size:13px;opacity:.75;line-height:1.7}.lfq{display:flex;flex-direction:column;gap:6px;text-align:start}.lfq-l{font-weight:600;font-size:14px}.lfq-req{color:#dc2626}.lfq-h{font-size:12px;opacity:.7}.lfq-opts{display:flex;flex-direction:column;gap:6px}.lfq-row{flex-direction:row}.lfq-o{display:flex;align-items:center;gap:8px;border:1px solid #e3e8e5;border-radius:12px;padding:10px 12px;cursor:pointer;font-size:14px}.lfq-o input{width:auto!important;margin:0;accent-color:var(--c,#078248)}.lfq-o:has(input:checked){border-color:var(--c,#078248);background:color-mix(in srgb,var(--c,#078248) 8%,#fff)}.lfq-row .lfq-o{flex:1}

/* ===== نماذج: تصميم حديث تفاعلي ===== */
body.fx{background:linear-gradient(180deg,color-mix(in srgb,var(--c) 10%,#fff) 0,#F6F8F6 320px);min-height:100vh;font-family:"Pub",system-ui,-apple-system,"Segoe UI",Tahoma,sans-serif}
body.fx.pv{background:#F6F8F6}
.fx .fxbar{position:sticky;top:0;z-index:5;height:4px;background:rgba(8,21,16,.06)}.fx .fxbar i{display:block;height:100%;width:0;background:var(--c);transition:width .45s cubic-bezier(.2,.8,.2,1);border-radius:0 4px 4px 0}
.fx form,.fx .done{max-width:680px;padding:28px 16px 40px;gap:14px}
.fx .fxh{background:#fff;border:1px solid #E3EAE5;border-radius:20px;padding:26px 24px 20px;position:relative;overflow:hidden;animation:fxin .5s both}
.fx .fxh::before{content:"";position:absolute;inset:0 0 auto 0;height:8px;background:var(--c)}
.fx .fxh h1{font-size:26px;font-weight:700;letter-spacing:-.01em;margin:6px 0 6px;line-height:1.35}.fx .fxh .lfd{margin:0;font-size:14.5px;opacity:.7}
.fx .fxh small{display:block;margin-top:12px;font-size:12px;color:#B42318}
.fx form{counter-reset:q}
.fx .lfq{counter-increment:q;background:#fff;border:1px solid #E3EAE5;border-radius:18px;padding:20px 22px;gap:10px;transition:border-color .2s,box-shadow .25s,transform .25s;animation:fxin .45s both;position:relative}
.fx .lfq:nth-of-type(2){animation-delay:.04s}.fx .lfq:nth-of-type(3){animation-delay:.08s}.fx .lfq:nth-of-type(4){animation-delay:.12s}.fx .lfq:nth-of-type(5){animation-delay:.16s}.fx .lfq:nth-of-type(n+6){animation-delay:.2s}
.fx .lfq:focus-within{border-color:var(--c);box-shadow:0 0 0 4px color-mix(in srgb,var(--c) 14%,transparent);transform:translateY(-1px)}
.fx .lfq.ok{border-color:color-mix(in srgb,var(--c) 45%,#E3EAE5)}
.fx .lfq-l{display:flex;align-items:flex-start;gap:10px;font-size:16px;font-weight:600;line-height:1.5}
.fx .lfq-l::before{content:counter(q);flex:none;display:inline-grid;place-items:center;width:26px;height:26px;border-radius:8px;background:color-mix(in srgb,var(--c) 6%,#fff);color:var(--ct);font-size:12.5px;font-weight:700;margin-top:1px;transition:.2s}
.fx .lfq.ok .lfq-l::before{content:"✓";background:var(--c);color:var(--ci)}
.fx .lfq-h{font-size:13px;opacity:.6;margin-top:-4px;padding-inline-start:36px}
.fx input:not([type=radio]):not([type=checkbox]):not([type=file]),.fx textarea,.fx select{border:0;border-bottom:2px solid #DDE5E0;border-radius:10px 10px 0 0;background:#F6F8F6;padding:12px 14px;font-size:16px;transition:border-color .2s,background .2s}
.fx input:focus,.fx textarea:focus,.fx select:focus{outline:0;border-bottom-color:var(--c);background:color-mix(in srgb,var(--c) 5%,#fff)}
.fx .lfq-opts{gap:8px}.fx .lfq-row{display:grid;grid-template-columns:1fr 1fr}
.fx .lfq-o{border:1.5px solid #E3EAE5;border-radius:14px;padding:12px 14px;cursor:pointer;transition:border-color .15s,background .15s,transform .1s;user-select:none}
.fx .lfq-o:hover{border-color:color-mix(in srgb,var(--c) 50%,#E3EAE5);background:#FAFCFA}.fx .lfq-o:active{transform:scale(.99)}
.fx .lfq-o input{appearance:none;-webkit-appearance:none;padding:0;width:20px!important;height:20px;flex:none;margin:0;border:2px solid #B9C6BE;border-radius:50%;display:grid;place-items:center;transition:.15s;background:#fff}
.fx .lfq-o input[type=checkbox]{border-radius:6px}
.fx .lfq-o input:checked{border-color:var(--c);background:var(--c);box-shadow:inset 0 0 0 3px #fff}.fx .lfq-o input[type=checkbox]:checked{box-shadow:none;background:var(--c) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='3.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 12l5 5L20 7'/%3E%3C/svg%3E") center/14px no-repeat}
.fx .lfq-o:has(input:checked){border-color:var(--c);background:color-mix(in srgb,var(--c) 7%,#fff);font-weight:600}
.fx .fxdrop{display:flex;flex-direction:column;align-items:center;gap:6px;padding:22px;border:2px dashed #CCD7D0;border-radius:14px;background:#FAFCFA;cursor:pointer;text-align:center;transition:.2s;font-size:14px}
.fx .fxdrop b{color:var(--ct)}.fx .fxdrop small{opacity:.6;font-size:12px}.fx .fxdrop.hot{border-color:var(--c);background:color-mix(in srgb,var(--c) 7%,#fff)}.fx .fxdrop.has{border-style:solid;border-color:var(--c)}
.fx .fxdrop input{position:absolute;opacity:0;width:1px;height:1px;pointer-events:none}
.fx .bk{border:0;padding:0;gap:12px}.fx .day{min-width:72px;padding:10px 8px;border-radius:14px;border:1.5px solid #E3EAE5;transition:.15s}.fx .day:hover{border-color:var(--c)}
.fx .days{gap:8px;padding:2px 2px 8px;scrollbar-width:thin}.fx .slots{grid-template-columns:repeat(auto-fill,minmax(100px,1fr));gap:8px}.fx .slots label{padding:10px;border-radius:12px;border:1.5px solid #E3EAE5;font-weight:600;transition:.15s}.fx .slots label:hover{border-color:var(--c)}
.fx #sb{margin-top:6px;padding:15px;border-radius:14px;font-size:16px;font-weight:700;box-shadow:0 8px 20px -8px color-mix(in srgb,var(--c) 70%,transparent);transition:transform .15s,box-shadow .2s,filter .2s}
.fx #sb:hover{transform:translateY(-1px);filter:brightness(1.05)}.fx #sb:active{transform:translateY(0)}.fx #sb.ld{color:transparent;position:relative}.fx #sb.ld::after{content:"";position:absolute;inset:0;margin:auto;width:20px;height:20px;border:2.5px solid var(--ci);border-top-color:transparent;border-radius:50%;animation:fxsp .7s linear infinite}
.fx .err{text-align:center;font-weight:600}
.fx .done{background:#fff;border:1px solid #E3EAE5;border-radius:22px;margin:40px auto;padding:44px 24px;animation:fxin .5s both;display:flex;flex-direction:column;align-items:center;gap:14px;font-size:17px;font-weight:600;max-width:520px}
.fx .done .ck{width:72px;height:72px;border-radius:50%;background:var(--c);display:grid;place-items:center;animation:fxpop .5s cubic-bezier(.2,1.6,.4,1) both}
.fx .done .ck svg{width:36px;height:36px;stroke:var(--ci);stroke-width:3.5;fill:none;stroke-dasharray:30;stroke-dashoffset:30;animation:fxdraw .45s .25s forwards}
.lfq[hidden]{display:none!important}
.fx .shake{animation:fxsh .4s}
@keyframes fxin{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:none}}@keyframes fxsp{to{transform:rotate(360deg)}}@keyframes fxpop{from{transform:scale(0)}to{transform:scale(1)}}@keyframes fxdraw{to{stroke-dashoffset:0}}@keyframes fxsh{20%,60%{transform:translateX(-6px)}40%,80%{transform:translateX(6px)}}
@media (max-width:520px){.fx .fxh h1{font-size:21px}.fx .lfq{padding:16px}.fx .lfq-row{grid-template-columns:1fr}}
@media (prefers-reduced-motion:reduce){.fx *{animation:none!important;transition:none!important}}
html.emb body{min-height:0!important}.done{outline:0}.pk{font-size:14px;font-weight:600;margin:0;display:flex;gap:10px;flex-wrap:wrap;align-items:center}.pk:empty{display:none}.pk button{background:none;color:inherit;text-decoration:underline;padding:4px;font-weight:400;font-size:13px}
.lfq-x{justify-self:start;align-self:flex-start;background:none!important;color:#424E48;text-decoration:underline;padding:6px 4px;font-weight:400;font-size:13px}.lfq-x[hidden]{display:none}.lfq-e{margin:8px 0 0;color:#B42318;font-size:14px;font-weight:700}
</style><script<?= csp_nz() ?>>if(parent!==window)document.documentElement.className='emb';</script></head><body<?= $F ? ' class="fx' . (!empty($_GET['pv']) ? ' pv' : '') . '"' : '' ?>>
<?php if (!empty($done)): ?><div class="done" role="status">✓ <?= nl2br(e($done)) ?></div><?php elseif ($closed !== ''): ?><div class="done"><?= e($closed) ?></div><?php else: ?>
<?php if ($F): ?><div class="fxbar"><i id="pb"></i></div><?php endif; ?>
<form method="post" id="f" enctype="multipart/form-data">
  <?php if ($F): ?><div class="fxh"><h1><?= e($cfg['title']) ?></h1><?php if (trim((string)($cfg['desc'] ?? '')) !== ''): ?><p class="lfd"><?= nl2br(e($cfg['desc'])) ?></p><?php endif; ?><small>* <?= e(t('يشير إلى سؤال مطلوب')) ?></small></div><?php else: ?>
  <?php if (trim((string)$cfg['title']) !== ''): ?><h1><?= e($cfg['title']) ?></h1><?php endif; ?><?php if (trim((string)($cfg['desc'] ?? '')) !== ''): ?><p class="lfd"><?= nl2br(e($cfg['desc'])) ?></p><?php endif; ?><?php endif; ?>
  <?php if ($refLead): $rc = cap_ref_cfg($wid); $rl = ai_as_workspace($wid, function () use ($refLead) { return crm_lead($refLead); }); if (!empty($rc['on']) && $rl): ?>
    <div style="margin:0 0 14px;padding:12px 14px;border-radius:14px;background:linear-gradient(120deg,<?= e($color) ?>1a,<?= e($color) ?>0d);border:1px solid <?= e($color) ?>40"><b style="display:block">🤝 <?= e(t('رشّحك لنا %s', first_name((string)$rl['name']))) ?></b><?php if (trim((string)$rc['get']) !== ''): ?><span style="font-size:14px"><?= e(t('هدية لك: %s', $rc['get'])) ?></span><?php endif; ?></div>
  <?php endif; endif; ?>
  <?php if ($contact !== 'off'): ?><input name="name" maxlength="255" aria-label="<?= e(t('الاسم')) ?>" placeholder="<?= e(t('الاسم')) ?>" autocomplete="name" dir="auto">
  <input name="phone" type="tel" maxlength="40" dir="ltr" aria-label="<?= e(t('رقم الجوال أو واتساب')) ?>" placeholder="<?= e(t('رقم الجوال أو واتساب')) ?>" autocomplete="tel"><?php endif; ?>
  <?php if ($mode === 'call'): ?><input type="hidden" name="_mode" value="call"><?php else: ?>
  <?php if ($contact !== 'off'): ?><input name="email" type="email" maxlength="255" dir="ltr" aria-label="<?= e(t('البريد الإلكتروني')) ?>" placeholder="<?= e(t('البريد الإلكتروني')) ?>" autocomplete="email"><?php endif; ?>
  <?php foreach ($questions as $qi => $qq): $t = $qq['t'] ?? 'select'; $rq = !empty($qq['r']) ? ' required' : ''; $nm = $qq['n']; $lb = 'lq' . $qi; $al = ' aria-labelledby="' . $lb . '"' . (!empty($qq['h']) ? ' aria-describedby="' . $lb . 'h"' : ''); ?>
  <div class="lfq" data-k="<?= e((string)($qq['k'] ?? '')) ?>"<?= isset($qq['if']) ? ' data-if="' . e(json_encode($qq['if'], JSON_UNESCAPED_UNICODE)) . '"' : '' ?>>
    <div class="lfq-l" id="<?= $lb ?>"><?= e($qq['q']) ?><?php if (!empty($qq['r'])): ?> <span class="lfq-req">*</span><?php endif; ?></div>
    <?php if (!empty($qq['h'])): ?><div class="lfq-h" id="<?= $lb ?>h"><?= e($qq['h']) ?></div><?php endif; ?>
    <?php if ($t === 'select'): ?><select name="<?= $nm ?>"<?= $al . $rq ?>><option value=""><?= e(t('اختر')) ?></option><?php foreach ($qq['o'] as $o): ?><option><?= e($o) ?></option><?php endforeach; ?></select>
    <?php elseif ($t === 'choice' || $t === 'multi'): ?><div class="lfq-opts" role="<?= $t === 'multi' ? 'group' : 'radiogroup' ?>"<?= $al ?><?= $t === 'multi' && !empty($qq['r']) ? ' data-need' : '' ?>><?php foreach ($qq['o'] as $k => $o): ?><label class="lfq-o"><input type="<?= $t === 'multi' ? 'checkbox' : 'radio' ?>" name="<?= $nm . ($t === 'multi' ? '[]' : '') ?>" value="<?= e($o) ?>"<?= ($t === 'choice' && $k === 0) ? $rq : '' ?>><span><?= e($o) ?></span></label><?php endforeach; ?></div>
    <?php elseif ($t === 'bool'): ?><div class="lfq-opts lfq-row" role="radiogroup"<?= $al ?>><label class="lfq-o"><input type="radio" name="<?= $nm ?>" value="yes"<?= $rq ?>><span><?= e(t('نعم')) ?></span></label><label class="lfq-o"><input type="radio" name="<?= $nm ?>" value="no"><span><?= e(t('لا')) ?></span></label></div>
    <?php elseif ($t === 'slot'): ?><?php if ($bk && $slots): $btz = new DateTimeZone($bk['tz']); ?><div class="bk" role="group"<?= $al ?><?= !empty($qq['r']) ? ' data-need="slot"' : '' ?>>
    <div class="lfq-h" style="padding:0"><?= e(t('الأوقات بتوقيت %s', $bk['tz'])) ?></div>
    <div class="days" id="days"><?php $i = 0; foreach ($slots as $d => $list): $dt = new DateTime($d, $btz); ?><button type="button" class="day<?= $i ? '' : ' on' ?>" aria-pressed="<?= $i++ ? 'false' : 'true' ?>" data-d="<?= e($d) ?>"><?= e(fmt_date_loc($dt, 'D')) ?><small><?= e($dt->format('j') . ' ' . fmt_date_loc($dt, 'M')) ?></small></button><?php endforeach; ?></div>
    <?php $i = 0; foreach ($slots as $d => $list): ?><div class="slots" data-for="<?= e($d) ?>" <?= $i++ ? 'hidden' : '' ?>><?php foreach ($list as $k => $sl): ?><label><input type="radio" name="slot" value="<?= e($sl) ?>"><span><?= e(pub_time(new DateTime($sl, $btz))) ?></span></label><?php endforeach; ?></div><?php endforeach; ?>
    </div><?php else: ?><div class="lfq-h"><?= e(t('لا توجد مواعيد متاحة حاليًا.')) ?></div><?php endif; ?>
    <?php elseif ($t === 'para'): ?><textarea name="<?= $nm ?>" rows="3" maxlength="2000" dir="auto"<?= $al . $rq ?>></textarea>
    <?php elseif ($t === 'phone'): ?><input name="<?= $nm ?>" type="tel" maxlength="24" dir="ltr" autocomplete="tel" inputmode="tel" placeholder="+966 5x xxx xxxx"<?= $al . $rq ?>>
    <?php elseif ($t === 'file'): ?><label class="fxdrop"><input name="<?= $nm ?>" type="file" accept="<?= e('.' . implode(',.', frm_file_exts())) ?>"<?= $al . $rq ?>><span><b><?= e(t('اختر ملفًا')) ?></b> <?= e(t('أو اسحبه هنا')) ?></span><small data-fn><?= e(t('PDF، صور، Word، Excel… حتى %s ميجابايت', frm_max_mb())) ?></small></label>
    <?php elseif ($t === 'name'): ?><input name="<?= $nm ?>" type="text" maxlength="120" dir="auto" autocomplete="name"<?= $al . $rq ?>>
    <?php else: ?><input name="<?= $nm ?>" type="<?= $t === 'date' ? 'date' : ($t === 'email' ? 'email' : 'text') ?>" maxlength="300" dir="auto"<?= $t === 'number' ? ' inputmode="decimal" pattern="\s*[\-+]?[0-9٠-٩][0-9٠-٩.,٫٬، ]*"' : '' ?><?= $al . $rq ?>>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php if (!empty($cfg['company'])): ?><input name="company" maxlength="255" dir="auto" aria-label="<?= e(t('الشركة (اختياري)')) ?>" placeholder="<?= e(t('الشركة (اختياري)')) ?>" autocomplete="organization"><?php endif; ?>
  <?php if (!empty($cfg['message'])): ?><textarea name="message" rows="3" maxlength="1500" dir="auto" aria-label="<?= e(t('كيف نساعدك؟ (اختياري)')) ?>" placeholder="<?= e(t('كيف نساعدك؟ (اختياري)')) ?>"></textarea><?php endif; ?>
  <?php endif; ?>
  <?php if (!$F && $bk && $slots): $btz = new DateTimeZone($bk['tz']); ?>
  <div class="bk"><b>📅 <?= e(t('احجز موعدًا (اختياري)')) ?></b>
    <div class="days" id="days"><?php $i = 0; foreach ($slots as $d => $list): $dt = new DateTime($d, $btz); ?><button type="button" class="day<?= $i ? '' : ' on' ?>" aria-pressed="<?= $i++ ? 'false' : 'true' ?>" data-d="<?= e($d) ?>"><?= e(fmt_date_loc($dt, 'D')) ?><small><?= e($dt->format('j') . ' ' . fmt_date_loc($dt, 'M')) ?></small></button><?php endforeach; ?></div>
    <?php $i = 0; foreach ($slots as $d => $list): ?><div class="slots" data-for="<?= e($d) ?>" <?= $i++ ? 'hidden' : '' ?>><?php foreach ($list as $sl): ?><label><input type="radio" name="slot" value="<?= e($sl) ?>"><span><?= e(pub_time(new DateTime($sl, $btz))) ?></span></label><?php endforeach; ?></div><?php endforeach; ?>
  </div>
  <?php endif; ?>
  <div class="hp" aria-hidden="true"><input name="website_url" tabindex="-1" autocomplete="off"></div>
  <input type="hidden" name="_page" id="pg"><input type="hidden" name="_ts" value="<?= e(pub_ts($wid)) ?>"><input type="hidden" name="_sid" value="<?= bin2hex(random_bytes(12)) ?>">
  <button id="sb"><?= $mode === 'call' ? e(t('اطلب مكالمة')) : e(t('إرسال')) ?></button><div class="err" id="er" role="alert"></div>
</form>
<script<?= csp_nz() ?>>
function H(s){return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/\n/g,'<br>');}
(function(){var f=document.getElementById('f'),pg=document.getElementById('pg');try{pg.value=/utm_(campaign|id)=/.test(location.search)?location.href:(document.referrer||location.href);}catch(e){}
<?php if ($count): ?>var ht=function(k){try{var sk='lf_<?= e((string)$F['id']) ?>_'+k;try{if(sessionStorage.getItem(sk))return;sessionStorage.setItem(sk,'1');}catch(e){}fetch(location.href.split('#')[0]+'&hit='+k,{method:'POST',keepalive:true});}catch(e){}};ht('v');f.addEventListener('input',function(){ht('s');},{once:true});<?php endif; ?>
var dy=document.getElementById('days');if(dy)dy.addEventListener('click',function(e){var d=e.target.closest('.day');if(!d)return;dy.querySelectorAll('.day').forEach(function(x){x.classList.toggle('on',x===d);x.setAttribute('aria-pressed',x===d?'true':'false');});f.querySelectorAll('.slots').forEach(function(x){x.hidden=x.dataset.for!==d.dataset.d;});});
// الموعد المختار يبقى ظاهرًا ويمكن إلغاؤه
var bk=f.querySelector('.bk');if(bk){var pk=document.createElement('p');pk.className='pk';pk.setAttribute('aria-live','polite');bk.appendChild(pk);f.addEventListener('change',function(){var c=f.querySelector('[name=slot]:checked');pk.textContent='';if(!c)return;var d=bk.querySelector('.day[data-d="'+c.value.slice(0,10)+'"]');pk.append(<?= json_encode(t('الموعد المختار:'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>+' '+(d?d.firstChild.textContent+' '+d.querySelector('small').textContent+'، ':'')+c.nextElementSibling.textContent);var x=document.createElement('button');x.type='button';x.textContent=<?= json_encode(t('إلغاء الاختيار'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;x.onclick=function(){c.checked=false;c.dispatchEvent(new Event('change',{bubbles:true}));};pk.append(x);});}
// مسودة على جهاز الزائر حتى يرسل: تحديث الصفحة لا يمسح ما كتبه. الملفات لا تُحفظ
var DK='lfd_<?= $F ? e((string)$F['id']) : $wid ?>_'+location.search.replace(/[^\w]/g,'').slice(-80);
try{var sv=JSON.parse(sessionStorage.getItem(DK)||'null');if(sv)[].forEach.call(f.elements,function(x){if(!x.name||x.type==='hidden'||x.type==='file'||x.name==='website_url'||!sv[x.name])return;if(x.type==='radio'||x.type==='checkbox')x.checked=sv[x.name].indexOf(x.value)>-1;else x.value=sv[x.name][0];});}catch(e){}
function keep(){var o={};[].forEach.call(f.elements,function(x){if(!x.name||x.type==='hidden'||x.type==='file'||x.name==='website_url'||((x.type==='radio'||x.type==='checkbox')&&!x.checked)||!x.value)return;(o[x.name]=o[x.name]||[]).push(x.value);});try{sessionStorage.setItem(DK,JSON.stringify(o));}catch(e){}}
f.addEventListener('input',keep);f.addEventListener('change',keep);setTimeout(function(){f.dispatchEvent(new Event('change'));},0);
if(parent!==window&&window.ResizeObserver)new ResizeObserver(function(){try{parent.postMessage({aipushFormH:document.body.scrollHeight},'*');}catch(e){}}).observe(document.body);
f.addEventListener('submit',function(e){e.preventDefault();var b=document.getElementById('sb'),er=document.getElementById('er');er.textContent='';[].forEach.call(f.querySelectorAll('.lfq-e'),function(x){x.remove();});
if(<?= $contact === 'req' ? 'true' : 'false' ?>&&f.phone&&!f.phone.value.trim()&&(!f.email||!f.email.value.trim())){er.textContent=<?= json_encode(t('اكتب رقم جوالك أو بريدك الإلكتروني.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;return;}
var nd=[].filter.call(f.querySelectorAll('[data-need]'),function(x){return !x.closest('[hidden].lfq')&&!x.querySelector('input:checked');})[0];if(nd){er.textContent=nd.dataset.need==='slot'?<?= json_encode(t('اختر موعدًا من المواعيد المتاحة.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>:<?= json_encode(t('اختر إجابة واحدة على الأقل.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;nd.scrollIntoView({block:'center'});(nd.querySelector('.slots:not([hidden]) input')||nd.querySelector('input')).focus();return;}
var bg=[].filter.call(f.querySelectorAll('input[type=file]'),function(x){return x.files&&x.files[0]&&x.files[0].size><?= frm_max_mb() * 1048576 ?>;})[0];if(bg){er.textContent=<?= json_encode(t('حجم الملف أكبر من %s ميجابايت.', frm_max_mb()), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;bg.focus();return;}
if(b.disabled)return;var NE=<?= json_encode(t('تعذّر الإرسال. تحقق من الاتصال وحاول مرة أخرى، وإجاباتك باقية كما هي.'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;var fd=new FormData(f);fd.append('_ajax','1');b.disabled=true;b.classList.add('ld');
fetch(location.href,{method:'POST',body:fd}).then(function(r){return r.json().then(function(j){j.st=r.status;return j;});}).then(function(r){if(!r.ok){var tk=r.st===409&&f.querySelector('[name=slot]:checked');if(tk){var bx=tk.closest('.slots');tk.closest('label').remove();if(!bx.querySelector('input')){var dd=dy&&dy.querySelector('[data-d="'+bx.dataset.for+'"]');bx.remove();if(dd)dd.remove();var nx=dy&&dy.querySelector('.day');if(nx)nx.click();}f.dispatchEvent(new Event('change'));}b.disabled=false;b.classList.remove('ld');er.textContent=r.error||NE;var bad=r.at&&[].filter.call(f.elements,function(x){return x.name===r.at||x.name===r.at+'[]';})[0],bq=bad&&bad.closest('.lfq');if(bq){er.textContent='';var be=document.createElement('p');be.className='lfq-e';be.setAttribute('role','alert');be.textContent=r.error;bq.appendChild(be);bq.scrollIntoView({block:'center'});bad.focus({preventScroll:true});bq.addEventListener('input',function(){be.remove();},{once:true});}b.classList.add('shake');setTimeout(function(){b.classList.remove('shake');},450);return;}
f.outerHTML=document.body.classList.contains('fx')?'<div class="done" role="status"><span class="ck"><svg viewBox="0 0 24 24"><path d="M5 12l5 5L20 7"/></svg></span>'+H(r.message)+'</div>':'<div class="done" role="status">✓ '+H(r.message)+'</div>';var pb=document.querySelector('.fxbar i');if(pb)pb.style.width='100%';try{sessionStorage.removeItem(DK);}catch(e){}var dn=document.querySelector('.done');dn.tabIndex=-1;dn.focus();if(parent===window)scrollTo(0,0);try{parent.postMessage({aipushLead:true},'*');}catch(e){}}).catch(function(){b.disabled=false;b.classList.remove('ld');er.textContent=NE;});});})();
// سؤال اختياري باختيار واحد: يمكن التراجع عن الاختيار
(function(){var f=document.getElementById('f');if(!f)return;[].forEach.call(f.querySelectorAll('.lfq [role=radiogroup]'),function(g){if(g.querySelector('[required]'))return;var x=document.createElement('button');x.type='button';x.className='lfq-x';x.hidden=true;x.textContent=<?= json_encode(t('إلغاء الاختيار'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;g.after(x);
f.addEventListener('change',function(){x.hidden=!g.querySelector('input:checked');});x.onclick=function(){var c=g.querySelector('input:checked');if(!c)return;c.checked=false;c.dispatchEvent(new Event('change',{bubbles:true}));g.querySelector('input').focus();};});})();
// الأسئلة المشروطة: المخفي يُعطَّل فلا يُطلب ولا يُرسل، وتبقى إجابته إن عاد
(function(){var f=document.getElementById('f');if(!f)return;var cs=[].slice.call(f.querySelectorAll('.lfq[data-if]'));if(!cs.length)return;
function run(){cs.forEach(function(q){var c=JSON.parse(q.dataset.if),s=f.querySelector('.lfq[data-k="'+c.k+'"]'),on=false;if(s&&!s.hidden)s.querySelectorAll('input,select').forEach(function(x){if((x.tagName==='SELECT'||x.checked)&&c.v.indexOf(x.value)>-1)on=true;});q.hidden=!on;q.querySelectorAll('input,select,textarea,button').forEach(function(x){x.disabled=!on;});});}
f.addEventListener('change',run);run();})();
<?php if ($count): ?>// أي الأسئلة أُجيب: أسماء معرّفات فقط، تُرسل مرة عند مغادرة الصفحة
(function(){var f=document.getElementById('f');if(!f)return;var sk='lfa_<?= e((string)$F['id']) ?>',done={},an={};try{done=JSON.parse(sessionStorage.getItem(sk)||'{}');}catch(e){}
function mk(e){var q=e.target.closest('.lfq');if(q&&q.dataset.k&&(e.target.type==='checkbox'||e.target.type==='radio'?e.target.checked:String(e.target.value||'').trim()))an[q.dataset.k]=1;}f.addEventListener('input',mk);f.addEventListener('change',mk);
function send(){var ks=Object.keys(an).filter(function(k){return !done[k];});if(!ks.length||!navigator.sendBeacon)return;var fd=new FormData();fd.append('ks',ks.join(','));if(!Object.keys(done).length)fd.append('first','1');ks.forEach(function(k){done[k]=1;});try{sessionStorage.setItem(sk,JSON.stringify(done));}catch(e){}navigator.sendBeacon(location.href.split('#')[0]+'&hit=a',fd);}
window.addEventListener('pagehide',send);document.addEventListener('visibilitychange',function(){if(document.hidden)send();});})();
<?php endif; ?>
(function(){var f=document.getElementById('f');if(!f)return; // رسائل الخانات بلغة النموذج لا بلغة الجهاز
var M=<?= json_encode(['m' => t('أجب عن هذا السؤال.'), 'p' => t('اختر إجابة واحدة.'), 'e' => t('البريد الإلكتروني غير صحيح.'), 'n' => t('اكتب رقمًا صحيحًا.'), 'd' => t('التاريخ غير صحيح.'), 'f' => t('أرفق الملف المطلوب.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
f.addEventListener('invalid',function(e){var x=e.target,v=x.validity;if(v.customError)return;x.setCustomValidity(v.valueMissing?(x.type==='radio'||x.tagName==='SELECT'?M.p:x.type==='file'?M.f:M.m):v.typeMismatch?M.e:x.inputMode==='decimal'?M.n:x.type==='date'?M.d:M.m);},true);
function cl(){[].forEach.call(f.elements,function(x){if(x.setCustomValidity)x.setCustomValidity('');});}f.addEventListener('input',cl);f.addEventListener('change',cl);document.getElementById('sb').addEventListener('click',cl);})();
(function(){var f=document.getElementById('f');if(!f||!document.body.classList.contains('fx'))return;var qs=[].slice.call(f.querySelectorAll('.lfq')),pb=document.getElementById('pb');
function filled(q){var ins=q.querySelectorAll('input,textarea,select');for(var i=0;i<ins.length;i++){var x=ins[i];if(x.type==='radio'||x.type==='checkbox'){if(x.checked)return true;}else if(x.type==='file'){if(x.files&&x.files.length)return true;}else if((x.value||'').trim())return true;}return false;}
function upd(){var n=0,vs=qs.filter(function(q){return !q.hidden;});vs.forEach(function(q){var o=filled(q);q.classList.toggle('ok',o);if(o)n++;});if(pb)pb.style.width=(vs.length?Math.round(n/vs.length*100):0)+'%';}
f.addEventListener('input',upd);f.addEventListener('change',upd);upd();
f.querySelectorAll('.fxdrop').forEach(function(d){var inp=d.querySelector('input'),fn=d.querySelector('[data-fn]');
['dragenter','dragover'].forEach(function(ev){d.addEventListener(ev,function(e){e.preventDefault();d.classList.add('hot');});});['dragleave','drop'].forEach(function(ev){d.addEventListener(ev,function(e){e.preventDefault();d.classList.remove('hot');});});
d.addEventListener('drop',function(e){if(e.dataTransfer.files.length){inp.files=e.dataTransfer.files;inp.dispatchEvent(new Event('change',{bubbles:true}));}});
inp.addEventListener('change',function(){var x=inp.files&&inp.files[0];d.classList.toggle('has',!!x);if(x&&fn)fn.textContent='✓ '+x.name+' · '+Math.max(1,Math.round(x.size/1024))+' KB';});});
f.addEventListener('invalid',function(e){var q=e.target.closest('.lfq');if(q){q.scrollIntoView({behavior:'smooth',block:'center'});q.classList.add('shake');setTimeout(function(){q.classList.remove('shake');},450);}},true);})();
</script>
<?php endif; ?>
</body></html>
<?php exit;
