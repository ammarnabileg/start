<?php
/** موافقة المدير قبل النشر: الموظف يرسل، والمدير يوافق (فيُنشر في الموعد المطلوب) أو يرفض بملاحظة */
$err = null;
$z = zernio_or_null($err);
$fxd = getenv('UI_FIXTURES');
if ($fxd && is_file($fxd . '/compose_fake_z.php')) $z = require $fxd . '/compose_fake_z.php'; // للاختبارات فقط
$wid = (int)ws('id'); $uid = (int)(current_user()['id'] ?? 0); $mgr = can('posts.manage');
$apTz = new DateTimeZone(site_timezone());
// الموعد محفوظ بتوقيت الشركة وقت الإرسال (payload.timezone)، فلا يتغير معناه إن غُيّر توقيت الشركة بعدها
$apPTz = function (array $p) use ($apTz) { $n = (string)($p['timezone'] ?? ''); return $n !== '' && in_array($n, timezone_identifiers_list(), true) ? new DateTimeZone($n) : $apTz; };
$apTs = function ($v, array $p) use ($apPTz) { try { return (new DateTime((string)$v, $apPTz($p)))->getTimestamp(); } catch (Throwable $e) { return 0; } };
$apDt = function ($v, array $p) use ($apTz, $apPTz) { try { $d = new DateTime((string)$v, $apPTz($p)); $d->setTimezone($apTz); return $d->format('Y-m-d H:i'); } catch (Throwable $e) { return (string)$v; } };
$apAid = function ($pl) { return is_array($pl) ? pub_acc_id($pl['accountId'] ?? '') : ''; };
/** حسابات الشركة [id => حساب]، أو null إن تعذّر جلبها */
$apAccs = function () use ($z) { static $m = false; if ($m === false) { $m = null; if ($z) { try { $m = []; foreach ($z->accounts(zernio_profile()) as $a) $m[(string)($a['_id'] ?? '')] = $a; } catch (Throwable $e) { $m = null; } } } return $m; };
/** أسماء جهات النشر: المنصة مع اسم الحساب */
$apPl = function (array $p) use ($apAccs, $apAid) { $o = []; $m = $apAccs() ?: [];
    foreach ((array)($p['platforms'] ?? []) as $i => $pl) { $k = (string)($pl['platform'] ?? ''); if ($k === '') continue; $id = $apAid($pl); $a = $m[$id] ?? [];
        $o[$id !== '' ? $id : '#' . $i] = ['pf' => $k, 'name' => trim((string)($a['displayName'] ?? $a['username'] ?? '')), 'label' => platform_label($k)]; }
    return $o; };
$apOn = function (array $p) use ($apPl) { return implode('، ', array_map(function ($x) { return $x['label'] . ($x['name'] !== '' ? ' (' . $x['name'] . ')' : ''); }, $apPl($p))); };
$apVideo = function (array $p) { return (bool)array_filter((array)($p['mediaItems'] ?? []), function ($m) { return ($m['type'] ?? '') === 'video'; }); };
/** إشعار بلغة المستلم (آخر لغة فتح بها هذه الصفحة، وإلا لغة الشركة). ولا يُفشل العملية إن تعذّر */
$apTell = function (?int $to, callable $body) use ($wid) {
    if (!$to || !function_exists('crm_notify')) return;
    try { $l = (string)setting('u_lang_' . $to, '') ?: ((string)setting('ws_lang_' . $wid, '') ?: lang()); $tx = (string)with_lang($l, $body);
        crm_notify($to, null, 'approval', mb_strlen($tx) > 300 ? mb_substr($tx, 0, 299) . '…' : $tx); } catch (Throwable $e) { error_log('approvals notify: ' . $e->getMessage()); }
};
/** من يملكون الموافقة في الشركة، ولو لم يملكوا صلاحية العملاء (ws_approvers تقتصر على من يملكونها) */
$apMgrs = function () use ($wid) { $st = db()->prepare("SELECT user_id, role FROM workspace_users WHERE workspace_id = ? AND status = 'active'"); $st->execute([$wid]); $o = [];
    foreach ($st->fetchAll() as $m) if ($m['role'] === 'owner' || in_array('posts.manage', (array)role_permissions((string)$m['role']), true)) $o[] = (int)$m['user_id']; return $o; };
/** سجل النشر: النص والمنصات والموعد ورابط المنشور بالصيغة التي تقرؤها صفحة السجل */
$apLog = function (string $act, array $r, array $p, string $mode = '', string $pid = '') {
    log_activity($act, json_encode(['v' => 2, 'req' => (int)$r['id'], 'mode' => $mode, 'n' => count((array)($p['platforms'] ?? [])), 'plat' => array_values(array_unique(array_map(function ($x) { return (string)($x['platform'] ?? ''); }, (array)($p['platforms'] ?? [])))),
        'text' => mb_substr((string)($p['content'] ?? ''), 0, 200), 'at' => $mode === 'schedule' ? (string)($p['scheduledFor'] ?? '') : '', 'id' => $pid], JSON_UNESCAPED_UNICODE));
};
/** حذف المسودة: المحذوفة من قبل ليست فشلًا */
$apDrop = function (string $id) use ($z) { if ($id === '') return true; if (!$z) return false; try { $z->deletePost($id); return true; } catch (ZernioException $e) { return in_array((int)$e->status, [404, 410], true); } catch (Throwable $e) { return false; } };
/** يطبّق تعديل النص الأساسي والنصوص الخاصة بالحسابات. يُرجع هل تغيّر شيء */
$apEdit = function (array &$p, ?string $content, array $custom) use ($apAid) {
    $nl = function ($s) { return trim(str_replace("\r\n", "\n", (string)$s)); }; $ed = false;
    if ($content !== null && $nl($content) !== $nl($p['content'] ?? '')) { $p['content'] = mb_substr($content, 0, 10000); $ed = true; }
    foreach ((array)($p['platforms'] ?? []) as $i => $pl) { $id = $apAid($pl); if (empty($pl['customContent']) || !isset($custom[$id]) || !is_string($custom[$id]) || $nl($custom[$id]) === $nl($pl['customContent'])) continue;
        $ed = true; if ($nl($custom[$id]) === '') unset($p['platforms'][$i]['customContent']); else $p['platforms'][$i]['customContent'] = mb_substr($custom[$id], 0, 10000); }
    return $ed;
};
/** فحص حدود المنصات. المعدَّل لا يُنشر بلا فحص؛ وغير المعدَّل فُحص عند إرساله فلا يوقفه تعطل الفحص */
$apCheck = function (array $p, bool $edited) use ($z) {
    if (trim((string)($p['content'] ?? '')) === '' && empty($p['mediaItems'])) throw new ZernioException(t('النص فارغ. اكتب نص المنشور قبل الموافقة.'));
    if (empty($p['platforms'])) throw new ZernioException(t('لا حسابات لهذا المنشور.'));
    if (!function_exists('pub_validate_post')) return;
    try { $v = pub_validate_post($z, ['content' => (string)($p['content'] ?? ''), 'platforms' => array_values((array)$p['platforms'])] + (!empty($p['mediaItems']) ? ['mediaItems' => $p['mediaItems']] : [])); }
    catch (Throwable $e) { if ($edited) throw new ZernioException(t('تعذّر فحص النص المعدَّل على حدود المنصات الآن. حاول بعد دقائق، أو وافق على النص الأصلي كما هو.')); return; }
    if (is_array($v) && empty($v['valid']) && !empty($v['errors'])) { $e0 = (array)$v['errors'][0]; $why = trim(platform_label((string)($e0['platform'] ?? '')) . ' ' . (string)($e0['error'] ?? $e0['message'] ?? ''));
        throw new ZernioException($edited ? t('النص المعدَّل لا يناسب إحدى المنصات: %s', $why) : t('لم يعد المنشور مناسبًا لإحدى المنصات: %s', $why)); }
};
/** الحسابات ما زالت مربوطة ومسموحة لمن يوافق، والطابور ما زالت له مواعيد */
$apReady = function (array &$p, string $want) use ($z, $apAccs, $apAid) {
    $m = $apAccs(); $al = acc_allowed(); $gone = []; $no = [];
    foreach ((array)($p['platforms'] ?? []) as $pl) { $id = $apAid($pl); $a = $m[$id] ?? null; $nm = platform_label((string)($pl['platform'] ?? '')) . ($a ? ' (' . (string)($a['displayName'] ?? $a['username'] ?? '') . ')' : '');
        if ($m !== null && (!$a || !($a['isActive'] ?? true) || !empty($a['needsReconnection']))) $gone[] = $nm;
        elseif ($al !== null && !in_array($id, $al, true)) $no[] = $nm; }
    if ($gone) throw new ZernioException(t('هذه الحسابات لم تعد مربوطة أو تحتاج إعادة ربط: %s. اربطها من «الحسابات المربوطة» ثم وافق.', implode('، ', $gone)));
    if ($no) throw new ZernioException(t('لا تملك صلاحية النشر على: %s. اطلب الموافقة من مدير يملكها.', implode('، ', $no)));
    if ($want === 'queue' && function_exists('pub_queues') && !empty($p['queuedFromProfile'])) { 
        try { pub_queue_use($z, $p, (string)$p['queuedFromProfile']); } // الطابور المفعّل الآن، لا وقت إرسال الطلب
        catch (ZernioException $e) { throw new ZernioException(t('لم تعد للطابور مواعيد محددة. أضفها من «مواعيد الطابور» ثم وافق على الطلب.')); } }
};

/** اعتماد طلب واحد: يُرجع [نجح؟، رسالة، يحتاج مراجعة؟] */
$apApprove = function (array $r, ?string $content, array $custom = []) use ($z, $uid, $apTs, $apDt, $apOn, $apPTz, $apVideo, $apTell, $apLog, $apDrop, $apEdit, $apCheck, $apReady) {
    $cl = db()->prepare("UPDATE post_approvals SET status = 'approving', decided_at = NOW() WHERE id = ? AND status = 'pending'"); $cl->execute([(int)$r['id']]);
    if (!$cl->rowCount()) return [false, t('تمت معالجة هذا الطلب بالفعل.'), false];
    $free = function () use ($r) { db()->prepare("UPDATE post_approvals SET status = 'pending', decided_at = NULL WHERE id = ? AND status = 'approving'")->execute([(int)$r['id']]); };
    $p = json_decode((string)$r['payload'], true) ?: []; unset($p['_postId'], $p['_edited'], $p['_resent']); $want = (string)$r['want'];
    try {
        $edited = $apEdit($p, $content, $custom);
        $apCheck($p, $edited); $apReady($p, $want);
    } catch (ZernioException $ex) { $free(); return [false, function_exists('pub_err_text') ? pub_err_text($ex->getMessage()) : $ex->getMessage(), false]; }
    catch (Throwable $ex) { error_log('approvals check: ' . $ex->getMessage()); $free(); return [false, t('حدث خطأ. حاول مرة أخرى.'), false]; }

    $late = $want !== 'now' && $want !== 'queue' && $apTs($want, $p) < time(); // فات الموعد وهو بانتظار الموافقة
    if ($want === 'now' || $late) {
        unset($p['scheduledFor'], $p['publishNow']);
        // الفيديو يُعالَج داخل الطلب نفسه فيعلّقه؛ يُجدول بعد دقيقة من الآن (لا من وقت الإرسال) كما في صفحة الإنشاء
        if ($apVideo($p)) { $tz = $apPTz($p); $p['timezone'] = $tz->getName(); $p['scheduledFor'] = (new DateTime('now +1 minute', $tz))->format('Y-m-d\TH:i:s'); } else $p['publishNow'] = true;
    }
    $t0 = time();
    try { $res = $z->createPost($p); $post = (array)($res['post'] ?? $res); }
    catch (Throwable $ex) {
        $code = $ex instanceof ZernioException ? (int)$ex->status : 0;
        if ($ex instanceof ZernioException && $code >= 400 && $code < 500 && $code !== 408) { $free(); return [false, function_exists('pub_err_text') ? pub_err_text($ex->getMessage()) : $ex->getMessage(), false]; }
        // لا رد مؤكد: قد يكون المنشور أُنشئ. نبحث عنه قبل أي إعادة حتى لا يُنشر مرتين
        error_log('approvals create: ' . $ex->getMessage()); $post = null;
        $ids = function ($a) { return array_values(array_unique(array_map(function ($x) { return pub_acc_id($x['accountId'] ?? ''); }, array_filter((array)$a, 'is_array')))); };
        $need = $ids($p['platforms'] ?? []); $first = null; // لا يُعتمد إلا إذا وصل المنشور إلى كل حسابات الطلب
        try { foreach ((array)($z->posts(['limit' => 20, 'page' => 1, 'sortBy' => 'created-desc', 'profileId' => zernio_profile()])['posts'] ?? []) as $x) if (($x['status'] ?? '') !== 'draft' && (string)($x['_id'] ?? '') !== (string)$r['draft_id'] && trim((string)($x['content'] ?? '')) === trim((string)($p['content'] ?? '')) && (int)strtotime((string)($x['createdAt'] ?? '')) >= $t0 - 60) { $first = $first ?? $x; $need = array_diff($need, $ids($x['platforms'] ?? [])); if (!$need) { $post = $first; break; } } } catch (Throwable $e2) {}
        if ($post === null && $ex instanceof ZernioPartial && $ex->sent) return [false, $ex->getMessage() . ' ' . t('بقي الطلب «جارٍ الاعتماد» حتى تتأكد منه.'), true];
        if ($post === null) return [false, t('لم يصل رد مؤكد من خدمة النشر، فبقي الطلب «جارٍ الاعتماد» حتى لا يُنشر مرتين. تأكد من صفحة المنشورات، ثم اختر من بطاقة الطلب بعد 5 دقائق: «نُشر بالفعل» أو «أعده إلى الانتظار».'), true];
    }
    // من هنا المنشور موجود لدى خدمة النشر: أي خطأ لاحق يُذكر بلا إعادة الطلب إلى الانتظار
    $pid = (string)($post['_id'] ?? ''); $warn = [];
    $keep = $p; unset($keep['publishNow']); if ($pid !== '') $keep['_postId'] = $pid; if ($edited) $keep['_edited'] = 1;
    try { db()->prepare("UPDATE post_approvals SET status = 'approved', payload = ?, decided_by = ?, decided_at = NOW() WHERE id = ?")->execute([json_encode($keep, JSON_UNESCAPED_UNICODE), $uid, (int)$r['id']]); }
    catch (Throwable $e) { error_log('approvals save: ' . $e->getMessage()); try { db()->prepare("UPDATE post_approvals SET status = 'approved', decided_by = ? WHERE id = ?")->execute([$uid, (int)$r['id']]); } catch (Throwable $e2) { $warn[] = t('نُفّذ الطلب لكن تعذّر حفظ حالته. لا توافق عليه مرة أخرى.'); } }
    $xBad = 0; $xOld = [];
    foreach ((array)json_decode((string)$r['extra'], true) as $f) { if ($apTs($f, $p) <= time()) { $xOld[] = $apDt($f, $p); continue; } try { ps_create($z, ['scheduledFor' => $f] + array_diff_key($p, ['recycling' => 1, 'publishNow' => 1])); } catch (Throwable $e) { $xBad++; } }
    if ($xBad) $warn[] = t('تعذّرت جدولة %s من النسخ الإضافية؛ أعد جدولتها يدويًّا.', $xBad);
    if ($xOld) $warn[] = t('نسخ إضافية فات موعدها فلم تُجدول: %s.', implode('، ', $xOld));
    if (!$apDrop((string)$r['draft_id'])) $warn[] = t('تعذّر حذف المسودة الأصلية؛ احذفها من صفحة المنشورات حتى لا تتكرر.');
    $apTell((int)$r['user_id'], function () use ($edited) { return $edited ? t('وافق المدير على منشورك بعد تعديل نصه') : t('وافق المدير على منشورك'); });
    $apLog('post.approve', $r, $p, $want === 'queue' ? 'queue' : ($want === 'now' || $late ? 'now' : 'schedule'), $pid);
    $why = []; foreach ((array)($post['platforms'] ?? []) as $pl) if (($pl['status'] ?? '') === 'failed') $why[] = platform_label((string)($pl['platform'] ?? '')) . (!empty($pl['errorMessage']) ? ': ' . mb_substr((string)$pl['errorMessage'], 0, 160) : '');
    if (in_array((string)($post['status'] ?? ''), ['failed', 'partial'], true)) { array_unshift($warn, t('تمت الموافقة، لكن النشر لم يكتمل: %s. أعد المحاولة من صفحة المنشورات.', $why ? implode('؛ ', $why) : '-')); return [true, implode(' ', $warn), true]; }
    $on = $apOn($p); $vid = $apVideo($p);
    $msg = $late ? ($vid ? t('تمت الموافقة. فات الموعد المطلوب، فسيُنشر الفيديو خلال دقائق.') : t('تمت الموافقة. فات الموعد المطلوب، فنُشر المنشور فورًا.'))
        : ($want === 'now' ? ($vid ? t('تمت الموافقة، ويُنشر الفيديو خلال دقائق على: %s', $on) : t('تمت الموافقة ونُشر المنشور على: %s', $on)) : ($want === 'queue' ? t('تمت الموافقة وأُضيف المنشور إلى طابور النشر.') : t('تمت الموافقة وجُدول المنشور في %s', $apDt($want, $p))));
    return [true, implode(' ', array_merge([$msg], $warn)), (bool)$warn];
};
/** يُرجع: null إن سبقت معالجته، وإلا [هل حُذفت المسودة؟] */
$apReject = function (array $r, string $note) use ($uid, $apDrop, $apTell, $apLog) {
    $rj = db()->prepare("UPDATE post_approvals SET status = 'rejected', note = ?, decided_by = ?, decided_at = NOW() WHERE id = ? AND status = 'pending'"); $rj->execute([$note, $uid, (int)$r['id']]);
    if (!$rj->rowCount()) return null;
    $del = $apDrop((string)$r['draft_id']);
    $apTell((int)$r['user_id'], function () use ($note) { return t('رفض المدير منشورك') . ': ' . $note; });
    $apLog('post.reject', $r, json_decode((string)$r['payload'], true) ?: []);
    return [$del];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? ''); $back = url('approvals', array_filter(['st' => (string)($_GET['st'] ?? ''), 'n' => (int)($_GET['n'] ?? 0) > 1 ? (int)$_GET['n'] : '']));
    $one = function (int $id, string $status) use ($wid) { $st = db()->prepare('SELECT * FROM post_approvals WHERE id = ? AND workspace_id = ? AND status = ?' . acc_approvals_sql($wid)); $st->execute([$id, $wid, $status]); return $st->fetch() ?: null; };
    $custom = (array)($_POST['custom'] ?? []); $noDel = t('تعذّر حذف المسودة الأصلية؛ احذفها من صفحة المنشورات حتى لا تتكرر.');
    if ($a === 'toggle') {
        if (!$mgr) { flash('error', t('ليست لديك صلاحية.')); redirect($back); }
        $onNew = !empty($_POST['on']); $was = setting('post_approval_' . $wid, '0') === '1'; save_setting('post_approval_' . $wid, $onNew ? '1' : '0');
        if ($onNew !== $was) log_activity('settings.update', 'post approval: ' . ($was ? 'on' : 'off') . ' → ' . ($onNew ? 'on' : 'off'));
        $pn = db()->prepare("SELECT COUNT(*) FROM post_approvals WHERE workspace_id = ? AND status = 'pending'" . acc_approvals_sql($wid, 'id', true)); $pn->execute([$wid]); $pn = (int)$pn->fetchColumn();
        flash('success', $onNew ? t('فُعّلت الموافقة المسبقة.') : ($pn ? t('أُوقفت الموافقة المسبقة. ما زالت هناك طلبات معلّقة (%s) تحتاج قرارك.', $pn) : t('أُوقفت الموافقة المسبقة.')));
        redirect($back);
    }
    if ($a === 'withdraw') { // صاحب الطلب يسحبه قبل القرار
        $r = $one((int)($_POST['id'] ?? 0), 'pending');
        if (!$r || (int)$r['user_id'] !== $uid) { flash('error', t('تمت معالجة هذا الطلب بالفعل.')); redirect($back); }
        $w = db()->prepare("UPDATE post_approvals SET status = 'withdrawn', decided_by = ?, decided_at = NOW() WHERE id = ? AND status = 'pending'"); $w->execute([$uid, (int)$r['id']]);
        if ($w->rowCount()) { $apLog('post.approval_withdrawn', $r, json_decode((string)$r['payload'], true) ?: []); $me = (string)(current_user()['name'] ?? '');
            foreach ($apMgrs() as $u) if ((int)$u !== $uid) $apTell((int)$u, function () use ($me) { return t('سحب %s طلب الموافقة على منشوره. لا يلزمك إجراء.', $me); });
            flash('success', t('سُحب الطلب. بقي المنشور مسودة في صفحة المنشورات.')); } else flash('error', t('تمت معالجة هذا الطلب بالفعل.'));
        redirect($back);
    }
    if ($a === 'resubmit') { // صاحب الطلب يعدّل ويعيد الإرسال: الوسائط والحسابات والتعليق الأول تبقى كما هي
        $r = $one((int)($_POST['id'] ?? 0), 'rejected') ?: $one((int)($_POST['id'] ?? 0), 'withdrawn');
        if (!$r || (int)$r['user_id'] !== $uid || !can('posts.create')) { flash('error', t('ليست لديك صلاحية.')); redirect($back); }
        if (!$z) { flash('error', t('اربط حسابات التواصل أولًا لنشر المنشورات المعتمدة.')); redirect($back); }
        $old = (string)$r['payload']; $p = json_decode($old, true) ?: [];
        if (!empty($p['_resent'])) { flash('info', t('أُعيد إرسال هذا الطلب من قبل.')); redirect($back); }
        unset($p['_postId'], $p['_edited']); $want = (string)$r['want'];
        $lk = db()->prepare("UPDATE post_approvals SET payload = ? WHERE id = ? AND status = ? AND payload NOT LIKE ?"); $lk->execute([json_encode(['_resent' => 1] + $p, JSON_UNESCAPED_UNICODE), (int)$r['id'], $r['status'], '%"_resent":1%']);
        if (!$lk->rowCount()) { flash('info', t('أُعيد إرسال هذا الطلب من قبل.')); redirect($back); }
        $nd = '';
        try {
            if ($want !== 'now' && $want !== 'queue') { $dt = DateTime::createFromFormat('Y-m-d\TH:i', (string)($_POST['when'] ?? ''), $apTz); if (!$dt || $dt->getTimestamp() < time()) throw new ZernioException(t('اختر موعد نشر في المستقبل.'));
                $xs = array_values(array_filter((array)json_decode((string)$r['extra'], true), function ($f) use ($apTs, $p) { return $apTs($f, $p) > time(); })); $ptz = $apPTz($p); $dt->setTimezone($ptz); $want = $p['scheduledFor'] = $dt->format('Y-m-d\TH:i:s'); $p['timezone'] = $ptz->getName(); }
            $ed = $apEdit($p, isset($_POST['content']) ? (string)$_POST['content'] : null, $custom); $apCheck($p, $ed); $apReady($p, $want);
            $draft = $p; unset($draft['publishNow'], $draft['scheduledFor'], $draft['queuedFromProfile'], $draft['queueId'], $draft['recycling']); $draft['isDraft'] = true;
            $nr = ps_create($z, $draft); ZernioMulti::keepFirst($z, $nr); $nd = (string)($nr['post']['_id'] ?? $nr['_id'] ?? '');
            db()->prepare('INSERT INTO post_approvals (workspace_id, user_id, draft_id, payload, extra, want) VALUES (?, ?, ?, ?, ?, ?)')->execute([$wid, $uid ?: null, $nd, json_encode($p, JSON_UNESCAPED_UNICODE), json_encode($xs ?? []), $want]);
        } catch (Throwable $ex) {
            db()->prepare('UPDATE post_approvals SET payload = ? WHERE id = ?')->execute([$old, (int)$r['id']]); if ($nd !== '') $apDrop($nd);
            if (!($ex instanceof ZernioException)) error_log('approvals resubmit: ' . $ex->getMessage());
            flash('error', $ex instanceof ZernioException ? (function_exists('pub_err_text') ? pub_err_text($ex->getMessage()) : $ex->getMessage()) : t('حدث خطأ. حاول مرة أخرى.')); redirect($back);
        }
        if ($r['status'] === 'withdrawn') $apDrop((string)$r['draft_id']); // مسودة الطلب المسحوب حلّت محلها الجديدة
        $me = (string)(current_user()['name'] ?? ''); foreach ($apMgrs() as $u) if ((int)$u !== $uid) $apTell((int)$u, function () use ($me) { return t('📝 منشور جديد مستني موافقتك من %s', $me); });
        $apLog('post.approval_request', $r, $p); flash('success', t('أُعيد إرسال المنشور للموافقة بوسائطه وحساباته نفسها.')); redirect($back);
    }
    if (!$mgr) { flash('error', t('ليست لديك صلاحية.')); redirect($back); }
    if ($a === 'unstick') { // طلب توقف أثناء الاعتماد: يعود إلى الانتظار بعد 5 دقائق
        $u = db()->prepare("UPDATE post_approvals SET status = 'pending', decided_at = NULL WHERE id = ? AND workspace_id = ? AND status = 'approving' AND COALESCE(decided_at, created_at) < NOW() - INTERVAL 5 MINUTE" . acc_approvals_sql($wid)); $u->execute([(int)($_POST['id'] ?? 0), $wid]);
        flash($u->rowCount() ? 'success' : 'info', $u->rowCount() ? t('أُعيد الطلب إلى الانتظار.') : t('الطلب ما زال قيد التنفيذ. انتظر دقائق ثم حاول.'));
        redirect($back);
    }
    if ($a === 'mark_done') { // توقف بعد أن نُشر فعلًا: يُغلق معتمدًا بلا نشر ثانٍ
        $r = $one((int)($_POST['id'] ?? 0), 'approving');
        if (!$r) { flash('info', t('تمت معالجة هذا الطلب بالفعل.')); redirect($back); }
        $u = db()->prepare("UPDATE post_approvals SET status = 'approved', decided_by = ?, decided_at = NOW() WHERE id = ? AND workspace_id = ? AND status = 'approving' AND COALESCE(decided_at, created_at) < NOW() - INTERVAL 5 MINUTE"); $u->execute([$uid, (int)($_POST['id'] ?? 0), $wid]);
        if (!$r || !$u->rowCount()) { flash('info', t('الطلب ما زال قيد التنفيذ. انتظر دقائق ثم حاول.')); redirect($back); }
        $del = $apDrop((string)$r['draft_id']); $apTell((int)$r['user_id'], function () { return t('وافق المدير على منشورك'); }); $apLog('post.approve', $r, json_decode((string)$r['payload'], true) ?: []);
        flash('success', t('أُغلق الطلب على أنه نُشر.') . ($del ? '' : ' ' . $noDel)); redirect($back);
    }
    if ($a === 'bulk_approve' || $a === 'bulk_reject') {
        $all = array_values(array_unique(array_map('intval', (array)($_POST['ids'] ?? [])))); $ids = array_slice($all, 0, 20);
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300);
        if (!$ids) { flash('error', t('حدّد طلبًا واحدًا على الأقل.')); redirect($back); }
        if ($a === 'bulk_reject' && mb_strlen($note) < 3) { flash('error', t('اكتب سبب الرفض ليعرف صاحب المنشور ما يعدّله.')); redirect($back); }
        if ($a === 'bulk_approve' && !$z) { flash('error', t('اربط حسابات التواصل أولًا لنشر المنشورات المعتمدة.')); redirect($back); }
        @set_time_limit(0); @ignore_user_abort(true); // حتى 20 نشرًا: لا ينقطع التنفيذ في منتصف طلب
        $ok = 0; $bad = []; $warn = [];
        foreach ($ids as $id) { $r = $one($id, 'pending'); if (!$r) { $bad[] = '#' . $id . ': ' . t('تمت معالجة هذا الطلب بالفعل.'); continue; }
            $tx = trim(preg_replace('/\s+/u', ' ', (string)((json_decode((string)$r['payload'], true) ?: [])['content'] ?? ''))); $nm = '«' . ($tx === '' ? '#' . $id : mb_substr($tx, 0, 40) . (mb_strlen($tx) > 40 ? '…' : '')) . '»: ';
            if ($a === 'bulk_reject') { $x = $apReject($r, $note); if ($x === null) $bad[] = $nm . t('تمت معالجة هذا الطلب بالفعل.'); else { $ok++; if (!$x[0]) $warn[] = $nm . $noDel; } }
            else { $x = $apApprove($r, null); if ($x[0]) { $ok++; if ($x[2]) $warn[] = $nm . $x[1]; } else $bad[] = $nm . $x[1]; } }
        $list = function (array $l) { return implode(' | ', array_slice($l, 0, 5)) . (count($l) > 5 ? ' +' . (count($l) - 5) : ''); };
        if ($ok) flash('success', $a === 'bulk_reject' ? t('رُفضت الطلبات المحددة: %s.', $ok) : t('اعتُمدت الطلبات المحددة: %s.', $ok));
        if ($bad) flash($ok ? 'info' : 'error', t('تعذّر %s: %s', count($bad), $list($bad)));
        if ($warn) flash('info', t('تحتاج مراجعة: %s', $list($warn)));
        if (count($all) > 20) flash('info', t('نُفّذ أول 20 طلبًا من %s. حدّد الباقي وأعد العملية.', count($all)));
        redirect($back);
    }
    $r = $one((int)($_POST['id'] ?? 0), 'pending');
    if (!$r) { flash('info', t('تمت معالجة هذا الطلب بالفعل.')); redirect($back); }
    if ($a === 'approve') {
        if (!$z) { flash('error', t('اربط حسابات التواصل أولًا لنشر المنشورات المعتمدة.')); redirect($back); }
        @set_time_limit(0); @ignore_user_abort(true);
        $res = $apApprove($r, isset($_POST['content']) ? (string)$_POST['content'] : null, $custom);
        flash($res[2] ? 'info' : ($res[0] ? 'success' : 'error'), $res[1]);
    }
    if ($a === 'reject') {
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300);
        if (mb_strlen($note) < 3) { flash('error', t('اكتب سبب الرفض ليعرف صاحب المنشور ما يعدّله.')); redirect($back); }
        $x = $apReject($r, $note); flash($x !== null ? 'success' : 'error', $x !== null ? t('رُفض المنشور، ووصلت ملاحظتك إلى صاحبه.') . ($x[0] ? '' : ' ' . $noDel) : t('تمت معالجة هذا الطلب بالفعل.'));
    }
    redirect($back);
}

if ($uid && (string)setting('u_lang_' . $uid, '') !== lang()) { try { save_setting('u_lang_' . $uid, lang()); } catch (Throwable $e) {} } // لغة إشعاراته
$fst = (string)($_GET['st'] ?? ''); if (!in_array($fst, ['pending', 'approved', 'rejected', 'withdrawn'], true)) $fst = '';
$scope = 'a.workspace_id = ?' . ($mgr ? '' : ' AND a.user_id = ' . $uid) . acc_approvals_sql($wid, 'a.id');
$cq = db()->prepare("SELECT a.status, COUNT(*) n FROM post_approvals a WHERE $scope GROUP BY a.status"); $cq->execute([$wid]);
$cnt = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'withdrawn' => 0]; foreach ($cq->fetchAll() as $c) { $k = $c['status'] === 'approving' ? 'pending' : $c['status']; if (isset($cnt[$k])) $cnt[$k] += (int)$c['n']; }
$lim = 30; $pages = max(1, (int)ceil(($fst === '' ? array_sum($cnt) : $cnt[$fst]) / $lim)); $pg = max(1, min($pages, (int)($_GET['n'] ?? 1)));
$fw = $fst === 'pending' ? " AND a.status IN ('pending','approving')" : ($fst !== '' ? " AND a.status = '$fst'" : '');
// الأعمار تُحسب في القاعدة نفسها، فلا تتأثر بفرق التوقيت بينها وبين PHP
$st = db()->prepare("SELECT a.*, TIMESTAMPDIFF(SECOND, a.created_at, NOW()) age_s, TIMESTAMPDIFF(SECOND, a.decided_at, NOW()) dec_s, u.name uname, d.name dname FROM post_approvals a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN users d ON d.id = a.decided_by WHERE $scope$fw ORDER BY a.status IN ('pending','approving') DESC, a.id DESC LIMIT $lim OFFSET " . (($pg - 1) * $lim));
$st->execute([$wid]); $rows = $st->fetchAll();

render(t('الموافقات'), 'approvals', function () use ($rows, $mgr, $wid, $uid, $z, $cnt, $fst, $pg, $pages, $apTs, $apDt, $apPl, $apOn, $apAid, $apTz, $apVideo) {
    if (!$z && $mgr) { no_api_box(); echo '<div class="h-4"></div>'; }
    $on = setting('post_approval_' . $wid, '0') === '1';
    $badge = ['pending' => ['bg-amber-100 text-amber-800', t('قيد الانتظار')], 'approving' => ['bg-cyan-100 text-cyan-800', t('جارٍ الاعتماد')], 'approved' => ['bg-lime-100 text-lime-800', t('تمت الموافقة')], 'rejected' => ['bg-red-100 text-red-700', t('مرفوض')], 'withdrawn' => ['bg-ink-100 text-ink-600', t('سحبه صاحبه')]];
    $ago = function ($s) { $s = max(0, (int)$s); if ($s < 3600) return t('منذ %s د', max(1, intdiv($s, 60))); if ($s < 86400) return t('منذ %s س', intdiv($s, 3600)); return t('منذ %s ي', intdiv($s, 86400)); };
    $abs = function ($s) use ($apTz) { return (new DateTime('@' . (time() - (int)$s)))->setTimezone($apTz)->format('Y-m-d H:i'); };
    $tabs = ['' => [t('الكل'), array_sum($cnt)], 'pending' => [t('قيد الانتظار'), $cnt['pending']], 'approved' => [t('تمت الموافقة'), $cnt['approved']], 'rejected' => [t('مرفوض'), $cnt['rejected']]];
    if ($cnt['withdrawn'] || $fst === 'withdrawn') $tabs['withdrawn'] = [t('مسحوب'), $cnt['withdrawn']];
    $lims = ['twitter' => 280, 'threads' => 500, 'bluesky' => 300, 'instagram' => 2200, 'tiktok' => 2200, 'linkedin' => 3000, 'pinterest' => 500, 'youtube' => 5000, 'googlebusiness' => 1500, 'telegram' => 4096];
    $dl = ['firstComment' => t('التعليق الأول'), 'title' => t('العنوان'), 'link' => t('الرابط'), 'visibility' => t('الخصوصية'), 'privacyLevel' => t('الخصوصية'), 'contentType' => t('نوع المنشور')];
    $nPend = 0; foreach ($rows as $r) if ($r['status'] === 'pending') $nPend++;
    $purl = function (int $n) use ($fst) { return url('approvals', array_filter(['st' => $fst, 'n' => $n > 1 ? $n : ''])); };
    ?>
    <div id="ap-root" data-fx-region>
    <?php if ($mgr): ?>
    <form method="post" class="card p-4 mb-4 flex flex-wrap items-center gap-3" id="ap-tg"><?= csrf_field() ?><input type="hidden" name="action" value="toggle">
      <label class="inline-flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" name="on" class="rounded ap-ck" <?= $on ? 'checked' : '' ?> data-ask="<?= e($on ? t('إيقاف الموافقة المسبقة؟ سينشر الموظفون مباشرة دون مراجعتك.') : t('تفعيل الموافقة المسبقة؟ ستُحفظ منشورات الموظفين مسودات حتى توافق عليها.')) ?>"> <b><?= e(t('يجب أن يحصل الموظفون على موافقة قبل النشر')) ?></b></label>
      <span class="text-xs text-ink-500"><?= e(t('ينشر المدير وصاحب الشركة مباشرة، أما منشورات الآخرين فتُحفظ مسودةً حتى توافق عليها.')) ?></span>
      <noscript><button class="btn-ghost !text-sm"><?= e(t('حفظ')) ?></button></noscript>
    </form>
    <?php else: ?>
    <p class="card p-4 mb-4 text-sm text-ink-600"><?= e($on ? t('هذه طلباتك المرسلة للموافقة. يُنشر كل منشور في موعده بعد موافقة المدير، ويصلك إشعار بالقرار.') : t('الموافقة المسبقة غير مفعّلة الآن، فمنشوراتك تُنشر مباشرة. تظهر هنا طلباتك السابقة.')) ?></p>
    <?php endif; ?>
    <nav class="ap-tabs flex gap-1.5 mb-3 overflow-x-auto pb-1" aria-label="<?= e(t('الحالة')) ?>">
      <?php foreach ($tabs as $k => [$lbl, $n]): ?><a <?= $fst === $k ? 'aria-current="page"' : '' ?> href="<?= e(url('approvals', array_filter(['st' => $k]))) ?>" class="ap-tab <?= $fst === $k ? 'on' : '' ?>"><?= e($lbl) ?> <b class="tabular-nums"><?= (int)$n ?></b></a><?php endforeach; ?>
    </nav>
    <?php if ($mgr && $nPend > 1): ?>
    <form method="post" id="ap-bulk" class="card p-3 mb-3 flex flex-wrap items-center gap-2 text-sm"><?= csrf_field() ?>
      <label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" id="ap-all" class="rounded ap-ck"> <?= e($nPend > 20 ? t('تحديد أول 20 طلبًا معلّقًا') : t('تحديد كل المعلّق في الصفحة')) ?></label><span id="ap-n" class="text-xs text-ink-500 tabular-nums" role="status"></span>
      <span class="ms-auto flex flex-wrap items-center gap-2">
        <button name="action" value="bulk_approve" class="btn-primary !py-1.5 !text-sm" data-bulk data-confirm="<?= e(t('اعتماد الطلبات المحددة كما هي؟ يُنشر كل منشور في موعده، وما فات موعده يُنشر فورًا.')) ?>" disabled><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('اعتماد المحدد')) ?></button>
        <input name="note" class="input !py-1.5 text-sm !w-56 !mt-0" maxlength="300" placeholder="<?= e(t('سبب الرفض')) ?>" aria-label="<?= e(t('سبب الرفض')) ?>">
        <button name="action" value="bulk_reject" class="btn-ghost !py-1.5 !text-sm text-red-600" data-bulk data-need-note data-confirm="<?= e(t('رفض الطلبات المحددة وإبلاغ أصحابها بالسبب؟')) ?>" disabled><?= e(t('رفض المحدد')) ?></button>
      </span>
    </form>
    <?php endif; ?>
    <?php if (!$rows): ?><?= an_empty($fst === '' ? t('لا توجد طلبات موافقة') : t('لا توجد طلبات بهذه الحالة'), $on ? '' : t('الموافقة المسبقة معطّلة حاليًا.'), 'check') ?><?php endif; ?>
    <div class="space-y-3">
    <?php foreach ($rows as $r): $p = json_decode((string)$r['payload'], true) ?: []; $b = $badge[$r['status']] ?? $badge['pending']; $media = array_values(array_filter((array)($p['mediaItems'] ?? []), function ($m) { return !empty($m['url']); }));
      $isT = $r['want'] !== 'now' && $r['want'] !== 'queue'; $late = $isT && in_array($r['status'], ['pending', 'approving'], true) && $apTs($r['want'], $p) < time();
      $pls = $apPl($p); $plTxt = $apOn($p); $extra = array_values(array_filter((array)json_decode((string)$r['extra'], true)));
      $txt = (string)($p['content'] ?? ''); $mine = (int)$r['user_id'] === $uid; $id = (int)$r['id'];
      $cus = []; $det = []; $lim = null; $limPf = '';
      foreach ((array)($p['platforms'] ?? []) as $pl) { $aid = $apAid($pl); $pf = (string)($pl['platform'] ?? ''); $who = $pls[$aid] ?? ['label' => platform_label($pf), 'name' => '']; $whoT = $who['label'] . ($who['name'] !== '' ? ' · ' . $who['name'] : '');
        if (!empty($pl['customContent'])) $cus[$aid] = [$whoT, (string)$pl['customContent'], $lims[$pf] ?? 0]; elseif (isset($lims[$pf]) && ($lim === null || $lims[$pf] < $lim)) { $lim = $lims[$pf]; $limPf = $who['label']; }
        foreach ((array)($pl['platformSpecificData'] ?? []) as $dk => $dv) if (isset($dl[$dk]) && is_scalar($dv) && trim((string)$dv) !== '') $det[$dl[$dk] . "\0" . $dv][] = $whoT; }
      $rc = (array)($p['recycling'] ?? []);
      $ask = $late ? t('فات موعد هذا المنشور، وسيُنشر فور الموافقة على: %s. هل تريد المتابعة؟', $plTxt) : ($r['want'] === 'now' ? t('سيُنشر المنشور فورًا على: %s. هل تريد المتابعة؟', $plTxt) : ($r['want'] === 'queue' ? t('سيُضاف المنشور إلى طابور النشر على: %s. هل تريد المتابعة؟', $plTxt) : t('سيُجدول المنشور للنشر في %s على: %s. هل تريد المتابعة؟', $apDt($r['want'], $p), $plTxt)));
      $canEdit = $r['status'] === 'pending' && $mgr; $canRe = in_array($r['status'], ['rejected', 'withdrawn'], true) && $mine && can('posts.create') && empty($p['_resent']);
      $fields = function () use ($txt, $cus, $lim, $limPf, $id) { // النص الأساسي ثم النص الخاص بكل حساب، بعدّاد حد المنصة ?>
            <textarea name="content" data-k="<?= $id ?>" data-lim="<?= (int)$lim ?>" data-ai="improve,shorten,hashtags,cta,translate_en,translate_ar" rows="4" maxlength="10000" class="input text-sm ap-ta" dir="auto" aria-label="<?= e(t('نص المنشور')) ?>"><?= e("\n" . $txt) ?></textarea>
            <p class="text-[11px] text-ink-500 text-end"><span class="ap-cc tabular-nums"></span><?php if ($lim): ?> / <?= (int)$lim ?> · <bdi><?= e($limPf) ?></bdi><?php endif; ?></p>
            <?php foreach ($cus as $aid => [$who, $ct, $cl]): ?><label class="block text-xs text-ink-600"><?= e(t('نص خاص بـ %s (يُنشر بدل النص الأساسي)', $who)) ?>
              <textarea name="custom[<?= e($aid) ?>]" data-k="<?= $id ?>" data-lim="<?= (int)$cl ?>" rows="3" maxlength="10000" class="input text-sm ap-ta" dir="auto"><?= e("\n" . $ct) ?></textarea></label>
              <p class="text-[11px] text-ink-500 text-end"><span class="ap-cc tabular-nums"></span><?= $cl ? ' / ' . (int)$cl : '' ?></p><?php endforeach; ?>
      <?php }; ?>
      <div class="card p-4 ap-card">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs text-ink-500 mb-3">
          <?php if ($canEdit): ?><input type="checkbox" form="ap-bulk" name="ids[]" class="rounded ap-ck ap-sel" value="<?= $id ?>" aria-label="<?= e(t('تحديد')) ?>: <?= e(mb_substr($txt, 0, 40)) ?>"><?php endif; ?>
          <span class="rounded-full px-2 py-0.5 font-medium <?= $b[0] ?>"><?= e($b[1]) ?></span>
          <span class="inline-flex items-center gap-1"><?= ui_icon('user', 'w-4 h-4') ?><?= e($r['uname'] ?: '-') ?></span>
          <span title="<?= e($abs($r['age_s'])) ?>"><?= e($ago($r['age_s'])) ?></span>
          <span class="inline-flex items-center gap-1 <?= $late ? 'text-red-600 font-medium' : '' ?>"><?= ui_icon('clock', 'w-4 h-4') ?><?php if ($r['want'] === 'now'): ?><?= e(t('النشر فورًا')) ?><?php elseif ($r['want'] === 'queue'): ?><?= e(t('طابور النشر')) ?><?php else: ?><bdi dir="ltr" class="tabular-nums"><?= e($apDt($r['want'], $p)) ?></bdi><?php if ($late): ?> · <?= e(t('فات الموعد، سيُنشر فور الموافقة')) ?><?php endif; ?><?php endif; ?></span>
          <?php if ($pls): ?><span class="inline-flex flex-wrap items-center gap-1.5"><?php foreach ($pls as $pn): ?><span class="inline-flex items-center gap-1" title="<?= e($pn['label']) ?>"><?= platform_icon($pn['pf'], 'w-4 h-4', 'badge') ?><?= e($pn['name'] !== '' ? $pn['name'] : $pn['label']) ?></span><?php endforeach; ?></span><?php else: ?><span class="text-red-600"><?= e(t('بلا حسابات')) ?></span><?php endif; ?>
          <?php if (!empty($p['_edited'])): ?><span class="rounded-full bg-ink-100 text-ink-600 px-2 py-0.5"><?= e(t('عدّل المدير النص')) ?></span><?php endif; ?>
        </div>
        <?php if ($extra): ?><p class="text-xs text-ink-500 mb-2"><?= e(t('نسخ إضافية مجدولة:')) ?> <?php foreach ($extra as $x): $xo = $canEdit && $apTs($x, $p) <= time(); ?><bdi dir="ltr" class="tabular-nums rounded px-1.5 py-0.5 <?= $xo ? 'bg-red-50 text-red-700 line-through' : 'bg-ink-100' ?>"<?= $xo ? ' title="' . e(t('فات هذا الموعد، ولن تُجدول نسخته')) . '"' : '' ?>><?= e($apDt($x, $p)) ?></bdi> <?php endforeach; ?></p><?php endif; ?>
        <?php if (!empty($rc['enabled'])): $gp = max(1, (int)($rc['gap'] ?? 1)); ?><p class="text-xs text-amber-800 mb-2 inline-flex items-center gap-1"><?= ui_icon('refresh', 'w-4 h-4') ?><?= e((($rc['gapFreq'] ?? '') === 'week' ? t('يُعاد نشره تلقائيًّا، والفاصل بالأسابيع: %s', $gp) : t('يُعاد نشره تلقائيًّا، والفاصل بالأشهر: %s', $gp)) . (!empty($rc['expireCount']) ? ' · ' . t('عدد المرات: %s', (int)$rc['expireCount']) : ' · ' . t('بلا نهاية محددة'))) ?></p><?php endif; ?>
        <?php if ($media): $ma = function (array $mi) { $mt = (string)($mi['type'] ?? ''); $al = trim((string)($mi['altText'] ?? '')); ?>
          <a href="<?= e((string)$mi['url']) ?>" target="_blank" rel="noopener noreferrer" class="ap-m" title="<?= e($al !== '' ? $al : ($mt === 'video' ? t('فتح الفيديو') : ($mt === 'image' ? t('فتح الصورة') : t('فتح الملف')))) ?>"><?php if ($mt === 'image'): ?><img src="<?= e(thumb_url((string)$mi['url'], 320)) ?>" alt="<?= e($al !== '' ? $al : t('فتح الصورة')) ?>" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><?= ui_icon($mt === 'video' ? 'play' : 'file', 'w-6 h-6') ?><small><?= e($mt === 'video' ? t('فيديو') : t('ملف')) ?></small><?php endif; ?></a><?php }; ?>
          <div class="flex flex-wrap gap-2 mb-2"><?php foreach (array_slice($media, 0, 6) as $mi) $ma($mi); ?></div>
          <?php if (count($media) > 6): ?><details class="mb-2"><summary class="text-xs link cursor-pointer"><?= e(t('عرض بقية الوسائط (%s)', count($media) - 6)) ?></summary><div class="flex flex-wrap gap-2 mt-2"><?php foreach (array_slice($media, 6) as $mi) $ma($mi); ?></div></details><?php endif; ?>
        <?php endif; ?>
        <?php if ($det): ?><dl class="text-xs text-ink-700 mb-2 space-y-1 rounded-xl bg-ink-50 border border-ink-200 px-3 py-2"><?php foreach ($det as $dk => $who): [$dn, $dv] = explode("\0", $dk, 2); ?><div><dt class="inline font-semibold"><?= e($dn) ?></dt> <span class="text-ink-500">(<?= e(implode('، ', $who)) ?>)</span>: <dd class="inline break-words" dir="auto"><?= e($dv) ?></dd></div><?php endforeach; ?></dl><?php endif; ?>
        <?php if ($canEdit): ?>
          <form method="post" class="space-y-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
            <?php $fields(); ?>
            <p class="text-[11px] text-ink-500"><?= e(t('يمكنك تعديل النص قبل الموافقة، وسيُبلَّغ صاحبه بأنه عُدّل.')) ?></p>
            <div class="flex flex-wrap items-start gap-2">
              <button name="action" value="approve" data-confirm="<?= e($ask) ?>" class="btn-primary !text-sm"><?= ui_icon('check', 'w-4 h-4') ?><?= e($r['want'] === 'now' || $late ? t('موافقة ونشر') : ($r['want'] === 'queue' ? t('موافقة وإضافة إلى الطابور') : t('موافقة وجدولة'))) ?></button>
              <?php if ($mine): ?><button name="action" value="withdraw" data-confirm="<?= e(t('سحب هذا الطلب؟ يبقى المنشور مسودة ولن يُنشر.')) ?>" class="btn-ghost !text-sm"><?= e(t('سحب الطلب')) ?></button><?php endif; ?>
              <details class="ap-rj"><summary class="btn-ghost !text-sm text-red-600"><?= e(t('رفض')) ?></summary>
                <div class="flex flex-wrap items-center gap-2 mt-2"><input name="note" class="input !py-1.5 text-sm !w-72 max-w-full !mt-0" maxlength="300" placeholder="<?= e(t('سبب الرفض (يصل إلى صاحب المنشور)')) ?>" aria-label="<?= e(t('سبب الرفض')) ?>">
                <button name="action" value="reject" data-need-note data-confirm="<?= e(t('رفض هذا المنشور وإبلاغ صاحبه بالسبب؟ ستُحذف مسودته.')) ?>" class="btn-ghost !text-sm text-red-600"><?= e(t('تأكيد الرفض')) ?></button></div></details>
            </div>
          </form>
        <?php else: ?>
          <div class="ap-txt text-sm text-ink-800 whitespace-pre-line" dir="auto"><?= $txt !== '' ? e($txt) : '<span class="text-ink-400 italic">' . e(t('(بدون نص)')) . '</span>' ?></div>
          <?php foreach ($cus as [$who, $ct]): ?><p class="mt-2 text-xs text-ink-500"><?= e(t('نص خاص بـ %s (يُنشر بدل النص الأساسي)', $who)) ?></p><div class="ap-txt text-sm text-ink-800 whitespace-pre-line" dir="auto"><?= e($ct) ?></div><?php endforeach; ?>
          <?php if ($r['note']): ?><p class="mt-2 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs px-3 py-2"><b><?= e(t('سبب الرفض:')) ?></b> <?= e($r['note']) ?></p><?php endif; ?>
          <div class="flex flex-wrap items-center gap-2 mt-2.5 text-xs text-ink-500">
            <?php if (in_array($r['status'], ['approved', 'rejected'], true) && $r['decided_at']): ?><span><?= e($r['status'] === 'approved' ? t('وافق عليه %s', $r['dname'] ?: '-') : t('رفضه %s', $r['dname'] ?: '-')) ?> · <bdi dir="ltr" class="tabular-nums"><?= e($abs($r['dec_s'])) ?></bdi></span><?php endif; ?>
            <?php if ($r['status'] === 'approved' && !empty($p['_postId'])): ?><a class="btn-ghost !py-1 !text-xs" href="<?= e(url('post_edit', ['id' => (string)$p['_postId'], 'ret' => url('approvals')])) ?>"><?= e(t('فتح المنشور')) ?></a><?php endif; ?>
            <?php if ($r['status'] === 'pending' && $mine): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button name="action" value="withdraw" data-confirm="<?= e(t('سحب هذا الطلب؟ يبقى المنشور مسودة ولن يُنشر.')) ?>" class="btn-ghost !py-1 !text-xs"><?= e(t('سحب الطلب')) ?></button></form><?php endif; ?>
            <?php if (!empty($p['_resent'])): ?><span><?= e(t('أُعيد إرساله في طلب جديد')) ?></span><?php endif; ?>
            <?php if ($r['status'] === 'approving' && $mgr): $stuck = (int)($r['dec_s'] ?? $r['age_s']) >= 300; if (!$stuck): ?><span><?= e(t('جارٍ اعتماد هذا الطلب الآن. إن لم يكتمل خلال 5 دقائق فستظهر هنا خيارات معالجته.')) ?></span><?php else: ?>
              <span class="text-amber-700"><?= e(t('توقف هذا الطلب أثناء الاعتماد. تأكد من صفحة المنشورات أنه لم يُنشر قبل إعادته.')) ?></span><a class="btn-ghost !py-1 !text-xs" href="<?= e(url('posts', ['view' => 'list', 'refresh' => 1])) ?>" target="_blank"><?= e(t('المنشورات')) ?></a>
              <form method="post" class="inline-flex flex-wrap gap-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><button name="action" value="mark_done" data-confirm="<?= e(t('إغلاق الطلب على أنه نُشر؟ لن يُنشر مرة أخرى.')) ?>" class="btn-ghost !py-1 !text-xs"><?= e(t('نُشر بالفعل')) ?></button><button name="action" value="unstick" data-confirm="<?= e(t('إعادة الطلب إلى الانتظار؟ إن كان قد نُشر فستتكرر الموافقة عليه.')) ?>" class="btn-ghost !py-1 !text-xs"><?= e(t('أعده إلى الانتظار')) ?></button></form><?php endif; endif; ?>
          </div>
          <?php if ($canRe): ?><details class="mt-2 ap-re"><summary class="btn-ghost !py-1 !text-xs inline-flex cursor-pointer"><?= e(t('عدّل وأعد الإرسال')) ?></summary>
            <form method="post" class="space-y-2 mt-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
              <?php $fields(); ?>
              <p class="text-[11px] text-ink-500"><?= e(t('تبقى الوسائط والحسابات والتعليق الأول كما في الطلب السابق.')) ?></p>
              <?php if ($isT): ?><label class="block text-xs text-ink-600"><?= e(t('موعد النشر')) ?> (<bdi dir="ltr"><?= e($apTz->getName()) ?></bdi>)<input type="datetime-local" data-dp-now name="when" required dir="ltr" class="input !mt-1 !w-auto text-sm" min="<?= e((new DateTime('now', $apTz))->format('Y-m-d\TH:i')) ?>" value="<?= e($apTs($r['want'], $p) > time() ? str_replace(' ', 'T', $apDt($r['want'], $p)) : '') ?>"></label><?php endif; ?>
              <button name="action" value="resubmit" class="btn-primary !text-sm"><?= e(t('إرسال للموافقة')) ?></button>
            </form></details><?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
    <?php if ($pages > 1): ?><nav class="flex items-center justify-center gap-2 mt-4 text-sm" aria-label="<?= e(t('الصفحات')) ?>">
      <?php if ($pg > 1): ?><a class="btn-ghost" href="<?= e($purl($pg - 1)) ?>"><?= e(t('السابق')) ?></a><?php endif; ?>
      <span class="text-ink-500 tabular-nums"><?= e(t('(صفحة %s من %s)', $pg, $pages)) ?></span>
      <?php if ($pg < $pages): ?><a class="btn-ghost" href="<?= e($purl($pg + 1)) ?>"><?= e(t('التالي')) ?></a><?php endif; ?></nav><?php endif; ?>
    </div>
    <script>
    (function () {
      var J = <?= json_encode(['note' => t('اكتب سبب الرفض ليعرف صاحب المنشور ما يعدّله.'), 'sel' => t('المحدد: %s'), 'max' => t('الحد 20 طلبًا في المرة الواحدة.'), 'dirty' => t('عدّلت نص طلب محدد ولم تعتمده بعد. وافق عليه من بطاقته، أو أزله من التحديد.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      var $$ = function (s) { return Array.prototype.slice.call(document.querySelectorAll(s)); };
      var toast = function (m) { if (window.fxToast) fxToast(m, 'error'); else if (window.aiToast) aiToast(m); else alert(m); };
      var dirty = function (t) { return t.value !== t.defaultValue; };
      // نافذة التأكيد نفسها من fx-forms.js (data-confirm على الزر)؛ هنا الشروط التي تسبقها فقط
      document.addEventListener('click', function (e) {
        var b = e.target.closest('#ap-root button[data-confirm]'); if (!b || !b.form) return;
        if (b.hasAttribute('data-need-note')) { var n = b.form.querySelector('[name=note]'); if (!n || n.value.trim().length < 3) { e.preventDefault(); toast(J.note); if (n) n.focus(); return; } }
        if (b.value === 'bulk_approve' && $$('.ap-sel:checked').some(function (c) { return $$('.ap-ta[data-k="' + c.value + '"]').some(dirty); })) { e.preventDefault(); toast(J.dirty); return; }
        if (!window.fxAsk && !confirm(b.dataset.confirm)) e.preventDefault();
      });
      // Enter في سبب الرفض = الرفض، لا أول زر في النموذج (الموافقة)
      document.addEventListener('keydown', function (e) { if (e.key !== 'Enter' || e.isComposing || !e.target.matches || !e.target.matches('#ap-root input[name=note]')) return; e.preventDefault(); var b = e.target.form.querySelector('[data-need-note]'); if (b && !b.disabled) b.click(); });
      document.addEventListener('change', function (e) {
        var t = e.target; if (!t.matches) return;
        if (t.matches('#ap-tg input[name=on]')) { var want = t.checked, a = window.fxAsk ? fxAsk(t.dataset.ask) : Promise.resolve(confirm(t.dataset.ask)); a.then(function (ok) { if (ok) t.form.submit(); else t.checked = !want; }); return; }
        if (t.id === 'ap-all') $$('.ap-sel').forEach(function (c, i) { c.checked = t.checked && i < 20; });
        else if (t.matches('.ap-sel')) { if (t.checked && $$('.ap-sel:checked').length > 20) { t.checked = false; toast(J.max); } } else return;
        bulk();
      });
      function bulk() { var n = $$('.ap-sel:checked').length, lab = document.getElementById('ap-n'), all = document.getElementById('ap-all'); if (lab) lab.textContent = n ? J.sel.replace('%s', n) : ''; if (all && !n) all.checked = false; $$('[data-bulk]').forEach(function (b) { b.disabled = !n; }); }
      function size(t) { var c = t.closest('label') ? t.closest('label').nextElementSibling : t.nextElementSibling; c = c && c.querySelector('.ap-cc'); var n = Array.from(t.value).length, lim = +t.dataset.lim; if (c) { c.textContent = n; c.classList.toggle('text-red-600', lim > 0 && n > lim); c.classList.toggle('font-semibold', lim > 0 && n > lim); } if (t.offsetParent) { t.style.height = 'auto'; t.style.height = Math.min(480, t.scrollHeight + 2) + 'px'; } }
      function init() { $$('.ap-ta').forEach(size); bulk(); }
      document.addEventListener('input', function (e) { if (e.target.matches && e.target.matches('.ap-ta')) size(e.target); });
      document.addEventListener('toggle', function (e) { if (e.target.matches && e.target.matches('.ap-re')) $$('.ap-re[open] .ap-ta').forEach(size); }, true);
      // تعديلات البطاقات الأخرى تبقى بعد تحديث القائمة
      var kept = {};
      document.addEventListener('submit', function (e) { if (!e.target.closest('#ap-root')) return; kept = {}; $$('.ap-ta').forEach(function (t) { if (t.form !== e.target && dirty(t)) kept[t.dataset.k + '|' + t.name] = t.value; }); });
      document.addEventListener('fx:swapped', function () { $$('.ap-ta').forEach(function (t) { var k = t.dataset.k + '|' + t.name; if (kept[k] != null) t.value = kept[k]; }); init(); });
      init();
    })();
    </script>
    <?php
});
