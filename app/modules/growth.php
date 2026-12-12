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
    return ['ms' => $ms, 'kb' => (int)round(strlen($h) / 1024), 'chk' => $chk, 'tech' => $tech, 'ads' => $ads, 'soc' => $soc, 'title' => $title, 'desc' => $desc, 'imgs' => $imgs, 'noalt' => $noalt, 'words' => $words, 'links' => $links, 'lang' => $m1('#<html[^>]+lang=["\']([^"\']+)#i')];
}
