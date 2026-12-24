<?php
/* الصفحة الرئيسية العامة (لاندنج): عربي/إنجليزي، فاتح/داكن */
if (current_user()) redirect(url('dashboard'));
$siteName = setting('site_name', t('لوحة النشر'));
$canReg = setting('allow_signup', '1') === '1';
$ic = function (string $d, string $c = 'w-6 h-6') { return '<svg class="' . $c . '" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="' . $d . '"/></svg>'; };
$groups = [
    ['M3 21h18M5 21V10m14 11V10M9 21v-6h6v6M2 10l10-6 10 6z', t('السوق والفرص'), [
        ['M3 21h18M5 21V10m14 11V10M9 21v-6h6v6M2 10l10-6 10 6z', t('منافسات 22 دولة عربية'), t('اعتماد وأكثر من 70 مصدرًا رسميًا ودوليًا كل يوم، مطابقة مع نشاطك، ووصف كل منافسة وموعدها قبل أن يفوت.')],
        ['M8 21h8M12 17v4M7 4h10v5a5 5 0 01-10 0zM7 6H4a3 3 0 003 4M17 6h3a3 3 0 01-3 4', t('المنافسات المرساة'), t('من كسب وبكم ومن تقدّم، ثم بيانات التواصل مع الفائز وعرض سعر من خدماتك المطابقة.')],
        ['M4 21V8l8-5 8 5v13M9 21v-6h6v6', t('الشركات المستهدفة'), t('شركات بالمجال والحجم والمدينة، وصنّاع القرار وأرقامهم، وإشارات الشراء: من يوظّف ومن حصل على تمويل الآن.')],
        ['M17 20h5v-2a4 4 0 00-5-3.87M9 20H4v-2a4 4 0 015-3.87m6-4a4 4 0 11-8 0 4 4 0 018 0z', t('إدارة العملاء'), t('مراحل ومتابعات ومهام وصفقات، وطابور مكالمات يومي، وبريفنج صباحي بمن تكلّم اليوم ولماذا.')],
        ['M4 4h16v6H4zM4 14h7v6H4zM15 14h5v6h-5z', t('مصادر العملاء'), t('نماذج وصفحات هبوط وروابط واتساب متتبَّعة وحجز مواعيد وبرنامج إحالة، وكلها تصب في العملاء.')],
        ['M15 12a3 3 0 11-6 0 3 3 0 016 0zM2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z', t('مراقبة المنافسين'), t('أسعارهم وإعلاناتهم ومواقعهم وتقييماتهم وحساباتهم، مع تنبيه عند كل تغيير مهم.')],
    ]],
    ['M12 3l2.1 5.4L19.5 10l-5.4 2.1L12 17.5l-2.1-5.4L4.5 10l5.4-1.6z', t('إنشاء المحتوى'), [
        ['M12 3l2.1 5.4L19.5 10l-5.4 2.1L12 17.5l-2.1-5.4L4.5 10l5.4-1.6z', t('الكتابة بالذكاء الاصطناعي'), t('منشورات وإعلانات وردود بلغة شركتك ومن ملفها، دون مبالغات أو معلومات مختلقة.')],
        ['M4 5h16v14H4zM4 15l4-4 4 4 3-3 5 5M15 9h.01', t('الصور والفيديو'), t('توليد صور وفيديوهات قصيرة لمنشوراتك وإعلاناتك من وصف بسيط.')],
        ['M12 3l2.5 5 5.5.8-4 3.9.9 5.5L12 15.6 7.1 18.2l.9-5.5-4-3.9 5.5-.8z', t('المصمم'), t('قوالب جاهزة بهوية شركتك لكل المقاسات، تعدّلها بالسحب وتنشرها مباشرة.')],
        ['M4 6h16M4 12h16M4 18h10', t('مكتبة الوسائط'), t('كل صورك وفيديوهاتك في مجلدات، مع بحث وروابط مشاركة وسلة محذوفات.')],
    ]],
    ['M4 12l16-8-6 16-2-6z', t('النشر والإعلانات'), [
        ['M4 5h16v14H4zM8 3v4M16 3v4M4 10h16', t('جدولة على كل المنصات'), t('فيسبوك وإنستجرام وتيك توك ولينكدإن وإكس ويوتيوب وجوجل بيزنس من شاشة واحدة، مع تقويم وطابور نشر.')],
        ['M9 12l2 2 4-4M4 5h16v14H4z', t('موافقات النشر'), t('الموظف يكتب والمدير يوافق قبل النشر، مع سجل لكل تعديل.')],
        ['M3 11l18-6-6 18-3-8z', t('الحملات الإعلانية'), t('أنشئ حملات ميتا وتابع نتائجها وميزانياتها، مع اقتراحات لتحسين الأداء.')],
        ['M17 20h5v-2a4 4 0 00-5-3.87M12 12a4 4 0 100-8 4 4 0 000 8zM3 20v-2a6 6 0 0112 0v2', t('الجماهير'), t('جماهير مخصصة ومشابهة من عملائك وزوار موقعك.')],
    ]],
    ['M21 12a8 8 0 01-11.6 7.1L3 21l1.9-6.4A8 8 0 1121 12z', t('التواصل مع العملاء'), [
        ['M21 12a8 8 0 01-11.6 7.1L3 21l1.9-6.4A8 8 0 1121 12z', t('صندوق رسائل موحّد'), t('رسائل كل الحسابات في مكان واحد، مع توزيع على الفريق وملاحظات داخلية وردود محفوظة.')],
        ['M7 8h10M7 12h6M5 20l2-4h12V4H5z', t('التعليقات'), t('رد على تعليقات كل منشوراتك، وصنّفها، وأخفِ المسيء منها بضغطة.')],
        ['M12 2a7 7 0 017 7c0 5-7 13-7 13S5 14 5 9a7 7 0 017-7z', t('الوكيل الذكي والردود التلقائية'), t('يرد على العملاء من ملف شركتك فقط، ويحوّل للموظف عند الحاجة.')],
        ['M3 21l1.6-5A9 9 0 1112 21a9 9 0 01-4.6-1.3z', t('واتساب للأعمال'), t('رسائل جماعية وقوالب معتمدة وتسلسلات متابعة تلقائية وجهات اتصال.')],
        ['M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a1 1 0 01-1 1A16 16 0 014 5a1 1 0 011-1z', t('الهاتف والرسائل النصية'), t('أرقام للشركة ومكالمات تصل جوالك وتُسجّل في ملف العميل، ورسائل SMS.')],
        ['M12 2l3 7h7l-5.5 4 2 7L12 16l-6.5 4 2-7L2 9h7z', t('تقييمات جوجل'), t('رد على تقييمات فروعك في جوجل بيزنس وحدّث بياناتها وصورها.')],
    ]],
    ['M4 20V10M10 20V4M16 20v-6M22 20H2', t('النتائج'), [
        ['M4 20V10M10 20V4M16 20v-6M22 20H2', t('التحليلات'), t('أداء المنشورات والحسابات والإعلانات والرسائل في لوحة واحدة.')],
        ['M9 17v-6M13 17V7M17 17v-3M3 21h18', t('تقارير المبيعات'), t('مصادر العملاء ونسب التحويل وعائد الإعلانات وأداء كل موظف.')],
        ['M12 22a10 10 0 110-20 10 10 0 010 20zM12 6v6l4 2', t('الأهداف'), t('أهداف شهرية للفريق ومتابعة التقدم يومًا بيوم.')],
        ['M4 4h16v16H4zM8 9h8M8 13h5', t('تقارير جاهزة'), t('تقارير دورية تُرسل للمديرين بالبريد، قابلة للطباعة.')],
    ]],
    ['M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z', t('الأساس'), [
        ['M4 19.5A2.5 2.5 0 016.5 17H20V3H6.5A2.5 2.5 0 004 5.5zM4 19.5A2.5 2.5 0 006.5 22H20v-5', t('قاعدة المعرفة'), t('نقرأ موقعك كله (حتى 10,000 صفحة) وملفاتك مهما كبر حجمها، والنص المكتوب على الصور، دون ذكاء اصطناعي.')],
        ['M17 20h5v-2a4 4 0 00-5-3.87M9 20H4v-2a4 4 0 015-3.87m6-4a4 4 0 11-8 0 4 4 0 018 0z', t('الفريق والصلاحيات'), t('دعوة الموظفين وأدوار بصلاحيات دقيقة لكل صفحة، وسجل نشاط كامل.')],
        ['M4 7h16v13H4zM9 7V4h6v3', t('عدة شركات'), t('أدر أكثر من شركة أو عميل من حساب واحد، ولكل منها بياناتها المنفصلة.')],
        ['M12 2l2.4 7.4H22l-6.2 4.5 2.4 7.4L12 16.8 5.8 21.3l2.4-7.4L2 9.4h7.6z', t('Claude وChatGPT داخل شركتك'), t('اسأل مساعدك المفضّل عن منافساتك وعملائك ومحتواك، ودعه ينفّذ، بصلاحيات تحددها أنت.')],
        ['M10 13a5 5 0 007 0l3-3a5 5 0 00-7-7l-1 1M14 11a5 5 0 00-7 0l-3 3a5 5 0 007 7l1-1', t('التكاملات'), t('Apollo وApify وZernio ومزوّدو الذكاء الاصطناعي، مع حد استهلاك شهري تضعه أنت.')],
    ]],
];
$steps = [[t('اكتب رابط موقعك'), t('بدون تسجيل. نقرأ موقعك وملف شركتك لو رفعته.')], [t('خد تقريرك المجاني'), t('منافسات مفتوحة في مجالك، وشركات محتمل تشتري منك، وأصحاب القرار، وتموضع ومنشورات.')],
    [t('افتح حسابك واشتغل عليه'), t('التقرير بيتحفظ في حسابك: تابع المنافسات، وكلّم أصحاب القرار، وانشر من نفس المكان.')], [t('قِس اللي بيجيب فلوس'), t('أي منافسة كسبتها، وأي منشور جاب عملاء، وفين بتروح الميزانية.')]];
$faq = [[t('التحليل مجاني فعلًا؟'), t('أيوه. التقرير الأول مجاني بالكامل ومن غير تسجيل ولا بطاقة. بتسجّل بس لو عاوز تحفظه وتشتغل عليه.')],
    [t('من أين تأتي بيانات المنافسات؟'), t('من منصة اعتماد وأكثر من 70 مصدرًا رسميًا ودوليًا في 22 دولة عربية، وتُحدَّث يوميًا.')],
    [t('الشركات وأصحاب القرار حقيقيين؟'), t('أيوه، من قواعد بيانات شركات عالمية للسوق اللي تختاره. بنعرض الأسماء والمناصب، والتواصل المباشر من جوه حسابك.')],
    [t('هل أحتاج حسابًا في اعتماد؟'), t('لمتابعة المنافسات لا. التقديم نفسه وشراء الكراسة يتمان من حسابك في اعتماد.')],
    [t('هل يعمل مع Claude وChatGPT؟'), t('نعم. تربط مساعدك من حسابك، فيقرأ بيانات شركتك وينفّذ بالصلاحيات التي تحددها، ويمكنك إيقافه في أي لحظة.')],
    [t('هل أحتاج كل الخدمات؟'), t('لا. فعّل ما تحتاجه فقط، وتختفي باقي الأقسام من القائمة.')],
    [t('هل بياناتي آمنة؟'), t('كل شركة لها مساحة منفصلة، والصلاحيات لكل موظف حسب دوره، والمفاتيح محفوظة مشفّرة. ملفك المرفوع يُستخدم للتقرير فقط.')]];
$svcCount = array_sum(array_map(function ($g) { return count($g[2]); }, $groups));
$stats = [
    [count($groups), '', t('أقسام متكاملة')],
    [$svcCount, '+', t('خدمة في منصة واحدة')],
];
$replaces = [t('مساعد ذكاء اصطناعي منفصل'), t('أداة جدولة'), t('أداة تصميم'), t('نظام CRM'), t('صندوق رسائل'), t('أداة إعلانات'), t('مراقبة منافسين'), t('قراءة منافسات'), t('لوحة تحليلات'), t('واتساب API'), t('صفحات هبوط'), t('ردود تلقائية'), t('قاعدة معرفة')];
$rotate = [t('عملاء جُدد'), t('منافسات مطابقة'), t('محتوى ينشر نفسه'), t('ردود فورية'), t('نتائج تُقاس')];
// تدفّق المحادثة التفاعلية في الهيرو (5 أسئلة + نتيجة = 6 خطوات)
$heroFlow = [
    ['q' => t('أهلًا بك 👋 إيش نشاط شركتك؟'), 'a' => [t('مقاولات وتوريدات'), t('خدمات'), t('تجارة تجزئة'), t('أخرى')]],
    ['q' => t('كم حجم فريقك؟'), 'a' => [t('لوحدي'), t('٢-١٠'), t('١١-٥٠'), t('أكثر من ٥٠')]],
    ['q' => t('أكبر تحدٍّ عندك الآن؟'), 'a' => [t('إيجاد عملاء'), t('منافسات اعتماد'), t('المحتوى والنشر'), t('الرد على الرسائل')]],
    ['q' => t('على أي قنوات تتواصل مع عملائك؟'), 'a' => [t('واتساب'), t('إنستجرام'), t('مكالمات'), t('كلها')]],
    ['q' => t('تحب نبدأ معك من إيش؟'), 'a' => [t('الفرص والمبيعات'), t('المحتوى والنشر'), t('التواصل والردود'), t('كل شيء')]],
];
$heroDone = t('تمام! جهّزنا لك منصّتك على مقاس شركتك - ابدأ مجانًا وشوفها شغالة على نشاطك.');
// مواضع عُقد المخطط الدائري (بيضاوي حول المركز)
$cx = 300; $cy = 205; $rx = 212; $ry = 150; $diag = [];
foreach ($groups as $gi => $g) {
    $ang = deg2rad(-90 + 60 * $gi);
    $diag[] = [round($cx + $rx * cos($ang), 1), round($cy + $ry * sin($ang), 1), $g[0], $g[1]];
}
?><!doctype html>
<?= html_open() ?>
<head>
<?php page_head($siteName . ' · ' . t('الفرص والمبيعات والتسويق والتواصل في منصة واحدة')); ?>
<meta name="description" content="<?= e(t('منصة واحدة للمنافسات والعملاء والمحتوى والنشر والإعلانات والرسائل وواتساب والهاتف والتحليلات.')) ?>">
<style>
/* =========================================================
   محرّك البهجة والحركة - ~50 تقنية (hero داكن جريء + أقسام حيّة)
   يحترم prefers-reduced-motion بالكامل في آخر الملف
   ========================================================= */
:root{--b1:#078A4C;--b2:#0CD273;--b3:#0CD273;--navy:#071A10;--navy2:#0C301E}
html{scroll-behavior:smooth}
/* 1) شريط تقدّم التمرير أعلى الصفحة */
.lp-progress{position:fixed;inset-block-start:0;inset-inline-start:0;height:3px;width:0;z-index:60;background:linear-gradient(90deg,var(--b1),var(--b2),var(--b3));box-shadow:0 0 12px rgba(7,138,76,.6);transition:width .1s linear}
/* 2) الهيدر الزجاجي اللي بيصغّر عند النزول */
.lp-head{position:sticky;inset-block-start:0;z-index:50;transition:background .35s,box-shadow .35s,backdrop-filter .35s,border-color .35s}
.lp-head.shrunk{background:rgba(255,255,255,.82);backdrop-filter:blur(14px);box-shadow:0 8px 30px -18px rgba(8,21,16,.35);border-bottom:1px solid rgba(226,240,233,.9)}
.dark .lp-head.shrunk{background:rgba(10,30,20,.72);border-bottom-color:rgba(255,255,255,.08)}
/* فوق الهيرو الداكن (قبل التمرير): نصوص فاتحة */
.dark .lp-head:not(.shrunk){color:#fff}
.dark .lp-head:not(.shrunk) .hd-logo{color:#fff}
.dark .lp-head:not(.shrunk) nav a{color:rgba(226,240,233,.82)}
.dark .lp-head:not(.shrunk) nav a:hover{color:#fff}
.dark .lp-head:not(.shrunk) .btn-ghost{color:#fff;border-color:rgba(255,255,255,.25)}
.dark .lp-head:not(.shrunk) .btn-ghost:hover{background:rgba(255,255,255,.1)}
.lp-head:not(.shrunk){background:#F6FEFA}.dark .lp-head:not(.shrunk){background:#0A301D}
.lp-navlink{position:relative}
.lp-navlink::after{content:"";position:absolute;inset-inline-start:0;inset-block-end:-4px;height:2px;width:100%;background:linear-gradient(90deg,var(--b1),var(--b2));transform:scaleX(0);transform-origin:inline-start;transition:transform .3s cubic-bezier(.22,1,.36,1)}
.lp-navlink:hover::after{transform:scaleX(1)}

/* 3) الهيرو الداكن + توهّجات مموّهة + شبكة + حبوب ضوضاء */
/* الهيرو: فاتح افتراضيًا، وداكن مع .dark */
.hero{--hfg:#081510;--hmute:#424E48;position:relative;overflow:hidden;background:
  radial-gradient(55% 55% at 80% 10%,rgba(7,138,76,.14),transparent 60%),
  radial-gradient(50% 50% at 10% 90%,rgba(132,204,22,.12),transparent 60%),
  linear-gradient(180deg,#F6FEFA 0%,#EAFBF2 70%,#fff 100%)}
.dark .hero{--hfg:#fff;--hmute:rgba(226,240,233,.78);background:linear-gradient(180deg,#0A301D,transparent 140px),
  radial-gradient(60% 55% at 78% 8%,rgba(7,138,76,.42),transparent 60%),
  radial-gradient(55% 55% at 15% 85%,rgba(16,202,109,.30),transparent 60%),
  radial-gradient(40% 40% at 55% 60%,rgba(132,204,22,.14),transparent 60%),
  linear-gradient(180deg,var(--navy) 0%,var(--navy2) 70%,#0E3F27 100%)}
.hero-fade{background:linear-gradient(180deg,transparent,#fff 70%)!important}.dark .hero-fade{background:linear-gradient(180deg,transparent,var(--navy2) 60%)!important}
.dark .hero::after{content:"";position:absolute;inset:0;pointer-events:none;opacity:.5;background-image:radial-gradient(circle at 1px 1px,rgba(148,184,166,.14) 1px,transparent 0);background-size:26px 26px;mask-image:radial-gradient(120% 90% at 50% 10%,#000,transparent 75%)}
.hero-fade{position:absolute;inset-inline:0;inset-block-end:-1px;height:120px;background:linear-gradient(180deg,transparent,var(--navy2) 60%);pointer-events:none}
/* 4) توهّجات طايرة بعمق مختلف (parallax) */
.glow{position:absolute;border-radius:9999px;filter:blur(80px);pointer-events:none;will-change:transform}
.glow.g1{width:460px;height:460px;background:radial-gradient(circle,rgba(7,138,76,.6),transparent 70%);top:-120px;inset-inline-end:-80px}
.glow.g2{width:380px;height:380px;background:radial-gradient(circle,rgba(16,202,109,.5),transparent 70%);bottom:-120px;inset-inline-start:-60px}
.glow.g3{width:300px;height:300px;background:radial-gradient(circle,rgba(132,204,22,.38),transparent 70%);top:35%;inset-inline-start:40%}
.lp-net{position:absolute;inset:0;width:100%;height:100%;pointer-events:none;opacity:.6}
/* توهّج يتبع المؤشر */
.hero-spot{position:absolute;inset:0;pointer-events:none;background:radial-gradient(240px 240px at var(--mx,50%) var(--my,30%),rgba(99,237,168,.16),transparent 70%);transition:background .2s}

/* 5) تايبوغرافي الهيرو */
.hero h1{letter-spacing:-.02em}
.shine{background:linear-gradient(100deg,#fff 10%,#84F5BD 30%,#5EDE9B 50%,#84F5BD 70%,#fff 90%);background-size:200% auto;-webkit-background-clip:text;background-clip:text;color:transparent;animation:shine 6s linear infinite}
@keyframes shine{to{background-position:-200% center}}
/* 6) rotator الكلمات */
.rot{display:inline-grid;vertical-align:bottom;overflow:hidden;height:1.15em}
.rot>span{grid-area:1/1;opacity:0;transform:translateY(100%);transition:opacity .5s,transform .5s cubic-bezier(.22,1,.36,1);background:linear-gradient(90deg,#5EDE9B,#2DD680);-webkit-background-clip:text;background-clip:text;color:transparent;white-space:nowrap}
.rot>span.on{opacity:1;transform:none}
.rot>span.off{opacity:0;transform:translateY(-100%)}

/* 7) أزرار */
.btn-shine{position:relative;overflow:hidden}
.btn-shine::before{content:"";position:absolute;top:0;inset-inline-start:-120%;width:60%;height:100%;background:linear-gradient(100deg,transparent,rgba(255,255,255,.45),transparent);transform:skewX(-18deg);transition:none}
.btn-shine:hover::before{animation:sweep .8s ease}
@keyframes sweep{to{inset-inline-start:140%}}
.mag{will-change:transform;transition:transform .25s cubic-bezier(.22,1,.36,1)}

/* 8) كارت الهيرو الزجاجي + 3D tilt */
.tilt{transform-style:preserve-3d;transition:transform .2s ease}
.glass{background:rgba(255,255,255,.07);border:1px solid rgba(255,255,255,.14);backdrop-filter:blur(14px);box-shadow:0 30px 80px -30px rgba(8,21,16,.8)}
.glass-row{background:rgba(255,255,255,.05);border:1px solid rgba(255,255,255,.08)}
.depth{transform:translateZ(40px)}
.depth-sm{transform:translateZ(22px)}

/* 9) مخطّطات حيّة صغيرة */
.bar{width:100%;background:linear-gradient(180deg,#5EDE9B,#2DD680);border-radius:6px 6px 2px 2px;height:0;transition:height 1s cubic-bezier(.22,1,.36,1)}
.ring-track{stroke:rgba(148,184,166,.25)}
.ring-val{stroke:url(#ringg);stroke-linecap:round;transition:stroke-dashoffset 1.3s cubic-bezier(.22,1,.36,1)}
/* شريط فعاليات يجري تلقائيًا */
.ticker{height:112px;overflow:hidden;position:relative;-webkit-mask-image:linear-gradient(180deg,transparent,#000 18%,#000 82%,transparent);mask-image:linear-gradient(180deg,transparent,#000 18%,#000 82%,transparent)}
.ticker-track{display:flex;flex-direction:column;gap:8px;animation:tick 9s linear infinite}
@keyframes tick{to{transform:translateY(-50%)}}
.ticker:hover .ticker-track{animation-play-state:paused}
/* فقاعة كتابة */
.typing span{display:inline-block;width:6px;height:6px;border-radius:9999px;background:#8C9992;animation:typing 1.2s infinite}
.typing span:nth-child(2){animation-delay:.2s}.typing span:nth-child(3){animation-delay:.4s}
@keyframes typing{0%,60%,100%{opacity:.25;transform:translateY(0)}30%{opacity:1;transform:translateY(-3px)}}

/* 10) ظهور عند التمرير (عدة اتجاهات) */
[data-reveal]{opacity:0;transform:translateY(30px);transition:opacity .8s cubic-bezier(.22,1,.36,1),transform .8s cubic-bezier(.22,1,.36,1);will-change:opacity,transform}
[data-reveal="left"]{transform:translateX(-36px)}
[data-reveal="right"]{transform:translateX(36px)}
[data-reveal="scale"]{transform:scale(.9)}
[data-reveal].in{opacity:1;transform:none}

/* 11) ماركي الشعارات */
.marq{display:flex;gap:2.75rem;width:max-content;animation:marq 28s linear infinite}
.marq:hover{animation-play-state:paused}
@keyframes marq{to{transform:translateX(50%)}}
[dir=ltr] .marq{animation-name:marqL}@keyframes marqL{to{transform:translateX(-50%)}}

/* 12) كروت المزايا: tilt + spotlight + حافة متوهجة */
.card{position:relative;transition:transform .35s cubic-bezier(.22,1,.36,1),box-shadow .35s,border-color .35s;transform-style:preserve-3d}
.card:hover{transform:translateY(-6px)}
.card::before{content:"";position:absolute;inset:0;border-radius:inherit;opacity:0;transition:opacity .35s;background:radial-gradient(260px 260px at var(--mx,50%) var(--my,50%),rgba(7,138,76,.12),transparent 65%);pointer-events:none}
.card:hover::before{opacity:1}
.card .cic{transition:transform .4s cubic-bezier(.34,1.56,.64,1)}
.card:hover .cic{transform:translateY(-3px) rotate(-6deg) scale(1.1)}
.pulse{animation:pls 1.8s ease-in-out infinite}@keyframes pls{0%,100%{box-shadow:0 0 0 0 rgba(132,204,22,.6)}50%{box-shadow:0 0 0 7px rgba(132,204,22,0)}}

/* 13) تبويبات بمؤشّر منزلق */
.tabs{position:relative}
.tab-ind{display:none!important;position:absolute;inset-block-start:0;height:100%;border-radius:9999px;background:linear-gradient(90deg,var(--b1),var(--b2));box-shadow:0 10px 24px -8px rgba(7,138,76,.6);transition:transform .4s cubic-bezier(.22,1,.36,1),width .4s cubic-bezier(.22,1,.36,1);z-index:0}

/* 14) المخطّط الدائري SVG */
.diag .spoke{stroke-dashoffset:1;transition:stroke-dashoffset 1.1s cubic-bezier(.22,1,.36,1)}
.diag.in .spoke{stroke-dashoffset:0}
.diag .node{opacity:0;transform:translateY(10px) scale(.7);transform-box:fill-box;transform-origin:center;transition:opacity .55s,transform .55s cubic-bezier(.34,1.56,.64,1)}
.diag.in .node{opacity:1;transform:none}
.diag .node:hover{transform:scale(1.08)}
.nlabel{fill:#2C3A33;font-size:13px;font-weight:700}.dark .nlabel{fill:#CCD7D0}
.hub{animation:hub 3s ease-in-out infinite;transform-box:fill-box;transform-origin:center}@keyframes hub{0%,100%{transform:scale(1)}50%{transform:scale(1.04)}}
[dir=rtl] .arrow svg{transform:scaleX(-1)}

/* 15) شرائح الأدوات المستبدلة */
.strike{position:relative;transition:color .4s,border-color .4s,background .4s}
.strike::after{content:"";position:absolute;inset-inline:12%;top:50%;height:2px;background:currentColor;transform:scaleX(0);transform-origin:inline-start;transition:transform .5s cubic-bezier(.22,1,.36,1)}
[data-reveal].in .strike::after{transform:scaleX(1)}[data-reveal].in .strike{color:#8C9992}

/* 16) خطوات "كيف يعمل" بخط تقدّم مربوط بالتمرير */
.steps-line{position:absolute;inset-inline-start:0;inset-block-start:0;width:100%;height:3px;background:rgba(148,184,166,.25);border-radius:9999px;overflow:hidden}
.steps-line i{display:block;height:100%;width:0;background:linear-gradient(90deg,var(--b1),var(--b2),var(--b3))}
.step-dot{transition:transform .4s,background .4s,color .4s,box-shadow .4s}
.step.on .step-dot{transform:scale(1.12);box-shadow:0 12px 26px -8px rgba(7,138,76,.6)}

/* 17) FAQ أكورديون ناعم */
.faq{overflow:hidden}
.faq .ans{display:grid;grid-template-rows:0fr;transition:grid-template-rows .4s cubic-bezier(.22,1,.36,1)}
.faq[open] .ans{grid-template-rows:1fr}
.faq .ans>div{overflow:hidden}
.faq summary::-webkit-details-marker{display:none}
.faq[open] .chev{transform:rotate(180deg)}

/* 18) CTA بتدرّج متحرك + لمعة */
.cta{position:relative;overflow:hidden;background:linear-gradient(120deg,#078A4C,#078A4C,#0CD273,#078A4C);background-size:220% 220%;animation:mesh 10s ease infinite}
@keyframes mesh{0%,100%{background-position:0 50%}50%{background-position:100% 50%}}

/* 18ب) عرض المحادثة الحيّة */
.chat-wrap{background:radial-gradient(60% 60% at 70% 20%,rgba(7,138,76,.08),transparent),linear-gradient(180deg,#F6F8F6,#F0F4F1)}
.dark .chat-wrap{background:radial-gradient(60% 60% at 70% 20%,rgba(7,138,76,.14),transparent),linear-gradient(180deg,#0B2418,#0E301F);border-color:rgba(255,255,255,.06)}
.dark #chatDemo{background:#081510;border-color:rgba(255,255,255,.1)}.dark #chatDemo>div:nth-child(2){background:#0B2217!important}
.dark .bub-in{background:#1B2A24;color:#DDE5E0;border-color:rgba(255,255,255,.08)}
.cta input[name=u]{background:#fff!important;color:#081510!important}
.lp-head nav a,.lp-head .btn-primary,.lp-head .btn-ghost,.hd-logo{white-space:nowrap}
.msg{opacity:0;transform:translateY(14px) scale(.98);transition:opacity .5s cubic-bezier(.22,1,.36,1),transform .5s cubic-bezier(.22,1,.36,1)}
.msg.show{opacity:1;transform:none}
.bub{max-width:82%;border-radius:18px;padding:10px 13px;font-size:14px;line-height:1.6;box-shadow:0 8px 24px -16px rgba(8,21,16,.4)}
.bub-in{background:#fff;border:1px solid #DDE5E0;color:#1B2A24;border-start-start-radius:6px}
.bub-out{background:linear-gradient(135deg,#078A4C,#0CD273);color:#fff;border-start-end-radius:6px}
.chip-deal{opacity:0;transform:translateY(10px);transition:opacity .5s,transform .5s cubic-bezier(.34,1.56,.64,1)}
.chip-deal.show{opacity:1;transform:none}
.typwrap{opacity:0;transition:opacity .3s}.typwrap.show{opacity:1}
/* محادثة الهيرو */
#hcBody::-webkit-scrollbar{width:0}
.hc-chip{cursor:pointer;border:1px solid rgba(255,255,255,.22);background:rgba(255,255,255,.07);color:#fff;border-radius:9999px;padding:8px 14px;font-size:13px;font-weight:600;transition:transform .2s,background .2s,border-color .2s;opacity:0;transform:translateY(8px);animation:hcIn .35s forwards}
.hc-chip:hover{background:rgba(7,138,76,.5);border-color:transparent;transform:translateY(-2px)}
@keyframes hcIn{to{opacity:1;transform:none}}
.hc-msg{display:flex;animation:hcPop .4s cubic-bezier(.22,1,.36,1) both}
@keyframes hcPop{from{opacity:0;transform:translateY(10px) scale(.98)}to{opacity:1;transform:none}}
.hc-bot .bub{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.14);color:#fff;border-start-start-radius:6px}
.hc-you{justify-content:flex-end}
.hc-you .bub{background:linear-gradient(135deg,#078A4C,#0CD273);color:#fff;border-start-end-radius:6px}


.h-fg{color:var(--hfg)}.h-mute{color:var(--hmute)}
.h-grad{background:linear-gradient(90deg,#078A4C,#078A4C 45%,#147A4D);-webkit-background-clip:text;background-clip:text;color:transparent}
.dark .h-grad{background-image:linear-gradient(90deg,#5EDE9B,#2DD680 45%,#5EDE9B)}
.h-pill{color:#1E8A54;background:#fff;border:1px solid #CFF6E1;box-shadow:0 6px 20px -10px rgba(7,138,76,.4)}.dark .h-pill{color:rgba(255,255,255,.9);background:rgba(255,255,255,.06);border-color:rgba(255,255,255,.15);box-shadow:none}
.h-form{background:#fff;border:1px solid #DBF0E5;box-shadow:0 24px 50px -24px rgba(8,21,16,.25)}.dark .h-form{background:rgba(255,255,255,.07);border-color:rgba(255,255,255,.16);box-shadow:none;backdrop-filter:blur(12px)}
.h-in{background:#F6F8F6;border:1px solid #DDE5E0;color:#081510;outline:none}.h-in:focus{border-color:#078A4C;box-shadow:0 0 0 3px rgba(7,138,76,.15)}
.dark .h-in{background:#fff!important;color:#081510!important;border-color:transparent}
.h-lbl{display:block;font-size:12px;font-weight:600;color:var(--hmute);margin-bottom:.3rem}
.h-opts{display:grid;grid-template-columns:1fr 1fr;gap:.6rem}.h-opts .gcp{min-width:0}.h-opts .gcp-b{height:2.9rem;border-color:#DDE5E0;background:#F6F8F6}
.h-sel{height:2.9rem}
.dark .h-in,.dark .h-opts .gcp-b{background:rgba(255,255,255,.06)!important;border:1px solid rgba(255,255,255,.16)!important;color:#F0F4F1!important}
.dark .h-in::placeholder{color:rgba(226,240,233,.45)}.dark .h-in:focus{border-color:#5EDE9B!important;box-shadow:0 0 0 3px rgba(103,243,173,.2)}
.dark .h-sel option{background:#081510;color:#F0F4F1}
.h-more summary{color:var(--hmute)}.h-file{border:1px dashed #CCD7D0;color:var(--hmute)}.dark .h-file{border-color:rgba(255,255,255,.25)}
.h-stat{border-radius:16px;padding:12px;background:rgba(255,255,255,.7);border:1px solid #DDE5E0}.dark .h-stat{background:rgba(255,255,255,.05);border-color:rgba(255,255,255,.1)}
.h-stat b{display:block;font-size:1.6rem;font-weight:800;color:var(--hfg);line-height:1.1}.h-stat span{font-size:12px;color:var(--hmute)}
.h-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:2rem;align-items:center}@media(min-width:1024px){.h-grid{grid-template-columns:minmax(0,1fr) minmax(0,1.15fr);gap:1rem}}
.amap-box{height:clamp(360px,40vw,520px)}.amap-box canvas{position:absolute;inset:0;width:100%;height:100%;cursor:crosshair}
@media(max-width:1023px){.amap-box{height:420px}}
.sx-jump{display:flex;flex-wrap:wrap;justify-content:center;gap:.5rem}.sx-jump a{display:inline-flex;align-items:center;gap:.4rem;font-size:.85rem;font-weight:600;padding:.45rem .9rem;border-radius:99px;border:1px solid #DDE5E0;background:#fff;color:#2C3A33}.sx-jump a:hover{border-color:#078A4C;color:#078A4C}.dark .sx-jump a{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.12);color:#CCD7D0}
.h-h1{font-size:clamp(1.55rem,6.6vw,2.2rem);line-height:1.34}.h-h1 span{white-space:nowrap}[dir=ltr] .h-h1{font-size:clamp(1.3rem,5.9vw,2rem)}@media(max-width:340px){[dir=ltr] .h-h1 span{white-space:normal}}@media(min-width:1024px){.h-h1{font-size:clamp(2rem,3.25vw,2.75rem)}[dir=ltr] .h-h1{font-size:clamp(1.6rem,2.5vw,2.15rem)}}
.sx-jump a.on{background:#078A4C;border-color:#078A4C;color:#fff}.dark .sx-jump a.on{background:#0CD273;border-color:#0CD273;color:#04130c}
.sx-tabbed .sx{display:none;background:none}.sx-tabbed .sx.on{display:block;animation:sxIn .45s cubic-bezier(.22,1,.36,1)}.sx-tabbed .sx-in{padding-block:2.5rem 4rem}.sx-tabbed .sx-vis{order:0}.sx-tabbed .sx [data-reveal]{opacity:1;transform:none}@media(min-width:1024px){.sx-tabbed .sx-in{padding-block:3.5rem 4.5rem}}
@keyframes sxIn{from{opacity:0;transform:translateY(14px)}}@media(max-width:767px){.sx-tabbed .sx-jump{flex-wrap:nowrap;justify-content:flex-start;overflow-x:auto;scrollbar-width:none;margin-inline:-1rem;padding-inline:1rem;scroll-snap-type:x proximity}.sx-tabbed .sx-jump::-webkit-scrollbar{display:none}.sx-tabbed .sx-jump a{flex:none;scroll-snap-align:center}}
.lp-foot{border-top:1px solid #E6ECE8;background:#F6F8F6}.dark .lp-foot{border-color:rgba(255,255,255,.08);background:rgba(255,255,255,.02)}
.lp-foot-g{display:grid;gap:2rem;grid-template-columns:1fr 1fr}@media(min-width:768px){.lp-foot-g{grid-template-columns:1.6fr 1fr 1fr 1fr}}.lp-foot-b{grid-column:1/-1}@media(min-width:768px){.lp-foot-b{grid-column:auto}}
.lp-foot h3{font-size:.8rem;font-weight:700;color:#081510;margin-bottom:.8rem}.dark .lp-foot h3{color:#F0F4F1}.lp-foot ul{display:grid;gap:.55rem;font-size:.9rem}.lp-foot a{color:#56635C}.lp-foot a:hover{color:#078A4C}.dark .lp-foot a{color:#8C9992}.dark .lp-foot a:hover{color:#0CD273}
.lp-foot-e{border-top:1px solid #E6ECE8;margin-top:2.5rem;padding-top:1.25rem;display:flex;flex-wrap:wrap;align-items:center;gap:.75rem 1rem;font-size:.8rem;color:#6B7871}.dark .lp-foot-e{border-color:rgba(255,255,255,.08);color:#8C9992}
.sx{position:relative;overflow:hidden}.sx-alt{background:#F6F8F6}.dark .sx-alt{background:rgba(255,255,255,.02)}
.sx-in{display:grid;gap:3rem;align-items:center;padding-block:5.5rem}@media(min-width:1024px){.sx-in{grid-template-columns:1.1fr .9fr}.sx-alt .sx-vis{order:-1}}
.sx-eye{display:inline-flex;align-items:center;gap:.45rem;font-size:.8rem;font-weight:700;padding:.35rem .8rem;border-radius:99px;color:var(--c1);background:color-mix(in srgb,var(--c1) 10%,transparent);border:1px solid color-mix(in srgb,var(--c1) 25%,transparent)}.dark .sx-eye{color:#DDE5E0}
.sx-h{margin-top:1rem;font-weight:800;font-size:clamp(1.9rem,3.4vw,2.8rem);line-height:1.2;color:#081510;background:linear-gradient(90deg,#081510 40%,var(--c1));-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent}
.dark .sx-h{background-image:linear-gradient(90deg,#fff 40%,var(--c2))}
.sx-p{margin-top:1rem;font-size:1.08rem;line-height:1.75;color:#424E48;max-width:36rem}.dark .sx-p{color:#8C9992}
.sx-list{margin-top:1.75rem;display:grid;gap:.9rem}@media(min-width:640px){.sx-list{grid-template-columns:1fr 1fr}}
.sx-list>div{display:flex;gap:.7rem;align-items:flex-start}.sx-list b{display:block;font-size:.95rem;color:#081510}.dark .sx-list b{color:#F0F4F1}.sx-list small{display:block;margin-top:.2rem;font-size:.8rem;line-height:1.55;color:#5C6862}.dark .sx-list small{color:#8C9992}
.sx-ic{flex-shrink:0;width:30px;height:30px;border-radius:9px;display:grid;place-items:center;color:#fff;background:linear-gradient(135deg,var(--c1),var(--c2))}
.sx-vis{position:relative}.sx-glow{position:absolute;inset:8% 8%;border-radius:40px;filter:blur(60px);opacity:.35;background:linear-gradient(135deg,var(--c1),var(--c2))}
.mk{position:relative;border-radius:24px;padding:1.4rem;background:rgba(255,255,255,.85);border:1px solid #DDE5E0;box-shadow:0 30px 60px -20px rgba(8,21,16,.25);backdrop-filter:blur(8px)}.dark .mk{background:rgba(8,21,16,.75);border-color:rgba(255,255,255,.1)}
.mk-t{font-weight:800;font-size:.9rem;color:#081510;margin-bottom:.9rem}.dark .mk-t{color:#F0F4F1}
.mk-row{display:flex;align-items:center;gap:.7rem;padding:.75rem;border-radius:14px;background:#F6F8F6;border:1px solid #F0F4F1;margin-top:.55rem}.dark .mk-row{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.07)}
.mk-dot{width:10px;height:10px;border-radius:99px;flex-shrink:0;background:linear-gradient(135deg,var(--c1),var(--c2))}
.mk-row b{display:block;font-size:.85rem;color:#081510;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.dark .mk-row b{color:#F0F4F1}.mk-row small{display:block;font-size:.75rem;color:#5C6862}
.mk-row em{font-style:normal;font-size:.72rem;font-weight:700;padding:.2rem .55rem;border-radius:99px;color:#fff;background:linear-gradient(135deg,var(--c1),var(--c2));white-space:nowrap}
.mk-img{height:120px;border-radius:14px;background:linear-gradient(135deg,var(--c1),var(--c2));opacity:.85;margin-bottom:.8rem}
.mk-l{height:9px;border-radius:9px;background:#DDE5E0;margin-top:.5rem}.dark .mk-l{background:rgba(255,255,255,.1)}.w-90{width:90%}.w-75{width:75%}.w-50{width:50%}
.mk-tags{display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.9rem}.mk-tags span{font-size:.72rem;font-weight:700;padding:.25rem .6rem;border-radius:99px;color:var(--c1);background:color-mix(in srgb,var(--c1) 12%,transparent)}.dark .mk-tags span{color:#DDE5E0}
.mk-cal{display:grid;grid-template-columns:repeat(7,1fr);gap:.35rem}.mk-day{border-radius:10px;padding:.4rem .3rem;min-height:80px;background:#F6F8F6;border:1px solid #F0F4F1;display:flex;flex-direction:column;gap:.25rem}.dark .mk-day{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.07)}
.mk-day small{font-size:.65rem;color:#8C9992}.mk-day i{font-style:normal;font-size:.6rem;font-weight:800;text-align:center;border-radius:6px;padding:.15rem 0;color:#fff}.mk-day .c0{background:#078A4C}.mk-day .c1{background:#ea580c}.mk-day .c2{background:#078A4C}.mk-day .c3{background:#081510}
.mk-kpi{display:grid;grid-template-columns:1fr 1fr;gap:.6rem;margin-top:.9rem}.mk-kpi>div{border-radius:14px;padding:.8rem;background:#F6F8F6;border:1px solid #F0F4F1}.dark .mk-kpi>div{background:rgba(255,255,255,.04);border-color:rgba(255,255,255,.07)}
.mk-kpi b{display:block;font-size:1.4rem;font-weight:800;background:linear-gradient(90deg,var(--c1),var(--c2));-webkit-background-clip:text;background-clip:text;-webkit-text-fill-color:transparent}.mk-kpi small{font-size:.72rem;color:#5C6862}
.mk-bars{display:flex;align-items:flex-end;gap:.5rem;height:150px}.mk-bars i{flex:1;border-radius:8px 8px 3px 3px;background:linear-gradient(180deg,var(--c2),var(--c1))}
.lp-tab[aria-selected=true]{background:linear-gradient(90deg,var(--b1),var(--b2));color:#fff!important}
.logos{background:#F6F8F6;border-block:1px solid #F0F4F1;color:#5C6862}.dark .logos{background:var(--navy2);border-color:transparent;color:rgba(226,240,233,.6)}
.ai-sec{background:radial-gradient(60% 70% at 80% 30%,rgba(58,237,148,.35),transparent 60%),radial-gradient(50% 60% at 10% 90%,rgba(35,237,136,.2),transparent 60%),#05160E}
.ai-glow{position:absolute;inset:-40%;background:conic-gradient(from 0deg,transparent,rgba(163,230,53,.08),transparent 30%,rgba(58,237,148,.12),transparent 60%);animation:aiSpin 24s linear infinite;pointer-events:none}
@keyframes aiSpin{to{transform:rotate(1turn)}}
.ai-grad{background:linear-gradient(90deg,#B9F9D9,#2DD680,#5EDE9B);-webkit-background-clip:text;background-clip:text;color:transparent}
.ai-chip{font-size:12px;font-weight:700;color:#fff;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.06);border-radius:9999px;padding:.3rem .8rem}
.ai-on{display:inline-flex;align-items:center;gap:.4rem;color:#bef264}.ai-on i{width:7px;height:7px;border-radius:9999px;background:#5EDE9B;box-shadow:0 0 10px #5EDE9B;animation:pulse 1.6s infinite}
.ai-dot{width:24px;height:24px;border-radius:8px;display:grid;place-items:center;flex-shrink:0;background:rgba(163,230,53,.15);color:#bef264;margin-top:2px}
.ai-win{border-radius:24px;border:1px solid rgba(255,255,255,.12);background:rgba(8,21,16,.75);backdrop-filter:blur(14px);box-shadow:0 40px 90px -30px rgba(58,237,148,.6)}
.ai-grid{display:grid;gap:3rem;align-items:center;padding-block:6rem}@media(min-width:1024px){.ai-grid{grid-template-columns:1fr 1fr}}
.ai-sec ul{margin-top:1.4rem;display:grid;gap:.7rem}
.ai-sec h2,.dark .ai-sec h2,.ai-sec .ai-li,.dark .ai-sec .ai-li{color:#fff!important}
.ai-li{display:flex;align-items:flex-start;gap:.7rem;font-size:1rem;line-height:1.6}
.ai-sec p.text-lg{color:rgba(226,240,233,.8)!important;line-height:1.7!important;font-size:1.05rem!important}
.ai-ic{width:15px;height:15px;flex-shrink:0}.ai-chip{display:inline-flex;align-items:center;gap:.4rem}
.ai-grid{padding-block:4.5rem!important}.ai-sec .btn-shine{margin-top:2.2rem;padding:.9rem 1.8rem}.ai-sec p.text-lg{margin-top:1.2rem}
.ai-bar{background:transparent!important;display:flex;align-items:center;gap:6px;padding:12px 16px;border-bottom:1px solid rgba(255,255,255,.08);color:rgba(226,240,233,.6);font-size:12px}.ai-bar i{display:block;width:10px;height:10px;border-radius:9999px;background:rgba(255,255,255,.15)}.ai-bar span{margin-inline-start:8px}
.ai-me{margin-inline-start:auto;max-width:85%;width:fit-content;background:linear-gradient(135deg,#078A4C,#078A4C);color:#fff;border-radius:16px;padding:10px 14px}
.ai-bot{max-width:92%;background:rgba(255,255,255,.06);border:1px solid rgba(255,255,255,.1);color:#DDE5E0;border-radius:16px;padding:12px 14px;line-height:1.7}
.ai-tool{display:inline-flex;align-items:center;gap:6px;margin-inline-end:6px;margin-bottom:4px;font-size:11px;color:#bef264;background:rgba(163,230,53,.1);border-radius:8px;padding:3px 8px}
.ai-act{font-size:12px;font-weight:700;color:#081510;background:#5EDE9B;border-radius:10px;padding:5px 10px}
@media (prefers-reduced-motion:reduce){.ai-glow{animation:none}}
.lp-btn{padding:.95rem 2rem!important;justify-content:center;line-height:1.2;white-space:nowrap}
/* 19) زر العودة للأعلى */
.totop{position:fixed;inset-block-end:22px;inset-inline-end:22px;z-index:40;opacity:0;transform:translateY(16px) scale(.9);pointer-events:none;transition:opacity .3s,transform .3s}
.totop.on{opacity:1;transform:none;pointer-events:auto}

/* sparkle على الـCTA */
.spark{position:absolute;width:6px;height:6px;border-radius:9999px;background:#fff;opacity:0;pointer-events:none}

@media (prefers-reduced-motion:reduce){
  *{animation:none!important}
  [data-reveal],.diag .node{opacity:1!important;transform:none!important;transition:none!important}
  .diag .spoke{stroke-dashoffset:0!important}
  .lp-net,.hero-spot{display:none}
  .bar{height:var(--rh,40%)!important;transition:none}
  html{scroll-behavior:auto}
}
</style>
<?= grow_picker_css() ?>
</head>
<body class="bg-white text-ink-800 antialiased overflow-x-hidden">
<div class="lp-progress" id="lpProg"></div>

<header class="lp-head border-b border-transparent">
  <div class="max-w-6xl mx-auto px-4 h-16 flex items-center gap-4">
    <a href="<?= e(url('home')) ?>" class="hd-logo flex items-center gap-2 font-bold text-ink-900"><span class="w-9 h-9 rounded-xl bg-gradient-to-br from-brand-600 to-cyan-500 text-white grid place-items-center shadow-lg shadow-brand-600/30"><?= e(mb_substr($siteName, 0, 1)) ?></span><?= e($siteName) ?></a>
    <nav class="hidden lg:flex items-center gap-5 text-sm text-ink-600 ms-6"><a href="#hero-map" class="lp-navlink hover:text-brand-600"><?= e(t('المنافسات')) ?></a><a href="#free" class="lp-navlink hover:text-brand-600"><?= e(t('التحليل المجاني')) ?></a><a href="#ai" class="lp-navlink hover:text-brand-600">Claude · ChatGPT</a><a href="#features" class="lp-navlink hover:text-brand-600"><?= e(t('المزايا')) ?></a><a href="#how" class="lp-navlink hover:text-brand-600"><?= e(t('كيف يعمل')) ?></a><a href="#faq" class="lp-navlink hover:text-brand-600"><?= e(t('الأسئلة')) ?></a></nav>
    <div class="ms-auto flex items-center gap-2"><div class="hidden sm:flex gap-2"><?= pref_switch() ?></div>
      <a href="<?= e(url('login')) ?>" class="btn-ghost !py-2"><?= e(t('دخول')) ?></a>
      <?php if ($canReg): ?><a href="<?= e(url('register')) ?>" class="btn-primary btn-shine mag !py-2 hidden sm:inline-flex"><?= e(t('سجّل الآن')) ?></a><?php endif; ?></div>
  </div>
</header>

<!-- ============ HERO = أول خطوة في الفانل: عرض واحد، فورم واحد، والخريطة الحية جنبه ============ -->
<?php $amN = 0; $amCo = []; $amFeed = [];
try {
    $pdo = db();
    foreach ($pdo->query("SELECT country, COUNT(*) n FROM tenders WHERE deadline >= NOW() AND country <> '' GROUP BY country") as $r) { $amCo[$r['country']] = (int)$r['n']; $amN += (int)$r['n']; }
    // آخر منافسات مفتوحة حقيقية (عنوان + دولة بس) للكروت اللي بتطلع على الخريطة - بحد 3 لكل دولة
    foreach ($pdo->query("SELECT country, name FROM tenders WHERE deadline >= NOW() AND country <> '' AND name <> '' ORDER BY id DESC LIMIT 400") as $r) {
        if (count(array_filter($amFeed, fn($f) => $f[0] === $r['country'])) >= 3) continue;
        $amFeed[] = [$r['country'], mb_substr(trim(preg_replace('/\s+/u', ' ', $r['name'])), 0, 70)];
        if (count($amFeed) >= 36) break;
    }
} catch (Throwable $e) {}
if ($amN > 0) $stats[] = [$amN, '', t('منافسة مفتوحة الآن')];
$stats[] = [count($amCo) ?: 22, '', t('سوقًا عربيًّا نرصد منافساته')];
$lgDef = lang() === 'ar' ? 'ar' : 'en'; ?>
<section class="hero" id="hero">
  <div class="glow g1" data-parallax="24"></div><div class="glow g2" data-parallax="-18"></div>
  <div class="hero-spot" id="heroSpot"></div>
  <div class="relative max-w-6xl mx-auto px-4 h-grid" style="padding-block:3rem 5rem">
    <div data-reveal="right" class="min-w-0 relative z-10">
      <?php if ($amN > 0): ?><a href="#hero-map" class="h-pill inline-flex items-center gap-2 rounded-full text-xs font-semibold px-3 py-1.5"><span class="w-1.5 h-1.5 rounded-full bg-lime-400 pulse"></span><?= e(sprintf(t('%s منافسة مفتوحة الآن في 22 دولة عربية'), number_format($amN))) ?></a><?php endif; ?>
      <h1 class="h-fg h-h1 mt-5 font-extrabold"><span><?= e(t('اعرف مين هيشتري منك')) ?></span><br><span class="h-grad"><?= e(t('قبل ما منافسك يعرف')) ?></span></h1>
      <p class="h-mute mt-5 text-lg leading-relaxed max-w-xl"><?= e(t('منصة واحدة تجيب لك الفرص والعملاء، وتكتب محتواك وتنشره وتدير إعلاناتك، وترد على رسائلك وتقيس نتائجك. ابدأ بتحليل مجاني لشركتك خلال دقيقة.')) ?></p>
      <form id="start" method="post" action="/grow" enctype="multipart/form-data" class="h-form mt-7 max-w-xl rounded-2xl p-3 scroll-mt-24">
        <?= csrf_field() ?>
        <label class="h-lbl"><?= e(t('رابط موقع شركتك')) ?></label>
        <input name="u" required dir="ltr" inputmode="url" autocomplete="url" placeholder="yourcompany.com" aria-label="<?= e(t('رابط موقع شركتك')) ?>" class="h-in w-full rounded-xl px-4 py-3.5 text-base">
        <div class="h-opts mt-2.5">
          <div><span class="h-lbl"><?= e(t('السوق المستهدف')) ?></span><?= grow_country_picker('SA', 'light') ?></div>
          <div><span class="h-lbl"><?= e(t('لغة التقرير')) ?></span><select name="l" class="h-in h-sel w-full rounded-xl px-3"><?php foreach (grow_langs() as $k => $v): ?><option value="<?= $k ?>"<?= $k === $lgDef ? ' selected' : '' ?>><?= e($v[0]) ?></option><?php endforeach; ?></select></div>
        </div>
        <label class="h-file mt-2.5 flex items-center gap-2 text-sm rounded-xl px-3 py-2.5 cursor-pointer"><?= $ic('M12 16V4M7 9l5-5 5 5M4 20h16', 'w-4 h-4 shrink-0') ?><span class="truncate"><?= e(t('ملف الشركة PDF/Word (اختياري، لنتيجة أدق)')) ?></span><input type="file" name="f" accept=".pdf,.docx,.pptx,.txt" class="sr-only" onchange="if(this.files[0])this.previousElementSibling.textContent=this.files[0].name"></label>
        <button class="btn-shine mag mt-3 w-full rounded-xl font-bold px-6 py-3.5 text-white text-base" style="background:linear-gradient(90deg,#147A4D,#0CD273)"><?= e(t('حلّل شركتي مجانًا')) ?> <?= lang() === 'ar' ? '←' : '→' ?></button>
      </form>
    </div>
    <div id="hero-map" class="amap-box relative" data-reveal="left"><canvas id="amap" title="<?= e(t('مرّر على أي دولة لتعرف عدد منافساتها المفتوحة')) ?>" aria-label="<?= e(t('خريطة المنافسات المفتوحة في الدول العربية')) ?>" role="img" data-co="<?= e(json_encode($amCo)) ?>" data-feed="<?= e(json_encode($amFeed, JSON_UNESCAPED_UNICODE)) ?>" data-u="<?= e(t('منافسة مفتوحة')) ?>" data-new="<?= e(t('جديد')) ?>" data-names="<?= e(json_encode(array_combine($amCodes = ['SA','AE','KW','QA','BH','OM','YE','IQ','SY','JO','LB','PS','EG','SD','LY','TN','DZ','MA','MR','SO','DJ','KM'], array_map(fn($c) => function_exists('tnd_country_name') ? tnd_country_name($c, false) : $c, $amCodes)), JSON_UNESCAPED_UNICODE)) ?>" data-sect="<?= e(json_encode([t('تقنية'), t('إنشاءات'), t('طاقة'), t('صحة'), t('تجارة'), t('زراعة'), t('خدمات')], JSON_UNESCAPED_UNICODE)) ?>" data-dir="<?= lang() === 'ar' ? 'rtl' : 'ltr' ?>"></canvas>
      </div>
  </div>
  <div class="hero-fade"></div>
</section>
<script src="assets/arab-map-data.js?v=<?= asset_v('assets/arab-map-data.js') ?>" defer></script>
<script src="assets/arab-map.js?v=<?= asset_v('assets/arab-map.js') ?>" defer></script>

<!-- ============ إيه اللي هتاخده مجانًا (القيمة قبل التسجيل) ============ -->
<section id="free" class="max-w-6xl mx-auto px-4 pt-20 scroll-mt-20" style="padding-bottom:4.5rem">
  <div data-reveal class="text-center max-w-2xl mx-auto">
    <span class="inline-flex items-center gap-2 rounded-full border border-lime-300 bg-lime-50 text-lime-800 dark:bg-lime-500/10 dark:border-lime-500/30 dark:text-lime-300 text-xs font-semibold px-3 py-1"><?= e(t('تحليل مجاني · بدون تسجيل')) ?></span>
    <h2 class="mt-4 text-3xl sm:text-4xl font-extrabold text-ink-900"><?= e(t('في دقيقة واحدة هتعرف عن سوقك أكثر من شهر بحث')) ?></h2>
    <p class="mt-3 text-ink-600"><?= e(t('تقرير مبني على موقعك أنت، مش قالب عام.')) ?></p>
  </div>
  <div class="mt-10 grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
    <?php foreach ([
      ['M3 21h18M5 21V10m14 11V10M9 21v-6h6v6M2 10l10-6 10 6z', t('منافسات مفتوحة في مجالك'), t('من اعتماد ومن 70+ مصدر عربي ودولي، مع آخر موعد للتقديم.')],
      ['M4 21V8l8-5 8 5v13M9 21v-6h6v6', t('5 شركات محتمل تشتري منك'), t('شركات حقيقية في السوق اللي تختاره، وسبب احتياجها لخدمتك.')],
      ['M17 20h5v-2a4 4 0 00-5-3.87M9 20H4v-2a4 4 0 015-3.87m6-4a4 4 0 11-8 0 4 4 0 018 0z', t('أصحاب القرار فيها'), t('أسماء ومناصب اللي بيوقّعوا على الصفقة.')],
      ['M12 3l2.1 5.4L19.5 10l-5.4 2.1L12 17.5l-2.1-5.4L4.5 10l5.4-1.6z', t('تموضع ومنشورات جاهزة'), t('جملة تموضع حادة، و3 نقاط تميّز، ومنشورين بلغة شركتك.')],
    ] as $fi => $f): ?>
      <div data-reveal data-reveal-delay="<?= $fi * 80 ?>" class="card rounded-3xl border border-ink-200 bg-white p-6" data-tilt data-spotlight>
        <span class="w-12 h-12 rounded-2xl bg-lime-50 text-lime-700 dark:bg-lime-500/10 dark:text-lime-300 grid place-items-center"><?= $ic($f[0]) ?></span>
        <h3 class="mt-4 font-bold text-lg text-ink-900"><?= e($f[1]) ?></h3><p class="mt-2 text-sm text-ink-600 leading-relaxed"><?= e($f[2]) ?></p>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="mt-8 text-center"><a href="#start" class="btn-shine mag inline-flex items-center gap-2 rounded-2xl font-bold px-7 py-3.5 lp-btn text-white" style="background:linear-gradient(90deg,#078A4C,#0CD273)"><?= e(t('جرّبه على موقعك الآن')) ?></a></div>
</section>


<!-- ============ Claude و ChatGPT (الرهبة: قوة من غير شرح التقنية) ============ -->
<section id="ai" class="ai-sec relative overflow-hidden scroll-mt-20">
  <div class="ai-glow"></div>
  <div class="relative max-w-6xl mx-auto px-4 ai-grid">
    <div data-reveal="right">
      <div class="flex items-center gap-2"><span class="ai-chip"><svg class="ai-ic" viewBox="0 0 24 24" aria-hidden="true"><g stroke="#D97757" stroke-width="2.2" stroke-linecap="round"><path d="M12 2.5v6M12 15.5v6M2.5 12h6M15.5 12h6M5.3 5.3l4.2 4.2M14.5 14.5l4.2 4.2M18.7 5.3l-4.2 4.2M9.5 14.5l-4.2 4.2"/></g></svg>Claude</span><span class="ai-chip"><svg class="ai-ic" viewBox="0 0 24 24" aria-hidden="true"><g fill="none" stroke="#10A37F" stroke-width="1.8" stroke-linejoin="round"><path d="M12 3.2l7.6 4.4v8.8L12 20.8l-7.6-4.4V7.6z"/><path d="M12 3.2v8.8l7.6 4.4M12 12l-7.6 4.4M4.4 7.6L12 12"/></g></svg>ChatGPT</span><span class="ai-chip ai-on"><i></i><?= e(t('متصل')) ?></span></div>
      <h2 class="font-extrabold leading-[1.15] text-white" style="margin-top:1.2rem;font-size:clamp(1.8rem,3.2vw,2.6rem);line-height:1.25"><?= e(t('أقوى عقلين في العالم')) ?> <span class="ai-grad"><?= e(t('يعملان الآن لشركتك')) ?></span></h2>
      <p class="mt-5 text-lg leading-relaxed" style="color:rgba(226,240,233,.78)"><?= e(t('مساعدك من Claude أو ChatGPT يرى ما تراه: منافساتك، وعملاءك، ومحتواك، ونتائجك. اسأله بلغتك فيجيبك من بيانات شركتك الحقيقية، ثم ينفّذ.')) ?></p>
      <ul class="mt-7 space-y-3">
        <?php foreach ([t('يحلل كل منافسة مفتوحة ويخبرك أيها تستحق التقديم'), t('يكتب العرض والإيميل والمنشور بأسلوب شركتك'), t('أنت تحدد ما يقرؤه وما ينفّذه، وتوقفه بضغطة')] as $b): ?>
          <li class="ai-li"><span class="ai-dot"><?= $ic('M20 6L9 17l-5-5', 'w-3.5 h-3.5') ?></span><span><?= e($b) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <a href="#start" class="btn-shine mag mt-9 inline-flex items-center gap-2 rounded-2xl font-bold px-7 py-3.5 lp-btn text-ink-900" style="background:linear-gradient(90deg,#5EDE9B,#2DD680)"><?= e(t('ابدأ بتحليل شركتك مجانًا')) ?></a>
    </div>
    <div data-reveal="left" class="min-w-0">
      <div class="ai-win">
        <div class="ai-bar"><i></i><i></i><i></i><span><?= e(t('محادثة مع مساعدك')) ?></span></div>
        <div class="p-5 space-y-4 text-sm">
          <div class="ai-me"><?= e(t('ما أهم 3 منافسات تناسبنا هذا الأسبوع؟ ومن العملاء الذين يجب أن أتصل بهم اليوم؟')) ?></div>
          <div class="ai-bot">
            <div class="ai-tool"><?= $ic('M3 21h18M5 21V10m14 11V10M9 21v-6h6v6M2 10l10-6 10 6z', 'w-3.5 h-3.5') ?><?= e(sprintf(t('قرأ %s منافسة مفتوحة'), number_format(max($amN, 2000)))) ?></div>
            <div class="ai-tool"><?= $ic('M17 20h5v-2a4 4 0 00-5-3.87M9 20H4v-2a4 4 0 015-3.87m6-4a4 4 0 11-8 0 4 4 0 018 0z', 'w-3.5 h-3.5') ?><?= e(t('راجع 184 عميلًا في مسار المبيعات')) ?></div>
            <p class="mt-3"><?= e(t('3 منافسات تطابق نشاطكم، أقربها يُغلق بعد 6 أيام. و4 عملاء طلبوا عرض سعر ولم يتابعهم أحد منذ أسبوع، جهّزت لك رسالة لكل واحد منهم.')) ?></p>
            <div class="mt-3 flex flex-wrap gap-2"><span class="ai-act"><?= e(t('أرسل الرسائل')) ?></span><span class="ai-act"><?= e(t('أضفها لطابور المكالمات')) ?></span></div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- شعارات متحركة -->
<section class="logos">
  <div class="max-w-6xl mx-auto px-4 py-7 flex items-center gap-4">
    <span class="shrink-0 font-semibold text-sm"><?= e(t('يعمل مع')) ?></span>
    <div class="relative flex-1 overflow-hidden" style="-webkit-mask-image:linear-gradient(90deg,transparent,#000 8%,#000 92%,transparent);mask-image:linear-gradient(90deg,transparent,#000 8%,#000 92%,transparent)">
      <div class="marq py-1 text-sm">
        <?php for ($k = 0; $k < 2; $k++): foreach ([t('منصة اعتماد'), 'Facebook', 'Instagram', 'TikTok', 'LinkedIn', 'X', 'YouTube', t('واتساب'), 'Google Business', 'Apollo', 'Meta Ads', 'Claude', 'ChatGPT'] as $s): ?><span class="whitespace-nowrap font-medium transition-colors hover:text-brand-600"><?= e($s) ?></span><?php endforeach; endfor; ?>
      </div>
    </div>
  </div>
</section>

<!-- ============ محادثة حيّة (الوكيل الذكي) ============ -->
<section id="live" class="chat-wrap border-b border-ink-100 scroll-mt-20">
  <div class="max-w-6xl mx-auto px-4 py-20 grid lg:grid-cols-2 gap-12 items-center">
    <div data-reveal="right">
      <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-brand-50 text-brand-700 text-xs font-semibold px-3 py-1"><span class="w-1.5 h-1.5 rounded-full bg-lime-500 pulse"></span><?= e(t('شغّال الآن')) ?></span>
      <h2 class="mt-5 text-3xl sm:text-4xl font-extrabold text-ink-900"><?= e(t('الوكيل الذكي يرد على عميلك… ويحوّله لصفقة')) ?></h2>
      <p class="mt-4 text-ink-600 leading-relaxed"><?= e(t('رسالة على أي قناة تدخل صندوقًا واحدًا، يرد عليها الوكيل من ملف شركتك فقط، ويحوّل للموظف عند الحاجة - وكل محادثة تُسجَّل في ملف العميل.')) ?></p>
      <ul class="mt-6 space-y-3">
        <?php foreach ([[t('رد فوري من ملف شركتك'), t('بلا معلومات مختلقة، وبلغة شركتك.')], [t('تحويل ذكي للموظف'), t('عند الأسئلة الحسّاسة أو طلب عرض سعر.')], [t('تتحوّل لصفقة تلقائيًا'), t('مع إسناد للموظف وتسجيل في ملف العميل.')]] as $b): ?>
          <li class="flex items-start gap-3"><span class="w-7 h-7 rounded-lg bg-lime-100 text-lime-700 grid place-items-center shrink-0 mt-0.5"><?= $ic('M20 6L9 17l-5-5', 'w-4 h-4') ?></span><span><b class="block text-sm font-semibold text-ink-900"><?= e($b[0]) ?></b><span class="block text-sm text-ink-600"><?= e($b[1]) ?></span></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div data-reveal="left" class="min-w-0">
      <div class="rounded-3xl border border-ink-200 bg-white shadow-2xl shadow-brand-900/10 overflow-hidden mx-auto" style="max-width:420px" id="chatDemo">
        <div class="flex items-center gap-3 px-4 py-3 text-white" style="background:linear-gradient(135deg,#0B301E,#078A4C)">
          <span class="w-9 h-9 rounded-full bg-white/15 grid place-items-center"><?= $ic('M21 12a8 8 0 01-11.6 7.1L3 21l1.9-6.4A8 8 0 1121 12z', 'w-4 h-4') ?></span>
          <div class="flex-1 min-w-0"><div class="text-sm font-bold"><?= e(t('صندوق الرسائل الموحّد')) ?></div><div class="text-[11px]" style="color:rgba(255,255,255,.7)"><?= e(t('واتساب · إنستجرام · تيك توك · X')) ?></div></div>
          <span class="inline-flex items-center gap-1 text-[10px]"><span class="w-1.5 h-1.5 rounded-full bg-lime-400 pulse"></span><?= e(t('مباشر')) ?></span>
        </div>
        <div class="p-4 space-y-3" style="background:#F0F4F1;min-height:330px">
          <div class="msg flex justify-start" data-seq="0"><div><span class="block text-[10px] text-ink-400 mb-1 ms-1"><?= e(t('عميل · واتساب')) ?></span><div class="bub bub-in"><?= e(t('السلام عليكم، عندكم توريد أثاث مكاتب لـ50 موظف؟')) ?></div></div></div>
          <div class="typwrap flex justify-end" data-typ="1"><div class="bub bub-out inline-flex items-center gap-2 py-3"><span class="typing inline-flex gap-1"><span></span><span></span><span></span></span></div></div>
          <div class="msg flex justify-end" data-seq="2"><div><span class="block text-[10px] text-ink-400 mb-1 text-end me-1"><?= e(t('الوكيل الذكي')) ?></span><div class="bub bub-out"><?= e(t('وعليكم السلام 👋 أيوه عندنا باقات أثاث مكاتب جاهزة. أرسل لك عرض سعر مطابق لعددكم؟')) ?></div></div></div>
          <div class="msg flex justify-start" data-seq="3"><div><div class="bub bub-in"><?= e(t('أيوه من فضلك')) ?></div></div></div>
          <div class="chip-deal flex justify-center pt-1" data-chip="4"><div class="inline-flex items-center gap-2 rounded-full bg-lime-50 border border-lime-200 text-lime-800 text-xs font-semibold px-3 py-1.5"><?= $ic('M20 6L9 17l-5-5', 'w-4 h-4') ?><?= e(t('تحوّلت لصفقة · عرض 48,000 ﷼ · أُسندت لأحمد')) ?></div></div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ============ أرقام المنصة ============ -->
<section class="max-w-6xl mx-auto px-4 pt-20">
  <div data-reveal class="grid grid-cols-2 lg:grid-cols-4 gap-6 text-center">
    <?php foreach ($stats as $si => $st): ?>
      <div data-reveal data-reveal-delay="<?= $si * 90 ?>" class="rounded-3xl border border-ink-100 bg-ink-50/60 p-6">
        <div class="text-4xl sm:text-5xl font-extrabold tracking-tight text-brand-600"><span class="lp-count" data-to="<?= $st[0] ?>"<?= $st[0] >= 1000 ? ' data-format="comma"' : '' ?>><?= $st[0] >= 1000 ? number_format($st[0]) : $st[0] ?></span><?= $st[1] ?></div>
        <div class="mt-2 text-sm text-ink-600"><?= e($st[2]) ?></div>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<!-- ============ المزايا (تبويبات + كروت tilt/spotlight) ============ -->
<section id="features" class="scroll-mt-20 sx-wrap">
  <div data-reveal class="text-center max-w-2xl mx-auto px-4 pt-20"><h2 class="text-3xl sm:text-4xl font-extrabold text-ink-900"><?= e(t('كل خدمات شركتك في منصة واحدة')) ?></h2><p class="mt-3 text-ink-600"><?= e(t('من أول فرصة إلى المحتوى والنشر والتواصل والنتائج، دون التنقل بين أدوات متفرقة.')) ?></p>
    <div class="sx-jump mt-6" id="sxTabs" role="tablist"><?php foreach ($groups as $gi => $g): ?><a href="#sx-<?= $gi ?>" role="tab" data-sx="<?= $gi ?>"<?= $gi ? '' : ' class="on" aria-selected="true"' ?>><?= $ic($g[0], 'w-4 h-4') ?><?= e($g[1]) ?></a><?php endforeach; ?></div></div>
<?php
$sx = [
  [t('لا تنتظر العميل. اعرف من يحتاجك الآن'), t('منافسات حكومية وشركات تُظهر إشارات شراء وصنّاع قرار بأرقامهم، كلها مطابقة لنشاطك وتصل إليك كل صباح قبل منافسيك.'), '#078A4C', '#0CD273'],
  [t('محتوى يبيع، بصوت شركتك، في دقائق'), t('منشورات وإعلانات وصور وفيديو تُكتب من ملف شركتك الحقيقي، فلا عبارات عامة ولا معلومات مختلقة.'), '#078A4C', '#0CD273'],
  [t('انشر في كل مكان من شاشة واحدة'), t('تسع منصات وتقويم واحد وحملات ميتا بميزانيات تحت السيطرة، مع موافقة المدير قبل أن يخرج أي شيء باسم شركتك.'), '#ea580c', '#f59e0b'],
  [t('لا رسالة تضيع، ولا عميل ينتظر'), t('واتساب وإنستجرام وفيسبوك والتعليقات وتقييمات جوجل والمكالمات في صندوق واحد، ووكيل ذكي يرد فورًا من ملف شركتك.'), '#147A4D', '#0CD273'],
  [t('اعرف ما الذي يجلب المال فعلًا'), t('من أي منشور جاء العميل، وكم كلّف، ومن في فريقك يغلق الصفقات. أرقام واضحة بدل التخمين.'), '#078A4C', '#078A4C'],
  [t('أساس متين لشركة تكبر'), t('منصة تقرأ موقعك وملفاتك كلها، وصلاحيات دقيقة لكل موظف، وأكثر من شركة في حساب واحد، وClaude وChatGPT متصلان ببياناتك.'), '#2C3A33', '#078A4C'],
];
$mock = function ($i) use ($ic) {
  $r = function ($a, $b, $c = '') { return '<div class="mk-row"><span class="mk-dot"></span><div class="min-w-0 flex-1"><b>' . e($a) . '</b><small>' . e($b) . '</small></div>' . ($c !== '' ? '<em>' . e($c) . '</em>' : '') . '</div>'; };
  switch ($i) {
    case 0: return '<div class="mk-t">' . e(t('فرص اليوم')) . '</div>' . $r(t('توريد أجهزة شبكات - وزارة'), t('يغلق بعد 6 أيام'), '92%') . $r(t('شركة لوجستيات توظّف 12 مندوبًا'), t('إشارة شراء جديدة'), '87%') . $r(t('مدير المشتريات - مجموعة صناعية'), t('رقم مباشر متاح'), '81%');
    case 1: return '<div class="mk-t">' . e(t('منشور جديد')) . '</div><div class="mk-img"></div><div class="mk-l w-90"></div><div class="mk-l w-75"></div><div class="mk-l w-50"></div><div class="mk-tags"><span>' . e(t('بهوية شركتك')) . '</span><span>' . e(t('دون مبالغات')) . '</span></div>';
    case 2: $d=''; foreach ([['FB',1],['IG',2],['in',0],['TT',3],['X',1],['YT',2],['G',0]] as $k=>$x) $d.='<div class="mk-day"><small>'.($k+1).'</small>'.str_repeat('<i class="c'.$x[1].'">'.$x[0].'</i>',1+($k%2)).'</div>'; return '<div class="mk-t">' . e(t('أسبوع النشر')) . '</div><div class="mk-cal">'.$d.'</div><div class="mk-kpi"><div><b>4.2x</b><small>'.e(t('عائد الإعلانات')).'</small></div><div><b>63</b><small>'.e(t('منشورًا مجدولًا')).'</small></div></div>';
    case 3: return '<div class="mk-t">' . e(t('صندوق الرسائل')) . '</div>' . $r(t('واتساب · أحمد'), t('كم سعر الباقة السنوية؟'), t('رُدّ تلقائيًا')) . $r(t('إنستجرام · سارة'), t('هل يوجد توصيل للرياض؟'), t('رُدّ تلقائيًا')) . $r(t('تقييم جوجل ★★★★★'), t('خدمة ممتازة وسرعة في التنفيذ'), t('جديد'));
    case 4: $bars=''; foreach ([38,52,45,68,61,80,92] as $h) $bars.='<i style="height:'.$h.'%"></i>'; return '<div class="mk-t">' . e(t('أداء الشهر')) . '</div><div class="mk-bars">'.$bars.'</div><div class="mk-kpi"><div><b>+38%</b><small>'.e(t('عملاء جدد')).'</small></div><div><b>27%</b><small>'.e(t('نسبة الإغلاق')).'</small></div></div>';
    default: return '<div class="mk-t">' . e(t('الفريق والصلاحيات')) . '</div>' . $r(t('المدير'), t('كل الصلاحيات'), '') . $r(t('المبيعات'), t('العملاء والمنافسات فقط'), '') . $r(t('التسويق'), t('المحتوى والنشر بموافقة'), '') . '<div class="mk-tags"><span>Claude</span><span>ChatGPT</span><span>' . e(t('10,000 صفحة')) . '</span></div>';
  }
};
foreach ($groups as $gi => $g): $x = $sx[$gi]; ?>
  <div id="sx-<?= $gi ?>" role="tabpanel" class="sx scroll-mt-20<?= $gi % 2 ? ' sx-alt' : '' ?><?= $gi ? '' : ' on' ?>" style="--c1:<?= $x[2] ?>;--c2:<?= $x[3] ?>">
    <div class="max-w-6xl mx-auto px-4 sx-in">
      <div data-reveal class="min-w-0">
        <span class="sx-eye"><?= $ic($g[0], 'w-4 h-4') ?><?= e($g[1]) ?> · <?= count($g[2]) ?></span>
        <h2 class="sx-h"><?= e($x[0]) ?></h2>
        <p class="sx-p"><?= e($x[1]) ?></p>
        <div class="sx-list"><?php foreach ($g[2] as $f): ?><div><span class="sx-ic"><?= $ic($f[0], 'w-4 h-4') ?></span><div><b><?= e($f[1]) ?></b><small><?= e($f[2]) ?></small></div></div><?php endforeach; ?></div>
      </div>
      <div data-reveal class="sx-vis"><div class="sx-glow"></div><div class="mk"><?= $mock($gi) ?></div></div>
    </div>
  </div>
<?php endforeach; ?>
</section>

<!-- ============ المخطّط الدائري ============ -->
<section class="relative overflow-hidden border-y border-ink-100 bg-white">
  <div class="absolute inset-0 opacity-50" style="background-image:radial-gradient(circle at 1px 1px,rgba(148,184,166,.18) 1px,transparent 0);background-size:22px 22px"></div>
  <div class="relative max-w-6xl mx-auto px-4 py-20 grid lg:grid-cols-2 gap-12 items-center">
    <div data-reveal="right">
      <span class="inline-flex items-center gap-2 rounded-full border border-brand-200 bg-brand-50 text-brand-700 text-xs font-semibold px-3 py-1"><?= e(t('منظومة واحدة')) ?></span>
      <h2 class="mt-5 text-3xl font-extrabold text-ink-900"><?= e(t('ستة أقسام تدور حول مركز واحد: شركتك')) ?></h2>
      <p class="mt-4 text-ink-600 leading-relaxed"><?= e(t('كل قسم يغذّي الباقي من نفس ملف الشركة ونفس البيانات: الفرص تتحوّل لعملاء، والعملاء لمحتوى ونشر، والنشر لرسائل ونتائج - بلا نسخ ولصق بين أدوات متفرقة.')) ?></p>
      <ul class="mt-6 grid sm:grid-cols-2 gap-3">
        <?php foreach ($groups as $g): ?>
          <li class="flex items-center gap-3 text-sm text-ink-700"><span class="w-8 h-8 rounded-xl bg-brand-50 text-brand-600 grid place-items-center shrink-0"><?= $ic($g[0], 'w-4 h-4') ?></span><b class="font-semibold"><?= e($g[1]) ?></b></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <div data-reveal="left" class="diag min-w-0">
      <svg viewBox="0 0 600 410" class="w-full h-auto" role="img" aria-label="<?= e(t('مخطط الأقسام حول المنصة')) ?>">
        <defs>
          <linearGradient id="lpHub" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#078A4C"/><stop offset="1" stop-color="#0CD273"/></linearGradient>
          <radialGradient id="lpNode" cx=".5" cy=".4" r=".7"><stop offset="0" stop-color="#EAFBF2"/><stop offset="1" stop-color="#CFF6E1"/></radialGradient>
        </defs>
        <?php foreach ($diag as $di => $d): ?>
          <line class="spoke" x1="<?= $cx ?>" y1="<?= $cy ?>" x2="<?= $d[0] ?>" y2="<?= $d[1] ?>" pathLength="1" stroke-dasharray="1" stroke="#A0ECC3" stroke-width="2" stroke-linecap="round" style="transition-delay:<?= $di * 90 ?>ms"></line>
        <?php endforeach; ?>
        <g class="hub"><circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="50" fill="url(#lpHub)"/><circle cx="<?= $cx ?>" cy="<?= $cy ?>" r="50" fill="none" stroke="#fff" stroke-opacity=".5" stroke-width="2"/><?php $hubW = preg_split('/\s+/', trim(t('شركتك'))); ?><text x="<?= $cx ?>" y="<?= $cy + (count($hubW) > 1 ? -2 : 6) ?>" text-anchor="middle" fill="#fff" font-size="<?= count($hubW) > 1 ? 14 : 17 ?>" font-weight="800"><?php foreach ($hubW as $wi => $w): ?><tspan x="<?= $cx ?>"<?= $wi ? ' dy="16"' : '' ?>><?= e($w) ?></tspan><?php endforeach; ?></text></g>
        <?php foreach ($diag as $di => $d): $ly = $d[1] <= $cy ? $d[1] + 52 : $d[1] - 44; ?>
          <g class="node" style="transition-delay:<?= $di * 90 + 420 ?>ms">
            <circle cx="<?= $d[0] ?>" cy="<?= $d[1] ?>" r="34" fill="url(#lpNode)" stroke="#C3FADE" stroke-width="1.5"/>
            <svg x="<?= $d[0] - 15 ?>" y="<?= $d[1] - 15 ?>" width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#078A4C" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="<?= $d[2] ?>"/></svg>
            <text class="nlabel" x="<?= $d[0] ?>" y="<?= $ly ?>" text-anchor="middle"><?= e($d[3]) ?></text>
          </g>
        <?php endforeach; ?>
      </svg>
    </div>
  </div>
</section>

<!-- ============ منصة واحدة تغني عن أدوات ============ -->
<section class="max-w-6xl mx-auto px-4 py-20">
  <div data-reveal class="text-center max-w-2xl mx-auto">
    <h2 class="text-3xl sm:text-4xl font-extrabold text-ink-900"><?= e(t('منصّة واحدة تغني عن أدوات كثيرة')) ?></h2>
    <p class="mt-3 text-ink-600"><?= e(t('بدل اشتراكات متفرّقة لا تتكلّم مع بعضها - كل شيء في مكان واحد، بنفس البيانات والفريق.')) ?></p>
  </div>
  <div class="mt-10 flex flex-col lg:flex-row gap-6 items-center">
    <div data-reveal class="flex flex-wrap gap-2.5 justify-center lg:justify-start lg:flex-1">
      <?php foreach ($replaces as $ri => $rp): ?>
        <span data-reveal data-reveal-delay="<?= $ri * 45 ?>" class="strike inline-flex items-center rounded-xl border border-ink-200 bg-ink-50 px-3.5 py-2 text-sm font-medium text-ink-600"><?= e($rp) ?></span>
      <?php endforeach; ?>
    </div>
    <div data-reveal data-reveal-delay="200" class="arrow hidden lg:flex items-center justify-center text-brand-400 shrink-0"><?= $ic('M5 12h14M13 6l6 6-6 6', 'w-9 h-9') ?></div>
    <div data-reveal="scale" data-reveal-delay="300" class="card rounded-3xl p-6 text-center text-white shadow-2xl shadow-brand-900/20 mx-auto" data-tilt style="background:linear-gradient(135deg,#078A4C,#0CD273)">
      <span class="cic inline-grid w-14 h-14 rounded-2xl bg-white/15 place-items-center mx-auto mb-3"><?= $ic('M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z', 'w-7 h-7') ?></span>
      <div class="text-xl font-extrabold"><?= e($siteName) ?></div>
      <div class="mt-1 text-sm" style="color:rgba(255,255,255,.85)"><?= e(t('اشتراك واحد · حساب واحد')) ?></div>
    </div>
  </div>
</section>

<!-- ============ كيف يعمل (خط تقدّم مربوط بالتمرير) ============ -->
<section id="how" class="bg-ink-50/60 border-y border-ink-100 scroll-mt-20">
  <div class="max-w-6xl mx-auto px-4 py-20">
    <div data-reveal class="text-center max-w-2xl mx-auto"><h2 class="text-3xl sm:text-4xl font-extrabold text-ink-900"><?= e(t('كيف يعمل')) ?></h2><p class="mt-3 text-ink-600"><?= e(t('من رابط موقعك لأول فرصة بيع في دقائق.')) ?></p></div>
    <div class="relative mt-14" id="stepsBox">
      <div class="steps-line hidden lg:block"><i id="stepsFill"></i></div>
      <ol class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5 lg:pt-8">
        <?php foreach ($steps as $i => $s): ?>
          <li data-reveal data-reveal-delay="<?= $i * 90 ?>" class="step card relative rounded-3xl bg-white border border-ink-200 p-6" data-tilt><span class="step-dot w-11 h-11 rounded-full bg-gradient-to-br from-brand-600 to-cyan-500 text-white font-bold grid place-items-center"><?= $i + 1 ?></span>
            <h3 class="mt-4 font-bold text-ink-900"><?= e($s[0]) ?></h3><p class="mt-2 text-sm text-ink-600 leading-relaxed"><?= e($s[1]) ?></p></li>
        <?php endforeach; ?>
      </ol>
    </div>
  </div>
</section>

<!-- ============ FAQ ============ -->
<section id="faq" class="max-w-3xl mx-auto px-4 py-20 scroll-mt-20">
  <h2 data-reveal class="text-3xl sm:text-4xl font-extrabold text-center text-ink-900"><?= e(t('الأسئلة الشائعة')) ?></h2>
  <div class="mt-10 space-y-3">
    <?php foreach ($faq as $qi => $q): ?>
      <details data-reveal data-reveal-delay="<?= $qi * 55 ?>" class="faq rounded-2xl border border-ink-200 bg-white px-5 py-4 transition-colors hover:border-brand-200"><summary class="cursor-pointer list-none flex items-center gap-3 font-semibold text-ink-900"><span class="flex-1"><?= e($q[0]) ?></span><span class="chev transition text-ink-400"><?= $ic('M6 9l6 6 6-6', 'w-5 h-5') ?></span></summary><div class="ans"><div><p class="mt-3 text-sm text-ink-600 leading-relaxed"><?= e($q[1]) ?></p></div></div></details>
    <?php endforeach; ?>
  </div>
</section>

<!-- ============ CTA أخير = نفس الفورم (آخر فرصة في الفانل) ============ -->
<section class="max-w-6xl mx-auto px-4 pb-20">
  <div data-reveal class="cta rounded-[2rem] p-8 sm:p-14 text-center relative" id="ctaBox" style="color:#fff">
    <div class="absolute inset-0 opacity-20" style="background-image:radial-gradient(circle at 1px 1px,rgba(255,255,255,.4) 1px,transparent 0);background-size:22px 22px"></div>
    <h2 class="relative text-3xl sm:text-5xl font-extrabold"><?= e(t('منافسك بيقدّم على منافسات النهارده')) ?></h2>
    <p class="relative mt-4 max-w-xl mx-auto text-lg" style="color:rgba(255,255,255,.88)"><?= e(t('اعرف إيه المفتوح في مجالك ومين ممكن يشتري منك، في دقيقة ومجانًا.')) ?></p>
    <form method="post" action="/grow" enctype="multipart/form-data" class="relative mt-8 max-w-xl mx-auto flex flex-col sm:flex-row gap-2 rounded-2xl p-2" style="background:rgba(255,255,255,.14)">
      <?= csrf_field() ?><input type="hidden" name="l" value="<?= $lgDef ?>"><input type="hidden" name="c" value="SA">
      <input name="u" required dir="ltr" inputmode="url" placeholder="yourcompany.com" aria-label="<?= e(t('رابط موقع شركتك')) ?>" class="flex-1 min-w-0 rounded-xl px-4 py-3.5 text-ink-900 bg-white border-0">
      <button class="btn-shine mag rounded-xl font-bold px-6 py-3.5 whitespace-nowrap" style="background:#fff;color:#078A4C"><?= e(t('حلّل شركتي مجانًا')) ?> <?= lang() === 'ar' ? '←' : '→' ?></button>
    </form>
    <?php if ($canReg): ?><a href="<?= e(url('register')) ?>" class="relative mt-5 inline-block text-sm underline underline-offset-4" style="color:rgba(255,255,255,.85)"><?= e(t('أو افتح حسابك مباشرة')) ?></a><?php endif; ?>
  </div>
</section>

<footer class="lp-foot">
  <div class="max-w-6xl mx-auto px-4 pt-12 pb-8">
    <div class="lp-foot-g">
      <div class="lp-foot-b"><a href="<?= e(url('home')) ?>" class="flex items-center gap-2 font-bold text-ink-900"><span class="w-9 h-9 rounded-xl bg-brand-600 text-white grid place-items-center"><?= e(mb_substr($siteName, 0, 1)) ?></span><?= e($siteName) ?></a>
        <p class="mt-3 text-sm leading-relaxed text-ink-600 max-w-xs"><?= e(t('منصة واحدة للفرص والعملاء والمحتوى والنشر والتواصل والنتائج.')) ?></p></div>
      <div><h3><?= e(t('المنصة')) ?></h3><ul><li><a href="#features"><?= e(t('المزايا')) ?></a></li><li><a href="#ai">Claude · ChatGPT</a></li><li><a href="#how"><?= e(t('كيف يعمل')) ?></a></li><li><a href="#faq"><?= e(t('الأسئلة الشائعة')) ?></a></li></ul></div>
      <div><h3><?= e(t('ابدأ مجانًا')) ?></h3><ul><li><a href="#start"><?= e(t('حلّل شركتي مجانًا')) ?></a></li><li><a href="#free"><?= e(t('ماذا يتضمن التحليل؟')) ?></a></li><li><a href="#hero-map"><?= e(t('خريطة المنافسات المفتوحة')) ?></a></li></ul></div>
      <div><h3><?= e(t('الحساب')) ?></h3><ul><li><a href="<?= e(url('login')) ?>"><?= e(t('دخول')) ?></a></li><?php if ($canReg): ?><li><a href="<?= e(url('register')) ?>"><?= e(t('سجّل الآن')) ?></a></li><?php endif; ?><li><a href="<?= e(url('forgot')) ?>"><?= e(t('نسيت كلمة المرور؟')) ?></a></li></ul></div>
    </div>
    <div class="lp-foot-e"><span>© <?= date('Y') ?> <?= e($siteName) ?></span><span class="ms-auto flex gap-2"><?= pref_switch() ?></span></div>
  </div>
</footer>

<button class="totop w-11 h-11 rounded-full text-white grid place-items-center shadow-xl" id="toTop" aria-label="<?= e(t('للأعلى')) ?>" style="background:linear-gradient(135deg,#078A4C,#0CD273)"><?= $ic('M12 19V5M5 12l7-7 7 7', 'w-5 h-5') ?></button>

<script>
(function () {
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion:reduce)').matches;
  var raf = requestAnimationFrame, doc = document;
  function $all(s, r) { return Array.prototype.slice.call((r || doc).querySelectorAll(s)); }

  /* ---- 1) ظهور عند التمرير + تتابع ---- */
  var reveals = $all('[data-reveal]');
  if (reduce || !('IntersectionObserver' in window)) { reveals.forEach(function (el) { el.classList.add('in'); }); }
  else {
    var ro = new IntersectionObserver(function (es) {
      es.forEach(function (en) { if (!en.isIntersecting) return; var el = en.target, d = +(el.getAttribute('data-reveal-delay') || 0); setTimeout(function () { el.classList.add('in'); }, d); ro.unobserve(el); });
    }, { threshold: 0.12, rootMargin: '0px 0px -7% 0px' });
    reveals.forEach(function (el) { ro.observe(el); });
  }

  /* ---- تبويبات المزايا على الشاشات الكبيرة (على الجوال تبقى الأقسام متتالية) ---- */
  (function () {
    var wrap = doc.getElementById('features'), tabs = $all('#sxTabs a');
    if (!wrap || !tabs.length) return; wrap.classList.add('sx-tabbed');
    function show(i) { tabs.forEach(function (a) { var on = a.getAttribute('data-sx') === String(i); a.classList.toggle('on', on); a.setAttribute('aria-selected', on ? 'true' : 'false'); }); $all('.sx', wrap).forEach(function (p) { p.classList.toggle('on', p.id === 'sx-' + i); }); }
    tabs.forEach(function (a) { a.addEventListener('click', function (e) { e.preventDefault(); show(a.getAttribute('data-sx')); if (a.scrollIntoView) a.scrollIntoView({ block: 'nearest', inline: 'center', behavior: reduce ? 'auto' : 'smooth' }); }); });
    $all('a[href^="#sx-"]').forEach(function (a) { if (a.hasAttribute('data-sx')) return; a.addEventListener('click', function (e) { e.preventDefault(); show(a.getAttribute('href').slice(4)); wrap.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth' }); }); });
    var m = /^#sx-(\d)$/.exec(location.hash); if (m) show(m[1]);
  })();

  /* ---- 2) عدّادات ---- */
  function fmt(el, n) { return el.getAttribute('data-format') === 'comma' ? n.toLocaleString('en-US') : String(n); }
  function count(el) { var to = +(el.getAttribute('data-to') || 0), dur = 1300, t0 = null; if (reduce) { el.textContent = fmt(el, to); return; } function tk(ts) { if (t0 === null) t0 = ts; var p = Math.min((ts - t0) / dur, 1), e = 1 - Math.pow(1 - p, 3); el.textContent = fmt(el, Math.round(to * e)); if (p < 1) raf(tk); } raf(tk); }
  /* ---- 3) أعمدة المخطط ---- */
  function bars(root) { $all('.bar', root).forEach(function (b) { b.style.height = (b.getAttribute('data-h') || 40) + '%'; }); }
  var once = new WeakSet();
  if ('IntersectionObserver' in window) {
    var io2 = new IntersectionObserver(function (es) {
      es.forEach(function (en) { if (!en.isIntersecting || once.has(en.target)) return; once.add(en.target); var el = en.target; if (el.classList.contains('lp-count')) count(el); else bars(el); });
    }, { threshold: 0.5 });
    $all('.lp-count').forEach(function (el) { io2.observe(el); });
    $all('.tilt, .glass').forEach(function (el) { if ($all('.bar', el).length) io2.observe(el); });
    $all('.card').forEach(function (el) { if ($all('.bar', el).length) io2.observe(el); });
  } else { $all('.lp-count').forEach(count); bars(doc); }

  /* ---- 4) rotator الكلمات ---- */
  (function () {
    var host = doc.querySelector('.rot'); if (!host) return;
    var words = []; try { words = JSON.parse(host.getAttribute('data-rotate') || '[]'); } catch (e) {}
    if (!words.length) return;
    words.forEach(function (w, i) { var s = doc.createElement('span'); s.textContent = w; if (i === 0) s.className = 'on'; host.appendChild(s); });
    if (reduce) return;
    var items = $all('span', host), i = 0;
    setInterval(function () { var cur = items[i], nx = items[(i + 1) % items.length]; cur.className = 'off'; nx.className = 'on'; i = (i + 1) % items.length; }, 2300);
  })();

  /* ---- 5) شريط التقدّم + هيدر يصغّر + زر للأعلى ---- */
  var prog = doc.getElementById('lpProg'), head = doc.querySelector('.lp-head'), toTop = doc.getElementById('toTop');
  function onScroll() {
    var h = doc.documentElement, max = h.scrollHeight - h.clientHeight, y = h.scrollTop || doc.body.scrollTop;
    if (prog) prog.style.width = (max > 0 ? (y / max) * 100 : 0) + '%';
    if (head) head.classList.toggle('shrunk', y > 24);
    if (toTop) toTop.classList.toggle('on', y > 600);
    stepsProgress(y);
  }
  if (toTop) toTop.addEventListener('click', function () { window.scrollTo({ top: 0, behavior: reduce ? 'auto' : 'smooth' }); });

  /* ---- 6) خط تقدّم خطوات "كيف يعمل" مربوط بالتمرير ---- */
  var stepsBox = doc.getElementById('stepsBox'), stepsFill = doc.getElementById('stepsFill'), stepEls = $all('.step');
  function stepsProgress() {
    if (!stepsBox || !stepsFill) return;
    var r = stepsBox.getBoundingClientRect(), vh = window.innerHeight;
    var p = Math.max(0, Math.min(1, (vh * 0.75 - r.top) / (r.height * 0.7)));
    stepsFill.style.width = (p * 100) + '%';
    stepEls.forEach(function (s, i) { s.classList.toggle('on', p >= (i + 0.5) / stepEls.length); });
  }

  /* ---- 7) 3D tilt ---- */
  if (!reduce) $all('[data-tilt]').forEach(function (el) {
    el.addEventListener('mousemove', function (e) {
      var r = el.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
      el.style.transform = 'perspective(1000px) rotateX(' + (-y * 7) + 'deg) rotateY(' + (x * 9) + 'deg)';
    });
    el.addEventListener('mouseleave', function () { el.style.transform = ''; });
  });
  /* ---- 8) spotlight داخل الكروت ---- */
  if (!reduce) $all('[data-spotlight], .card').forEach(function (el) {
    el.addEventListener('mousemove', function (e) { var r = el.getBoundingClientRect(); el.style.setProperty('--mx', (e.clientX - r.left) + 'px'); el.style.setProperty('--my', (e.clientY - r.top) + 'px'); });
  });
  /* ---- 9) أزرار مغناطيسية ---- */
  if (!reduce) $all('.mag').forEach(function (el) {
    el.addEventListener('mousemove', function (e) { var r = el.getBoundingClientRect(); el.style.transform = 'translate(' + ((e.clientX - r.left) / r.width - .5) * 10 + 'px,' + ((e.clientY - r.top) / r.height - .5) * 10 + 'px)'; });
    el.addEventListener('mouseleave', function () { el.style.transform = ''; });
  });

  /* ---- 10) parallax بالماوس (الهيرو) + توهّج يتبع المؤشر ---- */
  var hero = doc.getElementById('hero'), spot = doc.getElementById('heroSpot'), players = $all('[data-parallax]');
  if (hero && !reduce) hero.addEventListener('mousemove', function (e) {
    var r = hero.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - .5, y = (e.clientY - r.top) / r.height - .5;
    if (spot) { spot.style.setProperty('--mx', (e.clientX - r.left) + 'px'); spot.style.setProperty('--my', (e.clientY - r.top) + 'px'); }
    players.forEach(function (p) { var d = +(p.getAttribute('data-parallax') || 0); p.style.transform = 'translate(' + (x * d) + 'px,' + (y * d) + 'px)'; });
  });

  /* ---- 11) تبويبات بمؤشّر منزلق ---- */
  (function () {
    var tabs = $all('[data-lpt]'), panes = $all('[data-lpp]'), ind = doc.getElementById('tabInd');
    function moveInd(btn) { if (!ind || !btn) return; ind.style.width = btn.offsetWidth + 'px'; ind.style.transform = 'translateX(' + (btn.offsetLeft) + 'px)'; }
    function on(k, btn) {
      tabs.forEach(function (t) { var a = t.dataset.lpt === k; t.setAttribute('aria-selected', a); t.className = 'lp-tab relative z-10 inline-flex items-center gap-2 rounded-full px-4 py-2 text-sm font-semibold transition ' + (a ? 'text-[#fff]' : 'text-ink-700 hover:text-brand-600'); });
      panes.forEach(function (p) { p.classList.toggle('hidden', p.dataset.lpp !== k); });
      moveInd(btn);
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { on(t.dataset.lpt, t); }); });
    if (tabs[0]) { on('0', tabs[0]); setTimeout(function () { moveInd(tabs[0]); }, 60); }
    window.addEventListener('resize', function () { var a = tabs.filter(function (t) { return t.getAttribute('aria-selected') === 'true'; })[0]; moveInd(a); });
  })();

  /* ---- 12) sparkles على الـCTA عند الـhover ---- */
  var cta = doc.getElementById('ctaBox');
  if (cta && !reduce) cta.addEventListener('mouseenter', function () {
    for (var i = 0; i < 10; i++) (function (i) {
      var s = doc.createElement('span'); s.className = 'spark'; s.style.left = (20 + Math.random() * 60) + '%'; s.style.top = (20 + Math.random() * 60) + '%';
      cta.appendChild(s);
      var dx = (Math.random() - .5) * 80, dy = -30 - Math.random() * 60;
      s.animate([{ opacity: 1, transform: 'translate(0,0) scale(1)' }, { opacity: 0, transform: 'translate(' + dx + 'px,' + dy + 'px) scale(0)' }], { duration: 700 + Math.random() * 300, easing: 'cubic-bezier(.22,1,.36,1)' }).onfinish = function () { s.remove(); };
    })(i);
  });

  /* ---- 13) كانفاس شبكة النقاط التفاعلية ---- */
  var cv = doc.querySelector('.lp-net');
  if (cv && !reduce && cv.getContext) {
    var ctx = cv.getContext('2d'), DPR = Math.min(window.devicePixelRatio || 1, 2), W = 0, H = 0, pts = [], mx = -999, my = -999, rid = 0;
    function resize() { var r = cv.getBoundingClientRect(); W = r.width; H = r.height; cv.width = W * DPR; cv.height = H * DPR; ctx.setTransform(DPR, 0, 0, DPR, 0, 0); var n = Math.max(22, Math.min(60, Math.round(W * H / 16000))); pts = []; for (var i = 0; i < n; i++) pts.push({ x: Math.random() * W, y: Math.random() * H, vx: (Math.random() - .5) * .35, vy: (Math.random() - .5) * .35 }); }
    cv.parentNode.addEventListener('mousemove', function (e) { var r = cv.getBoundingClientRect(); mx = e.clientX - r.left; my = e.clientY - r.top; });
    cv.parentNode.addEventListener('mouseleave', function () { mx = my = -999; });
    function frame() {
      ctx.clearRect(0, 0, W, H);
      for (var i = 0; i < pts.length; i++) { var a = pts[i]; a.x += a.vx; a.y += a.vy; if (a.x < 0 || a.x > W) a.vx *= -1; if (a.y < 0 || a.y > H) a.vy *= -1; var ddx = a.x - mx, ddy = a.y - my, dm = ddx * ddx + ddy * ddy; if (dm < 14000) { a.x += ddx / dm * 120; a.y += ddy / dm * 120; }
        for (var j = i + 1; j < pts.length; j++) { var b = pts[j], dx = a.x - b.x, dy = a.y - b.y, d2 = dx * dx + dy * dy; if (d2 < 16000) { ctx.globalAlpha = (1 - d2 / 16000) * .5; ctx.strokeStyle = '#5EDE9B'; ctx.lineWidth = 1; ctx.beginPath(); ctx.moveTo(a.x, a.y); ctx.lineTo(b.x, b.y); ctx.stroke(); } } }
      ctx.globalAlpha = .9; ctx.fillStyle = '#84F5BD'; for (var k = 0; k < pts.length; k++) { ctx.beginPath(); ctx.arc(pts[k].x, pts[k].y, 1.7, 0, 6.283); ctx.fill(); }
      ctx.globalAlpha = 1; rid = raf(frame);
    }
    doc.addEventListener('visibilitychange', function () { if (doc.hidden) cancelAnimationFrame(rid); else rid = raf(frame); });
    var rt; window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(resize, 200); });
    resize(); frame();
  }

  /* ---- 13ب) محادثة الهيرو التفاعلية ---- */
  (function () {
    var box = doc.getElementById('heroChat'); if (!box) return;
    var body = doc.getElementById('hcBody'), chips = doc.getElementById('hcChips'), bar = doc.getElementById('hcBar'), stepEl = doc.getElementById('hcStep');
    var flow = []; try { flow = JSON.parse(box.getAttribute('data-flow') || '[]'); } catch (e) {}
    var total = flow.length + 1, step = 0, answers = [];
    var lblBot = box.getAttribute('data-l-bot'), href = box.getAttribute('data-href');
    function scrollDown() { body.scrollTop = body.scrollHeight; }
    function setProg() { if (stepEl) stepEl.textContent = Math.min(step + 1, total); if (bar) bar.style.width = ((step + 1) / total * 100) + '%'; }
    function botMsg(text, cb) {
      var typ = doc.createElement('div'); typ.className = 'hc-msg hc-bot';
      typ.innerHTML = '<div class="bub inline-flex items-center gap-2 py-3"><span class="typing inline-flex gap-1"><span></span><span></span><span></span></span></div>';
      body.appendChild(typ); scrollDown();
      var wait = reduce ? 0 : 650;
      setTimeout(function () {
        typ.remove();
        var m = doc.createElement('div'); m.className = 'hc-msg hc-bot';
        m.innerHTML = '<div><span class="block text-[10px] mb-1 ms-1" style="color:rgba(226,240,233,.55)">' + lblBot + '</span><div class="bub">' + text + '</div></div>';
        body.appendChild(m); scrollDown(); cb && cb();
      }, wait);
    }
    function youMsg(text) { var m = doc.createElement('div'); m.className = 'hc-msg hc-you'; m.innerHTML = '<div class="bub">' + text + '</div>'; body.appendChild(m); scrollDown(); }
    function esc(s) { var d = doc.createElement('div'); d.textContent = s; return d.innerHTML; }
    function renderChips(opts, onPick) {
      chips.innerHTML = '';
      opts.forEach(function (o, i) { var c = doc.createElement('button'); c.type = 'button'; c.className = 'hc-chip'; c.style.animationDelay = (i * 60) + 'ms'; c.textContent = o; c.addEventListener('click', function () { onPick(o); }); chips.appendChild(c); });
    }
    function ask() {
      setProg();
      if (step >= flow.length) { finish(); return; }
      var cur = flow[step];
      botMsg(esc(cur.q), function () {
        renderChips(cur.a, function (choice) {
          answers.push(choice); youMsg(esc(choice)); chips.innerHTML = ''; step++; setProg(); setTimeout(ask, reduce ? 0 : 450);
        });
      });
    }
    function finish() {
      if (stepEl) stepEl.textContent = total; if (bar) bar.style.width = '100%';
      botMsg(esc(box.getAttribute('data-done')), function () {
        chips.innerHTML = '';
        var a = doc.createElement('a'); a.href = href + (href.indexOf('?') < 0 ? '?' : '&') + 'from=hero';
        a.className = 'btn-shine mag inline-flex items-center gap-2 rounded-xl font-bold px-6 py-3 text-sm text-white shadow-xl';
        a.style.background = 'linear-gradient(90deg,#078A4C,#0CD273)';
        a.innerHTML = esc(box.getAttribute('data-cta')) + '<svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
        chips.appendChild(a);
        if (!reduce) a.addEventListener('mousemove', function (e) { var r = a.getBoundingClientRect(); a.style.transform = 'translate(' + ((e.clientX - r.left) / r.width - .5) * 8 + 'px,' + ((e.clientY - r.top) / r.height - .5) * 8 + 'px)'; });
        a.addEventListener('mouseleave', function () { a.style.transform = ''; });
      });
    }
    // ابدأ عند الظهور
    if ('IntersectionObserver' in window && !reduce) {
      var started = false, io = new IntersectionObserver(function (es) { es.forEach(function (en) { if (en.isIntersecting && !started) { started = true; ask(); } }); }, { threshold: 0.3 });
      io.observe(box);
    } else { ask(); }
  })();

  /* ---- 14) تايم-لاين المحادثة الحيّة ---- */
  (function () {
    var box = doc.getElementById('chatDemo'); if (!box) return;
    var seq = $all('[data-seq]', box), typ = $all('[data-typ]', box), chip = $all('[data-chip]', box);
    function reset() { seq.forEach(function (e) { e.classList.remove('show'); }); typ.forEach(function (e) { e.classList.remove('show'); }); chip.forEach(function (e) { e.classList.remove('show'); }); }
    function showAll() { seq.forEach(function (e) { e.classList.add('show'); }); chip.forEach(function (e) { e.classList.add('show'); }); }
    var timers = [];
    function play() {
      timers.forEach(clearTimeout); timers = []; reset();
      function at(ms, fn) { timers.push(setTimeout(fn, ms)); }
      at(300, function () { seq[0] && seq[0].classList.add('show'); });
      at(1100, function () { typ[0] && typ[0].classList.add('show'); });
      at(2500, function () { typ[0] && typ[0].classList.remove('show'); seq[1] && seq[1].classList.add('show'); });
      at(3400, function () { seq[2] && seq[2].classList.add('show'); });
      at(4300, function () { chip[0] && chip[0].classList.add('show'); });
      at(8000, play); /* إعادة تلقائية */
    }
    if (reduce) { showAll(); return; }
    if ('IntersectionObserver' in window) {
      var started = false;
      var o = new IntersectionObserver(function (es) { es.forEach(function (en) { if (en.isIntersecting && !started) { started = true; play(); } }); }, { threshold: 0.4 });
      o.observe(box);
    } else { play(); }
  })();

  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();
})();
</script>
<script src="assets/app.js?v=<?= asset_v('assets/app.js') ?>" defer></script>
</body>
</html>
