<?php
/** رجوع تسجيل الدخول بحساب Microsoft: يحفظ ربط بريد المستخدم */
$uid = (int)(current_user()['id'] ?? 0);
if (!$uid) redirect(url('login'));
$stUid = (int)($_SESSION['ms_oauth_uid'] ?? 0); $oWs = (int)($_SESSION['ms_oauth_ws'] ?? 0); unset($_SESSION['ms_oauth_uid'], $_SESSION['ms_oauth_ws']); // الشركة التي بدأ منها الربط، ولو فُتحت غيرها أثناءه
if (!empty($_SESSION['impersonator'])) { flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.')); redirect(url('account')); }
if (!empty($_GET['error'])) { unset($_SESSION['ms_oauth_state']); flash('error', preg_match('/AADSTS(90094|90095|65001|50105)|admin/i', (string)($_GET['error_description'] ?? '')) ? t('شركتك تشترط موافقة مسؤول Microsoft 365. اطلب منه الموافقة على التطبيق ثم أعد المحاولة.') : t('لم يكتمل الربط: أُلغي الطلب أو رفضته Microsoft.')); redirect(url('account')); } // نص الرابط لا يُعرض للمستخدم
$st = (string)($_GET['state'] ?? ''); $ok = $st !== '' && hash_equals((string)($_SESSION['ms_oauth_state'] ?? ''), $st); unset($_SESSION['ms_oauth_state']);
if (!$ok || $stUid !== $uid || empty($_GET['code'])) { flash('error', t('انتهت صلاحية طلب الربط. حاول مجددًا.')); redirect(url('account')); }
try { $m = uc_ms_save($uid, uc_ms_token(['grant_type' => 'authorization_code', 'code' => (string)$_GET['code']], $oWs), $oWs); log_activity('account.mail_connect', 'microsoft ' . $m['email']); flash('success', t('تم ربط بريدك %s ✓', $m['email'])); }
catch (Throwable $e) { flash('error', $e->getMessage()); }
redirect(url('account'));
