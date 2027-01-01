<?php
/* رابط معاينة منشور للعميل بلا حساب: لقطة محفوظة لا تنشر شيئًا. لا يُنشأ إلا بضغطة، وله مدة، ويُلغى في أي وقت. وذكر الزملاء في ملاحظات المنشور. */
/** تاريخ ووقت بتوقيت الشركة، مع ص/م بالعربية */
function ppv_at(?string $x): string { return $x ? strtr(fmt_date($x, 'd/m/Y h:i A'), ['AM' => t('ص'), 'PM' => t('م')]) : ''; }
function ppv_table(): void
{
    static $ok = false; if ($ok) return; $ok = true;
    db()->exec("CREATE TABLE IF NOT EXISTS post_links (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, post_id VARCHAR(64) NOT NULL, token_hash CHAR(64) NOT NULL, snap MEDIUMTEXT NOT NULL, snap_at DATETIME NOT NULL, created_by INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, expires_at DATETIME NOT NULL, revoked_at DATETIME NULL, views INT UNSIGNED NOT NULL DEFAULT 0, UNIQUE KEY tok (token_hash), KEY p (workspace_id, post_id)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
/** ما يراه العميل وحده: النص والوسائط والمنصات وأسماء حساباتها وموعد النشر، بلا ملاحظات ولا أخطاء ولا أسماء أعضاء. $acc: [الرقم => [الاسم، الصورة]] */
function ppv_snap(array $p, array $acc = []): array
{
    $md = []; foreach ((array)($p['mediaItems'] ?? []) as $m) { $u = (string)($m['url'] ?? ''); if (preg_match('~^https?://~i', $u)) $md[] = ['t' => in_array($m['type'] ?? '', ['video', 'document'], true) ? (string)$m['type'] : 'image', 'u' => $u]; }
    $pl = []; foreach ((array)($p['platforms'] ?? []) as $x) { $a = $acc[pub_acc_id($x['accountId'] ?? '')] ?? ['', '']; $pl[] = ['p' => (string)($x['platform'] ?? ''), 'c' => trim((string)($x['customContent'] ?? '')), 'n' => (string)$a[0], 'i' => preg_match('~^https?://~i', (string)$a[1]) ? (string)$a[1] : '']; }
    return ['x' => (string)($p['content'] ?? ''), 'm' => array_slice($md, 0, 20), 'p' => $pl, 'a' => array_values(array_unique(array_filter(array_map(fn($x) => pub_acc_id($x['accountId'] ?? ''), (array)($p['platforms'] ?? []))))), 'at' => (string)($p['scheduledFor'] ?? ''), 'tz' => site_timezone()];
}
/** بصمة ما يتغيّر فعلًا في المنشور، لمعرفة هل اللقطة قديمة */
function ppv_sig(array $s): string { return md5(json_encode(array_merge([$s['x'], array_map(fn($m) => [$m['t'], (string)strtok($m['u'], '?')], $s['m']), array_map(fn($p) => [$p['p'], $p['c']], $s['p']), $s['at'] !== '' ? strtotime($s['at']) : 0], is_array($s['g'] ?? null) ? [array_map(fn($g) => [(int)($g['n'] ?? 0), (string)($g['x'] ?? ''), (string)($g['s'] ?? ''), ...(isset($g['ig']) ? [(string)$g['ig']] : []), array_map(fn($m) => (int)($s['m'][$m]['id'] ?? 0), (array)($g['m'] ?? []))], array_values($s['g']))] : []))); }
/** حذف المنشور يُسقط روابطه */
function ppv_forget(string $id): void { foreach (['post_links', 'post_versions'] as $tb) try { db()->prepare("DELETE FROM $tb WHERE workspace_id = ? AND post_id = ?")->execute([(int)ws('id'), $id]); } catch (Throwable $e) {} }
function ppv_enc(array $s): string { return (string)json_encode($s, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); }
function ppv_create(array $snap, string $id, int $days, int $uid): string
{
    ppv_table(); $days = in_array($days, [3, 7, 14, 30], true) ? $days : 7;
    $st = db()->prepare('SELECT COUNT(*) FROM post_links WHERE workspace_id = ? AND post_id = ? AND revoked_at IS NULL AND expires_at > ?'); $st->execute([(int)ws('id'), $id, date('Y-m-d H:i:s')]);
    if ((int)$st->fetchColumn() >= 10) throw new RuntimeException(t('لهذا المنشور 10 روابط سارية. ألغِ رابطًا قديمًا أولًا.'));
    $tok = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO post_links (workspace_id, post_id, token_hash, snap, snap_at, created_by, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([(int)ws('id'), $id, hash('sha256', $tok), ppv_enc($snap), date('Y-m-d H:i:s'), $uid, date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + $days * 86400)]);
    return clean_url(rtrim(base_url(), '/') . '/' . url('post_view', ['t' => $tok]));
}
/** الروابط السارية لمنشور. الإلغاء لمن أنشأ الرابط أو لمدير المنشورات */
function ppv_list(string $id, array $snap, ?array $alt = null): array
{
    ppv_table(); $sig = ppv_sig($snap); $sig2 = $alt ? ppv_sig($alt) : $sig; $me = (int)(current_user()['id'] ?? 0); $boss = can('posts.manage');
    $st = db()->prepare('SELECT l.id, l.created_by, l.created_at, l.expires_at, l.views, l.snap, l.snap_at, u.name FROM post_links l LEFT JOIN users u ON u.id = l.created_by WHERE l.workspace_id = ? AND l.post_id = ? AND l.revoked_at IS NULL AND l.expires_at > ? ORDER BY l.id DESC'); $st->execute([(int)ws('id'), $id, date('Y-m-d H:i:s')]);
    return array_map(fn($r) => ['id' => (int)$r['id'], 'by' => (string)$r['name'], 'at' => ppv_at($r['snap_at']), 'old' => ($o = json_decode((string)$r['snap'], true)) && ppv_sig($o) !== ($alt && ($o['dr'] ?? 1) ? $sig2 : $sig) ? 1 : 0, 'exp' => ppv_at($r['expires_at']), 'n' => (int)$r['views'], 'rv' => $boss || (int)$r['created_by'] === $me ? 1 : 0], $st->fetchAll(PDO::FETCH_ASSOC));
}
/** تحديث لقطة رابط قائم إلى ما عليه المنشور الآن */
function ppv_refresh(string $pid, int $id, array $snap): bool
{
    ppv_table(); $a = [ppv_enc($snap), date('Y-m-d H:i:s'), (int)ws('id'), $pid, $id, date('Y-m-d H:i:s')]; $w = ''; if (!can('posts.manage')) { $w = ' AND created_by = ?'; $a[] = (int)(current_user()['id'] ?? 0); }
    $st = db()->prepare('UPDATE post_links SET snap = ?, snap_at = ? WHERE workspace_id = ? AND post_id = ? AND id = ? AND revoked_at IS NULL AND expires_at > ?' . $w); $st->execute($a); return $st->rowCount() > 0;
}
/** الروابط الملغاة والمنتهية منذ شهر: تُحذف ومعها النصوص المحفوظة فيها */
function ppv_clean(): int
{
    ppv_table(); $d = date('Y-m-d H:i:s', time() - 30 * 86400); $st = db()->prepare('DELETE FROM post_links WHERE expires_at < ? OR (revoked_at IS NOT NULL AND revoked_at < ?) LIMIT 2000'); $st->execute([$d, $d]); return $st->rowCount();
}
function ppv_revoke(string $pid, int $id): bool
{
    ppv_table(); $a = [date('Y-m-d H:i:s'), (int)ws('id'), $pid, $id]; $w = ''; if (!can('posts.manage')) { $w = ' AND created_by = ?'; $a[] = (int)(current_user()['id'] ?? 0); }
    $st = db()->prepare('UPDATE post_links SET revoked_at = ? WHERE workspace_id = ? AND post_id = ? AND id = ? AND revoked_at IS NULL' . $w); $st->execute($a); return $st->rowCount() > 0;
}
/** رابط سارٍ من رمزه، أو null. يتوقف إن غادر منشئه الشركة أو فقد صلاحية المنشورات */
function ppv_get(string $tok): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $tok)) return null; ppv_table();
    $st = db()->prepare("SELECT l.*, w.name ws_name, u.role FROM post_links l JOIN workspaces w ON w.id = l.workspace_id AND COALESCE(w.status, 'active') = 'active' JOIN workspace_users u ON u.workspace_id = l.workspace_id AND u.user_id = l.created_by AND u.status = 'active' WHERE l.token_hash = ? AND l.revoked_at IS NULL AND l.expires_at > ?");
    $st->execute([hash('sha256', $tok), date('Y-m-d H:i:s')]); $r = $st->fetch(PDO::FETCH_ASSOC); if (!$r || ws_closed((int)$r['workspace_id'])) return null;
    if ($r['role'] === 'owner') return $r; $pm = role_permissions((string)$r['role'], (int)$r['workspace_id']); if (!in_array(strncmp((string)$r['post_id'], 'cp', 2) === 0 ? 'posts.manage' : 'posts.create', $pm, true)) return null; // رابط الخطة كاملة لمن يدير المنشورات
    if (in_array('team.manage', $pm, true)) return $r; // لا تُقيَّد حساباته
    $mp = json_decode((string)setting('acc_perm_' . (int)$r['workspace_id'], ''), true) ?: []; $al = $mp[$r['created_by']] ?? null; $s = json_decode((string)$r['snap'], true); // قُيّد بحسابات أخرى بعد إنشاء الرابط: يتوقف
    return is_array($al) && $al && array_diff(array_map('strval', (array)($s['a'] ?? [])), array_map('strval', $al)) ? null : $r;
}

/** أعضاء الشركة الذين يفتحون المنشورات (دون صاحب الطلب): [[الرقم، الاسم]] */
function pn_people(array $post = []): array
{
    $me = (int)(current_user()['id'] ?? 0); $ids = array_values(array_diff(ws_can_users('posts.view'), [$me])); if (!$ids) return [];
    $pa = []; foreach ((array)($post['platforms'] ?? []) as $pl) $pa[] = pub_acc_id($pl['accountId'] ?? ''); if ($pa) $ids = array_values(array_filter($ids, function ($i) use ($pa) { $al = acc_allowed((int)$i); return $al === null || array_intersect($al, $pa); })); if (!$ids) return []; // من لا يفتح هذا المنشور لا يُبلَّغ به
    $st = db()->prepare('SELECT id, name FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY name'); $st->execute($ids);
    return array_values(array_filter(array_map(fn($r) => [(int)$r['id'], trim((string)preg_replace('/\s+/u', ' ', (string)$r['name']))], $st->fetchAll(PDO::FETCH_ASSOC)), fn($x) => $x[1] !== ''));
}
/** إشعار من ذُكر بـ @ في ملاحظة: بالاسم الكامل، أو بالاسم الأول إن لم يشترك فيه اثنان */
function pn_mentions(string $body, string $pid, array $post = []): int
{
    if (!str_contains($body, '@')) return 0; $pp = pn_people($post); usort($pp, fn($a, $b) => mb_strlen($b[1]) <=> mb_strlen($a[1])); $hit = []; $rest = $body;
    foreach ($pp as [$id, $nm]) { $re = '/@' . preg_quote($nm, '/') . '(?![\p{L}\p{N}_])/iu'; if (preg_match($re, $rest)) { $hit[$id] = 1; $rest = preg_replace($re, ' ', $rest); } } // الأطول أولًا: «أحمد علي» لا يُحسب «أحمد»
    $f = []; foreach ($pp as [$id, $nm]) $f[mb_strtolower(explode(' ', $nm)[0])][] = $id;
    foreach ($f as $k => $ids) if (count($ids) === 1 && preg_match('/@' . preg_quote((string)$k, '/') . '(?![\p{L}\p{N}_])/iu', $rest)) $hit[$ids[0]] = 1;
    foreach (array_keys($hit) as $id) notif_add((int)ws('id'), $id, null, 'post', ['ذكرك %s في ملاحظة على منشور: %s', (string)(current_user()['name'] ?? ''), mb_substr($body, 0, 160), '#' . $pid]);
    return count($hit);
}
function notif_post_url(array $n): string { $a = (array)json_decode((string)($n['args'] ?? ''), true); $x = (string)end($a); if (!can('posts.view')) return url('alerts'); return url('posts', preg_match('/^#([\w-]{1,64})$/', $x, $m) ? ['open' => $m[1]] : []); }

/* سجل نسخ المنشور: ما كان عليه قبل كل تعديل للنص من منصتنا (آخر 20) */
function pver_table(): void
{
    static $ok = false; if ($ok) return; $ok = true;
    db()->exec("CREATE TABLE IF NOT EXISTS post_versions (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, post_id VARCHAR(64) NOT NULL, user_id INT UNSIGNED NULL, body MEDIUMTEXT NOT NULL, created_at DATETIME NOT NULL, KEY p (workspace_id, post_id)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function pver_add(string $id, array $old, array $new): void
{
    try {
        $o = ppv_snap($old); $cc = fn($ps) => array_values(array_map(fn($p) => trim((string)($p['customContent'] ?? '')), (array)$ps));
        $same = !array_key_exists('content', $new) || trim((string)$new['content']) === trim($o['x']); if ($same && isset($new['platforms']) && count($new['platforms']) === count($o['p'])) $same = $cc($new['platforms']) === array_column($o['p'], 'c'); // تغيير الموعد وحده لا يُحفظ
        if ($same) return; pver_table(); $w = (int)ws('id');
        db()->prepare('INSERT INTO post_versions (workspace_id, post_id, user_id, body, created_at) VALUES (?, ?, ?, ?, ?)')->execute([$w, $id, (int)(current_user()['id'] ?? 0) ?: null, ppv_enc(['x' => $o['x'], 'c' => array_map(fn($p) => [$p['p'], $p['c']], array_values(array_filter($o['p'], fn($p) => $p['c'] !== '')))]), date('Y-m-d H:i:s')]);
        $st = db()->prepare('SELECT id FROM post_versions WHERE workspace_id = ? AND post_id = ? ORDER BY id DESC LIMIT 1 OFFSET 20'); $st->execute([$w, $id]); if ($x = (int)$st->fetchColumn()) db()->prepare('DELETE FROM post_versions WHERE workspace_id = ? AND post_id = ? AND id <= ?')->execute([$w, $id, $x]);
    } catch (Throwable $e) { error_log('post version: ' . $e->getMessage()); }
}
function pver_list(string $id): array
{
    pver_table(); $st = db()->prepare('SELECT v.id, v.body, v.created_at, u.name FROM post_versions v LEFT JOIN users u ON u.id = v.user_id WHERE v.workspace_id = ? AND v.post_id = ? ORDER BY v.id DESC'); $st->execute([(int)ws('id'), $id]);
    return array_map(function ($r) { $b = (array)json_decode((string)$r['body'], true); return ['x' => (string)($b['x'] ?? ''), 'c' => array_map(fn($p) => [platform_label((string)$p[0]), (string)$p[1]], (array)($b['c'] ?? [])), 'by' => (string)($r['name'] ?? ''), 'at' => ppv_at($r['created_at'])]; }, $st->fetchAll(PDO::FETCH_ASSOC));
}
