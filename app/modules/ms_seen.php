<?php
/**
 * «شوهدت» في Teams. لا تعطي Microsoft وقت قراءة الطرف الآخر، بل وقت قراءة صاحب الحساب وحده.
 * فالمصدر اثنان: ما وصلت إليه قراءة الزميل، ويُسجَّل من طلباته هو أثناء استخدامه للمنصة، وردّه أو تفاعله بعد الرسالة.
 */
function ts_get(int $uid): array { $r = json_decode((string)setting('tm_rd_' . $uid, ''), true); return is_array($r) && is_array($r['r'] ?? null) ? $r : ['i' => '', 'r' => []]; }
function ts_off(int $uid): bool { return setting('tm_rdx_' . $uid, '') === '1'; }
/** يسجّل أين وصلت قراءة العضو في كل محادثة: الوقت وحده بلا نص ولا أسماء، ولآخر 60 محادثة */
function ts_keep(int $uid, string $me, array $rd): void
{
    if ($me === '' || ts_off($uid)) return; $o = ts_get($uid); $r = $o['i'] === $me ? $o['r'] : []; $ch = $o['i'] !== $me;
    foreach ($rd as $id => $t) { $t = is_int($t) ? $t : (int)strtotime((string)$t); if ($t > 0 && $t <= time() + 300 && $t > (int)($r[$id] ?? 0)) { $r[$id] = $t; $ch = true; } }
    if (!$ch || !$r) return; arsort($r); $j = json_encode(['i' => $me, 'r' => array_slice($r, 0, 60, true)]);
    try { save_setting('tm_rd_' . $uid, $j); } catch (Throwable $e) { error_log('ms_seen: save'); }
}
function ts_drop(int $uid): void { db()->prepare('DELETE FROM settings WHERE name IN (?, ?)')->execute(['tm_rd_' . $uid, 'tm_rdx_' . $uid]); unset($GLOBALS['__settings']); }
function ts_set(int $uid, bool $on): void { if ($on) { ts_drop($uid); return; } save_setting('tm_rdx_' . $uid, '1'); db()->prepare('DELETE FROM settings WHERE name = ?')->execute(['tm_rd_' . $uid]); unset($GLOBALS['__settings']); }
/** من قرأ حتى أي وقت. تُستدعى بعد أن تفتح Microsoft المحادثة للعضو نفسه، ولا تشمل إلا زملاءه في الشركة */
function ts_seen(int $uid, int $wid, string $chat, string $me, array $raw): array
{
    $o = [];
    $add = function (string $id, string $n, int $t) use (&$o, $me) { if ($id === '' || $id === $me || $t <= 0) return; if (!isset($o[$id])) $o[$id] = ['n' => $n, 't' => 0]; if ($n !== '') $o[$id]['n'] = $n; $o[$id]['t'] = max($o[$id]['t'], $t); };
    foreach ($raw as $x) {
        if (($x['messageType'] ?? 'message') !== 'message') continue; $t = (int)strtotime((string)($x['createdDateTime'] ?? '')); $f = (array)($x['from']['user'] ?? []); $add((string)($f['id'] ?? ''), (string)($f['displayName'] ?? ''), $t);
        foreach ((array)($x['reactions'] ?? []) as $k) $add((string)($k['user']['user']['id'] ?? ''), (string)($k['user']['user']['displayName'] ?? ''), $t);
    }
    try {
        $q = db()->prepare("SELECT user_id FROM workspace_users WHERE workspace_id = ? AND status = 'active' AND user_id <> ?"); $q->execute([$wid, $uid]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $u) { $u = (int)$u; $r = ts_get($u); if (empty($r['r'][$chat]) || ts_off($u) || !($g = tm_get($u)) || (string)($g['id'] ?? '') !== $r['i']) continue; $add($r['i'], (string)($g['name'] ?? ''), (int)$r['r'][$chat]); }
    } catch (Throwable $e) { error_log('ms_seen: read'); }
    $l = []; foreach ($o as $v) $l[] = ['n' => $v['n'] !== '' ? $v['n'] : t('مستخدم غير معروف'), 't' => $v['t']]; return $l;
}
