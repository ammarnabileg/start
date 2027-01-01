<?php
/**
 * تشغيل الرد الذكي من غير cron على السيرفر: أي صفحة مفتوحة في اللوحة بتنادي هنا كل دقيقة،
 * وبيشتغل مرة واحدة كل دقيقة للشركة (قفل في الإعدادات) مهما كان عدد المستخدمين.
 */
header('Content-Type: application/json; charset=utf-8');
$wid = (int)ws('id');
$out = ['ok' => true, 'ran' => false];
if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // قبل أي اتصال بخدمة: لا تنتظر صفحات المستخدم
try {
    if ($wid && function_exists('ai_auto_enabled') && ai_auto_enabled($wid, 'reply') && ai_feature_on('auto_reply', $wid)) {
        // الرد الفوري: لو مش متسجل في Zernio، نحاول نسجله (مرة كل ساعة)
        $hk = json_decode((string)setting('ai_hook_' . $wid, ''), true) ?: [];
        if (empty($hk['on']) && (int)($hk['at'] ?? 0) < time() - 3600 && ai_lock('hooksync', $wid)) { require_once __DIR__ . '/../views/ai_agent.php'; try { ai_hook_sync($wid, true); } catch (Throwable $e) {} ai_unlock('hooksync', $wid); }
        $last = (int)setting('ai_tick_' . $wid, '0');
        if ($last < time() - 55) {
            save_setting('ai_tick_' . $wid, (string)time());
            session_write_close(); // ما نعطلش باقي طلبات المستخدم
            ignore_user_abort(true); @set_time_limit(120);
            try { $out['n'] = (int)ai_as_workspace($wid, function () use ($wid) { return ai_auto_reply($wid); }); } catch (Throwable $e) { $out['err'] = true; save_setting('ai_last_err_' . $wid, json_encode(['t' => time(), 'm' => mb_substr($e->getMessage(), 0, 200)], JSON_UNESCAPED_UNICODE)); }
            $out['ran'] = true;
        }
    }
    // قواعد الرد بالذكاء الاصطناعي (مستقلة عن «الرد الذكي» العام): مرة كل دقيقة بالكتير
    if ($wid && function_exists('acr_tick') && array_filter(acr_all($wid), function ($r) { return !empty($r['on']); }) && (int)setting('acr_tick_' . $wid, '0') < time() - 55) {
        save_setting('acr_tick_' . $wid, (string)time());
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        ignore_user_abort(true); @set_time_limit(120);
        try { $out['rules'] = (int)ai_as_workspace($wid, function () use ($wid) { $z = zernio_or_null(); return $z ? acr_tick($wid, $z) : 0; }); } catch (Throwable $e) { $out['err'] = true; save_setting('ai_last_err_' . $wid, json_encode(['t' => time(), 'm' => mb_substr($e->getMessage(), 0, 200)], JSON_UNESCAPED_UNICODE)); }
    }
} catch (Throwable $e) { error_log('ai_tick ' . $e->getMessage()); $out = ['ok' => false, 'error' => t('حدث خطأ. حاول مرة أخرى.')]; }
echo json_encode($out, JSON_UNESCAPED_UNICODE);
if ($wid && function_exists('prq_stalled') && prq_stalled()) { response_finish(); try { $z = zernio_or_null(); if ($z) prq_run($z, 100); } catch (Throwable $e) { error_log('queue redistribute: ' . $e->getMessage()); } }
if ($wid && function_exists('cp_xrun_stalled') && cp_xrun_stalled()) { response_finish(); try { $z = zernio_or_null(); if ($z) cp_xrun_go($z, 100); } catch (Throwable $e) { error_log('compose extra: ' . $e->getMessage()); } } // مواعيد إضافية لم تكتمل
// توزيع طابور توقف قبل نهايته
exit;
