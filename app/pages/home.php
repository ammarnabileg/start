<?php
/* الصفحة الرئيسية العامة: تموضع «نظام تشغيل نمو الأعمال»، وعروض تفاعلية يجرّبها الزائر بنفسه.
   بيانات العروض أمثلة مكتوبة هنا ومعلّمة بأنها توضيحية، ولا يُرسل منها طلب إلى الخادم. الأرقام الحقيقية الوحيدة هي أعداد المنافسات المفتوحة. */
if (current_user()) redirect(url('dashboard'));
$siteName = setting('site_name', t('لوحة النشر')); $ar = lang() === 'ar';
$canReg = setting('allow_signup', '1') === '1' && setting('maintenance', '0') !== '1'; $growOn = grow_cfg()['on']; $reg = url($canReg ? 'register' : 'login'); $start = $growOn ? '#start' : $reg;
$l = function (string $a, string $b) use ($ar): string { return $ar ? $a : $b; }; // نص الصفحة بلغتيه في مكان واحد
$ic = function (string $d, string $c = 'hn-i') { return '<svg class="' . $c . '" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="' . $d . '"/></svg>'; };
$am = mi_cache_get('home_tenders', 600); // الأرقام تُحسب مرة كل 10 دقائق لا مع كل زائر
if (!is_array($am)) {
    $am = ['co' => [], 'feed' => []];
    try {
        $pdo = db(); $per = [];
        foreach ($pdo->query("SELECT country, COUNT(*) n FROM tenders WHERE deadline >= NOW() AND country <> '' GROUP BY country") as $r) $am['co'][$r['country']] = (int)$r['n'];
        foreach ($pdo->query("SELECT country, name FROM tenders WHERE deadline >= NOW() AND country <> '' AND name <> '' ORDER BY id DESC LIMIT 400") as $r) { // عنوان ودولة فقط، وبحد 3 لكل دولة
            if (($per[$r['country']] = ($per[$r['country']] ?? 0) + 1) > 3) continue;
            $am['feed'][] = [$r['country'], mb_substr(trim((string)preg_replace('/\s+/u', ' ', $r['name'])), 0, 70)]; if (count($am['feed']) >= 36) break;
        }
        mi_cache_put('home_tenders', $am);
    } catch (Throwable $e) { error_log('home: ' . $e->getMessage()); }
}
$amCo = (array)$am['co']; $amFeed = (array)$am['feed']; $amN = array_sum($amCo); arsort($amCo);
$P = ['find' => 'M21 21l-4.3-4.3M11 18a7 7 0 100-14 7 7 0 000 14z', 'make' => 'M12 20h9M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z', 'grow' => 'M3 17l6-6 4 4 8-8M15 7h6v6', 'talk' => 'M21 12a8 8 0 01-11.6 7.1L3 21l1.9-6.4A8 8 0 1121 12z', 'sell' => 'M20 6L9 17l-5-5', 'ai' => 'M12 3l2.1 5.4L19.5 10l-5.4 2.1L12 17.5l-2.1-5.4L4.5 10l5.4-1.6z'];

/* كل الخدمات: [القسم، الاسم، الوصف] */
$svc = [
    ['find', $l('المنافسات الحكومية', 'Government tenders'), $l('منافسات من منصة اعتماد وبوابات عربية أخرى، مرتبة حسب مطابقتها لنشاطك وموعد إغلاقها.', 'Tenders from Etimad and other Arab portals, ranked by how well they fit your business and when they close.')],
    ['find', $l('المنافسات المرساة', 'Awarded contracts'), $l('من فاز وبكم ومن تقدّم، لتعرف أسعار السوق قبل أن تسعّر.', 'Who won, at what price, and who else bid, so you know the market before you quote.')],
    ['find', $l('مؤشرات السوق', 'Market indicators'), $l('الإنفاق حسب الدولة والقطاع، وأكبر الجهات المشترية والشركات الفائزة، بعملة واحدة للمقارنة.', 'Spend by country and sector, top buyers and winners, compared in one currency.')],
    ['find', $l('مراقبة المنافسين', 'Competitor monitoring'), $l('تغيّر المواقع والأسعار والخدمات والوظائف والإعلانات، مع تنبيه عند كل تغيير مهم.', 'Changes in sites, prices, services, jobs and ads, with an alert when something important moves.')],
    ['find', $l('الشركات المستهدفة', 'Target companies'), $l('شركات بالمجال والحجم والمدينة، والمسؤولون فيها.', 'Companies by industry, size and city, with the people in charge.')],
    ['find', $l('الموردون', 'Vendors'), $l('ملف لكل مورد، وطلبات تسعير، ومقارنة للعروض في جدول واحد.', 'A file for every vendor, quote requests, and offers compared in one table.')],
    ['make', $l('استوديو المحتوى', 'Content studio'), $l('خطط ومنشورات بالعربية ولهجاتها والإنجليزية، بهوية شركتك.', 'Plans and posts in Arabic, its dialects and English, in your brand voice.')],
    ['make', $l('المصمم', 'Designer'), $l('تصاميم بشعارك وألوانك وخطوطك، وإزالة الخلفية، وصور بالذكاء الاصطناعي.', 'Designs with your logo, colors and fonts, background removal, and AI images.')],
    ['make', $l('النشر والجدولة', 'Publishing and scheduling'), $l('تقويم وطوابير وأفضل الأوقات، ونص مناسب لكل منصة.', 'A calendar, queues and best times, with text adapted to each platform.')],
    ['make', $l('موافقات النشر', 'Publishing approvals'), $l('الموظف يكتب، والمدير يوافق قبل النشر.', 'Your team writes, and a manager approves before anything goes out.')],
    ['make', $l('مكتبة الوسائط', 'Media library'), $l('صورك وفيديوهاتك وملفات OneDrive في مكان واحد.', 'Your images, videos and OneDrive files in one place.')],
    ['grow', $l('الحملات الإعلانية', 'Ad campaigns'), $l('حملات على Meta وGoogle وLinkedIn وTikTok ومنصات أخرى، بميزانية وموافقات وتنبيهات تكلفة.', 'Campaigns on Meta, Google, LinkedIn, TikTok and more, with budgets, approvals and cost alerts.')],
    ['grow', $l('الجماهير', 'Audiences'), $l('جماهير من عملائك وزوار موقعك، واستهداف للشركات.', 'Audiences from your customers and site visitors, plus B2B targeting.')],
    ['grow', $l('التحليلات والتقارير', 'Analytics and reports'), $l('الوصول والتفاعل وأفضل الساعات ومؤشرات الأداء، وتقارير دورية بالبريد.', 'Reach, engagement, best hours and KPIs, with regular reports by email.')],
    ['talk', $l('صندوق الرسائل', 'Unified inbox'), $l('رسائل وتعليقات كل الحسابات، مع تصنيفها واقتراح الرد.', 'Messages and comments from every account, sorted, with a suggested reply.')],
    ['talk', $l('واتساب', 'WhatsApp'), $l('قوالب ورسائل جماعية وتسلسلات متابعة، ومساعد يفهم الرسائل الصوتية.', 'Templates, broadcasts and follow-up sequences, and an assistant that understands voice notes.')],
    ['talk', $l('البريد وMicrosoft 365', 'Email and Microsoft 365'), $l('بريدك وصناديق الشركة المشتركة والتقويم وTeams وOneDrive.', 'Your mail, shared company mailboxes, calendar, Teams and OneDrive.')],
    ['talk', $l('المكالمات والرسائل القصيرة', 'Calls and SMS'), $l('أرقام للشركة، ومكالمات تُسجّل في ملف العميل.', 'Company numbers, with calls logged in the customer record.')],
    ['talk', $l('نشاط Google التجاري', 'Google Business'), $l('بيانات فروعك وصورها والرد على التقييمات.', 'Your locations’ details, photos and review replies.')],
    ['sell', $l('إدارة العملاء', 'CRM'), $l('مراحل ومتابعات وصفقات وتوزيع على الفريق، بلا عملاء مكررين.', 'Stages, follow-ups, deals and assignment, without duplicate contacts.')],
    ['sell', $l('عروض الأسعار التفاعلية', 'Interactive quotes'), $l('عرض برابط: تعرف متى فُتح، والعميل يوافق أو يرفض منه مباشرة.', 'A quote as a link: see when it was opened, and let the customer accept or decline in place.')],
    ['sell', $l('النماذج والحجز', 'Forms and booking'), $l('نماذج وصفحات هبوط وحجز مواعيد، وكل رد يصبح عميلًا.', 'Forms, landing pages and booking, where each response becomes a lead.')],
    ['sell', $l('الأهداف وتقارير المبيعات', 'Goals and sales reports'), $l('أهداف شهرية، ومصادر العملاء، ونسب التحويل، وأداء الفريق.', 'Monthly goals, lead sources, conversion rates and team performance.')],
    ['ai', $l('قاعدة المعرفة', 'Knowledge base'), $l('ملفاتك وصفحات موقعك مرجع واحد تعتمد عليه الكتابة والردود.', 'Your files and site pages as the one source that writing and replies rely on.')],
    ['ai', $l('الأتمتة وسير العمل', 'Automations and workflows'), $l('شروط وانتظار وتفرعات، وتحويل إلى موظف عند الحاجة.', 'Conditions, waits and branches, with a handover to a person when needed.')],
    ['ai', $l('نماذج الذكاء الاصطناعي', 'AI models'), $l('OpenAI وAnthropic وGoogle Gemini وOpenRouter، بنموذج لكل مهمة وحد إنفاق شهري.', 'OpenAI, Anthropic, Google Gemini and OpenRouter, with a model per task and a monthly spending limit.')],
    ['ai', $l('الربط مع Claude وChatGPT', 'Claude and ChatGPT connection'), $l('مساعدك يقرأ بيانات شركتك وينفّذ بالصلاحيات التي تمنحها له.', 'Your assistant reads your company data and acts within the permissions you give it.')],
    ['ai', $l('واجهة الشركاء البرمجية', 'Partner API'), $l('أنشئ شركات تابعة ومفاتيح وحدودًا من نظامك.', 'Create sub-companies, keys and limits from your own system.')],
    ['ai', $l('إضافة المتصفح', 'Browser extension'), $l('أدواتك داخل LinkedIn وGmail وواتساب ويب.', 'Your tools inside LinkedIn, Gmail and WhatsApp Web.')],
];
$pil = ['find' => $l('اكتشاف الفرص', 'Find opportunities'), 'make' => $l('المحتوى والنشر', 'Content and publishing'), 'grow' => $l('التسويق والقياس', 'Marketing and measurement'), 'talk' => $l('التواصل', 'Conversations'), 'sell' => $l('المبيعات', 'Sales'), 'ai' => $l('الذكاء والتكامل', 'AI and integrations')];

/* العرض الأول: فرصة واحدة تمر بالمراحل الخمس، حسب نشاط الزائر */
$sar = $l('ر.س', 'SAR');
$ind = [
    ['n' => $l('تقنية المعلومات', 'IT services'), 't' => $l('توريد وتشغيل شبكة لمبنى إداري', 'Supply and run a network for an office building'), 'w' => $l('الرياض', 'Riyadh'), 'd' => 9, 'y' => [$l('نشاطك يشمل الشبكات', 'Your services include networking'), $l('نفذتم مشروعًا مشابهًا', 'You delivered a similar project'), $l('المدينة ضمن نطاق عملك', 'The city is in your service area')],
        'p' => $l("انقطاع الشبكة ساعة واحدة يوقف فريقًا كاملًا.\n\nقبل أن تختار مورد شبكتك، اسأله ثلاثة أسئلة:\n• من يرد عليك بعد التشغيل؟\n• كم يستغرق تبديل القطعة المعطلة؟\n• هل المخططات ملك لك؟", "One hour of downtime stops a whole team.\n\nBefore you pick a network supplier, ask three questions:\n• Who answers after go-live?\n• How long does it take to swap a failed part?\n• Do you own the diagrams?"),
        'a' => $l('مديرو تقنية المعلومات في الرياض', 'IT managers in Riyadh'), 'q' => $l('هل يشمل العرض الدعم بعد التشغيل؟', 'Does the offer include support after go-live?'), 'r' => $l('نعم، يشمل دعمًا لمدة سنة وفق ملف خدماتنا. هل أرسل لك تفاصيل مستويات الدعم؟', 'Yes, it includes one year of support, as set out in our service file. Shall I send you the support levels?'), 'i' => [[$l('أجهزة الشبكة', 'Network equipment'), 310000], [$l('التركيب والتشغيل', 'Installation and setup'), 95000], [$l('دعم سنة', 'One year of support'), 55000]]],
    ['n' => $l('المقاولات', 'Contracting'), 't' => $l('ترميم وصيانة مدرسة', 'Renovate and maintain a school'), 'w' => $l('جدة', 'Jeddah'), 'd' => 14, 'y' => [$l('تصنيفك يغطي أعمال المباني', 'Your classification covers building works'), $l('القيمة ضمن حدود مشاريعك', 'The value is within your project range'), $l('الموعد يكفي لإعداد العرض', 'There is time to prepare a bid')],
        'p' => $l("إجازة الصيف قصيرة، وترميم المدرسة لا ينتظر.\n\nهكذا نقسّم العمل على ثمانية أسابيع:\n• أسبوعان للكهرباء والسباكة\n• أربعة للتشطيبات\n• أسبوعان للاختبار والتسليم", "Summer break is short, and a school renovation can’t wait.\n\nHere is how we split eight weeks:\n• Two for electrical and plumbing\n• Four for finishes\n• Two for testing and handover"),
        'a' => $l('مديرو المرافق والمشاريع في جدة', 'Facilities and project managers in Jeddah'), 'q' => $l('متى يمكنكم معاينة الموقع؟', 'When can you visit the site?'), 'r' => $l('مواعيد المعاينة المتاحة هذا الأسبوع: الثلاثاء 10 صباحًا أو الأربعاء 1 ظهرًا. أيهما يناسبك؟', 'Site visits open this week: Tuesday 10 AM or Wednesday 1 PM. Which suits you?'), 'i' => [[$l('أعمال كهرباء وسباكة', 'Electrical and plumbing'), 280000], [$l('تشطيبات', 'Finishes'), 420000], [$l('صيانة سنة', 'One year of maintenance'), 90000]]],
    ['n' => $l('المستلزمات الطبية', 'Medical supplies'), 't' => $l('توريد أجهزة تعقيم لمستشفى', 'Supply sterilizers to a hospital'), 'w' => $l('الدمام', 'Dammam'), 'd' => 6, 'y' => [$l('الأجهزة ضمن قائمة منتجاتك', 'The devices are in your product list'), $l('لديك مورد معتمد لها', 'You have an approved vendor for them'), $l('الجهة اشترت من هذا الصنف سابقًا', 'The buyer has purchased this category before')],
        'p' => $l("جهاز التعقيم لا يُشترى بالسعر وحده.\n\nراجع قبل الشراء:\n• سعة الدورة الواحدة مقابل حجم العمل اليومي\n• توفر قطع الغيار داخل المملكة\n• تدريب الفريق على التشغيل", "Price alone shouldn’t decide a sterilizer purchase.\n\nCheck before you buy:\n• Cycle capacity against your daily load\n• Spare parts available in the Kingdom\n• Training for the team"),
        'a' => $l('مديرو المشتريات في المستشفيات', 'Hospital procurement managers'), 'q' => $l('كم مدة التوريد؟', 'How long is delivery?'), 'r' => $l('مدة التوريد المسجلة في ملف المنتج أربعة أسابيع من أمر الشراء، ويشمل السعر التركيب والتدريب.', 'The product file lists four weeks from the purchase order. The price covers installation and training.'), 'i' => [[$l('أجهزة تعقيم', 'Sterilizers'), 360000], [$l('تركيب وتدريب', 'Installation and training'), 40000], [$l('عقد صيانة', 'Maintenance contract'), 48000]]],
    ['n' => $l('الخدمات اللوجستية', 'Logistics'), 't' => $l('نقل وتوزيع مواد بين المدن', 'Transport and distribute goods between cities'), 'w' => $l('المدينة المنورة', 'Madinah'), 'd' => 11, 'y' => [$l('المسارات ضمن شبكتك', 'The routes are in your network'), $l('أسطولك يغطي الحمولة المطلوبة', 'Your fleet covers the required load'), $l('مدة العقد تناسب طاقتك', 'The contract length fits your capacity')],
        'p' => $l("الشحنة المتأخرة تكلّف أكثر من أجرة النقل.\n\nما نرسله للعميل مع كل رحلة:\n• وقت الانطلاق\n• موقع الشاحنة\n• صورة إثبات التسليم", "A late shipment costs more than the freight.\n\nWhat our customers get with every trip:\n• Departure time\n• Truck location\n• Photo proof of delivery"),
        'a' => $l('مديرو سلاسل الإمداد', 'Supply chain managers'), 'q' => $l('هل يمكن تتبع الشحنات؟', 'Can we track shipments?'), 'r' => $l('نعم، يصلك رابط تتبع مع كل رحلة وصورة إثبات عند التسليم. هل ترغب في رحلة تجريبية؟', 'Yes. You get a tracking link with each trip and a photo on delivery. Would you like a trial run?'), 'i' => [[$l('نقل شهري', 'Monthly transport'), 240000], [$l('تخزين مؤقت', 'Short-term storage'), 60000], [$l('تأمين الحمولة', 'Cargo insurance'), 18000]]],
];
/* بقية الأمثلة حسب المجال: [منشور بالسعودي، منشور بالمصري] ثم أسماء العملاء الخمسة */
$indX = [
    [["إذا وقفت الشبكة ساعة، وقف الفريق كله.\n\nقبل لا تختار مورد شبكتك اسأله:\n• مين يرد علي بعد التشغيل؟\n• كم ياخذ تبديل القطعة؟\n• المخططات لي ولا لكم؟", "لو الشبكة وقعت ساعة، الفريق كله بيقف.\n\nقبل ما تختار مورد شبكتك اسأله:\n• مين هيرد عليا بعد التشغيل؟\n• تغيير القطعة بياخد قد إيه؟\n• الرسومات بتاعتي ولا بتاعتكم؟"], [$l('شركة نقل', 'Transport company'), $l('مجموعة عيادات', 'Clinic group'), $l('مصنع أغذية', 'Food factory'), $l('مكتب هندسي', 'Engineering office'), $l('سلسلة مقاهٍ', 'Café chain')]],
    [["إجازة الصيف قصيرة، وترميم المدرسة ما ينتظر.\n\nكذا نقسم الشغل على ثمانية أسابيع:\n• أسبوعين كهرباء وسباكة\n• أربعة تشطيبات\n• أسبوعين اختبار وتسليم", "إجازة الصيف قصيرة، وترميم المدرسة مش هيستنى.\n\nبنقسم الشغل على تمن أسابيع كده:\n• أسبوعين كهربا وسباكة\n• أربعة تشطيبات\n• أسبوعين اختبار وتسليم"], [$l('مدارس أهلية', 'Private schools'), $l('مجمع سكني', 'Residential compound'), $l('فندق', 'Hotel'), $l('مستودعات', 'Warehouses'), $l('مركز تجاري', 'Shopping center')]],
    [["جهاز التعقيم ما ينشرى بالسعر بس.\n\nقبل الشراء شيّك على:\n• سعة الدورة مقابل شغلك اليومي\n• قطع الغيار متوفرة داخل المملكة؟\n• تدريب الفريق", "جهاز التعقيم مايتشتريش بالسعر بس.\n\nقبل ما تشتري راجع:\n• سعة الدورة قصاد شغلك اليومي\n• قطع الغيار موجودة ولا لأ؟\n• تدريب الفريق"], [$l('مستشفى خاص', 'Private hospital'), $l('عيادات أسنان', 'Dental clinics'), $l('مختبر تحاليل', 'Medical lab'), $l('مركز تأهيل', 'Rehab center'), $l('مجمع طبي', 'Medical center')]],
    [["الشحنة المتأخرة تكلفك أكثر من أجرة النقل.\n\nاللي نرسله للعميل مع كل رحلة:\n• وقت الانطلاق\n• موقع الشاحنة\n• صورة إثبات التسليم", "الشحنة المتأخرة بتكلفك أكتر من أجرة النقل.\n\nاللي بنبعته للعميل مع كل رحلة:\n• وقت التحرك\n• مكان العربية\n• صورة إثبات التسليم"], [$l('متجر إلكتروني', 'Online store'), $l('موزع مواد غذائية', 'Food distributor'), $l('مصنع بلاستيك', 'Plastics factory'), $l('شركة أثاث', 'Furniture company'), $l('سلسلة صيدليات', 'Pharmacy chain')]],
];
foreach ($indX as $i => $x) { $ind[$i]['v'] = $x[0]; $ind[$i]['pc'] = $x[1]; }
$pick = function () use ($ind, $l) { ?><label class="hm-ind"><span><?= e($l('المثال لمجال', 'Example for')) ?></span><select data-ind><?php foreach ($ind as $i => $x): ?><option value="<?= $i ?>"><?= e($x['n']) ?></option><?php endforeach; ?></select></label><?php }; // يبدّل كل أمثلة الصفحة معًا
$steps = [['find', $l('اكتشف', 'Find')], ['make', $l('اصنع', 'Create')], ['grow', $l('روّج', 'Promote')], ['talk', $l('تواصل', 'Talk')], ['sell', $l('بِع', 'Sell')]];
$D = ['fx' => ['sto' => [$l('منافسة جديدة تطابق نشاطك: %1$s، %2$s.', 'A new tender that fits your business: %1$s, %2$s.'), $l('فتح العميل العرض وسأل: «%s» والرد المقترح جاهز.', 'The customer opened it and asked: “%s” A suggested reply is ready.')], 'ask' => $l('ثلاث منافسات تطابق نشاطك في %1$s. أقربها «%2$s»، فابدأ بها.', 'Three tenders match your business in %1$s. The nearest is “%2$s”, so start there.')], 'ind' => $ind, 'cur' => $sar, 'ar' => $ar, 'x' => [
    'fit' => $l('أسباب المطابقة', 'Why it fits'), 'close' => $l('تُغلق بعد', 'Closes in'), 'days' => $l('يومًا', 'days'), 'days2' => $l('أيام', 'days'), 'city' => $l('المدينة', 'City'), 'buyer' => $l('الجهة', 'Buyer'), 'gov' => $l('جهة حكومية', 'Government entity'),
    'b' => [$l('أضفها إلى الفرص', 'Add to opportunities'), $l('جدول المنشور', 'Schedule the post'), $l('أرسل للموافقة', 'Send for approval'), $l('أرسل الرد', 'Send the reply'), $l('موافقة العميل على العرض', 'Customer accepts the quote')], 'again' => $l('ابدأ من جديد', 'Start again'),
    'log' => [$l('أُضيفت المنافسة إلى الفرص', 'Tender added to opportunities'), $l('جُدول منشور على LinkedIn', 'LinkedIn post scheduled'), $l('أُرسلت الحملة لموافقة المدير', 'Campaign sent to the manager for approval'), $l('أُرسل الرد وسُجّل عميل جديد', 'Reply sent and new lead recorded'), $l('وافق العميل على العرض', 'Customer accepted the quote')], 'who' => [$l('المنافسات', 'Tenders'), $l('المحتوى', 'Content'), $l('الإعلانات', 'Ads'), $l('الرسائل', 'Inbox'), $l('المبيعات', 'Sales')], 'wait' => $l('لم تبدأ بعد', 'Not started'), 'now' => $l('الآن', 'Now'),
    'draft' => $l('مسودة LinkedIn من ملف شركتك', 'LinkedIn draft, written from your company file'), 'aud' => $l('الجمهور', 'Audience'), 'daily' => $l('الميزانية اليومية', 'Daily budget'), 'dur' => $l('المدة', 'Duration'), 'max' => $l('أقصى إنفاق', 'Maximum spend'), 'chan' => $l('المنصات', 'Platforms'), 'nochan' => $l('اختر منصة واحدة على الأقل', 'Choose at least one platform'), 'appr' => $l('لا يبدأ الصرف قبل موافقة المدير.', 'No money is spent before a manager approves.'),
    'src' => $l('الرد من: ملف الخدمات', 'Reply based on: service file'), 'lead' => $l('عميل من الحملة', 'Lead from the campaign'), 'edit' => $l('الرد المقترح، ويمكنك تعديله', 'Suggested reply. Edit it if you like'), 'quote' => $l('عرض سعر', 'Quote'), 'total' => $l('الإجمالي', 'Total'), 'open' => $l('فتح العميل العرض', 'Customer opened the quote'), 'done' => $l('تم الاعتماد', 'Accepted'), 'won' => $l('من منافسة إلى صفقة، في سجل واحد.', 'From tender to deal, in one record.'),
],
'stu' => [ // نصوص المثال تبقى بلغتها ولهجتها في الواجهتين
    ['ar', "كل عميل ينتظر ردًا هو صفقة قد تذهب لغيرك.\n\nجمعنا رسائل الشركة من واتساب والبريد ومنصات التواصل في مكان واحد، فصار الفريق يعرف من ينتظر، ومنذ متى، ومن المسؤول عنه.\n\nما أول شيء تراجعه كل صباح؟", 'كل عميل ينتظر ردًا هو صفقة قد تذهب لغيرك. اجمع رسائلك في مكان واحد.'],
    ['ar', "العميل اللي ينتظر ردك، ينتظره غيرك بعد.\n\nصارت رسايل الشركة كلها في مكان واحد: واتساب والبريد والسوشال. الفريق يعرف مين ينتظر، ومن متى، ومين المسؤول عنه.\n\nوش أول شي تشيّك عليه كل صباح؟", 'العميل اللي ينتظر ردك، ينتظره غيرك بعد. خل رسايلك كلها في مكان واحد.'],
    ['ar', "العميل اللي مستني ردك، في غيرك مستنيه.\n\nلمّينا رسايل الشركة كلها في مكان واحد: واتساب والإيميل والسوشيال. الفريق بقى عارف مين مستني، ومن إمتى، ومين المسؤول عنه.\n\nإيه أول حاجة بتبص عليها الصبح؟", 'العميل اللي مستني ردك، في غيرك مستنيه. لمّ رسايلك كلها في مكان واحد.'],
    ['en', "A customer waiting for a reply is a deal someone else can win.\n\nWe brought our WhatsApp, email and social messages into one place. Now the team knows who is waiting, since when, and who owns it.\n\nWhat do you check first every morning?", 'A customer waiting for a reply is a deal someone else can win. Bring your messages into one place.'],
],
'sx' => ['name' => $l('شركتك', 'Your company'), 'chars' => $l('حرف', 'characters'), 'of' => $l('من', 'of'), 'set' => $l('جُدول ليوم %s', 'Scheduled for %s'), 'pick' => $l('اختر يومًا لجدولة المنشور', 'Choose a day to schedule the post'), 'img' => $l('الرسائل في مكان واحد', 'All messages in one place')],
'pipe' => ['s' => [$l('جديد', 'New'), $l('تواصل', 'Contacted'), $l('عرض سعر', 'Quoted'), $l('مكسوب', 'Won')], 'c' => [[$l('شركة نقل', 'Transport company'), 0, 42000, 0], [$l('مجموعة عيادات', 'Clinic group'), 1, 65000, 1], [$l('مصنع أغذية', 'Food factory'), 2, 88000, 2], [$l('مكتب هندسي', 'Engineering office'), 0, 27000, 3], [$l('سلسلة مقاهٍ', 'Café chain'), 1, 36000, 0]], 'src' => [$l('إعلان LinkedIn', 'LinkedIn ad'), $l('نموذج الموقع', 'Website form'), $l('منافسة', 'Tender'), $l('واتساب', 'WhatsApp')], 'next' => $l('انقل «%1$s» إلى %2$s', 'Move “%1$s” to %2$s'), 'none' => $l('انقل عميلًا إلى «مكسوب» لترى مصدر المبيعات.', 'Move a lead to “Won” to see where sales come from.'), 'moved' => $l('انتقل «%1$s» إلى %2$s', '“%1$s” moved to %2$s')],
'inb' => [
    ['w', $l('سارة', 'Sara'), $l('كم سعر باقة الصيانة السنوية؟', 'How much is the yearly maintenance plan?'), [$l('طلب سعر', 'Price request'), $l('محايد', 'Neutral')], $l('السعر يعتمد على عدد الأجهزة، والباقات الثلاث في ملف خدماتنا. كم جهازًا لديكم لأرسل العرض المناسب؟', 'It depends on the number of devices, and our service file lists three plans. How many devices do you have, so I can send the right quote?'), $l('من: ملف الخدمات، صفحة الباقات', 'From: service file, plans page'), 1],
    ['instagram', $l('ماجد', 'Majed'), $l('طلبت من أسبوع ولم يصلني شيء!', 'I ordered a week ago and nothing has arrived!'), [$l('شكوى', 'Complaint'), $l('منزعج', 'Upset')], $l('نعتذر عن التأخير. حوّلت طلبك إلى زميل في خدمة العملاء ليتابعه معك الآن.', 'I’m sorry about the delay. I’ve passed your order to a colleague in customer care, who will follow up with you now.'), $l('حُوّلت إلى موظف، لأن الشكاوى لا يُغلقها المساعد', 'Handed to a person, because the assistant does not close complaints'), 2],
    ['facebook', $l('حساب مجهول', 'Unknown account'), $l('اربح آيفون الآن، اضغط الرابط', 'Win an iPhone now, click the link'), [$l('مزعج', 'Spam'), '-'], '', $l('أُخفي التعليق، ويمكنك إظهاره في أي وقت', 'Comment hidden. You can show it again at any time'), 3],
    ['linkedin', $l('هند', 'Hind'), $l('هل تعملون في الكويت؟', 'Do you work in Kuwait?'), [$l('استفسار', 'Question'), $l('مهتم', 'Interested')], $l('لا أجد في ملفاتنا ما يؤكد تغطية الكويت. سأسأل الفريق وأعود إليك اليوم.', 'I can’t find anything in our files that confirms we cover Kuwait. I’ll ask the team and get back to you today.'), $l('لا توجد معلومة مؤكدة، فلم يخمّن المساعد', 'No confirmed information, so the assistant did not guess'), 2],
], 'ix' => ['int' => $l('النوع', 'Type'), 'mood' => $l('المشاعر', 'Sentiment'), 'st' => ['', $l('رد مقترح', 'Suggested reply'), $l('محوّلة إلى موظف', 'Handed to a person'), $l('مخفي', 'Hidden')], 'none' => $l('لا يحتاج إلى رد.', 'No reply needed.')],
'ask' => [
    [$l('ما المنافسات التي تستحق التقديم هذا الأسبوع؟', 'Which tenders are worth bidding on this week?'), [$l('قرأ المنافسات المفتوحة', 'Read the open tenders'), $l('قارنها بملف شركتك', 'Compared them with your company file')], $l('ثلاث منافسات تطابق نشاطك. أقربها يُغلق بعد 6 أيام، وتحتاج إلى شهادة منتهية في ملفاتك، فابدأ بتجديدها.', 'Three tenders match your business. The nearest closes in 6 days and needs a certificate that has expired in your files, so renew that first.'), ''],
    [$l('من العملاء الذين نسينا متابعتهم؟', 'Which customers did we forget to follow up with?'), [$l('راجع مراحل العملاء', 'Checked the customer stages'), $l('قرأ آخر الرسائل', 'Read the latest messages')], $l('أربعة عملاء طلبوا عرض سعر ولم يصلهم رد منذ أسبوع. جهّزت رسالة لكل واحد بحسب آخر محادثة.', 'Four customers asked for a quote and have waited a week. I drafted a message for each, based on your last conversation.'), $l('إرسال 4 رسائل', 'Send 4 messages')],
    [$l('أوقف الحملة الأعلى تكلفة', 'Pause the most expensive campaign'), [$l('قرأ نتائج الحملات', 'Read campaign results'), $l('رتّبها حسب تكلفة العميل', 'Ranked them by cost per lead')], $l('حملة «عرض الصيف» هي الأعلى تكلفة لكل عميل. سأوقفها بعد موافقتك.', '“Summer offer” has the highest cost per lead. I’ll pause it once you approve.'), $l('إيقاف الحملة', 'Pause the campaign')],
    [$l('اكتب خطة محتوى لشهر رمضان', 'Write a content plan for Ramadan'), [$l('قرأ هوية الشركة وخدماتها', 'Read your brand and services'), $l('كتب 12 فكرة', 'Wrote 12 ideas')], $l('الخطة جاهزة كمسودات في تقويمك: 12 منشورًا على أربعة أسابيع. لن يُنشر شيء قبل مراجعتك.', 'The plan is in your calendar as drafts: 12 posts over four weeks. Nothing goes out before you review it.'), $l('حفظ المسودات', 'Save the drafts')],
], 'ax' => ['ok' => $l('وافقت', 'Approved'), 'sim' => $l('تمت الموافقة في المثال. لم يُنفّذ شيء حقيقي.', 'Approved in this example. Nothing real was carried out.'), 'need' => $l('ينتظر موافقتك', 'Waiting for your approval')],
];
$ag = [
    [$l('المحتوى', 'Content'), $l('يكتب خطة أسبوعية ومسودات منشورات من هوية شركتك.', 'Writes a weekly plan and post drafts from your brand.'), $l('مراجعة الخطة قبل جدولتها', 'You review the plan before it is scheduled')],
    [$l('النشر', 'Publishing'), $l('ينظّم التقويم والطوابير ويقترح أفضل الأوقات.', 'Organizes the calendar and queues and suggests the best times.'), $l('الموافقة على النشر', 'You approve what goes out')],
    [$l('الإعلانات', 'Ads'), $l('يتابع نتائج الحملات وينبّه عند ارتفاع التكلفة.', 'Watches campaign results and warns you when costs rise.'), $l('أي تغيير في الميزانية', 'You approve any budget change')],
    [$l('التحليلات', 'Analytics'), $l('يلخّص الأداء ويوضّح ما تغيّر ولماذا.', 'Sums up performance and explains what changed and why.'), $l('اختيار الهدف التالي', 'You choose the next goal')],
    [$l('المنافسات', 'Tenders'), $l('يطابق المنافسات الجديدة مع نشاطك ويرتّبها حسب الموعد.', 'Matches new tenders with your business and sorts them by deadline.'), $l('قرار التقديم', 'You decide whether to bid')],
    [$l('العملاء', 'CRM'), $l('يقترح من تتابع اليوم ويلخّص آخر تواصل.', 'Suggests who to follow up with today and sums up the last contact.'), $l('التواصل مع العميل', 'You contact the customer')],
    [$l('الأتمتة', 'Automation'), $l('ينفّذ القواعد التي تضعها: شرط، ثم انتظار، ثم إجراء.', 'Runs the rules you set: a condition, a wait, then an action.'), $l('تفعيل كل قاعدة', 'You switch each rule on')],
    [$l('التواصل', 'Communications'), $l('يصنّف الرسائل ويقترح الرد من قاعدة المعرفة.', 'Sorts messages and suggests replies from your knowledge base.'), $l('الشكاوى والأسئلة بلا إجابة مؤكدة', 'You handle complaints and questions without a confirmed answer')],
];
$faq = [
    [$l('هل التحليل مجاني؟', 'Is the analysis free?'), $l('نعم، بلا تسجيل ولا بطاقة، وبعدد محدود من التحليلات في اليوم. يظهر التقرير في متصفحك.', 'Yes, with no sign-up or card, and a limited number of analyses per day. The report appears in your browser.')],
    [$l('من أين تأتي بيانات المنافسات؟', 'Where does the tender data come from?'), $l('من منصة اعتماد ومن بوابات منافسات في دول عربية أخرى، وتُحدَّث يوميًا.', 'From Etimad and tender portals in other Arab countries, updated daily.')],
    [$l('هل ينفّذ الذكاء الاصطناعي شيئًا دون علمي؟', 'Does the AI act without my knowledge?'), $l('أنت تحدد ما يقرؤه المساعد وما ينفّذه، وما يحتاج إلى موافقة. كل إجراء مسجّل، ويمكنك إيقافه في أي وقت.', 'You decide what the assistant can read, what it can do and what needs approval. Every action is logged, and you can switch it off at any time.')],
    [$l('هل يخترع المساعد أسعارًا أو معلومات؟', 'Can the assistant make up prices or facts?'), $l('الردود مبنية على ملفات شركتك، مع قواعد تمنع اختراع الأسعار. وعندما لا يجد معلومة مؤكدة يحوّل المحادثة إلى موظف. راجع ردوده بانتظام كما تراجع أي أداة ذكاء اصطناعي.', 'Replies are based on your company files, with rules against inventing prices. When it can’t find a confirmed answer, it hands over to a person. Review its replies regularly, as you would with any AI tool.')],
    [$l('هل أحتاج إلى كل الأقسام؟', 'Do I need every section?'), $l('لا. فعّل ما تحتاجه، وتختفي باقي الأقسام من القائمة.', 'No. Turn on what you need, and the rest stays out of your menu.')],
    [$l('كيف تُحفظ بياناتي؟', 'How is my data kept?'), $l('لكل شركة مساحة منفصلة، ولكل موظف صلاحيات حسب دوره، ومفاتيح الربط محفوظة مشفّرة. ويمكنك تفعيل التحقق بخطوتين.', 'Each company has a separate workspace, each member has role-based permissions, and connection keys are stored encrypted. You can turn on two-step verification.')],
];
$nets = array_values(array_intersect(['facebook', 'instagram', 'linkedin', 'twitter', 'tiktok', 'youtube', 'pinterest', 'threads', 'bluesky', 'reddit', 'telegram', 'whatsapp', 'googlebusiness', 'snapchat', 'discord', 'slack'], array_keys(platform_icons())));
$D['ico'] = []; foreach (['instagram', 'facebook', 'linkedin', 'twitter', 'tiktok', 'whatsapp'] as $k) $D['ico'][$k === 'whatsapp' ? 'w' : $k] = platform_icon($k, 'hn-pi');
$title = $l('نظام تشغيل نمو الأعمال بالذكاء الاصطناعي', 'AI-Powered Business Growth OS'); $desc = $l('منصة موحدة لاكتشاف الفرص، وصناعة المحتوى، وإدارة التسويق، والتواصل مع العملاء، وتحويل الفرص إلى مبيعات.', 'One platform to find opportunities, create content, manage marketing, talk to customers and turn opportunities into sales.');
$logo = function (int $h) use ($siteName) { return ($b = brand_logo($h)) !== '' ? $b : '<b>' . e($siteName) . '</b>'; };
$form = function (string $id) use ($l, $ar, $ic) { ?>
  <form <?= $id === 'a' ? 'id="start" ' : '' ?>class="hn-form" method="post" action="<?= e(url('grow')) ?>" enctype="multipart/form-data"><?= csrf_field() ?>
    <div class="hn-url"><label for="hu-<?= $id ?>"><?= e($l('رابط موقع شركتك', 'Your company website')) ?></label><input id="hu-<?= $id ?>" name="u" required maxlength="300" dir="ltr" inputmode="url" autocomplete="url" placeholder="yourcompany.com"><button><?= e($l('حلّل شركتي مجانًا', 'Analyze my company free')) ?></button></div>
    <?php if ($id === 'a'): ?><div class="hm-look" id="look" hidden><button type="button" id="lookB" data-busy="<?= e($l('نقرأ ألوان موقعك…', 'Reading your site colors…')) ?>" data-err="<?= e($l('تعذرت قراءة الموقع الآن.', 'We could not read the site right now.')) ?>" data-on="<?= e($l('هذه الصفحة بألوان %s', 'This page now wears the colors of %s')) ?>"><?= $ic('M12 3a9 9 0 100 18c1.5 0 2-1 1.5-2.2-.6-1.4.3-2.8 1.8-2.8H17a4 4 0 004-4c0-5-4-9-9-9zM7.5 11h.01M11 7h.01M16 9h.01') ?><span><?= e($l('شاهد الصفحة بألوان شركتك', 'See this page in your colors')) ?></span></button><button type="button" id="lookX" hidden><?= e($l('العودة إلى ألوان ungiz', 'Back to ungiz colors')) ?></button><p id="lookS" role="status"></p></div>
    <details class="hn-more"><summary><?= e($l('السوق واللغة وملف الشركة', 'Market, language and company file')) ?></summary><div>
      <div><span class="hn-lb"><?= e(t('السوق المستهدف')) ?></span><?= grow_country_picker('SA', 'light') ?></div>
      <div><label class="hn-lb" for="hl"><?= e(t('لغة التقرير')) ?></label><select id="hl" name="l"><?php foreach (grow_langs() as $k => $v): ?><option value="<?= e($k) ?>"<?= $k === ($ar ? 'ar' : 'en') ? ' selected' : '' ?>><?= e($v[0]) ?></option><?php endforeach; ?></select></div>
      <div><label class="hn-lb" for="hf"><?= e($l('ملف الشركة (اختياري)', 'Company file (optional)')) ?></label><input id="hf" type="file" name="f" accept=".pdf,.docx,.pptx,.txt" data-msg="<?= e(t('حجم الملف أكبر من 15 ميجابايت.')) ?>"></div>
    </div></details><?php else: ?><input type="hidden" name="l" value="<?= $ar ? 'ar' : 'en' ?>"><input type="hidden" name="c" value="SA"><?php endif; ?>
  </form><?php };
$hb = site_base(); $v = function (string $f) { return $f . '?v=' . asset_v($f); };
?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head($siteName . ' · ' . $title, 'assets/home-base.css'); ?>
<meta name="description" content="<?= e($desc) ?>">
<?php if ($hb): ?><link rel="canonical" href="<?= e($hb . '/') ?>"><meta property="og:url" content="<?= e($hb . '/') ?>"><meta property="og:image" content="<?= e($hb . '/assets/icon-512.png') ?>"><?php endif; ?>
<meta property="og:type" content="website"><meta property="og:title" content="<?= e($siteName . ' · ' . $title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<script<?= csp_nz() ?>>document.documentElement.classList.add('js');</script>
<link rel="stylesheet" href="<?= e($v('assets/home-new.css')) ?>"><link rel="stylesheet" href="<?= e($v('assets/home-3d.css')) ?>"><link rel="stylesheet" href="<?= e($v('assets/home-motion.css')) ?>"><link rel="stylesheet" href="<?= e($v('assets/home-scenes.css')) ?>"><link rel="stylesheet" href="<?= e($v('assets/motion.css')) ?>"><link rel="stylesheet" href="<?= e($v('assets/home-mobile.css')) ?>">
<?= grow_picker_css() ?>
<noscript><style>#studio,#sales,#inbox,#assistant,#journey{display:none}</style></noscript>
</head>
<body class="hn">
<a class="hn-skip" href="#main"><?= e(t('تخطَّ إلى المحتوى')) ?></a>
<header class="hn-head"><div class="hn-w">
  <a class="lgw" href="<?= e(url('home')) ?>"><span class="hn-logo"><?= $logo(36) ?></span><span class="pwb" dir="ltr">by <b>Navid</b></span></a>
  <nav aria-label="<?= e(t('أقسام الصفحة')) ?>">
    <details class="hn-menu"><summary><span class="hn-dk"><?= e($l('المنتج', 'Product')) ?></span><span class="hn-mn"><?= e($l('القائمة', 'Menu')) ?></span><?= $ic('M6 9l6 6 6-6') ?></summary><div class="hn-mega"><?php foreach ($pil as $k => $n): ?><a href="#services" data-go="<?= $k ?>"><?= $ic($P[$k]) ?><span><b><?= e($n) ?></b><small><?= e(implode($ar ? '، ' : ', ', array_slice(array_column(array_filter($svc, function ($s) use ($k) { return $s[0] === $k; }), 1), 0, 3))) ?></small></span></a><?php endforeach; ?><div class="hn-ml"><?php foreach (['market' => $l('السوق', 'Market'), 'studio' => $l('المحتوى', 'Content'), 'sales' => $l('المبيعات', 'Sales'), 'assistant' => $l('المساعد', 'Assistant'), 'faq' => t('الأسئلة')] as $k => $n): ?><a href="#<?= $k ?>"><?= e($n) ?></a><?php endforeach; if ($canReg): ?><a class="hn-rg2" href="<?= e(url('register')) ?>"><?= e($l('إنشاء حساب', 'Sign up')) ?></a><?php endif; ?></div><div class="hn-mp"><?= pref_switch() ?></div></div></details>
    <a href="#market"><?= e($l('السوق', 'Market')) ?></a><a href="#studio"><?= e($l('المحتوى', 'Content')) ?></a><a href="#sales"><?= e($l('المبيعات', 'Sales')) ?></a><a href="#assistant"><?= e($l('المساعد', 'Assistant')) ?></a><a href="#faq"><?= e(t('الأسئلة')) ?></a>
  </nav>
  <div class="hn-act"><div class="hn-pref"><?= pref_switch() ?></div><a class="hn-in" href="<?= e(url('login')) ?>"><?= e(t('دخول')) ?></a><?php if ($canReg): ?><a class="hn-b" href="<?= e(url('register')) ?>"><?= e($l('إنشاء حساب', 'Sign up')) ?></a><?php endif; ?></div>
</div></header>
<main id="main">

<section class="hn-hero hn-w">
  <h1><?= $ar ? 'نظام تشغيل نمو الأعمال <span>بالذكاء الاصطناعي</span>' : 'The AI-powered <span>Business Growth OS</span>' ?></h1>
  <p class="hn-rot"><?php foreach ([$l('فرص أكثر', 'More opportunities'), $l('عملاء أكثر', 'More customers'), $l('مبيعات أكثر', 'More sales')] as $i => $w): ?><span<?= $i ? ' hidden' : '' ?>><?= e($w) ?></span><?php endforeach; ?></p>
  <p><?= e($desc) ?></p>
  <?php if ($growOn): $form('a'); ?><p class="hn-note"><?= e($l('بلا تسجيل. تقرير بمنافسات في مجالك، وشركات قد تشتري منك، وفحص لموقعك.', 'No sign-up. A report with tenders in your field, companies that may buy from you, and a check of your site.')) ?></p><?php else: ?><a class="hn-b hn-big" href="<?= e($reg) ?>"><?= e($canReg ? t('إنشاء حساب') : t('تسجيل الدخول')) ?></a><?php endif; ?>
</section>

<section class="hn-w hn-demo" id="journey" aria-labelledby="h-j">
  <div class="hn-dh"><h2 id="h-j"><?= e($l('جرّبه: فرصة واحدة من الاكتشاف إلى البيع', 'Try it: one opportunity, from discovery to sale')) ?></h2>
    <div class="hn-seg" role="group" aria-label="<?= e($l('نشاط الشركة', 'Business type')) ?>" id="jInd"><?php foreach ($ind as $i => $x): ?><button type="button" aria-pressed="<?= $i ? 'false' : 'true' ?>" data-i="<?= $i ?>"><?= e($x['n']) ?></button><?php endforeach; ?></div><button type="button" class="hm-play" id="jPlay" hidden data-play="<?= e($l('شاهد المثال يعمل', 'Watch it run')) ?>" data-stop="<?= e($l('إيقاف العرض', 'Stop')) ?>"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4l13 8-13 8z"/></svg><span></span></button></div>
  <div class="hn-climb" role="tablist" aria-label="<?= e($l('مراحل الفرصة', 'Opportunity stages')) ?>" id="jTabs"><?php foreach ($steps as $i => $s): ?><button type="button" role="tab" id="jt<?= $i ?>" aria-controls="jPane" aria-selected="<?= $i ? 'false' : 'true' ?>" tabindex="<?= $i ? -1 : 0 ?>" style="--n:<?= $i ?>"><?= $ic($P[$s[0]]) ?><span><?= e($s[1]) ?></span></button><?php endforeach; ?></div>
  <div class="hn-win"><div class="hn-main" id="jPane" role="tabpanel" aria-labelledby="jt0"></div><aside><h3><?= e($l('سجل الفرصة', 'Opportunity record')) ?></h3><ol id="jLog"></ol><p class="hn-ex"><?= e($l('مثال توضيحي ببيانات غير حقيقية', 'Illustrative example, not real data')) ?></p></aside></div>
  <p class="sr-only" aria-live="polite" id="say"></p>
</section>

<section class="hn-nets"><div class="hn-w"><h2><?= e($l('انشر وتواصل على منصاتك', 'Publish and reply on your platforms')) ?></h2>
  <div class="hm-hub"><?php foreach (array_chunk($nets, max(1, (int)ceil(count($nets) / 2))) as $g => $half): if ($g === 1): ?><div class="hm-mid" aria-hidden="true"><?= $logo(34) ?></div><?php endif; ?><ul><?php foreach ($half as $n): ?><li class="hn-n-<?= e($n) ?>" title="<?= e($pn = platform_label($n)) ?>"><?= platform_icon($n, 'hn-ni') ?><span class="sr-only"><?= e($pn) ?></span></li><?php endforeach; ?></ul><?php endforeach; ?></div></div></section>

<section class="hm-story" id="story"><div class="hn-w">
  <h2><?= e($l('كيف تصبح الفرصة صفقة', 'How an opportunity becomes a deal')) ?></h2><p class="hn-lead"><?= e($l('سجل واحد يرافق الفرصة من أول ظهورها حتى إغلاقها.', 'One record follows the opportunity from the day it appears until it closes.')) ?></p>
  <div class="hm-dots" aria-hidden="true"><?php $sto = [
    [$l('فرصة', 'Opportunity'), $l('منافسة جديدة تطابق نشاطك ظهرت اليوم.', 'A new tender that fits your business appeared today.'), $l('تطابق 92%', '92% match')],
    [$l('عرض سعر', 'Quote'), $l('جهّزت العرض من أسعار مورّديك وأرسلته برابط.', 'You prepared the quote from supplier prices and sent it as a link.'), $l('84,000 ر.س', 'SAR 84,000')],
    [$l('رد العميل', 'Customer reply'), $l('فتح العميل العرض وسأل عن موعد التسليم، والرد المقترح جاهز.', 'The customer opened it and asked about delivery. A suggested reply is ready.'), $l('الرد خلال 6 دقائق', 'Answered in 6 minutes')],
    [$l('صفقة', 'Deal'), $l('وافق العميل، وسُجّل المصدر الذي جاء منه.', 'The customer accepted, and the source they came from is recorded.'), $l('تم البيع', 'Won')],
  ]; foreach ($sto as $x): ?><span><?= e($x[0]) ?></span><?php endforeach; ?></div>
  <ol><?php foreach ($sto as $x): ?><li class="hm-st"><b><?= e($x[0]) ?></b><p><?= e($x[1]) ?></p><span class="v"><?= e($x[2]) ?></span><p class="hn-ex"><?= e($l('مثال توضيحي ببيانات غير حقيقية', 'Illustrative example, not real data')) ?></p></li><?php endforeach; ?></ol>
</div></section>

<section class="hm-in" id="inside" aria-labelledby="h-in"><div class="hm-pin hn-w">
  <h2 id="h-in"><?= e($l('كل شركتك في شاشة واحدة', 'Your whole company on one screen')) ?></h2>
  <div class="hm-cam"><div class="hm-scr" aria-hidden="true"><div class="hm-bar"><i></i><i></i><i></i><b></b></div><div class="hm-ui">
    <nav><?php foreach (['find', 'make', 'grow', 'talk', 'sell', 'ai'] as $k): ?><span><?= $ic($P[$k]) ?><em><?= e($pil[$k]) ?></em></span><?php endforeach; ?></nav>
    <div class="hm-g">
      <div class="hm-c" data-f="0"><small><?= e($l('فرصة اليوم', 'Today’s opportunity')) ?></small><b data-t><?= e($ind[0]['t']) ?></b><span class="hn-tg"><?= $ic($P['sell']) ?><?= e($l('تناسب نشاطك', 'Fits your business')) ?></span></div>
      <div class="hm-c" data-f="1"><small><?= e($l('ينتظر ردك', 'Waiting for your reply')) ?></small><p class="hn-bb" data-q><?= e($ind[0]['q']) ?></p><p class="hn-bb me" data-r><?= e($ind[0]['r']) ?></p></div>
      <div class="hm-c w" data-f="2"><small><?= e($l('المبيعات حسب المصدر', 'Sales by source')) ?></small><div class="hm-br"><?php foreach ([[$l('واتساب', 'WhatsApp'), 88], [$l('منافسة', 'Tender'), 70], [$l('إعلان', 'Ad'), 52], [$l('الموقع', 'Website'), 34]] as $x): ?><span><em><?= e($x[0]) ?></em><i style="--p:<?= $x[1] ?>%"></i></span><?php endforeach; ?></div></div>
    </div></div></div></div>
  <ol class="hm-cap"><?php foreach ([[$l('تبدأ يومك بالفرصة الأنسب', 'Start with the best opportunity'), $l('المنافسات والشركات مرتبة حسب مطابقتها لنشاطك.', 'Tenders and companies ranked by how well they fit.')], [$l('ترد من المكان نفسه', 'Reply from the same place'), $l('الرسالة والرد المقترح وسجل العميل معًا.', 'The message, a suggested reply and the customer record together.')], [$l('وترى ما الذي جلب البيع', 'See what brought the sale'), $l('كل صفقة مرتبطة بمصدرها.', 'Every deal is tied to its source.')]] as $x): ?><li><b><?= e($x[0]) ?></b><span><?= e($x[1]) ?></span></li><?php endforeach; ?></ol>
  <p class="hn-ex"><?= e($l('مثال توضيحي ببيانات غير حقيقية', 'Illustrative example, not real data')) ?></p>
</div></section>

<section class="hn-soft" id="compare"><div class="hn-w hn-sec">
  <h2><?= e($l('العميل نفسه، قبل ungiz وبعده', 'The same customer, before and after ungiz')) ?></h2><p class="hn-lead"><?= e($l('اسحب الخط لترى الفرق.', 'Drag the line to see the difference.')) ?></p>
  <div class="hm-ba" id="ba"><div class="hm-bf"><h3><?= e($l('قبل', 'Before')) ?></h3><ul><?php foreach ([['WhatsApp', $l('أحمد: وين وصل العرض؟', 'Ahmed: any news on the quote?')], ['Excel', $l('أسعار_نهائي_معدل_7.xlsx', 'prices_final_edited_7.xlsx')], [$l('البريد', 'Email'), $l('رد: رد: رد: عرض السعر', 'Re: Re: Re: Quote')], [$l('ورقة', 'Sticky note'), $l('اتصل بأحمد؟ أو سعد؟', 'Call Ahmed? Or Saad?')], [$l('مجموعة الفريق', 'Team chat'), $l('مين متابع أحمد؟', 'Who is following up with Ahmed?')]] as $x): ?><li><small><?= e($x[0]) ?></small><?= e($x[1]) ?></li><?php endforeach; ?></ul></div>
    <div class="hm-af"><h3><?= e($l('بعد', 'After')) ?></h3><div class="hm-rec"><b><?= e($l('أحمد', 'Ahmed')) ?></b><span class="hn-tg"><?= e($l('عرض سعر', 'Quoted')) ?></span><dl><?php foreach ([[$l('المسؤول', 'Owner'), $l('سارة', 'Sara')], [$l('آخر ما حدث', 'Latest'), $l('فتح العرض صباح اليوم', 'Opened the quote this morning')], [$l('الخطوة التالية', 'Next step'), $l('اتصال اليوم 2 ظهرًا', 'Call today at 2 PM')], [$l('كل الرسائل', 'All messages'), $l('واتساب والبريد في السجل نفسه', 'WhatsApp and email in one record')]] as $x): ?><dt><?= e($x[0]) ?></dt><dd><?= e($x[1]) ?></dd><?php endforeach; ?></dl></div></div>
    <input type="range" min="0" max="100" value="50" aria-label="<?= e($l('مقدار ما يظهر من «بعد»', 'How much of “after” is shown')) ?>"><i class="hm-hd" aria-hidden="true"><?= $ic('M9 6l-6 6 6 6M15 6l6 6-6 6') ?></i></div>
  <p class="hn-ex"><?= e($l('مثال توضيحي ببيانات غير حقيقية', 'Illustrative example, not real data')) ?></p>
</div></section>

<section class="hn-w hn-sec hn-two" id="market">
  <div><h2><?= e($l('اعرف أين ينفق السوق قبل أن تتحرك', 'See where the market is spending before you move')) ?></h2>
    <p><?= e($l('منافسات مفتوحة وعقود مرساة ومؤشرات إنفاق ومتابعة للمنافسين، مرتبطة بنشاط شركتك.', 'Open tenders, awarded contracts, spending indicators and competitor tracking, tied to what your company does.')) ?></p>
    <?php if ($amN > 0): ?><p class="hn-num"><b><?= e(number_format($amN)) ?></b><span><?= e($l('منافسة مفتوحة الآن في', 'open tenders now, in')) ?> <?= count($amCo) ?> <?= e($l(count($amCo) > 2 && count($amCo) < 11 ? 'دول' : 'دولة', count($amCo) === 1 ? 'country' : 'countries')) ?></span></p>
    <ul class="hn-co"><?php $mx = max($amCo); foreach (array_slice($amCo, 0, 6, true) as $c => $n): ?><li><span><?= e(function_exists('tnd_country_name') ? tnd_country_name($c, false) : $c) ?></span><i style="--p:<?= max(2, (int)round($n / $mx * 100)) ?>%"></i><b><?= e(number_format($n)) ?></b></li><?php endforeach; ?></ul><?php endif; ?>
    <a class="hn-ln" href="<?= e($start) ?>"><?= e($l('اعرف المنافسات في مجالك', 'Find tenders in your field')) ?></a></div>
  <div id="hero-map" class="amap-box"><canvas id="amap" data-arab-map-data="assets/arab-map-data.js?v=<?= asset_v('assets/arab-map-data.js') ?>" data-arab-map="assets/arab-map.js?v=<?= asset_v('assets/arab-map.js') ?>" data-hint="<?= e(t('اسحب لتدوير الخريطة. كلما ارتفع العمود زادت المنافسات المفتوحة.')) ?>" data-none="<?= e(t('لا توجد منافسات مفتوحة الآن')) ?>" title="<?= e(t('مرّر على أي دولة لتعرف عدد منافساتها المفتوحة')) ?>" aria-label="<?= e(t('خريطة المنافسات المفتوحة في الدول العربية')) ?>" role="img" data-co="<?= e(json_encode($amCo)) ?>" data-feed="<?= e(json_encode($amFeed, JSON_UNESCAPED_UNICODE)) ?>" data-u="<?= e(t('منافسة مفتوحة')) ?>" data-new="<?= e(t('جديد')) ?>" data-names="<?= e(json_encode(array_combine($amCodes = ['SA','AE','KW','QA','BH','OM','YE','IQ','SY','JO','LB','PS','EG','SD','LY','TN','DZ','MA','MR','SO','DJ','KM'], array_map(fn($c) => function_exists('tnd_country_name') ? tnd_country_name($c, false) : $c, $amCodes)), JSON_UNESCAPED_UNICODE)) ?>" data-sect="<?= e(json_encode([t('تقنية'), t('إنشاءات'), t('طاقة'), t('صحة'), t('تجارة'), t('زراعة'), t('خدمات')], JSON_UNESCAPED_UNICODE)) ?>" data-dir="<?= lang() === 'ar' ? 'rtl' : 'ltr' ?>"></canvas></div>
</section>

<section class="hn-soft" id="studio"><div class="hn-w hn-sec">
  <h2><?= e($l('فكرة واحدة، ونص يناسب كل منصة', 'One idea, with the right text for each platform')) ?></h2><p class="hn-lead"><?= e($l('غيّر اللهجة والمنصة، ثم اختر يوم النشر.', 'Change the voice and platform, then pick a day to publish.')) ?></p><?php $pick(); ?>
  <div class="hn-stu"><div>
      <h3><?= e($l('اللغة واللهجة', 'Language and dialect')) ?></h3><div class="hn-seg" id="sV" role="group" aria-label="<?= e($l('اللغة واللهجة', 'Language and dialect')) ?>"><?php foreach ([$l('فصحى', 'Standard Arabic'), $l('سعودي', 'Saudi'), $l('مصري', 'Egyptian'), 'English'] as $i => $n): ?><button type="button" data-i="<?= $i ?>" aria-pressed="<?= $i === ($ar ? 0 : 3) ? 'true' : 'false' ?>"><?= e($n) ?></button><?php endforeach; ?></div>
      <h3><?= e($l('المنصة', 'Platform')) ?></h3><div class="hn-seg" id="sP" role="group" aria-label="<?= e($l('المنصة', 'Platform')) ?>"><?php foreach (['linkedin' => 'LinkedIn', 'twitter' => 'X', 'instagram' => 'Instagram', 'tiktok' => 'TikTok'] as $k => $n): ?><button type="button" data-p="<?= $k ?>" aria-pressed="<?= $k === 'linkedin' ? 'true' : 'false' ?>"><?= $D['ico'][$k] ?><?= $n ?></button><?php endforeach; ?></div>
      <h3><?= e($l('يوم النشر', 'Publishing day')) ?></h3><div class="hn-week" id="sD" role="group" aria-label="<?= e($l('يوم النشر', 'Publishing day')) ?>"><?php foreach ($ar ? ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'] : ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $i => $n): ?><button type="button" aria-pressed="false" data-n="<?= e($n) ?>"><?= e($ar ? $n : substr($n, 0, 3)) ?><i></i></button><?php endforeach; ?></div><p class="hn-st" id="sS"></p>
    </div><div class="hn-ph" id="sO"></div></div>
  <p class="hn-ex"><?= e($l('مثال توضيحي ببيانات غير حقيقية', 'Illustrative example, not real data')) ?></p>
</div></section>

<section class="hn-w hn-sec" id="sales">
  <h2><?= e($l('اعرف أي تسويق يأتي بصفقات', 'See which marketing brings in deals')) ?></h2><p class="hn-lead"><?= e($l('اسحب العميل إلى مرحلته التالية أو اضغط السهم، وشاهد من أين تأتي المبيعات.', 'Drag a lead to its next stage or press the arrow, and see where sales come from.')) ?></p><?php $pick(); ?>
  <div class="hn-pipe" id="pB"></div><div class="hn-src" id="pS" aria-live="polite"></div>
  <p class="hn-ex"><?= e($l('مثال توضيحي ببيانات غير حقيقية', 'Illustrative example, not real data')) ?></p>
</section>

<section class="hn-soft" id="inbox"><div class="hn-w hn-sec">
  <h2><?= e($l('رد من ملفات شركتك، لا من التخمين', 'Replies from your company files, not guesses')) ?></h2><p class="hn-lead"><?= e($l('اختر رسالة لترى كيف تُصنَّف، وما الرد المقترح، ومصدره.', 'Pick a message to see how it is sorted, the suggested reply and where it came from.')) ?></p><?php $pick(); ?>
  <div class="hn-inb"><div id="iL" role="group" aria-label="<?= e($l('الرسائل', 'Messages')) ?>"><?php foreach ($D['inb'] as $i => $m): ?><button type="button" data-i="<?= $i ?>" aria-pressed="<?= $i ? 'false' : 'true' ?>"><?= $D['ico'][$m[0]] ?><span><b><?= e($m[1]) ?></b><small><?= e($m[2]) ?></small></span></button><?php endforeach; ?></div><div id="iO" aria-live="polite"></div></div>
  <p class="hn-ex"><?= e($l('مثال توضيحي ببيانات غير حقيقية', 'Illustrative example, not real data')) ?></p>
</div></section>

<section class="hn-dark" id="assistant"><div class="hn-w hn-sec hn-two">
  <div><h2><?= e($l('شغّل شركتك من Claude أو ChatGPT', 'Run your company from Claude or ChatGPT')) ?></h2>
    <p><?= e($l('اربط مساعدك مرة واحدة، فيقرأ منافساتك وعملاءك ومحتواك، وينفّذ ما تسمح به. جرّب سؤالًا:', 'Connect your assistant once. It reads your tenders, customers and content, and does what you allow. Try a question:')) ?></p>
    <div class="hn-asks" id="aQ" role="group" aria-label="<?= e($l('أسئلة للتجربة', 'Questions to try')) ?>"><?php foreach ($D['ask'] as $i => $a): ?><button type="button" data-i="<?= $i ?>" aria-pressed="<?= $i ? 'false' : 'true' ?>"><?= e($a[0]) ?></button><?php endforeach; ?></div></div>
  <div><div class="hn-chat" id="aO" aria-live="polite"></div><p class="hn-ex"><?= e($l('مثال توضيحي ببيانات غير حقيقية', 'Illustrative example, not real data')) ?></p></div>
</div></section>

<section class="hn-w hn-sec" id="agents">
  <h2><?= e($l('ثمانية وكلاء يجهّزون العمل، والقرار لك', 'Eight agents prepare the work. You decide')) ?></h2>
  <div class="hn-ag"><?php foreach ($ag as $i => $a): ?><details name="ag"<?= $i === 0 ? ' open' : '' ?>><summary><?= e($a[0]) ?><?= $ic('M6 9l6 6 6-6') ?></summary><p><?= e($a[1]) ?></p><p><b><?= e($l('يبقى لك:', 'Stays with you:')) ?></b> <?= e($a[2]) ?></p></details><?php endforeach; ?></div>
</section>

<section class="hn-soft" id="services"><div class="hn-w hn-sec">
  <h2><?= e($l('كل خدمات المنصة', 'Everything in the platform')) ?></h2>
  <ul class="hm-stack"><?php $n = 0; foreach ($pil as $k => $x): $mine = array_column(array_filter($svc, function ($s) use ($k) { return $s[0] === $k; }), 1); ?><li style="--i:<?= $n++ ?>"><span class="ic"><?= $ic($P[$k]) ?></span><div><h3><?= e($x) ?></h3><p><?= e(implode($ar ? '، ' : ', ', array_slice($mine, 0, 5))) ?></p></div><a class="hn-b" href="#svcList" data-go="<?= $k ?>" aria-label="<?= e($l('خدمات', 'Services in') . ' ' . $x) ?>"><?= e($l('اعرض الخدمات', 'See services')) ?></a></li><?php endforeach; ?></ul>
  <div class="hn-find" id="svcList"><label class="sr-only" for="fQ"><?= e($l('ابحث في الخدمات', 'Search services')) ?></label><input id="fQ" type="search" placeholder="<?= e($l('ابحث: واتساب، عروض أسعار، تقارير', 'Search: WhatsApp, quotes, reports')) ?>"><div class="hn-seg" id="fC" role="group" aria-label="<?= e($l('الأقسام', 'Categories')) ?>"><button type="button" data-c="" aria-pressed="true"><?= e(t('الكل')) ?></button><?php foreach ($pil as $k => $n): ?><button type="button" data-c="<?= $k ?>" aria-pressed="false"><?= e($n) ?></button><?php endforeach; ?></div></div>
  <ul class="hn-svc" id="fL"><?php foreach ($svc as $s): ?><li data-c="<?= $s[0] ?>"><?= $ic($P[$s[0]]) ?><div><h3><?= e($s[1]) ?></h3><p><?= e($s[2]) ?></p></div></li><?php endforeach; ?></ul>
  <button type="button" class="hn-all" id="fA" hidden data-t="<?= e($l('اعرض الخدمات كلها (%s)', 'Show all services (%s)')) ?>"></button>
  <p class="hn-no" id="fN" hidden><?= e($l('لا توجد خدمة بهذا الاسم. جرّب كلمة أخرى أو اختر «الكل».', 'No service matches. Try another word or choose “All”.')) ?></p>
</div></section>

<section class="hn-w hn-sec hn-qa" id="faq"><h2><?= e(t('الأسئلة الشائعة')) ?></h2><div><?php foreach ($faq as $f): ?><details><summary><?= e($f[0]) ?><?= $ic('M6 9l6 6 6-6') ?></summary><p><?= e($f[1]) ?></p></details><?php endforeach; ?></div></section>

<section class="hn-end"><div class="hn-w"><h2><?= e($l('ابدأ بموقع شركتك', 'Start with your company website')) ?></h2><p><?= e($l('اكتب الرابط، واعرف أول الفرص المناسبة لك.', 'Enter the link and see the first opportunities that fit you.')) ?></p><?php if ($growOn) $form('b'); if ($canReg): ?><a href="<?= e(url('register')) ?>"><?= e($l('أو أنشئ حسابك مباشرة', 'Or create your account now')) ?></a><?php endif; ?></div></section>
</main>
<?php if ($growOn || $canReg): ?><div class="hn-cta off" id="cta"><a class="hn-b" href="<?= e($growOn ? '#main' : url('register')) ?>"><?= e($growOn ? $l('حلّل موقع شركتي مجانًا', 'Analyze my website free') : $l('إنشاء حساب', 'Sign up')) ?></a></div><?php endif; ?>
<footer class="hn-foot"><div class="hn-w"><div class="hn-fg">
  <div><a class="hn-logo" href="<?= e(url('home')) ?>"><?= $logo(34) ?></a><p><?= e($title) ?></p></div>
  <div><h3><?= e(t('المنصة')) ?></h3><a href="#market"><?= e($l('السوق والمنافسات', 'Market and tenders')) ?></a><a href="#studio"><?= e($l('المحتوى والنشر', 'Content and publishing')) ?></a><a href="#sales"><?= e($l('المبيعات', 'Sales')) ?></a><a href="#services"><?= e($l('كل الخدمات', 'All services')) ?></a></div>
  <div><h3><?= e($l('الذكاء الاصطناعي', 'AI')) ?></h3><a href="#assistant">Claude · ChatGPT</a><a href="#agents"><?= e($l('الوكلاء', 'Agents')) ?></a><a href="#inbox"><?= e($l('الردود الذكية', 'Smart replies')) ?></a></div>
  <div><h3><?= e(t('الحساب')) ?></h3><a href="<?= e(url('login')) ?>"><?= e(t('دخول')) ?></a><?php if ($canReg): ?><a href="<?= e(url('register')) ?>"><?= e($l('إنشاء حساب', 'Sign up')) ?></a><?php endif; ?><a href="<?= e(url('forgot')) ?>"><?= e(t('نسيت كلمة المرور؟')) ?></a></div>
</div><div class="hn-fe"><span>© <?= date('Y') ?> <?= e($siteName) ?></span><a class="pwf" href="https://navid.sa" target="_blank" rel="noopener" dir="ltr" aria-label="Powered by Navid"><span>Powered by</span><img class="pw-l" src="<?= e(base_url()) ?>/assets/navid-d.png" width="55" height="26" alt="" loading="lazy"><img class="pw-d" src="<?= e(base_url()) ?>/assets/navid-w.png" width="55" height="26" alt="" loading="lazy"></a></div></div></footer>
<script type="application/json" id="hd"><?= json_encode($D, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php foreach (['assets/home-new.js', 'assets/home-3d-scene.js', 'assets/home-3d.js', 'assets/home-scenes.js', 'assets/home-motion.js', 'assets/motion.js', 'assets/app.js'] as $f): ?><script src="<?= e($v($f)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
