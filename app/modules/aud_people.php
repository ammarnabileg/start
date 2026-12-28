<?php
/** أشخاص الجماهير المرفوعة: من نص أو ملف أو شريحة من عملاء الشركة. من ألغى الاشتراك يُستبعد دائمًا */

const AUD_CRM_MAX = 50000;
/** الأنواع اللي Zernio بيقدر ينشئها على كل منصة (من التوثيق) */
function aud_types_for(string $plat): array
{
    $m = ['metaads' => ['meta_engagement', 'website', 'customer_list', 'lookalike'], 'facebookads' => ['meta_engagement', 'website', 'customer_list', 'lookalike'], 'instagramads' => ['meta_engagement', 'website', 'customer_list', 'lookalike'],
        'linkedinads' => ['engagement', 'company_list', 'website_retargeting', 'customer_list'], 'redditads' => ['website', 'customer_list'], 'microsoftads' => ['website', 'customer_list'], 'tiktokads' => ['tiktok_engagement', 'website', 'customer_list', 'lookalike'], 'googleads' => ['website', 'customer_list', 'lookalike'],
        'pinterestads' => ['pinterest_engagement', 'website', 'customer_list', 'lookalike'], 'xads' => ['customer_list'], 'twitterads' => ['customer_list']];
    if (isset($m[$plat])) return $m[$plat];
    return ads_is_meta($plat) ? $m['metaads'] : ['customer_list'];
}
/** من ألغى الاشتراك من عملاء الشركة، بالحقول التي تطابق بها المنصة */
function aud_unsub_rows(string $plat): array
{
    $ph = aud_phone_ok($plat); $o = [];
    $st = db()->prepare('SELECT email, phone, country FROM crm_leads WHERE workspace_id = ? AND unsub = 1 ORDER BY id DESC LIMIT ' . AUD_CRM_MAX); $st->execute([(int)ws('id')]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $em = mb_strtolower(trim((string)$r['email'])); $x = array_filter(['email' => filter_var($em, FILTER_VALIDATE_EMAIL) ? $em : '', 'phone' => $ph && $r['phone'] ? aud_phone((string)$r['phone'], (string)$r['country']) : '']); if ($x) $o[implode('|', $x)] = $x; }
    return array_values($o);
}
/** المنصات التي تطابق برقم الجوال. البقية بالبريد وحده */
function aud_phone_ok(string $plat): bool { return ads_is_meta($plat) || in_array($plat, ['googleads', 'snapchatads'], true); }
/** رقم بلا مفتاح: مفتاح دولة العميل إن عُرفت، وإلا دولة الشركة. الدولة الخطأ تعني إرسال رقم شخص آخر */
function aud_phone(string $x, string $cc = ''): string { $p = ph_e164(crm_norm_phone($x, $cc)); return strlen($p) >= 9 ? $p : ''; }

/** @param string[] $vals */
/** القائمة الملصوقة إلى قيم. الرقم يُكتب بمسافات (+966 50 111 2223) وقد يسبقه اسم، فلا نقسم السطر عند كل مسافة. مثله في الصفحة: audSplit */
function aud_people_split(string $t): array
{
    $o = [];
    foreach (preg_split('/[\r\n\t,;،؛]+/u', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $x) {
        $x = trim((string)preg_replace('/[\x{00A0}\x{200E}\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', ' ', $x)); if ($x === '') continue;
        $w = preg_split('/\s+/u', $x, -1, PREG_SPLIT_NO_EMPTY) ?: []; $em = array_filter($w, function ($v) { return strpos($v, '@') !== false; });
        $rest = array_diff_key($w, $em); foreach ($em as $v) $o[] = $v;
        $num = array_filter($rest, function ($v) { return preg_match('/^[+(]?[\d٠-٩][\d٠-٩\-().]*$/u', $v); }); $n = preg_match_all('/[\d٠-٩]/u', implode('', $num));
        if ($n >= 8 && $n <= 15) $o[] = implode('', $num); elseif ($n > 15) foreach ($num as $v) $o[] = $v; elseif (!$em) $o[] = $x;
    }
    return $o;
}
function aud_people_vals(array $vals, string $plat, array &$rows, array &$drop): void
{
    foreach ($vals as $x) {
        $x = trim($x, " \t\"'<>"); if ($x === '') continue;
        if (filter_var($x, FILTER_VALIDATE_EMAIL)) { $x = mb_strtolower($x); $rows[$x] = ['email' => $x]; }
        elseif (aud_phone_ok($plat) && ($ph = aud_phone($x)) !== '') $rows[$ph] = ['phone' => $ph];
        else $drop[] = mb_substr($x, 0, 40);
    }
}
/** ملف CSV أو TXT أو Excel. الأعمدة تُعرف من عناوينها، وبلا عناوين يُقرأ البريد والأرقام الدولية وحدها حتى لا يُحسب رقم الطلب جوالًا */
function aud_people_file(array $f, string $plat, array &$rows, array &$drop): void
{
    if ((int)($f['error'] ?? 4) !== 0 || !is_uploaded_file((string)$f['tmp_name'])) throw new RuntimeException(t('تعذّر رفع الملف. الحد الأقصى 10 ميجابايت.'));
    if ((int)$f['size'] > 10485760) throw new RuntimeException(t('تعذّر رفع الملف. الحد الأقصى 10 ميجابايت.'));
    $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION)); $tab = [];
    if ($ext === 'xlsx') { foreach (xlsx_sheets((string)$f['tmp_name'], AUD_CRM_MAX + 1) as $sh) foreach ((array)($sh['rows'] ?? $sh[1] ?? $sh) as $r) if (is_array($r)) $tab[] = $r; }
    elseif (in_array($ext, ['csv', 'txt'], true)) {
        $s = (string)file_get_contents((string)$f['tmp_name']); if (strncmp($s, "\xFF\xFE", 2) === 0) $s = mb_convert_encoding(substr($s, 2), 'UTF-8', 'UTF-16LE'); $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
        if (!mb_check_encoding($s, 'UTF-8')) $s = (string)(@iconv('WINDOWS-1256', 'UTF-8//IGNORE', $s) ?: $s); // Excel بالعربية يحفظ CSV بهذا الترميز
        $l1 = strtok($s, "\r\n") ?: ''; $sep = ','; foreach ([';', "\t"] as $d) if (substr_count($l1, $d) > substr_count($l1, $sep)) $sep = $d;
        $h = fopen('php://temp', 'r+'); fwrite($h, $s); rewind($h); while (count($tab) <= AUD_CRM_MAX && ($r = fgetcsv($h, 0, $sep, '"', '')) !== false) $tab[] = $r; fclose($h);
    } else throw new RuntimeException(t('ارفع ملف CSV أو Excel بصيغة xlsx.'));
    if (count($tab) > AUD_CRM_MAX + 1) throw new RuntimeException(t('الملف فيه أكثر من %s صف. قسّمه إلى ملفات أصغر.', ads_num(AUD_CRM_MAX)));
    $ce = $cp = null; foreach ((array)($tab[0] ?? []) as $i => $c) { $c = mb_strtolower(trim((string)$c)); if (strpos($c, '@') !== false) continue;
        if ($ce === null && preg_match('/e-?mail|بريد|ايميل|إيميل/u', $c)) $ce = $i; if ($cp === null && preg_match('/phone|mobile|whatsapp|جوال|هاتف|موبايل|واتس/u', $c)) $cp = $i; }
    $head = $ce !== null || $cp !== null; $n0 = count($rows);
    foreach ($tab as $k => $r) {
        if ($head && $k === 0) continue; $em = ''; $ph = '';
        if ($head) { $em = mb_strtolower(trim((string)($r[$ce ?? -1] ?? ''))); $em = filter_var($em, FILTER_VALIDATE_EMAIL) ? $em : ''; if ($cp !== null && aud_phone_ok($plat)) $ph = aud_phone((string)($r[$cp] ?? '')); }
        else foreach ($r as $c) { $c = trim((string)$c); if ($em === '' && filter_var($c, FILTER_VALIDATE_EMAIL)) $em = mb_strtolower($c); elseif ($ph === '' && aud_phone_ok($plat) && preg_match('/^(?:\+|00)[\d\s\-()]{8,20}$/', $c)) $ph = aud_phone($c); }
        if ($em !== '' || $ph !== '') $rows[$em ?: $ph] = array_filter(['email' => $em, 'phone' => $ph]); elseif (trim(implode('', array_map('strval', $r))) !== '') $drop[] = mb_substr(trim(implode(' ', array_map('strval', $r))), 0, 40);
    }
    if (count($rows) === $n0) throw new RuntimeException(aud_phone_ok($plat) ? t('لم نجد في الملف بريدًا أو جوالًا. سمِّ العمودين «البريد» و«الجوال».') : t('لم نجد في الملف بريدًا إلكترونيًا. هذه المنصة تطابق بالبريد وحده.'));
}
/** شرط الشريحة: المرحلة والمصدر والدولة ومدة الإضافة وعدم التواصل. يعيد [الشرط، القيم] */
function aud_seg(array $in, string $plat): array
{
    $g = function (string $k) use ($in) { return is_scalar($in[$k] ?? null) ? trim((string)$in[$k]) : ''; };
    $w = 'workspace_id = ? AND COALESCE(unsub, 0) = 0 AND ' . (aud_phone_ok($plat) ? "(COALESCE(email, '') <> '' OR COALESCE(phone, '') <> '')" : "COALESCE(email, '') <> ''"); $p = [(int)ws('id')];
    if ($g('crm_stage') !== '') { $w .= ' AND stage = ?'; $p[] = $g('crm_stage'); }
    if ($g('crm_src') !== '') { $w .= ' AND source = ?'; $p[] = $g('crm_src'); }
    if (($d = (int)$g('crm_new')) > 0) { $w .= ' AND created_at >= ?'; $p[] = date('Y-m-d H:i:s', time() - min(3650, $d) * 86400); }
    if (($d = (int)$g('crm_idle')) > 0) { $w .= ' AND COALESCE(last_contact_at, created_at) < ?'; $p[] = date('Y-m-d H:i:s', time() - min(3650, $d) * 86400); }
    return [$w, $p];
}
/** أشخاص الشريحة بعد التنقية. $capped = تجاوزت الحد فأُخذ الأحدث */
function aud_people_crm(array $in, string $plat, ?bool &$capped = null): array
{
    [$w, $p] = aud_seg($in, $plat); $st = db()->prepare("SELECT email, phone, country FROM crm_leads WHERE $w ORDER BY id DESC LIMIT " . (AUD_CRM_MAX + 1)); $st->execute($p); $o = []; $n = 0; $no = []; foreach (aud_unsub_rows($plat) as $u) foreach ($u as $v) $no[$v] = 1; // العميل المكرر: إلغاؤه في سجل يسري على بقية سجلاته
    while ($r = $st->fetch(PDO::FETCH_ASSOC)) { if (++$n > AUD_CRM_MAX) { $capped = true; break; } $em = mb_strtolower(trim((string)$r['email'])); if (!filter_var($em, FILTER_VALIDATE_EMAIL)) $em = ''; $ph = aud_phone_ok($plat) && $r['phone'] ? aud_phone((string)$r['phone'], (string)$r['country']) : ''; if (($em !== '' || $ph !== '') && !isset($no[$em]) && !isset($no[$ph])) $o[$em ?: $ph] = array_filter(['email' => $em, 'phone' => $ph]); }
    return $o;
}
/** كل الأشخاص من النموذج: [الأشخاص، القيم المتروكة، عدد من ألغوا الاشتراك، تجاوز الحد] */
function aud_people_collect(array $in, array $files, string $plat): array
{
    if (empty($in['consent'])) throw new RuntimeException(t('أكّد أن لديك الحق في استخدام بيانات هؤلاء العملاء في الإعلانات.'));
    $rows = []; $drop = []; $cap = false;
    aud_people_vals(aud_people_split(is_string($in['list'] ?? null) ? $in['list'] : ''), $plat, $rows, $drop);
    if ((int)($files['list_file']['error'] ?? 4) !== 4) aud_people_file($files['list_file'], $plat, $rows, $drop);
    if (!empty($in['from_crm'])) { if (!can('crm.manage')) throw new RuntimeException(t('استخدام بيانات عملاء الشركة يتطلب صلاحية إدارة العملاء.')); $rows = aud_people_crm($in, $plat, $cap) + $rows; }
    // من ألغى الاشتراك لا يُرسل ولو كان في القائمة الملصقة أو الملف
    $no = []; foreach (aud_unsub_rows(aud_phone_ok($plat) ? $plat : 'metaads') as $u) foreach ($u as $v) $no[$v] = 1; $un = 0;
    if ($no) foreach ($rows as $k => $r) if (isset($no[$r['email'] ?? '']) || isset($no[$r['phone'] ?? ''])) { unset($rows[$k]); $un++; }
    if (!$rows) throw new RuntimeException($un ? t('كل من في القائمة ألغوا الاشتراك، فلم يُرسل أحد.') : t('لا توجد جهات اتصال صالحة. الصق قائمة أو اختر عملاء الشركة.'));
    return [$rows, $drop, $un, $cap];
}
/** يرسل القائمة دفعات. $sent ما وصل فعلًا حتى لو انقطع، ويعيد عدد ما لم تستطع المنصة قراءته */
function aud_send_users(Zernio $z, string $id, array $rows, int &$sent): int
{
    $bad = 0; $sent = 0;
    foreach (array_chunk(array_values($rows), 10000) as $ch) { $r = $z->request('POST', '/v1/ads/audiences/' . rawurlencode($id) . '/users', [], ['users' => $ch]); $sent += count($ch); $bad += max(0, (int)($r['numInvalid'] ?? 0)); }
    return min($bad, $sent);
}
/** ما يُعرض بعد الرفع: ما تُرك ولماذا */
function aud_people_notes(array $drop, int $un, bool $cap, int $bad = 0): string
{
    $o = [];
    if ($drop) $o[] = t('تجاوزنا %s قيمة غير صالحة، مثل: %s.', ads_num(count($drop)), implode(lang() === 'ar' ? '، ' : ', ', array_slice($drop, 0, 5)));
    if ($bad) $o[] = t('لم تستطع المنصة قراءة %s منها.', ads_num($bad));
    if ($un) $o[] = t('استبعدنا %s ممن ألغوا الاشتراك.', ads_num($un));
    if ($cap) $o[] = t('رُفع أحدث %s عميل فقط، وهو الحد لكل جمهور.', ads_num(AUD_CRM_MAX));
    return $o ? ' ' . implode(' ', $o) : '';
}

/** أين استُخدم كل جمهور في حملات المنصة: [رقم الجمهور => [رقم الحملة => [اسمها، مستبعد، مُطلقة]]] */
function aud_usage(): array
{
    $o = []; try { $st = db()->prepare("SELECT id, name, state, data FROM ad_builds WHERE workspace_id = ? AND (data LIKE '%\"audienceId\":\"_%' OR data LIKE '%\"audienceExclude\":[_%') ORDER BY updated_at DESC LIMIT 300"); $st->execute([(int)ws('id')]); } catch (Throwable $e) { return []; }
    while ($b = $st->fetch(PDO::FETCH_ASSOC)) foreach ((array)(json_decode((string)$b['data'], true)['adSets'] ?? []) as $s) {
        $t = (array)($s['targeting'] ?? []); $l = $b['state'] !== 'draft';
        if (!empty($t['audienceId'])) $o[(string)$t['audienceId']][(int)$b['id']] = [(string)$b['name'], false, $l];
        foreach ((array)($t['audienceExclude'] ?? []) as $x) { $x = (string)(is_array($x) ? ($x['id'] ?? '') : $x); if ($x !== '') $o[$x][(int)$b['id']] = $o[$x][(int)$b['id']] ?? [(string)$b['name'], true, $l]; }
    }
    return $o;
}
/** صفحات الشركة على LinkedIn التي يديرها حساب مربوط متاح للعضو: [رقمها => اسمها] */
function aud_li_pages(Zernio $z): array
{
    $o = []; $er = null; $n = 0;
    foreach (ads_connections($z) as $c) { if (!in_array($c['platform'] ?? '', ['linkedin', 'linkedinads'], true)) continue;
        try { foreach ((array)($z->request('GET', '/v1/accounts/' . rawurlencode((string)$c['_id']) . '/linkedin-organizations')['organizations'] ?? []) as $x) { $id = preg_replace('/\D/', '', (string)($x['id'] ?? '')); if ($id !== '') $o[$id] = (string)($x['localizedName'] ?? '') ?: ((string)($x['name'] ?? '') ?: $id); } $n++; } catch (ZernioException $e) { $er = $e; } }
    if (!$o && !$n && $er) throw $er;
    return $o;
}
/** ما يُختار منه بدل كتابة الأرقام. رقم «الحملة» على LinkedIn وTikTok هو المجموعة الإعلانية هنا، وعلى Pinterest الحملة نفسها */
function aud_camp_options(Zernio $z, string $plat, string $adAccId): array
{
    $sets = $plat !== 'pinterestads'; $o = [];
    for ($p = 1; $p <= 3; $p++) {
        $r = $z->request('GET', '/v1/ads/tree', ['platform' => $plat, 'adAccountId' => $adAccId, 'profileId' => zernio_profile(), 'depth' => $sets ? 'adset' : 'campaign', 'limit' => 100, 'page' => $p]);
        foreach ((array)($r['campaigns'] ?? []) as $c) {
            if (!$sets) { if (!empty($c['platformCampaignId'])) $o[(string)$c['platformCampaignId']] = (string)($c['campaignName'] ?? ''); continue; }
            foreach ((array)($c['adSets'] ?? []) as $a) if (!empty($a['platformAdSetId'])) $o[(string)$a['platformAdSetId']] = implode(' · ', array_filter([(string)($c['campaignName'] ?? ''), (string)($a['adSetName'] ?? '')]));
        }
        if ((int)($r['pagination']['pages'] ?? $r['pagination']['totalPages'] ?? 1) <= $p) break;
    }
    $l = []; foreach ($o as $k => $v) $l[] = [(string)$k, $v !== '' ? $v : (string)$k]; return $l;
}
function aud_px_last(string $lf): string { $d = (int)floor((time() - strtotime($lf)) / 86400); return t('آخر نشاط: %s', fmt_date($lf, 'd/m H:i')) . ($d >= 2 ? ' · ' . t('لا زيارات منذ %s. تأكد أن الكود ما زال في موقعك.', act_days($d)) : ''); }
/** حجم كل جمهور عبر الوقت: قراءة واحدة في اليوم عند فتح الصفحة، وآخر 60 قراءة. يعيد [رقم الجمهور => [نسبة التغير، عدد الأيام]] */
function aud_sizes(string $accKey, array $list): array
{
    $now = []; foreach ($list as $a) { $id = (string)($a['platformAudienceId'] ?? $a['id'] ?? ''); if ($id !== '' && (int)($a['size'] ?? 0) > 0) $now[$id] = (int)$a['size']; } if (!$now) return [];
    $day = date('Y-m-d'); $key = 'aud_sizes_' . (int)ws('id') . '_' . substr(md5($accKey), 0, 12); $h = json_decode((string)setting($key, ''), true) ?: [];
    if (!isset($h[$day])) { $h[$day] = array_slice($now, 0, 400, true); ksort($h); $h = array_slice($h, -60, null, true); save_setting($key, json_encode($h)); }
    $o = []; $min = date('Y-m-d', strtotime('-35 days'));
    foreach ($now as $id => $n) foreach ($h as $d => $x) if ($d >= $min && $d < $day && !empty($x[$id])) { $dd = (int)round((strtotime($day) - strtotime($d)) / 86400); if ($dd >= 2) $o[$id] = [(int)round(($n / $x[$id] - 1) * 100), $dd]; break; }
    return $o;
}
/** جماهير كل حسابات الإعلانات لأداة الربط الخارجي: بلا أي بيانات أشخاص. تعذّر حساب لا يخفي الباقي */
function aud_tool_list(Zernio $z, string $q = ''): array
{
    $use = aud_usage(); $rows = []; $bad = []; $n = 0; $seen = []; // فيسبوك وإنستغرام يشتركان في حساب الإعلانات، فلا نكرر الجمهور
    foreach (ads_usable_accounts($z, ads_connections($z), false, $bad) as $t) {
        $pl = (string)($t['conn']['platform'] ?? ''); $nm = (string)($t['acc']['name'] ?? $t['acc']['id']); $cut = false;
        try { $l = ads_audiences($z, (string)$t['conn']['_id'], (string)$t['acc']['id'], $cut); } catch (ZernioException $ex) { $bad[] = $nm . ': ' . ads_err($ex); continue; }
        if ($cut) $bad[] = $nm . ': only the first 1,000 audiences are listed.';
        foreach ($l as $a) {
            $k = $t['acc']['id'] . '|' . ($a['platformAudienceId'] ?? $a['id'] ?? ''); if (isset($seen[$k])) continue; $seen[$k] = 1;
            if ($q !== '' && mb_stripos((string)($a['name'] ?? ''), $q) === false) continue; if (++$n > 200) continue;
            $u = $use[(string)($a['platformAudienceId'] ?? '')] ?? [];
            $rows[] = ['name' => (string)($a['name'] ?? ''), 'platform' => ads_platform_label($pl), 'ad_account' => $nm, 'type' => (string)($a['type'] ?? ''), 'size' => isset($a['size']) ? (int)$a['size'] : null, 'status' => (string)($a['status'] ?? ''), 'can_use_in_ads' => ($a['type'] ?? '') !== 'saved_targeting' && in_array($a['status'] ?? '', ['', 'ready', 'populating'], true),
                'used_in' => array_values(array_map(function ($x) { return ['campaign' => $x[0], 'as' => $x[1] ? 'excluded' : 'targeted', 'draft' => !$x[2]]; }, array_slice($u, 0, 10)))];
        }
    }
    return ['total' => $n, 'shown' => count($rows), 'audiences' => $rows, 'could_not_read' => $bad, 'page' => url('ad_audiences')];
}
