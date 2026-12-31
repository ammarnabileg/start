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
