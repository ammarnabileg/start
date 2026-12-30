<?php
/**
 * موقع المنافس (من غير ذكاء اصطناعي): التقنيات وأدوات التتبع، السرعة (Google PageSpeed)، الصفحات الجديدة
 * من الـ sitemap، عمر الدومين (RDAP)، التوفر، الـ SEO، الترتيب في جوجل، وسائل الدفع والتوصيل، أكواد الخصم.
 * كل الطلبات لمواقع خارجية بتعدي على safe_fetch (ممنوع العناوين الداخلية).
 */

/** بصمات التقنيات: [الاسم، المجموعة، regex على HTML الرئيسية] */
function cw_signatures(): array
{
    return [
        ['Salla', 'platform', '~cdn\.salla\.(sa|network)|salla\.sa/|window\.salla~i'], ['Zid', 'platform', '~zid\.store|zidcdn|media\.zid\.sa|zid\.sa/~i'], ['Shopify', 'platform', '~cdn\.shopify\.com|Shopify\.theme~i'],
        ['WooCommerce', 'platform', '~woocommerce~i'], ['WordPress', 'platform', '~/wp-content/|/wp-includes/~i'], ['Wix', 'platform', '~static\.wixstatic\.com|wix\.com~i'], ['Squarespace', 'platform', '~squarespace~i'],
        ['Magento', 'platform', '~Mage\.Cookies|/static/frontend/~i'], ['YouCan', 'platform', '~youcan\.shop|youcanshop~i'], ['ExpandCart', 'platform', '~expandcart~i'], ['OpenCart', 'platform', '~catalog/view/theme|route=common/~i'],
        ['Webflow', 'platform', '~webflow\.(com|io)|data-wf-page~i'], ['Next.js', 'platform', '~__NEXT_DATA__|/_next/static~i'],
        ['Meta Pixel', 'track', '~connect\.facebook\.net/[^"\']*/fbevents\.js|fbq\(\s*[\'"]init~i'], ['Google Analytics', 'track', '~gtag/js\?id=G-|google-analytics\.com/(analytics|ga)\.js~i'], ['Google Tag Manager', 'track', '~googletagmanager\.com/gtm\.js|GTM-[A-Z0-9]{4,}~'],
        ['Google Ads', 'track', '~gtag/js\?id=AW-|googleadservices\.com|[\'"]AW-\d{6,}~'], ['TikTok Pixel', 'track', '~analytics\.tiktok\.com|ttq\.load~i'], ['Snap Pixel', 'track', '~sc-static\.net/scevent|snaptr\(~i'],
        ['X Pixel', 'track', '~static\.ads-twitter\.com|twq\(~i'], ['LinkedIn Insight', 'track', '~snap\.licdn\.com~i'], ['Hotjar', 'track', '~static\.hotjar\.com~i'], ['Microsoft Clarity', 'track', '~clarity\.ms/tag~i'],
        ['WhatsApp', 'chat', '~wa\.me/|api\.whatsapp\.com/send~i'], ['Tawk.to', 'chat', '~embed\.tawk\.to~i'], ['Intercom', 'chat', '~widget\.intercom\.io|intercomSettings~i'], ['Zendesk', 'chat', '~static\.zdassets\.com~i'],
        ['Crisp', 'chat', '~client\.crisp\.chat~i'], ['Tidio', 'chat', '~code\.tidio\.co~i'], ['LiveChat', 'chat', '~cdn\.livechatinc\.com~i'], ['Freshchat', 'chat', '~wchat\.freshchat\.com~i'],
    ];
}
/** الصفحة بترميز UTF-8 سليم: مواقع windows-1256 كانت تُسقط الحفظ كله أو تُفرغ النص */
function cw_utf8(string $html): string
{
    if (mb_check_encoding($html, 'UTF-8')) return $html;
    $cs = preg_match('~charset\s*=\s*["\']?\s*([\w-]+)~i', substr($html, 0, 4096), $m) ? strtolower($m[1]) : 'windows-1256';
    if ($cs !== 'utf-8' && $cs !== 'utf8') { $x = function_exists('iconv') ? @iconv($cs, 'UTF-8//IGNORE', $html) : false; if (is_string($x) && $x !== '') return mb_scrub($x, 'UTF-8'); }
    return mb_scrub($html, 'UTF-8'); // UTF-8 قُطع في منتصف حرف عند حد الحجم
}
/** مسار الرابط للعرض، بلا بايتات تالفة */
function cw_path(string $u): string { return mb_scrub(urldecode((string)parse_url($u, PHP_URL_PATH)), 'UTF-8'); }
function cw_tech(string $html): array { $o = []; foreach (cw_signatures() as $s) if (preg_match($s[2], $html)) $o[$s[0]] = $s[1]; return $o; }

/** وسائل الدفع والتوصيل الظاهرة في الصفحة (نص + أسماء الصور) */
function cw_pay(string $html, string $text): array
{
    $hay = $text . ' ' . implode(' ', (function ($h) { preg_match_all('~<img[^>]+(?:alt|src)=["\']([^"\']+)~i', $h, $m); return $m[1]; })($html));
    $pay = ['Tabby' => '~tabby|تابي~iu', 'Tamara' => '~tamara|تمارا~iu', 'Apple Pay' => '~apple\s?pay|ابل باي~iu', 'Mada' => '~\bmada\b|مدى~iu', 'Visa' => '~\bvisa\b|فيزا~iu', 'Mastercard' => '~master\s?card|ماستر~iu',
        'STC Pay' => '~stc\s?pay~i', 'Google Pay' => '~google\s?pay~i', 'PayPal' => '~paypal~i', 'Valu' => '~\bvalu\b|فاليو~iu', 'Fawry' => '~fawry|فوري~iu', 'InstaPay' => '~instapay|انستا\s?باي~iu', 'Vodafone Cash' => '~vodafone\s?cash|فودافون كاش~iu',
        'Postpay' => '~postpay~i', 'Sympl' => '~sympl~i', 'COD' => '~الدفع عند الاستلام|كاش عند الاستلام|cash on delivery|\bCOD\b~iu', 'Bank transfer' => '~تحويل بنكي|bank transfer~iu'];
    $ship = ['Aramex' => '~aramex|أرامكس|ارامكس~iu', 'SMSA' => '~smsa|سمسا~iu', 'DHL' => '~\bdhl\b~i', 'Bosta' => '~bosta|بوسطة~iu', 'J&T' => '~j\s?&\s?t express|جي اند تي~iu', 'Naqel' => '~naqel|ناقل~iu', 'RedBox' => '~redbox|ريدبوكس~iu',
        'Free shipping' => '~شحن مجاني|توصيل مجاني|free shipping|free delivery~iu'];
    $o = ['pay' => [], 'ship' => []]; foreach ($pay as $k => $re) if (preg_match($re, $hay)) $o['pay'][] = $k; foreach ($ship as $k => $re) if (preg_match($re, $hay)) $o['ship'][] = $k;
    return $o;
}

/** أكواد الخصم المكتوبة في الصفحة (كود: SAVE20) */
function cw_codes(string $text): array
{
    preg_match_all('~(?:كود\s?الخصم|كود|كوبون|الكوبون|الكود|رمز الخصم|promo\s?code|discount\s?code|coupon|code)\s*[:：\-]?\s*["«“\']?([A-Z0-9][A-Z0-9_\-]{2,14})~iu', $text, $m, PREG_OFFSET_CAPTURE);
    $o = [];
    foreach ($m[1] as $x) { $code = strtoupper($x[0]); if (!preg_match('/[A-Z]/', $code) || !preg_match('/^[A-Z0-9_\-]{4,15}$/', $code) || in_array($code, ['HTML', 'HTTP', 'HTTPS', 'TRUE', 'NULL', 'NONE', 'FREE', 'HERE'], true)) continue;
        // النسبة: الأول بعد الكود مباشرة (نفس الجملة)، وإلا قبله
        $pos = (int)mb_strlen(substr($text, 0, $x[1])); $after = mb_substr($text, $pos, 50); $before = mb_substr($text, max(0, $pos - 50), min(50, $pos));
        if (!preg_match('/(\d{1,2})\s?%/u', $after, $pm) && preg_match_all('/(\d{1,2})\s?%/u', $before, $bm)) $pm = [1 => end($bm[1])];
        $o[$code] = ['code' => $code, 'pct' => isset($pm[1]) ? (int)$pm[1] : null]; }
    return array_values(array_slice($o, 0, 10));
}

/** لقطة SEO للرئيسية */
function cw_seo(string $html, string $text, string $base = ''): array
{
    $one = function ($re) use ($html) { return preg_match($re, $html, $m) ? mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'))), 0, 300) : ''; };
    $meta = function ($n) use ($html) { if (preg_match('~<meta[^>]+(?:name|property)=["\']' . $n . '["\'][^>]*content=(["\'])(.*?)\1~is', $html, $m) || preg_match('~<meta[^>]+content=(["\'])((?:(?!\1)[^>])*)\1[^>]+(?:name|property)=["\']' . $n . '["\']~i', $html, $m)) return mb_substr(trim(html_entity_decode($m[2], ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, 400); return ''; };
    preg_match_all('~<h1[^>]*>(.*?)</h1>~is', $html, $h1); preg_match_all('~<h2[\s>]~i', $html, $h2); preg_match_all('~<h3[\s>]~i', $html, $h3);
    preg_match_all('~"@type"\s*:\s*"([A-Za-z]+)"~', $html, $ld); preg_match_all('~hreflang=["\']([\w-]+)~i', $html, $hl);
    // الصور: نسبة اللي ليها alt (مهم للـ SEO وللوصول)
    preg_match_all('~<img\b[^>]*>~i', $html, $imgs); $imgN = count($imgs[0]);
    $imgAlt = 0; foreach ($imgs[0] as $tag) if (preg_match('~\balt\s*=\s*["\'][^"\']*\S~i', $tag)) $imgAlt++;
    // الروابط: داخلية مقابل خارجية
    $baseHost = $base !== '' ? strtolower((string)parse_url($base, PHP_URL_HOST)) : ($meta('og:url') !== '' ? strtolower((string)parse_url($meta('og:url'), PHP_URL_HOST)) : '');
    preg_match_all('~<a\b[^>]+href\s*=\s*["\']([^"\'#][^"\']*)~i', $html, $as); $lin = 0; $lex = 0;
    foreach ($as[1] as $hf) { if (preg_match('~^(mailto:|tel:|javascript:)~i', $hf)) continue; if (preg_match('~^https?://~i', $hf)) { $hh = strtolower((string)parse_url($hf, PHP_URL_HOST)); if ($baseHost && $hh && $hh !== $baseHost && strpos($hh, $baseHost) === false) $lex++; else $lin++; } else $lin++; }
    $title = $one('~<title[^>]*>(.*?)</title>~is'); $desc = $meta('description');
    $titleLen = mb_strlen($title); $descLen = mb_strlen($desc);
    $og = $meta('og:title') !== ''; $ogImg = $meta('og:image') !== ''; $tw = $meta('twitter:card') !== '' || $meta('twitter:title') !== '';
    $schema = array_values(array_unique($ld[1]));
    $hreflang = count($hl[0]); $noindex = (bool)preg_match('~<meta[^>]+robots[^>]+noindex~i', $html); $nofollow = (bool)preg_match('~<meta[^>]+robots[^>]+nofollow~i', $html);
    $viewport = (bool)preg_match('~<meta[^>]+name=["\']viewport["\']~i', $html);
    $favicon = (bool)preg_match('~<link[^>]+rel=["\'][^"\']*icon~i', $html);
    $amp = (bool)preg_match('~<link[^>]+rel=["\']amphtml["\']~i', $html) || (bool)preg_match('~<html[^>]+(amp|⚡)[\s=>]~i', $html);
    $canonical = preg_match('~<link[^>]+rel=["\']canonical["\'][^>]+href=["\']([^"\']+)~i', $html, $c) ? $c[1] : '';
    $words = count(preg_split('/\s+/u', trim($text)) ?: []);
    $imgAltPct = $imgN ? (int)round($imgAlt / $imgN * 100) : null;
    // قائمة المشاكل والفرص (sev: bad = مشكلة واضحة، warn = تحسين مقترح) + حساب الدرجة
    $iss = []; $score = 100; $add = function ($sev, $m, $pts) use (&$iss, &$score) { $iss[] = ['s' => $sev, 'm' => $m]; $score -= $pts; };
    if ($noindex) $add('bad', t('الصفحة محجوبة عن جوجل (noindex) — جوجل مش بيفهرسها!'), 30);
    if ($title === '') $add('bad', t('مفيش عنوان صفحة (title)'), 15); elseif ($titleLen < 15) $add('warn', t('عنوان الصفحة قصير جدًا (%s حرف) — الأفضل 50–60', $titleLen), 5); elseif ($titleLen > 65) $add('warn', t('عنوان الصفحة طويل (%s حرف) — جوجل بيقصّه بعد ~60', $titleLen), 4);
    if ($desc === '') $add('bad', t('مفيش وصف ميتا (meta description)'), 12); elseif ($descLen < 70) $add('warn', t('وصف الميتا قصير (%s حرف) — الأفضل 120–160', $descLen), 4); elseif ($descLen > 170) $add('warn', t('وصف الميتا طويل (%s حرف) — بيتقصّ في النتائج', $descLen), 3);
    if (count($h1[1]) === 0) $add('bad', t('مفيش عنوان رئيسي H1 في الصفحة'), 10); elseif (count($h1[1]) > 1) $add('warn', t('أكتر من H1 (%s) — الأفضل واحد بس', count($h1[1])), 4);
    if (!$viewport) $add('bad', t('مفيش إعداد للموبايل (viewport) — الموقع غالبًا مش متجاوب'), 10);
    if ($canonical === '') $add('warn', t('مفيش رابط canonical — ممكن يحصل تكرار محتوى'), 4);
    if (!$schema) $add('warn', t('مفيش بيانات منظمة (Schema) — بيفوّت نتائج غنية في جوجل'), 6);
    if (!$og) $add('warn', t('مفيش Open Graph — الروابط بتبان وحشة لما تتشارك على السوشيال'), 4);
    if ($imgN > 3 && $imgAltPct !== null && $imgAltPct < 50) $add('warn', t('%s%% بس من الصور ليها نص بديل (alt)', $imgAltPct), 4);
    if ($words < 200) $add('warn', t('محتوى نصّي قليل في الرئيسية (%s كلمة)', $words), 5);
    if ($nofollow) $add('warn', t('روابط الصفحة nofollow — مش بيمرّر قيمة للروابط'), 3);
    $score = max(0, min(100, $score));
    return ['title' => $title, 'titleLen' => $titleLen, 'desc' => $desc, 'descLen' => $descLen,
        'h1' => isset($h1[1][0]) ? mb_substr(trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($h1[1][0])))), 0, 200) : '', 'h1n' => count($h1[1]), 'h2n' => count($h2[0]), 'h3n' => count($h3[0]),
        'lang' => preg_match('~<html[^>]+lang=["\']([\w-]+)~i', $html, $l) ? $l[1] : '', 'canonical' => $canonical,
        'og' => $og, 'ogImg' => $ogImg, 'tw' => $tw, 'schema' => $schema, 'hreflang' => $hreflang, 'hreflangs' => array_values(array_slice(array_unique($hl[1]), 0, 12)),
        'noindex' => $noindex, 'nofollow' => $nofollow, 'viewport' => $viewport, 'favicon' => $favicon, 'amp' => $amp, 'words' => $words,
        'imgN' => $imgN, 'imgAlt' => $imgAlt, 'imgAltPct' => $imgAltPct, 'linksInt' => $lin, 'linksExt' => $lex,
        'score' => $score, 'issues' => $iss];
}

/** روابط الـ sitemap (robots.txt ثم الأماكن المعتادة، مع sitemap index) */
function cw_sitemap(string $home): array
{
    $p = parse_url($home); $root = ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $maps = [];
    $rb = safe_fetch($root . '/robots.txt', ['max' => 200000]); if (empty($rb['err']) && preg_match_all('~^\s*sitemap:\s*(\S+)~im', (string)($rb['body'] ?? ''), $m)) $maps = $m[1];
    if (!$maps) $maps = [$root . '/sitemap.xml', $root . '/sitemap_index.xml', $root . '/wp-sitemap.xml'];
    $reg = cw_regdomain((string)$p['host']); $urls = []; $seen = []; $queue = array_slice($maps, 0, 4); $fetched = 0;
    while ($queue && $fetched < 10 && count($urls) < 5000) {
        $u = array_shift($queue); if (isset($seen[$u])) continue; $seen[$u] = 1; $fetched++;
        $r = safe_fetch($u, ['max' => 4000000]); if (!empty($r['err'])) continue; $x = (string)($r['body'] ?? ''); if (substr($x, 0, 2) === "\x1f\x8b") $x = (string)@gzdecode($x, 20000000); // حد لما يُفك: ملف صغير مضغوط قد يملأ الذاكرة
        if (stripos($x, '<sitemapindex') !== false) { preg_match_all('~<loc>\s*([^<\s]+)\s*</loc>~i', $x, $m); $kids = $m[1]; usort($kids, function ($a, $b) { $s = function ($v) { return preg_match('~product|page|post|service|collection|category~i', $v) ? 0 : 1; }; return $s($a) <=> $s($b); }); foreach (array_slice($kids, 0, 8) as $k) $queue[] = html_entity_decode($k); continue; }
        if (preg_match_all('~<url>(.*?)</url>~is', $x, $m)) foreach ($m[1] as $blk) { if (!preg_match('~<loc>\s*([^<\s]+)\s*</loc>~i', $blk, $l)) continue; $lm = preg_match('~<lastmod>\s*([^<\s]+)~i', $blk, $q) ? substr($q[1], 0, 10) : null; $lu = html_entity_decode($l[1]);
            // صفحات الموقع نفسه فقط، وبطول يسعه الجدول (الأطول كان يُقص فلا يُطابق بصمته ويُعاد فحصه بلا نهاية)
            if (!preg_match('~^https?://~i', $lu) || strlen($lu) > 700 || !mb_check_encoding($lu, 'UTF-8') || cw_regdomain((string)parse_url($lu, PHP_URL_HOST)) !== $reg) continue; $urls[$lu] = $lm; if (count($urls) >= 5000) break; }
    }
    return $urls;
}

/** الدومين الأساسي (example.com.sa → example.com.sa) */
function cw_regdomain(string $host): string
{
    $h = preg_replace('/^www\./', '', strtolower($host)); if (filter_var($h, FILTER_VALIDATE_IP)) return $h; $p = explode('.', $h); $n = count($p); if ($n <= 2) return $h;
    $sld = $p[$n - 2] . '.' . $p[$n - 1];
    return preg_match('/^(com|net|org|gov|edu|co|med|sch)\.[a-z]{2}$/', $sld) ? implode('.', array_slice($p, -3)) : $sld;
}

/** عمر الدومين من RDAP (عام ومجاني) */
function cw_domain(string $host): ?array
{
    $d = cw_regdomain($host); if ($d === '' || filter_var($d, FILTER_VALIDATE_IP)) return null;
    $r = safe_fetch(rtrim((string)(getenv('RDAP_BASE') ?: 'https://rdap.org'), '/') . '/domain/' . rawurlencode($d), ['max' => 400000]);
    if (!empty($r['err'])) return ['domain' => $d, 'err' => (string)$r['err']];
    $j = json_decode((string)($r['body'] ?? ''), true); if (!is_array($j)) return ['domain' => $d, 'err' => 'rdap'];
    $ev = []; foreach ((array)($j['events'] ?? []) as $e) $ev[(string)($e['eventAction'] ?? '')] = substr((string)($e['eventDate'] ?? ''), 0, 10);
    $reg = ''; foreach ((array)($j['entities'] ?? []) as $e) if (in_array('registrar', (array)($e['roles'] ?? []), true)) { foreach ((array)($e['vcardArray'][1] ?? []) as $v) if (($v[0] ?? '') === 'fn') $reg = (string)$v[3]; }
    return ['domain' => $d, 'created' => $ev['registration'] ?? '', 'expires' => $ev['expiration'] ?? '', 'changed' => $ev['last changed'] ?? '', 'registrar' => $reg];
}

/** سبب تعذّر قياس السرعة: يُحفظ بمفتاحه ويُترجم عند العرض */
function cw_psi_err(int $code): string
{
    if ($code === 429) return note('تجاوزنا حد Google PageSpeed المجاني، نحاول لاحقًا.');
    return $code >= 400 ? note('تعذّر قياس سرعة الموقع من Google PageSpeed (رمز الخطأ %s).', $code) : note('لم يصل رد من Google PageSpeed، فلم تُقس سرعة الموقع.');
}
/** السبب المحفوظ بلغة القارئ. قبل ذلك كان يُحفظ رمزًا مثل «PSI 500» */
function cw_psi_show(?array $p): ?array
{
    if (!$p || empty($p['err'])) return $p;
    $p['err'] = note_text(preg_match('/^PSI (\d+)$/', (string)$p['err'], $m) ? cw_psi_err((int)$m[1]) : $p['err']); return $p;
}

/** سرعة الموقع من Google PageSpeed (موبايل) */
function cw_psi(string $url): ?array
{
    $q = http_build_query(array_filter(['url' => $url, 'strategy' => 'mobile', 'category' => 'performance', 'key' => (string)setting('psi_key', '')]));
    $ch = net_curl_init(rtrim((string)(getenv('PSI_BASE') ?: 'https://www.googleapis.com'), '/') . '/pagespeedonline/v5/runPagespeed?' . $q);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 10]);
    $raw = (string)curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $j = json_decode($raw, true); if ($code !== 200 || !is_array($j)) return ['err' => cw_psi_err($code)];
    $a = (array)($j['lighthouseResult']['audits'] ?? []); $v = function ($k) use ($a) { return isset($a[$k]['numericValue']) ? round((float)$a[$k]['numericValue'], 3) : null; };
    $sc = $j['lighthouseResult']['categories']['performance']['score'] ?? null;
    return ['score' => $sc !== null ? (int)round($sc * 100) : null, 'lcp' => $v('largest-contentful-paint'), 'fcp' => $v('first-contentful-paint'), 'cls' => $v('cumulative-layout-shift'), 'tbt' => $v('total-blocking-time'), 'si' => $v('speed-index'), 'at' => date('Y-m-d')];
}

function cw_row(int $cid): array
{
    $st = db()->prepare('SELECT * FROM competitor_site WHERE competitor_id = ?'); $st->execute([$cid]); $r = $st->fetch();
    if (!$r) { db()->prepare('INSERT IGNORE INTO competitor_site (competitor_id) VALUES (?)')->execute([$cid]); $st->execute([$cid]); $r = $st->fetch(); }
    return $r ?: ['competitor_id' => $cid];
}

/** الفحص اليومي للموقع (بيتنادى بعد قراءة الأسعار) */
function cw_check(array $c, bool $force = false): int
{
    if (defined('DEMO_MODE') && DEMO_MODE) return 0;
    static $psiBudget = 2; // PageSpeed بطيء (لحد دقيقة): أقصى 2 في التشغيلة الواحدة
    $pdo = db(); $cid = (int)$c['id']; $wid = (int)$c['workspace_id']; $old = cw_row($cid); $ev = [];
    $t0 = microtime(true);
    $k = kbi_fetch((string)$c['url'], 1500000); // نفس القراءة (مع Apify لو الموقع حاجب السيرفر)
    $r = empty($k['err']) ? ['url' => $k['url'], 'body' => $k['html']] : ['err' => $k['err']];
    // الرئيسية مبنية بالجافاسكريبت (المحتوى بيتحمّل بعد الفتح): نقرأها بمتصفح عبر Apify، في الخلفية بس
    if (empty($k['err']) && ($k['via'] ?? '') !== 'apify' && function_exists('cb_looks_js') && cb_looks_js((string)$k['html']) && function_exists('cs_on') && cs_on() && function_exists('kbi_fetch_apify')) {
        if (!empty($GLOBALS['net_quick'])) $GLOBALS['net_quick_skipped'] = true;
        else { $ra = kbi_fetch_apify((string)$c['url'], true); if (!empty($ra['html']) && mb_strlen(cb_text((string)$ra['html'])) > mb_strlen(cb_text((string)$k['html']))) { $r = ['url' => $ra['url'] ?: $r['url'], 'body' => (string)$ra['html']]; $k['via'] = 'apify'; } }
    }
    $ms = (int)round((microtime(true) - $t0) * 1000); $ok = empty($r['err']) && (string)($r['body'] ?? '') !== '';
    if ($ok && ($k['via'] ?? '') === 'apify') $ms = null; // الوقت هنا وقت Apify مش وقت الموقع
    $pdo->prepare('REPLACE INTO competitor_site_days (competitor_id, day, ok, ms) VALUES (?, ?, ?, ?)')->execute([$cid, comp_day('now', (int)$c['workspace_id']), $ok ? 1 : 0, $ok && $ms !== null ? $ms : null]);
    $set = []; $had = !empty($old['checked_at']);
    if ($ok) {
        $html = cw_utf8((string)$r['body']); $clean = preg_replace('~<(script|style|noscript|svg)[^>]*>.*?</\1>~is', ' ', $html);
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $tech = cw_tech($html); $pay = cw_pay($clean, $text); $codes = cw_codes($text); $seo = cw_seo($html, $text, (string)$r['url']);
        if ($had) {
            $ot = json_decode((string)$old['tech'], true) ?: []; foreach (array_diff_key($tech, $ot) as $k => $g) $ev[] = ['tech_new', $k, $g];
            $os = json_decode((string)$old['seo'], true) ?: []; if (($os['title'] ?? '') !== '' && $seo['title'] !== '' && $os['title'] !== $seo['title']) $ev[] = ['seo', t('عنوان الصفحة الرئيسية'), $os['title'] . ' → ' . $seo['title']];
            if (($os['desc'] ?? '') !== '' && $seo['desc'] !== '' && $os['desc'] !== $seo['desc']) $ev[] = ['seo', t('وصف الصفحة الرئيسية'), $seo['desc']];
            $oc = array_column(json_decode((string)$old['codes'], true) ?: [], 'code'); foreach ($codes as $x) if (!in_array($x['code'], $oc, true)) $ev[] = ['code_new', $x['code'], $x['pct'] ? $x['pct'] . '%' : null];
        }
        // الأكواد: نحتفظ بالقديم مع تاريخ أول ظهور
        $prev = []; foreach (json_decode((string)($old['codes'] ?? ''), true) ?: [] as $x) $prev[$x['code']] = $x;
        foreach ($codes as &$x) { $x['since'] = $prev[$x['code']]['since'] ?? date('Y-m-d'); } unset($x);
        $set = ['tech' => json_encode($tech), 'pay' => json_encode($pay), 'codes' => json_encode($codes, JSON_UNESCAPED_UNICODE), 'seo' => json_encode($seo, JSON_UNESCAPED_UNICODE), 'checked_at' => date('Y-m-d H:i:s')];
        // sitemap كل 3 أيام
        if ($force || empty($old['sitemap_at']) || strtotime((string)$old['sitemap_at']) < time() - 3 * 86400) {
            $urls = cw_sitemap((string)$r['url']);
            if ($urls) {
                // أول قراءة للخريطة ليست صفحات «جديدة»، حتى لو سبقها فحص SEO وسجّل الرئيسية؛ نعطيها تاريخ أول دفعة
                $first = empty($old['pages_n']); $seen0 = $first ? $pdo->query('SELECT MIN(first_seen) FROM competitor_pages WHERE competitor_id = ' . $cid)->fetchColumn() : null; $fs = $seen0 ?: $pdo->query('SELECT NOW()')->fetchColumn();
                $ins = $pdo->prepare('INSERT IGNORE INTO competitor_pages (competitor_id, url_hash, url, lastmod, first_seen) VALUES (?, ?, ?, ?, ?)'); $new = []; $tx = !$pdo->inTransaction() && $pdo->beginTransaction(); // دفعة واحدة: حتى 5000 صفحة
                try { foreach ($urls as $u => $lm) { $ins->execute([$cid, md5($u), $u, $lm && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $lm, $dm) && checkdate((int)$dm[2], (int)$dm[3], (int)$dm[1]) ? $lm : null, $fs]); if ($ins->rowCount() && !$first) $new[] = $u; } if ($tx) $pdo->commit(); }
                catch (Throwable $e) { if ($tx && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
                foreach (array_slice($new, 0, 8) as $u) $ev[] = ['page_new', cw_path($u) ?: $u, $u];
                if (count($new) > 8) $ev[] = ['page_new', t('و%s صفحة أخرى', count($new) - 8), null];
                $set['pages_n'] = count($urls);
            }
            $set['sitemap_at'] = date('Y-m-d H:i:s');
        }
        // B2B (العملاء، المشاريع، الشهادات، الوظائف) كل 3 أيام
        if (function_exists('cb_check') && ($force || empty($old['b2b_at']) || strtotime((string)$old['b2b_at']) < time() - 3 * 86400)) {
            try { [$b2b, $evB] = cb_check($html, (string)$r['url'], json_decode((string)($old['b2b'] ?? ''), true) ?: []); $set['b2b'] = json_encode($b2b, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $set['b2b_at'] = date('Y-m-d H:i:s'); $ev = array_merge($ev, $evB); } catch (Throwable $e) {}
        }
        // الدومين كل 30 يوم
        if ($force || empty($old['domain_at']) || strtotime((string)$old['domain_at']) < time() - 30 * 86400) { $d = cw_domain((string)parse_url((string)$r['url'], PHP_URL_HOST)); if ($d && !empty($d['err']) && !empty((json_decode((string)($old['domain'] ?? ''), true) ?: [])['created'])) $set['domain_at'] = date('Y-m-d H:i:s', time() - 27 * 86400); /* تعذّرت القراءة: نُبقي المعروف ونعيد بعد 3 أيام */ elseif ($d) { $set['domain'] = json_encode($d, JSON_UNESCAPED_UNICODE); $set['domain_at'] = date('Y-m-d H:i:s'); } }
        // السرعة كل 7 أيام
        if (empty($GLOBALS['cw_no_psi']) && ($force || empty($old['psi_at']) || strtotime((string)$old['psi_at']) < time() - 7 * 86400) && $psiBudget > 0) { $psiBudget--; $p = cw_psi((string)$r['url']); $bad = !empty($p['err']); if ($p) $set['psi_at'] = date('Y-m-d H:i:s', $bad ? time() - 6 * 86400 : time()); /* فشل مؤقت: نعيد غدًا، ونُبقي آخر قياس إن وُجد */ if ($p && !($bad && !empty((json_decode((string)($old['psi'] ?? ''), true) ?: [])['lcp']))) $set['psi'] = json_encode($p); }
    }
    if ($set) $pdo->prepare('UPDATE competitor_site SET ' . implode(', ', array_map(function ($k) { return $k . ' = ?'; }, array_keys($set))) . ' WHERE competitor_id = ?')->execute(array_merge(array_values($set), [$cid]));
    $ins = $pdo->prepare('INSERT INTO competitor_events (workspace_id, competitor_id, kind, title, detail) VALUES (?, ?, ?, ?, ?)');
    foreach ($ev as $e) $ins->execute([$wid, $cid, $e[0], mb_substr((string)$e[1], 0, 255), $e[2] !== null ? mb_substr((string)$e[2], 0, 500) : null]);
    return count($ev);
}

/* ---------- 33: الترتيب في جوجل (Apify Google Search، أسبوعيًا، على كلماتك) ---------- */
function cw_kw(int $wid): array { $k = json_decode((string)setting('comp_kw_' . $wid, ''), true); return is_array($k) ? array_values(array_slice($k, 0, 10)) : []; }
function cw_rank_pending(int $wid): bool { $r = json_decode((string)setting('comp_rank_run_' . $wid, ''), true); return !empty($r['id']) && (int)($r['at'] ?? 0) > time() - 1800; }
function cw_rank_start(int $wid): bool
{
    return (bool)comp_locked('rk', $wid, function () use ($wid) { comp_fresh('comp_rank_run_' . $wid); return cw_rank_pending($wid) ? true : cw_rank_start_run($wid); }, true);
}
function cw_rank_start_run(int $wid): bool
{
    if (defined('DEMO_MODE') && DEMO_MODE) return false;
    $kw = cw_kw($wid); if (!$kw || !function_exists('cs_on') || !cs_on()) return false;
    $cc = strtolower((string)(function_exists('ws_country') ? ws_country($wid) : 'sa')) ?: 'sa';
    $r = tnd_apify_req('POST', '/v2/acts/' . rawurlencode('apify~google-search-scraper') . '/runs?memory=1024', ['queries' => implode("\n", $kw), 'countryCode' => $cc, 'languageCode' => lang() === 'en' ? 'en' : 'ar', 'resultsPerPage' => 30, 'maxPagesPerQuery' => 1, 'mobileResults' => false]);
    if (empty($r['data']['id'])) return false;
    save_setting('comp_rank_run_' . $wid, json_encode(['id' => (string)$r['data']['id'], 'at' => time()])); return true;
}
function cw_rank_collect(int $wid): bool
{
    return (bool)comp_locked('rkg', $wid, function () use ($wid) { comp_fresh('comp_rank_run_' . $wid); return cw_rank_collect_run($wid); }, false);
}
function cw_rank_collect_run(int $wid): bool
{
    $key = 'comp_rank_run_' . $wid; $run = json_decode((string)setting($key, ''), true); if (empty($run['id'])) return true;
    $r = tnd_apify_req('GET', '/v2/actor-runs/' . rawurlencode($run['id'])); $st = (string)($r['data']['status'] ?? '');
    if (in_array($st, ['READY', 'RUNNING'], true) && (int)$run['at'] > time() - 1800) return false;
    if ($st !== 'SUCCEEDED') { save_setting($key, ''); return true; }
    $items = tnd_apify_req('GET', '/v2/datasets/' . rawurlencode((string)$r['data']['defaultDatasetId']) . '/items?clean=1&limit=100'); save_setting($key, '');
    $prev = json_decode((string)setting('comp_rank_' . $wid, ''), true) ?: []; $out = ['at' => date('Y-m-d'), 'kw' => [], 'prev' => $prev['kw'] ?? []];
    foreach ($items as $it) { $term = (string)($it['searchQuery']['term'] ?? ''); if ($term === '') continue; $hosts = [];
        foreach ((array)($it['organicResults'] ?? []) as $o) { $h = cw_regdomain((string)parse_url((string)($o['url'] ?? ''), PHP_URL_HOST)); if ($h !== '' && !isset($hosts[$h])) $hosts[$h] = (int)($o['position'] ?? 0); }
        $out['kw'][$term] = $hosts; }
    save_setting('comp_rank_' . $wid, json_encode($out, JSON_UNESCAPED_UNICODE)); return true;
}
/** جدول الترتيب لدومينات معينة */
function cw_rank_table(int $wid, array $domains): array
{
    $d = json_decode((string)setting('comp_rank_' . $wid, ''), true) ?: []; $rows = [];
    foreach (cw_kw($wid) as $k) { $cur = $d['kw'][$k] ?? null; $pv = $d['prev'][$k] ?? null; $cells = [];
        foreach ($domains as $dm) { $p = $cur[$dm] ?? null; $q = $pv[$dm] ?? null; $cells[$dm] = ['pos' => $p, 'move' => ($p && $q) ? $q - $p : null]; }
        $rows[] = ['kw' => $k, 'cells' => $cells, 'read' => $cur !== null]; }
    return ['at' => $d['at'] ?? '', 'rows' => $rows, 'pending' => cw_rank_pending($wid)];
}
/** التشغيل الدوري: أسبوعيًا */
function cw_rank_tick(): void
{
    $wid = (int)ws('id'); if (!cw_kw($wid)) return;
    if (cw_rank_pending($wid)) { try { cw_rank_collect($wid); } catch (Throwable $e) {} return; }
    if (!function_exists('cmp_apify_auto') || !cmp_apify_auto($wid)) return; // بدء قراءة ترتيب جديدة تلقائيًا موقوف؛ يدوي من زر الكلمات
    $d = json_decode((string)setting('comp_rank_' . $wid, ''), true) ?: [];
    if (empty($d['at']) || strtotime((string)$d['at']) < time() - 7 * 86400) { try { cw_rank_start($wid); } catch (Throwable $e) {} }
}

/** دومين الشركة نفسها (من ملف الشركة) */
function cw_my_domain(int $wid): string
{
    $k = function_exists('kb_get') ? kb_get($wid) : []; $u = (string)($k['contact']['website'] ?? ''); if ($u === '') return '';
    return cw_regdomain((string)parse_url(preg_match('~^https?://~i', $u) ? $u : 'https://' . $u, PHP_URL_HOST));
}

/** كل أرقام تبويب الموقع */
function cw_report(array $c): array
{
    $pdo = db(); $cid = (int)$c['id']; $wid = (int)ws('id'); $r = cw_row($cid);
    $days = $pdo->prepare('SELECT day, ok, ms FROM competitor_site_days WHERE competitor_id = ? AND day >= ? ORDER BY day'); $days->execute([$cid, comp_day('-29 days')]); $dd = $days->fetchAll();
    $okN = count(array_filter($dd, function ($x) { return (int)$x['ok']; })); $ms = array_filter(array_map(function ($x) { return $x['ms'] !== null ? (int)$x['ms'] : null; }, $dd), function ($v) { return $v !== null; });
    $np = $pdo->prepare('SELECT url, lastmod, first_seen FROM competitor_pages WHERE competitor_id = ? AND first_seen >= ? ORDER BY first_seen DESC LIMIT 60'); $np->execute([$cid, date('Y-m-d', strtotime('-30 days'))]);
    // أول قراءة بتسجل كل الصفحات مرة واحدة: دي مش «جديدة»، فبنستبعد أول دفعة
    $firstPg = strtotime((string)$pdo->query('SELECT MIN(first_seen) FROM competitor_pages WHERE competitor_id = ' . $cid)->fetchColumn());
    $newPages = []; foreach ($np->fetchAll() as $p) { if ($firstPg && strtotime((string)$p['first_seen']) <= $firstPg + 120) continue; $newPages[] = ['url' => $p['url'], 'path' => cw_path((string)$p['url']), 'at' => fmt_date($p['first_seen'], 'd/m')]; }
    $dom = json_decode((string)($r['domain'] ?? ''), true) ?: null;
    if ($dom && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($dom['created'] ?? '')) && strtotime((string)$dom['created'])) { $dt = new DateTime($dom['created']); $iv = $dt->diff(new DateTime('today')); $dom['years'] = $iv->y; $dom['months'] = $iv->m; }
    $host = cw_regdomain((string)parse_url((string)$c['url'], PHP_URL_HOST)); $mine = cw_my_domain($wid);
    $rank = cw_rank_table($wid, array_values(array_filter([$host, $mine])));
    $tech = json_decode((string)($r['tech'] ?? ''), true) ?: []; $g = ['platform' => [], 'track' => [], 'chat' => []]; foreach ($tech as $k => $grp) $g[$grp][] = $k;
    return ['checked' => !empty($r['checked_at']) ? fmt_date($r['checked_at'], 'd/m h:i A') : '', 'tech' => $g, 'pay' => json_decode((string)($r['pay'] ?? ''), true) ?: ['pay' => [], 'ship' => []],
        'codes' => json_decode((string)($r['codes'] ?? ''), true) ?: [], 'seo' => json_decode((string)($r['seo'] ?? ''), true) ?: null, 'psi' => cw_psi_show(json_decode((string)($r['psi'] ?? ''), true) ?: null),
        'domain' => $dom, 'pagesN' => $r['pages_n'] !== null ? (int)$r['pages_n'] : null, 'newPages' => $newPages,
        'up' => ['days' => count($dd), 'ok' => $okN, 'pct' => $dd ? round($okN / count($dd) * 100, 1) : null, 'ms' => $ms ? (int)round(array_sum($ms) / count($ms)) : null, 'series' => array_map(function ($x) { return [$x['day'], (int)$x['ok'], $x['ms'] !== null ? (int)$x['ms'] : null]; }, $dd)],
        'rank' => $rank + ['host' => $host, 'mine' => $mine, 'kw' => cw_kw($wid), 'on' => function_exists('cs_on') && cs_on()], 'b2b' => function_exists('cb_report') ? cb_report($r) : null,
        'seoCrawl' => cw_seo_report($c)];
}

/* ============================================================================
 * SEO تقني متقدم: زحف كامل للموقع وتدقيق كل صفحة (مجاني، server-side، بلا أدوات خارجية)
 * ========================================================================== */

/** تدقيق تقني شامل لصفحة واحدة: يبني فوق cw_seo ويضيف إشارات تقنية + مشاكل إضافية */
function cw_page_audit(string $html, string $text, string $url, int $http = 200): array
{
    $seo = cw_seo($html, $text, $url);
    $isHttps = stripos($url, 'https://') === 0;
    $bytes = strlen($html);
    $charset = (bool)preg_match('~<meta[^>]+charset~i', $html);
    $pag = (bool)preg_match('~<link[^>]+rel=["\'](?:next|prev)["\']~i', $html);
    $crumb = (bool)preg_match('~BreadcrumbList~', $html);
    $lazy = preg_match_all('~<img\b[^>]*loading\s*=\s*["\']lazy~i', $html);
    // محتوى مختلط: موارد http على صفحة https
    $mixed = 0; if ($isHttps && preg_match_all('~(?:src|href)\s*=\s*["\'](http://[^"\']+)~i', $html, $mm)) $mixed = count(array_unique($mm[1]));
    // canonical يشاور على نفس الصفحة؟
    $canon = (string)$seo['canonical']; $canonSelf = null;
    if ($canon !== '') { $norm = function ($u) { $h = strtolower((string)parse_url($u, PHP_URL_HOST)); $pp = rtrim((string)(parse_url($u, PHP_URL_PATH) ?: '/'), '/') ?: '/'; return preg_replace('/^www\./', '', $h) . $pp; };
        $canonSelf = $norm($canon) === $norm($url); }
    $ratio = $bytes ? round(mb_strlen($text) / $bytes * 100, 1) : 0;
    $iss = (array)$seo['issues']; $score = (int)$seo['score'];
    $add = function ($sev, $m, $pts) use (&$iss, &$score) { $iss[] = ['s' => $sev, 'm' => $m]; $score -= $pts; };
    if ($http >= 400 || $http === 0) $add('bad', t('الصفحة مش بتفتح (رد %s)', $http ?: '-'), 40);
    elseif ($http >= 300) $add('warn', t('الصفحة بتحوّل (redirect %s)', $http), 6);
    if (!$isHttps) $add('bad', t('الصفحة مش HTTPS'), 15);
    if ($mixed) $add('warn', t('محتوى مختلط: %s مورد http على صفحة HTTPS', $mixed), 6);
    if (!$charset) $add('warn', t('مفيش ترميز (charset) محدد'), 3);
    if ($canon !== '' && $canonSelf === false) $add('warn', t('رابط canonical يشير إلى صفحة أخرى'), 4);
    if ($bytes > 2000000) $add('warn', t('حجم الصفحة كبير (%s ك.ب)', (int)round($bytes / 1024)), 3);
    $score = max(0, min(100, $score));
    return array_merge($seo, ['http' => $http, 'https' => $isHttps, 'bytes' => $bytes, 'mixed' => $mixed, 'charset' => $charset,
        'pag' => $pag, 'crumb' => $crumb, 'lazy' => (int)$lazy, 'canonSelf' => $canonSelf, 'ratio' => $ratio, 'score' => $score, 'issues' => $iss, 'off' => cw_offers($text)]);
}

/** استخراج العروض والخصومات والأسعار من نص الصفحة (مجاني، بلا ذكاء) */
function cw_offers(string $text): array
{
    // نِسَب الخصم: لازم كلمة خصم/تخفيض/off قريبة من الـ % عشان مانلقطش نسب عشوائية
    $disc = [];
    if (preg_match_all('~(?:خصم|تخفيض|وفّر|وفر|حسم|off|discount|save|sale)[^\d%]{0,14}(\d{1,2})\s?%~iu', $text, $m)) foreach ($m[1] as $p) { $p = (int)$p; if ($p >= 5 && $p <= 90) $disc[$p] = 1; }
    if (preg_match_all('~(\d{1,2})\s?%[^\d]{0,10}(?:خصم|off|discount|حسم)~iu', $text, $m2)) foreach ($m2[1] as $p) { $p = (int)$p; if ($p >= 5 && $p <= 90) $disc[$p] = 1; }
    // جُمل العروض: مقتطف قصير حوالين كلمة العرض
    $snips = []; $seen = [];
    foreach (['عرض خاص', 'عرض محدود', 'عرض اليوم', 'عروض', 'باقة', 'باقات', 'شحن مجاني', 'توصيل مجاني', 'بدلاً من', 'بدلا من', 'اشتر', 'هدية', 'مجانًا', 'مجانا', 'free shipping', 'buy one', 'special offer', 'limited', 'bundle', 'كان الآن', 'وفّر'] as $kw) {
        if (preg_match('~(.{0,24}' . preg_quote($kw, '~') . '.{0,44})~u', $text, $mm)) { $s = trim(preg_replace('/\s+/u', ' ', $mm[1])); $n = mb_strtolower($s); if ($s !== '' && mb_strlen($s) >= 6 && !isset($seen[$n]) && count($snips) < 4) { $seen[$n] = 1; $snips[] = mb_substr($s, 0, 100); } }
    }
    // الأسعار الظاهرة
    preg_match_all('/(?:(?:SAR|SR|EGP|AED|KWD|QAR|USD|\$|ر\.?\s?س|ريال|جنيه|ج\.?\s?م|درهم|دينار)\s?\d[\d,٬.]*|\d[\d,٬.]*\s?(?:SAR|SR|EGP|AED|KWD|QAR|USD|ر\.?\s?س|ريال|جنيه|ج\.?\s?م|درهم|دينار))/u', $text, $pm);
    $prices = array_slice(array_values(array_unique(array_map(function ($x) { return trim(preg_replace('/\s+/u', ' ', $x)); }, $pm[0]))), 0, 8);
    return ['disc' => array_values(array_unique(array_keys($disc))), 'snips' => $snips, 'prices' => $prices];
}

/** تحليل robots.txt */
function cw_robots(string $home): array
{
    $p = parse_url($home); if (empty($p['host'])) return ['ok' => false];
    $root = ($p['scheme'] ?? 'https') . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $r = safe_fetch($root . '/robots.txt', ['max' => 200000, 'timeout' => 8]);
    if (!empty($r['err'])) return ['ok' => true, 'has' => false];
    $body = (string)($r['body'] ?? '');
    // قواعد كل الزواحف (*) وGooglebot فقط: منع زاحف بعينه (AhrefsBot مثلًا) لا يحجب الموقع عن جوجل
    $dis = []; $delay = null; $ag = []; $inR = false;
    foreach (preg_split('/\r\n|\r|\n/', $body) ?: [] as $ln) {
        $ln = trim((string)preg_replace('/#.*$/', '', $ln)); if (!preg_match('/^([a-z-]+)\s*:\s*(.*)$/i', $ln, $x)) continue; $f = strtolower($x[1]); $v = trim($x[2]);
        if ($f === 'user-agent') { if ($inR) { $ag = []; $inR = false; } $ag[] = strtolower($v); continue; }
        if (!in_array($f, ['disallow', 'allow', 'crawl-delay'], true)) continue; $inR = true;
        if (!array_intersect($ag, ['*', 'googlebot'])) continue;
        if ($f === 'disallow' && $v !== '') $dis[$v] = $v; elseif ($f === 'crawl-delay' && $delay === null && is_numeric($v)) $delay = (int)$v;
    }
    $dis = array_values($dis);
    $sm = preg_match_all('~^\s*sitemap:\s*(\S+)~im', $body, $m2) ? array_values(array_unique($m2[1])) : [];
    $blocksAll = (bool)array_filter($dis, function ($d) { return trim($d) === '/'; });
    return ['ok' => true, 'has' => true, 'disallow' => count($dis), 'list' => array_slice($dis, 0, 25), 'sitemaps' => array_slice($sm, 0, 10), 'blocksAll' => $blocksAll, 'delay' => $delay];
}

/** اكتشاف صفحات من روابط الرئيسية الداخلية (لو مفيش sitemap) */
function cw_seo_discover(array $c, string $root): int
{
    $r = safe_fetch((string)$c['url'], ['max' => 900000, 'timeout' => 10]);
    if (!empty($r['err'])) return 0;
    $html = cw_utf8((string)($r['body'] ?? '')); $base = (string)($r['url'] ?? $c['url']);
    $bhost = strtolower((string)parse_url($base, PHP_URL_HOST));
    preg_match_all('~<a\b[^>]+href\s*=\s*["\']([^"\']+)~i', $html, $m); $urls = [];
    foreach ($m[1] as $hf) { $hf = trim($hf); if ($hf === '' || $hf[0] === '#') continue; if (preg_match('~^(?!https?:)[a-z][a-z0-9+.-]*:~i', $hf)) continue; // mailto وtel وwhatsapp وغيرها
        $abs = kbi_abs(html_entity_decode($hf, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $base); if (preg_replace('/^www\./', '', strtolower((string)parse_url($abs, PHP_URL_HOST))) !== preg_replace('/^www\./', '', $bhost)) continue;
        $abs = strtok($abs, '#'); if ($abs === false || $abs === '' || strlen($abs) > 700) continue;
        if (preg_match('~\.(jpg|jpeg|png|gif|webp|svg|pdf|zip|mp4|css|js|ico|woff2?|xml)($|\?)~i', $abs)) continue;
        $urls[$abs] = 1; if (count($urls) >= 80) break; }
    $ins = db()->prepare('INSERT IGNORE INTO competitor_pages (competitor_id, url_hash, url) VALUES (?, ?, ?)'); $n = 0;
    foreach (array_keys($urls) as $u) { $ins->execute([(int)$c['id'], md5($u), mb_substr($u, 0, 700)]); $n++; }
    return $n;
}

/** تجميع نتائج التدقيق على مستوى الموقع كله */
function cw_seo_aggregate(int $cid): array
{
    $rows = db()->query('SELECT url, http, score, title, descr, aud FROM competitor_pages WHERE competitor_id = ' . $cid . ' AND audited_at IS NOT NULL')->fetchAll();
    $n = count($rows); if (!$n) return ['pages' => 0];
    $scores = []; $titles = []; $descs = []; $words = []; $schemaAll = []; $worst = []; $broken = [];
    $discAll = []; $offSnips = []; $pricesAll = []; $offPages = 0;
    $cnt = ['noTitle' => 0, 'shortTitle' => 0, 'longTitle' => 0, 'noDesc' => 0, 'noH1' => 0, 'multiH1' => 0, 'thin' => 0, 'noindex' => 0, 'broken' => 0,
        'redirect' => 0, 'noCanon' => 0, 'canonOther' => 0, 'noViewport' => 0, 'noHttps' => 0, 'mixed' => 0, 'lowAlt' => 0, 'noOg' => 0, 'noSchema' => 0, 'noCharset' => 0, 'big' => 0];
    foreach ($rows as $r) {
        $a = json_decode((string)$r['aud'], true) ?: []; $http = (int)($r['http'] ?: ($a['http'] ?? 0));
        if ($http >= 400 || $http === 0) { $cnt['broken']++; $broken[] = ['url' => $r['url'], 'http' => $http]; continue; }
        if ($http >= 300) $cnt['redirect']++;
        $sc = $r['score'] !== null ? (int)$r['score'] : null;
        if ($sc !== null) { $scores[] = $sc; $worst[] = ['url' => $r['url'], 'score' => $sc, 'issues' => array_slice((array)($a['issues'] ?? []), 0, 3)]; }
        $t = trim((string)$r['title']); $d = trim((string)$r['descr']);
        if ($t === '') $cnt['noTitle']++; else { $titles[$t] = ($titles[$t] ?? 0) + 1; $tl = (int)($a['titleLen'] ?? mb_strlen($t)); if ($tl < 15) $cnt['shortTitle']++; elseif ($tl > 65) $cnt['longTitle']++; }
        if ($d === '') $cnt['noDesc']++; else $descs[$d] = ($descs[$d] ?? 0) + 1;
        $h1n = (int)($a['h1n'] ?? 0); if ($h1n === 0) $cnt['noH1']++; elseif ($h1n > 1) $cnt['multiH1']++;
        $w = (int)($a['words'] ?? 0); if ($w < 200) $cnt['thin']++; if ($w > 0) $words[] = $w;
        if (!empty($a['noindex'])) $cnt['noindex']++;
        if (empty($a['canonical'])) $cnt['noCanon']++; elseif (($a['canonSelf'] ?? null) === false) $cnt['canonOther']++;
        if (empty($a['viewport'])) $cnt['noViewport']++;
        if (isset($a['https']) && empty($a['https'])) $cnt['noHttps']++;
        if (!empty($a['mixed'])) $cnt['mixed']++;
        if (empty($a['og'])) $cnt['noOg']++;
        if (empty($a['schema'])) $cnt['noSchema']++;
        if (isset($a['charset']) && empty($a['charset'])) $cnt['noCharset']++;
        if (isset($a['imgAltPct']) && $a['imgAltPct'] !== null && (int)($a['imgN'] ?? 0) > 3 && (int)$a['imgAltPct'] < 50) $cnt['lowAlt']++;
        if ((int)($a['bytes'] ?? 0) > 1500000) $cnt['big']++;
        foreach ((array)($a['schema'] ?? []) as $s) $schemaAll[$s] = ($schemaAll[$s] ?? 0) + 1;
        // العروض والخصومات والأسعار المرصودة على الصفحة
        $off = (array)($a['off'] ?? []); $hadOff = false;
        foreach ((array)($off['disc'] ?? []) as $p) { $discAll[(int)$p] = ($discAll[(int)$p] ?? 0) + 1; $hadOff = true; }
        foreach ((array)($off['snips'] ?? []) as $sn) { $key = mb_strtolower(trim($sn)); if ($key !== '' && !isset($offSnips[$key]) && count($offSnips) < 25) { $offSnips[$key] = ['t' => $sn, 'url' => $r['url']]; $hadOff = true; } }
        foreach ((array)($off['prices'] ?? []) as $pr) { $pn = comp_price_num((string)$pr); if ($pn !== null && $pn > 0) $pricesAll[$pr] = $pn; }
        if ($hadOff) $offPages++;
    }
    $dupT = []; foreach ($titles as $t => $c2) if ($c2 > 1) $dupT[] = ['v' => mb_substr($t, 0, 120), 'n' => $c2];
    $dupD = []; foreach ($descs as $d => $c2) if ($c2 > 1) $dupD[] = ['v' => mb_substr($d, 0, 120), 'n' => $c2];
    usort($worst, function ($a, $b) { return $a['score'] <=> $b['score']; });
    usort($dupT, function ($a, $b) { return $b['n'] <=> $a['n']; }); usort($dupD, function ($a, $b) { return $b['n'] <=> $a['n']; });
    arsort($schemaAll);
    krsort($discAll); // أعلى نسبة خصم الأول
    $pnums = array_values($pricesAll); sort($pnums);
    $offers = ['pages' => $offPages, 'disc' => array_slice(array_keys($discAll), 0, 12), 'maxDisc' => $discAll ? max(array_keys($discAll)) : null,
        'snips' => array_values(array_slice($offSnips, 0, 12)), 'priceN' => count($pricesAll),
        'priceMin' => $pnums ? $pnums[0] : null, 'priceMax' => $pnums ? end($pnums) : null,
        'prices' => array_slice(array_keys($pricesAll), 0, 30)];
    return ['pages' => $n, 'ok' => count($scores), 'avg' => $scores ? (int)round(array_sum($scores) / count($scores)) : null,
        'avgWords' => $words ? (int)round(array_sum($words) / count($words)) : null, 'cnt' => $cnt,
        'dupTitle' => array_slice($dupT, 0, 10), 'dupDesc' => array_slice($dupD, 0, 10),
        'worst' => array_slice($worst, 0, 12), 'broken' => array_slice($broken, 0, 25), 'schema' => array_slice($schemaAll, 0, 12, true), 'offers' => $offers];
}

/** الزحف على دفعات: يدقّق حتى $max صفحة في النداء، ويعيد التقدم */
function cw_seo_crawl(array $c, int $max = 8): array
{
    // نافذتان على المنافس نفسه: كانتا تفحصان الصفحات نفسها وتسجّلان العروض مرتين
    $r = comp_locked('seo', (int)$c['id'], function () use ($c, $max) { return cw_seo_crawl_run($c, $max); }, null);
    if ($r === null) throw new RuntimeException(t('يُفحص هذا الموقع الآن من نافذة أخرى. انتظر لحظات.'));
    return $r;
}
function cw_seo_crawl_run(array $c, int $max): array
{
    $pdo = db(); $cid = (int)$c['id']; $home = (string)$c['url'];
    $p = parse_url($home); $root = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '') . '/';
    $pdo->prepare('INSERT IGNORE INTO competitor_pages (competitor_id, url_hash, url) VALUES (?, ?, ?)')->execute([$cid, md5($root), mb_substr($root, 0, 700)]);
    $row = cw_row($cid);
    if (empty($row['seo_crawl_at'])) { try { $rb = cw_robots($home); $pdo->prepare('UPDATE competitor_site SET robots = ? WHERE competitor_id = ?')->execute([json_encode($rb, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $cid]); } catch (Throwable $e) {} }
    $tot = (int)$pdo->query('SELECT COUNT(*) FROM competitor_pages WHERE competitor_id = ' . $cid)->fetchColumn();
    if ($tot <= 1) { try { cw_seo_discover($c, $root); } catch (Throwable $e) {} }
    $st = $pdo->prepare('SELECT url FROM competitor_pages WHERE competitor_id = ? AND (audited_at IS NULL OR audited_at < NOW() - INTERVAL 7 DAY) ORDER BY audited_at IS NULL DESC, (LENGTH(url) - LENGTH(REPLACE(url, "/", ""))) ASC, first_seen ASC LIMIT ?');
    $st->bindValue(1, $cid, PDO::PARAM_INT); $st->bindValue(2, (int)$max, PDO::PARAM_INT); $st->execute();
    $urls = $st->fetchAll(PDO::FETCH_COLUMN); $audited = 0;
    $up = $pdo->prepare('UPDATE competitor_pages SET http = ?, title = ?, descr = ?, h1n = ?, words = ?, score = ?, noindex = ?, canon = ?, aud = ?, audited_at = NOW() WHERE competitor_id = ? AND url_hash = ?');
    foreach ($urls as $u) {
        $r = safe_fetch($u, ['max' => 900000, 'timeout' => 10, 'accept' => '~html~i']);
        if (!empty($r['err'])) { $code = preg_match('/\((\d{3})\)/', (string)$r['err'], $mm) ? (int)$mm[1] : 0;
            $up->execute([$code ?: null, null, null, null, null, null, null, null, json_encode(['http' => $code, 'ok' => false], JSON_UNESCAPED_UNICODE), $cid, md5($u)]); $audited++; continue; }
        $html = cw_utf8((string)($r['body'] ?? '')); $code = (int)($r['code'] ?? 200);
        $clean = preg_replace('~<(script|style|noscript|svg)[^>]*>.*?</\1>~is', ' ', $html);
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($clean), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $a = cw_page_audit($html, $text, (string)($r['url'] ?? $u), $code);
        $up->execute([$code, mb_substr((string)$a['title'], 0, 300) ?: null, mb_substr((string)$a['desc'], 0, 390) ?: null, (int)$a['h1n'], (int)$a['words'], (int)$a['score'], !empty($a['noindex']) ? 1 : 0, mb_substr((string)$a['canonical'], 0, 390) ?: null, json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE), $cid, md5($u)]);
        $audited++; usleep(120000);
    }
    $prevAgg = json_decode((string)($row['seo_crawl'] ?? ''), true) ?: [];
    $agg = cw_seo_aggregate($cid);
    // عروض/خصومات جديدة عبر الموقع كله: اللي ظهرت دلوقتي وماكانتش في آخر زحف → حدث + تنبيه
    try {
        $wid = (int)$c['workspace_id']; $prevOff = (array)($prevAgg['offers'] ?? []); $newOff = (array)($agg['offers'] ?? []);
        // نقارن بعد اكتمال أول زحف فقط: كل دفعة منه تقرأ صفحات قديمة لم نرها، وعروضها ليست جديدة
        if (!empty($prevAgg['full'])) {
            $prevD = array_flip(array_map('intval', (array)($prevOff['disc'] ?? [])));
            $ins = $pdo->prepare('INSERT INTO competitor_events (workspace_id, competitor_id, kind, title, detail) VALUES (?, ?, ?, ?, ?)');
            foreach ((array)($newOff['disc'] ?? []) as $p) if (!isset($prevD[(int)$p])) $ins->execute([$wid, $cid, 'offer_new', t('خصم %s%% ظهر على موقعه', (int)$p), null]);
            $prevSn = []; foreach ((array)($prevOff['snips'] ?? []) as $s) $prevSn[mb_strtolower(trim((string)($s['t'] ?? '')))] = 1;
            $cntNew = 0; foreach ((array)($newOff['snips'] ?? []) as $s) { $k = mb_strtolower(trim((string)($s['t'] ?? ''))); if ($k !== '' && !isset($prevSn[$k]) && $cntNew < 5 && comp_offer_ok((string)($s['t'] ?? ''))) { $ins->execute([$wid, $cid, 'offer_new', '', mb_substr((string)$s['t'], 0, 160)]); $cntNew++; } }
        }
    } catch (Throwable $e) {}
    $left = (int)$pdo->query('SELECT COUNT(*) FROM competitor_pages WHERE competitor_id = ' . $cid . ' AND audited_at IS NULL')->fetchColumn();
    $agg['full'] = !empty($prevAgg['full']) || !$left;
    $pdo->prepare('UPDATE competitor_site SET seo_crawl = ?, seo_crawl_at = NOW() WHERE competitor_id = ?')->execute([json_encode($agg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $cid]);
    $remaining = (int)$pdo->query('SELECT COUNT(*) FROM competitor_pages WHERE competitor_id = ' . $cid . ' AND (audited_at IS NULL OR audited_at < NOW() - INTERVAL 7 DAY)')->fetchColumn();
    return ['audited' => $audited, 'remaining' => $remaining, 'more' => ($audited > 0 && $remaining > 0), 'done' => (int)$pdo->query('SELECT COUNT(*) FROM competitor_pages WHERE competitor_id = ' . $cid . ' AND audited_at IS NOT NULL')->fetchColumn()];
}

/** بيانات تبويب الـ SEO المتقدم للعرض */
function cw_seo_report(array $c): array
{
    $r = cw_row((int)$c['id']);
    return ['list' => csv_pages((int)$c['id'], json_decode((string)($r['seo'] ?? ''), true) ?: null, (string)$c['url']), 'agg' => json_decode((string)($r['seo_crawl'] ?? ''), true) ?: null, 'robots' => json_decode((string)($r['robots'] ?? ''), true) ?: null,
        'at' => !empty($r['seo_crawl_at']) ? fmt_date($r['seo_crawl_at'], 'd/m h:i A') : '',
        'known' => (int)db()->query('SELECT COUNT(*) FROM competitor_pages WHERE competitor_id = ' . (int)$c['id'])->fetchColumn()];
}

/** رسايل الفحص متخزّنة بلغة وقت الفحص — نترجمها وقت العرض بلغة اللي بيقرا */
function cw_tr_msg(string $m): string
{
    if (lang() === 'ar') return $m;
    $d = t($m); if ($d !== $m) return $d;
    static $fmt = null;
    if ($fmt === null) { preg_match_all("~t\\('([^']*%s[^']*)'~u", (string)file_get_contents(__FILE__), $mm); $fmt = array_unique($mm[1]); }
    foreach ($fmt as $k) {
        $re = '~^' . str_replace(['%%', '%s'], ['%', '(.+?)'], preg_quote($k, '~')) . '$~u'; $re = str_replace(preg_quote('%s', '~'), '%s', $re);
        $re = '~^' . implode('(.+?)', array_map(function ($x) { return preg_quote(str_replace('%%', '%', $x), '~'); }, explode('%s', $k))) . '$~u';
        if (preg_match($re, $m, $g)) { array_shift($g); return t($k, ...$g); }
    }
    return $m;
}
function cw_tr_deep($v) { if (is_array($v)) { foreach ($v as $k => $x) $v[$k] = ($k === 'm' && is_string($x)) ? cw_tr_msg($x) : cw_tr_deep($x); } return $v; }

