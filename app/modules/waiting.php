<?php
/** «بانتظار ردّنا»: الرسائل والتعليقات التي آخر ما فيها من العميل، الأقدم أولًا. قراءة فقط: لا يعلّم شيئًا مقروءًا ولا يستدعي الذكاء الاصطناعي */

function wq_days(): int { return 30; }
/** ما قرّر الفريق أنه لا يحتاج ردًّا: [المفتاح => وقت آخر رسالة حينها]؛ رسالة أحدث من العميل تعيده إلى القائمة */
function wq_skips(int $wid): array { return json_decode((string)setting('wq_skip_' . $wid, ''), true) ?: []; }
function wq_skip(int $wid, string $key, int $at, bool $on): void
{
    setting_json_edit('wq_skip_' . $wid, function (array $m) use ($key, $at, $on) { unset($m[$key]); if ($on) $m[$key] = min($at, time()); $old = time() - (wq_days() + 1) * 86400; return array_slice(array_filter($m, function ($t) use ($old) { return (int)$t > $old; }), -5000, null, true); /* الأقدم من مدة القائمة لا يظهر فيها أصلًا */ });
}
/** رُدّ على تعليق في هذا المنشور: يُقرأ من جديد في الفحص التالي */
function wq_forget_post(int $wid, string $post): void
{
    $c = (array)(mi_cache_get('wq.' . $wid, 7 * 86400) ?: []); if (isset($c['p'][$post])) { unset($c['p'][$post]); mi_cache_put('wq.' . $wid, $c); }
}

/** منذ متى ينتظر العميل: أول رسالة منه بعد آخر رد منا. 0 = آخر رسالة منا، أو لا رسائل */
function wq_since(array $r): int
{
    if (msg_last_dir($r) !== 'incoming') return 0;
    $ms = []; foreach ((array)($r['messages'] ?? $r['data'] ?? []) as $m) if (($t = (int)strtotime((string)($m['createdAt'] ?? ''))) > 0) $ms[] = [$t, (string)($m['direction'] ?? '')];
    $out = 0; foreach ($ms as [$t, $d]) if ($d === 'outgoing') $out = max($out, $t);
    $in = array_filter(array_map(function ($x) use ($out) { return $x[1] === 'incoming' && $x[0] >= $out ? $x[0] : 0; }, $ms));
    return $in ? min($in) : 0;
}

/** التعليقات التي تنتظر ردًّا في منشور واحد */
function wq_comments(array $list): array
{
    $o = []; $min = time() - wq_days() * 86400;
    foreach ($list as $c) {
        if (empty($c['id']) || !empty($c['from']['isOwner']) || !empty($c['isHidden'])) continue;
        $reps = array_values((array)($c['replies'] ?? [])); usort($reps, function ($a, $b) { return strcmp((string)($a['createdTime'] ?? ''), (string)($b['createdTime'] ?? '')); });
        $own = -1; foreach ($reps as $i => $r) if (!empty($r['from']['isOwner'])) $own = $i;
        $after = array_values(array_filter(array_slice($reps, $own + 1), function ($r) { return empty($r['isHidden']); }));
        if ($own >= 0 && !$after) continue; // آخر كلمة لنا
        $x = $own >= 0 ? $after[0] : $c; $at = (int)strtotime((string)($x['createdTime'] ?? '')); if ($at < $min) continue;
        $f = (array)($x['from'] ?? []);
        $o[] = ['id' => (string)$c['id'], 'who' => (string)($f['name'] ?? $f['username'] ?? ''), 'pic' => (string)($f['picture'] ?? ''), 'text' => mb_substr((string)($x['message'] ?? ''), 0, 400), 'at' => $at, 'last' => $at];
    }
    return $o;
}

/**
 * القائمة. كل محادثة تُقرأ مرة واحدة لكل رسالة جديدة ثم تُحفظ النتيجة، فالفتح الثاني سريع.
 * $budget بالثواني: ما لم يُفحص بعدها يعود في more، والصفحة تكمل بطلب آخر.
 */
/** عملاء ينتظرون ردًّا حسب آخر فحص محفوظ (خلال يوم): [ext_id => وقت أول رسالة بلا رد]. لا طلب إلى الخدمة */
function wq_leads(int $wid): array
{
    $w = (mi_cache_get('wq.' . $wid, 7 * 86400) ?: [])['w'] ?? []; return (int)($w['t'] ?? 0) > time() - 86400 && acc_allowed() === null ? (array)$w['l'] : [];
}
/** رددنا على العميل: يزول الوسم فورًا */
function wq_replied(int $wid, string $conv): void
{
    $C = mi_cache_get('wq.' . $wid, 7 * 86400) ?: []; $ext = (string)($C['w']['c'][$conv] ?? ''); if (isset($C['w']['l'][$ext])) { unset($C['w']['l'][$ext]); mi_cache_put('wq.' . $wid, $C); }
}
function wq_scan(int $wid, Zernio $z, bool $dm, bool $cm, int $budget = 15): array
{
    $t0 = time(); $min = $t0 - wq_days() * 86400; $C = (array)(mi_cache_get('wq.' . $wid, 7 * 86400) ?: []); $C += ['c' => [], 'p' => []]; $items = []; $more = 0; $errs = []; $bad = 0; $plus = false;
    $skip = wq_skips($wid); $sug = []; foreach (acr_sug_all($wid) as $x) $sug[$x['kind'] === 'dm' ? 'dm:' . $x['conv'] : 'cm:' . $x['cid']] = 1;
    $run = function (array $todo, callable $path, callable $read) use ($z, $t0, $budget, &$more, &$bad, &$errs) {
        foreach (array_chunk($todo, 8, true) as $grp) {
            if (time() - $t0 >= $budget) { $more += count($grp); continue; }
            $z->prefetch(array_map($path, array_values($grp)));
            foreach ($grp as $x) try { $read($x); } catch (Throwable $e) { $bad++; $errs['x'] = msg_err($e); }
        }
    };
    if ($dm) try {
        $r = $z->conversations(['limit' => 100, 'profileId' => zernio_profile(), 'status' => 'active']); $plus = !empty($r['pagination']['hasMore']); $meta = conv_meta_all($wid); $rows = []; $todo = [];
        foreach ((array)($r['data'] ?? []) as $c) {
            $id = (string)($c['id'] ?? ''); $acc = (string)($c['accountId'] ?? ''); $lt = (int)strtotime((string)($c['lastMessageAt'] ?? $c['updatedTime'] ?? ''));
            if ($id === '' || !acc_ok($acc) || $lt < $min || ($meta[$id]['state'] ?? '') === 'closed') continue;
            $m = $c['lastMessage'] ?? ''; $c['_t'] = trim(is_array($m) ? (string)($m['text'] ?? $m['message'] ?? '') : (string)$m); $c['_k'] = md5($lt . '|' . $c['_t']); $c['_lt'] = $lt; $rows[$id] = $c;
            if (($C['c'][$id][0] ?? '') !== $c['_k']) $todo[$id] = $c;
        }
        $run($todo, function ($c) { return ['/v1/inbox/conversations/' . rawurlencode((string)$c['id']) . '/messages', ['accountId' => (string)$c['accountId'], 'limit' => 100]]; },
            function ($c) use ($z, &$C) { $C['c'][(string)$c['id']] = [$c['_k'], wq_since($z->messages((string)$c['id'], (string)$c['accountId']))]; });
        $w = $wc = []; foreach ($rows as $id => $c) {
            $since = ($C['c'][$id][0] ?? '') === $c['_k'] ? (int)$C['c'][$id][1] : 0; if (!$since) continue;
            if (!isset($skip['dm:' . $id]) || (int)$skip['dm:' . $id] < $c['_lt']) { $x = 'ib:' . (string)($c['platform'] ?? '') . ':' . (string)($c['participantId'] ?? $id); $w[$x] = $since; $wc[$id] = $x; }
            $items[] = ['k' => 'dm', 'key' => 'dm:' . $id, 'acc' => (string)$c['accountId'], 'pf' => (string)($c['platform'] ?? ''), 'who' => (string)($c['participantName'] ?? $c['participantUsername'] ?? ''), 'pic' => (string)($c['participantPicture'] ?? ''), 'text' => mb_substr($c['_t'], 0, 400),
                'at' => $since, 'last' => $c['_lt'], 'to' => (int)($meta[$id]['assignee_id'] ?? 0), 'url' => url('inbox', ['c' => $id, 'a' => (string)$c['accountId']])];
        }
        if (acc_allowed() === null) $C['w'] = ['t' => time(), 'l' => $w, 'c' => $wc]; // لوسم «ينتظر ردًّا» في صفحة العملاء: من فحص يرى كل الحسابات فقط
    } catch (Throwable $e) { $errs['dm'] = msg_err($e); }
    if ($cm) try {
        $r = $z->commentedPosts(['limit' => 30, 'profileId' => zernio_profile()]); $plus = $plus || !empty($r['pagination']['hasMore']); $rows = []; $todo = [];
        foreach ((array)($r['data'] ?? []) as $p) {
            $id = (string)($p['id'] ?? ''); if ($id === '' || !empty($p['isAd']) || !acc_ok((string)($p['accountId'] ?? '')) || (isset($p['commentCount']) && (int)$p['commentCount'] < 1)) continue;
            $p['_n'] = (int)($p['commentCount'] ?? 0); $rows[$id] = $p; $h = $C['p'][$id] ?? null; if (!$h || $h[0] !== $p['_n'] || $h[1] < $t0 - 180) $todo[$id] = $p;
        }
        $run($todo, function ($p) { return ['/v1/inbox/comments/' . rawurlencode((string)$p['id']), ['accountId' => (string)$p['accountId'], 'limit' => 100]]; },
            function ($p) use ($z, &$C) { $C['p'][(string)$p['id']] = [$p['_n'], time(), wq_comments((array)($z->comments((string)$p['id'], (string)$p['accountId'])['comments'] ?? []))]; });
        foreach ($rows as $id => $p) foreach ((array)($C['p'][$id][2] ?? []) as $c)
            $items[] = ['k' => 'cm', 'key' => 'cm:' . $c['id'], 'acc' => (string)$p['accountId'], 'pf' => (string)($p['platform'] ?? ''), 'post' => mb_substr((string)($p['content'] ?? ''), 0, 120), 'to' => 0,
                'url' => url('comments', ['post' => $id, 'a' => (string)$p['accountId'], 'c' => $c['id']])] + $c;
    } catch (Throwable $e) { $errs['cm'] = msg_err($e); }
    $C['c'] = array_slice($C['c'], -600, null, true); $C['p'] = array_slice($C['p'], -120, null, true); $ka = []; foreach ($items as $i) $ka[$i['key']] = (string)$i['acc']; $C['a'] = array_slice(array_diff_key((array)($C['a'] ?? []), $ka) + $ka, -2000, null, true); mi_cache_put('wq.' . $wid, $C); // حساب كل عنصر: لا يُخفي عضو عنصرًا من حساب لا يراه
    $items = array_values(array_filter($items, function ($i) use ($skip) { return !isset($skip[$i['key']]) || (int)$skip[$i['key']] < (int)$i['last']; }));
    usort($items, function ($a, $b) { return $a['at'] <=> $b['at']; });
    foreach ($items as &$i) { $i['sug'] = isset($sug[$i['key']]) ? 1 : 0; $i['late'] = $i['k'] === 'dm' && in_array($i['pf'], ['facebook', 'instagram', 'whatsapp'], true) && $i['last'] < $t0 - 86400 ? 1 : 0; } unset($i);
    if ($items) unset($errs['x']); // فشل جزئي: يكفي سطر «تعذّر فحص …»
    return ['items' => $items, 'more' => $more, 'bad' => $bad, 'plus' => $plus, 'errs' => array_values(array_unique($errs))];
}
