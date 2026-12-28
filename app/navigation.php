<?php
/**
 * تنظيم القائمة: كل عنصر في القائمة الجانبية ممكن يكون "مجموعة" صفحاتها بتظهر كتابات (tabs) فوق.
 * الأقسام الاختيارية (module) صاحب الشركة يقدر يقفلها من الإعدادات.
 */

function module_catalog(): array
{
    return [
        'tenders' => t('المنافسات'),
        'crm' => t('إدارة العملاء'),
        'competitors' => t('المنافسين'),
        'studio' => t('استوديو المحتوى'),
        'publishing' => t('النشر والمنشورات'),
        'inbox' => t('الرسائل والتعليقات'),
        'automations' => t('الردود التلقائية'),
        'whatsapp' => t('واتساب للبيزنس'),
        'analytics' => t('التحليلات'),
        'ads' => t('الإعلانات'),
        'gmb' => 'Google Business',
        'phone' => t('التليفون وSMS'),
        'knowledge' => t('قاعدة المعرفة'),
        'media' => t('مكتبة الوسائط'),
    ];
}

function disabled_modules(): array
{
    $d = json_decode((string)ws('disabled_modules'), true);
    return is_array($d) ? $d : [];
}

function module_enabled(?string $m): bool
{
    return $m === null || !in_array($m, disabled_modules(), true);
}

/* ---------- إعدادات الشركة: حالة موحّدة وحفظ واحد تستعمله الصفحة والمساعد ---------- */

/** يضبط شكل الإعدادات (نفس الشكل عند العرض وعند الحفظ، حتى تتطابق البصمة) */
function ws_settings_norm(array $w, string $country, string $lang): array
{
    $country = strtoupper($country); if (!isset(countries()[$country])) $country = '';
    $off = array_values(array_intersect(array_keys(module_catalog()), (array)(json_decode((string)($w['disabled_modules'] ?? '[]'), true) ?: []))); // مفاتيح أقسام لم تعد موجودة تُهمل
    sort($off);
    return ['name' => (string)$w['name'], 'timezone' => (string)$w['timezone'], 'off' => $off, 'country' => $country, 'lang' => in_array($lang, ['ar', 'en'], true) ? $lang : ''];
}
function ws_settings_hash(array $s): string { return md5(json_encode([$s['name'], $s['timezone'], $s['country'], $s['off'], $s['lang']])); }

/**
 * حفظ ذرّي: يقفل صف الشركة ويقرأ القيم الطازجة، يقارن بصمة النموذج (إن وُجدت)، يطبّق $mut على الحالة، ثم يسجّل الفروق ويُشعر المالكين.
 * يعيد ['ok' => bool, 'error' => ''|'conflict'|'db', 'chg' => [], 'state' => []]
 */
function ws_settings_apply(int $wid, callable $mut, ?string $base = null, string $via = ''): array
{
    $db = db(); $own = !$db->inTransaction();
    try {
        if ($own) $db->beginTransaction();
        $q = $db->prepare('SELECT name, timezone, disabled_modules FROM workspaces WHERE id = ? FOR UPDATE'); $q->execute([$wid]); $w = $q->fetch();
        if (!$w) throw new RuntimeException('workspace not found');
        $q = $db->prepare('SELECT name, value FROM settings WHERE name IN (?, ?)'); $q->execute(['country_' . $wid, 'ws_lang_' . $wid]);
        $sv = []; foreach ($q->fetchAll() as $r) $sv[$r['name']] = (string)$r['value'];
        $old = ws_settings_norm($w, $sv['country_' . $wid] ?? '', $sv['ws_lang_' . $wid] ?? '');
        if ($base !== null && !hash_equals(ws_settings_hash($old), $base)) { if ($own) $db->rollBack(); return ['ok' => false, 'error' => 'conflict', 'chg' => [], 'state' => $old]; }
        $new = $mut($old); sort($new['off']); $new['off'] = array_values($new['off']);
        $safe = function ($s) { return str_replace(';', ',', (string)$s); };
        $chg = [];
        if ($new['name'] !== $old['name']) $chg[] = 'name: ' . $safe($old['name']) . ' → ' . $safe($new['name']);
        if ($new['timezone'] !== $old['timezone']) $chg[] = 'timezone: ' . $old['timezone'] . ' → ' . $new['timezone'];
        if ($new['country'] !== $old['country']) $chg[] = 'country: ' . ($old['country'] ?: '-') . ' → ' . ($new['country'] ?: '-');
        if ($new['lang'] !== $old['lang']) $chg[] = 'language: ' . ($old['lang'] ?: '-') . ' → ' . ($new['lang'] ?: '-');
        if ($d = array_diff($new['off'], $old['off'])) $chg[] = 'off: ' . implode(',', $d);
        if ($d = array_diff($old['off'], $new['off'])) $chg[] = 'on: ' . implode(',', $d);
        $db->prepare('UPDATE workspaces SET name = ?, timezone = ?, disabled_modules = ? WHERE id = ?')->execute([$new['name'], $new['timezone'], json_encode($new['off']), $wid]);
        if ($new['country'] !== $old['country']) save_setting('country_' . $wid, $new['country']);
        if ($new['lang'] !== $old['lang']) save_setting('ws_lang_' . $wid, $new['lang']);
        if ($own) $db->commit();
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) $db->rollBack();
        unset($GLOBALS['__settings']); // القيم المخزّنة في الذاكرة قد لا تطابق ما أُلغي
        return ['ok' => false, 'error' => 'db', 'chg' => [], 'state' => []];
    }
    // نسخة الشركة المخزّنة في هذا الطلب تُحدَّث، حتى لا يُبنى استدعاء تالٍ على قيم قديمة
    if ((int)($GLOBALS['__ws_override']['id'] ?? 0) === $wid) $GLOBALS['__ws_override'] = ['name' => $new['name'], 'timezone' => $new['timezone'], 'disabled_modules' => json_encode($new['off'])] + $GLOBALS['__ws_override'];
    try { user_workspaces(true); } catch (Throwable $e) {}
    if ($chg) {
        log_activity('settings.update', settings_change_text(($via !== '' ? 'via: ' . $via . '; ' : '') . implode('; ', $chg)));
        try { // كل مالك غير من أجرى التغيير يصله إشعار، من الصفحة كان التغيير أو من المساعد أو من ربط خارجي
            $meId = function_exists('mcp_actor_id') ? mcp_actor_id() : (int)(current_user()['id'] ?? 0); $q = $db->prepare('SELECT name FROM users WHERE id = ?'); $q->execute([$meId]); $meName = (string)($q->fetchColumn() ?: '-');
            $q = $db->prepare("SELECT user_id FROM workspace_users WHERE workspace_id = ? AND role = 'owner' AND status = 'active' AND user_id <> ?"); $q->execute([$wid, $meId]);
            foreach ($q->fetchAll() as $o) if (function_exists('crm_notify')) crm_notify((int)$o['user_id'], null, 'settings', 'by: ' . $safe(mb_substr($meName, 0, 60)) . '; ' . implode('; ', $chg));
        } catch (Throwable $e) {}
    }
    return ['ok' => true, 'error' => '', 'chg' => $chg, 'state' => $new];
}

/** يحوّل وصف التغيير المخزَّن (name: … → …; off: crm,ads) إلى نص مفهوم بلغة القارئ */
function settings_change_text(string $raw): string
{
    if (!preg_match('/^(by|via|name|timezone|country|language|off|on): /', $raw)) return $raw; // إشعارات قديمة محفوظة نصًّا
    $seg = [];
    foreach (explode('; ', $raw) as $p) { if (preg_match('/^(by|via|name|timezone|country|language|off|on): (.*)$/su', $p, $m)) $seg[] = [$m[1], $m[2]]; elseif ($seg) $seg[count($seg) - 1][1] .= '; ' . $p; }
    $sep = lang() === 'ar' ? '، ' : ', '; $cs = countries(); $mods = module_catalog(); $by = ''; $out = [];
    $val = function (string $k, string $v) use ($cs) { if ($v === '-') return t('غير محدد'); if ($k === 'country' && isset($cs[$v])) return $cs[$v][lang() === 'ar' ? 'ar' : 'en']; return $k === 'language' ? ($v === 'ar' ? 'العربية' : 'English') : $v; };
    $lbl = ['name' => t('اسم الشركة'), 'timezone' => t('المنطقة الزمنية'), 'country' => t('الدولة'), 'language' => t('لغة الشركة الافتراضية')];
    foreach ($seg as [$k, $v]) {
        if ($k === 'by') { $by = $v; continue; }
        if ($k === 'via') { $out[] = t('عبر المساعد الذكي'); continue; }
        if ($k === 'off' || $k === 'on') { $out[] = ($k === 'off' ? t('أقسام أُوقفت') : t('أقسام فُعّلت')) . ': ' . implode($sep, array_map(function ($m) use ($mods) { return $mods[$m] ?? $m; }, explode(',', $v))); continue; }
        $ab = explode(' → ', $v, 2); $out[] = $lbl[$k] . ': ' . (isset($ab[1]) ? t('من %s إلى %s', $val($k, $ab[0]), $val($k, $ab[1])) : $v);
    }
    $s = implode(lang() === 'ar' ? '؛ ' : '; ', $out);
    if ($by === '-') $by = t('ربط خارجي');
    return $by !== '' ? t('%s عدّل إعدادات الشركة: %s', $by, $s) : $s;
}

/** عناصر القائمة بالترتيب. tabs = صفحات المجموعة. الظهور يتبع page_permission وحدها */
function nav_items(): array
{
    $owner = is_ws_owner();
    // القايمة مقسمة على رحلة المنصة: السوق ← المحتوى ← النشر ← التواصل مع العملاء ← النتائج، والإدارة في الآخر
    $s2 = t('السوق والفرص'); $sC = t('المحتوى'); $s3 = t('الوصول'); $s4 = t('التواصل مع العملاء'); $s6 = t('النتائج');
    $myWa = false; $uidN = (int)(current_user()['id'] ?? 0); if ($uidN && function_exists('uc_wa_ready') && uc_wa_ready() && uc_wa_mine($uidN)) $myWa = true;
    $myMail = $uidN && empty($_SESSION['impersonator']) && function_exists('mi_all') && mi_all($uidN, (int)ws('id')); // بريده الشخصي أو بريد مشترك في شركته
    $items = [
        ['key' => 'dashboard', 'label' => t('الرئيسية'), 'section' => ''],
        ['key' => 'crm_brief', 'label' => t('البريفنج اليومي'), 'section' => $s2, 'module' => 'crm'],
        ['key' => 'market_index', 'module' => 'tenders', 'label' => t('مركز المؤشرات'), 'section' => $s2],
        ['key' => 'tenders', 'module' => 'tenders', 'label' => t('المنافسات'), 'section' => $s2],
        ['key' => 'tender_awards', 'module' => 'tenders', 'label' => t('ترسيات العقود'), 'section' => $s2],
        ['key' => 'vendors', 'module' => 'crm', 'label' => t('الموردون'), 'section' => $s2],
        ['key' => 'competitors', 'module' => 'competitors', 'label' => t('المنافسين'), 'section' => $s2],
        ['key' => 'crm', 'label' => t('الشركات المستهدفة'), 'section' => $s2, 'module' => 'crm'],
        ['key' => 'prospects', 'label' => t('العملاء'), 'section' => $s2, 'module' => 'crm', 'also' => ['crm_doc', 'quote', 'crm_leads', 'crm_find'] + (module_enabled('analytics') ? [] : [3 => 'alerts'])],
        ['key' => 'crm_capture', 'label' => t('المصادر والإعدادات'), 'section' => $s2, 'module' => 'crm', 'also' => ['crm_settings']],
        ['key' => 'forms', 'label' => t('النماذج'), 'section' => $s2, 'module' => 'crm'],
        ['key' => 'crm_reports', 'label' => t('تقارير المبيعات'), 'section' => $s2, 'module' => 'crm'],
        // استوديو المحتوى
        ['key' => 'compose', 'module' => 'publishing', 'label' => t('منشور جديد'), 'section' => $sC],
        ['key' => 'designer', 'module' => 'studio', 'label' => t('المصمم'), 'section' => $sC],
        ['key' => 'content_plan', 'module' => 'studio', 'label' => t('إنشاء المحتوى'), 'section' => $sC],
        ['key' => 'content_bank', 'module' => 'studio', 'label' => t('مخزون المحتوى'), 'section' => $sC],
        ['key' => 'posts', 'module' => 'publishing', 'label' => t('المنشورات'), 'section' => $sC,
            // التقويم مش صفحة لوحده: هو طريقة عرض جوه «المنشورات». والموافقات وسجل النشر بيتفتحوا نافذة منبثقة من جوه الصفحة
            'also' => ['post_edit', 'queue', 'bulk', 'calendar', 'approvals', 'post_log']],
        // الإعلانات: بندين رئيسيين من غير قائمة منسدلة. منشئ الحملات والحملة السريعة جوه «الحملات الإعلانية»
        ['key' => 'ad_builder', 'label' => t('الحملات الإعلانية'), 'section' => $s3, 'module' => 'ads', 'also' => ['ads', 'ad_campaign', 'ad_report', 'ad_create', 'leads']],
        ['key' => 'ad_audiences', 'label' => t('الجماهير'), 'section' => $s3, 'module' => 'ads'],
        ['key' => 'waiting', 'module' => 'inbox', 'label' => t('بانتظار ردّنا'), 'section' => $s4],
        ['key' => 'inbox', 'module' => 'inbox', 'label' => t('الرسائل'), 'section' => $s4],
        ['key' => 'comments', 'module' => 'inbox', 'label' => t('التعليقات'), 'section' => $s4],
        ...($myMail ? [['key' => 'mail', 'label' => t('البريد'), 'section' => $s4]] : []),
        ...($uidN && empty($_SESSION['impersonator']) && function_exists('mc_get') && (mc_get($uidN) || uc_ms_ready()) ? [['key' => 'ms_copilot', 'label' => t('اسأل Copilot'), 'section' => $s4]] : []),
        ['key' => 'automations', 'label' => t('الردود التلقائية'), 'section' => $s4, 'module' => 'automations', 'also' => ['workflows']],
        ['key' => 'gmb', 'label' => 'Google Business', 'section' => $s4, 'module' => 'gmb',
            'tabs' => ['gmb_reviews' => t('التقييمات'), 'gmb_location' => t('بيانات الفرع'), 'gmb_media' => t('الصور')]],
        ['key' => 'whatsapp', 'label' => t('واتساب'), 'section' => $s4, 'module' => 'whatsapp',
            'tabs' => ($myWa ? ['my_wa' => t('واتساب الشخصي')] : []) + ['broadcasts' => t('رسائل جماعية'), 'contacts' => t('جهات الاتصال'), 'wa_templates' => t('القوالب'), 'sequences' => t('رسائل متتابعة'), 'wa_profile' => t('البروفايل')]],
        ['key' => 'phone', 'label' => t('التليفون'), 'section' => $s4, 'module' => 'phone',
            'tabs' => ['phone_numbers' => t('الأرقام'), 'calls' => t('المكالمات'), 'sms' => 'SMS', 'sms_mine' => t('رقمي')], 'also' => ['phone_kyc']],
        ['key' => 'analytics', 'label' => t('التحليلات'), 'section' => $s6, 'module' => 'analytics', 'also' => ['inbox_analytics', 'reports', 'report_print', 'alerts']],
        ['key' => 'goals', 'label' => t('الأهداف'), 'section' => $s6, 'module' => 'analytics'],
        ['key' => 'knowledge', 'module' => 'knowledge', 'label' => t('قاعدة المعرفة'), 'section' => t('الإدارة')],
        ['key' => 'media', 'module' => 'media', 'label' => t('مكتبة الوسائط'), 'section' => t('الإدارة')],
        ['key' => 'accounts', 'label' => t('الحسابات المربوطة'), 'section' => t('الإدارة')],
        ['key' => 'connectors', 'label' => t('التكاملات'), 'section' => t('الإدارة')],
        ['key' => 'assistant', 'label' => t('إعدادات الذكاء الاصطناعي'), 'section' => t('الإدارة')],
        ['key' => 'connect_ai', 'label' => t('المساعد الخارجي'), 'section' => t('الإدارة')],
        ['key' => 'settings', 'label' => t('إعدادات الشركة'), 'section' => t('الإدارة'),
            'tabs' => ['settings' => t('الإعدادات العامة'), 'team' => t('الفريق')]],
    ];
    if (is_admin()) {
        $items[] = ['key' => 'admin', 'label' => t('إدارة المنصة'), 'section' => t('النظام'),
            'tabs' => ['admin' => t('نظرة عامة'), 'admin_workspaces' => t('الشركات'), 'admin_users' => t('المستخدمين'), 'admin_activity' => t('سجل النشاط'), 'admin_compare' => t('مقارنة الشركات'), 'admin_wa' => t('محادثات واتساب'), 'admin_integrations' => t('تكاملات المنصة'), 'admin_partners' => t('الشركاء'), 'styleguide' => t('نظام التصميم'), 'system' => t('إعدادات المنصة')]];
    }
    $out = [];
    foreach ($items as $i) { if (!empty($i['mine_wa']) && !$myWa) continue;
        if (!module_enabled($i['module'] ?? null)) continue;
        if (!empty($i['apollo']) && (!function_exists('crm_apollo_connected') || !crm_apollo_connected())) continue; // مزايا Apollo بتظهر لو مربوط (حتى لو المفتاح محتاج إصلاح، عشان الصفحة تشرح السبب)
        if ($i['key'] === 'admin') { $out[] = $i; continue; }
        // التابات اللي مالوش صلاحية عليها بتختفي، ولو مفضلش حاجة العنصر كله بيختفي
        if (isset($i['tabs'])) {
            $i['tabs'] = array_filter($i['tabs'], function ($tk) { $p = page_permission($tk); return ($p === null || can($p)) && module_enabled(page_module($tk)); }, ARRAY_FILTER_USE_KEY);
            if (!$i['tabs']) continue;
        } else {
            $p = page_permission($i['key']);
            if ($p !== null && !can($p)) continue;
        }
        $out[] = $i;
    }
    return $out;
}

/** العنصر اللي الصفحة دي تابعة له */
function nav_item_for(string $page): ?array
{
    foreach (nav_items() as $i) {
        if ($i['key'] === $page || isset($i['tabs'][$page]) || in_array($page, $i['also'] ?? [], true)) {
            return $i;
        }
    }
    return null;
}

/** الصفحة دي تبع قسم مقفول؟ */
function module_pages(): array
{
    return [
        'crm' => ['crm', 'vendors', 'crm_find', 'prospects', 'crm_leads', 'crm_reports', 'crm_capture', 'crm_settings', 'crm_doc', 'quote', 'crm_brief', 'forms'],
        'automations' => ['automations', 'workflows'],
        'whatsapp' => ['broadcasts', 'wa_templates', 'contacts', 'sequences', 'wa_profile'],
        'analytics' => ['analytics', 'inbox_analytics', 'reports', 'report_print', 'goals'],
        'ads' => ['ads', 'ad_builder', 'ad_create', 'ad_audiences', 'leads', 'ad_campaign', 'ad_report'],
        'gmb' => ['gmb_reviews', 'gmb_location', 'gmb_media'],
        'phone' => ['phone_numbers', 'sms', 'calls', 'phone_kyc', 'sms_mine'],
        'tenders' => ['tenders', 'tender_awards', 'market_index', 'market_party'],
        'competitors' => ['competitors'],
        'studio' => ['designer', 'content_bank', 'content_plan'],
        'publishing' => ['compose', 'posts', 'calendar', 'approvals', 'post_log', 'post_edit', 'queue', 'bulk'],
        'inbox' => ['waiting', 'inbox', 'comments'],
        'knowledge' => ['knowledge'],
        'media' => ['media'],
    ];
}

function page_module(string $page): ?string
{
    foreach (module_pages() as $m => $pages) {
        if (in_array($page, $pages, true)) return $m;
    }
    return null;
}

/** رابط عنصر القائمة: أول تاب مسموح */
function nav_href(array $i): string
{
    return url(isset($i['tabs']) ? array_key_first($i['tabs']) : $i['key']);
}

/** صفحات الأقسام المقفولة للشركة الحالية (عشان نخفي الروابط اللي بتوديلها) */
function disabled_pages(): array
{
    $out = []; $mp = module_pages();
    foreach (disabled_modules() as $m) $out = array_merge($out, $mp[$m] ?? []);
    return array_values(array_unique($out));
}
