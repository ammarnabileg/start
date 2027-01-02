<?php
/** المنافسات: اللي بيطابق مجال الشركة من اعتماد وغيره — شريط فلاتر جانبي + كروت */
$wid = (int)ws('id');
$mgr = is_ws_owner() || can('tenders.manage');
$J = function ($a, int $code = 200) { http_response_code($code); header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };

if (($_GET['ajax'] ?? '') === 'rest') { // دفعة من القائمة باسم بصمة محتواها: ما لم يتغير يأتي من ذاكرة المتصفح بلا تنزيل
    $k = (string)($_GET['k'] ?? ''); if (!preg_match('/^[a-f0-9]{24}$/', $k)) $J(['ok' => false], 400);
    $f = sys_get_temp_dir() . '/aipush_tnd/' . (int)(current_user()['id'] ?? 0) . '_' . $wid . '_' . $k . '.json';
    if (!is_file($f)) $J(['ok' => false, 'gone' => true]);
    header_remove('Pragma'); header_remove('Expires'); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: private, max-age=86400, immutable'); readfile($f); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? '');
    if ($a === 'detail') { session_write_close(); @set_time_limit(60);
        try { $v = tnd_view((int)($_POST['id'] ?? 0)); if ($v && !empty($v['bids']) && function_exists('taws_of_tender')) try { $v['aws'] = taws_of_tender((int)$_POST['id']); } catch (Throwable $e) {} if (lang() === 'en' && $v) $J(['ok' => true] + tnl_view((int)$_POST['id'], $v, !empty($_POST['tr']))); $J(['ok' => (bool)$v, 'd' => $v]); } catch (Throwable $e) { error_log('tender detail: ' . $e->getMessage()); $J(['ok' => false], 502); } }
    if ($a === 'ss') { // عمليات البحث المحفوظة: لصاحبها وحده
        $op = in_str($_POST, 'op', 5); $er = ''; $nm = mb_substr(trim((string)preg_replace('/\s+/u', ' ', in_str($_POST, 'name', 200))), 0, 60); $sid = in_str($_POST, 'sid', 12);
        $l = setting_json_edit(tnd_ss_key(), function (array $v) use ($op, $nm, $sid, &$er) {
            if ($op === 'del') return array_values(array_filter($v, fn($x) => ($x['i'] ?? '') !== $sid));
            if ($op !== 'add') { $er = t('طلب غير صحيح.'); return $v; } if ($nm === '') { $er = t('اكتب اسمًا للبحث.'); return $v; }
            $v = array_values(array_filter($v, fn($x) => mb_strtolower((string)($x['n'] ?? '')) !== mb_strtolower($nm))); if (count($v) >= 15) { $er = t('الحد الأقصى 15 بحثًا محفوظًا. احذف واحدًا أولًا.'); return $v; } // الاسم نفسه: يُستبدل
            $v[] = ['i' => bin2hex(random_bytes(4)), 'n' => $nm] + tnd_ss_clean(json_decode((string)($_POST['st'] ?? ''), true)); return $v; });
        $J($er === '' ? ['ok' => true, 'l' => array_values($l)] : ['ok' => false, 'error' => $er], $er === '' ? 200 : 422); }
    if ($a === 'bidder') { session_write_close(); try {
        $r = array_map(fn($x) => ['id' => (int)$x['id'], 'n' => (string)$x['name'], 'a' => (string)$x['agency'], 'd' => $x['deadline'] ? fmt_date($x['deadline'], 'd/m/Y') : '', 'v' => $x['amount'] === null ? '' : number_format((float)($x['win'] && $x['awarded'] !== null ? $x['awarded'] : $x['amount'])) . ' ' . tnd_cur((string)$x['cur']), 'w' => (int)$x['win'], 'u' => tnd_url($x + ['id_str' => '', 'ref' => '', 'url' => ''])], tb_company((string)($_POST['k'] ?? '')));
        $J(['ok' => true, 'r' => $r]); } catch (Throwable $e) { error_log('tender bidder: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر تحميل مشاركات الشركة. حاول مرة أخرى.')], 500); } }
    // تحديث تلقائي خلفي: بيشتغل مع فتح الصفحة، بيسحب كل ساعة بحد أقصى (محمي داخليًا)، ومابيعطّلش العرض
    if ($a === 'autopull') {
        if (!tnd_auto_due()) $J(['ok' => true, 'new' => 0, 'at' => (string)setting('tenders_pulled_at', '')]); // لا مصدر حان وقته
        $bg = tnd_bg_respond(['ok' => true, 'bg' => true, 'since' => time()]); // السحب قد يتجاوز مهلة الخادم: نرد فورًا ونكمل، والصفحة تسأل عن النتيجة
        if (!$bg) { session_write_close(); ignore_user_abort(true); @set_time_limit(600); }
        $new = 0;
        try { foreach (tnd_sources_tick() as $line) { if (!str_starts_with($line, 'awards') && preg_match('/^\w+: \w+\+(\d+)/', $line, $m)) $new += (int)$m[1]; } } catch (Throwable $e) {}
        save_setting('tenders_auto_last', json_encode(['at' => time(), 'new' => $new])); if ($bg) exit;
        $J(['ok' => true, 'new' => $new, 'at' => (string)setting('tenders_pulled_at', '')]);
    }
    // ترجمة البطاقات الظاهرة إلى الإنجليزية: المحفوظ يرجع فورًا، والناقص لا يُطلب من الذكاء الاصطناعي إلا بزر (fill)
    if ($a === 'tr') { session_write_close(); @set_time_limit(60); try { $mo = []; $r = tnl_cards(explode(',', in_str($_POST, 'ids', 400)), ($_POST['fill'] ?? '') === '1', $mo); $J(['ok' => true, 'r' => (object)$r, 'more' => $mo]); } catch (Throwable $e) { $J(['ok' => false]); } }
    // تشغيل الذكاء الاصطناعي وإيقافه في المنافسات لهذه الشركة
    if ($a === 'ai_toggle') {
        if (!$mgr) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        $on = ($_POST['on'] ?? '') === '1';
        if ($on && !ai_connection()) $J(['ok' => false, 'error' => t('اربط مزوّد ذكاء اصطناعي من التكاملات أولًا.')]);
        save_setting('tnd_ai_on_' . (int)ws('id'), $on ? '1' : '0'); log_activity('tenders.ai_' . ($on ? 'on' : 'off')); $J(['ok' => true, 'on' => $on]);
    }
    // تحديث فوري بزر واحد: بيسحب كل المصادر دلوقتي (صاحب الشركة)
    if ($a === 'refresh_all') {
        if (!is_ws_owner()) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        // المصادر مشتركة بين كل الشركات: تحديث واحد في الوقت نفسه، ومرة كل عشر دقائق
        $last = json_decode(tnd_live('tenders_refresh_last'), true); $lt = is_array($last) ? (int)$last['at'] : 0;
        if (!is_admin() && $lt > time() - 600) $J(['ok' => false, 'error' => t('حُدّثت المصادر قبل قليل. يمكنك التحديث مجددًا بعد عشر دقائق.')], 429);
        if (!ai_lock('tnd_src', 0)) $J(['ok' => false, 'busy' => true, 'error' => t('التحديث جارٍ الآن. ستظهر المنافسات الجديدة عند انتهائه.')], 409);
        if (tnd_bg_respond(['ok' => true, 'bg' => true, 'since' => time()])) { try { tnd_pull_all_now(); } catch (Throwable $e) { error_log('tenders refresh: ' . $e->getMessage()); save_setting('tenders_refresh_last', json_encode(['at' => time(), 'new' => 0, 'awards' => 0, 'bad' => 1])); } exit; }
        session_write_close(); ignore_user_abort(true); @set_time_limit(600);
        try { $res = tnd_pull_all_now(); $J(['ok' => true, 'res' => $res]); }
        catch (Throwable $e) { error_log('tenders refresh: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر التحديث الآن. حاول بعد قليل.')], 502); }
    }
    if ($a === 'auto_state') { session_write_close(); $r = json_decode(tnd_live('tenders_auto_last'), true); $J(['ok' => true, 'last' => is_array($r) ? $r : null]); }
    if ($a === 'refresh_state') { session_write_close(); $r = json_decode(tnd_live('tenders_refresh_last'), true); $J(['ok' => true, 'last' => is_array($r) ? $r : null]); } // الصفحة تسأل: هل انتهى التحديث؟ وماذا وجد؟
    // كلمات البحث: بتيجي من معرفة الشركة، والمستخدم بيقفل أي كلمة أو يضيف كلماته
    if ($a === 'kw_ai') { // اقتراح من كل المصادر على ثلاث خطوات (tender_words.php)، كل خطوة طلب مستقل ليظهر التقدّم
        if (!$mgr) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        if (!tnd_ai_on()) $J(['ok' => false, 'error' => t('شغّل الذكاء الاصطناعي من أعلى صفحة المنافسات أولًا.')]);
        session_write_close(); ignore_user_abort(true); @set_time_limit(300); $step = (int)($_POST['step'] ?? 1);
        try {
            if ($step === 1) { $r = tnd_ai_plan(); $J(['ok' => true, 'words' => count(array_merge(...array_values($r['scopes']))), 'scopes' => count($r['scopes']), 'acts' => count($r['activities'])]); }
            if ($step === 2) { $r = tnd_ai_more(); $J(['ok' => true, 'read' => (int)$r['read'], 'found' => count($r['found']), 'more' => $r['more']]); }
            $r = tnd_ai_check(empty($_POST['auto'])); if ($r['more']) $J(['ok' => true, 'more' => true, 'checked' => $r['checked'], 'dropped' => 0]);
            $cf = tnd_cfg(); tnd_en_fill(array_merge((array)$cf['words'], (array)$cf['not'])); // مقابلها الإنجليزي هنا بضغطة المستخدم، لا مع كل فتح للصفحة
            $J(['ok' => true, 'words' => count($r['keywords']), 'acts' => count($r['activities']), 'dropped' => count($r['dropped']), 'checked' => $r['checked']]);
        } catch (AiException $e) { $J(['ok' => false, 'error' => $e->getMessage()], 502); } catch (Throwable $e) { error_log('tenders kw_ai: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر اقتراح الكلمات الآن. حاول بعد قليل.')], 502); }
    }
    if ($a === 'kw_bulk') { // تحديد الكل / إلغاء تحديد الكل لقايمة نشاطات
        if (!$mgr) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        $on = ($_POST['on'] ?? '') === '1'; $ws = array_slice(array_values(array_filter(array_map(function ($x) { return mb_substr(trim((string)$x), 0, 255); }, (array)json_decode((string)($_POST['ws'] ?? '[]'), true)), 'strlen')), 0, 600);
        $full = 0; tnd_cfg_edit(function (array $c) use ($ws, $on, &$full) { $autoK = array_flip(array_map('tnd_norm', $c['auto']));
        foreach ($ws as $w) { $k = tnd_norm($w); if ($k === '') continue; $nk = function ($l) use ($k) { return array_values(array_filter($l, function ($x) use ($k) { return tnd_norm($x) !== $k; })); };
            if ($on) { $c['off'] = $nk($c['off']); if (!isset($autoK[$k]) && !in_array($k, array_map('tnd_norm', $c['add']), true)) { if (count($c['add']) >= 300) { $full++; continue; } $c['add'][] = $w; } }
            else { $c['add'] = $nk($c['add']); if (isset($autoK[$k]) && !in_array($k, array_map('tnd_norm', $c['off']), true)) $c['off'][] = $w; } }
        return $c; });
        log_activity('tenders.kw_bulk', ($on ? '+' : '-') . (count($ws) - $full));
        if ($full) $J(['ok' => false, 'partial' => true, 'error' => t('بلغت الحد الأقصى (300 كلمة)، فلم نحفظ %s من اختياراتك.', $full)]);
        $J(['ok' => true]);
    }
    if (in_array($a, ['kw_add', 'kw_off', 'kw_on', 'kw_del', 'cfg'], true)) {
        if (!$mgr) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        $w = mb_substr(trim((string)($_POST['w'] ?? '')), 0, 255); $k = tnd_norm($w); $err = '';
        if (in_array($a, ['kw_off', 'kw_on', 'kw_del'], true) && $k === '') $J(['ok' => false, 'error' => t('الكلمة قصيرة جدًا.')], 422);
        $drop = function (array $l) use ($k) { return array_values(array_filter($l, function ($x) use ($k) { return tnd_norm($x) !== $k; })); };
        if ($a === 'kw_add') { // أكتر من كلمة مفصولة بفاصلة (, أو ،) أو سطر جديد
            $ws = array_values(array_filter(array_map(function ($x) { return mb_substr(trim($x), 0, 40); }, preg_split('/[,،;\n]+/u', (string)($_POST['w'] ?? ''))), function ($x) { return mb_strlen(tnd_norm($x)) >= 2; }));
            if (!$ws) $J(['ok' => false, 'error' => t('الكلمة قصيرة جدًا.')]);
            $w = implode('، ', $ws);
        }
        tnd_cfg_edit(function (array $c) use ($a, $w, $k, $drop, &$err) { // على آخر نسخة محفوظة، حتى لا يضيع تعديل زميل في اللحظة نفسها
        if ($a === 'kw_add') {
            foreach (explode('، ', $w) as $w1) { $k1 = tnd_norm($w1);
                if (count($c['add']) >= 300) { $err = t('وصلت للحد الأقصى (300 كلمة).'); break; }
                $c['off'] = array_values(array_filter($c['off'], function ($x) use ($k1) { return tnd_norm($x) !== $k1; }));
                if (!in_array($k1, array_map('tnd_norm', array_merge($c['words'], $c['add'])), true)) $c['add'][] = $w1; }
        }
        if ($a === 'kw_off' && $k !== '' && !in_array($k, array_map('tnd_norm', $c['off']), true)) { if (count($c['off']) >= 500) $err = t('وصلت للحد الأقصى.'); else $c['off'][] = $w; }
        if ($a === 'kw_on') $c['off'] = $drop($c['off']);
        if ($a === 'kw_del') $c['add'] = $drop($c['add']);
        if ($a === 'cfg') { $c['not'] = tnd_words_clean($_POST['not'] ?? '', 40); $c['min_days'] = (int)($_POST['min_days'] ?? 2); $c['rem'] = ($_POST['rem'] ?? '') === '1'; if (in_array($fq = in_str($_POST, 'freq', 5), ['now', 'day', 'off'], true)) $c['freq'] = $fq; $c['co'] = array_values(array_unique(array_filter(array_map('strtoupper', array_map('strval', (array)($_POST['co'] ?? []))), function ($x) { return (bool)preg_match('/^[A-Z]{2}$/', $x); }))); }
        return $c; });
        if ($err !== '') $J(['ok' => false, 'error' => $err], 422);
        log_activity('tenders.' . $a, $w);
        $out = ['ok' => true]; if ($a === 'kw_add') { $c1 = tnd_cfg(); $out['n'] = (object)tnd_word_counts($ws, $c1['co'], $c1['noen']); } // أعدادها، لتظهر في اللوحة بلا إعادة تحميل
        if ($a === 'kw_add' && tnd_ai_on() && tnd_bg_respond($out)) { try { tnd_en_fill($ws); } catch (Throwable $e) {} exit; } // المقابل الإنجليزي للكلمات المضافة وحدها، بعد الرد
        $J($out);
    }
    if (in_array($a, ['apify_pull', 'apify_poll', 'etimad_pull', 'pull'], true)) {
        if (!is_ws_owner()) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        if (str_starts_with($a, 'apify') && !tnd_apify_on()) $J(['ok' => false, 'error' => t('المصدر غير متاح.')], 400);
        session_write_close(); ignore_user_abort(true);
        if (!ai_lock('tnd_src', 0)) $J(['ok' => false, 'busy' => true, 'error' => t('التحديث جارٍ الآن. ستظهر المنافسات الجديدة عند انتهائه.')], 409);
    }
    if ($a === 'apify_pull') {
        // مفتاح Apify مشترك للمنصة كلها: السحب اليدوي مرة في اليوم للكل، والمدير بس يقدر يعيده
        if (!is_admin() && tnd_live('tenders_apify_day') === gmdate('Y-m-d')) $J(['ok' => false, 'error' => t('تم سحب المناقصات اليوم بالفعل. التحديث التالي غدًا.')], 429);
        try { if (tnd_live('tenders_apify_run') === '') { tnd_apify_start((string)setting('tenders_apify_full_done', '') === ''); save_setting('tenders_apify_day', gmdate('Y-m-d')); } $J(['ok' => true]); }
        catch (Throwable $e) { error_log('tenders apify: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر السحب من المصدر الآن. حاول بعد قليل.')], 502); }
    }
    if ($a === 'apify_poll') {
        if (!tnd_apify_lock()) $J(['ok' => true, 'done' => false]);
        try { $c = tnd_apify_collect(); if ($c !== null) { $q = json_decode((string)setting('tenders_apify_queue', ''), true); if (is_array($q) && $q) { tnd_apify_start((string)setting('tenders_apify_full_done', '') === ''); $J(['ok' => true, 'done' => false, 'res' => $c]); } } $J(['ok' => true, 'done' => $c !== null, 'res' => $c]); } /* باقي الكلمات في الطابور تكمل */ catch (Throwable $e) { error_log('tenders apify: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر السحب من المصدر الآن. حاول بعد قليل.')], 502); }
    }
    if ($a === 'etimad_pull') {
        // سحب مباشر مجاني من اعتماد (synchronous). مرة في اليوم للكل، والمدير يقدر يعيده.
        if (!is_admin() && tnd_live('tenders_etimad_pull_day') === gmdate('Y-m-d')) $J(['ok' => false, 'error' => t('تم سحب المناقصات اليوم بالفعل. التحديث التالي غدًا.')], 429);
        try { @set_time_limit(90); $res = tnd_etimad_pull_now(); save_setting('tenders_etimad_pull_day', gmdate('Y-m-d')); $J(['ok' => true, 'res' => $res]); }
        catch (Throwable $e) { error_log('tenders etimad: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر السحب من المصدر الآن. حاول بعد قليل.')], 502); }
    }
    if ($a === 'pull') {
        // سحب مباشر مجاني بالدولة: المستخدم بيختار الدولة، وإحنا بنسحب من كل مصادرها الشغّالة بنفس طريقة اعتماد
        $co = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)($_POST['co'] ?? $_POST['country'] ?? '')));
        $one = ''; if ($co === '' && ($s0 = preg_replace('/[^a-z_]/', '', (string)($_POST['src'] ?? ''))) !== '' && isset(tnd_sources()[$s0])) { $co = strtoupper((string)tnd_sources()[$s0]['country']); if ($co === '') $one = $s0; } // مصدر يغطي عدة دول يُطلب باسمه
        $srcs = array_filter(tnd_sources_on(), function ($s, $sk) use ($co, $one) { return $one !== '' ? $sk === $one : ($co !== '' && strtoupper((string)$s['country']) === $co); }, ARRAY_FILTER_USE_BOTH);
        $feeds = $co !== '' && function_exists('tndf_list') ? array_filter(tndf_list(), fn($f) => empty($f['paused']) && (strtoupper((string)$f['co']) === $co || in_array($co, (array)($f['cos'] ?? []), true))) : [];
        if (!$srcs && !$feeds) $J(['ok' => false, 'error' => t('المصدر غير متاح.')], 400);
        @set_time_limit(180);
        $tot = ['new' => 0, 'updated' => 0, 'skipped' => 0]; $pulled = 0; $errs = [];
        $fd = 'tenders_pull_day_f_' . $co; if ($feeds && !is_admin() && tnd_live($fd) === gmdate('Y-m-d')) $feeds = []; // مرة في اليوم للجهات الأصغر أيضًا
        if ($feeds) { $fok = false; foreach (tndf_run($feeds) as $fs) { if ($fs['n'] > 0 || $fs['err'] === '') $fok = true; if ($fs['n'] > 0) { $pulled++; $tot['new'] += $fs['new']; $tot['updated'] += $fs['n'] - $fs['new']; } elseif ($fs['err'] !== '') $errs[] = $fs['err']; } if ($fok) save_setting($fd, gmdate('Y-m-d')); } // فشل الكل لا يمنع المحاولة حتى الغد
        $pend = 0; foreach ($srcs as $key => $s) {
            if (microtime(true) - (float)$_SERVER['REQUEST_TIME_FLOAT'] > 150) { $pend++; continue; } // قبل مهلة الخادم: ما لم يُسحب يكمله التحديث التلقائي
            $day = 'tenders_pull_day_' . $key;
            if (!is_admin() && tnd_live($day) === gmdate('Y-m-d')) continue; // المصدر ده اتسحب النهاردة
            try { $res = tnd_source_pull_now($key); save_setting($day, gmdate('Y-m-d')); $pulled++;
                foreach (['new', 'updated', 'skipped'] as $k) $tot[$k] += (int)($res[$k] ?? 0);
            } catch (Throwable $e) { $errs[] = $e->getMessage(); }
        }
        if ($errs) error_log('tenders pull ' . $co . ': ' . implode(' | ', $errs));
        if ($pulled === 0) $J(['ok' => false, 'error' => $errs || $pend ? t('لم تستجب مصادر هذه الدولة الآن. حاول بعد قليل.') : t('تم سحب مصادر هذه الدولة اليوم بالفعل. التحديث التالي غدًا.')], $errs || $pend ? 502 : 429);
        $J(['ok' => true, 'res' => $tot + ['sources' => $pulled, 'errors' => count($errs)]]);
    }
    if ($a === 'marks') { // علامة واحدة لعدة منافسات في طلب واحد، ونعيد ما حُفظ فعلًا
        $m = (string)($_POST['m'] ?? ''); if (!in_array($m, ['fav', 'study', 'applied', 'hidden'], true)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
        if (!$mgr && $m !== 'fav') $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_POST['ids'] ?? '')))))), 0, 500); if (!$ids) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 422);
        $in = implode(',', $ids); $ex = array_map('intval', db()->query("SELECT id FROM tenders WHERE id IN ($in)")->fetchAll(PDO::FETCH_COLUMN)); $cur = db()->prepare("SELECT tender_id, status FROM tender_marks WHERE workspace_id = ? AND tender_id IN ($in)"); $cur->execute([$wid]); $cur = $cur->fetchAll(PDO::FETCH_KEY_PAIR); $done = [];
        foreach ($ex as $x) { $c0 = (string)($cur[$x] ?? ''); if ($m !== 'hidden' && in_array($c0, TW_LATER, true) && array_search($c0, TW_LATER, true) >= (int)array_search($m, TW_LATER, true) && $c0 !== $m) continue; /* لا نُرجع منافسة إلى مرحلة أسبق بالجملة */ if (!$mgr && !in_array((string)($cur[$x] ?? ''), ['', 'fav'], true)) continue; tnd_mark($x, $m); $done[] = $x; } // من لا يدير لا يغيّر «قدّمت» ولا «مخفية»
        log_activity('tenders.' . $m, '×' . count($done)); $J(['ok' => true, 'ids' => $done, 'was' => (object)array_combine($done, array_map(fn($x) => (string)($cur[$x] ?? ''), $done))]);
    }
    if ($a === 'marks_undo') { // تراجع: تعود كل منافسة إلى حالتها السابقة، إلا ما غيّره زميل بعدها
        $m = in_str($_POST, 'm', 10); $was = json_decode(in_str($_POST, 'was', 20000), true); $ok = array_merge([''], array_keys(tw_stages()), ['hidden']); if (!is_array($was) || !$was || $m === '' || !in_array($m, $ok, true)) $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 422);
        if (!$mgr && $m !== 'fav') $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403);
        $done = []; foreach (array_slice($was, 0, 500, true) as $x => $s) { $x = (int)$x; $s = is_string($s) ? $s : ''; if (!in_array($s, $ok, true) || (!$mgr && $s !== '') || tw_mark(tw_id($x)) !== $m) continue; tnd_mark($x, $s); $done[$x] = $s; }
        log_activity('tenders.undo', '×' . count($done)); $J(['ok' => true, 'was' => (object)$done]);
    }
    // حالة منافسة (حفظ، قدّمت، إخفاء، صفقة) - JSON
    $tid = (int)($_POST['id'] ?? 0);
    $st = db()->prepare('SELECT * FROM tenders WHERE id = ?'); $st->execute([$tid]); $t = $st->fetch();
    if (!$t) $J(['ok' => false, 'error' => t('المنافسة دي مش موجودة.')], 404);
    if ($a === 'check') { // الكراسة: شروطها والحكم
        if (!$mgr && tw_get($tid)['owner'] !== (int)current_user()['id']) $J(['ok' => false, 'error' => t('الحفظ للمدير أو المسؤول عن المنافسة.')], 403);
        if (!ai_connection() || !ai_feature_on('assistant')) $J(['ok' => false, 'error' => t('اربط مزود ذكاء اصطناعي أولًا من التكاملات.')], 403);
        $f = $_FILES['file'] ?? null; if (!is_array($f) || is_array($f['error'] ?? null) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) $J(['ok' => false, 'error' => t('تعذّر رفع الملف.')], 422);
        if (!ai_lock('trq', $wid)) $J(['ok' => false, 'error' => t('تُقرأ كراسة أخرى الآن. انتظر قليلًا ثم أعد المحاولة.')], 429); session_write_close(); ignore_user_abort(true); @set_time_limit(180);
        try { trq_check($wid, $tid, $f, in_str($_POST, 'client_text', 400000), $mgr); } catch (AiException $e) { $c = $e->getCode(); $J(['ok' => false, 'error' => $e->getMessage()], in_array($c, [402, 403, 422], true) ? $c : 502); } catch (Throwable $e) { error_log('tenders check: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذر إتمام الطلب. حاول مرة أخرى بعد قليل.')], 500); } finally { ai_unlock('trq', $wid); }
        log_activity('tenders.work', mb_substr((string)$t['name'], 0, 120)); $w = tw_get($tid); $J(['ok' => true, 'w' => tw_out($w), 'g' => trq_gate_saved($t, $w['reqs']), 'c' => tw_card($w), 'can' => true]);
    }
    if ($a === 'work') { $op = in_str($_POST, 'op', 10); // المسؤول والموعد والمهام
        if ($op === '') { $w = tw_get($tid); $J(['ok' => true, 'w' => tw_out($w), 'g' => trq_gate_saved($t, $w['reqs']), 'can' => $mgr || $w['owner'] === (int)current_user()['id']]); }
        [$er, $w] = tw_edit($tid, $op, in_str($_POST, 'v', 400), $mgr); if ($er !== '') $J(['ok' => false, 'error' => $er], 422);
        if (in_array($op, ['owner', 'due'], true)) log_activity('tenders.work', mb_substr((string)$t['name'], 0, 120));
        $J(['ok' => true, 'warn' => $op === 'due' ? tw_due_warn($w['due'], $t['deadline']) : '', 'w' => tw_out($w), 'g' => trq_gate_saved($t, $w['reqs']), 'c' => tw_card($w), 'can' => $mgr || $w['owner'] === (int)current_user()['id']]);
    }
    $stg = array_keys(tw_stages());
    if (!$mgr && in_array($a, array_merge($stg, ['hidden', 'clear']), true)) { $cm = db()->prepare('SELECT status FROM tender_marks WHERE workspace_id = ? AND tender_id = ?'); $cm->execute([(int)ws('id'), (int)($_POST['id'] ?? 0)]); $cur = (string)($cm->fetchColumn() ?: ''); if (tw_get($tid)['owner'] === (int)current_user()['id'] ? $a === 'hidden' : ($a !== 'fav' && $a !== 'clear') || !in_array($cur, ['', 'fav'], true)) $J(['ok' => false, 'error' => t('مالكش صلاحية.')], 403); } // المفضلة للكل، والباقي للمدير
    if (in_array($a, array_merge($stg, ['hidden', 'clear']), true)) {
        tnd_mark($tid, $a === 'clear' ? '' : $a);
        log_activity('tenders.' . $a, (string)$t['ref']);
        $J(['ok' => true, 'status' => $a === 'clear' ? '' : $a]);
    }
    if ($a === 'deal') {
        if (!module_enabled('crm') || !can('crm.view')) $J(['ok' => false, 'error' => t('مالكش صلاحية على العملاء.')], 403);
        if (!ai_lock('tnd_deal', $tid, 10)) $J(['ok' => false, 'error' => t('يجري إنشاء الصفقة الآن. ستجد رابطها في نافذة المنافسة بعد لحظات.')], 409); // ضغطتان معًا: صفقة واحدة وملاحظة واحدة
        $agency = trim((string)$t['agency']) ?: t('جهة حكومية'); $tco = strtoupper(trim((string)$t['country'])) ?: 'SA'; $tsrc = tnd_src_label((string)$t['src']);
        $l = crm_lead_upsert(['source' => 'tender', 'ext_id' => 'tender:' . $t['src'] . ':' . $t['ext_id'], 'name' => $t['branch'] ?: $agency, 'company' => $agency, 'country' => $tco, 'owner_id' => can('crm.manage') ? null : (int)(current_user()['id'] ?? 0), 'respect_owner' => 1]);
        if (!$l) $J(['ok' => false, 'error' => t('حصلت مشكلة.')], 500);
        if (empty($l['merged'])) {
            $due = $t['deadline'] ? date('Y-m-d H:i:s', max(time() + 3600, strtotime($t['deadline']) - 3 * 86400)) : null;
            db()->prepare("UPDATE crm_leads SET stage = '" . (isset(crm_stages_in('sales')['qualified']) ? 'qualified' : 'new') . "', note = ?, next_at = ?, next_note = ? WHERE id = ? AND workspace_id = ?")->execute([
                mb_substr(t('منافسة (%1$s): %2$s', $tsrc, $t['name']) . ($t['ref'] ? "\n" . t('الرقم المرجعي: %s', $t['ref']) : '') . "\n" . tnd_url($t), 0, 2000), $due,
                note_fit(note('آخر موعد لتقديم العروض %s', $t['deadline'] ? note_by(function () use ($t) { return tnd_dl_txt($t['deadline']); }) : '-'), 255), (int)$l['id'], $wid]);
            if (function_exists('crm_act_add')) crm_act_add((int)$l['id'], 'note', note_list(['🏛️ ', note('اتحولت من منافسة: %s', note_raw(mb_substr($t['name'], 0, 200)))], ''));
        }
        if ($mgr || in_array((string)(($tmq = db()->prepare('SELECT status FROM tender_marks WHERE workspace_id = ? AND tender_id = ?')) && $tmq->execute([(int)ws('id'), $tid]) ? ($tmq->fetchColumn() ?: '') : ''), ['', 'fav'], true)) { $c0 = tw_mark(tw_id($tid)); tnd_mark($tid, in_array($c0, ['prep', 'applied', 'won', 'lost'], true) ? $c0 : 'prep', null, (int)$l['id']); } else db()->prepare('UPDATE tender_marks SET lead_id = ? WHERE workspace_id = ? AND tender_id = ?')->execute([(int)$l['id'], (int)ws('id'), $tid]); // الربط يتسجل والعلامة تفضل
        log_activity('tenders.deal', (string)$t['ref']);
        $ms = db()->prepare('SELECT status FROM tender_marks WHERE workspace_id = ? AND tender_id = ?'); $ms->execute([$wid, $tid]); $J(['ok' => true, 'status' => (string)$ms->fetchColumn(), 'lead' => (int)$l['id'], 'url' => url('prospects', ['lead' => (int)$l['id']])]);
    }
    $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}
if (function_exists('tnd_feed_export')) register_shutdown_function(function () { if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); try { tnd_feed_export(); } catch (Throwable $e) {} }); // بعد ما الصفحة توصل للمستخدم، مش قبلها // نسخة الديمو من المنافسات الحقيقية (كل نص ساعة بالكتير)

if (isset($_GET['ics'])) { // ملف التقويم لمنافسة واحدة: قبل قراءة القائمة
    $st = db()->prepare('SELECT * FROM tenders WHERE id = ?'); $st->execute([is_scalar($_GET['ics']) ? (int)$_GET['ics'] : 0]); $t = $st->fetch(); $w = $t ? tw_get((int)$t['id']) : null;
    if (!$t || (!$t['deadline'] && $w['due'] === '')) { flash('error', t('لا يوجد موعد معلن لهذه المنافسة.')); redirect(url('tenders')); }
    header('Content-Type: text/calendar; charset=utf-8'); header('Content-Disposition: attachment; filename="tender-' . (int)$t['id'] . '.ics"'); header('Cache-Control: private, no-store'); echo tnd_ics($t, $w['due']); exit;
}
$cfg = tnd_cfg();
$h = tnd_health();
$rows = tnd_list(true, TND_MAX); $capped = count($rows) >= TND_MAX;
$junkAg = []; if (function_exists('tndf_list')) foreach (tndf_list() as $fk => $ff) if (preg_match('/^f_(bd|ti|ct|tc|cs)_/', (string)$fk)) $junkAg[mb_strtolower(trim((string)$ff['name']))] = 1;
if ($junkAg) { foreach ($rows as &$t0) { foreach (['agency', 'branch'] as $jk) if (isset($junkAg[mb_strtolower(trim((string)($t0[$jk] ?? '')))])) $t0[$jk] = ''; } unset($t0); }
$seen = array_flip(array_column($rows, 'id')); $MG = tnd_merge();
foreach (array_merge(array_keys(tw_stages()), ['hidden']) as $m) foreach (tnd_marked($m) as $t) if (!isset($seen[$t['id']]) && !isset($MG['to'][$t['id']], $seen[$MG['to'][$t['id']] ?? 0])) { $t['hits'] = []; $rows[] = $t; $seen[$t['id']] = 1; }
foreach (tnd_with_bids() as $t) if (!isset($seen[$t['id']])) { $rows[] = $t; $seen[$t['id']] = 1; }
$openId = (int)($_GET['open'] ?? 0); $openId = (int)($MG['to'][$openId] ?? $openId); $_GET['open'] = $openId ?: null; if ($openId && !isset($seen[$openId])) { $oq = db()->prepare('SELECT t.*, m.status mark, m.note mnote, m.lead_id FROM tenders t LEFT JOIN tender_marks m ON m.tender_id = t.id AND m.workspace_id = ? WHERE t.id = ?'); $oq->execute([$wid, $openId]); if ($o1 = $oq->fetch()) { $o1['hits'] = []; $rows[] = $o1; } } // رابط مباشر لمنافسة أقدم من القائمة
// رابط من مركز المؤشرات: الصفوف نفسها التي يتكوّن منها الرقم، ولو تجاوزت حد القائمة أو تكررت في المصدر
$ix = function_exists('mi_ix_tenders') ? mi_ix_tenders(array_filter($_GET, 'is_string')) : null; $ixNew = false;
if (!$ix && ($sa = (int)in_str($_GET, 'since', 12)) > 0 && ($sb = (int)in_str($_GET, 'to', 12)) > $sa) { $ixNew = true; $ix = [array_map(fn($t) => (int)($MG['to'][(int)$t['id']] ?? $t['id']), tnd_new_between(date('Y-m-d H:i:s', max($sa, time() - 90 * 86400)), date('Y-m-d H:i:s', min($sb, time())))), t('وصلت بين %s و%s', fmt_date(date('Y-m-d H:i:s', $sa), 'd/m h:i A'), fmt_date(date('Y-m-d H:i:s', min($sb, time())), 'd/m h:i A'))]; $ix[0] = array_values(array_unique($ix[0])); } // من تنبيه «منافسات جديدة»: المجموعة نفسها
if ($ix) { $have = array_flip(array_column($rows, 'id'));
    foreach (array_chunk(array_values(array_filter($ix[0], fn($x) => !isset($have[$x]))), 500) as $ch) {
        $iq = db()->prepare('SELECT t.*, m.status mark, m.note mnote, m.lead_id FROM tenders t LEFT JOIN tender_marks m ON m.tender_id = t.id AND m.workspace_id = ? WHERE t.id IN (' . implode(',', array_map('intval', $ch)) . ')'); $iq->execute([$wid]);
        foreach ($iq->fetchAll() as $t) { $t['hits'] = tnd_hits($t, $cfg['words'], $cfg['not'], $cfg['co'], $cfg['noen']); $rows[] = $t; } } }
$wk = tw_map(); $me = (int)(current_user()['id'] ?? 0); $wl = array_values(array_diff(array_keys($wk), array_column($rows, 'id'))); // منافسة لها مسؤول أو موعد تظهر ولو خرجت من القائمة
foreach (array_chunk($wl, 500) as $ch) { $wq = db()->prepare('SELECT t.*, m.status mark, m.note mnote, m.lead_id FROM tenders t LEFT JOIN tender_marks m ON m.tender_id = t.id AND m.workspace_id = ? WHERE t.id IN (' . implode(',', array_map('intval', $ch)) . ')'); $wq->execute([$wid]); foreach ($wq->fetchAll() as $t) { $t['hits'] = []; $rows[] = $t; } }
$counts = ['mine' => 0, 'work' => 0, 'fin' => 0, 'nodl' => 0, 'hidden' => 0, 'res' => 0, 'eval' => 0, 'match' => 0, 'soon' => 0, 'fav' => 0, 'applied' => 0, 'all' => 0];
foreach ($rows as $t) { $hid = $t['mark'] === 'hidden'; $act = !$t['deadline'] || strtotime($t['deadline']) > time(); $evx = !$act && strtotime($t['deadline']) > time() - 86400 * TND_EVAL_DAYS;
    if ($t['hits'] && !$hid && $act) $counts['match']++; if ($t['hits'] && !$hid && $act && $t['deadline'] && strtotime($t['deadline']) < time() + 3 * 86400) $counts['soon']++;
    if (!$hid && (int)($wk[(int)$t['id']][5] ?? 0) === $me) $counts['mine']++; if ($hid) $counts['hidden']++; if ($t['mark'] === 'fav') $counts['fav']++; if ($t['mark'] === 'applied') $counts['applied']++; if ($t['mark'] === 'study' || $t['mark'] === 'prep') $counts['work']++; if ($t['mark'] === 'won' || $t['mark'] === 'lost') $counts['fin']++; if (!$hid && $act) $counts[$t['deadline'] ? 'all' : 'nodl']++; if (!$hid && !$act && $t['hits'] && (int)($t['bids_n'] ?? 0) > 0) $counts['res']++; }
$counts['eval'] = tnd_eval_count(); $total = count($rows) + max(0, $counts['eval'] - count(array_filter($rows, fn($t) => $t['mark'] !== 'hidden' && $t['deadline'] && strtotime($t['deadline']) <= time() && strtotime($t['deadline']) > time() - 86400 * TND_EVAL_DAYS)));
// قيم الفلاتر (فاسِت): الدولة، المنطقة، النشاط، الجهة، النوع — مبنية من المنافسات النشطة بس، مرتبة بالأكثر
$facets = ['src' => [], 'co' => [], 'rg' => [], 'act' => [], 'agc' => [], 'typ' => []]; $srcCo = [];
foreach ($rows as $t) {
    $vis = $t['mark'] !== 'hidden' && (!$t['deadline'] || strtotime($t['deadline']) > time());
    if (!$vis) continue;
    $sk = trim((string)($t['src'] ?? '')); foreach (array_unique(array_merge([$sk], $t['also'] ?? [])) as $sk) if ($sk !== '') { $facets['src'][$sk] = ($facets['src'][$sk] ?? 0) + 1; $srcCo[$sk][strtoupper(trim((string)($t['country'] ?? 'SA'))) ?: 'SA'] = 1; }
    $co = strtoupper(trim((string)($t['country'] ?? 'SA'))) ?: 'SA';
    $facets['co'][$co] = ($facets['co'][$co] ?? 0) + 1;
    foreach (['rg' => trim((string)($t['region'] ?? '')), 'act' => tnd_act_group((string)$t['activity']), 'agc' => trim((string)$t['agency']), 'typ' => trim((string)$t['type'])] as $k => $v) {
        if ($v !== '') $facets[$k][$v] = ($facets[$k][$v] ?? 0) + 1;
    }
}
foreach ($facets as &$f) { arsort($f); } unset($f);

// بالإنجليزية: كل القيم العربية الظاهرة تأخذ ترجمتها المحفوظة، والقيمة الأصلية تبقى للتصفية والبحث
$EN = [];
if (lang() === 'en') { $x = array_merge(array_keys(tnd_activity_catalog()), (array)$cfg['words'], (array)$cfg['off'], array_keys($facets['agc'] ?? []), array_keys($facets['typ'] ?? []), array_keys($facets['rg'] ?? []), array_keys($facets['act'] ?? []));
    foreach ($rows as $t) array_push($x, trim((string)$t['name']), trim((string)$t['agency']), trim((string)$t['branch']), trim((string)$t['activity']), trim((string)$t['type']), trim((string)($t['region'] ?? '')));
    $EN = tnl_get($x); unset($x); foreach (array_unique(array_map(fn($t) => trim((string)$t['type']), $rows)) as $ty) if ($ty !== '' && !isset($EN[$ty]) && ($v = tnl_type($ty)) !== '') $EN[$ty] = $v; }
$aiCan = $mgr; $aiHas = (bool)ai_connection(); $aiOn = tnd_ai_on();
$actions = !$aiCan ? '' : ($aiHas
    ? '<button type="button" class="tnd-ai' . ($aiOn ? ' on' : '') . '" id="tnd-ai" role="switch" aria-checked="' . ($aiOn ? 'true' : 'false') . '" title="' . e(t('يقترح كلمات البحث، ويترجم المنافسات إلى الإنجليزية. يُحسب على رصيد مزوّد الذكاء الاصطناعي لشركتك.')) . '">' . ui_icon('spark', 'w-4 h-4') . '<span>' . e(t('الذكاء الاصطناعي')) . '</span><i></i></button>'
    : '<a class="tnd-ai" href="' . e(url('connectors')) . '" title="' . e(t('اربط مزوّد ذكاء اصطناعي من التكاملات أولًا.')) . '">' . ui_icon('spark', 'w-4 h-4') . '<span>' . e(t('ربط الذكاء الاصطناعي')) . '</span></a>');

$ixIn = $ix && count($ix[0]) <= 1500 ? array_flip($ix[0]) : []; // تأتي مع الصفحة لا مع الدفعات اللاحقة
render(t('المنافسات'), 'tenders', function () use ($ix, $ixNew, $ixIn, $wk, $me, $cfg, $h, $rows, $counts, $mgr, $facets, $EN, $capped, $openId, $total, $srcCo) {
    $tr = fn($s) => $EN[$s] ?? $EN[trim((string)$s)] ?? (string)$s;
    $ago = 'tnd_ago';
    $mark = function (string $txt, array $hits) { $hits = array_values(array_filter(array_map('strval', $hits), 'strlen')); if (!$hits) return e($txt); usort($hits, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); }); $parts = preg_split('/(' . implode('|', array_map(function ($w) { return preg_quote($w, '/'); }, $hits)) . ')/u', $txt, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$txt]; $o = ''; foreach ($parts as $k => $pc) $o .= $k % 2 ? '<mark class="bg-amber-100 text-ink-900 rounded px-0.5">' . e($pc) . '</mark>' : e($pc); return $o; };
    ?>

    <style>
      /* ===== صفحة المنافسات: شريط جانبي + كروت ===== */
      #tnd{--tline:#EAEFEB;--tbg:#fff;--tmut:#5C6862;--tink:#081510}
      .dark #tnd{--tline:rgb(255 255 255/.09);--tbg:#081510;--tmut:#8C9992;--tink:#F0F4F1}
      .tnd-notes{display:flex;flex-direction:column;gap:.6rem;margin-bottom:1rem}.tnd-notes:empty{display:none}
      .tnd-note{display:flex;align-items:center;gap:.65rem;padding:.8rem 1rem;border:1px solid var(--tline);border-radius:14px;background:var(--tbg);font-size:.84rem;color:rgb(var(--ink-600))}
      .dark .tnd-note{color:rgb(var(--ink-600))}
      .tnd-note svg{color:rgb(var(--ink-400));flex:none}
      .tnd-note-warn{border-color:rgb(var(--amber-200));background:rgb(var(--amber-50));color:#92400e}.dark .tnd-note-warn{background:rgb(120 53 15/.2);border-color:rgb(180 83 9/.4);color:#fcd34d}

      .tnd-shell{display:grid;grid-template-columns:260px minmax(0,1fr);gap:1.1rem;align-items:start}
      @media(max-width:860px){.tnd-shell{grid-template-columns:1fr}}
      .tnd-side{position:sticky;top:.5rem;display:flex;flex-direction:column;gap:1rem}
      @media(max-width:860px){.tnd-side{position:static}}
      /* القائمة أطول من الشاشة: تتمرر وحدها تحت الترويسة، فيصل المستخدم إلى آخر المرشحات دون النزول إلى آخر الصفحة */
      @media(min-width:861px){.tnd-side{top:4.5rem;max-height:calc(100dvh - 5rem);overflow-y:auto;scrollbar-width:thin;scrollbar-color:rgb(var(--ink-300)) transparent;overflow-x:hidden}.tnd-side>*{flex:none}[dir=ltr] .tnd-side .tnd-rng{grid-template-columns:1fr}.tnd-side .tnd-status{gap:.1rem}.tnd-side .tnd-st{padding-block:.25rem;min-height:36px}}
      .tnd-side-grp{border:1px solid var(--tline);border-radius:16px;background:var(--tbg);padding:.85rem}
      .tnd-side-t{display:flex;align-items:center;justify-content:space-between;font-size:.75rem;font-weight:800;letter-spacing:.02em;color:var(--tmut);text-transform:uppercase;margin-bottom:.6rem}
      .tnd-status{display:flex;flex-direction:column;gap:.25rem}
      .mk-pager{display:flex;flex-wrap:wrap;justify-content:center;gap:.35rem;margin:1.2rem 0 .5rem}.mk-pager button,.mk-pager span{min-width:2.3rem;height:2.3rem;padding:0 .6rem;border-radius:10px;border:1px solid var(--tline);background:var(--tbg);font-weight:600;font-size:.85rem;color:inherit}.mk-pager span{border:0;background:none;display:grid;place-items:center;color:rgb(var(--ink-400))}.mk-pager button.on{background:rgb(var(--brand-fill,7 130 72));border-color:rgb(var(--brand-600));color:#fff}.mk-pager button[disabled]{opacity:.4}
      #tnd:not(.tnd-ready) .t-card:not(.pre):not(.tnd-sk){display:none} /* قبل ما الجافاسكربت يخلص: تناسبك بس */
      .t-card.t-ev{opacity:.5;filter:grayscale(.6)}.t-card.t-ev:hover{opacity:.85;filter:none}
      .t-flag{display:inline-block;width:1.15rem;height:.8rem;border-radius:2px;vertical-align:-1px;box-shadow:0 0 0 1px rgb(15 42 29/.12)}
      @media(max-width:860px){.tnd-side{gap:.5rem}.tnd-side-grp{padding:0;border:0;background:none}.tnd-side-grp>.tnd-side-t{display:none}
        .tnd-status{flex-direction:row;overflow-x:auto;gap:.4rem;scrollbar-width:none;padding-bottom:2px}.tnd-status::-webkit-scrollbar{display:none}
        .tnd-status>*{flex:0 0 auto;white-space:nowrap;border:1px solid var(--tline);border-radius:999px;background:var(--tbg);padding:.35rem .75rem!important}
        .tnd-facets{display:flex!important;flex-direction:row!important;gap:.4rem;overflow-x:auto;scrollbar-width:none}.tnd-facets::-webkit-scrollbar{display:none}.tnd-facets>*{flex:0 0 auto;max-width:48vw}.tnd-facets select{font-size:.8rem}
        .tnd-notes{gap:.4rem;margin-bottom:.6rem}.tnd-notes>*{padding:.5rem .7rem!important;font-size:.8rem}}
      .tnd-st{display:flex;align-items:center;gap:.55rem;padding:.5rem .6rem;border-radius:11px;font-size:.84rem;font-weight:600;color:rgb(var(--ink-600));transition:.12s}
      .dark .tnd-st{color:rgb(var(--ink-600))}
      .tnd-st:hover{background:rgb(var(--ink-100))}.dark .tnd-st:hover{background:rgb(var(--ink-100))}
      .tnd-st-ic{display:grid;place-items:center;width:1.75rem;height:1.75rem;border-radius:8px;background:rgb(var(--ink-100));color:rgb(var(--ink-500));flex:none}
      .dark .tnd-st-ic{background:rgb(var(--ink-100));color:rgb(var(--ink-500))}
      .tnd-st-l{flex:1;text-align:start}
      .tnd-st-n{font-size:.78rem;font-weight:800;color:var(--tink);font-variant-numeric:tabular-nums}
      .tnd-st.mk-on{background:rgb(var(--brand-50))}.tnd-st.mk-on .tnd-st-l,.tnd-st.mk-on .tnd-st-n{color:rgb(var(--brand-600))}
      .dark .tnd-st.mk-on{background:rgb(37 235 136/.16)}.dark .tnd-st.mk-on .tnd-st-l,.dark .tnd-st.mk-on .tnd-st-n{color:rgb(var(--brand-200))}
      .tnd-st.mk-on .tnd-st-ic{background:rgb(var(--brand-100));color:rgb(var(--brand-600))}.dark .tnd-st.mk-on .tnd-st-ic{background:rgb(37 235 136/.3);color:#6ee7b7}
      .tnd-st-match.mk-on .tnd-st-ic{background:#EAFDF3;color:rgb(var(--brand-600))}
      .tnd-st-soon.mk-on .tnd-st-ic{background:rgb(var(--red-100));color:#b91c1c}
      .tnd-st-fav.mk-on .tnd-st-ic{background:rgb(var(--amber-100));color:#b45309}
      .tnd-st-applied.mk-on .tnd-st-ic{background:#ecfccb;color:#4d7c0f}
      .tnd-facets{display:flex;flex-direction:column;gap:.5rem}
      .tnd-fac{position:relative;display:flex;align-items:center}
      .tnd-fac-ic{position:absolute;inset-inline-start:.6rem;color:rgb(var(--ink-400));pointer-events:none;display:inline-flex}
      .tnd-fac select{appearance:none;-webkit-appearance:none;width:100%;height:2.4rem;border:1px solid var(--tline);background:var(--tbg);border-radius:11px;padding:0 2rem 0 2.1rem;font-size:.8rem;font-weight:600;color:rgb(var(--ink-700));cursor:pointer;outline:none;background-image:url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><polyline points='6 9 12 15 18 9'/></svg>");background-repeat:no-repeat;background-position:left .6rem center}
      html[dir=rtl] .tnd-fac select{background-position:left .6rem center;padding:0 2.1rem 0 2rem}
      .dark .tnd-fac select{color:rgb(var(--ink-700))}
      .tnd-fac select:focus{border-color:rgb(var(--brand-200));box-shadow:0 0 0 3px rgb(153 247 200/.25)}
      .tnd-fac select[data-on]{border-color:rgb(var(--brand-600));color:rgb(var(--brand-600));background-color:rgb(var(--brand-50))}
      .dark .tnd-fac select[data-on]{background-color:rgb(37 235 136/.15);border-color:rgb(var(--brand-600));color:#6ee7b7}
      .tnd-fac-clear{display:inline-flex;align-items:center;gap:.2rem;font-size:.75rem;font-weight:700;color:#A52E3B}
      .tnd-fac-clear:hover{color:#9f1239}

      .tnd-main{min-width:0}
      .tnd-tools{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;margin-bottom:.9rem}
      .tnd-tools-sp{flex:1}
      .tnd-search{flex:1;min-width:200px;display:flex;align-items:center;gap:.5rem;height:2.6rem;padding:0 .8rem;border:1px solid var(--tline);border-radius:13px;background:var(--tbg)}
      .tnd-search svg{color:rgb(var(--ink-400));flex:none;width:1.1rem;height:1.1rem}
      .tnd-search input{flex:1;min-width:0;border:0;background:transparent;outline:none;font-size:.88rem;color:var(--tink)}
      .tnd-search kbd{font-size:.68rem;color:rgb(var(--ink-400));border:1px solid var(--tline);border-radius:6px;padding:0 .35rem;font-family:inherit}
      .tnd-shown{font-size:.78rem;color:var(--tmut);font-variant-numeric:tabular-nums;white-space:nowrap}
      .tnd-sort{display:inline-flex;align-items:center;gap:.3rem}
      .tnd-sort-l{font-size:.75rem;color:var(--tmut)}
      .tnd-sort-b{font-size:.76rem;font-weight:600;color:rgb(var(--ink-600));padding:.35rem .6rem;border:1px solid var(--tline);border-radius:9px;background:var(--tbg)}
      .dark .tnd-sort-b{color:rgb(var(--ink-600))}
      .tnd-sort-b:hover{border-color:rgb(var(--brand-200))}
      .tnd-sort-b[data-dir=asc],.tnd-sort-b[data-dir=desc]{border-color:rgb(var(--brand-600));color:rgb(var(--brand-600));background:rgb(var(--brand-50))}
      .tnd-sort-b[data-dir=asc]::after{content:' ↑'}.tnd-sort-b[data-dir=desc]::after{content:' ↓'}
      .dark .tnd-sort-b[data-dir=asc],.dark .tnd-sort-b[data-dir=desc]{background:rgb(37 235 136/.15);color:#6ee7b7}
      .tnd-hbtn{display:inline-flex;align-items:center;gap:.35rem;height:2.6rem;padding:0 .85rem;border:1px solid var(--tline);border-radius:12px;background:var(--tbg);font-size:.82rem;font-weight:600;color:rgb(var(--ink-700))}
      .dark .tnd-hbtn{color:rgb(var(--ink-700))}
      .tnd-hbtn:hover{border-color:rgb(var(--brand-200))}
      .tnd-hbtn em{font-style:normal;font-size:.75rem;font-weight:800;background:rgb(var(--brand-fill,7 130 72));color:#fff;border-radius:99px;padding:0 .4rem}
      .tnd-hbtn-pri{background:rgb(var(--brand-fill,7 130 72));border-color:rgb(var(--brand-600));color:#fff}.tnd-hbtn-pri:hover{background:rgb(var(--brand-fill,7 130 72));border-color:rgb(var(--brand-600))}
      .tnd-upd{display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;color:var(--tmut);white-space:nowrap}
      .tnd-upd svg{color:rgb(var(--ink-400));flex:none}
      .js-tnd-refresh.is-busy{opacity:.65;pointer-events:none}.js-tnd-refresh.is-busy svg{animation:tndspin 1s linear infinite}
      @keyframes tndspin{to{transform:rotate(360deg)}}
      .dark .tnd-hbtn-pri{color:#fff}

      .tnd-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:.85rem}
      .t-card{position:relative;display:flex;flex-direction:column;gap:.55rem;border:1px solid var(--tline);border-radius:16px;background:var(--tbg);padding:.9rem;cursor:pointer;transition:.15s}
      .t-card:hover{border-color:rgb(var(--brand-100));box-shadow:0 10px 30px -14px rgb(15 42 29/.22);transform:translateY(-1px)}
      .t-card.mk-sel{border-color:rgb(var(--brand-600));box-shadow:0 0 0 2px rgb(37 235 136/.2)}
      .t-card.mk-focus{outline:2px solid #A0ECC3;outline-offset:2px}
      .t-card-sel{position:absolute;inset-inline-end:.7rem;top:.7rem;opacity:0;transition:.12s;z-index:2}
      .t-card:hover .t-card-sel,.t-card.mk-sel .t-card-sel{opacity:1}
      .t-card-sel input{width:1.1rem;height:1.1rem;accent-color:rgb(var(--brand-600));cursor:pointer}
      .t-card-top{display:flex;align-items:center;gap:.5rem}
      .t-dl{display:inline-flex;flex-direction:column;line-height:1.15;padding:.3rem .6rem;border-radius:10px;font-weight:800}
      .t-dl b{font-size:.84rem;line-height:1.5}.t-dl small{font-size:.75rem;font-weight:600;opacity:.8;font-variant-numeric:tabular-nums}
      .t-dl.is-red{background:rgb(var(--red-100));color:#b91c1c}.t-dl.is-amber{background:rgb(var(--amber-100));color:#b45309}.t-dl.is-green{background:#ecfccb;color:#4d7c0f}
      .t-dl.is-ended,.t-dl.is-none{background:rgb(var(--ink-100));color:rgb(var(--ink-500))}
      .dark .t-dl.is-red{background:rgb(127 29 29/.3);color:#fca5a5}.dark .t-dl.is-amber{background:rgb(120 53 15/.3);color:#fcd34d}.dark .t-dl.is-green{background:rgb(63 98 18/.3);color:#bef264}.dark .t-dl.is-ended,.dark .t-dl.is-none{background:rgb(var(--ink-100));color:rgb(var(--ink-500))}
      .t-co{margin-inline-start:auto;display:grid;place-items:center;min-width:1.9rem;height:1.5rem;padding:0 .4rem;border-radius:7px;background:rgb(var(--brand-50));color:rgb(var(--brand-600));font-size:.75rem;font-weight:800;letter-spacing:.03em}
      .dark .t-co{background:rgb(37 235 136/.16);color:#6ee7b7}
      .t-name{font-size:.92rem;font-weight:700;color:var(--tink);line-height:1.5;overflow-wrap:anywhere}
      .t-tag{display:inline-block;font-size:.75rem;font-weight:800;border-radius:6px;padding:.08rem .35rem;vertical-align:middle;margin-inline-end:.25rem}
      .t-tag-new{background:rgb(var(--brand-fill,7 130 72));color:#fff}
      .t-tag-mark{background:rgb(var(--amber-100));color:#92400e}.dark .t-tag-mark{background:rgb(120 53 15/.35);color:#fcd34d}
      .t-agency{display:flex;align-items:center;gap:.3rem;font-size:.76rem;color:var(--tmut);min-width:0}
      .t-agency svg{flex:none;color:rgb(var(--ink-400))}
      .t-meta{display:flex;flex-wrap:wrap;gap:.35rem}
      .t-chip{display:inline-flex;align-items:flex-start;line-height:1.45;white-space:normal;gap:.25rem;font-size:.75rem;font-weight:600;color:rgb(var(--ink-600));background:rgb(var(--ink-100));border-radius:7px;padding:.18rem .45rem}
      .dark .t-chip{background:rgb(var(--ink-100));color:rgb(var(--ink-600))}
      .t-card-acts{display:flex;align-items:center;gap:.3rem;margin-top:.15rem;padding-top:.6rem;border-top:1px solid var(--tline)}
      .t-act{display:grid;place-items:center;width:2rem;height:2rem;border-radius:9px;color:rgb(var(--ink-500));transition:.12s}
      .t-act:hover{background:rgb(var(--ink-100));color:rgb(var(--ink-900))}.dark .t-act:hover{background:rgb(var(--ink-100));color:rgb(var(--ink-800))}
      .t-act.on{background:rgb(var(--amber-100));color:#b45309}.t-act[data-a=applied].on{background:#ecfccb;color:#4d7c0f}
      .dark .t-act.on{background:rgb(120 53 15/.35);color:#fcd34d}.dark .t-act[data-a=applied].on{background:rgb(63 98 18/.35);color:#bef264}
      .t-open{display:inline-flex;align-items:center;gap:.25rem;font-size:.75rem;font-weight:700;color:rgb(var(--brand-600));padding:.35rem .5rem;border-radius:8px}
      .t-open:hover{background:rgb(var(--brand-50))}.dark .t-open{color:rgb(var(--brand-200))}.dark .t-open:hover{background:rgb(37 235 136/.15)}

      .tnd-empty{display:flex;flex-direction:column;align-items:center;gap:.6rem;padding:3rem 1rem;text-align:center;font-size:.86rem;color:var(--tmut)}
      .tnd-empty svg{color:rgb(var(--ink-300))}.tnd-empty.hidden{display:none}

      .mk-bar{position:fixed;inset-inline:0;bottom:1rem;margin:0 auto;width:max-content;max-width:94vw;display:none;align-items:center;gap:.5rem;padding:.5rem .75rem;border-radius:14px;background:#081510;color:#fff;box-shadow:0 20px 40px -12px rgb(15 42 29/.5);z-index:40}
      .mk-bar.mk-bar-on{display:flex}
      .mk-bar button{display:inline-flex;align-items:center;gap:.25rem;font-size:.8rem;font-weight:600;padding:.35rem .6rem;border-radius:9px;background:rgb(255 255 255/.1)}
      .mk-bar button:hover{background:rgb(255 255 255/.2)}
      .mk-loading{opacity:.6}
    </style>

    <?php if ($mgr): ?>
    <?php $ai = json_decode((string)setting('tnd_ai_' . (int)ws('id'), ''), true); $ai = is_array($ai) ? $ai : ['activities' => [], 'keywords' => [], 'why' => ''];
      $offK = array_flip(array_map('tnd_norm', $cfg['off'])); $actK = array_flip(array_map('tnd_norm', (array)$ai['activities']));
      $cnt = tnd_word_counts(array_values(array_unique(array_merge($cfg['auto'], $cfg['add']))), $cfg['co'], $cfg['noen']); $cos = tnd_kw_countries(); $aiAt = (int)($ai['v'] ?? 0) >= 2;
      $grp = ['act' => [], 'kw' => [], 'mine' => []];
      $cat = tnd_activity_catalog(); $catK = array_flip(array_map('tnd_norm', array_keys($cat))); $onK = array_flip(array_map('tnd_norm', $cfg['words']));
      foreach ($cfg['auto'] as $w) if (!isset($catK[tnd_norm($w)])) $grp[isset($actK[tnd_norm($w)]) ? 'act' : 'kw'][] = $w;
      foreach ($cfg['add'] as $w) if (!isset($catK[tnd_norm($w)])) $grp['mine'][] = $w; // النشاطات المختارة بتظهر في تبويب النشاطات بس
      $grp['kw'] = array_merge($grp['kw'], $grp['act']); $grp['act'] = array_keys($cat);
      foreach ($grp as &$g) usort($g, function ($a, $b) use ($cnt, $offK) { return [isset($offK[tnd_norm($a)]), -($cnt[$a] ?? 0)] <=> [isset($offK[tnd_norm($b)]), -($cnt[$b] ?? 0)]; }); unset($g);
      $chip = function ($w, $kind) use ($cnt, $offK, $EN) { $off = $kind !== 'mine' && isset($offK[tnd_norm($w)]); $n = (int)($cnt[$w] ?? 0);
        return '<button type="button" aria-pressed="' . ($off ? 'false' : 'true') . '" data-kw="' . e($w) . '" data-a="' . ($kind === 'mine' ? 'kw_del' : ($off ? 'kw_on' : 'kw_off')) . '" class="kw ' . ($kind === 'mine' ? 'mine' : '') . ($off ? ' off' : '') . (!$off && !$n ? ' zero' : '') . '" title="'
          . (isset($EN[$w]) ? e($w) . ' · ' : '') . e($kind === 'mine' ? t('احذفها') : ($off ? t('فعّلها') : t('أوقفها'))) . ($n ? '' : ' · ' . t('لا توجد منافسات مفتوحة تطابقها الآن')) . '">' . e($EN[$w] ?? $w) . '<span class="kw-n">' . $n . '</span>' . ($kind === 'mine' ? ' ×' : '') . '</button>'; }; ?>
    <div id="tnd-cfg" popover class="m-0 kwp" role="dialog" aria-labelledby="kwp-t">
      <div class="kwp-h"><b id="kwp-t"><?= e(t('كلمات البحث')) ?></b><span class="kwp-n"><?= count($cfg['words']) ?></span>
        <?php if (tnd_ai_on()): ?><button type="button" id="kw-ai" class="kwp-ai" title="<?= e(t('اقتراح من كل المصادر، بالعربية والإنجليزية')) ?>"><?= ui_icon('spark', 'w-3.5 h-3.5') ?><span><?= e(t('اقتراح')) ?></span></button><?php endif; ?>
        <button type="button" class="kwp-x" popovertarget="tnd-cfg" popovertargetaction="hide" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button></div>
      <p class="kwp-note"><?= ui_icon('bulb', 'w-3.5 h-3.5') ?><?= e(t('نبحث بهذه الكلمات في كل المصادر. الرقم بجانب الكلمة هو عدد المنافسات المفتوحة التي تطابقها.')) ?></p>
 <div class="kwp-dirty" id="kw-dirty" role="status" hidden><span><?= e(t('تغيّرت الكلمات. القائمة تتحدّث عند إغلاق هذه النافذة.')) ?></span><button type="button"><?= e(t('طبّق على القائمة')) ?></button></div>
      <div class="kwp-prog" id="kw-prog" hidden role="status" aria-live="polite"><?php foreach ([t('نقرأ خدمات الشركة ونكتب كلمات لكل نطاق'), t('نقرأ عناوين المنافسات التي لم تلتقطها الكلمات'), t('نراجع ما تجلبه كل كلمة ونحذف غير المناسب')] as $i => $l): ?><div data-st="<?= $i + 1 ?>"><i></i><span><?= e($l) ?><small></small></span></div><?php endforeach; ?></div>
      <?php if ($aiAt): ?><div class="kwp-sum"><?= ui_icon('spark', 'w-3.5 h-3.5') ?><span><?= e(t('آخر اقتراح: كلمات %1$s · مجالات %2$s · عناوين قرأناها %3$s · كلمات استبعدناها لأن أغلب ما تجلبه لا يناسبك %4$s', number_format(count((array)$ai['keywords'])), count((array)$ai['activities']), number_format((int)($ai['read'] ?? 0)), count((array)($ai['dropped'] ?? [])))) ?></span></div><?php endif; ?>
      <form id="kw-add" class="kwp-add" data-no-ajax><input name="w" maxlength="300" aria-label="<?= e(t('إضافة كلمات')) ?>" placeholder="<?= e(t('أضف كلمة أو أكثر بفاصلة: صيانة الشبكات، جدار حماية')) ?>"><button aria-label="<?= e(t('أضف')) ?>"><?= ui_icon('plus', 'w-4 h-4') ?></button></form>
      <div class="ui-tabs kwp-tabs" role="tablist" aria-label="<?= e(t('كلمات البحث')) ?>"><?php $first = true; $nFlt = count($cfg['co']) + count($cfg['not']); foreach (['act' => t('المجالات'), 'kw' => t('الكلمات'), 'mine' => t('كلماتك'), 'flt' => t('الفلاتر')] as $k => $l): if ($k === 'kw' && !$grp[$k]) continue; ?><button type="button" role="tab" id="kt-<?= $k ?>" aria-controls="kp-<?= $k ?>" aria-selected="<?= $first ? 'true' : 'false' ?>" data-kt="<?= $k ?>" class="<?= $first ? 'on' : '' ?>"><?= e($l) ?><i><?= $k === 'flt' ? $nFlt : count($grp[$k]) ?></i></button><?php $first = false; endforeach; ?></div>
      <?php $first = true; foreach (['act', 'kw', 'mine'] as $k): if ($k === 'act'): $nOn = 0; foreach ($cat as $a => $_) if (isset($onK[tnd_norm($a)])) $nOn++; ?>
        <div class="kwp-pane<?= $first ? '' : ' hidden' ?>" data-kp="act" id="kp-act" role="tabpanel" aria-labelledby="kt-act">
          <div class="kwc-bar"><input type="search" data-kwc-q aria-label="<?= e(t('ابحث في المجالات')) ?>" placeholder="<?= e(t('ابحث في %s مجال…', count($cat))) ?>">
            <label class="kwc-tg"><input type="checkbox" data-kwc-live checked> <?= e(t('التي فيها منافسات مفتوحة فقط')) ?></label></div>
          <div class="kwc-acts"><span><b data-kwc-on><?= $nOn ?></b> <?= e(t('محدد')) ?></span><span class="flex-1"></span>
            <button type="button" data-kwc-all="1"><?= e(t('تحديد الكل')) ?></button><button type="button" data-kwc-all="0"><?= e(t('إلغاء تحديد الكل')) ?></button></div>
          <div class="kwc-list" data-kwc-list><?php foreach ($cat as $a => $n): $sel = isset($onK[tnd_norm($a)]); ?>
            <label class="kwc-it" data-kwc-it data-live="<?= $n['act'] > 0 ? 1 : 0 ?>" data-q="<?= e(mb_strtolower($a . ' ' . ($EN[$a] ?? ''))) ?>"><input type="checkbox" value="<?= e($a) ?>"<?= $sel ? ' checked' : '' ?>><span dir="auto"><?= e($tr($a)) ?></span><i title="<?= e(t('نشطة / كل المنافسات')) ?>"><?= $n['act'] ?><small>/<?= $n['all'] ?></small></i></label>
          <?php endforeach; ?><?php if (!$cat): ?><span class="kwp-empty"><?= e(t('لا توجد مجالات بعد.')) ?></span><?php endif; ?></div>
          <div class="kwc-save hidden" data-kwc-save><span data-kwc-dirty></span><button type="button" data-kwc-apply><?= e(t('حفظ التحديد')) ?></button></div>
        </div>
      <?php $first = false; continue; endif; if (!$grp[$k] && $k !== 'mine') continue;
        $live = []; $zero = []; foreach ($grp[$k] as $w) { if ($k !== 'mine' && !(int)($cnt[$w] ?? 0) && !isset($offK[tnd_norm($w)])) $zero[] = $w; else $live[] = $w; }
        // الكلمات المقترحة مجمّعة حسب نطاقات الشركة
        $secs = ['' => $live]; if ($k === 'kw' && $aiAt && !empty($ai['scopes'])) { $of = []; foreach ((array)$ai['scopes'] as $s1 => $l1) foreach ((array)$l1 as $w) $of[tnd_norm($w)] = (string)$s1; $secs = array_fill_keys(array_map('strval', array_keys($ai['scopes'])), []); foreach ($live as $w) $secs[$of[tnd_norm($w)] ?? t('أخرى')][] = $w; $secs = array_filter($secs); } ?>
        <div class="kwp-pane<?= $first ? '' : ' hidden' ?>" data-kp="<?= $k ?>" id="kp-<?= $k ?>" role="tabpanel" aria-labelledby="kt-<?= $k ?>"><?php foreach ($secs as $sn => $l1): ?><?php if ((string)$sn !== ''): ?><p class="kwp-sc" dir="auto"><?= e((string)$sn) ?></p><?php endif; ?><div class="kwp-list" data-kw-list><?php foreach ($l1 as $w) echo $chip($w, $k); ?><?php if (!$grp[$k]): ?><span class="kwp-empty"><?= e(t('لم تُضف كلمات بعد.')) ?></span><?php endif; ?></div><?php endforeach; ?>
          <?php if ($zero): ?><details class="kwp-zero"><summary><?= e(t('بلا نتائج الآن (%s)، وستلتقط المنافسات القادمة', count($zero))) ?></summary><div class="kwp-list" data-kw-list><?php foreach ($zero as $w) echo $chip($w, $k); ?></div></details><?php endif; ?></div>
      <?php $first = false; endforeach; ?>
      <div class="kwp-pane hidden" data-kp="flt" id="kp-flt" role="tabpanel" aria-labelledby="kt-flt">
        <form id="kw-cfg" class="kwp-cfg" data-no-ajax>
          <fieldset><legend><?= e(t('دول العمل')) ?></legend><small><?= e(t('تُحسب «تناسبك» من هذه الدول فقط. اتركها كلها دون تحديد لتشمل كل الدول.')) ?></small>
            <div class="kwp-co"><?php foreach ($cos + array_fill_keys($cfg['co'], 0) as $c1 => $n1): ?><label><input type="checkbox" name="co[]" value="<?= e($c1) ?>"<?= in_array($c1, $cfg['co'], true) ? ' checked' : '' ?>><span><?= e(tnd_country_name($c1, false)) ?><i><?= number_format($n1) ?></i></span></label><?php endforeach; ?></div></fieldset>
          <label class="col"><b><?= e(t('كلمات الاستبعاد')) ?></b><small><?= e(t('لا تظهر ضمن «تناسبك» أي منافسة فيها إحدى هذه العبارات. عبارة في كل سطر.')) ?></small>
            <textarea name="not" rows="4" dir="auto"><?= e(implode("\n", (array)$cfg['not'])) ?></textarea></label>
          <label><span><b><?= e(t('تنبيه المنافسات الجديدة المناسبة')) ?></b><small><?= e(t('يصل إلى المديرين في جرس التنبيهات.')) ?></small></span><select name="freq" class="input !w-auto"><?php foreach (['now' => t('فور ظهورها'), 'day' => t('مرة يوميًّا'), 'off' => t('متوقف')] as $fk => $fl): ?><option value="<?= $fk ?>"<?= $cfg['freq'] === $fk ? ' selected' : '' ?>><?= e($fl) ?></option><?php endforeach; ?></select></label>
          <label><span><b><?= e(t('أقل مدة للتنبيه (بالأيام)')) ?></b><small><?= e(t('لا ننبهك إلى منافسة بقي على إغلاقها أقل من هذه المدة، وتبقى ظاهرة في القائمة.')) ?></small></span><input type="number" name="min_days" value="<?= (int)$cfg['min_days'] ?>" min="0" max="30"></label>
          <label><span><b><?= e(t('تذكير المسؤول قبل الموعد')) ?></b><small><?= e(t('يصل إلى المسؤول في جرس التنبيهات قبل 3 أيام وقبل يوم من الموعد الداخلي ومن إغلاق المنافسة.')) ?></small></span><select name="rem" class="input !w-auto"><option value="0"><?= e(t('متوقف')) ?></option><option value="1"<?= $cfg['rem'] ? ' selected' : '' ?>><?= e(t('مفعّل')) ?></option></select></label>
          <button class="kwp-sv"><?= e(t('حفظ الفلاتر')) ?></button></form></div>
      <a href="<?= e(url('knowledge')) ?>" class="kwp-kb"><?= e(t('الكلمات المقترحة مأخوذة من معرفة الشركة')) ?></a>
    </div>
    <style>
      .kwp{position:fixed;inset:auto;top:50%;left:50%;transform:translate(-50%,-50%);margin:0;width:min(460px,94vw);max-height:85vh;overflow-y:auto;border-radius:16px;border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));padding:.75rem;box-shadow:0 30px 60px -20px rgb(15 42 29/.4);font-size:.8rem}
      .kwp::backdrop{background:rgb(15 42 29/.45)}
      .kwp-h{display:flex;align-items:center;gap:.4rem;margin-bottom:.4rem}.kwp-h b{font-size:.92rem;color:rgb(var(--ink-900))}
      .kwp-n{font-size:.75rem;font-weight:700;background:rgb(var(--brand-50));color:rgb(var(--brand-600));border-radius:99px;padding:0 .45rem}
      .kwp-ai{margin-inline-start:auto;display:inline-flex;align-items:center;gap:.2rem;font-size:.75rem;font-weight:600;padding:.2rem .5rem;border-radius:99px;background:#F4FEF9;color:rgb(var(--brand-600))}
      .kwp-x{width:1.7rem;height:1.7rem;border-radius:8px;display:grid;place-items:center;color:rgb(var(--ink-500))}.kwp-x:hover{background:rgb(var(--ink-100))}
      .kwp-note{display:flex;gap:.3rem;align-items:flex-start;font-size:.75rem;color:rgb(var(--ink-500));line-height:1.5;margin-bottom:.5rem}
      .kwp-add{display:flex;gap:.3rem;margin:0 0 .5rem}.kwp-add input{flex:1;min-width:0;height:2rem;border:1px solid rgb(var(--ink-200));border-radius:10px;padding:0 .6rem;font-size:.8rem;outline:none}.kwp-add input:focus{border-color:rgb(var(--brand-200))}
      .kwp-add button{width:2rem;height:2rem;border-radius:10px;display:grid;place-items:center;background:rgb(var(--brand-fill,7 130 72));color:#fff}
      .kwp-tabs{display:flex;gap:.2rem;padding:.2rem;background:rgb(var(--ink-100));border-radius:10px;margin-bottom:.5rem}
      .kwp-tabs button{flex:1;display:flex;align-items:center;justify-content:center;gap:.3rem;font-size:.75rem;font-weight:600;color:rgb(var(--ink-500));padding:.3rem;border-radius:8px}
      .kwp-tabs button.on{background:rgb(var(--surface));color:rgb(var(--brand-600));box-shadow:0 1px 3px rgb(15 42 29/.08)}.kwp-tabs i{font-style:normal;font-size:.75rem;opacity:.7}
      .kwp-list{display:flex;flex-wrap:wrap;gap:.3rem}.kwp-empty{font-size:.75rem;color:rgb(var(--ink-400))}
      .kwp-zero,.kwp-more{margin-top:.5rem}.kwp-zero summary,.kwp-more summary{cursor:pointer;font-size:.75rem;color:rgb(var(--ink-500));display:flex;align-items:center;gap:.25rem}
      .kwp-zero .kwp-list{margin-top:.4rem}
      .kwp-cfg{display:flex;flex-direction:column;gap:.4rem;margin-top:.4rem}.kwp-cfg textarea{border:1px solid rgb(var(--ink-200));border-radius:10px;padding:.4rem .6rem;font-size:.78rem}
      .kwp-cfg label{display:flex;align-items:center;justify-content:space-between;gap:.5rem;font-size:.75rem;color:rgb(var(--ink-600))}.kwp-cfg input{width:4rem;height:1.8rem;border:1px solid rgb(var(--ink-200));border-radius:8px;text-align:center}
      .kwp .kwc-save.hidden{display:none}.kwp-tabs button{white-space:nowrap}.kwp-zero summary::after{content:"";width:.4rem;height:.4rem;border:solid currentColor;border-width:0 1.5px 1.5px 0;transform:rotate(45deg) translateY(-2px);margin-inline-start:.2rem}.kwp-zero[open] summary::after{transform:rotate(225deg)}
      .kwp .kw:not(.off):not(.mine){border-color:rgb(var(--brand-200));background:rgb(var(--brand-50));color:rgb(var(--ink-800))}.kwp .kw{font-size:.76rem;padding:.2rem .6rem}.kwp .kw-n{font-size:.75rem}
      .dark .kwp .kw-n{background:rgb(255 255 255/.12);color:inherit}.dark .kwp .kwp-tabs button.on{color:rgb(var(--brand-700));background:rgb(var(--ink-200))}
      .kwp-prog{border:1px solid rgb(var(--ink-200));border-radius:12px;padding:.6rem .7rem;margin-bottom:.55rem;display:grid;gap:.5rem}.kwp-prog[hidden]{display:none}
      .kwp-prog>div{display:flex;gap:.5rem;align-items:flex-start;color:rgb(var(--ink-400));font-size:.78rem;line-height:1.5}.kwp-prog i{width:1rem;height:1rem;flex:none;margin-top:.12rem;border-radius:50%;border:2px solid rgb(var(--ink-200))}
      .kwp-prog small{display:block;font-size:.75rem;color:rgb(var(--ink-500))}.kwp-prog .now{color:rgb(var(--ink-900));font-weight:600}.kwp-prog .now i{border-color:rgb(var(--brand-600));border-top-color:transparent;animation:kwsp .8s linear infinite}
      .kwp-prog .ok{color:rgb(var(--ink-700))}.kwp-prog .ok i{border-color:rgb(var(--brand-600));background:rgb(var(--brand-fill,7 130 72));box-shadow:inset 0 0 0 2px rgb(var(--surface))}@keyframes kwsp{to{transform:rotate(1turn)}}@media (prefers-reduced-motion:reduce){.kwp-prog .now i{animation-duration:3s}}
      .kwp-sum{display:flex;gap:.4rem;align-items:flex-start;font-size:.75rem;line-height:1.6;color:rgb(var(--ink-600));background:rgb(var(--brand-50));border-radius:10px;padding:.45rem .6rem;margin-bottom:.55rem}.kwp-sum svg{flex:none;margin-top:.2rem;color:rgb(var(--brand-600))}
      .kwp-sc{font-size:.75rem;font-weight:700;color:rgb(var(--ink-700));margin:.7rem 0 .35rem}.kwp-pane>.kwp-sc:first-child{margin-top:.1rem}
      .kwp-cfg fieldset{border:0;padding:0;margin:0;min-width:0}.kwp-cfg legend,.kwp-cfg b{font-size:.8rem;font-weight:700;color:rgb(var(--ink-900));padding:0}.kwp-cfg small{display:block;font-size:.75rem;line-height:1.6;color:rgb(var(--ink-500));font-weight:400;margin:.1rem 0 .35rem}
      .kwp-cfg label.col{display:block}.kwp-cfg label.col textarea{width:100%}.kwp-co{display:flex;flex-wrap:wrap;gap:.35rem;max-height:9.5rem;overflow-y:auto}.kwp-cfg .kwp-co label{display:inline-flex;gap:0}
      .kwp-cfg .kwp-co input{position:absolute;opacity:0;width:1px;height:1px}.kwp-co span{display:inline-flex;gap:.3rem;align-items:center;padding:.25rem .6rem;border-radius:99px;border:1px solid rgb(var(--ink-200));font-size:.76rem;color:rgb(var(--ink-700));cursor:pointer}
      .kwp-co i{font-style:normal;font-size:.75rem;color:rgb(var(--ink-400))}.kwp-co input:checked+span{border-color:rgb(var(--brand-600));background:rgb(var(--brand-50));color:rgb(var(--brand-700));font-weight:600}.kwp-co input:focus-visible+span{outline:2px solid rgb(var(--brand-500));outline-offset:2px}
      .kwp-sv{align-self:flex-start;background:rgb(var(--brand-fill,7 130 72));color:#fff;font-weight:700;font-size:.78rem;border-radius:9px;padding:.42rem 1rem}
      .kwp-kb{display:block;margin-top:.6rem;font-size:.75rem;color:rgb(var(--brand-600))}
      .dark .kwp{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1)}.dark .kwp-h b{color:rgb(var(--ink-800))}.dark .kwp-tabs{background:rgb(var(--ink-100))}.dark .kwp-tabs button.on{background:rgb(var(--ink-50));color:#6ee7b7}
      .dark .kwp-add input,.dark .kwp-cfg textarea,.dark .kwp-cfg input{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.12);color:rgb(var(--ink-700))}
    .kwc-bar{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin-bottom:.4rem}.kwc-bar input[type=search]{flex:1;min-width:10rem;height:1.9rem;border:1px solid rgb(var(--ink-200));border-radius:9px;padding:0 .55rem;font-size:.78rem;outline:none}
      .kwc-tg{display:flex;align-items:center;gap:.25rem;font-size:.75rem;color:rgb(var(--ink-600))}
      .kwc-acts{display:flex;align-items:center;gap:.35rem;font-size:.75rem;color:rgb(var(--ink-600));margin-bottom:.35rem}.kwc-acts button{font-size:.75rem;font-weight:600;padding:.2rem .55rem;border-radius:8px;background:rgb(var(--ink-100));color:rgb(var(--brand-600))}.kwc-acts button:hover{background:#E2FDF0}
      .kwc-list{max-height:46vh;overflow-y:auto;border:1px solid rgb(var(--ink-100));border-radius:10px}
      .kwc-it{display:flex;align-items:center;gap:.45rem;padding:.38rem .55rem;border-bottom:1px solid rgb(var(--ink-100));cursor:pointer;font-size:.78rem}.kwc-it:hover{background:rgb(var(--ink-50))}.kwc-it span{flex:1}
      .kwc-it i{font-style:normal;font-size:.75rem;font-weight:700;color:rgb(var(--ink-900));font-variant-numeric:tabular-nums}.kwc-it i small{font-weight:500;color:rgb(var(--ink-400))}.kwc-it[data-live="0"] span{color:rgb(var(--ink-400))}
      .kwc-it input{accent-color:rgb(var(--brand-600));width:.95rem;height:.95rem}
      .kwc-save{position:sticky;bottom:0;display:flex;align-items:center;gap:.5rem;justify-content:space-between;margin-top:.45rem;padding:.45rem .55rem;border-radius:10px;background:rgb(var(--brand-50));font-size:.75rem;color:rgb(var(--brand-600))}.kwc-save button{background:rgb(var(--brand-fill,7 130 72));color:#fff;font-weight:700;border-radius:8px;padding:.3rem .8rem}
      .dark .kwc-list{border-color:rgb(255 255 255/.08)}.dark .kwc-it{border-color:rgb(255 255 255/.05)}.dark .kwc-it:hover{background:rgb(var(--ink-100))}.dark .kwc-it i{color:rgb(var(--ink-700))}.dark .kwc-bar input{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.12);color:rgb(var(--ink-700))}.dark .kwc-save{background:rgb(37 235 136/.15);color:#6ee7b7}
    .kw{display:inline-flex;align-items:center;gap:.2rem;font-size:.75rem;border-radius:9999px;padding:.15rem .5rem;border:1px solid rgb(252 211 77);background:rgb(255 251 235);color:rgb(146 64 14)}.kw.off{border-color:rgb(226 240 233);border-style:dashed;background:rgb(var(--ink-50));color:rgb(148 184 166)}.kw.off::before{content:'+';font-weight:700;margin-inline-end:.15rem}.kw:not(.off):not(.mine)::before{content:'✓';font-weight:700;margin-inline-end:.1rem;font-size:.75rem}.kw.mine{border-color:rgb(153 247 200);background:rgb(240 254 247);color:rgb(30 175 103)}.kw .kw-n{margin-inline-start:.35rem;border-radius:9999px;background:rgba(255,255,255,.8);padding:0 .35rem;font-size:.75rem;font-weight:700}.kw.zero{opacity:.55;border-style:dashed}</style>
    <script<?= csp_nz() ?>>
    (function () { var C = <?= json_encode(['csrf' => csrf_token(), 'url' => url('tenders'), 'err' => t('حصلت مشكلة.'), 'aiBusy' => t('جارٍ الاقتراح…'), 'aiBtn' => t('اقتراح'), 'del' => t('احذفها'), 'st1' => t('كلمات: %1$s · نطاقات: %2$s'), 'st2' => t('عناوين قرأناها: %1$s · كلمات أضفناها: %2$s'), 'st3' => t('منافسات راجعناها: %1$s · كلمات حذفناها: %2$s')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      function post(d) { var f = new FormData(); f.append('_csrf', C.csrf); Object.keys(d).forEach(function (k) { f.append(k, d[k]); }); return fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) { bad(j); return; } location.reload(); }).catch(function () { bad(); }); }
      function bad(j) { try { sessionStorage.removeItem('kwOpen'); } catch (e) {} if (window.fxToast) fxToast((j && j.error) || C.err, 'error'); }
      document.querySelectorAll('[data-kt]').forEach(function (t) { t.addEventListener('click', function () { document.querySelectorAll('[data-kt]').forEach(function (x) { x.classList.toggle('on', x === t); x.setAttribute('aria-selected', x === t ? 'true' : 'false'); }); document.querySelectorAll('[data-kp]').forEach(function (p) { p.classList.toggle('hidden', p.dataset.kp !== t.dataset.kt); }); }); });
      function quiet(d) { var f = new FormData(); f.append('_csrf', C.csrf); Object.keys(d).forEach(function (k) { f.append(k, d[k]); }); return fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }); }
      document.querySelectorAll('[data-kw-list]').forEach(function (l) { l.addEventListener('click', function (e) { var b = e.target.closest('[data-kw]'); if (!b) return;
        if (b.dataset.a === 'kw_del') { b.disabled = true; return quiet({ action: 'kw_del', w: b.dataset.kw }).then(function (j) { b.disabled = false; if (!j.ok) return bad(j); b.remove(); chg(-1); }).catch(function () { b.disabled = false; bad(); }); }
        var on = b.dataset.a === 'kw_on'; b.disabled = true; quiet({ action: b.dataset.a, w: b.dataset.kw }).then(function (j) { b.disabled = false; if (!j.ok) return bad(j); b.classList.toggle('off', !on); b.setAttribute('aria-pressed', on); b.dataset.a = on ? 'kw_off' : 'kw_on'; chg(on ? 1 : -1); }).catch(function () { b.disabled = false; bad(); }); }); });
      // تعديل الكلمات يظهر في اللوحة فورًا، والقائمة تتحدث مرة واحدة عند إغلاقها
      var dirtyK = false, nk = document.querySelector('.kwp-n'); function chg(d) { dirtyK = true; var x = document.getElementById('kw-dirty'); if (x) x.hidden = false; if (nk) nk.textContent = Math.max(0, (+nk.textContent || 0) + d); }
      var pop = document.getElementById('tnd-cfg'), trig = [].filter.call(document.querySelectorAll('button[popovertarget="tnd-cfg"]:not(.kwp-x)'), function (x) { return x.offsetParent; })[0];
      document.addEventListener('click', function (e) { var t = e.target.closest('button[popovertarget="tnd-cfg"]:not(.kwp-x)'); if (t) trig = t; }, true);
      function keepOpen() { try { var on = document.querySelector('[data-kt].on'); sessionStorage.setItem('kwOpen', JSON.stringify({ t: on ? on.dataset.kt : '', y: window.scrollY })); } catch (e) {} }
      function place() { if (!pop) return; pop.style.top = pop.style.left = pop.style.maxHeight = ''; } // متمركزة نص الشاشة عبر CSS زي باقي البوب أب
      if (pop) { pop.addEventListener('toggle', function (e) { if (e.newState === 'open') place(); else if (dirtyK) location.reload(); }); var db = document.querySelector('#kw-dirty button'); if (db) db.onclick = function () { pop.hidePopover(); }; addEventListener('resize', function () { if (pop.matches(':popover-open')) place(); }); addEventListener('scroll', function () { if (pop.matches(':popover-open')) place(); }, { passive: true }); }
      try { var ko = JSON.parse(sessionStorage.getItem('kwOpen') || 'null'); if (ko && pop) { sessionStorage.removeItem('kwOpen'); window.scrollTo(0, ko.y || 0); pop.showPopover(); if (ko.t) { var tb = document.querySelector('[data-kt="' + ko.t + '"]'); if (tb) tb.click(); } } } catch (e) {}
      // الإضافة والحذف كمان يرجعوا اللوحة مفتوحة
      var _post = post; post = function (d) { keepOpen(); return _post(d); };
      // الاقتراح ثلاث خطوات، ويظهر ما وجدته كل خطوة أولًا بأول
      var ai = document.getElementById('kw-ai'), prog = document.getElementById('kw-prog');
      function fill(s, a) { return s.replace(/%(\d)\$s/g, function (_, i) { return Number(a[i - 1]).toLocaleString('en'); }); }
      function suggest() {
        var run = function (n) {
          var row = prog.querySelector('[data-st="' + n + '"]'); if (row) row.className = 'now';
          return quiet({ action: 'kw_ai', step: n }).then(function (j) { if (!j.ok) throw new Error(j.error || C.err);
            if (row) { if (!j.more) row.className = 'ok'; row.querySelector('small').textContent = n === 1 ? fill(C.st1, [j.words, j.scopes]) : n === 2 ? fill(C.st2, [j.read, j.found]) : fill(C.st3, [j.checked, j.dropped]); } if (j.more) return run(n); });
        };
        return run(1).then(function () { return run(2); }).then(function () { return run(3); });
      }
      if (ai) ai.addEventListener('click', function () { if (ai.disabled) return; ai.disabled = true; ai.querySelector('span').textContent = C.aiBusy; prog.hidden = false; prog.querySelectorAll('[data-st]').forEach(function (x) { x.className = ''; x.querySelector('small').textContent = ''; });
        suggest().then(function () { setTimeout(function () { sessionStorage.setItem('kwOpen', JSON.stringify({ t: 'kw', y: window.scrollY })); location.reload(); }, 900); })
          .catch(function (e) { ai.disabled = false; ai.querySelector('span').textContent = C.aiBtn; prog.hidden = true; if (window.fxToast) fxToast(e && e.message && !/JSON|fetch/i.test(e.message) ? e.message : C.err, 'error'); }); });
      var old = document.getElementById('kw-old'); if (old) old.querySelector('button').addEventListener('click', function () { old.remove(); if (pop && !pop.matches(':popover-open')) pop.showPopover(); if (ai) ai.click(); });
      var fa = document.getElementById('kw-add'); if (fa) fa.addEventListener('submit', function (e) { e.preventDefault(); var w = fa.w.value.trim(); if (!w || fa.busy) return; fa.busy = 1; quiet({ action: 'kw_add', w: w }).then(function (j) { fa.busy = 0; if (!j.ok) return bad(j); fa.w.value = ''; fa.w.focus();
        var box = document.querySelector('[data-kp="mine"] [data-kw-list]'), em = box && box.querySelector('.kwp-empty'); if (em) em.remove();
        Object.keys(j.n || {}).forEach(function (k) { var old = [].filter.call(document.querySelectorAll('[data-kw]'), function (x) { return x.dataset.kw === k; })[0]; if (old) { if (old.classList.contains('off')) { old.classList.remove('off'); old.setAttribute('aria-pressed', 'true'); old.dataset.a = 'kw_off'; chg(1); } return; } if (!box) return;
          var b = document.createElement('button'), n = document.createElement('span'); b.type = 'button'; b.className = 'kw mine' + (j.n[k] ? '' : ' zero'); b.dataset.kw = k; b.dataset.a = 'kw_del'; b.title = C.del; b.setAttribute('aria-pressed', 'true'); n.className = 'kw-n'; n.textContent = j.n[k]; b.append(k, n, ' ×'); box.prepend(b); chg(1); });
        var tb = document.querySelector('[data-kt="mine"]'); if (tb) tb.click(); }).catch(function () { fa.busy = 0; bad(); }); });
      // كتالوج النشاطات: دوّر، فلتر، حدد الكل/الغي، وبعدين حفظ واحد
      (function () { var pane = document.querySelector('[data-kp="act"]'); if (!pane) return; var q = pane.querySelector('[data-kwc-q]'), live = pane.querySelector('[data-kwc-live]'), its = [].slice.call(pane.querySelectorAll('[data-kwc-it]')),
          save = pane.querySelector('[data-kwc-save]'), dirty = pane.querySelector('[data-kwc-dirty]'), onN = pane.querySelector('[data-kwc-on]'), L = <?= json_encode(['ch' => t('%s تغيير'), 'busy' => t('جارٍ الحفظ…')], JSON_UNESCAPED_UNICODE) ?>;
        its.forEach(function (it) { var c = it.querySelector('input'); c.dataset.was = c.checked ? '1' : '0'; });
        function vis(it) { var s = (q.value || '').trim().toLowerCase(); return (!live.checked || it.dataset.live === '1') && (!s || it.dataset.q.indexOf(s) >= 0); }
        function paint() { var ch = 0, on = 0; its.forEach(function (it) { it.style.display = vis(it) ? '' : 'none'; var c = it.querySelector('input'); if (c.checked) on++; if ((c.checked ? '1' : '0') !== c.dataset.was) ch++; });
          onN.textContent = on; save.classList.toggle('hidden', !ch); dirty.textContent = L.ch.replace('%s', ch); }
        q.addEventListener('input', paint); live.addEventListener('change', paint); pane.addEventListener('change', function (e) { if (e.target.closest('[data-kwc-it]')) paint(); });
        pane.querySelectorAll('[data-kwc-all]').forEach(function (b) { b.addEventListener('click', function () { var v = b.dataset.kwcAll === '1'; its.forEach(function (it) { if (it.style.display !== 'none') it.querySelector('input').checked = v; }); paint(); }); });
        pane.querySelector('[data-kwc-apply]').addEventListener('click', function () { var add = [], rem = []; its.forEach(function (it) { var c = it.querySelector('input'); if ((c.checked ? '1' : '0') === c.dataset.was) return; (c.checked ? add : rem).push(c.value); });
          var sb = this, st = sb.textContent, ok = function (j) { if (!j.ok) throw j; }; sb.disabled = true; sb.textContent = L.busy; var p = Promise.resolve(); if (add.length) p = p.then(function () { return quiet({ action: 'kw_bulk', on: '1', ws: JSON.stringify(add) }).then(ok); });
          if (rem.length) p = p.then(function () { return quiet({ action: 'kw_bulk', on: '0', ws: JSON.stringify(rem) }).then(ok); }); p.then(function () { keepOpen(); location.reload(); }).catch(function (j) { sb.disabled = false; sb.textContent = st; bad(j); if (j && j.partial) setTimeout(function () { keepOpen(); location.reload(); }, 2500); }); });
        paint(); })();
      var fc = document.getElementById('kw-cfg'); if (fc) fc.addEventListener('submit', function (e) { e.preventDefault(); var f = new FormData(fc); f.append('_csrf', C.csrf); f.append('action', 'cfg'); fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (!j.ok) return bad(j); keepOpen(); location.reload(); }).catch(function () { bad(); }); });
    })();
    </script>
    <?php endif; ?>

    <?php if (is_ws_owner()): ?>
    <div id="tnd-src-dlg" popover class="tnd-srcp" data-pop-center role="dialog" aria-labelledby="srcp-t">
      <div class="tnd-srcp-h"><span class="tnd-srcp-ic"><?= ui_icon('refresh', 'w-5 h-5') ?></span>
        <div class="min-w-0"><b id="srcp-t"><?= e(t('تحديث المنافسات')) ?></b><small><?= e(t('حدّث كل المصادر معًا، أو دولة واحدة.')) ?></small></div>
        <button type="button" class="tnd-srcp-x" popovertarget="tnd-src-dlg" popovertargetaction="hide" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button></div>
      <button type="button" class="tnd-srcp-all js-tnd-refresh"><?= ui_icon('refresh', 'w-4 h-4') ?><span><?= e(t('تحديث الكل')) ?></span></button>
      <div class="tnd-srcp-sep"><span><?= e(t('أو اختر دولة')) ?></span></div>
      <div class="tnd-srcp-b">
        <?php
          $shortName = ['etimad' => t('اعتماد'), 'tanafos' => t('تنافُس'), 'forsah' => t('فُرصة'), 'bahrain' => t('مجلس المناقصات'), 'uae' => 'Tenders Arabia', 'qatar' => 'Tenders Arabia', 'kuwait' => 'Tenders Arabia', 'oman' => 'Tenders Arabia'];
          $byCo = []; $multi = [];
          foreach (tnd_sources_on() as $key => $src) {
            if (!empty($src['multi'])) { $multi[$key] = $src; continue; }
            $c = strtoupper((string)$src['country']); $byCo[$c][] = $shortName[$key] ?? $src['name'];
          }
          if (function_exists('tndf_list')) foreach (tndf_list() as $f) if (empty($f['paused'])) foreach (array_merge([(string)$f['co']], (array)($f['cos'] ?? [])) as $c) { $c = strtoupper($c); if (strlen($c) === 2) $byCo[$c][] = (string)$f['name']; }
          foreach ($byCo as $code => $names): ?>
        <button type="button" class="tnd-src js-tnd-src" data-co="<?= e($code) ?>">
          <?= tnd_flag_svg($code) ?>
          <b><?= e(tnd_country_name($code, false)) ?></b><small><?= e(implode(' · ', array_unique($names))) ?></small>
        </button>
        <?php endforeach; foreach ($multi as $key => $src): ?>
        <button type="button" class="tnd-src js-tnd-src" data-src="<?= e($key) ?>">
          <span class="tnd-flag tnd-flag-gl"><?= ui_icon('globe', 'w-6 h-6') ?></span>
          <b><?= e(t('كل دول الخليج')) ?></b><small><?= e($src['name']) ?></small>
        </button>
        <?php endforeach; ?>
      </div>
    </div>
    <style>
      .tnd-srcp{position:fixed!important;inset:auto!important;top:50%!important;left:50%!important;right:auto!important;bottom:auto!important;transform:translate(-50%,-50%)!important;margin:0;width:min(760px,94vw);max-height:88vh;overflow:auto;border:1px solid rgb(var(--ink-200));border-radius:20px;background:rgb(var(--surface));padding:1.1rem;box-shadow:0 30px 60px -20px rgb(15 42 29/.4)}
      .tnd-srcp::backdrop{background:rgb(15 42 29/.45)}
      .tnd-srcp-h{display:flex;align-items:center;gap:.6rem;margin-bottom:.9rem}
      .tnd-srcp-ic{display:grid;place-items:center;width:2.5rem;height:2.5rem;border-radius:12px;background:rgb(var(--brand-50));color:rgb(var(--brand-600));flex:none}
      .tnd-srcp-h b{display:block;font-size:1.05rem;color:rgb(var(--ink-900));line-height:1.3}.tnd-srcp-h small{display:block;font-size:.78rem;color:rgb(var(--ink-500));line-height:1.4}
      .tnd-srcp-x{margin-inline-start:auto;flex:none;width:1.9rem;height:1.9rem;border-radius:9px;display:grid;place-items:center;color:rgb(var(--ink-500))}.tnd-srcp-x:hover{background:rgb(var(--ink-100))}
      .tnd-srcp-all{display:flex;align-items:center;justify-content:center;gap:.5rem;width:100%;padding:.8rem;border-radius:14px;background:rgb(var(--brand-fill,7 130 72));color:#fff;font-weight:700;font-size:.95rem;transition:.15s}.tnd-srcp-all:hover{background:rgb(var(--brand-fill,7 130 72))}
      .tnd-srcp-sep{display:flex;align-items:center;gap:.6rem;margin:1rem 0 .75rem;font-size:.75rem;color:rgb(var(--ink-400))}.tnd-srcp-sep::before,.tnd-srcp-sep::after{content:"";flex:1;height:1px;background:rgb(var(--ink-200))}
      .tnd-srcp-b{display:grid;grid-template-columns:repeat(4,1fr);gap:.6rem}@media(max-width:640px){.tnd-srcp-b{grid-template-columns:repeat(3,1fr)}}@media(max-width:440px){.tnd-srcp-b{grid-template-columns:repeat(2,1fr)}}
      .tnd-src{display:flex;flex-direction:column;align-items:center;gap:.35rem;padding:.9rem .5rem .75rem;border:1px solid rgb(var(--ink-200));border-radius:16px;background:rgb(var(--surface));text-align:center;transition:.15s}
      .tnd-src:hover{border-color:rgb(var(--brand-200));background:rgb(var(--ink-50));transform:translateY(-2px);box-shadow:0 10px 24px -14px rgb(37 235 136/.45)}.tnd-src[disabled]{opacity:.55;pointer-events:none}
      .tnd-src b{font-size:.9rem;color:rgb(var(--ink-900));line-height:1.2}.tnd-src small{font-size:.75rem;color:rgb(var(--ink-500));line-height:1.3}
      .tnd-flag{width:3rem;height:2rem;border-radius:6px;box-shadow:0 0 0 1px rgb(15 42 29/.12);flex:none;overflow:hidden}
      .tnd-flag-gl{display:grid;place-items:center;background:rgb(var(--brand-50));color:rgb(var(--brand-600));box-shadow:none}
      .dark .tnd-srcp{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1)}.dark .tnd-srcp-h b,.dark .tnd-src b{color:rgb(var(--ink-800))}
      .dark .tnd-src{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1)}.dark .tnd-src:hover{background:rgb(var(--ink-100))}.dark .tnd-srcp-ic,.dark .tnd-flag-gl{background:rgb(37 235 136/.15);color:#6ee7b7}
    </style>
    <?php endif; ?>

    <?php $L = tw_stages() + ['hidden' => t('مخفية')]; $fits = tnd_fits($rows); $wOwn = []; foreach ($wk as $w0) if ($w0[5]) $wOwn[(int)$w0[5]] = $w0[0]; asort($wOwn); $wOwn = array_diff_key($wOwn, [$me => 1]); ?>
    <div id="tnd" data-mk>

      <!-- التنبيهات -->
      <div class="tnd-notes">
        <?php if (!$h['active']): ?>
          <div class="tnd-note"><?= ui_icon('refresh', 'w-5 h-5') ?><span class="flex-1"><?= e(t('لم تصل منافسات بعد. تُحدَّث تلقائيًّا، ويمكنك الضغط على «تحديث» الآن.')) ?></span>
            <?php if (is_ws_owner()): ?><button type="button" class="btn-primary !py-1.5 !text-xs" popovertarget="tnd-src-dlg"><span><?= e(t('تحديث')) ?></span></button><?php else: ?><span class="text-xs text-ink-400"><?= e(t('اطلب من صاحب الشركة يحدّثها.')) ?></span><?php endif; ?></div>
        <?php endif; ?>
        <?php if (!$cfg['words']): ?>
          <div class="tnd-note"><?= ui_icon('id', 'w-5 h-5') ?><span class="flex-1"><?= e(t('معرفة الشركة مفيهاش مجال ولا خدمات لسه، فمش عارفين ندوّر على إيه. كمّل "عن الشركة" و"الخدمات".')) ?></span>
            <a href="<?= e(url('knowledge')) ?>" class="btn-primary !py-1.5 !text-xs"><?= e(t('معرفة الشركة')) ?></a></div>
        <?php endif; ?>
        <?php $kwNo = !$ai['keywords'] && !$ai['activities']; if ($mgr && tnd_ai_on() && tnd_activities(1) && ($kwNo || !tnd_ai_fresh($ai))): // لا يعمل الاقتراح إلا بضغطة ?>
          <div class="tnd-note" id="kw-old"><?= ui_icon('spark', 'w-5 h-5') ?><span class="flex-1"><?= e($kwNo ? t('لم نقترح كلمات بحث لشركتك بعد. نقرأ خدماتك ونقترح كلمات تجلب منافسات تناسبك.') : t('الكلمات المقترحة قديمة: تغيّرت معرفة الشركة بعد آخر اقتراح.')) ?></span>
            <button type="button" class="btn-primary !py-1.5 !text-xs"><?= e($kwNo ? t('اقترح كلمات') : t('حدّث الكلمات')) ?></button></div>
        <?php endif; ?>
        <?php if ($h['stale'] && $h['age'] !== null): ?><div class="tnd-note tnd-note-warn"><?= ui_icon('timer', 'w-5 h-5') ?><span class="flex-1"><?= e(t('البيانات متأخرة: آخر تحديث %s.', $ago($h['age']))) ?></span></div><?php endif; ?>
      </div>

      <!-- التخطيط: شريط جانبي + المحتوى -->
      <?php $stats = [['match', 'match=1', t('تناسبك'), $counts['match'], 'spark'], ['soon', 'soon=1', t('تنتهي خلال 3 أيام'), $counts['soon'], 'timer'],
          ['fav', 'mark=fav', t('المحفوظة'), $counts['fav'], 'star'], ['applied', 'mark=applied', t('قدّمت عليها'), $counts['applied'], 'check'],
          ['mine', 'mine=1', t('المسندة إليّ'), $counts['mine'], 'id'], ['work', 'mark=study|mark=prep', t('نعمل عليها'), $counts['work'], 'pencil'], ['fin', 'mark=won|mark=lost', t('ظهرت نتيجتها'), $counts['fin'], 'trophy'],
          ['all', 'act=1', t('نشطة بموعد معلن'), $counts['all'], 'file'], ['nodl', 'nodl=1', t('بلا موعد معلن'), $counts['nodl'], 'calendar'], ['eval', 'ev=1', t('تحت التقييم'), $counts['eval'], 'timer'], ['res', 'res=1', t('عُرف المتقدمون'), $counts['res'], 'users'], ['hidden', 'mark=hidden', t('المخفية'), $counts['hidden'], 'x']]; $on0 = $counts['match'] ? 'match' : 'all'; ?>
      <div class="ui-kpis" id="tnd-kpis"><?php foreach (array_slice($stats, 0, 4) as $i => [$k, , $l, $n, $ic]): ?><button type="button" class="ui-kpi<?= $k === $on0 ? ' on' : '' ?>" aria-pressed="<?= $k === $on0 ? 'true' : 'false' ?>" data-k="<?= $i ?>"><span><?= e($l) ?></span><b><?= number_format($n) ?></b></button><?php endforeach; ?></div>
      <div class="tnd-shell">
        <!-- ======= الشريط الجانبي ======= -->
        <aside class="tnd-side">
          <div class="tnd-side-grp">
            <div class="tnd-side-t"><?= e(t('الحالة')) ?></div>
            <div class="tnd-status">
              <?php foreach ($stats as $i => [$k, $test, $l, $n, $ic]): ?><?php if ($k === 'fav'): ?><hr class="tnd-sep"><?php endif; ?>
                <button type="button" class="tnd-st tnd-st-<?= $k ?><?= $i < 4 ? ' tnd-st-dup' : '' ?><?= $k === $on0 ? ' mk-on' : '' ?>" data-mk-stat="<?= $k ?>" data-mk-test="<?= e($test) ?>" aria-pressed="<?= $k === $on0 ? 'true' : 'false' ?>">
                  <span class="tnd-st-ic"><?= ui_icon($ic, 'w-4 h-4') ?></span><span class="tnd-st-l"><?= e($l) ?></span><b class="tnd-st-n" data-cnt="<?= $k ?>"<?php if ($k === 'eval'): ?> data-n0="<?= (int)$n ?>"<?php endif; ?>><?= number_format($n) ?></b>
                </button>
              <?php endforeach; ?>
            </div>
          </div>
          <button type="button" class="tnd-fb" id="tnd-fb" aria-expanded="false"><?= ui_icon('sliders', 'w-4 h-4') ?><span><?= e(t('تصفية وترتيب')) ?></span><b hidden></b></button>
          <div class="tnd-side-grp" id="tnd-ss"><div class="tnd-side-t"><?= e(t('بحث محفوظ')) ?></div><ul id="ss-l"></ul><button type="button" class="link text-sm" id="ss-add"><?= e(t('احفظ البحث الحالي')) ?></button>
            <form id="ss-f" class="tw-f" data-no-ajax hidden><input class="input" maxlength="60" dir="auto" aria-label="<?= e(t('اسم البحث')) ?>" placeholder="<?= e(t('اسم البحث')) ?>"><button class="btn-ghost"><?= e(t('حفظ')) ?></button></form></div>
          <?php if ($ix): ?><div class="tnd-ix" id="tnd-ix" data-ids="<?= e(implode(',', $ix[0])) ?>"><span><small><?= e($ixNew ? t('من التنبيه') : t('من مركز المؤشرات')) ?></small><b><?= e($ix[1]) ?></b></span><button type="button" data-ix-x aria-label="<?= e(t('إلغاء هذا المرشح')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button></div><?php endif; ?>
          <?php if (count($facets['src']) > 1 || count($facets['co']) > 1 || $facets['rg'] || $facets['act'] || $facets['agc'] || $facets['typ']): ?>
          <div class="tnd-side-grp">
            <div class="tnd-side-t"><?= e(t('تصفية')) ?><button type="button" class="tnd-fac-clear hidden" data-f-clear><?= ui_icon('x', 'w-3.5 h-3.5') ?><?= e(t('مسح')) ?></button></div>
            <div class="tnd-facets">
              <?php $fsel = function (string $id, string $all, array $opts, string $icon) use ($tr, $facets) {
                  if (!$opts) return;
                  echo '<label class="tnd-fac"><span class="tnd-fac-ic">' . ui_icon($icon, 'w-4 h-4') . '</span><select data-f="' . e($id) . '" aria-label="' . e($all) . '"><option value="">' . e($all) . '</option>';
                  foreach ($opts as $v => $n) echo '<option value="' . e((string)$v) . '">' . e(mb_strimwidth($tr((string)$v), 0, 48, '…')) . ' (' . number_format($n) . ')</option>';
                  if ($id === 'agc' && ($xg = count($facets['agc']) - count($opts)) > 0) echo '<option disabled>' . e(t('وجهات أخرى (%s): ابحث عنها بالاسم', number_format($xg))) . '</option>';
                  echo '</select></label>';
              };
              $srcName = ['etimad' => t('اعتماد'), 'tanafos' => t('تنافُس'), 'forsah' => t('فُرصة'), 'bahrain' => t('مجلس المناقصات (البحرين)'), 'uae' => t('الإمارات (Tenders Arabia)'), 'qatar' => t('قطر (Tenders Arabia)'), 'kuwait' => t('الكويت (Tenders Arabia)'), 'oman' => t('عُمان (Tenders Arabia)')];
              if (count($facets['src']) > 1) {
                  echo '<label class="tnd-fac"><span class="tnd-fac-ic">' . ui_icon('refresh', 'w-4 h-4') . '</span><select data-f="src" aria-label="' . e(t('المصدر')) . '"><option value="">' . e(t('كل المصادر')) . '</option>';
                  // المصادر مجمّعة تحت دولها، والاسم بلا تكرار الدولة
                  $sg = []; foreach ($facets['src'] as $sk => $n) { $cc = array_keys($srcCo[$sk] ?? []); $sg[count($cc) === 1 ? $cc[0] : ''][$sk] = $n; } uasort($sg, function ($a, $b) { return array_sum($b) <=> array_sum($a); });
                  foreach ($sg as $cc => $ls) { $cn = $cc === '' ? t('أكثر من دولة') : tnd_country_name((string)$cc, false); echo '<optgroup label="' . e($cn) . '">'; foreach ($ls as $sk => $n) echo '<option value="' . e((string)$sk) . '">' . e(str_replace(' (' . $cn . ')', '', tnd_src_label((string)$sk))) . ' (' . number_format($n) . ')</option>'; echo '</optgroup>'; }
                  echo '</select></label>';
              }
              if (count($facets['co']) > 1) {
                  echo '<label class="tnd-fac"><span class="tnd-fac-ic">' . ui_icon('globe', 'w-4 h-4') . '</span><select data-f="co" aria-label="' . e(t('الدولة')) . '"><option value="">' . e(t('كل الدول')) . '</option>';
                  foreach ($facets['co'] as $code => $n) echo '<option value="' . e((string)$code) . '">' . e(tnd_country_name((string)$code, false)) . ' (' . number_format($n) . ')</option>';
                  echo '</select></label>';
              }
              $fsel('rg', t('كل المناطق'), $facets['rg'], 'pin');
              $fsel('act', t('كل النشاطات'), $facets['act'], 'spark');
              $fsel('typ', t('كل الأنواع'), $facets['typ'], 'file');
              $fsel('agc', t('كل الجهات'), array_slice($facets['agc'], 0, 300, true), 'id'); ?>
              <?php if ($wk): ?><label class="tnd-fac"><span class="tnd-fac-ic"><?= ui_icon('users', 'w-4 h-4') ?></span><select data-f="own" aria-label="<?= e(t('المسؤول')) ?>">
                <option value=""><?= e(t('أي مسؤول')) ?></option><option value="late"><?= e(t('متأخرة عن موعدها الداخلي')) ?></option><option value="none"><?= e(t('بلا مسؤول')) ?></option><option value="<?= $me ?>"><?= e(t('أنا')) ?></option>
                <?php foreach ($wOwn as $oi => $on): ?><option value="<?= (int)$oi ?>"><?= e($on) ?></option><?php endforeach; ?></select></label><?php endif; ?>
              <label class="tnd-fac"><span class="tnd-fac-ic"><?= ui_icon('timer', 'w-4 h-4') ?></span><select data-f="dl" aria-label="<?= e(t('الموعد')) ?>">
                <option value=""><?= e(t('أي موعد')) ?></option><option value="3"><?= e(t('تنتهي خلال 3 أيام')) ?></option>
                <option value="7"><?= e(t('خلال أسبوع')) ?></option><option value="30"><?= e(t('خلال شهر')) ?></option><option value="ended"><?= e(t('منتهية')) ?></option>
              </select></label>
              <div class="tnd-rng" role="group" aria-label="<?= e(t('الموعد بين تاريخين')) ?>"><label><span><?= e(t('الموعد من')) ?></span><input type="date" data-f="df"></label><label><span><?= e(t('إلى')) ?></span><input type="date" data-f="dt"></label></div>
              <label class="tnd-rng tnd-rng1" title="<?= e(t('بعملة المنافسة نفسها. ما لم يُعلن سعر كراسته لا يظهر.')) ?>"><span><?= e(t('أقصى سعر للكراسة')) ?></span><input type="number" min="0" step="1" inputmode="numeric" data-f="bk" dir="ltr"></label>
            </div>
          </div>
          <?php endif; ?>
        </aside>

        <!-- ======= المحتوى ======= -->
        <div class="tnd-main">
          <div class="tnd-tools">
            <label class="tnd-search"><?= ui_icon('search') ?><input type="search" data-mk-q aria-label="<?= e(t('ابحث في المنافسات')) ?>" placeholder="<?= e(t('اسم المنافسة، الجهة، النشاط، الرقم المرجعي…')) ?>"><kbd>/</kbd></label>
            <span class="tnd-shown" title="<?= e(t('المعروض الآن من إجمالي المنافسات')) ?>"><em><?= e(t('المعروض')) ?></em> <span data-mk-shown data-total="<?= $total ?>"><?= number_format($counts[$on0]) . ' / ' . number_format($total) ?></span></span>
            <span class="tnd-sort">
              <span class="tnd-sort-l"><?= e(t('ترتيب')) ?></span>
              <button type="button" class="tnd-sort-b" data-mk-sort="dl" data-dir="asc"><?= e(t('الموعد')) ?></button>
              <?php if ($wk): ?><button type="button" class="tnd-sort-b" data-mk-sort="wk"><?= e(t('الموعد الداخلي')) ?></button><?php endif; ?>
              <?php if ($fits): ?><button type="button" class="tnd-sort-b" data-mk-sort="fit"><?= e(t('الملاءمة')) ?></button><?php endif; ?>
              <button type="button" class="tnd-sort-b" data-mk-sort="name"><?= e(t('الاسم')) ?></button>
              <button type="button" class="tnd-sort-b" data-mk-sort="bk"><?= e(t('الكراسة')) ?></button>
            </span>
            <span class="tnd-tools-sp"></span>
            <span class="tnd-vw" role="group" aria-label="<?= e(t('طريقة العرض')) ?>"><button type="button" data-vw="cards" aria-pressed="true" title="<?= e(t('بطاقات')) ?>" aria-label="<?= e(t('بطاقات')) ?>"><?= ui_icon('grid', 'w-4 h-4') ?></button><button type="button" data-vw="list" aria-pressed="false" title="<?= e(t('قائمة مضغوطة')) ?>" aria-label="<?= e(t('قائمة مضغوطة')) ?>"><?= ui_icon('list', 'w-4 h-4') ?></button></span>
            <button type="button" class="tnd-hbtn" id="tnd-csv" title="<?= e(t('ملف CSV بالنتائج المعروضة بعد التصفية')) ?>"><?= ui_icon('download', 'w-4 h-4') ?><span><?= e(t('تصدير')) ?></span></button>
            <?php if ($mgr): ?><button type="button" popovertarget="tnd-cfg" class="tnd-hbtn"><?= ui_icon('sliders', 'w-4 h-4') ?><span><?= e(t('كلمات البحث')) ?></span><?= $cfg['words'] ? '<em>' . count($cfg['words']) . '</em>' : '' ?></button><?php endif; ?>
            <?php if (is_ws_owner() && $h['active']): // بلا منافسات: الزر في التنبيه أعلاه ?><button type="button" class="tnd-hbtn tnd-hbtn-pri" popovertarget="tnd-src-dlg"><?= ui_icon('refresh', 'w-4 h-4') ?><span><?= e(t('تحديث')) ?></span></button><?php endif; ?>
            <span class="tnd-upd"<?= tnd_pull_age() === null ? ' style="display:none"' : '' ?> title="<?= e(t('آخر تحديث')) ?>"><?= ui_icon('timer', 'w-3.5 h-3.5') ?><span data-tnd-ago><?= e(tnd_pull_age() === null ? t('لسه ماوصلش بيانات') : t('آخر تحديث %s', $ago(tnd_pull_age()))) ?></span></span>
          </div>

          <div class="tnd-cards" data-mk-body>
            <?php for ($i = 0; $i < 6; $i++): ?><div class="t-card tnd-sk" aria-hidden="true"><i></i><i></i><i></i><i></i></div><?php endfor; ?>
            <?php // حل جذري للسرعة: بدل 6000 كارت HTML، بنبعت بيانات مضغوطة والمتصفح بيرسم الكروت الظاهرة بس
              $D = []; $flags = []; $ED = [];
              $today0 = strtotime(fmt_date(date('Y-m-d H:i:s'), 'Y-m-d'));
              foreach ($rows as $t) { $left = $t['deadline'] ? (strtotime($t['deadline']) - time()) : null; $d = $left === null ? null : (int)round((strtotime(fmt_date($t['deadline'], 'Y-m-d')) - $today0) / 86400); if ($d !== null) $d = $left > 0 ? max(0, $d) : min(0, $d); $act = $left === null || $left > 0; $ev = !$act && $left > -86400 * TND_EVAL_DAYS;
                $dlTxt = tnd_dl_txt($t['deadline']); $co = strtoupper(trim((string)($t['country'] ?? 'SA'))) ?: 'SA';
                $bk = $t['booklet'] === null ? '' : ((float)$t['booklet'] > 0 ? number_format((float)$t['booklet']) . ' ' . tnd_cur(tnd_co_cur($co)) : t('مجانًا')); if (!isset($flags[$co])) $flags[$co] = [tnd_flag_svg($co, 't-flag'), tnd_country_name($co, false)];
                $hid = $t['mark'] === 'hidden';
                $D[] = [(int)$t['id'], (string)$t['name'], (string)$t['agency'], (string)$t['branch'], trim((string)($t['region'] ?? '')), trim((string)$t['activity']), (string)$t['type'], (string)$t['ref'],
                  $bk, $dlTxt, $t['inquiry_at'] ? fmt_date($t['inquiry_at'], 'd/m/Y') : '', $t['published_at'] ? fmt_date($t['published_at'], 'd/m/Y') : '', tnd_src_url($t), array_values($t['hits']),
                  !empty($t['lead_id']) ? url('prospects', ['lead' => (int)$t['lead_id']]) : '', $d, (string)$t['mark'], $act ? 1 : 0, $ev ? 1 : 0, strtotime($t['first_seen']) > time() - 86400 ? 1 : 0,
                  $left === null ? 0 : strtotime($t['deadline']), (float)$t['booklet'], trim((string)($t['src'] ?? '')), $co, tnd_act_group((string)$t['activity']), (int)($t['bids_n'] ?? 0), (int)($t['bids_st'] ?? 0), $EN ? ($EN[trim((string)$t['name'])] ?? 0) : 0, 0, $t['also'] ?? [], $fits[(int)$t['id']] ?? 0, $wk[(int)$t['id']] ?? 0];
                if ($EN) foreach (array_merge([$t['agency'], $t['branch'], $t['region'] ?? '', $t['activity'], $t['type']], array_values($t['hits'])) as $v) { $v = (string)$v; $k = $EN[$v] ?? $EN[trim($v)] ?? ''; if ($k !== '') { $ED[$v] = $k; $ED[trim($v)] = $k; } } }
              $dict = [2 => [], 3 => [], 5 => [], 6 => [], 24 => []]; $dix = $dict; $upre = []; $upx = [];
              foreach ($D as &$r0) {
                  foreach ($dict as $k => $_) { $v = (string)$r0[$k]; if (!isset($dix[$k][$v])) { $dix[$k][$v] = count($dict[$k]); $dict[$k][] = $v; } $r0[$k] = $dix[$k][$v]; }
                  $u = (string)$r0[12]; $pp = ''; if (preg_match('~^(.*[/?=])[^/?=]+/?$~', $u, $mm)) $pp = $mm[1];
                  if (!isset($upx[$pp])) { if (count($upre) < 400) { $upx[$pp] = count($upre); $upre[] = $pp; } else $pp = ''; }
                  $r0[12] = ($pp === '' ? '' : $upx[$pp]) . '|' . substr($u, strlen($pp));
              } unset($r0);
              // الصفحة تحمل ما يطابق كلمات الشركة وما علّمه المستخدم فقط، والباقي يُجلب بعد ظهورها على دفعات
              $restTk = []; $restL = []; $restN = 0; $ord = array_keys($D);
              if (count($D) > 400) {
                  $in = []; $out = [];
                  foreach ($D as $i0 => $r0) { if (($r0[13] && $r0[17] && $r0[16] !== 'hidden') || ($r0[16] !== '' && $r0[16] !== 'hidden') || !empty($r0[31]) || $r0[0] === $openId || isset($ixIn[$r0[0]])) $in[] = $i0; else $out[] = $i0; }
                  if (count($in) > 250) { $keep = array_slice($in, 0, 250); foreach (array_slice($in, 250) as $i0) if ($D[$i0][0] === $openId) $keep[] = $i0; else $out[] = $i0; $in = $keep; sort($out); } // شركة تطابقها آلاف المنافسات: الأقرب موعدًا أولًا، والباقي مع الدفعات
                  if (count($in) < 60) { $take = []; foreach ($out as $x => $i0) { if ($D[$i0][17] && $D[$i0][16] !== 'hidden') { $take[] = $i0; unset($out[$x]); if (count($in) + count($take) >= 120) break; } } $in = array_merge($in, $take); sort($in); $out = array_values($out); }
                  $dir = sys_get_temp_dir() . '/aipush_tnd'; if (!is_dir($dir)) @mkdir($dir, 0700, true);
                  if (is_dir($dir) && is_writable($dir)) {
                      foreach ((array)glob($dir . '/*.json') as $old) if (@filemtime($old) < time() - 7200) @unlink($old);
                      $pre0 = $dir . '/' . (int)(current_user()['id'] ?? 0) . '_' . (int)ws('id') . '_'; $okW = true;
                      $lt = []; $nw = []; foreach ($out as $i0) { $r0 = $D[$i0]; if ($r0[18] && $r0[16] === '' && !($r0[25] && $r0[13])) $lt[] = $i0; else $nw[] = $i0; } // «تحت التقييم»: لا تُجلب حتى يفتحها المستخدم
                      foreach (array_merge(array_chunk($nw, 1500), $lt ? array_merge([null], array_chunk($lt, 1500)) : []) as $ch) { if ($ch === null) { $restL = null; continue; } $rr = []; foreach ($ch as $i0) $rr[] = $D[$i0];
                          $js = json_encode(['ok' => true, 'o' => $ch, 'r' => $rr], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); $hk = substr(hash('sha256', $js), 0, 24); if ($restL === null || $restL) $restL[] = $hk; else $restTk[] = $hk; if (is_file($pre0 . $hk . '.json') ? !@touch($pre0 . $hk . '.json') : @file_put_contents($pre0 . $hk . '.json', $js, LOCK_EX) === false) { $okW = false; break; } }
                      $restL = $restL ?: []; $restN = count($restTk);
                      if ($okW) { $D2 = []; foreach ($in as $i0) $D2[] = $D[$i0]; $D = $D2; $ord = $in; } else { $restTk = $restL = []; $restN = 0; }
                  }
              }
              $srcL = []; foreach (array_keys($facets['src']) as $sk0) $srcL[$sk0] = tnd_src_label((string)$sk0);
              $crmOk = module_enabled('crm') && can('crm.view');
              $TC = ['me' => $me, 'day' => date('Y-m-d', $today0), 'flags' => $flags, 'crm' => $crmOk, 'tr' => lang() === 'en' && tnd_ai_on(), 'ic' => ['star' => ui_icon('star', 'w-4 h-4'), 'check' => ui_icon('check', 'w-4 h-4'), 'up' => ui_icon('user_plus', 'w-4 h-4'), 'x' => ui_icon('x', 'w-4 h-4'), 'users' => ui_icon('users', 'w-3 h-3'), 'link' => ui_icon('link', 'w-3.5 h-3.5'), 'id' => ui_icon('id', 'w-3.5 h-3.5'), 'spark' => ui_icon('spark', 'w-3 h-3'), 'file' => ui_icon('file', 'w-3 h-3')],
                'L' => ['also' => t('منشورة أيضًا في:'), 'bidN' => t('%s شركات متقدمة'), 'bid1' => t('متقدم واحد'), 'bid2' => t('شركتان متقدمتان'), 'bidM' => t('%s شركة متقدمة'), 'won' => t('تمّت الترسية'), 'opened' => t('فُتحت العروض'), 'eval' => t('تحت التقييم'), 'ended' => t('انتهت'), 'nodl' => t('بلا موعد معلن'), 'today' => t('اليوم'), 'd1' => t('يوم واحد'), 'd2' => t('يومان'), 'dN' => t('%s أيام'), 'dM' => t('%s يومًا'), 'new' => t('جديدة'), 'booklet' => t('الكراسة'), 'fav' => t('احفظ'), 'applied' => t('قدّمت عليها'), 'deal' => t('حوّلها لصفقة في العملاء'), 'hidden' => t('مش مناسبة'), 'src' => t('المصدر'), 'open' => t('افتحها في المصدر'), 'sel' => t('تحديد'), 'stg' => tw_stages(), 'fit' => t('ملاءمتها لشركتك'), 'own' => t('المسؤول'), 'due' => t('الموعد الداخلي'), 'tsk' => t('المهام'), 'late' => t('متأخر'), 'unhide' => t('إظهارها من جديد'), 'openD' => t('عرض التفاصيل')], 'mgr' => $mgr]; ?>
            <script type="application/json" id="tnd-data"><?= str_replace('</', '<\/', json_encode(['c' => $TC + ['src' => (object)$srcL], 'r' => $D, 'e' => (object)$ED, 'd' => $dict, 'u' => $upre, 'o' => $ord, 'now' => time(), 'rest' => !$restTk && !$restL ? null : ['k' => $restTk, 'l' => $restL, 'n' => $restN, 'total' => count($rows)]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?></script>
            <script<?= csp_nz() ?>>
            (function () { var J = JSON.parse(document.getElementById('tnd-data').textContent), C = J.c;
              function dec(t) { t[20] = !t[20] ? 99999999 : (t[18] ? 90000000 - (t[20] - J.now) : t[20] - J.now); for (var k in J.d) t[k] = J.d[k][t[k]]; var p = t[12].indexOf('|'), i = t[12].slice(0, p); t[12] = (i === '' ? '' : J.u[+i]) + t[12].slice(p + 1); }
              if (J.d) J.r.forEach(dec);
              var body = document.currentScript.parentNode, frag = document.createDocumentFragment();
              function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
              function hl(txt, hits) { var l = (hits || []).filter(Boolean).sort(function (a, b) { return b.length - a.length; }).map(function (w) { return w.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }); if (!l.length) return esc(txt); return String(txt).split(new RegExp('(' + l.join('|') + ')', 'gi')).map(function (p, i) { return i % 2 ? '<mark>' + esc(p) + '</mark>' : esc(p); }).join(''); }
              // بالإنجليزية: [العنوان، الجهة، الفرع، المنطقة، النشاط، النوع، الكلمات] من القاموس المرسل مع الصفحة
              var E = J.e || {}, ar = /[\u0600-\u06FF]/; function D(s) { return E[s] || s; }
              function en(t) { return t[28] ? t[28].slice(0, 6).concat([t[13].map(D)]) : [t[27] || t[1], D(t[2]), D(t[3]), D(t[4]), D(t[5]), D(t[6]), t[13].map(D)]; }
              window.tndWk = function (w, m) { var L = C.L, late = w && w[4] && !/^(applied|won|lost)$/.test(m || ''); if (!w || !w.length) return ''; return (w[0] ? '<span title="' + esc(L.own) + '">' + C.ic.users + '<bdi>' + esc(w[0]) + '</bdi></span>' : '') + (w[1] ? '<span class="' + (late ? 'late' : '') + '" title="' + esc(L.due) + '">' + esc(L.due) + ' <bdi dir="ltr">' + esc(w[1]) + '</bdi>' + (late ? ' · ' + esc(L.late) : '') + '</span>' : '') + (w[3] ? '<span>' + esc(L.tsk) + ' <bdi dir="ltr">' + w[2] + '/' + w[3] + '</bdi></span>' : ''); };
              // المسؤول والموعد الداخلي على البطاقة: للتصفية والترتيب
              window.tndOwn = function (r, w) { r._w = w || 0; var d = r.dataset; d.own = w && w[5] ? w[5] : ''; d.late = w && w[4] && !/^(applied|won|lost)$/.test(d.mark || '') ? 1 : 0; d.wk = w && w.length ? 1 : 0; d.mine = d.own && +d.own === C.me && d.mark !== 'hidden' ? 1 : 0; d.sWk = w && w[6] ? w[6].replace(/-/g, '') : 99999999; };
              // بيانات المنافسة للنافذة وللتصدير، دون رسم البطاقة
              window.tndObj = function (t) { var x = en(t); return { id: t[0], name: x[0], oname: x[0] === t[1] ? '' : t[1], agency: x[1], branch: x[2], region: x[3], activity: x[4], type: x[5], ref: t[7], booklet: t[8], deadline: t[9], inquiry: t[10], published: t[11], url: t[12], hits: x[6], lead: t[14], days: t[15], co: (C.flags[t[23]] || ['', ''])[1], src: [t[22]].concat(t[29] || []).map(function (k) { return (C.src || {})[k] || ''; }).filter(Boolean).join(' · '), left: '' }; };
              window.tndFill = function (r) { if (!r._t) return; var t = r._t, x = en(t); r._t = null; var I = C.ic, L = C.L, d = t[15], act = t[17], ev = t[18], m = t[16];
                r.dataset.j = JSON.stringify(tndObj(t));
                var cls = d === null ? 'is-none' : (!act ? 'is-ended' : (d < 3 ? 'is-red' : (d < 7 ? 'is-amber' : 'is-green'))), nb = t[25] || 0, lbl = d === null ? L.nodl : (!act ? (nb ? (t[26] === 2 ? L.won : L.opened) : ev ? L.eval : L.ended) : (d === 0 ? L.today : d === 1 ? L.d1 : d === 2 ? L.d2 : (d % 100 >= 3 && d % 100 <= 10 ? L.dN : L.dM).replace('%s', d))), f = C.flags[t[23]] || ['', '']; try { var jj = JSON.parse(r.dataset.j); jj.left = act && d !== null ? lbl : ''; r.dataset.j = JSON.stringify(jj); } catch (e0) {}
                r.innerHTML = '<label class="t-card-sel" data-mk-stop><input type="checkbox" data-mk-check aria-label="' + esc(L.sel) + '"></label>'
                  + '<div class="t-card-top"><span class="t-dl ' + cls + '"><b>' + esc(lbl) + '</b>' + (t[9] ? '<small dir="ltr">' + esc(t[9]) + '</small>' : '') + '</span>' + (t[30] ? '<span class="t-fit l-' + (t[30] >= 75 ? 'high' : t[30] >= 50 ? 'mid' : 'low') + '" title="' + esc(L.fit) + '"><span class="sr-only">' + esc(L.fit) + ' </span>' + t[30] + '%</span>' : '') + '<span class="t-co" title="' + esc(f[1]) + '">' + f[0] + ' ' + esc(t[23]) + '</span></div>'
                  + '<h3 class="t-name" dir="auto" tabindex="0" role="button" aria-haspopup="dialog">' + (t[19] ? '<span class="t-tag t-tag-new">' + esc(L.new) + '</span>' : '') + '<span class="t-tag t-tag-mark ' + (L.stg[m] ? '' : 'hidden') + '" data-mark-pill>' + esc(L.stg[m] || '') + '</span>' + hl(x[0], x[0] === t[1] ? (C.tr && /[\u0600-\u06FF]/.test(t[1]) ? [] : t[13]) : x[6]) + '</h3>'
                  + '<div class="t-agency">' + I.id + '<span class="min-w-0" style="overflow-wrap:anywhere">' + esc(x[1] || [f[1], (C.src || {})[t[22]] || ''].filter(Boolean).join(' · ') || '-') + (t[3] && t[3] !== t[2] && x[2] !== x[1] ? ' · ' + esc(x[2]) : '') + '</span></div>'
                  + '<div class="t-meta">' + (nb ? '<span class="t-chip t-chip-b">' + I.users + esc(nb === 1 ? L.bid1 : nb === 2 ? L.bid2 : (nb % 100 >= 3 && nb % 100 <= 10 ? L.bidN : L.bidM).replace('%s', nb)) + '</span>' : '') + (t[5] ? '<span class="t-chip">' + I.spark + esc(x[4]) + '</span>' : '') + (t[6] ? '<span class="t-chip">' + I.file + esc(x[5]) + '</span>' : '') + (t[8] ? '<span class="t-chip">' + I.file + esc(L.booklet) + ': ' + esc(t[8]) + '</span>' : '') + '</div>'
                  + '<div class="t-wk" data-wk>' + tndWk(r._w, m) + '</div>'
                  + '<div class="t-card-acts"><button type="button"' + (/^(study|prep|won|lost)$/.test(m) ? ' hidden' : '') + ' class="t-act' + (m === 'fav' ? ' on' : '') + '" aria-pressed="' + (m === 'fav') + '" data-a="fav" title="' + esc(L.fav) + '" data-mk-stop>' + I.star + '<span class="t-act-l">' + esc(L.fav) + '</span></button>'
                  + (C.mgr ? '<button type="button"' + (/^(won|lost)$/.test(m) ? ' hidden' : '') + ' class="t-act' + (m === 'applied' ? ' on' : '') + '" aria-pressed="' + (m === 'applied') + '" data-a="applied" title="' + esc(L.applied) + '" data-mk-stop>' + I.check + '<span class="t-act-l">' + esc(L.applied) + '</span></button>' : '')
                  + (C.crm ? '<button type="button" class="t-act" data-a="deal" title="' + esc(L.deal) + '" aria-label="' + esc(L.deal) + '" data-mk-stop>' + I.up + '</button>' : '')
                  + (C.mgr ? '<button type="button" class="t-act' + (m === 'hidden' ? ' on' : '') + '" aria-pressed="' + (m === 'hidden') + '" data-a="hidden" title="' + esc(m === 'hidden' ? L.unhide : L.hidden) + '" aria-label="' + esc(m === 'hidden' ? L.unhide : L.hidden) + '" data-mk-stop>' + I.x + '</button>' : '') + '<span class="flex-1"></span>'
                  + (t[12] ? '<a class="t-open" href="' + esc(t[12]) + '" target="_blank" rel="noopener" title="' + esc(L.open) + '" data-mk-stop>' + esc(L.src) + ' ' + I.link + '</a>' : '') + '</div>';
                r._u = C.tr && !t[28] && ar.test(x.slice(0, 6).join('')) ? t : null; if (r._u && window.tndNeed) tndNeed(); };
              function make(t, o) { var a = document.createElement('article'), hid = t[16] === 'hidden', act = t[17], ev = t[18], d = t[15], low = function (x) { return String(x || '').toLowerCase(); };
                a.className = 't-card' + (ev && !t[25] ? ' t-ev' : ''); a.setAttribute('data-mk-row', ''); var ds = a.dataset;
                ds.id = t[0]; ds.match = t[13].length && !hid && act ? 1 : 0; ds.soon = t[13].length && !hid && act && d !== null && t[20] < 3 * 86400 ? 1 : 0; ds.ev = ev && !hid ? 1 : 0; ds.res = !act && !hid && t[25] && t[13].length ? 1 : 0; ds.act = act && d !== null && !hid ? 1 : 0; ds.nodl = d === null && !hid ? 1 : 0; ds.mark = t[16];
                a._b = { match: t[13].length && act ? 1 : 0, soon: t[13].length && act && d !== null && t[20] < 3 * 86400 ? 1 : 0, ev: ev ? 1 : 0, res: !act && t[25] && t[13].length ? 1 : 0, act: act && d !== null ? 1 : 0, nodl: d === null ? 1 : 0 }; // حالتها قبل الإخفاء، لتعود كما كانت
                ds.q = low(t[1] + ' ' + t[2] + ' ' + t[3] + ' ' + t[5] + ' ' + t[7] + ' ' + en(t).slice(0, 6).filter(function (v) { return !ar.test(v); }).join(' ')); ds.sName = low(t[27] || t[1]); ds.sAct = low(t[5]); ds.sDl = t[20]; ds.sFit = t[30] ? 100 - t[30] : 999; ds.sBk = t[21]; ds.bkn = t[8] === '' ? 1 : 0; ds.sType = t[6];
                ds.fSrc = '|' + [t[22]].concat(t[29] || []).join('|') + '|'; ds.fCo = t[23]; ds.fRg = t[4]; ds.fAct = t[24]; ds.fAgc = t[2].trim(); ds.fTyp = t[6].trim(); ds.days = d === null ? '' : d; tndOwn(a, t[31]); a._t = t; a._o = o; return a; }
              J.r.forEach(function (t, i) { frag.appendChild(make(t, J.o ? J.o[i] : i)); });
              // أول 24 بطاقة تُرسم كاملة قبل ظهورها، فلا يتغيّر شكل الصفحة بعد التحميل
              var pre = [].filter.call(frag.children, function (a) { return a.dataset.match === '1'; }); if (!pre.length) pre = [].filter.call(frag.children, function (a) { return a.dataset.act === '1'; });
              pre.slice(0, 24).forEach(function (a) { a.classList.add('pre'); tndFill(a); });
              [].slice.call(body.querySelectorAll('.tnd-sk')).forEach(function (x) { x.remove(); });
              body.appendChild(frag);
              // ارسم الكارت أول ما يبقى ظاهر (الترقيم 24 في الصفحة)
              var mo = new MutationObserver(function (ms) { ms.forEach(function (x) { if (x.target._t && x.target.style.display !== 'none') tndFill(x.target); }); });
              [].forEach.call(body.querySelectorAll('[data-mk-row]'), function (r) { mo.observe(r, { attributes: true, attributeFilter: ['style'] }); });
              addEventListener('DOMContentLoaded', function () { [].forEach.call(body.querySelectorAll('[data-mk-row]'), function (r) { if (r._t && r.style.display !== 'none' && r.offsetParent) tndFill(r); }); });
              window.tndRest = J.rest; window.tndMore = function (j) { var f = document.createDocumentFragment(), nr = j.r.map(function (t, i) { if (J.d) dec(t); var a = make(t, j.o[i]); a.style.display = 'none'; mo.observe(a, { attributes: true, attributeFilter: ['style'] }); f.appendChild(a); return a; }); body.appendChild(f); return nr; };
            })();
            </script>
          </div>
          <?php if ($capped): ?><div class="tnd-note" data-capnote><?= ui_icon('file', 'w-5 h-5') ?><span class="flex-1"><?= e(t('نعرض أقرب %s منافسة موعدًا. الأبعد منها يظهر كلما اقترب موعده.', number_format(TND_MAX))) ?></span></div><?php endif; ?>
          <div data-mk-empty class="hidden"><?= ui_empty(t('لا توجد منافسات تطابق اختيارك'), $cfg['words'] ? t('امسح الفلاتر أو البحث، أو اختر حالة أخرى من القائمة.') : t('أضف كلمات البحث أو خدمات شركتك لنعرض ما يناسبك.'), 'search') ?></div>

          <div class="mk-bar" data-mk-bar role="region" aria-label="<?= e(t('إجراءات على المحدد')) ?>">
            <span class="text-sm"><b data-mk-nsel>0</b> <?= e(t('محدد')) ?></span>
            <button type="button" data-bulk="fav"><?= ui_icon('star', 'w-4 h-4 inline') ?> <?= e(t('احفظ')) ?></button>
            <?php if ($mgr): ?><button type="button" data-bulk="applied"><?= ui_icon('check', 'w-4 h-4 inline') ?> <?= e(t('قدّمت عليها')) ?></button>
            <button type="button" data-bulk="hidden"><?= ui_icon('x', 'w-4 h-4 inline') ?> <?= e(t('مش مناسبة')) ?></button><?php endif; ?>
            <button type="button" data-mk-clear class="!px-2" title="<?= e(t('إلغاء التحديد')) ?>" aria-label="<?= e(t('إلغاء التحديد')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button>
          </div>
        </div>
      </div>
    </div>

    <style>#tnd-dlg{max-height:88vh;overflow:auto}@media(max-width:640px){#tnd-dlg{width:100vw;max-width:100vw;margin:auto 0 0;border-radius:20px 20px 0 0;max-height:90vh}}#td-more h4{font-weight:700;color:rgb(var(--ink-900));margin-top:.4rem}</style>
    <dialog id="tnd-dlg" class="mk-dlg" aria-labelledby="td-name">
      <div class="mk-dlg-head"><span class="mk-av !w-12 !h-12 !bg-lime-50 !text-lime-700"><?= ui_icon('file', 'w-6 h-6') ?></span><div class="flex-1 min-w-0"><b id="td-name" class="block text-lg text-ink-900 leading-snug" dir="auto"></b><span id="td-sub" class="text-sm text-ink-500"></span></div>
        <button type="button" data-close class="p-2 -m-1 rounded-xl text-ink-400 hover:text-ink-900 hover:bg-ink-100" aria-label="<?= e(t('إغلاق')) ?>"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="p-5 space-y-4">
        <div id="td-hits" class="flex flex-wrap gap-1.5"></div>
        <dl id="td-meta" class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-sm"></dl>
        <section id="td-work" class="tw" aria-labelledby="tw-t"><div class="tw-top"><h4 id="tw-t"><?= e(t('متابعة العمل')) ?></h4><?php if (ai_connection() && ai_feature_on('assistant')): ?><label class="btn-primary tw-ck" id="tw-ck" hidden><input type="file" class="sr-only" accept=".pdf,.doc,.docx,.xls,.xlsx,.csv,.txt,.png,.jpg,.jpeg"><?= ui_icon('file', 'w-4 h-4') ?><span><?= e(t('افحص الشروط')) ?></span></label><?php endif; ?></div><p class="tw-cs" id="tw-cs" role="status" hidden></p>
          <div id="tw-rd" class="tv-g tw-rd" role="status" hidden></div>
          <div class="tw-g"><label><span><?= e(t('المرحلة')) ?></span><select class="input" id="tw-stage"><option value=""><?= e(t('بلا مرحلة')) ?></option><?php foreach (tw_stages() as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label><span><?= e(t('المسؤول')) ?></span><select class="input" id="tw-own"<?= $mgr ? '' : ' disabled' ?>><option value="0"><?= e(t('بلا مسؤول')) ?></option><?php foreach (tw_people() as $mi => $mn): ?><option value="<?= (int)$mi ?>"><?= e($mn) ?></option><?php endforeach; ?></select></label>
            <label><span><?= e(t('الموعد الداخلي')) ?></span><input type="date" class="input" id="tw-due"></label></div>
          <div id="tw-vd" class="tw-vd" hidden></div>
          <div id="tw-rq" class="tw-rq"></div>
          <div class="tw-h"><b><?= e(t('المهام')) ?></b> <bdi id="tw-n" dir="ltr"></bdi></div><ul id="tw-l"></ul>
          <button type="button" class="link text-sm" id="tw-tpl"><?= e(t('أضف القائمة المقترحة')) ?></button>
          <form id="tw-f" class="tw-f" data-no-ajax><input class="input" maxlength="160" dir="auto" placeholder="<?= e(t('أضف مهمة')) ?>" aria-label="<?= e(t('أضف مهمة')) ?>"><button class="btn-ghost"><?= e(t('إضافة')) ?></button></form>
        </section>
        <div id="td-more" class="tv"></div>
        <div class="flex flex-wrap items-center gap-2 pt-3 border-t border-ink-100" id="td-acts">
          <button type="button" class="btn-ghost !py-1.5 !text-sm" data-a="fav"><?= ui_icon('star', 'w-4 h-4') ?><?= e(t('احفظ')) ?></button>
          <?php if ($mgr): ?><button type="button" class="btn-ghost !py-1.5 !text-sm" data-a="applied"><?= ui_icon('check', 'w-4 h-4') ?><?= e(t('قدّمت عليها')) ?></button><?php endif; ?>
          <a id="td-wa" href="#" target="_blank" rel="noopener" class="btn-ghost !py-1.5 !text-sm"><?= e(t('أرسلها إلى زميلك')) ?></a><a id="td-ics" href="#" download data-no-ajax class="btn-ghost !py-1.5 !text-sm"><?= ui_icon('calendar', 'w-4 h-4') ?><?= e(t('أضف إلى التقويم')) ?></a><button type="button" id="td-cp" class="btn-ghost !py-1.5 !text-sm"><?= e(t('نسخ الرابط')) ?></button><span class="ms-auto"></span>
          <a id="td-url" href="#" target="_blank" rel="noopener" class="btn-ghost !py-1.5 !text-sm"><?= e(t('عرض المنافسة الأصلية')) ?> ↗</a>
          <?php if (module_enabled('crm') && can('crm.view')): ?><button type="button" id="td-bid" class="btn-primary !py-1.5 !text-sm" data-a="deal" title="<?= e(t('تُنشأ لها صفقة في العملاء لمتابعة التقديم')) ?>"><?= ui_icon('send', 'w-4 h-4') ?><?= e(t('ابدأ التقديم')) ?></button><?php endif; ?>
          <a id="td-lead" href="#" class="btn-primary !py-1.5 !text-sm hidden"><?= e(t('افتح الصفقة في العملاء')) ?></a>
        </div>
      </div>
    </dialog>
    <script<?= csp_nz() ?>>window.TND = <?= json_encode(['csrf' => csrf_token(), 'url' => url('tenders'), 'pub' => clean_url(base_url() . '/' . url('tender', ['id' => ''])), 'en' => lang() === 'en', 'ai' => tnd_ai_on(), 'aiOn' => t('تم تشغيل الذكاء الاصطناعي في المنافسات'), 'aiOff' => t('تم إيقاف الذكاء الاصطناعي في المنافسات'), 'orig' => t('العنوان الأصلي'), 'trB' => t('نترجم التفاصيل إلى الإنجليزية…'), 'trP' => t('ترجم هذه الصفحة'), 'trD' => t('ترجم التفاصيل'), 'trX' => t('تعذّرت الترجمة الآن. حاول بعد قليل.'), 'marks' => $L,
        'xt' => 'assets/extract.js?v=' . asset_v('assets/extract.js'),
        'ck' => ['hint' => t('ارفع كراسة الشروط لأستخرج شروطها الإلزامية وأعطيك رأيي في الدخول.'), 'b' => t('افحص الشروط'), 'b2' => t('افحص كراسة أخرى'), 'rd' => t('نقرأ الملف…'), 'an' => t('أستخرج الشروط وأراجعها على ملف شركتك. قد يستغرق ذلك دقيقة.'), 'ok' => t('وُجدت %s من الشروط. حدد المتوفر لديكم منها ليكتمل القرار.'),
            'go' => t('رأيي: ندخل'), 'wait' => t('رأيي: ندخل بشرط أن تؤكد ما يلي'), 'no' => t('رأيي: لا ندخل'), 'stop' => t('ما يمنع الدخول'), 'ask' => t('شروط إلزامية لم تؤكدها'), 'why' => t('ما يدعم الدخول'), 'warn' => t('انتبه إلى'), 'more' => t('و%s غيرها')],
        'rd' => ['t' => t('جاهزية العرض'), 'ok' => t('اكتملت الشروط والمهام.'), 'q' => t('شروط الكراسة'), 'm' => t('إلزامي'), 'o' => t('غير إلزامي'), 'if' => t('ينطبق إذا: %s'), 'u' => t('لم يُحدد'), 'h' => t('متوفر'), 'x' => t('ناقص'), 'na' => t('لا ينطبق')],
        'party' => url('market_party', ['k' => 'agency', 'n' => '']), 'ss' => array_values(json_decode((string)setting(tnd_ss_key(), ''), true) ?: []), 'col' => [t('المنافسة'), t('الجهة'), t('الدولة'), t('المنطقة'), t('النشاط'), t('النوع'), t('الرقم المرجعي'), t('آخر موعد للعروض'), t('الكراسة'), t('المرحلة'), t('المسؤول'), t('المصدر'), t('الرابط')], 'L' => ['hid1' => t('أُخفيت المنافسة.'), 'hidN' => t('أُخفيت المنافسات: %s'), 'undo' => t('تراجع'), 'undone' => t('أُلغي الإجراء.'), 'undoP' => t('عاد %1$s من %2$s. الباقي غيّره زميل بعدك.'), 'wait' => t('انتظر حتى يكتمل تحميل القائمة.'), 'none' => t('لا توجد نتائج للتصدير.'), 'del' => t('احذفها'), 'ssD' => t('حذف البحث'), 'ssN' => t('اختر مرشحًا أو اكتب كلمة بحث أولًا.'), 'ssX' => t('بعض المرشحات لم تعد متاحة، فطبّقنا الباقي.'), 'agF' => t('ملف الجهة'), 'delT' => t('حذف المهمة'), 'copied' => t('نُسخ الرابط'), 'copyErr' => t('تعذّر النسخ. انسخ الرابط من شريط العنوان.'), 'awp' => t('صفحة الترسية'), 'detErr' => t('تعذّر تحميل التفاصيل. حاول مرة أخرى.'), 'retry' => t('إعادة المحاولة'), 'news' => t('وصلت منافسات جديدة: %s'), 'show' => t('عرض الجديد'), 'upBad' => t('لم تستجب بعض المصادر (%s). بقية المصادر محدّثة.'), 'upEnd' => t('انتهى التحديث.'), 'part' => t('حُفظ %1$s من %2$s. حاول مع الباقي مرة أخرى.'), 'unhid' => t('عادت المنافسة إلى القائمة'), 'noLead' => t('لا يوجد رابط'), 'err' => t('حصلت مشكلة.'), 'deal' => t('اتعملت صفقة في العملاء ✓'), 'saved' => t('اتحفظ ✓'), 'done' => t('اتعمل على %s'), 'ref' => t('الرقم المرجعي'), 'region' => t('المنطقة'), 'act' => t('النشاط'), 'type' => t('النوع'),
        'bk' => t('الكراسة'), 'dl' => t('آخر موعد للعروض'), 'coL' => t('الدولة'), 'partial' => t('لم تُحمَّل كل المنافسات، فالبحث والفلاتر تعمل على المحمّل وحده.'), 'srcL' => t('المصدر'), 'inq' => t('آخر استفسار'), 'pub' => t('تاريخ النشر'), 'matched' => t('طابقت كلماتك:'), 'ld' => t('نحمّل التفاصيل…'), 'fit' => t('ملاءمتها لشركتك'), 'fitN' => t('تقدير محسوب من مجالات شركتك والسوق والوقت المتبقي وشروط الدخول'), 'fitH' => t('ملاءمة عالية'), 'fitM' => t('ملاءمة متوسطة'), 'fitL' => t('ملاءمة منخفضة'), 'fitC' => t('انتهى موعد التقديم'),
        'needT' => t('أضف خدمات شركتك أو كلمات المتابعة لنقدّر لك ملاءمة كل منافسة.'), 'qual' => t('اكتمال بيانات المنافسة'), 'qualN' => t('ما نشره المصدر من تفاصيل المنافسة'), 'miss' => t('غير منشور: %s'), 'why' => t('لماذا هذه الفرصة؟'), 'warn' => t('انتبه إلى'), 'free' => t('هذه التقديرات محسوبة بقواعد ثابتة من بيانات المنافسة وملف شركتك. لا تستخدم الذكاء الاصطناعي ولا تستهلك رصيده.'), 'desc' => t('وصف المنافسة'), 'docs' => t('الكراسة وجدول الكميات'), 'docsP' => t('ثمن الوثائق: %s'), 'openS' => t('افتح المصدر'), 'more' => t('عرض المزيد'), 'less' => t('عرض أقل'), 'noD' => t('لم ينشر المصدر تفاصيل إضافية لهذه المنافسة.'), 'bT' => t('المتقدمون إلى المنافسة'), 'bW' => t('رست عليه'), 'bO' => t('بقية المتقدمين'), 'bA' => t('الشركات المتقدمة'), 'bAw' => t('قيمة الترسية'), 'bOf' => t('العرض %s'), 'bNo' => t('لم يُنشر المبلغ'), 'bH' => t('شارك في %s منافسات أخرى'), 'bH1' => t('شارك في منافسة أخرى'), 'bH2' => t('شارك في منافستين أخريين'), 'bHm' => t('شارك في %s منافسة أخرى'), 'bHw' => t('فاز بـ %s'), 'bHl' => t('نحمّل مشاركاته…'), 'bMore' => t('عرض كل المتقدمين (%s)'), 'srcs' => t('المصادر'), 'locked' => t('باقي التفاصيل (الجهة والمستندات) متاحة في المصدر بعد تسجيل الدخول.'),
        'pBusy' => t('بنسحب…'), 'pBg' => t('بدأ التحديث في الخلفية. تظهر المنافسات الجديدة خلال دقيقتين تقريبًا.'), 'pDone' => t('وصلت %s منافسة جديدة ✓'), 'pNone' => t('لا توجد منافسات جديدة الآن.')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/mk-list.js?v=<?= asset_v('assets/mk-list.js') ?>"></script>
    <script src="assets/tenders.js?v=<?= asset_v('assets/tenders.js') ?>"></script>
    <script<?= csp_nz() ?>>(function(){if(!window.matchMedia('(min-width:861px)').matches)return;var Tq=<?= json_encode([t('ابحث في القائمة…'), t('لا نتائج')], JSON_UNESCAPED_UNICODE) ?>;
      function esc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
      function closeAll(){[].forEach.call(document.querySelectorAll('.tnd-cb-p'),function(p){p.hidden=true;});}
      [].forEach.call(document.querySelectorAll('.tnd-fac select'),function(s){if(s.options.length<13)return;var lab=s.closest('.tnd-fac'),pop=document.createElement('div');pop.className='tnd-cb-p';pop.hidden=true;
        pop.innerHTML='<input type="search" class="tnd-cb-q" aria-label="'+esc(Tq[0])+'" placeholder="'+esc(Tq[0])+'"><div class="tnd-cb-l" role="listbox"></div>';lab.appendChild(pop);var q=pop.firstChild,list=pop.lastChild;
        function draw(){var v=q.value.trim().toLowerCase(),h='',n=0;[].forEach.call(s.options,function(o,i){if(v&&o.text.toLowerCase().indexOf(v)<0)return;if(n++>150)return;h+='<button type="button" role="option" aria-selected="'+(i===s.selectedIndex)+'"'+(o.disabled?' disabled':'')+' data-i="'+i+'"'+(i===s.selectedIndex?' class="on"':'')+'>'+esc(o.text)+'</button>';});list.innerHTML=h||'<p>'+esc(Tq[1])+'</p>';}
        function open(){var was=!pop.hidden;closeAll();if(was)return;pop.hidden=false;q.value='';draw();setTimeout(function(){q.focus();},0);}
        s.addEventListener('mousedown',function(e){e.preventDefault();open();});
        s.addEventListener('keydown',function(e){if(e.key===' '||e.key==='Enter'||e.key==='ArrowDown'){e.preventDefault();open();}});
        lab.addEventListener('click',function(e){if(e.target.closest('.tnd-cb-p'))e.preventDefault();});
        pop.addEventListener('keydown',function(e){if(e.key==='Escape'){e.preventDefault();e.stopPropagation();pop.hidden=true;s.focus();return;}if(e.key!=='ArrowDown'&&e.key!=='ArrowUp')return;e.preventDefault();e.stopPropagation();var bs=[].slice.call(list.querySelectorAll('[data-i]:not([disabled])')),i=bs.indexOf(document.activeElement)+(e.key==='ArrowDown'?1:-1);if(i<0)q.focus();else if(bs[i])bs[i].focus();});
        q.addEventListener('input',draw);q.addEventListener('keydown',function(e){if(e.key==='Enter'){e.preventDefault();var f=list.querySelector('[data-i]');if(f)f.click();}});
        list.addEventListener('click',function(e){var x=e.target.closest('[data-i]');if(!x)return;e.preventDefault();s.selectedIndex=+x.dataset.i;s.dispatchEvent(new Event('change',{bubbles:true}));pop.hidden=true;});});
      document.addEventListener('click',function(e){if(!e.target.closest('.tnd-fac'))closeAll();});
      document.addEventListener('keydown',function(e){if(e.key==='Escape')closeAll();});})();</script>
    <script<?= csp_nz() ?>>(function(){var fab=document.querySelector('button.fixed.bottom-5.end-5.rounded-full');if(!fab||window.matchMedia('(min-width:1024px)').matches)return;var y=window.scrollY,tm;fab.style.transition='transform .2s,opacity .2s';
      window.addEventListener('scroll',function(){var n=window.scrollY,down=n>y+6&&n>200;if(down||n<y-6){fab.style.transform=down?'translateY(90px)':'';fab.style.opacity=down?'0':'';}y=n;clearTimeout(tm);tm=setTimeout(function(){fab.style.transform='';fab.style.opacity='';},1400);},{passive:true});})();</script>
    <script<?= csp_nz() ?>>(function(){var box=document.getElementById('tnd-kpis');if(!box)return;var src=[].slice.call(document.querySelectorAll('.tnd-st')).slice(0,4);if(!src.length)return;
      var sync=function(){src.forEach(function(b,i){var k=box.children[i];if(!k)return;var n=b.querySelector('.tnd-st-n');k.querySelector('b').textContent=n?n.textContent:'0';var on=b.classList.contains('mk-on');k.classList.toggle('on',on);k.setAttribute('aria-pressed',on);});};
      box.addEventListener('click',function(e){var k=e.target.closest('[data-k]');if(k){src[+k.dataset.k].click();setTimeout(sync,50);}});
      var mo=new MutationObserver(sync);src.forEach(function(b){mo.observe(b,{subtree:true,characterData:true,childList:true,attributes:true,attributeFilter:['class']});});sync();})();</script>

    <?php
}, ['actions' => $actions]);
