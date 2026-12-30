<?php
/* القوالب الجاهزة تصل كما رُسمت، وتنسيق التخطيط لا يفتح بابًا لغيره، وبيانات التوقيع المصمم تُحفظ بأمان */
$_SERVER['HTTP_HOST'] = '127.0.0.1'; ob_start(); chdir(dirname(__DIR__, 2)); require 'app/core.php'; foreach (['zernio', 'ai', 'connectors', 'mailer'] as $q) if (is_file("app/$q.php")) require_once "app/$q.php"; foreach (glob('app/modules/*.php') as $m) require_once $m; ob_end_clean();
$n = 0; $bad = 0; $is = function (string $k, $got, $want) use (&$n, &$bad) { $n++; if ($got !== $want) { $bad++; echo "FAIL $k: ", json_encode($got, JSON_UNESCAPED_UNICODE), ' wanted ', json_encode($want, JSON_UNESCAPED_UNICODE), "\n"; } };
$l = mg_tpl_out(); $is('library size', count($l) >= 24, true); $is('keys do not repeat', count(array_unique(array_column($l, 'k'))), count($l)); $st = function (string $c): array { $k = array_filter(explode(';', $c)); sort($k); return array_values(array_unique($k)); };
foreach ($l as $x) foreach (['ar', 'en'] as $g) {
    $h = strtr($x[$g][2], ['%C%' => '#078248', '%T%' => '#e6f2ec', '%O%' => '#ffffff']); $a = mi_html_out($h, 1); $z = mi_html_out($a, 2); preg_match_all('/style="([^"]*)"/', $h, $p); preg_match_all('/style="([^"]*)"/', $a, $q); preg_match_all('/style="([^"]*)"/', $z, $r); $lost = 0;
    foreach ($p[1] as $i => $c) { if (strpos($q[1][$i] ?? '', 'inline-block') !== false) continue; $lost += count(array_diff($st($c), $st($q[1][$i] ?? ''))) + count(array_diff($st($c), $st($r[1][$i] ?? ''))); }
    $is($x['k'] . " $g keeps its design", $lost, 0); $is($x['k'] . " $g no unknown field", preg_match('/\{\{(?!(name|company|me|mycompany)\}\})/', $x[$g][1] . $h), 0); $is($x['k'] . " $g no editor marks when sent", strpos($z, 'data-'), false);
}
$is('Arabic and English fields match', array_values(array_filter($l, function ($x) { return substr_count($x['ar'][2], '<td') !== substr_count($x['en'][2], '<td'); })), []);
$b = mi_html_out('<table data-lay="1" style="width:100%;position:fixed;background-image:url(x)"><tr><td style="padding:9999px;border:1px solid url(x);width:50%;margin:-50px;behavior:x">A</td></tr></table>', 2); $is('only listed values pass', preg_replace('/\s+(cellspacing|cellpadding|role)="[^"]*"/', '', $b), '<div><table style="width:100%"><tr><td style="width:50%">A</td></tr></table></div>');
$is('a plain table inside keeps its borders', strpos(mi_html_out('<table data-lay="1"><tr><td><table><tr><td style="padding:0">x</td></tr></table></td></tr></table>', 2), 'border:1px solid #c9d1cd') !== false, true);
$is('chat messages do not take layouts', strpos(mi_html_out('<table data-lay="1"><tr><td style="padding:4px">x</td></tr></table>'), '<table'), false);
$u = 990012; sig_card_put($u, 'b#1', json_encode(['n' => " Sara  Ali\u{7}", 'st' => 9, 'col' => 'red', 'zz' => 'x', 'p' => ['a']])); $c = sig_card($u); $is('card saved clean', [$c['st'], $c['col'], $c['p'], isset($c['zz']), $c['k']], [5, '', '', false, ['b#1']]);
sig_card_put($u, 'b#2', '{"n":"Sara"}'); $is('second signature', sig_card($u)['k'], ['b#1', 'b#2']); sig_card_put($u, 'b#1', null); $is('a pasted signature leaves the design', sig_card($u)['k'], ['b#2']); sig_card_put($u, 'b#9', null); sig_card_put($u, 'b#2', ['x']); $is('bad input keeps the fields', sig_card($u)['n'], 'Sara');
db()->prepare('DELETE FROM settings WHERE name = ?')->execute(['mi_card_' . $u]);
echo $bad ? "mail_gallery_safe: $bad failed\n" : "mail_gallery_safe OK ($n checks)\n"; exit($bad ? 1 : 0);
