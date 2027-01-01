<?php
/**
 * المنافسات الحكومية (اعتماد): بيانات عامة على مستوى المنصة، وكل شركة بتشوف اللي بيطابق كلماتها بس.
 * البيانات بتيجي من تكامل "منافسات اعتماد (Apify)" في التكاملات، مرة في اليوم من التشغيل الدوري.
 * المطابقة من غير ذكاء اصطناعي: كلمات وعبارات في اسم المنافسة ونشاطها، مع توحيد الحروف العربية.
 */

/** توحيد النص العربي للمطابقة: من غير تشكيل، أ إ آ ← ا، ة ← ه، ى ← ي */
function tnd_norm(string $s): string
{
    $s = mb_strtolower($s);
    $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s);
    $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s)));
}

function tnd_dt($v): ?string
{
    $v = trim((string)$v); if ($v === '' || strpos($v, '0001-') === 0) return null;
    try { $d = new DateTime($v, new DateTimeZone('Asia/Riyadh')); return $d->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'); } catch (Throwable $e) { return null; }
}

/** آخر موعد منشور كتاريخ بلا ساعة يعني نهاية ذلك اليوم، لا بدايته */
function tnd_dt_end($v): ?string
{
    $d = tnd_dt($v); if ($d === null || (new DateTime($d))->setTimezone(new DateTimeZone('Asia/Riyadh'))->format('H:i:s') !== '00:00:00') return $d;
    return (new DateTime($d))->modify('+86340 seconds')->format('Y-m-d H:i:s');
}
/** نص الموعد: التاريخ وحده إن لم ينشر المصدر ساعة (بتوقيت الجهة)، وإلا التاريخ والساعة بتوقيت الشركة */
function tnd_dl_txt(?string $iso): string
{
    if (!$iso) return '';
    static $memo = [], $z = null; $mk = lang() . site_timezone() . $iso; if (isset($memo[$mk])) return $memo[$mk]; if (count($memo) > 5000) $memo = [];
    $z = $z ?? new DateTimeZone('Asia/Riyadh'); $r = (new DateTime($iso))->setTimezone($z);
    if (in_array($r->format('H:i'), ['00:00', '23:59'], true)) return $memo[$mk] = $r->format('d/m/Y');
    $x = fmt_date($iso, 'd/m/Y h:i A'); return $memo[$mk] = lang() === 'en' ? $x : strtr($x, ['AM' => 'ص', 'PM' => 'م']);
}
/** قيمة إعداد من القاعدة مباشرة: القيم المحفوظة في الذاكرة قديمة إن غيّرها طلب آخر أثناء انتظار القفل */
function tnd_live(string $name): string { $st = db()->prepare('SELECT value FROM settings WHERE name = ?'); $st->execute([$name]); $v = (string)$st->fetchColumn(); if (isset($GLOBALS['__settings'])) $GLOBALS['__settings'][$name] = $v; return $v; }
/** عملة كراسة المنافسة حسب دولتها */
function tnd_co_cur(string $co): string { return ['SA' => 'SAR', 'AE' => 'AED', 'QA' => 'QAR', 'KW' => 'KWD', 'BH' => 'BHD', 'OM' => 'OMR', 'EG' => 'EGP', 'JO' => 'JOD', 'IQ' => 'IQD', 'MA' => 'MAD', 'TN' => 'TND', 'DZ' => 'DZD', 'LB' => 'LBP', 'YE' => 'YER', 'SY' => 'SYP', 'LY' => 'LYD', 'SD' => 'SDG'][strtoupper($co)] ?? 'USD'; }

/**
 * مناطق السعودية الـ13 + أهم مدن كل منطقة. بنستنبط المنطقة من حقل اعتماد الصريح (لو موجود)
 * وإلا من اسم الفرع ثم الجهة (اعتماد بيكتب "فرع منطقة الرياض"... أو اسم مدينة). القيم مطبّعة بـ tnd_norm.
 */
function tnd_region_map(): array
{
    static $m = null; if ($m !== null) return $m;
    $raw = [
        'الرياض' => ['الرياض', 'الخرج', 'الدوادمي', 'المجمعة', 'الزلفي', 'وادي الدواسر', 'الافلاج', 'حوطة بني تميم', 'شقراء', 'الغاط', 'عفيف', 'القويعية', 'الدرعية', 'ضرماء', 'حريملاء', 'المزاحمية'],
        'مكة المكرمة' => ['مكة', 'ام القرى', 'جدة', 'الطائف', 'القنفذة', 'الليث', 'رابغ', 'خليص', 'الجموم', 'تربة', 'الكامل', 'رنية', 'العرضيات'],
        'المدينة المنورة' => ['المدينة المنورة', 'المدينة', 'ينبع', 'العلا', 'بدر', 'مهد الذهب', 'خيبر', 'الحناكية', 'العيص'],
        'القصيم' => ['القصيم', 'بريدة', 'عنيزة', 'الرس', 'البكيرية', 'البدائع', 'رياض الخبراء', 'المذنب', 'عيون الجواء', 'النبهانية', 'الاسياح'],
        'الشرقية' => ['الشرقية', 'الدمام', 'الخبر', 'الظهران', 'الاحساء', 'الهفوف', 'الجبيل', 'القطيف', 'حفر الباطن', 'الخفجي', 'بقيق', 'راس تنورة', 'النعيرية', 'قرية العليا', 'العديد'],
        'عسير' => ['عسير', 'ابها', 'خميس مشيط', 'بيشة', 'النماص', 'محايل عسير', 'محايل', 'سراة عبيدة', 'تثليث', 'رجال المع', 'احد رفيدة', 'ظهران الجنوب', 'بلقرن'],
        'تبوك' => ['تبوك', 'ضباء', 'الوجه', 'حقل', 'تيماء', 'املج'],
        'حائل' => ['حائل', 'بقعاء', 'الغزالة', 'الشنان', 'موقق'],
        'الحدود الشمالية' => ['الحدود الشمالية', 'عرعر', 'رفحاء', 'طريف', 'العويقيلة'],
        'جازان' => ['جازان', 'جيزان', 'صبيا', 'ابو عريش', 'صامطة', 'بيش', 'احد المسارحة', 'الدرب', 'فيفاء', 'الريث', 'ضمد', 'العارضة'],
        'نجران' => ['نجران', 'شرورة', 'حبونا', 'بدر الجنوب', 'يدمة', 'ثار', 'خباش'],
        'الباحة' => ['الباحة', 'بلجرشي', 'المندق', 'المخواة', 'قلوة', 'العقيق', 'القرى'],
        'الجوف' => ['الجوف', 'سكاكا', 'القريات', 'دومة الجندل', 'طبرجل'],
    ];
    $m = [];
    foreach ($raw as $region => $needles) { $m[$region] = []; foreach ($needles as $c) { $k = tnd_norm($c); if ($k !== '') $m[$region][] = $k; } }
    return $m;
}

/** نمط لكل منطقة: الاسم كلمة كاملة، مع حروف الجر والعطف فقط قبلها («بالرياض»، «لجدة»). جزء من كلمة لا يكفي: «الآثار» ليست «ثار» */
function tnd_region_re(): array
{
    static $o = null; if ($o !== null) return $o; $o = [];
    foreach (tnd_region_map() as $region => $needles) { $p = [];
        foreach ($needles as $n) $p[] = str_starts_with($n, 'ال') ? '(?:[وبفك]?ال|لل)' . preg_quote(mb_substr($n, 2), '/') : '[وبلفك]?' . preg_quote($n, '/');
        $o[$region] = '/ (?:' . implode('|', $p) . ') /u'; }
    return $o;
}

/** استنباط المنطقة من نصوص مرشّحة (حقل اعتماد الصريح، الفرع، الجهة). بيرجّع اسم المنطقة أو null. */
function tnd_region(array $texts): ?string
{
    foreach ($texts as $txt) {
        $h = ' ' . tnd_norm((string)$txt) . ' '; if (trim($h) === '') continue;
        foreach (tnd_region_re() as $region => $re) if (preg_match($re, $h)) return $region;
    }
    return null;
}

/**
 * ملء منطقة المنافسات القديمة (region = NULL) دفعة واحدة، على دفعات صغيرة عشان مايتعلّقش.
 * بيرجّع ['done' => bool, 'filled' => n, 'scanned' => n]. بيشتغل مرة من الكرون لحد ما يخلص.
 */
function tnd_region_backfill(int $batch = 1000): array
{
    $pdo = db();
    try { $rows = $pdo->query("SELECT id, branch, agency FROM tenders WHERE region IS NULL ORDER BY id LIMIT " . max(1, $batch))->fetchAll(); }
    catch (Throwable $e) { return ['done' => true, 'filled' => 0, 'scanned' => 0]; }
    if (!$rows) return ['done' => true, 'filled' => 0, 'scanned' => 0];
    $upd = $pdo->prepare('UPDATE tenders SET region = ? WHERE id = ?');
    $filled = 0;
    foreach ($rows as $r) {
        $region = tnd_region([(string)$r['branch'], (string)$r['agency']]);
        // نحط '' للي ماتعرفش منطقتها عشان ماتترجعش تاني في الدفعة الجاية (NULL = لسه ماتفحصتش)
        $upd->execute([$region ?? '', (int)$r['id']]);
        if ($region !== null) $filled++;
    }
    return ['done' => count($rows) < $batch, 'filled' => $filled, 'scanned' => count($rows)];
}

/**
 * إعادة ملء المناطق الشاملة: بتعيد مسح كل الصفوف اللي منطقتها NULL أو '' (مش زي backfill اللي بيسيب '').
 * بتمشي بمؤشّر id عشان تخلص أكيد. reset=true بتبدأ من الأول (لإعادة المسح الكامل بعد تحسين الخريطة).
 * بترجّع ['done','filled','scanned','last'].
 */
function tnd_region_refill(int $batch = 2000, bool $reset = false): array
{
    $pdo = db();
    if ($reset) { save_setting('tnd_region_refill_cur', '0'); }
    $cur = (int)setting('tnd_region_refill_cur', '0');
    try { $rows = $pdo->query('SELECT id, branch, agency, region FROM tenders WHERE id > ' . $cur . ' ORDER BY id LIMIT ' . max(1, $batch))->fetchAll(); }
    catch (Throwable $e) { return ['done' => true, 'filled' => 0, 'scanned' => 0, 'last' => $cur]; }
    if (!$rows) return ['done' => true, 'filled' => 0, 'scanned' => 0, 'last' => $cur];
    $upd = $pdo->prepare('UPDATE tenders SET region = ? WHERE id = ?');
    $filled = 0; $last = $cur;
    foreach ($rows as $r) {
        $last = (int)$r['id'];
        if ($r['region'] === null || $r['region'] === '') {
            $rg = tnd_region([(string)$r['branch'], (string)$r['agency']]);
            if ($rg !== null) { $upd->execute([$rg, (int)$r['id']]); $filled++; }
            elseif ($r['region'] === null) { $upd->execute(['', (int)$r['id']]); } // علّمها متفحوصة
        }
    }
    save_setting('tnd_region_refill_cur', (string)$last);
    return ['done' => count($rows) < $batch, 'filled' => $filled, 'scanned' => count($rows), 'last' => $last];
}

/** المناطق الموجودة فعلًا في المنافسات النشطة، الأكتر الأول (للفلتر) */
function tnd_regions(int $limit = 20): array
{
    try { $st = db()->query("SELECT region r, COUNT(*) n FROM tenders WHERE deadline >= NOW() AND region IS NOT NULL AND region <> '' GROUP BY region ORDER BY n DESC LIMIT " . max(1, $limit));
        return array_column($st->fetchAll(), 'n', 'r'); } catch (Throwable $e) { return []; }
}

/** دولة المصدر (ISO-2): اعتماد=السعودية، مجلس المناقصات=البحرين... للفلترة والعرض. */
function tnd_src_country(string $src): string
{
    $m = ['etimad' => 'SA', 'etimad_free' => 'SA', 'tanafos' => 'SA', 'forsah' => 'SA', 'bahrain' => 'BH', 'uae' => 'AE', 'qatar' => 'QA', 'kuwait' => 'KW', 'oman' => 'OM', 'gcc' => ''];
    return $m[$src] ?? 'SA';
}
/** علم الدولة (إيموجي) حسب الكود. */
function tnd_country_flag(string $c): string
{
    $m = ['SA' => '🇸🇦', 'BH' => '🇧🇭', 'AE' => '🇦🇪', 'QA' => '🇶🇦', 'KW' => '🇰🇼', 'OM' => '🇴🇲', 'EG' => '🇪🇬', 'JO' => '🇯🇴', 'IQ' => '🇮🇶', 'LB' => '🇱🇧', 'SY' => '🇸🇾', 'PS' => '🇵🇸', 'YE' => '🇾🇪', 'LY' => '🇱🇾', 'TN' => '🇹🇳', 'DZ' => '🇩🇿', 'MA' => '🇲🇦', 'MR' => '🇲🇷', 'SD' => '🇸🇩', 'SO' => '🇸🇴', 'DJ' => '🇩🇯', 'KM' => '🇰🇲'];
    return $m[strtoupper($c)] ?? '';
}
/** أسماء الدول للعرض (عربي) مع العلم. */
function tnd_country_name(string $c, bool $flag = true): string
{
    $m = ['SA' => t('السعودية'), 'BH' => t('البحرين'), 'AE' => t('الإمارات'), 'QA' => t('قطر'), 'KW' => t('الكويت'), 'OM' => t('عُمان'), 'EG' => t('مصر'), 'JO' => t('الأردن'), 'IQ' => t('العراق'), 'LB' => t('لبنان'), 'SY' => t('سوريا'), 'PS' => t('فلسطين'), 'YE' => t('اليمن'), 'LY' => t('ليبيا'), 'TN' => t('تونس'), 'DZ' => t('الجزائر'), 'MA' => t('المغرب'), 'MR' => t('موريتانيا'), 'SD' => t('السودان'), 'SO' => t('الصومال'), 'DJ' => t('جيبوتي'), 'KM' => t('جزر القمر'), 'US' => t('الولايات المتحدة'), 'GB' => t('المملكة المتحدة'), 'DE' => t('ألمانيا'), 'FR' => t('فرنسا'), 'IT' => t('إيطاليا'), 'ES' => t('إسبانيا'), 'NL' => t('هولندا'), 'BE' => t('بلجيكا'), 'AT' => t('النمسا'), 'CH' => t('سويسرا'), 'SE' => t('السويد'), 'FI' => t('فنلندا'), 'DK' => t('الدنمارك'), 'NO' => t('النرويج'), 'CZ' => t('التشيك'), 'PL' => t('بولندا'), 'IE' => t('أيرلندا'), 'RU' => t('روسيا'), 'TW' => t('تايوان'), 'CN' => t('الصين'), 'JP' => t('اليابان'), 'KR' => t('كوريا الجنوبية'), 'IN' => t('الهند'), 'TR' => t('تركيا'), 'PK' => t('باكستان'), 'SG' => t('سنغافورة'), 'MY' => t('ماليزيا'), 'ID' => t('إندونيسيا'), 'CA' => t('كندا'), 'AU' => t('أستراليا')];
    $name = $m[$c] ?? (function_exists('country_name') ? country_name($c) : $c);
    $fl = $flag ? tnd_country_flag($c) : '';
    return $fl !== '' ? $fl . ' ' . $name : $name;
}

/** حفظ دفعة منافسات (بالشكل اللي اعتماد بيرجعه). بيرجع ['new' => n, 'updated' => n, 'skipped' => n] */
function tnd_ingest(string $src, array $items): array
{
    $pdo = db(); $new = 0; $up = 0; $skip = 0; $srcCountry = tnd_src_country($src);
    $sel = $pdo->prepare('SELECT id FROM tenders WHERE src = ? AND ext_id = ?');
    $ins = $pdo->prepare('INSERT INTO tenders (src, ext_id, country, ref, id_str, name, agency, branch, type, activity, booklet, published_at, inquiry_at, deadline, region, url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $upd = $pdo->prepare('UPDATE tenders SET country = ?, ref = ?, id_str = ?, name = ?, agency = ?, branch = ?, type = ?, activity = ?, booklet = ?, published_at = COALESCE(?, published_at), inquiry_at = COALESCE(?, inquiry_at), deadline = COALESCE(?, deadline), region = COALESCE(?, region), url = COALESCE(?, url), last_seen = NOW() WHERE id = ?');
    foreach ($items as $x) {
        if (!is_array($x)) { $skip++; continue; }
        $ext = (int)($x['tenderId'] ?? 0); $name = trim((string)($x['tenderName'] ?? ''));
        if ($ext <= 0 || $name === '') { $skip++; continue; }
        // دولة لكل عنصر لو المصدر متعدّد الدول (زي gcc)، وإلا دولة المصدر الثابتة
        $country = strtoupper(trim((string)($x['country'] ?? ''))) ?: $srcCountry;
        $agency = trim((string)($x['agencyName'] ?? '')); $branch = trim((string)($x['branchName'] ?? ''));
        // منطقة: حقل اعتماد الصريح لو موجود، وإلا من الفرع ثم الجهة (للسعودية فقط؛ باقي الدول NULL)
        $region = $country === 'SA' ? tnd_region([$x['regionName'] ?? '', $x['administrativeAreaName'] ?? '', $x['tenderAreaName'] ?? '', $x['branchRegionName'] ?? '', $branch, $agency]) : null;
        $v = [mb_substr((string)($x['referenceNumber'] ?? ''), 0, 40) ?: null, mb_substr((string)($x['tenderIdString'] ?? ''), 0, 80) ?: null, mb_substr($name, 0, 500),
            mb_substr($agency, 0, 255) ?: null, mb_substr($branch, 0, 255) ?: null, mb_substr(trim((string)($x['tenderTypeName'] ?? '')), 0, 80) ?: null,
            mb_substr(trim((string)($x['tenderActivityName'] ?? '')), 0, 255) ?: null, is_numeric($x['condetionalBookletPrice'] ?? null) ? (float)$x['condetionalBookletPrice'] : null,
            tnd_dt($x['submitionDate'] ?? ''), tnd_dt($x['lastEnqueriesDate'] ?? ''), tnd_dt_end($x['lastOfferPresentationDate'] ?? ''), $region,
            tnd_http((string)($x['url'] ?? '')) ?: null];
        if ($src === 'bahrain' && ($v[12] ?? '') !== '') { // رقم الصف في موقعهم يتغير مع كل سحب، فالهوية هي رابط المنافسة
            $bh = $bh ?? $pdo->prepare("SELECT MIN(id) FROM tenders WHERE src = 'bahrain' AND url = ?"); $bh->execute([$v[12]]); $id = $bh->fetchColumn(); $ext = crc32((string)$v[12]);
        } else { $sel->execute([$src, $ext]); $id = $sel->fetchColumn(); }
        if ($id) { $upd->execute(array_merge([$country], $v, [(int)$id])); $up++; }
        else { $ins->execute(array_merge([$src, $ext, $country], $v)); $new++; }
    }
    return ['new' => $new, 'updated' => $up, 'skipped' => $skip];
}

/** رابط ويب سليم من نص المصدر، أو فراغ: لا يُقبل javascript: ولا غيره */
function tnd_http(string $u): string { $u = trim($u); return mb_strlen($u) <= 500 && preg_match('~^https?://[^\s/]+~i', $u) ? $u : ''; }

/** رابط المنافسة في مصدرها، أو صفحتها العامة عندنا إن لم ينشر المصدر رابطًا */
function tnd_url(array $t): string { return tnd_src_url($t) ?: (!empty($t['id']) ? base_url() . '/' . url('tender', ['id' => (int)$t['id']]) : ''); }

/** رابط المنافسة في مصدرها (اعتماد: صفحة الزوار، دون تسجيل)، أو فراغ */
function tnd_src_url(array $t): string
{
    // المصادر غير اعتماد بتخزّن رابطها الأصلي؛ واعتماد يُبنى من المعرّف المشفّر أو الرقم المرجعي
    // فرصة: المسار الصح /marketplace/ مش /opportunity/ — نصلّح الروابط القديمة المخزّنة وقت العرض
    if (($u = tnd_http((string)($t['url'] ?? ''))) !== '') return str_replace('forsah.sa/opportunity/', 'forsah.sa/marketplace/', $u);
    if (($t['src'] ?? 'etimad') !== 'etimad' || (empty($t['id_str']) && empty($t['ref']))) return '';
    return !empty($t['id_str']) ? 'https://tenders.etimad.sa/Tender/DetailsForVisitor?STenderId=' . rawurlencode((string)$t['id_str']) : 'https://tenders.etimad.sa/Tender/AllTendersForVisitor?TenderRefNo=' . rawurlencode((string)$t['ref']);
}

/** نشاطات اعتماد الموجودة فعلًا في المنافسات النشطة، الأكتر الأول */
function tnd_activities(int $limit = 200): array
{
    try { $st = db()->query("SELECT TRIM(activity) a, COUNT(*) n FROM tenders WHERE deadline >= NOW() AND activity IS NOT NULL AND TRIM(activity) <> '' GROUP BY TRIM(activity) ORDER BY n DESC LIMIT " . max(1, $limit));
        return array_column($st->fetchAll(), 'n', 'a'); } catch (Throwable $e) { return []; }
}

/** النشاط الرئيسي: اعتماد بيكتب "رئيسي - فرعي" أو "رئيسي (..)-فرعي"، فبنجمّع على الرئيسي عشان مايتكررش */
function tnd_act_group(string $a): string
{
    $a = trim(preg_replace('/\s+/u', ' ', $a));
    if (preg_match('/^[^()]*\([^)]*\)/u', $a, $m)) return trim($m[0]);
    $p = preg_split('/\s+-\s*|\s*-\s+/u', $a); return trim((string)$p[0]) ?: $a;
}

/** كل النشاطات اللي ظهرت في أي منافسة (نشطة أو قديمة): [نشاط => ['act' => النشطة, 'all' => الكل]]، الأكتر نشاطًا الأول */
function tnd_activity_catalog(int $limit = 600): array
{
    try { $st = db()->query("SELECT TRIM(activity) a, SUM(deadline IS NULL OR deadline >= NOW()) act, COUNT(*) n FROM tenders WHERE activity IS NOT NULL AND TRIM(activity) <> '' GROUP BY TRIM(activity) ORDER BY act DESC, n DESC LIMIT " . max(1, $limit * 3));
        $o = []; foreach ($st->fetchAll() as $r) { $g = tnd_act_group((string)$r['a']); $o[$g]['act'] = ($o[$g]['act'] ?? 0) + (int)$r['act']; $o[$g]['all'] = ($o[$g]['all'] ?? 0) + (int)$r['n']; }
        uasort($o, function ($x, $y) { return [$y['act'], $y['all']] <=> [$x['act'], $x['all']]; }); return $o; } catch (Throwable $e) { return []; }
}

/** تنضيف كلمات المعرفة لما مفيش ذكاء اصطناعي: من غير "شركة تقنية:" و"ضمن حلول"، ومن غير الإنجليزي، وعبارات قصيرة بس */
function tnd_clean_phrase(string $w): string
{
    $w = trim(preg_replace('/\s+/u', ' ', preg_replace('/[()\[\]"«»]/u', ' ', $w)));
    if (strpos($w, ':') !== false || mb_strpos($w, '：') !== false) $w = trim((string)preg_replace('/^[^:：]*[:：]/u', '', $w));
    do { $w0 = $w; $w = trim((string)preg_replace('/^(ضمن|حلول|خدمات|خدمة|منتجات|منتج|شركة|مؤسسة|تقديم|نقدم)\s+/u', '', $w)); } while ($w !== $w0);
    $w = trim((string)preg_replace('/[A-Za-z][A-Za-z0-9&\-\.\s]*/u', '', $w)); // الإنجليزي (NGFW وأمثاله) مش بيتكتب في عناوين اعتماد
    return (mb_strlen($w) >= 3 && mb_strlen($w) <= 30 && substr_count($w, ' ') <= 2) ? $w : '';
}

/** كلمات البحث التلقائية: من الذكاء الاصطناعي (نشاطات + كلمات بلغة اعتماد)، أو من معرفة الشركة بعد التنضيف */
function tnd_kb_words(): array
{
    $ai = json_decode((string)setting('tnd_ai_' . (int)ws('id'), ''), true);
    if (is_array($ai) && ($ai['activities'] || $ai['keywords'])) return array_values(array_unique(array_merge((array)$ai['activities'], (array)$ai['keywords'])));
    $kb = function_exists('kb_get') ? kb_get((int)ws('id')) : []; $raw = [];
    foreach ([(string)($kb['company']['industry'] ?? ''), (string)($kb['frame_ref']['category'] ?? '')] as $v) foreach (preg_split('/[,،\/\n]+|\s+و(?=\S)/u', $v) as $p) $raw[] = $p;
    foreach ((array)($kb['services']['rows'] ?? []) as $r) $raw[] = (string)($r['name'] ?? '');
    $out = [];
    foreach ($raw as $w) { $w = tnd_clean_phrase($w); if ($w !== '') $out[tnd_norm($w)] = $w; }
    return array_values(array_slice($out, 0, 40));
}

/** عدد المنافسات المفتوحة التي تطابقها كل كلمة (مرور واحد على العناوين لكل الكلمات معًا) */
function tnd_word_counts(array $words, array $co = [], array $noEn = []): array
{
    $out = array_fill_keys($words, 0);
    try { $rows = db()->query('SELECT name, activity, country FROM tenders WHERE deadline >= NOW() OR deadline IS NULL ORDER BY deadline IS NULL, deadline LIMIT ' . TND_MAX)->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) { return $out; }
    foreach ($rows as $t) foreach (tnd_hits($t, $words, [], $co, $noEn) as $w) $out[$w]++;
    return $out;
}

/** إعدادات الشركة: كلمات من المعرفة (auto) + كلمات زودها المستخدم (add) - اللي قفلها (off)، واستبعاد، وأقل أيام متبقية */
function tnd_cfg(?array $v = null): array
{
    if ($v === null) { $v = json_decode((string)setting('tnd_cfg_' . (int)ws('id'), ''), true); $v = is_array($v) ? $v : []; }
    $c = ['add' => (array)($v['add'] ?? $v['words'] ?? []), 'off' => (array)($v['off'] ?? []), 'not' => (array)($v['not'] ?? []), 'min_days' => (int)($v['min_days'] ?? 2), 'freq' => in_array($v['freq'] ?? '', ['day', 'off'], true) ? (string)$v['freq'] : 'now', 'co' => array_values(array_filter(array_map('strval', (array)($v['co'] ?? [])), function ($x) { return (bool)preg_match('/^[A-Z]{2}$/', $x); }))];
    $c['add'] = array_map('strval', array_filter($c['add'], 'is_scalar')); if ((int)($v['v'] ?? 0) < 2) $c['add'] = preg_split('/[,،;\n]+/u', implode("\n", $c['add'])); // الحفظ القديم كان يجمع الكلمات بفواصل. الجديد مصفوفة، والنشاط الذي في اسمه فاصلة يبقى كاملًا
    $c['add'] = array_values(array_unique(array_filter(array_map('trim', $c['add']), 'strlen'))); $c['rem'] = !empty($v['rem']);
    $off = array_flip(array_map('tnd_norm', $c['off'])); $c['auto'] = tnd_kb_words(); $words = [];
    foreach (array_merge($c['auto'], $c['add']) as $w) { $k = tnd_norm($w); if ($k !== '' && !isset($off[$k])) $words[$k] = $w; }
    $c['words'] = array_values($words);
    $ai = json_decode((string)setting('tnd_ai_' . (int)ws('id'), ''), true); $c['noen'] = is_array($ai) && (int)($ai['v'] ?? 0) >= 2 ? (array)$ai['keywords'] : []; // كلمات الاقتراح الجديد لها مقابلها الإنجليزي الصريح، فلا تُترجم آليًا
    return $c;
}
function tnd_cfg_save(array $c): void { save_setting('tnd_cfg_' . (int)ws('id'), json_encode(tnd_cfg_pack($c), JSON_UNESCAPED_UNICODE)); }
/** تعديل الإعدادات على آخر نسخة محفوظة، بقفل: كلمتان تُضافان معًا من جهازين لا تضيع إحداهما */
function tnd_cfg_edit(callable $fn): void { setting_json_edit('tnd_cfg_' . (int)ws('id'), fn(array $v) => tnd_cfg_pack($fn(tnd_cfg($v)))); }
function tnd_cfg_pack(array $c): array
{
    return ['v' => 2, 'rem' => !empty($c['rem']) ? 1 : 0, 'add' => array_values(array_slice($c['add'], 0, 300)), 'off' => array_values(array_slice($c['off'], 0, 500)), 'not' => array_values(array_slice($c['not'], 0, 40)), 'min_days' => max(0, min(30, (int)$c['min_days'])), 'freq' => (string)($c['freq'] ?? 'now'), 'co' => array_values((array)($c['co'] ?? []))];
}

function tnd_words_clean($raw, int $max = 60): array
{
    $out = [];
    foreach (preg_split('/[\n,،]+/u', (string)$raw) as $w) { $w = mb_substr(trim($w), 0, 40); if ($w !== '' && mb_strlen(tnd_norm($w)) >= 2) $out[tnd_norm($w)] = $w; }
    return array_values(array_slice($out, 0, $max));
}

/** مفتاح المطابقة: نص موحد ومن غير "ال" و"وال" و"بال" و"لل" في أول كل كلمة، عشان "اعلان" تطابق "الاعلانات" */
function tnd_key(string $s): string
{
    $out = [];
    foreach (explode(' ', tnd_norm($s)) as $w) { if ($w === '') continue; do { $w0 = $w; $w = preg_replace('/^(وال|بال|فال|كال|لل|ال)(?=\p{L}{2})/u', '', $w); } while ($w !== $w0); $out[] = $w; }
    return implode(' ', $out);
}

/** نص العنوان والمجال بثلاث صور للمطابقة: بلا "ال"، وموحّد، ولاتيني. يُحسب مرة لكل نص في الطلب */
function tnd_hay(string $txt): array
{
    static $m = []; if (isset($m[$txt])) return $m[$txt]; if (count($m) > 12000) $m = [];
    return $m[$txt] = [' ' . tnd_key($txt) . ' ', ' ' . tnd_norm($txt) . ' ', preg_match('/[A-Za-z]/', $txt) ? ' ' . strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', ' ', $txt))) . ' ' : ''];
}
/** يجهّز أنماط المطابقة لقائمة كلمات: نمط واحد يستبعد أغلب العناوين، ثم نمط لكل كلمة */
function tnd_matcher(array $words, array $noEn): array
{
    $em = tnd_en_map(); $no = array_flip(array_map('tnd_norm', $noEn)); $l = []; $K = $N = $E = [];
    $pre = ' (?:[وبفلك]|ال|وال|بال|لل)?';
    foreach ($words as $w) {
        $w = (string)$w; $k = $n = ''; $ens = [];
        if (preg_match('/\p{Arabic}/u', $w)) { $k = preg_quote(tnd_key($w), '/'); $n = preg_quote(tnd_norm($w), '/'); if (!isset($no[tnd_norm($w)])) $ens = $em[tnd_norm($w)] ?? []; }
        else $ens = [$w]; // الإنجليزية بحدود كلمة كاملة: "PAM" لا تطابق "pamphlet"
        $ens = array_values(array_filter(array_map(function ($e) { return preg_quote(trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower((string)$e))), '/'); }, $ens), 'strlen'));
        $l[] = [$w, $k !== '' ? '/' . $pre . $k . '/u' : '', $n !== '' ? '/' . $pre . $n . '/u' : '', $ens ? '/ (?:' . implode('|', $ens) . ')(?:s|es)? /' : ''];
        if ($k !== '') $K[] = $k; if ($n !== '') $N[] = $n; $E = array_merge($E, $ens);
    }
    return ['l' => $l, 'K' => $K ? '/' . $pre . '(?:' . implode('|', $K) . ')/u' : '', 'N' => $N ? '/' . $pre . '(?:' . implode('|', $N) . ')/u' : '', 'E' => $E ? '/ (?:' . implode('|', $E) . ')(?:s|es)? /' : ''];
}
/**
 * الكلمات التي طابقتها المنافسة (فارغ = لا تناسب). المطابقة العربية من أول الكلمة: "اعلان" تطابق "الاعلانات".
 * $co = دول العمل (فارغ = كل الدول)، و$noEn = كلمات عربية لا يُبحث عن ترجمتها الآلية.
 */
function tnd_hits(array $t, array $words, array $not, array $co = [], array $noEn = []): array
{
    if (!$words || ($co && !in_array(strtoupper((string)($t['country'] ?? 'SA')) ?: 'SA', $co, true))) return [];
    static $c = []; $M = [];
    foreach ([$words, $not] as $i => $l) { $g = null; foreach ($c as $x) if ($x[0] === $l && $x[1] === $noEn) { $g = $x; break; } if (!$g) { $g = [$l, $noEn, $l ? tnd_matcher($l, $noEn) : null]; array_unshift($c, $g); $c = array_slice($c, 0, 6); } $M[$i] = $g[2]; }
    [$k, $n, $e] = tnd_hay($t['name'] . ' ' . ($t['activity'] ?? ''));
    $any = function ($m) use ($k, $n, $e) { return $m && (($m['K'] !== '' && preg_match($m['K'], $k)) || ($m['N'] !== '' && preg_match($m['N'], $n)) || ($e !== '' && $m['E'] !== '' && preg_match($m['E'], $e))); };
    if (!$any($M[0]) || $any($M[1])) return [];
    $hits = [];
    foreach ($M[0]['l'] as [$w, $rk, $rn, $re]) if (($rk !== '' && preg_match($rk, $k)) || ($rn !== '' && preg_match($rn, $n)) || ($re !== '' && $e !== '' && preg_match($re, $e))) $hits[] = $w;
    return $hits;
}

/** كلمات المطابقة لقائمة كاملة: تُحسب مرة لكل منافسة وتُحفظ. بصمة الاسم والنشاط والدولة مع كل نتيجة، فتغيّر أيها يعيد حسابها */
function tnd_hits_all(array $rows, array $cfg, string $set): array
{
    $sig = substr(sha1(json_encode([3, $cfg['words'], $cfg['not'], $cfg['co'], $cfg['noen']], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 12); $key = 'thits_' . (int)ws('id') . '_' . $set;
    $c = count($rows) > 200 ? mi_cache_get($key, 86400 * 7) : null; $old = ($c['s'] ?? '') === $sig ? (array)$c['h'] : []; $new = []; $miss = 0; $W = array_values($cfg['words']); $ix = array_flip($W);
    foreach ($rows as &$t) {
        $id = (int)$t['id']; $f = crc32($t['name'] . '|' . ($t['activity'] ?? '') . '|' . ($t['country'] ?? ''));
        if (isset($old[$id]) && $old[$id][0] === $f) { $new[$id] = $old[$id]; $t['hits'] = array_map(function ($i) use ($W) { return $W[$i]; }, $old[$id][1]); continue; }
        $miss++; $t['hits'] = tnd_hits($t, $cfg['words'], $cfg['not'], $cfg['co'], $cfg['noen']); $new[$id] = [$f, array_values(array_filter(array_map(function ($w) use ($ix) { return $ix[$w] ?? null; }, $t['hits']), 'is_int'))];
    }
    unset($t); if ($miss && count($rows) > 200) mi_cache_put($key, ['s' => $sig, 'h' => $new]);
    return $rows;
}

/** المنافسات اللي انتهى تقديمها خلال آخر كام يوم بتتعرض باهتة كـ"تحت التقييم" (اعتماد بيعدّها نشطة) */
const TND_EVAL_DAYS = 60;
const TND_MAX = 8000; // أقصى ما تحمّله القائمة، وتُحسب منه أرقام الكلمات أيضًا
const TND_ONE = "(t.src <> 'bahrain' OR t.id IN (SELECT MIN(id) FROM tenders WHERE src = 'bahrain' GROUP BY url))"; // نسخة واحدة من كل منافسة بحرينية

/**
 * الإعلان نفسه في أكثر من مصدر يُعدّ ويُعرض مرة واحدة في كل الصفحات (القائمة ومركز المؤشرات). المصدر الرسمي أولًا.
 * to: مكرر => أصل. also: أصل => مصادر المكرر. dl: موعد الأصل إن أعلنه المكرر وحده. skip: إعلانات تجريبية أو خارج المنطقة.
 */
function tnd_merge(): array
{
    static $M = null; if ($M !== null) return $M; $st = mi_stamp(); $c = mi_cache_get('tmerge', 21600); if ($c && ($c['st'] ?? '') === $st) return $M = $c;
    $R = ['st' => $st, 'to' => [], 'also' => [], 'dl' => [], 'skip' => []]; $seen = []; $url = [];
    foreach (db()->query("SELECT id, src, country, name, agency, ref, deadline, IF(src = 'bahrain', url, '') u FROM tenders ORDER BY (src LIKE 'f\\_%') ASC, (src = 'gcc') ASC, id ASC") as $t) {
        $id = (int)$t['id']; $s = (string)$t['src']; $co = strtoupper((string)$t['country']) ?: 'SA';
        if (!mi_arab($co) || preg_match('/do not bid|\btest \d{3,}|^[\d\s-]*test\b\s*-/i', (string)$t['name'])) { $R['skip'][$id] = 1; continue; }
        if ($t['u'] !== '') { if (isset($url[$t['u']])) { $R['to'][$id] = $url[$t['u']]; continue; } $url[$t['u']] = $id; }
        $dd = $t['deadline'] ? (int)floor(strtotime($t['deadline']) / 86400) : 0; $k = $co . '|' . md5(tnd_key((string)$t['name'])); $p = 0;
        $ag = tnd_agency_key((string)$t['agency']); $rf = mb_strtolower(trim((string)$t['ref'])); $long = mb_strlen((string)$t['name']) >= 30 && count(array_unique(explode(' ', tnd_key((string)$t['name'])))) >= 5;
        foreach ($seen[$k] ?? [] as $i => [$s1, $d1, $id1, $a1, $r1]) if ($s1 !== $s && (!$dd || !$d1 || abs($dd - $d1) <= 2) && ((strlen($rf) >= 5 && $rf === $r1) || tnd_same_agency($ag, $a1) || ($dd && $d1 && $long))) { $p = $id1; if (!$d1 && $dd) { $R['dl'][$id1] = $t['deadline']; $seen[$k][$i][1] = $dd; } break; } // الاسم كاملًا وموعد لا يتعارض، ومعهما الرقم المرجعي أو الجهة نفسها أو موعد معلن في الاثنين مع اسم طويل. عند الشك لا دمج
        if (!$p) { $seen[$k][] = [$s, $dd, $id, $ag, $rf]; continue; }
        $R['to'][$id] = $p; if (!in_array($s, $R['also'][$p] ?? [], true)) $R['also'][$p][] = $s;
    }
    mi_cache_put('tmerge', $R); return $M = $R;
}
/** كلمات الجهة المميزة، بلا «وزارة» و«الوطنية» وأمثالها */
function tnd_agency_key(string $s): array
{
    $g = array_flip(['وزاره', 'هييه', 'هيئه', 'شركه', 'موسسه', 'مؤسسه', 'اداره', 'امانه', 'بلديه', 'مديريه', 'مجموعه', 'مركز', 'عامه', 'عام', 'وطنيه', 'سعوديه', 'سعودي', 'مملكه', 'دوله', 'حكومه', 'في', 'و', 'of', 'the', 'and', 'for', 'ministry', 'authority', 'company', 'co', 'general', 'national', 'department', 'government', 'saudi', 'ltd', 'llc']);
    return array_values(array_unique(array_filter(explode(' ', mb_strtolower(tnd_key($s))), function ($w) use ($g) { return mb_strlen($w) > 1 && !isset($g[$w]); })));
}
function tnd_same_agency(array $a, array $b): bool { return $a && $b && !(count($a) <= count($b) ? array_diff($a, $b) : array_diff($b, $a)); }
/** يطبّق الدمج على صفوف القائمة: يحذف المكرر، وينقل علامة الشركة إلى الأصل */
function tnd_merge_rows(array $rows): array
{
    $M = tnd_merge(); $mk = []; static $memo = []; $w = (int)ws('id'); $all = ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && ($_GET['p'] ?? '') === 'tenders' ? ($memo[$w] ?? null) : null; // صفحة المنافسات تستدعيها للنشطة ثم للمغلقة
    if ($all === null) { $st = db()->prepare('SELECT tender_id, status, note, lead_id FROM tender_marks WHERE workspace_id = ?'); $st->execute([$w]); $all = $memo[$w] = $st->fetchAll(); }
    foreach ($all as $m) if (isset($M['to'][$m['tender_id']])) $mk[$M['to'][$m['tender_id']]] = $m;
    $out = [];
    foreach ($rows as $t) { $id = (int)$t['id']; if (isset($M['to'][$id]) || isset($M['skip'][$id])) continue;
        if (empty($t['deadline']) && isset($M['dl'][$id])) $t['deadline'] = $M['dl'][$id]; $t['also'] = $M['also'][$id] ?? [];
        if (isset($mk[$id])) { if (!$t['mark']) $t['mark'] = $mk[$id]['status']; if (empty($t['mnote'])) $t['mnote'] = $mk[$id]['note']; if (empty($t['lead_id'])) $t['lead_id'] = $mk[$id]['lead_id']; }
        $out[] = $t; }
    return $out;
}
/** عدد ما انتهى تقديمه قريبًا (تحت التقييم) كاملًا، بلا حد القائمة وبلا المخفي */
function tnd_eval_count(): int
{
    $M = tnd_merge(); $st = db()->prepare("SELECT t.id FROM tenders t LEFT JOIN tender_marks m ON m.tender_id = t.id AND m.workspace_id = ? WHERE t.deadline <= ? AND t.deadline > ? AND COALESCE(m.status, '') <> 'hidden'");
    $st->execute([(int)ws('id'), date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() - 86400 * TND_EVAL_DAYS)]); $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) if (!isset($M['to'][$id]) && !isset($M['skip'][$id])) $n++; return $n;
}

/** المنافسات النشطة المطابقة (أو كلها لو $all) مع حالة الشركة. الأقرب ميعادًا الأول */
function tnd_list(bool $all = false, int $limit = 400): array
{
    $cfg = tnd_cfg(); $wid = (int)ws('id'); if (function_exists('tb_db')) tb_db();
    $from = date('Y-m-d H:i:s', $all ? time() - 86400 * TND_EVAL_DAYS : time() + 86400 * max(0, (int)$cfg['min_days'])); // في عرض الكل: اللي انتهى تقديمها قريب = تحت التقييم
    $st = db()->prepare('SELECT t.id, t.src, t.ext_id, t.ref, t.id_str, t.name, t.agency, t.branch, t.type, t.activity, t.booklet, t.published_at, t.inquiry_at, t.deadline, t.first_seen, t.last_seen, t.region, t.country, t.url, t.bids_st, t.bids_n, m.status mark, m.note mnote, m.lead_id FROM tenders t LEFT JOIN tender_marks m ON m.tender_id = t.id AND m.workspace_id = ? WHERE ' . TND_ONE . ' AND (t.deadline IS NULL OR t.deadline >= ?) ORDER BY COALESCE(t.deadline < NOW(), 0), IF(t.deadline < NOW(), 0, t.deadline IS NULL), IF(t.deadline < NOW(), NULL, t.deadline), t.deadline DESC LIMIT ' . TND_MAX); // النشطة أولًا، ثم ما تحت التقييم (الأحدث انتهاءً أولًا)
    $st->execute([$wid, $from]); $out = [];
    foreach (tnd_hits_all(tnd_merge_rows($st->fetchAll()), $cfg, $all ? 'a' : 'm') as $t) {
        if (!$all && !$t['hits'] && !$t['mark']) continue;
        if ($t['mark'] === 'hidden' && !$all) continue;
        $out[] = $t; if (count($out) >= $limit) break;
    }
    return $out;
}

/** منافسات أُغلقت، تطابق مجال الشركة، وعُرف المتقدمون إليها. الأحدث أولًا وبلا حد زمني */
function tnd_with_bids(int $limit = 1000): array
{
    $cfg = tnd_cfg(); tb_db(); $out = [];
    $st = db()->prepare('SELECT t.id, t.src, t.ext_id, t.ref, t.id_str, t.name, t.agency, t.branch, t.type, t.activity, t.booklet, t.published_at, t.inquiry_at, t.deadline, t.first_seen, t.last_seen, t.region, t.country, t.url, t.bids_st, t.bids_n, m.status mark, m.note mnote, m.lead_id FROM tenders t LEFT JOIN tender_marks m ON m.tender_id = t.id AND m.workspace_id = ? WHERE ' . TND_ONE . ' AND t.bids_st IN (1, 2) AND t.bids_n > 0 AND t.deadline < ? ORDER BY t.deadline DESC LIMIT 6000');
    $st->execute([(int)ws('id'), date('Y-m-d H:i:s')]);
    foreach (tnd_hits_all(tnd_merge_rows($st->fetchAll()), $cfg, 'b') as $t) { if ($t['mark'] === 'hidden') continue; if (!$t['hits']) continue; $out[] = $t; if (count($out) >= $limit) break; }
    return $out;
}

/** المنافسات اللي الشركة علّمت عليها (حتى لو ميعادها فات) */
function tnd_marked(string $status): array
{
    $st = db()->prepare('SELECT t.id, t.src, t.ext_id, t.ref, t.id_str, t.name, t.agency, t.branch, t.type, t.activity, t.booklet, t.published_at, t.inquiry_at, t.deadline, t.first_seen, t.last_seen, t.region, t.country, t.url, t.bids_st, t.bids_n, m.status mark, m.note mnote, m.lead_id FROM tender_marks m JOIN tenders t ON t.id = m.tender_id WHERE m.workspace_id = ? AND m.status = ? ORDER BY t.deadline DESC LIMIT 2000');
    $st->execute([(int)ws('id'), $status]); return array_map(function ($t) { $t['hits'] = []; return $t; }, $st->fetchAll());
}

function tnd_mark(int $tid, string $status, ?string $note = null, ?int $leadId = null): void
{
    $wid = (int)ws('id'); $M = tnd_merge(); if (isset($M['to'][$tid])) $tid = (int)$M['to'][$tid];
    foreach (array_keys($M['to'], $tid, true) as $dup) db()->prepare("UPDATE tender_marks SET status = '' WHERE workspace_id = ? AND tender_id = ?")->execute([$wid, $dup]); // علامة واحدة للإعلان المدموج
    if ($status === '') { db()->prepare('DELETE FROM tender_marks WHERE workspace_id = ? AND tender_id = ? AND lead_id IS NULL')->execute([$wid, $tid]); db()->prepare("UPDATE tender_marks SET status = '' WHERE workspace_id = ? AND tender_id = ? AND lead_id IS NOT NULL")->execute([$wid, $tid]); return; } // الربط بالعميل يفضل
    db()->prepare('INSERT INTO tender_marks (workspace_id, tender_id, status, note, lead_id) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status), note = COALESCE(VALUES(note), note), lead_id = COALESCE(VALUES(lead_id), lead_id)')
        ->execute([$wid, $tid, $status, $note, $leadId]);
}

/** حالة السحّاب: آخر مرة وصلت بيانات، ومتأخرة ولا لأ */
function tnd_health(): array
{
    $last = max((string)setting('tenders_last_ingest', ''), (string)setting('tenders_pulled_at', '')); // سحب ناجح بلا جديد يعني أن البيانات حديثة
    $age = $last !== '' ? time() - strtotime($last . ' UTC') : null;
    $n = 0; try { $n = (int)db()->query('SELECT COUNT(*) FROM tenders WHERE deadline IS NULL OR deadline >= NOW()')->fetchColumn(); } catch (Throwable $e) {}
    return ['last' => $last, 'age' => $age, 'stale' => $age === null || $age > 8 * 3600, 'active' => $n, 'stats' => json_decode((string)setting('tenders_last_stats', ''), true) ?: []];
}

/** التشغيل الدوري: تنبيه واحد بعدد المنافسات الجديدة المطابقة من آخر مرة */
function tnd_tick(): int
{
    if (!function_exists('crm_notify') || !module_enabled('crm') || !module_enabled('tenders')) return 0;
    $wid = (int)ws('id'); $cfg = tnd_cfg(); if ($cfg['rem'] && function_exists('tw_remind')) { try { tw_remind(); } catch (Throwable $e) { error_log('tender remind: ' . $e->getMessage()); } }
    if (!$cfg['words'] && $cfg['freq'] !== 'off') return 0;
    $since = (string)setting('tnd_seen_' . $wid, '');
    if ($since === '') { save_setting('tnd_seen_' . $wid, date('Y-m-d H:i:s')); return 0; } // أول مرة: من دلوقتي، من غير ما نغرق الناس بالقديم
    if ($cfg['freq'] === 'off') { save_setting('tnd_seen_' . $wid, date('Y-m-d H:i:s')); return 0; } // متوقف: نتابع الوقت حتى لا يصل القديم دفعة واحدة عند إعادة التشغيل
    if ($cfg['freq'] === 'day' && strtotime($since) > time() - 23 * 3600 - 1800) return 0; // مرة يوميًّا: يتجمع الجديد حتى يكتمل اليوم
    $now = date('Y-m-d H:i:s'); // قبل القراءة: ما يصل أثناءها يدخل في التنبيه التالي ولا يضيع
    $hit = tnd_new_between($since, $now);
    save_setting('tnd_seen_' . $wid, $now);
    if (!$hit) return 0;
    crm_notify(null, null, 'tender', count($hit) === 1 ? ['منافسة جديدة تناسبك: %s', mb_substr($hit[0]['name'], 0, 120), '#' . (int)$hit[0]['id']] : ['منافسات جديدة تناسبك: %s. أولها: %s', count($hit), mb_substr($hit[0]['name'], 0, 100), '~' . strtotime($since) . '-' . strtotime($now)]);
    return count($hit);
}
/** ما وصل في هذه المدة ويطابق كلمات الشركة: ما يعدّه التنبيه هو ما تعرضه الصفحة عند فتحه */
function tnd_new_between(string $from, string $to): array
{
    $cfg = tnd_cfg();
    $st = db()->prepare('SELECT t.id, t.name, t.activity, t.country FROM tenders t WHERE ' . TND_ONE . ' AND t.first_seen >= ? AND t.first_seen < ? AND (t.deadline IS NULL OR t.deadline >= ?) ORDER BY t.first_seen'); $st->execute([$from, $to, date('Y-m-d H:i:s', strtotime($to) + 86400 * max(0, (int)$cfg['min_days']))]);
    return array_values(array_filter($st->fetchAll(), fn($t) => (bool)tnd_hits($t, $cfg['words'], $cfg['not'], $cfg['co'], $cfg['noen'])));
}
/** «منذ ساعة»، «منذ ساعتين»، «منذ 3 ساعات» */
function tnd_ago(?int $sec): string
{
    if ($sec === null) return t('لم تصل بيانات بعد');
    [$n, $f] = $sec < 3600 ? [max(1, intdiv($sec, 60)), ['منذ دقيقة', 'منذ دقيقتين', 'منذ %s دقائق', 'منذ %s دقيقة']] : ($sec < 86400 ? [intdiv($sec, 3600), ['منذ ساعة', 'منذ ساعتين', 'منذ %s ساعات', 'منذ %s ساعة']] : [intdiv($sec, 86400), ['منذ يوم', 'منذ يومين', 'منذ %s أيام', 'منذ %s يومًا']]);
    return $n === 1 ? t($f[0]) : ($n === 2 ? t($f[1]) : t($n % 100 >= 3 && $n % 100 <= 10 ? $f[2] : $f[3], $n));
}

/* ---------- مصدر جاهز: Apify (Etimad Tender Radar) - من غير سيرفر ولا متصفح عندنا ---------- */

function tnd_apify_base(): string { return rtrim((string)(getenv('APIFY_BASE') ?: 'https://api.apify.com'), '/'); }
/** الخدمات المدعومة: الأرخص (بيكفيها الرصيد المجاني 5 دولار/شهر للجديد بس) والأغنى بالبيانات */
function tnd_apify_actors(): array
{
    return ['publicmoney~etimad-tender-scraper' => ['Etimad Tender Scraper', t('الأرخص: 0.002 دولار للمنافسة، الجديد كل يوم بيكفيه رصيد Apify المجاني. من غير الفرع وسعر الكراسة.')],
        'dottti~etimad-tender-radar' => ['Etimad Tender Radar', t('بيانات كاملة (الفرع والكراسة والمواعيد): 0.005 دولار للمنافسة.')]];
}
/** اتصال Apify من التكاملات: أول شركة ربطته (مدير المنصة الأول). البيانات نفسها عامة لكل الشركات */
function tnd_apify_conn(): ?array
{
    static $c = false; if ($c !== false) return $c;
    try {
        $st = db()->query("SELECT c.workspace_id FROM connectors c JOIN workspaces w ON w.id = c.workspace_id WHERE c.provider = 'apify' AND COALESCE(w.status, 'active') = 'active' ORDER BY (w.created_by IN (SELECT id FROM users WHERE role = 'admin')) DESC, c.id LIMIT 1");
        $wid = (int)$st->fetchColumn(); $c = $wid ? (connections('apify', $wid)[0] ?? null) : null;
    } catch (Throwable $e) { $c = null; }
    return $c;
}
function tnd_apify_actor(): string { $a = (string)(tnd_apify_conn()['credentials']['actor'] ?? ''); return isset(tnd_apify_actors()[$a]) ? $a : 'publicmoney~etimad-tender-scraper'; }
/** قرار المالك (28/12/2026): لا شيء في المنصة يعمل عبر Apify. كل ما يعتمد عليه يتوقف من هنا، ويبقى ما جُمع محفوظًا */
function tnd_apify_on(): bool { return false; }

/**
 * حد تشغيلات Apify لكل شركة في الشهر: مفتاح Apify واحد للمنصة كلها، فمن غير حد شركة واحدة ممكن تصرف فاتورة المنصة.
 * الافتراضي 3000 تشغيلة/شهر (يتغير من إعداد apify_cap_default أو apify_cap_{رقم الشركة}). شغل المنصة نفسها (المنافسات الحكومية) مش محسوب.
 */
function apify_cap(int $wid): int { $v = setting('apify_cap_' . $wid, ''); return $v !== '' ? max(0, (int)$v) : max(0, (int)setting('apify_cap_default', '3000')); }
function apify_used(int $wid): int { return (int)setting('apify_runs_' . $wid . '_' . date('Ym'), '0'); }
/** قبل أي تشغيلة مدفوعة: بترمي استثناء لو الشركة وصلت حدها، وبتعدّ لو لأ */
function apify_charge(): void
{
    $wid = (int)(function_exists('ws') ? ws('id') : 0); if ($wid <= 0) return;
    ai_lock('apify', $wid, 5); // العدّ والحفظ معًا: تشغيلتان في اللحظة نفسها تُحسبان اثنتين
    try {
    $used = (int)tnd_live('apify_runs_' . $wid . '_' . date('Ym')); $cap = apify_cap($wid);
    if ($used >= $cap) {
        $k = 'apify_cap_hit_' . $wid . '_' . date('Ym');
        if (setting($k, '') === '' && function_exists('crm_notify')) { save_setting($k, '1'); try { crm_notify(null, null, 'apify', ['بلغت متابعة المنافسين حدّها الشهري (%s تشغيلة). المتابعة متوقفة حتى بداية الشهر القادم أو رفع الحد.', $cap]); } catch (Throwable $e) {} }
        throw new RuntimeException(t('بلغت متابعة المنافسين حدّها الشهري (%s تشغيلة). تواصل مع إدارة المنصة لرفع الحد.', $cap));
    }
    save_setting('apify_runs_' . $wid . '_' . date('Ym'), (string)($used + 1));
    } finally { ai_unlock('apify', $wid); }
}

function tnd_apify_req(string $method, string $path, ?array $body = null, ?string $tok = null): array
{
    if (!tnd_apify_on()) throw new RuntimeException(t('أوقفنا Apify في المنصة، ولم يعد أي شيء يعمل عبره.'));
    $isLaunch = $method === 'POST' && preg_match('~/runs(\?|$)|/run-sync~', $path);
    if ($isLaunch && strpos($path, '/acts/' . rawurlencode(tnd_apify_actor()) . '/') === false) apify_charge(); // تشغيلة مدفوعة (سحب المناقصات على مستوى المنصة مابيتحسبش على شركة)
    $tok = $tok ?? (string)(tnd_apify_conn()['credentials']['api_key'] ?? ''); if ($tok === '') throw new RuntimeException(t('اربط Apify من التكاملات الأول.'));
    $payload = $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE) : null;
    $waits = [4, 8, 12]; // لو Apify وصل أقصى عدد تشغيلات متزامنة: نستنى ونعيد (التشغيلات القديمة بتخلص وتفضّي أماكن) بدل الفشل الفوري على الكل
    for ($att = 0; ; $att++) {
        $ch = net_curl_init(tnd_apify_base() . $path);
        $h = ['Accept: application/json', 'Authorization: Bearer ' . $tok];
        if ($payload !== null) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, $payload); }
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $h]);
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        if ($raw === false) throw new RuntimeException(net_friendly('Apify', (string)$err));
        $d = json_decode((string)$raw, true);
        if ($code === 401 || $code === 403) throw new RuntimeException(t('مفتاح Apify غلط أو مالوش صلاحية.'));
        if ($code >= 400) {
            $msg = is_array($d) ? (string)($d['error']['message'] ?? $d['error']['type'] ?? $code) : (string)$code;
            $isConc = stripos($msg, 'concurrent') !== false; // "exceed your limit of N concurrent Actor runs"
            if ($isLaunch && $isConc && $att < count($waits)) { sleep($waits[$att]); continue; }
            if ($isConc) throw new RuntimeException(t('بلغت Apify أقصى عدد من التشغيلات المتزامنة. حاول بعد دقيقة، أو ارفع باقة Apify.'));
            throw new RuntimeException('Apify: ' . $msg);
        }
        return is_array($d) ? $d : [];
    }
}

/** كلمات البحث المدفوع للشركة الحالية: عربية فقط (عناوين اعتماد)، الأكثر نتائج أولًا، بحد ثابت حتى لا تزيد التكلفة مع طول القائمة */
function tnd_paid_words(int $max): array
{
    $c = tnd_cfg(); $w = array_values(array_filter($c['words'], function ($x) { return mb_strlen(tnd_norm($x)) >= 2 && (bool)preg_match('/\p{Arabic}/u', $x); }));
    if (count($w) > $max) { $n = tnd_word_counts($w, [], $c['noen']); $pos = array_flip($w); usort($w, function ($a, $b) use ($n, $pos) { return ($n[$b] <=> $n[$a]) ?: ($pos[$a] <=> $pos[$b]); }); }
    return array_slice($w, 0, $max);
}

/** كلمات السحب: اتحاد كلمات البحث والمجالات لكل الشركات النشطة. السحب بيبقى عليها بس عشان Apify بيحاسب على كل منافسة */
function tnd_pull_words(int $max = 80): array
{
    $out = $lists = []; $prev = $GLOBALS['__ws_override'] ?? null;
    try {
        foreach (db()->query("SELECT * FROM workspaces WHERE COALESCE(status, 'active') = 'active'")->fetchAll() as $w) {
            $GLOBALS['__ws_override'] = $w;
            $lists[] = tnd_paid_words(30);
        }
        // بالدور بين الشركات، حتى لا تأخذ شركة كثيرة الكلمات حصة غيرها
        for ($i = 0; $i < 30; $i++) foreach ($lists as $l) if (isset($l[$i])) { $k = tnd_norm($l[$i]); if (!isset($out[$k])) $out[$k] = $l[$i]; }
    } catch (Throwable $e) {}
    if ($prev === null) unset($GLOBALS['__ws_override']); else $GLOBALS['__ws_override'] = $prev;
    return array_values(array_slice($out, 0, $max));
}

/** يبدأ تشغيلة. full = كل المنافسات المفتوحة (أول مرة)، وإلا الجديد من آخر يومين */
function tnd_apify_start(bool $full): string
{
    if (defined('DEMO_MODE') && DEMO_MODE) { if (function_exists('demo_tenders_ensure')) demo_tenders_ensure(); return ''; }
    $words = tnd_pull_words(); if (!$words) throw new RuntimeException(t('أضف كلمات بحث أو مجالات أولًا: يتم السحب عليها فقط لتوفير الرصيد.'));
    if (tnd_apify_actor() === 'dottti~etimad-tender-radar') {
        // بيحاسب على المنافسات اللي عدّت الفلتر بس
        $in = ['keywords' => $words, 'matchMode' => 'any', 'onlyOpen' => true, 'maxItems' => $full ? 1500 : 300];
        if (!$full) $in['publishDateId'] = '2'; // منذ يومين: بيغطي يوم كامل لو تشغيلة فاتت
        $kw = '';
    } else {
        // الخدمة الأرخص بتاخد كلمة واحدة في التشغيلة: طابور كلمات، كل تشغيلة بكلمة
        $q = json_decode((string)setting('tenders_apify_queue', ''), true);
        if (!is_array($q) || !$q) { $q = $words; }
        $kw = (string)array_shift($q); save_setting('tenders_apify_queue', json_encode(array_values($q), JSON_UNESCAPED_UNICODE));
        $in = ['keyword' => $kw, 'maxItems' => $full ? 100 : 25];
    }
    try { $r = tnd_apify_req('POST', '/v2/acts/' . rawurlencode(tnd_apify_actor()) . '/runs', $in);
    $id = (string)($r['data']['id'] ?? ''); if ($id === '') throw new RuntimeException(t('Apify مارجعش رقم التشغيلة.')); }
    catch (Throwable $e) { if (isset($q) && $kw !== '') { array_unshift($q, $kw); save_setting('tenders_apify_queue', json_encode(array_values($q), JSON_UNESCAPED_UNICODE)); } throw $e; } // الكلمة ترجع للطابور
    save_setting('tenders_apify_run', json_encode(['id' => $id, 'full' => $full, 'kw' => $kw, 'at' => gmdate('c')], JSON_UNESCAPED_UNICODE));
    return $id;
}

/** شكل Apify → شكل اعتماد اللي tnd_ingest بيفهمه */
function tnd_apify_map(array $x): array
{
    // الخدمتين أسماء حقولهم مختلفة شوية
    $u = (string)($x['url'] ?? $x['tenderUrl'] ?? ''); $sid = '';
    if ($u !== '' && preg_match('/[?&]STenderId=([^&]+)/', $u, $m)) $sid = rawurldecode($m[1]);
    $id = (int)($x['tenderId'] ?? 0); if ($id <= 0) $id = (int)preg_replace('/\D/', '', (string)($x['referenceNumber'] ?? '')); // من غير tenderId: الرقم المرجعي (أرقام بس) كمعرّف
    if (!isset($x['tenderActivityName']) && isset($x['tenderActivity'])) $x['tenderActivityName'] = $x['tenderActivity'];
    if (!isset($x['tenderTypeName']) && isset($x['tenderType'])) $x['tenderTypeName'] = $x['tenderType'];
    return ['tenderId' => $id, 'referenceNumber' => $x['referenceNumber'] ?? '', 'tenderName' => $x['tenderName'] ?? '', 'agencyName' => $x['agencyName'] ?? '', 'branchName' => $x['branchName'] ?? '',
        'tenderTypeName' => $x['tenderTypeName'] ?? '', 'tenderActivityName' => $x['tenderActivityName'] ?? '', 'tenderIdString' => $sid, 'condetionalBookletPrice' => $x['conditionalBookletPriceSar'] ?? ($x['condetionalBookletPrice'] ?? null),
        'submitionDate' => $x['submitionDate'] ?? '', 'lastEnqueriesDate' => $x['lastEnqueriesDate'] ?? '', 'lastOfferPresentationDate' => $x['lastOfferPresentationDate'] ?? ''];
}

/** لو فيه تشغيلة خلصت: نجيب نتايجها ونحفظها. بيرجع null (لسه شغالة/مفيش) أو نتيجة الحفظ */
function tnd_apify_collect(): ?array
{
    $run = json_decode((string)setting('tenders_apify_run', ''), true); if (empty($run['id'])) return null;
    $r = tnd_apify_req('GET', '/v2/actor-runs/' . rawurlencode($run['id'])); $st = (string)($r['data']['status'] ?? '');
    if (in_array($st, ['READY', 'RUNNING'], true)) return null;
    if ($st !== 'SUCCEEDED') { save_setting('tenders_apify_run', ''); save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'apify', 'new' => 0, 'updated' => 0, 'skipped' => 0, 'note' => 'error: Apify run ' . $st])); return ['new' => 0, 'updated' => 0, 'skipped' => 0, 'error' => $st]; }
    $ds = (string)($r['data']['defaultDatasetId'] ?? ''); $tot = ['new' => 0, 'updated' => 0, 'skipped' => 0];
    for ($off = 0; $off < 5000; $off += 500) {
        $items = tnd_apify_req('GET', '/v2/datasets/' . rawurlencode($ds) . '/items?clean=1&format=json&limit=500&offset=' . $off);
        if (!$items || !isset($items[0])) break;
        $res = tnd_ingest('etimad', array_map('tnd_apify_map', $items)); foreach ($tot as $k => $v) $tot[$k] += $res[$k];
        if (count($items) < 500) break;
    }
    save_setting('tenders_apify_run', ''); // بعد ما النتايج اتجابت كلها: لو جلب وقع، المرة الجاية تعيد
    if ($tot['new'] + $tot['updated'] > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'apify' . (!empty($run['full']) ? ' (full)' : '')] + $tot + ['note' => '']));
    $q = json_decode((string)setting('tenders_apify_queue', ''), true); if (!empty($run['full']) && (!is_array($q) || !$q)) save_setting('tenders_apify_full_done', gmdate('Y-m-d'));
    return $tot;
}

/** التشغيل الدوري (على مستوى المنصة): يلم التشغيلة اللي خلصت، ويبدأ تشغيلة اليوم مرة واحدة */
/** قفل واحد لجمع/بدء تشغيلات Apify (الكرون وصفحة المالك مايشتغلوش في نفس الوقت) */
function tnd_apify_lock(): bool { try { return (int)db()->query("SELECT GET_LOCK('tnd_apify', 0)")->fetchColumn() === 1; } catch (Throwable $e) { return true; } }
/* ---------- اعتماد مباشر: سحب المنافسات مجانًا من tenders.etimad.sa (من غير Apify ولا متصفح) ----------
 * الواجهة العامة AllSupplierTendersForVisitorAsync بترجّع JSON لو الطلب جاله User-Agent متصفح حقيقي.
 * بيغذّي نفس tnd_ingest('etimad', ...) اللي Apify بيغذّيه، فالدمج والفلترة الحالية تشتغل زي ما هي.
 * ملاحظات مهمة من سلوك اعتماد: الصفحات لازم تتقرا بالترتيب من صفحة 1، وتقف لما الصفحة ترجع أقل من 24 صف. */
function tnd_etimad_base(): string { return rtrim((string)(getenv('ETIMAD_BASE') ?: 'https://tenders.etimad.sa'), '/'); }

/** طلب لواجهة اعتماد العامة. بيرجّع مصفوفة الصفوف (data)، أو بيرمي استثناء لو اتحجب/فشل. */
function tnd_etimad_req(array $params): array
{
    $url = tnd_etimad_base() . '/Tender/AllSupplierTendersForVisitorAsync?' . http_build_query($params);
    $ch = net_curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 12, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36',
            'Accept: application/json, text/plain, */*', 'Accept-Language: ar,en;q=0.9',
            'X-Requested-With: XMLHttpRequest', 'Referer: ' . tnd_etimad_base() . '/Tender/AllTendersForVisitor',
        ],
    ]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    foreach ([12, 30] as $w) { if ($code !== 429 || PHP_SAPI !== 'cli') break; sleep($w); $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); } // يطلب الموقع التمهّل: ننتظر ثم نعيد
    $err = curl_error($ch); curl_close($ch);
    if ($raw === false) throw new RuntimeException('etimad: ' . $err);
    if ($code === 400) throw new RuntimeException('etimad: HTTP 400 (paging)'); // قراءة صفحة برّه الترتيب
    if ($code !== 200) throw new RuntimeException('etimad: HTTP ' . $code);
    $s = ltrim((string)$raw);
    if ($s === '' || $s[0] === '<') throw new RuntimeException('etimad: blocked'); // صفحة تحدٍّ (anti-bot) بدل JSON
    $j = json_decode($s, true);
    if (!is_array($j)) throw new RuntimeException('etimad: bad json');
    return is_array($j['data'] ?? null) ? $j['data'] : [];
}

/** سحب المنافسات في نافذة زمنية، صفحة صفحة بالترتيب. $win: 1=أي وقت 2=يومين 3=أسبوع 4=شهر 5=3 شهور */
function tnd_etimad_pull_rows(int $win, int $maxPages): array
{
    $rows = []; $size = 24;
    for ($pg = 1; $pg <= $maxPages; $pg++) {
        $batch = tnd_etimad_req(['PageSize' => $size, 'PageNumber' => $pg, 'PublishDateId' => $win, 'TenderCategory' => 0]);
        foreach ($batch as $r) if (is_array($r)) $rows[] = $r;
        if (count($batch) < $size) break; // آخر صفحة
        usleep(900000); // ~0.9ث بين الصفحات (طلب واحد ورا التاني)
    }
    return $rows;
}

function tnd_etimad_on(): bool { return (string)(getenv('TND_ETIMAD_OFF') ?: '') !== '1'; }

/** تشغيل يومي مجاني من اعتماد مباشرة (على مستوى المنصة). بيرجّع وصف قصير للنتيجة. */
function tnd_etimad_tick(): string
{
    if (!tnd_etimad_on()) return '';
    $today = gmdate('Y-m-d');
    if (!tnd_pull_due('etimad')) return '';
    if (!tnd_apify_lock()) return 'busy'; // نفس القفل: مايتعارضش مع Apify
    try {
        $first = (string)setting('tenders_etimad_full_done', '') === '';
        $rows = tnd_etimad_pull_rows($first ? 4 : 3, $first ? 100 : 40); // أول مرة: آخر شهر (لحد 1440)، بعدها: آخر يومين
        $res = tnd_ingest('etimad', $rows);
        if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
        tnd_pull_stamp('etimad');
        if ($first && $rows) save_setting('tenders_etimad_full_done', $today);
        save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'etimad' . ($first ? ' (full)' : '')] + $res + ['note' => '']));
        return 'etimad+' . $res['new'];
    } catch (Throwable $e) {
        save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'etimad', 'new' => 0, 'updated' => 0, 'skipped' => 0, 'note' => 'error: ' . mb_substr($e->getMessage(), 0, 160)]));
        return 'error:' . mb_substr($e->getMessage(), 0, 60);
    } finally {
        try { db()->query("SELECT RELEASE_LOCK('tnd_apify')"); } catch (Throwable $e) {}
    }
}

/** سحب تعويضي: نافذة كاملة ($win: 5 = آخر 3 شهور) صفحة صفحة بالترتيب، وبيحفظ كل 20 صفحة. بيرجّع ملخص. */
function tnd_etimad_backfill(int $win = 5, int $maxPages = 400): array
{
    if (!tnd_apify_lock()) return ['error' => 'busy'];
    $tot = ['pages' => 0, 'rows' => 0, 'new' => 0, 'updated' => 0, 'error' => ''];
    try {
        $buf = []; $size = 24;
        for ($pg = 1; $pg <= $maxPages; $pg++) {
            $batch = [];
            for ($try = 0; $try < 3; $try++) { try { $batch = tnd_etimad_req(['PageSize' => $size, 'PageNumber' => $pg, 'PublishDateId' => $win, 'TenderCategory' => 0]); break; } catch (Throwable $e) { if ($try === 2) throw $e; sleep(3); } }
            foreach ($batch as $r) if (is_array($r)) $buf[] = $r;
            $tot['pages'] = $pg; $tot['rows'] += count($batch);
            $last = count($batch) < $size;
            if ($buf && ($last || $pg % 20 === 0)) { $res = tnd_ingest('etimad', $buf); $tot['new'] += $res['new']; $tot['updated'] += $res['updated']; $buf = []; }
            if ($last) break;
            usleep(900000);
        }
        if ($buf) { $res = tnd_ingest('etimad', $buf); $tot['new'] += $res['new']; $tot['updated'] += $res['updated']; }
    } catch (Throwable $e) { $tot['error'] = mb_substr($e->getMessage(), 0, 160); }
    finally { try { db()->query("SELECT RELEASE_LOCK('tnd_apify')"); } catch (Throwable $e) {} }
    if ($tot['new'] + $tot['updated'] > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    save_setting('tenders_etimad_backfill', json_encode(['at' => gmdate('c'), 'win' => $win] + $tot));
    return $tot;
}

/** سحب فوري عند الطلب (زرار «اسحب الآن» للمالك) - نافذة اليومين. بيرجّع نتيجة tnd_ingest. */
function tnd_etimad_pull_now(): array
{
    if (!tnd_apify_lock()) throw new RuntimeException(t('يوجد سحب جارٍ الآن. حاول بعد قليل.'));
    try {
        $rows = tnd_etimad_pull_rows(2, 25);
        $res = tnd_ingest('etimad', $rows);
        if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
        save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'etimad'] + $res + ['note' => '']));
        // ملء مناطق القديمة لحد ما يخلص (دفعات، بحد أقصى آمن في طلب واحد)
        if ((string)setting('tenders_region_backfill_done', '') === '') {
            for ($i = 0; $i < 60; $i++) { $bf = tnd_region_backfill(1000); if ($bf['done']) { save_setting('tenders_region_backfill_done', gmdate('c')); break; } }
        }
        return $res;
    } finally {
        try { db()->query("SELECT RELEASE_LOCK('tnd_apify')"); } catch (Throwable $e) {}
    }
}

function tnd_apify_tick(): string
{
    if (!tnd_apify_on()) return '';
    if (!tnd_apify_lock()) return 'busy';
    try {
        $c = tnd_apify_collect(); if ($c !== null) { $q = json_decode((string)setting('tenders_apify_queue', ''), true); if (is_array($q) && $q) tnd_apify_start((string)setting('tenders_apify_full_done', '') === ''); return 'collected+' . ($c['new'] ?? 0); }
        if ((string)setting('tenders_apify_run', '') !== '') return 'running';
        $q = json_decode((string)setting('tenders_apify_queue', ''), true); if (is_array($q) && $q) { tnd_apify_start((string)setting('tenders_apify_full_done', '') === ''); return 'next word'; }
        $today = gmdate('Y-m-d');
        if ((string)setting('tenders_apify_day', '') === $today) return '';
        $full = (string)setting('tenders_apify_full_done', '') === '' || (gmdate('j') === '1' && tnd_apify_actor() === 'dottti~etimad-tender-radar'); // أول مرة، وأول كل شهر لفة كاملة (للخدمة الغنية بس) عشان المواعيد اللي اتمدت
        tnd_apify_start($full); save_setting('tenders_apify_day', $today);
        return 'started' . ($full ? ' full' : '');
    } catch (Throwable $e) { save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'apify', 'new' => 0, 'updated' => 0, 'skipped' => 0, 'note' => 'error: ' . mb_substr($e->getMessage(), 0, 160)])); return 'error'; }
}

/* ========== البحرين: مجلس المناقصات (tenderboard.gov.bh) - سحب مجاني مباشر ==========
 * الواجهة العامة GetCurrentPublicTenderByPage بترجّع {"d":"<جدول HTML>"} لطلب POST بـ JSON.
 * بنفكّ الصفوف (data-index = معرّف، رقم المناقصة + الموضوع + الجهة + المواعيد) ونغذّي نفس tnd_ingest. */
function tnd_bahrain_base(): string { return rtrim((string)(getenv('BH_TENDER_BASE') ?: 'https://www.tenderboard.gov.bh'), '/'); }
function tnd_bahrain_on(): bool { return (string)(getenv('TND_BAHRAIN_OFF') ?: '') !== '1'; }

/** تاريخ البحرين ("18, Dec,2025" أو "08 Jan,2026") → Y-m-d H:i:s أو null. */
function tnd_bh_dt($v): ?string
{
    $v = trim(preg_replace('/\s+/', ' ', str_replace(',', ' ', (string)$v)));
    if ($v === '') return null;
    try { return (new DateTime($v))->format('Y-m-d H:i:s'); } catch (Throwable $e) { return null; }
}

/** طلب صفحة من مناقصات البحرين. بيرجّع نص HTML (قيمة d) أو '' لو فشل. */
function tnd_bahrain_req(int $page): string
{
    $body = json_encode(['tenderNumber' => '', 'ministry' => '', 'category' => '', 'tendertype' => '', 'closingDate_filter' => '',
        'publicTenderOnly' => '', 'prequalificationOnly' => '', 'auctionOnly' => '', 'sortingType' => '', 'listPage' => '',
        'Page' => (string)$page, 'smeTendersOnly' => '', 'sectionName' => '']);
    $ch = net_curl_init(tnd_bahrain_base() . '/Templates/TenderBoardWebService.aspx/GetCurrentPublicTenderByPage');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 12, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36',
            'Content-Type: application/json; charset=utf-8', 'Accept: application/json, text/javascript, */*',
            'X-Requested-With: XMLHttpRequest', 'Referer: ' . tnd_bahrain_base() . '/Tenders/PublicTenders/']]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200 || !is_string($raw)) return '';
    $j = json_decode($raw, true);
    return is_array($j) && isset($j['d']) ? (string)$j['d'] : '';
}

/** يفكّ جدول البحرين (قيمة d) → صفوف بشكل tnd_ingest. */
function tnd_bahrain_parse(string $html): array
{
    if (trim($html) === '') return [];
    $doc = new DOMDocument(); libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"?><div>' . $html . '</div>'); libxml_clear_errors();
    $xp = new DOMXPath($doc); $rows = [];
    foreach ($xp->query('//div[contains(@class,"rows")]') as $row) {
        $idx = (int)$row->getAttribute('data-index'); if ($idx <= 0) continue;
        $cells = [];
        foreach ($xp->query('.//div[contains(@class,"column")]', $row) as $col) {
            $lbl = $col->getAttribute('data-label'); $cells[$lbl] = $col;
        }
        $subjCol = $cells['No./Tender Subject'] ?? null;
        $ref = ''; $name = ''; $url = '';
        if ($subjCol) {
            $a = $subjCol->getElementsByTagName('a')->item(0);
            if ($a) { $url = $a->getAttribute('href'); $sp = $a->getElementsByTagName('span')->item(0); if ($sp) $ref = trim($sp->textContent); $name = trim(preg_replace('/\s+/u', ' ', $a->textContent)); if ($ref !== '') $name = trim(str_replace($ref, '', $name)); }
            else $name = trim(preg_replace('/\s+/u', ' ', $subjCol->textContent));
        }
        if ($name === '') continue;
        $txt = function ($k) use ($cells) { return isset($cells[$k]) ? trim(preg_replace('/\s+/u', ' ', $cells[$k]->textContent)) : ''; };
        if ($url !== '' && $url[0] === '/') $url = tnd_bahrain_base() . $url;
        $rows[] = ['tenderId' => $idx, 'referenceNumber' => $ref, 'tenderName' => $name, 'agencyName' => $txt('Purchasing Authority'),
            'tenderTypeName' => $txt('Tender Type'), 'tenderActivityName' => '', 'branchName' => '', 'tenderIdString' => '',
            'submitionDate' => tnd_bh_dt($txt('Publish Date')), 'lastEnqueriesDate' => tnd_bh_dt($txt('Purchase Before')),
            'lastOfferPresentationDate' => tnd_bh_dt($txt('Closing Date')), 'url' => $url];
    }
    return $rows;
}

/** يسحب صفحات مناقصات البحرين بالترتيب لحد ما الصفحة ترجع فاضية. */
function tnd_bahrain_pull_rows(int $maxPages = 10): array
{
    $rows = [];
    for ($pg = 1; $pg <= $maxPages; $pg++) {
        $batch = tnd_bahrain_parse(tnd_bahrain_req($pg));
        if (!$batch) break;
        foreach ($batch as $r) $rows[] = $r;
        if (count($batch) < 8) break; // صفحة ناقصة = الأخيرة تقريبًا
        usleep(800000);
    }
    return $rows;
}

/** تشغيل يومي مجاني من البحرين (على مستوى المنصة). بيرجّع وصف قصير. */
function tnd_bahrain_tick(): string
{
    if (!tnd_bahrain_on()) return '';
    $today = gmdate('Y-m-d');
    if (!tnd_pull_due('bahrain')) return '';
    try {
        $first = (string)setting('tenders_bahrain_full_done', '') === '';
        $rows = tnd_bahrain_pull_rows($first ? 15 : 5);
        if (!$rows) { save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'bahrain', 'new' => 0, 'updated' => 0, 'skipped' => 0, 'note' => 'empty/blocked'])); return 'bahrain:empty'; }
        $res = tnd_ingest('bahrain', $rows);
        if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
        tnd_pull_stamp('bahrain');
        if ($first) save_setting('tenders_bahrain_full_done', $today);
        save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'bahrain' . ($first ? ' (full)' : '')] + $res + ['note' => '']));
        return 'bahrain+' . $res['new'];
    } catch (Throwable $e) {
        save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'bahrain', 'new' => 0, 'updated' => 0, 'skipped' => 0, 'note' => 'error: ' . mb_substr($e->getMessage(), 0, 160)]));
        return 'error:' . mb_substr($e->getMessage(), 0, 60);
    }
}

/** سحب فوري عند الطلب من البحرين (زرار «اسحب الآن»). */
function tnd_bahrain_pull_now(): array
{
    $rows = tnd_bahrain_pull_rows(8);
    $res = tnd_ingest('bahrain', $rows);
    if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'bahrain'] + $res + ['note' => '']));
    return $res;
}

/* ---------- تنافس: منصة مشتريات القطاع غير الربحي (السعودية) — API عام مجاني بنفس طريقة اعتماد ---------- */
function tnd_tanafos_api(): string { return 'https://api.tanafos.sa'; }
function tnd_tanafos_on(): bool { return (string)(getenv('TND_TANAFOS_OFF') ?: '') !== '1'; }

/** طلب صفحة منافسات عامة من تنافس. بيرجّع مصفوفة عناصر الصفحة (JSON) أو []. */
function tnd_tanafos_req(int $page, int $size = 50): array
{
    $url = tnd_tanafos_api() . '/api/Bid/public-bids-list?pageSize=' . $size . '&pageNumber=' . max(1, $page);
    $ch = net_curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_HTTPHEADER => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36',
            'Accept: application/json, text/plain, */*', 'Referer: https://tanafos.sa/']]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200 || !is_string($raw)) return [];
    $j = json_decode($raw, true);
    $list = $j['data'] ?? null;
    return is_array($list) ? $list : [];
}

/** يحوّل عنصر تنافس لشكل tnd_ingest. */
function tnd_tanafos_map(array $x): ?array
{
    $id = (int)($x['id'] ?? 0); $name = trim((string)($x['title'] ?? ''));
    if ($id <= 0 || $name === '') return null;
    $act = ''; if (!empty($x['bidMainClassificationNames'][0]['name'])) $act = trim((string)$x['bidMainClassificationNames'][0]['name']);
    $region = ''; if (!empty($x['regionsNames'][0])) $region = trim((string)$x['regionsNames'][0]);
    return ['tenderId' => $id, 'referenceNumber' => trim((string)($x['ref_Number'] ?? '')), 'tenderName' => $name,
        'agencyName' => trim((string)($x['entityName'] ?? '')), 'branchName' => '', 'tenderIdString' => '',
        'tenderTypeName' => trim((string)($x['bidTypeName'] ?? '')), 'tenderActivityName' => $act, 'regionName' => $region,
        'submitionDate' => '', 'lastEnqueriesDate' => '', 'lastOfferPresentationDate' => (string)($x['lastDateInOffersSubmission'] ?? ''),
        'url' => 'https://tanafos.sa/competition-details/' . $id];
}

/** يسحب صفحات تنافس بالترتيب لحد ما تخلص. */
function tnd_tanafos_pull_rows(int $maxPages = 10): array
{
    $rows = [];
    for ($pg = 1; $pg <= $maxPages; $pg++) {
        $batch = tnd_tanafos_req($pg, 50);
        if (!$batch) break;
        foreach ($batch as $x) { $m = is_array($x) ? tnd_tanafos_map($x) : null; if ($m) $rows[] = $m; }
        if (count($batch) < 50) break;
        usleep(700000);
    }
    return $rows;
}

/** تشغيل يومي مجاني من تنافس (على مستوى المنصة). بيرجّع وصف قصير. */
function tnd_tanafos_tick(): string
{
    if (!tnd_tanafos_on()) return '';
    $today = gmdate('Y-m-d');
    if (!tnd_pull_due('tanafos')) return '';
    $rows = tnd_tanafos_pull_rows((string)setting('tenders_tanafos_full_done', '') === '' ? 10 : 3);
    if (!$rows) return '';
    $res = tnd_ingest('tanafos', $rows);
    tnd_pull_stamp('tanafos');
    if ((string)setting('tenders_tanafos_full_done', '') === '') save_setting('tenders_tanafos_full_done', gmdate('c'));
    if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    return 'tanafos+' . $res['new'] . '/' . ($res['new'] + $res['updated'] + $res['skipped']);
}

/** سحب فوري من تنافس (من زر السحب). */
function tnd_tanafos_pull_now(): array
{
    $rows = tnd_tanafos_pull_rows(8);
    $res = tnd_ingest('tanafos', $rows);
    if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'tanafos'] + $res + ['note' => '']));
    return $res;
}

/* ---------- فُرصة: سوق الفرص التجارية/مشتريات القطاع الخاص (السعودية) — API عام مجاني ---------- */
function tnd_forsah_api(): string { return 'https://forsah-api.910ths.sa'; }
function tnd_forsah_on(): bool { return (string)(getenv('TND_FORSAH_OFF') ?: '') !== '1'; }

/** طلب صفحة فرص عامة من فرصة. بيرجّع مصفوفة العناصر أو []. */
function tnd_forsah_req(int $page, int $size = 50): array
{
    $url = tnd_forsah_api() . '/api/v1/opportunities?perPage=' . $size . '&page=' . max(1, $page);
    $ch = net_curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 12,
        CURLOPT_HTTPHEADER => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36',
            'Accept: application/json, text/plain, */*', 'Referer: https://forsah.sa/']]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($code !== 200 || !is_string($raw)) return [];
    $j = json_decode($raw, true);
    $list = $j['result'] ?? ($j['data'] ?? null);
    return is_array($list) ? $list : [];
}

/** يحوّل فرصة لشكل tnd_ingest. المعرّف UUID → ext_id = crc32، والـ UUID الأصلي في id_str والرابط. */
function tnd_forsah_map(array $x): ?array
{
    $uuid = trim((string)($x['id'] ?? '')); $name = trim((string)($x['title'] ?? ''));
    if ($uuid === '' || $name === '') return null;
    $ext = sprintf('%u', crc32($uuid)); // UUID لا يسع BIGINT، فنحوّله لرقم ثابت
    $type = trim((string)($x['type']['name']['ar'] ?? ''));
    $act = ''; if (!empty($x['categories'][0]['name']['ar'])) $act = trim((string)$x['categories'][0]['name']['ar']);
    return ['tenderId' => $ext, 'tenderIdString' => $uuid, 'referenceNumber' => '', 'tenderName' => $name,
        'agencyName' => trim('فُرصة · ' . ($x['valueRange']['nameAr'] ?? 'فرصة تجارية')), 'branchName' => '',
        'tenderTypeName' => $type, 'tenderActivityName' => $act, 'regionName' => '',
        'submitionDate' => (string)($x['publishDate'] ?? ''), 'lastEnqueriesDate' => '',
        'lastOfferPresentationDate' => (string)($x['dueDate'] ?? $x['closeDate'] ?? ''),
        'url' => 'https://forsah.sa/marketplace/' . $uuid];
}

/** يسحب صفحات فرصة بالترتيب. */
function tnd_forsah_pull_rows(int $maxPages = 8): array
{
    $rows = [];
    for ($pg = 1; $pg <= $maxPages; $pg++) {
        $batch = tnd_forsah_req($pg, 50);
        if (!$batch) break;
        foreach ($batch as $x) { $m = is_array($x) ? tnd_forsah_map($x) : null; if ($m) $rows[] = $m; }
        if (count($batch) < 50) break;
        usleep(700000);
    }
    return $rows;
}

/** تشغيل يومي مجاني من فرصة. */
function tnd_forsah_tick(): string
{
    if (!tnd_forsah_on()) return '';
    $today = gmdate('Y-m-d');
    if (!tnd_pull_due('forsah')) return '';
    $rows = tnd_forsah_pull_rows((string)setting('tenders_forsah_full_done', '') === '' ? 8 : 3);
    if (!$rows) return '';
    $res = tnd_ingest('forsah', $rows);
    tnd_pull_stamp('forsah');
    if ((string)setting('tenders_forsah_full_done', '') === '') save_setting('tenders_forsah_full_done', gmdate('c'));
    if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    return 'forsah+' . $res['new'] . '/' . ($res['new'] + $res['updated'] + $res['skipped']);
}

/** سحب فوري من فرصة (من زر السحب). */
function tnd_forsah_pull_now(): array
{
    $rows = tnd_forsah_pull_rows(8);
    $res = tnd_ingest('forsah', $rows);
    if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'forsah'] + $res + ['note' => '']));
    return $res;
}

/* ---------- Tenders Arabia: مجمّع مناقصات الخليج (الإمارات/قطر/الكويت/عُمان) — صفحات عامة مجانية ---------- */
function tnd_ta_on(): bool { return (string)(getenv('TND_TA_OFF') ?: '') !== '1'; }

/** يطلب صفحة دولة من tendersarabia. بيرجّع HTML أو ''. */
function tnd_ta_req(string $slug, int $page = 1): string
{
    $url = 'https://www.tendersarabia.com/tenders/' . rawurlencode($slug) . '/' . ($page > 1 ? '?page=' . $page : '');
    $ch = net_curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 12, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        CURLOPT_HTTPHEADER => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36',
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: en-US,en;q=0.9']]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ($code === 200 && is_string($raw)) ? $raw : '';
}

/** يحلّل HTML صفحة دولة لعناصر منافسات. المعرّف = آخر 6–12 خانة hex في الرابط. */
function tnd_ta_parse(string $html, string $slug): array
{
    if (trim($html) === '') return [];
    $q = preg_quote($slug, '#');
    if (!preg_match_all('#<h3[^>]*clamp-title[^>]*>.*?<a[^>]+href="(https://www\.tendersarabia\.com/tenders/' . $q . '/[a-z0-9\-]+/)"[^>]*>(.*?)</a>#is', $html, $tm, PREG_SET_ORDER)) return [];
    preg_match_all('#value-text">\s*([^<]*?)\s*</span>\s*<span class="tooltip">\s*Deadline#is', $html, $dm);
    $rows = [];
    foreach ($tm as $i => $m) {
        $url = $m[1];
        $name = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $name = trim(preg_replace('/^Opportunity Description\s*:\s*(null\s*:\s*)?/iu', '', $name));
        if ($name === '' || !preg_match('#-([0-9a-f]{6,12})/$#', $url, $hm)) continue;
        $dl = isset($dm[1][$i]) ? trim($dm[1][$i]) : '';
        $rows[] = ['tenderId' => (int)hexdec($hm[1]), 'tenderName' => mb_substr($name, 0, 500), 'referenceNumber' => '', 'tenderIdString' => '',
            'tenderTypeName' => '', 'tenderActivityName' => '', 'agencyName' => '', 'branchName' => '', 'regionName' => '',
            'submitionDate' => '', 'lastEnqueriesDate' => '', 'lastOfferPresentationDate' => $dl, 'url' => $url];
    }
    return $rows;
}

/** يسحب صفحات دولة بالترتيب لحد ما تخلص أو ما يبقاش فيه جديد. */
function tnd_ta_pull_rows(string $slug, int $maxPages = 6): array
{
    $rows = []; $seen = [];
    for ($pg = 1; $pg <= $maxPages; $pg++) {
        $batch = tnd_ta_parse(tnd_ta_req($slug, $pg), $slug);
        if (!$batch) break;
        $fresh = 0;
        foreach ($batch as $m) { $e = (int)$m['tenderId']; if ($e <= 0 || isset($seen[$e])) continue; $seen[$e] = 1; $rows[] = $m; $fresh++; }
        if (count($batch) < 10 || $fresh === 0) break;
        usleep(800000);
    }
    return $rows;
}

/** نواة السحب لمصدر دولة واحد (فوري أو يومي). */
function tnd_ta_run(string $key, bool $tick): string|array
{
    $slug = $key; // مفاتيح المصادر = سلاگ tendersarabia نفسه
    if ($tick) {
        if (!tnd_ta_on()) return '';
        $today = gmdate('Y-m-d');
        if (!tnd_pull_due($key)) return '';
        $first = (string)setting('tenders_' . $key . '_full_done', '') === '';
        $rows = tnd_ta_pull_rows($slug, $first ? 6 : 3);
        if (!$rows) { save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => $key, 'new' => 0, 'updated' => 0, 'skipped' => 0, 'note' => 'empty/blocked'])); return $key . ':empty'; }
        $res = tnd_ingest($key, $rows);
        tnd_pull_stamp($key);
        if ($first) save_setting('tenders_' . $key . '_full_done', gmdate('c'));
        if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
        save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => $key . ($first ? ' (full)' : '')] + $res + ['note' => '']));
        return $key . '+' . $res['new'] . '/' . ($res['new'] + $res['updated'] + $res['skipped']);
    }
    $rows = tnd_ta_pull_rows($slug, 6);
    $res = tnd_ingest($key, $rows);
    if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => $key] + $res + ['note' => '']));
    return $res;
}

function tnd_uae_pull_now(): array { return (array)tnd_ta_run('uae', false); }
function tnd_uae_tick(): string { return (string)tnd_ta_run('uae', true); }
function tnd_qatar_pull_now(): array { return (array)tnd_ta_run('qatar', false); }
function tnd_qatar_tick(): string { return (string)tnd_ta_run('qatar', true); }
function tnd_kuwait_pull_now(): array { return (array)tnd_ta_run('kuwait', false); }
function tnd_kuwait_tick(): string { return (string)tnd_ta_run('kuwait', true); }
function tnd_oman_pull_now(): array { return (array)tnd_ta_run('oman', false); }
function tnd_oman_tick(): string { return (string)tnd_ta_run('oman', true); }

/* ---------- GCC Tender News: مجمّع عربي لكل الخليج — فرص + ترسيات عقود (صفحات عامة مجانية) ---------- */
function tnd_gcc_on(): bool { return (string)(getenv('TND_GCC_OFF') ?: '') !== '1'; }

/** كود الدولة من الاسم العربي اللي بيستخدمه الموقع. */
function tnd_gcc_country(string $ar): string
{
    $ar = trim($ar);
    $m = ['الإمارات' => 'AE', 'الامارات' => 'AE', 'السعودية' => 'SA', 'قطر' => 'QA', 'الكويت' => 'KW', 'عُمان' => 'OM', 'عمان' => 'OM', 'البحرين' => 'BH'];
    foreach ($m as $k => $v) if (mb_strpos($ar, $k) !== false) return $v;
    return '';
}

/** يحوّل تاريخ عربي زي «15 ديسمبر 2026» لصيغة Y-m-d، أو '' لو مش مفهوم. */
function tnd_gcc_ar_date(string $s): string
{
    $M = ['يناير' => 1, 'فبراير' => 2, 'مارس' => 3, 'أبريل' => 4, 'ابريل' => 4, 'مايو' => 5, 'يونيو' => 6, 'يوليو' => 7, 'أغسطس' => 8, 'اغسطس' => 8, 'سبتمبر' => 9, 'أكتوبر' => 10, 'اكتوبر' => 10, 'نوفمبر' => 11, 'ديسمبر' => 12];
    if (!preg_match('/(\d{1,2})\s+([^\s0-9]+)\s+(\d{4})/u', $s, $m)) return '';
    $mo = $M[$m[2]] ?? 0; if (!$mo) return '';
    return sprintf('%04d-%02d-%02d 00:00:00', (int)$m[3], $mo, (int)$m[1]);
}

/** يطلب صفحة من gcctendernews. الموقع بيعمل 429 للطلبات السريعة، فبنهدّي بين الطلبات. */
function tnd_gcc_req(string $path, int $page = 1): string
{
    $url = 'https://gcctendernews.com/ar/' . trim($path, '/') . '/' . ($page > 1 ? '?pg=' . $page : ''); // الموقع بيستخدم pg (page بيتجاهله ويرجّع الصفحة الأولى)
    // المصدر وراء Cloudflare وبيرمي 429 لو الطلبات متلاحقة؛ نعيد المحاولة بتهدئة متزايدة
    for ($try = 0; $try < 3; $try++) {
        $ch = net_curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 12, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
            CURLOPT_HTTPHEADER => [
                'User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15',
                'Accept: text/html,application/xhtml+xml', 'Accept-Language: ar,en;q=0.9']]);
        $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code === 200 && is_string($raw) && $raw !== '') return $raw;
        if ($code !== 429 && $code !== 503 && $code !== 0) break; // خطأ مش مؤقّت: بلاش نعيد
        sleep(5 + $try * 5); // 5s ثم 10s
    }
    return '';
}

/** يحلّل صفحة الفرص لعناصر بشكل tnd_ingest (متعددة الدول عبر مفتاح country). */
function tnd_gcc_parse_opps(string $html): array
{
    if (trim($html) === '') return [];
    if (!preg_match_all('#<a class="opp" href="(https://gcctendernews\.com/ar/opportunities/[a-z0-9\-]+/)"[^>]*data-group="([^"]*)"[^>]*>(.*?)</a>#is', $html, $cards, PREG_SET_ORDER)) return [];
    $rows = [];
    foreach ($cards as $c) {
        $url = $c[1]; $body = $c[3];
        if (!preg_match('#/([a-z0-9\-]+)/$#', $url, $sm)) continue;
        $title = preg_match('#<strong>(.*?)</strong>#is', $body, $t) ? trim(preg_replace('/\s+/u', ' ', strip_tags($t[1]))) : '';
        if ($title === '') continue;
        $client = preg_match('#class="client">(.*?)</span>#is', $body, $cl) ? trim(strip_tags($cl[1])) : '';
        $coAr = preg_match('#cell market"><b>(.*?)</b>#is', $body, $co) ? trim(strip_tags($co[1])) : '';
        $sector = preg_match('#cell market"><b>.*?</b><span>(.*?)</span>#is', $body, $se) ? trim(strip_tags($se[1])) : '';
        $pill = preg_match('#class="pill [^"]*">(.*?)</span>#is', $body, $p) ? trim(strip_tags($p[1])) : '';
        $dlTxt = preg_match('#cell deadline".*?<b>(.*?)</b>#is', $body, $d) ? trim(strip_tags($d[1])) : '';
        $country = tnd_gcc_country($coAr); if ($country === '') continue;
        $rows[] = ['tenderId' => (int)sprintf('%u', crc32($sm[1])), 'tenderName' => $title, 'country' => $country,
            'referenceNumber' => '', 'tenderIdString' => '', 'tenderTypeName' => $pill, 'tenderActivityName' => $sector,
            'agencyName' => $client, 'branchName' => '', 'regionName' => '', 'submitionDate' => '', 'lastEnqueriesDate' => '',
            'lastOfferPresentationDate' => tnd_gcc_ar_date($dlTxt), 'url' => $url];
    }
    return $rows;
}

/** يسحب صفحات الفرص من gcc مع تهدئة، إزالة تكرار بالـ ext. */
function tnd_gcc_pull_rows(int $maxPages = 4): array
{
    $rows = []; $seen = []; $gaps = 0;
    for ($pg = 1; $pg <= $maxPages; $pg++) {
        if ($pg > 1) sleep(4); // ضد 429
        $batch = tnd_gcc_parse_opps(tnd_gcc_req('opportunities', $pg));
        if (!$batch) { if (++$gaps >= 2) break; continue; } // صفحة فاضية/محجوبة: نتخطّاها، ونقف بعد فجوتين
        $gaps = 0; $fresh = 0;
        foreach ($batch as $m) { $e = (int)$m['tenderId']; if ($e <= 0 || isset($seen[$e])) continue; $seen[$e] = 1; $rows[] = $m; $fresh++; }
        if ($fresh === 0) break; // نهاية القايمة (الصفحة كلها مكررة)
    }
    return $rows;
}

function tnd_gcc_pull_now(): array
{
    $rows = tnd_gcc_pull_rows(16);
    $res = tnd_ingest('gcc', $rows);
    if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'gcc'] + $res + ['note' => '']));
    return $res;
}

function tnd_gcc_tick(): string
{
    if (!tnd_gcc_on()) return '';
    $today = gmdate('Y-m-d');
    if (!tnd_pull_due('gcc')) return '';
    $fl = json_decode((string)setting('tnd_gcc_fail', ''), true) ?: []; if ($fl && time() - (int)$fl['at'] < ((int)$fl['n'] > 1 ? 6 : 2) * 3600) return ''; // مصدر متعطل: لا ينتظره كل تشغيل
    $first = (string)setting('tenders_gcc_full_v2', '') === '';
    $rows = tnd_gcc_pull_rows($first ? 16 : 3);
    save_setting('tnd_gcc_fail', $rows ? '' : json_encode(['at' => time(), 'n' => (int)($fl['n'] ?? 0) + 1]));
    if (!$rows) { save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'gcc', 'new' => 0, 'updated' => 0, 'skipped' => 0, 'note' => 'empty/blocked'])); return 'gcc:empty'; }
    $res = tnd_ingest('gcc', $rows);
    tnd_pull_stamp('gcc');
    if ($first) save_setting('tenders_gcc_full_v2', gmdate('c'));
    if (($res['new'] + $res['updated']) > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    save_setting('tenders_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'gcc' . ($first ? ' (full)' : '')] + $res + ['note' => '']));
    return 'gcc+' . $res['new'] . '/' . ($res['new'] + $res['updated'] + $res['skipped']);
}

/* ---------- ترسيات العقود (gcc contract-awards) — جدول مستقل gcc_awards ---------- */

/** يتأكد إن جدول الترسيات موجود (احتياط لو المايجريشن ما جراش بعد). */
function tnd_awards_ensure(): void
{
    static $done = false; if ($done) return; $done = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS gcc_awards (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            src VARCHAR(20) NOT NULL DEFAULT 'gcc',
            ext_id BIGINT UNSIGNED NOT NULL,
            country CHAR(2) NOT NULL DEFAULT '',
            title VARCHAR(600) NOT NULL,
            client VARCHAR(400) NULL,
            winner VARCHAR(600) NULL,
            sector VARCHAR(160) NULL,
            value_text VARCHAR(300) NULL,
            awarded_at DATETIME NULL,
            published_at DATETIME NULL,
            url VARCHAR(600) NULL,
            first_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_seen DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY src_ext (src, ext_id),
            INDEX co (country),
            INDEX aw (awarded_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (Throwable $e) { /* موجود أصلاً أو هيتعمل بالمايجريشن */ }
    // أعمدة أُضيفت لاحقًا: تُفحص مرة واحدة لا مع كل طلب. hidden = خبر ليس ترسية أو خارج المنطقة: يبقى في الجدول حتى لا يُسحب ثانية، ولا يظهر في أي قائمة
    if ((string)setting('gcc_awards_cols', '') !== '2') {
        foreach (['ALTER TABLE gcc_awards ADD COLUMN detail MEDIUMTEXT NULL', 'ALTER TABLE gcc_awards ADD COLUMN hidden TINYINT NOT NULL DEFAULT 0'] as $q) { try { db()->exec($q); } catch (Throwable $e) { /* العمود موجود */ } }
        try { db()->query('SELECT hidden, detail FROM gcc_awards LIMIT 1'); save_setting('gcc_awards_cols', '2'); } catch (Throwable $e) {}
    }
}

/** يحلّل صفحة الخبر: الحقائق، نطاق العقد، الخبر الكامل، وأسماء المصادر. */
function tnd_gcc_award_parse_detail(string $html): array
{
    $clean = function ($s) { return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)$s), ENT_QUOTES | ENT_HTML5, 'UTF-8'))); };
    $d = ['facts' => [], 'scope' => '', 'story' => [], 'sources' => []];
    if (preg_match('#<dl class="award-facts">(.*?)</dl>#is', $html, $m) && preg_match_all('#<dt>(.*?)</dt>\s*<dd>(.*?)</dd>#is', $m[1], $fs, PREG_SET_ORDER))
        foreach ($fs as $f) { $k = $clean($f[1]); $v = $clean($f[2]); if ($k !== '' && $v !== '') $d['facts'][] = [$k, $v]; }
    if (preg_match('#class="award-contract-scope">.*?<p>(.*?)</p>#is', $html, $m)) $d['scope'] = $clean($m[1]);
    if (preg_match('#<section id="full-story"[^>]*>(.*?)(?:<div class="award-share"|</section>)#is', $html, $m)) {
        if (preg_match_all('#<p([^>]*)>(.*?)</p>#is', $m[1], $ps, PREG_SET_ORDER)) foreach ($ps as $p) {
            if (stripos($p[1], 'award-sources') !== false) { if (preg_match_all('#<a[^>]*>(.*?)</a>#is', $p[2], $as)) foreach ($as[1] as $a) { $a = $clean($a); if ($a !== '') $d['sources'][] = $a; } continue; }
            $t = $clean($p[2]); if ($t !== '') $d['story'][] = $t;
        }
    }
    return $d;
}

/** ترسية واحدة بالـ id، مع تفاصيل الخبر (بتتجاب من المصدر أول مرة وتتخزّن). */
function tnd_award_get(int $id, bool $withDetail = true): ?array
{
    tnd_awards_ensure();
    try { $st = db()->prepare('SELECT * FROM gcc_awards WHERE id = ?'); $st->execute([$id]); $r = $st->fetch(); } catch (Throwable $e) { return null; }
    if (!$r || (int)($r['hidden'] ?? 0)) return null;
    $det = json_decode((string)($r['detail'] ?? ''), true);
    if ($withDetail && !is_array($det) && preg_match('#gcctendernews\.com/ar/(article/[a-z0-9\-]+)/#', (string)$r['url'], $m)) {
        $det = tnd_gcc_award_parse_detail(tnd_gcc_req($m[1]));
        if ($det['facts'] || $det['story']) { try { db()->prepare('UPDATE gcc_awards SET detail = ? WHERE id = ?')->execute([json_encode($det, JSON_UNESCAPED_UNICODE), $id]); } catch (Throwable $e) {} }
    }
    $r['detail_arr'] = is_array($det) ? $det : ['facts' => [], 'scope' => '', 'story' => [], 'sources' => []];
    return $r;
}

/** يحلّل صفحة ترسيات العقود لمصفوفة ترسيات. */
function tnd_gcc_awards_parse(string $html): array
{
    if (trim($html) === '') return [];
    if (!preg_match_all('#<article class="award-row"[^>]*>(.*?)</article>#is', $html, $arts)) return [];
    $rows = [];
    foreach ($arts[1] as $body) {
        if (!preg_match('#award-project"[^>]*>\s*<a href="(https://gcctendernews\.com/ar/article/[a-z0-9\-]+/[^"]*)"[^>]*>(.*?)</a>#is', $body, $pm)) continue;
        $url = html_entity_decode($pm[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $title = trim(preg_replace('/\s+/u', ' ', strip_tags($pm[2])));
        if ($title === '') continue;
        if (!preg_match('#/article/([a-z0-9\-]+)/#', $url, $sm)) continue;
        $pub = preg_match('#award-published">(.*?)</span>#is', $body, $pb) ? trim(strip_tags($pb[1])) : '';
        // الخلايا بالترتيب: العميل، الشركة الفائزة، الدولة/القطاع، القيمة، تاريخ الترسية
        preg_match_all('#<div role="cell">\s*(?:<span class="award-mobile-label">.*?</span>)?\s*<span>(.*?)</span>\s*</div>#is', $body, $cells);
        $cv = array_map(function ($x) { return trim(preg_replace('/\s+/u', ' ', strip_tags($x))); }, $cells[1] ?? []);
        $client = $cv[0] ?? ''; $winner = $cv[1] ?? ''; $coSec = $cv[2] ?? ''; $value = $cv[3] ?? ''; $awDate = $cv[4] ?? '';
        $country = tnd_gcc_country($coSec);
        $sector = ''; if (mb_strpos($coSec, '·') !== false) { $parts = array_map('trim', explode('·', $coSec)); $sector = $parts[1] ?? ''; }
        $rows[] = ['ext' => (int)sprintf('%u', crc32($sm[1])), 'country' => $country, 'title' => $title, 'client' => $client,
            'winner' => $winner, 'sector' => $sector, 'value' => $value, 'awarded' => tnd_gcc_ar_date($awDate), 'published' => tnd_gcc_ar_date($pub), 'url' => $url];
    }
    return $rows;
}

/** حفظ دفعة ترسيات في gcc_awards (upsert بالـ src+ext). */
function tnd_awards_ingest(array $items, string $src = 'gcc'): array
{
    tnd_awards_ensure();
    $pdo = db(); $new = 0; $up = 0; $skip = 0;
    $sel = $pdo->prepare('SELECT id FROM gcc_awards WHERE src = ? AND ext_id = ?');
    $ins = $pdo->prepare('INSERT INTO gcc_awards (src, ext_id, country, title, client, winner, sector, value_text, awarded_at, published_at, url) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $upd = $pdo->prepare('UPDATE gcc_awards SET country = ?, title = ?, client = ?, winner = ?, sector = ?, value_text = ?, awarded_at = COALESCE(?, awarded_at), published_at = COALESCE(?, published_at), url = ?, last_seen = NOW() WHERE id = ?');
    foreach ($items as $x) {
        $ext = (int)($x['ext'] ?? 0); $title = trim((string)($x['title'] ?? ''));
        if ($ext <= 0 || $title === '') { $skip++; continue; }
        if ($src === 'gcc') [$x['country'], $x['value']] = taws_fix($title, (string)($x['country'] ?? ''), (string)($x['value'] ?? ''));
        $v = [mb_substr((string)($x['country'] ?? ''), 0, 2), mb_substr($title, 0, 600), mb_substr((string)($x['client'] ?? ''), 0, 400) ?: null,
            mb_substr((string)($x['winner'] ?? ''), 0, 600) ?: null, mb_substr((string)($x['sector'] ?? ''), 0, 160) ?: null,
            mb_substr((string)($x['value'] ?? ''), 0, 300) ?: null, ($x['awarded'] ?? '') ?: null, ($x['published'] ?? '') ?: null,
            mb_substr((string)($x['url'] ?? ''), 0, 600) ?: null];
        $sel->execute([$src, $ext]); $id = $sel->fetchColumn();
        if ($id) { $upd->execute(array_merge($v, [(int)$id])); $up++; } else { $ins->execute(array_merge([$src, $ext], $v)); $new++; }
    }
    return ['new' => $new, 'updated' => $up, 'skipped' => $skip];
}

/** يسحب صفحات الترسيات مع تهدئة. */
function tnd_gcc_awards_pull_rows(int $maxPages = 4): array
{
    $rows = []; $seen = []; $gaps = 0;
    for ($pg = 1; $pg <= $maxPages; $pg++) {
        if ($pg > 1) sleep(4);
        $batch = tnd_gcc_awards_parse(tnd_gcc_req('contract-awards', $pg));
        if (!$batch) { if (++$gaps >= 2) break; continue; } // صفحة فاضلة/محجوبة: نتخطّاها ونكمّل، ونقف بعد فجوتين
        $gaps = 0;
        $fresh = 0;
        foreach ($batch as $m) { $e = (int)$m['ext']; if ($e <= 0 || isset($seen[$e])) continue; $seen[$e] = 1; $rows[] = $m; $fresh++; }
        if ($fresh === 0 || count($batch) < 10) break; // نهاية القايمة: صفحة كلها مكرر أو آخر صفحة ناقصة
    }
    return $rows;
}

/** سحب فوري للترسيات (زر صاحب الشركة). */
function tnd_awards_pull_now(): array
{
    if (defined('DEMO_MODE') && DEMO_MODE) { if (function_exists('demo_tenders_ensure')) demo_tenders_ensure(); return ['new' => 0]; }
    $rows = tnd_gcc_awards_pull_rows(16);
    $res = tnd_awards_ingest($rows, 'gcc');
    if (function_exists('taws_pull_extra')) foreach (taws_pull_extra() as $x) $res['new'] += (int)($x['new'] ?? 0);
    tnd_pull_stamp('awards_gcc', 'awards_pulled_at');
    save_setting('awards_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'gcc'] + $res));
    return $res;
}

/** تشغيل يومي للترسيات (كرون). */
function tnd_awards_tick(): string
{
    if (!ai_lock('aw_src', 0)) return '';
    try { return tnd_awards_tick_run(); } finally { ai_unlock('aw_src', 0); }
}
function tnd_awards_tick_run(): string
{
    $xn = 0; if (function_exists('taws_tick')) { try { foreach (taws_tick() as $x) $xn += (int)($x['new'] ?? 0); } catch (Throwable $e) {} }
    if (!tnd_gcc_on() || !tnd_pull_due('awards_gcc') || !tnd_try('awards_gcc')) return $xn ? 'awards+' . $xn . '/' . $xn : '';
    $first = (string)setting('awards_gcc_full_v2', '') === '';
    $rows = tnd_gcc_awards_pull_rows($first ? 16 : 3);
    if (!$rows) return $xn ? 'awards+' . $xn . '/' . $xn : 'awards:empty';
    $res = tnd_awards_ingest($rows, 'gcc'); $res['new'] += $xn;
    tnd_pull_stamp('awards_gcc', 'awards_pulled_at');
    if ($first) save_setting('awards_gcc_full_v2', gmdate('c'));
    save_setting('awards_last_stats', json_encode(['at' => gmdate('c'), 'src' => 'gcc' . ($first ? ' (full)' : '')] + $res));
    return 'awards+' . $res['new'] . '/' . ($res['new'] + $res['updated'] + $res['skipped']);
}

/** قائمة الترسيات للعرض، اختياريًا مُرشّحة بالدولة. */
function tnd_awards_list(string $country = '', int $limit = 400): array
{
    tnd_awards_ensure();
    try {
        $sql = 'SELECT id, src, country, title, client, winner, sector, value_text, awarded_at, published_at, first_seen, url FROM gcc_awards WHERE hidden = 0';
        $args = [];
        if ($country !== '') { $sql .= ' AND country = ?'; $args[] = strtoupper($country); }
        $dup = mi_award_dup(); $limit = max(1, $limit);
        $sql .= ' ORDER BY COALESCE(awarded_at, published_at, first_seen) DESC, id DESC LIMIT ' . ($limit + count($dup));
        $st = db()->prepare($sql); $st->execute($args); $all = $st->fetchAll(); $at = []; $out = [];
        foreach ($all as $r) if (!isset($dup[$r['id']])) { $at[$r['id']] = count($out); $out[] = $r + ['more' => 0]; }
        // خبر آخر عن الصفقة نفسها: بطاقة واحدة، ويُكمل ما ينقصها من اسم الجهة أو الفائز أو القيمة
        foreach ($all as $r) if (isset($dup[$r['id']], $at[$dup[$r['id']]])) { $o = &$out[$at[$dup[$r['id']]]]; $o['more']++; foreach (['client', 'winner', 'value_text'] as $k) if (taws_blank($o[$k]) === '') $o[$k] = $r[$k]; unset($o); }
        return array_slice($out, 0, $limit);
    } catch (Throwable $e) { return []; }
}

/** عدد الترسيات (كلي أو لكل دولة). */
function tnd_awards_counts(): array
{
    tnd_awards_ensure();
    try {
        $no = ($dup = array_keys(mi_award_dup())) ? ' AND id NOT IN (' . implode(',', array_map('intval', $dup)) . ')' : ''; // العدّ بالصفقات لا بالأخبار
        $z = new DateTimeZone(site_timezone()); $ut = new DateTimeZone('UTC'); $m0 = (new DateTime('first day of this month 00:00', $z))->setTimezone($ut)->format('Y-m-d H:i:s'); // الشهر بتوقيت الشركة
        $mq = db()->prepare('SELECT COUNT(*) FROM gcc_awards WHERE hidden = 0 AND COALESCE(awarded_at, published_at) >= ? AND COALESCE(awarded_at, published_at) <= ?' . $no); $mq->execute([$m0, gmdate('Y-m-d H:i:s')]);
        $all = (int)db()->query('SELECT COUNT(*) FROM gcc_awards WHERE hidden = 0' . $no)->fetchColumn();
        $by = db()->query("SELECT country, COUNT(*) n FROM gcc_awards WHERE hidden = 0 AND country <> ''$no GROUP BY country ORDER BY n DESC")->fetchAll();
        return ['all' => $all, 'month' => (int)$mq->fetchColumn(), 'by' => array_column($by, 'n', 'country')];
    } catch (Throwable $e) { return ['all' => 0, 'month' => 0, 'by' => []]; }
}

/** يرد على المتصفح فورًا ويكمّل الشغل في الخلفية (لو السيرفر PHP-FPM). بيرجّع true لو الرد اتبعت. */
function tnd_bg_respond(array $payload): bool
{
    if (!function_exists('fastcgi_finish_request')) return false;
    ignore_user_abort(true); @set_time_limit(600);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    http_response_code(200); header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    fastcgi_finish_request(); $GLOBALS['ai_bg'] = true;
    return true;
}

/* ========== ضبط وقت السحب (نافذة بالساعة بدل اليوم) ========== */
/** هل حان وقت سحب هذا المصدر؟ النافذة الافتراضية ساعة. */
function tnd_pull_due(string $key, int $secs = 3600): bool
{
    $last = tnd_live('tenders_' . $key . '_at');
    if ($last === '') return true;
    $ts = strtotime($last . ' UTC');
    return $ts === false || (time() - $ts) >= $secs;
}
/** محاولة واحدة كل ربع ساعة لمصدر لا يستجيب أو يرجع فارغًا، بدل طلب جديد مع كل فتح للصفحة */
function tnd_try(string $key, int $secs = 900): bool
{
    $k = 'tenders_' . $key . '_try'; if ((int)tnd_live($k) > time() - $secs) return false;
    save_setting($k, (string)time()); return true;
}
/** يسجّل وقت آخر سحب لهذا المصدر + وقت آخر تحديث عام للعرض. */
function tnd_pull_stamp(string $key, string $display = 'tenders_pulled_at'): void
{
    $now = gmdate('Y-m-d H:i:s');
    save_setting('tenders_' . $key . '_at', $now);
    save_setting($display, $now);
}
/** عمر آخر تحديث بالثواني (لعرض "آخر تحديث منذ…")، أو null لو لسه مفيش. */
function tnd_pull_age(string $display = 'tenders_pulled_at'): ?int
{
    $v = (string)setting($display, '');
    if ($v === '') { $v = (string)setting('tenders_last_ingest', ''); }
    if ($v === '') return null;
    $ts = strtotime($v . ' UTC');
    return $ts === false ? null : max(0, time() - $ts);
}

/* ========== محرّك المصادر الموحّد ==========
 * كل مصدر = مفتاح + دولة + اسم + دالة سحب فوري + دالة تشغيل يومي. طريقة سحب واحدة لكل المصادر. */
function tnd_sources(): array
{
    return [
        'etimad'  => ['country' => 'SA', 'name' => t('اعتماد (السعودية)'),           'free' => true,  'pull' => 'tnd_etimad_pull_now',  'tick' => 'tnd_etimad_tick',  'on' => function_exists('tnd_etimad_on') ? tnd_etimad_on() : true],
        'tanafos' => ['country' => 'SA', 'name' => t('تنافُس · القطاع غير الربحي (السعودية)'), 'free' => true, 'pull' => 'tnd_tanafos_pull_now', 'tick' => 'tnd_tanafos_tick', 'on' => tnd_tanafos_on()],
        'forsah'  => ['country' => 'SA', 'name' => t('فُرصة · فرص تجارية (السعودية)'),       'free' => true, 'pull' => 'tnd_forsah_pull_now',  'tick' => 'tnd_forsah_tick',  'on' => tnd_forsah_on()],
        'bahrain' => ['country' => 'BH', 'name' => t('مجلس المناقصات (البحرين)'),     'free' => true,  'pull' => 'tnd_bahrain_pull_now', 'tick' => 'tnd_bahrain_tick', 'on' => tnd_bahrain_on()],
        'uae'     => ['country' => 'AE', 'name' => t('الإمارات (Tenders Arabia)'),    'free' => true,  'pull' => 'tnd_uae_pull_now',    'tick' => 'tnd_uae_tick',    'on' => tnd_ta_on()],
        'qatar'   => ['country' => 'QA', 'name' => t('قطر (Tenders Arabia)'),         'free' => true,  'pull' => 'tnd_qatar_pull_now',  'tick' => 'tnd_qatar_tick',  'on' => tnd_ta_on()],
        'kuwait'  => ['country' => 'KW', 'name' => t('الكويت (Tenders Arabia)'),      'free' => true,  'pull' => 'tnd_kuwait_pull_now', 'tick' => 'tnd_kuwait_tick', 'on' => tnd_ta_on()],
        'oman'    => ['country' => 'OM', 'name' => t('عُمان (Tenders Arabia)'),       'free' => true,  'pull' => 'tnd_oman_pull_now',   'tick' => 'tnd_oman_tick',   'on' => tnd_ta_on()],
        'gcc'     => ['country' => '',   'name' => t('كل الخليج (GCC Tender News)'),  'free' => true,  'pull' => 'tnd_gcc_pull_now',    'tick' => 'tnd_gcc_tick',    'on' => tnd_gcc_on(), 'multi' => true],
    ];
}
/** المصادر الشغّالة فقط. */
function tnd_sources_on(): array { return array_filter(tnd_sources(), function ($s) { return !empty($s['on']); }); }

/** سحب فوري موحّد من مصدر واحد بالمفتاح. بيرجّع نتيجة tnd_ingest أو يرمي استثناء. */
function tnd_source_pull_now(string $key): array
{
    $src = tnd_sources()[$key] ?? null;
    if (!$src || empty($src['on'])) throw new RuntimeException(t('المصدر غير متاح.'));
    $fn = $src['pull']; if (!function_exists($fn)) throw new RuntimeException(t('المصدر غير متاح.'));
    $r = (array)$fn();
    save_setting('tenders_pulled_at', gmdate('Y-m-d H:i:s'));
    return $r;
}

/** سحب فوري لكل المصادر الشغّالة دفعة واحدة (زر "تحديث"). بيرجّع إجماليات + أخطاء. */
function tnd_pull_all_now(): array
{
    if (defined('DEMO_MODE') && DEMO_MODE) { if (function_exists('demo_tenders_ensure')) demo_tenders_ensure(); return []; } // الديمو: منافسات اصطناعية، صفر سحب خارجي
    $tot = ['new' => 0, 'updated' => 0, 'skipped' => 0, 'sources' => 0]; $errs = [];
    if (function_exists('tndf_list')) { foreach (tndf_run(tndf_list()) as $fs) if ($fs['n'] > 0) { $tot['sources']++; $tot['new'] += $fs['new']; $tot['updated'] += $fs['n'] - $fs['new']; } }
    foreach (tnd_sources_on() as $key => $src) {
        if (empty($src['free'])) continue;
        try { $res = tnd_source_pull_now($key); $tot['sources']++; foreach (['new', 'updated', 'skipped'] as $k) $tot[$k] += (int)($res[$k] ?? 0); }
        catch (Throwable $e) { $errs[] = $key . ': ' . mb_substr($e->getMessage(), 0, 120); }
    }
    // الترسيات (جدول مستقل)
    try { if (function_exists('tnd_awards_pull_now')) { $aw = tnd_awards_pull_now(); $tot['awards_new'] = (int)($aw['new'] ?? 0); } } catch (Throwable $e) { $errs[] = 'awards: ' . mb_substr($e->getMessage(), 0, 120); }
    if ($tot['sources'] > 0 || isset($tot['awards_new'])) save_setting('tenders_pulled_at', gmdate('Y-m-d H:i:s'));
    $tot['errors'] = $errs;
    save_setting('tenders_refresh_last', json_encode(['at' => time(), 'new' => $tot['new'], 'awards' => (int)($tot['awards_new'] ?? 0), 'bad' => count($errs)])); // تقرؤه الصفحة لتخبر من ضغط الزر بالنتيجة
    if ($errs) error_log('tenders refresh: ' . implode(' | ', $errs));
    return $tot;
}

/** تشغيل يومي موحّد لكل المصادر المجانية (من الكرون). بيرجّع سطور وصف. */
/** هل يوجد ما يُسحب الآن؟ فحص خفيف قبل بدء عملية خلفية مع كل فتح للصفحة */
function tnd_auto_due(): bool
{
    foreach (tnd_sources_on() as $key => $src) if (!empty($src['free']) && function_exists($src['tick']) && tnd_pull_due($key)) return true;
    return function_exists('tnd_awards_tick') && tnd_pull_due('awards_gcc');
}
function tnd_sources_tick(): array
{
    if (defined('DEMO_MODE') && DEMO_MODE) { if (function_exists('demo_tenders_ensure')) demo_tenders_ensure(); return []; } // الديمو: منافسات اصطناعية، صفر سحب خارجي
    $out = []; if (!ai_lock('tnd_src', 0)) return []; // سحب آخر يعمل الآن (الكرون أو صفحة أخرى)
    try {
    foreach (tnd_sources_on() as $key => $src) {
        if (empty($src['free'])) continue;
        $fn = $src['tick']; if (!function_exists($fn) || !tnd_pull_due($key) || !tnd_try($key)) continue;
        try { $r = (string)$fn(); if ($r !== '') $out[] = $key . ': ' . $r; } catch (Throwable $e) { $out[] = $key . ': error'; }
    }
    // ترسيات العقود (جدول مستقل) تتحدّث يوميًا كمان
    if (function_exists('tnd_awards_tick')) { try { $r = tnd_awards_tick(); if ($r !== '') $out[] = $r; } catch (Throwable $e) { $out[] = 'awards: error'; } }
    if ($out) { try { tnd_feed_export(true); } catch (Throwable $e) {} }
    } finally { ai_unlock('tnd_src', 0); }
    return $out;
}

/** عمود التفاصيل يُفحص مرة واحدة، لا بأمر ALTER يحجز الجدول مع كل فتح */
function tnd_detail_col(): void
{
    if ((string)setting('tenders_detail_col', '') === '1') return;
    if (!db()->query("SHOW COLUMNS FROM tenders LIKE 'detail'")->fetch()) { try { db()->exec('ALTER TABLE tenders ADD COLUMN detail MEDIUMTEXT NULL'); } catch (Throwable $e) {} }
    save_setting('tenders_detail_col', '1');
}

/** ملف المنافسات الحقيقية (للقراءة بس) اللي الديمو بيعرضه. الديمو ما عندوش أي وصول لقاعدة الإنتاج، ده الجسر الوحيد. */
function tnd_feed_file(): string { return ROOT_DIR . '/uploads/feed/tenders.json'; }
function tnd_feed_export(bool $force = false): void
{
    if (defined('DEMO_MODE') && DEMO_MODE) return;
    $f = tnd_feed_file();
    if (!$force && is_file($f) && filemtime($f) > time() - 1800) return;
    $pdo = db(); tnd_detail_col();
    $t = $pdo->query("SELECT src, ext_id, ref, id_str, name, agency, branch, type, activity, booklet, published_at, inquiry_at, deadline, first_seen, last_seen, region, country, url, detail FROM tenders WHERE deadline >= NOW() - INTERVAL 7 DAY ORDER BY deadline LIMIT 6000")->fetchAll(PDO::FETCH_ASSOC);
    $a = [];
    try { tnd_awards_ensure(); $a = $pdo->query("SELECT src, ext_id, country, title, client, winner, sector, value_text, awarded_at, published_at, url, detail FROM gcc_awards WHERE hidden = 0 ORDER BY COALESCE(awarded_at, published_at) DESC LIMIT 3000")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
    if (!$t) return; // ما نمسحش آخر نسخة سليمة بملف فاضي
    @mkdir(dirname($f), 0755, true);
    $tmp = $f . '.' . getmypid();
    if (@file_put_contents($tmp, json_encode(['at' => gmdate('Y-m-d H:i:s'), 'tenders' => $t, 'awards' => $a], JSON_UNESCAPED_UNICODE)) !== false) @rename($tmp, $f);
}

/** تفاصيل منافسة كاملة من صفحة مصدرها (تتخزن أول مرة). بيرجّع ['facts'=>[[k,v]],'story'=>[[h|p, text]],'sources'=>[[name,url]]]. */
function tnd_detail(int $id, bool $fresh = true): array
{
    $pdo = db(); tnd_detail_col();
    $st = $pdo->prepare('SELECT * FROM tenders WHERE id=?'); $st->execute([$id]); $t = $st->fetch();
    if (!$t) return [];
    $old = !empty($t['detail']) ? json_decode((string)$t['detail'], true) : null; $old = is_array($old) ? $old : null;
    if (defined('DEMO_MODE') && DEMO_MODE) return $old ?? []; // الديمو: صفر اتصال خارجي
    // المصادر الرسمية: حقائق موسّعة تتجدد للمنافسات المفتوحة. الصفحة العامة (fresh=false) تكتفي بالمحفوظ
    if (function_exists('tdx_has') && tdx_has($t) && ($old === null || ($fresh && tdx_stale($t, $old)))) {
        try { $new = tdx_fetch($t); } catch (Throwable $e) { $new = null; }
        if ($new) {
            if (!$new['story'] && !empty($old['story'])) $new['story'] = $old['story'];
            if (!empty($new['part']) && !empty($old['x'])) $new['x'] += (array)$old['x'];
            try { $pdo->prepare('UPDATE tenders SET detail = ? WHERE id = ?')->execute([json_encode($new, JSON_UNESCAPED_UNICODE), $id]); } catch (Throwable $e) {}
            return $new;
        }
    }
    if ($old !== null) return $old;
    $url = tnd_src_url($t); $d = [];
    $clean = fn($s) => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string)$s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    if (preg_match('#gcctendernews\.com/ar/(opportunities/[a-z0-9\-]+)/#', $url, $m)) {
        $h = tnd_gcc_req($m[1], 1);
        if ($h !== '') {
            $d = ['facts' => [], 'story' => [], 'sources' => []];
            if (preg_match('#<section class="facts[^"]*"[^>]*>(.*?)</section>#is', $h, $fs) && preg_match_all('#<dt>(.*?)</dt>\s*<dd>(.*?)</dd>#is', $fs[1], $ff, PREG_SET_ORDER))
                foreach ($ff as $f) { $k = $clean($f[1]); $v = $clean($f[2]); if ($k !== '' && $v !== '' && $k !== 'المصدر') $d['facts'][] = [$k, $v]; }
            if (preg_match('#id="full-story"[^>]*>(.*?)</div>\s*<section#is', $h, $sm) && preg_match_all('#<(h2|p)[^>]*>(.*?)</\1>#is', $sm[1], $pp, PREG_SET_ORDER))
                foreach ($pp as $p) { $x = $clean($p[2]); if ($x !== '') $d['story'][] = [strtolower($p[1]), $x]; }
            if (preg_match('#<section class="sources">(.*?)</section>#is', $h, $so) && preg_match_all('#<a href="(https?://[^"]+)"[^>]*>(.*?)</a>#is', $so[1], $aa, PREG_SET_ORDER))
                foreach ($aa as $a) $d['sources'][] = [$clean($a[2]), $a[1]];
        }
    } elseif (preg_match('#^https://www\.tendersarabia\.com/#', $url)) {
        $ch = net_curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Safari/605.1.15']]);
        $h = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($code !== 200 || $h === '') return []; // الموقع لا يرد: لا محاولة ثانية على العنوان نفسه
        if ($h !== '') {
            $d = ['facts' => [], 'story' => [], 'sources' => []];
            $map = ['Notice Type' => 'نوع الإعلان', 'TA Ref. No' => 'الرقم المرجعي', 'Tender Value' => 'قيمة المنافسة', 'Posting Date' => 'تاريخ النشر', 'Deadline' => 'آخر موعد'];
            if (preg_match('#Other Information</h3>(.*?)Purchaser#is', $h, $oi) && preg_match_all('#<p>(.*?)</p>#is', $oi[1], $pp))
                foreach ($pp[1] as $p) { $x = $clean($p); if (str_contains($x, ':') && !str_contains($x, 'Login')) { [$k, $v] = array_map('trim', explode(':', $x, 2)); if ($v !== '' && $v !== 'Refer Document') $d['facts'][] = [$map[$k] ?? $k, $v]; } }
            if (preg_match('#Summary:\s*([^<]+)#', $h, $su)) $d['story'][] = ['p', $clean($su[1])];
            $d['locked'] = true; // باقي التفاصيل في المصدر محتاجة تسجيل دخول
        }
    }
    // وصف المنافسة: تنافس (API عام) واعتماد (صفحة الزائر) وأي مصدر تاني (وصف الصفحة)
    if (!$d) {
        $get = function (string $u, int $to = 20): string { $ch = net_curl_init($u); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $to, CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'Accept-Language: ar,en;q=0.8']]);
            $h = (string)curl_exec($ch); $c = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); return $c === 200 ? $h : ''; };
        $desc = ''; $facts = [];
        if (preg_match('#tanafos\.sa/competition-details/(\d+)#', $url, $m)) {
            $j = json_decode($get(tnd_tanafos_api() . '/api/Bid/public-bid-details/' . $m[1]), true);
            if (is_array($j)) { $desc = $clean($j['objective'] ?? ''); }
        } elseif (str_contains($url, 'tenders.etimad.sa/Tender/DetailsForVisitor')) {
            $h = $get($url, 25);
            if ($h !== '') { $tx = $clean(preg_replace('#<(script|style)[^>]*>.*?</\1>#is', ' ', $h));
                if (preg_match('/الغرض من المنافسة (.*?) \.\.\.عرض المزيد\.\.\. (.*?) \.\.\.عرض الأقل/u', $tx, $m)) $desc = trim($m[2]);
                elseif (preg_match('/الغرض من المنافسة (.{5,1500}?) (?:قيمة وثائق المنافسة|حالة المنافسة)/u', $tx, $m)) $desc = trim($m[1]);
                foreach (['مدة العقد' => '/مدة العقد (.{1,30}?) (?:هل|نوع|الجهة)/u', 'قيمة وثائق المنافسة' => '/قيمة وثائق المنافسة (.{1,30}?) (?:حالة|مدة)/u'] as $k => $re) if (preg_match($re, $tx, $m)) $facts[] = [$k, trim($m[1])]; }
        } elseif ($url !== '' && !str_contains($url, 'etimad.sa')) {
            $h = $get($url, 15);
            if ($h !== '' && preg_match('#<meta[^>]+(?:name|property)=["\'](?:og:)?description["\'][^>]+content=["\']([^"\']{40,})#i', $h, $m)) $desc = $clean($m[1]);
        }
        $desc = trim(preg_replace('/\s+/u', ' ', str_replace(["\r", '&#xD;', '&#xA;'], ' ', html_entity_decode($desc, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
        if ($desc !== '' && tnd_norm($desc) === tnd_norm((string)$t['name'])) $desc = '';
        if ($desc !== '' || $facts) $d = ['facts' => $facts, 'story' => $desc !== '' ? [['h2', 'وصف المنافسة'], ['p', mb_substr($desc, 0, 3000)]] : [], 'sources' => []];
    }
    if ($d) { try { $pdo->prepare('UPDATE tenders SET detail=? WHERE id=?')->execute([json_encode($d, JSON_UNESCAPED_UNICODE), $id]); } catch (Throwable $e) {} }
    return $d;
}

/** اسم المصدر المختصر للعرض */
function tnd_src_name(array $t): string
{
    $m = ['etimad' => t('اعتماد'), 'tanafos' => t('تنافُس'), 'forsah' => t('فُرصة'), 'bahrain' => t('مجلس المناقصات (البحرين)')];
    return $m[$t['src']] ?? (str_starts_with((string)$t['src'], 'f_wb') ? t('البنك الدولي') : t('المصدر'));
}

/** علم الدولة SVG (الإيموجي مابيظهرش على ويندوز). */
function tnd_flag_svg(string $c, string $cls = 'tnd-flag'): string
{
    $c = strtoupper($c);
    $saw = fn(int $n, float $x0, float $x1, string $col) => '<path fill="' . $col . '" d="M' . $x0 . ' 0' . implode('', array_map(fn($i) => 'L' . $x1 . ' ' . round(($i + .5) * 20 / $n, 2) . 'L' . $x0 . ' ' . round(($i + 1) * 20 / $n, 2), range(0, $n - 1))) . 'L30 20L30 0Z"/>';
    $b = match ($c) {
        'SA' => '<rect width="30" height="20" fill="#006c35"/><path d="M8 7.5h14M9 9.5h12" stroke="#fff" stroke-width=".9" stroke-linecap="round" stroke-dasharray="1.6 .7"/><path d="M8.5 13.2h12l1.2-.8" stroke="#fff" stroke-width=".8" fill="none" stroke-linecap="round"/>',
        'AE' => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#00732f"/><rect y="13.33" width="30" height="6.67" fill="#000"/><rect width="8" height="20" fill="#ff0000"/>',
        'BH' => '<rect width="30" height="20" fill="#fff"/>' . $saw(5, 12, 8, '#ce1126'),
        'QA' => '<rect width="30" height="20" fill="#fff"/>' . $saw(9, 11, 8, '#8a1538'),
        'KW' => '<rect width="30" height="20" fill="#fff"/><rect width="30" height="6.67" fill="#007a3d"/><rect y="13.33" width="30" height="6.67" fill="#ce1126"/><path d="M0 0L7.5 6.67V13.33L0 20Z" fill="#000"/>',
        'OM' => '<rect width="30" height="20" fill="#db161b"/><rect x="9" width="21" height="6.67" fill="#fff"/><rect x="9" y="13.33" width="21" height="6.67" fill="#008000"/>',
        'EG' => '<rect width="30" height="6.67" fill="#ce1126"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#000"/><circle cx="15" cy="10" r="1.8" fill="#c09300"/>',
        'IQ' => '<rect width="30" height="6.67" fill="#ce1126"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#000"/><text x="15" y="12.3" font-size="4" text-anchor="middle" fill="#007a3d">الله أكبر</text>',
        'SY' => '<rect width="30" height="6.67" fill="#ce1126"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#000"/><circle cx="11" cy="10" r="1.3" fill="#007a3d"/><circle cx="19" cy="10" r="1.3" fill="#007a3d"/>',
        'YE' => '<rect width="30" height="6.67" fill="#ce1126"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#000"/>',
        'JO' => '<rect width="30" height="6.67" fill="#000"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#007a3d"/><path d="M0 0L13 10L0 20Z" fill="#ce1126"/>',
        'PS' => '<rect width="30" height="6.67" fill="#000"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#007a3d"/><path d="M0 0L11 10L0 20Z" fill="#ce1126"/>',
        'SD' => '<rect width="30" height="6.67" fill="#d21034"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#000"/><path d="M0 0L11 10L0 20Z" fill="#007229"/>',
        'LY' => '<rect width="30" height="5" fill="#e70013"/><rect y="5" width="30" height="10" fill="#000"/><rect y="15" width="30" height="5" fill="#239e46"/><circle cx="15" cy="10" r="2" fill="#fff"/>',
        'LB' => '<rect width="30" height="5" fill="#ed1c24"/><rect y="5" width="30" height="10" fill="#fff"/><rect y="15" width="30" height="5" fill="#ed1c24"/><path d="M15 6L18 13H12Z" fill="#00a651"/>',
        'TN' => '<rect width="30" height="20" fill="#e70013"/><circle cx="15" cy="10" r="4.5" fill="#fff"/><circle cx="15.6" cy="10" r="3" fill="#e70013"/>',
        'DZ' => '<rect width="15" height="20" fill="#006233"/><rect x="15" width="15" height="20" fill="#fff"/><circle cx="15" cy="10" r="4" fill="#d21034"/><circle cx="16" cy="10" r="3.2" fill="#fff"/>',
        'MA' => '<rect width="30" height="20" fill="#c1272d"/><path d="M15 5.5L16.3 9.5H20.3L17 12L18.3 16L15 13.5L11.7 16L13 12L9.7 9.5H13.7Z" fill="none" stroke="#006233" stroke-width=".8"/>',
        'MR' => '<rect width="30" height="20" fill="#00a95c"/><rect width="30" height="3" fill="#d01c1f"/><rect y="17" width="30" height="3" fill="#d01c1f"/><circle cx="15" cy="9" r="4" fill="#ffd700"/><circle cx="15" cy="7.2" r="3.6" fill="#00a95c"/>',
        'SO' => '<rect width="30" height="20" fill="#41DD8F"/><path d="M15 5L16.2 8.7H20.1L17 11L18.1 14.7L15 12.4L11.9 14.7L13 11L9.9 8.7H13.8Z" fill="#fff"/>',
        'DJ' => '<rect width="30" height="10" fill="#6AE7A9"/><rect y="10" width="30" height="10" fill="#12ad2b"/><path d="M0 0L14 10L0 20Z" fill="#fff"/><circle cx="5" cy="10" r="1.4" fill="#d7141a"/>',
        'KM' => '<rect width="30" height="5" fill="#ffc61e"/><rect y="5" width="30" height="5" fill="#fff"/><rect y="10" width="30" height="5" fill="#ce1126"/><rect y="15" width="30" height="5" fill="#3AC47F"/><path d="M0 0L13 10L0 20Z" fill="#3d8e33"/>',
        'DE' => '<rect width="30" height="6.67" fill="#000"/><rect y="6.67" width="30" height="6.67" fill="#dd0000"/><rect y="13.33" width="30" height="6.67" fill="#ffce00"/>',
        'NL' => '<rect width="30" height="6.67" fill="#ae1c28"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#21468b"/>',
        'RU' => '<rect width="30" height="6.67" fill="#fff"/><rect y="6.67" width="30" height="6.67" fill="#0039a6"/><rect y="13.33" width="30" height="6.67" fill="#d52b1e"/>',
        'AT' => '<rect width="30" height="6.67" fill="#ed2939"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#ed2939"/>',
        'FR' => '<rect width="10" height="20" fill="#002654"/><rect x="10" width="10" height="20" fill="#fff"/><rect x="20" width="10" height="20" fill="#ce1126"/>',
        'IT' => '<rect width="10" height="20" fill="#009246"/><rect x="10" width="10" height="20" fill="#fff"/><rect x="20" width="10" height="20" fill="#ce2b37"/>',
        'BE' => '<rect width="10" height="20" fill="#000"/><rect x="10" width="10" height="20" fill="#fdda24"/><rect x="20" width="10" height="20" fill="#ef3340"/>',
        'IE' => '<rect width="10" height="20" fill="#169b62"/><rect x="10" width="10" height="20" fill="#fff"/><rect x="20" width="10" height="20" fill="#ff883e"/>',
        'SE' => '<rect width="30" height="20" fill="#006aa7"/><rect x="8" width="4" height="20" fill="#fecc00"/><rect y="8" width="30" height="4" fill="#fecc00"/>',
        'FI' => '<rect width="30" height="20" fill="#fff"/><rect x="8" width="4" height="20" fill="#003580"/><rect y="8" width="30" height="4" fill="#003580"/>',
        'DK' => '<rect width="30" height="20" fill="#c8102e"/><rect x="8" width="4" height="20" fill="#fff"/><rect y="8" width="30" height="4" fill="#fff"/>',
        'NO' => '<rect width="30" height="20" fill="#ba0c2f"/><rect x="8" width="4" height="20" fill="#fff"/><rect y="8" width="30" height="4" fill="#fff"/><rect x="9" width="2" height="20" fill="#00205b"/><rect y="9" width="30" height="2" fill="#00205b"/>',
        'CZ' => '<rect width="30" height="10" fill="#fff"/><rect y="10" width="30" height="10" fill="#d7141a"/><path d="M0 0L15 10L0 20Z" fill="#11457e"/>',
        'PL' => '<rect width="30" height="10" fill="#fff"/><rect y="10" width="30" height="10" fill="#dc143c"/>',
        'TW' => '<rect width="30" height="20" fill="#fe0000"/><rect width="15" height="10" fill="#000095"/><circle cx="7.5" cy="5" r="2.6" fill="#fff"/>',
        'US' => '<rect y="0.0" width="30" height="1.54" fill="#b22234"/><rect y="3.08" width="30" height="1.54" fill="#b22234"/><rect y="6.16" width="30" height="1.54" fill="#b22234"/><rect y="9.24" width="30" height="1.54" fill="#b22234"/><rect y="12.32" width="30" height="1.54" fill="#b22234"/><rect y="15.4" width="30" height="1.54" fill="#b22234"/><rect y="18.48" width="30" height="1.54" fill="#b22234"/><rect width="13" height="10.8" fill="#3c3b6e"/>',
        'GB' => '<rect width="30" height="20" fill="#012169"/><path d="M0 0L30 20M30 0L0 20" stroke="#fff" stroke-width="4"/><path d="M0 0L30 20M30 0L0 20" stroke="#c8102e" stroke-width="1.5"/><path d="M15 0V20M0 10H30" stroke="#fff" stroke-width="6"/><path d="M15 0V20M0 10H30" stroke="#c8102e" stroke-width="3.5"/>',
        'CN' => '<rect width="30" height="20" fill="#de2910"/><circle cx="6" cy="6" r="2.6" fill="#ffde00"/>',
        'JP' => '<rect width="30" height="20" fill="#fff"/><circle cx="15" cy="10" r="5.5" fill="#bc002d"/>',
        'KR' => '<rect width="30" height="20" fill="#fff"/><circle cx="15" cy="10" r="4.5" fill="#cd2e3a"/><path d="M10.5 10a4.5 4.5 0 009 0z" fill="#0047a0"/>',
        'IN' => '<rect width="30" height="6.67" fill="#ff9933"/><rect y="6.67" width="30" height="6.67" fill="#fff"/><rect y="13.33" width="30" height="6.67" fill="#138808"/><circle cx="15" cy="10" r="2" fill="none" stroke="#000080" stroke-width=".6"/>',
        'TR' => '<rect width="30" height="20" fill="#e30a17"/><circle cx="12" cy="10" r="5" fill="#fff"/><circle cx="13.3" cy="10" r="4" fill="#e30a17"/><circle cx="18.5" cy="10" r="1.6" fill="#fff"/>',
        'PK' => '<rect width="30" height="20" fill="#01411c"/><rect width="7.5" height="20" fill="#fff"/><circle cx="19" cy="10" r="5" fill="#fff"/><circle cx="20.5" cy="9" r="4.2" fill="#01411c"/>',
        'CH' => '<rect width="30" height="20" fill="#d52b1e"/><rect x="13" y="4" width="4" height="12" fill="#fff"/><rect x="9" y="8" width="12" height="4" fill="#fff"/>',
        'ES' => '<rect width="30" height="20" fill="#aa151b"/><rect y="5" width="30" height="10" fill="#f1bf00"/>',
        'CA' => '<rect width="30" height="20" fill="#fff"/><rect width="7.5" height="20" fill="#d52b1e"/><rect x="22.5" width="7.5" height="20" fill="#d52b1e"/><path d="M15 5l1.5 3 2-1-1 4h-5l-1-4 2 1z" fill="#d52b1e"/>',
        'AU' => '<rect width="30" height="20" fill="#012169"/><circle cx="22" cy="12" r="1.2" fill="#fff"/><circle cx="7" cy="15" r="1.6" fill="#fff"/>',
        'SG' => '<rect width="30" height="10" fill="#ef3340"/><rect y="10" width="30" height="10" fill="#fff"/><circle cx="6" cy="5" r="3" fill="#fff"/><circle cx="7" cy="5" r="2.6" fill="#ef3340"/>',
        'MY' => '<rect y="0.0" width="30" height="1.43" fill="#cc0001"/><rect y="2.86" width="30" height="1.43" fill="#cc0001"/><rect y="5.72" width="30" height="1.43" fill="#cc0001"/><rect y="8.58" width="30" height="1.43" fill="#cc0001"/><rect y="11.44" width="30" height="1.43" fill="#cc0001"/><rect y="14.3" width="30" height="1.43" fill="#cc0001"/><rect y="17.16" width="30" height="1.43" fill="#cc0001"/><rect width="15" height="11.4" fill="#010066"/>',
        'ID' => '<rect width="30" height="10" fill="#ce1126"/><rect y="10" width="30" height="10" fill="#fff"/>',
        default => '',
    };
    if ($b === '') $b = '<rect width="30" height="20" fill="#e5ebe7"/><circle cx="15" cy="10" r="5.5" fill="none" stroke="#8c9992" stroke-width="1.1"/><path d="M9.5 10h11M15 4.5c2.2 2.8 2.2 8.2 0 11M15 4.5c-2.2 2.8-2.2 8.2 0 11" stroke="#8c9992" stroke-width=".9" fill="none"/>';
    return '<svg class="' . e($cls) . '" viewBox="0 0 30 20" aria-hidden="true" preserveAspectRatio="xMidYMid slice">' . $b . '</svg>';
}

/** مقابلات إنجليزية لكلمات البحث (منافسات الخليج وعُمان بالإنجليزي). كاش عام بمفتاح الكلمة الموحّدة. */
function tnd_en_map(): array
{
    static $m = null; if ($m !== null) return $m;
    $m = json_decode((string)setting('tnd_en_map', ''), true); if (!is_array($m)) $m = [];
    return $m;
}
/** يكمّل الترجمات الناقصة بطلب ذكاء اصطناعي واحد (بيتنده في الخلفية مع التحديث التلقائي). */
function tnd_en_fill(array $words): int
{
    if (function_exists('tnd_ai_on') && !tnd_ai_on()) return 0; // المفتاح مغلق
    $m = tnd_en_map(); $miss = [];
    foreach ($words as $w) { $k = tnd_norm($w); if ($k !== '' && !isset($m[$k]) && !preg_match('/[A-Za-z]/', $w)) $miss[$k] = $w; }
    if (!$miss) return 0;
    $miss = array_slice($miss, 0, 60, true);
    try {
        $r = ai_chat([['role' => 'system', 'content' => 'TENDER_EN_TERMS_JSON. For each Arabic procurement keyword give 1-4 short English equivalents exactly as they appear in GCC tender titles (lowercase, 1-3 words, no generic words like "services", "supply", "project", "works"). Return ONLY JSON object: {"<arabic>":["en1","en2"]}'],
            ['role' => 'user', 'content' => implode("\n", array_values($miss))]], 1200, 'analyze');
        $j = kb_parse_json((string)($r['text'] ?? ''));
    } catch (Throwable $e) { return 0; }
    if (!is_array($j)) return 0;
    $stop = array_flip(['services', 'service', 'supply', 'project', 'works', 'work', 'maintenance', 'general', 'management', 'system', 'systems', 'contract']);
    $n = 0;
    foreach ($j as $ar => $ens) {
        $k = tnd_norm((string)$ar); if (!isset($miss[$k])) continue;
        $out = [];
        foreach ((array)$ens as $e) { $e = strtolower(trim(preg_replace('/[^A-Za-z0-9 &\-]/', ' ', (string)$e))); $e = trim(preg_replace('/\s+/', ' ', $e)); if (strlen($e) >= 2 && strlen($e) <= 40 && !isset($stop[$e])) $out[] = $e; }
        $m[$k] = array_values(array_unique(array_slice($out, 0, 4))); $n++;
    }
    foreach ($miss as $k => $_) if (!isset($m[$k])) $m[$k] = []; // مانعيدش نسأل على نفس الكلمة
    if (count($m) > 3000) $m = array_slice($m, -3000, null, true);
    save_setting('tnd_en_map', json_encode($m, JSON_UNESCAPED_UNICODE));
    return $n;
}
require_once __DIR__ . '/tender_feeds.php';
require_once __DIR__ . '/tender_words.php';
require_once __DIR__ . '/tender_lang.php';
