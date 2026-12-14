<?php
/** CLI بس: تشخيص تليفونات Apollo. php crm_diag.php <token> [rm] */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
$tok = preg_replace('/[^a-f0-9]/', '', (string)($argv[1] ?? '')); if (strlen($tok) < 24) exit(1);
$root = dirname(__DIR__, 2); $out = $root . '/assets/diag-' . $tok . '.json';
if (($argv[2] ?? '') === 'rm') { @unlink($out); exit; }
require $root . '/app/core.php';
$pdo = db(); $q = fn($s) => $pdo->query($s)->fetchAll(PDO::FETCH_ASSOC); $r = [];
$r['companies'] = $q("SELECT workspace_id w, source, COUNT(*) n, SUM(phone IS NOT NULL AND phone<>'') ph, SUM(ext_id NOT LIKE 'dom:%' AND ext_id NOT LIKE 'name:%') apollo FROM crm_companies GROUP BY w, source");
$r['leads'] = $q("SELECT workspace_id w, source, COUNT(*) n, SUM(phone IS NOT NULL AND phone<>'') ph, SUM(phone_pending=1) pend, SUM(enriched_at IS NOT NULL) enr FROM crm_leads GROUP BY w, source");
$r['reveals'] = $q("SELECT workspace_id w, COUNT(*) n, MAX(created_at) last FROM crm_reveals GROUP BY w");
$r['pending_sample'] = $q("SELECT id, workspace_id w, LEFT(ext_id,30) ext, source, enriched_at, created_at FROM crm_leads WHERE phone_pending=1 ORDER BY id DESC LIMIT 15");
$r['hook_logs'] = $q("SELECT name, LEFT(value,600) v FROM settings WHERE name LIKE 'crm_hook_log_%'");
$r['act'] = $q("SELECT action, COUNT(*) n, MAX(created_at) last FROM activity_log WHERE action LIKE 'crm.%' GROUP BY action ORDER BY last DESC LIMIT 20");
file_put_contents($out, json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
