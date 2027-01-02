<?php
/** إدارة المنصة: المهام الدورية، تكلفة الذكاء الاصطناعي لكل شركة، الشركات الخاملة، وسجل دخول الدعم */

const PO_IDLE_DAYS = 14;

/** مجموعات خطوات التشغيل الدوري كما يراها المدير: [الاسم، مفاتيح الخطوات في ناتج التشغيل] */
function po_job_groups(): array
{
    return [
        'alerts' => [t('تنبيهات الأداء'), ['alerts', 'ai_alerts', 'watch']],
        'reply' => [t('الردود التلقائية وإخفاء التعليقات'), ['ai_reply', 'ai_rules', 'autohide']],
        'msg' => [t('حملات الرسائل المجدولة'), ['wa_sched', 'campaigns']],
        'crm' => [t('العملاء والمتابعات'), ['ad_leads', 'prospects', 'followups', 'targets_enrich', 'auto_leads', 'sheet', 'meet', 'seq', 'sla', 'apollo_saved', 'jobchange', 'quote', 'digest']],
        'content' => [t('المحتوى والوسائط وقاعدة المعرفة'), ['evergreen', 'hf', 'agent_content', 'cplan', 'crawl', 'media_purge', 'kb_review']],
        'reports' => [t('التقارير المجدولة'), ['report', 'monthly', 'ad_report', 'aud_sync']],
        'tenders' => [t('المنافسات'), ['tenders', 'tenders_etimad', 'tenders_apify', 'tenders_bahrain', 'tenders_tanafos', 'tenders_forsah', 'tenders_uae', 'tenders_qatar', 'tenders_kuwait', 'tenders_oman', 'tenders_gcc', 'tenders_feeds', 'tenders_translate']],
        'awards' => [t('الترسيات والمتقدمون'), ['awards', 'awards_free', 'bids_bahrain']],
        'comp' => [t('متابعة المنافسين'), ['competitors']],
    ];
}
/** الخطوات التي فشلت في ناتج الجولة: [الخطوة => أرقام الشركات]، و0 لخطوات المنصة. الصيغ كما تكتبها الخطوات نفسها، ومصدر عاد فارغًا يعني أنه لم يُقرأ */
function po_run_errors(array $out): array
{
    $err = [];
    foreach ($out as $l) {
        $l = (string)$l; $w = preg_match('/^ws (\d+)/', $l, $x) ? (int)$x[1] : 0;
        if (preg_match_all('/([a-z_0-9]+)=error\b/', $l, $m)) foreach ($m[1] as $k) $err[$k][$w] = $w;
        if ($w) continue;
        if (preg_match('/^wa_sched\b.*\berrors=[1-9]/', $l)) $err['wa_sched'][0] = 0;
        elseif (preg_match('/^(tenders_[a-z]+): .*(\berror\b|:empty\b)/', $l, $m)) $err[$m[1]][0] = 0;
        elseif (preg_match('#^feeds: 0/[1-9]#', $l)) $err['tenders_feeds'][0] = 0;
        elseif (preg_match('/^awards:(empty|error)/', $l)) $err['awards'][0] = 0;
        elseif (preg_match('/^bids_bahrain: pages 0 .*\bfail [1-9]/', $l)) $err['bids_bahrain'][0] = 0;
    }
    return $err;
}
/** يُستدعى في نهاية كل جولة كاملة: آخر نجاح وآخر خطأ لكل مجموعة، وآخر 24 جولة */
function po_jobs_record(array $out, int $sec): void
{
    try {
        $err = po_run_errors($out); $now = gmdate('Y-m-d H:i:s');
        $s = json_decode((string)setting('cron_jobs', ''), true) ?: []; $known = [];
        $put = function (string $g, array $bad) use (&$s, $now) { $o = $s['g'][$g] ?? []; if ($bad) { $o['err'] = $now; $o['bad'] = $bad; } else { $o['ok'] = $now; $o['bad'] = []; } $s['g'][$g] = $o; };
        foreach (po_job_groups() as $g => [, $keys]) { $bad = []; foreach ($keys as $k) { $known[$k] = 1; if (isset($err[$k])) $bad[$k] = array_values(array_slice($err[$k], 0, 20)); } $put($g, $bad); }
        $rest = array_diff_key($err, $known); if ($rest || isset($s['g']['other'])) $put('other', array_map(function ($v) { return array_values(array_slice($v, 0, 20)); }, $rest));
        $s['h'] = array_slice(array_merge($s['h'] ?? [], [[$now, $sec, count($err)]]), -24);
        save_setting('cron_jobs', json_encode($s)); po_spikes_refresh();
    } catch (Throwable $e) { error_log('po_jobs: ' . $e->getMessage()); }
}
/** حالة التشغيل الدوري: ['st' => ok|warn|stop|never|part، 'age' => ثوانٍ، ...] */
function po_cron_state(): array
{
    $l = (string)setting('cron_last_run', ''); $at = $l !== '' ? (int)strtotime($l . ' UTC') : 0; $age = $at ? time() - $at : null; $o = json_decode((string)setting('cron_last_out', ''), true) ?: [];
    $start = (int)strtotime((string)($o['at'] ?? '')); $run = (int)setting('cron_running', '0'); $running = $run && time() - $run < 1800;
    $j = json_decode((string)setting('cron_jobs', ''), true) ?: []; $bad = 0; foreach ($j['g'] ?? [] as $g) if (!empty($g['bad'])) $bad++;
    $st = $age === null ? 'never' : ($age > 7200 ? 'stop' : (!$running && empty($o['done']) && $start > $at + 60 ? 'part' : ($bad ? 'warn' : 'ok')));
    return ['st' => $st, 'age' => $age, 'last' => $l, 'bad' => $bad, 'running' => $running, 'jobs' => $j];
}

/** تكلفة الذكاء الاصطناعي لكل شركة بالدولار: آخر 30 يومًا، والثلاثين السابقة، وآخر 24 ساعة، ومتوسط اليوم في الأسبوعين السابقين */
function po_ai_costs(): array
{
    $n = time(); $f = function (int $h) use ($n) { return "'" . gmdate('Y-m-d H:i:s', $n - $h * 3600) . "'"; }; $d1 = $f(24); $d15 = $f(360); $d30 = $f(720); $d60 = $f(1440);
    $r = db()->query("SELECT w.id, w.name, SUM(IF(a.created_at >= $d30, a.cost, 0)) c30, SUM(a.created_at >= $d30) n30, SUM(IF(a.created_at < $d30, a.cost, 0)) p30, SUM(IF(a.created_at >= $d1, a.cost, 0)) d1, SUM(IF(a.created_at >= $d15 AND a.created_at < $d1, a.cost, 0)) / 14 avg14
        FROM ai_usage a JOIN workspaces w ON w.id = a.workspace_id WHERE a.created_at >= $d60 AND COALESCE(w.status, 'active') <> 'deleted' GROUP BY w.id, w.name ORDER BY c30 DESC, w.name")->fetchAll();
    foreach ($r as &$x) { foreach (['c30', 'p30', 'd1', 'avg14'] as $k) $x[$k] = (float)$x[$k]; $x['spike'] = po_is_spike($x['d1'], $x['avg14']); } unset($x);
    return $r;
}
/** ارتفاع غير معتاد: آخر 24 ساعة ثلاثة أضعاف متوسط اليوم على الأقل، وبمبلغ يستحق الانتباه */
function po_is_spike(float $d1, float $avg): bool { return $d1 >= 1 && ($avg >= 0.05 ? $d1 >= 3 * $avg : $d1 >= 5); }
function po_spikes_refresh(): array
{
    $s = []; foreach (po_ai_costs() as $x) if ($x['spike']) $s[(int)$x['id']] = [(string)$x['name'], round($x['d1'], 2), round($x['avg14'], 2)];
    save_setting('ai_spikes', json_encode(['at' => time(), 'l' => $s], JSON_UNESCAPED_UNICODE)); return $s;
}
function po_spikes(): array { $s = json_decode((string)setting('ai_spikes', ''), true) ?: []; return time() - (int)($s['at'] ?? 0) < 86400 ? (array)($s['l'] ?? []) : []; }
/** شريط لمدير المنصة في كل الصفحات، من قيم محفوظة بلا استعلامات. يختفي تنبيه التكلفة بعد فتح صفحة الإدارة */
function po_banner(): array
{
    if (!is_admin() || !empty($_SESSION['impersonator'])) return [];
    $o = []; $c = po_cron_state();
    if ($c['st'] === 'stop') $o[] = [t('التشغيل الدوري متوقف، ولا تعمل التقارير والتنبيهات والحملات المجدولة. الساعات منذ آخر جولة: %s', (int)floor($c['age'] / 3600)), '#jobs'];
    if (($s = po_spikes()) && ($_SESSION['po_seen'] ?? '') !== md5((string)json_encode(array_keys($s)) . gmdate('Y-m-d'))) $o[] = [t('ارتفاع غير معتاد في تكلفة الذكاء الاصطناعي: %s', implode(is_rtl() ? '، ' : ', ', array_column($s, 0))), '#aicost'];
    if ($lb = libs_state()['bad']) $o[] = [t('نُشرت ثغرات في مكتبات تستخدمها المنصة: %s. التفاصيل في إعدادات المنصة، قسم الحماية.', count($lb)), '#jobs'];
    return $o;
}
function po_seen(): void { if ($s = po_spikes()) $_SESSION['po_seen'] = md5((string)json_encode(array_keys($s)) . gmdate('Y-m-d')); }

/** آخر نشاط لأحد أعضاء الشركة الحاليين. دخول الدعم والمهام الدورية لا يُحسبان نشاطًا */
function po_last_sql(string $w = 'w'): string { return "(SELECT pa.created_at FROM activity_log pa FORCE INDEX (al_ws_time) WHERE pa.workspace_id = $w.id AND pa.action NOT LIKE 'admin.%' AND (SELECT pu.status FROM workspace_users pu WHERE pu.workspace_id = pa.workspace_id AND pu.user_id = pa.user_id LIMIT 1) = 'active' ORDER BY pa.created_at DESC LIMIT 1)"; } // من الأحدث، ويتوقف عند أول سجل مطابق بدل قراءة سجل الشركة كله
function po_idle_where(string $w = 'w'): string { $d = 'NOW() - INTERVAL ' . PO_IDLE_DAYS . ' DAY'; return "$w.created_at < $d AND NOT EXISTS (SELECT 1 FROM activity_log pa FORCE INDEX (al_ws_time) STRAIGHT_JOIN workspace_users pu ON pu.workspace_id = pa.workspace_id AND pu.user_id = pa.user_id AND pu.status = 'active' WHERE pa.workspace_id = $w.id AND pa.created_at >= $d AND pa.action NOT LIKE 'admin.%')"; }

/** دخول الدعم إلى الشركة أو بحساب أحد أعضائها خلال سنة، لمالك الشركة. سبب الدخول يظهر فقط لما سُجّل بعد إعلام الدعم بأن المالك يراه */
function po_support_log(int $wid): array
{
    $st = db()->prepare("SELECT a.created_at, a.details, a.user_id, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.workspace_id = ? AND a.action = 'admin.ws_enter' AND a.created_at > NOW() - INTERVAL 365 DAY ORDER BY a.id DESC LIMIT 30"); $st->execute([$wid]); $o = [];
    $cn = db()->prepare("SELECT COUNT(*) FROM activity_log WHERE workspace_id = ? AND user_id = ? AND created_at BETWEEN ? AND ? + INTERVAL 2 HOUR AND action NOT LIKE 'admin.%'");
    foreach ($st->fetchAll() as $r) { $cn->execute([$wid, (int)$r['user_id'], $r['created_at'], $r['created_at']]); $p = (preg_split('/ [—·] /u', (string)$r['details'], 2) ?: ['']); $o[] = ['at' => $r['created_at'], 'by' => (string)$r['name'], 'why' => $p[1] ?? '', 'n' => (int)$cn->fetchColumn(), 'as' => '']; }
    $st = db()->prepare("SELECT u.email, u.name FROM workspace_users wu JOIN users u ON u.id = wu.user_id WHERE wu.workspace_id = ? AND wu.status = 'active'"); $st->execute([$wid]); $mem = $st->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($mem) foreach (db()->query("SELECT a.created_at, a.details, u.name FROM activity_log a LEFT JOIN users u ON u.id = a.user_id WHERE a.action = 'admin.impersonate' AND a.created_at > NOW() - INTERVAL 365 DAY ORDER BY a.id DESC LIMIT 500") as $r) {
        $m = explode(' - ', (string)$r['details'], 2)[0]; if (isset($mem[$m])) $o[] = ['at' => $r['created_at'], 'by' => (string)$r['name'], 'why' => '', 'n' => null, 'as' => (string)$mem[$m]];
    }
    usort($o, function ($a, $b) { return strcmp((string)$b['at'], (string)$a['at']); }); return array_slice($o, 0, 30);
}

/* ---------- مكتبات مضمّنة: إصداراتها في app/vendor/versions.json، وreviewed ما رُوجع ولا يمسّنا ---------- */
function libs_list(): array { static $l = null; return $l ?? ($l = json_decode((string)@file_get_contents(ROOT_DIR . '/app/vendor/versions.json'), true) ?: []); }
function libs_state(): array { $j = json_decode((string)setting('libs_check', ''), true) ?: []; return ['at' => (int)($j['at'] ?? 0), 'bad' => (array)($j['bad'] ?? [])]; }
/** يسأل قاعدة OSV العامة عن كل الإصدارات في طلب واحد. يرجع عدد الثغرات غير المراجعة، أو null إن تعذّر */
function libs_check(): ?int
{
    $l = libs_list(); if (!$l) return null; $q = []; foreach ($l as $x) $q[] = ['package' => ['name' => $x['name'], 'ecosystem' => $x['eco']], 'version' => $x['v']];
    $c = net_curl_init('https://api.osv.dev/v1/querybatch'); if (!$c) return null;
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['queries' => $q]), CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 6]);
    $b = curl_exec($c); $code = (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE); curl_close($c);
    $r = $code === 200 ? (json_decode((string)$b, true)['results'] ?? null) : null; if (!is_array($r) || count($r) !== count($l)) return null;
    $bad = []; foreach ($l as $i => $x) foreach ((array)($r[$i]['vulns'] ?? []) as $v) { $id = (string)($v['id'] ?? ''); if (preg_match('/^[A-Za-z0-9-]{4,60}$/', $id) && !isset($x['reviewed'][$id])) $bad[] = ['n' => $x['name'], 'v' => $x['v'], 'id' => $id]; }
    save_setting('libs_check', json_encode(['at' => time(), 'bad' => array_slice($bad, 0, 40)])); return count($bad);
}
/** من التشغيل الدوري: مرة في الأسبوع، ومحاولة واحدة في اليوم إن تعذّر الوصول */
function libs_tick(): string
{
    if ((defined('DEMO_MODE') && DEMO_MODE) || time() - libs_state()['at'] < 7 * 86400 || time() - (int)setting('libs_try', '0') < 86400) return '';
    save_setting('libs_try', (string)time()); $n = libs_check(); return $n === null ? 'libs=error' : 'libs vulns=' . $n;
}
