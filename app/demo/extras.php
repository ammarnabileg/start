<?php
/**
 * زرع إضافي لكل شركة تجريبية — يملا الأقسام اللي كانت بتظهر فاضية في الديمو:
 * فريق العمل، سجل النشاط، قاعدة المعرفة، مكتبة الوسائط، مخزون المحتوى، المواعيد والزيارات والإيميلات،
 * الحملات، الرسائل الجماعية، استهلاك الذكاء الاصطناعي، قواعد التنبيهات وجدول التقارير.
 * كل البيانات اصطناعية، والإيميلات @demo.invalid (نطاق محجوز مش بيستقبل بريد).
 */

function demo_seed_extras(int $wid, string $ind, array $T): void
{
    $pdo = db(); $now = time(); $day = 86400;
    mt_srand(crc32('extras|' . $wid));

    // ---------- تكاملات محاكاة (بدون أي مفاتيح حقيقية؛ الاتصال الخارجي مقفول على مستوى الشبكة) ----------
    foreach (['apollo' => 'Apollo (simulated)', 'apify' => 'Apify (simulated)', 'openrouter' => 'AI (simulated)'] as $prov => $lbl)
        save_connector($pdo, $wid, $prov, ['api_key' => 'demo-simulated-' . $prov], ['demo' => true], $lbl, $lbl);

    // ---------- الفريق ----------
    $mkRole = function (string $n, array $p) use ($pdo, $wid): string { $pdo->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)')->execute([$wid, $n, json_encode(array_merge($p, [PERM_MARK]))]); return 'r' . (int)$pdo->lastInsertId(); };
    $rMan = $mkRole('مدير', array_values(array_diff(all_permissions(), ['settings.manage']))); $rPub = $mkRole('مسؤول النشر', ['posts.view', 'posts.create', 'posts.manage', 'inbox.reply', 'comments.reply', 'analytics.view']); $rSee = $mkRole('مطّلع', ['posts.view', 'analytics.view']);
    $team = [['سارة المطيري', $rMan], ['خالد الحربي', $rPub], ['نورة الشمري', $rPub], ['فيصل الدوسري', $rSee]];
    $uids = [];
    foreach ($team as $i => [$nm, $role]) {
        $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, 'editor')")->execute([$nm, 'team-' . $wid . '-' . $i . '@demo.invalid', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT, ['cost' => 4])]);
        $uid = (int)$pdo->lastInsertId(); $uids[] = $uid;
        $pdo->prepare("INSERT IGNORE INTO workspace_users (workspace_id, user_id, role, status) VALUES (?, ?, ?, 'active')")->execute([$wid, $uid, $role]);
    }

    // ---------- سجل النشاط ----------
    $acts = [['post.create', 'منشور جديد: ' . ($T['products'][0] ?? '')], ['inbox.reply', 'رد على رسالة عميل'], ['comment.reply', 'رد على تعليق'], ['post.update', 'تعديل موعد منشور'],
        ['broadcast.send', 'إرسال رسالة جماعية'], ['inbox.assign', 'تحويل محادثة لزميل'], ['comment.reply_bulk', 'رد جماعي على 12 تعليق'], ['post.create', 'منشور جديد: ' . ($T['products'][1] ?? '')]];
    $rows = [];
    for ($i = 0; $i < 24; $i++) { [$a, $d] = $acts[$i % count($acts)]; $rows[] = [$uids[$i % count($uids)], $wid, $a, $d, date('Y-m-d H:i:s', $now - $i * 5400 - mt_rand(0, 3000))]; }
    demo_bulk('activity_log', ['user_id', 'workspace_id', 'action', 'details', 'created_at'], $rows);

    // ---------- قاعدة المعرفة ----------
    $prod = (array)($T['products'] ?? []);
    $kb = [
        'company' => ['name' => $T['name_ar'] ?? $T['name'], 'industry' => $T['label_ar'] ?? '', 'tagline' => mb_substr((string)($T['desc_ar'] ?? ''), 0, 120), 'about' => (string)($T['desc_ar'] ?? ''),
            'branches' => ($T['city'] ?? 'الرياض') . ' — الفرع الرئيسي (عنوان تجريبي)', 'service_area' => 'المملكة العربية السعودية ودول الخليج', 'payment' => 'مدى، فيزا، Apple Pay، تحويل بنكي', 'delivery' => 'توصيل خلال 2–4 أيام عمل'],
        'contact' => ['website' => 'https://' . strtolower(preg_replace('/[^a-z]/i', '', (string)$T['name'])) . '.example', 'mail' => 'info@' . strtolower(preg_replace('/[^a-z]/i', '', (string)$T['name'])) . '.example', 'phone' => '+966 11 555 0100', 'whatsapp' => '+966 55 501 0100', 'maps' => '', 'social' => 'Instagram, TikTok, X, LinkedIn'],
        'hours' => ['sat' => '9 ص – 11 م', 'sun' => '9 ص – 11 م', 'mon' => '9 ص – 11 م', 'tue' => '9 ص – 11 م', 'wed' => '9 ص – 11 م', 'thu' => '9 ص – 12 م', 'fri' => '4 م – 12 م', 'notes' => 'مغلق أول أيام العيد'],
        'services' => ['rows' => array_map(function ($p, $i) { return ['name' => $p, 'price' => (string)(150 + $i * 85) . ' ر.س', 'details' => 'تفاصيل تجريبية عن ' . $p]; }, array_slice($prod, 0, 8), array_keys(array_slice($prod, 0, 8)))],
        'faq' => ['rows' => [['q' => 'ما طرق الدفع المتاحة؟', 'a' => 'مدى وفيزا وApple Pay والتحويل البنكي.'], ['q' => 'كم مدة التوصيل؟', 'a' => 'من يومين إلى أربعة أيام عمل.'], ['q' => 'هل يوجد ضمان؟', 'a' => 'نعم، ضمان سنة على جميع المنتجات.'], ['q' => 'كيف أتواصل مع خدمة العملاء؟', 'a' => 'عبر واتساب أو الهاتف طوال ساعات العمل.']]],
        'focus' => ['text' => 'التركيز هذا الشهر: ' . ($T['campaigns'][0] ?? 'حملة الموسم')],
        'audience' => ['who' => implode('، ', (array)($T['roles'] ?? [])), 'traits' => 'يتابعون إنستغرام وتيك توك، ويقارنون الأسعار قبل الشراء', 'problem' => 'يبحثون عن جودة موثوقة وخدمة سريعة', 'objections' => 'السعر، مدة التوصيل، سياسة الاسترجاع'],
        'frame_ref' => ['category' => $T['label_ar'] ?? '', 'competitors' => implode('، ', array_slice(demo_comp_names($ind), 0, 5))],
        'pod' => ['text' => 'خدمة أسرع وتجربة أوضح من المنافسين (نص تجريبي)'], 'rtb' => ['text' => 'أكثر من 10 آلاف عميل وتقييم 4.7 (أرقام تجريبية)'],
    ];
    $ks = $pdo->prepare('INSERT INTO kb_sections (workspace_id, section, data, updated_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE data = VALUES(data)');
    foreach ($kb as $sec => $data) $ks->execute([$wid, $sec, json_encode($data, JSON_UNESCAPED_UNICODE)]);

    // ---------- مكتبة الوسائط: صور PNG حقيقية صغيرة في مجلد الديمو ----------
    $dir = UPLOADS_DIR . '/media/' . $wid; if (!is_dir($dir)) @mkdir($dir, 0750, true);
    $mi = $pdo->prepare('INSERT INTO media_files (workspace_id, folder, name, mime, size, width, height, path, tags, uploaded_by, created_at, sha1, starred) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $folders = ['المنتجات', 'الحملات', 'الهوية', 'Content bank'];
    $mediaIds = [];
    foreach (demo_media_pngs($T) as $i => $bytes) {
        $fn = 'demo_' . $i . '_' . substr(sha1($wid . '-' . $i), 0, 10) . '.png'; @file_put_contents($dir . '/' . $fn, $bytes);
        $mi->execute([$wid, $folders[$i % 4], ($prod[$i % max(1, count($prod))] ?? 'صورة') . '.png', 'image/png', strlen($bytes), 800, 800, $fn, '', $uids[$i % count($uids)], date('Y-m-d H:i:s', $now - $i * 3 * $day), sha1($bytes), $i < 2 ? 1 : 0]);
        $mediaIds[] = (int)$pdo->lastInsertId();
    }

    // ---------- خطة محتوى + مخزون المحتوى ----------
    $pdo->prepare("INSERT INTO cp_plans (workspace_id, user_id, name, goal, cnt, stage, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, 'done', 'done', ?, NOW())")
        ->execute([$wid, $uids[0], 'خطة ' . ($T['campaigns'][0] ?? 'الشهر'), 'زيادة المبيعات والتفاعل خلال الشهر (هدف تجريبي)', 12, date('Y-m-d H:i:s', $now - 9 * $day)]);
    $plan = (int)$pdo->lastInsertId();
    $ci = $pdo->prepare('INSERT INTO cp_items (plan_id, workspace_id, seq, topic, linkedin, x, headline, image_prompt, status, media_ids, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,NOW())');
    $tpl = (array)($T['post_tpl'] ?? ['{p}']);
    for ($i = 0; $i < 12; $i++) { $p = $prod[$i % max(1, count($prod))] ?? 'منتجنا'; $txt = str_replace(['{p}', '{c}'], [$p, $T['city'] ?? 'الرياض'], $tpl[$i % count($tpl)]);
        $ci->execute([$plan, $wid, $i + 1, (string)($T['pillars'][$i % max(1, count($T['pillars'] ?? [1]))] ?? 'محتوى') . ': ' . $p, $txt, mb_substr($txt, 0, 270), mb_substr($p, 0, 60), 'صورة منتج احترافية لـ ' . $p . ' بإضاءة طبيعية', $i < 8 ? 'approved' : 'draft', json_encode($mediaIds ? [$mediaIds[$i % count($mediaIds)]] : [])]); }

    // ---------- مواعيد وزيارات وإيميلات مرتبطة بالعملاء ----------
    $leads = $pdo->prepare('SELECT id FROM crm_leads WHERE workspace_id = ? ORDER BY id DESC LIMIT 40'); $leads->execute([$wid]); $L = $leads->fetchAll(PDO::FETCH_COLUMN);
    if ($L) {
        $b = $pdo->prepare('INSERT INTO crm_bookings (workspace_id, lead_id, start_at, created_at, len) VALUES (?,?,?,NOW(),?)');
        for ($i = 0; $i < 10; $i++) $b->execute([$wid, $L[$i % count($L)], date('Y-m-d H:00:00', $now + ($i - 3) * $day + (10 + $i % 6) * 3600), [30, 45, 60][$i % 3]]);
        $rows = [];
        foreach (['/pricing', '/products', '/offers', '/contact', '/'] as $k => $u) for ($i = 0; $i < 6; $i++) $rows[] = [$wid, $L[($i * 5 + $k) % count($L)], 'https://site.example' . $u, $u === '/pricing' ? 1 : 0, date('Y-m-d H:i:s', $now - mt_rand(0, 14 * $day))];
        demo_bulk('crm_visits', ['workspace_id', 'lead_id', 'url', 'hot', 'created_at'], $rows); $rows = [];
        
        for ($i = 0; $i < 25; $i++) { $op = mt_rand(0, 4); $cl = $op ? mt_rand(0, 2) : 0; $at = $now - mt_rand(1, 30) * $day;
            $rows[] = ([$wid, $L[$i % count($L)], $uids[$i % count($uids)], bin2hex(random_bytes(16)), ['عرض سعر مخصص لكم', 'متابعة اجتماعنا', 'دعوة لزيارة المعرض', 'تفاصيل الباقة المقترحة'][$i % 4], $op, $cl, $op ? date('Y-m-d H:i:s', $at + 3600) : null, $cl ? date('Y-m-d H:i:s', $at + 7200) : null, date('Y-m-d H:i:s', $at)]); }
        demo_bulk('crm_mails', ['workspace_id', 'lead_id', 'user_id', 'token', 'subject', 'opens', 'clicks', 'opened_at', 'clicked_at', 'created_at'], $rows);
    }

    // ---------- حملات تسويقية ورسائل جماعية ----------
    $cm = $pdo->prepare("INSERT INTO campaigns (workspace_id, name, service, start_at, end_at, coupon, mode, created_by, created_at) VALUES (?,?,?,?,?,?, 'coupon', ?, ?)");
    foreach (array_slice((array)($T['campaigns'] ?? []), 0, 4) as $i => $c) $cm->execute([$wid, $c, $prod[$i] ?? '', date('Y-m-d', $now - (30 - $i * 10) * $day), date('Y-m-d', $now + ($i * 7 + 5) * $day), 'DEMO' . (10 + $i * 5), $uids[0], date('Y-m-d H:i:s', $now - (32 - $i * 10) * $day)]);
    $mc = $pdo->prepare('INSERT INTO msg_campaigns (workspace_id, user_id, name, message, personalize, per_minute, status, total, sent, failed, skipped, created_at, finished_at) VALUES (?,?,?,?,1,20,?,?,?,?,?,?,?)');
    foreach ([['عرض نهاية الأسبوع', 'done', 840], ['تذكير بالعرض', 'done', 620], ['إطلاق المجموعة الجديدة', 'paused', 1200]] as $i => [$n, $st, $tot]) {
        $sent = $st === 'done' ? $tot - 14 : 430; $mc->execute([$wid, $uids[0], $n, 'مرحبًا {{name}}، ' . $n . ' متاح الآن 🎁 (رسالة تجريبية)', $st, $tot, $sent, 9, 5, date('Y-m-d H:i:s', $now - (20 - $i * 6) * $day), $st === 'done' ? date('Y-m-d H:i:s', $now - (20 - $i * 6) * $day + 7200) : null]); }

    // ---------- استهلاك الذكاء الاصطناعي (محاكى، تكلفة صفرية) ----------
    $rows = [];
    foreach (['caption', 'reply', 'content_plan', 'insights', 'translate'] as $k => $task) for ($i = 0; $i < 8; $i++) $rows[] = [$wid, $uids[$i % count($uids)], $task, 'demo', 'demo-simulated', mt_rand(300, 2500), mt_rand(100, 900), 0, 1, date('Y-m-d H:i:s', $now - mt_rand(0, 30) * $day)];
    demo_bulk('ai_usage', ['workspace_id', 'user_id', 'task', 'provider', 'model', 'tokens_in', 'tokens_out', 'cost', 'ok', 'created_at'], $rows);

    $pdo->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute(['crm_seqsync_last_' . $wid, json_encode(['at' => $now - 2400, 'events' => 46, 'replies' => 7, 'error' => ''])]);
    // ---------- تنبيهات وجدول تقارير ----------
    foreach ([['engagement_drop', 20], ['negative_review', 3], ['spend_spike', 30], ['no_reply', 60]] as [$r, $th]) $pdo->prepare('INSERT IGNORE INTO alert_rules (workspace_id, rule, enabled, threshold) VALUES (?,?,1,?)')->execute([$wid, $r, $th]);
    $pdo->prepare("INSERT IGNORE INTO report_schedules (workspace_id, recipients, frequency, lang, last_sent, last_result, updated_at) VALUES (?, ?, 'weekly', 'ar', ?, 'ok (simulated)', NOW())")->execute([$wid, 'manager@demo.invalid', date('Y-m-d H:i:s', $now - 3 * $day)]);
}

/** 8 صور PNG بألوان الهوية (بتتولد مرة لكل قطاع وتتخزن في الذاكرة لطلب واحد) */
function demo_media_pngs(array $T): array
{
    static $cache = [];
    $k = (string)($T['color'] ?? '') . ($T['mono'] ?? '');
    if (isset($cache[$k])) return $cache[$k];
    $hex = function ($h) { $h = ltrim((string)$h, '#'); return [hexdec(substr($h, 0, 2)), hexdec(substr($h, 2, 2)), hexdec(substr($h, 4, 2))]; };
    [$r1, $g1, $b1] = $hex($T['color'] ?? '#2563eb'); [$r2, $g2, $b2] = $hex($T['color2'] ?? '#111827');
    $font = ROOT_DIR . '/assets/fonts/app.ttf'; $out = [];
    for ($i = 0; $i < 8; $i++) {
        $im = imagecreatetruecolor(800, 800);
        for ($y = 0; $y < 800; $y += 4) { $t = $y / 800; $c = imagecolorallocate($im, (int)($r1 + ($r2 - $r1) * $t), (int)($g1 + ($g2 - $g1) * $t), (int)($b1 + ($b2 - $b1) * $t)); imagefilledrectangle($im, 0, $y, 799, $y + 3, $c); }
        $w = imagecolorallocatealpha($im, 255, 255, 255, 70); imagefilledellipse($im, 200 + $i * 60, 300 + ($i % 3) * 90, 360, 360, $w);
        $wt = imagecolorallocate($im, 255, 255, 255);
        if (is_file($font)) { imagettftext($im, 110, 0, 250, 470, $wt, $font, (string)($T['mono'] ?? 'AI')); imagettftext($im, 28, 0, 40, 760, $wt, $font, 'DEMO · ' . ($i + 1)); }
        ob_start(); imagepng($im, null, 6); $out[] = (string)ob_get_clean(); imagedestroy($im);
    }
    return $cache[$k] = $out;
}
