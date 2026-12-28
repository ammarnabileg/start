<?php
/** متابعات البريد: عروض أسعار أُرسلت بلا رد، وعملاء توقفوا عن المراسلة. تُقرأ عند الطلب ولا يُحفظ منها شيء إلا بصمة ما تجاهله المستخدم */

const MF_MAX = 5000; // أقصى عدد رسائل في المراجعة الواحدة
const MF_QUOTE = '/عرض\s*(ال)?(سعر|أسعار|اسعار|مالي|فني)|عروض\s*(ال)?(أسعار|اسعار)|تسعير|فاتورة\s*(أولية|اولية|مبدئية)|\b(quotations?|quotes?|proposals?|pro-?forma|price\s*(offer|list)|estimate)\b/iu';
const MF_BUY = '/طلب\s*(عرض|عروض|تسعير)|\b(rfq|rfp|request\s+for\s+(a\s+)?(quotation|quote|proposal|pricing))\b/iu'; // نحن المشترون
const MF_AUTO = '/^\s*(automatic reply|auto(matic)?[ -]?reply|out of office|رد تلقائي|undeliverable|delivery status)/iu';
const MF_BOT = '/^(no-?_?reply|do-?not-?reply|donotreply|mailer-daemon|postmaster|notifications?|notify|alerts?|newsletters?|news|bounces?|updates?|automated|system)\b/i';

const MF_WANT = '/طلب\s*(عرض|عروض|تسعير|سعر|شراء)|(نرغب|أرغب|ارغب|نود|أود)\s*(في|ب|شراء|طلب|الحصول|معرفة)|(نحتاج|أحتاج|احتاج|نبحث\s*عن|أبحث\s*عن|مهتم(ون|ين)?\s*ب)|(كم|ما)\s*(سعر|تكلفة|أسعار|هي\s*أسعار)|\b(rfq|rfp|request\s+for\s+(a\s+)?(quotation|quote|proposal|pricing)|(need|send|get|provide)\s+(me\s+|us\s+)?(a\s+|your\s+)?(quote|quotation|price|pricing|proposal)|interested\s+in\s+(your|buying|purchasing|ordering)|how\s+much|would\s+like\s+to\s+(order|buy|purchase|discuss)|looking\s+for\s+(a\s+)?(supplier|vendor|partner|provider))\b/iu';
const MF_BULK = '/unsubscribe|view (this email )?in (your )?browser|إلغاء الاشتراك|الغاء الاشتراك/iu';
const MF_DUE = '/تجديد|تنتهي|ينتهي|انتهاء|\b(renew(al|als|s|ed|ing)?|expir(y|es|e|ing|ation))\b/iu';
const MF_DUE_NO = '/password|passcode|verification|one[- ]time|\botp\b|reset link|sign[- ]?in|discount|\bsale\b|coupon|voucher|كلمة المرور|رمز التحقق|رمز الدخول|خصم|قسيمة/iu';

/** تواريخ قريبة من كلمة انتهاء أو تجديد في النص: [وقت، هل ترتيب اليوم والشهر غير مؤكد] أو null */
function mf_due_date(string $s): ?array
{
    static $mo = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12, 'يناير' => 1, 'فبراير' => 2, 'مارس' => 3, 'أبريل' => 4, 'ابريل' => 4, 'إبريل' => 4, 'مايو' => 5, 'يونيو' => 6, 'يوليو' => 7, 'أغسطس' => 8, 'اغسطس' => 8, 'سبتمبر' => 9, 'أكتوبر' => 10, 'اكتوبر' => 10, 'نوفمبر' => 11, 'ديسمبر' => 12];
    $s = mb_substr(strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']), 0, 20000);
    if (!preg_match_all(MF_DUE, $s, $w, PREG_OFFSET_CAPTURE)) return null; $w = array_column($w[0], 1); $M = '(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?|(' . implode('|', array_slice(array_keys($mo), 12)) . ')'; $c = [];
    $add = function (int $o, int $y, int $m, int $d, bool $amb = false) use (&$c, $w) { if (!checkdate($m, $d, $y)) return; $g = min(array_map(function ($x) use ($o) { return abs($x - $o); }, $w)); if ($g <= 160) $c[] = [$g, gmmktime(12, 0, 0, $m, $d, $y), $amb]; };
    preg_match_all('~(?<!\d)(20\d\d)[-/.](\d{1,2})[-/.](\d{1,2})(?!\d)~', $s, $a, PREG_SET_ORDER | PREG_OFFSET_CAPTURE); foreach ($a as $x) $add($x[0][1], (int)$x[1][0], (int)$x[2][0], (int)$x[3][0]);
    preg_match_all('~(?<![\d/.-])(\d{1,2})[-/.](\d{1,2})[-/.](20\d\d)(?!\d)~', $s, $a, PREG_SET_ORDER | PREG_OFFSET_CAPTURE); foreach ($a as $x) { $p = (int)$x[1][0]; $q = (int)$x[2][0]; if ($q > 12) $add($x[0][1], (int)$x[3][0], $p, $q); else $add($x[0][1], (int)$x[3][0], $q, $p, $p <= 12 && $p !== $q); }
    preg_match_all('~(?<!\d)(\d{1,2})(?:st|nd|rd|th)?[\s-]+(?:of\s+)?(' . $M . ')[\s,،-]+(20\d\d)~iu', $s, $a, PREG_SET_ORDER | PREG_OFFSET_CAPTURE); foreach ($a as $x) $add($x[0][1], (int)end($x)[0], $mo[mb_strtolower($x[2][0])] ?? $mo[strtolower(substr($x[2][0], 0, 3))] ?? 0, (int)$x[1][0]);
    preg_match_all('~\b((?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*)\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(20\d\d)~i', $s, $a, PREG_SET_ORDER | PREG_OFFSET_CAPTURE); foreach ($a as $x) $add($x[0][1], (int)$x[3][0], $mo[strtolower(substr($x[1][0], 0, 3))], (int)$x[2][0]);
    if (!$c) return null; sort($c); return [$c[0][1], $c[0][2]];
}
function mf_left(int $d): string { return $d === 0 ? t('اليوم') : ($d === 1 ? t('غدًا') : ($d === 2 ? t('بعد يومين') : ($d <= 10 ? t('بعد %s أيام', (string)$d) : t('بعد %s يومًا', (string)$d)))); }

/** رسائل المدة من كل المجلدات، الأحدث أولًا */
function mf_read(int $uid, string $em, int $days): array
{
    $from = gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400); $root = uc_ms_root(uc_mail_get($uid, $em)); $o = []; $t0 = microtime(true); $cut = false;
    for ($sk = 0; ; $sk += 500) {
        $j = mi_get($uid, $em, $root . '/messages?$top=500&$skip=' . $sk . '&$orderby=receivedDateTime%20desc&$select=id,subject,from,toRecipients,receivedDateTime,bodyPreview,conversationId,isDraft&$filter=' . rawurlencode("receivedDateTime ge $from"));
        foreach ((array)($j['value'] ?? []) as $x) if (empty($x['isDraft'])) $o[] = $x;
        if (empty($j['@odata.nextLink'])) break; if ($sk + 500 >= MF_MAX || microtime(true) - $t0 > 30) { $cut = true; break; }
    }
    return [$o, $cut];
}

function mf_ext(string $a, string $em): bool
{
    if (!filter_var($a, FILTER_VALIDATE_EMAIL) || strcasecmp($a, $em) === 0 || preg_match(MF_BOT, $a)) return false; $d = mb_strtolower(substr((string)strrchr($a, '@'), 1)); $m = mb_strtolower(substr((string)strrchr($em, '@'), 1));
    return $d !== $m || (bool)preg_match(MS_FREE, $d);
}

function mf_skip_key(int $uid, string $em): string { return 'mi_skip_' . $uid . '_' . uc_mail_key($em); }
function mf_skips(int $uid, string $em): array { return array_values(array_filter(explode(',', (string)setting(mf_skip_key($uid, $em), '')))); }
/** للبريد المشترك: التجاهل يسري على كل الأعضاء */
function mf_skip(int $uid, string $em, string $k, bool $on): void
{
    if (!preg_match('/^[a-f0-9]{24}$/', $k)) throw new RuntimeException(t('طلب غير صحيح.')); ai_lock('mf_skip', $uid, 5); unset($GLOBALS['__settings']);
    $l = array_values(array_diff(mf_skips($uid, $em), [$k])); if ($on) $l[] = $k; save_setting(mf_skip_key($uid, $em), implode(',', array_slice($l, -400)));
}

/** عملاء يحق للعضو فتحهم من بين هذه العناوين */
function mf_leads(array $em): array
{
    $em = array_values(array_unique($em)); if (!$em || !ms_crm()) return []; $o = []; $mg = can('crm.manage');
    foreach (array_chunk($em, 300) as $c) { $st = db()->prepare('SELECT id, name, company, email FROM crm_leads WHERE workspace_id = ? AND email IN (' . implode(',', array_fill(0, count($c), '?')) . ')' . ($mg ? '' : ' AND (owner_id IS NULL OR owner_id = 0 OR owner_id = ?)') . ' ORDER BY id'); $st->execute(array_merge([(int)ws('id')], $c, $mg ? [] : [(int)(current_user()['id'] ?? 0)]));
        foreach ($st->fetchAll() as $r) $o[mb_strtolower((string)$r['email'])] = ['n' => (string)$r['company'] ?: (string)$r['name'], 'u' => url('prospects', ['lead' => (int)$r['id']])]; }
    return $o;
}

function mf_ago(int $d): string { $m = max(2, (int)round($d / 30)); return $d < 60 ? ($d <= 10 ? t('منذ %s أيام', (string)$d) : t('منذ %s يومًا', (string)$d)) : ($m === 2 ? t('منذ شهرين') : ($m <= 10 ? t('منذ %s أشهر', (string)$m) : t('منذ %s شهرًا', (string)$m))); }

/** نص متابعة جاهز بلغة الرسالة الأصلية. يراجعه المستخدم قبل الإرسال */
function mf_text(string $k, string $n, string $sub, bool $ar): string
{
    $n = filter_var($n, FILTER_VALIDATE_EMAIL) ? '' : $n;
    if ($k === 'miss') return $ar ? 'مرحبًا' . ($n !== '' ? ' ' . $n : '') . "،\n\nنعتذر عن تأخر الرد على رسالتكم بخصوص «" . $sub . "». هل ما زلتم بحاجة إلى ذلك؟ يسعدنا تجهيز المطلوب فور تأكيدكم.\n\nفي انتظار ردكم." : 'Hello' . ($n !== '' ? ' ' . $n : '') . ",\n\nApologies for the late reply to your message about \"" . $sub . "\". Do you still need this? We'd be glad to help as soon as you confirm.\n\nLooking forward to your reply.";
    if ($k === 'due') return $ar ? "مرحبًا،\n\nأتواصل معكم بخصوص «" . $sub . "» مع اقتراب الموعد. نرجو إرسال تفاصيل التجديد: المدة، والسعر، والخطوات المطلوبة.\n\nشكرًا لكم." : "Hello,\n\nI'm writing about \"" . $sub . "\" as the date is approaching. Could you please send the renewal details: term, price and next steps?\n\nThank you.";
    if ($k === 'quote') return $ar ? 'مرحبًا' . ($n !== '' ? ' ' . $n : '') . "،\n\nأتابع معكم بخصوص «" . $sub . "». هل اطلعتم عليه؟ يسعدني الإجابة عن أي سؤال، أو تعديل ما يلزم ليناسبكم.\n\nفي انتظار ردكم." : 'Hello' . ($n !== '' ? ' ' . $n : '') . ",\n\nI'm following up on \"" . $sub . "\". Have you had a chance to review it? I'm happy to answer any questions or adjust it to suit you.\n\nLooking forward to your reply.";
    return $ar ? 'مرحبًا' . ($n !== '' ? ' ' . $n : '') . "،\n\nمضت مدة منذ آخر تواصل بيننا، وأود الاطمئنان عليكم. هل لديكم احتياج حالي يمكننا المساعدة فيه؟\n\nيسعدني ترتيب مكالمة قصيرة في الوقت المناسب لكم." : 'Hello' . ($n !== '' ? ' ' . $n : '') . ",\n\nIt's been a while since we last spoke, and I wanted to check in. Is there anything we can help you with at the moment?\n\nI'd be glad to arrange a short call at a time that suits you.";
}

function mf_scan(int $uid, string $em): array
{
    [$ms, $cut] = mf_read($uid, $em, 365); $now = time(); $in = []; $out = []; $q = []; $P = []; $cin = []; $want = []; $co = []; $due = []; $skip = array_flip(mf_skips($uid, $em));
    $sub = function (string $s): string { return trim((string)preg_replace('/^(\s*(re|fw|fwd|رد|إعادة توجيه)\s*:\s*)+/iu', '', $s)); }; $isAr = function (string $s): bool { return (bool)preg_match('/\p{Arabic}/u', $s); };
    foreach (array_reverse($ms) as $x) { // من الأقدم إلى الأحدث
        $dt = (string)($x['subject'] ?? '') . " \n" . (string)($x['bodyPreview'] ?? ''); if (preg_match(MF_DUE, $dt) && !preg_match(MF_DUE_NO, $dt) && !preg_match(MF_AUTO, $dt)) $due[] = $x;
        $f = mi_who((array)($x['from'] ?? [])); $a = mb_strtolower($f['e']); $ts = (int)strtotime((string)($x['receivedDateTime'] ?? '')); $s = (string)($x['subject'] ?? ''); $cv = (string)($x['conversationId'] ?? ''); if (!$ts || $a === '') continue;
        if (strcasecmp($a, $em) === 0) {
            $to = []; foreach ((array)($x['toRecipients'] ?? []) as $r) { $w = mi_who((array)$r); if (mf_ext($w['e'], $em)) $to[mb_strtolower($w['e'])] = $w; }
            if ($cv !== '') $co[$cv] = $ts; foreach ($to as $k => $w) { $out[$k][] = $ts; $P[$k]['n'] = $P[$k]['n'] ?? $w['n']; }
            if (!$to || $cv === '') continue; $txt = $s . ' ' . (string)($x['bodyPreview'] ?? '');
            if (isset($q[$cv])) { $q[$cv]['sent'][] = $ts; } elseif ($ts > $now - 90 * 86400 && preg_match(MF_QUOTE, $txt) && !preg_match(MF_BUY, $s)) $q[$cv] = ['id' => (string)$x['id'], 's' => $s, 'to' => $to, 't' => $ts, 'sent' => [], 'ar' => $isAr($txt)];
        } elseif (mf_ext($a, $em) && !preg_match(MF_AUTO, $s)) { $in[$a][] = $ts; $P[$a] = ['n' => $f['n'], 'id' => (string)$x['id'], 's' => $s, 'ar' => $isAr($s . ' ' . (string)($x['bodyPreview'] ?? ''))]; if ($cv !== '') $cin[$cv] = $ts;
            $tx = $s . " \n" . (string)($x['bodyPreview'] ?? ''); if (preg_match(MF_WANT, $tx) && !preg_match(MF_BULK, $tx)) $want[$a] = ['t' => $ts, 'cv' => $cv] + $P[$a]; }
    }
    $Q = [];
    foreach ($q as $cv => $x) { // أي رد لاحق من أحد المستلمين، ولو في رسالة منفصلة، يُسقط العرض من القائمة
        $last = max([$x['t'], ...$x['sent']]); if ($now - $last < 3 * 86400 || ($cin[$cv] ?? 0) > $x['t']) continue; foreach ($x['to'] as $a => $w) if (isset($in[$a]) && max($in[$a]) > $x['t']) continue 2;
        $k = substr(sha1('q|' . mb_strtolower($em) . '|' . $cv . '|' . $x['t']), 0, 24); if (isset($skip[$k])) continue; $w = reset($x['to']); $ss = $sub($x['s']) ?: t('(بلا عنوان)'); $d = intdiv($now - $x['t'], 86400);
        $Q[] = ['k' => $k, 'id' => $x['id'], 'n' => $w['n'], 'e' => $w['e'], 'more' => count($x['to']) - 1, 's' => $ss, 'ago' => mf_ago($d), 'x' => $x['sent'] ? t('متابعات بلا رد: %s', (string)count($x['sent'])) : t('لم تتابعه بعد'), 'd' => $d, 'pre' => ['to' => implode(',', array_column($x['to'], 'e')), 'subject' => 'RE: ' . $ss, 'body' => mf_text('quote', count($x['to']) === 1 ? $w['n'] : '', $ss, $x['ar'])]];
    }
    $V = [];
    foreach ($in as $a => $l) { // الموردون والموزعون ليسوا عملاء. مراسلة متبادلة ثم صمت أطول بكثير من المعتاد بينكم
        $n = count($l); if ($n < 3 || empty($out[$a]) || ms_vendor($a)) continue; $last = max(end($l), max($out[$a])); $d = intdiv($now - end($l), 86400); $gap = max(1, (int)round((end($l) - $l[0]) / 86400 / ($n - 1)));
        if ($now - $last < 45 * 86400 || $d < 3 * $gap) continue; $k = substr(sha1('v|' . mb_strtolower($em) . '|' . $a . '|' . end($l)), 0, 24); if (isset($skip[$k])) continue; $p = $P[$a];
        $V[] = ['k' => $k, 'id' => $p['id'] ?? '', 'n' => $p['n'], 'e' => $a, 'more' => 0, 's' => $sub($p['s'] ?? '') ?: t('(بلا عنوان)'), 'ago' => mf_ago($d), 'x' => t('عدد رسائله: %s · متوسط الأيام بينها: %s', (string)$n, (string)$gap), 'd' => $d, 'w' => $n + 2 * count($out[$a]), 'pre' => ['to' => $a, 'subject' => !empty($p['ar']) ? 'للاطمئنان والمتابعة' : 'Checking in', 'body' => mf_text('gone', $p['n'], '', !empty($p['ar']))]];
    }
    $M = [];
    foreach ($want as $a => $x) { // طلب شراء لم نرد عليه، لا في المحادثة ولا في رسالة منفصلة. من يراسل كثيرًا بلا أي رد منا مرسل جماعي غالبًا
        $d = intdiv($now - $x['t'], 86400); if ($d < 3 || (!empty($out[$a]) && max($out[$a]) >= $x['t']) || ($co[$x['cv']] ?? 0) >= $x['t'] || (empty($out[$a]) && count($in[$a]) > 5) || ms_vendor($a)) continue;
        $k = substr(sha1('m|' . mb_strtolower($em) . '|' . $a . '|' . $x['t']), 0, 24); if (isset($skip[$k])) continue; $ss = $sub($x['s']) ?: t('(بلا عنوان)');
        $M[] = ['k' => $k, 'id' => $x['id'], 'n' => $x['n'], 'e' => $a, 'more' => 0, 's' => $ss, 'ago' => mf_ago($d), 'x' => empty($out[$a]) ? t('لم ترد عليه من قبل') : t('سبق التواصل بينكما'), 'd' => $d, 'pre' => ['to' => $a, 'subject' => 'RE: ' . $ss, 'body' => mf_text('miss', $x['n'], $ss, $x['ar'])]];
    }
    $D = []; $nb = 0; $t0 = microtime(true); $skd = 0; $done = [];
    foreach (array_reverse($due) as $x) { // الأحدث أولًا: آخر رسالة عن العقد تحدد موعده
        $s = (string)($x['subject'] ?? ''); $txt = $s . " \n" . (string)($x['bodyPreview'] ?? ''); $cv = (string)($x['conversationId'] ?? ''); if ($cv !== '' && isset($done[$cv])) continue;
        if (preg_match('/تم (ال)?تجديد|has been renewed|renewed successfully|successfully renewed/iu', $txt)) { $done[$cv] = 1; continue; } // جُدد بالفعل
        if (!($dd = mf_due_date($txt))) { if ($nb >= 25 || microtime(true) - $t0 > 12) { $skd++; continue; } $nb++; try { $j = mi_get($uid, $em, uc_ms_root(uc_mail_get($uid, $em)) . '/messages/' . rawurlencode((string)$x['id']) . '?$select=body'); } catch (Throwable $e) { $skd++; continue; } $b = (string)($j['body']['content'] ?? ''); $b = ($j['body']['contentType'] ?? '') === 'html' ? vi_html_text($b) : $b; if (preg_match(MF_DUE_NO, mb_substr($b, 0, 3000)) || !($dd = mf_due_date($b))) continue; }
        $left = (int)floor(($dd[0] - gmmktime(0, 0, 0)) / 86400); if ($cv !== '') $done[$cv] = 1; if ($left < 0 || $left > 90) continue; $w = mi_who((array)($x['from'] ?? [])); $a = mb_strtolower($w['e']); if (strcasecmp($a, $em) === 0) { $w = mi_who((array)($x['toRecipients'][0] ?? [])); $a = mb_strtolower($w['e']); } if ($a === '') continue;
        $k = substr(sha1('d|' . mb_strtolower($em) . '|' . substr((string)strrchr($a, '@'), 1) . '|' . gmdate('Ymd', $dd[0]) . '|' . $sub($s)), 0, 24); if (isset($skip[$k]) || isset($D[$k])) continue; $ss = $sub($s) ?: t('(بلا عنوان)');
        $D[$k] = ['k' => $k, 'id' => (string)$x['id'], 'n' => $w['n'], 'e' => $w['e'], 'more' => 0, 's' => $ss, 'ago' => mf_left($left), 'x' => t('التاريخ في الرسالة: %s', gmdate('d/m/Y', $dd[0])) . ($dd[1] ? ' · ' . t('ترتيب اليوم والشهر غير مؤكد، راجع الرسالة') : ''), 'd' => $left, 'hot' => $left <= 30, 'pre' => preg_match(MF_BOT, $a) ? null : ['to' => $a, 'subject' => 'RE: ' . $ss, 'body' => mf_text('due', '', $ss, $isAr($txt))]];
    }
    $D = array_values($D); usort($D, function ($a, $b) { return $a['d'] <=> $b['d']; });
    $L = mf_leads(array_merge(array_column($Q, 'e'), array_column($V, 'e'), array_column($M, 'e'), array_column($D, 'e'))); foreach ([&$Q, &$V, &$M, &$D] as &$l) foreach ($l as &$x) { $x['lead'] = $L[mb_strtolower($x['e'])] ?? null; unset($x); } unset($l);
    usort($Q, function ($a, $b) { return [$b['lead'] ? 1 : 0, $a['d']] <=> [$a['lead'] ? 1 : 0, $b['d']]; }); usort($V, function ($a, $b) { return [$b['lead'] ? 1 : 0, $b['w']] <=> [$a['lead'] ? 1 : 0, $a['w']]; });
    usort($M, function ($a, $b) { return [$b['lead'] ? 1 : 0, $a['d']] <=> [$a['lead'] ? 1 : 0, $b['d']]; });
    $old = $ms ? (string)end($ms)['receivedDateTime'] : ''; $f = t('راجعنا %s رسالة من آخر سنة. لم نحفظ شيئًا منها.', number_format(count($ms))); if ($cut) $f = t('راجعنا أحدث %s رسالة فقط، حتى %s. لم نحفظ شيئًا منها.', number_format(count($ms)), fmt_date($old, 'd/m/Y'));
    return ['quote' => array_slice($Q, 0, 100), 'gone' => array_slice($V, 0, 100), 'miss' => array_slice($M, 0, 100), 'due' => array_slice($D, 0, 100), 'n' => ['quote' => count($Q), 'gone' => count($V), 'miss' => count($M), 'due' => count($D)], 'foot' => $f . ($skd ? ' ' . t('رسائل تجديد لم نقرأ نصها كاملًا: %s', (string)$skd) : '')];
}
