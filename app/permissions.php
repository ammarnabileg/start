<?php
/**
 * الأدوار والصلاحيات داخل الشركة.
 * - owner: كل الصلاحيات (ثابت).
 * - editor: دور جاهز بصلاحيات النشر والرد.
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
            'content.plan' => t('إنشاء المحتوى ومخزونه'),
            'content.design' => t('استخدام المصمم'),
            'media.view' => t('عرض مكتبة الوسائط'),
            'media.manage' => t('إدارة ملفات كل الأعضاء في المكتبة والروابط الدائمة'),
        ],
        t('التواصل') => [
            'inbox.reply' => t('قراءة الرسائل والرد عليها'),
            'inbox.manage' => t('أرشفة وحذف المحادثات وإدارة التصنيفات'),
            'comments.reply' => t('قراءة التعليقات والرد عليها'),
            'automations.manage' => t('إدارة الردود التلقائية والـ Workflows'),
        ],
        t('العملاء') => [
            'crm.view' => t('عرض الشركات المستهدفة والـ Leads والتعامل مع العملاء بتوعه'),
            'mail.pull' => t('سحب الأشخاص من البريد ومراجعتهم وإضافتهم'),
            'crm.export' => t('تصدير بيانات العملاء إلى ملف'),
            'crm.reveal' => t('كشف أرقام وإيميلات الأشخاص (بيخصم كريديت)'),
            'crm.manage' => t('إدارة كل الـ Leads وتوزيعها وإعدادات العميل المثالي'),
            'crm.forms' => t('النماذج'),
            'crm.reports' => t('تقارير المبيعات'),
        ],
        t('السوق والمنافسات') => [
            'tenders.view' => t('عرض المنافسات والترسيات ومركز المؤشرات'),
            'tenders.manage' => t('إدارة المنافسات وإعدادات البحث وتوزيعها'),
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
            'analytics.view' => t('عرض التحليلات'),
            'goals.view' => t('عرض الأهداف'),
            'goals.manage' => t('تحديد الأهداف وتعديلها'),
            'ai.use' => t('استخدام الذكاء الاصطناعي (بيستهلك رصيد المزود)'),
            'ads.view' => t('عرض الإعلانات والحملات'),
            'ads.spend' => t('تشغيل الحملات وتعديل الميزانيات (بيصرف فلوس)'),
            'gmb.view' => t('عرض Google Business'),
            'gmb.manage' => t('الرد على التقييمات وتعديل بيانات الفرع'),
            'phone.view' => t('عرض الأرقام والرسائل والمكالمات'),
            'phone.spend' => t('شراء الأرقام والاتصال وإرسال SMS (بيصرف فلوس)'),
        ],
        t('الشركة') => [
            'accounts.view' => t('عرض الحسابات المربوطة'),
            'accounts.manage' => t('ربط وفصل الحسابات'),
            'team.manage' => t('إدارة الفريق والأدوار والدعوات'),
            'integrations.manage' => t('إدارة التكاملات ومفاتيح الـ API'),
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
const PERM_MARK = '_v3';
/** أُضيفت بعد علامة _v2: الأدوار المحفوظة بها تأخذ هذه وحدها من أصلها */
const PERM_FROM3 = ['crm.export' => 'crm.view'];
function perms_norm($raw): array
{
    $p = array_values(array_filter(is_array($raw) ? $raw : (array)json_decode((string)$raw, true), 'is_string'));
    if (!in_array(PERM_MARK, $p, true)) foreach ((in_array('_v2', $p, true) ? [] : PERM_FROM) + PERM_FROM3 as $n => $o) if (in_array($o, $p, true)) $p[] = $n;
    return array_values(array_unique(array_diff($p, [PERM_MARK, '_v2'])));
}

function all_permissions(): array
{
    $all = [];
    foreach (permission_catalog() as $group) {
        $all = array_merge($all, array_keys($group));
    }
    return $all;
}

function editor_permissions(): array
{
    return perms_norm(['posts.view', 'posts.create', 'posts.manage', 'crm.view', 'inbox.reply', 'comments.reply', 'whatsapp.view',
        'analytics.view', 'ai.use', 'ads.view', 'gmb.view', 'phone.view', 'accounts.view']);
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
    if ($role === 'editor') return editor_permissions();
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
    $o = ['owner' => t('صاحب الشركة'), 'editor' => t('محرر')];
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
