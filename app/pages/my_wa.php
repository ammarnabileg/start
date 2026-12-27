<?php
/** واتساب الشخصي: صندوق واتساب المستخدم المربوط من «حسابي» فقط */
if (!empty($_SESSION['impersonator'])) { flash('error', t('محادثات واتساب الشخصية لا تُفتح أثناء الدخول بحساب شخص آخر.')); redirect(url('dashboard')); }
$GLOBALS['wa_mine'] = (int)(current_user()['id'] ?? 0);
if (!$GLOBALS['wa_mine']) redirect(url('login')); // بلا رقم مستخدم تتحول الصفحة إلى صندوق المنصة
require __DIR__ . '/admin_wa.php';
