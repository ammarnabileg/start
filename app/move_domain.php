<?php
/**
 * سطر الأوامر فقط: ينقل العناوين المحفوظة من النطاق القديم إلى الجديد بعد نقل المنصة.
 * يحدّث الإعدادات والروابط المحفوظة، ثم يعيد تسجيل عناوين الاستقبال المفعّلة وحدها. تكراره لا يضر.
 * النتيجة أعداد فقط بلا أسرار، وتُحذف بالتشغيل مع clean.
 */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
const MV_OLD = 'shohad.com'; const MV_NEW = 'ungiz.com';
$_SERVER['HTTP_HOST'] = MV_NEW; $_SERVER['HTTPS'] = 'on';
$_SERVER += ['REQUEST_METHOD' => 'GET', 'REMOTE_ADDR' => '127.0.0.1'];
$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $_SERVER['REQUEST_URI'] = '/index.php';
chdir(dirname(__DIR__)); $out = dirname(__DIR__) . '/assets/move-status.txt';
if (($argv[1] ?? '') === 'clean') { if (is_file($out)) unlink($out); exit; }
ob_start();
require __DIR__ . '/core.php';
if (defined('DEMO_MODE') && DEMO_MODE) exit(1);
require __DIR__ . '/zernio.php';
require __DIR__ . '/views/render.php';
foreach (glob(__DIR__ . '/modules/*.php') as $m) require_once $m;
require_once __DIR__ . '/views/ai_agent.php';
ob_end_clean();
$r = ['at' => gmdate('c')];
// المضيف نفسه فقط: لا يمس نطاقًا فرعيًا ولا بريدًا
$map = ['https://' . MV_OLD => 'https://' . MV_NEW, 'https:\\/\\/' . MV_OLD => 'https:\\/\\/' . MV_NEW];
$swap = fn(string $s): string => strtr($s, $map);
$step = function (string $k, callable $f) use (&$r) { try { $r[$k] = $f(); } catch (Throwable $e) { error_log('move_domain ' . $k . ': ' . $e->getMessage()); $r[$k] = 'error ' . get_class($e); } };
$step('site_base', function () use ($swap) { $v = (string)setting('site_base', ''); $n = $swap($v); if ($n !== $v) save_setting('site_base', $n); return $n; });
$step('landing_pages', function () use ($swap) {
    $n = 0; foreach (db()->query('SELECT id FROM workspaces')->fetchAll(PDO::FETCH_COLUMN) as $w) { $k = 'crm_lp_' . $w; $v = (string)setting($k, ''); $x = $swap($v); if ($x !== $v) { save_setting($k, $x); $n++; } } return $n;
});
foreach (['designs' => ['data'], 'cp_items' => ['media_ids', 'media_raw', 'image_prompt', 'carousel']] as $t => $cols) foreach ($cols as $c) $step($t . '.' . $c, function () use ($t, $c, $swap) {
    $n = 0; $q = db()->query("SELECT id, `$c` AS v FROM `$t` WHERE `$c` LIKE '%" . MV_OLD . "%'"); $rows = $q->fetchAll(PDO::FETCH_ASSOC); $u = db()->prepare("UPDATE `$t` SET `$c` = ? WHERE id = ? AND `$c` = ?");
    foreach ($rows as $x) { $v = $swap((string)$x['v']); if ($v !== (string)$x['v']) { $u->execute([$v, $x['id'], $x['v']]); $n += $u->rowCount(); } } return $n;
});
$ok = 0; $bad = 0; // الرد الفوري: المفعّل وحده
foreach (db()->query('SELECT id FROM workspaces')->fetchAll(PDO::FETCH_COLUMN) as $w) {
    $h = json_decode((string)setting('ai_hook_' . $w, ''), true) ?: []; if (empty($h['on']) || setting('ai_auto_reply_' . $w, '0') !== '1') continue;
    try { $x = null; ai_as_workspace_lite((int)$w, function () use ($w, &$x) { $x = ai_hook_sync((int)$w, true); }); !empty($x['ok']) ? $ok++ : $bad++; } catch (Throwable $e) { error_log('move_domain hook: ' . $e->getMessage()); $bad++; }
}
$r['reply_hooks'] = $ok . ' ok, ' . $bad . ' failed';
$step('whatsapp_agent', function () { if (!wa_agent_ready()) return 'not set up'; $w = wa_agent_api('GET', '/webhook/find/{instance}'); $w = isset($w['webhook']) && is_array($w['webhook']) ? $w['webhook'] : $w; if (empty($w['enabled'])) return 'off'; wa_agent_set_webhook(); return 'ok'; });
$ok = 0; $bad = 0; // بوابة الرسائل القصيرة: ما سُجّل استقباله من قبل وحده
foreach (db()->query("SELECT workspace_id, settings FROM connectors WHERE provider = 'sms_gate'")->fetchAll(PDO::FETCH_ASSOC) as $x) {
    if (empty((json_decode((string)$x['settings'], true) ?: [])['hook_token'])) continue;
    try { ai_as_workspace_lite((int)$x['workspace_id'], function () { $c = connector('sms_gate'); if ($c) smsgate_register_hooks($c); }); $ok++; } catch (Throwable $e) { error_log('move_domain sms: ' . $e->getMessage()); $bad++; }
}
$r['sms_hooks'] = $ok . ' ok, ' . $bad . ' failed';
file_put_contents($out, json_encode($r, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
