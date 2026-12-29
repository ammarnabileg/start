<?php
/** تحليل إضافي من الصفحة الرئيسية نفسها: سيو، سرعة، تقنيات، سوشيال، بكسلات إعلانات */
function anl_extra(string $u, ?string &$html = null): array
{
    $t0 = microtime(true);
    $r = safe_fetch($u, ['max' => 2500000, 'accept' => '~html~i', 'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36']);
    if (!empty($r['err'])) return [];
    $ms = (int)round((microtime(true) - $t0) * 1000); $h = $html = (string)$r['body']; $final = (string)($r['url'] ?? $u);
    $m1 = function ($re) use ($h) { return preg_match($re, $h, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')) : ''; };
    $title = $m1('#<title[^>]*>(.*?)</title>#is'); $desc = $m1('#<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)#i');
    $h1 = preg_match_all('#<h1[\s>]#i', $h); $imgs = preg_match_all('#<img\b[^>]*>#i', $h, $im); $noalt = 0; foreach ($im[0] as $x) if (!preg_match('#\balt=["\'][^"\']+#i', $x)) $noalt++;
    $chk = [
        [t('الموقع آمن (HTTPS)'), stripos($final, 'https://') === 0],
        [t('عنوان الصفحة مناسب للبحث'), mb_strlen($title) >= 10 && mb_strlen($title) <= 70],
        [t('وصف الصفحة لجوجل موجود'), mb_strlen($desc) >= 50],
        [t('عنوان رئيسي واحد (H1)'), $h1 === 1],
        [t('ملائم للجوال'), (bool)preg_match('#name=["\']viewport#i', $h)],
        [t('صورة عند مشاركة الرابط (OG)'), (bool)preg_match('#property=["\']og:image#i', $h)],
        [t('الصور لها وصف بديل (alt)'), $imgs === 0 || $noalt / $imgs < .2],
        [t('زمن الاستجابة جيد'), $ms < 1500],
        [t('بيانات منظمة لجوجل (Schema)'), stripos($h, 'application/ld+json') !== false],
        [t('أيقونة الموقع'), (bool)preg_match('#rel=["\'][^"\']*icon#i', $h)],
    ];
    $tech = []; foreach (['WordPress' => 'wp-content', 'WooCommerce' => 'woocommerce', 'Shopify' => 'cdn.shopify', 'Salla' => 'salla', 'Zid' => 'zid.store', 'Wix' => 'wix.com', 'Squarespace' => 'squarespace', 'Webflow' => 'webflow', 'Next.js' => '__next', 'React' => 'react', 'Vue' => 'vue', 'Bootstrap' => 'bootstrap', 'Tailwind' => 'tailwind', 'Cloudflare' => 'cloudflare', 'Elementor' => 'elementor', 'HubSpot' => 'hs-scripts', 'Intercom' => 'intercom', 'Tawk.to' => 'tawk.to', 'Hotjar' => 'hotjar', 'Google Tag Manager' => 'googletagmanager.com/gtm', 'Google Analytics' => 'gtag(', 'Clarity' => 'clarity.ms'] as $n => $k) if (stripos($h, $k) !== false) $tech[] = $n;
    $ads = []; foreach (['Meta (Facebook/Instagram)' => 'connect.facebook.net', 'TikTok' => 'analytics.tiktok.com', 'Snapchat' => 'sc-static.net', 'Google Ads' => 'googleadservices', 'X (Twitter)' => 'static.ads-twitter', 'LinkedIn' => 'snap.licdn.com'] as $n => $k) if (stripos($h, $k) !== false) $ads[] = $n;
    $soc = []; foreach (['Instagram' => 'instagram.com/', 'Facebook' => 'facebook.com/', 'X' => '(?:twitter|x)\.com/', 'TikTok' => 'tiktok.com/@', 'Snapchat' => 'snapchat.com/add', 'LinkedIn' => 'linkedin.com/(?:company|in)/', 'YouTube' => 'youtube.com/', 'WhatsApp' => '(?:wa\.me|api\.whatsapp\.com)/'] as $n => $re) if (preg_match('#href=["\'][^"\']*' . $re . '#i', $h)) $soc[] = $n;
    $txt = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', (string)preg_replace('#<(script|style)\b.*?</\1>#is', '', $h))), ENT_QUOTES, 'UTF-8'))); $words = $txt === '' ? 0 : count(explode(' ', $txt));
    $links = preg_match_all('#<a\s#i', $h);
    $seo = []; try { $seo = seo50($h, $final, $ms, $title, $desc, $txt, $words, $imgs, $noalt); } catch (Throwable $e) {}
    return ['seo' => $seo, 'ms' => $ms, 'kb' => (int)round(strlen($h) / 1024), 'chk' => $chk, 'tech' => $tech, 'ads' => $ads, 'soc' => $soc, 'title' => $title, 'desc' => $desc, 'imgs' => $imgs, 'noalt' => $noalt, 'words' => $words, 'links' => $links, 'lang' => $m1('#<html[^>]+lang=["\']([^"\']+)#i')];
}

/** إعدادات الأداة المجانية (من لوحة المالك: إعدادات المنصة) */
function grow_cfg(): array
{
    return ['on' => setting('grow_on', '1') === '1', 'ai' => setting('grow_ai', '0') === '1', 'ai_daily' => max(0, (int)setting('grow_ai_daily', '200')),
        'ip' => max(1, (int)setting('grow_ip', '5')), 'apollo_daily' => max(0, (int)setting('grow_apollo_daily', '400')), 'ws' => (int)setting('grow_ws', '0')];
}

/** اتصال الذكاء الاصطناعي اللي الأداة العامة بتصرف منه: بتاع الشركة اللي المالك اختارها */
function grow_ai_conn(): ?array
{
    $wid = grow_cfg()['ws']; if (!$wid) return null;
    $list = [];
    foreach (ai_provider_keys() as $p) { $c = connections($p, $wid)[0] ?? null; if ($c && ($c['credentials']['api_key'] ?? '') !== '') { $c['provider'] = $p; $list[] = $c; } }
    usort($list, function ($a, $b) { return ai_cost_score($a) <=> ai_cost_score($b); });
    return $list[0] ?? null;
}

/** يحجز وحدة من حد يومي (تشغيل، ذكاء اصطناعي، Apollo) تحت قفل: طلبان في اللحظة نفسها لا يتجاوزان الحد */
function grow_take(string $k, int $max, array $also = []): bool
{
    $ok = false;
    day_state_edit('grow_state', function (array $st) use ($k, $max, $also, &$ok) {
        unset($st['ip']); // الصيغة القديمة: كانت تحفظ بصمة كل زائر في جدول يُحمّل مع كل طلب
        if ((int)($st[$k] ?? 0) < $max) { $ok = true; foreach (array_merge([$k], $also) as $x) $st[$x] = (int)($st[$x] ?? 0) + 1; }
        return $st;
    });
    return $ok;
}

/** إرجاع ما أُخذ من حد اليوم لطلب لم يكتمل */
function grow_give(string $k, array $also = []): void { day_state_edit('grow_state', function (array $st) use ($k, $also) { foreach (array_merge([$k], $also) as $x) $st[$x] = max(0, (int)($st[$x] ?? 0) - 1); return $st; }); }
/** طلب ذكاء اصطناعي واحد بحد يومي؛ null لو مقفول أو الحد خلص أو حصل خطأ (والأداة بترجع للنسخة المجانية) */
function grow_ai(string $sys, string $user, int $max = 900): ?array
{
    $cfg = grow_cfg(); if (!$cfg['ai']) return null;
    $c = grow_ai_conn(); if (!$c || !grow_take('ai', $cfg['ai_daily'])) return null;
    try {
        $msgs = [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $user]];
        $r = $c['provider'] === 'openrouter' ? ai_chat_openrouter($c, $msgs, $max) : ai_chat_direct($c, $msgs, $max);
        $txt = (string)($r['text'] ?? ''); if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
        $j = json_decode($txt, true); return is_array($j) ? $j : null;
    } catch (Throwable $e) { error_log('grow_ai: ' . $e->getMessage()); return null; }
}

/** إحصائيات اليوم للوحة المالك */
function grow_stats(): array
{
    $st = json_decode((string)setting('grow_state', ''), true);
    if (!is_array($st) || ($st['d'] ?? '') !== date('Ymd')) return ['runs' => 0, 'visitors' => 0, 'ai' => 0, 'apollo' => 0];
    return ['runs' => (int)($st['run'] ?? 0), 'visitors' => (int)($st['vis'] ?? 0), 'ai' => (int)($st['ai'] ?? 0), 'apollo' => (int)($st['ap'] ?? 0)];
}

/** مفتاح Apollo للأداة العامة: من الشركة التي اختارها مدير المنصة فقط. لا نستهلك حصة أي عميل آخر في خدمة الزوار */
function grow_apollo_key(): string
{
    $wid = grow_cfg()['ws']; if (!$wid) return '';
    try { foreach (connections('apollo', $wid) as $c) { $k = trim((string)($c['credentials']['api_key'] ?? '')); if ($k !== '') return $k; } } catch (Throwable $e) {}
    return '';
}

/** بحث أشخاص في Apollo (مجاني، من غير كشف) بحد يومي من لوحة المالك */
function grow_people(array $body): ?array
{
    if (!grow_cfg()['ws']) return null;
    $note = function (string $m) { if ((string)setting('grow_apollo_err', '') !== $m) save_setting('grow_apollo_err', $m); };
    $key = grow_apollo_key(); if ($key === '') { $note(t('الشركة المختارة للأداة غير مربوطة بـ Apollo.')); return null; }
    if (!grow_take('ap', grow_cfg()['apollo_daily'])) return null;
    try { $r = (array)(crm_api('/mixed_people/api_search', $body + ['person_seniorities' => crm_seniorities(), 'page' => 1], $key)['people'] ?? []); $note(''); return $r; }
    catch (Throwable $e) { error_log('grow_people: ' . $e->getMessage()); $note(t('تعذّر البحث في Apollo. راجع الربط في الشركة المختارة. التفاصيل في سجل أخطاء الخادم.')); return null; }
}
/** اسم شخص للعرض العام: الأول والحرف الأول من العائلة فقط */
function grow_mask_name(string $first, string $last): string { $l = mb_substr(trim($last), 0, 1); return trim(trim($first) . ($l !== '' && $l !== '*' ? ' ' . mb_strtoupper($l) . '.' : '')); }
/** نتيجة الفحص (رقم ووحدة) بلغة الصفحة */
function seo50_value(string $v): string { return preg_match('/^(\d+) chars$/', $v, $m) ? t('%s حرفًا', $m[1]) : $v; }
/** أسماء أول 15 فحصًا (المعروضة للزائر) بلغة الصفحة */
function seo50_name(string $n): string
{
    $m = ['HTTPS' => t('اتصال آمن (HTTPS)'), 'Title tag length' => t('طول عنوان الصفحة'), 'Meta description length' => t('طول وصف الصفحة'), 'Single H1 heading' => t('عنوان رئيسي واحد (H1)'), 'H2 subheadings' => t('عناوين فرعية (H2)'), 'H3 headings' => t('عناوين تفصيلية (H3)'), 'Mobile viewport tag' => t('ملاءمة الجوال'), 'Page language set' => t('تحديد لغة الصفحة'),
        'Text direction (dir)' => t('تحديد اتجاه النص'), 'UTF-8 encoding' => t('ترميز UTF-8'), 'Canonical URL' => t('الرابط الأساسي (Canonical)'), 'hreflang tags' => t('وسوم اللغات (hreflang)'), 'Indexable (no noindex)' => t('السماح بالظهور في البحث'), 'og:title' => t('عنوان المشاركة (og:title)'), 'og:description' => t('وصف المشاركة (og:description)')];
    return $m[$n] ?? $n;
}

/** 50 فحصًا لتحسين الظهور في محركات البحث: [العنوان، ناجح؟، التفاصيل] */
function seo50(string $h, string $u, int $ms, string $title, string $desc, string $txt, int $words, int $imgs, int $noalt): array
{
    $c = function ($re) use ($h) { return preg_match_all($re, $h); };
    $has = function ($re) use ($h) { return (bool)preg_match($re, $h); };
    $meta = function ($n) use ($h) { return preg_match('#<meta[^>]+(?:name|property)=["\']' . preg_quote($n, '#') . '["\'][^>]+content=["\']([^"\']*)#i', $h, $m) ? trim($m[1]) : ''; };
    $host = (string)parse_url($u, PHP_URL_HOST); $path = (string)parse_url($u, PHP_URL_PATH);
    $tl = mb_strlen($title); $dl = mb_strlen($desc); $kb = (int)round(strlen($h) / 1024);
    $h1 = $c('#<h1[\s>]#i'); $h2 = $c('#<h2[\s>]#i'); $h3 = $c('#<h3[\s>]#i');
    $a = preg_match_all('~<a\b[^>]*href=["\']([^"\'#]+)~i', $h, $am) ? $am[1] : []; $int = 0; $ext = 0;
    foreach ($a as $l) { $lh = parse_url($l, PHP_URL_HOST); if (!$lh || stripos($lh, preg_replace('/^www\./', '', $host)) !== false) $int++; else $ext++; }
    $scripts = $c('#<script\b[^>]*\bsrc=#i'); $css = $c('#<link[^>]+stylesheet#i'); $inl = $c('#<script\b(?![^>]*\bsrc=)#i');
    $lazy = $c('#<img\b[^>]*loading=["\']lazy#i'); $wh = $c('#<img\b[^>]*\bwidth=#i'); $modern = $c('#\.(webp|avif)\b#i');
    $ratio = $kb > 0 ? round(strlen($txt) / max(1, strlen($h)) * 100) : 0;
    $r = [
      ['HTTPS', stripos($u, 'https://') === 0, $u],
      ['Title tag length', $tl >= 10 && $tl <= 65, sprintf('%s chars', $tl)],
      ['Meta description length', $dl >= 70 && $dl <= 165, sprintf('%s chars', $dl)],
      ['Single H1 heading', $h1 === 1, (string)$h1],
      ['H2 subheadings', $h2 > 0, (string)$h2],
      ['H3 headings', $h3 > 0, (string)$h3],
      ['Mobile viewport tag', $has('#name=["\']viewport#i'), ''],
      ['Page language set', $has('#<html[^>]+lang=#i'), ''],
      ['Text direction (dir)', $has('#<html[^>]+dir=#i'), ''],
      ['UTF-8 encoding', $has('#charset=["\']?utf-8#i'), ''],
      ['Canonical URL', $has('#rel=["\']canonical#i'), ''],
      ['hreflang tags', $has('#hreflang=#i'), ''],
      ['Indexable (no noindex)', !$has('#name=["\']robots["\'][^>]+noindex#i'), ''],
      ['og:title', $meta('og:title') !== '', ''],
      ['og:description', $meta('og:description') !== '', ''],
      ['og:image', $meta('og:image') !== '', ''],
      ['og:url', $meta('og:url') !== '', ''],
      ['og:type', $meta('og:type') !== '', ''],
      ['og:site_name', $meta('og:site_name') !== '', ''],
      ['twitter:card', $meta('twitter:card') !== '', ''],
      ['twitter:image', $meta('twitter:image') !== '', ''],
      ['Structured data (Schema)', stripos($h, 'application/ld+json') !== false, ''],
      ['Organization schema', (bool)preg_match('#"@type"\s*:\s*"(Organization|LocalBusiness|Corporation)#i', $h), ''],
      ['WebSite schema', stripos($h, '"WebSite"') !== false, ''],
      ['Breadcrumb schema', stripos($h, 'BreadcrumbList') !== false, ''],
      ['Favicon', $has('#rel=["\'][^"\']*icon#i'), ''],
      ['Apple touch icon', $has('#apple-touch-icon#i'), ''],
      ['Web app manifest', $has('#rel=["\']manifest#i'), ''],
      ['Theme color', $meta('theme-color') !== '', ''],
      ['Response time', $ms < 1200, $ms . ' ms'],
      ['Page weight', $kb < 300, $kb . ' KB'],
      ['JavaScript files', $scripts <= 15, (string)$scripts],
      ['CSS files', $css <= 6, (string)$css],
      ['Inline scripts', $inl <= 12, (string)$inl],
      ['Image alt text', $imgs === 0 || $noalt / max(1, $imgs) < .2, sprintf('%s of %s missing', $noalt, $imgs)],
      ['Lazy-loaded images', $imgs === 0 || $lazy > 0, (string)$lazy],
      ['Image dimensions set', $imgs === 0 || $wh / max(1, $imgs) > .5, ''],
      ['Modern image formats', $modern > 0, ''],
      ['Content length', $words >= 300, sprintf('%s words', $words)],
      ['Text to code ratio', $ratio >= 10, $ratio . '%'],
      ['Internal links', $int >= 5, (string)$int],
      ['External links', $ext > 0, (string)$ext],
      ['Short URL', strlen($path) <= 60, ''],
      ['No underscores in URL', strpos($u, '_') === false, ''],
      ['Visible email or phone', $has('#(mailto:|tel:)#i'), ''],
      ['Analytics installed', $has('#(gtag\(|googletagmanager|clarity\.ms|plausible)#i'), ''],
      ['Preloaded resources', $has('#rel=["\']preload#i'), ''],
      ['Preconnect hints', $has('#rel=["\']preconnect#i'), ''],
      ['Few iframes', $c('#<iframe#i') <= 3, (string)$c('#<iframe#i')],
      ['No deprecated tags', !$has('#<(font|center|marquee)\b#i'), ''],
    ];
    return $r;
}

/** كل الدول: الكود ← الاسم الإنجليزي (الاسم العربي بيتعرض من المتصفح) */
function grow_countries(): array { return ['SA'=>'Saudi Arabia','AE'=>'United Arab Emirates','QA'=>'Qatar','KW'=>'Kuwait','BH'=>'Bahrain','OM'=>'Oman','EG'=>'Egypt','JO'=>'Jordan','LB'=>'Lebanon','IQ'=>'Iraq','SY'=>'Syria','PS'=>'Palestine','YE'=>'Yemen','LY'=>'Libya','TN'=>'Tunisia','DZ'=>'Algeria','MA'=>'Morocco','SD'=>'Sudan','MR'=>'Mauritania','SO'=>'Somalia','DJ'=>'Djibouti','KM'=>'Comoros','TR'=>'Turkey','IR'=>'Iran','PK'=>'Pakistan','IN'=>'India','BD'=>'Bangladesh','LK'=>'Sri Lanka','NP'=>'Nepal','AF'=>'Afghanistan','MY'=>'Malaysia','ID'=>'Indonesia','SG'=>'Singapore','TH'=>'Thailand','VN'=>'Vietnam','PH'=>'Philippines','CN'=>'China','HK'=>'Hong Kong','TW'=>'Taiwan','JP'=>'Japan','KR'=>'South Korea','KZ'=>'Kazakhstan','UZ'=>'Uzbekistan','AZ'=>'Azerbaijan','GE'=>'Georgia','AM'=>'Armenia','GB'=>'United Kingdom','IE'=>'Ireland','FR'=>'France','DE'=>'Germany','NL'=>'Netherlands','BE'=>'Belgium','LU'=>'Luxembourg','CH'=>'Switzerland','AT'=>'Austria','IT'=>'Italy','ES'=>'Spain','PT'=>'Portugal','GR'=>'Greece','CY'=>'Cyprus','MT'=>'Malta','SE'=>'Sweden','NO'=>'Norway','DK'=>'Denmark','FI'=>'Finland','IS'=>'Iceland','PL'=>'Poland','CZ'=>'Czechia','SK'=>'Slovakia','HU'=>'Hungary','RO'=>'Romania','BG'=>'Bulgaria','RS'=>'Serbia','HR'=>'Croatia','SI'=>'Slovenia','BA'=>'Bosnia and Herzegovina','AL'=>'Albania','MK'=>'North Macedonia','ME'=>'Montenegro','UA'=>'Ukraine','BY'=>'Belarus','MD'=>'Moldova','LT'=>'Lithuania','LV'=>'Latvia','EE'=>'Estonia','RU'=>'Russia','US'=>'United States','CA'=>'Canada','MX'=>'Mexico','GT'=>'Guatemala','CR'=>'Costa Rica','PA'=>'Panama','CU'=>'Cuba','DO'=>'Dominican Republic','JM'=>'Jamaica','PR'=>'Puerto Rico','CO'=>'Colombia','VE'=>'Venezuela','EC'=>'Ecuador','PE'=>'Peru','BO'=>'Bolivia','CL'=>'Chile','AR'=>'Argentina','UY'=>'Uruguay','PY'=>'Paraguay','BR'=>'Brazil','NG'=>'Nigeria','GH'=>'Ghana','CI'=>'Cote d\'Ivoire','SN'=>'Senegal','CM'=>'Cameroon','KE'=>'Kenya','ET'=>'Ethiopia','TZ'=>'Tanzania','UG'=>'Uganda','RW'=>'Rwanda','ZA'=>'South Africa','ZW'=>'Zimbabwe','ZM'=>'Zambia','AO'=>'Angola','MZ'=>'Mozambique','BW'=>'Botswana','NA'=>'Namibia','MU'=>'Mauritius','MG'=>'Madagascar','CD'=>'Democratic Republic of the Congo','AU'=>'Australia','NZ'=>'New Zealand']; }

/** لغات التقرير */
function grow_langs(): array { return ['ar' => ['العربية', 'Modern Standard Arabic (فصحى)'], 'en' => ['English', 'English'], 'fr' => ['Français', 'French']]; }

/** اختيار الدولة: قائمة المتصفح الأصلية (بحث بالكتابة، ولوحة مفاتيح، وقارئ شاشة) دون أي طلب إلى مواقع خارجية */
function grow_country_picker(string $sel = 'SA', string $theme = 'light', string $ph = ''): string
{
    $all = grow_countries(); if (!isset($all[$sel])) $sel = 'SA'; $ar = lang() === 'ar'; $known = countries();
    $name = function (string $k) use ($all, $ar, $known) { if (!$ar) return $all[$k]; if (class_exists('Locale') && ($n = Locale::getDisplayRegion('-' . $k, 'ar')) && $n !== $k) return $n; return (string)($known[$k]['ar'] ?? $all[$k]); };
    $l = []; foreach ($all as $k => $v) $l[$k] = $name($k);
    if ($ar && class_exists('Collator')) { $c = new Collator('ar'); uasort($l, function ($a, $b) use ($c) { return $c->compare($a, $b); }); } else asort($l);
    $o = ''; foreach ($l as $k => $v) $o .= '<option value="' . $k . '"' . ($k === $sel ? ' selected' : '') . '>' . e($v) . '</option>';
    return '<select name="c" class="gcp gcp-' . $theme . '" aria-label="' . e(t('السوق المستهدف')) . '">' . $o . '</select>';
}

function grow_picker_css(): string
{
    return '<style>.gcp{width:100%;margin-top:.375rem;min-width:11rem;height:46px;border-radius:12px;padding:0 .8rem;background:rgb(var(--surface));color:rgb(var(--ink-900));border:1px solid rgb(var(--ink-300));font-weight:600}.gcp:focus-visible{outline:2px solid rgb(var(--brand-600));outline-offset:2px}</style>';
}
