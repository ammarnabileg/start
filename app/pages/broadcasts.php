<?php
/** الرسائل الجماعية على واتساب: مسودة، ثم مراجعة العدد، ثم إرسال أو جدولة */
$err = null;
$z = zernio_or_null($err);
$accounts = [];
$acc = null;
$apiError = null;
if ($z) {
    try {
        $accounts = wa_accounts($z);
        $acc = wa_pick_account($accounts);
    } catch (ZernioException $ex) {
        $apiError = $ex->getMessage();
    }
}
$id = (string)($_GET['id'] ?? '');
if ($id !== '' && !wa_valid_id($id)) $id = '';
$canSend = can('whatsapp.manage');
$bcKey = 'wa_bc_form_' . (int)ws('id');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $z) {
    $action = (string)($_POST['action'] ?? '');
    $bid = (string)($_POST['id'] ?? '');
    $newUrl = url('broadcasts', ['new' => 1, 'wa' => $acc]);
    if (!$canSend) { flash('error', t('إنشاء الحملات وإرسالها وإلغاؤها يتطلب صلاحية إدارة واتساب.')); redirect(url('broadcasts', array_filter(['id' => $bid ?: null, 'wa' => $acc]))); }
    if ($apiError) { flash('error', $apiError); redirect(url('broadcasts', array_filter(['id' => $bid ?: null]))); }
    if (!$acc) { flash('error', t('رقم واتساب المختار لم يعد متاحًا. لم يُنفَّذ شيء؛ اختر الرقم مرة أخرى.')); redirect(url('broadcasts')); }
    $claimed = false;
    try {
        if ($action === 'create') {
            $_SESSION[$bcKey] = array_intersect_key($_POST, array_flip(['name', 'description', 'template', 'mode', 'tags', 'contacts', 'map', 'gap']));
            if (!wa_once_take()) throw new ZernioException(t('أُرسل هذا النموذج من قبل أو انتهت صلاحيته. راجع القائمة قبل إنشاء حملة أخرى.'), 409);
            $name = trim((string)($_POST['name'] ?? ''));
            [$tplName, $tplLang] = array_pad(explode('|', (string)($_POST['template'] ?? ''), 2), 2, '');
            $mode = (string)($_POST['mode'] ?? '');
            if ($name === '' || $tplName === '') throw new ZernioException(t('اكتب اسم الحملة واختر قالبًا.'), 422);
            if (mb_strlen($name) > 120) throw new ZernioException(t('اسم الحملة أطول من %s حرفًا.', 120), 422);
            if (!in_array($mode, ['tags', 'all', 'contacts'], true)) throw new ZernioException(t('حدّد من سيستلم الرسالة.'), 422);
            $tpl = wa_find_template(wa_fresh(function () use ($z, $acc) { return wa_templates($z, $acc, 'APPROVED'); }), $tplName, $tplLang);
            if (!$tpl) throw new ZernioException(t('القالب المختار غير مقبول لدى Meta لهذا الرقم. اختر قالبًا آخر.'), 422);
            $map = wa_mapping_from_post($_POST['map'] ?? []);
            $map = array_intersect_key($map, array_flip(wa_template_var_keys($tpl)));
            if (($me = wa_map_error($tpl, $map)) !== '') throw new ZernioException($me, 422);

            // من سيستلم فعلًا: نقرأ جهات الاتصال من جديد ونستبعد من ألغى الاشتراك أو حُظر، والأرقام المكررة
            $all = wa_fresh(function () use ($z) { return wa_contacts_all($z, ['platform' => 'whatsapp', 'isSubscribed' => 'true'], 10000); });
            $outs = wa_optouts(); $okC = []; $seen = []; $dups = 0; $blocked = 0;
            foreach ($all['rows'] as $c) {
                if (!wa_can_message($c, $outs)) { $blocked++; continue; }
                $d = wa_digits(wa_contact_phone($c));
                if ($d !== '' && isset($seen[$d])) { $dups++; continue; }
                $seen[$d] = 1; $okC[wa_id($c)] = $c;
            }
            $tags = array_values(array_filter(array_map('strval', array_filter((array)($_POST['tags'] ?? []), 'is_string')), 'strlen'));
            if ($mode === 'tags' && !$tags) throw new ZernioException(t('اختر وسمًا واحدًا على الأقل، أو اختر «كل المشتركين» صراحةً.'), 422);
            if ($mode === 'contacts') {
                $want = array_values(array_unique(array_filter(array_map('strval', array_filter((array)($_POST['contacts'] ?? []), 'is_string')), 'wa_valid_id')));
                if (!$want) throw new ZernioException(t('اختر جهة اتصال واحدة على الأقل.'), 422);
                $pick = array_intersect_key($okC, array_flip($want)); $dropped = count($want) - count($pick);
            } else {
                $pick = $mode === 'all' ? $okC : array_filter($okC, function ($c) use ($tags) { return (bool)array_intersect($tags, array_map('strval', (array)($c['tags'] ?? []))); });
                $dropped = 0;
            }
            // من وصلته رسالة جماعية قريبًا
            $gap = (int)msg_in($_POST, 'gap'); if (!in_array($gap, [0, 1, 3, 7, 14, 30], true)) $gap = 0; $near = 0;
            if ($gap) {
                $rt = wa_recent_to($z, $accounts, $gap); $n0 = count($pick);
                $pick = array_filter($pick, function ($c) use ($rt) { return !wa_recent_hit($rt, wa_id($c), wa_contact_phone($c)); }); $near = $n0 - count($pick);
                if ($near && !$pick) throw new ZernioException(t('كل من اخترتهم وصلتهم رسالة جماعية أو جُدولت لهم خلال المدة المختارة (%s)، فلم تُنشأ حملة.', wa_days($gap)), 422);
            }
            // قائمة صريحة بالجهات كلما أمكن قراءتها كاملة: هكذا يُستبعد المحظور والمكرر ومن ألغى الاشتراك. القائمة الناقصة لا تُستخدم إلا بالفلتر.
            $useSeg = $mode !== 'contacts' && !$all['complete'];
            if ($useSeg && $gap && !$blocked && !$dups && !$outs) throw new ZernioException(t('قائمة جهات الاتصال كبيرة جدًا، فلا يمكن استبعاد من وصلتهم رسالة قريبًا بالكامل. اختر وسمًا أصغر أو جهات محددة، أو اختر «لا تستبعد».'), 422);
            if ($useSeg && ($blocked || $dups || $outs || $gap)) throw new ZernioException(t('قائمة جهات الاتصال كبيرة جدًا ولا يمكن استبعاد من ألغوا الاشتراك بالكامل. اختر وسمًا أصغر أو جهات محددة.'), 422);
            if (!$useSeg && !$pick) throw new ZernioException(t('لا أحد من الجهات المختارة يمكن مراسلته: ألغوا الاشتراك أو حُظروا.'), 422);

            $template = ['name' => $tplName, 'language' => $tplLang];
            if ($map) $template['variableMapping'] = $map;
            $payload = [
                'profileId' => current_profile_id($z), 'accountId' => $acc, 'platform' => 'whatsapp',
                'name' => $name, 'description' => mb_substr(trim((string)($_POST['description'] ?? '')), 0, 500), 'template' => $template,
            ];
            if ($useSeg) $payload['segmentFilters'] = ['isSubscribed' => true] + ($mode === 'tags' ? ['tags' => $tags] : []);
            $b = wa_create_broadcast($z, $payload);
            $newId = wa_id($b['id'] ?? $b['_id'] ?? '');
            if ($newId === '') throw new ZernioException(t('لم يصل رقم الحملة من الخدمة. راجع قائمة المسودات قبل المحاولة مرة أخرى.'));
            $added = 0; $skipped = 0;
            try {
                foreach ($useSeg ? [['useSegment' => true]] : array_map(function ($c) { return ['contactIds' => $c]; }, array_chunk(array_map('strval', array_keys($pick)), 500)) as $part) {
                    $r = wa_add_broadcast_recipients($z, $newId, $part); $added += (int)($r['added'] ?? 0); $skipped += (int)($r['skipped'] ?? 0);
                }
            } catch (ZernioException $ex2) {
                // مسودة بقائمة ناقصة تُرسل لجزء من الناس بلا علم المستخدم: نحذفها
                $gone = false; try { wa_delete_broadcast($z, $newId); $gone = true; } catch (ZernioException $ex3) {}
                throw new ZernioException($gone ? t('تعذّرت إضافة المستلمين، فحُذفت المسودة ولم يُرسل شيء: %s', $ex2->getMessage()) : t('تعذّرت إضافة كل المستلمين، وبقيت مسودة ناقصة باسم «%s». احذفها: %s', $name, $ex2->getMessage()), $ex2->status);
            }
            unset($_SESSION[$bcKey]);
            wa_sched_note($newId, ['ex' => ['out' => $mode === 'all' ? $blocked : 0, 'dup' => $mode === 'all' ? $dups : 0, 'near' => $near, 'gap' => $gap, 'drop' => $skipped + $dropped]]);
            log_activity('broadcast.create', $name . ($mode === 'tags' ? ' (' . wa_join($tags) . ')' : ''));
            $msg = t('أُنشئت المسودة وفيها %s مستلم. راجعها قبل الإرسال.', $added);
            if ($skipped + $dropped + $dups > 0) $msg .= ' ' . t('استُبعد %s: مكرر أو ألغى الاشتراك أو محظور.', $skipped + $dropped + $dups);
            if ($near) $msg .= ' ' . t('واستُبعد %s وصلتهم رسالة جماعية أو جُدولت لهم خلال المدة المختارة (%s).', $near, wa_days($gap));
            flash('success', $msg);
            if ($miss = wa_missing_fields($pick, $map)) flash('error', t('%s من المستلمين ينقصهم حقل مستخدم في الرسالة، وقد لا تصل إليهم. أكمل بياناتهم أو استخدم قيمة ثابتة.', $miss));
            redirect(url('broadcasts', ['id' => $newId, 'wa' => $acc]));
        }
        if (!wa_valid_id($bid)) throw new ZernioException(t('الحملة غير موجودة.'), 404);
        $b = wa_must_own(wa_fresh(function () use ($z, $bid) { return wa_broadcast($z, $bid); }), $accounts);
        $st = (string)($b['status'] ?? ''); $label = (string)($b['name'] ?? $bid);
        if ($action === 'send' || $action === 'schedule') {
            $count = (int)($b['recipientCount'] ?? 0); $iso = null;
            if ($st !== 'draft') throw new ZernioException(t('هذه الحملة أُرسلت أو جُدولت من قبل، ولم تُرسل مرة أخرى.'), 409);
            if ($count < 1) throw new ZernioException(t('لا يوجد مستلمون في هذه الحملة.'), 422);
            if (empty($_POST['confirm']) || (int)($_POST['expected'] ?? -1) !== $count) throw new ZernioException(t('أكّد العدد أولًا: الحملة الآن فيها %s مستلم.', $count), 422);
            if ($action === 'schedule') {
                $when = (string)($_POST['scheduledAt'] ?? '');
                $dt = DateTime::createFromFormat('!Y-m-d\TH:i', substr($when, 0, 16), new DateTimeZone(site_timezone()));
                if (!$dt || $dt->format('Y-m-d\TH:i') !== substr($when, 0, 16) || $dt->getTimestamp() < time() + 300) throw new ZernioException(t('اختر موعدًا بعد خمس دقائق على الأقل من الآن.'), 422);
                if ($dt->getTimestamp() > time() + 180 * 86400) throw new ZernioException(t('أبعد موعد للجدولة هو 180 يومًا.'), 422);
                $dt->setTimezone(new DateTimeZone('UTC')); $iso = $dt->format('Y-m-d\TH:i:s\Z');
            }
            if (!empty(wa_sched_note($bid)['by'])) throw new ZernioException(t('حلّت مسودة أحدث محل هذه المسودة. احذف هذه وأرسل الأحدث.'), 409);
            $why = wa_broadcast_block($z, $b, $fix); $_SESSION['wa_fix'][$bid] = $fix;
            if ($why !== '') throw new ZernioException($why, 422);
            if (($gp = (int)(wa_sched_note($bid)['ex']['gap'] ?? 0)) && ($rt = wa_recent_to($z, $accounts, $gp, $bid))) { // أُرسلت حملة أخرى بعد إنشاء هذه المسودة
                $pr = wa_fresh(function () use ($z, $bid) { return wa_bc_people_rows($z, $bid); }); if (!$pr['complete']) throw new ZernioException(t('تعذّرت قراءة قائمة الحملة كاملة، فلم يُرسل شيء. أعد المحاولة بعد قليل.'), 503);
                $hit = count(array_filter($pr['rows'], function ($x) use ($rt) { return wa_recent_hit($rt, wa_id($x['contactId'] ?? ''), (string)($x['platformIdentifier'] ?? '')); }));
                if ($hit) throw new ZernioException(t('لم يُرسل شيء: %s من المستلمين وصلتهم رسالة جماعية أو جُدولت لهم بعد إنشاء هذه المسودة. أنشئ حملة جديدة لتستبعدهم.', $hit), 409);
            }
            if (!wa_send_claim($bid)) throw new ZernioException(t('بدأ إرسال هذه الحملة قبل قليل. راجع حالتها ولا تكرر الإرسال.'), 409);
            if (!empty(wa_sched_note($bid)['unsure'])) { // محاولة سابقة انقطعت: لا نعيد قبل قراءة المستلمين، ثم بإقرار صريح
                $go = false;
                try {
                    $p = wa_broadcast_people($z, wa_fresh(function () use ($z, $bid) { return wa_broadcast($z, $bid); }));
                    if (!$p || $p['started']) throw new ZernioException(t('خرجت رسائل من هذه الحملة في المحاولة السابقة، فلم تُرسل مرة أخرى.'), 409);
                    if (empty($_POST['sure'])) throw new ZernioException(t('انقطع الاتصال في محاولة سابقة. لم تظهر رسائل خارجة حتى الآن، لكن ظهورها قد يتأخر. أكّد أنك راجعت ذلك ثم أعد الإرسال.'), 409);
                    $go = true;
                } finally { if (!$go) wa_send_release($bid); }
            }
            $claimed = true;
            if ($action === 'send') {
                $r = wa_broadcast_action($z, $bid, 'send');
                log_activity('broadcast.send', $label . ' (' . $count . ')');
                flash('success', isset($r['sent']) ? t('بدأ الإرسال: أُرسلت %s وفشلت %s من %s.', (int)$r['sent'], (int)($r['failed'] ?? 0), (int)($r['recipientCount'] ?? $count)) : t('بدأ إرسال الحملة إلى %s مستلم. تتحدث الأرقام هنا تلقائيًا.', $count));
            } else {
                wa_sched_note($bid, ['uid' => (int)(current_user()['id'] ?? 0), 'at' => strtotime($iso)]);
                wa_broadcast_action($z, $bid, 'schedule', ['scheduledAt' => $iso]);
                log_activity('broadcast.schedule', $label . ' ' . $iso);
                flash('success', t('جُدولت الحملة إلى %s بتوقيت الشركة.', fmt_date($iso, 'd/m/Y h:i A')));
            }
        } elseif ($action === 'test') {
            if ($st !== 'draft') throw new ZernioException(t('التجربة متاحة للمسودات فقط.'), 409);
            if (!wa_once_take()) throw new ZernioException(t('نُفّذ هذا الطلب من قبل. حدّث الصفحة لإرسال تجربة أخرى.'), 409);
            try { wa_test_send($z, $b, $accounts); log_activity('broadcast.test', $label); flash('success', t('أُرسلت التجربة إلى رقمك. إن لم تصل خلال دقائق فراجع حالة القالب.')); }
            catch (ZernioException $ex) { if (wa_definite_fail($ex)) throw $ex; throw new ZernioException(t('انقطع الاتصال، وربما وصلت التجربة. راجع هاتفك قبل إعادة المحاولة.'), 504); }
        } elseif ($action === 'rebuild') {
            if (!wa_once_take()) throw new ZernioException(t('نُفّذ هذا الطلب من قبل. راجع قائمة المسودات.'), 409);
            if ($st !== 'draft' && !wa_is_cancelled($st)) throw new ZernioException(t('هذه الحملة أُرسلت أو جُدولت من قبل، ولم تُرسل مرة أخرى.'), 409);
            if (!wa_send_claim($bid)) throw new ZernioException(t('تعمل عملية أخرى على هذه الحملة الآن. أعد المحاولة بعد ربع ساعة.'), 409);
            $r = null;
            try {
                $b = wa_fresh(function () use ($z, $bid) { return wa_broadcast($z, $bid); }); // ربما أُرسلت قبل الحجز مباشرة
                $p = (string)($b['status'] ?? '') === $st ? wa_broadcast_people($z, $b) : null;
                if (!$p || $p['started'] || !empty(wa_sched_note($bid)['stage'])) throw new ZernioException(t('تغيّرت حالة الحملة بعد أن فتحت الصفحة. راجعها أولًا.'), 409);
                $jn = wa_sched_note($bid); if (!empty($jn['by']) || !empty($jn['new'])) throw new ZernioException(t('حلّت مسودة أحدث محل هذه المسودة. احذف هذه وأرسل الأحدث.'), 409);
                $r = wa_broadcast_rebuild($z, $b, $p);
                if ($gx = (int)($jn['ex']['gap'] ?? 0)) wa_sched_note($r['id'], ['ex' => ['gap' => $gx]]); // تبقى مدة الاستبعاد مع النسخة الجديدة
                wa_sched_note($bid, ['by' => $r['id']]); // القديمة لا تُرسل بعد الآن حتى لو تعذّر حذفها
            } finally { if (!$r) wa_send_release($bid); }
            $kept = false; if ($st === 'draft') try { wa_delete_broadcast($z, $bid); } catch (ZernioException $ex2) { $kept = true; }
            unset($_SESSION['wa_fix'][$bid]);
            log_activity('broadcast.create', $label . ' (' . $r['count'] . ')');
            flash('success', t('المسودة الجديدة فيها %s مستلم بعد استبعاد %s. لم يُرسل شيء؛ راجعها ثم أرسلها.', $r['count'], $r['removed']));
            if ($kept) flash('error', t('بقيت المسودة القديمة في القائمة ولا يمكن إرسالها. احذفها.'));
            redirect(url('broadcasts', ['id' => $r['id'], 'wa' => $acc]));
        } elseif ($action === 'cancel') {
            wa_sched_note($bid, ['stop' => time()]); // لا يعيد الفحص الدوري جدولة ما ألغاه صاحبه
            if (!in_array($st, ['scheduled', 'sending'], true)) throw new ZernioException(t('لا يمكن إلغاء هذه الحملة، فحالتها تغيّرت.'), 409);
            wa_broadcast_action($z, $bid, 'cancel');
            log_activity('broadcast.cancel', $label);
            flash('success', $st === 'sending' ? t('أُوقفت الحملة. الرسائل التي خرجت قبل الإيقاف لا يمكن سحبها.') : t('أُلغيت الحملة قبل إرسالها.'));
        } elseif ($action === 'delete') {
            if (!in_array($st, ['draft', 'cancelled', 'completed', 'failed'], true)) throw new ZernioException(t('ألغِ الحملة أولًا ثم احذفها.'), 409);
            if ($st === 'draft') { // المسودة قد تكون في طريقها إلى الإرسال من زميل
                if (!wa_send_claim($bid)) throw new ZernioException(t('يُرسل أحد هذه الحملة الآن، فلا يمكن حذفها. راجع حالتها بعد قليل.'), 409);
                try { $now = (string)(wa_fresh(function () use ($z, $bid) { return wa_broadcast($z, $bid); })['status'] ?? ''); if ($now !== 'draft') throw new ZernioException(t('تغيّرت حالة الحملة بعد أن فتحت الصفحة. راجعها أولًا.'), 409); wa_delete_broadcast($z, $bid); }
                catch (ZernioException $ex2) { wa_send_release($bid); throw $ex2; }
            } else wa_delete_broadcast($z, $bid);
            log_activity('broadcast.delete', $label);
            flash('success', t('حُذفت الحملة.'));
            redirect(url('broadcasts', ['wa' => $acc]));
        }
    } catch (ZernioException $ex) {
        if ($claimed && wa_definite_fail($ex)) wa_send_release($bid);
        if ($claimed && !wa_definite_fail($ex)) wa_sched_note($bid, ['unsure' => time()]);
        if ($claimed && !wa_definite_fail($ex)) flash('error', t('انقطع الاتصال أثناء الإرسال، وربما بدأ فعلًا. انتظر وراجع الحالة والأرقام أدناه قبل أي محاولة أخرى.'));
        else flash('error', $ex->getMessage());
        if ($action === 'create') redirect($newUrl);
    }
    redirect(url('broadcasts', array_filter(['id' => $bid ?: null, 'wa' => $acc])));
}

$tabs = ['' => t('الكل'), 'draft' => t('مسودات'), 'scheduled' => t('مجدولة'), 'sending' => t('قيد الإرسال'), 'completed' => t('أُرسلت'), 'failed' => t('فشلت'), 'cancelled' => t('ملغاة')];
$status = (string)($_GET['status'] ?? '');
if (!isset($tabs[$status])) $status = '';
$showNew = !empty($_GET['new']) && $canSend;
$skip = max(0, min(100000, (int)($_GET['skip'] ?? 0)));
$rskip = max(0, min(100000, (int)($_GET['rskip'] ?? 0)));
$list = []; $detail = null; $recips = []; $summary = []; $templates = []; $contacts = []; $allTags = []; $more = false; $nextAt = 0; $back = array_values(array_filter(explode('.', (string)(is_string($_GET['back'] ?? null) ? $_GET['back'] : '')), 'ctype_digit')); $cMore = false; $rMore = false; $pv = null; $notFound = false;
$old = $showNew ? (array)($_SESSION[$bcKey] ?? []) : [];
if ($z && !$apiError && $acc) {
    try {
        if ($id) {
            $detail = wa_broadcast($z, $id);
            if (!wa_owned($detail, $accounts)) { $detail = null; $notFound = true; }
            else {
                $rr = wa_broadcast_recipients($z, $id, 100, $rskip);
                $recips = $rr['recipients'] ?? [];
                $summary = $rr['summary'] ?? [];
                if (isset($_GET['replies'])) {
                    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); $J = function (array $a) { exit(json_encode($a, JSON_UNESCAPED_UNICODE)); };
                    if (!can('inbox.view') && !can('inbox.reply')) $J(['m' => t('ليست لديك صلاحية.')]);
                    session_write_close(); @set_time_limit(90);
                    try { $q = wa_bc_replies($z, $detail); $J(['ok' => 1, 'm' => $q['full'] ? t('ردّ %s من %s خلال ثلاثة أيام من إرسال الرسالة.', $q['yes'], $q['all']) : t('ردّ %s على الأقل: فُحصت %s محادثة لحملة فيها %s مستلم.', $q['yes'], $q['seen'], $q['all'])]); }
                    catch (ZernioException $ex) { $J(['m' => $ex->getMessage()]); }
                }
                if (($detail['status'] ?? '') === 'draft') $pv = wa_bc_preview($z, $detail, $recips[0] ?? null);
                $rMore = !empty($rr['pagination']['hasMore']) || (!isset($rr['pagination']['hasMore']) && count($recips) >= 100 && $rskip + 100 < (int)($detail['recipientCount'] ?? 0));
            }
        } elseif ($showNew) {
            $templates = wa_templates($z, $acc, 'APPROVED');
            $cr = wa_contacts_all($z, ['isSubscribed' => 'true', 'platform' => 'whatsapp'], 1000);
            $allTags = $cr['first']['filters']['tags'] ?? []; // الوسوم تأتي مع الصفحة الأولى نفسها
            $outs = wa_optouts(); $cMore = !$cr['complete'];
            $contacts = array_values(array_filter($cr['rows'], function ($c) use ($outs) { return wa_can_message($c, $outs); }));
        } else {
            // الخدمة لا تصفّي بالرقم: نقرأ حتى تمتلئ الصفحة بحملات الرقم المختار، وبحد 10 قراءات
            for ($i = 0, $pos = $skip; $i < 10; $i++, $pos += 50) {
                $r = wa_broadcasts($z, ['status' => $status ?: null, 'limit' => 50, 'skip' => $pos ?: null]); $rows = array_values((array)($r['broadcasts'] ?? [])); $all = (int)($r['pagination']['total'] ?? 0);
                $more = !empty($r['pagination']['hasMore']) || (!isset($r['pagination']['hasMore']) && count($rows) >= 50 && $pos + 50 < $all);
                foreach ($rows as $n => $b) {
                    $a = wa_id($b['accountId'] ?? ''); if (!wa_owned($b, $accounts) || ($a !== '' && $a !== $acc)) continue;
                    if (count($list) >= 50) { $nextAt = $pos + $n; $more = true; break 2; }
                    $list[] = $b;
                }
                $nextAt = $pos + 50; if (!$more || !$rows) { $more = false; break; }
                if (!$i && $all > $pos + 100) $z->prefetch(array_map(function ($s) use ($status) { return ['/v1/broadcasts', ['status' => $status ?: null, 'limit' => 50, 'skip' => $s, 'profileId' => zernio_profile(), 'platform' => 'whatsapp']]; }, range($pos + 50, min($pos + 450, $all - 1), 50)));
            }
        }
    } catch (ZernioException $ex) {
        if ($id && $ex->status === 404) $notFound = true; else $apiError = $ex->getMessage();
    }
}

function wa_stat_bar(array $b): string
{
    $x = wa_bc_nums($b); $total = max(1, $x['n']);
    // read ⊂ delivered ⊂ sent: نرسم الفرق فقط
    $read = $x['read']; $del = max(0, $x['got'] - $read); $sent = max(0, $x['out'] - $x['got']);
    $vals = [[$read, 'msgx-g'], [$del, 'msgx-c'], [$sent, 'bg-brand-500'], [$x['fail'], 'msgx-r']];
    $total = max($total, array_sum(array_column($vals, 0)));
    $h = '<div class="flex h-2 rounded-full overflow-hidden bg-ink-100 w-full" role="img" aria-label="' . e(t('قُرئت %s، ووصلت %s، وأُرسلت %s، وفشلت %s', $read, $x['got'], $x['out'], $x['fail'])) . '">';
    foreach ($vals as [$v, $c]) if ($v > 0) $h .= '<div class="' . $c . '" style="width:' . round(100 * $v / $total, 2) . '%"></div>';
    return $h . '</div>';
}

render(t('الرسائل الجماعية'), 'broadcasts', function () use ($z, $accounts, $acc, $apiError, $status, $tabs, $showNew, $list, $detail, $recips, $summary, $templates, $contacts, $allTags, $id, $canSend, $skip, $more, $nextAt, $back, $rskip, $rMore, $cMore, $notFound, $old, $pv) {
    if (!$z) { no_api_box(); return; }
    if ($apiError) { wa_error_state($apiError, url('broadcasts', array_filter(['id' => $id ?: null, 'status' => $status, 'new' => $showNew ? 1 : null, 'wa' => $acc]))); return; }
    if (!$acc) { wa_no_account_box(); return; }
    $isTest = wa_is_sandbox($accounts, $acc);

    /* ---------- تفاصيل حملة ---------- */
    if ($id) {
        if ($notFound || !$detail) { wa_state_box('search', t('هذه الحملة غير موجودة'), t('ربما حُذفت، أو تخص رقمًا غير متاح لك.'), '<a class="btn-ghost" href="' . e(url('broadcasts', ['wa' => $acc])) . '">' . e(t('كل الحملات')) . '</a>'); return; }
        $b = $detail;
        $st = (string)($b['status'] ?? '');
        $count = (int)($b['recipientCount'] ?? 0);
        $from = ''; $ba = wa_id($b['accountId'] ?? ''); foreach ($accounts as $a) if ((string)$a['_id'] === $ba) $from = wa_account_label($a);
        $bn = wa_bc_nums($b); $pc = function (int $v) use ($bn) { return $v . ($bn['n'] && $bn['out'] ? ' (' . round(100 * $v / $bn['n']) . '%)' : ''); };
        $rl = ['pending' => t('بانتظار الإرسال'), 'sent' => t('أُرسلت'), 'delivered' => t('تم توصيلها'), 'read' => t('قُرئت'), 'failed' => t('فشلت'), 'skipped' => t('تُخطّيت')];
        ?>
        <?= wa_back(url('broadcasts', ['wa' => $acc]), t('كل الحملات')) ?>
        <div class="card p-5 mt-2 mb-4">
          <div class="ui-head">
            <div class="min-w-0">
              <h2 class="break-words"><?= e($b['name'] ?? '') ?> <?= wa_broadcast_status_badge($st) ?></h2>
              <?php if (!empty($b['description'])): ?><p><?= e($b['description']) ?></p><?php endif; ?>
              <?php if ($from !== ''): ?><p><?= e(t('من رقم: %s', $from)) ?></p><?php endif; ?>
              <p><?= e(t('القالب:')) ?> <span class="font-mono" dir="ltr"><?= e(($b['template']['name'] ?? '') . ' (' . ($b['template']['language'] ?? '') . ')') ?></span></p>
              <?php if (!empty($b['segmentFilters']['tags'])): ?><p><?= e(t('الوسوم:')) ?> <?= e(wa_join((array)$b['segmentFilters']['tags'])) ?></p><?php endif; ?>
              <?php if (!empty($b['scheduledAt'])): ?><p><?= e(t('موعد الإرسال: %s', fmt_date($b['scheduledAt'], 'd/m/Y h:i A'))) ?> · <?= e(t('بتوقيت الشركة')) ?></p><?php endif; ?>
            </div>
            <?php if ($canSend): ?><div class="flex flex-wrap gap-2">
              <?php if (in_array($st, ['scheduled', 'sending'], true)): ?>
                <form method="post" data-no-ajax data-confirm="<?= e(t('إلغاء الحملة؟ الرسائل التي أُرسلت لا يمكن سحبها.')) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="wa" value="<?= e($acc) ?>"><input type="hidden" name="id" value="<?= e($id) ?>"><button class="btn-ghost"><?= e(t('إلغاء الحملة')) ?></button></form>
              <?php endif; ?>
              <?php if (in_array($st, ['draft', 'cancelled', 'completed', 'failed'], true)): ?>
                <form method="post" data-no-ajax data-confirm="<?= e(t('حذف الحملة «%s» وأرقام نتائجها نهائيًا؟', (string)($b['name'] ?? ''))) ?>"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="wa" value="<?= e($acc) ?>"><input type="hidden" name="id" value="<?= e($id) ?>"><button class="btn-danger-ghost"><?= e(t('حذف')) ?></button></form>
              <?php endif; ?>
            </div><?php endif; ?>
          </div>
          <?= wa_kpis([[$count, t('المستلمون')], [$pc($bn['got']), t('تم توصيلها')], [$pc($bn['read']), t('قُرئت')], [$pc($bn['fail']), t('فشلت')]]) ?>
          <?= wa_stat_bar($b) ?>
          <?php if ($bn['out']): ?><div class="flex flex-wrap items-center gap-3 mt-3 text-sm"><button type="button" id="bc-rp" class="btn-ghost !py-1.5 !text-xs"><?= e(t('احسب من ردّ على الحملة')) ?></button><span id="bc-rpo" class="text-ink-700" role="status"></span></div>
          <script<?= csp_nz() ?>>(function () { var T = <?= json_encode([t('نقرأ محادثات المستلمين...'), t('تعذّر الحساب. أعد المحاولة.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, b = document.getElementById('bc-rp'), o = document.getElementById('bc-rpo'); b.onclick = function () { b.disabled = true; o.textContent = T[0]; fetch(location.href.split('#')[0] + '&replies=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.json(); }).then(function (j) { o.textContent = j.m; b.disabled = !!j.ok; }).catch(function () { b.disabled = false; o.textContent = T[1]; }); }; })();</script><?php endif; ?>
          <?php if ($st === 'sending'): ?><p class="text-sm text-ink-500 mt-3" role="status"><?= e(t('الإرسال جارٍ، وتتحدث الأرقام تلقائيًا كل نصف دقيقة.')) ?></p><script<?= csp_nz() ?>>(function () { var K = 'bcY:' + location.search + location.pathname, go = function () { try { sessionStorage.setItem(K, String(window.scrollY)); } catch (e) {} location.reload(); }, y = 0; try { y = +sessionStorage.getItem(K) || 0; sessionStorage.removeItem(K); } catch (e) {} if (y) window.addEventListener('load', function () { window.scrollTo({ top: y, behavior: 'instant' }); }); setTimeout(function () { if (!document.hidden) go(); else document.addEventListener('visibilitychange', go, { once: true }); }, 35000); })();</script><?php endif; ?>
        </div>

        <?php $jn = wa_sched_note($id); $newer = (string)($jn['by'] ?? '') ?: (wa_is_cancelled($st) ? (string)($jn['new'] ?? '') : ''); $fixN = (int)($_SESSION['wa_fix'][$id] ?? 0); $unsent = !$bn['out'] && !$bn['fail'] && $count > 0;
        if ($newer !== ''): ?>
        <section class="card p-5 mb-4"><p class="text-sm text-ink-700"><?= e(t('حلّت محل هذه الحملة نسخة أحدث بلا من ألغى الاشتراك.')) ?></p><a class="btn-ghost mt-3" href="<?= e(url('broadcasts', ['id' => $newer, 'wa' => $acc])) ?>"><?= e(t('فتح النسخة الأحدث')) ?></a></section>
        <?php elseif ($canSend && $unsent && (($st === 'draft' && $fixN) || wa_is_cancelled($st))): ?>
        <section class="card p-5 mb-4 border-2 !border-brand-500">
          <h3 class="font-semibold text-lg"><?= e($st === 'draft' ? t('استبعاد %s ومتابعة', $fixN) : t('إعادة استخدام هذه الحملة')) ?></h3>
          <p class="text-sm text-ink-600 mt-1 mb-3"><?= e(t('ننشئ مسودة بالرسالة والرقم نفسيهما، بلا من ألغى الاشتراك أو حُظر أو تكرر رقمه. ترى العدد الجديد قبل أي إرسال.')) ?></p>
          <form method="post" data-no-ajax><?= csrf_field() ?><?= wa_once_field() ?><input type="hidden" name="action" value="rebuild"><input type="hidden" name="wa" value="<?= e($acc) ?>"><input type="hidden" name="id" value="<?= e($id) ?>"><button class="btn-primary"><?= e(t('إنشاء مسودة بلا المستبعدين')) ?></button></form>
        </section>
        <?php endif; ?>
        <?php if ($st === 'draft' && $newer === ''): ?>
        <section class="card p-5 mb-4 border-2 !border-amber-300 space-y-4">
          <h3 class="font-semibold text-lg"><?= e(t('مراجعة وإرسال')) ?></h3>
          <div class="rounded-xl bg-amber-50 border border-amber-200 text-amber-900 p-4">
            <p class="text-2xl font-bold"><?= e(t('عدد من ستصلهم الرسالة: %s', $count)) ?></p>
            <p class="text-sm mt-1"><?= e(t('تحاسبك Meta على كل رسالة حسب نوع القالب وبلد المستلم. لا يمكن سحب الرسائل بعد إرسالها.')) ?></p>
          </div>
          <?php if (($xs = wa_bc_excluded((array)(wa_sched_note($id)['ex'] ?? []))) !== ''): ?><p class="text-sm text-ink-700"><?= e($xs) ?></p><?php endif; ?>
          <?php if ($pv): ?><div><span class="label"><?= e(t('هكذا تصل إلى: %s', $pv['who'])) ?></span><?= wa_bubble($pv) ?>
            <?php if ($pv['miss']): ?><p class="text-sm text-amber-800 mt-1"><?= e($pv['map'] ? t('بيانات هذه الجهة لا تملأ: %s. قد لا تصلها الرسالة.', wa_join($pv['miss'])) : t('لم تُرجع الخدمة قيم المتغيرات (%s)، فراجع ربطها قبل الإرسال.', wa_join($pv['miss']))) ?></p><?php endif; ?></div>
          <?php elseif ($count > 0): ?><p class="text-sm text-ink-600"><?= e(t('تعذّرت معاينة النص الآن. راجعه في صفحة القوالب قبل الإرسال.')) ?></p><?php endif; ?>
          <?php if ($count < 1): ?>
            <p class="text-sm text-red-600"><?= e(t('لا يوجد مستلمون. احذف المسودة وأنشئ حملة أخرى باختيار مختلف.')) ?></p>
          <?php elseif (!$canSend): ?>
            <p class="text-sm text-ink-600"><?= e(t('الإرسال يتطلب صلاحية إدارة واتساب. اطلبها من مالك الشركة.')) ?></p>
          <?php else: $f = csrf_field() . '<input type="hidden" name="wa" value="' . e($acc) . '"><input type="hidden" name="id" value="' . e($id) . '"><input type="hidden" name="expected" value="' . $count . '">';
            $chk = '<label class="bc-ok flex items-start gap-2 text-sm font-medium min-h-[44px]"><input type="checkbox" name="confirm" value="1" required><span>' . e(t('راجعت الرسالة والعدد، وأوافق على إرسالها إلى %s شخص بتكلفتها.', $count)) . '</span></label>'
              . (!empty(wa_sched_note($id)['unsure']) ? '<label class="bc-ok flex items-start gap-2 text-sm font-medium min-h-[44px] text-amber-700"><input type="checkbox" name="sure" value="1" required><span>' . e(t('انقطعت محاولة إرسال سابقة. راجعت المستلمين ولم تصل رسائل إلى أحد.')) . '</span></label>' : ''); ?>
          <?php $tn = wa_test_number(); if ($tn !== ''): ?>
            <form method="post" data-no-ajax class="flex flex-wrap items-center gap-3" data-confirm="<?= e(t('إرسال رسالة تجربة واحدة إلى رقمك %s؟ تحاسبك Meta عليها.', "\u{2066}+" . $tn . "\u{2069}")) ?>" data-confirm-ok="<?= e(t('إرسال التجربة')) ?>"><?= csrf_field() . wa_once_field() ?><input type="hidden" name="wa" value="<?= e($acc) ?>"><input type="hidden" name="id" value="<?= e($id) ?>"><input type="hidden" name="action" value="test"><button class="btn-ghost"><?= e(t('جرّبها على رقمي أولًا')) ?></button><span class="text-sm text-ink-600"><?= e(t('تُرسل إلى رقمك المربوط فقط:')) ?> <bdi dir="ltr">+<?= e($tn) ?></bdi></span></form>
          <?php else: ?><p class="text-sm text-ink-600"><?= e(t('لتجربة الرسالة على هاتفك أولًا، اربط رقمك في')) ?> <a class="link" href="<?= e(url('account')) ?>#uc"><?= e(t('حسابي')) ?></a>.</p><?php endif; ?>
          <div class="grid md:grid-cols-2 gap-4">
            <form method="post" data-no-ajax class="rounded-xl border border-ink-200 p-4 space-y-3" data-confirm="<?= e(t('إرسال الرسالة الآن إلى %s شخص؟ لا يمكن التراجع.', $count)) ?>" data-confirm-danger data-confirm-ok="<?= e(t('إرسال الآن')) ?>"><?= $f ?><input type="hidden" name="action" value="send">
              <h4 class="font-semibold"><?= e(t('إرسال الآن')) ?></h4><?= $chk ?><button class="btn-danger"><?= e(t('إرسال إلى %s شخص الآن', $count)) ?></button></form>
            <form method="post" data-no-ajax class="rounded-xl border border-ink-200 p-4 space-y-3" data-confirm="<?= e(t('جدولة الحملة إلى %s شخص؟ ستُرسل وحدها في الموعد.', $count)) ?>"><?= $f ?><input type="hidden" name="action" value="schedule">
              <h4 class="font-semibold"><?= e(t('جدولة لوقت لاحق')) ?></h4>
              <label class="block"><span class="label"><?= e(t('الموعد (توقيت الشركة: %s)', site_timezone())) ?></span><input type="datetime-local" data-dp-now name="scheduledAt" required class="input" min="<?= e(fmt_date(gmdate('c', time() + 360), 'Y-m-d\TH:i')) ?>"></label>
              <?= $chk ?><button class="btn-ghost"><?= e(t('جدولة')) ?></button></form>
          </div>
          <?php endif; ?>
        </section>
        <?php endif; ?>

        <div class="card overflow-hidden">
          <div class="p-4 border-b border-ink-200 flex flex-wrap gap-3 text-sm">
            <h3 class="font-semibold"><?= e(t('المستلمون')) ?></h3>
            <?php if (!array_filter((array)$summary) && $recips && !$rskip && !$rMore) foreach ($recips as $r) { $k = (string)($r['status'] ?? ''); $summary[$k] = (int)($summary[$k] ?? 0) + 1; } // الخدمة لم ترسل ملخصًا والقائمة كاملة هنا
            foreach (array_filter((array)$summary) ? $rl : [] as $k => $l): if ($k === 'skipped' && empty($summary[$k])) continue; ?>
              <span class="text-ink-500"><?= e($l) ?>: <span class="tabular-nums"><?= (int)($summary[$k] ?? 0) ?></span></span>
            <?php endforeach; ?>
          </div>
          <?php if (!$recips): ?><p class="p-5 text-sm text-ink-500"><?= e(t('لا يوجد مستلمون في هذه الصفحة.')) ?></p><?php else: ?>
          <div class="overflow-x-auto"><table data-no-search class="t-stack w-full text-sm">
            <thead class="text-ink-500 text-xs border-b border-ink-200"><tr><th scope="col" class="text-start p-3"><?= e(t('الاسم')) ?></th><th scope="col" class="text-start p-3"><?= e(t('الرقم')) ?></th><th scope="col" class="text-start p-3"><?= e(t('الحالة')) ?></th><th scope="col" class="text-start p-3"><?= e(t('سبب الفشل')) ?></th></tr></thead><tbody>
            <?php foreach ($recips as $r): $rs = (string)($r['status'] ?? ''); ?>
              <tr class="border-b border-ink-100 last:border-0">
                <td data-l="<?= e(t('الاسم')) ?>" class="p-3"><?= e(($r['contactName'] ?? '') ?: t('بلا اسم')) ?></td>
                <td data-l="<?= e(t('الرقم')) ?>" class="p-3 text-xs"><span dir="ltr"><?= e($r['platformIdentifier'] ?? '') ?></span></td>
                <td data-l="<?= e(t('الحالة')) ?>" class="p-3"><span class="badge <?= $rs === 'failed' ? 'badge-red' : (in_array($rs, ['delivered', 'read'], true) ? 'badge-green' : '') ?>"><?= e($rl[$rs] ?? $rs) ?></span></td>
                <?php $re = $r['errorExplanation'] ?? $r['error'] ?? ''; $re = is_scalar($re) ? (string)$re : t('خطأ غير معروف'); ?><td data-l="<?= e(t('سبب الفشل')) ?>" class="p-3 text-xs text-red-600<?= $re === '' ? ' msgx-nophone' : '' ?>"><?= e($re) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody></table></div>
          <?php endif; ?>
          <?php if ($rskip || $rMore): ?><div class="p-4 border-t border-ink-100 flex items-center justify-between text-sm"><span class="text-ink-500 tabular-nums"><?= e(t('من %s إلى %s من أصل %s', $rskip + 1, $rskip + count($recips), $count)) ?></span><span class="flex gap-3">
            <?php if ($rskip): ?><a class="btn-ghost" href="<?= e(url('broadcasts', ['id' => $id, 'wa' => $acc, 'rskip' => max(0, $rskip - 100)])) ?>"><?= e(t('السابق')) ?></a><?php endif; ?>
            <?php if ($rMore): ?><a class="btn-ghost" href="<?= e(url('broadcasts', ['id' => $id, 'wa' => $acc, 'rskip' => $rskip + 100])) ?>"><?= e(t('التالي')) ?></a><?php endif; ?></span></div><?php endif; ?>
        </div>
        <?php
        return;
    }

    wa_account_picker($accounts, $acc, 'broadcasts');
    if ($isTest) echo '<div class="bg-amber-50 border border-amber-200 text-amber-900 rounded-xl p-3 text-sm mb-4">' . e(t('أنت على الرقم التجريبي المشترك. الرسائل منه تجربة فقط، ولا تظهر باسم شركتك.')) . wa_link_btn() . '</div>';

    /* ---------- حملة جديدة ---------- */
    if ($showNew) {
        $om = (string)($old['mode'] ?? 'tags'); $ot = array_map('strval', array_filter((array)($old['tags'] ?? []), 'is_string')); $oc = array_map('strval', array_filter((array)($old['contacts'] ?? []), 'is_string'));
        ?>
        <form method="post" data-no-ajax class="card p-5 space-y-5" id="wa-new">
          <?= csrf_field() ?><?= wa_once_field() ?><input type="hidden" name="action" value="create"><input type="hidden" name="wa" value="<?= e($acc) ?>">
          <div class="flex items-start justify-between gap-3"><h2 class="font-semibold text-lg"><?= e(t('حملة جديدة: الخطوة 1 من 2')) ?></h2><a class="btn-ghost" href="<?= e(url('broadcasts', ['wa' => $acc])) ?>"><?= e(t('إلغاء')) ?></a></div>
          <p class="text-sm text-ink-500"><?= e(t('تُحفظ مسودة أولًا ولا يُرسل شيء. في الخطوة التالية ترى العدد النهائي ثم ترسل أو تجدول.')) ?></p>
          <div class="grid sm:grid-cols-2 gap-4">
            <label class="block"><span class="label"><?= e(t('اسم الحملة')) ?></span><input name="name" required maxlength="120" class="input" value="<?= e((string)($old['name'] ?? '')) ?>"></label>
            <label class="block"><span class="label"><?= e(t('وصف (اختياري)')) ?></span><input name="description" maxlength="500" class="input" value="<?= e((string)($old['description'] ?? '')) ?>"></label>
          </div>
          <div data-wa-step>
            <label class="block" for="wa-tpl"><span class="label"><?= e(t('القالب (المقبولة فقط)')) ?></span></label>
            <select name="template" id="wa-tpl" required class="input wa-tpl"><?= wa_template_options($templates, (string)($_GET['tpl'] ?? $old['template'] ?? '')) ?></select>
            <?php if (!$templates): ?><p class="text-sm text-amber-700 mt-1"><?= e(t('لا توجد قوالب مقبولة بعد.')) ?> <a class="link" href="<?= e(url('wa_templates', ['wa' => $acc, 'new' => 1])) ?>"><?= e(t('أنشئ قالبًا')) ?></a></p><?php endif; ?>
            <p class="text-xs text-ink-500 mt-2"><?= e(t('املأ كل متغير في القالب من بيانات جهة الاتصال أو بقيمة ثابتة.')) ?></p>
            <?= wa_mapping_fields('map', WA_MAX_VARS, (array)($old['map'] ?? [])) ?>
          </div>
          <fieldset class="space-y-3">
            <legend class="label mb-2"><?= e(t('المستلمون')) ?></legend>
            <label class="flex items-center gap-2 text-sm min-h-[36px]"><input type="radio" name="mode" value="tags" <?= $om === 'tags' ? 'checked' : '' ?>> <?= e(t('أصحاب وسوم محددة')) ?></label>
            <div id="modeTags" class="ps-6 flex flex-wrap gap-2 <?= $om === 'tags' ? '' : 'hidden' ?>">
              <?php foreach ($allTags as $t): ?><label class="badge gap-1"><input type="checkbox" name="tags[]" value="<?= e($t) ?>" <?= in_array((string)$t, $ot, true) ? 'checked' : '' ?>> <?= e($t) ?></label><?php endforeach; ?>
              <p class="text-xs text-ink-500 w-full"><?= e($allTags ? t('من يحمل أي وسم مما تختاره يستلم الرسالة مرة واحدة.') : t('لا توجد وسوم. أضفها من صفحة جهات الاتصال، أو اختر طريقة أخرى.')) ?></p>
            </div>
            <label class="flex items-center gap-2 text-sm min-h-[36px]"><input type="radio" name="mode" value="contacts" <?= $om === 'contacts' ? 'checked' : '' ?>> <?= e(t('جهات اتصال أختارها')) ?></label>
            <div id="modeContacts" class="ps-6 <?= $om === 'contacts' ? '' : 'hidden' ?> max-h-72 overflow-y-auto border border-ink-200 rounded-xl p-3 space-y-1">
              <?php if (!$contacts): ?><p class="text-sm text-ink-500"><?= e(t('لا توجد جهات اتصال مشتركة على واتساب.')) ?></p><?php endif; ?>
              <div id="wa-crows"></div>
              <?php if ($cMore): ?><p class="text-xs text-amber-700"><?= e(t('تظهر هنا أول %s جهة فقط. للوصول إلى الباقي استخدم الوسوم.', count($contacts))) ?></p><?php endif; ?>
            </div>
            <label class="flex items-center gap-2 text-sm min-h-[36px]"><input type="radio" name="mode" value="all" <?= $om === 'all' ? 'checked' : '' ?>> <?= e(t('كل المشتركين (%s)', count($contacts) . ($cMore ? '+' : ''))) ?></label>
            <p class="text-xs text-ink-500"><?= e(t('يُستبعد دائمًا من ألغى الاشتراك، والمحظور، والرقم المكرر.')) ?></p>
            <label class="flex flex-wrap items-center gap-2 text-sm"><span><?= e(t('استبعد أيضًا من وصلته رسالة جماعية خلال')) ?></span><select name="gap" class="input !mt-0 !w-auto"><?php foreach ([0 => t('لا تستبعد'), 1 => t('آخر يوم'), 3 => t('آخر 3 أيام'), 7 => t('آخر أسبوع'), 14 => t('آخر أسبوعين'), 30 => t('آخر شهر')] as $k => $l): ?><option value="<?= $k ?>" <?= (int)($old['gap'] ?? 0) === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
          </fieldset>
          <button class="btn-primary"><?= e(t('حفظ المسودة ومراجعة المستلمين')) ?></button>
        </form>
        <script<?= csp_nz() ?>>document.querySelectorAll('#wa-new input[name=mode]').forEach(function (r) { r.addEventListener('change', function () { document.getElementById('modeTags').classList.toggle('hidden', r.value !== 'tags'); document.getElementById('modeContacts').classList.toggle('hidden', r.value !== 'contacts'); }); });</script>
        <?= wa_mapping_script() ?>
        <script<?= csp_nz() ?>>window.WAB = <?= json_encode(['more' => $cMore, 'on' => $oc, 'nn' => t('بلا اسم'), 'c' => array_map(function ($c) { return [wa_id($c), (string)($c['name'] ?? ''), (string)($c['displayIdentifier'] ?? $c['platformIdentifier'] ?? ''), (string)($c['email'] ?? ''), (string)($c['company'] ?? ''), array_values(array_map('strval', (array)($c['tags'] ?? [])))]; }, $contacts),
          'biz' => ws('name'), 'sample' => t('أحمد'), 'noRes' => t('لا توجد نتائج. غيّر البحث.'), 'searchTpl' => t('ابحث في القوالب...'), 'searchC' => t('ابحث بالاسم أو الرقم...'), 'selAll' => t('تحديد الظاهر'), 'none' => t('لا أحد بعد'),
          'approx' => t('نحو %s شخص'), 'exact' => t('%s شخص'), 'one' => t('شخص واحد'), 'allSubs' => t('كل المشتركين (%s)'), 'noTpl' => t('اختر قالبًا'), 'pickTpl' => t('اختر قالبًا لتظهر المعاينة'),
          'needTpl' => t('اختر قالبًا أولًا.'), 'needTo' => t('اختر مستلمًا واحدًا على الأقل.'),
          'sumName' => t('الحملة'), 'sumTpl' => t('القالب'), 'sumTo' => t('المستلمون'), 'note' => t('يُحسب العدد النهائي في الخطوة التالية قبل الإرسال.'), 'cat' => ['MARKETING' => t('تسويق'), 'UTILITY' => t('خدمي'), 'AUTHENTICATION' => t('تحقق')], 'tplCats' => array_combine(array_map(function ($t) { return ($t['name'] ?? '') . '|' . ($t['language'] ?? ''); }, $templates), array_map(function ($t) { return strtoupper((string)($t['category'] ?? '')); }, $templates)) ?: new stdClass()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE) ?>;</script>
        <script src="assets/wa-ux.js?v=<?= asset_v('assets/wa-ux.js') ?>"></script>
        <?php
        return;
    }

    /* ---------- القائمة ---------- */
    $newBtn = $canSend ? '<a href="' . e(url('broadcasts', ['new' => 1, 'wa' => $acc])) . '" class="btn-primary">' . ui_icon('plus', 'w-4 h-4') . e(t('حملة جديدة')) . '</a>' : '';
    ?>
    <div class="ui-head"><div><p><?= e(t('رسالة واحدة بقالب معتمد إلى مجموعة من المشتركين. تراجع العدد والتكلفة قبل الإرسال.')) ?></p></div><?php pa_start(); ?><?= $newBtn ?><?php pa_end(); ?></div>
    <nav class="ui-tabs" aria-label="<?= e(t('حالة الحملات')) ?>">
      <?php foreach ($tabs as $k => $l): ?><a <?= $status === $k ? 'class="on" aria-current="page"' : '' ?> href="<?= e(url('broadcasts', array_filter(['status' => $k, 'wa' => $acc]))) ?>"><?= e($l) ?></a><?php endforeach; ?>
    </nav>
    <?php if (!$list): $filtered = $status !== '' || $skip > 0 || $more;
      wa_state_box('megaphone', $more || $skip ? t('لا توجد حملات أخرى لهذا الرقم هنا') : ($filtered ? t('لا توجد حملات بهذه الحالة') : t('لا توجد حملات بعد')), $more ? t('أحدث الحملات تخص أرقامًا أخرى. اضغط «التالي» للبحث في الأقدم.') : ($skip ? t('وصلت إلى آخر القائمة.') : ($filtered ? t('اختر حالة أخرى من الأعلى.') : t('أنشئ أول حملة: اختر قالبًا، ثم المستلمين، ثم راجع قبل الإرسال.'))), $filtered ? '<a class="btn-ghost" href="' . e(url('broadcasts', ['wa' => $acc])) . '">' . e(t('كل الحملات')) . '</a>' : $newBtn);
    else: ?>
    <div class="card overflow-hidden">
      <?php foreach ($list as $b): $sch = ($b['status'] ?? '') === 'scheduled' && !empty($b['scheduledAt']); ?>
        <a href="<?= e(url('broadcasts', ['id' => wa_id($b['id'] ?? $b['_id'] ?? ''), 'wa' => $acc])) ?>" class="block p-4 border-b border-ink-100 last:border-0 hover:bg-ink-50">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0">
              <div class="font-medium break-words"><?= e($b['name'] ?? '') ?> <?= wa_broadcast_status_badge((string)($b['status'] ?? '')) ?></div>
              <div class="text-xs text-ink-500 truncate max-w-xl"><?= e($sch ? t('تُرسل %s', fmt_date($b['scheduledAt'], 'd/m/Y h:i A')) : t('أُنشئت %s', fmt_date($b['createdAt'] ?? null, 'd/m/Y h:i A'))) ?><?php if (!empty($b['messagePreview'])): ?> · <span dir="auto"><?= e($b['messagePreview']) ?></span><?php endif; ?></div>
            </div>
            <div class="text-xs text-ink-500 text-end tabular-nums"><?= e(t('%s مستلم · وصلت %s · قُرئت %s · فشلت %s', ($q = wa_bc_nums($b))['n'], $q['got'], $q['read'], $q['fail'])) ?></div>
          </div>
          <div class="mt-2"><?= wa_stat_bar($b) ?></div>
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if ($skip || $more): ?><div class="flex justify-end gap-3 mt-3">
      <?php if ($skip): ?><a class="btn-ghost" href="<?= e(url('broadcasts', array_filter(['status' => $status, 'wa' => $acc, 'skip' => (int)end($back), 'back' => implode('.', array_slice($back, 0, -1))]))) ?>"><?= e(t('السابق')) ?></a><?php endif; ?>
      <?php if ($more): ?><a class="btn-ghost" href="<?= e(url('broadcasts', array_filter(['status' => $status, 'wa' => $acc, 'skip' => $nextAt, 'back' => implode('.', array_slice(array_merge($back, [$skip]), -40))]))) ?>"><?= e(t('التالي')) ?></a><?php endif; ?></div><?php endif;
});
