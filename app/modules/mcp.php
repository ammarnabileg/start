<?php
/**
 * خادم MCP: يخلي المستخدم يربط تطبيق ChatGPT أو Claude بالمنصة ويشغّل الشغل من هناك.
 * الصفحة p=mcp بتقدّم JSON-RPC (بروتوكول MCP). المصادقة توكن Bearer لكل شركة.
 * الإصدار الأول: أدوات قراءة + إنشاء خطة محتوى (آمن: مفيش نشر ولا صرف إعلانات ولا حذف).
 */

/** بداية رموز الربط الجديدة. الرموز الأقدم (wtd_) تبقى صالحة لأن التحقق بالهاش لا بالبداية */
const MCP_KEY_PREFIX = 'sk-an-';

/** ينشئ توكن جديد (يرجّع النص الصريح مرة واحدة فقط؛ نخزّن الهاش بس) */
function mcp_token_create(int $wid, int $uid, string $name, string $scopes = 'read', int $days = 0): string
{
    $plain = MCP_KEY_PREFIX . bin2hex(random_bytes(24));
    db()->prepare('INSERT INTO mcp_tokens (workspace_id, user_id, name, token_hash, scopes, ttl_days, expires_at) VALUES (?, ?, ?, ?, ?, ?, NOW() + INTERVAL ? DAY)') // بلا مدة: الناتج NULL
        ->execute([$wid, $uid ?: null, mb_substr(trim($name), 0, 120) ?: 'MCP', hash('sha256', $plain), in_array($scopes, ['read', 'write', 'publish', 'admin'], true) ? $scopes : 'read', $days ?: null, $days ?: null]);
    return $plain;
}

/** صلاحيات متدرّجة: admin ⊇ publish ⊇ write ⊇ read */
function mcp_scope_allows(string $have, string $need): bool
{
    $rank = ['read' => 1, 'write' => 2, 'publish' => 3, 'admin' => 4];
    return ($rank[$have] ?? 1) >= ($rank[$need] ?? 9);
}

/** دور صاحب الرمز الآن في الشركة. null = لم يعد عضوًا */
function mcp_user_role(int $wid, int $uid): ?string
{
    // حساب موقوف: رموزه تتوقف معه
    $q = db()->prepare("SELECT wu.role FROM workspace_users wu JOIN users u ON u.id = wu.user_id AND COALESCE(u.status, 'active') = 'active' WHERE wu.workspace_id = ? AND wu.user_id = ? AND wu.status = 'active'"); $q->execute([$wid, $uid]);
    $r = $q->fetchColumn(); if ($r !== false) return (string)$r;
    $q = db()->prepare("SELECT 1 FROM users WHERE id = ? AND role = 'admin' AND COALESCE(status, 'active') = 'active'"); $q->execute([$uid]);
    return $q->fetchColumn() ? 'owner' : null;
}
/** نطاق الرمز لا يتجاوز دور صاحبه الحالي: تخفيض الدور يخفّض الرمز معه */
function mcp_cap_scope(int $wid, string $role, string $scope): string
{
    if ($role === 'owner') return $scope;
    $p = role_permissions($role, $wid); $h = function ($x) use ($p) { return in_array($x, $p, true); };
    $max = $h('posts.manage') ? ($h('settings.manage') && $h('ads.spend') ? 'admin' : 'publish') : ($h('posts.create') || $h('crm.manage') || $h('automations.manage') ? 'write' : 'read');
    return mcp_scope_allows($max, $scope) ? $scope : $max;
}
/** الأداة مسموحة لدور هذا العضو؟ (الربط الخارجي وواتساب يعملان باسم الشركة، فنفحص الدور الحقيقي هنا) */
function mcp_user_tool_ok(int $wid, int $uid, string $name): bool
{
    if ($uid <= 0) return true;
    $role = mcp_user_role($wid, $uid); if ($role === null) return false; if ($role === 'owner') return true;
    $w = db()->prepare('SELECT * FROM workspaces WHERE id = ?'); $w->execute([$wid]); $row = $w->fetch(); if (!$row) return false;
    $row['my_role'] = $role; $prev = $GLOBALS['__ws_override'] ?? null; $GLOBALS['__ws_override'] = $row;
    try { return !module_enabled(mcp_tool_module($name)) || copilot_tool_ok($name); } finally { if ($prev) $GLOBALS['__ws_override'] = $prev; else unset($GLOBALS['__ws_override']); }
}

/** يحوّل توكن صريح لصفّه، ويحدّث آخر استخدام. null لو غير صالح */
function mcp_token_resolve(string $plain): ?array
{
    $plain = trim($plain); if ($plain === '') return null;
    $st = db()->prepare('SELECT *, NOW() AS db_now FROM mcp_tokens WHERE token_hash = ? LIMIT 1'); $st->execute([hash('sha256', $plain)]);
    $row = $st->fetch(); if (!$row || (!empty($row['expires_at']) && $row['expires_at'] <= $row['db_now'])) return null;
    if (ws_closed((int)$row['workspace_id'])) return null;
    if ((int)($row['user_id'] ?? 0) > 0) { // رمز عضو أُزيل من الشركة لا يعمل (مدير المنصة مستثنى)
        $role = mcp_user_role((int)$row['workspace_id'], (int)$row['user_id']); if ($role === null) return null;
        $row['scopes'] = mcp_cap_scope((int)$row['workspace_id'], $role, (string)$row['scopes']);
    }
    try { db()->prepare('UPDATE mcp_tokens SET last_used_at = NOW() WHERE id = ?')->execute([$row['id']]); } catch (Throwable $e) {}
    return $row;
}

function mcp_tokens_list(int $wid): array
{
    $st = db()->prepare('SELECT t.id, t.name, t.scopes, t.last_used_at, t.created_at, t.expires_at, (t.expires_at IS NOT NULL AND t.expires_at <= NOW()) AS dead, t.user_id, u.name AS user_name FROM mcp_tokens t LEFT JOIN users u ON u.id = t.user_id WHERE t.workspace_id = ? ORDER BY t.id DESC'); $st->execute([$wid]);
    return $st->fetchAll();
}
/** صف رمز واحد في هذه الشركة، أو null */
function mcp_token_row(int $wid, int $id): ?array
{
    $st = db()->prepare('SELECT id, name, scopes, user_id FROM mcp_tokens WHERE id = ? AND workspace_id = ?'); $st->execute([$id, $wid]);
    return $st->fetch() ?: null;
}
function mcp_token_delete(int $wid, int $id): bool { $st = db()->prepare('DELETE FROM mcp_tokens WHERE id = ? AND workspace_id = ?'); $st->execute([$id, $wid]); return $st->rowCount() > 0; }
/** رموز عضو في شركة: تُحذف عند خروجه منها أو إزالته */
function mcp_tokens_delete_user(int $wid, int $uid): int { $st = db()->prepare('DELETE FROM mcp_tokens WHERE workspace_id = ? AND user_id = ?'); $st->execute([$wid, $uid]); return $st->rowCount(); }
function mcp_tokens_delete_all(int $wid): int { $st = db()->prepare('DELETE FROM mcp_tokens WHERE workspace_id = ?'); $st->execute([$wid]); return $st->rowCount(); }
/** تغيير صلاحية توكن قائم (بدون تغيير قيمته). */
function mcp_token_set_scope(int $wid, int $id, string $scope): bool
{
    $scope = in_array($scope, ['read', 'write', 'publish', 'admin'], true) ? $scope : 'read';
    $st = db()->prepare('UPDATE mcp_tokens SET scopes = ? WHERE id = ? AND workspace_id = ?');
    $st->execute([$scope, $id, $wid]); return $st->rowCount() > 0;
}
/** إعادة توليد قيمة رمز قائم لصاحبه فقط: الرمز يعمل باسم من أنشأه، فلا يستلم قيمته عضو آخر. '' = غير موجود أو ليس له */
function mcp_token_regen(int $wid, int $id, int $uid): string
{
    if ($uid <= 0) return '';
    $plain = MCP_KEY_PREFIX . bin2hex(random_bytes(24));
    $st = db()->prepare('UPDATE mcp_tokens SET token_hash = ?, last_used_at = NULL, expires_at = NOW() + INTERVAL ttl_days DAY WHERE id = ? AND workspace_id = ? AND user_id = ?');
    $st->execute([hash('sha256', $plain), $id, $wid, $uid]);
    return $st->rowCount() > 0 ? $plain : '';
}

/** يسجّل إجراء بانتظار موافقة المستخدم من داخل المنصة (لا يُنفَّذ تلقائيًا) */
function mcp_action_create(int $wid, ?int $tokenId, string $type, string $summary, array $payload): int
{
    db()->prepare('INSERT INTO mcp_actions (workspace_id, token_id, type, summary, payload) VALUES (?, ?, ?, ?, ?)')
        ->execute([$wid, $tokenId ?: null, $type, mb_substr($summary, 0, 400), json_encode($payload, JSON_UNESCAPED_UNICODE)]);
    return (int)db()->lastInsertId();
}
function mcp_actions_pending(int $wid): array
{
    $st = db()->prepare("SELECT * FROM mcp_actions WHERE workspace_id = ? AND status = 'pending' ORDER BY id DESC"); $st->execute([$wid]); return $st->fetchAll();
}
function mcp_actions_recent(int $wid, int $n = 10): array
{
    $st = db()->prepare("SELECT a.*, k.name tk_name, u.name user_name FROM mcp_actions a LEFT JOIN mcp_tokens k ON k.id = a.token_id AND k.workspace_id = a.workspace_id LEFT JOIN users u ON u.id = k.user_id WHERE a.workspace_id = ? AND a.status <> 'pending' ORDER BY a.id DESC LIMIT " . max(1, min(50, $n))); $st->execute([$wid]); return $st->fetchAll();
}

/** المستخدم يوافق أو يرفض إجراءً. الموافقة بتنفّذ النشر فعليًا عبر Zernio. */
function mcp_action_resolve(int $wid, int $id, bool $approve): array
{
    $st = db()->prepare("SELECT * FROM mcp_actions WHERE id = ? AND workspace_id = ? AND status = 'pending'"); $st->execute([$id, $wid]);
    $a = $st->fetch(); if (!$a) return ['ok' => false, 'error' => t('الإجراء غير موجود أو تم حسمه.')];
    if (!$approve) { db()->prepare("UPDATE mcp_actions SET status = 'rejected', resolved_at = NOW() WHERE id = ?")->execute([$id]); return ['ok' => true, 'status' => 'rejected']; }
    $payload = json_decode((string)$a['payload'], true) ?: [];
    try {
        $res = mcp_action_execute($wid, (string)$a['type'], $payload);
        db()->prepare("UPDATE mcp_actions SET status = 'done', result = ?, resolved_at = NOW() WHERE id = ?")->execute([mb_substr($res, 0, 600), $id]);
        return ['ok' => true, 'status' => 'done', 'result' => $res];
    } catch (Throwable $e) {
        db()->prepare("UPDATE mcp_actions SET status = 'failed', result = ?, resolved_at = NOW() WHERE id = ?")->execute([mb_substr($e->getMessage(), 0, 600), $id]);
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/** ينشر فورًا (بصلاحية publish، بدون موافقة) ويسجّل العملية في سجل audit. */
function mcp_do_publish(int $tokenId, string $type, string $summary, array $payload, callable $text, callable $err): array
{
    $wid = (int)ws('id');
    try {
        $res = mcp_action_execute($wid, $type, $payload);
        db()->prepare("INSERT INTO mcp_actions (workspace_id, token_id, type, summary, payload, status, result, resolved_at) VALUES (?, ?, ?, ?, ?, 'done', ?, NOW())")
            ->execute([$wid, $tokenId ?: null, $type, mb_substr($summary, 0, 400), json_encode($payload, JSON_UNESCAPED_UNICODE), mb_substr($res, 0, 600)]);
        return $text($res);
    } catch (Throwable $e) {
        db()->prepare("INSERT INTO mcp_actions (workspace_id, token_id, type, summary, payload, status, result, resolved_at) VALUES (?, ?, ?, ?, ?, 'failed', ?, NOW())")
            ->execute([$wid, $tokenId ?: null, $type, mb_substr($summary, 0, 400), json_encode($payload, JSON_UNESCAPED_UNICODE), mb_substr($e->getMessage(), 0, 600)]);
        return $err($e->getMessage());
    }
}

/** قواعد الوسائط لكل منصة، مشتركة بين صفحة «منشور جديد» وأدوات النشر هنا. $types: نوع كل مرفق (image|gif|video|document). */
function mcp_post_media_errors(array $types, array $plNames): array
{
    $errs = []; $n = count($types); $nv = count(array_filter($types, function ($x) { return $x === 'video'; }));
    $needM = array_values(array_intersect($plNames, ['instagram', 'tiktok', 'pinterest']));
    if ($needM && !$n) $errs[] = t('%s يحتاج صورة أو فيديو. أضف صورة، أو احفظه مسودة، أو أزِل الحساب.', implode('، ', array_map('platform_label', $needM)));
    if (in_array('youtube', $plNames, true) && !$nv) $errs[] = t('يوتيوب يحتاج فيديو.');
    if (in_array('tiktok', $plNames, true)) {
        if ($nv && $n > 1) $errs[] = ($nv > 1 ? t('تيك توك يقبل فيديو واحدًا في المنشور. أبقِ فيديو واحدًا فقط.') : t('تيك توك لا يقبل صورًا أو ملفات مع الفيديو في المنشور نفسه. أبقِ الفيديو وحده، أو أزِل حساب تيك توك من هذا المنشور.')) . ' ' . t('المرفق الآن — فيديو: %s، ملفات أخرى: %s.', (string)$nv, (string)($n - $nv));
        elseif (in_array('document', $types, true)) $errs[] = t('تيك توك لا يقبل ملفات PDF. أزِل الملف، أو أزِل حساب تيك توك من هذا المنشور.');
    }
    foreach (['instagram' => 10, 'threads' => 10] as $pk => $mx) if (in_array($pk, $plNames, true) && $n > $mx) $errs[] = t('%s يقبل %s ملفات على الأكثر في المنشور، وأضفت %s.', platform_label($pk), $mx, $n);
    return $errs;
}

/** الشركة تشترط موافقة المدير وصاحب الرمز عضو بلا «إدارة المنشورات»: لا نشر مباشر من الأدوات (كما في صفحة «منشور جديد»). */
function mcp_approval_block(int $tokenId): ?string
{
    $wid = (int)ws('id');
    if (!$tokenId || setting('post_approval_' . $wid, '0') !== '1') return null;
    try {
        $q = db()->prepare('SELECT user_id FROM mcp_tokens WHERE id = ? AND workspace_id = ?'); $q->execute([$tokenId, $wid]); $uid = (int)$q->fetchColumn();
        if ($uid <= 0) return null; // رمز عام أنشأه صاحب الشركة
        $r = db()->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $r->execute([$wid, $uid]); $role = $r->fetchColumn();
        if ($role === false) return null; // مدير المنصة
        if ($role === 'owner' || in_array('posts.manage', role_permissions((string)$role, $wid), true)) return null;
    } catch (Throwable $e) { return null; }
    return 'This workspace requires a manager to approve posts, and the user behind this token cannot publish directly. Create the post from the New Post page so it goes to approval, or use a token of a user who can manage posts.';
}

/** ينفّذ الإجراء (نشر/جدولة). بيشتغل جوه سياق الشركة. */
function mcp_action_execute(int $wid, string $type, array $payload): string
{
    return ai_as_workspace($wid, function () use ($type, $payload, $wid) {
        $z = zernio_or_null($e); if (!$z) throw new RuntimeException(t('اربط مزود النشر أولًا.'));
        $accs = array_values(array_filter(array_map('strval', (array)($payload['accounts'] ?? []))));
        if (!$accs) throw new RuntimeException(t('لم تُحدَّد حسابات للنشر.'));
        $when = in_array($payload['when'] ?? '', ['now', 'queue', 'schedule'], true) ? $payload['when'] : 'schedule';
        if ($type === 'bank_publish') {
            $ids = array_values(array_filter(array_map('intval', (array)($payload['item_ids'] ?? []))));
            if (!$ids || !function_exists('cpl_publish')) throw new RuntimeException(t('عناصر غير صالحة.'));
            if (count($ids) > 60) throw new RuntimeException(t('حدّد 60 منشورًا على الأكثر في المرة الواحدة.'));
            // الموعد "Y-m-d H:i" أو بلا ثوانٍ: نوحّده لصيغة cpl_publish بتوقيت الشركة، والفحص (ماضٍ/صيغة) جواها
            $times = array_map(function ($x) { $x = str_replace(' ', 'T', trim((string)$x)); return preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/', $x) ? $x . ':00' : $x; }, array_values((array)($payload['times'] ?? [])));
            @set_time_limit(60 + 10 * count($ids)); $r = cpl_publish($z, $ids, $accs, $when, $times);
            $ok = count(array_filter($r, function ($x) { return !empty($x['ok']); })); $why = [];
            foreach ($r as $x) if (empty($x['ok'])) $why[] = '#' . (int)$x['id'] . ': ' . (string)($x['error'] ?? ''); elseif (!empty($x['warn'])) $why[] = '#' . (int)$x['id'] . ': ' . $x['warn'];
            if (!$ok) throw new RuntimeException(t('لم يُنشر أي منشور.') . ' ' . implode(' | ', array_slice($why, 0, 10)));
            return t('تم: %s منشور.', $ok) . ($why ? ' ' . implode(' | ', array_slice($why, 0, 10)) : '');
        }
        // post: نص حر
        $text = trim((string)($payload['text'] ?? '')); if ($text === '') throw new RuntimeException(t('النص فارغ.'));
        // Zernio بيطلب platform + accountId لكل حساب. نجيب نوع كل حساب (وده كمان بيتأكد إن الحساب بتاع الشركة)
        $pmap = []; foreach (acc_filter($z->accounts(zernio_profile())) as $a) $pmap[(string)$a['_id']] = (string)($a['platform'] ?? '');
        $platforms = [];
        foreach ($accs as $id) { $plat = $pmap[(string)$id] ?? ''; if ($plat === '') throw new RuntimeException(t('الحساب غير معروف أو لا يتبع هذه الشركة: %s', $id)); $it0 = ['platform' => $plat, 'accountId' => (string)$id];
            // الإعدادات التي تبنيها صفحة «منشور جديد» لكل منصة، وبدونها ترفض المنصة المنشور
            if ($plat === 'tiktok') $it0['platformSpecificData'] = ['privacyLevel' => 'PUBLIC_TO_EVERYONE', 'allowComment' => true, 'allowDuet' => true, 'allowStitch' => true, 'contentPreviewConfirmed' => true, 'expressConsentGiven' => true];
            elseif ($plat === 'youtube') $it0['platformSpecificData'] = ['title' => mb_substr(trim((string)strtok($text, "\n")), 0, 100), 'visibility' => 'public', 'madeForKids' => false];
            elseif ($plat === 'pinterest') { $bd = []; try { $bd = pub_pinterest_boards($z, (string)$id); } catch (Throwable $e) {} if (empty($bd[0]['id'])) throw new RuntimeException(t('اختر لوحة بنترست التي يُنشر عليها المنشور.')); $it0['platformSpecificData'] = ['boardId' => (string)$bd[0]['id'], 'title' => mb_substr(trim((string)strtok($text, "\n")), 0, 100)]; }
            $platforms[] = $it0; }
        $own = mcpp_texts($payload['platform_texts'] ?? null); if ($own) $platforms = mcpp_apply($platforms, $own);
        $p = ['content' => $text, 'platforms' => $platforms, 'timezone' => site_timezone()];
        // ميديا من المكتبة: نحوّل كل id لرابط عام يفهمه Zernio (صورة/فيديو/مستند)
        $mids = array_slice(array_values(array_filter(array_map('intval', (array)($payload['media_ids'] ?? [])))), 0, 10);
        if ($mids && function_exists('media_get') && function_exists('media_public_url')) {
            $items = [];
            foreach ($mids as $mid) {
                $m = media_get($wid, $mid); if (!$m || !empty($m['deleted_at'])) throw new RuntimeException(t('ملف المكتبة %s غير موجود.', $mid));
                $kind = function_exists('media_kind') ? media_kind((string)($m['mime'] ?? '')) : 'image';
                $type = $kind === 'video' ? 'video' : ($kind === 'image' ? 'image' : 'document');
                $items[] = ['type' => $type, 'url' => media_public_url($z, $wid, $mid, 'mcp_post', mb_substr($text, 0, 80))];
            }
            if ($items) $p['mediaItems'] = $items;
        }
        // القواعد نفسها التي تطبّقها صفحة «منشور جديد» قبل الإرسال
        $mErr = mcp_post_media_errors(array_map(function ($m) { return (string)($m['type'] ?? ''); }, (array)($p['mediaItems'] ?? [])), array_values(array_unique(array_column($platforms, 'platform'))));
        if ($mErr) throw new RuntimeException(implode(' ', $mErr));
        $v = null; try { $v = pub_validate_post($z, ['content' => $text, 'platforms' => $platforms] + (!empty($p['mediaItems']) ? ['mediaItems' => $p['mediaItems']] : [])); } catch (Throwable $e) { $v = null; }
        if (is_array($v) && empty($v['valid']) && !empty($v['errors'])) { $e0 = (array)$v['errors'][0]; throw new RuntimeException(trim(platform_label((string)($e0['platform'] ?? '')) . ': ' . pub_err_text((string)($e0['error'] ?? '')))); }
        if ($when === 'now') $p['publishNow'] = true;
        elseif ($when === 'queue') {
            $prof = current_profile_id($z); if (!$prof) throw new RuntimeException(t('الشركة دي لسه مش مربوطة بخدمة النشر، فمش ممكن استخدام الطابور.'));
            $qs = null; try { $qs = pub_queues($z, (string)$prof); } catch (Throwable $e) { $qs = null; }
            $rq = $qs === null ? null : pub_queue_ready($qs); if ($qs !== null && !$rq) throw new RuntimeException(t('لا يوجد طابور مفعّل له مواعيد. فعّل الطابور أو أضف مواعيده، أو اختر «جدولة».'));
            $p['queuedFromProfile'] = $prof; if ($rq && empty($rq['isDefault']) && !empty($rq['_id'])) $p['queueId'] = (string)$rq['_id'];
        } else {
            $at = mcp_time((string)($payload['time'] ?? '')); $tz = new DateTimeZone(site_timezone());
            $dt = preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d$/', $at) ? DateTime::createFromFormat('Y-m-d\TH:i:s', $at, $tz) : false;
            if (!$dt || $dt->format('Y-m-d\TH:i:s') !== $at) throw new RuntimeException(t('موعد غير صحيح.') . ' YYYY-MM-DDTHH:MM:SS'); // تاريخ حقيقي لا مجرد شكل
            if ($dt < new DateTime('now', $tz)) throw new RuntimeException(t('وقت النشر لازم يكون في المستقبل.'));
            $p['scheduledFor'] = $at;
        }
        // الطلب نفسه خلال دقيقتين (إعادة محاولة من الوكيل) لا يُنشر مرتين
        $sig = sha1(json_encode([$text, $accs, $when, $p['scheduledFor'] ?? '', $mids] + ($own ? ['own' => $own] : []))); $r = [];
        $rs = mo_send('mcp_post:' . $sig, function () use ($z, $p, &$r) { Zernio::$idem = 'mcp-' . bin2hex(random_bytes(12)); $r = $z->createPost($p); }, 120, function (int $s) use ($z, $text) {
            foreach ((array)(wa_fresh(function () use ($z) { return $z->posts(['limit' => 30, 'profileId' => zernio_profile()]); })['posts'] ?? []) as $x) if (trim((string)($x['content'] ?? '')) === $text && (strtotime((string)($x['createdAt'] ?? '')) ?: 0) >= $s) return true;
            return false; });
        if ($rs === 'dup' || $rs === 'busy') throw new RuntimeException(t('المنشور اتبعت خلاص — منعنا نسخة مكررة.'));
        if ($rs !== 'ok') throw new RuntimeException(t('لم يصلنا تأكيد من خدمة النشر، وربما نُشر المنشور. راجع صفحة المنشورات قبل إعادة المحاولة.'));
        if (function_exists('log_activity')) log_activity('post.create_pro', json_encode(['v' => 2, 'mode' => $when, 'id' => (string)($r['post']['_id'] ?? ''), 'plat' => array_values(array_unique(array_column($platforms, 'platform'))), 'n' => count($platforms), 'text' => mb_substr(trim(preg_replace('/\s+/u', ' ', $text)), 0, 160), 'at' => (string)($p['scheduledFor'] ?? ''), 'x' => 1, 'media' => count((array)($p['mediaItems'] ?? [])), 'via' => 'mcp'], JSON_UNESCAPED_UNICODE));
        return t('تم إرسال المنشور (%s).', $when);
    });
}

/** تعريفات الأدوات (الشكل اللي MCP بيطلبه) */
/** ما يُعلَن للتطبيقات: بلا مفاتيح داخلية، ومعه تلميحات القراءة والحذف. بدونها يعامل ChatGPT وClaude كل أداة كأنها تعدّل البيانات، فيطلبان تأكيدًا أو يمنعانها */
function mcp_tools_public(array $tools): array
{
    $ro = '/^(list_|get_|read_|tender_|crm_list_|crm_get_)|^(analytics_summary|best_posting_times|workspace_overview|daily_brief|sales_report|goals_status|ad_performance|crm_pipeline|market_index|ext_status|ext_company)$/';
    $clean = function ($s) use (&$clean) { // خيار فارغ في enum ترفضه بعض التطبيقات
        if (!is_array($s)) return $s;
        if (isset($s['enum']) && is_array($s['enum'])) $s['enum'] = array_values(array_filter($s['enum'], function ($x) { return $x !== ''; }));
        foreach ($s as $k => $v) if ($k !== 'enum' && is_array($v)) $s[$k] = $clean($v);
        return $s;
    };
    return array_map(function ($t) use ($ro, $clean) {
        $n = (string)$t['name']; $r = (bool)preg_match($ro, $n);
        $s = $clean($t['inputSchema'] ?? []); if (empty($s['properties'])) $s = ['type' => 'object', 'properties' => new stdClass()];
        return ['name' => $n, 'title' => ucfirst(str_replace('_', ' ', $n)), 'description' => (string)$t['description'], 'inputSchema' => $s,
            'annotations' => $r ? ['readOnlyHint' => true, 'openWorldHint' => false] : ['readOnlyHint' => false, 'destructiveHint' => (bool)preg_match('/delete|remove|launch|publish|manage_design|cancel/', $n), 'idempotentHint' => false, 'openWorldHint' => (bool)preg_match('/launch|publish|schedule|reply|message|linkedin/', $n)]] + (isset($t['_meta']) ? ['_meta' => $t['_meta']] : []);
    }, $tools);
}

/** صورة بحجم تقبله تطبيقات المحادثة: الأصل قد يبلغ ميجابايتات فيُرفض الرد كله. null = تعذّر التصغير */
function mcp_image(string $raw, string $mime): ?array
{
    $ok = in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true);
    if (!$ok || strlen($raw) > 300000) {
        $i = function_exists('imagecreatefromstring') ? @getimagesizefromstring($raw) : false;
        if (!$i || $i[0] * $i[1] > 40000000 || !($im = @imagecreatefromstring($raw))) return null;
        $k = min(1, 1200 / max($i[0], $i[1])); $w = max(1, (int)round($i[0] * $k)); $h = max(1, (int)round($i[1] * $k));
        $o = imagecreatetruecolor($w, $h); imagefill($o, 0, 0, imagecolorallocate($o, 255, 255, 255)); imagecopyresampled($o, $im, 0, 0, 0, 0, $w, $h, $i[0], $i[1]);
        foreach ([82, 65, 45] as $q) { ob_start(); imagejpeg($o, null, $q); $raw = (string)ob_get_clean(); if (strlen($raw) <= 300000) break; }
        imagedestroy($im); imagedestroy($o); $mime = 'image/jpeg'; if ($raw === '') return null;
    }
    return ['type' => 'image', 'data' => base64_encode($raw), 'mimeType' => $mime];
}

function mcp_tools(): array
{
    return [
        ['name' => 'list_social_accounts', 'description' => 'List the social accounts connected to this workspace, with the platform, name, and id of each one.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'list_posts', 'description' => 'List recent posts and the status of each one: scheduled, published, draft, failed, or partial (some platforms failed).', 'inputSchema' => ['type' => 'object', 'properties' => ['status' => ['type' => 'string', 'enum' => ['', 'scheduled', 'published', 'draft', 'failed', 'partial'], 'description' => 'Optional status filter. partial = published on some platforms and failed on others'], 'limit' => ['type' => 'integer', 'description' => 'Max posts (1-50)'], 'page' => ['type' => 'integer', 'description' => 'Page number from 1, to go through every post. With it the result is {page, has_more, total, posts}: keep asking for the next page while has_more is true. Collect all ids first, then edit. total is the number of posts.']]]],
        ['name' => 'list_content_bank', 'description' => 'List the posts in the content bank. These are approved AI posts that are ready to schedule or publish.', 'inputSchema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer']]]],
        ['name' => 'get_company_brief', 'description' => 'Get the company summary the platform keeps up to date and uses for every AI post. It covers the services, the audience, and the brand voice.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'list_content_plans', 'description' => 'List the AI content plans in this workspace, with the status of each plan and how many of its posts are ready.', 'inputSchema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer']]]],
        ['name' => 'create_content_plan', 'description' => 'Start a new AI content plan. The platform writes a full plan from the company knowledge base (KB): topics, captions, and image and video prompts, and generates the images (and videos when video=true) into the content bank for review. It publishes nothing. Tips: call get_company_brief first so you know the company; if the user wants a specific visual style, ASK them for a reference image, add it via the media library, and pass its id in reference_media_ids. Large counts cost real money and take time - suggest batches.', 'inputSchema' => ['type' => 'object', 'required' => ['goal'], 'properties' => [
            'goal' => ['type' => 'string', 'description' => 'What the campaign should achieve'],
            'count' => ['type' => 'integer', 'description' => 'Number of posts (default 12)'],
            'language' => ['type' => 'string', 'enum' => ['ar', 'en', 'ar_en', 'en_ar'], 'description' => 'Content language (default ar)'],
            'dialect' => ['type' => 'string', 'description' => 'Arabic dialect or tone, such as "saudi" or "egyptian", or free text'],
            'audience' => ['type' => 'string', 'description' => 'Target audience (optional)'],
            'tone' => ['type' => 'string', 'description' => 'Tone of voice (optional)'],
            'video' => ['type' => 'boolean', 'description' => 'Also generate a video per post (slower, costs more)'],
            'reference_media_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Reference image ids (from list_media) to match the visual style'],
        ]]],
        ['name' => 'generate_plan_media', 'description' => 'Generate the real images (and videos) for every post of a content plan made by create_content_plan. Call it after the plan status is "review" (see list_content_plans). It queues real generation in the background using the workspace image/video provider; results appear on the plan for review and publish nothing. Costs real money; video is much slower. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['plan_id'], 'properties' => ['plan_id' => ['type' => 'integer', 'description' => 'Content plan id'], 'media' => ['type' => 'string', 'enum' => ['image', 'video', 'both'], 'description' => 'What to generate (default image)']]]],
        ['name' => 'track_progress', 'description' => 'Show the user a live progress bar on the platform dashboard for a long batch (more than 10 calls of the same tool). Call it once before the batch with a short title, the total and the tool name. The bar then advances by itself after every successful call. No need to call it again.', 'inputSchema' => ['type' => 'object', 'required' => ['title', 'total', 'tool'], 'properties' => ['title' => ['type' => 'string', 'description' => 'Short title in the language of the user, such as: Edit scheduled posts'], 'total' => ['type' => 'integer', 'description' => 'How many calls the batch has'], 'tool' => ['type' => 'string', 'description' => 'Tool used for each item, such as update_post'], 'done' => ['type' => 'integer', 'description' => 'Items already finished (default 0)']]]],
        ['name' => 'schedule_post', 'description' => 'Publish or schedule a post to the chosen accounts. This needs a token with publish permission. It runs right away with no approval step, and the platform records every post in its activity log.', 'inputSchema' => ['type' => 'object', 'required' => ['text', 'account_ids'], 'properties' => [
            'text' => ['type' => 'string', 'description' => 'Post text'],
            'account_ids' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Target account ids (from list_social_accounts)'],
            'when' => ['type' => 'string', 'enum' => ['now', 'queue', 'schedule'], 'description' => 'now, queue, or schedule (default schedule)'],
            'time' => ['type' => 'string', 'description' => 'For schedule: local time YYYY-MM-DDTHH:MM:SS'],
            'media_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Optional media library ids (images or videos, from list_media) to attach to the post. Up to 10.'],
            'platform_texts' => ['type' => 'array', 'description' => 'Optional own text per platform or per account inside the same post. Platforms not listed use the general text.', 'items' => ['type' => 'object', 'required' => ['text'], 'properties' => ['platform' => ['type' => 'string', 'description' => 'linkedin, twitter (X), instagram, facebook, tiktok, youtube, threads...'], 'account_id' => ['type' => 'string', 'description' => 'Use instead of platform to target one account'], 'text' => ['type' => 'string', 'description' => 'Text for it. When editing, an empty text returns it to the general text']]]],
        ]]],
        ['name' => 'get_post', 'description' => 'Read one post in full: the whole text, the own text of each platform, the accounts, media, time and status, and whether it can be edited. Use it before update_post.', 'inputSchema' => ['type' => 'object', 'required' => ['post_id'], 'properties' => ['post_id' => ['type' => 'string', 'description' => 'Id from list_posts']]]],
        ['name' => 'update_post', 'description' => 'Edit a scheduled, draft or failed post in place, without deleting or duplicating it: change the general text, give each platform its own text, or move its time. Anything you do not send stays the same, including images, accounts and time. A post that is already live cannot be edited here. Needs a token with publish permission.', 'inputSchema' => ['type' => 'object', 'required' => ['post_id'], 'properties' => [
            'post_id' => ['type' => 'string', 'description' => 'Id from list_posts'],
            'text' => ['type' => 'string', 'description' => 'New general text (optional)'],
            'platform_texts' => ['type' => 'array', 'description' => 'Optional own text per platform or per account inside the same post. Platforms not listed use the general text.', 'items' => ['type' => 'object', 'required' => ['text'], 'properties' => ['platform' => ['type' => 'string', 'description' => 'linkedin, twitter (X), instagram, facebook, tiktok, youtube, threads...'], 'account_id' => ['type' => 'string', 'description' => 'Use instead of platform to target one account'], 'text' => ['type' => 'string', 'description' => 'Text for it. When editing, an empty text returns it to the general text']]]],
            'time' => ['type' => 'string', 'description' => 'New local time YYYY-MM-DDTHH:MM:SS (optional; keeps the current time when omitted)'],
        ]]],
        ['name' => 'publish_content_bank_item', 'description' => 'Publish or schedule a ready item from the content bank by its id. This needs a token with publish permission. It runs right away with no approval step, and the platform records it in its activity log.', 'inputSchema' => ['type' => 'object', 'required' => ['item_id', 'account_ids'], 'properties' => [
            'item_id' => ['type' => 'integer', 'description' => 'Content bank item id (from list_content_bank)'],
            'account_ids' => ['type' => 'array', 'items' => ['type' => 'string']],
            'when' => ['type' => 'string', 'enum' => ['now', 'queue', 'schedule']],
            'time' => ['type' => 'string', 'description' => 'For schedule: local time YYYY-MM-DDTHH:MM:SS'],
        ]]],
        ['name' => 'launch_ad_campaign', 'description' => 'Launch a saved ad campaign so it goes live. This spends real money. It needs an admin token. Use list_ad_campaigns to find the id.', 'inputSchema' => ['type' => 'object', 'required' => ['campaign_id'], 'properties' => ['campaign_id' => ['type' => 'integer', 'description' => 'Ad build id']]]],
        ['name' => 'list_ad_audiences', 'description' => 'List the custom audiences in the connected ad accounts: name, type, size, status, whether each one can be used in ads now, and the saved campaigns that use it. Read only: it returns no personal data and changes nothing.', 'inputSchema' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string', 'description' => 'Optional text to find in the audience name']]]],
        ['name' => 'list_ad_campaigns', 'description' => 'List the ad campaigns saved in this workspace, with the id, name, platform, and state of each one.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'delete_post', 'description' => 'Permanently delete a post of any status by its id. A draft that waits for approval cannot be deleted here. This cannot be undone. It needs an admin token.', 'inputSchema' => ['type' => 'object', 'required' => ['post_id'], 'properties' => ['post_id' => ['type' => 'string']]]],
        ['name' => 'delete_content_plan', 'description' => 'Permanently delete an AI content plan and its unsent drafts by its id. This cannot be undone. It needs an admin token.', 'inputSchema' => ['type' => 'object', 'required' => ['plan_id'], 'properties' => ['plan_id' => ['type' => 'integer']]]],
        ['name' => 'auto_launch_ad_campaign', 'description' => 'Launch a saved ad campaign automatically, but ONLY if its daily budget is within a cap. This spends real money and needs an admin token. Always ASK the user for the highest daily budget they allow, then pass it as max_daily_budget: if the campaign\'s budget is higher, nothing launches and you are told to adjust. Use list_ad_campaigns to find the id.', 'inputSchema' => ['type' => 'object', 'required' => ['campaign_id', 'max_daily_budget', 'currency'], 'properties' => ['currency' => ['type' => 'string', 'description' => 'Currency of max_daily_budget, e.g. SAR. Must match the ad account currency.'],
            'campaign_id' => ['type' => 'integer', 'description' => 'Ad build id (from list_ad_campaigns)'],
            'max_daily_budget' => ['type' => 'number', 'description' => 'Maximum daily budget the user allows, in the account currency (ask the user)'],
        ]]],
        ['name' => 'upload_media', 'description' => 'Upload images, videos, or documents to the workspace media library and get a media_id for each one. Then pass the ids as media_ids to schedule_post, keeping each design with its own text. Four ways: (1) files: attachments from this chat; (2) urls: public direct https links; (3) data_base64: one small file, up to 10 MB; (4) call it with no file to get a temporary upload_url, then send local files to it with curl (best for many or large files). Up to 10 files per call, 200 MB each. Uploading does not publish anything.', 'inputSchema' => ['type' => 'object', 'properties' => [
            'files' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['download_url' => ['type' => 'string'], 'file_id' => ['type' => 'string'], 'mime_type' => ['type' => 'string'], 'file_name' => ['type' => 'string']], 'required' => ['download_url', 'file_id'], 'additionalProperties' => false], 'description' => 'Files attached in the chat'],
            'urls' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Public direct https links to the files'],
            'data_base64' => ['type' => 'string', 'description' => 'Content of one small file in base64'],
            'name' => ['type' => 'string', 'description' => 'File name when uploading one file, such as "post-1.png"'],
            'folder' => ['type' => 'string', 'description' => 'Media library folder. It is created if missing'],
        ]], '_meta' => ['openai/fileParams' => ['files']], 'scope' => 'write'],
        ['name' => 'list_media', 'description' => 'List files in the workspace media library (images, videos, audio, documents), each with id, name, kind, size in bytes, and url. Use image ids as reference images for create_content_plan, or a video id to publish it. Optionally filter by kind.', 'inputSchema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer'], 'kind' => ['type' => 'string', 'enum' => ['', 'image', 'video', 'audio', 'doc'], 'description' => 'Optional filter: image, video, audio, or doc']]]],
        ['name' => 'get_media', 'description' => 'Get one media library file by id. Images (up to 8MB) are returned inline so they can be viewed; videos and larger files are returned as metadata with a direct url. Find ids via list_media or a content plan.', 'inputSchema' => ['type' => 'object', 'required' => ['media_id'], 'properties' => ['media_id' => ['type' => 'integer', 'description' => 'Media library file id']]]],
        ['name' => 'analytics_summary', 'description' => 'Review social (organic) performance for a period and get stats plus concrete suggestions on what to improve. Returns impressions, reach, engagement and rate, follower growth, posts published, a messages summary, top posts, and a suggestions list. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => [
            'period' => ['type' => 'string', 'enum' => ['this_month', 'this_week', 'last_week', 'last_month', 'custom'], 'description' => 'Default last_week'],
            'from' => ['type' => 'string', 'description' => 'For custom: YYYY-MM-DD'],
            'to' => ['type' => 'string', 'description' => 'For custom: YYYY-MM-DD'],
        ]]],
        ['name' => 'best_posting_times', 'description' => 'Best days and hours to publish, computed from this workspace\'s real past posts engagement (in the company local time). Optionally for one platform (linkedin, instagram, facebook, x, tiktok...). Returns ranked slots with day, hour, average engagement and post count. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => [
            'platform' => ['type' => 'string', 'description' => 'Optional platform name, e.g. linkedin'],
        ]]],
        ['name' => 'workspace_overview', 'description' => 'ONE combined snapshot of the whole workspace across every page: sales pipeline counts, today\'s follow-ups, new tenders, competitors, form responses, scheduled/failed posts, unread inbox, monthly goals progress, connected integrations. Use it for "how is everything going" questions. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'daily_brief', 'description' => 'The daily sales brief page: overdue and today follow-ups, hot leads, new leads and form responses, meetings. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'list_competitors', 'description' => 'Competitors page: every tracked competitor (and "you") with metrics compared side by side, last activity, and the latest detected changes (prices, offers, services). Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['changes' => ['type' => 'integer', 'description' => 'How many recent changes, default 15']]]],
        ['name' => 'list_rfq_quotes', 'description' => 'Vendors page, RFQ pricing: sent requests for quotation with each company reply (replied/declined), quoted total, currency, lead time, validity, per-item unit prices and the awarded company. Optional rfq_id for one request. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['rfq_id' => ['type' => 'integer']]]],
        ['name' => 'record_rfq_quote', 'description' => 'Vendors page, RFQ pricing: record a quotation received from a company for a sent request. Marks the company as replied. item_prices use item_index (0-based position in the request items from list_rfq_quotes). Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['rfq_id' => ['type' => 'integer'], 'vendor_id' => ['type' => 'integer'], 'total' => ['type' => 'number'], 'currency' => ['type' => 'string'], 'lead_time' => ['type' => 'string'], 'validity' => ['type' => 'string'], 'item_prices' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['item_index' => ['type' => 'integer'], 'unit_price' => ['type' => 'number'], 'note' => ['type' => 'string']]]]], 'required' => ['rfq_id', 'vendor_id']]],
        ['name' => 'list_vendors', 'description' => 'Vendors page: companies that supply the workspace services/products, with services, status, rating, notes and all contacts (name, title, email, phone). Optional q search. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['q' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'description' => '1-500, default 200. not_shown says how many matched but were left out.']]]],
        ['name' => 'save_vendor', 'description' => 'Add or edit a vendor (pass id to edit). name or domain is required for new vendors; email, phone (company contacts), country, city, services (array of service/product names), status (active|review|potential|paused), rating 0-5, notes are optional. Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'domain' => ['type' => 'string'], 'name' => ['type' => 'string'], 'country' => ['type' => 'string'], 'city' => ['type' => 'string'], 'services' => ['type' => 'array', 'items' => ['type' => 'string']], 'status' => ['type' => 'string'], 'rating' => ['type' => 'integer'], 'notes' => ['type' => 'string'], 'distributor_of' => ['type' => 'integer', 'description' => 'Link this company as a distributor of that vendor id. A distributor can serve many vendors: call again with another vendor id (and the distributor id or same domain) to add a link.']]]],
        ['name' => 'linkedin_lookup', 'description' => 'Reveal a person from a LinkedIn profile URL via Apollo (uses reveal credit) WITHOUT adding them. Returns name, title, company, email and phone (phone may arrive a few seconds later: call again with the same url and peek=true to read it). Then call linkedin_add to save as a lead.', 'inputSchema' => ['type' => 'object', 'properties' => [
            'url' => ['type' => 'string'], 'with_phone' => ['type' => 'boolean'], 'peek' => ['type' => 'boolean', 'description' => 'Only read the held result (no credit).']], 'required' => ['url']]],
        ['name' => 'ext_status', 'description' => 'For the browser extension: workspace info, reveals left today, recent reveals, whether a LinkedIn person (url) is already a lead, whether a company (name/domain) is a target/competitor/vendor, and pipelines/stages/vendors to pick from.', 'inputSchema' => ['type' => 'object', 'properties' => ['url' => ['type' => 'string'], 'urls' => ['type' => 'array', 'items' => ['type' => 'string']], 'name' => ['type' => 'string'], 'domain' => ['type' => 'string']]]],
        ['name' => 'ext_message', 'description' => 'Write a short personalised first outreach message (WhatsApp or email) to a person, from this company profile.', 'inputSchema' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'title' => ['type' => 'string'], 'company' => ['type' => 'string'], 'channel' => ['type' => 'string', 'enum' => ['whatsapp', 'email']], 'lang' => ['type' => 'string']], 'required' => ['name']]],
        ['name' => 'ext_insight', 'description' => 'For the browser extension: AI help about the page the user has open. kind: fit (sales fit score), common (shared points with the user), meeting (one-page brief), post (why a post worked + an original version), card (personality card from the user\'s own posts), reply (3 reply drafts), comment (3 replies to a public comment), remix (an original post on the same idea), script (an original short video script), video (summary of a transcript), who (match a registered customer, no AI). Uses AI credit; changes no data and does not store the page text.', 'inputSchema' => ['type' => 'object', 'properties' => ['kind' => ['type' => 'string', 'enum' => ['fit', 'common', 'meeting', 'post', 'card', 'reply', 'who', 'comment', 'remix', 'script', 'video']], 'text' => ['type' => 'string'], 'me' => ['type' => 'string'], 'url' => ['type' => 'string'], 'name' => ['type' => 'string'], 'title' => ['type' => 'string'], 'company' => ['type' => 'string'], 'email' => ['type' => 'string'], 'phone' => ['type' => 'string'], 'channel' => ['type' => 'string', 'enum' => ['whatsapp', 'email']], 'thread' => ['type' => 'array', 'items' => ['type' => 'object']], 'goal' => ['type' => 'string'], 'stats' => ['type' => 'string'], 'lang' => ['type' => 'string']], 'required' => ['kind']]],
        ['name' => 'ext_company', 'description' => 'For the browser extension: a company\'s top 3 decision makers with the reason, and its public contract awards, bids and open tenders. Read-only, uses no reveal credit.', 'inputSchema' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'domain' => ['type' => 'string'], 'part' => ['type' => 'string', 'enum' => ['people', 'awards']], 'lang' => ['type' => 'string'], 'seen' => ['type' => 'array', 'items' => ['type' => 'object']]], 'required' => ['name']]],
        ['name' => 'ext_competitors', 'description' => 'List the tracked competitors with their links, to pick one. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'ext_competitor_save', 'description' => 'Save a social profile link and/or one ad under an EXISTING competitor (pass id) or a NEW one (pass name and the company website url). Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'url' => ['type' => 'string', 'description' => 'Company website, for a new competitor only.'], 'link' => ['type' => 'string', 'description' => 'Social profile URL.'], 'ad' => ['type' => 'object', 'description' => 'id, page, body, title, link, thumb, format, started (YYYY-MM-DD), platform.']]]],
        ['name' => 'ext_lead', 'description' => 'For the browser extension: a registered customer with the stages of the pipeline, last quote link, deals and open tasks. Pass lead_id, or phone/email/name. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['lead_id' => ['type' => 'integer'], 'phone' => ['type' => 'string'], 'email' => ['type' => 'string'], 'name' => ['type' => 'string']]]],
        ['name' => 'ext_task_add', 'description' => 'Add a personal reminder task with a due time for the token owner, optionally on a lead. Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['title' => ['type' => 'string'], 'due' => ['type' => 'string', 'description' => 'YYYY-MM-DDTHH:MM'], 'lead_id' => ['type' => 'integer']], 'required' => ['title', 'due']]],
        ['name' => 'ext_text', 'description' => 'For the browser extension: rewrite, summarise or explain text the user selected on a page (max 5000 characters), or write taglines and posts from it. Uses AI credit; stores nothing.', 'inputSchema' => ['type' => 'object', 'properties' => ['kind' => ['type' => 'string', 'enum' => array_keys(ext_text_kinds())], 'text' => ['type' => 'string'], 'out' => ['type' => 'string', 'enum' => ['', 'ar', 'en']], 'lang' => ['type' => 'string']], 'required' => ['kind', 'text']]],
        ['name' => 'ext_replies', 'description' => 'The saved quick replies of the inbox page. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'ext_wa_setup', 'description' => 'For the browser extension WhatsApp Web sender: stages, members and saved replies. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'ext_wa_leads', 'description' => 'For the browser extension WhatsApp Web sender: leads that have a phone, up to 500. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['pipe' => ['type' => 'string'], 'stage' => ['type' => 'string'], 'owner' => ['type' => 'integer'], 'q' => ['type' => 'string']]]],
        ['name' => 'ext_wa_check', 'description' => 'For the browser extension WhatsApp Web sender: international form of up to 500 phones, whether each asked not to be messaged, and the matching lead. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['phones' => ['type' => 'array', 'items' => ['type' => 'string']]], 'required' => ['phones']]],
        ['name' => 'ext_wa_log', 'description' => 'For the browser extension WhatsApp Web sender: log a message the user sent from WhatsApp Web on a lead. Sends nothing. Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['lead_id' => ['type' => 'integer'], 'text' => ['type' => 'string'], 'file' => ['type' => 'string']], 'required' => ['lead_id']]],
        ['name' => 'ext_wa_reply', 'description' => 'For the browser extension WhatsApp Web sender: log that a lead replied and optionally move it to a stage. Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['lead_id' => ['type' => 'integer'], 'text' => ['type' => 'string'], 'pipe' => ['type' => 'string'], 'stage' => ['type' => 'string']], 'required' => ['lead_id']]],
        ['name' => 'ext_wa_file', 'description' => 'For the browser extension WhatsApp Web sender: one media library file (up to 12 MB) as base64. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']]],
        ['name' => 'ext_wa_links', 'description' => 'For the browser extension WhatsApp Web sender: create one short tracked link per recipient (up to 500). Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['camp' => ['type' => 'string'], 'url' => ['type' => 'string'], 'n' => ['type' => 'integer']], 'required' => ['camp', 'url', 'n']]],
        ['name' => 'ext_wa_opens', 'description' => 'For the browser extension WhatsApp Web sender: codes of the links that were opened in a campaign. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['camp' => ['type' => 'string']], 'required' => ['camp']]],
        ['name' => 'ext_wa_stop', 'description' => 'Add a phone to the do-not-message list of the company. Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['phone' => ['type' => 'string']], 'required' => ['phone']]],
        ['name' => 'ext_files', 'description' => 'Search the media library by name for the browser extension. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['q' => ['type' => 'string']]]],
        ['name' => 'ext_file_link', 'description' => 'Create a public 7-day download link for one media library file. Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']]],
        ['name' => 'ext_idea_save', 'description' => 'Save a content idea as a draft for review in the content plan page. Generates nothing. Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['title' => ['type' => 'string'], 'text' => ['type' => 'string'], 'src' => ['type' => 'string']], 'required' => ['text']]],
        ['name' => 'linkedin_add', 'description' => 'Add a person revealed by linkedin_lookup as a lead (pass its pid). Optional pipeline, stage, note, next_at (YYYY-MM-DDTHH:MM). Or pass vendor_id to add them as a contact of a vendor instead.', 'inputSchema' => ['type' => 'object', 'properties' => ['pid' => ['type' => 'string'], 'pipeline' => ['type' => 'string'], 'stage' => ['type' => 'string'], 'note' => ['type' => 'string'], 'next_at' => ['type' => 'string'], 'vendor_id' => ['type' => 'integer']], 'required' => ['pid']]],
        ['name' => 'save_vendor_contact', 'description' => 'Add or edit a contact person inside a vendor (pass id to edit). vendor_id and an email or phone are required. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['vendor_id'], 'properties' => ['vendor_id' => ['type' => 'integer'], 'id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'title' => ['type' => 'string'], 'email' => ['type' => 'string'], 'phone' => ['type' => 'string'], 'linkedin' => ['type' => 'string']]]],
        ['name' => 'delete_vendor', 'description' => 'Delete a vendor and all its contacts, or only one contact (pass contact_id). Needs an admin token.', 'inputSchema' => ['type' => 'object', 'required' => ['vendor_id'], 'properties' => ['vendor_id' => ['type' => 'integer'], 'contact_id' => ['type' => 'integer']]]],
        ['name' => 'add_target_company', 'description' => 'Add a company to the target companies page by domain or name. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['q'], 'properties' => ['q' => ['type' => 'string']]]],
        ['name' => 'remove_target_company', 'description' => 'Remove a company from the target companies list. Needs an admin token.', 'inputSchema' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]]],
        ['name' => 'add_competitor', 'description' => 'Track a new competitor by name and website url. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['name', 'url'], 'properties' => ['name' => ['type' => 'string'], 'url' => ['type' => 'string'], 'note' => ['type' => 'string']]]],
        ['name' => 'remove_competitor', 'description' => 'Stop tracking a competitor. Needs an admin token.', 'inputSchema' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'integer']]]],
        ['name' => 'crm_update_lead', 'description' => 'Edit a lead (prospect) fields: name, title, company, email, phone, country, notes. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['lead_id'], 'properties' => ['lead_id' => ['type' => 'integer'], 'name' => ['type' => 'string'], 'title' => ['type' => 'string'], 'company' => ['type' => 'string'], 'email' => ['type' => 'string'], 'phone' => ['type' => 'string'], 'country' => ['type' => 'string'], 'notes' => ['type' => 'string']]]],
        ['name' => 'crm_delete_lead', 'description' => 'Delete a lead (prospect) permanently. Needs an admin token.', 'inputSchema' => ['type' => 'object', 'required' => ['lead_id'], 'properties' => ['lead_id' => ['type' => 'integer']]]],
        ['name' => 'delete_automation', 'description' => 'Delete an auto-reply rule by id. Needs an admin token.', 'inputSchema' => ['type' => 'object', 'required' => ['id'], 'properties' => ['id' => ['type' => 'string']]]],
        ['name' => 'save_form', 'description' => 'Create or edit a form on the Forms page (pass form_id to edit). Fields: title, desc, thanks (message after submit), on (true=open), close_at (YYYY-MM-DD), limit (max responses, 0 = none), color (#hex), questions: array of {q: question text, t: type (text|para|choice|multi|select|bool|number|date|email|name|phone|file|slot), o: options array for choice/multi/select, r: required bool, h: help text}. Passing questions replaces all questions. Returns the public link. Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => ['form_id' => ['type' => 'string'], 'title' => ['type' => 'string'], 'desc' => ['type' => 'string'], 'thanks' => ['type' => 'string'], 'on' => ['type' => 'boolean'], 'close_at' => ['type' => 'string'], 'limit' => ['type' => 'integer'], 'color' => ['type' => 'string'], 'questions' => ['type' => 'array', 'items' => ['type' => 'object']]]]],
        ['name' => 'get_form', 'description' => 'One form with all its settings and questions, and its public link. Read-only.', 'inputSchema' => ['type' => 'object', 'required' => ['form_id'], 'properties' => ['form_id' => ['type' => 'string']]]],
        ['name' => 'delete_form', 'description' => 'Delete a form. Needs an admin token.', 'inputSchema' => ['type' => 'object', 'required' => ['form_id'], 'properties' => ['form_id' => ['type' => 'string']]]],
        ['name' => 'manage_design', 'description' => 'Designer page: rename (name), duplicate, or delete a design by id; every result includes the link to open it in the designer. action: rename|duplicate|delete. Delete needs an admin token, others a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['id', 'action'], 'properties' => ['id' => ['type' => 'integer'], 'action' => ['type' => 'string'], 'name' => ['type' => 'string']]]],
        ['name' => 'get_settings', 'description' => 'General settings page: company name, country, timezone, company default language (public forms and automatic tasks), and which sections (modules) are on or off. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'update_settings', 'description' => 'Change general settings: name (max 120 characters), country (2-letter code, or "none" to clear it), timezone (e.g. Asia/Riyadh), language (ar or en: company default for public forms and automatic tasks), enable/disable: arrays of module keys from get_settings. Send only what should change. Needs an admin token.', 'inputSchema' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string'], 'country' => ['type' => 'string'], 'timezone' => ['type' => 'string'], 'language' => ['type' => 'string', 'enum' => ['ar', 'en']], 'enable' => ['type' => 'array', 'items' => ['type' => 'string']], 'disable' => ['type' => 'array', 'items' => ['type' => 'string']]]]],
        ['name' => 'list_target_companies', 'description' => 'Target companies page: companies saved for prospecting with industry, size, country and domain. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['q' => ['type' => 'string'], 'limit' => ['type' => 'integer']]]],
        ['name' => 'list_forms', 'description' => 'Forms page: every form with its title, link, question count and response count. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'list_form_responses', 'description' => 'Responses of one form (answers per question). Read-only.', 'inputSchema' => ['type' => 'object', 'required' => ['form_id'], 'properties' => ['form_id' => ['type' => 'string'], 'limit' => ['type' => 'integer']]]],
        ['name' => 'sales_report', 'description' => 'Sales reports page: per team member leads, contacts, calls, won deals and value, plus leads by source, for a period. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['from' => ['type' => 'string', 'description' => 'YYYY-MM-DD, default first day of this month'], 'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD, default today']]]],
        ['name' => 'goals_status', 'description' => 'Goals page: this month (or a given month) targets vs actual so far for each metric. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['month' => ['type' => 'string', 'description' => 'YYYY-MM']]]],
        ['name' => 'set_goal', 'description' => 'Set or clear a monthly target for a metric on the goals page (target 0 clears). Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['metric', 'target'], 'properties' => ['metric' => ['type' => 'string', 'description' => 'one of: impressions, engagement, followers, posts, response (minutes, lower is better), won (deals won), leads_new (new leads)'], 'target' => ['type' => 'number'], 'month' => ['type' => 'string']]]],
        ['name' => 'list_automations', 'description' => 'Auto-reply automations page: rules for comments and DMs with keywords, reply mode and whether each is on. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'toggle_automation', 'description' => 'Turn an auto-reply rule on or off by its id. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['id', 'enabled'], 'properties' => ['id' => ['type' => 'string'], 'enabled' => ['type' => 'boolean']]]],
        ['name' => 'list_integrations', 'description' => 'Integrations page: which services are connected (publishing, AI, email, SMS, Apollo, tenders...) and their status. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'list_team', 'description' => 'Team page: workspace members with role and status. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'list_designs', 'description' => 'Designer page: saved designs with name, size and last update. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer']]]],
        ['name' => 'list_site_pages', 'description' => 'Every page of the platform with what it does and the tool that reads it. Use it to know where something lives or to send the user a direct link.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'ad_performance', 'description' => 'Review paid ad campaigns performance over a window and get what to improve. Returns per-campaign spend, impressions, clicks, CTR, results and state, totals per currency, and an actionable issues list (rejected, spend with no results, weak CTR, pending review). Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['days' => ['type' => 'string', 'enum' => ['7', '30', '90'], 'description' => 'Window in days (default 7)']]]],
        ['name' => 'schedule_content_bank', 'description' => 'Schedule many ready content-bank items across accounts in one call - turning a generated batch into a live campaign. Pick "queue" to drop them into each account\'s posting queue, or "schedule" to spread them over days (per_day) starting start_date. Needs a token with publish permission. Run create_content_plan first and wait until items are ready (list_content_bank).', 'inputSchema' => ['type' => 'object', 'required' => ['account_ids'], 'properties' => [
            'account_ids' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Target account ids (from list_social_accounts)'],
            'when' => ['type' => 'string', 'enum' => ['queue', 'schedule'], 'description' => 'queue (default) or schedule'],
            'per_day' => ['type' => 'integer', 'description' => 'For schedule: posts per day (default 2)'],
            'start_date' => ['type' => 'string', 'description' => 'For schedule: YYYY-MM-DD (default tomorrow)'],
            'limit' => ['type' => 'integer', 'description' => 'Max items to schedule (default 50)'],
        ]]],
        ['name' => 'create_ad_campaign', 'description' => 'Build a full paid ad campaign DRAFT from a brief: the platform writes the strategy, ad sets with targeting, and ad copy, using the company knowledge base for context. It saves a draft only and spends nothing. Before calling, call get_company_brief to understand the company, and ASK the user for anything missing - the service/product, the daily budget, the target markets, and (if they want a specific look) a reference image. After it returns, the user reviews it in the panel and generates images/video; launching it (real spend) is a separate launch_ad_campaign call with an admin token.', 'inputSchema' => ['type' => 'object', 'required' => ['brief'], 'properties' => [
            'brief' => ['type' => 'string', 'description' => 'What to advertise and the objective'],
            'product' => ['type' => 'string', 'description' => 'The service or product name'],
            'budget' => ['type' => 'string', 'description' => 'Daily budget amount (ask the user)'],
            'markets' => ['type' => 'string', 'description' => 'Target countries/cities (ask the user)'],
            'platform' => ['type' => 'string', 'description' => 'Preferred platform, e.g. meta or linkedin (optional; uses the first connected ad account otherwise)'],
            'ad_sets' => ['type' => 'integer', 'description' => 'Number of ad sets (1-4, default 2)'],
            'goal_type' => ['type' => 'string', 'description' => 'Campaign objective if known (e.g. traffic, leads)'],
        ]]],
        // CRM / sales
        ['name' => 'crm_pipeline', 'description' => 'Show the sales pipeline: every stage with its key, label, and how many leads are in it. Read-only. Use the stage keys here with crm_list_leads and crm_move_stage.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'crm_list_leads', 'description' => 'List CRM leads (companies/people being sold to) with id, company, title, email, phone, stage, next follow-up, and deal value. Filter by stage or a search term. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => [
            'stage' => ['type' => 'string', 'description' => 'Optional stage key (from crm_pipeline)'],
            'q' => ['type' => 'string', 'description' => 'Optional search in company, title, email, phone'],
            'limit' => ['type' => 'integer', 'description' => 'Max leads (1-100, default 30)'],
        ]]],
        ['name' => 'crm_get_lead', 'description' => 'Get one lead by id with its full details and last 20 activities (calls, messages, notes, stage changes). Read-only.', 'inputSchema' => ['type' => 'object', 'required' => ['lead_id'], 'properties' => ['lead_id' => ['type' => 'integer', 'description' => 'Lead id (from crm_list_leads)']]]],
        ['name' => 'crm_add_lead', 'description' => 'Add a new lead (or merge into an existing one matched by email/phone). Needs a write token. Provide at least a company, email, or phone.', 'inputSchema' => ['type' => 'object', 'properties' => [
            'name' => ['type' => 'string', 'description' => 'Contact name'], 'company' => ['type' => 'string'], 'title' => ['type' => 'string', 'description' => 'Contact name or job title'],
            'email' => ['type' => 'string'], 'phone' => ['type' => 'string'], 'country' => ['type' => 'string'], 'linkedin' => ['type' => 'string'],
        ]]],
        ['name' => 'crm_log_activity', 'description' => 'Log an activity on a lead - a call, WhatsApp, email, meeting, or note - and optionally set the next follow-up time. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['lead_id', 'kind'], 'properties' => [
            'lead_id' => ['type' => 'integer'],
            'kind' => ['type' => 'string', 'enum' => ['call', 'wa', 'email', 'meet', 'note'], 'description' => 'call, wa (WhatsApp), email, meet, or note'],
            'body' => ['type' => 'string', 'description' => 'What happened'],
            'next_at' => ['type' => 'string', 'description' => 'Optional next follow-up local time YYYY-MM-DDTHH:MM'],
        ]]],
        ['name' => 'crm_move_stage', 'description' => 'Move a lead to a different pipeline stage (e.g. contacted, qualified, proposal, won, lost). Needs a write token. Use crm_pipeline for valid stage keys.', 'inputSchema' => ['type' => 'object', 'required' => ['lead_id', 'stage'], 'properties' => ['lead_id' => ['type' => 'integer'], 'stage' => ['type' => 'string', 'description' => 'Stage key from crm_pipeline']]]],
        // Tenders (Etimad)
        ['name' => 'list_tender_regions', 'description' => 'List the Saudi regions that have tenders, each with how many. Use a region name with list_tenders. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        ['name' => 'market_index', 'description' => 'Market indicators for tenders and contract awards across the Gulf and region, computed from the platform own data: open tenders now, closing soon, new tenders and growth (Etimad only), announced contract value and median, plus rankings of countries, sectors, tendering agencies, awarding clients, winners, largest contracts, Saudi regions and the generated market insights. Use it for any question about the market, trends, most active sector or country, or biggest buyers. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => [
            'country' => ['type' => 'string', 'description' => 'Optional ISO country code, e.g. SA, AE, QA, OM, KW, BH'],
            'sector' => ['type' => 'string', 'description' => 'Optional sector key', 'enum' => ['build', 'om', 'it', 'health', 'energy', 'oil', 'ind', 'trans', 'sec', 'edu', 'cons', 'media', 'food', 'supply', 'other']],
            'period' => ['type' => 'string', 'description' => 'Period for new tenders and contract values (default 30 days)', 'enum' => ['7', '30', '90', 'q', 'all']],
        ]], 'scope' => 'read'],
        ['name' => 'list_tenders', 'description' => 'List government tenders (from Etimad) that match the company profile, with id, name, agency, region, activity, deadline, and whether it is marked. Filter by region or a search term. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => [
            'region' => ['type' => 'string', 'description' => 'Optional Saudi region (from list_tender_regions)'],
            'q' => ['type' => 'string', 'description' => 'Optional search in name, agency, activity'],
            'include_all' => ['type' => 'boolean', 'description' => 'Include tenders that do not match the company keywords (default false)'],
            'limit' => ['type' => 'integer', 'description' => 'Max tenders (1-100, default 30)'],
        ]]],
        ['name' => 'tender_details', 'description' => 'Everything about one tender: estimated fit % for this company with reasons and warnings, data completeness, official dates, entry terms, scope, contacts, and the companies that applied with their bid amounts and the announced winner. Use the id from list_tenders. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['tender_id' => ['type' => 'integer']], 'required' => ['tender_id']]],
        ['name' => 'tender_bidders', 'description' => 'Who applies to tenders (official results from Etimad and Bahrain Tender Board). Pass company to see its participations, bid amounts and wins; or leave it empty to list recent tenders in this company\'s field whose bidders are known. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['company' => ['type' => 'string', 'description' => 'Company name or part of it'], 'limit' => ['type' => 'integer', 'description' => 'Max (1-50, default 15)']]]],
        ['name' => 'list_tender_awards', 'description' => 'List awarded tenders (who won, which agency, value in SAR) - useful competitive intel. Optional search term. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['q' => ['type' => 'string'], 'limit' => ['type' => 'integer', 'description' => 'Max (1-100, default 30)']]]],
        ['name' => 'mark_tender', 'description' => 'Mark a tender to follow it: watch (favorite), studying, preparing (writing our offer), applied (we submitted), won, lost, hidden (dismiss), or none (clear). Optionally add a note or link it to a lead. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['tender_id', 'status'], 'properties' => [
            'tender_id' => ['type' => 'integer', 'description' => 'Tender id (from list_tenders)'],
            'status' => ['type' => 'string', 'enum' => ['watch', 'studying', 'preparing', 'applied', 'won', 'lost', 'hidden', 'none']],
            'note' => ['type' => 'string'], 'lead_id' => ['type' => 'integer', 'description' => 'Optional lead to link this tender to'],
        ]]],
        ['name' => 'backfill_tender_regions', 'description' => 'Maintenance: derive and fill the Saudi region for every tender that is missing one (older rows whose region was never computed). Runs a full rescan now and returns how many were filled. Needs a write token. Run this once if list_tenders shows empty regions.', 'inputSchema' => ['type' => 'object', 'properties' => new stdClass()]],
        // Messages & comments
        ['name' => 'list_conversations', 'description' => 'List recent direct-message conversations (inbox) with id, account_id, platform, contact name, last message, time, and unread count. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer', 'description' => 'Max conversations (1-50, default 20)']]]],
        ['name' => 'list_waiting_replies', 'description' => 'One list of direct messages and public comments still waiting for our reply, longest waiting first (last 30 days). kind dm carries conversation_id, kind cm carries comment_id and post_id. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer', 'description' => 'Max items (1-50, default 20)']]]],
        ['name' => 'read_conversation', 'description' => 'Read the messages of one conversation (who said what, and when). Messages that are images, voice notes, or video include an attachments list of {type, url} - pass an image url to read_attachment to view and analyze it. Read-only. Get conversation_id and account_id from list_conversations.', 'inputSchema' => ['type' => 'object', 'required' => ['conversation_id', 'account_id'], 'properties' => ['conversation_id' => ['type' => 'string'], 'account_id' => ['type' => 'string']]]],
        ['name' => 'read_attachment', 'description' => 'Fetch a message image attachment so you can analyze it. Preferred: pass conversation_id + account_id + message_id + index (all from read_conversation) so a fresh, non-expired url is fetched first (Instagram/Facebook signed urls expire). When the server can download the image it is returned inline; when Instagram/Facebook block the server from downloading it, this returns {fetched:false, url} and you should open that image url yourself to view it. For audio use transcribe_audio. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['url' => ['type' => 'string', 'description' => 'The attachment url from a message (used as-is if the ids are not given)'], 'conversation_id' => ['type' => 'string'], 'account_id' => ['type' => 'string'], 'message_id' => ['type' => 'string', 'description' => 'The message id from read_conversation'], 'index' => ['type' => 'integer', 'description' => 'The attachment index within the message (from read_conversation)']]]],
        ['name' => 'transcribe_audio', 'description' => 'Transcribe a voice-note / audio message attachment to text using the workspace\'s connected AI provider (OpenAI or Google Gemini; costs count in AI usage). Preferred: pass conversation_id + account_id + message_id + index (from read_conversation) to refresh the url first. Returns {transcribed:true, text}. If Instagram/Facebook block the server from downloading the audio, returns {transcribed:false, url, reason} - the audio could not be reached server-side.', 'inputSchema' => ['type' => 'object', 'properties' => ['url' => ['type' => 'string', 'description' => 'The audio attachment url (used as-is if the ids are not given)'], 'conversation_id' => ['type' => 'string'], 'account_id' => ['type' => 'string'], 'message_id' => ['type' => 'string'], 'index' => ['type' => 'integer']]]],
        ['name' => 'reply_message', 'description' => 'Send a reply in a DM conversation to a customer. This posts publicly to the customer with no approval step, so needs a token with publish permission. Read the conversation first.', 'inputSchema' => ['type' => 'object', 'required' => ['conversation_id', 'account_id', 'text'], 'properties' => ['conversation_id' => ['type' => 'string'], 'account_id' => ['type' => 'string'], 'text' => ['type' => 'string']]]],
        ['name' => 'list_comments', 'description' => 'List recent public comments on posts that need a reply (not the page\'s own), with comment_id, post_id, account_id, platform, commenter, and text. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer', 'description' => 'Max comments (1-50, default 20)']]]],
        ['name' => 'reply_comment', 'description' => 'Post a public reply to a comment. This is visible to everyone, so needs a token with publish permission. Get post_id, account_id, comment_id from list_comments.', 'inputSchema' => ['type' => 'object', 'required' => ['post_id', 'account_id', 'text'], 'properties' => ['post_id' => ['type' => 'string'], 'account_id' => ['type' => 'string'], 'comment_id' => ['type' => 'string', 'description' => 'The comment to reply to (optional; omit to comment on the post)'], 'text' => ['type' => 'string']]]],
        // Knowledge base
        ['name' => 'list_knowledge_sections', 'description' => 'Map of the company knowledge base: every filled section with the paths inside it (company, services, prices, hours, contacts, questions, audience, positioning, files). Call it first whenever you need any fact about the company, then read the sections you need with get_knowledge. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string', 'description' => 'Optional topic: matching items come first when the map is long']]], 'annotations' => ['readOnlyHint' => true]],
        ['name' => 'get_knowledge', 'description' => 'Read the company knowledge base: the source for every fact about the company (services, prices, hours, contacts, policies, audience, brand voice, files). Pass sections with paths from list_knowledge_sections to read exactly those; without sections you get an overview, focused by query. Use it before you write or answer anything about the company and never invent such facts. Read-only.', 'inputSchema' => ['type' => 'object', 'properties' => ['sections' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Up to 8 paths from list_knowledge_sections, such as services, contact.phone, services#2 or file:12'], 'query' => ['type' => 'string', 'description' => 'Optional topic to focus the knowledge on']]]],
        ['name' => 'update_company_info', 'description' => 'Update core company knowledge fields the AI uses for every post: about (what the company does), tagline, industry, audience. Only the fields you pass are changed. Needs a write token.', 'inputSchema' => ['type' => 'object', 'properties' => [
            'about' => ['type' => 'string', 'description' => 'What the company does'], 'tagline' => ['type' => 'string'], 'industry' => ['type' => 'string'], 'audience' => ['type' => 'string', 'description' => 'Who the company sells to'],
        ]]],
        ['name' => 'add_knowledge_note', 'description' => 'Add a free-text note or fact to the knowledge base (e.g. a new service, a policy, a key message). The AI will use it in future content and replies. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['text'], 'properties' => ['title' => ['type' => 'string'], 'text' => ['type' => 'string', 'description' => 'The note content']]]],

        // طبقة الوكيل: مهمة متعددة الخطوات يملكها الوكيل من الطلب للإغلاق
        ['name' => 'create_task', 'description' => 'Create a multi-step agent task that is owned from request to closure. Give a goal and an ordered steps[] plan; each step is {action, args, note?} where action is any MCP tool name here (e.g. list_conversations, reply_message, crm_move_stage, schedule_post, mark_tender). The task is NOT run yet - call run_task to execute it. Every step runs under this token\'s permission tier and is recorded for audit. Use this instead of calling tools one-by-one when a request needs several steps to finish.', 'inputSchema' => ['type' => 'object', 'required' => ['goal', 'steps'], 'properties' => [
            'goal' => ['type' => 'string', 'description' => 'What the whole task should achieve'],
            'autonomous' => ['type' => 'boolean', 'description' => 'Run every step without stopping for approval (default true)'],
            'steps' => ['type' => 'array', 'description' => 'Ordered plan', 'items' => ['type' => 'object', 'required' => ['action'], 'properties' => [
                'action' => ['type' => 'string', 'description' => 'An MCP tool name to call'],
                'args' => ['type' => 'object', 'description' => 'Arguments for that tool'],
                'note' => ['type' => 'string', 'description' => 'Why this step (shown in the audit)'],
                'requires_approval' => ['type' => 'boolean', 'description' => 'Only used when autonomous=false']]]],
        ]]],
        ['name' => 'plan_task', 'description' => 'Plan AND optionally run a multi-step task from a plain-language goal - the agent writes the steps[] itself using its own AI, instead of you writing them. Give a goal (Arabic or English); the agent turns it into an ordered plan of real tool calls, creates the task, and (if run=true) executes it to closure. Returns the task_id, the generated plan, and - when run - the full audit trail. Limitation: the plan is written up-front without seeing each step\'s result, so a step that needs an id from an earlier step (e.g. reply to each conversation from list_conversations) is left with that field empty and a note; use create_task+run_task with explicit args when you already know the ids. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['goal'], 'properties' => [
            'goal' => ['type' => 'string', 'description' => 'What to achieve, in plain language'],
            'context' => ['type' => 'string', 'description' => 'Optional extra context/constraints for the planner'],
            'run' => ['type' => 'boolean', 'description' => 'Execute the plan immediately after creating it (default false - returns the plan for you to review first)'],
            'autonomous' => ['type' => 'boolean', 'description' => 'Run every step without approval (default true)'],
        ]]],
        ['name' => 'run_task', 'description' => 'Execute an agent task to closure: runs its pending steps in order, records each result, advances the state, and closes the task (done) - or stops at the first failing step (failed). Returns the full task state with every step result (the audit trail). Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['task_id'], 'properties' => ['task_id' => ['type' => 'integer']]]],
        ['name' => 'get_task', 'description' => 'Get an agent task\'s current status and the full result of every step (audit trail).', 'inputSchema' => ['type' => 'object', 'required' => ['task_id'], 'properties' => ['task_id' => ['type' => 'integer']]]],
        ['name' => 'list_tasks', 'description' => 'List recent agent tasks with their status and step progress.', 'inputSchema' => ['type' => 'object', 'properties' => ['limit' => ['type' => 'integer']]]],
        ['name' => 'cancel_task', 'description' => 'Cancel an open/running agent task so no further steps run. Needs a write token.', 'inputSchema' => ['type' => 'object', 'required' => ['task_id'], 'properties' => ['task_id' => ['type' => 'integer']]]],
    ];
}

/** قائمة أو كائن حيث تطلب الأداة نصًا أو رقمًا: كانت تصبح كلمة «Array» وتصل إلى العميل */
function mcp_args_bad(string $tool, array $args): ?string
{
    static $P = null; if ($P === null) foreach (mcp_tools() as $t) $P[$t['name']] = (array)($t['inputSchema']['properties'] ?? []);
    foreach ($args as $k => $v) {
        $s = $P[$tool][$k] ?? null; $ty = (array)($s['type'] ?? []); if (!$ty) continue;
        if (is_array($v) && !array_intersect($ty, ['array', 'object'])) return $k . ' must be a ' . $ty[0] . ', not a list or object.';
        $it = (array)($s['items']['type'] ?? []); if (is_array($v) && $it && !array_intersect($it, ['array', 'object'])) foreach ($v as $x) if (is_array($x)) return 'Each item of ' . $k . ' must be a ' . $it[0] . '.';
    }
    return null;
}
/** موعد بتوقيت الشركة: يقبل بلا ثوانٍ، ومسافة بدل T، ومنطقة زمنية صريحة (Z أو +03:00). غير الصالح يعود كما هو فيُرفض */
function mcp_time(string $s): string
{
    $s = str_replace(' ', 'T', trim($s)); if (!preg_match('/^(\d{4})-(\d\d)-(\d\d)T(\d\d):(\d\d)(:\d\d)?(?:\.\d+)?(Z|[+-]\d\d:?\d\d)?$/', $s, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1]) || (int)$m[4] > 23 || (int)$m[5] > 59) return $s;
    if (!empty($m[7])) try { return (new DateTime($s))->setTimezone(new DateTimeZone(site_timezone()))->format('Y-m-d\TH:i:s'); } catch (Throwable $e) { return $s; }
    return substr($s, 0, 16) . (!empty($m[6]) ? $m[6] : ':00');
}
/** الحساب لهذه الشركة ومسموح لصاحب الرمز، والمحادثة (c) أو المنشور (p) يتبعانه فعلًا. مفتاح النشر نفسه قد يخدم أكثر من شركة، فلا يكفي أن تقبله الخدمة */
function mcp_own(Zernio $z, string $acc, string $kind, string $id): bool
{
    if ($acc === '' || $id === '' || !acc_ok($acc)) return false;
    if (!in_array($acc, array_map(function ($a) { return (string)($a['_id'] ?? ''); }, $z->allAccounts(zernio_profile())), true)) { // حساب فُصل: محادثاته تبقى في قائمة الشركة نفسها
        if ($kind !== 'c') return false; $in = false;
        foreach ((array)($z->conversations(['limit' => 100, 'profileId' => zernio_profile(), 'status' => 'active'])['data'] ?? []) as $c) if ((string)($c['id'] ?? '') === $id && (string)($c['accountId'] ?? '') === $acc) $in = true;
        return $in;
    }
    return ($kind === 'c' ? conv_acc_read($z, $id, $acc) : post_acc_read($z, $id, $acc)) === $acc;
}

/** ينفّذ أداة ويرجّع نص النتيجة. بيشتغل جوه سياق الشركة (ai_as_workspace). */
function mcp_call(string $name, array $args, string $scopes, int $tokenId = 0): array
{
    // البث الحي: نهاية الأداة ونتيجتها. مهمة تستدعي أدوات أخرى تُنهي سطرها هي لا سطورها
    $GLOBALS['__ail_ref'] = ''; $ok = false; $ref = ''; $r = []; $w = adk_writes($name, $args); $b = []; $src = ail_source($name, $tokenId);
    if ($w) { try { $b = adk_before($name, $args); } catch (Throwable $e) {} unset($GLOBALS['__adk_before']); }
    try { $r = mcp_call_as($name, $args, $scopes, $tokenId, $ref); $ok = empty($r['isError']); return $r; }
    finally {
        if ($ref !== '') { try { ail_end($ref, $ok); if ($w) adk_log($name, $args, (string)ai_team_tool_agent($name), $src, $ok, $ok ? '' : (string)(mcp_result_text($r)[0]), $b ?: (array)($GLOBALS['__adk_before'] ?? [])); } catch (Throwable $e) { error_log('agent_ops: ' . $e->getMessage()); } }
    }
}
function mcp_call_as(string $name, array $args, string $scopes, int $tokenId, string &$ref): array
{
    // أدوات العملاء تعمل بدور صاحب الرمز الحقيقي لا بدور المالك، ثم يعود السياق كما كان للأدوات التالية
    $u = (int)($GLOBALS['__mcp_uid'] ?? 0); $sales = $name === 'workspace_overview' || mcp_tool_module($name) === 'crm';
    if (!$u || !$sales || !is_array($GLOBALS['__ws_override'] ?? null)) return mcp_call_run($name, $args, $scopes, $tokenId, $ref);
    $prev = $GLOBALS['__ws_override']; $GLOBALS['__ws_override']['my_role'] = (string)mcp_user_role((int)ws('id'), $u);
    try { return mcp_call_run($name, $args, $scopes, $tokenId, $ref); } finally { $GLOBALS['__ws_override'] = $prev; }
}

/** رد أطول من الحد: تُحذف عناصر كاملة من آخر أطول قائمة فيبقى JSON سليمًا، مع عدد المعروض من الكل */
function mcp_fit(string $t, int $max): string
{
    $cut = mb_substr($t, 0, $max) . "\n\n[Truncated: the result is too long. Use a filter to ask for less.]"; $j = json_decode($t, true); if (!is_array($j)) return $cut;
    $enc = function ($x): string { return (string)json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); };
    if (array_is_list($j)) $j = ['items' => $j];
    $key = null; $big = 0; foreach ($j as $k => $v) if (is_array($v) && array_is_list($v) && count($v) > 1 && ($n = strlen($enc($v))) > $big) { $big = $n; $key = $k; }
    if ($key === null) return $cut;
    $all = $j[$key]; $lo = 0; $hi = count($all); $mk = function (int $n) use ($j, $key, $all): array { $j[$key] = array_slice($all, 0, $n); return $j + ['truncated' => 'Only the first ' . $n . ' of ' . count($all) . ' items in "' . $key . '" are shown because the full result is too long. Use a filter to see the rest.']; };
    while ($lo < $hi) { $m = intdiv($lo + $hi + 1, 2); if (mb_strlen($enc($mk($m))) <= $max) $lo = $m; else $hi = $m - 1; }
    return $lo ? $enc($mk($lo)) : $cut;
}


/** 0 = يرى كل العملاء. غير ذلك: رقم الموظف الذي لا يرى إلا عملاءه ومن لا مسؤول لهم */
function mcp_lead_uid(): int
{
    $a = $GLOBALS['__mcp_actor'] ?? null; if (can('crm.manage') && (!is_array($a) || in_array('crm.manage', $a, true))) return 0;
    return mcp_actor_id() ?: 2147483647;
}
/** شرط SQL لعملاء من يستدعي الأداة */
function mcp_lead_sql(string $col = 'owner_id'): string { $u = mcp_lead_uid(); return $u ? " AND ($col = $u" . crm_free_sql($col) . ')' : ''; }
/** العميل إن كان يحق لمن يستدعي الأداة رؤيته، وإلا مصفوفة فارغة */
function mcp_lead(int $id): array { $l = $id > 0 ? crm_lead($id) : []; $u = mcp_lead_uid(); return $l && (!$u || (!$l['owner_id'] && !crm_free_hidden()) || (int)$l['owner_id'] === $u) ? $l : []; }

function mcp_call_run(string $name, array $args, string $scopes, int $tokenId = 0, string &$ref = ''): array
{
    $text = function ($s) { return ['content' => [['type' => 'text', 'text' => is_string($s) ? $s : json_encode($s, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]]]; };
    $err = function ($s) { return ['content' => [['type' => 'text', 'text' => $s]], 'isError' => true]; };
    if (function_exists('module_enabled') && current_workspace() && !module_enabled(mcp_tool_module($name))) return $err('This section is switched off in the company settings.');
    if (is_array($GLOBALS['__mcp_actor'] ?? null) && !mcp_perms_allow($name, $GLOBALS['__mcp_actor'])) return $err('This user\'s role has no permission for this action.');
    if (!is_array($GLOBALS['__mcp_actor'] ?? null) && ($mu = (int)($GLOBALS['__mcp_uid'] ?? 0)) > 0 && !mcp_user_tool_ok((int)ws('id'), $mu, $name)) return $err('Your role in this company does not allow this tool.'); // يشمل خطوات المهام
    if (($bad = mcp_args_bad($name, $args)) !== null) return $err($bad);
    if (($hold = adk_gate($name, $args, $tokenId)) !== null) return $hold[1] ? $err($hold[0]) : $text($hold[0]);
    ai_team_tool_mark($name, $tokenId); $ref = (string)($GLOBALS['__ail_ref'] ?? '');
    switch ($name) {
        case 'list_social_accounts':
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            try { $out = []; foreach (acc_filter($z->accounts(zernio_profile())) as $a) $out[] = ['id' => (string)$a['_id'], 'platform' => (string)$a['platform'], 'name' => (string)($a['displayName'] ?? $a['username'] ?? $a['platform'])]; return $text($out); }
            catch (Throwable $ex) { return $err($ex->getMessage()); }
        case 'list_posts':
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            $q = ['limit' => max(1, min(50, (int)($args['limit'] ?? 20))), 'profileId' => zernio_profile()]; if (!empty($args['status'])) { if (!in_array($args['status'], ['scheduled', 'published', 'draft', 'failed', 'partial'], true)) return $err('status must be one of: scheduled, published, draft, failed, partial.'); $q['status'] = (string)$args['status']; }
            $pg = isset($args['page']) ? max(1, min(1000, (int)$args['page'])) : 0; if ($pg) $q += ['page' => $pg, 'sortBy' => ($q['status'] ?? '') === 'scheduled' ? 'scheduled-asc' : 'created-desc'];
            try { $pr = $z->posts($q); $ps = $pr['posts'] ?? []; $more = isset($pr['pagination']['pages']) ? $pg < (int)$pr['pagination']['pages'] : count($ps) >= $q['limit']; $al = acc_allowed(); $wait = mcp_pending_drafts((int)ws('id'));
                if ($al !== null) $ps = array_values(array_filter($ps, function ($p) use ($al) { foreach ((array)($p['platforms'] ?? []) as $pl) if (in_array(pub_acc_id($pl['accountId'] ?? ''), $al, true)) return true; return empty($p['platforms']); })); // قيد حسابات العضو كما في list_social_accounts
                $out = array_map(function ($p) use ($wait) { $id = (string)($p['_id'] ?? ''); return ['id' => $id, 'status' => (string)($p['status'] ?? ''), 'scheduledFor' => (string)($p['scheduledFor'] ?? ''), 'text' => mb_substr((string)($p['content'] ?? ($p['caption'] ?? '')), 0, 200)] + (isset($wait[$id]) ? ['waiting_for_approval' => true] : []); }, $ps); return $text($pg ? ['page' => $pg, 'has_more' => $more, 'total' => (int)($pr['pagination']['total'] ?? count($ps)), 'posts' => $out] : $out); }
            catch (Throwable $ex) { return $err($ex->getMessage()); }
        case 'list_content_bank':
            if (!function_exists('cpl_items')) return $text([]);
            $n = max(1, min(100, (int)($args['limit'] ?? 30))); $out = [];
            foreach (array_slice(cpl_items(0, ['approved']), 0, $n) as $it) $out[] = ['id' => (int)$it['id'], 'title' => (string)(($it['topic'] ?? [])['title'] ?? ''), 'linkedin' => mb_substr((string)$it['linkedin'], 0, 400), 'x' => mb_substr((string)$it['x'], 0, 280), 'media' => count($it['media_ids'] ?? [])];
            return $text($out);
        case 'get_company_brief':
            $wid = (int)ws('id'); $st = db()->prepare("SELECT content FROM kb_files WHERE workspace_id = ? AND method = 'auto_brief' LIMIT 1"); $st->execute([$wid]);
            $b = (string)$st->fetchColumn(); return $text($b !== '' ? $b : 'No company brief yet. Call list_knowledge_sections to see what the knowledge base holds, then get_knowledge.');
        case 'list_content_plans':
            if (!function_exists('cpl_plans')) return $text([]);
            $out = []; foreach (cpl_plans(max(1, min(50, (int)($args['limit'] ?? 20)))) as $p) { $stt = cpl_status($p); $out[] = ['id' => (int)$p['id'], 'name' => (string)$p['name'], 'status' => (string)$p['status'], 'ready' => (int)($stt['ready'] ?? 0), 'total' => (int)($stt['total'] ?? 0)]; }
            return $text($out);
        case 'create_content_plan':
            if (!mcp_scope_allows($scopes, 'write')) return $err('This token is read-only. Create a token with "write" permission to start content plans.');
            if (!function_exists('cpl_create')) return $err('Content planning is not available.');
            $goal = trim((string)($args['goal'] ?? '')); if ($goal === '') return $err('goal is required.');
            $lang = in_array($args['language'] ?? '', ['ar', 'en', 'ar_en', 'en_ar'], true) ? $args['language'] : 'ar';
            $refs = array_values(array_filter(array_map('intval', (array)($args['reference_media_ids'] ?? []))));
            $in = ['goal' => $goal, 'count' => (int)($args['count'] ?? 12), 'lang_li' => $lang, 'lang_x' => $lang, 'lang_img' => $lang, 'lang_vo' => $lang,
                'video' => !empty($args['video']), 'refs' => $refs,
                'audience' => (string)($args['audience'] ?? ''), 'tone' => (string)($args['tone'] ?? '')];
            if (!empty($args['dialect'])) { $in['dialect'] = (string)$args['dialect']; $in['dialect_k'] = in_array($args['dialect'], ['msa', 'saudi', 'gulf', 'emirati', 'kuwaiti', 'egyptian', 'levantine', 'maghrebi', 'white'], true) ? $args['dialect'] : 'other'; if ($in['dialect_k'] === 'other') $in['dialect_other'] = (string)$args['dialect']; }
            if ((int)$in['count'] > 200 || (int)$in['count'] < 1) return $err('count must be between 1 and 200.');
            $ck = substr(sha1('mcp_plan:' . json_encode($in)), 0, 24); if (in_array(mo_claim($ck, 600), ['s', 'd'], true)) return $err('The same content plan was started a few minutes ago. Use list_content_plans to follow it.');
            if (($rc = cpl_run_cap()) !== '') return $err($rc);
            try { $pid = cpl_create($in); mo_end($ck, 'd'); return $text('Content plan started (id ' . $pid . '). The text generates in the background; when its status is "review" call generate_plan_media to create the images/videos. Use list_content_plans to check progress.'); }
            catch (Throwable $ex) { return $err($ex->getMessage()); }
        case 'generate_plan_media':
            if (!mcp_scope_allows($scopes, 'write')) return $err('This token is read-only. Create a token with "write" permission.');
            if (!function_exists('cpl_jobs_add') || !function_exists('cpl_plan')) return $err('Content planning is not available.');
            $pid = (int)($args['plan_id'] ?? 0); $plan = cpl_plan($pid); if (!$plan) return $err('Plan not found.');
            $media = in_array($args['media'] ?? 'image', ['image', 'video', 'both'], true) ? (string)$args['media'] : 'image';
            $ids = array_map(function ($i) { return (int)$i['id']; }, array_filter(cpl_items($pid, ['draft', 'approved']), function ($i) { return $i['linkedin'] !== null && !$i['media_ids']; })); $ids = array_values($ids); // لا نستبدل وسائط موجودة ولا نلمس المجدول والمنشور والمرفوض
            if (!$ids) return $err('No posts need media: they are not written yet (wait until the plan status is "review"), or they already have media, or they are rejected, scheduled or published.');
            try { $n = 0; if ($media === 'image' || $media === 'both') $n += cpl_jobs_add($pid, $ids, 'image'); if ($media === 'video' || $media === 'both') $n += cpl_jobs_add($pid, $ids, 'video'); return $text('Queued ' . $n . ' media job(s) for ' . count($ids) . ' post(s). They generate in the background; check list_content_plans.'); }
            catch (Throwable $ex) { return $err($ex->getMessage()); }
        case 'schedule_post':
            if (!mcp_scope_allows($scopes, 'publish')) return $err('Publishing needs a token with "publish" permission (created by the workspace owner in the panel).');
            if (($ab = mcp_approval_block((int)$tokenId)) !== null) return $err($ab);
            $txt = trim((string)($args['text'] ?? '')); $accs = array_values(array_filter(array_map('strval', (array)($args['account_ids'] ?? []))));
            if ($txt === '' || !$accs) return $err('text and account_ids are required.');
            $when = (string)($args['when'] ?? '') ?: 'schedule'; if (!in_array($when, ['now', 'queue', 'schedule'], true)) return $err('when must be one of: now, queue, schedule.');
            if (count((array)($args['media_ids'] ?? [])) > 10) return $err('At most 10 media files per post.');
            $mids = array_values(array_filter(array_map('intval', (array)($args['media_ids'] ?? []))));
            $pl = ['text' => $txt, 'accounts' => $accs, 'when' => $when, 'time' => (string)($args['time'] ?? ''), 'media_ids' => array_slice($mids, 0, 10)];
            try { if ($own = mcpp_texts($args['platform_texts'] ?? null)) $pl['platform_texts'] = $own; } catch (RuntimeException $ex) { return $err($ex->getMessage()); }
            return mcp_do_publish($tokenId, 'post', mb_substr($txt, 0, 120) . ' → ' . count($accs) . ' acct(s), ' . $when . ($mids ? ', ' . count($mids) . ' media' : ''), $pl, $text, $err);
        case 'track_progress':
            $tt = trim((string)($args['title'] ?? '')); $tn = (int)($args['total'] ?? 0); $tl = (string)($args['tool'] ?? ''); if ($tt === '' || $tn < 1 || $tn > 100000 || ai_team_tool_agent($tl) === null) return $err('title, total (1-100000) and a valid tool name are required.');
            ail_batch($tt, $tn, $tl, max(0, min($tn, (int)($args['done'] ?? 0))), ail_source($name, $tokenId)); return $text('Progress bar started. It advances by itself after each successful ' . $tl . '.');
        case 'get_post': case 'update_post':
            $gp = is_string($args['post_id'] ?? null) ? trim($args['post_id']) : ''; if (!preg_match('/^[\w-]{1,64}$/', $gp)) return $err('post_id is not valid. Use the id from list_posts.');
            if ($name === 'update_post') { if (!mcp_scope_allows($scopes, 'publish')) return $err('Editing posts needs a token with "publish" permission.'); if (($ab = mcp_approval_block((int)$tokenId)) !== null) return $err($ab); }
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            try { return $text($name === 'get_post' ? mcpp_get($z, $gp) : mcpp_update($z, $gp, $args)); } catch (Throwable $ex) { return $err($ex instanceof ZernioException || get_class($ex) === 'RuntimeException' ? ps_err($ex instanceof ZernioException ? $ex : new ZernioException($ex->getMessage())) : ps_err($ex)); }
        case 'publish_content_bank_item':
            if (!mcp_scope_allows($scopes, 'publish')) return $err('Publishing needs a token with "publish" permission.');
            if (($ab = mcp_approval_block((int)$tokenId)) !== null) return $err($ab);
            $iid = (int)($args['item_id'] ?? 0); $accs = array_values(array_filter(array_map('strval', (array)($args['account_ids'] ?? []))));
            if (!$iid || !$accs) return $err('item_id and account_ids are required.');
            if (!function_exists('cpl_item') || !($it = cpl_item($iid)) || $it['status'] !== 'approved') return $err('Content bank item not found or not ready.');
            $when = (string)($args['when'] ?? '') ?: 'schedule'; if (!in_array($when, ['now', 'queue', 'schedule'], true)) return $err('when must be one of: now, queue, schedule.');
            $pl = ['item_ids' => [$iid], 'accounts' => $accs, 'when' => $when, 'times' => array_filter([(string)($args['time'] ?? '')])];
            return mcp_do_publish($tokenId, 'bank_publish', 'Bank #' . $iid . ' → ' . count($accs) . ' acct(s), ' . $when, $pl, $text, $err);
        case 'list_ad_campaigns':
            if (!function_exists('ab_list')) return $text([]);
            $out = []; foreach (ab_list((int)ws('id')) as $b) $out[] = ['id' => (int)$b['id'], 'name' => (string)($b['data']['campaign']['name'] ?? ($b['name'] ?? '')), 'platform' => (string)($b['data']['platform'] ?? ''), 'state' => (string)$b['state']];
            return $text($out);
        case 'launch_ad_campaign':
            if (!mcp_scope_allows($scopes, 'admin')) return $err('Launching ad campaigns (real spend) needs an "admin" token.');
            if (!function_exists('ab_get')) return $err('Ad builder not available.');
            $cid = (int)($args['campaign_id'] ?? 0); if (!ab_get((int)ws('id'), $cid)) return $err('Ad campaign not found.');
            return mcp_do_admin($tokenId, 'ad_launch', 'Launch ad build #' . $cid, ['campaign_id' => $cid], $text, $err);
        case 'delete_post':
            if (!mcp_scope_allows($scopes, 'admin')) return $err('Deleting posts needs an "admin" token.');
            $dp = trim((string)($args['post_id'] ?? '')); if ($dp === '') return $err('post_id is required.');
            if (!preg_match('/^[\w-]{1,64}$/', $dp)) return $err('post_id is not valid. Use the id from list_posts.');
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            if (isset(mcp_pending_drafts((int)ws('id'))[$dp])) return $err('This draft is waiting for approval. Approve or reject the request on the Approvals page instead of deleting it.');
            try { $dx = pub_get_post($z, $dp); } catch (Throwable $ex) { return $err('Post not found in this company.'); }
            $dpf = is_array($dx['profileId'] ?? null) ? (string)($dx['profileId']['_id'] ?? '') : (string)($dx['profileId'] ?? ''); $zpf = zernio_profile(); // المفتاح نفسه قد يخدم أكثر من شركة
            if ($dpf !== '' && $zpf && $dpf !== $zpf) return $err('Post not found in this company.');
            $al = acc_allowed(); if ($al !== null) foreach ((array)($dx['platforms'] ?? []) as $pl) if (!in_array(pub_acc_id($pl['accountId'] ?? ''), $al, true)) return $err('This post uses an account the current user is not allowed to manage.');
            return mcp_do_admin($tokenId, 'delete_post', 'Delete post ' . $dp, ['post_id' => $dp], $text, $err);
        case 'delete_content_plan':
            if (!mcp_scope_allows($scopes, 'admin')) return $err('Deleting content plans needs an "admin" token.');
            $dpl = (int)($args['plan_id'] ?? 0); if (!$dpl) return $err('plan_id is required.');
            return mcp_do_admin($tokenId, 'delete_plan', 'Delete content plan #' . $dpl, ['plan_id' => $dpl], $text, $err);

        case 'upload_media':
            if (!mcp_scope_allows($scopes, 'write')) return $err('This token is read-only. Create a token with "write" permission to upload files.');
            try { return $text(mcp_up_tool($args, $tokenId)); }
            catch (PDOException $ex) { return $err('Could not save the file.'); }
            catch (RuntimeException $ex) { return $err($ex->getMessage()); }
        case 'list_media':
            if (!function_exists('media_list')) return $text([]);
            $n = max(1, min(50, (int)($args['limit'] ?? 20)));
            $kind = in_array($args['kind'] ?? '', ['image', 'video', 'audio', 'doc'], true) ? (string)$args['kind'] : '';
            $out = [];
            foreach (media_list((int)ws('id'), ['kind' => $kind, 'limit' => $n]) as $m) {
                $out[] = ['id' => (int)$m['id'], 'name' => (string)($m['name'] ?? ''), 'kind' => (string)($m['kind'] ?? ''), 'size' => (int)($m['size'] ?? 0), 'url' => (string)($m['public'] ?: base_url() . '/' . $m['url'])];
            }
            return $text($out);

        case 'get_media':
            if (!function_exists('media_get')) return $err('Media not available.');
            $mid = (int)($args['media_id'] ?? 0); $m = media_get((int)ws('id'), $mid); if (!$m) return $err('Media not found.'); if (!empty($m['deleted_at'])) return $err('This file is in the trash. Restore it from the media library first.');
            $mime = (string)($m['mime'] ?? '');
            // صورة صغيرة → inline للعرض؛ فيديو أو ملف كبير → رابط مباشر (base64 مايصلحش لفيديو مئات الميجا)
            if (strpos($mime, 'image/') === 0 && function_exists('media_file_path')) {
                $path = media_file_path((int)ws('id'), $m);
                if (is_file($path) && filesize($path) <= 25 * 1048576 && ($img = mcp_image((string)file_get_contents($path), $mime))) return ['content' => [$img, ['type' => 'text', 'text' => json_encode(['id' => $mid, 'name' => (string)$m['name'], 'mime' => $mime, 'size' => (int)$m['size'], 'width' => (int)($m['width'] ?? 0), 'height' => (int)($m['height'] ?? 0), 'note' => 'Preview, may be reduced. Use media_ids with this id to publish the original.'], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)]]];
            }
            $row = media_row($m);
            return $text(['id' => (int)$row['id'], 'name' => (string)$row['name'], 'kind' => (string)$row['kind'], 'mime' => $mime, 'size' => (int)$row['size'], 'url' => (string)($row['public'] ?: base_url() . '/' . $row['url'])]);

        case 'best_posting_times':
            $z = zernio_or_null($e); if (!$z || !function_exists('an_best_time')) return $err('No publishing provider connected.');
            $plat = strtolower(trim((string)($args['platform'] ?? '')));
            $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
            $res = [];
            try {
                $accs = $plat !== '' ? array_values(array_filter(acc_filter($z->accounts(zernio_profile())), function ($a) use ($plat) { return strtolower((string)$a['platform']) === $plat; })) : [null];
                if ($plat !== '' && !$accs) return $err('No connected ' . $plat . ' account.');
                foreach ($accs as $a) {
                    foreach (an_best_time($z, ['profileId' => zernio_profile(), 'accountId' => $a ? (string)$a['_id'] : null]) as $sl) {
                        [$d, $h] = an_local_slot((int)($sl['day_of_week'] ?? 0), (int)($sl['hour'] ?? 0));
                        $k = $d . '-' . $h; $res[$k] = $res[$k] ?? ['day' => $days[$d] ?? (string)$d, 'hour' => sprintf('%02d:00', $h), 'avg_engagement' => 0, 'posts' => 0];
                        $n = (int)($sl['post_count'] ?? 0); $tot = $res[$k]['posts'] + $n;
                        if ($tot > 0) $res[$k]['avg_engagement'] = round(($res[$k]['avg_engagement'] * $res[$k]['posts'] + (float)($sl['avg_engagement'] ?? 0) * $n) / $tot, 2);
                        $res[$k]['posts'] = $tot;
                    }
                }
            } catch (Throwable $ex) { return $err($ex->getMessage()); }
            $res = array_values($res); usort($res, function ($x, $y) { return $y['avg_engagement'] <=> $x['avg_engagement'] ?: $y['posts'] <=> $x['posts']; });
            if (!$res) return $text(['note' => 'Not enough published posts yet to compute best times.', 'timezone' => site_timezone()]);
            return $text(['timezone' => site_timezone(), 'platform' => $plat ?: 'all', 'best_slots' => array_slice($res, 0, 8)]);
        case 'workspace_overview':
            $wid = (int)ws('id'); $o = [];
            $mod = ['pipeline' => 'crm', 'leads_last_7_days' => 'crm', 'followups' => 'crm', 'form_responses_7d' => 'crm', 'competitors' => 'competitors', 'tenders' => 'tenders', 'posts' => 'publishing', 'goals' => 'analytics', 'automations' => 'automations'];
            $try = function (string $k, callable $f) use (&$o, $mod) { if (isset($mod[$k]) && !module_enabled($mod[$k])) return; try { $o[$k] = $f(); } catch (Throwable $ex) { $o[$k] = ['error' => mb_substr($ex->getMessage(), 0, 120)]; } };
            $try('pipeline', function () use ($wid) { $st = db()->prepare("SELECT stage, COUNT(*) n FROM crm_leads WHERE workspace_id = ?" . mcp_lead_sql() . " GROUP BY stage"); $st->execute([$wid]); return array_column($st->fetchAll(), 'n', 'stage'); });
            $try('leads_last_7_days', function () use ($wid) { $st = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND created_at >= NOW() - INTERVAL 7 DAY" . mcp_lead_sql()); $st->execute([$wid]); return (int)$st->fetchColumn(); });
            $try('followups', function () use ($wid) { if (!function_exists('crm_brief_data')) return null; $B = crm_brief_data($wid, mcp_lead_uid()); return $B['totals'] + ['count' => $B['count']]; });
            $try('competitors', function () { return function_exists('comp_list') ? count(comp_list()) : null; });
            $try('form_responses_7d', function () use ($wid) { if (!function_exists('frm_all')) return null; $n = 0; foreach (frm_all($wid) as $f) foreach (frm_responses($wid, (string)$f['id'], 500) as $r) if (strtotime((string)($r['created_at'] ?? $r['at'] ?? '')) > time() - 604800) $n++; return $n; });
            $try('tenders', function () use ($wid) { if (!function_exists('tnd_list')) return null; $wk = time() - 604800; $new = 0; $open = 0; $soon = 0;
                foreach (tnd_list(false, 500) as $t) { // المطابقة لنشاط الشركة فقط (كما في صفحة المنافسات)
                    $dl = strtotime((string)($t['deadline'] ?? '')); if ($dl && $dl < time()) continue;
                    $open++; if (strtotime((string)($t['first_seen'] ?? '')) >= $wk) $new++; if ($dl && $dl < time() + 7 * 86400) $soon++;
                }
                return ['matching_open' => $open, 'matching_new_last_7_days' => $new, 'matching_deadline_within_7_days' => $soon]; });
            $try('posts', function () { $z = zernio_or_null(); if (!$z) return 'not connected'; $c = []; foreach (['scheduled', 'failed', 'published'] as $stt) $c[$stt] = count($z->posts(['limit' => 50, 'status' => $stt, 'profileId' => zernio_profile()])['posts'] ?? []); return $c; });
            $try('goals', function () use ($wid) { return function_exists('rp_goals') ? array_map(function ($g) { return ['target' => (float)$g['target'], 'achieved' => $g['achieved'] === null ? null : (float)$g['achieved']]; }, array_intersect_key(rp_goals($wid, date('Y-m')), rp_goal_metrics_mine())) : null; });
            $try('integrations', function () use ($wid) { $st = db()->prepare("SELECT DISTINCT provider FROM connectors WHERE workspace_id = ?"); $st->execute([$wid]); return $st->fetchAll(PDO::FETCH_COLUMN); });
            $try('automations', function () use ($wid) { return function_exists('acr_all') ? count(acr_all($wid)) : null; });
            return $text($o);
        case 'daily_brief':
            if (!function_exists('crm_brief_data')) return $err('Not available.');
            $B = crm_brief_data((int)ws('id'), mcp_lead_uid());
            array_walk_recursive($B, function (&$v) { if (is_string($v) && mb_strlen($v) > 200) $v = mb_substr($v, 0, 200); });
            foreach ($B as $k => $v) if (is_array($v) && array_is_list($v)) $B[$k] = array_slice($v, 0, 15);
            return $text($B);
        case 'ext_status':
            $wid = (int)ws('id'); $uid = mcp_actor_id(); $out = ['ws' => (string)ws('name'), 'base' => base_url(), 'ext' => EXT_VER]; ext_seen($uid);
            if (function_exists('crm_prefs')) { $pf = crm_prefs(); $out['reveals_left'] = max(0, (int)$pf['daily_limit'] - crm_reveals_today($uid)); $out['daily_limit'] = (int)$pf['daily_limit']; $out['apollo'] = crm_has_key(); }
            $rq = db()->prepare("SELECT id, name, title, company, email, phone FROM crm_leads WHERE workspace_id = ? AND source = 'reveal'" . ($uid ? ' AND owner_id = ' . $uid : '') . ' ORDER BY id DESC LIMIT 5'); $rq->execute([$wid]);
            $out['recent'] = array_map(function ($r) { $r['url'] = clean_url(base_url() . '/index.php?p=prospects&lead=') . $r['id']; return $r; }, $rq->fetchAll());
            $slugOf = function ($u) { return ext_slug((string)$u); };
            $find = function (array $sl) use ($wid, $slugOf) { // كل الروابط في مسح واحد: صفحة نتائج فيها 60 شخصًا
                $sl = array_values(array_unique(array_filter($sl, function ($x) { return $x !== ''; }))); $o = array_fill_keys($sl, null); if (!$sl) return $o; $lu = mcp_lead_uid();
                [$w, $v] = ext_slug_in('linkedin', $sl); $q = db()->prepare("SELECT id, name, stage, pipeline, owner_id, linkedin FROM crm_leads WHERE workspace_id = ? AND $w ORDER BY id"); $q->execute(array_merge([$wid], $v));
                foreach ($q->fetchAll() as $r) { $k = $slugOf($r['linkedin']); if (!array_key_exists($k, $o) || $o[$k]) continue;
                    $o[$k] = $lu && $r['owner_id'] && (int)$r['owner_id'] !== $lu ? ['lead_id' => (int)$r['id'], 'name' => '', 'stage' => t('مسجّل لزميل آخر'), 'locked' => true, 'url' => '']
                        : ['lead_id' => (int)$r['id'], 'name' => $r['name'], 'stage' => crm_stage_name($r), 'url' => clean_url(base_url() . '/index.php?p=prospects&lead=') . $r['id']]; }
                $left = array_map('strval', array_keys(array_filter($o, function ($x) { return $x === null; })));
                if ($left) try { [$w, $v] = ext_slug_in('c.linkedin', $left); $q = db()->prepare("SELECT c.name, v.name vn, v.id vid, c.linkedin FROM vendor_contacts c JOIN vendors v ON v.id = c.vendor_id WHERE c.workspace_id = ? AND $w ORDER BY c.id"); $q->execute(array_merge([$wid], $v));
                    foreach ($q->fetchAll() as $r) { $k = $slugOf($r['linkedin']); if (array_key_exists($k, $o) && !$o[$k]) $o[$k] = ['vendor' => $r['vn'], 'vid' => (int)$r['vid'], 'name' => $r['name'], 'url' => clean_url(base_url() . '/index.php?p=vendors') . '#v=' . (int)$r['vid']]; } } catch (Throwable $e) {}
                return $o; };
            if (!empty($args['url'])) $out['person'] = array_values($find([$slugOf($args['url'])]))[0] ?? null;
            if (!empty($args['urls'])) $out['people'] = $find(array_map($slugOf, array_slice((array)$args['urls'], 0, 60)));
            $dom = strtolower(preg_replace('~^(https?://)?(www\.)?|[/?#].*$~i', '', (string)($args['domain'] ?? ''))); $nm = trim((string)($args['name'] ?? ''));
            if ($dom !== '' || $nm !== '') { $co = ['target' => null, 'competitor' => null, 'vendor' => null, 'leads' => 0, 'last_contact' => null];
                try { $r = tg_find($wid, "(? <> '' AND domain = ?) OR (? <> '' AND LOWER(name) = LOWER(?))", [$dom, $dom, $nm, $nm]); if ($r && !(int)$r['hidden']) $co['target'] = ['id' => (int)$r['id'], 'url' => clean_url(base_url() . '/index.php?p=crm&open=' . $r['id'])]; } catch (Throwable $e) {}
                foreach (comp_list() as $c) { $h = strtolower(preg_replace('~^www\.~', '', (string)parse_url((string)$c['url'], PHP_URL_HOST))); if (($dom !== '' && $h === $dom) || ($nm !== '' && mb_strtolower($c['name']) === mb_strtolower($nm))) { $co['competitor'] = ['id' => (int)$c['id'], 'url' => clean_url(base_url() . '/index.php?p=competitors')]; break; } }
                try { $q = db()->prepare("SELECT id FROM vendors WHERE workspace_id = ? AND ((? <> '' AND domain = ?) OR (? <> '' AND LOWER(name) = LOWER(?))) LIMIT 1"); $q->execute([$wid, $dom, $dom, $nm, $nm]); $v = $q->fetchColumn(); if ($v) $co['vendor'] = ['id' => (int)$v, 'url' => clean_url(base_url() . '/index.php?p=vendors') . '#v=' . (int)$v]; } catch (Throwable $e) {}
                $q = db()->prepare("SELECT COUNT(*) n, MAX(last_contact_at) lc FROM crm_leads WHERE workspace_id = ? AND ((? <> '' AND (email LIKE ? OR src_url LIKE ?)) OR (? <> '' AND LOWER(company) = LOWER(?)))" . mcp_lead_sql()); $q->execute([$wid, $dom, '%@' . $dom, '%' . $dom . '%', $nm, $nm]); $r = $q->fetch(); $co['leads'] = (int)$r['n']; $co['last_contact'] = $r['lc'];
                $out['company'] = $co; }
            $out['pipelines'] = crm_pipelines(); $out['stages'] = crm_stages(); foreach ($out['pipelines'] as $pk => $_) $out['pipeline_stages'][$pk] = crm_stages_in((string)$pk);
            try { $out['vendors'] = db()->query('SELECT id, name FROM vendors WHERE workspace_id = ' . $wid . ' AND is_vendor = 1 ORDER BY name LIMIT 300')->fetchAll(); } catch (Throwable $e) { $out['vendors'] = []; }
            return $text(json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        case 'ext_message':
            $brief = function_exists('ai_kb_brief_text') ? mb_substr(ai_kb_brief_text((int)ws('id')), 0, 2500) : ''; $ch = ($args['channel'] ?? '') === 'email' ? 'email' : 'whatsapp'; $lg = ($args['lang'] ?? 'ar') === 'en' ? 'English' : 'Modern Standard Arabic';
            if (trim((string)($args['name'] ?? '')) === '') return $err('name is required.');
            try { ext_ai_gate(); $ms = [['role' => 'system', 'content' => 'You write short, warm, specific B2B first-outreach messages in ' . $lg . '. ' . ($ch === 'email' ? 'Return "Subject: ..." on the first line, then a body under 90 words.' : 'Return one WhatsApp message under 60 words, no subject.') . ' No placeholders, no emojis overload, end with a soft question. Sender company profile: ' . $brief],
                ['role' => 'user', 'content' => 'Recipient: ' . (string)$args['name'] . ' · ' . (string)($args['title'] ?? '') . ' at ' . (string)($args['company'] ?? '')]]; $ai = fn() => ai_chat($ms, 400, 'assistant'); $r = $ch === 'email' ? mc_chat(mcp_actor_id(), $ms, 'assistant', $ai) : $ai(); }
            catch (Throwable $e) { return $err($e->getMessage()); }
            return $text(trim((string)($r['text'] ?? $r['content'] ?? '')));
        case 'ext_insight': case 'ext_company': case 'ext_text':
            if (!function_exists($name)) return $err('Not available.');
            if (in_array($args['lang'] ?? '', ['ar', 'en'], true)) $_COOKIE['lang'] = $args['lang']; // لغة متصفح المستخدم لهذا الطلب
            try { return $text(json_encode($name($args), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); }
            catch (PDOException $e) { error_log($name . ': ' . $e->getMessage()); return $err(t('حدث خطأ. أعد المحاولة.')); }
            catch (Throwable $e) { return $err($e->getMessage()); }
        case 'ext_competitors': case 'ext_competitor_save': case 'ext_lead': case 'ext_task_add': case 'ext_replies': case 'ext_files': case 'ext_file_link': case 'ext_idea_save':
        case 'ext_wa_setup': case 'ext_wa_leads': case 'ext_wa_check': case 'ext_wa_log': case 'ext_wa_stop': case 'ext_wa_reply': case 'ext_wa_file': case 'ext_wa_links': case 'ext_wa_opens':
            if (in_array($name, ['ext_competitor_save', 'ext_task_add', 'ext_file_link', 'ext_idea_save', 'ext_wa_setup', 'ext_wa_log', 'ext_wa_stop', 'ext_wa_reply', 'ext_wa_links'], true) && !mcp_scope_allows($scopes, 'write')) return $err(t('مفتاح الربط للقراءة فقط. أنشئ مفتاحًا بصلاحية «قراءة وإعداد خطط».'));
            if (in_array($args['lang'] ?? '', ['ar', 'en'], true)) $_COOKIE['lang'] = $args['lang'];
            try { return $text(json_encode($name($args), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); }
            catch (PDOException $e) { error_log($name . ': ' . $e->getMessage()); return $err(t('حدث خطأ. أعد المحاولة.')); }
            catch (Throwable $e) { return $err($e->getMessage()); }
        case 'linkedin_lookup':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs read & write access.');
            if (!function_exists('crm_li_pull') || !crm_has_key()) return $err('Connect Apollo.io in Integrations first.');
            if (!empty($args['peek'])) { $slug = ext_slug((string)($args['url'] ?? ''));
                if ($h = crm_hold_by_slug($slug)) return $text(json_encode($h, JSON_UNESCAPED_UNICODE));
                return $err('Nothing held for this profile yet.'); }
            $pf = crm_prefs(); // حد الكشف اليومي يسري على الإضافة أيضًا
            try { $h = crm_reveal_guard($pf, fn() => crm_li_pull((string)($args['url'] ?? ''), !empty($args['with_phone']), $pf, false)); } catch (Throwable $e) { return $err($e->getMessage()); }
            if (!empty($args['with_phone']) && empty($h['phone'])) for ($k = 0; $k < 12; $k++) { sleep(1); $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute([crm_hold_key((string)$h['pid'])]); $n = json_decode((string)$q->fetchColumn(), true); if (is_array($n) && !empty($n['phone'])) { $h = $n; break; } }
            return $text(json_encode($h, JSON_UNESCAPED_UNICODE));
        case 'linkedin_add':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs read & write access.');
            if (!empty($args['vendor_id']) && function_exists('vendors_db4')) { vendors_db7(); $h = crm_hold_get((string)($args['pid'] ?? '')); if (!$h) return $err('Expired. Reveal again.');
                $vq = db()->prepare('SELECT id FROM vendors WHERE id = ? AND workspace_id = ?'); $vq->execute([(int)$args['vendor_id'], (int)ws('id')]); if (!$vq->fetchColumn()) return $err('Vendor not found.');
                vendors_ph_db(); db()->prepare('INSERT INTO vendor_contacts (vendor_id, workspace_id, name, title, email, phone, linkedin, ext_id, ph_req) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ' . (int)!empty($args['with_phone']) . ')')->execute([(int)$args['vendor_id'], (int)ws('id'), $h['name'] ?: '-', $h['title'] ?: null, $h['email'] ?: null, $h['phone'] ?: null, $h['linkedin'] ?: null, (string)$args['pid']]);
                return $text(json_encode(['ok' => true, 'vendor' => 1, 'url' => clean_url(base_url() . '/index.php?p=vendors')], JSON_UNESCAPED_SLASHES)); }
            try { $l = crm_li_hold_add((string)($args['pid'] ?? '')); } catch (Throwable $e) { return $err($e->getMessage()); }
            $lid = (int)($l['id'] ?? 0);
            if ($lid) { $set = []; $vals = [];
                if (!empty($args['pipeline']) && isset(crm_pipelines()[(string)$args['pipeline']])) { $set[] = 'pipeline = ?'; $vals[] = (string)$args['pipeline']; }
                if (!empty($args['stage']) && isset(crm_stages_in(!empty($args['pipeline']) && isset(crm_pipelines()[(string)$args['pipeline']]) ? (string)$args['pipeline'] : (string)(crm_lead($lid)['pipeline'] ?? 'sales'))[(string)$args['stage']])) { $set[] = 'stage = ?'; $vals[] = (string)$args['stage']; }
                if (!empty($args['next_at']) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d$/', (string)$args['next_at'])) { $set[] = 'next_at = ?'; $vals[] = str_replace('T', ' ', (string)$args['next_at']) . ':00'; }
                if ($set) { $vals[] = $lid; $vals[] = (int)ws('id'); try { db()->prepare('UPDATE crm_leads SET ' . implode(', ', $set) . ' WHERE id = ? AND workspace_id = ?')->execute($vals); crm_pipe_settle($lid); } catch (Throwable $e) {} }
                if (trim((string)($args['note'] ?? '')) !== '' && function_exists('crm_act_add')) { try { crm_act_add($lid, 'note', crm_typed((string)$args['note'])); } catch (Throwable $e) {} } }
            return $text(json_encode(['ok' => true, 'lead_id' => (int)($l['id'] ?? 0), 'url' => clean_url(base_url() . '/index.php?p=prospects&lead=') . (int)($l['id'] ?? 0)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        case 'list_rfq_quotes':
            if (!function_exists('vendors_db10')) return $err('Not available.'); vendors_db10(); $wid = (int)ws('id'); $rid = (int)($args['rfq_id'] ?? 0);
            $st = db()->prepare("SELECT id, title, client, deadline, status, items, results, created_at FROM vendor_rfqs WHERE workspace_id = ? AND status <> 'draft'" . ($rid ? ' AND id = ?' : '') . ' ORDER BY id DESC LIMIT 30'); $st->execute($rid ? [$wid, $rid] : [$wid]); $out = [];
            foreach ($st->fetchAll() as $r) { $items = json_decode((string)$r['items'], true) ?: []; $qs = []; foreach (vendors_q_list($wid, (int)$r['id']) as $q) if (!isset($qs[$q['cid']])) $qs[$q['cid']] = $q; $cos = [];
                foreach (json_decode((string)$r['results'], true) ?: [] as $c) { if (empty($c['ok'])) continue; $q = $qs[(int)$c['id']] ?? null; $ln = [];
                    foreach ($q ? $q['items'] : [] as $x) if (isset($items[$x['i']])) $ln[] = ['item' => (string)$items[$x['i']]['item'], 'qty' => (string)($items[$x['i']]['qty'] ?? ''), 'unit_price' => $x['p'], 'note' => $x['n']];
                    $cos[] = ['vendor_id' => (int)$c['id'], 'company' => (string)$c['name'], 'reply' => (string)($c['reply'] ?? '') ?: 'no_reply', 'total' => (string)($c['price'] ?? ''), 'currency' => (string)($c['cur'] ?? ''), 'lead_time' => (string)($c['lead'] ?? ''), 'validity' => $q ? $q['valid'] : '', 'quote_file' => $q ? $q['file'] : '', 'awarded' => !empty($c['award']), 'item_prices' => $ln]; }
                $out[] = ['rfq_id' => (int)$r['id'], 'title' => (string)$r['title'], 'client' => (string)$r['client'], 'deadline' => (string)$r['deadline'], 'status' => (string)$r['status'], 'sent_at' => (string)$r['created_at'], 'items' => array_map(function ($i) { return ['item' => (string)($i['item'] ?? ''), 'qty' => (string)($i['qty'] ?? '')]; }, $items), 'companies' => $cos]; }
            return $text(['rfqs' => $out, 'url' => clean_url(base_url() . '/index.php?p=vendors')]);
        case 'record_rfq_quote':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.'); if (!function_exists('vendors_db10')) return $err('Not available.'); vendors_db10(); $wid = (int)ws('id');
            $rid = (int)($args['rfq_id'] ?? 0); $cid = (int)($args['vendor_id'] ?? 0); $ln = [];
            $pq = db()->prepare('SELECT total, cur, valid, `lead`, items FROM vendor_rfq_quotes WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ? ORDER BY id DESC LIMIT 1'); $pq->execute([$wid, $rid, $cid]); $pv = $pq->fetch() ?: [];
            if (isset($args['item_prices']) && is_array($args['item_prices'])) { foreach ($args['item_prices'] as $x) $ln[] = ['i' => (int)($x['item_index'] ?? -1), 'p' => (string)($x['unit_price'] ?? ''), 'n' => (string)($x['note'] ?? '')]; } else $ln = json_decode((string)($pv['items'] ?? ''), true) ?: [];
            $sy = vendors_q_save($wid, $rid, $cid, ['total' => $args['total'] ?? ($pv['total'] ?? ''), 'cur' => $args['currency'] ?? ($pv['cur'] ?? ''), 'valid' => $args['validity'] ?? ($pv['valid'] ?? ''), 'lead' => $args['lead_time'] ?? ($pv['lead'] ?? ''), 'items' => $ln]);
            if (!$sy) return $err('RFQ or company not found.');
            return $text(['ok' => true, 'rfq_status' => $sy[1], 'url' => clean_url(base_url() . '/index.php?p=vendors')]);
        case 'list_vendors':
            if (!function_exists('vendors_db3')) return $err('Not available.'); vendors_db7(); $wid = (int)ws('id');
            $st = db()->prepare('SELECT id, is_vendor, is_dist, (SELECT GROUP_CONCAT(l.vendor_id) FROM vendor_links l WHERE l.dist_id = vendors.id) AS distributor_of_vendor_ids, name, domain, email, phone, country, city, services, status, rating, notes FROM vendors WHERE workspace_id = ? ORDER BY name'); $st->execute([$wid]); $vs = $st->fetchAll();
            $q = mb_strtolower(trim((string)($args['q'] ?? '')));
            $lim = max(1, min(500, (int)($args['limit'] ?? 200))); $con = []; $cq = db()->prepare('SELECT vendor_id, id, name, title, email, phone, linkedin FROM vendor_contacts WHERE workspace_id = ? ORDER BY id'); $cq->execute([$wid]); foreach ($cq->fetchAll() as $x) { $vi = (int)$x['vendor_id']; unset($x['vendor_id']); $con[$vi][] = $x; }
            $out = []; $size = 0; $total = 0;
            foreach ($vs as $v) { $v['services'] = json_decode((string)$v['services'], true) ?: []; $v['contacts'] = $con[(int)$v['id']] ?? [];
                if ($q !== '' && mb_strpos(mb_strtolower(json_encode($v, JSON_UNESCAPED_UNICODE)), $q) === false) continue; $total++; if (count($out) >= $lim || $size > 60000) continue; $size += mb_strlen(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)); $out[] = $v; }
            return $text(['vendors' => $out, 'total' => $total, 'not_shown' => $total - count($out), 'url' => clean_url(base_url() . '/index.php?p=vendors')]);
        case 'save_vendor':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.'); vendors_db7(); $wid = (int)ws('id'); $id = (int)($args['id'] ?? 0);
            $cur = null; if ($id) { $g = db()->prepare('SELECT * FROM vendors WHERE id = ? AND workspace_id = ?'); $g->execute([$id, $wid]); $cur = $g->fetch(); if (!$cur) return $err('Vendor not found.'); }
            $f = function ($k, $max = 190) use ($args, $cur) { return array_key_exists($k, $args) ? (mb_substr(trim((string)$args[$k]), 0, $max) ?: null) : ($cur[$k] ?? null); };
            $dom = $f('domain'); if ($dom) $dom = strtolower(preg_replace('~[/?#].*$~', '', preg_replace('~^(https?://)?(www\.)?~i', '', $dom)));
            if (!$dom && !$f('name')) return $err('name or domain is required.');
            $name = $f('name') ?: ucfirst(preg_replace('~\..*$~', '', $dom));
            $svc = array_key_exists('services', $args) ? json_encode(array_values(array_filter(array_map(function ($x) { return is_scalar($x) ? trim((string)$x) : ''; }, (array)$args['services']))), JSON_UNESCAPED_UNICODE) : ($cur['services'] ?? '[]');
            $stt = in_array($args['status'] ?? '', ['active', 'review', 'potential', 'paused'], true) ? $args['status'] : ($cur['status'] ?? 'potential');
            $rt = array_key_exists('rating', $args) ? max(0, min(5, (int)$args['rating'])) : (int)($cur['rating'] ?? 0);
            $vals = [$name, $dom ?: null, $f('country', 80), $f('city', 80), $svc, $stt, $rt, $f('notes', 4000), $f('email'), $f('phone', 40)];
            if ($id) db()->prepare('UPDATE vendors SET name = ?, domain = ?, country = ?, city = ?, services = ?, status = ?, rating = ?, notes = ?, email = ?, phone = ? WHERE id = ? AND workspace_id = ?')->execute(array_merge($vals, [$id, $wid]));
            $par = (int)($args['distributor_of'] ?? 0);
            if (!$id) { if ($dom) { $d = db()->prepare('SELECT id, is_dist FROM vendors WHERE workspace_id = ? AND domain = ?'); $d->execute([$wid, $dom]); $x = $d->fetch(); if ($x && !$par) return $err('Vendor already exists (id ' . $x['id'] . ').'); if ($x) $id = (int)$x['id']; }
                else { $d = db()->prepare('SELECT id FROM vendors WHERE workspace_id = ? AND name = ? LIMIT 1'); $d->execute([$wid, $name]); if ($xi = (int)$d->fetchColumn()) { if (!$par) return $err('Vendor already exists (id ' . $xi . '). Pass id to edit it.'); $id = $xi; } }
                if (!$id) { db()->prepare('INSERT INTO vendors (workspace_id, name, domain, country, city, services, status, rating, notes, email, phone, is_dist, is_vendor) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_merge([$wid], $vals, [$par ? 1 : 0, $par ? 0 : 1])); $id = (int)db()->lastInsertId(); } }
            if ($id) vendors_roles_sync($id);
            if ($par) { $g = db()->prepare('SELECT id FROM vendors WHERE id = ? AND workspace_id = ?'); $g->execute([$par, $wid]); if ($g->fetchColumn()) { vendors_db7(); db()->prepare('UPDATE vendors SET is_dist = 1 WHERE id = ?')->execute([$id]); vendors_roles_sync($id); vendors_roles_sync($par); db()->prepare('INSERT IGNORE INTO vendor_links (vendor_id, dist_id) VALUES (?, ?)')->execute([$par, $id]); } }
            return $text(['ok' => true, 'id' => $id, 'name' => $name]);
        case 'save_vendor_contact':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.'); vendors_db7(); $wid = (int)ws('id'); $vid = (int)($args['vendor_id'] ?? 0);
            $g = db()->prepare('SELECT id FROM vendors WHERE id = ? AND workspace_id = ?'); $g->execute([$vid, $wid]); if (!$g->fetchColumn()) return $err('Vendor not found.');
            $em = mb_strtolower(trim((string)($args['email'] ?? ''))); $ph = trim((string)($args['phone'] ?? ''));
            $cid = (int)($args['id'] ?? 0);
            if (!$cid && $em === '' && $ph === '') return $err('An email or phone is required.');
            if (!$cid && $em !== '') { $g = db()->prepare('SELECT id FROM vendor_contacts WHERE vendor_id = ? AND workspace_id = ? AND LOWER(email) = ? LIMIT 1'); $g->execute([$vid, $wid, $em]); if ($had = (int)$g->fetchColumn()) return $text(['ok' => true, 'id' => $had, 'existed' => true]); }
            if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) return $err('email is not valid.');
            if ($cid) { $g = db()->prepare('SELECT 1 FROM vendor_contacts WHERE id = ? AND vendor_id = ?'); $g->execute([$cid, $vid]); if (!$g->fetchColumn()) return $err('Contact not found in this vendor.'); }
            $vals = [mb_substr(trim((string)($args['name'] ?? '')), 0, 160) ?: ($cid ? null : '-'), trim((string)($args['title'] ?? '')) ?: null, $em ?: null, $ph ?: null, trim((string)($args['linkedin'] ?? '')) ?: null];
            if ($cid) db()->prepare('UPDATE vendor_contacts SET name = COALESCE(?, name), title = COALESCE(?, title), email = COALESCE(?, email), phone = COALESCE(?, phone), linkedin = COALESCE(?, linkedin) WHERE id = ? AND vendor_id = ?')->execute(array_merge($vals, [$cid, $vid]));
            else { db()->prepare('INSERT INTO vendor_contacts (vendor_id, workspace_id, name, title, email, phone, linkedin) VALUES (?, ?, ?, ?, ?, ?, ?)')->execute(array_merge([$vid, $wid], $vals)); $cid = (int)db()->lastInsertId(); }
            return $text(['ok' => true, 'id' => $cid]);
        case 'delete_vendor':
            if (!mcp_scope_allows($scopes, 'admin')) return $err('Deleting needs an admin token.'); vendors_db(); $wid = (int)ws('id'); $vid = (int)($args['vendor_id'] ?? 0);
            $g = db()->prepare('SELECT id FROM vendors WHERE id = ? AND workspace_id = ?'); $g->execute([$vid, $wid]); if (!$g->fetchColumn()) return $err('Vendor not found.');
            if (!empty($args['contact_id'])) { db()->prepare('DELETE FROM vendor_contacts WHERE id = ? AND vendor_id = ?')->execute([(int)$args['contact_id'], $vid]); return $text(['ok' => true, 'deleted' => 'contact']); }
            db()->beginTransaction(); try { vendors_trash_put($wid, 'vendor', $vid, (int)mcp_actor_id()); db()->commit(); } catch (Throwable $e) { if (db()->inTransaction()) db()->rollBack(); error_log('vendor trash: ' . $e->getMessage()); return $err('Could not delete. Nothing changed.'); }
            log_activity('vendors.del', '#' . $vid . ' mcp'); return $text(['ok' => true, 'deleted' => 'vendor', 'note' => 'Kept in the vendors page bin and can be restored from there.']);
        case 'add_target_company':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.'); if (!function_exists('tg_add')) return $err('Not available.');
            try { return $text(['ok' => true, 'company' => tg_add((string)($args['q'] ?? ''), empty($args['free']))]); } catch (Throwable $ex) { return $err($ex->getMessage()); }
        case 'remove_target_company':
            if (!mcp_scope_allows($scopes, 'admin')) return $err('Removing needs an admin token.');
            $u = db()->prepare('UPDATE crm_companies SET hidden = 1, hidden_at = NOW() WHERE id = ? AND workspace_id = ?'); $u->execute([(int)($args['id'] ?? 0), (int)ws('id')]);
            return $u->rowCount() ? $text(['ok' => true]) : $err('Company not found.');
        case 'add_competitor':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.');
            $ad = comp_add((int)ws('id'), (string)($args['name'] ?? ''), $args['url'] ?? '', '', (string)($args['note'] ?? '')); if (isset($ad['err'])) return $err($ad['err']);
            return $text(['ok' => true, 'id' => $ad['id'], 'note' => 'The site is read automatically in the background within minutes.']);
        case 'remove_competitor':
            if (!mcp_scope_allows($scopes, 'admin')) return $err('Removing needs an admin token.'); $er = comp_remove((int)ws('id'), (int)($args['id'] ?? 0));
            return $er === '' ? $text(['ok' => true]) : $err($er);
        case 'crm_update_lead':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.'); $lid = (int)($args['lead_id'] ?? 0); $set = []; $v = [];
            foreach (['name' => 160, 'title' => 160, 'company' => 160, 'email' => 190, 'phone' => 40, 'country' => 80, 'notes' => 4000] as $k => $mx) if (array_key_exists($k, $args)) { $set[] = ($k === 'notes' ? 'note' : $k) . ' = ?'; $v[] = mb_substr(trim((string)$args[$k]), 0, $mx) ?: null; }
            if (!$set) return $err('Nothing to update.'); if (!($cl = mcp_lead($lid))) return $err('Lead not found.');
            foreach ($set as $si => $sc) {
                if ($sc === 'email = ?' && $v[$si] !== null) { $v[$si] = mb_strtolower($v[$si]); if (!filter_var($v[$si], FILTER_VALIDATE_EMAIL)) return $err('email is not valid.'); }
                if ($sc === 'phone = ?' && $v[$si] !== null) { $np = crm_norm_phone($v[$si], (string)($args['country'] ?? $cl['country'] ?? '')); if ($np === '') return $err('phone is not valid. Use the international format, for example +9665XXXXXXXX.'); $v[$si] = $np; }
            }
            try { $u = db()->prepare('UPDATE crm_leads SET ' . implode(', ', $set) . ', updated_at = NOW() WHERE id = ? AND workspace_id = ?'); $u->execute(array_merge($v, [$lid, (int)ws('id')])); } catch (Throwable $ex) { return $err($ex->getMessage()); }
            return $u->rowCount() ? $text(['ok' => true]) : $err('Lead not found or unchanged.');
        case 'crm_delete_lead':
            if (!mcp_scope_allows($scopes, 'admin')) return $err('Deleting needs an admin token.'); if (!mcp_lead((int)($args['lead_id'] ?? 0))) return $err('Lead not found.');
            $d = db()->prepare('DELETE FROM crm_leads WHERE id = ? AND workspace_id = ?'); $d->execute([(int)($args['lead_id'] ?? 0), (int)ws('id')]);
            return $d->rowCount() ? $text(['ok' => true]) : $err('Lead not found.');
        case 'delete_automation':
            if (!mcp_scope_allows($scopes, 'admin')) return $err('Deleting needs an admin token.'); if (!function_exists('acr_all')) return $err('Not available.');
            if (!acr_delete((int)ws('id'), (string)($args['id'] ?? ''))) return $err('Rule not found.'); return $text(['ok' => true]);
        case 'get_form':
            if (!function_exists('frm_get')) return $err('Not available.'); $f = frm_get((int)ws('id'), (string)($args['form_id'] ?? '')); if (!$f) return $err('Form not found.');
            return $text(['form' => $f, 'link' => frm_url((int)ws('id'), $f['id']), 'responses' => frm_count((int)ws('id'), $f['id'])]);
        case 'save_form':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.'); if (!function_exists('frm_put')) return $err('Not available.');
            $wid = (int)ws('id'); $fid = (string)($args['form_id'] ?? ''); $f = $fid !== '' ? frm_get($wid, $fid) : ['owner' => mcp_actor_id()];
            if ($f === null) return $err('Form not found.');
            if ($fid !== '' && !mcp_form_editable($f)) return $err('Only the form owner or someone who manages leads can edit this form.');
            foreach (['title' => 200, 'desc' => 2000, 'thanks' => 500, 'close_at' => 10, 'color' => 7] as $k => $mx) if (array_key_exists($k, $args)) $f[$k] = mb_substr(trim((string)$args[$k]), 0, $mx);
            if (array_key_exists('on', $args)) $f['on'] = !empty($args['on']) ? 1 : 0; if (array_key_exists('limit', $args)) $f['limit'] = max(0, (int)$args['limit']);
            if (array_key_exists('questions', $args)) $f['q'] = (array)$args['questions'];
            if (trim((string)($f['title'] ?? '')) === '') return $err('title is required.');
            $f = frm_put($wid, $f); return $text(['ok' => true, 'form_id' => $f['id'], 'questions' => count($f['q']), 'link' => frm_url($wid, $f['id']), 'edit' => clean_url(base_url() . '/index.php?p=forms&id=') . rawurlencode($f['id'])]);
        case 'delete_form':
            if (!mcp_scope_allows($scopes, 'admin')) return $err('Deleting needs an admin token.'); $wid = (int)ws('id');
            if (!($f = frm_get($wid, (string)($args['form_id'] ?? '')))) return $err('Form not found.'); if (!mcp_form_editable($f)) return $err('Only the form owner or someone who manages leads can delete this form.'); frm_delete($wid, (string)$args['form_id']); return $text(['ok' => true]);
        case 'manage_design':
            $wid = (int)ws('id'); $id = (int)($args['id'] ?? 0); $ac = (string)($args['action'] ?? '');
            $g = db()->prepare('SELECT * FROM designs WHERE id = ? AND workspace_id = ?'); $g->execute([$id, $wid]); $r = $g->fetch(); if (!$r) return $err('Design not found.');
            $link = function ($i) { return clean_url(base_url() . '/index.php?p=designer&open=') . (int)$i; };
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.');
            if ($ac !== 'duplicate' && !mcp_scope_allows($scopes, 'publish') && (int)$r['user_id'] !== mcp_actor_id()) return $err('You can only change your own designs.'); // نفس قاعدة الصفحة
            if ($ac === 'delete') { if (!mcp_scope_allows($scopes, 'admin')) return $err('Deleting needs an admin token.'); db()->prepare('DELETE FROM designs WHERE id = ? AND workspace_id = ?')->execute([$id, $wid]); log_activity('designer.delete', (string)$r['name']); return $text(['ok' => true]); }
            if ($ac === 'rename') { $nm = mb_substr(trim((string)($args['name'] ?? '')), 0, 120); if ($nm === '') return $err('name required'); db()->prepare('UPDATE designs SET name = ? WHERE id = ? AND workspace_id = ?')->execute([$nm, $id, $wid]); log_activity('designer.rename', $nm); return $text(['ok' => true, 'open' => $link($id)]); }
            if ($ac === 'duplicate') { db()->prepare('INSERT INTO designs (workspace_id, user_id, name, w, h, pages, data, thumb) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$wid, mcp_actor_id() ?: null, mb_substr($r['name'], 0, 120 - mb_strlen(' - ' . t('نسخة'))) . ' - ' . t('نسخة'), $r['w'], $r['h'], $r['pages'], $r['data'], $r['thumb']]);
                $n = (int)db()->lastInsertId(); log_activity('designer.duplicate', (string)$r['name']); return $text(['ok' => true, 'id' => $n, 'open' => $link($n)]); }
            return $err('action must be rename, duplicate or delete.');
        case 'get_settings':
            $w = current_workspace(); $off = json_decode((string)($w['disabled_modules'] ?? '[]'), true) ?: [];
            $mods = []; foreach (module_catalog() as $k => $l) $mods[] = ['key' => $k, 'label' => $l, 'on' => !in_array($k, $off, true)];
            return $text(['name' => $w['name'], 'country' => (string)setting('country_' . $w['id'], ''), 'timezone' => $w['timezone'], 'language' => (string)setting('ws_lang_' . $w['id'], '') ?: null, 'modules' => $mods]);
        case 'update_settings':
            // المساعد الداخلي (tokenId = 0) يعمل بصلاحيات المستخدم نفسه: من يعدّل الإعدادات من صفحتها يعدّلها منه. الربط الخارجي يحتاج رمز admin
            if (!mcp_scope_allows($scopes, 'admin') && !($tokenId === 0 && is_array($GLOBALS['__mcp_actor'] ?? null) && in_array('settings.manage', $GLOBALS['__mcp_actor'], true))) return $err('Changing settings needs an admin token.');
            $cat = array_keys(module_catalog()); $en = array_map('strval', (array)($args['enable'] ?? [])); $di = array_map('strval', (array)($args['disable'] ?? []));
            if ($bad = array_diff(array_merge($en, $di), $cat)) return $err('Unknown section key: ' . mb_substr(implode(', ', $bad), 0, 120) . '. Use keys from get_settings.');
            $nm = trim(preg_replace('/\s+/u', ' ', (string)($args['name'] ?? ''))); $tz = (string)($args['timezone'] ?? ''); $cc = strtoupper(trim((string)($args['country'] ?? ''))); $lg = strtolower(trim((string)($args['language'] ?? '')));
            if ($nm !== '' && preg_replace('/[\p{Cf}\p{Cc}\p{Z}\s]+/u', '', $nm) === '') return $err('The company name has no visible characters.');
            if (mb_strlen($nm) > 120) return $err('The company name is longer than 120 characters.');
            if ($tz !== '' && !in_array($tz, timezone_identifiers_list(), true)) return $err('Unknown timezone: use an IANA name such as Asia/Riyadh.');
            if ($cc !== '' && $cc !== 'NONE' && !isset(countries()[$cc])) return $err('Unknown country code: use a two-letter code such as SA, or "none" to clear it.');
            if ($lg !== '' && !in_array($lg, ['ar', 'en'], true)) return $err('language must be ar or en.');
            $sr = ws_settings_apply((int)ws('id'), function (array $st) use ($nm, $tz, $cc, $lg, $en, $di) {
                if ($nm !== '') $st['name'] = $nm;
                if ($tz !== '') $st['timezone'] = $tz;
                if ($cc !== '') $st['country'] = $cc === 'NONE' ? '' : $cc;
                if ($lg !== '') $st['lang'] = $lg;
                $st['off'] = array_values(array_unique(array_merge(array_diff($st['off'], $en), $di)));
                return $st;
            }, null, 'assistant');
            if (!$sr['ok']) return $err('Could not save the settings. Nothing was changed.');
            $res = ['ok' => true, 'changed' => $sr['chg'], 'disabled_modules' => $sr['state']['off']];
            if ($nm !== '' && !empty($sr['chg'])) foreach (user_workspaces() as $ow) if ((int)$ow['id'] !== (int)ws('id') && mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string)$ow['name']))) === mb_strtolower($nm)) { $res['warning'] = 'This user has another company with the same name; tell them.'; break; }
            return $text($res);
        case 'list_competitors':
            if (!function_exists('cmp_table')) return $err('Not available.');
            $tb = cmp_table(); $cols = array_map(function ($c) { return ['id' => $c['id'], 'name' => $c['name'], 'you' => (bool)$c['self'], 'days_since_activity' => $c['last'] ?? null, 'cheaper_in' => $c['cheaper'] ?? null]; }, $tb['cols']);
            $rows = array_map(function ($r) { return ['metric' => $r['label'], 'values' => array_map(function ($x) { return $x['v']; }, $r['cells'] ?? $r['vals'] ?? [])]; }, $tb['rows'] ?? []);
            $st = db()->prepare('SELECT c.name, e.kind, e.title, LEFT(e.detail, 200) detail, e.created_at FROM competitor_events e JOIN competitors c ON c.id = e.competitor_id WHERE e.workspace_id = ? AND e.kind <> "first" ORDER BY e.id DESC LIMIT ' . max(1, min(50, (int)($args['changes'] ?? 15))));
            try { $st->execute([(int)ws('id')]); $ev = $st->fetchAll(); } catch (Throwable $ex) { $ev = []; }
            return $text(['competitors' => $cols, 'comparison' => $rows, 'recent_changes' => $ev]);
        case 'list_target_companies':
            $q = trim((string)($args['q'] ?? '')); $n = max(1, min(100, (int)($args['limit'] ?? 30)));
            $sql = 'SELECT id, name, domain, industry, employees, city, country FROM crm_companies WHERE workspace_id = ?' . ($q !== '' ? ' AND (name LIKE ? OR industry LIKE ? OR domain LIKE ?)' : '') . ' ORDER BY id DESC LIMIT ' . $n;
            $st = db()->prepare($sql); $st->execute($q !== '' ? [(int)ws('id'), "%$q%", "%$q%", "%$q%"] : [(int)ws('id')]);
            return $text($st->fetchAll());
        case 'list_forms':
            if (!function_exists('frm_all')) return $err('Not available.');
            $wid = (int)ws('id'); $out = []; $fc = frm_counts($wid);
            foreach (frm_all($wid) as $f) $out[] = ['id' => (string)$f['id'], 'title' => (string)($f['title'] ?? $f['name'] ?? ''), 'link' => frm_url($wid, (string)$f['id']), 'active' => !empty($f['on']), 'questions' => count((array)($f['q'] ?? [])), 'responses' => (int)($fc[(string)$f['id']] ?? 0)];
            return $text($out);
        case 'list_form_responses':
            if (!function_exists('frm_responses')) return $err('Not available.');
            $wid = (int)ws('id'); $f = frm_get($wid, (string)($args['form_id'] ?? '')); if (!$f) return $err('Form not found.');
            if (!mcp_form_editable($f)) return $err(t('هذا النموذج لزميل آخر. يمكنك فتح رابطه أو نسخه.'));
            return $text(['form' => (string)($f['title'] ?? ''), 'responses' => array_slice(frm_responses($wid, (string)$f['id'], max(1, min(200, (int)($args['limit'] ?? 50)))), 0, 200)]);
        case 'sales_report':
            if (!function_exists('crm_team_report')) return $err('Not available.');
            $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($args['from'] ?? '')) ? $args['from'] : date('Y-m-01');
            $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($args['to'] ?? '')) ? $args['to'] : date('Y-m-d');
            $rows = array_values(array_map(function ($r) { unset($r['resp']); return $r; }, crm_team_report($from, $to))); $lu = mcp_lead_uid(); if ($lu) $rows = array_values(array_filter($rows, fn($r) => (int)$r['id'] === $lu)); // العضو يرى أرقامه فقط، كصفحة التقارير
            $st = db()->prepare("SELECT COALESCE(NULLIF(source, ''), 'manual') src, COUNT(*) n, SUM(stage = 'won') won FROM crm_leads WHERE workspace_id = ? AND created_at BETWEEN ? AND ?" . ($lu ? ' AND owner_id = ' . $lu : '') . " GROUP BY src ORDER BY n DESC");
            $st->execute([(int)ws('id'), $from . ' 00:00:00', $to . ' 23:59:59']);
            return $text(['from' => $from, 'to' => $to, 'team' => $rows, 'by_source' => $st->fetchAll()]);
        case 'goals_status':
            if (!function_exists('rp_goals')) return $err('Not available.');
            $m = preg_match('/^\d{4}-\d{2}$/', (string)($args['month'] ?? '')) ? $args['month'] : date('Y-m');
            $g = array_intersect_key(rp_goals((int)ws('id'), $m), rp_goal_metrics_mine()); $act = []; // أهداف العملاء لمدير العملاء، كما في صفحة الأهداف
            try { $act = function_exists('rp_month_actuals') ? (rp_month_actuals((int)ws('id'), $m)['values'] ?? []) : []; } catch (Throwable $ex) {}
            $out = []; foreach ($g as $k => $r) $out[] = ['metric' => $k, 'target' => (float)$r['target'], 'actual_so_far' => $act[$k] ?? $r['achieved'], 'progress_pct' => ((float)$r['target'] > 0 && isset($act[$k])) ? round($act[$k] / (float)$r['target'] * 100) : null];
            return $text(['month' => $m, 'goals' => $out, 'note' => $out ? null : 'No goals set for this month.']);
        case 'set_goal':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.');
            $m = (string)($args['month'] ?? '') ?: date('Y-m'); if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) return $err('month must be YYYY-MM.');
            if (!is_numeric($args['target'] ?? null) || (float)$args['target'] < 0) return $err('target must be a number, 0 or more. 0 removes the goal.');
            $metric = preg_replace('/[^a-z_]/', '', strtolower((string)($args['metric'] ?? ''))); $tg = (float)($args['target'] ?? 0);
            if ($metric === 'leads') $metric = 'leads_new'; if (!isset(rp_goal_metrics_mine()[$metric])) return $err('Unknown metric. Use one of: ' . implode(', ', array_keys(rp_goal_metrics_mine())));
            db()->prepare("DELETE FROM report_goals WHERE workspace_id = ? AND month = ? AND metric = ?")->execute([(int)ws('id'), $m, $metric]);
            if ($tg > 0) db()->prepare("INSERT INTO report_goals (workspace_id, month, metric, target, updated_at) VALUES (?, ?, ?, ?, NOW())")->execute([(int)ws('id'), $m, $metric, $tg]);
            return $text(['ok' => true, 'month' => $m, 'metric' => $metric, 'target' => $tg]);
        case 'list_automations':
            if (!function_exists('acr_all')) return $err('Not available.');
            return $text(array_map(function ($r) { $i = acr_as_item($r); return ['id' => $i['id'], 'name' => $i['name'], 'trigger' => $i['trigger'], 'enabled' => $i['isActive'], 'keywords' => $i['keywords'], 'match' => $i['matchMode'], 'mode' => $i['ai'] ? 'ai' : 'fixed', 'platform' => $i['platform'], 'account_id' => $i['accountId'], 'reply' => $i['commentReply'], 'dm' => $i['dmMessage'], 'dm_mode' => $i['trigger'] === 'dm' ? '' : (string)($r['dmode'] ?? 'none'), 'stats' => $i['stats']]; }, acr_all((int)ws('id'))));
        case 'toggle_automation':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.');
            if (!function_exists('acr_all')) return $err('Not available.');
            if (!acr_set_on((int)ws('id'), (string)($args['id'] ?? ''), !empty($args['enabled']))) return $err('Rule not found.');
            return $text(['ok' => true]);
        case 'list_integrations':
            $st = db()->prepare("SELECT provider, label, settings, checked_at, created_at FROM connectors WHERE workspace_id = ?"); $st->execute([(int)ws('id')]);
            return $text(array_map(function ($c) { $s2 = json_decode((string)$c['settings'], true) ?: []; return ['service' => $c['provider'], 'name' => $c['label'], 'enabled' => empty($s2['disabled']), 'last_checked' => $c['checked_at'], 'since' => $c['created_at']]; }, $st->fetchAll()));
        case 'list_team':
            $st = db()->prepare("SELECT u.name, u.email, wu.role, wu.status FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ?"); $st->execute([(int)ws('id')]); $tm = $st->fetchAll();
            if (!mcp_scope_allows($scopes, 'admin')) foreach ($tm as &$tr) unset($tr['email']); // البريد لرمز الإدارة فقط؛ الصفحة نفسها تشترط team.manage
            unset($tr);
            return $text($tm);
        case 'list_designs':
            $st = db()->prepare("SELECT id, name, w, h, pages, updated_at FROM designs WHERE workspace_id = ? ORDER BY updated_at DESC, id DESC LIMIT " . max(1, min(100, (int)($args['limit'] ?? 30)))); $st->execute([(int)ws('id')]);
            return $text(array_map(function ($r) { return $r + ['open' => clean_url(base_url() . '/index.php?p=designer&open=') . (int)$r['id']]; }, $st->fetchAll(PDO::FETCH_ASSOC)));
        case 'list_site_pages':
            $b = base_url() . '/index.php?p=';
            $pg = ['waiting' => 'Messages and comments waiting for a reply, longest first (list_waiting_replies)', 'dashboard' => 'Home: today\'s team activity, KPIs (workspace_overview)', 'crm_brief' => 'Daily brief (daily_brief)', 'market_index' => 'Market indicators centre: open tenders, announced contract value, growth, countries, sectors, buyers, winners, ready reports (market_index)', 'tenders' => 'Government tenders (list_tenders, tender_details, tender_bidders, mark_tender)', 'tender_awards' => 'Contract awards (list_tender_awards)', 'competitors' => 'Competitors (list_competitors, add_competitor, remove_competitor)', 'vendors' => 'Vendors (list_vendors, save_vendor, save_vendor_contact, delete_vendor)', 'crm' => 'Target companies (list_target_companies)', 'prospects' => 'Customers / leads (crm_list_leads, crm_get_lead, crm_add_lead, crm_move_stage, crm_log_activity)', 'crm_capture' => 'Lead sources & settings (crm_pipeline)', 'forms' => 'Forms (list_forms, list_form_responses)', 'crm_reports' => 'Sales reports (sales_report)', 'content_plan' => 'Content creation (list_content_plans, create_content_plan, generate_plan_media)', 'content_bank' => 'Content bank (list_content_bank, publish_content_bank_item, schedule_content_bank)', 'designer' => 'Designer (list_designs)', 'compose' => 'New post (schedule_post)', 'posts' => 'Posts & calendar (list_posts, delete_post)', 'ad_builder' => 'Ad campaigns (list_ad_campaigns, create_ad_campaign, launch_ad_campaign, ad_performance)', 'inbox' => 'Messages (list_conversations, read_conversation, reply_message)', 'comments' => 'Comments (list_comments, reply_comment)', 'automations' => 'Auto replies (list_automations, toggle_automation)', 'analytics' => 'Analytics (analytics_summary, best_posting_times)', 'goals' => 'Goals (goals_status, set_goal)', 'knowledge' => 'Knowledge base (get_knowledge, update_company_info, add_knowledge_note, get_company_brief)', 'media' => 'Media library (list_media, get_media)', 'accounts' => 'Social accounts (list_social_accounts)', 'connectors' => 'Integrations (list_integrations)', 'settings' => 'Company settings & team (list_team)'];
            $offPg = function_exists('disabled_pages') ? disabled_pages() : [];
            $out = []; foreach ($pg as $k => $d) { if (in_array($k, $offPg, true)) continue; $out[] = ['page' => $k, 'url' => clean_url($b . $k), 'what' => $d]; } return $text($out);
        case 'analytics_summary':
            if (!function_exists('rp_build')) return $err('Analytics not available.');
            $wid = (int)ws('id'); $tz = rp_tz($wid);
            $kind = in_array($args['period'] ?? '', ['this_month', 'this_week', 'last_week', 'last_month', 'custom'], true) ? (string)$args['period'] : 'last_week';
            $per = rp_period($kind, $tz, (string)($args['from'] ?? ''), (string)($args['to'] ?? ''));
            try { $R = rp_build($wid, $per, ''); } catch (Throwable $ex) { return $err($ex->getMessage()); }
            if (!empty($R['cur']['errors']['all'])) return $err('No publishing provider connected.');
            $ct = $R['cur']['totals']; $pt = $R['prev']['totals'];
            $chg = function ($c, $p) { if ($p <= 0) return $c > 0 ? 'new' : '0%'; return round(($c - $p) / $p * 100) . '%'; };
            $top = [];
            foreach (array_slice($R['cur']['top'] ?? [], 0, 5) as $pst) { $an = (array)($pst['analytics'] ?? []); $top[] = ['text' => mb_substr(preg_replace('/\s+/u', ' ', (string)($pst['content'] ?? '')), 0, 90), 'platform' => (string)($pst['platform'] ?? ''), 'impressions' => (int)($an['impressions'] ?? 0), 'engagement' => round(an_engagement($an))]; }
            $sugg = [];
            if (($ct['impressions'] ?? 0) < ($pt['impressions'] ?? 0) * 0.9) $sugg[] = 'انخفض الوصول عن الفترة السابقة (' . $chg($ct['impressions'], $pt['impressions']) . ') - جرّب أوقات نشر مختلفة ومحتوى بصري أقوى.';
            if (($ct['rate'] ?? 0) < 1) $sugg[] = 'معدل التفاعل منخفض (' . number_format((float)($ct['rate'] ?? 0), 2) . '%) - ركّز على سطر أول جاذب ودعوة واضحة للتفاعل.';
            if ((int)($ct['postCount'] ?? 0) < 8) $sugg[] = 'عدد المنشورات قليل (' . (int)($ct['postCount'] ?? 0) . ') - زِد وتيرة النشر وحافظ على انتظامها.';
            if (($R['cur']['fol']['gain'] ?? 0) <= 0) $sugg[] = 'لا يزيد عدد المتابعين. جرّب محتوى قابلًا للمشاركة وتعاونات.';
            if (!$sugg) $sugg[] = 'الأداء مستقر - واصل نفس الإيقاع وراقب أفضل المنشورات وكرّر نمطها.';
            return $text([
                'period' => ['from' => $per['from'], 'to' => $per['to']],
                'impressions' => (int)($ct['impressions'] ?? 0), 'impressions_change' => $chg($ct['impressions'], $pt['impressions']),
                'reach' => (int)($ct['reach'] ?? 0), 'reach_change' => $chg($ct['reach'], $pt['reach']),
                'engagement' => round(($ct['engagement'] ?? 0)), 'engagement_rate' => round((float)($ct['rate'] ?? 0), 2),
                'followers_gained' => round(($R['cur']['fol']['gain'] ?? 0)), 'posts_published' => (int)($ct['postCount'] ?? 0),
                'messages' => ['received' => (int)($R['cur']['inbox']['received'] ?? 0), 'sent' => (int)($R['cur']['inbox']['sent'] ?? 0)],
                'top_posts' => $top, 'suggestions' => $sugg,
            ]);

        case 'list_ad_audiences':
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            try { return $text(aud_tool_list($z, mb_substr(trim((string)($args['query'] ?? '')), 0, 100))); } catch (ZernioException $ex) { return $err(ads_err($ex)); }

        case 'ad_performance':
            if (!function_exists('ads_campaigns')) return $err('Ads module not available.');
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            $days = (string)($args['days'] ?? '7'); if (!in_array($days, ['7', '30', '90'], true)) return $err('days must be 7, 30 or 90.');
            [$f, $t] = ads_date_range($days);
            try { $camps = ads_campaigns($z, ['fromDate' => $f, 'toDate' => $t, 'limit' => 100])['campaigns'] ?? []; }
            catch (Throwable $ex) { return $err($ex->getMessage()); }
            if (($al = ads_allowed_ids($z)) !== null) $camps = array_values(array_filter($camps, function ($c) use ($al) { return in_array((string)($c['platformAdAccountId'] ?? ''), $al, true); })); // حسابات العضو وحدها
            if (!$camps) return $text(['window_days' => (int)$days, 'campaigns' => [], 'note' => t('لا حملات في هذه الفترة.')]);
            $rows = []; $tot = []; $tI = 0; $tC = 0;
            foreach ($camps as $c) { $m = (array)($c['metrics'] ?? []); $cur = (string)($c['currency'] ?? ''); $res = ads_results($m);
                $rows[] = ['name' => (string)($c['campaignName'] ?? ''), 'platform' => (string)($c['platform'] ?? ''), 'state' => (string)($c['status'] ?? ''), 'currency' => $cur,
                    'spend' => round((float)($m['spend'] ?? 0), 2), 'impressions' => (int)($m['impressions'] ?? 0), 'clicks' => (int)($m['clicks'] ?? 0), 'ctr' => round((float)($m['ctr'] ?? 0), 2), 'results' => round($res, 1)];
                $tot[$cur]['spend'] = ($tot[$cur]['spend'] ?? 0) + (float)($m['spend'] ?? 0); $tot[$cur]['results'] = ($tot[$cur]['results'] ?? 0) + $res;
                $tI += (int)($m['impressions'] ?? 0); $tC += (int)($m['clicks'] ?? 0); }
            $avgCtr = $tI ? $tC / $tI * 100 : 0; $issues = [];
            foreach ($camps as $c) { $m = (array)($c['metrics'] ?? []); $n = (string)($c['campaignName'] ?? ''); $st = (string)($c['status'] ?? '');
                if ($st === 'rejected') $issues[] = t('رفضت المنصة الحملة «%s». عدّلها ثم أعد إرسالها.', $n);
                elseif ((float)($m['spend'] ?? 0) > 0 && !ads_results($m)) $issues[] = t('صرفت الحملة «%s» دون نتائج. راجع الاستهداف والعرض.', $n);
                elseif ((int)($m['impressions'] ?? 0) >= 1000 && $avgCtr && (float)($m['ctr'] ?? 0) < $avgCtr * 0.6) $issues[] = t('نسبة النقر في الحملة «%s» ضعيفة: %s. جرّب تصميمًا أو افتتاحية جديدة.', $n, number_format((float)($m['ctr'] ?? 0), 2) . '%');
                elseif ($st === 'pending_review') $issues[] = t('الحملة «%s» ما زالت قيد المراجعة.', $n); }
            if (!$issues) $issues[] = t('لا ملاحظات على حملات هذه الفترة.');
            return $text(['window_days' => (int)$days, 'totals_by_currency' => $tot, 'avg_ctr' => round($avgCtr, 2), 'campaigns' => $rows, 'what_to_improve' => $issues]);

        case 'schedule_content_bank':
            if (!mcp_scope_allows($scopes, 'publish')) return $err('Scheduling needs a token with "publish" permission.');
            if (($ab = mcp_approval_block((int)$tokenId)) !== null) return $err($ab);
            if (!function_exists('cpl_items') || !function_exists('cpl_publish')) return $err('Content bank not available.');
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            $accs = array_values(array_filter(array_map('strval', (array)($args['account_ids'] ?? []))));
            if (!$accs) return $err('account_ids are required (from list_social_accounts).');
            $when = in_array($args['when'] ?? '', ['queue', 'schedule'], true) ? (string)$args['when'] : 'queue';
            $ready = cpl_items(0, ['approved']);
            $ids = array_values(array_map(function ($it) { return (int)$it['id']; }, $ready));
            $ids = array_slice($ids, 0, max(1, min(60, (int)($args['limit'] ?? 50))));
            if (!$ids) return $err(t('لا توجد منشورات جاهزة في مخزون المحتوى. أنشئ خطة محتوى واعتمد منشوراتها أولًا.'));
            $times = [];
            if ($when === 'schedule') {
                $perDay = max(1, min(6, (int)($args['per_day'] ?? 2)));
                $start = preg_match('/^\d{4}-\d\d-\d\d$/', (string)($args['start_date'] ?? '')) ? (string)$args['start_date'] : (new DateTime('+1 day', new DateTimeZone(site_timezone())))->format('Y-m-d');
                $slots = array_slice([10, 14, 18, 20, 12, 16], 0, $perDay); sort($slots); $day = 0; $k = 0;
                foreach ($ids as $_) { $h = $slots[$k % $perDay] ?? 10; $times[] = date('Y-m-d', strtotime($start . ' +' . $day . ' day')) . sprintf('T%02d:00:00', $h); $k++; if ($k % $perDay === 0) $day++; }
            }
            return mcp_do_publish($tokenId, 'bank_publish', 'Bulk schedule ' . count($ids) . ' bank item(s) → ' . count($accs) . ' acct(s), ' . $when, ['item_ids' => $ids, 'accounts' => $accs, 'when' => $when, 'times' => $times], $text, $err);

        case 'auto_launch_ad_campaign':
            if (!mcp_scope_allows($scopes, 'admin')) return $err('Launching ad campaigns (real spend) needs an "admin" token.');
            if (!function_exists('ab_get') || !function_exists('ab_main_budget')) return $err('Ad builder not available.');
            $cid = (int)($args['campaign_id'] ?? 0);
            $cap = (float)ads_amount($args['max_daily_budget'] ?? '');
            if (!$cid) return $err('campaign_id is required (from list_ad_campaigns).');
            if ($cap <= 0) return $err('max_daily_budget is required - ASK the user for the highest daily budget they allow before launching, then pass it here.');
            $build = ab_get((int)ws('id'), $cid);
            if (!$build) return $err('Ad campaign not found.');
            $d = (array)($build['data'] ?? []);
            $budget = ab_main_budget($d); $curr = (string)($d['currency'] ?? '');
            if ($budget <= 0) return $err(t('لا توجد ميزانية يومية محددة لهذه الحملة. حدّدها في المنصة أولًا.'));
            $cc = strtoupper(trim(is_string($args['currency'] ?? null) ? $args['currency'] : '')); // 100 ريال ليست 100 دولار
            if ($cc !== strtoupper($curr)) return $err('This campaign\'s budget is in ' . $curr . ' (' . $budget . ' per day). ASK the user for the highest daily budget in ' . $curr . ', then call again with max_daily_budget and currency=' . $curr . '.');
            if ($budget > $cap) return $text(t('لن تُطلق الحملة: ميزانيتها اليومية %s أكبر من الحد المسموح به %s. اطلب من المستخدم رفع الحد أو خفض ميزانية الحملة.', ads_money($budget, $curr), ads_money($cap, $curr)));
            return mcp_do_admin($tokenId, 'ad_launch', 'Auto-launch ad build #' . $cid . ' (budget ' . $budget . ' ≤ cap ' . $cap . ' ' . $curr . ')', ['campaign_id' => $cid, 'max_daily' => $cap], $text, $err);

        case 'create_ad_campaign':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Building ad campaigns needs a token with "write" permission.');
            if (!function_exists('ads_usable_accounts') || !function_exists('ab_default_data') || !function_exists('ai_chat')) return $err('Ad builder not available.');
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            $brief = trim((string)($args['brief'] ?? $args['goal'] ?? '')); if ($brief === '') return $err('brief is required: what to advertise and the objective. Ask the user for the service, budget, and markets if missing.');
            try { $targets = ads_usable_accounts($z, ads_connections($z)); } catch (Throwable $x) { $targets = []; }
            if (!$targets) return $err('لا يوجد حساب إعلانات مربوط. اربط حساب Meta أو LinkedIn من لوحة التحكم أولًا، ثم اطلب بناء الحملة.');
            $pref = strtolower((string)($args['platform'] ?? '')); $pick = $targets[0];
            if ($pref !== '') foreach ($targets as $tt) { if (strpos(strtolower((string)($tt['conn']['platform'] ?? '')), $pref) !== false) { $pick = $tt; break; } }
            $c = $pick['conn']; $a = $pick['acc'];
            $platform = ab_platform_of((string)($c['platform'] ?? ''));
            $data = ab_default_data($platform, (string)$c['_id'], (string)($a['id'] ?? ''), (string)($a['currency'] ?? ''), (string)($a['name'] ?? ''));
            $goalIn = (string)($args['goal_type'] ?? ''); $caps = ab_caps($platform);
            if (in_array($goalIn, $caps['goals'] ?? [], true)) $data['campaign']['goal'] = $goalIn;
            $data['campaign']['budget']['amount'] = preg_replace('/[^0-9.]/', '', (string)($args['budget'] ?? ''));
            $product = trim((string)($args['product'] ?? '')); $markets = trim((string)($args['markets'] ?? ''));
            $data['campaign']['name'] = mb_substr($product !== '' ? $product : $brief, 0, 60) ?: ('حملة ' . date('d/m'));
            $nSets = max(1, min(4, (int)($args['ad_sets'] ?? 2)));
            $brand = function_exists('ab_brand_visual') ? ab_brand_visual() : '';
            $cc = $data['adSets'][0]['targeting']['countries'][0] ?? 'EG';
            $sys = 'أنت ميديا باير وكوبي رايتر وآرت دايركتور محترف. أخرج خطة حملة كـ JSON فقط بالشكل: {"adSets":[{"name":"اسم المجموعة","targeting":{"countries":["' . $cc . '"],"ageMin":25,"ageMax":45,"gender":"all","interests":[{"name":"اهتمام"}]},"ads":[{"headline":"عنوان قوي","body":"نص إعلاني بيّاع","cta":"LEARN_MORE","format":"image","art":"وصف بصري دقيق للصورة"}]}]}. اكتب ' . $nSets . ' مجموعات باستهداف مختلف، وإعلانين لكل مجموعة. لا تكتب أي شيء خارج JSON.';
            $user = "الطلب: $brief\nالمنتج/الخدمة: $product\nالأسواق المطلوبة: $markets\nالميزانية اليومية: " . $data['campaign']['budget']['amount'] . ' ' . $data['currency'] . ($brand !== '' ? "\nهوية الشركة: $brand" : '');
            try { $r = ai_chat([['role' => 'system', 'content' => $sys . ' ' . (function_exists('ai_country_note') ? ai_country_note() : '')], ['role' => 'user', 'content' => $user]], 2400, 'ads_builder'); $j = ab_json((string)$r['text']); }
            catch (Throwable $x) { $j = null; }
            $sets = [];
            foreach ((array)($j['adSets'] ?? []) as $i => $asr) {
                $set = ab_default_adset($cc, $i + 1);
                $set['name'] = mb_substr((string)($asr['name'] ?? ('مجموعة ' . ($i + 1))), 0, 80);
                if (!empty($asr['targeting']) && is_array($asr['targeting'])) { $tg = array_merge($set['targeting'], $asr['targeting']); $set['targeting'] = array_merge($set['targeting'], ab_normalize_targeting($tg)); }
                $ads = [];
                foreach ((array)($asr['ads'] ?? []) as $adr) { $ad = ab_default_ad(); $ad['headline'] = mb_substr((string)($adr['headline'] ?? ''), 0, 200); $ad['body'] = mb_substr((string)($adr['body'] ?? ''), 0, 600); $ad['cta'] = (string)($adr['cta'] ?? 'LEARN_MORE'); $ad['format'] = in_array($adr['format'] ?? '', ['image', 'video', 'carousel'], true) ? $adr['format'] : 'image'; if (!empty($adr['art'])) $ad['art'] = ['prompt' => mb_substr((string)$adr['art'], 0, 500)]; $ads[] = $ad; }
                if ($ads) $set['ads'] = $ads;
                $sets[] = $set;
            }
            if ($sets) $data['adSets'] = $sets;
            try { $nid = ab_create((int)ws('id'), $data, $data['campaign']['name']); }
            catch (Throwable $x) { return $err($x->getMessage()); }
            log_activity('ads.builder_ai', 'mcp_create');
            return $text('أُنشئت مسودة الحملة (id ' . $nid . ') على ' . $platform . ' / ' . (string)($a['name'] ?? '') . ' بـ ' . count($sets ?: $data['adSets']) . ' مجموعة. راجعها في لوحة التحكم، وأنشئ الصور أو الفيديو إن أردت، ثم أطلقها بـ launch_ad_campaign (يحتاج صلاحية admin). إن أردت أسلوبًا بصريًا معيّنًا للصور، فاطلب من المستخدم صورة مرجعية.');

        // ===== CRM / المبيعات =====
        case 'crm_pipeline':
            if (!function_exists('crm_stages')) return $err('CRM not available.');
            $stages = crm_stages(); $cnt = [];
            try { $st = db()->prepare('SELECT stage, COUNT(*) n FROM crm_leads WHERE workspace_id = ?' . mcp_lead_sql() . ' GROUP BY stage'); $st->execute([(int)ws('id')]); foreach ($st->fetchAll() as $r) $cnt[(string)$r['stage']] = (int)$r['n']; } catch (Throwable $e) {}
            $out = []; foreach ($stages as $k => $label) $out[] = ['stage' => (string)$k, 'label' => (string)$label, 'count' => (int)($cnt[$k] ?? 0)];
            return $text($out);
        case 'crm_list_leads':
            if (!function_exists('crm_stages')) return $err('CRM not available.');
            $n = max(1, min(100, (int)($args['limit'] ?? 30)));
            $w = ['workspace_id = ?']; $a = [(int)ws('id')];
            if (!empty($args['stage']) && !isset(crm_stages()[(string)$args['stage']])) return $err('Unknown stage. Use one of: ' . implode(', ', array_keys(crm_stages())) . '.');
            if (!empty($args['stage'])) { $w[] = 'stage = ?'; $a[] = (string)$args['stage']; }
            if (!empty($args['q'])) { $w[] = '(name LIKE ? OR company LIKE ? OR title LIKE ? OR email LIKE ? OR phone LIKE ?)'; $qq = '%' . addcslashes((string)$args['q'], '%_\\') . '%'; array_push($a, $qq, $qq, $qq, $qq, $qq); }
            $st = db()->prepare('SELECT id, name, company, title, email, phone, stage, next_at, deal_value FROM crm_leads WHERE ' . implode(' AND ', $w) . mcp_lead_sql() . ' ORDER BY (next_at IS NULL), next_at, id DESC LIMIT ' . $n); $st->execute($a);
            return $text(array_map(function ($l) { return ['id' => (int)$l['id'], 'name' => (string)$l['name'], 'company' => (string)$l['company'], 'title' => (string)$l['title'], 'email' => (string)$l['email'], 'phone' => (string)$l['phone'], 'stage' => (string)$l['stage'], 'next_at' => (string)($l['next_at'] ?? ''), 'value' => $l['deal_value'] !== null ? (float)$l['deal_value'] : null]; }, $st->fetchAll()));
        case 'crm_get_lead':
            if (!function_exists('crm_lead')) return $err('CRM not available.');
            $l = mcp_lead((int)($args['lead_id'] ?? 0)); if (!$l) return $err('Lead not found.');
            $kinds = function_exists('crm_act_kinds') ? crm_act_kinds() : []; $acts = function_exists('crm_acts') ? array_slice(crm_acts((int)$l['id']), 0, 20) : [];
            $ao = array_map(function ($x) use ($kinds) { return ['kind' => (string)$x['kind'], 'label' => (string)($kinds[$x['kind']][1] ?? $x['kind']), 'body' => (string)($x['body'] ?? ''), 'at' => (string)($x['created_at'] ?? '')]; }, $acts);
            return $text(['id' => (int)$l['id'], 'name' => (string)($l['name'] ?? ''), 'company' => (string)($l['company'] ?? ''), 'title' => (string)($l['title'] ?? ''), 'email' => (string)($l['email'] ?? ''), 'phone' => (string)($l['phone'] ?? ''), 'stage' => (string)($l['stage'] ?? ''), 'country' => (string)($l['country'] ?? ''), 'value' => $l['deal_value'] !== null ? (float)$l['deal_value'] : null, 'next_at' => (string)($l['next_at'] ?? ''), 'next_note' => crm_note_tr((string)($l['next_note'] ?? '')), 'activities' => $ao]);
        case 'crm_add_lead':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Adding leads needs a token with "write" permission.');
            if (!function_exists('crm_lead_upsert')) return $err('CRM not available.');
            $company = trim((string)($args['company'] ?? '')); $email = trim((string)($args['email'] ?? '')); $phone = trim((string)($args['phone'] ?? ''));
            if ($company === '' && $email === '' && $phone === '') return $err('Provide at least a company, email, or phone.');
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) return $err('email is not valid.');
            if ($phone !== '' && crm_norm_phone($phone, (string)($args['country'] ?? '')) === '') return $err('phone is not valid. Use the international format, for example +9665XXXXXXXX.');
            $lu = mcp_lead_uid(); if ($lu === 2147483647) $lu = 0;
            try { $l = crm_lead_upsert(['company' => $company, 'title' => (string)($args['title'] ?? '')] + (trim((string)($args['name'] ?? '')) !== '' ? ['name' => mb_substr(trim((string)$args['name']), 0, 160)] : []) + [ 'email' => $email, 'phone' => $phone, 'country' => (string)($args['country'] ?? ''), 'linkedin' => (string)($args['linkedin'] ?? ''), 'owner_id' => $lu, 'respect_owner' => 1]); }
            catch (Throwable $ex) { return $err($ex->getMessage()); }
            if (!empty($l['locked'])) return $err('This contact is already registered to a colleague.');
            return $text(['id' => (int)($l['id'] ?? 0), 'merged' => !empty($l['merged']), 'company' => (string)($l['company'] ?? $company), 'stage' => (string)($l['stage'] ?? 'new')]);
        case 'crm_log_activity':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Logging activity needs a token with "write" permission.');
            if (!function_exists('crm_act_add') || !function_exists('crm_lead')) return $err('CRM not available.');
            $lid = (int)($args['lead_id'] ?? 0); if (!mcp_lead($lid)) return $err('Lead not found.');
            $kind = (string)($args['kind'] ?? 'note'); if (!isset(crm_act_kinds()[$kind]) || $kind === 'stage') $kind = 'note';
            $na = trim((string)($args['next_at'] ?? '')); if ($na !== '') { $na = mcp_time($na); $nd = DateTime::createFromFormat('Y-m-d\TH:i:s', $na); if (!$nd || $nd->format('Y-m-d\TH:i:s') !== $na) return $err('next_at is not valid, so nothing was saved. Use YYYY-MM-DDTHH:MM.'); }
            crm_act_add($lid, $kind, crm_typed((string)($args['body'] ?? '')));
            if ($na !== '') { try { db()->prepare('UPDATE crm_leads SET next_at = ? WHERE id = ? AND workspace_id = ?')->execute([str_replace('T', ' ', $na), $lid, (int)ws('id')]); } catch (Throwable $e) { return $text('Logged ' . $kind . ' on lead ' . $lid . ', but the follow-up time could not be saved.'); } }
            return $text('Logged ' . $kind . ' on lead ' . $lid . '.');
        case 'crm_move_stage':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Moving a lead needs a token with "write" permission.');
            if (!function_exists('crm_lead') || !function_exists('crm_stages')) return $err('CRM not available.');
            $lid = (int)($args['lead_id'] ?? 0); if (!mcp_lead($lid)) return $err('Lead not found.');
            $stage = (string)($args['stage'] ?? ''); $ml = crm_lead($lid); $ps = crm_stages_in((string)($ml['pipeline'] ?? 'sales')); if (!isset($ps[$stage])) return $err('This stage is not in the pipeline of this lead. Valid keys: ' . implode(', ', array_keys($ps)) . '.');
            $was = (string)(crm_lead($lid)['stage'] ?? ''); try { db()->prepare('UPDATE crm_leads SET stage = ? WHERE id = ? AND workspace_id = ?')->execute([$stage, $lid, (int)ws('id')]); if (function_exists('crm_act_stage') && $was !== $stage) crm_act_stage($lid, $was, $stage); }
            catch (Throwable $ex) { return $err($ex->getMessage()); }
            return $text('Lead ' . $lid . ' moved to "' . $ps[$stage] . '".');

        // ===== المنافسات (اعتماد) =====
        case 'list_tender_regions':
            return $text(function_exists('tnd_regions') ? tnd_regions(30) : []);
        case 'market_index':
            if (!function_exists('mi_summary')) return $err('Market indicators not available.');
            return $text(mi_summary(['co' => (string)($args['country'] ?? ''), 'sec' => (string)($args['sector'] ?? ''), 'per' => (string)($args['period'] ?? '30')]));
        case 'list_tenders':
            if (!function_exists('tnd_list')) return $err('Tenders not available.');
            $n = max(1, min(100, (int)($args['limit'] ?? 30))); $all = !empty($args['include_all']);
            $region = trim((string)($args['region'] ?? '')); $q = trim((string)($args['q'] ?? '')); $out = [];
            foreach (tnd_list($all, $region !== '' || $q !== '' ? 20000 : 500) as $t) {
                if ($region !== '' && (string)($t['region'] ?? '') !== $region) continue;
                if ($q !== '' && mb_stripos(((string)($t['name'] ?? '')) . ' ' . ((string)($t['agency'] ?? '')) . ' ' . ((string)($t['activity'] ?? '')), $q) === false) continue;
                $out[] = ['id' => (int)$t['id'], 'name' => (string)($t['name'] ?? ''), 'agency' => (string)($t['agency'] ?? ''), 'region' => (string)($t['region'] ?? ''), 'activity' => (string)($t['activity'] ?? ''), 'deadline' => (string)($t['deadline'] ?? ''), 'mark' => (string)($t['mark'] ?? '')];
                if (count($out) >= $n) break;
            }
            return $text($out);
        case 'tender_details':
            if (!function_exists('tnd_view')) return $err('Tenders not available.'); $tid = (int)($args['tender_id'] ?? 0);
            $st = db()->prepare('SELECT * FROM tenders WHERE id = ?'); $st->execute([$tid]); $t = $st->fetch(PDO::FETCH_ASSOC); if (!$t) return $err('Tender not found.');
            $v = tnd_view($tid); $g = []; foreach ($v['groups'] as $x) foreach ($x['r'] as $r) $g[$x['l']][$r[1]] = $r[2];
            if (!empty($v['bids']['co'])) $v['bids']['co'] = array_map(fn($c) => ['company' => $c['n'], 'winner' => (bool)$c['win'], 'offers' => array_map(fn($o) => array_filter(['amount' => $o['a'], 'awarded' => $o['aw'], 'technical' => $o['t'], 'status' => $o['s'], 'group' => $o['g']]), $c['o']), 'other_participations' => $c['h']['n'] ?? 0, 'other_wins' => $c['h']['w'] ?? 0], $v['bids']['co']);
            return $text(['id' => $tid, 'name' => $t['name'], 'agency' => $t['agency'], 'region' => $t['region'], 'country' => $t['country'], 'deadline_utc' => $t['deadline'], 'fit' => $v['fit'], 'completeness' => $v['quality'], 'details' => $g ?: $v['facts'], 'description' => implode("\n", array_column($v['story'], 1)), 'participants' => $v['bids'] ?? null, 'url' => tnd_url($t)]);
        case 'tender_bidders':
            if (!function_exists('tb_find')) return $err('Tenders not available.'); $n = max(1, min(50, (int)($args['limit'] ?? 15))); $q = trim((string)($args['company'] ?? ''));
            if ($q === '') { $rows = tnd_with_bids($n); return $text(array_map(fn($t) => ['id' => (int)$t['id'], 'name' => $t['name'], 'agency' => $t['agency'], 'closed_at' => $t['deadline'], 'companies' => (int)$t['bids_n'], 'awarded' => (int)$t['bids_st'] === 2], $rows)); }
            $out = []; foreach (array_slice(tb_find($q, 5), 0, 5) as $c) $out[] = ['company' => $c['company'], 'participations' => (int)$c['n'], 'wins' => (int)$c['w'], 'tenders' => array_map(fn($x) => ['id' => (int)$x['id'], 'name' => $x['name'], 'agency' => $x['agency'], 'closed_at' => $x['deadline'], 'bid' => $x['amount'] === null ? null : (float)$x['amount'], 'awarded' => $x['win'] ? (float)($x['awarded'] ?? $x['amount']) : null, 'currency' => $x['cur'], 'won' => (bool)$x['win']], tb_company($c['ckey'], $n))];
            return $out ? $text($out) : $err('No known participations for this company yet. Coverage grows every hour as official results are read.');
        case 'list_tender_awards':
            if (!function_exists('taw_list')) return $err('Tender awards not available.');
            $n = max(1, min(100, (int)($args['limit'] ?? 30)));
            return $text(array_map(function ($r) { return ['id' => (int)$r['id'], 'tender' => (string)($r['tender_name'] ?? ''), 'winner' => (string)($r['winner'] ?? ''), 'agency' => (string)($r['agency'] ?? ''), 'value_sar' => (float)($r['award_sar'] ?? 0), 'at' => (string)($r['published_at'] ?? '')]; }, taw_list((string)($args['q'] ?? ''), $n)));
        case 'mark_tender':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Marking a tender needs a token with "write" permission.');
            if (!function_exists('tnd_mark')) return $err('Tenders not available.');
            $tid = (int)($args['tender_id'] ?? 0); if (!$tid) return $err('tender_id is required.');
            $map = ['watch' => 'fav', 'studying' => 'study', 'preparing' => 'prep', 'won' => 'won', 'lost' => 'lost', 'applied' => 'applied', 'hidden' => 'hidden', 'none' => '']; $sIn = (string)($args['status'] ?? 'watch');
            if (!isset($map[$sIn])) return $err('status must be one of: ' . implode(', ', array_keys($map)) . '.');
            $tx = db()->prepare('SELECT 1 FROM tenders WHERE id = ?'); $tx->execute([$tid]); if (!$tx->fetchColumn()) return $err('Tender not found.');
            if (!empty($args['lead_id']) && !mcp_lead((int)$args['lead_id'])) return $err('Lead not found.');
            try { tnd_mark($tid, $map[$sIn], ($note = trim((string)($args['note'] ?? ''))) !== '' ? $note : null, !empty($args['lead_id']) ? (int)$args['lead_id'] : null); }
            catch (Throwable $ex) { return $err($ex->getMessage()); }
            return $text('Tender ' . $tid . ' marked: ' . $sIn . '.');
        case 'backfill_tender_regions':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Needs a write token.');
            if (!function_exists('tnd_region_refill')) return $err('Tenders not available.');
            if (setting('mcp_tnd_regions', '') === gmdate('Y-m-d')) return $err('Regions were already refreshed today. The data is shared, so it runs once a day.'); save_setting('mcp_tnd_regions', gmdate('Y-m-d'));
            $filled = 0; $scanned = 0; $reset = true;
            for ($i = 0; $i < 200; $i++) { $r = tnd_region_refill(2000, $reset); $reset = false; $filled += (int)$r['filled']; $scanned += (int)$r['scanned']; if (!empty($r['done'])) break; }
            return $text('Scanned ' . $scanned . ' tenders, filled region for ' . $filled . '.');

        // ===== الرسائل والتعليقات =====
        case 'list_conversations':
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            $n = max(1, min(50, (int)($args['limit'] ?? 20)));
            try { $cs = $z->conversations(array_filter(['limit' => $n, 'profileId' => zernio_profile(), 'status' => 'active'])); } catch (Throwable $ex) { return $err($ex->getMessage()); }
            $list = $cs['conversations'] ?? ($cs['data'] ?? (is_array($cs) ? $cs : []));
            $out = []; foreach ((array)$list as $c) { if (!is_array($c) || !acc_ok((string)($c['accountId'] ?? ''))) continue; $out[] = ['id' => (string)($c['id'] ?? ''), 'account_id' => (string)($c['accountId'] ?? ''), 'platform' => (string)($c['platform'] ?? ''), 'contact' => (string)($c['participantName'] ?? ($c['participantUsername'] ?? '')), 'last' => mb_substr((string)($c['lastMessage'] ?? ''), 0, 200), 'at' => (string)($c['lastMessageAt'] ?? ($c['updatedTime'] ?? '')), 'unread' => (int)($c['unreadCount'] ?? 0)]; if (count($out) >= $n) break; }
            return $text($out);
        case 'list_waiting_replies':
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            $r = wq_scan((int)ws('id'), $z, can('inbox.reply'), can('comments.reply'), 20); $o = [];
            foreach (array_slice($r['items'], 0, max(1, min(50, (int)($args['limit'] ?? 20)))) as $i) { parse_str((string)parse_url($i['url'], PHP_URL_QUERY), $q); $o[] = ['kind' => $i['k'], 'account_id' => $i['acc'], 'platform' => $i['pf'], 'name' => $i['who'], 'text' => $i['text'], 'waiting_since' => gmdate('c', $i['at'])] + ($i['k'] === 'dm' ? ['conversation_id' => substr($i['key'], 3)] : ['comment_id' => substr($i['key'], 3), 'post_id' => (string)($q['post'] ?? '')]); }
            return $text(['total' => count($r['items']), 'not_checked' => $r['more'] + $r['bad'], 'errors' => $r['errs'], 'items' => $o]);
        case 'read_conversation':
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            $cid = (string)($args['conversation_id'] ?? ''); $aid = (string)($args['account_id'] ?? ''); if ($cid === '' || $aid === '') return $err('conversation_id and account_id are required (from list_conversations).');
            try { if (!mcp_own($z, $aid, 'c', $cid)) return $err('Conversation not found in this company.'); $m = $z->messages($cid, $aid); } catch (Throwable $ex) { return $err($ex->getMessage()); }
            $out = []; foreach ((array)($m['messages'] ?? []) as $x) {
                if (!is_array($x)) continue; $fr = $x['from'] ?? null; $who = is_array($fr) ? (!empty($fr['isOwner']) ? 'us' : (string)($fr['name'] ?? 'them')) : (string)($fr ?? ''); if (($x['direction'] ?? '') === 'outgoing') $who = 'us';
                $mid = (string)($x['id'] ?? ($x['messageId'] ?? ''));
                $atts = []; $ix = 0; foreach ((array)($x['attachments'] ?? []) as $att) { $u = $att['url'] ?? ($att['payload']['url'] ?? null); $a = ['type' => (string)($att['type'] ?? 'file'), 'index' => $ix]; if ($mid !== '') $a['message_id'] = $mid; if ($u) $a['url'] = (string)$u; $atts[] = $a; $ix++; }
                $row = ['from' => $who, 'text' => mb_substr((string)($x['message'] ?? ($x['text'] ?? '')), 0, 500), 'at' => (string)($x['createdTime'] ?? ($x['createdAt'] ?? ''))];
                // صور/صوت/فيديو: نادِ read_attachment ومرّر معه conversation_id + account_id + message_id + index عشان يجيب رابط طازة (روابط IG/FB بتنتهي صلاحيتها)
                if ($atts) $row['attachments'] = $atts;
                $out[] = $row;
            }
            return $text(array_slice($out, -40));
        case 'read_attachment':
            $u = trim((string)($args['url'] ?? ''));
            // لو اتبعت المعرّفات: نجيب رابط طازة من v2 (الروابط المخزّنة بتنتهي صلاحيتها) - fail-soft
            $rcid = trim((string)($args['conversation_id'] ?? '')); $rmid = trim((string)($args['message_id'] ?? '')); $raid = trim((string)($args['account_id'] ?? ''));
            if ($rcid !== '' && $rmid !== '' && isset($args['index'])) {
                $zf = zernio_or_null($e);
                if ($zf) try { if (!mcp_own($zf, $raid, 'c', $rcid)) return $err('Conversation not found in this company.'); } catch (Throwable $ex) { return $err($ex->getMessage()); }
                if ($zf && method_exists($zf, 'refreshAttachment')) { try { $fr = $zf->refreshAttachment($rcid, $rmid, (int)$args['index'], $raid); if ($fr && !empty($fr['url'])) $u = (string)$fr['url']; } catch (Throwable $ex) { /* fail-soft: نكمل بالرابط المخزّن */ } }
            }
            if ($u === '') return $err('Provide either url, or conversation_id + account_id + message_id + index (from read_conversation).');
            if (!preg_match('~^https://([a-z0-9.-]+)/~i', $u, $hm)) return $err('Only https attachment urls are allowed.');
            $allowHost = function ($h) { $h = strtolower($h); foreach (['fbcdn.net', 'cdninstagram.com', 'fbsbx.com', 'whatsapp.net', 'akamaihd.net'] as $suf) { if ($h === $suf || substr($h, -strlen($suf) - 1) === '.' . $suf) return true; } return false; };
            if (!$allowHost($hm[1])) return $err('That host is not an allowed social-media CDN. Only message attachment urls from this inbox can be read.');
            // لو السيرفر معرفش يجيب البايتات (Meta بتحجب IP السيرفر)، نسلّم الرابط للمساعد يجيبه ويحلله بنفسه
            $handoff = function ($why) use ($u, $text) { return $text(['fetched' => false, 'url' => $u, 'reason' => $why, 'note' => 'The server could not fetch these bytes (Instagram/Facebook block server IPs and expire signed urls). If you can open image urls yourself, fetch this url directly to view and analyze the image. Audio/video is not transcribed here.']); };
            // نتبع إعادة التوجيه يدويًا ونتحقق من كل مضيف (الـ CDN بيعمل 302 لرابط موقّع) - حماية من SSRF
            $raw = false; $code = 0; $ctype = ''; $cur = $u;
            for ($hop = 0; $hop < 4; $hop++) {
                $ch = net_curl_init($cur); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => ['Referer: https://www.facebook.com/']]);
                $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE); $loc = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL); curl_close($ch);
                if ($code >= 300 && $code < 400 && $loc !== '') {
                    if (!preg_match('~^https://([a-z0-9.-]+)/~i', $loc, $lm) || !$allowHost($lm[1])) return $handoff('blocked at ' . (isset($lm[1]) ? $lm[1] : 'redirect'));
                    $cur = $loc; continue;
                }
                break;
            }
            if ($raw === false || $code >= 400 || $raw === '') return $handoff('http ' . ($code ?: 'network'));
            if (strlen($raw) > 15 * 1048576) return $text(['fetched' => false, 'url' => $u, 'reason' => 'too_large', 'size' => strlen($raw), 'note' => 'Attachment is ' . round(strlen($raw) / 1048576) . 'MB, too large to return inline. Fetch the url directly if you can.']);
            $mime = strtok($ctype, ';') ?: 'application/octet-stream';
            if (strpos($mime, 'image/') === 0) return ($img = mcp_image($raw, $mime)) ? ['content' => [$img]] : $text(['fetched' => false, 'url' => $u, 'reason' => 'unsupported_image', 'mime' => $mime, 'size' => strlen($raw)]);
            // صوت/فيديو/غيره: مش صورة - للصوت استخدم transcribe_audio
            return $text(['fetched' => true, 'kind' => (strpos($mime, 'audio/') === 0 ? 'audio' : (strpos($mime, 'video/') === 0 ? 'video' : 'file')), 'mime' => $mime, 'size' => strlen($raw), 'url' => $u, 'note' => 'Not an image. For audio use transcribe_audio. Video is not transcribed.']);
        case 'transcribe_audio':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Transcribing audio needs a token with "write" permission (it incurs AI cost).');
            if (!function_exists('ai_connection') || !function_exists('ai_base')) return $err('AI layer not available.');
            $conn = ai_connection(); if (!$conn) return $err('No AI provider is connected. Connect OpenAI or Google Gemini from the Integrations page to transcribe audio.');
            $prov = (string)($conn['provider'] ?? ''); $akey = (string)($conn['credentials']['api_key'] ?? '');
            if (!in_array($prov, ['openai', 'gemini', 'openrouter'], true)) return $err('Audio transcription needs OpenAI, Gemini or OpenRouter. This workspace uses ' . (function_exists('ai_provider_name') ? ai_provider_name($prov) : $prov) . '.');
            $wid = (int)ws('id');
            if (function_exists('ai_budget') && function_exists('ai_month_spend') && ai_budget($wid) > 0 && ai_month_spend($wid) >= ai_budget($wid)) return $err('This workspace reached its monthly AI spending limit. The owner can raise it on the Integrations page.');
            $u = trim((string)($args['url'] ?? ''));
            $rcid = trim((string)($args['conversation_id'] ?? '')); $rmid = trim((string)($args['message_id'] ?? '')); $raid = trim((string)($args['account_id'] ?? ''));
            if ($rcid !== '' && $rmid !== '' && isset($args['index'])) {
                $zf = zernio_or_null($e);
                if ($zf) try { if (!mcp_own($zf, $raid, 'c', $rcid)) return $err('Conversation not found in this company.'); } catch (Throwable $ex) { return $err($ex->getMessage()); }
                if ($zf && method_exists($zf, 'refreshAttachment')) { try { $fr = $zf->refreshAttachment($rcid, $rmid, (int)$args['index'], $raid); if ($fr && !empty($fr['url'])) $u = (string)$fr['url']; } catch (Throwable $ex) { } }
            }
            if ($u === '') return $err('Provide either url, or conversation_id + account_id + message_id + index (from read_conversation).');
            if (!preg_match('~^https://([a-z0-9.-]+)/~i', $u, $hm)) return $err('Only https attachment urls are allowed.');
            $allowHost = function ($h) { $h = strtolower($h); foreach (['fbcdn.net', 'cdninstagram.com', 'fbsbx.com', 'whatsapp.net', 'akamaihd.net'] as $suf) { if ($h === $suf || substr($h, -strlen($suf) - 1) === '.' . $suf) return true; } return false; };
            if (!$allowHost($hm[1])) return $err('That host is not an allowed social-media CDN.');
            // ننزّل الصوت server-side (نفس حائط IP بتاع Meta ممكن يمنعه) - لو مقدرش، نرجّع handoff صادق
            $raw = false; $code = 0; $ctype = ''; $cur = $u;
            for ($hop = 0; $hop < 4; $hop++) {
                $ch = net_curl_init($cur); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => ['Referer: https://www.facebook.com/']]);
                $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $ctype = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE); $loc = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL); curl_close($ch);
                if ($code >= 300 && $code < 400 && $loc !== '') { if (!preg_match('~^https://([a-z0-9.-]+)/~i', $loc, $lm) || !$allowHost($lm[1])) return $text(['transcribed' => false, 'url' => $u, 'reason' => 'blocked at ' . (isset($lm[1]) ? $lm[1] : 'redirect'), 'note' => 'The server could not download this audio (Instagram/Facebook block server IPs). Transcription needs the server to download the file, so it is not possible here.']); $cur = $loc; continue; }
                break;
            }
            if ($raw === false || $code >= 400 || $raw === '') return $text(['transcribed' => false, 'url' => $u, 'reason' => 'http ' . ($code ?: 'network'), 'note' => 'The server could not download this audio. Transcription needs the server to download the file.']);
            if (strlen($raw) > 24 * 1048576) return $err('Audio is larger than 24MB; cannot transcribe.');
            $amime = strtok($ctype, ';') ?: 'audio/mpeg'; if (strpos($amime, 'audio/') !== 0 && strpos($amime, 'video/') !== 0) $amime = 'audio/mpeg';
            $prompt = 'Transcribe this audio message verbatim. Keep the original language. Output only the transcript text, nothing else.';
            $txtOut = ''; $usedModel = '';
            try {
                if ($prov === 'openai') {
                    $usedModel = 'gpt-4o-mini-transcribe'; $ext = (explode('/', $amime)[1] ?? 'mp3'); if (strpos($ext, 'mp4') !== false) $ext = 'm4a';
                    $tmp = tempnam(sys_get_temp_dir(), 'mcpaud'); file_put_contents($tmp, $raw);
                    $ch = net_curl_init(ai_base('openai') . '/audio/transcriptions');
                    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 180,
                        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $akey],
                        CURLOPT_POSTFIELDS => ['model' => $usedModel, 'file' => new CURLFile($tmp, $amime, 'voice.' . $ext)]]);
                    $tr = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch); @unlink($tmp);
                    $td = json_decode((string)$tr, true) ?: [];
                    if ($st >= 400 || empty($td['text'])) return $err('Transcription failed: ' . (string)($td['error']['message'] ?? ('HTTP ' . $st)));
                    $txtOut = trim((string)$td['text']);
                } elseif ($prov === 'gemini') { // gemini: native generateContent مع صوت inline
                    $usedModel = (string)($conn['settings']['model'] ?? '') ?: 'gemini-2.5-flash';
                    $body = ['contents' => [['parts' => [['inline_data' => ['mime_type' => $amime, 'data' => base64_encode($raw)]], ['text' => $prompt]]]]];
                    $d = ai_req('gemini', 'POST', '/models/' . rawurlencode($usedModel) . ':generateContent', $akey, $body, 180);
                    foreach ((array)($d['candidates'][0]['content']['parts'] ?? []) as $p) { if (isset($p['text'])) $txtOut .= $p['text']; }
                    $txtOut = trim($txtOut);
                    if ($txtOut === '') return $err('Transcription returned empty from Gemini.');
                } else { // openrouter: موديل بيقبل صوت (Gemini عبر OpenRouter) بمفتاح الـ workspace نفسه
                    $usedModel = 'google/gemini-2.5-flash';
                    $fmt = (explode('/', $amime)[1] ?? 'mp3'); if (strpos($fmt, 'mpeg') !== false) $fmt = 'mp3'; if (strpos($fmt, 'mp4') !== false || $fmt === 'aac' || $fmt === 'x-m4a') $fmt = 'm4a';
                    $msgs = [['role' => 'user', 'content' => [['type' => 'text', 'text' => $prompt], ['type' => 'input_audio', 'input_audio' => ['data' => base64_encode($raw), 'format' => $fmt]]]]];
                    $d = ai_http('POST', '/chat/completions', $akey, ['model' => $usedModel, 'messages' => $msgs, 'max_tokens' => 4096, 'temperature' => 0], 180);
                    $txtOut = trim((string)($d['choices'][0]['message']['content'] ?? ''));
                    if ($txtOut === '') return $err('Transcription returned empty from OpenRouter (the model may not accept this audio format: ' . $amime . ').');
                }
            } catch (Throwable $ex) { return $err('Transcription failed: ' . $ex->getMessage()); }
            $mins = max(1, (int)ceil(strlen($raw) / (1024 * 24)));
            try { db()->prepare("INSERT INTO ai_usage (workspace_id, user_id, task, provider, model, cost) VALUES (?, ?, 'transcribe', ?, ?, ?)")->execute([$wid, (int)(current_user()['id'] ?? 0) ?: null, $prov, $usedModel, $mins * 0.003]); } catch (Throwable $ex) { }
            return $text(['transcribed' => true, 'text' => $txtOut]);
        case 'reply_message':
            if (!mcp_scope_allows($scopes, 'publish')) return $err('Replying to customers needs a token with "publish" permission.');
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            $cid = (string)($args['conversation_id'] ?? ''); $aid = (string)($args['account_id'] ?? ''); $txt = trim((string)($args['text'] ?? ''));
            if ($cid === '' || $aid === '' || $txt === '') return $err('conversation_id, account_id, and text are required.');
            try {
                if (!mcp_own($z, $aid, 'c', $cid)) return $err('Conversation not found in this company.');
                $rs = mo_send('mcp_dm:' . $cid . ':' . sha1($txt), function () use ($z, $cid, $aid, $txt) { Zernio::$idem = 'mcp-' . bin2hex(random_bytes(12)); $z->sendMessage($cid, $aid, $txt); }, 600, function (int $s) use ($z, $cid, $aid, $txt) { return mo_msg_twin($z, $cid, $aid, $txt, $s); });
                if ($rs === 'dup' || $rs === 'busy') return $text('This same reply was already sent a moment ago. It was not sent again.');
                if ($rs !== 'ok') return $err('We could not confirm delivery: it may already be sent. Read the thread before trying again.');
                if (function_exists('ai_human_mark')) ai_human_mark((int)ws('id'), 'c:' . $cid);
            } catch (Throwable $ex) { return $err($ex->getMessage()); }
            return $text('Reply sent.');
        case 'list_comments':
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            $n = max(1, min(50, (int)($args['limit'] ?? 20)));
            try { $r = $z->commentedPosts(['limit' => 8, 'profileId' => zernio_profile()]); } catch (Throwable $ex) { return $err($ex->getMessage()); }
            $out = []; $cps = array_values(array_filter((array)($r['data'] ?? []), function ($p) { return is_array($p) && (string)($p['id'] ?? '') !== '' && acc_ok((string)($p['accountId'] ?? '')); }));
            $z->prefetch(array_map(function ($p) { return ['/v1/inbox/comments/' . rawurlencode((string)$p['id']), ['accountId' => (string)$p['accountId'], 'limit' => 100]]; }, $cps));
            foreach ($cps as $p) {
                $pid = (string)($p['id'] ?? ''); $acc = (string)($p['accountId'] ?? '');
                try { $cmts = $z->comments($pid, $acc)['comments'] ?? []; } catch (Throwable $e2) { $cmts = []; }
                $walk = function ($list) use (&$walk, &$out, $pid, $acc, $p) { foreach ((array)$list as $c) { if (!is_array($c)) continue; $fr = $c['from'] ?? null; if (empty($c['from']['isOwner']) && trim((string)($c['message'] ?? '')) !== '') $out[] = ['comment_id' => (string)($c['id'] ?? ''), 'post_id' => $pid, 'account_id' => $acc, 'platform' => (string)($p['platform'] ?? ''), 'from' => is_array($fr) ? (string)($fr['name'] ?? '') : (string)($fr ?? ''), 'text' => mb_substr((string)($c['message'] ?? ''), 0, 300)]; $walk($c['replies'] ?? []); } };
                $walk($cmts);
                if (count($out) >= $n) break;
            }
            return $text(array_slice($out, 0, $n));
        case 'reply_comment':
            if (!mcp_scope_allows($scopes, 'publish')) return $err('Replying to comments needs a token with "publish" permission.');
            $z = zernio_or_null($e); if (!$z) return $err('No publishing provider connected.');
            $pid = (string)($args['post_id'] ?? ''); $aid = (string)($args['account_id'] ?? ''); $txt = trim((string)($args['text'] ?? '')); $cmid = (string)($args['comment_id'] ?? '');
            if ($pid === '' || $aid === '' || $txt === '') return $err('post_id, account_id, and text are required (from list_comments).');
            try {
                if (!mcp_own($z, $aid, 'p', $pid)) return $err('Post not found in this company. Use the ids from list_comments.');
                $rs = mo_send('mcp_cm:' . $pid . ':' . $cmid . ':' . sha1($txt), function () use ($z, $pid, $aid, $txt, $cmid) { Zernio::$idem = 'mcp-' . bin2hex(random_bytes(12)); $z->replyComment($pid, $aid, $txt, $cmid !== '' ? $cmid : null); }, 600, function (int $s) use ($z, $pid, $aid, $txt, $cmid) { if ($cmid === '') throw new RuntimeException('cannot verify'); return mo_reply_twin($z, $pid, $aid, $cmid, $txt, $s); });
                if ($rs === 'dup' || $rs === 'busy') return $text('This same reply was already posted a moment ago. It was not posted again.');
                if ($rs !== 'ok') return $err('We could not confirm delivery: it may already be sent. Read the thread before trying again.');
            } catch (Throwable $ex) { return $err($ex->getMessage()); }
            return $text('Comment reply posted.');

        // ===== قاعدة المعرفة =====
        case 'get_knowledge':
            if (!function_exists('kb_compile')) return $err('Knowledge base not available.');
            $k = trim((string)($args['query'] ?? ''));
            if (!empty($args['sections'])) {
                $ps = kbl_paths((int)ws('id'), $args['sections']);
                return $ps ? $text(kbl_read((int)ws('id'), $ps, $k)) : $err('None of these sections is filled. Sections that hold data:' . "\n" . kb_map((int)ws('id'), $k)['text']);
            }
            $nb = $GLOBALS['__kb_nobrief'] ?? null; if ($k !== '') $GLOBALS['__kb_nobrief'] = 1; // سؤال محدد: من الأقسام كلها، لا من الملخص
            try { $b = kb_compile((int)ws('id'), $k); } catch (Throwable $ex) { $b = ''; } finally { if ($nb === null) unset($GLOBALS['__kb_nobrief']); else $GLOBALS['__kb_nobrief'] = $nb; }
            return $text($b !== '' ? $b : 'Knowledge base is empty. Fill it in from the panel first.');
        case 'list_knowledge_sections':
            $b = (string)kb_map((int)ws('id'), mb_substr(trim((string)($args['query'] ?? '')), 0, 300))['text'];
            return $text($b !== '' ? $b . "\n\nRead any of them with get_knowledge, for example {\"sections\":[\"services\"]}." : 'Knowledge base is empty. Fill it in from the panel first.');
        case 'update_company_info':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Updating the knowledge base needs a token with "write" permission.');
            if (!function_exists('kb_get') || !function_exists('kb_update')) return $err('Knowledge base not available.');
            if (!empty($_SESSION['uid']) && function_exists('can') && function_exists('is_ws_owner') && !(is_ws_owner() || can('knowledge.manage'))) return $err('Editing the knowledge base needs the company owner or the settings permission.'); // نفس شرط صفحة قاعدة المعرفة لمستخدم المساعد الداخلي
            $wid = (int)ws('id'); $changed = [];
            $map = ['about' => ['company', 'about'], 'tagline' => ['company', 'tagline'], 'industry' => ['company', 'industry'], 'audience' => ['audience', 'who']];
            foreach ($map as $arg => [$sec, $fld]) { if (isset($args[$arg]) && trim((string)$args[$arg]) !== '') { $nv = mb_substr(trim((string)$args[$arg]), 0, in_array($arg, ['tagline', 'industry'], true) ? 500 : 4000); try { kb_update($wid, $sec, function (array $d) use ($fld, $nv) { $d[$fld] = $nv; return $d; }); } catch (Throwable $ex) { error_log('mcp kb: ' . $ex->getMessage()); return $err('Could not save the knowledge base. Try again.'); } log_activity('kb.save', $sec); $changed[] = $arg; /* الحقل وحده فوق أحدث نسخة، داخل قفل */ } }
            if (!$changed) return $err('Provide at least one of: about, tagline, industry, audience.');
            return $text('Updated: ' . implode(', ', $changed) . '.');
        case 'add_knowledge_note':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Adding knowledge needs a token with "write" permission.');
            if (!function_exists('kb_file_store')) return $err('Knowledge base not available.');
            if (!empty($_SESSION['uid']) && function_exists('can') && function_exists('is_ws_owner') && !(is_ws_owner() || can('knowledge.manage'))) return $err('Editing the knowledge base needs the company owner or the settings permission.'); // نفس شرط صفحة قاعدة المعرفة لمستخدم المساعد الداخلي
            $title = mb_substr(trim((string)($args['title'] ?? 'Note')), 0, 120) ?: 'Note'; $body = trim((string)($args['text'] ?? ''));
            if ($body === '') return $err('text is required.');
            if (mb_strlen($body) > 40000) return $err('The note is ' . mb_strlen($body) . ' characters. The limit is 40000: split it into several notes.');
            $kx = db()->prepare("SELECT 1 FROM kb_files WHERE workspace_id = ? AND method = 'note' AND name = ? AND content = ? LIMIT 1"); $kx->execute([(int)ws('id'), $title, $body]); if ($kx->fetchColumn()) return $text('The same note is already saved.');
            try { kb_file_store((int)ws('id'), $title, 'text/plain', strlen($body), 'note', mb_substr($body, 0, 40000)); } catch (Throwable $ex) { return $err($ex->getMessage()); }
            if (function_exists('log_activity')) log_activity('kb.file', $title);
            return $text('Knowledge note "' . $title . '" added.');

        // ===== طبقة الوكيل: مهمة من الطلب للإغلاق (خطوات + حالة + سجل) =====
        case 'create_task':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Creating agent tasks needs a token with "write" permission.');
            $goal = trim((string)($args['goal'] ?? '')); $steps = $args['steps'] ?? [];
            if ($goal === '' || !is_array($steps) || !$steps) return $err('goal and a non-empty steps[] are required. Each step = {action, args, note?}. action is any MCP tool name (list_* / crm_* / schedule_post / reply_message / ...).');
            $clean = []; foreach ($steps as $s) { if (is_array($s) && trim((string)($s['action'] ?? '')) !== '') $clean[] = $s; }
            if (!$clean) return $err('No valid steps. Each step needs "action" (an MCP tool name) and optional "args".');
            $auto = array_key_exists('autonomous', $args) ? (bool)$args['autonomous'] : true;
            $tid = agent_task_create((int)ws('id'), $goal, $clean, $tokenId ?: null, $auto);
            return $text(['task_id' => $tid, 'status' => 'open', 'steps' => count($clean), 'note' => 'Task created. Call run_task with this task_id to execute it to closure. Every step runs under this token\'s permission tier and is recorded for audit.']);
        case 'plan_task':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Planning agent tasks needs a token with "write" permission.');
            $goal = trim((string)($args['goal'] ?? '')); if ($goal === '') return $err('goal is required.');
            $plan = agent_plan($goal, trim((string)($args['context'] ?? '')));
            if (empty($plan['ok'])) return $err((string)($plan['error'] ?? 'Planner failed.') . (isset($plan['raw']) ? "\nraw: " . $plan['raw'] : ''));
            $steps = $plan['steps'];
            if (!$steps) return $text(['planned' => true, 'steps' => [], 'model' => $plan['model'], 'rejected' => $plan['rejected'] ?? [], 'note' => 'The planner produced no runnable steps for this goal with the available tools.']);
            $auto = array_key_exists('autonomous', $args) ? (bool)$args['autonomous'] : true;
            $tid = agent_task_create((int)ws('id'), $goal, $steps, $tokenId ?: null, $auto);
            $run = !empty($args['run']);
            if ($run) {
                $state = agent_task_run($tid, $scopes, $tokenId);
                return $text(['task_id' => $tid, 'planned_by' => $plan['model'], 'ran' => true, 'rejected' => $plan['rejected'] ?? [], 'state' => $state]);
            }
            return $text(['task_id' => $tid, 'planned_by' => $plan['model'], 'ran' => false, 'rejected' => $plan['rejected'] ?? [],
                'plan' => array_map(function ($s) { return ['action' => $s['action'], 'args' => $s['args'], 'note' => $s['note']]; }, $steps),
                'note' => 'Plan created as task ' . $tid . ' (not run). Review it, then call run_task with this task_id - or call plan_task again with run=true.']);
        case 'run_task':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Running agent tasks needs a token with "write" permission.');
            $tid = (int)($args['task_id'] ?? 0); if ($tid <= 0) return $err('task_id is required (from create_task / list_tasks).');
            $own = db()->prepare("SELECT workspace_id FROM agent_tasks WHERE id=?"); $own->execute([$tid]); $ow = $own->fetchColumn();
            if ($ow === false || (int)$ow !== (int)ws('id') || !mcp_task_ok($tid)) return $err('Task not found.');
            return $text(agent_task_run($tid, $scopes, $tokenId));
        case 'get_task':
            $tid = (int)($args['task_id'] ?? 0); if ($tid <= 0) return $err('task_id is required.');
            $own = db()->prepare("SELECT workspace_id FROM agent_tasks WHERE id=?"); $own->execute([$tid]); $ow = $own->fetchColumn();
            if ($ow === false || (int)$ow !== (int)ws('id') || !mcp_task_ok($tid)) return $err('Task not found.');
            return $text(agent_task_state($tid));
        case 'list_tasks':
            return $text(array_values(array_filter(agent_task_list((int)ws('id'), (int)($args['limit'] ?? 20)), fn($x) => mcp_task_ok((int)$x['task_id']))));
        case 'cancel_task':
            if (!mcp_scope_allows($scopes, 'write')) return $err('Canceling tasks needs a token with "write" permission.');
            $tid = (int)($args['task_id'] ?? 0); if ($tid <= 0) return $err('task_id is required.');
            return mcp_task_ok($tid) && agent_task_cancel($tid, (int)ws('id')) ? $text('Task canceled.') : $err('Task not found or already closed.');
    }
    return $err('Unknown tool: ' . $name);
}

/** كتالوج الأدوات المتاح للمخطّط (بدون أدوات إدارة المهام نفسها عشان ما يعملش recursion) */
function agent_tool_catalog(): string
{
    $skip = ['create_task', 'run_task', 'get_task', 'list_tasks', 'cancel_task', 'plan_task'];
    $lines = [];
    foreach (mcp_tools() as $tool) {
        $n = (string)($tool['name'] ?? ''); if ($n === '' || in_array($n, $skip, true) || !mcp_tool_usable($n)) continue;
        $props = $tool['inputSchema']['properties'] ?? null;
        $propArr = is_array($props) ? $props : ($props instanceof stdClass ? get_object_vars($props) : []);
        $req = (array)($tool['inputSchema']['required'] ?? []);
        $params = [];
        foreach ($propArr as $pk => $pv) {
            $label = (string)$pk . (in_array((string)$pk, $req, true) ? '*' : '');
            if (is_array($pv) && !empty($pv['enum']) && is_array($pv['enum'])) {
                $vals = array_filter(array_map('strval', $pv['enum']), function ($v) { return $v !== ''; });
                if ($vals) $label .= '=' . implode('|', $vals);
            }
            $params[] = $label;
        }
        $desc = mb_substr((string)($tool['description'] ?? ''), 0, 240);
        $pstr = $params ? (' | params: ' . implode(', ', $params)) : '';
        $lines[] = '- ' . $n . ': ' . $desc . $pstr;
    }
    return implode("\n", $lines);
}

/**
 * المخطّط الداخلي: ياخد هدفًا بالعربي/الإنجليزي ويطلّع خطة steps[] من أدوات MCP الحقيقية
 * باستخدام الـ AI connection بتاع الـ workspace. بيرجّع ['ok','steps','model','error','raw'].
 * ملاحظة صادقة: الخطة ثابتة (ما بتشوفش نتيجة كل خطوة قبل اللي بعدها)، فالخطوات اللي
 * محتاجة id من نتيجة خطوة قبلها بتتساب args ناقصة مع note - ده بيتحلّ في طبقة إعادة التخطيط.
 */
function agent_plan(string $goal, string $extra = ''): array
{
    if (!function_exists('ai_chat') || !function_exists('ai_connection')) return ['ok' => false, 'error' => 'AI layer not available.'];
    if (!ai_connection()) return ['ok' => false, 'error' => 'No AI provider is connected. Connect one from the Integrations page.'];
    $catalog = agent_tool_catalog();
    $sys = "You are the planning module of an autonomous marketing/CRM agent. "
        . "Turn the user's goal into an ordered plan of steps, each a call to ONE real tool from the catalog below. "
        . "Output ONLY a JSON object, no prose, no markdown fences: {\"steps\":[{\"action\":\"tool_name\",\"args\":{...},\"note\":\"why (short)\"}]}.\n"
        . "RULES:\n"
        . "1. Use ONLY tool names from the catalog. Never invent a tool. Params marked * are required.\n"
        . "2. Put read/list steps BEFORE any write/publish step that depends on them.\n"
        . "3. You are planning blind - you do NOT see a step's result before the next step. If a later step needs an id/value produced by an earlier step (e.g. a conversation_id from list_conversations, a lead_id, a comment_id), you CANNOT fill it. In that case add the read step, then the dependent step with args left empty and a note like \"fill <field> from the previous step\". Do not guess ids.\n"
        . "4. Prefer the smallest plan that achieves the goal. 1-8 steps.\n"
        . "5. publish/admin tools (schedule_post, reply_message, reply_comment, publish_content_bank_item, launch_ad_campaign, delete_post, delete_content_plan) take real, visible, often irreversible action - include them only if the goal clearly asks for it.\n"
        . "6. If the goal cannot be done with these tools, return {\"steps\":[]} and nothing else.\n\n"
        . "TOOL CATALOG:\n" . $catalog;
    $user = "GOAL:\n" . mb_substr($goal, 0, 1500) . ($extra !== '' ? ("\n\nCONTEXT:\n" . mb_substr($extra, 0, 1500)) : '');
    try {
        $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $user]], 1800, 'agent_plan');
    } catch (Throwable $ex) {
        return ['ok' => false, 'error' => 'Planner failed: ' . $ex->getMessage()];
    }
    $raw = trim((string)($r['text'] ?? ''));
    $j = agent_json_extract($raw);
    if (!is_array($j) || !isset($j['steps']) || !is_array($j['steps'])) {
        return ['ok' => false, 'error' => 'Planner did not return a valid plan.', 'raw' => mb_substr($raw, 0, 600), 'model' => (string)($r['model'] ?? '')];
    }
    $valid = array_values(array_filter(array_column(mcp_tools(), 'name'), 'mcp_tool_usable'));
    $steps = []; $bad = [];
    foreach ($j['steps'] as $s) {
        if (!is_array($s)) continue;
        $action = trim((string)($s['action'] ?? '')); if ($action === '') continue;
        if (!in_array($action, $valid, true)) { $bad[] = $action; continue; }
        $a = $s['args'] ?? []; if (!is_array($a)) $a = [];
        $steps[] = ['action' => $action, 'args' => $a, 'note' => mb_substr((string)($s['note'] ?? ''), 0, 400)];
    }
    return ['ok' => true, 'steps' => $steps, 'model' => (string)($r['model'] ?? ''), 'rejected' => $bad];
}

/** يستخرج أول كائن JSON من نص الموديل (بيشيل fences وأي كلام حواليه) */
function agent_json_extract(string $s): ?array
{
    $s = trim($s);
    $s = preg_replace('/^```(?:json)?\s*/i', '', $s);
    $s = preg_replace('/\s*```$/', '', $s);
    $d = json_decode($s, true);
    if (is_array($d)) return $d;
    $start = strpos($s, '{');
    if ($start === false) return null;
    // مطابقة أقواس متوازنة من أول { (مع احترام السلاسل النصية) عشان نتجاهل أي زيادة بعدها
    $depth = 0; $inStr = false; $esc = false; $n = strlen($s);
    for ($k = $start; $k < $n; $k++) {
        $ch = $s[$k];
        if ($inStr) {
            if ($esc) { $esc = false; }
            elseif ($ch === '\\') { $esc = true; }
            elseif ($ch === '"') { $inStr = false; }
            continue;
        }
        if ($ch === '"') { $inStr = true; }
        elseif ($ch === '{') { $depth++; }
        elseif ($ch === '}') { $depth--; if ($depth === 0) { $d = json_decode(substr($s, $start, $k - $start + 1), true); return is_array($d) ? $d : null; } }
    }
    return null;
}

/** يستخرج النص وحالة الخطأ من نتيجة mcp_call */
function mcp_result_text(array $res): array
{
    $isErr = !empty($res['isError']); $parts = [];
    foreach (($res['content'] ?? []) as $c) {
        if (($c['type'] ?? '') === 'text') $parts[] = (string)($c['text'] ?? '');
        elseif (($c['type'] ?? '') === 'image') $parts[] = '[image ' . ($c['mimeType'] ?? '') . ']';
    }
    return [implode("\n", $parts), $isErr];
}

/** ينشئ مهمة وكيل بخطواتها */
function agent_task_create(int $wid, string $goal, array $steps, ?int $tokenId = null, bool $autonomous = true): int
{
    $db = db();
    $db->prepare("INSERT INTO agent_tasks (workspace_id, token_id, goal, status, autonomous, context) VALUES (?,?,?,'open',?,?)")
        ->execute([$wid, $tokenId ?: null, mb_substr($goal, 0, 1000), $autonomous ? 1 : 0, json_encode(['uid' => mcp_actor_id()])]); // صاحب المهمة: نتائجها قد تحوي عملاءه
    $taskId = (int)$db->lastInsertId();
    $ins = $db->prepare("INSERT INTO agent_task_steps (task_id, seq, action, args, note, requires_approval) VALUES (?,?,?,?,?,?)");
    $seq = 1;
    foreach ($steps as $stp) {
        $action = trim((string)($stp['action'] ?? '')); if ($action === '') continue;
        $a = $stp['args'] ?? []; if (!is_array($a)) $a = [];
        $ins->execute([$taskId, $seq++, mb_substr($action, 0, 60), json_encode($a, JSON_UNESCAPED_UNICODE), mb_substr((string)($stp['note'] ?? ''), 0, 400), !empty($stp['requires_approval']) ? 1 : 0]);
    }
    if (function_exists('log_activity')) log_activity('agent.task.create', 'task ' . $taskId . ': ' . mb_substr($goal, 0, 200));
    return $taskId;
}

/** الحالة الكاملة لمهمة + خطواتها (سجل التدقيق) */
function agent_task_state(int $taskId): array
{
    $db = db();
    $t = $db->prepare("SELECT id, goal, status, autonomous, error, created_at, closed_at FROM agent_tasks WHERE id=?");
    $t->execute([$taskId]); $task = $t->fetch(PDO::FETCH_ASSOC);
    if (!$task) return ['error' => 'task not found'];
    $s = $db->prepare("SELECT seq, action, note, status, is_error, result, started_at, done_at FROM agent_task_steps WHERE task_id=? ORDER BY seq ASC");
    $s->execute([$taskId]); $steps = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $steps[] = ['seq' => (int)$r['seq'], 'action' => $r['action'], 'note' => $r['note'], 'status' => $r['status'],
            'is_error' => (int)$r['is_error'] === 1, 'result' => mb_substr((string)$r['result'], 0, 1500)];
    }
    return ['task_id' => (int)$task['id'], 'goal' => $task['goal'], 'status' => $task['status'],
        'autonomous' => (int)$task['autonomous'] === 1, 'error' => $task['error'], 'closed_at' => $task['closed_at'], 'steps' => $steps];
}

/** قائمة مهام الـ workspace */
function agent_task_list(int $wid, int $limit = 20): array
{
    $db = db();
    $s = $db->prepare("SELECT t.id, t.goal, t.status, t.created_at,
        (SELECT COUNT(*) FROM agent_task_steps st WHERE st.task_id=t.id) total,
        (SELECT COUNT(*) FROM agent_task_steps st WHERE st.task_id=t.id AND st.status='done') done
        FROM agent_tasks t WHERE t.workspace_id=? ORDER BY t.id DESC LIMIT ?");
    $s->bindValue(1, $wid, PDO::PARAM_INT); $s->bindValue(2, max(1, min(100, $limit)), PDO::PARAM_INT); $s->execute();
    $out = [];
    foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $r) $out[] = ['task_id' => (int)$r['id'], 'goal' => $r['goal'], 'status' => $r['status'], 'steps' => (int)$r['done'] . '/' . (int)$r['total'], 'created_at' => $r['created_at']];
    return $out;
}

/** إلغاء مهمة */
function agent_task_cancel(int $taskId, int $wid): bool
{
    $st = db()->prepare("UPDATE agent_tasks SET status='canceled', closed_at=NOW() WHERE id=? AND workspace_id=? AND status IN ('open','running','waiting')");
    $st->execute([$taskId, $wid]);
    return $st->rowCount() > 0;
}

/**
 * ينفّذ مهمة من الطلب للإغلاق: يمشي الخطوات بالترتيب، كل خطوة تنادي أداة MCP تحت
 * نفس بوابة الصلاحيات، يسجّل نتيجتها، يحرّك الحالة، ويقفل المهمة. يقف عند أول فشل.
 */
function agent_task_run(int $taskId, string $scopes, int $tokenId = 0): array
{
    $db = db();
    $t = $db->prepare("SELECT * FROM agent_tasks WHERE id=?"); $t->execute([$taskId]); $task = $t->fetch(PDO::FETCH_ASSOC);
    if (!$task) return ['error' => 'task not found'];
    if (in_array($task['status'], ['done', 'canceled'], true)) return agent_task_state($taskId);
    $wid = (int)$task['workspace_id'];
    return ai_as_workspace($wid, function () use ($db, $task, $taskId, $scopes, $tokenId) {
        if (!ps_lock('task:' . $taskId)) return agent_task_state($taskId) + ['note' => 'This task is already running.'];
        // أول خطوة غير مكتملة تحكم: المنتظرة لا تُتجاوز، والفاشلة تُعاد قبل ما بعدها
        $fs = $db->prepare("SELECT id, status, started_at FROM agent_task_steps WHERE task_id=? AND status <> 'done' ORDER BY seq LIMIT 1"); $fs->execute([$taskId]); $fs = $fs->fetch(PDO::FETCH_ASSOC);
        if ($fs && $fs['status'] === 'waiting') { $db->prepare("UPDATE agent_tasks SET status='waiting' WHERE id=?")->execute([$taskId]); return agent_task_state($taskId) + ['note' => 'A step is waiting for approval. Nothing after it runs.']; }
        if ($fs && $fs['status'] === 'running') { $db->prepare("UPDATE agent_task_steps SET status='failed', is_error=1, result='Stopped before it finished. It may have been carried out: check before running the task again.', done_at=NOW() WHERE id=?")->execute([$fs['id']]); $db->prepare("UPDATE agent_tasks SET status='failed', error='A step stopped before it finished', closed_at=NOW() WHERE id=?")->execute([$taskId]); return agent_task_state($taskId); }
        if ($fs && $fs['status'] === 'failed') $db->prepare("UPDATE agent_task_steps SET status='pending', is_error=0, result=NULL, done_at=NULL WHERE id=?")->execute([$fs['id']]);
        $db->prepare("UPDATE agent_tasks SET status='running', error=NULL, closed_at=NULL WHERE id=?")->execute([$taskId]);
        $autonomous = (int)$task['autonomous'] === 1;
        $q = $db->prepare("SELECT * FROM agent_task_steps WHERE task_id=? AND status IN ('pending','approved') ORDER BY seq ASC");
        $q->execute([$taskId]);
        $failed = null; $waiting = false; $ran = 0;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $st) {
            if (!$autonomous && (int)$st['requires_approval'] === 1 && $st['status'] !== 'approved') {
                $db->prepare("UPDATE agent_task_steps SET status='waiting' WHERE id=?")->execute([$st['id']]);
                $waiting = true; break;
            }
            $db->prepare("UPDATE agent_task_steps SET status='running', started_at=NOW() WHERE id=?")->execute([$st['id']]);
            $a = json_decode((string)$st['args'], true); if (!is_array($a)) $a = [];
            try { $res = mcp_call((string)$st['action'], $a, $scopes, $tokenId); [$txt, $isErr] = mcp_result_text($res); }
            catch (Throwable $ex) { $txt = $ex->getMessage(); $isErr = true; }
            $db->prepare("UPDATE agent_task_steps SET status=?, is_error=?, result=?, done_at=NOW() WHERE id=?")
                ->execute([$isErr ? 'failed' : 'done', $isErr ? 1 : 0, mb_substr($txt, 0, 60000), $st['id']]);
            $ran++;
            if ($isErr) { $failed = ['seq' => (int)$st['seq'], 'action' => (string)$st['action'], 'error' => $txt]; break; }
        }
        if ($failed) {
            $db->prepare("UPDATE agent_tasks SET status='failed', error=?, closed_at=NOW() WHERE id=?")
                ->execute([mb_substr('step ' . $failed['seq'] . ' (' . $failed['action'] . '): ' . $failed['error'], 0, 600), $taskId]);
        } elseif ($waiting) {
            $db->prepare("UPDATE agent_tasks SET status='waiting' WHERE id=?")->execute([$taskId]);
        } else {
            $rem = $db->prepare("SELECT COUNT(*) FROM agent_task_steps WHERE task_id=? AND status IN ('pending','waiting','running','approved')");
            $rem->execute([$taskId]);
            if ((int)$rem->fetchColumn() === 0) $db->prepare("UPDATE agent_tasks SET status='done', closed_at=NOW() WHERE id=?")->execute([$taskId]);
        }
        if (function_exists('log_activity')) log_activity('agent.task.run', 'task ' . $taskId . ' ran ' . $ran . ' step(s)');
        return agent_task_state($taskId);
    });
}

/** ينفّذ إجراء admin (صرف إعلانات/حذف) فورًا ويسجّله. */
function mcp_do_admin(int $tokenId, string $type, string $summary, array $payload, callable $text, callable $err): array
{
    $wid = (int)ws('id');
    try {
        $res = mcp_admin_execute($wid, $type, $payload);
        db()->prepare("INSERT INTO mcp_actions (workspace_id, token_id, type, summary, payload, status, result, resolved_at) VALUES (?, ?, ?, ?, ?, 'done', ?, NOW())")
            ->execute([$wid, $tokenId ?: null, $type, mb_substr($summary, 0, 400), json_encode($payload, JSON_UNESCAPED_UNICODE), mb_substr($res, 0, 600)]);
        return $text($res);
    } catch (Throwable $e) {
        db()->prepare("INSERT INTO mcp_actions (workspace_id, token_id, type, summary, payload, status, result, resolved_at) VALUES (?, ?, ?, ?, ?, 'failed', ?, NOW())")
            ->execute([$wid, $tokenId ?: null, $type, mb_substr($summary, 0, 400), json_encode($payload, JSON_UNESCAPED_UNICODE), mb_substr($e->getMessage(), 0, 600)]);
        return $err($e->getMessage());
    }
}

/** مسودات تنتظر موافقة المدير [رقم المسودة => 1] */
function mcp_pending_drafts(int $wid): array
{
    try { $st = db()->prepare("SELECT draft_id FROM post_approvals WHERE workspace_id = ? AND status IN ('pending','approving') AND draft_id <> ''"); $st->execute([$wid]); return array_fill_keys(array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN)), 1); } catch (Throwable $e) { return []; }
}

function mcp_admin_execute(int $wid, string $type, array $payload): string
{
    return ai_as_workspace($wid, function () use ($type, $payload, $wid) {
        if ($type === 'delete_post') {
            $z = zernio_or_null($e); if (!$z) throw new RuntimeException(t('اربط مزود النشر أولًا.'));
            $z->deletePost((string)$payload['post_id']); log_activity('post.delete', (string)$payload['post_id']);
            foreach (['post_tags', 'post_notes', 'post_evergreen'] as $tb) { try { db()->prepare("DELETE FROM $tb WHERE workspace_id = ? AND post_id = ?")->execute([$wid, (string)$payload['post_id']]); } catch (Throwable $e) {} } // كما في صفحة المنشورات: وإلا بقيت إعادة النشر التلقائية تعمل على منشور محذوف
            return t('تم حذف المنشور.');
        }
        if ($type === 'delete_plan') {
            if (!cpl_delete_plan((int)$payload['plan_id'])) throw new RuntimeException(t('الخطة غير موجودة.'));
            log_activity('content_plan.delete', '#' . (int)$payload['plan_id']);
            return t('تم حذف خطة المحتوى.');
        }
        if ($type === 'ad_launch') {
            $z = zernio_or_null($e); if (!$z) throw new RuntimeException(t('اربط مزود النشر أولًا.'));
            $b = ab_get($wid, (int)$payload['campaign_id']); if (!$b) throw new RuntimeException(t('الحملة غير موجودة.'));
            // نفس مسار الصفحة: حجز ذري وفحص للخطوة المعلقة، فلا تتكرر حملة أطلقها زميل
            for ($ran = 0; $ran < 2000; $ran++) { $r = ab_launch_next($z, $wid, (int)$b['id'], isset($payload['max_daily']) ? (float)$payload['max_daily'] : null); if (empty($r['ok'])) throw new RuntimeException((string)($r['error'] ?? '')); if (!empty($r['finished'])) { if (isset($r['step'])) $ran++; break; } }
            return $ran ? t('تم إطلاق الحملة (%s خطوة).', $ran) : t('هذه الحملة مطلقة من قبل، ولم نكررها.');
        }
        throw new RuntimeException('unknown admin action');
    });
}

/* ---------- مساعد المنصة داخل الموقع: نفس أدوات MCP، بصلاحيات المستخدم الحالي ---------- */
/** مستوى صلاحية أدوات MCP المناسب لدور المستخدم الحالي في الشركة */
function copilot_scope(): string
{
    if (can('settings.manage') && can('ads.spend')) return 'admin';
    if (can('posts.manage')) return 'publish';
    if (can('posts.create') || can('crm.manage') || can('automations.manage')) return 'write';
    return 'read';
}

/** هل تُتاح الأداة لهذا المستخدم حسب صلاحيات أقسامه؟ */
/** القسم الذي تتبعه الأداة: القسم المتوقف في إعدادات الشركة لا تعمل أدواته من المساعد ولا من أي ربط خارجي */
function mcp_tool_module(string $name): ?string
{
    // نشر مخزون المحتوى يحتاج القسمين: الاستوديو (المخزون) والنشر، فيتوقف بإيقاف أيٍّ منهما
    if (in_array($name, ['publish_content_bank_item', 'schedule_content_bank'], true)) return module_enabled('studio') ? 'publishing' : 'studio';
    $map = [
        '/^(market_index|list_tender|tender_|mark_tender|backfill_tender)/' => 'tenders',
        '/^(list_competitors|add_competitor|remove_competitor|ext_competitors|ext_competitor_save)$/' => 'competitors',
        '/^(crm_|list_target_companies|add_target_company|remove_target_company|sales_report|list_forms|list_form_responses|save_form|get_form|delete_form|list_vendors|save_vendor|save_vendor_contact|delete_vendor|list_rfq_quotes|record_rfq_quote|daily_brief|linkedin_lookup|linkedin_add|ext_message|ext_insight|ext_company|ext_lead|ext_task_add|ext_wa_)/' => 'crm',
        '/(ad_campaign|ad_performance|ad_audiences)/' => 'ads',
        '/^(analytics_summary|best_posting_times|goals_status|set_goal)$/' => 'analytics',
        '/^(list_waiting_replies|list_conversations|read_conversation|read_attachment|transcribe_audio|reply_message|list_comments|reply_comment|ext_replies)$/' => 'inbox',
        '/^(list_automations|toggle_automation|delete_automation)$/' => 'automations',
        '/^(manage_design|list_designs|list_content_bank|list_content_plans|create_content_plan|generate_plan_media|delete_content_plan|ext_idea_save)$/' => 'studio',
        '/^(list_posts|get_post|update_post|schedule_post|delete_post)$/' => 'publishing',
        '/^(get_knowledge|list_knowledge_sections|get_company_brief|update_company_info|add_knowledge_note)$/' => 'knowledge',
        '/^(daily_brief|linkedin_lookup|linkedin_add|ext_status|ext_message)$/' => 'crm',
        '/^(list_media|get_media|upload_media|ext_files|ext_file_link)$/' => 'media',
    ];
    foreach ($map as $re => $m) if (preg_match($re, $name)) return $m;
    return null;
}

/**
 * صلاحية المستخدم التي تحتاجها الأداة، مطابقة لما تطلبه صفحات الموقع للفعل نفسه.
 * كل عناصر المصفوفة مطلوبة، و«أ|ب» تعني إحداهما. أداة غير معروفة هنا = null وتُرفض (الأصل المنع).
 */
function mcp_tool_perms(string $name): ?array
{
    static $map = [
        // الأخص أولًا: أول تطابق هو المعتمد
        '/^track_progress$/' => [],
        '/^(crm_update_lead|crm_delete_lead|remove_target_company)$/' => ['crm.manage'],
        '/^delete_vendor$/' => ['vendors.manage'], '/^backfill_tender_regions$/' => ['tenders.manage'],
        '/^list_vendors$/' => ['vendors.view'], '/^save_vendor(_contact)?$/' => ['vendors.view', 'vendors.edit'], '/^(list_rfq_quotes|record_rfq_quote)$/' => ['vendors.view', 'vendors.rfq'],
        '/^sales_report$/' => ['crm.view', 'crm.reports'], '/^(list_forms|list_form_responses|save_form|get_form|delete_form)$/' => ['crm.view', 'crm.forms'],
        '/^linkedin_lookup$/' => ['crm.reveal'],
        '/^(ext_message|ext_insight)$/' => ['crm.view', 'ai.use'], '/^ext_text$/' => ['ai.use'], '/^ext_wa_file$/' => ['posts.view', 'whatsapp.manage'], '/^ext_wa_/' => ['crm.view', 'whatsapp.manage'],
        '/^(crm_|list_target_companies|add_target_company|daily_brief|linkedin_add|ext_status|ext_company|ext_lead|ext_task_add)/' => ['crm.view'],
        '/^(market_index|list_tender|tender_|mark_tender)/' => ['tenders.view'],
        '/^workspace_overview$/' => ['crm.view', 'analytics.view'],
        '/^(list_competitors|ext_competitors)$/' => ['competitors.view'], '/^ext_competitor_save$/' => ['competitors.manage'], '/^goals_status$/' => ['goals.view'], '/^(analytics_summary|best_posting_times)$/' => ['analytics.view'],
        '/^(add|remove)_competitor$/' => ['competitors.manage'], '/^set_goal$/' => ['goals.manage'], '/^add_knowledge_note$/' => ['knowledge.manage'], '/^(get_settings|update_settings|update_company_info)$/' => ['settings.manage'],
        '/^(launch_ad_campaign|auto_launch_ad_campaign|create_ad_campaign)$/' => ['ads.spend'],
        '/^(list_ad_campaigns|list_ad_audiences|ad_performance)$/' => ['ads.view'],
        '/^(list_conversations|read_conversation|read_attachment|transcribe_audio|reply_message|ext_replies)$/' => ['inbox.reply'],
        '/^list_waiting_replies$/' => [can('inbox.reply') ? 'inbox.reply' : 'comments.reply'],
        '/^(list_comments|reply_comment)$/' => ['comments.reply'],
        '/^(list_automations|toggle_automation|delete_automation)$/' => ['automations.manage'],
        '/^list_integrations$/' => ['integrations.manage'],
        '/^list_team$/' => ['team.manage'],
        '/^list_social_accounts$/' => ['accounts.view|posts.create'],
        '/^(list_posts|get_post|list_media|get_media|ext_files)$/' => ['posts.view'],
        '/^(create_content_plan|generate_plan_media)$/' => ['posts.create', 'content.plan', 'ai.use'],
        '/^(upload_media|ext_file_link)$/' => ['posts.create'], '/^(manage_design|list_designs)$/' => ['posts.create', 'content.design'], '/^(list_content_bank|list_content_plans|ext_idea_save)$/' => ['posts.create', 'content.plan'],
        '/^(schedule_post|update_post|delete_post|delete_content_plan|publish_content_bank_item|schedule_content_bank)$/' => ['posts.manage'], // النشر المباشر لمن يعتمد المنشورات فقط، فلا تُتجاوز موافقة المدير
        '/^(get_knowledge|list_knowledge_sections|get_company_brief)$/' => ['knowledge.view'], '/^(create_task|plan_task|run_task|get_task|list_tasks|cancel_task)$/' => ['ai.use'],
        '/^list_site_pages$/' => [],
    ];
    // صلاحية المزية نفسها، فوق صلاحية قسمها
    $sub = ['/^(list_content_bank|schedule_content_bank|publish_content_bank_item)$/' => 'content.bank', '/^market_index$/' => 'market.view', '/^list_tender_awards$/' => 'awards.view', '/^(list|add|remove)_target_company$|^list_target_companies$/' => 'crm.targets',
        '/^daily_brief$/' => 'crm.brief', '/^list_ad_audiences$/' => 'ads.audiences', '/^(ext_|linkedin_)/' => 'ext.use'];
    foreach ($map as $re => $p) if (preg_match($re, $name)) { foreach ($sub as $r => $x) if (preg_match($r, $name)) $p[] = $x; return $p; }
    return null;
}

/** قاعدة frm_can_edit نفسها بصلاحيات من يستدعي الأداة (داخل ai_as_workspace يظهر الجميع كمالكين) */
function mcp_form_editable(array $f): bool
{
    $me = mcp_actor_id(); return mcp_actor_manages() || ($me > 0 && (int)($f['owner'] ?? 0) === $me);
}

/** هل تكفي هذه الصلاحيات لاستعمال الأداة؟ */
function mcp_perms_allow(string $name, array $have): bool
{
    $need = mcp_tool_perms($name); if ($need === null) return false;
    foreach ($need as $p) if (!array_intersect(explode('|', $p), $have)) return false;
    return true;
}

/** الأداة متاحة الآن: قسمها مفعّل، وصلاحيات من يستعملها تكفي (إن كان الاستدعاء باسم مستخدم محدد) */
function mcp_tool_usable(string $name): bool
{
    if (!module_enabled(mcp_tool_module($name))) return false;
    $a = $GLOBALS['__mcp_actor'] ?? null;
    return !is_array($a) || mcp_perms_allow($name, $a);
}

/** المستخدم الذي يُنفَّذ الاستدعاء باسمه: الجلسة، أو صاحب رمز الربط (current_user مخزّنة قبل معرفته في طلبات الربط) */
/** يدير من يستدعي الأداة كل عملاء الشركة؟ (داخل ai_as_workspace تظهر can() بصلاحية المالك، فنقرأ الدور الحقيقي) */
function mcp_actor_manages(): bool
{
    $a = $GLOBALS['__mcp_actor'] ?? null; if (is_array($a)) return in_array('crm.manage', $a, true);
    $me = mcp_actor_id(); if ($me <= 0) return true; // رمز الشركة: يحكمه مستوى صلاحيته
    $role = mcp_user_role((int)ws('id'), $me); return $role !== null && in_array('crm.manage', role_permissions($role, (int)ws('id')), true);
}
/** مهام العضو نفسه، أو كل المهام لمن يدير كل العملاء (نتائج المهام قد تحوي بيانات عملاء) */
function mcp_task_ok(int $tid): bool
{
    if (mcp_actor_manages()) return true; $me = mcp_actor_id(); if ($me <= 0) return false;
    $q = db()->prepare('SELECT t.context, k.user_id FROM agent_tasks t LEFT JOIN mcp_tokens k ON k.id = t.token_id WHERE t.id = ?'); $q->execute([$tid]); $r = $q->fetch(); if (!$r) return false;
    return (int)(json_decode((string)$r['context'], true)['uid'] ?? $r['user_id'] ?? 0) === $me;
}
function mcp_actor_id(): int { return (int)($GLOBALS['__mcp_uid'] ?? 0) ?: (int)(current_user()['id'] ?? 0); }

/** ينفّذ $fn وكل أدوات MCP داخله (بما فيها خطوات المهام) مقيّدة بهذه الصلاحيات */
function mcp_as_actor(array $perms, callable $fn)
{
    $prev = $GLOBALS['__mcp_actor'] ?? null; $GLOBALS['__mcp_actor'] = array_values($perms);
    try { return $fn(); } finally { if ($prev === null) unset($GLOBALS['__mcp_actor']); else $GLOBALS['__mcp_actor'] = $prev; }
}

function copilot_tool_ok(string $name): bool
{
    return module_enabled(mcp_tool_module($name)) && mcp_perms_allow($name, array_values(array_filter(all_permissions(), 'can')));
}

/** حلقة الأدوات: يستدعي النموذج الأدوات حتى يصل إلى رد نهائي. يرجّع ['text','model','cost','tools'] */
function copilot_agent(array $m, string $scopes, ?callable $onStep = null): array
{
    return mcp_as_actor(array_values(array_filter(all_permissions(), 'can')), function () use ($m, $scopes, $onStep) { return copilot_agent_loop($m, $scopes, $onStep); });
}
function copilot_agent_loop(array $m, string $scopes, ?callable $onStep = null): array
{
    $used = []; $last = ['model' => '', 'cost' => 0.0];
    for ($i = 0; $i < 8; $i++) {
        if (function_exists('ai_budget_guard')) ai_budget_guard((int)ws('id')); // كل خطوة استدعاء مدفوع: لا تتجاوز الحد الشهري
        if ($i && connection_aborted()) throw new AiException(t('توقف الطلب قبل اكتماله.')); // أغلق المستخدم الصفحة أو أوقف الطلب: لا ندفع ثمن خطوات أخرى
        $r = function_exists('wa_agent_llm') ? wa_agent_llm($m, 1800) : ai_chat($m, 1800, 'assistant');
        $last['model'] = (string)($r['model'] ?? ''); $last['cost'] += (float)($r['cost'] ?? 0);
        $raw = trim((string)$r['text']);
        $j = json_decode(preg_replace('/^```(?:json)?|```$/m', '', $raw), true);
        if (!is_array($j) && preg_match('/\{.*\}/s', $raw, $mm)) $j = json_decode($mm[0], true);
        if (!is_array($j)) {
            if (empty($nudged)) { $nudged = true; $m[] = ['role' => 'assistant', 'content' => $raw]; $m[] = ['role' => 'user', 'content' => 'Reply with JSON only: a tool call, or {"reply":"..."}.']; continue; }
            return ['text' => $raw] + $last + ['tools' => $used];
        }
        if (isset($j['reply'])) {
            if (!$used && empty($pushed) && mb_strlen((string)$j['reply']) < 220 && preg_match('/(سأ|سوف|جارٍ|جاري|I will|I\'ll|let me)/ui', (string)$j['reply'])) { $pushed = true; $m[] = ['role' => 'assistant', 'content' => $raw]; $m[] = ['role' => 'user', 'content' => 'Do it now: call the tool and answer with the real result.']; continue; }
            return ['text' => (string)$j['reply']] + $last + ['tools' => $used];
        }
        if (!empty($j['tool'])) {
            $name = (string)$j['tool']; $used[] = $name; if ($onStep) $onStep($name);
            if (copilot_tool_ok($name) && cpok_label($name, (array)($j['args'] ?? [])) !== null) return ['text' => t('هذه الخطوة تحتاج موافقتك. راجع التفاصيل ثم اضغط «نفّذ».'), 'act' => cpok_hold((int)(current_user()['id'] ?? 0), $name, (array)($j['args'] ?? []))] + $last + ['tools' => $used];
            $res = copilot_tool_ok($name) ? mcp_call($name, (array)($j['args'] ?? []), $scopes, 0)
                : ['content' => [['type' => 'text', 'text' => !module_enabled(mcp_tool_module($name)) ? 'This section is switched off in the company settings. Tell them politely; someone who manages the settings can switch it on.' : 'The current user has no permission for this section. Tell them politely.']], 'isError' => true];
            if (empty($res['isError']) && !copilot_reads($name)) $GLOBALS['__cp_done'][] = str_replace('_', ' ', $name); // إن توقف الرد بعدها عرف المستخدم ما نُفّذ
            $m[] = ['role' => 'assistant', 'content' => $raw];
            $m[] = ['role' => 'user', 'content' => 'TOOL RESULT ' . $name . (!empty($res['isError']) ? ' (error)' : '') . ":\n" . mb_substr((string)($res['content'][0]['text'] ?? ''), 0, 7000)];
            continue;
        }
        return ['text' => $raw] + $last + ['tools' => $used];
    }
    return ['text' => lang() === 'ar' ? 'استغرق الطلب خطوات كثيرة. جرّب صياغته بشكل أبسط.' : 'That took too many steps. Try a simpler request.'] + $last + ['tools' => $used];
}

/** أداة قراءة فقط */
function copilot_reads(string $name): bool { static $r = null; if ($r === null) { $r = []; foreach (mcp_tools() as $t) if (!empty($t['annotations']['readOnlyHint'])) $r[$t['name']] = true; } return isset($r[$name]); }

/** وصف الأدوات المتاحة للمستخدم الحالي، لإدراجه في تعليمات النموذج */
function copilot_tools_json(): string
{
    $out = [];
    foreach (mcp_tools() as $t) if (copilot_tool_ok($t['name'])) $out[] = ['name' => $t['name'], 'description' => $t['description'], 'params' => $t['inputSchema']['properties'] ?? new stdClass()];
    return json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** وصف قصير لما يفعله المساعد أثناء استدعاء أداة (يظهر للمستخدم أثناء الانتظار) */
function copilot_tool_label(string $n): string
{
    $m = ['/^crm_|target_compan|sales_report/' => t('يراجع العملاء…'), '/tender/' => t('يبحث في المنافسات…'), '/competitor/' => t('يراجع المنافسين…'),
        '/analytics|best_posting|goals/' => t('يحلّل الأداء…'), '/ad_/' => t('يراجع الإعلانات…'), '/post|content|plan|schedule/' => t('يراجع المحتوى والمنشورات…'),
        '/conversation|message|comment/' => t('يقرأ الرسائل والتعليقات…'), '/form/' => t('يراجع النماذج…'), '/overview|brief/' => t('يجمع نظرة شاملة…'), '/knowledge|company/' => t('يقرأ ملف الشركة…')];
    foreach ($m as $re => $l) if (preg_match($re, $n)) return $l;
    return t('يجلب البيانات…');
}
