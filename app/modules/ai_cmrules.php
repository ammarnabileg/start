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
function acr_counters(): array { return ['n', 'log', 'ds', 'df', 'pp', 'np', 'dc']; }

function acr_put(int $wid, array $rule): void
{
    acr_edit($wid, function (array $all) use ($rule) {
        foreach ($all as $i => $r) if (($r['id'] ?? '') === $rule['id']) {
            foreach (acr_counters() as $k) if (isset($r[$k])) $rule[$k] = $r[$k];
            if (!empty($rule['on']) && !empty($r['on']) && isset($r['ef'])) $rule['ef'] = $r['ef'];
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
    if ($on && empty($r['on'])) { $r['since'] = time(); unset($r['ef'], $r['stop']); }
    $r['on'] = $on ? 1 : 0;
    return $r;
}

function acr_delete(int $wid, string $id): bool
{
    $hit = false;
    acr_edit($wid, function (array $all) use ($id, &$hit) {
        return array_filter($all, function ($r) use ($id, &$hit) { if (($r['id'] ?? '') !== $id) return true; $hit = true; return false; });
    });
    if ($hit) acr_sug_edit($wid, function (array $q) use ($id) { return array_filter($q, function ($x) use ($id) { return ($x['rule'] ?? '') !== $id; }); });
    return $hit;
}

function acr_is_id(string $id): bool { return strncmp($id, 'ai_', 3) === 0; }

/** نفس شكل أتمتة Zernio حتى تُعرض في القائمة نفسها */
function acr_as_item(array $r): array
{
    $dm = ($r['trig'] ?? '') === 'dm';
    return ['id' => $r['id'], '_id' => $r['id'], 'ai' => (($r['mode'] ?? 'ai') === 'ai' ? 1 : 0), 'local' => 1, 'name' => (string)$r['name'], 'platform' => (string)$r['plat'], 'accountId' => (string)$r['acc'],
        'sug' => empty($r['sug']) ? 0 : 1, 'hf' => (string)($r['hf'] ?? ''), 'ht' => (string)($r['ht'] ?? ''), 'hd' => array_map('intval', (array)($r['hd'] ?? [])), 'cap' => (int)($r['cap'] ?? 0), 'stop' => (int)($r['stop'] ?? 0),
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

/** كلمات تلتقي: رسالة واحدة قد تشغّل الاثنين. بلا كلمات = أي رسالة */
function acr_kw_meet(array $a, string $am, array $b, string $bm): bool
{
    $n = function (array $k) { return array_values(array_filter(array_map(function ($x) { return acr_norm((string)$x); }, $k), 'strlen')); }; $a = $n($a); $b = $n($b);
    if (!$a || !$b) return true;
    foreach ($a as $x) foreach ($b as $y) if ($x === $y || ($am !== 'exact' && mb_strpos($y, $x) !== false) || ($bm !== 'exact' && mb_strpos($x, $y) !== false)) return true;
    return false;
}
/** أسماء ما يعمل الآن على رسائل الحساب نفسه بكلمات تلتقي مع هذه: قد يصل العميل ردان. $except: معرّفات لا تُحسب */
function acr_overlaps(int $wid, Zernio $z, string $acc, array $kw, string $match, array $except = []): array
{
    $o = [];
    foreach (acr_all($wid) as $r) if (!empty($r['on']) && ($r['trig'] ?? '') === 'dm' && (string)$r['acc'] === $acc && !in_array($r['id'], $except, true) && acr_kw_meet($kw, $match, (array)($r['kw'] ?? []), (string)($r['match'] ?? 'contains'))) $o[] = (string)$r['name'];
    $n = 0;
    foreach (ip_workflows($z, 'active') as $w) {
        $id = (string)($w['id'] ?? $w['_id'] ?? ''); if (($w['status'] ?? '') !== 'active' || acr_item_acc($w) !== $acc || in_array($id, $except, true)) continue;
        if (empty($w['nodes']) && ++$n <= 8) try { $w = ip_workflow($z, $id) + $w; } catch (Throwable $e) {}
        $t = null; foreach ((array)($w['nodes'] ?? []) as $x) if (($x['type'] ?? '') === 'trigger') { $t = (array)($x['config'] ?? []); break; }
        if ($t !== null && ($t['triggerType'] ?? 'inbound_message') !== 'inbound_message') continue;
        if ($t === null || acr_kw_meet($kw, $match, (array)($t['keywords'] ?? []), (string)($t['matchType'] ?? 'contains'))) $o[] = (string)($w['name'] ?? $id);
    }
    return array_values(array_unique($o));
}
/** سؤال التداخل كما يُعرض، أو '' */
function acr_overlap_ask(array $names): string { return $names ? t('يعمل الآن على الحساب نفسه وبكلمات مشتركة: %s. قد يصل العميل ردان على الرسالة نفسها.', '«' . implode('»، «', array_slice($names, 0, 3)) . '»' . (count($names) > 3 ? ' +' . (count($names) - 3) : '')) : ''; }

/**
 * سجل ما رُدّ عليه من التعليقات (مشترك مع الرد العام). القيمة وقت الرد، فيُحذف القديم بالعمر لا بالعدد:
 * التعليق الأقدم من 3 أيام لا يُرَدّ عليه أصلًا. والعدد سقف احتياطي للشركات الكثيفة جدًا.
 */
function acr_done_trim(array $d): array
{
    $old = time() - 4 * 86400; $d = array_filter($d, function ($v, $k) use ($old) { return !(is_int($v) && $v > 1e9 && $v < $old && preg_match('/^(cm|pm|hs):/', (string)$k)); }, ARRAY_FILTER_USE_BOTH);
    return array_slice($d, -12000, null, true);
}

/** أحدث المحادثات صفحة بعد صفحة حتى ما قبل $since (بحد 6 صفحات)، حتى لا تضيع محادثات تحركت بين دورتين */
function acr_convs(Zernio $z, int $since): array
{
    $o = []; $cur = null;
    for ($i = 0; $i < 6; $i++) {
        try { $r = $z->conversations(['limit' => 50, 'profileId' => zernio_profile()] + ($cur !== null ? ['cursor' => $cur] : [])); } catch (Throwable $e) { if (!$i) throw $e; error_log('acr conv page: ' . $e->getMessage()); break; }
        $l = (array)($r['data'] ?? []); $min = PHP_INT_MAX; foreach ($l as $c) { $o[(string)($c['id'] ?? '') . '|' . (string)($c['accountId'] ?? '')] = $c; $t = acr_time($c['lastMessageAt'] ?? $c['updatedTime'] ?? null); if ($t) $min = min($min, $t); }
        $p = (array)($r['pagination'] ?? []); $nx = (string)($p['nextCursor'] ?? $p['cursor'] ?? '');
        if (!$l || empty($p['hasMore']) || $nx === '' || $nx === $cur || $min < $since) break; $cur = $nx;
    }
    return array_values($o);
}

/** سطر في سجل القاعدة + العدّادات. $inc: n تشغيل، ds رسالة خاصة أُرسلت، df رسالة خاصة فشلت */
function acr_note(int $wid, string $id, string $who, string $contact, string $in, string $out, string $st, array $inc = []): void
{
    acr_edit($wid, function (array $all) use ($id, $who, $contact, $in, $out, $st, $inc) {
        foreach ($all as $i => $r) if (($r['id'] ?? '') === $id) {
            if (($r['trig'] ?? '') === 'dm' && !isset($r['ds'])) $r['ds'] = (int)($r['n'] ?? 0);
            foreach ($inc as $k => $v) $r[$k] = (int)($r[$k] ?? 0) + $v;
            if ($contact !== '' && !empty($inc['n'])) { $h = substr(md5($contact), 0, 10); $pp = (array)($r['pp'] ?? []); if (!in_array($h, $pp, true)) { $pp[] = $h; $r['np'] = (int)($r['np'] ?? 0) + 1; $r['pp'] = array_slice($pp, -300); } }
            if (!empty($inc['n'])) { $day = acr_day(); $r['dc'] = [$day, (($r['dc'][0] ?? '') === $day ? (int)($r['dc'][1] ?? 0) : 0) + 1]; }
            if ($st === 'sent') unset($r['ef']);
            $r['log'][] = ['at' => time(), 'who' => $who, 'in' => mb_substr($in, 0, 200), 'out' => mb_substr($out, 0, 300), 'st' => $st];
            $r['log'] = array_slice((array)$r['log'], -30);
            $all[$i] = $r;
        }
        return $all;
    });
}

/* ---------- حدود القاعدة: ساعات العمل، الحد اليومي، الإيقاف بعد أخطاء متتالية ---------- */

/** اليوم بتوقيت الشركة */
function acr_day(): string { return fmt_date(date('Y-m-d H:i:s'), 'Y-m-d'); }

/** هل ترسل القاعدة الآن؟ '' نعم، 'hours' خارج ساعات العمل، 'cap' بلغت الحد اليومي. $sent: ما أُرسل في هذا التشغيل. الاقتراح لا يرسل شيئًا فلا حد له */
function acr_gate(array $r, int $sent = 0, ?string $now = null): string
{
    if (!empty($r['sug'])) return '';
    [$dw, $h] = explode(' ', $now ?? fmt_date(date('Y-m-d H:i:s'), 'w G')); $dw = (int)$dw; $h = (int)$h;
    $f = $r['hf'] ?? ''; $t = $r['ht'] ?? ''; $days = array_map('intval', (array)($r['hd'] ?? []));
    if ($f !== '' && $t !== '' && (int)$f !== (int)$t) { $f = (int)$f; $t = (int)$t;
        if ($f < $t ? ($h < $f || $h >= $t) : ($h < $f && $h >= $t)) return 'hours';
        if ($f > $t && $h < $t) $dw = ($dw + 6) % 7; // دوام يعبر منتصف الليل: الساعات الأولى تتبع اليوم السابق
    }
    if ($days && !in_array($dw, $days, true)) return 'hours';
    $cap = (int)($r['cap'] ?? 0); $d = (array)($r['dc'] ?? []);
    return $cap > 0 && (($d[0] ?? '') === acr_day() ? (int)($d[1] ?? 0) : 0) + $sent >= $cap ? 'cap' : '';
}

/** 3 أخطاء متتالية في عناصر مختلفة توقف القاعدة وتنبّه المديرين. إعادة محاولة العنصر نفسه لا تُعدّ خطأ جديدًا */
function acr_fail(int $wid, string $id, string $item): void
{
    $stop = '';
    acr_edit($wid, function (array $all) use ($id, $item, &$stop) {
        foreach ($all as $i => $r) if (($r['id'] ?? '') === $id && !empty($r['on'])) {
            $ef = (array)($r['ef'] ?? []); $h = substr(md5($item), 0, 10); if (!in_array($h, $ef, true)) $ef[] = $h; $r['ef'] = $ef;
            if (count($ef) >= 3) { $r['on'] = 0; $r['stop'] = time(); $stop = (string)$r['name']; }
            $all[$i] = $r;
        }
        return $all;
    });
    if ($stop === '') return;
    log_activity('automation.autostop', $stop);
    try { foreach (ws_can_users('automations.manage') as $u) crm_notify($u, null, 'handoff', ['توقّف الرد التلقائي «%s» بعد 3 أخطاء متتالية. راجع السبب ثم شغّله من جديد.', $stop]); } catch (Throwable $e) { error_log('acr stop: ' . $e->getMessage()); }
}

/* ---------- الردود المقترحة: تُكتب ولا تُرسل حتى يوافق عضو ---------- */

function acr_sug_all(int $wid): array { $q = json_decode((string)setting('acr_sug_' . $wid, ''), true); return is_array($q) ? array_values($q) : []; }
function acr_sug_edit(int $wid, callable $fn): array { return setting_json_edit('acr_sug_' . $wid, function (array $q) use ($fn) { return array_slice(array_values($fn(array_values($q))), -100); }); }

/** اقتراح جديد. رسالة أحدث في المحادثة نفسها تحل محل اقتراحها السابق. تنبيه واحد حين تصبح القائمة غير فارغة */
function acr_sug_add(int $wid, array $rule, array $x): void
{
    $was = 0; $full = false; $x += ['id' => bin2hex(random_bytes(6)), 'rule' => (string)$rule['id'], 'name' => (string)$rule['name'], 'plat' => (string)$rule['plat'], 'at' => time()];
    acr_sug_edit($wid, function (array $q) use ($x, &$was, &$full) { $was = count($q); $q = array_filter($q, function ($o) use ($x) { return ($o['key'] ?? '') !== $x['key']; }); if (count($q) >= 100) $full = true; $q[] = $x; return $q; });
    if ($full) save_setting('acr_sug_full_' . $wid, (string)time()); // القائمة تحتفظ بآخر 100: الصفحة تقول إن الأقدم حُذف
    if (!$was) try { foreach (ws_can_users('automations.manage') as $u) crm_notify($u, null, 'handoff', ['رد مقترح ينتظر موافقتك في صفحة الردود التلقائية: %s', $x['name']]); } catch (Throwable $e) { error_log('acr sug: ' . $e->getMessage()); }
}

/** رسالة خاصة مضى عليها أكثر من 24 ساعة: المنصات الثلاث ترفض الرد الحر بعدها */
function acr_sug_late(array $x): bool { return ($x['kind'] ?? '') === 'dm' && in_array($x['plat'] ?? '', ['facebook', 'instagram', 'whatsapp'], true) && (int)($x['mt'] ?? $x['at'] ?? 0) < time() - 86400; }
/** اقتراح محادثة بعينها، أو null */
function acr_sug_conv(int $wid, string $conv, string $acc): ?array { foreach (acr_sug_all($wid) as $x) if (($x['key'] ?? '') === 'dm:' . $conv && (string)$x['acc'] === $acc) return $x; return null; }
/** أُرسل رد من مكان آخر (صفحة الرسائل أو التعليقات): يُزال الاقتراح من كل الأماكن */
function acr_sug_forget(int $wid, string $kind, string $id): void
{
    $k = $kind === 'dm' ? 'conv' : 'cid'; $m = function ($x) use ($kind, $id, $k) { return ($x['kind'] ?? '') === $kind && (string)($x[$k] ?? '') === $id; };
    if ($id === '' || !array_filter(acr_sug_all($wid), $m)) return;
    acr_sug_edit($wid, function (array $q) use ($m) { return array_filter($q, function ($x) use ($m) { return !$m($x); }); });
}

/** يأخذ الاقتراح من القائمة: من يأخذه أولًا يرسله، فلا يُرسل مرتين */
function acr_sug_take(int $wid, string $sid): ?array
{
    $hit = null; acr_sug_edit($wid, function (array $q) use ($sid, &$hit) { return array_filter($q, function ($x) use ($sid, &$hit) { if (($x['id'] ?? '') !== $sid || !acr_acc_ok((string)$x['acc'])) return true; $hit = $x; return false; }); });
    return $hit;
}

/** إرسال اقتراح وافق عليه عضو. يعيد '' أو سبب التعذّر */
function acr_sug_send(int $wid, Zernio $z, string $sid, string $rt, string $dt): string
{
    $x = acr_sug_take($wid, $sid); if (!$x) return t('أُرسل هذا الاقتراح أو حُذف من قبل.');
    $back = function (array $x) use ($wid) { acr_sug_edit($wid, function (array $q) use ($x) { $q[] = $x; return $q; }); };
    if ($rt === '' && $dt === '') { $back($x); return t('اكتب نص الرد.'); }
    $acc = (string)$x['acc'];
    try {
        if ($x['kind'] === 'dm') {
            if (acr_sug_late($x)) { $back(['rt' => $rt] + $x); return t('مضى أكثر من 24 ساعة على رسالة العميل، فلا تقبل المنصة هذا الرد. افتح المحادثة.'); }
            if (msg_last_dir($z->messages((string)$x['conv'], $acc)) === 'outgoing') return t('ردّ الفريق على هذه المحادثة من قبل، فأُزيل الاقتراح.');
            $rs = mo_send('sug:' . $sid, function () use ($z, $x, $acc, $rt) { $z->sendMessage((string)$x['conv'], $acc, $rt); }, 86400, function (int $s) use ($z, $x, $acc) { foreach (mo_out_list($z, (string)$x['conv'], $acc) as $o) if ($o[1] >= $s) return true; return false; });
            if ($rs === 'unsure' || $rs === 'busy') { $back(['rt' => $rt] + $x); return t('لم يصلنا تأكيد من المنصة، وربما وصلت الرسالة. راجع المحادثة قبل إعادة الإرسال.'); }
            wq_replied($wid, (string)$x['conv']); if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $rt, 'c:' . $x['conv']);
            acr_note($wid, (string)$x['rule'], (string)$x['who'], (string)$x['conv'], (string)$x['in'], $rt, 'sent', ['n' => 1, 'ds' => 1]);
        } else {
            $l = $z->comments((string)$x['post'], $acc); foreach ((array)($l['comments'] ?? $l['data'] ?? []) as $c) if ((string)($c['id'] ?? '') === (string)$x['cid'] && array_filter((array)($c['replies'] ?? []), function ($r) { return !empty($r['from']['isOwner']); })) return t('ردّ الفريق على هذا التعليق من قبل، فأُزيل الاقتراح.');
            if ($rt !== '') {
                $rs = mo_send('sug:' . $sid, function () use ($z, $x, $acc, $rt) { $z->replyComment((string)$x['post'], $acc, $rt, (string)$x['cid']); }, 86400, function (int $s) use ($z, $x, $acc) { foreach (mo_owner_replies($z, (string)$x['post'], $acc)[(string)$x['cid']] ?? [] as $o) if ($o[1] >= $s) return true; return false; });
                if ($rs === 'unsure' || $rs === 'busy') { $back(['rt' => $rt, 'dt' => $dt] + $x); return t('لم يصلنا تأكيد من المنصة، وربما نُشر الرد. راجع التعليق قبل إعادة الإرسال.'); }
                if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $rt, 'p:' . $x['post']); acr_note($wid, (string)$x['rule'], (string)$x['who'], (string)$x['contact'], (string)$x['in'], $rt, 'sent', ['n' => 1]); }
            if ($dt !== '') try { $ps = mo_try('sug:pm:' . $sid, function () use ($z, $x, $acc, $dt) { ip_private_reply($z, (string)$x['post'], (string)$x['cid'], $acc, $dt); }); if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $dt); acr_note($wid, (string)$x['rule'], (string)$x['who'], (string)$x['contact'], (string)$x['in'], $dt, $ps ? 'dm_sent' : 'unsure', ['ds' => 1] + ($rt === '' ? ['n' => 1] : [])); }
            catch (Throwable $e) { if ($rt === '') throw $e; error_log('acr sug pm: ' . $e->getMessage()); acr_note($wid, (string)$x['rule'], (string)$x['who'], (string)$x['contact'], (string)$x['in'], $e->getMessage(), 'dm_failed', ['df' => 1]); return t('أُرسل الرد العام، وتعذّر إرسال الرسالة الخاصة.'); }
        }
    } catch (Throwable $e) { $x['rt'] = $rt; $x['dt'] = $dt; $back($x); return acr_error_text($e); }
    log_activity('automation.sug_send', (string)$x['name']);
    return '';
}

/** آخر 10 تعليقات أو رسائل حقيقية من العملاء على الحساب: قراءة فقط، بلا رد وبلا ذكاء اصطناعي. قراءة متوازية بمهلة كلية 10 ثوانٍ، و$part = لم يصل كل شيء */
function acr_recent(Zernio $z, string $acc, bool $dm, string $post = '', ?bool &$part = null): array
{
    $o = []; $end = microtime(true) + 10; $part = false;
    // يجلب معًا ويعيد ما وصل في المهلة؛ وبلا جلب متوازٍ يقرأ واحدًا واحدًا حتى المهلة
    $ready = function (array $reqs) use ($z, $end, &$part): array { $left = (int)floor($end - microtime(true)); if ($left < 1) { $part = true; return []; } $k = $z->prefetch($reqs, $left); if ($k === null) return array_keys($reqs); if (count($k) < count($reqs)) $part = true; return $k; };
    if ($dm) {
        $cs = array_slice(array_values(array_filter((array)($z->conversations(['limit' => 50, 'profileId' => zernio_profile(), 'accountId' => $acc])['data'] ?? []), function ($c) use ($acc) { return (string)($c['accountId'] ?? '') === $acc; })), 0, 12);
        $rd = $ready(array_map(function ($c) use ($acc) { return ['/v1/inbox/conversations/' . rawurlencode((string)$c['id']) . '/messages', Zernio::messagesQuery($acc)]; }, $cs));
        foreach ($rd as $i) { $c = $cs[$i]; if (count($o) >= 10) break; if (microtime(true) > $end) { $part = true; break; }
            try { $mr = $z->messages((string)$c['id'], $acc); } catch (Throwable $e) { continue; }
            $in = null; foreach ((array)($mr['messages'] ?? $mr['data'] ?? []) as $m) { $tx = trim((string)($m['message'] ?? $m['text'] ?? '')); if ($tx !== '' && ($m['direction'] ?? '') !== 'outgoing') $in = ['who' => (string)($c['participantName'] ?? ''), 'tx' => $tx, 'at' => acr_time($m['createdAt'] ?? null)]; }
            if ($in) $o[] = $in;
        }
    } else {
        $ps = array_slice(array_values(array_filter((array)($z->commentedPosts(['limit' => 50, 'profileId' => zernio_profile(), 'accountId' => $acc])['data'] ?? []), function ($p) use ($acc, $post) { return (string)($p['accountId'] ?? '') === $acc && ($post === '' || in_array($post, [(string)($p['platformPostId'] ?? ''), (string)($p['id'] ?? '')], true)); })), 0, 6);
        $rd = $ready(array_map(function ($p) use ($acc) { return ['/v1/inbox/comments/' . rawurlencode((string)$p['id']), ['accountId' => $acc, 'limit' => 100]]; }, $ps));
        foreach ($rd as $i) { $p = $ps[$i]; if (microtime(true) > $end) { $part = true; break; }
            try { $l = $z->comments((string)$p['id'], $acc); } catch (Throwable $e) { continue; }
            foreach ((array)($l['comments'] ?? $l['data'] ?? []) as $c) { $tx = trim((string)($c['message'] ?? '')); if ($tx !== '' && empty($c['from']['isOwner'])) $o[] = ['who' => (string)($c['from']['name'] ?? ''), 'tx' => $tx, 'at' => acr_time($c['createdTime'] ?? $c['createdAt'] ?? null)]; }
        }
    }
    usort($o, function ($a, $b) { return $b['at'] <=> $a['at']; });
    return array_slice($o, 0, 10);
}

/** رسالة تحتاج إنسانًا: بريد التحويل المحدد في قاعدة المعرفة + تنبيه للمديرين */
function acr_handoff(int $wid, array $rule, string $who, string $in, string $reason, string $link): void
{
    log_activity('ai.handoff', $rule['name'] . ' ' . $reason);
    try { if (function_exists('kb_handoff_email')) kb_handoff_email($wid, $who, (string)$rule['plat'], $in, $reason, base_url() . '/' . $link); } catch (Throwable $e) { error_log('acr handoff mail: ' . $e->getMessage()); }
    try { if (function_exists('crm_notify') && function_exists('ws_approvers')) foreach (ws_approvers() as $u) crm_notify($u, null, 'handoff', ['%s ينتظر ردًا من الفريق: %s', $who !== '' ? $who : note('عميل'), mb_substr($in, 0, 160)]); } catch (Throwable $e) { error_log('acr handoff: ' . $e->getMessage()); }
}

/** نص يكتبه الذكاء الاصطناعي: [النص، يحتاج إنسانًا؟، السبب] */
function acr_ai_text(int $wid, array $cfg, string $tx, string $channel, string $ins, string $hist = '', ?string $logAcc = null): array
{
    $ctx = trim($ins) !== '' ? t('تعليمات صاحب الصفحة للرد: %s', trim($ins)) : '';
    $d = ai_decide($wid, $cfg, $tx, $channel, trim($ctx . "\n" . $hist)); if ($logAcc !== null) kbq_log($wid, $tx, $logAcc, $d, $channel);
    $x = utrim((string)($d['reply'] ?? ''), " \n\"'«»");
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
    foreach (['old' => t('قبل تشغيل القاعدة أو أقدم من مدة الرد: %s'), 'word' => t('بلا كلمة مطابقة: %s'), 'done' => t('عولجت من قبل: %s'), 'team' => t('ردّ عليها الفريق: %s'), 'hours' => t('تنتظر ساعات العمل: %s'), 'cap' => t('بلغت الحد اليومي: %s')] as $k => $l) if (!empty($v[$k])) $o[] = str_replace('%s', (string)(int)$v[$k], $l);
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
    $save = function () use (&$done, $key) { save_setting($key, json_encode(acr_done_trim($done))); };
    $n = 0; $fails = 0; $seen = []; $touched = false; $used = [];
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
            if (!$rule) continue; $rid = (string)$rule['id'];
            if (array_filter((array)($c['replies'] ?? []), function ($r) { return !empty($r['from']['isOwner']); })) { $done[$k] = time(); $touched = true; $hit([$rule], 'team'); continue; }
            $who = (string)($c['from']['name'] ?? ''); $contact = (string)($c['from']['id'] ?? $who);
            if (($gt = acr_gate($rule, (int)($used[$rid] ?? 0))) !== '') { $hit([$rule], $gt); continue; } // بلا حجز: يُرد عليه حين يحين الوقت، ما لم يتجاوز 3 أيام
            if ($stop !== '') { $hit([$rule], 'team'); if (!isset($done['hs:' . $cid])) { $done['hs:' . $cid] = time(); $save(); acr_note($wid, $rid, $who, $contact, $tx, $stop, 'paused'); } continue; } // بلا حجز: بعد انتهاء المدة يُرد عليه إن لم يرد الفريق
            $link = url('comments', ['post' => $pid]); $pmDone = !empty($done['pm:' . $cid]);
            try {
                // النصوص أولًا، ثم الحجز، ثم الإرسال: انقطاع التشغيل بعد الحجز لا يكرر الرد
                $hand = false; $why = ''; $tag = false;
                if (($rule['mode'] ?? 'ai') === 'fixed') $rt = trim(name_fill((string)($rule['reply'] ?? ''), $who));
                else { $ar = acr_ai_text($wid, $cfg, $tx, 'comment', (string)($rule['ins'] ?? ''), '', $acc); [$rt, $hand, $why] = $ar; $tag = !empty($ar[3]); if (!empty($ar[4])) { $rt = ''; $hand = true; $why = $ar[4]; } }
                $dt = ''; $dmode = (string)($rule['dmode'] ?? 'none');
                if (!$hand && !$tag && !$pmDone && ip_automation_dm_platform((string)($rule['plat'] ?? ''))) {
                    if ($dmode === 'fixed') $dt = trim(name_fill((string)($rule['dtext'] ?? ''), $who));
                    elseif ($dmode === 'ai' && $aiOk) { $da = acr_ai_text($wid, $cfg, $tx, 'message', (string)($rule['dins'] ?? '')); if (empty($da[4])) $dt = $da[0]; else { acr_handoff($wid, $rule, $who, $tx, $da[4], $link); acr_note($wid, $rid, $who, $contact, $tx, $da[4], 'handoff'); } }
                }
                $done[$k] = time(); $save();
                if ($hand || ($rt === '' && $dt === '' && !$pmDone)) {
                    if ($hand) acr_handoff($wid, $rule, $who, $tx, $why, $link);
                    acr_note($wid, $rid, $who, $contact, $tx, $hand || $tag ? $why : '', $hand ? 'handoff' : 'skipped'); continue;
                }
                if (!empty($rule['sug'])) { acr_sug_add($wid, $rule, ['kind' => 'cm', 'key' => $k, 'post' => $pid, 'cid' => $cid, 'acc' => $acc, 'who' => $who, 'contact' => $contact, 'in' => mb_substr($tx, 0, 600), 'rt' => $rt, 'dt' => $dt]); acr_note($wid, $rid, $who, $contact, $tx, $rt !== '' ? $rt : $dt, 'suggested'); $n++; continue; }
                if ($dt !== '') {
                    try { $ps = mo_try('acr:pm:' . $cid, function () use ($z, $pid, $cid, $acc, $dt) { ip_private_reply($z, $pid, $cid, $acc, $dt); }); if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $dt); $done['pm:' . $cid] = time(); $pmDone = true; acr_note($wid, $rid, $who, $contact, $tx, $dt, $ps ? 'dm_sent' : 'unsure', ['ds' => 1] + ($rt === '' ? ['n' => 1] : [])); }
                    catch (Throwable $e) { error_log('acr pm: ' . $e->getMessage()); acr_note($wid, $rid, $who, $contact, $tx, $e->getMessage(), 'dm_failed', ['df' => 1]); if ($rt === '') { $fails++; if ($fails >= 3) break 2; continue; } }
                }
                if ($rt !== '') {
                    // انقطاع لا رفض: ربما نُشر الرد، فيُسجَّل «غير مؤكد» ولا يُعاد وحده
                    $ps = mo_try('acr:cm:' . $cid, function () use ($z, $pid, $acc, $rt, $cid) { $z->replyComment($pid, $acc, $rt, $cid); });
                    if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $rt, 'p:' . $pid);
                    acr_note($wid, $rid, $who, $contact, $tx, $rt, $ps ? 'sent' : 'unsure', ['n' => 1]);
                }
                log_activity('ai.auto_comment', $cid); $n++; $used[$rid] = (int)($used[$rid] ?? 0) + 1;
            } catch (Throwable $e) {
                // نعيد المحاولة حتى 3 مرات، وكل محاولة فاشلة تظهر في السجل
                error_log('acr: ' . $e->getMessage()); $fk = 'cf:' . $cid; $done[$fk] = (int)($done[$fk] ?? 0) + 1;
                if ($done[$fk] >= 3) $done[$k] = time(); else unset($done[$k]);
                $save(); acr_note($wid, $rid, $who, $contact, $tx, $e->getMessage(), 'failed'); acr_fail($wid, $rid, $cid);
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
    if ($msg) $conv = [$msg]; else try { $conv = acr_convs($z, max(time() - 86400, min(array_map(function ($r) { return (int)($r['since'] ?? time()); }, $rules) ?: [time()]))); } catch (Throwable $e) { error_log('acr conv: ' . $e->getMessage()); $hit($rules, 'err'); acr_seen_put($wid, $rules, $S); return 0; }
    [$perHour, $quiet] = acr_dm_limits(); $n = 0; $fails = 0; $used = [];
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
        if (($gt = acr_gate($rule, (int)($used[$rid] ?? 0))) !== '') { $hit([$rule], $gt); continue; }
        $h = array_values(array_filter((array)($done['h:' . $id] ?? []), function ($t) { return (int)$t > time() - 3600; }));
        if (count($h) >= $perHour) { $done[$k] = 1; $save(); acr_note($wid, $rid, $who, $id, $m, '', 'limited'); continue; }
        if ($fixed && !array_filter((array)($rule['kw'] ?? [])) && (int)($done['q:' . $rid . ':' . $id] ?? 0) > time() - $quiet) { $done[$k] = 1; $save(); continue; }
        try {
            // آخر رسالة يجب أن تكون من العميل؛ وتعذّر قراءة المحادثة = محاولة لاحقة لا رد من غير تحقق
            $mr = $z->messages($id, $acc); $ms = (array)($mr['messages'] ?? ($mr['data'] ?? []));
            $last = msg_last_dir($mr); $hist = []; $human = 0; // رد الموظف بصورة أو صوت بلا نص رد أيضًا
            foreach ($ms as $x) { $tx = trim((string)($x['message'] ?? $x['text'] ?? '')); $out = ($x['direction'] ?? '') === 'outgoing'; $xt = acr_time($x['createdAt'] ?? null); if ($out && ($tx === '' || (function_exists('ai_sent_is') && !ai_sent_is($wid, $tx, 'c:' . $id, $xt)))) $human = max($human, $xt); if ($tx === '') continue; $hist[] = ($out ? 'Us: ' : 'Customer: ') . mb_substr($tx, 0, 400); }
            if ($msg) $hist[] = 'Customer: ' . mb_substr($m, 0, 400); // الإشعار يسبق سجل المحادثة
            elseif ($last === 'outgoing') { $done[$k] = 1; $save(); $hit([$rule], 'team'); continue; }
            $mark = function () use (&$done, $k, $id, $lt, $m, $msg) { $done[$k] = 1; if ($lt >= (int)(((array)($done['t:' . $id] ?? []))[0] ?? 0)) $done['t:' . $id] = [$lt, acr_last_line($m), empty($msg['noTime']) ? 0 : 1]; };
            if ($msg && $human > $lt && empty($msg['noTime'])) { $mark(); $save(); acr_note($wid, $rid, $who, $id, $m, t('موظف ردّ على العميل بعد رسالته'), 'paused'); continue; }
            $stop = acr_human($wid, 'c:' . $id, $cfg, $human, ['name' => $who, 'platform' => (string)($c['platform'] ?? $rule['plat']), 'kind' => 'msg']);
            if ($stop !== '') { $hit([$rule], 'team'); if (!isset($done['hs:' . $k])) { $done['hs:' . $k] = 1; $save(); acr_note($wid, $rid, $who, $id, $m, $stop, 'paused'); } continue; } // بلا حجز: بعد انتهاء المدة يُرد عليها إن بقيت آخر رسالة
            $hand = false; $why = ''; $guard = '';
            if ($fixed) $rt = trim(name_fill((string)($rule['text'] ?? ''), $who));
            else { $ar = acr_ai_text($wid, $cfg, $m, 'message', (string)($rule['ins'] ?? ''), implode("\n", array_slice($hist, -7, 6)), $acc); [$rt, $hand, $why] = $ar; $guard = (string)($ar[4] ?? ''); }
            $mark(); $save();
            if (!empty($rule['sug']) && $rt !== '') { acr_sug_add($wid, $rule, ['kind' => 'dm', 'key' => 'dm:' . $id, 'conv' => $id, 'acc' => $acc, 'who' => $who, 'contact' => $id, 'in' => mb_substr($m, 0, 600), 'rt' => $rt, 'dt' => '', 'why' => $guard, 'mt' => (int)$lt]); if ($fixed) { $done['q:' . $rid . ':' . $id] = time(); $save(); } acr_note($wid, $rid, $who, $id, $m, $rt, 'suggested'); $n++; continue; }
            if ($guard !== '') { // لم يجتز فحص السلامة: مسودة للمراجعة وتنبيه للفريق، كالرد العام
                $dr = ai_drafts($wid); $dr[$id] = ['text' => $rt, 't' => time(), 'handoff' => false, 'reason' => $guard, 'guard' => 1, 'acc' => $acc, 'who' => $who, 'platform' => (string)($c['platform'] ?? $rule['plat']), 'in' => mb_substr($m, 0, 400)];
                save_setting('ai_drafts_' . $wid, json_encode($dr, JSON_UNESCAPED_UNICODE)); acr_handoff($wid, $rule, $who, $m, $guard . ' - ' . t('الرد محفوظ كمسودة بانتظار مراجعتك'), url('assistant', ['tab' => 'agent']));
                acr_note($wid, $rid, $who, $id, $m, $guard, 'handoff'); continue;
            }
            if ($rt === '') {
                if ($hand) acr_handoff($wid, $rule, $who, $m, $why, url('inbox', ['c' => $id, 'a' => $acc]));
                acr_note($wid, $rid, $who, $id, $m, $why, $hand ? 'handoff' : 'skipped'); continue;
            }
            $ps = mo_try('acr:dm:' . $k . ':' . md5($m . '|' . $lt), function () use ($z, $id, $acc, $rt) { $z->sendMessage($id, $acc, $rt); }); if (function_exists('wq_replied')) wq_replied($wid, (string)$id);
            $h[] = time(); $done['h:' . $id] = $h; if ($fixed) $done['q:' . $rid . ':' . $id] = time(); $save();
            if (function_exists('ai_sent_mark')) ai_sent_mark($wid, $rt, 'c:' . $id);
            log_activity('ai.auto_reply', $id); $n++; $used[$rid] = (int)($used[$rid] ?? 0) + 1;
            acr_note($wid, $rid, $who, $id, $m, $rt, $ps ? 'sent' : 'unsure', ['n' => 1, 'ds' => 1]);
        } catch (Throwable $e) {
            error_log('acr dm: ' . $e->getMessage()); $fk = 'f:' . $k; $done[$fk] = (int)($done[$fk] ?? 0) + 1; $fails++;
            if ($done[$fk] >= 3) $done[$k] = 1; else unset($done[$k], $done['t:' . $id]);
            $save(); acr_note($wid, $rid, $who, $id, $m, $e->getMessage(), 'failed', $done[$fk] >= 3 ? ['df' => 1] : []); acr_fail($wid, $rid, $k);
        }
    }
    if (!$msg) acr_seen_put($wid, $rules, $S);
    return $n;
}

/* ---------- مشترك بين صفحتي الردود التلقائية ---------- */

/** اسم الحالة في السجل: [النص، النوع ok|bad|mute] */
function acr_status_label(string $s): array
{
    $m = ['suggested' => [t('اقتراح بانتظار الموافقة'), 'mute'], 'sent' => [t('أُرسل'), 'ok'], 'success' => [t('أُرسل'), 'ok'], 'ok' => [t('أُرسل'), 'ok'], 'completed' => [t('اكتمل'), 'ok'], 'dm_sent' => [t('أُرسلت رسالة خاصة'), 'ok'],
        'failed' => [t('فشل'), 'bad'], 'unsure' => [t('غير مؤكد: ربما وصل'), 'mute'], 'error' => [t('فشل'), 'bad'], 'dm_failed' => [t('فشلت الرسالة الخاصة'), 'bad'],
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

/** عنصر محفوظ لدى الخدمة: حسابه مسموح للعضو ومن حسابات هذه الشركة */
function acr_item_ok(Zernio $z, array $it): bool
{
    $a = acr_item_acc($it);
    return acr_acc_ok($a) && acc_here($z, $a);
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
