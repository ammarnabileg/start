<?php
/**
 * ردود تلقائية بالذكاء الاصطناعي على التعليقات (بدل النص الثابت).
 * أتمتة Zernio بتقبل نص ثابت بس، فالقاعدة دي بتتخزن عندنا والمنصة بتشغلها:
 * بتقرا التعليقات الجديدة على منشورات الحساب، وترد رد عام من قاعدة معرفة الشركة (نفس مولّد «الرد الذكي»).
 * الجديد بس: أي تعليق اتكتب قبل تشغيل القاعدة مابيترّدش عليه. وكل تعليق بيترد عليه مرة واحدة (سجل مشترك مع الرد الذكي).
 */

function acr_all(int $wid): array
{
    $r = json_decode((string)setting('acr_' . $wid, ''), true);
    return is_array($r) ? array_values($r) : [];
}

function acr_save(int $wid, array $rules): void
{
    save_setting('acr_' . $wid, json_encode(array_values($rules), JSON_UNESCAPED_UNICODE));
}

function acr_get(int $wid, string $id): ?array
{
    foreach (acr_all($wid) as $r) if (($r['id'] ?? '') === $id) return $r;
    return null;
}

function acr_put(int $wid, array $rule): void
{
    $all = acr_all($wid); $hit = false;
    foreach ($all as $i => $r) if (($r['id'] ?? '') === $rule['id']) { $all[$i] = $rule; $hit = true; }
    if (!$hit) $all[] = $rule;
    acr_save($wid, $all);
}

function acr_delete(int $wid, string $id): void
{
    acr_save($wid, array_filter(acr_all($wid), function ($r) use ($id) { return ($r['id'] ?? '') !== $id; }));
}

function acr_is_id(string $id): bool { return strncmp($id, 'ai_', 3) === 0; }

/** نفس شكل أتمتة Zernio عشان تتعرض في نفس القائمة */
function acr_as_item(array $r): array
{
    return ['id' => $r['id'], '_id' => $r['id'], 'ai' => (($r['mode'] ?? 'ai') === 'ai' ? 1 : 0), 'local' => 1, 'name' => (string)$r['name'], 'platform' => (string)$r['plat'], 'accountId' => (string)$r['acc'],
        'accountName' => (string)($r['acc_name'] ?? ''), 'platformPostId' => (string)($r['post'] ?? ''), 'keywords' => (array)($r['kw'] ?? []), 'matchMode' => (string)($r['match'] ?? 'contains'),
        'isActive' => !empty($r['on']), 'trigger' => (($r['trig'] ?? '') === 'dm' ? 'dm' : 'comment'), 'commentReply' => (string)($r['reply'] ?? ''), 'dmMessage' => (string)((($r['trig'] ?? '') === 'dm') ? ($r['text'] ?? '') : ($r['dtext'] ?? '')), 'dmAi' => (($r['dmode'] ?? '') === 'ai' ? 1 : 0), 'dmInstructions' => (string)($r['dins'] ?? ''), 'instructions' => (string)($r['ins'] ?? ''),
        'stats' => ['triggered' => (int)($r['n'] ?? 0), 'dmsSent' => 0, 'dmsFailed' => 0], 'recentLogs' => array_reverse((array)($r['log'] ?? []))];
}

function acr_match(array $r, string $tx): bool
{
    $kw = array_filter(array_map('trim', (array)($r['kw'] ?? []))); if (!$kw) return true; // أي تعليق
    $t = mb_strtolower($tx); $m = (string)($r['match'] ?? 'contains');
    foreach ($kw as $k) {
        $k = mb_strtolower($k);
        if ($m === 'exact' && trim($t) === $k) return true;
        if ($m === 'word' && preg_match('/(^|[^\p{L}\p{N}])' . preg_quote($k, '/') . '([^\p{L}\p{N}]|$)/u', $t)) return true;
        if ($m === 'contains' && mb_strpos($t, $k) !== false) return true;
    }
    return false;
}

/** التشغيل: لحد $max رد في المرة (اللي فاضل بيتعمل في المرة الجاية) */
function acr_tick(int $wid, Zernio $z, int $max = 15): int
{
    if (function_exists('ai_lock') && !ai_lock('reply', $wid, 5)) return 0;
    try { return acr_tick_run($wid, $z, $max); } finally { if (function_exists('ai_unlock')) ai_unlock('reply', $wid); }
}

function acr_tick_run(int $wid, Zernio $z, int $max = 15): int
{
    $all0 = array_values(array_filter(acr_all($wid), function ($r) { return !empty($r['on']); }));
    $dmRules = array_values(array_filter($all0, function ($r) { return ($r['trig'] ?? '') === 'dm'; }));
    $rules = array_values(array_filter($all0, function ($r) { return ($r['trig'] ?? '') !== 'dm'; }));
    $nd = $dmRules ? acr_dm_run($wid, $z, $dmRules, $max) : 0; $max -= $nd;
    if (!$rules || $max < 1) return $nd;
    if (!function_exists('ai_decide') || !function_exists('ai_reply_cfg')) return 0;
    $cfg = ai_reply_cfg($wid); $n = 0;
    $done = json_decode((string)setting('ai_replied_' . $wid, ''), true) ?: [];
    try { $posts = $z->commentedPosts(['limit' => 15, 'profileId' => zernio_profile()])['data'] ?? []; } catch (Throwable $e) { return 0; }
    $changed = [];
    foreach ($rules as $rule) {
        foreach ($posts as $p) {
            if ($n >= $max) break 2;
            $pid = (string)($p['id'] ?? ''); $acc = (string)($p['accountId'] ?? '');
            if ($pid === '' || $acc !== (string)$rule['acc']) continue;
            if (!empty($rule['post']) && !in_array((string)$rule['post'], [(string)($p['platformPostId'] ?? ''), $pid], true)) continue;
            try { $list = $z->comments($pid, $acc); } catch (Throwable $e) { continue; }
            foreach ((array)($list['comments'] ?? $list['data'] ?? []) as $c) {
                if ($n >= $max) break;
                $cid = (string)($c['id'] ?? ''); $tx = trim((string)($c['message'] ?? ''));
                if ($cid === '' || $tx === '' || !empty($c['from']['isOwner']) || !($c['canReply'] ?? true)) continue;
                $k = 'cm:' . $cid; if (isset($done[$k])) continue;
                // الجديد بس: التعليق لازم يكون اتكتب بعد ما القاعدة اتشغلت
                $ts = function_exists('ai_ts') ? (int)ai_ts($c['createdTime'] ?? $c['createdAt'] ?? null) : (int)strtotime((string)($c['createdTime'] ?? $c['createdAt'] ?? ''));
                if (!$ts || $ts < max((int)($rule['since'] ?? time()), time() - 3 * 86400)) continue; // قديم على القاعدة دي بس، ممكن قاعدة تانية ترد
                if (array_filter((array)($c['replies'] ?? []), function ($r) { return !empty($r['from']['isOwner']); })) { $done[$k] = 1; continue; }
                if (!acr_match($rule, $tx)) continue;
                try {
                    $hist = trim((string)($rule['ins'] ?? '')) !== '' ? t('تعليمات صاحب الصفحة للرد: %s', (string)$rule['ins']) : '';
                    if (($rule['mode'] ?? 'ai') === 'fixed') { $d = ['action' => 'reply', 'reply' => (string)($rule['reply'] ?? '')]; $rt = trim($d['reply']); }
                    else { $d = ai_decide($wid, $cfg, $tx, 'comment', $hist);
                    $rt = function_exists('ai_sign') ? ai_sign($cfg, trim((string)$d['reply'], " \n\"'«»")) : trim((string)$d['reply']); }
                    // الرسالة الخاصة (إنستجرام وفيسبوك)
                    $dmode = (string)($rule['dmode'] ?? 'none'); $dt = '';
                    if (($d['action'] ?? '') !== 'handoff' && in_array((string)($rule['plat'] ?? ''), ['instagram', 'facebook'], true) && function_exists('ip_private_reply')) {
                        if ($dmode === 'fixed') $dt = trim((string)($rule['dtext'] ?? ''));
                        elseif ($dmode === 'ai') { $d2 = ai_decide($wid, $cfg, $tx, 'message', trim((string)($rule['dins'] ?? '')) !== '' ? t('تعليمات صاحب الصفحة للرد: %s', (string)$rule['dins']) : ''); if (($d2['action'] ?? '') !== 'handoff') $dt = function_exists('ai_sign') ? ai_sign($cfg, trim((string)$d2['reply'], " \n\"'«»")) : trim((string)$d2['reply']); }
                        if ($dt !== '') { try { ip_private_reply($z, $pid, $cid, $acc, $dt); } catch (Throwable $e) { error_log('acr pm: ' . $e->getMessage()); $dt = ''; } }
                    }
                    if ($rt === '' && $dt !== '') { $done[$k] = 1; $rule['n'] = (int)($rule['n'] ?? 0) + 1; $rule['log'][] = ['at' => time(), 'who' => (string)($c['from']['name'] ?? ''), 'in' => mb_substr($tx, 0, 200), 'out' => mb_substr('✉ ' . $dt, 0, 300), 'st' => 'sent']; $rule['log'] = array_slice((array)$rule['log'], -30); $changed[$rule['id']] = $rule; $n++; continue; }
                    if (($d['action'] ?? '') === 'handoff' || $rt === '') { $done[$k] = 1; $rule['log'][] = ['at' => time(), 'who' => (string)($c['from']['name'] ?? ''), 'in' => mb_substr($tx, 0, 200), 'out' => '', 'st' => 'handoff']; $rule['log'] = array_slice($rule['log'], -30); $changed[$rule['id']] = $rule; continue; }
                    $z->replyComment($pid, $acc, $rt, $cid); $done[$k] = 1;
                    if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $rt, 'p:' . $pid);
                    log_activity('ai.auto_comment', $cid);
                    $rule['n'] = (int)($rule['n'] ?? 0) + 1;
                    $rule['log'][] = ['at' => time(), 'who' => (string)($c['from']['name'] ?? ''), 'in' => mb_substr($tx, 0, 200), 'out' => mb_substr($rt, 0, 300), 'st' => 'sent'];
                    $rule['log'] = array_slice((array)$rule['log'], -30);
                    $changed[$rule['id']] = $rule; $n++;
                } catch (Throwable $e) { error_log('acr: ' . $e->getMessage()); $fk = 'cf:' . $cid; $done[$fk] = (int)($done[$fk] ?? 0) + 1; if ($done[$fk] >= 3) $done[$k] = 1; if ($done[$fk] > 1) { $fails = ($fails ?? 0) + 1; if ($fails >= 3) break 3; continue; } $rule['log'][] = ['at' => time(), 'who' => (string)($c['from']['name'] ?? ''), 'in' => mb_substr($tx, 0, 200), 'out' => mb_substr($e->getMessage(), 0, 200), 'st' => 'failed']; $rule['log'] = array_slice((array)$rule['log'], -30); $changed[$rule['id']] = $rule; $fails = ($fails ?? 0) + 1; if ($fails >= 3) break 3; }
            }
        }
    }
    save_setting('ai_replied_' . $wid, json_encode(array_slice($done, -1500, null, true)));
    $n += $nd;
    if ($changed) { $all = acr_all($wid); foreach ($all as $i => $r) if (isset($changed[$r['id']])) { $cur = $changed[$r['id']]; $r['n'] = $cur['n'] ?? ($r['n'] ?? 0); $r['log'] = $cur['log'] ?? ($r['log'] ?? []); $all[$i] = $r; } acr_save($wid, $all); } // التعديلات اللي حصلت أثناء التشغيل (كلمات، تعليمات، since) تفضل
    return $n;
}


/** منصات تدعم الرد على الرسائل الخاصة */
function acr_dm_platforms(): array
{
    return ['whatsapp', 'instagram', 'facebook', 'telegram', 'twitter', 'bluesky', 'reddit'];
}

/** الرد على الرسائل الخاصة: نفس إعدادات التعليقات (الحساب، الكلمات، طريقة المطابقة، نص ثابت أو ذكاء اصطناعي) */
function acr_dm_run(int $wid, Zernio $z, array $rules, int $max): int
{
    $needAi = (bool)array_filter($rules, function ($r) { return ($r['mode'] ?? 'ai') === 'ai'; });
    if ($needAi && (!function_exists('ai_decide') || !function_exists('ai_reply_cfg'))) $rules = array_values(array_filter($rules, function ($r) { return ($r['mode'] ?? 'ai') !== 'ai'; }));
    if (!$rules) return 0;
    $cfg = $needAi && function_exists('ai_reply_cfg') ? ai_reply_cfg($wid) : [];
    $done = json_decode((string)setting('acr_dm_done_' . $wid, ''), true) ?: [];
    try { $conv = $z->conversations(['limit' => 30, 'profileId' => zernio_profile()])['data'] ?? []; } catch (Throwable $e) { return 0; }
    $n = 0; $changed = [];
    foreach ($conv as $c) {
        if ($n >= $max) break;
        $id = (string)($c['id'] ?? ''); $acc = (string)($c['accountId'] ?? '');
        $m = $c['lastMessage'] ?? ''; $m = trim(is_array($m) ? (string)($m['text'] ?? $m['message'] ?? '') : (string)$m);
        if ($id === '' || $acc === '' || $m === '') continue;
        $lt = function_exists('ai_ts') ? (int)ai_ts($c['lastMessageAt'] ?? $c['updatedTime'] ?? null) : (int)strtotime((string)($c['lastMessageAt'] ?? $c['updatedTime'] ?? ''));
        $k = $id . ':' . md5($m . '|' . $lt); if (isset($done[$k])) continue;
        foreach ($rules as $rule) {
            if ((string)$rule['acc'] !== $acc) continue;
            if (!$lt || $lt < max((int)($rule['since'] ?? time()), time() - 86400)) continue; // الجديد فقط من وقت تشغيل القاعدة، ولا نردّ على ما مرّ عليه أكثر من يوم
            if (!acr_match($rule, $m)) continue;
            $who = (string)($c['participantName'] ?? '');
            try {
                // آخر رسالة لازم تكون من العميل
                $ms = []; try { $mr = $z->messages($id, $acc); $ms = $mr['messages'] ?? ($mr['data'] ?? []); } catch (Throwable $e) {}
                $last = ''; $hist = [];
                foreach ((array)$ms as $x) { $tx = trim((string)($x['message'] ?? $x['text'] ?? '')); if ($tx === '') continue; $last = (string)($x['direction'] ?? ''); $hist[] = ($last === 'outgoing' ? 'Us: ' : 'Customer: ') . mb_substr($tx, 0, 400); }
                if ($ms && $last === 'outgoing') { $done[$k] = 1; break; }
                if (($rule['mode'] ?? 'ai') === 'fixed') { $rt = trim((string)($rule['text'] ?? '')); $st = $rt === '' ? 'handoff' : 'sent'; }
                else {
                    $ins = trim((string)($rule['ins'] ?? '')) !== '' ? t('تعليمات صاحب الصفحة للرد: %s', (string)$rule['ins']) . "\n" : '';
                    $d = ai_decide($wid, $cfg, $m, 'message', $ins . implode("\n", array_slice($hist, -7, 6)));
                    $rt = function_exists('ai_sign') ? ai_sign($cfg, trim((string)$d['reply'], " \n\"'«»")) : trim((string)$d['reply']);
                    $st = (($d['action'] ?? '') === 'handoff' || $rt === '') ? 'handoff' : 'sent';
                }
                if ($st === 'sent') { $z->sendMessage($id, $acc, $rt); if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $rt, 'c:' . $id); log_activity('ai.auto_reply', $id); $rule['n'] = (int)($rule['n'] ?? 0) + 1; $n++; }
                $done[$k] = 1;
                $rule['log'][] = ['at' => time(), 'who' => $who, 'in' => mb_substr($m, 0, 200), 'out' => $st === 'sent' ? mb_substr($rt, 0, 300) : '', 'st' => $st];
                $rule['log'] = array_slice((array)$rule['log'], -30); $changed[$rule['id']] = $rule;
                foreach ($rules as $i => $r2) if ($r2['id'] === $rule['id']) $rules[$i] = $rule;
            } catch (Throwable $e) {
                error_log('acr dm: ' . $e->getMessage()); $done[$k] = 1;
                $rule['log'][] = ['at' => time(), 'who' => $who, 'in' => mb_substr($m, 0, 200), 'out' => mb_substr($e->getMessage(), 0, 200), 'st' => 'failed'];
                $rule['log'] = array_slice((array)$rule['log'], -30); $changed[$rule['id']] = $rule;
            }
            break; // قاعدة واحدة بس لكل رسالة
        }
    }
    save_setting('acr_dm_done_' . $wid, json_encode(array_slice($done, -1500, null, true)));
    if ($changed) { $all = acr_all($wid); foreach ($all as $i => $r) if (isset($changed[$r['id']])) { $all[$i]['n'] = $changed[$r['id']]['n'] ?? ($r['n'] ?? 0); $all[$i]['log'] = $changed[$r['id']]['log']; } acr_save($wid, $all); }
    return $n;
}
