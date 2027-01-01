<?php
/** صور الحسابات: تُحفظ مرة، وتبقى بعد انتهاء رابط المنصة، ولا يُجلب رابط غير موقّع أو من مضيف غريب */
define('UPLOADS_DIR', sys_get_temp_dir() . '/accpic' . getmypid()); mkdir(UPLOADS_DIR . '/logos', 0755, true);
$GLOBALS['net'] = 0; $GLOBALS['img'] = ''; ob_start(); $g = imagecreatetruecolor(100, 100); imagepng($g); $GLOBALS['png'] = ob_get_clean();
function app_key(): string { return 'k'; } function url($p, $a = []) { return 'index.php?' . http_build_query(['p' => $p] + $a); }
function safe_fetch($u, $o = []) { $GLOBALS['net']++; return $GLOBALS['img'] === '' ? ['err' => 'x'] : ['body' => $GLOBALS['img']]; }
function co_logo_type(string $b): string { $i = @getimagesizefromstring($b); return $i ? $i['mime'] : ''; }
function co_logo_url(string $f): string { return @filesize($f) ? 'local:' . basename($f) : ''; }
require __DIR__ . '/../modules/acc_pic.php';
$n = 0; $bad = 0; $ok = function ($c, $m) use (&$n, &$bad) { $n++; if (!$c) { $bad++; echo "FAIL $m\n"; } };
$L = 'https://media.licdn.com/dms/image/v2/abc/profile.jpg'; $live = $L . '?e=' . (time() + 9999) . '&t=a'; $dead = $L . '?e=' . (time() - 10) . '&t=a'; $A = fn($u, $id = 'a1') => acc_pic(['_id' => $id, 'profilePicture' => $u]);
$ok($A($dead) === '', 'رابط منتهٍ بلا نسخة: الحرف الأول لا صورة مكسورة'); $ok($GLOBALS['net'] === 0, 'العرض لا يتصل بالشبكة');
$ok(strpos($A($live), 'p=acc_pic') !== false, 'رابط صالح: طلب حفظ'); $GLOBALS['img'] = $GLOBALS['png']; $ok(acc_pic_save('a1', $live) !== '', 'حُفظت');
$ok(strpos($A($live), 'local:') === 0, 'تُعرض النسخة'); $ok(strpos($A($dead), 'local:') === 0, 'تبقى بعد انتهاء الرابط'); $ok(strpos($A($L . '?e=' . (time() + 5555) . '&t=b'), 'local:') === 0, 'توقيع جديد للصورة نفسها لا يعيد الجلب');
$new = 'https://media.licdn.com/dms/image/v2/xyz/p2.jpg?e=' . (time() + 9999); $ok(strpos($A($new), 'p=acc_pic') !== false, 'صورة جديدة تُجلب'); $GLOBALS['img'] = ''; $ok(acc_pic_save('a1', $new) !== '', 'فشل الجلب يُبقي السابقة'); $ok(strpos($A($new), 'local:') === 0, 'لا إعادة محاولة قبل ساعة');
$GLOBALS['img'] = '<svg xmlns="http://www.w3.org/2000/svg"/>'; $ok(acc_pic_save('a2', $live) === '', 'ليست صورة نقطية'); $ok($A('https://evil.example/x.png') === 'https://evil.example/x.png', 'مضيف غير معروف يبقى كما هو');
$ok(!preg_match(ACC_PIC_HOSTS, 'licdn.com.evil.io') && !preg_match(ACC_PIC_HOSTS, 'xlicdn.com'), 'مضيف مشابه مرفوض'); $ok(acc_pic_sig('a1', $live) !== acc_pic_sig('a2', $live), 'التوقيع مرتبط بالحساب'); $ok($A('') !== '' && $A('', 'zz') === '', 'بلا رابط'); $ok(acc_pic_dead('https://x.fbcdn.net/a.jpg?oe=' . dechex(time() - 5)) && !acc_pic_dead('https://x.fbcdn.net/a.jpg?oe=' . dechex(time() + 500)), 'انتهاء فيسبوك');
foreach ((array)glob(UPLOADS_DIR . '/logos/*') as $f) unlink($f); rmdir(UPLOADS_DIR . '/logos'); rmdir(UPLOADS_DIR);
echo $bad ? "FAILED $bad/$n\n" : "OK $n\n"; exit($bad ? 1 : 0);
