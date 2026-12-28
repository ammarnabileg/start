<?php
/** رجوع تسجيل الدخول بحساب Microsoft: يحفظ ربط بريد المستخدم */
$uid = (int)(current_user()['id'] ?? 0);
if (!$uid) redirect(url('login'));
if (isset($_GET['admin_consent']) || (($_GET['state'] ?? '') === 'copilot')) { if (empty($_GET['error'])) flash('info', t('عدت من صفحة موافقة Microsoft. إن اكتملت الموافقة فاربط حسابك الآن.')); else flash('error', t('لم تكتمل الموافقة في Microsoft. تأكد أن الحساب مسؤول في Microsoft 365.')); redirect(url('ms_copilot')); } // رابط المسؤول: لا يغيّر شيئًا هنا
if (is_string($_GET['state'] ?? null) && !empty($_SESSION['ms_cop']['st']) && hash_equals((string)$_SESSION['ms_cop']['st'], $_GET['state'])) {
    if (!empty($_SESSION['impersonator'])) { unset($_SESSION['ms_cop']); flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.')); redirect(url('dashboard')); }
    $er = mc_callback($uid, $_GET); flash($er === '' ? 'success' : 'error', $er === '' ? t('رُبط حسابك بـ Copilot. اكتب سؤالك الأول.') : $er); redirect(url('ms_copilot'));
}
$stUid = (int)($_SESSION['ms_oauth_uid'] ?? 0); $oWs = (int)($_SESSION['ms_oauth_ws'] ?? 0); $share = !empty($_SESSION['ms_oauth_share']); unset($_SESSION['ms_oauth_uid'], $_SESSION['ms_oauth_ws'], $_SESSION['ms_oauth_share']); $via = $share ? (string)($_SESSION['ms_oauth_via'] ?? '') : ''; unset($_SESSION['ms_oauth_via']); $back = $share ? url('connectors') . '#microsoft' : url('account'); // الشركة التي بدأ منها الربط، ولو فُتحت غيرها أثناءه
if (!empty($_SESSION['impersonator'])) { flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.')); redirect(url('account')); }
if (!empty($_GET['error'])) { unset($_SESSION['ms_oauth_state']); flash('error', preg_match('/AADSTS(90094|90095|65001|50105)|admin/i', (string)($_GET['error_description'] ?? '')) ? t('شركتك تشترط موافقة مسؤول Microsoft 365. اطلب منه الموافقة على التطبيق ثم أعد المحاولة.') : t('لم يكتمل الربط: أُلغي الطلب أو رفضته Microsoft.')); redirect($back); } // نص الرابط لا يُعرض للمستخدم
$st = (string)($_GET['state'] ?? ''); $ok = $st !== '' && hash_equals((string)($_SESSION['ms_oauth_state'] ?? ''), $st); unset($_SESSION['ms_oauth_state']);
if (!$ok || $stUid !== $uid || empty($_GET['code'])) { flash('error', t('انتهت صلاحية طلب الربط. حاول مجددًا.')); redirect($back); }
if ($share && ((int)ws('id') !== $oWs || !can('integrations.manage'))) { flash('error', t('تغيّرت الشركة المفتوحة أو صلاحيتك أثناء الربط. افتح شركتك ثم حاول مجددًا.')); redirect($back); }
try { $m = uc_ms_save($share ? uc_shared_id($oWs) : $uid, uc_ms_token(['grant_type' => 'authorization_code', 'code' => (string)$_GET['code']] + ($via !== '' ? ['scope' => UC_MS_VIA] : []), $oWs), $oWs, $via); log_activity($share ? 'mail.share' : 'account.mail_connect', ($share ? '' : 'microsoft ') . $m['email']); flash('success', $share ? t('أصبح %s متاحًا لكل أعضاء الشركة.', $m['email']) : t('تم ربط بريدك %s ✓', $m['email'])); }
catch (Throwable $e) { flash('error', $e->getMessage()); }
redirect($back);
