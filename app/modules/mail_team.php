<?php
/**
 * متابعة البريد: تأجيل رسالة، وتذكير إن لم يصل رد، وإسناد رسالة مشتركة، ومن يرد الآن.
 * لا يُحفظ عنوان الرسالة ولا نصها: نحفظ رقمها عند Microsoft والموعد، وعنوان من ننتظر رده فقط.
 */
const MK_MAX = 300;
function mk_ids(array $p): array
{
    $l = json_decode(is_string($p['ids'] ?? null) ? $p['ids'] : '', true); $o = []; if (!is_array($l) || !$l || count($l) > 50) throw new RuntimeException(t('اختر من رسالة واحدة إلى 50 رسالة.'));
    foreach ($l as $x) { $i = is_array($x) ? ($x['id'] ?? '') : ''; $c = is_array($x) ? ($x['ck'] ?? '') : ''; if (!is_string($i) || !is_string($c) || !preg_match('~^[A-Za-z0-9_\-=+/]{10,800}$~', $i) || !preg_match('/^[a-f0-9]{40}$/', $c)) throw new RuntimeException(t('طلب غير صحيح.')); $o[$c] = $i; } return $o;
}
function mk_put(int $wid, array $bx, string $kind, int $uid, int $slot, string $conv, string $msg, int $due, string $who = '', int $since = 0): void
{
    db()->prepare('INSERT INTO mail_marks (workspace_id, box_id, box, conv, kind, slot, user_id, by_id, msg, who, since, due) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), by_id = VALUES(by_id), msg = VALUES(msg), who = VALUES(who), since = VALUES(since), due = VALUES(due), told = 0')
        ->execute([$wid, $bx['id'], $bx['em'], $conv, $kind, $slot, $uid, (int)(current_user()['id'] ?? 0), $msg, $who, $since ?: time(), $due]);
}
function mk_room(int $wid, int $uid, int $add): void { $q = db()->prepare("SELECT COUNT(*) FROM mail_marks WHERE workspace_id = ? AND user_id = ? AND kind IN ('snooze', 'remind', 'assign')"); $q->execute([$wid, $uid]); if ((int)$q->fetchColumn() + $add > MK_MAX) throw new RuntimeException(t('وصلت قائمة المتابعة إلى %s رسالة. أنهِ بعضها أولًا.', (string)MK_MAX)); }
/** أعضاء الشركة النشطون: كلهم يقرؤون البريد المشترك */
function mk_members(int $wid): array { $q = db()->prepare("SELECT u.id, u.name FROM workspace_users w JOIN users u ON u.id = w.user_id WHERE w.workspace_id = ? AND w.status = 'active' ORDER BY u.name LIMIT 300"); $q->execute([$wid]); return array_map(function ($r) { return ['id' => (int)$r['id'], 'n' => (string)$r['name']]; }, $q->fetchAll()); }

function mk_act(int $wid, int $uid, array $bx, array $p): array
{
    $op = is_string($p['op'] ?? null) ? $p['op'] : '';
    if ($op === 'typing') { // نبضة كل 20 ثانية أثناء كتابة رد في بريد مشترك
        $c = is_string($p['ck'] ?? null) ? $p['ck'] : ''; if (!$bx['sh'] || !preg_match('/^[a-f0-9]{40}$/', $c)) throw new RuntimeException(t('طلب غير صحيح.'));
        if (($p['on'] ?? '') === '1') mk_put($wid, $bx, 'typing', $uid, $uid, $c, '', time() + 45); else db()->prepare("DELETE FROM mail_marks WHERE workspace_id = ? AND box_id = ? AND conv = ? AND kind = 'typing' AND slot = ?")->execute([$wid, $bx['id'], $c, $uid]);
        return ['who' => mk_typing($wid, $bx['id'], $c, $uid)];
    }
    if ($op === 'end') { // ينهي العضو متابعته هو، ويلغي الإسناد من أُسندت إليه أو من أسندها أو المدير
        $q = db()->prepare("SELECT id, kind, user_id, by_id FROM mail_marks WHERE id = ? AND workspace_id = ? AND box_id = ? AND kind IN ('snooze', 'remind', 'assign')"); $q->execute([(int)(is_string($p['id'] ?? null) ? $p['id'] : 0), $wid, $bx['id']]); $r = $q->fetch(); if (!$r) return [];
        if ((int)$r['user_id'] !== $uid && !($r['kind'] === 'assign' && ((int)$r['by_id'] === $uid || can('team.manage')))) throw new RuntimeException(t('هذه المتابعة تخص عضوًا آخر.'));
        db()->prepare('DELETE FROM mail_marks WHERE id = ?')->execute([(int)$r['id']]); return [];
    }
    $ids = mk_ids($p);
    if ($op === 'snooze') { $w = mi_when(is_string($p['at'] ?? null) ? $p['at'] : ''); if ($w === '') throw new RuntimeException(t('اختر موعد عودة الرسالة.')); mk_room($wid, $uid, count($ids)); foreach ($ids as $c => $i) mk_put($wid, $bx, 'snooze', $uid, $uid, $c, $i, (int)strtotime($w)); return []; }
    if ($op === 'assign') {
        if (!$bx['sh']) throw new RuntimeException(t('الإسناد متاح في البريد المشترك فقط.')); $to = (int)(is_string($p['to'] ?? null) ? $p['to'] : 0); if (!in_array($to, array_column(mk_members($wid), 'id'), true)) throw new RuntimeException(t('اختر عضوًا من الشركة.')); mk_room($wid, $to, count($ids));
        $h = db()->prepare("SELECT m.conv, m.user_id, m.by_id FROM mail_marks m JOIN workspace_users w ON w.workspace_id = m.workspace_id AND w.user_id = m.user_id AND w.status = 'active' WHERE m.workspace_id = ? AND m.box_id = ? AND m.kind = 'assign' AND m.conv IN (" . implode(',', array_fill(0, count($ids), '?')) . ')'); $h->execute(array_merge([$wid, $bx['id']], array_keys($ids)));
        /* من غادر الشركة لا يحجز الرسالة */ if (!can('team.manage')) foreach ($h->fetchAll() as $r) if ((int)$r['user_id'] !== $uid && (int)$r['by_id'] !== $uid) throw new RuntimeException(t('إحدى الرسائل مسندة إلى عضو آخر. ينقلها هو أو من أسندها أو مدير الشركة.'));
        foreach ($ids as $c => $i) mk_put($wid, $bx, 'assign', $to, 0, $c, $i, 0);
        if ($to !== $uid) notif_add($wid, $to, null, 'mail', ['أسند إليك %1$s رسائل من البريد المشترك %2$s. العدد: %3$s', (string)(current_user()['name'] ?? ''), $bx['em'], (string)count($ids)]); return [];
    }
    throw new RuntimeException(t('طلب غير صحيح.'));
}
function mk_typing(int $wid, int $box, string $conv, int $not): array { $q = db()->prepare("SELECT u.name FROM mail_marks m JOIN users u ON u.id = m.user_id WHERE m.workspace_id = ? AND m.box_id = ? AND m.conv = ? AND m.kind = 'typing' AND m.user_id <> ? AND m.due > ? LIMIT 5"); $q->execute([$wid, $box, $conv, $not, time()]); return array_map('strval', $q->fetchAll(PDO::FETCH_COLUMN)); }
/** تذكير إن لم يرد أحد المستلمين خلال أيام */
function mk_remind(int $wid, int $uid, array $bx, array $who, int $days, int $since): void
{
    if (!in_array($days, [2, 3, 7], true)) return; $who = array_slice(array_values(array_filter($who, function ($a) use ($bx) { return strcasecmp($a, $bx['em']) !== 0; })), 0, 5); if (!$who) return; mk_room($wid, $uid, 1);
    mk_put($wid, $bx, 'remind', $uid, $uid, sha1('r|' . $since . '|' . implode(',', $who)), '', $since + $days * 86400, implode(',', $who), $since);
}
/** علامات المحادثات المعروضة: z مؤجلة حتى، as مسندة إلى */
function mk_state(int $wid, int $box, int $uid, array $cks): array
{
    $cks = array_values(array_unique(array_filter($cks))); if (!$cks) return [];
    $q = db()->prepare("SELECT m.conv, m.kind, m.slot, m.who, m.user_id, m.due, m.since, u.name FROM mail_marks m LEFT JOIN users u ON u.id = m.user_id WHERE m.workspace_id = ? AND m.box_id = ? AND m.conv IN (" . implode(',', array_fill(0, count($cks), '?')) . ") AND (m.kind IN ('assign', 'label', 'state') OR (m.kind = 'pin' AND m.slot = ?) OR (m.kind = 'snooze' AND m.user_id = ? AND m.due > ?))"); $q->execute(array_merge([$wid, $box], $cks, [$uid, $uid, time()])); $o = [];
    foreach ($q->fetchAll() as $r) if ($r['kind'] === 'pin') $o[$r['conv']]['pn'] = 1; elseif ($r['kind'] === 'label') $o[$r['conv']]['lb'][] = (int)$r['slot']; elseif ($r['kind'] === 'state') $o[$r['conv']]['st'] = [(string)$r['who'], (int)$r['since']]; elseif ($r['kind'] === 'assign') $o[$r['conv']]['as'] = ['n' => (string)$r['name'], 'me' => (int)$r['user_id'] === $uid]; else $o[$r['conv']]['z'] = [(int)$r['since'], fmt_date(gmdate('Y-m-d\TH:i:s\Z', (int)$r['due']), 'd/m/Y h:i A')];
    return $o;
}
/** قائمة «متابعتي»: عنوان كل رسالة يُقرأ من Microsoft وقت العرض */
function mk_mine(int $wid, int $uid, array $bx): array
{
    $q = db()->prepare("SELECT m.*, u.name AS byn FROM mail_marks m LEFT JOIN users u ON u.id = m.by_id WHERE m.workspace_id = ? AND m.box_id = ? AND m.box = ? AND m.user_id = ? AND m.kind IN ('snooze', 'remind', 'assign') ORDER BY m.kind = 'assign', m.due, m.id DESC LIMIT 100"); $q->execute([$wid, $bx['id'], $bx['em'], $uid]); $l = $q->fetchAll(); $ms = [];
    $ids = array_values(array_unique(array_filter(array_column($l, 'msg')))); if ($ids) { $root = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])); $tok = uc_ms_access($bx['id'], $bx['em']);
        foreach (array_chunk($ids, 20) as $k) { $rq = []; foreach ($k as $i => $id) $rq[] = ['id' => (string)$i, 'method' => 'GET', 'url' => $root . '/messages/' . rawurlencode($id) . '?$select=subject,from,receivedDateTime'];
            foreach ((array)(uc_ms_graph('POST', '/$batch', $tok, ['requests' => $rq])['responses'] ?? []) as $r) if (isset($k[(int)$r['id']])) $ms[$k[(int)$r['id']]] = (int)($r['status'] ?? 0) === 200 ? (array)$r['body'] : ['x' => (int)($r['status'] ?? 0)]; } }
    $o = []; foreach ($l as $r) { $m = $ms[$r['msg']] ?? []; $gone = ($m['x'] ?? 0) === 404; $f = isset($m['from']) ? mi_who((array)$m['from']) : ['n' => '', 'e' => ''];
        $o[] = ['i' => (int)$r['id'], 'k' => $r['kind'], 'ck' => $r['conv'], 'id' => $gone ? '' : (string)$r['msg'], 'gone' => $gone, 'n' => $r['kind'] === 'remind' ? str_replace(',', '، ', (string)$r['who']) : $f['n'], 'to' => $r['kind'] === 'remind' ? explode(',', (string)$r['who'])[0] : '', 's' => (string)($m['subject'] ?? ''), 'w' => $r['kind'] === 'assign' ? ((int)$r['by_id'] === $uid ? '' : (string)$r['byn']) : fmt_date(gmdate('Y-m-d\TH:i:s\Z', (int)$r['due']), 'd/m/Y h:i A'), 'due' => $r['kind'] !== 'assign' && (int)$r['due'] <= time()]; }
    return ['items' => $o];
}
/** الرسائل المجدولة التي لم يحن موعدها. صلاحية Mail.Read تكفي للعرض، والإلغاء من Outlook */
function mk_later(array $bx): array
{
    $root = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])); $tok = uc_ms_access($bx['id'], $bx['em']); $p = 'SystemTime 0x3FEF'; $now = gmdate('Y-m-d\TH:i:s\Z');
    $q = '/messages?$top=50&$select=id,subject,toRecipients,webLink&$filter=' . rawurlencode("singleValueExtendedProperties/Any(ep: ep/id eq '$p' and cast(ep/value, Edm.DateTimeOffset) gt $now)") . '&$expand=' . rawurlencode("singleValueExtendedProperties(\$filter=id eq '$p')");
    $rq = []; foreach (['drafts', 'outbox'] as $f) $rq[] = ['id' => $f, 'method' => 'GET', 'url' => $root . '/mailFolders/' . $f . $q]; $o = []; $ok = 0;
    foreach ((array)(uc_ms_graph('POST', '/$batch', $tok, ['requests' => $rq])['responses'] ?? []) as $r) {
        if ((int)($r['status'] ?? 0) !== 200) { error_log('mk_later: Microsoft ' . (int)($r['status'] ?? 0)); continue; } $ok++;
        foreach ((array)($r['body']['value'] ?? []) as $m) { $at = (string)($m['singleValueExtendedProperties'][0]['value'] ?? ''); if ($at === '' || (int)strtotime($at) <= time()) continue; $w = (string)($m['webLink'] ?? '');
            $o[(string)$m['id']] = ['n' => implode('، ', array_slice(array_map(function ($a) { return mi_who((array)$a)['n']; }, (array)($m['toRecipients'] ?? [])), 0, 5)), 's' => (string)($m['subject'] ?? ''), 't' => (int)strtotime($at), 'w' => preg_match('~^https://outlook\.(office|office365|live)\.com/~', $w) ? $w : '']; }
    }
    if ($ok < 2) throw new RuntimeException(t('تعذّر جلب الرسائل المجدولة من Microsoft. حاول مرة أخرى.')); // لا نعرض قائمة ناقصة كأنها كاملة
    usort($o, function ($a, $b) { return $a['t'] <=> $b['t']; }); foreach ($o as &$x) $x['t'] = fmt_date(gmdate('Y-m-d\TH:i:s\Z', $x['t']), 'd/m/Y h:i A'); unset($x);
    return ['items' => $o];
}
/** كل دورة: عودة المؤجل، والتذكير بمن لم يرد. لا يُرسل أي بريد */
function mk_tick(): string
{
    $t0 = time(); db()->exec("DELETE FROM mail_marks WHERE (kind = 'typing' AND due < " . ($t0 - 300) . ") OR (kind IN ('snooze', 'remind') AND due < " . ($t0 - 30 * 86400) . ')'); $n = $rp = 0;
    foreach (db()->query("SELECT * FROM mail_marks WHERE kind IN ('snooze', 'remind') AND told = 0 AND due <= $t0 ORDER BY due LIMIT 300")->fetchAll() as $r) {
        if (time() - $t0 > 45) break; $wid = (int)$r['workspace_id']; $uid = (int)$r['user_id']; $id = (int)$r['id'];
        try {
            $q = db()->prepare("SELECT 1 FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $q->execute([$wid, $uid]); $bx = null; if ($q->fetchColumn()) foreach (mi_all($uid, $wid) as $b) if ($b['id'] === (int)$r['box_id'] && strcasecmp($b['em'], (string)$r['box']) === 0) $bx = $b;
            if (!$bx) { db()->prepare('DELETE FROM mail_marks WHERE id = ?')->execute([$id]); continue; } // خرج من الشركة أو فصل البريد
            if ($r['kind'] === 'remind') {
                $root = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])); $got = false; $s = gmdate('Y-m-d\TH:i:s\Z', (int)$r['since']);
                foreach (explode(',', (string)$r['who']) as $a) if (!empty(mi_get($bx['id'], $bx['em'], $root . '/messages?$top=1&$select=id&$filter=' . rawurlencode("receivedDateTime ge $s and from/emailAddress/address eq '" . str_replace("'", "''", $a) . "'"))['value'])) { $got = true; break; }
                if ($got) { db()->prepare('DELETE FROM mail_marks WHERE id = ?')->execute([$id]); $rp++; continue; }
            }
            $u = db()->prepare('UPDATE mail_marks SET told = 1 WHERE id = ? AND told = 0'); $u->execute([$id]); if (!$u->rowCount()) continue; $n++;
            notif_add($wid, $uid, null, 'mail', $r['kind'] === 'remind' ? ['لم يصلك رد من %s حتى الآن.', str_replace(',', '، ', (string)$r['who'])] : ['حان موعد رسالة أجّلتها في %s.', $bx['em']]);
        } catch (Throwable $e) { error_log('mail_marks: ' . $e->getMessage()); db()->prepare('UPDATE mail_marks SET due = due + 3600 WHERE id = ? AND due < since + 40 * 86400')->execute([$id]); } // نعيد المحاولة بعد ساعة
    }
    return $n || $rp ? "mail_marks told=$n replied=$rp" : '';
}
