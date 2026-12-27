<?php
/** ما جاء بعد الإعلان: العملاء المحفوظون من كل حملة ومراحلهم وصفقاتهم. النسب برقم الحملة المحفوظ مع العميل وحده، لا بالاسم ولا بالتاريخ */

function ads_sales_ok(): bool { return module_enabled('crm') && can('crm.manage'); }
/** المراحل التي تعني «مؤهل أو بعدها» بترتيب الشركة. الخسارة ليست منها لأن مرحلة ما قبلها غير محفوظة */
function ads_qualified_stages(): array { $k = array_keys(crm_stages()); $i = array_search('qualified', $k, true); return $i === false ? ['won'] : array_values(array_diff(array_slice($k, $i), ['lost'])); }
/** @return array{0:array<string,array>,1:int} [رقم الحملة => [n العملاء، q المؤهلون، w الصفقات، v قيمتها، nv صفقات بلا قيمة، old عملاء سابقون عادوا منها في أي وقت]، عملاء إعلانات بلا رقم حملة] */
function ads_sales(array $ids, string $from, string $to): array
{
    $ids = array_values(array_unique(array_filter(array_map('strval', $ids)))); if (!$ids) return [[], 0];
    $a = crm_local_dt($from); $b = date('Y-m-d H:i:s', strtotime(crm_local_dt($to) . ' +1 day')); $q = ads_qualified_stages(); $m = function (array $x) { return implode(',', array_fill(0, count($x), '?')); };
    // العميل الذي كان عندنا من مصدر آخر ثم ملأ نموذج الإعلان يحمل رقم الحملة أيضًا، فنعدّه وحده ولا ننسب صفقته إلى الإعلان
    $st = db()->prepare("SELECT ad_campaign c, SUM(ad) n, SUM(ad AND stage IN (" . $m($q) . ")) q, SUM(ad AND stage = 'won') w, SUM(CASE WHEN ad AND stage = 'won' THEN COALESCE(deal_value, 0) ELSE 0 END) v, SUM(ad AND stage = 'won' AND COALESCE(deal_value, 0) = 0) nv, SUM(NOT ad) old
        FROM (SELECT ad_campaign, stage, deal_value, created_at, source = 'ads' ad FROM crm_leads WHERE workspace_id = ? AND ad_campaign IN (" . $m($ids) . ")) x WHERE ad = 0 OR (created_at >= ? AND created_at < ?) GROUP BY ad_campaign");
    $st->execute(array_merge($q, [(int)ws('id')], $ids, [$a, $b])); $o = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $o[(string)$r['c']] = ['n' => (int)$r['n'], 'q' => (int)$r['q'], 'w' => (int)$r['w'], 'v' => (float)$r['v'], 'nv' => (int)$r['nv'], 'old' => (int)$r['old']];
    $st = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND source = 'ads' AND COALESCE(ad_campaign, '') = '' AND created_at >= ? AND created_at < ?"); $st->execute([(int)ws('id'), $a, $b]);
    return [$o, (int)$st->fetchColumn()];
}
/** بطاقة «من الإعلان إلى الصفقة» في صفحة الحملة */
function ads_sales_html(string $cid, array $m, string $cur, string $from, string $to): string
{
    try { [$all, $un] = ads_sales([$cid], $from, $to); } catch (Throwable $e) { error_log('ads sales: ' . $e->getMessage()); return ''; }
    $s = $all[$cid] ?? ['n' => 0, 'q' => 0, 'w' => 0, 'v' => 0.0, 'nv' => 0, 'old' => 0]; $sp = (float)($m['spend'] ?? 0); $dc = (string)setting('crm_currency_' . (int)ws('id'), '');
    $steps = [[t('الظهور'), (float)($m['impressions'] ?? 0), ''], [t('النقرات'), (float)($m['clicks'] ?? 0), ''], [t('عملاء محفوظون'), $s['n'], t('تكلفة العميل')], [t('مؤهلون'), $s['q'], t('تكلفة العميل المؤهل')], [t('صفقات مكسوبة'), $s['w'], t('تكلفة الصفقة')]];
    $h = '<section class="card p-5"><h2 class="font-bold text-ink-900">' . e(t('من الإعلان إلى الصفقة')) . '</h2><p class="text-xs text-ink-600 mt-1">' . e(t('عملاء وصلوا من هذه الحملة في الفترة المعروضة، ومراحلهم كما هي الآن.')) . '</p><ol class="ads-fn">';
    foreach ($steps as $i => [$l, $n, $cl]) {
        $pv = $i ? (float)$steps[$i - 1][1] : 0; // نقرات أقل من العملاء ممكنة: النموذج يُملأ داخل المنصة
        $h .= '<li><span>' . e($l) . '</span><b>' . e(ads_num($n)) . '</b>' . ($i && $pv > 0 && $n <= $pv ? '<small>' . e(t('%s من السابق', rtrim(rtrim(number_format($n / $pv * 100, 2), '0'), '.') . '%')) . '</small>' : '')
            . ($cl !== '' ? '<small>' . e($cl) . ': <bdi dir="ltr">' . e($n > 0 && $sp > 0 ? ads_money($sp / $n, $cur) : '-') . '</bdi></small>' : '') . '</li>';
    }
    $h .= '</ol>';
    if ($s['w'] && $s['v'] > 0) $h .= '<p class="text-sm text-ink-800 mt-3">' . e(t('قيمة الصفقات: %s', trim(number_format($s['v'], floor($s['v']) == $s['v'] ? 0 : 2) . ' ' . $dc))) . ($sp > 0 && $dc !== '' && strcasecmp($dc, $cur) === 0 ? ' · ' . e(t('العائد على الإنفاق: %s ضعف', number_format($s['v'] / $sp, 2))) : ($sp > 0 ? ' · ' . e(t('لا نحسب العائد لأن عملة الصفقات غير محددة أو تختلف عن عملة الحملة.')) : '')) . '</p>';
    $nt = []; if ($s['nv']) $nt[] = t('صفقات مكسوبة بلا قيمة مسجلة: %s. لا تدخل في العائد.', $s['nv']);
    if ($s['old']) $nt[] = t('عملاء سابقون عادوا من هذه الحملة، في كل الفترات: %s. لا ندخلهم في الصفقات لأننا لا نعرف أثر الإعلان فيها.', $s['old']);
    if ($un) $nt[] = t('عملاء إعلانات لا نعرف حملتهم في الفترة نفسها: %s. قد يكون بعضهم من هذه الحملة، فالتكلفة الفعلية قد تكون أقل.', $un);
    if (!$s['n']) $nt[] = t('لا عملاء محفوظون من هذه الحملة في هذه الفترة. نحسب العملاء الذين وصلوا من نماذج الإعلانات فقط.');
    foreach ($nt as $x) $h .= '<p class="text-xs text-ink-600 mt-2">' . e($x) . '</p>';
    return $h . '</section>';
}
