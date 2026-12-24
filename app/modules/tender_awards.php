<?php
/* المنافسات المرساة (اعتماد): مين كسب، بكام، ومين اتقدم - عن طريق أدوات Apify
 * ثم: بيانات التواصل مع الفايز (Google Maps ثم Apollo)، ومطابقة نطاق المنافسة مع خدماتنا من ملف الشركة، وعميل + عرض سعر بضغطة. */

function taw_actors(): array
{
    return [
        'automatic~etimad-awards-scraper' => ['name' => 'Etimad Award Results (automatic)', 'price' => 0.01, 'desc' => t('الأرخص: 0.01 دولار لكل ترسية. يبحث بكلمة واحدة في التشغيلة، فنشغّل تشغيلة لكل كلمة.')],
        'dottti~etimad-awards' => ['name' => 'Etimad Award Results (dottti)', 'price' => 0.03, 'desc' => t('0.03 دولار لكل ترسية، ومجرّبة أكثر. تبحث بكل الكلمات في تشغيلة واحدة.')],
    ];
}
function taw_actor(): string { $a = (string)setting('taw_actor_' . (int)ws('id'), ''); return isset(taw_actors()[$a]) ? $a : 'automatic~etimad-awards-scraper'; }
function taw_on(): bool { return function_exists('tnd_apify_on') && tnd_apify_on(); }
function taw_words(): array
{
    if (function_exists('tnd_paid_words') && ($w = tnd_paid_words(30))) return $w;
    $w = [];
    if (!$w && function_exists('tnd_kb_words')) $w = tnd_kb_words();
    return array_values(array_slice(array_filter(array_map('trim', $w), function ($x) { return (bool)preg_match('/\p{Arabic}/u', $x); }), 0, 40));
}
/** يبدأ تشغيلات البحث في الترسيات. $words: كلمات المجال، $days: آخر كام يوم، $max: أقصى عدد نتائج (= سقف التكلفة) */
function taw_start(array $words, int $days, int $max): array
{
    $wid = (int)ws('id'); $actor = taw_actor(); $words = array_values(array_slice(array_filter(array_map(function ($x) { return mb_substr(trim((string)$x), 0, 60); }, $words)), 0, 10));
    if (!$words) throw new RuntimeException(t('اكتب كلمة واحدة على الأقل (مجال عملك).'));
    $days = max(7, min(730, $days)); $max = max(10, min(2000, $max));
    $runs = json_decode((string)setting('taw_runs_' . $wid, '[]'), true) ?: [];
    if ($actor === 'dottti~etimad-awards') {
        $in = ['keywords' => $words, 'matchMode' => 'any', 'offerDeadlineFrom' => date('Y-m-d', time() - $days * 86400), 'offerDeadlineTo' => date('Y-m-d'), 'maxItems' => $max, 'maxTendersChecked' => $max * 4];
        $r = tnd_apify_req('POST', '/v2/acts/' . rawurlencode($actor) . '/runs', $in);
        $runs[] = ['id' => (string)($r['data']['id'] ?? ''), 'actor' => $actor, 'kw' => implode('، ', $words), 'at' => time()];
    } else {
        $per = max(5, (int)floor($max / count($words)));
        foreach ($words as $w) {
            $r = tnd_apify_req('POST', '/v2/acts/' . rawurlencode($actor) . '/runs', ['keyword' => $w, 'publishedWithinDays' => $days, 'maxResults' => $per, 'includeBidders' => true]);
            $runs[] = ['id' => (string)($r['data']['id'] ?? ''), 'actor' => $actor, 'kw' => $w, 'at' => time()];
        }
    }
    $runs = array_values(array_filter($runs, function ($x) { return $x['id'] !== ''; }));
    save_setting('taw_runs_' . $wid, json_encode(array_slice($runs, -30), JSON_UNESCAPED_UNICODE));
    log_activity('tenders.awards_search', implode(',', $words));
    return $runs;
}
/** يلم التشغيلات اللي خلصت. بيرجع [جديد، شغال] */
function taw_collect(): array
{
    $wid = (int)ws('id'); $runs = json_decode((string)setting('taw_runs_' . $wid, '[]'), true) ?: []; $left = []; $new = 0; $err = '';
    foreach ($runs as $run) {
        try { $r = tnd_apify_req('GET', '/v2/actor-runs/' . rawurlencode($run['id'])); } catch (Throwable $e) { $left[] = $run; $err = $e->getMessage(); continue; }
        $st = (string)($r['data']['status'] ?? '');
        if (in_array($st, ['READY', 'RUNNING'], true)) { $left[] = $run; continue; }
        if ($st !== 'SUCCEEDED' && $st !== 'TIMED-OUT') { $err = t('تشغيلة «%s» فشلت في Apify (%s).', $run['kw'], $st); continue; }
        $ds = (string)($r['data']['defaultDatasetId'] ?? '');
        for ($off = 0; $off < 5000 && $ds !== ''; $off += 500) {
            $items = tnd_apify_req('GET', '/v2/datasets/' . rawurlencode($ds) . '/items?clean=1&format=json&limit=500&offset=' . $off);
            if (!$items || !isset($items[0])) break;
            foreach ($items as $it) $new += taw_ingest($it, (string)$run['actor'], (string)$run['kw']);
            if (count($items) < 500) break;
        }
    }
    save_setting('taw_runs_' . $wid, json_encode($left, JSON_UNESCAPED_UNICODE));
    if ($err !== '') save_setting('taw_err_' . $wid, $err); elseif (!$left) save_setting('taw_err_' . $wid, '');
    return ['new' => $new, 'running' => count($left), 'error' => $err];
}
/** صف من أي أداة من الاتنين → صف (أو أكتر لو الترسية مقسّمة) في جدولنا */
function taw_ingest(array $x, string $actor, string $kw): int
{
    $wid = (int)ws('id'); $rows = [];
    $base = ['ref' => (string)($x['referenceNumber'] ?? ''), 'name' => (string)($x['title'] ?? $x['tenderName'] ?? ''), 'agency' => (string)($x['buyer'] ?? $x['agencyName'] ?? ''), 'branch' => (string)($x['branch'] ?? $x['branchName'] ?? ''),
        'activity' => (string)($x['activity'] ?? $x['tenderActivityName'] ?? ''), 'ttype' => (string)($x['tenderType'] ?? $x['tenderTypeName'] ?? ''), 'url' => (string)($x['url'] ?? ''),
        'published' => tnd_dt($x['publishedAt'] ?? $x['lastOfferPresentationDate'] ?? null), 'total' => (float)($x['awardedValueTotal'] ?? $x['totalAwardSar'] ?? 0), 'atype' => (string)($x['awardTypeArabic'] ?? $x['awardType'] ?? '')];
    $bid = []; foreach ((array)($x['bidders'] ?? []) as $b) if (is_array($b)) $bid[] = ['s' => (string)($b['supplier'] ?? $b['supplierName'] ?? ''), 'v' => (float)($b['offerValue'] ?? $b['offerSar'] ?? 0), 'r' => (string)($b['technicalResult'] ?? '')];
    if (isset($x['supplier'])) $rows[] = ['winner' => (string)$x['supplier'], 'award' => (float)($x['awardedValue'] ?? 0)];
    foreach ((array)($x['winners'] ?? []) as $w) if (is_array($w)) $rows[] = ['winner' => (string)($w['supplierName'] ?? ''), 'award' => (float)($w['awardSar'] ?? $w['offerSar'] ?? 0)];
    if (($x['awardStatus'] ?? '') === 'not_announced' || !$rows) return 0;
    $n = 0;
    $ins = db()->prepare('INSERT INTO tender_awards (workspace_id, ukey, ref, tender_name, agency, branch, activity, ttype, url, published_at, winner, award_sar, total_sar, award_type, bidders, bidder_count, actor, kw)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE award_sar = VALUES(award_sar), total_sar = VALUES(total_sar), bidders = VALUES(bidders), bidder_count = VALUES(bidder_count)');
    foreach ($rows as $w) {
        if (trim($w['winner']) === '') continue;
        $uk = sha1(($base['ref'] !== '' ? $base['ref'] : $base['url']) . '|' . mb_strtolower(trim($w['winner'])));
        $ins->execute([$wid, $uk, mb_substr($base['ref'], 0, 40), mb_substr($base['name'], 0, 500), mb_substr($base['agency'], 0, 255), mb_substr($base['branch'], 0, 255), mb_substr($base['activity'], 0, 255), mb_substr($base['ttype'], 0, 80),
            mb_substr($base['url'], 0, 600), $base['published'], mb_substr($w['winner'], 0, 255), $w['award'], $base['total'] ?: $w['award'], mb_substr($base['atype'], 0, 40), json_encode($bid, JSON_UNESCAPED_UNICODE), count($bid), $actor, mb_substr($kw, 0, 120)]);
        if ($ins->rowCount() === 1) $n++;
    }
    return $n;
}
function taw_list(string $q = '', int $limit = 300): array
{
    $w = 'workspace_id = ?'; $p = [(int)ws('id')];
    if ($q !== '') { $w .= ' AND (tender_name LIKE ? OR winner LIKE ? OR agency LIKE ? OR activity LIKE ?)'; for ($i = 0; $i < 4; $i++) $p[] = '%' . $q . '%'; }
    $st = db()->prepare("SELECT * FROM tender_awards WHERE $w ORDER BY published_at DESC, id DESC LIMIT " . (int)$limit); $st->execute($p);
    return $st->fetchAll();
}
function taw_get(int $id): ?array { $st = db()->prepare('SELECT * FROM tender_awards WHERE id = ? AND workspace_id = ?'); $st->execute([$id, (int)ws('id')]); return $st->fetch() ?: null; }

/** مطابقة نطاق المنافسة مع خدماتنا (ملف الشركة) بالكلمات المشتركة - من غير ذكاء اصطناعي */
function taw_match(array $a): array
{
    $kb = function_exists('kb_get') ? kb_get((int)ws('id')) : [];
    $rows = (array)($kb['services']['rows'] ?? []); if (!$rows) return [];
    $tt = kb_terms($a['tender_name'] . ' ' . $a['activity']); if (!$tt) return [];
    $out = [];
    foreach ($rows as $r) {
        $name = (string)($r['name'] ?? reset($r) ?? ''); if (trim($name) === '') continue;
        $st = kb_terms($name . ' ' . (string)($r['details'] ?? '') . ' ' . (string)($r['desc'] ?? ''));
        $hit = 0; foreach ($tt as $w) foreach ($st as $x) if ($x === $w || (mb_strlen($w) > 4 && (mb_strpos($x, $w) === 0 || mb_strpos($w, $x) === 0))) { $hit++; break; }
        if ($hit) $out[] = ['name' => $name, 'price' => (string)($r['price'] ?? ''), 'score' => $hit];
    }
    usort($out, function ($x, $y) { return $y['score'] <=> $x['score']; });
    return array_slice($out, 0, 8);
}
/** بيانات التواصل مع الشركة الفايزة: Google Maps (تليفون، موقع، عنوان) ثم Apollo بالموقع لو مربوط */
function taw_contact(array $a): array
{
    $c = json_decode((string)($a['contact'] ?? ''), true) ?: [];
    if (!empty($c['at']) && $c['at'] > time() - 30 * 86400) return $c;
    $c = ['at' => time(), 'phone' => '', 'website' => '', 'address' => '', 'maps' => '', 'rating' => null, 'source' => '', 'apollo' => null];
    try {
        $items = tnd_apify_req('POST', '/v2/acts/' . rawurlencode('compass~crawler-google-places') . '/run-sync-get-dataset-items?timeout=120', ['searchStringsArray' => [$a['winner']], 'locationQuery' => 'Saudi Arabia', 'maxCrawledPlacesPerSearch' => 1, 'language' => 'ar', 'skipClosedPlaces' => false]);
        $p = is_array($items) && isset($items[0]) ? $items[0] : null;
        if ($p) { $c['phone'] = (string)($p['phoneUnformatted'] ?? $p['phone'] ?? ''); $c['website'] = (string)($p['website'] ?? ''); $c['address'] = (string)($p['address'] ?? ''); $c['maps'] = (string)($p['url'] ?? ''); $c['rating'] = $p['totalScore'] ?? null; $c['place'] = (string)($p['title'] ?? ''); $c['source'] = 'maps'; }
    } catch (Throwable $e) { $c['error'] = $e->getMessage(); }
    if ($c['website'] !== '' && function_exists('crm_has_key') && crm_has_key()) {
        $dom = preg_replace('/^www\./', '', strtolower((string)parse_url((preg_match('~^https?://~i', $c['website']) ? '' : 'https://') . $c['website'], PHP_URL_HOST)));
        if ($dom !== '') { try { $o = (array)(crm_api('/organizations/enrich', ['domain' => $dom], null, 'GET')['organization'] ?? []);
            if (!empty($o['id'])) $c['apollo'] = ['id' => (string)$o['id'], 'domain' => $dom, 'linkedin' => (string)($o['linkedin_url'] ?? ''), 'emp' => (int)($o['estimated_num_employees'] ?? 0), 'phone' => (string)($o['phone'] ?? ($o['primary_phone']['number'] ?? ''))]; } catch (Throwable $e) {} }
    }
    db()->prepare('UPDATE tender_awards SET contact = ? WHERE id = ?')->execute([json_encode($c, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), (int)$a['id']]);
    return $c;
}
/* ========== اعتماد مباشر: حصّاد الترسيات مجانًا (بدون Apify) ==========
 * اعتماد مابينشرش قائمة ترسيات عامة، لكن صفحة كل منافسة فيها نتيجة الترسية عبر مكوّن عام للزوار:
 *   GetAwardingTenderGroupsForVisitorViewComponent?tenderIdStr=<ENC>      → مجموعات الترسية (data-id)
 *   GetAwardingResultsForVisitorViewComponenet?tenderIdStr=<ENC>&groupId  → جدول الفائز/العروض (HTML)
 * فبنتابع المنافسات وهي مفتوحة (السحّاب المجاني بيخزّنها في جدول tenders)، وبعد ما تقفل بنعيد نفحصها
 * ونلتقط الترسية بصفر تكلفة. بيتراكم مع الوقت (الترسية بتظهر بعد قفل العروض بأسابيع). */

function taw_free_on(): bool { return !function_exists('tnd_etimad_on') || tnd_etimad_on(); }

/** طلب GET لمكوّن عام في اعتماد (User-Agent متصفح). بيرجّع نص HTML أو '' لو فشل/محجوب. */
function taw_etimad_get(string $path): string
{
    $base = function_exists('tnd_etimad_base') ? tnd_etimad_base() : 'https://tenders.etimad.sa';
    $ch = net_curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => [
            'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36',
            'Accept: text/html, */*', 'Accept-Language: ar,en;q=0.9', 'X-Requested-With: XMLHttpRequest',
            'Referer: ' . $base . '/Tender/AllTendersForVisitor']]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return ($code === 200 && is_string($raw)) ? $raw : '';
}

/** مجموعات الترسية لمنافسة (data-id). فاضي = المكوّن مش متاح/محجوب. */
function taw_etimad_groups(string $idStr): array
{
    $h = taw_etimad_get('/Tender/GetAwardingTenderGroupsForVisitorViewComponent?tenderIdStr=' . rawurlencode($idStr));
    if ($h === '' || !preg_match_all('/data-id="(\d+)"/', $h, $m)) return [];
    return array_values(array_unique($m[1]));
}

/** هل نص النتيجة = "لسه ماترسّتش"؟ (النص بيجي HTML-entity-encoded فلازم نفكّه الأول) */
function taw_result_empty(string $html): bool
{
    $t = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (mb_stripos($t, 'لم يتم') !== false || mb_stripos($t, 'لا توجد') !== false || mb_stripos($t, 'لم يُعلن') !== false) return true;
    return mb_strlen(trim(strip_tags($t))) < 40;
}

/** يفكّ جدول نتيجة الترسية → ['winner','award','bidders'=>[['s','v','r'],...]] أو null.
 * بنفكّ الجدول عموميًا (المورد = أطول خلية عربية، القيمة = أكبر رقم في الصف) ونحفظ أول عيّنة خام في
 * إعداد taw_sample لمعايرة الأعمدة بدقة لاحقًا على بيانات حقيقية. */
function taw_parse_result(string $html): ?array
{
    $t = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ((string)setting('taw_sample', '') === '') { try { save_setting('taw_sample', mb_substr($html, 0, 9000)); } catch (Throwable $e) {} }
    $digits = ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.'];
    $doc = new DOMDocument(); libxml_use_internal_errors(true);
    $doc->loadHTML('<?xml encoding="UTF-8"?>' . $t); libxml_clear_errors();
    $xp = new DOMXPath($doc); $bidders = [];
    foreach ($xp->query('//tr') as $tr) {
        $cells = []; foreach ($tr->getElementsByTagName('td') as $td) $cells[] = trim(preg_replace('/\s+/u', ' ', $td->textContent));
        if (count($cells) < 2) continue;
        $name = ''; $val = 0.0; $res = '';
        foreach ($cells as $c) {
            $cc = strtr($c, $digits);
            if (preg_match('/\d{3,}/', $cc)) { $n = (float)str_replace(',', '', preg_replace('/[^\d.]/', '', $cc)); if ($n > $val) $val = $n; }
            if (preg_match('/\p{Arabic}/u', $c) && !preg_match('/^[\d\s.,٠-٩]+$/u', $c) && mb_strlen($c) > mb_strlen($name)) $name = $c;
            if (preg_match('/(فائز|مرسى|مُرسى|مقبول|الترسية)/u', $c)) $res = $c;
        }
        if ($name === '' || mb_strlen($name) < 3) continue;
        $bidders[] = ['s' => mb_substr($name, 0, 255), 'v' => $val, 'r' => mb_substr($res, 0, 60)];
    }
    if (!$bidders) return null;
    $win = null;
    foreach ($bidders as $b) if ($b['r'] !== '' && preg_match('/(فائز|مرسى|مُرسى)/u', $b['r'])) { $win = $b; break; }
    if (!$win) { $wv = array_values(array_filter($bidders, function ($b) { return $b['v'] > 0; })); if ($wv) { usort($wv, function ($a, $b) { return $a['v'] <=> $b['v']; }); $win = $wv[0]; } else $win = $bidders[0]; }
    return ['winner' => $win['s'], 'award' => $win['v'], 'bidders' => $bidders];
}

/** يجيب ترسية منافسة اعتماد (كل المجموعات مدمجة). بيرجّع null لو لسه ماترسّتش/محجوب/مفيش بيانات. */
function taw_etimad_award(string $idStr): ?array
{
    if ($idStr === '') return null;
    $groups = taw_etimad_groups($idStr); if (!$groups) return null;
    $bidders = []; $winner = ''; $award = 0.0; $got = false;
    foreach (array_slice($groups, 0, 8) as $gid) {
        $h = taw_etimad_get('/Tender/GetAwardingResultsForVisitorViewComponenet?tenderIdStr=' . rawurlencode($idStr) . '&groupId=' . rawurlencode($gid));
        if ($h === '' || taw_result_empty($h)) continue;
        $p = taw_parse_result($h); if (!$p) continue;
        $got = true; $bidders = array_merge($bidders, $p['bidders']);
        if ($winner === '' && $p['winner'] !== '') { $winner = $p['winner']; $award = $p['award']; }
    }
    return $got ? ['winner' => $winner, 'award' => $award, 'bidders' => $bidders] : null;
}

/** يحوّل (صف منافسة من جدولنا + ترسية) إلى شكل taw_ingest ويحفظها للشركة الحالية. بيرجّع عدد الصفوف الجديدة. */
function taw_ingest_award(array $t, array $award): int
{
    $x = [
        'referenceNumber' => (string)($t['ref'] ?? ''), 'tenderName' => (string)($t['name'] ?? ''),
        'agencyName' => (string)($t['agency'] ?? ''), 'branchName' => (string)($t['branch'] ?? ''),
        'tenderActivityName' => (string)($t['activity'] ?? ''), 'tenderTypeName' => (string)($t['type'] ?? ''),
        'url' => function_exists('tnd_url') ? tnd_url($t) : '', 'publishedAt' => (string)($t['published_at'] ?? ''),
        'supplier' => (string)$award['winner'], 'awardedValue' => (float)$award['award'],
        'bidders' => array_map(function ($b) { return ['supplier' => $b['s'], 'offerValue' => $b['v'], 'technicalResult' => $b['r']]; }, (array)$award['bidders']),
    ];
    return taw_ingest($x, 'etimad_free', (string)($t['activity'] ?? ''));
}

/** مسح فوري لترسيات الشركة الحالية: المنافسات المقفولة المطابقة لكلماتها، لحد $max منافسة. بيرجّع ['new','scanned','awarded']. */
function taw_scan_ws(int $max = 20, array $words = [], array $not = []): array
{
    if (!$words) { $cfg = function_exists('tnd_cfg') ? tnd_cfg() : ['words' => [], 'not' => []]; $words = (array)$cfg['words']; $not = (array)$cfg['not']; }
    $words = array_values(array_filter(array_map(function ($x) { return mb_substr(trim((string)$x), 0, 60); }, $words)));
    if (!$words) return ['new' => 0, 'scanned' => 0, 'awarded' => 0, 'error' => t('أضف كلمات مجالك أولًا.')];
    try {
        $rows = db()->query('SELECT id, id_str, ref, name, agency, branch, activity, type, published_at, deadline FROM tenders
            WHERE src = ' . db()->quote('etimad') . " AND id_str <> '' AND deadline IS NOT NULL AND deadline < NOW() ORDER BY deadline DESC LIMIT 1500")->fetchAll();
    } catch (Throwable $e) { return ['new' => 0, 'scanned' => 0, 'awarded' => 0, 'error' => $e->getMessage()]; }
    $new = 0; $scanned = 0; $awarded = 0;
    foreach ($rows as $t) {
        if ($scanned >= $max) break;
        if (!tnd_hits(['name' => $t['name'], 'activity' => $t['activity']], $words, $not)) continue;
        $scanned++;
        $award = taw_etimad_award((string)$t['id_str']);
        if (!$award || trim((string)$award['winner']) === '') continue;
        $awarded++;
        try { $new += taw_ingest_award($t, $award); } catch (Throwable $e) {}
    }
    if ($awarded || $new) log_activity('tenders.awards_free', 'scan ' . $scanned . ' aw ' . $awarded . ' new ' . $new);
    return ['new' => $new, 'scanned' => $scanned, 'awarded' => $awarded];
}

/** حصّاد مجاني على مستوى المنصة (من الكرون): يمشي بمؤشّر على المنافسات المقفولة، يجيب الترسية مرة واحدة،
 * ويحفظها لكل شركة كلماتها بتطابق المنافسة. المؤشّر بيلفّ عشان يعيد فحص اللي لسه ماترسّتش. بيرجّع ['scanned','awarded','ingested']. */
function taw_harvest(int $limit = 30): array
{
    $cur = (int)setting('taw_harvest_cur', '0');
    try {
        $rows = db()->query('SELECT id, id_str, ref, name, agency, branch, activity, type, published_at, deadline FROM tenders
            WHERE src = ' . db()->quote('etimad') . " AND id_str <> '' AND deadline IS NOT NULL AND deadline < NOW() AND id > " . $cur . ' ORDER BY id LIMIT ' . max(1, min(100, $limit)))->fetchAll();
    } catch (Throwable $e) { return ['scanned' => 0, 'awarded' => 0, 'ingested' => 0, 'error' => $e->getMessage()]; }
    if (!$rows) { save_setting('taw_harvest_cur', '0'); return ['scanned' => 0, 'awarded' => 0, 'ingested' => 0, 'wrapped' => true]; }
    // كلمات كل شركة نشطة (مرة واحدة)
    $wsWords = []; $prev = $GLOBALS['__ws_override'] ?? null;
    try {
        foreach (db()->query("SELECT * FROM workspaces WHERE COALESCE(status, 'active') = 'active'")->fetchAll() as $w) {
            $GLOBALS['__ws_override'] = $w; $cfg = function_exists('tnd_cfg') ? tnd_cfg() : ['words' => [], 'not' => []];
            if (!empty($cfg['words'])) $wsWords[(int)$w['id']] = ['w' => $cfg['words'], 'not' => $cfg['not'], 'ws' => $w];
        }
    } catch (Throwable $e) {}
    if ($prev === null) unset($GLOBALS['__ws_override']); else $GLOBALS['__ws_override'] = $prev;
    $scanned = 0; $awarded = 0; $ingested = 0; $last = $cur;
    foreach ($rows as $t) {
        $last = (int)$t['id']; $scanned++;
        $award = taw_etimad_award((string)$t['id_str']);
        if (!$award || trim((string)$award['winner']) === '') continue;
        $awarded++;
        foreach ($wsWords as $cfg) {
            if (!tnd_hits(['name' => $t['name'], 'activity' => $t['activity']], (array)$cfg['w'], (array)$cfg['not'])) continue;
            $GLOBALS['__ws_override'] = $cfg['ws'];
            try { $ingested += taw_ingest_award($t, $award); } catch (Throwable $e) {}
        }
        if ($prev === null) unset($GLOBALS['__ws_override']); else $GLOBALS['__ws_override'] = $prev;
    }
    save_setting('taw_harvest_cur', (string)$last);
    return ['scanned' => $scanned, 'awarded' => $awarded, 'ingested' => $ingested, 'last' => $last];
}

/** الشركة الفايزة → عميل في CRM + صفقة بعرض سعر من الخدمات المطابقة */
function taw_to_lead(array $a): array
{
    $c = json_decode((string)($a['contact'] ?? ''), true) ?: []; $m = taw_match($a);
    $note = t('فازت بمنافسة «%s» من %s بقيمة %s ريال.', $a['tender_name'], $a['agency'], number_format((float)$a['award_sar'])) . ($a['url'] ? "\n" . $a['url'] : '');
    if ($m) $note .= "\n" . t('خدماتنا المطابقة: %s', implode('، ', array_column($m, 'name')));
    $r = crm_lead_upsert(['name' => $a['winner'], 'company' => $a['winner'], 'phone' => (string)($c['phone'] ?? ''), 'country' => 'SA', 'source' => 'tender_award', 'ext_id' => 'aw:' . $a['ukey'], 'note' => $note, 'src_url' => (string)($c['website'] ?? '')]);
    $lid = (int)($r['id'] ?? 0); if (!$lid) throw new RuntimeException(t('تعذّر إضافة العميل.'));
    $items = []; $sum = 0.0;
    foreach ($m as $s) { $pr = (float)preg_replace('/[^\d.]/', '', strtr((string)$s['price'], ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', ',' => ''])); $items[] = ['t' => $s['name'], 'q' => 1, 'p' => $pr]; $sum += $pr; }
    db()->prepare("INSERT INTO crm_deals (workspace_id, lead_id, owner_id, title, value, status) VALUES (?, ?, ?, ?, ?, 'open')")->execute([(int)ws('id'), $lid, (int)(current_user()['id'] ?? 0) ?: null, mb_substr(t('عرض لـ %s', $a['winner']), 0, 255), $sum]);
    $did = (int)db()->lastInsertId();
    if ($items) save_setting('crm_deal_items_' . $did, json_encode($items, JSON_UNESCAPED_UNICODE));
    crm_act_add($lid, 'note', '🏛 ' . $note);
    db()->prepare('UPDATE tender_awards SET lead_id = ? WHERE id = ?')->execute([$lid, (int)$a['id']]);
    log_activity('tenders.award_lead', $a['id'] . ' ' . $a['winner']);
    return ['lead' => $lid, 'deal' => $did];
}
