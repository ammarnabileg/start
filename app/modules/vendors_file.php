<?php
/** ملف المورد: نظرة عامة، وسجل زمني واحد، وملاحظات الفريق، والمستندات، والأداء، والتقييم المفصل، وشروط التعامل، والمسؤول */
const VENDORS_SCORES = ['q', 'p', 'c', 'm'];
const VENDORS_DOC_EXT = ['pdf', 'docx', 'doc', 'xlsx', 'xls', 'png', 'jpg', 'jpeg', 'webp'];

function vendors_db15(): void
{
    vendors_db14(); if (setting('vendors_db_v17', '') === '1') return;
    ai_lock('vendors_db', 0, 20); unset($GLOBALS['__settings']); if (setting('vendors_db_v17', '') === '1') { ai_unlock('vendors_db', 0); return; }
    $has = function (string $t, string $c): bool { $q = db()->prepare('SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1'); $q->execute([$t, $c]); return (bool)$q->fetchColumn(); };
    if (!$has('vendors', 'owner_id')) db()->exec('ALTER TABLE vendors ADD COLUMN owner_id INT UNSIGNED NULL, ADD COLUMN terms VARCHAR(600) NULL, ADD COLUMN scores VARCHAR(80) NULL');
    if (!$has('vendor_contacts', 'is_main')) db()->exec('ALTER TABLE vendor_contacts ADD COLUMN is_main TINYINT(1) NOT NULL DEFAULT 0');
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_notes (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, vendor_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL, body TEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX wv (workspace_id, vendor_id)) DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_docs (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, vendor_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL, kind VARCHAR(10) NOT NULL, title VARCHAR(160) NOT NULL, file_path VARCHAR(120) NOT NULL, file_name VARCHAR(255) NOT NULL, size INT UNSIGNED NOT NULL DEFAULT 0, expires DATE NULL, told TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX wv (workspace_id, vendor_id), INDEX ex (workspace_id, expires)) DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_deliv (rfq_id INT UNSIGNED NOT NULL, vendor_id INT UNSIGNED NOT NULL, workspace_id INT UNSIGNED NOT NULL, due DATE NULL, got DATE NULL, PRIMARY KEY (rfq_id, vendor_id), INDEX wv (workspace_id, vendor_id)) DEFAULT CHARSET=utf8mb4');
    save_setting('vendors_db_v17', '1'); ai_unlock('vendors_db', 0);
}
function vendors_doc_kinds(): array { return ['cr' => t('سجل تجاري'), 'vat' => t('شهادة ضريبية'), 'cert' => t('شهادة أو اعتماد'), 'contract' => t('عقد'), 'nda' => t('اتفاقية سرية'), 'other' => t('مستند آخر')]; }
/** تاريخ بصيغة YYYY-MM-DD. '' إن كان فارغًا، وnull إن لم يكن تاريخًا صحيحًا */
function vendors_day($v): ?string
{
    $v = trim((string)(is_scalar($v) ? $v : '')); if ($v === '') return '';
    return preg_match('/^(20\d\d)-(\d\d)-(\d\d)$/', $v, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $v : null;
}
function vendors_today(): string { return (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d'); }
function vendors_scores($raw): array { $s = is_array($raw) ? $raw : (json_decode((string)$raw, true) ?: []); $o = []; foreach (VENDORS_SCORES as $k) $o[$k] = max(0, min(5, (int)($s[$k] ?? 0))); return $o; }
function vendors_terms($raw): array { $s = is_array($raw) ? $raw : (json_decode((string)$raw, true) ?: []); $o = []; foreach (['pay' => 120, 'cur' => 3, 'moq' => 80, 'lead' => 80] as $k => $n) $o[$k] = is_scalar($s[$k] ?? '') ? mb_substr(trim((string)($s[$k] ?? '')), 0, $n) : ''; $o['cur'] = strtoupper($o['cur']); return $o; }

/** هل يملك هذا الدور صلاحية؟ لإشعار الزملاء الذين يستطيعون فتح الصفحة فقط */
function vendors_team(int $wid): array
{
    $q = db()->prepare("SELECT u.id, u.name, wu.role FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active' ORDER BY u.name"); $q->execute([$wid]); $o = [];
    foreach ($q->fetchAll() as $r) if ($r['role'] === 'owner' || in_array('vendors.view', role_permissions((string)$r['role']), true)) $o[(int)$r['id']] = (string)$r['name'];
    return $o;
}

/** أداء الشركة من طلبات التسعير: سرعة الرد، ونسبة الرد والفوز، والتزامها بموعد التسليم */
function vendors_perf(int $wid, int $vid): array
{
    $q = db()->prepare("SELECT c.rfq_id, c.reply, c.award, r.title, r.created_at, (SELECT MIN(x.created_at) FROM vendor_rfq_quotes x WHERE x.workspace_id = c.workspace_id AND x.rfq_id = c.rfq_id AND x.vendor_id = c.vendor_id) q_at, d.due, d.got FROM vendor_rfq_co c JOIN vendor_rfqs r ON r.id = c.rfq_id LEFT JOIN vendor_deliv d ON d.rfq_id = c.rfq_id AND d.vendor_id = c.vendor_id WHERE c.workspace_id = ? AND c.vendor_id = ? AND c.ok = 1 ORDER BY r.created_at DESC LIMIT 300");
    $q->execute([$wid, $vid]); $rows = $q->fetchAll(); $at = [];
    if ($rows) { $l = db()->prepare("SELECT details, created_at FROM activity_log WHERE workspace_id = ? AND action = 'vendors.rfq_reply' AND details LIKE ? ORDER BY id DESC LIMIT 1000"); $l->execute([$wid, '% · ' . $vid . ' · %']);
        foreach ($l->fetchAll() as $x) if (preg_match('/^#(\d+) · ' . $vid . ' · .*reply:(replied|declined)/', (string)$x['details'], $m)) $at[(int)$m[1]] = (string)$x['created_at']; } // الأقدم يغلب لأن الترتيب تنازلي
    $n = count($rows); $rep = $won = $due = $ok = 0; $h = []; $aw = [];
    foreach ($rows as $r) { if ($r['reply'] === 'replied') $rep++;
        $w = array_filter([$r['q_at'], $at[(int)$r['rfq_id']] ?? null]); if ($w && $r['reply'] !== '') $h[] = max(0, strtotime(min($w)) - strtotime((string)$r['created_at'])) / 3600;
        if ((int)$r['award']) { $won++; $aw[] = ['id' => (int)$r['rfq_id'], 'title' => (string)$r['title'], 'due' => (string)$r['due'], 'got' => (string)$r['got']]; if ($r['due'] && $r['got']) { $due++; if ($r['got'] <= $r['due']) $ok++; } } }
    return ['sent' => $n, 'replied' => $rep, 'won' => $won, 'hours' => $h ? round(array_sum($h) / count($h), 1) : null, 'due' => $due, 'ontime' => $ok, 'awards' => array_slice($aw, 0, 20)];
}

/** ما اكتمل من ملف الشركة وما ينقصه */
function vendors_done(array $v, int $ppl, int $docs, bool $sc): array
{
    $sv = json_decode((string)$v['services'], true) ?: []; $tm = array_filter(vendors_terms($v['terms'] ?? ''));
    $c = ['domain' => (string)$v['domain'] !== '', 'email' => (string)$v['email'] !== '', 'phone' => (string)$v['phone'] !== '', 'country' => (string)$v['country'] !== '', 'services' => (bool)$sv, 'ppl' => $ppl > 0, 'scores' => $sc || (int)$v['rating'] > 0, 'terms' => (bool)$tm, 'docs' => $docs > 0, 'owner' => (int)($v['owner_id'] ?? 0) > 0];
    return ['pct' => (int)round(count(array_filter($c)) * 100 / count($c)), 'miss' => array_keys(array_filter($c, function ($x) { return !$x; }))];
}

/** شركات تقدّم الخدمات نفسها، الأكثر تطابقًا أولًا */
function vendors_similar(int $wid, array $v): array
{
    $low = function ($s) { $o = []; foreach ((array)json_decode((string)$s, true) as $x) if (is_string($x) && trim($x) !== '') $o[mb_strtolower(trim($x), 'UTF-8')] = trim($x); return $o; }; $me = $low($v['services']); if (!$me) return [];
    $q = db()->prepare("SELECT id, name, domain, services, status, rating FROM vendors WHERE workspace_id = ? AND id <> ? AND services <> '[]' LIMIT 5000"); $q->execute([$wid, (int)$v['id']]); $o = [];
    foreach ($q->fetchAll() as $x) { $c = array_intersect_key($me, $low($x['services'])); if ($c) $o[] = ['id' => (int)$x['id'], 'name' => (string)$x['name'], 'domain' => (string)$x['domain'], 'status' => (string)$x['status'], 'rating' => (int)$x['rating'], 'n' => count($c), 's' => array_slice(array_values($c), 0, 3)]; }
    usort($o, function ($a, $b) { return [$b['n'], $b['status'] === 'active', $b['rating'], $a['name']] <=> [$a['n'], $a['status'] === 'active', $a['rating'], $b['name']]; });
    return array_slice($o, 0, 5);
}

/** السجل الزمني: التعديلات وطلبات التسعير والملاحظات في قائمة واحدة، الأحدث أولًا */
function vendors_timeline(int $wid, int $vid, int $uid, bool $mgr, bool $rfq): array
{
    $o = []; foreach (vendors_activity($wid, 'v', $vid) as $x) $o[] = ['k' => 'edit', 'at' => $x['at'], 'who' => $x['who'], 't' => $x['t']];
    $q = db()->prepare('SELECT n.id, n.user_id, n.body, n.created_at, u.name FROM vendor_notes n LEFT JOIN users u ON u.id = n.user_id WHERE n.workspace_id = ? AND n.vendor_id = ? ORDER BY n.id DESC LIMIT 200'); $q->execute([$wid, $vid]);
    foreach ($q->fetchAll() as $x) $o[] = ['k' => 'note', 'at' => (string)$x['created_at'], 'who' => (string)$x['name'], 't' => (string)$x['body'], 'id' => (int)$x['id'], 'mine' => $mgr || ($uid && (int)$x['user_id'] === $uid)];
    if ($rfq) { $q = db()->prepare("SELECT r.id, r.title, r.created_at, u.name, c.ok FROM vendor_rfq_co c JOIN vendor_rfqs r ON r.id = c.rfq_id LEFT JOIN users u ON u.id = r.user_id WHERE c.workspace_id = ? AND c.vendor_id = ? ORDER BY r.created_at DESC LIMIT 60"); $q->execute([$wid, $vid]); $ti = [];
        foreach ($q->fetchAll() as $x) { $n = (string)$x['title'] !== '' ? (string)$x['title'] : '#' . $x['id']; $ti[(int)$x['id']] = $n; $o[] = ['k' => 'rfq', 'at' => (string)$x['created_at'], 'who' => (string)$x['name'], 't' => t((int)$x['ok'] ? 'إرسال طلب تسعير «%s»' : 'تعذّر إرسال طلب التسعير «%s»', $n), 'rid' => (int)$x['id']]; }
        if ($ti) { $sn = ['replied' => t('ردّ بعرض'), 'declined' => t('اعتذر'), '' => t('لم يردّ')]; $q = db()->prepare("SELECT a.action, a.details, a.created_at, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND a.action IN ('vendors.rfq_reply','vendors.rfq_quote','vendors.rfq_award','vendors.rfq_mail') AND CONCAT(a.details, ' ') LIKE ? ORDER BY a.id DESC LIMIT 100"); $q->execute([$wid, '% · ' . $vid . ' %']);
            foreach ($q->fetchAll() as $x) { $p = explode(' · ', (string)$x['details']); $r = (int)ltrim($p[0], '#'); if (!isset($ti[$r]) || (int)($p[1] ?? 0) !== $vid) continue; $a = substr((string)$x['action'], 12); $w = '';
                if ($a === 'award') $w = t(($p[2] ?? '') === '1' ? 'ترسية «%s» على الشركة' : 'إلغاء ترسية «%s»', $ti[$r]); elseif ($a !== 'reply') $w = t($a === 'mail' ? 'وصل عرض بالبريد على «%s»' : 'حفظ عرض على «%s»', $ti[$r]);
                else foreach (array_slice($p, 2) as $y) { [$f, $z] = explode(':', $y, 2) + [1 => '']; $w .= ($w === '' ? '' : (lang() === 'en' ? ', ' : '، ')) . ($f === 'price' ? t('السعر %s', $z === '' ? '-' : $z) : ($f === 'lead' ? t('مدة التوريد %s', $z === '' ? '-' : $z) : ($sn[$z] ?? $z))); }
                if ($a === 'reply') $w = t('«%1$s»: %2$s', $ti[$r], $w); $o[] = ['k' => 'rfq', 'at' => (string)$x['created_at'], 'who' => (string)$x['name'], 't' => $w, 'rid' => $r]; } } }
    usort($o, function ($a, $b) { return strcmp((string)$b['at'], (string)$a['at']); });
    return array_map(function ($x) { $x['at'] = fmt_date((string)$x['at'], 'Y-m-d H:i'); return $x; }, array_slice($o, 0, 200));
}

function vendors_docs(int $wid, int $vid, int $uid, bool $mgr): array
{
    $q = db()->prepare('SELECT d.*, u.name who FROM vendor_docs d LEFT JOIN users u ON u.id = d.user_id WHERE d.workspace_id = ? AND d.vendor_id = ? ORDER BY d.expires IS NULL, d.expires, d.id DESC'); $q->execute([$wid, $vid]); $now = strtotime(vendors_today());
    return array_map(function ($d) use ($uid, $mgr, $now) { return ['id' => (int)$d['id'], 'kind' => (string)$d['kind'], 'title' => (string)$d['title'], 'file' => (string)$d['file_name'], 'size' => (int)$d['size'], 'exp' => (string)$d['expires'], 'left' => $d['expires'] ? (int)round((strtotime((string)$d['expires']) - $now) / 86400) : null, 'who' => (string)$d['who'], 'mine' => $mgr || ($uid && (int)$d['user_id'] === $uid)]; }, $q->fetchAll());
}

/** كل ما يعرضه تبويب «نظرة عامة» */
function vendors_file(int $wid, array $v, int $uid, bool $mgr, bool $rfq): array
{
    $vid = (int)$v['id']; vendors_rfq_sync($wid); $p = db()->prepare('SELECT COUNT(*) FROM vendor_contacts WHERE workspace_id = ? AND vendor_id = ?'); $p->execute([$wid, $vid]);
    $sc = vendors_scores($v['scores'] ?? ''); $dc = vendors_docs($wid, $vid, $uid, $mgr); $tm = vendors_team($wid); $ow = (int)($v['owner_id'] ?? 0);
    return ['ok' => true, 'id' => $vid, 'perf' => $rfq ? vendors_perf($wid, $vid) : null, 'done' => vendors_done($v, (int)$p->fetchColumn(), count($dc), (bool)array_filter($sc)), 'scores' => $sc, 'terms' => vendors_terms($v['terms'] ?? ''), 'owner' => isset($tm[$ow]) ? $ow : 0, 'team' => array_map(function ($i, $n) { return ['id' => $i, 'name' => $n]; }, array_keys($tm), $tm), 'docs' => $dc, 'sim' => vendors_similar($wid, $v), 'tl' => vendors_timeline($wid, $vid, $uid, $mgr, $rfq)];
}

/** إشعار الزملاء المذكورين في ملاحظة. يعيد عددهم */
function vendors_mention(int $wid, array $v, string $body, int $me): int
{
    $n = 0; if (mb_strpos($body, '@') === false) return 0; $tm = vendors_team($wid); uasort($tm, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); }); $left = $body; // الاسم الأطول أولًا: «أحمد علي» لا يُحسب «أحمد»
    foreach ($tm as $id => $nm) { if (trim($nm) === '') continue; $re = '/@' . preg_quote(trim($nm), '/') . '(?![\p{L}\d_])/u'; if (!preg_match($re, $left)) continue; $left = (string)preg_replace($re, ' ', $left);
        if ($id !== $me) { notif_add($wid, $id, null, 'vendor', ['ذكرك %1$s في ملاحظة على «%2$s»: %3$s', (string)(current_user()['name'] ?? ''), (string)$v['name'], mb_substr($body, 0, 160), '#' . (int)$v['id']]); $n++; } }
    return $n;
}

/** مستند ينتهي خلال 30 يومًا أو انتهى: إشعار واحد لكل مرحلة، للمسؤول عن الشركة، وإلا لمن رفع المستند. مرة في اليوم لكل شركة */
function vendors_docs_tick(int $wid): int
{
    $day = vendors_today(); if (setting('vendor_docs_day_' . $wid, '') === $day || !ai_lock('vendor_docs', $wid, 0)) return 0; $n = 0;
    try { save_setting('vendor_docs_day_' . $wid, $day); $tm = vendors_team($wid);
        $q = db()->prepare('SELECT d.id, d.title, d.expires, d.told, d.user_id, v.id vid, v.name, v.owner_id FROM vendor_docs d JOIN vendors v ON v.id = d.vendor_id AND v.workspace_id = d.workspace_id WHERE d.workspace_id = ? AND d.expires IS NOT NULL AND ((d.told < 1 AND d.expires <= DATE_ADD(?, INTERVAL 30 DAY)) OR (d.told < 2 AND d.expires < ?)) LIMIT 200'); $q->execute([$wid, $day, $day]);
        foreach ($q->fetchAll() as $d) { $late = $d['expires'] < $day; $up = db()->prepare('UPDATE vendor_docs SET told = ? WHERE id = ? AND told = ?'); $up->execute([$late ? 2 : 1, (int)$d['id'], (int)$d['told']]); if (!$up->rowCount()) continue;
            $to = isset($tm[(int)$d['owner_id']]) ? (int)$d['owner_id'] : (int)$d['user_id']; if (!isset($tm[$to])) continue;
            notif_add($wid, $to, null, 'vendor', [$late ? 'انتهى «%1$s» لشركة «%2$s» في %3$s' : 'ينتهي «%1$s» لشركة «%2$s» في %3$s', (string)$d['title'], (string)$d['name'], (string)$d['expires'], '#' . (int)$d['vid']]); $n++; }
    } finally { ai_unlock('vendor_docs', $wid); }
    return $n;
}
/** للتشغيل الدوري: كل الشركات التي لها مستندات بتاريخ انتهاء */
function vendors_docs_tick_all(): int { if (setting('vendors_db_v17', '') !== '1') return 0; $n = 0; foreach (db()->query('SELECT DISTINCT workspace_id FROM vendor_docs WHERE expires IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $w) $n += (int)ai_as_workspace((int)$w, function () use ($w) { return vendors_docs_tick((int)$w); }); return $n; }

/** تنزيل مستند، داخل شركة العضو فقط */
function vendors_doc_send(int $wid, int $id): void
{
    $q = db()->prepare('SELECT file_path, file_name FROM vendor_docs WHERE id = ? AND workspace_id = ?'); $q->execute([$id, $wid]); $d = $q->fetch(); $f = $d ? UPLOADS_DIR . '/rfq/' . $d['file_path'] : '';
    if (!$d || !preg_match('#^' . $wid . '/d_[a-f0-9]{32}\.[a-z0-9]{1,5}$#', (string)$d['file_path']) || !is_file($f)) { http_response_code(404); exit(t('الملف غير موجود.')); }
    header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode(str_replace(["\r", "\n", '"', '/', '\\'], '', (string)$d['file_name']) ?: 'document')); header('Cache-Control: private, no-store'); header('Content-Length: ' . filesize($f)); readfile($f); exit;
}

/** عمليات ملف المورد. null إن لم تكن منها */
function vendors_file_act(string $a, int $wid, int $uid, bool $edit, bool $mgr, bool $rfq, callable $getV): ?array
{
    if (!in_array($a, ['f_note', 'f_note_del', 'f_set', 'f_main', 'f_doc', 'f_doc_edit', 'f_doc_del', 'f_deliv'], true)) return null;
    $no = function (string $m, int $c = 422, string $f = '') { return ['ok' => false, 'error' => $m, '_c' => $c] + ($f !== '' ? ['field' => $f] : []); }; $s = function (string $k, int $n) { return is_scalar($_POST[$k] ?? '') ? mb_substr(trim((string)($_POST[$k] ?? '')), 0, $n) : ''; };
    if (!$edit) return $no(t('دورك يسمح بعرض الموردين فقط. اطلب صلاحية التعديل من مالك الشركة.'), 403);
    $v = $getV((int)($_POST['id'] ?? 0)); if (!$v) return $no(t('الشركة غير موجودة.'), 404); $vid = (int)$v['id']; $back = function () use ($wid, $vid, $uid, $mgr, $rfq, $getV) { return vendors_file($wid, $getV($vid), $uid, $mgr, $rfq); };
    if ($a === 'f_note') { $b = $s('body', 2000); if ($b === '') return $no(t('اكتب الملاحظة أولًا.'));
        if (!ai_lock('vendor_note', $vid, 5)) return $no(t('أعد المحاولة بعد لحظات.'), 409);
        try { $q = db()->prepare('SELECT 1 FROM vendor_notes WHERE workspace_id = ? AND vendor_id = ? AND user_id = ? AND body = ? AND created_at > NOW() - INTERVAL 1 MINUTE'); $q->execute([$wid, $vid, $uid, $b]); $n = 0;
            if (!$q->fetchColumn()) { db()->prepare('INSERT INTO vendor_notes (workspace_id, vendor_id, user_id, body) VALUES (?, ?, ?, ?)')->execute([$wid, $vid, $uid, $b]); $n = vendors_mention($wid, $v, $b, $uid); } } finally { ai_unlock('vendor_note', $vid); } // ضغطتان لا تكتبانها مرتين
        return $back() + ['told' => $n]; }
    if ($a === 'f_note_del') { $q = db()->prepare('DELETE FROM vendor_notes WHERE id = ? AND workspace_id = ? AND vendor_id = ?' . ($mgr ? '' : ' AND user_id = ' . $uid)); $q->execute([(int)($_POST['nid'] ?? 0), $wid, $vid]); return $q->rowCount() ? $back() : $no(t('يحذف الملاحظة من كتبها أو مدير الموردين.'), 403); }
    if ($a === 'f_set') { $k = $s('k', 10);
        if ($k === 'owner') { $o = (int)($_POST['v'] ?? 0); if ($o && !isset(vendors_team($wid)[$o])) return $no(t('هذا العضو لا يملك صلاحية عرض الموردين.')); db()->prepare('UPDATE vendors SET owner_id = ? WHERE id = ? AND workspace_id = ?')->execute([$o ?: null, $vid, $wid]);
            if ($o && $o !== $uid && $o !== (int)$v['owner_id']) notif_add($wid, $o, null, 'vendor', ['أسند إليك %1$s متابعة المورد «%2$s»', (string)(current_user()['name'] ?? ''), (string)$v['name'], '#' . $vid]); }
        elseif ($k === 'terms') { $t = vendors_terms((array)($_POST['v'] ?? [])); if ($t['cur'] !== '' && !preg_match('/^[A-Z]{3}$/', $t['cur'])) return $no(t('اكتب العملة برمزها، مثل SAR.'), 422, 'cur'); db()->prepare('UPDATE vendors SET terms = ? WHERE id = ? AND workspace_id = ?')->execute([array_filter($t) ? json_encode($t, JSON_UNESCAPED_UNICODE) : null, $vid, $wid]); }
        elseif ($k === 'score') { $q = $s('q', 3); if ($q !== 'all' && !in_array($q, VENDORS_SCORES, true)) return $no(t('قيمة غير صالحة.')); $pdo = db(); $pdo->beginTransaction(); $r = $pdo->prepare('SELECT scores, rating FROM vendors WHERE id = ? AND workspace_id = ? FOR UPDATE'); $r->execute([$vid, $wid]); $r = $r->fetch(); $sc = vendors_scores($r['scores'] ?? ''); if ($q === 'all') $sc = []; else $sc[$q] = max(0, min(5, (int)($_POST['v'] ?? 0))); $on = array_filter($sc); $rt = $on ? (int)round(array_sum($on) / count($on)) : 0;
            $pdo->prepare('UPDATE vendors SET scores = ?, rating = ? WHERE id = ? AND workspace_id = ?')->execute([$on ? json_encode($sc) : null, $rt, $vid, $wid]); $pdo->commit(); if ($rt !== (int)$r['rating']) log_activity('vendors.save', '#' . $vid . ' · f:rating'); return $back() + ['rating' => $rt]; }
        else return $no(t('قيمة غير صالحة.')); return $back(); }
    if ($a === 'f_main') { $c = (int)($_POST['cid'] ?? 0); $q = db()->prepare('SELECT is_main FROM vendor_contacts WHERE id = ? AND vendor_id = ? AND workspace_id = ?'); $q->execute([$c, $vid, $wid]); $was = $q->fetchColumn(); if ($was === false) return $no(t('لم يعد هذا الشخص موجودًا.'), 404);
        db()->prepare('UPDATE vendor_contacts SET is_main = (id = ?) WHERE vendor_id = ? AND workspace_id = ?')->execute([(int)$was ? 0 : $c, $vid, $wid]); return ['ok' => true, 'main' => (int)$was ? 0 : $c]; }
    if ($a === 'f_deliv') { if (!$rfq) return $no(t('طلبات التسعير غير متاحة لدورك. اطلبها من مالك الشركة.'), 403); $r = (int)($_POST['rid'] ?? 0); $d = vendors_day($_POST['due'] ?? ''); $g = vendors_day($_POST['got'] ?? ''); if ($d === null || $g === null) return $no(t('اكتب تاريخًا صحيحًا.')); if ($g !== '' && $g > vendors_today()) return $no(t('تاريخ الاستلام لا يكون في المستقبل.'));
        vendors_rfq_sync($wid); $q = db()->prepare('SELECT 1 FROM vendor_rfq_co WHERE rfq_id = ? AND vendor_id = ? AND workspace_id = ? AND award = 1'); $q->execute([$r, $vid, $wid]); if (!$q->fetchColumn()) return $no(t('لم تعد هذه الشركة فائزة بالطلب.'), 409);
        db()->prepare('INSERT INTO vendor_deliv (rfq_id, vendor_id, workspace_id, due, got) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE due = VALUES(due), got = VALUES(got)')->execute([$r, $vid, $wid, $d ?: null, $g ?: null]); return $back(); }
    // المستندات
    $kind = $s('kind', 10); $ex = vendors_day($_POST['expires'] ?? ''); $ti = $s('title', 160);
    if ($a !== 'f_doc_del') { if (!isset(vendors_doc_kinds()[$kind])) return $no(t('اختر نوع المستند.'), 422, 'kind'); if ($ex === null) return $no(t('اكتب تاريخًا صحيحًا.'), 422, 'expires'); }
    if ($a === 'f_doc') { $f = $_FILES['file'] ?? null; $mx = vendors_q_max_mb(); if (!is_array($f) || is_array($f['error'] ?? null) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name']) || $f['size'] > $mx * 1048576) return $no(t('تعذّر رفع الملف. الحد الأقصى لحجمه %s ميجابايت.', $mx), 422, 'file');
        $nm = mb_substr(basename((string)$f['name']), 0, 200); $x = strtolower(pathinfo($nm, PATHINFO_EXTENSION)); if (!in_array($x, VENDORS_DOC_EXT, true)) return $no(t('نوع الملف غير مدعوم. ارفع PDF أو Excel أو Word أو صورة.'), 422, 'file');
        $q = db()->prepare('SELECT COUNT(*) FROM vendor_docs WHERE workspace_id = ? AND vendor_id = ?'); $q->execute([$wid, $vid]); if ((int)$q->fetchColumn() >= 50) return $no(t('الحد الأقصى 50 مستندًا لكل شركة.'));
        $dir = UPLOADS_DIR . '/rfq/' . $wid; if (!is_dir($dir)) @mkdir($dir, 0775, true); $rel = $wid . '/d_' . bin2hex(random_bytes(16)) . '.' . $x; if (!@move_uploaded_file((string)$f['tmp_name'], UPLOADS_DIR . '/rfq/' . $rel)) return $no(t('تعذّر حفظ الملف.'), 500);
        db()->prepare('INSERT INTO vendor_docs (workspace_id, vendor_id, user_id, kind, title, file_path, file_name, size, expires) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute([$wid, $vid, $uid, $kind, $ti !== '' ? $ti : vendors_doc_kinds()[$kind], $rel, $nm, (int)$f['size'], $ex ?: null]); log_activity('vendors.doc', '#' . $vid); return $back(); }
    $q = db()->prepare('SELECT * FROM vendor_docs WHERE id = ? AND workspace_id = ? AND vendor_id = ?'); $q->execute([(int)($_POST['did'] ?? 0), $wid, $vid]); $d = $q->fetch(); if (!$d) return $no(t('لم يعد هذا المستند موجودًا.'), 404); if (!$mgr && (int)$d['user_id'] !== $uid) return $no(t('يعدّل المستند من رفعه أو مدير الموردين.'), 403);
    if ($a === 'f_doc_edit') { db()->prepare('UPDATE vendor_docs SET kind = ?, title = ?, expires = ?, told = IF(expires <=> ?, told, 0) WHERE id = ?')->execute([$kind, $ti !== '' ? $ti : vendors_doc_kinds()[$kind], $ex ?: null, (string)$d['expires'] === $ex ? ($ex ?: null) : '1000-01-01', (int)$d['id']]); return $back(); }
    db()->prepare('DELETE FROM vendor_docs WHERE id = ?')->execute([(int)$d['id']]); if (preg_match('#^' . $wid . '/d_[a-f0-9]{32}\.[a-z0-9]{1,5}$#', (string)$d['file_path'])) @unlink(UPLOADS_DIR . '/rfq/' . $d['file_path']); log_activity('vendors.doc_del', '#' . $vid); return $back();
}
/** نصوص ملف المورد للمتصفح */
function vendors_file_words(): array
{
    return ['kinds' => vendors_doc_kinds(), 'done' => t('اكتمال الملف'), 'full' => t('ملف الشركة مكتمل.'), 'miss' => ['domain' => t('الدومين'), 'email' => t('الإيميل'), 'phone' => t('الهاتف'), 'country' => t('الدولة'), 'services' => t('الخدمات والمنتجات'), 'ppl' => t('شخص تواصل'), 'scores' => t('التقييم'), 'terms' => t('شروط التعامل'), 'docs' => t('المستندات'), 'owner' => t('المسؤول')], 'add' => t('أضف: %s'),
        'perf' => t('الأداء'), 'speed' => t('متوسط سرعة الرد'), 'rate' => t('نسبة الرد'), 'win' => t('نسبة الفوز'), 'ontime' => t('تسليم في الموعد'), 'hours' => t('%s ساعة'), 'daysN' => t('%s يوم'), 'under' => t('أقل من ساعة'), 'of' => t('%1$s من %2$s'), 'noPerf' => t('يظهر الأداء بعد أول طلب تسعير يصل الشركة.'), 'deliv' => t('مواعيد التسليم'), 'due' => t('الموعد المتفق عليه'), 'got' => t('تاريخ الاستلام'), 'delivOk' => t('حُفظ موعد التسليم.'),
        'scores' => t('التقييم المفصل'), 'sc' => ['q' => t('الجودة'), 'p' => t('السعر'), 'c' => t('الالتزام'), 'm' => t('سهولة التواصل')], 'scH' => t('التقييم العام هو متوسط ما قيّمته هنا.'), 'star' => t('%1$s: %2$s من 5'), 'terms' => t('شروط التعامل'), 'tm' => ['pay' => t('شروط الدفع'), 'cur' => t('العملة'), 'moq' => t('أقل كمية'), 'lead' => t('مدة التوريد المعتادة')], 'tmPh' => ['pay' => t('مثل: 30 يومًا بعد الفاتورة'), 'cur' => 'SAR', 'moq' => t('مثل: 10 وحدات'), 'lead' => t('مثل: أسبوعان')], 'save' => t('حفظ'), 'saved' => t('تم الحفظ'), 'cancel' => t('إلغاء'), 'owner' => t('المسؤول عن المورد'), 'noOwner' => t('بلا مسؤول'),
        'docs' => t('المستندات'), 'addDoc' => t('أضف مستندًا'), 'noDocs' => t('أضف السجل التجاري والشهادات والعقود، وسننبهك قبل انتهائها بـ30 يومًا.'), 'kind' => t('النوع'), 'title' => t('الاسم'), 'file' => t('الملف'), 'exp' => t('تاريخ الانتهاء'), 'opt' => t('اختياري'), 'left' => t('ينتهي بعد %s يوم'), 'today' => t('ينتهي اليوم'), 'late' => t('انتهى في %s'), 'till' => t('حتى %s'), 'dl' => t('تنزيل %s'), 'edit' => t('تعديل'), 'del' => t('حذف'), 'delDoc' => t('حذف «%s» نهائيًا؟ لا يمكن استعادة الملف.'), 'up' => t('جارٍ الرفع…'),
        'tl' => t('السجل'), 'f' => ['' => t('الكل'), 'note' => t('الملاحظات'), 'rfq' => t('التسعير'), 'edit' => t('التعديلات')], 'note' => t('ملاحظة للفريق'), 'notePh' => t('اكتب ملاحظة. اكتب @ لذكر زميل.'), 'addNote' => t('أضف الملاحظة'), 'told' => t('حُفظت الملاحظة، ووصل إشعار إلى: %s.'), 'noTl' => t('لا يوجد شيء هنا بعد.'), 'delNote' => t('حذف هذه الملاحظة؟'), 'more' => t('عرض المزيد'), 'sim' => t('شركات مشابهة'), 'simN' => t('خدمات مشتركة: %s'),
        'main' => t('جهة التواصل الأساسية'), 'mkMain' => t('اجعل %s جهة التواصل الأساسية'), 'call' => t('اتصال'), 'mail' => t('إيميل'), 'rfq' => t('طلب تسعير'), 'err' => t('تعذّر التحميل.'), 'retry' => t('أعد المحاولة')];
}
/** الشركة مُسحت نهائيًا: تُمسح ملاحظاتها ومستنداتها وملفاتها */
function vendors_file_purge(int $wid, int $vid): void
{
    $q = db()->prepare('SELECT 1 FROM vendors WHERE id = ?'); $q->execute([$vid]); if ($q->fetchColumn()) return; // استُعيدت أو أخذ رقمها سجل آخر
    $q = db()->prepare('SELECT file_path FROM vendor_docs WHERE workspace_id = ? AND vendor_id = ?'); $q->execute([$wid, $vid]); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $p) if (preg_match('#^' . $wid . '/d_[a-f0-9]{32}\\.[a-z0-9]{1,5}$#', (string)$p)) @unlink(UPLOADS_DIR . '/rfq/' . $p);
    foreach (['vendor_notes', 'vendor_docs', 'vendor_deliv'] as $t) db()->prepare("DELETE FROM $t WHERE workspace_id = ? AND vendor_id = ?")->execute([$wid, $vid]);
}
