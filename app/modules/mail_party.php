<?php
/** المورد أو الموزع داخل الرسالة غير صاحبها: في المستلمين أو النسخة أو النسخة المخفية أو مذكور في نصها */

/** قيمة العلامة: v مورد، d موزع، b الاثنان */
function mpt_role(array $v): string { return (int)$v['is_dist'] ? ((int)$v['is_vendor'] ? 'b' : 'd') : 'v'; }

/** صاحب الرسالة كما يظهر في القائمة، إن كان موردًا أو موزعًا. زملاء العضو لا يُحسبون */
function mpt_owner(string $a, string $em): ?array
{
    if ($a === '' || !ms_crm() || mpt_mine($a, $em) || !($v = ms_vendor($a))) return null;
    return ['w' => 's', 'r' => mpt_role($v), 'n' => (string)$v['name'], 'i' => (int)$v['id']];
}
function mpt_mine(string $a, string $em): bool { return strcasecmp($a, $em) === 0 || (bool)array_intersect(array_slice(ms_doms($a), 0, 1), array_slice(ms_doms($em), 0, 1)); }

/** من تتضمنهم الرسالة غير صاحبها: h = f المرسل، t المستلمون، c النسخة، b النسخة المخفية، m مذكور في النص. حتى 6 شركات */
function mpt_in(array $x, int $owner, string $em, string $text = ''): array
{
    if (!ms_crm()) return []; $o = [];
    foreach (['f' => 'from', 't' => 'toRecipients', 'c' => 'ccRecipients', 'b' => 'bccRecipients'] as $h => $k) foreach (array_slice($h === 'f' ? [$x['from'] ?? []] : (array)($x[$k] ?? []), 0, 100) as $a) {
        $e = mi_who((array)$a)['e']; if ($e !== '' && !mpt_mine($e, $em) && ($v = ms_vendor($e)) && (int)$v['id'] !== $owner) $o += [(int)$v['id'] => [$v, $h]];
    }
    if ($text !== '') foreach (mpt_said($text, $em) as $i => $v) if ($i !== $owner) $o += [$i => [$v, 'm']];
    return array_map(function ($p) { return ['r' => mpt_role($p[0]), 'n' => (string)$p[0]['name'], 'h' => $p[1]]; }, array_slice(array_values($o), 0, 6));
}

/** الشركات المذكورة في نص: ببريد أو نطاق أو باسمها كاملًا. الاسم اللاتيني بحروف صغيرة كلها لا يُحسب، فقد يكون كلمة عادية مثل target */
function mpt_said(string $t, string $em): array
{
    $t = mb_substr((string)preg_replace('/\s+/u', ' ', mb_scrub($t, 'UTF-8')), 0, 60000); $t = (string)preg_replace('/Microsoft Teams( meeting)?|اجتماع Microsoft Teams|Get Outlook for \w+|Outlook for (iOS|Android)/iu', ' ', $t); $l = mb_strtolower($t); $o = []; $V = ms_vendors((int)ws('id'));
    if (preg_match_all('/[\w.+-]+@[a-z0-9-]+(?:\.[a-z0-9-]+)+/i', $t, $m)) foreach (array_slice(array_unique($m[0]), 0, 200) as $e) if (!mpt_mine($e, $em) && ($v = ms_vendor($e))) $o += [(int)$v['id'] => $v];
    if (preg_match_all('/(?<![@\w.-])(?:[a-z0-9-]+\.)+[a-z]{2,}(?![\w@])/i', $t, $m)) foreach (array_slice(array_unique($m[0]), 0, 300) as $d) if (!mpt_mine('x@' . $d, $em)) foreach (ms_doms('x@' . $d) as $z) if (isset($V['d'][$z])) { $o += [(int)$V['d'][$z]['id'] => $V['d'][$z]]; break; }
    foreach (mpt_names() as [$n, $k, $v]) {
        if (isset($o[(int)$v['id']]) || strpos($l, $k) === false || mpt_mine('x@' . preg_replace('/^www\./', '', (string)$v['domain']), $em)) continue;
        $ar = (bool)preg_match('/^\p{Arabic}/u', $n); $short = mb_strlen($n) < 4;
        if (!preg_match_all('/(?<![\p{L}\p{N}@._-])' . ($ar ? '(?:و|ف)?(?:ب|ل|ك)?' : '') . '(' . preg_quote($n, '/') . ')(?![\p{L}\p{N}@_-])/u' . ($short ? '' : 'i'), $t, $m)) continue;
        foreach ($m[1] as $z) if ($ar || $z !== mb_strtolower($z)) { $o[(int)$v['id']] = $v; break; }
    }
    return $o;
}
/** أسماء الشركات للبحث في النص، ومعها الاسم بلا صفة الشركة في آخره */
function mpt_names(): array
{
    static $c = []; $wid = (int)ws('id'); if (isset($c[$wid])) return $c[$wid]; $c[$wid] = [];
    if (!ms_crm() || setting('vendors_db_v8', '') !== '1') return []; $st = db()->prepare('SELECT id, name, domain, is_dist, is_vendor FROM vendors WHERE workspace_id = ? ORDER BY id LIMIT 5000'); $st->execute([$wid]);
    foreach ($st->fetchAll() as $v) { $n = trim((string)preg_replace('/\s+/u', ' ', (string)$v['name'])); $b = trim((string)preg_replace('/[\s,]+(inc|llc|ltd|limited|corp|corporation|co|company|gmbh|plc|s\.?a|fz-?llc|fze)\.?$/iu', '', $n)); foreach (array_unique([$n, $b]) as $z) if (mb_strlen($z) > 1) $c[$wid][] = [$z, mb_strtolower($z), $v]; }
    return $c[$wid];
}

/** قراءة نص حتى 20 رسالة ظاهرة في القائمة. ما تعذّرت قراءته لا يعود، فيُطلب مرة أخرى */
function mpt_scan(array $bx, array $ids): array
{
    $ids = array_slice(array_values(array_unique(array_filter($ids, function ($i) { return is_string($i) && preg_match(MI_IDRX, $i); }))), 0, 20); if (!$ids || !ms_crm()) return [];
    $p = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])); $q = []; foreach ($ids as $i => $id) $q[$i] = $p . '/messages/' . rawurlencode($id) . '?$select=id,subject,from,toRecipients,ccRecipients,bccRecipients,isDraft,body'; $o = [];
    foreach (mn_batch($bx, $q) as $i => $x) {
        if (!isset($ids[(int)$i])) continue; $fr = mi_who((array)($x['from'] ?? []))['e']; $to = mi_who((array)($x['toRecipients'][0] ?? []))['e']; $own = mpt_owner((!empty($x['isDraft']) || strcasecmp($fr, $bx['em']) === 0) && $to !== '' ? $to : $fr, $bx['em']);
        $b = (string)($x['body']['content'] ?? ''); if (strtolower((string)($x['body']['contentType'] ?? '')) === 'html') $b = vi_html_text($b);
        $o[$ids[(int)$i]] = mpt_in($x, $own['i'] ?? 0, $bx['em'], (string)($x['subject'] ?? '') . "\n" . $b);
    }
    return $o;
}
