<?php
/**
 * دخول مستخدمي الشركات من نظام خارجي إلى مساحتهم هنا.
 * النظام يسجّله مدير المنصة، والشركة يطلبها مالكها أو النظام نفسه، ولا يعمل شيء قبل موافقة مدير المنصة.
 * المستخدم عضو عادي في الشركة بدوره، فيرى كل ما يراه بقية الأعضاء. الهوية = (الربط + رقم المستخدم في نظامه)، لا البريد:
 * - حساب أنشأه الربط: يدخل بتذكرة واحدة الاستعمال، وجلسته محصورة في شركة الربط.
 * - بريد له حساب سابق هنا: لا تفتحه التذكرة أبدًا؛ يسجّل صاحبه الدخول بنفسه ثم يوافق مرة واحدة.
 */

class XlError extends Exception
{
    public $slug; public $http;
    public function __construct(string $slug, int $http = 422, string $msg = '') { $this->slug = $slug; $this->http = $http; parent::__construct($msg); }
}

const XL_TICKET_SEC = 60;       // تذكرة الدخول المباشر
const XL_CONFIRM_SEC = 900;     // تذكرة صاحب الحساب السابق: لا تُدخل أحدًا، فقط تعرض عليه الموافقة

function xl_new_key(): string { return 'aip_sys_' . bin2hex(random_bytes(24)); }

/** النظام صاحب المفتاح إن كان مفعّلًا */
function xl_auth(string $key): ?array
{
    if (!preg_match('/^aip_sys_[a-f0-9]{48}$/', $key)) return null;
    $st = db()->prepare('SELECT * FROM xl_systems WHERE key_hash = ? AND active = 1'); $st->execute([hash('sha256', $key)]);
    return $st->fetch() ?: null;
}

/** حساب أنشأه نظام خارجي ولم تُثبت ملكية بريده بغير ذلك */
function xl_made(int $uid): bool { $st = db()->prepare('SELECT 1 FROM xl_users WHERE user_id = ? AND created = 1 LIMIT 1'); $st->execute([$uid]); return (bool)$st->fetchColumn(); }
/** ارتباطات ستعطي هذا الدور لمن يدخل بعد الآن: لا يُحذف قبلها */
function xl_role_count(int $wid, string $role): int
{
    $st = db()->prepare("SELECT (SELECT COUNT(*) FROM xl_links WHERE workspace_id = ? AND role = ? AND status IN ('pending','approved')) + (SELECT COUNT(*) FROM xl_users x JOIN xl_links l ON l.id = x.link_id WHERE l.workspace_id = ? AND x.role = ? AND (x.user_id IS NULL OR x.status <> 'on'))"); $st->execute([$wid, $role, $wid, $role]);
    return (int)$st->fetchColumn();
}
/** بصمة ما رآه المدير: موافقته على بيانات تغيّرت بعد فتح الصفحة تُرفض */
function xl_rv(array $l): string { return hash('sha256', $l['id'] . '|' . $l['status'] . '|' . $l['role'] . '|' . $l['request']); }

function xl_log(?int $sid, ?int $lid, ?int $uid, string $op, string $detail = ''): void
{
    try {
        db()->prepare('INSERT INTO xl_log (system_id, link_id, user_id, op, detail, ip) VALUES (?, ?, ?, ?, ?, ?)')->execute([$sid, $lid, $uid, $op, mb_substr($detail, 0, 190), client_ip()]);
        if (mt_rand(1, 200) === 1) db()->exec('DELETE FROM xl_log WHERE created_at < NOW() - INTERVAL 180 DAY');
    } catch (Throwable $e) { error_log('xl_log: ' . $e->getMessage()); }
}

/** الربط مع نظامه وشركته، أو null */
function xl_link(int $id): ?array
{
    $st = db()->prepare('SELECT l.*, s.name sys_name, s.active sys_active, s.home_url FROM xl_links l JOIN xl_systems s ON s.id = l.system_id WHERE l.id = ?'); $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** سبب توقف الربط، أو '' إن كان يعمل: موافقة المدير، والنظام مفعّل، والشركة نفسها سليمة */
function xl_block(?array $l): string
{
    if (!$l) return 'company_unknown';
    if (!(int)$l['sys_active']) return 'system_off';
    if ($l['status'] !== 'approved') return 'company_' . $l['status'];
    $st = db()->prepare("SELECT * FROM workspaces WHERE id = ? AND COALESCE(status, 'active') <> 'deleted'"); $st->execute([(int)$l['workspace_id']]); $w = $st->fetch();
    if (!$w || !ws_access_state($w)['ok']) return 'workspace_blocked';
    return '';
}

function xl_str(array $a, string $k, int $max, bool $need = true): string
{
    $v = $a[$k] ?? ''; if (is_int($v)) $v = (string)$v;
    $v = is_string($v) ? trim(preg_replace('/[\p{C}<>]+/u', ' ', mb_scrub($v, 'UTF-8'))) : '';
    if (($need && $v === '') || mb_strlen($v) > $max) throw new XlError('bad_' . $k);
    return $v;
}

/** [id, name, email] من طلب النظام */
function xl_user_in($u): array
{
    if (!is_array($u)) throw new XlError('bad_user');
    $e = strtolower(xl_str($u, 'email', 190)); if (!filter_var($e, FILTER_VALIDATE_EMAIL)) throw new XlError('bad_email');
    return ['id' => xl_str($u, 'id', 80), 'name' => xl_str($u, 'name', 120), 'email' => $e];
}

function xl_by_code(array $sys, array $a): array
{
    $st = db()->prepare('SELECT id FROM xl_links WHERE system_id = ? AND code = ?'); $st->execute([(int)$sys['id'], xl_str($a, 'company', 40)]);
    $l = ($id = (int)$st->fetchColumn()) ? xl_link($id) : null; if (!$l) throw new XlError('company_unknown', 404);
    return $l;
}

function xl_link_out(array $l): array
{
    $b = xl_block($l);
    return ['company' => $l['code'], 'ref' => (string)$l['ref'], 'status' => $l['status'], 'can_login' => $b === '', 'blocked_by' => $b === '' ? null : $b, 'note' => $l['status'] === 'rejected' ? (string)$l['note'] : ''];
}

function xl_run(array $sys, string $op, array $a): array
{
    $ops = ['company.request' => 'xl_op_request', 'company.status' => 'xl_op_status', 'user.login' => 'xl_op_login', 'user.remove' => 'xl_op_remove', 'users.list' => 'xl_op_users'];
    if (!isset($ops[$op])) throw new XlError('op_unknown', 404);
    // حصة لدخول المستخدمين وحده، وحصة لكل شركة في بقية العمليات: إغراق شركة لا يوقف دخول غيرها
    $who = $sys['id'] . ($op === 'user.login' ? ':login' : ':' . (is_scalar($a['company'] ?? $a['ref'] ?? '') ? mb_substr((string)($a['company'] ?? $a['ref'] ?? ''), 0, 80) : ''));
    if (throttle_count('xl', $who, 1) >= ($op === 'user.login' ? 300 : 120) || throttle_count('xlall', (string)$sys['id'], 1) >= 600) throw new XlError('rate_limited', 429);
    throttle_hit('xl', $who); if ($op !== 'user.login') throttle_hit('xlall', (string)$sys['id']);
    return $ops[$op]($sys, $a);
}

/** شركة جديدة من عملاء النظام: طلب معلّق حتى يوافق مدير المنصة. النداء نفسه بالرقم نفسه يرد بالحالة */
function xl_op_request(array $sys, array $a): array
{
    $ref = xl_str($a, 'ref', 80); $name = xl_str($a, 'name', 100); $o = xl_user_in($a['owner'] ?? null);
    $tz = xl_str($a, 'timezone', 64, false) ?: 'Asia/Riyadh'; if (!in_array($tz, timezone_identifiers_list(), true)) throw new XlError('bad_timezone');
    $cc = strtoupper(xl_str($a, 'country', 2, false)); if ($cc !== '' && !isset(countries()[$cc])) throw new XlError('bad_country');
    $sid = (int)$sys['id']; $pdo = db();
    $find = function () use ($pdo, $sid, $ref) { $st = $pdo->prepare('SELECT id FROM xl_links WHERE system_id = ? AND ref = ?'); $st->execute([$sid, $ref]); return (int)$st->fetchColumn(); };
    $req = json_encode(['name' => $name, 'timezone' => $tz, 'country' => $cc, 'owner' => $o], JSON_UNESCAPED_UNICODE);
    if (!($id = $find())) {
        $n = $pdo->prepare("SELECT COUNT(*) FROM xl_links WHERE system_id = ? AND status = 'pending'"); $n->execute([$sid]); if ((int)$n->fetchColumn() >= 100) throw new XlError('too_many_pending', 429);
        try { $pdo->prepare("INSERT INTO xl_links (system_id, ref, code, status, request) VALUES (?, ?, ?, 'pending', ?)")->execute([$sid, $ref, 'co_' . bin2hex(random_bytes(12)), $req]); $id = (int)$pdo->lastInsertId(); xl_log($sid, $id, null, 'request', $name); }
        catch (PDOException $e) { if ((string)$e->getCode() !== '23000' || !($id = $find())) throw $e; } // طلبان في اللحظة نفسها
    } else { // المرفوض يُعاد طلبه، والمعلّق تُحدَّث بياناته. المعتمد والموقوف لا يغيّرهما النظام
        $u = $pdo->prepare("UPDATE xl_links SET request = ?, status = 'pending', note = '' WHERE id = ? AND workspace_id IS NULL AND status IN ('pending','rejected')"); $u->execute([$req, $id]);
    }
    return xl_link_out(xl_link($id));
}

function xl_op_status(array $sys, array $a): array
{
    if (!isset($a['company']) && isset($a['ref'])) {
        $st = db()->prepare('SELECT id FROM xl_links WHERE system_id = ? AND ref = ?'); $st->execute([(int)$sys['id'], xl_str($a, 'ref', 80)]); $l = ($id = (int)$st->fetchColumn()) ? xl_link($id) : null;
        if (!$l) throw new XlError('company_unknown', 404);
        return xl_link_out($l);
    }
    return xl_link_out(xl_by_code($sys, $a));
}

function xl_user_row(int $lid, string $ext): ?array { $st = db()->prepare('SELECT * FROM xl_users WHERE link_id = ? AND ext_id = ?'); $st->execute([$lid, $ext]); return $st->fetch() ?: null; }
function xl_member_role(int $wid, int $uid): string { $st = db()->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $st->execute([$wid, $uid]); return (string)$st->fetchColumn(); }

/** يفتح المستخدم مساحته: يرد برابط صالح مرة واحدة */
function xl_op_login(array $sys, array $a): array
{
    $l = xl_by_code($sys, $a); if ($b = xl_block($l)) throw new XlError($b, 403);
    $in = xl_user_in($a['user'] ?? null); $lid = (int)$l['id']; $wid = (int)$l['workspace_id']; $pdo = db();
    $lk = 'xl_' . $lid; $g = $pdo->prepare('SELECT GET_LOCK(?, 10)'); $g->execute([$lk]); if ((int)$g->fetchColumn() !== 1) throw new XlError('busy', 409);
    try {
        $x = xl_user_row($lid, $in['id']);
        if ($x && $x['status'] !== 'on') throw new XlError('user_blocked', 403);
        if (!$x) {
            if ($l['max_users'] !== null) { $c = $pdo->prepare("SELECT COUNT(*) FROM xl_users WHERE link_id = ? AND status = 'on'"); $c->execute([$lid]); if ((int)$c->fetchColumn() >= (int)$l['max_users']) throw new XlError('users_limit', 403); }
            $pdo->prepare('INSERT INTO xl_users (link_id, ext_id, name, email, role) VALUES (?, ?, ?, ?, ?)')->execute([$lid, $in['id'], $in['name'], $in['email'], $l['role']]);
            $x = xl_user_row($lid, $in['id']);
        }
        if (!$x['user_id'] && $x['role'] === 'owner' && $x['email'] !== $in['email']) throw new XlError('owner_email', 403); // المالك هو من وافق عليه مدير المنصة
        if (!$x['user_id']) {
            $st = $pdo->prepare('SELECT id FROM users WHERE email = ?'); $st->execute([$in['email']]);
            if ($st->fetchColumn()) { // حساب سابق: ينتظر موافقة صاحبه
                if ($x['email'] !== $in['email']) $pdo->prepare('UPDATE xl_users SET email = ?, name = ? WHERE id = ?')->execute([$in['email'], $in['name'], (int)$x['id']]);
                return xl_ticket($l, $x, 'confirm');
            }
            if ((int)$x['created']) throw new XlError('member_removed', 403); // حُذف حسابه: يعود بسماح المالك لا بطلب النظام
            $role = (string)$x['role']; if (!valid_role($role, $wid)) throw new XlError('role_missing', 409);
            $pdo->beginTransaction();
            try { // كلمة مرور لا يعرفها أحد: الدخول من نظامه، أو باستعادة كلمة المرور إلى بريده
                $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'user')")->execute([$in['name'], $in['email'], password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)]); $uid = (int)$pdo->lastInsertId();
                $pdo->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status, invited_by) VALUES (?, ?, ?, 'active', ?)")->execute([$wid, $uid, $role, $l['requested_by'] ?: null]);
                $pdo->prepare('UPDATE xl_users SET user_id = ?, created = 1, joined = 1, name = ?, email = ? WHERE id = ?')->execute([$uid, $in['name'], $in['email'], (int)$x['id']]);
                $pdo->prepare('INSERT INTO activity_log (user_id, workspace_id, action, details) VALUES (?, ?, ?, ?)')->execute([$uid, $wid, 'xl.join', $l['sys_name']]);
                $pdo->commit();
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); if ($e instanceof PDOException && (string)$e->getCode() === '23000') throw new XlError('busy', 409); throw $e; }
            xl_log((int)$sys['id'], $lid, $uid, 'user_add', $in['name']); $x = xl_user_row($lid, $in['id']);
        }
        if (xl_member_role($wid, (int)$x['user_id']) === '') throw new XlError('member_removed', 403); // حذفه المالك من الفريق: لا يعيده النظام
        return xl_ticket($l, $x, xl_can_auto($x, $wid) ? 'login' : 'confirm');
    } finally { $pdo->prepare('DO RELEASE_LOCK(?)')->execute([$lk]); }
}

function xl_ticket(array $l, array $x, string $kind): array
{
    $t = bin2hex(random_bytes(32)); $sec = $kind === 'login' ? XL_TICKET_SEC : XL_CONFIRM_SEC;
    db()->prepare('INSERT INTO xl_tickets (hash, xl_user_id, kind, expires_at) VALUES (?, ?, ?, NOW() + INTERVAL ' . $sec . ' SECOND)')->execute([hash('sha256', $t), (int)$x['id'], $kind]);
    if (mt_rand(1, 20) === 1) db()->exec('DELETE FROM xl_tickets WHERE expires_at < NOW() - INTERVAL 1 DAY');
    $base = site_base() !== '' ? site_base() : base_url();
    return ['url' => clean_url($base . '/' . url('link_enter', ['t' => $t])), 'expires_in' => $sec, 'needs_confirm' => $kind === 'confirm'];
}

/** المستخدم خرج من الشركة في نظامه: يُمنع دخوله، وتُزال عضويته إن كان الربط أنشأها. المالك لا يُزال من هنا */
function xl_op_remove(array $sys, array $a): array
{
    $l = xl_by_code($sys, $a); $x = xl_user_row((int)$l['id'], xl_str($a, 'user_id', 80)); if (!$x) throw new XlError('user_unknown', 404);
    return ['blocked' => true, 'still_member' => !xl_user_off($l, $x, (int)$sys['id'])];
}

/** يمنع الدخول من النظام. يرجع true إن لم يعد عضوًا، وfalse إن كان عضوًا من قبل الربط فبقي */
function xl_user_off(array $l, array $x, ?int $sid): bool
{
    $uid = (int)$x['user_id']; $wid = (int)$l['workspace_id'];
    if ($uid && xl_member_role($wid, $uid) === 'owner') throw new XlError('owner_protected', 403);
    $role = $uid ? xl_member_role($wid, $uid) : ''; $pdo = db();
    if ($role !== '') { $role = (string)(sec_try(function () use ($pdo, $wid, $uid, $role) { $tb = $pdo->prepare('SELECT role_back FROM role_temp WHERE workspace_id = ? AND user_id = ? AND role_temp = ?'); $tb->execute([$wid, $uid, $role]); return $tb->fetchColumn(); }, '') ?: $role); } // المؤقت لا يصير دائمًا
    $pdo->prepare("UPDATE xl_users SET status = 'off'" . ($role !== '' ? ', role = ?' : '') . ' WHERE id = ?')->execute($role !== '' ? [$role, (int)$x['id']] : [(int)$x['id']]); xl_kill($x);
    $out = $role === '';
    if (!$out && (int)$x['joined']) { // العضوية أتت من الربط: تُزال كما تُزال من صفحة الفريق
        $d = $pdo->prepare("DELETE FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND role <> 'owner'"); $d->execute([$wid, $uid]); $out = $d->rowCount() > 0;
        if ($out) {
            $pdo->prepare('DELETE FROM workspace_invites WHERE workspace_id = ? AND created_by = ?')->execute([$wid, $uid]); xl_access_off($wid, $uid); rt_clear($wid, $uid);
            setting_json_edit('ws_removed_' . $wid, function (array $r) use ($uid) { $r[(string)$uid] = 1; return $r; }); setting_json_edit('acc_perm_' . $wid, function (array $m) use ($uid) { unset($m[$uid]); return $m; });
        }
    }
    xl_log($sid, (int)$l['id'], $uid ?: null, 'user_off', (string)$x['name']);
    return $out;
}
/** إيقاف الربط: رموز الواجهة التي أنشأتها حسابات الربط تتوقف معه */
function xl_tokens_off(int $lid, int $wid): void { $st = db()->prepare('SELECT user_id FROM xl_users WHERE link_id = ? AND created = 1 AND user_id IS NOT NULL'); $st->execute([$lid]); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) xl_access_off($wid, (int)$u); }
/** إيقاف نظام كامل: ما يعمل خارج المتصفح في كل شركاته يتوقف معه */
function xl_system_off(int $sid): void { $st = db()->prepare('SELECT id, workspace_id FROM xl_links WHERE system_id = ? AND workspace_id IS NOT NULL'); $st->execute([$sid]); foreach ($st->fetchAll() as $l) xl_tokens_off((int)$l['id'], (int)$l['workspace_id']); }
/** رموز الواجهة وأرقام وكيل واتساب باسم هذا العضو في الشركة */
function xl_access_off(int $wid, int $uid): void { mcp_tokens_delete_user($wid, $uid); sec_try(function () use ($wid, $uid) { db()->prepare('DELETE FROM wa_agent_codes WHERE workspace_id = ? AND user_id = ?')->execute([$wid, $uid]); db()->prepare('DELETE FROM wa_agent_links WHERE workspace_id = ? AND user_id = ?')->execute([$wid, $uid]); }); }
function xl_kill(array $x): void { db()->prepare('UPDATE xl_tickets SET used_at = NOW() WHERE xl_user_id = ? AND used_at IS NULL')->execute([(int)$x['id']]); }

function xl_op_users(array $sys, array $a): array
{
    $l = xl_by_code($sys, $a); $af = $a['after'] ?? 0; if (!is_int($af) && !(is_string($af) && ctype_digit($af))) throw new XlError('bad_after');
    $st = db()->prepare('SELECT id, ext_id, name, email, status, user_id, last_at FROM xl_users WHERE link_id = ? AND id > ? ORDER BY id LIMIT 501'); $st->execute([(int)$l['id'], (int)$af]);
    $rows = $st->fetchAll(); $more = count($rows) > 500; $rows = array_slice($rows, 0, 500);
    return ['users' => array_map(function ($r) { return ['id' => $r['ext_id'], 'name' => $r['name'], 'email' => $r['email'], 'status' => $r['status'] !== 'on' ? 'blocked' : ($r['user_id'] ? 'active' : 'waiting'), 'last_login' => $r['last_at']]; }, $rows), 'has_more' => $more, 'next' => $more ? (int)end($rows)['id'] : null];
}

/* ---------- التذكرة والجلسة ---------- */

/** تذكرة صالحة مع مستخدمها وربطه، أو null */
function xl_ticket_get(string $t): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $t)) return null;
    $st = db()->prepare('SELECT t.id tid, t.kind, x.* FROM xl_tickets t JOIN xl_users x ON x.id = t.xl_user_id WHERE t.hash = ? AND t.used_at IS NULL AND t.expires_at > NOW()'); $st->execute([hash('sha256', $t)]);
    $x = $st->fetch(); if (!$x || $x['status'] !== 'on') return null;
    $l = xl_link((int)$x['link_id']); if (xl_block($l) !== '') return null;
    return ['x' => $x, 'l' => $l];
}
/** يستهلك التذكرة: ينجح مرة واحدة فقط ولو ضُغط مرتين معًا */
function xl_ticket_use(int $tid): bool { $u = db()->prepare('UPDATE xl_tickets SET used_at = NOW() WHERE id = ? AND used_at IS NULL AND expires_at > NOW()'); $u->execute([$tid]); return $u->rowCount() === 1; }

/** عضو في شركة غير هذه؟ عندها لا يُدخله نظام خارجي وحده */
function xl_elsewhere(int $uid, int $wid): bool { $q = db()->prepare("SELECT 1 FROM workspace_users WHERE user_id = ? AND workspace_id <> ? AND status = 'active' LIMIT 1"); $q->execute([$uid, $wid]); return (bool)$q->fetchColumn(); }

/** هل يدخل هذا الحساب بالتذكرة وحدها؟ فقط حساب أنشأه الربط، نشط، لا شركة أخرى له، وليس مدير منصة، وبلا تحقق بخطوتين */
function xl_can_auto(array $x, int $wid): bool
{
    if (!(int)$x['created'] || !$x['user_id']) return false;
    $st = db()->prepare('SELECT role, status FROM users WHERE id = ?'); $st->execute([(int)$x['user_id']]); $u = $st->fetch();
    return $u && $u['role'] !== 'admin' && ($u['status'] ?? 'active') === 'active' && !tfa_on((int)$x['user_id']) && !xl_elsewhere((int)$x['user_id'], $wid);
}

/** يُنادى مع كل طلب: جلسة الربط تنتهي فور إيقافه أو منع المستخدم أو حذفه من الفريق، ولا تفتح ما يخرج عن شركتها */
function xl_guard(string $page): void
{
    if (empty($_SESSION['xl']) || in_array($page, ['link_api', 'link_enter', 'logout', 'pref'], true)) return;
    $s = (array)$_SESSION['xl']; $ok = false; $uid = (int)($_SESSION['uid'] ?? 0); $wid = (int)($s['wid'] ?? 0);
    $st = db()->prepare("SELECT x.*, l.workspace_id FROM xl_users x JOIN xl_links l ON l.id = x.link_id WHERE x.id = ? AND x.status = 'on'"); $st->execute([(int)($s['id'] ?? 0)]); $x = $st->fetch();
    if ($x && (int)$x['user_id'] === $uid && (int)$x['workspace_id'] === $wid && xl_block(xl_link((int)$x['link_id'])) === '' && xl_member_role($wid, $uid) !== '' && xl_can_auto($x, $wid)) $ok = true;
    $json = stripos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'json') !== false || !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || isset($_GET['ajax']);
    if (!$ok) {
        if ($uid && !empty($_SESSION['sk'])) sess_end_token($uid, (string)$_SESSION['sk']);
        $_SESSION = []; session_regenerate_id(true); setcookie('zin', '', ['expires' => time() - 3600, 'path' => '/']);
        $m = t('توقف دخولك من نظام شركتك. راجع مسؤول الشركة.');
        if ($json) { http_response_code(401); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $m, 'login' => true], JSON_UNESCAPED_UNICODE)); }
        flash('info', $m); redirect(url('login'));
    }
    // بريد هذا الحساب لم يُثبت بعد: إنشاء شركات أو الانضمام إلى غيرها من تسجيل الدخول المباشر فقط
    if (in_array($page, ['workspaces', 'switch', 'invite', 'register', 'link_wa'], true) || ($page === 'account' && strpos((string)($_POST['action'] ?? ''), 'uc_wa_') === 0)) {
        $m = t('هذه الصفحة تحتاج تسجيل الدخول المباشر، لا الدخول من نظام شركتك.');
        if ($json) { http_response_code(403); header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['ok' => false, 'error' => $m], JSON_UNESCAPED_UNICODE)); }
        flash('info', $m); redirect(url('dashboard'));
    }
}

/* ---------- الطلب والموافقة ---------- */

/** المالك يطلب الربط لشركته الموجودة. يرجع رسالة خطأ أو null */
function xl_owner_request(int $wid, int $uid, int $sid, string $role): ?string
{
    $pdo = db(); $s = $pdo->prepare('SELECT * FROM xl_systems WHERE id = ? AND active = 1'); $s->execute([$sid]); $sys = $s->fetch(); if (!$sys) return t('اختر النظام من القائمة.');
    if ($role === 'owner' || !valid_role($role, $wid)) return t('اختر دور المستخدمين الجدد.');
    $p = $pdo->prepare('SELECT 1 FROM partner_companies WHERE workspace_id = ?'); $p->execute([$wid]); if ($p->fetchColumn()) return t('هذه الشركة يديرها شريك، فلا يمكن ربطها من هنا.');
    $st = $pdo->prepare('SELECT id, status FROM xl_links WHERE system_id = ? AND workspace_id = ?'); $st->execute([$sid, $wid]); $o = $st->fetch();
    if ($o && in_array($o['status'], ['pending', 'approved'], true)) return t('يوجد طلب لهذا النظام بالفعل.');
    if ($o) { $pdo->prepare("UPDATE xl_links SET status = 'pending', role = ?, note = '', requested_by = ?, created_at = NOW(), decided_at = NULL WHERE id = ?")->execute([$role, $uid, (int)$o['id']]); $id = (int)$o['id']; }
    else { $pdo->prepare("INSERT INTO xl_links (system_id, workspace_id, code, status, role, requested_by) VALUES (?, ?, ?, 'pending', ?, ?)")->execute([$sid, $wid, 'co_' . bin2hex(random_bytes(12)), $role, $uid]); $id = (int)$pdo->lastInsertId(); }
    xl_log($sid, $id, $uid, 'request'); log_activity('xl.request', $sys['name']);
    return null;
}

/** قرار مدير المنصة. الموافقة على شركة جديدة تنشئ مساحتها، ومالكها هو من سمّاه الطلب */
function xl_decide(int $id, string $to, int $adminId, string $note = '', ?int $max = null, ?string $rv = null): ?string
{
    $pdo = db(); $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('SELECT * FROM xl_links WHERE id = ? FOR UPDATE'); $st->execute([$id]); $l = $st->fetch();
        $from = ['approved' => ['pending', 'stopped', 'rejected'], 'rejected' => ['pending'], 'stopped' => ['approved']][$to] ?? [];
        if (!$l || !in_array($l['status'], $from, true) || ($rv !== null && !hash_equals(xl_rv($l), $rv))) { $pdo->rollBack(); return t('تغيّرت حالة هذا الطلب. حدّث الصفحة وراجعها.'); }
        $wid = (int)$l['workspace_id'];
        if ($to === 'approved' && !$wid) {
            $r = json_decode((string)$l['request'], true) ?: []; $o = (array)($r['owner'] ?? []);
            $pdo->prepare("INSERT INTO workspaces (name, created_by, timezone, approval_status, sub_status, plan, legacy, reviewed_by, reviewed_at, request_meta) VALUES (?, ?, ?, 'approved', 'active', '', 0, ?, NOW(), ?)")
                ->execute([(string)$r['name'], $adminId, (string)$r['timezone'], $adminId, json_encode(['xl' => $id, 'ref' => $l['ref']])]);
            $wid = (int)$pdo->lastInsertId();
            $pdo->prepare("INSERT INTO xl_users (link_id, ext_id, name, email, role) VALUES (?, ?, ?, ?, 'owner') ON DUPLICATE KEY UPDATE role = 'owner', status = 'on'")->execute([$id, (string)$o['id'], (string)$o['name'], (string)$o['email']]);
            $pdo->prepare("INSERT INTO ws_approvals (workspace_id, admin_id, action, old_state, new_state) VALUES (?, ?, 'admin_create', NULL, 'approved')")->execute([$wid, $adminId]);
            if (($r['country'] ?? '') !== '') save_setting('country_' . $wid, (string)$r['country'], $pdo);
        }
        $pdo->prepare('UPDATE xl_links SET status = ?, workspace_id = ?, note = ?, max_users = ' . ($to === 'approved' ? '?' : 'COALESCE(?, max_users)') . ', decided_by = ?, decided_at = NOW() WHERE id = ?')->execute([$to, $wid ?: null, mb_substr($note, 0, 300), $max, $adminId, $id]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('xl_decide: ' . $e->getMessage()); return t('تعذّر حفظ القرار، ولم يتغير شيء. حاول مرة أخرى.'); }
    if ($to === 'stopped') xl_tokens_off($id, $wid);
    xl_log((int)$l['system_id'], $id, $adminId, $to, $note); log_activity('xl.' . $to, '#' . $id);
    if (!empty($l['requested_by']) && $wid) try { notif_add($wid, (int)$l['requested_by'], null, 'approval', [$to === 'approved' ? 'وافقت إدارة المنصة على ربط شركتك بنظام %s.' : ($to === 'rejected' ? 'رفضت إدارة المنصة ربط شركتك بنظام %s.' : 'أوقفت إدارة المنصة ربط شركتك بنظام %s.'), (string)xl_link($id)['sys_name']]); } catch (Throwable $e) {}
    return null;
}

/** المالك يوقف الربط من شركته، أو يمنع مستخدمًا أو يسمح له */
function xl_owner_act(int $wid, int $uid, string $act, int $id): ?string
{
    $pdo = db();
    if ($act === 'xl_stop' || $act === 'xl_cancel') {
        $u = $pdo->prepare('UPDATE xl_links SET status = ?, decided_at = NOW() WHERE id = ? AND workspace_id = ? AND status = ?'); $u->execute(['cancelled', $id, $wid, $act === 'xl_stop' ? 'approved' : 'pending']);
        if (!$u->rowCount()) return t('تغيّرت حالة هذا الطلب. حدّث الصفحة وراجعها.');
        $l = xl_link($id); xl_tokens_off($id, $wid); xl_log((int)$l['system_id'], $id, $uid, 'cancelled'); log_activity('xl.stopped', $l['sys_name']); return null;
    }
    $st = $pdo->prepare('SELECT x.*, l.id lid FROM xl_users x JOIN xl_links l ON l.id = x.link_id WHERE x.id = ? AND l.workspace_id = ?'); $st->execute([$id, $wid]); $x = $st->fetch(); if (!$x) return t('هذا المستخدم لم يعد موجودًا.');
    $l = xl_link((int)$x['lid']);
    if ($act === 'xl_user_off') { try { xl_user_off($l, $x, (int)$l['system_id']); } catch (XlError $e) { return t('لا يمكن منع مالك الشركة.'); } log_activity('xl.user_off', $x['name']); return null; }
    if ($act !== 'xl_user_on') return t('طلب غير معروف.');
    if ($l['max_users'] !== null && $x['status'] !== 'on') { $c = $pdo->prepare("SELECT COUNT(*) FROM xl_users WHERE link_id = ? AND status = 'on'"); $c->execute([(int)$x['lid']]); if ((int)$c->fetchColumn() >= (int)$l['max_users']) return t('اكتمل عدد المستخدمين المسموح لهذا الربط.'); }
    $back = $x['user_id'] && xl_member_role($wid, (int)$x['user_id']) === '';
    if (!($x['role'] === 'owner' && !$x['user_id']) && ($back || !$x['user_id']) && ($x['role'] === 'owner' || !valid_role((string)$x['role'], $wid))) return t('دور هذا المستخدم لم يعد موجودًا. أضفه من صفحة الفريق.');
    $pdo->prepare("UPDATE xl_users SET status = 'on', created = IF(user_id IS NULL, 0, created) WHERE id = ?")->execute([$id]);
    if ($back) setting_json_edit('ws_removed_' . $wid, function (array $r) use ($x) { unset($r[(string)$x['user_id']]); return $r; });
    if ($x['user_id'] && xl_member_role($wid, (int)$x['user_id']) === '') {
        $role = (string)$x['role'];
        $pdo->prepare("INSERT INTO workspace_users (workspace_id, user_id, role, status, invited_by) VALUES (?, ?, ?, 'active', ?) ON DUPLICATE KEY UPDATE status = 'active', role = VALUES(role)")->execute([$wid, (int)$x['user_id'], $role, $uid]);
    }
    xl_log((int)$l['system_id'], (int)$x['lid'], $uid, 'user_on', $x['name']); log_activity('xl.user_on', $x['name']); return null;
}

function xl_pending_n(): int { try { return (int)db()->query("SELECT COUNT(*) FROM xl_links WHERE status = 'pending'")->fetchColumn(); } catch (Throwable $e) { return 0; } }
function xl_status_badge(string $s): string
{
    $m = ['pending' => [t('بانتظار الموافقة'), 'bg-amber-100 text-amber-800'], 'approved' => [t('يعمل'), 'bg-emerald-100 text-emerald-800'], 'rejected' => [t('مرفوض'), 'bg-rose-100 text-rose-800'], 'stopped' => [t('متوقف'), 'bg-ink-100 text-ink-700'], 'cancelled' => [t('أوقفته الشركة'), 'bg-ink-100 text-ink-700']][$s] ?? [$s, 'bg-ink-100 text-ink-700'];
    return '<span class="badge ' . $m[1] . '">' . e($m[0]) . '</span>';
}
function xl_op_label(string $op): string
{
    return ['request' => t('طلب ربط'), 'approved' => t('موافقة'), 'rejected' => t('رفض'), 'stopped' => t('إيقاف'), 'cancelled' => t('أوقفته الشركة'), 'user_add' => t('مستخدم جديد'), 'user_off' => t('منع مستخدم'), 'user_on' => t('السماح لمستخدم'), 'login' => t('دخول'), 'confirm' => t('ربط حساب سابق')][$op] ?? $op;
}
