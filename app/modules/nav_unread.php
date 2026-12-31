<?php
/** عدد غير المقروء بجانب «البريد» و«Teams» في القائمة. ما تعذّر عدّه يعود null فلا يظهر له رقم */
function nu_mail(int $uid, int $wid, bool $now): ?int
{
    $l = mi_all($uid, $wid); if (!$l) return null; $n = 0; $ok = false; $seen = [];
    foreach (array_slice($l, 0, 10) as $bx) {
        $a = strtolower($bx['em']); if (isset($seen[$a])) continue; $seen[$a] = 1; $k = 'nun|' . mn_key($uid, $bx); $c = mi_cache_get($k, $now ? 5 : 60); // العنوان نفسه شخصيًا ومشتركًا صندوق واحد
        if (!is_array($c)) {
            try { $r = mn_batch($bx, ['i' => uc_ms_root(uc_mail_get($bx['id'], $bx['em'])) . '/mailFolders/inbox?$select=unreadItemCount']); $c = isset($r['i']['unreadItemCount']) ? ['n' => (int)$r['i']['unreadItemCount']] : ['n' => null]; }
            catch (Throwable $e) { error_log('nav_unread: mail ' . get_class($e) . ' ' . (int)$e->getCode() . ' ' . basename($e->getFile()) . ':' . $e->getLine()); $c = ['n' => null]; }
            mi_cache_put($k, $c);
        }
        if ($c['n'] !== null) { $n += $c['n']; $ok = true; }
    }
    return $ok ? $n : null;
}
/** معرّفات المحادثات غير المقروءة: المتصفح يستبعد منها ما كتمه المستخدم. null = لا ربط، وfalse = تعذّرت القراءة فيظهر ذلك بدل صمت */
function nu_teams(int $uid, bool $now)
{
    if (!tm_get($uid)) return null; $k = 'nut|' . $uid; $c = mi_cache_get($k, $now ? 5 : 30); if (is_array($c)) return $c['l'] ?? false;
    try {
        $m = tm_access($uid); $o = []; $rs = [];
        foreach ((array)(tm_api($m, 'GET', '/me/chats?$top=40&$expand=lastMessagePreview&$orderby=' . rawurlencode('lastMessagePreview/createdDateTime desc'))['value'] ?? []) as $x) {
            $l = (array)($x['lastMessagePreview'] ?? []); $d = strtotime((string)($l['createdDateTime'] ?? '')); $rd = strtotime((string)($x['viewpoint']['lastMessageReadDateTime'] ?? '')); $rs[(string)($x['id'] ?? '')] = (int)$rd;
            if ($d && empty($x['viewpoint']['isHidden']) && ($m['id'] === '' || (string)($l['from']['user']['id'] ?? '') !== $m['id']) && (!$rd || $rd < $d)) $o[] = (string)$x['id'];
        }
        ts_keep($uid, $m['id'], $rs);
    } catch (Throwable $e) { error_log('nav_unread: teams ' . get_class($e) . ' ' . (int)$e->getCode() . ' ' . basename($e->getFile()) . ':' . $e->getLine()); $o = false; }
    mi_cache_put($k, ['l' => $o]); return $o;
}
