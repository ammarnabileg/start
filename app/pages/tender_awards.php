<?php
/* ترسيات العقود: أخبار ترسيات العقود في دول الخليج (العميل · الشركة الفائزة · القيمة · تاريخ الترسية) — تُجمع مجانًا من GCC Tender News */
$mgr = is_ws_owner();
$J = function (array $d, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? '');
    // تحديث تلقائي خلفي: بيشتغل مع فتح الصفحة، محمي بالساعة داخليًا
    if ($a === 'autopull' && function_exists('tnd_awards_tick')) {
        session_write_close(); ignore_user_abort(true); @set_time_limit(300);
        $new = 0;
        try { $r = tnd_awards_tick(); if (preg_match('/\+(\d+)\//', $r, $m)) $new = (int)$m[1]; } catch (Throwable $e) {}
        $J(['ok' => true, 'new' => $new, 'at' => (string)setting('awards_pulled_at', '')]);
    }
    if ($a === 'pull' && $mgr && function_exists('tnd_awards_pull_now')) {
        // السحب الكامل بياخد دقيقتين تقريبًا: نرد فورًا ونكمّل في الخلفية لو السيرفر يسمح
        if (function_exists('tnd_bg_respond') && tnd_bg_respond(['ok' => true, 'bg' => true])) { try { tnd_awards_pull_now(); } catch (Throwable $e) {} exit; }
        session_write_close(); ignore_user_abort(true);
        try { @set_time_limit(300); $res = tnd_awards_pull_now(); $J(['ok' => true, 'res' => $res]); }
        catch (Throwable $e) { $J(['ok' => false, 'error' => $e->getMessage()], 400); }
    }
    $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}

// صفحة تفاصيل ترسية واحدة (جوه الموقع، من غير ما نودّي المستخدم للمصدر)
$aid = (int)($_GET['id'] ?? 0);
if ($aid > 0) {
    @set_time_limit(60);
    $aw = tnd_award_get($aid);
    if (!$aw) { flash('error', t('الترسية غير موجودة.')); redirect(url('tender_awards')); }
    render(mb_strimwidth((string)$aw['title'], 0, 70, '…'), 'tender_awards', function () use ($aw) {
        $d = $aw['detail_arr']; $fl = tnd_country_flag((string)$aw['country']);
        $facts = $d['facts'] ?: array_values(array_filter([
            [t('العميل'), (string)$aw['client']], [t('الشركة الفائزة'), (string)$aw['winner']], [t('القيمة'), (string)$aw['value_text']],
            [t('تاريخ الترسية'), $aw['awarded_at'] ? fmt_date($aw['awarded_at'], 'd/m/Y') : ''],
        ], function ($x) { return $x[1] !== ''; }));
        ?>
        <style>
          .awd{max-width:820px;display:flex;flex-direction:column;gap:1rem}
          .awd-back{display:inline-flex;align-items:center;gap:.3rem;font-size:.82rem;font-weight:600;color:#2563eb;width:max-content}
          .awd-head{display:flex;gap:.6rem;align-items:flex-start}
          .awd-head h1{font-size:1.25rem;font-weight:800;line-height:1.6;color:#0f172a}.dark .awd-head h1{color:#f1f5f9}
          .awd-meta{display:flex;flex-wrap:wrap;gap:.4rem}
          .awd-chip{display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;font-weight:600;color:#475569;background:#f1f5f9;border-radius:8px;padding:.25rem .55rem}
          .dark .awd-chip{background:#1e293b;color:#cbd5e1}
          .awd-facts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.6rem}
          @media(max-width:640px){.awd-facts{grid-template-columns:1fr}}
          .awd-fact{border:1px solid #e2e8f0;border-radius:14px;background:#fff;padding:.8rem .9rem}
          .dark .awd-fact{background:#0f172a;border-color:rgb(255 255 255/.1)}
          .awd-fact dt{font-size:.72rem;color:#94a3b8;margin-bottom:.25rem}
          .awd-fact dd{font-size:.88rem;font-weight:700;color:#0f172a;line-height:1.6}.dark .awd-fact dd{color:#e2e8f0}
          .awd-box{border:1px solid #e2e8f0;border-radius:16px;background:#fff;padding:1rem 1.1rem}
          .dark .awd-box{background:#0f172a;border-color:rgb(255 255 255/.1)}
          .awd-box h2{font-size:.95rem;font-weight:800;color:#0f172a;margin-bottom:.5rem}.dark .awd-box h2{color:#f1f5f9}
          .awd-box p{font-size:.9rem;line-height:1.95;color:#334155;margin-bottom:.7rem}.dark .awd-box p{color:#cbd5e1}
          .awd-box p:last-child{margin-bottom:0}
          .awd-src{font-size:.78rem;color:#64748b}
        </style>
        <div class="awd">
          <a class="awd-back" href="<?= e(url('tender_awards')) ?>">→ <?= e(t('رجوع لكل الترسيات')) ?></a>
          <div class="awd-head"><?php if ($fl): ?><span class="text-2xl leading-10"><?= $fl ?></span><?php endif; ?><h1 dir="auto"><?= e((string)$aw['title']) ?></h1></div>
          <div class="awd-meta">
            <?php if ($aw['country']): ?><span class="awd-chip"><?= e(tnd_country_name((string)$aw['country'], false)) ?></span><?php endif; ?>
            <?php if ($aw['sector']): ?><span class="awd-chip"><?= ui_icon('spark', 'w-3.5 h-3.5') ?><?= e((string)$aw['sector']) ?></span><?php endif; ?>
            <?php if ($aw['published_at']): ?><span class="awd-chip"><?= e(t('نُشر: %s', fmt_date($aw['published_at'], 'd/m/Y'))) ?></span><?php endif; ?>
          </div>
          <?php if ($facts): ?><dl class="awd-facts"><?php foreach ($facts as [$k, $v]): ?><div class="awd-fact"><dt><?= e($k) ?></dt><dd dir="auto"><?= e($v) ?></dd></div><?php endforeach; ?></dl><?php endif; ?>
          <?php if ($d['scope'] !== ''): ?><div class="awd-box"><h2><?= e(t('نطاق العقد')) ?></h2><p dir="auto"><?= e($d['scope']) ?></p></div><?php endif; ?>
          <?php if ($d['story']): ?><div class="awd-box"><h2><?= e(t('الخبر الكامل')) ?></h2><?php foreach ($d['story'] as $p): ?><p dir="auto"><?= e($p) ?></p><?php endforeach; ?>
            <?php if ($d['sources']): ?><p class="awd-src"><?= e(t('المصادر: %s', implode('، ', $d['sources']))) ?></p><?php endif; ?></div>
          <?php elseif (!$d['facts']): ?><div class="awd-box"><p><?= e(t('تعذّر تحميل تفاصيل الخبر الآن. حاول تاني بعد شوية.')) ?></p></div><?php endif; ?>
        </div>
        <?php
    });
    return;
}

$co = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)($_GET['co'] ?? '')));
$counts = tnd_awards_counts();
$rows = tnd_awards_list($co, 500);

render(t('ترسيات العقود'), 'tender_awards', function () use ($rows, $co, $counts, $mgr) {
    // أحدث ترسية + إجمالي هذا الشهر
    $month = gmdate('Y-m'); $mNew = 0; foreach ($rows as $r) if (strpos((string)$r['awarded_at'], $month) === 0) $mNew++;
    $awAge = function_exists('tnd_pull_age') ? tnd_pull_age('awards_pulled_at') : null;
    $ago = function ($sec) { if ($sec === null) return t('لسه ماوصلش بيانات'); if ($sec < 3600) return t('من %s دقيقة', max(1, intdiv($sec, 60))); if ($sec < 86400) return t('من %s ساعة', intdiv($sec, 3600)); return t('من %s يوم', intdiv($sec, 86400)); };
    ?>
    <style>
      .aw-wrap{display:flex;flex-direction:column;gap:1rem}
      .aw-intro{font-size:.85rem;color:var(--tmut,#64748b);line-height:1.7;max-width:60ch}
      .aw-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:.6rem}
      @media(max-width:720px){.aw-stats{grid-template-columns:repeat(2,1fr)}}
      .aw-stat{border:1px solid var(--tline,#e2e8f0);border-radius:14px;background:var(--tbg,#fff);padding:.8rem .9rem}
      .aw-stat .n{font-size:1.5rem;font-weight:800;color:#0f172a;line-height:1.1}
      .dark .aw-stat .n{color:#f1f5f9}
      .aw-stat .l{font-size:.72rem;color:#64748b;margin-top:.15rem}
      .aw-bar{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem}
      .aw-chip{display:inline-flex;align-items:center;gap:.35rem;padding:.35rem .7rem;border-radius:999px;border:1px solid #e2e8f0;background:#fff;font-size:.8rem;font-weight:600;color:#475569;cursor:pointer;transition:.12s}
      .aw-chip:hover{border-color:#93c5fd}.aw-chip.on{background:#eff6ff;border-color:#bfdbfe;color:#1d4ed8}
      .dark .aw-chip{background:#0b1220;border-color:rgb(255 255 255/.1);color:#cbd5e1}.dark .aw-chip.on{background:rgb(37 99 235/.15);color:#93c5fd}
      .aw-chip em{font-style:normal;font-size:.7rem;background:rgba(0,0,0,.06);border-radius:99px;padding:0 .4rem}
      .aw-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:.85rem}
      .aw-card{display:flex;flex-direction:column;gap:.6rem;border:1px solid #e2e8f0;border-radius:16px;background:#fff;padding:1rem;transition:.15s}
      .aw-card:hover{border-color:#bfdbfe;box-shadow:0 10px 30px -14px rgb(15 23 42/.22)}
      .dark .aw-card{background:#0f172a;border-color:rgb(255 255 255/.1)}
      .aw-top{display:flex;align-items:flex-start;gap:.5rem}
      .aw-flag{font-size:1.15rem;line-height:1.4;flex:none}
      .aw-ttl{font-size:.92rem;font-weight:700;color:#0f172a;line-height:1.5;flex:1}
      .dark .aw-ttl{color:#f1f5f9}
      .aw-sec{display:inline-flex;align-items:center;gap:.3rem;font-size:.7rem;color:#64748b;flex:none;white-space:nowrap}
      .aw-rows{display:flex;flex-direction:column;gap:.35rem;font-size:.8rem}
      .aw-r{display:flex;gap:.5rem;align-items:baseline}
      .aw-r .k{color:#94a3b8;font-size:.72rem;flex:none;min-width:5.2rem}
      .aw-r .v{color:#334155;line-height:1.5}.dark .aw-r .v{color:#cbd5e1}
      .aw-win{font-weight:700;color:#0f172a}.dark .aw-win{color:#e2e8f0}
      .aw-val{font-weight:700;color:#047857}.dark .aw-val{color:#6ee7b7}
      .aw-foot{display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-top:.1rem;padding-top:.5rem;border-top:1px dashed #e2e8f0}
      .dark .aw-foot{border-color:rgb(255 255 255/.1)}
      .aw-date{font-size:.72rem;color:#94a3b8}
      .aw-src{display:inline-flex;align-items:center;gap:.25rem;font-size:.75rem;font-weight:600;color:#2563eb}.aw-src:hover{text-decoration:underline}
      .aw-empty{padding:3rem 1rem;text-align:center;color:#94a3b8;font-size:.9rem}
      .aw-upd{display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;color:#64748b;white-space:nowrap}.aw-upd svg{color:#94a3b8;flex:none}
      .js-aw-pull[disabled] svg{animation:awspin 1s linear infinite}@keyframes awspin{to{transform:rotate(360deg)}}
    </style>
    <div class="aw-wrap">
      <div class="flex items-start justify-between gap-3 flex-wrap">
        <p class="aw-intro"><?= e(t('آخر ترسيات العقود في دول الخليج: مين كسب العقد، وبكام، ومع مين.')) ?></p>
        <div class="flex items-center gap-2 flex-wrap">
          <span class="aw-upd"><?= ui_icon('timer', 'w-3.5 h-3.5') ?><span data-aw-ago><?= e($awAge === null ? t('لسه ماوصلش بيانات') : t('آخر تحديث %s', $ago($awAge))) ?></span></span>
          <?php if ($mgr): ?><button type="button" class="btn-primary !py-2 js-aw-pull"><?= ui_icon('refresh', 'w-4 h-4') ?><span><?= e(t('تحديث')) ?></span></button><?php endif; ?>
        </div>
      </div>

      <div class="aw-stats">
        <div class="aw-stat"><div class="n"><?= number_format((int)$counts['all']) ?></div><div class="l"><?= e(t('إجمالي الترسيات')) ?></div></div>
        <div class="aw-stat"><div class="n"><?= number_format($mNew) ?></div><div class="l"><?= e(t('ترسيات هذا الشهر')) ?></div></div>
        <div class="aw-stat"><div class="n"><?= number_format(count($counts['by'])) ?></div><div class="l"><?= e(t('دول مغطّاة')) ?></div></div>
        <div class="aw-stat"><div class="n" dir="ltr"><?php $top = $counts['by'] ? array_key_first($counts['by']) : ''; echo $top ? tnd_country_flag($top) . ' ' . number_format((int)reset($counts['by'])) : '—'; ?></div><div class="l"><?= e(t('الأكثر ترسيةً')) ?></div></div>
      </div>

      <?php if ($counts['by']): ?>
      <div class="aw-bar">
        <a href="<?= e(url('tender_awards')) ?>" class="aw-chip <?= $co === '' ? 'on' : '' ?>"><?= e(t('كل الدول')) ?><em><?= number_format((int)$counts['all']) ?></em></a>
        <?php foreach ($counts['by'] as $code => $n): ?>
        <a href="<?= e(url('tender_awards', ['co' => $code])) ?>" class="aw-chip <?= $co === $code ? 'on' : '' ?>"><?= tnd_country_flag($code) ?> <?= e(tnd_country_name($code, false)) ?><em><?= number_format((int)$n) ?></em></a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <?php if (!$rows): ?>
        <div class="card aw-empty"><?= e($counts['all'] ? t('لا توجد ترسيات في هذه الدولة.') : t('لسه مفيش ترسيات محمّلة. هتظهر خلال ساعات، أو حدّثها دلوقتي لو إنت صاحب الشركة.')) ?></div>
      <?php else: ?>
      <div class="aw-grid">
        <?php foreach ($rows as $r):
          $fl = tnd_country_flag((string)$r['country']); $url = (string)$r['url'];
          $aw = $r['awarded_at'] ? fmt_date($r['awarded_at'], 'd/m/Y') : ''; $pub = $r['published_at'] ? fmt_date($r['published_at'], 'd/m/Y') : ''; ?>
        <article class="aw-card">
          <div class="aw-top">
            <?php if ($fl): ?><span class="aw-flag" title="<?= e(tnd_country_name((string)$r['country'], false)) ?>"><?= $fl ?></span><?php endif; ?>
            <h3 class="aw-ttl" dir="auto"><a href="<?= e(url('tender_awards', ['id' => (int)$r['id']])) ?>"><?= e((string)$r['title']) ?></a></h3>
            <?php if ($r['sector']): ?><span class="aw-sec"><?= ui_icon('spark', 'w-3.5 h-3.5') ?><?= e((string)$r['sector']) ?></span><?php endif; ?>
          </div>
          <div class="aw-rows">
            <?php if ($r['client']): ?><div class="aw-r"><span class="k"><?= e(t('العميل')) ?></span><span class="v"><?= e((string)$r['client']) ?></span></div><?php endif; ?>
            <?php if ($r['winner']): ?><div class="aw-r"><span class="k"><?= e(t('الشركة الفائزة')) ?></span><span class="v aw-win"><?= e((string)$r['winner']) ?></span></div><?php endif; ?>
            <?php if ($r['value_text']): ?><div class="aw-r"><span class="k"><?= e(t('القيمة')) ?></span><span class="v aw-val"><?= e((string)$r['value_text']) ?></span></div><?php endif; ?>
          </div>
          <div class="aw-foot">
            <span class="aw-date"><?= $aw ? e(t('تاريخ الترسية: %s', $aw)) : ($pub ? e(t('نُشر: %s', $pub)) : '') ?></span>
            <a class="aw-src" href="<?= e(url('tender_awards', ['id' => (int)$r['id']])) ?>"><?= e(t('التفاصيل')) ?> ←</a>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>

    <script>
    (function () {
      // تحديث تلقائي خلفي عند فتح الصفحة (محمي بالساعة على السيرفر)
      var u = <?= json_encode(url('tender_awards'), JSON_UNESCAPED_SLASHES) ?>, cs = <?= json_encode(csrf_token()) ?>;
      var d = new FormData(); d.append('_csrf', cs); d.append('action', 'autopull');
      fetch(u, { method: 'POST', body: d, credentials: 'same-origin', keepalive: true }).then(function (r) { return r.json(); }).then(function (j) {
        if (j && j.ok && j.new > 0) setTimeout(function () { location.reload(); }, 1200);
      }).catch(function () {});
    })();
    </script>
    <?php if ($mgr): ?>
    <script>
    (function () {
      var C = <?= json_encode(['csrf' => csrf_token(), 'url' => url('tender_awards'), 'err' => t('حصلت مشكلة.'), 'busy' => t('بنحدّث…'), 'done' => t('تمّ تحديث الترسيات ✓'), 'none' => t('مفيش ترسيات جديدة دلوقتي.'), 'bg' => t('بدأ التحديث، الترسيات هتظهر خلال دقيقتين تقريبًا.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      var b = document.querySelector('.js-aw-pull'); if (!b) return;
      b.addEventListener('click', function () {
        if (b.dataset.busy) return; b.dataset.busy = '1'; var s = b.querySelector('span'), o = s ? s.textContent : ''; if (s) s.textContent = C.busy; b.disabled = true;
        var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', 'pull');
        fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) {
          if (!j || !j.ok) { b.disabled = false; delete b.dataset.busy; if (s) s.textContent = o; window.fxToast && fxToast((j && j.error) || C.err, 'error'); return; }
          if (j.bg) { window.fxToast && fxToast(C.bg, 'success'); setTimeout(function () { location.reload(); }, 120000); return; }
          var n = (j.res && j.res.new) || 0;
          window.fxToast && fxToast(n > 0 ? C.done : C.none, 'success');
          if (n > 0 || (j.res && j.res.updated)) setTimeout(function () { location.reload(); }, 800);
          else { b.disabled = false; delete b.dataset.busy; if (s) s.textContent = o; }
        }).catch(function () { b.disabled = false; delete b.dataset.busy; if (s) s.textContent = o; window.fxToast && fxToast(C.err, 'error'); });
      });
    })();
    </script>
    <?php endif; ?>
    <?php
});
