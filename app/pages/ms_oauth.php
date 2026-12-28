<?php
/** رجوع تسجيل الدخول بحساب Microsoft: يحفظ ربط بريد المستخدم */
$uid = (int)(current_user()['id'] ?? 0);
if (!$uid) redirect(url('login'));
if (($_GET['state'] ?? '') === 'teams') { if (empty($_GET['error'])) flash('info', t('عدت من صفحة موافقة Microsoft. إن اكتملت الموافقة فاربط Teams الآن.')); else flash('error', t('لم تكتمل الموافقة في Microsoft. تأكد أن الحساب مسؤول في Microsoft 365.')); redirect(url('ms_teams')); }
if (isset($_GET['admin_consent']) || (($_GET['state'] ?? '') === 'copilot')) { if (empty($_GET['error'])) flash('info', t('عدت من صفحة موافقة Microsoft. إن اكتملت الموافقة ففعّل Copilot الآن.')); else flash('error', t('لم تكتمل الموافقة في Microsoft. تأكد أن الحساب مسؤول في Microsoft 365.')); redirect(url('ms_copilot')); } // رابط المسؤول: لا يغيّر شيئًا هنا
$cop = !empty($_SESSION['ms_cop']); unset($_SESSION['ms_cop']); // بدأ الربط من صفحة Copilot: نعود إليها ونفعّله بالربط نفسه
$od = !empty($_SESSION['ms_od']); unset($_SESSION['ms_od']); $tm = min(3, (int)($_SESSION['ms_tm'] ?? 0)); unset($_SESSION['ms_tm']); $stUid = (int)($_SESSION['ms_oauth_uid'] ?? 0); $oWs = (int)($_SESSION['ms_oauth_ws'] ?? 0); $share = !empty($_SESSION['ms_oauth_share']); unset($_SESSION['ms_oauth_uid'], $_SESSION['ms_oauth_ws'], $_SESSION['ms_oauth_share']); $via = $share ? (string)($_SESSION['ms_oauth_via'] ?? '') : ''; unset($_SESSION['ms_oauth_via']); $back = $share ? url('connectors') . '#microsoft' : ($od ? url('ms_drive', ['done' => 1]) : ($tm ? url('ms_teams') : ($cop ? url('ms_copilot') : url('account')))); // الشركة التي بدأ منها الربط، ولو فُتحت غيرها أثناءه
if (!empty($_SESSION['impersonator'])) { flash('error', t('هذا الإجراء غير متاح أثناء الدخول بحساب مستخدم آخر.')); redirect(url('account')); }
if (!empty($_GET['error'])) { unset($_SESSION['ms_oauth_state']); flash('error', preg_match('/AADSTS(90094|90095|65001|50105)|admin/i', (string)($_GET['error_description'] ?? '')) ? t('شركتك تشترط موافقة مسؤول Microsoft 365. اطلب منه الموافقة على التطبيق ثم أعد المحاولة.') : t('لم يكتمل الربط: أُلغي الطلب أو رفضته Microsoft.')); redirect($back); } // نص الرابط لا يُعرض للمستخدم
$st = (string)($_GET['state'] ?? ''); $ok = $st !== '' && hash_equals((string)($_SESSION['ms_oauth_state'] ?? ''), $st); unset($_SESSION['ms_oauth_state']);
if (!$ok || $stUid !== $uid || empty($_GET['code'])) { flash('error', t('انتهت صلاحية طلب الربط. حاول مجددًا.')); redirect($back); }
if ($share && ((int)ws('id') !== $oWs || !can('integrations.manage'))) { flash('error', t('تغيّرت الشركة المفتوحة أو صلاحيتك أثناء الربط. افتح شركتك ثم حاول مجددًا.')); redirect($back); }
if ($od) { try { od_save($uid, uc_ms_token(['grant_type' => 'authorization_code', 'code' => (string)$_GET['code'], 'scope' => od_scope()], $oWs), $oWs); } catch (Throwable $e) { flash('error', $e->getMessage()); } redirect($back); }
if ($tm) { try { tm_save($uid, uc_ms_token(['grant_type' => 'authorization_code', 'code' => (string)$_GET['code'], 'scope' => tm_scope($tm)], $oWs), $oWs, '', $tm); flash('success', t('تم ربط Teams.')); } catch (Throwable $e) { flash('error', $e->getMessage()); } redirect($back); }
try { $m = uc_ms_save($share ? uc_shared_id($oWs) : $uid, uc_ms_token(['grant_type' => 'authorization_code', 'code' => (string)$_GET['code']] + ($via !== '' ? ['scope' => UC_MS_VIA] : []), $oWs), $oWs, $via); log_activity($share ? 'mail.share' : 'account.mail_connect', ($share ? '' : 'microsoft ') . $m['email']); flash('success', $share ? t('أصبح %s متاحًا لكل أعضاء الشركة.', $m['email']) : t('تم ربط بريدك %s ✓', $m['email'])); }
catch (Throwable $e) { flash('error', $e->getMessage()); }
if ($cop && !$share && !empty($m['email'])) { try { mc_on($uid, (string)$m['email']); } catch (Throwable $e) {} } // إن نقصت موافقة المسؤول فالصفحة توضح الخطوة
redirect($back);
