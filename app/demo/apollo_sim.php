<?php
/**
 * محاكي Apollo للديمو. بيانات اصطناعية بالكامل:
 * - الدومينات .example (محجوزة، مش بتوصل لحد)
 * - الإيميلات على نفس الدومينات، والأرقام من نطاق 555 الوهمي
 * بيتوصّل عن طريق crm_fake() الموجود أصلًا في المنصة، فمفيش أي طلب شبكة.
 */

function demo_apollo_pool(): array
{
    return [
        'first' => ['أحمد', 'محمد', 'سارة', 'نورة', 'خالد', 'فيصل', 'ريم', 'عبدالله', 'لمى', 'يوسف', 'هند', 'ماجد', 'دانة', 'تركي', 'رهف', 'عمر', 'مها', 'سلطان', 'جود', 'بدر'],
        'last' => ['العتيبي', 'القحطاني', 'الشمري', 'الحربي', 'الدوسري', 'الزهراني', 'المطيري', 'الغامدي', 'السبيعي', 'العنزي', 'الكعبي', 'المنصوري', 'الهاجري', 'البلوشي', 'الرميثي'],
        'titles' => ['مدير التسويق', 'المدير التنفيذي', 'مدير المبيعات', 'مدير المشتريات', 'رئيس قسم التحول الرقمي', 'مدير العمليات', 'المدير المالي', 'مدير تقنية المعلومات', 'مدير الموارد البشرية', 'مؤسس وشريك'],
        'cities' => [['الرياض', 'Saudi Arabia'], ['جدة', 'Saudi Arabia'], ['الدمام', 'Saudi Arabia'], ['دبي', 'United Arab Emirates'], ['أبوظبي', 'United Arab Emirates'], ['الكويت', 'Kuwait'], ['الدوحة', 'Qatar'], ['المنامة', 'Bahrain'], ['مسقط', 'Oman'], ['القاهرة', 'Egypt']],
        'industries' => ['retail', 'real estate', 'restaurants', 'education management', 'hospital & health care', 'information technology & services', 'marketing & advertising', 'construction', 'financial services', 'logistics & supply chain'],
        'co1' => ['مجموعة', 'شركة', 'مؤسسة', 'بيت', 'دار', 'مركز'],
        'co2' => ['النخبة', 'الأفق', 'الريادة', 'المسار', 'الواحة', 'الإتقان', 'السحاب', 'البيان', 'الجسر', 'المدار', 'النماء', 'الرواد', 'الصفوة', 'التميز', 'الركيزة', 'المرسى'],
        'co3' => ['التجارية', 'القابضة', 'للتقنية', 'للتطوير', 'للخدمات', 'الطبية', 'للتعليم', 'للتسويق', 'العقارية', 'للأغذية'],
    ];
}

/** شركة اصطناعية ثابتة من رقم (نفس الرقم = نفس الشركة دايمًا) */
function demo_apollo_org(int $n, array $hint = []): array
{
    $P = demo_apollo_pool(); mt_srand($n * 7919 + 13);
    $name = $P['co1'][mt_rand(0, 5)] . ' ' . $P['co2'][mt_rand(0, 15)] . ' ' . $P['co3'][mt_rand(0, 9)];
    [$city, $country] = $P['cities'][mt_rand(0, 9)];
    if (!empty($hint['loc'])) { foreach ($P['cities'] as $c) if (stripos($hint['loc'], $c[1]) !== false || mb_stripos($hint['loc'], $c[0]) !== false) { [$city, $country] = $c; break; } }
    $emp = [8, 25, 60, 140, 320, 750, 1800, 5200][mt_rand(0, 7)];
    $dom = 'co' . $n . '.example';
    return ['id' => 'demo_org_' . $n, 'name' => $name, 'website_url' => 'https://' . $dom, 'primary_domain' => $dom, 'domain' => $dom,
        'industry' => $hint['industry'] ?? $P['industries'][mt_rand(0, 9)], 'estimated_num_employees' => $emp, 'city' => $city, 'country' => $country,
        'founded_year' => mt_rand(1985, 2021), 'linkedin_url' => '', 'logo_url' => '', 'phone' => '+966 11 555 ' . str_pad((string)($n % 10000), 4, '0', STR_PAD_LEFT),
        'annual_revenue_printed' => mt_rand(2, 900) . 'M', 'latest_funding_stage' => ['', 'Seed', 'Series A', 'Series B', ''][mt_rand(0, 4)], 'total_funding_printed' => '',
        'technology_names' => array_slice(['Shopify', 'Salla', 'Zid', 'Google Analytics', 'Meta Pixel', 'HubSpot', 'WordPress', 'Zoho', 'Odoo', 'AWS'], mt_rand(0, 5), 4),
        'short_description' => 'شركة اصطناعية للعرض التجريبي — ليست جهة حقيقية.'];
}

function demo_apollo_person(int $n, array $f = []): array
{
    $P = demo_apollo_pool(); mt_srand($n * 104729 + 7);
    $first = $P['first'][mt_rand(0, 19)]; $last = $P['last'][mt_rand(0, 14)];
    $titles = (array)($f['person_titles'] ?? []); $title = $titles ? $titles[mt_rand(0, count($titles) - 1)] : $P['titles'][mt_rand(0, 9)];
    $orgN = intdiv($n, 3) + 1;
    $loc = implode(' ', (array)($f['person_locations'] ?? []));
    $o = demo_apollo_org($orgN, ['loc' => $loc]);
    if ($r = (array)($f['organization_num_employees_ranges'] ?? [])) { [$lo, $hi] = array_map('intval', explode(',', (string)$r[$n % count($r)]) + [1, 1]); $o['estimated_num_employees'] = $hi > $lo ? $lo + ($n * 37) % ($hi - $lo) : max($lo, 1); }
    if (($k = trim((string)($f['q_keywords'] ?? ''))) !== '') $o['industry'] = $k;
    mt_srand($n * 31 + 1);
    return ['id' => 'demo_p_' . $n, 'first_name' => $first, 'last_name' => $last, 'last_name_obfuscated' => mb_substr($last, 0, 2) . '***', 'name' => $first . ' ' . $last,
        'title' => $title, 'city' => $o['city'], 'country' => $o['country'], 'organization_id' => $o['id'], 'organization' => $o,
        'has_email' => true, 'has_direct_phone' => mt_rand(0, 3) ? 'Yes' : 'No', 'linkedin_url' => '',
        'email' => 'p' . $n . '@' . $o['primary_domain'], 'email_status' => 'verified',
        'phone_numbers' => [['sanitized_number' => '+9665550' . str_pad((string)($n % 100000), 5, '0', STR_PAD_LEFT), 'type' => 'mobile']]];
}

function demo_apollo(string $path, array $body, string $method = 'POST'): array
{
    if (function_exists('demo_sim_log')) demo_sim_log('apollo');
    $page = max(1, (int)($body['page'] ?? 1)); $per = max(1, min(100, (int)($body['per_page'] ?? 25)));
    $seed = abs(crc32(json_encode(array_diff_key($body, ['page' => 1, 'per_page' => 1]), JSON_UNESCAPED_UNICODE))) % 50000;
    $total = 180 + $seed % 900;
    $p = parse_url($path, PHP_URL_PATH) ?: $path;
    if ($p === '/mixed_people/api_search') {
        $out = [];
        for ($i = 0; $i < $per && ($page - 1) * $per + $i < $total; $i++) $out[] = demo_apollo_person($seed * 100 + ($page - 1) * $per + $i, $body);
        return ['people' => $out, 'total_entries' => $total, 'pagination' => ['page' => $page, 'per_page' => $per, 'total_entries' => $total, 'total_pages' => (int)ceil($total / $per)]];
    }
    if ($p === '/mixed_companies/search') {
        $out = [];
        for ($i = 0; $i < $per && ($page - 1) * $per + $i < $total; $i++) $out[] = demo_apollo_org($seed * 100 + ($page - 1) * $per + $i);
        return ['organizations' => $out, 'accounts' => [], 'pagination' => ['page' => $page, 'per_page' => $per, 'total_entries' => $total]];
    }
    if ($p === '/people/match') {
        $id = (string)($body['id'] ?? '');
        $n = preg_match('/^demo_p_(\d+)$/', $id, $m) ? (int)$m[1] : abs(crc32(($body['email'] ?? '') . ($body['first_name'] ?? '') . ($body['organization_name'] ?? ''))) % 9000000;
        $pp = demo_apollo_person($n);
        if (!empty($body['first_name'])) { $pp['first_name'] = (string)$body['first_name']; $pp['last_name'] = (string)($body['last_name'] ?? ''); $pp['name'] = trim($pp['first_name'] . ' ' . $pp['last_name']); }
        return ['person' => $pp];
    }
    if ($p === '/organizations/enrich') {
        $d = strtolower((string)($body['domain'] ?? ''));
        $o = demo_apollo_org(abs(crc32($d)) % 900000);
        if ($d !== '') { $o['primary_domain'] = $o['domain'] = $d; $o['website_url'] = 'https://' . $d; $o['name'] = ucfirst(explode('.', $d)[0]); }
        return ['organization' => $o];
    }
    if (preg_match('#^/organizations/[^/]+/job_postings$#', $p)) {
        $jobs = []; foreach (['مدير تسويق رقمي', 'أخصائي مبيعات', 'مطوّر واجهات', 'مدير مشتريات', 'أخصائي خدمة عملاء'] as $i => $t) $jobs[] = ['title' => $t, 'url' => '', 'city' => 'الرياض', 'country' => 'Saudi Arabia', 'posted_at' => date('Y-m-d', time() - $i * 6 * 86400)];
        return ['organization_job_postings' => $jobs];
    }
    if ($p === '/news_articles/search') {
        return ['news_articles' => [
            ['title' => 'الشركة تعلن التوسع بفرع جديد (خبر تجريبي)', 'url' => '', 'published_at' => date('Y-m-d', time() - 12 * 86400), 'event_categories' => ['expansion']],
            ['title' => 'إطلاق منصة رقمية جديدة للعملاء (خبر تجريبي)', 'url' => '', 'published_at' => date('Y-m-d', time() - 40 * 86400), 'event_categories' => ['launch']],
        ]];
    }
    if ($p === '/email_accounts') return ['email_accounts' => [['id' => 'demo_mail_1', 'email' => 'sales@demo.example', 'active' => true]]];
    if ($p === '/emailer_campaigns/search') return ['emailer_campaigns' => [
        ['id' => 'demo_seq_1', 'name' => 'متابعة العملاء الجدد', 'active' => true, 'num_steps' => 3, 'unique_scheduled' => 42, 'unique_delivered' => 318, 'unique_opened' => 141, 'unique_replied' => 27],
        ['id' => 'demo_seq_2', 'name' => 'عرض الربع القادم', 'active' => false, 'num_steps' => 4, 'unique_scheduled' => 0, 'unique_delivered' => 205, 'unique_opened' => 88, 'unique_replied' => 12]], 'pagination' => ['total_entries' => 2]];
    if ($p === '/emailer_messages/search') return ['emailer_messages' => [], 'pagination' => ['total_entries' => 0]];
    if ($p === '/contacts') return ['contact' => ['id' => 'demo_c_' . mt_rand(1000, 9999)]];
    if (strpos($p, '/emailer_campaigns/') === 0) return ['ok' => true, 'contacts' => []];
    return [];
}
