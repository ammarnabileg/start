<?php
/**
 * تشغيل دوري (من غير تسجيل دخول): index.php?p=cron&token=...
 * بيبعت التقارير المستحقة لكل الشركات ويراجع قواعد التنبيه.
 */
header('Content-Type: text/plain; charset=utf-8');
$token = (string)setting('cron_token', '');
if (strlen($token) < 32 || !hash_equals($token, (string)($_SERVER['HTTP_X_CRON_TOKEN'] ?? $_GET['token'] ?? ''))) { // الترويسة لا تظهر في سجل الخادم
    http_response_code(403);
    exit("forbidden\n");
}
@set_time_limit(600); $GLOBALS['cron_t0'] = microtime(true); // ميزانية وقت: الخطوات الطويلة (قراءة المنافسين عبر Apify) تقف قبل ما PHP يقتل التشغيلة في النص
ignore_user_abort(true);

// منع تشغيلين في نفس الوقت: قفل من قاعدة البيانات (ذرّي، وبيتفك لوحده لو العملية وقعت)
$only = ($_GET['only'] ?? '') === 'cplan'; // تكملة خطط المحتوى وحدها: بقية المهام لا تُعاد معها
if (!$only && (int)db()->query("SELECT GET_LOCK(CONCAT(DATABASE(), '_cron'), 0)")->fetchColumn() !== 1) {
    exit("already running\n");
}
// التشغيلة قد تأخذ دقائق وخادم الويب يقطعها بعد 300 ثانية (504): نرد فورًا ونكمل. للنتيجة الكاملة في الرد نفسه: &wait=1
if (empty($_GET['wait']) && function_exists('fastcgi_finish_request')) { echo "started\n"; if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); fastcgi_finish_request(); }
$GLOBALS['ai_bg'] = true;
if (!$only) save_setting('cron_running', (string)time()); // للعرض بس (آخر تشغيل)

$out = []; try { if (function_exists('cp_chunks_gc') && ($k = cp_chunks_gc())) $out[] = 'chunks-' . $k; } catch (Throwable $t) {}
if ($only) $rows = db()->query('SELECT w.id, w.name FROM workspaces w WHERE ' . ws_access_where('w') . ' ORDER BY w.id')->fetchAll();
else try {
    // كل الشركات النشطة: شغل الـ CRM (المتابعات، سرعة الرد، الاجتماعات، الإيميلات) مالوش علاقة بـ Zernio
    // والخطوات اللي محتاجة Zernio (تنبيهات الأداء، الرد الآلي، الحملات، تقارير التحليلات) بتتعدى للي مش رابطه
    $rows = db()->query("SELECT w.id, w.name, EXISTS (SELECT 1 FROM connectors c WHERE c.workspace_id = w.id AND c.provider = 'zernio') has_z
        FROM workspaces w WHERE " . ws_access_where('w') . " ORDER BY w.id")->fetchAll();
    try { $out[] = function_exists('wa_sched_tick_all') ? wa_sched_tick_all($rows) : ''; } catch (Throwable $t) { $out[] = 'wa_sched=error'; } // حملات واتساب المجدولة: استبعاد من ألغى الاشتراك قبل الموعد
    foreach ($rows as $w) {
        $wid = (int)$w['id']; $hasZ = (bool)$w['has_z'];
        $line = 'ws ' . $wid . ($hasZ ? '' : ' (no zernio)') . ':';
        if ($hasZ) try {
            $line .= ' alerts+' . rp_evaluate_alerts($wid, true);
        } catch (Throwable $t) {
            $line .= ' alerts=error';
        }
        // الذكاء الاصطناعي في الخلفية (لو صاحب الشركة مفعّله)
        // تحليل الرسايل بقى يدوي بس (المستخدم بيختار)، عشان مايستهلكش رصيد لوحده
        foreach ($hasZ ? ['alerts' => 'ai_smart_alerts', 'reply' => 'ai_auto_reply'] : [] as $what => $fn) {
            if (!ai_auto_enabled($wid, $what) || !ai_feature_on(['classify' => 'classify_btn', 'alerts' => 'alerts_bg', 'reply' => 'auto_reply'][$what], $wid)) continue;
            try {
                $line .= ' ai_' . $what . '+' . (int)ai_as_workspace($wid, function () use ($fn, $wid) { return $fn($wid); });
            } catch (Throwable $t) {
                $line .= ' ai_' . $what . '=error';
            }
        }
        // ردود تلقائية بالذكاء الاصطناعي (قواعد صفحة «الردود التلقائية»): شغالة لوحدها حتى لو «الرد الذكي» العام مقفول
        if ($hasZ && function_exists('acr_tick')) try {
            $k = (int)ai_as_workspace($wid, function () use ($wid) { $z = zernio_or_null(); return ($z && acr_all($wid)) ? acr_tick($wid, $z) : 0; });
            if ($k) $line .= ' ai_rules+' . $k;
        } catch (Throwable $t) { $line .= ' ai_rules=error'; }
        // سلة الوسائط: مسح نهائي بعد 30 يومًا حتى لو لم تُفتح صفحة الوسائط
        try { $k = function_exists('media_purge_old') ? media_purge_old($wid) : 0; if ($k) $line .= ' media_purged+' . $k; } catch (Throwable $t) { $line .= ' media_purge=error'; }
        try { $k = function_exists('media_hash_old') ? media_hash_old($wid) : 0; if ($k) $line .= ' media_hash+' . $k; } catch (Throwable $t) { $line .= ' media_hash=error'; }
        // leads الإعلانات ← الـ Leads الموحدة (قراءة بس، بيقف عند اللي اتسحب قبل كده)
        try {
            $n = (int)ai_as_workspace($wid, function () {
                if (!module_enabled('crm') || !module_enabled('ads')) return 0;
                $z = zernio_or_null();
                return $z ? crm_sync_ads($z, 3)[0] : 0;
            });
            if ($n) $line .= ' ad_leads+' . $n;
        } catch (Throwable $t) {
            $line .= ' ad_leads=error';
        }
        // قوائم الجماهير التي فعّل المستخدم تحديثها اليومي
        if ($hasZ) try { $n = (int)ai_as_workspace($wid, function () { return function_exists('aud_sync_tick') ? aud_sync_tick() : 0; }); if ($n) $line .= ' aud_sync+' . $n; } catch (Throwable $t) { $line .= ' aud_sync=error'; }
        if ($hasZ) try { $n = (int)ai_as_workspace($wid, function () { return function_exists('adr_tick') ? adr_tick() : 0; }); if ($n) $line .= ' ad_report+' . $n; } catch (Throwable $t) { $line .= ' ad_report=error'; }
        // مرحلة العميل إلى Meta: متوقفة حتى يفعّلها صاحب الصلاحية
        if ($hasZ) try { $n = (int)ai_as_workspace($wid, function () { return function_exists('adst_tick') ? adst_tick() : 0; }); if ($n) $line .= ' ad_stages+' . $n; } catch (Throwable $t) { $line .= ' ad_stages=error'; error_log('ad stages: ' . $t->getMessage()); }
        // تنبيه التقييم المنخفض ومهام المكالمات الفائتة: مغلقان حتى يفعّلهما صاحب الصلاحية
        if ($hasZ) try { $n = (int)ai_as_workspace($wid, function () use ($wid) { return function_exists('cw_tick') ? cw_tick($wid) : 0; }); if ($n) $line .= ' watch+' . $n; } catch (Throwable $t) { $line .= ' watch=error'; }
        if ($hasZ) try { ai_as_workspace($wid, function () { if (function_exists('prq_stalled') && prq_stalled() && ($z = zernio_or_null())) prq_run($z, 60); }); } catch (Throwable $t) { $line .= ' queue_move=error'; error_log('queue redistribute: ' . $t->getMessage()); }
        // تذكير داخل المنصة بأقسام قاعدة المعرفة التي مضى على مراجعتها 90 يومًا
        try { $n = (int)ai_as_workspace($wid, function () use ($wid) { return kbr_tick($wid); }); if ($n) $line .= ' kb_review+' . $n; } catch (Throwable $t) { $line .= ' kb_review=error'; }
        // العملاء المستهدفين: كل اللي اتعاملوا معانا (رسائل، تعليقات، واتساب، إعلانات)، كل ساعتين
        try {
            if (strtotime(explode('|', (string)setting('tg_sync_' . $wid, ''))[0] ?: '2000-01-01') < time() - 2 * 3600) {
                $n = (int)ai_as_workspace($wid, function () { if (!module_enabled('crm') || !function_exists('tg_capture_all')) return 0; $z = zernio_or_null(); return $z ? tg_capture_all($z) : 0; });
                if ($n) $line .= ' prospects+' . $n;
            }
        } catch (Throwable $t) {
            $line .= ' prospects=error';
        }
        // تنبيه بمواعيد المتابعة اللي جت (الجرس + إيميل للمسؤول)
        try {
            $n = (int)ai_as_workspace($wid, function () { if (!module_enabled('crm') || !function_exists('crm_followup_tick')) return 0; return array_sum(array_map('count', crm_followup_tick(true))); });
            if ($n) $line .= ' followups+' . $n;
        } catch (Throwable $t) {
            $line .= ' followups=error';
        }
        // الشركات المستهدفة: تكميل بيانات الشركات الناقصة (عدد قليل كل مرة)
        try {
            $n = (int)ai_as_workspace($wid, function () { if (!module_enabled('crm') || !function_exists('tg_enrich_due')) return 0; tg_sync_inbound(); return tg_enrich_due(8); });
            if ($n) $line .= ' targets_enriched+' . $n;
        } catch (Throwable $t) {
            $line .= ' targets_enrich=error';
        }
        // الالتقاط التلقائي للعملاء من الرسائل والتعليقات (مرة كل 6 ساعات، لو مفعّل)
        try {
            if (crm_auto_capture_on($wid) && strtotime(explode('|', (string)setting('crm_auto_last_' . $wid, ''))[0] ?: '2000-01-01') < time() - 6 * 3600) {
                $n = (int)ai_as_workspace($wid, function () {
                    if (!module_enabled('crm')) return 0;
                    $z = zernio_or_null();
                    return $z ? crm_auto_capture($z) : 0;
                });
                $line .= ' auto_leads+' . $n;
            }
        } catch (Throwable $t) {
            $line .= ' auto_leads=error';
        }
        // #19 Evergreen: المنشورات الناجحة بتتعاد بصياغة جديدة
        try {
            $n = (int)ai_as_workspace($wid, function () { $z = zernio_or_null(); return $z && function_exists('ps_evergreen_tick') ? ps_evergreen_tick($z) : 0; });
            if ($n) $line .= ' evergreen+' . $n;
        } catch (Throwable $t) {
            $line .= ' evergreen=error';
        }
        // #100 تقرير شهري للمدير (أول يوم في الشهر)
        try {
            $n = (int)ai_as_workspace($wid, function () { return module_enabled('crm') && function_exists('crm_monthly_report') ? crm_monthly_report() : 0; });
            if ($n) $line .= ' monthly+' . $n;
        } catch (Throwable $t) {
            $line .= ' monthly=error';
        }
        // #84 تذكير الصبح بالإيميل لكل موظف
        try {
            $n = (int)ai_as_workspace($wid, function () { return module_enabled('crm') && function_exists('crm_daily_digest') ? crm_daily_digest() : 0; });
            if ($n) $line .= ' digest+' . $n;
        } catch (Throwable $t) {
            $line .= ' digest=error';
        }
        // #60 Google Sheets: الصفوف الجديدة بتبقى Leads
        try {
            $n = (int)ai_as_workspace($wid, function () { return module_enabled('crm') && function_exists('cap_sheet_tick') ? cap_sheet_tick() : 0; });
            if ($n) $line .= ' sheet+' . $n;
        } catch (Throwable $t) {
            $line .= ' sheet=error';
        }
        // #39 إخفاء تلقائي للشتايم والسبام
        try {
            $n = (int)ai_as_workspace($wid, function () { $z = zernio_or_null(); return $z && function_exists('cm_autohide_tick') ? cm_autohide_tick($z) : 0; });
            if ($n) $line .= ' autohide+' . $n;
        } catch (Throwable $t) {
            $line .= ' autohide=error';
        }
        // #74 تذكير بالاجتماعات المحجوزة
        try {
            $n = (int)ai_as_workspace($wid, function () { return module_enabled('crm') ? crm_meeting_reminders() : 0; });
            if ($n) $line .= ' meet_remind+' . $n;
        } catch (Throwable $t) {
            $line .= ' meet=error';
        }
        // قراءة موقع الشركة في الخلفية (لو المستخدم قفل الصفحة)
        try {
            $n = (int)ai_as_workspace($wid, function () use ($wid) { return function_exists('kbc_tick') ? kbc_tick($wid) : 0; });
            if ($n) $line .= ' crawl+' . $n;
        } catch (Throwable $t) {
            $line .= ' crawl=error';
        }
        // إصدارات Hugging Face: مسودات منشورات تلقائية عن كل إصدار جديد (كل 3 ساعات لكل شركة فعّلتها)
        try { $r = ai_as_workspace($wid, function () { return function_exists('hfw_tick') ? hfw_tick() : ['posts' => 0]; }); if (!empty($r['posts'])) $line .= ' hf+' . (int)$r['posts']; } catch (Throwable $t) { $line .= ' hf=error'; }
        // وكيل المحتوى: خطة الأسبوع لوحده (لو متفعّل) - بتتولد بعدها في cpl_tick وتستنى الموافقة
        try { $n = (int)ai_as_workspace($wid, function () use ($wid) { return function_exists('agent_content_tick') ? agent_content_tick($wid) : 0; }); if ($n > 0) $line .= ' agent_content+' . $n; } catch (Throwable $t) { $line .= ' agent_content=error'; }
        // الوكلاء: المراجعة اليومية لمن فعّلها
        try { $n = (int)ai_as_workspace($wid, function () use ($wid) { return adk_tick($wid); }); if ($n) $line .= ' agent_notes+' . $n; } catch (Throwable $t) { $line .= ' agent_notes=error'; }
        // Apollo: ردود وفتح وارتداد إيميلات السلاسل ترجع للعملاء (كل ساعة، بدون كريديت)
        try {
            $r = ai_as_workspace($wid, function () { return module_enabled('crm') && function_exists('crm_seq_sync') ? crm_seq_sync() : ['events' => 0]; });
            if (!empty($r['events'])) $line .= ' seq+' . (int)$r['events'];
        } catch (Throwable $t) {
            $line .= ' seq=error';
        }
        // #69 #70: سرعة الرد على العملاء الجداد
        try {
            $n = (int)ai_as_workspace($wid, function () { return module_enabled('crm') ? crm_sla_tick() : 0; });
            if ($n) $line .= ' sla+' . $n;
        } catch (Throwable $t) {
            $line .= ' sla=error';
        }
        // المحذوفون من العملاء منذ أكثر من 30 يومًا: تُمسح نسخهم
        try {
            $n = (int)ai_as_workspace($wid, function () use ($wid) { return crm_trash_purge($wid); });
            if ($n) $line .= ' trash-' . $n;
        } catch (Throwable $t) {
            $line .= ' trash=error';
        }
        // البحوث المحفوظة في Apollo: الأشخاص الجداد كل يوم (مابيصرفش كريديت)
        try {
            $n = (int)ai_as_workspace($wid, function () { return module_enabled('crm') ? crm_searches_daily() : 0; });
            if ($n) $line .= ' apollo_new+' . $n;
        } catch (Throwable $t) {
            $line .= ' apollo_saved=error';
        }
        // حملات الرسائل: دفعة لكل شركة
        if ($hasZ) try {
            $n = (int)ai_as_workspace($wid, function () use ($wid) { return camp_tick($wid, 60); });
            if ($n) $line .= ' campaigns+' . $n;
        } catch (Throwable $t) {
            $line .= ' campaigns=error';
        }
        if ($hasZ) try {
            $s = rp_schedule($wid);
            $kind = rp_due($s, rp_tz($wid));
            // مستلمون رُفضت رسالتهم في آخر إرسال: يُعاد لهم وحدهم بعد 6 ساعات، حتى 4 مرات
            $rt = json_decode((string)setting('rp_retry_' . $wid, ''), true) ?: [];
            if (!$kind && $rt && (int)$rt['at'] < time() - 6 * 3600) {
                [$cur] = rp_parse_emails((string)$s['recipients']); $to = array_values(array_intersect((array)$rt['to'], $cur));
                if ($to) { [$ok, $fail] = rp_send_report($wid, $to, (string)$rt['kind'], (string)$s['lang']); $to = $ok ? (array)$GLOBALS['rp_failed'] : $to; $line .= ' report_retry ok=' . $ok . ' fail=' . $fail; }
                save_setting('rp_retry_' . $wid, $to && (int)$rt['n'] < 4 ? json_encode(['kind' => $rt['kind'], 'to' => $to, 'at' => time(), 'n' => (int)$rt['n'] + 1]) : '');
            }
            if ($kind && (int)setting('rp_fail_' . $wid, '0') > time() - 6 * 3600) $kind = null; // فشل كله من قريب: نستنى 6 ساعات قبل إعادة المحاولة
            if ($kind) {
                [$emails] = rp_parse_emails((string)$s['recipients']);
                [$ok, $fail] = rp_send_report($wid, $emails, $kind, (string)$s['lang']);
                $res = gmdate('Y-m-d H:i') . ' ' . $kind . ' ok=' . $ok . ' fail=' . $fail;
                save_setting('rp_retry_' . $wid, $ok > 0 && $fail > 0 ? json_encode(['kind' => $kind, 'to' => (array)$GLOBALS['rp_failed'], 'at' => time(), 'n' => 1]) : '');
                rp_mark_sent($wid, $res, $ok > 0); save_setting('rp_fail_' . $wid, $ok > 0 ? '0' : (string)time());
                $line .= ' report ' . $res;
            } else {
                $line .= ' report=not-due';
            }
        } catch (Throwable $t) {
            $line .= ' report=error';
        }
        $out[] = $line;
    }
    // ملء مناطق المنافسات القديمة مرة واحدة (على دفعات، كل تشغيلة كرون لحد ما يخلص)
    if (function_exists('tnd_region_backfill') && (string)setting('tenders_region_backfill_done', '') === '') {
        try { $bf = tnd_region_backfill(1000); if ($bf['done']) save_setting('tenders_region_backfill_done', gmdate('c')); if ($bf['scanned']) $out[] = 'tenders_region_backfill: +' . $bf['filled'] . '/' . $bf['scanned'] . ($bf['done'] ? ' done' : ''); }
        catch (Throwable $t) {}
    }
    // إعادة مسح شاملة مرة واحدة: بتصلّح الصفوف اللي اتسابت region='' بالغلط (backfill القديم كان بيسيبها)
    if (function_exists('tnd_region_refill') && (string)setting('tenders_region_refill_done', '') === '') {
        try { $rf = tnd_region_refill(2000); if ($rf['done']) save_setting('tenders_region_refill_done', gmdate('c')); if ($rf['scanned']) $out[] = 'tnd_region_refill: +' . $rf['filled'] . '/' . $rf['scanned'] . ($rf['done'] ? ' done' : ''); }
        catch (Throwable $t) {}
    }
    // المنافسات الحكومية: سحب اعتماد مباشرةً مجانًا (مرة في اليوم على مستوى المنصة)
    $tndOk = false;
    try { $et = function_exists('tnd_etimad_tick') ? tnd_etimad_tick() : ''; if ($et !== '') { $out[] = 'tenders_etimad: ' . $et; if (strpos($et, 'etimad+') === 0) $tndOk = true; } } catch (Throwable $t) { $out[] = 'tenders_etimad=error'; }
    // Apify fallback: بس لو السحب المباشر مانفعش النهارده (اعتماد اتحجب مثلًا)، وبس لو المالك مربوط Apify
    if (!$tndOk) { try { $ap = function_exists('tnd_apify_tick') ? tnd_apify_tick() : ''; if ($ap !== '') $out[] = 'tenders_apify: ' . $ap; } catch (Throwable $t) { $out[] = 'tenders_apify=error'; } }
    // باقي مصادر الخليج المجانية (البحرين…): سحب يومي موحّد بنفس طريقة اعتماد
    if (function_exists('tnd_bahrain_tick')) { try { $bh = tnd_bahrain_tick(); if ($bh !== '') $out[] = 'tenders_bahrain: ' . $bh; } catch (Throwable $t) { $out[] = 'tenders_bahrain=error'; } }
    if (function_exists('tnd_tanafos_tick')) { try { $tf = tnd_tanafos_tick(); if ($tf !== '') $out[] = 'tenders_tanafos: ' . $tf; } catch (Throwable $t) { $out[] = 'tenders_tanafos=error'; } }
    if (function_exists('tnd_forsah_tick')) { try { $fr = tnd_forsah_tick(); if ($fr !== '') $out[] = 'tenders_forsah: ' . $fr; } catch (Throwable $t) { $out[] = 'tenders_forsah=error'; } }
    // مصادر الخليج (الإمارات/قطر/الكويت/عُمان عبر Tenders Arabia، وكل الخليج عبر GCC Tender News) — سحب كل ساعة
    foreach (['uae', 'qatar', 'kuwait', 'oman', 'gcc'] as $gk) {
        $gfn = 'tnd_' . $gk . '_tick'; if (!function_exists($gfn)) continue;
        try { @set_time_limit(120); $gr = (string)$gfn(); if ($gr !== '') $out[] = 'tenders_' . $gk . ': ' . $gr; } catch (Throwable $t) { $out[] = 'tenders_' . $gk . '=error'; }
    }
    // المصادر العامة (tender_feeds.json): كل مصدر كل 6 ساعات
    if (function_exists('tndf_tick')) { try { @set_time_limit(180); $fr2 = tndf_tick(); if ($fr2 !== '') $out[] = $fr2; } catch (Throwable $t) { $out[] = 'tenders_feeds=error'; } }
    // ترسيات العقود (جدول مستقل) — سحب كل ساعة
    if (function_exists('tnd_awards_tick')) { try { @set_time_limit(120); $awr = tnd_awards_tick(); if ($awr !== '') $out[] = $awr; } catch (Throwable $t) { $out[] = 'awards=error'; } }
    // الترسيات المرساة مجانًا: حصّاد من اعتماد مباشرةً — دفعة صغيرة كل تشغيلة، بمؤشّر بيلفّ على المنافسات المقفولة
    $bidsDue = strtotime((string)setting('tb_last_run', '2000-01-01')) < time() - 45 * 60; if ($bidsDue) save_setting('tb_last_run', gmdate('Y-m-d H:i:s')); // جولة واحدة في الساعة مهما تكرر استدعاء هذا الملف
    if ($bidsDue && function_exists('taw_harvest') && function_exists('taw_free_on') && taw_free_on()) {
        try { @set_time_limit(300); $hv = taw_harvest(40); if (($hv['scanned'] ?? 0) > 0) $out[] = 'tenders_awards_free: scan ' . $hv['scanned'] . ' aw ' . ($hv['awarded'] ?? 0) . ' ing ' . ($hv['ingested'] ?? 0) . (!empty($hv['failed']) ? ' fail ' . $hv['failed'] : ''); }
        catch (Throwable $t) { $out[] = 'awards_free=error'; }
    }
    // محاضر فتح العروض في البحرين: المتقدمون ومبالغهم
    if ($bidsDue && function_exists('tb_bahrain_tick')) { try { @set_time_limit(120); $bh = tb_bahrain_tick(); $out[] = 'bids_bahrain: pages ' . $bh['pages'] . ' hit ' . $bh['hit'] . ($bh['fail'] ? ' fail ' . $bh['fail'] : ''); } catch (Throwable $t) { $out[] = 'bids_bahrain=error'; } }
    // العرض الإنجليزي للمنافسات: ترجمة الجديد مرة في الساعة، على رصيد الشركات التي شغّلت الذكاء الاصطناعي في المنافسات
    if ($bidsDue && function_exists('tnl_queue')) {
        try {
            $tl0 = microtime(true);
            $lws = array_map('intval', db()->query("SELECT w.id FROM workspaces w JOIN settings s ON s.name = CONCAT('tnd_ai_on_', w.id) AND s.value = '1' WHERE " . ws_access_where('w') . ' ORDER BY w.id')->fetchAll(PDO::FETCH_COLUMN));
            $rot = (int)setting('tnl_rot', '0'); usort($lws, function ($a, $b) use ($rot) { return [$a <= $rot, $a] <=> [$b <= $rot, $b]; }); // الترجمة مشتركة: كل تشغيل يبدأ بشركة غير السابقة
            foreach ($lws as $lw) {
                if (microtime(true) - $tl0 > 60) break; save_setting('tnl_rot', (string)$lw); @set_time_limit(120);
                $n = (int)ai_as_workspace((int)$lw, fn() => tnd_ai_on() ? tnl_fill(tnl_queue(240), count($lws) > 1 ? 25 : 45, 240) + (function_exists('taws_enrich') ? taws_enrich(30) : 0) : 0); /* وتعريب أخبار الترسيات الجديدة */ if ($n) $out[] = 'ws ' . (int)$lw . ': tenders_en+' . $n;
            }
        } catch (Throwable $t) { $out[] = 'tenders_translate=error'; }
    }
    // نسخة للقراءة بس من المنافسات الحقيقية للديمو (كل نص ساعة بالكتير)
    if (function_exists('tnd_feed_export')) { try { tnd_feed_export(); } catch (Throwable $t) {} }
    if (function_exists('mm_tick_all')) { try { $mm = mm_tick_all(); if ($mm !== '') $out[] = 'market_mail: ' . $mm; } catch (Throwable $t) { $out[] = 'market_mail=error'; } }
    // مستندات الموردين: تنبيه قبل انتهائها بشهر وعند انتهائها (داخل المنصة فقط)
    if (function_exists('vendors_docs_tick_all')) { try { $vd = vendors_docs_tick_all(); if ($vd) $out[] = 'vendor_docs: ' . $vd; } catch (Throwable $t) { $out[] = 'vendor_docs=error'; } }
    // المنافسات والمناقصات: تنبيه بالجديد المطابق لكل شركة عندها معرفة (الكلمات بتيجي من معرفتها)
    try {
        foreach (db()->query("SELECT DISTINCT k.workspace_id FROM kb_sections k JOIN workspaces w ON w.id = k.workspace_id WHERE " . ws_access_where('w') . " AND k.section IN ('company', 'services', 'frame_ref')")->fetchAll(PDO::FETCH_COLUMN) as $tw) {
            try { $n = (int)ai_as_workspace((int)$tw, function () { return function_exists('tnd_tick') ? tnd_tick() : 0; }); if ($n) $out[] = 'ws ' . (int)$tw . ': tenders+' . $n; }
            catch (Throwable $t) { $out[] = 'ws ' . (int)$tw . ': tenders=error'; }
        }
    } catch (Throwable $t) {}
    // تتبّع تغيّر الوظائف: للشركات اللي مربوطة Apollo ومفعّلة الميزة، مرة في اليوم (بيصرف كريديت فمحسوب بسقف)
    try {
        $jcToday = gmdate('Y-m-d');
        foreach (db()->query("SELECT DISTINCT c.workspace_id FROM connectors c JOIN workspaces w ON w.id = c.workspace_id WHERE c.provider = 'apollo' AND " . ws_access_where('w') . "")->fetchAll(PDO::FETCH_COLUMN) as $jw) {
            try { $n = (int)ai_as_workspace((int)$jw, function () use ($jcToday) {
                if (!function_exists('crm_jobchange_tick') || !crm_jobtrack_on()) return 0;
                if ((string)setting('crm_jobtrack_day_' . (int)ws('id'), '') === $jcToday) return 0; // مرة في اليوم
                save_setting('crm_jobtrack_day_' . (int)ws('id'), $jcToday);
                return crm_jobchange_tick();
            }); if ($n) $out[] = 'ws ' . (int)$jw . ': jobchange+' . $n; }
            catch (Throwable $t) { $out[] = 'jobchange=error'; }
        }
    } catch (Throwable $t) {}
    // متابعة المنافسين: لكل الشركات (حتى اللي مش مربوطة بالنشر)، كل منافس مرة في اليوم
    try {
        foreach (db()->query("SELECT DISTINCT c.workspace_id FROM competitors c JOIN workspaces w ON w.id = c.workspace_id WHERE " . ws_access_where('w') . "")->fetchAll(PDO::FETCH_COLUMN) as $cw) {
            try { $n = (int)ai_as_workspace((int)$cw, function () { $k = function_exists('comp_tick') ? comp_tick(10) : 0; if (function_exists('ca_lib_tick')) { try { $k += ca_lib_tick(); } catch (Throwable $e) {} } if (function_exists('cs_tick')) { try { $k += cs_tick(4); } catch (Throwable $e) {} } if (function_exists('ca_tick')) { try { $k += ca_tick(3); } catch (Throwable $e) {} } if (function_exists('cw_rank_tick')) { try { cw_rank_tick(); } catch (Throwable $e) {} } if (function_exists('cg_tick')) { try { $k += cg_tick(3); } catch (Throwable $e) {} } if (function_exists('cmp_alert_tick')) { try { if (cmp_disc_pending()) cmp_disc_collect(); cmp_alert_tick(); cmp_digest_tick(); } catch (Throwable $e) {} } return $k; }); if ($n) $out[] = 'ws ' . (int)$cw . ': competitors+' . $n; }
            catch (Throwable $t) { $out[] = 'ws ' . (int)$cw . ': competitors=error'; }
        }
    } catch (Throwable $t) {}
    try { $pt = function_exists('partner_tick') ? partner_tick() : ''; if ($pt !== '') $out[] = $pt; } catch (Throwable $t) { $out[] = 'partners=error'; }
    try { if (($lt = libs_tick()) !== '') $out[] = $lt; } catch (Throwable $t) { $out[] = 'libs=error'; } // ثغرات المكتبات المضمّنة، مرة في الأسبوع
    save_setting('cron_last_run', gmdate('Y-m-d H:i:s'));
    if (function_exists('po_jobs_record')) po_jobs_record($out, (int)(microtime(true) - $GLOBALS['cron_t0']));
} finally {
    save_setting('cron_running', '0');
    try { db()->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '_cron'))"); } catch (Throwable $e) {}
}
// خطط المحتوى آخرًا وبعد فكّ القفل: كتابة منشور قد تأخذ دقائق، فلا تحجز بقية المهام. لكل خطة قفلها، فلا تتكرر خطوة أو صورة لو تداخل تشغيلان
$GLOBALS['cron_t0'] = microtime(true); @set_time_limit(600);
if (function_exists('cpl_tick')) foreach ($rows ?? [] as $w) {
    try { $n = (int)ai_as_workspace((int)$w['id'], function () use ($w) { return cpl_tick((int)$w['id']); }); $cplN = ($cplN ?? 0) + $n; if ($n) $out[] = 'ws ' . (int)$w['id'] . ': cplan+' . $n; }
    catch (Throwable $t) { $out[] = 'ws ' . (int)$w['id'] . ': cplan=error'; error_log('cron cplan: ' . $t->getMessage()); }
}
// تكملة فورية: لو لسه فيه توليد محتوى شغّال، نشغّل الكرون مرة تانية فورًا بدل انتظار الساعة الجاية
// (سلسلة محدودة بعمق أقصى عشان ما تجريش للأبد؛ القفل بيمنع تشغيلين في نفس الوقت)
$depth = (int)($_GET['d'] ?? 0);
if ($depth < 40 && !empty($cplN) && function_exists('cpl_pending_any') && cpl_pending_any()) {
    $nextUrl = base_url() . '/index.php?p=cron&only=cplan&d=' . ($depth + 1);
    $ch = net_curl_init($nextUrl);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => ['X-Cron-Token: ' . $token], CURLOPT_TIMEOUT_MS => 300, CURLOPT_NOSIGNAL => 1, CURLOPT_CONNECTTIMEOUT => 2]);
    @curl_exec($ch); @curl_close($ch); // fire-and-forget؛ ما بنستناش الرد
    $out[] = 'continue d=' . ($depth + 1);
}
if ($only) { echo "ok\n" . implode("\n", $out) . "\n"; exit; }
// ردود الموردين على طلبات التسعير المفتوحة: قراءة فقط، ولا اتصال بأي بريد إن لم توجد طلبات مفتوحة
try { if (function_exists('vi_tick')) { $vi = vi_tick(); if ($vi['boxes'] || $vi['errors']) $out[] = 'rfq_inbox boxes=' . $vi['boxes'] . ' added=' . $vi['added'] . ' errors=' . count($vi['errors']); } } catch (Throwable $e) { $out[] = 'rfq_inbox error'; }
try { if (function_exists('gr_keep_on') && gr_keep_on()) db()->exec('DELETE FROM grow_reports WHERE saved_at < UTC_TIMESTAMP() - INTERVAL ' . GR_KEEP_DAYS . ' DAY'); } catch (Throwable $e) { $out[] = 'grow_reports error'; } // التقارير المجانية المنتهية
try { if (function_exists('gen_jobs_tick') && ($gj = gen_jobs_tick()) !== '') $out[] = $gj; } catch (Throwable $e) { $out[] = 'gen_jobs error'; } // صور وفيديوهات اكتملت بعد أن أغلق صاحبها الصفحة
try { if (function_exists('mk_tick') && ($mk = mk_tick()) !== '') $out[] = $mk; } catch (Throwable $e) { $out[] = 'mail_marks error'; } // رسائل مؤجلة وتذكير بمن لم يرد
try { if (function_exists('mpl_tick') && ($mp = mpl_tick()) !== '') $out[] = $mp; } catch (Throwable $e) { $out[] = 'mail_pull error'; } // سحب أُغلقت صفحته قبل أن يكتمل
try { if (function_exists('sq_tick') && ($sq = sq_tick()) !== '') $out[] = $sq; } catch (Throwable $e) { $out[] = 'mail_seq error'; } // متابعات كتبها أصحابها، وتتوقف عند الرد
try { if (function_exists('mv_tick') && ($mv = mv_tick()) !== '') $out[] = $mv; } catch (Throwable $e) { $out[] = 'mail_voice error'; } // ملخص البريد الصباحي لمن فعّله
echo "ok\n" . implode("\n", $out) . "\n";
exit;
