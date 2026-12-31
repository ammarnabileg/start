<?php
/* بعد الإرسال: نسخة «المرسلة» وإشعار الرفض */
$_SERVER['HTTP_HOST'] = '127.0.0.1'; ob_start(); chdir(dirname(__DIR__, 2)); require 'app/core.php'; foreach (['zernio', 'ai', 'connectors', 'mailer'] as $q) if (is_file("app/$q.php")) require_once "app/$q.php"; foreach (glob('app/modules/*.php') as $m) require_once $m; ob_end_clean();
$n = 0; $bad = 0; $is = function (string $k, $got, $want) use (&$n, &$bad) { $n++; if ($got !== $want) { $bad++; echo "FAIL $k: ", json_encode($got, JSON_UNESCAPED_UNICODE), ' wanted ', json_encode($want, JSON_UNESCAPED_UNICODE), "\n"; } }; $er = function (callable $f) { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };
$T = 1800000000; $at = function (int $d) use ($T) { return gmdate('Y-m-d\TH:i:s\Z', $T + $d); }; $a = function (string $x) { return [['emailAddress' => ['address' => $x]]]; };
$s = function (int $d, string $su, string $to, string $k = 'toRecipients') use ($at, $a) { return ['sentDateTime' => $at($d), 'subject' => $su, $k => $a($to)]; };
$i = function (int $d, string $su, string $c) use ($at) { return ['receivedDateTime' => $at($d), 'subject' => $su, 'singleValueExtendedProperties' => [['id' => 'String 0x1a', 'value' => 'x'], ['id' => 'String 0x001A', 'value' => $c]]]; };
$j = function (array $s, array $i, string $su = 'عرض سعر', string $to = 'a@b.test') use ($T) { return ml_judge($s, $i, $su, $to, $T); }; $N = 'REPORT.IPM.Note.NDR';
$is('found', [$j([$s(3, 'عرض  سعر', 'A@B.test')], []), $j([$s(3, 'RE: عرض سعر', 'a@b.test', 'ccRecipients')], []), $j([$s(3, 'رد: عرض سعر', 'a@b.test')], [], 'Re: عرض سعر')], ['ok', 'ok', 'ok']);
$is('not ours', [$j([], []), $j([$s(-600, 'عرض سعر', 'a@b.test')], []), $j([$s(3, 'عرض آخر', 'a@b.test')], []), $j([$s(3, 'عرض سعر', 'z@b.test')], [])], ['none', 'none', 'none', 'none']);
$is('bounced, even with a copy in Sent', $j([$s(3, 'عرض سعر', 'a@b.test')], [$i(20, 'Undeliverable: عرض سعر', $N)]), 'ndr');
$is('not a bounce of it', [$j([], [$i(20, 'Undeliverable: عرض سعر', 'IPM.Note')]), $j([], [$i(20, 'Undeliverable: other', $N)]), $j([], [$i(-900, 'Undeliverable: عرض سعر', $N)]), $j([], [$i(20, 'Delivered: عرض سعر', 'REPORT.IPM.Note.DR')])], ['none', 'none', 'none', 'none']);
$bx = ['id' => 990012, 'em' => 'a@b.test', 'sh' => false, 'k' => 'x']; $bd = function (string $to, int $t) use ($er, $bx) { return $er(function () use ($to, $t, $bx) { ml_check($bx, 's', $to, $t); }); }; $w = t('طلب غير صحيح.');
$is('bad requests stop before Microsoft', [$bd('x', time()), $bd('a@b.test', time() - 2000), $bd('a@b.test', time() + 999)], [$w, $w, $w]);
echo $bad ? "mail_landed_safe: $bad failed\n" : "mail_landed_safe OK ($n checks)\n"; exit($bad ? 1 : 0);
