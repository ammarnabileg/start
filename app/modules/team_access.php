<?php
/** الفريق: دور مؤقت ينتهي وحده، ومعاينة الشركة كما يراها عضو (قراءة فقط). وسجل صحة الحسابات المربوطة. */

/* ---------- الدور المؤقت ---------- */

function rt_table(): void
{
    if (sec_try(function () { db()->query('SELECT 1 FROM role_temp LIMIT 1'); return true; }, false)) return;
    db()->exec('CREATE TABLE IF NOT EXISTS role_temp (workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL, role_back VARCHAR(20) NOT NULL, role_temp VARCHAR(20) NOT NULL, until_at DATETIME NOT NULL, by_uid INT UNSIGNED NOT NULL, PRIMARY KEY (workspace_id, user_id), KEY due (until_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
}
/** الأدوار المؤقتة السارية في شركة، بمعرّف العضو. دور تغيّر يدويًا بعدها لا يُعدّ */
function rt_map(int $wid): array
{
    $o = []; foreach ((array)sec_try(function () use ($wid) { $st = db()->prepare('SELECT t.*, u.role now_role FROM role_temp t JOIN workspace_users u ON u.workspace_id = t.workspace_id AND u.user_id = t.user_id WHERE t.workspace_id = ?'); $st->execute([$wid]); return $st->fetchAll(); }, []) as $r) if ($r['now_role'] === $r['role_temp']) $o[(int)$r['user_id']] = $r;
    return $o;
}
function rt_clear(int $wid, int $uid): void { sec_try(function () use ($wid, $uid) { db()->prepare('DELETE FROM role_temp WHERE workspace_id = ? AND user_id = ?')->execute([$wid, $uid]); }); }
/** أعضاء سيعودون إلى هذا الدور: لا يُحذف قبلها */
function rt_back_count(int $wid, string $role): int { return (int)sec_try(function () use ($wid, $role) { $st = db()->prepare('SELECT COUNT(*) FROM role_temp WHERE workspace_id = ? AND role_back = ?'); $st->execute([$wid, $role]); return $st->fetchColumn(); }, 0); }
/** يعيد كل دور انتهت مدته إلى أصله. يُستدعى في أول كل طلب، فلا يعمل دور بعد موعده حتى لو تأخر التشغيل الدوري */
function ws_roles_expire(): int
{
    if ((defined('DEMO_MODE') && DEMO_MODE) || (string)setting('role_temp_used', '') === '') return 0; // لا استعلام ما لم تُستخدم الميزة قط
    try { return rt_expire_run(); } catch (Throwable $e) { error_log('ws_roles_expire: ' . $e->getMessage()); return 0; } // فحص يسبق كل صفحة: عطله لا يوقفها
}
function rt_expire_run(): int
{
    $due = (array)sec_try(function () { $st = db()->prepare('SELECT workspace_id, user_id FROM role_temp WHERE until_at <= ? LIMIT 50'); $st->execute([gmdate('Y-m-d H:i:s')]); return $st->fetchAll(); }, []); $n = 0;
    foreach ($due as $d) {
        $pdo = db(); $wid = (int)$d['workspace_id']; $uid = (int)$d['user_id']; $ch = 0; $r = null; $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT * FROM role_temp WHERE workspace_id = ? AND user_id = ? AND until_at <= ? FOR UPDATE'); $st->execute([$wid, $uid, gmdate('Y-m-d H:i:s')]); $r = $st->fetch();
            if ($r) {
                $up = $pdo->prepare('UPDATE workspace_users SET role = ? WHERE workspace_id = ? AND user_id = ? AND role = ?'); $up->execute([$r['role_back'], $wid, $uid, $r['role_temp']]); $ch = $up->rowCount();
                $pdo->prepare('DELETE FROM role_temp WHERE workspace_id = ? AND user_id = ?')->execute([$wid, $uid]);
                if ($ch) $pdo->prepare("INSERT INTO activity_log (user_id, workspace_id, action, details) VALUES (NULL, ?, 'team.role_temp_end', ?)")->execute([$wid, $uid . ' ' . $r['role_temp'] . ' -> ' . $r['role_back']]);
            }
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('role_temp: ' . $e->getMessage()); continue; }
        if ($ch) { $n++; register_shutdown_function(function () use ($wid, $uid, $r) { rt_notify($wid, $uid, ['انتهى دورك المؤقت، وعدت إلى دورك: %s', (string)$r['role_back']]); if ((int)$r['by_uid'] !== $uid) rt_notify($wid, (int)$r['by_uid'], ['انتهى الدور المؤقت لأحد الأعضاء، وعاد إلى: %s', (string)$r['role_back']]); }); } // بعد الرد: الطلب قد يكون لمستخدم آخر أو شركة أخرى
    }
    return $n;
}
function rt_notify(int $wid, int $uid, array $m): void
{
    try {
        $st = db()->prepare("SELECT 1 FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $st->execute([$wid, $uid]); if (!$st->fetchColumn()) return;
        ai_as_workspace_lite($wid, function () use ($uid, $m, $wid) { crm_notify($uid, null, 'team', [$m[0], note_by(function () use ($m, $wid) { return role_label($m[1], $wid); })]); });
    } catch (Throwable $e) { error_log('rt_notify: ' . $e->getMessage()); }
}
/** تشغيل باسم شركة ثم إرجاع السياق كما كان */
function ai_as_workspace_lite(int $wid, callable $fn): void
{
    $st = db()->prepare('SELECT * FROM workspaces WHERE id = ?'); $st->execute([$wid]); $w = $st->fetch(); if (!$w) return;
    $had = array_key_exists('__ws_override', $GLOBALS); $old = $GLOBALS['__ws_override'] ?? null; $GLOBALS['__ws_override'] = $w + ['my_role' => 'owner'];
    try { $fn(); } finally { if ($had) $GLOBALS['__ws_override'] = $old; else unset($GLOBALS['__ws_override']); }
}

/* ---------- المعاينة كعضو ---------- */

const PV_LIFE = 1800;

/** اسم الخطة كما يقرؤه المستخدم. اسم كتبه المدير بنفسه يبقى كما هو */
function ws_plan_name(string $p): string { return ['free' => t('مجانية'), 'trial' => t('تجريبية'), 'basic' => t('أساسية'), 'starter' => t('أساسية'), 'pro' => t('احترافية'), 'business' => t('أعمال'), 'enterprise' => t('مؤسسات')][strtolower(trim($p))] ?? $p; }

/** المعاينة السارية: ['ws','uid','name','at'] أو null. لا تُبدّل المستخدم: تُبدّل الدور والحسابات المسموحة فقط */
function pv_now(): ?array
{
    $p = $_SESSION['pv'] ?? null; if (!is_array($p)) return null;
    if (time() - (int)$p['at'] > PV_LIFE || !empty($_SESSION['impersonator'])) { unset($_SESSION['pv']); return null; }
    return $p;
}
/** يضع دور العضو مكان دور المالك في الشركة المفتوحة. أي تغيّر (شركة أخرى، لم أعد مالكًا، خرج العضو أو صار مالكًا) يُنهي المعاينة */
function pv_apply(array $w): array
{
    static $role = []; $p = pv_now(); if (!$p) return $w;
    if ((int)$p['ws'] !== (int)$w['id'] || ($w['my_role'] ?? '') !== 'owner') { unset($_SESSION['pv']); return $w; }
    $k = $w['id'] . '|' . $p['uid'];
    if (!array_key_exists($k, $role)) { $st = db()->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $st->execute([(int)$w['id'], (int)$p['uid']]); $role[$k] = $st->fetchColumn(); }
    if ($role[$k] === false || $role[$k] === 'owner') { unset($_SESSION['pv']); return $w; }
    $w['my_role'] = (string)$role[$k]; $w['__pv'] = (int)$p['uid']; return $w;
}
/** في الموجّه بعد فحص CSRF: الخروج مسموح، وكل طلب حفظ آخر مرفوض */
function pv_guard(string $page): void
{
    if ($page === 'preview_exit') { unset($_SESSION['pv']); flash('success', t('انتهت المعاينة، وعدت إلى صلاحياتك.')); redirect(url('team')); } // حتى لو انتهت مدتها والصفحة ما زالت مفتوحة
    if (!pv_now()) return;
    if ($page === 'logout') return;
    if ($page === 'switch') { unset($_SESSION['pv']); return; }
    $m = t('أنت في وضع المعاينة: يمكنك التصفح فقط، ولم يُحفظ شيء.');
    if (stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') !== false || !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || !empty($_SERVER['HTTP_X_WS_ID']) || isset($_POST['ajax']) || isset($_GET['ajax'])) { http_response_code(403); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $m], JSON_UNESCAPED_UNICODE)); }
    flash('error', $m); redirect(url($page === 'preview_exit' ? 'dashboard' : $page));
}

/* ---------- سجل صحة الحسابات ---------- */

/**
 * يسجّل تغيّر حالة كل حساب (1 يعمل، 0 متوقف، 2 فُصل) عند ملاحظته. لا يُستدعى بنسخة قديمة عُرضت بسبب عطل،
 * وغياب حساب عن القائمة لا يُسجَّل فصلًا: قد يكون عطلًا في أحد الاتصالات.
 */
function ach_record(int $wid, array $accs): void
{
    if ($wid < 1 || !$accs || (defined('DEMO_MODE') && DEMO_MODE)) return;
    try {
        if (!sec_try(function () { db()->query('SELECT 1 FROM acc_health LIMIT 1'); return true; }, false))
            db()->exec('CREATE TABLE IF NOT EXISTS acc_health (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, acc_id VARCHAR(64) NOT NULL, st TINYINT NOT NULL, at DATETIME NOT NULL, KEY acc (workspace_id, acc_id, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $st = db()->prepare('SELECT h.acc_id, h.st FROM acc_health h JOIN (SELECT MAX(id) id FROM acc_health WHERE workspace_id = ? GROUP BY acc_id) m ON m.id = h.id'); $st->execute([$wid]); $last = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        $now = gmdate('Y-m-d H:i:s'); $add = [];
        foreach ($accs as $a) {
            $id = (string)($a['_id'] ?? ''); if ($id === '' || strlen($id) > 64) continue; $s = isset($a['__st']) ? (int)$a['__st'] : ((!empty($a['needsReconnection']) || (isset($a['isActive']) && !$a['isActive'])) ? 0 : 1);
            if (isset($last[$id]) && (int)$last[$id] === $s) continue;
            $last[$id] = $s; array_push($add, $wid, $id, $s, $now);
        }
        foreach (array_chunk($add, 800) as $c) db()->prepare('INSERT INTO acc_health (workspace_id, acc_id, st, at) VALUES ' . rtrim(str_repeat('(?,?,?,?),', intdiv(count($c), 4)), ','))->execute($c);
    } catch (Throwable $e) { error_log('ach_record: ' . $e->getMessage()); }
}
/** سجل كل حساب: عدد أحداثه، ومرات توقفه في 90 يومًا، وآخر 8 أحداث. لكل حساب وحده، فحساب كثير التذبذب لا يخفي سجل غيره */
function ach_map(int $wid): array
{
    return (array)sec_try(function () use ($wid) {
        $o = []; $st = db()->prepare('SELECT acc_id, COUNT(*) n, SUM(st = 0 AND at > ?) bad FROM acc_health WHERE workspace_id = ? GROUP BY acc_id'); $st->execute([gmdate('Y-m-d H:i:s', time() - 90 * 86400), $wid]);
        foreach ($st->fetchAll() as $r) $o[(string)$r['acc_id']] = ['n' => (int)$r['n'], 'bad' => (int)$r['bad'], 'ev' => []];
        foreach (array_chunk(array_map('strval', array_keys($o)), 50) as $ids) {
            $p = []; foreach ($ids as $id) array_push($p, $wid, $id);
            $st = db()->prepare(implode(' UNION ALL ', array_fill(0, count($ids), '(SELECT id, acc_id, st, at FROM acc_health WHERE workspace_id = ? AND acc_id = ? ORDER BY id DESC LIMIT 8)'))); $st->execute($p);
            $ev = $st->fetchAll(); usort($ev, function ($a, $b) { return (int)$b['id'] <=> (int)$a['id']; }); foreach ($ev as $r) $o[(string)$r['acc_id']]['ev'][] = $r;
        }
        return $o;
    }, []);
}

/** حسابات العضو تُحدد عند دعوته، فلا يرى غيرها ولو لحظة بعد قبوله. الدعوة برابط تحفظها برقم الدعوة حتى يُعرف صاحبها */
function acc_perm_put(int $wid, int $uid, array $ids): void
{
    if (!$ids && !isset((json_decode((string)setting('acc_perm_' . $wid, ''), true) ?: [])[$uid])) return;
    setting_json_edit('acc_perm_' . $wid, function (array $m) use ($uid, $ids) { if ($ids) $m[$uid] = array_values($ids); else unset($m[$uid]); return $m; });
}
/** أسماء حسابات الشركة المربوطة: [رقم => اسم]. تعذّر القراءة = فارغة */
function acc_names(): array
{
    static $m = null; if ($m !== null) return $m; $m = [];
    try { if ($z = zernio_or_null()) foreach ($z->accounts(zernio_profile()) as $a) $m[(string)$a['_id']] = trim((string)($a['displayName'] ?? '')) ?: (string)($a['username'] ?? '') ?: (string)$a['_id']; } catch (Throwable $e) {}
    return $m;
}
/** ما تغيّر في الحسابات المسموحة بالأسماء، للسجل. all = كل الحسابات */
function acc_perm_diff(array $old, array $new): string
{
    $nm = acc_names(); $l = function (array $x) use ($nm): string { $x = array_values($x); return mb_strimwidth(implode(', ', array_map(function ($i) use ($nm) { return $nm[(string)$i] ?? (string)$i; }, array_slice($x, 0, 12))) . (count($x) > 12 ? ' +' . (count($x) - 12) : ''), 0, 400, '…'); };
    if (!$old || !$new) return ($old ? $l($old) : 'all') . ' -> ' . ($new ? $l($new) : 'all');
    $a = array_diff($new, $old); $d = array_diff($old, $new); return trim(($a ? '+ ' . $l($a) : '') . ($d ? ' - ' . $l($d) : ''));
}
function acc_perm_say(string $d): string { return (string)preg_replace('/(^|\s)all(?= -> |$)/', '$1' . t('كل الحسابات'), $d); }
/** قيد عضو أُزيل يبقى محفوظًا ليُقترح عند دعوته من جديد */
function acc_was(int $wid): array { return json_decode((string)setting('acc_was_' . $wid, ''), true) ?: []; }
function inv_acc_map(int $wid): array { return json_decode((string)setting('acc_inv_' . $wid, ''), true) ?: []; }
function inv_acc_put(int $wid, int $inv, array $ids): void
{
    if (!$ids && !isset(inv_acc_map($wid)[$inv])) return;
    $st = db()->prepare('SELECT id FROM workspace_invites WHERE workspace_id = ?'); $st->execute([$wid]); $live = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
    setting_json_edit('acc_inv_' . $wid, function (array $m) use ($inv, $ids, $live) { $m = array_intersect_key($m, $live); if ($ids) $m[$inv] = array_values($ids); else unset($m[$inv]); return $m; });
}
/** قبل الانضمام برابط أو دعوة بريد: يُنقل القيد إلى العضو. رابط بلا قيد لا يرفع قيدًا وضعته دعوة باسمه */
function inv_acc_join(int $wid, int $inv, int $uid, bool $pending): void
{
    $ids = (array)(inv_acc_map($wid)[$inv] ?? []); if ($ids || !$pending) acc_perm_put($wid, $uid, $ids);
}
