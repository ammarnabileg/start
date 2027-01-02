<?php
/**
 * إدارة العملاء: الشركات المستهدفة من Apollo.io + كشف بيانات الأشخاص + الـ Leads الموحدة.
 * Apollo: البحث عن الشركات بيخصم 1 كريديت لكل صفحة، البحث عن الأشخاص مجاني ومابيرجعش إيميل ولا رقم،
 * والكشف (people/match) بيخصم كريديت، والرقم بيوصل بعدين على ويبهوك.
 */

class CrmException extends Exception {}
class CrmLockedException extends CrmException {} // عميل زميل: نتخطاه، مش خطأ يوقف الدفعة
/** العملية مش متاحة في خطة Apollo الحالية (المفتاح سليم) */
class CrmPlanException extends CrmException {}
/** انتهى الحد اليومي لكشف البيانات لهذا العضو */
class CrmLimitException extends CrmException {}

/** رقم كما يكتبه المستخدم: أرقام عربية، «٫» عشرية، وفواصل آلاف (1,000 = ألف). فارغ = null، وغير رقمي = false */
function crm_num($v, ?int $dec = null)
{
    $dec = $dec ?? (vendors_dec3(crm_cur()) ? 3 : 2); // الدينار والريال العماني بثلاث منازل
    $s = str_replace([' ', "\u{00A0}", "\u{202F}"], '', strtr(trim((string)$v), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٫' => '.', '٬' => ',', '،' => ',']));
    if ($s === '') return null;
    if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) $s = str_replace(',', '', $s);
    elseif (preg_match('/^\d+,\d{1,2}$/', $s)) $s = str_replace(',', '.', $s);
    return preg_match('/^(\d+(\.\d*)?|\.\d+)$/', $s) && (float)$s < 1e12 ? round((float)$s, $dec) : false;
}
/** قيمة الصفقة نصًا دون أصفار زائدة (100 تبقى 100) */
function crm_num_out($v): string { if ($v === null || $v === '') return ''; $s = number_format((float)$v, 3, '.', ''); return rtrim(rtrim($s, '0'), '.'); }
/** نهاية يوم الشركة بتوقيت التخزين (اليوم = يوم الشركة لا يوم الخادم) */
function crm_eod(): string
{
    return (new DateTime('today 23:59:59', new DateTimeZone(site_timezone())))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
}
/** ميعاد مكتوب بتوقيت الشركة إلى توقيت التخزين. فارغ = null، وغير صحيح = false */
function crm_local_dt($v)
{
    $v = trim(is_scalar($v) ? (string)$v : ''); if ($v === '') return null;
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ]([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?)?$/', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[1] < 2000 || (int)$m[1] > 2100) return false;
    try { return (new DateTime(str_replace('T', ' ', $v), new DateTimeZone(site_timezone())))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'); } catch (Throwable $e) { return false; }
}
/** عميل آخر مسجّل بنفس الرقم أو البريد (الأساسي أو الإضافي)، أو null */
function crm_dup_lead(int $id, string $phone, string $email): ?array
{
    $c = []; $a = [(int)ws('id'), $id];
    foreach (['phone' => $phone, 'email' => mb_strtolower($email)] as $k => $v) if ($v !== '') { $c[] = "$k = ? OR ({$k}s IS NOT NULL AND {$k}s LIKE ?)"; $a[] = $v; $a[] = '%"' . addcslashes($v, '%_\\') . '"%'; }
    if (!$c) return null;
    $st = db()->prepare('SELECT * FROM crm_leads WHERE workspace_id = ? AND id <> ? AND (' . implode(' OR ', $c) . ') ORDER BY id LIMIT 1'); $st->execute($a);
    return $st->fetch() ?: null;
}
/** رسالة التكرار: اسم العميل يظهر فقط لمن يحق له فتحه */
function crm_dup_msg(array $l): string { return crm_can_edit($l) ? t('البيانات مسجّلة بالفعل للعميل: %s. ادمجهما بدلًا من تكرارها.', (string)$l['name']) : t('هذه البيانات مسجّلة بالفعل لعميل لدى زميل آخر.'); }
/** تغيير المرحلة من مكان واحد: السجل، وسبب الخسارة، ومنصة الإعلانات. بيرجع true لو تغيّرت */
function crm_stage_set(array $l, string $s, string $lost = ''): bool
{
    if (!isset(crm_stages_in((string)($l['pipeline'] ?? 'sales'))[$s]) || $s === (string)$l['stage']) return false; // مراحل مسار العميل فقط
    db()->prepare("UPDATE crm_leads SET stage = ?, lost_reason = IF(? = 'lost', lost_reason, NULL) WHERE id = ? AND workspace_id = ?")->execute([$s, $s, (int)$l['id'], (int)ws('id')]);
    crm_act_stage((int)$l['id'], (string)$l['stage'], $s);
    if ($s === 'lost') crm_set_lost_reason((int)$l['id'], $lost);
    // تراجع عن «خاسر» بعد لحظات: لا يبقى سطر السبب في السجل وكأنه قائم
    elseif ((string)$l['stage'] === 'lost') db()->prepare("DELETE FROM crm_acts WHERE workspace_id = ? AND lead_id = ? AND user_id = ? AND kind = 'note' AND body LIKE ? AND created_at > NOW() - INTERVAL 5 MINUTE")->execute([(int)ws('id'), (int)$l['id'], crm_uid(), '{"l":["✕ ",{"t":"سبب الخسارة:%']);
    crm_push_ad_stage(crm_lead((int)$l['id']));
    return true;
}
/** يفحص الحد اليومي ويكشف تحت قفل واحد لكل عضو، حتى لا يتجاوزه طلبان متزامنان */
function crm_reveal_guard(array $prefs, callable $fn)
{
    $uid = crm_uid(); $k = 'crv_' . (int)ws('id') . '_' . $uid; $got = null;
    try { $q = db()->prepare('SELECT GET_LOCK(?, 35)'); $q->execute([$k]); $got = $q->fetchColumn(); } catch (Throwable $e) { $got = null; }
    if ($got !== null && (string)$got === '0') throw new CrmException(t('هناك كشف آخر قيد التنفيذ. انتظر لحظات ثم حاول.'));
    try {
        if ((int)$prefs['daily_limit'] - crm_reveals_today($uid) <= 0) throw new CrmLimitException(t('خلصت حد الكشف بتاعك النهارده (%s). بيتجدد بكرة.', (int)$prefs['daily_limit']));
        return $fn();
    } finally { if ($got) { try { db()->prepare('SELECT RELEASE_LOCK(?)')->execute([$k]); } catch (Throwable $e) {} } }
}

function crm_stage_defaults(string $l): array
{
    return $l === 'en' ? ['new' => 'New', 'contacted' => 'Contacted', 'qualified' => 'Qualified', 'proposal' => 'Proposal', 'won' => 'Won', 'lost' => 'Lost']
        : ['new' => 'جديد', 'contacted' => 'تم التواصل', 'qualified' => 'مهتم', 'proposal' => 'عرض سعر', 'won' => 'أصبح عميلًا', 'lost' => 'غير مناسب'];
}
/** أسماء المراحل بلغة الواجهة (أو باللغة المطلوبة): لكل مرحلة اسم عربي واسم إنجليزي */
function crm_stages(?string $l = null): array
{
    $l = $l ?? (function_exists('lang') ? lang() : 'ar'); $l = $l === 'en' ? 'en' : 'ar';
    $ar = crm_stage_defaults('ar'); $en = crm_stage_defaults('en');
    $c = function_exists('crm_stage_cfg') && function_exists('ws') && ws('id') ? crm_stage_cfg() : ['labels' => [], 'custom' => [], 'en' => []];
    $mid = ['contacted', 'qualified', 'proposal'];
    $cust = []; foreach ((array)$c['custom'] as $x) if (!empty($x['key'])) { $mid[] = $x['key']; $cust[$x['key']] = $x; }
    // «جديد» أولًا و«عميل» و«غير مناسب» آخرًا دائمًا، وما بينها بالترتيب الذي اختاره المدير
    $o = array_values(array_unique(array_intersect(array_map('strval', array_filter((array)($c['order'] ?? []), 'is_scalar')), $mid)));
    $order = array_merge(['new'], $o, array_diff($mid, $o), ['won', 'lost']);
    $out = [];
    foreach ($order as $k) {
        $a = trim((string)($c['labels'][$k] ?? '')) ?: (isset($cust[$k]) ? (string)$cust[$k]['label'] : $ar[$k]);
        $e = trim((string)($c['en'][$k] ?? '')) ?: (isset($cust[$k]) ? trim((string)($cust[$k]['label_en'] ?? '')) : $en[$k]);
        $out[$k] = mb_substr($l === 'en' ? ($e !== '' ? $e : $a) : $a, 0, 40);
    }
    return $out;
}

function crm_sources(): array
{
    return ['reveal' => t('كشف من الشركات'), 'ads' => t('إعلانات'), 'whatsapp' => t('واتساب'), 'manual' => t('يدوي'), 'import' => t('مستورد'), 'sheet' => 'Google Sheets', 'inbox' => t('رسائل السوشيال'), 'comments' => t('تعليقات المنشورات'), 'form' => t('فورم الموقع'), 'tender' => t('منافسات حكومية')];
}

function crm_sizes(): array
{
    return ['1,10' => '1-10', '11,50' => '11-50', '51,200' => '51-200', '201,500' => '201-500', '501,1000' => '501-1000', '1001,5000' => '1001-5000', '5001,1000000' => '5000+'];
}

/** أولوية صناع القرار في البحث عن الأشخاص */
function crm_seniorities(): array
{
    return ['owner', 'founder', 'c_suite', 'partner', 'vp', 'head', 'director', 'manager'];
}

function crm_has_key(): bool
{
    return crm_fake() !== null || (bool)crm_api_keys();
}

/**
 * حالة ربط Apollo بالتفصيل — عشان بدل ما المزايا تختفي في صمت، الصفحة تقول السبب بالظبط.
 * code: ok | free | broken | disabled | none. ok/free = المفتاح شغّال، الباقي = متوقف.
 */
function crm_key_status(): array
{
    if (crm_fake() !== null) return ['ok' => true, 'code' => 'ok', 'msg' => ''];
    $c = connector('apollo'); // أول اتصال نشط (مش disabled)
    if (!$c) {
        $all = connections('apollo', null, true); // يشمل المتوقف
        if ($all) return ['ok' => false, 'code' => 'disabled', 'msg' => t('اتصال Apollo متوقف دلوقتي. فعّله من صفحة التكاملات.')];
        return ['ok' => false, 'code' => 'none', 'msg' => t('Apollo مش مربوط. اربطه من صفحة التكاملات عشان البحث والكشف يشتغلوا.')];
    }
    if (!crm_api_keys()) return ['ok' => false, 'code' => 'broken', 'msg' => t('المفتاح متسجّل بس مش بيتقري صح (غالبًا محتاج إعادة ربط). افتح التكاملات واعمل Reconnect لـ Apollo.')];
    if ((string)setting('crm_plan_' . (int)ws('id'), '') === 'free') return ['ok' => true, 'code' => 'free', 'msg' => t('خطة Apollo بتاعتك مجانية: بحث الشركات محدود. للبحث الكامل فعّل Master Key أو رقّي الخطة من apollo.io/pricing.')];
    return ['ok' => true, 'code' => 'ok', 'msg' => ''];
}

/** Apollo مربوط (حتى لو المفتاح محتاج إصلاح)؟ بنستخدمها للعرض عشان الصفحة تفضل توصل وتشرح السبب بدل الاختفاء */
function crm_apollo_connected(): bool { return crm_key_status()['code'] !== 'none'; }

/** بانر توضيحي أعلى صفحات Apollo لما فيه مشكلة (أو خطة محدودة). بيرجّع '' لو كله تمام */
function crm_key_banner(): string
{
    $s = crm_key_status(); if ($s['msg'] === '') return '';
    $warn = !$s['ok']; $cls = $warn ? 'bg-amber-50 border-amber-200 text-amber-900' : 'bg-blue-50 border-blue-200 text-blue-900';
    $link = (can('integrations.manage') || is_ws_owner()) ? ' <a href="' . e(url('connectors')) . '" class="underline font-semibold">' . e(t('التكاملات')) . '</a>' : '';
    return '<div class="rounded-xl border px-4 py-3 text-sm mb-4 ' . $cls . '">' . ui_icon($warn ? 'alert' : 'bulb', 'w-4 h-4 inline-block align-[-3px]') . ' ' . e($s['msg']) . $link . '</div>';
}

/** اختبارات بس: بديل لـ Apollo من مجلد الـ fixtures */
function crm_fake(): ?callable
{
    static $f = false;
    if ($f === false && defined('DEMO_MODE') && DEMO_MODE && function_exists('demo_apollo')) $f = 'demo_apollo'; // الديمو: محاكي اصطناعي بدل Apollo
    if ($f === false) {
        $d = getenv('UI_FIXTURES');
        $f = $d && is_file($d . '/crm_fake.php') ? require $d . '/crm_fake.php' : null;
    }
    return $f;
}

/** مفاتيح حسابات Apollo المربوطة والمفعّلة، بترتيب ربطها وبلا تكرار */
function crm_api_keys(): array
{
    $o = []; foreach (connections('apollo') as $c) { $k = trim((string)($c['credentials']['api_key'] ?? '')); if ($k !== '') $o[$k] = 1; }
    return array_map('strval', array_keys($o));
}

/**
 * طلب إلى Apollo. مع أكثر من حساب: إن رفض الحساب الطلب (رصيد انتهى، حد مؤقت، خطة لا تسمح، مفتاح ملغى) ينتقل إلى التالي.
 * انقطاع الاتصال لا ينقل الطلب: قد يكون الحساب الأول نفّذه وخصم رصيده. والحساب المرفوض يُؤخَّر مدة حتى لا يُسأل أولًا في كل مرة.
 */
function crm_api(string $path, array $body, ?string $key = null, string $method = 'POST'): array
{
    if ($fake = crm_fake()) return $fake($path, $body, $method);
    if ($key !== null) return crm_api_call($path, $body, $key, $method);
    $keys = crm_api_keys();
    if (!$keys) throw new CrmException(t('اربط حساب Apollo.io من التكاملات الأول.'));
    // الحملات وجهات الاتصال وصناديق البريد محفوظة داخل حساب بعينه، ومعرّفاتها لا تعمل في غيره
    if (count($keys) === 1 || preg_match('~^/(emailer_|contacts|email_accounts)~', $path)) return crm_api_call($path, $body, $keys[0], $method);
    $sk = 'crm_ap_cool_' . (int)ws('id'); $cool = json_decode((string)setting($sk, ''), true) ?: []; $now = time(); $ep = preg_replace('~[?].*$|/[0-9a-f]{20,}~', '', $path);
    $tag = function (string $k, string $x): string { return substr(hash('sha256', $k), 0, 12) . $x; };
    $late = []; foreach ($keys as $i => $k) $late[$i] = (int)max($cool[$tag($k, '')] ?? 0, $cool[$tag($k, $ep)] ?? 0) > $now ? 1 : 0;
    $order = array_keys($keys); usort($order, function ($a, $b) use ($late) { return [$late[$a], $a] <=> [$late[$b], $b]; });
    $plan = $other = $auth = null;
    foreach ($order as $i) {
        try { return crm_api_call($path, $body, $keys[$i], $method); }
        catch (CrmException $e) {
            $c = $e->getCode(); $isPlan = $e instanceof CrmPlanException;
            if (!$isPlan && !in_array($c, [401, 402, 429], true)) throw $e;
            if ($isPlan) $plan = $plan ?? $e; elseif ($c === 401) $auth = $auth ?? $e; else $other = $other ?? $e;
            $cool = array_filter(json_decode((string)setting($sk, ''), true) ?: [], function ($t) use ($now) { return (int)$t > $now; });
            $cool[$tag($keys[$i], $isPlan ? $ep : '')] = $now + ($c === 429 ? 600 : 3600); save_setting($sk, json_encode(array_slice($cool, -60, null, true)));
        }
    }
    throw $ep === '/mixed_companies/search' ? ($plan ?? $other ?? $auth) : ($other ?? $plan ?? $auth); // البحث عن الشركات له بديل يعمل عند رفض الخطة
}

/** طلب واحد بمفتاح واحد. رمز الاستثناء: 401 مفتاح مرفوض، 402 انتهى الرصيد، 429 حد مؤقت */
function crm_api_call(string $path, array $body, string $key, string $method = 'POST'): array
{
    if ($key === '') throw new CrmException(t('اربط حساب Apollo.io من التكاملات الأول.'));
    $ch = net_curl_init('https://api.apollo.io/api/v1' . $path . ($method === 'GET' && $body ? '?' . http_build_query($body) : ''));
    $opt = [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'Cache-Control: no-cache', 'x-api-key: ' . $key],
    ];
    if ($method === 'POST') { $opt[CURLOPT_POST] = true; $opt[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_UNICODE); }
    curl_setopt_array($ch, $opt);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($raw === false) throw new CrmException(t('مش قادرين نوصل لـ Apollo: %s', $cerr));
    $j = json_decode((string)$raw, true);
    $msg = is_array($j) ? (string)($j['error'] ?? $j['message'] ?? '') : mb_substr((string)$raw, 0, 200);
    if ($code === 401) throw new CrmException(t('مفتاح Apollo غلط أو اتلغى.'), 401);
    if ($code === 402 || ($code >= 400 && preg_match('/(insufficient|not enough|out of|exhausted|no (more|remaining)|exceeded)[^.]{0,40}credit|credits?[^.]{0,40}(insufficient|exhausted|exceeded|used up|limit)/i', $msg))) throw new CrmException(t('انتهى رصيد Apollo. اشحن الحساب أو اربط حسابًا آخر من التكاملات.'), 402);
    // 403 = المفتاح سليم لكن الخطة/الصلاحية مش بتسمح بالـ endpoint ده (مش سبب لرفض حفظ المفتاح).
    // Apollo غيّرت نص الرسالة أكتر من مرة ("not permitted to call this endpoint"، "ENDPOINT_ACCESS_DENIED"،
    // "only available to paid plans"، "not authorized to access") فبنعتمد على كود 403 نفسه بدل الكلمات.
    if ($code === 403 || ($code >= 400 && preg_match('/free plan|not accessible|not authorized to access|not permitted|API_INACCESSIBLE|ENDPOINT_ACCESS_DENIED|upgrade your plan|paid plan/i', $msg))) {
        throw new CrmPlanException(t('العملية دي مش متاحة في خطة/صلاحيات Apollo بتاعتك. جرّب Master Key من إعدادات Apollo أو رقّي الخطة. (%s)', $path));
    }
    if ($code === 429) throw new CrmException(t('Apollo وقّف الطلبات مؤقتًا (كتير أو الكريديت خلص). جرب كمان شوية.'), 429);
    if ($code >= 400) throw new CrmException(t('Apollo رد بخطأ (%s): %s', $code, $msg));
    return is_array($j) ? $j : [];
}

function crm_prefs(): array
{
    $wid = (int)ws('id');
    $st = db()->prepare('SELECT * FROM crm_prefs WHERE workspace_id = ?');
    $st->execute([$wid]);
    $r = $st->fetch();
    if (!$r) {
        db()->prepare('INSERT IGNORE INTO crm_prefs (workspace_id, hook_token) VALUES (?, ?)')->execute([$wid, bin2hex(random_bytes(16))]);
        $st->execute([$wid]);
        $r = $st->fetch();
    }
    $r['icp'] = json_decode((string)$r['icp'], true) ?: ['locations' => [], 'keywords' => '', 'sizes' => [], 'titles' => ''];
    return $r;
}

function crm_save_prefs(array $set): void
{
    $cols = [];
    $vals = [];
    foreach ($set as $k => $v) {
        if (!in_array($k, ['icp', 'daily_limit', 'next_page', 'batch', 'auto_assign', 'rr_last'], true)) continue;
        $cols[] = "$k = ?";
        $vals[] = $k === 'icp' ? json_encode($v, JSON_UNESCAPED_UNICODE) : $v;
    }
    if (!$cols) return;
    $vals[] = (int)ws('id');
    db()->prepare('UPDATE crm_prefs SET ' . implode(', ', $cols) . ' WHERE workspace_id = ?')->execute($vals);
}

/** فلاتر العميل المثالي → جسم طلب Apollo */
function crm_icp_query(array $icp): array
{
    $q = [];
    $loc = array_values(array_filter(array_map('trim', (array)($icp['locations'] ?? []))));
    if ($loc) $q['organization_locations'] = $loc;
    $sizes = array_values(array_intersect((array)($icp['sizes'] ?? []), array_keys(crm_sizes())));
    if ($sizes) $q['organization_num_employees_ranges'] = $sizes;
    $kw = array_values(array_filter(array_map('trim', explode(',', (string)($icp['keywords'] ?? '')))));
    if ($kw) $q['q_organization_keyword_tags'] = $kw;
    return $q;
}

/** "تحديث": يجيب الصفحة اللي عليها الدور ويخزن الشركات. يرجع [جديد, اتكرر, اللفة رجعت للأول؟] */
function crm_refresh(array $prefs): array
{
    $page = max(1, (int)$prefs['next_page']);
    $fetch = function (int $pg) use ($prefs) {
        $q = crm_icp_query($prefs['icp']);
        try {
            $j = crm_api('/mixed_companies/search', $q + ['page' => $pg, 'per_page' => 25]);
            save_setting('crm_plan_' . (int)ws('id'), 'full');
            return array_merge((array)($j['organizations'] ?? []), (array)($j['accounts'] ?? []));
        } catch (CrmPlanException $e) {
            // الخطة المجانية: البحث عن الشركات مقفول، فبندور على صناع قرار بنفس الفلاتر ونطلع شركاتهم
            save_setting('crm_plan_' . (int)ws('id'), 'free');
            try {
                $j = crm_api('/mixed_people/api_search', $q + ['person_seniorities' => crm_seniorities(), 'page' => $pg, 'per_page' => 100]);
            } catch (CrmPlanException $e2) {
                throw new CrmPlanException(t('خطة Apollo بتاعتك مش بتسمح بالبحث عن الشركات ولا الأشخاص من الـ API. ضيف الشركات بالدومين من الخانة اللي على الجنب، أو رقّي الخطة من apollo.io/pricing.'));
            }
            $orgs = [];
            foreach ((array)($j['people'] ?? []) as $pp) {
                $o = (array)($pp['organization'] ?? []);
                $oid = (string)($pp['organization_id'] ?? $o['id'] ?? '');
                if ($oid === '' || trim((string)($o['name'] ?? '')) === '') continue;
                $orgs[$oid] = ['id' => $oid] + $o;
            }
            return array_values($orgs);
        }
    };
    $orgs = $fetch($page);
    $wrapped = false;
    if (!$orgs && $page > 1) {
        // خلصنا النتايج: نرجع لأول صفحة
        $wrapped = true;
        $page = 1;
        $orgs = $fetch(1);
    }
    $batch = (int)$prefs['batch'] + 1;
    $wid = (int)ws('id');
    $new = 0;
    $old = 0;
    $seen = [];
    $ins = db()->prepare('INSERT INTO crm_companies (workspace_id, ext_id, name, domain, industry, employees, city, country, logo, linkedin, phone, first_batch, last_batch)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE name = VALUES(name), domain = COALESCE(VALUES(domain), domain), industry = COALESCE(VALUES(industry), industry),
        employees = COALESCE(VALUES(employees), employees), city = COALESCE(VALUES(city), city), country = COALESCE(VALUES(country), country),
        logo = COALESCE(VALUES(logo), logo), linkedin = COALESCE(VALUES(linkedin), linkedin), phone = COALESCE(VALUES(phone), phone), last_batch = VALUES(last_batch)');
    foreach ($orgs as $o) {
        $id = (string)($o['organization_id'] ?? $o['id'] ?? '');
        if ($id === '' || isset($seen[$id]) || trim((string)($o['name'] ?? '')) === '') continue;
        $seen[$id] = 1;
        $ins->execute([$wid, mb_substr($id, 0, 64), mb_substr((string)$o['name'], 0, 255),
            ($o['primary_domain'] ?? '') ?: null, ($o['industry'] ?? '') ?: null,
            isset($o['estimated_num_employees']) ? (int)$o['estimated_num_employees'] : null,
            ($o['city'] ?? '') ?: null, ($o['country'] ?? '') ?: null, ($o['logo_url'] ?? '') ?: null, ($o['linkedin_url'] ?? '') ?: null,
            crm_org_phone($o) ?: null,
            $batch, $batch]);
        $ins->rowCount() === 1 ? $new++ : $old++;
    }
    crm_save_prefs(['batch' => $batch, 'next_page' => $page + 1]);
    return [$new, $old, $wrapped, $batch];
}

/** 5 أشخاص (صناع قرار) من الشركة. البحث ده مابيخصمش كريديت، وبيتخزن يوم */
function crm_company_people(array $co, string $titles = ''): array
{
    if ($co['people'] && $co['people_at'] && strtotime($co['people_at']) > time() - 86400) return json_decode($co['people'], true) ?: [];
    $body = strpos((string)$co['ext_id'], 'dom:') === 0
        ? ['q_organization_domains_list' => [substr((string)$co['ext_id'], 4)], 'person_seniorities' => crm_seniorities(), 'page' => 1, 'per_page' => 5]
        : ['organization_ids' => [$co['ext_id']], 'person_seniorities' => crm_seniorities(), 'page' => 1, 'per_page' => 5];
    $tt = array_values(array_filter(array_map('trim', explode(',', $titles))));
    if ($tt) $body['person_titles'] = $tt;
    $j = crm_api('/mixed_people/api_search', $body);
    $ppl = (array)($j['people'] ?? []);
    if (!$ppl && $tt) { unset($body['person_titles']); $ppl = (array)(crm_api('/mixed_people/api_search', $body)['people'] ?? []); }
    $out = [];
    foreach (array_slice($ppl, 0, 5) as $p) {
        if (empty($p['id'])) continue;
        $out[] = [
            'id' => (string)$p['id'],
            'name' => trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? $p['last_name_obfuscated'] ?? '')),
            'title' => (string)($p['title'] ?? ''),
            'has_email' => !empty($p['has_email']),
            'has_phone' => !empty($p['has_direct_phone']) && $p['has_direct_phone'] !== 'No',
            'city' => (string)($p['city'] ?? ''),
        ];
    }
    db()->prepare('UPDATE crm_companies SET people = ?, people_at = NOW() WHERE id = ? AND workspace_id = ?')->execute([json_encode($out, JSON_UNESCAPED_UNICODE), (int)$co['id'], (int)ws('id')]);
    return $out;
}

function crm_reveals_today(int $uid): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM crm_reveals WHERE workspace_id = ? AND user_id <=> ? AND created_at >= ?');
    $st->execute([(int)ws('id'), $uid ?: null, date('Y-m-d 00:00:00')]);
    return (int)$st->fetchColumn();
}

/** تليفون الشركة من Apollo: الحقل بيختلف حسب الواجهة (بحث/إثراء) */
function crm_org_phone(array $o): string
{
    foreach ([$o['primary_phone']['sanitized_number'] ?? '', $o['primary_phone']['number'] ?? '', $o['sanitized_phone'] ?? '', $o['phone'] ?? ''] as $v) { $v = trim((string)$v); if ($v !== '') return mb_substr($v, 0, 40); }
    return '';
}

/** ربط معرّف Apollo بالعميل لحد ما الرقم يوصل على الويبهوك (حتى لو العميل متسجّل بمعرّف تاني) */
function crm_pend_map(string $pid, int $lid): void
{
    if ($pid === '' || !$lid) return; $k = 'crm_pend_' . (int)ws('id');
    $m = json_decode((string)setting($k, ''), true); $m = is_array($m) ? $m : []; unset($m[$pid]); $m[$pid] = $lid;
    save_setting($k, json_encode(array_slice($m, -500, null, true)));
}

function crm_hook_url(array $prefs): string
{
    return base_url() . '/index.php?' . http_build_query(['p' => 'crm_hook', 'w' => (int)ws('id'), 't' => $prefs['hook_token']]);
}

/** كشف شخص: إيميل الشغل على طول، والرقم بيوصل على الويبهوك. يضيفه للـ Leads */
function crm_reveal(array $co, string $pid, array $prefs): array
{
    $j = crm_api('/people/match', ['id' => $pid, 'reveal_personal_emails' => false, 'reveal_phone_number' => true, 'webhook_url' => crm_hook_url($prefs)]);
    $p = (array)($j['person'] ?? []);
    if (!$p) throw new CrmException(t('Apollo مالقاش بيانات للشخص ده.'));
    $uid = crm_uid();
    db()->prepare('INSERT INTO crm_reveals (workspace_id, user_id, person_ext_id) VALUES (?, ?, ?)')->execute([(int)ws('id'), $uid ?: null, mb_substr($pid, 0, 64)]);
    $phone = crm_pick_phone($p);
    $email = (string)($p['email'] ?? '');
    if (stripos($email, 'email_not_unlocked') !== false) $email = '';
    $lead = crm_lead_upsert([
        'source' => 'reveal', 'ext_id' => $pid, 'company_id' => (int)$co['id'], 'company' => $co['name'],
        'name' => trim((string)($p['name'] ?? (($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')))) ?: '-',
        'title' => (string)($p['title'] ?? ''), 'email' => $email, 'phone' => $phone,
        'phone_pending' => $phone === '' ? 1 : 0, 'linkedin' => (string)($p['linkedin_url'] ?? ''),
        'country' => (string)($p['country'] ?? $co['country'] ?? ''), 'owner_id' => $uid ?: null, 'respect_owner' => 1,
    ]);
    if (!empty($lead['locked'])) throw new CrmLockedException(t('هذا الشخص مسجّل بالفعل كعميل لزميل آخر.'));
    if (!empty($lead['id']) && $phone === '') crm_pend_map($pid, (int)$lead['id']);
    if (!empty($lead['id'])) db()->prepare('UPDATE crm_leads SET email_status = ?, enriched_at = NOW() WHERE id = ?')->execute([mb_substr((string)($p['email_status'] ?? ''), 0, 20) ?: null, (int)$lead['id']]);
    log_activity('crm.reveal', $pid . ' ' . $co['name']);
    return $lead;
}

/** الاسم من رابط LinkedIn حين لا يرسله المزوّد: linkedin.com/in/sara-ahmed-a47a02 ← Sara Ahmed */
function crm_li_name(string $url): string
{
    if (!preg_match('~linkedin\.com/in/([^/?#\s]+)~i', $url, $m)) return '';
    $w = array_values(array_filter(explode('-', rawurldecode($m[1])), function ($x) { return preg_match('/^[\p{L}\p{M}.\']{2,}$/u', $x); }));
    return count($w) < 2 ? '' : mb_substr(mb_convert_case(implode(' ', array_slice($w, 0, 4)), MB_CASE_TITLE, 'UTF-8'), 0, 120);
}
/** اسم العميل للعرض: المحفوظ، أو المستنتج من رابطه */
function crm_name_of(array $l): string { $n = trim((string)($l['name'] ?? '')); return $n !== '' && $n !== '-' ? $n : (crm_li_name((string)($l['linkedin'] ?? '')) ?: '-'); }
/** ننتظر رقمًا من Apollo؟ يصل خلال دقائق، فما تجاوز 6 ساعات لن يصل */
function crm_phone_waiting(array $l): bool { return !empty($l['phone_pending']) && (string)($l['phone'] ?? '') === '' && (int)strtotime((string)(($l['enriched_at'] ?? '') ?: ($l['created_at'] ?? ''))) > time() - 6 * 3600; }

/** عميل من رابط لينكدإن: Apollo يجيب البيانات المتاحة (إيميل، أو إيميل ورقم). الرقم يوصل على الويبهوك */
function crm_li_pull(string $url, bool $withPhone, array $prefs, bool $add = true): array
{
    $url = trim($url);
    if (!preg_match('~^(https?://)?([a-z]{2,3}\.)?linkedin\.com/in/[^/?#\s]+~i', $url, $m)) throw new CrmException(t('الصق رابط حساب لينكدإن شخصي، مثل linkedin.com/in/name'));
    $url = 'https://www.linkedin.com/in/' . rawurldecode(preg_replace('~^.*/in/~i', '', rtrim($m[0], '/')));
    $b = ['linkedin_url' => $url, 'reveal_personal_emails' => false];
    if ($withPhone) { $b['reveal_phone_number'] = true; $b['webhook_url'] = crm_hook_url($prefs); }
    $p = (array)(crm_api('/people/match', $b)['person'] ?? []);
    if (!$p) throw new CrmException(t('لم يجد Apollo بيانات لهذا الحساب.'));
    $uid = crm_uid(); $pid = (string)($p['id'] ?? '');
    db()->prepare('INSERT INTO crm_reveals (workspace_id, user_id, person_ext_id) VALUES (?, ?, ?)')->execute([(int)ws('id'), $uid ?: null, mb_substr($pid ?: 'li', 0, 64)]);
    $email = (string)($p['email'] ?? ''); if (stripos($email, 'not_unlocked') !== false) $email = '';
    $phone = $withPhone ? crm_pick_phone($p) : '';
    $o = (array)($p['organization'] ?? []);
    if (!$add) { // كشف فقط دون إضافة: نحفظ البيانات مؤقتًا، والرقم يصل لاحقًا عبر الـ webhook
        $h = ['pid' => $pid, 'name' => trim((string)($p['name'] ?? (($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')))), 'title' => (string)($p['title'] ?? ''), 'company' => (string)($o['name'] ?? ''),
            'email' => mb_strtolower($email), 'phone' => $phone, 'pending' => $withPhone && $phone === '' ? 1 : 0, 'linkedin' => (string)($p['linkedin_url'] ?? $url), 'country' => (string)($p['country'] ?? $o['country'] ?? ''), 't' => time()];
        if ($pid !== '') save_setting(crm_hold_key($pid), json_encode($h, JSON_UNESCAPED_UNICODE));
        log_activity('crm.li_reveal', $url); return $h;
    }
    $lead = crm_lead_upsert([
        'source' => 'reveal', 'ext_id' => $pid, 'company_id' => 0, 'company' => (string)($o['name'] ?? ''),
        'name' => trim((string)($p['name'] ?? (($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? '')))) ?: '-',
        'title' => (string)($p['title'] ?? ''), 'email' => mb_strtolower($email), 'phone' => $phone,
        'phone_pending' => ($withPhone && $phone === '') ? 1 : 0, 'linkedin' => (string)($p['linkedin_url'] ?? $url),
        'country' => (string)($p['country'] ?? $o['country'] ?? ''), 'owner_id' => $uid ?: null, 'respect_owner' => 1,
    ]);
    if (!empty($lead['locked'])) throw new CrmLockedException(t('هذا الشخص مسجّل بالفعل كعميل لزميل آخر.'));
    if (!empty($lead['id']) && $withPhone && $phone === '' && $pid !== '') crm_pend_map($pid, (int)$lead['id']);
    if (!empty($lead['id'])) db()->prepare('UPDATE crm_leads SET email_status = ?, enriched_at = NOW() WHERE id = ?')->execute([mb_substr((string)($p['email_status'] ?? ''), 0, 20) ?: null, (int)$lead['id']]);
    log_activity('crm.li_pull', $url);
    return ['id' => (int)($lead['id'] ?? 0), 'name' => (string)($p['name'] ?? ''), 'email' => $email, 'phone' => $phone, 'pending' => $withPhone && $phone === ''];
}

/** بحث أشخاص مباشر (Prospecting) بفلاتر. مابيصرفش كريديت: الأسماء والبيانات مخفية لحد الكشف */
/** إضافة شخص كُشف سابقًا (crm_li_pull بـ add=false) إلى العملاء */
function crm_li_hold_add(string $pid): array
{
    $h = crm_hold_get($pid); if (!$h) throw new CrmException(t('انتهت صلاحية البيانات. أرسل الرابط من جديد.'));
    $uid = crm_uid();
    $lead = crm_lead_upsert(['source' => 'reveal', 'ext_id' => $pid, 'company_id' => 0, 'company' => $h['company'], 'name' => $h['name'] ?: '-', 'title' => $h['title'], 'email' => $h['email'], 'phone' => $h['phone'],
        'phone_pending' => (int)$h['pending'], 'linkedin' => $h['linkedin'], 'country' => $h['country'], 'owner_id' => $uid ?: null, 'respect_owner' => 1]);
    if (!empty($lead['locked'])) throw new CrmLockedException(t('هذا الشخص مسجّل بالفعل كعميل لزميل آخر.'));
    if (!empty($lead['id']) && $h['pending'] && $h['phone'] === '') crm_pend_map($pid, (int)$lead['id']);
    return ['id' => (int)($lead['id'] ?? 0)];
}

/** بحث أشخاص مباشر (Prospecting) بفلاتر. مابيصرفش كريديت: الأسماء والبيانات مخفية لحد الكشف */
function crm_people_search(array $f, int $page = 1): array
{
    $list = function ($s) { return array_values(array_filter(array_map('trim', is_array($s) ? $s : explode(',', (string)$s)))); };
    $b = ['page' => max(1, min(100, $page)), 'per_page' => 25];
    if ($t = $list($f['titles'] ?? '')) { $b['person_titles'] = $t; $b['include_similar_titles'] = true; }
    if ($s = array_values(array_intersect($list($f['seniorities'] ?? []), crm_seniorities()))) $b['person_seniorities'] = $s;
    if ($l = $list($f['locations'] ?? '')) $b['person_locations'] = $l;
    if ($z = array_values(array_intersect($list($f['sizes'] ?? []), array_keys(crm_sizes())))) $b['organization_num_employees_ranges'] = $z;
    if (($k = trim((string)($f['keywords'] ?? ''))) !== '') $b['q_keywords'] = mb_substr($k, 0, 200);
    if ($d = $list($f['domains'] ?? '')) $b['q_organization_domains_list'] = array_slice($d, 0, 50);
    $rmin = (int)preg_replace('/\D/', '', (string)($f['rev_min'] ?? '')); $rmax = (int)preg_replace('/\D/', '', (string)($f['rev_max'] ?? ''));
    if ($rmin || $rmax) $b['revenue_range'] = array_filter(['min' => $rmin ?: null, 'max' => $rmax ?: null]);
    if (count($b) <= 2) throw new CrmException(t('اختار فلتر واحد على الأقل (مسمى وظيفي أو دولة أو مجال).'));
    $j = crm_api('/mixed_people/api_search', $b);
    $out = [];
    foreach ((array)($j['people'] ?? []) as $p) {
        if (empty($p['id'])) continue;
        $o = (array)($p['organization'] ?? []);
        $out[] = ['id' => (string)$p['id'], 'name' => trim(($p['first_name'] ?? '') . ' ' . ($p['last_name'] ?? $p['last_name_obfuscated'] ?? '')),
            'title' => (string)($p['title'] ?? ''), 'company' => (string)($o['name'] ?? ''), 'industry' => (string)($o['industry'] ?? ''),
            'size' => (int)($o['estimated_num_employees'] ?? 0), 'city' => trim(implode('، ', array_filter([(string)($p['city'] ?? $o['city'] ?? ''), (string)($p['country'] ?? $o['country'] ?? '')]))),
            'country' => (string)($p['country'] ?? $o['country'] ?? ''),
            'has_email' => !empty($p['has_email']), 'has_phone' => !empty($p['has_direct_phone']) && $p['has_direct_phone'] !== 'No'];
    }
    $total = (int)($j['total_entries'] ?? $j['pagination']['total_entries'] ?? 0);
    return ['people' => $out, 'total' => $total, 'page' => $b['page']];
}

/** كمّل بيانات Lead موجود من Apollo (بالإيميل أو الاسم + الشركة). بيملا الفاضي بس */
function crm_enrich_lead(array $l, array $prefs): array
{
    $parts = preg_split('/\s+/u', trim((string)$l['name']), 2);
    $b = ['reveal_personal_emails' => false];
    if (!empty($l['email'])) $b['email'] = $l['email'];
    if (!empty($l['ext_id']) && !preg_match('/^(ib|cm|ad|dom):/', (string)$l['ext_id'])) $b['id'] = $l['ext_id'];
    if (empty($b['email']) && empty($b['id'])) {
        if (empty($l['company'])) throw new CrmException(t('محتاجين إيميل العميل أو اسم شركته عشان Apollo يلاقيه.'));
        $b['first_name'] = $parts[0] ?? ''; $b['last_name'] = $parts[1] ?? ''; $b['organization_name'] = $l['company'];
    }
    if (empty($l['phone'])) { $b['reveal_phone_number'] = true; $b['webhook_url'] = crm_hook_url($prefs); }
    $p = (array)(crm_api('/people/match', $b)['person'] ?? []);
    if (!$p) throw new CrmException(t('Apollo مالقاش بيانات للشخص ده.'));
    $email = (string)($p['email'] ?? ''); if (stripos($email, 'not_unlocked') !== false) $email = '';
    $fill = ['title' => (string)($p['title'] ?? ''), 'linkedin' => (string)($p['linkedin_url'] ?? ''), 'company' => (string)($p['organization']['name'] ?? ''),
        'email' => mb_strtolower($email), 'country' => (string)($p['country'] ?? '')];
    $phone = crm_pick_phone($p);
    if ($phone !== '') $fill['phone'] = crm_norm_phone($phone, $fill['country'] ?: (string)$l['country']);
    $set = []; $vals = []; $got = [];
    foreach ($fill as $k => $v) if ($v !== '' && (string)($l[$k] ?? '') === '') { $set[] = "$k = ?"; $vals[] = mb_substr($v, 0, 255); $got[] = $k; }
    if (empty($l['ext_id']) && !empty($p['id'])) { $set[] = 'ext_id = ?'; $vals[] = mb_substr((string)$p['id'], 0, 64); }
    $pending = empty($l['phone']) && $phone === '' && !empty($b['reveal_phone_number']);
    if ($pending) { $set[] = 'phone_pending = 1'; if (!empty($p['id'])) crm_pend_map((string)$p['id'], (int)$l['id']); }
    $set[] = 'enriched_at = NOW()';
    if (!empty($p['email_status']) && $email !== '' && (empty($l['email']) || mb_strtolower((string)$l['email']) === mb_strtolower($email))) { $set[] = 'email_status = ?'; $vals[] = mb_substr((string)$p['email_status'], 0, 20); }
    $vals[] = (int)$l['id']; db()->prepare('UPDATE crm_leads SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($vals);
    $uid = (int)(current_user()['id'] ?? 0);
    db()->prepare('INSERT INTO crm_reveals (workspace_id, user_id, person_ext_id) VALUES (?, ?, ?)')->execute([(int)ws('id'), $uid ?: null, mb_substr((string)($p['id'] ?? 'enrich'), 0, 64)]);
    log_activity('crm.enrich', (string)$l['id']);
    return ['got' => $got, 'pending' => $pending];
}

/* ---------- تتبّع تغيّر الوظائف (Job-change tracking من Apollo) ---------- */
/** مقفول افتراضيًا: كل فحص بيصرف كريديت Apollo، فالمالك بيفعّله ويحدد سقف يومي */
function crm_jobtrack_on(): bool { return (int)setting('crm_jobtrack_' . (int)ws('id'), '0') === 1; }
function crm_jobtrack_cap(): int { return max(1, min(100, (int)setting('crm_jobtrack_cap_' . (int)ws('id'), '10'))); }

/**
 * يفحص عملاء ليهم Apollo id (مش يدوي/سوشيال)، يقارن شركتهم الحالية بالمسجّلة،
 * ويرصد تغيّر الوظيفة (activity + تنبيه + تحديث الشركة/المنصب). بيصرف كريديت لكل فحص.
 * بيرجّع عدد اللي اتغيّرت. كل عميل بيتفحص مرة كل 30 يوم بحد أقصى crm_jobtrack_cap في اليوم.
 */
function crm_jobchange_tick(?int $max = null): int
{
    if (!crm_has_key() || !crm_jobtrack_on()) return 0;
    $wid = (int)ws('id'); $max = $max ?? crm_jobtrack_cap();
    $st = db()->prepare("SELECT * FROM crm_leads WHERE workspace_id = ? AND stage <> 'lost' AND ext_id IS NOT NULL AND ext_id NOT REGEXP '^(ib|cm|ad|dom):' AND (job_checked_at IS NULL OR job_checked_at < ?) ORDER BY job_checked_at IS NOT NULL, job_checked_at LIMIT ?");
    $st->bindValue(1, $wid, PDO::PARAM_INT);
    $st->bindValue(2, date('Y-m-d H:i:s', time() - 30 * 86400));
    $st->bindValue(3, (int)$max, PDO::PARAM_INT);
    $st->execute();
    $changed = 0;
    foreach ($st->fetchAll() as $l) {
        try { $p = (array)(crm_api('/people/match', ['id' => $l['ext_id'], 'reveal_personal_emails' => false])['person'] ?? []); }
        catch (CrmPlanException $e) { break; } // الخطة مش بتسمح بالـ enrichment: وقّف الدفعة من غير ما نحرق محاولات
        catch (CrmException $e) { db()->prepare('UPDATE crm_leads SET job_checked_at = NOW() WHERE id = ?')->execute([(int)$l['id']]); continue; }
        $newCo = trim((string)($p['organization']['name'] ?? '')); $newTitle = trim((string)($p['title'] ?? ''));
        $oldCo = trim((string)$l['company']);
        $isChange = $newCo !== '' && $oldCo !== '' && mb_strtolower($newCo) !== mb_strtolower($oldCo);
        $set = ['job_checked_at = NOW()']; $vals = [];
        if ($isChange) {
            $set[] = 'job_prev = ?'; $vals[] = mb_substr($oldCo, 0, 255);
            $set[] = 'company = ?'; $vals[] = mb_substr($newCo, 0, 255);
            $set[] = 'job_change_at = NOW()';
            if ($newTitle !== '' && mb_strtolower($newTitle) !== mb_strtolower((string)$l['title'])) { $set[] = 'title = ?'; $vals[] = mb_substr($newTitle, 0, 255); }
        }
        $vals[] = (int)$l['id'];
        db()->prepare('UPDATE crm_leads SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($vals);
        if ($isChange) {
            crm_act_add((int)$l['id'], 'note', note('🔀 غيّر شركته من «%s» لـ «%s»%s', note_raw($oldCo), note_raw($newCo), $newTitle !== '' ? note_list([' ', note(' — المنصب: %s', note_raw($newTitle))], '') : ''));
            crm_notify(!empty($l['owner_id']) ? (int)$l['owner_id'] : null, (int)$l['id'], 'jobchange', ['🔀 %s غيّر شركته لـ %s — فرصة تتواصل من جديد.', (string)$l['name'], $newCo]);
            log_activity('crm.jobchange', $l['id'] . ' ' . $newCo);
            $changed++;
        }
    }
    return $changed;
}

/** Sequences بتاعة Apollo (رسايل إيميل متتابعة). محتاجة Master Key */
function crm_sequences(): array
{
    $j = crm_api('/emailer_campaigns/search', ['per_page' => 50]);
    $out = [];
    foreach ((array)($j['emailer_campaigns'] ?? []) as $c) if (!empty($c['id'])) $out[] = ['id' => (string)$c['id'], 'name' => (string)($c['name'] ?? $c['id']), 'active' => !empty($c['active'])];
    $acc = [];
    foreach ((array)(crm_api('/email_accounts', [], null, 'GET')['email_accounts'] ?? []) as $a) if (!empty($a['id'])) $acc[] = ['id' => (string)$a['id'], 'email' => (string)($a['email'] ?? '')];
    return ['seqs' => $out, 'accounts' => $acc];
}
function crm_add_to_sequence(array $l, string $seq, string $acc, string $seqName = ''): void
{
    if (empty($l['email'])) throw new CrmException(t('العميل ده مالوش إيميل، والـ Sequence بيبعت إيميلات.'));
    if (!empty($l['unsub'])) throw new CrmException(t('العميل ده لغى الاشتراك في الإيميلات.'));
    $parts = preg_split('/\s+/u', trim((string)$l['name']), 2);
    $c = (array)(crm_api('/contacts', ['first_name' => $parts[0] ?? '', 'last_name' => $parts[1] ?? '', 'email' => $l['email'], 'organization_name' => (string)$l['company'],
        'title' => (string)$l['title'], 'run_dedupe' => true])['contact'] ?? []);
    if (empty($c['id'])) throw new CrmException(t('Apollo ماقبلش يضيف العميل كجهة اتصال.'));
    crm_api('/emailer_campaigns/' . rawurlencode($seq) . '/add_contact_ids', ['emailer_campaign_id' => $seq, 'contact_ids' => [(string)$c['id']], 'send_email_from_email_account_id' => $acc]);
    crm_act_add((int)$l['id'], 'email', note('اتضاف لـ Sequence: %s', $seqName ?: $seq));
    if ($l['stage'] === 'new' && isset(crm_stages_in((string)($l['pipeline'] ?? 'sales'))['contacted'])) { db()->prepare("UPDATE crm_leads SET stage = 'contacted' WHERE id = ?")->execute([(int)$l['id']]); crm_act_stage((int)$l['id'], 'new', 'contacted'); }
    log_activity('crm.sequence', $l['id'] . ' ' . $seq);
}

/** القوايم = تاج على الـ Lead (بيتضاف من غير ما يمسح التاجات القديمة) */
function crm_add_tag(int $leadId, string $tag): bool
{
    $tag = mb_substr(trim(str_replace([',', '،'], ' ', $tag)), 0, 30); if ($tag === '') return false;
    /* جملة واحدة: تاجان من نافذتين معًا يبقيان كلاهما */
    $up = db()->prepare("UPDATE crm_leads SET tags = IF(COALESCE(tags, '') = '', ?, CONCAT(tags, ', ', ?)) WHERE id = ? AND workspace_id = ? AND NOT FIND_IN_SET(LOWER(?), LOWER(REPLACE(COALESCE(tags, ''), ', ', ',')))
        AND (COALESCE(tags, '') = '' OR (CHAR_LENGTH(tags) - CHAR_LENGTH(REPLACE(tags, ',', '')) < 11 AND CHAR_LENGTH(tags) + 2 + CHAR_LENGTH(?) <= 255))");
    $up->execute([$tag, $tag, $leadId, (int)ws('id'), $tag, $tag]); if ($up->rowCount()) return true;
    $st = db()->prepare('SELECT tags FROM crm_leads WHERE id = ? AND workspace_id = ?'); $st->execute([$leadId, (int)ws('id')]); $all = (string)$st->fetchColumn();
    if ($all !== '' && (count(explode(',', $all)) >= 12 || mb_strlen($all . ', ' . $tag) > 255) && !in_array(mb_strtolower($tag), array_map('trim', explode(',', mb_strtolower($all))), true)) throw new CrmException(t('وصل العميل إلى الحد الأقصى من التاجات (12). احذف تاجًا أولًا.'));
    return false;
}
/** قفل على عميل واحد حتى نهاية الطلب: ما يُقرأ ثم يُكتب (الأرقام والحقول المخصصة والتاجات) لا يمحو تعديل زميل */
function crm_lead_lock(int $id): bool { return ai_lock('ldw' . $id, (int)ws('id'), 8); }
/** يحذف العميل وما يتبعه بعد حفظ نسخته في سلة المحذوفات: كله أو لا شيء. يعيد رقمه في السلة */
function crm_delete_lead(array $l, int $uid): int
{
    $wid = (int)ws('id'); $lid = (int)$l['id']; $rel = ['crm_acts', 'crm_deals', 'crm_tasks', 'crm_visits', 'crm_notifs', 'crm_mails', 'crm_bookings'];
    try { db()->beginTransaction(); $snap = ['lead' => $l, 'rel' => []];
        foreach ($rel as $tb) { $q = db()->prepare("SELECT * FROM $tb WHERE lead_id = ? AND workspace_id = ?"); $q->execute([$lid, $wid]); $snap['rel'][$tb] = $q->fetchAll(PDO::FETCH_ASSOC); }
        $data = json_encode($snap, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); if ($data === false) throw new RuntimeException('trash snapshot');
        db()->prepare('INSERT INTO crm_trash (workspace_id, lead_id, name, data, deleted_by) VALUES (?, ?, ?, ?, ?)')->execute([$wid, $lid, mb_substr((string)$l['name'], 0, 255), $data, $uid]); $id = (int)db()->lastInsertId();
        foreach ($rel as $tb) db()->prepare("DELETE FROM $tb WHERE lead_id = ? AND workspace_id = ?")->execute([$lid, $wid]);
        db()->prepare('DELETE FROM crm_leads WHERE id = ? AND workspace_id = ?')->execute([$lid, $wid]);
        db()->commit(); return $id;
    } catch (Throwable $ex) { if (db()->inTransaction()) db()->rollBack(); throw $ex; }
}
/** سطور السجل التي يكتبها النظام: تُعرض بلغة من يقرأ، ولو كُتبت بلغة أخرى. كلام الأشخاص يبقى كما هو */
function crm_act_tr(string $b): string
{
    if (note_dec($b) !== null) return note_text($b);
    static $re = []; $l = lang();
    if (!isset($re[$l])) { $re[$l] = [];
        $keys = ['اتدمج معاه: %s', 'أُلغي الدمج مع: %s', 'أُنشئ رابط عرض السعر: %s', 'أُضيف من رسالة بريد', 'اتضاف لـ Sequence: %s', 'القيمة المكتوبة %s استُبدلت بمجموع الصفقات.', 'سبب الخسارة: %s', 'اتنقل لموظف تاني أوتوماتيك عشان محدش رد في %s ساعة', 'فتح صفحة مهمة على موقعك', 'إشارات شراء: %s إشارة توسع، %s خبرًا حديثًا', 'حجز اجتماع: %s (%s دقيقة)', 'اتحولت من منافسة: %s', 'مكالمة من رقم الشركة %s', 'أُضيف من بطاقة عمل', 'تغيّر المسؤول إلى %s', 'أُضيفت مهمة: %s', 'أُنجزت مهمة: %s', 'أُعيد فتح مهمة: %s', 'اتسلّم لـ %s', 'أُزيل المسؤول', 'حُذفت الصفقة: %s', 'الرقم الخاطئ الذي أُزيل: %s', 'نُقل إلى المسار: %s', 'لغى الاشتراك في الإيميلات', 'ضغط على رابط في الإيميل "%s"', 'جاء بإحالة من %s', 'نموذج الموقع', 'فتح الرابط اللي بعتهوله', 'تغيّر الاسم من «%s» إلى «%s»', 'تغيّرت الشركة من «%s» إلى «%s»'];
        foreach ($keys as $k) { $now = t($k); $v = array_unique([$k, with_lang('ar', function () use ($k) { return t($k); }), with_lang('en', function () use ($k) { return t($k); })]);
            foreach ($v as $x) if ($x !== $now) $re[$l][] = ['/^' . str_replace('%s', '(.+?)', preg_quote($x, '/')) . '$/u', $k]; } }
    $p = explode("\n", $b, 2); if (!preg_match('/^((?:[^\p{L}\p{N}“"«(]+\s)?)(.+)$/u', $p[0], $m)) return $b;
    foreach ($re[$l] as [$r, $k]) if (preg_match($r, $m[2], $a)) return $m[1] . t($k, ...array_slice($a, 1)) . (isset($p[1]) ? "\n" . $p[1] : '');
    return $b;
}
/** ما كتبه الشخص في السجل أو المتابعة يبقى حرفيًا، ولو طابق سطرًا يكتبه النظام */
function crm_typed(string $s): string
{
    $s = trim($s); if ($s === '' || note_raw($s) !== $s) return note_raw($s);
    foreach (['ar', 'en'] as $lg) if (with_lang($lg, function () use ($s) { return crm_act_tr($s) !== $s || crm_note_tr($s) !== $s; })) return "\u{200B}" . $s;
    return $s;
}
/** ملاحظة المتابعة كما أُرسلت من الحقل: إن لم يغيّرها العضو تبقى بمفتاحها، وإلا يُحفظ نصه */
function crm_next_in(string $new, ?string $old): ?string
{
    $new = trim($new); if ($new === '') return null; if ((string)$old !== '' && $new === trim(crm_note_tr((string)$old))) return $old;
    return mb_substr(crm_typed($new), 0, 255);
}
/** ما يكتبه النظام في سجل العميل: للبحث بلغة القارئ. أضف المفتاح هنا مع كل note() جديدة تُحفظ في السجل */
const CRM_LOG_KEYS = [
    '🔀 غيّر شركته من «%s» لـ «%s»%s', ' — المنصب: %s', 'اتضاف لـ Sequence: %s', 'القيمة المكتوبة %s استُبدلت بمجموع الصفقات.',
    'سبب الخسارة: %s', 'اتنقل لموظف تاني أوتوماتيك عشان محدش رد في %s ساعة', 'فتح صفحة مهمة على موقعك', 'اتضاف أوتوماتيك من %s، كلّمه',
    'فتح إيميل السلسلة «%s»', 'ضغط رابطًا في إيميل السلسلة «%s»', 'ارتدّ إيميل السلسلة «%s»: العنوان غير صالح.', 'ردّ على إيميل السلسلة «%s»',
    'ردّ على السلسلة: تابِع الآن', 'إشارات شراء: %s إشارة توسع، %s خبرًا حديثًا', 'اتدمج معاه: %s', 'قيم لم تُنقل إلى البطاقة:',
    'أُلغي الدمج مع: %s', 'نُقلت الصفقة «%1$s» إلى العميل «%2$s».', 'نُقلت إليه الصفقة «%1$s» من العميل «%2$s».', 'أُضيفت من ملف: %s فرصة.',
    'أُنشئ رابط عرض السعر: %s', 'وافق %s على عرض السعر %s. الإجمالي: %s', 'اعتذر العميل عن عرض السعر: %s', 'اعتذر العميل عن عرض السعر.',
    'طلب العميل تجديد عرض السعر المنتهي.', 'سؤال عن عرض السعر: %s', 'طلب حجز موعد', 'الموعد المطلوب (لم يُحجز): %s',
    'الاسم: %s', 'الرقم: %s', 'البريد: %s', 'كتب الزائر بيانات تختلف عن المسجّلة. تأكد منه قبل تعديلها:',
    'حجز اجتماع: %s (%s دقيقة)', 'نُقل إلى المسار: %s', 'تغيّر المسؤول إلى %s', 'أُزيل المسؤول',
    'أُضيفت مهمة: %s', 'أُنجزت مهمة: %s', 'حُذفت مهمة: %s', 'اتسلّم لـ %s',
    'حُذفت الصفقة: %s', 'الرقم الخاطئ الذي أُزيل: %s', 'تغيّر الاسم من «%s» إلى «%s»', 'تغيّرت الشركة من «%s» إلى «%s»',
    'لغى الاشتراك في الإيميلات', 'ضغط على رابط في الإيميل "%s"', 'ضغط على رابط في إيميلك، كلّمه دلوقتي', '📞 طلب مكالمة. اتصل به الآن',
    'أرسل نموذج الموقع. تواصل معه', 'جاء بإحالة من %s', 'أحال عميلًا جديدًا: %s', 'أسئلة التأهيل',
    'نموذج الموقع', 'فتح الرابط اللي بعتهوله', 'في البطاقة: %s: %s', 'استُبدل %s، وكان: %s',
    'أُضيف من بطاقة عمل', 'اتحولت من منافسة: %s', 'رقم الهاتف %s مسجّل أيضًا لدى العميل «%s» (#%s). قد يكون مكررًا، راجعه وادمجه.', 'أُعيد فتح مهمة: %s',
    'سُلّمت مكافأة الإحالة (%s)', 'رد', 'مارد', 'مشغول/قفل', 'رقم غلط', 'قال كلّمني بعدين',
    'أُضيف من رسالة بريد', 'مكالمة من رقم الشركة %s',
];
/** صيغ LIKE لأسطر النظام التي تظهر فيها الكلمة بلغة القارئ (المحفوظ مفتاح عربي) */
function crm_note_likes(string $word, array $keys = CRM_LOG_KEYS): array
{
    $o = []; $w = mb_strtolower(trim($word)); if (mb_strlen($w) < 2) return [];
    foreach ($keys as $k) if (mb_strpos(mb_strtolower(t($k)), $w) !== false) $o[] = '%"t":"' . addcslashes(substr(note_enc(['x' => $k]), 6, -2), '%_\\') . '"%';
    return $o;
}
/** قنوات التواصل مع العميل (للعرض في نافذة العميل) */
function crm_channels(): array
{
    return ['email' => ['✉️', t('بريد إلكتروني')], 'wa' => ['💬', t('واتساب')], 'call' => ['📞', t('مكالمة')], 'task' => ['✅', t('مهمة')]];
}
/** ملء متغيرات الرسائل والإيميلات: {name} {company} {me} {book} {site} */
function crm_fill_vars(string $b, array $l): string
{
    $first = first_name((string)$l['name']);
    $me = '';
    static $own = []; $o = (int)($l['owner_id'] ?? 0); /* 25 رسالة لمسؤول واحد: قراءة اسمه مرة */
    if ($o) { if (!isset($own[$o])) { $st = db()->prepare('SELECT name FROM users WHERE id = ?'); $st->execute([$o]); $own[$o] = (string)$st->fetchColumn(); } $me = $own[$o]; }
    $site = (string)setting('crm_site_url_' . (int)ws('id'), '');
    return strtr($b, ['{name}' => $first, '{company}' => (string)$l['company'], '{me}' => $me ?: (string)(current_user()['name'] ?? ''), '{book}' => strpos($b, '{book}') !== false ? crm_book_url() : '',
        '{site}' => strpos($b, '{site}') !== false && $site !== '' && !empty($l['id']) ? crm_track_link($l, $site) : $site]);
}

/* ---------- الصفقات + تاريخ الفوز + تقارير الفريق ---------- */
/** تاريخ "بقى عميل" بيتظبط لوحده بعد أي تعديل (أي مكان غيّر المرحلة) */
function crm_sync_won(): void
{
    $wid = (int)ws('id'); if (!$wid) return;
    try {
        // تاريخ الكسب من سجل المراحل، لا من وقت فتح التقرير. ومن أُرجع بالخطأ ثم أُعيد خلال 7 أيام يبقى على تاريخه الأول
        $q = db()->prepare("SELECT id FROM crm_leads WHERE workspace_id = ? AND stage = 'won' AND won_at IS NULL LIMIT 500"); $q->execute([$wid]);
        if ($ids = $q->fetchAll(PDO::FETCH_COLUMN)) {
            $h = db()->prepare("SELECT st, created_at FROM crm_acts WHERE workspace_id = ? AND lead_id = ? AND kind = 'stage' AND st LIKE '%won%' ORDER BY id DESC LIMIT 60"); $u = db()->prepare("UPDATE crm_leads SET won_at = COALESCE(?, NOW()) WHERE id = ? AND workspace_id = ? AND stage = 'won' AND won_at IS NULL");
            foreach ($ids as $id) { $h->execute([$wid, $id]); $w = $left = null;
                foreach ($h->fetchAll(PDO::FETCH_NUM) as [$s, $at]) { if (str_ends_with((string)$s, '>won')) { if ($w !== null && $left === null) break; $w = (string)$at; $left = null; } elseif (str_starts_with((string)$s, 'won>')) { if ($w === null || strtotime($w) - strtotime((string)$at) > 7 * 86400) break; $left = (string)$at; } }
                $u->execute([$w, $id, $wid]); }
        }
        db()->prepare("UPDATE crm_leads SET won_at = NULL WHERE workspace_id = ? AND stage <> 'won' AND won_at IS NOT NULL")->execute([$wid]);
    } catch (Throwable $e) {}
}
/**
 * المبيعات في مدى زمني، وهي المصدر الوحيد لكل صفحة تعرض صفقات مكسوبة أو قيمتها: [المسؤول، العميل، القيمة، الوقت].
 * صفقة مكسوبة بتاريخ إغلاقها ومسؤولها، أو عميل كُسب بقيمة مكتوبة عليه وليست له أي صفقة. مسار المبيعات وحده.
 * $uid: مبيعات هذا العضو، و$free يضم غير المسندة
 */
function crm_sales(int $wid, string $from, string $to, ?int $uid = null, bool $free = false): array
{
    $st = db()->prepare("SELECT s.o, s.lead_id, s.v, s.at FROM (
        SELECT COALESCE(d.owner_id, l.owner_id, 0) o, d.lead_id, d.value v, d.closed_at at FROM crm_deals d JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id WHERE d.workspace_id = ? AND d.status = 'won' AND d.closed_at >= ? AND d.closed_at < ? AND l.pipeline = 'sales'
        UNION ALL
        SELECT COALESCE(l.owner_id, 0), l.id, COALESCE(l.deal_value, 0), l.won_at FROM crm_leads l WHERE l.workspace_id = ? AND l.stage = 'won' AND l.won_at >= ? AND l.won_at < ? AND l.pipeline = 'sales' AND NOT EXISTS (SELECT 1 FROM crm_deals d WHERE d.workspace_id = l.workspace_id AND d.lead_id = l.id)
    ) s" . ($uid === null ? '' : ' WHERE s.o = ' . $uid . ($free && setting('crm_free_mgr_' . $wid, '0') !== '1' ? ' OR s.o = 0' : '')));
    $st->execute([$wid, $from, $to, $wid, $from, $to]);
    return array_map(function ($r) { return [(int)$r[0], (int)$r[1], (float)$r[2], (string)$r[3]]; }, $st->fetchAll(PDO::FETCH_NUM));
}
/** SQL: ما كسبناه من العميل l حتى الآن (صفقاته المكسوبة، أو قيمته المكتوبة إن لم تكن له صفقات) */
const CRM_WON_VALUE = "(CASE WHEN l.pipeline <> 'sales' THEN 0 WHEN EXISTS (SELECT 1 FROM crm_deals d WHERE d.workspace_id = l.workspace_id AND d.lead_id = l.id) THEN (SELECT COALESCE(SUM(d.value), 0) FROM crm_deals d WHERE d.workspace_id = l.workspace_id AND d.lead_id = l.id AND d.status = 'won') WHEN l.stage = 'won' THEN COALESCE(l.deal_value, 0) ELSE 0 END)";
function crm_deal_statuses(): array { return ['open' => t('مفتوحة'), 'won' => t('اتقفلت بنجاح'), 'lost' => t('خسرناها'), 'skip' => t('لم نشارك')]; }
function crm_deals(int $leadId): array
{
    $st = db()->prepare('SELECT id, title, value, status, close_at, closed_at, ref, ref_key, our_ref, phase, note FROM crm_deals WHERE workspace_id = ? AND lead_id = ? ORDER BY status = \'open\' DESC, id DESC');
    $st->execute([(int)ws('id'), $leadId]);
    return array_map(function ($d) { $d['id'] = (int)$d['id']; $d['value'] = (float)$d['value']; return $d; }, $st->fetchAll());
}
/** قبل أول صفقة: بيع مكتوب على العميل يبقى صفقة بتاريخه، إلا إن كانت الصفقة الجديدة هي البيع نفسه. والتقدير يُذكر في السجل قبل أن تحل محله الصفقات */
function crm_past_sale(array $l, float $val, string $status): bool
{
    $v = (float)$l['deal_value']; if ($v <= 0 || crm_deals((int)$l['id'])) return false;
    if ($l['stage'] === 'won' && !($status === 'won' && $v === $val)) { db()->prepare("INSERT INTO crm_deals (workspace_id, lead_id, owner_id, title, value, status, closed_at) VALUES (?, ?, ?, ?, ?, 'won', COALESCE(?, NOW()))")->execute([(int)ws('id'), (int)$l['id'], (int)$l['owner_id'] ?: null, t('بيع سابق'), $v, $l['won_at'] ?? null]); return true; }
    if ($l['stage'] !== 'won' && $v !== $val) crm_act_add((int)$l['id'], 'note', note('القيمة المكتوبة %s استُبدلت بمجموع الصفقات.', crm_num_out($l['deal_value'])));
    return false;
}
/** قيمة الصفقات المفتوحة على العميل بتتحسب في deal_value عشان القمع والتقييم يفضلوا شغالين */
function crm_deals_rollup(int $leadId): void
{
    $st = db()->prepare("SELECT COUNT(*), COALESCE(SUM(CASE WHEN status NOT IN ('lost', 'skip') THEN value END), 0) FROM crm_deals WHERE workspace_id = ? AND lead_id = ?");
    $st->execute([(int)ws('id'), $leadId]); [$n, $sum] = $st->fetch(PDO::FETCH_NUM);
    if ((int)$n) db()->prepare('UPDATE crm_leads SET deal_value = ? WHERE id = ? AND workspace_id = ?')->execute([(float)$sum, $leadId, (int)ws('id')]);
}
/** الفترة السابقة للمقارنة: الشهر والربع والسنة بالقدر نفسه الذي مضى منها، وغيرها بعدد الأيام نفسه قبلها مباشرة */
function crm_period_prev(string $p, string $from, string $to): array
{
    $s = new DateTimeZone(date_default_timezone_get()); $tz = new DateTimeZone(site_timezone()); $n = new DateTime('now', $tz);
    $a = (new DateTime($from, $s))->setTimezone($tz); $b = (new DateTime($to, $s))->setTimezone($tz); $cut = $b > $n; if ($cut) $b = clone $n; if ($b < $a) $b = clone $a;
    $mv = ['month' => '-1 month', 'last_month' => '-1 month', 'quarter' => '-3 months', 'year' => '-1 year'][$p] ?? '';
    if ($mv !== '') { $x = (clone $a)->modify($mv); $y = $cut ? min((clone $x)->modify('+' . (int)$a->diff($b)->days . ' days')->setTime((int)$b->format('H'), (int)$b->format('i')), clone $a) : clone $a; }
    else { $d = max(1, (int)(clone $a)->setTime(0, 0)->diff((clone $b)->modify('-1 second')->setTime(0, 0))->days + 1); $x = (clone $a)->modify('-' . $d . ' days'); $y = (clone $b)->modify('-' . $d . ' days'); }
    return [$x->setTimezone($s)->format('Y-m-d H:i:s'), $y->setTimezone($s)->format('Y-m-d H:i:s')];
}
/** صفقات crm_sales بأسمائها للعرض والتصدير، الأحدث أولًا */
function crm_sales_list(string $from, string $to, ?int $uid = null): array
{
    $wid = (int)ws('id'); $S = crm_sales($wid, $from, $to, $uid); usort($S, function ($a, $b) { return strcmp($b[3], $a[3]); }); $L = [];
    foreach (array_chunk(array_values(array_unique(array_column($S, 1))), 500) as $ch) { $q = db()->prepare('SELECT id, name, company, source FROM crm_leads WHERE workspace_id = ? AND id IN (' . implode(',', array_fill(0, count($ch), '?')) . ')'); $q->execute(array_merge([$wid], $ch)); foreach ($q->fetchAll() as $r) $L[(int)$r['id']] = $r; }
    return array_map(function ($r) use ($L) { $l = $L[$r[1]] ?? []; return ['o' => $r[0], 'id' => $r[1], 'v' => $r[2], 'at' => $r[3], 'name' => (string)($l['name'] ?? ''), 'company' => (string)($l['company'] ?? ''), 'src' => (string)($l['source'] ?? '')]; }, $S);
}
/** فترة التقرير */
function crm_period(string $p, string $cf = '', string $ct = ''): array
{
    $tz = new DateTimeZone(site_timezone()); $n = new DateTime('now', $tz);
    if ($p === 'custom') { // يومان يختارهما المستخدم، واليوم الأخير داخل الفترة
        $a = new DateTime($cf . ' 00:00:00', $tz); $b = (new DateTime($ct . ' 00:00:00', $tz))->modify('+1 day'); $s = new DateTimeZone(date_default_timezone_get());
        return [$a->setTimezone($s)->format('Y-m-d H:i:s'), $b->setTimezone($s)->format('Y-m-d H:i:s')];
    }
    switch ($p) {
        case 'last_month': $a = (new DateTime('first day of last month', $tz))->setTime(0, 0); $b = (new DateTime('first day of this month', $tz))->setTime(0, 0); break;
        case '7d': $a = (clone $n)->modify('-6 days')->setTime(0, 0); /* أيام كاملة بتوقيت الشركة، واليوم منها: الرقم لا يتغير بساعة الفتح */ $b = (clone $n)->modify('+1 minute'); break;
        case '30d': $a = (clone $n)->modify('-29 days')->setTime(0, 0); $b = (clone $n)->modify('+1 minute'); break;
        case 'quarter': $a = (new DateTime('now', $tz))->setDate((int)$n->format('Y'), intdiv((int)$n->format('n') - 1, 3) * 3 + 1, 1)->setTime(0, 0); $b = (clone $a)->modify('+3 months'); break;
        case 'year': $a = (new DateTime('now', $tz))->setDate((int)$n->format('Y'), 1, 1)->setTime(0, 0); $b = (clone $a)->modify('+1 year'); break;
        default: $a = (new DateTime('first day of this month', $tz))->setTime(0, 0); $b = (new DateTime('first day of next month', $tz))->setTime(0, 0);
    }
    $a->setTimezone(new DateTimeZone(date_default_timezone_get())); $b->setTimezone(new DateTimeZone(date_default_timezone_get()));
    return [$a->format('Y-m-d H:i:s'), $b->format('Y-m-d H:i:s')];
}
/** أداء كل موظف في فترة: عملاء جداله، تواصل، مكالمات ردت، عملاء كسبهم، قيمة، أول رد، كريديت Apollo */
function crm_team_report(string $from, string $to): array
{
    $wid = (int)ws('id'); crm_sync_won();
    $rows = [];
    $blank = ['leads' => 0, 'contacts' => 0, 'calls' => 0, 'answered' => 0, 'won' => 0, 'value' => 0.0, 'resp' => [], 'reveals' => 0, 'open' => 0, 'overdue' => 0];
    $rows[0] = ['id' => 0, 'name' => t('من غير مسؤول')] + $blank;
    foreach (crm_members() as $m) $rows[(int)$m['id']] = ['id' => (int)$m['id'], 'name' => $m['name'], 'leads' => 0, 'contacts' => 0, 'calls' => 0, 'answered' => 0, 'won' => 0, 'value' => 0.0, 'resp' => [], 'reveals' => 0, 'open' => 0, 'overdue' => 0];
    $q = function ($sql, $args) { $st = db()->prepare($sql); $st->execute($args); return $st->fetchAll(PDO::FETCH_NUM); };
    // أعضاء غادروا الشركة: مبيعاتهم وعملاؤهم يبقون في الإجمالي بدل أن يختفوا
    foreach ($q('SELECT DISTINCT x.o, u.name FROM (SELECT owner_id o FROM crm_leads WHERE workspace_id = ? UNION SELECT user_id o FROM crm_acts WHERE workspace_id = ? AND created_at >= ? AND created_at < ?) x JOIN users u ON u.id = x.o', [$wid, $wid, $from, $to]) as [$u, $nm]) if (!isset($rows[(int)$u])) $rows[(int)$u] = ['id' => (int)$u, 'name' => t('%s (عضو سابق)', $nm), 'gone' => 1] + $blank;
    foreach ($rows as $u => $_) $rows[$u]['cwon'] = 0;
    foreach ($q("SELECT COALESCE(owner_id, 0) o, COUNT(*), SUM(stage = 'won' AND pipeline = 'sales') FROM crm_leads WHERE workspace_id = ? AND created_at >= ? AND created_at < ? AND COALESCE(source, '') <> 'import' GROUP BY o", [$wid, $from, $to]) as [$u, $n, $cw]) if (isset($rows[$u])) { $rows[$u]['leads'] = (int)$n; $rows[$u]['cwon'] = (int)$cw; }
    foreach ($q("SELECT user_id, kind, COUNT(*), SUM(body LIKE ? OR body LIKE ? OR body LIKE ?) FROM crm_acts WHERE workspace_id = ? AND created_at >= ? AND created_at < ? AND kind IN ('call','wa','email','meet') AND user_id IS NOT NULL GROUP BY user_id, kind", ['[' . with_lang('ar', 'crm_call_outcomes')['answered'] . ']%', '[' . with_lang('en', 'crm_call_outcomes')['answered'] . ']%', addcslashes('{"l":["[",' . note(CRM_OUTCOMES['answered']), '%_\\') . '%', $wid, $from, $to]) as [$u, $k, $n, $ans]) {
        if (!isset($rows[$u])) continue; $rows[$u]['contacts'] += (int)$n; if ($k === 'call') { $rows[$u]['calls'] += (int)$n; $rows[$u]['answered'] += (int)$ans; }
    }
    foreach (crm_sales($wid, $from, $to) as [$u, , $v]) { if (!isset($rows[$u])) { $nq = db()->prepare('SELECT name FROM users WHERE id = ?'); $nq->execute([$u]); $rows[$u] = ['id' => $u, 'name' => t('%s (عضو سابق)', (string)$nq->fetchColumn()), 'gone' => 1, 'cwon' => 0] + $blank; } $rows[$u]['won']++; $rows[$u]['value'] += $v; }
    // سرعة أول رد: من إضافة العميل إلى أول تواصل، وتُنسب إلى من تواصل فعلًا
    foreach ($q("SELECT COALESCE(NULLIF(SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(a.user_id, 0) ORDER BY a.created_at, a.id), ',', 1), '0'), l.owner_id, 0), TIMESTAMPDIFF(MINUTE, l.created_at, MIN(a.created_at)) FROM crm_leads l JOIN crm_acts a ON a.lead_id = l.id AND a.workspace_id = l.workspace_id AND a.kind IN ('call','wa','email','meet') WHERE l.workspace_id = ? AND l.created_at >= ? AND l.created_at < ? AND COALESCE(l.source, '') <> 'import' GROUP BY l.id, l.owner_id", [$wid, $from, $to]) as [$u, $mins]) if (isset($rows[$u = (int)$u]) && $mins !== null) $rows[$u]['resp'][] = max(0, (int)$mins);
    foreach ($q('SELECT user_id, COUNT(*) FROM crm_reveals WHERE workspace_id = ? AND created_at >= ? AND created_at < ? GROUP BY user_id', [$wid, $from, $to]) as [$u, $n]) if (isset($rows[$u])) $rows[$u]['reveals'] = (int)$n;
    foreach ($q("SELECT COALESCE(owner_id, 0) o, COUNT(*), SUM(next_at IS NOT NULL AND next_at < NOW()) FROM crm_leads WHERE workspace_id = ? AND stage NOT IN ('won','lost') GROUP BY o", [$wid]) as [$u, $n, $od]) if (isset($rows[$u])) { $rows[$u]['open'] = (int)$n; $rows[$u]['overdue'] = (int)$od; }
    $any = false; foreach ($rows[0] as $k => $v) if (is_numeric($v) && $k !== 'id' && $v) $any = true;
    if (!$any) unset($rows[0]);
    foreach ($rows as &$r) { sort($r['resp']); $c = count($r['resp']); $r['resp'] = $c ? (int)round($c % 2 ? $r['resp'][intdiv($c, 2)] : ($r['resp'][$c / 2 - 1] + $r['resp'][$c / 2]) / 2) : null; } unset($r); // الوسيط مش المتوسط عشان حالة واحدة متبوظش الرقم
    return array_values(array_filter($rows, function ($r) { return empty($r['gone']) || $r['leads'] || $r['won'] || $r['value'] || $r['contacts'] || $r['open']; }));
}
/** الأهداف الشهرية: {team:{won,value,contacts}, users:{id:{...}}} */
function crm_goals(string $ym): array
{
    $g = json_decode((string)setting('crm_goals_' . (int)ws('id') . '_' . $ym, ''), true);
    $g = is_array($g) ? $g + ['team' => [], 'users' => []] : ['team' => [], 'users' => []];
    if (function_exists('rp_goals')) { $r = rp_goals((int)ws('id'), $ym); foreach (['won' => 'won', 'value' => 'sales'] as $k => $m) $g['team'][$k] = (float)($r[$m]['target'] ?? 0); } // هدف الشركة للصفقات والمبيعات واحد: ما في صفحة الأهداف، وما حُذف منها لا يعود من هنا
    return $g;
}
function fmt_minutes(?int $m): string
{
    if ($m === null) return '-';
    if ($m < 60) return t('%s دقيقة', $m);
    if ($m < 1440) return t('%s ساعة', round($m / 60, 1));
    return t('%s يوم', round($m / 1440, 1));
}

/* ---------- إيميل من المنصة + تتبع الفتح والضغط (بكسل صغير + روابط بتعدّي علينا) ---------- */
/** $once: مفتاح ثابت للرسالة نفسها. العنوان الذي حُجز بهذا المفتاح لا تُرسل إليه ثانية ولو أُعيد الطلب */
function crm_send_email(array $l, string $subject, string $text, string $via = '', string $once = ''): array
{
    $wid = (int)ws('id');
    if (empty($l['email'])) throw new CrmException(t('العميل ده مالوش إيميل.'));
    if (!smtp_config($wid)) throw new CrmException(t('اربط SMTP من التكاملات الأول (Gmail ينفع ببلاش).'));
    if (!empty($l['unsub'])) throw new CrmException(t('العميل ده لغى الاشتراك في الإيميلات.'));
    if (trim($text) === '') throw new CrmException(t('اكتب نص الرسالة.'));
    $subject = mb_substr(trim($subject), 0, 255) ?: t('رسالة من %s', (string)(ws('name') ?? ''));
    $tok = $once !== '' ? substr(hash_hmac('sha256', $once, app_key()), 0, 32) : bin2hex(random_bytes(16));
    $base = base_url() . '/index.php?p=crm_t&k=' . $tok;
    // الروابط بتتحول عشان نعرف إنه ضغط، وبعدها بيروح للرابط الأصلي
    $html = preg_replace_callback('~https?://[^\s<>"\']+~u', function ($m) use ($base, $wid) { $u = html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'); return '<a href="' . e($base . '&u=' . rawurlencode($u) . '&s=' . crm_url_sig($wid, $u)) . '">' . e($u) . '</a>'; }, nl2br(e($text)));
    $html = crm_mail_wrap($html, $base . '&x=1') . '<img src="' . e($base . '&o=1') . '" width="1" height="1" alt="" style="display:block;border:0">';
    // كل إيميلات العميل (الأساسي + الإضافي)؛ كل عنوان بإيميل لوحده عشان التتبع يبقى لكل واحد
    $to = array_values(array_unique(array_filter(array_merge([(string)$l['email']], json_decode((string)($l['emails'] ?? ''), true) ?: []), function ($x) { return filter_var($x, FILTER_VALIDATE_EMAIL); })));
    $sent = 0; $had = 0; $err = null;
    foreach ($to as $i => $addr) {
        $tk = $i ? ($once !== '' ? substr(hash_hmac('sha256', $once . $addr, app_key()), 0, 32) : bin2hex(random_bytes(16))) : $tok; $bs = base_url() . '/index.php?p=crm_t&k=' . $tk;
        $h = $i ? str_replace([$base, e($base)], [$bs, e($bs)], $html) : $html;
        $keep = function () use ($wid, $l, $tk, $subject, $once) { $q = db()->prepare('INSERT ' . ($once !== '' ? 'IGNORE ' : '') . 'INTO crm_mails (workspace_id, lead_id, user_id, token, subject) VALUES (?, ?, ?, ?, ?)'); $q->execute([$wid, (int)$l['id'], (int)(current_user()['id'] ?? 0) ?: null, $tk, $subject]); return $q->rowCount(); };
        if ($once !== '' && !$keep()) { $had++; continue; } // حُجز قبل الإرسال: انقطاع بعده لا يعيد الرسالة
        try { send_mail($addr, $subject, $h, null, $wid); $sent++; } catch (Throwable $ex) { $err = $ex; if ($once !== '') db()->prepare('DELETE FROM crm_mails WHERE token = ? AND workspace_id = ?')->execute([$tk, $wid]); continue; }
        if ($once === '') $keep();
    }
    if (!$sent && $had) return ['token' => $tok, 'sent' => 0, 'had' => $had];
    if (!$sent) throw ($err ?: new CrmException(t('العميل ده مالوش إيميل.')));
    crm_act_add((int)$l['id'], 'email', ($via !== '' ? $via . ' ' : '') . '“' . $subject . '”' . "\n" . mb_substr($text, 0, 1500));
    db()->prepare('UPDATE crm_leads SET last_contact_at = NOW() WHERE id = ?')->execute([(int)$l['id']]);
    if ($l['stage'] === 'new' && isset(crm_stages_in((string)($l['pipeline'] ?? 'sales'))['contacted'])) { db()->prepare("UPDATE crm_leads SET stage = 'contacted' WHERE id = ?")->execute([(int)$l['id']]); crm_act_stage((int)$l['id'], 'new', 'contacted'); }
    return ['token' => $tok, 'sent' => $sent];
}
/** #72 قالب HTML للإيميل (لوجو ولون وتوقيع) + #73 رابط إلغاء الاشتراك في كل إيميل */
function crm_mail_tpl(): array
{
    return (json_decode((string)setting('crm_mail_tpl_' . (int)ws('id'), ''), true) ?: []) + ['on' => 0, 'color' => '#078248', 'logo' => '', 'sig' => '', 'footer' => ''];
}
function crm_mail_wrap(string $body, string $unsubUrl, ?array $c = null): string
{
    $c = $c ?? crm_mail_tpl(); $dir = is_rtl() ? 'rtl' : 'ltr';
    $un = '<a href="' . e($unsubUrl) . '" style="color:#5C6862">' . e(t('إلغاء الاشتراك في الرسائل')) . '</a>';
    if (empty($c['on'])) return '<div style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.7" dir="auto">' . $body . '</div><p style="font-family:Tahoma,Arial,sans-serif;font-size:11px;color:#8C9992;margin-top:24px">' . $un . '</p>';
    $col = preg_match('/^#[0-9a-f]{6}$/i', (string)$c['color']) ? $c['color'] : '#078248';
    $logo = preg_match('~^https?://~i', (string)$c['logo']) ? '<img src="' . e($c['logo']) . '" alt="" style="max-height:44px;max-width:180px;display:block">' : '<b style="font-size:18px;color:#fff">' . e((string)(ws('name') ?? '')) . '</b>';
    return '<div style="background:#F0F4F1;padding:24px 12px" dir="' . $dir . '"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#fff;border-radius:14px;overflow:hidden;font-family:Tahoma,Arial,sans-serif">'
        . '<tr><td style="background:' . $col . ';padding:18px 24px">' . $logo . '</td></tr>'
        . '<tr><td style="padding:24px;font-size:15px;line-height:1.8;color:#081510" dir="auto">' . $body . (trim((string)$c['sig']) !== '' ? '<div style="margin-top:20px;padding-top:14px;border-top:1px solid #DDE5E0;color:#424E48;font-size:14px">' . nl2br(e((string)$c['sig'])) . '</div>' : '') . '</td></tr>'
        . '<tr><td style="padding:14px 24px;background:#F6F8F6;font-size:11px;color:#8C9992">' . (trim((string)$c['footer']) !== '' ? nl2br(e((string)$c['footer'])) . '<br>' : '') . $un . '</td></tr></table></div>';
}
function crm_mails(int $leadId): array
{
    $st = db()->prepare('SELECT subject, opens, clicks, opened_at, clicked_at, created_at FROM crm_mails WHERE workspace_id = ? AND lead_id = ? ORDER BY id DESC LIMIT 20');
    $st->execute([(int)ws('id'), $leadId]);
    return $st->fetchAll();
}
/** نتايج المكالمة؛ "مارد" و"مشغول" بيحطوا محاولة تانية لوحدهم */
const CRM_OUTCOMES = ['answered' => 'رد', 'no_answer' => 'مارد', 'busy' => 'مشغول/قفل', 'wrong' => 'رقم غلط', 'later' => 'قال كلّمني بعدين']; // المحفوظ في السجل
function crm_call_outcomes(): array
{
    return ['answered' => t('رد'), 'no_answer' => t('مارد'), 'busy' => t('مشغول/قفل'), 'wrong' => t('رقم غلط'), 'later' => t('قال كلّمني بعدين')];
}

/* ---------- ذكاء العملاء بالحسابات (من غير AI ومن غير كريديت) ---------- */
/** تقييم 0-100 وأسبابه: بيانات تواصل + أهمية الوظيفة + المصدر + التفاعل + المرحلة − البرود */
function crm_score(array $l, int $acts = 0, int $now = 0): array
{
    $now = $now ?: time(); $s = 0; $why = [];
    if (in_array($l['stage'], ['won', 'lost'], true)) return [0, []];
    if (!empty($l['phone'])) { $s += 15; $why[] = t('عنده رقم'); }
    if (!empty($l['email'])) { $s += in_array((string)($l['email_status'] ?? ''), ['verified', 'likely to engage'], true) ? 14 : 9; $why[] = t('عنده إيميل'); }
    $ti = mb_strtolower((string)$l['title']);
    if (preg_match('/owner|founder|ceo|chief|president|partner|مالك|مؤسس|صاحب|رئيس تنفيذي|المدير العام|شريك/u', $ti)) { $s += 15; $why[] = t('صاحب قرار'); }
    elseif (preg_match('/director|head|vp|manager|gm|مدير|رئيس/u', $ti)) { $s += 9; $why[] = t('مدير'); }
    $src = ['form' => [16, t('طلب بنفسه من الموقع')], 'inbox' => [12, t('كلّمك على السوشيال')], 'comments' => [10, t('علّق على منشورك')], 'ads' => [12, t('سجّل في إعلان')], 'whatsapp' => [12, t('كلّمك واتساب')], 'reveal' => [4, ''], 'manual' => [6, ''], 'import' => [2, ''], 'sheet' => [2, ''], 'tender' => [8, t('من منافسة حكومية')]][$l['source']] ?? [0, ''];
    $s += $src[0]; if ($src[1] !== '') $why[] = $src[1];
    $sp = ['new' => 0, 'contacted' => 6, 'qualified' => 14, 'proposal' => 22]; static $fun = []; $pk = (string)($l['pipeline'] ?? 'sales') ?: 'sales';
    if (!isset($sp[$l['stage']])) { if (!isset($fun[$pk])) $fun[$pk] = array_values(array_diff(array_map('strval', array_keys(crm_stages_in($pk))), ['won', 'lost'])); $i = array_search((string)$l['stage'], $fun[$pk], true); $s += $i === false ? 0 : (int)round(22 * $i / max(1, count($fun[$pk]) - 1)); } // مرحلة أضافتها الشركة: حسب ترتيبها في المسار
    else $s += $sp[$l['stage']];
    // #51 أسئلة التأهيل في الفورم
    $qw = (string)($l['q_when'] ?? ''); if ($qw === 'now') { $s += 14; $why[] = t('عاوز يبدأ دلوقتي'); } elseif ($qw === 'month') { $s += 7; $why[] = t('هيبدأ خلال شهر'); }
    if (($l['q_budget'] ?? '') !== '' && $l['q_budget'] !== null) { $s += 4; $why[] = t('حدد ميزانية: %s', (string)$l['q_budget']); }
    if (!empty($l['referred_by'])) { $s += 10; $why[] = t('جاي بإحالة من عميل'); }
    if ((float)($l['deal_value'] ?? 0) > 0) { $s += 5; $why[] = t('ليه قيمة صفقة'); }
    if ($acts >= 3) { $s += 6; $why[] = t('تواصل كتير'); }
    $last = strtotime((string)($l['last_contact_at'] ?: $l['created_at']));
    $age = ($now - $last) / 86400;
    if ($age <= 3) $s += 8; elseif ($age > 14) { $s -= 12; $why[] = t('بارد من أكتر من أسبوعين'); }
    return [max(0, min(100, $s)), $why];
}
/** ملخص سطر واحد + أحسن وقت + أول رسالة مقترحة (قوالب حسب المصدر والحالة) */
function crm_intel(array $l, array $acts): array
{
    $srcs = crm_sources(); $now = time();
    $days = max(0, (int)floor(($now - strtotime((string)$l['created_at'])) / 86400));
    $contacts = array_filter($acts, function ($a) { return in_array($a['kind'], ['call', 'wa', 'email', 'meet'], true); });
    $lastC = $contacts ? reset($contacts)['created_at'] : null;
    $parts = [t('جه من %s', $srcs[$l['source']] ?? $l['source']) . ' ' . ($days ? t('من %s يوم', $days) : t('النهارده'))];
    $parts[] = $contacts ? t('%s تواصل، آخرهم %s', count($contacts), fmt_date($lastC, 'd/m')) : t('محدش كلّمه لسه');
    // الإنسان بيكتب إمتى؟ ساعات الرسايل اللي جاية منه (الفورم/السوشيال/وقت ما اتضاف)
    $hours = [];
    foreach ($acts as $a) if ($a['kind'] === 'note' && preg_match('/^(“|🌐)/u', (string)$a['body'])) $hours[] = (int)fmt_date($a['created_at'], 'G');
    if (in_array($l['source'], ['form', 'inbox', 'comments', 'ads', 'whatsapp'], true)) $hours[] = (int)fmt_date($l['created_at'], 'G');
    $best = '';
    if ($hours) {
        $c = array_count_values($hours); arsort($c); $h = (int)array_key_first($c);
        $best = t('حوالي %s (الوقت اللي بيكتب فيه)', fmt_hour($h));
    } elseif (($g = crm_best_hour_global()) !== null) $best = t('حوالي %s (أغلب عملاءك بيتفاعلوا الساعة دي)', fmt_hour($g));
    // أول رسالة: بتتبني من آخر حاجة كتبها + المصدر + الوظيفة
    $first = preg_split('/\s+/u', trim((string)$l['name']))[0] ?? '';
    $said = '';
    foreach (array_reverse($acts) as $a) if ($a['kind'] === 'note' && preg_match('/“(.+?)”/us', (string)$a['body'], $mm)) { $said = mb_substr(trim(preg_replace(['/\+?\d[\d\s\-]{6,}\d/u', '/[A-Z0-9._%+\-]+@\S+/iu', '/\s{2,}/u'], ['', '', ' '], $mm[1]), " \t\n.,:"), 0, 80); if (mb_strlen($said) < 3) $said = ''; break; }
    $co = trim((string)$l['company']);
    switch ($l['source']) {
        case 'form': $msg = $said !== '' ? t('أهلاً %s، وصلنا طلبك على الموقع بخصوص "%s". إمتى يناسبك نتكلم 5 دقايق؟', $first, $said) : t('أهلاً %s، شكرًا إنك تواصلت معانا من الموقع. محتاج تفاصيل عن إيه بالظبط؟', $first); break;
        case 'comments': $msg = t('أهلاً %s، شفت تعليقك على منشورنا%s. حابب أبعتلك التفاصيل والأسعار هنا؟', $first, $said !== '' ? ' ("' . $said . '")' : ''); break;
        case 'inbox': case 'whatsapp': $msg = $said !== '' ? t('أهلاً %s، بخصوص رسالتك "%s"، عندي التفاصيل كلها. ينفع أكلمك دقيقتين؟', $first, $said) : t('أهلاً %s، شكرًا لرسالتك! ينفع أكلمك دقيقتين أشرحلك؟', $first); break;
        case 'ads': $msg = t('أهلاً %s، شكرًا إنك سجلت معانا في الإعلان. إمتى يناسبك أكلمك أشرحلك العرض؟', $first); break;
        case 'import': $msg = t('أهلاً %s، بقالنا فترة ماتكلمناش. عندنا جديد ممكن يفيدك%s. ينفع أبعتلك التفاصيل؟', $first, $co !== '' ? ' في ' . $co : ''); break;
        default:
            $msg = preg_match('/owner|founder|ceo|مالك|مؤسس|صاحب/iu', (string)$l['title'])
                ? t('أهلاً %s، أنا متابع شغل %s وعندي فكرة ممكن توفر عليكم وقت وفلوس. يناسبك مكالمة 10 دقايق الأسبوع ده؟', $first, $co ?: t('شركتكم'))
                : t('أهلاً %s، بشتغل مع شركات زي %s ونقدر نساعدكم في %s. ينفع أبعتلك تفاصيل؟', $first, $co ?: t('شركتكم'), (string)$l['title'] !== '' ? t('شغل %s', $l['title']) : t('الشغل اليومي'));
    }
    return ['summary' => implode(' · ', $parts), 'best' => $best, 'first' => $msg];
}
function fmt_hour(int $h): string { $ap = $h < 12 ? t('ص') : t('م'); $x = $h % 12 ?: 12; return $x . ' ' . $ap; }
/** أكتر ساعة بيكتب فيها عملاء الشركة كلهم (متخزنة يوم) */
function crm_best_hour_global(): ?int
{
    $k = 'crm_best_hour_' . (int)ws('id'); $c = explode('|', (string)setting($k, ''));
    if (count($c) === 2 && (int)$c[0] > time() - 86400) return $c[1] === '' ? null : (int)$c[1];
    $st = db()->prepare("SELECT created_at FROM crm_leads WHERE workspace_id = ? AND source IN ('form','inbox','comments','ads','whatsapp') ORDER BY id DESC LIMIT 500");
    $st->execute([(int)ws('id')]);
    $h = []; foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $d) $h[] = (int)fmt_date($d, 'G');
    $best = null; if (count($h) >= 5) { $cnt = array_count_values($h); arsort($cnt); $best = (int)array_key_first($cnt); }
    save_setting($k, time() . '|' . ($best === null ? '' : $best));
    return $best;
}

/**
 * #14 تقويم المواسم: مناسبات ثابتة + الإسلامية (2026-2027 تقريبي ±يوم حسب رؤية الهلال) + حسب دولة الشركة.
 * كل مناسبة ليها فكرة منشور تبدأ منها.
 */
function ps_seasons(string $from, string $to): array
{
    $c = strtoupper(ws_country() ?: 'EG');
    $L = function ($ar, $en) { return is_rtl() ? $ar : $en; };
    $fixed = [
        ['01-01', $L('رأس السنة الميلادية', 'New Year'), $L('🎉 سنة جديدة سعيدة! ما أول هدف لك هذا العام؟', '🎉 Happy New Year! What is your first goal this year?'), ''],
        ['02-14', $L('عيد الحب', "Valentine's Day"), $L('💝 عرض خاص بمناسبة عيد الحب: [العرض]', "💝 Valentine's special: [Offer]"), ''],
        ['02-22', $L('يوم التأسيس', 'Founding Day'), $L('🇸🇦 يوم التأسيس.. نفتخر بتاريخنا. [رسالة الشركة]', '🇸🇦 Founding Day. Proud of our history. [Message]'), 'SA'],
        ['03-21', $L('عيد الأم', "Mother's Day"), $L('🌷 كل عام وكل أم بخير. هدية لأغلى الناس: [العرض]', "🌷 Happy Mother's Day! A gift for her: [Offer]"), 'EG'],
        ['05-01', $L('عيد العمال', 'Labour Day'), $L('👷 تحية لكل من يعمل بيده وقلبه. شكرًا لفريقنا!', '👷 Thank you to everyone who builds with their hands. Thanks, team!'), ''],
        ['09-23', $L('اليوم الوطني السعودي', 'Saudi National Day'), $L('🇸🇦 اليوم الوطني.. همة حتى القمة. عرض خاص: [العرض]', '🇸🇦 National Day. Special offer: [Offer]'), 'SA'],
        ['10-06', $L('ذكرى 6 أكتوبر', 'October 6'), $L('🇪🇬 كل عام ومصر بخير. [رسالة الشركة]', '🇪🇬 Happy October 6. [Message]'), 'EG'],
        ['11-11', $L('11.11', 'Singles Day 11.11'), $L('🛍 عروض 11.11: خصم [النسبة]% ليوم واحد فقط!', '🛍 11.11 deals: [Percent]% off, one day only!'), ''],
        ['12-25', $L('الكريسماس', 'Christmas'), $L('🎄 عيد ميلاد مجيد لكل من يحتفل به', '🎄 Merry Christmas to all who celebrate'), ''],
    ];
    $islamic = [ // تقريبي
        '2026-02-18' => [$L('بداية رمضان', 'Ramadan begins'), $L('🌙 رمضان كريم! [عرض رمضان أو مواعيد العمل في رمضان]', '🌙 Ramadan Kareem! [Ramadan offer or hours]')],
        '2026-03-20' => [$L('عيد الفطر', 'Eid al-Fitr'), $L('🎉 عيد فطر سعيد! [عرض العيد]', '🎉 Eid Mubarak! [Eid offer]')],
        '2026-05-27' => [$L('عيد الأضحى', 'Eid al-Adha'), $L('🐑 عيد أضحى مبارك! [عرض أو إجازة العيد]', '🐑 Eid al-Adha Mubarak! [Offer or holiday hours]')],
        '2026-06-16' => [$L('رأس السنة الهجرية', 'Islamic New Year'), $L('🌙 كل عام وأنتم بخير بمناسبة العام الهجري الجديد', '🌙 Happy Islamic New Year')],
        '2026-08-25' => [$L('المولد النبوي', 'Mawlid'), $L('🌙 كل عام وأنتم بخير بمناسبة المولد النبوي الشريف', '🌙 Blessed Mawlid')],
        '2027-02-08' => [$L('بداية رمضان', 'Ramadan begins'), $L('🌙 رمضان كريم! [عرض رمضان أو مواعيد العمل في رمضان]', '🌙 Ramadan Kareem! [Ramadan offer or hours]')],
        '2027-03-10' => [$L('عيد الفطر', 'Eid al-Fitr'), $L('🎉 عيد فطر سعيد! [عرض العيد]', '🎉 Eid Mubarak! [Eid offer]')],
        '2027-05-16' => [$L('عيد الأضحى', 'Eid al-Adha'), $L('🐑 عيد أضحى مبارك! [عرض أو إجازة العيد]', '🐑 Eid al-Adha Mubarak! [Offer or holiday hours]')],
        '2027-06-06' => [$L('رأس السنة الهجرية', 'Islamic New Year'), $L('🌙 كل عام وأنتم بخير بمناسبة العام الهجري الجديد', '🌙 Happy Islamic New Year')],
        '2027-08-15' => [$L('المولد النبوي', 'Mawlid'), $L('🌙 كل عام وأنتم بخير بمناسبة المولد النبوي الشريف', '🌙 Blessed Mawlid')],
    ];
    $out = [];
    $y0 = (int)substr($from, 0, 4); $y1 = (int)substr($to, 0, 4);
    for ($y = $y0; $y <= $y1; $y++) {
        foreach ($fixed as $f) { if ($f[3] !== '' && $f[3] !== $c) continue; $d = $y . '-' . $f[0]; $out[] = ['d' => $d, 'n' => $f[1], 'idea' => $f[2]]; }
        $bf = new DateTime("last friday of november $y"); $out[] = ['d' => $bf->format('Y-m-d'), 'n' => $c === 'SA' || $c === 'AE' ? $L('الجمعة البيضاء', 'White Friday') : $L('بلاك فرايداي', 'Black Friday'), 'idea' => $L('🖤 أكبر خصومات السنة: [النسبة]% على [المنتجات] لحد [التاريخ]', '🖤 Biggest sale of the year: [Percent]% off [Products]')];
    }
    foreach ($islamic as $d => $v) $out[] = ['d' => $d, 'n' => $v[0], 'idea' => $v[1], 'approx' => true];
    $out = array_values(array_filter($out, function ($s) use ($from, $to) { return $s['d'] >= $from && $s['d'] <= $to; }));
    usort($out, function ($a, $b) { return strcmp($a['d'], $b['d']); });
    return $out;
}
/** #13 اللي يقدروا يوافقوا على المنشورات (عندهم posts.manage) */
function ws_approvers(): array { return ws_can_users('posts.manage'); }
/** الأعضاء النشطون الذين يملكون صلاحية بعينها، والمالك دائمًا */
function ws_can_users(string $perm): array
{
    $out = [];
    // من أعضاء الشركة كلهم: مدير النشر قد لا يملك قسم العملاء
    $st = db()->prepare("SELECT user_id, role FROM workspace_users WHERE workspace_id = ? AND status = 'active' ORDER BY user_id"); $st->execute([(int)ws('id')]);
    foreach ($st->fetchAll() as $m) if ($m['role'] === 'owner' || in_array($perm, role_permissions((string)$m['role']), true)) $out[] = (int)$m['user_id'];
    return $out;
}
/** #1 قوالب منشورات جاهزة حسب المجال؛ [ ] = خانة تتملي */
function cpt_templates(): array
{
    require_once __DIR__ . '/post_templates.php';
    return is_rtl() ? post_templates_ar() : post_templates_en();
}

/* ---------- #67 #95 أسباب الخسارة ---------- */
/** أسباب الخسارة بعد تعديلات الشركة. $all يعيد المخفية أيضًا، لتبقى أسماؤها في التقارير القديمة */
function crm_lost_reasons(bool $all = false): array
{
    $c = json_decode((string)setting('crm_lost_' . (int)ws('id'), ''), true) ?: []; $en = function_exists('lang') && lang() === 'en'; $o = [];
    foreach (crm_lost_defaults() as $k => $v) { $x = (array)($c['labels'][$k] ?? []); $o[$k] = trim((string)($en ? ($x['en'] ?? '') : ($x['ar'] ?? ''))) ?: $v; }
    $oth = $o['other']; unset($o['other']);
    foreach ((array)($c['custom'] ?? []) as $x) if (!empty($x['key'])) $o[(string)$x['key']] = $en && trim((string)($x['en'] ?? '')) !== '' ? (string)$x['en'] : (string)$x['ar'];
    $s = []; foreach ((array)($c['order'] ?? []) as $k) if (is_string($k) && isset($o[$k])) $s[$k] = $o[$k]; $o = $s + $o;
    if (!$all) foreach ((array)($c['off'] ?? []) as $k) unset($o[$k]);
    return $o + ['other' => $oth];
}
function crm_lost_defaults(): array
{
    return ['price' => t('السعر غالي عليه'), 'not_interested' => t('مش مهتم'), 'competitor' => t('اختار منافس'), 'budget' => t('مالوش ميزانية دلوقتي'),
        'no_reply' => t('مش بيرد'), 'timing' => t('مش الوقت المناسب'), 'wrong' => t('مش العميل المناسب'), 'other' => t('سبب تاني')];
}
function crm_set_lost_reason(int $leadId, string $r): void
{
    if (!isset(crm_lost_reasons()[$r])) return;
    db()->prepare('UPDATE crm_leads SET lost_reason = ? WHERE id = ? AND workspace_id = ?')->execute([$r, $leadId, (int)ws('id')]);
    crm_act_add($leadId, 'note', note_list(['✕ ', note('سبب الخسارة: %s', note_by(function () use ($r) { return crm_lost_reasons(true)[$r] ?? $r; }))], ''));
}

/* ---------- #91 توقع الإيراد: قيمة كل عميل مفتوح × احتمال مرحلته ---------- */
function crm_stage_probs(): array
{
    $c = json_decode((string)setting('crm_probs_' . (int)ws('id'), ''), true) ?: [];
    $c += ['new' => 5, 'contacted' => 15, 'qualified' => 35, 'proposal' => 60, 'won' => 100, 'lost' => 0];
    foreach (crm_stages() as $k => $_) if (!isset($c[$k])) $c[$k] = max(60, (int)$c['proposal']); // مرحلة مضافة تأتي بعد عرض السعر: كانت تُحسب بصفر
    return $c;
}
/** الصفقات المفتوحة موزعة على شهر إغلاقها المتوقع: القيمة، والقيمة × احتمال مرحلة العميل */
function crm_forecast_months(?int $uid = null, int $n = 4): array
{
    $p = crm_stage_probs(); $p['won'] = $p['proposal']; $own = $uid === null ? '' : ' AND (l.owner_id = ' . $uid . crm_free_sql('l.owner_id') . ')';
    $now = new DateTime('first day of this month', new DateTimeZone(site_timezone())); $today = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d');
    $o = ['late' => ['n' => 0, 'v' => 0.0, 'w' => 0.0]]; for ($i = 0; $i < $n; $i++) $o[(clone $now)->modify("+$i month")->format('Y-m')] = $o['late'];
    $o['later'] = $o['none'] = $o['lostlead'] = $o['late']; // lostlead: صفقة ما زالت مفتوحة لعميل خسرناه، خارج الجدول
    $st = db()->prepare("SELECT d.value, d.close_at, l.stage FROM crm_deals d JOIN crm_leads l ON l.id = d.lead_id AND l.workspace_id = d.workspace_id WHERE d.workspace_id = ? AND d.status = 'open'$own"); $st->execute([(int)ws('id')]);
    while ($r = $st->fetch()) { if ($r['stage'] === 'lost') { $o['lostlead']['n']++; continue; } $c = (string)$r['close_at']; $m = substr($c, 0, 7); $k = $c === '' ? 'none' : ($c < $today ? 'late' : (isset($o[$m]) ? $m : 'later')); $v = (float)$r['value'];
        $o[$k]['n']++; $o[$k]['v'] += $v; $o[$k]['w'] += $v * ($p[(string)$r['stage']] ?? 0) / 100; }
    return $o;
}

/** متوسط بقاء العميل في كل مرحلة قبل أن يغادرها، من سجل تغيير المراحل. الانتقال غير المفهوم أو المنقطع يُتجاوز ولا يُخمَّن */
function crm_stage_days(string $from, string $to, ?int $uid = null): array
{
    $map = []; foreach (['ar', 'en'] as $lg) foreach (crm_stage_defaults($lg) + crm_stages($lg) as $k => $v) $map[$v] = $k; foreach (['ar', 'en'] as $lg) foreach (crm_stages($lg) as $k => $v) $map[$v] = $k;
    $own = $uid === null ? '' : ' AND l.owner_id = ' . $uid;
    $st = db()->prepare("SELECT a.*, l.created_at born FROM crm_acts a JOIN crm_leads l ON l.id = a.lead_id AND l.workspace_id = a.workspace_id WHERE a.workspace_id = ? AND a.kind = 'stage' AND a.created_at < ?$own ORDER BY a.lead_id, a.id"); $st->execute([(int)ws('id'), $to]);
    $o = []; $lid = 0; $cur = null; $at = 0; $ord = array_flip(array_keys(crm_stages())); // إلى أين ذهبوا: مرحلة لاحقة أو خسارة أو رجوع
    while ($r = $st->fetch()) {
        if ($lid !== (int)$r['lead_id']) { $lid = (int)$r['lead_id']; $cur = 'new'; $at = strtotime((string)$r['born']); }
        if (strpos((string)($r['st'] ?? ''), '>')) [$a, $b] = explode('>', (string)$r['st'], 2); else { $x = preg_split('/\s*[←→]\s*/u', (string)$r['body']); $a = $map[trim((string)($x[0] ?? ''))] ?? null; $b = count($x) === 2 ? ($map[trim((string)$x[1])] ?? null) : null; } $t = strtotime((string)$r['created_at']);
        if ($a !== null && $a === $cur && (string)$r['created_at'] >= $from) { $o[$a]['n'] = ($o[$a]['n'] ?? 0) + 1; $o[$a]['s'] = ($o[$a]['s'] ?? 0) + max(0, $t - $at); $w = $b === 'lost' ? 'lost' : ($b !== null && isset($ord[$b], $ord[$a]) && $ord[$b] > $ord[$a] ? 'fw' : 'back'); $o[$a][$w] = ($o[$a][$w] ?? 0) + 1; }
        $cur = $b; $at = $t;
    }
    $out = []; foreach ($o as $k => $x) $out[$k] = ['n' => $x['n'], 'days' => $x['s'] / $x['n'] / 86400, 'fw' => $x['fw'] ?? 0, 'lost' => $x['lost'] ?? 0];
    return $out;
}

/** $uid: عملاء هذا العضو وغير المسندين فقط (null = الكل) */
function crm_forecast(?int $uid = null): array
{
    $p = crm_stage_probs(); $own = $uid === null ? '' : ' AND (owner_id = ' . $uid . crm_free_sql('owner_id') . ')';
    $st = db()->prepare("SELECT stage, COUNT(*) n, COALESCE(SUM(deal_value), 0) v FROM crm_leads WHERE workspace_id = ? AND stage NOT IN ('won','lost')$own GROUP BY stage");
    $st->execute([(int)ws('id')]); $by = []; foreach ($st->fetchAll() as $r) $by[(string)$r['stage']] = $r;
    $tot = 0; $rows = [];
    foreach (array_keys(crm_stages()) as $k) { if ($k === 'won' || $k === 'lost') continue; $r = $by[$k] ?? ['n' => 0, 'v' => 0]; $w = (float)$r['v'] * ($p[$k] ?? 0) / 100; $tot += $w; $rows[$k] = ['n' => (int)$r['n'], 'v' => (float)$r['v'], 'w' => $w, 'p' => (int)($p[$k] ?? 0)]; }
    $st = db()->prepare("SELECT COUNT(*), COALESCE(SUM(l.deal_value), 0) FROM crm_leads l WHERE l.workspace_id = ? AND l.stage NOT IN ('won','lost') AND l.deal_value > 0 AND NOT EXISTS (SELECT 1 FROM crm_deals d WHERE d.workspace_id = l.workspace_id AND d.lead_id = l.id AND d.status = 'open')" . str_replace('owner_id', 'l.owner_id', $own)); $st->execute([(int)ws('id')]); $nd = $st->fetch(PDO::FETCH_NUM);
    return ['total' => $tot, 'rows' => $rows, 'nodeal' => ['n' => (int)$nd[0], 'v' => (float)$nd[1]]];
}

/* ---------- #61 قواعد التوزيع: لو المصدر/الدولة/القيمة كذا → الموظف ده (قبل التوزيع بالتناوب) ---------- */
function crm_route_rules(): array { $r = json_decode((string)setting('crm_routes_' . (int)ws('id'), ''), true); return is_array($r) ? $r : []; }
function crm_route_owner(array $d): ?int
{
    $members = array_map('intval', array_column(crm_members(), 'id'));
    foreach (crm_route_rules() as $r) {
        $u = (int)($r['owner'] ?? 0); if (!in_array($u, $members, true)) continue;
        $f = (string)($r['field'] ?? ''); $v = mb_strtolower(trim((string)($r['value'] ?? '')));
        if ($v === '') continue;
        if ($f === 'source' && ($d['source'] ?? '') === $v) return $u;
        if ($f === 'country') { $want = crm_country_iso($v); $have = crm_country_iso((string)($d['country'] ?? ''), (string)($d['phone'] ?? ''));
            if ($have === '' && $want === strtoupper(ws_country()) && trim((string)($d['phone'] ?? '')) !== '' && strpos(trim((string)$d['phone']), '+') !== 0) $have = $want; // رقم محلي = دولة الشركة
            if ($want !== '' && $want === $have) return $u; }
        if ($f === 'phone' && strpos(preg_replace('/\D/', '', (string)($d['phone'] ?? '')), preg_replace('/\D/', '', $v)) === 0) return $u;
        if ($f === 'keyword' && mb_stripos(($d['company'] ?? '') . ' ' . ($d['title'] ?? '') . ' ' . ($d['name'] ?? ''), $v) !== false) return $u;
    }
    return null;
}

/* ---------- #74 تذكير بالاجتماع قبلها بيوم وبساعة (إيميل للعميل لو فيه SMTP + تنبيه للمسؤول) ---------- */
function crm_meeting_reminders(): int
{
    $wid = (int)ws('id'); $n = 0;
    foreach ([['reminded_24', 24 * 3600, 23 * 3600], ['reminded_1', 3600, 0]] as [$col, $ahead, $min]) {
        $st = db()->prepare("SELECT b.id, b.start_at, l.id lid, l.name, l.email, l.owner_id, l.unsub FROM crm_bookings b JOIN crm_leads l ON l.id = b.lead_id WHERE b.workspace_id = ? AND b.$col = 0 AND b.start_at > ? AND b.start_at <= ? LIMIT 50");
        $st->execute([$wid, date('Y-m-d H:i:s', time() + $min), date('Y-m-d H:i:s', time() + $ahead)]);
        foreach ($st->fetchAll() as $b) {
            $cl = db()->prepare("UPDATE crm_bookings SET $col = 1 WHERE id = ? AND $col = 0"); $cl->execute([(int)$b['id']]); if ($cl->rowCount() !== 1) continue; // طلب تاني سبقنا
            $when = fmt_date($b['start_at'], 'd/m h:i A');
            crm_notify($b['owner_id'] ? (int)$b['owner_id'] : null, (int)$b['lid'], 'meet', ['📅 اجتماع مع %s %s', $b['name'], $when]);
            if (!empty($b['email']) && empty($b['unsub']) && function_exists('smtp_config') && smtp_config($wid)) {
                try { send_mail((string)$b['email'], t('تذكير بميعادك: %s', $when), nl2br(e(t('أهلاً %s، بنفكّرك بميعادنا %s. لو محتاج تغيّره ردّ على الإيميل ده.', preg_split('/\s+/u', trim((string)$b['name']))[0] ?? '', $when))), null, $wid); } catch (Throwable $e) {}
            }
            db()->prepare("UPDATE crm_bookings SET $col = 1 WHERE id = ?")->execute([(int)$b['id']]); $n++;
        }
    }
    return $n;
}

/* ---------- #81 شغلك النهارده (للصفحة الرئيسية) ---------- */
function crm_my_day(int $uid, bool $manager): array
{
    $wid = (int)ws('id'); $tz = new DateTimeZone(site_timezone());
    $end = (new DateTime('tomorrow', $tz))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    $start = (new DateTime('today', $tz))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
    $own = $manager ? '' : ' AND (owner_id = ' . $uid . crm_free_sql('owner_id') . ')';
    $q = function ($sql, $a) { $s = db()->prepare($sql); $s->execute($a); return $s; };
    $due = $q("SELECT * FROM crm_leads WHERE workspace_id = ? AND stage NOT IN ('won','lost') AND next_at IS NOT NULL AND next_at < ?$own ORDER BY next_at LIMIT 200", [$wid, $end])->fetchAll();
    $over = count(array_filter($due, function ($l) { return strtotime($l['next_at']) < time(); }));
    $new = (int)$q("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND created_at >= ?$own", [$wid, $start])->fetchColumn();
    $meet = $q("SELECT b.start_at, l.name, l.id FROM crm_bookings b JOIN crm_leads l ON l.id = b.lead_id WHERE b.workspace_id = ? AND b.start_at >= ? AND b.start_at < ?" . ($manager ? '' : ' AND (l.owner_id = ' . $uid . crm_free_sql('l.owner_id') . ')') . " ORDER BY b.start_at", [$wid, $start, $end])->fetchAll();
    $top = array_map(function ($l) { return ['id' => (int)$l['id'], 'name' => $l['name'], 'note' => crm_note_tr((string)$l['next_note']), 'score' => crm_score($l)[0], 'over' => strtotime($l['next_at']) < time(), 'at' => $l['next_at']]; }, $due);
    usort($top, function ($a, $b) { return ($b['over'] <=> $a['over']) ?: ($b['score'] <=> $a['score']); });
    $later = $q("SELECT id, name, next_at, next_note FROM crm_leads WHERE workspace_id = ? AND stage NOT IN ('won','lost') AND next_at >= ? AND next_at < ?$own ORDER BY next_at LIMIT 6", [$wid, date('Y-m-d H:i:s'), $end])->fetchAll(); // ما بقي من متابعات اليوم. المتأخر في «ما يحتاجك الآن»
    return ['due' => count($due), 'over' => $over, 'new' => $new, 'later' => $later, 'meet' => $meet, 'top' => array_slice($top, 0, 5)];
}

/* ---------- تنبيهات العملاء (الجرس) + #69 سرعة الرد + #70 إعادة التوزيع ---------- */
/** أنواع إشعارات النظام: تظهر لكل عضو ولو كان قسم العملاء متوقفًا */
function sys_notif_kinds(): string { return "'team','settings','approval','handoff','ads','adapp','ai','review','bc','kb','tender','post','mail','vendor'"; }
/** رابط إشعار المنافسة: نافذة المنافسة نفسها إن حُفظ رقمها، وإلا القائمة */
/** إشعار اعتماد عرض السعر يفتح العرض نفسه. آخر قيمة رقم الصفقة ولا تظهر في النص */
function notif_quote_url(array $n): string { $a = (array)json_decode((string)($n['args'] ?? ''), true); return $n['kind'] === 'quote' && preg_match('/^#(\d+)$/', (string)end($a), $m) && can('crm.view') ? url('quote', ['deal' => (int)$m[1]]) : ''; }
function notif_vendor_url(array $n): string { $a = (array)json_decode((string)($n['args'] ?? ''), true); if ($n['kind'] === 'vendor' && preg_match('/^~(\d+)$/', (string)end($a), $m)) return can('vendors.rfq') ? url('vendors') . '#r=' . (int)$m[1] : url('alerts'); return $n['kind'] === 'vendor' ? (preg_match('/^#(\d+)$/', (string)end($a), $m) && can('vendors.view') ? url('vendors') . '#v=' . (int)$m[1] : url('alerts')) : ''; }
function notif_tender_url(array $n): string { if (!can('tenders.view') || !module_enabled('tenders')) return url('alerts'); $a = (array)json_decode((string)($n['args'] ?? ''), true); $x = (string)end($a); if (preg_match('/^~(\d+)-(\d+)$/', $x, $m)) return url('tenders', ['since' => $m[1], 'to' => $m[2]]); return url('tenders', preg_match('/^#(\d+)$/', $x, $m) ? ['all' => 1, 'open' => (int)$m[1]] : []); }
/** يحفظ إشعارًا واحدًا. $body نص جاهز، أو [النص الأصلي، القيم...] فيُترجم عند العرض بلغة من يقرأ */
function notif_add(int $wid, ?int $uid, ?int $leadId, string $kind, $body): void
{
    if (is_array($body)) {
        $key = (string)array_shift($body); $args = array_map(function ($v) { return note_fit(is_array($v) ? $v : (string)$v, 300); }, array_values($body));
        if (mb_strlen($key) <= 300) { try { db()->prepare('INSERT INTO crm_notifs (workspace_id, user_id, lead_id, kind, body, args) VALUES (?, ?, ?, ?, ?, ?)')->execute([$wid, $uid ?: null, $leadId, $kind, $key, json_encode($args, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]); return; } catch (PDOException $e) { if ((int)($e->errorInfo[1] ?? 0) !== 1054) throw $e; } }
        $body = t($key, ...array_map('note_text', $args)); // العمود لم يُضف بعد (بين النشر وأول طلب)
    }
    db()->prepare('INSERT INTO crm_notifs (workspace_id, user_id, lead_id, kind, body) VALUES (?, ?, ?, ?, ?)')->execute([$wid, $uid ?: null, $leadId, $kind, mb_substr((string)$body, 0, 300)]);
}
/** نص كل إشعار بلغة القارئ، والمتطابق غير المقروء في سطر واحد مع عدده */
function notif_text(array $r): string { return (string)preg_replace('/^(?:[\x{2190}-\x{2BFF}\x{1F000}-\x{1FAFF}]\x{FE0F}?\s*)+/u', '', notif_text_raw($r)); } // الرموز في أول النص تُحذف عند العرض، فيشمل القديم
function notif_text_raw(array $r): string { $a = isset($r['args']) ? json_decode((string)$r['args'], true) : null; return is_array($a) ? t((string)$r['body'], ...array_map(function ($v) { return crm_note_tr((string)$v); }, $a)) : (string)$r['body']; }
function notif_rows(array $rows, int $limit): array
{
    $o = []; $at = [];
    foreach ($rows as $r) {
        $k = $r['kind'] . '|' . ($r['lead_id'] ?? '') . '|' . $r['body'] . '|' . ($r['args'] ?? '');
        if (!(int)$r['seen'] && isset($at[$k])) { $o[$at[$k]]['n']++; continue; }
        if (!(int)$r['seen']) $at[$k] = count($o);
        $r['body'] = notif_text($r);
        $r['n'] = 1; $o[] = $r;
    }
    return array_slice($o, 0, $limit);
}
/** عدد الأسطر غير المقروءة، بالتجميع نفسه الذي تُعرض به */
function notif_unseen(int $wid, int $uid, bool $sys): int
{
    foreach ([", COALESCE(args, '')", ''] as $x) { try { $st = db()->prepare("SELECT COUNT(DISTINCT kind, COALESCE(lead_id, 0), body$x) FROM crm_notifs WHERE workspace_id = ? AND user_id = ? AND seen = 0" . ($sys ? ' AND kind IN (' . sys_notif_kinds() . ')' : '')); $st->execute([$wid, $uid]); return (int)$st->fetchColumn(); } catch (Throwable $e) {} }
    return 0;
}
/** @param string|array $body نص جاهز، أو [النص الأصلي، القيم...] */
function crm_notify(?int $userId, ?int $leadId, string $kind, $body): void
{
    // من غير مسؤول → كل المديرين
    $users = $userId ? [$userId] : ws_can_users('crm.manage');
    foreach (array_unique($users) as $u) notif_add((int)ws('id'), $u, $leadId, $kind, $body);
}
function crm_notifs_unseen(int $wid, int $uid): int
{
    return notif_unseen($wid, $uid, false);
}
/** إشعارات النظام (الفريق والإعدادات): تظهر في الجرس لكل عضو ولو كان قسم العملاء متوقفًا أو بلا صلاحية */
function sys_notifs_unseen(int $wid, int $uid): int
{
    return notif_unseen($wid, $uid, true);
}
function sys_notifs(int $uid, int $limit = 15): array
{
    try { $st = db()->prepare('SELECT * FROM crm_notifs WHERE workspace_id = ? AND user_id = ? AND kind IN (' . sys_notif_kinds() . ') ORDER BY id DESC LIMIT ' . ($limit * 5)); $st->execute([(int)ws('id'), $uid]); return notif_rows($st->fetchAll(), $limit); } catch (Throwable $e) { return []; }
}
function crm_notifs(int $uid, int $limit = 30): array
{
    $st = db()->prepare('SELECT n.*, l.name FROM crm_notifs n LEFT JOIN crm_leads l ON l.id = n.lead_id WHERE n.workspace_id = ? AND n.user_id = ? ORDER BY n.id DESC LIMIT ' . ($limit * 5));
    $st->execute([(int)ws('id'), $uid]);
    return notif_rows($st->fetchAll(), $limit);
}
/**
 * تنبيه بميعاد المتابعة: لما ميعاد متابعة عميل مفتوح ييجي، المسؤول عنه (أو المديرين لو مالهوش) بيوصله تنبيه في الجرس
 * ومرة واحدة بس لكل ميعاد. ومع الـ cron بيتبعتله إيميل فيه مواعيده اللي جت. المواعيد اللي عدّى عليها أكتر من يومين مابتنبهش.
 * بيرجع التنبيهات الجديدة [user_id => [[lead_id, name, note, at]...]]
 */
function crm_followup_tick(bool $mail = false): array
{
    $wid = (int)ws('id'); $out = [];
    $st = db()->prepare("SELECT id, name, company, owner_id, next_at, next_note FROM crm_leads WHERE workspace_id = ? AND stage NOT IN ('won','lost') AND next_at IS NOT NULL
        AND next_at <= NOW() AND next_at > NOW() - INTERVAL 2 DAY AND (next_notified IS NULL OR next_notified <> next_at) ORDER BY next_at LIMIT 200");
    $st->execute([$wid]);
    foreach ($st->fetchAll() as $l) {
        $who = trim($l['name'] . ($l['company'] ? ' (' . $l['company'] . ')' : ''));
        $body = $l['next_note'] ? ['ميعاد متابعة %s: %s', $who, $l['next_note']] : ['ميعاد متابعة %s جه', $who];
        crm_notify($l['owner_id'] ? (int)$l['owner_id'] : null, (int)$l['id'], 'followup', $body);
        db()->prepare('UPDATE crm_leads SET next_notified = next_at WHERE id = ?')->execute([(int)$l['id']]);
        $out[(int)$l['owner_id']][] = ['id' => (int)$l['id'], 'body' => t(...array_map(function ($x) { return crm_note_tr((string)$x); }, $body)), 'at' => $l['next_at']];
    }
    // البريد له علامته (mail_notified): زيارة الصفحة لا تلغيه، وتعطل الخادم يؤجله إلى التشغيل التالي
    $due = [];
    if ($mail) {
        $st->closeCursor(); $sm = db()->prepare("SELECT id, name, company, owner_id, next_at, next_note FROM crm_leads WHERE workspace_id = ? AND stage NOT IN ('won','lost') AND next_at IS NOT NULL
            AND next_at <= NOW() AND next_at > NOW() - INTERVAL 2 DAY AND (mail_notified IS NULL OR mail_notified <> next_at) ORDER BY next_at LIMIT 200"); $sm->execute([$wid]);
        foreach ($sm->fetchAll() as $l) { $who = trim($l['name'] . ($l['company'] ? ' (' . $l['company'] . ')' : '')); $due[(int)$l['owner_id']][] = ['id' => (int)$l['id'], 'body' => $l['next_note'] ? t('ميعاد متابعة %s: %s', $who, crm_note_tr((string)$l['next_note'])) : t('ميعاد متابعة %s جه', $who), 'at' => $l['next_at']]; }
    }
    if ($due) {
        $emails = []; foreach (crm_members() as $m) $emails[(int)$m['id']] = ['email' => (string)($m['email'] ?? ''), 'role' => $m['role'] ?? ''];
        foreach ($due as $u => $items) {
            $to = $u ? [$emails[$u]['email'] ?? ''] : array_column(array_filter($emails, function ($m) { return in_array($m['role'], ['owner', 'admin', 'manager'], true); }), 'email');
            $html = '<p>' . e(t('جه ميعاد المتابعة مع العملاء دول:')) . '</p><ul>' . implode('', array_map(function ($i) { return '<li>' . e($i['body']) . '</li>'; }, $items)) . '</ul><p><a href="' . e(base_url() . '/' . url('prospects')) . '">' . e(t('افتح العملاء المستهدفين')) . '</a></p>';
            $to = array_values(array_unique(array_filter($to))); $sent = !$to; $mk = db()->prepare('UPDATE crm_leads SET mail_notified = ?, updated_at = updated_at WHERE id = ?');
            foreach ($to as $em) {
                try { send_mail($em, t('عندك %s متابعة جه ميعادها', count($items)), $html, null, $wid); } catch (Throwable $e) { continue; }
                if (!$sent) { $sent = true; foreach ($items as $i) $mk->execute([$i['at'], $i['id']]); } // بعد أول نجاح مباشرة، فلا تتكرر لو توقفت العملية
            }
            if (!$to) foreach ($items as $i) $mk->execute([$i['at'], $i['id']]);
        }
    }
    return $out;
}
function crm_sla_cfg(): array
{
    $c = json_decode((string)setting('crm_sla_' . (int)ws('id'), ''), true) ?: [];
    return $c + ['mins' => 60, 'move_hours' => 0, 'idle' => 0];
}
/** عميل مفتوح مرّت عليه المدة المحددة بلا تواصل ولا موعد قادم: إشعار واحد في الجرس يوم يتجاوزها. مغلق افتراضيًا */
function crm_idle_tick(): int
{
    $wid = (int)ws('id'); $d = (int)crm_sla_cfg()['idle']; if ($d < 1) return 0; $now = time(); $at = (int)setting('crm_idle_at_' . $wid, '0');
    if (!$at) { save_setting('crm_idle_at_' . $wid, (string)$now); return 0; } if ($now - $at < 20 * 3600) return 0;
    save_setting('crm_idle_at_' . $wid, (string)$now); $L = 'COALESCE(last_contact_at, created_at)';
    $st = db()->prepare("SELECT id, name, owner_id FROM crm_leads WHERE workspace_id = ? AND stage NOT IN ('won','lost') AND $L > ? AND $L <= ? AND (next_at IS NULL OR next_at < NOW()) ORDER BY id LIMIT 2000");
    $st->execute([$wid, date('Y-m-d H:i:s', $at - $d * 86400), date('Y-m-d H:i:s', $now - $d * 86400)]); $by = [];
    $mem = array_map('intval', array_column(crm_members(), 'id')); foreach ($st->fetchAll() as $l) $by[in_array((int)$l['owner_id'], $mem, true) ? (int)$l['owner_id'] : 0][] = $l;
    foreach ($by as $o => $x) crm_notify($o ?: null, count($x) === 1 ? (int)$x[0]['id'] : null, 'idle', count($x) === 1 ? ['%s بلا تواصل. المدة بالأيام: %s', (string)$x[0]['name'], $d] : ['%s من العملاء بلا تواصل. المدة بالأيام: %s. أولهم: %s', count($x), $d, (string)$x[0]['name']]);
    return count($by);
}
/** بيشتغل مع الـ cron ومع فتح صفحة العملاء: عميل جديد عدّى الوقت ومحدش كلّمه → تنبيه، ولو عدّى وقت أطول → يتنقل لحد تاني */
function crm_sla_tick(): int
{
    try { crm_idle_tick(); } catch (Throwable $e) { error_log('crm idle: ' . $e->getMessage()); }
    $wid = (int)ws('id'); $c = crm_sla_cfg(); $n = 0;
    // بنبدأ من وقت تشغيل الميزة، عشان أول مرة ماتطلعش تنبيهات لكل العملاء القدام
    $since = (string)setting('crm_sla_since_' . $wid, '');
    if ($since === '') { $since = date('Y-m-d H:i:s'); save_setting('crm_sla_since_' . $wid, $since); }
    $noContact = "NOT EXISTS (SELECT 1 FROM crm_acts a WHERE a.workspace_id = l.workspace_id AND a.lead_id = l.id AND a.kind IN ('call','wa','email','meet'))";
    if ((int)$c['mins'] > 0) {
        $st = db()->prepare("SELECT l.id, l.name, l.owner_id, l.source FROM crm_leads l WHERE l.workspace_id = ? AND l.stage = 'new' AND l.sla_notified IS NULL AND l.created_at < ? AND l.created_at > ? AND $noContact LIMIT 50");
        $st->execute([$wid, date('Y-m-d H:i:s', time() - 60 * (int)$c['mins']), max($since, date('Y-m-d H:i:s', time() - 7 * 86400))]);
        foreach ($st->fetchAll() as $l) {
            crm_notify($l['owner_id'] ? (int)$l['owner_id'] : null, (int)$l['id'], 'sla', ['⏱ %s مستني رد من أكتر من %s دقيقة', $l['name'], (int)$c['mins']]);
            db()->prepare('UPDATE crm_leads SET sla_notified = NOW() WHERE id = ?')->execute([(int)$l['id']]); $n++;
        }
    }
    if ((int)$c['move_hours'] > 0) {
        $st = db()->prepare("SELECT l.id, l.name, l.owner_id FROM crm_leads l WHERE l.workspace_id = ? AND l.stage = 'new' AND l.owner_id IS NOT NULL AND l.sla_moved IS NULL AND l.created_at < ? AND l.created_at > ? AND $noContact LIMIT 30");
        $st->execute([$wid, date('Y-m-d H:i:s', time() - 3600 * (int)$c['move_hours']), max($since, date('Y-m-d H:i:s', time() - 7 * 86400))]);
        $ids = array_map('intval', array_column(crm_members(), 'id'));
        foreach ($st->fetchAll() as $l) {
            $old = (int)$l['owner_id']; $cands = array_values(array_diff($ids, [$old])); if (!$cands) continue;
            // اللي عنده أقل عملاء جداد مفتوحين ياخده
            $best = null; $bestN = PHP_INT_MAX;
            foreach ($cands as $u) { $q = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND owner_id = ? AND stage = 'new'"); $q->execute([$wid, $u]); $k = (int)$q->fetchColumn(); if ($k < $bestN) { $bestN = $k; $best = $u; } }
            if (!crm_move_apply([$l], $best, $old)['lead']) continue; // تغيّر مسؤوله الآن
            db()->prepare('UPDATE crm_leads SET sla_moved = NOW() WHERE id = ?')->execute([(int)$l['id']]);
            crm_act_add((int)$l['id'], 'note', note_list(['↪️ ', note('اتنقل لموظف تاني أوتوماتيك عشان محدش رد في %s ساعة', (int)$c['move_hours'])], ''));
            crm_notify($best, (int)$l['id'], 'moved', ['↪️ %s اتحوّلك (محدش رد عليه في %s ساعة). كلّمه دلوقتي', $l['name'], (int)$c['move_hours']]);
            crm_notify($old, (int)$l['id'], 'moved', ['↪️ %s اتنقل من عندك لموظف تاني لأنه ماتردش عليه', $l['name']]);
            $n++;
        }
    }
    return $n;
}

/* ---------- #11 #28: روابط متتبعة للمنشورات (كام ضغط، وكام بقى عميل) ---------- */
function crm_link_make(string $url, string $label = ''): array
{
    $wid = (int)ws('id');
    $st = db()->prepare('SELECT * FROM crm_links WHERE workspace_id = ? AND url = ? AND COALESCE(label, \'\') = ? LIMIT 1'); $st->execute([$wid, $url, $label]);
    if ($r = $st->fetch()) return $r;
    do { $code = substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(9))), 0, 7); $st = db()->prepare('SELECT 1 FROM crm_links WHERE code = ?'); $st->execute([$code]); } while ($st->fetchColumn());
    db()->prepare('INSERT INTO crm_links (workspace_id, code, url, label) VALUES (?, ?, ?, ?)')->execute([$wid, $code, mb_substr($url, 0, 600), mb_substr($label, 0, 160) ?: null]);
    return ['code' => $code, 'url' => $url, 'label' => $label, 'clicks' => 0];
}
function crm_link_short(string $code): string { return clean_url(base_url() . '/index.php?p=go&c=' . rawurlencode($code)); }
function crm_links_report(): array
{
    $st = db()->prepare("SELECT l.code, l.url, l.label, l.clicks, l.last_click, l.created_at, (SELECT COUNT(*) FROM crm_leads x WHERE x.workspace_id = l.workspace_id AND x.link_code = l.code) leads,
        (SELECT COUNT(*) FROM crm_leads x WHERE x.workspace_id = l.workspace_id AND x.link_code = l.code AND x.stage = 'won') won FROM crm_links l WHERE l.workspace_id = ? ORDER BY l.id DESC LIMIT 100");
    $st->execute([(int)ws('id')]);
    return $st->fetchAll();
}

/* ---------- تتبع زيارات العملاء لموقعك (مجاني: كود صغير على موقعك + روابط متتبعة) ---------- */
/** توكن العميل في الروابط: id.توقيع (مايتخمنش ومايتغيرش) */
function crm_lead_token(int $wid, int $leadId): string
{
    $sec = crm_link_key($wid); // مفتاح سري: توكن الفورم بيظهر للناس في رابط الفورم وكود الموقع
    return $leadId . '.' . substr(hash_hmac('sha256', $wid . ':' . $leadId, $sec), 0, 12);
}
/** مفتاح توقيع روابط العملاء لكل شركة لوحدها (كان بيرجع لتوكن التشغيل الدوري العام) */
function crm_link_key(int $wid): string
{
    $k = (string)setting('crm_link_key_' . $wid, '');
    if ($k === '') { $k = bin2hex(random_bytes(24)); save_setting('crm_link_key_' . $wid, $k); }
    return $k;
}
function crm_lead_from_token(int $wid, string $tok): int
{
    if (!preg_match('/^(\d{1,10})\.([0-9a-f]{12})$/', $tok, $m)) return 0;
    if (hash_equals(crm_lead_token($wid, (int)$m[1]), $tok)) return (int)$m[1];
    // روابط قديمة اتبعتت قبل المفتاح الجديد: مقبولة لحد ما توكن التشغيل الدوري يتغيّر
    return 0;
}
function crm_track_cfg(int $wid): array
{
    $c = json_decode((string)setting('crm_track_cfg_' . $wid, ''), true) ?: [];
    return $c + ['hot' => 'price, pricing, plans, اسعار, أسعار, الباقات, checkout, cart', 'wa' => '', 'btn' => 1, 'color' => '#078248', 'label' => '', 'side' => 'right', 'gap' => 20];
}
/** هل الرابط لصفحة مهمة؟ $words بفواصل. الكلمة كاملة مع ما يلتصق بها: «الأسعار» و«بأسعارنا» و«prices»، وليس «planset» */
function crm_hot_url(string $url, string $words): bool
{
    $nz = function (string $s): string { return strtr(mb_strtolower($s), ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']); };
    $u = parse_url($url) ?: []; parse_str((string)($u['query'] ?? ''), $q); $q = array_filter($q, function ($v, $k) { return is_string($v) && !preg_match('/^(utm_|gclid|fbclid|ref$)/i', (string)$k); }, ARRAY_FILTER_USE_BOTH); // اسم الحملة ليس صفحة
    $in = $nz(rawurldecode((string)($u['path'] ?? '/')) . ' ' . implode(' ', array_keys($q)) . ' ' . implode(' ', $q) . ' ' . rawurldecode((string)($u['fragment'] ?? '')));
    foreach (explode(',', $nz($words)) as $w) {
        if (($w = trim($w)) === '') continue;
        if (preg_match('/^\p{Arabic}/u', $w)) { $w = preg_replace('/^ال(?=\p{L}{3})/u', '', $w); $re = '(?:[وف]?[بكل]?(?:ال|لل)?)' . preg_quote($w, '~') . '(?:نا|كم|ها|ه|ك|ي)?'; } else $re = preg_quote($w, '~') . 's?';
        if (preg_match('~(?<![\p{L}\p{N}])' . $re . '(?![\p{L}\p{N}])~u', $in)) return true;
    }
    return false;
}
/** تسجيل زيارة (مرة لكل صفحة في الساعة). الصفحات "السخنة" (الأسعار…) بتعمل متابعة "كلّمه دلوقتي" */
function crm_track_visit(int $wid, int $leadId, string $url): void
{
    // المسار ومعاملات الحملة فقط: بقية المعاملات قد تحمل رموزًا أو بيانات شخصية، وتغيّرها يكرر الزيارة نفسها
    $u = parse_url($url) ?: []; parse_str((string)($u['query'] ?? ''), $qs); $qs = array_filter($qs, function ($v, $k) { return is_string($v) && strpos((string)$k, 'utm_') === 0; }, ARRAY_FILTER_USE_BOTH);
    if (empty($u['host'])) return; $hot = crm_hot_url($url, (string)crm_track_cfg($wid)['hot']) ? 1 : 0; $path = (string)($u['path'] ?? '/'); $base = ($u['scheme'] ?? 'https') . '://' . $u['host'] . $path; $url = mb_substr($base . ($qs ? '?' . http_build_query($qs) : ''), 0, 500);
    $st = db()->prepare('SELECT COUNT(*) FROM crm_visits WHERE workspace_id = ? AND lead_id = ? AND (url = ? OR url LIKE ?) AND hot >= ? AND created_at > ?'); // تبويب الأسعار في صفحة فُتحت قبل قليل زيارة مهمة جديدة
    $st->execute([$wid, $leadId, mb_substr($base, 0, 500), addcslashes(mb_substr($base, 0, 490), '%_\\') . '?%', $hot, date('Y-m-d H:i:s', time() - 3600)]);
    if ((int)$st->fetchColumn()) return;
    db()->prepare('INSERT INTO crm_visits (workspace_id, lead_id, url, hot) VALUES (?, ?, ?, ?)')->execute([$wid, $leadId, $url, $hot]);
    if ($hot) { $h1 = db()->prepare('SELECT COUNT(*) FROM crm_visits WHERE workspace_id = ? AND lead_id = ? AND hot = 1 AND created_at > ?'); $h1->execute([$wid, $leadId, date('Y-m-d H:i:s', time() - 3600)]); if ((int)$h1->fetchColumn() > 1) return; } // ملاحظة واحدة في الساعة
    ai_as_workspace($wid, function () use ($leadId, $url, $hot) {
        $l = crm_lead($leadId); if (!$l) return;
        if ($hot) {
            crm_act_add($leadId, 'note', note_list(['🔥 ', note('فتح صفحة مهمة على موقعك'), "\n" . $url], ''));
            db()->prepare('UPDATE crm_leads SET next_note = ?, next_at = NOW() WHERE id = ? AND next_at IS NULL')->execute([note('فتح صفحة مهمة في موقعك. تواصل معه'), $leadId]); // متابعة أو اجتماع محدد من قبل يبقى كما هو
        }
    });
}
function crm_visits(int $leadId): array
{
    $st = db()->prepare('SELECT url, hot, created_at FROM crm_visits WHERE workspace_id = ? AND lead_id = ? ORDER BY id DESC LIMIT 15');
    $st->execute([(int)ws('id'), $leadId]);
    return $st->fetchAll();
}
/** رابط متتبع لعميل: بيروح لموقعك ومعاه ?ap=توكن عشان كود الموقع يعرفه */
function crm_track_link(array $l, string $url): string
{
    $wid = (int)ws('id'); crm_form_url();
    return base_url() . '/index.php?' . http_build_query(['p' => 'crm_go', 'w' => $wid, 'k' => crm_lead_token($wid, (int)$l['id']), 'u' => $url, 's' => crm_url_sig($wid, $url)]);
}
/** توقيع الرابط نفسه: مايتحوّلش لأي موقع غير اللي اتبعت فعلًا */
function crm_url_sig(int $wid, string $url): string
{
    return substr(hash_hmac('sha256', 'u:' . $url, crm_link_key($wid)), 0, 12);
}
function crm_site_script(): string
{
    $wid = (int)ws('id'); crm_form_url();
    return '<script src="' . e(base_url() . '/index.php?' . http_build_query(['p' => 'crm_js', 'w' => $wid, 't' => (string)setting('crm_form_token_' . $wid, '')])) . '" async></script>';
}

/** "هاتلي ناس شبه أحسن عملائي": أكتر مسميات ودول ومجالات وأحجام متكررة في اللي كسبتهم (حسابات بس) */
/** $any: عند قلة العملاء المكسوبين والمهتمين نقرأ كل العملاء عدا من خسرناهم (basis = all) */
function crm_lookalike(bool $any = false): array
{
    $wid = (int)ws('id');
    $pick = function ($stages) use ($wid) {
        $own = can('crm.manage') ? '' : ' AND (l.owner_id = ' . crm_uid() . crm_free_sql('l.owner_id') . ')';
        $st = db()->prepare("SELECT l.title, l.country, c.industry, c.employees FROM crm_leads l LEFT JOIN crm_companies c ON c.id = l.company_id WHERE l.workspace_id = ? AND l.stage IN (" . implode(',', array_fill(0, count($stages), '?')) . ")$own ORDER BY l.id DESC LIMIT 500");
        $st->execute(array_merge([$wid], $stages)); return $st->fetchAll();
    };
    $rows = $pick(['won']); $basis = 'won';
    if (count($rows) < 3) { $rows = $pick(['won', 'proposal', 'qualified']); $basis = 'warm'; }
    if ($any && count($rows) < 2) { $rows = $pick(array_values(array_diff(array_map('strval', array_keys(crm_stages())), ['lost']))); $basis = 'all'; }
    if (count($rows) < 2) return ['ok' => false, 'n' => count($rows)];
    $top = function (array $vals, int $n, int $min = 1) { $c = array_count_values(array_filter(array_map('strval', array_filter($vals, function ($v) { return $v !== null; })), 'strlen')); arsort($c); return array_keys(array_filter(array_slice($c, 0, $n, true), function ($x) use ($min) { return $x >= $min; })); };
    // المسمى: بنوحّد الكلمات الشائعة عشان "Owner & Founder" و"Owner" يتحسبوا واحد
    $titles = array_map(function ($t) { $t = mb_strtolower(trim((string)$t)); foreach (['owner' => 'Owner', 'founder' => 'Founder', 'ceo' => 'CEO', 'marketing' => 'Marketing Manager', 'sales' => 'Sales Manager', 'operations' => 'Operations Manager', 'general manager' => 'General Manager'] as $k => $v) if (strpos($t, $k) !== false) return $v; return $t !== '' ? ucwords($t) : ''; }, array_column($rows, 'title'));
    $sizes = []; foreach (array_column($rows, 'employees') as $e) { $e = (int)$e; if (!$e) continue; foreach (crm_sizes() as $k => $_) { [$a, $b] = array_map('intval', explode(',', $k)); if ($e >= $a && $e <= $b) { $sizes[] = $k; break; } } }
    return ['ok' => true, 'basis' => $basis, 'n' => count($rows), 'filters' => [
        'titles' => implode(', ', $top($titles, 3)), 'locations' => implode(', ', $top(array_map(function ($c) { $c = (string)$c; return (string)(countries()[strtoupper($c)]['en'] ?? $c); }, array_column($rows, 'country')), 3)), // Apollo يفهم اسم الدولة لا رمزها
        'keywords' => implode(' ', $top(array_column($rows, 'industry'), 1)), 'sizes' => $top($sizes, 2), 'seniorities' => [], 'domains' => '', 'rev_min' => '', 'rev_max' => '']];
}

/* ---------- حجز المواعيد ---------- */
function crm_book_cfg(): array
{
    $c = json_decode((string)setting('crm_book_cfg_' . (int)ws('id'), ''), true) ?: [];
    return $c + ['title' => '', 'days' => [0, 1, 2, 3, 4], 'from' => '10:00', 'to' => '17:00', 'len' => 30, 'ahead' => 14, 'notice' => 3, 'color' => '#078248'];
}
function crm_book_url(): string { crm_form_url(); $wid = (int)ws('id'); return clean_url(base_url() . '/index.php?' . http_build_query(['p' => 'crm_book', 'w' => $wid, 't' => (string)setting('crm_form_token_' . $wid, '')])); }
/** المواعيد الفاضية: [Y-m-d => ['Y-m-d H:i', ...]] بتوقيت الشركة، من غير المحجوز ومن غير اللي قرّب أوي */
function crm_book_slots(array $c): array
{
    $tz = new DateTimeZone(site_timezone()); $srv = new DateTimeZone(date_default_timezone_get());
    $len = max(15, min(240, (int)$c['len'])); $now = new DateTime('now', $tz); $min = (clone $now)->modify('+' . max(0, (int)$c['notice']) . ' hours');
    $st = db()->prepare('SELECT start_at, len FROM crm_bookings WHERE workspace_id = ? AND start_at >= ?'); $st->execute([(int)ws('id'), date('Y-m-d H:i:s', time() - 6 * 3600)]);
    $dys = array_map('intval', (array)$c['days']);
    $busy = []; foreach ($st->fetchAll() as $b) { $bs = (new DateTime($b['start_at'], $srv))->getTimestamp(); $busy[] = [$bs, $bs + 60 * max(15, (int)($b['len'] ?: max($len, 60)))]; } // فترات محجوزة (بمدتها)
    $out = [];
    for ($i = 0; $i < max(1, min(60, (int)$c['ahead'])); $i++) { // «متاح لـ 14 يومًا» يعني اليوم و13 بعده
        $d = (clone $now)->setTime(0, 0)->modify("+$i days");
        if (!in_array((int)$d->format('w'), $dys, true)) continue;
        [$fh, $fm] = array_map('intval', explode(':', (string)$c['from']) + [0, 0]); [$th, $tm] = array_map('intval', explode(':', (string)$c['to']) + [0, 0]);
        $t = (clone $d)->setTime($fh, $fm); $end = (clone $d)->setTime($th, $tm);
        for (; (clone $t)->modify("+$len minutes") <= $end; $t->modify("+$len minutes")) { $k = $t->format('Y-m-d H:i'); $ts = $t->getTimestamp(); $clash = false; foreach ($busy as $bb) if ($ts < $bb[1] && $ts + 60 * $len > $bb[0]) { $clash = true; break; } if ($t > $min && !$clash) $out[$d->format('Y-m-d')][] = $k; }
    }
    return $out;
}
function fmt_date_loc(DateTime $d, string $what): string
{
    if (!is_rtl()) return $d->format($what);
    $days = ['Sun' => 'الأحد', 'Mon' => 'الاثنين', 'Tue' => 'الثلاثاء', 'Wed' => 'الأربعاء', 'Thu' => 'الخميس', 'Fri' => 'الجمعة', 'Sat' => 'السبت'];
    $mons = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];
    return $what === 'D' ? $days[$d->format('D')] : $mons[(int)$d->format('n') - 1];
}

/** رابط فورم الموقع (بيتعمل التوكن أول مرة) */
function crm_form_url(bool $regen = false): string
{
    $wid = (int)ws('id'); $t = (string)setting('crm_form_token_' . $wid, '');
    if ($t === '' || $regen) { $t = bin2hex(random_bytes(16)); save_setting('crm_form_token_' . $wid, $t); }
    return clean_url(base_url() . '/index.php?' . http_build_query(['p' => 'lead_form', 'w' => $wid, 't' => $t]));
}
/** أسماء القوايم (التاجات) الموجودة */
function crm_tag_names(): array
{
    $own = can('crm.manage') ? '' : ' AND (owner_id = ' . crm_uid() . crm_free_sql('owner_id') . ')'; /* تاجات عملاء الزملاء لا تُعرض */
    $st = db()->prepare("SELECT tags FROM crm_leads WHERE workspace_id = ?$own AND tags IS NOT NULL AND tags <> '' ORDER BY id DESC LIMIT 3000"); $st->execute([(int)ws('id')]);
    $all = [];
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $t) foreach (explode(',', $t) as $x) { $x = trim($x); if ($x !== '') $all[$x] = ($all[$x] ?? 0) + 1; }
    arsort($all);
    return array_slice(array_keys($all), 0, 50);
}
/** حالة الإيميل من Apollo بكلام مفهوم */
function crm_email_statuses(): array
{
    return ['verified' => [t('إيميل متأكد منه'), 'bg-lime-100 text-lime-800'], 'likely to engage' => [t('إيميل متأكد منه'), 'bg-lime-100 text-lime-800'],
        'guessed' => [t('إيميل متخمّن'), 'bg-amber-100 text-amber-800'], 'extrapolated' => [t('إيميل متخمّن'), 'bg-amber-100 text-amber-800'],
        'unavailable' => [t('الإيميل مش متاح'), 'bg-red-100 text-red-700'], 'bounced' => [t('الإيميل بيرجع'), 'bg-red-100 text-red-700'], 'invalid' => [t('الإيميل غلط'), 'bg-red-100 text-red-700']];
}

/** البحث المحفوظ: بيتعاد ويطلّع الأشخاص الجداد اللي ماشفناهمش قبل كده (مابيصرفش كريديت) */
function crm_searches(): array
{
    $st = db()->prepare('SELECT id, user_id, name, filters, new_count, total, run_at FROM crm_searches WHERE workspace_id = ? ORDER BY id DESC LIMIT 30');
    $st->execute([(int)ws('id')]);
    return array_map(function ($r) { $r['filters'] = json_decode((string)$r['filters'], true) ?: []; $r['id'] = (int)$r['id']; $r['new_count'] = (int)$r['new_count']; $r['run_at'] = $r['run_at'] ? fmt_date((string)$r['run_at'], 'Y-m-d H:i') : ''; $r['can'] = crm_search_mine($r); unset($r['user_id']); return $r; }, $st->fetchAll());
}
/** حذف البحث أو تصفير جديده: لصاحبه أو لمدير العملاء */
function crm_search_mine(array $s): bool { return can('crm.manage') || (int)($s['user_id'] ?? 0) === (int)(current_user()['id'] ?? 0); }
function crm_search_run(int $id, bool $firstRun = false): array
{
    $st = db()->prepare('SELECT * FROM crm_searches WHERE id = ? AND workspace_id = ?'); $st->execute([$id, (int)ws('id')]);
    $s = $st->fetch(); if (!$s) throw new CrmException(t('البحث ده مش موجود.'));
    $seen = array_flip((array)json_decode((string)$s['seen'], true));
    $ids = []; $total = 0;
    for ($pg = 1; $pg <= 2; $pg++) {
        $r = crm_people_search(json_decode((string)$s['filters'], true) ?: [], $pg);
        $total = $r['total'] ?: $total;
        foreach ($r['people'] as $p) $ids[] = $p['id'];
        if (count($r['people']) < 25) break;
    }
    $new = $firstRun ? [] : array_values(array_filter($ids, function ($x) use ($seen) { return !isset($seen[$x]); }));
    $allSeen = array_slice(array_values(array_unique(array_merge(array_keys($seen), $ids))), -3000);
    $keepNew = array_slice(array_values(array_unique(array_merge($new, (array)json_decode((string)$s['new_ids'], true)))), 0, 200);
    db()->prepare('UPDATE crm_searches SET seen = ?, new_ids = ?, new_count = ?, total = ?, run_at = NOW() WHERE id = ?')
        ->execute([json_encode($allSeen), json_encode($keepNew), count($keepNew), $total, $id]);
    return ['new' => count($new), 'total' => $total];
}
/** للـ cron: كل البحوث المحفوظة اللي عدّى عليها يوم */
function crm_searches_daily(): int
{
    if (!crm_has_key()) return 0;
    $st = db()->prepare('SELECT id FROM crm_searches WHERE workspace_id = ? AND (run_at IS NULL OR run_at < ?) ORDER BY run_at LIMIT 10');
    $st->execute([(int)ws('id'), date('Y-m-d H:i:s', time() - 20 * 3600)]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) { try { $n += crm_search_run((int)$id)['new']; } catch (CrmPlanException $e) { break; } catch (Throwable $e) {} }
    return $n;
}

function crm_pick_phone(array $p): string
{
    foreach ((array)($p['phone_numbers'] ?? []) as $n) {
        $v = (string)($n['sanitized_number'] ?? $n['raw_number'] ?? '');
        if ($v !== '') return mb_substr($v, 0, 40);
    }
    return '';
}

/** الرقم بالصيغة الدولية. الدولة: اللي جاية مع العميل، وإلا دولة الشركة من الإعدادات */
function crm_norm_phone(string $p, ?string $country = null): string
{
    return crm_intl_phone($p, crm_country_code($country) ?: ws_country());
}

/** رقم يمكن الاتصال به: 7 أرقام مكتوبة على الأقل، ومن 8 إلى 15 مع مفتاح الدولة. «123456» كان يصير +966123456 */
function crm_phone_ok(string $raw): bool
{
    $n = strlen((string)preg_replace('/\D/', '', crm_norm_phone($raw)));
    return mb_strlen((string)preg_replace('/[^\d٠-٩۰-۹]/u', '', $raw)) >= 7 && $n >= 8 && $n <= 15;
}

/** من لم يُتواصل معه بعد في مسار البيع. المستورد من ملف لم يطلب التواصل، فلا يُعدّ متأخرًا */
function crm_late_sql(): string { return "last_contact_at IS NULL AND stage = 'new' AND pipeline = 'sales' AND COALESCE(source, '') <> 'import'"; }

/** المسؤول التالي بالدور (لو التوزيع التلقائي شغال) */
function crm_next_owner(): ?int
{
    $prefs = crm_prefs();
    if (!(int)$prefs['auto_assign']) return null;
    $ids = array_map('intval', array_column(crm_members(), 'id'));
    if (!$ids) return null;
    $last = (int)$prefs['rr_last'];
    $next = $ids[0];
    foreach ($ids as $id) { if ($id > $last) { $next = $id; break; } }
    crm_save_prefs(['rr_last' => $next]);
    return $next;
}

/** أعضاء الشركة اللي يقدروا يشوفوا العملاء */
function crm_members(): array
{
    // الكاش لكل شركة: التشغيل الدوري بيلف على كل الشركات في نفس الطلب
    static $cache = [];
    $wid = (int)ws('id');
    if (isset($cache[$wid])) return $cache[$wid];
    $st = db()->prepare("SELECT u.id, u.name, u.email, wu.role FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active' ORDER BY u.id");
    $st->execute([$wid]);
    $m = [];
    foreach ($st->fetchAll() as $r) {
        if ($r['role'] === 'owner' || in_array('crm.view', role_permissions($r['role']), true)) $m[] = $r;
    }
    return $cache[$wid] = $m;
}

/** إضافة Lead مع دمج المكرر (نفس الشخص أو الإيميل أو الرقم). يرجع الصف + merged */
function crm_lead_upsert(array $d): array
{
    // الشخص نفسه من مستخدمين في اللحظة نفسها: الثاني ينتظر الأول فيجده، بدل عميلين بالرقم نفسه. الترتيب ثابت حتى لا ينتظر كل منهما الآخر
    $wid = (int)ws('id'); $ks = [];
    foreach (['p' => crm_norm_phone((string)($d['phone'] ?? ''), (string)($d['country'] ?? '')), 'e' => mb_strtolower(trim((string)($d['email'] ?? ''))), 'x' => (string)($d['ext_id'] ?? '')] as $k => $v) if ($v !== '') $ks[] = 'ld' . substr(md5($k . $v), 0, 16);
    sort($ks); $got = [];
    try { foreach ($ks as $k) if (ai_lock($k, $wid, 5)) $got[] = $k; return crm_lead_upsert_run($d); }
    finally { foreach ($got as $k) ai_unlock($k, $wid); }
}
/** تنفيذ crm_lead_upsert. in_company: لا يُكتب شيء على عميل مسجّل في شركة غيرها */
function crm_lead_upsert_run(array $d): array
{
    $wid = (int)ws('id');
    $email = mb_strtolower(trim((string)($d['email'] ?? '')));
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = '';
    $phone = crm_norm_phone((string)($d['phone'] ?? ''), (string)($d['country'] ?? ''));
    $ext = (string)($d['ext_id'] ?? '');
    $conds = [];
    $args = [$wid];
    if ($ext !== '') { $conds[] = 'ext_id = ?'; $args[] = $ext; }
    if ($email !== '') { $conds[] = 'email = ?'; $args[] = $email; }
    if ($phone !== '') { $conds[] = 'phone = ?'; $args[] = $phone; }
    $found = null;
    if ($conds) {
        $st = db()->prepare('SELECT * FROM crm_leads WHERE workspace_id = ? AND (' . implode(' OR ', $conds) . ') ORDER BY ' . ($phone !== '' && $email !== '' ? '(phone = ?) DESC, ' : '') . 'id LIMIT 1'); // الرقم أدل على الشخص من البريد إن كانا لعميلين
        $st->execute($phone !== '' && $email !== '' ? array_merge($args, [$phone]) : $args);
        $found = $st->fetch() ?: null;
    }
    if (!$found && empty($d['bulk'])) $found = crm_dup_lead(0, $phone, $email); // رقم أو بريد إضافي عند عميل موجود
    if (!$found && !empty($d['dup_id'])) $found = crm_lead((int)$d['dup_id']); // وجده الاستيراد بين الأرقام الإضافية
    $f = [
        'company_id' => !empty($d['company_id']) ? (int)$d['company_id'] : null,
        'company' => mb_substr(trim((string)($d['company'] ?? '')), 0, 255) ?: null,
        'title' => mb_substr(trim((string)($d['title'] ?? '')), 0, 255) ?: null,
        'email' => $email ?: null, 'phone' => $phone ?: null,
        'linkedin' => mb_substr(trim((string)($d['linkedin'] ?? '')), 0, 500) ?: null,
        'country' => (crm_country_iso((string)($d['country'] ?? ''), (string)($d['phone'] ?? '')) ?: mb_substr(trim((string)($d['country'] ?? '')), 0, 120)) ?: null,
    ];
    if ($found) {
        // الدمج: بنكمّل الخانات الفاضية بس، ومابنغيرش المرحلة ولا المسؤول
        $set = [];
        $vals = [];
        foreach ($f as $k => $v) { if ($v !== null && ($found[$k] === null || $found[$k] === '')) { $set[] = "$k = ?"; $vals[] = $v; } }
        if ($ext !== '' && !$found['ext_id']) { $set[] = 'ext_id = ?'; $vals[] = $ext; }
        if ($phone !== '') $set[] = 'phone_pending = 0';
        $locked = !empty($d['public']) || (!empty($d['respect_owner']) && crm_uid() && !crm_can_edit($found)); // عميل زميل (أو رابط عام): مابنلمسش بياناته
        $other = !empty($d['in_company']) && (int)$found['company_id'] && (int)$found['company_id'] !== (int)$d['in_company'];
        if ($set && !$locked && !$other) { $vals[] = (int)$found['id']; db()->prepare('UPDATE crm_leads SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($vals); }
        return crm_lead((int)$found['id']) + ['merged' => true, 'locked' => $locked];
    }
    $src = isset(crm_sources()[$d['source'] ?? '']) ? $d['source'] : 'manual';
    $owner = array_key_exists('owner_id', $d) && $d['owner_id'] ? (int)$d['owner_id'] : (crm_route_owner($d + ['source' => $src]) ?? crm_next_owner());
    if (!$owner && empty($d['public']) && crm_free_hidden() && crm_uid() && can('crm.view') && !crm_sees_all()) $owner = crm_uid(); // من أضافه يتابعه، وإلا اختفى عنه
    $uid = crm_uid();
    db()->prepare('INSERT INTO crm_leads (workspace_id, source, ext_id, company_id, company, name, title, email, phone, phone_pending, linkedin, country, owner_id, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([
        $wid, $src, $ext ?: null, $f['company_id'], $f['company'], mb_substr(crm_name_of($d), 0, 255),
        $f['title'], $f['email'], $f['phone'], (int)($d['phone_pending'] ?? 0), $f['linkedin'], $f['country'], $owner, $uid ?: null,
    ]);
    $nid = (int)db()->lastInsertId();
    if (function_exists('crm_auto_tag')) { $nl = crm_lead($nid); if ($nl) crm_auto_tag($nl); }
    return crm_lead($nid) + ['merged' => false];
}

/** يطلّع أرقام وإيميلات من نص (رسالة أو تعليق)، والأرقام العربي بتتحول */
function crm_extract_contacts(string $txt): array
{
    $txt = strtr($txt, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
    $email = preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $txt, $m) ? mb_strtolower($m[0]) : '';
    $phone = '';
    if (preg_match_all('/(?<![\w\/])\+?\d[\d\s\-().]{6,18}\d(?!\w)/', $txt, $mm)) {
        foreach ($mm[0] as $c) { $d = preg_replace('/\D/', '', $c); if (strlen($d) >= 8 && strlen($d) <= 15) { $phone = (strpos(trim($c), '+') === 0 ? '+' : '') . $d; break; } }
    }
    return ['phone' => $phone, 'email' => $email];
}
/** عميل من رسالة أو تعليق: بيتعرف بنفس الشخص على نفس المنصة، فمش بيتكرر */
function crm_from_social(array $d): array
{
    $src = ($d['source'] ?? '') === 'comments' ? 'comments' : 'inbox';
    $ext = mb_substr((string)($d['ext'] ?? ''), 0, 190);
    $found = crm_contacts_merge(crm_extract_contacts((string)($d['text'] ?? '')), $d);
    $l = crm_lead_upsert(['source' => $src, 'ext_id' => $ext, 'name' => $d['name'] ?? '', 'phone' => $found['phone'], 'email' => $found['email'],
        'owner_id' => $d['owner_id'] ?? null, 'respect_owner' => !empty($d['respect_owner'])]);
    if (!$l) return [];
    if (!empty($l['locked'])) return ['id' => (int)$l['id'], 'merged' => true, 'locked' => true]; // عميل زميل: مابنكتبش عليه
    $url = mb_substr(trim((string)($d['url'] ?? '')), 0, 500);
    if ($url !== '' && empty($l['src_url'])) db()->prepare('UPDATE crm_leads SET src_url = ? WHERE id = ?')->execute([$url, (int)$l['id']]);
    $txt = trim((string)($d['text'] ?? ''));
    if ($txt !== '') crm_act_add((int)$l['id'], 'note', '“' . mb_substr($txt, 0, 600) . '”' . (!empty($d['where']) ? ' - ' . $d['where'] : ''));
    if ($txt !== '' && function_exists('coupon_detect') && ($cp = coupon_detect($txt)) !== '') coupon_attach((int)$l['id'], $cp);
    if ($txt !== '' && function_exists('cap_link_code_in') && ($lc = cap_link_code_in($txt)) !== '') db()->prepare('UPDATE crm_leads SET link_code = COALESCE(link_code, ?) WHERE id = ?')->execute([$lc, (int)$l['id']]);
    return crm_lead((int)$l['id']) + ['merged' => !empty($l['merged'])];
}
function crm_contacts_merge(array $auto, array $d): array
{
    $p = trim((string)($d['phone'] ?? '')); $e = trim((string)($d['email'] ?? ''));
    return ['phone' => $p !== '' ? $p : $auto['phone'], 'email' => $e !== '' ? $e : $auto['email']];
}
/** الـ Lead المربوط بمحادثة/شخص (لو موجود) */
function crm_lead_by_ext(string $ext): ?array
{
    if ($ext === '' || !module_enabled('crm')) return null;
    try { $st = db()->prepare('SELECT id, name, stage FROM crm_leads WHERE workspace_id = ? AND ext_id = ? LIMIT 1'); $st->execute([(int)ws('id'), $ext]); return $st->fetch() ?: null; } catch (Throwable $e) { return null; }
}

/** كلمات الدعوة اللي بتحطها في منشوراتك ("اكتب عاوز في الكومنت") */
function crm_cta_words(): array
{
    $s = (string)setting('crm_cta_words_' . (int)ws('id'), '') ?: 'مهتم, التفاصيل, تفاصيل, عاوز, عايز, interested';
    return array_values(array_filter(array_map(function ($x) { return mb_strtolower(trim($x)); }, explode(',', $s)), 'strlen'));
}
/** التعليق/الرسالة فيها كلمة الدعوة كلمة لوحدها (مش جزء من جملة طويلة عن حاجة تانية) */
function crm_has_cta(string $t): bool
{
    $t = mb_strtolower(trim($t)); if ($t === '' || mb_strlen($t) > 140) return false;
    foreach (crm_cta_words() as $w) if (preg_match('/(^|[\s\p{P}])' . preg_quote($w, '/') . '($|[\s\p{P}])/u', $t)) return true;
    return false;
}
/** كلمات بتدل على اهتمام بالشراء (من غير ذكاء اصطناعي) */
function crm_buy_words(string $t): bool
{
    return (bool)preg_match('/(بكام|بكم|السعر|سعر|الاسعار|الأسعار|اسعار|أسعار|تكلفة|عرض سعر|عاوز اشتري|عايز اشتري|اطلب|أطلب|حجز|احجز|متاح|التوصيل|price|cost|how much|order|buy|book)/iu', $t);
}
/**
 * عملاء مقترحين من المحادثات والتعليقات: نية شراء من الذكاء الاصطناعي، أو كتب رقمه/إيميله، أو سأل عن السعر.
 * اللي موجودين في الـ Leads بيتشالوا. GETs بس.
 */
function crm_suggestions(Zernio $z, int $maxPosts = 6): array
{
    $wid = (int)ws('id');
    $labels = function_exists('ai_labels') ? ai_labels($wid) : [];
    $st = db()->prepare("SELECT ext_id FROM crm_leads WHERE workspace_id = ? AND ext_id IS NOT NULL AND (ext_id LIKE 'ib:%' OR ext_id LIKE 'cm:%')");
    $st->execute([$wid]);
    $have = array_flip($st->fetchAll(PDO::FETCH_COLUMN));
    $out = [];
    $score = function (?array $lb, string $txt, array $fc): array {
        $why = [];
        if ($lb && (int)$lb['intent'] === 1) $why[] = 'ai';
        if ($fc['phone'] !== '' || $fc['email'] !== '') $why[] = 'contact';
        if (crm_buy_words($txt)) $why[] = 'price';
        if (crm_has_cta($txt)) $why[] = 'cta';
        if ($lb && in_array($lb['category'], ['spam', 'complaint'], true)) $why = [];
        return $why;
    };
    try {
        $conv = $z->conversations(['limit' => 100, 'profileId' => zernio_profile()])['data'] ?? [];
    } catch (Throwable $e) { $conv = []; }
    foreach ($conv as $c) {
        $id = (string)($c['id'] ?? ''); if ($id === '') continue;
        $pf = (string)($c['platform'] ?? '');
        $ext = 'ib:' . $pf . ':' . (string)($c['participantId'] ?? $id);
        if (isset($have[$ext])) continue;
        $m = $c['lastMessage'] ?? ''; $m = trim(is_array($m) ? (string)($m['text'] ?? $m['message'] ?? '') : (string)$m);
        $lb = $labels[$id] ?? null; $fc = crm_extract_contacts($m);
        $why = $score($lb, $m, $fc); if (!$why) continue;
        $out[] = ['source' => 'inbox', 'ext' => $ext, 'name' => (string)($c['participantName'] ?? $c['participantUsername'] ?? ''), 'text' => mb_substr($m, 0, 300), 'pf' => $pf,
            'where' => platform_label($pf), 'url' => url('inbox', ['c' => $id, 'a' => (string)($c['accountId'] ?? '')]), 'phone' => $fc['phone'], 'email' => $fc['email'], 'why' => $why,
            'summary' => (string)($lb['summary'] ?? ''), 'at' => (string)($c['updatedTime'] ?? $c['lastMessageAt'] ?? '')];
    }
    try {
        $posts = array_slice($z->commentedPosts(['limit' => 20, 'profileId' => zernio_profile()])['data'] ?? [], 0, $maxPosts);
    } catch (Throwable $e) { $posts = []; }
    $seen = [];
    foreach ($posts as $p) {
        try { $cs = $z->comments((string)$p['id'], (string)($p['accountId'] ?? ''))['comments'] ?? []; } catch (Throwable $e) { continue; }
        $flat = []; $walk = function ($l) use (&$walk, &$flat) { foreach ($l as $c) { $flat[] = $c; $walk($c['replies'] ?? []); } }; $walk($cs);
        foreach ($flat as $c) {
            $from = $c['from'] ?? []; if (!empty($from['isOwner'])) continue;
            $pf = (string)($c['platform'] ?? $p['platform'] ?? '');
            $nm = (string)($from['name'] ?? $from['username'] ?? '');
            $ext = 'cm:' . $pf . ':' . (string)($from['id'] ?? $from['username'] ?? $nm);
            if (isset($have[$ext]) || isset($seen[$ext])) continue;
            $txt = trim((string)($c['message'] ?? '')); $lb = $labels['c:' . ($c['id'] ?? '')] ?? null; $fc = crm_extract_contacts($txt);
            $why = $score($lb, $txt, $fc); if (!$why) continue;
            $seen[$ext] = 1;
            $out[] = ['source' => 'comments', 'ext' => $ext, 'name' => $nm, 'text' => mb_substr($txt, 0, 300), 'pf' => $pf, 'where' => t('تعليق'),
                'url' => url('comments', ['post' => (string)$p['id'], 'a' => (string)($p['accountId'] ?? '')]), 'phone' => $fc['phone'], 'email' => $fc['email'], 'why' => $why,
                'summary' => (string)($lb['summary'] ?? ''), 'at' => (string)($c['createdTime'] ?? '')];
        }
    }
    // الأقوى الأول: نية شراء + بيانات تواصل
    usort($out, function ($a, $b) { $w = function ($x) { return (in_array('ai', $x['why'], true) ? 4 : 0) + (in_array('contact', $x['why'], true) ? 2 : 0) + (in_array('cta', $x['why'], true) ? 2 : 0) + (in_array('price', $x['why'], true) ? 1 : 0); }; return $w($b) <=> $w($a) ?: strcmp($b['at'], $a['at']); });
    return array_slice($out, 0, 80);
}

/**
 * الالتقاط التلقائي (من الـ cron أو يدوي): المقترحين اللي عندهم إشارة قوية بس (نية شراء أو كتبوا رقم/إيميل)
 * بيتضافوا للـ Leads، بيتوزعوا على الفريق، وبتتحطلهم متابعة النهارده. سؤال السعر لوحده مش كفاية.
 */
function crm_auto_capture_on(int $wid): bool { return setting('crm_auto_capture_' . $wid, '0') === '1'; }
function crm_auto_capture(Zernio $z): int
{
    $n = 0;
    foreach (crm_suggestions($z) as $it) {
        if (!array_intersect($it['why'], ['ai', 'contact', 'cta'])) continue;
        $l = crm_from_social($it + ['owner_id' => null]);
        if (!$l || $l['merged']) continue;
        db()->prepare('UPDATE crm_leads SET next_at = NOW(), next_note = ? WHERE id = ? AND next_at IS NULL')->execute([note_fit(note('اتضاف أوتوماتيك من %s، كلّمه', (string)$it['where']), 255), (int)$l['id']]);
        $n++;
        if ($n >= 30) break;
    }
    if ($n) log_activity('crm.auto_capture', $n . ' new');
    save_setting('crm_auto_last_' . (int)ws('id'), date('Y-m-d H:i:s') . '|' . $n);
    return $n;
}
/** كام Lead جه من كل منشور (من التعليقات) */
function crm_leads_per_post(): array
{
    $st = db()->prepare("SELECT src_url FROM crm_leads WHERE workspace_id = ? AND source = 'comments' AND src_url IS NOT NULL");
    $st->execute([(int)ws('id')]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) { parse_str((string)parse_url($u, PHP_URL_QUERY), $q); if (!empty($q['post'])) $out[(string)$q['post']] = ($out[(string)$q['post']] ?? 0) + 1; }
    return $out;
}

/** سكربت زرار "ضيفه Lead" المشترك بين الرسائل والتعليقات */
function to_lead_script(): void
{
    echo '<script' . csp_nz() . '>window.TOLEAD = ' . json_encode(['url' => url('crm_leads'), 'csrf' => csrf_token(), 'added' => t('اتضاف للـ Leads ✓'), 'merged' => t('كان موجود، ربطناه بنفس العميل'), 'open' => t('افتح'), 'err' => t('حصل خطأ، جرب تاني')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . ';</script>'
        . '<script src="assets/to-lead.js?v=' . asset_v('assets/to-lead.js') . '"></script>';
}

/** أنواع التواصل في سجل العميل */
function crm_act_kinds(): array
{
    return ['call' => ['📞', t('مكالمة')], 'wa' => ['💬', t('واتساب')], 'email' => ['✉️', t('إيميل')], 'meet' => ['🤝', t('اجتماع')], 'note' => ['📝', t('ملاحظة')], 'stage' => ['➜', t('تغيير مرحلة')], 'task' => ['✅', t('مهمة')]];
}
function crm_act_add(int $leadId, string $kind, string $body = ''): void
{
    if (!isset(crm_act_kinds()[$kind])) return;
    db()->prepare('INSERT INTO crm_acts (workspace_id, lead_id, user_id, kind, body) VALUES (?, ?, ?, ?, ?)')
        ->execute([(int)ws('id'), $leadId, crm_uid() ?: null, $kind, note_fit(trim($body), 2000) ?: null]);
}
/** ضغطة ثانية أو طلب مكرر: الشخص نفسه سجّل الشيء نفسه للعميل نفسه قبل لحظات */
function crm_act_again(int $leadId, string $kind, string $body = ''): bool
{
    $body = note_fit(trim($body), 2000);
    $st = db()->prepare('SELECT 1 FROM crm_acts WHERE workspace_id = ? AND lead_id = ? AND user_id <=> ? AND kind = ? AND body <=> ? AND created_at > NOW() - INTERVAL ? SECOND LIMIT 1');
    $st->execute([(int)ws('id'), $leadId, crm_uid() ?: null, $kind, $body ?: null, $body !== '' ? 60 : 8]);
    return (bool)$st->fetchColumn();
}
/** انتقال بين مرحلتين: النص للقراءة، والمفتاحان للحساب */
function crm_act_stage(int $leadId, string $from, string $to): void
{
    $n = function (string $k) { return note_by(function () use ($k) { return crm_stages()[$k] ?? $k; }); }; $b = note_list([$n($from), ['ar' => ' ← ', 'en' => ' → '], $n($to)], '');
    try { db()->prepare("INSERT INTO crm_acts (workspace_id, lead_id, user_id, kind, body, st) VALUES (?, ?, ?, 'stage', ?, ?)")->execute([(int)ws('id'), $leadId, crm_uid() ?: null, $b, $from . '>' . $to]); }
    catch (PDOException $e) { if (strpos($e->getMessage(), '42S22') === false) throw $e; crm_act_add($leadId, 'stage', note_text($b)); } // العمود لم يُضف بعد (بين النشر وأول طلب)
}
function crm_acts(int $leadId): array
{
    $st = db()->prepare('SELECT a.id, a.kind, a.body, a.created_at, u.name AS who FROM crm_acts a LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND a.lead_id = ? ORDER BY a.id DESC LIMIT 100');
    $st->execute([(int)ws('id'), $leadId]);
    return array_map(function ($a) { if ($a['body'] !== null) $a['body'] = crm_act_tr((string)$a['body']); return $a; }, $st->fetchAll()); // بلغة القارئ
}
/** قوالب رسائل التواصل؛ {name} {company} {me} بتتبدل */
function crm_templates(): array
{
    $t = json_decode((string)setting('crm_tpl_' . (int)ws('id')), true);
    if (is_array($t) && $t) return $t;
    return [
        ['n' => t('أول تواصل'), 'b' => t('مرحبًا {name}، معك {me}. اطّلعت على عمل {company} وأرى أن لدينا ما قد يفيدكم. هل يناسبك أن نتحدث دقيقتين؟')],
        ['n' => t('متابعة'), 'b' => t('مرحبًا {name}، أتابع معك حديثنا السابق. هل ما زال الموضوع يهمك؟')],
        ['n' => t('عرض سعر'), 'b' => t('مرحبًا {name}، أرسلت إليك عرض السعر. إن كان لديك أي سؤال فأنا موجود.')],
    ];
}

function crm_lead(int $id): array
{
    $st = db()->prepare('SELECT * FROM crm_leads WHERE id = ? AND workspace_id = ?');
    $st->execute([$id, (int)ws('id')]);
    return $st->fetch() ?: [];
}

/** من يُنفَّذ العمل باسمه: صاحب رمز الربط أو رقم واتساب المربوط، وإلا فصاحب الجلسة */
function crm_uid(): int { return (int)($GLOBALS['__mcp_uid'] ?? 0) ?: (int)(current_user()['id'] ?? 0); }
/** بيانات كُشفت وحُفظت مؤقتًا: لا تُسلَّم إلا للشركة التي كشفتها */
/** المفتاح يتضمن الشركة: الشخص نفسه قد تكشفه شركتان */
function crm_hold_key(string $pid, int $wid = 0): string { return 'crm_hold_' . ($wid ?: (int)ws('id')) . '_' . mb_substr($pid, 0, 64); }
/** كشف محفوظ لصفحة لينكدإن: من مفاتيح هذه الشركة وحدها */
function crm_hold_by_slug(string $slug): array
{
    if ($slug === '') return []; $q = db()->prepare('SELECT value FROM settings WHERE name LIKE ? ORDER BY name LIMIT 2000'); $q->execute([addcslashes('crm_hold_' . (int)ws('id') . '_', '_%') . '%']);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $v) { $h = json_decode((string)$v, true); if (is_array($h) && ext_slug((string)($h['linkedin'] ?? '')) === $slug && ($own = crm_hold_get((string)($h['pid'] ?? '')))) return $own; }
    return [];
}
function crm_hold_get(string $pid): array
{
    if ($pid === '') return []; $q = db()->prepare('SELECT 1 FROM crm_reveals WHERE workspace_id = ? AND person_ext_id = ? LIMIT 1'); $q->execute([(int)ws('id'), mb_substr($pid, 0, 64)]);
    $h = $q->fetchColumn() ? json_decode((string)setting(crm_hold_key($pid), ''), true) : null; return is_array($h) ? $h : [];
}

/** يقدر يعدل الـ Lead ده؟ المدير الكل، والموظف بتوعه أو اللي من غير مسؤول */
function crm_can_edit(array $l): bool
{
    if (can('crm.manage')) return true;
    $uid = crm_uid();
    return can('crm.view') && ((int)$l['owner_id'] === $uid || (!$l['owner_id'] && !crm_free_hidden()));
}

/** رقم واتساب نضيف (أرقام بس) */
function crm_wa_digits(?string $p): string
{
    return preg_replace('/\D/', '', (string)$p);
}

/* ---------- Leads الإعلانات ← الـ Leads الموحدة ---------- */

/** مرحلة lead_meta (صفحة الإعلانات) ⇄ مرحلة الـ CRM */
function crm_stage_from_ad(string $s): string
{
    return ['new' => 'new', 'contacted' => 'contacted', 'qualified' => 'qualified', 'converted' => 'won', 'lost' => 'lost'][$s] ?? 'new';
}

function crm_stage_to_ad(string $s): string
{
    return ['new' => 'new', 'contacted' => 'contacted', 'qualified' => 'qualified', 'proposal' => 'qualified', 'won' => 'converted', 'lost' => 'lost'][$s] ?? 'new';
}

/** خانات فورم الإعلان → بيانات Lead. أسماء الخانات بتختلف من فورم لفورم فبندور بالكلمات */
function crm_ad_lead_map(array $l): array
{
    $f = [];
    foreach ((array)($l['fields'] ?? []) as $k => $v) {
        if (is_array($v)) $v = implode(', ', array_filter(array_map('strval', $v)));
        $f[mb_strtolower(trim((string)$k))] = trim((string)$v);
    }
    $pick = function (array $keys) use ($f) {
        foreach ($keys as $k) if (($f[$k] ?? '') !== '') return $f[$k];
        foreach ($f as $k => $v) foreach ($keys as $want) if ($v !== '' && strpos($k, $want) !== false) return $v;
        return '';
    };
    $name = $pick(['full_name', 'name', 'الاسم']);
    if ($name === '') $name = trim($pick(['first_name']) . ' ' . $pick(['last_name']));
    $email = $pick(['email', 'work_email', 'البريد']);
    $phone = $pick(['phone_number', 'phone', 'mobile', 'whatsapp', 'رقم']);
    $known = ['full_name', 'name', 'first_name', 'last_name', 'email', 'work_email', 'phone_number', 'phone', 'mobile', 'company_name', 'company', 'job_title', 'country'];
    $extra = [];
    foreach ($f as $k => $v) if ($v !== '' && !in_array($k, $known, true) && $v !== $email && $v !== $phone && $v !== $name) $extra[] = $k . ': ' . $v;
    $form = (string)($l['formName'] ?? $l['formId'] ?? '');
    return [
        'source' => 'ads', 'ext_id' => mb_substr('ad:' . (string)($l['id'] ?? $l['leadId'] ?? ''), 0, 64),
        'name' => $name !== '' ? $name : ($email ?: $phone ?: '-'), 'email' => $email, 'phone' => $phone,
        'company' => $pick(['company_name', 'company', 'الشركة']), 'title' => $pick(['job_title', 'title']), 'country' => $pick(['country']),
        'note' => trim(($form !== '' ? t('من فورم: %s', $form) . "\n" : '') . implode("\n", $extra)),
        'created_at' => !empty($l['createdTime']) && strtotime((string)$l['createdTime']) ? date('Y-m-d H:i:s', strtotime((string)$l['createdTime'])) : null,
    ];
}

/** يضيف leads الإعلانات للـ Leads الموحدة. يرجع [جديد, اتدمج, موجود قبل كده] */
function crm_import_ad_leads(array $leads): array
{
    $wid = (int)ws('id');
    $ids = [];
    foreach ($leads as $l) { $id = (string)($l['id'] ?? $l['leadId'] ?? ''); if ($id !== '') $ids['ad:' . $id] = $l; }
    if (!$ids) return [0, 0, 0];
    $have = [];
    $st = db()->prepare('SELECT ext_id FROM crm_leads WHERE workspace_id = ? AND ext_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $st->execute(array_merge([$wid], array_keys($ids)));
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $e) $have[$e] = 1;
    // مراحل اتحطت قبل كده من صفحة الإعلانات
    $meta = [];
    try {
        $raw = array_map(function ($k) { return substr($k, 3); }, array_keys($ids));
        $st = db()->prepare('SELECT lead_id, stage, deal_value, note FROM lead_meta WHERE workspace_id = ? AND lead_id IN (' . implode(',', array_fill(0, count($raw), '?')) . ')');
        $st->execute(array_merge([$wid], $raw));
        foreach ($st->fetchAll() as $r) $meta['ad:' . $r['lead_id']] = $r;
    } catch (Throwable $t) { /* قبل التحديث */ }
    $new = $merged = $old = 0;
    $setC = db()->prepare('UPDATE crm_leads SET ad_campaign = COALESCE(ad_campaign, ?) WHERE workspace_id = ? AND ext_id = ?');
    foreach ($ids as $ext => $l) {
        if (!empty($l['campaignId'])) $setC->execute([mb_substr((string)$l['campaignId'], 0, 64), $wid, $ext]); // #92 الحملة اللي جاب منها (حتى للقديم)
        if (isset($have[$ext])) { $old++; continue; }
        $d = crm_ad_lead_map($l);
        if ($d['email'] === '' && crm_norm_phone($d['phone'], $d['country']) === '') { $old++; continue; } // مفيش حاجة نتواصل بيها
        $r = crm_lead_upsert($d);
        if (!$r) continue;
        if (!empty($l['campaignId'])) db()->prepare('UPDATE crm_leads SET ad_campaign = COALESCE(ad_campaign, ?) WHERE id = ?')->execute([mb_substr((string)$l['campaignId'], 0, 64), (int)$r['id']]);
        if (!empty($r['merged'])) { $merged++; continue; }
        $new++;
        $m = $meta[$ext] ?? null;
        db()->prepare('UPDATE crm_leads SET created_at = COALESCE(?, created_at), stage = ?, deal_value = COALESCE(?, deal_value), note = ? WHERE id = ?')->execute([
            $d['created_at'], $m ? crm_stage_from_ad((string)$m['stage']) : 'new', $m['deal_value'] ?? null,
            trim($d['note'] . (!empty($m['note']) ? "\n" . $m['note'] : '')) ?: null, (int)$r['id']]);
    }
    return [$new, $merged, $old];
}

/** سحب كل leads الإعلانات (قراءة بس). بيقف أول ما يلاقي صفحة كلها متسحبة قبل كده */
function crm_sync_ads(Zernio $z, int $maxPages = 5): array
{
    $tot = [0, 0, 0];
    $add = function (array $r) use (&$tot) { foreach ($r as $i => $n) $tot[$i] += $n; return $r; };
    $fxd = getenv('UI_FIXTURES');
    if ($fxd && is_file($fxd . '/leads.json')) {
        $add(crm_import_ad_leads((array)(json_decode((string)file_get_contents($fxd . '/leads.json'), true)['leads'] ?? [])));
    } else {
        foreach (ads_connections($z) as $c) {
            $pf = (string)($c['platform'] ?? '');
            if (!in_array($pf, ['facebook', 'metaads', 'linkedin', 'linkedinads'], true)) continue;
            $isLi = strpos($pf, 'linkedin') === 0;
            $accs = [null];
            if ($isLi) {
                try { $accs = array_map(function ($a) { return (string)$a['id']; }, array_values(array_filter(ads_ad_accounts($z, $c['_id']), 'ads_account_usable'))); } catch (ZernioException $ex) { $accs = []; }
            }
            foreach ($accs as $acc) {
                $cur = null;
                for ($i = 0; $i < $maxPages; $i++) {
                    $r = ads_leads($z, ['accountId' => $c['_id'], 'adAccountId' => $acc, 'platform' => $isLi ? 'linkedin' : 'meta', 'limit' => 100, 'cursor' => $cur]);
                    $page = (array)($r['leads'] ?? []);
                    [$n, $m, $o] = $add(crm_import_ad_leads($page));
                    $cur = ($r['pagination']['hasMore'] ?? false) ? ($r['pagination']['cursor'] ?? null) : null;
                    if (!$cur || ($page && $n === 0)) break;
                }
            }
        }
    }
    save_setting('crm_ads_sync_' . (int)ws('id'), date('Y-m-d H:i:s'));
    return $tot;
}

/** تغيير المرحلة في الـ CRM يتنقل لصفحة الإعلانات كمان */
function crm_push_ad_stage(array $l): void
{
    if (strpos((string)$l['ext_id'], 'ad:') !== 0) return;
    try {
        db()->prepare('INSERT INTO lead_meta (workspace_id, lead_id, stage, deal_value, deal_cur, updated_by) VALUES (?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE stage = VALUES(stage), deal_cur = IF(deal_value <=> VALUES(deal_value), deal_cur, VALUES(deal_cur)), deal_value = VALUES(deal_value), updated_by = VALUES(updated_by)')
            ->execute([(int)$l['workspace_id'], substr((string)$l['ext_id'], 3), crm_stage_to_ad((string)$l['stage']), $l['deal_value'], $l['deal_value'] !== null && preg_match('/^[A-Z]{3}$/', $cu = strtoupper((string)setting('crm_currency_' . (int)$l['workspace_id'], ''))) ? $cu : null, (int)(current_user()['id'] ?? 0) ?: null]);
    } catch (Throwable $t) { /* الجدول مش موجود */ }
}

/* ---------- كود الدولة للأرقام ---------- */

/** اسم الدولة (عربي/إنجليزي/كود) → كود ISO. فاضي لو مش معروف */
function crm_country_code(?string $name): string
{
    static $map = null;
    $n = mb_strtolower(trim((string)$name));
    if ($n === '') return '';
    if ($map === null) {
        $map = [];
        foreach (countries() as $code => $c) {
            $map[mb_strtolower($code)] = $code;
            foreach (['ar', 'en'] as $k) if (!empty($c[$k])) $map[mb_strtolower($c[$k])] = $code;
        }
        $map += ['ksa' => 'SA', 'saudi' => 'SA', 'kingdom of saudi arabia' => 'SA', 'السعوديه' => 'SA', 'المملكة العربية السعودية' => 'SA',
            'united arab emirates' => 'AE', 'emirates' => 'AE', 'الامارات' => 'AE', 'uk' => 'GB', 'united kingdom' => 'GB', 'usa' => 'US', 'united states' => 'US',
            'جمهورية مصر العربية' => 'EG', 'مصر العربية' => 'EG'];
    }
    return $map[$n] ?? '';
}

/** الدولة الموحدة (كود ISO زي EG): من الاسم بأي لغة أو الكود، ولو مفيش فمن كود الاتصال في الرقم */
function crm_country_iso(?string $raw, ?string $phone = ''): string
{
    $c = crm_country_code($raw); if ($c !== '') return $c;
    $r = trim((string)$raw); if ($r !== '') { $n = mb_strtolower(preg_replace('/^(ال|the\s+)/u', '', $r)); foreach (countries() as $k => $x) foreach (['ar', 'en'] as $f) if ($n !== '' && mb_strtolower(preg_replace('/^(ال|the\s+)/u', '', (string)$x[$f])) === $n) return $k; }
    $d = preg_replace('/\D/', '', (string)$phone); if (strlen($d) < 8 || !(strpos((string)$phone, '+') !== false || strpos($d, '00') === 0 || strlen($d) >= 11)) return '';
    $d = ltrim(preg_replace('/^00/', '', $d), '+'); $best = ''; $bl = 0;
    foreach (countries() as $k => $x) { $dl = ltrim((string)($x['dial'] ?? ''), '+'); if ($dl !== '' && strlen($dl) > $bl && strpos($d, $dl) === 0) { $best = $k; $bl = strlen($dl); } }
    return $best;
}
/** اسم الدولة بلغة الواجهة + العلم، ولو مش معروفة بترجع زي ما هي */
function crm_country_label(?string $raw): string
{
    $c = crm_country_iso($raw); if ($c === '') return trim((string)$raw);
    $x = countries()[$c] ?? null; return $x ? trim(($x['flag'] ?? '') . ' ' . ($x[lang() === 'ar' ? 'ar' : 'en'] ?? $c)) : $c;
}
/** مرة واحدة لكل شركة: الدول القديمة المكتوبة بأي شكل تتحول للكود الموحد */
function crm_country_normalize(int $wid): void
{
    if (setting('crm_cc_norm_' . $wid, '') === '1') return;
    $st = db()->prepare("SELECT id, country, phone FROM crm_leads WHERE workspace_id = ? AND ((country IS NOT NULL AND country <> '') OR phone IS NOT NULL)"); $st->execute([$wid]);
    $up = db()->prepare('UPDATE crm_leads SET country = ? WHERE id = ?');
    foreach ($st->fetchAll() as $r) { $c = crm_country_iso((string)$r['country'], trim((string)$r['country']) === '' ? (string)$r['phone'] : ''); if ($c !== '' && $c !== $r['country']) $up->execute([$c, (int)$r['id']]); }
    save_setting('crm_cc_norm_' . $wid, '1');
}

/** يحوّل الرقم للصيغة الدولية (+كود). $iso = الدولة لو الرقم محلي */
function crm_intl_phone(string $raw, string $iso): string
{
    $raw = strtr(trim($raw), ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
    $plus = strpos(ltrim($raw), '+') === 0;
    $d = preg_replace('/\D/', '', $raw);
    if (strlen($d) < 6) return '';
    if ($plus) return '+' . $d;
    if (strpos($d, '00') === 0) return '+' . substr($d, 2);
    if ($d[0] === '0') $iso = crm_guess_country($d, $iso);
    $dial = ltrim((string)(countries()[$iso]['dial'] ?? ''), '+');
    if ($dial === '') return $d;
    // مكتوب بالكود من غير + (مثلاً 966501234567)
    if ($d[0] !== '0' && strpos($d, $dial) === 0 && strlen($d) - strlen($dial) >= 8) return '+' . $d;
    // رقم دولة تانية بالكود من غير + (11 رقم أو أكتر ومش بادئ بصفر). الصين أرقامها المحلية 11 رقم فمستثناة
    if ($d[0] !== '0' && strlen($d) >= 11 && $iso !== 'CN') {
        static $codes = null;
        if ($codes === null) { $codes = array_flip(array_map(function ($c) { return ltrim((string)$c['dial'], '+'); }, countries())); }
        for ($k = 3; $k >= 1; $k--) if (isset($codes[substr($d, 0, $k)]) && strlen($d) - $k >= 8) return '+' . $d;
    }
    // الصفر اللي في أول الرقم المحلي بيتشال (ماعدا إيطاليا وسان مارينو والفاتيكان)
    if ($d[0] === '0' && !in_array($iso, ['IT', 'SM', 'VA'], true)) $d = substr($d, 1);
    $full = $dial . $d;
    return strlen($full) >= 8 && strlen($full) <= 15 ? '+' . $full : $d;
}

/** يصلّح الأرقام المحلية المتخزنة قبل كده (مرة واحدة لكل رقم) */
function crm_fix_stored_phones(): int
{
    $wid = (int)ws('id');
    $st = db()->prepare("SELECT id, phone, country FROM crm_leads WHERE workspace_id = ? AND phone IS NOT NULL AND phone NOT LIKE '+%' LIMIT 500");
    $st->execute([$wid]);
    $n = 0;
    $up = db()->prepare('UPDATE crm_leads SET phone = ? WHERE id = ?');
    foreach ($st->fetchAll() as $r) {
        $p = crm_intl_phone((string)$r['phone'], crm_country_code($r['country']) ?: ws_country());
        if ($p !== '' && $p !== $r['phone'] && $p[0] === '+') { $up->execute([$p, (int)$r['id']]); $n++; }
    }
    return $n;
}

/** رقم محلي (بادئ بصفر) شكله مش شكل أرقام الدولة الافتراضية؟ نخمّن من شكل الموبايل.
    السعودية والإمارات نفس الشكل (05 و10 أرقام)، فلو مش الإمارات بنعتبره سعودي. */
function crm_guess_country(string $d, string $iso): string
{
    $mob = ['EG' => '/^01[0125]\d{8}$/', 'SA' => '/^05\d{8}$/', 'AE' => '/^05[024568]\d{7}$/', 'JO' => '/^07[789]\d{7}$/', 'MA' => '/^0[67]\d{8}$/'];
    if (!isset($mob[$iso]) || preg_match($mob[$iso], $d)) return $iso;
    foreach (['EG', 'SA', 'JO', 'MA'] as $c) if ($c !== $iso && preg_match($mob[$c], $d)) return $iso === 'AE' && $c === 'SA' ? 'AE' : $c;
    return $iso;
}


/** إضافة شركات بالدومين (بتشتغل مع أي خطة): بنحاول نكمّل بياناتها من Apollo، ولو مش متاح بنحفظها بالدومين بس */
function crm_add_domains(array $domains): array
{
    $wid = (int)ws('id');
    $prefs = crm_prefs();
    $batch = (int)$prefs['batch'] + 1;
    $added = 0; $dup = 0; $bad = [];
    foreach (array_slice($domains, 0, 25) as $d) {
        $d = strtolower(trim((string)$d));
        $d = preg_replace('#^(https?://)?(www\.)?#', '', $d);
        $d = preg_replace('#[/?\#].*$#', '', $d);
        if (!preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $d)) { if ($d !== '') $bad[] = $d; continue; }
        $o = [];
        try { $o = (array)(crm_api('/organizations/enrich', ['domain' => $d], null, 'GET')['organization'] ?? []); } catch (CrmException $e) { $o = []; }
        $ext = !empty($o['id']) ? (string)$o['id'] : 'dom:' . $d;
        $st = db()->prepare('SELECT id FROM crm_companies WHERE workspace_id = ? AND (ext_id = ? OR ext_id = ? OR domain = ?) LIMIT 1');
        $st->execute([$wid, $ext, 'dom:' . $d, $d]);
        if ($st->fetchColumn()) { $dup++; continue; }
        db()->prepare('INSERT INTO crm_companies (workspace_id, ext_id, name, domain, industry, employees, city, country, logo, linkedin, phone, first_batch, last_batch) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$wid, mb_substr($ext, 0, 64), mb_substr((string)($o['name'] ?? $d), 0, 255), $d, ($o['industry'] ?? '') ?: null,
                isset($o['estimated_num_employees']) ? (int)$o['estimated_num_employees'] : null, ($o['city'] ?? '') ?: null, ($o['country'] ?? '') ?: null,
                ($o['logo_url'] ?? '') ?: null, ($o['linkedin_url'] ?? '') ?: null, crm_org_phone($o) ?: null, $batch, $batch]);
        $added++;
    }
    if ($added) crm_save_prefs(['batch' => $batch]);
    return [$added, $dup, $bad];
}

/** بيانات كارت العميل للنافذة المشتركة (العملاء المستهدفين، الرسائل، أي صفحة) */
/** موعد المتابعة كما يُعرض: due لما مضى وقته، وnext_s نص قصير للموعد */
function crm_next_out(array $r): array
{
    $n = (string)($r['next_at'] ?? ''); if ($n === '') return ['next' => '', 'next_s' => '', 'due' => 0];
    $late = $n < date('Y-m-d H:i:s');
    return ['next' => fmt_date($n, 'd/m/Y H:i'), 'next_s' => $late ? t('متأخرة') : ($n <= crm_eod() ? t('اليوم، %s', fmt_date($n, 'H:i')) : fmt_date($n, 'd/m')), 'due' => $late ? 1 : 0];
}
function crm_lead_card(array $r, int $acts = 0): array
{
    static $src = null; if ($src === null) $src = crm_sources();
    $wa = $r['phone'] ? crm_wa_digits($r['phone']) : '';
    $j = ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'title' => (string)$r['title'], 'company' => (string)$r['company'], 'phone' => (string)$r['phone'], 'email' => (string)$r['email'], 'wa' => $wa, 'phones' => array_values(array_filter(array_merge([(string)$r['phone']], json_decode((string)($r['phones'] ?? ''), true) ?: []))), 'emails' => array_values(array_filter(array_merge([(string)$r['email']], json_decode((string)($r['emails'] ?? ''), true) ?: []))),
            'src' => ($src[$r['source']] ?? $r['source']), 'stage' => $r['stage'], 'pl' => (string)($r['pipeline'] ?? 'sales'), 'owner' => (int)$r['owner_id'], 'tags' => (string)$r['tags'], 'country' => crm_country_label((string)$r['country']), 'cc' => crm_country_iso((string)$r['country']),
            'added' => fmt_date($r['created_at'], 'd/m/Y'), 'last' => $r['last_contact_at'] ? fmt_date($r['last_contact_at'], 'd/m/Y') : '', 'next_note' => crm_note_tr((string)$r['next_note']), 'value' => (float)($r['deal_value'] ?? 0)] + crm_next_out($r);
    [$j['score'], $j['why']] = crm_score($r, $acts);
    return $j;
}

/** المهام والمتابعة حاجة واحدة: مهمة بميعاد بتقدّم المتابعة لو أقرب، وقفل/حذف المهمة اللي كانت هي المتابعة بيحسبها من الباقي */
function crm_sync_next_from_tasks(int $leadId, ?string $doneDue = null): void
{
    $l = crm_lead($leadId); if (!$l) return;
    $st = db()->prepare('SELECT title, due_at FROM crm_tasks WHERE lead_id = ? AND done_at IS NULL AND due_at IS NOT NULL ORDER BY due_at LIMIT 1'); $st->execute([$leadId]); $t = $st->fetch();
    $cur = $l['next_at'] ? (string)$l['next_at'] : null;
    if ($doneDue !== null && $cur === $doneDue) $cur = null; // المهمة اللي اتقفلت كانت هي المتابعة
    if ($t && ($cur === null || $t['due_at'] < $cur)) db()->prepare('UPDATE crm_leads SET next_at = ?, next_note = ? WHERE id = ?')->execute([$t['due_at'], mb_substr(crm_typed((string)$t['title']), 0, 255), $leadId]);
    elseif ($cur === null && $l['next_at']) db()->prepare('UPDATE crm_leads SET next_at = NULL, next_note = NULL WHERE id = ?')->execute([$leadId]);
}

/** توحيد الكتابة العربية للبحث: أ/إ/آ=ا، ة=ه، ى=ي، ؤ=و، ئ=ي، وشيل التشكيل والتطويل */
function crm_ar_norm(string $s): string
{
    $s = preg_replace('/[\x{064B}-\x{065F}\x{0640}]/u', '', $s);
    return strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);
}

/* ---------- Apollo: نتائج السلاسل ترجع للعملاء (ردود، فتح، نقر، ارتداد، إلغاء اشتراك) - بدون كريديت ---------- */
function crm_reply_classes(): array
{
    return ['willing_to_meet' => t('مستعد للاجتماع'), 'follow_up_question' => t('سؤال متابعة'), 'person_referral' => t('أحالنا لشخص آخر'), 'out_of_office' => t('خارج المكتب'),
        'already_left_company_or_not_right_person' => t('ليس الشخص المناسب'), 'not_interested' => t('غير مهتم'), 'unsubscribe' => t('طلب إلغاء الاشتراك'), 'none_of_the_above' => t('رد آخر')];
}
/** يسحب رسائل السلاسل المكتملة في آخر 3 أيام ويحوّلها لنشاط عند العميل. بيرجع عدد الأحداث الجديدة. */
function crm_seq_sync(bool $force = false): array
{
    $wid = (int)ws('id'); $out = ['events' => 0, 'replies' => 0, 'error' => ''];
    if (!crm_has_key()) return $out;
    $kAt = 'crm_seqsync_at_' . $wid;
    if (!$force && (int)setting($kAt, '0') > time() - 3600) return $out;
    save_setting($kAt, (string)time());
    $seen = json_decode((string)setting('crm_seqsync_seen_' . $wid, '[]'), true) ?: [];
    $seenSet = array_flip($seen); $new = [];
    $range = ['emailer_message_date_range_mode' => 'completed_at', 'emailer_message_date_range[min]' => gmdate('Y-m-d', time() - 3 * 86400), 'emailer_message_date_range[max]' => gmdate('Y-m-d', time() + 86400), 'per_page' => 100];
    $lead = function (string $email) use ($wid) {
        static $c = []; $e = strtolower(trim($email)); if ($e === '') return null;
        if (!array_key_exists($e, $c)) { $st = db()->prepare('SELECT * FROM crm_leads WHERE workspace_id = ? AND LOWER(email) = ? LIMIT 1'); $st->execute([$wid, $e]); $c[$e] = $st->fetch() ?: null; }
        return $c[$e];
    };
    $cls = crm_reply_classes();
    try {
        // 1) كل الرسائل المكتملة: ردود وارتداد
        foreach ([null, 'opened', 'clicked'] as $stat) {
            for ($pg = 1; $pg <= 5; $pg++) {
                $q = $range + ['page' => $pg]; if ($stat) $q['emailer_message_stats[]'] = $stat;
                $j = crm_api('/emailer_messages/search', $q, null, 'GET');
                $ms = (array)($j['emailer_messages'] ?? []);
                foreach ($ms as $m) {
                    $id = (string)($m['id'] ?? ''); $l = $lead((string)($m['to_email'] ?? '')); if ($id === '' || !$l) continue;
                    $subj = mb_substr((string)($m['subject'] ?? ''), 0, 120); $camp = (string)($m['campaign_name'] ?? '');
                    $ev = [];
                    if ($stat === 'opened') $ev[] = ['o', ['👁 ', note('فتح إيميل السلسلة «%s»', note_raw($subj))]];
                    elseif ($stat === 'clicked') $ev[] = ['c', ['🔗 ', note('ضغط رابطًا في إيميل السلسلة «%s»', note_raw($subj))]];
                    else {
                        if (!empty($m['bounce'])) $ev[] = ['b', ['⚠ ', note('ارتدّ إيميل السلسلة «%s»: العنوان غير صالح.', note_raw($subj))]];
                        if (!empty($m['replied'])) { $rc = (string)($m['reply_class'] ?? ''); $ev[] = ['r', array_merge(['↩ ', note('ردّ على إيميل السلسلة «%s»', note_raw($subj))], $rc !== '' && isset($cls[$rc]) ? [' · ', note_by(function () use ($rc) { return crm_reply_classes()[$rc]; })] : []), $rc]; }
                    }
                    foreach ($ev as $e) {
                        $key = $e[0] . ':' . $id; if (isset($seenSet[$key])) continue; $seenSet[$key] = 1; $new[] = $key;
                        crm_act_add((int)$l['id'], 'email', note_list(array_merge($e[1], $camp !== '' ? [' (' . $camp . ')'] : []), ''));
                        $out['events']++;
                        if ($e[0] === 'b') db()->prepare("UPDATE crm_leads SET email_status = 'bounced' WHERE id = ?")->execute([(int)$l['id']]);
                        if ($e[0] === 'r') {
                            $out['replies']++; $rc = $e[2] ?? '';
                            if ($rc === 'unsubscribe') db()->prepare('UPDATE crm_leads SET unsub = 1 WHERE id = ?')->execute([(int)$l['id']]);
                            if (in_array($rc, ['willing_to_meet', 'follow_up_question', 'person_referral', ''], true)) {
                                db()->prepare("UPDATE crm_leads SET next_at = IF(next_at IS NULL OR next_at > NOW(), NOW(), next_at), next_note = ?, last_contact_at = NOW() WHERE id = ?")->execute([note('ردّ على السلسلة: تابِع الآن'), (int)$l['id']]);
                                crm_notify($l['owner_id'] ? (int)$l['owner_id'] : null, (int)$l['id'], 'reply', ['%s ردّ على سلسلة Apollo: %s', (string)$l['name'], isset($cls[$rc]) ? note_by(function () use ($rc) { return crm_reply_classes()[$rc]; }) : note('رد جديد')]);
                            }
                        }
                    }
                }
                if (count($ms) < 100) break;
            }
        }
    } catch (CrmException $ex) { $out['error'] = $ex->getMessage(); }
    catch (Throwable $ex) { error_log('crm_seq_sync: ' . $ex->getMessage()); $out['error'] = t('تعذّرت المزامنة الآن. ستُعاد المحاولة تلقائيًا.'); }
    $seen = array_slice(array_merge($seen, $new), -4000);
    save_setting('crm_seqsync_seen_' . $wid, json_encode($seen));
    save_setting('crm_seqsync_last_' . $wid, json_encode(['at' => time(), 'events' => $out['events'], 'replies' => $out['replies'], 'error' => $out['error']], JSON_UNESCAPED_UNICODE));
    return $out;
}

/* ---------- Apollo: إشارات الشراء لشركة العميل (وظائف مفتوحة + أخبار) - بطلب من المستخدم، تُحفظ 7 أيام ---------- */
function crm_lead_domain(array $l): string
{
    $free = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'live.com', 'icloud.com', 'aol.com', 'msn.com', 'proton.me', 'protonmail.com', 'yandex.com', 'mail.ru', 'gmx.com', 'me.com'];
    $e = strtolower(trim((string)($l['email'] ?? '')));
    if (($p = strrpos($e, '@')) !== false) { $d = substr($e, $p + 1); if ($d !== '' && !in_array($d, $free, true)) return $d; }
    $u = (string)($l['src_url'] ?? ''); $h = strtolower((string)parse_url($u, PHP_URL_HOST));
    $h = preg_replace('/^www\./', '', $h);
    if ($h !== '' && !preg_match('/(facebook|instagram|linkedin|tiktok|twitter|x|youtube|google|wa)\.(com|me)$/', $h)) return $h;
    return '';
}
// أخبار جوجل (RSS مجاني بلا مفتاح): أحدث الأخبار عن الشركة خلال 6 أشهر
function crm_gnews(string $q, string $lang = 'ar'): array
{
    $hl = $lang === 'ar' ? 'hl=ar&gl=SA&ceid=SA:ar' : 'hl=en-US&gl=US&ceid=US:en';
    $ch = net_curl_init('https://news.google.com/rss/search?q=' . rawurlencode($q . ' when:180d') . '&' . $hl);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 12, CURLOPT_USERAGENT => 'Mozilla/5.0']);
    $x = (string)curl_exec($ch); curl_close($ch);
    if ($x === '' || !($xml = @simplexml_load_string($x))) return [];
    $out = [];
    foreach ($xml->channel->item ?? [] as $it) {
        $t = trim((string)$it->title); $src = trim((string)$it->source);
        if ($src !== '' && str_ends_with($t, ' - ' . $src)) $t = mb_substr($t, 0, -mb_strlen(' - ' . $src));
        $out[] = ['title' => mb_substr($t, 0, 200), 'url' => (string)$it->link, 'at' => date('Y-m-d', strtotime((string)$it->pubDate) ?: time()), 'cats' => $src !== '' ? [$src] : [], 'snip' => '', 'src' => 'google'];
        if (count($out) >= 8) break;
    }
    return $out;
}

function crm_signals(array $l, bool $fetch): array
{
    $wid = (int)ws('id'); $dom = crm_lead_domain($l); $name = trim((string)($l['company'] ?? ''));
    if ($dom === '' && $name === '') return ['ok' => false, 'error' => t('لا يوجد نطاق شركة لهذا العميل. أضف بريد عمل أو موقع الشركة.')];
    $k = 'crm_sig_' . $wid . '_' . md5($dom !== '' ? $dom : $name);
    $c = json_decode((string)setting($k, ''), true);
    if (is_array($c) && ($c['at'] ?? 0) > time() - 7 * 86400 && empty($_POST['fetch'])) return ['ok' => true, 'domain' => $dom ?: $name, 'data' => $c];
    if (!$fetch) return ['ok' => true, 'domain' => $dom ?: $name, 'data' => null];
    $org = ['name' => $name, 'industry' => '', 'emp' => 0, 'founded' => 0, 'funding' => '', 'tech' => []]; $jobs = []; $news = []; $miss = [];
    // 1) Apollo (لو مربوط): بيانات الشركة + الوظائف + الأخبار، وكل جزء يفشل لوحده
    if ($dom !== '' && crm_has_key()) {
        try {
            $o = (array)(crm_api('/organizations/enrich', ['domain' => $dom], null, 'GET')['organization'] ?? []);
            if (!empty($o['id'])) {
                $org = ['name' => (string)($o['name'] ?? $name), 'industry' => (string)($o['industry'] ?? ''), 'emp' => (int)($o['estimated_num_employees'] ?? 0), 'founded' => (int)($o['founded_year'] ?? 0),
                    'funding' => trim((string)($o['latest_funding_stage'] ?? '') . ' ' . (string)($o['total_funding_printed'] ?? '')), 'tech' => array_slice(array_map('strval', (array)($o['technology_names'] ?? [])), 0, 12)];
                try { foreach (array_slice((array)(crm_api('/organizations/' . rawurlencode((string)$o['id']) . '/job_postings', ['per_page' => 10], null, 'GET')['organization_job_postings'] ?? []), 0, 10) as $j)
                    $jobs[] = ['title' => mb_substr((string)($j['title'] ?? ''), 0, 140), 'url' => preg_match('~^https?://~', (string)($j['url'] ?? '')) ? (string)$j['url'] : '', 'city' => trim((string)($j['city'] ?? '') . ' ' . (string)($j['country'] ?? '')), 'at' => substr((string)($j['posted_at'] ?? $j['last_seen_at'] ?? ''), 0, 10)];
                } catch (CrmException $e1) { $miss[] = 'jobs'; }
                try { foreach (array_slice((array)(crm_api('/news_articles/search?' . http_build_query(['organization_ids' => [(string)$o['id']], 'published_at' => ['min' => date('Y-m-d', time() - 180 * 86400)], 'per_page' => 10]), [])['news_articles'] ?? []), 0, 10) as $n)
                    $news[] = ['title' => mb_substr((string)($n['title'] ?? ''), 0, 200), 'url' => preg_match('~^https?://~', (string)($n['url'] ?? '')) ? (string)$n['url'] : '', 'at' => substr((string)($n['published_at'] ?? ''), 0, 10), 'cats' => array_slice(array_map('strval', (array)($n['event_categories'] ?? [])), 0, 3), 'snip' => mb_substr((string)($n['snippet'] ?? ''), 0, 240)];
                } catch (CrmException $e2) { $miss[] = 'news'; }
            } else $miss[] = 'apollo';
        } catch (CrmException $ex) { $miss[] = 'apollo'; }
    }
    // 2) جوجل نيوز مجانًا: أخبار الشركة + أخبار التوظيف/التوسع
    $nm = trim(preg_replace('~\s+~u', ' ', preg_replace('~\(.*?\)|\b(ltd|llc|inc|plc|co|corp|company|limited|group)\b\.?|شركة|المحدودة|ذ\.?م\.?م~iu', ' ', $org['name'])), ' ,.-');
    $q = $nm !== '' ? '"' . $nm . '"' : $dom;
    $seen = array_flip(array_map(fn($n) => mb_strtolower($n['title']), $news));
    foreach (array_merge(crm_gnews($q, 'ar'), crm_gnews($q, 'en')) as $n) { $kk = mb_strtolower($n['title']); if (isset($seen[$kk])) continue; $seen[$kk] = 1; $news[] = $n; }
    foreach (array_merge(crm_gnews($q . ' (توظيف OR وظائف OR توسعة OR عقد)', 'ar'), crm_gnews($q . ' (hiring OR expansion OR contract OR awarded)', 'en')) as $n) { $kk = mb_strtolower($n['title']); if (isset($seen[$kk])) continue; $seen[$kk] = 1; $jobs[] = ['title' => $n['title'], 'url' => $n['url'], 'city' => $n['cats'][0] ?? '', 'at' => $n['at']]; }
    usort($news, fn($a, $b) => strcmp($b['at'], $a['at'])); $news = array_slice($news, 0, 12); $jobs = array_slice($jobs, 0, 12);
    $data = ['at' => time(), 'org' => $org, 'jobs' => $jobs, 'news' => $news, 'miss' => $miss];
    save_setting($k, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    log_activity('crm.signals', $l['id'] . ' ' . ($dom ?: $name));
    if ($jobs || $news) crm_act_add((int)$l['id'], 'note', note_list(['📡 ', note('إشارات شراء: %s إشارة توسع، %s خبرًا حديثًا', count($jobs), count($news))], ''));
    return ['ok' => true, 'domain' => $dom ?: $name, 'data' => $data];
}

// نصوص متخزّنة بالعربي وقت الإنشاء (زي ملاحظة المنافسة) — تتعرض بلغة المستخدم الحالية
function crm_note_tr($s) {
    if (note_dec($s) !== null) return note_text($s);
    if (strpos($s, 'Offers deadline ') === 0) return t('آخر موعد لتقديم العروض %s', substr($s, 16)); // حُفظت والواجهة إنجليزية
    foreach (['آخر موعد لتقديم العروض %s'] as $k) { $p = str_replace('%s', '', $k); if (strpos($s, $p) === 0) return t($k, substr($s, strlen($p))); }
    return $s;
}
