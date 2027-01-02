<?php
/**
 * هيكل الصفحة أثناء انتظار خدمة النشر: يظهر فورًا، ثم يُجلب المحتوى بطلب ثانٍ للرابط نفسه (X-Warm)، ثم تُفتح الصفحة كاملة من النسخة المحفوظة.
 * لا يظهر إن وُجدت نسخة محفوظة صالحة. الصلاحيات تُطبّق في الطلبين لأن كليهما يمر بالصفحة نفسها.
 */
function page_wait_on(string $title, string $active, string $key): void
{
    $k = 'warm_' . $key . '_' . (int)ws('id');
    if (($_SERVER['HTTP_X_WARM'] ?? '') !== '') { session_write_close(); return; } // الجلب قد يطول: لا يحبس بقية صفحات المستخدم
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET' || ($_SERVER['HTTP_SEC_FETCH_MODE'] ?? '') !== 'navigate' || is_embed() || isset($_GET['refresh'])) return;
    if ((int)($_SESSION[$k] ?? 0) > time() - 60) { unset($_SESSION[$k]); return; } // جُلبت للتو: لا هيكل مرة ثانية
    Zernio::$onMiss = function () use ($title, $active) {
        while (ob_get_level()) ob_end_clean();
        header('Cache-Control: no-store'); $GLOBALS['__keep_flash'] = true; // التنبيه يظهر في الصفحة الكاملة لا في الهيكل
        render($title, $active, function () { ?>
      <div id="pg-wait" aria-busy="true"><p class="sr-only" role="status"><?= e(t('جارٍ التحميل...')) ?></p>
        <div class="grid sm:grid-cols-2 xl:grid-cols-4 gap-3 mb-4"><?php for ($i = 0; $i < 4; $i++): ?><span class="fx-sk block h-20 rounded-2xl"></span><?php endfor; ?></div>
        <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4"><?php for ($i = 0; $i < 6; $i++): ?><div class="card p-4 space-y-3"><span class="fx-sk block h-40 rounded-xl"></span><span class="fx-sk block h-3 rounded"></span><span class="fx-sk block h-3 w-1/2 rounded"></span></div><?php endfor; ?></div></div>
      <script<?= csp_nz() ?>>(function () { var T = <?= json_encode([t('تعذّر التحميل. تحقق من اتصالك ثم أعد المحاولة.'), t('إعادة المحاولة')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, box = document.getElementById('pg-wait'), sk = box.innerHTML;
        function bad(m) { box.setAttribute('aria-busy', 'false'); box.innerHTML = '<div class="card p-8 text-center" role="alert"><p class="text-sm text-ink-700 mb-3"></p><button type="button" class="btn-ghost"></button></div>'; box.querySelector('p').textContent = m || T[0]; var b = box.querySelector('button'); b.textContent = T[1]; b.onclick = function () { box.innerHTML = sk; box.setAttribute('aria-busy', 'true'); go(); }; }
        function go() { fetch(location.href, { headers: { 'X-Warm': '1' }, credentials: 'same-origin' }).then(function (r) { if (r.redirected || (r.headers.get('content-type') || '').indexOf('json') < 0) { location.reload(); return null; } return r.json(); }).then(function (d) { if (!d) return; if (d.ok) location.reload(); else bad(d.error); }).catch(function () { bad(); }); }
        go(); })();</script>
    <?php });
    };
}
/** نهاية الجلب: يُستدعى بعد قراءة البيانات وقبل العرض */
function page_wait_done(string $key, ?string $error): void
{
    Zernio::$onMiss = null;
    if (($_SERVER['HTTP_X_WARM'] ?? '') === '') return;
    if ($error === null) { $k = 'warm_' . $key . '_' . (int)ws('id'); session_start(); $_SESSION[$k] = time(); session_write_close(); } // المفتاح قبل فتح الجلسة: قد تكون الشركة تبدّلت
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    exit(json_encode($error === null ? ['ok' => true] : ['ok' => false, 'error' => $error], JSON_UNESCAPED_UNICODE));
}
