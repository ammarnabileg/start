<?php
/* تنقل البريد: عدادات المجلدات، والمجلدات المثبتة لكل مستخدم وصندوق */
const MN_RX = '/^[A-Za-z0-9_=-]{20,400}$/';
function mn_key(int $uid, array $bx): string { return $uid . '|' . $bx['id'] . '|' . $bx['em']; }
function mn_pins(int $uid, array $bx): array
{
    $l = json_decode((string)setting('mi_pins_' . $uid, ''), true) ?: []; $o = [];
    foreach ((array)($l[mn_key($uid, $bx)] ?? []) as $f) if (is_array($f) && preg_match(MN_RX, (string)($f['i'] ?? ''))) $o[] = ['i' => (string)$f['i'], 'n' => mb_substr((string)($f['n'] ?? ''), 0, 80)];
    return $o;
}
function mn_pin(int $uid, array $bx, string $id, string $name, bool $on): array
{
    if (!preg_match(MN_RX, $id)) throw new RuntimeException(t('طلب غير صحيح.')); $name = mb_substr(trim(mb_scrub($name, 'UTF-8')), 0, 80); $k = mn_key($uid, $bx); $full = false;
    setting_json_edit('mi_pins_' . $uid, function (array $l) use ($k, $id, $name, $on, &$full) { $c = array_values(array_filter((array)($l[$k] ?? []), function ($f) use ($id) { return ($f['i'] ?? '') !== $id; })); if ($on) { if (count($c) >= 10) { $full = true; return $l; } $c[] = ['i' => $id, 'n' => $name]; } $l[$k] = $c; return $l; });
    if ($full) throw new RuntimeException(t('يمكنك تثبيت 10 مجلدات. ألغِ تثبيت أحدها أولًا.')); unset($GLOBALS['__settings']); return mn_pins($uid, $bx);
}
function mn_batch(array $bx, array $rq): array
{
    $tok = uc_ms_access($bx['id'], $bx['em']); $o = []; $q = []; foreach ($rq as $k => $u) $q[] = ['id' => (string)$k, 'method' => 'GET', 'url' => $u];
    foreach (array_chunk($q, 20) as $c) foreach ((array)(uc_ms_graph('POST', '/$batch', $tok, ['requests' => $c])['responses'] ?? []) as $r) if ((int)($r['status'] ?? 0) === 200) $o[(string)$r['id']] = (array)($r['body'] ?? []);
    return $o;
}
/** غير المقروء في كل مجلد، وعدد المسودات. المجلد الذي تعذّر عدّه لا يظهر له رقم */
function mn_counts(int $uid, array $bx): array
{
    $ck = 'mncnt|' . mn_key($uid, $bx); $c = mi_cache_get($ck, 45); if (is_array($c)) return $c;
    $root = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])) . '/mailFolders/'; $rq = []; foreach (['inbox', 'drafts', 'archive', 'junkemail'] as $f) $rq[$f] = $root . $f . '?$select=unreadItemCount,totalItemCount';
    foreach (mn_pins($uid, $bx) as $n => $f) $rq['x' . $n] = $root . rawurlencode($f['i']) . '?$select=unreadItemCount'; $rq['new'] = $root . 'inbox/messages?$top=10&$orderby=receivedDateTime%20desc&$select=id,subject,from,receivedDateTime'; $pins = mn_pins($uid, $bx); $o = [];
    foreach (mn_batch($bx, $rq) as $k => $b) { if ($k === 'new') { foreach ((array)($b['value'] ?? []) as $x) { $w = mi_who((array)($x['from'] ?? [])); if (strcasecmp($w['e'], $bx['em']) !== 0) $o['new'][] = ['id' => (string)($x['id'] ?? ''), 'ts' => (int)strtotime((string)($x['receivedDateTime'] ?? '')), 'n' => mb_substr($w['n'], 0, 60), 's' => mb_substr((string)($x['subject'] ?? ''), 0, 120)]; } continue; } $n = (int)($b[$k === 'drafts' ? 'totalItemCount' : 'unreadItemCount'] ?? 0); $o[$k[0] === 'x' ? 'x:' . $pins[(int)substr($k, 1)]['i'] : $k] = $n; }
    mi_cache_put($ck, $o); return $o;
}
/** مجلدات المستخدم الأخرى: الرئيسية وما داخل الوارد */
function mn_folders(array $bx): array
{
    $root = uc_ms_root(uc_mail_get($bx['id'], $bx['em'])) . '/mailFolders'; $s = '$top=100&$select=id,displayName,unreadItemCount'; $rq = ['all' => $root . '?' . $s, 'in' => $root . '/inbox/childFolders?' . $s];
    foreach (array_merge(MI_FOLDERS, ['outbox', 'conversationhistory']) as $f) $rq[$f] = $root . '/' . $f . '?$select=id';
    $r = mn_batch($bx, $rq); if (!isset($r['all'])) throw new RuntimeException(t('تعذّر جلب المجلدات من Microsoft. حاول مرة أخرى.')); $no = []; foreach ($r as $k => $b) if (!in_array($k, ['all', 'in'], true) && !empty($b['id'])) $no[(string)$b['id']] = 1; $o = [];
    foreach (['all', 'in'] as $k) foreach ((array)($r[$k]['value'] ?? []) as $f) { $i = (string)($f['id'] ?? ''); if (isset($no[$i]) || !preg_match(MN_RX, $i)) continue; $no[$i] = 1; $o[] = ['i' => $i, 'n' => mb_substr((string)($f['displayName'] ?? ''), 0, 80), 'c' => (int)($f['unreadItemCount'] ?? 0)]; }
    return $o;
}
