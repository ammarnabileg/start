<?php
/** التسعير والمقارنة: ترتيب العروض بالوزن، وتوحيد العملة، والترسية على أكثر من شركة، والاعتماد، والتذكير، والقوالب، ورابط المورّد */

const VRQ_CURS = ['SAR', 'USD', 'EUR', 'AED', 'EGP', 'KWD', 'QAR', 'BHD', 'OMR', 'GBP'];

function vendors_db16(): void
{
    vendors_db15(); if (setting('vendors_db_v18', '') === '1') return;
    ai_lock('vendors_db', 0, 20); unset($GLOBALS['__settings']); if (setting('vendors_db_v18', '') === '1') { ai_unlock('vendors_db', 0); return; }
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_rfq_ask (rfq_id INT UNSIGNED NOT NULL PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL, pick TEXT NOT NULL, state VARCHAR(8) NOT NULL DEFAULT \'wait\', note VARCHAR(300) NULL, by_id INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, done_at DATETIME NULL, INDEX w (workspace_id, state)) DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_rfq_tpl (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL, name VARCHAR(120) NOT NULL, items MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, INDEX w (workspace_id)) DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_rfq_pub (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, rfq_id INT UNSIGNED NOT NULL, vendor_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NULL, token_hash CHAR(64) NOT NULL, token_enc VARCHAR(400) NOT NULL, lang CHAR(2) NOT NULL DEFAULT \'en\', data MEDIUMTEXT NULL, expires_at DATETIME NOT NULL, opened_at DATETIME NULL, sent_at DATETIME NULL, revoked_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY tk (token_hash), INDEX rv (rfq_id, vendor_id)) DEFAULT CHARSET=utf8mb4');
    save_setting('vendors_db_v18', '1'); ai_unlock('vendors_db', 0);
}

/* ---------- الإعدادات: الأوزان والعملة والاعتماد ورابط المورّد ---------- */
/** سعر العملة التقريبي بعملة المقارنة، ما لم يكتب مدير الموردين سعرًا بنفسه */
function vrq_set(int $wid): array
{
    $s = json_decode((string)setting('vendor_rfq_set_' . $wid, ''), true) ?: []; $base = in_array($s['base'] ?? '', VRQ_CURS, true) ? $s['base'] : 'SAR'; $m = mi_rates(); $r = [];
    foreach (VRQ_CURS as $c) { $own = (float)($s['rates'][$c] ?? 0); $r[$c] = $c === $base ? 1.0 : ($own > 0 ? $own : round($m[$c] / $m[$base], 5)); }
    $w = []; foreach (['p' => 60, 'l' => 20, 'q' => 20] as $k => $d) $w[$k] = max(0, min(100, (int)($s['w'][$k] ?? $d))); if (!array_sum($w)) $w = ['p' => 60, 'l' => 20, 'q' => 20];
    return ['base' => $base, 'rates' => $r, 'own' => array_values(array_intersect(array_keys((array)($s['rates'] ?? [])), VRQ_CURS)), 'w' => $w, 'appr' => !empty($s['appr']) ? 1 : 0, 'link' => !empty($s['link']) ? 1 : 0];
}
function vrq_set_save(int $wid, array $d): string
{
    $base = strtoupper((string)(is_scalar($d['base'] ?? '') ? $d['base'] ?? '' : '')); if (!in_array($base, VRQ_CURS, true)) return t('اختر عملة المقارنة.');
    $w = []; foreach (['p', 'l', 'q'] as $k) { $v = $d['w'][$k] ?? ''; if (!is_scalar($v) || !preg_match('/^\d{1,3}$/', (string)$v) || (int)$v > 100) return t('اكتب كل وزن رقمًا من 0 إلى 100.'); $w[$k] = (int)$v; } if (!array_sum($w)) return t('اجعل وزنًا واحدًا على الأقل أكبر من صفر.');
    $m = mi_rates(); $r = []; foreach (VRQ_CURS as $c) { $v = trim((string)(is_scalar($d['rates'][$c] ?? '') ? $d['rates'][$c] ?? '' : '')); if ($c === $base || $v === '') continue; if (!is_numeric($v) || (float)$v <= 0 || (float)$v > 100000) return t('سعر صرف %s غير صحيح. اكتبه مثل 3.75', $c); if (abs((float)$v - round($m[$c] / $m[$base], 5)) > 0.000005) $r[$c] = round((float)$v, 5); }
    save_setting('vendor_rfq_set_' . $wid, json_encode(['base' => $base, 'w' => $w, 'rates' => $r, 'appr' => empty($d['appr']) ? 0 : 1, 'link' => empty($d['link']) ? 0 : 1])); return '';
}

/* ---------- ترتيب العروض ---------- */
/** مدة التوريد المكتوبة إلى أيام، أو null إن لم تُفهم. المدى يُحسب بأطوله */
function vrq_days($s): ?float
{
    $s = mb_strtolower(strtr((string)$s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9'])); if (trim($s) === '') return null;
    if (preg_match('/in stock|ex[- ]?stock|متوفر|متاح|فوري/u', $s)) return 1.0;
    $u = preg_match('/month|شهر|أشهر|اشهر|شهور/u', $s) ? 30 : (preg_match('/week|wk|أسبوع|اسبوع|أسابيع|اسابيع/u', $s) ? 7 : (preg_match('/day|يوم|أيام|ايام/u', $s) || preg_match('/^\s*\d+(\s*[-–]\s*\d+)?\s*$/u', $s) ? 1 : 0));
    if (!$u || !preg_match_all('/\d+(?:\.\d+)?/', $s, $m)) { $two = $u && preg_match('/شهرين|شهران|أسبوعين|اسبوعين|أسبوعان|يومين|يومان/u', $s); return $u ? ($two ? $u * 2.0 : (float)$u) : null; }
    $n = max(array_map('floatval', array_slice($m[0], 0, 2))); return $n > 0 && $n * $u <= 1500 ? $n * $u : null;
}
/** بنود الطلب التي طُلبت من هذه الشركة (نفس مطابقة الصفحة) */
/** $strict للصفحة العامة: إن لم نعرف بنود الشركة يقينًا نعيد قائمة فارغة، فلا ترى بندًا طُلب من غيرها */
function vrq_items_of(array $all, array $c, bool $strict = false): array
{
    $ix = []; foreach ((array)($c['items'] ?? []) as $nm) { $hit = false; foreach ($all as $i => $it) if (!in_array($i, $ix, true) && mb_substr((string)($it['item'] ?? ''), 0, 200) === (string)$nm) { $ix[] = $i; $hit = true; break; } if (!$hit) return $strict ? [] : array_keys($all); }
    return $ix ?: ($strict ? [] : array_keys($all));
}
/** نقاط كل عرض من 100: السعر بعملة المقارنة، ومدة التوريد، وتقييم الشركة. ما لا نعرفه يأخذ نصف النقاط ونصرّح به */
function vrq_rank(int $wid, array $all, array $rs, array $quotes, array $set): array
{
    $ids = array_map(function ($c) { return (int)($c['id'] ?? 0); }, $rs); $qs = []; if ($ids) { $q = db()->query('SELECT id, rating, scores FROM vendors WHERE workspace_id = ' . $wid . ' AND id IN (' . implode(',', $ids) . ')'); foreach ($q->fetchAll() as $v) { $s = array_filter(vendors_scores($v['scores'])); $qs[(int)$v['id']] = isset($s['q']) ? (float)$s['q'] : (float)$v['rating']; } }
    $ln = []; foreach ($quotes as $x) if (!isset($ln[$x['cid']])) $ln[$x['cid']] = array_column(array_filter($x['items'], function ($l) { return ($l['p'] ?? '') !== ''; }), 'p', 'i');
    $o = []; $minP = $minL = null;
    foreach ($rs as $c) { $id = (int)($c['id'] ?? 0); if (($c['reply'] ?? '') !== 'replied' || !isset($c['price']) || (float)$c['price'] <= 0) continue; $cur = strtoupper((string)($c['cur'] ?? '')) ?: 'SAR'; $k = $set['rates'][$cur] ?? 0; $need = vrq_items_of($all, $c); $got = count(array_intersect($need, array_keys($ln[$id] ?? [])));
        $o[$id] = ['base' => $k ? round((float)$c['price'] * $k, 2) : null, 'cur' => $cur, 'days' => vrq_days($c['lead'] ?? ''), 'q' => $qs[$id] ?? 0, 'need' => count($need), 'got' => $got, 'full' => !$got || $got >= count($need)]; }
    foreach ($o as $x) if ($x['full']) { if ($x['base'] !== null && ($minP === null || $x['base'] < $minP)) $minP = $x['base']; if ($x['days'] !== null && ($minL === null || $x['days'] < $minL)) $minL = $x['days']; }
    $W = array_sum($set['w']); $best = 0; $top = -1; $n = 0;
    foreach ($o as $id => &$x) { $p = $x['base'] !== null && $minP ? min(100, 100 * $minP / $x['base']) : 50; $l = $x['days'] !== null && $minL ? min(100, 100 * $minL / $x['days']) : 50; $q = $x['q'] > 0 ? 20 * $x['q'] : 50; $x['pt'] = ['p' => (int)round($p), 'l' => (int)round($l), 'q' => (int)round($q)];
        $x['score'] = (int)round(($p * $set['w']['p'] + $l * $set['w']['l'] + $q * $set['w']['q']) / $W); if (!$x['full'] || $x['base'] === null) continue; $n++; if ($x['score'] > $top || ($x['score'] === $top && $x['base'] < $o[$best]['base'])) { $top = $x['score']; $best = $id; } } unset($x);
    return ['of' => $o, 'best' => $n > 1 ? $best : 0];
}
/** أرخص شركة لكل بند بعملة المقارنة: [رقم البند => [الشركة, السعر الموحّد]] */
function vrq_split(array $rs, array $quotes, array $set): array
{
    $ok = []; foreach ($rs as $c) if (($c['reply'] ?? '') === 'replied') $ok[(int)$c['id']] = 1; $o = []; $seen = [];
    foreach ($quotes as $x) { if (isset($seen[$x['cid']]) || !isset($ok[$x['cid']])) continue; $seen[$x['cid']] = 1; $k = $set['rates'][$x['cur'] ?: 'SAR'] ?? 0; if (!$k) continue; foreach ($x['items'] as $l) { if (($l['p'] ?? '') === '' || (float)$l['p'] <= 0) continue; $b = (float)$l['p'] * $k; if (!isset($o[$l['i']]) || $b < $o[$l['i']][1]) $o[$l['i']] = [$x['cid'], round($b, 3)]; } }
    ksort($o); return $o;
}

/* ---------- الترسية والاعتماد ---------- */
/** يطبّق الترسية: ['cid' => شركة] للطلب كله، أو ['sp' => [رقم البند => شركة]] مقسّمة. يعيد نتيجة الحفظ، أو نص الخطأ */
function vrq_award(int $wid, int $rid, array $pick)
{
    $q = db()->prepare("SELECT items FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND status <> 'draft'"); $q->execute([$rid, $wid]); $its = $q->fetchColumn(); if ($its === false) return t('الطلب غير موجود.'); $all = json_decode((string)$its, true) ?: []; $why = '';
    $by = []; if (!empty($pick['cid'])) $by[(int)$pick['cid']] = null; else foreach ((array)($pick['sp'] ?? []) as $i => $c) if (isset($all[(int)$i]) && (int)$c) $by[(int)$c][] = (int)$i; if (!$by) return t('اختر شركة لبند واحد على الأقل.');
    $ed = vendors_rfq_edit($wid, $rid, function (array &$rs, string &$st) use ($by, &$why) {
        $ok = []; foreach ($rs as $x) if (!empty($x['ok']) && ($x['reply'] ?? '') !== 'declined') $ok[(int)$x['id']] = 1; if (array_diff_key($by, $ok)) { $why = t('إحدى الشركات المختارة اعتذرت أو لم يصلها الطلب.'); return false; }
        foreach ($rs as $k => $x) { $id = (int)($x['id'] ?? 0); unset($rs[$k]['awd']); $rs[$k]['award'] = array_key_exists($id, $by); if ($rs[$k]['award']) { $rs[$k]['reply'] = 'replied'; if ($by[$id] !== null && count($by) > 1) { sort($by[$id]); $rs[$k]['awd'] = $by[$id]; } } }
        $st = 'won'; return true; });
    if (!$ed) return $why ?: t('الطلب غير موجود.'); foreach (array_keys($by) as $c) log_activity('vendors.rfq_award', '#' . $rid . ' · ' . $c . ' · 1'); return $ed;
}
function vrq_managers(int $wid): array
{
    $q = db()->prepare("SELECT user_id, role FROM workspace_users WHERE workspace_id = ? AND status = 'active'"); $q->execute([$wid]); $o = [];
    foreach ($q->fetchAll() as $r) if ($r['role'] === 'owner' || in_array('vendors.manage', role_permissions((string)$r['role']), true)) $o[] = (int)$r['user_id']; return $o;
}
/** يطلب العضو اعتماد ترسية. الطلب نفسه مرتين لا يكرر الإشعار */
function vrq_ask(int $wid, int $rid, array $pick, int $uid, string $title): void
{
    $pj = json_encode(!empty($pick['cid']) ? ['cid' => (int)$pick['cid']] : ['sp' => (object)array_map('intval', (array)$pick['sp'])]);
    $up = db()->prepare("INSERT INTO vendor_rfq_ask (rfq_id, workspace_id, user_id, pick, state) VALUES (?, ?, ?, ?, 'wait') ON DUPLICATE KEY UPDATE created_at = IF(pick = VALUES(pick) AND state = 'wait', created_at, NOW()), user_id = IF(pick = VALUES(pick) AND state = 'wait', user_id, VALUES(user_id)), note = NULL, by_id = NULL, done_at = NULL, state = 'wait', pick = VALUES(pick)"); $up->execute([$rid, $wid, $uid, $pj]);
    if (!$up->rowCount()) return; foreach (vrq_managers($wid) as $m) if ($m !== $uid) notif_add($wid, $m, null, 'vendor', ['يطلب %1$s اعتماد ترسية «%2$s»', (string)(current_user()['name'] ?? ''), $title, '~' . $rid]); log_activity('vendors.rfq_ask', '#' . $rid);
}
function vrq_ask_get(int $wid, int $rid): ?array
{
    $q = db()->prepare('SELECT a.*, u.name FROM vendor_rfq_ask a LEFT JOIN users u ON u.id = a.user_id WHERE a.rfq_id = ? AND a.workspace_id = ?'); $q->execute([$rid, $wid]); $r = $q->fetch(); if (!$r) return null;
    $p = json_decode((string)$r['pick'], true) ?: []; return ['uid' => (int)$r['user_id'], 'by' => (string)$r['name'], 'state' => (string)$r['state'], 'note' => (string)$r['note'], 'at' => (string)$r['created_at'], 'cid' => (int)($p['cid'] ?? 0), 'sp' => (object)($p['sp'] ?? [])];
}
/** قرار المدير. الحجز أولًا: مديران معًا لا يقرران مرتين */
function vrq_decide(int $wid, int $rid, bool $yes, string $note, int $uid, string $title)
{
    $a = vrq_ask_get($wid, $rid); if (!$a || $a['state'] !== 'wait') return t('لا يوجد طلب اعتماد مفتوح. حدّث الصفحة.');
    $up = db()->prepare("UPDATE vendor_rfq_ask SET state = ?, note = ?, by_id = ?, done_at = NOW() WHERE rfq_id = ? AND workspace_id = ? AND state = 'wait'"); $up->execute([$yes ? 'yes' : 'no', $note ?: null, $uid, $rid, $wid]); if (!$up->rowCount()) return t('لا يوجد طلب اعتماد مفتوح. حدّث الصفحة.');
    $ed = null; if ($yes) { $ed = vrq_award($wid, $rid, $a['cid'] ? ['cid' => $a['cid']] : ['sp' => (array)$a['sp']]); if (!is_array($ed)) { db()->prepare("UPDATE vendor_rfq_ask SET state = 'wait', by_id = NULL, done_at = NULL WHERE rfq_id = ? AND workspace_id = ?")->execute([$rid, $wid]); return $ed; } }
    else log_activity('vendors.rfq_no', '#' . $rid);
    if ($a['uid'] !== $uid) notif_add($wid, $a['uid'], null, 'vendor', $note !== '' ? [$yes ? 'اعتُمدت ترسية «%1$s»: %2$s' : 'رُفضت ترسية «%1$s»: %2$s', $title, $note, '~' . $rid] : [$yes ? 'اعتُمدت ترسية «%1$s»' : 'رُفضت ترسية «%1$s»', $title, '~' . $rid]);
    return $ed ?: true;
}

/* ---------- القوالب ونسخ طلب قديم وسجل الأسعار ---------- */
function vrq_items(array $a): array { $o = []; foreach (array_slice($a, 0, 200) as $x) if (is_array($x) && ($n = mb_substr(trim((string)($x['item'] ?? '')), 0, 300)) !== '') $o[] = ['item' => $n, 'qty' => mb_substr((string)($x['qty'] ?? ''), 0, 60), 'spec' => mb_substr((string)($x['spec'] ?? ''), 0, 600)]; return $o; }
function vrq_tpls(int $wid, int $uid, bool $mgr): array
{
    $q = db()->prepare('SELECT t.*, u.name by_name FROM vendor_rfq_tpl t LEFT JOIN users u ON u.id = t.user_id WHERE t.workspace_id = ? ORDER BY t.name LIMIT 100'); $q->execute([$wid]);
    return array_map(function ($r) use ($uid, $mgr) { $i = json_decode((string)$r['items'], true) ?: []; return ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'n' => count($i), 'top' => array_slice(array_column($i, 'item'), 0, 3), 'by' => (string)$r['by_name'], 'del' => $mgr || (int)$r['user_id'] === $uid]; }, $q->fetchAll());
}
/** مسودة جديدة من بنود جاهزة، ومعها الشركات نفسها إن نُسخ طلب قديم. لا يُرسل منها شيء قبل مراجعة المستخدم */
function vrq_draft(int $wid, int $uid, array $items, string $title, array $rs = []): int
{
    $vs = []; $ids = array_filter(array_map(function ($c) { return empty($c['ok']) ? 0 : (int)$c['id']; }, $rs));
    if ($ids) foreach (db()->query("SELECT v.id, v.name, v.domain, v.status, v.services, (v.email IS NOT NULL AND v.email <> '') OR EXISTS (SELECT 1 FROM vendor_contacts c WHERE c.vendor_id = v.id AND c.email <> '') reach FROM vendors v WHERE v.workspace_id = $wid AND v.id IN (" . implode(',', $ids) . ')')->fetchAll() as $v) $vs[(int)$v['id']] = ['id' => (int)$v['id'], 'name' => (string)$v['name'], 'domain' => (string)$v['domain'], 'status' => (string)$v['status'], 'reach' => (int)$v['reach'], 'brand' => false, 'dists' => [], 'svc' => vendors_svc_names($v['services']), 'mine' => true];
    $its = []; $sel = []; $nv = 0; foreach ($items as $i => $x) { $u = 'i' . ($i + 1); $l = []; foreach ($rs as $c) if (isset($vs[(int)$c['id']]) && in_array($i, vrq_items_of($items, $c), true)) { $l[] = $vs[(int)$c['id']]; $sel[$u][(int)$c['id']] = true; $nv++; } $its[] = $x + ['services' => [], 'vendors' => $l, 'uid' => $u]; }
    $st = ['J' => ['o' => ['title' => $title, 'client' => '', 'deadline' => ''], 'dl0' => '', 'title' => $title, 'client' => '', 'deadline' => '', 'file' => '', 'tok' => '', 'nv' => $nv, 'items' => $its], 'sel' => (object)$sel, 'C' => new stdClass(), 'G' => null, 'order' => []];
    db()->prepare("INSERT INTO vendor_rfqs (workspace_id, user_id, title, items, results, status, step, state) VALUES (?, ?, ?, ?, '[]', 'draft', 'items', ?)")->execute([$wid, $uid ?: null, $title ?: null, json_encode($items, JSON_UNESCAPED_UNICODE), json_encode($st, JSON_UNESCAPED_UNICODE)]); return (int)db()->lastInsertId();
}
/** كل سعر وحدة سُجّل للبند نفسه في كل الطلبات، من الأقدم إلى الأحدث */
function vrq_history(int $wid, string $item, array $set): array
{
    $tok = function ($s) { $a = array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower((string)$s)), fn($x) => $x !== ''))); sort($a); return implode(' ', $a); }; $w = $tok($item); if ($w === '') return [];
    $q = db()->prepare("SELECT q.vendor_id, q.items ql, q.cur, q.created_at, r.id rid, r.items rl, r.title, v.name FROM vendor_rfq_quotes q JOIN vendor_rfqs r ON r.id = q.rfq_id AND r.workspace_id = q.workspace_id LEFT JOIN vendors v ON v.id = q.vendor_id AND v.workspace_id = q.workspace_id WHERE q.workspace_id = ? AND q.items IS NOT NULL AND q.items <> '[]' ORDER BY q.id DESC LIMIT 1500"); $q->execute([$wid]); $o = [];
    foreach ($q->fetchAll() as $r) { $all = json_decode((string)$r['rl'], true) ?: []; foreach (json_decode((string)$r['ql'], true) ?: [] as $l) { $p = (float)($l['p'] ?? 0); if ($p <= 0 || $tok($all[(int)($l['i'] ?? -1)]['item'] ?? '') !== $w) continue; $c = (string)$r['cur'] ?: 'SAR'; $k = $set['rates'][$c] ?? 0; $o[] = ['at' => substr((string)$r['created_at'], 0, 19), 'day' => fmt_date((string)$r['created_at'], 'Y-m-d'), 'co' => (string)$r['name'], 'p' => $p, 'cur' => $c, 'b' => $k ? round($p * $k, 3) : null, 'rid' => (int)$r['rid'], 't' => (string)$r['title']]; } if (count($o) >= 200) break; }
    return array_reverse($o);
}

/* ---------- رابط المورّد لكتابة أسعاره دون حساب ---------- */
function vrq_pub_url(array $l): string { $t = decrypt_secret((string)$l['token_enc']); return $t === '' ? '' : clean_url(rtrim(base_url(), '/') . '/' . url('vendor_quote', ['t' => $t])); }
function vrq_pub_list(int $wid, int $rid): array
{
    $q = db()->prepare('SELECT *, expires_at < NOW() late FROM vendor_rfq_pub WHERE workspace_id = ? AND rfq_id = ? AND revoked_at IS NULL ORDER BY id'); $q->execute([$wid, $rid]); $o = [];
    foreach ($q->fetchAll() as $l) $o[(int)$l['vendor_id']] = ['url' => (int)$l['late'] ? '' : vrq_pub_url($l), 'exp' => fmt_date((string)$l['expires_at'], 'Y-m-d'), 'late' => (bool)$l['late'], 'seen' => $l['opened_at'] ? fmt_date((string)$l['opened_at'], 'Y-m-d H:i') : '', 'sent' => $l['sent_at'] ? fmt_date((string)$l['sent_at'], 'Y-m-d H:i') : ''];
    return $o;
}
/** رابط واحد لكل شركة في الطلب. رابط جديد يوقف السابق */
function vrq_pub_make(int $wid, int $rid, int $cid, int $days, int $uid): string
{
    $q = db()->prepare("SELECT items, results, status FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND status <> 'draft'"); $q->execute([$rid, $wid]); $r = $q->fetch(); if (!$r) return t('الطلب غير موجود.'); if (!in_array($r['status'], ['waiting', 'quoted'], true)) return t('أُغلق هذا الطلب، فلا يستقبل أسعارًا جديدة.');
    $me = array_values(array_filter(json_decode((string)$r['results'], true) ?: [], function ($c) use ($cid) { return (int)($c['id'] ?? 0) === $cid && !empty($c['ok']); })); if (!$me) return t('لم يصل الطلب إلى هذه الشركة.');
    if (!vrq_items_of(json_decode((string)$r['items'], true) ?: [], $me[0], true)) return t('عُدّلت أسماء البنود في رسالة هذه الشركة، فلا يمكن إنشاء رابط لها. اطلب أسعارها بالبريد.');
    $t = bin2hex(random_bytes(20)); db()->prepare('UPDATE vendor_rfq_pub SET revoked_at = NOW() WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ? AND revoked_at IS NULL')->execute([$wid, $rid, $cid]);
    db()->prepare('INSERT INTO vendor_rfq_pub (workspace_id, rfq_id, vendor_id, user_id, token_hash, token_enc, expires_at) VALUES (?, ?, ?, ?, ?, ?, NOW() + INTERVAL ' . max(1, min(60, $days)) . ' DAY)')->execute([$wid, $rid, $cid, $uid, hash('sha256', $t), encrypt_secret($t)]); log_activity('vendors.rfq_link', '#' . $rid . ' · ' . $cid); return '';
}
/** الرابط بكل ما يحتاجه المورّد فقط: لا اسم العميل ولا الشركات الأخرى ولا أسعارها */
function vrq_pub_get(string $t): ?array
{
    if (!preg_match('/^[a-f0-9]{40}$/', $t)) return null; vendors_db16();
    $q = db()->prepare("SELECT l.*, l.expires_at < NOW() late, r.items, r.results, r.status, r.deadline, r.user_id owner, r.title, w.name co, w.status ws FROM vendor_rfq_pub l JOIN vendor_rfqs r ON r.id = l.rfq_id AND r.workspace_id = l.workspace_id JOIN workspaces w ON w.id = l.workspace_id WHERE l.token_hash = ? AND l.revoked_at IS NULL"); $q->execute([hash('sha256', $t)]); $l = $q->fetch(); if (!$l) return null;
    $c = null; foreach (json_decode((string)$l['results'], true) ?: [] as $x) if ((int)($x['id'] ?? 0) === (int)$l['vendor_id']) $c = $x; if (!$c) return null; $all = json_decode((string)$l['items'], true) ?: []; $its = []; foreach (vrq_items_of($all, $c, true) as $i) $its[$i] = $all[$i]; if (!$its) return null;
    return ['l' => $l, 'items' => $its, 'subject' => (string)($c['subject'] ?? ''), 'name' => (string)($c['name'] ?? ''), 'open' => in_array($l['status'], ['waiting', 'quoted'], true), 'late' => (bool)$l['late'], 'data' => json_decode((string)$l['data'], true) ?: []];
}
/** أسعار كتبها المورّد من الرابط. يعيد نص الخطأ أو '' */
function vrq_pub_save(array $p, array $d): string
{
    $l = $p['l']; $wid = (int)$l['workspace_id']; $rid = (int)$l['rfq_id']; $cid = (int)$l['vendor_id']; $s = function ($k, $m) use ($d) { return mb_substr(trim((string)(is_scalar($d[$k] ?? '') ? $d[$k] ?? '' : '')), 0, $m); };
    $cur = strtoupper($s('cur', 3)); if (!in_array($cur, VRQ_CURS, true)) return t('اختر العملة.'); $ln = []; $any = false;
    foreach ($p['items'] as $i => $it) { $v = $d['p'][$i] ?? ''; $v = is_scalar($v) ? trim((string)$v) : ''; $n = $d['n'][$i] ?? ''; $n = mb_substr(trim(is_scalar($n) ? (string)$n : ''), 0, 200); $pr = vendors_price($v, $cur); if ($pr === null || ($pr !== '' && (float)$pr <= 0)) return t('سعر البند «%s» غير واضح. اكتبه مثل 1234.50', mb_substr((string)$it['item'], 0, 60)); if ($pr !== '') $any = true; if ($pr !== '' || $n !== '') $ln[] = ['i' => $i, 'p' => $pr, 'n' => $n]; }
    if (!$any) return t('اكتب سعر بند واحد على الأقل.'); $lead = $s('lead', 40); $valid = $s('valid', 60);
    if (!ai_lock('vrq_pub', (int)$l['id'], 5)) return t('يُحفظ عرضك الآن. انتظر لحظات.');
    try { $r = vendors_q_save($wid, $rid, $cid, ['items' => $ln, 'cur' => $cur, 'lead' => $lead, 'valid' => $valid, 'total' => '']); if (!$r) return t('أُغلق هذا الطلب، فلا يستقبل أسعارًا جديدة.');
        $first = !$l['sent_at']; db()->prepare('UPDATE vendor_rfq_pub SET data = ?, sent_at = NOW() WHERE id = ?')->execute([json_encode(['items' => $ln, 'cur' => $cur, 'lead' => $lead, 'valid' => $valid], JSON_UNESCAPED_UNICODE), (int)$l['id']]);
        notif_add($wid, (int)$l['owner'] ?: (int)$l['user_id'], null, 'vendor', [$first ? 'أرسلت «%1$s» أسعارها لطلب «%2$s»' : 'عدّلت «%1$s» أسعارها لطلب «%2$s»', $p['name'], (string)$l['title'], '~' . $rid]);
    } finally { ai_unlock('vrq_pub', (int)$l['id']); } return '';
}

/* ---------- ما تعرضه نافذة الطلب ---------- */
function vrq_info(int $wid, int $rid, int $uid, bool $mgr): ?array
{
    $q = db()->prepare("SELECT items, results, status, sender, user_id FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND status <> 'draft'"); $q->execute([$rid, $wid]); $r = $q->fetch(); if (!$r) return null;
    $all = json_decode((string)$r['items'], true) ?: []; $rs = json_decode((string)$r['results'], true) ?: []; $set = vrq_set($wid); $qs = vendors_q_list($wid, $rid); $rem = [];
    foreach ($rs as $c) if (!empty($c['ok']) && ($c['reply'] ?? '') === '' && !empty($c['to'])) $rem[] = ['id' => (int)$c['id'], 'name' => (string)$c['name'], 'to' => implode(', ', (array)$c['to']), 'at' => empty($c['rem']) ? '' : fmt_date(gmdate('Y-m-d H:i:s', (int)$c['rem']) . ' UTC', 'Y-m-d'), 'wait' => (int)($c['rem'] ?? 0) > time() - 86400, 'mb' => !empty($c['remq'])];
    return ['rank' => vrq_rank($wid, $all, $rs, $qs, $set), 'split' => (object)vrq_split($rs, $qs, $set), 'set' => $set, 'ask' => vrq_ask_get($wid, $rid), 'mgr' => $mgr, 'rem' => $rem, 'own' => $r['sender'] !== 'personal' || (int)$r['user_id'] === $uid, 'pub' => $set['link'] ? (object)vrq_pub_list($wid, $rid) : null];
}
/** تذكير شركة لم تردّ، برسالة راجعها المستخدم. الحجز قبل الإرسال: ضغطتان لا ترسلان مرتين، والنتيجة غير المؤكدة لا تُعاد تلقائيًا */
function vrq_remind(int $wid, int $rid, int $cid, string $body, int $uid): array
{
    $q = db()->prepare("SELECT sender, user_id, status FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND status <> 'draft'"); $q->execute([$rid, $wid]); $r = $q->fetch(); if (!$r) return ['ok' => false, 'error' => t('الطلب غير موجود.')]; if (!in_array($r['status'], ['waiting', 'quoted'], true)) return ['ok' => false, 'error' => t('أُغلق هذا الطلب، فلا حاجة إلى تذكير.')];
    if ($r['sender'] === 'personal' && (int)$r['user_id'] !== $uid) return ['ok' => false, 'error' => t('أُرسل هذا الطلب من البريد الشخصي لزميلك، فالتذكير من حسابه.')];
    $body = trim(mb_substr($body, 0, 4000)); if ($body === '') return ['ok' => false, 'error' => t('اكتب نص التذكير.')]; $c = null; $why = t('ردّت هذه الشركة أو لم يصلها الطلب.');
    $ed = vendors_rfq_edit($wid, $rid, function (array &$rs) use ($cid, &$c, &$why) { foreach ($rs as $k => $x) { if ((int)($x['id'] ?? 0) !== $cid) continue; if (empty($x['ok']) || ($x['reply'] ?? '') !== '' || empty($x['to'])) return false; if ((int)($x['rem'] ?? 0) > time() - 86400) { $why = t('ذُكّرت هذه الشركة خلال آخر 24 ساعة.'); return false; } $c = $x; $rs[$k]['rem'] = time(); $rs[$k]['remq'] = 1; return true; } return false; });
    if (!$ed) return ['ok' => false, 'error' => $why]; $box = $r['sender'] === 'personal' ? '' : (string)($c['box'] ?? ''); $sure = true; $err = '';
    try { ignore_user_abort(true); vendors_rfq_mail($r['sender'] === 'personal' ? 'personal' : 'company', $uid, $wid, array_slice((array)$c['to'], 0, 5), [], mb_substr('Reminder: ' . (string)($c['subject'] ?? 'Request for Quotation'), 0, 220) . (!empty($c['ref']) ? ' [' . $c['ref'] . ']' : ''), '<div dir="ltr" style="font-family:Arial,Tahoma,sans-serif;font-size:14px;line-height:1.7;color:#111">' . nl2br(e($body)) . '</div>', [], null, $box); }
    catch (MailException $e) { $err = mb_substr($e->getMessage(), 0, 200); if (strpos($err, t('مفيش رد')) !== false) { $sure = false; $err = t('لم نتأكد من وصول التذكير. ربما وصلت الرسالة، فراجع صندوق المرسل قبل إعادتها.'); } } catch (Throwable $e) { error_log('rfq remind: ' . $e->getMessage()); $sure = false; $err = t('لم نتأكد من وصول التذكير. ربما وصلت الرسالة، فراجع صندوق المرسل قبل إعادتها.'); }
    if ($sure) vendors_rfq_edit($wid, $rid, function (array &$rs) use ($cid, $err) { foreach ($rs as $k => $x) if ((int)($x['id'] ?? 0) === $cid) { unset($rs[$k]['remq']); if ($err !== '') unset($rs[$k]['rem']); } return true; });
    if ($err !== '') return ['ok' => false, 'mb' => !$sure, 'error' => $err]; log_activity('vendors.rfq_remind', '#' . $rid . ' · ' . $cid); return ['ok' => true];
}
/** إجراءات النافذة. null إن لم يكن الإجراء هنا */
function vrq_act(string $a, int $wid, int $uid, bool $mgr): ?array
{
    $rid = (int)($_POST['id'] ?? 0); $bad = function (string $m, array $x = []) { return ['ok' => false, 'error' => $m] + $x; }; $row = function () use ($rid, $wid) { $q = db()->prepare("SELECT title, items, results FROM vendor_rfqs WHERE id = ? AND workspace_id = ? AND status <> 'draft'"); $q->execute([$rid, $wid]); return $q->fetch() ?: null; }; $js = function (string $k) { $v = json_decode((string)(is_scalar($_POST[$k] ?? '') ? $_POST[$k] ?? '' : ''), true); return is_array($v) ? $v : []; };
    if ($a === 'rfq_set') { if (!$mgr) return $bad(t('يغيّر هذه الإعدادات من يدير الموردين فقط.')); $m = vrq_set_save($wid, $js('d')); if ($m !== '') return $bad($m); log_activity('vendors.rfq_set', ''); return ['ok' => true]; }
    if ($a === 'rfq_split' || $a === 'rfq_ask') { $r = $row(); if (!$r) return $bad(t('الطلب غير موجود.')); $pick = !empty($_POST['cid']) ? ['cid' => (int)$_POST['cid']] : ['sp' => array_filter(array_map('intval', $js('sp')))]; if (empty($pick['cid']) && !$pick['sp']) return $bad(t('اختر شركة لبند واحد على الأقل.'));
        if (vrq_set($wid)['appr'] && !$mgr) { $ok = []; foreach (json_decode((string)$r['results'], true) ?: [] as $c) if (!empty($c['ok']) && ($c['reply'] ?? '') !== 'declined') $ok[] = (int)$c['id']; if (array_diff(empty($pick['cid']) ? array_values($pick['sp']) : [$pick['cid']], $ok)) return $bad(t('إحدى الشركات المختارة اعتذرت أو لم يصلها الطلب.')); vrq_ask($wid, $rid, $pick, $uid, (string)$r['title']); return ['ok' => true, 'asked' => true]; }
        $e = vrq_award($wid, $rid, $pick); return is_array($e) ? ['ok' => true, 'results' => $e[0], 'status' => $e[1]] : $bad($e); }
    if ($a === 'rfq_decide') { if (!$mgr) return $bad(t('يعتمد الترسية من يدير الموردين فقط.')); $r = $row(); if (!$r) return $bad(t('الطلب غير موجود.')); $e = vrq_decide($wid, $rid, ($_POST['yes'] ?? '') === '1', mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300), $uid, (string)$r['title']); return is_string($e) ? $bad($e) : ['ok' => true] + (is_array($e) ? ['results' => $e[0], 'status' => $e[1]] : []); }
    if ($a === 'rfq_remind') return vrq_remind($wid, $rid, (int)($_POST['cid'] ?? 0), (string)($_POST['body'] ?? ''), $uid);
    if ($a === 'rfq_copy') { $r = $row(); if (!$r) return $bad(t('الطلب غير موجود.')); $i = vrq_items(json_decode((string)$r['items'], true) ?: []); if (!$i) return $bad(t('لا توجد بنود في هذا الطلب.')); return ['ok' => true, 'id' => vrq_draft($wid, $uid, $i, (string)$r['title'], json_decode((string)$r['results'], true) ?: [])]; }
    if ($a === 'rfq_tpl_save') { $r = $row(); if (!$r) return $bad(t('الطلب غير موجود.')); $n = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120); if ($n === '') return $bad(t('اكتب اسم القالب.')); $i = vrq_items(json_decode((string)$r['items'], true) ?: []); if (!$i) return $bad(t('لا توجد بنود في هذا الطلب.'));
        $q = db()->prepare('SELECT id, user_id FROM vendor_rfq_tpl WHERE workspace_id = ? AND name = ?'); $q->execute([$wid, $n]); $o = $q->fetch(); if ($o && !$mgr && (int)$o['user_id'] !== $uid) return $bad(t('يوجد قالب بهذا الاسم أضافه زميلك. اختر اسمًا آخر.'));
        if ($o) db()->prepare('UPDATE vendor_rfq_tpl SET items = ? WHERE id = ?')->execute([json_encode($i, JSON_UNESCAPED_UNICODE), (int)$o['id']]); else { $q = db()->prepare('SELECT COUNT(*) FROM vendor_rfq_tpl WHERE workspace_id = ?'); $q->execute([$wid]); if ((int)$q->fetchColumn() >= 100) return $bad(t('وصلت إلى 100 قالب. احذف قالبًا لا تستخدمه.')); db()->prepare('INSERT INTO vendor_rfq_tpl (workspace_id, user_id, name, items) VALUES (?, ?, ?, ?)')->execute([$wid, $uid, $n, json_encode($i, JSON_UNESCAPED_UNICODE)]); } return ['ok' => true, 'again' => (bool)$o]; }
    if ($a === 'rfq_tpl_use' || $a === 'rfq_tpl_del') { $q = db()->prepare('SELECT * FROM vendor_rfq_tpl WHERE id = ? AND workspace_id = ?'); $q->execute([$rid, $wid]); $r = $q->fetch(); if (!$r) return $bad(t('لم يعد هذا القالب موجودًا.')); if ($a === 'rfq_tpl_use') return ['ok' => true, 'id' => vrq_draft($wid, $uid, vrq_items(json_decode((string)$r['items'], true) ?: []), (string)$r['name'])]; if (!$mgr && (int)$r['user_id'] !== $uid) return $bad(t('يحذف القالب من أضافه أو من يدير الموردين فقط.')); db()->prepare('DELETE FROM vendor_rfq_tpl WHERE id = ?')->execute([$rid]); return ['ok' => true]; }
    if ($a === 'rfq_link' || $a === 'rfq_link_off') { $cid = (int)($_POST['cid'] ?? 0); if (!vrq_set($wid)['link']) return $bad(t('روابط الأسعار متوقفة. يفعّلها من يدير الموردين من إعدادات المقارنة.'));
        if ($a === 'rfq_link_off') db()->prepare('UPDATE vendor_rfq_pub SET revoked_at = NOW() WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ? AND revoked_at IS NULL')->execute([$wid, $rid, $cid]); else { $m = vrq_pub_make($wid, $rid, $cid, (int)($_POST['days'] ?? 7), $uid); if ($m !== '') return $bad($m); } return ['ok' => true, 'pub' => (object)vrq_pub_list($wid, $rid)]; }
    return null;
}

/* ---------- تقرير المقارنة للطباعة أو الحفظ PDF ---------- */
function vrq_report(int $wid, int $rid, int $uid, bool $mgr): void
{
    $q = db()->prepare("SELECT r.*, u.name by_name FROM vendor_rfqs r LEFT JOIN users u ON u.id = r.user_id WHERE r.id = ? AND r.workspace_id = ? AND r.status <> 'draft'"); $q->execute([$rid, $wid]); $r = $q->fetch(); if (!$r) media_msg_page(404, t('الطلب غير موجود.'));
    $all = json_decode((string)$r['items'], true) ?: []; $rs = json_decode((string)$r['results'], true) ?: []; $set = vrq_set($wid); $qs = vendors_q_list($wid, $rid); $rk = vrq_rank($wid, $all, $rs, $qs, $set); $lg = vendors_rfq_logo($wid); $n = function ($v) { return rtrim(rtrim(number_format((float)$v, 3, '.', ','), '0'), '.'); };
    $rep = array_values(array_filter($rs, function ($c) { return ($c['reply'] ?? '') === 'replied'; })); usort($rep, function ($a, $b) use ($rk) { $k = function ($c) use ($rk) { $o = $rk['of'][(int)$c['id']] ?? null; return $o ? [(int)$o['full'], $o['score']] : [-1, -1]; }; return $k($b) <=> $k($a); /* العرض الناقص بعد الكاملة: سعره لا يُقارن بها */ }); $ln = []; foreach ($qs as $x) if (!isset($ln[$x['cid']])) $ln[$x['cid']] = array_column($x['items'], 'p', 'i'); $cols = array_values(array_filter($rep, function ($c) use ($ln) { return array_filter($ln[(int)$c['id']] ?? [], 'strlen'); }));
    $st = ['waiting' => t('بانتظار الردود'), 'quoted' => t('وصلت عروض'), 'won' => t('تمت الترسية'), 'lost' => t('لم تُرسَ'), 'closed' => t('مغلق')]; $win = array_filter($rs, function ($c) { return !empty($c['award']); });
    while (ob_get_level() > 0) @ob_end_clean(); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header("Content-Security-Policy: default-src 'none'; img-src data:; font-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'");
    echo '<!doctype html>' . html_open() . '<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e(t('مقارنة العروض') . ' · ' . $r['title']) . '</title><link rel="stylesheet" href="' . e(base_url() . '/assets/vendors-report.css?v=' . asset_v('assets/vendors-report.css')) . '"><script src="' . e(base_url() . '/assets/vendors-report.js?v=' . asset_v('assets/vendors-report.js')) . '" defer></script></head><body><main>';
    echo '<p class="np"><button type="button" data-print>' . e(t('طباعة أو حفظ PDF')) . '</button></p><header>' . ($lg ? '<img src="data:' . e($lg['mime']) . ';base64,' . base64_encode($lg['data']) . '" alt="">' : '') . '<div><b dir="auto">' . e((string)ws('name')) . '</b><span>' . e(fmt_date(gmdate('Y-m-d H:i:s') . ' UTC', 'Y-m-d')) . '</span></div></header><h1 dir="auto">' . e((string)$r['title'] ?: t('طلب بدون عنوان')) . '</h1><p class="m">' . implode(' · ', array_filter([$r['client'] ? '<bdi>' . e($r['client']) . '</bdi>' : '', e($st[$r['status']] ?? ''), $r['deadline'] ? e(t('آخر موعد')) . ' <bdi>' . e($r['deadline']) . '</bdi>' : '', e(t('ردّت %1$s من %2$s شركة', count($rep), count($rs)))])) . '</p>';
    if ($win) { echo '<section class="w"><h2>' . e(t('الترسية')) . '</h2><ul>'; foreach ($win as $c) echo '<li><b dir="auto">' . e($c['name']) . '</b>' . (!empty($c['awd']) ? ' <span dir="auto">' . e(implode('، ', array_map(function ($i) use ($all) { return (string)($all[$i]['item'] ?? ''); }, $c['awd']))) . '</span>' : '') . '</li>'; echo '</ul></section>'; }
    elseif ($rk['best']) foreach ($rep as $c) if ((int)$c['id'] === $rk['best']) echo '<section class="w"><h2>' . e(t('أفضل عرض حسب أوزانك')) . '</h2><ul><li><b dir="auto">' . e($c['name']) . '</b></li></ul></section>';
    if ($rep) { echo '<h2>' . e(t('العروض')) . '</h2><table><thead><tr><th>' . e(t('الشركة')) . '</th><th>' . e(t('السعر')) . '</th><th>' . e(t('السعر بعملة %s', $set['base'])) . '</th><th>' . e(t('مدة التوريد')) . '</th><th>' . e(t('البنود المسعّرة')) . '</th><th>' . e(t('النقاط من 100')) . '</th></tr></thead><tbody>'; foreach ($rep as $c) { $o = $rk['of'][(int)$c['id']] ?? null; echo '<tr><td dir="auto">' . e($c['name']) . '</td><td><bdi>' . (($c['price'] ?? '') !== '' ? $n($c['price']) . ' ' . e(($c['cur'] ?? '') ?: 'SAR') : '-') . '</bdi></td><td><bdi>' . ($o && $o['base'] !== null ? $n($o['base']) : '-') . '</bdi></td><td dir="auto">' . e(($c['lead'] ?? '') ?: '-') . '</td><td><bdi>' . ($o && $o['got'] ? $o['got'] . ' / ' . $o['need'] : '-') . '</bdi></td><td><b>' . ($o ? $o['score'] : '-') . '</b></td></tr>'; } echo '</tbody></table>'; }
    if ($cols) foreach (array_chunk($cols, 5) as $cc) { echo '<h2>' . e(t('أسعار البنود')) . '</h2><table><thead><tr><th>' . e(t('البند')) . '</th><th>' . e(t('الكمية')) . '</th>'; foreach ($cc as $c) echo '<th dir="auto">' . e($c['name']) . ' (' . e(($c['cur'] ?? '') ?: 'SAR') . ')</th>'; echo '</tr></thead><tbody>'; foreach ($all as $i => $it) { echo '<tr><td dir="auto">' . e((string)$it['item']) . '</td><td dir="auto">' . e((string)($it['qty'] ?? '') ?: '-') . '</td>'; foreach ($cc as $c) { $p = (string)($ln[(int)$c['id']][$i] ?? ''); echo '<td' . (!empty($c['award']) && (empty($c['awd']) || in_array($i, $c['awd'], true)) ? ' class="on"' : '') . '><bdi>' . ($p !== '' ? $n($p) : '-') . '</bdi></td>'; } echo '</tr>'; } echo '</tbody></table>'; }
    if (!$rep) echo '<p>' . e(t('لم تصل عروض بعد.')) . '</p>'; if (trim((string)$r['note']) !== '') echo '<h2>' . e(t('ملاحظات')) . '</h2><p dir="auto">' . nl2br(e((string)$r['note'])) . '</p>';
    echo '<footer>' . e(t('الأوزان: السعر %1$s، مدة التوريد %2$s، تقييم الشركة %3$s. أسعار الصرف تقريبية ويمكن تعديلها من إعدادات المقارنة.', (string)$set['w']['p'], (string)$set['w']['l'], (string)$set['w']['q'])) . '</footer></main></body></html>'; exit;
}
function vrq_words(): array
{
    return ['board' => t('لوحة'), 'table' => t('جدول'), 'tpls' => t('القوالب'), 'sets' => t('إعدادات المقارنة'), 'none' => t('لا يوجد'), 'st' => ['draft' => t('مسودة'), 'waiting' => t('بانتظار الردود'), 'quoted' => t('وصلت عروض'), 'won' => t('تمت الترسية'), 'lost' => t('لم تُرسَ'), 'closed' => t('مغلق')], 'reps' => t('ردّت %1$s من %2$s'), 'noT' => t('طلب بدون عنوان'),
        'copy' => t('نسخ الطلب'), 'copyH' => t('أُنشئت مسودة بالبنود والشركات نفسها. راجعها قبل الإرسال.'), 'tplS' => t('حفظ كقالب'), 'tplN' => t('اسم القالب'), 'tplOk' => t('حُفظ القالب.'), 'tplUp' => t('حُدّث القالب.'), 'tplNo' => t('لا توجد قوالب بعد. افتح طلبًا سابقًا واحفظه قالبًا.'), 'use' => t('استخدم القالب'), 'del' => t('حذف'), 'tplDel' => t('هل تحذف هذا القالب؟'), 'items' => t('%s بند'), 'pdf' => t('تقرير PDF'),
        'rank' => t('ترتيب العروض'), 'rankH' => t('النقاط من 100 حسب الأوزان: السعر %1$s، مدة التوريد %2$s، تقييم الشركة %3$s.'), 'best' => t('الأفضل'), 'bestT' => t('أفضل عرض حسب أوزانك: %s'), 'price' => t('السعر'), 'lead' => t('مدة التوريد'), 'qual' => t('تقييم الشركة'), 'score' => t('النقاط'), 'co' => t('الشركة'), 'days' => t('%s يوم'), 'unk' => t('غير معروف'), 'part' => t('سعّرت %1$s من %2$s بنود'), 'rate' => t('محوّل من %s'), 'awB' => t('ترسية على %s'), 'askB' => t('طلب اعتماد الترسية'), 'awQ' => t('هل تختار «%s» فائزًا بهذا الطلب؟'),
        'split' => t('ترسية مقسّمة'), 'splitH' => t('اختر شركة لكل بند. اخترنا أرخص سعر لكل بند.'), 'item' => t('البند'), 'unit' => t('سعر الوحدة'), 'tot' => t('الإجمالي'), 'skip' => t('بلا ترسية'), 'save' => t('توفّر %s مقارنة بأرخص عرض كامل'), 'splB' => t('ترسية البنود المختارة'), 'splQ' => t('هل تعتمد هذا التقسيم؟ تتغيّر حالة الطلب إلى «تمت الترسية».'), 'awd' => t('رست عليها: %s'),
        'asked' => t('أُرسل طلب الاعتماد إلى المدير.'), 'askW' => t('طلب %s اعتماد هذه الترسية'), 'askN' => t('رُفضت الترسية المطلوبة'), 'yes' => t('اعتماد'), 'no' => t('رفض'), 'why' => t('السبب (اختياري)'), 'pend' => t('بانتظار اعتماد المدير'),
        'rem' => t('لم يردّوا بعد'), 'remB' => t('ذكّر'), 'remAt' => t('آخر تذكير %s'), 'remMb' => t('ربما وصل التذكير'), 'remT' => t('تذكير %s'), 'remS' => t('أرسل التذكير'), 'remOk' => t('أُرسل التذكير.'), 'remOwn' => t('أُرسل هذا الطلب من البريد الشخصي لزميلك، فالتذكير من حسابه.'), 'msg' => t('نص الرسالة'), 'to' => t('إلى'),
        'pub' => t('روابط الموردين'), 'pubH' => t('يكتب المورّد أسعاره من رابط خاص به دون حساب. لا يرى العميل ولا الشركات الأخرى.'), 'pubB' => t('أنشئ رابطًا'), 'pubC' => t('نسخ الرابط'), 'pubX' => t('إيقاف'), 'pubXQ' => t('هل توقف هذا الرابط؟ لن يستطيع المورّد فتحه.'), 'pubE' => t('ينتهي %s'), 'pubL' => t('انتهى الرابط'), 'pubO' => t('فُتح %s'), 'pubR' => t('أرسل أسعاره %s'), 'pubD' => t('مدة الرابط'), 'pubM' => t('الرابط جاهز. انسخه وأرسله إلى المورّد.'),
        'hist' => t('سجل أسعار %s'), 'histB' => t('سجل الأسعار'), 'histN' => t('لا توجد أسعار سابقة لهذا البند.'), 'date' => t('التاريخ'), 'req' => t('الطلب'), 'in' => t('سعر الوحدة بعملة %s'),
        'wP' => t('وزن السعر'), 'wL' => t('وزن مدة التوريد'), 'wQ' => t('وزن تقييم الشركة'), 'base' => t('عملة المقارنة'), 'rates' => t('أسعار الصرف'), 'ratesH' => t('أسعار تقريبية. اكتب السعر الذي تتعامل به. كل خانة: قيمة وحدة واحدة بعملة المقارنة.'), 'appr' => t('اعتماد المدير قبل الترسية'), 'link' => t('روابط الموردين لكتابة الأسعار'), 'ok' => t('حفظ'), 'saved' => t('حُفظت الإعدادات.'), 'cancel' => t('إلغاء'), 'close' => t('إغلاق'), 'err' => t('تعذّر الاتصال، أعد المحاولة.'), 'mgrO' => t('يغيّر هذه الإعدادات من يدير الموردين فقط.')];
}
