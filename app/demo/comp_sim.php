<?php
/**
 * محاكي المنافسين للديمو: بيانات اصطناعية بالكامل (Apify/المواقع مش بتتطلب).
 * - demo_comp_seed: 10–20 منافس لكل شركة مع 12 شهر تاريخ
 * - demo_comp_fill: يملا منافس واحد (بيتنادى كمان لما الزائر يضيف منافس أو يعمل تحديث)
 */

/** إدخال مجمّع: صف واحد INSERT لكل الصفوف (بدل مئات الاستعلامات) */
require_once __DIR__ . "/../modules/competitors.php";

function demo_bulk(string $table, array $cols, array $rows): void
{
    if (!$rows) return;
    foreach (array_chunk($rows, 400) as $chunk) {
        $ph = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
        $args = []; foreach ($chunk as $r) foreach ($r as $v) $args[] = $v;
        db()->prepare('INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES ' . implode(',', array_fill(0, count($chunk), $ph)))->execute($args);
    }
}

function demo_comp_names(string $ind): array
{
    $m = [
        'ecommerce' => ['متجر لمسة', 'سوق الأناقة', 'بيت الهدايا', 'نمط ستور', 'رفوف', 'دكان الموضة', 'سلة الخليج', 'متجر وجهة', 'أزياء رواق', 'تسوّق بلس', 'ركن العطور', 'مول السحاب', 'كنز ستور', 'بوتيك ليان', 'متجر جوري', 'إكسبرس هوم', 'زوايا', 'عالم الساعات'],
        'real-estate' => ['دار الإعمار', 'أملاك الخليج', 'سكن بلس', 'مسكن العقارية', 'أبراج الريادة', 'وسيط العقار', 'روافد العقارية', 'بيوت النخبة', 'منازل الواحة', 'عقار ستي', 'الديار الحديثة', 'إعمار الشمال', 'آفاق للتطوير', 'مساكن الصفوة', 'رؤية العقار', 'تلال للتطوير'],
        'restaurants' => ['برجر هاوس', 'مطعم السفرة', 'شاورما الشام', 'بيتزا روما', 'مشاوي الديرة', 'كافيه ركن', 'مندي الأصالة', 'سوشي تاون', 'مطبخ ستي', 'فطاير زمان', 'كرك وشاي', 'دجاج كرسبي', 'حلويات نجد', 'باستا بلس', 'فلافل بيروت', 'مقهى الطاولة'],
        'education' => ['أكاديمية المهارات', 'معهد التميز', 'مدرسة المستقبل', 'منصة تعلّم', 'أكاديمية اللغات', 'مركز الإبداع', 'مدارس الرواد', 'معهد النخبة', 'تدريب برو', 'أكاديمية كود', 'مسار التعليمية', 'مركز تفوق', 'معهد الأفق', 'تعليم بلس'],
        'healthcare' => ['عيادات الشفاء', 'مجمع الرعاية', 'مركز ابتسامة للأسنان', 'عيادات نبض', 'مستشفى الحياة', 'مركز بشرة', 'عيادات العافية', 'ميديكال بلس', 'مركز الأطفال الطبي', 'عيادات صحتك', 'مجمع الأمل', 'مركز العيون الحديث', 'عيادات لين', 'مركز التغذية العلاجية'],
        'technology' => ['تقنية بلس', 'حلول السحاب', 'كود فاكتوري', 'أنظمة الريادة', 'ديجيتال سوفت', 'برمجيات المدار', 'كلاود هب', 'سيكيور نت', 'تطبيقاتي', 'داتا لينك', 'نُظم المستقبل', 'آب ستوديو', 'ذكاء للحلول', 'سيرفر برو', 'تك فيجن'],
        'agency' => ['وكالة أفق', 'استوديو ضوء', 'ميديا بلس', 'وكالة رواق', 'كريتيف هب', 'وكالة النخبة', 'براند لاب', 'سوشيال برو', 'وكالة صدى', 'ديجيتال ويف', 'وكالة إلهام', 'بيكسل ميديا', 'وكالة المدار', 'ماركتنج هاوس', 'وكالة لمعة', 'كونتنت فاكتوري'],
    ];
    return $m[$ind] ?? $m['ecommerce'];
}

function demo_comp_services(string $ind): array
{
    $m = ['ecommerce' => ['شحن مجاني', 'عباية كلاسيك', 'عطر 100 مل', 'ساعة ذكية', 'طقم هدايا'], 'real-estate' => ['شقة غرفتين', 'فيلا دوبلكس', 'إدارة أملاك', 'أرض سكنية', 'تقييم عقاري'],
        'restaurants' => ['وجبة برجر', 'بيتزا وسط', 'طبق مندي', 'قهوة مختصة', 'وجبة عائلية'], 'education' => ['دورة إنجليزي', 'دورة برمجة', 'رسوم فصل دراسي', 'تحضير اختبارات', 'دورة قيادة'],
        'healthcare' => ['كشف عام', 'تنظيف أسنان', 'جلسة ليزر', 'تحاليل شاملة', 'استشارة تغذية'], 'technology' => ['باقة استضافة', 'تطبيق جوال', 'نظام ERP', 'اشتراك سحابي', 'فحص أمني'],
        'agency' => ['إدارة حسابات', 'تصوير منتجات', 'هوية بصرية', 'حملة إعلانية', 'موشن جرافيك']];
    return $m[$ind] ?? $m['ecommerce'];
}

/** لقطة اصطناعية لموقع المنافس (بديل comp_snapshot). الأسعار بتتحرك شوية من يوم ليوم عشان التغييرات تظهر */
function demo_comp_snapshot(array $c): array
{
    $cid = (int)($c['id'] ?? 0); $ind = demo_comp_ind((int)($c['workspace_id'] ?? 0));
    mt_srand($cid * 911 + (int)floor(time() / 86400)); $svc = [];
    foreach (demo_comp_services($ind) as $i => $n) { $base = 80 + (($cid * 37 + $i * 53) % 900); $svc[comp_norm($n)] = ['name' => $n, 'price' => (string)round($base * (0.9 + mt_rand(0, 20) / 100)) . ' ر.س']; }
    return ['ok' => true, 'at' => time(), 'title' => (string)($c['name'] ?? ''), 'services' => $svc, 'offers' => mt_rand(0, 1) ? ['خصم 20% لفترة محدودة'] : [], 'hours' => '9 ص – 11 م', 'phone' => '+966 11 555 0' . ($cid % 1000), 'pages' => 20 + $cid % 60];
}

function demo_comp_ind(int $wid): string
{
    static $c = [];
    if (!isset($c[$wid])) { $st = db()->prepare('SELECT industry FROM demo_sessions WHERE workspace_id = ? LIMIT 1'); $st->execute([$wid]); $c[$wid] = (string)($st->fetchColumn() ?: 'ecommerce'); }
    return $c[$wid];
}

function demo_comp_seed(int $wid, string $ind): void
{
    $pdo = db(); $names = demo_comp_names($ind);
    $n = 10 + (abs(crc32($ind)) % 4); // 10–13 حسب القطاع: المنصة حدها 15 منافس، فلازم يفضل مكان للزائر يضيف
    $names = array_slice($names, 0, min($n, count($names)));
    $ins = $pdo->prepare('INSERT INTO competitors (workspace_id, name, url, links, note, created_at, last_check, last_ok, is_self) VALUES (?, ?, ?, ?, ?, ?, NOW(), 1, 0)');
    foreach ($names as $i => $nm) {
        $h = 'demo_cmp' . $wid . '_' . $i;
        $links = "https://www.instagram.com/$h\nhttps://www.tiktok.com/@$h" . ($i % 2 ? "\nhttps://www.facebook.com/$h" : '');
        $ins->execute([$wid, $nm, 'https://cmp' . $i . '-' . $wid . '.example', $links, 'منافس تجريبي', date('Y-m-d H:i:s', time() - 365 * 86400 + $i * 3600)]);
        $c = ['id' => (int)$pdo->lastInsertId(), 'workspace_id' => $wid, 'name' => $nm, 'links' => $links, 'url' => 'https://cmp' . $i . '-' . $wid . '.example'];
        demo_comp_fill($c, $ind, 365, true);
    }
}

/** يملا منافس واحد: حسابات + تاريخ متابعين أسبوعي + منشورات + إعلانات + فرع وتقييمات + أحداث */
function demo_comp_fill(array $c, string $ind = '', int $days = 365, bool $fresh = false): void
{
    $pdo = db(); $cid = (int)$c['id']; $wid = (int)$c['workspace_id']; if ($ind === '') $ind = demo_comp_ind($wid);
    mt_srand($cid * 7717);
    $snap = demo_comp_snapshot($c);
    $pdo->prepare('UPDATE competitors SET snap = ?, last_check = NOW(), last_ok = 1, ads_check = NOW() WHERE id = ?')->execute([json_encode($snap, JSON_UNESCAPED_UNICODE), $cid]);
    if (function_exists('cs_sync')) cs_sync($c);
    $st = $pdo->prepare('SELECT * FROM competitor_social WHERE competitor_id = ?'); $st->execute([$cid]);
    $caps = ['عرض الأسبوع: خصم خاص لعملائنا 🔥', 'وصل حديثًا — اكتشف المجموعة الجديدة', 'شكرًا لثقتكم، تجاوزنا 10 آلاف عميل', 'نصيحة اليوم من فريقنا', 'خلف الكواليس: كيف نجهّز طلباتكم', 'مسابقة: شارك واربح', 'آراء عملائنا تهمّنا ⭐', 'افتتاح فرع جديد قريبًا'];
    foreach ($st->fetchAll() as $s) {
        $sid = (int)$s['id']; $f0 = mt_rand(3000, 60000); $g = mt_rand(5, 45) / 1000; // نمو أسبوعي
        $weeks = max(1, intdiv($days, 7)); $fol = (int)($f0 * pow(1 + $g, $weeks)); $posts0 = mt_rand(150, 900);
        $pdo->prepare('UPDATE competitor_social SET name = ?, followers = ?, following = ?, posts_count = ?, bio = ?, last_check = NOW(), last_ok = 1, err = NULL WHERE id = ?')
            ->execute([$c['name'], $fol, mt_rand(50, 900), $posts0 + $weeks * 3, 'حساب تجريبي — ' . $c['name'], $sid]);
        if (!$fresh) $pdo->prepare('DELETE FROM competitor_social_days WHERE social_id = ?')->execute([$sid]);
        $rows = []; $args = [];
        for ($w = $weeks; $w >= 0; $w--) { $rows[] = '(?,?,?,?)'; array_push($args, $sid, date('Y-m-d', time() - $w * 7 * 86400), (int)($f0 * pow(1 + $g, $weeks - $w) * (1 + mt_rand(-5, 5) / 1000)), $posts0 + ($weeks - $w) * 3); }
        $pdo->prepare('INSERT IGNORE INTO competitor_social_days (social_id, day, followers, posts_count) VALUES ' . implode(',', $rows))->execute($args);
        if (!$fresh) $pdo->prepare('DELETE FROM competitor_posts WHERE social_id = ?')->execute([$sid]);
        $rows = []; $args = []; $np = 36;
        for ($i = 0; $i < $np; $i++) {
            $at = time() - (int)($days * 86400 * $i / $np) - mt_rand(0, 40000); $lk = (int)($fol * mt_rand(5, 60) / 1000); $type = ['image', 'video', 'carousel', 'reel'][mt_rand(0, 3)];
            $rows[] = '(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)';
            array_push($args, $sid, 'demo' . $sid . '_' . $i, '', $type, $caps[mt_rand(0, 7)], demo_media_url(demo_industries()[$ind] ?? reset(demo_industries()), $sid * 100 + $i), '[]', '[]', $lk, (int)($lk * mt_rand(2, 9) / 100), $type === 'image' ? 0 : $lk * mt_rand(4, 15), (int)($lk * mt_rand(1, 6) / 100), mt_rand(0, 9) ? 0 : 1, date('Y-m-d H:i:s', $at), date('Y-m-d H:i:s', $at));
        }
        $pdo->prepare('INSERT INTO competitor_posts (social_id, ext_id, url, type, caption, thumb, hashtags, mentions, likes, comments, views, shares, paid, posted_at, first_seen) VALUES ' . implode(',', $rows))->execute($args);
    }
    // إعلانات
    if (!$fresh) $pdo->prepare('DELETE FROM competitor_ads WHERE competitor_id = ?')->execute([$cid]);
    $adRows = []; $nowS = date('Y-m-d H:i:s');
    $na = mt_rand(3, 9);
    for ($i = 0; $i < $na; $i++) { $st0 = time() - mt_rand(1, 200) * 86400; $act = $i < $na / 2;
        $adRows[] = ([$wid, $cid, 'demoad' . $cid . '_' . $i, $c['name'], $act ? 1 : 0, date('Y-m-d', $st0), $act ? null : date('Y-m-d', $st0 + mt_rand(5, 40) * 86400), 'facebook,instagram',
            $caps[mt_rand(0, 7)] . ' — اطلب الآن', 'عرض محدود من ' . $c['name'], ['تسوّق الآن', 'احجز الآن', 'تواصل معنا', 'اعرف المزيد'][mt_rand(0, 3)], '', ['image', 'video', 'carousel'][mt_rand(0, 2)], demo_media_url(demo_industries()[$ind] ?? reset(demo_industries()), $cid * 10 + $i), mt_rand(1, 5), $nowS, $nowS]); }
    demo_bulk('competitor_ads', ['workspace_id', 'competitor_id', 'ext_id', 'page_name', 'active', 'started', 'ended', 'platforms', 'body', 'title', 'cta', 'link', 'format', 'thumb', 'variants', 'first_seen', 'last_seen'], $adRows);
    // فرع على الخريطة + تقييمات
    if (!$fresh) $pdo->prepare('DELETE pd FROM competitor_place_days pd JOIN competitor_places p ON p.id = pd.place_row WHERE p.competitor_id = ?')->execute([$cid]);
    if (!$fresh) $pdo->prepare('DELETE r FROM competitor_reviews r JOIN competitor_places p ON p.id = r.place_row WHERE p.competitor_id = ?')->execute([$cid]);
    if (!$fresh) $pdo->prepare('DELETE FROM competitor_places WHERE competitor_id = ?')->execute([$cid]);
    $rating = mt_rand(36, 49) / 10; $rc = mt_rand(40, 2400);
    $pdo->prepare('INSERT INTO competitor_places (workspace_id, competitor_id, place_id, title, address, category, lat, lng, rating, reviews_count, hours, url, closed, last_check, reviews_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0,NOW(),NOW())')
        ->execute([$wid, $cid, 'demo_place_' . $cid, $c['name'] . ' — الفرع الرئيسي', 'حي العليا، الرياض (عنوان تجريبي)', $ind, 24.69 + mt_rand(0, 300) / 10000, 46.68 + mt_rand(0, 300) / 10000, $rating, $rc, '9:00–23:00', '']);
    $pr = (int)$pdo->lastInsertId(); $rows = []; $args = []; $weeks = intdiv($days, 7);
    for ($w = $weeks; $w >= 0; $w--) { $rows[] = '(?,?,?,?)'; array_push($args, $pr, date('Y-m-d', time() - $w * 7 * 86400), max(1, min(5, $rating - $w * 0.002 + mt_rand(-1, 1) / 10)), (int)($rc * (1 - $w / ($weeks * 1.6)))); }
    $pdo->prepare('INSERT IGNORE INTO competitor_place_days (place_row, day, rating, reviews_count) VALUES ' . implode(',', $rows))->execute($args);
    $rv = ['خدمة ممتازة وسرعة في التعامل', 'الأسعار مرتفعة قليلًا مقارنة بغيرهم', 'تجربة رائعة وأنصح بهم', 'تأخير في التسليم هذه المرة', 'الموظفون متعاونون جدًا', 'الجودة أقل من المتوقع', 'المكان نظيف ومرتب', 'الرد على الاستفسارات بطيء'];
    $rvRows = [];
    for ($i = 0; $i < 12; $i++) { $k = mt_rand(0, 7); $stars = $k % 2 ? mt_rand(1, 3) : mt_rand(4, 5); $at = date('Y-m-d H:i:s', time() - mt_rand(1, $days) * 86400);
        $rvRows[] = [$pr, 'demorv' . $pr . '_' . $i, $stars, $rv[$k], 'عميل ' . ($i + 1), $at, $i % 3 ? null : 'شكرًا لملاحظتك، يسعدنا خدمتك.', $i % 3 ? null : $at, $nowS]; }
    demo_bulk('competitor_reviews', ['place_row', 'ext_id', 'stars', 'text', 'author', 'at', 'reply', 'reply_at', 'first_seen'], $rvRows);
    // أحداث على مدار السنة (تغيير أسعار، عروض، خدمات)
    $kinds = [['price_up', 'رفع سعر %s'], ['price_down', 'خفّض سعر %s'], ['offer_new', 'عرض جديد على %s'], ['svc_new', 'خدمة جديدة: %s'], ['offer_gone', 'انتهى عرض %s']];
    $evRows = [];
    $svc = demo_comp_services($ind);
    for ($i = 0, $ne = mt_rand(4, 10); $i < $ne; $i++) { [$k, $t] = $kinds[mt_rand(0, 4)]; $s = $svc[mt_rand(0, 4)];
        $evRows[] = ([$wid, $cid, $k, sprintf($t, $s), $k === 'price_up' || $k === 'price_down' ? mt_rand(80, 400) . ' ← ' . mt_rand(80, 400) . ' ر.س' : '', date('Y-m-d H:i:s', time() - mt_rand(0, $days) * 86400)]); }
    demo_bulk('competitor_events', ['workspace_id', 'competitor_id', 'kind', 'title', 'detail', 'created_at'], $evRows);
}

/** يمسح بيانات المنافسين اللي مش فيها workspace_id (مربوطة بالمنافس/الحساب/الفرع) */
function demo_comp_purge(int $wid): void
{
    $pdo = db();
    foreach ([
        'DELETE d FROM competitor_social_days d JOIN competitor_social s ON s.id = d.social_id WHERE s.workspace_id = ?',
        'DELETE p FROM competitor_posts p JOIN competitor_social s ON s.id = p.social_id WHERE s.workspace_id = ?',
        'DELETE cm FROM competitor_comments cm JOIN competitor_social s ON s.id = cm.social_id WHERE s.workspace_id = ?',
        'DELETE d FROM competitor_place_days d JOIN competitor_places p ON p.id = d.place_row WHERE p.workspace_id = ?',
        'DELETE r FROM competitor_reviews r JOIN competitor_places p ON p.id = r.place_row WHERE p.workspace_id = ?',
        'DELETE x FROM competitor_landing x JOIN competitors c ON c.id = x.competitor_id WHERE c.workspace_id = ?',
        'DELETE x FROM competitor_pages x JOIN competitors c ON c.id = x.competitor_id WHERE c.workspace_id = ?',
        'DELETE x FROM competitor_site x JOIN competitors c ON c.id = x.competitor_id WHERE c.workspace_id = ?',
        'DELETE x FROM competitor_site_days x JOIN competitors c ON c.id = x.competitor_id WHERE c.workspace_id = ?',
    ] as $q) { try { $pdo->prepare($q)->execute([$wid]); } catch (Throwable $e) {} }
}
