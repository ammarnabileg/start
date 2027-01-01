<?php
/** بحث سريع (Ctrl+K): العملاء والحملات والمنشورات والمنافسات والنماذج والجماهير. من قاعدة البيانات وحدها، بلا طلب إلى أي منصة وبلا ذكاء اصطناعي. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store'); // بيانات عملاء: لا تبقى في ذاكرة المتصفح
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (!mb_check_encoding($q, 'UTF-8')) $q = '';
$q = mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x{064B}-\x{0652}\x{0670}\x{0640}]/u', '', $q))), 0, 80); // بلا تشكيل ولا تطويل
$words = array_slice(array_values(array_unique(array_filter(explode(' ', $q), 'strlen'))), 0, 5); // كل كلمة وحدها، فلا يهم ترتيبها
$norm = function (string $s): string { return str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], mb_strtolower((string)preg_replace('/[\x{064B}-\x{0652}\x{0670}\x{0640}]/u', '', $s))); }; $nw = array_map($norm, $words);
$hasAll = function (string $s) use ($norm, $nw): bool { $s = $norm($s); foreach ($nw as $w) if (mb_strpos($s, $w) === false) return false; return true; }; // الشرطة السفلية في الاستعلام تقبل أي حرف: «علي» لا تعرض «معلّق»
$out = ['leads' => [], 'more' => []];
$sqLike = function (string $q): string { $e = addcslashes($q, '\\%_'); $l = '%' . str_replace(['أ', 'إ', 'آ', 'ا', 'ة', 'ه', 'ى', 'ي'], '_', $e) . '%'; return preg_match('/^[%_]+$/', $l) ? '%' . $e . '%' : $l; };
if (mb_strlen($q) >= 2 && module_enabled('crm') && can('crm.view')) {
    session_write_close(); // طلب مع كل حرف: لا يوقف بقية الصفحات
    try {
        $wid = (int)ws('id'); $uid = (int)(current_user()['id'] ?? 0); $mgr = can('crm.manage');
        $esc = function (string $s): string { return addcslashes($s, '\\%_'); };
        // حرف واحد بدل صور الهمزة والتاء المربوطة والياء: «احمد» تجد «أحمد» و«شركه» تجد «شركة»
        $likes = array_map($sqLike, $words);
        $digits = (string)preg_replace('/\D/', '', strtr($q, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        $digits = ltrim($digits, '0'); if (strlen($digits) < 4 || preg_match('/\p{L}/u', $q)) $digits = '';
        $own = crm_sees_all() ? '' : ' AND (l.owner_id = ?' . crm_free_sql('l.owner_id') . ')'; $oa = crm_sees_all() ? [] : [$uid];
        $cols = 'l.id, l.name, l.company, l.phone, l.email, l.stage, l.pipeline';
        $wq = implode(' AND ', array_fill(0, count($likes), '(l.name LIKE ? OR l.company LIKE ? OR l.email LIKE ?)')); $wa = []; foreach ($likes as $x) array_push($wa, $x, $x, $x);
        $args = array_merge([$wid], $wa, $digits !== '' ? ['%' . $digits . '%'] : [], $oa, [$esc($q) . '%']);
        // الرقم محفوظ بمسافات أو شرطات أحيانًا: نقارن الأرقام وحدها
        $st = db()->prepare("SELECT $cols FROM crm_leads l WHERE l.workspace_id = ? AND (($wq)" . ($digits !== '' ? " OR REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(l.phone, ' ', ''), '-', ''), '(', ''), ')', ''), '.', '') LIKE ?" : '') . ")$own ORDER BY (l.name LIKE ?) DESC, l.id DESC LIMIT 60");
        $st->execute($args); $rows = array_slice(array_values(array_filter($st->fetchAll(), function ($r) use ($hasAll, $digits) { return $digits !== '' || $hasAll($r['name'] . ' ' . $r['company'] . ' ' . $r['email']); })), 0, 8); $seen = array_flip(array_column($rows, 'id'));
        $nq1 = implode(' AND ', array_fill(0, count($likes), 'l.note LIKE ?')); $aq = []; $aa = []; foreach ($likes as $i => $x) { $z = array_merge([$x], crm_note_likes($words[$i])); $aq[] = '(' . implode(' OR ', array_fill(0, count($z), 'a.body LIKE ?')) . ')'; $aa = array_merge($aa, $z); } $nq2 = implode(' AND ', $aq); // سطر النظام محفوظ بمفتاحه: يُبحث عنه بلغة القارئ
        if (mb_strlen($q) >= 3 && count($rows) < 8) foreach ([ // نص الملاحظات والسجل أبطأ: عند الحاجة فقط
            "SELECT $cols, l.note hit FROM crm_leads l WHERE l.workspace_id = ? AND $nq1$own ORDER BY l.id DESC LIMIT 40",
            "SELECT $cols, a.body hit FROM crm_acts a JOIN crm_leads l ON l.id = a.lead_id AND l.workspace_id = a.workspace_id WHERE a.workspace_id = ? AND $nq2$own ORDER BY a.id DESC LIMIT 60",
        ] as $si => $sql) {
            $s2 = db()->prepare($sql); $s2->execute(array_merge([$wid], $si ? $aa : $likes, $oa));
            foreach ($s2->fetchAll() as $r) { if (count($rows) >= 12) break 2; if (isset($seen[$r['id']]) || !$hasAll(strip_tags(($r['hit'] = crm_act_tr((string)$r['hit']))))) continue; $seen[$r['id']] = 1; $rows[] = $r; }
        }
        $stg = crm_stages();
        foreach ($rows as $r) {
            $hit = trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)($r['hit'] ?? ''))));
            if ($hit !== '') { $pos = max(0, (int)mb_stripos($hit, $words[0]) - 25); $sub = '«' . ($pos ? '…' : '') . mb_substr($hit, $pos, 70) . (mb_strlen($hit) > $pos + 70 ? '…' : '') . '»'; }
            else $sub = implode(' · ', array_filter([(string)$r['company'], crm_stage_name($r), (string)($r['phone'] ?: $r['email'])], 'strlen'));
            $out['leads'][] = ['id' => (int)$r['id'], 'name' => trim((string)$r['name']) !== '' ? $r['name'] : ((string)$r['company'] ?: t('بلا اسم')), 'sub' => $sub];
        }
    } catch (Throwable $e) { error_log('search: ' . $e->getMessage()); http_response_code(500); $out = ['leads' => [], 'more' => [], 'error' => t('تعذر البحث في العملاء. حاول مرة أخرى.')]; }
}
// بقية الأنواع: كل نوع بصلاحية صفحته وقسمه، والعضو المقيّد بحسابات لا يرى ما يخص غيرها. تعذّر نوع لا يوقف البقية
if (mb_strlen($q) >= 2) {
    session_write_close();
    $sWid = (int)ws('id'); $sUid = (int)(current_user()['id'] ?? 0); $sAl = function_exists('acc_allowed') ? acc_allowed() : null; $like = $sqLike($q);
    $may = function (string $p): bool { $m = page_module($p); $r = page_permission($p); return (!$m || module_enabled($m)) && (!$r || can($r)); };
    $put = function (string $g, string $ic, callable $f) use (&$out) { try { $r = array_slice($f(), 0, 4); if ($r) $out['more'][] = ['g' => $g, 'ic' => $ic, 'items' => $r]; } catch (Throwable $e) { error_log('search ' . $ic . ': ' . $e->getMessage()); } };
    $line = function (string $s, int $n = 80): string { $s = trim((string)preg_replace('/\s+/u', ' ', $s)); return mb_strlen($s) > $n ? mb_substr($s, 0, $n) . '…' : $s; };
    $named = function (bool $aud) use ($hasAll, $sAl): array { $o = []; foreach (array_reverse(ads_names(), true) as $id => $x) { $id = (string)$id; if ((strpos($id, 'aud:') === 0) !== $aud || !$hasAll((string)$x[0])) continue; if ($sAl !== null && !in_array((string)$x[2], $sAl, true)) continue; $o[$id] = $x; if (count($o) >= 6) break; } return $o; };
    if ($may('ad_builder')) $put(t('الحملات الإعلانية'), 'target', function () use ($named, $hasAll, $sWid) {
        $o = []; foreach ($named(false) as $id => $x) $o[] = ['l' => $x[0], 's' => ads_platform_label((string)$x[1]), 'u' => url('ad_campaign', ['id' => $id, 'pf' => (string)$x[1]])];
        $o = array_slice($o, 0, 3); if (can('ads.spend')) foreach (ab_list($sWid) as $b) if ($b['state'] !== 'launched' && $hasAll((string)$b['name'])) $o[] = ['l' => (string)$b['name'], 's' => t('مسودة'), 'u' => url('ad_builder', ['id' => (int)$b['id']])];
        return $o; });
    if ($may('ad_audiences')) $put(t('الجماهير'), 'users', function () use ($named) { $o = []; foreach ($named(true) as $x) $o[] = ['l' => $x[0], 's' => ads_platform_label((string)$x[1]), 'u' => url('ad_audiences')]; return $o; });
    if ($may('content_bank')) $put(t('مخزون المحتوى'), 'layers', function () use ($sWid, $like, $line, $may) {
        $mp = $may('content_plan'); $st = db()->prepare('SELECT id, plan_id, IF(JSON_VALID(topic), JSON_VALUE(topic, \'$.title\'), topic) topic, linkedin, status FROM cp_items WHERE workspace_id = ? AND (IF(JSON_VALID(topic), JSON_VALUE(topic, \'$.title\'), topic) LIKE ? OR linkedin LIKE ? OR headline LIKE ?)' . ($mp ? '' : ' AND status = "approved"') . ' ORDER BY status = "approved" DESC, updated_at DESC LIMIT 4'); $st->execute([$sWid, $like, $like, $like]);
        return array_map(function ($r) use ($line) { return ['l' => $line((string)($r['topic'] ?: $r['linkedin'])), 's' => $r['status'] === 'approved' ? '' : cpl_status_label((string)$r['status']), 'u' => $r['status'] === 'approved' ? url('content_bank') . '#q=' . rawurlencode(mb_substr((string)($r['topic'] ?: $r['linkedin']), 0, 40)) : url('content_plan', ['plan' => (int)$r['plan_id']])]; }, $st->fetchAll()); }); // غير المعتمد لا يظهر في المخزون: رابطه خطته
    if ($may('approvals')) $put(t('الموافقات'), 'clock', function () use ($sWid, $sUid, $hasAll, $line) {
        $st = db()->prepare("SELECT payload FROM post_approvals WHERE workspace_id = ? AND status IN ('pending','approving')" . (can('posts.manage') ? acc_approvals_sql($sWid, 'id', true) : ' AND user_id = ' . $sUid) . ' ORDER BY id DESC LIMIT 500'); $st->execute([$sWid]); $o = [];
        foreach ($st->fetchAll() as $r) { $c = (string)((json_decode((string)$r['payload'], true) ?: [])['content'] ?? ''); if ($c !== '' && $hasAll($c)) { $o[] = ['l' => $line($c), 's' => '', 'u' => url('approvals')]; if (count($o) >= 4) break; } } return $o; });
    if ($may('tenders')) $put(t('المنافسات'), 'file', function () use ($sqLike, $words, $hasAll, $line) {
        $a = []; foreach ($words as $w) { $x = $sqLike($w); array_push($a, $x, $x, $x); }
        $st = db()->prepare('SELECT id, name, agency, ref, deadline FROM tenders WHERE ' . implode(' AND ', array_fill(0, count($words), '(name LIKE ? OR agency LIKE ? OR ref LIKE ?)')) . ' ORDER BY (deadline > NOW()) DESC, id DESC LIMIT 40'); $st->execute($a);
        return array_map(function ($r) use ($line) { return ['l' => $line((string)$r['name']), 's' => $line((string)$r['agency'], 40), 'u' => url('tender', ['id' => (int)$r['id']])]; }, array_slice(array_values(array_filter($st->fetchAll(), function ($r) use ($hasAll) { return $hasAll($r['name'] . ' ' . $r['agency'] . ' ' . $r['ref']); })), 0, 4)); });
    // «شركة واحدة» بكل كلمات البحث في أي ترتيب، ثم مطابقة العربية الدقيقة
    $many = function (string $sql, array $cols, array $a, callable $row) use ($sqLike, $words, $hasAll): array {
        $w = implode(' AND ', array_fill(0, count($words), '(' . implode(' OR ', array_map(function ($c) { return "$c LIKE ?"; }, $cols)) . ')')); foreach ($words as $x) foreach ($cols as $c) $a[] = $sqLike($x);
        $st = db()->prepare(str_replace('{w}', $w, $sql)); $st->execute($a); $o = [];
        foreach ($st->fetchAll() as $r) if ($hasAll((string)$r['hay'])) { $o[] = $row($r); if (count($o) >= 4) break; } return $o; };
    if ($may('vendors')) $put(t('الموردون'), 'layers', function () use ($many, $sWid) {
        $o = $many("SELECT id, name, domain, country, CONCAT_WS(' ', name, domain) hay FROM vendors WHERE workspace_id = ? AND {w} ORDER BY name LIMIT 40", ['name', 'domain'], [$sWid], function ($r) { return ['l' => (string)($r['name'] ?: $r['domain']), 's' => implode(' · ', array_filter([(string)$r['domain'], (string)$r['country']], 'strlen')), 'u' => url('vendors') . '#v=' . (int)$r['id'], 'v' => (int)$r['id']]; });
        $have = array_column($o, 'v'); foreach ($many("SELECT p.vendor_id, p.name, p.title, v.name vn, CONCAT_WS(' ', p.name, p.email) hay FROM vendor_contacts p JOIN vendors v ON v.id = p.vendor_id AND v.workspace_id = p.workspace_id WHERE p.workspace_id = ? AND {w} ORDER BY p.name LIMIT 40", ['p.name', 'p.email'], [$sWid], function ($r) { return ['l' => (string)$r['name'], 's' => implode(' · ', array_filter([(string)$r['vn'], (string)$r['title']], 'strlen')), 'u' => url('vendors') . '#v=' . (int)$r['vendor_id'], 'v' => (int)$r['vendor_id']]; }) as $x) if (!in_array($x['v'], $have, true)) $o[] = $x;
        return array_map(function ($x) { unset($x['v']); return $x; }, $o); });
    if ($may('crm')) $put(t('الشركات المستهدفة'), 'layers', function () use ($many, $sWid) { return $many("SELECT id, name, domain, CONCAT_WS(' ', name, domain) hay FROM crm_companies WHERE workspace_id = ? AND COALESCE(hidden, 0) = 0 AND COALESCE(merged_into, 0) = 0 AND {w} ORDER BY id DESC LIMIT 40", ['name', 'domain'], [$sWid], function ($r) { return ['l' => (string)($r['name'] ?: $r['domain']), 's' => (string)$r['domain'], 'u' => url('crm', ['open' => (int)$r['id']])]; }); });
    if ($may('forms')) $put(t('النماذج'), 'list', function () use ($sWid, $hasAll) { $o = []; foreach (frm_all($sWid) as $f) { $n = (string)($f['name'] ?? $f['title'] ?? ''); if ($n !== '' && $hasAll($n)) $o[] = ['l' => $n, 's' => '', 'u' => url('forms', ['id' => (string)$f['id']])]; } return $o; });
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
exit;
