<?php
/**
 * شروط المنافسة وقرار الدخول ودرجة جاهزية العرض.
 * الشروط تُستخرج من كراسة رفعها المستخدم، ولا يُقبل شرط لا يوجد نصه فيها. والقرار والدرجة حساب بقواعد ثابتة، بلا ذكاء اصطناعي.
 */
const TRQ_MAX = 30;
const TRQ_WIN_MIN = 5; // أقل عدد نتائج معروفة تُحسب منه نسبة الفوز السابقة
/** أنواع الشروط. الوثائق والشهادات تبقى صالحة بين منافسة وأخرى، فتُحفظ إجابتها للشركة */
function trq_groups(): array { return ['doc' => t('وثائق نظامية'), 'cert' => t('شهادات واعتمادات'), 'exp' => t('خبرة سابقة'), 'team' => t('فريق العمل'), 'money' => t('ضمانات مالية'), 'visit' => t('زيارة أو عينات'), 'tech' => t('متطلبات فنية'), 'other' => t('شروط أخرى')]; }
function trq_lasting(string $g): bool { return $g === 'doc' || $g === 'cert'; }

/** نص الكراسة من مسودة طلب التسعير التي رُفعت لها، في الشركة نفسها فقط */
function trq_text(int $wid, int $draft): string
{
    $q = db()->prepare('SELECT state, file_name FROM vendor_rfqs WHERE id = ? AND workspace_id = ?'); $q->execute([$draft, $wid]); $r = $q->fetch(); if (!$r) return '';
    $tok = (string)(json_decode((string)$r['state'], true)['J']['tok'] ?? ''); if (!preg_match('/^[a-f0-9]{24}$/', $tok)) return '';
    $f = vendors_rfq_pin_base($wid, $tok) . '.txt'; if (is_file($f) && mb_strlen($x = trim((string)@file_get_contents($f))) > 200) return $x;
    $s = vendors_rfq_file($wid, $tok); if (!$s || preg_match('~^image/~', $s['mime'])) return ''; try { return trim((string)kb_extract($s['path'], $s['name'], $s['mime'])[0]); } catch (Throwable $e) { return ''; }
}
/** الكراسة قد تتجاوز مئة صفحة: نأخذ الفقرات التي تذكر شرطًا أو وثيقة وما حولها، بترتيبها */
function trq_focus(string $s, int $max = 26000): string
{
    if (mb_strlen($s) <= $max) return $s;
    $L = array_values(array_filter(array_map('trim', preg_split('/\R/u', $s) ?: []), 'strlen')); $W = [];
    $strong = '/شهاد|السجل التجاري|سجل تجاري|تراخيص|ترخيص|تصنيف|الزكاة|التأمينات|السعودة|توطين|الضمان الابتدائي|ضمان ابتدائي|استبعاد|يستبعد|أهلية|معتمد|اعتماد من|خبرة|خبرات|مشاريع مماثلة|مشاريع سابقة|سابقة أعمال|زيارة الموقع|عينات|خطاب تفويض|المحتوى المحلي|الكوادر|مؤهل|certif|licen[cs]e|registration|experience|mandatory|bid bond|disqualif|similar projects|authori[sz]ation letter|site visit|ISO ?\d/iu';
    $weak = '/يجب|يلتزم|يشترط|على المتنافس|لا تقل|لا يقل|must|shall|minimum|required/iu';
    foreach ($L as $i => $l) { $v = preg_match_all($strong, $l) * 3 + (preg_match($weak, $l) ? 1 : 0); if ($v > 1) foreach ([0, 1, -1, 2, -2] as $d) if (isset($L[$i + $d])) $W[$i + $d] = ($W[$i + $d] ?? 0) + $v / (1 + abs($d)); }
    arsort($W); $n = 0; $k = []; foreach ($W as $i => $_) { $z = mb_strlen($L[$i]) + 1; if ($n + $z > $max) continue; $n += $z; $k[] = $i; } sort($k);
    $o = ''; $p = -1; foreach ($k as $i) { $o .= ($p >= 0 && $i > $p + 1 ? "...\n" : '') . $L[$i] . "\n"; $p = $i; } return $o;
}
/** ما تقوله قاعدة المعرفة عن الشركة، بلا قواعد الأسلوب والممنوعات: «لا تذكر شهادة» ليست دليلًا على غيابها */
function trq_company(int $wid): string
{
    $o = ''; foreach (kb_get($wid) as $s => $d) if (is_array($d) && !in_array($s, kb_rule_secs(), true) && ($x = trim(kb_plain((string)$s, $d))) !== '') $o .= $x . "\n";
    $c = ''; foreach (['شهادة اعتماد ترخيص تصنيف سجل تجاري', 'ISO certificate license registration partner', 'خبرة سنوات مشاريع سابقة عملاء فريق مهندسون'] as $q) foreach (kb_relevant_chunks($wid, $q, 4) as $x) { $b = is_array($x) ? (string)($x['body'] ?? $x['text'] ?? '') : (string)$x; if ($b !== '' && mb_strpos($c, $b) === false) $c .= $b . "\n"; }
    return mb_substr($o, 0, 9000) . "\n" . mb_substr($c, 0, 9000);
}
/** هل يوجد هذا الاقتباس فعلًا في النص؟ تُتجاهل علامات الترقيم والهمزات */
function trq_in(string $q, string $norm): bool { $q = tnd_norm($q); return mb_strlen($q) > 5 && (mb_strpos($norm, $q) !== false || (mb_strlen($q) > 70 && mb_strpos($norm, mb_substr($q, 0, 60)) !== false)); }

/** ما أكده فريق الشركة عن وثائقها الدائمة. الشهادات تنتهي، فيُسأل عنها من جديد بعد ستة أشهر */
function trq_facts(int $wid): array { $f = json_decode((string)setting('trq_facts_' . $wid, ''), true); return is_array($f) ? array_filter($f, function ($x) { return is_array($x) && (int)($x['at'] ?? 0) > time() - 86400 * 180; }) : []; }
/** إجابات أُكدت بعد قراءة الملف تظهر عند فتحه من جديد، بلا قراءة ثانية */
function trq_known(array $l, array $F): array { foreach ($l as &$x) if ($x['s'] === '' && trq_lasting($x['g']) && ($f = $F[sha1(tnd_norm($x['n']))] ?? null)) { $x['s'] = $f['s']; $x['w'] = trq_said($f); } return $l; }
/** مصدر الإجابة يُحفظ بنصه الأصلي ويُعرض بلغة من يقرأ */
function trq_show(array $l): array { foreach ($l as &$x) $x['w'] = is_array($x['w'] ?? '') ? t(...array_map('strval', $x['w'])) : (string)($x['w'] ?? ''); return $l; }
function trq_said(array $f): array { return ['أكده %1$s في %2$s', $f['by'] !== '' ? $f['by'] : 'ungiz.com', fmt_date(gmdate('Y-m-d H:i:s', (int)$f['at']) . 'Z', 'd/m/Y')]; }
function trq_learn(int $wid, array $L): void
{
    $by = (string)(current_user()['name'] ?? ''); $F = trq_facts($wid); $ch = []; foreach ($L as $x) { if (!trq_lasting($x['g'])) continue; $k = sha1(tnd_norm($x['n'])); $s = $x['s']; if (in_array($s, ['have', 'missing'], true) && (($F[$k]['s'] ?? '') !== $s)) $ch[$k] = ['n' => $x['n'], 's' => $s, 'at' => time(), 'by' => $by]; elseif ($s === '' && isset($F[$k])) $ch[$k] = null; }
    if ($ch) setting_json_edit('trq_facts_' . $wid, function (array $v) use ($ch) { foreach ($ch as $k => $x) if ($x) $v[$k] = $x; else unset($v[$k]); return array_slice($v, -200, null, true); });
}

/** قراءة الشروط من الكراسة. تُحفظ أسبوعًا، فلا يُدفع ثمن قراءة الملف نفسه مرتين */
function trq_read(int $wid, int $tid, int $draft, string $txt = ''): array
{
    $t = crew_tender($tid); if (!$t) throw new AiException(t('هذه المنافسة لم تعد موجودة.'), 422);
    if ($txt === '') $txt = $draft ? trq_text($wid, $draft) : ''; if (mb_strlen($txt) < 200) throw new AiException(t('لم أجد في الملف نصًا أقرأ منه الشروط.'), 422);
    $doc = trq_focus($txt); $com = trq_company($wid); $F = array_values(trq_facts($wid)); $key = trq_key($wid, $tid, $draft); $sig = md5($doc . '|' . $com); $o = mi_cache_get($key, 86400 * 7); if (is_array($o) && ($o['sig'] ?? '') === $sig) return ['l' => trq_known($o['l'], trq_facts($wid)), 'c' => 0];
    $K = implode("\n", array_map(function ($x, $i) { return ($i + 1) . '. ' . $x['n']; }, $F, array_keys($F)));
    [$j, $c] = crew_ask('You check whether a company meets the conditions of a tender. DOC holds the parts of the tender booklet that mention conditions. List what the bidder must hold, prove, submit or do for the bid to be accepted: registrations, certificates, classification, similar projects, team qualifications, bank guarantees, visits, samples, authorisation letters, mandatory technical standards. Leave out work done after award, payment terms, penalties, general legal text, how to write or format the offer, and who is barred from bidding. Merge repeats. '
        . 'Reply {"reqs":[{"n":"the condition, at most 14 words, keeping any figure it states such as years or a percentage, no list numbering","q":"8 to 30 consecutive words copied exactly from DOC that state it","g":"doc|cert|exp|team|money|visit|tech|other","m":1,"if":"","k":0,"e":"have|missing|unknown","w":""}]}: up to ' . TRQ_MAX . ', the ones that decide acceptance first. '
        . '"g": doc = official registration or statutory certificate, cert = quality, security or partner certificate. "m": 1 when a bid without it is rejected or the text says it is required, 0 when it only adds points or is optional. "if": when it applies only in some case (for example only to contractors), that case in a few words, otherwise "". "k": the number of the same document in KNOWN, otherwise 0. '
        . '"e": "have" only if COMPANY states it, "missing" only if COMPANY states the company lacks it, otherwise "unknown"; offering a service to customers does not prove the company holds its certificate. "w": for have and missing, the exact words copied from COMPANY that prove it, otherwise "". Write "n" and "if" in ' . (lang() === 'ar' ? 'Arabic' : 'English') . '.',
        'TENDER: ' . $t['name'] . "\n\nKNOWN:\n" . ($K ?: '-') . "\n\nCOMPANY:\n" . $com . "\n\nDOC:\n" . $doc, 5000, 'reqs');
    $nd = tnd_norm($txt); $nc = tnd_norm($com); $l = []; $seen = [];
    foreach ($j['reqs'] as $x) { if (!is_array($x) || count($l) >= TRQ_MAX) continue; $n = trim((string)preg_replace('/\s*[(（][\d٠-٩]{1,2}[)）]\s*$/u', '', crew_s($x['n'] ?? '', 160))); $q = is_scalar($x['q'] ?? null) ? trim((string)preg_replace('/\s+/u', ' ', (string)$x['q'])) : ''; $k = tnd_norm($n); if ($k === '' || isset($seen[$k]) || !trq_in($q, $nd)) continue; $seen[$k] = 1;
        $g = is_string($x['g'] ?? null) && isset(trq_groups()[$x['g']]) ? $x['g'] : 'other'; $f = trq_lasting($g) ? ($F[(int)($x['k'] ?? 0) - 1] ?? null) : null; $s = ''; $w = '';
        if ($f) { $s = $f['s']; $w = trq_said($f); }
        elseif (in_array($x['e'] ?? '', ['have', 'missing'], true) && is_scalar($x['w'] ?? null) && trq_in((string)$x['w'], $nc)) { $s = $x['e']; $w = ['من ملف شركتك: %s', crew_s($x['w'], 200)]; }
        $l[] = ['i' => 'r' . (count($l) + 1), 'n' => $n, 'q' => mb_substr($q, 0, 320), 'g' => $g, 'm' => empty($x['m']) ? 0 : 1, 'if' => crew_s($x['if'] ?? '', 120), 's' => $s, 'w' => $w]; }
    mi_cache_put($key, ['sig' => $sig, 'l' => $l]); return ['l' => $l, 'c' => $c];
}
function trq_key(int $wid, int $tid, int $draft): string { return 'trq_' . $wid . '_' . $tid . '_' . $draft . '_' . lang(); }
/** القائمة المحفوظة على الخادم وعليها إجابات المستخدم. الأسماء والنصوص لا تأتي من المتصفح */
function trq_apply(array $l, array $st): array
{
    foreach ($l as &$x) if (array_key_exists($x['i'], $st)) { $v = is_string($st[$x['i']]) ? $st[$x['i']] : ''; if (!in_array($v, ['have', 'missing', 'na', ''], true)) continue; if ($v !== $x['s']) { $x['s'] = $v; $x['w'] = $v === '' ? '' : ['حدده %s', (string)(current_user()['name'] ?? '')]; } } return $l;
}

/** فحص كراسة من نافذة المنافسة: تُقرأ وتُحفظ شروطها في متابعة العمل. ما أجبته من قبل عن شرط بالاسم نفسه يبقى. الملف نفسه لا يُحفظ */
function trq_check(int $wid, int $tid, array $f, string $client, bool $mgr): float
{
    if (!vendors_rfq_ext_ok((string)$f['name'])) throw new AiException(t('نوع الملف غير مدعوم. ارفع PDF أو Excel أو Word أو صورة.'), 422); if ((int)$f['size'] > 20 * 1048576) throw new AiException(t('حجم الملف أكبر من 20 ميجابايت.'), 422);
    $img = (bool)preg_match('/\.(png|jpe?g)$/i', (string)$f['name']); $txt = trim($client);
    if (mb_strlen($txt) < 200 && !$img) try { $txt = trim((string)kb_extract((string)$f['tmp_name'], (string)$f['name'], (string)($f['type'] ?? ''))[0]); } catch (Throwable $e) { throw new AiException(mb_substr($e->getMessage(), 0, 200), 422); }
    if (mb_strlen($txt) < 200) throw new AiException(t('لم أجد في الملف نصًا أقرأ منه الشروط.'), 422);
    ai_budget_guard($wid); $o = trq_read($wid, $tid, -(int)(hexdec(substr(md5($txt), 0, 12)) % 1000000000) - 1, $txt); if (!$o['l']) throw new AiException(t('لم أجد في الملف شروطًا واضحة للتقديم. تأكد أنه ملف الكراسة.'), 422);
    $old = []; foreach (tw_get($tid)['reqs'] as $x) if ($x['s'] !== '') $old[tnd_norm($x['n'])] = $x; foreach ($o['l'] as &$x) if ($x['s'] === '' && ($p = $old[tnd_norm($x['n'])] ?? null)) { $x['s'] = $p['s']; $x['w'] = $p['w'] ?? ''; } unset($x);
    if (!tw_reqs_save($tid, $o['l'], $mgr)) throw new AiException(t('الحفظ للمدير أو المسؤول عن المنافسة.'), 403); return (float)$o['c'];
}
/** الحكم على ما هو محفوظ في متابعة العمل، فيتغير مع كل إجابة */
function trq_gate_saved(array $t, array $l): ?array
{
    if (!$l) return null; $wid = (int)ws('id'); $n = mi_cache_get('crewneed_' . $wid . '_' . (int)$t['id'] . '_' . lang(), 86400 * 7);
    return trq_gate($wid, $t, $l, crew_open('vendors') && is_array($n) ? array_column((array)($n['services'] ?? []), 'n') : [], true);
}

/** نسبة الفوز السابقة للشركة، من النتائج المسجلة فقط. null إن لم تكفِ */
function trq_wins(int $wid): array
{
    $q = db()->prepare("SELECT SUM(status = 'won') w, SUM(status IN ('won', 'lost')) n FROM tender_marks WHERE workspace_id = ?"); $q->execute([$wid]); $a = $q->fetch() ?: []; $o = [(int)($a['w'] ?? 0), (int)($a['n'] ?? 0)];
    $k = array_values(array_unique(array_filter([tb_ckey((string)ws('name')), tb_ckey((string)(kb_get($wid)['company']['name'] ?? ''))], function ($x) { return mb_strlen($x) > 3; })));
    if ($k) { tb_db(); $q = db()->prepare('SELECT COUNT(DISTINCT IF(win = 1, tender_id, NULL)) w, COUNT(DISTINCT tender_id) n FROM tender_bids WHERE ckey IN (' . implode(',', array_fill(0, count($k), '?')) . ') AND tender_id IN (SELECT tender_id FROM (SELECT DISTINCT tender_id FROM tender_bids WHERE win = 1) z)'); $q->execute($k); $b = $q->fetch() ?: []; if ((int)($b['n'] ?? 0) > $o[1]) $o = [(int)$b['w'], (int)$b['n']]; }
    return $o;
}
/** أكثر شركة فازت لدى الجهة: [الاسم، مرات فوزها، عدد المنافسات المعلنة] */
function trq_top(string $agency): array
{
    if (mb_strlen(trim($agency)) < 4) return []; tb_db(); $q = db()->prepare('SELECT b.ckey, MAX(b.company) c, COUNT(DISTINCT b.tender_id) w FROM tender_bids b JOIN tenders t ON t.id = b.tender_id WHERE t.agency = ? AND b.win = 1 GROUP BY b.ckey ORDER BY w DESC LIMIT 1'); $q->execute([$agency]); $r = $q->fetch(); if (!$r) return [];
    $q = db()->prepare('SELECT COUNT(DISTINCT b.tender_id) FROM tender_bids b JOIN tenders t ON t.id = b.tender_id WHERE t.agency = ? AND b.win = 1'); $q->execute([$agency]); return [(string)$r['c'], (int)$r['w'], (int)$q->fetchColumn()];
}

/** ندخل أو لا ندخل: قواعد ثابتة على الشروط والوقت والموردين. يعيد الحكم وأسبابه وما يمنع وما يجب عمله */
function trq_gate(int $wid, array $t, array $l, array $svc, bool $doc): array
{
    $stop = $ask = $why = $warn = []; $left = $t['deadline'] ? (int)floor((strtotime((string)$t['deadline']) - time()) / 86400) : null;
    $on = array_values(array_filter($l, function ($x) { return $x['s'] !== 'na'; })); $must = array_values(array_filter($on, function ($x) { return $x['m']; })); $have = count(array_filter($must, function ($x) { return $x['s'] === 'have'; }));
    if ($left !== null && $left < 0) $stop[] = t('أُغلقت المنافسة.'); elseif ($left !== null && $left < 3) $stop[] = t('الأيام المتبقية: %s، ولا تكفي لجمع الأسعار وتجهيز العرض.', $left); elseif ($left !== null && $left < 8) $warn[] = t('الأيام المتبقية قليلة (%s) لجمع الأسعار وتجهيز العرض.', $left); elseif ($left !== null) $why[] = t('الأيام المتبقية: %s، وهي تكفي لجمع الأسعار.', $left); else $warn[] = t('موعد الإغلاق غير معلن.');
    foreach ($on as $x) { if ($x['m'] && $x['s'] === 'missing') $stop[] = t('شرط إلزامي ناقص: %s', $x['n']); elseif ($x['m'] && $x['s'] === '') $ask[] = $x['n']; elseif (!$x['m'] && $x['s'] === 'missing') $warn[] = t('شرط غير إلزامي ناقص: %s', $x['n']); }
    if ($must && $have === count($must)) $why[] = t('كل الشروط الإلزامية متوفرة (%s).', $have); elseif ($have) $why[] = t('متوفر %1$s من %2$s شرطًا إلزاميًا.', $have, count($must));
    if ($svc) { $ok = []; $no = []; foreach ($svc as $s) { $n = count(vendors_rfq_by_svc($wid, [$s])); if ($n) $ok[] = $s . ' (' . $n . ')'; else $no[] = $s; } if ($ok) $why[] = t('لديك موردون لهذه الخدمات: %s.', implode('، ', $ok)); if ($no) $warn[] = t('لا مورد مسجلًا لديك لـ: %s.', implode('، ', $no)); }
    $p = trq_top((string)$t['agency']); if ($p && $p[2] >= 5 && $p[1] >= 3 && $p[1] * 3 >= $p[2]) $warn[] = t('فازت %1$s بـ %2$s من %3$s منافسة معلنة لدى هذه الجهة.', $p[0], $p[1], $p[2]);
    if (!$doc) $warn[] = t('لم أقرأ الكراسة، فلا أعرف شروطها. هذا الحكم على الوقت والموردين فقط.'); elseif (!$l) $warn[] = t('لم أجد في الملف شروطًا واضحة للتقديم. راجعها بنفسك.');
    [$w, $n] = trq_wins($wid);
    return ['v' => $stop ? 'no' : ($ask || !$doc || !$l ? 'wait' : 'go'), 'stop' => $stop, 'ask' => $ask, 'why' => $why, 'warn' => $warn, 'win' => $n >= TRQ_WIN_MIN ? t('نسبة فوز شركتك في النتائج المسجلة: %1$s%% (%2$s من %3$s). ليست توقعًا لهذه المنافسة.', (string)round($w * 100 / $n), $w, $n) : t('لا أعرض نسبة فوز: المسجل لشركتك %1$s نتيجة، والحد الأدنى للحساب %2$s.', $n, TRQ_WIN_MIN), 'c' => 0];
}

/** درجة جاهزية العرض: كل شرط إلزامي بثلاث نقاط، وكل مهمة بنقطتين، وكل شرط غير إلزامي بنقطة. ما لا ينطبق لا يُحسب */
function trq_score(array $reqs, array $tasks): ?array
{
    $a = $b = $m = $mk = 0; foreach ($reqs as $x) { if (($x['s'] ?? '') === 'na') continue; $p = empty($x['m']) ? 1 : 3; $b += $p; if (($x['s'] ?? '') === 'have') $a += $p; elseif ($p === 3) { $m++; if (($x['s'] ?? '') === '') $mk++; } }
    $td = 0; foreach ($tasks as $x) { $b += 2; if (!empty($x['d'])) $a += 2; else $td++; } if (!$b) return null;
    $n = []; if ($m - $mk) $n[] = t('شروط إلزامية ناقصة: %s', $m - $mk); if ($mk) $n[] = t('شروط إلزامية لم تُؤكد: %s', $mk); if ($td) $n[] = t('مهام لم تُنجز: %s', $td); if (!$reqs) $n[] = t('شروط الكراسة غير محسوبة');
    return ['p' => (int)floor($a * 100 / $b), 'lv' => $m ? 'low' : ($a === $b && $reqs ? 'high' : 'mid'), 'l' => $m ? t('غير جاهز') : ($a === $b && $reqs ? t('جاهز للتقديم') : t('قيد التجهيز')), 'n' => $n];
}
