<?php
/** إضافات معاينة الإعلان: تعليقاته (قراءة فقط)، وحملة جديدة من إعلان قائم تُفتح مسودة */
function adm_comments_ok(string $pf): bool { return in_array($pf, ['facebook', 'instagram', 'tiktok', 'linkedin'], true) && module_enabled('inbox') && can(page_permission('comments') ?: 'ads.view'); }

/** @return array{rows:array,next:string} */
function adm_comments(Zernio $z, string $aid, string $pf, string $side, string $cursor): array
{
    $q = ['limit' => 25]; if (ads_family($pf) === 'meta' && in_array($side, ['facebook', 'instagram'], true)) $q['placement'] = $side; if ($cursor !== '') $q['cursor'] = $cursor;
    try { $r = $z->request('GET', '/v1/ads/' . rawurlencode($aid) . '/comments', $q); }
    catch (ZernioException $e) {
        $s = (int)($e->status ?? 0); $m = $e->getMessage(); error_log('ad comments ' . $s . ': ' . $m);
        if ($s === 404 || stripos($m, 'commentable') !== false) throw new RuntimeException($side !== '' ? t('لا يظهر هذا الإعلان في هذا المكان، فلا تعليقات له هنا.') : t('لا يمكن قراءة تعليقات هذا الإعلان.'));
        if ($s === 422 || stripos($m, 'linked_account') !== false || stripos($m, 'connection_required') !== false) throw new RuntimeException(t('لقراءة التعليقات اربط الحساب الذي ينشر الإعلان من صفحة الحسابات، أو جدّد ربطه.'));
        if ($s === 403) throw new RuntimeException(t('قراءة تعليقات هذا الإعلان غير متاحة لهذا الربط.'));
        throw $e;
    }
    $row = function ($c, bool $deep) use (&$row) {
        if (!is_array($c)) return null; $f = (array)($c['from'] ?? []); $t = strtotime((string)(is_scalar($c['createdTime'] ?? '') ? $c['createdTime'] ?? '' : '')); $s = function ($x) { return is_scalar($x) ? trim((string)$x) : ''; }; $u = $s($c['url'] ?? '');
        return ['who' => $s($f['name'] ?? '') ?: $s($f['username'] ?? ''), 'own' => !empty($f['isOwner']), 'text' => mb_substr($s($c['message'] ?? ''), 0, 2000), 'at' => $t ? fmt_date(gmdate('Y-m-d\TH:i:s\Z', $t), 'Y-m-d H:i') : '', 'likes' => (int)($c['likeCount'] ?? 0),
            'url' => preg_match('~^https://~i', $u) ? $u : '', 'replies' => $deep ? array_values(array_filter(array_map(function ($x) use (&$row) { return $row($x, false); }, array_slice((array)($c['replies'] ?? []), 0, 10)))) : []];
    };
    $pg = (array)($r['pagination'] ?? []);
    return ['rows' => array_values(array_filter(array_map(function ($c) use ($row) { return $row($c, true); }, (array)($r['comments'] ?? [])))), 'next' => !empty($pg['hasMore']) && is_scalar($pg['cursor'] ?? null) ? (string)$pg['cursor'] : '', 'side' => is_scalar($r['meta']['platform'] ?? null) ? (string)$r['meta']['platform'] : ''];
}

/** ينزّل صورة الإعلان إلى مكتبة الشركة: روابط المنصات مؤقتة. يعيد رابطها الداخلي أو '' */
function adm_image(int $wid, string $url): string
{
    if (!preg_match('~^https?://~i', $url)) return ''; $r = safe_fetch($url, ['file' => true, 'max' => 25 * 1048576, 'timeout' => 25, 'headers' => [], 'ua' => 'Mozilla/5.0 (compatible; media-fetch)']);
    if (!empty($r['err'])) { error_log('ad reuse image: ' . $r['err']); return ''; }
    try {
        $mime = (string)mime_content_type($r['file']); $sz = @getimagesize($r['file']); if (!in_array($mime, ['image/jpeg', 'image/png'], true) || !$sz || $sz[0] < 400) return ''; // مصغّرة لا تصلح لإعلان
        $row = media_store_path($wid, $r['file'], 'ad-' . substr(md5($url), 0, 8) . '.' . media_types()[$mime], $mime, 'Ads');
        return base_url() . '/' . url('media', ['file' => (int)$row['id']]);
    } catch (Throwable $e) { error_log('ad reuse image: ' . $e->getMessage()); return ''; } finally { @unlink($r['file']); }
}

/** مسودة في منشئ الحملات من إعلان قائم. الحساب والعملة من المنصة لا من الطلب، والميزانية والمواعيد فارغة. @return array{int,string} رقم المسودة وما ينقصها */
function adm_reuse(Zernio $z, array $camp, array $ad): array
{
    $wid = (int)ws('id'); $cr = (array)($ad['creative'] ?? []); $s = function (...$k) use ($cr) { foreach ($k as $x) if (is_scalar($cr[$x] ?? null) && trim((string)$cr[$x]) !== '') return trim((string)$cr[$x]); return ''; };
    $fam = ads_family((string)($camp['platform'] ?? '')); $tg = null;
    foreach (ads_usable_accounts($z, ads_connections($z)) as $t) if ((string)($t['acc']['id'] ?? '') === (string)($camp['platformAdAccountId'] ?? '') && (string)($camp['platformAdAccountId'] ?? '') !== '' && (!$tg || (string)$t['conn']['_id'] === (string)($camp['accountId'] ?? ''))) $tg = $t;
    if (!$tg) throw new RuntimeException(t('حساب الإعلانات غير متاح لك أو متوقف.'));
    $p = ab_platform_of((string)($tg['conn']['platform'] ?? '')); $C = ab_caps($p); $d = ab_default_data($p, (string)$tg['conn']['_id'], (string)$tg['acc']['id'], (string)($tg['acc']['currency'] ?? ''), (string)($tg['acc']['name'] ?? $tg['acc']['id']));
    $g = is_string($camp['goal'] ?? null) ? $camp['goal'] : ''; $gm = ['OUTCOME_TRAFFIC' => 'traffic', 'OUTCOME_ENGAGEMENT' => 'engagement', 'OUTCOME_AWARENESS' => 'awareness', 'OUTCOME_LEADS' => 'lead_generation', 'OUTCOME_SALES' => 'conversions', 'LEAD_GENERATION' => 'lead_generation', 'BRAND_AWARENESS' => 'awareness', 'ENGAGEMENT' => 'engagement', 'VIDEO_VIEWS' => 'video_views', 'WEBSITE_CONVERSION' => 'conversions', 'WEBSITE_CONVERSIONS' => 'conversions', 'CONVERSIONS' => 'conversions'];
    if (!in_array($g, $C['goals'], true)) $g = $gm[strtoupper((string)($camp['platformObjective'] ?? ''))] ?? 'traffic'; if (!in_array($g, $C['goals'], true)) $g = $C['goals'][0]; $d['campaign']['goal'] = $g;
    $a = &$d['adSets'][0]['ads'][0]; $a['name'] = mb_substr((string)($ad['name'] ?? ''), 0, 200); $a['headline'] = $s('headline', 'googleHeadline'); $a['body'] = $s('body', 'googleDescription'); $l = $s('linkUrl'); if (preg_match('~^https://~i', $l)) $a['linkUrl'] = $l;
    $cta = strtoupper($s('callToAction', 'callToActionType')); if (in_array($cta, $C['ctas'], true)) $a['cta'] = $cta; elseif (!in_array($a['cta'], $C['ctas'], true)) $a['cta'] = $C['ctas'][0];
    $fm = ab_formats($g, $C) ?: $C['formats']; $cards = array_slice(array_values(array_filter((array)($cr['carouselCards'] ?? []), 'is_array')), 0, 10); $vid = $s('videoId') !== '' || $s('videoUrl') !== ''; $miss = [t('الميزانية'), t('الجمهور')];
    if (count($cards) > 1 && in_array('carousel', $fm, true)) {
        $a['format'] = 'carousel'; $bad = 0; $a['cards'] = array_map(function ($c) use ($wid, &$bad) { $x = function ($k) use ($c) { return is_scalar($c[$k] ?? null) ? (string)$c[$k] : ''; }; $i = adm_image($wid, $x('imageUrl')); if ($i === '') $bad++; return ['imageUrl' => $i, 'linkUrl' => preg_match('~^https://~i', $x('linkUrl')) ? $x('linkUrl') : '', 'headline' => $x('headline'), 'description' => $x('description')]; }, $cards);
        if ($bad) $miss[] = t('صور بعض البطاقات');
    } elseif ($vid && in_array('video', $fm, true)) { $a['format'] = 'video'; $miss[] = t('ملف الفيديو'); } // رابط الفيديو صفحة مشاهدة لا ملف
    else {
        $a['format'] = in_array('image', $fm, true) ? 'image' : $fm[0]; $i = '';
        if (!$vid) foreach (array_unique(array_filter([$s('imageUrl'), is_scalar($cr['mediaUrls'][0] ?? null) ? (string)$cr['mediaUrls'][0] : '', $s('thumbnailUrl')])) as $x) if (($i = adm_image($wid, $x)) !== '') break;
        if ($a['format'] === 'image' && $i !== '') $a['imageUrl'] = $i; else $miss[] = $a['format'] === 'video' ? t('ملف الفيديو') : t('الصورة');
    }
    if ($a['linkUrl'] === '') $miss[] = t('الرابط'); unset($a);
    $d['campaign']['name'] = mb_substr(t('من إعلان %s', (string)($ad['name'] ?? '')), 0, 200); $d = ab_clean($d, $d); $id = ab_create($wid, $d, $d['campaign']['name']);
    log_activity('ads.builder_reuse', (string)($ad['name'] ?? '') . ' (#' . $id . ')');
    return [$id, t('أنشأنا مسودة بنص الإعلان. أكمل: %s.', implode(is_rtl() ? '، ' : ', ', $miss))];
}
