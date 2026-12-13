<?php
/** يكتب config.demo.php (خارج git) من سطر الأوامر بس. الاستخدام: php setup_config.php <db_pass> [db_name] [db_user] */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$pw = (string)($argv[1] ?? ''); $db = (string)($argv[2] ?? 'aipush_demo'); $us = (string)($argv[3] ?? 'aipush_demo_u');
foreach ([$pw, $db, $us] as $v) if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $v)) { fwrite(STDERR, "invalid argument\n"); exit(1); }
$f = dirname(__DIR__, 2) . '/config.demo.php';
$ok = file_put_contents($f, "<?php\nreturn " . var_export(['enabled' => true, 'db_host' => 'localhost', 'db_port' => 3306, 'db_name' => $db, 'db_user' => $us, 'db_pass' => $pw], true) . ";\n");
@chmod($f, 0600);
echo $ok ? "written\n" : "failed\n"; exit($ok ? 0 : 1);
