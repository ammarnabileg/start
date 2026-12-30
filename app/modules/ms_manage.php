<?php
/** إدارة بريد Microsoft وتقويمه: إذن منفصل يوافق عليه العضو نفسه. ربط البريد وTeams يبقى كما هو إن رفض أو ألغى الإذن.
    لا يحدث شيء تلقائيًا، ولا حذف نهائي للرسائل، ولا يُحفظ أي محتوى في المنصة. البريد المشترك غير مشمول. */
const MG_SCOPE = ['mail' => 'Mail.ReadWrite', 'cal' => 'Calendars.ReadWrite', 'set' => 'MailboxSettings.ReadWrite', 'con' => 'Contacts.Read'];
const MG_MAX = 50; const MG_NAME = ['mail' => 'Outlook Mail', 'cal' => 'Outlook Calendar', 'set' => 'Outlook Automatic replies', 'con' => 'Outlook Contacts'];

function mg_scope(string $k): string { return 'offline_access openid email User.Read ' . MG_SCOPE[$k]; }
/** كل أذون العضو من هذا النوع: البريد => الرمز */
function mg_all(int $uid, string $k): array { $m = json_decode((string)decrypt_secret((string)setting('uc_mg' . $k . '_' . $uid, '')), true); return is_array($m) ? $m : []; }
function mg_get(int $uid, string $k, string $em): ?array { $m = mg_all($uid, $k)[mb_strtolower($em)] ?? null; return !empty($m['refresh']) ? $m : null; }
/** تعديل على أحدث نسخة، حتى لا يعيد التجديد إذنًا أُلغي أثناءه */
function mg_edit(int $uid, string $k, callable $f): void
{
    $lk = ai_lock('uc_mg' . $k, $uid, 5); if (!$lk) throw new RuntimeException(t('العملية قيد التنفيذ الآن. انتظر لحظات ثم حاول.'));
    try { unset($GLOBALS['__settings']); $n = $f(mg_all($uid, $k)); save_setting('uc_mg' . $k . '_' . $uid, $n ? encrypt_secret(json_encode($n, JSON_UNESCAPED_UNICODE)) : ''); } finally { ai_unlock('uc_mg' . $k, $uid); }
}
function mg_off(int $uid, string $k, string $em): void { if (!mg_get($uid, $k, $em)) return; mg_edit($uid, $k, function ($l) use ($em) { unset($l[mb_strtolower($em)]); return $l; }); log_activity('account.manage_off', MG_NAME[$k]); }
/** بعد إلغاء ربط بريد: يُلغى إذن إدارته معه */
function mg_keep(int $uid, array $ems): void
{
    $ems = array_map('mb_strtolower', $ems); foreach (['mail', 'set', 'con'] as $k) if (array_diff(array_keys(mg_all($uid, $k)), $ems)) mg_edit($uid, $k, function ($l) use ($ems) { return array_intersect_key($l, array_flip($ems)); });
}
/** الحساب الذي يُدار: بريد شخصي مربوط، أو حساب Teams الذي يعرض التقويم. [البريد، رمز التجديد، الشركة] */
function mg_target(int $uid, string $k, string $em): array
{
    $m = null; if ($k === 'cal') $m = tm_get($uid); else foreach (mi_boxes($uid) as $x) if (strcasecmp((string)$x['email'], $em) === 0 && empty($x['via'])) $m = $x;
    if (!$m) throw new RuntimeException($k === 'cal' ? t('اربط Teams أولًا.') : t('إدارة الرسائل متاحة لبريدك الشخصي فقط.'));
    return [mb_strtolower((string)$m['email']), (string)$m['refresh'], (int)$m['ws']];
}
function mg_save(int $uid, string $k, string $em, array $tok, int $wid, string $refresh = ''): void
{
    $have = array_map(function ($x) { return (string)preg_replace('#^https://graph\.microsoft\.com/#', '', $x); }, preg_split('/\s+/', mb_strtolower((string)($tok['scope'] ?? ''))));
    if (!in_array(mb_strtolower(MG_SCOPE[$k]), $have, true)) throw new MailException(t('لم تمنح Microsoft هذه الصلاحية. ربطك الحالي يعمل كما كان.'));
    $me = sess_free(function () use ($tok) { return uc_ms_graph('GET', '/me?$select=id,mail,userPrincipalName', $tok['access_token']); }); $is = mb_strtolower((string)($me['mail'] ?? $me['userPrincipalName'] ?? ''));
    if ($is !== mb_strtolower($em)) throw new MailException(t('وافقت بحساب آخر. اختر الحساب %s في صفحة Microsoft.', $em));
    mg_edit($uid, $k, function ($l) use ($em, $tok, $wid, $refresh, $k) { if ($k === 'cal') $l = []; /* حساب Teams واحد: لا يبقى إذن لحساب سابق */ $l[mb_strtolower($em)] = ['ws' => $wid, 'access' => $tok['access_token'], 'refresh' => (string)($tok['refresh_token'] ?? $refresh), 'exp' => time() + (int)($tok['expires_in'] ?? 3600) - 120]; return $l; });
    log_activity('account.manage_on', MG_NAME[$k]);
}
/** '' = تم بموافقة سابقة، وإلا رابط Microsoft الذي يجب فتحه */
function mg_on(int $uid, string $k, string $em): string
{
    [$em, $rf, $wid] = mg_target($uid, $k, $em); $c = uc_ms_cfg($wid); /* الحساب الشخصي يبقى على تطبيق الشركة التي رُبط منها، أيًّا كانت الشركة المفتوحة الآن */ if ($c['id'] === '' || $c['tenant'] === '' || $c['secret'] === '') throw new RuntimeException(t('لم تفعّل شركتك تكامل Microsoft بعد.'));
    try { $tk = sess_free(function () use ($rf, $k, $wid) { return uc_ms_token(['grant_type' => 'refresh_token', 'refresh_token' => $rf, 'scope' => mg_scope($k)], $wid); }); mg_save($uid, $k, $em, $tk, $wid, $rf); return ''; } catch (Throwable $e) {}
    uc_ms_auth_url($uid); $_SESSION['ms_mg'] = [$k, $em]; $_SESSION['ms_oauth_ws'] = $wid;
    return 'https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/oauth2/v2.0/authorize?' . http_build_query(['client_id' => $c['id'], 'response_type' => 'code', 'redirect_uri' => uc_ms_redirect(), 'response_mode' => 'query', 'scope' => mg_scope($k), 'state' => $_SESSION['ms_oauth_state'], 'login_hint' => $em]);
}
function mg_access(int $uid, string $k, string $em): string
{
    $m = mg_get($uid, $k, $em); if (!$m) throw new RuntimeException($k === 'mail' ? t('فعّل إدارة الرسائل أولًا.') : t('فعّل إدارة المواعيد أولًا.'), 402);
    if ((int)$m['exp'] > time()) return $m['access'];
    try { $t = uc_ms_token(['grant_type' => 'refresh_token', 'refresh_token' => $m['refresh'], 'scope' => mg_scope($k)], (int)$m['ws']); }
    catch (Throwable $e) { if (($w = uc_ms_why($e)) !== '') throw new RuntimeException($w); if (preg_match('/invalid_grant|AADSTS(?!700016)(50|65|70)\d{3,4}\b/', $e->getMessage())) { mg_off($uid, $k, $em); throw new RuntimeException(t('انتهى هذا الإذن. حدّث الصفحة ثم فعّله من جديد.'), 402); } throw new RuntimeException(t('تعذّر الاتصال بخوادم Microsoft. حاول مرة أخرى.')); }
    mg_edit($uid, $k, function ($l) use ($em, $t) { $e = mb_strtolower($em); if (isset($l[$e])) $l[$e] = ['access' => $t['access_token'], 'refresh' => $t['refresh_token'] ?? $l[$e]['refresh'], 'exp' => time() + (int)($t['expires_in'] ?? 3600) - 120] + $l[$e]; return $l; });
    return $t['access_token'];
}
function mg_err(int $c, string $k): RuntimeException
{
    if ($c === 401) return new RuntimeException(t('انتهى هذا الإذن. حدّث الصفحة ثم فعّله من جديد.'), 402);
    if ($c === 403) return new RuntimeException(t('رفضت Microsoft هذا الإجراء على حسابك.'));
    if ($c === 404) return new RuntimeException($k === 'mail' ? t('لم نجد هذه الرسالة. ربما نُقلت أو حُذفت.') : t('لم نجد هذا الموعد. ربما أُلغي أو حُذف.'));
    if ($c === 429) return new RuntimeException(t('طلبات كثيرة على Microsoft. انتظر دقيقة ثم حاول مرة أخرى.'));
    if ($c === 0 || $c >= 500) return new RuntimeException(t('انقطع الاتصال، وقد يكون الإجراء تم. حدّث الصفحة قبل أن تعيده.'), 1);
    return new RuntimeException(t('تعذّر تنفيذ الإجراء. حاول مرة أخرى.'));
}
function mg_api(string $tok, string $k, string $method, string $path, ?array $body = null): array
{
    try { return uc_ms_graph($method, $path, $tok, $body); }
    catch (Throwable $e) { $c = preg_match('/^Microsoft (\d+)/', $e->getMessage(), $m) ? (int)$m[1] : -1; error_log('ms_manage: ' . $method . ' ' . $c); throw mg_err($c, $k); } // الرقم فقط، بلا محتوى
}

/* ---------- البريد ---------- */
/** طلبات متعددة، 4 في كل مرة لأن Microsoft لا تنفّذ أكثر منها معًا على الصندوق الواحد. [المفتاح => [الحالة، الرد]] */
function mg_batch(string $tok, array $rq): array
{
    $o = []; foreach (array_chunk($rq, 4, true) as $c) {
        $l = []; foreach ($c as $i => $r) $l[] = ['id' => (string)$i, 'method' => $r[0], 'url' => $r[1]] + (isset($r[2]) ? ['headers' => ['Content-Type' => 'application/json'], 'body' => $r[2]] : []);
        try { foreach ((array)(uc_ms_graph('POST', '/$batch', $tok, ['requests' => $l])['responses'] ?? []) as $x) $o[$x['id']] = [(int)($x['status'] ?? 0), (array)($x['body'] ?? [])]; }
        catch (Throwable $e) { $s = preg_match('/^Microsoft (\d+)/', $e->getMessage(), $m) ? (int)$m[1] : 0; foreach ($c as $i => $r) $o[$i] = [$s, []]; if ($s !== 0 && $s < 500) break; }
    }
    foreach ($rq as $i => $r) $o += [$i => [429, []]]; return $o;
}
function mg_mail(int $uid, array $bx, array $p): array
{
    if ($bx['sh']) throw new RuntimeException(t('إدارة الرسائل متاحة لبريدك الشخصي فقط.')); mg_target($uid, 'mail', $bx['em']);
    $op = is_string($p['op'] ?? null) ? $p['op'] : ''; $in = json_decode(is_string($p['ids'] ?? null) ? $p['ids'] : '', true); $ids = []; $ok = function ($v) { return is_string($v) && preg_match(MI_IDRX, $v); };
    foreach (is_array($in) ? $in : [] as $x) { $i = $op === 'undo' ? ($x['id'] ?? null) : $x; if (!$ok($i) || ($op === 'undo' && !$ok($x['from'] ?? null))) throw new RuntimeException(t('طلب غير صحيح.')); $ids[$i] = $op === 'undo' ? $x['from'] : ''; }
    if (!$ids) throw new RuntimeException(t('اختر رسالة واحدة على الأقل.')); if (count($ids) > MG_MAX) throw new RuntimeException(t('اختر %s رسالة كحد أقصى في المرة الواحدة.', MG_MAX));
    $tok = mg_access($uid, 'mail', $bx['em']); $k = array_map('strval', array_keys($ids)); $u = function (string $id, string $s = '') { return '/me/messages/' . rawurlencode($id) . $s; }; $rq = []; $from = []; $bad = 0; $code = 0; $same = 0;
    if ($op === 'read' || $op === 'unread') foreach ($k as $n => $id) $rq[$n] = ['PATCH', $u($id), ['isRead' => $op === 'read']];
    elseif ($op === 'undo') foreach ($k as $n => $id) $rq[$n] = ['POST', $u($id, '/move'), ['destinationId' => $ids[$id]]];
    elseif ($op === 'move') {
        $to = is_string($p['to'] ?? null) ? $p['to'] : ''; if (!in_array($to, ['inbox', 'archive', 'junkemail', 'deleteditems'], true) && !$ok($to)) throw new RuntimeException(t('اختر مجلدًا.'));
        try { $dst = (string)(mg_api($tok, 'mail', 'GET', '/me/mailFolders/' . rawurlencode($to) . '?$select=id')['id'] ?? ''); } catch (RuntimeException $e) { throw strpos($e->getMessage(), t('لم نجد هذه الرسالة. ربما نُقلت أو حُذفت.')) === 0 ? new RuntimeException(t('لا يوجد هذا المجلد في بريدك.')) : $e; }
        $g = []; foreach ($k as $n => $id) $g[$n] = ['GET', $u($id, '?$select=id,parentFolderId')];
        foreach (mg_batch($tok, $g) as $n => $r) { if ($r[0] !== 200) { $bad++; $code = $code ?: $r[0]; continue; } $f = (string)($r[1]['parentFolderId'] ?? ''); if ($f === '' || $f === $dst) { $same++; continue; } $from[$n] = $f; $rq[$n] = ['POST', $u($k[$n], '/move'), ['destinationId' => $dst]]; } // المجلد الأصلي يلزم للتراجع
        if (!$rq && $same) throw new RuntimeException($to === 'deleteditems' ? t('الرسائل في المحذوفات بالفعل. الحذف النهائي من Outlook فقط.') : t('الرسائل في هذا المجلد بالفعل.'));
    } else throw new RuntimeException(t('طلب غير صحيح.'));
    $done = []; foreach (mg_batch($tok, $rq) as $n => $r) { if ($r[0] >= 200 && $r[0] < 300) $done[] = ['id' => (string)($r[1]['id'] ?? $k[$n]), 'old' => $k[$n], 'from' => $from[$n] ?? '']; else { $bad++; $code = $code ?: $r[0]; } }
    if (!$done) throw mg_err($code, 'mail'); return ['done' => $done, 'bad' => $bad];
}
/** مجلدات العضو التي أنشأها بنفسه. المجلدات الثابتة لها أسماؤها في الواجهة */
function mg_folders(int $uid, string $em): array
{
    mg_target($uid, 'mail', $em); $tok = mg_access($uid, 'mail', $em); $rq = []; foreach (['inbox', 'archive', 'junkemail', 'deleteditems', 'drafts', 'sentitems', 'outbox', 'conversationhistory'] as $f) $rq[$f] = ['GET', '/me/mailFolders/' . $f . '?$select=id']; $no = [];
    foreach (mg_batch($tok, $rq) as $r) if (!empty($r[1]['id'])) $no[(string)$r[1]['id']] = 1;
    $o = []; foreach ((array)(mg_api($tok, 'mail', 'GET', '/me/mailFolders?$top=100&$select=id,displayName')['value'] ?? []) as $f) if (!isset($no[(string)$f['id']])) $o[] = ['i' => (string)$f['id'], 'n' => mb_substr((string)$f['displayName'], 0, 80)];
    return ['items' => $o];
}

/* ---------- التقويم ---------- */
function mg_time(string $v, bool $day): DateTime
{
    $d = DateTime::createFromFormat($day ? '!Y-m-d' : '!Y-m-d\TH:i', $v, $day ? new DateTimeZone('UTC') : new DateTimeZone(site_timezone()));
    if (!$d || $d->format($day ? 'Y-m-d' : 'Y-m-d\TH:i') !== $v) throw new RuntimeException(t('اختر تاريخًا صحيحًا.')); return $d->setTimezone(new DateTimeZone('UTC'));
}
/** الموعد كما هو عند Microsoft. التعديل والإلغاء للمنظم وحده */
function mg_event(string $tok, string $id): array
{
    if (!preg_match(MI_IDRX, $id)) throw new RuntimeException(t('لم نجد هذا الموعد. ربما أُلغي أو حُذف.'));
    $x = mg_api($tok, 'cal', 'GET', '/me/events/' . rawurlencode($id) . '?$select=id,subject,start,end,isAllDay,location,attendees,isOrganizer,isOnlineMeeting,isCancelled,type,changeKey');
    if (empty($x['isOrganizer'])) throw new RuntimeException(t('هذا الموعد نظّمه شخص آخر. لا يعدّله أو يلغيه إلا منظمه.')); if (!empty($x['isCancelled'])) throw new RuntimeException(t('أُلغي هذا الموعد من قبل.')); return $x;
}
function mg_guests(array $x, string $me): array { $o = []; foreach ((array)($x['attendees'] ?? []) as $a) { $e = mb_strtolower(trim((string)($a['emailAddress']['address'] ?? ''))); if ($e !== '' && $e !== mb_strtolower($me)) $o[$e] = $a; } return $o; }
function mg_ev_open(int $uid, string $id): array
{
    $em = mg_target($uid, 'cal', '')[0]; $x = mg_event(mg_access($uid, 'cal', $em), $id); $al = !empty($x['isAllDay']); $a = substr((string)$x['start']['dateTime'], 0, 19); $b = substr((string)$x['end']['dateTime'], 0, 19);
    return ['v' => ['id' => (string)$x['id'], 'ck' => (string)($x['changeKey'] ?? ''), 'n' => (string)($x['subject'] ?? ''), 'all' => $al, 'a' => $al ? substr($a, 0, 10) : fmt_date($a . 'Z', 'Y-m-d\TH:i'), 'b' => $al ? gmdate('Y-m-d', strtotime($b . 'Z') - 86400) : fmt_date($b . 'Z', 'Y-m-d\TH:i'), 'p' => (string)($x['location']['displayName'] ?? ''), 'g' => array_keys(mg_guests($x, $em)), 'on' => !empty($x['isOnlineMeeting']), 'rep' => in_array($x['type'] ?? '', ['occurrence', 'exception'], true)]];
}
function mg_ev_save(int $uid, array $p): array
{
    $g = function (string $k) use ($p): string { return is_string($p[$k] ?? null) ? trim($p[$k]) : ''; }; $em = mg_target($uid, 'cal', '')[0]; $tok = mg_access($uid, 'cal', $em); $id = $g('id');
    $n = (string)preg_replace('/\s+/u', ' ', $g('title')); if ($n === '') throw new RuntimeException(t('اكتب عنوان الموعد.')); if (mb_strlen($n) > 200) throw new RuntimeException(t('عنوان الموعد طويل جدًا.'));
    $al = $g('all') === '1'; $a = mg_time($g('from'), $al); $b = mg_time($g('to'), $al); if ($al) $b->modify('+1 day'); if ($b <= $a) throw new RuntimeException(t('نهاية الموعد يجب أن تكون بعد بدايته.')); if ($b->getTimestamp() - $a->getTimestamp() > 31 * 86400) throw new RuntimeException(t('مدة الموعد 31 يومًا كحد أقصى.'));
    $pl = mb_substr($g('place'), 0, 200); $to = array_values(array_filter(mi_addrs($g('to_mail')), function ($x) use ($em) { return strcasecmp($x, $em) !== 0; })); if (count($to) > 50) throw new RuntimeException(t('الحد الأقصى 50 مدعوًا.'));
    $dt = function (DateTime $d): array { return ['dateTime' => $d->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC']; }; $at = function (string $e): array { return ['emailAddress' => ['address' => $e], 'type' => 'required']; };
    if ($id === '') {
        $nc = $g('nonce'); if (!preg_match('/^[a-z0-9]{12,40}$/', $nc)) throw new RuntimeException(t('طلب غير صحيح.')); if ($b->getTimestamp() < time()) throw new RuntimeException(t('انتهى هذا الوقت. اختر موعدًا قادمًا.'));
        $body = ['subject' => $n, 'start' => $dt($a), 'end' => $dt($b), 'isAllDay' => $al, 'transactionId' => $nc] + ($pl !== '' ? ['location' => ['displayName' => $pl]] : []) + ($to ? ['attendees' => array_map($at, $to)] : []) + ($g('online') === '1' ? ['isOnlineMeeting' => true, 'onlineMeetingProvider' => 'teamsForBusiness'] : []) + ($g('note') !== '' ? ['body' => ['contentType' => 'text', 'content' => mb_substr($g('note'), 0, 5000)]] : []);
        mg_api($tok, 'cal', 'POST', '/me/events', $body); log_activity('calendar.add', 'Outlook'); return []; // transactionId يمنع تكرار الموعد إن أُعيدت الضغطة نفسها
    }
    $x = mg_event($tok, $id); if ($g('ck') !== (string)($x['changeKey'] ?? '')) throw new RuntimeException(t('تغيّر هذا الموعد بعد أن فتحته. أغلق النافذة ثم افتحه من جديد.')); $d = [];
    if ($n !== (string)($x['subject'] ?? '')) $d['subject'] = $n; if ($pl !== (string)($x['location']['displayName'] ?? '')) $d['location'] = ['displayName' => $pl];
    if ($al !== !empty($x['isAllDay']) || $a->format('Y-m-d\TH:i') !== substr((string)$x['start']['dateTime'], 0, 16) || $b->format('Y-m-d\TH:i') !== substr((string)$x['end']['dateTime'], 0, 16)) $d += ['start' => $dt($a), 'end' => $dt($b), 'isAllDay' => $al];
    $was = mg_guests($x, $em); $now = array_map('mb_strtolower', $to); if (array_diff($now, array_keys($was)) || array_diff(array_keys($was), $now)) $d['attendees'] = array_map(function ($e) use ($was, $at) { $w = $was[mb_strtolower($e)] ?? null; return $w ? ['emailAddress' => $w['emailAddress'], 'type' => $w['type'] ?? 'required'] : $at($e); }, $to); // من كان اختياريًا أو قاعة يبقى كما هو
    if ($g('online') === '1' && empty($x['isOnlineMeeting'])) $d += ['isOnlineMeeting' => true, 'onlineMeetingProvider' => 'teamsForBusiness'];
    if (!$d) throw new RuntimeException(t('لم تغيّر شيئًا في الموعد.')); mg_api($tok, 'cal', 'PATCH', '/me/events/' . rawurlencode($id), $d); log_activity('calendar.edit', 'Outlook'); return [];
}
function mg_ev_cancel(int $uid, string $id, string $note): array
{
    $em = mg_target($uid, 'cal', '')[0]; $tok = mg_access($uid, 'cal', $em); $x = mg_event($tok, $id); $u = '/me/events/' . rawurlencode($id);
    if (mg_guests($x, $em)) mg_api($tok, 'cal', 'POST', $u . '/cancel', ['comment' => mb_substr(trim($note), 0, 1000)]); else mg_api($tok, 'cal', 'DELETE', $u); // بلا مدعوين لا توجد رسالة إلغاء
    log_activity('calendar.cancel', 'Outlook'); return [];
}
