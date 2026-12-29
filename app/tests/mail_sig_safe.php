<?php
/* توقيع البريد: يبقى كما لُصق، ولا يمر منه ما ينفّذ أوامر، ويصل بصوره داخل الرسالة */
$_SERVER['HTTP_HOST'] = '127.0.0.1'; ob_start(); chdir(dirname(__DIR__, 2)); require 'app/core.php'; foreach (['zernio', 'ai', 'connectors', 'mailer'] as $q) if (is_file("app/$q.php")) require_once "app/$q.php"; foreach (glob('app/modules/*.php') as $m) require_once $m; ob_end_clean();
$n = 0; $bad = 0; $is = function (string $k, $got, $want) use (&$n, &$bad) { $n++; if ($got !== $want) { $bad++; echo "FAIL $k: ", json_encode($got, JSON_UNESCAPED_UNICODE), ' wanted ', json_encode($want, JSON_UNESCAPED_UNICODE), "\n"; } };
$png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
$s = '<table cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse"><tr><td valign="top" style="border-right:2px solid #0B8A4B;padding:0 8px;font-family:\'Segoe UI\',sans-serif"><img data-ci="ci-abcdef123456" width="110" height="60" src="data:image/png;base64,' . $png . '"></td><td bgcolor="#eeeeee"><b style="font-size:16px;color:#0B3B2A">اسم</b><br><a href="tel:+966500000000">جوال</a></td></tr></table>';
$c = sig_clean($s, false);
foreach (['cellpadding="0"', 'border-right:2px solid #0B8A4B', "font-family:'Segoe UI',sans-serif", 'bgcolor="#eeeeee"', 'href="tel:+966500000000"', 'data-ci="ci-abcdef123456"', 'width:110px;height:60px', 'اسم'] as $w) $is('keeps ' . $w, strpos($c, $w) !== false, true);
$is('no width or border is added to tables', [strpos($c, 'width:100%'), strpos($c, 'c9d1cd')], [false, false]); $is('saving again changes nothing', sig_clean($c, false), $c);
$x = sig_clean('<div onclick="a()" style="color:red;background:url(//x/y);position:fixed;width:expression(1)">T<script>alert(1)</script><style>p{}</style><a href="javascript:alert(1)">L</a><a href=" java&#115;cript:x">M</a><iframe src="//x"></iframe><svg onload=1><a xlink:href="x"></a></svg><form action="//x"><input></form><img src="x" onerror="a()"><img data-ci="ci-abcdef123456" src="data:image/svg+xml;base64,AAAA"><img src="http://x/y.png"></div>', false);
$is('nothing that runs or loads passes', preg_match('/script|onclick|onerror|url\(|position|expression|iframe|svg|form|input|<img|alert/i', $x), 0); $is('its text stays', trim(strip_tags($x)), 'TLM'); $is('colour stays', strpos($x, 'color:red') !== false, true);
$is('office tags add no empty lines', sig_clean('<p>A<o:p></o:p></p><p>B</p>', false), '<p>A</p><p>B</p>');
$e = ''; try { sig_clean('<img data-ci="ci-abcdef123456" src="data:image/png;base64,AAAA">', false); } catch (RuntimeException $q) { $e = 'no'; } $is('a fake image is refused', $e, 'no');
$is('image only signature is kept', sig_clean('<img data-ci="ci-abcdef123456" src="data:image/png;base64,' . $png . '">', false) !== '', true); $is('empty is empty', sig_clean('<div><br></div>', false), '');
$b = str_replace(['data-ci="ci-abcdef123456" ', 'data:image/png;base64,' . $png], ['', 'cid:ci-abcdef123456'], $c); $m = mi_html_out('<div>Hi</div><table><tr><td>1</td></tr></table><div data-sigb="1" dir="ltr">' . $b . '</div>', 2);
$is('sent as saved', strpos($m, $b) !== false, true); $is('message tables still get their borders', strpos($m, 'border:1px solid #c9d1cd') !== false, true); $is('marker is not sent', strpos($m, 'data-sigb'), false);
$is('a stored data image never travels as text', strpos(mi_html_out('<div data-sigb="1">' . $c . '</div>', 2), 'data:image'), false);
$is('templates do not take it', strpos(mi_html_out('<div data-sigb="1"><img src="https://x.test/a.png"></div>', 1), '<img'), false);
$u = 990001; sig_put($u, 'zz@x.test', $c); $is('saved and read', sig_get($u, 'zz@x.test'), $c); $is('another member sees nothing', sig_get($u + 1, 'zz@x.test'), ''); save_setting(mi_sig_key($u, 'old@x.test'), '<b>old</b>'); unset($GLOBALS['__settings']); $is('older signature still shows', sig_get($u, 'old@x.test'), '<b>old</b>');
db()->prepare('DELETE FROM mail_sigs WHERE user_id = ?')->execute([$u]); db()->prepare('DELETE FROM settings WHERE name = ?')->execute([mi_sig_key($u, 'old@x.test')]);
echo $bad ? "mail_sig_safe: $bad failed\n" : "mail_sig_safe OK ($n checks)\n"; exit($bad ? 1 : 0);
