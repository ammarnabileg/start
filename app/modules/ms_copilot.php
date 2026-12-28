<?php
/** Microsoft 365 Copilot: كل عضو يسأل بحسابه وبصلاحياته هو. لا يمر السؤال بمزودي الذكاء الاصطناعي في المنصة، ولا يُحفظ عندنا */
const MC_PERMS = ['Sites.Read.All', 'Mail.Read', 'People.Read.All', 'OnlineMeetingTranscript.Read.All', 'Chat.Read', 'ChannelMessage.Read.All', 'ExternalItem.Read.All']; // Microsoft تشترطها كلها معًا
function mc_scope(): string { return 'offline_access openid email User.Read ' . implode(' ', MC_PERMS); }
function mc_get(int $uid): ?array { $m = json_decode((string)decrypt_secret((string)setting('uc_cop_' . $uid, '')), true); return is_array($m) && !empty($m['refresh']) ? $m : null; }
function mc_put(int $uid, array $m): void { save_setting('uc_cop_' . $uid, encrypt_secret(json_encode($m, JSON_UNESCAPED_UNICODE))); }
function mc_forget(int $uid): void { db()->prepare('DELETE FROM settings WHERE name = ?')->execute(['uc_cop_' . $uid]); }
function mc_auth_url(int $uid): string
{
    $st = bin2hex(random_bytes(16)); $_SESSION['ms_cop'] = ['st' => $st, 'uid' => $uid, 'ws' => (int)ws('id')]; $c = uc_ms_cfg(); $m = mc_get($uid) ?: uc_mail_get($uid);
    return 'https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/oauth2/v2.0/authorize?' . http_build_query(['client_id' => $c['id'], 'response_type' => 'code', 'redirect_uri' => uc_ms_redirect(), 'response_mode' => 'query', 'scope' => mc_scope(), 'state' => $st, 'prompt' => 'select_account'] + (($m['type'] ?? 'ms') === 'ms' && !empty($m['email']) ? ['login_hint' => $m['email']] : []));
}
/** رابط يفتحه مسؤول Microsoft 365 مرة واحدة ليوافق على الصلاحيات للشركة كلها. لا يحمل أي سر */
function mc_admin_url(): string
{
    $c = uc_ms_cfg();
    return 'https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/v2.0/adminconsent?' . http_build_query(['client_id' => $c['id'], 'scope' => implode(' ', array_map(function ($p) { return 'https://graph.microsoft.com/' . $p; }, array_merge(['User.Read'], MC_PERMS))), 'redirect_uri' => uc_ms_redirect(), 'state' => 'copilot']);
}
/** الرجوع من Microsoft. يعيد رسالة الخطأ، أو نصًّا فارغًا عند النجاح */
function mc_callback(int $uid, array $g): string
{
    $s = (array)($_SESSION['ms_cop'] ?? []); unset($_SESSION['ms_cop']);
    if ((int)($s['uid'] ?? 0) !== $uid) return t('انتهت صلاحية طلب الربط. حاول مجددًا.');
    if (!empty($g['error'])) return preg_match('/AADSTS(90094|90095|65001|50105)|admin/i', is_string($g['error_description'] ?? null) ? $g['error_description'] : '') ? t('شركتك تشترط موافقة مسؤول Microsoft 365. أرسل له رابط الموافقة من هذه الصفحة، ثم أعد المحاولة.') : t('لم يكتمل الربط: أُلغي الطلب أو رفضته Microsoft.');
    if (!is_string($g['code'] ?? null) || $g['code'] === '') return t('انتهت صلاحية طلب الربط. حاول مجددًا.');
    try {
        $tok = uc_ms_token(['grant_type' => 'authorization_code', 'code' => $g['code'], 'scope' => mc_scope()], (int)$s['ws']); $have = preg_split('/\s+/', mb_strtolower((string)($tok['scope'] ?? '')));
        foreach (MC_PERMS as $p) if (!in_array(mb_strtolower($p), array_map(function ($x) { return (string)preg_replace('#^https://graph\.microsoft\.com/#', '', $x); }, $have), true)) return t('لم تمنح Microsoft كل الصلاحيات التي يحتاج إليها Copilot. اطلب من المسؤول الموافقة ثم أعد المحاولة.');
        if (empty($tok['refresh_token'])) return t('لم يكتمل الربط: أُلغي الطلب أو رفضته Microsoft.');
        $me = uc_ms_graph('GET', '/me', $tok['access_token']);
        mc_put($uid, ['ws' => (int)$s['ws'], 'email' => mb_strtolower((string)($me['mail'] ?? $me['userPrincipalName'] ?? '')), 'access' => $tok['access_token'], 'refresh' => $tok['refresh_token'], 'exp' => time() + (int)($tok['expires_in'] ?? 3600) - 120]);
    } catch (Throwable $e) { return $e->getMessage(); }
    log_activity('account.copilot_on', 'Microsoft Copilot'); return '';
}
function mc_access(int $uid): string
{
    $m = mc_get($uid); if (!$m) throw new RuntimeException(t('اربط حسابك بـ Copilot أولًا.'));
    if ((int)$m['exp'] > time()) return $m['access'];
    try { $t = uc_ms_token(['grant_type' => 'refresh_token', 'refresh_token' => $m['refresh']], (int)$m['ws']); }
    catch (Throwable $e) { throw new RuntimeException(preg_match('/invalid_grant|AADSTS(50|65|70)/', $e->getMessage()) ? t('انتهى الربط مع Microsoft. ألغِ الربط ثم اربط حسابك من جديد.') : t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.')); }
    unset($GLOBALS['__settings']); if (!mc_get($uid)) throw new RuntimeException(t('اربط حسابك بـ Copilot أولًا.')); // أُلغي الربط أثناء التجديد
    $m['access'] = $t['access_token']; $m['refresh'] = $t['refresh_token'] ?? $m['refresh']; $m['exp'] = time() + (int)($t['expires_in'] ?? 3600) - 120; mc_put($uid, $m); return $m['access'];
}
function mc_api(string $path, string $tok, array $body): array
{
    $ch = net_curl_init('https://graph.microsoft.com/beta/copilot/conversations' . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 100, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($body ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Content-Type: application/json']]);
    $raw = (string)curl_exec($ch); $st = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $eno = curl_errno($ch); curl_close($ch); $j = json_decode($raw, true) ?: [];
    if ($st >= 200 && $st < 300) return $j;
    $code = (string)($j['error']['code'] ?? ''); error_log('ms_copilot ' . $st . ' ' . mb_substr($code, 0, 60) . ' curl ' . $eno); // الرمز فقط، بلا نص السؤال أو الرد
    if ($st === 401) throw new RuntimeException(t('انتهى الربط مع Microsoft. ألغِ الربط ثم اربط حسابك من جديد.'));
    if (in_array($st, [402, 403], true)) throw new RuntimeException(t('رفضت Microsoft السؤال. تأكد أن رخصة Microsoft 365 Copilot مخصصة لحسابك أنت، وأن المسؤول وافق على الصلاحيات.'));
    if ($st === 404 && $path !== '') throw new RuntimeException(t('انتهت هذه المحادثة لدى Microsoft. ابدأ محادثة جديدة.'));
    if ($st === 429) throw new RuntimeException(t('وصلت إلى حد الأسئلة لدى Microsoft. انتظر قليلًا ثم حاول مرة أخرى.'));
    if ($eno === 28 || $st === 504) throw new RuntimeException(t('تأخر رد Copilot. جرّب سؤالًا أقصر أو أكثر تحديدًا.'));
    throw new RuntimeException(t('تعذّر الحصول على رد من Copilot. حاول مرة أخرى.'));
}
/** يعيد [conv, text, src]. $conv فارغ = محادثة جديدة */
function mc_ask(int $uid, string $conv, string $q, bool $web): array
{
    $tok = mc_access($uid); if ($conv === '') { $conv = (string)(mc_api('', $tok, [])['id'] ?? ''); if ($conv === '') throw new RuntimeException(t('تعذّر الحصول على رد من Copilot. حاول مرة أخرى.')); }
    $r = mc_api('/' . rawurlencode($conv) . '/chat', $tok, ['message' => ['text' => $q], 'locationHint' => ['timeZone' => site_timezone()]] + ($web ? [] : ['contextualResources' => ['webContext' => ['isWebEnabled' => false]]]));
    $ms = array_values(array_filter((array)($r['messages'] ?? []), 'is_array')); $m = $ms ? $ms[count($ms) - 1] : []; $x = count($ms) > 1 || trim((string)($m['text'] ?? '')) !== trim($q) ? trim((string)($m['text'] ?? '')) : ''; // آخر رسالة هي الرد، والأولى سؤالنا
    if ($x === '') throw new RuntimeException(t('تعذّر الحصول على رد من Copilot. حاول مرة أخرى.'));
    $x = (string)preg_replace(['/\[\^\d+\^\]/', '#</?(?:Person|Event|File|Email|Message|Chat|Meeting|Document|Site)\b[^>]*>#i'], '', $x); $src = [];
    foreach ((array)($m['attributions'] ?? []) as $a) { $u = (string)($a['seeMoreWebUrl'] ?? ''); if (($a['attributionType'] ?? '') === 'citation' && preg_match('#^https://#i', $u) && !isset($src[$u])) $src[$u] = ['u' => $u, 't' => mb_substr(trim((string)($a['providerDisplayName'] ?? '')), 0, 140) ?: (string)parse_url($u, PHP_URL_HOST)]; }
    return ['conv' => $conv, 'text' => $x, 'src' => array_slice(array_values($src), 0, 12)];
}
