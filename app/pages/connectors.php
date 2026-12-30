<?php
/** التكاملات: ربط الشركة بالخدمات الخارجية. الخدمة الواحدة ممكن يبقى ليها أكتر من اتصال. (لصاحب الشركة) */
$pdo = db();
$wid = (int)ws('id');
$registry = connector_registry(); if (!connections('apify')) unset($registry['apify']); // متوقف: يظهر فقط لمن ربطه من قبل، ليحذفه

// وكيل ungiz.com على واتساب: توليد كود ربط / إلغاء ربط رقم
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['wa_code', 'wa_unlink'], true)) {
    if (!empty($_SESSION['impersonator'])) { flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.')); redirect(url('connectors') . '#wa-agent'); } // الرمز يعطي هاتفًا صلاحية باسم صاحب الحساب
    if ($_POST['action'] === 'wa_code') {
        $sc = in_array($_POST['scopes'] ?? '', ['read', 'write', 'publish'], true) ? (string)$_POST['scopes'] : 'read'; // قيمة غير معروفة: أقل صلاحية
        if ($sc === 'publish' && !can('posts.manage')) $sc = 'write'; // لا يمنح العضو الرقم ما لا يملكه هو
        $_SESSION['wa_agent_code'] = ['c' => wa_agent_code_new($wid, (int)(current_user()['id'] ?? 0), $sc), 'w' => $wid]; log_activity('wa_agent.code', $sc);
    } else {
        foreach (wa_agent_links_ws($wid) as $l) if ((int)$l['id'] === (int)($_POST['link'] ?? 0)) { wa_agent_unlink((int)$l['id']); log_activity('wa_agent.unlink', '…' . substr((string)$l['phone'], -4)); flash('success', t('فُصل الرقم.')); }
    }
    redirect(url('connectors') . '#wa-agent');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $provider = (string)($_POST['provider'] ?? '');
    $action = (string)($_POST['action'] ?? '');
    $cid = (int)($_POST['cid'] ?? 0);
    if (!isset($registry[$provider])) {
        redirect(url('connectors'));
    }
    $def = $registry[$provider];
    if (!empty($def['owner_only']) && !is_ws_owner()) {
        flash('error', t('هذا الاتصال يعدّله مالك الشركة فقط.'));
        redirect(url('connectors') . '#' . $provider);
    }
    if ($provider === 'microsoft' && in_array($action, ['ms_share', 'ms_unshare'], true)) { // صناديق مشتركة لكل أعضاء الشركة
        $back = url('connectors') . '#microsoft';
        if (!empty($_SESSION['impersonator'])) { flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.')); redirect($back); }
        if ($action === 'ms_share') {
            if (!uc_ms_ready($wid)) { flash('error', t('لم تفعّل شركتك تكامل Microsoft بعد.')); redirect($back); }
            $via = ''; if (isset($_POST['via'])) { $via = mb_strtolower(trim((string)$_POST['via'])); if (!filter_var($via, FILTER_VALIDATE_EMAIL)) { flash('error', t('اكتب عنوان البريد المشترك كاملًا، مثل info@company.com.')); redirect($back); } }
            redirect(uc_ms_auth_url((int)current_user()['id'], true, $via));
        }
        $em = (string)($_POST['email'] ?? ''); if (uc_mail_rm(uc_shared_id($wid), $em)) { log_activity('mail.unshare', $em); flash('success', t('لم يعد %s متاحًا لأعضاء الشركة.', $em)); }
        redirect($back);
    }
    $aj = !empty($_POST['ajax']); // من النافذة: النتيجة تظهر داخلها بلا إعادة تحميل
    $jx = function (array $a, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
    // اختبار المزوّد قد يستغرق ثواني: تُغلق الجلسة كي لا تتوقف صفحات المستخدم الأخرى، والرسائل تُعاد إليها في النهاية
    unset($_SESSION['flash']); session_write_close();
    $fin = function () use ($aj, $jx, $provider) {
        $fl = (array)($_SESSION['flash'] ?? []);
        if ($aj) { $e = array_values(array_filter($fl, function ($x) { return $x['type'] === 'error'; })); $jx($e ? ['ok' => false, 'error' => $e[0]['msg']] : ['ok' => true, 'msg' => implode(' ', array_column($fl, 'msg'))]); }
        @session_start(); $_SESSION['flash'] = array_merge((array)($_SESSION['flash'] ?? []), $fl); redirect(url('connectors') . '#' . $provider);
    };
    $bad = function (string $m, string $field = '', int $code = 200) use ($aj, $jx, $fin) { if ($aj) $jx(['ok' => false, 'error' => $m, 'field' => $field !== '' ? $field : (string)($GLOBALS['conn_bad_field'] ?? '')], $code); $_SESSION['flash'][] = ['type' => 'error', 'msg' => $m]; $fin(); };
    $existing = null;
    foreach (connections($provider, null, true) as $c) {
        if ((int)$c['id'] === $cid) $existing = $c;
    }

    $znDrop = function (int $id) use ($pdo) { $pdo->prepare('DELETE FROM settings WHERE name = ?')->execute(['zn_det_' . $id]); };
    if ($cid && !$existing) { $bad(t('هذا الاتصال حُذف أو لم يعد متاحًا. حدّث الصفحة.'), '', 404); }
    if ($action === 'save' && !ai_lock('conn_' . $provider, $wid, 15)) { $bad(t('يُحفظ اتصال آخر الآن. أعد المحاولة بعد لحظات.')); }
    if ($action === 'save') $GLOBALS['conn_cache_drop'] = true; // بعد القفل: نرى ما حفظه الطلب السابق
    if ($action === 'save' && !$existing && !empty($def['single']) && connections($provider, null, true)) { $bad(t('هذا التكامل يقبل اتصالًا واحدًا فقط. عدّل الاتصال الموجود.')); }
    if ($action === 'save') {
        $label = is_string($_POST['label'] ?? '') ? trim($_POST['label'] ?? '') : '';
        $sameC = function (array $a, array $b): bool { $a = array_map('strval', $a); $b = array_map('strval', $b); ksort($a); ksort($b); return $a === $b; }; // «1e3» و«1000» مختلفتان
        $creds = [];
        foreach ($def['fields'] as $f) {
            $v = $_POST['f'][$f['key']] ?? ''; if (!is_string($v)) $bad(t('اكتب %s.', $f['label']), $f['key']); $v = trim($v);
            if ($v === '' && $existing && !empty($f['secret']) && empty($_POST['clr'][$f['key']])) {
                $v = (string)($existing['credentials'][$f['key']] ?? ''); // خانة سرية فاضية = سيب القديمة
            }
            if (($f['type'] ?? '') === 'select' && !isset($f['options'][$v])) $v = (string)($f['default'] ?? array_key_first($f['options']));
            if ($v === '' && empty($f['optional'])) {
                $bad(t('اكتب %s.', $f['label']), $f['key']);
            }
            if (!empty($f['only']) && ($creds[$f['only'][0]] ?? '') === $f['only'][1] && !preg_match('~^https?://[^\s/]+~i', $v)) $bad(t('اكتب %s.', $f['label']), $f['key']);
            if (!empty($f['port']) && (!ctype_digit($v) || (int)$v < 1 || (int)$v > 65535)) $bad(t('المنفذ رقم من 1 إلى 65535، مثل 465 أو 587.'), $f['key']);
            $creds[$f['key']] = $v;
        }
        // من لصق المفتاح في خانة الاسم: لا نحفظه اسمًا، لأن الاسم يظهر في الصفحة بلا تشفير
        foreach ($creds as $v) if (strlen((string)$v) >= 12 && $label !== '' && strpos($label, (string)$v) !== false) $label = (string)$def['name'];
        foreach (connections($provider, null, true) as $c) {
            if ((int)$c['id'] !== $cid && $sameC($c['credentials'], $creds)) {
                $bad(t('هذا المفتاح مضاف بالفعل باسم «%s».', $c['label']));
            }
        }
        $models = null;
        try {
            if (!empty($def['ai_models'])) {
                $models = ai_test_key($provider, $creds['api_key']);
                $info = t('%s موديل متاح', count($models));
            } else {
                $info = (string)$def['test']($creds);
            }
        } catch (Throwable $ex) {
            $bad(!empty($GLOBALS['conn_bad_field']) ? connector_err_clean($ex->getMessage(), $creds) : t('لم يقبل %s بيانات الربط، ولم يُحفظ شيء: %s', $def['name'], connector_err_clean($ex->getMessage(), $creds)));
        }
        // إعدادات الاتصال كما هي الآن في القاعدة: الاختبار قد يستغرق ثواني غيّر خلالها عضو آخر شيئًا
        if ($existing) { $fq = $pdo->prepare('SELECT settings FROM connectors WHERE id = ? AND workspace_id = ?'); $fq->execute([(int)$existing['id'], $wid]); $fr = $fq->fetchColumn(); if ($fr === false) { $bad(t('هذا الاتصال حُذف أو لم يعد متاحًا. حدّث الصفحة.')); } $existing['settings'] = json_decode((string)$fr, true) ?: []; }
        $same = $existing && $sameC($existing['credentials'], $creds);
        $settings = $same ? $existing['settings'] : array_intersect_key((array)($existing['settings'] ?? []), array_flip(['primary', 'disabled', 'tier', 'profile_id', 'or_model', 'model', 'hook_token'])); // المفاتيح تغيّرت: تُجلب الموديلات من جديد ويبقى غيرها
        unset($settings['last_error']);
        if ($models !== null) {
            $settings['models'] = $models;
            if (!in_array($settings['model'] ?? '', $models, true)) $settings['model'] = ai_default_model($models);
            if (!ai_connections() || !array_filter(ai_provider_keys(), function ($p) { foreach (connections($p, null, true) as $c) if (!empty($c['settings']['primary'])) return true; return false; })) $settings['primary'] = true;
        }
        $nid = save_connector($pdo, $wid, $provider, $creds, $settings, $info, $label !== '' ? mb_substr($label, 0, 120) : ($existing ? null : $def['name']), $existing ? (int)$existing['id'] : null);
        $znDrop($nid); log_activity('connector.save', $provider . ' ' . $label);
        if ($aj) $jx(['ok' => true, 'info' => $info, 'edit' => (bool)$existing]);
        flash('success', $existing ? t('حُفظ الاتصال.') : t('أُضيف الاتصال وهو يعمل.'));
    }

    if ($action === 'tier' && $existing && $provider === 'openrouter') {
        $tv = in_array($_POST['tier'] ?? '', ['free', 'cheap', 'any'], true) ? $_POST['tier'] : 'cheap';
        connector_edit($wid, (int)$existing['id'], function ($s) use ($tv) { $s['tier'] = $tv; return $s; }); log_activity('connector.tier', $provider . ' ' . $tv);
        flash('success', t('تم الحفظ.'));
    }

    if ($action === 'vid_model' && $existing && $provider === 'openrouter') {
        $m = trim((string)($_POST['vid_model'] ?? ''));
        $ok = $m === '' || (function_exists('vid_or_models') && in_array($m, array_column(vid_or_models($existing), 'id'), true));
        $rs = trim((string)($_POST['vid_res'] ?? '')); if ($rs !== '' && !preg_match('/^[0-9]{3,4}p$|^[124]K$|^4k$/', $rs)) $rs = '';
        if ($ok && $m !== (string)setting('vid_or_model_' . (int)ws('id'), '')) $rs = ''; // موديل جديد: جودته الافتراضية
        if ($ok) { save_setting('vid_or_model_' . (int)ws('id'), $m); save_setting('vid_or_res_' . (int)ws('id'), $rs); log_activity('connector.model', 'video ' . $m); flash('success', t('تم الحفظ.')); } else flash('error', t('الموديل غير متاح.'));
    }
    if ($action === 'img_model' && $existing && $provider === 'openrouter') {
        $m = trim((string)($_POST['img_model'] ?? ''));
        $ok = $m === '' || (function_exists('img_or_models') && in_array($m, array_column(img_or_models($existing), 'id'), true));
        if ($ok) { save_setting('img_or_model_' . (int)ws('id'), $m); log_activity('connector.model', 'image ' . $m); flash('success', t('تم الحفظ.')); } else flash('error', t('الموديل غير متاح.'));
    }

    if ($action === 'model' && $existing && !empty($def['ai_models'])) {
        $m = (string)($_POST['model'] ?? ''); $okM = false;
        connector_edit($wid, (int)$existing['id'], function ($s) use ($m, &$okM) { if (in_array($m, $s['models'] ?? [], true)) { $s['model'] = $m; $okM = true; } return $s; });
        if ($okM) { log_activity('connector.model', $provider . ' ' . $m); flash('success', t('سيتم استخدام %s.', $m)); } else flash('error', t('الموديل غير متاح.'));
    }

    if ($action === 'retest' && $existing) {
        $nowL = connector_when(gmdate('Y-m-d H:i:s') . ' UTC');
        try {
            $mods = null;
            if (!empty($def['ai_models'])) {
                $mods = ai_test_key($provider, $existing['credentials']['api_key']);
                $info = t('%s موديل متاح', count($mods));
            } else {
                $info = (string)$def['test']($existing['credentials']);
            }
            connector_edit($wid, (int)$existing['id'], function ($s) use ($mods) { unset($s['last_error']); if ($mods !== null) { $s['models'] = $mods; if (!in_array($s['model'] ?? '', $mods, true)) $s['model'] = ai_default_model($mods); } return $s; }, ['info' => $info, 'checked' => true]);
            if ($provider === 'zernio') { $cv = $existing; $GLOBALS['conn_cache_drop'] = true; conn_zn_details($cv, 0); }
            if ($aj) $jx(['ok' => true, 'info' => $info, 'at' => $nowL]);
            flash('success', t('الاتصال يعمل: %s', $info));
        } catch (Throwable $ex) {
            $em = connector_err_clean($ex->getMessage(), $existing['credentials']); $was = (string)($existing['settings']['last_error'] ?? '');
            try { connector_edit($wid, (int)$existing['id'], function ($s) use ($em) { $s['last_error'] = $em; return $s; }, ['checked' => true]); } catch (Throwable $e2) {}
            if ($was === '') log_activity('connector.fail', $provider . ' ' . $existing['label'] . ': ' . mb_substr($em, 0, 200)); // أول فشل بعد نجاح فقط
            if ($aj) $jx(['ok' => false, 'error' => $em, 'at' => $nowL, 'tested' => true]);
            flash('error', t('الاختبار فشل: %s', $em));
        }
    }

    if ($action === 'toggle' && $existing) {
        // الحالة المطلوبة صريحة: ضغطتان أو نافذتان لا تعكس إحداهما الأخرى
        $off = isset($_POST['on']) ? empty($_POST['on']) : empty($existing['settings']['disabled']);
        $settings = connector_edit($wid, (int)$existing['id'], function ($s) use ($off) { $s['disabled'] = $off; return $s; }) ?: ['disabled' => $off];
        if ($off && !empty($def['ai_models']) && !empty($existing['settings']['primary'])) { // إيقاف الأساسي: ينتقل الدور إلى أول مزود يعمل
            foreach (ai_provider_keys() as $p) foreach (connections($p, null, true) as $c) if ((int)$c['id'] !== (int)$existing['id'] && empty($c['settings']['disabled'])) { connector_edit($wid, (int)$existing['id'], function ($s) { $s['primary'] = false; return $s; }); connector_edit($wid, (int)$c['id'], function ($s) { $s['primary'] = true; return $s; }); flash('success', t('%s أصبح المزود المختار للمساعد.', $registry[$p]['name'] ?? $p)); break 2; }
        }
        log_activity('connector.toggle', $provider . ' ' . ($settings['disabled'] ? 'off' : 'on'));
        flash('success', $settings['disabled'] ? t('تم إيقاف "%s". لن يُستخدم في أي مكان حتى تعيد تفعيله.', $existing['label']) : t('تم تفعيل "%s".', $existing['label']));
    }

    if ($action === 'primary' && $existing && ($def['category'] ?? '') === 'ai') {
        ai_lock('conn_primary', $wid, 10); $pdo->beginTransaction(); // مزود أساسي واحد دائمًا
        foreach (ai_provider_keys() as $p) {
            foreach (connections($p, null, true) as $c) {
                $on1 = (int)$c['id'] === (int)$existing['id'];
                connector_edit($wid, (int)$c['id'], function ($s) use ($on1) { $s['primary'] = $on1; return $s; });
            }
        }
        $pdo->commit(); log_activity('connector.primary', $provider);
        flash('success', t('%s أصبح المزود المختار للمساعد.', $def['name']));
    }

    if ($action === 'profile' && $existing) {
        $pid = trim((string)($_POST['profile_id'] ?? '')) ?: null; $okP = $pid === null;
        if (!$okP) try { $okP = in_array($pid, array_map('strval', array_column((new Zernio($existing['credentials']['api_key'] ?? ''))->profiles(), '_id')), true); } catch (Throwable $ex) { $okP = null; }
        if ($okP) { connector_edit($wid, (int)$existing['id'], function ($s) use ($pid) { $s['profile_id'] = $pid; return $s; }); $znDrop((int)$existing['id']); log_activity('connector.profile', $provider . ' ' . (string)$pid); flash('success', t('تم الحفظ.')); }
        else flash('error', $okP === null ? t('تعذّر التحقق من ملف النشر الآن. أعد المحاولة بعد قليل.') : t('ملف النشر هذا ليس ضمن الاتصال.'));
    }

    if ($action === 'delete' && $existing) {
        $pdo->prepare("DELETE FROM connectors WHERE id = ? AND workspace_id = ?")->execute([$existing['id'], $wid]); $GLOBALS['conn_cache_drop'] = true;
        $znDrop((int)$existing['id']); log_activity('connector.delete', $provider . ' ' . $existing['label']);
        if ($provider === 'openrouter') { $lq = $pdo->prepare("SELECT COUNT(*) FROM connectors WHERE workspace_id = ? AND provider = 'openrouter'"); $lq->execute([$wid]); if (!(int)$lq->fetchColumn()) foreach (['img_or_model_', 'vid_or_model_', 'vid_or_res_'] as $sk) save_setting($sk . $wid, ''); }
        if (!empty($def['ai_models']) && !empty($existing['settings']['primary'])) { // حُذف المزود الأساسي: ينتقل الدور إلى أول اتصال فعّال بدل أن يبقى المساعد بلا اختيار واضح
            foreach (ai_provider_keys() as $p) foreach (connections($p, null, true) as $c) if ((int)$c['id'] !== (int)$existing['id'] && empty($c['settings']['disabled'])) { connector_edit($wid, (int)$c['id'], function ($s) { $s['primary'] = true; return $s; }); flash('success', t('%s أصبح المزود المختار للمساعد.', $registry[$p]['name'] ?? $p)); break 2; }
        }
        flash('success', t('فُصل الاتصال «%s». لن تظهر حساباته هنا بعد الآن.', $existing['label']));
    }
    $fin();
}

/** ملفات النشر وعدد الحسابات لاتصال Zernio. $max = أقصى عمر للمحفوظ بالثواني، وnull = المحفوظ مهما كان عمره دون انتظار المزوّد */
function conn_zn_details(array $c, ?int $max): array
{
    $d = ['profiles' => [], 'accounts' => null, 'error' => null, 'who' => '', 'mail' => '', 'wsn' => '']; $k = 'zn_det_' . (int)$c['id'];
    $zc = json_decode((string)setting($k, ''), true); $has = is_array($zc) && is_array($zc['d'] ?? null); if ($has && $max !== null && !isset($zc['d']['mail'])) $zc['at'] = 0; // نتيجة محفوظة قبل إضافة البريد
    if ($max === null || ($has && (int)($zc['at'] ?? 0) > time() - (empty($zc['d']['error']) ? $max : min($max, 60)))) return ($has ? $zc['d'] : []) + $d;
    try {
        $cl = new Zernio($c['credentials']['api_key'] ?? '');
        $d['profiles'] = array_map(function ($p) { return ['_id' => (string)($p['_id'] ?? ''), 'name' => (string)($p['name'] ?? ''), 'accountCount' => (int)($p['accountCount'] ?? 0)]; }, (array)$cl->profiles());
        $d['accounts'] = count($cl->request('GET', '/v1/accounts', array_filter(['profileId' => $c['settings']['profile_id'] ?? null]))['accounts'] ?? []);
        try { $v = $cl->request('GET', '/v1/auth/verify'); $d['who'] = mb_substr(trim((string)($v['name'] ?? '')), 0, 120); $d['mail'] = mb_substr(trim((string)($v['email'] ?? '')), 0, 190); } catch (Throwable $e) {} // صاحب المفتاح للعرض: غيابه ليس عطلًا
        try { $d['wsn'] = mb_substr(trim((string)($cl->request('GET', '/v1/users/me')['workspaceName'] ?? '')), 0, 120); } catch (Throwable $e) {}
    } catch (Throwable $ex) { $d['error'] = connector_err_clean($ex->getMessage(), $c['credentials']); }
    save_setting($k, json_encode(['at' => time(), 'd' => $d], JSON_UNESCAPED_UNICODE));
    return $d;
}
function conn_acc_n(int $n): string { return $n === 0 ? t('لا حسابات مربوطة') : ($n === 1 ? t('حساب واحد مربوط') : ($n === 2 ? t('حسابان مربوطان') : ($n % 100 >= 3 && $n % 100 <= 10 ? t('%s حسابات مربوطة', $n) : t('%s حسابًا مربوطًا', $n)))); }

// محتوى نافذة خدمة واحدة: يُطلب عند فتحها، فلا تنتظر الصفحة المزوّد ولا تحمل إحدى عشرة نافذة
if (($_GET['ajax'] ?? '') === 'sched') { // قبل الفصل: كم منشورًا مجدولًا عبر هذا الاتصال. 'n' = null إن تعذّر العد
    $n = null; $cid = (int)($_GET['cid'] ?? 0); session_write_close(); $own = array_filter(connections('zernio', $wid), function ($c) use ($cid) { return (int)$c['id'] === $cid; });
    if ($own) try { $zz = ZernioMulti::forWorkspace($wid); $r = $zz->client($cid)->request('GET', '/v1/posts', array_filter(['status' => 'scheduled', 'limit' => 100, 'profileId' => $zz->profileOf($cid)])); $n = (int)($r['pagination']['total'] ?? $r['total'] ?? count((array)($r['posts'] ?? []))); }
    catch (Throwable $e) { error_log('connector sched count: ' . $e->getMessage()); }
    header('Content-Type: application/json; charset=utf-8'); exit(json_encode(['t' => $n === null ? t('تعذّر عدّ المنشورات المجدولة عبره الآن. راجع صفحة المنشورات قبل الفصل.') : ($n ? t('منشورات مجدولة عبره: %s. تبقى لدى خدمة النشر، ولن تستطيع تعديلها أو إلغاءها من هنا.', $n) : t('لا منشورات مجدولة عبره.'))], JSON_UNESCAPED_UNICODE));
}
if (($_GET['ajax'] ?? '') === 'drawer') {
    $k = (string)($_GET['k'] ?? ''); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store');
    if (!isset($registry[$k])) { http_response_code(404); exit; }
    sess_pause(); connector_drawer($k, $registry[$k]); exit;
}
$details = []; foreach (connections('zernio') as $c) $details[(int)$c['id']] = conn_zn_details($c, null);

/** وقت الفحص بتوقيت الشركة وبصيغة واحدة في الصفحة وفي رد الاختبار */
function connector_when(?string $iso): string
{
    if (!$iso) return ''; $x = fmt_date($iso, 'd/m/Y h:i A');
    return lang() !== 'en' ? strtr($x, ['AM' => 'ص', 'PM' => 'م']) : $x;
}

/** خانة إعداد واحدة: سرية (password)، أو قائمة، أو نص عادي بقيمته الحالية */
function connector_field(array $f, ?array $c, bool $isNew): string
{
    $name = 'f[' . e($f['key']) . ']';
    $cur = $c['credentials'][$f['key']] ?? ($f['default'] ?? '');
    if (($f['type'] ?? '') === 'select') {
        $h = '<select name="' . $name . '" class="input">';
        foreach ($f['options'] as $ov => $ol) $h .= '<option value="' . e($ov) . '"' . ((string)$cur === (string)$ov ? ' selected' : '') . '>' . e($ol) . '</option>';
        return $h . '</select>';
    }
    if (!empty($f['secret'])) {
        return '<div class="relative"><input name="' . $name . '" type="password" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true" dir="ltr" class="input pe-10" placeholder="' . e($isNew ? ($f['placeholder'] ?? '') : t('•••••••••• محفوظ (اكتب قيمة جديدة لتغييره)')) . '"' . ($isNew && empty($f['optional']) ? ' required' : '') . '>'
            . '<button type="button" data-reveal class="cnd-eye absolute end-1 top-1/2 -translate-y-1/2 mt-0.5 p-1.5 rounded-lg text-ink-400 hover:text-ink-700 hover:bg-ink-100" title="' . e(t('إظهار')) . '" aria-label="' . e(t('إظهار أو إخفاء ما كتبته')) . '" aria-pressed="false"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button></div>'
            . (!$isNew && !empty($f['optional']) && (string)$cur !== '' ? '<span class="flex items-center gap-2 mt-1 text-xs text-ink-600"><input type="checkbox" name="clr[' . e($f['key']) . ']" value="1" id="clr-' . (int)$c['id'] . '-' . e($f['key']) . '"><span>' . e(t('امسح القيمة المحفوظة')) . '</span></span>' : '');
    }
    return '<input name="' . $name . '" type="text" autocomplete="off" data-lpignore="true" data-1p-ignore="true" dir="ltr" class="input" value="' . e($isNew ? ($f['default'] ?? '') : (string)$cur) . '" placeholder="' . e($f['placeholder'] ?? '') . '"' . ($isNew && empty($f['optional']) ? ' required' : '') . '>';
}


/** محتوى نافذة الخدمة */
function connector_drawer(string $key, array $def): void
{
    $conns = connections($key, null, true); $locked = !empty($def['owner_only']) && !is_ws_owner(); $nice = 'connector_when';
    $hid = function ($key, $c, $action) { return csrf_field() . '<input type="hidden" name="provider" value="' . e($key) . '"><input type="hidden" name="cid" value="' . (int)$c['id'] . '"><input type="hidden" name="action" value="' . $action . '">'; };
    $ok = function ($c) { return '<span class="cnd-live">' . e($c) . '</span>'; };
    $fattr = function (array $f): string { return (!empty($f['guid']) ? ' data-guid' : '') . (!empty($f['notguid']) ? ' data-notguid="' . e($f['notguid']) . '"' : '') . (!empty($f['only']) ? ' data-only="' . e(implode('|', $f['only'])) . '"' : ''); };
    ?>
      <div class="flex-1 overflow-y-auto p-5 space-y-4" data-scroll>
        <?php if (!$conns && !empty($def['uses'])): ?><div class="cnx-uses"><b><?= e(t('ما الذي يعمل بعد الربط؟')) ?></b><ul><?php foreach ($def['uses'] as $u): ?><li><?= ui_icon('check', 'w-3.5 h-3.5') ?><?= e($u) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
        <?php foreach ($conns as $i => $c): $d = $key === 'zernio' && empty($c['settings']['disabled']) ? conn_zn_details($c, 300) : ['profiles' => [], 'accounts' => null, 'error' => null]; $isAi = !empty($def['ai_models']); ?>
          <div class="rounded-2xl border border-ink-200 p-4 space-y-4">
            <div class="flex items-start gap-3">
              <div class="flex-1 min-w-0">
                <div class="flex items-center gap-2">
                  <b class="text-ink-900 truncate"><?= e(mb_strtolower(trim((string)$c['label'])) === mb_strtolower((string)$key) ? $def['name'] : $c['label']) ?></b>
                  <?php if ($isAi ? !empty($c['settings']['primary']) : ($c['id'] === (array_values(array_filter($conns, function ($x) { return empty($x['settings']['disabled']); }))[0]['id'] ?? 0) && count($conns) > 1)): ?><span class="badge !bg-brand-50 !text-brand-700" title="<?= e($isAi ? t('المزود المختار للمساعد') : t('يُستخدم أولًا')) ?>">★ <?= e(t('الأساسي')) ?></span><?php endif; ?>
                  
                  <?php if (!empty($c['settings']['disabled'])): ?><span class="badge !bg-amber-100 !text-amber-700"><?= e(t('متوقف')) ?></span><?php endif; ?>
                </div>
                <p class="text-xs mt-1 <?= ($d['error'] || !empty($c['settings']['last_error'])) ? 'text-red-600' : 'text-ink-500' ?>" data-ct-st="<?= (int)$c['id'] ?>">
                  <?php if ($d['error']): ?><?= e(t_stored((string)$d['error'], t('فشل آخر فحص. افحص الاتصال مرة أخرى لترى السبب.'))) ?>
                  <?php elseif (!empty($c['settings']['last_error'])): ?>✕ <?= e(t('الاختبار فشل: %s', t_stored((string)$c['settings']['last_error'], t('فشل آخر فحص. افحص الاتصال مرة أخرى لترى السبب.')))) ?>
                  <?php elseif ($key === 'zernio'): ?><?= $ok(t('يعمل')) ?> · <?= e(conn_acc_n((int)$d['accounts'])) ?>
                  <?php elseif ($isAi && !empty($c['settings']['models'])): ?><?= $ok(t('%s موديل متاح', count($c['settings']['models']))) ?>
                  <?php else: ?><?= $ok($c['info'] ?: t('يعمل')) ?><?php endif; ?>
                </p>
                <?php if ($key === 'zernio' && array_filter([$d['mail'] ?? '', $d['who'] ?? '', $d['wsn'] ?? ''])): ?><dl class="cnd-who"><?php foreach ([[t('البريد'), $d['mail'] ?? ''], [t('الاسم'), $d['who'] ?? ''], [t('مساحة العمل'), $d['wsn'] ?? '']] as $x): if ($x[1] === '') continue; ?><div><dt><?= e($x[0]) ?></dt><dd><bdi><?= e($x[1]) ?></bdi></dd></div><?php endforeach; ?></dl><?php endif; ?>
                <p class="text-xs text-ink-500 mt-0.5" data-ct-at="<?= (int)$c['id'] ?>"><?= !empty($c['checked_at']) ? e(t('آخر فحص: %s', $nice($c['checked_at']))) : '' ?></p>
              </div>
              <?php $on = empty($c['settings']['disabled']); ?>
              <form method="post" title="<?= !$locked ? ($on ? e(t('إيقاف')) : e(t('تفعيل'))) : e(t('هذا الاتصال يعدّله مالك الشركة فقط.')) ?>"><?= $hid($key, $c, 'toggle') ?><input type="hidden" name="on" value="<?= $on ? 0 : 1 ?>">
                <button type="submit" role="switch" aria-label="<?= e(t('تشغيل الاتصال %s', $c['label'])) ?>" aria-checked="<?= $on ? 'true' : 'false' ?>" data-switch <?= !$locked ? '' : 'disabled' ?> class="relative inline-flex w-11 h-6 rounded-full transition disabled:opacity-50 disabled:cursor-not-allowed <?= $on ? 'bg-lime-500' : 'bg-ink-300' ?>">
                  <span class="absolute top-0.5 start-0.5 w-5 h-5 rounded-full bg-[#fff] shadow transition-transform <?= $on ? 'translate-x-5 rtl:-translate-x-5' : '' ?>"></span></button></form>
            </div>

            <?php if (!$locked): ?>
            <div class="flex flex-wrap gap-2">
              <form method="post" data-autotest="<?= (int)$c['id'] ?>" data-age="<?= !empty($c['checked_at']) ? max(0, time() - (int)strtotime((string)$c['checked_at'])) : 999999 ?>" data-off="<?= empty($c['settings']['disabled']) ? 0 : 1 ?>"><?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="retest">
                <button class="btn-ghost cnd-b" title="<?= e(t('يُختبر الاتصال تلقائيًا عند فتح الصفحة. اضغط لإعادة الاختبار الآن.')) ?>"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 4v6h6M20 20v-6h-6M5 13a7 7 0 0012.9 3M19 11A7 7 0 006.1 8"/></svg><?= e(t('إعادة الاختبار')) ?></button></form>

              <?php if ($isAi && empty($c['settings']['primary']) && empty($c['settings']['disabled'])): ?>
              <form method="post"><?= $hid($key, $c, 'primary') ?><button class="btn-ghost cnd-b" title="<?= e(t('يستخدم المساعد هذا المزود أولًا')) ?>">★ <?= e(t('اجعله الأساسي')) ?></button></form>
              <?php endif; ?>

              <form method="post" class="ms-auto"<?= $key === 'zernio' ? ' data-sched="' . e(url('connectors', ['ajax' => 'sched', 'cid' => (int)$c['id']])) . '"' : '' ?> data-confirm="<?= e(t('فصل الاتصال «%s»؟ تُحذف مفاتيحه من المنصة وتختفي حساباته منها، ولا يُحذف شيء لدى المزوّد نفسه.', $c['label']) . ($key === 'zernio' && (int)$d['accounts'] > 0 ? ' ' . t('الحسابات المتأثرة: %s. لن تستطيع النشر عليها أو الرد منها هنا.', (int)$d['accounts']) : '')) ?>" data-confirm-danger data-confirm-ok="<?= e(t('فصل')) ?>">
                <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="delete">
                <button class="btn cnd-b text-red-600 hover:bg-red-50"><?= e(t('فصل')) ?></button>
              </form>
            </div>
            <?php endif; ?>

            <?php if ($isAi && !empty($c['settings']['models'])): $curM = $c['settings']['model'] ?? ai_default_model($c['settings']['models']); ?>
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="model">
                <label class="block"><span class="label"><?= e(t('الموديل')) ?></span>
                  <select name="model" class="input" dir="ltr" data-as <?= $locked ? 'disabled' : '' ?>>
                    <?php foreach ($c['settings']['models'] as $m): ?><option value="<?= e($m) ?>" <?= $m === $curM ? 'selected' : '' ?>><?= e($m) ?> · <?= e(ai_fmt_cost(ai_question_cost(ai_model_price($m)))) ?><?= $m === ai_default_model($c['settings']['models']) ? '  · ' . e(t('مقترح')) : '' ?></option><?php endforeach; ?>
                  </select></label>
                <?php $mp = ai_model_price($curM); ?>
                <div class="mt-2 grid grid-cols-3 gap-2 text-center">
                  <div class="rounded-xl bg-ink-50 border border-ink-200 px-2 py-2"><div class="text-xs text-ink-500"><?= e(t('المدخلات / مليون')) ?></div><div class="text-sm font-medium text-ink-900" dir="ltr"><?= $mp ? '$' . e(rtrim(rtrim(number_format($mp['in'], 3), '0'), '.')) : '-' ?></div></div>
                  <div class="rounded-xl bg-ink-50 border border-ink-200 px-2 py-2"><div class="text-xs text-ink-500"><?= e(t('المخرجات / مليون')) ?></div><div class="text-sm font-medium text-ink-900" dir="ltr"><?= $mp ? '$' . e(rtrim(rtrim(number_format($mp['out'], 3), '0'), '.')) : '-' ?></div></div>
                  <div class="rounded-xl bg-brand-50 border border-brand-200 px-2 py-2"><div class="text-xs text-brand-700"><?= e(t('السؤال الواحد')) ?></div><div class="text-sm font-semibold text-brand-700" dir="ltr">≈ <?= e(ai_fmt_cost(ai_question_cost($mp))) ?></div></div>
                </div>
                <p class="text-xs text-ink-400 mt-1.5"><?= e(t('مرتبة من الأرخص بالأسعار الرسمية. السؤال الواحد محسوب على 3000 توكن داخلة و800 خارجة.')) ?></p>
              </form>
            <?php endif; ?>

            <?php if ($key === 'openrouter'): $tier = $c['settings']['tier'] ?? 'cheap'; ?>
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="provider" value="openrouter"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="tier">
                <span class="label"><?= e(t('الموديلات المسموحة')) ?></span>
                <div class="grid gap-2 mt-2">
                  <?php foreach (['free' => [t('المجانية فقط'), t('بلا أي تكلفة، وقد تكون أبطأ أو مزدحمة أحيانًا.')], 'cheap' => [t('المجانية أولًا، ثم الرخيصة'), t('إن كانت المجانية مزدحمة استُخدم موديل رخيص (أقل من نصف سنت للسؤال).')], 'any' => [t('أي موديل'), t('يبدأ بالأرخص أيضًا، وقد ينتقل إلى موديلات أغلى إن فشل ما قبلها.')]] as $tk => [$tl, $td]): ?>
                    <label class="flex items-start gap-2 rounded-xl border border-ink-200 px-3 py-2 cursor-pointer transition hover:border-brand-300 <?= $tier === $tk ? 'bg-brand-50 border-brand-300' : '' ?>">
                      <input type="radio" name="tier" value="<?= $tk ?>" <?= $tier === $tk ? 'checked' : '' ?> data-as class="mt-1">
                      <span><span class="block text-sm text-ink-900"><?= e($tl) ?></span><span class="block text-xs text-ink-500"><?= e($td) ?></span></span>
                    </label>
                  <?php endforeach; ?>
                </div>
              </form>
              <?php $imL = []; try { $imL = function_exists('img_or_models') ? img_or_models($c) : []; usort($imL, function ($a, $b) { return ($a['usd'] ?? 99) <=> ($b['usd'] ?? 99); }); } catch (Throwable $e) {} $imCur = (string)setting('img_or_model_' . (int)ws('id'), ''); $imAuto = function_exists('img_or_model') && $imL ? img_or_model($c) : ''; ?>
              <form method="post" class="mt-4">
                <?= csrf_field() ?><input type="hidden" name="provider" value="openrouter"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="img_model">
                <span class="label"><?= e(t('موديل توليد الصور')) ?></span>
                <?php if ($imL): ?>
                <select name="img_model" class="input mt-2" data-as dir="ltr">
                  <option value=""><?= e(t('تلقائي')) ?><?= $imCur === '' && $imAuto !== '' ? ' - ' . e($imAuto) : '' ?></option>
                  <?php foreach ($imL as $im): ?><option value="<?= e($im['id']) ?>" <?= $imCur === $im['id'] ? 'selected' : '' ?>><?= e($im['name'] . (strpos((string)$im['id'], ':batch') !== false && stripos((string)$im['name'], 'batch') === false ? ' (batch)' : '') . (isset($im['usd']) && $im['usd'] !== null ? ' · ≈ $' . rtrim(rtrim(number_format($im['usd'], 3), '0'), '.') . ' ' . t('للصورة') : '') . ($im['img_in'] ? '' : ' · ' . t('بدون صور مرجعية'))) ?></option><?php endforeach; ?>
                </select>
                <p class="text-xs text-ink-500 mt-1"><?= e(t('يُستخدم في تصميم الصور واستوديو المحتوى والمصمم. لو OpenAI مربوط، يُستخدم OpenAI أولًا.')) ?></p>
                <?php else: ?><p class="text-xs text-amber-700 mt-2"><?= e(t('تعذّر جلب موديلات الصور من OpenRouter الآن.')) ?></p><?php endif; ?>
              </form>
              <?php $vL = []; try { $vL = function_exists('vid_or_models') ? vid_or_models($c) : []; usort($vL, function ($a, $b) { return ($a['usd_s'] ?? 99) <=> ($b['usd_s'] ?? 99); }); } catch (Throwable $e) {} $vCur = (string)setting('vid_or_model_' . (int)ws('id'), ''); $hasHf = (bool)connector('higgsfield'); ?>
              <form method="post" class="mt-4">
                <?= csrf_field() ?><input type="hidden" name="provider" value="openrouter"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="vid_model">
                <span class="label"><?= e(t('موديل توليد الفيديو')) ?></span>
                <?php if ($vL): ?>
                <select name="vid_model" class="input mt-2" data-as dir="ltr">
                  <option value=""><?= e($hasHf ? t('Higgsfield (الافتراضي)') : t('تلقائي')) ?></option>
                  <?php foreach ($vL as $vm): ?><option value="<?= e($vm['id']) ?>" <?= $vCur === $vm['id'] ? 'selected' : '' ?>><?= e($vm['name'] . ' (' . $vm['id'] . ')' . (isset($vm['usd_s']) && $vm['usd_s'] !== null ? ' · ≈ $' . rtrim(rtrim(number_format($vm['usd_s'], 3), '0'), '.') . t('/ثانية') . ' (' . t('8 ثوانٍ ≈ $%s', rtrim(rtrim(number_format($vm['usd_s'] * 8, 2), '0'), '.')) . ')' : '') . ($vm['durations'] ? ' · ' . min($vm['durations']) . '-' . max($vm['durations']) . 's' : '')) ?></option><?php endforeach; ?>
                </select>
                <?php $vSel = null; foreach ($vL as $vm) if ($vm['id'] === ($vCur !== '' ? $vCur : (function_exists('vid_or_model') ? vid_or_model($c) : ''))) $vSel = $vm; $vRes = (string)setting('vid_or_res_' . (int)ws('id'), ''); ?>
                <?php if ($vSel && !empty($vSel['res'])): ?>
                <label class="block mt-3"><span class="label"><?= e(t('جودة الفيديو')) ?> <span class="text-ink-400 font-normal" dir="ltr">(<?= e($vSel['id']) ?>)</span></span>
                  <select name="vid_res" class="input mt-1" data-as dir="ltr">
                    <option value=""><?= e(t('الافتراضية للموديل')) ?></option>
                    <?php foreach ($vSel['res'] as $rk => $rv): ?><option value="<?= e($rk) ?>" <?= $vRes === $rk ? 'selected' : '' ?>><?= e($rk . ($rv !== null ? ' · ≈ $' . rtrim(rtrim(number_format($rv, 3), '0'), '.') . t('/ثانية') . ' (' . t('8 ثوانٍ ≈ $%s', rtrim(rtrim(number_format($rv * 8, 2), '0'), '.')) . ')' : '')) ?></option><?php endforeach; ?>
                  </select></label>
                <?php endif; ?>
                <p class="text-xs text-ink-500 mt-1"><?= e(t('الأسعار تقريبية بدقة 720p من OpenRouter، والسعر النهائي يظهر في سجل الاستهلاك.')) ?> <?= e(t('الفيديو يُولَّد في الخلفية وقد يستغرق عدة دقائق، ثم يُحفظ في مكتبة الوسائط. تكلفته أعلى بكثير من الصور.')) ?></p>
                <?php else: ?><p class="text-xs text-amber-700 mt-2"><?= e(t('تعذّر جلب موديلات الفيديو من OpenRouter الآن.')) ?></p><?php endif; ?>
              </form>
            <?php endif; ?>

            <?php if ($key === 'microsoft' && !$locked): $shm = uc_mail_all(uc_shared_id((int)ws('id'))); ?>
              <section class="msh"><h4><?= e(t('بريد مشترك لكل أعضاء الشركة')) ?></h4>
                <p><?= e(t('يقرأ كل عضو في الشركة رسائل هذا البريد من صفحة «البريد»، ويرسل منه الرسائل وطلبات التسعير. لا تربط هنا بريدًا شخصيًا.')) ?></p>
                <?php if ($shm): ?><ul><?php foreach ($shm as $sm): ?><li><span><bdi dir="ltr"><?= e((string)$sm['email']) ?></bdi><?php if (!empty($sm['via'])): ?><small><?= e(t('يُفتح بحساب %s', (string)$sm['via'])) ?></small><?php endif; ?></span>
                  <form method="post" data-no-ajax data-confirm="<?= e(t('إلغاء إتاحة %s؟ لن يراه أعضاء الشركة بعد الآن، ولا يُحذف شيء من البريد نفسه.', (string)$sm['email'])) ?>"><?= csrf_field() ?><input type="hidden" name="provider" value="microsoft"><input type="hidden" name="action" value="ms_unshare"><input type="hidden" name="email" value="<?= e((string)$sm['email']) ?>"><button class="btn cnd-b text-red-600 hover:bg-red-50"><?= e(t('إزالة')) ?></button></form></li><?php endforeach; ?></ul><?php endif; ?>
                <form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="provider" value="microsoft"><input type="hidden" name="action" value="ms_share"><button class="btn-primary !text-sm"<?= empty($c['settings']['disabled']) ? '' : ' disabled' ?>><?= e($shm ? t('إضافة بريد آخر') : t('إضافة بريد مشترك')) ?></button></form>
                <small><?= e(t('ستنتقل إلى Microsoft: سجّل الدخول بالبريد الذي تريد مشاركته، وليس ببريدك.')) ?></small>
                <details class="msh-via"><summary><?= e(t('البريد بلا كلمة مرور (Shared mailbox)؟')) ?></summary>
                  <p><?= e(t('اكتب عنوانه، ثم سجّل الدخول بحسابك في Microsoft. يجب أن يملك حسابك صلاحيتي Read and manage وSend as على هذا الصندوق، ويمنحهما مسؤول Microsoft 365 من Shared mailboxes.')) ?></p>
                  <form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="provider" value="microsoft"><input type="hidden" name="action" value="ms_share"><label class="block"><span class="label"><?= e(t('عنوان البريد المشترك')) ?></span><input class="input" type="email" name="via" dir="ltr" required autocomplete="off" placeholder="info@company.com"></label><button class="btn-ghost"<?= empty($c['settings']['disabled']) ? '' : ' disabled' ?>><?= e(t('المتابعة إلى Microsoft')) ?></button></form>
                </details>
              </section>
            <?php endif; ?>
            <?php if ($d['profiles']): ?>
              <form method="post">
                <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="profile">
                <label class="block"><span class="label"><?= e(t('ملف النشر')) ?></span>
                  <select name="profile_id" class="input" data-as>
                    <option value=""><?= e(t('كل ملفات النشر')) ?></option>
                    <?php foreach ($d['profiles'] as $p): ?>
                      <option value="<?= e($p['_id']) ?>" <?= ($c['settings']['profile_id'] ?? '') === $p['_id'] ? 'selected' : '' ?>><?= e($p['name']) ?><?= !empty($p['accountCount']) ? ' (' . (int)$p['accountCount'] . ')' : '' ?></option>
                    <?php endforeach; ?>
                  </select></label>
              </form>
            <?php endif; ?>

            <?php if ($locked): ?><p class="text-xs text-ink-500"><?= e(t('هذا الاتصال يعدّله مالك الشركة فقط.')) ?></p><?php else: ?>
            <details class="group/d">
              <summary class="text-sm link cursor-pointer inline-flex items-center gap-1"><svg class="w-3.5 h-3.5 transition group-open/d:rotate-90 rtl:rotate-180 rtl:group-open/d:rotate-90" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6"/></svg><?= e(t('تعديل الاسم أو المفتاح')) ?></summary>
              <form method="post" class="mt-3 space-y-3" autocomplete="off" data-no-ajax data-cn-save>
                <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="cid" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="save">
                <label class="block"><span class="label"><?= e(t('اسم الاتصال')) ?></span>
                  <input name="label" class="input" value="<?= e($c['label']) ?>" maxlength="120"></label>
                <?php foreach ($def['fields'] as $f): ?>
                  <label class="block" data-fld="<?= e($f['key']) ?>"<?= $fattr($f) ?>><span class="label"><bdi><?= e($f['label']) ?></bdi></span><?= connector_field($f, $c, false) ?></label>
                <?php endforeach; ?>
                <div class="cnd-msg" data-msg role="alert" hidden></div>
                <button class="btn-primary"><?= e(t('اختبار وحفظ')) ?></button>
              </form>
            </details>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

        <?php if ($locked && !$conns): ?>
          <div class="rounded-2xl border border-dashed border-ink-300 p-5 text-sm text-ink-500"><?= e(t('هذا الاتصال يعدّله مالك الشركة فقط.')) ?></div>
        <?php elseif (!$locked && (empty($def['single']) || !$conns)): ?>
          <?php $req = array_filter($def['fields'], function ($f) { return empty($f['optional']) || !empty($f['only']); }); $opt = array_filter($def['fields'], function ($f) { return !empty($f['optional']); }); $gds = isset($def['guide']['title']) ? [$def['guide']] : ($def['guide'] ?? []); $fid = 'cnf-' . $key; ?>
          <?php if ($conns): ?><details class="cnd-add"><summary><?= ui_icon('plus', 'w-4 h-4') ?><?= e(t('ربط حساب آخر')) ?></summary><?php endif; ?>
          <form method="post" id="<?= e($fid) ?>" autocomplete="off" data-no-ajax data-cn-save class="cnd-form" novalidate>
            <?= csrf_field() ?><input type="hidden" name="provider" value="<?= e($key) ?>"><input type="hidden" name="action" value="save">
            <?php if ($conns && !empty($def['pool_note'])): ?><p class="cnd-note"><?= e($def['pool_note']) ?></p><?php endif; ?>
            <ol class="cnd-steps">
              <li><b><?= e($def['step1'] ?? ($def['docs'] ? t('احصل على المفتاح') : t('جهّز بيانات الربط'))) ?></b><p><?= e($def['help']) ?></p>
                <?php if ($def['docs']): ?><a class="btn-ghost" href="<?= e($def['docs']) ?>" target="_blank" rel="noopener"><?= e($def['open_label'] ?? t('فتح صفحة %s', $def['name'])) ?> <span aria-hidden="true">↗</span></a><?php endif; ?>
                <?php if (!empty($def['steps_open'])): ?><ul class="cnd-sub"><?php foreach ($def['steps_open'] as [$sh, $sb]): ?><li><b><?= e($sh) ?></b><div><?= $sb ?></div></li><?php endforeach; ?></ul><?php endif; ?>
                <?php foreach ($gds as $gd): ?><details class="cn-guide"<?= !empty($gd['open']) ? ' open' : '' ?>><summary><?= e($gd['title']) ?></summary><ol><?php foreach ($gd['steps'] as $st): ?><li><?= $st ?></li><?php endforeach; ?></ol></details><?php endforeach; ?></li>
              <li><b><?= e(count($req) > 1 ? t('أدخل البيانات') : t('الصق المفتاح هنا')) ?></b>
                <?php if ($key === 'smtp'): ?><div class="cnd-ps" role="group" aria-label="<?= e(t('مزوّد البريد')) ?>"><?php foreach ([['Gmail', 'smtp.gmail.com', 465, 'ssl'], ['Microsoft 365', 'smtp.office365.com', 587, 'tls'], ['Zoho', 'smtp.zoho.com', 465, 'ssl'], [t('استضافة أخرى'), '', 465, 'ssl']] as [$pl, $ph, $pp, $ps]): ?><button type="button" aria-pressed="false" data-ps="<?= e(json_encode(['host' => $ph, 'port' => $pp, 'secure' => $ps])) ?>"><?= e($pl) ?></button><?php endforeach; ?></div><?php endif; ?>
                <?php $fn = 0; foreach ($req as $f): $fn++; echo $f['pic'] ?? ''; ?><label class="block" data-fld="<?= e($f['key']) ?>"<?= $fattr($f) ?>><span class="label"><?php if (!empty($def['steps_open'])): ?><i class="cnd-n"><?= $fn ?></i><?php endif; ?><bdi><?= e($f['label']) ?></bdi></span><?= connector_field($f, null, true) ?></label><?php endforeach; ?>
                <div class="cnd-hint" data-hint role="status" hidden></div>
                <details class="cnd-opt"><summary><?= e(t('خيارات إضافية')) ?></summary>
                  <label class="block"><span class="label"><?= e(t('اسم الاتصال')) ?></span><input name="label" class="input" maxlength="120" placeholder="<?= e(t('مثال: الحساب الرئيسي')) ?>"></label>
                  <?php foreach ($opt as $f): if (!empty($f['only'])) continue; ?><label class="block" data-fld="<?= e($f['key']) ?>"<?= $fattr($f) ?>><span class="label"><?= e($f['label']) ?></span><?= connector_field($f, null, true) ?></label><?php endforeach; ?></details></li>
              <li><b><?= e(t('اختبر واربط')) ?></b><p><?= e(t('نجرّب الاتصال أولًا، ولا يُحفظ شيء إن لم ينجح.')) ?></p>
                <div class="cnd-msg" data-msg role="alert" hidden></div>
                <button class="btn-primary"><?= e(t('اختبار وربط')) ?></button>
                <small class="cnd-safe"><?= ui_icon('lock', 'w-3.5 h-3.5') ?><?= e(t('تُحفظ المفاتيح مشفّرة ولا تظهر لأحد بعد الحفظ.')) ?></small></li>
            </ol>
          </form>
          <?php if ($conns): ?></details><?php endif; ?>
        <?php endif; ?>
        <?php if ($conns && !$locked): $lq = db()->prepare("SELECT a.action, a.details, a.created_at, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND a.action IN ('connector.save','connector.fail','connector.toggle','connector.delete','connector.primary','connector.model','connector.tier','connector.profile') AND a.details LIKE ? ORDER BY a.id DESC LIMIT 5"); $lq->execute([(int)ws('id'), $key . '%']); $lg = $lq->fetchAll(); $ln = ['save' => t('حُفظ الاتصال'), 'fail' => t('فشل الفحص'), 'toggle' => t('تشغيل أو إيقاف'), 'delete' => t('فصل'), 'primary' => t('تعيين المزود الأساسي'), 'model' => t('تغيير الموديل'), 'tier' => t('تغيير الموديلات المسموحة'), 'profile' => t('تغيير ملف النشر')]; if ($lg): ?>
        <details class="cnd-log"><summary><?= e(t('آخر التغييرات والأعطال')) ?></summary><ul><?php foreach ($lg as $x): $ac = substr((string)$x['action'], 10); ?><li class="<?= $ac === 'fail' ? 'bad' : '' ?>"><b><?= e($ln[$ac] ?? $ac) ?></b><span><?= e((string)$x['name']) ?><?= $x['name'] ? ' · ' : '' ?><bdi dir="ltr"><?= e(connector_when((string)$x['created_at'])) ?></bdi></span><?php if ($ac === 'fail'): ?><small><bdi><?= e(mb_substr((string)$x['details'], (int)mb_strpos((string)$x['details'], ': ') + 2)) ?></bdi></small><?php endif; ?></li><?php endforeach; ?></ul></details>
        <?php endif; endif; ?>
      </div>
      <?php if ($def['docs'] && $conns): ?>
      <div class="p-4 border-t border-ink-200 text-sm"><a href="<?= e($def['docs']) ?>" target="_blank" rel="noopener" class="link inline-flex items-center gap-1.5"><?= e(t('إدارة المفاتيح لدى %s', $def['name'])) ?><svg class="w-3.5 h-3.5 rtl:-scale-x-100" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M14 4h6v6M20 4l-9 9M19 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V6a1 1 0 011-1h5"/></svg></a></div>
      <?php endif; ?>
    <?php
}

$cats = ['social' => t('السوشيال ميديا'), 'ai' => t('الذكاء الاصطناعي'), 'creative' => t('التصميم والصور'), 'phone' => t('التليفون والـ SMS'), 'email' => t('الإيميل'), 'sales' => t('المبيعات والعملاء')];

render(t('التكاملات'), 'connectors', function () use ($registry, $details, $cats) {
    $all = [];
    foreach ($registry as $key => $def) $all[$key] = connections($key, null, true);
    $primaryId = 0;
    foreach (ai_provider_keys() as $p) foreach ($all[$p] ?? [] as $c) if (!empty($c['settings']['primary'])) $primaryId = (int)$c['id'];
    ?>
    <div id="intg" class="space-y-6">
      <!-- الترويسة والمؤشرات -->
      <?php $stOf = []; $stErr = []; $stN = ['ok' => 0, 'err' => 0, 'paused' => 0, 'off' => 0];
        foreach ($all as $k0 => $cs) { $act0 = array_filter((array)$cs, function ($c) { return empty($c['settings']['disabled']); }); $e0 = '';
            foreach ($act0 as $c) { $m0 = (string)(($details[(int)$c['id']]['error'] ?? '') ?: ($c['settings']['last_error'] ?? '')); if ($m0 !== '') { $e0 = t_stored($m0, t('فشل آخر فحص. افحص الاتصال مرة أخرى لترى السبب.')); break; } }
            $stOf[$k0] = !$cs ? 'off' : (!$act0 ? 'paused' : ($e0 !== '' ? 'err' : 'ok')); $stErr[$k0] = $e0; $stN[$stOf[$k0]]++; }
        $rank = ['ok' => 1, 'err' => 0, 'paused' => 2, 'off' => 3]; $ordK = array_keys($registry); $pos = array_flip($ordK);
        usort($ordK, function ($a, $b) use ($stOf, $rank, $pos) { return ($rank[$stOf[$a]] <=> $rank[$stOf[$b]]) ?: ($pos[$a] <=> $pos[$b]); });
        $registryS = []; foreach ($ordK as $k0) $registryS[$k0] = $registry[$k0];
        $nice = 'connector_when';
        ?>
      <?php $waC = wa_agent_cfg(); $waLinks = wa_agent_links_ws((int)ws('id')); $waCode = ''; $waLeft = 0; $wc0 = $_SESSION['wa_agent_code'] ?? null; // يبقى ظاهرًا حتى يُستخدم أو تنتهي مدته
        if (is_array($wc0) && (int)($wc0['w'] ?? 0) === (int)ws('id')) { $wq = db()->prepare('SELECT TIMESTAMPDIFF(MINUTE, NOW(), expires_at) FROM wa_agent_codes WHERE code = ? AND workspace_id = ? AND expires_at > NOW()'); $wq->execute([(string)$wc0['c'], (int)ws('id')]); $wl = $wq->fetchColumn(); if ($wl !== false) { $waCode = (string)$wc0['c']; $waLeft = max(1, (int)$wl); } else unset($_SESSION['wa_agent_code']); }
        $waDef = ['name' => t('ungiz.com على واتساب'), 'ic' => 'whatsapp', 'color' => '#25D366', 'logo' => 'W', 'category' => 'social', 'description' => t('اسأل وكيل ungiz.com عن أرقامك وأنشئ المنشورات وتابع العملاء، بالنص أو بالصوت.')];
        $stOf['wa-agent'] = $waLinks ? 'ok' : 'off'; $stN[$stOf['wa-agent']]++; $cards = ['wa-agent' => $waDef] + $registryS; $nl = count($waLinks);
        $stL = ['ok' => t('متصل'), 'err' => t('يحتاج مراجعة'), 'paused' => t('متوقف يدويًّا'), 'off' => t('غير متصل')];
        $social = 'facebook فيسبوك instagram انستجرام tiktok تيك توك youtube يوتيوب linkedin لينكدان twitter x تويتر snapchat سناب سوشيال social'; $mailW = 'email e-mail mail ايميل بريد الكتروني'; $aiW = 'ai ذكاء اصطناعي chatgpt gpt claude كلود gemini جيميناي';
        $kw = ['zernio' => $social, 'wa-agent' => 'whatsapp واتساب واتس', 'smtp' => $mailW . ' gmail جيميل outlook اوتلوك', 'microsoft' => $mailW . ' outlook اوتلوك office اوفيس teams تيمز calendar', 'openrouter' => $aiW, 'openai' => $aiW, 'anthropic' => $aiW, 'gemini' => $aiW . ' google جوجل', 'apollo' => 'leads عملاء ارقام شركات', 'sms_gate' => 'sms رسائل نصية اندرويد android'];
        $q = function ($d, $k = '') use ($cats, $kw) { return e(mb_strtolower(($kw[$k] ?? '') . ' ' . $d['name'] . ' ' . $d['description'] . ' ' . ($cats[$d['category'] ?? ''] ?? '') . ' ' . implode(' ', $d['uses'] ?? []))); };
        $isAiK = ai_provider_keys(); $aiOn = (bool)array_filter($isAiK, function ($k) use ($stOf) { return ($stOf[$k] ?? '') === 'ok'; });
        $base = [['zernio', t('حسابات التواصل'), t('للنشر والرد على الرسائل'), ($stOf['zernio'] ?? '') === 'ok'], ['openrouter', t('الذكاء الاصطناعي'), t('للكتابة والردود والتحليل'), $aiOn], ['apollo', t('بيانات العملاء'), t('للبحث عن الشركات وأرقامها'), ($stOf['apollo'] ?? '') === 'ok'], ['wa-agent', t('واتساب'), t('لتدير عملك من هاتفك'), (bool)$waLinks]];
        $bn = count(array_filter($base, function ($x) { return $x[3]; })); $errs = array_filter($cards, function ($k) use ($stOf) { return $stOf[$k] === 'err'; }, ARRAY_FILTER_USE_KEY); ?>
      <div class="ui-head">
        <p><?= e(t('اربط خدماتك بالمنصة من مكان واحد. المفاتيح تُخزَّن مشفّرة، ويُختبر كل اتصال تلقائيًا.')) ?></p>
        <?php pa_start(); ?><a href="<?= e(url('assistant', ['tab' => 'models'])) ?>" class="btn-ghost"><?= ai_icon('spark', 'w-4 h-4') ?> <?= e(t('إعدادات الذكاء الاصطناعي')) ?></a><?php pa_end(); ?>
      </div>

      <div id="cnx-top" class="space-y-6"><?php foreach ($errs as $k => $d): ?>
      <div class="cnx-err" role="alert"><?= connector_logo($d, 'w-9 h-9 text-xs') ?><div><b><?= e(t('%s يحتاج مراجعة', $d['name'])) ?></b><span><bdi><?= e(mb_strimwidth($stErr[$k], 0, 160, '…')) ?></bdi></span></div><button type="button" class="btn-ghost" data-open="<?= e($k) ?>"><?= e(t('إصلاح')) ?></button></div>
      <?php endforeach; ?>

      <?php if ($bn < count($base)): ?>
      <section class="cnx-base" aria-labelledby="cnx-bh">
        <header><div><h2 id="cnx-bh"><?= e(t('أكمل الأساسيات')) ?></h2><p><?= e(t('أربع خدمات تشغّل معظم مزايا المنصة.')) ?></p></div><span><?= e(t('%s من %s', $bn, count($base))) ?></span></header>
        <div class="cnx-bar" role="progressbar" aria-valuemin="0" aria-valuemax="<?= count($base) ?>" aria-valuenow="<?= $bn ?>" aria-labelledby="cnx-bh"><i style="width:<?= round($bn / count($base) * 100) ?>%"></i></div>
        <div class="cnx-steps"><?php foreach ($base as [$k, $l, $w, $done]): ?><button type="button" data-open="<?= e($k) ?>" class="<?= $done ? 'done' : '' ?>"><i><?= $done ? ui_icon('check', 'w-3.5 h-3.5') : ui_icon('plus', 'w-3.5 h-3.5') ?></i><span><b><?= e($l) ?></b><small><?= e($done ? t('مربوط') : $w) ?></small></span></button><?php endforeach; ?></div>
      </section>
      <?php endif; ?></div>

      <div class="cnx" data-pane="services">
        <nav class="cnx-side" aria-label="<?= e(t('تصنيفات الخدمات')) ?>"><b><?= e(t('التصنيفات')) ?></b><div id="intg-cats">
          <button type="button" class="on" aria-pressed="true" data-cat=""><?= e(t('كل الخدمات')) ?><span><?= count($cards) ?></span></button>
          <?php foreach ($cats as $ck => $cl): $n = count(array_filter($cards, function ($d) use ($ck) { return ($d['category'] ?? '') === $ck; })); if (!$n) continue; ?>
            <button type="button" aria-pressed="false" data-cat="<?= e($ck) ?>"><?= e($cl) ?><span><?= $n ?></span></button>
          <?php endforeach; ?></div></nav>
        <div class="cnx-main">
          <div class="cnx-tools">
            <div class="cnx-q"><?= ui_icon('search', 'w-4 h-4') ?><input id="intg-q" type="search" aria-label="<?= e(t('ابحث عن خدمة...')) ?>" class="input" placeholder="<?= e(t('ابحث باسم الخدمة أو بما تريد فعله…')) ?>"></div>
            <div class="cnx-seg" id="cnx-seg" role="group" aria-label="<?= e(t('تصفية حسب الحالة')) ?>">
              <button type="button" class="on" aria-pressed="true" data-kst=""><?= e(t('الكل')) ?></button>
              <?php foreach (['ok' => t('تعمل'), 'err' => t('تحتاج انتباهًا'), 'paused' => t('متوقفة'), 'off' => t('غير مربوطة')] as $k => $l): ?><button type="button" aria-pressed="false" data-kst="<?= $k ?>" class="k-<?= $k ?>"<?= !$stN[$k] && $k !== 'ok' && $k !== 'off' ? ' hidden' : '' ?>><?= e($l) ?><b><?= $stN[$k] ?></b></button><?php endforeach; ?>
            </div>
          </div>
          <div id="intg-grid">
            <?php $on = array_filter($cards, function ($k) use ($stOf) { return $stOf[$k] !== 'off'; }, ARRAY_FILTER_USE_KEY); if ($on): ?>
            <section class="cnx-sec"><h2><?= e(t('خدماتك المربوطة')) ?></h2><div class="cnx-rows">
              <?php foreach ($on as $k => $d): $cs = $all[$k] ?? []; $act = array_values(array_filter($cs, function ($c) { return empty($c['settings']['disabled']); })); $isPrimary = $primaryId && in_array($primaryId, array_map(function ($c) { return (int)$c['id']; }, $act), true);
                $chk = max(array_merge([''], array_map(function ($c) { return (string)($c['checked_at'] ?? ''); }, $act))); $lbs = array_filter(array_map(function ($c) { return trim((string)$c['label']); }, $cs), function ($x) use ($k, $d) { return $x !== '' && !in_array(mb_strtolower($x), [mb_strtolower($k), mb_strtolower($d['name'])], true); });
                $lbs = array_filter($lbs, function ($x) { return mb_strlen($x) > 2; }); // تسمية من حرف أو حرفين لا تُفهم: نعرض وصف الخدمة
                $sub = $k === 'wa-agent' ? ($nl === 1 ? t('رقم واحد مربوط') : ($nl === 2 ? t('رقمان مربوطان') : t('%s أرقام مربوطة', $nl))) : ($stOf[$k] === 'err' ? $stErr[$k] : ($lbs ? implode('، ', array_slice($lbs, 0, 3)) . (count($lbs) > 3 ? ' +' . (count($lbs) - 3) : '') : ($k === 'zernio' && $act && isset($details[(int)$act[0]['id']]['accounts']) ? conn_acc_n((int)$details[(int)$act[0]['id']]['accounts']) : (string)($act[0]['info'] ?? '')))); ?>
              <button type="button" data-open="<?= e($k) ?>" aria-haspopup="dialog" data-cat="<?= e($d['category'] ?? '') ?>" data-st="<?= $stOf[$k] ?>" data-q="<?= $q($d, $k) ?>" class="intg-card cnx-row">
                <?= connector_logo($d, 'w-11 h-11 text-base') ?>
                <span class="cnx-t"><b><?= e($d['name']) ?><?php if ($isPrimary): ?><i title="<?= e(t('المزود الأساسي للمساعد')) ?>"><?= e(t('أساسي')) ?></i><?php endif; ?><?php if (count($cs) > 1): ?><i><?= e(t('%s اتصالات', count($cs))) ?></i><?php endif; ?></b><small><bdi><?= e(mb_strimwidth($sub !== '' ? $sub : $d['description'], 0, 110, '…')) ?></bdi></small></span>
                <span class="cnx-s <?= $stOf[$k] ?>" data-cs><?= e($stL[$stOf[$k]]) ?></span>
                <span class="cnx-at"><?= $chk !== '' ? e(t('آخر فحص: %s', $nice($chk))) : '' ?></span>
                <span class="intg-go"><?= e(t('إدارة')) ?></span>
              </button>
              <?php endforeach; ?></div></section>
            <?php endif; ?>
            <?php $off = array_filter($cards, function ($k) use ($stOf) { return $stOf[$k] === 'off'; }, ARRAY_FILTER_USE_KEY); if ($off): $co = array_flip(array_keys($cats)); uasort($off, function ($a, $b) use ($co) { return ($co[$a['category'] ?? ''] ?? 99) <=> ($co[$b['category'] ?? ''] ?? 99); }); ?>
            <section class="cnx-sec"><h2><?= e(t('خدمات يمكنك ربطها')) ?></h2><div class="cnx-grid">
              <?php foreach ($off as $k => $d): ?>
              <button type="button" data-open="<?= e($k) ?>" aria-haspopup="dialog" data-cat="<?= e($d['category'] ?? '') ?>" data-st="off" data-q="<?= $q($d, $k) ?>" class="intg-card cnx-card">
                <span class="cnx-ch"><?= connector_logo($d, 'w-11 h-11 text-base') ?><span><b><?= e($d['name']) ?></b><i><?= e($cats[$d['category'] ?? ''] ?? '') ?></i></span></span>
                <small><?= e($d['description']) ?></small>
                <span class="intg-go"><?= e(t('ربط')) ?></span>
              </button>
              <?php endforeach; ?></div></section>
            <?php endif; ?>
          </div>
          <div id="intg-empty" class="hidden" role="status"><?= ui_empty(t('لا توجد خدمات مطابقة.'), t('غيّر كلمة البحث أو أزل التصفية.'), 'search', '<button type="button" class="btn-ghost" data-clear>' . e(t('عرض كل الخدمات')) . '</button>') ?></div>
        </div>
      </div>

    </div>

    <!-- اللوحة الجانبية -->
    <div id="intg-overlay" class="fixed inset-0 z-[55] bg-ink-900/40 backdrop-blur-[2px] opacity-0 pointer-events-none transition-opacity duration-200"></div>
    <aside id="drawer-wa-agent" data-drawer="wa-agent" role="dialog" aria-modal="true" aria-labelledby="dh-wa-agent" tabindex="-1" inert
      class="intg-drawer fixed top-0 bottom-0 end-0 z-[60] w-full max-w-lg bg-white border-s border-ink-200 flex flex-col translate-x-full rtl:-translate-x-full transition-transform duration-300 ease-out">
      <div class="p-5 border-b border-ink-200 flex items-start gap-3.5"><?= connector_logo($waDef) ?><div class="flex-1 min-w-0"><h3 id="dh-wa-agent" class="font-semibold text-lg text-ink-900"><?= e($waDef['name']) ?></h3><p class="text-sm text-ink-500"><?= e($waDef['description']) ?></p></div>
        <button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="flex-1 overflow-y-auto p-5 space-y-4 wag-dr">
        <?php if (!wa_agent_ready()): ?>
          <p class="wag-note"><?= e(t('لم يُضبط رقم واتساب الدعم بعد في إعدادات المنصة.')) ?></p>
        <?php elseif ($waCode !== ''): ?>
          <div class="wag-code">
            <div><span class="label"><?= e(t('أرسل هذا الكود إلى رقمنا على واتساب')) ?></span>
              <div class="wag-big" dir="ltr"><?= e($waCode) ?></div>
              <span class="text-xs text-ink-500"><?= e(t('صالح لمرة واحدة، ويتبقى %s دقيقة.', $waLeft)) ?> · <span dir="ltr">+<?= e($waC['number']) ?></span></span></div>
            <a class="btn-primary" target="_blank" rel="noopener" href="https://wa.me/<?= e($waC['number']) ?>?text=<?= rawurlencode($waCode) ?>"><?= e(t('افتح واتساب وأرسل الكود')) ?></a>
          </div>
          <form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="wa_code"><input type="hidden" name="scopes" value="read"><details class="cnd-opt"><summary><?= e(t('تريد رمزًا آخر؟')) ?></summary><label class="block"><span class="label"><?= e(t('صلاحية الرقم')) ?></span><select name="scopes" class="input"><option value="read"><?= e(t('قراءة فقط')) ?></option><option value="write" selected><?= e(t('قراءة وتعديل')) ?></option><option value="publish"><?= e(t('قراءة وتعديل ونشر')) ?></option></select></label><p class="wag-tip"><?= e(t('الرمز الجديد يلغي الحالي.')) ?></p><button class="btn-ghost"><?= e(t('رمز جديد')) ?></button></details></form>
        <?php else: ?>
          <form method="post" class="wag-form" data-no-ajax>
            <?= csrf_field() ?><input type="hidden" name="action" value="wa_code">
            <span class="label"><?= e(t('صلاحية الرقم الجديد: ما الذي يستطيع الوكيل فعله؟')) ?></span>
            <div class="wag-sc">
              <label><input type="radio" name="scopes" value="read"><b><?= e(t('قراءة فقط')) ?></b><small><?= e(t('يجيب عن الأسئلة والأرقام')) ?></small></label>
              <label><input type="radio" name="scopes" value="write" checked><b><?= e(t('قراءة وتعديل')) ?></b><small><?= e(t('ينشئ مسودات ومهام وعملاء')) ?></small></label>
              <label><input type="radio" name="scopes" value="publish"><b><?= e(t('قراءة وتعديل ونشر')) ?></b><small><?= e(t('ينشر ويجدول المنشورات')) ?></small></label>
            </div>
            <button class="btn-primary"><?= e(t('ربط رقم واتساب')) ?></button><?php if ($waLinks): ?><span class="text-xs text-ink-500"><?= e(t('لا يغيّر هذا صلاحيات الأرقام المربوطة.')) ?></span><?php endif; ?>
          </form>
        <?php endif; ?>
        <?php if ($waLinks): ?>
          <div class="wag-list">
            <?php foreach ($waLinks as $l): ?>
              <form method="post" class="wag-row"><?= csrf_field() ?><input type="hidden" name="action" value="wa_unlink"><input type="hidden" name="link" value="<?= (int)$l['id'] ?>">
                <span dir="ltr" class="font-semibold">+<?= e($l['phone']) ?></span>
                <span class="text-xs text-ink-500"><?= e(['read' => t('قراءة فقط'), 'write' => t('قراءة وتعديل'), 'publish' => t('قراءة وتعديل ونشر')][(string)($l['scopes'] ?? '')] ?? (string)($l['scopes'] ?? '')) ?> · <span dir="ltr"><?= e($nice($l['created_at'] ?? '')) ?></span></span>
                <button class="wag-x" data-confirm="<?= e(t('فصل هذا الرقم؟ لن يستطيع مراسلة وكيل ungiz.com عن شركتك.')) ?>" data-confirm-danger data-confirm-ok="<?= e(t('فصل')) ?>"><?= e(t('فصل')) ?></button>
              </form>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
        <p class="wag-tip"><?= e(t('من المحادثة نفسها: «شركاتي» لعرض الشركات المربوطة، و«شركة 2» للتبديل، و«إلغاء الربط» لفصل الشركة الحالية.')) ?></p>
      </div>
    </aside>
    <?php foreach ($registry as $key => $def): ?>
    <aside id="drawer-<?= e($key) ?>" data-drawer="<?= e($key) ?>" role="dialog" aria-modal="true" aria-labelledby="dh-<?= e($key) ?>" tabindex="-1" inert
      class="intg-drawer fixed top-0 bottom-0 end-0 z-[60] w-full max-w-lg bg-white border-s border-ink-200 flex flex-col translate-x-full rtl:-translate-x-full transition-transform duration-300 ease-out">
      <div class="p-5 border-b border-ink-200 flex items-start gap-3.5">
        <?= connector_logo($def) ?>
        <div class="flex-1 min-w-0">
          <div class="cnd-hd"><h3 id="dh-<?= e($key) ?>" class="font-semibold text-lg text-ink-900"><?= e($def['name']) ?></h3><span class="cnx-s <?= $stOf[$key] ?>" data-hs><?= e($stL[$stOf[$key]]) ?></span></div>
          <p class="text-sm text-ink-500"><?= e($def['description']) ?></p>
        </div>
        <button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button>
      </div>
      <div class="cnd-body" data-body><div class="cnd-sk" role="status" aria-label="<?= e(t('جارٍ التحميل…')) ?>"><i></i><i></i><i></i></div></div>
    </aside>
    <?php endforeach; ?>

    <?php $due = []; foreach ($registry as $key => $def) if (empty($def['owner_only']) || is_ws_owner()) foreach ($all[$key] as $c) if (empty($c['settings']['disabled']) && (empty($c['checked_at']) || time() - (int)strtotime((string)$c['checked_at']) > 1800)) $due[] = [$key, (int)$c['id'], (string)($c['settings']['last_error'] ?? '') === '']; ?>
    <script>window.CNX = <?= json_encode(['u' => url('connectors'), 'du' => url('connectors', ['ajax' => 'drawer', 'k' => '']), 'due' => $due, 'names' => array_map(function ($d) { return $d['name']; }, $registry), 'uses' => array_map(function ($d) { return $d['uses'] ?? []; }, $registry), 'con' => t('متصل'), 'req' => t('هذه الخانة مطلوبة.'), 'ing' => t('جارٍ اختبار الاتصال…'), 'bad' => t('لم يكتمل الربط'), 'net' => t('تعذّر الاتصال بالخادم. أعد المحاولة.'), 'ok' => t('تم ربط %s'), 'saved' => t('حُفظ الاتصال.'), 'now' => t('يعمل الآن:'), 'done' => t('تم'), 'guid' => t('الرقم غير مكتمل. انسخه كاملًا: 36 حرفًا بينها شرطات.'), 'same' => t('الرقمان متطابقان. كل خانة لها رقم مختلف.'), 'okv' => t('الشكل صحيح'), 'copied' => t('نُسخ'), 'other' => t('هذا يبدو مفتاح %s.'), 'go' => t('افتح %s'), 'fail' => t('الاختبار فشل: %s'), 'works' => t('يعمل'), 'saving' => t('جارٍ الحفظ…'), 'svd' => t('حُفظ'), 'at' => t('آخر فحص: %s'), 'lose' => t('كتبت بيانات لم تُحفظ. هل تغلق النافذة وتتجاهلها؟'), 'loseOk' => t('إغلاق دون حفظ'), 'retry' => t('إعادة المحاولة'), 'find' => t('ابحث في الموديلات…'), 'nof' => t('لا نتائج')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;</script>
    <script src="assets/connectors.js?v=<?= asset_v('assets/connectors.js') ?>"></script>
    <?php
});
