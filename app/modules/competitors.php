<?php
/**
 * متابعة المنافسين (المرحلة 2: السوق): بنقرا موقع كل منافس يوميًا بنفس قارئ "املأ من موقعك"
 * ونقارن بالنسخة اللي فاتت: سعر طلع أو نزل، خدمة جديدة أو اتشالت، عرض جديد، الموقع وقع.
 * من غير ذكاء اصطناعي ومن غير أي API مدفوع. السوشيال مش بيتقري (فيسبوك وإنستجرام مش بيسمحوا).
 */

/** ينفّذ $fn مرة واحدة في الوقت نفسه لكل (عمل + رقم)؛ إن كان جاريًا في طلب آخر يعيد $busy فورًا */
function comp_locked(string $what, int $id, callable $fn, $busy = false)
{
    if (!ai_lock('comp_' . $what, $id)) return $busy;
    try { return $fn(); } finally { ai_unlock('comp_' . $what, $id); }
}
/** قيمة الإعداد من القاعدة الآن (setting() تحتفظ بنسخة طوال الطلب، فلا ترى ما بدأه طلب آخر) */
function comp_fresh(string $name): void
{
    setting($name, ''); $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute([$name]); $v = $q->fetchColumn();
    if ($v === false) unset($GLOBALS['__settings'][$name]); else $GLOBALS['__settings'][$name] = (string)$v;
}
/** رسالة خطأ تصلح للعرض: بلا مفتاح Apify ولا تفاصيل داخلية */
function comp_err(Throwable $e): string
{
    if ($e instanceof PDOException || $e instanceof Error) { error_log('competitors: ' . $e->getMessage()); return t('حدث خطأ غير متوقع. أعد المحاولة بعد قليل.'); }
    $cr = function_exists('tnd_apify_conn') ? (array)(tnd_apify_conn()['credentials'] ?? []) : [];
    return connector_err_clean($e->getMessage(), array_intersect_key($cr, ['api_key' => 1])) ?: t('حدث خطأ غير متوقع. أعد المحاولة بعد قليل.');
}
/** رابط الموقع كما كتبه المستخدم: يضاف https إن نقص. null إن لم يكن موقعًا (بروتوكول آخر، أو نطاق بلا نقطة) */
function comp_url_in($u): ?string
{
    $u = trim((string)$u); if ($u !== '' && !preg_match('~^https?://~i', $u)) { if (preg_match('~^[a-z][a-z0-9+.-]*:(?!\d)~i', $u)) return null; $u = 'https://' . $u; }
    $h = (string)parse_url($u, PHP_URL_HOST);
    // عنوان IP أو مضيف داخلي ليس موقع منافس: كان يُضاف ويشغل مكانًا ثم لا يُقرأ
    $hl = strtolower(rtrim($h, '.')); if (getenv('UI_FIXTURES') && $hl === '127.0.0.1') return mb_substr($u, 0, 500); /* الاختبارات فقط، كما في safe_fetch */ if (filter_var(trim($hl, '[]'), FILTER_VALIDATE_IP) || preg_match('/^[\d.]+$|^0x|(^|\.)(localhost|local|internal|intranet|lan|home|corp)$/', $hl)) return null;
    return filter_var($u, FILTER_VALIDATE_URL) && strpos(trim($h, '.'), '.') !== false && (string)parse_url($u, PHP_URL_USER) === '' ? mb_substr($u, 0, 500) : null;
}
/** إضافة منافس، من الصفحة ومن المساعد معًا: ['id' => …] أو ['err' => …, 'at' => المنافس المطابق] */
/** روابط المنافس من نص: الحد نفسه في الإضافة والتعديل والتبويب. null = أكثر من الحد */
const COMP_LINKS_MAX = 8;
function comp_links_in(string $s): ?string
{
    $l = [];
    foreach (preg_split('/\s+/', $s) ?: [] as $x) {
        if (preg_match('~^https?://~i', $x)) $l[] = $x; elseif (preg_match('~^(www\.)?(instagram|tiktok|facebook|fb|youtube|x|twitter|linkedin)\.com/~i', $x)) $l[] = 'https://' . $x;
    }
    $l = array_values(array_unique($l)); return count($l) > COMP_LINKS_MAX ? null : implode("\n", $l);
}
function comp_links_err(): string { return t('الحد الأقصى %s روابط لكل منافس. احذف الزائد ثم احفظ.', COMP_LINKS_MAX); }
function comp_add(int $wid, string $name, $url, string $links = '', string $note = ''): array
{
    $name = mb_substr(trim($name), 0, 120); $u = comp_url_in($url);
    if ($name === '' || $u === null) return ['err' => t('اكتب اسم المنافس ورابط موقعه.')];
    $links = comp_links_in($links); if ($links === null) return ['err' => comp_links_err()];
    // القفل يبقى حتى الإضافة: ضغطتان لا تضيفان المنافس مرتين ولا تتخطيان الحد
    if (!ai_lock('comp_add', $wid, 10)) return ['err' => t('تُنفَّذ إضافة أخرى الآن. أعد المحاولة بعد لحظات.')];
    try {
        $q = db()->prepare('SELECT id, name, url, is_self FROM competitors WHERE workspace_id = ?'); $q->execute([$wid]); $n = 0;
        foreach ($q->fetchAll() as $x) {
            if ((string)$x['url'] !== '' && comp_site_key((string)$x['url']) === comp_site_key($u)) return ['err' => !empty($x['is_self']) ? t('هذا موقع شركتك، وهو في المقارنة بالفعل.') : t('هذا الموقع مضاف بالفعل باسم «%s».', $x['name']), 'at' => (int)$x['id']];
            if (empty($x['is_self'])) $n++;
        }
        if ($n >= 15) return ['err' => t('الحد الأقصى 15 منافسًا.')];
        db()->prepare('INSERT INTO competitors (workspace_id, name, url, links, note) VALUES (?, ?, ?, ?, ?)')->execute([$wid, $name, $u, $links ?: null, mb_substr(trim($note), 0, 500) ?: null]);
        $id = (int)db()->lastInsertId();
    } finally { ai_unlock('comp_add', $wid); }
    log_activity('competitor.add', $name); return ['id' => $id];
}
/** حذف منافس وبيانات متابعته داخل الشركة نفسها. نص الخطأ، أو فارغ عند النجاح */
function comp_remove(int $wid, int $id): string
{
    $q = db()->prepare('SELECT name, is_self FROM competitors WHERE id = ? AND workspace_id = ?'); $q->execute([$id, $wid]); $c = $q->fetch();
    if (!$c) return t('هذا المنافس لم يعد موجودًا. حدّث الصفحة.');
    if (!empty($c['is_self'])) return t('صف شركتك أساس المقارنة ولا يُحذف. تُعدَّل بياناته من ملف الشركة.');
    // حسابات التواصل تُحذف مع المنافس، فنأخذ أرقامها قبله؛ والإعدادات لا تُمس إلا بعد نجاح الحذف
    $sids = []; try { $q = db()->prepare('SELECT id FROM competitor_social WHERE competitor_id = ?'); $q->execute([$id]); $sids = $q->fetchAll(PDO::FETCH_COLUMN); } catch (Throwable $e) {}
    $d = db()->prepare('DELETE FROM competitors WHERE id = ? AND workspace_id = ? AND is_self = 0'); $d->execute([$id, $wid]);
    if (!$d->rowCount()) return t('هذا المنافس لم يعد موجودًا. حدّث الصفحة.');
    foreach ($sids as $s) cs_forget((int)$s);
    foreach (['ca_run_', 'ca_err_', 'ca_empty_', 'cg_run_', 'cg_err_', 'cg_found_', 'ca_pid_', 'cmp_ads_prev_', 'cmp_burst_', 'ca_libr_', 'ca_libt_'] as $k) { try { db()->prepare('DELETE FROM settings WHERE name = ?')->execute([$k . $id]); } catch (Throwable $e) {} }
    log_activity('competitor.del', (string)$c['name']); return '';
}
/** نطاق المنافس للمقارنة ومنع التكرار؛ روابط الخرائط والمنصات العامة تُقارن بالرابط كاملًا لا بالنطاق */
function comp_site_key(string $u): string
{
    $h = preg_replace('/^www\./', '', strtolower((string)parse_url($u, PHP_URL_HOST)));
    if (preg_match('~(^|\.)(google\.[a-z.]+|goo\.gl|facebook\.com|instagram\.com|tiktok\.com|linkedin\.com|x\.com|youtube\.com|salla\.sa|zid\.store|wixsite\.com|business\.site)$~', $h)) return $h . rtrim((string)parse_url($u, PHP_URL_PATH), '/') . '?' . (string)parse_url($u, PHP_URL_QUERY);
    return $h;
}
/** عملة السعر إن كانت مكتوبة، وإلا نص فارغ */
function comp_price_cur(string $p): string
{
    // الاختصار (ر.س، د.ب) كلمة قائمة بذاتها: «عود بخور» ليست دينارًا بحرينيًا
    $ab = function (string $x, string $y): string { return '(?<!\p{L})' . $x . '\.?\s?' . $y . '(?!\p{L})'; };
    foreach (['SAR' => 'SAR|(?<![A-Z])SR(?![A-Z])|ريال سعودي|⃁|' . $ab('ر', 'س'), 'QAR' => 'QAR|ريال قطري|' . $ab('ر', 'ق'), 'OMR' => 'OMR|ريال عماني|ريال عُماني|' . $ab('ر', 'ع'),
        'EGP' => 'EGP|(?<![A-Z])LE(?![A-Z])|L\.E|جنيه|' . $ab('ج', 'م'), 'AED' => 'AED|درهم|' . $ab('د', 'إ'), 'KWD' => 'KWD|(?<![A-Z])KD(?![A-Z])|دينار كويتي|' . $ab('د', 'ك'),
        'BHD' => 'BHD|(?<![A-Z])BD(?![A-Z])|دينار بحريني|' . $ab('د', 'ب'), 'JOD' => 'JOD|(?<![A-Z])JD(?![A-Z])|دينار [أا]ردني|' . $ab('د', '[أا]'),
        'EUR' => 'EUR|€|يورو', 'GBP' => 'GBP|£', 'USD' => 'USD|\$|دولار'] as $c => $re) if (preg_match('/' . $re . '/iu', $p)) return $c;
    return preg_match('/ريال/u', $p) ? 'RIAL' : (preg_match('/دينار/u', $p) ? 'DINAR' : ''); // «ريال» و«دينار» وحدهما: أكثر من دولة
}
/** هل السعران بعملتين مختلفتين يقينًا؟ (عملة غير مكتوبة لا تمنع المقارنة) */
function comp_cur_diff(string $a, string $b): bool
{
    $x = comp_price_cur($a); $y = comp_price_cur($b); if ($x === '' || $y === '' || $x === $y) return false;
    foreach (['RIAL' => ['SAR', 'QAR', 'OMR'], 'DINAR' => ['KWD', 'BHD', 'JOD']] as $w => $l) if (($x === $w && in_array($y, $l, true)) || ($y === $w && in_array($x, $l, true))) return false;
    return true;
}

function comp_list(): array
{
    try { $st = db()->prepare('SELECT * FROM competitors WHERE workspace_id = ? ORDER BY name'); $st->execute([(int)ws('id')]); return $st->fetchAll(); } catch (Throwable $e) { return []; }
}

function comp_get(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM competitors WHERE id = ? AND workspace_id = ?'); $st->execute([$id, (int)ws('id')]); return $st->fetch() ?: null;
}

/** يوم القراءة بتوقيت الشركة صاحبة المنافس، في الصفحة وفي التشغيل الدوري معًا */
function comp_day(string $mod = 'now', ?int $wid = null): string
{
    static $z = []; $wid = $wid ?? (int)ws('id');
    if (!isset($z[$wid])) { $tz = $wid === (int)ws('id') ? site_timezone() : ''; if ($tz === '') { $q = db()->prepare('SELECT timezone FROM workspaces WHERE id = ?'); $q->execute([$wid]); $tz = (string)$q->fetchColumn(); } $z[$wid] = in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Africa/Cairo'; }
    return (new DateTime($mod, new DateTimeZone($z[$wid])))->format('Y-m-d');
}
function comp_events(?int $cid = null, int $limit = 40, ?string $since = null): array
{
    $sql = 'SELECT e.*, c.name cname FROM competitor_events e JOIN competitors c ON c.id = e.competitor_id WHERE e.workspace_id = ?' . ($cid ? ' AND e.competitor_id = ?' : '') . ($since ? ' AND e.created_at >= ?' : '') . ' ORDER BY e.id DESC LIMIT ' . max(1, min(2000, $limit));
    try { $st = db()->prepare($sql); $st->execute(array_merge([(int)ws('id')], $cid ? [$cid] : [], $since ? [$since] : [])); return $st->fetchAll(); } catch (Throwable $e) { return []; }
}

/** رقم مكتوب بالصيغة العربية أو الإنجليزية أو الأوروبية: 1,250.00 و1.250,00 و49,99. الدينار والريال العماني بثلاث منازل: 1.250 = 1.25 */
function comp_num(string $n, bool $d3 = false): float
{
    $n = preg_replace("/[\x{00A0}\x{202F}']/u", '', $n); $c = strrpos($n, ','); $d = strrpos($n, '.');
    if ($c !== false && $d !== false) return (float)($c > $d ? str_replace(',', '.', str_replace('.', '', $n)) : str_replace(',', '', $n));
    $s = $c !== false ? ',' : ($d !== false ? '.' : ''); if ($s === '') return (float)$n;
    $th = substr_count($n, $s) > 1 || (preg_match('/^[1-9]\d{0,2}[.,]\d{3}$/', $n) && !($s === '.' && $d3)); // فاصل آلاف لا كسر
    return (float)str_replace($s, $th ? '' : '.', $n);
}
/** حدّا السعر: «99 - 150 ريال» ← [99, 150]، و«85 ريال» ← [85, 85]. null لو مفيش رقم */
function comp_price_range(string $p): ?array
{
    $p = strtr($p, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٬' => ',', '٫' => '.']);
    $d3 = in_array(comp_price_cur($p), ['KWD', 'BHD', 'OMR', 'JOD', 'DINAR'], true); $N = "\\d(?:[\\d.,'\\x{00A0}\\x{202F}]*\\d)?";
    if (preg_match('/(' . $N . ')[^\d\-–—]{0,14}?(?:[\-–—]|\s(?:إلى|الى|حتى|to)\s)[^\d\-–—]{0,14}?(' . $N . ')/iu', $p, $m)) { $a = comp_num($m[1], $d3); $b = comp_num($m[2], $d3); if ($b > $a) return [$a, $b]; }
    if (!preg_match('/' . $N . '/u', $p, $m)) return null;
    $v = comp_num($m[0], $d3); return [$v, $v];
}
/** رقم السعر من نص زي "85 ريال" أو "SAR 1,250" (أرقام عربي كمان)، وأقل المدى. null لو مفيش */
function comp_price_num(string $p): ?float { $r = comp_price_range($p); return $r ? $r[0] : null; }

/** خدمة حقيقية: اسم فيه حروف (مش «3,») وسعر أكبر من صفر */
function comp_svc_ok(string $name, string $price): bool
{
    if (!comp_svc_name_ok($name)) return false;
    $v = comp_price_num($price); return $v !== null && $v > 0;
}
/** اسم خدمة حقيقي: يبقى فيه 3 حروف على الأقل بعد حذف الأرقام ورموز العملات (يستبعد «18, 0 EGP») */
function comp_svc_name_ok(string $name): bool
{
    $x = preg_replace('/\b(EGP|LE|L\.E|SAR|SR|USD|AED|KWD|QAR|OMR|BHD|EUR|GBP)\b|ريال|جنيه|درهم|دينار|دولار|ج\.م|ر\.س|د\.إ/iu', ' ', $name);
    return preg_match_all('/\p{L}/u', (string)$x) >= 3;
}
/** عرض حقيقي: جملة كاملة فيها إشارة خصم صريحة، لا زر إجراء ولا جملة مقطوعة */
function comp_offer_ok(string $x): bool
{
    $x = trim(preg_replace('/\s+/u', ' ', $x));
    if (mb_strlen($x) < 10) return false;
    if (preg_match('/^[\p{P}\p{S}]/u', $x) && !preg_match('/^[\d%٪«"(\[]/u', $x)) return false;      // يبدأ بعلامة ترقيم: مقطوع
    if (preg_match('/^\p{Ll}{1,2}\s/u', $x) && !preg_match('/^(a|an|at|by|in|on|of|to|up|we|no|do|go|is|it|my|or|so|if|be|as)\s/i', $x)) return false; // «s equipment»
    if (preg_match('/^\p{Ll}+\p{Lu}/u', $x)) return false;                                               // «migrationSupply»
    return (bool)preg_match('/\d{1,3}\s?[%٪]|[%٪]\s?\d{1,3}|خصم|خصومات|تخفيض|حسم|وفّر|وفر\s|كوبون|كود\s|عرض خاص|عرض محدود|عرض اليوم|شحن مجاني|توصيل مجاني|\bdiscount|\bsale\b|\bcoupon|\bpromo|special offer|limited[- ]time|free shipping|free delivery|buy one|\bsave\s+\S*\d/iu', $x);
}
/** هل يُعرض الحدث؟ يخفي التغييرات الوهمية القديمة (أزرار، جمل مقطوعة، أسعار بلا اسم) دون حذفها */
function comp_ev_ok(array $e): bool
{
    $k = (string)($e['kind'] ?? ''); $t = trim((string)($e['title'] ?? '')); $d = trim((string)($e['detail'] ?? ''));
    if ($k === 'offer_new' || $k === 'offer_gone') return comp_offer_ok($t !== '' ? $t : $d);
    if ($k === 'svc_new' || $k === 'svc_gone' || $k === 'price' || $k === 'price_up' || $k === 'price_down') return comp_svc_name_ok($t);
    return true;
}
/** نص الحدث بعد شارة نوعه: الموضوع وحده حيث يكرر العنوانُ الشارةَ */
function comp_ev_text(string $kind, string $subject): string
{
    if (in_array($kind, ['svc_new', 'svc_gone', 'price_up', 'price_down', 'price', 'client_new', 'project_new', 'cert_new', 'page_new', 'code_new', 'ad_new', 'ad_stop', 'tech_new', 'offer_new', 'offer_gone', 'hours', 'first', 'rfq_new', 'down', 'up'], true)) return $subject;
    return comp_ev_title($kind, $subject);
}
/** عدد مع معدوده بصيغة صحيحة: $forms = [واحد، اثنان، 3-10، 11+] وفي الأخيرتين %s مكان الرقم */
function comp_pl(int $n, array $forms, ?string $disp = null): string
{
    $f = $n === 1 ? $forms[0] : ($n === 2 ? $forms[1] : ($n % 100 >= 3 && $n % 100 <= 10 ? $forms[2] : $forms[3]));
    return str_replace('%s', $disp ?? (string)$n, $f);
}
function comp_pl_forms(string $k): array
{
    if (lang() === 'en' && in_array($k, ['minute', 'hour', 'day'], true)) return ['1 ' . $k, '2 ' . $k . 's', '%s ' . $k . 's', '%s ' . $k . 's'];
    $F = ['minute' => [t('دقيقة واحدة'), t('دقيقتين'), t('%s دقائق'), t('%s دقيقة')], 'hour' => [t('ساعة واحدة'), t('ساعتين'), t('%s ساعات'), t('%s ساعة')], 'day' => [t('يوم واحد'), t('يومين'), t('%s أيام'), t('%s يومًا')],
        'offer' => [t('عرض واحد'), t('عرضان'), t('%s عروض'), t('%s عرضًا')], 'svc' => [t('خدمة واحدة بسعر'), t('خدمتان بسعر'), t('%s خدمات بسعر'), t('%s خدمة بسعر')],
        'fol' => [t('متابع واحد'), t('متابعان'), t('%s متابعين'), t('%s متابع')], 'acc' => [t('حساب واحد'), t('حسابين'), t('%s حسابات'), t('%s حسابًا')],
        'kN' => [t('منافس نتابعه'), t('منافسان نتابعهما'), t('منافسين نتابعهم'), t('منافسًا نتابعه')], 'kCh' => [t('تغيير خلال آخر 30 يومًا'), t('تغييران خلال آخر 30 يومًا'), t('تغييرات خلال آخر 30 يومًا'), t('تغييرًا خلال آخر 30 يومًا')]];
    return $F[$k] ?? ['%s', '%s', '%s', '%s'];
}
function comp_ago(?string $d): string
{
    if (!$d) return ''; $s = max(0, time() - strtotime($d));
    $x = $s < 3600 ? comp_pl(max(1, (int)($s / 60)), comp_pl_forms('minute')) : ($s < 86400 ? comp_pl((int)($s / 3600), comp_pl_forms('hour')) : comp_pl((int)($s / 86400), comp_pl_forms('day')));
    return t('قبل %s', $x);
}

function comp_norm(string $s): string { return trim(preg_replace('/\s+/u', ' ', mb_strtolower(preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $s)))); }

/** نسخة من موقع المنافس: الخدمات بأسعارها، العروض، المواعيد، التليفون */
function comp_snapshot(string $url): array
{
    if (defined('DEMO_MODE') && DEMO_MODE) { $st = db()->prepare('SELECT * FROM competitors WHERE url = ? AND workspace_id = ? LIMIT 1'); $st->execute([$url, (int)ws('id')]); return demo_comp_snapshot($st->fetch() ?: ['id' => abs(crc32($url)) % 100000, 'workspace_id' => (int)ws('id'), 'name' => '']); }
    $r = kb_import_site($url);
    if (!empty($r['err'])) return ['ok' => false, 'err' => (string)$r['err'], 'at' => time()];
    $S = $r['sections'] ?? []; $svc = [];
    foreach ((array)($S['services']['rows'] ?? []) as $row) { $n = trim((string)($row['name'] ?? '')); if (!comp_svc_ok($n, (string)($row['price'] ?? ''))) continue; $svc[comp_norm($n)] = ['name' => $n, 'price' => trim((string)($row['price'] ?? ''))]; }
    return ['ok' => true, 'at' => time(), 'title' => (string)($S['company']['name'] ?? ''), 'services' => $svc, 'offers' => array_values(array_filter(array_map('strval', (array)($r['offers'] ?? [])), 'comp_offer_ok')),
        'hours' => (string)($S['hours']['notes'] ?? ''), 'phone' => (string)($S['contact']['phone'] ?? ''), 'pages' => count((array)($r['pages'] ?? []))];
}

/** عنوان الحدث بلغة اللي بيقرا (بيتبني وقت العرض، مش وقت الحفظ، عشان مايتجمدش على لغة واحدة) */
function comp_ev_title(string $kind, string $subject): string
{
    switch ($kind) {
        case 'first': return t('أول قراءة للموقع');
        case 'client_new': return t('عميل جديد على موقعه: %s', $subject);
        case 'project_new': return t('مشروع جديد: %s', $subject);
        case 'cert_new': return t('شهادة/اعتماد جديد: %s', $subject);
        case 'jobs_up': return t('بيوظّف بكثرة: %s وظيفة مفتوحة', $subject);
        case 'rfq_new': return t('أضاف «طلب عرض سعر» على موقعه');
        case 'down': return t('الموقع مش بيفتح');
        case 'up': return t('الموقع رجع يفتح');
        case 'svc_new': return t('خدمة جديدة: %s', $subject);
        case 'svc_gone': return t('شال خدمة: %s', $subject);
        case 'price_up': return t('رفع سعر %s', $subject);
        case 'price_down': return t('نزّل سعر %s', $subject);
        case 'price': return t('غيّر سعر %s', $subject);
        case 'offer_new': return t('عرض جديد');
        case 'offer_gone': return t('عرض خلص');
        case 'hours': return t('غيّر المواعيد');
        case 'soc_bio': return t('غيّر وصف حسابه على %s', $subject);
        case 'soc_name': return t('غيّر اسم حسابه على %s', $subject);
        case 'rating': return t('تغيّر تقييم %s على خرائط جوجل', $subject);
        case 'rev_bad': return t('تقييم سلبي جديد على %s', $subject);
        case 'page_new': return t('صفحة جديدة في موقعه: %s', $subject);
        case 'seo': return t('غيّر %s', $subject);
        case 'tech_new': return t('أضاف إلى موقعه: %s', $subject);
        case 'code_new': return t('كود خصم جديد: %s', $subject);
        case 'ad_new': return t('إعلان جديد: %s', $subject);
        case 'ad_stop': return t('أوقف إعلان: %s', $subject);
        case 'soc_link': return t('غيّر الرابط في حسابه على %s', $subject);
    }
    return $subject;
}
function comp_ev_detail(string $kind, ?string $detail): string
{
    $d = (string)$detail;
    if ($kind === 'first' && preg_match('/^(\d+)\|(\d+)$/', $d, $m)) return t('%s خدمة بسعر، %s عرض', $m[1], $m[2]);
    if ($kind === 'down' && $d !== '') return 'HTTP ' . $d;
    return $d;
}

/** الفرق بين نسختين → قايمة أحداث [kind, subject, detail]. subject = اسم الخدمة (من غير ترجمة) */
function comp_diff(array $old, array $new): array
{
    $ev = [];
    if (empty($old)) return empty($new['ok']) ? [] : [['first', '', count($new['services'] ?? []) . '|' . count($new['offers'] ?? [])]];
    if (empty($old['ok']) && !array_key_exists('services', $old) && !empty($new['ok'])) return [['first', '', count($new['services'] ?? []) . '|' . count($new['offers'] ?? [])]]; // ماكانش فيه قراءة ناجحة قبل كده
    if (empty($new['ok'])) return !empty($old['ok']) ? [['down', '', preg_match('/\d{3}/', (string)($new['err'] ?? ''), $hc) ? $hc[0] : '']] : [];
    if (empty($old['ok'])) $ev[] = ['up', '', ''];
    $svF = function ($a) { return array_filter((array)$a, function ($s) { return is_array($s) && comp_svc_ok((string)($s['name'] ?? ''), (string)($s['price'] ?? '')); }); };
    $ofF = function ($a) { return array_values(array_filter(array_map('strval', (array)$a), 'comp_offer_ok')); };
    $o = $svF($old['services'] ?? []); $n = $svF($new['services'] ?? []); $old['offers'] = $ofF($old['offers'] ?? []); $new['offers'] = $ofF($new['offers'] ?? []);
    foreach ($n as $k => $s) {
        if (!isset($o[$k])) { $ev[] = ['svc_new', $s['name'], $s['price']]; continue; }
        if ($o[$k]['price'] === $s['price']) continue;
        $ra = comp_price_range($o[$k]['price']); $rb = comp_price_range($s['price']); $a = $ra[0] ?? null; $b = $rb[0] ?? null; $pct = '';
        if ($ra === null || $rb === null || comp_cur_diff($o[$k]['price'], $s['price']) || ($ra[0] < $ra[1]) !== ($rb[0] < $rb[1])) $kind = 'price'; // عملة أخرى، أو رقم صار مدى: تغيير بلا رفع ولا خفض ولا نسبة
        else {
            if ($ra == $rb) continue; // الصيغة وحدها تغيرت
            $kind = $rb[0] >= $ra[0] && $rb[1] >= $ra[1] ? 'price_up' : ($rb[0] <= $ra[0] && $rb[1] <= $ra[1] ? 'price_down' : 'price');
            if ($kind !== 'price' && $a && $a != $b) $pct = ' (' . ($b > $a ? '+' : '') . round(($b - $a) / $a * 100) . '%)';
        }
        $ev[] = [$kind, $s['name'], $o[$k]['price'] . ' → ' . $s['price'] . $pct];
    }
    foreach ($o as $k => $s) if (!isset($n[$k])) $ev[] = ['svc_gone', $s['name'], $s['price']];
    $oo = array_flip(array_map('comp_norm', (array)($old['offers'] ?? [])));
    foreach ((array)($new['offers'] ?? []) as $x) if (!isset($oo[comp_norm($x)])) $ev[] = ['offer_new', '', mb_substr($x, 0, 160)];
    $no = array_flip(array_map('comp_norm', (array)($new['offers'] ?? [])));
    foreach ((array)($old['offers'] ?? []) as $x) if (!isset($no[comp_norm($x)])) $ev[] = ['offer_gone', '', mb_substr($x, 0, 160)];
    if (trim((string)($old['hours'] ?? '')) !== '' && trim((string)($new['hours'] ?? '')) !== '' && comp_norm($old['hours']) !== comp_norm($new['hours'])) $ev[] = ['hours', '', mb_substr($new['hours'], 0, 160)];
    return $ev;
}

/** يقرا موقع منافس ويسجل التغييرات. بيرجع عدد الأحداث */
function comp_check(array $c): int
{
    if (trim((string)$c['url']) === '') { db()->prepare('UPDATE competitors SET last_check = NOW() WHERE id = ? AND workspace_id = ?')->execute([(int)$c['id'], (int)$c['workspace_id']]); return 0; } // لا موقع مسجلًا (صف شركتك قبل كتابة موقعها)
    return (int)comp_locked('chk', (int)$c['id'], function () use ($c) {
        $q = db()->prepare('SELECT * FROM competitors WHERE id = ? AND workspace_id = ?'); $q->execute([(int)$c['id'], (int)$c['workspace_id']]); $r = $q->fetch(); // النسخة الحالية: فحص سبقنا ربما سجّل التغييرات نفسها
        return $r ? comp_check_run($r) : 0;
    }, 0);
}
function comp_check_run(array $c): int
{
    $old = json_decode((string)($c['snap'] ?? ''), true) ?: [];
    $new = comp_snapshot((string)$c['url']);
    // لو الموقع مش بيفتح بنحتفظ بآخر نسخة سليمة عشان المقارنة الجاية تبقى مع آخر بيانات حقيقية
    $keep = !empty($new['ok']) ? $new : (!empty($old) ? array_merge($old, ['ok' => false, 'err' => $new['err'] ?? '', 'at' => time()]) : $new);
    if (($keep['err'] ?? '') !== '') $keep['err'] = note_from((string)$keep['err']);
    $ev = comp_diff($old, $new);
    $pdo = db(); $wid = (int)$c['workspace_id'];
    $pdo->prepare('UPDATE competitors SET snap = ?, last_check = NOW(), last_ok = ? WHERE id = ? AND workspace_id = ?')->execute([json_encode($keep, JSON_UNESCAPED_UNICODE), !empty($new['ok']) ? 1 : 0, (int)$c['id'], $wid]);
    $ins = $pdo->prepare('INSERT INTO competitor_events (workspace_id, competitor_id, kind, title, detail) VALUES (?, ?, ?, ?, ?)');
    foreach ($ev as $e) $ins->execute([$wid, (int)$c['id'], $e[0], mb_substr($e[1], 0, 255), mb_substr((string)$e[2], 0, 500)]);
    // التنبيهات بقت من cmp_alert_tick حسب قواعد المستخدم (من غير تكرار)
    // الموقع نفسه: التقنيات، الـ SEO، الصفحات الجديدة، الدومين، السرعة، الدفع، الأكواد
    $more = 0; if (function_exists('cw_check')) { try { $more = cw_check($c); } catch (Throwable $e) {} }
    return count($ev) + $more;
}

/** التشغيل الدوري: كل منافس مرة في اليوم، لحد 10 في المرة */
function comp_tick(int $max = 10): int
{
    try {
        $st = db()->prepare('SELECT * FROM competitors WHERE workspace_id = ? AND (last_check IS NULL OR last_check < ?) ORDER BY last_check LIMIT ' . max(1, $max));
        $st->execute([(int)ws('id'), date('Y-m-d H:i:s', time() - 20 * 3600)]);
    } catch (Throwable $e) { return 0; }
    $n = 0; foreach ($st->fetchAll() as $c) { if (isset($GLOBALS['cron_t0']) && microtime(true) - $GLOBALS['cron_t0'] > 400) break; try { $n += comp_check($c); } catch (Throwable $e) {} }
    return $n;
}

/** مقارنة الأسعار: خدماتك (من ملف الشركة) قدام خدمات المنافسين بنفس الاسم أو اسم قريب */
function comp_price_table(array $comps): array
{
    $kb = function_exists('kb_get') ? kb_get((int)ws('id')) : []; $rows = [];
    $snaps = []; foreach ($comps as $c) $snaps[(int)$c['id']] = (array)((json_decode((string)($c['snap'] ?? ''), true) ?: [])['services'] ?? []);
    $words = function (string $x): array { return array_values(array_unique(array_filter(explode(' ', $x), function ($w) { return mb_strlen($w) >= 2; }))); };
    foreach ((array)($kb['services']['rows'] ?? []) as $r) {
        $name = trim((string)($r['name'] ?? '')); if ($name === '') continue; $k = comp_norm($name);
        $row = ['name' => $name, 'mine' => trim((string)($r['price'] ?? '')), 'them' => []];
        foreach ($comps as $c) {
            $S = $snaps[(int)$c['id']]; $hit = $S[$k] ?? null; $best = 0.0; $a = $words($k);
            // اسم قريب: كل كلمات الاسم الأقصر موجودة كاملة في الأطول، ونأخذ الأقرب لا أول ما يصادفنا («نقل» لا تطابق «نقلة»)
            if (!$hit && $a) foreach ($S as $sk => $s) {
                $b = $words((string)$sk); if (!$b) continue; $common = count(array_intersect($a, $b)); if ($common < min(count($a), count($b))) continue;
                $sc = $common / max(count($a), count($b)); if ($sc >= 0.5 && $sc > $best) { $best = $sc; $hit = $s; }
            }
            // عملتان مختلفتان: المقارنة بالرقم وحده مضللة
            if ($hit && comp_cur_diff($row['mine'], (string)($hit['price'] ?? ''))) $hit = null;
            $row['them'][(int)$c['id']] = $hit;
        }
        $rows[] = $row;
    }
    return $rows;
}
