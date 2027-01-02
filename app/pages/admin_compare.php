<?php
/** مقارنة كل الشركات جنب بعض (لمدير النظام بس). بيانات خدمة النشر تُجلب شركةً شركةً بعد فتح الصفحة وتُحفظ 30 دقيقة */
admin_only();
$pdo = db();
$tz = new DateTimeZone(site_timezone());
// 30 يومًا كاملة تنتهي بالأمس: اليوم الجاري لم يكتمل
$to = (new DateTime('yesterday', $tz))->format('Y-m-d'); $from = (new DateTime('-30 days', $tz))->format('Y-m-d');
$key = function (int $wid) use ($from, $to) { return 'cmp_' . $wid . '_' . md5($from . $to); };

if (isset($_GET['one'])) {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $wid = (int)in_str($_GET, 'one', 12); $out = function (array $d) { echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
    $st = $pdo->prepare('SELECT id FROM workspaces w WHERE id = ? AND ' . ws_access_where('w')); $st->execute([$wid]);
    if (!$st->fetchColumn()) { http_response_code(404); $out(['ok' => false]); }
    $old = mi_cache_get($key($wid), 1800); if (is_array($old) && !empty($old['part']) && time() - (int)($old['at'] ?? 0) > 300) $old = null; // الناقصة 5 دقائق، والكاملة 30
    $say = function (array $d) use ($out) { $out($d + ['at_t' => adm_time(gmdate('Y-m-d H:i:s', (int)($d['at'] ?? time())))]); };
    if (!isset($_GET['fresh']) && is_array($old)) $say($old);
    session_write_close(); set_time_limit(60); $t0 = microtime(true);
    $r = ['ok' => true, 'accounts' => null, 'posts' => null, 'impressions' => null, 'engagement' => null, 'unread' => null, 'unread_min' => false, 'part' => false, 'at' => time()];
    $seen = []; $n = 0;
    foreach (rp_clients($wid) as $c) {
        $z = $c['z']; $pid = $c['pid']; $k = $pid ?: 'all'; // اتصالان على الملف نفسه يُعدّان مرة واحدة
        if (isset($seen[$k])) continue; $seen[$k] = 1;
        if (++$n > 5 || microtime(true) - $t0 > 40) { $r['part'] = true; break; }
        [$acc, $e1] = an_try(function () use ($z, $pid) { return $z->request('GET', '/v1/accounts', array_filter(['profileId' => $pid]))['accounts'] ?? []; });
        if (!$e1) $r['accounts'] = (int)$r['accounts'] + count((array)$acc);
        [$d, $e2] = an_try(function () use ($z, $pid, $from, $to) { return an_daily_metrics($z, array_filter(['profileId' => $pid, 'fromDate' => $from, 'toDate' => $to])); });
        if (!$e2) { foreach (['impressions', 'engagement', 'posts'] as $f) $r[$f] = (float)$r[$f];
            foreach ((array)$d as $row) { $m = (array)($row['metrics'] ?? []); $r['impressions'] += (float)($m['impressions'] ?? 0); $r['engagement'] += an_engagement($m); $r['posts'] += (int)($row['postCount'] ?? 0); } }
        [$cv, $e3] = an_try(function () use ($z, $pid) { return $z->conversations(array_filter(['limit' => 50, 'profileId' => $pid])); });
        if (!$e3) { $r['unread'] = (int)$r['unread']; $l = (array)($cv['data'] ?? []); foreach ($l as $x) $r['unread'] += (int)($x['unreadCount'] ?? 0); if (count($l) >= 50) $r['unread_min'] = true; } // أحدث 50 محادثة فقط: الرقم حد أدنى
        if ($e1 || $e2 || $e3) { $r['part'] = true; $r['why'] = mb_substr((string)($e1 ?: ($e2 ?: $e3)), 0, 160); }
    }
    if (!$r['part'] || !is_array($old) || !empty($old['part'])) mi_cache_put($key($wid), $r); // الناقصة لا تمحو كاملة ما زالت صالحة
    $say($r);
}

$rows = $pdo->query("SELECT w.id, w.name, (SELECT COUNT(*) FROM workspace_users wu WHERE wu.workspace_id = w.id AND wu.status = 'active') AS team,
    (SELECT MAX(created_at) FROM activity_log a WHERE a.workspace_id = w.id) AS last_activity,
    (SELECT COUNT(*) FROM connectors c WHERE c.workspace_id = w.id AND c.provider = 'zernio') AS conns
    FROM workspaces w WHERE " . ws_access_where('w') . ' ORDER BY w.name')->fetchAll();

render(t('مقارنة الشركات'), 'admin_compare', function () use ($rows, $from, $to) {
    $cols = ['accounts' => t('حسابات مربوطة'), 'posts' => t('المنشورات'), 'impressions' => t('مرات الظهور'), 'engagement' => t('التفاعل'), 'unread' => t('رسائل غير مقروءة'), 'team' => t('أعضاء الفريق')];
    $on = count(array_filter($rows, function ($r) { return (int)$r['conns'] > 0; }));
    ?>
    <header class="ui-head"><div><h1><?= e(t('مقارنة الشركات')) ?></h1><p><?= e(t('الشركات النشطة فقط. المنشورات والظهور والتفاعل خلال 30 يومًا كاملة:')) ?> <bdi dir="ltr"><?= e(adm_day($from) . ' - ' . adm_day($to)) ?></bdi></p></div>
      <div><button type="button" class="btn-ghost" id="cm-re"<?= $on ? '' : ' hidden' ?>><?= ui_icon('refresh', 'w-4 h-4') ?> <?= e(t('تحديث الأرقام')) ?></button></div></header>
    <?php if (!$rows) { echo '<div class="card">' . ui_empty(t('لا توجد شركات نشطة للمقارنة'), t('اعتمد شركة من صفحة الشركات، ثم ارجع إلى هنا.'), 'building') . '</div>'; return; } ?>
    <p id="cm-st" class="text-sm text-ink-500 mb-3" role="status"><?= e(t('عدد الشركات: %s · مربوطة بخدمة النشر: %s', count($rows), $on)) ?></p>
    <label class="adx-sort"><span class="shrink-0"><?= e(t('رتّب حسب')) ?></span><select class="input" id="cm-sort"><option value="name"><?= e(t('الشركة')) ?></option><?php foreach ($cols + ['last' => t('آخر نشاط')] as $k => $l): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endforeach; ?></select></label>
    <div class="card overflow-x-auto" tabindex="0" role="region" aria-label="<?= e(t('جدول المقارنة')) ?>"><table class="t-stack adx-cm w-full text-sm" id="cm" data-no-search>
      <thead class="text-xs text-ink-500 border-b border-ink-200"><tr><th scope="col" class="text-start py-3 px-4" aria-sort="ascending"><button type="button" data-s="name"><?= e(t('الشركة')) ?></button></th>
        <?php foreach ($cols as $k => $l): ?><th scope="col" class="text-end py-3 px-3 whitespace-nowrap"><button type="button" data-s="<?= $k ?>"><?= e($l) ?></button></th><?php endforeach; ?><th scope="col" class="text-end py-3 px-4 whitespace-nowrap"><button type="button" data-s="last"><?= e(t('آخر نشاط')) ?></button></th></tr></thead>
      <tbody class="divide-y divide-ink-100"><?php foreach ($rows as $r): ?>
        <tr data-id="<?= (int)$r['id'] ?>" data-on="<?= (int)((int)$r['conns'] > 0) ?>" data-name="<?= e($r['name']) ?>" data-team="<?= (int)$r['team'] ?>" data-last="<?= $r['last_activity'] ? (int)strtotime($r['last_activity'] . ' UTC') : 0 ?>">
          <th scope="row" class="py-3 px-4 text-start font-semibold text-ink-900"><?= e($r['name']) ?><span class="block text-xs font-normal text-ink-500" data-st><?= e((int)$r['conns'] > 0 ? t('تُحمَّل عند ظهورها') : t('غير مربوطة بخدمة النشر')) ?></span></th>
          <?php foreach ($cols as $k => $l): ?><td data-l="<?= e($l) ?>" class="py-3 px-3 text-end tabular-nums text-ink-800" data-c="<?= $k ?>"><?php if ($k === 'team') echo (int)$r['team']; elseif ((int)$r['conns'] > 0) echo '<span class="ds-skel" style="display:inline-block;width:3rem;height:.9rem"></span>'; else echo '<span class="text-ink-500">' . e(t('لا بيانات')) . '</span>'; ?></td><?php endforeach; ?>
          <td data-l="<?= e(t('آخر نشاط')) ?>" class="py-3 px-4 text-end text-xs text-ink-500 whitespace-nowrap"><?= e(adm_time($r['last_activity'])) ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <script<?= csp_nz() ?>>
    (function () {
      var tb = document.querySelector('#cm tbody'), st = document.getElementById('cm-st'), T = <?= json_encode(['none' => t('لا بيانات'), 'part' => t('بيانات ناقصة. حدّث الأرقام لاحقًا'), 'fail' => t('تعذّر جلب البيانات'), 'ok' => t('مكتملة'), 'slow' => t('انتهت المهلة، حدّث الأرقام'), 'net' => t('تعذّر الاتصال، حدّث الأرقام'), 'load' => t('جارٍ التحميل…'), 'prog' => t('جُلبت بيانات %1 من %2 شركة'), 'min' => t('%s على الأقل'), 'at' => t('آخر تحديث %s')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      var U = <?= json_encode(url('admin_compare'), JSON_HEX_TAG) ?>, F = ['accounts', 'posts', 'impressions', 'engagement', 'unread'], nf = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 }), re = document.getElementById('cm-re'), Q = [], run = 0, sorted = '';
      function one(tr, fresh) {
        var s = tr.querySelector('[data-st]'); s.textContent = T.load;
        var ac = window.AbortController ? new AbortController() : null, tm = ac && setTimeout(function () { ac.abort(); }, 75000);
        return fetch(U + '&one=' + tr.dataset.id + (fresh ? '&fresh=1' : ''), { signal: ac ? ac.signal : undefined, headers: { 'X-Requested-With': 'fetch', Accept: 'application/json' } }).then(function (r) { clearTimeout(tm); if (!r.ok) throw 0; return r.json(); }).then(function (d) {
          F.forEach(function (k) { var v = d[k], c = tr.querySelector('[data-c="' + k + '"]'); tr.dataset[k] = v == null ? '' : v; c.textContent = v == null ? T.none : (k === 'unread' && d.unread_min ? T.min.replace('%s', nf.format(v)) : nf.format(v)); });
          var none = F.every(function (k) { return d[k] == null; }); s.textContent = none ? T.fail + (d.why ? ': ' + d.why : '') : (d.part ? T.part + (d.why ? ' (' + d.why + ')' : '') : T.ok) + (d.at_t ? ' · ' + T.at.replace('%s', d.at_t) : '');
        }).catch(function (e) { F.forEach(function (k) { tr.dataset[k] = ''; tr.querySelector('[data-c="' + k + '"]').textContent = T.none; }); s.textContent = T.fail + ': ' + (e && e.name === 'AbortError' ? T.slow : T.net); });
      }
      // تُطلب أرقام الشركة عند ظهور صفها فقط، ثلاث شركات في الوقت نفسه. الترتيب بعمود من خدمة النشر يحتاج الكل فيطلب الباقي
      var on = [].slice.call(tb.querySelectorAll('tr[data-on="1"]')), io = window.IntersectionObserver ? new IntersectionObserver(function (l) { l.forEach(function (x) { if (x.isIntersecting) want(x.target); }); }, { rootMargin: '150px' }) : null;
      function want(tr, fresh) { if (io) io.unobserve(tr); if (tr._q || (tr._ok && !fresh)) return; tr._q = 1; Q.push([tr, fresh]); pump(); }
      function pump() { re.disabled = run > 0 || Q.length > 0; if (!run && !Q.length && sorted) order(sorted[0], sorted[1]);
        while (run < 3 && Q.length) (function (j) { run++; one(j[0], j[1]).then(function () { j[0]._q = 0; j[0]._ok = 1; run--; st.textContent = T.prog.replace('%1', on.filter(function (t) { return t._ok; }).length).replace('%2', on.length); pump(); }); })(Q.shift()); }
      function order(k, up) { [].slice.call(tb.rows).sort(function (a, c) { var x = a.dataset[k], y = c.dataset[k]; if (k === 'name') return (up ? 1 : -1) * x.localeCompare(y); if (!x) return 1; if (!y) return -1; return (up ? 1 : -1) * (x - y); }).forEach(function (r) { tb.appendChild(r); }); } // بلا بيانات تبقى آخرًا دائمًا
      re.onclick = function () { on.filter(function (t) { return t._ok; }).forEach(function (t) { want(t, true); }); };
      document.querySelectorAll('#cm [data-s]').forEach(function (b) { b.onclick = function () {
        var th = b.closest('th'), k = b.dataset.s, up = k === 'name' ? th.getAttribute('aria-sort') !== 'ascending' : th.getAttribute('aria-sort') === 'descending';
        document.querySelectorAll('#cm thead th').forEach(function (x) { x.removeAttribute('aria-sort'); }); th.setAttribute('aria-sort', up ? 'ascending' : 'descending');
        sorted = ''; order(k, up); if (F.indexOf(k) >= 0) { sorted = [k, up]; on.forEach(function (t) { want(t); }); }
      }; });
      document.getElementById('cm-sort').onchange = function () { // الجوال: رؤوس الأعمدة مخفية
        document.querySelectorAll('#cm thead th').forEach(function (x) { x.removeAttribute('aria-sort'); }); document.querySelector('#cm [data-s="' + this.value + '"]').click(); };
      on.forEach(function (t) { if (io) io.observe(t); else want(t); });
    })();
    </script>
    <?php
}, ['hideTitle' => true]);
