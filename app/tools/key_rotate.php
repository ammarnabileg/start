<?php
/**
 * تدوير مفتاح التشفير، من سطر الأوامر على الخادم فقط:
 *   php app/tools/key_rotate.php            فحص فقط: كم قيمة مشفرة، وبأي مفتاح. لا يغيّر شيئًا
 *   php app/tools/key_rotate.php --apply    مفتاح جديد، ثم إعادة تشفير كل القيم. يُعاد تشغيله إن انقطع فيكمل
 *   php app/tools/key_rotate.php --finish   بعد يوم: يحذف المفتاح القديم من الإعدادات إن لم تبق قيمة تحتاجه
 * خيارات: --backup-dir=مجلد خارج الموقع، و--wait=ثوانٍ حتى تقرأ العمليات الجارية الإعدادات الجديدة (60).
 * app_key لا يتغير: تُوقَّع به الروابط والأجهزة الموثوقة، وتغييره يُخرج الجميع. وبعد التدوير لا تبقى قيمة مشفرة به.
 * لا يُطبع أي مفتاح ولا أي قيمة.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
chdir(dirname(__DIR__, 2)); $_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
require 'app/core.php';
$o = getopt('', ['apply', 'finish', 'backup-dir:', 'wait:']); $say = function (string $s) { echo $s, "\n"; }; $die = function (string $s) { fwrite(STDERR, $s . "\n"); exit(1); };
$pdo = db(); $cfg = app_config(); if (defined('DEMO_MODE') && DEMO_MODE) $die('not available in demo');
if ((int)$pdo->query("SELECT GET_LOCK(CONCAT(DATABASE(), '_key_rotate'), 0)")->fetchColumn() !== 1) $die('another rotation is running');
$b64 = function (?string $k): ?string { $r = base64_decode((string)$k, true); return $r !== false && strlen($r) === 32 ? $r : null; };
$open = function (string $v, ?string $key): ?string { if ($key === null) return null; $b = base64_decode(substr($v, 3), true); if ($b === false || strlen($b) < 28) return null; $p = openssl_decrypt(substr($b, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16)); return $p === false ? null : $p; };
$seal = function (string $p, string $key): string { $iv = random_bytes(12); $tag = ''; $c = openssl_encrypt($p, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag); return 'v2:' . base64_encode($iv . $tag . $c); };
/** كل الأعمدة النصية، فلا يفوت جدول أُضيف لاحقًا: [جدول، عمود، أعمدة المفتاح الأساسي، أعمدة وقت تتحدث وحدها] */
$cols = function () use ($pdo): array {
    $r = []; foreach ($pdo->query("SELECT c.TABLE_NAME t, c.COLUMN_NAME c FROM information_schema.COLUMNS c JOIN information_schema.TABLES x ON x.TABLE_SCHEMA = c.TABLE_SCHEMA AND x.TABLE_NAME = c.TABLE_NAME AND x.TABLE_TYPE = 'BASE TABLE' WHERE c.TABLE_SCHEMA = DATABASE() AND c.DATA_TYPE IN ('varchar','tinytext','text','mediumtext','longtext') AND (c.CHARACTER_MAXIMUM_LENGTH IS NULL OR c.CHARACTER_MAXIMUM_LENGTH >= 40)")->fetchAll() as $x) $r[] = [$x['t'], $x['c']];
    return $r;
};
$q = function (string $n): string { return '`' . str_replace('`', '``', $n) . '`'; };
$keys = ['new' => $b64($cfg['app_key2'] ?? ''), 'alt' => $b64($cfg['app_key2_alt'] ?? ''), 'v1' => $b64($cfg['app_key'] ?? '')];
/** يمر على كل قيمة مشفرة: $do(جدول، عمود، القيمة، أي مفتاح يفتحها، نصها) */
$walk = function (array $keys, ?callable $do) use ($pdo, $cols, $q, $open): array {
    $n = ['new' => 0, 'alt' => 0, 'v1' => 0, 'bad' => 0]; $where = [];
    foreach ($cols() as [$t, $c]) {
        $st = $pdo->query('SELECT DISTINCT ' . $q($c) . ' v FROM ' . $q($t) . ' WHERE ' . $q($c) . " LIKE 'v1:%' OR " . $q($c) . " LIKE 'v2:%'");
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $v) {
            if (!preg_match('~^v[12]:[A-Za-z0-9+/]{38,}={0,2}$~', $v)) continue; // نص عادي يبدأ بالحروف نفسها
            $by = 'bad'; $p = null; foreach ($v[1] === '1' ? ['v1'] : ['new', 'alt'] as $k) if (($p = $open($v, $keys[$k])) !== null) { $by = $k; break; }
            $n[$by]++; $where[$t . '.' . $c][$by] = ($where[$t . '.' . $c][$by] ?? 0) + 1; if ($do) $do($t, $c, $v, $by, $p);
        }
    }
    return [$n, $where];
};
$show = function (array $r) use ($say) { foreach ($r[1] as $k => $x) $say('  ' . $k . ': ' . implode(', ', array_map(function ($a, $b) { return $a . '=' . $b; }, array_keys($x), $x))); $say('total: current=' . $r[0]['new'] . ' previous=' . $r[0]['alt'] . ' v1=' . $r[0]['v1'] . ' unreadable=' . $r[0]['bad']); };

if (!isset($o['apply']) && !isset($o['finish'])) { $show($walk($keys, null)); $say('dry run: nothing changed. Use --apply to rotate.'); exit; }

if (isset($o['finish'])) {
    if ($keys['alt'] === null) { $say('nothing to finish'); exit; }
    $r = $walk($keys, null); $show($r); if ($r[0]['alt'] || $r[0]['v1']) $die('some values still need the previous key: run --apply again');
    unset($cfg['app_key2_alt'], $cfg['key_rotating']); write_config($cfg); $say('previous key removed from config. Backups made by --apply still hold it: keep them offline or delete them.'); exit;
}

// --apply
if (function_exists('posix_geteuid') && posix_geteuid() !== fileowner(CONFIG_FILE)) $die('run as the owner of config.php, or the site will not be able to read it');
$wait = max(0, min(900, (int)($o['wait'] ?? 60)));
if (empty($cfg['key_rotating'])) {
    if ($keys['alt'] !== null) $die('the last rotation is not finished: run --finish first');
    $r = $walk($keys, null); $show($r);
    $dir = rtrim((string)($o['backup-dir'] ?? ROOT_DIR), '/'); if (!is_dir($dir) || !is_writable($dir)) $die('backup directory is not writable');
    $bk = $dir . '/config.php.keys-' . gmdate('Ymd-His') . '.php'; // الامتداد php والاسم محجوب في htaccess: فتحه من المتصفح لا يعرض شيئًا
    $h = @fopen($bk, 'x'); if (!$h) $die('could not write the backup'); chmod($bk, 0600); $src = (string)file_get_contents(CONFIG_FILE); fwrite($h, $src); fclose($h);
    if ($src === '' || !hash_equals(hash('sha256', $src), (string)hash_file('sha256', $bk))) $die('the backup does not match config.php');
    $say('backup: ' . $bk);
    // الخطوة الأولى: كل العمليات تتعلم قراءة المفتاح الجديد قبل أن يُكتب به شيء
    $cfg['app_key2_alt'] = new_app_key(); $cfg['key_rotating'] = 1; write_config($cfg); $say('new key added for reading; waiting ' . $wait . 's'); sleep($wait);
}
if ((int)$cfg['key_rotating'] === 1) {
    $new = $cfg['app_key2_alt']; $old = (string)($cfg['app_key2'] ?? ''); $cfg['app_key2'] = $new; if ($old !== '') $cfg['app_key2_alt'] = $old; else unset($cfg['app_key2_alt']);
    $cfg['key_rotating'] = 2; write_config($cfg); $say('new key is now used for writing; waiting ' . $wait . 's'); sleep($wait);
}
$keys = ['new' => $b64($cfg['app_key2']), 'alt' => $b64($cfg['app_key2_alt'] ?? ''), 'v1' => $b64($cfg['app_key'] ?? '')]; $done = 0; $lost = 0;
$auto = []; foreach ($pdo->query("SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND EXTRA LIKE '%on update%'")->fetchAll() as $x) $auto[$x['t']][] = $q($x['c']) . ' = ' . $q($x['c']);
$walk($keys, function ($t, $c, $v, $by, $p) use ($pdo, $q, $seal, $open, $keys, $auto, &$done, &$lost) {
    if ($by === 'new' || $by === 'bad') return; $nv = $seal($p, $keys['new']); if ($open($nv, $keys['new']) !== $p) throw new RuntimeException('verification failed');
    // القيمة القديمة شرط في التحديث: إن غيّرها أحد الآن فلا نكتب فوقه
    $st = $pdo->prepare('UPDATE ' . $q($t) . ' SET ' . implode(', ', array_merge([$q($c) . ' = ?'], $auto[$t] ?? [])) . ' WHERE BINARY ' . $q($c) . ' = ?'); $st->execute([$nv, $v]); $st->rowCount() ? $done++ : $lost++;
});
$say('re-encrypted: ' . $done . ($lost ? ', changed meanwhile: ' . $lost : '')); $r = $walk($keys, null); $show($r);
if ($r[0]['alt'] || $r[0]['v1']) $die('not complete: run --apply again');
unset($cfg['key_rotating']); write_config($cfg);
$pdo->prepare("INSERT INTO activity_log (user_id, action, details) VALUES (NULL, 'system.key_rotate', 'cli')")->execute();
$say($keys['alt'] === null ? 'done' : 'done. Keep the previous key for a day, then run --finish.');
