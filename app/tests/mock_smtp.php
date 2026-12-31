<?php
/** خادم بريد وهمي للاختبار: يسجل المستلم والعنوان في MOCK_SMTP، ويرفض من يبدأ عنوانه بمحتوى MOCK_SMTP.bad */
$f = (string)getenv('MOCK_SMTP'); $s = stream_socket_server('tcp://127.0.0.1:' . ($argv[1] ?? '8796'));
while (true) {
    $c = @stream_socket_accept($s, 600); if (!$c) continue; fwrite($c, "220 x\r\n"); $to = '';
    while (($l = fgets($c)) !== false) {
        $u = strtoupper(substr($l, 0, 4));
        if ($u === 'RCPT') { preg_match('/<(.*?)>/', $l, $m); $to = $m[1] ?? ''; $bad = trim((string)@file_get_contents($f . '.bad')); fwrite($c, $bad !== '' && ($bad === '*' || strpos($to, $bad) === 0) ? "550 no\r\n" : "250 ok\r\n"); }
        elseif ($u === 'DATA') { fwrite($c, "354 go\r\n"); $sb = ''; $bd = ''; while (($l = fgets($c)) !== false && rtrim($l) !== '.') { $bd .= $l; if (stripos($l, 'Subject:') === 0) $sb = mb_decode_mimeheader(trim(substr($l, 8))); } file_put_contents($f . '.body', $to . "\n" . $bd . "\n=====\n", FILE_APPEND); file_put_contents($f, "$to | $sb\n", FILE_APPEND); fwrite($c, "250 ok\r\n"); }
        elseif ($u === 'QUIT') { fwrite($c, "221 x\r\n"); break; } else fwrite($c, "250 x\r\n");
    }
    fclose($c);
}
