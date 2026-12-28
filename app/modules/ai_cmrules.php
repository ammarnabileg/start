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
    try { if (function_exists('crm_notify') && function_exists('ws_approvers')) foreach (ws_approvers() as $u) crm_notify($u, null, 'handoff', ['%s ينتظر ردًا من الفريق: %s', $who !== '' ? $who : t('عميل'), mb_substr($in, 0, 160)]); } catch (Throwable $e) { error_log('acr handoff: ' . $e->getMessage()); }
}

/** نص يكتبه الذكاء الاصطناعي: [النص، يحتاج إنسانًا؟، السبب] */
function acr_ai_text(int $wid, array $cfg, string $tx, string $channel, string $ins, string $hist = ''): array
{
    $ctx = trim($ins) !== '' ? t('تعليمات صاحب الصفحة للرد: %s', trim($ins)) : '';
    $d = ai_decide($wid, $cfg, $tx, $channel, trim($ctx . "\n" . $hist));
    $x = trim((string)($d['reply'] ?? ''), " \n\"'«»");
    if ($channel === 'comment' && ($d['src'] ?? '') === 'skip') return ['', false, (string)($d['reason'] ?? ''), true]; // منشن أو بلا نص: لا رد ولا تنبيه للفريق
    if (($d['action'] ?? '') === 'handoff' || $x === '') return ['', true, (string)($d['reason'] ?? '')];
    return [function_exists('ai_sign') ? ai_sign($cfg, $x) : $x, false, '', false, (string)($d['guard'] ?? '')]; // الخامس: سبب عدم اجتياز فحص السلامة، فلا يُرسل النص
}

function acr_time($v): int { return function_exists('ai_ts') ? (int)ai_ts($v) : (int)strtotime((string)$v); }

/** التشغيل: حتى $max رد في المرة (والباقي في المرة التالية) */
/**
 * القاعدة المفعّلة التي تخص هذا التعليق أو هذه الرسالة، أو null: عندها يتولاها الرد الذكي العام كالمعتاد.
 * المطابقة: الحساب، والمحفّز، والمنشور إن حُدّد، والكلمات، وبعد تشغيل القاعدة. ما تتولاه القاعدة لا يرد عليه الرد العام، ولو قررت التحويل أو عدم الرد.
 */
function acr_claim(int $wid, string $trig, string $acc, string $tx, int $ts, array $posts = [], ?Zernio $z = null, string $conv = ''): ?array
{
    $all = array_filter(acr_all($wid), function ($r) { return !empty($r['on']); });
    $tx = trim($tx); if ($tx === '' || !$ts) return null; $c = array_filter($all, function ($r) use ($trig, $acc) { return (($r['trig'] ?? '') === 'dm') === ($trig === 'dm') && (string)$r['acc'] === $acc; });
    if (!$c) return null; $posts = array_filter(array_map('strval', $posts), 'strlen');
    if ($trig !== 'dm' && $z && array_filter($c, function ($r) use ($posts) { return !empty($r['post']) && !in_array((string)$r['post'], $posts, true); })) try { // رقم المنشور في الإشعار قد يكون رقم المنصة أو رقم الخدمة
        foreach ((array)($z->commentedPosts(['limit' => 50, 'profileId' => zernio_profile()])['data'] ?? []) as $p) if (array_intersect($posts, $ids = [(string)($p['id'] ?? ''), (string)($p['platformPostId'] ?? '')])) { $posts = array_merge($posts, array_filter($ids, 'strlen')); break; }
    } catch (Throwable $e) {}
    usort($c, function ($a, $b) { return (int)empty($a['post']) <=> (int)empty($b['post']); });
    $min = time() - ($trig === 'dm' ? 86400 : 3 * 86400);
    foreach ($c as $r) {
        if ($ts < max((int)($r['since'] ?? time()), $min) || ($trig !== 'dm' && !empty($r['post']) && !in_array((string)$r['post'], $posts, true)) || !acr_match($r, $tx)) continue;
        // رسالة ترحيب ثابتة أُرسلت قبل قليل: ما بعدها ليس من شأن القاعدة
        if ($trig === 'dm' && ($r['mode'] ?? 'ai') === 'fixed' && !array_filter((array)($r['kw'] ?? []))) { $d = json_decode((string)setting('acr_dm_done_' . $wid, ''), true) ?: []; if ((int)($d['q:' . $r['id'] . ':' . $conv] ?? 0) > time() - acr_dm_limits()[1]) return acr_dm_handled($d, $conv, $tx, $ts) ? $r : null; } // إلا الرسالة التي ردّت عليها القاعدة نفسها
        return $r;
    }
    return null;
}
/**
 * تدخل الموظف يوقف القاعدة كما يوقف الرد العام، بالمدة نفسها: ردّ من المنصة، أو من التطبيق نفسه ($human وقته)، ما لم يُستأنف. يعيد السبب أو ''
 */
function acr_human(int $wid, string $key, array $cfg, int $human, array $info): string
{
    if (!function_exists('ai_human_recent')) return ''; if (!function_exists('ai_agent_resumed')) require_once __DIR__ . '/../views/ai_agent.php';
    $m = max(5, (int)($cfg['pause'] ?? 30)); $res = ai_agent_resumed($wid, $key);
    if (ai_human_recent($wid, $key, $m) && $res < time() - 5) { $h = json_decode((string)setting('ai_human_' . $wid, ''), true) ?: []; ai_agent_pause_set($wid, $key, (int)($h[$key] ?? time()) + $m * 60, $info); return t('موظف ردّ من المنصة خلال آخر %s دقيقة', $m); }
    if ($human && $human > time() - $m * 60 && $human > $res) { ai_agent_pause_set($wid, $key, $human + $m * 60, $info); return t('موظف ردّ من التطبيق خلال آخر %s دقيقة', $m); }
    return '';
}
function acr_last_line(string $m): string { $l = preg_split('/\R/u', trim($m)) ?: ['']; return md5(trim((string)end($l))); } // الإشعار قد يجمع رسائل متتالية، والقائمة تعرض آخرها فقط
/** هل عولجت هذه الرسالة؟ t: [وقت آخر رسالة عولجت، بصمة نصها، 1 إن كان الوقت من ساعتنا لا من المنصة] */
function acr_dm_handled(array $done, string $id, string $m, int $lt): bool
{
    if (isset($done[$id . ':' . md5($m . '|' . $lt)])) return true;
    $x = (array)($done['t:' . $id] ?? []); $t = (int)($x[0] ?? 0); if (!$t || !$lt) return false; $sl = empty($x[2]) ? 0 : 120;
    if ($lt < $t - $sl) return true;
    return abs($lt - $t) <= $sl && acr_last_line($m) === ($x[1] ?? '');
}

/** آخر فحص لكل قاعدة: متى، وكم فُحص، ولماذا لم يُرد */
function acr_seen(int $wid): array { return (array)(mi_cache_get('acr.' . $wid, 30 * 86400) ?: []); }
function acr_seen_put(int $wid, array $rules, array $S): void
{
    $v = acr_seen($wid); foreach ($rules as $r) $v[$r['id']] = ['at' => time()] + ($S[$r['id']] ?? []);
    mi_cache_put('acr.' . $wid, array_intersect_key($v, array_flip(array_column(acr_all($wid), 'id'))));
}
/** سطر «آخر فحص» كما يُعرض */
function acr_seen_text(array $v, bool $dm): string
{
    if (empty($v['at'])) return t('لم تُفحص هذه القاعدة بعد.');
    $n = (int)($v['n'] ?? 0); $o = [t('آخر فحص: %s', act_ago(gmdate('Y-m-d H:i:s', (int)$v['at'])))];
    if (!empty($v['err'])) { $o[] = t('تعذّر جلب الجديد من المنصة'); return implode(' · ', $o); }
    $o[] = $n ? ($dm ? t('الرسائل المفحوصة: %s', $n) : t('التعليقات المفحوصة: %s', $n)) : ($dm ? t('لا رسائل حديثة على هذا الحساب') : t('لا تعليقات حديثة على هذا الحساب'));
    foreach (['old' => t('قبل تشغيل القاعدة أو أقدم من مدة الرد: %s'), 'word' => t('بلا كلمة مطابقة: %s'), 'done' => t('عولجت من قبل: %s'), 'team' => t('ردّ عليها الفريق: %s')] as $k => $l) if (!empty($v[$k])) $o[] = str_replace('%s', (string)(int)$v[$k], $l);
    return implode(' · ', $o);
}

function acr_tick(int $wid, Zernio $z, int $max = 15, ?array $msg = null, ?array $cmt = null): int
{
    if (function_exists('ai_lock') && !ai_lock('reply', $wid, $msg || $cmt ? 10 : 5)) return 0;
    try { return acr_tick_run($wid, $z, $max, $msg, $cmt); } finally { if (function_exists('ai_unlock')) ai_unlock('reply', $wid); }
}

function acr_tick_run(int $wid, Zernio $z, int $max = 15, ?array $msg = null, ?array $cmt = null): int
{
    $aiOk = function_exists('ai_decide') && function_exists('ai_reply_cfg');
    $all = array_values(array_filter(acr_all($wid), function ($r) use ($aiOk) {
        return !empty($r['on']) && ($aiOk || ($r['mode'] ?? 'ai') === 'fixed'); // قواعد النص الثابت لا تتوقف على الذكاء الاصطناعي
    }));
    $dm = []; $cm = []; foreach ($all as $r) if (($r['trig'] ?? '') === 'dm') $dm[] = $r; else $cm[] = $r;
    if ($msg) $cm = []; if ($cmt) $dm = []; // إشعار فوري: العنصر نفسه فقط
    $cfg = $aiOk ? ai_reply_cfg($wid) : [];
    $n = $dm ? acr_dm_run($wid, $z, $dm, $max, $cfg, $msg) : 0;
    if ($cm && $n < $max) $n += acr_cm_run($wid, $z, $cm, $max - $n, $cfg, $aiOk, $cmt);
    return $n;
}

/** الرد على التعليقات */
function acr_cm_run(int $wid, Zernio $z, array $rules, int $max, array $cfg, bool $aiOk, ?array $cmt = null): int
{
    $accs = array_flip(array_map(function ($r) { return (string)$r['acc']; }, $rules));
    $isPost = function (array $p, string $post): bool { return in_array($post, [(string)($p['platformPostId'] ?? ''), (string)($p['id'] ?? '')], true); };
    $S = []; $hit = function (array $rs, string $k) use (&$S) { foreach ($rs as $r) $S[$r['id']][$k] = (int)($S[$r['id']][$k] ?? 0) + 1; };
    if ($cmt) $posts = [['id' => $cmt['postId'], 'platformPostId' => $cmt['rulePost'] ?? '', 'accountId' => $cmt['accountId']]];
    else try { $posts = (array)($z->commentedPosts(['limit' => 15, 'profileId' => zernio_profile()])['data'] ?? []); } catch (Throwable $e) { error_log('acr posts: ' . $e->getMessage()); $hit($rules, 'err'); acr_seen_put($wid, $rules, $S); return 0; }
    // قاعدة على منشور محدد وليس بين آخر 15 منشورًا: نبحث أبعد من أجلها فقط
    $far = $cmt ? [] : array_filter($rules, function ($r) use ($posts, $isPost) { if (empty($r['post'])) return false; foreach ($posts as $p) if ($isPost((array)$p, (string)$r['post'])) return false; return true; });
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
        if ($cmt) $list = ['comments' => [['id' => $cmt['id'], 'message' => $cmt['text'], 'createdTime' => time(), 'from' => ['name' => $cmt['name'], 'id' => $cmt['name']]]]];
        else try { $list = $z->comments($pid, $acc); } catch (Throwable $e) { continue; } // مرة واحدة لكل منشور مهما كان عدد القواعد
        $human = 0; $walk = function ($l) use (&$walk, &$human, $wid, $pid) { foreach ((array)$l as $c) { $x = trim((string)($c['message'] ?? '')); $xt = acr_time($c['createdTime'] ?? $c['createdAt'] ?? null);
            if (!empty($c['from']['isOwner']) && $x !== '' && function_exists('ai_sent_is') && !ai_sent_is($wid, $x, 'p:' . $pid, $xt)) $human = max($human, $xt); $walk($c['replies'] ?? []); } }; $walk($list['comments'] ?? $list['data'] ?? []);
        $stop = acr_human($wid, 'p:' . $pid, $cfg, $human, ['name' => t('منشور'), 'platform' => (string)($mine[0]['plat'] ?? ''), 'kind' => 'comment']);
        foreach ((array)($list['comments'] ?? $list['data'] ?? []) as $c) {
            if ($n >= $max) break 2;
            $cid = (string)($c['id'] ?? ''); $tx = trim((string)($c['message'] ?? '')); $k = 'cm:' . $cid;
            if ($cid === '' || $tx === '' || !empty($c['from']['isOwner']) || !($c['canReply'] ?? true)) continue;
            $hit($mine, 'n'); if (isset($done[$k])) { $hit($mine, 'done'); continue; }
            $ts = acr_time($c['createdTime'] ?? $c['createdAt'] ?? null); if (!$ts) continue;
            $rule = null;
            foreach ($mine as $r) { if ($ts < max((int)($r['since'] ?? time()), time() - 3 * 86400)) { $hit([$r], 'old'); continue; } if (acr_match($r, $tx)) { $rule = $r; break; } $hit([$r], 'word'); }
            if (!$rule) continue;
            if (array_filter((array)($c['replies'] ?? []), function ($r) { return !empty($r['from']['isOwner']); })) { $done[$k] = 1; $touched = true; $hit([$rule], 'team'); continue; }
            $who = (string)($c['from']['name'] ?? ''); $contact = (string)($c['from']['id'] ?? $who); $rid = (string)$rule['id'];
            if ($stop !== '') { $hit([$rule], 'team'); if (!isset($done['hs:' . $cid])) { $done['hs:' . $cid] = 1; $save(); acr_note($wid, $rid, $who, $contact, $tx, $stop, 'paused'); } continue; } // بلا حجز: بعد انتهاء المدة يُرد عليه إن لم يرد الفريق
            $link = url('comments', ['post' => $pid]); $pmDone = !empty($done['pm:' . $cid]);
            try {
                // النصوص أولًا، ثم الحجز، ثم الإرسال: انقطاع التشغيل بعد الحجز لا يكرر الرد
                $hand = false; $why = ''; $tag = false;
                if (($rule['mode'] ?? 'ai') === 'fixed') $rt = trim((string)($rule['reply'] ?? ''));
                else { $ar = acr_ai_text($wid, $cfg, $tx, 'comment', (string)($rule['ins'] ?? '')); [$rt, $hand, $why] = $ar; $tag = !empty($ar[3]); if (!empty($ar[4])) { $rt = ''; $hand = true; $why = $ar[4]; } }
                $dt = ''; $dmode = (string)($rule['dmode'] ?? 'none');
                if (!$hand && !$tag && !$pmDone && ip_automation_dm_platform((string)($rule['plat'] ?? ''))) {
                    if ($dmode === 'fixed') $dt = trim((string)($rule['dtext'] ?? ''));
                    elseif ($dmode === 'ai' && $aiOk) { $da = acr_ai_text($wid, $cfg, $tx, 'message', (string)($rule['dins'] ?? '')); if (empty($da[4])) $dt = $da[0]; else { acr_handoff($wid, $rule, $who, $tx, $da[4], $link); acr_note($wid, $rid, $who, $contact, $tx, $da[4], 'handoff'); } }
                }
                $done[$k] = 1; $save();
                if ($hand || ($rt === '' && $dt === '' && !$pmDone)) {
                    if ($hand) acr_handoff($wid, $rule, $who, $tx, $why, $link);
                    acr_note($wid, $rid, $who, $contact, $tx, $hand || $tag ? $why : '', $hand ? 'handoff' : 'skipped'); continue;
                }
                if ($dt !== '') {
                    try { ip_private_reply($z, $pid, $cid, $acc, $dt); if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $dt); $done['pm:' . $cid] = 1; $pmDone = true; acr_note($wid, $rid, $who, $contact, $tx, $dt, 'dm_sent', ['ds' => 1] + ($rt === '' ? ['n' => 1] : [])); }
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
    if ($touched) $save(); if (!$cmt) acr_seen_put($wid, $rules, $S);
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
function acr_dm_run(int $wid, Zernio $z, array $rules, int $max, array $cfg = [], ?array $msg = null): int
{
    $key = 'acr_dm_done_' . $wid;
    $done = json_decode((string)setting($key, ''), true) ?: [];
    $save = function () use (&$done, $key) { save_setting($key, json_encode(array_slice($done, -1500, null, true))); };
    $S = []; $hit = function (array $rs, string $k) use (&$S) { foreach ($rs as $r) $S[$r['id']][$k] = (int)($S[$r['id']][$k] ?? 0) + 1; };
    if ($msg) $conv = [$msg]; else try { $conv = (array)($z->conversations(['limit' => 50, 'profileId' => zernio_profile()])['data'] ?? []); } catch (Throwable $e) { error_log('acr conv: ' . $e->getMessage()); $hit($rules, 'err'); acr_seen_put($wid, $rules, $S); return 0; }
    [$perHour, $quiet] = acr_dm_limits(); $n = 0; $fails = 0;
    foreach ($conv as $c) {
        if ($n >= $max || $fails >= 3) break;
        $id = (string)($c['id'] ?? ''); $acc = (string)($c['accountId'] ?? '');
        $m = $c['lastMessage'] ?? ''; $m = trim(is_array($m) ? (string)($m['text'] ?? $m['message'] ?? '') : (string)$m);
        if ($id === '' || $acc === '' || $m === '') continue;
        $lt = acr_time($c['lastMessageAt'] ?? $c['updatedTime'] ?? null);
        $k = $id . ':' . md5($m . '|' . $lt); $mine = array_filter($rules, function ($r) use ($acc) { return (string)$r['acc'] === $acc; }); if (!$mine) continue; $hit($mine, 'n');
        if (acr_dm_handled($done, $id, $m, (int)$lt)) { $hit($mine, 'done'); continue; }
        $rule = null;
        foreach ($mine as $r) { if (!$lt || $lt < max((int)($r['since'] ?? time()), time() - 86400)) { $hit([$r], 'old'); continue; } if (acr_match($r, $m)) { $rule = $r; break; } $hit([$r], 'word'); } // قاعدة واحدة لكل رسالة
        if (!$rule) continue;
        $rid = (string)$rule['id']; $who = (string)($c['participantName'] ?? ''); $fixed = ($rule['mode'] ?? 'ai') === 'fixed';
        $h = array_values(array_filter((array)($done['h:' . $id] ?? []), function ($t) { return (int)$t > time() - 3600; }));
        if (count($h) >= $perHour) { $done[$k] = 1; $save(); acr_note($wid, $rid, $who, $id, $m, '', 'limited'); continue; }
        if ($fixed && !array_filter((array)($rule['kw'] ?? [])) && (int)($done['q:' . $rid . ':' . $id] ?? 0) > time() - $quiet) { $done[$k] = 1; $save(); continue; }
        try {
            // آخر رسالة يجب أن تكون من العميل؛ وتعذّر قراءة المحادثة = محاولة لاحقة لا رد من غير تحقق
            $mr = $z->messages($id, $acc); $ms = (array)($mr['messages'] ?? ($mr['data'] ?? []));
            $last = ''; $hist = []; $human = 0;
            foreach ($ms as $x) { $tx = trim((string)($x['message'] ?? $x['text'] ?? '')); if ($tx === '') continue; $last = (string)($x['direction'] ?? ''); $xt = acr_time($x['createdAt'] ?? null); if ($last === 'outgoing' && function_exists('ai_sent_is') && !ai_sent_is($wid, $tx, 'c:' . $id, $xt)) $human = max($human, $xt); $hist[] = ($last === 'outgoing' ? 'Us: ' : 'Customer: ') . mb_substr($tx, 0, 400); }
            if ($msg) $hist[] = 'Customer: ' . mb_substr($m, 0, 400); // الإشعار يسبق سجل المحادثة
            elseif ($last === 'outgoing') { $done[$k] = 1; $save(); $hit([$rule], 'team'); continue; }
            $mark = function () use (&$done, $k, $id, $lt, $m, $msg) { $done[$k] = 1; if ($lt >= (int)(((array)($done['t:' . $id] ?? []))[0] ?? 0)) $done['t:' . $id] = [$lt, acr_last_line($m), empty($msg['noTime']) ? 0 : 1]; };
            if ($msg && $human > $lt && empty($msg['noTime'])) { $mark(); $save(); acr_note($wid, $rid, $who, $id, $m, t('موظف ردّ على العميل بعد رسالته'), 'paused'); continue; }
            $stop = acr_human($wid, 'c:' . $id, $cfg, $human, ['name' => $who, 'platform' => (string)($c['platform'] ?? $rule['plat']), 'kind' => 'msg']);
            if ($stop !== '') { $hit([$rule], 'team'); if (!isset($done['hs:' . $k])) { $done['hs:' . $k] = 1; $save(); acr_note($wid, $rid, $who, $id, $m, $stop, 'paused'); } continue; } // بلا حجز: بعد انتهاء المدة يُرد عليها إن بقيت آخر رسالة
            $hand = false; $why = ''; $guard = '';
            if ($fixed) $rt = trim((string)($rule['text'] ?? ''));
            else { $ar = acr_ai_text($wid, $cfg, $m, 'message', (string)($rule['ins'] ?? ''), implode("\n", array_slice($hist, -7, 6))); [$rt, $hand, $why] = $ar; $guard = (string)($ar[4] ?? ''); }
            $mark(); $save();
            if ($guard !== '') { // لم يجتز فحص السلامة: مسودة للمراجعة وتنبيه للفريق، كالرد العام
                $dr = ai_drafts($wid); $dr[$id] = ['text' => $rt, 't' => time(), 'handoff' => false, 'reason' => '⚠ ' . $guard, 'guard' => 1, 'acc' => $acc, 'who' => $who, 'platform' => (string)($c['platform'] ?? $rule['plat']), 'in' => mb_substr($m, 0, 400)];
                save_setting('ai_drafts_' . $wid, json_encode($dr, JSON_UNESCAPED_UNICODE)); acr_handoff($wid, $rule, $who, $m, '⚠ ' . $guard . ' - ' . t('الرد محفوظ كمسودة بانتظار مراجعتك'), url('assistant', ['tab' => 'agent']));
                acr_note($wid, $rid, $who, $id, $m, $guard, 'handoff'); continue;
            }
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
            if ($done[$fk] >= 3) $done[$k] = 1; else unset($done[$k], $done['t:' . $id]);
            $save(); acr_note($wid, $rid, $who, $id, $m, $e->getMessage(), 'failed', $done[$fk] >= 3 ? ['df' => 1] : []);
        }
    }
    if (!$msg) acr_seen_put($wid, $rules, $S);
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
