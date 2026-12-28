<?php
/**
 * محرّك مصادر المنافسات العام: كل مصدر سطر في tender_feeds.json (من غير كود لكل موقع).
 * الأنواع: rss (RSS/Atom) و html (صفحة قايمة: بنلقط الروابط اللي نصها شكل منافسة، والتاريخ اللي جنبها).
 * كل مصدر بيتسحب كل 6 ساعات، بالتوازي، ومع حد وقت لكل تشغيلة كرون.
 * المنافسة اللي مالهاش موعد نهائي معروف بتتشال لو اختفت من المصدر 14 يوم (مش بنخترع مواعيد).
 */

function tndf_list(): array
{
    static $l = null; if ($l !== null) return $l;
    $j = json_decode((string)@file_get_contents(__DIR__ . '/tender_feeds.json'), true);
    $l = [];
    foreach ((array)$j as $f) {
        if (!is_array($f) || empty($f['key']) || empty($f['url']) || !empty($f['off'])) continue;
        $f['key'] = substr(preg_replace('/[^a-z0-9_]/', '', strtolower((string)$f['key'])), 0, 18);
        $l['f_' . $f['key']] = $f + ['type' => 'html', 'co' => '', 'name' => $f['key']];
    }
    return $l;
}

/** اسم المصدر كما يُعرض للمستخدم بدل رمزه الداخلي */
function tnd_src_label(string $k): string
{
    $n = function_exists('mi_src_names') ? mi_src_names() : [];
    if ($k !== 'feeds' && isset($n[$k])) return (string)$n[$k];
    $f = tndf_list()[$k] ?? null;
    if ($f) { $nm = trim((string)$f['name']); $co = strtoupper(trim((string)($f['co'] ?? ''))); return $co !== '' && function_exists('tnd_country_name') ? $nm . ' (' . tnd_country_name($co, false) . ')' : $nm; }
    return ucwords(str_replace('_', ' ', preg_replace('/^f_/', '', $k)));
}

function tndf_curl(string $url, bool $plain = false)
{
    $c = function_exists('net_curl_init') ? net_curl_init($url) : curl_init($url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 12, CURLOPT_ENCODING => '',
        CURLOPT_HTTPHEADER => ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36',
            'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: ar,en;q=0.9,fr;q=0.8']]);
    if ($plain) curl_setopt($c, CURLOPT_HTTPHEADER, ['User-Agent: Mozilla/5.0 (compatible; tender-monitor)', 'Accept-Language: en,ar;q=0.8']); // المصادر الجدولية: تعريف صريح لا يتنكر كمتصفح
    return $c;
}

/** يجيب كذا مصدر بالتوازي: [key => [code, body, final_url, err]] */
function tndf_fetch(array $feeds): array
{
    $mh = curl_multi_init(); $hs = []; $out = [];
    foreach ($feeds as $k => $f) { $hs[$k] = tndf_curl((string)$f['url'], ($f['type'] ?? '') === 'table'); curl_multi_add_handle($mh, $hs[$k]); }
    do { curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1); } while ($run > 0);
    foreach ($hs as $k => $c) {
        $out[$k] = [(int)curl_getinfo($c, CURLINFO_HTTP_CODE), (string)curl_multi_getcontent($c), (string)curl_getinfo($c, CURLINFO_EFFECTIVE_URL), curl_error($c)];
        curl_multi_remove_handle($mh, $c); curl_close($c);
    }
    curl_multi_close($mh);
    return $out;
}

function tndf_txt(string $s): string { return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8'))); }

function tndf_abs(string $href, string $base): string
{
    $href = html_entity_decode(trim($href), ENT_QUOTES, 'UTF-8');
    if ($href === '' || $href[0] === '#' || stripos($href, 'javascript:') === 0 || stripos($href, 'mailto:') === 0) return '';
    if (preg_match('#^https?://#i', $href)) return $href;
    $p = parse_url($base); if (empty($p['host'])) return '';
    $root = ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    if (strpos($href, '//') === 0) return ($p['scheme'] ?? 'https') . ':' . $href;
    if ($href[0] === '/') return $root . $href;
    $dir = preg_replace('#/[^/]*$#', '/', $p['path'] ?? '/');
    return $root . $dir . $href;
}

/** كل التواريخ في نص (أرقام عربي أو لاتيني): dd/mm/yyyy, yyyy-mm-dd, dd-mm-yyyy, "12 Dec 2026" */
function tndf_dates(string $s): array
{
    $s = strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']);
    $out = [];
    if (preg_match_all('/\b(20\d\d)[\-\/\.](\d{1,2})[\-\/\.](\d{1,2})\b/', $s, $m, PREG_SET_ORDER)) foreach ($m as $x) if (checkdate((int)$x[2], (int)$x[3], (int)$x[1])) $out[] = sprintf('%04d-%02d-%02d', $x[1], $x[2], $x[3]);
    if (preg_match_all('/\b(\d{1,2})[\-\/\.](\d{1,2})[\-\/\.](20\d\d)\b/', $s, $m, PREG_SET_ORDER)) foreach ($m as $x) if (checkdate((int)$x[2], (int)$x[1], (int)$x[3])) $out[] = sprintf('%04d-%02d-%02d', $x[3], $x[2], $x[1]);
    if (preg_match_all('/\b(\d{1,2})\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?,?\s+(20\d\d)\b/i', $s, $m, PREG_SET_ORDER)) foreach ($m as $x) { $t = strtotime($x[1] . ' ' . $x[2] . ' ' . $x[3]); if ($t) $out[] = date('Y-m-d', $t); }
    return $out;
}

/** تاريخ خانة في جدول بوابة رسمية: «20/12/2026» يوم/شهر/سنة، وغيره بصيغته النصية. نهاية اليوم للموعد النهائي إن لم يُذكر وقت. */
function tndf_tdate(string $s, bool $end): ?string
{
    $s = trim($s); if ($s === '') return null;
    if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})(?:\s+(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM)?)?#i', $s, $m)) {
        if (!checkdate((int)$m[2], (int)$m[1], (int)$m[3])) return null;
        $ap = strtoupper((string)($m[6] ?? '')); $h = isset($m[4]) && $m[4] !== '' ? ($ap !== '' ? (int)$m[4] % 12 + ($ap === 'PM' ? 12 : 0) : (int)$m[4]) : null; $mi = (int)($m[5] ?? 0);
        $hm = ($h === null || ($h === 0 && $mi === 0)) ? ($end ? '23:59:00' : '00:00:00') : sprintf('%02d:%02d:00', $h, $mi);
        return sprintf('%04d-%02d-%02d ', $m[3], $m[2], $m[1]) . $hm;
    }
    $t = preg_match('/\d{4}/', $s) ? strtotime($s) : false; if (!$t || $t < strtotime('2015-01-01')) return null;
    return date('Y-m-d', $t) . ($end && date('H:i', $t) === '00:00' ? ' 23:59:00' : date(' H:i:s', $t));
}

/** أقرب تاريخ مستقبلي (لحد سنة) = موعد التقديم، وأقرب تاريخ ماضي = النشر */
function tndf_pick(array $dates): array
{
    $today = date('Y-m-d'); $max = date('Y-m-d', time() + 400 * 86400); $dl = null; $pub = null;
    foreach (array_unique($dates) as $d) {
        if ($d >= $today && $d <= $max) { if ($dl === null || $d > $dl) $dl = $d; }
        elseif ($d < $today && $d > date('Y-m-d', time() - 365 * 86400)) { if ($pub === null || $d > $pub) $pub = $d; }
    }
    return [$dl ? $dl . ' 23:59:00' : null, $pub ? $pub . ' 00:00:00' : null];
}

const TNDF_KW = '/(مناقص|ممارس|منافس|عطاء|طلب عروض|طلب تقديم عروض|استدراج|دعوة|إعلان عن|توريد|تقديم خدمات|tender|bid|rfp|rfq|rfi|eoi|expression of interest|procure|request for|invitation|supply|appel d.offres|avis|consultation|marché)/iu';

function tndf_parse(array $f, string $body, string $base): array
{
    $items = [];
    $head = substr($body, 0, 3000);
    if (($f['type'] ?? '') === 'undp') { // UNDP: صف لكل منافسة، والدولة من كود المكتب (ISO3)
        $iso = ['SAU' => 'SA', 'ARE' => 'AE', 'KWT' => 'KW', 'QAT' => 'QA', 'BHR' => 'BH', 'OMN' => 'OM', 'EGY' => 'EG', 'JOR' => 'JO', 'IRQ' => 'IQ', 'LBN' => 'LB', 'SYR' => 'SY', 'PSE' => 'PS', 'PAL' => 'PS', 'PAPP' => 'PS',
            'YEM' => 'YE', 'LBY' => 'LY', 'TUN' => 'TN', 'DZA' => 'DZ', 'MAR' => 'MA', 'MRT' => 'MR', 'SDN' => 'SD', 'SOM' => 'SO', 'DJI' => 'DJ', 'COM' => 'KM'];
        if (!preg_match_all('#<a href="(view_negotiation\.cfm\?nego_id=\d+)"[^>]*>(.*?)</a>#s', $body, $m, PREG_SET_ORDER)) return [];
        foreach ($m as $r) {
            preg_match_all('#<span>(.*?)</span>#s', $r[2], $c); $c = array_map('tndf_txt', $c[1] ?? []);
            if (count($c) < 5 || !preg_match('#^UNDP-([A-Z]{3,4})#', $c[2], $o) || !isset($iso[$o[1]])) continue;
            $d = strtotime((preg_match('/\d{1,2}-[A-Za-z]{3}-\d{2}/', $c[4], $dm) ? $dm[0] : '')); $p = strtotime((string)($c[5] ?? ''));
            $items[] = ['title' => $c[0], 'url' => 'https://procurement-notices.undp.org/' . $r[1], 'deadline' => $d ? date('Y-m-d 23:59:00', $d) : null, 'pub' => $p ? date('Y-m-d H:i:s', $p) : null,
                'agency' => 'UNDP ' . trim(explode('/', $c[2])[1] ?? ''), 'co' => $iso[$o[1]]];
        }
        return $items;
    }
    if (($f['type'] ?? '') === 'table') { // بوابة رسمية تعرض منافساتها في جدول: الأعمدة محددة في تعريف المصدر
        $c = (array)($f['cols'] ?? []); if (!isset($c['title']) || !preg_match_all('#<tr\b[^>]*>(.*?)</tr>#isu', $body, $m)) return [];
        foreach ($m[1] as $tr) {
            if (!preg_match_all('#<td\b[^>]*>(.*?)</td>#isu', $tr, $td)) continue;
            $cell = array_map(fn($x) => tndf_txt((string)preg_replace('#<(script|style)\b.*?</\1>#isu', ' ', $x)), $td[1]);
            $title = trim((string)($cell[(int)$c['title']] ?? '')); if (!empty($f['strip'])) $title = trim((string)preg_replace('#' . $f['strip'] . '#u', '', $title)); $ag = ''; if (!empty($f['cut']) && ($cp = mb_stripos($title, (string)$f['cut'])) !== false) { $ag = trim(mb_substr($title, $cp + mb_strlen((string)$f['cut']))); $title = trim(mb_substr($title, 0, $cp)); } if (mb_strlen($title) < 6) continue;
            $dl = tndf_tdate((string)($cell[(int)($c['dl'] ?? -1)] ?? ''), true); $pb = tndf_tdate((string)($cell[(int)($c['pub'] ?? -1)] ?? ''), false); if ($dl === null && $pb === null) continue; // صف عناوين أو صف بلا تواريخ
            $ref = isset($c['ref']) ? trim((string)preg_replace('/\s*View RFx details\s*/i', '', (string)($cell[(int)$c['ref']] ?? ''))) : '';
            $href = empty($f['nolink']) && preg_match('#<a\b[^>]*?href\s*=\s*["\']([^"\'\#][^"\']*)["\']#isu', $tr, $h) && stripos($h[1], 'javascript:') !== 0 ? tndf_abs(html_entity_decode($h[1]), $base) : '';
            $items[] = ['title' => mb_substr($title, 0, 480), 'ref' => mb_substr($ref, 0, 40), 'url' => $href !== '' ? $href : $base . ($ref !== '' ? '#' . rawurlencode($ref) : ''),
                'deadline' => $dl, 'pub' => $pb,
                'agency' => isset($c['agency']) ? preg_replace('/\s*-\s*\([\d\/]+\)\s*$/', '', (string)($cell[(int)$c['agency']] ?? '')) : mb_substr($ag, 0, 250)];
            if (count($items) >= 500) break;
        }
        return $items;
    }
    if (($f['type'] ?? '') === 'wb') { // واجهة البنك الدولي (JSON)
        $j = json_decode($body, true); $list = $j['procnotices'] ?? [];
        foreach ((array)$list as $n) {
            if (!is_array($n) || empty($n['id'])) continue;
            $title = tndf_txt((string)($n['bid_description'] ?? '')) ?: tndf_txt((string)($n['project_name'] ?? ''));
            if ($title === '') continue;
            $nt = tndf_txt((string)($n['notice_type'] ?? '')); if (stripos($nt, 'award') !== false) continue; // ترسيات مش منافسات if ($nt !== '' && stripos($title, $nt) === false) $title = $nt . ': ' . $title;
            $dl = !empty($n['submission_deadline_date']) && ($t = strtotime((string)$n['submission_deadline_date'])) ? date('Y-m-d H:i:s', $t) : null;
            $pub = !empty($n['noticedate']) && ($t = strtotime((string)$n['noticedate'])) ? date('Y-m-d H:i:s', $t) : null;
            if ($dl === null && $pub !== null && $pub < date('Y-m-d', time() - 60 * 86400)) continue; // إشعار قديم مالوش موعد
            $items[] = ['title' => mb_substr($title, 0, 480), 'url' => 'https://projects.worldbank.org/en/projects-operations/procurement-detail/' . rawurlencode((string)$n['id']), 'deadline' => $dl, 'pub' => $pub,
                'agency' => tndf_txt((string)($n['contact_organization'] ?? $n['project_name'] ?? ''))];
        }
        return $items;
    }
    if (($f['type'] ?? '') === 'rss' || preg_match('/<(rss|feed|rdf:RDF)[\s>]/i', $head)) {
        $x = @simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
        if ($x === false) return [];
        $nodes = isset($x->channel->item) ? $x->channel->item : (isset($x->item) ? $x->item : ($x->entry ?? []));
        foreach ($nodes as $n) {
            $title = tndf_txt((string)$n->title);
            $link = (string)$n->link; if ($link === '' && isset($n->link['href'])) $link = (string)$n->link['href'];
            $desc = tndf_txt((string)($n->description ?? $n->summary ?? $n->content ?? ''));
            if ($title === '') continue;
            if (!empty($f['kw']) && !preg_match(TNDF_KW, $title . ' ' . $desc)) continue;
            [$dl, $pub] = tndf_pick(tndf_dates($title . ' ' . $desc));
            $pd = (string)($n->pubDate ?? $n->published ?? $n->updated ?? ''); if ($pd !== '' && ($t = strtotime($pd))) $pub = date('Y-m-d H:i:s', $t);
            $items[] = ['title' => $title, 'url' => tndf_abs($link, $base) ?: $base, 'deadline' => $dl, 'pub' => $pub];
        }
        return $items;
    }
    // بيانات منظّمة (JSON-LD ItemList) لو الصفحة فيها: أدق من قراءة الروابط
    if (preg_match_all('#<script[^>]+application/ld\+json[^>]*>(.*?)</script>#is', $body, $lds)) {
        foreach ($lds[1] as $ld) {
            $j = json_decode(trim($ld), true); if (!is_array($j)) continue;
            $walk = isset($j['@graph']) ? $j['@graph'] : [$j];
            foreach ($walk as $g) foreach ((array)($g['itemListElement'] ?? []) as $el) {
                $it = is_array($el['item'] ?? null) ? $el['item'] : $el;
                $title = tndf_txt((string)($it['name'] ?? '')); $url = (string)($it['url'] ?? $it['@id'] ?? '');
                if ($title === '' || $url === '') continue;
                $dl = !empty($it['validThrough']) && ($t = strtotime((string)$it['validThrough'])) ? date('Y-m-d 23:59:00', $t) : null;
                $pub = !empty($it['datePublished']) && ($t = strtotime((string)$it['datePublished'])) ? date('Y-m-d H:i:s', $t) : null;
                $items[] = ['title' => $title, 'url' => tndf_abs($url, $base), 'deadline' => $dl, 'pub' => $pub, 'agency' => tndf_txt((string)($it['provider']['name'] ?? ''))];
            }
        }
        if (count($items) >= 3) return $items;
        $items = [];
    }
    // HTML عام: روابط نصها شكل منافسة، والتواريخ في نفس الصف/الكارت
    $min = (int)($f['min'] ?? 20);
    if (!preg_match_all('/<a\b[^>]*?href\s*=\s*["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/isu', $body, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return [];
    $seen = [];
    foreach ($m as $a) {
        $title = tndf_txt($a[2][0]);
        if (mb_strlen($title) < $min || mb_strlen($title) > 400) continue;
        if (empty($f['all']) && !preg_match(TNDF_KW, $title)) continue;
        if (!empty($f['match']) && !preg_match('#' . str_replace('#', '\#', (string)$f['match']) . '#i', $a[1][0])) continue;
        $url = tndf_abs($a[1][0], $base); if ($url === '') continue;
        $k = md5($url . '|' . $title); if (isset($seen[$k])) continue; $seen[$k] = 1;
        // السياق: من بداية الصف/الكارت اللي فيه الرابط لحد نهايته (تقريبًا 600 حرف قبل وبعد)
        $pos = $a[0][1];
        $win = (int)($f['win'] ?? 900); $ctx = substr($body, max(0, $pos - (int)($f['back'] ?? 600)), (int)($f['back'] ?? 600) + strlen($a[0][0]) + $win);
        if (!empty($f['match']) && preg_match('#href\s*=\s*["\'][^"\']*' . str_replace('#', '\#', (string)$f['match']) . '#i', $ctx, $nx, PREG_OFFSET_CAPTURE, (int)($f['back'] ?? 600) + strlen($a[0][0]))) $ctx = substr($ctx, 0, $nx[0][1]); // لحد المنافسة اللي بعدها
        if (empty($f['nocut']) && preg_match('/<\/(tr|li|article)>/i', $ctx, $e, PREG_OFFSET_CAPTURE, min(strlen($ctx), 600 + strlen($a[0][0])))) $ctx = substr($ctx, 0, $e[0][1]);
        [$dl, $pub] = tndf_pick(tndf_dates(tndf_txt($ctx)));
        $items[] = ['title' => $title, 'url' => $url, 'deadline' => $dl, 'pub' => $pub];
        if (count($items) >= 300) break;
    }
    return $items;
}

/** سحب مصدر واحد (أو أكتر) وتخزين النتيجة. بيرجّع [key => status] */
function tndf_run(array $feeds): array
{
    $feeds = array_filter($feeds, fn($f) => empty($f['paused'])); // موقع يرفض السحب الآلي: لا نطلبه، وتبقى منافساته السابقة باسمه
    $st = [];
    // دفعات بالتوازي، بس مش أكتر من طلبين لنفس الموقع في الدفعة (عشان HTTP 429)
    $chunks = []; foreach ($feeds as $k => $f) { $h = (string)parse_url((string)$f['url'], PHP_URL_HOST); $placed = false;
        foreach ($chunks as &$c) { if (count($c['f']) < 10 && ($c['h'][$h] ?? 0) < 2) { $c['f'][$k] = $f; $c['h'][$h] = ($c['h'][$h] ?? 0) + 1; $placed = true; break; } } unset($c);
        if (!$placed) $chunks[] = ['f' => [$k => $f], 'h' => [$h => 1]]; }
    foreach (array_column($chunks, 'f') as $chunk) {
        $res = tndf_fetch($chunk);
        foreach ($chunk as $key => $f) {
            [$code, $body, $final, $err] = $res[$key];
            $s = ['at' => gmdate('Y-m-d H:i:s'), 'code' => $code, 'n' => 0, 'new' => 0, 'err' => $err];
            try {
                if ($code < 200 || $code >= 400 || $body === '') throw new RuntimeException($err ?: 'HTTP ' . $code);
                if (preg_match('/cf-chl|challenge-platform|captcha|incapsula|Request unsuccessful/i', substr($body, 0, 20000)) && strlen($body) < 40000) throw new RuntimeException('blocked');
                $items = tndf_parse($f, $body, $final ?: (string)$f['url']);
                $rows = []; $all = count($items);
                if (($f['type'] ?? '') === 'table') { // لا نكرر منافسة موجودة من مصدر آخر في الدولة نفسها (بالرقم المرجعي أو العنوان)
                    $dq = db()->prepare("SELECT 1 FROM tenders WHERE country = ? AND src <> ? AND (name = ? OR (ref = ? AND (CHAR_LENGTH(ref) >= 8 OR ref REGEXP '[^0-9]'))) LIMIT 1"); // رقم مرجعي قصير من أرقام فقط قد يتطابق مصادفة
                    $items = array_values(array_filter($items, function ($it) use ($dq, $f, $key) { $dq->execute([strtoupper((string)$f['co']), $key, $it['title'], (string)($it['ref'] ?? '')]); return !$dq->fetchColumn(); }));
                }
                foreach ($items as $it) $rows[] = ['tenderId' => hexdec(substr(md5($key . '|' . $it['url'] . '|' . $it['title']), 0, 15)), 'tenderName' => $it['title'],
                    'agencyName' => (string)(($it['agency'] ?? '') ?: ($f['agency'] ?? $f['name'])), 'country' => strtoupper((string)(($it['co'] ?? '') ?: $f['co'])), 'url' => $it['url'],
                    'submitionDate' => $it['pub'], 'lastOfferPresentationDate' => $it['deadline'], 'referenceNumber' => (string)($it['ref'] ?? '')];
                if ($rows) { $r = tnd_ingest($key, $rows); $s['n'] = count($rows); $s['new'] = $r['new']; }
                elseif ($all) $s['dup'] = $all; // الصفحة سليمة، وكل بنودها موجودة عندنا من مصدر آخر
                else $s['err'] = 'no items';
                db()->prepare('DELETE FROM tenders WHERE src = ? AND deadline IS NULL AND last_seen < NOW() - INTERVAL 14 DAY')->execute([$key]);
            } catch (Throwable $e) { $s['err'] = mb_substr($e->getMessage(), 0, 120); }
            save_setting('tndf_' . $key, json_encode($s));
            $st[$key] = $s;
        }
    }
    return $st;
}

/** من الكرون: المصادر اللي عدّى عليها 6 ساعات، بحد أقصى 40 مصدر في التشغيلة */
function tndf_tick(int $every = 21600, int $max = 40): string
{
    if (defined('DEMO_MODE') && DEMO_MODE) return '';
    $due = [];
    foreach (tndf_list() as $k => $f) {
        if (!empty($f['paused'])) continue;
        $s = json_decode((string)setting('tndf_' . $k, ''), true);
        $ts = is_array($s) ? strtotime(($s['at'] ?? '') . ' UTC') : 0;
        $wait = is_array($s) && ($s['err'] ?? '') !== '' && (int)($s['code'] ?? 0) !== 403 ? min($every, 7000) : $every; // تعثّر عابر: نحاول بعد ساعتين لا بعد ست
        if (!$ts || time() - $ts >= $wait) $due[$k] = $f;
        if (count($due) >= $max) break;
    }
    if (!$due) return '';
    $st = tndf_run($due);
    $ok = count(array_filter($st, fn($s) => $s['n'] > 0 || !empty($s['dup']))); $new = array_sum(array_column($st, 'new'));
    if ($new > 0) save_setting('tenders_last_ingest', gmdate('Y-m-d H:i:s'));
    return 'feeds: ' . $ok . '/' . count($st) . ' ok, +' . $new;
}

/** ملخص حالة كل المصادر (للوحة الإدارة والفحص) */
function tndf_status(): array
{
    $o = [];
    foreach (tndf_list() as $k => $f) $o[$k] = ['co' => $f['co'], 'name' => $f['name'], 'url' => $f['url']] + (json_decode((string)setting('tndf_' . $k, ''), true) ?: []);
    return $o;
}
