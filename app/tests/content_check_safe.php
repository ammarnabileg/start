<?php
// فحوص نصوص خطة المحتوى: الأرقام ومصادرها، واللغة واللهجة، والتنظيف، ومنشور X بلغتين. لا تستدعي أي خدمة
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../demo/boot.php'; require __DIR__ . '/../core.php'; require __DIR__ . '/../zernio.php';
foreach (glob(__DIR__ . '/../modules/*.php') as $f) require $f;
$bad = 0; $n = 0; $is = function (string $w, $g, $e) use (&$bad, &$n) { $n++; if ($g !== $e) { $bad++; echo "FAIL $w: " . json_encode($g, JSON_UNESCAPED_UNICODE) . ' wanted ' . json_encode($e, JSON_UNESCAPED_UNICODE) . "\n"; } };
$db = db(); $db->exec("INSERT INTO users (name, email, password_hash, role) VALUES ('C', 'cck" . getmypid() . "@test.invalid', 'x', 'user')"); $uid = (int)$db->lastInsertId();
$db->exec("INSERT INTO workspaces (name, created_by, approval_status, sub_status, reviewed_at) VALUES ('C', $uid, 'approved', 'active', NOW())"); $wid = (int)$db->lastInsertId();
$GLOBALS['__ws_override'] = $db->query("SELECT w.*, 'owner' my_role FROM workspaces w WHERE id = $wid")->fetch();
$db->prepare('INSERT INTO kb_sections (workspace_id, section, data) VALUES (?, "company", ?)')->execute([$wid, json_encode(['name' => 'Zeta', 'about' => "تأسست عام ٢٠١٣، ولدينا أكثر من 70 شريكًا.\nنوفر حتى 30% من وقت الصيانة. السعر 1,500 ريال."], JSON_UNESCAPED_UNICODE)]);
$v = fn(string $s) => array_map(fn($c) => [$c[1], $c[2]], cck_claims($s));
$is('percent both ways', [$v('٧٠٪ من العملاء'), $v('وفر 70 بالمئة')], [[[70.0, true]], [[70.0, true]]]); $is('money', $v('خسارة 2 مليون ريال و50,000 ريال ومليونا دولار'), [[2000000.0, false], [50000.0, false], [2000000.0, false]]);
$is('not claims', $v("1. أولًا\n2. ثانيًا معيار ISO 27001 دعم 24/7 اتصل +966 55 123 4567 #رؤية_2030 https://a.com/99 في 2026"), []); $is('joined to a letter', $v('بروتوكول H264 وشبكة 5G و4K'), []);
$p = ['id' => 0, 'goal' => 'نريد 25 عميلًا', 'opts' => '{}']; $f = fn(string $s) => array_map(fn($x) => [$x[0], $x[1]], cck_facts(['linkedin' => $s, 'topic' => []], $p, $wid));
$is('sources', $f('منذ 2013 مع 70 شريكًا بسعر 1500 ريال، ووفرنا 30% لـ 25 عميل'), [['2013', true], ['70', true], ['1500 ريال', true], ['30%', true], ['25 عميل', true]]); $is('a count is not a percent', $f('70% من الشركات و14 أداة'), [['70%', false], ['14 أداة', false]]);
$is('snippet', strpos(cck_facts(['linkedin' => '30%'], $p, $wid)[0][2], 'الصيانة') !== false, true);
$is('client story', [cck_story(['linkedin' => 'وفّر أحد عملائنا الكثير'], $wid), cck_story(['linkedin' => 'نخدم عملاءنا'], $wid)], [true, false]);
$is('name', [cck_name_fix('شركة واتد ديجيتال ووتد وبواتد، وتدريب', 'وتد'), cck_name_fix('كتاب', 'كتب')], ['شركة وتد ديجيتال ووتد وبوتد، وتدريب', 'كتب']); $is('short name is left', cck_name_fix('ماس', 'مس'), 'ماس');
$is('language', [cck_lang('نص عربي واضح', 'ar', 'x'), cck_lang('English only text', 'ar', 'x') !== '', cck_lang('English only text', 'ar_en', 'x') !== '', cck_lang("نص عربي كامل\n\nEnglish version here", 'ar_en', 'x'), cck_lang('فيه عربي with some English', 'en', 'x') !== '', cck_lang('نؤمّن شبكات OT وIT عبر Fortinet', 'ar', 'x')], ['', true, true, '', true, '']);
$is('dialect', [cck_dialect('ليش الحين تبغى', 'Modern Standard Arabic'), cck_dialect('ليش الحين تبغى', 'Saudi Arabic (light Najdi/Hijazi)'), cck_dialect('عشان كده', 'Kuwaiti Arabic'), cck_dialect('أي نص عشان', '')], [['الحين', 'تبغى', 'ليش'], [], ['عشان', 'كده'], []]);
$is('separators go', cck_tidy("أول\n---\nثان\n\n\n\n***\nثالث"), "أول\n\nثان\n\nثالث"); $long = str_repeat('هذه جملة طويلة نسبيًا لتجربة تقسيم الفقرات هنا. ', 9) . '#وسم #ثان'; $is('wall of text is split', [substr_count(cck_tidy($long), "\n\n") >= 3, substr(cck_tidy($long), -strlen("\n\n#وسم #ثان"))], [true, "\n\n#وسم #ثان"]);
$ar = 'هذا نص عربي للنشر على المنصة ' . str_repeat('كلمة ', 38) . '#وسم'; $en = 'This is the English version ' . str_repeat('word ', 36) . '#tag'; $x = $ar . "\n\n" . $en;
$is('two languages become a thread', [count(cck_thread($x)), cck_thread($ar), cck_x($x, 'ar_en') === $x], [2, [], true]);
$s = 'افتتاحية مهمة. ' . str_repeat('وسط طويل ', 20) . '. ' . str_repeat('وسط آخر ', 15) . '. احجز الآن. #a #b #c'; $r = cck_x($s, 'ar'); $is('only the extra goes', [cpl_x_len($r) <= 280, strpos($r, 'افتتاحية مهمة.') === 0, strpos($r, 'احجز الآن') !== false], [true, true, true]); $is('short stays', cck_x('قصير #a #b'), 'قصير #a #b');
$it = ['linkedin' => 'طويل', 'x' => $x, 'topic' => ['ig' => 'نص إنستغرام']]; $is('text per platform', [cpl_text_for($it, 'instagram'), cpl_text_for($it, 'threads'), cpl_text_for($it, 'facebook'), cpl_text_for($it, 'bluesky') === $ar, cpl_text_for($it, 'twitter') === $x], ['نص إنستغرام', 'نص إنستغرام', 'طويل', true, true]);
$is('topic is completed', array_intersect_key(cck_topic(['title' => 'a', 'category' => 'trust|authority', 'objective' => 'x'], ['services' => ['S'], 'audience' => 'مدير المشتريات، غيره']), array_flip(['category', 'objective', 'service', 'audience'])), ['category' => 'trust', 'objective' => 'consideration', 'service' => 'S', 'audience' => 'مدير المشتريات']);
$row = fn(int $q, string $li, string $t = '') => ['seq' => $q, 'linkedin' => $li, 'topic' => ['title' => $t, 'angle' => '']]; $same = 'هذه الجملة الطويلة تتكرر حرفيًا في أكثر من منشور واحد هنا'; $sim = [];
$rp = cck_repeats([$row(1, "أول.\n$same\nاطلب عرض السعر من الموقع\n#a #b", 'كيف تحمي شبكة المصنع من التوقف المفاجئ'), $row(2, "ثان.\n$same\nاطلب عرض السعر من الموقع\n#b #a", 'حماية شبكة المصنع من التوقف المفاجئ كيف تحمي'), $row(3, "مختلف تمامًا.\nتواصل مع الفريق اليوم\n#c", 'تدريب الموظفين على البريد')], $sim); $is('repeats', [isset($rp[0]), count($rp[1] ?? []), isset($rp[2]), $sim], [false, 3, false, [1 => 1]]);
$q = cck_post(['headline' => 'أمن «شبكتك»\nSecure your «network»', 'carousel' => [['title' => 'a — b']]], []); $is('headline lines', [substr_count($q['headline'], "\n"), strpos($q['carousel'][0]['title'], '—')], [1, false]);
// الاعتماد يتوقف عند رقم بلا مصدر
$db->exec("INSERT INTO cp_plans (workspace_id, user_id, name, goal, cnt, opts, refs, stage, status) VALUES ($wid, $uid, 'P', 'g', 2, '{}', '[]', 'done', 'review')"); $pid = (int)$db->lastInsertId();
foreach ([[1, 'نوفر 30% من الوقت'], [2, 'نوفر 95% من الوقت']] as [$sq, $li]) $db->prepare('INSERT INTO cp_items (plan_id, workspace_id, seq, topic, linkedin, x, status) VALUES (?, ?, ?, "{}", ?, "x", "draft")')->execute([$pid, $wid, $sq, $li]);
$its = cpl_items($pid); $is('which posts stop', cck_unsourced(array_column($its, 'id'), cpl_plan($pid)), [[2, ['95%']]]); $is('facts on the list', [$its[0]['facts'][0][1], $its[1]['facts'][0][1]], [true, false]);
cck_extras($its[0]['id'], ['headline_alts' => ['أول «خيار»', 'ثان'], 'ig' => 'نص']); cpl_save_item($its[0]['id'], ['ig' => 'معدّل']); $z = cpl_item($its[0]['id']); $is('extras kept', [$z['topic']['ig'], count($z['topic']['alts'])], ['معدّل', 2]);
echo $bad ? "$bad failed of $n\n" : "OK content check: $n checks\n"; exit($bad ? 1 : 0);
