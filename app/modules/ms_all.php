<?php
/** طلب واحد يشمل كل صلاحيات Microsoft التي تستخدمها المنصة، بدل طلب منفصل لكل ميزة. كلها Delegated: لا يصل العضو إلا إلى ما تتيحه له Microsoft أصلًا */
function msa_perms(): array { return array_values(array_unique(array_merge(['User.Read', 'Mail.Send', 'Mail.Read'], [MG_SCOPE['mail'], MG_SCOPE['cal']], tm_perms(3), OD_PERMS, MC_PERMS, ['Mail.Read.Shared', 'Mail.Send.Shared']))); }
/** رابط المسؤول وحده يضيف إذن رد الإجازة وجهات الاتصال: لو أُضيف إلى طلب العضو لتوقف «تفعيل كل المزايا» عند من وافق مسؤوله على القائمة السابقة */
function msa_admin_perms(): array { return array_merge(msa_perms(), [MG_SCOPE['set'], MG_SCOPE['con'], TF_PERM, OD_WRITE]); }
function msa_scope(): string { return 'offline_access openid email ' . implode(' ', msa_perms()); }
/** رابط موافقة المسؤول مرة واحدة للشركة كلها. لا يحمل أي سر. $st: الصفحة التي يعود إليها */
function msa_admin_url(string $st = 'all'): string
{
    $c = uc_ms_cfg();
    return 'https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/v2.0/adminconsent?' . http_build_query(['client_id' => $c['id'], 'scope' => implode(' ', array_map(function ($p) { return 'https://graph.microsoft.com/' . $p; }, msa_admin_perms())), 'redirect_uri' => uc_ms_redirect(), 'state' => $st]);
}
/** نص جاهز يرسله العضو إلى المسؤول */
function msa_note(): string
{
    return t('مرحبًا،') . "\n\n" . t('نحتاج موافقتك مرة واحدة على صلاحيات Microsoft 365 لمنصة %s التي تستخدمها شركتنا.', (string)setting('site_name', 'ungiz.com')) . "\n\n1. " . t('افتح الرابط أدناه بحساب مسؤول Microsoft 365.') . "\n2. " . t('راجع الصلاحيات ثم اضغط Accept.') . "\n\n" . msa_admin_url() . "\n\n" . t('تشمل الموافقة: قراءة البريد وإرساله ونقله وحذفه، وضبط رد الإجازة، وتعديل التقويم، وقراءة جهات الاتصال، وقراءة محادثات Teams وقنواته والإرسال فيها، وقراءة ملفات OneDrive وتعديلها، وقراءة ملفات SharePoint ونصوص الاجتماعات، وCopilot. كل موظف يصل فقط إلى ما تسمح له به Microsoft أصلًا، وبعد أن يربط حسابه بنفسه.') . "\n" . t('بعد الموافقة تعود الصفحة إلى المنصة، ويمكنك إغلاقها.');
}
/** حالة كل ميزة للعضو: [الاسم، الأيقونة، مفعّلة] */
function msa_state(int $uid): array
{
    $tm = tm_get($uid); $rd = array_filter(mc_boxes($uid), function ($m) { return stripos((string)($m['scope'] ?? ''), 'Mail.Read') !== false; }); // شرط صفحة البريد نفسه
    return ['mail' => [t('قراءة البريد وإرساله'), 'mail', (bool)$rd], 'manage' => [t('نقل الرسائل وحذفها'), 'folder', (bool)mg_all($uid, 'mail')], 'cal' => [t('المواعيد والاجتماعات'), 'calendar', (bool)($tm ? mg_get($uid, 'cal', (string)($tm['email'] ?? '')) : mg_all($uid, 'cal'))],
        'teams' => [t('محادثات Teams وقنواته'), 'chat', (int)($tm['lvl'] ?? 0) > 2], 'drive' => [t('ملفات OneDrive'), 'file', (bool)od_get($uid)], 'copilot' => ['Microsoft Copilot', 'spark', (bool)mc_get($uid)]];
}
/** يفعّل كل المزايا من رمز واحد. تعثّر ميزة لا يوقف غيرها. يعيد مفاتيح ما لم يكتمل */
function msa_apply(int $uid, array $tok, int $wid, string $refresh = '', string $em = ''): array
{
    $GLOBALS['msa_other'] = [];
    if (empty($tok['refresh_token']) && $refresh !== '') $tok['refresh_token'] = $refresh; $bad = [];
    $try = function (string $k, callable $f) use (&$bad) { try { $f(); } catch (Throwable $e) { $bad[] = $k; error_log('ms_all ' . $k . ': ' . get_class($e) . ' ' . (int)$e->getCode()); } }; // بلا نص الرد
    if ($em === '') { $m = uc_ms_save($uid, $tok, $wid); $em = (string)$m['email']; log_activity('account.mail_connect', 'microsoft ' . $em); }
    $rf = (string)($tok['refresh_token'] ?? '');
    $own = function (?array $x) use ($em): bool { return !$x || mb_strtolower((string)($x['email'] ?? '')) === mb_strtolower($em); }; // ميزة مربوطة بحساب آخر تبقى على حسابها
    $try('manage', function () use ($uid, $em, $tok, $wid, $rf) { mg_save($uid, 'mail', $em, $tok, $wid, $rf); });
    foreach (['teams' => tm_get($uid), 'drive' => od_get($uid), 'copilot' => mc_get($uid)] as $k => $x) if (!$own($x)) $GLOBALS['msa_other'][$k] = (string)$x['email'];
    if (isset($GLOBALS['msa_other']['teams']) && !mg_get($uid, 'cal', $GLOBALS['msa_other']['teams'])) $GLOBALS['msa_other']['cal'] = $GLOBALS['msa_other']['teams'];
    $tmO = $own(tm_get($uid)); // إذن التقويم يتبع حساب Teams
    if ($tmO) $try('teams', function () use ($uid, $tok, $wid, $rf) { tm_save($uid, $tok, $wid, $rf, 3); if ((int)(tm_get($uid)['lvl'] ?? 0) < 3) throw new MailException('partial'); });
    if ($tmO) $try('cal', function () use ($uid, $em, $tok, $wid, $rf) { mg_save($uid, 'cal', $em, $tok, $wid, $rf); });
    if ($own(od_get($uid))) $try('drive', function () use ($uid, $tok, $wid, $rf) { od_save($uid, $tok, $wid, $rf); });
    if ($own(mc_get($uid))) $try('copilot', function () use ($uid, $em) { mc_on($uid, $em); });
    return $bad;
}
/** [الرابط الذي يجب فتحه أو ''، ما لم يكتمل]. إن سبقت الموافقة يتم كل شيء دون صفحة Microsoft */
function msa_on(int $uid): array
{
    $w = ms_home($uid); if (!$w) throw new MailException(t('لم تفعّل شركتك تكامل Microsoft بعد.'));
    $b = null; foreach (mc_boxes($uid) as $x) if ((int)($x['ws'] ?? 0) === $w) { $b = $x; break; }
    if ($b) { $tk = null; try { $tk = sess_free(function () use ($b) { return uc_ms_token(['grant_type' => 'refresh_token', 'refresh_token' => $b['refresh'], 'scope' => msa_scope()], (int)$b['ws']); }); } catch (Throwable $e) {}
        if ($tk) { uc_mail_put($uid, ['access' => $tk['access_token'], 'refresh' => (string)($tk['refresh_token'] ?? $b['refresh']), 'exp' => time() + (int)($tk['expires_in'] ?? 3600) - 120, 'scope' => (string)($tk['scope'] ?? msa_scope())] + $b); return ['', msa_apply($uid, $tk, (int)$b['ws'], (string)$b['refresh'], (string)$b['email'])]; } }
    uc_ms_auth_url($uid); $_SESSION['ms_all'] = 1; $_SESSION['ms_oauth_ws'] = $w; $c = uc_ms_cfg($w);
    return ['https://login.microsoftonline.com/' . rawurlencode($c['tenant']) . '/oauth2/v2.0/authorize?' . http_build_query(['client_id' => $c['id'], 'response_type' => 'code', 'redirect_uri' => uc_ms_redirect(), 'response_mode' => 'query', 'scope' => msa_scope(), 'state' => $_SESSION['ms_oauth_state']] + ($b ? ['login_hint' => (string)$b['email']] : ['prompt' => 'select_account'])), []];
}
function msa_say(int $uid, array $bad): string
{
    $s = msa_state($uid); $o = ''; foreach ((array)($GLOBALS['msa_other'] ?? []) as $k => $em) $o .= ' ' . ($k === 'cal' ? t('المواعيد تتبع حساب Teams المربوط، وتُفعَّل من صفحة Teams: %s.', $em) : t('على حساب آخر مربوط: %1$s (%2$s).', $s[$k][0], $em));
    if (!$bad) return ($o === '' ? t('فُعّلت كل مزايا Microsoft في حسابك.') : t('فُعّلت مزايا Microsoft لهذا الحساب.')) . $o;
    return t('تم الربط، ولم تكتمل: %s. حاول مرة أخرى، أو تأكد من رخصتك في Microsoft.', implode('، ', array_map(function ($k) use ($s) { return $s[$k][0]; }, $bad))) . $o;
}
