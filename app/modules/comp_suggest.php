<?php
/** منافسون مقترحون: من ملف الشركة ومن الفائزين الفعليين بعقود مجالها، ولا يُعرض اسم قبل أن نفتح موقعه ونتأكد أنه له */

function csg_key(): string { return 'comp_sug_' . (int)ws('id'); }
function csg_data(): array { $d = json_decode((string)setting(csg_key(), ''), true); return is_array($d) ? $d : []; }
function csg_reg(string $u): string { $h = strtolower((string)parse_url(preg_match('~^https?://~i', $u) ? $u : 'https://' . $u, PHP_URL_HOST)); return $h === '' ? '' : cw_regdomain((string)preg_replace('/^www\./', '', $h)); }

/** ما يُعرض في الصفحة: بلا من أضيف أو استُبعد بعد الاقتراح */
function csg_view(): array
{
    $d = csg_data(); $kn = csg_known(); $no = (array)($d['no'] ?? []);
    $l = array_values(array_filter((array)($d['list'] ?? []), function ($x) use ($kn, $no) { $r = csg_reg((string)$x['url']); return !isset($kn[$r]) && !in_array($r, $no, true); }));
    $kb = kb_get((int)ws('id')); $has = trim((string)($kb['company']['industry'] ?? '') . (string)($kb['company']['about'] ?? '')) !== '' || !empty($kb['services']['rows']);
    return ['list' => $l, 'at' => !empty($d['at']) ? fmt_date((string)$d['at'], 'd/m/Y') : '', 'ready' => $has, 'ai' => can('ai.use') && (bool)ai_connection()];
}
/** نطاقات وأسماء المنافسين المتابَعين وشركتنا */
function csg_known(): array
{
    $k = []; foreach (comp_list() as $c) { $r = csg_reg((string)$c['url']); if ($r !== '') $k[$r] = 1; $k['n:' . cg_norm((string)$c['name'])] = 1; }
    $m = cw_my_domain((int)ws('id')); if ($m !== '') $k[$m] = 1;
    return $k;
}
/** الفائزون بعقود في مجال الشركة من ترسيات المنصة: [اسم => عدد] */
function csg_winners(): array
{
    try {
        $st = db()->prepare("SELECT winner, COUNT(*) n FROM tender_awards WHERE workspace_id = ? AND winner <> '' GROUP BY winner ORDER BY n DESC, MAX(published_at) DESC LIMIT 20"); $st->execute([(int)ws('id')]);
        $o = []; foreach ($st->fetchAll() as $r) $o[mb_substr((string)$r['winner'], 0, 120)] = (int)$r['n']; return $o;
    } catch (Throwable $e) { return []; }
}
/** هل الصفحة لصاحب الاسم؟ كلمة مميزة من اسمه في النطاق أو في عنوان الصفحة ونصها، والنطاق ليس معروضًا للبيع */
function csg_same(string $name, string $host, string $title, string $text): bool
{
    if (preg_match('/domain (is )?for sale|buy this domain|hugedomains|sedoparking|godaddy\.com\/domainsearch|النطاق معروض للبيع/iu', $title . ' ' . mb_substr($text, 0, 3000))) return false;
    $gen = ['company', 'group', 'the', 'for', 'and', 'llc', 'ltd', 'inc', 'corp', 'trading', 'services', 'solutions', 'technology', 'technologies', 'systems', 'digital', 'international', 'egypt', 'saudi', 'arabia', 'شركه', 'مجموعه', 'موسسه', 'للتجاره', 'للخدمات', 'خدمات', 'حلول', 'تقنيه', 'للتقنيه', 'المحدوده', 'العربيه', 'السعوديه', 'مصر', 'الدوليه'];
    $w = array_values(array_filter(explode(' ', ads_term_norm(cg_norm($name))), function ($x) { return mb_strlen($x) >= 2; })); $sp = array_values(array_diff($w, $gen)) ?: $w; if (!$sp) return false;
    $h = (string)preg_replace('/[^a-z0-9]/', '', strtolower($host)); $hay = ' ' . ads_term_norm(cg_norm($title . ' ' . mb_substr($text, 0, 6000))) . ' ';
    foreach ($sp as $x) { if (mb_strlen($x) >= 3 && strpos($h, $x) !== false) return true; if (mb_strpos($hay, ' ' . $x . ' ') !== false) return true; }
    return strpos($h, implode('', $w)) !== false;
}
function csg_run(): array
{
    $wid = (int)ws('id'); $v = csg_view();
    if (!$v['ready']) return ['err' => t('أكمل ملف الشركة أولًا (النشاط والخدمات) حتى نقترح منافسين حقيقيين لك.')];
    if (!$v['ai']) return ['err' => t('الذكاء الاصطناعي غير متاح لحسابك الآن.')];
    if (throttle_count('compsug', (string)$wid, 1440) >= 10) return ['err' => t('وصلت إلى الحد اليومي للاقتراحات. أعد المحاولة غدًا.')];
    if (!ai_lock('comp_sug', $wid)) return ['err' => t('يوجد بحث جارٍ بالفعل. انتظر حتى ينتهي.')];
    try {
        throttle_hit('compsug', (string)$wid); @set_time_limit(150);
        $d = csg_data(); $kn = csg_known(); $kb = kb_get($wid); $win = csg_winners(); $wn = array_keys($win); $cc = ws_country();
        $names = array_map(function ($c) { return $c['name'] . ' (' . csg_reg((string)$c['url']) . ')'; }, array_filter(comp_list(), function ($c) { return empty($c['is_self']); }));
        $u = "COMPANY COUNTRY: " . (countries()[$cc]['en'] ?? $cc) . "\nACTIVITY: " . mb_substr(trim(($kb['company']['industry'] ?? '') . "\n" . ($kb['company']['about'] ?? '')), 0, 1200)
            . "\nSERVICES: " . mb_substr(implode('; ', array_filter(array_map(function ($r) { return (string)($r['name'] ?? ''); }, (array)($kb['services']['rows'] ?? [])))), 0, 900)
            . "\nCOMPETITORS NAMED BY THE OWNER: " . mb_substr((string)($kb['frame_ref']['competitors'] ?? ''), 0, 500)
            . "\nALREADY TRACKED: " . (implode('; ', $names) ?: '-') . "\nDO NOT REPEAT: " . (implode(', ', array_slice(array_merge((array)($d['seen'] ?? []), (array)($d['no'] ?? [])), -60)) ?: '-')
            . "\nREAL CONTRACT WINNERS IN ITS TENDERS (number: name):\n" . (implode("\n", array_map(function ($i, $n) { return ($i + 1) . ': ' . $n; }, array_keys($wn), $wn)) ?: '-');
        $sys = 'You find real, direct competitors for a company: businesses that sell the same thing to the same kind of customer. Prefer companies in the same country, then the region, then well-known global ones. Never list customers, suppliers, government bodies, directories, marketplaces or social pages. Use the contract winners only when they truly do the same work. You may use your own knowledge of companies, but include one only if you are confident it exists and that "url" is its official website; we open every website and drop the wrong ones. '
            . 'Shape: {"items":[{"name":"official name","url":"https://official-site","why":"one short sentence on what they compete on, in ' . (lang() === 'en' ? 'English' : 'Modern Standard Arabic') . '","country":"ISO-2 code or empty","winner":number from the winners list or 0}]}. Give 12 items, strongest competitor first.';
        try { $r = ext_ai_json($sys, $u, 1800, true); } catch (Throwable $e) { return ['err' => comp_err($e)]; }
        $out = []; $seen = []; $t0 = microtime(true);
        foreach (array_slice((array)($r['items'] ?? []), 0, 14) as $x) {
            if (count($out) >= 6 || microtime(true) - $t0 > 40) break; if (!is_array($x)) continue;
            $name = ext_clip($x['name'] ?? '', 120); $url = comp_url_in(is_string($x['url'] ?? null) ? $x['url'] : ''); if ($name === '' || !$url) continue;
            $reg = csg_reg($url); if ($reg === '' || isset($seen[$reg]) || isset($kn[$reg]) || isset($kn['n:' . cg_norm($name)]) || in_array($reg, (array)($d['no'] ?? []), true) || cmp_disc_skip_host($reg)) continue; $seen[$reg] = 1;
            $f = safe_fetch((string)parse_url($url, PHP_URL_SCHEME) . '://' . parse_url($url, PHP_URL_HOST) . '/', ['max' => 400000, 'timeout' => 7, 'accept' => '~html~i', 'ua' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36']);
            if (!empty($f['err'])) continue;
            $fr = csg_reg((string)$f['url']); if (isset($kn[$fr]) || ($fr !== $reg && isset($seen[$fr])) || cmp_disc_skip_host($fr)) continue; $seen[$fr] = 1;
            $html = cw_utf8((string)$f['body']); $ti = preg_match('~<title[^>]*>(.*?)</title>~is', $html, $m) ? html_entity_decode(trim(strip_tags($m[1])), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
            if (!csg_same($name, $fr, $ti, cb_text($html))) continue;
            $w = (int)($x['winner'] ?? 0); $wq = $w >= 1 && isset($wn[$w - 1]) ? $win[$wn[$w - 1]] : 0; $co = strtoupper((string)($x['country'] ?? ''));
            $out[] = ['name' => $name, 'url' => (string)parse_url((string)$f['url'], PHP_URL_SCHEME) . '://' . parse_url((string)$f['url'], PHP_URL_HOST), 'host' => (string)preg_replace('/^www\./', '', (string)parse_url((string)$f['url'], PHP_URL_HOST)), 'why' => ext_clip($x['why'] ?? '', 220), 'cc' => isset(countries()[$co]) ? $co : '', 'wins' => $wq];
        }
        // لا نتيجة: تبقى القائمة السابقة كما هي
        setting_json_edit(csg_key(), function ($c) use ($out, $seen) { $c = is_array($c) ? $c : []; if ($out) $c['list'] = $out; $c['at'] = gmdate('Y-m-d H:i:s') . ' UTC'; $c['seen'] = array_slice(array_values(array_unique(array_merge((array)($c['seen'] ?? []), array_keys($seen)))), -60); return $c; });
        if (!$out) return ['err' => t('لم نجد منافسين جددًا نثق بمواقعهم الآن. أعد المحاولة، أو أضف تفاصيل خدماتك في ملف الشركة.')];
        log_activity('competitor.discover', (string)count($out)); return ['n' => count($out)];
    } finally { ai_unlock('comp_sug', $wid); }
}
function csg_no(string $host): void
{
    $r = csg_reg($host); if ($r === '') return;
    setting_json_edit(csg_key(), function ($c) use ($r) { $c = is_array($c) ? $c : []; $c['no'] = array_slice(array_values(array_unique(array_merge((array)($c['no'] ?? []), [$r]))), -200); $c['list'] = array_values(array_filter((array)($c['list'] ?? []), function ($x) use ($r) { return csg_reg((string)$x['url']) !== $r; })); return $c; });
}
