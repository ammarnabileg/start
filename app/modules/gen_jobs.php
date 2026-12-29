<?php
/* طلبات توليد الصور والفيديو التي بدأت عند المزود (مدفوعة): رقم الطلب محفوظ في القاعدة،
   فيصل الناتج إلى مكتبة الشركة ولو خرج المستخدم أو أغلق الصفحة. المتابعة قراءة فقط: لا تبدأ طلبًا ولا تصرف شيئًا */

function gen_job_add(int $wid, int $uid, string $provider, string $id): void
{
    $ins = function () use ($wid, $uid, $provider, $id) { db()->prepare("INSERT IGNORE INTO ai_gen_jobs (workspace_id, user_id, provider, req_id, created_at) VALUES (?, ?, ?, ?, NOW())")->execute([$wid, $uid, $provider, $id]); };
    try { $ins(); } catch (Throwable $e) {
        try {
            db()->exec("CREATE TABLE IF NOT EXISTS ai_gen_jobs (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, user_id INT UNSIGNED NOT NULL DEFAULT 0, provider VARCHAR(20) NOT NULL, req_id VARCHAR(110) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, status VARCHAR(12) NOT NULL DEFAULT 'open', tries SMALLINT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL, done_at DATETIME NULL, UNIQUE KEY req (provider, req_id), KEY due (status, created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $ins();
        } catch (Throwable $e2) { error_log('gen_job_add: ' . $e2->getMessage()); } // الطلب نفسه بدأ: لا نوقفه لأن التسجيل فشل
    }
}

function gen_job_end(string $provider, string $id, string $status): void
{
    try { db()->prepare("UPDATE ai_gen_jobs SET status = ?, done_at = NOW() WHERE provider = ? AND req_id = ? AND status = 'open'")->execute([$status, $provider, $id]); } catch (Throwable $e) {}
}

/** شركة الطلب إن كان مفتوحًا وبدأه هذا المستخدم نفسه، وإلا 0. تُستعمل حين تضيع الجلسة */
function gen_job_ws(string $provider, string $id, int $uid): int
{
    try { $q = db()->prepare("SELECT workspace_id FROM ai_gen_jobs WHERE provider = ? AND req_id = ? AND user_id = ? AND status = 'open'"); $q->execute([$provider, $id, $uid]); return (int)$q->fetchColumn(); } catch (Throwable $e) { return 0; }
}

/** حالة طلب Higgsfield، وعند اكتماله يُحفظ في مكتبة الشركة الحالية */
function gen_hf_poll(string $id): array
{
    $hf = connector('higgsfield'); if (!$hf) throw new RuntimeException('no connector');
    $r = hf_request($hf['credentials'], 'GET', '/requests/' . $id . '/status'); $st = (string)($r['status'] ?? '');
    if (in_array($st, ['failed', 'nsfw', 'canceled'], true)) return ['status' => 'failed'];
    if ($st !== 'completed') return ['status' => 'in_progress', 'names' => []];
    $urls = array_values(array_filter(array_map(function ($i) { return (string)($i['url'] ?? ''); }, $r['images'] ?? []))); if (!empty($r['video']['url'])) $urls[] = (string)$r['video']['url'];
    $names = []; foreach ($urls as $u) if ($n = hf_lib_save((int)ws('id'), $u)) $names[] = $n;
    return ['status' => $names ? 'completed' : 'in_progress', 'names' => $names];
}

/** الطلبات التي تركتها الصفحة: نسأل المزود عنها ونحفظ ما اكتمل. $max حتى لا يطول التشغيل الدوري */
function gen_jobs_tick(int $max = 12): string
{
    try {
        db()->exec("UPDATE ai_gen_jobs SET status = 'expired', done_at = NOW() WHERE status = 'open' AND (created_at < NOW() - INTERVAL 6 DAY OR tries >= 60)");
        $rows = db()->query("SELECT * FROM ai_gen_jobs WHERE status = 'open' AND created_at < NOW() - INTERVAL 10 MINUTE ORDER BY tries, id LIMIT " . (int)$max)->fetchAll();
    } catch (Throwable $e) { return ''; } // لا جدول بعد = لا طلبات
    $ok = 0; $bad = 0; $t0 = microtime(true);
    foreach ($rows as $j) {
        if (microtime(true) - $t0 > 60) break;
        $id = (string)$j['req_id']; $wid = (int)$j['workspace_id']; $lk = 'vp' . substr(md5(($j['provider'] === 'openrouter' ? 'orv-' : '') . $id), 0, 10); // القفل نفسه في الصفحة: لا يُنزَّل الملف مرتين
        if (!ai_lock($lk, $wid)) continue;
        try {
            db()->prepare('UPDATE ai_gen_jobs SET tries = tries + 1 WHERE id = ?')->execute([$j['id']]);
            $q = db()->prepare('SELECT status FROM ai_gen_jobs WHERE id = ?'); $q->execute([$j['id']]); if ($q->fetchColumn() !== 'open') continue; // استلمته الصفحة للتو
            $r = ai_as_workspace($wid, function () use ($j, $id) { return $j['provider'] === 'openrouter' ? vid_or_poll($id) : gen_hf_poll($id); });
            if ($r === null) { gen_job_end((string)$j['provider'], $id, 'expired'); continue; } // حُذفت الشركة
            if ($r['status'] === 'completed') { gen_job_end((string)$j['provider'], $id, 'done'); $ok++; if (function_exists('media_sync_ai')) ai_as_workspace($wid, function () use ($wid) { media_sync_ai($wid); }); }
            elseif ($r['status'] === 'failed' && isset($r['names']) && (int)$j['tries'] < 12) continue; // اكتمل ودُفع وتعذّر تنزيله الآن: نعيد في المرة القادمة
            elseif ($r['status'] === 'failed') { gen_job_end((string)$j['provider'], $id, 'failed'); $bad++; }
        } catch (Throwable $e) { error_log('gen_jobs_tick #' . (int)$j['id'] . ': ' . mb_substr($e->getMessage(), 0, 160)); } finally { ai_unlock($lk, $wid); }
    }
    return $ok || $bad ? 'gen_jobs saved=' . $ok . ' failed=' . $bad : '';
}
