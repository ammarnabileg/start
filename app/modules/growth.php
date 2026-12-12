<?php
/** تحليل إضافي من الصفحة الرئيسية نفسها: سيو، سرعة، تقنيات، سوشيال، بكسلات إعلانات */
function anl_extra(string $u): array
{
    $t0 = microtime(true);
    $r = safe_fetch($u, ['max' => 2500000, 'accept' => '~html~i', 'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36']);
    if (!empty($r['err'])) return [];
    $ms = (int)round((microtime(true) - $t0) * 1000); $h = (string)$r['body']; $final = (string)($r['url'] ?? $u);
    $m1 = function ($re) use ($h) { return preg_match($re, $h, $m) ? trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8')) : ''; };
    $title = $m1('#<title[^>]*>(.*?)</title>#is'); $desc = $m1('#<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)#i');
    $h1 = preg_match_all('#<h1[\s>]#i', $h); $imgs = preg_match_all('#<img\b[^>]*>#i', $h, $im); $noalt = 0; foreach ($im[0] as $x) if (!preg_match('#\balt=["\'][^"\']+#i', $x)) $noalt++;
    $chk = [
        [t('الموقع آمن (HTTPS)'), stripos($final, 'https://') === 0],
        [t('عنوان الصفحة مناسب للبحث'), mb_strlen($title) >= 10 && mb_strlen($title) <= 70],
        [t('وصف الصفحة لجوجل موجود'), mb_strlen($desc) >= 50],
        [t('عنوان رئيسي واحد (H1)'), $h1 === 1],
        [t('مناسب للموبايل'), (bool)preg_match('#name=["\']viewport#i', $h)],
        [t('شكل الرابط لما يتشارك (OG)'), (bool)preg_match('#property=["\']og:image#i', $h)],
        [t('الصور عليها وصف (alt)'), $imgs > 0 && $noalt / max(1, $imgs) < .2],
        [t('سرعة التحميل كويسة'), $ms < 1500],
        [t('بيانات منظمة لجوجل (Schema)'), stripos($h, 'application/ld+json') !== false],
        [t('أيقونة الموقع'), (bool)preg_match('#rel=["\'][^"\']*icon#i', $h)],
    ];
    $tech = []; foreach (['WordPress' => 'wp-content', 'WooCommerce' => 'woocommerce', 'Shopify' => 'cdn.shopify', 'Salla' => 'salla', 'Zid' => 'zid.store', 'Wix' => 'wix.com', 'Squarespace' => 'squarespace', 'Webflow' => 'webflow', 'Next.js' => '__next', 'React' => 'react', 'Vue' => 'vue', 'Bootstrap' => 'bootstrap', 'Tailwind' => 'tailwind', 'Cloudflare' => 'cloudflare', 'Elementor' => 'elementor', 'HubSpot' => 'hs-scripts', 'Intercom' => 'intercom', 'Tawk.to' => 'tawk.to', 'Hotjar' => 'hotjar', 'Google Tag Manager' => 'googletagmanager.com/gtm', 'Google Analytics' => 'gtag(', 'Clarity' => 'clarity.ms'] as $n => $k) if (stripos($h, $k) !== false) $tech[] = $n;
    $ads = []; foreach (['Meta (Facebook/Instagram)' => 'connect.facebook.net', 'TikTok' => 'analytics.tiktok.com', 'Snapchat' => 'sc-static.net', 'Google Ads' => 'googleadservices', 'X (Twitter)' => 'static.ads-twitter', 'LinkedIn' => 'snap.licdn.com'] as $n => $k) if (stripos($h, $k) !== false) $ads[] = $n;
    $soc = []; foreach (['Instagram' => 'instagram.com/', 'Facebook' => 'facebook.com/', 'X' => '(?:twitter|x)\.com/', 'TikTok' => 'tiktok.com/@', 'Snapchat' => 'snapchat.com/add', 'LinkedIn' => 'linkedin.com/(?:company|in)/', 'YouTube' => 'youtube.com/', 'WhatsApp' => '(?:wa\.me|api\.whatsapp\.com)/'] as $n => $re) if (preg_match('#href=["\'][^"\']*' . $re . '#i', $h)) $soc[] = $n;
    $txt = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('#<(script|style)\b.*?</\1>#is', '', $h)), ENT_QUOTES, 'UTF-8'))); $words = $txt === '' ? 0 : count(explode(' ', $txt));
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

/** طلب ذكاء اصطناعي واحد بحد يومي؛ null لو مقفول أو الحد خلص أو حصل خطأ (والأداة بترجع للنسخة المجانية) */
function grow_ai(string $sys, string $user, int $max = 900): ?array
{
    $cfg = grow_cfg(); if (!$cfg['ai']) return null;
    $st = json_decode((string)setting('grow_state', ''), true); if (!is_array($st) || ($st['d'] ?? '') !== date('Ymd')) $st = ['d' => date('Ymd'), 'ip' => [], 'ap' => 0, 'ai' => 0];
    if ((int)($st['ai'] ?? 0) >= $cfg['ai_daily']) return null;
    $c = grow_ai_conn(); if (!$c) return null;
    $st['ai'] = (int)($st['ai'] ?? 0) + 1; save_setting('grow_state', json_encode($st));
    try {
        $msgs = [['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $user]];
        $r = $c['provider'] === 'openrouter' ? ai_chat_openrouter($c, $msgs, $max) : ai_chat_direct($c, $msgs, $max);
        $txt = (string)($r['text'] ?? ''); if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
        $j = json_decode($txt, true); return is_array($j) ? $j : null;
    } catch (Throwable $e) { return null; }
}

/** إحصائيات اليوم للوحة المالك */
function grow_stats(): array
{
    $st = json_decode((string)setting('grow_state', ''), true);
    if (!is_array($st) || ($st['d'] ?? '') !== date('Ymd')) return ['runs' => 0, 'visitors' => 0, 'ai' => 0, 'apollo' => 0];
    return ['runs' => array_sum((array)($st['ip'] ?? [])), 'visitors' => count((array)($st['ip'] ?? [])), 'ai' => (int)($st['ai'] ?? 0), 'apollo' => (int)($st['ap'] ?? 0)];
}

/** مفتاح Apollo بتاع المنصة (أول شركة ربطته) */
function grow_apollo_key(): string
{
    // أي شركة نشطة عندها اتصال Apollo شغّال (مش أول صف بس: ممكن يكون متوقف أو شركته مقفولة)
    try {
        $pref = (int)setting('grow_ws', '0');
        $ids = db()->query("SELECT DISTINCT workspace_id FROM connectors WHERE provider = 'apollo' ORDER BY workspace_id")->fetchAll(PDO::FETCH_COLUMN);
        if ($pref) array_unshift($ids, $pref);
        foreach (array_unique(array_map('intval', $ids)) as $wid) foreach (connections('apollo', $wid) as $c) { $k = trim((string)($c['credentials']['api_key'] ?? '')); if ($k !== '') return $k; }
    } catch (Throwable $e) {}
    return '';
}

/** بحث أشخاص في Apollo (مجاني، من غير كشف) بحد يومي من لوحة المالك */
function grow_people(array $body): ?array
{
    $st = json_decode((string)setting('grow_state', ''), true); if (!is_array($st) || ($st['d'] ?? '') !== date('Ymd')) $st = ['d' => date('Ymd'), 'ip' => [], 'ap' => 0, 'ai' => 0];
    if ((int)($st['ap'] ?? 0) >= grow_cfg()['apollo_daily']) return null;
    $key = grow_apollo_key(); if ($key === '') { save_setting('grow_apollo_err', date('H:i') . ' ' . t('مفيش مفتاح Apollo شغّال في أي شركة.')); return null; }
    $st['ap'] = (int)($st['ap'] ?? 0) + 1; save_setting('grow_state', json_encode($st));
    try { $r = (array)(crm_api('/mixed_people/api_search', $body + ['person_seniorities' => crm_seniorities(), 'page' => 1], $key)['people'] ?? []); save_setting('grow_apollo_err', ''); return $r; }
    catch (Throwable $e) { save_setting('grow_apollo_err', date('H:i') . ' ' . mb_substr($e->getMessage(), 0, 200)); return null; }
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
    $a = preg_match_all('#<a\b[^>]*href=["\']([^"\'#]+)#i', $h, $am) ? $am[1] : []; $int = 0; $ext = 0;
    foreach ($a as $l) { $lh = parse_url($l, PHP_URL_HOST); if (!$lh || stripos($lh, preg_replace('/^www\./', '', $host)) !== false) $int++; else $ext++; }
    $scripts = $c('#<script\b[^>]*\bsrc=#i'); $css = $c('#<link[^>]+stylesheet#i'); $inl = $c('#<script\b(?![^>]*\bsrc=)#i');
    $lazy = $c('#<img\b[^>]*loading=["\']lazy#i'); $wh = $c('#<img\b[^>]*\bwidth=#i'); $modern = $c('#\.(webp|avif)\b#i');
    $ratio = $kb > 0 ? round(strlen($txt) / max(1, strlen($h)) * 100) : 0;
    $r = [
      ['HTTPS', stripos($u, 'https://') === 0, $u],
      [t('طول عنوان الصفحة'), $tl >= 10 && $tl <= 65, t('%s حرفًا', $tl)],
      [t('طول وصف الصفحة'), $dl >= 70 && $dl <= 165, t('%s حرفًا', $dl)],
      [t('عنوان رئيسي H1 واحد'), $h1 === 1, (string)$h1],
      [t('عناوين فرعية H2'), $h2 > 0, (string)$h2],
      [t('عناوين H3'), $h3 > 0, (string)$h3],
      [t('وسم viewport للجوال'), $has('#name=["\']viewport#i'), ''],
      [t('لغة الصفحة محددة'), $has('#<html[^>]+lang=#i'), ''],
      [t('اتجاه الصفحة (dir)'), $has('#<html[^>]+dir=#i'), ''],
      [t('ترميز UTF-8'), $has('#charset=["\']?utf-8#i'), ''],
      [t('رابط أساسي canonical'), $has('#rel=["\']canonical#i'), ''],
      [t('وسم hreflang للغات'), $has('#hreflang=#i'), ''],
      [t('غير محجوب عن الفهرسة'), !$has('#name=["\']robots["\'][^>]+noindex#i'), ''],
      ['og:title', $meta('og:title') !== '', ''],
      ['og:description', $meta('og:description') !== '', ''],
      ['og:image', $meta('og:image') !== '', ''],
      ['og:url', $meta('og:url') !== '', ''],
      ['og:type', $meta('og:type') !== '', ''],
      ['og:site_name', $meta('og:site_name') !== '', ''],
      ['twitter:card', $meta('twitter:card') !== '', ''],
      ['twitter:image', $meta('twitter:image') !== '', ''],
      [t('بيانات منظمة Schema'), stripos($h, 'application/ld+json') !== false, ''],
      [t('Schema للمؤسسة'), (bool)preg_match('#"@type"\s*:\s*"(Organization|LocalBusiness|Corporation)#i', $h), ''],
      [t('Schema للموقع وبحثه'), stripos($h, '"WebSite"') !== false, ''],
      [t('Schema لمسار التنقل'), stripos($h, 'BreadcrumbList') !== false, ''],
      [t('أيقونة الموقع'), $has('#rel=["\'][^"\']*icon#i'), ''],
      [t('أيقونة أجهزة Apple'), $has('#apple-touch-icon#i'), ''],
      [t('ملف manifest'), $has('#rel=["\']manifest#i'), ''],
      [t('لون السمة theme-color'), $meta('theme-color') !== '', ''],
      [t('زمن الاستجابة'), $ms < 1200, $ms . ' ms'],
      [t('حجم الصفحة'), $kb < 300, $kb . ' KB'],
      [t('عدد ملفات JavaScript'), $scripts <= 15, (string)$scripts],
      [t('عدد ملفات CSS'), $css <= 6, (string)$css],
      [t('سكربتات مضمنة'), $inl <= 12, (string)$inl],
      [t('الصور عليها نص بديل'), $imgs === 0 || $noalt / max(1, $imgs) < .2, t('%s من %s بلا وصف', $noalt, $imgs)],
      [t('تحميل كسول للصور'), $imgs === 0 || $lazy > 0, (string)$lazy],
      [t('أبعاد الصور محددة'), $imgs === 0 || $wh / max(1, $imgs) > .5, ''],
      [t('صيغ صور حديثة WebP/AVIF'), $modern > 0, ''],
      [t('حجم المحتوى النصي'), $words >= 300, t('%s كلمة', $words)],
      [t('نسبة النص إلى الكود'), $ratio >= 10, $ratio . '%'],
      [t('روابط داخلية'), $int >= 5, (string)$int],
      [t('روابط خارجية'), $ext > 0, (string)$ext],
      [t('رابط الصفحة قصير'), strlen($path) <= 60, ''],
      [t('رابط بلا شرطة سفلية'), strpos($u, '_') === false, ''],
      [t('بريد أو هاتف ظاهر'), $has('#(mailto:|tel:)#i'), ''],
      [t('أداة تحليلات مثبتة'), $has('#(gtag\(|googletagmanager|clarity\.ms|plausible)#i'), ''],
      [t('خطوط مُحمّلة مسبقًا'), $has('#rel=["\']preload#i'), ''],
      [t('اتصال مسبق preconnect'), $has('#rel=["\']preconnect#i'), ''],
      [t('لا إطارات iframe كثيرة'), $c('#<iframe#i') <= 3, (string)$c('#<iframe#i')],
      [t('لا استخدام لوسوم قديمة'), !$has('#<(font|center|marquee)\b#i'), ''],
    ];
    return $r;
}
