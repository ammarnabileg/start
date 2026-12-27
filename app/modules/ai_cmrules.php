<?php
/**
 * قواعد الرد التلقائي المحفوظة لدينا (نص ثابت أو بالذكاء الاصطناعي) على التعليقات والرسائل الخاصة.
 * أتمتة Zernio تقبل نصًا ثابتًا فقط، فهذه القواعد تُخزَّن عندنا وتشغّلها المنصة نفسها.
 * الجديد فقط: ما كُتب قبل تشغيل القاعدة لا يُرَدّ عليه. وكل تعليق يُرَدّ عليه مرة واحدة (سجل مشترك مع الرد الذكي).
 * كل كتابة تمرّ من acr_edit (قفل على الصف) حتى لا يمحو التشغيل الدوري تعديلًا حُفظ من الصفحة، ولا العكس.
 */

function acr_all(int $wid): array
{
    $r = json_decode((string)setting('acr_' . $wid, ''), true);
    return is_array($r) ? array_values($r) : [];
}

/** تعديل القواعد تحت قفل: $fn تستلم القواعد المحفوظة الآن وتعيد القواعد الجديدة */
function acr_edit(int $wid, callable $fn): array
{
    return setting_json_edit('acr_' . $wid, function (array $all) use ($fn) { return array_values($fn(array_values($all))); });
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

/** ما يكتبه التشغيل وحده: حفظ الصفحة لا يعيده إلى الوراء */
function acr_counters(): array { return ['n', 'log', 'ds', 'df', 'pp', 'np']; }

function acr_put(int $wid, array $rule): void
{
    acr_edit($wid, function (array $all) use ($rule) {
        foreach ($all as $i => $r) if (($r['id'] ?? '') === $rule['id']) {
            foreach (acr_counters() as $k) if (isset($r[$k])) $rule[$k] = $r[$k];
            $all[$i] = $rule; return $all;
        }
        $all[] = $rule; return $all;
    });
}

/** تشغيل/إيقاف؛ يعيد القاعدة بعد التعديل، أو null لو لم تعد موجودة */
function acr_set_on(int $wid, string $id, bool $on): ?array
{
    $hit = null;
    acr_edit($wid, function (array $all) use ($id, $on, &$hit) {
        foreach ($all as $i => $r) if (($r['id'] ?? '') === $id) $all[$i] = $hit = acr_on($r, $on);
        return $all;
    });
    return $hit;
}

/** التشغيل من جديد = الجديد من الآن فقط */
function acr_on(array $r, bool $on): array
{
    if ($on && empty($r['on'])) $r['since'] = time();
    $r['on'] = $on ? 1 : 0;
    return $r;
}

function acr_delete(int $wid, string $id): bool
{
    $hit = false;
    acr_edit($wid, function (array $all) use ($id, &$hit) {
        return array_filter($all, function ($r) use ($id, &$hit) { if (($r['id'] ?? '') !== $id) return true; $hit = true; return false; });
    });
    return $hit;
}

function acr_is_id(string $id): bool { return strncmp($id, 'ai_', 3) === 0; }

/** نفس شكل أتمتة Zernio حتى تُعرض في القائمة نفسها */
function acr_as_item(array $r): array
{
    $dm = ($r['trig'] ?? '') === 'dm';
    return ['id' => $r['id'], '_id' => $r['id'], 'ai' => (($r['mode'] ?? 'ai') === 'ai' ? 1 : 0), 'local' => 1, 'name' => (string)$r['name'], 'platform' => (string)$r['plat'], 'accountId' => (string)$r['acc'],
        'accountName' => (string)($r['acc_name'] ?? ''), 'platformPostId' => (string)($r['post'] ?? ''), 'keywords' => (array)($r['kw'] ?? []), 'matchMode' => (string)($r['match'] ?? 'contains'),
        'isActive' => !empty($r['on']), 'trigger' => $dm ? 'dm' : 'comment', 'commentReply' => (string)($r['reply'] ?? ''), 'dmMessage' => (string)($dm ? ($r['text'] ?? '') : ($r['dtext'] ?? '')), 'dmAi' => (($r['dmode'] ?? '') === 'ai' ? 1 : 0), 'dmInstructions' => (string)($r['dins'] ?? ''), 'instructions' => (string)($r['ins'] ?? ''),
        // قواعد الرسائل: كل ردّ رسالة خاصة، فالقديم المسجّل في n صحيح لها. وقواعد التعليقات لم تكن تعدّ الخاص قبل ds
        'stats' => ['triggered' => (int)($r['n'] ?? 0), 'dmsSent' => (int)($r['ds'] ?? ($dm ? ($r['n'] ?? 0) : 0)), 'dmsFailed' => (int)($r['df'] ?? 0), 'uniqueContacts' => (int)($r['np'] ?? 0)], 'recentLogs' => array_reverse((array)($r['log'] ?? []))];
}

/** توحيد الكتابة العربية؛ يطابق norm في assets/automations.js حتى تصدق تجربة الصفحة */
function acr_norm(string $t): string
{
    $t = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', mb_strtolower($t)) ?? $t;
    return trim(str_replace(['أ', 'إ', 'آ', 'ى', 'ة'], ['ا', 'ا', 'ا', 'ي', 'ه'], $t));
}

function acr_match(array $r, string $tx): bool
{
    $kw = array_filter(array_map(function ($k) { return acr_norm((string)$k); }, (array)($r['kw'] ?? [])), 'strlen'); if (!$kw) return true; // أي تعليق
    $t = acr_norm($tx); $m = (string)($r['match'] ?? 'contains');
    foreach ($kw as $k) {
        if ($m === 'exact' && $t === $k) return true;
        if ($m === 'word' && preg_match('/(^|[^\p{L}\p{N}])' . preg_quote($k, '/') . '([^\p{L}\p{N}]|$)/u', $t)) return true;
        if ($m === 'contains' && mb_strpos($t, $k) !== false) return true;
    }
    return false;
}

/** سطر في سجل القاعدة + العدّادات. $inc: n تشغيل، ds رسالة خاصة أُرسلت، df رسالة خاصة فشلت */
function acr_note(int $wid, string $id, string $who, string $contact, string $in, string $out, string $st, array $inc = []): void
{
    acr_edit($wid, function (array $all) use ($id, $who, $contact, $in, $out, $st, $inc) {
        foreach ($all as $i => $r) if (($r['id'] ?? '') === $id) {
            if (($r['trig'] ?? '') === 'dm' && !isset($r['ds'])) $r['ds'] = (int)($r['n'] ?? 0);
            foreach ($inc as $k => $v) $r[$k] = (int)($r[$k] ?? 0) + $v;
            if ($contact !== '' && !empty($inc['n'])) { $h = substr(md5($contact), 0, 10); $pp = (array)($r['pp'] ?? []); if (!in_array($h, $pp, true)) { $pp[] = $h; $r['np'] = (int)($r['np'] ?? 0) + 1; $r['pp'] = array_slice($pp, -300); } }
            $r['log'][] = ['at' => time(), 'who' => $who, 'in' => mb_substr($in, 0, 200), 'out' => mb_substr($out, 0, 300), 'st' => $st];
            $r['log'] = array_slice((array)$r['log'], -30);
            $all[$i] = $r;
        }
        return $all;
    });
}

/** رسالة تحتاج إنسانًا: بريد التحويل المحدد في قاعدة المعرفة + تنبيه للمديرين */
function acr_handoff(int $wid, array $rule, string $who, string $in, string $reason, string $link): void
{
    log_activity('ai.handoff', $rule['name'] . ' ' . $reason);
    try { if (function_exists('kb_handoff_email')) kb_handoff_email($wid, $who, (string)$rule['plat'], $in, $reason, base_url() . '/' . $link); } catch (Throwable $e) { error_log('acr handoff mail: ' . $e->getMessage()); }
    try { if (function_exists('crm_notify') && function_exists('ws_approvers')) foreach (ws_approvers() as $u) crm_notify($u, null, 'handoff', t('%s ينتظر ردًا من الفريق: %s', $who !== '' ? $who : t('عميل'), mb_substr($in, 0, 160))); } catch (Throwable $e) { error_log('acr handoff: ' . $e->getMessage()); }
}

/** نص يكتبه الذكاء الاصطناعي: [النص، يحتاج إنسانًا؟، السبب] */
function acr_ai_text(int $wid, array $cfg, string $tx, string $channel, string $ins, string $hist = ''): array
{
    $ctx = trim($ins) !== '' ? t('تعليمات صاحب الصفحة للرد: %s', trim($ins)) : '';
    $d = ai_decide($wid, $cfg, $tx, $channel, trim($ctx . "\n" . $hist));
    $x = trim((string)($d['reply'] ?? ''), " \n\"'«»");
    if ($channel === 'comment' && ($d['src'] ?? '') === 'skip') return ['', false, (string)($d['reason'] ?? ''), true]; // منشن أو بلا نص: لا رد ولا تنبيه للفريق
    if (($d['action'] ?? '') === 'handoff' || $x === '') return ['', true, (string)($d['reason'] ?? '')];
    return [function_exists('ai_sign') ? ai_sign($cfg, $x) : $x, false, ''];
}

function acr_time($v): int { return function_exists('ai_ts') ? (int)ai_ts($v) : (int)strtotime((string)$v); }

/** التشغيل: حتى $max رد في المرة (والباقي في المرة التالية) */
function acr_tick(int $wid, Zernio $z, int $max = 15): int
{
    if (function_exists('ai_lock') && !ai_lock('reply', $wid, 5)) return 0;
    try { return acr_tick_run($wid, $z, $max); } finally { if (function_exists('ai_unlock')) ai_unlock('reply', $wid); }
}

function acr_tick_run(int $wid, Zernio $z, int $max = 15): int
{
    $aiOk = function_exists('ai_decide') && function_exists('ai_reply_cfg');
    $all = array_values(array_filter(acr_all($wid), function ($r) use ($aiOk) {
        return !empty($r['on']) && ($aiOk || ($r['mode'] ?? 'ai') === 'fixed'); // قواعد النص الثابت لا تتوقف على الذكاء الاصطناعي
    }));
    $dm = []; $cm = []; foreach ($all as $r) if (($r['trig'] ?? '') === 'dm') $dm[] = $r; else $cm[] = $r;
    $cfg = $aiOk ? ai_reply_cfg($wid) : [];
    $n = $dm ? acr_dm_run($wid, $z, $dm, $max, $cfg) : 0;
    if ($cm && $n < $max) $n += acr_cm_run($wid, $z, $cm, $max - $n, $cfg, $aiOk);
    return $n;
}

/** الرد على التعليقات */
function acr_cm_run(int $wid, Zernio $z, array $rules, int $max, array $cfg, bool $aiOk): int
{
    $accs = array_flip(array_map(function ($r) { return (string)$r['acc']; }, $rules));
    $isPost = function (array $p, string $post): bool { return in_array($post, [(string)($p['platformPostId'] ?? ''), (string)($p['id'] ?? '')], true); };
    try { $posts = (array)($z->commentedPosts(['limit' => 15, 'profileId' => zernio_profile()])['data'] ?? []); } catch (Throwable $e) { error_log('acr posts: ' . $e->getMessage()); return 0; }
    // قاعدة على منشور محدد وليس بين آخر 15 منشورًا: نبحث أبعد من أجلها فقط
    $far = array_filter($rules, function ($r) use ($posts, $isPost) { if (empty($r['post'])) return false; foreach ($posts as $p) if ($isPost((array)$p, (string)$r['post'])) return false; return true; });
    if ($far) try {
        foreach ((array)($z->commentedPosts(['limit' => 50, 'profileId' => zernio_profile()])['data'] ?? []) as $p) foreach ($far as $r) if ($isPost((array)$p, (string)$r['post'])) { $posts[] = $p; break; }
    } catch (Throwable $e) { error_log('acr posts far: ' . $e->getMessage()); }

    $key = 'ai_replied_' . $wid;
    $done = json_decode((string)setting($key, ''), true) ?: [];
    $save = function () use (&$done, $key) { save_setting($key, json_encode(array_slice($done, -1500, null, true))); };
    $n = 0; $fails = 0; $seen = []; $touched = false;
    foreach ($posts as $p) {
        $pid = (string)($p['id'] ?? ''); $acc = (string)($p['accountId'] ?? '');
        if ($pid === '' || isset($seen[$pid . '|' . $acc]) || !isset($accs[$acc])) continue;
        $seen[$pid . '|' . $acc] = 1;
        $mine = array_values(array_filter($rules, function ($r) use ($acc, $p, $isPost) { return (string)$r['acc'] === $acc && (empty($r['post']) || $isPost((array)$p, (string)$r['post'])); }));
        // قاعدة المنشور المحدد أولى من القاعدة العامة
        usort($mine, function ($a, $b) { return (int)empty($a['post']) <=> (int)empty($b['post']); });
        if (!$mine) continue;
        try { $list = $z->comments($pid, $acc); } catch (Throwable $e) { continue; } // مرة واحدة لكل منشور مهما كان عدد القواعد
        foreach ((array)($list['comments'] ?? $list['data'] ?? []) as $c) {
            if ($n >= $max) break 2;
            $cid = (string)($c['id'] ?? ''); $tx = trim((string)($c['message'] ?? '')); $k = 'cm:' . $cid;
            if ($cid === '' || $tx === '' || isset($done[$k]) || !empty($c['from']['isOwner']) || !($c['canReply'] ?? true)) continue;
            $ts = acr_time($c['createdTime'] ?? $c['createdAt'] ?? null); if (!$ts) continue;
            $rule = null;
            foreach ($mine as $r) if ($ts >= max((int)($r['since'] ?? time()), time() - 3 * 86400) && acr_match($r, $tx)) { $rule = $r; break; }
            if (!$rule) continue;
            if (array_filter((array)($c['replies'] ?? []), function ($r) { return !empty($r['from']['isOwner']); })) { $done[$k] = 1; $touched = true; continue; }
            $who = (string)($c['from']['name'] ?? ''); $contact = (string)($c['from']['id'] ?? $who); $rid = (string)$rule['id'];
            $link = url('comments', ['post' => $pid]); $pmDone = !empty($done['pm:' . $cid]);
            try {
                // النصوص أولًا، ثم الحجز، ثم الإرسال: انقطاع التشغيل بعد الحجز لا يكرر الرد
                $hand = false; $why = ''; $tag = false;
                if (($rule['mode'] ?? 'ai') === 'fixed') $rt = trim((string)($rule['reply'] ?? ''));
                else { $ar = acr_ai_text($wid, $cfg, $tx, 'comment', (string)($rule['ins'] ?? '')); [$rt, $hand, $why] = $ar; $tag = !empty($ar[3]); }
                $dt = ''; $dmode = (string)($rule['dmode'] ?? 'none');
                if (!$hand && !$tag && !$pmDone && ip_automation_dm_platform((string)($rule['plat'] ?? ''))) {
                    if ($dmode === 'fixed') $dt = trim((string)($rule['dtext'] ?? ''));
                    elseif ($dmode === 'ai' && $aiOk) $dt = acr_ai_text($wid, $cfg, $tx, 'message', (string)($rule['dins'] ?? ''))[0];
                }
                $done[$k] = 1; $save();
                if ($hand || ($rt === '' && $dt === '' && !$pmDone)) {
                    if ($hand) acr_handoff($wid, $rule, $who, $tx, $why, $link);
                    acr_note($wid, $rid, $who, $contact, $tx, $hand || $tag ? $why : '', $hand ? 'handoff' : 'skipped'); continue;
                }
                if ($dt !== '') {
                    try { ip_private_reply($z, $pid, $cid, $acc, $dt); $done['pm:' . $cid] = 1; $pmDone = true; acr_note($wid, $rid, $who, $contact, $tx, $dt, 'dm_sent', ['ds' => 1] + ($rt === '' ? ['n' => 1] : [])); }
                    catch (Throwable $e) { error_log('acr pm: ' . $e->getMessage()); acr_note($wid, $rid, $who, $contact, $tx, $e->getMessage(), 'dm_failed', ['df' => 1]); if ($rt === '') { $fails++; if ($fails >= 3) break 2; continue; } }
                }
                if ($rt !== '') {
                    $z->replyComment($pid, $acc, $rt, $cid);
                    if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $rt, 'p:' . $pid);
                    acr_note($wid, $rid, $who, $contact, $tx, $rt, 'sent', ['n' => 1]);
                }
                log_activity('ai.auto_comment', $cid); $n++;
            } catch (Throwable $e) {
                // نعيد المحاولة حتى 3 مرات، وكل محاولة فاشلة تظهر في السجل
                error_log('acr: ' . $e->getMessage()); $fk = 'cf:' . $cid; $done[$fk] = (int)($done[$fk] ?? 0) + 1;
                if ($done[$fk] >= 3) $done[$k] = 1; else unset($done[$k]);
                $save(); acr_note($wid, $rid, $who, $contact, $tx, $e->getMessage(), 'failed');
                if (++$fails >= 3) break 2;
            }
            $touched = true;
        }
    }
    if ($touched) $save();
    return $n;
}

/** منصات تدعم الرد على الرسائل الخاصة */
function acr_dm_platforms(): array
{
    return ['whatsapp', 'instagram', 'facebook', 'telegram', 'twitter', 'bluesky', 'reddit'];
}

/** حدود تمنع إزعاج العميل أو الدوران بين رَدَّين آليين: [أقصى ردود للمحادثة في الساعة، ثواني عدم تكرار النص الثابت بلا كلمات] */
function acr_dm_limits(): array { return [10, 43200]; }

/** الرد على الرسائل الخاصة: إعدادات التعليقات نفسها (الحساب، الكلمات، طريقة المطابقة، نص ثابت أو ذكاء اصطناعي) */
function acr_dm_run(int $wid, Zernio $z, array $rules, int $max, array $cfg = []): int
{
    $key = 'acr_dm_done_' . $wid;
    $done = json_decode((string)setting($key, ''), true) ?: [];
    $save = function () use (&$done, $key) { save_setting($key, json_encode(array_slice($done, -1500, null, true))); };
    try { $conv = (array)($z->conversations(['limit' => 50, 'profileId' => zernio_profile()])['data'] ?? []); } catch (Throwable $e) { error_log('acr conv: ' . $e->getMessage()); return 0; }
    [$perHour, $quiet] = acr_dm_limits(); $n = 0; $fails = 0;
    foreach ($conv as $c) {
        if ($n >= $max || $fails >= 3) break;
        $id = (string)($c['id'] ?? ''); $acc = (string)($c['accountId'] ?? '');
        $m = $c['lastMessage'] ?? ''; $m = trim(is_array($m) ? (string)($m['text'] ?? $m['message'] ?? '') : (string)$m);
        if ($id === '' || $acc === '' || $m === '') continue;
        $lt = acr_time($c['lastMessageAt'] ?? $c['updatedTime'] ?? null);
        $k = $id . ':' . md5($m . '|' . $lt); if (isset($done[$k])) continue;
        $rule = null;
        foreach ($rules as $r) if ((string)$r['acc'] === $acc && $lt && $lt >= max((int)($r['since'] ?? time()), time() - 86400) && acr_match($r, $m)) { $rule = $r; break; } // قاعدة واحدة لكل رسالة
        if (!$rule) continue;
        $rid = (string)$rule['id']; $who = (string)($c['participantName'] ?? ''); $fixed = ($rule['mode'] ?? 'ai') === 'fixed';
        $h = array_values(array_filter((array)($done['h:' . $id] ?? []), function ($t) { return (int)$t > time() - 3600; }));
        if (count($h) >= $perHour) { $done[$k] = 1; $save(); acr_note($wid, $rid, $who, $id, $m, '', 'limited'); continue; }
        if ($fixed && !array_filter((array)($rule['kw'] ?? [])) && (int)($done['q:' . $rid . ':' . $id] ?? 0) > time() - $quiet) { $done[$k] = 1; $save(); continue; }
        try {
            // آخر رسالة يجب أن تكون من العميل؛ وتعذّر قراءة المحادثة = محاولة لاحقة لا رد من غير تحقق
            $mr = $z->messages($id, $acc); $ms = (array)($mr['messages'] ?? ($mr['data'] ?? []));
            $last = ''; $hist = [];
            foreach ($ms as $x) { $tx = trim((string)($x['message'] ?? $x['text'] ?? '')); if ($tx === '') continue; $last = (string)($x['direction'] ?? ''); $hist[] = ($last === 'outgoing' ? 'Us: ' : 'Customer: ') . mb_substr($tx, 0, 400); }
            if ($last === 'outgoing') { $done[$k] = 1; $save(); continue; }
            $hand = false; $why = '';
            if ($fixed) $rt = trim((string)($rule['text'] ?? ''));
            else [$rt, $hand, $why] = acr_ai_text($wid, $cfg, $m, 'message', (string)($rule['ins'] ?? ''), implode("\n", array_slice($hist, -7, 6)));
            $done[$k] = 1; $save();
            if ($rt === '') {
                if ($hand) acr_handoff($wid, $rule, $who, $m, $why, url('inbox', ['c' => $id, 'a' => $acc]));
                acr_note($wid, $rid, $who, $id, $m, $why, $hand ? 'handoff' : 'skipped'); continue;
            }
            $z->sendMessage($id, $acc, $rt);
            $h[] = time(); $done['h:' . $id] = $h; if ($fixed) $done['q:' . $rid . ':' . $id] = time(); $save();
            if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $rt, 'c:' . $id);
            log_activity('ai.auto_reply', $id); $n++;
            acr_note($wid, $rid, $who, $id, $m, $rt, 'sent', ['n' => 1, 'ds' => 1]);
        } catch (Throwable $e) {
            error_log('acr dm: ' . $e->getMessage()); $fk = 'f:' . $k; $done[$fk] = (int)($done[$fk] ?? 0) + 1; $fails++;
            if ($done[$fk] >= 3) $done[$k] = 1; else unset($done[$k]);
            $save(); acr_note($wid, $rid, $who, $id, $m, $e->getMessage(), 'failed', $done[$fk] >= 3 ? ['df' => 1] : []);
        }
    }
    return $n;
}

/* ---------- مشترك بين صفحتي الردود التلقائية ---------- */

/** اسم الحالة في السجل: [النص، النوع ok|bad|mute] */
function acr_status_label(string $s): array
{
    $m = ['sent' => [t('أُرسل'), 'ok'], 'success' => [t('أُرسل'), 'ok'], 'ok' => [t('أُرسل'), 'ok'], 'completed' => [t('اكتمل'), 'ok'], 'dm_sent' => [t('أُرسلت رسالة خاصة'), 'ok'],
        'failed' => [t('فشل'), 'bad'], 'error' => [t('فشل'), 'bad'], 'dm_failed' => [t('فشلت الرسالة الخاصة'), 'bad'],
        'handoff' => [t('حُوّل إلى الفريق'), 'mute'], 'skipped' => [t('لم يُرسل رد'), 'mute'], 'limited' => [t('توقف مؤقت لكثرة الردود'), 'mute'],
        'active' => [t('قيد التنفيذ'), 'mute'], 'running' => [t('قيد التنفيذ'), 'mute'], 'waiting' => [t('ينتظر'), 'mute'], 'pending' => [t('ينتظر'), 'mute'], 'paused' => [t('متوقف'), 'mute'],
        'exited' => [t('انتهى مبكرًا'), 'mute'], 'cancelled' => [t('أُلغي'), 'mute'], 'canceled' => [t('أُلغي'), 'mute'], 'expired' => [t('انتهت مهلته'), 'mute']];
    return $m[strtolower($s)] ?? [t('حالة أخرى'), 'mute'];
}

/** رسالة مفهومة بدل نص المزوّد الخام (النص الخام في سجل الخادم) */
function acr_error_text(Throwable $e): string
{
    error_log('automations api: ' . $e->getMessage());
    $c = (int)($e->status ?? 0);
    if ($c === 401 || $c === 403) return t('انتهت صلاحية ربط الحساب أو لا تسمح بهذا الإجراء. أعد الربط من صفحة الحسابات.');
    if ($c === 404) return t('هذا الرد التلقائي لم يعد موجودًا.');
    if ($c === 429) return t('طلبات كثيرة في وقت قصير. انتظر دقيقة ثم أعد المحاولة.');
    if ($c === 400 || $c === 409 || $c === 422) return t('رفضت المنصة هذه البيانات. راجع الحساب والنص والكلمات ثم أعد المحاولة.');
    return t('تعذّر الاتصال بخدمة الردود التلقائية. أعد المحاولة بعد قليل.');
}

/** هل يحق للعضو الحالي التعامل مع قواعد هذا الحساب؟ */
function acr_acc_ok(string $acc): bool
{
    $al = function_exists('acc_allowed') ? acc_allowed() : null;
    return $al === null || in_array($acc, $al, true);
}

/** معرّف الحساب في رد أو مسار من المزوّد (نص أو كائن) */
function acr_item_acc(array $it): string
{
    $a = $it['accountId'] ?? '';
    return is_array($a) ? (string)($a['_id'] ?? $a['id'] ?? '') : (string)$a;
}

/** كلمات نظيفة: 30 كلمة، و60 حرفًا للكلمة */
function acr_keywords(string $s): array
{
    return array_slice(array_values(array_unique(array_map(function ($k) { return mb_substr($k, 0, 60); }, ip_split_keywords($s)))), 0, 30);
}
