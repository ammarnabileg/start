<?php
/**
 * الأدوار والصلاحيات داخل الشركة.
 * - owner: كل الصلاحيات (ثابت).
 * - r<id>: دور مخصص عمله المالك من صفحة الفريق.
 */

/** كل الصلاحيات المتاحة، متقسمة لمجموعات */
function permission_catalog(): array
{
    return [
        t('إنشاء المحتوى') => [
            'posts.view' => t('عرض المنشورات والتقويم'),
            'posts.create' => t('إنشاء وجدولة منشورات'),
            'posts.manage' => t('تعديل المنشورات وحذفها واعتمادها وإدارة الطابور'),
            'posts.bulk' => t('رفع المنشورات دفعة واحدة'),
            'posts.queue' => t('صفحة طابور النشر ومواعيده'),
            'posts.log' => t('سجل النشر'),
            'content.plan' => t('إنشاء المحتوى ومخزونه'),
            'content.bank' => t('مخزون المحتوى'),
            'content.design' => t('استخدام المصمم'),
            'media.view' => t('عرض مكتبة الوسائط'),
            'media.manage' => t('إدارة ملفات كل الأعضاء في المكتبة والروابط الدائمة'),
        ],
        t('التواصل') => [
            'inbox.reply' => t('قراءة الرسائل والرد عليها'),
            'inbox.manage' => t('أرشفة وحذف المحادثات وإدارة التصنيفات'),
            'comments.reply' => t('قراءة التعليقات والرد عليها'),
            'inbox.stats' => t('تحليلات الرسائل والردود'),
            'automations.manage' => t('إدارة الردود التلقائية والـ Workflows'),
            'automations.flows' => t('مسارات العمل (Workflows)'),
        ],
        t('البريد وMicrosoft') => [
            'mail.use' => t('صفحة البريد'),
            'teams.use' => t('محادثات Teams واجتماعاته'),
            'drive.use' => t('ملفات OneDrive'),
            'copilot.use' => t('المساعد Microsoft Copilot'),
            'ext.use' => t('إضافة المتصفح'),
        ],
        t('العملاء') => [
            'crm.view' => t('عرض الشركات المستهدفة والـ Leads والتعامل مع العملاء بتوعه'),
            'mail.pull' => t('سحب الأشخاص من البريد ومراجعتهم وإضافتهم'),
            'crm.targets' => t('صفحة الشركات المستهدفة'),
            'crm.find' => t('البحث عن شركات وأشخاص جدد'),
            'crm.capture' => t('الإضافة السريعة للعملاء وبطاقات العمل'),
            'crm.quotes' => t('إنشاء عروض الأسعار'),
            'crm.brief' => t('الموجز اليومي'),
            'crm.sources' => t('صفحة المصادر والإعدادات'),
            'crm.export' => t('تصدير بيانات العملاء إلى ملف'),
            'crm.reveal' => t('كشف أرقام وإيميلات الأشخاص (بيخصم كريديت)'),
            'crm.all' => t('عرض عملاء كل الفريق دون تعديلهم'),
            'crm.assign' => t('نقل العملاء بين الفريق والموافقة على طلبات النقل'),
            'crm.manage' => t('إدارة كل الـ Leads وتوزيعها وإعدادات العميل المثالي'),
            'crm.forms' => t('النماذج'),
            'crm.reports' => t('تقارير المبيعات'),
        ],
        t('السوق والمنافسات') => [
            'tenders.view' => t('عرض المنافسات والترسيات ومركز المؤشرات'),
            'tenders.manage' => t('إدارة المنافسات وإعدادات البحث وتوزيعها'),
            'awards.view' => t('ترسيات العقود وملفات الجهات'),
            'market.view' => t('مركز المؤشرات'),
            'competitors.view' => t('عرض المنافسين'),
            'competitors.manage' => t('إضافة المنافسين وتعديل متابعتهم'),
        ],
        t('الموردون والموزعون') => [
            'vendors.view' => t('عرض الموردين والموزعين'),
            'vendors.edit' => t('إضافة الشركات والأشخاص وتعديلهم'),
            'vendors.rfq' => t('إرسال طلبات التسعير واستقبال العروض'),
            'vendors.manage' => t('الاستيراد والتصدير وحذف سجلات الآخرين'),
        ],
        t('الأدوات') => [
            'whatsapp.view' => t('عرض أدوات واتساب'),
            'whatsapp.manage' => t('إرسال الرسائل الجماعية وإدارة القوالب والجهات'),
            'whatsapp.broadcasts' => t('الحملات الجماعية'),
            'whatsapp.templates' => t('قوالب واتساب'),
            'whatsapp.sequences' => t('الرسائل المتتابعة'),
            'whatsapp.contacts' => t('جهات الاتصال'),
            'analytics.view' => t('عرض التحليلات'),
            'reports.client' => t('التقارير وإرسالها'),
            'goals.view' => t('عرض الأهداف'),
            'goals.manage' => t('تحديد الأهداف وتعديلها'),
            'ai.use' => t('استخدام الذكاء الاصطناعي (بيستهلك رصيد المزود)'),
            'ai.pilot' => t('تنفيذ المساعد للخطوات أمام العضو في الصفحة'),
            'ai.voice' => t('المكالمة الصوتية مع المساعد'),
            'ai.images' => t('إنشاء الصور والفيديو بالذكاء الاصطناعي'),
            'ads.view' => t('عرض الإعلانات والحملات'),
            'ads.spend' => t('تشغيل الحملات وتعديل الميزانيات (بيصرف فلوس)'),
            'ads.leads' => t('عملاء الإعلانات'),
            'ads.audiences' => t('جماهير الإعلانات'),
            'gmb.view' => t('عرض Google Business'),
            'gmb.manage' => t('الرد على التقييمات وتعديل بيانات الفرع'),
            'gmb.reviews' => t('صفحة تقييمات Google'),
            'gmb.media' => t('صور فروع Google'),
            'phone.view' => t('عرض الأرقام والرسائل والمكالمات'),
            'phone.spend' => t('شراء الأرقام والاتصال وإرسال SMS (بيصرف فلوس)'),
            'phone.calls' => t('صفحة المكالمات'),
            'phone.sms' => t('صفحة الرسائل النصية SMS'),
        ],
        t('الشركة') => [
            'accounts.view' => t('عرض الحسابات المربوطة'),
            'accounts.manage' => t('ربط وفصل الحسابات'),
            'team.manage' => t('إدارة الفريق والأدوار والدعوات'),
            'integrations.manage' => t('إدارة التكاملات ومفاتيح الـ API'),
            'ai.connect' => t('ربط ChatGPT وClaude بالمنصة'),
            'settings.manage' => t('تعديل إعدادات الشركة'),
            'knowledge.view' => t('عرض قاعدة المعرفة'),
            'knowledge.manage' => t('تعديل قاعدة المعرفة وملفاتها'),
        ],
    ];
}

/** صلاحيات انفصلت عن أقدم منها. الدور المحفوظ قبل الفصل يأخذ الجديدة من أصلها، فلا يفقد أحد وصولًا ولا يكسب زيادة */
const PERM_FROM = ['content.plan' => 'posts.create', 'content.design' => 'posts.create', 'media.view' => 'posts.view', 'media.manage' => 'posts.manage', 'crm.forms' => 'crm.view', 'crm.reports' => 'crm.view',
    'tenders.view' => 'crm.view', 'tenders.manage' => 'crm.manage', 'competitors.view' => 'analytics.view', 'competitors.manage' => 'settings.manage', 'vendors.view' => 'crm.view', 'vendors.edit' => 'crm.view', 'vendors.rfq' => 'crm.view', 'vendors.manage' => 'crm.manage',
    'goals.view' => 'analytics.view', 'goals.manage' => 'settings.manage', 'knowledge.view' => 'ai.use', 'knowledge.manage' => 'settings.manage'];
/** علامة داخل الدور: حُفظ من النموذج الجديد، فما ليس فيه لم يُمنح */
const PERM_MARK = '_v5';
/** أُضيفت بعد علامة _v2: الأدوار المحفوظة بها تأخذ هذه وحدها من أصلها */
const PERM_FROM3 = ['crm.export' => 'crm.view'];
/** وبعد علامة _v3: من يدير العملاء يسحب من بريده، متى فعّلت الشركة الربط بالسحب */
const PERM_FROM4 = ['mail.pull' => 'crm.manage'];
/** وبعد علامة _v4: مزايا كانت مفتوحة مع صلاحيتها الأساسية، أو لكل عضو (*) */
const PERM_FROM5 = ['posts.bulk' => 'posts.create', 'posts.queue' => 'posts.manage', 'posts.log' => 'posts.manage', 'content.bank' => 'content.plan', 'inbox.stats' => 'analytics.view', 'automations.flows' => 'automations.manage', 'crm.targets' => 'crm.view', 'crm.find' => 'crm.view', 'crm.capture' => 'crm.view', 'crm.quotes' => 'crm.view', 'crm.brief' => 'crm.view', 'crm.sources' => 'crm.view', 'awards.view' => 'tenders.view', 'market.view' => 'tenders.view', 'whatsapp.broadcasts' => 'whatsapp.view', 'whatsapp.templates' => 'whatsapp.view', 'whatsapp.sequences' => 'whatsapp.view', 'whatsapp.contacts' => 'whatsapp.view', 'reports.client' => 'analytics.view', 'ads.leads' => 'ads.view', 'ads.audiences' => 'ads.view', 'gmb.reviews' => 'gmb.view', 'gmb.media' => 'gmb.view', 'phone.calls' => 'phone.view', 'phone.sms' => 'phone.view', 'ai.connect' => 'integrations.manage', 'ai.pilot' => 'ai.use', 'ai.voice' => 'ai.use', 'ai.images' => 'ai.use', 'mail.use' => '*', 'teams.use' => '*', 'drive.use' => '*', 'copilot.use' => '*', 'ext.use' => '*'];
/** صفحات لها صلاحية خاصة فوق صلاحيتها الأساسية: تلزم الاثنتان */
const PERM_PAGE = ['bulk' => 'posts.bulk', 'queue' => 'posts.queue', 'post_log' => 'posts.log', 'content_bank' => 'content.bank', 'inbox_analytics' => 'inbox.stats', 'workflows' => 'automations.flows', 'crm' => 'crm.targets', 'crm_find' => 'crm.find', 'crm_capture' => 'crm.capture', 'quote' => 'crm.quotes', 'crm_brief' => 'crm.brief', 'crm_settings' => 'crm.sources', 'tender_awards' => 'awards.view', 'market_party' => 'awards.view', 'market_index' => 'market.view', 'broadcasts' => 'whatsapp.broadcasts', 'wa_templates' => 'whatsapp.templates', 'sequences' => 'whatsapp.sequences', 'contacts' => 'whatsapp.contacts', 'reports' => 'reports.client', 'report_print' => 'reports.client', 'leads' => 'ads.leads', 'ad_audiences' => 'ads.audiences', 'gmb_reviews' => 'gmb.reviews', 'gmb_media' => 'gmb.media', 'calls' => 'phone.calls', 'sms' => 'phone.sms', 'sms_mine' => 'phone.sms', 'connect_ai' => 'ai.connect', 'mail' => 'mail.use', 'ms_teams' => 'teams.use', 'ms_drive' => 'drive.use', 'ms_copilot' => 'copilot.use'];
/** صلاحية لا معنى لها دون غيرها: تُمنح معها دائمًا */
const PERM_WITH = ['crm.manage' => ['crm.all', 'crm.assign'], 'crm.assign' => ['crm.all']];
function perms_norm($raw): array
{
    $p = array_values(array_filter(is_array($raw) ? $raw : (array)json_decode((string)$raw, true), 'is_string'));
    if (!in_array(PERM_MARK, $p, true)) {
        $v = 1; foreach ([2, 3, 4] as $k) if (in_array('_v' . $k, $p, true)) $v = $k;
        foreach (($v < 2 ? PERM_FROM : []) + ($v < 3 ? PERM_FROM3 : []) + ($v < 4 ? PERM_FROM4 : []) + PERM_FROM5 as $n => $o) if ($o === '*' || in_array($o, $p, true)) $p[] = $n;
    }
    foreach (PERM_WITH as $k => $w) if (in_array($k, $p, true)) $p = array_merge($p, $w);
    return array_values(array_unique(array_diff($p, [PERM_MARK, '_v2', '_v3', '_v4'])));
}

/** ما يعنيه كل بند بسطر واحد، للعرض في محرر الدور فقط */
function permission_hints(): array
{
    return [
        'posts.view' => t('يرى ما نُشر وما جُدول، دون تعديله'),
        'posts.create' => t('يكتب المنشورات ويحدد مواعيد نشرها'),
        'posts.manage' => t('يعدّل منشورات الفريق ويحذفها ويوافق عليها'),
        'posts.bulk' => t('يرفع ملفًا فيه منشورات كثيرة مرة واحدة'),
        'posts.queue' => t('يفتح صفحة الطابور ومواعيد النشر المتكررة'),
        'posts.log' => t('يراجع نتيجة كل عملية نشر وأسباب الفشل'),
        'content.plan' => t('يبني خطط المحتوى وأفكاره'),
        'content.bank' => t('يفتح الأفكار والنصوص المحفوظة للاستخدام لاحقًا'),
        'content.design' => t('يصمم الصور داخل المنصة'),
        'media.view' => t('يتصفح الصور والفيديوهات المحفوظة'),
        'media.manage' => t('يحذف ملفات أي عضو نهائيًّا ويشارك المكتبة'),
        'inbox.reply' => t('يفتح المحادثات ويرد على العملاء'),
        'inbox.manage' => t('يرتب صندوق الرسائل لكل الفريق'),
        'comments.reply' => t('يتابع تعليقات المنشورات ويرد عليها'),
        'inbox.stats' => t('يرى سرعة الرد وحجم الرسائل'),
        'automations.manage' => t('ينشئ الردود الآلية ويعدّلها ويوقفها'),
        'automations.flows' => t('يفتح صفحة مسارات العمل'),
        'mail.use' => t('يفتح بريده داخل المنصة'),
        'teams.use' => t('يفتح محادثاته واجتماعاته في Teams'),
        'drive.use' => t('يصل إلى ملفاته في OneDrive من المنصة'),
        'copilot.use' => t('يستخدم Copilot بحسابه في Microsoft'),
        'ext.use' => t('يستخدم إضافة ungiz في المتصفح'),
        'crm.view' => t('يفتح قسم العملاء ويعمل على عملائه هو'),
        'mail.pull' => t('يضيف من يراسلونه إلى العملاء بعد مراجعتهم'),
        'crm.targets' => t('يفتح قائمة الشركات التي يستهدفها الفريق'),
        'crm.find' => t('يبحث عن شركات وأشخاص خارج قائمتك'),
        'crm.capture' => t('يضيف عميلًا بسرعة أو من صورة بطاقة عمل'),
        'crm.quotes' => t('يعدّ عرض سعر للعميل'),
        'crm.brief' => t('يفتح ملخص عمل اليوم مع العملاء'),
        'crm.sources' => t('يفتح مصادر العملاء وإعداداتها'),
        'crm.export' => t('ينزّل بيانات العملاء في ملف خارج المنصة'),
        'crm.reveal' => t('يُظهر بيانات التواصل المخفية، وكل كشف يخصم من الرصيد'),
        'crm.all' => t('يطّلع على عملاء زملائه للقراءة فقط'),
        'crm.assign' => t('يغيّر المسؤول عن العميل ويقرر في طلبات النقل'),
        'crm.manage' => t('يعدّل عملاء الفريق كله ويوزعهم ويحذفهم'),
        'crm.forms' => t('ينشئ نماذج جمع العملاء ويرى ردودها'),
        'crm.reports' => t('يرى نتائج البيع ومؤشراته'),
        'tenders.view' => t('يتابع المنافسات المتاحة'),
        'tenders.manage' => t('يضبط ما يُبحث عنه ومن يتابع كل منافسة'),
        'awards.view' => t('يرى من فاز بالعقود وملف كل جهة'),
        'market.view' => t('يفتح مؤشرات السوق'),
        'competitors.view' => t('يرى نشاط المنافسين المتابَعين'),
        'competitors.manage' => t('يضيف منافسًا أو يغيّر ما يُتابع عنه'),
        'vendors.view' => t('يتصفح السجلات دون تعديلها'),
        'vendors.edit' => t('يضيف سجلات جديدة ويحدّثها'),
        'vendors.rfq' => t('يطلب الأسعار من الموردين ويستلم ردودهم'),
        'vendors.manage' => t('يحذف سجلات زملائه وينزّل البيانات في ملف'),
        'whatsapp.view' => t('يفتح قسم واتساب دون إرسال أو تعديل'),
        'whatsapp.manage' => t('يرسل لعدد كبير من الأشخاص ويعدّل القوالب'),
        'whatsapp.broadcasts' => t('يفتح صفحة الحملات الجماعية'),
        'whatsapp.templates' => t('يفتح صفحة القوالب'),
        'whatsapp.sequences' => t('يفتح صفحة الرسائل المتتابعة'),
        'whatsapp.contacts' => t('يفتح قائمة جهات الاتصال'),
        'analytics.view' => t('يرى أداء الحسابات والمنشورات'),
        'reports.client' => t('يعدّ التقارير ويرسلها'),
        'goals.view' => t('يتابع تقدم الفريق نحو أهدافه'),
        'goals.manage' => t('يضع أهداف الفريق ويغيّرها'),
        'ai.use' => t('يكتب ويسأل بالذكاء الاصطناعي على حساب الشركة'),
        'ai.pilot' => t('يترك المساعد ينفذ الخطوات في الصفحة أمامه'),
        'ai.voice' => t('يتحدث مع المساعد بالصوت'),
        'ai.images' => t('يولّد صورًا وفيديوهات على حساب الشركة'),
        'ads.view' => t('يرى الحملات ونتائجها دون تعديلها'),
        'ads.spend' => t('يشغّل الحملات ويغيّر ميزانيتها، فيُنفق من مال الشركة'),
        'ads.leads' => t('يفتح العملاء القادمين من الإعلانات'),
        'ads.audiences' => t('يفتح صفحة جماهير الإعلانات'),
        'gmb.view' => t('يرى فروعك على Google دون تعديلها'),
        'gmb.manage' => t('يرد باسم الشركة ويغيّر بيانات الفرع وصوره'),
        'gmb.reviews' => t('يفتح صفحة التقييمات'),
        'gmb.media' => t('يفتح صفحة صور الفروع'),
        'phone.view' => t('يرى أرقام الشركة وسجلها'),
        'phone.spend' => t('يشتري الأرقام ويتصل ويرسل، فيُنفق من مال الشركة'),
        'phone.calls' => t('يفتح صفحة المكالمات'),
        'phone.sms' => t('يفتح صفحة الرسائل النصية'),
        'accounts.view' => t('يرى الحسابات المربوطة وحالتها'),
        'accounts.manage' => t('يربط حسابات التواصل ويفصلها عن الشركة'),
        'team.manage' => t('يدعو الأعضاء ويزيلهم ويغيّر أدوارهم'),
        'integrations.manage' => t('يصل إلى مفاتيح الخدمات المربوطة ويغيّرها'),
        'ai.connect' => t('يربط أدوات الذكاء الخارجية ببيانات المنصة'),
        'settings.manage' => t('يغيّر إعدادات الشركة العامة'),
        'knowledge.view' => t('يقرأ ما يعتمد عليه المساعد من معلومات'),
        'knowledge.manage' => t('يضيف المعلومات التي يعتمد عليها المساعد ويعدّلها ويحذفها'),
    ];
}

/** بنود تستحق الانتباه قبل منحها: صرف، أو حذف، أو إدارة الفريق، أو كشف بيانات، أو تحكم في إعدادات الشركة. تمييز في العرض فقط، ولا يغيّر معنى الصلاحية */
const PERM_RISK = ['ads.spend' => ['spend'], 'phone.spend' => ['spend'], 'crm.reveal' => ['data', 'spend'], 'crm.export' => ['data'], 'posts.manage' => ['delete'], 'media.manage' => ['delete'], 'inbox.manage' => ['delete'], 'crm.manage' => ['delete'], 'knowledge.manage' => ['delete'], 'vendors.manage' => ['delete', 'data'], 'team.manage' => ['team'], 'settings.manage' => ['company'], 'integrations.manage' => ['company'], 'accounts.manage' => ['company']];
function perm_risk_labels(): array { return ['spend' => t('صرف'), 'delete' => t('حذف'), 'team' => t('إدارة الفريق'), 'data' => t('كشف بيانات'), 'company' => t('إعدادات الشركة')]; }

/** أيقونات الأقسام بترتيب permission_catalog() */
const PERM_ICONS = ['pencil', 'chat', 'mail', 'users', 'target', 'building', 'grid', 'gear'];

/** صلاحية صفحة لا تفتح شيئًا وحدها: الصلاحية => صلاحيات العرض التي تلزم معها */
function perm_needs(): array
{
    $o = [];
    foreach (PERM_PAGE as $page => $perm) { $b = page_base_permission($page); if ($b !== null && $b !== $perm) $o[$perm][$b] = $b; }
    return array_map('array_values', $o);
}

/** قوالب بداية لدور جديد: تملأ الخانات في النموذج ولا تحفظ شيئًا */
function role_templates(): array
{
    return [
        ['seller', t('بائع'), t('يعمل على عملائه ويرسل عروض الأسعار'), ['crm.view', 'crm.targets', 'crm.find', 'crm.capture', 'crm.quotes', 'crm.brief', 'inbox.reply', 'mail.use', 'teams.use', 'drive.use', 'ext.use', 'whatsapp.view', 'whatsapp.contacts', 'goals.view', 'knowledge.view', 'ai.use']],
        ['manager', t('مدير مبيعات'), t('يدير عملاء الفريق ويتابع النتائج'), ['crm.view', 'crm.targets', 'crm.find', 'crm.capture', 'crm.quotes', 'crm.brief', 'crm.sources', 'crm.all', 'crm.assign', 'crm.manage', 'crm.forms', 'crm.reports', 'inbox.reply', 'inbox.stats', 'mail.use', 'teams.use', 'drive.use', 'ext.use', 'tenders.view', 'awards.view', 'market.view', 'competitors.view', 'vendors.view', 'whatsapp.view', 'whatsapp.contacts', 'analytics.view', 'reports.client', 'goals.view', 'goals.manage', 'knowledge.view', 'ai.use']],
        ['writer', t('كاتب محتوى'), t('يكتب المنشورات ويصممها ويجدولها'), ['posts.view', 'posts.create', 'posts.bulk', 'content.plan', 'content.bank', 'content.design', 'media.view', 'mail.use', 'teams.use', 'drive.use', 'ext.use', 'analytics.view', 'accounts.view', 'knowledge.view', 'ai.use', 'ai.images']],
        ['support', t('خدمة عملاء'), t('يرد على الرسائل والتعليقات والتقييمات'), ['inbox.reply', 'comments.reply', 'inbox.stats', 'analytics.view', 'crm.view', 'crm.capture', 'whatsapp.view', 'whatsapp.contacts', 'gmb.view', 'gmb.manage', 'gmb.reviews', 'mail.use', 'teams.use', 'drive.use', 'ext.use', 'knowledge.view', 'ai.use']],
        ['viewer', t('مشاهد'), t('يطّلع على النتائج دون تعديل شيء'), ['posts.view', 'media.view', 'analytics.view', 'goals.view', 'tenders.view', 'awards.view', 'market.view', 'competitors.view', 'vendors.view', 'ads.view', 'gmb.view', 'gmb.reviews', 'accounts.view', 'knowledge.view']],
    ];
}

function all_permissions(): array
{
    $all = [];
    foreach (permission_catalog() as $group) {
        $all = array_merge($all, array_keys($group));
    }
    return $all;
}

/** الأدوار المخصصة للشركة */
function workspace_roles(?int $wid = null): array
{
    static $cache = [];
    $wid = $wid ?? (int)ws('id');
    if (!isset($cache[$wid])) {
        $cache[$wid] = [];
        try {
            $st = db()->prepare("SELECT * FROM workspace_roles WHERE workspace_id = ? ORDER BY name");
            $st->execute([$wid]);
            foreach ($st->fetchAll() as $r) {
                $r['permissions'] = perms_norm((string)$r['permissions']);
                $cache[$wid]['r' . $r['id']] = $r;
            }
        } catch (Throwable $t) {
            // قبل تحديث قاعدة البيانات
        }
    }
    return $cache[$wid];
}

/** صلاحيات دور معين */
function role_permissions(string $role, ?int $wid = null): array
{
    if ($role === 'owner') return all_permissions();
    $roles = workspace_roles($wid);
    return isset($roles[$role]) ? array_values(array_intersect($roles[$role]['permissions'], all_permissions())) : [];
}

/** المستخدم الحالي عنده الصلاحية دي في الشركة المفتوحة؟ */
function can(string $perm): bool
{
    $role = (string)ws('my_role');
    if ($role === '') return false;
    if ($role === 'owner') return true;
    return in_array($perm, role_permissions($role), true);
}

/** كل الأدوار اللي ينفع تتختار (للقوائم) */
function role_options(?int $wid = null): array
{
    $o = ['owner' => t('صاحب الشركة')];
    foreach (workspace_roles($wid) as $k => $r) {
        $o[$k] = $r['name'];
    }
    return $o;
}

function valid_role(string $role, ?int $wid = null): bool
{
    return isset(role_options($wid)[$role]);
}

/** الصلاحية المطلوبة لفتح كل صفحة */
function page_permission(string $page): ?string
{
    $b = page_base_permission($page); $s = PERM_PAGE[$page] ?? null;
    return $s !== null && ($b === null || can($b)) ? $s : $b;
}
/** كل ما يلزم لفتح الصفحة، لمن يُفحص بدور غيره */
function page_permissions(string $page): array { return array_values(array_filter([page_base_permission($page), PERM_PAGE[$page] ?? null])); }
function page_base_permission(string $page): ?string
{
    if ($page === 'approvals' && can('posts.manage')) return 'posts.manage'; // من يوافق قد لا يملك إنشاء المنشورات
    if ($page === 'waiting') return can('inbox.reply') ? 'inbox.reply' : 'comments.reply'; // رسائل وتعليقات في قائمة واحدة
    if ($page === 'media' && !can('media.view') && ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['ajax']) || isset($_GET['file']))) return 'posts.view'; // نافذة اختيار الصور داخل المنشورات تعمل دون فتح المكتبة نفسها
    $map = [
        'compose' => 'posts.create', 'content_bank' => 'content.plan', 'content_plan' => 'content.plan', 'designer' => 'content.design', 'approvals' => 'posts.create', 'post_log' => 'posts.manage', 'bulk' => 'posts.create',
        'posts' => 'posts.view', 'calendar' => 'posts.view', 'post_edit' => 'posts.view', 'queue' => 'posts.manage',
        'inbox' => 'inbox.reply', 'comments' => 'comments.reply',
        'automations' => 'automations.manage', 'workflows' => 'automations.manage',
        'broadcasts' => 'whatsapp.view', 'wa_templates' => 'whatsapp.view', 'contacts' => 'whatsapp.view', 'sequences' => 'whatsapp.view', 'wa_profile' => 'whatsapp.view',
        'analytics' => 'analytics.view', 'inbox_analytics' => 'analytics.view', 'assistant' => 'ai.use', 'ai_task' => 'ai.use', 'knowledge' => 'knowledge.view', 'media' => 'media.view',
        'reports' => 'analytics.view', 'report_print' => 'analytics.view', 'goals' => 'goals.view',
        'ads' => 'ads.view', 'ad_campaign' => 'ads.view', 'ad_report' => 'ads.view', 'ad_audiences' => 'ads.view', 'leads' => 'ads.view', 'ad_create' => 'ads.spend', 'ad_builder' => 'ads.view',
        'competitors' => 'competitors.view', 'tenders' => 'tenders.view', 'tender_awards' => 'tenders.view', 'market_index' => 'tenders.view', 'market_party' => 'tenders.view', 'vendors' => 'vendors.view', 'prospects' => 'crm.view', 'gmb_reviews' => 'gmb.view', 'gmb_location' => 'gmb.view', 'gmb_media' => 'gmb.view',
        'phone_numbers' => 'phone.view', 'phone_kyc' => 'phone.view', 'sms_mine' => 'phone.view', 'sms' => 'phone.view', 'calls' => 'phone.view',
        'crm' => 'crm.view', 'crm_find' => 'crm.view', 'crm_leads' => 'crm.view', 'crm_reports' => 'crm.reports', 'crm_capture' => 'crm.view', 'forms' => 'crm.forms', 'crm_settings' => 'crm.view', 'crm_doc' => 'crm.view', 'quote' => 'crm.view', 'crm_brief' => 'crm.view',
        'accounts' => 'accounts.view', 'team' => 'team.manage', 'connectors' => 'integrations.manage', 'connect_ai' => 'integrations.manage', 'settings' => 'settings.manage',
    ];
    return $map[$page] ?? null;
}
