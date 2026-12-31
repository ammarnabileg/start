<?php
/**
 * حماية إرسال واتساب: ملكية العنصر، من ألغى الاشتراك، ومنع الإرسال المكرر.
 * كل صفحات واتساب الجماعية تمر من هنا قبل أي إرسال مدفوع.
 */

const WA_MAX_VARS = 10;

/** قراءة طازجة تتجاهل النسخة المحفوظة (الحالة والعدد قبل الإرسال لا يؤخذان من نسخة قديمة) */
function wa_fresh(callable $fn)
{
    $was = Zernio::$noCache; Zernio::$noCache = true; $n0 = Zernio::$staleN;
    try {
        $r = $fn();
        if (Zernio::$staleN > $n0) throw new ZernioException(t('تعذّرت قراءة أحدث حالة من واتساب. لم يُرسل شيء؛ أعد المحاولة بعد دقيقة.'), 503);
        return $r;
    } finally { Zernio::$noCache = $was; }
}

function wa_id($v): string { return is_array($v) ? (string)($v['_id'] ?? $v['id'] ?? '') : (string)$v; }
/** قائمة بفاصلة لغة الواجهة */
function wa_join(array $a): string { return implode(lang() === 'en' ? ', ' : '، ', $a); }
/** بصمة جهة الاتصال كما عُرضت، لكشف تعديل زميل قبل الحفظ */
function wa_contact_rev(array $c): string { return md5(json_encode([(string)($c['name'] ?? ''), (string)($c['email'] ?? ''), (string)($c['company'] ?? ''), (string)($c['notes'] ?? ''), array_values((array)($c['tags'] ?? [])), !empty($c['isSubscribed'])])); }
function wa_digits(string $s): string { return preg_replace('/\D/', '', $s); }
function wa_valid_id(string $id): bool { return (bool)preg_match('/^[A-Za-z0-9_\-]{6,64}$/', $id); }

/** هل العنصر (حملة، سلسلة، جهة اتصال) تابع للشركة الحالية ولرقم مسموح لهذا العضو؟ */
function wa_owned(array $o, array $accounts): bool
{
    if (!$o) return false;
    $prof = array_map(function ($c) { return (string)($c['settings']['profile_id'] ?? ''); }, array_values(connections('zernio')));
    $known = $prof && !in_array('', $prof, true); $p = wa_id($o['profileId'] ?? '');
    if ($known && $p !== '' && !in_array($p, $prof, true)) return false;
    $a = wa_id($o['accountId'] ?? ''); $al = acc_allowed();
    if ($al !== null) return $a === '' || in_array($a, $al, true);
    if ($a === '' || ($p !== '' && $known)) return true;
    // لا بروفايل يؤكد الملكية: نقبل أرقام الشركة نفسها، أو جهات القنوات الأخرى (إنستغرام وغيره) التي لا تظهر في قائمة واتساب
    return in_array($a, array_map(function ($x) { return (string)($x['_id'] ?? ''); }, $accounts), true) || !in_array((string)($o['platform'] ?? 'whatsapp'), ['whatsapp', ''], true);
}

/** يوقف الطلب إن كان العنصر لا يخص الشركة أو رقمًا غير مسموح */
function wa_must_own(array $o, array $accounts): array
{
    if (!wa_owned($o, $accounts)) throw new ZernioException(t('العنصر غير موجود، أو يخص رقم واتساب غير متاح لك.'), 404);
    return $o;
}

/** كل الصفحات حتى الحد: ['rows' => [], 'complete' => bool, 'total' => int, 'first' => رد الصفحة الأولى]. $warm(قائمة skip) يجلب بقية الصفحات معًا بعد معرفة العدد */
function wa_pages(callable $page, string $key, int $max = 1000, int $limit = 200, ?callable $warm = null): array
{
    $rows = []; $total = 0; $complete = false; $first = [];
    for ($skip = 0; count($rows) < $max; $skip += $limit) {
        $r = $page($limit, $skip); $new = 0; $got = (array)($r[$key] ?? []);
        if (!$skip) { $first = $r; $end = min($max, (int)($r['pagination']['total'] ?? 0)); if ($warm && $end > 2 * $limit) try { $warm(range($limit, $end - 1, $limit)); } catch (Throwable $e) {} }
        foreach ($got as $x) { $k = wa_id($x) ?: md5(json_encode($x)); if (isset($rows[$k])) continue; $rows[$k] = $x; $new++; }
        $total = max($total, (int)($r['pagination']['total'] ?? 0));
        $more = array_key_exists('hasMore', (array)($r['pagination'] ?? [])) ? !empty($r['pagination']['hasMore']) : ($total ? count($rows) < $total : count($got) >= $limit);
        if (!$more) { $complete = true; break; }
        if (!$new) break; // الخدمة أعادت الصفحة نفسها: لا نعدّها قراءة كاملة
    }
    return ['rows' => array_values($rows), 'complete' => $complete, 'total' => max($total, count($rows)), 'first' => $first];
}

function wa_contacts_all(Zernio $z, array $f, int $max = 1000): array
{
    return wa_pages(function ($l, $s) use ($z, $f) { return wa_contacts($z, $f + ['limit' => $l, 'skip' => $s]); }, 'contacts', $max, 200, function (array $sk) use ($z, $f) { $z->prefetch(array_map(function ($s) use ($f) { return ['/v1/contacts', $f + ['limit' => 200, 'skip' => $s, 'profileId' => zernio_profile()]]; }, $sk)); });
}

/* ---------- من ألغى الاشتراك: سجل دائم يبقى بعد حذف جهة الاتصال ---------- */
function wa_opt_key(string $phone): string { $d = wa_digits($phone); return strlen($d) >= 7 ? substr(hash('sha256', 'wa|' . (int)ws('id') . '|' . $d), 0, 24) : ''; }
function wa_optouts(): array { return json_decode((string)setting('wa_optout_' . (int)ws('id'), ''), true) ?: []; }
function wa_opted_out(string $phone, ?array $list = null): bool { $k = wa_opt_key($phone); return $k !== '' && isset(($list ?? wa_optouts())[$k]); }
function wa_optout_set(string $phone, bool $out): void
{
    $k = wa_opt_key($phone); if ($k === '') return;
    if ($out === wa_opted_out($phone)) return;
    setting_json_edit('wa_optout_' . (int)ws('id'), function (array $m) use ($k, $out) { if ($out) $m[$k] = time(); else unset($m[$k]); return $m; });
}
function wa_contact_phone(array $c): string { return (string)($c['platformIdentifier'] ?? '') !== '' ? (string)$c['platformIdentifier'] : (string)($c['displayIdentifier'] ?? ''); }
/** هل يجوز إرسال رسالة لهذه الجهة؟ */
function wa_can_message(array $c, ?array $outs = null): bool
{
    return !empty($c['isSubscribed']) && empty($c['isBlocked']) && !wa_opted_out(wa_contact_phone($c), $outs);
}

/** رقم جهة اتصال بالصيغة الدولية، أو '' إن لم يكن مؤكدًا (الرقم الناقص يصل إلى شخص آخر) */
function wa_phone(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '' || preg_match('/\d[.,]?\d*\s*e\s*\+?\d+/i', $raw)) return ''; // 9.66E+11 من Excel: الأرقام الأخيرة ضاعت
    $p = function_exists('crm_norm_phone') ? crm_norm_phone($raw) : ph_e164($raw);
    return preg_match('/^\+[1-9]\d{7,14}$/', $p) ? $p : '';
}

/* ---------- منع التكرار ---------- */
/** رمز يُستخدم مرة واحدة: الضغط المزدوج أو تحديث الصفحة لا يكرر العملية */
function wa_once_field(): string
{
    $n = bin2hex(random_bytes(8)); $_SESSION['wa_once'] = array_slice((array)($_SESSION['wa_once'] ?? []), -40, null, true) + [$n => 1];
    return '<input type="hidden" name="once" value="' . $n . '">';
}
function wa_once_take(): bool
{
    $n = (string)($_POST['once'] ?? ''); if ($n === '' || empty($_SESSION['wa_once'][$n])) return false;
    unset($_SESSION['wa_once'][$n]); return true;
}
/** حجز إرسال حملة: محاولة واحدة فقط، ولو من شخصين في اللحظة نفسها */
function wa_send_claim(string $id): bool
{
    $ok = false;
    setting_json_edit('wa_sending_' . (int)ws('id'), function (array $m) use ($id, &$ok) {
        $m = array_filter($m, function ($t, $k) { return (int)$t > time() - (strncmp((string)$k, 'seq:', 4) === 0 ? 180 : 900); }, ARRAY_FILTER_USE_BOTH);
        if (!isset($m[$id])) { $m[$id] = time(); $ok = true; }
        return $m;
    });
    return $ok;
}
function wa_send_release(string $id): void
{
    setting_json_edit('wa_sending_' . (int)ws('id'), function (array $m) use ($id) { unset($m[$id]); return $m; });
}
/** رفض صريح من الخدمة (لم يُنفَّذ شيء) بخلاف انقطاع الاتصال الذي لا نعرف نتيجته */
function wa_definite_fail(ZernioException $ex): bool { return $ex->status >= 400 && $ex->status < 500 && $ex->status !== 408; }

/* ---------- القوالب ---------- */
function wa_find_template(array $templates, string $name, string $lang): ?array
{
    foreach ($templates as $x) if (($x['name'] ?? '') === $name && ($x['language'] ?? '') === $lang && strtoupper((string)($x['status'] ?? '')) === 'APPROVED') return $x;
    return null;
}
/** أجزاء في القالب لا تملؤها هذه الصفحة: ننبّه قبل الدفع */
function wa_template_warning(array $x): string
{
    $h = wa_component($x, 'header'); $w = [];
    if ($h && !in_array(strtolower((string)($h['format'] ?? 'text')), ['text', ''], true)) $w[] = t('رأس القالب ملف وسائط.');
    if ($h && wa_vars_in((string)($h['text'] ?? ''))) $w[] = t('رأس القالب فيه متغير.');
    foreach ((array)(wa_component($x, 'buttons')['buttons'] ?? []) as $b) if (strpos((string)($b['url'] ?? ''), '{{') !== false) { $w[] = t('في القالب زر برابط متغير.'); break; }
    if (strtoupper((string)($x['category'] ?? '')) === 'AUTHENTICATION') $w[] = t('قالب التحقق مخصص لرموز الدخول.');
    return $w ? implode(' ', $w) . ' ' . t('جرّبه على رقمك أولًا، فقد يرفضه واتساب.') : '';
}
/** ربط المتغيرات يجب أن يغطي كل متغيرات القالب، وإلا وصلت الرسالة ناقصة أو رُفضت */
function wa_map_error(array $tpl, array $map): string
{
    $need = wa_template_var_keys($tpl);
    if (count($need) > WA_MAX_VARS) return t('القالب «%s» فيه أكثر من %s متغيرات، وهذا غير مدعوم هنا.', (string)$tpl['name'], WA_MAX_VARS);
    foreach ($need as $k) {
        if (!isset($map[$k])) return t('المتغير %s في القالب «%s» بلا قيمة. اختر القالب مرة أخرى واملأ كل المتغيرات.', '{{' . $k . '}}', (string)$tpl['name']);
        if ($map[$k]['field'] === 'custom' && trim((string)$map[$k]['customValue']) === '') return t('اكتب قيمة ثابتة للمتغير %s، أو اختر حقلًا آخر.', '{{' . $k . '}}');
        if ($map[$k]['field'] === 'custom' && preg_match('/[\r\n\t]| {5,}/', (string)$map[$k]['customValue'])) return t('قيمة المتغير %s لا تقبل أسطرًا جديدة.', '{{' . $k . '}}');
    }
    return '';
}
/** عدد الجهات التي ينقصها حقل مستخدم في الرسالة */
function wa_missing_fields(array $contacts, array $map): int
{
    $f = array_unique(array_filter(array_column($map, 'field'), function ($x) { return in_array($x, ['name', 'email', 'company'], true); }));
    return count(array_filter($contacts, function ($c) use ($f) { foreach ($f as $k) if (trim((string)($c[$k] ?? '')) === '') return true; return false; }));
}

/** فحص أخير قبل الإرسال المدفوع. يرجع سبب المنع أو '' */
function wa_broadcast_block(Zernio $z, array $b, ?int &$fix = null): string
{
    $fix = 0; // عدد من يمكن استبعادهم بنسخة جديدة من المسودة
    if (defined('DEMO_MODE') && DEMO_MODE) return '';
    $acc = wa_id($b['accountId'] ?? ''); $tn = (string)($b['template']['name'] ?? ''); $tl = (string)($b['template']['language'] ?? '');
    if ($acc !== '' && $tn !== '' && !wa_find_template(wa_fresh(function () use ($z, $acc) { return wa_templates($z, $acc, 'APPROVED'); }), $tn, $tl)) return t('القالب «%s» لم يعد مقبولًا لدى Meta، فلن تصل الرسالة. أنشئ حملة بقالب آخر.', $tn);
    $p = wa_broadcast_people($z, $b); $fix = $p['bad'] + $p['dup'];
    if ($p['bad'] === 1) return t('لم يُرسل شيء: في المسودة شخص واحد ألغى الاشتراك أو حُظر.');
    if ($p['dup'] === 1 && !$p['bad']) return t('لم يُرسل شيء: في المسودة رقم واحد مكرر، وستصل الرسالة إلى صاحبه مرتين.');
    if ($p['bad']) return t('لم يُرسل شيء: في المسودة %s ممن ألغوا الاشتراك أو حُظروا.', $p['bad']);
    if ($p['dup']) return t('لم يُرسل شيء: في المسودة %s رقم مكرر، وستصل الرسالة إلى صاحبه مرتين.', $p['dup']);
    if (!$p['sure'] && $p['risk']) return t('تعذّر التأكد من أن القائمة كلها خالية ممن ألغوا الاشتراك بعد إنشاء المسودة. احذفها وأنشئ حملة جديدة ثم أرسلها مباشرة.');
    return '';
}

/* ---------- واجهة مشتركة ---------- */
function wa_state_box(string $icon, string $title, string $text, string $actions = ''): void
{
    echo '<div class="card ds-state"><div class="ds-state-ico">' . ui_icon($icon, 'w-7 h-7') . '</div><div class="ds-state-title">' . e($title) . '</div><div class="ds-state-text">' . e($text) . '</div>' . ($actions !== '' ? '<div class="ds-state-actions">' . $actions . '</div>' : '') . '</div>';
}
function wa_error_state(string $msg, string $retry): void
{
    // رقم التجربة لا يملك جهات اتصال، فترد الخدمة بأن الحساب غير موجود: ليس عطلًا
    if (strpos($msg, '(404)') !== false && in_array((string)($_SESSION['wa_account'] ?? ''), $GLOBALS['wa_sbx'] ?? [], true)) {
        $go = can('accounts.view');
        wa_state_box('chat', t('لا يوجد رقم واتساب أعمال مربوط'), t('الرقم المختار رقم تجربة، ولا تتوفر له هذه البيانات.') . ' ' . ($go ? t('اربط رقم واتساب من صفحة الحسابات لتبدأ.') : t('اطلب من مالك الشركة ربط رقم واتساب أو إتاحته لك.')), $go ? '<a class="btn-primary" href="' . e(url('accounts')) . '">' . e(t('ربط رقم واتساب')) . '</a>' : '');
        return;
    }
    echo '<div class="ds-state ds-state--error" role="alert"><div class="ds-state-ico">' . ui_icon('alert', 'w-7 h-7') . '</div><div class="ds-state-title">' . e(t('تعذّر تحميل البيانات')) . '</div><div class="ds-state-text">' . e($msg) . '</div><div class="ds-state-actions"><a class="btn-ghost" href="' . e($retry) . '">' . e(t('إعادة المحاولة')) . '</a></div></div>';
}
function wa_back(string $href, string $label): string
{
    return '<a href="' . e($href) . '" class="link text-sm inline-flex items-center gap-1 min-h-[44px]"><svg class="w-4 h-4 rtl:rotate-180" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 18l-6-6 6-6"/></svg>' . e($label) . '</a>';
}
function wa_kpis(array $items): string
{
    $h = '<div class="ui-kpis">'; foreach ($items as [$n, $l]) $h .= '<div class="ui-kpi"><b dir="ltr" class="text-start">' . e((string)$n) . '</b><span>' . e($l) . '</span></div>'; return $h . '</div>';
}
