<?php
/** واتساب الشخصي: صندوق واتساب المستخدم المربوط من «حسابي» فقط */
$GLOBALS['wa_mine'] = (int)(current_user()['id'] ?? 0);
require __DIR__ . '/admin_wa.php';
