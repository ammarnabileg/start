<?php
/**
 * مولّد بيانات الديمو.
 *  - demo_template_ensure(): يبني بيانات خدمة النشر المشتركة للقطاع (قالب للقراءة فقط) مرة يوميًا
 *    عشان كل التواريخ تفضل نسبية لليوم (Dynamic dates) بدون تعديل بيانات الزوار.
 *  - demo_seed_workspace(): يزرع جداول المنصة (CRM، المنافسين، الأهداف...) لشركة زائر واحدة.
 * كل الأرقام في الواجهة بتتحسب من السجلات دي بنفس معادلات المنصة (مفيش أرقام مكتوبة في الواجهة).
 */

function demo_names(): array
{
    return [
        'f' => ['سارة', 'نورة', 'ريم', 'لمى', 'هيا', 'جود', 'دانة', 'منيرة', 'عبير', 'أمل', 'شهد', 'رغد', 'لين', 'غادة', 'مها', 'العنود'],
        'm' => ['محمد', 'عبدالله', 'فهد', 'خالد', 'سلطان', 'تركي', 'فيصل', 'ماجد', 'نايف', 'بندر', 'سعود', 'عمر', 'يوسف', 'راكان', 'مشاري', 'عبدالعزيز'],
        'l' => ['العتيبي', 'القحطاني', 'الشهري', 'الغامدي', 'الحربي', 'الزهراني', 'المطيري', 'الدوسري', 'السبيعي', 'العنزي', 'الشمري', 'البقمي', 'الرشيدي', 'الجهني', 'الأحمدي', 'المالكي'],
        'cities' => ['الرياض', 'جدة', 'الدمام', 'مكة المكرمة', 'المدينة المنورة', 'الخبر', 'أبها', 'تبوك', 'بريدة', 'الطائف'],
    ];
}
function demo_rand_name(): string { $N = demo_names(); return (mt_rand(0, 1) ? $N['f'][mt_rand(0, 15)] : $N['m'][mt_rand(0, 15)]) . ' ' . $N['l'][mt_rand(0, 15)]; }
function demo_iso(int $t): string { return gmdate('Y-m-d\TH:i:s.000\Z', $t); }
function demo_pick(array $a) { return $a[mt_rand(0, count($a) - 1)]; }

/** مفاتيح القوالب للقطاع: القطاع نفسه + عملاء الوكالة */
function demo_template_keys(string $ind): array
{
    $I = demo_industries()[$ind]; $k = [$ind => $I];
    foreach ((array)($I['clients'] ?? []) as $i => $c) {
        $sub = demo_industries()[$c['sub']];
        $k[$ind . ':c' . $i] = array_merge($sub, ['name' => $c['name'], 'name_ar' => $c['name_ar'], 'color' => $c['color'], 'mono' => $c['mono'], 'clients' => [],
            'accounts' => array_map(function ($a) use ($c) { return [$a[0], strtolower(str_replace(' ', '', $c['name'])) . ($a[0] === 'whatsapp' ? '' : ''), (int)round($a[2] * 0.18)]; }, array_slice($sub['accounts'], 0, 5)),
            'kpi' => ['spend30' => $sub['kpi']['spend30'] * 0.12, 'reach30' => $sub['kpi']['reach30'] * 0.15, 'leads30' => $sub['kpi']['leads30'] * 0.1, 'orders30' => max(5, $sub['kpi']['orders30'] * 0.1)] + $sub['kpi'],
            'posts_n' => 500, 'leads_n' => 120, 'companies_n' => 20]);
    }
    return $k;
}
function demo_tpl_key_for(string $ind, ?array $brand): string
{
    if ($brand && isset($brand['clientOf'])) foreach ((array)demo_industries()[$ind]['clients'] as $i => $c) if ($c['name'] === $brand['name']) return $ind . ':c' . $i;
    return $ind;
}

/** يبني القالب لو مش مبني النهارده (أو اتغيرت نسخة البذرة) */
function demo_template_ensure(string $ind): void
{
    $today = gmdate('Y-m-d');
    $st = db()->prepare('SELECT anchor, seed_version FROM demo_templates WHERE industry = ?'); $st->execute([$ind]); $r = $st->fetch();
    if ($r && $r['anchor'] === $today && (int)$r['seed_version'] === DEMO_SEED_VERSION) return;
    // قفل عشان طلبين في نفس اللحظة مايبنوش مرتين
    $lk = db()->query("SELECT GET_LOCK('demo_tpl_" . preg_replace('/[^a-z-]/', '', $ind) . "', 30)")->fetchColumn();
    try {
        $st->execute([$ind]); $r = $st->fetch();
        if ($r && $r['anchor'] === $today && (int)$r['seed_version'] === DEMO_SEED_VERSION) return;
        $t0 = microtime(true);
        foreach (demo_template_keys($ind) as $key => $T) demo_build_template($key, $T);
        db()->prepare('REPLACE INTO demo_templates (industry, anchor, seed_version, built_at, ms) VALUES (?, ?, ?, NOW(), ?)')->execute([$ind, $today, DEMO_SEED_VERSION, (int)((microtime(true) - $t0) * 1000)]);
    } finally { db()->query("SELECT RELEASE_LOCK('demo_tpl_" . preg_replace('/[^a-z-]/', '', $ind) . "')"); }
}

/** يكتب صفوف قالب واحد في demo_z (scope t:<key>) */
function demo_build_template(string $key, array $T): void
{
    $scope = 't:' . $key; $pdo = db();
    $pdo->prepare('DELETE FROM demo_z WHERE scope = ?')->execute([$scope]);
    mt_srand(crc32($key . '|' . DEMO_SEED_VERSION));
    $now = time(); $day = 86400; $K = $T['kpi'];
    $rows = [];
    $add = function (string $coll, string $id, array $d, int $ts = 0, string $status = '') use (&$rows, $scope) { $rows[] = [$scope, $coll, $id, $ts, $status, json_encode($d, JSON_UNESCAPED_UNICODE)]; };
    $pid = 'prof_' . substr(md5($key), 0, 10);
    $add('profiles', $pid, ['_id' => $pid, 'name' => $T['name'], 'description' => $T['desc'], 'color' => $T['color'], 'isDefault' => true, 'createdAt' => demo_iso($now - 540 * $day)]);

    // الحسابات + معدل نمو يومي محسوب من هدف النمو
    $accs = [];
    foreach ($T['accounts'] as $i => [$pl, $user, $fol]) {
        $id = 'acc_' . substr(md5($key . $pl . $i), 0, 12);
        $g = $fol > 0 ? log(1 + (float)$K['growth']) / 180 * (0.8 + mt_rand(0, 40) / 100) : 0;
        $a = ['_id' => $id, 'platform' => $pl, 'username' => $user, 'displayName' => $T['name'], 'profilePicture' => '', 'followersCount' => $fol, 'isActive' => true, 'profileId' => ['_id' => $pid, 'name' => $T['name']], 'createdAt' => demo_iso($now - 520 * $day), '_growthDaily' => round($g, 6), 'metadata' => ['demo' => true]];
        $accs[] = $a; $add('accounts', $id, $a);
    }
    $social = array_values(array_filter($accs, function ($a) { return !in_array($a['platform'], ['whatsapp', 'googlebusiness'], true); }));
    $totalFol = array_sum(array_column($social, 'followersCount')) ?: 1;

    // المنشورات: 18 شهر لورا + 30 يوم قدام. حد أقصى 1500 منشور منشور (للأداء)
    $nPub = min(1500, (int)$T['posts_n']);
    $recentShare = 30 / 540 * 1.6; // آخر شهر أنشط من المتوسط
    $nRecent = max(20, (int)round($nPub * $recentShare));
    $reachPerRecent = $K['reach30'] / $nRecent; $er = (float)$K['er'] / 100;
    $hours = [9, 12, 13, 17, 19, 20, 21, 22];
    $pubTimes = [];
    for ($i = 0; $i < $nRecent; $i++) $pubTimes[] = $now - mt_rand(1, 30 * $day - 3600);
    for ($i = $nRecent; $i < $nPub; $i++) $pubTimes[] = $now - mt_rand(30 * $day, 540 * $day);
    $tplPosts = $T['post_tpl']; $prods = $T['products'];
    $commented = [];
    foreach ($pubTimes as $n => $t) {
        $t = strtotime(gmdate('Y-m-d', $t) . ' ' . (demo_pick($hours) - 3) . ':' . sprintf('%02d', mt_rand(0, 59)) . ':00 UTC');
        $acc = $social[mt_rand(0, count($social) - 1)];
        $age = ($now - $t) / $day; $trend = pow(1 + (float)$K['growth'], -$age / 180); // الأقدم أقل أداء (نمو إيجابي واقعي)
        $w = $acc['followersCount'] / $totalFol * count($social);
        $reach = (int)max(50, $reachPerRecent * $trend * (0.45 + mt_rand(0, 110) / 100) * (0.6 + 0.4 * $w));
        $imp = (int)($reach * (1.25 + mt_rand(0, 30) / 100));
        $eng = $reach * $er * (0.6 + mt_rand(0, 80) / 100);
        $likes = (int)($eng * .78); $com = (int)($eng * .08); $sh = (int)($eng * .07); $sv = (int)($eng * .07);
        $clicks = (int)($reach * (0.008 + mt_rand(0, 12) / 1000));
        $content = str_replace(['{p}', '{c}'], [demo_pick($prods), demo_pick(demo_names()['cities'])], demo_pick($tplPosts));
        $id = 'post_' . substr(md5($key . 'p' . $n), 0, 14);
        $media = mt_rand(0, 9) < 7 ? [['type' => mt_rand(0, 3) ? 'image' : 'video', 'url' => demo_media_url($T, $n)]] : [];
        $p = ['_id' => $id, 'content' => $content, 'status' => 'published', 'platform' => $acc['platform'], 'scheduledFor' => demo_iso($t), 'publishedAt' => demo_iso($t), 'createdAt' => demo_iso($t - 86400), 'timezone' => 'Asia/Riyadh', 'mediaItems' => $media,
            'platforms' => [['platform' => $acc['platform'], 'accountId' => $acc['_id'], 'username' => $acc['username'], 'status' => 'published', 'publishedAt' => demo_iso($t), 'platformPostId' => 'sim_' . $n, 'platformPostUrl' => '#demo-simulated-post']],
            'analytics' => ['impressions' => $imp, 'reach' => $reach, 'likes' => $likes, 'comments' => $com, 'shares' => $sh, 'saves' => $sv, 'clicks' => $clicks, 'views' => $media && $media[0]['type'] === 'video' ? (int)($imp * .8) : 0, 'engagementRate' => $reach ? round(($likes + $com + $sh + $sv) / $reach * 100, 2) : 0]];
        $add('posts', $id, $p, $t, 'published');
        if ($n < 30 && count($commented) < 25) $commented[] = $p;
    }
    // مجدول قدام + مسودات + فشل (حالات حقيقية للتجربة)
    for ($i = 0; $i < 36; $i++) {
        $t = strtotime(gmdate('Y-m-d', $now + mt_rand(1, 30) * $day) . ' ' . (demo_pick($hours) - 3) . ':00:00 UTC'); $acc = demo_pick($social);
        if ($i < 8) $t = $i === 0 ? $now + 2 * 3600 : strtotime(gmdate('Y-m-d', $now + $i * $day) . ' ' . (demo_pick($hours) - 3) . ':00:00 UTC'); // أول 8: كل يوم من الأسبوع الجاي فيه منشور مجدول
        $id = 'post_s' . substr(md5($key . 's' . $i), 0, 13);
        $add('posts', $id, ['_id' => $id, 'content' => str_replace(['{p}', '{c}'], [demo_pick($prods), $T['city']], demo_pick($tplPosts)), 'status' => 'scheduled', 'platform' => $acc['platform'], 'scheduledFor' => demo_iso($t), 'createdAt' => demo_iso($now - mt_rand(1, 5) * $day), 'timezone' => 'Asia/Riyadh', 'mediaItems' => [['type' => 'image', 'url' => demo_media_url($T, 900 + $i)]], 'platforms' => [['platform' => $acc['platform'], 'accountId' => $acc['_id'], 'username' => $acc['username'], 'status' => 'scheduled']], 'analytics' => []], $t, 'scheduled');
    }
    for ($i = 0; $i < 12; $i++) {
        $acc = demo_pick($social); $id = 'post_d' . substr(md5($key . 'd' . $i), 0, 13); $t = $now - mt_rand(0, 10) * $day;
        $add('posts', $id, ['_id' => $id, 'content' => 'مسودة: ' . str_replace(['{p}', '{c}'], [demo_pick($prods), $T['city']], demo_pick($tplPosts)), 'status' => 'draft', 'platform' => $acc['platform'], 'createdAt' => demo_iso($t), 'timezone' => 'Asia/Riyadh', 'mediaItems' => [], 'platforms' => [['platform' => $acc['platform'], 'accountId' => $acc['_id'], 'username' => $acc['username'], 'status' => 'draft']], 'analytics' => []], $t, 'draft');
    }
    for ($i = 0; $i < 2; $i++) {
        $acc = demo_pick($social); $id = 'post_f' . substr(md5($key . 'f' . $i), 0, 13); $t = $now - mt_rand(1, 6) * $day;
        $add('posts', $id, ['_id' => $id, 'content' => str_replace(['{p}', '{c}'], [demo_pick($prods), $T['city']], demo_pick($tplPosts)), 'status' => 'failed', 'platform' => $acc['platform'], 'scheduledFor' => demo_iso($t), 'createdAt' => demo_iso($t - 3600), 'timezone' => 'Asia/Riyadh', 'mediaItems' => [], 'platforms' => [['platform' => $acc['platform'], 'accountId' => $acc['_id'], 'username' => $acc['username'], 'status' => 'failed', 'errorMessage' => 'Simulated: token expired. Reconnect the account and retry.']], 'analytics' => []], $t, 'failed');
    }

    // المحادثات
    $chat = array_values(array_filter($accs, function ($a) { return in_array($a['platform'], ['instagram', 'facebook', 'whatsapp', 'x', 'tiktok', 'linkedin'], true); }));
    for ($i = 0; $i < 40; $i++) {
        $acc = demo_pick($chat); $nm = demo_rand_name(); $t = $now - mt_rand(600, 20 * $day); $pair = demo_pick($T['msgs']);
        $id = 'conv_' . substr(md5($key . 'c' . $i), 0, 12);
        $msgs = [['id' => 'm1_' . $id, 'message' => $pair[0], 'direction' => 'incoming', 'createdAt' => demo_iso($t - 1800), 'attachments' => []]];
        if ($i % 4) $msgs[] = ['id' => 'm2_' . $id, 'message' => $pair[1], 'direction' => 'outgoing', 'createdAt' => demo_iso($t - 900), 'attachments' => []];
        if ($i % 3 === 0) $msgs[] = ['id' => 'm3_' . $id, 'message' => demo_pick(['شكرًا لكم 🙏', 'تمام، متى يوصل؟', 'ممتاز', 'طيب أبي أعرف السعر النهائي']), 'direction' => 'incoming', 'createdAt' => demo_iso($t), 'attachments' => []];
        $last = end($msgs);
        $add('conversations', $id, ['id' => $id, 'accountId' => $acc['_id'], 'platform' => $acc['platform'], 'participantName' => $nm, 'participantUsername' => 'user' . (1000 + $i), 'participantPicture' => '', 'lastMessage' => $last['message'], 'lastMessageAt' => $last['createdAt'], 'updatedTime' => $last['createdAt'], 'unreadCount' => $last['direction'] === 'incoming' ? mt_rand(1, 3) : 0, 'status' => 'active', '_messages' => $msgs], $t);
    }
    // التعليقات
    foreach ($commented as $i => $p) {
        $cs = []; for ($j = 0, $nC = mt_rand(2, 6); $j < $nC; $j++) { $ct = strtotime($p['publishedAt']) + mt_rand(600, 2 * $day); $cs[] = ['id' => 'cm_' . $i . '_' . $j, 'message' => demo_pick($T['comments']), 'createdTime' => demo_iso($ct), 'from' => ['name' => demo_rand_name(), 'id' => 'u' . mt_rand(1000, 9999)], 'replies' => $j % 3 === 0 ? [['id' => 'r_' . $i . '_' . $j, 'message' => 'شكرًا لك! راسلناك على الخاص 🌟', 'createdTime' => demo_iso($ct + 3600), 'from' => ['name' => $T['name_ar'], 'id' => 'me']]] : [], 'isHidden' => false, 'canReply' => true, 'canHide' => true, 'canDelete' => true]; }
        $id = $p['_id'];
        $add('commented', $id, ['id' => $id, 'accountId' => $p['platforms'][0]['accountId'], 'platform' => $p['platform'], 'content' => $p['content'], 'picture' => $p['mediaItems'][0]['url'] ?? '', 'createdTime' => $p['publishedAt'], '_brand' => $T['name_ar'], '_comments' => $cs], strtotime($p['publishedAt']));
    }
    // التقييمات (Google Business)
    if (array_filter($accs, function ($a) { return $a['platform'] === 'googlebusiness'; })) for ($i = 0; $i < 20; $i++) {
        $st = mt_rand(0, 9) < 8 ? 5 : mt_rand(3, 4); $id = 'rev_' . substr(md5($key . 'r' . $i), 0, 12);
        $add('reviews', $id, ['id' => $id, 'reviewId' => $id, 'starRating' => $st, 'rating' => $st, 'comment' => demo_pick(['خدمة ممتازة وتعامل راقٍ', 'تجربة رائعة وأنصح بهم', 'سرعة في الاستجابة', 'المكان نظيف ومرتب', 'الأسعار مناسبة جدًا']), 'reviewer' => ['displayName' => demo_rand_name()], 'createTime' => demo_iso($now - mt_rand(1, 120) * $day)] + ($i % 2 ? ['reply' => ['comment' => 'شكرًا لتقييمك، سعدنا بخدمتك!', 'updateTime' => demo_iso($now - mt_rand(1, 20) * $day)]] : []));
    }

    // الإعلانات: حسابات + حملات بمقاييس يومية (المقاييس بتتحسب للفترة المختارة)
    $adPl = [['facebook', 'Meta Ads'], ['tiktok', 'TikTok Ads'], ['snapchat', 'Snap Ads'], ['linkedin', 'LinkedIn Ads'], ['googleads', 'Google Ads']];
    $adAccs = [];
    foreach (array_slice($adPl, 0, in_array($key, ['technology'], true) ? 5 : 3) as $i => [$pl, $nm]) { $aid = 'act_' . substr(md5($key . $pl), 0, 10); $adAccs[] = ['id' => $aid, 'name' => $T['name'] . ' — ' . $nm, 'platform' => $pl, 'currency' => 'SAR', 'status' => 'ACTIVE']; $add('ad_accounts', $aid, end($adAccs)); }
    $camps = $T['campaigns']; $nC = count($camps); $spendDay = $K['spend30'] / 30;
    $ordersDay = (float)$K['orders30'] / 30; $leadsDay = (float)$K['leads30'] / 30; $roas = (float)$K['roas'];
    $nAct = (int)ceil($nC * 0.7);
    $wts = []; for ($i = 0; $i < $nC; $i++) $wts[] = 1 + mt_rand(0, 100) / 50; $wsAct = array_sum(array_slice($wts, 0, $nAct)); $ws = array_sum($wts);
    $sr = function (float $x): int { $f = (int)floor($x); return $f + (mt_rand(0, 999) / 1000 < $x - $f ? 1 : 0); }; // تقريب احتمالي: المجموع الشهري يطابق المستهدف
    foreach ($camps as $i => $cn) {
        $acc = $adAccs[$i % count($adAccs)]; $cid = 'camp_' . substr(md5($key . 'cp' . $i), 0, 12);
        $active = $i < $nAct; $startAgo = $active ? mt_rand(90, 540) : mt_rand(120, 540); $endAgo = $active ? 0 : mt_rand(35, max(36, $startAgo - 30));
        $share = $active ? $wts[$i] / $wsAct : $wts[$i] / $ws; $daily = [];
        for ($d = $startAgo; $d >= $endAgo; $d--) {
            $trend = pow(1 + (float)$K['growth'], -$d / 180); $noise = 0.75 + mt_rand(0, 50) / 100;
            $sp = $spendDay * $share * $noise * (0.7 + 0.3 * $trend) * ($active ? 1 : 0.8);
            $cpm = 18 + mt_rand(0, 140) / 10; $imp = (int)($sp / $cpm * 1000); $clk = (int)($imp * (0.009 + mt_rand(0, 9) / 1000));
            $conv = $ordersDay * $share * $noise * $trend; $ld = $leadsDay * $share * $noise * $trend; if ($roas > 0) $conv = max($conv, 0.2 * $noise); else $ld = max($ld, 0.2 * $noise); // ما فيش حملة بتصرف من غير نتيجة بسبب التقريب
            $pv = $roas > 0 ? $sp * $roas * (0.8 + mt_rand(0, 40) / 100) : 0;
            $nConv = $sr($conv); $nLd = $sr($ld);
            $daily[gmdate('Y-m-d', $now - $d * $day)] = ['spend' => round($sp, 2), 'impressions' => $imp, 'reach' => (int)($imp * .68), 'clicks' => $clk, 'conversions' => $roas > 0 ? $nConv : $nLd, 'purchases' => $roas > 0 ? $nConv : 0, 'leads' => $nLd, 'purchaseValue' => round($pv, 2)];
        }
        $add('campaigns', $cid, ['_id' => $cid, 'platformCampaignId' => $cid, 'campaignName' => $cn, 'platform' => $acc['platform'], 'platformAdAccountId' => $acc['id'], 'platformAdAccountName' => $acc['name'], 'status' => $active ? 'active' : 'paused', 'currency' => 'SAR', 'campaignBudget' => ['daily' => round($spendDay * $share, -1)], 'budget' => ['amount' => round($spendDay * $share, -1), 'type' => 'daily'], 'adCount' => mt_rand(2, 8), 'objective' => $roas > 0 ? 'OUTCOME_SALES' : 'OUTCOME_LEADS', 'createdAt' => demo_iso($now - $startAgo * $day), '_daily' => $daily]);
    }
    for ($i = 0; $i < 60; $i++) { $id = 'lead_' . substr(md5($key . 'l' . $i), 0, 12); $nm = demo_rand_name(); $add('ad_leads', $id, ['id' => $id, 'name' => $nm, 'fullName' => $nm, 'phone' => '+96655500' . sprintf('%04d', mt_rand(0, 9999)), 'email' => 'lead' . $i . '@example.com', 'campaignName' => demo_pick($camps), 'platform' => 'facebook', 'createdAt' => demo_iso($now - mt_rand(1, 45) * $day), 'fields' => ['city' => demo_pick(demo_names()['cities'])]]); }

    // الأتمتة والرسائل
    foreach ($T['workflows'] as $i => $wn) { $id = 'wf_' . substr(md5($key . 'w' . $i), 0, 12); $runs = mt_rand(300, 6000); $add('workflows', $id, ['_id' => $id, 'id' => $id, 'name' => $wn, 'status' => $i < count($T['workflows']) - 1 ? 'active' : 'paused', 'trigger' => ['type' => demo_pick(['new_message', 'comment', 'tag_added', 'form_submitted'])], 'steps' => [['type' => 'message'], ['type' => 'delay'], ['type' => 'condition'], ['type' => 'message']], 'runs' => $runs, 'stats' => ['runs' => $runs, 'completed' => (int)($runs * (0.7 + mt_rand(0, 20) / 100)), 'conversions' => (int)($runs * (0.08 + mt_rand(0, 10) / 100))], 'createdAt' => demo_iso($now - mt_rand(30, 400) * $day)]); }
    // محادثات SMS على الأرقام التجريبية + طوابير النشر + تسجيلات SMS
    for ($i = 0; $i < 12; $i++) { $id = 'sms_' . substr(md5($key . 's' . $i), 0, 12); $t = $now - mt_rand(600, 12 * $day); $pair = demo_pick($T['msgs']);
        $msgs = [['id' => 'm1_' . $id, 'message' => $pair[0], 'direction' => 'incoming', 'createdAt' => demo_iso($t - 1200), 'attachments' => []], ['id' => 'm2_' . $id, 'message' => $pair[1], 'direction' => 'outgoing', 'createdAt' => demo_iso($t), 'attachments' => []]];
        $add('conversations', $id, ['id' => $id, 'accountId' => 'sms', 'platform' => 'sms', 'participantName' => demo_rand_name(), 'participantUsername' => '+9665550' . str_pad((string)mt_rand(0, 99999), 5, '0', STR_PAD_LEFT), 'participantPicture' => '', 'lastMessage' => $pair[1], 'lastMessageAt' => demo_iso($t), 'updatedTime' => demo_iso($t), 'unreadCount' => 0, 'status' => 'active', '_messages' => $msgs]); }
    foreach ([['الطابور الرئيسي', true, [[0, '19:00'], [1, '13:00'], [2, '19:00'], [3, '13:00'], [4, '20:30'], [6, '18:00']]], ['عروض نهاية الأسبوع', false, [[4, '17:00'], [5, '21:00']]]] as $i => [$qn, $def, $sl]) {
        $id = 'q_' . substr(md5($key . 'q' . $i), 0, 12);
        $add('queue', $id, ['_id' => $id, 'id' => $id, 'name' => $qn, 'isDefault' => $def, 'active' => true, 'timezone' => 'Asia/Riyadh', 'slots' => array_map(function ($x) { return ['dayOfWeek' => $x[0], 'time' => $x[1]]; }, $sl), 'createdAt' => demo_iso($now - 90 * $day)]); }
    $add('sms_registrations', 'reg_1', ['_id' => 'reg_1', 'id' => 'reg_1', 'type' => 'brand', 'status' => 'approved', 'brandName' => $T['name'], 'createdAt' => demo_iso($now - 60 * $day)]);
    // أرقام تجريبية (نطاق 555 الوهمي، مش قابلة للاستخدام) + سجل مكالمات
    $nums = [];
    foreach ([['SA', 'mobile', '+966555010' . mt_rand(100, 999), 'الرياض', 1500], ['AE', 'local', '+971455501' . mt_rand(10, 99), 'دبي', 1200]] as $i => [$co, $ty, $ph, $loc, $cents]) {
        $id = 'pn_' . substr(md5($key . 'pn' . $i), 0, 12); $nums[] = $ph;
        $add('phone_numbers', $id, ['_id' => $id, 'id' => $id, 'phoneNumber' => $ph, 'country' => $co, 'numberType' => $ty, 'locality' => $loc, 'status' => 'active', 'monthlyCents' => $cents,
            'smsCapable' => true, 'smsRequested' => true, 'smsSendApproved' => true, 'pstnVoiceEnabled' => true, 'voicemailEnabled' => true, 'ivrEnabled' => $i === 0, 'hostedByZernio' => true,
            'features' => ['sms', 'voice'], 'demo' => true, 'createdAt' => demo_iso($now - mt_rand(60, 300) * $day), 'renewsAt' => demo_iso($now + mt_rand(3, 28) * $day)]);
    }
    $cn = ['عميل محتمل', 'أحمد', 'سارة', 'خالد', 'نورة', 'فيصل', 'ريم', 'عبدالله'];
    for ($i = 0; $i < 60; $i++) { $id = 'call_' . substr(md5($key . 'c' . $i), 0, 12); $out = $i % 3 === 0; $ans = mt_rand(0, 5) > 0; $dur = $ans ? mt_rand(25, 600) : 0; $ext = '+9665550' . str_pad((string)mt_rand(0, 99999), 5, '0', STR_PAD_LEFT);
        $add('calls', $id, ['_id' => $id, 'id' => $id, 'direction' => $out ? 'outbound' : 'inbound', 'channel' => 'pstn', 'from' => $out ? $nums[0] : $ext, 'to' => $out ? $ext : $nums[$i % 2],
            'contactName' => $cn[$i % 8], 'status' => $ans ? 'completed' : (mt_rand(0, 1) ? 'no-answer' : 'busy'), 'durationSeconds' => $dur, 'isVoicemail' => !$ans && $i % 4 === 0, 'recordingEnabled' => false, 'recordingUrl' => '',
            'lastTranscriptSnippet' => $ans ? 'العميل استفسر عن الأسعار والمواعيد المتاحة (نص تجريبي)' : '', 'endReason' => $ans ? 'hangup' : 'no-answer', 'startedAt' => demo_iso($now - $i * 0.4 * $day - mt_rand(0, 30000)), 'createdAt' => demo_iso($now - $i * 0.4 * $day)]); }
    foreach (array_slice($T['workflows'], 0, 3) as $i => $wn) { $id = 'seq_' . substr(md5($key . 'q' . $i), 0, 12); $add('sequences', $id, ['_id' => $id, 'id' => $id, 'name' => 'متابعة: ' . $wn, 'status' => 'active', 'steps' => [['delayHours' => 0, 'message' => 'مرحبًا {{name}}! شكرًا لتواصلك مع ' . $T['name_ar']], ['delayHours' => 24, 'message' => 'هل تحتاج مساعدة إضافية؟'], ['delayHours' => 72, 'message' => 'عرض خاص لك هذا الأسبوع 🎁']], 'enrolledCount' => mt_rand(80, 900), 'createdAt' => demo_iso($now - mt_rand(20, 200) * $day)]); }
    foreach (array_slice($T['campaigns'], 0, 4) as $i => $cn) { $id = 'bc_' . substr(md5($key . 'b' . $i), 0, 12); $tot = mt_rand(400, 5000); $add('broadcasts', $id, ['_id' => $id, 'id' => $id, 'name' => $cn, 'status' => $i ? 'sent' : 'draft', 'message' => str_replace(['{p}', '{c}'], [demo_pick($prods), $T['city']], demo_pick($tplPosts)), 'stats' => ['total' => $tot, 'sent' => $i ? $tot : 0, 'delivered' => $i ? (int)($tot * .96) : 0, 'read' => $i ? (int)($tot * .71) : 0], 'createdAt' => demo_iso($now - mt_rand(3, 90) * $day)]); }
    for ($i = 0; $i < 150; $i++) { $id = 'ct_' . substr(md5($key . 'ct' . $i), 0, 12); $nm = demo_rand_name(); $add('contacts', $id, ['_id' => $id, 'id' => $id, 'name' => $nm, 'phone' => '+96655500' . sprintf('%04d', mt_rand(0, 9999)), 'email' => 'contact' . $i . '@example.com', 'tags' => [demo_pick($T['pillars'])], 'createdAt' => demo_iso($now - mt_rand(1, 500) * $day)]); }
    foreach (['يسأل عن السعر', 'شكوى', 'عميل مهم', 'متابعة'] as $i => $lb) { $id = 'lbl_' . $i . substr(md5($key), 0, 6); $add('labels', $id, ['_id' => $id, 'id' => $id, 'name' => $lb, 'color' => ['#0ea5e9', '#ef4444', '#f59e0b', '#22c55e'][$i]]); }
    foreach (['ترحيب', 'تأكيد الطلب', 'تذكير بالموعد', 'عرض خاص'] as $i => $tn) { $id = 'wat_' . $i . substr(md5($key), 0, 6); $add('wa_templates', $id, ['_id' => $id, 'id' => $id, 'name' => 'tpl_' . $i, 'displayName' => $tn, 'status' => 'APPROVED', 'category' => $i === 3 ? 'MARKETING' : 'UTILITY', 'language' => 'ar', 'components' => [['type' => 'BODY', 'text' => 'مرحبًا {{1}}، ' . $tn . ' من ' . $T['name_ar']]]]); }
    $id = 'ca_' . substr(md5($key), 0, 10); $add('comment_automations', $id, ['_id' => $id, 'id' => $id, 'name' => 'رد تلقائي على "السعر"', 'keywords' => ['السعر', 'بكم', 'كم'], 'reply' => 'أرسلنا لك التفاصيل على الخاص 📩', 'status' => 'active', 'triggered' => mt_rand(200, 1500), 'createdAt' => demo_iso($now - 90 * $day)]);

    // كتابة على دفعات
    foreach (array_chunk($rows, 200) as $ch) {
        $sql = 'INSERT INTO demo_z (scope, coll, zid, ts, status, data) VALUES ' . implode(',', array_fill(0, count($ch), '(?,?,?,?,?,?)'));
        $pdo->prepare($sql)->execute(array_merge(...$ch));
    }
}

/** صور المحتوى: ملفات SVG محلية مشتركة (مفيش اعتماد على خدمات صور خارجية) */
function demo_media_url(array $T, int $n): string
{
    return DEMO_BASE . '/index.php?p=demo_img&c=' . rawurlencode(ltrim($T['color'], '#')) . '&c2=' . rawurlencode(ltrim($T['color2'] ?? '#111827', '#')) . '&m=' . rawurlencode($T['mono']) . '&n=' . ($n % 12);
}

/** زرع جداول المنصة لشركة زائر واحدة */
function demo_seed_workspace(int $wid, string $ind, array $B): void
{
    $key = demo_tpl_key_for($ind, $B); $T = demo_template_keys($ind)[$key];
    $pdo = db(); $now = time(); $day = 86400;
    mt_srand(crc32($key . '|' . $wid));
    save_connector($pdo, $wid, 'zernio', ['api_key' => 'demo-simulated-key'], ['profile_id' => 'prof_' . substr(md5($key), 0, 10), 'demo_tpl' => $key], 'Simulated (demo)', 'خدمة النشر (محاكاة)');

    // مراحل البيع حسب القطاع
    $S = $T['stages']; $labels = ['new' => $S[0], 'contacted' => $S[1] ?? 'تواصل', 'qualified' => $S[2] ?? 'مهتم', 'proposal' => $S[3] ?? 'عرض', 'won' => end($S)];
    $custom = []; foreach (array_slice($S, 4, max(0, count($S) - 5)) as $i => $l) $custom[] = ['key' => 's' . ($i + 1), 'label' => $l];
    $pdo->prepare('REPLACE INTO settings (name, value) VALUES (?, ?)')->execute(['tnd_ai_' . $wid, json_encode(demo_tender_words($B['tnd'] ?? $ind) + ['why' => ''], JSON_UNESCAPED_UNICODE)]);
    $pdo->prepare('REPLACE INTO settings (name, value) VALUES (?, ?)')->execute(['crm_stages_' . $wid, json_encode(['labels' => $labels, 'custom' => $custom, 'colors' => []], JSON_UNESCAPED_UNICODE)]);
    $stageKeys = array_merge(['new', 'contacted', 'qualified', 'proposal'], array_column($custom, 'key'), ['won', 'lost']);
    $stageW = []; foreach ($stageKeys as $i => $k) $stageW[$k] = $k === 'won' ? 8 : ($k === 'lost' ? 6 : max(4, 30 - $i * 5));

    // الشركات
    $nCo = min(150, (int)$T['companies_n']); $coIds = [];
    $vals = []; $args = [];
    for ($i = 0; $i < $nCo; $i++) {
        $org = $i < count($T['orgs']) ? $T['orgs'][$i] : demo_pick(['مجموعة', 'شركة', 'مؤسسة']) . ' ' . demo_pick(['الأفق', 'الريادة', 'المسار', 'النخبة', 'الإتقان', 'الواحة', 'الصفوة', 'الرواد', 'البيان', 'المدار']) . ' ' . demo_pick(['التجارية', 'القابضة', 'للاستثمار', 'للخدمات', 'المتحدة']) . ' ' . ($i + 1);
        $vals[] = '(?,?,?,?,?,?,?,?,?,?)';
        array_push($args, $wid, 'demo_' . $wid . '_' . $i, $org, 'company' . $i . '.example', $T['label'], demo_pick([25, 80, 150, 320, 700, 1800]), demo_pick(demo_names()['cities']), 'SA', date('Y-m-d H:i:s', $now - mt_rand(1, 500) * $day), demo_pick(['manual', 'inbound', 'ai']));
    }
    if ($vals) { $pdo->prepare('INSERT INTO crm_companies (workspace_id, ext_id, name, domain, industry, employees, city, country, created_at, source) VALUES ' . implode(',', $vals))->execute($args); $first = (int)$pdo->lastInsertId(); $coIds = range($first, $first + $nCo - 1); }

    // العملاء المحتملون: موزعين على 18 شهر بنمو، وقيم صفقات حسب القطاع
    $nL = min(700, (int)$T['leads_n']); $aov = max(500, (float)($T['kpi']['aov'] ?: 3500));
    $sources = ['ads', 'ads', 'inbox', 'comments', 'form', 'whatsapp', 'manual', 'import'];
    $vals = []; $args = []; $leadRows = [];
    for ($i = 0; $i < $nL; $i++) {
        $r = mt_rand(1, array_sum($stageW)); $stage = 'new'; foreach ($stageW as $k => $w) { $r -= $w; if ($r <= 0) { $stage = $k; break; } }
        $age = (int)(540 * pow(mt_rand(0, 1000) / 1000, 1.6)); // أكتر عملاء في الشهور الأخيرة
        $nm = demo_rand_name(); $co = $coIds ? $coIds[mt_rand(0, count($coIds) - 1)] : null;
        $val = round($aov * (0.5 + mt_rand(0, 150) / 100), -1);
        $created = date('Y-m-d H:i:s', $now - $age * $day - mt_rand(0, 86000));
        $vals[] = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
        array_push($args, $wid, demo_pick($sources), $co, $nm, demo_pick($T['roles']), 'lead' . $i . '@example.com', '+96655500' . sprintf('%04d', mt_rand(0, 9999)), 'SA', $stage, $val, $created, $created,
            in_array($stage, ['won', 'lost'], true) ? null : date('Y-m-d H:i:s', $now + mt_rand(-3, 10) * $day), $stage === 'won' ? date('Y-m-d H:i:s', min($now, strtotime($created) + mt_rand(3, 40) * $day)) : null, $stage === 'lost' ? demo_pick(['السعر', 'التوقيت', 'اختار منافس', 'لا يوجد رد']) : null, $T['campaigns'][mt_rand(0, count($T['campaigns']) - 1)]);
    }
    if ($vals) foreach (array_chunk(range(0, count($vals) - 1), 200) as $ch) {
        $v = array_slice($vals, $ch[0], count($ch)); $a = array_slice($args, $ch[0] * 16, count($ch) * 16);
        $pdo->prepare('INSERT INTO crm_leads (workspace_id, source, company_id, name, title, email, phone, country, stage, deal_value, created_at, updated_at, next_at, won_at, lost_reason, ad_campaign) VALUES ' . implode(',', $v))->execute($a);
    }
    $leads = $pdo->prepare('SELECT id, stage, deal_value, won_at, created_at FROM crm_leads WHERE workspace_id = ?'); $leads->execute([$wid]); $leads = $leads->fetchAll();
    // صفقات + مهام + نشاطات
    $dv = []; $da = []; $tv = []; $ta = []; $av = []; $aa = [];
    foreach ($leads as $l) {
        if (in_array($l['stage'], ['proposal', 'won', 's1', 's2', 's3'], true)) { $dv[] = '(?,?,?,?,?,?,?)'; array_push($da, $wid, $l['id'], 'صفقة #' . $l['id'], $l['deal_value'], $l['stage'] === 'won' ? 'won' : 'open', $l['won_at'], $l['created_at']); }
        if (count($tv) < 40 && !in_array($l['stage'], ['won', 'lost'], true)) { $tv[] = '(?,?,?,?,?)'; array_push($ta, $wid, $l['id'], demo_pick(['اتصال متابعة', 'إرسال عرض السعر', 'تأكيد الموعد', 'إرسال الكتالوج', 'متابعة واتساب']), date('Y-m-d H:i:s', $now + mt_rand(-2, 7) * $day), date('Y-m-d H:i:s', $now - $day)); }
        if (mt_rand(0, 2) === 0) { $av[] = '(?,?,?,?,?)'; array_push($aa, $wid, $l['id'], demo_pick(['call', 'note', 'whatsapp', 'email']), demo_pick(['تم التواصل وأبدى اهتمامًا', 'طلب عرض سعر مفصل', 'سيعود بعد استشارة الإدارة', 'تم إرسال المعلومات']), date('Y-m-d H:i:s', strtotime($l['created_at']) + mt_rand(1, 5) * $day)); }
    }
    foreach ([['crm_deals (workspace_id, lead_id, title, value, status, closed_at, created_at)', $dv, $da, 7], ['crm_tasks (workspace_id, lead_id, title, due_at, created_at)', $tv, $ta, 5], ['crm_acts (workspace_id, lead_id, kind, body, created_at)', $av, $aa, 5]] as [$tbl, $v, $a, $w]) {
        foreach (array_chunk(range(0, max(0, count($v) - 1)), 200) as $ch) { if (!$v) break; $pdo->prepare('INSERT INTO ' . $tbl . ' VALUES ' . implode(',', array_slice($v, $ch[0], count($ch))))->execute(array_slice($a, $ch[0] * $w, count($ch) * $w)); }
    }
    // المنافسين
    demo_comp_seed($wid, $ind); // 10–16 منافس + 12 شهر تاريخ
    // أهداف الشهر (من نفس مستهدفات القطاع)
    foreach ([0, 1, 2] as $mAgo) { $mo = date('Y-m', strtotime("-$mAgo month")); $f = $mAgo ? 1.0 : 0.62;
        foreach ([['leads', $T['kpi']['leads30']], ['followers', $T['kpi']['followers'] * 0.03], ['reach', $T['kpi']['reach30']]] as [$mt, $tg]) $pdo->prepare('INSERT INTO report_goals (workspace_id, month, metric, target, achieved, updated_at) VALUES (?, ?, ?, ?, ?, NOW())')->execute([$wid, $mo, $mt, round($tg), round($tg * $f * (0.85 + mt_rand(0, 30) / 100))]); }
    // ردود محفوظة
    foreach ($T['msgs'] as $i => $m) $pdo->prepare('INSERT INTO saved_replies (workspace_id, shortcut, body, created_at) VALUES (?, ?, ?, NOW())')->execute([$wid, '/r' . ($i + 1), $m[1]]);
    // موافقات العملاء (للوكالة وعملائها)
    if ($ind === 'agency') for ($i = 0; $i < 6; $i++) {
        $pl = ['content' => str_replace(['{p}', '{c}'], [demo_pick($T['products']), $T['city']], demo_pick($T['post_tpl'])), 'platforms' => [], 'scheduledFor' => demo_iso($now + mt_rand(1, 10) * $day)];
        $pdo->prepare("INSERT INTO post_approvals (workspace_id, payload, want, status, created_at) VALUES (?, ?, 'schedule', ?, ?)")->execute([$wid, json_encode($pl, JSON_UNESCAPED_UNICODE), $i < 4 ? 'pending' : 'approved', date('Y-m-d H:i:s', $now - mt_rand(1, 5) * $day)]);
    }
    demo_seed_extras($wid, $ind, $T); // فريق، نشاط، معرفة، وسائط، مخزون محتوى، مواعيد، حملات
}
