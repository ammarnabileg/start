<?php
/**
 * كلمات البحث في المنافسات: اقتراح بالذكاء الاصطناعي من كل المصادر (العربية والإنجليزية) لا من «اعتماد» وحدها.
 * ثلاث خطوات: كلمات من معرفة الشركة كاملة ← استكمال من عناوين المنافسات الفعلية ← مراجعة كل كلمة على ما تجلبه فعلًا.
 */

/** وصف الشركة لغرض المنافسات: كل النطاقات والخدمات (وصف الاستهداف العام يكتفي بأول 20 خدمة) */
function tnd_ai_brief(): string
{
    $kb = function_exists('kb_get') ? kb_get((int)ws('id')) : []; $c = (array)($kb['company'] ?? []); $out = [];
    foreach (['name' => 'Company', 'industry' => 'Industry', 'tagline' => 'Tagline', 'about' => 'About', 'service_area' => 'Service area'] as $k => $l) if (trim((string)($c[$k] ?? '')) !== '') $out[] = $l . ': ' . mb_substr(trim((string)$c[$k]), 0, 700);
    if (!empty($kb['frame_ref']['category'])) $out[] = 'Category: ' . mb_substr((string)$kb['frame_ref']['category'], 0, 300);
    $sc = []; foreach ((array)($kb['services']['rows'] ?? []) as $r) { $n = trim((string)($r['name'] ?? '')); if ($n !== '') $sc[trim((string)($r['scope'] ?? '')) ?: 'Services'][] = $n; }
    foreach ($sc as $s => $l) $out[] = 'SCOPE ' . $s . ': ' . mb_substr(implode('; ', $l), 0, 2500);
    $mine = tnd_cfg()['add']; if ($mine) $out[] = 'SEARCH TERMS THE OWNER ADDED BY HAND (the company does want these tenders): ' . mb_substr(implode('; ', $mine), 0, 400);
    $out[] = 'Home country: ' . (function_exists('cx_name') ? cx_name() : '');
    return implode("\n", $out);
}
function tnd_ai_sig(): string { return 'v2' . md5((string)preg_replace('/^SEARCH TERMS THE OWNER.*\n/mu', '', tnd_ai_brief())); }
/** هل الاقتراح المحفوظ ما زال يطابق معرفة الشركة؟ (الصيغة القديمة تبقى صالحة حتى تتغير المعرفة أو يُطلب اقتراح جديد) */
function tnd_ai_fresh(array $ai): bool { $s = (string)($ai['sig'] ?? ''); return $s !== '' && ($s === tnd_ai_sig() || (function_exists('tg_kb_brief') && $s === md5(tg_kb_brief()))); }

/** عناوين المنافسات المفتوحة والمغلقة حديثًا، بلا تكرار: [id => ['name','activity','agency','country']] */
function tnd_kw_corpus(array $co = [], int $days = 45): array
{
    static $m = []; $k = implode(',', $co) . '|' . $days; if (isset($m[$k])) return $m[$k];
    $w = $co ? ' AND country IN (' . implode(',', array_map(function ($c) { return db()->quote($c); }, $co)) . ')' : ''; $out = []; $seen = [];
    foreach (db()->query('SELECT id, name, activity, agency, country FROM tenders WHERE (deadline IS NULL OR deadline >= NOW() - INTERVAL ' . $days . ' DAY)' . $w . ' ORDER BY (deadline IS NULL OR deadline >= NOW()) DESC, id DESC LIMIT 9000')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $n = tnd_norm((string)$r['name']); if ($n === '' || isset($seen[$n])) continue; $seen[$n] = 1; $r['activity'] = (string)$r['activity']; $out[(int)$r['id']] = $r;
    }
    return $m[$k] = $out;
}

/** تنقية كلمة مقترحة: عربية أو إنجليزية، قصيرة، وليست عامة تجلب كل شيء. '' = مرفوضة */
function tnd_kw_ok(string $w): string
{
    static $stop = null;
    if ($stop === null) $stop = array_flip(array_map('tnd_norm', ['system', 'systems', 'service', 'services', 'supply', 'project', 'maintenance', 'support', 'license', 'licenses', 'software', 'solution', 'solutions', 'equipment', 'management', 'installation', 'implementation', 'consultancy', 'consulting', 'security', 'digital', 'technology', 'network', 'monitoring', 'control', 'development', 'infrastructure', 'automation', 'assessment', 'platform', 'program', 'storage', 'design', 'operation',
        'توريد', 'تركيب', 'صيانة', 'تشغيل', 'تطوير', 'خدمات', 'نظام', 'أنظمة', 'مشروع', 'أجهزة', 'برامج', 'رخص', 'تراخيص', 'تجديد', 'دعم فني', 'أمن', 'حماية', 'إدارة', 'شبكات', 'شبكة', 'استشارات', 'توريد وتركيب', 'أمنية', 'مراقبة', 'تشغيل وصيانة', 'دراسة', 'تقييم', 'حلول', 'بنية تحتية', 'البنية التحتية', 'البيانات', 'استشارات فنية', 'خدمات استشارية', 'الدعم الفني', 'المراقبة', 'الصيانة', 'التشغيل', 'الأنظمة', 'الشبكة', 'الأجهزة', 'technical auditor', 'infrastructure works', 'camera', 'maintenance services', 'consultancy services', 'professional services', 'technical support']));
    $w = trim(preg_replace('/\s+/u', ' ', preg_replace('/[()\[\]"«»،,;:]+/u', ' ', $w)));
    $ar = (bool)preg_match('/\p{Arabic}/u', $w); $n = tnd_norm($w);
    if ($n === '' || isset($stop[$n]) || mb_strlen($w) > 40 || substr_count($w, ' ') > 3) return '';
    if ($ar && preg_match('/[A-Za-z]/', $w)) return '';
    if (!$ar && !preg_match('/^[A-Za-z0-9][A-Za-z0-9 &\/\-\.\+]*$/', $w)) return '';
    return mb_strlen($n) >= 3 ? $w : '';
}

/** سؤال النموذج بالطريق السريع (أول رد صالح يفوز). $key = المفتاح الذي لا بد أن يكون في الرد. يعيد المصفوفة أو null */
function tnd_ai_ask(string $sys, string $user, int $max, string $key): ?array
{
    if (function_exists('tnd_ai_on') && !tnd_ai_on()) throw new RuntimeException(t('شغّل الذكاء الاصطناعي من أعلى صفحة المنافسات أولًا.')); // المفتاح مغلق: لا طلب إطلاقًا
    $old = [$GLOBALS['ai_race'] ?? null, $GLOBALS['ai_race_ok'] ?? null]; $GLOBALS['ai_race'] = 3;
    $GLOBALS['ai_race_ok'] = function ($t) use ($key) { $j = kb_parse_json((string)$t); return is_array($j) && isset($j[$key]) && is_array($j[$key]); };
    try { $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $user]], $max, 'tenders'); }
    finally { [$GLOBALS['ai_race'], $GLOBALS['ai_race_ok']] = $old; }
    $j = kb_parse_json((string)($r['text'] ?? '')); return is_array($j) && isset($j[$key]) ? $j : null;
}
function tnd_ai_draft_save(array $d): void { save_setting('tnd_ai_draft_' . (int)ws('id'), json_encode($d, JSON_UNESCAPED_UNICODE)); }

/** خطوة 1: كلمات بالعربية والإنجليزية لكل نطاق، ومجالات من القائمة الفعلية، ودول العمل */
function tnd_ai_plan(): array
{
    if (!function_exists('ai_connection') || !ai_connection()) throw new RuntimeException(t('اربط مزود ذكاء اصطناعي من التكاملات أولًا.'));
    $brief = tnd_ai_brief(); if (mb_strlen($brief) < 60) throw new RuntimeException(t('أكمل معرفة الشركة أولًا: نبذة الشركة وخدماتها.'));
    $cat = array_filter(tnd_activity_catalog(), function ($n) { return $n['all'] > 0; }); $cos = tnd_kw_countries();
    $j = tnd_ai_ask('TENDER_KEYWORDS_JSON v2. You are a public-procurement analyst for the Gulf and the Arab region. Tender titles reach us from many portals: ARABIC titles (Saudi Etimad, Forsah, Tanafos, Bahrain, Gulf news) and ENGLISH titles (UAE, Qatar, Kuwait, Oman portals and international feeds). From the company profile decide how to find the tenders this company can realistically WIN in ALL of these portals, not in Etimad only.'
        . "\nReturn ONLY JSON: {\"scopes\":[{\"name\":\"<scope name copied from the profile>\",\"ar\":[...],\"en\":[...]}],\"activities\":[...],\"countries\":[...],\"why\":\"one short sentence in Modern Standard Arabic\"}"
        . "\nRules: cover EVERY scope in the profile. For each scope give 8-14 Arabic and 8-14 English search terms, 1-3 words each, exactly as buyers write them in tender titles (Arabic: \"أمن سيبراني\", \"جدار حماية\", \"مركز بيانات\"; English: \"firewall\", \"data center\", \"SCADA\", \"network devices\"). Include common product acronyms of 3+ letters (SIEM, PAM, NAC, PLC). Include spelling variants buyers use (data centre / data center)."
        . " Never give a term that is generic alone (system, network, security, software, maintenance, نظام, شبكات, أمن, صيانة): make it specific (network switches, صيانة الشبكات). Never use a term that also names something else in tenders: \"event management\" means conferences and \"access control\" often means doors, so write \"security event management\" and \"network access control\"."
        . " No company names, no marketing phrases."
        . " \"activities\": copy exact names from the list, only those where MOST tenders fit the company. \"countries\": ISO-2 codes from the list where the company can realistically bid, based on its service area; a company with a regional office in the Gulf can bid in all six GCC countries (SA, AE, QA, KW, BH, OM).",
        "COMPANY PROFILE\n" . $brief . "\n\nACTIVITIES (open / all tenders)\n" . implode("\n", array_map(function ($a, $n) { return '- ' . $a . ' (' . $n['act'] . '/' . $n['all'] . ')'; }, array_keys(array_slice($cat, 0, 260, true)), array_slice($cat, 0, 260, true)))
            . "\n\nCOUNTRIES (open tenders)\n" . implode(', ', array_map(function ($c, $n) { return $c . ' ' . $n; }, array_keys($cos), $cos)), 6000, 'scopes');
    if (!$j || empty($j['scopes'])) throw new RuntimeException(t('لم يصل رد صالح من الذكاء الاصطناعي. أعد المحاولة.'));
    $sc = []; $seen = [];
    foreach ((array)$j['scopes'] as $s) { $nm = mb_substr(trim((string)($s['name'] ?? '')), 0, 60) ?: t('عام');
        foreach (array_merge((array)($s['ar'] ?? []), (array)($s['en'] ?? [])) as $w) { $w = tnd_kw_ok((string)$w); $k = tnd_norm($w); if ($w === '' || isset($seen[$k])) continue; $seen[$k] = 1; $sc[$nm][] = $w; } }
    if (!$sc) throw new RuntimeException(t('لم يصل رد صالح من الذكاء الاصطناعي. أعد المحاولة.'));
    // معرفة الشركة لم تتغير: نضم كلمات الاقتراح السابق لتُراجع من جديد مع الجديدة، فلا تضيع كلمة جيدة بين تشغيل وآخر
    $old = json_decode((string)setting('tnd_ai_' . (int)ws('id'), ''), true); $same = is_array($old) && (int)($old['v'] ?? 0) >= 2 && ($old['sig'] ?? '') === tnd_ai_sig();
    $live = []; if ($same) { $ow = array_map('strval', array_merge([], ...array_values((array)$old['scopes']))); foreach (tnd_kw_corpus((array)($old['co'] ?? [])) as $t) foreach (tnd_hits($t, $ow, [], [], $ow) as $w) $live[$w] = 1; } // ما له نتائج فقط
    if ($same) foreach ((array)$old['scopes'] as $s0 => $l0) foreach ((array)$l0 as $w) { $k = tnd_norm((string)$w); if (!isset($live[$w]) || isset($seen[$k]) || tnd_kw_ok((string)$w) === '') continue; $seen[$k] = 1; $sc[isset($sc[$s0]) ? $s0 : array_key_first($sc)][] = $w; }
    $valid = []; foreach ($cat as $a => $_) $valid[tnd_norm($a)] = $a;
    $acts = []; foreach ((array)($j['activities'] ?? []) as $a) { $k = tnd_norm(preg_replace('/\s*\(\d+\/\d+\)\s*$/', '', (string)$a)); if (isset($valid[$k])) $acts[$k] = $valid[$k]; }
    $co = array_values(array_unique(array_filter(array_map(function ($c) { return strtoupper(trim((string)$c)); }, (array)($j['countries'] ?? [])), function ($c) use ($cos) { return isset($cos[$c]); })));
    if ($same && !empty($old['co'])) $co = array_values(array_unique(array_merge((array)$old['co'], $co))); // لا تختفي دولة بسبب اختلاف رد النموذج
    $d = ['sig' => tnd_ai_sig(), 'at' => gmdate('c'), 'scopes' => $sc, 'activities' => array_slice(array_values($acts), 0, 20), 'co' => $co, 'why' => mb_substr(trim((string)($j['why'] ?? '')), 0, 240), 'found' => [], 'nx0' => $same ? (array)($old['not'] ?? []) : []];
    tnd_ai_draft_save($d); return $d;
}

function tnd_ai_draft(): array
{
    $d = json_decode((string)setting('tnd_ai_draft_' . (int)ws('id'), ''), true);
    if (!is_array($d) || empty($d['scopes'])) throw new RuntimeException(t('انتهت صلاحية الاقتراح. ابدأ من جديد.'));
    return $d;
}
/** سطر عنوان مرقّم للنموذج */
function tnd_kw_line(int $n, array $t): string { return $n . '. ' . mb_substr((string)$t['name'], 0, 130) . ($t['activity'] !== '' ? ' [' . mb_substr($t['activity'], 0, 45) . ']' : '') . ' (' . $t['country'] . ')'; }

/** خطوة 2 (دفعة في كل نداء): العناوين التي لم تلتقطها الكلمات: أيها يناسب الشركة وبأي عبارة؟ العبارة تُقبل إذا وردت في العنوان نفسه */
function tnd_ai_more(): array
{
    $d = tnd_ai_draft(); $all = array_merge(...array_values($d['scopes'])); $corpus = tnd_kw_corpus($d['co']);
    if (!isset($d['q2'])) {
        // الإنجليزية أولًا (بلا مجال مصنّف)، ثم ما يقع في المجالات القريبة من عمل الشركة
        $actK = array_flip(array_map('tnd_norm', $d['activities'])); $a = $b = [];
        foreach ($corpus as $id => $t) { if (tnd_hits($t, $all, [], [], $all)) continue; if (!preg_match('/\p{Arabic}/u', $t['name'])) $a[] = $id; elseif (isset($actK[tnd_norm(tnd_act_group($t['activity']))]) || $t['activity'] === '') $b[] = $id; }
        $d['q2'] = array_chunk(array_merge(array_slice($a, 0, 900), array_slice($b, 0, 300)), 300); $d['read'] = 0; $d['parts'] = count($d['q2']);
    }
    $ids = array_values(array_filter((array)array_shift($d['q2']), function ($id) use ($corpus) { return isset($corpus[$id]); })); $names = array_keys($d['scopes']); $seen = array_flip(array_map('tnd_norm', $all));
    if ($ids) {
        try { $j = tnd_ai_ask('TENDER_MISSED_JSON. Below are tender titles our keyword search did NOT catch for this company. List only the ones the company can realistically win with the services in its profile (be strict: skip construction, medical, furniture, spare parts, vehicles, catering, media, events, generic office IT such as printers and toner, and software unrelated to its scopes).'
                . ' For each give the shortest 2-3 word phrase copied verbatim from that title that would catch similar tenders without catching unrelated ones, and the index of the company scope. Return ONLY JSON: {"m":[{"n":<title number>,"k":"<phrase>","s":<scope index>}]}. Empty list if none.',
                "COMPANY PROFILE\n" . tnd_ai_brief() . "\n\nSCOPE INDEXES\n" . implode("\n", array_map(function ($i, $n) { return $i . ' = ' . $n; }, array_keys($names), $names)) . "\n\nTITLES\n" . implode("\n", array_map(function ($i, $id) use ($corpus) { return tnd_kw_line($i + 1, $corpus[$id]); }, array_keys($ids), $ids)), 3000, 'm');
            $d['read'] += count($ids);
        } catch (Throwable $e) { $j = null; error_log('tnd_ai_more: ' . $e->getMessage()); }
        foreach ((array)($j['m'] ?? []) as $m) {
            $t = $corpus[$ids[(int)($m['n'] ?? 0) - 1] ?? 0] ?? null; $w = tnd_kw_ok((string)($m['k'] ?? '')); $k = tnd_norm($w);
            if (!$t || $w === '' || isset($seen[$k]) || strpos(' ' . tnd_norm($t['name']) . ' ', ' ' . $k) === false) continue;
            $seen[$k] = 1; $d['found'][] = $w; $d['scopes'][$names[(int)($m['s'] ?? 0)] ?? $names[0]][] = $w;
        }
    }
    tnd_ai_draft_save($d); return $d + ['more' => (bool)$d['q2']];
}

/** خطوة 3 (دفعة في كل نداء): يعرض على النموذج ما تجلبه كل كلمة فعلًا، ويحذف ما أكثره غير مناسب، ويستخرج عبارات استبعاد لا تمس المناسب، ثم يحفظ.
 * $filters = false عند التشغيل التلقائي: تُحدّث الكلمات وحدها ولا تُمس الدول ولا الاستبعاد */
function tnd_ai_check(bool $filters = true): array
{
    $wid = (int)ws('id'); $d = tnd_ai_draft(); $all = array_merge(...array_values($d['scopes'])); $corpus = tnd_kw_corpus($d['co']); $by = []; $pick = [];
    foreach ($corpus as $id => $t) { foreach (tnd_hits($t, $all, [], [], $all) as $w) $by[$w][] = $id; }
    // عيّنة موزّعة على كل نتائج الكلمة لا أولها فقط
    foreach ($by as $w => $l) { if (count($l) > 16) { $st = count($l) / 16; $l = array_map(function ($i) use ($l, $st) { return $l[(int)($i * $st)]; }, range(0, 15)); $by[$w] = $l; } foreach ($l as $id) $pick[$id] = 1; }
    foreach ($d['activities'] as $a) { $k = tnd_norm($a); $n = 0; foreach ($corpus as $id => $t) { if ($n >= 14) break; if ($t['activity'] !== '' && tnd_norm(tnd_act_group($t['activity'])) === $k) { $by['#' . $a][] = $id; $pick[$id] = 1; $n++; } } }
    if (!isset($d['q3'])) { $d['q3'] = array_chunk(array_slice(array_keys($pick), 0, 480), 160); $d['bad'] = $d['done'] = []; $d['nx'] = (array)($d['nx0'] ?? []); $d['parts'] = count($d['q3']); }
    $part = array_values(array_filter((array)array_shift($d['q3']), function ($id) use ($corpus) { return isset($corpus[$id]); }));
    if ($part) {
        try { $j = tnd_ai_ask('TENDER_REVIEW_JSON. These tender titles were caught by keyword search for this company. Mark the numbers of titles the company would clearly NOT bid for with the services in its profile (other trades, wrong meaning of a word, unrelated software or medical devices). Titles that plausibly fit are not marked.'
                . ' Also give 0-8 short exclusion phrases (2-3 words copied verbatim from marked titles) that would remove unrelated tenders and could never appear in a suitable one. Return ONLY JSON: {"bad":[numbers],"exclude":["phrase"]}',
                "COMPANY PROFILE\n" . tnd_ai_brief() . "\n\nTITLES\n" . implode("\n", array_map(function ($i, $id) use ($corpus) { return tnd_kw_line($i + 1, $corpus[$id]); }, array_keys($part), $part)), 2500, 'bad');
        } catch (Throwable $e) { $j = null; error_log('tnd_ai_check: ' . $e->getMessage()); }
        if ($j) {
            $d['done'] = array_merge($d['done'], $part);
            foreach ($j['bad'] as $n) if (isset($part[(int)$n - 1])) $d['bad'][] = $part[(int)$n - 1];
            foreach ((array)($j['exclude'] ?? []) as $x) { $x = tnd_kw_ok((string)$x); if ($x !== '' && strpos($x, ' ') !== false) $d['nx'][] = $x; }
        }
    }
    if ($d['q3']) { tnd_ai_draft_save($d); return ['more' => true, 'checked' => count($d['done']), 'parts' => $d['parts']]; }
    if (!$d['done']) throw new RuntimeException(t('لم يصل رد صالح من الذكاء الاصطناعي. أعد المحاولة.')); // بلا مراجعة لا نغيّر كلمات الشركة
    $done = array_flip($d['done']); $bad = array_flip($d['bad']); $not = []; foreach ($d['nx'] as $x) $not[tnd_norm($x)] = $x;
    $rate = function (string $k) use ($by, $bad, $done) { $j = array_filter($by[$k] ?? [], function ($id) use ($done) { return isset($done[$id]); }); return [count($j), count(array_filter($j, function ($id) use ($bad) { return isset($bad[$id]); }))]; };
    $drop = []; $sc = [];
    foreach ($d['scopes'] as $s => $l) foreach ($l as $w) { [$n, $b] = $rate($w); if ($n && $b / $n > 0.5 && ($n > 1 || in_array($w, $d['found'], true))) $drop[] = $w; else $sc[$s][] = $w; }
    // المجال يجلب كل منافساته، فلا يُختار إلا إذا كان أغلب عينته مناسبًا
    $acts = []; foreach ($d['activities'] as $a) { [$n, $b] = $rate('#' . $a); if (!$n || ($n - $b) / $n >= 0.6) $acts[] = $a; else $drop[] = $a; }
    // كلمة أطول تحوي كلمة أقصر مفعّلة لا تضيف شيئًا ("خدمات الأمن السيبراني" مع "الأمن السيبراني")
    $cfg = tnd_cfg(); $offK = array_flip(array_map('tnd_norm', $cfg['off'])); $flat = $sc ? array_merge(...array_values($sc)) : [];
    foreach ($sc as $s => $l) $sc[$s] = array_values(array_filter($l, function ($w) use ($flat, $offK) { foreach ($flat as $x) if ($x !== $w && !isset($offK[tnd_norm($x)]) && mb_strlen(tnd_norm($x)) <= mb_strlen(tnd_norm($w)) && tnd_norm($x) !== tnd_norm($w) && tnd_hits(['name' => $w, 'activity' => ''], [$x], [], [], [$x])) return false; return true; }));
    $sc = array_filter($sc); $kept = array_merge($sc ? array_merge(...array_values($sc)) : [], $acts, $cfg['add']);
    $good = array_filter(array_keys($done), function ($id) use ($bad) { return !isset($bad[$id]); });
    $catK = []; foreach (tnd_activity_catalog() as $a => $_) $catK[tnd_norm((string)$a)] = 1;
    // عبارة الاستبعاد: لا تصيب مناسبًا، ولا تتداخل مع كلمة بحث، وتزيل فعلًا منافسة ما زالت الكلمات الباقية تجلبها
    $not = array_values(array_filter($not, function ($x) use ($bad, $good, $corpus, $kept, $catK) {
        foreach ($good as $id) if (tnd_hits($corpus[$id], [$x], [], [], [$x])) return false;
        if (isset($catK[tnd_norm($x)])) return false; // اسم مجال كامل يحجب كل ما فيه، ولذلك مكانه تبويب المجالات
        foreach ($kept as $w) if (tnd_hits(['name' => $w, 'activity' => ''], [$x], [], [], [$x]) || tnd_hits(['name' => $x, 'activity' => ''], [$w], [], [], [$w])) return false;
        foreach (array_keys($bad) as $id) if (isset($corpus[$id]) && tnd_hits($corpus[$id], [$x], [], [], [$x]) && tnd_hits($corpus[$id], $kept, [], [], $kept)) return true; return false; }));
    $kw = $sc ? array_values(array_slice(array_merge(...array_values($sc)), 0, 400)) : [];
    if (!$kw && !$acts) throw new RuntimeException(t('لم يصل رد صالح من الذكاء الاصطناعي. أعد المحاولة.'));
    $old = json_decode((string)setting('tnd_ai_' . $wid, ''), true); $old = is_array($old) ? $old : [];
    $ai = ['v' => 2, 'activities' => $acts, 'keywords' => $kw, 'scopes' => $sc, 'not' => array_slice($not, 0, 15), 'co' => $d['co'], 'why' => $d['why'], 'sig' => $d['sig'], 'at' => gmdate('c'), 'dropped' => $drop, 'checked' => count($done), 'read' => count($corpus)];
    if (!$filters) { $ai['not'] = (array)($old['not'] ?? []); $ai['co'] = (array)($old['co'] ?? []); }
    // الفلاتر: نحترم ما عدّله المستخدم، ونستبدل ما اقترحناه نحن من قبل فقط
    $c = $cfg; $nk = function (array $l) { return array_flip(array_map('tnd_norm', $l)); }; $prev = $nk((array)($old['not'] ?? [])); $have = $nk($c['not']);
    $keep = array_filter($c['not'], function ($x) use ($prev) { return !isset($prev[tnd_norm($x)]); });
    $add = array_filter($ai['not'], function ($x) use ($prev, $have) { $k = tnd_norm($x); return !isset($prev[$k]) || isset($have[$k]); }); // حذفها المستخدم من قبل = لا نعيدها
    if ($filters) $c['not'] = array_values(array_unique(array_merge($keep, $add)));
    if ($filters && (!$c['co'] || $c['co'] === (array)($old['co'] ?? []))) $c['co'] = $ai['co'];
    save_setting('tnd_ai_' . $wid, json_encode($ai, JSON_UNESCAPED_UNICODE)); if ($filters) tnd_cfg_save($c); save_setting('tnd_ai_draft_' . $wid, '');
    log_activity('ai.tender_words', count($kw) . ' words, ' . count($acts) . ' activities');
    return $ai + ['more' => false];
}

/** دول المنافسات المفتوحة وعددها، الأكثر أولًا */
function tnd_kw_countries(): array
{
    try { return array_map('intval', array_column(db()->query("SELECT country c, COUNT(*) n FROM tenders WHERE (deadline IS NULL OR deadline >= NOW()) AND country <> '' GROUP BY country ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC), 'n', 'c')); } catch (Throwable $e) { return []; }
}
