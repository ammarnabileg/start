<?php
/** استوديو المحتوى: المصمم (زي كانفا). مقاسات جاهزة، قوالب بألوان الشركة، نصوص وأشكال وصور، وحفظ في مكتبة الوسائط أو نشر على طول */
$wid = (int)ws('id');
$fontDir = UPLOADS_DIR . '/brandfonts/' . $wid;
$fonts = ['Cairo', 'Tajawal', 'Almarai', 'Alexandria', 'Changa', 'El Messiri', 'Lalezar', 'Amiri', 'Reem Kufi', 'Inter', 'Poppins', 'Playfair Display']; // الخطوط المدمجة
$fontTypes = ['ttf' => 'font/ttf', 'otf' => 'font/otf', 'woff' => 'font/woff', 'woff2' => 'font/woff2'];
// خطوط الشركة المرفوعة (المجلد مقفول للعامة، بتتقري من هنا بس)
if (isset($_GET['font'])) {
    $fn = basename((string)$_GET['font']); $ext = strtolower(pathinfo($fn, PATHINFO_EXTENSION));
    if (!preg_match('/^[\w-]{1,60}\.(ttf|otf|woff2?)$/', $fn) || !is_file($fontDir . '/' . $fn)) { http_response_code(404); exit; }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // لا نحجز بقية طلبات الصفحة أثناء إرسال الخط
    while (ob_get_level() > 0) ob_end_clean();
    header('Content-Type: ' . $fontTypes[$ext]); header('X-Content-Type-Options: nosniff'); header('Content-Length: ' . (int)filesize($fontDir . '/' . $fn)); header('Cache-Control: private, max-age=604800'); readfile($fontDir . '/' . $fn); exit;
}
$kit = json_decode((string)setting('dz_kit_' . $wid, ''), true) ?: [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $J = function (array $d, int $c = 200) { http_response_code($c); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
    $dzErr = function (Throwable $e, string $what) { error_log('designer ' . $what . ': ' . $e->getMessage()); $m = trim((string)preg_replace('~https?://\S+|\b(sk|key|pk)[-_][\w-]{8,}|\{.*\}~su', '', $e->getMessage())); return $m !== '' && mb_strlen($m) <= 160 && !preg_match('/cURL|SQLSTATE|Stack trace|line \d+/i', $m) ? $m : t('تعذّر تنفيذ الطلب الآن. حاول مرة أخرى بعد قليل.'); };
    if (!can('content.design')) $J(['error' => t('مالكش صلاحية.')], 403);
    // حفظ التصميم كصورة PNG في مكتبة الوسائط (فولدر التصميمات)
    if (($_POST['action'] ?? '') === 'save') {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) $J(['error' => t('لم تصل الصورة إلى الخادم. حاول مرة أخرى.')], 422);
        if (($f['size'] ?? 0) > 15 * 1048576) $J(['error' => t('الصورة أكبر من 15 ميغابايت. صدّرها بصيغة JPG أو صغّر المقاس.')], 422);
        $f['name'] = preg_replace('/[^\p{L}\p{N} _-]+/u', '', mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80)) ?: t('تصميم');
        $f['name'] .= (($_POST['fmt'] ?? '') === 'jpg' ? '.jpg' : '.png');
        try { if (preg_match('/[^\x20-\x7E]/', (string)$f['name'])) { $fx = pathinfo((string)$f['name'], PATHINFO_EXTENSION) ?: 'png'; $lat = function_exists('transliterator_transliterate') ? trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower((string)transliterator_transliterate('Any-Latin; Latin-ASCII', pathinfo((string)$f['name'], PATHINFO_FILENAME)))), '-') : ''; $f['name'] = (strlen($lat) >= 3 ? substr($lat, 0, 50) . '-' . date('md-Hi') : 'design-' . date('Ymd-His')) . '.' . $fx; } // اسم الملف لاتيني ويحتفظ بمعنى الاسم
        $row = media_store_upload($wid, $f, 'Designs'); } catch (Throwable $e) { $J(['error' => $dzErr($e, 'save')], 422); }
        log_activity('designer.save', (string)$row['id']);
        $J(['ok' => true, 'id' => $row['id'], 'url' => $row['url'], 'compose' => url('compose', ['lib' => $row['id']])]);
    }
    $act = (string)($_POST['action'] ?? '');
    $uid = (int)(current_user()['id'] ?? 0);
    // هوية الشركة: ألوان، خط العناوين والنص، اللوجو، وحطه تلقائي
    if (in_array($act, ['kit_save', 'kit_font'], true) && !can('settings.manage') && !is_ws_owner()) $J(['ok' => false, 'error' => t('هوية الشركة البصرية يعدّلها المدير فقط.')], 403);
    if ($act === 'kit_save') {
        $cols = array_values(array_slice(array_unique(array_filter(array_map(function ($c) { $c = strtolower(trim((string)$c)); return preg_match('/^#[0-9a-f]{6}$/', $c) ? $c : ''; }, (array)json_decode((string)($_POST['colors'] ?? '[]'), true)))), 0, 10));
        $logo = (string)($_POST['logo'] ?? ''); if (!preg_match('~^index\.php\?p=(?:media&file=(\d+)|ai_task&img=[\w.-]+)$~', $logo, $lm)) $logo = '';
        if (!empty($lm[1])) { $lf = media_get($wid, (int)$lm[1]); if (!$lf || !empty($lf['deleted_at']) || media_kind((string)$lf['mime']) !== 'image') $J(['ok' => false, 'error' => t('صورة الشعار غير موجودة في مكتبة الوسائط. اختر شعارًا آخر.')], 422); }
        $font = function ($f) { $f = trim((string)$f); return preg_match('/^[\p{L}\p{N} _-]{1,60}$/u', $f) ? $f : ''; };
        $colsIn = count(array_filter((array)json_decode((string)($_POST['colors'] ?? '[]'), true)));
        $new = ['colors' => $cols, 'head' => $font($_POST['head'] ?? ''), 'body' => $font($_POST['body'] ?? ''), 'logo' => $logo, 'auto' => !empty($_POST['auto'])];
        $new = setting_json_edit('dz_kit_' . $wid, function (array $k) use ($new) { return $new + ['fonts' => array_values(array_filter((array)($k['fonts'] ?? []), 'is_array'))]; }); // الخطوط تُقرأ لحظة الحفظ حتى لا يضيع خط رُفع للتو
        log_activity('designer.kit', '');
        $J(['ok' => true, 'kit' => $new, 'note' => $colsIn > count($cols) ? t('حُفظت %s ألوان فقط؛ الحد الأقصى 10 والألوان المكررة تُدمج.', count($cols)) : '']);
    }
    if ($act === 'rembg') { // إزالة الخلفية بالذكاء الاصطناعي
        if (!can('ai.use')) $J(['error' => t('استخدام الذكاء الاصطناعي غير متاح لدورك.')], 403);
        $f = $_FILES['file'] ?? null; if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 20 * 1048576) $J(['error' => t('الصورة غير صالحة.')], 400);
        $mime = (string)(mime_content_type($f['tmp_name']) ?: ''); if (!in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) $J(['error' => t('الصورة غير صالحة.')], 400);
        try { $nm = sess_free(function () use ($f) { return img_remove_bg($f['tmp_name']); }); log_activity('designer.rembg', ''); $J(['ok' => true, 'url' => url('ai_task', ['img' => $nm])]); } catch (Throwable $e) { $J(['error' => $dzErr($e, 'rembg')], 502); }
    }
    if ($act === 'kit_font') {
        $f = $_FILES['file'] ?? null; $ext = strtolower(pathinfo((string)($f['name'] ?? ''), PATHINFO_EXTENSION));
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !isset($fontTypes[$ext]) || $f['size'] > 5 * 1048576) $J(['error' => t('ارفع ملف خط (TTF أو OTF أو WOFF) لحد 5 ميجا.')], 422);
        $head = (string)@file_get_contents($f['tmp_name'], false, null, 0, 4); // التأكد إنه خط فعلًا من أول بايتات الملف
        if (!in_array($head, ["\x00\x01\x00\x00", 'OTTO', 'true', 'wOFF', 'wOF2'], true)) $J(['error' => t('الملف ده مش خط صالح.')], 422);
        $name = trim(preg_replace('/[^\p{L}\p{N} _-]+/u', '', (string)($_POST['name'] ?? pathinfo($f['name'], PATHINFO_FILENAME)))) ?: 'Brand Font';
        $name = mb_substr($name, 0, 40); $fn = substr(preg_replace('/[^a-z0-9]+/', '-', strtolower((function_exists('transliterator_transliterate') ? transliterator_transliterate('Any-Latin; Latin-ASCII', $name) : '') ?: 'font')), 0, 30) . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
        if (!is_dir($fontDir)) @mkdir($fontDir, 0750, true);
        if (!move_uploaded_file($f['tmp_name'], $fontDir . '/' . $fn)) $J(['error' => t('ما قدرناش نحفظ الملف على السيرفر.')], 500);
        $full = false; // اسم فريد لكل خط، و12 خطًا بحد أقصى دون حذف خط مستخدم بصمت
        setting_json_edit('dz_kit_' . $wid, function (array $k) use (&$name, &$full, $fn, $fonts) { $all = array_values(array_filter((array)($k['fonts'] ?? []), 'is_array')); if (count($all) >= 12) { $full = true; return $k; }
            $have = array_map('mb_strtolower', array_merge(array_column($all, 'name'), $fonts)); $b = $name; for ($i = 2; in_array(mb_strtolower($name), $have, true); $i++) $name = $b . ' ' . $i;
            $k['fonts'] = array_merge($all, [['name' => $name, 'file' => $fn]]); return $k; });
        if ($full) { @unlink($fontDir . '/' . $fn); $J(['error' => t('بلغت الحد الأقصى (12 خطًا). احذف خطًا لا تستخدمه ثم أعد الرفع.')], 422); }
        log_activity('designer.font', $name);
        $J(['ok' => true, 'font' => ['name' => $name, 'url' => url('designer', ['font' => $fn])]]);
    }
    if ($act === 'kit_font_del') {
        if (!can('settings.manage') && !is_ws_owner()) $J(['ok' => false, 'error' => t('هوية الشركة البصرية يعدّلها المدير فقط.')], 403);
        $nm = (string)($_POST['name'] ?? ''); $gone = [];
        setting_json_edit('dz_kit_' . $wid, function (array $k) use ($nm, &$gone) { $keep = [];
            foreach ((array)($k['fonts'] ?? []) as $of) { if (is_array($of) && (string)($of['name'] ?? '') === $nm) $gone[] = (string)($of['file'] ?? ''); else $keep[] = $of; }
            $k['fonts'] = array_values($keep); if (($k['head'] ?? '') === $nm) $k['head'] = ''; if (($k['body'] ?? '') === $nm) $k['body'] = ''; return $k; });
        foreach ($gone as $gf) { $op = $fontDir . '/' . basename($gf); if ($gf !== '' && is_file($op)) @unlink($op); }
        if ($gone) log_activity('designer.font_del', $nm);
        $J(['ok' => true]);
    }
    // صور مجانية توفّرها المنصة: الصورة المختارة تُحفظ في المكتبة (حتى يعمل التصدير)
    if ($act === 'stock' || $act === 'stock_add') {
        try {
            if ($act === 'stock') { $q = mb_substr(trim((string)($_POST['q'] ?? '')), 0, 80); $pg = max(1, min(50, (int)($_POST['page'] ?? 1))); [$items, $more] = sess_free(function () use ($q, $pg) { return stock_search('image', $q, $pg); }); $J(['ok' => true, 'more' => $more, 'items' => $items]); }
            $row = stock_add($wid, 'image', (string)($_POST['id'] ?? '')); $J(['ok' => true, 'url' => $row['url']]);
        } catch (Throwable $e) { $J(['error' => $dzErr($e, 'stock')], 502); }
    }
    $revSql = "MD5(CONCAT(name, '|', data))"; // بصمة المحتوى بدل وقت التعديل: تكشف تعديلين في الثانية نفسها
    // تصميماتي: حفظ التصميم نفسه (كل الصفحات) عشان يتفتح ويتعدل تاني
    $tplIds = function () use ($wid) { return array_values(array_filter(array_map('intval', (array)json_decode((string)setting('dz_tpls_' . $wid, '[]'), true)))); }; // قوالب الشركة: تصاميم محفوظة خارج «مشاريعي»
    if ($act === 'dsave') {
        $asTpl = !empty($_POST['tpl']); if ($asTpl) { if (count($tplIds()) >= 60) $J(['ok' => false, 'error' => t('الحد 60 قالبًا للشركة. احذف قالبًا قديمًا أولًا.')]); $_POST['id'] = 0; }
        $data = (string)($_POST['data'] ?? ''); $thumb = (string)($_POST['thumb'] ?? '');
        if (strlen($data) > 12 * 1048576 || !is_array(json_decode($data, true))) $J(['error' => t('التصميم كبير أو مش سليم.')], 422);
        if ($thumb !== '' && (strlen($thumb) > 400000 || !preg_match('~^data:image/jpeg;base64,[A-Za-z0-9+/=]+$~', $thumb))) $thumb = ''; // من غير علامات تنصيص (بيتحط في style)
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120) ?: t('تصميم بدون اسم');
        $w = max(50, min(5000, (int)($_POST['w'] ?? 1080))); $h = max(50, min(5000, (int)($_POST['h'] ?? 1080))); $pg = max(1, min(30, (int)($_POST['pages'] ?? 1)));
        $id = (int)($_POST['id'] ?? 0); $base = (string)($_POST['base'] ?? '');
        // معرّف الحفظ الأول: إن ضاع الرد وأُعيد الطلب نحدّث النسخة نفسها ولا ننشئ ثانية
        $rk = is_string($_POST['rk'] ?? null) && preg_match('/^[a-z0-9]{12,40}$/', $_POST['rk']) ? $_POST['rk'] : ''; if (!$id && !$asTpl && $rk !== '' && isset($_SESSION['dz_rk'][$rk]) && $_SESSION['dz_rk'][$rk][0] === $wid) $id = (int)$_SESSION['dz_rk'][$rk][1];
        // الفحص والحفظ داخل معاملة واحدة تحجز الصف: لا يمر حفظان متزامنان دون كشف التعارض
        $pdo = db(); $pdo->beginTransaction();
        try {
            $new = !$id; $bad = null;
            if ($id) { $cq = $pdo->prepare("SELECT user_id, $revSql AS rev FROM designs WHERE id = ? AND workspace_id = ? FOR UPDATE"); $cq->execute([$id, $wid]); $cr = $cq->fetch();
                if (!$cr) $bad = ['ok' => false, 'gone' => true, 'error' => t('حُذف هذا المشروع من مكان آخر.')];
                elseif (!can('posts.manage') && (int)$cr['user_id'] !== $uid) $new = true; // مشروع زميل: يُحفظ نسخة خاصة بك
                elseif ($base !== '' && empty($_POST['force']) && (string)$cr['rev'] !== $base) $bad = ['ok' => false, 'conflict' => true, 'error' => t('عُدّل هذا المشروع من نافذة أو جهاز آخر بعد أن فتحته.')]; }
            if ($bad) { $pdo->rollBack(); $J($bad); }
            if ($new) { $pdo->prepare('INSERT INTO designs (workspace_id, user_id, name, w, h, pages, data, thumb) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$wid, $uid ?: null, $name, $w, $h, $pg, $data, $thumb ?: null]); $id = (int)$pdo->lastInsertId(); }
            else $pdo->prepare('UPDATE designs SET name = ?, w = ?, h = ?, pages = ?, data = ?, thumb = ? WHERE id = ? AND workspace_id = ?')->execute([$name, $w, $h, $pg, $data, $thumb ?: null, $id, $wid]);
            $rq = $pdo->prepare("SELECT $revSql FROM designs WHERE id = ?"); $rq->execute([$id]); $rv = (string)$rq->fetchColumn(); $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $J(['ok' => false, 'error' => $dzErr($e, 'dsave')], 500); }
        if ($new && $rk !== '') $_SESSION['dz_rk'] = array_slice((array)($_SESSION['dz_rk'] ?? []), -20, null, true) + [$rk => [$wid, $id]];
        if ($asTpl) setting_json_edit('dz_tpls_' . $wid, function (array $a) use ($id) { $a[] = $id; return $a; });
        if ($new) log_activity($asTpl ? 'designer.template' : 'designer.create', $name);
        $J(['ok' => true, 'id' => $id, 'rev' => $rv]);
    }
    if ($act === 'drename' || $act === 'ddup') { // مشاريعي: إعادة تسمية ونسخة
        $id = (int)($_POST['id'] ?? 0);
        if ($act === 'drename') { $nm = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120); if ($nm === '') $J(['error' => t('اكتب اسمًا للمشروع.')], 400);
            $pdo = db(); $pdo->beginTransaction(); $bad = '';
            try { $cq = $pdo->prepare("SELECT user_id, name, $revSql AS rev FROM designs WHERE id = ? AND workspace_id = ? FOR UPDATE"); $cq->execute([$id, $wid]); $cr = $cq->fetch();
                if (!$cr) $bad = t('التصميم مش موجود.'); elseif (!can('posts.manage') && (int)$cr['user_id'] !== $uid) $bad = t('يمكنك تعديل مشاريعك فقط.');
                else { $pdo->prepare('UPDATE designs SET name = ? WHERE id = ? AND workspace_id = ?')->execute([$nm, $id, $wid]); $rq = $pdo->prepare("SELECT $revSql FROM designs WHERE id = ?"); $rq->execute([$id]); $rv = (string)$rq->fetchColumn(); }
                $pdo->commit();
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); $J(['ok' => false, 'error' => $dzErr($e, 'drename')], 500); }
            if ($bad !== '') $J(['ok' => false, 'error' => $bad]);
            if ((string)$cr['name'] !== $nm) log_activity('designer.rename', $nm);
            $base = (string)($_POST['base'] ?? ''); $J(['ok' => true, 'rev' => $rv, 'stale' => $base !== '' && $base !== (string)$cr['rev']]); } // stale: عدّله زميل بعد فتحه، فالحفظ التالي يجب أن يسأل
        $st = db()->prepare('SELECT * FROM designs WHERE id = ? AND workspace_id = ?'); $st->execute([$id, $wid]); $r = $st->fetch(); if (!$r) $J(['error' => t('التصميم مش موجود.')], 404);
        $nm = mb_substr($r['name'], 0, 120 - mb_strlen(' - ' . t('نسخة'))) . ' - ' . t('نسخة');
        db()->prepare('INSERT INTO designs (workspace_id, user_id, name, w, h, pages, data, thumb) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$wid, $uid ?: null, $nm, $r['w'], $r['h'], $r['pages'], $r['data'], $r['thumb']]); $nid = (int)db()->lastInsertId();
        log_activity('designer.duplicate', $nm);
        $J(['ok' => true, 'id' => $nid]);
    }
    if ($act === 'dlist') {
        $q = mb_substr(trim((string)($_POST['q'] ?? '')), 0, 80); $off = max(0, (int)($_POST['offset'] ?? 0)); $per = !empty($_POST['tpl']) ? 60 : 24; // حد القوالب 60: تُعرض كلها
        $tIds = $tplIds(); $isT = !empty($_POST['tpl']); if ($isT && !$tIds) $J(['ok' => true, 'total' => 0, 'more' => false, 'items' => []]);
        $wq = 'd.workspace_id = ?' . ($tIds ? ' AND d.id ' . ($isT ? '' : 'NOT ') . 'IN (' . implode(',', $tIds) . ')' : '') . ($q !== '' ? ' AND d.name LIKE ?' : ''); $wa = $q !== '' ? [$wid, '%' . addcslashes($q, '%_\\') . '%'] : [$wid];
        $tc = db()->prepare("SELECT COUNT(*) FROM designs d WHERE $wq"); $tc->execute($wa); $total = (int)$tc->fetchColumn();
        $st = db()->prepare("SELECT d.id, d.user_id, d.name, d.w, d.h, d.pages, d.thumb, d.updated_at, u.name uname FROM designs d LEFT JOIN users u ON u.id = d.user_id WHERE $wq ORDER BY d.updated_at DESC LIMIT $per OFFSET $off"); $st->execute($wa);
        $yNow = date('Y');
        $J(['ok' => true, 'total' => $total, 'more' => $off + $per < $total, 'items' => array_map(function ($r) use ($uid, $yNow) { return ['id' => (int)$r['id'], 'name' => $r['name'], 'w' => (int)$r['w'], 'h' => (int)$r['h'], 'pages' => (int)$r['pages'], 'thumb' => (string)$r['thumb'], 'by' => (int)$r['user_id'] === $uid ? '' : (string)($r['uname'] ?? ''), 'at' => fmt_date($r['updated_at'], substr((string)$r['updated_at'], 0, 4) === $yNow ? 'd/m H:i' : 'd/m/Y')]; }, $st->fetchAll())]);
    }
    if ($act === 'dget' || $act === 'ddel') {
        $id = (int)($_POST['id'] ?? 0);
        if ($act === 'ddel') { $c = db()->prepare('SELECT user_id, name FROM designs WHERE id = ? AND workspace_id = ?'); $c->execute([$id, $wid]); $r = $c->fetch();
            if (!$r) $J(['ok' => true]); // محذوف مسبقًا: النتيجة المطلوبة متحققة
            if (!can('posts.manage') && (int)$r['user_id'] !== $uid) $J(['ok' => false, 'error' => t('يمكنك حذف تصاميمك فقط.')]);
            db()->prepare('DELETE FROM designs WHERE id = ? AND workspace_id = ?')->execute([$id, $wid]); if (in_array($id, $tplIds(), true)) setting_json_edit('dz_tpls_' . $wid, function (array $a) use ($id) { return array_values(array_diff(array_map('intval', $a), [$id])); }); log_activity('designer.delete', (string)$r['name']); $J(['ok' => true]); }
        $st = db()->prepare("SELECT d.id, d.user_id, d.name, d.data, MD5(CONCAT(d.name, '|', d.data)) AS rev, u.name uname FROM designs d LEFT JOIN users u ON u.id = d.user_id WHERE d.id = ? AND d.workspace_id = ?"); $st->execute([$id, $wid]); $r = $st->fetch();
        if (!$r) $J(['error' => t('التصميم مش موجود.')], 404);
        $J(['ok' => true, 'id' => (int)$r['id'], 'name' => $r['name'], 'data' => $r['data'], 'rev' => (string)$r['rev'], 'by' => (int)$r['user_id'] === $uid ? '' : (string)($r['uname'] ?? ''), 'canSave' => (int)$r['user_id'] === $uid || can('posts.manage')]);
    }
    // الذكاء الاصطناعي جوه المصمم: عناوين لنص محدد، أو نصوص تصميم كامل لخدمة
    if ($act === 'ai') {
        if (!can('ai.use') || !ai_connection()) $J(['error' => t('اربط مزود ذكاء اصطناعي الأول من التكاملات.')], 422);
        $mode = in_array($_POST['mode'] ?? '', ['design', 'layout', 'carousel'], true) ? $_POST['mode'] : 'headline';
        $topic = mb_substr(trim((string)($_POST['topic'] ?? '')), 0, 300); $cur = mb_substr(trim((string)($_POST['current'] ?? '')), 0, 300);
        // لغة المخرجات: المستخدم بيختارها من المصمم (أغلب العملاء عايزين إنجليزي). فاضي = نفس لغة قاعدة المعرفة.
        $lang = in_array($_POST['lang'] ?? '', ['ar', 'en'], true) ? (string)$_POST['lang'] : '';
        $langDir = $lang === 'en' ? "Write ALL the text in clear, professional English."
            : ($lang === 'ar' ? "Write ALL the text in Arabic." : "Write in the SAME language/dialect as the company knowledge base.");
        $facts = "Use only facts from the company knowledge base (names, prices, offers, contact). " . $langDir . " Never invent prices or claims.\n";
        $sys = [
            'design' => "You write the text for one social media graphic. DESIGN_JSON\n" . $facts . "Very short, punchy.\n"
                . 'Return ONLY JSON: {"title":"max 5 words","sub":"max 12 words","cta":"max 3 words","kind":"offer|product|quote|edu|event|story"}',
            // تصميم كامل من جملة: التخطيط والألوان والنصوص ووصف الصورة
            'layout' => "You are an art director designing one social media graphic from a one-line brief. LAYOUT_JSON\n" . $facts
                . "Pick the layout that fits: hero (big photo + headline), split (photo half, text half), center (bold centered type, no photo), card (photo card on colored background), badge (offer with price badge), minimal (lots of space, elegant).\n"
                . "Pick a mood: bold, elegant, fresh, warm, dark. image_prompt is an English photo description for an image generator (no text in the image); empty for center/minimal.\n"
                . 'Return ONLY JSON: {"layout":"hero|split|center|card|badge|minimal","mood":"bold|elegant|fresh|warm|dark","title":"max 6 words","sub":"max 14 words","cta":"max 3 words","badge":"short price or % or empty","image_prompt":"..."}',
            // كاروسيل كامل من موضوع
            'carousel' => "You write an educational/sales carousel for Instagram/LinkedIn. CAROUSEL_JSON\n" . $facts
                . "5 to 7 slides: slide 1 is a strong hook, middle slides each give one clear point (title max 6 words, body max 25 words), last slide is a call to action using the company contact.\n"
                . 'Return ONLY JSON: {"slides":[{"title":"...","body":"..."}]}',
            'headline' => "You write headlines for a social media graphic. HEADLINE_JSON\n" . $facts . "Max 7 words each, different angles.\n"
                . 'Return ONLY JSON: {"items":["headline 1","headline 2","headline 3","headline 4"]}',
        ][$mode];
        $u = ($topic !== '' ? t('الموضوع: %s', $topic) : t('اختار أنسب موضوع من خدمات الشركة.')) . ($cur !== '' ? "\n" . t('النص الحالي: %s', $cur) : '');
        try { $r = sess_free(function () use ($sys, $u, $mode) { return ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $u]], $mode === 'carousel' ? 1800 : 800, 'compose'); }); } // الانتظار لا يوقف بقية الصفحات
        catch (Throwable $e) { $J(['error' => $dzErr($e, 'ai')], 502); }
        $txt = (string)($r['text'] ?? ''); if (preg_match('/\{.*\}/s', $txt, $m)) $txt = $m[0];
        $d = json_decode($txt, true); if (!is_array($d)) $J(['error' => t('الذكاء الاصطناعي مارجعش نتيجة مفهومة. جرّب تاني.')], 502);
        $cut = function ($v, $n) { return mb_substr(trim((string)$v), 0, $n); };
        if ($mode === 'headline') $d = ['items' => array_values(array_filter(array_map(function ($x) { return mb_substr(trim((string)$x), 0, 120); }, (array)($d['items'] ?? [])), 'strlen'))];
        elseif ($mode === 'layout') $d = ['layout' => in_array($d['layout'] ?? '', ['hero', 'split', 'center', 'card', 'badge', 'minimal'], true) ? $d['layout'] : 'hero', 'mood' => in_array($d['mood'] ?? '', ['bold', 'elegant', 'fresh', 'warm', 'dark'], true) ? $d['mood'] : 'bold',
            'title' => $cut($d['title'] ?? '', 90), 'sub' => $cut($d['sub'] ?? '', 180), 'cta' => $cut($d['cta'] ?? '', 40), 'badge' => $cut($d['badge'] ?? '', 20), 'image_prompt' => $cut($d['image_prompt'] ?? '', 600)];
        elseif ($mode === 'carousel') { $sl = []; foreach (array_slice((array)($d['slides'] ?? []), 0, 8) as $x) if (is_array($x) && trim((string)($x['title'] ?? '')) !== '') $sl[] = ['title' => $cut($x['title'], 90), 'body' => $cut($x['body'] ?? '', 260)];
            if (count($sl) < 2) $J(['error' => t('الذكاء الاصطناعي مارجعش نتيجة مفهومة. جرّب تاني.')], 502); $d = ['slides' => $sl]; }
        else $d =['title' => mb_substr(trim((string)($d['title'] ?? '')), 0, 80), 'sub' => mb_substr(trim((string)($d['sub'] ?? '')), 0, 160), 'cta' => mb_substr(trim((string)($d['cta'] ?? '')), 0, 40), 'kind' => preg_replace('/[^a-z]/', '', (string)($d['kind'] ?? 'offer'))];
        log_activity('designer.ai', $mode);
        $J(['ok' => true] + $d);
    }
    $J(['error' => t('طلب غير صحيح.')], 400);
}
$kb = function_exists('kb_get') ? kb_get($wid) : [];
$co = (array)($kb['company'] ?? []);
preg_match_all('/#[0-9a-f]{6}\b|#[0-9a-f]{3}\b/i', (string)($kb['visual_style']['colors'] ?? ''), $m);
$brand = array_values(array_unique(array_map(function ($c) { $c = strtolower($c); return strlen($c) === 4 ? '#' . $c[1] . $c[1] . $c[2] . $c[2] . $c[3] . $c[3] : $c; }, $m[0]))); // ‎#abc → ‎#aabbcc
$ct = (array)($kb['contact'] ?? []); $hrs = (array)($kb['hours'] ?? []);
// المواعيد: الميعاد الأكتر تكرار "يوميًا"، والأيام المختلفة باسمها
$dn = ['sat' => t('السبت'), 'sun' => t('الأحد'), 'mon' => t('الاثنين'), 'tue' => t('الثلاثاء'), 'wed' => t('الأربعاء'), 'thu' => t('الخميس'), 'fri' => t('الجمعة')];
$hrs = array_filter(array_map(function ($v) { return trim((string)$v); }, array_intersect_key($hrs, $dn)), 'strlen');
$hoursTxt = '';
if ($hrs) { $cnt = array_count_values($hrs); arsort($cnt); $main = (string)array_key_first($cnt);
    // "12:00 - 23:00" بتتقلب جوه النص العربي، فبنكتبها "من 12:00 لـ 23:00"
    $iso = function ($v) { $p = array_map('trim', explode('-', $v)); return count($p) === 2 ? t('من %s لـ %s', $p[0], $p[1]) : $v; };
    $lines = [t('يوميًا %s', $iso($main))]; foreach ($hrs as $d => $v) if ($v !== $main) $lines[] = $dn[$d] . ' ' . $iso($v);
    $hoursTxt = implode("\n", array_slice($lines, 0, 4)); }
preg_match('~instagram\.com/([\w.]+)~i', (string)($ct['social'] ?? ''), $ig);
$branch = trim((string)($co['branches'] ?? '')); $city = trim((string)(preg_split('/[،,]/u', $branch)[1] ?? ''));
$kbd = ['name' => (string)($co['name'] ?? ''), 'tagline' => (string)($co['tagline'] ?? ''), 'about' => mb_substr(trim((string)($co['about'] ?? '')), 0, 220), 'branch' => preg_replace('/[,،]\s*[A-Z]{2}$/u', '', $branch), 'city' => $city,
    'whatsapp' => (string)($ct['whatsapp'] ?? ''), 'phone' => (string)($ct['phone'] ?? ''), 'handle' => (string)($ig[1] ?? ''), 'hours' => $hoursTxt,
    'focus' => mb_substr(trim((string)($kb['focus']['text'] ?? '')), 0, 120), 'pod' => mb_substr(trim((string)($kb['pod']['text'] ?? $kb['pod']['statement'] ?? '')), 0, 200), 'rtb' => mb_substr(trim((string)($kb['rtb']['text'] ?? '')), 0, 200),
    'svcs' => array_values(array_map(function ($r) { return ['name' => trim((string)($r['name'] ?? '')), 'price' => trim((string)($r['price'] ?? '')), 'details' => mb_substr(trim((string)($r['details'] ?? '')), 0, 160)]; }, array_filter((array)($kb['services']['rows'] ?? []), function ($r) { return trim((string)($r['name'] ?? '')) !== ''; }))),
    'faq' => array_values(array_map(function ($r) { return ['q' => trim((string)$r['q']), 'a' => mb_substr(trim((string)$r['a']), 0, 140)]; }, array_filter((array)($kb['faq']['rows'] ?? []), function ($r) { return trim((string)($r['q'] ?? '')) !== '' && trim((string)($r['a'] ?? '')) !== ''; })))];
if (!empty($kit['colors'])) $brand = $kit['colors'];
if (!$brand) $brand = ['#2563eb', '#0f172a', '#f59e0b'];
// صورة جاية من استوديو الصور أو من المكتبة (نفس الموقع بس، عشان التصدير يشتغل)
$img = (string)($_GET['img'] ?? ''); if (!preg_match('~^index\.php\?p=(ai_task&img=[\w.-]+|media&file=\d+)$~', $img)) $img = '';
$cpItem = (int)($_GET['cpitem'] ?? 0); $cpPlan = (int)($_GET['cpplan'] ?? 0); // محرّر مدمج لخطة المحتوى: الحفظ يرجع للمنشور

$kitOut = $kit + ['colors' => [], 'head' => '', 'body' => '', 'logo' => '', 'auto' => false, 'fonts' => []];
if ($kitOut['logo'] === '' && function_exists('kb_logo') && ($kl = kb_logo($wid))) { $kitOut['logo'] = 'index.php?p=media&file=' . (int)$kl['id']; if (!isset($kit['auto'])) $kitOut['auto'] = true; } // شعار قاعدة المعرفة يتحط تلقائيًا في القوالب
$kitOut['fonts'] = array_map(function ($f) { return ['name' => (string)$f['name'], 'url' => url('designer', ['font' => (string)$f['file']])]; }, array_filter((array)$kitOut['fonts'], function ($f) { return is_array($f) && !empty($f['file']); }));
render(t('المصمم'), 'designer', function () use ($brand, $co, $img, $kbd, $kitOut, $cpItem, $cpPlan, $fonts) {
    ?>
  <script<?= csp_nz() ?>>/* خطوط اللوحة: تُحمَّل دون حجب رسم الصفحة، والمصمم ينتظرها 5 ثوانٍ بحد أقصى */
  window.dzFontCss = new Promise(function (done) { var l = document.createElement('link'); l.rel = 'stylesheet'; l.href = 'assets/fonts/fonts.css?v=<?= asset_v('assets/fonts/fonts.css') ?>'; l.onload = l.onerror = done; setTimeout(done, 5000); document.head.appendChild(l); });</script>
  <script<?= csp_nz() ?>>(function(s){if(s)s.classList.add("sb-mini")})(document.getElementById("sidebar"))</script>
  <div id="dz" class="dz-shell">
    <!-- شريط أعلى -->
    <div class="dz-top">
      <input id="dz-name" class="dz-name" dir="auto" maxlength="120" aria-label="<?= e(t('اسم التصميم')) ?>" value="<?= e(t('تصميم بدون اسم')) ?>">
      <select id="dz-size" class="dz-sel" aria-label="<?= e(t('المقاس')) ?>" title="<?= e(t('المقاس')) ?>">
        <?php foreach (['1080x1080' => t('بوست مربع 1080×1080'), '1080x1350' => t('بوست طولي 1080×1350'), '1080x1920' => t('ستوري / ريلز 1080×1920'), '1200x628' => t('لينك / فيسبوك 1200×628'), '1500x500' => t('غلاف X ‏1500×500'), '1584x396' => t('غلاف لينكدإن 1584×396')] as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?>
        <option value="custom"><?= e(t('مقاس مخصص…')) ?></option>
      </select>
      <span id="dz-custom" class="hidden items-center gap-1 text-xs"><input id="dz-cw" aria-label="<?= e(t('عرض العنصر')) ?>" type="number" min="50" max="5000" value="1080" class="dz-sel !w-20"> × <input id="dz-ch" aria-label="<?= e(t('الارتفاع')) ?>" type="number" min="50" max="5000" value="1080" class="dz-sel !w-20"><button type="button" class="btn-primary !py-1 !px-2 !text-xs" data-cmd="custom"><?= e(t('تطبيق')) ?></button></span>
      <span class="dz-div"></span>
      <button type="button" class="dz-ib" data-cmd="new" title="<?= e(t('تصميم جديد')) ?>"><?= ui_icon('plus', 'w-4 h-4') ?></button>
      <button type="button" class="dz-ib" data-cmd="undo" title="<?= e(t('تراجع')) ?> (Ctrl+Z)"><?= ui_icon('undo', 'w-4 h-4') ?></button>
      <button type="button" class="dz-ib" data-cmd="redo" title="<?= e(t('إعادة')) ?> (Ctrl+Y)"><?= ui_icon('redo', 'w-4 h-4') ?></button>
      <span class="dz-div"></span>
      <button type="button" class="dz-ib" data-cmd="zoom-" title="<?= e(t('تصغير')) ?>">−</button><span id="dz-zoom" class="text-xs tabular-nums text-ink-600 w-10 text-center">100%</span><button type="button" class="dz-ib" data-cmd="zoom+" title="<?= e(t('تكبير')) ?>">+</button>
      <span class="ms-auto"></span>
      <div class="dz-grp">
        <button type="button" class="dz-ib dz-ibl" data-cmd="dsave" title="<?= e(t('حفظ التصميم')) ?> (Ctrl+S)"><?= ui_icon('check', 'w-4 h-4') ?><span><?= e(t('حفظ')) ?></span></button>
        <button type="button" class="dz-ib dz-ibl" data-cmd="save" title="<?= e(t('حفظ في المكتبة')) ?>"><?= ui_icon('folder', 'w-4 h-4') ?><span><?= e(t('إلى المكتبة')) ?></span></button>
        <div class="relative"><button type="button" class="dz-ib !w-auto px-2 gap-0.5 !flex items-center" id="dz-exp-b" title="<?= e(t('تحميل')) ?>" aria-haspopup="true" aria-expanded="false" aria-controls="dz-exp"><?= ui_icon('download', 'w-4 h-4') ?><span class="dz-lbl"><?= e(t('تنزيل')) ?></span><span class="text-[10px]">▾</span></button>
        <div id="dz-exp" class="hidden absolute z-40 top-full mt-1 end-0 w-56 rounded-xl border border-ink-200 bg-white shadow-xl p-1 text-sm">
          <button type="button" class="dz-mi" data-exp="png">PNG <small><?= e(t('الصفحة الحالية، أعلى جودة')) ?></small></button>
          <button type="button" class="dz-mi" data-exp="jpg">JPG <small><?= e(t('حجم أصغر')) ?></small></button>
          <button type="button" class="dz-mi" data-exp="all">PNG × <?= e(t('كل الصفحات')) ?></button>
          <button type="button" class="dz-mi" data-exp="pdf">PDF <small><?= e(t('كل الصفحات في ملف واحد')) ?></small></button></div></div>
      </div>
<?php if ($cpItem): ?>
      <button type="button" id="dz-cpsave" class="btn-primary !py-1.5 !px-4 !text-sm" style="background:#16a34a"><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('حفظ للمنشور')) ?></button>
<?php else: ?>
      <button type="button" class="btn-primary !py-1.5 !px-3 !text-sm" data-cmd="post" title="<?= e(t('انشره')) ?>"><?= ui_icon('megaphone', 'w-4 h-4') ?><span class="dz-lbl"><?= e(t('انشره')) ?></span></button>
<?php endif; ?>
    </div>
    <div class="dz-body">
      <!-- لوحة الأدوات -->
      <aside class="dz-side">
        <nav class="dz-rail">
          <?php foreach (['mine' => [t('مشاريعي'), 'folder'], 'ai' => [t('ذكاء'), 'spark'], 'tpl' => [t('قوالب'), 'layers'], 'el' => [t('عناصر'), 'shapes'], 'text' => [t('نص'), 'type'], 'shape' => [t('أشكال'), 'shapes'], 'img' => [t('صور'), 'image'], 'bg' => [t('خلفية'), 'palette'], 'brand' => [t('هويتك'), 'star']] as $k => [$l, $ic]): ?>
            <button type="button" data-tab="<?= $k ?>" aria-pressed="<?= $k === 'tpl' ? 'true' : 'false' ?>" class="<?= $k === 'tpl' ? 'on' : '' ?>"><?= ui_icon($ic, 'w-5 h-5') ?><span><?= e($l) ?></span></button>
          <?php endforeach; ?>
        </nav>
        <div class="dz-panel">
          <section data-pane="mine" hidden><div class="flex items-center justify-between mb-2"><h3 class="!mb-0"><?= e(t('مشاريعي')) ?> <span id="dz-mine-n" class="ms-1 rounded-full bg-ink-100 px-1.5 text-[10px] text-ink-600"></span></h3><button type="button" class="text-[11px] font-semibold text-brand-700 hover:underline" data-cmd="new">+ <?= e(t('مشروع جديد')) ?></button></div><input id="dz-mine-q" aria-label="<?= e(t('ابحث في مشاريعك…')) ?>" type="search" class="dz-sel w-full mb-3" placeholder="<?= e(t('ابحث في مشاريعك…')) ?>"><div id="dz-mine" class="grid grid-cols-2 gap-2"></div></section>
          <section data-pane="ai" hidden>
            <h3><?= e(t('أدوات الذكاء الاصطناعي')) ?></h3>
            <div class="flex items-center gap-2 mb-3 text-xs">
              <span class="text-ink-500 shrink-0"><?= e(t('لغة النص')) ?>:</span>
              <div class="inline-flex rounded-xl bg-ink-50 p-0.5" role="radiogroup" aria-label="<?= e(t('لغة النص المولّد')) ?>" id="dz-ai-lang">
                <button type="button" role="radio" aria-checked="false" class="dz-ailang px-2.5 py-1 rounded-lg font-semibold" data-lang=""><?= e(t('تلقائي')) ?></button>
                <button type="button" role="radio" aria-checked="false" class="dz-ailang px-2.5 py-1 rounded-lg font-semibold" data-lang="ar"><?= e(t('عربي')) ?></button>
                <button type="button" role="radio" aria-checked="false" class="dz-ailang px-2.5 py-1 rounded-lg font-semibold" data-lang="en">English</button>
              </div>
            </div>
            <div class="grid grid-cols-2 gap-2 mb-3" id="dz-ai-tabs">
              <?php foreach (['layout' => ['spark', t('صمّم من جملة'), t('اكتب فكرتك ويصمّمها')], 'design' => ['layers', t('تصميم تلقائي'), t('من خدماتك وقاعدة المعرفة')], 'car' => ['copy', t('كاروسيل كامل'), t('عدة شرائح من موضوع واحد')], 'img' => ['image', t('ولّد صورة'), t('صورة من وصف نصي')], 'head' => ['type', t('عناوين جذابة'), t('للنص المحدد على اللوحة')], 'sizes' => ['grid', t('كل المقاسات'), t('بوست وستوري وطولي وعرضي')]] as $k => [$ic, $ti, $ds]): ?>
              <button type="button" class="dz-aitile" data-aitool="<?= $k ?>"><span class="dz-aitile-i"><?= ui_icon($ic, 'w-4 h-4') ?></span><b><?= e($ti) ?></b><small><?= e($ds) ?></small></button>
              <?php endforeach; ?>
            </div>
            <div class="dz-aiform" data-aiform="layout"><b class="dz-aiform-t"><?= e(t('صمّم من جملة')) ?></b>
              <textarea id="dz-ai-brief" aria-label="<?= e(t('صمّم من جملة')) ?>" rows="3" class="input !mt-0 text-sm" dir="auto" maxlength="300" placeholder="<?= e(t('مثلًا: بوست لعرض المشويات في الويك إند بشكل فخم')) ?>"></textarea>
              <label class="flex items-center gap-2 text-xs text-ink-600 mt-2"><?php $imgOn = connector('higgsfield') || (function_exists('img_provider') && img_provider() !== ''); ?><input type="checkbox" id="dz-ai-withimg" class="rounded" <?= $imgOn ? 'checked' : 'disabled' ?>> <?= e($imgOn ? ((function_exists('img_provider') && img_provider() !== '') ? (img_provider() === 'openai' ? t('ولّد الصورة أيضًا (OpenAI GPT)') : t('ولّد الصورة أيضًا (OpenRouter)')) : t('ولّد الصورة كمان (Higgsfield)')) : t('اربط OpenRouter أو OpenAI لتوليد الصورة تلقائيًا')) ?></label>
              <button type="button" class="btn-primary w-full mt-3" data-cmd="ailayout"><?= ui_icon('spark', 'w-4 h-4') ?><span><?= e(t('صمّم')) ?></span></button></div>
            <div class="dz-aiform" data-aiform="design" hidden><b class="dz-aiform-t"><?= e(t('تصميم تلقائي')) ?></b><p class="dz-aiform-h"><?= e(t('يكتب العنوان والنص من خدماتك ويختار القالب المناسب.')) ?></p>
              <input id="dz-ai-topic" aria-label="<?= e(t('الموضوع أو الخدمة (اختياري)')) ?>" class="input !mt-0 text-sm" dir="auto" maxlength="300" placeholder="<?= e(t('الموضوع أو الخدمة (اختياري)')) ?>">
              <button type="button" class="btn-primary w-full mt-3" data-cmd="aidesign"><?= ui_icon('spark', 'w-4 h-4') ?><span><?= e(t('اعمل تصميم')) ?></span></button></div>
            <div class="dz-aiform" data-aiform="car" hidden><b class="dz-aiform-t"><?= e(t('كاروسيل كامل')) ?></b><p class="dz-aiform-h"><?= e(t('اكتب موضوعًا، ويتولد كاروسيل بعدة شرائح جاهزة للنشر.')) ?></p>
              <input id="dz-ai-car" aria-label="<?= e(t('مثلًا: 5 أسباب تطلب من عندنا')) ?>" class="input !mt-0 text-sm" dir="auto" maxlength="300" placeholder="<?= e(t('مثلًا: 5 أسباب تطلب من عندنا')) ?>">
              <button type="button" class="btn-primary w-full mt-3" data-cmd="aicarousel"><?= ui_icon('layers', 'w-4 h-4') ?><span><?= e(t('اعمل الكاروسيل')) ?></span></button></div>
            <div class="dz-aiform" data-aiform="img" hidden><b class="dz-aiform-t"><?= e(t('ولّد صورة')) ?></b><p class="dz-aiform-h"><?= e(t('تُوضع في مكان الصورة المحدد أو على اللوحة.')) ?></p>
              <textarea id="dz-ai-img" data-pre="<?= e(mb_substr((string)($_GET['idesc'] ?? ''), 0, 1200)) ?>" aria-label="<?= e(t('صِف الصورة بالتفصيل')) ?>" data-ai="img_prompt,improve" rows="3" class="input !mt-0 text-sm" dir="auto" maxlength="1200" placeholder="<?= e(t('صِف الصورة بالتفصيل')) ?>"></textarea>
              <button type="button" class="btn-primary w-full mt-3" data-cmd="aiimg"><?= ui_icon('image', 'w-4 h-4') ?><span><?= e(t('ولّد')) ?></span></button></div>
            <div class="dz-aiform" data-aiform="head" hidden><b class="dz-aiform-t"><?= e(t('عناوين جذابة')) ?></b><p class="dz-aiform-h"><?= e(t('حدّد نصًا على اللوحة، ثم اختر من العناوين المقترحة.')) ?></p>
              <button type="button" class="btn-primary w-full" data-cmd="aihead"><?= ui_icon('type', 'w-4 h-4') ?><span><?= e(t('اقترح عناوين')) ?></span></button><div id="dz-heads" class="space-y-1.5 mt-2"></div></div>
            <div class="dz-aiform" data-aiform="sizes" hidden><b class="dz-aiform-t"><?= e(t('كل المقاسات')) ?></b><p class="dz-aiform-h"><?= e(t('ينشئ نسخة من التصميم الحالي بمقاس البوست والطولي والستوري والعرضي، ويحفظها في مشاريعي.')) ?></p>
              <button type="button" class="btn-primary w-full" data-cmd="resizeall"><?= ui_icon('copy', 'w-4 h-4') ?><span><?= e(t('اعمل كل المقاسات')) ?></span></button></div>
            <p id="dz-ai-st" role="status" class="text-[11px] text-ink-500 mt-2"></p>
            <script<?= csp_nz() ?>>(function () { var t = document.getElementById('dz-ai-tabs'); if (!t) return; function on(k) { t.querySelectorAll('[data-aitool]').forEach(function (b) { b.classList.toggle('on', b.dataset.aitool === k); b.setAttribute('aria-pressed', b.dataset.aitool === k ? 'true' : 'false'); }); document.querySelectorAll('[data-aiform]').forEach(function (f) { f.hidden = f.dataset.aiform !== k; }); }
              t.addEventListener('click', function (e) { var b = e.target.closest('[data-aitool]'); if (b) { on(b.dataset.aitool); var i = document.querySelector('[data-aiform="' + b.dataset.aitool + '"] textarea, [data-aiform="' + b.dataset.aitool + '"] input:not([type=checkbox])'); if (i) i.focus(); } }); on('layout'); })();</script>
          </section>
          <section data-pane="tpl"><div class="flex items-center justify-between gap-2 mb-2"><h3 class="!mb-0"><?= e(t('قوالب شركتك')) ?></h3><button type="button" id="dz-ct-add" class="btn-ghost !py-1 !text-xs"><?= ui_icon('plus', 'w-3.5 h-3.5') ?><?= e(t('احفظ التصميم قالبًا')) ?></button></div><div id="dz-ct" class="grid grid-cols-2 gap-2 items-start mb-5"></div><h3><?= e(t('قوالب من قاعدة المعرفة بألوانك')) ?></h3><div id="dz-tcat" class="dz-chips"></div><div id="dz-tpls" class="grid grid-cols-2 gap-2 items-start"></div></section>
          <section data-pane="el" hidden>
            <label class="mk-search !w-full mb-3"><?= ui_icon('search') ?><input type="search" id="dz-el-q" aria-label="<?= e(t('ابحث في العناصر…')) ?>" placeholder="<?= e(t('ابحث في العناصر…')) ?>"></label>
            <h3><?= e(t('ملصقات')) ?></h3><div id="dz-stk" class="grid grid-cols-2 gap-2 mb-4"></div>
            <h3><?= e(t('إطارات صور')) ?></h3><div id="dz-frm" class="grid grid-cols-3 gap-2 mb-4"></div>
            <h3><?= e(t('فواصل وأسهم')) ?></h3><div id="dz-lns" class="grid grid-cols-3 gap-2 mb-4"></div>
            <h3><?= e(t('خلفيات بنقوش')) ?></h3><div id="dz-pat" class="grid grid-cols-4 gap-1.5 mb-4"></div>
            <h3><?= e(t('إيموجي ملونة')) ?></h3><div id="dz-emo" class="grid grid-cols-6 gap-1 mb-4"></div>
            <h3 class="flex items-center gap-2"><?= e(t('أيقونات')) ?><span id="dz-ico-st" class="ms-auto inline-flex rounded-lg bg-ink-100 p-0.5 text-[10px] font-normal"><button type="button" data-ist="line" aria-pressed="true" class="on"><?= e(t('خطوط')) ?></button><button type="button" data-ist="duo" aria-pressed="false"><?= e(t('ملونة')) ?></button><button type="button" data-ist="solid" aria-pressed="false"><?= e(t('مصمتة')) ?></button></span></h3><div id="dz-ico" class="grid grid-cols-5 gap-1.5"></div></section>
          <section data-pane="text" hidden><h3><?= e(t('أضف نص')) ?></h3>
            <button type="button" class="dz-add text-2xl font-black" data-add="h1"><?= e(t('عنوان كبير')) ?></button>
            <button type="button" class="dz-add text-lg font-bold" data-add="h2"><?= e(t('عنوان فرعي')) ?></button>
            <button type="button" class="dz-add text-sm" data-add="p"><?= e(t('نص عادي')) ?></button>
            <h3 class="!mt-5"><?= e(t('أنماط جاهزة')) ?></h3><div id="dz-tsty" class="space-y-2 mb-2"></div>
            <h3 class="!mt-5"><?= e(t('تركيبات')) ?></h3>
            <button type="button" class="dz-add" data-add="badge"><span class="inline-block rounded-full bg-red-600 text-white px-3 py-1 text-sm font-bold">-30%</span></button>
            <button type="button" class="dz-add" data-add="cta"><span class="inline-block rounded-xl bg-ink-900 text-white px-4 py-2 text-sm font-bold"><?= e(t('اطلب الآن')) ?></span></button>
            <button type="button" class="dz-add" data-add="quote"><span class="text-3xl leading-none text-brand-600">“</span> <?= e(t('اقتباس عميل')) ?></button>
          </section>
          <section data-pane="shape" hidden><h3><?= e(t('أشكال')) ?></h3>
            <div class="grid grid-cols-3 gap-2">
              <?php foreach (['rect' => '<rect x="4" y="6" width="16" height="12" rx="1"/>', 'round' => '<rect x="4" y="6" width="16" height="12" rx="5"/>', 'circle' => '<circle cx="12" cy="12" r="8"/>', 'tri' => '<path d="M12 4l9 16H3z"/>', 'line' => '<path d="M3 12h18"/>', 'star' => '<path d="M12 3l2.6 5.6 6 .7-4.5 4.1 1.2 6L12 16.5 6.7 19.4l1.2-6L3.4 9.3l6-.7z"/>', 'arrow' => '<path d="M4 12h14M13 6l6 6-6 6"/>', 'blob' => '<path d="M6 7c3-4 10-3 12 1s1 9-4 10-11 0-11-5 1-3 3-6z"/>', 'frame' => '<rect x="4" y="4" width="16" height="16" rx="2" fill="none"/>'] as $k => $svg): $shN = ['rect' => t('مستطيل'), 'round' => t('أركان مستديرة'), 'circle' => t('دائرة'), 'tri' => t('مثلث'), 'line' => t('خط'), 'star' => t('نجمة'), 'arrow' => t('سهم'), 'blob' => t('شكل حر'), 'frame' => t('إطار')][$k]; ?>
                <button type="button" class="dz-shape" data-add="<?= $k ?>" title="<?= e($shN) ?>" aria-label="<?= e($shN) ?>"><svg viewBox="0 0 24 24" class="w-8 h-8" fill="currentColor" stroke="currentColor" stroke-width="<?= in_array($k, ['line', 'arrow', 'frame'], true) ? 2 : 0 ?>"><?= $svg ?></svg></button>
              <?php endforeach; ?></div></section>
          <section data-pane="img" hidden><h3><?= e(t('صور')) ?></h3>
            <button type="button" class="btn-primary w-full" data-cmd="lib"><?= ui_icon('folder', 'w-4 h-4') ?><?= e(t('من مكتبة الوسائط')) ?></button>
            <label class="btn-ghost w-full mt-2 cursor-pointer"><?= ui_icon('upload', 'w-4 h-4') ?><?= e(t('ارفع من جهازك')) ?><input type="file" id="dz-up" accept="image/*" multiple class="hidden"></label>
            <p class="text-[11px] text-ink-400 mt-3"><?= e(t('اسحب أي صورة من جهازك على اللوحة مباشرة.')) ?></p>
            <h3 class="!mt-5 flex items-center gap-1"><?= e(t('صور مجانية')) ?></h3>
            <div id="dz-stock-box"><form id="dz-stock-f" class="flex gap-1.5" data-no-ajax><input id="dz-stock-q" aria-label="<?= e(t('صور مجانية')) ?>" class="input !mt-0 !py-1.5 text-sm flex-1" dir="auto" placeholder="<?= e(t('ابحث بالإنجليزي أفضل: food, coffee…')) ?>"><button class="btn-primary !py-1.5 !px-2.5" aria-label="<?= e(t('بحث')) ?>"><?= ui_icon('search', 'w-4 h-4') ?></button></form>
              <div id="dz-stock" class="grid grid-cols-2 gap-1.5 mt-2"></div><button type="button" id="dz-stock-more" class="btn-ghost w-full !py-1 !text-xs mt-2 hidden"><?= e(t('صور كمان')) ?></button></div></section>
          <section data-pane="bg" hidden><h3><?= e(t('لون الخلفية')) ?></h3><div id="dz-bgc" class="grid grid-cols-6 gap-1.5"></div>
            <h3 class="!mt-5"><?= e(t('تدرجات')) ?></h3><div id="dz-bgg" class="grid grid-cols-4 gap-1.5"></div>
            <label class="flex items-center gap-2 mt-4 text-xs text-ink-600"><?= e(t('لون مخصص')) ?><input type="color" id="dz-bgx" class="h-8 w-12 rounded border border-ink-200"></label></section>
          <section data-pane="brand" hidden>
            <div class="rounded-2xl border border-ink-200 p-3 mb-4 space-y-3" id="dz-kit">
              <b class="block text-sm text-ink-900"><?= e(t('هوية الشركة')) ?></b>
              <div><h3><?= e(t('اللوجو')) ?></h3><div class="flex items-center gap-2"><div id="kit-logo" class="w-16 h-16 rounded-xl border border-dashed border-ink-300 bg-[repeating-conic-gradient(rgb(var(--ink-100))_0_25%,rgb(var(--ink-50))_0_50%)] bg-[length:12px_12px] grid place-items-center overflow-hidden text-[10px] text-ink-400"></div>
                <div class="flex-1 space-y-1"><button type="button" class="btn-ghost w-full !py-1 !text-xs" data-cmd="kitlogo"><?= e(t('اختار اللوجو')) ?></button><button type="button" class="btn-ghost w-full !py-1 !text-xs" data-cmd="addlogo"><?= e(t('حطه في التصميم')) ?></button></div></div></div>
              <div><h3><?= e(t('ألوان الهوية')) ?></h3><div id="kit-cols" class="flex flex-wrap gap-1.5"></div></div>
              <div class="grid grid-cols-2 gap-2"><label class="block text-[11px] text-ink-500"><?= e(t('خط العناوين')) ?><select id="kit-head" class="dz-sel w-full mt-1"></select></label><label class="block text-[11px] text-ink-500"><?= e(t('خط النص')) ?><select id="kit-body" class="dz-sel w-full mt-1"></select></label></div>
              <label class="btn-ghost w-full !py-1 !text-xs cursor-pointer"><?= ui_icon('upload', 'w-4 h-4') ?><?= e(t('ارفع خط الشركة')) ?><input type="file" id="kit-font" accept=".ttf,.otf,.woff,.woff2" class="hidden"></label>
              <div id="kit-fonts" class="flex flex-wrap gap-1.5"></div>
              <label class="flex items-center gap-2 text-xs text-ink-700"><input type="checkbox" id="kit-auto" class="rounded"> <?= e(t('حط اللوجو تلقائيًا في كل قالب')) ?></label>
              <div class="grid grid-cols-2 gap-2"><button type="button" class="btn-primary !py-1.5 !text-xs" data-cmd="kitsave"><?= e(t('حفظ الهوية')) ?></button><button type="button" class="btn-ghost !py-1.5 !text-xs" data-cmd="kitapply"><?= e(t('طبّق على التصميم')) ?></button></div>
              <p class="text-[10px] text-ink-400"><?= e(t('الهوية بتتحفظ للشركة كلها، والقوالب والتصميمات بالذكاء الاصطناعي بتستخدمها.')) ?></p>
            </div>
            <h3><?= e(t('ألوان شركتك')) ?></h3><div id="dz-brand" class="flex flex-wrap gap-2"></div>
            <p class="text-[11px] text-ink-400 mt-2"><?= e(t('من الهوية البصرية في قاعدة المعرفة. دوس على لون يتطبق على العنصر المحدد.')) ?></p>
            <h3 class="!mt-5"><?= e(t('اسم الشركة')) ?></h3><button type="button" class="dz-add font-bold" data-add="brandname"><?= e((string)($co['name'] ?? t('اسم الشركة'))) ?></button>
            <?php if (!empty($co['tagline'])): ?><button type="button" class="dz-add text-sm" data-add="tagline"><?= e((string)$co['tagline']) ?></button><?php endif; ?></section>
        </div>
      </aside>
      <!-- اللوحة -->
      <div class="dz-center"><div class="dz-stage" id="dz-stage"><div id="dz-wrap" class="dz-wrap"><canvas id="dz-c"></canvas></div><div id="dz-drop" class="dz-drop hidden"><?= e(t('سيب الصورة هنا')) ?></div></div>
        <div class="dz-pages"><div id="dz-pages" class="flex items-center gap-2 overflow-x-auto"></div><button type="button" class="dz-padd" data-cmd="addpage" title="<?= e(t('صفحة جديدة')) ?>" aria-label="<?= e(t('صفحة جديدة')) ?>">+</button><span class="text-[11px] text-ink-400 whitespace-nowrap"><?= e(t('صفحات للكاروسيل')) ?></span></div>
        <div class="dz-status"><span id="dz-saved" role="status"></span><details class="dz-keys ms-auto"><summary><?= e(t('اختصارات لوحة المفاتيح')) ?></summary><p>Ctrl+Z <?= e(t('تراجع')) ?> · Ctrl+D <?= e(t('نسخة')) ?> · Ctrl+A <?= e(t('تحديد الكل')) ?> · Del <?= e(t('حذف')) ?> · Ctrl+S <?= e(t('حفظ')) ?> · <?= e(t('الأسهم للتحريك')) ?></p></details></div></div>
      <!-- الخصائص -->
      <?php $alN = ['left' => t('محاذاة لليسار'), 'hcenter' => t('توسيط أفقي'), 'right' => t('محاذاة لليمين'), 'top' => t('محاذاة للأعلى'), 'vcenter' => t('توسيط رأسي'), 'bottom' => t('محاذاة للأسفل')]; ?>
      <aside class="dz-props" id="dz-props">
        <div class="dz-sh"><b><?= e(t('خصائص العنصر')) ?></b><button type="button" id="dz-shx" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
        <div id="dz-none" class="text-center text-sm text-ink-400 py-6 px-4"><?= ui_icon('pointer', 'w-6 h-6 mx-auto mb-2') ?><?= e(t('اختار عنصر على اللوحة عشان تعدّله')) ?></div>
        <div id="dz-multi" hidden class="p-3"><b class="block text-xs text-ink-500 mb-2"><span id="dz-mn"></span> <?= e(t('عناصر محددة')) ?></b>
          <div class="grid grid-cols-6 gap-1 mb-2"><?php foreach (['left' => '⇤', 'hcenter' => '↔', 'right' => '⇥', 'top' => '⤒', 'vcenter' => '↕', 'bottom' => '⤓'] as $k => $g): ?><button type="button" class="dz-tg" data-align="<?= $k ?>" title="<?= e($alN[$k]) ?>" aria-label="<?= e($alN[$k]) ?>"><?= $g ?></button><?php endforeach; ?></div>
          <div class="grid grid-cols-2 gap-1 mb-2"><button type="button" class="dz-ib2" data-align="dh"><?= e(t('توزيع أفقي')) ?></button><button type="button" class="dz-ib2" data-align="dv"><?= e(t('توزيع رأسي')) ?></button></div>
          <button type="button" class="dz-ib2 w-full" data-cmd="group"><?= ui_icon('layers', 'w-4 h-4') ?><?= e(t('اجمعهم')) ?></button></div>
        <div id="dz-p" hidden>
          <div class="dz-row" data-for="any"><span class="dz-lb"><?= e(t('الموضع والحجم')) ?></span><div class="grid grid-cols-2 gap-1.5 w-full"><?php foreach (['x' => 'X', 'y' => 'Y', 'w' => t('العَرض'), 'h' => t('الارتفاع'), 'r' => t('الدوران °')] as $k => $l): ?><label class="dz-num"><span><?= e($l) ?></span><input type="number" data-geo="<?= $k ?>" step="1" dir="ltr"></label><?php endforeach; ?><label class="dz-num"><span><?= ui_icon('lock', 'w-4 h-4 inline-block align-[-3px]') ?></span><select data-geo="lockr" aria-label="<?= e(t('بنسبة ثابتة')) ?>" class="bg-transparent text-[11px]"><option value="1"><?= e(t('بنسبة ثابتة')) ?></option><option value="0"><?= e(t('حر')) ?></option></select></label></div></div>
          <div class="dz-row" data-for="any"><label for="pp-blend"><?= e(t('دمج الطبقة')) ?></label><select id="pp-blend" class="dz-sel w-full"><?php foreach (['source-over' => t('عادي'), 'multiply' => t('ضرب (Multiply)'), 'screen' => t('تفتيح (Screen)'), 'overlay' => t('تراكب (Overlay)'), 'darken' => t('تغميق'), 'lighten' => t('تفتيح فقط'), 'color-dodge' => t('مراوغة لونية'), 'color-burn' => t('حرق لوني'), 'soft-light' => t('ضوء ناعم'), 'hard-light' => t('ضوء قوي'), 'difference' => t('فرق'), 'luminosity' => t('إضاءة'), 'color' => t('لون')] as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></div>
          <div class="grid grid-cols-6 gap-1 mb-3"><?php foreach (['left' => '⇤', 'hcenter' => '↔', 'right' => '⇥', 'top' => '⤒', 'vcenter' => '↕', 'bottom' => '⤓'] as $k => $g): ?><button type="button" class="dz-tg" data-align="<?= $k ?>" title="<?= e($alN[$k]) ?>" aria-label="<?= e($alN[$k]) ?>"><?= $g ?></button><?php endforeach; ?></div>
          <button type="button" class="dz-ib2 w-full mb-3 hidden" data-cmd="ungroup" id="dz-ungroup"><?= e(t('فك التجميع')) ?></button>
          <div id="dz-phbox" hidden class="mb-3 rounded-xl bg-brand-50 p-3 text-xs text-brand-800"><p class="mb-2"><?= e(t('ده مكان صورة. بدّله بصورتك وهتتقص على نفس الشكل.')) ?></p>
            <button type="button" class="btn-primary w-full !py-1.5 !text-xs" data-cmd="phlib"><?= ui_icon('image', 'w-4 h-4') ?><?= e(t('بدّل بصورة')) ?></button>
            <label class="btn-ghost w-full !py-1.5 !text-xs mt-1.5 cursor-pointer"><?= ui_icon('upload', 'w-4 h-4') ?><?= e(t('من جهازك')) ?><input type="file" accept="image/*" class="hidden" data-ux-ch="design"></label></div>
          <div class="dz-row" data-for="text"><label for="pp-font"><?= e(t('الخط')) ?></label><select id="pp-font" class="dz-sel w-full"><?php foreach ($fonts as $f): ?><option value="<?= e($f) ?>" style="font-family:'<?= e($f) ?>'"><?= e($f) ?></option><?php endforeach; ?></select></div>
          <div class="dz-row" data-for="text"><label for="pp-size"><?= e(t('الحجم')) ?></label><input type="range" id="pp-size" min="12" max="260"><span id="pp-size-v" class="w-9 text-end tabular-nums text-xs"></span></div>
          <div class="dz-row flex gap-1" data-for="text">
            <button type="button" class="dz-tg" data-tg="bold" title="<?= e(t('عريض')) ?>"><b>B</b></button><button type="button" class="dz-tg" data-tg="italic" title="<?= e(t('مائل')) ?>"><i>I</i></button><button type="button" class="dz-tg" data-tg="underline" title="<?= e(t('تحته خط')) ?>" aria-label="<?= e(t('تحته خط')) ?>"><u>U</u></button>
            <span class="dz-div"></span><button type="button" class="dz-tg" data-al="right" title="<?= e(t('محاذاة لليمين')) ?>" aria-label="<?= e(t('محاذاة لليمين')) ?>">⇥</button><button type="button" class="dz-tg" data-al="center" title="<?= e(t('توسيط أفقي')) ?>" aria-label="<?= e(t('توسيط أفقي')) ?>">≡</button><button type="button" class="dz-tg" data-al="left" title="<?= e(t('محاذاة لليسار')) ?>" aria-label="<?= e(t('محاذاة لليسار')) ?>">⇤</button></div>
          <div class="dz-row" data-for="text"><label for="pp-lh"><?= e(t('تباعد الأسطر')) ?></label><input type="range" id="pp-lh" min="0.8" max="2.4" step="0.05"></div>
          <div class="dz-row" data-for="text"><span class="dz-lb"><?= e(t('تأثيرات النص')) ?></span>
            <div class="grid grid-cols-2 gap-1 w-full"><?php foreach (['none' => t('بدون'), 'outline' => t('حدود'), 'box' => t('خلفية'), 'grad' => t('تدرج')] as $k => $l): ?><button type="button" class="dz-ib2" data-fx="<?= $k ?>"><?= e($l) ?></button><?php endforeach; ?></div></div>
          <div class="dz-row" data-for="text" id="dz-ls"><label for="pp-cs"><?= e(t('تباعد الحروف (إنجليزي)')) ?></label><input type="range" id="pp-cs" min="-100" max="800" step="10"></div>
          <div class="dz-row" data-for="image"><span class="dz-lb"><?= e(t('شكل الصورة')) ?></span><div class="grid grid-cols-3 gap-1 w-full"><button type="button" class="dz-ib2" data-mask="none" title="<?= e(t('بدون')) ?>" aria-label="<?= e(t('بدون')) ?>">▭</button><button type="button" class="dz-ib2" data-mask="round" title="<?= e(t('أركان مستديرة')) ?>" aria-label="<?= e(t('أركان مستديرة')) ?>">▢</button><button type="button" class="dz-ib2" data-mask="circle" title="<?= e(t('دائرة')) ?>" aria-label="<?= e(t('دائرة')) ?>">◯</button></div></div>
          <div class="dz-row" data-for="image"><span class="dz-lb"><?= e(t('قلب')) ?></span><div class="grid grid-cols-2 gap-1 w-full"><button type="button" class="dz-ib2" data-cmd="flipx">⇋ <?= e(t('أفقي')) ?></button><button type="button" class="dz-ib2" data-cmd="flipy">⇵ <?= e(t('رأسي')) ?></button></div></div>
          <details class="dz-acc" data-for="image"><summary><?= e(t('تعديلات الألوان والحدّة')) ?></summary>
          <?php foreach (['br' => [t('السطوع'), -0.6, 0.6, 0.02], 'ct' => [t('التباين'), -0.6, 0.6, 0.02], 'sa' => [t('التشبع'), -1, 1, 0.05], 'bl' => [t('التغبيش'), 0, 0.5, 0.01], 'vb' => [t('الحيوية'), -1, 1, 0.05], 'hu' => [t('درجة اللون'), -1, 1, 0.02], 'sh' => [t('الحدّة'), 0, 1, 0.05], 'no' => [t('الحبيبات'), 0, 300, 5], 'px' => [t('البكسلة'), 1, 30, 1]] as $k => [$l, $mn, $mx, $st]): ?>
            <div class="dz-row" data-for="image"><label for="flt-<?= $k ?>"><?= e($l) ?></label><input type="range" id="flt-<?= $k ?>" data-flt="<?= $k ?>" min="<?= $mn ?>" max="<?= $mx ?>" step="<?= $st ?>" value="0"></div>
          <?php endforeach; ?>
          </details>
          <div class="dz-row" data-for="image"><span class="dz-lb"><?= e(t('فلاتر جاهزة')) ?></span><div class="grid grid-cols-3 gap-1 w-full"><?php foreach (['none' => t('أصلي'), 'gray' => t('أبيض وأسود'), 'sepia' => t('كلاسيك'), 'warm' => t('دافي'), 'cool' => t('ألوان باردة'), 'vivid' => t('زاهي'), 'vintage' => t('عتيق'), 'polaroid' => t('بولارويد'), 'kodachrome' => t('كوداك'), 'technicolor' => t('سينمائي'), 'brownie' => t('بني'), 'bw' => t('تباين حاد'), 'invert' => t('معكوس')] as $k => $l): ?><button type="button" class="dz-ib2" data-preset="<?= $k ?>"><?= e($l) ?></button><?php endforeach; ?></div></div>
          <div class="dz-row" data-for="image"><span class="dz-lb"><?= e(t('إزالة الخلفية')) ?></span><div class="grid grid-cols-2 gap-1 w-full"><button type="button" class="dz-ib2" data-cmd="rembg-quick" title="<?= e(t('مجانية وفورية: للخلفيات السادة (أبيض أو لون واحد)')) ?>"><?= ui_icon('zap', 'w-4 h-4 inline-block align-[-3px]') ?> <?= e(t('إزالة سريعة')) ?></button><button type="button" class="dz-ib2 !border-brand-300 !text-brand-700" data-cmd="rembg-ai" title="<?= e(t('بالذكاء الاصطناعي: لأي خلفية، تُحسب من رصيد OpenAI')) ?>">✦ <?= e(t('بالذكاء الاصطناعي')) ?></button></div><p id="dz-rembg-st" role="status" class="text-[10px] text-ink-400 mt-1"></p></div>
          <div class="dz-row" data-for="image"><span class="dz-lb"><?= e(t('قص الصورة')) ?></span><div class="grid grid-cols-2 gap-x-3 gap-y-1 w-full text-[10px] text-ink-500"><?php foreach (['l' => t('يسار'), 'r' => t('يمين'), 't' => t('أعلى'), 'b' => t('أسفل')] as $k => $l): ?><label class="flex items-center gap-1"><span class="w-7"><?= e($l) ?></span><input type="range" class="flex-1 accent-brand-600" data-crop="<?= $k ?>" min="0" max="45" step="1" value="0"></label><?php endforeach; ?></div></div>
          <div class="dz-row" data-for="image"><button type="button" class="dz-ib2 w-full" data-cmd="replaceimg"><?= ui_icon('image', 'w-4 h-4') ?><?= e(t('بدّل الصورة')) ?></button></div>
          <div class="dz-row" data-for="fill"><label for="pp-fill"><?= e(t('اللون')) ?></label><input type="color" id="pp-fill" class="h-8 w-12 rounded border border-ink-200"><div id="pp-sw" class="flex flex-wrap gap-1"></div></div>
          <div class="dz-row" data-for="shape"><label for="pp-stroke"><?= e(t('الحدود')) ?></label><input type="color" id="pp-stroke" class="h-8 w-12 rounded border border-ink-200"><input type="range" aria-label="<?= e(t('سمك الحدود')) ?>" id="pp-sw2" min="0" max="40"></div>
          <div class="dz-row" data-for="round"><label for="pp-rx"><?= e(t('استدارة الأركان')) ?></label><input type="range" id="pp-rx" min="0" max="300"></div>
          <div class="dz-row" data-for="any"><label for="pp-op"><?= e(t('الشفافية')) ?></label><input type="range" id="pp-op" min="0.05" max="1" step="0.05"></div>
          <div class="dz-row" data-for="any"><label for="pp-shadow"><?= e(t('ظل')) ?></label><input type="checkbox" id="pp-shadow" class="rounded"></div>
          <div class="grid grid-cols-4 gap-1 mt-3" data-for="any">
            <button type="button" class="dz-ib2" data-cmd="front" title="<?= e(t('لقدام')) ?>"><?= ui_icon('up', 'w-4 h-4') ?></button><button type="button" class="dz-ib2" data-cmd="back" title="<?= e(t('لورا')) ?>"><?= ui_icon('down', 'w-4 h-4') ?></button>
            <button type="button" class="dz-ib2" data-cmd="center" title="<?= e(t('في النص')) ?>">⊕</button><button type="button" class="dz-ib2" data-cmd="lock" title="<?= e(t('قفل')) ?>"><?= ui_icon('lock', 'w-4 h-4') ?></button>
            <button type="button" class="dz-ib2 col-span-2" data-cmd="dup"><?= ui_icon('copy', 'w-4 h-4') ?><?= e(t('نسخة')) ?></button><button type="button" class="btn-danger-ghost !py-1.5 !px-3 !text-sm" data-cmd="del"><?= ui_icon('trash', 'w-4 h-4') ?><?= e(t('حذف')) ?></button></div>
        </div>
        <details id="dz-lyd" class="border-t border-ink-100 p-3 min-h-0" open><summary class="text-xs text-ink-500 cursor-pointer font-bold"><?= e(t('الطبقات')) ?></summary><ol id="dz-layers" class="space-y-1 mt-2 max-h-[34vh] overflow-y-auto text-xs"></ol></details>
      </aside>
    </div>
  </div>
  <script<?= csp_nz() ?>>window.DZ = <?= json_encode(['open' => (int)($_GET['open'] ?? 0), 'kitEdit' => can('settings.manage') || is_ws_owner(), 'ws' => (int)ws('id'), 'uid' => (int)(current_user()['id'] ?? 0), 'tl' => ['a1' => t('عرض رئيسي'), 'offer' => t('عرض خاص'), 'learnMore' => t('اعرف المزيد'), 'a2' => t('خدمة مميزة'), 'service' => t('خدماتنا'), 'a3' => t('لماذا نحن'), 'whyUs' => t('لماذا يختارنا عملاؤنا؟'), 'a4' => t('حلولنا'), 'solutions' => t('حلول متكاملة لأعمالك'), 'a5' => t('رسالتنا'), 'a6' => t('رأي عميل'), 'clientQuote' => t('تعاملنا معهم كان تجربة مختلفة: احترافية في التنفيذ، والتزام بالمواعيد، ونتائج واضحة.'), 'clientName' => t('اسم العميل · المنصب، الشركة'), 'a7' => t('معلومة تهمّك'), 'insight' => t('معلومة تهمّك'), 'a8' => t('أسئلة شائعة'), 'faq' => t('أسئلة شائعة'), 'faqH' => t('إجابات سريعة على أهم أسئلتكم'), 'a9' => t('ندوة أو فعالية'), 'webinar' => t('ندوة عبر الإنترنت'), 'eventDate' => t('الخميس 10 أكتوبر · 7:00 مساءً'), 'eventWhere' => t('أونلاين عبر Zoom · الدخول مجاني'), 'register' => t('سجّل الآن'), 'a10' => t('نحن نوظّف'), 'hiring' => t('نحن نوظّف'), 'joinTeam' => t('انضم إلى فريق يصنع الفرق. نبحث عن كفاءات شغوفة بالتميّز.'), 'role1' => t('مهندس أمن سيبراني'), 'role2' => t('أخصائي مبيعات B2B'), 'role3' => t('مدير مشاريع'), 'apply' => t('قدّم الآن'), 'a11' => t('ستوري احترافية'), 'a12' => t('غلاف كاروسيل'), 'swipe' => t('اسحب للمزيد'), 'a13' => t('شريحة كاروسيل'), 'a14' => t('رقم وإنجاز'), 'stat' => t('مشروع ناجح لعملاء في القطاعين الحكومي والخاص'), 'a15' => t('بانر لينكدإن'), 'a16' => t('تهنئة بمناسبة'), 'greet' => t('كل عام وأنتم بخير'), 'greetSub' => t('نتمنى لكم ولعائلاتكم أيامًا مليئة بالخير والنجاح'), 'a17' => t('إعلان بصورة'), 'a18' => t('مزايا الخدمة'), 'features' => t('لماذا هذه الخدمة؟'), 'a19' => t('خطوات العمل'), 'steps' => t('كيف نعمل معك؟'), 'st1' => t('نفهم احتياجك'), 'st2' => t('نصمم الحل'), 'st3' => t('ننفذ ونتابع'), 'contact' => t('تواصل معنا'), 'a20' => t('كلمة القيادة'), 'ceo' => t('الرئيس التنفيذي'), 'a21' => t('عدّ تنازلي'), 'soon' => t('قريبًا'), 'days' => t('يوم'), 'hours' => t('ساعة'), 'mins' => t('دقيقة'), 'a22' => t('إعلان ستوري'), 'news' => t('جديدنا'), 'a23' => t('رمضان والعيد'), 'ramadan' => t('رمضان كريم'), 'ramadanSub' => t('أعاده الله علينا وعليكم بالخير واليُمن والبركات'), 'a24' => t('إعلان أنيق'), 'announce' => t('إعلان'), 'a25' => t('المشكلة والحل'), 'psH' => t('من التحدي إلى النتيجة'), 'problem' => t('التحدي'), 'problemT' => t('أنظمة متفرقة، ومخاطر غير مرئية، وقرارات بلا بيانات واضحة.'), 'solution' => t('الحل'), 'solutionT' => t('منصة موحّدة تمنحك رؤية كاملة وتحكمًا فوريًا.'), 'a26' => t('ختام كاروسيل'), 'likedIt' => t('أعجبك المحتوى؟'), 'follow' => t('تابعنا لمزيد من الحلول والنصائح، وشاركه مع فريقك.'), 'vSwap' => t('ألوان معكوسة'), 'vInv' => t('فاتح / داكن'), 'vAlt' => t('نسخة بديلة'), 'vStory' => t('ستوري'), 'vTall' => t('طولي')], 'kit' => $kitOut, 'connectUrl' => url('connectors'), 'icons' => ui_icon_paths(), 'hf' => (bool)connector('higgsfield') || (function_exists('img_provider') && img_provider() !== ''), 'kb' => $kbd, 'csrf' => csrf_token(), 'url' => url('designer'), 'brand' => $brand, 'company' => (string)($co['name'] ?? ''), 'tagline' => (string)($co['tagline'] ?? ''), 'img' => $img, 'cpitem' => $cpItem, 'cpplan' => $cpPlan, 'cpurl' => url('content_plan'),
    'title' => mb_substr((string)($_GET['title'] ?? ''), 0, 120), 'text' => mb_substr((string)($_GET['text'] ?? ''), 0, 160), 'fonts' => $fonts,
    'L' => ['h1' => t('عنوان كبير'), 'h2' => t('عنوان فرعي'), 'p' => t('اكتب النص هنا'), 'cta' => t('اطلب الآن'), 'quote' => t('«خدمة ممتازة وسرعة في التنفيذ»'), 'quoteBy' => t('- عميل سعيد'), 'company' => t('اسم الشركة'),
      'saved' => t('اتحفظ في المكتبة ✓'), 'saving' => t('بنحفظ…'), 'err' => t('حصلت مشكلة.'), 'draft' => t('مسودة محفوظة في هذا المتصفح'), 'draftFail' => t('المسودة أكبر من مساحة المتصفح. اضغط «حفظ» حتى لا تفقد عملك.'), 'autoFail' => t('تعذّر الحفظ التلقائي. ستُعاد المحاولة، أو اضغط «حفظ».'),
      'badImg' => t('الملف ليس صورة مدعومة. استخدم PNG أو JPG أو WebP أو GIF.'), 'lockedT' => t('الطبقة مقفلة. افتح قفلها من زر القفل لتعديلها.'), 'lPost' => t('انشره'), 'phT' => t('مكان صورة فارغ'), 'phQ' => t('في التصميم مكان صورة لم تُضَف إليه صورة، وسيظهر كما هو في الملف الناتج.'), 'phBack' => t('العودة لإضافتها'), 'sizeT' => t('مقاس مختلف عن بقية الصفحات'), 'sizeQ' => t('مقاس هذه الصفحة %1، وبقية الصفحات %2. قد تقص المنصات الصور المختلفة في المنشور الواحد.'), 'sizeOk' => t('وحّد المقاس'), 'sizeNo' => t('اترك المقاسين'), 'post10' => t('يقبل المنشور 10 صور بحد أقصى، وستُرسل أول 10 صفحات.'), 'go' => t('متابعة على أي حال'), 'asJpg' => t('الصورة كبيرة، فحُفظت بصيغة JPG.'),
      'goneT' => t('المشروع محذوف'), 'goneQ' => t('حُذف هذا المشروع من مكان آخر. هل تريد حفظ ما على اللوحة مشروعًا جديدًا؟'), 'goneOk' => t('احفظه مشروعًا جديدًا'), 'pageGone' => t('حُذفت الصفحة'), 'pageN' => t('الصفحة %s'), 'maxPages' => t('الحد الأقصى 30 صفحة للمشروع.'), 'mineErr' => t('تعذّر تحميل مشاريعك.'), 'retry' => t('إعادة المحاولة'), 'expErr' => t('تعذّر تجهيز الملف. قد تكون إحدى الصور من موقع لا يسمح بالتصدير؛ احفظها في المكتبة ثم أضفها من جديد.'),
      'aiQ' => t('سيحل التصميم الجديد محل ما على هذه الصفحة. يمكنك الرجوع إليه بزر التراجع.'), 'aiOk' => t('صمّم'), 'genPut' => t('أضف الصورة إلى التصميم'), 'genFail' => t('تعذّر توليد الصورة. حاول مرة أخرى.'),
      'tz' => site_timezone(), 'fsUp' => t('تكبير الخط'), 'fsDown' => t('تصغير الخط'), 'bold' => t('عريض'), 'alignT' => t('محاذاة النص'), 'patT' => t('نقش'), 'frm' => ['polaroid' => t('بولارويد'), 'circle' => t('دائري'), 'round' => t('أركان مستديرة'), 'arch' => t('قوس'), 'stack' => t('متراكب'), 'ring' => t('حلقة')], 'lns' => ['line' => t('خط مستقيم'), 'dash' => t('خط متقطع'), 'wave' => t('خط متموج'), 'arrow' => t('سهم'), 'curve' => t('خط منحنٍ'), 'double' => t('خط مزدوج')], 'cloud' => t('محفوظ في مشاريعي'), 'cloudAt' => t('حُفظ في مشاريعي %s'), 'unsaved' => t('تغييرات لم تُحفظ في مشاريعي'), 'conflictQ' => t('عُدّل هذا المشروع من نافذة أو جهاز آخر بعد أن فتحته. هل تريد الكتابة فوق تلك التعديلات؟'), 'conflictT' => t('تعارض في الحفظ'), 'overwrite' => t('اكتب فوقها'), 'otherQ' => t('هذا المشروع أنشأه %s. حفظك سيغيّر مشروعه. هل تريد المتابعة؟'), 'otherT' => t('مشروع زميل'), 'copyNote' => t('هذا مشروع %s؛ سيُحفظ تعديلك نسخةً خاصة بك.'), 'undoDel' => t('تراجع'), 'deleting' => t('سيُحذف «%s»'), 'moreP' => t('عرض المزيد'), 'byU' => t('بواسطة %s'), 'lyRect' => t('مستطيل'), 'lyCircle' => t('دائرة'), 'lyLine' => t('خط'), 'lyTri' => t('مثلث'), 'lyPath' => t('شكل'), 'lyImg' => t('صورة'), 'lyGroup' => t('مجموعة'), 'lyDots' => t('زخرفة (%s عنصر)'), 'fontDelQ' => t('حذف الخط «%s» من هوية الشركة؟'), 'fontDel' => t('حذف الخط'), 'pdfLoad' => t('جارٍ تجهيز ملف PDF…'), 'lSave' => t('حفظ'), 'lLib' => t('إلى المكتبة'), 'lDl' => t('تنزيل'), 'restore' => t('لديك تصميم لم يُحفظ من آخر مرة. هل تريد إكماله؟'), 'replace' => t('سيحل القالب محل التصميم الحالي على اللوحة.'),
      'tpl' => [t('عرض وخصم'), t('خدمة جديدة'), t('نصيحة'), t('رأي عميل'), t('إعلان حدث'), t('ستوري عرض')], 'offer' => t('عرض خاص'), 'off' => t('خصم 30%'), 'limited' => t('لفترة محدودة'), 'newSvc' => t('خدمة جديدة'), 'tip' => t('نصيحة اليوم'), 'tipTxt' => t('اكتب النصيحة هنا في سطرين'), 'event' => t('انضم لنا'), 'date' => t('الخميس 8 م'), 'swipe' => t('اسحب لفوق'),
      'ph' => t('حط صورتك'), 'sub' => t('اكتب التفاصيل هنا'), 's1' => t('السؤال الأول'), 's2' => t('السؤال التاني'), 's3' => t('السؤال التالت'), 'faqT' => t('أسئلة بتوصلنا كتير'), 'why' => t('ليه تختارنا؟'), 'hoursT' => t('مواعيدنا'),
      'before' => t('قبل'), 'after' => t('بعد'), 'month' => t('الشهر'), 'evTitle' => t('اسم الفعالية'), 'place' => t('المكان'), 'register' => t('سجّل دلوقتي'), 'hiring' => t('بنوظّف!'), 'role' => t('اسم الوظيفة'), 'full' => t('دوام كامل'), 'city' => t('المدينة'), 'apply' => t('قدّم الآن'),
      'new' => t('جديد'), 'from' => t('من'), 'news' => t('خبر جديد'), 'qday' => t('سؤال اليوم'), 'question' => t('رأيك يهمنا'), 'which' => t('أنهي تختار؟'), 'yes' => t('أيوه'), 'no' => t('لأ'), 'hook' => t('اكتب جملة تشد هنا'), 'whySvc' => t('ليه %s؟'), 'swipeSide' => t('اسحب للآخر'),
      'greet' => t('كل سنة وانتم طيبين'), 'greetSub' => t('من كل فريقنا'), 'menu' => t('قائمة الأسعار'), 'item' => t('صنف'), 'orderWa' => t('اطلب على واتساب'),
      'delPage' => t('حذف الصفحة'), 'dupPage' => t('نسخة من الصفحة'), 'delPageQ' => t('تحذف الصفحة دي؟'), 'dsaved' => t('اتحفظ التصميم ✓'), 'ctQ' => t('اسم القالب'), 'ctOk' => t('احفظ القالب'), 'ctDone' => t('حُفظ القالب. يراه كل من يستخدم المصمم في شركتك.'), 'ctNone' => t('لا قوالب محفوظة بعد. صمّم ما يتكرر عندكم ثم اضغط «احفظ التصميم قالبًا».'), 'ctEmpty' => t('التصميم فارغ. أضف عناصر أولًا.'), 'ctUse' => t('ابدأ تصميمًا من هذا القالب'), 'ctDelQ' => t('حذف القالب «%s»؟ التصاميم التي أُنشئت منه لا تتأثر.'), 'pagesN' => t('صفحات'), 'noMine' => t('لا توجد مشاريع بعد. أي تصميم تحفظه يظهر هنا لتفتحه وتعدّله في أي وقت.'),
      'del' => t('حذف'), 'delQ' => t('سيتم حذف «%s» نهائيًا ولا يمكن استرجاعه.'), 'newQ' => t('سيتم إغلاق التصميم الحالي. أي تعديلات غير محفوظة ستُفقد.'), 'newT' => t('مشروع جديد'), 'waitLoad' => t('انتظر حتى يكتمل التحميل ثم احفظ.'), 'carQ' => t('سيحل الكاروسيل الجديد محل التصميم الحالي بكل صفحاته. احفظ تعديلاتك أولًا إن أردت الاحتفاظ بها.'), 'rembgDone' => t('تمت إزالة الخلفية ✓'), 'rembgBusy' => t('جارٍ إزالة الخلفية… قد يستغرق ذلك دقيقة.'), 'rembgNone' => t('الخلفية ليست سادة. استخدم الإزالة بالذكاء الاصطناعي.'), 'rembgCors' => t('تعذر قراءة الصورة. احفظها في المكتبة ثم أعد المحاولة.'), 'newOk' => t('ابدأ مشروعًا جديدًا'), 'ok' => t('تأكيد'), 'cancel' => t('إلغاء'), 'cont' => t('أكمل التصميم'), 'fresh' => t('ابدأ من جديد'), 'restoreT' => t('تصميم غير محفوظ'), 'tplT' => t('استبدال التصميم'), 'tplOk' => t('استخدم القالب'), 'openT' => t('فتح مشروع'), 'openQ' => t('سيتم فتح المشروع بدل التصميم الحالي. احفظ تعديلاتك أولًا إن أردت الاحتفاظ بها.'), 'open' => t('فتح'), 'delT' => t('حذف المشروع'), 'delPageT' => t('حذف الصفحة'), 'rename' => t('إعادة تسمية'), 'renameQ' => t('اكتب الاسم الجديد للمشروع:'), 'saveName' => t('حفظ الاسم'), 'dup' => t('نسخة'), 'duped' => t('تم إنشاء نسخة من المشروع.'), 'deleted' => t('تم حذف المشروع.'), 'nowEditing' => t('مفتوح الآن'), 'noMatch' => t('لا توجد مشاريع بهذا الاسم.'), 'untitled' => t('تصميم بدون اسم'), 'aiDone' => t('اتعمل التصميم ✓ عدّل اللي انت عاوزه'), 'pickText' => t('اختار نص على اللوحة الأول.'),
      'genBusy' => t('بنولّد الصورة… من 10 لـ 60 ثانية'), 'genDone' => t('اتولدت ✓'), 'watch' => t('شاهد'),
      'ramadan' => t('رمضان كريم'), 'ramadanSub' => t('كل عام وأنتم بخير'), 'eid' => t('عيد مبارك'), 'national' => t('اليوم الوطني'), 'nationalSub' => t('دام عزك يا وطن'), 'weekend' => t('عرض الويك إند'), 'fri' => t('الخميس والجمعة بس'),
      'delivery' => t('التوصيل لحد بابك'), 'combo' => t('الوجبة الكاملة'), 'together' => t('الثلاثة مع بعض'), 'special' => t('بسعر خاص'), 'review' => t('رأيك يفرق معانا'), 'reviewSub' => t('لو عجبتك التجربة قيّمنا على جوجل وقولنا رأيك'), 'reviewCta' => t('قيّمنا الآن'),
      'opening' => t('افتتاح فرعنا'), 'endsIn' => t('العرض بيخلص خلال'), 'days' => t('يوم'), 'hours' => t('ساعة'), 'mins' => t('دقيقة'), 'coupon' => t('كود الخصم'), 'couponSub' => t('استخدمه عند الطلب'), 'thanks' => t('شكرًا لكم'), 'thanksSub' => t('على ثقتكم ودعمكم الدايم'),
      'x1' => t('غلاف ريلز'), 'x2' => t('إعلان عرضي'), 'x3' => t('رمضان'), 'x4' => t('عيد'), 'x5' => t('اليوم الوطني'), 'x6' => t('عرض الويك إند'), 'x7' => t('التوصيل'), 'x8' => t('وجبة / باقة'), 'x9' => t('طلب تقييم'), 'x10' => t('كارت التواصل'), 'x11' => t('افتتاح'), 'x12' => t('عد تنازلي'), 'x13' => t('كوبون خصم'), 'x14' => t('شكر'),
      'copy' => t('نسخ'), 'paste' => t('لصق'), 'dup' => t('نسخة'), 'del2' => t('حذف'), 'front' => t('لقدام'), 'back' => t('لورا'), 'group' => t('اجمعهم'), 'ungroup' => t('فك التجميع'), 'lock' => t('قفل'), 'unlock' => t('فك القفل'), 'center' => t('في النص'),
      'show' => t('إظهار'), 'hide' => t('إخفاء'), 'more' => t('المزيد'), 'font' => t('الخط'),
      'stk' => [t('جديد'), t('خصم'), t('الأكثر مبيعًا'), t('توصيل مجاني'), t('عرض محدود'), t('حصري'), t('مجانًا'), t('اطلب الآن')],
      'tsty' => [[t('عنوان فخم'), t('وصف قصير أنيق')], [t('عنوان قوي'), t('سطر يشرح الفكرة')], [t('عرض اليوم'), t('لحد نص الليل')], ['NEW COLLECTION', 'Limited edition']],
      'aiBusy' => t('بنصمّم…'), 'carBusy' => t('بنكتب الكاروسيل…'), 'carDone' => t('اتعمل كاروسيل من %s صفحات ✓'), 'imgWait' => t('التصميم جاهز، وبنولّد الصورة…'), 'resizeDone' => t('اتعملت %s نسخ واتحفظت في تصميماتي ✓'),
      'sizes' => ['1080x1080' => t('بوست'), '1080x1350' => t('طولي'), '1080x1920' => t('ستوري'), '1200x628' => t('عرضي')], 'nothing' => t('مفيش نتايج.'), 'kitSaved' => t('اتحفظت الهوية ✓'), 'kitApplied' => t('اتطبقت الهوية على التصميم ✓'), 'noLogo' => t('اختار اللوجو الأول.'), 'fontUp' => t('اترفع الخط ✓'), 'defFont' => t('افتراضي'),
      'stockAdding' => t('بنحفظ الصورة في المكتبة…'), 'addColor' => t('لون'),
      't1' => t('عرض'), 't2' => t('منتج'), 't3' => t('عن الشركة'), 't4' => t('ليه تختارنا'), 't5' => t('أسئلة شائعة'), 't6' => t('المواعيد والتواصل'), 't7' => t('قبل وبعد'), 't8' => t('فعالية'), 't9' => t('توظيف'), 't10' => t('جديد عندنا'), 't11' => t('خبر'), 't12' => t('ستوري عرض'), 't13' => t('ستوري تصويت'), 't14' => t('غلاف كاروسيل'), 't15' => t('تهنئة'), 't16' => t('قائمة الأسعار'),
      'tplVar' => t('عرض %s نسخ أخرى من القالب'), 'cAll' => t('الكل'), 'cOffer' => t('عروض'), 'cProduct' => t('منتجات'), 'cQuote' => t('الشركة'), 'cEdu' => t('معلومات'), 'cEvent' => t('فعاليات'), 'cStory' => t('ستوري'), 'cCarousel' => t('كاروسيل'), 'cSeason' => t('مناسبات')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<?php // كل سكربتات المصمم defer: بتتحمّل بالتوازي من غير ما تعطّل رسم الصفحة، وبتتنفّذ بالترتيب
       // (fabric قبل designer.js قبل الإضافات) لأن defer بيحافظ على ترتيب المستند. window.DZ متعرّف قبلها. ?>
  <script<?= csp_nz() ?>>/* مبدّل لغة ذكاء المصمم: بيفتكر اختيار المستخدم، وبيوفّر window.dzAiLang لكل أدوات الذكاء */
  (function(){ var KEY='dz_ailang'; var cur=''; try{ cur=localStorage.getItem(KEY)||''; }catch(e){}
    if(!['','ar','en'].includes(cur)) cur='';
    window.dzAiLang=function(){ return cur; };
    var wrap=document.getElementById('dz-ai-lang'); if(!wrap) return;
    var btns=wrap.querySelectorAll('.dz-ailang');
    function paint(){ btns.forEach(function(b){ var on=(b.getAttribute('data-lang')||'')===cur; b.classList.toggle('on', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); }); }
    wrap.addEventListener('click', function(e){ var b=e.target.closest('.dz-ailang'); if(!b) return; cur=b.getAttribute('data-lang')||''; try{ localStorage.setItem(KEY,cur); }catch(e2){} paint(); });
    paint();
  })();</script>
  <script src="assets/vendor/fabric-5.3.0.min.js?v=5.3.0" defer></script>
  <script src="assets/designer.js?v=<?= asset_v('assets/designer.js') ?>" defer></script>
  <script src="assets/designer-pro.js?v=<?= asset_v('assets/designer-pro.js') ?>" defer></script>
  <script src="assets/designer-plus.js?v=<?= asset_v('assets/designer-plus.js') ?>" defer></script>
  <script src="assets/designer-tpl.js?v=<?= asset_v('assets/designer-tpl.js') ?>" defer></script>
  <script src="assets/designer-tools.js?v=<?= asset_v('assets/designer-tools.js') ?>" defer></script>
  <script src="assets/designer-kit.js?v=<?= asset_v('assets/designer-kit.js') ?>" defer></script>
<?php if ($cpItem): ?>
  <script<?= csp_nz() ?>>/* محرّر مدمج لخطة المحتوى: تحميل اللوجو تلقائيًا + حفظ التصميم على المنشور */
  (function(){
    // شعار الهوية مرة واحدة، وفقط إن كان «تلقائيًا» مفعّلًا ولم يضعه القالب
    function boot(n){
      if (!window.dzKit || !window.dzPro || window.dzPro.isBusy()) { if (n < 60) setTimeout(function(){ boot(n + 1); }, 250); return; }
      var k = window.dzKit.kit(); if (!k.auto || !k.logo) return;
      setTimeout(function(){ if (!DZX.cv.getObjects().some(function(o){ return o.dzRole === 'logo'; })) window.dzKit.addLogo(false); }, 1000);
    }
    document.addEventListener('dz:ready', function(){ boot(0); });
    var btn = document.getElementById('dz-cpsave');
    if (btn) btn.addEventListener('click', function(){ if (window.dzPro) window.dzPro.phAsk(false).then(function(ok){ if (ok) cpSave(); }); });
    function cpSave(){
      var X = window.DZX; if (!X) return; btn.disabled = true; var old = btn.innerHTML; btn.textContent = '…';
      var done = function(m, bad){ btn.disabled=false; btn.innerHTML=old; X.toast(m, bad ? 'error' : undefined); }, data;
      try { data = X.exportURL(); } catch (e) { return done(X.L.expErr, true); }
      var fd = new FormData(); fd.append('_csrf', window.DZ.csrf); fd.append('action','savecanvas'); fd.append('id', window.DZ.cpitem); fd.append('img', data);
      fetch(window.DZ.cpurl + '&plan=' + window.DZ.cpplan, { method:'POST', body: fd, credentials:'same-origin' })
        .then(function(r){ return r.json(); }).then(function(j){ if (!j.ok) return done(j.error || X.L.err, true);
          window.dzDirty=false; X.clearDraft(); done(<?= json_encode(t('تم الحفظ'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>); try{ window.parent.postMessage({ dzSaved:true }, location.origin); }catch(e){} })
        .catch(function(){ done(X.L.err, true); });
    }
  })();
  </script>
<?php endif; ?>
<?php }, ['full' => true]);
