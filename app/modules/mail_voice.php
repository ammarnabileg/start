<?php
/** ملخص البريد الصباحي بالصوت على واتساب صاحب البريد. متوقف حتى يفعّله بنفسه، ولا يُحفظ نص الملخص */

const MV_MAX = 3; // ثلاث مرات بلا رد، ثم يتوقف الملخص

function mv_key(int $wid, int $uid): string { return 'mail_voice_' . $wid . '_' . $uid; }
function mv_get(int $wid, int $uid): array
{
    $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute([mv_key($wid, $uid)]); return json_decode((string)$q->fetchColumn(), true) ?: [];
}
function mv_put(int $wid, int $uid, array $c): void { save_setting(mv_key($wid, $uid), json_encode($c, JSON_UNESCAPED_UNICODE)); }

/** رقم العضو الشخصي الرئيسي في «حسابي». أرقام التكاملات للشركة ولا يصل إليها بريد أحد */
function mv_phone(int $uid): string { return $uid > 0 ? (string)preg_replace('/\D+/', '', (string)(uc_wa_mine($uid)[0]['number'] ?? '')) : ''; }

function mv_save(int $wid, int $uid, array $p): array
{
    ai_lock('mail_voice', $uid, 10);
    try {
        $c = mv_get($wid, $uid);
        if (($p['on'] ?? '') !== '1') { if ($c) { mv_put($wid, $uid, ['on' => 0, 'box' => $c['box'] ?? '', 'hour' => $c['hour'] ?? 8]); log_activity('mail.voice', 'off'); } return mv_state($wid, $uid); }
        if (!wa_agent_ready() || mv_phone($uid) === '') throw new RuntimeException(t('اربط واتساب الشخصي في «حسابي» أولًا.')); if (($p['consent'] ?? '') !== '1') throw new RuntimeException(t('وافق على قراءة بريدك كل صباح لتشغيل الملخص.'));
        $k = is_string($p['mbox'] ?? null) ? $p['mbox'] : ''; $h = (int)($p['hour'] ?? 0); if ($h < 5 || $h > 11) throw new RuntimeException(t('اختر موعدًا بين 5 و11 صباحًا.')); if (!in_array($k, array_column(mi_all($uid, $wid), 'k'), true)) throw new RuntimeException(t('لم يعد هذا البريد متاحًا لك. حدّث الصفحة.'));
        $on = !empty($c['on']); mv_put($wid, $uid, ['on' => 1, 'box' => $k, 'hour' => $h, 'day' => $on ? (string)($c['day'] ?? '') : '', 'sent' => $on ? (int)($c['sent'] ?? 0) : 0, 'miss' => $on ? (int)($c['miss'] ?? 0) : 0]); if (!$on) log_activity('mail.voice', 'on');
        return mv_state($wid, $uid);
    } finally { ai_unlock('mail_voice', $uid); }
}
/** هل كتب صاحب الرقم أي رسالة بعد آخر ملخص؟ */
function mv_replied(string $ph, int $sent): bool { $q = db()->prepare("SELECT 1 FROM wa_agent_msgs WHERE phone = ? AND role = 'user' AND created_at >= FROM_UNIXTIME(?) LIMIT 1"); $q->execute([$ph, $sent]); return (bool)$q->fetchColumn(); }
/** قبل احتساب مرة بلا رد: هل كان استقبال واتساب يعمل؟ true = ردّ، false = لم يرد، null = لا نعرف فلا تُحسب عليه */
function mv_heard(string $ph, int $sent): ?bool
{
    if (mv_replied($ph, $sent)) return true;
    try {
        $s = wa_agent_api('GET', '/instance/connectionState/{instance}'); if ((string)($s['instance']['state'] ?? $s['state'] ?? '') !== 'open') return null;
        $w = wa_agent_api('GET', '/webhook/find/{instance}'); $w = isset($w['webhook']) && is_array($w['webhook']) ? $w['webhook'] : $w; parse_str((string)parse_url((string)($w['url'] ?? ''), PHP_URL_QUERY), $q); $k = wa_agent_cfg()['secret']; if (empty($w['enabled']) || ($q['p'] ?? '') !== 'wa_agent_hook' || $k === '' || !hash_equals($k, (string)($q['k'] ?? ''))) return null; // الصفحة والمفتاح يكفيان: شكل بداية الرابط قد يتغير
    } catch (Throwable $e) { return null; }
    // قد يكون الرد وصل إلى خادم واتساب ولم يصل إلينا
    try {
        $r = wa_agent_api('POST', '/chat/findMessages/{instance}', ['where' => ['key' => ['remoteJid' => $ph . '@s.whatsapp.net', 'fromMe' => false]], 'limit' => 20, 'offset' => 20]);
        foreach ((array)($r['messages']['records'] ?? $r) as $m) if (is_array($m) && empty($m['key']['fromMe']) && strpos((string)($m['key']['remoteJid'] ?? ''), $ph . '@') === 0 && (int)($m['messageTimestamp'] ?? 0) >= $sent) return true;
    } catch (Throwable $e) {}
    return false;
}
function mv_state(int $wid, int $uid): array
{
    $c = mv_get($wid, $uid); $l = wa_agent_ready() ? mv_phone($uid) : ''; $h = (int)($c['hour'] ?? 8);
    return ['ready' => wa_agent_ready(), 'ph' => $l !== '' ? '+' . substr($l, 0, 4) . '…' . substr($l, -4) : '', 'on' => !empty($c['on']), 'hour' => $h, 'box' => (string)($c['box'] ?? ''), 'left' => MV_MAX - ($l !== '' && !empty($c['sent']) && mv_replied($l, (int)$c['sent']) ? 0 : (int)($c['miss'] ?? 0)), 'note' => (string)($c['note'] ?? '')];
}

/** نص الملخص: أهم 5 رسائل في آخر 24 ساعة بقواعد ثابتة بلا ذكاء اصطناعي. ['n' العدد، 'text'] */
function mv_build(int $wid, int $uid, array $bx, string $name): array
{
    $f = gmdate('Y-m-d\TH:i:s\Z', time() - 86400); $j = mi_get($bx['id'], $bx['em'], uc_ms_root(uc_mail_get($bx['id'], $bx['em'])) . '/mailFolders/inbox/messages?$top=200&$orderby=receivedDateTime%20desc&$select=id,subject,from,receivedDateTime,bodyPreview,conversationId,isRead,importance&$filter=' . rawurlencode("receivedDateTime ge $f"));
    $R = []; $n = 0; $em = [];
    foreach ((array)($j['value'] ?? []) as $x) { $w = mi_who((array)($x['from'] ?? [])); $a = mb_strtolower($w['e']); if (strcasecmp($a, $bx['em']) === 0) continue; $n++; $s = (string)($x['subject'] ?? ''); $t = $s . " \n" . (string)($x['bodyPreview'] ?? ''); if ($a === '' || preg_match(MF_BOT, $a) || preg_match(MF_AUTO, $s) || preg_match(MF_BULK, $t)) continue; $R[] = ['x' => $x, 'w' => $w, 'a' => $a, 's' => $s, 't' => $t]; $em[$a] = 1; }
    $cl = []; if ($em && ms_crm()) foreach (array_chunk(array_keys($em), 300) as $c) { $q = db()->prepare('SELECT email FROM crm_leads WHERE workspace_id = ? AND email IN (' . implode(',', array_fill(0, count($c), '?')) . ') AND (owner_id IS NULL OR owner_id = 0 OR owner_id = ?)'); $q->execute(array_merge([$wid], $c, [$uid])); foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $e) $cl[mb_strtolower((string)$e)] = 1; }
    $by = [];
    foreach ($R as $r) {
        $x = $r['x']; $vn = ms_vendor($r['a']); $c = isset($cl[$r['a']]) && !$vn; $p = ($c ? 5 : 0) + ($vn ? 2 : 0) + (($x['importance'] ?? '') === 'high' ? 2 : 0) + (empty($x['isRead']) ? 1 : 0); $why = '';
        if (preg_match(MF_WANT, $r['t'])) { $p += 4; $why = 'يطلب سعرًا أو خدمة'; } elseif (preg_match(MF_QUOTE, $r['t'])) { $p += 3; $why = 'بخصوص عرض سعر'; } elseif (preg_match(MF_DUE, $r['t']) && !preg_match(MF_DUE_NO, $r['t'])) { $p += 3; $why = 'بخصوص تجديد أو انتهاء'; }
        $k = (string)($x['conversationId'] ?? '') ?: (string)$x['id']; if (isset($by[$k]) && $by[$k]['p'] >= $p) continue; $by[$k] = ['p' => $p, 't' => (string)$x['receivedDateTime'], 'n' => $r['w']['n'], 'r' => $c ? 'عميل' : ($vn ? 'مورد' : ''), 's' => $r['s'], 'why' => $why];
    }
    usort($by, function ($a, $b) { return [$b['p'], $b['t']] <=> [$a['p'], $a['t']]; });
    $cl1 = function (string $s, int $m): string { $s = trim((string)preg_replace(['~https?://\S+|[*_\~`#>•\[\]]+~u', '/^(\s*(re|fw|fwd|رد|إعادة توجيه)\s*:\s*)+/iu', '/\s+/u'], [' ', '', ' '], $s)); return mb_strlen($s) > $m ? mb_substr($s, 0, $m) . '…' : $s; };
    $o = 'صباح الخير' . ($name !== '' ? ' ' . $cl1($name, 40) : '') . '. عدد الرسائل الجديدة منذ أمس: ' . $n . (!empty($j['@odata.nextLink']) ? ' أو أكثر' : '') . '.'; $i = 0;
    if (!$by && $n) $o .= "\nلا توجد بينها رسالة تحتاج انتباهك، فهي نشرات أو إشعارات آلية.";
    foreach (array_slice($by, 0, 5) as $b) $o .= "\n" . (++$i) . '. من ' . ($cl1(strstr($b['n'] . '@', '@', true), 40) ?: 'مرسل بلا اسم') . ($b['r'] !== '' ? '، ' . $b['r'] : '') . ': ' . ($cl1($b['s'], 90) ?: 'رسالة بلا عنوان') . ($b['why'] !== '' ? '، ' . $b['why'] : '') . '.';
    return ['n' => $n, 'text' => $o];
}

/** التنبيه بالعربية والإنجليزية في كل الأحوال. */
function mv_notice(int $left): string
{
    return "يجب الرد على هذه الرسالة لتستمر الخدمة، ويكفي أن تكتب: تم. المرات المتبقية قبل إيقاف الملخص: $left من " . MV_MAX . ".\n\nPlease reply to this message to keep the service running. Just write: done. Chances left before the summary stops: $left of " . MV_MAX . '.';
}
function mv_bye(): string
{
    return "أوقفنا ملخص البريد الصباحي، لأننا لم نتلقَّ ردًا على " . MV_MAX . " رسائل. بريدك ورقمك ما زالا مربوطين كما هما. يمكنك تشغيل الملخص من جديد من المنصة في أي وقت.\n\nWe stopped your morning email summary because " . MV_MAX . " messages went unanswered. Your mailbox and number are still connected. You can turn the summary on again from the platform at any time.";
}

/** «تم» ردًا على الملخص: لا تحتاج إلى المساعد الذكي. true = عولجت */
function mv_ack(string $phone, string $norm): bool
{
    if (!in_array(preg_replace('/^[\s\p{P}]+|[\s\p{P}]+$/u', '', $norm), ['تم', 'done', 'ok', 'اوك', 'تمام'], true)) return false;
    foreach (db()->query("SELECT name FROM settings WHERE name LIKE 'mail\\_voice\\_%' AND value LIKE '{\"on\":1%'")->fetchAll(PDO::FETCH_COLUMN) as $k) { // صاحب الملخص برقمه الشخصي، ولو لم يكن الرقم مربوطًا بالمساعد
        if (!preg_match('/^mail_voice_(\d+)_(\d+)$/', (string)$k, $m) || mv_phone((int)$m[2]) !== $phone) continue; $c = mv_get((int)$m[1], (int)$m[2]); if (empty($c['on']) || time() - (int)($c['sent'] ?? 0) > 2 * 86400) continue; wa_agent_send($phone, "شكرًا لك، الخدمة مستمرة.\nThank you, the service will continue."); return true; }
    return false;
}

/** دور عضو واحد: 'sent' أو 'none' أو 'off' أو '' إن لم يحن موعده */
function mv_run(int $wid, int $uid): string
{
    if (!ai_lock('mail_voice', $uid)) return '';
    try {
        $c = mv_get($wid, $uid); if (empty($c['on'])) return ''; $now = new DateTime('now', new DateTimeZone(site_timezone())); $day = $now->format('Y-m-d'); $h = (int)$now->format('G'); if (($c['day'] ?? '') === $day || $h < (int)$c['hour'] || $h > (int)$c['hour'] + 3) return '';
        $stop = function (string $why) use ($wid, $uid, $c): string { mv_put($wid, $uid, ['on' => 0, 'box' => $c['box'], 'hour' => $c['hour'], 'note' => $why]); return 'off'; };
        $ph = mv_phone($uid); $role = mcp_user_role($wid, $uid); if ($role === null) return $stop(''); if ($ph === '') return $stop('link'); $GLOBALS['__ws_override']['my_role'] = $role;
        $bx = null; foreach (mi_all($uid, $wid) as $b) if ($b['k'] === $c['box']) $bx = $b; if (!$bx) return $stop('box');
        $miss = (int)($c['miss'] ?? 0);
        if ((int)($c['sent'] ?? 0) > 0) { $hd = mv_heard($ph, (int)$c['sent']); $miss = $hd ? 0 : ($hd === false ? $miss + 1 : $miss); }
        if ($miss >= MV_MAX) { $stop('miss'); try { wa_agent_send($ph, mv_bye()); } catch (Throwable $e) { error_log('mail_voice bye'); } return 'off'; }
        $u = db()->prepare('SELECT name FROM users WHERE id = ?'); $u->execute([$uid]);
        try { $m = mv_build($wid, $uid, $bx, trim((string)$u->fetchColumn())); } catch (Throwable $e) { if (($c['note'] ?? '') !== 'read') mv_put($wid, $uid, ['on' => 1, 'note' => 'read'] + $c); return ''; } // نحاول في الدورة التالية ضمن موعد اليوم، ولا تُحسب على العضو
        $n = ['on' => 1, 'day' => $day, 'miss' => $miss, 'sent' => $m['n'] ? time() : 0, 'note' => ''] + $c; mv_put($wid, $uid, $n); if (!$m['n']) return 'none'; // تُحجز قبل الإرسال: انقطاع لا يرسل مرتين
        $nt = mv_notice(MV_MAX - $miss); $vo = false; $wav = wa_agent_tts($m['text'] . "\n" . str_replace("\n\n", "\n", $nt), false);
        if ($wav !== '') try { wa_agent_api('POST', '/message/sendWhatsAppAudio/{instance}', ['number' => $ph, 'audio' => base64_encode($wav)]); $vo = true; } catch (Throwable $e) { error_log('mail_voice audio'); }
        try { wa_agent_send($ph, $vo ? $nt : $m['text'] . "\n\n" . $nt, 'agent', 'ملخص البريد الصباحي'); } catch (Throwable $e) { if (!$vo) { mv_put($wid, $uid, ['on' => 1, 'sent' => 0, 'note' => 'send'] + $n); return ''; } }
        return 'sent';
    } finally { ai_unlock('mail_voice', $uid); }
}
function mv_tick(): string
{
    if (!wa_agent_ready()) return ''; $o = []; $t0 = time();
    foreach (db()->query("SELECT name FROM settings WHERE name LIKE 'mail\\_voice\\_%' AND value LIKE '{\"on\":1%' ORDER BY RAND() LIMIT 500")->fetchAll(PDO::FETCH_COLUMN) as $k) {
        if (time() - $t0 > 90) break; if (!preg_match('/^mail_voice_(\d+)_(\d+)$/', (string)$k, $m)) continue;
        try { $r = (string)ai_as_workspace((int)$m[1], function () use ($m) { return mv_run((int)$m[1], (int)$m[2]); }); if ($r !== '') $o[$r] = ($o[$r] ?? 0) + 1; } catch (Throwable $e) { error_log('mail_voice: ' . $e->getMessage()); }
    }
    return $o ? 'mail_voice ' . http_build_query($o, '', ' ') : '';
}
