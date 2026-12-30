<?php
/** المنصات في صفحة التعليقات: اختيار ما يظهر، ومنشورات X التي لا تعيدها خدمة التعليقات */
const CM_PF = ['facebook', 'instagram', 'twitter', 'linkedin', 'tiktok', 'youtube', 'threads', 'reddit', 'bluesky'];

/** ما اختاره المستخدم: من الرابط إن وُجد، وإلا آخر اختيار محفوظ. فارغة = كل المنصات */
function cm_pick(?string $q, string $saved): array
{
    $v = $q !== null && $q !== '' ? $q : $saved; return array_values(array_intersect(CM_PF, explode(',', $v)));
}
function cm_pick_key(): string { return 'cm_pf_' . (int)ws('id'); }
/** الاختيار بعد الضغط على منصة: تُضاف أو تُزال. كلها أو لا شيء = الكل */
function cm_pick_flip(array $pick, string $k, array $all): string
{
    $n = in_array($k, $pick, true) ? array_diff($pick, [$k]) : array_merge($pick, [$k]); $n = array_values(array_intersect(CM_PF, $n));
    return !$n || !array_diff($all, $n) ? 'all' : implode(',', $n);
}
/** حسابات قالت الخدمة إن قراءة تعليقاتها غير مفعّلة: [رقم الحساب => 1] */
function cm_off(array $meta): array
{
    $o = []; foreach ((array)($meta['failedAccounts'] ?? []) as $x) if (is_array($x) && ($x['code'] ?? '') === 'X_INBOX_NOT_ENABLED') $o[(string)($x['accountId'] ?? '')] = 1;
    foreach ((array)($meta['accountsSkipped'] ?? []) as $x) if (is_array($x) && ($x['platform'] ?? '') === 'twitter') $o[(string)($x['accountId'] ?? '')] = 1; return $o;
}
/** منشورات X من سجل النشر لكل حساب غاب عن قائمة التعليقات. العدد null = غير معروف، لا صفر. القراءة من سجل خدمة النشر، لا من X نفسها */
function cm_x_posts(Zernio $z, array $have): array
{
    $has = []; foreach ($have as $p) if (($p['platform'] ?? '') === 'twitter') $has[(string)($p['accountId'] ?? '')] = 1;
    $ac = []; foreach (ip_accounts($z, ['twitter']) as $a) if (acc_ok((string)$a['_id']) && !isset($has[(string)$a['_id']])) $ac[(string)$a['_id']] = 1; if (!$ac) return []; $o = [];
    foreach (['zernio', 'external'] as $src) {
        try { $l = (array)($z->posts(['platform' => 'twitter', 'limit' => 30, 'profileId' => zernio_profile()] + ($src === 'external' ? ['source' => 'external'] : ['status' => 'published,partial']))['posts'] ?? []); }
        catch (ZernioCold $e) { throw $e; } catch (Throwable $e) { error_log('cm_x_posts: ' . $src); continue; }
        foreach ($l as $p) foreach ((array)($p['platforms'] ?? []) as $t) {
            if (!is_array($t) || ($t['platform'] ?? '') !== 'twitter') continue; $a = is_array($t['accountId'] ?? null) ? (string)($t['accountId']['_id'] ?? '') : (string)($t['accountId'] ?? ''); $id = (string)($t['platformPostId'] ?? '');
            if (!isset($ac[$a]) || !preg_match('/^\d{5,25}$/', $id) || isset($o[$id])) continue; $pic = ''; foreach ((array)($p['mediaItems'] ?? []) as $m) if (is_array($m)) { $u = (string)($m['thumbnail'] ?? '') ?: (($m['type'] ?? '') === 'video' ? '' : (string)($m['url'] ?? '')); if (preg_match('#^https://#i', $u)) { $pic = $u; break; } }
            $o[$id] = ['id' => $id, 'accountId' => $a, 'platform' => 'twitter', 'content' => (string)(($t['customContent'] ?? '') ?: ($p['content'] ?? '')), 'picture' => $pic, 'permalink' => an_safe_url($t['platformPostUrl'] ?? '') ?: 'https://x.com/i/web/status/' . $id, 'createdTime' => (string)($t['publishedAt'] ?? $p['publishedAt'] ?? $p['createdAt'] ?? ''), 'commentCount' => null];
        }
    }
    usort($o, function ($a, $b) { return strcmp($b['createdTime'], $a['createdTime']); }); return array_slice($o, 0, 30);
}
/** القائمتان معًا، الأحدث أولًا */
function cm_join(array $posts, array $x): array
{
    if (!$x) return $posts; $i = 0; $l = array_map(function ($p) use (&$i) { return [(int)strtotime((string)($p['createdTime'] ?? '')), $i++, $p]; }, array_merge($posts, $x));
    usort($l, function ($a, $b) { return $b[0] <=> $a[0] ?: $a[1] <=> $b[1]; }); return array_column($l, 2);
}
function cm_x_say(): string { return t('قراءة تعليقات X غير مفعّلة لهذا الحساب لدى خدمة النشر، وهي خدمة مدفوعة هناك. يظهر المنشور هنا، وتعليقاته على X نفسها.'); }
