<?php
/** موافقة المدير قبل النشر: الموظف يرسل، والمدير يوافق (فيُنشر في الموعد المطلوب) أو يرفض بملاحظة */
$err = null;
$z = zernio_or_null($err);
$fxd = getenv('UI_FIXTURES');
if ($fxd && is_file($fxd . '/compose_fake_z.php')) $z = require $fxd . '/compose_fake_z.php'; // للاختبارات فقط
$wid = (int)ws('id'); $uid = (int)(current_user()['id'] ?? 0); $mgr = can('posts.manage');
$apTz = new DateTimeZone(site_timezone());
$apTs = function ($v) use ($apTz) { try { return (new DateTime((string)$v, $apTz))->getTimestamp(); } catch (Throwable $e) { return 0; } };
$apDt = function ($v) use ($apTz) { try { $d = new DateTime((string)$v, $apTz); $d->setTimezone($apTz); return $d->format('Y-m-d H:i'); } catch (Throwable $e) { return (string)$v; } };
$apPl = function (array $p) { $o = []; foreach ((array)($p['platforms'] ?? []) as $pl) { $k = (string)($pl['platform'] ?? ''); if ($k !== '') $o[$k] = platform_label($k); } return $o; };

/** اعتماد طلب واحد: يُرجع [نجح؟، رسالة] */
$apApprove = function (array $r, ?string $content) use ($z, $uid, $apTs, $apDt, $apPl) {
    $cl = db()->prepare("UPDATE post_approvals SET status = 'approving', decided_at = NOW() WHERE id = ? AND status = 'pending'"); $cl->execute([(int)$r['id']]);
    if (!$cl->rowCount()) return [false, t('تمت معالجة هذا الطلب بالفعل.')];
    $posted = false;
    try {
        $p = json_decode((string)$r['payload'], true) ?: []; unset($p['_postId'], $p['_edited']);
        $edited = false;
        if ($content !== null) { $c = mb_substr($content, 0, 10000); if (trim($c) !== trim((string)($p['content'] ?? ''))) $edited = true; $p['content'] = $c; }
        if (trim((string)($p['content'] ?? '')) === '' && empty($p['mediaItems'])) throw new ZernioException(t('النص فارغ. اكتب نص المنشور قبل الموافقة.'));
        if ($edited && function_exists('pub_validate_post')) { // النص المعدَّل يُفحص على حدود المنصات قبل النشر
            try { $v = pub_validate_post($z, ['content' => $p['content'], 'platforms' => (array)($p['platforms'] ?? [])] + (!empty($p['mediaItems']) ? ['mediaItems' => $p['mediaItems']] : [])); } catch (Throwable $e) { $v = null; }
            if (is_array($v) && empty($v['valid']) && !empty($v['errors'])) { $e0 = (array)$v['errors'][0]; throw new ZernioException(t('النص المعدَّل لا يناسب إحدى المنصات: %s', trim(platform_label((string)($e0['platform'] ?? '')) . ' ' . (string)($e0['error'] ?? '')))); }
        }
        $late = false;
        if ($r['want'] === 'now' && !empty($p['scheduledFor'])) $p['scheduledFor'] = (new DateTime('now +1 minute', new DateTimeZone(site_timezone())))->format('Y-m-d\TH:i:s'); // «الآن» لفيديو: موعد الطلب القديم فات
        if ($r['want'] !== 'now' && $r['want'] !== 'queue' && $apTs($r['want']) < time()) { unset($p['scheduledFor']); $p['publishNow'] = true; $late = true; } // فات الموعد وهو بانتظار الموافقة
        $res = $z->createPost($p); $posted = true; $pid = (string)($res['post']['_id'] ?? $res['_id'] ?? '');
        $keep = json_decode((string)$r['payload'], true) ?: []; $keep['content'] = $p['content']; if ($pid !== '') $keep['_postId'] = $pid; if ($edited) $keep['_edited'] = 1;
        db()->prepare("UPDATE post_approvals SET status = 'approved', payload = ?, decided_by = ?, decided_at = NOW() WHERE id = ?")->execute([json_encode($keep, JSON_UNESCAPED_UNICODE), $uid, (int)$r['id']]);
        $xBad = 0; foreach ((array)json_decode((string)$r['extra'], true) as $f) if ($apTs($f) > time()) { try { $z->createPost(['scheduledFor' => $f] + array_diff_key($p, ['recycling' => 1, 'publishNow' => 1])); } catch (ZernioException $e) { $xBad++; } }
        $dBad = false; if ($r['draft_id']) { try { $z->request('DELETE', '/v1/posts/' . rawurlencode($r['draft_id'])); } catch (ZernioException $e) { $dBad = true; } }
        if ($r['user_id'] && function_exists('crm_notify')) crm_notify((int)$r['user_id'], null, 'approval', $edited ? t('وافق المدير على منشورك بعد تعديل نصه') : t('وافق المدير على منشورك'));
        log_activity('post.approved', (string)$r['id']);
        $on = implode('، ', $apPl($p));
        $msg = $late ? t('تمت الموافقة. فات الموعد المطلوب، فنُشر المنشور فورًا.') : ($r['want'] === 'now' ? t('تمت الموافقة ونُشر المنشور على: %s', $on) : ($r['want'] === 'queue' ? t('تمت الموافقة وأُضيف المنشور إلى طابور النشر.') : t('تمت الموافقة وجُدول المنشور في %s', $apDt($r['want']))));
        if ($xBad) $msg .= ' ' . t('تعذّرت جدولة %s من النسخ الإضافية؛ أعد جدولتها يدويًّا.', $xBad);
        if ($dBad) $msg .= ' ' . t('تعذّر حذف المسودة الأصلية؛ احذفها من صفحة المنشورات حتى لا تتكرر.');
        return [true, $msg, $xBad || $dBad];
    } catch (ZernioException $ex) {
        db()->prepare("UPDATE post_approvals SET status = ? WHERE id = ? AND status = 'approving'")->execute([$posted ? 'approved' : 'pending', (int)$r['id']]);
        return [false, function_exists('pub_err_text') ? pub_err_text($ex->getMessage()) : $ex->getMessage()];
    } catch (Throwable $ex) {
        db()->prepare("UPDATE post_approvals SET status = ? WHERE id = ? AND status = 'approving'")->execute([$posted ? 'approved' : 'pending', (int)$r['id']]);
        return [false, t('حدث خطأ. حاول مرة أخرى.')];
    }
};
$apReject = function (array $r, string $note) use ($z, $uid) {
    $rj = db()->prepare("UPDATE post_approvals SET status = 'rejected', note = ?, decided_by = ?, decided_at = NOW() WHERE id = ? AND status = 'pending'"); $rj->execute([$note, $uid, (int)$r['id']]);
    if (!$rj->rowCount()) return false;
    if (!empty($r['draft_id']) && !empty($z)) { try { $z->request('DELETE', '/v1/posts/' . rawurlencode($r['draft_id'])); } catch (Throwable $e) {} }
    if ($r['user_id'] && function_exists('crm_notify')) crm_notify((int)$r['user_id'], null, 'approval', t('رفض المدير منشورك') . ': ' . $note);
    log_activity('post.rejected', (string)$r['id']);
    return true;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? ''); $back = url('approvals', array_filter(['st' => (string)($_GET['st'] ?? '')]));
    $one = function (int $id, string $status) use ($wid) { $st = db()->prepare('SELECT * FROM post_approvals WHERE id = ? AND workspace_id = ? AND status = ?'); $st->execute([$id, $wid, $status]); return $st->fetch() ?: null; };
    if ($a === 'toggle') {
        if (!$mgr) { flash('error', t('ليست لديك صلاحية.')); redirect($back); }
        $onNew = !empty($_POST['on']); save_setting('post_approval_' . $wid, $onNew ? '1' : '0');
        $pn = db()->prepare("SELECT COUNT(*) FROM post_approvals WHERE workspace_id = ? AND status = 'pending'"); $pn->execute([$wid]); $pn = (int)$pn->fetchColumn();
        flash('success', $onNew ? t('فُعّلت الموافقة المسبقة.') : ($pn ? t('أُوقفت الموافقة المسبقة. ما زالت هناك طلبات معلّقة (%s) تحتاج قرارك.', $pn) : t('أُوقفت الموافقة المسبقة.')));
        redirect($back);
    }
    if ($a === 'withdraw') { // صاحب الطلب يسحبه قبل القرار
        $r = $one((int)($_POST['id'] ?? 0), 'pending');
        if (!$r || (int)$r['user_id'] !== $uid) { flash('error', t('تمت معالجة هذا الطلب بالفعل.')); redirect($back); }
        $w = db()->prepare("UPDATE post_approvals SET status = 'withdrawn', decided_by = ?, decided_at = NOW() WHERE id = ? AND status = 'pending'"); $w->execute([$uid, (int)$r['id']]);
        if ($w->rowCount()) { log_activity('post.approval_withdrawn', (string)$r['id']); flash('success', t('سُحب الطلب. بقي المنشور مسودة في صفحة المنشورات.')); } else flash('error', t('تمت معالجة هذا الطلب بالفعل.'));
        redirect($back);
    }
    if (!$mgr) { flash('error', t('ليست لديك صلاحية.')); redirect($back); }
    if ($a === 'unstick') { // طلب توقف أثناء الاعتماد: يعود إلى الانتظار بعد 5 دقائق
        $u = db()->prepare("UPDATE post_approvals SET status = 'pending' WHERE id = ? AND workspace_id = ? AND status = 'approving' AND COALESCE(decided_at, created_at) < NOW() - INTERVAL 5 MINUTE"); $u->execute([(int)($_POST['id'] ?? 0), $wid]);
        flash($u->rowCount() ? 'success' : 'info', $u->rowCount() ? t('أُعيد الطلب إلى الانتظار.') : t('الطلب ما زال قيد التنفيذ. انتظر دقائق ثم حاول.'));
        redirect($back);
    }
    if ($a === 'bulk_approve' || $a === 'bulk_reject') {
        $ids = array_slice(array_values(array_unique(array_map('intval', (array)($_POST['ids'] ?? [])))), 0, 20);
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300);
        if (!$ids) { flash('error', t('حدّد طلبًا واحدًا على الأقل.')); redirect($back); }
        if ($a === 'bulk_reject' && mb_strlen($note) < 3) { flash('error', t('اكتب سبب الرفض ليعرف صاحب المنشور ما يعدّله.')); redirect($back); }
        if ($a === 'bulk_approve' && !$z) { flash('error', t('اربط حسابات التواصل أولًا لنشر المنشورات المعتمدة.')); redirect($back); }
        $ok = 0; $bad = []; $warn = 0;
        foreach ($ids as $id) { $r = $one($id, 'pending'); if (!$r) { $bad[] = t('تمت معالجة هذا الطلب بالفعل.'); continue; }
            if ($a === 'bulk_reject') { $apReject($r, $note) ? $ok++ : $bad[] = t('تمت معالجة هذا الطلب بالفعل.'); }
            else { $res = $apApprove($r, null); if ($res[0]) { $ok++; if (!empty($res[2])) $warn++; } else $bad[] = $res[1]; } }
        flash($bad ? 'error' : 'success', ($a === 'bulk_reject' ? t('رُفضت الطلبات المحددة: %s.', $ok) : t('اعتُمدت الطلبات المحددة: %s.', $ok)) . ($bad ? ' ' . t('تعذّر %s: %s', count($bad), $bad[0]) : '') . ($warn ? ' ' . t('بعضها يحتاج مراجعة النسخ الإضافية أو المسودات.') : ''));
        redirect($back);
    }
    $r = $one((int)($_POST['id'] ?? 0), 'pending');
    if (!$r) { flash('info', t('تمت معالجة هذا الطلب بالفعل.')); redirect($back); }
    if ($a === 'approve') {
        if (!$z) { flash('error', t('اربط حسابات التواصل أولًا لنشر المنشورات المعتمدة.')); redirect($back); }
        $res = $apApprove($r, isset($_POST['content']) ? (string)$_POST['content'] : null);
        flash($res[0] ? 'success' : 'error', $res[1]);
    }
    if ($a === 'reject') {
        $note = mb_substr(trim((string)($_POST['note'] ?? '')), 0, 300);
        if (mb_strlen($note) < 3) { flash('error', t('اكتب سبب الرفض ليعرف صاحب المنشور ما يعدّله.')); redirect($back); }
        $okR = $apReject($r, $note); flash($okR ? 'success' : 'error', $okR ? t('رُفض المنشور، ووصلت ملاحظتك إلى صاحبه.') : t('تمت معالجة هذا الطلب بالفعل.'));
    }
    redirect($back);
}

$fst = (string)($_GET['st'] ?? ''); if (!in_array($fst, ['pending', 'approved', 'rejected'], true)) $fst = '';
$scope = 'a.workspace_id = ?' . ($mgr ? '' : ' AND a.user_id = ' . $uid);
$cq = db()->prepare("SELECT a.status, COUNT(*) n FROM post_approvals a WHERE $scope GROUP BY a.status"); $cq->execute([$wid]);
$cnt = ['pending' => 0, 'approved' => 0, 'rejected' => 0]; foreach ($cq->fetchAll() as $c) { $k = $c['status'] === 'approving' ? 'pending' : ($c['status'] === 'withdrawn' ? 'rejected' : $c['status']); if (isset($cnt[$k])) $cnt[$k] += (int)$c['n']; }
$lim = !empty($_GET['all']) ? 500 : 30;
$fw = $fst === 'pending' ? " AND a.status IN ('pending','approving')" : ($fst === 'rejected' ? " AND a.status IN ('rejected','withdrawn')" : ($fst === 'approved' ? " AND a.status = 'approved'" : ''));
$st = db()->prepare("SELECT a.*, u.name uname, d.name dname FROM post_approvals a LEFT JOIN users u ON u.id = a.user_id LEFT JOIN users d ON d.id = a.decided_by WHERE $scope$fw ORDER BY a.status IN ('pending','approving') DESC, a.id DESC LIMIT " . ($lim + 1));
$st->execute([$wid]); $rows = $st->fetchAll(); $more = count($rows) > $lim; $rows = array_slice($rows, 0, $lim);

render(t('الموافقات'), 'approvals', function () use ($rows, $mgr, $wid, $uid, $z, $cnt, $fst, $more, $apTs, $apDt, $apPl) {
    if (!$z && $mgr) { no_api_box(); echo '<div class="h-4"></div>'; }
    $on = setting('post_approval_' . $wid, '0') === '1';
    $badge = ['pending' => ['bg-amber-100 text-amber-800', t('قيد الانتظار')], 'approving' => ['bg-cyan-100 text-cyan-800', t('جارٍ الاعتماد')], 'approved' => ['bg-lime-100 text-lime-800', t('تمت الموافقة')], 'rejected' => ['bg-red-100 text-red-700', t('مرفوض')], 'withdrawn' => ['bg-ink-100 text-ink-600', t('سحبه صاحبه')]];
    $ago = function ($v) { $s = time() - (int)strtotime((string)$v); if ($s < 3600) return t('منذ %s د', max(1, (int)round($s / 60))); if ($s < 86400) return t('منذ %s س', (int)round($s / 3600)); return t('منذ %s ي', (int)round($s / 86400)); };
    $tabs = ['' => [t('الكل'), array_sum($cnt)], 'pending' => [t('قيد الانتظار'), $cnt['pending']], 'approved' => [t('تمت الموافقة'), $cnt['approved']], 'rejected' => [t('مرفوض'), $cnt['rejected']]];
    $nPend = 0; foreach ($rows as $r) if ($r['status'] === 'pending') $nPend++;
    ?>
    <?php if ($mgr): ?>
    <form method="post" class="card p-4 mb-4 flex flex-wrap items-center gap-3" id="ap-tg"><?= csrf_field() ?><input type="hidden" name="action" value="toggle">
      <label class="inline-flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" name="on" class="rounded ap-ck" <?= $on ? 'checked' : '' ?> data-ask="<?= e($on ? t('إيقاف الموافقة المسبقة؟ سينشر الموظفون مباشرة دون مراجعتك.') : t('تفعيل الموافقة المسبقة؟ ستُحفظ منشورات الموظفين مسودات حتى توافق عليها.')) ?>"> <b><?= e(t('يجب أن يحصل الموظفون على موافقة قبل النشر')) ?></b></label>
      <span class="text-xs text-ink-500"><?= e(t('ينشر المدير وصاحب الشركة مباشرة، أما منشورات الآخرين فتُحفظ مسودةً حتى توافق عليها.')) ?></span>
    </form>
    <?php else: ?>
    <p class="card p-4 mb-4 text-sm text-ink-600"><?= e($on ? t('هذه طلباتك المرسلة للموافقة. يُنشر كل منشور في موعده بعد موافقة المدير، ويصلك إشعار بالقرار.') : t('الموافقة المسبقة غير مفعّلة الآن، فمنشوراتك تُنشر مباشرة. تظهر هنا طلباتك السابقة.')) ?></p>
    <?php endif; ?>
    <div class="ap-tabs flex gap-1.5 mb-3 overflow-x-auto pb-1" role="tablist">
      <?php foreach ($tabs as $k => [$lbl, $n]): ?><a role="tab" aria-selected="<?= $fst === $k ? 'true' : 'false' ?>" href="<?= e(url('approvals', array_filter(['st' => $k]))) ?>" class="ap-tab <?= $fst === $k ? 'on' : '' ?>"><?= e($lbl) ?> <b class="tabular-nums"><?= (int)$n ?></b></a><?php endforeach; ?>
    </div>
    <?php if ($mgr && $nPend > 1): ?>
    <form method="post" id="ap-bulk" class="card p-3 mb-3 flex flex-wrap items-center gap-2 text-sm"><?= csrf_field() ?>
      <label class="inline-flex items-center gap-2 cursor-pointer"><input type="checkbox" id="ap-all" class="rounded ap-ck"> <?= e(t('تحديد كل المعلّق')) ?></label><span id="ap-n" class="text-xs text-ink-500 tabular-nums"></span>
      <span class="ms-auto flex flex-wrap items-center gap-2">
        <button name="action" value="bulk_approve" class="btn-primary !py-1.5 !text-sm" data-bulk data-confirm="<?= e(t('اعتماد الطلبات المحددة كما هي؟ يُنشر كل منشور في موعده، وما فات موعده يُنشر فورًا.')) ?>" disabled><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('اعتماد المحدد')) ?></button>
        <input name="note" class="input !py-1.5 text-sm !w-56 !mt-0" maxlength="300" placeholder="<?= e(t('سبب الرفض')) ?>" aria-label="<?= e(t('سبب الرفض')) ?>">
        <button name="action" value="bulk_reject" class="btn-ghost !py-1.5 !text-sm text-red-600" data-bulk data-need-note data-confirm="<?= e(t('رفض الطلبات المحددة وإبلاغ أصحابها بالسبب؟')) ?>" disabled><?= e(t('رفض المحدد')) ?></button>
      </span>
    </form>
    <?php endif; ?>
    <?php if (!$rows): ?><?= an_empty($fst === '' ? t('لا توجد طلبات موافقة') : t('لا توجد طلبات بهذه الحالة'), $on ? '' : t('الموافقة المسبقة معطّلة حاليًا.'), 'check') ?><?php endif; ?>
    <div class="space-y-3">
    <?php foreach ($rows as $r): $p = json_decode((string)$r['payload'], true) ?: []; $b = $badge[$r['status']] ?? $badge['pending']; $media = (array)($p['mediaItems'] ?? []);
      $isT = $r['want'] !== 'now' && $r['want'] !== 'queue'; $late = $isT && in_array($r['status'], ['pending', 'approving'], true) && $apTs($r['want']) < time();
      $pls = $apPl($p); $plTxt = implode('، ', $pls); $extra = array_values(array_filter((array)json_decode((string)$r['extra'], true)));
      $txt = (string)($p['content'] ?? ''); $mine = (int)$r['user_id'] === $uid;
      $ask = $late ? t('فات موعد هذا المنشور، وسيُنشر فور الموافقة على: %s. هل تريد المتابعة؟', $plTxt) : ($r['want'] === 'now' ? t('سيُنشر المنشور فورًا على: %s. هل تريد المتابعة؟', $plTxt) : ($r['want'] === 'queue' ? t('سيُضاف المنشور إلى طابور النشر على: %s. هل تريد المتابعة؟', $plTxt) : t('سيُجدول المنشور للنشر في %s على: %s. هل تريد المتابعة؟', $apDt($r['want']), $plTxt))); ?>
      <div class="card p-4 ap-card">
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs text-ink-500 mb-2.5">
          <?php if ($r['status'] === 'pending' && $mgr): ?><input type="checkbox" class="rounded ap-ck ap-sel" value="<?= (int)$r['id'] ?>" aria-label="<?= e(t('تحديد')) ?>"><?php endif; ?>
          <span class="rounded-full px-2 py-0.5 font-medium <?= $b[0] ?>"><?= e($b[1]) ?></span>
          <span class="inline-flex items-center gap-1"><?= ui_icon('user', 'w-4 h-4') ?><?= e($r['uname'] ?: '-') ?></span>
          <span title="<?= e($apDt($r['created_at'])) ?>"><?= e($ago($r['created_at'])) ?></span>
          <span class="inline-flex items-center gap-1 <?= $late ? 'text-red-600 font-medium' : '' ?>"><?= ui_icon('clock', 'w-4 h-4') ?><?php if ($r['want'] === 'now'): ?><?= e(t('النشر فورًا')) ?><?php elseif ($r['want'] === 'queue'): ?><?= e(t('طابور النشر')) ?><?php else: ?><bdi dir="ltr" class="tabular-nums"><?= e($apDt($r['want'])) ?></bdi><?php if ($late): ?> · <?= e(t('فات الموعد، سيُنشر فور الموافقة')) ?><?php endif; ?><?php endif; ?></span>
          <?php if ($pls): ?><span class="inline-flex items-center gap-1.5"><?php foreach ($pls as $pk => $pn): ?><span class="inline-flex items-center gap-1"><?= platform_icon($pk, 'w-4 h-4', 'badge') ?><?= e($pn) ?></span><?php endforeach; ?></span><?php else: ?><span class="text-red-600"><?= e(t('بلا حسابات')) ?></span><?php endif; ?>
          <?php if (!empty($p['_edited'])): ?><span class="rounded-full bg-ink-100 text-ink-600 px-2 py-0.5"><?= e(t('عدّل المدير النص')) ?></span><?php endif; ?>
        </div>
        <?php if ($extra): ?><p class="text-xs text-ink-500 mb-2"><?= e(t('نسخ إضافية مجدولة:')) ?> <?php foreach ($extra as $i => $x): ?><bdi dir="ltr" class="tabular-nums rounded bg-ink-100 px-1.5 py-0.5"><?= e($apDt($x)) ?></bdi> <?php endforeach; ?></p><?php endif; ?>
        <?php if ($media): ?><div class="flex flex-wrap gap-2 mb-2"><?php foreach (array_slice($media, 0, 6) as $mi): $mu = (string)($mi['url'] ?? ''); if ($mu === '') continue; $mt = (string)($mi['type'] ?? ''); ?>
          <a href="<?= e($mu) ?>" target="_blank" rel="noopener noreferrer" class="ap-m" title="<?= e($mt === 'video' ? t('فتح الفيديو') : t('فتح الصورة')) ?>"><?php if ($mt === 'image'): ?><img src="<?= e(thumb_url($mu, 320)) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php else: ?><?= ui_icon($mt === 'video' ? 'play' : 'file', 'w-6 h-6') ?><small><?= e($mt === 'video' ? t('فيديو') : t('ملف')) ?></small><?php endif; ?></a>
        <?php endforeach; ?><?php if (count($media) > 6): ?><span class="ap-m">+<?= count($media) - 6 ?></span><?php endif; ?></div><?php endif; ?>
        <?php if ($r['status'] === 'pending' && $mgr): ?>
          <form method="post" class="space-y-2"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
            <textarea name="content" data-ai="improve,shorten,hashtags,cta,translate_en,translate_ar" rows="4" maxlength="10000" class="input text-sm ap-ta" dir="auto" aria-label="<?= e(t('نص المنشور')) ?>"><?= e($txt) ?></textarea>
            <p class="text-[11px] text-ink-500 flex justify-between gap-2"><span><?= e(t('يمكنك تعديل النص قبل الموافقة، وسيُبلَّغ صاحبه بأنه عُدّل.')) ?></span><span class="ap-cc tabular-nums"></span></p>
            <div class="flex flex-wrap items-start gap-2">
              <button name="action" value="approve" data-confirm="<?= e($ask) ?>" class="btn-primary !text-sm"><?= ui_icon('check', 'w-4 h-4') ?><?= e($r['want'] === 'now' || $late ? t('موافقة ونشر') : t('موافقة وجدولة')) ?></button>
              <details class="ap-rj"><summary class="btn-ghost !text-sm text-red-600"><?= e(t('رفض')) ?></summary>
                <div class="flex flex-wrap items-center gap-2 mt-2"><input name="note" class="input !py-1.5 text-sm !w-72 max-w-full !mt-0" maxlength="300" placeholder="<?= e(t('سبب الرفض (يصل إلى صاحب المنشور)')) ?>" aria-label="<?= e(t('سبب الرفض')) ?>">
                <button name="action" value="reject" data-need-note data-confirm="<?= e(t('رفض هذا المنشور وإبلاغ صاحبه بالسبب؟ ستُحذف مسودته.')) ?>" class="btn-ghost !text-sm text-red-600"><?= e(t('تأكيد الرفض')) ?></button></div></details>
            </div>
          </form>
        <?php else: ?>
          <div class="ap-txt text-sm text-ink-800 whitespace-pre-line" dir="auto"><?= $txt !== '' ? e($txt) : '<span class="text-ink-400 italic">' . e(t('(بدون نص)')) . '</span>' ?></div>
          <?php if ($r['note']): ?><p class="mt-2 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs px-3 py-2"><b><?= e(t('سبب الرفض:')) ?></b> <?= e($r['note']) ?></p><?php endif; ?>
          <div class="flex flex-wrap items-center gap-2 mt-2.5 text-xs text-ink-500">
            <?php if (in_array($r['status'], ['approved', 'rejected'], true) && $r['decided_at']): ?><span><?= e($r['status'] === 'approved' ? t('وافق عليه %s', $r['dname'] ?: '-') : t('رفضه %s', $r['dname'] ?: '-')) ?> · <bdi dir="ltr" class="tabular-nums"><?= e($apDt($r['decided_at'])) ?></bdi></span><?php endif; ?>
            <?php if ($r['status'] === 'approved' && !empty($p['_postId'])): ?><a class="btn-ghost !py-1 !text-xs" href="<?= e(url('post_edit', ['id' => (string)$p['_postId'], 'ret' => url('approvals')])) ?>"><?= e(t('فتح المنشور')) ?></a><?php endif; ?>
            <?php if ($r['status'] === 'pending' && $mine): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button name="action" value="withdraw" data-confirm="<?= e(t('سحب هذا الطلب؟ يبقى المنشور مسودة ولن يُنشر.')) ?>" class="btn-ghost !py-1 !text-xs"><?= e(t('سحب الطلب')) ?></button></form><?php endif; ?>
            <?php if (in_array($r['status'], ['rejected', 'withdrawn'], true) && $mine && can('posts.create')): ?><a class="btn-ghost !py-1 !text-xs" href="<?= e(url('compose', ['dup_text' => mb_substr($txt, 0, 4000), 'dup_acc' => implode(',', array_filter(array_map(function ($pl) { return (string)(is_array($pl['accountId'] ?? null) ? ($pl['accountId']['_id'] ?? '') : ($pl['accountId'] ?? '')); }, (array)($p['platforms'] ?? []))))])) ?>"><?= e(t('عدّل وأعد الإرسال')) ?></a><?php endif; ?>
            <?php if ($r['status'] === 'approving' && $mgr): ?><span class="text-amber-700"><?= e(t('توقف هذا الطلب أثناء الاعتماد. تأكد من صفحة المنشورات أنه لم يُنشر قبل إعادته.')) ?></span><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button name="action" value="unstick" data-confirm="<?= e(t('إعادة الطلب إلى الانتظار؟ إن كان قد نُشر فستتكرر الموافقة عليه.')) ?>" class="btn-ghost !py-1 !text-xs"><?= e(t('أعده إلى الانتظار')) ?></button></form><?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
    <?php if ($more): ?><p class="text-center mt-4"><a class="btn-ghost" href="<?= e(url('approvals', array_filter(['st' => $fst, 'all' => 1]))) ?>"><?= e(t('عرض كل الطلبات')) ?></a></p><?php endif; ?>
    <script>
    (function () {
      var ask = function (m) { return window.fxAsk ? fxAsk(m) : Promise.resolve(confirm(m)); };
      var toast = function (m) { if (window.aiToast) aiToast(m); else if (window.fxToast) fxToast(m); };
      var needNote = <?= json_encode(t('اكتب سبب الرفض ليعرف صاحب المنشور ما يعدّله.'), JSON_UNESCAPED_UNICODE) ?>, selT = <?= json_encode(t('المحدد: %s'), JSON_UNESCAPED_UNICODE) ?>;
      document.addEventListener('click', function (e) {
        var b = e.target.closest('button[data-confirm]'); if (!b) return; var f = b.form; if (!f || b.__ok) return;
        e.preventDefault();
        if (b.hasAttribute('data-need-note')) { var n = f.querySelector('[name=note]'); if (!n || n.value.trim().length < 3) { toast(needNote); if (n) n.focus(); return; } }
        ask(b.dataset.confirm).then(function (ok) { if (!ok) return; b.__ok = 1;
          if (f.id === 'ap-bulk') { f.querySelectorAll('input[name="ids[]"]').forEach(function (x) { x.remove(); }); document.querySelectorAll('.ap-sel:checked').forEach(function (c) { var h = document.createElement('input'); h.type = 'hidden'; h.name = 'ids[]'; h.value = c.value; f.appendChild(h); }); }
          f.dataset.confirmed = '1';
          if (f.requestSubmit) f.requestSubmit(b); else { var h2 = document.createElement('input'); h2.type = 'hidden'; h2.name = b.name; h2.value = b.value; f.appendChild(h2); f.submit(); } });
      });
      var tg = document.querySelector('#ap-tg input[name=on]'); if (tg) tg.addEventListener('change', function () { var want = tg.checked; ask(tg.dataset.ask).then(function (ok) { if (ok) tg.form.submit(); else tg.checked = !want; }); });
      function bulk() { var n = document.querySelectorAll('.ap-sel:checked').length, lab = document.getElementById('ap-n'); if (lab) lab.textContent = n ? selT.replace('%s', n) : ''; document.querySelectorAll('[data-bulk]').forEach(function (b) { b.disabled = !n; }); }
      document.addEventListener('change', function (e) { if (e.target.id === 'ap-all') document.querySelectorAll('.ap-sel').forEach(function (c, i) { c.checked = e.target.checked && i < 20; }); if (e.target.id === 'ap-all' || e.target.classList.contains('ap-sel')) bulk(); });
      document.querySelectorAll('.ap-ta').forEach(function (t) { var c = t.form.querySelector('.ap-cc'); var up = function () { if (c) c.textContent = t.value.length; t.style.height = 'auto'; t.style.height = Math.min(480, t.scrollHeight + 2) + 'px'; }; t.addEventListener('input', up); up(); });
    })();
    </script>
    <?php
});
