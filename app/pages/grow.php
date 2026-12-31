<?php
/** أداة عامة للزوار: خطة نمو من موقع الشركة (تموضع، عناوين منشورات، فحص بحث، شركات مقترحة، منافسات مفتوحة).
 *  القراءة والبحث بعد ضغط الزائر فقط (POST ثم تحويل)، ولكل زائر حد يومي. أسماء الأشخاص تُعرض مختصرة، وما لا نعرضه لا يُرسل للمتصفح. */
$siteName = trim((string)setting('site_name', '')) ?: t('لوحة النشر'); $me = current_user(); $GC = grow_cfg();
$canReg = setting('allow_signup', '1') === '1' && setting('maintenance', '0') !== '1'; $reg = url($canReg ? 'register' : 'login');
if (!$GC['on']) redirect(url($me ? 'dashboard' : 'home'));
$CTRY = grow_countries(); $LANGS = grow_langs(); $who = $me ? 'u' . $me['id'] : client_ip();
$G = is_array($_SESSION['grow'] ?? null) && isset($_SESSION['grow']['v3']) ? $_SESSION['grow'] : null; // v3: صيغة التقرير الحالية
if ($me && !$G && ($kp = gr_kept((int)$me['id']))) { $G = $_SESSION['grow'] = $kp[0]; $_SESSION['grow_kept'] = md5($me['id'] . '|' . json_encode($G, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); } // دخل من جديد: تقريره المحفوظ
elseif ($me && $G) gr_keep((int)$me['id'], $G);
$wsOk = $me && ($cw = current_workspace()) && (!empty($cw['__admin_enter']) || ws_access_state($cw)['ok']); // الصفحة عامة فلا تمر على بوابة الوصول: النقل لشركة مفعّلة فقط
if ($G) $G = gr_clean($G); // التقارير المحفوظة من قبل وأسماء المنافسات والعقود أيضًا: بلا شرطة طويلة في أي مكان من الصفحة
if ($G) foreach ($G['ppl'] as $i => $l) if (!isset($l[0]['em'])) unset($G['ppl'][$i]); // نتيجة فارغة أو قديمة الصيغة: تُطلب من جديد عند فتح الشركة

/** أشخاص الشركة المختارة: بحث واحد لكل شركة في الجلسة، وبحد يومي للزائر */
$pCode = 200;
$people = function (int $ci) use (&$G, $who, $me, &$pCode, $CTRY): ?string {
    if (isset($G['ppl'][$ci])) return null;
    if (throttle_count('gpp', $who, 1439) >= ($me ? 50 : 15)) { $pCode = 429; return t('وصلت إلى حد البحث اليومي. حاول غدًا.'); }
    throttle_hit('gpp', $who); $c = $G['ag'][$ci]; $ppl = [];
    // النطاق المقترح قد يكون لشركة أخرى: إن لم يجد أحدًا في البلد المختار نبحث بالاسم، ونقبل من شركته بالاسم نفسه فقط
    $tries = array_values(array_filter([$c['oid'] !== '' ? [['organization_ids' => [$c['oid']]], false] : null, $c['oid'] === '' && $c['domain'] !== '' ? [['q_organization_domains_list' => [$c['domain']]], false] : null, [['q_keywords' => $c['name']], true]]));
    $norm = function ($x) { return (string)preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower((string)$x)); }; $cn = $norm($c['name']); $loc = [$CTRY[$G['c']]];
    foreach ($tries as $k => [$body, $byName]) {
        $res = sess_free(function () use ($body, $byName, $loc) { return grow_people($body + ['person_locations' => $loc, 'per_page' => $byName ? 25 : 5]); });
        if ($res === null && !$k) { throttle_undo('gpp', $who); $pCode = 503; return t('البحث عن الأشخاص غير متاح الآن. حاول لاحقًا.'); }
        foreach ((array)$res as $p) {
            $on = $norm($p['organization']['name'] ?? '');
            if ($byName && ($on === '' || $cn === '' || (strpos($on, $cn) === false && (strpos($cn, $on) === false || mb_strlen($on) * 2 < mb_strlen($cn))))) continue;
            $ppl[] = ['name' => grow_mask_name((string)($p['first_name'] ?? ''), (string)($p['last_name'] ?? $p['last_name_obfuscated'] ?? '')), 'title' => mb_substr((string)($p['title'] ?? ''), 0, 120), 'em' => !empty($p['has_email']), 'ph' => !empty($p['has_direct_phone']) && $p['has_direct_phone'] !== 'No']; // وجود البيانات فقط، لا قيمتها
            if (count($ppl) >= 5) break;
        }
        if ($ppl) break;
    }
    $G['ppl'][$ci] = $ppl; $_SESSION['grow'] = $G; return null;
};
$peopleHtml = function (int $ci, ?string $e) use (&$G, $reg, $canReg): string {
    if ($e !== null) return '<p class="text-sm text-red-700 py-2" role="alert">' . e($e) . '</p>';
    $l = (array)($G['ppl'][$ci] ?? []); if (!$l) return '<p class="text-sm text-ink-600 py-2">' . e(t('لم نجد أشخاصًا في البحث السريع. جرّب شركة أخرى.')) . '</p>';
    // نص شكلي ثابت تحت التمويه: البيانات الحقيقية لا تُطلب ولا تصل إلى المتصفح
    $hid = function (string $ic, string $lbl, string $fake) { return '<span class="gw-bl">' . ui_icon($ic, 'w-4 h-4') . '<span class="sr-only">' . e($lbl . ': ' . gr_l('مخفي', 'hidden')) . '</span><i aria-hidden="true" dir="ltr">' . $fake . '</i></span>'; };
    $h = '<ul class="divide-y divide-ink-100">'; foreach ($l as $p) $h .= '<li class="gw-pr"><span><b class="text-ink-900" dir="auto">' . e($p['name']) . '</b><small class="block" dir="auto">' . e($p['title']) . '</small></span><span class="gw-ct2">' . (!empty($p['em']) ? $hid('mail', t('البريد'), gr_fake($p['name'] . $p['title'], true)) : '') . (!empty($p['ph']) ? $hid('phone', t('الجوال'), gr_fake($p['name'] . $p['title'], false)) : '') . '</span></li>';
    return $h . '</ul><p class="text-sm text-ink-600 mt-2">' . e(gr_l('الاسم مختصر والبريد والجوال مخفيان هنا. تكشفهما من داخل حسابك.', 'Names are shortened, and email and phone are hidden here. Reveal them from inside your account.')) . ' <a class="link" href="' . e($reg) . '">' . e($canReg ? t('إنشاء حساب') : t('تسجيل الدخول')) . '</a></p>';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['look'])) grow_look_send((string)$who); // ألوان موقع الزائر للصفحة الرئيسية
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save'])) { // العضو ينقل التقرير إلى شركته المفتوحة
    $wid = $wsOk ? (int)ws('id') : 0; $kb = isset($_POST['kb']) && $wid && can('knowledge.manage'); $co2 = isset($_POST['cos']) && $wid && can('crm.manage') && module_enabled('crm');
    if (!$G) { flash('error', t('انتهت الجلسة. أعد التحليل.')); redirect(url('grow')); }
    if (!empty($_SESSION['impersonator']) || (!$kb && !$co2)) { flash('error', gr_l('اختر ما تنقله، وتأكد أن لديك صلاحية التعديل في هذه الشركة.', 'Choose what to add, and make sure you can edit this company.')); redirect(url('grow') . '#save'); }
    [$n, $c] = gr_import($wid, $G, $kb, $co2); gr_keep_drop((int)$me['id']); $_SESSION['grow_saved'] = [$wid, $n, $c, $kb, $co2]; redirect(url('grow') . '#save');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['co'])) {
    $ajax = in_str($_POST, 'ajax', 1) === '1'; $co = in_str($_POST, 'co', 2); $ci = ctype_digit($co) ? (int)$co : -1;
    if (!$G || !isset($G['ag'][$ci])) { if ($ajax) { http_response_code(410); exit(e(t('انتهت الجلسة. أعد التحليل.'))); } redirect(url('grow')); }
    $e = $people($ci);
    if ($ajax) { header('Cache-Control: no-store'); if ($e !== null) http_response_code($pCode); exit($peopleHtml($ci, $e)); }
    $_SESSION['grow_open'] = [$ci, $e]; redirect(url('grow') . '#leads');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cc = strtoupper(in_str($_POST, 'c', 2)); if (!isset($CTRY[$cc])) $cc = 'SA'; $cEn = $CTRY[$cc];
    $lg = in_str($_POST, 'l', 2); if (!isset($LANGS[$lg])) $lg = lang() === 'ar' ? 'ar' : 'en'; $lgEn = $LANGS[$lg][1];
    $u = in_str($_POST, 'u', 300); if ($u !== '' && !preg_match('~^https?://~i', $u)) $u = 'https://' . $u;
    $host = (string)parse_url($u, PHP_URL_HOST); $F = is_array($_FILES['f'] ?? null) && is_string($_FILES['f']['name'] ?? null) ? $_FILES['f'] : null; $ext = $F ? strtolower(pathinfo($F['name'], PATHINFO_EXTENSION)) : '';
    $_SESSION['grow_in'] = ['u' => $u, 'c' => $cc, 'l' => $lg]; $err = '';
    if (!filter_var($u, FILTER_VALIDATE_URL) || strpos($host, '.') === false) $err = t('اكتب رابط موقع شركتك، مثل yourcompany.com');
    elseif ($F && (int)$F['error'] !== UPLOAD_ERR_NO_FILE && ((int)$F['error'] !== UPLOAD_ERR_OK || (int)$F['size'] > 15 * 1048576)) $err = t('تعذّر رفع الملف. الحد 15 ميجابايت.');
    elseif ($F && (int)$F['error'] === UPLOAD_ERR_OK && !in_array($ext, ['pdf', 'docx', 'pptx', 'txt'], true)) $err = t('نوع الملف غير مدعوم. ارفع PDF أو Word أو PowerPoint أو ملفًا نصيًا.');
    elseif (($used = throttle_count('grow', $who, 1439)) >= ($me ? 30 : $GC['ip'])) $err = $me || !$canReg ? t('وصلت إلى حد اليوم. حاول غدًا.') : t('وصلت إلى حد اليوم. أنشئ حسابًا للمتابعة، أو حاول غدًا.');
    elseif (throttle_count('growf', $who, 1439) >= ($me ? 60 : 20)) $err = t('محاولات كثيرة لم تكتمل اليوم. حاول غدًا.'); // حد منفصل للمواقع التي لا تُقرأ
    elseif (!grow_take('run', 1000, $used ? [] : ['vis'])) $err = t('وصلت الأداة إلى حدها اليومي. حاول غدًا.');
    if ($err === '') {
        throttle_hit('grow', $who); session_write_close(); set_time_limit(150); $html = ''; $prof = '';
        try { $x = anl_extra($u, $html); } catch (Throwable $e) { error_log('grow: ' . $e->getMessage()); $x = []; }
        if (!$x) { throttle_undo('grow', $who); throttle_hit('growf', $who); grow_give('run', $used ? [] : ['vis']); } // لم يخرج تقرير: لا يُحسب من حصته
        if (!$x) $err = t('تعذّرت قراءة موقعك. تأكد من الرابط، أو من أن الموقع لا يمنع القراءة الآلية.');
        else {
            $html = (string)$html; $heads = [];
            if (preg_match_all('#<h[1-3][^>]*>(.*?)</h[1-3]>#is', $html, $m)) foreach ($m[1] as $hh) { $hh = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($hh), ENT_QUOTES, 'UTF-8'))); if (mb_strlen($hh) >= 3 && mb_strlen($hh) <= 60 && !preg_match('/[؟?!]|الرئيسي|عملائ|عملاؤ|تواصل|اتصل|من نحن|عن الشركة|المدونة|الأسئلة|احجز|سجّل|سجل|ابدأ|تحميل|الشركاء|شركاؤ|آراء|قالوا|يقول|home|contact|about|blog|faq|login|sign|testimonial|partner|client/iu', $hh)) $heads[$hh] = 1; }
            $heads = array_map('strval', array_keys($heads));
            $text = trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string)preg_replace('#<(script|style|nav|footer)\b.*?</\1>#is', '', $html))), ENT_QUOTES, 'UTF-8')));
            if ($F && (int)$F['error'] === UPLOAD_ERR_OK && is_uploaded_file($F['tmp_name'])) { try { $prof = mb_substr(trim((string)(kb_extract($F['tmp_name'], $F['name'], (string)$F['type'])[0] ?? '')), 0, 20000); } catch (Throwable $e) { error_log('grow file: ' . $e->getMessage()); } }
            // أكثر الكلمات تكرارًا: مجال الشركة
            $common = ['the','and','for','with','from','your','our','you','are','that','this','more','about','home','contact','services','service','company','www','http','https','com','في','من','على','إلى','الى','عن','مع','هذا','هذه','التي','الذي','كل','أو','او','ثم','قد','لقد','نحن','لدينا','خدمات','خدماتنا','شركة','الشركة','تواصل','اتصل','الرئيسية','المزيد','عملائنا','أفضل','افضل','جميع','حول','لكم','لك','بها','فيها'];
            $freq = []; foreach ((array)preg_split('/[^\p{L}]+/u', mb_strtolower($text . ' ' . $prof)) as $w) if (mb_strlen((string)$w) >= 4 && !in_array($w, $common, true)) $freq[$w] = ($freq[$w] ?? 0) + 1;
            arsort($freq); $kw = array_map('strval', array_slice(array_keys($freq), 0, 12));
            $ai = gr_clean(grow_ai(gr_prompt($cEn, $lgEn),
                "URL: $u\nTitle: " . $x['title'] . "\nDescription: " . $x['desc'] . "\nHeadings: " . implode(' | ', array_slice($heads, 0, 25)) . "\nWebsite text: " . mb_substr($text, 0, 3500) . "\nCompany profile: " . mb_substr($prof, 0, 4000), 2600) ?: []);
            $str = function ($v, int $n = 200): string { return is_scalar($v) ? mb_substr(trim((string)$v), 0, $n) : ''; };
            $arr = function (string $k, int $n) use ($ai, $str): array { return array_slice(array_values(array_filter(array_map($str, is_array($ai[$k] ?? null) ? $ai[$k] : []), 'strlen')), 0, $n); };
            $kw = array_values(array_unique(array_merge($arr('tender_keywords', 8), $kw)));
            $name = $str($ai['name'] ?? '') ?: (trim((string)(preg_split('/\s[\|\-–,:]\s/u', trim((string)$x['title']))[0] ?? '')) ?: $host); $svc = $arr('services', 6) ?: array_slice($heads, 0, 6);
            // شركات قد تشتري: من الذكاء الاصطناعي، ثم من Apollo بكلمات المجال
            $cos = []; $seen = [mb_strtolower($name) => 1];
            foreach (is_array($ai['target_companies'] ?? null) ? $ai['target_companies'] : [] as $c) {
                if (!is_array($c) || ($n = $str($c['name'] ?? '', 120)) === '' || isset($seen[mb_strtolower($n)])) continue; $seen[mb_strtolower($n)] = 1;
                $d = strtolower((string)preg_replace('#^(https?://)?(www\.)?|[/?\#].*$#i', '', $str($c['domain'] ?? '')));
                $cos[] = ['name' => $n, 'domain' => preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d) ? $d : '', 'why' => $str($c['why'] ?? '', 240), 'oid' => '', 'ai' => 1]; if (count($cos) >= 5) break;
            }
            if (count($cos) < 5) {
                $q = array_slice(array_values(array_filter(array_merge($arr('buyer_keywords', 3), $kw), function ($w) { return preg_match('/^[a-z][a-z \-]{2,}$/i', $w); })), 0, 3);
                foreach ((array)($q ? grow_people(['q_keywords' => implode(' ', $q), 'person_locations' => [$cEn], 'per_page' => 60]) : null) as $p) {
                    $o = (array)($p['organization'] ?? []); $on = $str($o['name'] ?? '', 120); if ($on === '' || isset($seen[mb_strtolower($on)])) continue; $seen[mb_strtolower($on)] = 1;
                    $cos[] = ['name' => $on, 'domain' => $str($o['primary_domain'] ?? ''), 'why' => '', 'oid' => $str($o['id'] ?? $p['organization_id'] ?? ''), 'ai' => 0]; if (count($cos) >= 5) break;
                }
            }
            // منافسات مفتوحة في مجاله من قاعدة المنصة
            $weak = ['خدمات','حلول','شركة','الشركة','برامج','برنامج','عامة','توريد','تقديم','مشروع','تشغيل','صيانة','تصميم','تركيب','تنفيذ','إدارة','ادارة','مركز','مراكز','نظام','أنظمة','انظمة','دعم','تطوير','اعمال','أعمال','services','solutions','company']; $tw = [];
            $aw = $arr('tender_keywords', 8); foreach (count($aw) >= 3 ? $aw : array_merge($kw, $svc) as $ph) foreach ((array)preg_split('/[\s,،\/\-]+/u', $ph) as $w) { $w = (string)preg_replace('/^(ال|وال|بال)/u', '', trim((string)$w)); if (mb_strlen($w) >= 4 && !in_array($w, $weak, true)) $tw[$w] = 1; }
            $mk = gr_market($cc, array_map('strval', array_slice(array_keys($tw), 0, 14)));
            $seo = (array)$x['seo'];
            $list = function (string $k, callable $f, int $n) use ($ai): array { $o = []; foreach (is_array($ai[$k] ?? null) ? $ai[$k] : [] as $y) if (is_array($y) && ($z = $f($y))) { $o[] = $z; if (count($o) >= $n) break; } return $o; };
            $ad = is_array($ai['ad'] ?? null) ? $ai['ad'] : [];
            $new = ['v3' => 1, 'l' => $lg, 'c' => $cc, 'u' => $u, 'name' => $name, 'desc' => mb_substr((string)$x['desc'], 0, 400), 'kw' => array_slice($kw, 0, 8), 'svc' => $svc, 'ms' => (int)$x['ms'], 'socl' => array_values((array)$x['soc']), 'adsl' => array_values((array)$x['ads']), 'tech' => array_slice(array_values((array)$x['tech']), 0, 8), 'col' => gr_colors($html),
                'seo' => ['ok' => count(array_filter($seo, function ($z) { return $z[1]; })), 'all' => count($seo), 'top' => $seo], 'prof' => $prof !== '', 'file' => $F && (int)$F['error'] === UPLOAD_ERR_OK, 'ag' => $cos, 'mk' => $mk, 'ppl' => [],
                'cp' => $list('competitors', function ($y) use ($str) { $n = $str($y['name'] ?? '', 120); $d = strtolower($str($y['domain'] ?? '', 120)); return $n === '' ? null : ['name' => $n, 'domain' => preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d) ? $d : '']; }, 3),
                'ai' => $ai ? ['positioning' => $str($ai['positioning'] ?? '', 500), 'about' => $str($ai['about'] ?? '', 600), 'audience' => $str($ai['audience'] ?? '', 400), 'industry' => $str($ai['industry'] ?? '', 120), 'problem' => $str($ai['problem'] ?? '', 400), 'usp' => $arr('usp', 3), 'post' => $str($ai['post'] ?? '', 1600), 'x' => $str($ai['x'] ?? '', 280), 'outreach' => $str($ai['outreach'] ?? '', 700),
                    'week' => $list('week', function ($y) use ($str) { $t = $str($y['t'] ?? '', 200); $f = $str($y['f'] ?? '', 20); return $t === '' ? null : [$t, in_array($f, ['post', 'carousel', 'video', 'image'], true) ? $f : 'post']; }, 5), 'qa' => $list('qa', function ($y) use ($str) { $q = $str($y['q'] ?? '', 200); $a = $str($y['a'] ?? '', 500); return $q === '' || $a === '' ? null : [$q, $a]; }, 3),
                    'ad' => ['titles' => array_slice(array_values(array_filter(array_map($str, is_array($ad['titles'] ?? null) ? $ad['titles'] : []), 'strlen')), 0, 4), 'head' => $str($ad['head'] ?? '', 90), 'text' => $str($ad['text'] ?? '', 200)]] : null];
        }
        start_session(); if ($err === '') { $_SESSION['grow'] = $new; unset($_SESSION['grow_in']); if (!$me && empty($_SESSION['after_login'])) $_SESSION['after_login'] = 'index.php?p=grow'; }
    }
    if ($err !== '') $_SESSION['grow_err'] = $err;
    redirect(url('grow') . ($err === '' ? '#report' : ''));
}
$err = (string)($_SESSION['grow_err'] ?? ''); $in = (array)($_SESSION['grow_in'] ?? []); $open = (array)($_SESSION['grow_open'] ?? []); unset($_SESSION['grow_err'], $_SESSION['grow_open']);
$pc = strtoupper(in_str($_GET, 'c', 2)); $in += ['u' => (string)($G['u'] ?? ''), 'c' => $G['c'] ?? (isset($CTRY[$pc]) ? $pc : 'SA'), 'l' => $G['l'] ?? (lang() === 'ar' ? 'ar' : 'en')];
if ($G) header('X-Robots-Tag: noindex');
$saved = is_array($_SESSION['grow_saved'] ?? null) ? $_SESSION['grow_saved'] : null; unset($_SESSION['grow_saved']);
require __DIR__ . '/../views/grow_view.php'; exit;
