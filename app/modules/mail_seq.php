<?php
/**
 * سلسلة متابعة يكتبها العضو بنفسه عند إرسال رسالة، وتتوقف عند أول رد.
 * القاعدة: عند أي شك لا نرسل. الصف يُحجز قبل الإرسال، وما انقطع أثناء إرساله لا يُعاد أبدًا.
 */
const SQ_STEPS = 3; const SQ_DAY = 30; const SQ_OPEN = 100; const SQ_PROP = 'String {5b0f6d3e-8c1a-4a57-9f0e-2d6c7b1e4a90} Name FollowUp';

/** خطوات صالحة أو خطأ يمنع إرسال الرسالة كلها. [] = بلا متابعة */
function sq_parse(array $p, array $bx): array
{
    if (!is_string($p['seq'] ?? null) || $p['seq'] === '') return []; $l = json_decode($p['seq'], true); if (!is_array($l) || !$l || count($l) > SQ_STEPS) throw new RuntimeException(t('طلب غير صحيح.')); $o = [];
    if ($bx['sh']) throw new RuntimeException(t('المتابعة التلقائية متاحة لبريدك الشخصي فقط.')); if (!empty($p['re'])) throw new RuntimeException(t('المتابعة التلقائية للرسائل الجديدة فقط.'));
    if (count(mi_addrs(in_str($p, 'to', 4000))) !== 1 || trim(in_str($p, 'cc', 4000) . in_str($p, 'bcc', 4000)) !== '') throw new RuntimeException(t('المتابعة التلقائية لمستلم واحد في كل رسالة. فعّل «نسخة منفصلة لكل مستلم» أو أزل البقية.'));
    foreach (array_values($l) as $x) { $d = is_array($x) ? (int)($x['d'] ?? 0) : 0; $t = is_array($x) && is_string($x['t'] ?? null) ? mb_substr(trim(str_replace("\r", '', mb_scrub($x['t'], 'UTF-8'))), 0, 3000) : ''; if ($d < 2 || $d > 14) throw new RuntimeException(t('اختر من يومين إلى 14 يومًا بين كل متابعة وأخرى.')); if ($t === '') throw new RuntimeException(t('اكتب نص كل متابعة.')); if (preg_match('/\{\{.{0,40}\}\}/u', $t)) throw new RuntimeException(t('في نص المتابعة خانة لم تُملأ. املأها أو احذفها.')); $o[] = ['d' => $d, 't' => $t]; }
    return $o;
}
/** قبل الإرسال بحالة new، ولا يعمل حتى ينجح إرسال الرسالة */
function sq_add(int $wid, int $uid, string $em, string $to, string $sub, array $steps, int $since): array
{
    $q = db()->prepare("SELECT COUNT(*) FROM mail_seqs WHERE user_id = ? AND state IN ('active', 'sending')"); $q->execute([$uid]); if ((int)$q->fetchColumn() >= SQ_OPEN) throw new RuntimeException(t('وصلت إلى 100 متابعة تلقائية جارية. أوقف بعضها أولًا.'));
    $tok = bin2hex(random_bytes(16)); db()->prepare("INSERT INTO mail_seqs (workspace_id, user_id, box, tok, rcpt, body, step, n, state, since, due) VALUES (?, ?, ?, ?, ?, ?, 0, ?, 'new', ?, ?)")->execute([$wid, $uid, mb_strtolower($em), $tok, mb_strtolower($to), encrypt_secret((string)json_encode(['s' => mb_substr($sub, 0, 250), 'l' => $steps], JSON_UNESCAPED_UNICODE)), count($steps), $since, $since + $steps[0]['d'] * 86400]);
    return [(int)db()->lastInsertId(), $tok];
}
function sq_go(int $id, bool $ok): void { db()->prepare($ok ? "UPDATE mail_seqs SET state = 'active' WHERE id = ? AND state = 'new'" : "DELETE FROM mail_seqs WHERE id = ? AND state = 'new'")->execute([$id]); }
function sq_stop(int $uid, int $id): void
{
    $q = db()->prepare("UPDATE mail_seqs SET state = 'stopped' WHERE id = ? AND user_id = ? AND state = 'active'"); $q->execute([$id, $uid]); if ($q->rowCount()) return;
    $s = db()->prepare('SELECT state FROM mail_seqs WHERE id = ? AND user_id = ?'); $s->execute([$id, $uid]); $s = $s->fetchColumn(); if ($s === false) throw new RuntimeException(t('لم نجد هذه المتابعة.')); if ($s === 'sending') throw new RuntimeException(t('تُرسل هذه المتابعة الآن. حدّث القائمة بعد دقيقة.'));
}
function sq_label(string $s): string { return ['active' => t('بانتظار الرد'), 'sending' => t('تُرسل الآن'), 'done' => t('انتهت بلا رد'), 'replied' => t('توقفت: وصل رد'), 'manual' => t('توقفت: راسلته بنفسك'), 'stopped' => t('أوقفتها'), 'unsure' => t('توقفت: لم نتأكد من وصول آخر متابعة. راجع «المرسلة»'), 'failed' => t('توقفت: تعذّر الإرسال'), 'missing' => t('توقفت: لم نجد الرسالة الأصلية في «المرسلة»')][$s] ?? $s; }
function sq_row(array $r): array
{
    $b = (array)json_decode((string)decrypt_secret((string)$r['body']), true); $on = $r['state'] === 'active'; $l = (array)($b['l'] ?? []);
    return ['i' => (int)$r['id'], 'to' => (string)$r['rcpt'], 's' => (string)($b['s'] ?? ''), 'k' => (string)$r['state'], 'st' => sq_label((string)$r['state']), 'on' => $on, 'x' => (int)$r['step'], 'n' => (int)$r['n'], 'nx' => $on ? fmt_date(gmdate('Y-m-d\TH:i:s\Z', (int)$r['due']), 'd/m/Y h:i A') : '', 't' => $on ? (string)($l[(int)$r['step']]['t'] ?? '') : ''];
}
function sq_view(int $wid, int $uid, array $bx): array { $q = db()->prepare("SELECT * FROM mail_seqs WHERE workspace_id = ? AND user_id = ? AND box = ? AND state <> 'new' ORDER BY state IN ('active', 'sending') DESC, IF(state = 'active', due, 0), id DESC LIMIT 100"); $q->execute([$wid, $uid, mb_strtolower($bx['em'])]); return ['items' => $bx['sh'] ? [] : array_map('sq_row', $q->fetchAll())]; }
/** متابعة جارية مع طرف الرسالة المفتوحة */
function sq_with(int $uid, string $em, array $who): array { $who = array_slice(array_values(array_unique(array_filter(array_map('mb_strtolower', $who)))), 0, 10); if ($uid <= 0 || !$who) return []; $q = db()->prepare("SELECT * FROM mail_seqs WHERE user_id = ? AND workspace_id = ? AND box = ? AND state = 'active' AND rcpt IN (" . implode(',', array_fill(0, count($who), '?')) . ') ORDER BY due LIMIT 5'); $q->execute(array_merge([$uid, (int)ws('id'), mb_strtolower($em)], $who)); return array_map('sq_row', $q->fetchAll()); }

/* ---------- Microsoft ---------- */
/** الرسالة الأصلية من علامتها، أو null إن لم تُرسل بعد أو حُذفت */
function sq_find(array $r): ?array
{
    $root = uc_ms_root(uc_mail_get((int)$r['user_id'], (string)$r['box'])); $l = (array)(mi_get((int)$r['user_id'], (string)$r['box'], $root . '/mailFolders/sentitems/messages?$top=2&$select=id,conversationId,internetMessageId,sentDateTime&$filter=' . rawurlencode("singleValueExtendedProperties/Any(ep: ep/id eq '" . SQ_PROP . "' and ep/value eq '" . $r['tok'] . "')"))['value'] ?? []);
    return count($l) === 1 && !empty($l[0]['conversationId']) ? $l[0] : null;
}
/** '' = لا رد، replied أو manual. رد آلي أو إشعار بعدم الوصول يوقف السلسلة أيضًا */
function sq_reply(array $r, array $m): string
{
    $u = (int)$r['user_id']; $em = (string)$r['box']; $root = uc_ms_root(uc_mail_get($u, $em)); $q = function (string $s): string { return str_replace("'", "''", $s); }; $mine = 0;
    $a = mi_get($u, $em, $root . '/messages?$top=1&$select=id&$filter=' . rawurlencode('receivedDateTime ge ' . gmdate('Y-m-d\TH:i:s\Z', (int)$r['since'] - 60) . " and from/emailAddress/address eq '" . $q((string)$r['rcpt']) . "'")); if (!isset($a['value'])) throw new RuntimeException('no list'); if ($a['value']) return 'replied';
    $c = mi_get($u, $em, $root . '/messages?$top=100&$select=from,isDraft&$filter=' . rawurlencode("conversationId eq '" . $q((string)$m['conversationId']) . "'")); if (!isset($c['value'])) throw new RuntimeException('no list');
    foreach ($c['value'] as $x) { if (!empty($x['isDraft'])) continue; if (strcasecmp((string)($x['from']['emailAddress']['address'] ?? ''), $em) !== 0) return 'replied'; $mine++; }
    return $mine > 1 + (int)$r['step'] ? 'manual' : '';
}
function sq_send(array $r, array $m, string $sub, string $text): void
{
    $u = (int)$r['user_id']; $em = (string)$r['box']; $box = uc_mail_get($u, $em); $pr = []; if (preg_match('/^<[^<>\s]{3,400}>$/', (string)($m['internetMessageId'] ?? ''))) $pr = [['id' => 'String 0x1042', 'value' => $m['internetMessageId']], ['id' => 'String 0x1039', 'value' => $m['internetMessageId']]]; // تبقى في المحادثة نفسها عند المستلم
    $msg = ['subject' => mb_substr(preg_match('/^\s*(re|رد)\s*:/iu', $sub) ? $sub : 'RE: ' . $sub, 0, 250), 'body' => ['contentType' => 'HTML', 'content' => '<div dir="auto" style="font-family:Arial,Tahoma,sans-serif;font-size:14px;line-height:1.7">' . nl2br(e($text), false) . '</div>'], 'toRecipients' => [['emailAddress' => ['address' => (string)$r['rcpt']]]]] + ($pr ? ['singleValueExtendedProperties' => $pr] : []) + uc_ms_from($box);
    uc_ms_graph('POST', uc_ms_root($box) . '/sendMail', uc_ms_access($u, $em), ['message' => $msg, 'saveToSentItems' => true]);
}

/** $io لاختبار القواعد دون Microsoft */
function sq_tick(array $io = []): string
{
    if (setting('mail_seq_off', '0') === '1') return ''; $t0 = time(); $now = (int)($io['now'] ?? $t0); $find = $io['find'] ?? 'sq_find'; $reply = $io['reply'] ?? 'sq_reply'; $send = $io['send'] ?? 'sq_send'; $box = $io['box'] ?? function (array $r): bool { foreach (mi_all((int)$r['user_id'], (int)$r['workspace_id']) as $b) if (!$b['sh'] && strcasecmp($b['em'], (string)$r['box']) === 0) return true; return false; };
    $D = db(); $out = ['sent' => 0, 'stop' => 0];
    $end = function (array $r, string $from, string $st, bool $tell = true) use ($D, &$out): bool { $u = $D->prepare('UPDATE mail_seqs SET state = ? WHERE id = ? AND state = ?'); $u->execute([$st, (int)$r['id'], $from]); if (!$u->rowCount()) return false; $out['stop']++; if ($tell) notif_add((int)$r['workspace_id'], (int)$r['user_id'], null, 'mail', $st === 'done' ? ['اكتملت المتابعات التلقائية مع %s دون رد.', (string)$r['rcpt']] : ($st === 'replied' ? ['وصل رد من %s، فتوقفت المتابعة التلقائية.', (string)$r['rcpt']] : ['توقفت المتابعة التلقائية مع %s. السبب في «متابعات تلقائية» داخل البريد.', (string)$r['rcpt']])); return true; };
    $later = function (array $r) use ($D, $now, $end) { if ((int)$r['tries'] >= 47) { $end($r, 'active', 'failed'); return; } $D->prepare("UPDATE mail_seqs SET due = ?, tries = tries + 1 WHERE id = ? AND state = 'active'")->execute([$now + 3600, (int)$r['id']]); };
    $D->exec("DELETE FROM mail_seqs WHERE (state = 'new' AND since < " . ($now - 40 * 86400) . ") OR (state NOT IN ('new', 'active', 'sending') AND due < " . ($now - 90 * 86400) . ')');
    foreach ($D->query("SELECT * FROM mail_seqs WHERE state = 'sending' AND claimed < " . ($now - 900) . ' LIMIT 100')->fetchAll() as $r) $end($r, 'sending', 'unsure'); // انقطع أثناء الإرسال: لا نعيده
    foreach ($D->query("SELECT * FROM mail_seqs WHERE state = 'active' AND due <= $now ORDER BY due, id LIMIT 200")->fetchAll() as $r) {
        if (time() - $t0 > 40) break; $id = (int)$r['id']; $uid = (int)$r['user_id']; $wid = (int)$r['workspace_id'];
        try {
            $q = $D->prepare("SELECT 1 FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $q->execute([$wid, $uid]); if (!$q->fetchColumn()) { $end($r, 'active', 'stopped', false); continue; } if (!$box($r)) { $end($r, 'active', 'failed'); continue; }
            $q = $D->prepare('SELECT 1 FROM crm_leads WHERE workspace_id = ? AND email = ? AND unsub = 1 LIMIT 1'); $q->execute([$wid, $r['rcpt']]); if ($q->fetchColumn()) { $end($r, 'active', 'stopped'); continue; } // ألغى استلام الرسائل
            $q = $D->prepare('SELECT COUNT(*) FROM mail_seqs WHERE user_id = ? AND last > ?'); $q->execute([$uid, $now - 86400]); if ((int)$q->fetchColumn() >= SQ_DAY) continue; // حد اليوم: تنتظر
            $b = json_decode((string)decrypt_secret((string)$r['body']), true); $s = $b['l'][(int)$r['step']] ?? null; if (!is_array($s) || trim((string)$s['t']) === '') { $end($r, 'active', 'failed'); continue; }
            $m = $find($r); if (!$m) { if ($now - (int)$r['since'] > 3 * 86400 + $s['d'] * 86400) $end($r, 'active', 'missing'); else $later($r); continue; }
            if (($w = $reply($r, $m)) !== '') { $end($r, 'active', $w); continue; }
        } catch (Throwable $e) { error_log('mail_seq check: ' . get_class($e)); $later($r); continue; } // لم نتأكد من عدم وجود رد: لا نرسل
        $c = $D->prepare("UPDATE mail_seqs SET state = 'sending', claimed = ? WHERE id = ? AND state = 'active' AND step = ? AND due = ?"); $c->execute([$now, $id, (int)$r['step'], (int)$r['due']]); if (!$c->rowCount()) continue; // تشغيل آخر سبقنا، أو أوقفها العضو
        try { $send($r, $m, (string)($b['s'] ?? ''), (string)$s['t']); }
        catch (Throwable $e) { $k = preg_match('/^Microsoft (\d+)/', $e->getMessage(), $x) ? (int)$x[1] : 0; error_log('mail_seq send: ' . $k); $end($r, 'sending', $k >= 400 && $k < 500 ? 'failed' : 'unsure'); continue; }
        $n = (int)$r['step'] + 1; $nx = $b['l'][$n]['d'] ?? 0; $D->prepare("UPDATE mail_seqs SET state = ?, step = ?, last = ?, tries = 0, due = ? WHERE id = ? AND state = 'sending'")->execute([$n >= (int)$r['n'] ? 'done' : 'active', $n, $now, $now + $nx * 86400, $id]); $out['sent']++;
        try { notif_add($wid, $uid, null, 'mail', $n >= (int)$r['n'] ? ['أُرسلت المتابعة الأخيرة إلى %s.', (string)$r['rcpt']] : ['أُرسلت متابعة تلقائية إلى %s.', (string)$r['rcpt']]); } catch (Throwable $e) {}
    }
    return $out['sent'] || $out['stop'] ? "mail_seq sent={$out['sent']} stopped={$out['stop']}" : '';
}
