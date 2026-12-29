<?php
/**
 * من ألغى الاشتراك بعد إنشاء حملة واتساب أو جدولتها لا تصله الرسالة.
 * المسودة: تُبنى نسخة جديدة بلا المستبعدين ولا تُرسل وحدها.
 * المجدولة: تُلغى أولًا، وبعد تأكيد الإلغاء فقط تُجدول نسخة جديدة في الموعد نفسه. لا توجد حملتان نشطتان في أي لحظة.
 */

/** سجل خطوات كل حملة. القراءة من القاعدة مباشرة، فقد يضغط شخص «إلغاء» أثناء العمل */
function wa_sched_note(string $bid, ?array $set = null): array
{
    if ($set === null) { $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute(['wa_sched_' . (int)ws('id')]); return (array)((json_decode((string)$q->fetchColumn(), true) ?: [])[$bid] ?? []); }
    $r = [];
    setting_json_edit('wa_sched_' . (int)ws('id'), function (array $m) use ($bid, $set, &$r) {
        $m = array_filter($m, function ($e) { return is_array($e) && (int)($e['t'] ?? 0) > time() - 200 * 86400; });
        $m[$bid] = $set + ($m[$bid] ?? []) + ['t' => time()];
        $r = (array)($m[$bid] ?? []); return $m;
    });
    return $r;
}
function wa_is_cancelled(string $st): bool { return in_array($st, ['cancelled', 'canceled'], true); }

/**
 * قائمة الحملة كما هي الآن: من يبقى، ومن ألغى الاشتراك أو حُظر، والمكرر، وهل بدأ الإرسال لأحد.
 * complete: قُرئت القائمة كلها. sure: تأكدنا كذلك من كل من ألغوا الاشتراك.
 */
function wa_broadcast_people(Zernio $z, array $b): array
{
    return wa_fresh(function () use ($z, $b) {
        $id = wa_id($b['id'] ?? $b['_id'] ?? ''); $want = (int)($b['recipientCount'] ?? 0); $made = strtotime((string)($b['createdAt'] ?? '')) ?: 0;
        $rec = wa_pages(function ($l, $s) use ($z, $id) { return wa_broadcast_recipients($z, $id, $l, $s); }, 'recipients', 10000, 100);
        $un = wa_contacts_all($z, ['isSubscribed' => 'false', 'platform' => 'whatsapp'], 10000);
        $on = wa_contacts_all($z, ['isSubscribed' => 'true', 'platform' => 'whatsapp'], 10000);
        $ids = []; $ph = []; $late = 0; $known = []; $outs = wa_optouts();
        foreach (array_merge($un['rows'], $on['rows']) as $c) {
            $known[wa_id($c)] = $c; if (wa_can_message($c, $outs)) continue;
            $ids[wa_id($c)] = 1; $d = wa_digits(wa_contact_phone($c)); if ($d !== '') $ph[$d] = 1;
            if ((strtotime((string)($c['updatedAt'] ?? '')) ?: PHP_INT_MAX) >= $made) $late++;
        }
        $p = ['keep' => [], 'bad' => 0, 'dup' => 0, 'gone' => 0, 'noid' => 0, 'started' => wa_bc_nums($b)['out'] > 0, 'risk' => $late > 0 || $outs]; $seen = [];
        foreach ($rec['rows'] as $r) {
            $d = wa_digits((string)($r['platformIdentifier'] ?? '')); $cid = wa_id($r['contactId'] ?? '');
            if (!in_array((string)($r['status'] ?? ''), ['', 'pending', 'queued', 'cancelled', 'canceled', 'skipped'], true)) $p['started'] = true;
            if (isset($ids[$cid]) || ($d !== '' && (isset($ph[$d]) || wa_opted_out($d, $outs)))) { $p['bad']++; continue; }
            if ($cid === '') { $p['noid']++; continue; }
            if ($d === '' && isset($known[$cid])) $d = wa_digits(wa_contact_phone($known[$cid]));
            if (isset($p['keep'][$cid]) || ($d !== '' && isset($seen[$d]))) { $p['dup']++; continue; }
            if ($d !== '') $seen[$d] = 1;
            if ($on['complete'] && !isset($known[$cid])) { $p['gone']++; continue; } // حُذفت من جهات الاتصال
            $p['keep'][$cid] = 1;
        }
        $p['keep'] = array_map('strval', array_keys($p['keep']));
        $p['complete'] = $rec['complete'] && count($rec['rows']) >= $want; $p['sure'] = $p['complete'] && $un['complete'];
        return $p;
    });
}

/**
 * نسخة جديدة (مسودة) من الحملة بالاسم والقالب والمتغيرات والرقم نفسها لمن بقي في القائمة. لا ترسل ولا تجدول.
 * لا ترجع إلا بعد التأكد من اكتمال القائمة الجديدة، وإلا تحذف ما بنته وترمي خطأ.
 */
function wa_broadcast_rebuild(Zernio $z, array $b, array $p, ?callable $onNew = null): array
{
    if (!$p['sure'] || $p['noid']) throw new ZernioException(t('تعذّرت قراءة قائمة الحملة كاملة، فلم تُنشأ نسخة جديدة. أعد المحاولة بعد قليل.'), 503);
    if (!$p['keep']) throw new ZernioException(t('لا يبقى أحد في القائمة بعد الاستبعاد، فلم تُنشأ نسخة جديدة.'), 422);
    $acc = wa_id($b['accountId'] ?? ''); $tn = (string)($b['template']['name'] ?? ''); $tl = (string)($b['template']['language'] ?? '');
    $tpl = $acc === '' ? null : wa_find_template(wa_fresh(function () use ($z, $acc) { return wa_templates($z, $acc, 'APPROVED'); }), $tn, $tl);
    if (!$tpl) throw new ZernioException(t('القالب «%s» لم يعد مقبولًا لدى Meta، فلن تصل الرسالة. أنشئ حملة بقالب آخر.', $tn), 422);
    $map = array_filter((array)($b['template']['variableMapping'] ?? []), function ($m) { return is_array($m) && isset($m['field']); });
    if (($me = wa_map_error($tpl, $map)) !== '') throw new ZernioException($me, 422);
    $template = ['name' => $tn, 'language' => $tl]; if ($map) $template['variableMapping'] = $map;
    $n = wa_create_broadcast($z, ['profileId' => wa_id($b['profileId'] ?? '') ?: current_profile_id($z), 'accountId' => $acc, 'platform' => 'whatsapp', 'name' => (string)($b['name'] ?? ''), 'description' => (string)($b['description'] ?? ''), 'template' => $template]);
    $new = wa_id($n['id'] ?? $n['_id'] ?? '');
    if ($new === '') throw new ZernioException(t('لم يصل رقم الحملة من الخدمة. راجع قائمة المسودات قبل المحاولة مرة أخرى.'));
    try {
        if ($onNew) $onNew($new);
        $skipped = 0;
        foreach (array_chunk($p['keep'], 500) as $part) $skipped += (int)(wa_add_broadcast_recipients($z, $new, ['contactIds' => $part])['skipped'] ?? 0);
        $chk = wa_fresh(function () use ($z, $new) { return [wa_broadcast($z, $new), wa_pages(function ($l, $s) use ($z, $new) { return wa_broadcast_recipients($z, $new, $l, $s); }, 'recipients', 10000, 100)]; });
        $got = array_map(function ($r) { return wa_id($r['contactId'] ?? ''); }, $chk[1]['rows']); $count = (int)($chk[0]['recipientCount'] ?? 0);
        if (($chk[0]['status'] ?? '') !== 'draft' || !$chk[1]['complete'] || $count < 1 || count($got) !== $count || $count !== count($p['keep']) - $skipped || array_diff($got, $p['keep']) || count(array_unique($got)) !== $count)
            throw new ZernioException(t('لم تكتمل القائمة الجديدة'), 503);
        return ['id' => $new, 'count' => $count, 'removed' => $p['bad'] + $p['dup'] + $p['gone'] + $skipped];
    } catch (ZernioException $ex) {
        $gone = false; try { wa_delete_broadcast($z, $new); $gone = true; } catch (ZernioException $e2) {}
        throw new ZernioException($gone ? t('تعذّر إكمال النسخة الجديدة، فحُذفت: %s', $ex->getMessage()) : t('تعذّر إكمال النسخة الجديدة وبقيت مسودة ناقصة باسم «%s». احذفها: %s', (string)($b['name'] ?? ''), $ex->getMessage()), $ex->status);
    }
}

/** إشعار لمن جدول الحملة (أو المديرين إن لم يُعرف أو غادر الشركة)، مرة واحدة لكل سبب */
function wa_sched_tell(string $bid, string $why, callable $text, bool $mail = true): void
{
    $e = wa_sched_note($bid); if (!empty($e['told'][$why])) return;
    wa_sched_note($bid, ['told' => [$why => time()] + (array)($e['told'] ?? [])]);
    $body = $text(); $txt = with_lang((string)setting('ws_lang_' . (int)ws('id'), '') ?: lang(), function () use ($body) { return t(...array_map(function ($x) { return note_text((string)$x); }, $body)); });
    $uid = (int)($e['uid'] ?? 0);
    try {
        $st = db()->prepare("SELECT u.id, u.email FROM workspace_users m JOIN users u ON u.id = m.user_id WHERE m.workspace_id = ? AND u.id = ? AND m.status = 'active'");
        $st->execute([(int)ws('id'), $uid]); $u = $st->fetch() ?: null;
        crm_notify($u ? (int)$u['id'] : null, null, 'bc', $body); // المصفوفة: [النص، القيم...، رقم الحملة للرابط]
        if ($mail && $u) send_mail((string)$u['email'], mb_substr($txt, 0, 90), '<p dir="auto">' . e($txt) . '</p><p><a href="' . e(clean_url(base_url() . '/index.php?p=broadcasts&id=') . rawurlencode($bid)) . '">' . e((string)ws('name')) . '</a></p>', null, (int)ws('id'));
    } catch (Throwable $t) { error_log('wa_sched notify: ' . $t->getMessage()); }
}

/** يفحص الحملات المجدولة القريبة. يرجع عدد ما أُعيدت جدولته. $within بالثواني */
function wa_sched_guard(Zernio $z, int $within = 10800): int
{
    if (defined('DEMO_MODE') && DEMO_MODE) return 0;
    $lk = 'wa_sched_' . (int)ws('id') . '_' . substr(sha1((string)setting('cron_token', '')), 0, 8); $q = db()->prepare('SELECT GET_LOCK(?, 0)'); $q->execute([$lk]);
    if ((int)$q->fetchColumn() !== 1) return 0; // فحص آخر يعمل الآن
    $n = 0;
    try {
        foreach (json_decode((string)setting('wa_sched_' . (int)ws('id'), ''), true) ?: [] as $id => $e) if (!empty($e['stage'])) wa_sched_resume($z, (string)$id, $e);
        $accounts = wa_accounts($z);
        $rows = wa_fresh(function () use ($z) { return wa_pages(function ($l, $s) use ($z) { return wa_broadcasts($z, ['status' => 'scheduled', 'limit' => $l, 'skip' => $s ?: null]); }, 'broadcasts', 1000, 50)['rows']; });
        foreach ($rows as $b) {
            $at = strtotime((string)($b['scheduledAt'] ?? '')) ?: 0; $id = wa_id($b['id'] ?? $b['_id'] ?? '');
            if (($b['status'] ?? '') !== 'scheduled' || $id === '' || $at <= time() || $at > time() + $within || !wa_owned($b, $accounts)) continue;
            try { $k = wa_sched_one($z, $id); $n += $k; wa_sched_near($z, $k ? (string)(wa_sched_note($id)['new'] ?? '') : $id, $accounts); }
            catch (Throwable $t) {
                error_log('wa_sched ' . $id . ': ' . $t->getMessage());
                if (empty(wa_sched_note($id)['stage'])) wa_sched_tell($id, 'check', function () use ($b, $id) { return ['تعذّر فحص الحملة المجدولة «%s» بحثًا عمن ألغوا الاشتراك. راجعها قبل موعدها.', (string)($b['name'] ?? ''), $id]; });
            }
        }
    } finally { try { $q = db()->prepare('SELECT RELEASE_LOCK(?)'); $q->execute([$lk]); $q->fetchColumn(); } catch (Throwable $t) {} }
    return $n;
}

/** حملة مجدولة اختار صاحبها استبعاد من راسلناهم قريبًا، ثم أُرسلت حملة أخرى لبعضهم: ننبّهه ولا نلغي شيئًا */
function wa_sched_near(Zernio $z, string $id, array $accounts): void
{
    $gap = $id === '' ? 0 : (int)(wa_sched_note($id)['ex']['gap'] ?? 0); if (!$gap) return;
    $b = wa_fresh(function () use ($z, $id) { return wa_broadcast($z, $id); }); $at = strtotime((string)($b['scheduledAt'] ?? '')) ?: 0; $name = (string)($b['name'] ?? '');
    if (($b['status'] ?? '') !== 'scheduled' || $at <= time() || $at > time() + 10800) return; // قرب الموعد فقط: قبله قد يتغير العدد
    try {
        $rt = wa_recent_to($z, $accounts, $gap, $id, false); if (!$rt) return;
        $pr = wa_fresh(function () use ($z, $id) { return wa_bc_people_rows($z, $id); }); if (!$pr['complete']) throw new ZernioException('people', 503);
    } catch (ZernioException $ex) { wa_sched_tell($id, 'nearcheck', function () use ($name, $id) { return ['تعذّر التأكد من أن مستلمي الحملة المجدولة «%s» لم تصلهم رسالة جماعية قريبًا. راجعها قبل موعدها.', $name, $id]; }, false); return; }
    $hit = count(array_filter($pr['rows'], function ($x) use ($rt) { return wa_recent_hit($rt, wa_id($x['contactId'] ?? ''), (string)($x['platformIdentifier'] ?? '')); }));
    if ($hit) wa_sched_tell($id, 'near' . $hit, function () use ($hit, $name, $id) { return ['%s من مستلمي الحملة المجدولة «%s» وصلتهم رسالة جماعية بعد جدولتها. لم نلغِها؛ راجعها قبل موعدها إن أردت.', $hit, $name, $id]; }, false);
}

function wa_sched_one(Zernio $z, string $id): int
{
    $read = function (string $x) use ($z): array { return wa_fresh(function () use ($z, $x) { return wa_broadcast($z, $x); }); };
    $b = $read($id); $at = strtotime((string)($b['scheduledAt'] ?? '')) ?: 0; $name = (string)($b['name'] ?? '');
    if (($b['status'] ?? '') !== 'scheduled' || $at <= time()) return 0;
    $p = wa_broadcast_people($z, $b);
    if (!$p['bad']) {
        if (!$p['sure'] && $p['risk']) wa_sched_tell($id, 'check', function () use ($name, $id) { return ['تعذّر فحص الحملة المجدولة «%s» بحثًا عمن ألغوا الاشتراك. راجعها قبل موعدها.', $name, $id]; });
        return 0;
    }
    $left = function (string $why, string $reason) use ($id, $name) {
        wa_sched_note($id, ['stage' => '']);
        wa_sched_tell($id, $why, function () use ($name, $reason, $id) { return ['أُلغيت الحملة المجدولة «%s» لأن فيها من ألغى الاشتراك، ولم تُجدول من جديد: %s', $name, $reason, $id]; });
    };

    // 1) الإلغاء، ولا نكمل إلا بعد أن تؤكده الخدمة
    wa_sched_note($id, ['stage' => 'cancel', 'at' => $at, 'name' => $name, 'new' => '']);
    try { wa_broadcast_action($z, $id, 'cancel'); } catch (ZernioException $ex) {}
    $b = $read($id); $st = (string)($b['status'] ?? ''); // فشل القراءة: تبقى المرحلة مسجلة ويكملها الفحص التالي
    if (!wa_is_cancelled($st)) {
        wa_sched_note($id, ['stage' => '']);
        wa_sched_tell($id, 'nocancel', function () use ($name, $id) { return ['في الحملة «%s» من ألغى الاشتراك وتعذّر إلغاؤها. ألغها بنفسك الآن.', $name, $id]; });
        return 0;
    }
    log_activity('broadcast.cancel', $name . ' (' . $p['bad'] . ')');
    $p = wa_broadcast_people($z, $b);
    if ($p['started']) { $left('left', note('كان الإرسال قد بدأ لبعض المستلمين.')); return 0; }
    if ($at < time() + 180) { $left('left', note('الموعد قريب جدًا.')); return 0; }

    // 2) النسخة الجديدة (مسودة)
    wa_sched_note($id, ['stage' => 'build']);
    try { $r = wa_broadcast_rebuild($z, $b, $p, function (string $new) use ($id) { wa_sched_note($id, ['new' => $new]); }); }
    catch (ZernioException $ex) { wa_sched_note($id, ['new' => '']); $left('left', $ex->getMessage()); return 0; }
    $new = $r['id'];
    if (!empty(wa_sched_note($id)['stop'])) { // ألغاها صاحبها أثناء العمل: رغبته أولى
        try { wa_delete_broadcast($z, $new); } catch (ZernioException $ex) {}
        wa_sched_note($id, ['stage' => '', 'new' => '']); return 0;
    }
    $n = $read($new); $why = note_from(wa_broadcast_block($z, $n));
    if ($why === '' && $at < time() + 60) $why = note('الموعد قريب جدًا.');
    if ($why === '' && !wa_is_cancelled((string)($read($id)['status'] ?? ''))) $why = note('تغيّرت حالة الحملة الأصلية.');
    if ($why !== '') { $left('left', note_list([$why, ' ', note('جهّزنا مسودة بلا المستبعدين لتراجعها.')], '')); return 0; }

    // 3) جدولة النسخة في الموعد نفسه، محاولة واحدة
    $o = wa_sched_note($id); wa_sched_note($new, ['uid' => (int)($o['uid'] ?? 0), 'at' => $at] + (!empty($o['ex']['gap']) ? ['ex' => ['gap' => (int)$o['ex']['gap']]] : []));
    wa_sched_note($id, ['stage' => 'schedule', 'removed' => $r['removed'], 'count' => $r['count']]);
    try { wa_broadcast_action($z, $new, 'schedule', ['scheduledAt' => gmdate('Y-m-d\TH:i:s\Z', $at)]); } catch (ZernioException $ex) {}
    return wa_sched_finish($z, $id);
}

/** يتأكد من نتيجة جدولة النسخة الجديدة ويبلّغ. لا يعيد طلب الجدولة أبدًا */
function wa_sched_finish(Zernio $z, string $id): int
{
    $e = wa_sched_note($id); $new = (string)($e['new'] ?? ''); $name = (string)($e['name'] ?? '');
    try { $st = (string)(wa_fresh(function () use ($z, $new) { return wa_broadcast($z, $new); })['status'] ?? ''); }
    catch (ZernioException $ex) { if ($ex->status !== 404) throw $ex; $st = ''; }
    wa_sched_note($id, ['stage' => '']);
    if (in_array($st, ['scheduled', 'sending', 'completed'], true)) {
        log_activity('broadcast.schedule', $name . ' ' . gmdate('Y-m-d\TH:i:s\Z', (int)($e['at'] ?? 0)));
        wa_sched_tell($id, 'ok', function () use ($name, $e, $id) { return ['استُبعد %s من الحملة المجدولة «%s» وبقي موعدها كما هو. المستلمون الآن: %s.', (int)($e['removed'] ?? 0), $name, (int)($e['count'] ?? 0), $id]; }, false);
        return 1;
    }
    wa_sched_tell($id, 'left', function () use ($name, $id) { return ['أُلغيت الحملة المجدولة «%s» لأن فيها من ألغى الاشتراك، ولم تُجدول من جديد: %s', $name, note('جهّزنا مسودة بلا المستبعدين لتراجعها.'), $id]; });
    return 0;
}

/** تكملة عمل انقطع في منتصفه (توقف الخادم أو انقطاع الاتصال) */
function wa_sched_resume(Zernio $z, string $id, array $e): void
{
    try {
        if ($e['stage'] === 'schedule') { wa_sched_finish($z, $id); return; }
        $st = (string)(wa_fresh(function () use ($z, $id) { return wa_broadcast($z, $id); })['status'] ?? '');
        $new = (string)($e['new'] ?? '');
        if ($e['stage'] === 'build' && $new !== '') {
            $ns = ''; try { $ns = (string)(wa_fresh(function () use ($z, $new) { return wa_broadcast($z, $new); })['status'] ?? ''); } catch (ZernioException $ex) { if ($ex->status !== 404) throw $ex; }
            if ($ns === 'draft') wa_delete_broadcast($z, $new); // قد تكون ناقصة
        }
        wa_sched_note($id, ['stage' => '', 'new' => '']);
        if (wa_is_cancelled($st)) wa_sched_tell($id, 'left', function () use ($e, $id) { return ['أُلغيت الحملة المجدولة «%s» لأن فيها من ألغى الاشتراك، ولم تُجدول من جديد: %s', (string)($e['name'] ?? ''), note('انقطع الاتصال أثناء العمل.'), $id]; });
    } catch (Throwable $t) { error_log('wa_sched resume ' . $id . ': ' . $t->getMessage()); }
}

/** بعد إلغاء اشتراك من داخل المنصة: تُفحص كل الحملات المجدولة فورًا، ولا ننتظر الفحص الدوري */
function wa_sched_now(Zernio $z): void
{
    try { $n = wa_sched_guard($z, 366 * 86400); if ($n) flash('success', t('أُعيدت جدولة %s من الحملات بلا من ألغى الاشتراك.', $n)); }
    catch (Throwable $t) { error_log('wa_sched now: ' . $t->getMessage()); }
}

/** للتشغيل الدوري: كل الشركات أولًا، قبل المهام الطويلة */
function wa_sched_tick_all(array $rows): string
{
    $n = 0; $err = 0;
    foreach ($rows as $w) if (!empty($w['has_z'])) try { $n += (int)ai_as_workspace((int)$w['id'], function () { $z = zernio_or_null(); return $z ? wa_sched_guard($z) : 0; }); } catch (Throwable $t) { $err++; }
    return 'wa_sched rebuilt=' . $n . ($err ? ' errors=' . $err : '');
}
