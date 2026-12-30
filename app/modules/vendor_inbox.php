<?php
/**
 * سحب ردود الموردين على طلبات التسعير من صندوق البريد الذي أُرسل منه الطلب.
 * - لا تُقرأ إلا الرسائل التي تحمل رمز الطلب في عنوانها أو تردّ على رسالة أرسلناها؛ غيرها لا يُفتح محتواه.
 * - القراءة فقط: لا تُعلَّم الرسائل كمقروءة ولا تُحذف ولا تُنقل.
 * - لا ذكاء اصطناعي، ولا يُسجَّل سعر من البريد تلقائيًّا: القراءة تُعرض على المستخدم ليعتمدها.
 */

/** v12: مصدر الرسالة والقراءة المعلّقة، ومفتاح فريد يمنع تكرار الرسالة نفسها */
function vendors_db11(): void
{
    vendors_db10(); if (setting('vendors_db_v12', '') === '1') return;
    try { db()->exec('ALTER TABLE vendor_rfq_quotes ADD COLUMN msg_id VARCHAR(190) NULL, ADD COLUMN part VARCHAR(40) NULL, ADD COLUMN from_addr VARCHAR(190) NULL, ADD COLUMN guess TEXT NULL, ADD UNIQUE KEY um (workspace_id, msg_id, part)'); } catch (Throwable $e) {}
    save_setting('vendors_db_v12', '1');
}
/** v13: رسائل حذف المستخدم عرضها، فلا يعيدها السحب التالي */
function vendors_db12(): void
{
    vendors_db11(); if (setting('vendors_db_v14', '') === '1') return;
    db()->exec('ALTER TABLE vendor_rfq_quotes MODIFY total DECIMAL(17,3) NULL'); // الدينار بثلاث خانات
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_rfq_mail_skip (workspace_id INT UNSIGNED NOT NULL, rfq_id INT UNSIGNED NOT NULL, msg_id VARCHAR(190) NOT NULL, part VARCHAR(40) NOT NULL, PRIMARY KEY (workspace_id, msg_id, part), INDEX r (workspace_id, rfq_id)) DEFAULT CHARSET=utf8mb4');
    save_setting('vendors_db_v14', '1');
}
/** رمز مرجعي لكل رسالة تسعير: يُضاف إلى العنوان فيعود مع ردّ المورد */
function vi_code(): string { return 'RQ-' . strtoupper(bin2hex(random_bytes(4))); }
function vi_codes_in(string $s): array { return preg_match_all('/RQ-[A-F0-9]{8}/i', $s, $m) ? array_map('strtoupper', $m[0]) : []; }
function vi_mid(string $s): string { return mb_strtolower(trim($s, " \t\r\n<>")); }

/** الطلبات المفتوحة (بانتظار الردود أو وصلت عروض، خلال 60 يومًا) التي لرسائلها رمز، مجمّعةً حسب صندوق الإرسال */
function vi_open(?int $wid = null): array
{
    vendors_db12();
    $q = db()->prepare("SELECT id, workspace_id, user_id, sender, results, created_at FROM vendor_rfqs WHERE status IN ('waiting', 'quoted') AND created_at > ?" . ($wid ? ' AND workspace_id = ?' : '') . ' ORDER BY id');
    $q->execute($wid ? [date('Y-m-d H:i:s', time() - 60 * 86400), $wid] : [date('Y-m-d H:i:s', time() - 60 * 86400)]); $boxes = [];
    foreach ($q->fetchAll() as $r) {
        $k0 = (int)$r['workspace_id'] . ':' . ($r['sender'] === 'personal' ? 'u' . (int)$r['user_id'] : 'co');
        foreach (json_decode((string)$r['results'], true) ?: [] as $c) {
            if (empty($c['ok']) || empty($c['ref'])) continue; $t = [(int)$r['id'], (int)$c['id']];
            $bx = (string)($c['box'] ?? ''); $k = $k0 . ($bx !== '' ? ':' . $bx : ''); // لكل صندوق شخصي أُرسل منه فحصه
            $boxes[$k] = $boxes[$k] ?? ['em' => $bx, 'wid' => (int)$r['workspace_id'], 'uid' => $r['sender'] === 'personal' ? (int)$r['user_id'] : ($bx !== '' ? uc_shared_id((int)$r['workspace_id']) : 0), 'since' => strtotime((string)$r['created_at']), 'codes' => [], 'mids' => []];
            $boxes[$k]['since'] = min($boxes[$k]['since'], strtotime((string)$r['created_at'])); $boxes[$k]['codes'][strtoupper((string)$c['ref'])] = $t;
            if (!empty($c['mid'])) $boxes[$k]['mids'][vi_mid((string)$c['mid'])] = $t;
        }
    }
    return $boxes;
}
/** أي طلب وشركة تخصّهما الرسالة؟ بالرمز في العنوان أولًا، ثم بمعرّف الرسالة التي يردّ عليها. null = ليست لنا */
function vi_match(array $box, string $subject, string $refs): ?array
{
    foreach (vi_codes_in($subject) as $c) if (isset($box['codes'][$c])) return $box['codes'][$c];
    if ($refs !== '' && $box['mids'] && preg_match_all('/<([^<>\s]+)>/', $refs, $m)) foreach ($m[1] as $x) if (isset($box['mids'][vi_mid($x)])) return $box['mids'][vi_mid($x)];
    return null;
}
/** رد آلي (خارج المكتب، إشعار تعذّر التسليم)؟ */
function vi_is_auto(string $from, string $subject, string $headers): bool
{
    if (preg_match('/^(mailer-daemon|postmaster|no-?reply|noreply|bounce)/i', $from)) return true;
    if (preg_match('/^\s*(automatic reply|auto[- ]?reply|autoreply|out of (the )?office|undeliverable|delivery (status|failure)|mail delivery|رد تلقائي|خارج المكتب)/iu', $subject)) return true;
    if (preg_match('/^Auto-Submitted:\s*(?!no\b)\S/mi', $headers) || preg_match('/^(X-Autoreply|X-Autorespond):/mi', $headers) || preg_match('/^Precedence:\s*(junk|auto_reply)/mi', $headers)) return true; // لا نعتمد Precedence: bulk/list ولا X-Auto-Response-Suppress: ترد على بريد عادي من أنظمة المبيعات
    return false;
}
/** نص الرد دون الرسالة المقتبسة أسفله */
function vi_body_clean(string $t): string
{
    $t = str_replace(["\r\n", "\r"], "\n", $t);
    if (preg_match('/^(>|On .{5,120} wrote:|-{2,}\s*Original Message\s*-{2,}|From:\s.{3,120}\n(Sent|Date):|في .{5,120} كتب)/mu', $t, $m, PREG_OFFSET_CAPTURE) && $m[0][1] > 0) $t = substr($t, 0, $m[0][1]);
    return mb_substr(trim(preg_replace("/\n{3,}/", "\n\n", $t)), 0, 20000);
}
function vi_html_text(string $h): string
{
    $h = preg_replace('#<(script|style|head)[^>]*>.*?</\1>#si', '', $h); $h = preg_replace('#<(br|/p|/div|/tr|/li|/h\d)[^>]*>#i', "\n", $h);
    return html_entity_decode(strip_tags((string)$h), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * حفظ رسالة مطابقة: مرفقاتها عروضًا لشركتها، أو نصها إن لم يكن فيها مرفق. تعيد عدد ما أُضيف (0 = سبق سحبها).
 * $msg: id, from, subject, text, atts[{name, data, part}]
 */
function vi_store(int $wid, int $rid, int $cid, array $msg): int
{
    $mid = mb_substr(vi_mid((string)($msg['id'] ?? '')) ?: sha1($rid . '|' . $cid . '|' . ($msg['from'] ?? '') . '|' . ($msg['subject'] ?? '') . '|' . ($msg['date'] ?? '')), 0, 190);
    $from = mb_substr(mb_strtolower(trim((string)($msg['from'] ?? ''))), 0, 190); $added = 0;
    $seen = db()->prepare('SELECT part FROM vendor_rfq_quotes WHERE workspace_id = ? AND msg_id = ?'); $seen->execute([$wid, $mid]); $seen = array_flip($seen->fetchAll(PDO::FETCH_COLUMN));
    $sk = db()->prepare('SELECT part FROM vendor_rfq_mail_skip WHERE workspace_id = ? AND msg_id = ?'); $sk->execute([$wid, $mid]); $seen += array_flip($sk->fetchAll(PDO::FETCH_COLUMN)); $real = 0; // ما حذفه المستخدم لا يعود
    $cnt = db()->prepare('SELECT COUNT(*) FROM vendor_rfq_quotes WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ? AND file_path IS NOT NULL'); $cnt->execute([$wid, $rid, $cid]); $have = (int)$cnt->fetchColumn();
    $prev = function () use ($wid, $rid, $cid) { $p = db()->prepare('SELECT total, cur, valid, `lead`, items FROM vendor_rfq_quotes WHERE workspace_id = ? AND rfq_id = ? AND vendor_id = ? ORDER BY id DESC LIMIT 1'); $p->execute([$wid, $rid, $cid]); return $p->fetch() ?: ['total' => null, 'cur' => null, 'valid' => null, 'lead' => null, 'items' => null]; };
    $ins = db()->prepare("INSERT IGNORE INTO vendor_rfq_quotes (workspace_id, rfq_id, vendor_id, file_name, file_path, txt, src, msg_id, part, from_addr, guess, total, cur, valid, `lead`, items) VALUES (?, ?, ?, ?, ?, ?, 'mail', ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $gj = function (string $txt) { $g = vendors_q_guess($txt); return $g['total'] !== '' || $g['lead'] !== '' || $g['valid'] !== '' ? json_encode($g, JSON_UNESCAPED_UNICODE) : null; };
    $dir = UPLOADS_DIR . '/rfq/' . $wid; $files = 0;
    foreach (array_slice((array)($msg['atts'] ?? []), 0, 8) as $a) {
        $name = mb_substr(trim(str_replace(["\r", "\n", '/', '\\', "\0"], '', (string)($a['name'] ?? ''))), 0, 200); $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION)); $data = (string)($a['data'] ?? ''); $part = mb_substr('a' . (string)($a['part'] ?? $files), 0, 40);
        if ($name === '' || !in_array($ext, ['pdf', 'xlsx', 'xls', 'csv', 'docx', 'doc', 'txt', 'png', 'jpg', 'jpeg', 'webp'], true) || $data === '' || strlen($data) > 10 * 1048576) continue;
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && strlen($data) < 40 * 1024) continue; // صور التواقيع والشعارات الصغيرة ليست عروضًا
        $files++; if (isset($seen[$part]) || $have >= 20) continue;
        if (!is_dir($dir)) @mkdir($dir, 0775, true); $rel = $wid . '/q_' . bin2hex(random_bytes(16)) . '.' . $ext; $abs = UPLOADS_DIR . '/rfq/' . $rel;
        if (@file_put_contents($abs, $data) === false) continue;
        $txt = vendors_q_text($abs, $name); $pv = $prev();
        $ins->execute([$wid, $rid, $cid, $name, $rel, $txt !== '' ? $txt : null, $mid, $part, $from, $gj($txt), $pv['total'], $pv['cur'], $pv['valid'], $pv['lead'], $pv['items']]);
        if ($ins->rowCount()) { $added++; $have++; $real++; } else @unlink($abs);
    }
    if (!$files && !isset($seen['body'])) { // رد بلا مرفق: نحفظ نص الرد نفسه
        $txt = vi_body_clean((string)($msg['text'] ?? '')); $pv = $prev();
        $ins->execute([$wid, $rid, $cid, null, null, $txt !== '' ? $txt : null, $mid, 'body', $from, $gj($txt), $pv['total'], $pv['cur'], $pv['valid'], $pv['lead'], $pv['items']]);
        if ($ins->rowCount()) { $added++; if (vendors_q_guess($txt)['total'] !== '') $real++; }
    }
    // رد بلا مرفق ولا إجمالي مقروء (شكر، استفسار) يُحفظ ويُعرض، لكنه لا يُعدّ عرض سعر ولا يغيّر حالة الطلب
    if ($real) vendors_q_sync($wid, $rid, $cid);
    if ($added) { if (function_exists('log_activity')) { try { log_activity('vendors.rfq_mail', '#' . $rid . ' · ' . $cid); } catch (Throwable $e) {} } }
    return $added;
}

/* ---------- IMAP ---------- */
/** خوادم البريد الوارد المحتملة لخادم الإرسال المربوط */
function vi_imap_hosts(string $smtp): array
{
    $h = mb_strtolower(trim($smtp)); if ($h === '' || filter_var($h, FILTER_VALIDATE_IP) || !preg_match('/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $h)) return [];
    if ($h === 'smtp.office365.com' || $h === 'smtp-mail.outlook.com') return ['outlook.office365.com'];
    // smtp.X ← imap.X فقط إن كان X نطاقًا كاملًا (فيه نقطة)؛ غير ذلك نستخدم الخادم نفسه كما كُتب، حتى لا تُرسل كلمة المرور إلى خادم خمّنّاه
    if (preg_match('/^smtps?\.([a-z0-9-]+(?:\.[a-z0-9-]+)+)$/', $h, $m)) return ['imap.' . $m[1]];
    return [$h];
}
function vi_imap_dec($s): string { $o = ''; foreach ((array)@imap_mime_header_decode((string)$s) as $p) { $cs = strtoupper((string)$p->charset); $t = (string)$p->text; if ($cs !== 'DEFAULT' && $cs !== 'UTF-8' && $cs !== '') { $c = @mb_convert_encoding($t, 'UTF-8', $cs); if ($c !== false) $t = $c; } $o .= $t; } return $o; }
function vi_imap_body($mb, int $uid, string $sec, int $enc): string
{
    $d = (string)@imap_fetchbody($mb, $uid, $sec, FT_UID | FT_PEEK);
    return $enc === 3 ? (string)base64_decode($d) : ($enc === 4 ? quoted_printable_decode($d) : $d);
}
/** يجمع من بنية الرسالة: النص، والمرفقات الحقيقية (لا الصور المضمّنة في التوقيع) */
function vi_imap_walk($mb, int $uid, $st, string $sec, array &$out): void
{
    if (!empty($st->parts)) { foreach ($st->parts as $i => $p) vi_imap_walk($mb, $uid, $p, ($sec === '' ? '' : $sec . '.') . ($i + 1), $out); return; }
    $sec = $sec === '' ? '1' : $sec; $pr = [];
    foreach (array_merge($st->ifparameters ? $st->parameters : [], $st->ifdparameters ? $st->dparameters : []) as $x) $pr[strtolower($x->attribute)] = $x->value;
    $name = vi_imap_dec($pr['filename'] ?? $pr['name'] ?? ($pr['filename*'] ?? ($pr['name*'] ?? '')));
    if (preg_match("/^([A-Za-z0-9_-]+)'[^']*'(.+)$/", $name, $nm)) { $name = rawurldecode($nm[2]); if (strtoupper($nm[1]) !== 'UTF-8') { $cv = @mb_convert_encoding($name, 'UTF-8', $nm[1]); if ($cv !== false) $name = $cv; } } /* اسم ملف بترميز RFC 2231 */
    $disp = $st->ifdisposition ? strtolower($st->disposition) : ''; $sub = $st->ifsubtype ? strtolower($st->subtype) : '';
    if ($name !== '' && $disp !== 'inline' && !($st->ifid && (int)$st->type === 5)) { // مرفق
        if (count($out['atts']) < 8 && (int)($st->bytes ?? 0) < 14 * 1048576) $out['atts'][] = ['name' => $name, 'part' => $sec, 'data' => vi_imap_body($mb, $uid, $sec, (int)$st->encoding)];
        return;
    }
    if ((int)$st->type !== 0 || $name !== '' || (int)($st->bytes ?? 0) > 2 * 1048576) return;
    $t = vi_imap_body($mb, $uid, $sec, (int)$st->encoding); $cs = strtoupper((string)($pr['charset'] ?? ''));
    if ($cs !== '' && $cs !== 'UTF-8' && $cs !== 'US-ASCII') { $c = @mb_convert_encoding($t, 'UTF-8', $cs); if ($c !== false) $t = $c; }
    if ($sub === 'plain' && $out['text'] === '') $out['text'] = $t; elseif ($sub === 'html' && $out['html'] === '') $out['html'] = $t;
}
/** يقرأ صندوق الوارد قراءةً فقط ويعيد الرسائل المطابقة لطلباتنا. $c: host(SMTP), user, pass */
function vi_imap_fetch(array $c, array $box): array
{
    if (!function_exists('imap_open')) throw new RuntimeException(t('قراءة البريد غير متاحة على هذا الخادم.'));
    $hosts = vi_imap_hosts((string)$c['host']); if (!$hosts || $c['user'] === '' || $c['pass'] === '') throw new RuntimeException(t('بيانات البريد المربوط لا تكفي لقراءة الوارد.'));
    foreach ([IMAP_OPENTIMEOUT, IMAP_READTIMEOUT, IMAP_WRITETIMEOUT] as $tt) @imap_timeout($tt, 15);
    $mb = false; foreach ($hosts as $h) { foreach (@gethostbynamel($h) ?: ['0.0.0.0'] as $ip) if (!safe_fetch_public_ip($ip)) throw new RuntimeException(t('عنوان خادم البريد غير مقبول. استخدم خادمًا عامًا.')); $mb = @imap_open('{' . $h . ':993/imap/ssl/readonly}INBOX', (string)$c['user'], (string)$c['pass'], OP_READONLY, 1); if ($mb) break; }
    $err = (string)(imap_last_error() ?: ''); @imap_errors(); @imap_alerts();
    if (!$mb) throw new RuntimeException(t('تعذّر فتح صندوق الوارد: %s', mb_substr(preg_replace('/\{[^}]*\}/', '', $err) ?: 'IMAP', 0, 140)));
    $out = [];
    try {
        $uids = @imap_search($mb, 'SINCE "' . date('d-M-Y', $box['since'] - 86400) . '"', SE_UID) ?: []; rsort($uids); $uids = array_slice($uids, 0, 600);
        foreach (array_chunk($uids, 100) as $ch) foreach ((array)@imap_fetch_overview($mb, implode(',', $ch), FT_UID) as $o) {
            $subj = vi_imap_dec($o->subject ?? ''); $hit = vi_match($box, $subj, ($o->in_reply_to ?? '') . ' ' . ($o->references ?? '')); if (!$hit) continue;
            $uid = (int)$o->uid; $hd = (string)@imap_fetchheader($mb, $uid, FT_UID); $from = preg_match('/<([^<>\s]+@[^<>\s]+)>/', (string)($o->from ?? ''), $m) ? $m[1] : trim((string)($o->from ?? ''));
            if (vi_is_auto($from, $subj, $hd)) continue;
            $st = @imap_fetchstructure($mb, $uid, FT_UID); if (!$st) continue; $acc = ['text' => '', 'html' => '', 'atts' => []]; vi_imap_walk($mb, $uid, $st, '', $acc);
            $out[] = ['hit' => $hit, 'id' => (string)($o->message_id ?? ''), 'from' => $from, 'subject' => $subj, 'date' => (string)($o->date ?? ''), 'text' => $acc['text'] !== '' ? $acc['text'] : vi_html_text($acc['html']), 'atts' => $acc['atts']];
            if (count($out) >= 40) break 2;
        }
    } finally { @imap_close($mb); @imap_errors(); @imap_alerts(); }
    return $out;
}

/* ---------- Microsoft 365 (Graph) ---------- */
function vi_ms_fetch(int $uid, array $box): array
{
    $m = vi_box_mail($uid, (string)($box['em'] ?? '')); if (!$m || stripos((string)($m['scope'] ?? ''), 'Mail.Read') === false) throw new RuntimeException(t('أعد ربط بريد Microsoft من «حسابي» للسماح بقراءة الردود.'));
    $tok = uc_ms_access($uid, (string)$m['email']); $out = []; $root = uc_ms_root($m); $path = $root . '/mailFolders/inbox/messages?$top=50&$orderby=receivedDateTime%20desc&$select=id,subject,from,internetMessageId,receivedDateTime,hasAttachments,body,internetMessageHeaders&$filter=' . rawurlencode('receivedDateTime ge ' . gmdate('Y-m-d\TH:i:s\Z', $box['since'] - 86400));
    for ($pg = 0; $pg < 6 && $path; $pg++) {
        $j = uc_ms_graph('GET', $path, $tok); $path = isset($j['@odata.nextLink']) ? (string)preg_replace('#^https://graph\.microsoft\.com/v1\.0#', '', (string)$j['@odata.nextLink']) : '';
        foreach ((array)($j['value'] ?? []) as $x) {
            $subj = (string)($x['subject'] ?? ''); $hd = ''; $refs = '';
            foreach ((array)($x['internetMessageHeaders'] ?? []) as $h) { $hd .= $h['name'] . ': ' . $h['value'] . "\n"; if (in_array(strtolower((string)$h['name']), ['in-reply-to', 'references'], true)) $refs .= ' ' . $h['value']; }
            $hit = vi_match($box, $subj, $refs); if (!$hit) continue; $from = (string)($x['from']['emailAddress']['address'] ?? '');
            if (vi_is_auto($from, $subj, $hd)) continue; $atts = [];
            if (!empty($x['hasAttachments'])) foreach ((array)(uc_ms_graph('GET', $root . '/messages/' . rawurlencode((string)$x['id']) . '/attachments?$top=20', $tok)['value'] ?? []) as $a) {
                if (($a['@odata.type'] ?? '') !== '#microsoft.graph.fileAttachment' || !empty($a['isInline']) || (int)($a['size'] ?? 0) > 14 * 1048576 || count($atts) >= 8) continue;
                $atts[] = ['name' => (string)($a['name'] ?? ''), 'part' => substr(sha1((string)($a['id'] ?? '')), 0, 20), 'data' => (string)base64_decode((string)($a['contentBytes'] ?? ''))];
            }
            $b = (string)($x['body']['content'] ?? '');
            $out[] = ['hit' => $hit, 'id' => (string)($x['internetMessageId'] ?? $x['id']), 'from' => $from, 'subject' => $subj, 'date' => (string)($x['receivedDateTime'] ?? ''), 'text' => strtolower((string)($x['body']['contentType'] ?? '')) === 'html' ? vi_html_text($b) : $b, 'atts' => $atts];
            if (count($out) >= 40) break 2;
        }
    }
    return $out;
}

/** الصندوق الشخصي الذي أُرسل منه الطلب. بلا بصمة = طلب قديم: الصندوق الرئيسي وقتها */
function vi_box_mail(int $uid, string $em): ?array
{
    if ($em !== '') return uc_mail_get($uid, $em);
    $z = (string)setting('uc_mail0_' . $uid, ''); return ($z !== '' ? uc_mail_get($uid, $z) : null) ?: uc_mail_get($uid);
}
/** هل يمكن قراءة ردود هذا الصندوق؟ يعيد [type, cfg|null, label, سبب التعذّر] */
function vi_box_how(int $wid, int $uid, string $em = ''): array
{
    if ($uid) { $m = vi_box_mail($uid, $em); if (!$m && $uid < 0) return ['', null, '', t('لم يعد البريد الذي أُرسل منه هذا الطلب مشتركًا في شركتك.')]; if (!$m) return ['', null, '', $em !== '' && uc_mail_get($uid) ? t('أُلغي ربط البريد الذي أُرسل منه هذا الطلب. أعد ربطه من «حسابي».') : t('لا يوجد بريد شخصي مربوط.')];
        if (($m['type'] ?? '') === 'ms') return ['ms', null, (string)$m['email'], stripos((string)($m['scope'] ?? ''), 'Mail.Read') === false ? t('أعد ربط بريد Microsoft من «حسابي» للسماح بقراءة الردود.') : ''];
        return ['imap', ['host' => (string)$m['host'], 'user' => (string)$m['user'], 'pass' => (string)$m['pass']], (string)($m['email'] ?? $m['user']), '']; }
    $w = function_exists('connector') ? connector('smtp', $wid) : null; $cr = $w['credentials'] ?? [];
    if (!$w || trim((string)($cr['host'] ?? '')) === '') return ['', null, '', t('لا يوجد بريد للشركة مربوط.')];
    return ['imap', ['host' => trim((string)$cr['host']), 'user' => (string)($cr['user'] ?? ''), 'pass' => (string)($cr['pass'] ?? '')], (string)(($cr['from'] ?? '') ?: ($cr['user'] ?? '')), ''];
}
/**
 * فحص صناديق البريد التي أُرسلت منها طلبات ما زالت مفتوحة. لا طلبات مفتوحة = لا اتصال بأي بريد.
 * $force: زر «افحص البريد الآن»؛ من دونه لا يُفحص الصندوق أكثر من مرة كل 25 دقيقة.
 */
function vi_tick(?int $wid = null, bool $force = false, ?int $onlyUid = null): array
{
    $sum = ['boxes' => 0, 'added' => 0, 'errors' => []];
    foreach (vi_open($wid) as $k => $box) {
        if ($onlyUid !== null && (int)$box['uid'] !== $onlyUid) continue; // زر الفحص يفتح صندوق مرسِل هذا الطلب وحده، لا بريد بقية الأعضاء
        $sk = 'rfq_inbox_' . str_replace(':', '_', $k); $last = json_decode((string)setting($sk, ''), true) ?: [];
        if ($force && !empty($last['ok']) && (int)($last['at'] ?? 0) > time() - 30) continue; // ضغطات متتالية
        if (!ai_lock('vi_' . (int)$box['uid'], (int)$box['wid'])) continue; // الصندوق يُفحص الآن من الجدولة أو من نافذة أخرى
        try {
        if (!$force && (int)($last['at'] ?? 0) > time() - 25 * 60) continue;
        if (!$force && !empty($last['err']) && (int)($last['at'] ?? 0) > time() - 86400) continue; // فشل الفتح (كلمة مرور مثلًا): لا نكرر المحاولة كل ساعة، بل مرة يوميًّا أو عند ضغط الزر
        $st = ['at' => time(), 'ok' => 0, 'n' => 0, 'err' => '', 'box' => ''];
        try {
            [$type, $cfg, $label, $why] = vi_box_how($box['wid'], $box['uid'], (string)($box['em'] ?? '')); $st['box'] = $label;
            if ($why !== '' || $type === '') throw new RuntimeException($why ?: t('لا يوجد بريد مربوط.'));
            $msgs = $type === 'ms' ? vi_ms_fetch($box['uid'], $box) : vi_imap_fetch($cfg, $box);
            $by = []; foreach ($msgs as $m) { try { $n1 = vi_store($box['wid'], $m['hit'][0], $m['hit'][1], $m); $st['n'] += $n1; if ($n1) $by[$m['hit'][0]] = ($by[$m['hit'][0]] ?? 0) + 1; } catch (Throwable $e) {} }
            if (!$force) foreach ($by as $rid => $n1) { try { // إشعار لمرسل الطلب بأن ردًّا وصل
                $rq = db()->prepare('SELECT user_id, title FROM vendor_rfqs WHERE id = ? AND workspace_id = ?'); $rq->execute([$rid, $box['wid']]); $rq = $rq->fetch();
                if ($rq && $rq['user_id']) notif_add((int)$box['wid'], (int)$rq['user_id'], null, 'rfq', ['وصل رد من مورد على طلب التسعير: %s', (string)$rq['title'] !== '' ? $rq['title'] : '#' . $rid]);
            } catch (Throwable $e) {} }
            $st['ok'] = 1; $sum['boxes']++; $sum['added'] += $st['n'];
        } catch (Throwable $e) { $st['err'] = mb_substr($e->getMessage(), 0, 200); $sum['errors'][] = $st['err']; }
        if (!$st['n'] && !empty($last['n_last'])) $st['n_last'] = $last['n_last']; elseif ($st['n']) $st['n_last'] = ['n' => $st['n'], 'at' => time()];
        save_setting($sk, json_encode($st, JSON_UNESCAPED_UNICODE));
        } finally { ai_unlock('vi_' . (int)$box['uid'], (int)$box['wid']); }
    }
    return $sum;
}
/** حالة آخر فحص لصندوق طلب معيّن، لعرضها في نافذة الطلب */
function vi_status(int $wid, int $uid, string $sender, string $em = ''): array
{
    $u = $sender === 'personal' ? $uid : ($em !== '' ? uc_shared_id($wid) : 0); [$type, , $label, $why] = vi_box_how($wid, $u, $u ? $em : '');
    $last = json_decode((string)setting('rfq_inbox_' . $wid . '_' . ($u ? ($u < 0 ? 'co' : 'u' . $u) . ($em !== '' ? '_' . $em : '') : 'co'), ''), true) ?: [];
    return ['can' => $type !== '' && $why === '', 'box' => $label, 'why' => $why, 'at' => (int)($last['at'] ?? 0), 'ok' => (int)($last['ok'] ?? 0), 'err' => (string)($last['err'] ?? '')];
}
