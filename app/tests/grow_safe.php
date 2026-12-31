<?php
/* التقرير المجاني: الألوان والمطابقة والنقل الذي يملأ الفارغ فقط، بلا اتصال ولا ذكاء اصطناعي */
$_SERVER['HTTP_HOST'] = '127.0.0.1'; ob_start(); chdir(dirname(__DIR__, 2)); require 'app/core.php'; foreach (['zernio', 'ai', 'ai_kb', 'connectors', 'mailer'] as $q) if (is_file("app/$q.php")) require_once "app/$q.php"; foreach (glob('app/modules/*.php') as $m) require_once $m; ob_end_clean();
$n = 0; $bad = 0; $is = function (string $k, $got, $want) use (&$n, &$bad) { $n++; if ($got !== $want) { $bad++; echo "FAIL $k: ", json_encode($got, JSON_UNESCAPED_UNICODE), ' wanted ', json_encode($want, JSON_UNESCAPED_UNICODE), "\n"; } };
$is('colors skip gray, white and one-offs', gr_colors('<meta name="theme-color" content="#1B4DD8">#ffffff #ffffff #777777 #777777 #f08a24 #F08A24 #aa0000'), ['#1b4dd8', '#f08a24']);
$html = ''; foreach (seo50('<html></html>', 'https://a.test', 100, '', '', '', 0, 0, 0) as $z) $is('check is named: ' . $z[0], isset(gr_checks()[$z[0]]), true);
$is('dashes, emoji and stars removed', gr_clean(['x' => "From Riyadh \u{2014} models **here** \u{1F680}", 'n' => ["9\u{2013}5", "نص \u{2014} آخر\n\nسطر"]]), ['x' => 'From Riyadh, models here', 'n' => ['9-5', "نص، آخر\n\nسطر"]]);
$is('placeholders hold no data', [preg_match('/^[x.]+@[x.]+$/', gr_fake('Sara A.CEO', true)), preg_match('/^[+0 ]+$/', gr_fake('Sara A.CEO', false)), gr_fake('a1', true) === gr_fake('b7', true)], [1, 1, false]);
$is('no words, no query', gr_market('SA', [])['n'], 0); $w = 990077; $m = gr_market('SA', ['zzq%']); $is('wildcards are escaped', [$m['n'], $m['tn'], $m['aw']], [0, [], []]);
$G = ['name' => 'Acme', 'u' => 'https://a.test', 'desc' => 'd', 'svc' => ['One', 'Two'], 'ag' => [['name' => 'Buyer', 'domain' => 'buyer-zz.test', 'why' => '']], 'cp' => [], 'socl' => [], 'adsl' => [], 'mk' => ['tn' => []], 'seo' => ['top' => [['HTTPS', false, '']]],
    'ai' => ['about' => 'About text', 'audience' => 'Who', 'usp' => ['x'], 'qa' => [['Q', 'A']], 'positioning' => 'P', 'industry' => 'I', 'problem' => 'Pr']];
$is('steps from findings', array_column(gr_next($G), 3), ['leads', 'site', 'ads', 'content']);
try {
    db()->prepare('INSERT INTO workspaces (id, name, created_at) VALUES (?, \'gr\', NOW())')->execute([$w]); $q = db()->prepare('SELECT * FROM workspaces WHERE id = ?'); $q->execute([$w]); $GLOBALS['__ws_override'] = $q->fetch(PDO::FETCH_ASSOC);
    kb_update($w, 'company', function ($c) { $c['about'] = 'Mine'; return $c; }); kb_update($w, 'services', function ($c) { $c['rows'] = [['name' => 'one', 'price' => '5', 'details' => '', 'scope' => '']]; return $c; });
    $r = gr_import($w, $G, true, true); $k = kb_get($w); $is('company added', $r[1], 1);
    $is('written text is kept', [$k['company']['about'], $k['company']['name'], count($k['services']['rows']), (string)$k['services']['rows'][0]['price']], ['Mine', 'Acme', 2, '5']);
    $is('second time adds nothing', gr_import($w, $G, true, true), [0, 0]); $is('nothing chosen', gr_import($w, $G, false, false), [0, 0]);
    // الحفظ لصاحب التقرير وحده
    $U = 990078; $G3 = $G + ['v3' => 1, 'ppl' => [[['name' => 'Sara A.', 'em' => true]]]]; $_SESSION = [];
    gr_keep($U, $G3, $w); $kp = gr_kept($U); $is('report kept with its company', [$kp[0]['name'], $kp[1], $kp[0]['ppl']], ['Acme', $w, []]); $is('another account sees nothing', gr_kept($U + 1), null);
    gr_keep($U, $G3); $is('company link stays', gr_kept($U)[1], $w); $_SESSION['impersonator'] = 1; $is('hidden from support sign-in', gr_kept($U), null); gr_keep($U + 1, $G3); unset($_SESSION['impersonator']); $is('support sign-in saves nothing', gr_kept($U + 1), null);
    db()->prepare('UPDATE grow_reports SET saved_at = saved_at - INTERVAL 91 DAY WHERE user_id = ?')->execute([$U]); $is('expires after 90 days', gr_kept($U), null); $_SESSION = []; gr_keep($U, $G3); $is('kept again', gr_kept($U) !== null, true); gr_keep_drop($U); $is('dropped', gr_kept($U), null);
} finally { if (gr_keep_on()) db()->exec('DELETE FROM grow_reports WHERE user_id IN (990078, 990079)'); foreach (['kb_sections', 'kb_history', 'crm_companies'] as $t) db()->prepare("DELETE FROM $t WHERE workspace_id = ?")->execute([$w]); db()->prepare('DELETE FROM workspaces WHERE id = ?')->execute([$w]); }
echo $bad ? "$bad failed of $n\n" : "OK: $n grow checks\n"; exit($bad ? 1 : 0);
