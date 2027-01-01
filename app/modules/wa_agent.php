<?php
/**
 * وكيل واتساب (ungiz.com عبر واتساب): المستخدم يربط رقمه بشركة من صفحة التكاملات بكود يرسله إلى رقم المنصة،
 * ثم يكلّم الوكيل نصًّا أو بتسجيل صوتي. الوكيل يستخدم أدوات المساعد الخارجي (MCP) نفسها وبصلاحيات الربط نفسها.
 * الإرسال والاستقبال عبر Evolution API (إعدادات المنصة: wa_agent_*).
 */

function wa_agent_tables(): void
{
    static $done = false; if ($done) return; $done = true;
    db()->exec("CREATE TABLE IF NOT EXISTS wa_agent_links (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        phone VARCHAR(32) NOT NULL,
        workspace_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        token_id INT UNSIGNED NULL,
        scopes VARCHAR(20) NOT NULL DEFAULT 'write',
        active TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY phone_ws (phone, workspace_id),
        KEY ws (workspace_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS wa_agent_codes (
        code VARCHAR(16) NOT NULL PRIMARY KEY,
        workspace_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NULL,
        scopes VARCHAR(20) NOT NULL DEFAULT 'write',
        expires_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec("CREATE TABLE IF NOT EXISTS wa_agent_msgs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        phone VARCHAR(32) NOT NULL,
        role VARCHAR(10) NOT NULL,
        body TEXT NOT NULL,
        msg_id VARCHAR(80) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY ph (phone, id),
        UNIQUE KEY mid (msg_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // أعمدة صفحة المحادثات (اسم المرسل، الشركة النشطة، فشل الإرسال، قراءة المدير)
    if (!setting('wa_agent_v2', '')) {
        foreach (["ADD COLUMN name VARCHAR(120) NULL", "ADD COLUMN wid INT UNSIGNED NULL", "ADD COLUMN failed TINYINT(1) NOT NULL DEFAULT 0", "ADD COLUMN seen TINYINT(1) NOT NULL DEFAULT 0"] as $c) { try { db()->exec("ALTER TABLE wa_agent_msgs $c"); } catch (Throwable $e) {} }
        save_setting('wa_agent_v2', '1');
    }
}

/* ---------- الإعدادات (على مستوى المنصة) ---------- */

function wa_agent_cfg(): array
{
    return [
        'url' => rtrim((string)setting('wa_agent_url', ''), '/'),
        'instance' => (string)setting('wa_agent_instance', ''),
        'key' => decrypt_secret((string)setting('wa_agent_key', '')),
        'number' => preg_replace('/\D+/', '', (string)setting('wa_agent_number', '')),
        'secret' => (string)setting('wa_agent_secret', ''),
    ];
}

function wa_agent_ready(): bool
{
    $c = wa_agent_cfg();
    return $c['url'] !== '' && $c['instance'] !== '' && $c['key'] !== '' && $c['number'] !== '';
}

function wa_agent_hook_url(): string
{
    $s = (string)setting('wa_agent_secret', '');
    if ($s === '') { $s = bin2hex(random_bytes(16)); save_setting('wa_agent_secret', $s); }
    return base_url() . '/index.php?p=wa_agent_hook&k=' . $s;
}

/** طلب إلى Evolution API */
function wa_agent_api(string $method, string $path, ?array $body = null): array
{
    $c = wa_agent_cfg();
    $ch = net_curl_init($c['url'] . str_replace('{instance}', rawurlencode($c['instance']), $path));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => ['apikey: ' . $c['key'], 'Content-Type: application/json']]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    $raw = curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $er = curl_error($ch); curl_close($ch);
    $d = json_decode((string)$raw, true);
    if ($st < 200 || $st >= 300) throw new RuntimeException('Evolution ' . $st . ': ' . ($er ?: mb_substr((string)$raw, 0, 300)));
    return is_array($d) ? $d : [];
}

/** $log = نص بديل يُحفظ في المحادثات حين تحمل الرسالة رابطًا سريًا */
function wa_agent_send(string $phone, string $text, string $role = 'agent', string $log = ''): void
{
    wa_agent_tables();
    db()->prepare("INSERT INTO wa_agent_msgs (phone, role, body, seen) VALUES (?, ?, ?, 1)")->execute([$phone, $role === 'staff' ? 'staff' : 'agent', mb_substr($log !== '' ? $log : $text, 0, 4000)]);
    $id = (int)db()->lastInsertId();
    try {
        foreach (wa_agent_chunks($text) as $part) wa_agent_api('POST', '/message/sendText/{instance}', ['number' => $phone, 'text' => $part]);
    } catch (Throwable $e) { db()->prepare("UPDATE wa_agent_msgs SET failed = 1 WHERE id = ?")->execute([$id]); throw $e; }
}

/** واتساب يقطع الرسائل الطويلة جدًا: نقسّمها عند الأسطر */
function wa_agent_chunks(string $t, int $max = 3500): array
{
    $t = trim($t); if (mb_strlen($t) <= $max) return [$t];
    $out = []; $cur = '';
    foreach (preg_split('/\n/', $t) as $line) {
        if (mb_strlen($cur) + mb_strlen($line) + 1 > $max && $cur !== '') { $out[] = $cur; $cur = ''; }
        $cur .= ($cur === '' ? '' : "\n") . $line;
    }
    if ($cur !== '') $out[] = $cur;
    return $out;
}

/** يضبط Webhook الـ instance ليرسل الرسائل الواردة إلينا */
function wa_agent_set_webhook(): array
{
    return wa_agent_api('POST', '/webhook/set/{instance}', ['webhook' => ['enabled' => true, 'url' => wa_agent_hook_url(), 'byEvents' => false, 'base64' => true, 'events' => ['MESSAGES_UPSERT']]]);
}

/* ---------- الربط ---------- */

function wa_agent_code_new(int $wid, int $uid, string $scopes): string
{
    wa_agent_tables();
    db()->prepare("DELETE FROM wa_agent_codes WHERE expires_at < NOW() OR (workspace_id = ? AND user_id = ?)")->execute([$wid, $uid]);
    $code = 'AIP-' . str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db()->prepare("INSERT INTO wa_agent_codes (code, workspace_id, user_id, scopes, expires_at) VALUES (?, ?, ?, ?, NOW() + INTERVAL 30 MINUTE)")
        ->execute([$code, $wid, $uid ?: null, in_array($scopes, ['read', 'write', 'publish'], true) ? $scopes : 'write']);
    return $code;
}

function wa_agent_links_ws(int $wid): array
{
    wa_agent_tables();
    $st = db()->prepare("SELECT l.*, u.name uname FROM wa_agent_links l LEFT JOIN users u ON u.id = l.user_id WHERE l.workspace_id = ? ORDER BY l.id DESC");
    $st->execute([$wid]); return $st->fetchAll() ?: [];
}

function wa_agent_links_phone(string $phone): array
{
    wa_agent_tables();
    $st = db()->prepare("SELECT l.*, w.name wname, k.scopes kscopes FROM wa_agent_links l JOIN workspaces w ON w.id = l.workspace_id LEFT JOIN mcp_tokens k ON k.id = l.token_id AND k.workspace_id = l.workspace_id WHERE l.phone = ? AND (l.token_id IS NULL OR k.id IS NOT NULL) ORDER BY l.id");
    $st->execute([$phone]); $out = [];
    foreach ($st->fetchAll() ?: [] as $l) { // ربط عضو أُزيل يتوقف، والنطاق لا يتجاوز دوره الحالي. حذف رمز الربط يوقفه، وتغيير صلاحية الرمز يغيّره
        if ($l['kscopes'] !== null) $l['scopes'] = $l['kscopes']; unset($l['kscopes']);
        if ((int)($l['user_id'] ?? 0) > 0) { $role = mcp_user_role((int)$l['workspace_id'], (int)$l['user_id']); if ($role === null) continue; $l['scopes'] = mcp_cap_scope((int)$l['workspace_id'], $role, (string)$l['scopes']); }
        $out[] = $l;
    }
    return $out;
}

/** ربط واتساب الذي حُذف رمزه: يُزال ويُفعَّل ربط آخر للرقم إن وُجد */
function wa_agent_prune(int $wid): void
{
    try { $st = db()->prepare('SELECT l.id FROM wa_agent_links l LEFT JOIN mcp_tokens k ON k.id = l.token_id AND k.workspace_id = l.workspace_id WHERE l.workspace_id = ? AND l.token_id IS NOT NULL AND k.id IS NULL'); $st->execute([$wid]); foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) wa_agent_unlink((int)$id); }
    catch (Throwable $e) {} // لم يُستخدم الربط بعد: لا جدول
}
function wa_agent_unlink(int $linkId): void
{
    $st = db()->prepare("SELECT * FROM wa_agent_links WHERE id = ?"); $st->execute([$linkId]); $l = $st->fetch();
    if (!$l) return;
    if ($l['token_id']) { try { mcp_token_delete((int)$l['workspace_id'], (int)$l['token_id']); } catch (Throwable $e) {} }
    db()->prepare("DELETE FROM wa_agent_links WHERE id = ?")->execute([$linkId]);
    // لو كانت النشطة، فعّل أي ربط آخر لنفس الرقم
    if ((int)$l['active'] === 1) db()->prepare("UPDATE wa_agent_links SET active = 1 WHERE phone = ? ORDER BY id DESC LIMIT 1")->execute([$l['phone']]);
}

function wa_agent_activate(string $phone, int $linkId): void
{
    db()->prepare("UPDATE wa_agent_links SET active = (id = ?) WHERE phone = ?")->execute([$linkId, $phone]);
}

/** كود صحيح → ربط الرقم بالشركة (بتوكن MCP خاص به) وتفعيلها */
function wa_agent_claim(string $phone, string $code): ?array
{
    $st = db()->prepare("SELECT * FROM wa_agent_codes WHERE code = ? AND expires_at > NOW()"); $st->execute([$code]); $c = $st->fetch();
    if (!$c) return null;
    db()->prepare("DELETE FROM wa_agent_codes WHERE code = ?")->execute([$code]);
    $wid = (int)$c['workspace_id']; $uid = (int)$c['user_id'];
    $old = db()->prepare("SELECT id FROM wa_agent_links WHERE phone = ? AND workspace_id = ?"); $old->execute([$phone, $wid]);
    if ($o = $old->fetch()) wa_agent_unlink((int)$o['id']);
    mcp_token_create($wid, $uid, 'WhatsApp +' . $phone, $c['scopes']);
    $tid = (int)db()->lastInsertId();
    db()->prepare("INSERT INTO wa_agent_links (phone, workspace_id, user_id, token_id, scopes) VALUES (?, ?, ?, ?, ?)")->execute([$phone, $wid, $uid ?: null, $tid ?: null, $c['scopes']]);
    $lid = (int)db()->lastInsertId();
    wa_agent_activate($phone, $lid);
    $w = db()->prepare("SELECT name FROM workspaces WHERE id = ?"); $w->execute([$wid]);
    return ['workspace' => (string)$w->fetchColumn(), 'scopes' => $c['scopes']];
}

/* ---------- الرسائل الواردة ---------- */

/** يستخرج من حدث Evolution: الرقم، النص، أو الصوت */
function wa_agent_parse(array $ev): ?array
{
    $d = (array)($ev['data'] ?? []); $k = (array)($d['key'] ?? []);
    if (!empty($k['fromMe'])) return null;
    $jid = (string)($k['remoteJid'] ?? '');
    if (strpos($jid, '@g.us') !== false || strpos($jid, 'status@') === 0) return null; // مجموعات وحالات
    // نفس منطق vital: رقم الهاتف الحقيقي بجوار معرّف @lid في Evolution v2.3
    foreach ([$k['remoteJidAlt'] ?? null, $k['senderPn'] ?? null, $d['senderPn'] ?? null, $k['participantAlt'] ?? null, $d['remoteJidAlt'] ?? null, $k['senderPhoneNumber'] ?? null, $k['participantPn'] ?? null, $k['previousRemoteJid'] ?? null, $jid] as $cand) {
        if (is_string($cand) && (strpos($cand, '@s.whatsapp.net') !== false || strpos($cand, '@c.us') !== false || preg_match('/^\+?\d{8,15}$/', $cand))) { $jid = $cand; break; }
    }
    if (strpos($jid, '@lid') !== false) return null; // رقم مخفي لا نعرف صاحبه
    $phone = preg_replace('/\D+/', '', explode('@', $jid)[0]);
    if ($phone === '') return null;
    $m = (array)($d['message'] ?? []);
    foreach (['ephemeralMessage', 'viewOnceMessage', 'viewOnceMessageV2', 'documentWithCaptionMessage'] as $w) if (isset($m[$w]['message']) && is_array($m[$w]['message'])) $m = $m[$w]['message'] + ['base64' => $m['base64'] ?? null];
    $text = (string)($m['conversation'] ?? ($m['extendedTextMessage']['text'] ?? ($m['imageMessage']['caption'] ?? '')));
    $audio = isset($m['audioMessage']) ? ['b64' => (string)($m['base64'] ?? ($d['message']['base64'] ?? '')), 'mime' => (string)($m['audioMessage']['mimetype'] ?? 'audio/ogg')] : null;
    return ['phone' => $phone, 'text' => trim($text), 'audio' => $audio, 'id' => (string)($k['id'] ?? ''), 'key' => $k, 'name' => (string)($d['pushName'] ?? '')];
}

/** يفرّغ التسجيل الصوتي نصًّا (OpenAI للشركة النشطة) */
function wa_agent_transcribe(array $msg): string
{
    $b64 = $msg['audio']['b64'] ?? '';
    if ($b64 === '') {
        $r = wa_agent_api('POST', '/chat/getBase64FromMediaMessage/{instance}', ['message' => ['key' => $msg['key']], 'convertToMp4' => false]);
        $b64 = (string)($r['base64'] ?? '');
    }
    $bin = base64_decode($b64, true);
    if (!$bin) throw new RuntimeException('audio');
    $oa = null; foreach (ai_connections() as $c) if (($c['provider'] ?? '') === 'openai' && empty($c['settings']['disabled'])) { $oa = $c; break; }
    if (!$oa) return wa_agent_transcribe_or($b64);
    $tmp = tempnam(sys_get_temp_dir(), 'wa'); file_put_contents($tmp, $bin);
    $ch = net_curl_init(ai_base('openai') . '/audio/transcriptions');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 120,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $oa['credentials']['api_key']],
        CURLOPT_POSTFIELDS => ['model' => 'gpt-4o-mini-transcribe', 'file' => new CURLFile($tmp, 'audio/ogg', 'voice.ogg')]]);
    $raw = curl_exec($ch); curl_close($ch); @unlink($tmp);
    $d = json_decode((string)$raw, true) ?: [];
    return trim((string)($d['text'] ?? ''));
}

/** تفريغ مجاني/احتياطي: Gemini عبر OpenRouter يفهم الصوت مباشرة */
function wa_agent_transcribe_or(string $b64): string
{
    foreach (ai_connections() as $c) {
        if ($c['provider'] !== 'openrouter') continue;
        foreach (['google/gemini-3.8-flash', 'google/gemini-3.5-flash'] as $mod) {
            try {
                $c['settings']['or_model'] = $mod;
                $r = ai_chat_openrouter($c, [['role' => 'user', 'content' => [
                    ['type' => 'text', 'text' => 'Transcribe this voice note exactly as spoken, in its original language. Output only the transcript.'],
                    ['type' => 'input_audio', 'input_audio' => ['data' => $b64, 'format' => 'ogg']],
                ]]], 800);
                $t = trim((string)$r['text']); if ($t !== '') return $t;
            } catch (Throwable $e) { error_log('wa_agent stt ' . $mod . ': ' . $e->getMessage()); }
        }
    }
    throw new RuntimeException('no_openai');
}

/** صوت مجاني على خادمنا: Piper (مفتوح المصدر) — يرجع WAV أو '' إن لم يكن مثبّتًا */
/** يحوّل PCM خام (16-bit mono) إلى WAV */
function wa_agent_pcm_wav(string $pcm, int $rate = 24000): string
{
    return 'RIFF' . pack('V', 36 + strlen($pcm)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16) . 'data' . pack('V', strlen($pcm)) . $pcm;
}

/** صوت بشري عالي الجودة إن رُبط مفتاح Gemini (له حصة مجانية يومية) أو OpenAI */
function wa_agent_tts_cloud(string $t, bool $en): string
{
    $conns = ai_connections();
    // مفتاح Gemini على مستوى المنصة (إعدادات وكيل واتساب) يُجرَّب أولًا
    $pk = decrypt_secret((string)setting('wa_agent_gemini', ''));
    if ($pk !== '') array_unshift($conns, ['provider' => 'gemini', 'credentials' => ['api_key' => $pk], 'settings' => []]);
    foreach ($conns as $c) {
        $key = (string)($c['credentials']['api_key'] ?? ''); if ($key === '' || !empty($c['settings']['disabled'])) continue;
        if ($c['provider'] === 'gemini') {
            foreach (['gemini-2.5-flash-preview-tts', 'gemini-2.5-flash-tts'] as $mod) {
                $ch = net_curl_init(ai_base('gemini') . '/models/' . $mod . ':generateContent');
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 60,
                    CURLOPT_HTTPHEADER => ['x-goog-api-key: ' . $key, 'Content-Type: application/json'],
                    CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => ($en ? 'Say warmly and naturally: ' : 'اقرأ بصوت ودود وطبيعي وبالعربية الفصحى: ') . $t]]]],
                        'generationConfig' => ['responseModalities' => ['AUDIO'], 'speechConfig' => ['voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => (string)setting('wa_agent_voice', '') ?: 'Charon']]]]], JSON_UNESCAPED_UNICODE)]);
                $d = json_decode((string)curl_exec($ch), true); curl_close($ch);
                $b64 = (string)($d['candidates'][0]['content']['parts'][0]['inlineData']['data'] ?? '');
                if ($b64 !== '') return wa_agent_pcm_wav(base64_decode($b64));
                error_log('wa_agent gemini tts ' . $mod . ': ' . mb_substr(json_encode($d['error'] ?? $d), 0, 200));
            }
        }
        if ($c['provider'] === 'openai') {
            $ch = net_curl_init(ai_base('openai') . '/audio/speech');
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT => 60,
                CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
                CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini-tts', 'voice' => 'onyx', 'input' => $t, 'response_format' => 'mp3', 'instructions' => $en ? 'Warm, natural, friendly.' : 'تحدث بالعربية الفصحى بصوت ودود وطبيعي.'], JSON_UNESCAPED_UNICODE)]);
            $b = (string)curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
            if ($st === 200 && strlen($b) > 1000) return $b;
        }
    }
    return '';
}

/** $google = false لنص خاص: لا يُرسل إلى خدمة القراءة العامة، ويعود '' إن لم يتوفر صوت آخر */
function wa_agent_tts(string $text, bool $google = true): string
{
    $dir = (string)setting('wa_agent_piper', '') ?: dirname(__DIR__, 3) . '/piper';
    $bin = $dir . '/piper/piper';
    $en = !preg_match('/\p{Arabic}/u', $text);
    $model = $dir . ($en ? '/en.onnx' : '/ar.onnx');
    $clean = trim(mb_substr(preg_replace(['~https?://\S+~', '/[*_~`#>•]+/u'], ['', ''], $text), 0, 1500));
    if ($clean !== '' && ($cloud = wa_agent_tts_cloud($clean, $en)) !== '') return $cloud;
    if (!is_file($bin) || !is_file($model) || !function_exists('proc_open')) return $google ? wa_agent_tts_google($text, $en ? 'en' : 'ar') : '';
    // نص صالح للنطق: بلا رموز واتساب ولا روابط
    $t = preg_replace(['~https?://\S+~', '/[*_~`#>•]+/u', '/\n{2,}/'], ['', '', "\n"], $text);
    $t = mb_substr(trim($t), 0, 900);
    if ($t === '') return '';
    // ملفات الأصوات الحديثة فيها رموز من أكثر من حرف لا تقبلها نسخة Piper: نكتب نسخة نظيفة منها مرة واحدة
    $cfgOut = $model . '.compat.json';
    if (!is_file($cfgOut) && is_file($model . '.json')) {
        $j = json_decode((string)file_get_contents($model . '.json'), true);
        if (is_array($j)) {
            foreach ((array)($j['phoneme_id_map'] ?? []) as $k => $v) if (mb_strlen((string)$k) !== 1) unset($j['phoneme_id_map'][$k]);
            @file_put_contents($cfgOut, json_encode($j, JSON_UNESCAPED_UNICODE));
        }
    }
    $out = tempnam(sys_get_temp_dir(), 'tts') . '.wav';
    $p = proc_open(array_merge([$bin, '--model', $model], is_file($cfgOut) ? ['--config', $cfgOut] : [], ['--output_file', $out]), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $dir);
    if (!is_resource($p)) return '';
    fwrite($pipes[0], str_replace("\n", ' ', $t)); fclose($pipes[0]); stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); proc_close($p); if (!is_file($out) || filesize($out) < 1000) error_log('wa_agent piper: ' . mb_substr((string)$err, -300));
    $wav = is_file($out) ? (string)file_get_contents($out) : ''; @unlink($out);
    return strlen($wav) > 1000 ? $wav : ($google ? wa_agent_tts_google($text, $en ? 'en' : 'ar') : '');
}

/** صوت مجاني بلا تثبيت: قراءة Google الصوتية (MP3)، تُقسَّم الجمل إلى مقاطع قصيرة ثم تُدمج */
function wa_agent_tts_google(string $text, string $lang): string
{
    $t = preg_replace(['~https?://\S+~', '/[*_~`#>•]+/u', '/\s+/u'], ['', '', ' '], $text);
    $t = trim(mb_substr($t, 0, 1200));
    if ($t === '') return '';
    $parts = []; $cur = '';
    foreach (preg_split('/(?<=[.!?؟،,:؛\n])\s+|\s+/u', $t) as $w) {
        if ($w === '') continue;
        if (mb_strlen($cur . ' ' . $w) > 180 && $cur !== '') { $parts[] = $cur; $cur = $w; } else $cur = trim($cur . ' ' . $w);
    }
    if ($cur !== '') $parts[] = $cur;
    $mp3 = '';
    foreach ($parts as $i => $q) {
        $ch = net_curl_init('https://translate.google.com/translate_tts?ie=UTF-8&client=tw-ob&tl=' . $lang . '&total=' . count($parts) . '&idx=' . $i . '&textlen=' . mb_strlen($q) . '&q=' . rawurlencode($q));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/143.0 Safari/537.36', CURLOPT_REFERER => 'https://translate.google.com/']);
        $b = (string)curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        if ($st !== 200 || strlen($b) < 200) { error_log('wa_agent gtts ' . $st); return ''; }
        $mp3 .= $b;
    }
    return $mp3;
}

/** يرسل الرد رسالة صوتية (Evolution يحوّلها إلى تسجيل واتساب) */
function wa_agent_send_voice(string $phone, string $text): bool
{
    $wav = wa_agent_tts($text);
    if ($wav === '') return false;
    try { wa_agent_api('POST', '/message/sendWhatsAppAudio/{instance}', ['number' => $phone, 'audio' => base64_encode($wav)]); return true; }
    catch (Throwable $e) { error_log('wa_agent voice: ' . $e->getMessage()); return false; }
}

function wa_agent_help(): string
{
    return "أنا مساعد ungiz.com على واتساب 👋\nاكتب لي أو أرسل تسجيلًا صوتيًّا، مثل:\n• «ما حالة منشوراتي المجدولة؟»\n• «ابدأ خطة محتوى لأسبوع»\n• «لخّص لي أداء الشهر»\n\nأوامر:\n• *شركاتي*: الشركات المربوطة والتبديل بينها\n• *إلغاء الربط*: فصل الشركة الحالية\n• لربط شركة أخرى: أنشئ كودًا من صفحة التكاملات فيها وأرسله هنا.";
}

/** معالجة رسالة واردة كاملة (بعد إغلاق الاتصال مع Evolution) */
/** كم مرة أرسلنا نصًّا معينًا إلى رقم خلال عدد من الدقائق */
function wa_agent_said(string $phone, string $like, int $min): int
{
    $q = db()->prepare("SELECT COUNT(*) FROM wa_agent_msgs WHERE phone = ? AND role = 'agent' AND body LIKE ? AND created_at > NOW() - INTERVAL " . $min . ' MINUTE');
    $q->execute([$phone, $like]); return (int)$q->fetchColumn();
}

/** حلقة ردود آلية؟ النص نفسه 3 مرات في 10 دقائق، أو 20 ردًّا منا في 10 دقائق. الصمت يُنهي الحلقة، ثم يعود الرد وحده */
function wa_agent_looping(string $phone, string $text): bool
{
    if (mb_strlen($text) >= 12) {
        $q = db()->prepare("SELECT COUNT(*) FROM wa_agent_msgs WHERE phone = ? AND role = 'user' AND body = ? AND created_at > NOW() - INTERVAL 10 MINUTE");
        $q->execute([$phone, $text]); if ((int)$q->fetchColumn() >= 3) return true;
    }
    return wa_agent_said($phone, '%', 10) >= 20;
}

function wa_agent_handle(array $msg): void
{
    wa_agent_tables();
    $phone = $msg['phone'];
    $msg['id'] = mb_substr((string)$msg['id'], 0, 80); if ($msg['id'] === '') error_log('wa_agent: message without id');
    if ($msg['id'] !== '') { try { db()->prepare("INSERT INTO wa_agent_msgs (phone, role, body, msg_id, name) VALUES (?, 'user', ?, ?, ?)")->execute([$phone, mb_strcut((string)$msg['text'], 0, 60000) ?: ($msg['audio'] ? '🎤' : '…'), $msg['id'], mb_substr((string)($msg['name'] ?? ''), 0, 120) ?: null]); } catch (Throwable $e) { if ($e instanceof PDOException && (int)($e->errorInfo[1] ?? 0) === 1062) return; error_log('wa_agent save ' . mb_substr($e->getMessage(), 0, 200)); } } // 1062 وحده يعني رسالة مكررة
    $text = $msg['text'];
    $norm = mb_strtolower(trim(strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ة' => 'ه'])));

    if (wa_agent_looping($phone, $text)) return; // ردّ آلي في الطرف الآخر: نصمت حتى لا تتبادل الآلتان الرسائل

    if (wr_handle($phone, $text)) return; // كود استعادة كلمة المرور

    // كود ربط
    if (preg_match('/AIP-?\s*(\d{6})/i', $text, $cm)) {
        $q = db()->prepare("SELECT COUNT(*) FROM wa_agent_msgs WHERE phone = ? AND role = 'user' AND body REGEXP 'AIP-?[[:space:]]*[0-9]{6}' AND created_at > NOW() - INTERVAL 60 MINUTE"); $q->execute([$phone]);
        if ((int)$q->fetchColumn() > 5) return; // خمس محاولات في الساعة لكل رقم، صحيحة أو خاطئة: يمنع تخمين الأكواد
        $r = wa_agent_claim($phone, 'AIP-' . $cm[1]);
        if (!$r && !wa_agent_links_phone($phone)) return; // كود خاطئ من رقم غير مربوط: صمت
        wa_agent_send($phone, $r ? "✅ تم ربط رقمك بشركة *{$r['workspace']}*.\n\n" . wa_agent_help() : 'الكود غير صحيح أو انتهت صلاحيته. أنشئ كودًا جديدًا من صفحة التكاملات في المنصة.');
        return;
    }
    if (mv_ack($phone, $norm)) return; // رد على ملخص البريد الصباحي من الرقم الشخصي لصاحبه
    $links = wa_agent_links_phone($phone);
    if (!$links) return; // رقم غير مربوط: لا ردّ إطلاقًا ولا ترحيب، وتبقى رسالته في صفحة المحادثات
    $active = null; foreach ($links as $l) if ((int)$l['active'] === 1) $active = $l; if (!$active) { $active = end($links); wa_agent_activate($phone, (int)$active['id']); }

    // أوامر
    if (in_array($norm, ['مساعده', 'help', 'الاوامر', 'اوامر', 'start', '/start'], true)) { wa_agent_send($phone, wa_agent_help()); return; }
    if (in_array($norm, ['شركاتي', 'الشركات', 'companies', 'workspaces'], true)) {
        $s = "الشركات المربوطة برقمك:\n"; foreach ($links as $i => $l) $s .= ($i + 1) . ') ' . $l['wname'] . ((int)$l['id'] === (int)$active['id'] ? ' ✅' : '') . "\n";
        wa_agent_send($phone, $s . "\nللتبديل اكتب: *شركة* ثم رقمها (مثل: شركة 2)."); return;
    }
    if (preg_match('/^(شركه|company)\s*(\d+)$/u', $norm, $sm)) {
        $l = $links[(int)$sm[2] - 1] ?? null;
        if (!$l) { wa_agent_send($phone, 'رقم غير موجود. اكتب *شركاتي* لعرض القائمة.'); return; }
        wa_agent_activate($phone, (int)$l['id']); wa_agent_send($phone, "تم التبديل إلى *{$l['wname']}* ✅"); return;
    }
    if (in_array($norm, ['الغاء الربط', 'فك الربط', 'unlink'], true)) {
        wa_agent_unlink((int)$active['id']);
        wa_agent_send($phone, "تم فصل *{$active['wname']}* عن رقمك." . (count($links) > 1 ? "\nاكتب *شركاتي* لرؤية الشركات الباقية." : '')); return;
    }

    $wid = (int)$active['workspace_id'];
    $perms = wa_agent_perms($wid, (int)($active['user_id'] ?? 0));
    if ($perms === null) { wa_agent_send($phone, "لم يعد حسابك عضوًا في *{$active['wname']}*، فلا يمكنني العمل عليها.\nاكتب *فك الربط* لإزالتها" . (count($links) > 1 ? '، أو *شركاتي* للتبديل إلى شركة أخرى.' : '.')); return; }
    $GLOBALS['__mcp_uid'] = (int)$active['user_id']; // من تُنفَّذ الأدوات باسمه
    // رابط حساب لينكدإن: نسأل ماذا يريد (إضافة كعميل وكشف الإيميل، أو الإيميل والرقم، أو شيء آخر)
    $liKey = 'wa_li_' . $phone; $liPend = json_decode((string)setting($liKey, ''), true) ?: [];
    if (!empty($liPend['t']) && time() - (int)$liPend['t'] > 1800) { $liPend = []; save_setting($liKey, ''); }
    if (preg_match('~(?:https?://)?(?:[a-z]{2,3}\.)?linkedin\.com/in/[^\s/?#]+~i', $text, $lm)) {
        save_setting($liKey, json_encode(['url' => $lm[0], 't' => time(), 'step' => 'ask']));
        wa_agent_send($phone, "وصلني رابط حساب لينكدإن 👤\nماذا تريد أن أفعل به؟\n\n*1* اكشف إيميله\n*2* اكشف إيميله ورقمه\n*3* شيء آخر (اكتب طلبك)");
        return;
    }
    $liChoice = $liPend && ($liPend['step'] ?? '') === 'ask' ? (preg_match('/^[1١]$|ايميل(?!.*رقم)|email/u', $norm) ? 'email' : (preg_match('/^[2٢]$|رقم|جوال|phone/u', $norm) ? 'both' : (preg_match('/^[3٣]$/u', $norm) ? 'other' : ''))) : '';
    $liNeed = function (string $tool) use ($active, $phone, $wid, $perms) {
        if (!ai_as_workspace($wid, function () { return module_enabled('crm'); })) { wa_agent_send($phone, 'قسم إدارة العملاء متوقف في إعدادات الشركة.'); return false; }
        if (!mcp_perms_allow($tool, $perms)) { wa_agent_send($phone, 'دورك في الشركة لا يسمح بهذا الإجراء. اطلب الصلاحية من مالك الشركة.'); return false; }
        if (mcp_scope_allows((string)$active['scopes'], 'write')) { if (!empty($active['user_id'])) { if (session_status() === PHP_SESSION_ACTIVE) session_abort(); $_SESSION = ['uid' => (int)$active['user_id']]; } return true; }
        wa_agent_send($phone, 'هذا يحتاج صلاحية «قراءة وتعديل» لهذا الربط. أنشئ كود ربط جديدًا بهذه الصلاحية من صفحة التكاملات.'); return false; };
    if ($liChoice === 'other') { save_setting($liKey, json_encode(['url' => $liPend['url'], 't' => time(), 'step' => 'free'])); wa_agent_send($phone, 'اكتب ما تريد أن أفعله بهذا الرابط.'); return; }
    // بعد عرض البيانات: «أضف» لإضافته إلى العملاء
    if ($liPend && ($liPend['step'] ?? '') === 'add' && preg_match('/^(اضف|اضفه|نعم|ايوه|اه|add|yes|1|١)$/u', $norm)) {
        save_setting($liKey, ''); if (!$liNeed('linkedin_add')) return;
        $res = ai_as_workspace($wid, function () use ($liPend) { if ($mu = (int)($GLOBALS['__mcp_uid'] ?? 0)) $GLOBALS['__ws_override']['my_role'] = (string)mcp_user_role((int)ws('id'), $mu); try { $r = crm_li_hold_add((string)$liPend['pid']); } catch (Throwable $e) { return '⚠️ ' . $e->getMessage(); }
            return "✅ أضفتُه إلى عملائك:\n" . clean_url(base_url() . '/index.php?p=prospects&lead=') . $r['id']; });
        wa_agent_send($phone, (string)$res); return;
    }
    if ($liPend && ($liPend['step'] ?? '') === 'add' && preg_match('/^(لا|لأ|no|2|٢)$/u', $norm)) { save_setting($liKey, ''); wa_agent_send($phone, 'حسنًا، لم أضفه.'); return; }
    if ($liChoice === 'email' || $liChoice === 'both') {
        save_setting($liKey, ''); if (!$liNeed('linkedin_lookup')) return;
        $res = ai_as_workspace($wid, function () use ($liPend, $liChoice, $phone, $liKey) {
            if (!function_exists('crm_li_pull') || !crm_has_key()) return 'خدمة كشف البيانات غير مفعّلة لهذه الشركة. فعّلها من صفحة التكاملات أولًا.';
            try { $pf = crm_prefs(); $h = crm_reveal_guard($pf, fn() => crm_li_pull((string)$liPend['url'], $liChoice === 'both', $pf, false)); }
            catch (Throwable $e) { return '⚠️ تعذّر جلب البيانات: ' . trim(preg_replace('/\s*\(?\b(Apollo(\.io)?|Kaspr|Zernio|Apify)\b\)?/i', '', $e->getMessage())); }
            $hk = crm_hold_key((string)$h['pid']);
            for ($i = 0; $liChoice === 'both' && $h['pending'] && $i < 20; $i++) { sleep(1); $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute([$hk]); $h = json_decode((string)$q->fetchColumn(), true) ?: $h; } // الرقم يصل عادةً خلال ثوانٍ
            $q = db()->prepare('SELECT value FROM settings WHERE name = ?'); $q->execute([$hk]); $h2 = json_decode((string)$q->fetchColumn(), true); // آخر حالة: ربما وصل الرد للتو
            if ($h2) { if (($h2['phone'] ?? '') !== '') $h['phone'] = $h2['phone']; if (empty($h2['pending'])) $h['pending'] = 0; }
            $h['wa'] = $phone; $h['sent'] = 1; save_setting($hk, json_encode($h, JSON_UNESCAPED_UNICODE));
            $nm = $h['name'] !== '' ? $h['name'] : ucwords(str_replace('-', ' ', preg_replace('~-[a-z0-9]*\d[a-z0-9]*$~i', '', preg_replace('~^.*/in/([^/?#]+).*$~i', '$1', (string)$liPend['url']))));
            $o = "👤 *" . $nm . "*";
            if ($h['title'] !== '' || $h['company'] !== '') $o .= "\n💼 " . implode(' · ', array_filter([trim($h['title']), trim($h['company'])], 'strlen'));
            $o .= "\n📧 " . ($h['email'] !== '' ? $h['email'] : 'لم يُعثر على إيميل');
            if ($liChoice === 'both') $o .= "\n📱 " . ($h['phone'] !== '' ? $h['phone'] : ($h['pending'] ? 'لم يصل بعد، وسأرسله هنا فور وصوله' : 'لم يُعثر على رقم'));
            save_setting($liKey, json_encode(['url' => $liPend['url'], 'pid' => $h['pid'], 't' => time(), 'step' => 'add']));
            return $o . "\n\nهل أضيفه إلى عملائك؟ اكتب *أضف* أو *لا*";
        });
        wa_agent_send($phone, (string)$res); return;
    }
    if ($liPend && ($liPend['step'] ?? '') === 'ask' && !$msg['audio'] && preg_match_all('/\p{L}/u', $text) >= 4) save_setting($liKey, ''); // طلب آخر واضح فقط يلغي السؤال
    elseif ($liPend && ($liPend['step'] ?? '') === 'ask' && trim($text) === '') return; // رسالة فارغة: نبقى ننتظر الاختيار
    if ($liPend && ($liPend['step'] ?? '') === 'free' && $text !== '') { save_setting($liKey, ''); $text = "بخصوص رابط لينكدإن هذا: " . $liPend['url'] . "\n" . $text; }
    // «يكتب…/يسجّل…» فورًا، دون انتظار (Evolution يُبقي الطلب مفتوحًا طوال المدة)
    $c = wa_agent_cfg(); $ch = net_curl_init($c['url'] . '/chat/sendPresence/' . rawurlencode($c['instance']));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT_MS => 700, CURLOPT_NOSIGNAL => 1,
        CURLOPT_HTTPHEADER => ['apikey: ' . $c['key'], 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['number' => $phone, 'presence' => $msg['audio'] ? 'recording' : 'composing', 'delay' => 20000])]);
    @curl_exec($ch); curl_close($ch);
    if ($msg['id'] !== '') db()->prepare("UPDATE wa_agent_msgs SET wid = ? WHERE msg_id = ?")->execute([$wid, $msg['id']]);
    try {
        $reply = ai_as_workspace($wid, function () use ($msg, $text, $phone, $active, $perms) {
            $q = $text;
            if ($msg['audio']) {
                try { $q = wa_agent_transcribe($msg); } catch (Throwable $e) { return $e->getMessage() === 'no_openai' ? 'لتفهم التسجيلات الصوتية، اربط OpenAI أو OpenRouter من صفحة التكاملات في المنصة. ويمكنك الكتابة الآن.' : 'لم أستطع سماع التسجيل. أعد إرساله أو اكتب رسالتك.'; }
                if ($q !== '' && $msg['id'] !== '') db()->prepare("UPDATE wa_agent_msgs SET body = ? WHERE msg_id = ?")->execute(['🎤 ' . mb_substr($q, 0, 3900), $msg['id']]);
                if ($q === '') return 'التسجيل فارغ. أعد إرساله أو اكتب رسالتك.';
            }
            if ($q === '') return wa_agent_help();
            $au = (int)($active['user_id'] ?? 0);
            $ans = cpok_wa_answer($phone, $q, $au, function (string $tool, array $args) use ($perms, $active, $au) { return mcp_as_actor($perms, function () use ($tool, $args, $active, $au) { return mcp_user_tool_ok((int)ws('id'), $au, $tool) ? mcp_call($tool, $args, (string)$active['scopes'], (int)$active['token_id']) : ['content' => [['text' => 'لم تعد لديك صلاحية لهذه العملية.']], 'isError' => true]; }); });
            if ($ans !== null) return $ans;
            return mcp_as_actor($perms, function () use ($phone, $q, $active) { return wa_agent_think($phone, $q, (string)$active['scopes'], (int)$active['token_id'], (int)($active['user_id'] ?? 0)); });
        });
    } catch (Throwable $e) { $reply = 'حدث خطأ: ' . mb_substr($e->getMessage(), 0, 300); }
    // النص أولًا فورًا، ثم التسجيل الصوتي حين يجهز (إن سأل بتسجيل)
    wa_agent_send($phone, (string)$reply);
    if ($msg['audio']) {
        $c = wa_agent_cfg(); $ch = net_curl_init($c['url'] . '/chat/sendPresence/' . rawurlencode($c['instance']));
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_TIMEOUT_MS => 700, CURLOPT_NOSIGNAL => 1,
            CURLOPT_HTTPHEADER => ['apikey: ' . $c['key'], 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['number' => $phone, 'presence' => 'recording', 'delay' => 15000])]);
        @curl_exec($ch); curl_close($ch);
        if (wa_agent_send_voice($phone, (string)$reply)) db()->prepare("INSERT INTO wa_agent_msgs (phone, role, body, seen) VALUES (?, 'agent', ?, 1)")->execute([$phone, '🔊 رد صوتي']);
    }
}

/** الوكيل: يقرّر الأداة (من أدوات MCP) ويرد. بروتوكول JSON بسيط يعمل مع كل المزودين */
/** نموذج قوي للوكيل (يستدعي الأدوات بدقة): OpenRouter بنموذج محدد، ثم احتياطي، ثم سلسلة المهمة العادية */
function wa_agent_llm(array $m, int $max): array
{
    ai_budget_guard((int)ws('id')); // حد الشركة الشهري يسري على واتساب أيضًا، وقبل كل خطوة
    $models = array_values(array_unique(array_filter([(string)setting('wa_agent_model', ''), 'anthropic/claude-sonnet-5.5', 'google/gemini-3.8-flash'])));
    foreach (ai_connections() as $c) {
        if ($c['provider'] !== 'openrouter') continue;
        foreach ($models as $mod) {
            try {
                $c['settings']['or_model'] = $mod;
                $r = ai_chat_openrouter($c, $m, $max);
                if (trim((string)$r['text']) === '') continue;
                $r['cost'] = ai_log_usage((int)ws('id'), 'assistant', 'openrouter', (string)$r['model'], (array)($r['usage'] ?? []));
                return $r;
            } catch (Throwable $e) { error_log('wa_agent llm ' . $mod . ': ' . $e->getMessage()); }
        }
        break;
    }
    return ai_chat($m, $max, 'assistant');
}

/** صلاحيات صاحب الربط الحالية في الشركة (null = لم يعد عضوًا). تُقرأ مع كل رسالة، فتغيير دوره أو إزالته يسري فورًا */
function wa_agent_perms(int $wid, int $uid): ?array
{
    if ($uid <= 0) return null;
    $q = db()->prepare("SELECT role FROM workspace_users WHERE workspace_id = ? AND user_id = ? AND status = 'active'"); $q->execute([$wid, $uid]); $r = $q->fetchColumn();
    if ($r !== false) return role_permissions((string)$r, $wid);
    $q = db()->prepare("SELECT role FROM users WHERE id = ?"); $q->execute([$uid]);
    return $q->fetchColumn() === 'admin' ? all_permissions() : null; // مدير المنصة، كما في رموز الربط
}

function wa_agent_think(string $phone, string $q, string $scopes, int $tokenId, int $actUid = 0): string
{
    $tools = array_map(function ($t) { return ['name' => $t['name'], 'description' => $t['description'], 'params' => $t['inputSchema']['properties'] ?? new stdClass()]; }, array_values(array_filter(mcp_tools(), function ($t) { return mcp_tool_usable((string)$t['name']); })));
    $kbh = mcp_tool_usable('get_knowledge') ? kbl_hint((string)kb_map((int)ws('id'), $q)['text']) : '';
    $hist = db()->prepare("SELECT role, body FROM wa_agent_msgs WHERE phone = ? ORDER BY id DESC LIMIT 9"); $hist->execute([$phone]);
    $past = array_reverse($hist->fetchAll() ?: []); array_pop($past); // آخر واحدة هي الرسالة الحالية
    $sys = "أنت مساعد منصة ungiz.com على واتساب لشركة «" . (string)ws('name') . "». لغة الرد: إن كتب المستخدم بالإنجليزية فأجب بالإنجليزية، وإلا فأجب دائمًا بالعربية الفصحى، حتى لو كتب بالعامية المصرية أو الخليجية أو غيرها؛ ممنوع استخدام أي لهجة عامية (لا: عايز، إيه، كده، دلوقتي، وش، ليش…). أجب بإيجاز يناسب واتساب (أسطر قصيرة، بلا جداول ولا Markdown عدا *عريض*). "
        . "لا تذكر أبدًا أسماء مزوّدي الخدمات أو الأدوات الخارجية التي تعمل خلف المنصة (مثل Apollo أو Kaspr أو Zernio أو Apify)، وقل «لم نعثر على…» أو «خدمة البيانات» بدلها. "
        . "لديك أدوات تنفّذ على المنصة. لاستخدام أداة أعد JSON فقط: {\"tool\":\"name\",\"args\":{...}}. وللرد النهائي أعد JSON فقط: {\"reply\":\"النص\"}. "
        . "اليوم " . date('Y-m-d') . ". أي سؤال عن أرقام أو حالة أو بيانات يجب أن تستدعي له أداة أولًا ثم تجيب بالأرقام الفعلية، ولا تكتفِ بوصف ما ستفعله. "
        . "أمثلة: أداء/تحليلات/مشاهدات → analytics_summary، أفضل وقت للنشر → best_posting_times (مع platform إن ذُكرت منصة)، نظرة شاملة على كل شيء → workspace_overview، الموجز اليومي → daily_brief، المنافسون → list_competitors، النماذج → list_forms، تقارير المبيعات → sales_report، الأهداف → goals_status، الردود التلقائية → list_automations، التكاملات → list_integrations، الفريق → list_team، روابط الصفحات → list_site_pages، ويمكنك استدعاء عدة أدوات متتالية وجمع نتائجها، الإعلانات → ad_performance، المنشورات → list_posts، العملاء → crm_list_leads أو crm_pipeline، المنافسات → list_tenders، الرسائل → list_conversations، أي معلومة عن الشركة نفسها (خدماتها، أسعارها، مواعيدها، عنوانها، سياساتها) → get_knowledge. "
        . "إن لم تكفِ أداة فجرّب أداة أخرى قبل أن تقول إن البيانات غير متاحة. لا تخترع بيانات. إن احتاج الطلب صلاحية أعلى فاشرح ذلك. الحذف والنشر والإرسال والصرف وتغيير الإعدادات: استدعِ الأداة مباشرة، والمنصة تعرض التفاصيل على المستخدم وتنتظر كلمة «نفّذ» منه، فلا تسأله أنت. صلاحية هذا الربط: {$scopes}.\nالأدوات:\n" . json_encode($tools, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $m = [['role' => 'system', 'content' => $sys . $kbh]];
    foreach ($past as $p) $m[] = ['role' => $p['role'] === 'agent' ? 'assistant' : 'user', 'content' => mb_substr((string)$p['body'], 0, 1500)];
    $m[] = ['role' => 'user', 'content' => $q];
    for ($i = 0; $i < 7; $i++) {
        $r = wa_agent_llm($m, 1500);
        $raw = trim((string)$r['text']);
        $j = json_decode(preg_replace('/^```(?:json)?|```$/m', '', $raw), true);
        if (!is_array($j) && preg_match('/\{.*\}/s', $raw, $mm)) $j = json_decode($mm[0], true);
        if (!is_array($j)) {
            if (empty($nudged)) { $nudged = true; $m[] = ['role' => 'assistant', 'content' => $raw]; $m[] = ['role' => 'user', 'content' => 'أعد ردّك بصيغة JSON فقط. إن كان السؤال يحتاج بيانات فاستدعِ الأداة المناسبة الآن: {"tool":"...","args":{}}، وإلا {"reply":"..."}.']; continue; }
            return $raw;
        }
        if (isset($j['reply'])) {
            // ردّ يَعِد بالعمل دون أن يستدعي أداة: نطلب التنفيذ مرة واحدة
            if (empty($usedTool) && empty($pushed) && preg_match('/(سأ|سوف|حسنا|حسناً|الإطلاع|الاطلاع|جارٍ|جاري)/u', (string)$j['reply']) && mb_strlen((string)$j['reply']) < 200) { $pushed = true; $m[] = ['role' => 'assistant', 'content' => $raw]; $m[] = ['role' => 'user', 'content' => 'نفّذ الآن: استدعِ الأداة المناسبة وأعطني النتيجة الفعلية بالأرقام.']; continue; }
            return (string)$j['reply'];
        }
        if (!empty($j['tool'])) {
            $usedTool = true;
            // الحذف والنشر والإرسال والصرف: لا تُنفَّذ إلا برسالة موافقة من صاحب الرقم
            if (mcp_user_tool_ok((int)ws('id'), $actUid, (string)$j['tool']) && cpok_label((string)$j['tool'], (array)($j['args'] ?? [])) !== null) return cpok_wa_ask($phone, $actUid, (string)$j['tool'], (array)($j['args'] ?? []));
            $res = mcp_user_tool_ok((int)ws('id'), $actUid, (string)$j['tool']) ? mcp_call((string)$j['tool'], (array)($j['args'] ?? []), $scopes, $tokenId)
                : ['content' => [['type' => 'text', 'text' => 'دور هذا المستخدم في الشركة لا يسمح بهذا الإجراء. أخبره بلطف.']], 'isError' => true];
            $out = (string)($res['content'][0]['text'] ?? '');
            $m[] = ['role' => 'assistant', 'content' => $raw];
            $m[] = ['role' => 'user', 'content' => 'نتيجة الأداة ' . $j['tool'] . (!empty($res['isError']) ? ' (خطأ)' : '') . ":\n" . mb_substr($out, 0, 6000)];
            continue;
        }
        return $raw;
    }
    return 'استغرق الطلب خطوات كثيرة. جرّب صياغته بشكل أبسط.';
}


/* ---------- صفحة المحادثات (مدير المنصة) ---------- */

/** قائمة المحادثات: آخر رسالة لكل رقم، مع غير المقروء والشركات المربوطة */
function wa_agent_convs(string $q = '', bool $unread = false): array
{
    wa_agent_tables();
    $rows = db()->query("SELECT m.phone, m.body, m.role, m.created_at, m.failed,
        (SELECT name FROM wa_agent_msgs n WHERE n.phone = m.phone AND n.name IS NOT NULL ORDER BY n.id DESC LIMIT 1) AS name,
        (SELECT COUNT(*) FROM wa_agent_msgs u WHERE u.phone = m.phone AND u.role = 'user' AND u.seen = 0) AS unread,
        (SELECT GROUP_CONCAT(w.name ORDER BY l.active DESC SEPARATOR '، ') FROM wa_agent_links l JOIN workspaces w ON w.id = l.workspace_id WHERE l.phone = m.phone) AS wss
        FROM wa_agent_msgs m JOIN (SELECT phone, MAX(id) mid FROM wa_agent_msgs GROUP BY phone) x ON x.mid = m.id
        ORDER BY m.id DESC LIMIT 300")->fetchAll() ?: [];
    if ($q !== '') { $qq = mb_strtolower($q); $rows = array_values(array_filter($rows, fn($r) => str_contains($r['phone'], preg_replace('/\D+/', '', $q) ?: '~') || str_contains(mb_strtolower((string)$r['name'] . ' ' . $r['wss'] . ' ' . $r['body']), $qq))); }
    if ($unread) $rows = array_values(array_filter($rows, fn($r) => (int)$r['unread'] > 0));
    return $rows;
}

function wa_agent_thread(string $phone): array
{
    wa_agent_tables();
    $st = db()->prepare("SELECT * FROM (SELECT id, role, body, created_at, failed, msg_id FROM wa_agent_msgs WHERE phone = ? ORDER BY id DESC LIMIT 300) t ORDER BY id");
    $st->execute([$phone]);
    db()->prepare("UPDATE wa_agent_msgs SET seen = 1 WHERE phone = ? AND seen = 0")->execute([$phone]);
    return $st->fetchAll() ?: [];
}
