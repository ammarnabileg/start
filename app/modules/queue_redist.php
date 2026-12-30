<?php
/**
 * إعادة توزيع المنشورات المجدولة على مواعيد الطابور: خطة محفوظة تُنفَّذ منشورًا منشورًا.
 * مئات المنشورات لا تكفيها دقيقة، وخدمة النشر ترفض الطلبات السريعة (429)، فالعمل يتوقف وينتظر ثم يكمل من حيث وقف:
 * في الطلب نفسه، ثم من أي صفحة مفتوحة (متابعة الطوابير أو ai_tick).
 */
const PRQ_NEAR = 300; // ما سيُنشر خلال خمس دقائق لا يُمس

/** أول $n موعدًا قادمًا للطابور بمنطقته الزمنية، ما عدا المحجوز في $busy [وقت => 1] */
function prq_slots(array $slots, string $tz, int $n, array $busy = [], int $after = 0): array
{
    $by = []; foreach ($slots as $s) if (preg_match('/^\d{2}:\d{2}$/', (string)($s['time'] ?? ''))) $by[(int)($s['dayOfWeek'] ?? 0)][(string)$s['time']] = 1;
    if (!$by || $n < 1) return [];
    $after = max($after, time() + PRQ_NEAR); $z = new DateTimeZone($tz); $d = (new DateTime('@' . $after))->setTimezone($z)->setTime(12, 0); $out = [];
    for ($i = 0; $i < 1500 && count($out) < $n; $i++, $d->modify('+1 day')) { $l = array_keys($by[(int)$d->format('w')] ?? []); sort($l);
        foreach ($l as $hm) { $t = (new DateTime($d->format('Y-m-d') . ' ' . $hm, $z))->getTimestamp(); if ($t > $after && !isset($busy[$t]) && count($out) < $n) $out[] = $t; } }
    return array_values(array_unique($out));
}

/** يوزّع [رقم => منشور] على المواعيد بترتيبها الحالي، والنسختان بالنص والموعد نفسيهما تبقيان معًا. يرجّع [[رقم, موعد جديد, موعد حالي]] */
function prq_plan(array $posts, array $slots, string $tz, array $busy): array
{
    $ts = function ($p) { return (int)strtotime((string)($p['scheduledFor'] ?? '')); }; $g = [];
    foreach ($posts as $id => $p) { $x = trim((string)($p['content'] ?? '')); $g[$ts($p) . '|' . ($x === '' ? $id : md5($x))][] = (string)$id; }
    uksort($g, function ($a, $b) { return (int)$a <=> (int)$b ?: strcmp((string)$a, (string)$b); });
    $free = prq_slots($slots, $tz, count($g), $busy); $out = []; $i = 0;
    foreach ($g as $k => $ids) { $to = $free[$i++] ?? 0; foreach ($ids as $id) if ($to && $to !== (int)$k) $out[] = [$id, $to, (int)$k]; }
    return $out;
}

function prq_key(): string { return 'q_rj_' . (int)ws('id'); }
/** الخطة من القاعدة مباشرة: طلب آخر قد يكون غيّرها */
function prq_load(): ?array { $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute([prq_key()]); $j = json_decode((string)$q->fetchColumn(), true); return is_array($j) && !empty($j['todo']) ? $j : null; }

/**
 * يبدأ التوزيع. $scope: queue = ما دخل من الطابور، all = كل المجدول ما عدا منشورات طابور آخر.
 * $st حالة العرض في pub_queue_rs. كل ما لم يُحفظ هنا لا يُنقل.
 */
function prq_start(Zernio $z, array $body, string $scope, array $st): void
{
    $so = ZernioMulti::$solo; ZernioMulti::$solo = true; $moved = 0; $rest = 0; $busy = []; $sel = []; $now = time();
    try {
        $pid = (string)$body['profileId']; $qid = (string)$body['queueId']; $ts = function ($p) { return (int)strtotime((string)($p['scheduledFor'] ?? '')); };
        $def = false; foreach (pub_queues($z, $pid) as $q) if ((string)$q['_id'] === $qid) $def = !empty($q['isDefault']);
        if ($scope === 'all') { $all = prq_all($z, $pid)[0]; }
        else { $r = pub_queue_redistribute1($z, $body); $moved = $r['moved']; $all = $r['after']; $own = $r['own']; $sel = $r['others']; }
        foreach ($all as $cid => $list) foreach ($list as $id => $p) {
            if ($ts($p) <= $now) continue;
            if ($scope === 'all') { $oq = (string)($p['queueId'] ?? ''); $other = !empty($p['queuedFromProfile']) && ($oq !== '' ? $oq !== $qid : !$def); // منشورات طابور آخر تبقى له
                if ($ts($p) > $now + PRQ_NEAR && !$other && ps_allowed($p, true)) { $sel[$id] = $p; continue; } }
            elseif (isset($sel[$id])) { $sel[$id] = $p; continue; }
            elseif (empty($p['queuedFromProfile'])) $rest++;
            $busy[$ts($p)] = 1;
        }
        $todo = [];
        if ($scope !== 'all') foreach ($sel as $id => $p) foreach ($r['was'] as $wid => $w) if (trim((string)($w['content'] ?? '')) !== '' && trim((string)$w['content']) === trim((string)($p['content'] ?? '')) && $ts($w) === $ts($p) && isset($all[$own][$wid])) { // نسخة منشور في الطابور تأخذ موعده الجديد
            if (($to = $ts($all[$own][$wid])) !== $ts($p)) $todo[] = [(string)$id, $to, $ts($p)]; unset($sel[$id]); break; }
        $todo = array_merge($todo, prq_plan($sel, (array)$body['slots'], (string)$body['timezone'], $busy));
    } finally { ZernioMulti::$solo = $so; }
    $st += ['moved' => $moved, 'bad' => 0, 'why' => '', 'rest' => $rest, 'last' => $todo ? max(array_column($todo, 1)) : 0]; $st['at'] = time();
    if (!$todo) { save_setting(prq_key(), ''); pub_queue_rs(['s' => 'done'] + $st); return; }
    save_setting(prq_key(), json_encode(['k' => bin2hex(random_bytes(6)), 'slots' => $body['slots'], 'tz' => $body['timezone'], 'n' => count($todo), 'i' => 0, 'todo' => $todo, 'st' => $st]));
    pub_queue_rs(['s' => 'run', 'n1' => 0, 'n2' => count($todo), 'job' => 1] + $st);
}
/** كل المجدول [اتصال => [رقم => منشور]] ورقم الاتصال صاحب الطابور */
function prq_all(Zernio $z, string $pid): array
{
    if ($z instanceof ZernioMulti && $z->isMulti()) return [$z->scheduledByConnection(), $z->connectionOfProfile($pid)];
    $was = Zernio::$noCache; Zernio::$noCache = true; $o = [];
    try { for ($pg = 1; $pg <= 30; $pg++) { $l = (array)($z->posts(['status' => 'scheduled', 'limit' => 100, 'page' => $pg, 'sortBy' => 'scheduled-asc', 'profileId' => $pid])['posts'] ?? []); foreach ($l as $p) if (!empty($p['_id']) && !empty($p['scheduledFor'])) $o[(string)$p['_id']] = $p; if (count($l) < 100) break; } }
    finally { Zernio::$noCache = $was; }
    return [[0 => $o], 0];
}

/** ينقل منشورًا واحدًا. ok نُقل، skip غيّره أحد أو نُشر، busy الخدمة مزدحمة فنعيد بعد قليل */
function prq_one(Zernio $z, string $id, int $to, int $old, string &$why): string
{
    try {
        $p = pub_get_post($z, $id); $at = (int)strtotime((string)($p['scheduledFor'] ?? ''));
        if (abs($at - $to) < 60) return 'ok';
        if (($p['status'] ?? '') !== 'scheduled' || abs($at - $old) >= 60) return 'skip';
        $b = ['content' => (string)($p['content'] ?? ''), 'platforms' => ps_platforms($p), 'timezone' => site_timezone(), 'scheduledFor' => ps_utc(new DateTime('@' . $to))]; if ($m = ps_media($p)) $b['mediaItems'] = Zernio::uniqueMedia($m);
        $r = $z->request('PUT', '/v1/posts/' . rawurlencode($id), [], $b); $got = (string)($r['post']['scheduledFor'] ?? '') ?: (string)(pub_get_post($z, $id)['scheduledFor'] ?? '');
        if (abs((int)strtotime($got) - $to) >= 60) ps_reschedule($z, $id, new DateTime('@' . $to)); // الخدمة أعادته إلى موعد طابورها: بقية الطرق
        return 'ok';
    } catch (Throwable $e) {
        $c = $e instanceof ZernioException ? (int)$e->status : -1; if ($c === 404) return 'skip'; if ($c === 429 || $c === 0 || $c === 408 || $c >= 500) { $why = ps_err($e); return 'busy'; }
        if ($c === 400) try { ps_reschedule($z, $id, new DateTime('@' . $to)); return 'ok'; } catch (Throwable $e2) { $e = $e2; }
        $why = ps_err($e); error_log('queue redistribute: ' . $e->getMessage()); return 'bad';
    }
}

/** يكمل الخطة المحفوظة حتى تنتهي أو ينتهي وقته. طلب واحد فقط يعمل لكل شركة */
function prq_run(Zernio $z, int $sec = 230): void
{
    if (!prq_load()) return; for ($i = 0; !ps_lock('qredist'); $i++) { if ($i >= 12) return; sleep(1); }
    $so = ZernioMulti::$solo; $nc = Zernio::$noCache; ZernioMulti::$solo = true; Zernio::$noCache = true; ignore_user_abort(true); @set_time_limit($sec + 50); $end = time() + $sec; $wait = 0;
    try {
        $j = prq_load(); if (!$j) return; $k = $j['k']; $dirty = 0; $lastSave = 0; $max = max(array_column($j['todo'], 1));
        $save = function () use (&$j, $k): bool { $c = prq_load(); if (!$c || $c['k'] !== $k) return false; // بدأ أحد توزيعًا أحدث: ينتهي هذا
            $j['st']['at'] = time(); $done = $j['i'] >= $j['n']; save_setting(prq_key(), $done ? '' : json_encode($j)); pub_queue_rs(['s' => $done ? 'done' : 'run', 'n1' => $j['i'], 'n2' => $j['n'], 'job' => 1] + $j['st']); return true; };
        while ($j['i'] < $j['n'] && time() < $end) {
            [$id, $to, $old] = $j['todo'][$j['i']];
            if ($to <= time() + 120) { $n = prq_slots($j['slots'], $j['tz'], 1, [], $max); if (!$n) break; $to = $max = $n[0]; $j['todo'][$j['i']][1] = $to; $j['st']['last'] = $to; } // فات الموعد أثناء الانتظار: بعد آخر المواعيد
            $why = ''; $r = $old <= time() + 60 ? 'skip' : prq_one($z, (string)$id, (int)$to, (int)$old, $why);
            if ($r === 'busy') { $j['try'] = ($j['try'] ?? 0) + 1; if ($j['try'] <= 40) { if (!$save()) return; $wait = min(30, max(3, $wait * 2)); if (time() + $wait >= $end) break; sleep($wait); continue; } $r = 'bad'; }
            $wait = 0; $j['try'] = 0; $j['i']++; if ($r === 'ok') $j['st']['moved']++; else { $j['st']['bad']++; if ($why !== '' && $j['st']['why'] === '') $j['st']['why'] = $why; }
            if (++$dirty >= 5 || time() - $lastSave > 5) { if (!$save()) return; $dirty = 0; $lastSave = time(); }
        }
        $save();
    } finally { ZernioMulti::$solo = $so; Zernio::$noCache = $nc; ps_unlock('qredist'); }
}
/** خطة توقفت (انتهى وقت طلبها)؟ تُستدعى من صفحة مفتوحة بعد إرسال ردها */
function prq_stalled(): bool { $j = prq_load(); return $j && (int)($j['st']['at'] ?? 0) < time() - 40; }
