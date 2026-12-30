<?php
/* OneDrive: الصلاحية والأسماء وروابط الرفع، بلا اتصال */
$_SERVER['HTTP_HOST'] = '127.0.0.1'; ob_start(); chdir(dirname(__DIR__, 2)); require 'app/core.php'; foreach (['zernio', 'ai', 'connectors', 'mailer'] as $q) if (is_file("app/$q.php")) require_once "app/$q.php"; foreach (glob('app/modules/*.php') as $m) require_once $m; ob_end_clean();
$n = 0; $bad = 0; $is = function (string $k, $got, $want) use (&$n, &$bad) { $n++; if ($got !== $want) { $bad++; echo "FAIL $k: ", json_encode($got, JSON_UNESCAPED_UNICODE), ' wanted ', json_encode($want, JSON_UNESCAPED_UNICODE), "\n"; } };
$code = function (callable $f) { try { $f(); return 'ok'; } catch (Throwable $e) { return $e->getCode(); } }; $u = 990099;
foreach (['https://a-my.sharepoint.com/x' => true, 'https://api.onedrive.com/rup' => true, 'https://my.microsoftpersonalcontent.com/x' => true, 'http://a.sharepoint.com/' => false, 'https://sharepoint.com.evil.test/' => false, 'https://evilsharepoint.com/' => false, 'https://127.0.0.1/' => false, '' => false] as $x => $w) $is("host $x", od_host($x), $w);
foreach (['a.png' => 'a.png', ' تقرير 1.pdf ' => 'تقرير 1.pdf'] as $x => $w) $is("name $x", od_name($x), $w);
foreach (['', 'a/b', 'a\\b', 'a:b', 'x?', 'end.', '~$x.docx', 'CON', str_repeat('a', 201)] as $x) $is('name refused ' . substr($x, 0, 9), $code(function () use ($x) { od_name($x); }), 0);
$is('not linked', $code(function () use ($u) { od_write($u, 'DELETE', '/me/drive/items/ABCDEF'); }), 401);
try {
    od_put($u, ['rw' => false, 'ws' => 1, 'email' => 'a@b.test', 'access' => 'x', 'refresh' => 'r', 'exp' => time() + 900]); foreach (['mkdir' => ['name' => 'x'], 'rename' => ['id' => 'ABCDEF', 'name' => 'x'], 'move' => ['ids' => '["ABCDEF"]'], 'delete' => ['ids' => '["ABCDEF"]'], 'up' => ['name' => 'a', 'size' => '5']] as $a => $p) $is("view only: $a", $code(function () use ($u, $a, $p) { od_act($u, 1, $a, $p); }), 402);
    $is('scope asked', [strpos(od_scope(), 'ReadWrite'), strpos(od_scope(true), 'Files.ReadWrite') > 0], [false, true]); $is('member bundle stays read only', in_array(OD_WRITE, msa_perms(), true), false); $is('admin link covers editing', in_array(OD_WRITE, msa_admin_perms(), true), true);
    $tok = function (array $a) use ($u) { return ['tok' => encrypt_secret(json_encode($a))]; };
    $is('upload token of another member', $code(function () use ($u, $tok) { od_act($u, 1, 'stop', $tok([1, 'https://a.sharepoint.com/', 5, time()])); }) , 0); $is('old upload token', $code(function () use ($u, $tok) { od_act($u, 1, 'part', $tok([$u, 'https://a.sharepoint.com/', 5, time() - 90000])); }), 0); $is('made up token', $code(function () use ($u) { od_act($u, 1, 'part', ['tok' => 'abc']); }), 0);
    $is('part goes only to Microsoft', $code(function () { od_up_put('http://127.0.0.1:9/', 'x', 0, 1); }), 0); $is('ids checked', $code(function () use ($u) { od_many($u, 'delete', ['../x', ['a']], ''); }), 0); $is('unknown action', $code(function () use ($u) { od_act($u, 1, 'zz', []); }), 0); $is('part size', [od_part() % OD_UNIT, od_part() >= OD_UNIT, od_part() <= 5 * 1024 * 1024], [0, true, true]);
} finally { od_forget($u); }
echo $bad ? "$bad failed of $n\n" : "OK: $n drive checks\n";
