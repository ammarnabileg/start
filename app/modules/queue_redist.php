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

/** الخطة في جدولها، لا في الإعدادات: الإعدادات تُقرأ كلها مع كل صفحة لكل الشركات. body المواعيد (كبير ولا يتغير غالبًا)، وst التقدم */
function prq_q(string $sql, array $a): PDOStatement
{
    try { $q = db()->prepare($sql); $q->execute($a); return $q; } catch (PDOException $e) { if ((string)$e->getCode() !== '42S02') throw $e; }
    db()->exec('CREATE TABLE IF NOT EXISTS queue_jobs (workspace_id INT UNSIGNED PRIMARY KEY, k VARCHAR(16) NOT NULL, body MEDIUMTEXT NOT NULL, st TEXT NOT NULL, at INT UNSIGNED NOT NULL, next_at INT UNSIGNED NOT NULL DEFAULT 0) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $q = db()->prepare($sql); $q->execute($a); return $q;
}
/** خطة حُفظت في الإعدادات قبل هذا الجدول: تُنقل مرة واحدة */
function prq_old(): void
{
    $n = 'q_rj_' . (int)ws('id'); $v = (string)setting($n, ''); if ($v === '') return; $j = json_decode($v, true);
    if (is_array($j) && !empty($j['todo'])) prq_put($j); save_setting($n, '');
}
function prq_put(array $j): void
{
    $st = ['i' => $j['i'], 'try' => $j['try'] ?? 0, 'st' => $j['st']]; $f = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
    prq_q('REPLACE INTO queue_jobs (workspace_id, k, body, st, at, next_at) VALUES (?, ?, ?, ?, ?, ?)', [(int)ws('id'), $j['k'], json_encode(array_diff_key($j, $st), $f), json_encode($st, $f), (int)($j['st']['at'] ?? time()), (int)($j['nx'] ?? 0)]);
}
/** الخطة من القاعدة مباشرة: طلب آخر قد يكون غيّرها */
function prq_load(): ?array
{
    prq_old(); $r = prq_q('SELECT * FROM queue_jobs WHERE workspace_id = ?', [(int)ws('id')])->fetch(); if (!$r) return null;
    $j = json_decode((string)$r['body'], true); return is_array($j) ? json_decode((string)$r['st'], true) + $j : null;
}
/** نقل منشورات طابور يعمل الآن: [من، إلى]. ما توقف أكثر من نصف ساعة لا يمنع أحدًا */
function prq_moving(): ?array { $j = prq_load(); return $j && ($j['op'] ?? '') === 'mv' && (int)($j['st']['at'] ?? 0) > time() - 1800 ? [(string)$j['from'], (string)$j['to']] : null; }
/** أي خطة تعمل الآن */
function prq_active(): bool { $j = prq_load(); return $j && (int)($j['st']['at'] ?? 0) > time() - 1800; }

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
    if (!$todo) { prq_q('DELETE FROM queue_jobs WHERE workspace_id = ?', [(int)ws('id')]); pub_queue_rs(['s' => 'done'] + $st); return; }
    prq_put(['k' => bin2hex(random_bytes(6)), 'slots' => $body['slots'], 'tz' => $body['timezone'], 'n' => count($todo), 'i' => 0, 'todo' => $todo, 'st' => $st, 'nx' => time()]);
    pub_queue_rs(['s' => 'run', 'n1' => 0, 'n2' => count($todo), 'job' => 1] + $st);
}
/** كل المجدول [اتصال => [رقم => منشور]] ورقم الاتصال صاحب الطابور */
function prq_all(Zernio $z, string $pid, bool $live = true, ?bool &$cut = null, int $until = 0): array
{
    if ($z instanceof ZernioMulti && $z->isMulti()) return [$z->scheduledByConnection($live, $cut, $until), $z->connectionOfProfile($pid)];
    return [[0 => $z->scheduledAll(['profileId' => $pid], $live, $cut, $until)], 0];
}

/** يبدأ نقل منشورات الطابور $cur إلى $to ثم حذفه بعد أن يفرغ. نسخة المنشور على اتصال آخر تلحقه إلى موعده */
function prq_mv_start(Zernio $z, string $pid, array $cur, string $to, array $st): void
{
    $from = (string)$cur['_id']; [$all, $own] = prq_all($z, $pid); $ts = function ($p) { return (int)strtotime((string)$p['scheduledFor']); }; $txt = function ($p) { return trim((string)($p['content'] ?? '')); };
    $tw = []; foreach ($all as $cid => $l) if ($cid !== $own) foreach ($l as $id => $o) if ($txt($o) !== '') $tw[$ts($o) . '|' . md5($txt($o))][] = (string)$id;
    $todo = []; foreach ($all[$own] ?? [] as $id => $p) if (!empty($p['queuedFromProfile']) && (string)($p['queueId'] ?? '') === $from && $ts($p) > time() + 60) { $k = $ts($p) . '|' . md5($txt($p)); $todo[] = [(string)$id, 0, $ts($p), $txt($p) !== '' ? ($tw[$k] ?? []) : []]; unset($tw[$k]); }
    usort($todo, function ($a, $b) { return $a[2] <=> $b[2]; }); $st = ['at' => time(), 'moved' => 0, 'bad' => 0, 'why' => ''] + $st;
    prq_put(['k' => bin2hex(random_bytes(6)), 'op' => 'mv', 'pid' => $pid, 'from' => $from, 'to' => $to, 'n' => count($todo), 'i' => 0, 't0' => time(), 'todo' => $todo, 'st' => $st, 'nx' => time()]);
    pub_queue_rs(['s' => 'run', 'n1' => 0, 'n2' => count($todo), 'job' => 1] + $st);
}
/** ينقل منشورًا إلى الطابور الآخر: خدمة النشر تختار أقرب موعد فارغ، ولا يُحسب منقولًا إلا بتأكيدها */
function prq_mv_one(Zernio $z, array $j, array $it, string &$why): string
{
    [$id, , $old, $tw] = $it; $ts = function ($p) { return (int)strtotime((string)($p['scheduledFor'] ?? '')); }; $in = function (array $p) use ($j, $ts) { return (string)($p['queueId'] ?? '') === $j['to'] && $ts($p) > time(); };
    try {
        $p = null; if (time() - $j['t0'] > 120 || !empty($j['try'])) { $p = pub_get_post($z, $id); if (!$in($p) && (($p['status'] ?? '') !== 'scheduled' || (string)($p['queueId'] ?? '') !== $j['from'])) return 'skip'; } // مر وقت: ربما نُشر أو نقله أحد
        if (!$p || !$in($p)) {
            try { $r = pub_update_post($z, $id, ['queuedFromProfile' => $j['pid'], 'queueId' => $j['to']]); $p = (array)($r['post'] ?? $r); } catch (ZernioException $e) { if (ps_sure_fail($e)) throw $e; $p = []; } // رد ضائع: القراءة التالية تحسم
            if (!$in($p)) $p = pub_get_post($z, $id);
            if (!$in($p)) { $why = t('لم تؤكد خدمة النشر نقل المنشور.'); return 'bad'; }
        }
        $bad = false; foreach ($tw as $o) try { ps_reschedule($z, (string)$o, new DateTime('@' . $ts($p))); } catch (Throwable $e) { $bad = true; $why = ps_err($e); error_log('queue move copy: ' . $e->getMessage()); }
        return $bad ? 'half' : 'ok';
    } catch (Throwable $e) {
        $c = $e instanceof ZernioException ? (int)$e->status : -1; if ($c === 404) return 'skip'; $why = ps_err($e);
        if ($c === 429 || $c === 0 || $c === 408 || $c >= 500) return 'busy'; error_log('queue move: ' . $e->getMessage()); return 'bad';
    }
}
/** بعد نقل الكل: يُحذف الطابور الفارغ وحده. عدّ ناقص أو منشور باقٍ يبقيه */
function prq_mv_end(Zernio $z, array &$j): void
{
    $j['st']['del'] = false; $left = 0;
    try {
        $cut = false; $left = pub_queue_waiting($z, $j['pid'], [['_id' => $j['from']]], true, $cut)[$j['from']]['n'];
        if ($cut) $j['st']['why'] = t('المنشورات المجدولة أكثر مما يمكن عدّه هنا، فأبقينا الطابور. أعد حذفه بعد أن يُنشر بعضها.');
        elseif (!$left && !$j['st']['bad']) { pub_queue_delete($z, $j['pid'], $j['from']); $j['st']['del'] = true; log_activity('queue.delete', (string)($j['st']['n'] ?? $j['from'])); }
    } catch (Throwable $e) { $j['st']['why'] = ps_err($e); error_log('queue move end: ' . $e->getMessage()); }
    $j['st']['bad'] = max($j['st']['bad'], $left);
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
    if (!prq_load() || !ps_lock('qredist')) return; // من يعمل الآن يكمل، أو تكمل الصفحة التالية
    $so = ZernioMulti::$solo; $nc = Zernio::$noCache; ZernioMulti::$solo = true; Zernio::$noCache = true; ignore_user_abort(true); @set_time_limit($sec + 50); $end = time() + $sec; $nap = 0;
    try {
        $j = prq_load(); if (!$j) return; $k = $j['k']; $dirty = 0; $lastSave = 0; $mv = ($j['op'] ?? '') === 'mv'; $max = $mv ? 0 : max(array_column($j['todo'], 1)); $full = false;
        $save = function (int $nx = 0) use (&$j, &$full, $k, $mv, $z): bool {
            if ((string)prq_q('SELECT k FROM queue_jobs WHERE workspace_id = ?', [(int)ws('id')])->fetchColumn() !== $k) return false; // بدأ أحد توزيعًا أحدث: ينتهي هذا
            $done = $j['i'] >= $j['n']; if ($done && $mv) prq_mv_end($z, $j); $j['st']['at'] = time(); $j['nx'] = $nx;
            if ($done) prq_q('DELETE FROM queue_jobs WHERE workspace_id = ? AND k = ?', [(int)ws('id'), $k]);
            elseif ($full) { prq_put($j); $full = false; }
            else prq_q('UPDATE queue_jobs SET st = ?, at = ?, next_at = ? WHERE workspace_id = ? AND k = ?', [json_encode(['i' => $j['i'], 'try' => $j['try'] ?? 0, 'st' => $j['st']], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), time(), $nx, (int)ws('id'), $k]);
            pub_queue_rs(['s' => $done ? 'done' : 'run', 'n1' => $j['i'], 'n2' => $j['n'], 'job' => 1] + $j['st']); return true; };
        if (!$save()) return; if ($j['i'] >= $j['n']) return;
        while ($j['i'] < $j['n'] && time() < $end) {
            [$id, $to, $old] = $j['todo'][$j['i']];
            if (!$mv && $to <= time() + 120) { $n = prq_slots($j['slots'], $j['tz'], 1, [], $max); if (!$n) break; $to = $max = $n[0]; $j['todo'][$j['i']][1] = $to; $j['st']['last'] = $to; $full = true; } // فات الموعد أثناء الانتظار: بعد آخر المواعيد
            $why = ''; $r = $old <= time() + 60 ? 'skip' : ($mv ? prq_mv_one($z, $j, $j['todo'][$j['i']], $why) : prq_one($z, (string)$id, (int)$to, (int)$old, $why));
            if ($r === 'busy') { $j['try'] = ($j['try'] ?? 0) + 1; if ($j['try'] <= 40) { if (++$nap <= 3) { sleep(2); continue; } $save(time() + min(60, 5 * $j['try'])); return; } $r = 'bad'; } // زحمة طويلة: نحرر العملية، وتكمل الصفحة التالية بعد الموعد المحفوظ
            $nap = 0; $j['try'] = 0; $j['i']++; if ($r === 'ok' || $r === 'half') $j['st']['moved']++; if ($r !== 'ok') { $j['st']['bad']++; if ($why !== '' && $j['st']['why'] === '') $j['st']['why'] = $why; }
            if (++$dirty >= 5 || time() - $lastSave > 5) { if (!$save()) return; $dirty = 0; $lastSave = time(); }
        }
        $save($j['i'] < $j['n'] ? time() : 0);
    } finally { ZernioMulti::$solo = $so; Zernio::$noCache = $nc; ps_unlock('qredist'); }
}
/** خطة توقفت (انتهى وقت طلبها)؟ تُستدعى من صفحة مفتوحة بعد إرسال ردها */
function prq_stalled(): bool { prq_old(); $r = prq_q('SELECT at, next_at FROM queue_jobs WHERE workspace_id = ?', [(int)ws('id')])->fetch(); return $r && ((int)$r['next_at'] ? (int)$r['next_at'] <= time() : (int)$r['at'] < time() - 40); }
