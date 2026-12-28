<?php
/** متابعات البريد: عروض أسعار أُرسلت بلا رد، وعملاء توقفوا عن المراسلة. تُقرأ عند الطلب ولا يُحفظ منها شيء إلا بصمة ما تجاهله المستخدم */

const MF_MAX = 5000; // أقصى عدد رسائل في المراجعة الواحدة
const MF_QUOTE = '/عرض\s*(ال)?(سعر|أسعار|اسعار|مالي|فني)|عروض\s*(ال)?(أسعار|اسعار)|تسعير|فاتورة\s*(أولية|اولية|مبدئية)|\b(quotations?|quotes?|proposals?|pro-?forma|price\s*(offer|list)|estimate)\b/iu';
const MF_BUY = '/طلب\s*(عرض|عروض|تسعير)|\b(rfq|rfp|request\s+for\s+(a\s+)?(quotation|quote|proposal|pricing))\b/iu'; // نحن المشترون
const MF_AUTO = '/^\s*(automatic reply|auto(matic)?[ -]?reply|out of office|رد تلقائي|undeliverable|delivery status)/iu';
const MF_BOT = '/^(no-?_?reply|do-?not-?reply|donotreply|mailer-daemon|postmaster|notifications?|notify|alerts?|newsletters?|news|bounces?|updates?|automated|system)\b/i';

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
    if ($k === 'quote') return $ar ? 'مرحبًا' . ($n !== '' ? ' ' . $n : '') . "،\n\nأتابع معكم بخصوص «" . $sub . "». هل اطلعتم عليه؟ يسعدني الإجابة عن أي سؤال، أو تعديل ما يلزم ليناسبكم.\n\nفي انتظار ردكم." : 'Hello' . ($n !== '' ? ' ' . $n : '') . ",\n\nI'm following up on \"" . $sub . "\". Have you had a chance to review it? I'm happy to answer any questions or adjust it to suit you.\n\nLooking forward to your reply.";
    return $ar ? 'مرحبًا' . ($n !== '' ? ' ' . $n : '') . "،\n\nمضت مدة منذ آخر تواصل بيننا، وأود الاطمئنان عليكم. هل لديكم احتياج حالي يمكننا المساعدة فيه؟\n\nيسعدني ترتيب مكالمة قصيرة في الوقت المناسب لكم." : 'Hello' . ($n !== '' ? ' ' . $n : '') . ",\n\nIt's been a while since we last spoke, and I wanted to check in. Is there anything we can help you with at the moment?\n\nI'd be glad to arrange a short call at a time that suits you.";
}

function mf_scan(int $uid, string $em): array
{
    [$ms, $cut] = mf_read($uid, $em, 365); $now = time(); $in = []; $out = []; $q = []; $P = []; $cin = []; $skip = array_flip(mf_skips($uid, $em));
    $sub = function (string $s): string { return trim((string)preg_replace('/^(\s*(re|fw|fwd|رد|إعادة توجيه)\s*:\s*)+/iu', '', $s)); }; $isAr = function (string $s): bool { return (bool)preg_match('/\p{Arabic}/u', $s); };
    foreach (array_reverse($ms) as $x) { // من الأقدم إلى الأحدث
        $f = mi_who((array)($x['from'] ?? [])); $a = mb_strtolower($f['e']); $ts = (int)strtotime((string)($x['receivedDateTime'] ?? '')); $s = (string)($x['subject'] ?? ''); $cv = (string)($x['conversationId'] ?? ''); if (!$ts || $a === '') continue;
        if (strcasecmp($a, $em) === 0) {
            $to = []; foreach ((array)($x['toRecipients'] ?? []) as $r) { $w = mi_who((array)$r); if (mf_ext($w['e'], $em)) $to[mb_strtolower($w['e'])] = $w; }
            foreach ($to as $k => $w) { $out[$k][] = $ts; $P[$k]['n'] = $P[$k]['n'] ?? $w['n']; }
            if (!$to || $cv === '') continue; $txt = $s . ' ' . (string)($x['bodyPreview'] ?? '');
            if (isset($q[$cv])) { $q[$cv]['sent'][] = $ts; } elseif ($ts > $now - 90 * 86400 && preg_match(MF_QUOTE, $txt) && !preg_match(MF_BUY, $s)) $q[$cv] = ['id' => (string)$x['id'], 's' => $s, 'to' => $to, 't' => $ts, 'sent' => [], 'ar' => $isAr($txt)];
        } elseif (mf_ext($a, $em) && !preg_match(MF_AUTO, $s)) { $in[$a][] = $ts; $P[$a] = ['n' => $f['n'], 'id' => (string)$x['id'], 's' => $s, 'ar' => $isAr($s . ' ' . (string)($x['bodyPreview'] ?? ''))]; if ($cv !== '') $cin[$cv] = $ts; }
    }
    $Q = [];
    foreach ($q as $cv => $x) { // أي رد لاحق من أحد المستلمين، ولو في رسالة منفصلة، يُسقط العرض من القائمة
        $last = max([$x['t'], ...$x['sent']]); if ($now - $last < 3 * 86400 || ($cin[$cv] ?? 0) > $x['t']) continue; foreach ($x['to'] as $a => $w) if (isset($in[$a]) && max($in[$a]) > $x['t']) continue 2;
        if (!array_filter(array_keys($x['to']), function ($a) { return !ms_vendor((string)$a); })) continue; // كل المستلمين موردون: ليس عرضًا لعميل
        $k = substr(sha1('q|' . mb_strtolower($em) . '|' . $cv . '|' . $x['t']), 0, 24); if (isset($skip[$k])) continue; $w = reset($x['to']); $ss = $sub($x['s']) ?: t('(بلا عنوان)'); $d = intdiv($now - $x['t'], 86400);
        $Q[] = ['k' => $k, 'id' => $x['id'], 'n' => $w['n'], 'e' => $w['e'], 'more' => count($x['to']) - 1, 's' => $ss, 'ago' => mf_ago($d), 'x' => $x['sent'] ? t('متابعات بلا رد: %s', (string)count($x['sent'])) : t('لم تتابعه بعد'), 'd' => $d, 'pre' => ['to' => implode(',', array_column($x['to'], 'e')), 'subject' => 'RE: ' . $ss, 'body' => mf_text('quote', count($x['to']) === 1 ? $w['n'] : '', $ss, $x['ar'])]];
    }
    $V = [];
    foreach ($in as $a => $l) { // الموردون والموزعون ليسوا عملاء. مراسلة متبادلة ثم صمت أطول بكثير من المعتاد بينكم
        $n = count($l); if ($n < 3 || empty($out[$a]) || ms_vendor($a)) continue; $last = max(end($l), max($out[$a])); $d = intdiv($now - end($l), 86400); $gap = max(1, (int)round((end($l) - $l[0]) / 86400 / ($n - 1)));
        if ($now - $last < 45 * 86400 || $d < 3 * $gap) continue; $k = substr(sha1('v|' . mb_strtolower($em) . '|' . $a . '|' . end($l)), 0, 24); if (isset($skip[$k])) continue; $p = $P[$a];
        $V[] = ['k' => $k, 'id' => $p['id'] ?? '', 'n' => $p['n'], 'e' => $a, 'more' => 0, 's' => $sub($p['s'] ?? '') ?: t('(بلا عنوان)'), 'ago' => mf_ago($d), 'x' => t('عدد رسائله: %s · متوسط الأيام بينها: %s', (string)$n, (string)$gap), 'd' => $d, 'w' => $n + 2 * count($out[$a]), 'pre' => ['to' => $a, 'subject' => !empty($p['ar']) ? 'للاطمئنان والمتابعة' : 'Checking in', 'body' => mf_text('gone', $p['n'], '', !empty($p['ar']))]];
    }
    $L = mf_leads(array_merge(array_column($Q, 'e'), array_column($V, 'e'))); foreach ([&$Q, &$V] as &$l) foreach ($l as &$x) { $x['lead'] = $L[mb_strtolower($x['e'])] ?? null; unset($x); } unset($l);
    usort($Q, function ($a, $b) { return [$b['lead'] ? 1 : 0, $a['d']] <=> [$a['lead'] ? 1 : 0, $b['d']]; }); usort($V, function ($a, $b) { return [$b['lead'] ? 1 : 0, $b['w']] <=> [$a['lead'] ? 1 : 0, $a['w']]; });
    $old = $ms ? (string)end($ms)['receivedDateTime'] : ''; $f = t('راجعنا %s رسالة من آخر سنة. لم نحفظ شيئًا منها.', number_format(count($ms))); if ($cut) $f = t('راجعنا أحدث %s رسالة فقط، حتى %s. لم نحفظ شيئًا منها.', number_format(count($ms)), fmt_date($old, 'd/m/Y'));
    return ['quote' => array_slice($Q, 0, 100), 'gone' => array_slice($V, 0, 100), 'nq' => count($Q), 'nv' => count($V), 'foot' => $f];
}
