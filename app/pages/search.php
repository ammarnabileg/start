<?php
/** بحث سريع (Ctrl+K): العملاء والحملات والمنشورات والمنافسات والنماذج والجماهير. من قاعدة البيانات وحدها، بلا طلب إلى أي منصة وبلا ذكاء اصطناعي. */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store'); // بيانات عملاء: لا تبقى في ذاكرة المتصفح
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
if (!mb_check_encoding($q, 'UTF-8')) $q = '';
$q = mb_substr((string)preg_replace('/\s+/u', ' ', $q), 0, 80);
$out = ['leads' => [], 'more' => []];
$sqLike = function (string $q): string { $e = addcslashes($q, '\\%_'); $l = '%' . str_replace(['أ', 'إ', 'آ', 'ا', 'ة', 'ه', 'ى', 'ي'], '_', $e) . '%'; return preg_match('/^[%_]+$/', $l) ? '%' . $e . '%' : $l; };
if (mb_strlen($q) >= 2 && module_enabled('crm') && can('crm.view')) {
    session_write_close(); // طلب مع كل حرف: لا يوقف بقية الصفحات
    try {
        $wid = (int)ws('id'); $uid = (int)(current_user()['id'] ?? 0); $mgr = can('crm.manage');
        $esc = function (string $s): string { return addcslashes($s, '\\%_'); };
        // حرف واحد بدل صور الهمزة والتاء المربوطة والياء: «احمد» تجد «أحمد» و«شركه» تجد «شركة»
        $like = '%' . str_replace(['أ', 'إ', 'آ', 'ا', 'ة', 'ه', 'ى', 'ي'], '_', $esc($q)) . '%'; if (preg_match('/^[%_]+$/', $like)) $like = '%' . $esc($q) . '%';
        $digits = (string)preg_replace('/\D/', '', strtr($q, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        $digits = ltrim($digits, '0'); if (strlen($digits) < 4 || preg_match('/\p{L}/u', $q)) $digits = '';
        $own = $mgr ? '' : ' AND (l.owner_id = ? OR l.owner_id IS NULL)'; $oa = $mgr ? [] : [$uid];
        $cols = 'l.id, l.name, l.company, l.phone, l.email, l.stage';
        $args = array_merge([$wid, $like, $like, $like], $digits !== '' ? ['%' . $digits . '%'] : [], $oa, [$esc($q) . '%']);
        // الرقم محفوظ بمسافات أو شرطات أحيانًا: نقارن الأرقام وحدها
        $st = db()->prepare("SELECT $cols FROM crm_leads l WHERE l.workspace_id = ? AND (l.name LIKE ? OR l.company LIKE ? OR l.email LIKE ?" . ($digits !== '' ? " OR REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(l.phone, ' ', ''), '-', ''), '(', ''), ')', ''), '.', '') LIKE ?" : '') . ")$own ORDER BY (l.name LIKE ?) DESC, l.id DESC LIMIT 8");
        $st->execute($args); $rows = $st->fetchAll(); $seen = array_flip(array_column($rows, 'id'));
        if (mb_strlen($q) >= 3 && count($rows) < 8) foreach ([ // نص الملاحظات والسجل أبطأ: عند الحاجة فقط
            "SELECT $cols, l.note hit FROM crm_leads l WHERE l.workspace_id = ? AND l.note LIKE ?$own ORDER BY l.id DESC LIMIT 8",
            "SELECT $cols, a.body hit FROM crm_acts a JOIN crm_leads l ON l.id = a.lead_id AND l.workspace_id = a.workspace_id WHERE a.workspace_id = ? AND a.body LIKE ?$own ORDER BY a.id DESC LIMIT 20",
        ] as $sql) {
            $s2 = db()->prepare($sql); $s2->execute(array_merge([$wid, $like], $oa));
            foreach ($s2->fetchAll() as $r) { if (count($rows) >= 12) break 2; if (isset($seen[$r['id']])) continue; $seen[$r['id']] = 1; $rows[] = $r; }
        }
        $stg = crm_stages();
        foreach ($rows as $r) {
            $hit = trim((string)preg_replace('/\s+/u', ' ', strip_tags((string)($r['hit'] ?? ''))));
            if ($hit !== '') { $pos = max(0, (int)mb_stripos($hit, $q) - 25); $sub = '«' . ($pos ? '…' : '') . mb_substr($hit, $pos, 70) . (mb_strlen($hit) > $pos + 70 ? '…' : '') . '»'; }
            else $sub = implode(' · ', array_filter([(string)$r['company'], (string)($stg[$r['stage']] ?? ''), (string)($r['phone'] ?: $r['email'])], 'strlen'));
            $out['leads'][] = ['id' => (int)$r['id'], 'name' => trim((string)$r['name']) !== '' ? $r['name'] : ((string)$r['company'] ?: t('بلا اسم')), 'sub' => $sub];
        }
    } catch (Throwable $e) { error_log('search: ' . $e->getMessage()); http_response_code(500); $out = ['leads' => [], 'more' => [], 'error' => t('تعذر البحث في العملاء. حاول مرة أخرى.')]; }
}
// بقية الأنواع: كل نوع بصلاحية صفحته وقسمه، والعضو المقيّد بحسابات لا يرى ما يخص غيرها. تعذّر نوع لا يوقف البقية
if (mb_strlen($q) >= 2) {
    session_write_close();
    $sWid = (int)ws('id'); $sUid = (int)(current_user()['id'] ?? 0); $sAl = function_exists('acc_allowed') ? acc_allowed() : null; $like = $sqLike($q);
    $may = function (string $p): bool { $m = page_module($p); $r = page_permission($p); return (!$m || module_enabled($m)) && (!$r || can($r)); };
    $norm = function (string $s): string { return str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], mb_strtolower((string)preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s))); }; $nq = $norm($q);
    $put = function (string $g, string $ic, callable $f) use (&$out) { try { $r = array_slice($f(), 0, 4); if ($r) $out['more'][] = ['g' => $g, 'ic' => $ic, 'items' => $r]; } catch (Throwable $e) { error_log('search ' . $ic . ': ' . $e->getMessage()); } };
    $line = function (string $s, int $n = 80): string { $s = trim((string)preg_replace('/\s+/u', ' ', $s)); return mb_strlen($s) > $n ? mb_substr($s, 0, $n) . '…' : $s; };
    $named = function (bool $aud) use ($norm, $nq, $sAl): array { $o = []; foreach (array_reverse(ads_names(), true) as $id => $x) { $id = (string)$id; if ((strpos($id, 'aud:') === 0) !== $aud || mb_strpos($norm((string)$x[0]), $nq) === false) continue; if ($sAl !== null && !in_array((string)$x[2], $sAl, true)) continue; $o[$id] = $x; if (count($o) >= 6) break; } return $o; };
    if ($may('ad_builder')) $put(t('الحملات الإعلانية'), 'target', function () use ($named, $norm, $nq, $sWid) {
        $o = []; foreach ($named(false) as $id => $x) $o[] = ['l' => $x[0], 's' => ads_platform_label((string)$x[1]), 'u' => url('ad_campaign', ['id' => $id, 'pf' => (string)$x[1]])];
        $o = array_slice($o, 0, 3); if (can('ads.spend')) foreach (ab_list($sWid) as $b) if ($b['state'] !== 'launched' && mb_strpos($norm((string)$b['name']), $nq) !== false) $o[] = ['l' => (string)$b['name'], 's' => t('مسودة'), 'u' => url('ad_builder', ['id' => (int)$b['id']])];
        return $o; });
    if ($may('ad_audiences')) $put(t('الجماهير'), 'users', function () use ($named) { $o = []; foreach ($named(true) as $x) $o[] = ['l' => $x[0], 's' => ads_platform_label((string)$x[1]), 'u' => url('ad_audiences')]; return $o; });
    if ($may('content_bank')) $put(t('مخزون المحتوى'), 'layers', function () use ($sWid, $like, $line) {
        $st = db()->prepare('SELECT id, plan_id, IF(JSON_VALID(topic), JSON_VALUE(topic, \'$.title\'), topic) topic, linkedin, status FROM cp_items WHERE workspace_id = ? AND (IF(JSON_VALID(topic), JSON_VALUE(topic, \'$.title\'), topic) LIKE ? OR linkedin LIKE ? OR headline LIKE ?) ORDER BY updated_at DESC LIMIT 4'); $st->execute([$sWid, $like, $like, $like]);
        return array_map(function ($r) use ($line) { return ['l' => $line((string)($r['topic'] ?: $r['linkedin'])), 's' => '', 'u' => url('content_bank') . '#q=' . rawurlencode(mb_substr((string)($r['topic'] ?: $r['linkedin']), 0, 40))]; }, $st->fetchAll()); });
    if ($may('approvals')) $put(t('الموافقات'), 'clock', function () use ($sWid, $sUid, $norm, $nq, $line) {
        $st = db()->prepare("SELECT payload FROM post_approvals WHERE workspace_id = ? AND status IN ('pending','approving')" . (can('posts.manage') ? acc_approvals_sql($sWid, 'id', true) : ' AND user_id = ' . $sUid) . ' ORDER BY id DESC LIMIT 100'); $st->execute([$sWid]); $o = [];
        foreach ($st->fetchAll() as $r) { $c = (string)((json_decode((string)$r['payload'], true) ?: [])['content'] ?? ''); if ($c !== '' && mb_strpos($norm($c), $nq) !== false) $o[] = ['l' => $line($c), 's' => '', 'u' => url('approvals')]; } return $o; });
    if ($may('tenders')) $put(t('المنافسات'), 'file', function () use ($like, $line) {
        $st = db()->prepare('SELECT id, name, agency, deadline FROM tenders WHERE name LIKE ? OR agency LIKE ? OR ref LIKE ? ORDER BY (deadline > NOW()) DESC, id DESC LIMIT 4'); $st->execute([$like, $like, $like]);
        return array_map(function ($r) use ($line) { return ['l' => $line((string)$r['name']), 's' => $line((string)$r['agency'], 40), 'u' => url('tender', ['id' => (int)$r['id']])]; }, $st->fetchAll()); });
    if ($may('forms')) $put(t('النماذج'), 'list', function () use ($sWid, $norm, $nq) { $o = []; foreach (frm_all($sWid) as $f) { $n = (string)($f['name'] ?? $f['title'] ?? ''); if ($n !== '' && mb_strpos($norm($n), $nq) !== false) $o[] = ['l' => $n, 's' => '', 'u' => url('forms', ['id' => (string)$f['id']])]; } return $o; });
}
echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
exit;
