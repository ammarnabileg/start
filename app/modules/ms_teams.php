<?php
/** محادثات Microsoft Teams: كل عضو بحسابه هو. لا تُحفظ أي محادثة في المنصة، ولا يراها زملاؤه */
const TM_PERMS = ['User.Read', 'Chat.Read', 'ChatMessage.Send'];
const TM_ID = '/^\d{1,3}:[A-Za-z0-9_.@-]{1,200}$/';
function tm_scope(): string { return 'offline_access openid email ' . implode(' ', TM_PERMS); }
function tm_get(int $uid): ?array { $m = json_decode((string)decrypt_secret((string)setting('uc_tm_' . $uid, '')), true); return is_array($m) && !empty($m['refresh']) ? $m : null; }
function tm_put(int $uid, array $m): void { save_setting('uc_tm_' . $uid, encrypt_secret(json_encode($m, JSON_UNESCAPED_UNICODE))); }
function tm_forget(int $uid): void { db()->prepare('DELETE FROM settings WHERE name = ?')->execute(['uc_tm_' . $uid]); if (isset($GLOBALS['__settings'])) unset($GLOBALS['__settings']['uc_tm_' . $uid]); }
/** يظهر في القائمة لمن ربطه، أو لمن فعّلت شركته تكامل Microsoft */
function tm_show(int $uid): bool { return $uid > 0 && empty($_SESSION['impersonator']) && (tm_get($uid) || uc_ms_ready()); }

/** تسجيل دخول Microsoft بصلاحيات Teams وحدها. ربط البريد لا يتغير */
function tm_auth_url(int $uid, string $hint = ''): string
{
    uc_ms_auth_url($uid); $_SESSION['ms_tm'] = 1; $c = uc_ms_cfg(); // يُنشئ رمز الحالة ويحفظ الشركة التي بدأ منها الربط
    return 'https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/oauth2/v2.0/authorize?' . http_build_query(['client_id' => $c['id'], 'response_type' => 'code', 'redirect_uri' => uc_ms_redirect(), 'response_mode' => 'query', 'scope' => tm_scope(), 'state' => $_SESSION['ms_oauth_state']] + ($hint !== '' ? ['login_hint' => $hint] : ['prompt' => 'select_account']));
}
/** رابط موافقة المسؤول مرة واحدة للشركة كلها. لا يحمل أي سر */
function tm_admin_url(): string
{
    $c = uc_ms_cfg();
    return 'https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/v2.0/adminconsent?' . http_build_query(['client_id' => $c['id'], 'scope' => implode(' ', array_map(function ($p) { return 'https://graph.microsoft.com/' . $p; }, TM_PERMS)), 'redirect_uri' => uc_ms_redirect(), 'state' => 'teams']);
}
function tm_save(int $uid, array $tok, int $wid, string $refresh = ''): void
{
    $have = array_map(function ($x) { return (string)preg_replace('#^https://graph\.microsoft\.com/#', '', $x); }, preg_split('/\s+/', mb_strtolower((string)($tok['scope'] ?? ''))));
    if (!array_intersect(['chat.read', 'chat.readwrite'], $have) || !array_intersect(['chatmessage.send', 'chat.readwrite'], $have)) throw new MailException(t('لم تمنح Microsoft صلاحية محادثات Teams. أعد الربط ووافق على الصلاحيات، أو اطلب موافقة المسؤول.'));
    $me = uc_ms_graph('GET', '/me?$select=id,displayName,mail,userPrincipalName', $tok['access_token']);
    tm_put($uid, ['ws' => $wid, 'id' => (string)($me['id'] ?? ''), 'email' => mb_strtolower((string)($me['mail'] ?? $me['userPrincipalName'] ?? '')), 'access' => $tok['access_token'], 'refresh' => (string)($tok['refresh_token'] ?? $refresh), 'exp' => time() + (int)($tok['expires_in'] ?? 3600) - 120]);
    log_activity('account.teams_on', 'Microsoft Teams');
}
/** ربط بلا تسجيل دخول جديد إن سبقت الموافقة. '' = تم، وإلا رابط Microsoft الذي يجب فتحه */
function tm_on(int $uid): string
{
    if (!uc_ms_ready()) throw new MailException(t('لم تفعّل شركتك تكامل Microsoft بعد.'));
    $b = null; foreach (mc_boxes($uid) as $x) if ((int)($x['ws'] ?? 0) === (int)ws('id')) { $b = $x; break; }
    if ($b) try { tm_save($uid, uc_ms_token(['grant_type' => 'refresh_token', 'refresh_token' => $b['refresh'], 'scope' => tm_scope()], (int)$b['ws']), (int)$b['ws'], (string)$b['refresh']); return ''; } catch (Throwable $e) {}
    return tm_auth_url($uid, (string)($b['email'] ?? ''));
}
function tm_access(int $uid): array
{
    $m = tm_get($uid); if (!$m) throw new RuntimeException(t('اربط Teams أولًا.'), 401);
    if ((int)$m['exp'] > time()) return $m;
    try { $t = uc_ms_token(['grant_type' => 'refresh_token', 'refresh_token' => $m['refresh'], 'scope' => tm_scope()], (int)$m['ws']); }
    catch (Throwable $e) { if (preg_match('/invalid_grant|AADSTS(50|65|70)/', $e->getMessage())) throw new RuntimeException(t('انتهى ربط Teams. أعد ربطه من هذه الصفحة.'), 401); throw new RuntimeException(t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.')); }
    unset($GLOBALS['__settings']); if (!tm_get($uid)) throw new RuntimeException(t('اربط Teams أولًا.'), 401); // أُلغي الربط أثناء التجديد
    $m['access'] = $t['access_token']; $m['refresh'] = $t['refresh_token'] ?? $m['refresh']; $m['exp'] = time() + (int)($t['expires_in'] ?? 3600) - 120; tm_put($uid, $m); return $m;
}
function tm_api(array $m, string $method, string $path, ?array $body = null): array
{
    try { return uc_ms_graph($method, $path, $m['access'], $body); }
    catch (Throwable $e) {
        $c = preg_match('/^Microsoft (\d+)/', $e->getMessage(), $k) ? (int)$k[1] : -1; error_log('ms_teams: ' . $method . ' ' . $c); // الرمز فقط، بلا نص المحادثة
        if ($c === 401) throw new RuntimeException(t('انتهى ربط Teams. أعد ربطه من هذه الصفحة.'), 401);
        if ($c === 403) throw new RuntimeException($method === 'POST' ? t('لا تسمح Microsoft بالكتابة في هذه المحادثة.') : t('لا تسمح Microsoft بقراءة المحادثات بهذا الحساب. تأكد أن لديه رخصة Teams.'));
        if ($c === 404) throw new RuntimeException(t('لم نجد هذه المحادثة. ربما غادرتها أو حُذفت.'));
        if ($c === 429) throw new RuntimeException(t('طلبات كثيرة على Microsoft. انتظر دقيقة ثم حاول مرة أخرى.'));
        if ($method === 'POST' && ($c === 0 || $c >= 500)) throw new RuntimeException(t('انقطع الاتصال أثناء الإرسال، وقد تكون الرسالة وصلت. حدّث المحادثة قبل أن تعيد الإرسال.'), 1);
        throw new RuntimeException(t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.'));
    }
}
function tm_skip(array $j): string { return preg_match('/[?&]\$?(?:%24)?skiptoken=([^&]+)/i', (string)($j['@odata.nextLink'] ?? ''), $m) ? rawurldecode($m[1]) : ''; }
function tm_next(string $s): string { if (strlen($s) > 4000) throw new RuntimeException(t('طلب غير صحيح.')); return $s === '' ? '' : '&$skiptoken=' . rawurlencode($s); }
function tm_plain(string $h): string { return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br', '</p>', '</div>'], [' <br', ' </p>', ' </div>'], $h)), ENT_QUOTES, 'UTF-8'))); }
function tm_link(string $u): string { return preg_match('~^https://([a-z0-9-]+\.)*(teams\.microsoft\.com|teams\.cloud\.microsoft|sharepoint\.com)/~i', $u) ? $u : ''; }

/** أعضاء المحادثات التي لا اسم لها، في طلبات مجمّعة: Microsoft لا تعيد مع القائمة نفسها أكثر من 25 عضوًا. الفشل لا يمنع عرض القائمة */
function tm_members(array $m, array $l): array
{
    $ids = []; foreach ($l as $x) if (trim((string)($x['topic'] ?? '')) === '' && preg_match(TM_ID, (string)($x['id'] ?? ''))) $ids[] = (string)$x['id']; $o = [];
    foreach (array_chunk($ids, 20) as $c) {
        try { $r = uc_ms_graph('POST', '/$batch', $m['access'], ['requests' => array_map(function ($i, $id) { return ['id' => (string)$i, 'method' => 'GET', 'url' => '/chats/' . rawurlencode($id) . '/members']; }, array_keys($c), $c)]); } catch (Throwable $e) { break; }
        foreach ((array)($r['responses'] ?? []) as $x) if ((int)($x['status'] ?? 0) === 200 && isset($c[(int)$x['id']])) $o[$c[(int)$x['id']]] = (array)($x['body']['value'] ?? []);
    }
    return $o;
}
function tm_chats(int $uid, string $skip): array
{
    $m = tm_access($uid); $j = tm_api($m, 'GET', '/me/chats?$top=40&$expand=lastMessagePreview&$orderby=' . rawurlencode('lastMessagePreview/createdDateTime desc') . tm_next($skip)); $o = []; $mb = tm_members($m, (array)($j['value'] ?? []));
    foreach ((array)($j['value'] ?? []) as $x) {
        if (!empty($x['viewpoint']['isHidden'])) continue; $ns = [];
        foreach ($mb[(string)$x['id']] ?? [] as $p) if ((string)($p['userId'] ?? '') !== $m['id'] && ($n = trim((string)($p['displayName'] ?? '')) ?: (string)($p['email'] ?? '')) !== '') $ns[] = $n;
        $l = (array)($x['lastMessagePreview'] ?? []); $fr = (array)($l['from']['user'] ?? $l['from']['application'] ?? []); $me = $m['id'] !== '' && (string)($fr['id'] ?? '') === $m['id']; $d = (string)($l['createdDateTime'] ?? ''); $rd = (string)($x['viewpoint']['lastMessageReadDateTime'] ?? '');
        $b = !empty($l['isDeleted']) ? t('حُذفت هذه الرسالة.') : tm_plain((string)($l['body']['content'] ?? '')); $k = (string)($x['chatType'] ?? '');
        $o[] = ['id' => (string)$x['id'], 'k' => $k === 'meeting' ? 'meeting' : ($k === 'oneOnOne' ? 'one' : 'group'), 'n' => trim((string)($x['topic'] ?? '')) ?: ($ns ? implode('، ', array_slice($ns, 0, 3)) . (count($ns) > 3 ? ' +' . (count($ns) - 3) : '') : ($k === 'oneOnOne' && !$me && !empty($fr['displayName']) ? (string)$fr['displayName'] : t('محادثة بلا اسم'))),
            'p' => mb_substr($b !== '' ? $b : ($d !== '' ? t('رسالة بلا نص') : ''), 0, 160), 'w' => $me ? t('أنت') : ($k === 'oneOnOne' ? '' : (string)($fr['displayName'] ?? '')), 'd' => $d !== '' ? fmt_date($d, 'd/m/Y') : '', 't' => $d !== '' ? fmt_date($d, 'h:i A') : '', 'u' => $d !== '' && !$me && (!$rd || strtotime($rd) < strtotime($d)), 'l' => tm_link((string)($x['webUrl'] ?? ''))];
    }
    return ['items' => $o, 'next' => tm_skip($j), 'today' => fmt_date(gmdate('Y-m-d\TH:i:s\Z'), 'd/m/Y')];
}
function tm_msg(array $x, string $me): ?array
{
    if (($x['messageType'] ?? 'message') !== 'message') return null; $fr = (array)($x['from']['user'] ?? $x['from']['application'] ?? $x['from']['device'] ?? []); $b = (string)($x['body']['content'] ?? ''); $d = (string)($x['createdDateTime'] ?? '');
    $html = strtolower((string)($x['body']['contentType'] ?? '')) === 'html'; $at = [];
    foreach ((array)($x['attachments'] ?? []) as $a) { $c = (string)($a['contentType'] ?? ''); if ($c === 'messageReference') { $q = json_decode((string)($a['content'] ?? ''), true) ?: []; $at[] = ['q' => mb_substr(trim((string)($q['messagePreview'] ?? '')), 0, 200), 'n' => (string)($q['messageSender']['user']['displayName'] ?? ''), 'u' => '']; } else $at[] = ['q' => '', 'n' => trim((string)($a['name'] ?? '')) ?: t('بطاقة'), 'u' => $c === 'reference' ? tm_link((string)($a['contentUrl'] ?? '')) : '']; }
    return ['id' => (string)($x['id'] ?? ''), 'n' => (string)($fr['displayName'] ?? '') ?: t('مستخدم غير معروف'), 'me' => $me !== '' && (string)($fr['id'] ?? '') === $me, 'd' => fmt_date($d, 'd/m/Y'), 't' => fmt_date($d, 'h:i A'), 'x' => !empty($x['deletedDateTime']), 'e' => !empty($x['lastEditedDateTime']),
        'b' => $html ? mi_html_out($b) : nl2br(e($b), false), 'im' => $html ? preg_match_all('/<img\b/i', $b) : 0, 'at' => $at];
}
function tm_messages(int $uid, string $id, string $skip): array
{
    if (!preg_match(TM_ID, $id)) throw new RuntimeException(t('لم نجد هذه المحادثة. ربما غادرتها أو حُذفت.')); $m = tm_access($uid);
    $j = tm_api($m, 'GET', '/chats/' . rawurlencode($id) . '/messages?$top=40' . tm_next($skip)); $o = [];
    foreach ((array)($j['value'] ?? []) as $x) if ($r = tm_msg((array)$x, $m['id'])) $o[] = $r;
    return ['items' => array_reverse($o), 'next' => tm_skip($j)];
}
function tm_send(int $uid, string $id, string $text): ?array
{
    $text = trim(str_replace("\r", '', mb_scrub($text, 'UTF-8'))); if (!preg_match(TM_ID, $id)) throw new RuntimeException(t('لم نجد هذه المحادثة. ربما غادرتها أو حُذفت.')); if ($text === '') throw new RuntimeException(t('اكتب نص الرسالة.')); if (mb_strlen($text) > 8000) throw new RuntimeException(t('نص الرسالة طويل جدًا.'));
    $m = tm_access($uid); return tm_msg(tm_api($m, 'POST', '/chats/' . rawurlencode($id) . '/messages', ['body' => ['contentType' => 'text', 'content' => $text]]), $m['id']);
}
