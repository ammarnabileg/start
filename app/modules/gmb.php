<?php
/**
 * جوجل بيزنس (Google Business Profile): التقييمات، بيانات الفرع، الصور، الخدمات، المنيو، روابط الحجز، والتحقق.
 * كل الدوال بتاخد Zernio $z وبتنادي $z->request مباشرة.
 */

/** خطأ في مدخلات المستخدم: نصه يُعرض كما هو (بعكس أخطاء الخدمة) */
class GmbInputException extends RuntimeException
{
    public $row = null; // رقم السطر الذي فيه الخطأ، من الصفر
    public $field = null; // اسم الحقل في النموذج: تظهر الرسالة بجانبه
    public static function on(string $m, string $field): self { $e = new self($m); $e->field = $field; return $e; }
    public static function at(string $m, int $row): self { $e = new self($m); $e->row = $row; return $e; }
}

/** رسالة خطأ من Google للمستخدم. رفض البيانات يعرض ملاحظة الخدمة لأنها تحدد الحقل */
function gmb_err(Throwable $ex, bool $write = false): string
{
    if ($ex instanceof GmbInputException) return $ex->getMessage();
    $s = $ex instanceof ZernioException ? (int)$ex->status : 0; $m = ph_err($ex, $write);
    if ($s === 401 || $s === 403) return t('رفضت Google الطلب لأن ربط الحساب يحتاج إلى مراجعة. أعد ربط حساب Google Business من صفحة الحسابات.');
    if ($s !== 400 && $s !== 422) return $m;
    if (!$write) return t('لم تقبل Google طلب قراءة هذه البيانات. حدّث الصفحة بعد دقائق، وإن تكرر ذلك فأعد ربط الحساب من صفحة الحسابات.'); // قراءة: العضو لم يُدخل قيمة ليراجعها
    $note = trim((string)preg_replace('/^[^:]{0,60}\(\d+\):\s*/u', '', $ex->getMessage()));
    return $m . ($note !== '' && $note[0] !== '{' && $note[0] !== '[' ? ' ' . t('ملاحظة المزود: %s', mb_substr(gmb_field_names($note), 0, 200)) : '');
}

/** المواعيد الخاصة لفرع بعد إضافة مواعيد جديدة: اليوم المذكور في الجديد يأخذ الجديد، وما عداه يبقى */
function gmb_special_merge(array $old, array $new): array
{
    $day = function (string $d, int $n): string { return (new DateTime($d))->modify(($n < 0 ? '' : '+') . $n . ' day')->format('Y-m-d'); };
    $taken = []; foreach ($new as $p) { $s = gmb_date_str($p['startDate'] ?? null); $e = !empty($p['closed']) ? (gmb_date_str($p['endDate'] ?? null) ?: $s) : $s; for ($i = 0; $s <= $e && $i < 400; $i++) { $taken[$s] = 1; $s = $day($s, 1); } }
    $out = [];
    foreach ($old as $p) {
        $s = gmb_date_str($p['startDate'] ?? null); if ($s === '' || (int)$s < 1) { $out[] = $p; continue; }
        if (empty($p['closed'])) { if (!isset($taken[$s])) $out[] = $p; continue; }
        // فترة مغلقة طويلة: يُقتطع منها اليوم الجديد وحده
        $e = gmb_date_str($p['endDate'] ?? null) ?: $s; $from = null; $hit = false; $parts = [];
        for ($d = $s, $i = 0; $d <= $e && $i < 800; $i++, $d = $day($d, 1)) { if (isset($taken[$d])) { $hit = true; if ($from !== null) $parts[] = [$from, $day($d, -1)]; $from = null; } elseif ($from === null) $from = $d; }
        if (!$hit) { $out[] = $p; continue; } if ($from !== null) $parts[] = [$from, $e];
        foreach ($parts as [$a, $b]) $out[] = ['startDate' => gmb_date_obj($a), 'endDate' => gmb_date_obj($b)] + $p;
    }
    return array_merge($out, $new);
}
/** أيام في القديم ليست في الجديد، ولم تمضِ: ما سيُحذف عند الاستبدال */
function gmb_special_lost(array $old, array $new): array
{
    $have = array_map(function ($p) { return gmb_date_str($p['startDate'] ?? null); }, $new); $out = [];
    foreach ($old as $p) { $s = gmb_date_str($p['startDate'] ?? null); $e = gmb_date_str($p['endDate'] ?? null) ?: $s; if ($e >= date('Y-m-d') && !in_array($s, $have, true)) $out[] = $s; }
    return $out;
}
/** محتوى قسم كما هو على Google الآن، نصًا يقرأه العضو عند التعارض */
function gmb_brief(string $action, $x): string
{
    $r = [];
    if ($action === 'basic') { $b = gmb_basic_part($x); foreach ([t('الهاتف'), t('الموقع الإلكتروني'), t('الوصف')] as $i => $l) $r[] = $l . ': ' . ($b[$i] !== '' ? mb_substr($b[$i], 0, 300) : '-'); }
    elseif ($action === 'hours') { $h = gmb_hours_by_day((array)($x['regularHours']['periods'] ?? [])); foreach (gmb_days() as $k => $l) $r[] = $l . ': ' . (implode('، ', array_map(function ($w) { return $w['from'] . '-' . $w['to']; }, $h[$k] ?? [])) ?: t('مغلق')); }
    elseif ($action === 'special') { foreach ((array)($x['specialHours']['specialHourPeriods'] ?? []) as $p) { $s = gmb_date_str($p['startDate'] ?? null); $e = gmb_date_str($p['endDate'] ?? null); $r[] = $s . (!empty($p['closed']) && $e > $s ? ' - ' . $e : '') . ': ' . (!empty($p['closed']) ? t('مغلق') : gmb_time($p['openTime'] ?? []) . '-' . gmb_time($p['closeTime'] ?? [])); } }
    elseif ($action === 'attributes') { foreach ((array)$x as $a) if (!empty($a['values'][0])) $r[] = ucfirst(str_replace('_', ' ', preg_replace('#^attributes/#', '', (string)($a['name'] ?? '')))); }
    elseif ($action === 'services') { foreach ((array)$x as $s) if (($n = (string)($s['freeFormServiceItem']['label']['displayName'] ?? '')) !== '') { $p = gmb_money($s['price'] ?? null); $r[] = $n . ($p !== '' ? ' | ' . $p : ''); } }
    elseif ($action === 'menu') { foreach ((array)($x[0]['sections'] ?? []) as $s) foreach ((array)($s['items'] ?? []) as $i) if (($n = (string)($i['labels'][0]['displayName'] ?? '')) !== '') { $p = gmb_money($i['attributes']['price'] ?? null); $r[] = ($s['labels'][0]['displayName'] ?? '') . ' | ' . $n . ($p !== '' ? ' | ' . $p : ''); } }
    $n = count($r); if ($n > 40) $r = array_merge(array_slice($r, 0, 40), [t('وغيرها: %s', $n - 40)]);
    return implode("\n", $r) ?: t('لا شيء');
}
/** أيام الأسبوع بترتيب العرض: يبدأ بأول يوم بعد عطلة الدولة */
function gmb_week(): array
{
    $d = gmb_days(); $k = array_keys($d); $map = ['mon' => 0, 'tue' => 1, 'wed' => 2, 'thu' => 3, 'fri' => 4, 'sat' => 5, 'sun' => 6]; $w = array_map(function ($x) use ($map) { return $map[$x] ?? 6; }, (array)(cx('weekend') ?: [])); $at = 0;
    foreach ($w as $x) if (!in_array(($x + 1) % 7, $w, true)) $at = ($x + 1) % 7;
    $o = []; for ($i = 0; $i < 7; $i++) $o[$k[($at + $i) % 7]] = $d[$k[($at + $i) % 7]]; return $o;
}

/** أسماء حقول Google بلغة العضو */
function gmb_field_names(string $s): string
{
    $s = strtr($s, ['phone_numbers.primary_phone' => t('رقم الهاتف'), 'phoneNumbers.primaryPhone' => t('رقم الهاتف'), 'website_uri' => t('الموقع الإلكتروني'), 'websiteUri' => t('الموقع الإلكتروني'), 'profile.description' => t('الوصف'), 'regular_hours' => t('مواعيد العمل'), 'regularHours' => t('مواعيد العمل'), 'special_hours' => t('المواعيد الخاصة'), 'specialHours' => t('المواعيد الخاصة'),
        'INVALID_PHONE_NUMBER' => t('رقم غير صحيح'), 'INVALID_URL' => t('رابط غير صحيح'), 'PHONE_NUMBER_IN_DESCRIPTION' => t('يحتوي على رقم هاتف')]);
    return trim((string)preg_replace('/^fieldViolations:\s*/i', '', $s));
}

/** توقيع عنصر عرضناه للعضو (تقييم، صورة، رابط): يمنع إرسال معرّف لم يظهر له */
function gmb_sig(string ...$parts): string
{
    if (empty($_SESSION['gmb_sk'])) $_SESSION['gmb_sk'] = bin2hex(random_bytes(16));
    return substr(hash_hmac('sha256', (int)ws('id') . '|' . implode('|', $parts), $_SESSION['gmb_sk']), 0, 32);
}

/** بصمة قسم من بيانات الفرع: لو تغيّرت على Google بعد فتح الصفحة لا نكتب فوقها */
function gmb_base($data): string
{
    return substr(sha1((string)json_encode($data, JSON_UNESCAPED_UNICODE)), 0, 20);
}

/** سعر من نص: null فارغ، false غير صحيح، أو ['units','nanos']. يقبل الأرقام العربية و1,250.50 */
function gmb_price_parse(string $s)
{
    $s = strtr(trim(ph_digits($s)), ['٫' => '.', '٬' => ',', ' ' => '']);
    if ($s === '') return null;
    if (preg_match('/^\d{1,3}(,\d{3})+(\.\d{1,3})?$/', $s)) $s = str_replace(',', '', $s); // 1,250.50 = ألف ومئتان وخمسون
    $s = str_replace(',', '.', $s);
    if (!preg_match('/^(\d{1,12})(?:\.(\d{1,3}))?$/', $s, $m)) return false;
    return ['units' => (string)(int)$m[1], 'nanos' => (int)str_pad($m[2] ?? '', 9, '0')]; // بلا كسور عشرية: لا تقريب
}

function gmb_money(?array $p): string
{
    if (!$p || (!isset($p['units']) && !isset($p['nanos']))) return '';
    $f = rtrim(str_pad((string)(int)($p['nanos'] ?? 0), 9, '0', STR_PAD_LEFT), '0');
    return (string)(int)($p['units'] ?? 0) . ($f !== '' ? '.' . str_pad($f, 2, '0') : '');
}

/* ---------- الحسابات والفروع ---------- */

/** حسابات جوجل بيزنس المربوطة في الـ Profile الحالي */
function gmb_accounts(Zernio $z): array
{
    $r = $z->request('GET', '/v1/accounts', ['profileId' => zernio_profile(), 'platform' => 'googlebusiness']);
    return acc_filter(array_values(array_filter($r['accounts'] ?? [], function ($a) {
        return ($a['platform'] ?? '') === 'googlebusiness';
    })));
}

/** فروع (Locations) حساب جوجل بيزنس */
function gmb_locations(Zernio $z, string $accountId): array
{
    return $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/gmb-locations', ['limit' => 500]); // الحد الأعلى المتاح، وما زاد عنه يظهر له تنبيه
}

/**
 * كل الفروع المتاحة كخيارات: [['key' => 'acc|loc', 'account' => ..., 'location' => ..., 'label' => ...], ...]
 * لو جلب الفروع فشل لحساب، بنحط الحساب نفسه (الفرع المختار فيه).
 */
function gmb_location_options(Zernio $z, array $accounts): array
{
    $out = [];
    foreach ($accounts as $a) {
        $accId = (string)($a['_id'] ?? '');
        $accName = trim((string)($a['displayName'] ?? $a['username'] ?? $accId));
        $locs = []; $bad = false; $st = 0;
        try {
            $r = gmb_locations($z, $accId);
            $locs = $r['locations'] ?? [];
            $sel = (string)($r['selectedLocationId'] ?? '');
        } catch (ZernioException $ex) {
            $sel = ''; $bad = true; $st = (int)$ex->status; error_log('gmb locations: ' . mb_substr($ex->getMessage(), 0, 300));
        }
        if (!$locs) {
            $out[] = ['key' => $accId . '|', 'account' => $accId, 'location' => $sel, 'label' => $accName, 'failed' => $bad, 'st' => $st];
            continue;
        }
        foreach ($locs as $l) {
            $name = trim((string)($l['name'] ?? ''));
            $label = $name ?: $accName;
            if (!empty($l['address'])) $label .= ' · ' . $l['address'];
            $out[] = ['key' => $accId . '|' . ($l['id'] ?? ''), 'account' => $accId, 'location' => (string)($l['id'] ?? ''), 'label' => $label] + (!empty($r['hasMore']) ? ['more' => $accName] : []);
        }
    }
    return $out;
}

/** يختار فرع: من ?loc= أو آخر اختيار في الجلسة أو أول فرع */
function gmb_pick_location(array $options, bool $allowAll = false): ?array
{
    if (!$options) return null;
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    $want = $post ? ($_POST['loc'] ?? ($_GET['loc'] ?? '')) : ($_GET['loc'] ?? ($allowAll ? '' : ($_SESSION['gmb_loc'] ?? '')));
    $want = is_string($want) ? $want : '';
    foreach ($options as $o) {
        if ($o['key'] === $want) {
            if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['gmb_loc'] = $o['key'];
            return $o;
        }
    }
    // الكتابة على فرع غير معروف لا تتحول إلى الفرع الأول
    return $allowAll || $post ? null : $options[0];
}

/** تنبيه: فروع حساب لم تُحمّل، فالقائمة ناقصة */
function gmb_options_note(array $options): void
{
    $bad = array_filter($options, function ($o) { return !empty($o['failed']); });
    if ($m = array_unique(array_filter(array_column($options, 'more')))) echo '<div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-3 text-sm mb-4" role="status">' . e(t('تظهر أول 500 فرع فقط من: %s', implode('، ', $m))) . '</div>';
    // ربط مرفوض يحتاج تجديدًا، وعطل مؤقت يحتاج انتظارًا
    $auth = array_filter($bad, function ($o) { return in_array($o['st'] ?? 0, [401, 403], true); }); $bad = array_diff_key($bad, $auth);
    if ($auth) echo '<div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-3 text-sm mb-4 flex flex-wrap items-center gap-3" role="alert"><span class="me-auto">' . e(t('رفضت Google ربط هذه الحسابات، فلم تظهر فروعها: %s', implode('، ', array_column($auth, 'label')))) . '</span>' . (can('accounts.manage') ? '<a class="btn-ghost !py-1.5" href="' . e(url('accounts')) . '">' . e(t('أعد الربط')) . '</a>' : '') . '</div>';
    if ($bad) echo '<div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-3 text-sm mb-4" role="status">' . e(t('تعذّر تحميل فروع هذه الحسابات، فالقائمة قد تكون ناقصة: %s', implode('، ', array_column($bad, 'label')))) . '</div>';
}

/** قائمة اختيار الفرع */
function gmb_location_picker(array $options, ?array $current, string $page, bool $allowAll = false, array $keep = []): void
{
    if (!$options || (count($options) < 2 && !$allowAll)) return;
    ?>
    <form method="get" class="flex flex-wrap items-center gap-2 mb-4 text-sm">
      <input type="hidden" name="p" value="<?= e($page) ?>">
      <?php foreach ($keep as $k => $v): if ($v === '' || $v === null) continue; ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
      <span class="label !mb-0"><?= e(t('الفرع:')) ?></span>
      <select name="loc" class="input !mt-0 !w-auto max-w-full" aria-label="<?= e(t('الفرع:')) ?>" onchange="this.form.submit()">
        <?php if ($allowAll): ?><option value=""><?= e(t('كل الحسابات والفروع')) ?></option><?php endif; ?>
        <?php foreach ($options as $o): ?>
          <option value="<?= e($o['key']) ?>" <?= $current && $o['key'] === $current['key'] ? 'selected' : '' ?>><?= e($o['label']) ?></option>
        <?php endforeach; ?>
      </select>
      <noscript><button class="btn-ghost"><?= e(t('عرض')) ?></button></noscript>
    </form>
    <?php
}

/** صندوق: مفيش حساب جوجل بيزنس مربوط (زرار الربط لصاحب الشركة بس) */
function gmb_no_account_box(): void
{
    if (function_exists('acc_allowed') && acc_allowed() !== null) { echo '<div class="ds-state"><p class="ds-state-title">' . e(t('لا يوجد حساب Google Business ضمن الحسابات المتاحة لك')) . '</p><p class="ds-state-text">' . e(t('اطلب من مالك الشركة أن يتيح لك الحساب من صفحة الفريق.')) . '</p></div>'; return; }
    ?>
    <div class="ds-state">
      <div class="ds-state-ico">
        <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9l1-5h16l1 5M3 9h18M3 9v11h18V9M9 20v-6h6v6"/></svg>
      </div>
      <p class="ds-state-title"><?= e(t('مفيش حساب جوجل بيزنس مربوط')) ?></p>
      <p class="ds-state-text"><?= e(t('اربط Google Business Profile عشان تدير التقييمات وبيانات الفرع والصور من هنا.')) ?></p>
      <?php if (can('accounts.manage')): ?>
        <form method="post" action="<?= e(url('accounts')) ?>" class="inline" data-no-ajax>
          <?= csrf_field() ?><input type="hidden" name="action" value="connect"><input type="hidden" name="platform" value="googlebusiness">
          <button class="btn-primary"><?= e(t('ربط جوجل بيزنس')) ?></button>
        </form>
      <?php else: ?>
        <p class="text-xs text-ink-500"><?= e(t('اطلب من صاحب الشركة يربط حساب جوجل بيزنس.')) ?></p>
      <?php endif; ?>
    </div>
    <?php
}

function gmb_path(string $accountId, string $sub): string
{
    return '/v1/accounts/' . rawurlencode($accountId) . '/' . $sub;
}

/* ---------- التقييمات ---------- */

/** تقييمات كل المنصات (جوجل بيزنس + توصيات فيسبوك ...) */
function gmb_inbox_reviews(Zernio $z, array $filters): array
{
    return $z->request('GET', '/v1/inbox/reviews', $filters + ['profileId' => zernio_profile()]);
}

function gmb_inbox_reply(Zernio $z, string $reviewId, string $accountId, string $text): array
{
    return $z->request('POST', '/v1/inbox/reviews/' . rawurlencode($reviewId) . '/reply', [], ['accountId' => $accountId, 'message' => $text]);
}

function gmb_inbox_delete_reply(Zernio $z, string $reviewId, string $accountId): void
{
    $z->request('DELETE', '/v1/inbox/reviews/' . rawurlencode($reviewId) . '/reply', [], ['accountId' => $accountId]);
}

/** تقييمات فرع جوجل بيزنس معين */
function gmb_reviews(Zernio $z, string $accountId, string $locationId, ?string $pageToken = null): array
{
    return $z->request('GET', gmb_path($accountId, 'gmb-reviews'), ['locationId' => $locationId ?: null, 'pageSize' => 50, 'pageToken' => $pageToken]);
}

/** رد (أو تعديل الرد) على تقييم جوجل */
function gmb_reply_review(Zernio $z, string $accountId, string $reviewId, string $text): array
{
    return $z->request('POST', gmb_path($accountId, 'gmb-reviews/' . rawurlencode($reviewId) . '/reply'), [], ['comment' => $text]);
}

function gmb_delete_review_reply(Zernio $z, string $accountId, string $reviewId): void
{
    $z->request('DELETE', gmb_path($accountId, 'gmb-reviews/' . rawurlencode($reviewId) . '/reply'));
}

/** يحول تقييم من gmb-reviews لنفس شكل inbox/reviews */
function gmb_normalize_review(array $r, string $accountId, string $locationId): array
{
    $stars = ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5];
    $reply = $r['reviewReply'] ?? null;
    return [
        'id' => (string)($r['id'] ?? ''),
        'platform' => 'googlebusiness',
        'accountId' => $accountId,
        'locationId' => $locationId,
        'reviewer' => ['name' => $r['reviewer']['displayName'] ?? '', 'profileImage' => $r['reviewer']['profilePhotoUrl'] ?? null],
        'rating' => (int)($r['rating'] ?? ($stars[$r['starRating'] ?? ''] ?? 0)),
        'text' => (string)($r['comment'] ?? ''),
        'created' => $r['createTime'] ?? null,
        'hasReply' => !empty($reply['comment']),
        'reply' => $reply ? ['text' => $reply['comment'] ?? '', 'created' => $reply['updateTime'] ?? null] : null,
        'photos' => $r['photos'] ?? [],
        'reviewUrl' => null,
        '_gmb' => true,
    ];
}

/** نجوم */
function gmb_stars(int $n, string $cls = 'w-4 h-4'): string
{
    $o = '<span class="inline-flex" role="img" aria-label="' . e(t('%s من 5', $n)) . '">';
    for ($i = 1; $i <= 5; $i++) {
        $o .= '<svg class="' . $cls . ' ' . ($i <= $n ? 'text-amber-500' : 'text-ink-200') . '" viewBox="0 0 20 20" fill="currentColor"><path d="M10 1.5l2.6 5.3 5.9.9-4.2 4.1 1 5.8L10 14.9l-5.3 2.7 1-5.8L1.5 7.7l5.9-.9z"/></svg>';
    }
    return $o . '</span>';
}

/* ---------- بيانات الفرع ---------- */

/** رابط بحروف عربية في النطاق أو المسار يُحوَّل إلى صيغته القياسية، وما عداه كما كُتب */
function gmb_url(string $u): string
{
    if (!preg_match('/[^\x20-\x7e]/', $u) || !preg_match('~^(https?://)([^/?#]+)(.*)$~isu', $u, $m)) return $u;
    if (preg_match('/[^\x20-\x7e]/', $m[2]) && function_exists('idn_to_ascii')) $m[2] = (string)(@idn_to_ascii($m[2], 0, INTL_IDNA_VARIANT_UTS46) ?: $m[2]);
    return $m[1] . $m[2] . preg_replace_callback('/[^\x20-\x7e]+/', function ($x) { return rawurlencode($x[0]); }, $m[3]);
}
const GMB_READ_MASK = 'name,title,phoneNumbers,websiteUri,regularHours,specialHours,profile,categories,serviceItems,metadata,openInfo,storefrontAddress';

/** جلب أقسام الفرع معًا إلى الكاش، على الاتصال الذي يتبعه الحساب: زمن الصفحة = أبطأ طلب لا مجموعها */
function gmb_prefetch(Zernio $z, string $acc, array $subs): void
{
    try {
        $c = $z; if ($z instanceof ZernioMulti && $z->isMulti()) { $id = $z->connectionOf($acc); if ($id === null) return; $c = $z->client($id); }
        $c->prefetch(array_map(function ($s) use ($acc) { return [gmb_path($acc, $s[0]), $s[1]]; }, $subs));
    } catch (Throwable $e) {} // تسريع فقط
}

function gmb_location_details(Zernio $z, string $accountId, string $locationId): array
{
    return $z->request('GET', gmb_path($accountId, 'gmb-location-details'), [
        'locationId' => $locationId ?: null,
        'readMask' => GMB_READ_MASK,
    ]);
}

/** $body لازم يكون فيه updateMask */
function gmb_update_location(Zernio $z, string $accountId, string $locationId, array $body): array
{
    return $z->request('PUT', gmb_path($accountId, 'gmb-location-details'), ['locationId' => $locationId ?: null], $body);
}

function gmb_attributes(Zernio $z, string $accountId, string $locationId): array
{
    return $z->request('GET', gmb_path($accountId, 'gmb-attributes'), ['locationId' => $locationId ?: null])['attributes'] ?? [];
}

function gmb_attribute_metadata(Zernio $z, string $accountId, string $locationId): array
{
    $r = $z->request('GET', gmb_path($accountId, 'gmb-attribute-metadata'), ['locationId' => $locationId ?: null, 'languageCode' => lang(), 'pageSize' => 200]);
    $out = [];
    foreach ($r['attributeMetadata'] ?? [] as $m) {
        $key = preg_replace('#^attributes/#', '', (string)($m['parent'] ?? ''));
        if ($key !== '' && empty($m['deprecated'])) $out[$key] = $m;
    }
    return $out;
}

function gmb_update_attributes(Zernio $z, string $accountId, string $locationId, array $attributes, string $mask): array
{
    return $z->request('PUT', gmb_path($accountId, 'gmb-attributes'), ['locationId' => $locationId ?: null], ['attributes' => $attributes, 'attributeMask' => $mask]);
}

function gmb_services(Zernio $z, string $accountId, string $locationId): array
{
    return $z->request('GET', gmb_path($accountId, 'gmb-services'), ['locationId' => $locationId ?: null])['services'] ?? [];
}

function gmb_update_services(Zernio $z, string $accountId, string $locationId, array $items): array
{
    return $z->request('PUT', gmb_path($accountId, 'gmb-services'), ['locationId' => $locationId ?: null], ['serviceItems' => $items]);
}

function gmb_food_menus(Zernio $z, string $accountId, string $locationId): array
{
    return $z->request('GET', gmb_path($accountId, 'gmb-food-menus'), ['locationId' => $locationId ?: null])['menus'] ?? [];
}

function gmb_update_food_menus(Zernio $z, string $accountId, string $locationId, array $menus): array
{
    return $z->request('PUT', gmb_path($accountId, 'gmb-food-menus'), ['locationId' => $locationId ?: null], ['menus' => $menus, 'updateMask' => 'menus']);
}

function gmb_place_actions(Zernio $z, string $accountId, string $locationId): array
{
    return $z->request('GET', gmb_path($accountId, 'gmb-place-actions'), ['locationId' => $locationId ?: null, 'pageSize' => 100])['placeActionLinks'] ?? [];
}

function gmb_create_place_action(Zernio $z, string $accountId, string $locationId, string $type, string $uri): array
{
    return $z->request('POST', gmb_path($accountId, 'gmb-place-actions'), ['locationId' => $locationId ?: null], ['uri' => $uri, 'placeActionType' => $type]);
}

function gmb_update_place_action(Zernio $z, string $accountId, string $locationId, string $name, string $uri): array
{
    return $z->request('PATCH', gmb_path($accountId, 'gmb-place-actions'), ['locationId' => $locationId ?: null], ['name' => $name, 'uri' => $uri]);
}

function gmb_delete_place_action(Zernio $z, string $accountId, string $locationId, string $name): void
{
    $z->request('DELETE', gmb_path($accountId, 'gmb-place-actions'), ['locationId' => $locationId ?: null, 'name' => $name]);
}

function gmb_place_action_types(): array
{
    return [
        'APPOINTMENT' => t('حجز موعد'),
        'ONLINE_APPOINTMENT' => t('حجز موعد أونلاين'),
        'DINING_RESERVATION' => t('حجز ترابيزة'),
        'FOOD_ORDERING' => t('طلب أكل'),
        'FOOD_DELIVERY' => t('توصيل أكل'),
        'FOOD_TAKEOUT' => t('تيك أواي'),
        'SHOP_ONLINE' => t('تسوق أونلاين'),
    ];
}

function gmb_verifications(Zernio $z, string $accountId, string $locationId): array
{
    return $z->request('GET', gmb_path($accountId, 'gmb-verifications'), ['locationId' => $locationId ?: null]);
}

function gmb_days(): array
{
    return [
        'MONDAY' => t('الاتنين'), 'TUESDAY' => t('التلات'), 'WEDNESDAY' => t('الأربع'), 'THURSDAY' => t('الخميس'),
        'FRIDAY' => t('الجمعة'), 'SATURDAY' => t('السبت'), 'SUNDAY' => t('الحد'),
    ];
}

/** "09:00" من {hours, minutes} أو نص */
function gmb_time($t): string
{
    if (is_array($t)) {
        return sprintf('%02d:%02d', (int)($t['hours'] ?? 0), (int)($t['minutes'] ?? 0));
    }
    return (string)$t;
}

/** "09:00" -> {hours:9, minutes:0} */
function gmb_time_obj(string $s): array
{
    [$h, $m] = array_map('intval', explode(':', $s . ':0'));
    return ['hours' => $h, 'minutes' => $m];
}

function gmb_date_str($d): string
{
    if (!is_array($d)) return '';
    return sprintf('%04d-%02d-%02d', (int)($d['year'] ?? 0), (int)($d['month'] ?? 0), (int)($d['day'] ?? 0));
}

function gmb_date_obj(string $s): array
{
    [$y, $m, $d] = array_map('intval', explode('-', $s . '--'));
    return ['year' => $y, 'month' => $m, 'day' => $d];
}

/* ---------- الصور ---------- */

function gmb_media(Zernio $z, string $accountId, string $locationId, ?string $pageToken = null): array
{
    return $z->request('GET', gmb_path($accountId, 'gmb-media'), ['locationId' => $locationId ?: null, 'pageSize' => 60, 'pageToken' => $pageToken]);
}

function gmb_add_media(Zernio $z, string $accountId, string $locationId, string $sourceUrl, string $category, string $description = ''): array
{
    $body = ['sourceUrl' => $sourceUrl, 'mediaFormat' => 'PHOTO', 'category' => $category];
    if ($description !== '') $body['description'] = $description;
    return $z->request('POST', gmb_path($accountId, 'gmb-media'), ['locationId' => $locationId ?: null], $body);
}

function gmb_delete_media(Zernio $z, string $accountId, string $locationId, string $mediaId): void
{
    $z->request('DELETE', gmb_path($accountId, 'gmb-media'), ['locationId' => $locationId ?: null, 'mediaId' => $mediaId]);
}

function gmb_media_categories(): array
{
    return [
        'ADDITIONAL' => t('صور إضافية'), 'COVER' => t('صورة الغلاف'), 'PROFILE' => t('صورة البروفايل'), 'LOGO' => t('اللوجو'),
        'EXTERIOR' => t('من بره'), 'INTERIOR' => t('من جوه'), 'PRODUCT' => t('منتجات'), 'FOOD_AND_DRINK' => t('أكل ومشروبات'),
        'MENU' => t('المنيو'), 'COMMON_AREA' => t('أماكن عامة'), 'ROOMS' => t('غرف'), 'TEAMS' => t('الفريق'), 'AT_WORK' => t('في الشغل'),
    ];
}

/** مبدّل الفروع (زرار + قايمة ببحث) - شغال بـ assets/gmb-switch.js */
function gmb_switcher(array $options, ?array $loc, string $page): void
{
    if (count($options) < 2) return;
    $splitLabel = function (string $l) { $p = explode(' · ', $l, 2); return [$p[0], $p[1] ?? '']; };
    ?>
        <div class="relative w-full sm:w-auto" id="gl-sw">
          <button type="button" id="gl-sw-btn" class="w-full sm:w-auto flex items-center gap-2 rounded-xl border border-ink-200 bg-white hover:border-brand-400 hover:shadow-sm px-3 py-2 text-sm transition" aria-controls="gl-sw-pop" aria-expanded="false">
            <svg class="w-4 h-4 text-brand-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.7 16.7L13.4 21a2 2 0 01-2.8 0l-4.3-4.3a8 8 0 1111.4 0zM15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
            <span class="font-medium text-ink-800"><?= e(t('عدد الفروع: %s', count($options))) ?></span>
            <span class="text-ink-500 text-xs"><?= e(t('بدّل')) ?></span>
            <svg class="w-4 h-4 text-ink-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M19 9l-7 7-7-7"/></svg>
          </button>
          <div id="gl-sw-pop" class="absolute end-0 top-full mt-2 w-[min(24rem,calc(100vw-2rem))] rounded-2xl border border-ink-200 bg-white shadow-xl z-40 p-2" style="display:none">
            <input id="gl-sw-q" type="search" role="combobox" aria-expanded="true" aria-controls="gl-sw-list" aria-autocomplete="list" class="input !mt-0 mb-2" placeholder="<?= e(t('دوّر على فرع بالاسم أو العنوان...')) ?>" aria-label="<?= e(t('دوّر على فرع بالاسم أو العنوان...')) ?>" autocomplete="off">
            <div id="gl-sw-list" role="listbox" aria-label="<?= e(t('الفروع')) ?>" class="max-h-80 overflow-y-auto space-y-0.5">
              <?php foreach ($options as $oi => $o): [$n, $a] = $splitLabel($o['label']); $cur = $loc && $o['key'] === $loc['key']; ?>
                <a id="gl-o<?= (int)$oi ?>" role="option" aria-selected="<?= $cur ? 'true' : 'false' ?>" <?= $cur ? 'aria-current="page"' : '' ?> href="<?= e(url($page, ['loc' => $o['key']])) ?>" data-q="<?= e(mb_strtolower($o['label'])) ?>"
                   class="gl-sw-it flex items-center gap-3 rounded-xl px-2.5 py-2 hover:bg-ink-50 <?= $cur ? 'bg-brand-50' : '' ?>">
                  <span class="w-9 h-9 shrink-0 rounded-lg <?= $cur ? 'bg-brand-600 text-white' : 'bg-ink-100 text-ink-600' ?> flex items-center justify-center font-bold"><?= e(mb_substr($n, 0, 1)) ?></span>
                  <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-ink-900 truncate"><?= e($n) ?></span><?php if ($a !== ''): ?><span class="block text-xs text-ink-500 truncate"><?= e($a) ?></span><?php endif; ?></span>
                  <?php if ($cur): ?><svg class="w-4 h-4 text-brand-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg><?php endif; ?>
                </a>
              <?php endforeach; ?>
              <p id="gl-sw-none" class="text-sm text-ink-500 text-center py-4" style="display:none"><?= e(t('مفيش فرع بالاسم ده')) ?></p>
            </div>
          </div>
        </div>
    <script src="assets/gmb-switch.js?v=<?= asset_v('assets/gmb-switch.js') ?>"></script>
    <?php
}

/** أرقام العناصر الأصلية المرسلة مع السطور ("3,-,0.2"): السطر يبقى مربوطًا بعنصره ولو تغيّر اسمه. null = لم تُرسل */
function gmb_src(string $s, int $lines): ?array
{
    if ($s === '') return null; $l = explode(',', $s); return count($l) === $lines ? $l : null;
}
/** سعر السطر: عملة العنصر الأصلية تبقى ما لم يغيّر العضو خانة العملة بنفسه، فلا تتوحد عملتان مختلفتان */
function gmb_row_price(array $price, ?array $old, string $cur, string $cur0): array
{
    $c = (string)($old['currencyCode'] ?? ''); return ['currencyCode' => $c !== '' && $cur === $cur0 ? $c : $cur] + $price;
}
function gmb_lines(string $t): array { return array_values(array_filter(preg_split('/\r\n|\r|\n/', $t), function ($l) { return trim($l) !== ''; })); }

/** سطور "اسم | سعر" إلى خدمات. $old: الخدمات الحالية على Google، نحافظ منها على الوصف والتصنيف. $rows: رقم كل سطر في القائمة الجديدة */
function gmb_parse_services(string $text, string $currency, array $old, string $src = '', string $cur0 = '', array &$rows = []): array
{
    $items = []; $by = []; $rows = []; $fix = []; $lines = gmb_lines($text); $ids = gmb_src($src, count($lines)); $free = [];
    foreach ($old as $i => $s) {
        $nm = (string)($s['freeFormServiceItem']['label']['displayName'] ?? '');
        if (!empty($s['structuredServiceItem']['serviceTypeId']) || $nm === '') { $fix[$i] = $s; continue; } // خدمات Google الجاهزة، وما لا تعرضه الصفحة، يبقى كما هو وفي مكانه
        $free[$i] = $s;
    }
    foreach ($free as $i => $s) if (!$ids || !in_array((string)$i, $ids, true)) $by[mb_strtolower((string)$s['freeFormServiceItem']['label']['displayName'])][] = $s;
    foreach ($lines as $n => $line) {
        $parts = array_map('trim', explode('|', $line)); $pr = count($parts) > 1 ? (string)array_pop($parts) : ''; $name = implode(' / ', $parts);
        if ($name === '') throw GmbInputException::at(t('السطر %s بلا اسم.', $n + 1), $n);
        if (mb_strlen($name) > 140) throw GmbInputException::at(t('اسم الخدمة «%s» أطول من 140 حرفًا.', mb_substr($name, 0, 40) . '…'), $n);
        $price = gmb_price_parse($pr); if ($price === false) throw GmbInputException::at(t('سعر «%1$s» غير صحيح: %2$s', $name, $pr), $n);
        $k = mb_strtolower($name); $o = $ids && ctype_digit($ids[$n]) ? (int)$ids[$n] : -1;
        if (isset($free[$o])) { $it = $free[$o]; unset($free[$o]); } else $it = !empty($by[$k]) ? array_shift($by[$k]) : ['freeFormServiceItem' => ['category' => '', 'label' => []]];
        $it['freeFormServiceItem']['label']['displayName'] = $name;
        if ($price) $it['price'] = gmb_row_price($price, $it['price'] ?? null, $currency, $cur0); else unset($it['price']);
        $items[] = $it;
    }
    // كل خدمة ثابتة تعود إلى رقمها الأصلي، والمكتوبة تملأ ما حولها بترتيبها
    $out = []; foreach ($items as $it) { while (isset($fix[count($out)])) { $k = count($out); $out[] = $fix[$k]; unset($fix[$k]); } $rows[] = (string)count($out); $out[] = $it; }
    foreach ($fix as $x) $out[] = $x; return $out;
}
/** ما نقارنه بين المكتوب والمقروء بعده: الأسماء والأسعار بترتيبها */
function gmb_services_sig(array $l): array
{
    return array_map(function ($s) { return [(string)($s['structuredServiceItem']['serviceTypeId'] ?? ''), (string)($s['freeFormServiceItem']['label']['displayName'] ?? ''), gmb_money($s['price'] ?? null), empty($s['price']) ? '' : (string)($s['price']['currencyCode'] ?? '')]; }, array_values($l));
}
/** سطور "القسم | الصنف | السعر" إلى أول منيو. الأصناف والأقسام التي لا تعرضها الصفحة (بلا اسم) تبقى */
function gmb_parse_menu(string $text, string $currency, array $first, string $src = '', string $cur0 = '', array &$rows = []): array
{
    $lines = gmb_lines($text); $ids = gmb_src($src, count($lines)); $rows = []; $osec = array_values((array)($first['sections'] ?? [])); $old = []; $by = []; $secBy = []; $keep = []; $keepSec = [];
    foreach ($osec as $si => $sx) {
        $sl = (string)($sx['labels'][0]['displayName'] ?? ''); $its = array_values((array)($sx['items'] ?? []));
        if ($sl === '' || !$its) { $keepSec[] = $sx; continue; }
        $secBy[mb_strtolower($sl)] = $si;
        foreach ($its as $ii => $ix) { $nm = (string)($ix['labels'][0]['displayName'] ?? ''); if ($nm === '') { $keep[$si][] = $ix; continue; } $old["$si.$ii"] = $ix; if (!$ids || !in_array("$si.$ii", $ids, true)) $by[mb_strtolower($sl . '|' . $nm)][] = $ix; }
    }
    $sections = []; $from = []; $at = [];
    foreach ($lines as $n => $line) {
        $parts = array_map('trim', explode('|', $line));
        if (count($parts) < 2 || $parts[0] === '' || $parts[1] === '') throw GmbInputException::at(t('السطر %s ناقص. اكتب القسم والصنف.', $n + 1), $n);
        if (count($parts) > 3) $parts = [$parts[0], implode(' | ', array_slice($parts, 1, -1)), end($parts)]; // | داخل اسم الصنف
        $k = mb_strtolower($parts[0] . '|' . $parts[1]); $o = $ids[$n] ?? '-';
        if (isset($old[$o])) { $item = $old[$o]; unset($old[$o]); $from[$parts[0]][] = (int)$o; } else $item = !empty($by[$k]) ? array_shift($by[$k]) : [];
        $item['labels'] = $item['labels'] ?? [[]]; $item['labels'][0]['displayName'] = $parts[1];
        $price = gmb_price_parse($parts[2] ?? ''); if ($price === false) throw GmbInputException::at(t('سعر «%1$s» غير صحيح: %2$s', $parts[1], $parts[2]), $n);
        if ($price) { $item['attributes'] = (array)($item['attributes'] ?? []); $item['attributes']['price'] = gmb_row_price($price, $item['attributes']['price'] ?? null, $currency, $cur0); }
        else unset($item['attributes']['price']);
        $sections[$parts[0]][] = $item; $at[] = [$parts[0], count($sections[$parts[0]]) - 1];
    }
    if (!$sections) throw new GmbInputException(t('اكتب صنف واحد على الأقل بالشكل: القسم | الصنف | السعر'));
    $secs = []; $pos = []; $used = []; foreach ($sections as $sn => $_) if (isset($secBy[mb_strtolower((string)$sn)])) $used[$secBy[mb_strtolower((string)$sn)]] = 1;
    foreach ($sections as $sn => $its) {
        $si = $secBy[mb_strtolower((string)$sn)] ?? null;
        if ($si === null) foreach ($from[$sn] ?? [] as $f) if (empty($used[$f])) { $si = $f; $used[$f] = 1; break; } // قسم تغيّر اسمه
        $sx = $si === null ? [] : $osec[$si]; $sx['labels'] = $sx['labels'] ?? [[]]; $sx['labels'][0]['displayName'] = (string)$sn;
        $sx['items'] = array_merge($its, $si === null ? [] : ($keep[$si] ?? [])); if ($si !== null) unset($keep[$si]); $pos[$sn] = count($secs); $secs[] = $sx;
    }
    foreach ($keep as $si => $its) { $sx = $osec[$si]; $sx['items'] = $its; $secs[] = $sx; }
    foreach ($at as [$sn, $i]) $rows[] = $pos[$sn] . '.' . $i;
    $first['sections'] = array_merge($secs, $keepSec); return $first;
}
function gmb_menu_sig(array $menus): array
{
    $o = [(string)($menus[0]['labels'][0]['displayName'] ?? '')];
    foreach ((array)($menus[0]['sections'] ?? []) as $s) $o[] = [(string)($s['labels'][0]['displayName'] ?? ''), array_map(function ($i) { $p = $i['attributes']['price'] ?? null; return [(string)($i['labels'][0]['displayName'] ?? ''), gmb_money($p), empty($p) ? '' : (string)($p['currencyCode'] ?? '')]; }, array_values((array)($s['items'] ?? [])))];
    return $o;
}
