<?php
/**
 * الـ Connectors: الخدمات الخارجية اللي كل شركة بتربطها بمفاتيحها.
 * عشان تضيف خدمة جديدة بعدين: ضيف عنصر هنا بنفس الشكل، وهتظهر لوحدها في صفحة Connectors.
 * المفاتيح السرية بتتخزن مشفرة.
 */

function connector_registry(): array
{
    return [
        'zernio' => [
            'uses' => [t('نشر المنشورات وجدولتها'), t('الرسائل والتعليقات في مكان واحد'), t('التحليلات والإعلانات')],
            'name' => 'Zernio', 'category' => 'social',
            'logo' => 'Z',
            'description' => t('النشر والجدولة والرسائل والتعليقات على السوشيال ميديا.'),
            'docs' => '',
            'help' => t('حط مفتاح الـ API اللي استلمته من مزود الخدمة.'),
            'color' => '#111827',
            'fields' => [
                ['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'sk_...'],
                ['key' => 'acc_email', 'label' => t('بريد حساب Zernio (اختياري، ليظهر على البطاقة)'), 'optional' => true, 'placeholder' => 'name@example.com'], // الخدمة لا تعطي البريد لمفاتيح API
            ],
            // بيتأكد إن المفاتيح شغالة قبل الحفظ. يرجع وصف قصير أو يرمي Exception
            'test' => function (array $c): string {
                if (($c['acc_email'] ?? '') !== '' && !filter_var($c['acc_email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException(t('اكتب بريدًا صحيحًا، أو اترك الخانة فارغة.'));
                $profiles = (new Zernio($c['api_key']))->profiles();
                return t('عدد ملفات النشر: %s', count($profiles));
            },
        ],
        'sms_gate' => [
            'uses' => [t('إرسال الرسائل النصية من رقمك'), t('استقبال ردود العملاء')],
            'name' => t('رقمي من موبايل أندرويد'), 'category' => 'phone', 'single' => true, 'owner_only' => true,
            'ic' => 'android', 'logo' => 'SIM', 'color' => '#34A853',
            'description' => t('ابعت واستقبل SMS من رقمك نفسه (أي شبكة، أي دولة) عن طريق موبايل أندرويد عليه تطبيق SMS Gateway المفتوح المصدر.'),
            'docs' => 'https://docs.sms-gate.app/',
            'help' => t('نزّل تطبيق SMS Gateway for Android على الموبايل اللي فيه الخط، افتح Settings ← Cloud server وسجّل، وانسخ اليوزر والباسورد من هناك.'),
            'fields' => [
                ['key' => 'server', 'label' => t('السيرفر'), 'type' => 'select', 'options' => ['cloud' => t('سحابة التطبيق (الأسهل)'), 'private' => t('سيرفر خاص بيك')], 'default' => 'cloud'],
                ['key' => 'url', 'label' => t('رابط السيرفر الخاص'), 'placeholder' => 'https://sms.yourdomain.com', 'optional' => true, 'only' => ['server', 'private']],
                ['key' => 'user', 'label' => t('اسم المستخدم'), 'placeholder' => 'ABCDEF'],
                ['key' => 'pass', 'label' => t('كلمة السر'), 'secret' => true],
                ['key' => 'sim', 'label' => t('رقم الشريحة (لو الموبايل فيه أكتر من خط)'), 'placeholder' => '1', 'optional' => true],
                ['key' => 'signing', 'label' => t('مفتاح التوقيع (Settings ← Webhooks ← Signing Key)'), 'secret' => true, 'optional' => true],
            ],
            'test' => function (array $c): string {
                $d = smsgate_request($c, 'GET', '/devices');
                return t('متصل · %s موبايل', is_array($d) ? count($d) : 0);
            },
        ],
        'microsoft' => [
            'uses' => [t('ربط بريد كل موظف بضغطة واحدة'), t('إرسال طلبات التسعير من بريدهم'), t('قراءة ردود الموردين على طلباتك')],
            'name' => 'Microsoft 365', 'category' => 'email', 'single' => true,
            'ic' => 'microsoft', 'logo' => 'M', 'color' => '#0F6CBD',
            'description' => t('يربط كل موظف بريده في Outlook بضغطة واحدة من «حسابي»، دون كلمة مرور.'),
            'docs' => 'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade',
            'help' => t('مرة واحدة لشركتك كلها. تحتاج إلى حساب عمل يُسمح له بتسجيل التطبيقات، أو أرسل هذه الصفحة إلى مسؤول البريد.'),
            'step1' => t('سجّل تطبيقًا في Microsoft'), 'open_label' => t('افتح صفحة التطبيقات في Microsoft'),
            'steps_open' => [
                [t('أنشئ التطبيق'), e(t('اضغط New registration واكتب أي اسم. في نوع الحسابات اختر مؤسستك فقط (Single tenant).'))],
                [t('الصق عنوان الرجوع'), e(t('في Redirect URI اختر Web، والصق هذا العنوان، ثم اضغط Register.')) . connector_copy(function_exists('uc_ms_redirect') ? uc_ms_redirect() : '')],
                [t('أضف الصلاحيات'), e(t('من API permissions اضغط Add a permission، ثم Microsoft Graph، ثم Delegated permissions. ابحث عن كل اسم وأضفه:')) . '<span class="cnd-perm" dir="ltr"><code>offline_access</code>' . (function_exists('msa_perms') ? implode('', array_map(function ($p) { return '<code>' . e($p) . '</code>'; }, msa_perms())) : '<code>Mail.Send</code><code>Mail.Read</code><code>User.Read</code>') . '</span><p>' . e(t('أضفها كلها الآن ثم اضغط Grant admin consent، فلا يحتاج أي موظف إلى طلب جديد.')) . '</p>'],
            ],
            'fields' => [
                ['key' => 'client_id', 'label' => 'Application (client) ID', 'placeholder' => '00000000-0000-0000-0000-000000000000', 'guid' => true,
                    'pic' => '<div class="cnd-pic" role="img" aria-label="' . e(t('في صفحة Overview: انسخ Application (client) ID وDirectory (tenant) ID، واترك Object ID.')) . '"><b>' . e(t('هكذا تبدو صفحة Overview للتطبيق')) . '</b><div dir="ltr">'
                        . '<p><span>Display name</span><i></i></p><p class="y"><span>Application (client) ID</span><em>' . e(t('انسخه: الخانة 1')) . '</em></p><p class="n"><span>Object ID</span><em>' . e(t('ليس هذا')) . '</em></p><p class="y"><span>Directory (tenant) ID</span><em>' . e(t('انسخه: الخانة 2')) . '</em></p></div></div>'],
                ['key' => 'tenant', 'label' => 'Directory (tenant) ID', 'placeholder' => '00000000-0000-0000-0000-000000000000', 'guid' => true],
                ['key' => 'client_secret', 'label' => 'Client secret (Value)', 'secret' => true, 'notguid' => t('هذا يبدو Secret ID. انسخ عمود Value الذي بجانبه.'),
                    'pic' => '<div class="cnd-pic" role="img" aria-label="' . e(t('في صفحة Certificates & secrets: انسخ عمود Value، وليس Secret ID.')) . '"><b>' . e(t('من Certificates & secrets اضغط New client secret، ثم انسخ Value فورًا لأنه يظهر مرة واحدة')) . '</b><div dir="ltr">'
                        . '<p class="y"><span>Value</span><em>' . e(t('انسخه: الخانة 3')) . '</em></p><p class="n"><span>Secret ID</span><em>' . e(t('ليس هذا')) . '</em></p></div></div>'],
            ],
            'test' => function (array $c): string { return uc_ms_test($c); },
        ],
        'apollo' => [
            'uses' => [t('البحث عن الشركات المستهدفة'), t('كشف البريد وأرقام الهاتف'), t('أشخاص الموردين والموزعين')],
            'name' => 'Apollo.io', 'category' => 'sales', 'pool_note' => t('الحسابات تعمل معًا: يُستخدم الأول، وإذا انتهى رصيده أو رفض الطلب ينتقل النظام إلى التالي. حملات Apollo البريدية تبقى على الحساب الأول.'), 'owner_only' => true,
            'logo' => 'A', 'color' => '#4F46E5',
            'description' => t('قاعدة بيانات الشركات والأشخاص: البحث عن الشركات المستهدفة وكشف إيميلات وأرقام صناع القرار فيها.'),
            'docs' => 'https://docs.apollo.io/docs/create-api-key',
            'help' => t('من Apollo: Settings ← Integrations ← API ← Create new key. فعّل الـ Master Key عشان البحث عن الشركات يشتغل. كل كشف بيخصم كريديت من حسابك هناك.'),
            'fields' => [
                ['key' => 'api_key', 'label' => 'API Key', 'secret' => true],
            ],
            'test' => function (array $c): string {
                // المفتاح الغلط بيرجع 401 (يفشل الحفظ). أي رفض تاني (خطة/صلاحية) المفتاح بيتحفظ عادي
                // عشان المزايا اللي خطته بتسمح بيها تشتغل. بنختبر ببحث الأشخاص (0 كريديت) بدل بحث الشركات.
                try {
                    crm_api('/mixed_people/api_search', ['page' => 1, 'per_page' => 1], $c['api_key']);
                    return t('المفتاح شغال');
                } catch (CrmPlanException $e) {
                    return t('المفتاح اتحفظ · بعض المزايا محتاجة Master Key أو ترقية خطة Apollo');
                } catch (CrmException $e) {
                    if (preg_match('/غلط|اتلغى|401|invalid|unauthor/i', $e->getMessage())) throw $e;
                    return t('المفتاح اتحفظ · الاختبار رجّع تنبيه بس المفتاح شغّال');
                }
            },
        ],
        'apify' => [
            'uses' => [],
            'name' => t('Apify (متوقف)'), 'category' => 'sales', 'single' => true, 'owner_only' => true,
            'logo' => 'E', 'color' => '#0E7C3A',
            'description' => t('لم تعد المنصة تستخدم Apify. احذف هذا الربط لإزالة مفتاحك.'),
            'docs' => 'https://console.apify.com/settings/integrations',
            'help' => t('لم تعد المنصة تستخدم Apify. احذف هذا الربط لإزالة مفتاحك.'),
            'fields' => [
                ['key' => 'api_key', 'label' => 'API Token', 'secret' => true],
                ['key' => 'actor', 'label' => t('الخدمة'), 'type' => 'select', 'default' => 'publicmoney~etimad-tender-scraper', 'options' => [
                    'publicmoney~etimad-tender-scraper' => t('الأرخص (0.002 دولار للمنافسة، من غير الفرع والكراسة)'),
                    'dottti~etimad-tender-radar' => t('بيانات كاملة (0.005 دولار للمنافسة)')]],
            ],
            'test' => function (array $c): string { tnd_apify_req('GET', '/v2/users/me', null, (string)$c['api_key']); return t('المفتاح شغال. المنافسات هتتسحب في التشغيل اليومي، أو من زرار "اسحب الآن" في صفحة المنافسات.'); },
        ],
        'smtp' => [
            'uses' => [t('التقارير والتنبيهات من بريد شركتك'), t('إرسال طلبات التسعير RFQ')],
            'name' => t('الإيميل (SMTP)'), 'category' => 'email',
            'owner_only' => true, 'single' => true,
            'logo' => '@',
            'description' => t('سيرفر إيميل خاص بالشركة دي لإرسال التقارير والتنبيهات. لو مش موجود، بيستخدم إيميل المنصة.'),
            'docs' => '',
            'help' => t('بيانات الإيميل من الاستضافة (cPanel ← Email Accounts) أو Gmail / Outlook. البرنامج بيجرب الدخول قبل الحفظ.'),
            'color' => '#0F766E',
            'guide' => [['title' => t('طريقة الربط بـ Gmail'), 'steps' => [
                e(t('فعّل التحقق بخطوتين من حساب Google: الأمان ← التحقق بخطوتين.')) . ' <a href="https://myaccount.google.com/signinoptions/two-step-verification" target="_blank" rel="noopener" class="underline">myaccount.google.com</a>',
                e(t('أنشئ «كلمة مرور تطبيق» وانسخ الأحرف الـ16.')) . ' <a href="https://myaccount.google.com/apppasswords" target="_blank" rel="noopener" class="underline">apppasswords</a>',
                e(t('خادم SMTP:')) . ' <code dir="ltr">smtp.gmail.com</code> — ' . e(t('المنفذ:')) . ' <code>465</code> — ' . e(t('التشفير:')) . ' SSL (465)',
                e(t('اسم المستخدم: بريدك كاملًا، مثل')) . ' <code dir="ltr">you@gmail.com</code>',
                e(t('كلمة المرور: الأحرف الـ16، وليست كلمة مرور حسابك العادية.')),
                e(t('بريد المُرسل: البريد نفسه، ثم اضغط «اختبار وربط».')),
            ]], ['title' => t('طريقة الربط بـ Microsoft 365'), 'steps' => [
                e(t('اختر «Microsoft 365» من الأزرار، ثم اكتب بريد الشركة وكلمة مروره.')),
                e(t('إن رُفض الدخول: من مركز إدارة Microsoft 365 افتح المستخدم ثم Mail ثم Manage email apps، وفعّل Authenticated SMTP.')),
                e(t('حسابات Outlook وHotmail الشخصية لا تقبل الربط بكلمة المرور، وهذا قرار من Microsoft.')),
            ]], ['title' => t('طريقة الربط ببريد على نطاق شركتك (الاستضافة)'), 'steps' => [
                e(t('أنشئ بريدًا للإرسال من لوحة استضافتك، مثل')) . ' <code dir="ltr">reports@yourcompany.com</code> — ' . e(t('في cPanel: Email Accounts، وفي Plesk: Mail ← Create Email Address.')),
                e(t('خادم SMTP: غالبًا')) . ' <code dir="ltr">mail.yourcompany.com</code> ' . e(t('(استبدل yourcompany.com بنطاقك). تجده في إعدادات البريد بلوحة الاستضافة: «Connect Devices» أو «Mail Client Configuration».')),
                e(t('المنفذ:')) . ' <code>465</code> ' . e(t('مع SSL، وإن لم يعمل جرّب')) . ' <code>587</code> ' . e(t('مع TLS.')),
                e(t('اسم المستخدم: البريد كاملًا، وكلمة المرور: كلمة مرور هذا البريد.')),
                e(t('إن كان بريد شركتك على Google Workspace فاتبع خطوات Gmail، وإن كان على Microsoft 365 فاستخدم')) . ' <code dir="ltr">smtp.office365.com</code> ' . e(t('والمنفذ')) . ' <code>587</code> ' . e(t('مع TLS، بعد أن يفعّل مسؤول البريد «SMTP AUTH» لهذا الحساب.')),
                e(t('إن ظهر خطأ اتصال فقد يكون مزوّد الاستضافة يحجب المنفذ؛ اطلب من الدعم الفني بيانات SMTP الصحيحة.')),
            ]]],
            'fields' => [
                ['key' => 'host', 'label' => t('سيرفر SMTP'), 'placeholder' => 'mail.yourdomain.com'],
                ['key' => 'port', 'label' => t('البورت'), 'placeholder' => '465', 'default' => '465', 'port' => true],
                ['key' => 'secure', 'label' => t('التشفير'), 'type' => 'select', 'options' => ['ssl' => 'SSL (465)', 'tls' => 'TLS (587)', 'none' => t('من غير تشفير (25)')], 'default' => 'ssl'],
                ['key' => 'user', 'label' => t('اسم المستخدم'), 'placeholder' => 'reports@yourdomain.com'],
                ['key' => 'pass', 'label' => t('كلمة السر'), 'secret' => true],
                ['key' => 'from', 'label' => t('إيميل المرسل'), 'placeholder' => 'reports@yourdomain.com', 'optional' => true],
                ['key' => 'from_name', 'label' => t('اسم المرسل'), 'optional' => true],
            ],
            'test' => function (array $c): string {
                smtp_check(['host' => $c['host'], 'port' => (int)$c['port'], 'secure' => $c['secure'], 'user' => $c['user'], 'pass' => $c['pass'], 'scope' => 'workspace']);
                return t('الدخول شغال · %s', $c['host']);
            },
        ],
        'openrouter' => [
            'uses' => [t('المساعد الذكي والوكلاء'), t('كتابة المحتوى والردود'), t('تحليل ملفات التسعير')],
            'name' => 'OpenRouter', 'category' => 'ai',
            'ic' => 'openrouter', 'logo' => 'AI',
            'description' => t('الذكاء الاصطناعي للمساعد الذكي. بيبدأ بالموديلات المجانية وبعدها الأرخص.'),
            'docs' => 'https://openrouter.ai/settings/keys',
            'help' => t('هتلاقي المفتاح في openrouter.ai ← Keys.'),
            'color' => '#6467F2',
            'fields' => [
                ['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'sk-or-...'],
            ],
            'test' => function (array $c): string {
                $info = ai_key_info($c['api_key']);
                $left = $info['limit_remaining'] ?? null;
                return $left === null ? t('شغال') : t('الرصيد المتبقي: $%s', number_format((float)$left, 2));
            },
        ],
        'anthropic' => [
            'uses' => [t('المساعد الذكي والوكلاء'), t('كتابة المحتوى والردود'), t('تحليل ملفات التسعير')],
            'name' => 'Anthropic (Claude)', 'category' => 'ai', 'ai_models' => true,
            'ic' => 'claude', 'logo' => 'A', 'color' => '#D97757',
            'description' => t('موديلات Claude للمساعد الذكي. الافتراضي Haiku لأنه الأسرع والأرخص.'),
            'docs' => 'https://console.anthropic.com/settings/keys',
            'help' => t('المفتاح من console.anthropic.com ← API Keys. يتطلب رصيدًا مدفوعًا.'),
            'fields' => [['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'sk-ant-...']],
            'test' => function (array $c): string {
                return t('%s موديل متاح', count(ai_test_key('anthropic', $c['api_key'])));
            },
        ],
        'openai' => [
            'uses' => [t('المساعد الذكي والوكلاء'), t('كتابة المحتوى والردود'), t('تحليل ملفات التسعير')],
            'name' => 'OpenAI', 'category' => 'ai', 'ai_models' => true,
            'ic' => 'openai', 'logo' => 'O', 'color' => '#10A37F',
            'description' => t('موديلات GPT للمساعد الذكي. الافتراضي موديل mini لأنه الأرخص.'),
            'docs' => 'https://platform.openai.com/api-keys',
            'help' => t('المفتاح من platform.openai.com ← API keys. يتطلب رصيدًا مدفوعًا.'),
            'fields' => [['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'sk-...']],
            'test' => function (array $c): string {
                return t('%s موديل متاح', count(ai_test_key('openai', $c['api_key'])));
            },
        ],
        'gemini' => [
            'uses' => [t('المساعد الذكي والوكلاء'), t('كتابة المحتوى والردود'), t('تحليل ملفات التسعير')],
            'name' => 'Google Gemini', 'category' => 'ai', 'ai_models' => true,
            'ic' => 'gemini', 'logo' => 'G', 'color' => '#4285F4',
            'description' => t('موديلات Gemini للمساعد الذكي. فيه حصة مجانية يومية.'),
            'docs' => 'https://aistudio.google.com/apikey',
            'help' => t('المفتاح من aistudio.google.com ← Get API key. الخطة المجانية كافية للاستخدام الخفيف.'),
            'fields' => [['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'AIza...']],
            'test' => function (array $c): string {
                return t('%s موديل متاح', count(ai_test_key('gemini', $c['api_key'])));
            },
        ],
        'higgsfield' => [
            'uses' => [t('توليد الصور من وصف مكتوب'), t('توليد الفيديو')],
            'name' => 'Higgsfield', 'category' => 'creative', 'single' => true,
            'logo' => 'H', 'color' => '#0B0B0F',
            'description' => t('توليد الصور بالذكاء الاصطناعي من وصف مكتوب، وإضافتها للمنشور مباشرة.'),
            'docs' => 'https://cloud.higgsfield.ai/api-keys',
            'help' => t('من Higgsfield ← API Keys: انسخ Key ID و Key Secret. التوليد يستهلك من رصيدك هناك.'),
            'fields' => [
                ['key' => 'key_id', 'label' => 'Key ID', 'placeholder' => 'xxxxxxxx-xxxx-...'],
                ['key' => 'key_secret', 'label' => 'Key Secret', 'secret' => true],
                ['key' => 'model', 'label' => t('مسار الموديل'), 'placeholder' => '/higgsfield-ai/soul/v2/standard', 'default' => '/higgsfield-ai/soul/v2/standard', 'optional' => true],
                ['key' => 'video_model', 'label' => t('مسار موديل الفيديو'), 'placeholder' => '/higgsfield/cinema-studio/4.0', 'default' => '/higgsfield/cinema-studio/4.0', 'optional' => true],
                ['key' => 'style', 'label' => t('ستايل ثابت للشركة'), 'placeholder' => t('مثلاً: ألوان أزرق وأبيض، إضاءة طبيعية، تصوير منتجات احترافي'), 'optional' => true],
            ],
            'test' => function (array $c): string {
                hf_request($c, 'GET', '/models/usage?' . http_build_query(['start' => gmdate('Y-m-d', time() - 86400 * 7), 'end' => gmdate('Y-m-d'), 'timeframe' => 'day']));
                return t('المفتاح يعمل');
            },
        ],
    ];
}

/** كل اتصالات خدمة معينة في الشركة (مفكوكة التشفير)، الأقدم الأول */
function connections(string $provider, ?int $workspaceId = null, bool $includeDisabled = false): array
{
    if (!$includeDisabled) {
        // شركة اتحذفت: تكاملاتها متوقفة (المفاتيح محفوظة بس محدش يستخدمها)
        $w0 = $workspaceId ?? (int)ws('id'); if ($w0 && function_exists('ws_closed') && ws_closed((int)$w0)) return [];
        return array_values(array_filter(connections($provider, $workspaceId, true), function ($c) { return empty($c['settings']['disabled']); }));
    }
    static $cache = [], $raw = []; // $raw: كل اتصالات الشركة باستعلام واحد في الطلب، وفكّ التشفير لما يُطلب فقط
    if (!empty($GLOBALS['conn_cache_drop'])) { $cache = $raw = []; $GLOBALS['conn_cache_drop'] = false; } // حُفظ اتصال في هذا الطلب: لا نقرأ نسخة قديمة
    $wid = $workspaceId ?? (int)ws('id');
    if (!$wid) {
        return [];
    }
    $k = $wid . ':' . $provider;
    if (!array_key_exists($k, $cache)) {
        if (!isset($raw[$wid])) {
            $raw[$wid] = []; $st = db()->prepare("SELECT * FROM connectors WHERE workspace_id = ? ORDER BY id");
            $st->execute([$wid]); foreach ($st->fetchAll() as $r) $raw[$wid][strtolower((string)$r['provider'])][] = $r;
        }
        $rows = $raw[$wid][strtolower($provider)] ?? [];
        foreach ($rows as &$row) {
            $row['credentials'] = json_decode(decrypt_secret($row['credentials']), true) ?: [];
            $row['settings'] = json_decode((string)$row['settings'], true) ?: [];
            $row['label'] = (string)($row['label'] ?? '') !== '' ? $row['label'] : t('اتصال %s', $row['id']);
        }
        unset($row);
        $cache[$k] = $rows;
    }
    return $cache[$k];
}

/** أول اتصال (الأساسي) للخدمة، أو null */
function connector(string $provider, ?int $workspaceId = null): ?array
{
    $all = connections($provider, $workspaceId);
    return $all[0] ?? null;
}

function connector_secret(string $provider, string $field): string
{
    $c = connector($provider);
    return (string)($c['credentials'][$field] ?? '');
}

function connector_setting(string $provider, string $field)
{
    $c = connector($provider);
    return $c['settings'][$field] ?? null;
}

/**
 * تعديل إعدادات اتصال داخل معاملة تحجز صفه: اختبار تلقائي طويل لا يعيد إعدادًا غيّره عضو آخر أثناءه.
 * تستقبل $fn الإعدادات الحالية من القاعدة وتعيدها معدّلة؛ و$cols أعمدة إضافية (info) تُحفظ معها.
 */
function connector_edit(int $wid, int $id, callable $fn, array $cols = []): ?array
{
    $GLOBALS['conn_cache_drop'] = true; $pdo = db(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('SELECT settings FROM connectors WHERE id = ? AND workspace_id = ? FOR UPDATE'); $q->execute([$id, $wid]); $row = $q->fetch();
        if (!$row) { if ($own) $pdo->rollBack(); return null; }
        $s = $fn(json_decode((string)$row['settings'], true) ?: []); $set = 'settings = ?'; $args = [json_encode($s, JSON_UNESCAPED_UNICODE)];
        if (array_key_exists('info', $cols)) { $set .= ', info = ?'; $args[] = mb_substr((string)$cols['info'], 0, 255); }
        if (!empty($cols['checked'])) $set .= ', checked_at = NOW()';
        $pdo->prepare("UPDATE connectors SET $set WHERE id = ? AND workspace_id = ?")->execute(array_merge($args, [$id, $wid]));
        if ($own) $pdo->commit(); return $s;
    } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** رسالة المزوّد كما تُعرض أو تُخزَّن: بلا المفاتيح المرسلة إليه ولا ما يشبهها (بعض المزودين يكرر المفتاح في رسالة الخطأ) */
function connector_err_clean(string $msg, array $creds = []): string
{
    foreach ($creds as $k => $v) { $v = (string)$v; if (strlen($v) >= 6 && !in_array($k, ['host', 'server', 'from_name', 'url', 'region'], true)) $msg = str_replace([$v, rawurlencode($v), base64_encode($v)], '••••', $msg); }
    $msg = preg_replace('~(Bearer|Key|Basic)\s+[A-Za-z0-9._:/+=-]{8,}~i', '$1 ••••', $msg);
    $msg = preg_replace('~\b(?:sk|pk|key|api|apify|AIza|or|xai|gsk)[-_][A-Za-z0-9*_-]{8,}|\bAIza[A-Za-z0-9_-]{10,}~', '••••', $msg);
    return mb_substr(trim(strip_tags((string)$msg)), 0, 300);
}

/** يضيف اتصال جديد، أو يعدّل اتصال موجود لو اتبعت $id */
function save_connector(PDO $pdo, int $wid, string $provider, array $credentials, array $settings = [], string $info = '', ?string $label = null, ?int $id = null): int
{
    $info = mb_substr($info, 0, 255); $enc = encrypt_secret(json_encode($credentials)); $GLOBALS['conn_cache_drop'] = true;
    if ($id) {
        $pdo->prepare("UPDATE connectors SET credentials = ?, settings = ?, info = ?, label = COALESCE(?, label), checked_at = NOW() WHERE id = ? AND workspace_id = ?")
            ->execute([$enc, json_encode($settings), $info, $label, $id, $wid]);
        return $id;
    }
    $pdo->prepare("INSERT INTO connectors (workspace_id, provider, credentials, settings, info, label, checked_at) VALUES (?, ?, ?, ?, ?, ?, NOW())")
        ->execute([$wid, $provider, $enc, json_encode($settings), $info, $label]);
    return (int)$pdo->lastInsertId();
}

/* ---------- Higgsfield ---------- */

function hf_base(): string
{
    $mock = getenv('AI_MOCK_BASE');
    return $mock ? rtrim($mock, '/') . '/higgsfield' : 'https://api.higgsfield.ai';
}

/** طلب لـ Higgsfield. $path ممكن يبقى رابط كامل (status_url) بس لازم يكون على نفس الدومين */
function hf_request(array $c, string $method, string $path, ?array $body = null): array
{
    $url = strpos($path, 'https://') === 0 || strpos($path, 'http://') === 0 ? $path : hf_base() . $path;
    if (strpos($url, hf_base() . '/') !== 0) throw new Exception('Invalid Higgsfield URL');
    $ch = net_curl_init($url);
    $h = ['Accept: application/json', 'Authorization: Key ' . $c['key_id'] . ':' . $c['key_secret']];
    if ($body !== null) { $h[] = 'Content-Type: application/json'; curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE)); }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_HTTPHEADER => $h]);
    $raw = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($raw === false) throw new Exception(net_friendly('Higgsfield', (string)$err));
    $d = json_decode($raw, true) ?: [];
    if ($st === 401 || $st === 403) throw new Exception(t('مفتاح %s غير صحيح أو ليس له صلاحية.', 'Higgsfield'));
    if ($st >= 400) {
        $m = $d['detail'] ?? $d['message'] ?? ('HTTP ' . $st);
        throw new Exception(is_string($m) ? $m : json_encode($m, JSON_UNESCAPED_UNICODE));
    }
    return $d;
}

/** مكتبة الصور المولدة للشركة: uploads/ai/{wid}/ */
function hf_lib_dir(int $wid): string
{
    return UPLOADS_DIR . '/ai/' . $wid;
}

/** بيحفظ صورة من رابط في مكتبة الشركة ويرجع اسمها، أو null */
function hf_lib_save(int $wid, string $url): ?string
{
    $dir = hf_lib_dir($wid);
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    // safe_fetch: عناوين عامة بس وكل تحويل بيتفحص (حد 200 ميجا للفيديو)
    $r = safe_fetch($url, ['file' => true, 'max' => 200 * 1048576, 'timeout' => 60, 'headers' => []]);
    $ok = empty($r['err']); $tmp = $ok ? $r['file'] : tempnam(sys_get_temp_dir(), 'hf');
    $mime = $ok ? (string)mime_content_type($tmp) : '';
    $ext = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'video/mp4' => 'mp4'][$mime] ?? null;
    if (!$ok || !$ext || filesize($tmp) > ($ext === 'mp4' ? 200 : 25) * 1048576) { @unlink($tmp); return null; }
    $name = gmdate('Ymd-His') . '-' . substr(md5($url), 0, 10) . '.' . $ext;
    rename($tmp, $dir . '/' . $name);
    // رابط Higgsfield الأصلي (صالح 7 أيام) عشان تحويل الصورة لفيديو
    @file_put_contents($dir . '/' . $name . '.json', json_encode(['src' => $url, 't' => time()]));
    if (function_exists('media_sync_ai')) { try { media_sync_ai($wid); } catch (Throwable $e) {} }
    return $name;
}

/** آخر صور المكتبة (الأحدث الأول) */
function hf_lib_list(int $wid, int $limit = 24): array
{
    $files = glob(hf_lib_dir($wid) . '/*.{png,jpg,webp,mp4}', GLOB_BRACE) ?: [];
    rsort($files);
    return array_map('basename', array_slice($files, 0, $limit));
}

function hf_lib_valid(string $name): bool
{
    return (bool)preg_match('/^\d{8}-\d{6}-[a-f0-9]{10}\.(png|jpg|webp|mp4)$/', $name);
}

/** سطر نص مع زر نسخ داخل خطوات الربط */
function connector_copy(string $v): string
{
    return '<span class="cnd-copy"><code dir="ltr">' . e($v) . '</code><button type="button" data-cpy="' . e($v) . '">' . e(t('نسخ')) . '</button></span>';
}
