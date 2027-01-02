<?php
/** تفاصيل منشور: الحالة على كل منصة، وتعديله قبل النشر أو بعده. كل عملية تتحقق من الشركة والحسابات المسموحة ومسودات الموافقة (ps_own) */
$err = null;
$z = zernio_or_null($err);
$id = preg_match('/^[\w-]{1,64}$/', (string)(is_string($_GET['id'] ?? null) ? $_GET['id'] : '')) ? (string)$_GET['id'] : '';
$post = null;
$accounts = [];
$apiError = null;
// الرجوع: إلى الصفحة التي فُتح منها المنشور (منشورات بفلاترها، الموافقات، السجل...) وليس أي رابط
$ret = ps_ret($_GET['ret'] ?? '');
$back = url('post_edit', ['id' => $id] + ($ret !== '' ? ['ret' => $ret] : []) + (!empty($_GET['classic']) ? ['classic' => 1] : []));

/** حسابات المنشور المنشورة عليها فعلًا: تعديل المنشور كله يعيد نشرها، فلا يُسمح به */
$peLive = function (array $p): bool {
    foreach ((array)($p['platforms'] ?? []) as $pl) if (in_array((string)($pl['status'] ?? ''), ['published', 'publishing'], true) || !empty($pl['platformPostId'])) return true;
    return false;
};
/** بصمة ما يراه المستخدم: إن تغيّر المنشور بعد فتح الصفحة لا نحفظ فوق تعديل غيره */
$peVer = function (array $p): string {
    return substr(sha1(json_encode([(string)($p['status'] ?? ''), (string)($p['content'] ?? ''), (string)($p['scheduledFor'] ?? ''), ps_platforms($p), array_column(ps_media($p), 'url')])), 0, 16);
};
$peEditable = function (array $p) use ($peLive): bool { return in_array((string)($p['status'] ?? ''), ['draft', 'scheduled', 'failed', 'cancelled'], true) && !$peLive($p); };

if ($z && $id !== '' && $_SERVER['REQUEST_METHOD'] === 'GET' && empty($_GET['classic']) && can('posts.manage') && can('posts.create') && !isset(ps_pending()[$id])) {
    try { $pp0 = ps_own($z, $id); if (in_array((string)($pp0['status'] ?? ''), ['scheduled', 'draft'], true)) redirect(url('compose', ['edit' => $id] + ($ret !== '' ? ['ret' => $ret] : []))); } catch (Throwable $e) {}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $S = function (string $k): string { return is_string($_POST[$k] ?? null) ? str_replace("\r\n", "\n", (string)$_POST[$k]) : ''; };
    $action = $S('action');
    $need = ['update' => 'posts.manage', 'edit_published' => 'posts.manage', 'retry' => 'posts.manage', 'unpublish' => 'posts.manage', 'duplicate' => 'posts.create'][$action] ?? null;
    if (!$z || $id === '') { flash('error', t('تعذّر تنفيذ العملية: خدمة النشر غير مربوطة أو المنشور غير محدد.')); redirect(url('posts')); }
    if ($need === null) { flash('error', t('عملية غير معروفة. حدّث الصفحة وحاول مرة أخرى.')); redirect($back); }
    if (!can($need)) { flash('error', t('ليست لديك صلاحية لهذه العملية. اطلبها من مالك الشركة.')); redirect($back); }
    // منصة واحدة من منشور منشور: من منصات هذا المنشور نفسه، والحساب مسموح للعضو
    $target = function (array $p, array $can) use ($S): array {
        $pf = $S('platform'); $aid = $S('accountId');
        foreach ((array)($p['platforms'] ?? []) as $pl) {
            if ((string)($pl['platform'] ?? '') !== $pf || pub_acc_id($pl['accountId'] ?? '') !== $aid || $aid === '') continue;
            if (!acc_ok($aid)) throw new ZernioException(t('في هذا المنشور حساب لا تملك صلاحية إدارته.'));
            if (!in_array($pf, $can, true)) throw new ZernioException(t('هذه المنصة لا تتيح هذه العملية من هنا.'));
            if ((string)($pl['status'] ?? $p['status'] ?? '') !== 'published') throw new ZernioException(t('المنشور غير منشور على هذه المنصة الآن. حدّث الصفحة.'));
            return [$pf, $aid];
        }
        throw new ZernioException(t('هذه المنصة ليست ضمن المنشور. حدّث الصفحة.'));
    };
    Zernio::$noCache = true; // قرارات الكتابة على حالة المنشور الآن، لا على نسخة محفوظة
    @ignore_user_abort(true);
    try {
        if (!ps_lock('post:' . $id)) throw new ZernioException(t('هذا المنشور قيد عملية أخرى الآن. انتظر لحظات ثم حدّث الصفحة.'));
        // الكتابة الكاملة تحتاج كل حسابات المنشور؛ والعملية على منصة واحدة يُفحص حسابها وحده
        $p = ps_own($z, $id, in_array($action, ['update', 'retry'], true), $action === 'duplicate');
        if ($action !== 'duplicate' && isset(ps_pending()[$id])) throw new ZernioException(t('هذه المسودة تنتظر موافقة المدير. وافق عليها أو ارفضها من صفحة «الموافقات».'));
        $st = (string)($p['status'] ?? '');
        if ($action === 'update') {
            $content = trim($S('content'));
            $_SESSION['pe_old'] = ['id' => $id, 'content' => $content, 'when' => $S('when'), 'acc' => array_values(array_filter((array)($_POST['accounts'] ?? []), 'is_string')), 'custom' => array_filter((array)($_POST['custom'] ?? []), 'is_string')]; // لا يضيع ما كُتب إن رُفض الحفظ
            if (!$peEditable($p)) throw new ZernioException($peLive($p) ? t('نُشر هذا المنشور على منصة واحدة على الأقل، فتعديله كاملًا ينشره مرتين. عدّل كل منصة من بطاقتها، أو أعد المحاولة للمنصات الفاشلة.') : t('لا يمكن تعديل المنشور في حالته الحالية. حدّث الصفحة.'));
            if (!hash_equals($peVer($p), $S('ver'))) throw new ZernioException(t('تغيّر المنشور بعد أن فتحت الصفحة. راجع نسخته الحالية، وما كتبته محفوظ في النموذج.'));
            if (mb_strlen($content) > 10000) throw new ZernioException(t('النص أطول من 10000 حرف.'));
            $ids = array_values(array_unique($_SESSION['pe_old']['acc']));
            $byId = [];
            foreach (acc_filter($z->accounts(zernio_profile())) as $a) $byId[(string)$a['_id']] = $a;
            $okAcc = function (string $aid) use ($byId) { $a = $byId[$aid] ?? null; return $a && ($a['isActive'] ?? true) && empty($a['needsReconnection']); };
            $oldPl = [];
            foreach (ps_platforms($p) as $pl) $oldPl[$pl['accountId']] = $pl;
            $platforms = [];
            foreach ($ids as $aid) {
                if (!$okAcc($aid)) { if (isset($oldPl[$aid])) continue; throw new ZernioException(t('أحد الحسابات المختارة لم يعد متاحًا. حدّث الصفحة واختر الحسابات من جديد.')); }
                if (!isset($oldPl[$aid]) && in_array((string)$byId[$aid]['platform'], ['tiktok', 'youtube', 'pinterest'], true)) throw new ZernioException(t('%s يحتاج إعدادات لا توجد في هذه الصفحة. أضف الحساب من «منشور جديد».', platform_label((string)$byId[$aid]['platform'])));
                $item = $oldPl[$aid] ?? ['platform' => (string)$byId[$aid]['platform'], 'accountId' => $aid]; // إعدادات المنصة القديمة تبقى
                if (isset($_SESSION['pe_old']['custom'][$aid])) {
                    $c = trim(str_replace("\r\n", "\n", $_SESSION['pe_old']['custom'][$aid]));
                    if (mb_strlen($c) > 10000) throw new ZernioException(t('النص أطول من 10000 حرف.'));
                    if ($c === '') unset($item['customContent']); else $item['customContent'] = $c;
                }
                $platforms[] = $item;
            }
            foreach ($oldPl as $aid => $pl) if (!$okAcc((string)$aid)) $platforms[] = $pl; // حسابات تحتاج إعادة ربط لا تظهر في النموذج: تبقى كما هي
            $media = ps_media($p);
            if ($content === '' && !$media) throw new ZernioException(t('اكتب نص المنشور.'));
            if (!$platforms && $st !== 'draft') throw new ZernioException(t('اختر حسابًا واحدًا على الأقل.'));
            $payload = ['content' => $content, 'platforms' => $platforms, 'timezone' => site_timezone()];
            if ($media) $payload['mediaItems'] = $media; // التعديل الكامل يستبدل المنشور: الوسائط تُرسل من جديد
            $tz = new DateTimeZone(site_timezone()); $when = $S('when'); $now = new DateTime('now', $tz);
            if ($when !== '') {
                $dt = DateTime::createFromFormat('!Y-m-d\TH:i', $when, $tz);
                if (!$dt || $dt->format('Y-m-d\TH:i') !== $when) throw new ZernioException(t('اكتب تاريخًا ووقتًا صحيحين للنشر.'));
                if ($dt <= $now) throw new ZernioException(t('وقت النشر لازم يكون في المستقبل.'));
                $payload['scheduledFor'] = ps_utc($dt); $payload['isDraft'] = false;
            } elseif ($st === 'draft') $payload['isDraft'] = true; // مسودة بلا موعد تبقى مسودة
            elseif (!empty($p['scheduledFor']) && ($o = new DateTime((string)$p['scheduledFor'])) > $now) $payload['scheduledFor'] = ps_utc($o); // الموعد الحالي نفسه، وإلا ضاع مع الاستبدال
            elseif ($st === 'scheduled') throw new ZernioException(t('اختر موعد النشر.'));
            if (empty($payload['isDraft'])) {
                $names = array_values(array_unique(array_column($platforms, 'platform')));
                if ($me = mcp_post_media_errors(array_map(function ($m) { return (string)($m['type'] ?? 'image'); }, $media), $names)) throw new ZernioException(implode(' ', $me));
                try { $v = pub_validate_post($z, ['content' => $content, 'platforms' => $platforms] + ($media ? ['mediaItems' => $media] : [])); }
                catch (ZernioException $e) { throw new ZernioException(t('تعذّر فحص المنشور على حدود المنصات الآن، فلم يُحفظ. حاول بعد قليل.')); }
                if (empty($v['valid']) && !empty($v['errors'])) throw new ZernioException(implode(' · ', array_map(function ($x) { return trim(platform_label((string)($x['platform'] ?? '')) . ': ' . pub_err_text((string)($x['error'] ?? $x['message'] ?? '')), ': '); }, array_slice((array)$v['errors'], 0, 5))));
            }
            pub_update_post($z, $id, $payload, $p);
            unset($_SESSION['pe_old']);
            ps_log_edit('post.update', $id, ['platforms' => $platforms] + $p, $content, (string)($payload['scheduledFor'] ?? ''));
            $new = pub_get_post($z, $id);
            if (!empty($payload['scheduledFor']) && ps_blackout(new DateTime($payload['scheduledFor']))) flash('info', t('الموعد يقع في وقت منعت الشركة النشر فيه. غيّره إن لم تقصد ذلك.'));
            if (!empty($payload['scheduledFor']) && abs((int)strtotime((string)($new['scheduledFor'] ?? '')) - (int)strtotime($payload['scheduledFor'])) > 90) flash('error', t('حُفظ النص، لكن خدمة النشر أبقت الموعد القديم. راجع الموعد الظاهر في الصفحة.'));
            else flash('success', !empty($payload['scheduledFor']) ? t('حُفظت التعديلات. سيُنشر في %s.', fmt_date($payload['scheduledFor'], 'd/m/Y h:i A')) : t('تم حفظ التعديلات.'));
        } elseif ($action === 'edit_published') {
            $content = trim($S('content'));
            if ($content === '') throw new ZernioException(t('اكتب نص المنشور.'));
            if (mb_strlen($content) > 10000) throw new ZernioException(t('النص أطول من 10000 حرف.'));
            [$pf, $aid] = $target($p, pub_editable_platforms());
            if (!ps_fits($content, [$pf])) throw new ZernioException(t('النص أطول من حد %1$s (%2$s حرف)، فلم يُرسل شيء إلى المنصة.', platform_label($pf), ps_text_limits()[$pf]));
            foreach ((array)$p['platforms'] as $pl) if (pub_acc_id($pl['accountId'] ?? '') === $aid && trim((string)($pl['customContent'] ?? $p['content'] ?? '')) === $content) throw new ZernioException(t('لم تغيّر النص، فلم يُرسل شيء إلى المنصة.')); // في X كل تعديل منشور جديد
            if (ps_recent('post.edit_published', $id . ' ' . $pf . ' ' . $aid, 20)) throw new ZernioException(t('أُرسل تعديل قبل ثوانٍ. انتظر قليلًا ثم حدّث الصفحة.'));
            $lg = $id . ' ' . $pf . ' ' . $aid . ' ' . mb_substr($content, 0, 200);
            try { pub_edit_published($z, $id, $pf, $content, $aid); } catch (Throwable $e) { if (!ps_sure_fail($e)) { log_activity('post.edit_published', $lg); throw new ZernioException(t('لم يصل رد مؤكد من المنصة. راجع المنشور عليها قبل أن تعيد المحاولة حتى لا يتكرر.')); } throw $e; }
            log_activity('post.edit_published', $lg);
            flash('success', t('عُدّل المنشور على %s.', platform_label($pf)));
        } elseif ($action === 'retry') {
            $bad = array_filter((array)($p['platforms'] ?? []), function ($pl) { return ($pl['status'] ?? '') === 'failed'; });
            if (!in_array($st, ['failed', 'partial'], true) || (!$bad && $st !== 'failed')) throw new ZernioException(t('لا توجد منصة فاشلة في هذا المنشور الآن. حدّث الصفحة.'));
            if (ps_recent('post.retry', $id, 60)) throw new ZernioException(t('أُعيدت المحاولة قبل أقل من دقيقة. انتظر النتيجة حتى لا يُنشر مرتين.'));
            try { pub_retry_post($z, $id); } catch (Throwable $e) { if (!ps_sure_fail($e)) { log_activity('post.retry', $id); throw new ZernioException(t('لم يصل رد مؤكد من خدمة النشر، وقد تكون إعادة المحاولة بدأت. حدّث الصفحة بعد دقيقة قبل أن تعيدها.')); } throw $e; }
            log_activity('post.retry', $id);
            flash('success', t('أُعيدت المحاولة. تظهر النتيجة هنا خلال دقائق.'));
        } elseif ($action === 'unpublish') {
            [$pf, $aid] = $target($p, pub_unpublishable_platforms());
            pub_unpublish($z, $id, $pf, $aid);
            log_activity('post.unpublish', $id . ' ' . $pf . ' ' . $aid);
            flash('success', t('حُذف المنشور من %s.', platform_label($pf)));
        } else {
            if (ps_recent('post.duplicate', $id, 15)) throw new ZernioException(t('أُنشئت نسخة قبل ثوانٍ. تجدها في المسودات.'));
            try { $newId = ps_duplicate($z, $id); } catch (Throwable $e) { if (!ps_sure_fail($e)) { log_activity('post.duplicate', $id); throw new ZernioException(t('لم يصل رد مؤكد من خدمة النشر. راجع المسودات قبل أن تنسخ مرة أخرى.')); } throw $e; }
            log_activity('post.duplicate', $id);
            flash('success', t('أُنشئت نسخة جديدة كمسودة.'));
            if ($newId !== '') redirect(url('post_edit', ['id' => $newId] + ($ret !== '' ? ['ret' => $ret] : [])));
        }
    } catch (Throwable $ex) {
        flash('error', ps_err($ex));
        if ($ex instanceof ZernioException && (int)$ex->status === 404) redirect(url('posts'));
    }
    redirect($back);
}

$fxd = getenv('UI_FIXTURES'); $fx = $fxd && is_file($fxd . '/post_edit.json') ? json_decode((string)file_get_contents($fxd . '/post_edit.json'), true) : null;
$accNames = []; $accBad = [];
if ($fx && $id !== '') {
    $post = $fx['post']; $accounts = $fx['accounts'];
    foreach ($accounts as $a) $accNames[(string)$a['_id']] = (string)($a['displayName'] ?? $a['username'] ?? '');
} elseif ($z && $id !== '') {
    try {
        $post = ps_own($z, $id, false);
        try {
            foreach ($z->accounts(zernio_profile()) as $a) {
                $aid = (string)$a['_id']; $accNames[$aid] = (string)($a['displayName'] ?? $a['username'] ?? '');
                if (!($a['isActive'] ?? true) || !empty($a['needsReconnection'])) { $accBad[$aid] = 1; continue; }
                if (acc_ok($aid)) $accounts[] = $a;
            }
        } catch (ZernioException $ex) { flash('error', t('تعذّر جلب الحسابات الآن، فلا يمكن تعديل المنشور. تفاصيله ظاهرة، وحاول بعد قليل.')); $accounts = null; }
    } catch (Throwable $ex) {
        $apiError = ps_err($ex);
    }
}
$pend = $id !== '' && isset(ps_pending()[$id]);
$full = $post ? ps_allowed($post, true) : false;
$editable = $post && $accounts !== null && $peEditable($post) && !$pend && $full && can('posts.manage');
$ver = $post ? $peVer($post) : '';
$old = $_SESSION['pe_old'] ?? null; unset($_SESSION['pe_old']); if (!$old || $old['id'] !== $id || !$editable) $old = null;
$accounts = (array)$accounts;

render(t('تفاصيل المنشور'), 'posts', function () use ($z, $fx, $id, $post, $accounts, $accNames, $accBad, $apiError, $ret, $pend, $full, $editable, $ver, $old) {
    if (!$z && !$fx) { no_api_box(); return; }
    $pbBack = $ret !== '' ? $ret : url('posts');
    $bad = $id === '' ? t('لم يُحدَّد منشور.') : $apiError;
    if ($bad) { ?>
      <div class="ds-state ds-state--error"><div class="ds-state-ico"><?= ui_icon('alert', 'w-7 h-7') ?></div><h1 class="ds-state-title"><?= e(t('تعذّر فتح المنشور')) ?></h1><div class="ds-state-text"><?= e($bad) ?></div>
        <div class="ds-state-actions"><a class="btn-primary" href="<?= e($pbBack) ?>"><?= e(t('رجوع للمنشورات')) ?></a></div></div>
    <?php return; }
    $http = function ($u) { return preg_match('~^https?://~i', (string)$u) ? (string)$u : ''; };
    $status = (string)($post['status'] ?? '');
    [$label, $cls] = status_label($status);
    $selected = []; $hasFailed = $status === 'failed'; $customs = []; $hidden = [];
    foreach ((array)($post['platforms'] ?? []) as $pl) {
        $aid = pub_acc_id($pl['accountId'] ?? ''); $selected[] = $aid;
        if (($pl['status'] ?? '') === 'failed') $hasFailed = true;
        if (!empty($pl['customContent'])) $customs[$aid] = [(string)($pl['platform'] ?? ''), (string)$pl['customContent']];
        if (isset($accBad[$aid]) || !isset($accNames[$aid])) $hidden[] = platform_label((string)($pl['platform'] ?? '')) . (($accNames[$aid] ?? '') !== '' ? ' (' . $accNames[$aid] . ')' : '');
    }
    $selected0 = $selected; $content = (string)($post['content'] ?? ''); $whenVal = '';
    if (!empty($post['scheduledFor'])) {
        try { $wd = (new DateTime((string)$post['scheduledFor']))->setTimezone(new DateTimeZone(site_timezone())); if ($wd > new DateTime('now')) $whenVal = $wd->format('Y-m-d\TH:i'); } catch (Throwable $t) {} // موعد فات: الحقل فارغ حتى لا يُرفض الحفظ
    }
    if ($old) { $content = $old['content']; $whenVal = $old['when']; $selected = $old['acc']; foreach ($customs as $k => $c) if (isset($old['custom'][$k])) $customs[$k][1] = $old['custom'][$k]; }
    $media = (array)($post['mediaItems'] ?? []);
    $thumb = function (array $m, string $c) use ($http) { $u = $http($m['url'] ?? ''); if ($u === '') return ''; $ty = (string)($m['type'] ?? '');
        if ($ty === 'image' || $ty === 'gif') return '<img src="' . e($u) . '" class="' . $c . ' object-cover bg-ink-100" alt="' . e((string)($m['altText'] ?? t('صورة المنشور'))) . '" loading="lazy" referrerpolicy="no-referrer">';
        if ($ty === 'video') return '<video src="' . e($u) . '#t=0.5" class="' . $c . ' object-cover bg-ink-100" preload="metadata" muted playsinline aria-label="' . e(t('فيديو المنشور')) . '"></video>';
        return '<span class="' . $c . ' bg-ink-100 flex items-center justify-center text-xs text-ink-600">' . ui_icon('file', 'w-5 h-5') . '</span>'; };
    ?>
    <div class="ui-head">
      <div class="min-w-0">
        <a class="link text-sm" href="<?= e($pbBack) ?>"><?= is_rtl() ? '&rarr;' : '&larr;' ?> <?= e($ret !== '' && strpos($ret, 'posts') === false ? t('رجوع') : t('رجوع للمنشورات')) ?></a>
        <h1 class="mt-1 flex flex-wrap items-center gap-2"><?= e(t('تفاصيل المنشور')) ?> <span class="text-xs px-2 py-0.5 rounded-full font-semibold <?= $cls ?>" id="pe-st" data-st="<?= e($status) ?>"><?= e($label) ?></span></h1>
        <?php if (!empty($post['scheduledFor'])): ?><p><?= e(in_array($status, ['published', 'partial'], true) ? t('كان موعده:') : t('موعد النشر:')) ?> <bdi><?= e(fmt_date($post['scheduledFor'], 'd/m/Y h:i A')) ?></bdi> · <bdi dir="ltr"><?= e(site_timezone()) ?></bdi></p><?php endif; ?>
      </div>
      <div class="flex flex-wrap gap-2">
        <?php if (can('posts.create')): ?><form method="post" data-confirm="<?= e(t('ستُنشأ نسخة من هذا المنشور كمسودة. هل تتابع؟')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="duplicate">
          <button class="btn-ghost text-sm"><?= ui_icon('layers', 'w-4 h-4') ?> <?= e(t('انسخه كمسودة')) ?></button>
        </form><?php endif; ?>
        <?php if ($status === 'failed' && $editable && can('posts.create')): ?><a class="btn-ghost text-sm" href="<?= e(url('compose', ['edit' => $id] + ($ret !== '' ? ['ret' => $ret] : []))) ?>"><?= ui_icon('image', 'w-4 h-4') ?> <?= e(t('غيّر الصور أو الإعدادات في المحرر')) ?></a><?php endif; ?>
        <?php if ($hasFailed && !$pend && $full && can('posts.manage') && in_array($status, ['failed', 'partial'], true)): ?>
        <form method="post" data-confirm="<?= e(t('ستُعاد المحاولة على المنصات الفاشلة وحدها، وقد يظهر المنشور للجمهور فورًا. هل تتابع؟')) ?>">
          <?= csrf_field() ?><input type="hidden" name="action" value="retry">
          <button class="btn-primary text-sm"><?= ui_icon('refresh', 'w-4 h-4') ?> <?= e(t('أعد المحاولة للمنصات الفاشلة')) ?></button>
        </form>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($pend): ?><div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-3 flex flex-wrap items-center gap-2" role="status"><span class="flex-1"><?= e(t('هذه المسودة تنتظر موافقة المدير، فلا تُعدَّل من هنا.')) ?></span><a class="btn-ghost !py-1 text-sm" href="<?= e(url('approvals')) ?>"><?= e(t('افتح الموافقات')) ?></a></div>
    <?php elseif (!$full): ?><div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-3" role="status"><?= e(t('في هذا المنشور حساب لا تملك صلاحية إدارته، فهو للعرض. يمكنك إدارة المنصات المسموحة لك من بطاقاتها.')) ?></div><?php endif; ?>
    <?php if ($old): ?><div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 text-amber-900 text-sm p-3" role="status"><?= e(t('لم تُحفظ تعديلاتك بعد. ما كتبته موجود في النموذج أدناه.')) ?></div><?php endif; ?>

    <div class="grid lg:grid-cols-3 gap-6">
      <div class="lg:col-span-2 space-y-6 min-w-0">
        <?php if ($editable): ?>
        <form method="post" class="card p-5 space-y-4" id="pe-form">
          <?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="ver" value="<?= e($ver) ?>">
          <h2 class="font-bold text-ink-900"><?= e(t('تعديل المنشور قبل نشره')) ?></h2>
          <label class="block"><span class="label"><?= e(t('نص المنشور')) ?></span>
            <textarea <?= can('ai.use') ? 'data-ai="improve,hashtags,cta,hook,shorten,tone_formal,tone_friendly,tone_excited,tone_funny,translate_en,translate_ar,variants,three,thread,review,score,img_prompt"' : '' ?> name="content" id="pe-text" rows="7" maxlength="10000" class="input" dir="auto" aria-describedby="pe-lim"><?= e($content) ?></textarea></label>
          <div id="pe-lim" class="flex flex-wrap gap-1.5 -mt-2" aria-live="polite"></div>
          <?php foreach ($customs as $aid => [$cp, $cc]): if (isset($accBad[$aid]) || !isset($accNames[$aid])) continue; ?>
            <label class="block"><span class="label"><?= e(t('نص خاص بـ %s (يُنشر بدل النص الأساسي؛ أفرغه لاستخدام النص الأساسي)', platform_label($cp) . ($accNames[$aid] !== '' ? ' - ' . $accNames[$aid] : ''))) ?></span>
              <textarea name="custom[<?= e($aid) ?>]" data-cust="<?= e($aid) ?>" rows="3" maxlength="10000" class="input" dir="auto"><?= e($cc) ?></textarea></label>
          <?php endforeach; ?>
          <?php foreach ($accounts as $a): $aid = (string)$a['_id']; if (isset($customs[$aid]) || ps_custom_off((string)($a['platform'] ?? ''), $selected, $aid)) continue; $ov = (string)($old['custom'][$aid] ?? ''); $nm = platform_label((string)$a['platform']) . ' - ' . (string)($a['displayName'] ?? $a['username'] ?? ''); ?>
            <div data-cbox="<?= e($aid) ?>" hidden><button type="button" class="link text-sm" data-cadd<?= $ov !== '' ? ' hidden' : '' ?>><?= e(t('اكتب نصًا خاصًا بـ %s', $nm)) ?></button>
              <label class="block"<?= $ov === '' ? ' hidden' : '' ?>><span class="label"><?= e(t('نص خاص بـ %s (يُنشر بدل النص الأساسي؛ أفرغه لاستخدام النص الأساسي)', $nm)) ?></span>
              <textarea name="custom[<?= e($aid) ?>]" data-cust="<?= e($aid) ?>" rows="3" maxlength="10000" class="input" dir="auto"<?= $ov === '' ? ' disabled' : '' ?>><?= e($ov) ?></textarea></label></div>
          <?php endforeach; ?>
          <label class="block"><span class="label"><?= e(t('موعد النشر بتوقيت الشركة')) ?> (<bdi dir="ltr"><?= e(site_timezone()) ?></bdi>)</span>
            <input type="datetime-local" data-dp-now name="when" id="pe-when" value="<?= e($whenVal) ?>" class="input" dir="ltr" aria-describedby="pe-rel pe-wh"></label>
          <div class="flex flex-wrap items-center gap-1.5 -mt-2">
            <?php foreach (['h1' => t('بعد ساعة'), 'tm10' => t('غدًا 10 صباحًا'), 'tm19' => t('غدًا 7 مساءً'), 'w' => t('بعد أسبوع')] as $k => $l): ?><button type="button" data-w="<?= $k ?>" class="chip text-xs"><?= e($l) ?></button><?php endforeach; ?>
            <span id="pe-rel" class="text-xs ms-auto" aria-live="polite"></span>
          </div>
          <p class="text-xs text-ink-500" id="pe-wh"><?= e($status === 'draft' ? t('اتركه فارغًا ليبقى مسودة. وإن حددت موعدًا جُدول المنشور.') : ($status === 'scheduled' ? t('إن تركته فارغًا بقي الموعد الحالي.') : t('حدّد موعدًا لنشره فيه، أو احفظ التعديل ثم أعد المحاولة.'))) ?></p>
          <fieldset>
            <legend class="label"><?= e(t('الحسابات')) ?></legend>
            <?php if (!$accounts): ?><p class="text-sm text-ink-500"><?= e(t('لا توجد حسابات متاحة لك. اربط حسابًا أو اطلب الصلاحية من مالك الشركة.')) ?></p><?php endif; ?>
            <div class="grid sm:grid-cols-2 gap-2 mt-2">
              <?php foreach ($accounts as $a): $ns = ps_custom_off((string)($a['platform'] ?? ''), $selected0, (string)$a['_id']); ?>
                <label class="<?= $ns ? 'opacity-60 ' : '' ?>flex items-center gap-2 p-2 rounded-lg border border-ink-200 cursor-pointer has-[:checked]:border-brand-400 has-[:checked]:bg-brand-50/50 transition">
                  <input type="checkbox" name="accounts[]" value="<?= e($a['_id']) ?>" data-pl="<?= e($a['platform'] ?? '') ?>" data-nm="<?= e($a['displayName'] ?? $a['username'] ?? '') ?>" class="accent-brand-600" <?= $ns ? 'disabled' : (in_array((string)$a['_id'], $selected, true) ? 'checked' : '') ?>>
                  <?= avatar(acc_pic($a), $a['displayName'] ?? '', 'w-7 h-7') ?>
                  <span class="text-sm min-w-0"><?= e($a['displayName'] ?? $a['username'] ?? '') ?> · <span class="text-ink-500"><?= e(platform_label((string)($a['platform'] ?? ''))) ?></span><?php if ($ns): ?><small class="block text-ink-500"><?= e(t('يحتاج إعدادات خاصة: أضفه من المحرر.')) ?></small><?php endif; ?></span>
                </label>
              <?php endforeach; ?>
            </div>
            <?php if ($hidden): ?><p class="text-xs text-amber-800 mt-2"><?= e(t('حسابات في المنشور تحتاج إعادة ربط، وستبقى فيه كما هي: %s', implode(is_rtl() ? '، ' : ', ', $hidden))) ?></p><?php endif; ?>
          </fieldset>
          <div class="flex items-center gap-3 pt-2 border-t border-ink-100"><span id="pe-dirty" class="text-xs text-amber-700 me-auto" style="display:none">● <?= e(t('توجد تعديلات غير محفوظة')) ?></span><button class="btn-primary ms-auto" id="pe-save"><?= e(t('احفظ التعديلات')) ?></button></div>
        </form>
        <div class="card p-5">
          <div class="flex items-center justify-between mb-3"><h2 class="font-bold text-ink-900"><?= e(t('معاينة')) ?></h2><span class="text-[11px] text-ink-500"><?= e(t('تقريبية')) ?></span></div>
          <div class="max-w-md rounded-2xl border border-ink-200 overflow-hidden">
            <div class="flex items-center gap-2 p-3"><span id="pe-pav" class="w-9 h-9 rounded-full bg-brand-100 text-brand-700 font-bold flex items-center justify-center" aria-hidden="true"></span>
              <div><div class="text-sm font-semibold text-ink-900" id="pe-pnm"></div><div id="pe-pwhen" class="text-[11px] text-ink-500"></div></div></div>
            <div id="pe-prev" class="px-3 pb-3 text-sm text-ink-900 whitespace-pre-line break-words" dir="auto"></div>
            <?php if ($media) echo $thumb((array)$media[0], 'w-full max-h-80'); ?>
          </div>
        </div>
        <?php else: ?>
        <div class="card p-5">
          <h2 class="font-bold text-ink-900 mb-2"><?= e(t('نص المنشور')) ?></h2>
          <p class="text-sm text-ink-800 whitespace-pre-line break-words" dir="auto"><?= e($content !== '' ? $content : t('بلا نص')) ?></p>
          <?php if ($status === 'publishing'): ?><p class="text-sm text-amber-700 mt-3" role="status"><?= e(t('المنشور قيد النشر الآن. تتحدث الصفحة تلقائيًا حتى يكتمل.')) ?></p><?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($media): ?>
        <div class="card p-5">
          <h2 class="font-bold text-ink-900 mb-3"><?= e(t('الصور والفيديو')) ?> <span class="text-xs font-normal text-ink-500">(<?= count($media) ?>)</span></h2>
          <div class="flex flex-wrap gap-2">
            <?php foreach ($media as $m): $u = $http($m['url'] ?? ''); if ($u === '') continue; ?>
              <a href="<?= e($u) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e(t('افتح الملف في تبويب جديد')) ?>"><?= $thumb((array)$m, 'w-24 h-24 rounded-lg') ?></a>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>

      <div class="space-y-4">
        <h2 class="font-bold text-ink-900"><?= e(t('الحالة على كل منصة')) ?></h2>
        <?php foreach ((array)($post['platforms'] ?? []) as $pl):
            $plat = (string)($pl['platform'] ?? '');
            $accId = pub_acc_id($pl['accountId'] ?? '');
            $plStatus = (string)($pl['status'] ?? $status);
            [$pLabel, $pCls] = $plStatus === 'pending' ? ($status === 'scheduled' ? status_label('scheduled') : [t('قيد الانتظار'), 'bg-gray-100 text-gray-700']) : status_label($plStatus);
            $act = $plStatus === 'published' && can('posts.manage') && !$pend && $accId !== '' && acc_ok($accId);
            $link = $http($pl['platformPostUrl'] ?? '');
            ?>
          <div class="card p-4 space-y-2">
            <div class="flex items-center gap-2 flex-wrap">
              <?= platform_icon($plat, 'w-4 h-4', 'color') ?><span class="font-semibold text-sm"><?= e(platform_label($plat)) ?></span>
              <?php if (($accNames[$accId] ?? '') !== ''): ?><span class="text-xs text-ink-500"><?= e($accNames[$accId]) ?></span><?php endif; ?>
              <span class="ms-auto text-xs px-2 py-0.5 rounded-full font-semibold <?= $pCls ?>"><?= e($pLabel) ?></span>
            </div>
            <?php if (isset($accBad[$accId])): ?><p class="text-xs text-amber-800"><?= e(t('الحساب يحتاج إعادة ربط.')) ?> <?php if (can('accounts.view')): ?><a class="link" href="<?= e(url('accounts')) ?>"><?= e(t('الحسابات المربوطة')) ?></a><?php endif; ?></p><?php endif; ?>
            <?php if ($link !== ''): ?><a class="link text-sm" href="<?= e($link) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('افتح المنشور على المنصة')) ?></a><?php endif; ?>
            <?php if (!empty($pl['publishedAt'])): ?><p class="text-xs text-ink-500"><?= e(t('نُشر في:')) ?> <bdi><?= e(fmt_date($pl['publishedAt'], 'd/m/Y h:i A')) ?></bdi></p><?php endif; ?>
            <?php if (!empty($pl['errorMessage'])): ?><div class="text-xs text-red-700 bg-red-50 rounded-lg p-2" dir="auto"><?= e(pub_err_text((string)$pl['errorMessage'])) ?><?php if (($fh = ps_fail_hint((string)$pl['errorMessage'])) !== ''): ?><p class="mt-1 text-ink-700"><?= e($fh) ?></p><?php endif; ?></div><?php endif; ?>
            <?php if (!$editable && !empty($pl['customContent'])): ?><p class="text-xs text-ink-600" dir="auto"><?= e(t('نص خاص بهذه المنصة:')) ?> <?= e(mb_substr((string)$pl['customContent'], 0, 200)) . (mb_strlen((string)$pl['customContent']) > 200 ? '…' : '') ?></p><?php endif; ?>
            <?php if (!$editable && ($xs = ps_extra_lines((array)($pl['platformSpecificData'] ?? [])))): ?><dl class="text-xs text-ink-600 space-y-0.5"><?php foreach ($xs as [$xl, $xv]): ?><div><dt class="inline font-semibold"><?= e($xl) ?>:</dt> <dd class="inline break-words" dir="auto"><?= e($xv) ?></dd></div><?php endforeach; ?></dl><?php endif; ?>
            <?php if ($act && in_array($plat, pub_editable_platforms(), true)): ?>
              <details>
                <summary class="text-sm link cursor-pointer"><?= e(t('عدّل النص المنشور')) ?></summary>
                <form method="post" class="mt-2 space-y-2" data-confirm="<?= e($plat === 'twitter' ? t('سيُنشر النص المعدَّل على X كمنشور جديد برقم جديد. هل تتابع؟') : t('يظهر التعديل على المنصة فورًا. هل تتابع؟')) ?>">
                  <?= csrf_field() ?><input type="hidden" name="action" value="edit_published">
                  <input type="hidden" name="platform" value="<?= e($plat) ?>"><input type="hidden" name="accountId" value="<?= e($accId) ?>">
                  <textarea <?= can('ai.use') ? 'data-ai="improve,shorten,hashtags,translate_en,translate_ar"' : '' ?> name="content" rows="4" maxlength="10000" required class="input" dir="auto" data-lim="<?= e($plat) ?>" aria-label="<?= e(t('النص على %s', platform_label($plat))) ?>"><?= e(!empty($pl['customContent']) ? $pl['customContent'] : ($post['content'] ?? '')) ?></textarea>
                  <p class="text-xs" data-limn role="status"></p>
                  <?php if ($plat === 'twitter'): ?><p class="text-xs text-amber-700"><?= e(t('التعديل على X يُنشئ منشورًا جديدًا برقم جديد.')) ?></p><?php endif; ?>
                  <button class="btn-primary text-sm"><?= e(t('احفظ على المنصة')) ?></button>
                </form>
              </details>
            <?php endif; ?>
            <?php if ($act && in_array($plat, pub_unpublishable_platforms(), true)): ?>
              <form method="post" data-confirm="<?= e(t('سيُحذف المنشور نهائيًا من %s ولا يمكن استرجاعه. هل أنت متأكد؟', platform_label($plat))) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="unpublish">
                <input type="hidden" name="platform" value="<?= e($plat) ?>"><input type="hidden" name="accountId" value="<?= e($accId) ?>">
                <button class="text-sm text-red-600 hover:bg-red-50 px-3 py-1.5 rounded-lg"><?= e(t('احذفه من المنصة')) ?></button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php if (empty($post['platforms'])): ?><p class="text-sm text-ink-500"><?= e(t('لم تُحدَّد حسابات لهذا المنشور بعد.')) ?></p><?php endif; ?>
      </div>
    </div>
    <script src="assets/wall-clock.js?v=<?= asset_v('assets/wall-clock.js') ?>"></script>
    <script<?= csp_nz() ?>>window.PEX = <?= json_encode(['tz' => site_timezone(), 'lim' => ps_text_limits(), 'dirty' => (bool)$old, 'draft' => $status === 'draft',
        'names' => array_combine(array_keys(platform_icons()), array_map('platform_label', array_keys(platform_icons()))),
        't' => ['tags' => t('%s هاشتاج'), 'many' => t('إنستغرام يقبل 30 هاشتاجًا على الأكثر'), 'past' => t('هذا الموعد مضى'), 'in' => t('بعد %s'), 'd' => t('يوم/أيام'), 'h' => t('ساعة'), 'm' => t('دقيقة'), 'none' => $status === 'draft' ? t('مسودة بلا موعد') : t('بلا موعد جديد'), 'saving' => t('جارٍ الحفظ…'), 'slow' => t('ما زال المنشور قيد النشر. نعيد الفحص كل دقيقتين.'), 'noacc' => t('اختر حسابًا واحدًا على الأقل.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <script src="assets/post-edit.js?v=<?= asset_v('assets/post-edit.js') ?>"></script>
    <?php
}, ['hideTitle' => true]);
