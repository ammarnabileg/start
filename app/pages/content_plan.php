<?php
/* خطة المحتوى بالذكاء الاصطناعي - الخطوة 1: معالج (هدف، عدد، صور مرجعية) ← توليد على مراحل محفوظة
   الخطوة 2: مراجعة واعتماد ← المعتمد يروح «مخزون المحتوى» */
$wid = (int)ws('id');
$J = function (array $d, int $c = 200) { $li = (int)($_POST['li'] ?? 0); if ($li > 0 && is_array($d['log'] ?? null)) { $d['log'] = array_values(array_filter($d['log'], function ($x) use ($li) { return (int)($x['i'] ?? 0) > $li; })); $d['lp'] = 1; } /* السجل: الجديد وحده */ http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)); };
$pq = $_GET['plan'] ?? $_POST['plan'] ?? ''; $pOk = $pq === '' || (is_scalar($pq) && preg_match('/^\d{1,10}$/', (string)$pq)); $pid = $pOk ? (int)$pq : 0; // «1x» ليس رقم خطة

$gone = null; // خطة غير موجودة أو صيغة تصدير غير معروفة: رسالة ورابط القائمة بدل معالج الإنشاء
if ((!$pOk || ($pid && !cpl_plan($pid))) && $_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(404); $gone = t('الخطة غير موجودة. ربما حُذفت أو تخص شركة أخرى.'); }
elseif (isset($_GET['export']) && (!$pid || !in_array($_GET['export'], isset($_GET['item']) ? ['xlsx', 'csv', 'html', 'pdf'] : ['xlsx', 'csv', 'html'], true))) { http_response_code(400); $gone = t('صيغة التصدير غير معروفة. المتاح: Excel وCSV وHTML.'); }
if (!$gone && ($_GET['export'] ?? '') === 'pdf') { // شرائح منشور واحد: ملف PDF للينكدإن
    $it = cpl_item((int)($_GET['item'] ?? 0)); $fs = $it && $it['plan_id'] === $pid ? cfl_images($it) : [];
    if (!$fs) { http_response_code(404); $gone = t('لا توجد صور شرائح جاهزة لهذا المنشور.'); }
    else { $fn = preg_replace('/[^\p{L}\p{N}_-]+/u', '-', mb_substr((string)($it['topic']['title'] ?? ''), 0, 80)) ?: 'carousel'; $pdf = cfl_pdf($fs); header('Content-Type: application/pdf'); header('Content-Length: ' . strlen($pdf)); header('Content-Disposition: attachment; filename="carousel-' . (int)$it['seq'] . '.pdf"; filename*=UTF-8\'\'' . rawurlencode(trim($fn, '-') . '.pdf')); exit($pdf); }
}
if (!$gone && isset($_GET['export']) && ($p = cpl_plan($pid))) {
    $items = array_values(array_filter(cpl_items($pid), function ($i) { return $i['linkedin'] !== null && $i['status'] !== 'rejected'; })); log_activity('content_plan.export', '#' . $pid . ' ' . (string)$_GET['export']);
    $fn = preg_replace('/[^\p{L}\p{N}_-]+/u', '-', (string)$p['name']) ?: 'content-plan';
    $dl = function (string $ext) use ($fn) { header('Content-Disposition: attachment; filename="content-plan.' . $ext . '"; filename*=UTF-8\'\'' . rawurlencode($fn . '.' . $ext)); }; // الاسم العربي بصيغة RFC 5987
    if ($_GET['export'] === 'xlsx') {
        $all = array_values(array_filter(cpl_items($pid), function ($i) { return $i['linkedin'] !== null; })); // كل الحالات: يمكن تغيير الحالة من الملف
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'); $dl('xlsx');
        exit(cpl_export_xlsx($p, $all));
    }
    if ($_GET['export'] === 'csv') {
        header('Content-Type: text/csv; charset=utf-8'); $dl('csv');
        $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF");
        fputcsv($o, array_merge(array_map(function ($k) { return cpl_xlsx_cols()[$k]; }, ['seq', 'topic', 'angle', 'category', 'status', 'linkedin', 'x', 'headline', 'image_prompt', 'video_prompt']), [t('الكاروسيل')]), ',', '"', '');
        foreach (array_values(array_filter(cpl_items($pid), function ($i) { return $i['linkedin'] !== null; })) as $i) fputcsv($o, array_map(function ($v) { return is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) && !preg_match('/^[+-]?\d+(\.\d+)?$/', $v) ? "'" . $v : $v; }, [$i['seq'], $i['topic']['title'] ?? '', $i['topic']['angle'] ?? '', cpl_categories()[$i['topic']['category'] ?? ''] ?? ($i['topic']['category'] ?? ''), cpl_status_label((string)$i['status']), $i['linkedin'], $i['x'], $i['headline'], $i['image_prompt'], $i['video_prompt'],
            implode("\n", array_map(function ($s) { return $s['role'] . ': ' . $s['title'] . ' - ' . $s['body']; }, $i['carousel']))]), ',', '"', ''); // خلية تبدأ بـ = أو + أو - أو @ تُنفَّذ كصيغة في Excel
        exit;
    }
    header('Content-Type: text/html; charset=utf-8'); $dl('html');
    exit(cpl_export_html($p, $items));
}

$mine = function (array $p): bool { return can('posts.manage') || (int)$p['user_id'] === (int)(current_user()['id'] ?? 0); }; // للعرض فقط: الخادم يفحص عند كل أمر
$planRow = function (array $p) use ($mine): void { $st = ['generating' => [t('جارٍ التوليد'), 'badge-amber'], 'paused' => [t('متوقفة'), 'badge-amber'], 'review' => [t('جاهزة للمراجعة'), 'badge-green'], 'done' => [t('مكتملة'), ''], 'topics' => [t('أفكار بانتظار مراجعتك'), 'badge-amber']][$p['status']] ?? [t('غير معروفة'), '']; if ($p['status'] === 'review' && (int)$p['cnt'] > 0 && (int)$p['approved'] >= (int)$p['cnt']) $st = [t('معتمدة كلها'), 'badge-green']; ?>
      <div class="flex flex-wrap items-center gap-3 px-4 py-3 hover:bg-ink-50" data-plan="<?= (int)$p['id'] ?>">
        <a href="<?= e(url('content_plan', ['plan' => $p['id']])) ?>" class="min-w-0 flex-1 cpl-pn"><b class="block truncate text-ink-900" data-pname><?= e($p['name']) ?></b><span class="text-xs text-ink-500" dir="ltr"><?= e(fmt_date((string)$p['created_at'], 'd/m/Y H:i')) ?></span></a>
        <span class="text-xs text-ink-500"><?= e(t('%s من %s جاهز', (int)$p['ready'], (int)$p['cnt'])) ?> · <?= e(t('%s معتمد', (int)$p['approved'])) ?></span>
        <span class="badge <?= $st[1] ?>"><?= e($st[0]) ?></span>
        <div class="flex items-center gap-1 shrink-0">
          <?php if ($mine($p)): ?><button type="button" data-prename class="p-1.5 rounded-lg text-ink-400 hover:bg-ink-100 hover:text-ink-700" title="<?= e(t('تعديل الاسم')) ?>" aria-label="<?= e(t('تعديل الاسم')) ?>"><?= ui_icon('pencil', 'w-4 h-4') ?></button><?php endif; if (can('posts.manage')): ?>
          <button type="button" data-predel class="p-1.5 rounded-lg text-ink-400 hover:bg-rose-50 hover:text-rose-600" title="<?= e(t('حذف الخطة')) ?>" aria-label="<?= e(t('حذف الخطة')) ?>"><?= ui_icon('trash', 'w-4 h-4') ?></button><?php endif; ?>
        </div>
      </div>
<?php };
if (($_GET['ajax'] ?? '') === 'plans') { $off = max(0, (int)($_GET['off'] ?? 0)); [$pr, $pt] = cpl_plans_find(mb_substr(is_string($_GET['q'] ?? '') ? (string)($_GET['q'] ?? '') : '', 0, 100), $off); ob_start(); foreach ($pr as $p) $planRow($p); $J(['ok' => true, 'html' => ob_get_clean(), 'n' => count($pr), 'total' => $pt]); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($_POST as $pv) if (is_array($pv)) $J(['ok' => false, 'error' => t('إحدى الخانات وصلت بصيغة غير صحيحة. حدّث الصفحة وأعد المحاولة.')], 422); // كل خانات هذه الصفحة نصوص
    $a = (string)($_POST['action'] ?? '');
    if (in_array($a, ['create', 'fitfield', 'topicswap', 'genposts', 'gen', 'regen', 'refield', 'redesign', 'resume'], true) && !can('ai.use')) $J(['ok' => false, 'error' => t('لا تملك صلاحية استخدام الذكاء الاصطناعي. اطلبها من مالك الشركة.')], 403);
    if (in_array($a, ['set', 'import', 'retxt_all'], true) && !can('posts.manage')) $J(['ok' => false, 'error' => t('اعتماد المنشورات ورفضها واستيراد الملفات متاح لمن يملك صلاحية إدارة المنشورات.')], 403);
    if ($a === 'delete' && !can('posts.manage')) $J(['ok' => false, 'error' => t('حذف الخطط متاح لمن يملك صلاحية إدارة المنشورات.')], 403);
    // منشور من هذه الخطة يصح تعديله الآن. المجدول والمنشور وما في الطابور لا يُمس
    $need = function (bool $pending = false, bool $any = false) use ($J, $pid): array {
        $it = cpl_item((int)($_POST['id'] ?? 0)); if (!$it || $it['plan_id'] !== $pid) $J(['ok' => false, 'error' => t('المنشور غير موجود. حدّث الصفحة.')], 404);
        if (!$any && !cpl_editable($it, $pending)) $J(['ok' => false, 'error' => $it['status'] === 'pending' ? t('المنشور قيد الكتابة الآن. انتظر حتى تكتمل.') : t('لا يمكن تعديل منشور جُدول أو نُشر.')], 403);
        return $it;
    };
    try {
        if ($a === 'ref') { $rk = $wid . '|' . (int)(current_user()['id'] ?? 0); if (throttle_count('cplref', $rk, 60) >= 60) $J(['ok' => false, 'error' => t('رفعت 60 صورة مرجعية خلال ساعة. حاول بعد قليل.')], 429);
            $out = []; $bad = 0; $f = $_FILES['files'] ?? null;
            if ($f && is_array($f['name'])) foreach ($f['name'] as $i => $n) {
                if ($i >= 12 || throttle_count('cplref', $rk, 60) >= 60) break; throttle_hit('cplref', $rk);
                if (!is_uploaded_file((string)$f['tmp_name'][$i]) || strpos((string)@mime_content_type((string)$f['tmp_name'][$i]), 'image/') !== 0) { $bad++; continue; } // غير الصور لا تُحفظ في المكتبة
                $row = media_store_upload($wid, ['name' => $n, 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]], 'References');
                if (media_kind((string)$row['mime']) !== 'image') { $bad++; continue; }
                $out[] = ['id' => (int)$row['id'], 'thumb' => url('media', ['file' => $row['id'], 'thumb' => 1]), 'full' => url('media', ['file' => $row['id']])];
            }
            if (!$out) $J(['ok' => false, 'error' => t('لم تُرفع أي صورة. ارفع صورًا بصيغة JPG أو PNG أو WebP وبحجم أصغر.')], 422);
            $J(['ok' => true, 'items' => $out, 'bad' => $bad, 'more' => $f && is_array($f['name']) && count($f['name']) > 12]);
        }
        $wzK = 'cpl_wiz_' . $wid . '_' . (int)(current_user()['id'] ?? 0);
        if ($a === 'wizdraft') { $d0 = (string)($_POST['data'] ?? ''); $dj = json_decode($d0, true); // ما لا يصلح حفظه لا يمحو المسودة السابقة
            if (strlen($d0) > 30000) $J(['ok' => false, 'error' => t('النص طويل، فلم نحفظ مسودته على الخادم. يبقى محفوظًا في هذا المتصفح وحده.')], 413);
            if ($d0 !== '' && !is_array($dj)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 422);
            if (is_array($dj)) $dj['_at'] = time(); save_setting($wzK, is_array($dj) ? json_encode($dj, JSON_UNESCAPED_UNICODE) : ''); $J(['ok' => true]); }
        if ($a === 'fromplan') { $sp = cpl_plan((int)($_POST['src'] ?? 0)); if (!$sp) $J(['ok' => false, 'error' => t('الخطة غير موجودة.')], 404); $J(['ok' => true, 's' => cwz_from_plan($sp)]); }
        if ($a === 'favsave') { $fd = json_decode((string)($_POST['data'] ?? ''), true); $J(['ok' => true, 'favs' => cwz_fav_save($wid, (int)(current_user()['id'] ?? 0), (string)($_POST['name'] ?? ''), is_array($fd) ? $fd : [])]); }
        if ($a === 'favdel') { $fu = (int)(current_user()['id'] ?? 0); $fv = array_values(array_filter(cwz_favs($wid, $fu), function ($x) { return $x['n'] !== (string)($_POST['name'] ?? ''); })); save_setting('cpl_favs_' . $wid . '_' . $fu, json_encode($fv, JSON_UNESCAPED_UNICODE)); $J(['ok' => true, 'favs' => $fv]); }
        if ($a === 'create') { $c0 = json_decode((string)($_POST['data'] ?? '{}'), true); if (is_array($c0) && array_key_exists('count', $c0) && (!is_scalar($c0['count']) || !preg_match('/^\d+$/', trim((string)$c0['count'])) || (int)$c0['count'] < 1)) $J(['ok' => false, 'error' => t('اكتب عدد المنشورات: رقم صحيح من 1 إلى %s.', CPL_MAX)], 422);
            if ((int)((json_decode((string)($_POST['data'] ?? '{}'), true) ?: [])['count'] ?? 0) > CPL_MAX) $J(['ok' => false, 'error' => t('الحد الأقصى %s منشور في الخطة الواحدة. قسّم الحملة إلى أكثر من خطة.', CPL_MAX)], 422); $dh = md5((string)($_POST['data'] ?? ''));
            foreach (['goal' => [3000, t('هدف المحتوى')], 'audience' => [1500, t('الجمهور المستهدف')], 'about' => [1500, t('نبذة عن الشركة')], 'avoid' => [600, t('تجنّب')]] as $k => $mx) if (is_array($c0) && is_string($c0[$k] ?? null) && mb_strlen(trim($c0[$k])) > $mx[0]) $J(['ok' => false, 'error' => t('خانة «%s» أطول من %s حرف. اختصرها ثم أعد المحاولة.', $mx[1], $mx[0])], 422); // لا نقص نص المستخدم بصمت
            // طلبان بالبيانات نفسها، ولو من جهازين: خطة واحدة. رقم الطلب من المعالج يغطي ضياع الرد مهما طال
            $me = (int)(current_user()['id'] ?? 0); $lcK = 'cpl_last_' . $wid . '_' . $me; $rid = mb_substr((string)($_POST['rid'] ?? ''), 0, 40); $lk = db()->prepare('SELECT GET_LOCK(?, 15)'); $lk->execute(['cpl_new_' . $wid . '_' . $me]);
            if ((int)$lk->fetchColumn() !== 1) $J(['ok' => false, 'error' => t('طلب سابق لإنشاء الخطة ما زال قيد التنفيذ. انتظر لحظات ثم حدّث الصفحة.')], 409);
            $lq = db()->prepare('SELECT value FROM settings WHERE name = ?'); $lq->execute([$lcK]); $lc = (array)json_decode((string)$lq->fetchColumn(), true); // من القاعدة مباشرة: الإعدادات المقروءة قبل القفل قد تكون أقدم
            if (($lc['h'] ?? '') === $dh && (time() - (int)($lc['t'] ?? 0) < 60 || ($rid !== '' && $rid === ($lc['rid'] ?? ''))) && cpl_plan((int)($lc['id'] ?? 0))) $J(['ok' => true, 'id' => (int)$lc['id'], 'url' => url('content_plan', ['plan' => (int)$lc['id']])]);
            if (($rc = cpl_run_cap()) !== '') $J(['ok' => false, 'error' => $rc], 429);
            $id = cpl_create(json_decode((string)($_POST['data'] ?? '{}'), true) ?: []); $np = cpl_plan($id); if ($np) { $dq = db()->prepare('SELECT COUNT(*) FROM cp_plans WHERE workspace_id = ? AND name = ? AND id <> ?'); $dq->execute([$wid, (string)$np['name'], $id]); $dn = (int)$dq->fetchColumn(); if ($dn) db()->prepare('UPDATE cp_plans SET name = ? WHERE id = ?')->execute([mb_substr((string)$np['name'], 0, 140) . ' (' . ($dn + 1) . ')', $id]); }
            save_setting($lcK, json_encode(['h' => $dh, 'rid' => $rid, 't' => time(), 'id' => $id])); save_setting($wzK, ''); db()->prepare('DELETE FROM settings WHERE name = ?')->execute([$wzK]); log_activity('content_plan.create', '#' . $id . ' ' . mb_substr((string)($np['name'] ?? ''), 0, 80) . ' · ' . (int)($np['cnt'] ?? 0)); $J(['ok' => true, 'id' => $id, 'url' => url('content_plan', ['plan' => $id])]); }
        if ($a === 'fitfield') { $fk = $wid . '|' . (int)(current_user()['id'] ?? 0); if (throttle_count('cplfit', $fk, 60) >= 60) $J(['ok' => false, 'error' => t('وصلت إلى حد التصحيح: %s مرة في الساعة. حاول بعد قليل.', 60)], 429); throttle_hit('cplfit', $fk); $fv = $_POST['text'] ?? ''; session_write_close(); @set_time_limit(90); $J(['ok' => true, 'text' => cwz_fit((string)($_POST['field'] ?? ''), is_string($fv) ? $fv : '')]); }
        $p = cpl_plan($pid); if (!$p) $J(['ok' => false, 'error' => t('الخطة غير موجودة.')], 404);
        if (in_array($a, ['rename', 'topicsave', 'topicadd', 'topicorder', 'topicswap', 'topicsdel', 'deltopic', 'undeltopic', 'pause', 'resume', 'stop', 'skip', 'genposts', 'gen', 'regen', 'unregen', 'refield', 'redesign', 'save', 'usefmt', 'logo', 'retxt', 'savecanvas', 'itemrefs'], true) && !cpl_mine($p)) $J(['ok' => false, 'error' => t('هذه الخطة أنشأها زميل لك. يعدّلها هو أو من يملك صلاحية إدارة المنشورات.')], 403);
        if (in_array($a, ['resume', 'genposts', 'regen', 'gen', 'refield'], true)) $p = cpl_adopt($p);
        if (in_array($a, ['resume', 'genposts'], true) && (int)$p['user_id'] === (int)(current_user()['id'] ?? 0) && ($rc = cpl_run_cap($pid)) !== '') $J(['ok' => false, 'error' => $rc], 429);
        $lgI = function (array $it, string $x = '') use ($pid) { log_activity('content_plan.edit', '#' . $pid . ' · ' . (int)$it['seq'] . ($x !== '' ? ' · ' . $x : '')); }; $lgG = function (string $x) use ($pid) { log_activity('content_plan.gen', '#' . $pid . ' · ' . $x); }; // أي خطة وأي منشور وماذا تغيّر
        if ($a === 'rename') { $nm = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 150); if ($nm === '') $J(['ok' => false, 'error' => t('اكتب اسمًا للخطة.')], 422); $dq = db()->prepare('SELECT COUNT(*) FROM cp_plans WHERE workspace_id = ? AND name = ? AND id <> ?'); $dq->execute([$wid, $nm, $pid]); if ($dq->fetchColumn()) $J(['ok' => false, 'error' => t('توجد خطة أخرى بهذا الاسم. اختر اسمًا مختلفًا.')], 422); db()->prepare('UPDATE cp_plans SET name = ? WHERE id = ?')->execute([$nm, $pid]); if ($nm !== (string)$p['name']) log_activity('content_plan.rename', '#' . $pid . ' ' . mb_substr((string)$p['name'], 0, 60) . ' ← ' . mb_substr($nm, 0, 60)); $J(['ok' => true, 'name' => $nm]); }
        if ($a === 'step') { if (!can('ai.use')) $J(['ok' => true, 'busy' => true] + cpl_status($p)); /* بلا صلاحية الذكاء: متابعة فقط، والتوليد يكمل في الخلفية */ session_write_close(); ignore_user_abort(true); /* النت فصل وسط الخطوة: الدفعة تكمل وتتحفظ */ $J(['ok' => true] + cpl_step($pid)); }
        if ($a === 'status') { session_write_close(); $J(['ok' => true] + cpl_status($p)); }
        if ($a === 'cost') { if (!can('posts.manage') && !can('settings.manage')) $J(['ok' => false, 'error' => t('التكلفة متاحة لمن يدير المنشورات أو الإعدادات.')], 403); session_write_close(); $J(['ok' => true, 'cost' => cpl_cost($pid)]); }
        if ($a === 'pause') { if ($p['status'] !== 'generating') $J(['ok' => false, 'error' => t('لا يوجد توليد جارٍ لإيقافه. حدّث الصفحة.')], 409); log_activity('content_plan.pause', '#' . $pid . ' ' . mb_substr((string)$p['name'], 0, 80)); save_setting('cpl_hold_' . $pid, '1'); cpl_log($pid, note('إيقاف مؤقت. اضغط «استئناف» لتكمل من نفس النقطة.'), 'warn'); $J(['ok' => true] + cpl_status(cpl_plan($pid))); }
        if ($a === 'skip') { $it = $need(true, true); $on = !empty($_POST['on']);
            if ($on && $it['linkedin'] === null) db()->prepare('UPDATE cp_items SET status = "skipped" WHERE id = ?')->execute([$it['id']]);
            elseif ($on && $it['status'] === 'pending') db()->prepare('UPDATE cp_items SET status = "draft", fix_tries = 2 WHERE id = ?')->execute([$it['id']]); // إلغاء إعادة الكتابة: يبقى النص الحالي
            elseif (!$on && $it['status'] === 'skipped') db()->prepare('UPDATE cp_items SET status = "pending" WHERE id = ?')->execute([$it['id']]);
            db()->prepare('UPDATE cp_jobs SET status = ? WHERE item_id = ? AND status = ?')->execute($on ? ['skipped', $it['id'], 'queued'] : ['queued', $it['id'], 'skipped']);
            cpl_log($pid, $on ? note('تخطّي المنشور %s.', $it['seq']) : note('إرجاع المنشور %s للطابور.', $it['seq']));
            $J(['ok' => true] + cpl_status(cpl_plan($pid))); }
        if ($a === 'resume') { save_setting('cpl_hold_' . $pid, ''); cpl_log($pid, note('استئناف يدوي من حيث توقف.')); $lgG('resume'); db()->prepare('UPDATE cp_plans SET status = "generating", fails = 0, error = NULL WHERE id = ? AND status IN ("paused","generating")')->execute([$pid]);
            if ($p['status'] === 'review' && !cpl_items($pid)) db()->prepare('UPDATE cp_plans SET status = "generating", stage = "outline", fails = 0, error = NULL WHERE id = ?')->execute([$pid]); // أُوقفت قبل أول فكرة
            elseif ($p['status'] === 'review') { $q = db()->prepare('SELECT COUNT(*) FROM cp_items WHERE plan_id = ? AND linkedin IS NULL AND status = "pending"'); $q->execute([$pid]); if ((int)$q->fetchColumn()) db()->prepare('UPDATE cp_plans SET status = "generating", stage = "posts", fails = 0, error = NULL WHERE id = ?')->execute([$pid]); } // أُوقف التوليد قبل أن يكتمل: يكمل الأفكار الباقية
            $J(['ok' => true] + cpl_status(cpl_plan($pid))); }
        // المسار الذكي: ولّد نصوص الأفكار المعتمدة (المتبقية) فقط
        if ($a === 'genposts') {
            if ($p['status'] !== 'topics') $J(['ok' => false, 'error' => t('هذه الخطة ليست في مرحلة مراجعة الأفكار. حدّث الصفحة.')], 409);
            $q = db()->prepare('SELECT SUM(status <> "skipped" AND linkedin IS NULL) n, SUM(status <> "skipped") a FROM cp_items WHERE plan_id = ?'); $q->execute([$pid]); $c = $q->fetch(); $n = (int)$c['n'];
            if (!$n) $J(['ok' => false, 'error' => t('لا توجد أفكار معتمدة. أضف أفكارًا أولًا.')], 422);
            save_setting('cpl_hold_' . $pid, ''); db()->prepare('UPDATE cp_plans SET status = "generating", stage = "posts", cnt = ?, fails = 0, error = NULL WHERE id = ? AND status = "topics"')->execute([(int)$c['a'], $pid]); cpl_log($pid, note('بدء كتابة النصوص لـ %s فكرة معتمدة…', $n)); $lgG('posts ' . $n); $J(['ok' => true] + cpl_status(cpl_plan($pid))); }
        // رفض فكرة (حذف منشور لم تُكتب نصوصه بعد) - يوفّر كريدت النص والصورة
        if (in_array($a, ['topicsave', 'topicadd', 'topicorder', 'topicswap', 'topicsdel'], true)) { if ($p['status'] !== 'topics') $J(['ok' => false, 'error' => t('هذه الخطة ليست في مرحلة مراجعة الأفكار. حدّث الصفحة.')], 409);
            $tf = json_decode((string)($_POST['f'] ?? ''), true); $tf = is_array($tf) ? $tf : [];
            if ($a === 'topicadd') cwz_topic_add($p, $tf);
            elseif ($a === 'topicorder') { try { cwz_order($p, $tf); } catch (RuntimeException $e) { $J(['ok' => false, 'stale' => 1, 'error' => $e->getMessage()], 409); } }
            elseif ($a === 'topicsdel') { $kp = []; $rq = db()->prepare('SELECT id, plan_id, workspace_id, seq, topic, status, refs FROM cp_items WHERE id = ?'); foreach (array_slice(array_values(array_filter($tf, 'is_scalar')), 0, 200) as $i1) { $i2 = cpl_item((int)$i1); if ($i2 && $i2['plan_id'] === $pid && $i2['linkedin'] === null) { $rq->execute([$i2['id']]); $kp[$i2['id']] = $rq->fetch(PDO::FETCH_ASSOC); db()->prepare('DELETE FROM cp_items WHERE id = ? AND workspace_id = ?')->execute([$i2['id'], $wid]); log_activity('content_plan.deltopic', '#' . $pid . ' ' . mb_substr((string)($i2['topic']['title'] ?? ''), 0, 80)); } } $_SESSION['cpl_deltop'] = array_slice($kp + (array)($_SESSION['cpl_deltop'] ?? []), 0, 200, true); cwz_count($p); }
            else { $it = $need(true, true); if ($it['linkedin'] !== null) $J(['ok' => false, 'error' => t('كُتبت نصوص هذه الفكرة. عدّل النص نفسه.')], 422); if ($a === 'topicsave') cwz_topic_save($it, $tf); else { session_write_close(); @set_time_limit(90); cwz_swap($p, $it); } }
            $J(['ok' => true] + cpl_status(cpl_plan($pid))); }
        if ($a === 'deltopic') { $it = $need(true, true); if ($p['status'] !== 'topics') $J(['ok' => false, 'error' => t('هذه الخطة ليست في مرحلة مراجعة الأفكار. حدّث الصفحة.')], 409); if ($it['linkedin'] !== null) $J(['ok' => false, 'error' => t('لا يمكن حذف فكرة كُتبت نصوصها.')], 422); $rw = db()->prepare('SELECT id, plan_id, workspace_id, seq, topic, status, refs FROM cp_items WHERE id = ?'); $rw->execute([$it['id']]); $_SESSION['cpl_deltop'] = array_slice([$it['id'] => $rw->fetch(PDO::FETCH_ASSOC)] + (array)($_SESSION['cpl_deltop'] ?? []), 0, 200, true); db()->prepare('DELETE FROM cp_items WHERE id = ? AND plan_id = ? AND workspace_id = ?')->execute([$it['id'], $pid, $wid]); db()->prepare('DELETE FROM cp_jobs WHERE item_id = ? AND plan_id = ?')->execute([$it['id'], $pid]); db()->prepare('DELETE FROM settings WHERE name IN (?, ?)')->execute(['cpl_prev_' . $it['id'], 'cpl_part_' . $it['id']]); log_activity('content_plan.deltopic', '#' . $pid . ' ' . mb_substr((string)(($it['topic'] ?? [])['title'] ?? $it['seq']), 0, 80)); db()->prepare('UPDATE cp_plans SET cnt = (SELECT COUNT(*) FROM cp_items WHERE plan_id = ?) WHERE id = ?')->execute([$pid, $pid]); $J(['ok' => true] + cpl_status(cpl_plan($pid))); }
        if ($a === 'undeltopic') { $di = json_decode((string)($_POST['f'] ?? ''), true); $di = is_array($di) ? array_map('intval', array_filter($di, 'is_scalar')) : [(int)($_POST['id'] ?? 0)]; // تراجع عن حذف فكرة أو أكثر: تعود برقمها ومكانها
            $rws = array_filter(array_intersect_key((array)($_SESSION['cpl_deltop'] ?? []), array_flip($di)), function ($rw) use ($pid, $wid) { return is_array($rw) && (int)$rw['plan_id'] === $pid && (int)$rw['workspace_id'] === $wid; });
            if (!$rws || $p['status'] !== 'topics') $J(['ok' => false, 'error' => t('تعذّر التراجع: بدأت كتابة النصوص أو انتهت مدة التراجع.')], 409);
            foreach ($rws as $ri => $rw) { db()->prepare('INSERT IGNORE INTO cp_items (' . implode(', ', array_keys($rw)) . ') VALUES (' . implode(',', array_fill(0, count($rw), '?')) . ')')->execute(array_values($rw)); unset($_SESSION['cpl_deltop'][$ri]); }
            db()->prepare('UPDATE cp_plans SET cnt = (SELECT COUNT(*) FROM cp_items WHERE plan_id = ?) WHERE id = ?')->execute([$pid, $pid]); $J(['ok' => true] + cpl_status(cpl_plan($pid))); }
        if ($a === 'stop' && in_array($p['stage'], ['visual', 'outline'], true) && in_array($p['status'], ['generating', 'paused'], true)) { // الأفكار لم تكتمل: تبقى في مرحلتها ليعود إليها «استئناف»
            db()->prepare('UPDATE cp_plans SET status = "paused", error = NULL, fails = 0 WHERE id = ? AND status IN ("generating","paused")')->execute([$pid]); save_setting('cpl_hold_' . $pid, ''); log_activity('content_plan.stop', '#' . $pid . ' ' . mb_substr((string)$p['name'], 0, 80)); cpl_log($pid, note('أوقفت التوليد قبل اكتمال الأفكار. اضغط «أكمل من حيث توقف» لتكمل من المرحلة نفسها.'), 'warn'); $J(['ok' => true] + cpl_status(cpl_plan($pid))); }
        if ($a === 'stop') { db()->prepare('UPDATE cp_plans SET status = "review", stage = "done" WHERE id = ? AND status IN ("generating","paused")')->execute([$pid]); cpl_release_rewrites($pid); log_activity('content_plan.stop', '#' . $pid . ' ' . mb_substr((string)$p['name'], 0, 80)); cpl_log($pid, note('أوقفت التوليد يدويًا. المنشورات الجاهزة محفوظة، ويمكنك إكمال التوليد في أي وقت.'), 'warn'); $J(['ok' => true] + cpl_status(cpl_plan($pid))); }
        if ($a === 'import') { if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) $J(['ok' => false, 'error' => t('لم يصل الملف. اختر ملف Excel ثم أعد المحاولة.')], 422);
            if (strtolower(pathinfo((string)$_FILES['file']['name'], PATHINFO_EXTENSION)) !== 'xlsx' || (int)$_FILES['file']['size'] > 15 * 1048576) $J(['ok' => false, 'error' => t('ارفع ملف Excel بصيغة xlsx وبحجم لا يتجاوز 15 ميجا.')], 422);
            [$u, $s, $sm, $lg, $cg, $na] = cpl_import_xlsx($pid, $_FILES['file']['tmp_name']); if ($u) log_activity('content_plan.import', '#' . $pid . ' ' . $u); $J(['ok' => true, 'updated' => $u, 'skipped' => $s + $lg + count($cg), 'why' => trim(($na ? t('لم تُعتمد من الملف، المنشورات: %s. فيها أرقام بلا مصدر في قاعدة المعرفة، أو وسائطها قيد التوليد. راجعها ثم اعتمدها من الصفحة.', implode('، ', array_slice($na, 0, 30))) . ' ' : '') . ($cg ? t('عُدّلت هنا بعد تنزيل الملف فلم نستبدلها، المنشورات: %s. نزّل الملف من جديد لتعديلها.', implode('، ', array_slice($cg, 0, 30))) . ' ' : '') . ($sm ? t('بلا تغيير: %s.', $sm) . ' ' : '') . ($lg ? t('نصوص أطول من الحد لم تُحفظ: %s.', $lg) . ' ' : '') . ($s ? t('الصفوف المتخطاة: رقمها غير موجود في هذه الخطة، أو منشورها جُدول أو نُشر، أو لم يُكتب نصه بعد.') : ''))]); }
        if ($a === 'prevtext') { $it = cpl_item((int)($_POST['id'] ?? 0)); $pv = $it && $it['plan_id'] === $pid ? json_decode(cpl_x((int)$it['id'], 'prev'), true) : null; $J(is_array($pv) ? ['ok' => true, 'old' => array_map('strval', array_intersect_key(array_filter($pv, 'is_scalar'), array_flip(['linkedin', 'x', 'headline'])))] : ['ok' => false, 'error' => t('لا توجد نسخة سابقة لهذا المنشور.')], is_array($pv) ? 200 : 404); }
        if ($a === 'note') { $it = cpl_item((int)($_POST['id'] ?? 0)); if (!$it || $it['plan_id'] !== $pid) $J(['ok' => false, 'error' => t('العنصر غير موجود.')], 404); $J(['ok' => true, 'notes' => cwz_note($it['id'], is_scalar($_POST['x'] ?? '') ? (string)($_POST['x'] ?? '') : '', isset($_POST['del']) ? (int)$_POST['del'] : -1)]); }
        if (in_array($a, ['plinks', 'plink', 'plinkx', 'plinkup'], true)) { if (!can('posts.manage')) $J(['ok' => false, 'error' => t('مشاركة الخطة متاحة لمن يملك صلاحية إدارة المنشورات.')], 403); $sn = cwz_snap($p); $sd = cwz_snap($p, true); $ky = 'cp' . $pid; $u = '';
            if ($a === 'plink') { $s1 = !empty($_POST['drafts']) ? $sd : $sn; if (!$s1['g']) $J(['ok' => false, 'error' => $sd['g'] ? t('لا توجد منشورات معتمدة للمشاركة. اعتمد منشورًا، أو اختر «أظهر المسودات».') : t('لا توجد منشورات جاهزة للمشاركة.')], 422); $u = ppv_create($s1, $ky, (int)($_POST['days'] ?? 7), (int)(current_user()['id'] ?? 0)); $ld = in_array((int)($_POST['days'] ?? 7), [3, 7, 14, 30], true) ? (int)($_POST['days'] ?? 7) : 7; log_activity('post.preview_link', note_list(['#' . $pid, ' · ', note('المدة بالأيام: %s', $ld), ' · ', !empty($_POST['drafts']) ? note('مع المسودات') : note('المعتمد فقط')], '')); }
            if ($a === 'plinkup') { $lq = db()->prepare('SELECT snap FROM post_links WHERE workspace_id = ? AND post_id = ? AND id = ?'); $lq->execute([$wid, $ky, (int)($_POST['lid'] ?? 0)]); $ls = json_decode((string)$lq->fetchColumn(), true); if (!is_array($ls) || !ppv_refresh($ky, (int)($_POST['lid'] ?? 0), ($ls['dr'] ?? 1) ? $sd : $sn)) $J(['ok' => false, 'error' => t('هذا الرابط غير موجود أو لا تملك تعديله.')], 404); log_activity('post.preview_link', '#' . $pid . ' · ' . (int)$_POST['lid']); }
            if ($a === 'plinkx') { ppv_revoke($ky, (int)($_POST['lid'] ?? 0)); log_activity('post.preview_revoke', '#' . $pid . ' · ' . (int)($_POST['lid'] ?? 0)); }
            $J(['ok' => true, 'url' => $u, 'n' => count($sn['g']), 'nd' => count($sd['g']) - count($sn['g']), 'links' => ppv_list($ky, $sn, $sd)]); }
        if ($a === 'unregen') { $it = cpl_item((int)($_POST['id'] ?? 0)); $pv = $it ? json_decode(cpl_x((int)$it['id'], 'prev'), true) : null;
            if (!$it || $it['plan_id'] !== $pid || !is_array($pv) || (string)($pv['linkedin'] ?? '') === '' || !in_array($it['status'], ['draft', 'rejected'], true)) $J(['ok' => false, 'error' => t('لا توجد نسخة سابقة لهذا المنشور.')], 404);
            $keep = function ($k) use ($pv, $it) { return array_key_exists($k, $pv) ? (is_array($pv[$k]) ? json_encode($pv[$k], JSON_UNESCAPED_UNICODE) : $pv[$k]) : (is_array($it[$k]) ? json_encode($it[$k], JSON_UNESCAPED_UNICODE) : $it[$k]); };
            db()->prepare('UPDATE cp_items SET linkedin = ?, x = ?, headline = ?, image_prompt = ?, video_prompt = ?, carousel = ?, fix_tries = 2 WHERE id = ? AND workspace_id = ?')->execute([$pv['linkedin'], $keep('x'), $keep('headline'), $keep('image_prompt'), $keep('video_prompt'), $keep('carousel'), $it['id'], $wid]); cpl_x_set((int)$it['id'], 'prev', null); $lgI($it, 'undo'); $J(['ok' => true]); }
        if ($a === 'items') { // المتغيّر وحده: المتصفح يرسل بصمة كل منشور عنده. ووصف الصورة والفيديو يُطلب عند فتحه
            session_write_close(); $hv = (array)json_decode((string)($_POST['have'] ?? '{}'), true); $its = cpl_items($pid); $ids = $pv = $out = []; $x0 = cpl_x_on();
            foreach ($its as $x) { $ids[] = $x['id']; if ($x0 ? !empty($x['has_prev']) : cpl_x((int)$x['id'], 'prev') !== '') $pv[] = (int)$x['id']; $h = substr(md5(json_encode($x, JSON_INVALID_UTF8_SUBSTITUTE)), 0, 10); if (($hv[$x['id']] ?? '') === $h) continue;
                $x['h'] = $h; $x['lz'] = []; foreach (['image_prompt', 'video_prompt'] as $k) if ((string)$x[$k] !== '') { $x['lz'][] = $k; $x[$k] = null; } unset($x['x_img']); foreach ($x['carousel'] as &$sl) unset($sl['visual'], $sl['layout']); unset($sl); $out[] = $x; }
            $J(['ok' => true, 'ids' => $ids, 'prev' => $pv, 'items' => $out, 'jobs' => cpl_jobs_status($pid)]); }
        if ($a === 'prompts') { $it = cpl_item((int)($_POST['id'] ?? 0)); if (!$it || $it['plan_id'] !== $pid) $J(['ok' => false, 'error' => t('العنصر غير موجود.')], 404); $J(['ok' => true, 'image_prompt' => (string)$it['image_prompt'], 'video_prompt' => (string)$it['video_prompt'], 'rev' => $it['rev']]); }
        if ($a === 'gen') { $gi = array_values(array_unique(array_map('intval', (array)json_decode((string)($_POST['ids'] ?? '[]'), true)))); $n = cpl_jobs_add($pid, $gi, (string)($_POST['kind'] ?? ''), !empty($_POST['part']), isset($_POST['slide']) && ctype_digit((string)$_POST['slide']) ? (int)$_POST['slide'] : null); if ($n) foreach ($gi as $g) { $x = cpl_item($g); if ($x && $x['plan_id'] === $pid) cpl_reapprove($g); } if ($n) $lgG(mb_substr((string)($_POST['kind'] ?? ''), 0, 20) . ' ' . $n); $J(['ok' => true, 'n' => $n, 'jobs' => cpl_jobs_status($pid)]); }
        if ($a === 'usefmt') { $it = $need(); $k = (string)($_POST['kind'] ?? ''); if (!in_array($k, ['text', 'image', 'video', 'carousel'], true)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
            if ($k === 'text') db()->prepare('UPDATE cp_items SET fmt = NULL, media_ids = NULL, media_id = NULL WHERE id = ?')->execute([$it['id']]); else { cpl_jobs_finalize($it['id'], $k); $nw = cpl_item($it['id']); if (!$nw || $nw['fmt'] !== $k || !$nw['media_ids']) $J(['ok' => false, 'error' => ['image' => t('لا توجد صورة جاهزة لهذا المنشور. ولّد الصورة أولًا.'), 'video' => t('لا يوجد فيديو جاهز لهذا المنشور. ولّد الفيديو أولًا.'), 'carousel' => t('لا يوجد كاروسيل جاهز لهذا المنشور. ولّد الكاروسيل أولًا.')][$k]], 409); }
            cpl_reapprove($it['id']); $lgI($it, $k);
            $J(['ok' => true]); }
        if ($a === 'jobs') { if (!can('ai.use')) $J(['ok' => true, 'did' => false, 'jobs' => cpl_jobs_status($pid), 'log' => cpl_status($p)['log']]); session_write_close(); ignore_user_abort(true); $GLOBALS['ai_timeout'] = 240; $did = cpl_jobs_burst($pid) > 0; /* المسار نفسه الذي يستخدمه التشغيل الدوري: دفعة متوازية لا صورة بعد صورة */ $J(['ok' => true, 'did' => $did, 'jobs' => cpl_jobs_status($pid), 'log' => cpl_status(cpl_plan($pid))['log']]); }
        if ($a === 'logoinfo') { $it = $need(true, true); $lg = function_exists('kb_logo') ? kb_logo($wid) : null;
            $raw = $it['media_raw'] ?: $it['media_ids']; $o = $it['logo'] ?: cpl_opts(cpl_plan($pid));
            $J(['ok' => true, 'images' => array_map(function ($m) { return url('media', ['file' => $m]); }, $raw), 'logo' => $lg ? url('media', ['file' => $lg['id']]) : null,
                'pos' => ['logo_x' => (int)($o['logo_x'] ?? 86), 'logo_y' => (int)($o['logo_y'] ?? 9), 'logo_w' => (int)($o['logo_w'] ?? 18), 'logo_op' => (int)($o['logo_op'] ?? 100), 'logo_tint' => $o['logo_tint'] ?? 'orig', 'logo_plate' => $o['logo_plate'] ?? 'none']]); }
        if ($a === 'logo') { $it = $need(); session_write_close(); if (!empty($it['has_doc'])) $J(['ok' => false, 'error' => t('لهذه الصورة تصميم عدّلته بيدك، فلا يتحرك شعارها من هنا.')], 409); $r = cpl_restamp_item($it['id'], (array)json_decode((string)($_POST['logo'] ?? '{}'), true)); if ($r) $lgI($it, 'logo'); if (cpl_reapprove($it['id'])) $r = cpl_item($it['id']); $J($r ? ['ok' => true, 'item' => $r] : ['ok' => false, 'error' => t('تعذّر حفظ التصميم. حاول مرة أخرى.')], $r ? 200 : 422); }
        if ($a === 'retxt') { $it = $need(); session_write_close(); $r = cpl_restamp_text($it['id'], (array)json_decode((string)($_POST['txt'] ?? '{}'), true)); if ($r) $lgI($it, 'image text'); if (cpl_reapprove($it['id'])) $r = cpl_item($it['id']); $J($r ? ['ok' => true, 'item' => $r] : ['ok' => false, 'error' => t('تعذّر حفظ التصميم. حاول مرة أخرى.')], $r ? 200 : 422); }
        if ($a === 'txtprev') { $it = $need(true, true); session_write_close(); $url = cpl_text_preview($it['id'], (array)json_decode((string)($_POST['txt'] ?? '{}'), true)); $J(['ok' => (bool)$url, 'url' => $url] + ($url ? [] : ['error' => t('لا توجد صورة لمعاينتها.')]), $url ? 200 : 422); }
        if ($a === 'retxt_all') { session_write_close(); @set_time_limit(300); $fr = max(0, (int)($_POST['from'] ?? 0)); $tot = 0; $nx = $ps = null; $n = cpl_restamp_text_all($pid, (array)json_decode((string)($_POST['txt'] ?? '{}'), true), $fr, isset($_POST['from']) ? 4 : 0, $tot, $nx, $ps); $J(['ok' => true, 'n' => $n, 'total' => $tot, 'next' => $nx, 'pos' => $ps]); }
        if ($a === 'redesign') { $it = $need(); session_write_close(); @set_time_limit(180); $r = cpl_recompose($it['id']); if ($r) $lgI($it, 'design'); if (cpl_reapprove($it['id'])) $r = cpl_item($it['id']); $J(['ok' => (bool)$r, 'item' => $r] + ($r ? [] : ['error' => t('تعذّر حفظ التصميم. حاول مرة أخرى.')]), $r ? 200 : 422); }
        if ($a === 'savecanvas') { $it = $need(); session_write_close(); $r = cpl_item_lock($it['id'], function () use ($it, $J) { // صورة تغيّرت بعد فتح المحرر: لا تُستبدل دون علم صاحبها
                if (isset($_POST['base']) && (int)$_POST['base'] !== (int)((cpl_item($it['id']) ?? [])['media_ids'][0] ?? 0)) $J(['ok' => false, 'stale' => 1, 'error' => t('لم يُحفظ تصميمك. تغيّرت صورة المنشور بعد أن فتحت المحرر.')], 409);
                return cpl_save_canvas($it['id'], (string)($_POST['img'] ?? ''), isset($_POST['doc']) ? (string)$_POST['doc'] : null, max(0, (int)($_POST['idx'] ?? 0))); }); if ($r) $lgI($it, 'design'); if ($r && cpl_reapprove($it['id'])) $r = cpl_item($it['id']); $J(['ok' => (bool)$r, 'item' => $r] + ($r ? [] : ['error' => t('تعذّر حفظ التصميم. حاول مرة أخرى.')]), $r ? 200 : 422); }
        if ($a === 'getdoc') { $it = $need(true, true); $st = db()->prepare('SELECT design_doc FROM cp_items WHERE id = ? AND workspace_id = ?'); $st->execute([$it['id'], $wid]); $doc = (string)($st->fetchColumn() ?: ''); $J(['ok' => true, 'base' => (int)($it['media_ids'][0] ?? 0), 'doc' => $doc !== '' ? json_decode($doc, true) : null] + cst_start(cpl_plan($it['plan_id']), $it)); }
        if ($a === 'itemrefs') {
            $it = $need(true);
            $in = (array)json_decode((string)($_POST['refs'] ?? '{}'), true);
            $old = db()->prepare('SELECT refs FROM cp_items WHERE id = ?'); $old->execute([$it['id']]); $old = json_decode((string)$old->fetchColumn(), true) ?: []; $had = array_map('intval', array_merge((array)($old['refs'] ?? []), (array)($old['products'] ?? []))); $no = 0;
            $ok = function ($id) use ($wid, $had, &$no) { $id = is_scalar($id) ? (int)$id : 0; $m = $id > 0 ? media_get($wid, $id) : null; if ($m && empty($m['deleted_at']) && media_kind((string)$m['mime']) === 'image') return $id; if (!in_array($id, $had, true)) $no++; return 0; }; // ما حُذف بعد حفظه يسقط وحده
            $refs = array_values(array_filter(array_map($ok, (array)($in['refs'] ?? []))));
            $prods = array_values(array_filter(array_map($ok, (array)($in['products'] ?? []))));
            if ($no) $J(['ok' => false, 'error' => t('أحد الملفات المختارة محذوف أو ليس صورة. اختر صورة من المكتبة.')], 422);
            $pres = array_values(array_filter(array_map('strval', array_filter((array)($in['presets'] ?? []), 'is_scalar')), function ($k) { return in_array($k, ['1', '2', '3', '4', '5'], true); }));
            $refs = array_slice(array_values(array_unique($refs)), 0, 6); $prods = array_slice(array_values(array_unique($prods)), 0, 6); $pres = array_slice(array_values(array_unique($pres)), 0, 5);
            $val = trim((string)($_POST['refs'] ?? '')) === 'null' ? null /* مراجع الحملة */ : json_encode(['refs' => $refs, 'products' => $prods, 'presets' => $pres], JSON_UNESCAPED_UNICODE);
            db()->prepare('UPDATE cp_items SET refs = ? WHERE id = ? AND workspace_id = ?')->execute([$val, $it['id'], $wid]); $lgI($it, 'references');
            $J(['ok' => true, 'item' => cpl_item($it['id'])]);
        }
        if ($a === 'refield') { $it = $need(); session_write_close(); @set_time_limit(120); $hw = cwz_cmds()[(string)($_POST['how'] ?? '')][1] ?? ''; $r = cpl_regen_field($it['id'], (string)($_POST['field'] ?? ''), $hw); if ($r) $lgG((int)$it['seq'] . ' ' . mb_substr((string)($_POST['field'] ?? ''), 0, 20)); $J(['ok' => (bool)$r, 'item' => $r] + ($r ? [] : ['error' => t('لم يُرجع الذكاء الاصطناعي نصًا صالحًا. لم يتغير شيء؛ حاول مرة أخرى.')]), $r ? 200 : 422); }
        if ($a === 'docvers') { $it = $need(true, true); $st = db()->prepare('SELECT design_doc_hist FROM cp_items WHERE id = ? AND workspace_id = ?'); $st->execute([$it['id'], $wid]); $h = json_decode((string)($st->fetchColumn() ?: ''), true); $out = []; if (is_array($h)) foreach ($h as $i => $v) $out[] = ['i' => $i, 't' => (int)($v['t'] ?? 0)]; $J(['ok' => true, 'versions' => $out]); }
        if ($a === 'docver') { $it = $need(true, true); $i = (int)($_POST['i'] ?? -1); $st = db()->prepare('SELECT design_doc_hist FROM cp_items WHERE id = ? AND workspace_id = ?'); $st->execute([$it['id'], $wid]); $h = json_decode((string)($st->fetchColumn() ?: ''), true); $doc = (is_array($h) && isset($h[$i]['doc'])) ? json_decode((string)$h[$i]['doc'], true) : null; $J(['ok' => (bool)$doc, 'doc' => $doc] + ($doc ? [] : ['error' => t('هذه النسخة لم تعد متاحة.')]), $doc ? 200 : 404); }
        if ($a === 'set') { $ids = array_values(array_filter(array_map('intval', array_filter((array)json_decode((string)($_POST['ids'] ?? '[]'), true), 'is_scalar')))); if (!$ids) $J(['ok' => false, 'error' => t('لم تحدد منشورات.')], 422); if (!in_array((string)($_POST['status'] ?? ''), ['approved', 'rejected', 'draft'], true)) $J(['ok' => false, 'error' => t('حالة غير صحيحة.')], 422); $rv = json_decode((string)($_POST['revs'] ?? ''), true); if ($_POST['status'] === 'approved' && is_array($rv)) { $ch = []; foreach ($ids as $i1) if (is_string($rv[$i1] ?? null) && $rv[$i1] !== '' && ($i2 = cpl_item($i1)) && $i2['plan_id'] === $pid && $i2['rev'] !== $rv[$i1]) $ch[] = $i2['seq']; // لا يُعتمد نص لم يره المستخدم
                if ($ch) $J(['ok' => false, 'stale' => 1, 'error' => t('تغيّر نص المنشورات بعد أن فتحت الصفحة: %s. حدّثناها، فراجعها ثم اعتمدها.', implode('، ', array_slice($ch, 0, 20)))], 409); }
            if ($_POST['status'] === 'approved' && empty($_POST['sure']) && ($un = cck_unsourced($ids, $p))) $J(['ok' => false, 'facts' => array_slice($un, 0, 12), 'error' => t('في المنشورات أرقام بلا مصدر في قاعدة المعرفة. راجعها قبل الاعتماد.')], 409); if ($_POST['status'] === 'approved' && ($bz = cpl_making($ids, $pid))) $J(['ok' => false, 'error' => t('ما زالت وسائط هذه المنشورات قيد التوليد: %s. انتظر حتى تكتمل وراجعها، ثم اعتمدها.', implode('، ', array_slice($bz, 0, 30)))], 409); $n = cpl_set_status($ids, (string)($_POST['status'] ?? ''), $pid); if (!$n) { $sq = db()->prepare('SELECT COUNT(*) FROM cp_items WHERE plan_id = ? AND workspace_id = ? AND status = ? AND id IN (' . implode(',', $ids) . ')'); $sq->execute([$pid, $wid, (string)$_POST['status']]); if ($sm = (int)$sq->fetchColumn()) $J(['ok' => true, 'n' => $sm, 'same' => 1]); } if (!$n) $J(['ok' => false, 'error' => t('لم تتغير حالة أي منشور. ربما جُدول أو نُشر أو ما زال قيد الكتابة.')], 409); $sq = []; foreach (array_slice($ids, 0, 60) as $sx) { $si = cpl_item($sx); if ($si && $si['plan_id'] === $pid && $si['status'] === $_POST['status']) $sq[] = (int)$si['seq']; } log_activity('content_plan.' . (string)$_POST['status'], note_list(array_merge(['#' . $pid . ' · ' . $n . ': ' . implode('، ', $sq)], $_POST['status'] === 'approved' && !empty($_POST['sure']) && cck_unsourced($ids, $p) ? [' · ', note('اعتُمد رغم وجود أرقام بلا مصدر')] : []), '')); $J(['ok' => true, 'n' => $n]); }
        if ($a === 'save') { $it = $need(); $f = (array)json_decode((string)($_POST['f'] ?? '{}'), true); unset($f['media_ids']); $f = array_intersect_key($f, array_flip(['linkedin', 'x', 'headline', 'image_prompt', 'video_prompt', 'carousel', 'ig'])); if (array_key_exists('carousel', $f) && !is_array($f['carousel'])) unset($f['carousel']);
            if (!$f) $J(['ok' => false, 'error' => t('لم يصل أي نص للحفظ، فلم يتغير شيء. حدّث الصفحة وأعد المحاولة.')], 422);
            $new = cpl_item_lock($it['id'], function () use ($it, $f) {
                $cur = cpl_item($it['id']); if (!$cur || !cpl_editable($cur)) throw new RuntimeException(t('لا يمكن تعديل منشور جُدول أو نُشر.'));
                if (isset($_POST['rev']) && (string)$_POST['rev'] !== $cur['rev']) throw new RuntimeException(t('عُدّل هذا المنشور من مكان آخر بعد أن فتحته. انسخ تعديلك، ثم حدّث الصفحة وأعد المحاولة.'));
                if (isset($f['image_prompt']) && trim((string)$f['image_prompt']) !== trim((string)$cur['image_prompt']) && trim((string)$f['image_prompt']) !== '') crf_mark([-(int)$cur['id']], ['own' => 1]); // وصف كتبه المستخدم يُنفَّذ كما هو
                cpl_save_item($cur['id'], $f); cpl_reapprove($cur['id']); return cpl_item($cur['id']);
            });
            $lgI($it, implode(', ', array_keys($f)));
            $new['qc'] = array_merge(cpl_qc($new, cpl_opts($p)), cck_notes($new, cpl_opts($p))); $new['facts'] = cck_facts($new, $p, $wid); $J(array_merge(['ok' => true, 'item' => $new], cst_head_changed($it, $new), cfl_titles_changed($it, $new))); }
        if ($a === 'regen') { // المنشور المطلوب وحده: نصه الحالي يبقى حتى يصل الجديد، وبقية الأفكار غير المكتوبة لا تُكتب
            $it = $need(); cpl_backup($it);
            db()->prepare('UPDATE cp_items SET status = "pending", fix_tries = ? WHERE id = ? AND workspace_id = ? AND status IN ("draft","rejected","approved")')->execute([CPL_REWRITE, $it['id'], $wid]);
            db()->prepare('UPDATE cp_plans SET stage = IF(status = "generating", stage, "regen"), status = "generating", fails = 0, error = NULL WHERE id = ?')->execute([$pid]);
            $lgG('rewrite ' . (int)$it['seq']); $J(['ok' => true] + cpl_status(cpl_plan($pid)));
        }
        if ($a === 'delete') { $gn = $lf = 0; cpl_delete_plan($pid, $gn, $lf); if ($gn || !$lf) log_activity('content_plan.delete', '#' . $pid . ' ' . mb_substr((string)$p['name'], 0, 80));
            $m = $lf ? ($gn ? t('حذفنا %s من منشورات الخطة.', $gn) . ' ' : '') . t('بقيت الخطة لأن فيها منشورات مجدولة أو منشورة: %s. احذف المجدول من صفحة المنشورات أولًا.', $lf) : '';
            if ($lf && !empty($_POST['go'])) flash('info', $m); $J(['ok' => true, 'n' => $gn, 'left' => $lf, 'msg' => $m]); }
    } catch (Throwable $e) { if ($e instanceof PDOException || $e instanceof Error) { error_log('content_plan: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('حصلت مشكلة. حاول مرة أخرى.')], 500); } $J(['ok' => false, 'error' => $e instanceof AiException ? ai_err_text($e) : $e->getMessage()], 422); }
    $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}

$plan = $pid ? cpl_plan($pid) : null;
if ($gone) { render(t('خطة المحتوى'), 'content_plan', function () use ($gone) { echo '<div class="card"><div class="ds-empty"><div class="ds-empty-ico">' . ui_icon('alert', 'w-6 h-6') . '</div><p role="alert">' . e($gone) . '</p><a class="btn-primary mt-3" href="' . e(url('content_plan')) . '">' . e(t('كل الخطط')) . '</a></div></div>'; }); return; }
render($plan ? (string)$plan['name'] : t('إنشاء المحتوى'), 'content_plan', function () use ($planRow, $mine, $plan, $wid) {
    if ($plan) echo '<i hidden data-last="' . e((string)$plan['name']) . '" data-last-u="' . e(url('content_plan', ['plan' => (int)$plan['id']])) . '" data-last-g="plan"></i>';
    $T = [
        'noIdeas' => t('لا توجد أفكار في الخطة. أضف فكرتك ثم ولّد النصوص.'), 'noPosts' => t('توقفت الخطة قبل كتابة أي منشور.'), 'topicsGone' => t('حُذفت %s فكرة.'), 'sName' => t('اسم الخطة'), 'sPf' => t('منصات النشر'), 'allPf' => t('كل المنصات'), 'sAbout' => t('نبذة عن الشركة'), 'twoTabs' => t('المعالج مفتوح في تبويب آخر، وتغيّرت المسودة منه. أكمل في تبويب واحد حتى لا يضيع ما كتبته.'), 'gone' => t('الخطة غير موجودة. ربما حُذفت أو تخص شركة أخرى.'), 'allPlans' => t('كل الخطط'), 'selRest' => t('حدد الباقي غير المعروض (%s)'),
        'unsaved' => t('انقطع الاتصال، فلم يُحفظ. ما كتبته باقٍ هنا. أعد المحاولة.'), 'netFail' => t('انقطع الاتصال ولم يصلنا تأكيد. تحقق من الإنترنت ثم أعد المحاولة.'), 'retry' => t('أعد المحاولة'), 'upWait' => t('انتظر حتى يكتمل رفع الصور.'), 'needAi' => t('لا تملك صلاحية استخدام الذكاء الاصطناعي. اطلبها من مالك الشركة.'),
        'stVisual' => t('تحليل الصور المرجعية…'), 'stOutline' => t('تخطيط المواضيع…'), 'stPosts' => t('كتابة المنشورات: %s من %s'), 'stHuman' => t('مراجعة الأسلوب: %s من %s'), 'human' => t('مكتوب بالـ Humanizer'), 'stReview' => t('جاهزة للمراجعة'), 'stPaused' => t('توقف التوليد بعد أكثر من محاولة فاشلة.'),
        'stTopics' => t('راجع الأفكار (%s) واحذف ما لا تريده، ثم ولّد النصوص'), 'genPosts' => t('اكتب نصوص الأفكار (%s)'), 'edLose' => t('لديك نص لم يُحفظ في هذا الحقل. هل تتجاهله؟'), 'topicsHint' => t('هذه الأفكار قبل كتابة النصوص. احذف ما لا تريده، فسنكتب نصوص الأفكار الباقية وحدها.'), 'rejectTopic' => t('رفض الفكرة'),
        'aiPick' => t('اختر نموذجًا أقوى'), 'aiUrl' => is_ws_owner() ? url('assistant', ['tab' => 'models']) : '', 'resume' => t('أكمل من حيث توقف'), 'pause' => t('إيقاف مؤقت'), 'stTotal' => t('منشورات الخطة'), 'stReady' => t('نصوص جاهزة'), 'stMedia' => t('صور وفيديوهات'), 'stApproved' => t('معتمدة'), 'resumeH' => t('استئناف'), 'held' => t('متوقف مؤقتًا'), 'queueT' => t('الخطوات التالية'), 'skip' => t('تخطَّ'), 'unskip' => t('أرجعه'), 'skipped' => t('متخطّى'), 'next' => t('التالي'), 'stop' => t('إيقاف التوليد'), 'stopAsk' => t('إيقاف التوليد الآن؟ المنشورات الجاهزة تبقى محفوظة، ويمكنك الإكمال لاحقًا.'), 'offline' => t('انقطع الاتصال. سنكمل تلقائيًا عند عودته، وكل ما تم محفوظ.'), 'bg' => t('يمكنك إغلاق الصفحة؛ التوليد يكمل في الخلفية وتجد كل شيء محفوظًا هنا.'),
        'tabsN' => t('أقسام المنشور'), 'selOne' => t('تحديد: %s'), 'noT' => t('منشور بلا عنوان'), 'progN' => t('تقدم الكتابة'), 'fxPick' => t('اختر النص أولًا، أو أغلق المحرر وافتحه من جديد.'),
        'approve' => t('اعتمده'), 'reject' => t('رفض'), 'undo' => t('إرجاع لمسودة'), 'approveSel' => t('اعتمد المحدد (%s)'), 'rejectSel' => t('ارفض المحدد'), 'all' => t('تحديد الكل'), 'regen' => t('أعد كتابته'),
        'copy' => t('نسخ'), 'copied' => t('تم النسخ'), 'edit' => t('تعديل'), 'save' => t('حفظ'), 'cancel' => t('إلغاء'), 'saved' => t('تم الحفظ'), 'err' => t('حصلت مشكلة. حاول مرة أخرى.'),
        'li' => t('النص الطويل'), 'x' => t('النص القصير'), 'img' => t('وصف الصورة'), 'vid' => t('وصف الفيديو'), 'carL' => t('الكاروسيل'), 'head' => t('عنوان الصورة'), 'words' => t('%s كلمة'), 'chars' => t('%s حرف'),
        's_pending' => t('قيد الكتابة'), 's_draft' => t('مسودة'), 's_approved' => t('معتمد'), 's_rejected' => t('مرفوض'), 's_scheduled' => t('مجدول'), 's_queued' => t('في الطابور'), 's_publishing' => t('قيد النشر'), 's_published' => t('تم النشر'),
        'stStopped' => t('أوقفت التوليد قبل اكتمال الأفكار. اضغط «أكمل من حيث توقف» لتكمل.'), 'needCount' => t('اكتب عدد المنشورات: رقم صحيح من 1 إلى %s.', CPL_MAX), 'topicGone' => t('حُذفت الفكرة.'), 'undoDel' => t('تراجع'), 'toBank' => t('افتح مخزون المحتوى'), 'nApproved' => t('%s معتمد في المخزون'), 'f_all' => t('الكل'), 'emptyHere' => t('لا توجد منشورات بهذه التصفية.'), 'delPlan' => t('حذف الخطة؟ تُحذف معها مسوداتها ومنشوراتها المعتمدة التي لم تُجدول بعد. المجدول والمنشور يبقى.'),
        'uploading' => t('جارٍ رفع الصور…'), 'imported' => t('تم تحديث %s منشور من الملف (تخطّينا %s).'), 'needGoal' => t('اكتب هدف المحتوى.'), 'draftRestored' => t('استرجعنا المسودة التي لم تُرسل.'), 'refMax' => t('حتى 12 صورة.'), 'refMaxP' => t('حتى 6 صور للمنتج.'), 'upSome' => t('رُفعت %s صورة، وتعذّر رفع %s.'), 'stRegen' => t('إعادة كتابة المنشور المطلوب…'), 'contGen' => t('أكمل كتابة الأفكار الباقية (%s)'), 'copyFail' => t('تعذّر النسخ. حدّد النص وانسخه يدويًّا.'), 'pvHead' => t('عنوان منشورك هنا'), 'sWant' => t('مع كل منشور'), 'sMode' => t('طريقة إخراج التصميم'), 'sSize' => t('حجم الصور'), 'sQ' => t('جودة الصور'), 'sProd' => t('صور المنتج'), 'sAvoid' => t('تجنّب (اختياري)'), 'estImg' => t('تكلفة الصور التقديرية'), 'estTxt' => t('تكلفة النصوص التقديرية'), 'estUse' => t('النص والفيديو حسب الاستهلاك'), 'estAvg' => t('من متوسط خططك السابقة'), 'estLater' => t('التكلفة تظهر حسب الاستهلاك بعد التوليد.'), 'edHead' => t('عنوان'), 'edText' => t('نص جديد'), 'edPick' => t('اختر النص الأول'), 'remove' => t('إزالة'), 'close' => t('إغلاق'), 'genZero' => t('لا يوجد في المحدد منشور يصلح لهذا التوليد: المرفوض والمجدول وما هو قيد التوليد لا يُولَّد له.'), 'uploaded' => t('تم رفع الصور.'), 'sum' => ['goal' => t('الهدف'), 'count' => t('عدد المنشورات'), 'aud' => t('الجمهور'), 'svc' => t('الخدمات'), 'lang' => t('اللغة'), 'dial' => t('اللهجة'), 'tone' => t('النبرة'), 'cta' => t('الدعوة للإجراء'), 'refs' => t('صور مرجعية'), 'logo' => t('اللوجو'), 'none' => t('حسب ملف الشركة'), 'on' => t('مركّب'), 'off' => t('بدون'), 'li' => t('النص الطويل'), 'x' => t('النص القصير'), 'img' => t('الصور'), 'vo' => t('الصوت')], 'langN' => ['ar' => t('عربي'), 'en' => 'English', 'both' => t('عربي + English'), 'ar_en' => t('عربي + إنجليزي'), 'en_ar' => t('إنجليزي + عربي'), 'none' => t('بدون نص')], 'dialEx' => ['msa' => t('مثال: نساعد فرق المشتريات على تقليل وقت التوريد دون التضحية بالجودة.'), 'saudi' => t('مثال: نساعد فريق المشتريات يختصر وقت التوريد بدون ما يضحّي بالجودة.'), 'gulf' => t('مثال: نساعد فريق المشتريات يختصر وقت التوريد من دون ما يتأثر المستوى.'), 'emirati' => t('مثال: نساعد فريق المشتريات يختصر وقت التوريد بدون ما تتأثر الجودة.'), 'kuwaiti' => t('مثال: نساعد فريق المشتريات يختصر وقت التوريد بدون ما تنزل الجودة.'), 'egyptian' => t('مثال: نساعد فريق المشتريات على اختصار وقت التوريد دون التأثير في الجودة.'), 'levantine' => t('مثال: منساعد فريق المشتريات يختصر وقت التوريد بدون ما تتأثر الجودة.'), 'maghrebi' => t('مثال: نعاونو فريق المشتريات باش يختصر وقت التوريد بلا ما تنقص الجودة.'), 'white' => t('مثال: نساعد فريق المشتريات يختصر وقت التوريد بدون ما تتأثر الجودة.'), 'other' => t('اكتب اللهجة أو الأسلوب الذي تريده في الخانة.')], 'fSel' => t('%s محدد'), 'genAsk' => t('توليد %s لـ %s منشور؟ يُخصم من رصيد مزوّد الصور/الفيديو.'), 'genAskCar' => t('سيولّد الكاروسيل %s صورة إجمالًا لعدد %s من المنشورات، وتُخصم من رصيد مزوّد الصور. يُفضّل توليد صورة واحدة أولاً لاعتماد النمط. متابعة؟'), 'estCost' => t('(تكلفة تقديرية ≈ $%s)'), 'genOne' => t('توليد'), 'kImage' => t('صورة'), 'kVideo' => t('فيديو'), 'kCarousel' => t('كاروسيل'), 'genAdded' => t('بدأ التوليد: %s مهمة. يكمل في الخلفية حتى لو أغلقت الصفحة.'), 'genNone' => t('لا شيء جديد للتوليد (ربما قيد التوليد بالفعل، أو لا يوجد كاروسيل).'),
        'jBusy' => t('جارٍ التوليد'), 'jDone' => t('جاهز'), 'jFail' => t('فشل'), 'toBankOne' => t('اعتماد وإرسال للمخزون'), 'grpHint' => t('اختر عنصرين أو أكثر'), 'reFieldAsk' => t('إعادة توليد هذا الحقل؟ يُستبدل نصه الحالي ويُستهلك رصيد من الذكاء الاصطناعي.'), 'reFieldBtn' => t('أعد توليده'), 'enNote' => t('يُكتب بالإنجليزية لأن نماذج الصور والفيديو تفهمها أدق.'), 'tooLong' => t('النص أطول من الحد المسموح (%s حرف).'), 'impWhy' => '', 'regenAsk' => t('إعادة كتابة هذا المنشور؟ يُستبدل نصه الحالي ويُستهلك رصيد من الذكاء الاصطناعي.'), 'unregen' => t('استرجاع النص السابق'), 'apAsk' => t('بعض المنشورات المحددة عليها تنبيهات جودة أو ينقصها النص القصير. اعتمادها كما هي؟'), 'fmtText' => t('نص فقط'), 'useFmt' => t('اضغط لاستخدام هذا الشكل في النشر'), 'inUse' => t('المستخدم في النشر'), 'sent' => t('أُرسل %s منشور للمخزون.'), 'logT' => t('سجل التنفيذ المباشر'), 'srcBg' => t('خلفية'), 'srcPage' => t('الصفحة'), 'elapsed' => t('%s ثانية'), 'busyBg' => t('خطوة تعمل في الخلفية، ننتظرها'), 'pdfPages' => t('جارٍ تحويل صفحات PDF إلى صور…'), 'qc' => t('فحص الجودة:'), 'cats' => array_map('t', cpl_categories()),
        'ilAdj' => t('اضبط اللوجو'), 'ilTitle' => t('ضبط اللوجو على هذه الصورة'), 'ilHint' => t('اسحب اللوجو لأي مكان - حتى خارج حدود الصورة. الخط المتقطع = المنطقة الآمنة.'), 'ilSize' => t('الحجم'), 'ilOp' => t('الشفافية'), 'ilColor' => t('لون اللوجو'), 'ilPlate' => t('خلفية خلف اللوجو'), 'ilSave' => t('حفظ'), 'ilSaved' => t('تم تحديث اللوجو على الصورة.'), 'ilNone' => t('لا يوجد لوجو في ملف الشركة.'), 'ilBusy' => t('جارٍ إعادة التركيب…'),
        'slOne' => t('إعادة التصميم'), 'slOneA' => t('نولّد صورة الشريحة %s وحدها، وتبقى بقية الشرائح كما هي. هل نكمل؟'), 'ilOpen' => t('ضبط الشعار'), 'noImg' => t('بلا وسائط'), 'noImgA' => t('يصبح المنشور نصًّا فقط. الملف يبقى محفوظًا، وتعيده متى شئت بالضغط على شارته. هل نكمل؟'), 'jRetry' => t('أعد المحاولة'), 'jWhy' => t('سبب الفشل'), 'dzStale' => t('تغيّرت صورة هذا المنشور بعد أن فتحت المحرر، من زميل أو من توليد جديد. هل تحفظ تصميمك مكانها؟'), 'slPdf' => t('تنزيل PDF للينكدإن'), 'slFix' => t('أكمل الشرائح الناقصة (%s)'), 'slAsk' => t('نولّد الشرائح الناقصة وحدها (%s)، وتبقى الشرائح الجاهزة كما هي. هل نكمل؟'), 'smpT' => t('ابدأ بنموذج واحد'), 'smpH' => t('نولّد تصميم المنشور %s أولًا. إن أعجبك الأسلوب فأكمل البقية، وإن لم يعجبك فقد دفعت تكلفة صورة واحدة.'), 'smpAll' => t('ولّد الكل (%s)'),
        'ig' => t('نص إنستغرام'), 'facts' => t('الأرقام ومصادرها'), 'fOk' => t('من قاعدة المعرفة'), 'fNo' => t('بلا مصدر'), 'fAsk' => t('أرقام بلا مصدر في قاعدة المعرفة:'), 'fAsk2' => t('تأكد من صحتها. هل تعتمدها على مسؤوليتك؟'), 'fSure' => t('اعتمدها'), 'fSeq' => t('المنشور %s'), 'simT' => t('تشبه الفكرة رقم %s'), 'alts' => t('عناوين بديلة'), 'useH' => t('استخدم هذا العنوان'), 'xTwo' => t('تغريدتان: %s و%s'), 'dist' => t('توزيع الأفكار'),
        'catN' => ['pain_point' => t('مشكلة العميل'), 'educational' => t('تعليمي'), 'positioning' => t('تموضع'), 'thought_leadership' => t('رأي خبير'), 'psychological' => t('إقناع'), 'loss_aversion' => t('تجنب الخسارة'), 'opportunity_cost' => t('كلفة التأجيل'), 'differentiation' => t('ما يميزنا'), 'objection' => t('رد على اعتراض'), 'authority' => t('خبرة الشركة'), 'trust' => t('بناء ثقة'), 'direct_sell' => t('بيع مباشر'), 'indirect_sell' => t('بيع غير مباشر'), 'conversion' => t('تحويل'), 'awareness' => t('وعي'), 'engagement' => t('تفاعل'), 'consideration' => t('مقارنة واختيار'), 'leads' => t('طلبات عملاء')],
        'itAdj' => t('صمّم'), 'itReDo' => t('أعد التصميم'), 'itSaved' => t('تم حفظ التصميم ✓'),
        'layoutErr' => t('يوجد نص خارج حدود التصميم. قصّر النص أو كبّر المربع أو حرّكه للداخل قبل الحفظ.'), 'layoutWarn' => t('تنبيه: حجم بعض النصوص صغير وقد يصعب قراءته.'),
        'draftBack' => t('تم استرجاع آخر تعديل غير محفوظ.'), 'lkOn' => t('مقفول'), 'lkOff' => t('مفتوح'), 'reField' => t('إعادة توليد هذا الحقل فقط'), 'refsUsed' => t('الصور المرجعية المرسلة'),
        'refsOwn' => t('خاصة بهذا المنشور'), 'refsEdit' => t('تغيير'), 'refsNone' => t('لا توجد صور مرجعية'), 'refProduct' => t('صورة منتج'),
        'refsEditTitle' => t('مراجع هذا المنشور'), 'refsEditHint' => t('صور خاصة بهذا المنشور فقط تتجاوز مراجع الحملة عند توليد الصورة. المنتج يظهر كما هو، والمراجع للستايل فقط.'),
        'refProductSec' => t('صورة المنتج'), 'refStyleSec' => t('مراجع الستايل'), 'refUpload' => t('رفع صورة'), 'refPresets' => t('نماذج جاهزة'), 'refUsePlan' => t('استخدم مراجع الحملة'), 'refNoProd' => t('لا صورة منتج'),
        'brandNoLogo' => t('تنبيه: التصميم بدون شعار الشركة.'), 'more' => t('عرض المزيد'), 'unfold' => t('عرض المنشور كاملًا'), 'fold' => t('عرض مختصر'), 'edLose0' => t('احفظ التعديل أو ألغه أولًا.'), 'noMatch' => t('لا نتائج مطابقة للبحث.'), 'verLabel' => t('⟲ نسخة سابقة'), 'verLoaded' => t('تم تحميل النسخة - احفظ لاعتمادها'), 'cropPick' => t('اختر صورة لقصّها'),
        'calc' => t('جارٍ الحساب…'), 'costNone' => t('لا توجد بيانات تكلفة لهذه الحملة بعد (تظهر مع التوليد القادم).'), 'costTotal' => t('الإجمالي'), 'costPer' => t('لكل منشور معتمد'), 'costText' => t('النصوص'), 'costMedia' => t('الصور/الفيديو'), 'costTask' => t('المهمة'), 'costProv' => t('المزوّد'), 'costCost' => t('التكلفة'), 'itAllAsk' => t('تطبيق المكان والحجم والنمط واللون على كل التصاميم؟ (يبقى نصّ كل منشور كما هو)'), 'itAllDone' => t('تم تطبيق الإعدادات على %s تصميم.'),
        'ilTint' => ['orig' => t('الأصلي'), 'white' => t('أبيض'), 'black' => t('أسود')], 'ilPlateV' => ['none' => t('بدون'), 'light' => t('فاتحة'), 'dark' => t('داكنة')],
    ];
    
    $stepNow = !$plan ? 1 : (in_array($plan['status'], ['generating', 'paused'], true) ? 1 : 2);
    $steps = [1 => [t('الخطوة الأولى'), t('الهدف وعدد المنشورات والصور المرجعية ← تجهيز النصوص والأوصاف (بدون صور أو فيديو)')], 2 => [t('الخطوة الثانية'), t('حدد منشورات ← ولّد لها صورة أو فيديو أو كاروسيل (أو اتركها نصًا) ← أرسلها للمخزون')]];
    $plan0 = $plan; $plan = $plan && $stepNow === 1 ? $plan : null; if ($plan) echo '<ol class="grid sm:grid-cols-2 gap-2 mb-5">'; if ($plan) foreach ($steps as $n => [$h, $d]) echo '<li class="rounded-2xl border p-3 ' . ($n === $stepNow ? 'border-brand-300 bg-brand-50/60' : 'border-ink-200 bg-white') . '"><div class="flex items-center gap-2"><span class="w-6 h-6 rounded-full grid place-items-center text-xs font-bold ' . ($n === $stepNow ? 'bg-brand-600 text-[#fff]' : ($n < $stepNow ? 'bg-lime-500 text-[#fff]' : 'bg-ink-100 text-ink-500')) . '">' . ($n < $stepNow ? '✓' : $n) . '</span><b class="text-sm">' . e($h) . '</b></div><p class="text-xs text-ink-500 mt-1">' . e($d) . '</p></li>'; if ($plan) echo '</ol>';
    $plan = $plan0;
    $cfg = ['rtl' => is_rtl() ? 1 : 0, 'canAi' => can('ai.use') ? 1 : 0, 'canManage' => can('posts.manage') ? 1 : 0, 'uid' => (int)(current_user()['id'] ?? 0), 'logo' => !$plan && function_exists('kb_logo') && ($wl = kb_logo($wid)) ? url('media', ['file' => $wl['id']]) : '', 'url' => url('content_plan'), 'bank' => url('content_bank'), 'csrf' => csrf_token(), 'wid' => $wid, 'lang' => function_exists('lang') ? lang() : 'ar', 't' => $T];
    $cfg['z'] = ['wkBad' => t('اكتب أرقامًا صحيحة: حتى 26 أسبوعًا، وحتى 14 منشورًا في الأسبوع.'), 'favAsk' => t('نحذف الإعدادات المحفوظة «%s»؟'), 'goalAsk' => t('نضع الهدف الجاهز مكان ما كتبته في الخانة. هل نكمل؟'), 'dl' => t('ابدأ من'), 'fit' => t('مناسب لمنصاتك'), 'plans' => t('خطة سابقة'), 'favs' => t('إعداداتي المحفوظة'), 'save' => t('احفظ الإعدادات'), 'saveN' => t('اسم الإعدادات'), 'saved' => t('حُفظت الإعدادات. تجدها هنا في كل مرة.'), 'del' => t('حذف الإعدادات المحفوظة'), 'reset' => t('ابدأ من جديد'), 'resetAsk' => t('نمسح ما كتبته في المعالج ونعيد الإعدادات الأولى. هل تكمل؟'), 'applied' => t('طُبّقت الإعدادات. اكتب الهدف الجديد.'), 'goals' => t('أهداف جاهزة'), 'occ' => t('مناسبات قادمة'), 'occLine' => t('واربط منشورًا أو أكثر بمناسبة: %s (%s).'), 'quick' => t('راجع مباشرة'), 'quickH' => t('نكمل بإعدادات ملف شركتك'), 'vague' => t('الهدف قصير. أضف من تخاطب وماذا تريده أن يفعل، فتأتي الأفكار أدق.'), 'svc' => t('يذكر الهدف: %s. ركّز عليها وحدها'), 'svcOk' => t('ركّزنا الخطة على: %s'), 'big' => t('ستكتب %s منشورًا دفعة واحدة، بتكلفة نص تقريبية %s دولار. ابدأ بعدد أقل إن كنت تجرب. هل نكمل؟'), 'big0' => t('ستكتب %s منشورًا دفعة واحدة. ابدأ بعدد أقل إن كنت تجرب. هل نكمل؟'), 'fix' => t('صحّحه بالذكاء'), 'err' => t('تعذر الاتصال بالخادم. لم يتغير النص.'), 'fixing' => t('جارٍ التصحيح…'), 'fixed' => t('صُحّح النص. راجعه.'), 'undo' => t('تراجع'), 'byN' => t('عدد محدد'), 'byW' => t('حسب المدة'), 'tot' => t('المجموع: %s'), 'totMax' => t('المجموع %s، والحد الأعلى 200 في الخطة. قلّل المدة أو العدد.'), 'weeks' => t('طريقة تحديد العدد'), 'w' => t('أسبوع'), 'pw' => t('منشور كل أسبوع'), 'cancel' => t('إلغاء'), 'ok' => t('حفظ'),
        'goalL' => [[t('طلبات عروض أسعار'), t('نريد طلبات عروض أسعار من [من تخاطب] لخدمة [اسم الخدمة] خلال [المدة].')], [t('حجز مكالمات'), t('نريد أن يحجز [من تخاطب] مكالمة تعريفية عن [اسم الخدمة].')], [t('إطلاق خدمة جديدة'), t('نطلق [اسم الخدمة]. نريد أن يعرف [من تخاطب] ما تحله ولماذا يجربها الآن.')], [t('بناء ثقة'), t('نريد أن يرى [من تخاطب] خبرتنا في [المجال] فيختارنا عند الحاجة.')], [t('عرض لفترة محدودة'), t('عرض على [المنتج] حتى [التاريخ]. نريد أن يطلب [من تخاطب] قبل انتهائه.')], [t('فعالية أو معرض'), t('نشارك في [اسم الفعالية] يوم [التاريخ]. نريد زيارات لجناحنا وحجز مواعيد.')]],
        'occL' => $plan ? [] : cwz_occasions(), 'favL' => $plan ? [] : cwz_favs($wid, (int)(current_user()['id'] ?? 0)), 'planL' => $plan ? [] : array_map(function ($x) { return [(int)$x['id'], (string)$x['name']]; }, array_slice(cpl_plans_find('', 0, 15)[0], 0, 15)),
        'sel' => t('تحديد الكل'), 'nsel' => t('%s محددة'), 'add' => t('أضف فكرتك'), 'edit' => t('تعديل'), 'swap' => t('استبدلها'), 'swapAsk' => t('نكتب فكرة أخرى مكان هذه. يستهلك رصيدًا قليلًا. هل نكمل؟'), 'delN' => t('حذف المحددة'), 'delAsk' => t('نحذف %s فكرة من الخطة؟'), 'up' => t('نقل لأعلى'), 'down' => t('نقل لأسفل'), 'grab' => t('اسحب لإعادة الترتيب'), 'fT' => t('عنوان الفكرة'), 'fA' => t('الزاوية'), 'fS' => t('الخدمة'), 'fU' => t('الجمهور'), 'newT' => t('فكرة جديدة'), 'edT' => t('تعديل الفكرة'), 'left' => t('يتبقى نحو %s'), 'mins' => t('%s دقيقة'), 'less' => t('أقل من دقيقة'), 'carC' => t('كاروسيل إن ولّدته'), 'imgC' => t('صورة لكل منشور إن ولّدتها')];
    $cfg['z'] += ['cmds' => array_map(function ($x) { return $x[0]; }, cwz_cmds()), 'cmdAsk' => t('نعدّل هذا النص وحده: %s. يستهلك رصيدًا قليلًا. هل نكمل؟'), 'pv' => t('شكله على المنصات'), 'more' => t('… المزيد'), 'you' => (string)ws('name'), 'me' => (int)(current_user()['id'] ?? 0), 'cmp' => t('قارن بالنسخة السابقة'), 'old' => t('السابقة'), 'new' => t('الحالية'), 'back' => t('ارجع إلى السابقة'), 'close' => t('إغلاق'), 'prev' => t('السابقة'), 'next' => t('التالية'), 'slides' => t('عدّل الشرائح'), 'sl' => t('الشريحة %s'), 'slT' => t('العنوان'), 'slB' => t('النص'), 'notes' => t('ملاحظات الفريق'), 'noteP' => t('اكتب ملاحظة لزملائك'), 'noteA' => t('أضف'), 'noteD' => t('حذف الملاحظة'), 'share' => t('رابط للعميل'), 'shareH' => t('يرى من معه الرابط نصوص الخطة وصورها فقط، بلا حساب. لا يرى إلا المنشورات المعتمدة، ولا يرى الملاحظات ولا المرفوض.'), 'shareN' => t('أنشئ رابطًا لمدة'), 'days' => t('%s أيام'), 'daysM' => t('%s يومًا'), 'nil' => t('لا شيء'), 'slN' => t('عدد شرائح الكاروسيل'), 'rest' => t('الباقي كما هو في ملف الشركة أو فارغ (%s)'), 'shareC' => t('نُسخ الرابط. لا نعرضه مرة أخرى، فاحفظه الآن.'), 'shareX' => t('ألغِ الرابط'), 'shareU' => t('حدّث النسخة'), 'shareE' => t('ينتهي %s · فُتح %s مرة'), 'shareO' => t('حُفظ قبل آخر تعديل'), 'canShare' => can('posts.manage') ? 1 : 0, 'imgNo' => t('لم تُولّد صورته بعد'), 'shareD' => t('أظهر المسودات (%s)'), 'shareI' => t('معتمد: %s')];
    if (!$plan) { try { $wz = json_decode((string)setting('cpl_wiz_' . $wid . '_' . (int)(current_user()['id'] ?? 0), ''), true); if (is_array($wz) && !empty($wz['goal']) && time() - (int)($wz['_at'] ?? 0) < 14 * 86400) $cfg['wizDraft'] = $wz;
        $cq = db()->prepare("SELECT COALESCE(SUM(cost),0) FROM ai_usage WHERE workspace_id = ? AND ref LIKE 'plan:%' AND task NOT LIKE '%image%' AND task NOT LIKE '%img%' AND task NOT LIKE '%video%'"); $cq->execute([$wid]); $tc = (float)$cq->fetchColumn();
        $nq = db()->prepare('SELECT COUNT(*) FROM cp_items WHERE workspace_id = ? AND linkedin IS NOT NULL'); $nq->execute([$wid]); $tn = (int)$nq->fetchColumn(); if ($tc > 0 && $tn >= 3) $cfg['txtCost'] = round($tc / $tn, 4); } catch (Throwable $e) {} }
    if (function_exists('img_provider') && img_provider() === 'openai' && function_exists('img_openai_cost')) {
        $cfg['imgCost'] = ['high' => round(img_openai_cost('high', '1024x1536'), 4), 'medium' => round(img_openai_cost('medium', '1024x1536'), 4)];
    }
    if ($plan): $__lg = function_exists('kb_logo') ? kb_logo($wid) : null; [$__ar, $__ag, $__ab] = cpl_accent_rgb($plan);
        $__mk = function ($id) { $id = (int)$id; return ['id' => $id, 'thumb' => url('media', ['file' => $id, 'thumb' => 1]), 'full' => url('media', ['file' => $id])]; };
        $__pRefs = array_map($__mk, array_values(array_filter(array_map('intval', json_decode((string)$plan['refs'], true) ?: []))));
        $__pProds = array_map($__mk, array_values(array_filter(array_map('intval', (array)(cpl_opts($plan)['products'] ?? [])))));
        $__pPres = array_values(array_filter(array_map('strval', (array)(cpl_opts($plan)['ref_presets'] ?? [])), function ($k) { return in_array($k, ['1', '2', '3', '4', '5'], true); }));
        // شريط العرض العام (منتجات + مراجع + بريسِت) للمنشورات بلا مراجع خاصة
        $__refs = array_merge($__pProds, $__pRefs);
        foreach ($__pPres as $__pk) { $__refs[] = ['thumb' => 'assets/ref-presets/ref' . $__pk . '.webp', 'full' => 'assets/ref-presets/ref' . $__pk . '.webp']; }
        $__refSrc = ['refs' => $__pRefs, 'products' => $__pProds, 'presets' => $__pPres];
        $cfg['st'] = cst_words(); $cfg['fabric'] = 'assets/vendor/fabric-5.3.0.min.js?v=5.3.0';
        $cfg['plan'] = cpl_status($plan) + ['canEdit' => $mine($plan) ? 1 : 0, 'dims' => ['4:5' => [1080, 1350], '1:1' => [1080, 1080], '9:16' => [1080, 1920], '16:9' => [1920, 1080]][cpl_aspect($plan)], 'name' => (string)$plan['name'], 'has_logo' => $__lg ? 1 : 0, 'logo' => $__lg ? url('media', ['file' => $__lg['id']]) : '', 'accent' => sprintf('#%02x%02x%02x', $__ar, $__ag, $__ab), 'imgPrice' => cpl_img_unit_cost($plan), 'txt_effect' => (string)(cpl_opts($plan)['txt_effect'] ?? 'none'), 'design_mode' => (string)(cpl_opts($plan)['design_mode'] ?? 'ai'), 'refs' => $__refs, 'ref_src' => $__refSrc]; ?>
    <div class="flex flex-wrap items-center gap-2 mb-4">
      <a href="<?= e(url('content_plan')) ?>" class="btn-ghost !py-1.5"><?= is_rtl() ? '→' : '←' ?> <?= e(t('كل الخطط')) ?></a>
      <span class="text-sm text-ink-500 min-w-0 flex-1 truncate cpl-goal" role="button" tabindex="0" title="<?= e(t('اضغط لعرض الهدف كاملًا')) ?>" onclick="this.classList.toggle('truncate')" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click()}"><?= e((string)$plan['goal']) ?></span>
      <?php if (can('posts.manage') || can('settings.manage')): ?><button type="button" id="cp-cost-btn" class="btn-ghost !py-1.5" title="<?= e(t('تكلفة الذكاء لهذه الحملة')) ?>"><?= ui_icon('tag', 'w-4 h-4') ?><?= e(t('التكلفة')) ?></button><?php endif; ?>
      <a data-exp class="btn-ghost !py-1.5 cpz-xl<?= $cfg['plan']['ready'] ? '' : ' hidden' ?>" href="<?= e(url('content_plan', ['plan' => $plan['id'], 'export' => 'xlsx'])) ?>"><?= e(t('تنزيل Excel')) ?></a>
      <?php if (can('posts.manage')): ?><button type="button" id="cpz-share" class="btn-ghost !py-1.5" hidden><?= e(t('رابط للعميل')) ?></button><?php endif; ?>
      <details class="relative cpl-more"><summary class="btn-ghost !py-1.5 cursor-pointer"><?= e(t('خيارات أخرى')) ?> <?= ui_icon('chevron-down', 'w-4 h-4') ?></summary>
        <div class="cpl-more-m">
          <a data-exp class="cpz-xl-m" href="<?= e(url('content_plan', ['plan' => $plan['id'], 'export' => 'xlsx'])) ?>"><?= e(t('تنزيل Excel')) ?></a>
          <?php if (can('posts.manage')): ?><label class="cursor-pointer" title="<?= e(t('عدّل الملف في Excel ثم ارفعه هنا لتحديث النصوص والحالات.')) ?>"><input id="cp-imp" type="file" accept=".xlsx" class="sr-only"><?= e(t('رفع Excel معدّل')) ?></label><?php endif; ?>
          <a data-exp href="<?= e(url('content_plan', ['plan' => $plan['id'], 'export' => 'html'])) ?>"><?= e(t('تنزيل HTML')) ?></a>
          <a data-exp href="<?= e(url('content_plan', ['plan' => $plan['id'], 'export' => 'csv'])) ?>"><?= e(t('تنزيل CSV')) ?></a>
          <?php if (can('posts.manage')): ?><button type="button" id="cp-del" class="text-red-600"><?= e(t('حذف الخطة')) ?></button><?php endif; ?>
        </div></details>
    </div>
<style>
#cp-prog{border-radius:20px!important;padding:20px 22px!important;box-shadow:0 1px 2px rgba(8,21,16,.04),0 8px 24px -12px rgba(8,21,16,.10)}
#cpx-stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-bottom:16px}
#cpx-stats .s{background:var(--surface,rgb(var(--surface)));border:1px solid rgb(var(--ink-200));border-radius:18px;padding:14px 16px;position:relative;overflow:hidden}
#cpx-stats .s:before{content:"";position:absolute;inset-inline-start:0;top:0;bottom:0;width:4px;background:var(--ac)}
#cpx-stats b{display:block;font-size:26px;font-weight:800;line-height:1.1;color:var(--ac)}#cpx-stats span{font-size:12.5px;color:rgb(var(--ink-500));font-weight:600}
#cp-bar{top:72px;border-radius:16px!important;box-shadow:0 6px 20px -10px rgba(8,21,16,.18)}
.cpx-list{display:flex;flex-direction:column;gap:18px}.cpx-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(420px,1fr));gap:18px;align-items:start}
.cpx-card{background:var(--surface,rgb(var(--surface)));border:1px solid rgb(var(--ink-200));border-radius:22px;overflow:hidden;box-shadow:0 1px 2px rgba(8,21,16,.04),0 10px 30px -16px rgba(8,21,16,.14);transition:box-shadow .2s,border-color .2s}
.cpx-card:hover{border-color:rgb(var(--brand-300,147 197 253));box-shadow:0 1px 2px rgba(8,21,16,.05),0 18px 40px -18px rgba(7,138,76,.28)}
.cpx-head{display:flex;align-items:flex-start;gap:12px;padding:18px 20px 14px;border-bottom:1px solid rgb(var(--ink-100))}
.cpx-check,#cp-all{width:24px;height:24px;flex:none}.cpx-check{margin-top:5px}
.cpx-num{flex:none;width:34px;height:34px;border-radius:11px;display:grid;place-items:center;font-weight:800;font-size:14px;color:#fff;background:linear-gradient(135deg,rgb(var(--brand-500,59 130 246)),rgb(var(--brand-700,29 78 216)))}
.cpx-title{font-size:17px;font-weight:800;color:rgb(var(--ink-900));line-height:1.45;margin:0}
.cpx-angle{font-size:13px;color:rgb(var(--ink-500));margin:3px 0 0;line-height:1.6}
.cpx-chips{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}.cpx-chip{font-size:.75rem;font-weight:600;padding:3px 10px;border-radius:999px;background:rgb(var(--ink-50));border:1px solid rgb(var(--ink-200));color:rgb(var(--ink-600))}
.cpx-meta{display:flex;flex-direction:column;align-items:flex-end;gap:6px;flex:none}.cpx-human{font-size:.75rem;color:rgb(var(--ink-400))}
.cpx-status{font-size:12px;font-weight:700;padding:4px 12px;border-radius:999px}
.cpx-ink{background:rgb(var(--ink-100));color:rgb(var(--ink-700))}.cpx-green{background:#dcfce7;color:#15803d}.cpx-red{background:rgb(var(--red-100));color:#b91c1c}.cpx-amber{background:rgb(var(--amber-100));color:#b45309}
.cpx-body{display:grid;grid-template-columns:220px minmax(0,1fr);gap:20px;padding:18px 20px}
.cpx-grid .cpx-body{grid-template-columns:1fr}.cpx-grid .cpx-prev{max-width:260px;margin-inline:auto}
.cpx-prev{display:block;aspect-ratio:<?= str_replace(':', '/', cpl_aspect($plan)) ?>;border-radius:16px;overflow:hidden;background:rgb(var(--ink-100));border:1px solid rgb(var(--ink-200))}
.cpx-prev img,.cpx-prev video{width:100%;height:100%;object-fit:cover;display:block;transition:transform .35s}.cpx-prev:hover img{transform:scale(1.04)}
.cpx-ph{display:flex;flex-direction:column;justify-content:flex-end;gap:6px;padding:16px;background:linear-gradient(160deg,rgb(var(--brand-600,37 99 235)),rgb(var(--brand-600)));color:#fff}
.cpx-ph span{font-size:19px;font-weight:800;line-height:1.35}.cpx-ph small{font-size:.75rem;opacity:.75}
.cpx-qc{border:1px solid rgb(var(--amber-200));background:rgb(var(--amber-50));border-radius:12px;padding:8px 12px;margin-bottom:12px;font-size:12.5px;color:#92400e}.cpx-qc summary{cursor:pointer;font-weight:700}.cpx-qc p{margin:6px 0 0;line-height:1.7}
.cpx-tabs{display:flex;gap:4px;padding:4px;background:rgb(var(--ink-100));border-radius:12px;margin-bottom:12px;overflow-x:auto}
.cpx-tab{flex:1;white-space:nowrap;font-size:13px;font-weight:700;padding:8px 12px;border-radius:9px;color:rgb(var(--ink-500));transition:background .15s,color .15s}
.cpx-tab:hover{color:rgb(var(--ink-800))}.cpx-tab.on{background:var(--surface,rgb(var(--surface)));color:rgb(var(--brand-700,29 78 216));box-shadow:0 1px 3px rgba(8,21,16,.12)}
.cpx-pane{display:none}.cpx-pane.on{display:block}
.cpx-pane section{border:none!important;padding:0!important}.cpx-pane .cp-txt{font-size:14.5px!important;line-height:1.85;color:rgb(var(--ink-800));max-height:340px;overflow:auto}
.cpx-car{margin-top:12px;border:1px solid rgb(var(--ink-200));border-radius:14px;padding:10px 12px}.cpx-car summary{cursor:pointer;font-size:13px;font-weight:700;color:rgb(var(--ink-600));display:flex;gap:8px}
.cpx-slides{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:8px;margin-top:10px}.cpx-slides li{background:rgb(var(--ink-50));border-radius:10px;padding:8px;font-size:12px;display:flex;flex-direction:column;gap:2px}
.cpx-link{font-size:12px;font-weight:700;color:rgb(var(--brand-700,29 78 216))}
.cpx-main>.mt-3.rounded-xl{border-radius:14px!important}
.cpx-foot{display:flex;flex-wrap:wrap;gap:8px;padding:14px 20px;background:rgb(var(--ink-50));border-top:1px solid rgb(var(--ink-100))}
.cpx-btn{font-size:13.5px;font-weight:700;padding:9px 16px;border-radius:12px;background:var(--surface,rgb(var(--surface)));border:1px solid rgb(var(--ink-200));color:rgb(var(--ink-700));transition:all .15s}
.cpx-btn:hover{border-color:rgb(var(--ink-300));color:rgb(var(--ink-900))}.cpx-ok{background:rgb(var(--brand-700));border-color:rgb(var(--brand-700));color:#fff}.cpx-ok:hover{background:#15803d;color:#fff}
.cpx-skel{display:grid;gap:8px;padding:18px 20px}.cpx-skel span{height:14px;border-radius:8px;background:rgb(var(--ink-100));animation:pulse 1.4s infinite}.cpx-skel span:nth-child(2){width:80%}.cpx-skel span:nth-child(3){width:55%}
html.dark .cpx-ok,html.dark .cpx-ok:hover,html.dark .cpx-num{color:#04251a}html.dark .cpx-ok:hover{background:rgb(var(--brand-600))}
.cpx-fold .cpx-tabs,.cpx-fold .cpx-car,.cpx-fold .cpx-qc,.cpx-fold .cpx-main>.mt-3,.cpx-fold .cpx-ph,.cpx-fold .cpx-pane section>*:not(.cp-txt){display:none!important}
.cpx-fold .cpx-body{grid-template-columns:minmax(0,1fr);padding:12px 20px}.cpx-fold:has(.cpx-side img,.cpx-side video) .cpx-body{grid-template-columns:64px minmax(0,1fr);gap:12px}.cpx-fold .cpx-prev{max-width:64px;margin:0;border-radius:10px}
.cpx-fold .cpx-pane .cp-txt{max-height:none;overflow:hidden;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;white-space:normal}.cpx-fold .cpx-angle,.cpx-fold .cpx-chips{display:none}
.cpx-grid .cpx-next{grid-column:1/-1}.cpx-more{font-size:13px;font-weight:700;color:rgb(var(--brand-700));min-height:32px;margin-top:4px}
html.dark .cpx-green{background:rgba(21,128,61,.22);color:#86efac}html.dark .cpx-red{background:rgba(185,28,28,.22);color:#fca5a5}html.dark .cpx-amber,html.dark .cpx-qc{background:rgba(180,83,9,.2);border-color:rgba(180,83,9,.45);color:#fcd34d}
.cpl-more-m label:focus-within{outline:2px solid rgb(var(--brand-500))}
@media (max-width:760px){.cpx-body{grid-template-columns:1fr}.cpx-prev{max-width:240px}#cpx-stats{grid-template-columns:repeat(2,1fr)}.cpx-grid{grid-template-columns:1fr}}
</style>
    <div id="cp-prog" class="card p-4 mb-4"></div>
    <div id="cpx-stats" class="hidden"></div>
    <div id="cp-bar" class="hidden sticky z-10 card p-2 mb-3 flex flex-wrap items-center gap-2 text-sm">
      <label class="flex items-center gap-1.5 px-2 min-h-8"><input type="checkbox" id="cp-all"><?= e($T['all']) ?></label>
      <select id="cp-f" aria-label="<?= e(t('تصفية المنشورات')) ?>" class="input !mt-0 !py-1 !w-auto text-sm"><option value=""><?= e($T['f_all']) ?></option><?php foreach (['draft', 'approved', 'rejected'] as $s): ?><option value="<?= $s ?>"><?= e($T['s_' . $s]) ?></option><?php endforeach; ?><option value="live"><?= e(t('مجدول ومنشور')) ?></option><option value="qc"><?= e(t('يحتاج مراجعة')) ?></option></select>
      <input id="cp-q" type="search" aria-label="<?= e(t('بحث في المنشورات…')) ?>" class="input !mt-0 !py-1 !w-44 text-sm" placeholder="<?= e(t('بحث في المنشورات…')) ?>">
      <div class="inline-flex rounded-lg border border-ink-200 overflow-hidden">
        <button type="button" id="cp-v-list" class="px-2.5 py-1 text-sm bg-brand-50 text-brand-700" title="<?= e(t('قائمة')) ?>" aria-label="<?= e(t('قائمة')) ?>"><?= ui_icon('list', 'w-4 h-4') ?></button>
        <button type="button" id="cp-v-grid" class="px-2.5 py-1 text-sm" title="<?= e(t('شبكة')) ?>" aria-label="<?= e(t('شبكة')) ?>"><?= ui_icon('grid', 'w-4 h-4') ?></button>
      </div>
      <span class="flex-1"></span>

      <a href="<?= e(url('content_bank')) ?>" id="cp-tobank" class="btn-ghost !py-1.5 hidden"></a>
    </div>
    <div id="cp-list" class="space-y-3 pb-28"></div>
    <div id="cp-ilogo" role="dialog" aria-modal="true" aria-labelledby="il-ttl" class="hidden fixed inset-0 z-[60] bg-black/60 backdrop-blur-sm grid place-items-center p-4">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] overflow-auto">
        <div class="flex items-center justify-between gap-3 px-5 py-3 border-b border-ink-100 sticky top-0 bg-white z-10"><b id="il-ttl" class="text-ink-900 flex-1"><?= e($T['ilTitle']) ?></b><button type="button" data-ilx class="btn-ghost !py-1.5"><?= e(t('إلغاء')) ?></button><button type="button" id="il-save" class="btn-primary !py-1.5"><?= e($T['ilSave']) ?></button></div>
        <div class="p-5 flex flex-wrap items-start gap-5">
          <div class="space-y-2">
            <div id="il-prev" style="aspect-ratio:<?= str_replace(':', '/', cpl_aspect($plan)) ?>" class="relative w-64 rounded-xl overflow-hidden border border-ink-200 bg-cover bg-center bg-ink-900 select-none touch-none">
              <div class="absolute inset-[7%] border border-dashed border-[#ffffff55] rounded pointer-events-none"></div>
              <div id="il-plate" class="absolute rounded-lg pointer-events-none"></div>
              <img id="il-logo" src="" alt="" draggable="false" class="absolute object-contain cursor-grab active:cursor-grabbing">
            </div>
            <p class="text-[11px] text-ink-400 w-64"><?= e($T['ilHint']) ?></p>
            <div id="il-imgs" class="flex flex-wrap gap-1 w-64"></div>
          </div>
          <div class="space-y-3 text-sm min-w-0 flex-1">
            <div><span class="text-xs text-ink-500 block mb-1"><?= e(t('أماكن جاهزة')) ?></span>
              <div class="grid grid-cols-3 gap-1.5 w-40" dir="ltr"><?php foreach ([[14, 9], [50, 9], [86, 9], [14, 50], [50, 50], [86, 50], [14, 91], [50, 91], [86, 91]] as [$px, $py]): ?><button type="button" data-ilp="<?= $px ?>,<?= $py ?>" class="h-8 rounded-lg border border-ink-200 relative hover:border-brand-300 [&.on]:border-brand-500 [&.on]:bg-brand-50"><span class="absolute w-3 h-2 rounded-sm bg-ink-400" style="left:calc(<?= $px ?>% - 6px);top:calc(<?= $py ?>% - 4px)"></span></button><?php endforeach; ?></div></div>
            <label class="block"><span class="text-xs text-ink-500 flex justify-between"><span><?= e($T['ilSize']) ?></span><b id="il-w-v" class="tabular-nums"></b></span><input type="range" min="8" max="45" value="18" class="w-full accent-brand-600" data-ilogo="logo_w"></label>
            <label class="block"><span class="text-xs text-ink-500 flex justify-between"><span><?= e($T['ilOp']) ?></span><b id="il-o-v" class="tabular-nums"></b></span><input type="range" min="30" max="100" value="100" class="w-full accent-brand-600" data-ilogo="logo_op"></label>
            <div><span class="text-xs text-ink-500 block mb-1"><?= e($T['ilColor']) ?></span><div class="flex flex-wrap gap-1.5"><?php foreach (['orig' => t('الأصلي'), 'white' => t('أبيض'), 'black' => t('أسود')] as $v => $l): ?><label class="cursor-pointer"><input type="radio" name="il_tint" value="<?= $v ?>" class="peer sr-only"<?= $v === 'orig' ? ' checked' : '' ?>><span class="inline-flex rounded-xl border border-ink-200 px-3 py-1.5 text-sm text-ink-700 hover:border-brand-300 peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-checked:text-brand-800"><?= e($l) ?></span></label><?php endforeach; ?></div></div>
            <div><span class="text-xs text-ink-500 block mb-1"><?= e($T['ilPlate']) ?></span><div class="flex flex-wrap gap-1.5"><?php foreach (['none' => t('بدون'), 'light' => t('فاتحة'), 'dark' => t('داكنة')] as $v => $l): ?><label class="cursor-pointer"><input type="radio" name="il_plate" value="<?= $v ?>" class="peer sr-only"<?= $v === 'none' ? ' checked' : '' ?>><span class="inline-flex rounded-xl border border-ink-200 px-3 py-1.5 text-sm text-ink-700 hover:border-brand-300 peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-checked:text-brand-800"><?= e($l) ?></span></label><?php endforeach; ?></div></div>
          </div>
        </div>
      </div>
    </div>
    <div id="cp-cost" class="hidden fixed inset-0 z-[72] grid place-items-center p-4 cpl-modal" role="dialog" aria-modal="true" aria-labelledby="cp-cost-t">
      <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[85vh] overflow-auto">
        <div class="flex items-center justify-between px-4 py-3 border-b border-ink-100 sticky top-0 bg-white"><b id="cp-cost-t" class="text-ink-900"><?= e(t('تكلفة الذكاء لهذه الحملة')) ?></b><button type="button" data-cost-x aria-label="<?= e(t('إغلاق')) ?>" class="btn-ghost !py-1 !px-2">✕</button></div>
        <div id="cp-cost-body" class="p-4 text-sm text-ink-700"><?= e(t('جارٍ الحساب…')) ?></div>
        <p class="px-4 pb-4 text-[11px] text-ink-400"><?= e(t('الأرقام من سجل الاستهلاك الفعلي. تكلفة الصور تقديرية حسب المزوّد، وبعض الموديلات قد لا توفّر سعرًا دقيقًا.')) ?></p>
      </div>
    </div>
    <div id="cp-float" class="hidden fixed bottom-4 inset-x-0 z-40 px-3 pointer-events-none">
      <div class="pointer-events-auto mx-auto w-fit max-w-full rounded-2xl border border-ink-200 bg-white shadow-2xl p-2 flex flex-wrap items-center justify-center gap-2 text-sm">
        <b id="cp-fn" class="px-2 text-ink-700"></b><button type="button" id="cp-rest" class="link min-h-8" hidden></button>
        <div class="cpx-fm" id="cp-fmenu">
        <?php if (can('ai.use')): ?><button type="button" data-gen="image" class="btn-ghost !py-2"><?= ui_icon('image', 'w-4 h-4') ?><?= e(t('توليد صورة')) ?></button>
        <button type="button" data-gen="video" class="btn-ghost !py-2"><?= ui_icon('play', 'w-4 h-4') ?><?= e(t('توليد فيديو')) ?></button>
        <button type="button" data-gen="carousel" class="btn-ghost !py-2"><?= ui_icon('layers', 'w-4 h-4') ?><?= e(t('توليد كاروسيل')) ?></button><?php endif; ?>
        <?php if (can('posts.manage')): ?><button type="button" data-bulk="rejected" class="btn-ghost !py-2 text-red-600"><?= e(t('رفض')) ?></button><?php endif; ?>
        </div>
        <?php if (can('posts.manage')): ?><button type="button" data-bulk="approved" class="!py-2 px-4 rounded-xl font-semibold text-[#fff] inline-flex items-center gap-1.5" style="background:rgb(var(--brand-700))">✓ <?= e(t('إرسال للمخزون')) ?></button><?php endif; ?>
        <button type="button" id="cp-fmore" class="btn-ghost !py-2 cpx-fb" aria-expanded="false" aria-controls="cp-fmenu"><?= e(t('المزيد')) ?></button>
        <button type="button" id="cp-fx" class="px-2 min-h-8 min-w-8 text-ink-500" aria-label="<?= e(t('إلغاء التحديد')) ?>" title="<?= e(t('إلغاء التحديد')) ?>">✕</button>
      </div>
    </div>
    <?php else: [$plans, $plansN] = cpl_plans_find('', 0, 30); $kb = kb_get($wid); $svc = array_values(array_filter(array_map(function ($r) { return trim((string)($r['name'] ?? '')); }, (array)($kb['services']['rows'] ?? []))));
      $hasLogo = function_exists('kb_logo') && kb_logo($wid); ?>
    <div class="ui-head"><p><?= e(t('اكتب هدفك، ونكتب لك خطة كاملة من ملف شركتك: فكرة كل منشور ونصوصه ووصف صورته. لا نولّد صورًا هنا قبل أن تطلبها، وما تعتمده يذهب إلى مخزون المحتوى للجدولة والنشر.')) ?></p></div>
    <style>
      #cp-wiz.cpw{border:0;background:transparent;box-shadow:none;overflow:visible}
      .cpw-steps{display:flex;gap:8px;border:0!important;background:transparent!important;padding:0 0 4px;overflow-x:auto}
      .cpw-steps li{list-style:none}
      .cpw-steps button{border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));border-radius:999px;padding:8px 14px;color:rgb(var(--ink-500));font-weight:700;transition:.2s}
      .cpw-steps button span:first-child{width:22px;height:22px;background:rgb(var(--ink-100))!important;border:0!important;color:rgb(var(--ink-500))}
      .cpw-steps button.on{background:linear-gradient(90deg,rgb(var(--brand-600)),rgb(var(--brand-500)));color:#fff!important;border-color:transparent;box-shadow:0 10px 20px -8px rgba(7,138,76,.55)}
      .cpw-steps button.on span:first-child{background:rgba(255,255,255,.25)!important;color:#fff}
      .cpw-steps button.done{color:rgb(var(--brand-700))!important;border-color:rgb(var(--brand-200));background:rgb(var(--brand-50))}
      .cpw-steps button.done span:first-child{background:rgb(var(--brand-100))!important;color:rgb(var(--brand-700))}
      .cpw-grid{display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start;margin-top:14px}
      .cpw-main{background:rgb(var(--surface));border:1px solid rgb(var(--ink-200));border-radius:20px;box-shadow:0 1px 2px rgba(8,21,16,.03);min-width:0}
      .cpw-grid>*{min-width:0}
      .cpw-side{position:sticky;top:16px;display:flex;flex-direction:column;gap:14px}
      .cpw-pv{background:rgb(var(--ink-50));border:1px solid rgb(var(--ink-200));border-radius:18px;padding:14px}
      .cpw-pv-h{font-size:12px;color:rgb(var(--ink-400));margin-bottom:10px;display:flex;align-items:center;gap:6px}
      .cpw-pv-h i{width:7px;height:7px;border-radius:999px;background:rgb(var(--brand-500));box-shadow:0 0 0 4px rgba(132,204,22,.25);display:inline-block}
      .cpw-est{background:rgb(var(--surface));border:1px solid rgb(var(--ink-200));border-radius:16px;padding:12px 14px;font-size:12px;text-align:center;color:rgb(var(--ink-600))}
      .cpw-prog{background:rgb(var(--surface));border:1px solid rgb(var(--ink-200));border-radius:16px;padding:12px 14px}
      .cpw-prog-top{display:flex;justify-content:space-between;align-items:center;font-size:12px;color:rgb(var(--ink-500));margin-bottom:8px}
      .cpw-prog-top b{color:rgb(var(--brand-600));font-size:13px}
      .cpw-prog-bar{height:7px;background:rgb(var(--ink-100));border-radius:999px;overflow:hidden}
      .cpw-prog-bar i{display:block;height:100%;width:20%;background:linear-gradient(90deg,rgb(var(--brand-600)),rgb(var(--brand-500)));border-radius:999px;transition:width .45s cubic-bezier(.22,1,.36,1)}
      #cp-wiz .input,#cp-wiz select,#cp-wiz textarea{border-radius:12px}
      #cp-wiz .input:focus,#cp-wiz select:focus,#cp-wiz textarea:focus{outline:none;border-color:rgb(var(--brand-600));box-shadow:0 0 0 3px rgba(7,138,76,.14)}
      #cp-wiz .label{font-weight:700}
      .cpw-main{padding-bottom:24px}
      .cpw-head{display:flex;gap:12px;align-items:flex-start;margin-bottom:4px}
      .cpw-head-ic{width:46px;height:46px;border-radius:14px;background:linear-gradient(135deg,rgb(var(--brand-50)),#E1FDEF);color:rgb(var(--brand-600));display:grid;place-items:center;font-size:22px;flex:none;box-shadow:inset 0 0 0 1px rgba(7,138,76,.08)}
      .cpw-nav{display:flex;gap:10px;justify-content:flex-end;border-top:1px solid rgb(var(--ink-100));padding-top:16px}
      .cpw-nav>.btn-primary,.cpw-nav>.btn-ghost{justify-content:center;min-width:8rem;min-height:44px}.cpw-nav>.btn-ghost{margin-inline-end:auto}.cpw-sv{text-align:end}@media(max-width:640px){.cpw-nav{display:grid;grid-template-columns:1fr 1fr}.cpw-nav>.btn-primary,.cpw-nav>.btn-ghost{min-width:0;margin:0}.cpw-nav>.invisible{display:none}.cpw-nav>.cpz-pvb{grid-column:1/-1}}
      @media(max-width:860px){.cpw-grid{grid-template-columns:1fr}.cpw-side{position:static}}
    </style>
    <?php if (!can('ai.use')): ?><p class="cpz-miss" role="note"><?= ui_icon('alert', 'w-4 h-4') ?><span><?= e(t('إنشاء الخطة يحتاج صلاحية استخدام الذكاء الاصطناعي، وهي غير مفعلة لحسابك. اطلبها من مالك الشركة.')) ?></span></p><?php endif; ?>
    <form id="cp-wiz" class="cpw mb-6" novalidate autocomplete="off">
      <ol id="cp-steps" class="cpw-steps text-sm">
        <li><button type="button" data-go="0" class="flex items-center gap-2 px-4 py-3 whitespace-nowrap text-ink-500 [&.on]:text-brand-700 [&.on]:font-semibold [&.done]:text-ink-800"><span class="w-6 h-6 rounded-full grid place-items-center text-xs bg-white border border-ink-200">1</span><?= e(t('الهدف')) ?></button></li>
        <li><button type="button" data-go="1" class="flex items-center gap-2 px-4 py-3 whitespace-nowrap text-ink-500 [&.on]:text-brand-700 [&.on]:font-semibold [&.done]:text-ink-800"><span class="w-6 h-6 rounded-full grid place-items-center text-xs bg-white border border-ink-200">2</span><?= e(t('الجمهور')) ?></button></li>
        <li><button type="button" data-go="2" class="flex items-center gap-2 px-4 py-3 whitespace-nowrap text-ink-500 [&.on]:text-brand-700 [&.on]:font-semibold [&.done]:text-ink-800"><span class="w-6 h-6 rounded-full grid place-items-center text-xs bg-white border border-ink-200">3</span><?= e(t('الأسلوب')) ?></button></li>
        <li><button type="button" data-go="3" class="flex items-center gap-2 px-4 py-3 whitespace-nowrap text-ink-500 [&.on]:text-brand-700 [&.on]:font-semibold [&.done]:text-ink-800"><span class="w-6 h-6 rounded-full grid place-items-center text-xs bg-white border border-ink-200">4</span><?= e(t('الشكل')) ?></button></li>
        <li><button type="button" data-go="4" class="flex items-center gap-2 px-4 py-3 whitespace-nowrap text-ink-500 [&.on]:text-brand-700 [&.on]:font-semibold [&.done]:text-ink-800"><span class="w-6 h-6 rounded-full grid place-items-center text-xs bg-white border border-ink-200">5</span><?= e(t('المراجعة')) ?></button></li>
      </ol>
      <div class="cpw-grid">
      <div class="cpw-main p-5 space-y-5">
      <?php
        $chip = function (string $name, string $val, string $label, bool $on = false, string $type = 'radio', string $sub = '') { return '<label class="cursor-pointer"><input type="' . $type . '" name="' . $name . '" value="' . e($val) . '" class="peer sr-only"' . ($on ? ' checked' : '') . '><span class="inline-flex flex-col rounded-xl border border-ink-200 px-3 py-1.5 text-sm text-ink-700 transition hover:border-brand-300 peer-checked:border-brand-500 peer-checked:bg-brand-50 peer-checked:text-brand-800">' . e($label) . ($sub !== '' ? '<span class="text-[11px] text-ink-400">' . e($sub) . '</span>' : '') . '</span></label>'; };
        $kbd = function_exists('cpl_kb_defaults') ? cpl_kb_defaults($wid) : [];
        $opt = function (array $a, string $cur = '') { $h = ''; foreach ($a as $v => $l) $h .= '<option value="' . e($v) . '"' . ($v === $cur ? ' selected' : '') . '>' . e($l) . '</option>'; return $h; };
        $langs = ['ar' => t('عربي (تصميم من اليمين لليسار)'), 'en' => t('إنجليزي (تصميم من اليسار لليمين)'), 'ar_en' => t('عربي + إنجليزي (الإنجليزي أصغر وأخفت)'), 'en_ar' => t('إنجليزي + عربي (العربي أصغر وأخفت)')];
        $chanLangs = ['ar' => t('عربي'), 'en' => 'English', 'ar_en' => t('عربي ثم إنجليزي'), 'en_ar' => t('إنجليزي ثم عربي')];
        $dialects = ['' => t('حسب ملف الشركة'), 'msa' => t('فصحى'), 'saudi' => t('سعودية'), 'gulf' => t('خليجية'), 'emirati' => t('إماراتية'), 'kuwaiti' => t('كويتية'), 'egyptian' => t('مصرية'), 'levantine' => t('شامية'), 'maghrebi' => t('مغاربية مبسطة'), 'white' => t('عربية بيضاء (مفهومة لكل العرب)'), 'other' => t('أخرى (اكتبها)…')];
        $tonePresets = [t('واثقة وعملية بلا مبالغة'), t('خبيرة وتعليمية'), t('ودودة وقريبة'), t('رسمية ومحترفة'), t('جريئة وملهمة'), t('مختصرة ومباشرة')];
        $ctaPresets = [t('اطلب عرض سعر'), t('احجز مكالمة استشارية'), t('احجز عرضًا تجريبيًا'), t('تواصل عبر واتساب'), t('زر الموقع'), t('حمّل الدليل'), t('سجّل في الفعالية'), t('اطلب زيارة ميدانية')];
      ?>
      <section data-step="0" class="space-y-5">
        <div><h2 tabindex="-1" class="text-lg font-bold text-ink-900"><?= e(t('ما هدف المحتوى؟')) ?></h2><p class="text-sm text-ink-500"><?= e(t('اكتبه في جملة أو اثنتين: من تريد أن تصل إليه، وماذا تريده أن يفعل.')) ?></p></div>
        <div class="cpz-tools" id="cpz-tools"></div>
        <?php $mis = cwz_missing($kbd, (bool)$hasLogo, count($svc)); if ($mis): ?><p class="cpz-miss"><?= ui_icon('alert', 'w-4 h-4') ?><span><?= e(t('ينقص ملف شركتك: %s. إكماله يجعل المحتوى أدق.', implode(is_rtl() ? '، ' : ', ', $mis))) ?> <?php if (can('knowledge.view')): ?><a href="<?= e(url('knowledge')) ?>" class="link"><?= e(t('أكمل الملف')) ?></a><?php endif; ?></span></p><?php endif; ?>
        <label class="block"><span class="label"><?= e(t('هدف المحتوى')) ?> *</span><textarea name="goal" data-max="3000" rows="4" class="input" dir="auto" placeholder="<?= e(t('مثال: نريد طلبات عروض أسعار من مديري المشتريات في الشركات الكبيرة لخدمة تجهيز المطابخ التجارية خلال الربع القادم.')) ?>"></textarea><span id="cp-e-goal" class="cpl-err" hidden></span></label>
        <div id="cpz-goal"></div>
        <fieldset class="cpz-pf"><legend class="label"><?= e(t('أين ستنشر؟')) ?></legend><div class="flex flex-wrap gap-2"><?php foreach (['linkedin' => 'LinkedIn', 'twitter' => 'X', 'instagram' => t('إنستغرام'), 'facebook' => t('فيسبوك'), 'threads' => 'Threads', 'tiktok' => t('تيك توك'), 'snapchat' => t('سناب شات')] as $pk => $pl): ?><?= $chip('pf', $pk, $pl, false, 'checkbox') ?><?php endforeach; ?></div><small class="text-xs text-ink-500 block mt-1.5"><?= e(t('اختياري. يحدد النصوص التي نكتبها والمقاس المناسب. إن لم تختر منصة كتبنا لها كلها.')) ?></small></fieldset>
        <fieldset class="cpw-want"><legend class="label"><?= e(t('ماذا نجهّز لك مع كل منشور؟')) ?></legend>
          <div class="cpw-want-g">
          <?php foreach ([['video', 'play', t('وصف فيديو'), t('مشهد قصير جاهز لتوليد الفيديو')], ['carousel', 'layers', t('كاروسيل'), t('نص كل شريحة وتصميمها')], ['humanize', 'pencil', t('صياغة طبيعية'), t('أسلوب بشري بلا عبارات آلية')], ['qc', 'check', t('فحص وتصحيح تلقائي'), t('نراجع كل منشور ونصلح أخطاءه')]] as [$wn, $wi, $wt, $wd]): ?>
          <label class="cpw-w"><input type="checkbox" name="<?= $wn ?>" class="sr-only" checked><span class="cpw-w-i"><?= ui_icon($wi, 'w-5 h-5') ?></span><span class="cpw-w-t"><b><?= e($wt) ?></b><small><?= e($wd) ?></small></span><i class="cpw-w-s" aria-hidden="true"></i></label>
          <?php endforeach; ?>
          </div></fieldset>
        <div class="grid sm:grid-cols-2 gap-4 items-start">
          <label class="block"><span class="label"><?= e(t('عدد المنشورات')) ?></span><input name="count" type="number" min="1" max="200" value="6" class="input !mt-0 w-full" placeholder="6"><span id="cp-e-count" class="cpl-err" hidden></span></label>
          <label class="block" id="cp-sln"><span class="label"><?= e(t('عدد شرائح الكاروسيل')) ?></span><select name="slides" class="input !mt-0 w-full"><?php for ($i = 3; $i <= CFL_MAX; $i++): ?><option value="<?= $i ?>"<?= $i === 5 ? ' selected' : '' ?>><?= $i ?></option><?php endfor; ?></select></label>
          <label class="block"><span class="label"><?= e(t('اسم الخطة (اختياري)')) ?></span><input name="name" maxlength="150" class="input !mt-0" dir="auto"></label>
        </div>
      </section>
      <section data-step="1" class="space-y-5 hidden">
        <div><h2 tabindex="-1" class="text-lg font-bold text-ink-900"><?= e(t('من تخاطب؟')) ?></h2><p class="text-sm text-ink-500"><?= e(t('كلما كان الجمهور أدق كان المحتوى أقوى. يمكنك تركها فارغة لنعتمد على ملف الشركة.')) ?></p></div>
      <label class="block"><span class="label"><?= e(t('الجمهور المستهدف')) ?> <span class="text-xs text-ink-400"><?= e(t('(من ملف الشركة، عدّله لهذه الحملة)')) ?></span></span><textarea name="audience" data-max="1500" rows="2" class="input" dir="auto" placeholder="<?= e(t('مثال: مديرو المشتريات والمرافق في الفنادق والمستشفيات بالسعودية')) ?>"><?= e((string)($kbd['audience'] ?? '')) ?></textarea></label>
      <label class="block"><span class="label"><?= e(t('نبذة عن الشركة')) ?> <span class="text-xs text-ink-400"><?= e(t('(من ملف الشركة، تُستخدم كسياق)')) ?></span></span><textarea name="about" data-max="1500" rows="2" class="input" dir="auto"><?= e((string)($kbd['about'] ?? '')) ?></textarea></label>
      <?php if ($svc): ?><div id="cp-svc-wrap"><div class="flex items-center flex-wrap gap-2"><span class="label !mb-0"><?= e(t('ركّز على خدمات (من ملف الشركة)')) ?></span><span class="text-xs text-ink-400">·</span><button type="button" data-svc="all" class="text-xs font-semibold text-brand-700 hover:underline"><?= e(t('تحديد الكل')) ?></button><button type="button" data-svc="none" class="text-xs font-semibold text-ink-500 hover:underline"><?= e(t('إلغاء تحديد الكل')) ?></button></div><div class="flex flex-wrap gap-2 mt-1.5"><?php foreach (array_slice($svc, 0, 30) as $s): ?><label class="inline-flex items-center gap-1.5 rounded-full border border-ink-200 px-3 py-1 text-sm has-[:checked]:border-brand-400 has-[:checked]:bg-brand-50"><input type="checkbox" name="services" value="<?= e($s) ?>" checked><?= e($s) ?></label><?php endforeach; ?></div>
      <script>(function(){var w=document.getElementById('cp-svc-wrap');if(!w)return;w.addEventListener('click',function(e){var b=e.target.closest('[data-svc]');if(!b)return;var on=b.getAttribute('data-svc')==='all';w.querySelectorAll('input[name=services]').forEach(function(c){c.checked=on;});});})();</script></div><?php endif; ?>
      </section>
      <section data-step="2" class="space-y-5 hidden">
        <div><h2 tabindex="-1" class="text-lg font-bold text-ink-900"><?= e(t('بأي لغة وأسلوب؟')) ?></h2><p class="text-sm text-ink-500"><?= e(t('الإعداد الافتراضي يناسب أغلب الحالات؛ غيّر ما تحتاجه فقط.')) ?></p></div>
        <div class="grid sm:grid-cols-2 gap-4">
          <label class="block"><span class="label"><?= e(t('اللغة')) ?></span>
            <select name="lang_all" class="input"><?= $opt($langs, 'ar') ?></select></label>
          <label class="block"><span class="label"><?= e(t('اللهجة العربية')) ?></span>
            <select name="dialect_k" class="input"><?= $opt($dialects, $kbd['dialect_k'] ?? '') ?></select>
            <input name="dialect_other" maxlength="120" aria-label="<?= e(t('اللهجة أو الأسلوب')) ?>" class="input hidden mt-2" placeholder="<?= e(t('اكتب اللهجة أو الأسلوب (مثال: سعودية رسمية بمصطلحات تقنية إنجليزية)')) ?>"></label>
        </div>
        <p id="cp-dial-ex" class="rounded-xl bg-ink-50 px-3 py-2 text-sm text-ink-600 hidden"></p>
        <details class="group rounded-xl border border-ink-200" id="cp-lang"><summary class="cursor-pointer text-sm font-medium text-ink-700 select-none px-3 py-2.5 flex items-center gap-2"><?= ui_icon('sliders', 'w-4 h-4 text-ink-400') ?><?= e(t('تخصيص لغة كل قناة')) ?><span class="text-xs text-ink-400 font-normal"><?= e(t('(اتركه ليتبع الاختيار الأساسي)')) ?></span></summary>
          <div class="border-t border-ink-100 divide-y divide-ink-50">
            <?php $imgLangs = ['ar' => t('عربي'), 'en' => 'English', 'ar_en' => t('عربي ثم إنجليزي (أصغر وأخفت)'), 'en_ar' => t('إنجليزي ثم عربي (أصغر وأخفت)'), 'none' => t('بدون نص')]; foreach (['lang_li' => [t('النص الطويل'), 'file'], 'lang_x' => [t('النص القصير'), 'hash'], 'lang_img' => [t('النص على الصور والشرائح'), 'image'], 'lang_vo' => [t('التعليق الصوتي في الفيديو'), 'mic']] as $nm => [$lab, $ic]): $o = $nm === 'lang_img' ? $imgLangs : $chanLangs; ?>
            <label class="flex items-center gap-3 px-3 py-2.5"><span class="flex items-center gap-2 text-sm text-ink-600 min-w-0 flex-1"><?= ui_icon($ic, 'w-4 h-4 text-ink-400 shrink-0') ?><span class="truncate"><?= e($lab) ?></span></span><select name="<?= $nm ?>" class="input !mt-0 !py-1.5 !w-auto min-w-[9rem]"><?= $opt($o, 'ar') ?></select></label>
            <?php endforeach; ?>
          </div>
        </details>
        <label class="block"><span class="label"><?= e(t('النبرة')) ?></span>
          <input name="tone" maxlength="200" class="input" list="cp-tones" dir="auto" value="<?= e((string)($kbd['tone'] ?? '')) ?>" placeholder="<?= e(t('اكتب أو اختر من القائمة')) ?>">
          <datalist id="cp-tones"><?php foreach ($tonePresets as $tp) echo '<option value="' . e($tp) . '">'; ?></datalist></label>
        <label class="block"><span class="label"><?= e(t('الدعوة للإجراء')) ?></span>
          <input name="cta" maxlength="300" class="input" list="cp-ctas" dir="auto" value="<?= e((string)($kbd['cta'] ?? '')) ?>" placeholder="<?= e(t('اكتب أو اختر من القائمة')) ?>">
          <datalist id="cp-ctas"><?php foreach ($ctaPresets as $cp) echo '<option value="' . e($cp) . '">'; ?></datalist></label>
        <label class="block"><span class="label"><?= e(t('تجنّب (اختياري)')) ?></span><input name="avoid" data-max="600" class="input" dir="auto" placeholder="<?= e(t('كلمات أو وعود أو أساليب لا تريدها')) ?>"></label>
      </section>
      <section data-step="3" class="space-y-5 hidden">
        <div><h2 tabindex="-1" class="text-lg font-bold text-ink-900"><?= e(t('شكل التصميمات')) ?></h2><p class="text-sm text-ink-500"><?= e(t('ارفع تصميمات تعجبك وحدد مكان الشعار. كل ذلك اختياري.')) ?></p></div>
      <div class="flex items-center gap-2 pt-1"><h3 class="text-base font-bold text-ink-900"><?= e(t('إعدادات الصور')) ?></h3><span class="h-px flex-1 bg-ink-100"></span></div>
      <div>
        <span class="label"><?= e(t('طريقة إخراج التصميم')) ?></span>
        <p class="text-xs text-ink-500 mb-2"><?= e(t('أهم اختيار: كيف يخرج شكل المنشور النهائي.')) ?></p>
        <?php $dmodes = [
          'ai' => ['', t('ذكاء اصطناعي'), t('الأقرب إلى التصميمات المرجعية والأكثر تنوعًا. يُرسم النص داخل الصورة، فقد يخطئ أحيانًا في الحروف العربية.')],
          'layout' => ['', t('قوالب تخطيط'), t('نولّد الصورة، ثم نكتب العنوان فوقها بألوان شركتك. النص العربي صحيح دائمًا.')],
        ]; ?>
        <div class="grid sm:grid-cols-2 gap-2" id="cp-dmode">
          <?php foreach ($dmodes as $mk => [$mi, $ml, $md]): ?>
          <label class="cursor-pointer"><input type="radio" name="design_mode" value="<?= e($mk) ?>" class="peer sr-only" <?= $mk === 'layout' ? 'checked' : '' ?>>
            <span class="block h-full rounded-xl border border-ink-200 p-3 transition hover:border-brand-300 peer-checked:border-brand-500 peer-checked:bg-brand-50">
              <span class="cpz-ex cpz-ex-<?= $mk ?>" aria-hidden="true"><i></i><b><?= e($mk === 'ai' ? t('نص مرسوم') : t('نص مكتوب')) ?></b></span>
              <b class="block text-sm text-ink-900 mt-1"><?= e($ml) ?></b>
              <span class="block text-xs text-ink-500 mt-0.5 leading-snug"><?= e($md) ?></span>
            </span>
          </label>
          <?php endforeach; ?>
        </div>
        <div id="cp-layout-wrap" class="mt-3">
          <span class="label !text-sm"><?= e(t('القالب')) ?></span>
          <div class="flex gap-2 overflow-x-auto pb-1" id="cp-layouts">
            <?php foreach (cpl_layouts() as $lk => $ll): ?>
            <label class="shrink-0 cursor-pointer"><input type="radio" name="layout" value="<?= e($lk) ?>" class="peer sr-only" <?= $lk === 'full' ? 'checked' : '' ?>>
              <span class="flex flex-col items-center gap-1 w-24 rounded-xl border border-ink-200 p-1.5 transition hover:border-brand-300 peer-checked:border-brand-500 peer-checked:bg-brand-50">
                <span class="cpz-ly cpz-ly-<?= e($lk) ?>" aria-hidden="true"><i></i><b></b></span>
                <span class="text-[11px] font-semibold text-center leading-tight"><?= e($ll) ?></span>
              </span>
            </label>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div>
        <span class="label"><?= e(t('تصميمات مرجعية (اختياري، حتى 12 صورة أو صفحة PDF)')) ?></span>
        <p class="text-xs text-ink-500 mb-2"><?= e(t('نحلل ألوانها وخطوطها وتكوينها، ونطبق أسلوبها على صورك دون نسخ محتواها.')) ?> <?= $hasLogo ? e(t('ونضع شعار شركتك في المكان الذي تختاره.')) : '' ?></p>
        <div id="cp-refs" class="flex flex-wrap gap-2"></div>
        <div class="flex flex-wrap gap-2 mt-2"><label class="btn-ghost !py-1.5 cursor-pointer"><input id="cp-ref-in" type="file" accept="image/*,application/pdf,.pdf" multiple class="hidden"><?= ui_icon('upload', 'w-4 h-4') ?><?= e(t('أضف صورًا أو PDF')) ?></label><button type="button" id="cp-ref-lib" class="btn-ghost !py-1.5"><?= ui_icon('image', 'w-4 h-4') ?><?= e(t('اختر من مكتبة الوسائط')) ?></button></div>
        <div class="mt-3">
          <p class="text-xs text-ink-500 mb-1.5"><?= e(t('أو اختر من نماذج جاهزة احترافية (اضغط لإضافته كمرجع):')) ?></p>
          <div class="flex gap-2 overflow-x-auto pb-1">
            <?php foreach ([1 => t('إشراق المنتج'), 2 => t('نيون رياضي'), 3 => t('نظيف أزرق'), 4 => t('بنفسجي إبداعي'), 5 => t('أعمال راقية')] as $rk => $rl): ?>
            <button type="button" class="cp-ref-preset shrink-0 relative w-28 group" data-k="<?= $rk ?>" title="<?= e(t('أضِف «%s» كمرجع', $rl)) ?>">
              <img src="assets/ref-presets/ref<?= $rk ?>.webp?v=<?= e(APP_VERSION) ?>" alt="<?= e($rl) ?>" class="w-28 h-36 object-cover rounded-xl border border-ink-200 transition group-hover:border-brand-400 group-hover:shadow-lg" loading="lazy">
              <span data-ov class="absolute inset-0 grid place-items-center opacity-0 group-hover:opacity-100 transition bg-black/30 rounded-xl text-white text-xl font-bold" style="height:9rem">+</span>
              <span class="block text-xs text-ink-500 text-center mt-1 leading-tight"><?= e($rl) ?></span>
            </button>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div>
        <span class="label"><?= e(t('صور المنتج (اختياري، حتى 6 صور)')) ?></span>
        <p class="text-xs text-ink-500 mb-2"><?= e(t('إن كان لديك منتج (علبة، عبوة، جهاز…)، فارفع صوره ليظهر داخل كل تصميم بشكله الحقيقي.')) ?></p>
        <div id="cp-prods" class="flex flex-wrap gap-2"></div>
        <div class="flex flex-wrap gap-2 mt-2"><label class="btn-ghost !py-1.5 cursor-pointer"><input id="cp-prod-in" type="file" accept="image/*" multiple class="hidden"><?= ui_icon('upload', 'w-4 h-4') ?><?= e(t('أضف صور المنتج')) ?></label><button type="button" id="cp-prod-lib" class="btn-ghost !py-1.5"><?= ui_icon('image', 'w-4 h-4') ?><?= e(t('اختر من مكتبة الوسائط')) ?></button></div>
      </div>
      <p id="cp-q-ai" class="text-sm text-ink-600" hidden><?= e(t('جودة الصور: الأعلى دائمًا مع هذه الطريقة، لأن العنوان يُرسم داخل الصورة.')) ?><?php if (!empty($cfg['imgCost']['high'])): ?> <bdi>$<?= e((string)$cfg['imgCost']['high']) ?></bdi> <?= e(t('للصورة')) ?><?php endif; ?></p>
      <div id="cp-q-wrap">
        <span class="label"><?= e(t('جودة الصور')) ?></span>
        <p class="text-xs text-ink-500 mb-2"><?= e(t('«الأعلى» ينتج تصاميم بمستوى الوكالات بتفاصيل وإضاءة أغنى (تكلفة أعلى). «جيدة» أسرع وأقل تكلفة.')) ?></p>
        <div class="flex gap-2">
          <?php foreach (['high' => [t('الأعلى (موصى به)'), t('مستوى وكالات')], 'medium' => [t('جيدة'), t('تكلفة أقل')]] as $qk => [$ql, $qd]): ?>
          <label class="shrink-0 cursor-pointer"><input type="radio" name="img_q" value="<?= e($qk) ?>" class="peer sr-only" <?= $qk === 'high' ? 'checked' : '' ?>>
            <span class="flex flex-col items-center justify-center gap-0.5 min-w-32 min-h-16 h-full rounded-xl border border-ink-200 px-3 py-2 whitespace-nowrap text-center transition hover:border-brand-300 peer-checked:border-brand-500 peer-checked:bg-brand-50">
              <span class="text-sm font-semibold"><?= e($ql) ?></span>
              <span class="text-xs text-ink-500"><?= e($qd) ?><?php if (!empty($cfg['imgCost'][$qk])): ?> · <bdi>$<?= e((string)$cfg['imgCost'][$qk]) ?></bdi> <?= e(t('للصورة')) ?><?php endif; ?></span>
            </span></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div>
        <span class="label"><?= e(t('حجم الصور')) ?></span>
        <p class="text-xs text-ink-500 mb-2"><?= e(t('نسبة أبعاد التصميمات المولّدة.')) ?></p>
        <div class="flex gap-2 flex-wrap">
          <?php foreach (['4:5' => [t('طولي'), '4:5', 'w-10 h-12'], '1:1' => [t('مربع'), '1:1', 'w-11 h-11'], '9:16' => [t('ستوري'), '9:16', 'w-8 h-14'], '16:9' => [t('عرضي'), '16:9', 'w-14 h-8']] as $ak => [$al, $ar, $box]): ?>
          <label class="shrink-0 cursor-pointer"><input type="radio" name="aspect" value="<?= e($ak) ?>" class="peer sr-only" <?= $ak === '4:5' ? 'checked' : '' ?>>
            <span class="flex flex-col items-center justify-center gap-1 min-w-20 min-h-24 h-full rounded-xl border border-ink-200 px-3 py-2 whitespace-nowrap text-center transition hover:border-brand-300 peer-checked:border-brand-500 peer-checked:bg-brand-50">
              <span class="<?= $box ?> rounded border-2 border-ink-300 bg-ink-100"></span>
              <span class="text-xs font-semibold"><?= e($al) ?> <span class="text-ink-400" dir="ltr"><?= e($ar) ?></span></span>
            </span></label>
          <?php endforeach; ?>
        </div>
      </div>
      <div id="cpz-va"><span class="label"><?= e(t('مقاس الفيديو')) ?></span><div class="flex flex-wrap gap-2"><?= $chip('vid_aspect', '9:16', t('طولي للريلز وتيك توك'), true) . $chip('vid_aspect', '16:9', t('عرضي لليوتيوب والموقع')) ?></div></div>
      <?php $lgRow = function_exists('kb_logo') ? kb_logo($wid) : null; ?>
      <div class="rounded-2xl border border-ink-200 p-4">
        <span class="label"><?= e(t('اللوجو على التصميم')) ?></span>
        <?php if (!$lgRow): ?><p class="text-sm text-amber-700"><?= e(t('لا يوجد لوجو في ملف الشركة. أضفه من قاعدة المعرفة ليُركَّب على الصور تلقائيًا.')) ?> <a class="link" href="<?= e(url('knowledge')) ?>"><?= e(t('قاعدة المعرفة')) ?></a></p>
        <?php else: ?>
        <p class="text-xs text-ink-500 mb-3"><?= e(t('نضع شعار شركتك الأصلي على كل صورة وشريحة. إن لم يظهر على الخلفية، حوّلناه تلقائيًا إلى الأبيض أو الأسود.')) ?></p>
        <div class="flex items-center gap-3 flex-wrap">
          <div id="cp-lthumb" class="relative w-16 h-20 rounded-lg border border-ink-200 bg-cover bg-center overflow-hidden shrink-0" style="background-color:#0B3A23;background-image:linear-gradient(135deg,#0B3A23,#157545)"><img id="cp-lthumb-logo" src="<?= e(url('media', ['file' => $lgRow['id']])) ?>" alt="" class="absolute object-contain"></div>
          <button type="button" id="cp-logo-open" class="btn-ghost"><?= ui_icon('image', 'w-4 h-4') ?><?= e(t('اضبط اللوجو ومكانه')) ?></button>
          <label class="flex items-center gap-1.5 text-sm"><input type="checkbox" name="logo_on" checked><?= e(t('ركّب اللوجو على الصور')) ?></label>
        </div>
        <input type="hidden" name="logo_x" value="86"><input type="hidden" name="logo_y" value="9">
        <input type="hidden" name="logo_w" value="18"><input type="hidden" name="logo_op" value="100">

        <div id="cp-logo-modal" role="dialog" aria-modal="true" aria-labelledby="cp-logo-t" class="hidden fixed inset-0 z-[60] bg-black/60 backdrop-blur-sm grid place-items-center p-4">
          <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] overflow-auto">
            <div class="flex items-center justify-between gap-3 px-5 py-3 border-b border-ink-100 sticky top-0 bg-white z-10"><b id="cp-logo-t" class="text-ink-900"><?= e(t('ضبط اللوجو')) ?></b><button type="button" id="cp-logo-done" class="btn-primary !py-1.5"><?= e(t('تم')) ?></button></div>
            <div class="p-5 flex flex-wrap items-start gap-5">
              <div class="space-y-2">
                <div id="cp-lprev" class="relative w-64 aspect-[4/5] rounded-xl overflow-hidden border border-ink-200 bg-cover bg-center select-none touch-none" style="background-color:#0B3A23;background-image:linear-gradient(135deg,#0B3A23,#157545)">
                  <div class="absolute inset-[7%] border border-dashed border-[#ffffff55] rounded pointer-events-none"></div>
                  <div id="cp-lplate" class="absolute rounded-lg pointer-events-none"></div>
                  <img id="cp-lprev-logo" src="<?= e(url('media', ['file' => $lgRow['id']])) ?>" alt="" draggable="false" class="absolute object-contain cursor-grab active:cursor-grabbing" title="<?= e(t('اسحب اللوجو لأي مكان، حتى خارج الإطار')) ?>">
                </div>
                <p class="text-[11px] text-ink-400 w-64"><?= e(t('اسحب اللوجو لأي مكان - حتى خارج حدود الصورة. الخط المتقطع = المنطقة الآمنة.')) ?></p>
                <div id="cp-lbgs" class="flex flex-wrap gap-1 w-64"></div>
              </div>
              <div class="space-y-3 text-sm min-w-0 flex-1">
                <div><span class="text-xs text-ink-500 block mb-1"><?= e(t('أماكن جاهزة')) ?></span>
                  <div class="grid grid-cols-3 gap-1.5 w-40" dir="ltr"><?php foreach (['top-left' => [14, 9], 'top-center' => [50, 9], 'top-right' => [86, 9], 'middle-left' => [14, 50], 'center' => [50, 50], 'middle-right' => [86, 50], 'bottom-left' => [14, 91], 'bottom-center' => [50, 91], 'bottom-right' => [86, 91]] as $pos => [$px, $py]): ?><button type="button" data-lp="<?= $px ?>,<?= $py ?>" class="h-8 rounded-lg border border-ink-200 relative hover:border-brand-300 [&.on]:border-brand-500 [&.on]:bg-brand-50"><span class="absolute w-3 h-2 rounded-sm bg-ink-400" style="left:calc(<?= $px ?>% - 6px);top:calc(<?= $py ?>% - 4px)"></span></button><?php endforeach; ?></div></div>
                <label class="block"><span class="text-xs text-ink-500 flex justify-between"><span><?= e(t('الحجم')) ?></span><b id="cp-lw-v" class="tabular-nums"></b></span><input type="range" min="8" max="45" value="18" class="w-full accent-brand-600" data-logo="logo_w"></label>
                <label class="block"><span class="text-xs text-ink-500 flex justify-between"><span><?= e(t('الشفافية')) ?></span><b id="cp-lo-v" class="tabular-nums"></b></span><input type="range" min="30" max="100" value="100" class="w-full accent-brand-600" data-logo="logo_op"></label>
                <div><span class="text-xs text-ink-500 block mb-1"><?= e(t('لون اللوجو')) ?></span><div class="flex flex-wrap gap-1.5"><?php foreach (['orig' => t('الأصلي'), 'white' => t('أبيض'), 'black' => t('أسود')] as $v => $l) echo $chip('logo_tint', $v, $l, $v === 'orig'); ?></div></div>
                <div><span class="text-xs text-ink-500 block mb-1"><?= e(t('خلفية خلف اللوجو')) ?></span><div class="flex flex-wrap gap-1.5"><?php foreach (['none' => t('بدون'), 'light' => t('فاتحة'), 'dark' => t('داكنة')] as $v => $l) echo $chip('logo_plate', $v, $l, $v === 'none'); ?></div></div>
              </div>
            </div>
          </div>
        </div>
        <?php endif; ?>
      </div>
      <div id="cp-text-group" class="flex items-center gap-2 pt-2"><h3 class="text-base font-bold text-ink-900"><?= e(t('إعدادات النص على التصميم')) ?></h3><span class="h-px flex-1 bg-ink-100"></span></div>
      <?php $cpFonts = ['auto' => [t('تلقائي حسب هوية الشركة'), ''], 'Cairo' => ['Cairo', 'geometric humanist sans, clean and modern'], 'Alexandria' => ['Alexandria', 'clean modern geometric sans'], 'Tajawal' => ['Tajawal', 'modern geometric sans, friendly'], 'Almarai' => ['Almarai', 'neutral rounded sans, highly legible'], 'Changa' => ['Changa', 'bold condensed display'], 'El Messiri' => ['El Messiri', 'elegant contemporary with calligraphic touch'], 'Reem Kufi' => ['Reem Kufi', 'kufic geometric display'], 'Amiri' => ['Amiri', 'classic Naskh serif, editorial'], 'Lateef' => ['Lateef', 'traditional Arabic'], 'IBM Plex Sans Arabic' => ['IBM Plex Sans Arabic', 'technical corporate sans']]; ?>
      <div id="cp-font-wrap">
        <span class="label"><?= e(t('خط العناوين')) ?></span>
        <p class="text-xs text-ink-500 mb-2"><?= e(t('يُستخدم كأسلوب للنص الذي نطبعه على الصور والشرائح (في وضع «قوالب تخطيط»).')) ?></p>
        <div class="grid sm:grid-cols-2 gap-3 items-stretch">
          <div class="space-y-2">
            <select name="font" id="cp-font-sel" aria-label="<?= e(t('خط العناوين')) ?>" class="input !py-2.5">
              <?php foreach ($cpFonts as $fk => [$fl, $fd]): ?>
              <option value="<?= e($fk) ?>" data-fam="<?= $fk === 'auto' ? '' : e($fk) ?>" <?= $fk === 'auto' ? 'selected' : '' ?>><?= e($fl) ?></option>
              <?php endforeach; ?>
            </select>
            <select name="txt_effect" id="cp-fx-sel" aria-label="<?= e(t('تأثير العنوان')) ?>" class="input !py-2.5">
              <?php foreach (['none' => t('بدون تأثير'), 'shadow' => t('ظل'), 'outline' => t('حدود (خط حول الحروف)'), 'sticker' => t('ستيكر (حدود بيضاء سميكة)'), '3d' => t('ثري دي (بروز ملوّن)'), 'gold' => t('ذهبي معدني'), 'glow' => t('توهّج (نيون)')] as $fxk => $fxl): ?>
              <option value="<?= e($fxk) ?>" <?= $fxk === 'none' ? 'selected' : '' ?>><?= e($fxl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="rounded-xl border border-ink-200 grid place-items-center px-4 py-4 overflow-hidden" style="background:linear-gradient(135deg,#0B301E,rgb(var(--brand-600)))">
            <div id="cp-font-prev" class="text-center leading-tight text-white">
              <div class="text-3xl font-extrabold"><?= e(t('عنوان تجريبي')) ?></div>
              <div class="text-base mt-1.5 opacity-90" dir="ltr">Sample Heading</div>
            </div>
          </div>
        </div>
      </div>
      </section>
      <section data-step="4" class="space-y-5 hidden">
        <div><h2 tabindex="-1" class="text-lg font-bold text-ink-900"><?= e(t('مراجعة قبل الكتابة')) ?></h2><p class="text-sm text-ink-500"><?= e(t('راجع اختياراتك. يمكنك العودة إلى أي خطوة من الأعلى.')) ?></p></div>
        <dl id="cp-sum" class="grid sm:grid-cols-2 gap-x-6 gap-y-2 text-sm"></dl>
      </section>
        <div class="cpw-nav">
          <button type="button" id="cp-back" class="btn-ghost invisible"><?= e(t('السابق')) ?></button>
          <button type="button" id="cp-next" class="btn-primary"><?= e(t('التالي')) ?></button>
          <button type="submit" id="cp-go" class="btn-primary hidden"<?= can('ai.use') ? '' : ' disabled' ?>><?= e(t('اكتب الخطة')) ?></button>
          <button type="button" id="cpz-pvb" class="btn-ghost cpz-pvb" aria-expanded="false"><?= ui_icon('eye', 'w-4 h-4') ?><?= e(t('معاينة')) ?></button>
        </div>
        <p class="text-[11px] text-ink-400 cpw-sv"><?= e(t('المسودة تُحفظ تلقائيًّا أثناء الكتابة، وتجدها على أي جهاز.')) ?></p>
      </div>
      <aside class="cpw-side">
        <div class="cpw-prog">
          <div class="cpw-prog-top"><span><?= e(t('التقدّم')) ?></span><b id="cp-progn">1 / 5</b></div>
          <div class="cpw-prog-bar"><i id="cp-progfill"></i></div>
        </div>
        <div class="cpw-pv">
          <div class="cpw-pv-h"><i></i> <?= e(t('معاينة حيّة · قبل استهلاك أي رصيد')) ?></div>
          <div id="cp-preview" class="grid place-items-center"></div>
        </div>
        <div id="cp-est" class="cpw-est"></div>
      </aside>
      </div>
    </form>
    <?php if ($plans): ?>
    <div class="flex flex-wrap items-center gap-2 mb-2"><h2 class="font-bold flex-1"><?= e(t('خطط المحتوى السابقة')) ?> <small class="text-ink-400 font-normal"><bdi id="cpl-n"><?= $plansN ?></bdi></small></h2><?php if (count($plans) > 6): ?><input type="search" id="cpl-q" aria-label="<?= e(t('ابحث باسم الخطة…')) ?>" class="input !mt-0 !h-9 !w-56 !text-sm" placeholder="<?= e(t('ابحث باسم الخطة…')) ?>"><?php endif; ?></div>
    <div class="card divide-y divide-ink-100" id="cpl-box">
      <?php foreach ($plans as $p) $planRow($p); ?>
    </div>
    <div class="card hidden" id="cpl-none"><div class="ds-empty"><div class="ds-empty-ico"><?= ui_icon('search', 'w-6 h-6') ?></div><?= e(t('لا توجد خطة بهذا الاسم.')) ?></div></div>
    <?php $cfg['media'] = url('media'); $cfg['designer'] = url('designer'); ?><script>window.CP = <?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;</script>
    <script>(function(){
      var tg=document.getElementById('cp-text-group'); if(tg&&window.matchMedia('(max-width:640px)').matches){ tg.classList.add('cpl-col'); tg.setAttribute('role','button'); tg.addEventListener('click',function(){ tg.classList.toggle('cpl-col'); }); }
      var ERR=C0(),box=document.getElementById('cpl-box'); function C0(){return <?= json_encode(t('حصلت مشكلة. حاول مرة أخرى.'), JSON_UNESCAPED_UNICODE) ?>;} function bad(j){if(window.fxToast)fxToast((j&&j.error)||ERR,'error');} if(!box||!window.CP)return; var C=window.CP;
      var q=document.getElementById('cpl-q'), none=document.getElementById('cpl-none'), total=<?= (int)$plansN ?>, all0=total, sq=0, qt, more=document.createElement('button');
      more.type='button'; more.className='btn-ghost w-full mt-2'; box.parentNode.insertBefore(more,box.nextSibling);
      function cnt(){ return box.querySelectorAll('[data-plan]').length; }
      function paintMore(){ var l=total-cnt(); more.hidden=l<=0; more.disabled=false; more.textContent=<?= json_encode(t('عرض المزيد'), JSON_UNESCAPED_UNICODE) ?>+' ('+l+')'; box.hidden=!cnt(); none.classList.toggle('hidden',!!cnt()); }
      function pull(add){ var my=++sq; more.disabled=true; fetch(C.url+(C.url.indexOf('?')<0?'?':'&')+'ajax=plans&off='+(add?cnt():0)+'&q='+encodeURIComponent(q?q.value.trim():'')).then(function(r){return r.json();}).then(function(j){ if(my!==sq)return; if(!j.ok)throw 0; if(add)box.insertAdjacentHTML('beforeend',j.html); else box.innerHTML=j.html; total=j.total; paintMore(); }).catch(function(){ if(my===sq){ more.disabled=false; bad(); } }); }
      more.addEventListener('click',function(){ pull(true); }); paintMore();
      if(q) q.addEventListener('input',function(){ clearTimeout(qt); qt=setTimeout(function(){ pull(false); },250); });
      function post(d){var fd=new FormData();Object.keys(d).forEach(function(k){fd.append(k,d[k]);});fd.append('_csrf',C.csrf);fd.append('_ws',C.wid);return fetch(C.url,{method:'POST',body:fd,headers:{'X-WS-Id':C.wid}}).then(function(r){return r.json();});}
      box.addEventListener('click',function(e){
        var row=e.target.closest('[data-plan]'); if(!row)return; var id=row.getAttribute('data-plan');
        if(e.target.closest('[data-prename]')){ e.preventDefault(); var el=row.querySelector('[data-pname]'); var msg=<?= json_encode(t('اسم الخطة الجديد:'), JSON_UNESCAPED_UNICODE) ?>; (function ren(v){ fxAsk(msg,{input:v,max:150}).then(function(nm){ nm=(nm||'').trim(); if(!nm)return; post({action:'rename',plan:id,name:nm}).then(function(j){ if(j&&j.ok)el.textContent=j.name; else { bad(j); ren(nm); } }).catch(function(){ bad(); ren(nm); }); }); })(el.textContent.trim()); }
        else if(e.target.closest('[data-predel]')){ e.preventDefault(); var msg=<?= json_encode(t('حذف الخطة؟ تُحذف معها مسوداتها ومنشوراتها المعتمدة التي لم تُجدول بعد. المجدول والمنشور يبقى.'), JSON_UNESCAPED_UNICODE) ?>; fxAsk(msg).then(function(ok){ if(!ok)return; post({action:'delete',plan:id}).then(function(j){ if(j&&j.ok&&j.left){ if(window.fxToast)fxToast(j.msg); setTimeout(function(){location.reload();},3500); } else if(j&&j.ok){ row.remove(); total--; all0--; document.getElementById('cpl-n').textContent=all0; if(!cnt()&&total>0) pull(false); else if(!all0) location.reload(); else paintMore(); } else bad(j); }).catch(function(){ bad(); }); }); }
      });
    })();</script>
    <?php endif; endif; ?>
    <?php if ($plan || !$plans): $cfg['media'] = url('media'); $cfg['designer'] = url('designer'); ?><script>window.CP = <?= json_encode($cfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_INVALID_UTF8_SUBSTITUTE) ?>;</script><?php endif; ?>
    <?php if (!$plan): ?><script src="assets/extract.js?v=<?= asset_v('assets/extract.js') ?>"></script><?php endif; ?>
    <?php if (!$plan): ?><link href="assets/fonts/fonts.css?v=<?= asset_v('assets/fonts/fonts.css') ?>" rel="stylesheet"><?php endif; ?>
    <?php if ($plan): ?><link href="assets/fonts/fonts.css?v=<?= asset_v('assets/fonts/fonts.css') ?>" rel="stylesheet"><link href="assets/content-studio.css?v=<?= asset_v('assets/content-studio.css') ?>" rel="stylesheet"><script src="assets/content-studio.js?v=<?= asset_v('assets/content-studio.js') ?>" defer></script><?php endif; ?>
    <script src="assets/content-wiz.js?v=<?= asset_v('assets/content-wiz.js') ?>"></script>
    <script src="assets/content-cards.js?v=<?= asset_v('assets/content-cards.js') ?>"></script>
    <script src="assets/content-plan.js?v=<?= asset_v('assets/content-plan.js') ?>.<?= (int)@filemtime(__DIR__ . "/../../assets/content-plan.js") ?>"></script>
    <?php
});
