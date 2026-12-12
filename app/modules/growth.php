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
