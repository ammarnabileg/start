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
const MF_DONE = '/تم (ال)?تجديد|has been renewed|renewed successfully|successfully renewed/iu';
const MF_DUE_NO = '/password|passcode|verification|one[- ]time|\botp\b|reset link|sign[- ]?in|discount|\bsale\b|coupon|voucher|كلمة المرور|رمز التحقق|رمز الدخول|خصم|قسيمة/iu';

/** تواريخ قريبة من كلمة انتهاء أو تجديد في النص: [وقت، هل ترتيب اليوم والشهر غير مؤكد] أو null */
function mf_due_date(string $s, int $ts = 0): ?array
{
    static $mo = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12, 'يناير' => 1, 'فبراير' => 2, 'مارس' => 3, 'أبريل' => 4, 'ابريل' => 4, 'إبريل' => 4, 'مايو' => 5, 'يونيو' => 6, 'يوليو' => 7, 'أغسطس' => 8, 'اغسطس' => 8, 'سبتمبر' => 9, 'أكتوبر' => 10, 'اكتوبر' => 10, 'نوفمبر' => 11, 'ديسمبر' => 12];
    $s = mb_substr(strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']), 0, 20000);
    if (!preg_match_all(MF_DUE, $s, $w, PREG_OFFSET_CAPTURE)) return null; $w = array_column($w[0], 1); $M = '(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.?|(' . implode('|', array_slice(array_keys($mo), 12)) . ')'; $c = [];
    $add = function (int $o, int $y, int $m, int $d, bool $amb = false) use (&$c, $w) { if (!checkdate($m, $d, $y)) return; $g = min(array_map(function ($x) use ($o) { return abs($x - $o); }, $w)); if ($g <= 160) $c[] = [$g, gmmktime(12, 0, 0, $m, $d, $y), $amb]; };
    preg_match_all('~(?<!\d)(20\d\d)[-/.](\d{1,2})[-/.](\d{1,2})(?!\d)~', $s, $a, PREG_SET_ORDER | PREG_OFFSET_CAPTURE); foreach ($a as $x) $add($x[0][1], (int)$x[1][0], (int)$x[2][0], (int)$x[3][0]);
    preg_match_all('~(?<![\d/.-])(\d{1,2})[-/.](\d{1,2})[-/.](20\d\d)(?!\d)~', $s, $a, PREG_SET_ORDER | PREG_OFFSET_CAPTURE); foreach ($a as $x) { $p = (int)$x[1][0]; $q = (int)$x[2][0]; if ($q > 12) $add($x[0][1], (int)$x[3][0], $p, $q); else $add($x[0][1], (int)$x[3][0], $q, $p, $p <= 12 && $p !== $q); }
    preg_match_all('~(?<!\d)(\d{1,2})(?:st|nd|rd|th)?[\s-]+(?:of\s+)?(' . $M . ')[\s,،-]+(20\d\d)~iu', $s, $a, PREG_SET_ORDER | PREG_OFFSET_CAPTURE); foreach ($a as $x) $add($x[0][1], (int)end($x)[0], $mo[mb_strtolower($x[2][0])] ?? $mo[strtolower(substr($x[2][0], 0, 3))] ?? 0, (int)$x[1][0]);
    preg_match_all('~\b((?:jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*)\.?\s+(\d{1,2})(?:st|nd|rd|th)?,?\s+(20\d\d)~i', $s, $a, PREG_SET_ORDER | PREG_OFFSET_CAPTURE); foreach ($a as $x) $add($x[0][1], (int)$x[3][0], $mo[strtolower(substr($x[1][0], 0, 3))], (int)$x[2][0]);
    if (!$c && $ts) { // مدة نسبية: «ينتهي خلال 30 يومًا» تُحسب من تاريخ الرسالة. تُقبل بعد كلمة الانتهاء مباشرة فقط
        $U = '(days?|weeks?|months?|يوم[اً]*|أيام|ايام|أسبوع[اً]*|أسابيع|اسابيع|شهر[اً]*|أشهر|اشهر|شهور)';
        if (preg_match('/(?:expir(?:y|es|e|ing)|renew(?:al)?(?:\s+is)?(?:\s+due)?|due\s+for\s+renewal|ت?ينتهي|تنتهي|تجديد\S*)[^.\n]{0,40}?(?:within|in|خلال|بعد)\s+(?:the\s+next\s+)?(\d{1,3})\s*' . $U . '/iu', $s, $m)) { $n = (int)$m[1]; $n *= preg_match('/week|سبوع|سابيع/iu', $m[2]) ? 7 : (preg_match('/month|شهر|شهور/iu', $m[2]) ? 30 : 1); if ($n >= 1 && $n <= 400) return [$ts + $n * 86400, false]; }
    }
    if (!$c) return null; sort($c); return [$c[0][1], $c[0][2]];
}
function mf_left(int $d): string { return $d === 0 ? t('اليوم') : ($d === 1 ? t('غدًا') : ($d === 2 ? t('بعد يومين') : ($d <= 10 ? t('بعد %s أيام', (string)$d) : t('بعد %s يومًا', (string)$d)))); }

/** رسائل المدة من كل المجلدات، الأحدث أولًا. تُقسَّم المدة نوافذ زمنية تُقرأ أربعٌ منها معًا (حد Microsoft لكل صندوق)، والأحدث يسبق */
function mf_read(int $uid, string $em, int $days): array
{
    $root = uc_ms_root(uc_mail_get($uid, $em)); $tok = uc_ms_access($uid, $em); $now = time(); $ed = array_values(array_filter([0, 7, 14, 21, 30, 45, 60, 75, 90, 120, 150, 180, 210, 240, 270, 300, 330], function ($d) use ($days) { return $d < $days; })); $ed[] = $days;
    $z = function (int $d) use ($now) { return gmdate('Y-m-d\TH:i:s\Z', $now - $d * 86400); }; $qu = [];
    for ($i = 0; $i < count($ed) - 1; $i++) $qu[] = [$i, $root . '/messages?$top=250&$orderby=receivedDateTime%20desc&$select=id,subject,from,toRecipients,receivedDateTime,bodyPreview,conversationId,isDraft,hasAttachments&$filter=' . rawurlencode('receivedDateTime ge ' . $z($ed[$i + 1]) . ($i ? ' and receivedDateTime lt ' . $z($ed[$i]) : '')), 0];
    $mh = curl_multi_init(); $run = []; $o = []; $open = []; $t0 = microtime(true); $cut = false; $err = '';
    while (($qu && !$cut) || $run) {
        if (!$cut && (count($o) >= MF_MAX || microtime(true) - $t0 > 35)) $cut = (bool)$qu;
        while (!$cut && $qu && count($run) < 4 && $err === '') { $x = array_shift($qu); $ch = net_curl_init('https://graph.microsoft.com/v1.0' . $x[1]); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_ENCODING => '', CURLOPT_TIMEOUT => 25, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok]]); curl_multi_add_handle($mh, $ch); $run[(int)$ch] = [$ch, $x]; }
        if ($err !== '' && !$run) break;
        do { $st = curl_multi_exec($mh, $n); } while ($st === CURLM_CALL_MULTI_PERFORM); if ($n) curl_multi_select($mh, 0.5);
        while ($d = curl_multi_info_read($mh)) {
            $ch = $d['handle']; $x = $run[(int)$ch][1]; unset($run[(int)$ch]); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $j = $code === 200 ? json_decode((string)curl_multi_getcontent($ch), true) : null; curl_multi_remove_handle($mh, $ch); curl_close($ch);
            if (!is_array($j)) { if (++$x[2] > 2 || in_array($code, [401, 403], true)) $err = $x[1]; else { if ($code === 429) sleep(1); array_unshift($qu, $x); } continue; }
            $l = (array)($j['value'] ?? []); foreach ($l as $m) if (empty($m['isDraft'])) $o[(string)($m['id'] ?? count($o))] = $m;
            unset($open[$x[0]]); if (!empty($j['@odata.nextLink']) && $l) { $open[$x[0]] = (string)(end($l)['receivedDateTime'] ?? ''); array_unshift($qu, [$x[0], (string)preg_replace('~^https?://[^/]+/v1\.0~', '', (string)$j['@odata.nextLink']), 0]); }
        }
    }
    curl_multi_close($mh); if ($err !== '') { mi_get($uid, $em, $err); $cut = true; } // القراءة العادية تعطي رسالة الخطأ المناسبة
    $o = array_values($o); usort($o, function ($a, $b) { return strcmp((string)($b['receivedDateTime'] ?? ''), (string)($a['receivedDateTime'] ?? '')); });
    if ($cut) { $lo = $open ? max($open) : ''; foreach ($qu as $x) if (!isset($open[$x[0]])) $lo = max($lo, $z($ed[$x[0]])); if ($lo !== '') $o = array_values(array_filter($o, function ($m) use ($lo) { return (string)($m['receivedDateTime'] ?? '') >= $lo; })); } // لا فجوة في وسط المدة: ما بعد أول نافذة ناقصة يُترك
    return [$o, $cut];
}
/** نصوص رسائل بعينها دفعة واحدة: [الرقم => ['contentType','content']]. ما يتعذّر يغيب */
function mf_bodies(int $uid, string $em, array $ids): array
{
    $root = uc_ms_root(uc_mail_get($uid, $em)); $o = [];
    foreach (array_chunk($ids, 20) as $c) { $rq = []; foreach ($c as $i => $id) $rq[] = ['id' => (string)$i, 'method' => 'GET', 'url' => $root . '/messages/' . rawurlencode($id) . '?$select=body'];
        try { $j = uc_ms_graph('POST', '/$batch', uc_ms_access($uid, $em), ['requests' => $rq]); } catch (Throwable $e) { continue; }
        foreach ((array)($j['responses'] ?? []) as $r) if ((int)($r['status'] ?? 0) === 200 && isset($r['body']['body'], $c[(int)$r['id']])) $o[$c[(int)$r['id']]] = (array)$r['body']['body']; }
    return $o;
}

function mf_ext(string $a, string $em): bool
{
    if (!filter_var($a, FILTER_VALIDATE_EMAIL) || strcasecmp($a, $em) === 0 || preg_match(MF_BOT, $a)) return false; $d = mb_strtolower(substr((string)strrchr($a, '@'), 1)); $m = mb_strtolower(substr((string)strrchr($em, '@'), 1));
    return $d !== $m || ms_free($d);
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
    foreach (array_chunk($em, 300) as $c) { $st = db()->prepare('SELECT id, name, company, email FROM crm_leads WHERE workspace_id = ? AND email IN (' . implode(',', array_fill(0, count($c), '?')) . ')' . ($mg ? '' : ' AND (owner_id = ?' . crm_free_sql('owner_id') . ')') . ' ORDER BY id'); $st->execute(array_merge([(int)ws('id')], $c, $mg ? [] : [(int)(current_user()['id'] ?? 0)]));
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

/** $quick: أحدث 14 يومًا دون قراءة نص أي رسالة، لتظهر النتائج الأولى في ثوانٍ قبل اكتمال السنة */
function mf_scan(int $uid, string $em, bool $quick = false): array
{
    if ($quick) { [$ms] = mf_read($uid, $em, 14); return ['part' => 1, 'foot' => t('هذه نتائج آخر 14 يومًا. نكمل الآن قراءة بقية السنة.')] + mf_calc($ms, true, $uid, $em, time(), false); }
    [$ms, $cut] = mf_read($uid, $em, 365); $r = mf_calc($ms, $cut, $uid, $em, time());
    save_setting('mi_fn_' . $uid . '_' . uc_mail_key($em), json_encode(['t' => time()] + $r['n'])); return $r; // أرقام فقط لملخص الصباح، بلا أسماء ولا نصوص
}
const MF_ACK = '/^\W*(شكر[اً]*|وصل(ت|نا|ني)?|تم (الاستلام|استلام)|سن(راجع|طلع|درس|رد|عود)|سوف (نراجع|نرد)|thanks?|thank you|received|noted|we( will|\'ll) (review|get back|check)|i( will|\'ll) (review|get back|check)|will (review|check|revert|get back))/iu';
/** رد قصير يفيد الاستلام فقط، لا قرارًا ولا سؤالًا */
function mf_ack(string $s): bool { $s = trim((string)preg_replace('/\s+/u', ' ', $s)); $s = (string)preg_split('/(From:|من:|-----|_____|On .{5,60} wrote:)/u', $s, 2)[0]; return $s !== '' && mb_strlen($s) <= 160 && (bool)preg_match(MF_ACK, $s) && !preg_match('/[?؟]|موافق|نعتمد|اعتمد|approved|accept|proceed|go ahead|\bPO\b|غالي|مرتفع|expensive|discount|خصم/iu', $s); }
function mf_dom(string $a): string { $d = mb_strtolower(substr((string)strrchr($a, '@'), 1)); return $d === '' || ms_free($d) ? mb_strtolower($a) : $d; }
function mf_med(array $l): float { sort($l); $n = count($l); return $n ? ($n % 2 ? (float)$l[intdiv($n, 2)] : ($l[$n / 2 - 1] + $l[$n / 2]) / 2) : 0.0; }
/** المعتاد في رد هذا العميل بالأيام: وسيط الزمن بين رسالتنا وأول رد بعدها. null إن قلّت الردود عن 3 */
function mf_pace(array $out, array $in): ?float
{
    $g = []; $i = 0; $n = count($in); foreach ($out as $k => $t) { while ($i < $n && $in[$i] <= $t) $i++; if ($i >= $n) break; if (isset($out[$k + 1]) && $in[$i] > $out[$k + 1]) continue; if ($in[$i] - $t < 45 * 86400) $g[] = ($in[$i] - $t) / 86400; }
    return count($g) < 3 ? null : mf_med($g);
}
function mf_calc(array $ms, bool $cut, int $uid, string $em, int $now, bool $bodies = true): array
{
    $ind = []; $ack = []; $real = []; $dl = []; $vol = []; $in = []; $out = []; $q = []; $P = []; $cin = []; $want = []; $of = []; $co = []; $due = []; $skip = array_flip(mf_skips($uid, $em));
    $sub = function (string $s): string { return trim((string)preg_replace('/^(\s*(re|fw|fwd|رد|إعادة توجيه)\s*:\s*)+/iu', '', $s)); }; $isAr = function (string $s): bool { return (bool)preg_match('/\p{Arabic}/u', $s); };
    foreach (array_reverse($ms) as $x) { // من الأقدم إلى الأحدث
        $dt = (string)($x['subject'] ?? '') . " \n" . (string)($x['bodyPreview'] ?? ''); if (preg_match(MF_DUE, $dt) && !preg_match(MF_DUE_NO, $dt) && !preg_match(MF_AUTO, $dt)) $due[] = $x;
        $f = mi_who((array)($x['from'] ?? [])); $a = mb_strtolower($f['e']); $ts = (int)strtotime((string)($x['receivedDateTime'] ?? '')); $s = (string)($x['subject'] ?? ''); $cv = (string)($x['conversationId'] ?? ''); if (!$ts || $a === '') continue;
        $dy = intdiv($now - $ts, 604800); if ($dy >= 0 && $dy < 12) { $mine = strcasecmp($a, $em) === 0; if ($mine || !preg_match(MF_BOT, $a)) $vol[$dy][$mine ? 1 : 0] = ($vol[$dy][$mine ? 1 : 0] ?? 0) + 1; }
        if (strcasecmp($a, $em) === 0) {
            $to = []; foreach ((array)($x['toRecipients'] ?? []) as $r) { $w = mi_who((array)$r); if (mf_ext($w['e'], $em)) $to[mb_strtolower($w['e'])] = $w; }
            if ($cv !== '') $co[$cv] = $ts; foreach ($to as $k => $w) { $out[$k][] = $ts; $P[$k]['n'] = $P[$k]['n'] ?? $w['n']; }
            if (!$to || $cv === '') continue; $txt = $s . ' ' . (string)($x['bodyPreview'] ?? '');
            if (isset($q[$cv])) { $q[$cv]['sent'][] = $ts; } elseif ($ts > $now - 90 * 86400 && preg_match(MF_QUOTE, $txt) && !preg_match(MF_BUY, $s)) $q[$cv] = ['id' => (string)$x['id'], 's' => $s, 'to' => $to, 't' => $ts, 'sent' => [], 'ar' => $isAr($txt)];
        } elseif (mf_ext($a, $em) && !preg_match(MF_AUTO, $s)) { $in[$a][] = $ts; $dk = mf_dom($a); $dl[$dk] = $ts; if (mf_ack((string)($x['bodyPreview'] ?? ''))) $ack[$a] = $ts; else { $real[$a] = $ts; $ind[$dk . '|' . mb_strtolower($sub($s))] = $ts; } $P[$a] = ['n' => $f['n'], 'id' => (string)$x['id'], 's' => $s, 'ar' => $isAr($s . ' ' . (string)($x['bodyPreview'] ?? ''))]; if ($cv !== '' && ($ack[$a] ?? 0) !== $ts) $cin[$cv] = $ts;
            if (!empty($x['hasAttachments']) && $ts > $now - 90 * 86400 && preg_match(MF_QUOTE, $s . ' ' . (string)($x['bodyPreview'] ?? '')) && !preg_match(MF_BULK, (string)($x['bodyPreview'] ?? ''))) $of[] = ['id' => (string)$x['id'], 'n' => $f['n'], 'e' => $a, 's' => $s, 't' => $ts];
            $tx = $s . " \n" . (string)($x['bodyPreview'] ?? ''); $me = false; foreach ((array)($x['toRecipients'] ?? []) as $r) if (strcasecmp(mi_who((array)$r)['e'], $em) === 0) $me = true;
            $ask = !preg_match(MF_WANT, $tx) && $me && !empty($out[$a]) && !mf_ack((string)($x['bodyPreview'] ?? '')) && preg_match('/[؟?](\s|$)/u', mb_substr((string)($x['bodyPreview'] ?? ''), 0, 240)); if ((preg_match(MF_WANT, $tx) || $ask) && !preg_match(MF_BULK, $tx) && (!$of || end($of)['id'] !== (string)$x['id'])) { $wk = $a . '|' . ($cv ?: $x['id']); if (!$ask || !isset($want[$wk])) $want[$wk] = ['t' => $ts, 'cv' => $cv, 'a' => $a, 'ask' => $ask] + $P[$a]; else $want[$wk]['t'] = $ts; } }
    }
    $Q = [];
    foreach ($q as $cv => $x) { // أي رد لاحق من أحد المستلمين، ولو في رسالة منفصلة، يُسقط العرض من القائمة
        $last = max([$x['t'], ...$x['sent']]); $ps = null; $ak = 0; foreach ($x['to'] as $a => $w) { $z = mf_pace($out[$a] ?? [], $in[$a] ?? []); if ($z !== null) $ps = max($ps ?? 0, $z); if (($ack[$a] ?? 0) > $x['t']) $ak = max($ak, $ack[$a]); }
        $wt = $ps === null ? 3 : max(2, min(10, (int)ceil(2 * $ps))); if ($now - max($last, $ak) < $wt * 86400 || ($cin[$cv] ?? 0) > $x['t']) continue; $sj = mb_strtolower($sub($x['s'])); foreach ($x['to'] as $a => $w) if (($real[$a] ?? 0) > $x['t'] || ($sj !== '' && ($ind[mf_dom((string)$a) . '|' . $sj] ?? 0) > $x['t'])) continue 2;
        if (!array_filter(array_keys($x['to']), function ($a) { return !ms_only_vendor((string)$a); })) continue; // كل المستلمين موردون: ليس عرضًا لعميل
        $k = substr(sha1('q|' . mb_strtolower($em) . '|' . $cv . '|' . $x['t']), 0, 24); if (isset($skip[$k])) continue; $w = reset($x['to']); $ss = $sub($x['s']) ?: t('(بلا عنوان)'); $d = intdiv($now - $x['t'], 86400);
        $Q[] = ['k' => $k, 'id' => $x['id'], 'n' => $w['n'], 'e' => $w['e'], 'more' => count($x['to']) - 1, 's' => $ss, 'ago' => mf_ago($d), 'x' => ($ak ? t('أفاد بالاستلام فقط') . ' · ' : '') . ($x['sent'] ? t('متابعات بلا رد: %s', (string)count($x['sent'])) : t('لم تتابعه بعد')) . ($ps !== null ? ' · ' . t('يرد عادة خلال %s', max(1, (int)round($ps)) === 1 ? t('يوم واحد') : t('%s أيام', (string)max(1, (int)round($ps)))) : ''), 'd' => $d, 'pre' => ['to' => implode(',', array_column($x['to'], 'e')), 'subject' => 'RE: ' . $ss, 'body' => mf_text('quote', count($x['to']) === 1 ? $w['n'] : '', $ss, $x['ar'])]];
    }
    $V = []; $dseen = []; uasort($in, function ($x, $y) { return end($y) <=> end($x); }); // شخص واحد لكل شركة: آخر من راسلنا منها
    foreach ($in as $a => $l) { // الموردون والموزعون ليسوا عملاء. مراسلة متبادلة ثم صمت أطول بكثير من المعتاد بينكم
        $n = count($l); if ($n < 3 || empty($out[$a]) || ms_only_vendor($a)) continue; $last = max(end($l), max($out[$a])); $d = intdiv($now - end($l), 86400); $gp = []; for ($i = 1; $i < $n; $i++) $gp[] = ($l[$i] - $l[$i - 1]) / 86400; $gap = max(1, (int)round(mf_med($gp))); if ($now - ($dl[mf_dom((string)$a)] ?? 0) < 45 * 86400 || isset($dseen[mf_dom((string)$a)])) continue;
        if ($now - $last < 45 * 86400 || $d < 3 * $gap) continue; $dseen[mf_dom((string)$a)] = 1; $k = substr(sha1('v|' . mb_strtolower($em) . '|' . $a . '|' . end($l)), 0, 24); if (isset($skip[$k])) continue; $p = $P[$a];
        $V[] = ['k' => $k, 'id' => $p['id'] ?? '', 'n' => $p['n'], 'e' => $a, 'more' => 0, 's' => $sub($p['s'] ?? '') ?: t('(بلا عنوان)'), 'ago' => mf_ago($d), 'x' => t('عدد رسائله: %s · المعتاد بين الرسائل بالأيام: %s', (string)$n, (string)$gap), 'd' => $d, 'w' => $n + 2 * count($out[$a]), 'pre' => ['to' => $a, 'subject' => !empty($p['ar']) ? 'للاطمئنان والمتابعة' : 'Checking in', 'body' => mf_text('gone', $p['n'], '', !empty($p['ar']))]];
    }
    $O = [];
    foreach (array_reverse($of) as $x) { // عروض وصلتنا بمرفق: الموردون المسجلون أولًا ثم الأحدث
        $a = mb_strtolower($x['e']); $k = substr(sha1('o|' . mb_strtolower($em) . '|' . $x['id']), 0, 24); if (isset($skip[$k])) continue; $d = intdiv($now - $x['t'], 86400); $vn = ms_vendor($a);
        $O[] = ['k' => $k, 'id' => $x['id'], 'n' => $x['n'], 'e' => $a, 'more' => 0, 's' => $sub($x['s']) ?: t('(بلا عنوان)'), 'ago' => $d ? ($d === 1 ? t('أمس') : mf_ago($d)) : t('اليوم'), 'x' => $vn ? t('مورد: %s', (string)$vn['name']) : t('ليس في قائمة الموردين'), 'd' => $d, 'v' => $vn ? 1 : 0, 'pre' => null];
    }
    $gc = []; $gk = function (array $x): string { return trim((string)preg_replace('/[^\p{L}]+/u', ' ', mb_strtolower($x['s']))); }; foreach ($O as $x) $gc[$gk($x)][$x['e']] = 1;
    foreach ($O as &$x) if (mb_strlen($gk($x)) > 5 && count($gc[$gk($x)]) > 1) { $x['g'] = substr(sha1($gk($x)), 0, 8); $x['x'] .= ' · ' . t('%s عروض للطلب نفسه', (string)count($gc[$gk($x)])); } unset($x);
    usort($O, function ($a, $b) { return [$b['v'], $a['d']] <=> [$a['v'], $b['d']]; });
    $M = [];
    foreach ($want as $x) { $a = $x['a']; // طلب شراء لم نرد عليه، لا في المحادثة ولا في رسالة منفصلة. من يراسل كثيرًا بلا أي رد منا مرسل جماعي غالبًا
        $d = intdiv($now - $x['t'], 86400); if ($d < 3 || ($x['ask'] && $d > 60) || (!empty($out[$a]) && max($out[$a]) >= $x['t']) || ($co[$x['cv']] ?? 0) >= $x['t'] || (empty($out[$a]) && count($in[$a]) > 5) || ms_only_vendor($a)) continue;
        $k = substr(sha1('m|' . mb_strtolower($em) . '|' . $a . '|' . $x['t']), 0, 24); if (isset($skip[$k])) continue; $ss = $sub($x['s']) ?: t('(بلا عنوان)');
        $M[] = ['k' => $k, 'id' => $x['id'], 'n' => $x['n'], 'e' => $a, 'more' => 0, 's' => $ss, 'ago' => mf_ago($d), 'x' => $x['ask'] ? t('سؤال لم يُجب عنه') : (empty($out[$a]) ? t('لم ترد عليه من قبل') : t('سبق التواصل بينكما')), 'd' => $d, 'pre' => ['to' => $a, 'subject' => 'RE: ' . $ss, 'body' => mf_text('miss', $x['n'], $ss, $x['ar'])]];
    }
    $D = []; $skd = 0; $done = []; $need = []; $bd = []; $sn = [];
    if ($bodies) { foreach (array_reverse($due) as $x) { $cv = (string)($x['conversationId'] ?? ''); if (count($need) >= 25 || ($cv !== '' && isset($sn[$cv]))) continue; $tx = (string)($x['subject'] ?? '') . " \n" . (string)($x['bodyPreview'] ?? ''); if (preg_match(MF_DONE, $tx) || mf_due_date($tx, (int)strtotime((string)($x['receivedDateTime'] ?? '')))) $sn[$cv] = 1; else $need[] = (string)$x['id']; } if ($need) $bd = mf_bodies($uid, $em, $need); }
    foreach (array_reverse($due) as $x) { // الأحدث أولًا: آخر رسالة عن العقد تحدد موعده
        $s = (string)($x['subject'] ?? ''); $txt = $s . " \n" . (string)($x['bodyPreview'] ?? ''); $cv = (string)($x['conversationId'] ?? ''); if ($cv !== '' && isset($done[$cv])) continue;
        if (preg_match(MF_DONE, $txt)) { $done[$cv] = 1; continue; } // جُدد بالفعل
        $mt = (int)strtotime((string)($x['receivedDateTime'] ?? '')); if (!($dd = mf_due_date($txt, $mt))) { if (!isset($bd[(string)$x['id']])) { $skd++; continue; } $j = ['body' => $bd[(string)$x['id']]]; $b = (string)($j['body']['content'] ?? ''); $b = ($j['body']['contentType'] ?? '') === 'html' ? vi_html_text($b) : $b; if (preg_match(MF_DUE_NO, mb_substr($b, 0, 3000)) || !($dd = mf_due_date($b, $mt))) continue; }
        $left = (int)floor(($dd[0] - gmmktime(0, 0, 0)) / 86400); if ($cv !== '') $done[$cv] = 1; if ($left < 0 || $left > 90) continue; $w = mi_who((array)($x['from'] ?? [])); $a = mb_strtolower($w['e']); if (strcasecmp($a, $em) === 0) { $w = mi_who((array)($x['toRecipients'][0] ?? [])); $a = mb_strtolower($w['e']); } if ($a === '') continue;
        $k = substr(sha1('d|' . mb_strtolower($em) . '|' . substr((string)strrchr($a, '@'), 1) . '|' . gmdate('Ymd', $dd[0]) . '|' . $sub($s)), 0, 24); if (isset($skip[$k]) || isset($D[$k])) continue; $ss = $sub($s) ?: t('(بلا عنوان)');
        $D[$k] = ['k' => $k, 'id' => (string)$x['id'], 'n' => $w['n'], 'e' => $w['e'], 'more' => 0, 's' => $ss, 'ago' => mf_left($left), 'x' => t('التاريخ في الرسالة: %s', gmdate('d/m/Y', $dd[0])) . ($dd[1] ? ' · ' . t('ترتيب اليوم والشهر غير مؤكد، راجع الرسالة') : ''), 'd' => $left, 'dt' => gmdate('Y-m-d', $dd[0]), 'hot' => $left <= 30, 'pre' => preg_match(MF_BOT, $a) ? null : ['to' => $a, 'subject' => 'RE: ' . $ss, 'body' => mf_text('due', '', $ss, $isAr($txt))]];
    }
    $D = array_values($D); usort($D, function ($a, $b) { return $a['d'] <=> $b['d']; });
    $L = mf_leads(array_merge(array_column($Q, 'e'), array_column($V, 'e'), array_column($M, 'e'), array_column($D, 'e'))); foreach ([&$Q, &$V, &$M, &$D] as &$l) foreach ($l as &$x) { $x['lead'] = $L[mb_strtolower($x['e'])] ?? null; unset($x); } unset($l);
    usort($Q, function ($a, $b) { return [$b['lead'] ? 1 : 0, $a['d']] <=> [$a['lead'] ? 1 : 0, $b['d']]; }); usort($V, function ($a, $b) { return [$b['lead'] ? 1 : 0, $b['w']] <=> [$a['lead'] ? 1 : 0, $a['w']]; });
    usort($M, function ($a, $b) { return [$b['lead'] ? 1 : 0, $a['d']] <=> [$a['lead'] ? 1 : 0, $b['d']]; });
    $au = []; // جمهور إعلاني: للبريد المشترك فقط، ومراسلة متبادلة فقط، بلا موردين
    if ($uid < 0 && module_enabled('ads') && can('ads.spend') && can('crm.manage')) foreach ($in as $a => $l) if (!empty($out[$a]) && !ms_only_vendor((string)$a)) $au[] = (string)$a;
    $old = $ms ? (string)end($ms)['receivedDateTime'] : ''; $f = t('راجعنا %s رسالة من آخر سنة. لم نحفظ شيئًا منها.', number_format(count($ms))); if ($cut) $f = t('راجعنا أحدث %s رسالة فقط، حتى %s. لم نحفظ شيئًا منها.', number_format(count($ms)), fmt_date($old, 'd/m/Y'));
    $vl = []; for ($i = 11; $i >= 0; $i--) $vl[] = [date('d/m', $now - ($i + 1) * 604800 + 86400), $vol[$i][0] ?? 0, $vol[$i][1] ?? 0];
    return ['vol' => $vl, 'aud' => array_slice($au, 0, 5000), 'quote' => array_slice($Q, 0, 100), 'gone' => array_slice($V, 0, 100), 'miss' => array_slice($M, 0, 100), 'due' => array_slice($D, 0, 100), 'offer' => array_slice($O, 0, 100), 'n' => ['offer' => count($O)] + ['quote' => count($Q), 'gone' => count($V), 'miss' => count($M), 'due' => count($D)], 'foot' => $f . ($skd ? ' ' . t('رسائل تجديد لم نقرأ نصها كاملًا: %s', (string)$skd) : '')];
}

/** أيام التوريد من نصه: «2-3 weeks» = 21. الحد الأعلى، لأن المقارنة على أسوأ موعد. null إن لم يُفهم */
function mf_lead_days(string $s): ?int
{
    if (!preg_match('/(\d{1,3})\s*(?:(?:-|to|–|إلى)\s*(\d{1,3})\s*)?[^\d]*?(day|week|month|يوم|أيام|ايام|أسبوع|أسابيع|اسابيع|شهر|أشهر)/iu', $s, $m)) return null; $n = max((int)$m[1], (int)($m[2] ?? 0));
    return $n * (preg_match('/week|سبوع|سابيع/iu', $m[3]) ? 7 : (preg_match('/month|شهر/iu', $m[3]) ? 30 : 1));
}

/** ملف مضغوط قد يتمدد إلى مئات الميجابايت ويستنزف ذاكرة الخادم، والمرفق يأتي من أي مرسل */
function mf_zip_ok(string $path): bool
{
    $z = new ZipArchive(); if ($z->open($path) !== true) return true; $n = 0; for ($i = 0; $i < $z->numFiles; $i++) { $n += (int)($z->statIndex($i)['size'] ?? 0); if ($n > 40 * 1048576) break; } $z->close(); return $n <= 40 * 1048576;
}

/** يقرأ مرفقات العروض المختارة بقواعد ثابتة بلا ذكاء اصطناعي، ويقارنها. الملفات مؤقتة وتُحذف فور قراءتها */
function mf_compare(int $uid, string $em, array $ids): array
{
    $ids = array_values(array_unique(array_filter($ids, function ($i) { return is_string($i) && preg_match('/^[A-Za-z0-9_=-]{10,400}$/', $i); }))); if (count($ids) < 2) throw new RuntimeException(t('حدّد عرضين على الأقل.')); if (count($ids) > 8) throw new RuntimeException(t('الحد الأقصى 8 عروض في المقارنة الواحدة.'));
    if (!ai_lock('mf_cmp', (int)(current_user()['id'] ?? 0))) throw new RuntimeException(t('هناك مقارنة جارية الآن. انتظر انتهاءها.'));
    $root = uc_ms_root(uc_mail_get($uid, $em)) . '/messages/'; $o = []; $t0 = microtime(true);
    foreach ($ids as $id) {
        $row = ['id' => $id, 'n' => '', 'e' => '', 'file' => '', 'total' => null, 'cur' => '', 'lead' => '', 'valid' => '', 'days' => null, 'why' => '']; if (microtime(true) - $t0 > 50) { $row['why'] = t('انتهى الوقت قبل قراءة هذا العرض. قارنه وحده مع عرض آخر.'); $o[] = $row; continue; }
        try {
        $x = mi_get($uid, $em, $root . rawurlencode($id) . '?$select=subject,from'); $w = mi_who((array)($x['from'] ?? [])); $row['n'] = $w['n']; $row['e'] = $w['e']; $best = null; $seen = false; $big = false;
        foreach (array_slice((array)(mi_get($uid, $em, $root . rawurlencode($id) . '/attachments?$select=id,name,size,isInline&$top=20')['value'] ?? []), 0, 20) as $f) {
            $nm = (string)($f['name'] ?? ''); $ext = strtolower(pathinfo($nm, PATHINFO_EXTENSION)); if (!empty($f['isInline']) || !in_array($ext, ['pdf', 'xlsx', 'docx', 'csv', 'txt'], true)) continue; $seen = true; if ((int)($f['size'] ?? 0) > 8 * 1048576) { $big = true; continue; } if (microtime(true) - $t0 > 50) break;
            $b = base64_decode((string)(mi_get($uid, $em, $root . rawurlencode($id) . '/attachments/' . rawurlencode((string)($f['id'] ?? '')))['contentBytes'] ?? ''), true); if ($b === false || $b === '') continue;
            $tmp = tempnam(sys_get_temp_dir(), 'mfq'); try { file_put_contents($tmp, $b); if (in_array($ext, ['xlsx', 'docx'], true) && !mf_zip_ok($tmp)) { $big = true; continue; } $tx = vendors_q_text($tmp, $nm); } finally { @unlink($tmp); } $g = vendors_q_guess($tx); $sc = ($g['total'] !== '' ? 4 : 0) + ($g['lead'] !== '' ? 1 : 0) + ($g['valid'] !== '' ? 1 : 0) + ($tx !== '' ? 0.5 : 0);
            if (!$best || $sc > $best[0]) $best = [$sc, $g, $nm]; if ($sc >= 6) break;
        }
        } catch (RuntimeException $e) { $row['why'] = $e->getMessage(); $o[] = $row; continue; } // رسالة حُذفت لا توقف مقارنة الباقي
        if ($best) { $row['file'] = $best[2]; $row['total'] = $best[1]['total'] !== '' ? (float)$best[1]['total'] : null; $row['cur'] = $best[1]['cur']; $row['lead'] = $best[1]['lead']; $row['valid'] = $best[1]['valid']; $row['days'] = mf_lead_days($best[1]['lead']); }
        if ($row['total'] === null) $row['why'] = $best && $best[0] < 0.5 ? t('تعذّرت قراءة نص الملف. قد يكون صورة ممسوحة أو تالفًا.') : ($best ? t('لم نجد الإجمالي في الملف.') : ($big ? t('الملف أكبر من الحد المسموح به للقراءة.') : ($seen ? t('تعذّر تنزيل الملف.') : t('لا يوجد مرفق بصيغة PDF أو Excel أو Word.'))));
        $o[] = $row;
    }
    $curs = array_values(array_unique(array_map(function ($x) { return $x['cur']; }, array_filter($o, function ($x) { return $x['total'] !== null; })))); $same = count($curs) === 1 && $curs[0] !== ''; // عملات مختلفة لا يُعلن فيها الأرخص
    usort($o, function ($a, $b) { return [$a['total'] === null ? 1 : 0, $a['cur'], $a['total']] <=> [$b['total'] === null ? 1 : 0, $b['cur'], $b['total']]; });
    $tt = array_filter(array_column($o, 'total'), 'is_float'); $dd = array_filter(array_column($o, 'days'), 'is_int');
    foreach ($o as &$x) { $x['low'] = $same && count($tt) > 1 && $x['total'] !== null && $x['total'] == min($tt); $x['fast'] = count($dd) > 1 && $x['days'] !== null && $x['days'] === min($dd); $x['amt'] = $x['total'] === null ? '' : trim(number_format($x['total'], 2) . ' ' . $x['cur']); } unset($x);
    return ['rows' => $o, 'mix' => count($tt) > 1 && !$same];
}
