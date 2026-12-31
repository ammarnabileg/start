<?php
/** عدد غير المقروء بجانب «البريد» و«Teams» في القائمة. ما تعذّر عدّه يعود null فلا يظهر له رقم */
/** سبب الفشل رقمًا أو رمزًا فقط، بلا نص من رد Microsoft */
function nu_why(Throwable $e): string
{
    for ($x = $e; $x; $x = $x->getPrevious()) if (preg_match('/AADSTS\d+|^Microsoft \d+|invalid_(?:grant|client)/', $x->getMessage(), $m)) return $m[0];
    return get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine();
}
/** السبب نفسه يُسجَّل مرة كل ست ساعات لا مع كل طلب */
function nu_log(string $k, string $why): void
{
    if (mi_cache_get('nul|' . $k, 21600) === $why) return; mi_cache_put('nul|' . $k, $why); error_log('nav_unread: ' . strtok($k, '|') . ' ' . $why);
}
/** يحتاج إلى إعادة ربط أو صلاحية، فالمحاولة كل دقيقة لا تفيد */
function nu_hard(string $why): bool { return (bool)preg_match('/^(Microsoft 40[13]|invalid_|AADSTS(?!90033|90055|50196))/', $why); }
/**
 * قراءة محفوظة: الفشل المؤقت يُبقي آخر قيمة معروفة ساعة، والمحاولات تتباعد من دقيقة إلى ربع ساعة (ساعة إن لزم إعادة الربط).
 * $sig بصمة الربط: يتغير الربط فتُعاد المحاولة فورًا. القيمة null = غير معروفة، وhard = يلزم إجراء من المستخدم
 */
function nu_keep(string $k, int $ttl, callable $sig, callable $read): array
{
    $c = mi_cache_get($k, 604800); if (!is_array($c)) $c = ['v' => null, 'at' => 0, 'f' => 0]; $t = time();
    if (!$c['f'] && $c['at'] > $t - $ttl) return ['v' => $c['v'], 'hard' => false];
    if (!$c['f'] || $c['u'] <= $t || $c['s'] !== $sig()) {
        $w0 = $GLOBALS['__ms_wait'] ?? null; $GLOBALS['__ms_wait'] = 8; // رقم في القائمة لا يحجز الخادم نصف دقيقة
        try { $c = ['v' => $read(), 'at' => time(), 'f' => 0]; mi_cache_put($k, $c); return ['v' => $c['v'], 'hard' => false]; }
        catch (Throwable $e) {
            $w = nu_why($e); $h = nu_hard($w); $c['f']++; $c['h'] = $h; $c['s'] = $sig(); $c['u'] = time() + ($h ? 3600 : min(900, 60 * 2 ** min(4, $c['f'] - 1)));
            mi_cache_put($k, $c); nu_log($k, $w);
        } finally { if ($w0 === null) unset($GLOBALS['__ms_wait']); else $GLOBALS['__ms_wait'] = $w0; }
    }
    return ['v' => !$c['h'] && $c['at'] > $t - 3600 ? $c['v'] : null, 'hard' => $c['h']];
}
/** رمز ألغته Microsoft قبل موعده يُرفض حتى ينتهي: يُجدَّد مرة واحدة ثم تُعاد القراءة */
function nu_retry(callable $get, callable $expire)
{
    try { return $get(); } catch (Throwable $e) { if (nu_why($e) !== 'Microsoft 401') throw $e; $expire(); return $get(); }
}
function nu_mail(int $uid, int $wid, bool $now): ?int
{
    $l = mi_all($uid, $wid); if (!$l) return null; $n = 0; $ok = false; $seen = []; $t0 = microtime(true);
    foreach (array_slice($l, 0, 10) as $bx) {
        $a = strtolower($bx['em']); if (isset($seen[$a])) continue; $seen[$a] = 1; // العنوان نفسه شخصيًا ومشتركًا صندوق واحد
        if (microtime(true) - $t0 > 15) break;
        $r = nu_keep('mail|' . mn_key($uid, $bx), $now ? 5 : 60, function () use ($bx) { return md5((string)(uc_mail_get($bx['id'], $bx['em'])['refresh'] ?? '')); }, function () use ($bx) {
            return nu_retry(function () use ($bx) {
                $j = uc_ms_graph('GET', uc_ms_root(uc_mail_get($bx['id'], $bx['em'])) . '/mailFolders/inbox?$select=unreadItemCount', uc_ms_access($bx['id'], $bx['em']));
                if (!isset($j['unreadItemCount'])) throw new RuntimeException('Microsoft 0'); return (int)$j['unreadItemCount'];
            }, function () use ($bx) { uc_mail_edit($bx['id'], function ($l) use ($bx) { foreach ($l as $i => $x) if (strcasecmp((string)$x['email'], $bx['em']) === 0) $l[$i]['exp'] = 0; return $l; }); });
        });
        if ($r['v'] !== null) { $n += (int)$r['v']; $ok = true; }
    }
    return $ok ? $n : null;
}
/** معرّفات المحادثات غير المقروءة: المتصفح يستبعد منها ما كتمه المستخدم. null = لا ربط أو تعذّر مؤقت، وfalse = يلزم إعادة الربط أو صلاحية فتظهر علامة بدل صمت */
function nu_teams(int $uid, bool $now)
{
    $m0 = tm_get($uid); if (!$m0) return null;
    $r = nu_keep('teams|' . $uid . '|' . md5((string)($m0['id'] ?? '')), $now ? 5 : 30, function () use ($uid) { return md5((string)(tm_get($uid)['refresh'] ?? '')); }, function () use ($uid) {
        return nu_retry(function () use ($uid) {
            $m = tm_access($uid); $o = []; $rs = [];
            foreach ((array)(uc_ms_graph('GET', '/me/chats?$top=40&$expand=lastMessagePreview&$orderby=' . rawurlencode('lastMessagePreview/createdDateTime desc'), $m['access'])['value'] ?? []) as $x) {
                $l = (array)($x['lastMessagePreview'] ?? []); $d = strtotime((string)($l['createdDateTime'] ?? '')); $rd = strtotime((string)($x['viewpoint']['lastMessageReadDateTime'] ?? '')); $rs[(string)($x['id'] ?? '')] = (int)$rd;
                if ($d && empty($x['viewpoint']['isHidden']) && ($m['id'] === '' || (string)($l['from']['user']['id'] ?? '') !== $m['id']) && (!$rd || $rd < $d)) $o[] = (string)$x['id'];
            }
            ts_keep($uid, $m['id'], $rs); return $o;
        }, function () use ($uid) { if ($m = tm_get($uid)) { $m['exp'] = 0; tm_put($uid, $m); } });
    });
    return $r['v'] ?? ($r['hard'] ? false : null);
}
