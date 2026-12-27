<?php
/** قوائم الشركات لجمهور LinkedIn (company_list): من نص المستخدم أو من بيانات المنصة */

/** سطر لكل شركة: اسم أو نطاق أو رابط صفحة LinkedIn، أو أكثر من حقل بينها فاصلة */
function aud_company_lines(string $text, int $max = 20000): array
{
    $out = [];
    foreach (preg_split('/\r\n|\r|\n/', $text) as $ln) {
        if (count($out) >= $max) break;
        $r = [];
        foreach (preg_split('/[\t;؛]+|,(?!\s*(?:Inc|LLC|Ltd|Co)\b)|،/iu', $ln) as $x) {
            $x = trim($x, " \t\"'"); if ($x === '') continue;
            if (preg_match('~linkedin\.com/(?:company|showcase|school)/[^/\s?#]+~i', $x, $m)) $r += ['linkedinPageUrl' => 'https://www.' . $m[0]];
            elseif (($d = aud_domain($x)) !== '') $r += ['domain' => $d];
            elseif (!isset($r['name'])) $r['name'] = mb_substr($x, 0, 255);
        }
        if ($r) $out[] = $r;
    }
    return aud_company_unique($out);
}
function aud_domain(string $x): string
{
    $x = mb_strtolower(trim($x)); if ($x === '' || preg_match('/\s/u', $x)) return '';
    $x = preg_replace('~^(?:https?://)?(?:www\.)?([^/?#:]+).*$~', '$1', $x);
    return strlen($x) <= 100 && preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$/', $x) ? $x : '';
}
/** نطاقات عامة لا تدل على شركة */
function aud_public_domain(string $d): bool
{
    return (bool)preg_match('/(^|\.)(gmail|hotmail|outlook|yahoo|icloud|live|facebook|instagram|linkedin|twitter|x|tiktok|youtube|google|goo|bit|linktr|wa)\.(com|ly|ee|me|gl)$/', $d);
}
/** اسم الفائز كما يُنشر قد يضم وصفًا لا تعرفه LinkedIn: «تحالف بقيادة شركة كذا (تضامن)» */
function aud_company_clean(string $n): string
{
    $x = trim((string)preg_replace(['/\s*[(（\[][^)）\]]*[)）\]]/u', '/^\s*(?:(?:تحالف|ائتلاف|ائتلاف شركات|تحالف شركات)\s+(?:بقيادة|برئاسة)|(?:a\s+)?(?:consortium|joint venture|jv)\s+led\s+by)\s*:?\s+/iu', '/\s{2,}/u'], ['', '', ' '], $n));
    return mb_strlen($x) >= 2 ? $x : trim($n);
}
function aud_company_unique(array $rows): array
{
    $seen = []; $out = [];
    foreach ($rows as $r) {
        if (isset($r['domain']) && aud_public_domain($r['domain'])) unset($r['domain']);
        $r = array_filter($r, 'strlen'); if (!$r) continue;
        $k = $r['linkedinPageUrl'] ?? $r['domain'] ?? mb_strtolower($r['name']); $k = mb_strtolower($k); if (isset($seen[$k])) continue; $seen[$k] = 1; $out[] = $r;
    }
    return $out;
}
/** المصادر المتاحة لهذا العضو: المفتاح => الاسم */
function aud_company_sources(): array
{
    $o = [];
    if (can('crm.manage')) $o['crm'] = t('شركات عملائك المحفوظة');
    foreach (['competitors' => ['competitors', t('منافسوك')], 'awards' => ['tender_awards', t('الشركات الفائزة بمنافسات')], 'agencies' => ['tender_awards', t('الجهات التي طرحت منافسات')]] as $k => [$pg, $l])
        if (can(page_permission($pg) ?: 'ads.view')) $o[$k] = $l;
    return $o;
}
/** شركات من مصدر داخل المنصة. $months و$q للترسيات فقط */
function aud_company_from(string $src, int $months = 12, string $country = '', string $q = '', int $max = 20000): array
{
    if (!isset(aud_company_sources()[$src])) return [];
    $wid = (int)ws('id'); $rows = [];
    if ($src === 'crm') {
        $st = db()->prepare('SELECT name, domain, linkedin FROM crm_companies WHERE workspace_id = ? AND (hidden IS NULL OR hidden = 0) ORDER BY id DESC LIMIT ' . $max); $st->execute([$wid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[] = ['name' => mb_substr((string)$r['name'], 0, 255), 'domain' => aud_domain((string)$r['domain']), 'linkedinPageUrl' => preg_match('~linkedin\.com/company/[^/\s?#]+~i', (string)$r['linkedin'], $m) ? 'https://www.' . $m[0] : ''];
    } elseif ($src === 'competitors') {
        $st = db()->prepare('SELECT name, url, links FROM competitors WHERE workspace_id = ? AND is_self = 0 LIMIT 2000'); $st->execute([$wid]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $rows[] = ['name' => (string)$r['name'], 'domain' => aud_domain((string)$r['url']), 'linkedinPageUrl' => preg_match('~linkedin\.com\\\\?/company\\\\?/[^/\s?#"\\\\]+~i', $r['url'] . ' ' . $r['links'], $m) ? 'https://www.' . str_replace('\\', '', $m[0]) : ''];
    } else {
        $col = $src === 'awards' ? 'winner' : 'client'; $w = "hidden = 0 AND $col IS NOT NULL AND $col <> '' AND COALESCE(awarded_at, published_at) >= ?"; $p = [date('Y-m-d', strtotime('-' . max(1, min(60, $months)) . ' months'))];
        if (preg_match('/^[A-Z]{2}$/', $country)) { $w .= ' AND country = ?'; $p[] = $country; }
        if ($q !== '') { $w .= ' AND (title LIKE ? OR sector LIKE ?)'; $l = '%' . addcslashes($q, '%_\\') . '%'; $p[] = $l; $p[] = $l; }
        $st = db()->prepare("SELECT $col AS n, MAX(id) AS i FROM gcc_awards WHERE $w GROUP BY $col ORDER BY i DESC LIMIT " . $max); $st->execute($p);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $n) foreach (preg_split('/\s*[|\n;؛]\s*/u', html_entity_decode((string)$n, ENT_QUOTES | ENT_HTML5, 'UTF-8')) as $x) { $x = aud_company_clean(preg_replace('/\s+/u', ' ', $x)); if (mb_strlen($x) > 2 && mb_strlen($x) <= 255) $rows[] = ['name' => $x]; }
    }
    return aud_company_unique($rows);
}
/** شركات النموذج: الملصوقة ومعها المصدر المختار. رسالة الخطأ تُرمى */
function aud_company_form(array $in): array
{
    $co = aud_company_lines((string)($in['companies'] ?? '')); $cs = (string)($in['co_source'] ?? '');
    if ($cs !== '' && !isset(aud_company_sources()[$cs])) throw new RuntimeException(t('هذا المصدر غير متاح لك.'));
    if ($cs !== '') $co = aud_company_unique(array_merge($co, aud_company_from($cs, (int)($in['co_months'] ?? 12), (string)($in['co_country'] ?? ''), mb_substr(trim((string)($in['co_q'] ?? '')), 0, 80))));
    if (!$co) throw new RuntimeException(t('لا توجد شركات في القائمة. الصق أسماء أو نطاقات، أو اختر مصدرًا فيه شركات.'));
    return $co;
}
