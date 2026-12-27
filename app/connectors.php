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
            'name' => 'Zernio', 'category' => 'social',
            'logo' => 'Z',
            'description' => t('النشر والجدولة والرسائل والتعليقات على السوشيال ميديا.'),
            'docs' => '',
            'help' => t('حط مفتاح الـ API اللي استلمته من مزود الخدمة.'),
            'color' => '#111827',
            'fields' => [
                ['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'sk_...'],
            ],
            // بيتأكد إن المفاتيح شغالة قبل الحفظ. يرجع وصف قصير أو يرمي Exception
            'test' => function (array $c): string {
                $profiles = (new Zernio($c['api_key']))->profiles();
                return count($profiles) . ' Profile';
            },
        ],
        'sms_gate' => [
            'name' => t('رقمي من موبايل أندرويد'), 'category' => 'phone', 'single' => true, 'owner_only' => true,
            'logo' => 'SIM', 'color' => '#16A34A',
            'description' => t('ابعت واستقبل SMS من رقمك نفسه (أي شبكة، أي دولة) عن طريق موبايل أندرويد عليه تطبيق SMS Gateway المفتوح المصدر.'),
            'docs' => 'https://docs.sms-gate.app/',
            'help' => t('نزّل تطبيق SMS Gateway for Android على الموبايل اللي فيه الخط، افتح Settings ← Cloud server وسجّل، وانسخ اليوزر والباسورد من هناك.'),
            'fields' => [
                ['key' => 'server', 'label' => t('السيرفر'), 'type' => 'select', 'options' => ['cloud' => t('سحابة التطبيق (الأسهل)'), 'private' => t('سيرفر خاص بيك')], 'default' => 'cloud'],
                ['key' => 'url', 'label' => t('رابط السيرفر الخاص (للسيرفر الخاص بس)'), 'placeholder' => 'https://sms.yourdomain.com', 'optional' => true],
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
        'apollo' => [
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
            'name' => t('منافسات اعتماد (Apify) — اختياري'), 'category' => 'sales', 'single' => true, 'owner_only' => true,
            'logo' => 'E', 'color' => '#0E7C3A',
            'description' => t('مش محتاجه: المنافسات بتتسحب من اعتماد مباشرةً ومجانًا. ده احتياطي بس لو اعتماد حجب سحبنا المباشر.'),
            'docs' => 'https://console.apify.com/settings/integrations',
            'help' => t('اختياري. المنافسات بتتسحب مجانًا من غير أي ربط. اربط Apify بس لو لقيت صفحة المنافسات مش بتتحدث (حجب). من apify.com: Settings ← API & Integrations ← انسخ المفتاح.'),
            'fields' => [
                ['key' => 'api_key', 'label' => 'API Token', 'secret' => true],
                ['key' => 'actor', 'label' => t('الخدمة'), 'type' => 'select', 'default' => 'publicmoney~etimad-tender-scraper', 'options' => [
                    'publicmoney~etimad-tender-scraper' => t('الأرخص (0.002 دولار للمنافسة، من غير الفرع والكراسة)'),
                    'dottti~etimad-tender-radar' => t('بيانات كاملة (0.005 دولار للمنافسة)')]],
            ],
            'test' => function (array $c): string { tnd_apify_req('GET', '/v2/users/me', null, (string)$c['api_key']); return t('المفتاح شغال. المنافسات هتتسحب في التشغيل اليومي، أو من زرار "اسحب الآن" في صفحة المنافسات.'); },
        ],
        'smtp' => [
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
            ]], ['title' => t('طريقة الربط بـ Outlook / Hotmail'), 'steps' => [
                e(t('فعّل التحقق بخطوتين من حساب Microsoft: الأمان ← خيارات الأمان المتقدمة.')) . ' <a href="https://account.microsoft.com/security" target="_blank" rel="noopener" class="underline">account.microsoft.com</a>',
                e(t('من الصفحة نفسها أنشئ «كلمة مرور تطبيق» وانسخها.')),
                e(t('خادم SMTP:')) . ' <code dir="ltr">smtp-mail.outlook.com</code> — ' . e(t('المنفذ:')) . ' <code>587</code> — ' . e(t('التشفير:')) . ' TLS (587)',
                e(t('اسم المستخدم: بريدك كاملًا، مثل')) . ' <code dir="ltr">you@outlook.com</code>' . e(t('، وكلمة المرور: كلمة مرور التطبيق.')),
                e(t('تنبيه: أوقفت Microsoft تسجيل الدخول بكلمة المرور لبعض حسابات Outlook الشخصية، فإن فشل الاختبار استخدم Gmail أو بريد نطاق شركتك.')),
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
                ['key' => 'port', 'label' => t('البورت'), 'placeholder' => '465', 'default' => '465'],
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
            'name' => 'OpenRouter', 'category' => 'ai',
            'logo' => 'AI',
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
            'name' => 'Anthropic (Claude)', 'category' => 'ai', 'ai_models' => true,
            'logo' => 'A', 'color' => '#D97757',
            'description' => t('موديلات Claude للمساعد الذكي. الافتراضي Haiku لأنه الأسرع والأرخص.'),
            'docs' => 'https://console.anthropic.com/settings/keys',
            'help' => t('المفتاح من console.anthropic.com ← API Keys. يتطلب رصيدًا مدفوعًا.'),
            'fields' => [['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'sk-ant-...']],
            'test' => function (array $c): string {
                return t('%s موديل متاح', count(ai_test_key('anthropic', $c['api_key'])));
            },
        ],
        'openai' => [
            'name' => 'OpenAI', 'category' => 'ai', 'ai_models' => true,
            'logo' => 'O', 'color' => '#10A37F',
            'description' => t('موديلات GPT للمساعد الذكي. الافتراضي موديل mini لأنه الأرخص.'),
            'docs' => 'https://platform.openai.com/api-keys',
            'help' => t('المفتاح من platform.openai.com ← API keys. يتطلب رصيدًا مدفوعًا.'),
            'fields' => [['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'sk-...']],
            'test' => function (array $c): string {
                return t('%s موديل متاح', count(ai_test_key('openai', $c['api_key'])));
            },
        ],
        'gemini' => [
            'name' => 'Google Gemini', 'category' => 'ai', 'ai_models' => true,
            'logo' => 'G', 'color' => '#4285F4',
            'description' => t('موديلات Gemini للمساعد الذكي. فيه حصة مجانية يومية.'),
            'docs' => 'https://aistudio.google.com/apikey',
            'help' => t('المفتاح من aistudio.google.com ← Get API key. الخطة المجانية كافية للاستخدام الخفيف.'),
            'fields' => [['key' => 'api_key', 'label' => 'API Key', 'secret' => true, 'placeholder' => 'AIza...']],
            'test' => function (array $c): string {
                return t('%s موديل متاح', count(ai_test_key('gemini', $c['api_key'])));
            },
        ],
        'higgsfield' => [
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
        // صور مجانية للمصمم (Pexels): البحث بيعدّي من السيرفر، والصورة المختارة بتتحفظ في مكتبة الوسائط
        'pexels' => [
            'name' => 'Pexels', 'category' => 'creative', 'single' => true,
            'logo' => 'P', 'color' => '#05A081',
            'description' => t('مكتبة صور مجانية للاستخدام التجاري جوه المصمم.'),
            'docs' => 'https://www.pexels.com/api/',
            'help' => t('أوقف Pexels إصدار مفاتيح جديدة مؤقتًا. إن كان لديك مفتاح سابق فاربطه، وإلا فالصور المجانية تعمل في المصمم دون ربط، أو اربط Pixabay.'),
            'fields' => [['key' => 'api_key', 'label' => 'API Key', 'secret' => true]],
            'test' => function (array $c): string {
                $r = pexels_request($c, '/v1/curated', ['per_page' => 1]);
                return t('المفتاح يعمل');
            },
        ],
        'pixabay' => [
            'name' => 'Pixabay', 'category' => 'creative', 'single' => true,
            'logo' => 'P', 'color' => '#2EC66D',
            'description' => t('ملايين الصور المجانية للاستخدام التجاري داخل المصمم.'),
            'docs' => 'https://pixabay.com/api/docs/',
            'help' => t('سجّل مجانًا في pixabay.com ثم افتح pixabay.com/api/docs وأنت مسجّل: يظهر مفتاحك أمام key في جدول Parameters.'),
            'fields' => [['key' => 'api_key', 'label' => 'API Key', 'secret' => true]],
            'test' => function (array $c): string { stock_get('pixabay', $c, ['per_page' => 3, 'safesearch' => 'true']); return t('المفتاح يعمل'); },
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
    static $cache = [];
    if (!empty($GLOBALS['conn_cache_drop'])) { $cache = []; $GLOBALS['conn_cache_drop'] = false; } // حُفظ اتصال في هذا الطلب: لا نقرأ نسخة قديمة
    $wid = $workspaceId ?? (int)ws('id');
    if (!$wid) {
        return [];
    }
    $k = $wid . ':' . $provider;
    if (!array_key_exists($k, $cache)) {
        $st = db()->prepare("SELECT * FROM connectors WHERE workspace_id = ? AND provider = ? ORDER BY id");
        $st->execute([$wid, $provider]);
        $rows = $st->fetchAll();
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
    $enc = encrypt_secret(json_encode($credentials)); $GLOBALS['conn_cache_drop'] = true;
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
/** مصدر الصور المجانية في المصمم: المربوط أولًا، وإلا Openverse بلا مفتاح (صور الملكية العامة فقط، فلا تحتاج نسبة) */
function stock_source(): array
{
    foreach (['pexels' => 'Pexels', 'pixabay' => 'Pixabay'] as $p => $n) if (($c = connector($p)) && trim((string)($c['credentials']['api_key'] ?? '')) !== '') return [$p, $n, $c['credentials']];
    return ['openverse', 'Openverse', []];
}

/** طلب لـ Pixabay أو Openverse. النتيجة تُحفظ يومًا: كلاهما يحدّ عدد الطلبات */
function stock_get(string $src, array $cred, array $q, string $path = ''): array
{
    $name = $src === 'pixabay' ? 'Pixabay' : 'Openverse';
    $f = sys_get_temp_dir() . '/aipush_stock_' . md5(json_encode([$src, $q, $path, $cred ? hash('sha256', (string)$cred['api_key']) : ''])) . '.json';
    if (is_file($f) && filemtime($f) > time() - 86400 && is_array($j = json_decode((string)@file_get_contents($f), true))) return $j;
    if ($src === 'pixabay') $q = ['key' => (string)($cred['api_key'] ?? '')] + $q;
    $ch = net_curl_init(($src === 'pixabay' ? 'https://pixabay.com/api/' : 'https://api.openverse.org/v1/images/') . $path . ($q ? '?' . http_build_query($q) : ''));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: Mozilla/5.0 (compatible; photo-search)']]);
    $raw = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($raw === false) throw new Exception(net_friendly($name, (string)$err));
    if ($st === 429) throw new Exception(t('كثُر البحث في %s الآن. حاول بعد دقيقة.', $name));
    if ($src === 'pixabay' && ($st === 401 || $st === 403 || ($st === 400 && stripos((string)$raw, 'api key') !== false))) throw new Exception(t('مفتاح %s غير صحيح أو ليس له صلاحية.', $name));
    $j = json_decode((string)$raw, true);
    if ($st >= 400 || !is_array($j)) throw new Exception(t('خطأ من %s (%s)', $name, $st));
    @file_put_contents($f, $raw, LOCK_EX); return $j;
}

/** بحث في مصدر الصور. يعيد [العناصر، هل توجد صفحة تالية] */
function stock_search(string $src, array $cred, string $q, int $page): array
{
    if ($src === 'pexels') {
        $r = pexels_request($cred, $q !== '' ? '/v1/search' : '/v1/curated', ($q !== '' ? ['query' => $q] : []) + ['per_page' => 24, 'page' => $page]);
        return [array_map(function ($p) { return ['id' => (string)(int)$p['id'], 'thumb' => (string)($p['src']['medium'] ?? ''), 'w' => (int)$p['width'], 'h' => (int)$p['height'], 'by' => (string)($p['photographer'] ?? ''), 'alt' => (string)($p['alt'] ?? '')]; }, (array)($r['photos'] ?? [])), !empty($r['next_page'])];
    }
    if ($src === 'pixabay') {
        $r = stock_get($src, $cred, ($q !== '' ? ['q' => $q] : ['editors_choice' => 'true']) + ['image_type' => 'photo', 'safesearch' => 'true', 'per_page' => 24, 'page' => $page]);
        return [array_map(function ($p) { return ['id' => (string)(int)$p['id'], 'thumb' => (string)($p['webformatURL'] ?? $p['previewURL'] ?? ''), 'w' => max(1, (int)($p['imageWidth'] ?? 1)), 'h' => max(1, (int)($p['imageHeight'] ?? 1)), 'by' => (string)($p['user'] ?? ''), 'alt' => (string)($p['tags'] ?? '')]; }, (array)($r['hits'] ?? [])), $page * 24 < (int)($r['totalHits'] ?? 0)];
    }
    if ($page > 12) return [[], false];
    $r = stock_get($src, [], ['q' => $q !== '' ? $q : 'business office', 'license' => 'cc0,pdm', 'category' => 'photograph', 'size' => 'large,medium', 'page_size' => 20, 'page' => $page]);
    $o = []; foreach ((array)($r['results'] ?? []) as $p) if (empty($p['mature']) && !empty($p['id'])) $o[] = ['id' => (string)$p['id'], 'thumb' => (string)($p['thumbnail'] ?? $p['url'] ?? ''), 'w' => max(1, (int)($p['width'] ?? 0) ?: 4), 'h' => max(1, (int)($p['height'] ?? 0) ?: 3), 'by' => (string)($p['creator'] ?? ''), 'alt' => (string)($p['title'] ?? '')];
    return [$o, $page < min(12, (int)($r['page_count'] ?? 0))];
}

/** الصورة المختارة: [رابط التنزيل، المصوّر]. '' = لم تعد متاحة */
function stock_photo(string $src, array $cred, string $id): array
{
    if ($src === 'pexels') { $p = pexels_request($cred, '/v1/photos/' . (int)$id); return [(string)($p['src']['large2x'] ?? $p['src']['large'] ?? ''), (string)($p['photographer'] ?? '')]; }
    if ($src === 'pixabay') { $p = (array)(stock_get($src, $cred, ['id' => (int)$id])['hits'][0] ?? []); return [(string)($p['largeImageURL'] ?? ''), (string)($p['user'] ?? '')]; }
    if (!preg_match('/^[0-9a-f-]{36}$/', $id)) return ['', ''];
    $p = stock_get($src, [], [], $id . '/'); return in_array($p['license'] ?? '', ['cc0', 'pdm'], true) ? [(string)($p['url'] ?? ''), (string)($p['creator'] ?? '')] : ['', ''];
}

/** طلب لـ Pexels (في الاختبارات بس ممكن يتوجه لسيرفر محلي) */
function pexels_request(array $c, string $path, array $q = []): array
{
    $base = getenv('UI_FIXTURES') && getenv('PEXELS_BASE') ? (string)getenv('PEXELS_BASE') : 'https://api.pexels.com';
    $ch = net_curl_init($base . $path . ($q ? '?' . http_build_query($q) : ''));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => ['Authorization: ' . $c['api_key'], 'Accept: application/json']]);
    $raw = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($raw === false) throw new Exception(net_friendly('Pexels', (string)$err));
    if ($st === 401 || $st === 403) throw new Exception(t('مفتاح %s غير صحيح أو ليس له صلاحية.', 'Pexels'));
    if ($st >= 400) throw new Exception(t('خطأ من %s (%s)', 'Pexels', $st));
    return json_decode($raw, true) ?: [];
}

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
