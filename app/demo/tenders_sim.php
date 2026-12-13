<?php
/**
 * بيانات تجريبية للمنافسات والترسيات (ديمو فقط).
 * الجداول tenders و gcc_awards عامة في قاعدة الديمو (مش لكل زائر) وبتتجدد مرة في اليوم
 * عشان المواعيد تفضل قريبة من النهاردة. العلامات (مفضلة/تقديم) لكل زائر في tender_marks.
 */

/** كلمات المطابقة لكل قطاع: بتتحط في tnd_ai_<wid> عشان المنافسات المطابقة تظهر */
function demo_tender_words(string $ind): array
{
    $m = [
        'ecommerce'   => ['activities' => ['تجارة إلكترونية', 'تسويق رقمي'], 'keywords' => ['متجر إلكتروني', 'منصة رقمية', 'تسويق', 'حملات إعلانية', 'توريد']],
        'real-estate' => ['activities' => ['تطوير عقاري', 'تسويق عقاري'], 'keywords' => ['عقار', 'وحدات سكنية', 'تسويق', 'إدارة أملاك', 'مباني']],
        'restaurants' => ['activities' => ['إعاشة', 'خدمات تغذية'], 'keywords' => ['إعاشة', 'وجبات', 'تغذية', 'مطابخ', 'ضيافة']],
        'education'   => ['activities' => ['تدريب', 'تعليم'], 'keywords' => ['تدريب', 'دورات', 'برامج تعليمية', 'تعليم إلكتروني', 'تأهيل']],
        'healthcare'  => ['activities' => ['خدمات طبية', 'رعاية صحية'], 'keywords' => ['طبية', 'عيادات', 'رعاية صحية', 'مستلزمات طبية', 'تشغيل']],
        'technology'  => ['activities' => ['تقنية المعلومات', 'برمجيات'], 'keywords' => ['برمجيات', 'أنظمة', 'تطبيق', 'حلول تقنية', 'أمن سيبراني', 'سحابية']],
        'agency'      => ['activities' => ['تسويق وإعلان', 'إنتاج محتوى'], 'keywords' => ['تسويق', 'حملات إعلانية', 'إنتاج', 'هوية بصرية', 'تواصل اجتماعي', 'فعاليات']],
    ];
    return $m[$ind] ?? $m['ecommerce'];
}

/** يبني المنافسات والترسيات العامة لو مش متبنية النهاردة */
function demo_tenders_ensure(): void
{
    $pdo = db();
    $feed = function_exists('tnd_feed_file') ? tnd_feed_file() : ROOT_DIR . '/uploads/feed/tenders.json';
    $day = gmdate('Y-m-d') . '|' . (is_file($feed) ? filemtime($feed) : 0);
    $cur = (string)$pdo->query("SELECT value FROM settings WHERE name = 'demo_tenders_day'")->fetchColumn();
    if ($cur === $day) return;
    $lk = $pdo->query("SELECT GET_LOCK('demo_tenders', 30)")->fetchColumn();
    try {
        $cur = (string)$pdo->query("SELECT value FROM settings WHERE name = 'demo_tenders_day'")->fetchColumn();
        if ($cur === $day) return;
        if (function_exists('tnd_awards_ensure')) tnd_awards_ensure();
        if (!demo_feed_load($feed)) { demo_tenders_build(); demo_awards_build(); }
        foreach (['demo_tenders_day' => $day, 'tenders_last_ingest' => (is_file($feed) ? gmdate('Y-m-d H:i:s', filemtime($feed)) : gmdate('Y-m-d H:i:s')), 'awards_pulled_at' => gmdate('Y-m-d H:i:s')] as $k => $v)
            $pdo->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute([$k, $v]);
    } finally { if ($lk) $pdo->query("SELECT RELEASE_LOCK('demo_tenders')"); }
}

/** منافسات وترسيات حقيقية من نسخة الإنتاج (ملف للقراءة بس). بيانات حكومية منشورة للعامة. */
function demo_feed_load(string $f): bool
{
    if (!is_file($f)) return false;
    $j = json_decode((string)@file_get_contents($f), true);
    if (!is_array($j) || empty($j['tenders'])) return false;
    $pdo = db();
    try { $pdo->exec("ALTER TABLE tenders ADD COLUMN detail MEDIUMTEXT NULL"); } catch (Throwable $e) {}
    $tc = ['src','ext_id','ref','id_str','name','agency','branch','type','activity','booklet','published_at','inquiry_at','deadline','first_seen','last_seen','region','country','url','detail'];
    $ac = ['src','ext_id','country','title','client','winner','sector','value_text','awarded_at','published_at','url','detail'];
    $pdo->beginTransaction();
    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->exec('DELETE FROM tender_marks'); $pdo->exec('DELETE FROM tenders');
        foreach (array_chunk($j['tenders'], 300) as $ch) {
            $vals = []; foreach ($ch as $r) foreach ($tc as $c) $vals[] = $r[$c] ?? null;
            $pdo->prepare('INSERT IGNORE INTO tenders (' . implode(',', $tc) . ') VALUES ' . implode(',', array_fill(0, count($ch), '(' . rtrim(str_repeat('?,', count($tc)), ',') . ')')))->execute($vals);
        }
        if (!empty($j['awards'])) {
            $pdo->exec('DELETE FROM gcc_awards');
            foreach (array_chunk($j['awards'], 300) as $ch) {
                $vals = []; foreach ($ch as $r) foreach ($ac as $c) $vals[] = $r[$c] ?? null;
                $pdo->prepare('INSERT IGNORE INTO gcc_awards (' . implode(',', $ac) . ') VALUES ' . implode(',', array_fill(0, count($ch), '(' . rtrim(str_repeat('?,', count($ac)), ',') . ')')))->execute($vals);
            }
        } else demo_awards_build();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $pdo->commit();
    } catch (Throwable $e) { $pdo->rollBack(); return false; }
    return true;
}

function demo_tenders_build(): void
{
    $pdo = db();
    mt_srand(crc32('tenders' . gmdate('Y-m-d')));
    $themes = [
        ['توريد وتركيب %s', ['أنظمة إدارة المحتوى', 'شاشات عرض رقمية', 'منصة رقمية للخدمات', 'أنظمة تخطيط الموارد', 'حلول تقنية للفروع']],
        ['تقديم خدمات %s', ['تسويق رقمي وإدارة حسابات التواصل الاجتماعي', 'حملات إعلانية توعوية', 'إنتاج محتوى مرئي', 'إدارة فعاليات ومؤتمرات', 'هوية بصرية متكاملة']],
        ['تنفيذ %s', ['برامج تدريب وتأهيل للموظفين', 'دورات تدريبية في القيادة', 'برامج تعليمية إلكترونية', 'تطوير تطبيق جوال للخدمات', 'مشروع أمن سيبراني']],
        ['تشغيل وصيانة %s', ['عيادات طبية', 'مطابخ مركزية', 'أنظمة سحابية', 'مباني إدارية', 'مراكز رعاية صحية']],
        ['توفير %s', ['وجبات إعاشة للموظفين', 'مستلزمات طبية', 'خدمات ضيافة', 'خدمات تغذية للمستشفيات', 'وحدات سكنية للموظفين']],
        ['دراسة وتصميم %s', ['متجر إلكتروني للهيئة', 'بوابة إلكترونية', 'إدارة أملاك عقارية', 'خطة تسويق عقاري', 'نظام حجز مواعيد']],
    ];
    $agencies = [
        ['SA', 'وزارة الصحة', 'الرياض'], ['SA', 'وزارة التعليم', 'الرياض'], ['SA', 'أمانة منطقة الرياض', 'الرياض'], ['SA', 'الهيئة العامة للسياحة', 'جدة'],
        ['SA', 'جامعة الملك سعود', 'الرياض'], ['SA', 'هيئة تطوير المنطقة الشرقية', 'الدمام'], ['SA', 'المؤسسة العامة للتدريب التقني والمهني', 'الرياض'],
        ['SA', 'وزارة الشؤون البلدية', 'مكة المكرمة'], ['SA', 'هيئة الرياضة', 'جدة'], ['SA', 'التجمع الصحي الأول', 'الرياض'],
        ['AE', 'هيئة الطرق والمواصلات', 'دبي'], ['AE', 'دائرة التنمية الاقتصادية', 'أبوظبي'], ['KW', 'وزارة الإعلام', 'الكويت'],
        ['QA', 'وزارة الصحة العامة', 'الدوحة'], ['BH', 'هيئة المعلومات والحكومة الإلكترونية', 'المنامة'], ['OM', 'وزارة التربية والتعليم', 'مسقط'],
    ];
    $types = ['منافسة عامة', 'منافسة محدودة', 'شراء مباشر', 'اتفاقية إطارية'];
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $pdo->exec("DELETE FROM tender_marks WHERE tender_id IN (SELECT id FROM tenders WHERE src = 'demo')");
    $pdo->exec("DELETE FROM tenders WHERE src = 'demo'");
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $ins = $pdo->prepare('INSERT INTO tenders (src, ext_id, ref, id_str, name, agency, branch, type, activity, booklet, published_at, inquiry_at, deadline, first_seen, last_seen, region, country, url) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $now = time(); $n = 0;
    for ($i = 0; $i < 360; $i++) {
        [$fmt, $objs] = $themes[$i % count($themes)];
        $obj = $objs[mt_rand(0, count($objs) - 1)];
        [$co, $ag, $city] = $agencies[mt_rand(0, count($agencies) - 1)];
        $pub = $now - mt_rand(0, 20) * 86400 - mt_rand(0, 80000);
        $dead = $now + mt_rand(-5, 45) * 86400 + mt_rand(0, 80000); // شوية خلصت عشان الفلاتر يبان فيها فرق
        $ref = (string)(260000000 + $i * 37 + mt_rand(0, 30));
        $ins->execute(['demo', 9000000 + $i, $ref, 'DEMO-' . $ref, sprintf($fmt, $obj) . ' — ' . $city, $ag, 'إدارة المشتريات', $types[mt_rand(0, 3)],
            preg_replace('/^(\S+\s\S+).*/u', '$1', $obj), [0, 500, 1000, 1500, 2500][mt_rand(0, 4)], date('Y-m-d H:i:s', $pub), date('Y-m-d H:i:s', $pub + 7 * 86400),
            date('Y-m-d H:i:s', $dead), date('Y-m-d H:i:s', $pub), date('Y-m-d H:i:s', $now), $city, $co, null]);
        $n++;
    }
}

function demo_awards_build(): void
{
    $pdo = db();
    mt_srand(crc32('awards' . gmdate('Y-m-d')));
    $rows = [
        ['تطوير منصة رقمية لخدمات المستفيدين', 'تقنية المعلومات', 'شركة حلول المستقبل للتقنية'],
        ['حملة توعوية متكاملة على وسائل التواصل', 'التسويق والإعلان', 'وكالة أفق للإعلان'],
        ['تشغيل وصيانة المراكز الصحية', 'الرعاية الصحية', 'شركة الرعاية المتقدمة الطبية'],
        ['توريد وجبات الإعاشة للمستشفيات', 'الإعاشة', 'شركة المذاق الأول للتموين'],
        ['برنامج تدريب القيادات الوسطى', 'التدريب', 'معهد التميز للتدريب'],
        ['تصميم وتنفيذ مجمع سكني', 'العقارات والبناء', 'شركة دار الإعمار للتطوير'],
        ['تنفيذ مشروع الأمن السيبراني', 'تقنية المعلومات', 'شركة درع الشبكات'],
        ['إنتاج محتوى مرئي لحملة وطنية', 'التسويق والإعلان', 'استوديو ضوء للإنتاج'],
        ['إنشاء متجر إلكتروني للمنتجات الحرفية', 'التجارة الإلكترونية', 'شركة سوق رقمي'],
        ['تطوير نظام حجز المواعيد', 'الرعاية الصحية', 'شركة نبض التقنية'],
    ];
    $clients = [['SA', 'وزارة الصحة'], ['SA', 'أمانة منطقة الرياض'], ['AE', 'هيئة الطرق والمواصلات'], ['KW', 'وزارة الإعلام'], ['QA', 'وزارة البلدية'], ['OM', 'وزارة التربية والتعليم'], ['BH', 'هيئة الكهرباء والماء'], ['SA', 'جامعة الملك عبدالعزيز']];
    $pdo->exec("DELETE FROM gcc_awards WHERE src = 'demo'");
    $ins = $pdo->prepare('INSERT INTO gcc_awards (src, ext_id, country, title, client, winner, sector, value_text, awarded_at, published_at, url, detail) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    for ($i = 0; $i < 140; $i++) {
        [$title, $sector, $winner] = $rows[$i % count($rows)];
        [$co, $client] = $clients[mt_rand(0, count($clients) - 1)];
        $val = mt_rand(4, 950) * 10000;
        $at = time() - mt_rand(0, 120) * 86400;
        $vt = number_format($val) . ' ' . ['SA' => 'ريال', 'AE' => 'درهم', 'KW' => 'دينار', 'QA' => 'ريال قطري', 'OM' => 'ريال عماني', 'BH' => 'دينار'][$co];
        $det = ['facts' => [['العميل', $client], ['الشركة الفائزة', $winner], ['القيمة', $vt], ['مدة العقد', mt_rand(6, 36) . ' شهر'], ['عدد المتقدمين', (string)mt_rand(3, 14)]],
            'scope' => 'يشمل العقد ' . $title . ' لصالح ' . $client . '، مع خدمات الدعم والتشغيل طوال مدة العقد. (بيانات تجريبية)',
            'story' => ['أعلن ' . $client . ' ترسية عقد ' . $title . ' على ' . $winner . ' بقيمة ' . $vt . '.', 'هذه ترسية تجريبية لأغراض العرض فقط، وليست خبرًا حقيقيًا.'],
            'sources' => ['بيانات تجريبية']];
        $ins->execute(['demo', 8000000 + $i, $co, $title . ' — ' . $client, $client, $winner, $sector, $vt, date('Y-m-d H:i:s', $at), date('Y-m-d H:i:s', $at + 86400), null, json_encode($det, JSON_UNESCAPED_UNICODE)]);
    }
}
