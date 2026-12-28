<?php
/** هيكل الحملة داخل قائمة الحملات: المجموعات الإعلانية، وتحت كل مجموعة إعلاناتها. عرض فقط */
const ADTREE_MAX = 20; // إعلانات المجموعة الواحدة في القائمة، والباقي في صفحة الحملة

function adtree_sets_count(int $n): string
{
    if ($n === 1) return t('مجموعة إعلانية واحدة'); if ($n === 2) return t('مجموعتان إعلانيتان');
    $r = $n % 100; return $r >= 3 && $r <= 10 ? t('%s مجموعات إعلانية', number_format($n)) : t('%s مجموعة إعلانية', number_format($n));
}

/** أرقام صف واحد: مجموعة أو إعلان */
function adtree_metrics(array $m, string $cur): string
{
    $x = [[t('الإنفاق'), ads_money($m['spend'] ?? 0, $cur)], [t('مرات الظهور'), ads_num($m['impressions'] ?? 0)], [t('النقرات'), ads_num($m['clicks'] ?? 0)],
        [t('نسبة النقر'), number_format((float)($m['ctr'] ?? 0), 2) . '%'], [ads_result_kind($m) === 'engagement' ? t('التفاعل') : t('النتائج'), ads_num(ads_results($m))]];
    $h = '<dl class="adt-m">'; foreach ($x as [$l, $v]) $h .= '<div><dt>' . e($l) . '</dt><dd><bdi dir="ltr">' . e($v) . '</bdi></dd></div>';
    return $h . '</dl>';
}

/** @param array $camp ناتج ads_campaign_tree */
function adtree_html(array $camp, string $detail): string
{
    $cur = (string)($camp['currency'] ?? ''); $sets = array_values(array_filter((array)($camp['adSets'] ?? []), 'is_array'));
    $by = function ($a, $b) { return (float)($b['metrics']['spend'] ?? 0) <=> (float)($a['metrics']['spend'] ?? 0); }; usort($sets, $by);
    $url = function ($u) { return is_string($u) && preg_match('~^https?://~i', $u) ? $u : ''; };
    $nAds = array_sum(array_map(function ($s) { return count((array)($s['ads'] ?? [])); }, $sets)); $link = $detail . '#acp-sets';
    $h = '<div class="adt-top"><b>' . e(t('هيكل الحملة')) . '</b><span>' . e($sets ? adtree_sets_count(count($sets)) . ' · ' . ads_count($nAds) : '') . '</span><a class="link" href="' . e($link) . '">' . e(t('إدارة المجموعات والإعلانات')) . '</a></div>';
    if (!$sets) return $h . '<p class="adt-none">' . e(t('لم ترسل المنصة مجموعات إعلانية لهذه الحملة في هذه الفترة.')) . '</p>';
    $h .= '<ul class="adt-sets">';
    foreach ($sets as $s) {
        $ads = array_values(array_filter((array)($s['ads'] ?? []), 'is_array')); usort($ads, $by); $b = $s['adSetBudget'] ?? $s['budget'] ?? null; $name = trim((string)($s['adSetName'] ?? '')) ?: t('مجموعة بلا اسم');
        $aud = ads_aud_text(current(array_filter(array_column($ads, 'targeting'))) ?: null);
        $h .= '<li><details' . (count($sets) <= 3 ? ' open' : '') . '><summary><span class="adt-ic">' . ui_icon('layers', 'w-4 h-4') . '</span><span class="adt-n"><small>' . e(t('مجموعة إعلانية')) . '</small><b><bdi>' . e($name) . '</bdi></b><span class="adt-sub">'
            . e(implode(' · ', array_filter([ads_count(count($ads)), is_array($b) && isset($b['amount']) ? ads_budget_text($b, $cur) : (!empty($camp['campaignBudget']) ? t('الميزانية على مستوى الحملة') : ''), $aud]))) . '</span></span>'
            . ads_status_badge((string)($s['status'] ?? '')) . adtree_metrics((array)($s['metrics'] ?? []), $cur) . '</summary>';
        if (!$ads) $h .= '<p class="adt-none">' . e(t('لا توجد إعلانات في هذه المجموعة.')) . '</p>';
        else {
            $h .= '<ul class="adt-ads">';
            foreach (array_slice($ads, 0, ADTREE_MAX) as $a) {
                $c = (array)($a['creative'] ?? []); $img = $url($c['thumbnailUrl'] ?? $c['imageUrl'] ?? ($c['mediaUrls'][0] ?? '')); $sub = trim((string)($c['headline'] ?? '')) ?: trim((string)($c['body'] ?? ''));
                $h .= '<li><span class="adt-th">' . ui_icon(!empty($c['videoId']) || !empty($c['videoUrl']) ? 'play' : 'image', 'w-5 h-5') . ($img !== '' ? '<img src="' . e($img) . '" alt="" loading="lazy" referrerpolicy="no-referrer">' : '') . '</span><span class="adt-n"><small>' . e(t('إعلان')) . '</small><b><bdi>' . e(trim((string)($a['name'] ?? '')) ?: t('إعلان بلا اسم')) . '</bdi></b>'
                    . ($sub !== '' ? '<span class="adt-sub"><bdi>' . e(mb_strimwidth($sub, 0, 90, '…')) . '</bdi></span>' : '') . '</span>' . ads_status_badge((string)($a['status'] ?? '')) . adtree_metrics((array)($a['metrics'] ?? []), $cur) . '</li>';
            }
            $h .= '</ul>' . (count($ads) > ADTREE_MAX ? '<a class="link adt-more" href="' . e($link) . '">' . e(t('عرض كل الإعلانات (%s)', count($ads))) . '</a>' : '');
        }
        $h .= '</details></li>';
    }
    return $h . '</ul>';
}
