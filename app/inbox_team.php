<?php
/** أدوات الفريق في الرسائل والتعليقات: إسناد المحادثات، حالتها، ملاحظات داخلية، وردود محفوظة */

/** قيمة نصية من الطلب (المصفوفات تُهمل) */
function msg_in(array $src, string $k, string $d = ''): string
{
    return isset($src[$k]) && is_scalar($src[$k]) ? (string)$src[$k] : $d;
}

/** نص خطأ مفهوم للمستخدم؛ التفاصيل التقنية في سجل الخادم وحده */
function msg_err(Throwable $e): string
{
    if (!$e instanceof ZernioException) { error_log('inbox: ' . get_class($e) . ' ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine()); return $e instanceof RuntimeException && preg_match('/\p{Arabic}/u', $e->getMessage()) ? $e->getMessage() : t('حدثت مشكلة غير متوقعة. حاول مرة أخرى.'); }
    $st = (int)($e->status ?? 0);
    if ($st === 429) return t('الطلبات كثيرة الآن. انتظر دقيقة ثم حاول مرة أخرى.');
    if ($st === 401) return t('انتهت صلاحية ربط الحساب. أعد ربطه من صفحة الحسابات.');
    if ($st >= 500) return t('خدمة الرسائل لا تستجيب الآن. حاول بعد قليل.');
    return trim(str_ireplace('Zernio', t('خدمة النشر'), pub_err_text($e->getMessage())));
}

/** أقصى طول للرسالة في كل منصة */
function msg_limit(string $platform): int
{
    return ['instagram' => 1000, 'facebook' => 2000, 'twitter' => 10000, 'bluesky' => 1000, 'whatsapp' => 4096, 'telegram' => 4096, 'sms' => 1600][$platform] ?? 4000;
}

/** اتجاه آخر رسالة في رد خدمة الرسائل، مهما كان نوعها (نص أو صورة أو صوت أو ملف). تساوي الوقت: الأخيرة في الترتيب */
function msg_last_dir(array $r): string
{
    $ms = array_values((array)($r['messages'] ?? $r['data'] ?? [])); if (($r['sortOrderApplied'] ?? 'asc') === 'desc') $ms = array_reverse($ms);
    $best = -1; $dir = '';
    foreach ($ms as $m) { $d = (string)($m['direction'] ?? ''); if ($d === '') continue; $ts = (int)strtotime((string)($m['createdAt'] ?? '')); if ($ts >= $best || !$ts) { $best = max($best, $ts); $dir = $d; } }
    return $dir;
}

/** تعليم كمقروء مع إظهار الفشل (markRead في العميل تخفيه) */
function msg_mark_read($z, string $conv, string $acc): void
{
    $z->request('POST', '/v1/inbox/conversations/' . rawurlencode($conv) . '/read', [], ['accountId' => $acc]);
}

function conv_states(): array
{
    return ['open' => t('مفتوحة'), 'pending' => t('بانتظار العميل'), 'closed' => t('مغلقة')];
}

/** [conv_id => ['assignee_id','state']] لكل محادثات الشركة */
function conv_meta_all(int $wid, ?array $ids = null): array // $ids: محادثات الصفحة وحدها بدل كل محادثات الشركة
{
    if ($ids === []) return [];
    $st = db()->prepare("SELECT conv_id, assignee_id, state FROM conv_meta WHERE workspace_id = ?" . ($ids !== null ? ' AND conv_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')' : ''));
    $st->execute(array_merge([$wid], array_map('strval', array_values($ids ?? []))));
    $o = [];
    foreach ($st->fetchAll() as $r) $o[(string)$r['conv_id']] = $r;
    return $o;
}

function conv_meta_set(int $wid, string $conv, array $vals): void
{
    // كل خانة تُحدَّث وحدها: تغيير الحالة لا يرجّع إسنادًا قديمًا غيّره زميل في اللحظة نفسها
    $setA = array_key_exists('assignee_id', $vals); $setS = isset($vals['state'], conv_states()[$vals['state']]);
    if (!$setA && !$setS) return;
    $up = array_filter([$setA ? 'assignee_id = VALUES(assignee_id)' : '', $setS ? 'state = VALUES(state)' : '']);
    db()->prepare("INSERT INTO conv_meta (workspace_id, conv_id, assignee_id, state) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE " . implode(', ', $up))
        ->execute([$wid, $conv, $setA ? ($vals['assignee_id'] ?: null) : null, $setS ? $vals['state'] : 'open']);
}

/** الأعضاء القادرون على الرد على الرسائل فقط: لا تُسند محادثة لمن لا يستطيع فتحها */
function inbox_members(int $wid): array
{
    $st = db()->prepare("SELECT u.id, u.name, wu.role FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active' ORDER BY u.name");
    $st->execute([$wid]); $o = [];
    foreach ($st->fetchAll() as $r) if (in_array('inbox.reply', role_permissions((string)$r['role'], $wid), true)) $o[(int)$r['id']] = (string)$r['name'];
    return $o;
}

/** أعضاء الشركة النشطين [id => name] */
function ws_members(int $wid): array
{
    $st = db()->prepare("SELECT u.id, u.name FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active' ORDER BY u.name");
    $st->execute([$wid]);
    $o = [];
    foreach ($st->fetchAll() as $r) $o[(int)$r['id']] = (string)$r['name'];
    return $o;
}

function conv_notes(int $wid, string $conv): array
{
    $st = db()->prepare("SELECT n.id, n.body, n.created_at, n.user_id, u.name FROM conv_notes n LEFT JOIN users u ON u.id = n.user_id WHERE n.workspace_id = ? AND n.conv_id = ? ORDER BY n.id");
    $st->execute([$wid, $conv]);
    return $st->fetchAll();
}

function saved_replies(int $wid): array
{
    $st = db()->prepare("SELECT id, shortcut, body, user_id FROM saved_replies WHERE workspace_id = ? ORDER BY uses DESC, shortcut");
    $st->execute([$wid]);
    return $st->fetchAll();
}

/** إجراءات الفريق (JSON) - مشتركة بين صفحة الرسائل والتعليقات */
function team_post(string $act, ?Zernio $z = null): void
{
    header('Content-Type: application/json; charset=utf-8');
    $J = function (array $d, int $c = 200) { http_response_code($c); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
    $wid = (int)ws('id');
    $conv = mb_substr(trim((string)($_POST['conv'] ?? '')), 0, 120);
    if ($conv !== '' && !preg_match('/^[\w.:@-]{1,120}$/', $conv)) $J(['error' => t('طلب غير صحيح.')], 400);
    if ((strpos($act, 'team_') === 0 || strpos($act, 'reply_') === 0) && !can('inbox.reply') && !can('inbox.manage') && !can('comments.reply') && !is_ws_owner()) $J(['error' => t('ليست لديك صلاحية.')], 403);
    $uid = (int)(current_user()['id'] ?? 0);
    if (strpos($act, 'team_') === 0) {
        if (!can('inbox.reply') && !can('inbox.manage')) $J(['error' => t('ليست لديك صلاحية.')], 403);
        if ($act !== 'team_sug_drop' ? !conv_ok($z, $conv, msg_in($_POST, 'a')) : !acc_ok(msg_in($_POST, 'a'))) $J(['error' => t('هذا الحساب غير متاح لك.')], 403);
    }
    if ($act === 'team_assign' || $act === 'team_state') {
        if ($conv === '') $J(['error' => t('طلب غير صحيح.')], 400);
        if ($act === 'team_assign') {
            $to = (int)($_POST['user'] ?? 0);
            if ($to && !isset(inbox_members($wid)[$to])) $J(['error' => t('هذا العضو لا يملك صلاحية الرد على الرسائل.')], 422);
            conv_meta_set($wid, $conv, ['assignee_id' => $to]);
            if ($to && $to !== $uid && function_exists('crm_notify')) { try { crm_notify($to, null, 'team', ['أسند إليك %s محادثة في الرسائل.', (string)(current_user()['name'] ?? '')]); } catch (Throwable $e) { error_log('inbox assign notify: ' . $e->getMessage()); } }
            log_activity('inbox.assign', $conv . ' → ' . $to);
        } else {
            $s = msg_in($_POST, 'state'); if (!isset(conv_states()[$s])) $J(['error' => t('طلب غير صحيح.')], 400);
            conv_meta_set($wid, $conv, ['state' => $s]);
            log_activity('inbox.state', $conv . ' → ' . $s);
        }
        $J(['ok' => true]);
    }
    if ($act === 'team_sug_drop') { // تجاهل رد مقترح من داخل المحادثة
        $x = acr_sug_take($wid, msg_in($_POST, 'sid'));
        if ($x) { acr_note($wid, (string)$x['rule'], (string)$x['who'], '', (string)$x['in'], '', 'skipped'); log_activity('automation.sug_drop', (string)$x['name']); }
        $J(['ok' => true]);
    }
    if ($act === 'team_note') {
        $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 2000);
        if ($conv === '' || $body === '') $J(['error' => t('اكتب الملاحظة أولًا.')], 422);
        db()->prepare("INSERT INTO conv_notes (workspace_id, conv_id, user_id, body, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())")->execute([$wid, $conv, $uid ?: null, $body]);
        $J(['ok' => true, 'id' => (int)db()->lastInsertId(), 'name' => (string)(current_user()['name'] ?? ''), 'time' => fmt_date(gmdate('c'), 'd/m h:i A')]);
    }
    if ($act === 'team_note_del') {
        $st = db()->prepare("DELETE FROM conv_notes WHERE id = ? AND workspace_id = ? AND conv_id = ? AND (user_id = ? OR ? = 1)");
        $st->execute([(int)($_POST['id'] ?? 0), $wid, $conv, $uid, is_ws_owner() ? 1 : 0]);
        if (!$st->rowCount()) $J(['error' => t('لا يحذف الملاحظة إلا كاتبها أو مالك الشركة.')], 403);
        $J(['ok' => true]);
    }
    if ($act === 'reply_save') {
        $sc = preg_replace('/[^\p{L}\p{N}_-]+/u', '', (string)($_POST['shortcut'] ?? ''));
        $body = mb_substr(trim((string)($_POST['body'] ?? '')), 0, 2000);
        if ($sc === '' || $body === '') $J(['error' => t('اكتب الاختصار والرد.')], 422);
        $sc = mb_substr($sc, 0, 40);
        $st = db()->prepare("SELECT id, user_id FROM saved_replies WHERE workspace_id = ? AND shortcut = ?"); $st->execute([$wid, $sc]); $ow = $st->fetch(); $old = (int)($ow['id'] ?? 0);
        $may = $old && (can('inbox.manage') || is_ws_owner() || ($uid && (int)$ow['user_id'] === $uid)); // رد كتبه غيره: لا يستبدله إلا من يدير الرسائل
        $dup = function (bool $may) use ($J, $sc) { $J(['error' => $may ? t('الاختصار #%s مستخدم.', $sc) : t('الاختصار #%s مستخدم. اختر اختصارًا آخر.', $sc), 'dup' => true, 'can' => $may, 'ask' => t('الاختصار #%s مستخدم لرد آخر. هل تستبدل نصه بالنص الجديد؟', $sc)], 409); };
        if ($old && msg_in($_POST, 'replace') !== '1') $dup($may);
        if ($old && !$may) $J(['error' => t('كتب هذا الرد زميل، ولا يستبدله إلا كاتبه أو من يدير الرسائل.')], 403);
        if ($old) db()->prepare("UPDATE saved_replies SET body = ? WHERE id = ? AND workspace_id = ?")->execute([$body, $old, $wid]);
        else {
            try { db()->prepare("INSERT INTO saved_replies (workspace_id, shortcut, body, user_id) VALUES (?, ?, ?, ?)")->execute([$wid, $sc, $body, $uid ?: null]); }
            catch (PDOException $e) { if ($e->getCode() !== '23000') throw $e; $dup(false); } // حفظه زميل في اللحظة نفسها
        }
        $J(['ok' => true, 'items' => saved_replies($wid)]);
    }
    if ($act === 'reply_del') {
        if (!can('inbox.manage') && !is_ws_owner()) $J(['error' => t('ليست لديك صلاحية.')], 403);
        db()->prepare("DELETE FROM saved_replies WHERE id = ? AND workspace_id = ?")->execute([(int)($_POST['id'] ?? 0), $wid]);
        $J(['ok' => true, 'items' => saved_replies($wid)]);
    }
    if ($act === 'reply_use') {
        db()->prepare("UPDATE saved_replies SET uses = uses + 1 WHERE id = ? AND workspace_id = ?")->execute([(int)($_POST['id'] ?? 0), $wid]);
        $J(['ok' => true]);
    }
    $J(['error' => t('طلب غير صحيح.')], 400);
}
