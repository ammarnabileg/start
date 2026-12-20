<?php
/**
 * الإعلانات المدفوعة: حسابات الإعلانات، الحملات، الجماهير، وفورمات الـ Leads.
 * كل الدوال بتاخد Zernio $z وبتنادي $z->request مباشرة.
 * أي حاجة ممكن تصرف فلوس (تشغيل حملة، رفع ميزانية، إنشاء حملة شغالة) لازم تكون لصاحب الشركة بس + تأكيد.
 */

/* ---------- المنصات ---------- */

/** منصات الحسابات (في /v1/accounts) اللي ممكن يبقى ليها حسابات إعلانات */
function ads_connection_platforms(): array
{
    return ['facebook', 'instagram', 'metaads', 'linkedin', 'linkedinads', 'tiktok', 'tiktokads', 'twitter', 'xads',
        'pinterest', 'pinterestads', 'googleads', 'redditads', 'microsoftads'];
}

/** منصات الربط اللي بيقبلها GET /v1/connect/{platform}/ads */
function ads_connect_platforms(): array
{
    return ['facebook' => 'Meta (Facebook / Instagram)', 'googleads' => 'Google Ads', 'tiktok' => 'TikTok', 'linkedin' => 'LinkedIn',
        'pinterest' => 'Pinterest', 'twitter' => 'X', 'redditads' => 'Reddit', 'microsoftads' => 'Microsoft Ads'];
}

/** المنصات اللي بترجع في الحملات (فلتر platform) */
function ads_campaign_platforms(): array
{
    return ['facebook', 'instagram', 'google', 'tiktok', 'linkedin', 'pinterest', 'twitter', 'reddit', 'microsoft'];
}

function ads_platform_label(string $p): string
{
    $map = ['metaads' => 'Meta Ads', 'linkedinads' => 'LinkedIn Ads', 'tiktokads' => 'TikTok Ads', 'xads' => 'X Ads',
        'pinterestads' => 'Pinterest Ads', 'googleads' => 'Google Ads', 'google' => 'Google Ads', 'redditads' => 'Reddit Ads',
        'reddit' => 'Reddit', 'microsoftads' => 'Microsoft Ads', 'microsoft' => 'Microsoft Ads', 'openai' => 'ChatGPT Ads'];
    return $map[$p] ?? platform_label($p);
}

/** هل الحساب ده من عيلة Meta (فيسبوك/انستجرام/Meta Ads)؟ */
function ads_is_meta(string $platform): bool
{
    return in_array($platform, ['facebook', 'instagram', 'metaads'], true);
}

/* ---------- الحسابات ---------- */

/** الحسابات المربوطة اللي ممكن تعمل إعلانات (فيسبوك، لينكدإن، Google Ads ...) */
function ads_connections(Zernio $z): array
{
    $r = $z->request('GET', '/v1/accounts', ['profileId' => zernio_profile()]);
    $out = [];
    foreach ($r['accounts'] ?? [] as $a) {
        if (in_array($a['platform'] ?? '', ads_connection_platforms(), true) && ($a['enabled'] ?? true) !== false) {
            $out[] = $a;
        }
    }
    return $out;
}

/** حسابات الإعلانات اللي حساب مربوط يقدر يديرها (متخزنة في الجلسة 10 دقايق عشان السرعة) */
function ads_ad_accounts(Zernio $z, string $accountId, bool $fresh = false): array
{
    $key = 'ads_acc_' . $accountId;
    $c = $_SESSION[$key] ?? null;
    if (!$fresh && is_array($c) && ($c['t'] ?? 0) > time() - 600) {
        return $c['d'];
    }
    $r = $z->request('GET', '/v1/ads/accounts', ['accountId' => $accountId]);
    $list = $r['accounts'] ?? [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION[$key] = ['t' => time(), 'd' => $list];
    }
    return $list;
}

/** هل حساب الإعلانات شغال؟ (Meta: accountStatus=1، لينكدإن: ACTIVE) */
function ads_account_usable(array $a): bool
{
    if (array_key_exists('selectable', $a)) {
        return (bool)$a['selectable'];
    }
    if (isset($a['accountStatus'])) {
        return (int)$a['accountStatus'] === 1;
    }
    if (isset($a['status'])) {
        return strtoupper((string)$a['status']) === 'ACTIVE';
    }
    return true;
}

/** كل حسابات الإعلانات الشغالة (مع الحساب المربوط بتاعها) - للاختيار في الفورمات */
function ads_usable_accounts(Zernio $z, array $connections, bool $metaOnly = false): array
{
    $out = [];
    foreach ($connections as $c) {
        if ($metaOnly && !ads_is_meta($c['platform'] ?? '')) continue;
        try {
            foreach (ads_ad_accounts($z, $c['_id']) as $a) {
                if (ads_account_usable($a)) {
                    $out[] = ['conn' => $c, 'acc' => $a];
                }
            }
        } catch (ZernioException $e) {
            // حساب مش متاح له إعلانات: نتجاهله هنا
        }
    }
    return $out;
}

/** رابط ربط حساب إعلانات (Zernio بيرجع authUrl) */
function ads_connect_url(Zernio $z, string $platform, string $redirect, string $accountId = ''): array
{
    $q = ['profileId' => current_profile_id($z), 'redirect_url' => $redirect];
    if ($accountId !== '') $q['accountId'] = $accountId; // لازم لو فيه أكتر من حساب من نفس المنصة
    return $z->request('GET', '/v1/connect/' . rawurlencode($platform) . '/ads', $q);
}

/* ---------- الحملات ---------- */

/** فترات جاهزة للتاريخ → [from, to] بصيغة Y-m-d */
function ads_date_presets(): array
{
    return ['7' => t('آخر 7 أيام'), '30' => t('آخر 30 يوم'), '90' => t('آخر 90 يوم'), 'month' => t('الشهر ده'), 'last_month' => t('الشهر اللي فات')];
}

function ads_date_range(string $preset): array
{
    $tz = new DateTimeZone(site_timezone());
    $today = new DateTime('now', $tz);
    switch ($preset) {
        case 'month':
            return [$today->format('Y-m-01'), $today->format('Y-m-d')];
        case 'last_month':
            $f = (clone $today)->modify('first day of last month');
            $l = (clone $today)->modify('last day of last month');
            return [$f->format('Y-m-d'), $l->format('Y-m-d')];
        default:
            $days = in_array($preset, ['7', '30', '90'], true) ? (int)$preset : 30;
            $f = (clone $today)->modify('-' . ($days - 1) . ' days');
            return [$f->format('Y-m-d'), $today->format('Y-m-d')];
    }
}

function ads_campaigns(Zernio $z, array $filters): array
{
    return $z->request('GET', '/v1/ads/campaigns', $filters + ['profileId' => zernio_profile()]);
}

/** حملة واحدة بمجموعاتها وإعلاناتها، ومعاها أرقام يوم بيوم */
function ads_campaign_tree(Zernio $z, string $campaignId, string $from, string $to, ?string $platform = null): ?array
{
    $r = $z->request('GET', '/v1/ads/tree', [
        'campaignId' => $campaignId, 'platform' => $platform, 'fromDate' => $from, 'toDate' => $to,
        'timeIncrement' => 1, 'dailyLevel' => 'campaign', 'limit' => 1, 'profileId' => zernio_profile(),
    ]);
    foreach ($r['campaigns'] ?? [] as $c) {
        if ((string)($c['platformCampaignId'] ?? '') === $campaignId) {
            return $c;
        }
    }
    return $r['campaigns'][0] ?? null;
}

function ads_set_campaign_status(Zernio $z, string $campaignId, string $platform, string $status): array
{
    return $z->request('PUT', '/v1/ads/campaigns/' . rawurlencode($campaignId) . '/status', [], ['status' => $status, 'platform' => $platform]);
}

function ads_set_adset_status(Zernio $z, string $adSetId, string $platform, string $status): array
{
    return $z->request('PUT', '/v1/ads/ad-sets/' . rawurlencode($adSetId) . '/status', [], ['status' => $status, 'platform' => $platform]);
}

function ads_set_ad_status(Zernio $z, string $adId, string $status): array
{
    return $z->request('PUT', '/v1/ads/' . rawurlencode($adId) . '/status', [], ['status' => $status]);
}

function ads_update_campaign_budget(Zernio $z, string $campaignId, string $platform, float $amount, string $type): array
{
    return $z->request('PUT', '/v1/ads/campaigns/' . rawurlencode($campaignId), [], ['platform' => $platform, 'budget' => ['amount' => $amount, 'type' => $type]]);
}

function ads_update_adset_budget(Zernio $z, string $adSetId, string $platform, float $amount, string $type): array
{
    return $z->request('PUT', '/v1/ads/ad-sets/' . rawurlencode($adSetId), [], ['platform' => $platform, 'budget' => ['amount' => $amount, 'type' => $type]]);
}

/* ---------- إنشاء ---------- */

function ads_boost(Zernio $z, array $payload): array
{
    return $z->request('POST', '/v1/ads/boost', [], $payload);
}

function ads_create(Zernio $z, array $payload): array
{
    return $z->request('POST', '/v1/ads/create', [], $payload);
}

/** بحث في خيارات الاستهداف (اهتمامات، أماكن) */
function ads_targeting_search(Zernio $z, string $accountId, string $q, string $dimension = 'interest', ?string $adAccountId = null): array
{
    $query = ['accountId' => $accountId, 'q' => $q, 'dimension' => $dimension, 'adAccountId' => $adAccountId, 'limit' => 15];
    if ($dimension === 'geo') {
        $query['geoType'] = 'all';
    }
    return $z->request('GET', '/v1/ads/targeting/search', $query)['results'] ?? [];
}

/* ---------- الجماهير ---------- */

/* ---------- البيكسل (Tracking tags): Meta Pixel، TikTok Pixel، LinkedIn Insight Tag، Google tag... ----------
 * Zernio: GET/POST /v1/accounts/{accountId}/tracking-tags (accountId = اتصال الإعلانات). مفيش حذف لأي بيكسل على أي منصة. */
function ads_pixels(Zernio $z, string $accountId, string $adAccountId): array
{
    $r = $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/tracking-tags', ['adAccountId' => $adAccountId]);
    return array_values((array)($r['tags'] ?? $r['trackingTags'] ?? $r['data'] ?? []));
}

function ads_pixel(Zernio $z, string $accountId, string $tagId, string $adAccountId): array
{
    $r = $z->request('GET', '/v1/accounts/' . rawurlencode($accountId) . '/tracking-tags/' . rawurlencode($tagId), ['adAccountId' => $adAccountId]);
    return (array)($r['tag'] ?? $r);
}

function ads_pixel_create(Zernio $z, string $accountId, string $adAccountId, string $name): array
{
    $r = $z->request('POST', '/v1/accounts/' . rawurlencode($accountId) . '/tracking-tags', [], ['adAccountId' => $adAccountId, 'name' => $name]);
    return (array)($r['tag'] ?? $r);
}

function ads_audiences(Zernio $z, string $accountId, string $adAccountId): array
{
    return $z->request('GET', '/v1/ads/audiences', ['accountId' => $accountId, 'adAccountId' => $adAccountId])['audiences'] ?? [];
}

function ads_create_audience(Zernio $z, array $payload): array
{
    return $z->request('POST', '/v1/ads/audiences', [], $payload);
}

function ads_delete_audience(Zernio $z, string $id): void
{
    $z->request('DELETE', '/v1/ads/audiences/' . rawurlencode($id));
}

/* ---------- Lead Gen ---------- */

function ads_lead_forms(Zernio $z, string $accountId, ?string $adAccountId = null): array
{
    return $z->request('GET', '/v1/ads/lead-forms', ['accountId' => $accountId, 'adAccountId' => $adAccountId, 'limit' => 100]);
}

function ads_leads(Zernio $z, array $filters): array
{
    return $z->request('GET', '/v1/ads/leads', $filters);
}

/* ---------- عرض ---------- */

function ads_money($v, ?string $cur = null): string
{
    $n = (float)$v;
    $s = number_format($n, $n >= 1000 ? 0 : 2);
    return $cur ? $s . ' ' . $cur : $s;
}

function ads_num($v): string
{
    return number_format((float)$v);
}

/** شارة حالة الحملة/الإعلان */
function ads_status_badge(string $s): string
{
    // شارات الحالة الموحّدة (ds.css .st-*): أخضر=شغّال · كهرماني=متوقف · أزرق=مراجعة · أحمر=مشكلة · رمادي=منتهية
    $map = [
        'active' => [t('شغالة'), 'st-active'],
        'paused' => [t('متوقفة'), 'st-pending'],
        'pending_review' => [t('تحت المراجعة'), 'st-done'],
        'rejected' => [t('مرفوضة'), 'st-failed'],
        'completed' => [t('خلصت'), 'st-muted'],
        'cancelled' => [t('ملغية'), 'st-muted'],
        'error' => [t('فيها مشكلة'), 'st-failed'],
    ];
    $m = $map[strtolower($s)] ?? [$s ?: '-', 'st-muted'];
    return '<span class="st ' . $m[1] . '">' . e($m[0]) . '</span>';
}

/** "النتايج": التحويلات لو موجودة، وإلا التفاعل */
function ads_results(array $m): float
{
    return (float)($m['conversions'] ?? 0) ?: (float)($m['engagement'] ?? 0);
}

/** نص الميزانية */
function ads_budget_text(?array $b, ?string $cur = null): string
{
    if (!$b || !isset($b['amount'])) {
        return '-';
    }
    return ($b['type'] ?? 'daily') === 'lifetime'
        ? t('%s إجمالي', ads_money($b['amount'], $cur))
        : t('%s يومياً', ads_money($b['amount'], $cur));
}

/** صندوق "مفيش حساب إعلانات" مع زرار الربط لصاحب الشركة */
function ads_empty_state(): void
{
    ?>
    <div class="adx-empty">
      <div class="adx-hd">
        <span class="adx-ic"><?= ui_icon('megaphone', 'w-7 h-7') ?></span>
        <div>
          <h2><?= e(t('اربط حساب إعلاناتك وابدأ أول حملة')) ?></h2>
          <p><?= e(t('اختر المنصة، فتُفتح صفحتها للموافقة، ثم تعود إلى هنا تلقائيًا وتظهر حساباتك وحملاتك.')) ?></p>
        </div>
      </div>
      <ol class="adx-steps"><li><b>1</b><?= e(t('اختر المنصة')) ?></li><li><b>2</b><?= e(t('وافق على الصلاحيات في صفحتها')) ?></li><li><b>3</b><?= e(t('عد إلى هنا وأنشئ حملتك')) ?></li></ol>
      <?php ads_connect_buttons(); ?>
      <p class="adx-note"><?= e(t('إن كان حسابك على لينكدإن أو فيسبوك مربوطًا للنشر وله صلاحية على حساب إعلانات، فستظهر حساباته الإعلانية هنا دون ربط جديد، بشرط أن يكون حساب الإعلانات نشطًا.')) ?></p>
    </div>
    <?php
}

function ads_connect_buttons(): void
{
    if (!can('ads.spend')) {
        echo '<p class="text-sm text-ink-500 mt-4">' . e(t('اطلب من صاحب الشركة ربط حساب الإعلانات.')) . '</p>';
        return;
    }
    ?>
    <form method="post" action="<?= e(url('ads')) ?>" class="adx-form" data-no-ajax>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="connect">
      <div class="adx-plats">
        <?php $i = 0; foreach (ads_connect_platforms() as $k => $v): ?>
          <label class="adx-pl"><input type="radio" name="platform" value="<?= e($k) ?>" class="sr-only" <?= $i++ === 0 ? 'checked' : '' ?>><?= platform_icon($k === 'googleads' ? 'google' : ($k === 'redditads' ? 'reddit' : ($k === 'microsoftads' ? 'bing' : $k)), 'w-6 h-6') ?><span><?= e($v) ?></span></label>
        <?php endforeach; ?>
      </div>
      <?php $soc = []; try { $zz = zernio_or_null(); if ($zz) foreach (ads_connections($zz) as $a) $soc[] = ['id' => (string)$a['_id'], 'p' => (string)($a['platform'] ?? ''), 'n' => (string)($a['displayName'] ?? $a['username'] ?? ''), 'u' => (string)($a['username'] ?? ''), 'img' => (string)($a['profilePicture'] ?? $a['avatar'] ?? '')]; } catch (Throwable $e) {} ?>
      <div class="adx-acc hidden" data-socs="<?= e(json_encode($soc, JSON_UNESCAPED_UNICODE)) ?>">
        <div class="adx-acc-h"><b>2</b><span><?= e(t('اختر الحساب الذي يدير إعلاناتك')) ?></span></div>
        <div class="adx-accs"></div>
      </div>
      <button class="btn-primary adx-go"><?= e(t('ربط حساب إعلانات')) ?></button>
      <script>(function(){var f=document.currentScript.closest('form'),w=f.querySelector('.adx-acc'),box=w.querySelector('.adx-accs'),S=JSON.parse(w.dataset.socs||'[]');var m={facebook:['facebook','instagram','metaads'],linkedin:['linkedin','linkedinads'],tiktok:['tiktok','tiktokads'],twitter:['twitter','xads'],pinterest:['pinterest','pinterestads']};
      var esc=function(x){var d=document.createElement('div');d.textContent=x;return d.innerHTML;};
      var up=function(){var p=(f.querySelector('[name=platform]:checked')||{}).value,ok=m[p]||[p],L=S.filter(function(a){return ok.indexOf(a.p)>-1;});
        box.innerHTML=L.length<2?'':L.map(function(a,i){var ini=esc((a.n||'?').trim().charAt(0));return '<label class="adx-ac"><input type="radio" name="account_id" value="'+esc(a.id)+'" class="sr-only"'+(i===0?' checked':'')+'>'+(a.img?'<img src="'+esc(a.img)+'" alt="" loading="lazy" onerror="this.replaceWith(Object.assign(document.createElement(\'i\'),{textContent:\''+ini+'\'}))">':'<i>'+ini+'</i>')+'<span><b>'+esc(a.n||a.id)+'</b>'+(a.u&&a.u!==a.n?'<small dir="ltr">'+esc(a.u)+'</small>':'')+'</span></label>';}).join('');
        w.classList.toggle('hidden',L.length<2);};
      f.addEventListener('change',function(e){if(e.target.name==='platform')up();});up();})();</script>
    </form>
    <?php
}

/** صندوق التأكيد قبل أي حاجة بتصرف فلوس */
function ads_spend_confirm(string $text): string
{
    return '<label class="flex items-start gap-2 text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-xl p-3">'
        . '<input type="checkbox" name="confirm_spend" value="1" required class="mt-0.5">'
        . '<span>' . e($text) . '</span></label>';
}

/** رسم أعمدة صغير بالـ SVG - $points: [['label'=>..., 'value'=>...], ...] و $fmt بيكتب الرقم */
function ads_bar_chart(array $points, string $title, callable $fmt): string
{
    if (!$points) {
        return '<p class="text-sm text-ink-500">' . e(t('مفيش أرقام في الفترة دي.')) . '</p>';
    }
    $max = max(array_map(function ($p) { return (float)$p['value']; }, $points)) ?: 1;
    $n = count($points);
    $w = 600; $h = 140; $gap = 2;
    $bw = max(1, ($w - $gap * $n) / $n);
    $svg = '<svg viewBox="0 0 ' . $w . ' ' . ($h + 4) . '" class="w-full h-36" preserveAspectRatio="none" role="img" aria-label="' . e($title) . '">';
    foreach ($points as $i => $p) {
        $bh = max(1, ((float)$p['value'] / $max) * $h);
        $x = $i * ($bw + $gap);
        $svg .= '<rect x="' . round($x, 2) . '" y="' . round($h - $bh, 2) . '" width="' . round($bw, 2) . '" height="' . round($bh, 2) . '" rx="2" class="fill-brand-500"><title>' . e($p['label'] . ': ' . $fmt($p['value'])) . '</title></rect>';
    }
    $svg .= '</svg>';
    $first = $points[0]['label'];
    $last = $points[$n - 1]['label'];
    $cfg = ['labels' => array_map(function ($p) { return (string)$p['label']; }, $points), 'values' => array_map(function ($p) { return (float)$p['value']; }, $points),
        'texts' => array_map(function ($p) use ($fmt) { return (string)$fmt($p['value']); }, $points)];
    $svg = '<div data-echart="bar" data-cfg="' . e(json_encode($cfg, JSON_UNESCAPED_UNICODE)) . '" class="h-36">' . $svg . '</div>';
    return '<div><div class="text-xs text-ink-500 mb-1">' . e($title) . ' · ' . e(t('الأعلى: %s', $fmt($max))) . '</div>' . $svg
        . '<div class="flex justify-between text-[11px] text-ink-400 mt-1" dir="ltr"><span>' . e($first) . '</span><span>' . e($last) . '</span></div></div>';
}

/** رابط "روّج المنشور ده" لصفحة حملة جديدة (فيسبوك/انستجرام بس، ولصاحب صلاحية الصرف) - null لو مش متاح */
function ads_boost_url(string $platform, string $accountId, string $platformPostId): ?string
{
    if ($platformPostId === '' || !in_array($platform, ['facebook', 'instagram'], true)) return null;
    if (!function_exists('can') || !can('ads.spend') || !module_enabled('ads')) return null;
    return url('ad_create', ['boost_post' => $platformPostId, 'boost_acc' => $accountId]);
}
