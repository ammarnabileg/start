<?php
/* ترسيات العقود: أخبار ترسيات العقود في دول الخليج (العميل · الشركة الفائزة · القيمة · تاريخ الترسية) — تُجمع مجانًا من GCC Tender News */
$mgr = is_ws_owner();
$J = function (array $d, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); };

/** نصوص ترسية واحدة، لترجمتها عند التصفح بالإنجليزية (أسماء الشركات في اعتماد تبقى كما سُجّلت) */
$awTexts = function (array $aw): array { $d = (array)($aw['detail_arr'] ?? []); $x = [$aw['title'], $aw['client'], $aw['sector'], $aw['value_text'], $d['scope'] ?? '']; if (($aw['src'] ?? '') !== 'etimad') $x[] = $aw['winner'];
    foreach ((array)($d['facts'] ?? []) as $f) { $x[] = $f[0]; $x[] = $f[1]; } return array_values(array_filter(array_map('strval', array_merge($x, (array)($d['story'] ?? []), (array)($d['sources'] ?? []))), 'strlen')); };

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
    // الترجمة إلى الإنجليزية لخبر واحد عند فتحه، على رصيد الشركة إن شغّلت الذكاء الاصطناعي
    if ($a === 'tr') { session_write_close(); @set_time_limit(90); $aw = tnd_award_get((int)($_POST['id'] ?? 0)); if (!$aw || !tnd_ai_on() || !tnl_quota()) $J(['ok' => false]); $J(['ok' => true, 'n' => tnl_fill($awTexts($aw), 40, 60)]); }
    $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}

// صفحة تفاصيل ترسية واحدة (جوه الموقع، من غير ما نودّي المستخدم للمصدر)
$aid = (int)($_GET['id'] ?? 0);
if ($aid > 0) {
    @set_time_limit(60);
    $aw = tnd_award_get($aid);
    if ($aw && ($aw['src'] ?? '') === 'gnews' && empty($aw['detail']) && function_exists('taws_enrich')) { taws_enrich(15); $aw = tnd_award_get($aid); }
    if (!$aw) { flash('error', t('الترسية غير موجودة.')); redirect(url('tender_awards')); }
    // القوائم ذات الصلة تُحسب من البيانات الأصلية (قبل الترجمة) حتى تطابق الأسماء كما هي في القاعدة
    $rel = function_exists('taws_related') ? array_merge(taws_related($aw), taws_related_tenders($aw)) : [];
    $ord = ['winner' => 1, 'client' => 2, 'tenders' => 3, 'sector' => 4, 'tenders_act' => 5, 'country' => 6]; usort($rel, fn($a, $b) => $ord[$a['k']] <=> $ord[$b['k']]);
    $core = fn($s) => trim((string)preg_replace('/^(?:شركة|مؤسسة)\s+/u', '', trim((string)preg_replace('/\s*[\(（][^()（）]*[\)）]\s*$/u', '', (string)$s)))); // للبحث في قائمة الترسيات
    $raw = ['winner' => $core(taws_blank($aw['winner'])), 'client' => $core(taws_blank($aw['client'])), 'agency' => ''];
    foreach ($rel as $g) if ($g['k'] === 'tenders' && $g['items']) $raw['agency'] = (string)$g['items'][0]['agency'];
    $need = false;
    if (lang() === 'en') { $x = $awTexts($aw); $m = tnl_get($x); foreach ($x as $s) if (tnl_need($s) && !isset($m[$s])) $need = tnd_ai_on(); $tr = fn($s) => is_string($s) ? ($m[$s] ?? $s) : $s; $orig = (string)$aw['title'];
        foreach (['title', 'client', 'winner', 'sector'] as $k) $aw[$k] = $tr($aw[$k]); $aw['value_text'] = str_replace(['ر.س', 'ريال'], 'SAR', (string)$tr($aw['value_text'])); $d = $aw['detail_arr']; $d['scope'] = $tr($d['scope'] ?? '');
        foreach ((array)($d['facts'] ?? []) as $i => $f) $d['facts'][$i] = [$tr($f[0]), $tr($f[1])]; foreach (['story', 'sources'] as $k) $d[$k] = array_map($tr, (array)($d[$k] ?? [])); $aw['detail_arr'] = $d; $aw['orig'] = $orig !== $aw['title'] ? $orig : '';
        // القوائم ذات الصلة: ما تُرجم من قبل فقط (بلا أي طلب جديد للذكاء الاصطناعي)
        $x = []; foreach ($rel as $g) foreach ($g['items'] as $r) foreach (['title', 'client', 'winner', 'sector', 'value_text', 'name', 'agency'] as $k) if (isset($r[$k])) $x[] = (string)$r[$k]; foreach ($rel as $g) if (isset($g['label'])) $x[] = (string)$g['label'];
        $m2 = tnl_get($x); $t2 = fn($s) => $m2[(string)$s] ?? (string)$s;
        foreach ($rel as $gi => $g) { if (isset($g['label'])) $rel[$gi]['label'] = $t2($g['label']);
            foreach ($g['items'] as $ri => $r) { foreach (['title', 'client', 'sector', 'name', 'agency'] as $k) if (isset($r[$k])) $rel[$gi]['items'][$ri][$k] = $t2($r[$k]);
                if (isset($r['winner']) && ($r['src'] ?? '') !== 'etimad') $rel[$gi]['items'][$ri]['winner'] = $t2($r['winner']);
                if (isset($r['value_text'])) $rel[$gi]['items'][$ri]['value_text'] = str_replace(['ر.س', 'ريال'], 'SAR', $t2($r['value_text'])); } } }
    $tid = (int)($aw['detail_arr']['tid'] ?? 0); $bids = $tid ? tb_rows($tid) : []; $tdr = null; if ($tid) { $q = db()->prepare('SELECT * FROM tenders WHERE id = ?'); $q->execute([$tid]); $tdr = $q->fetch(PDO::FETCH_ASSOC) ?: null; }
    render(mb_strimwidth((string)$aw['title'], 0, 70, '…'), 'tender_awards', function () use ($aw, $need, $bids, $tdr, $rel, $raw) {
        $d = $aw['detail_arr']; $sk = (string)($aw['src'] ?? 'gcc'); $en = lang() === 'en'; $arr = $en ? '→' : '←';
        $win = taws_blank($aw['winner']); $cli = taws_blank($aw['client']); $val = taws_blank($aw['value_text']); $ref = trim((string)($tdr['ref'] ?? ''));
        $date = $aw['awarded_at'] ? fmt_date($aw['awarded_at'], 'd/m/Y') : '';
        $kv = array_values(array_filter([[t('القيمة'), $val, 'money'], [t('الجهة'), $cli, 'building'], [$sk === 'etimad' ? t('أُغلق تقديم العروض') : ($sk === 'gnews' ? t('تاريخ الخبر') : t('تاريخ الترسية')), $date, 'calendar'], [t('الرقم المرجعي'), $ref, 'hash']], fn($x) => $x[1] !== ''));
        // حقائق المصدر: بلا القيم الفارغة («لم يُعلن في المصدر») وبلا ما ظهر في الأعلى
        $top = array_map(fn($s) => preg_replace('/\s+/u', ' ', trim((string)$s)), [$win, $cli, $val]);
        $facts = array_values(array_filter((array)($d['facts'] ?? []), fn($f) => is_array($f) && taws_blank((string)($f[1] ?? '')) !== '' && !in_array(preg_replace('/\s+/u', ' ', trim((string)$f[1])), $top, true)));
        $story = array_values(array_filter(array_map('strval', (array)($d['story'] ?? [])), fn($p) => trim($p) !== '' && ($en || preg_match('/\p{Arabic}/u', $p)))); // في العرض العربي: لا فقرات إنجليزية
        $pubName = $sk === 'gnews' ? trim((string)$aw['sector'], " |\t") : '';
        $SRC = ['gcc' => t('أخبار المناقصات الخليجية'), 'gnews' => t('أخبار Google'), 'etimad' => t('منصة اعتماد')];
        $av = function ($n) { $x = trim((string)preg_replace('/^[«"\'\s(]*(?:(?:ال)?(?:شركة|مجموعة|تحالف|مؤسسة)\s+)?[«"\'\s]*(?:ال(?=\p{Arabic}{2}))?/u', '', (string)$n));
            if (preg_match('/^\p{Arabic}[\p{Arabic}\p{Mn}]?/u', $x, $m)) return $m[0]; return mb_strtoupper(mb_substr($x, 0, 1)); };
        $dleft = fn($dl) => (int)round((strtotime(date('Y-m-d', strtotime((string)$dl) ?: time())) - strtotime(date('Y-m-d'))) / 86400);
        $left = function (int $n) { if ($n <= 0) return t('ينتهي اليوم'); if ($n === 1) return t('باقٍ يوم واحد'); if ($n === 2) return t('باقٍ يومان'); return $n <= 10 ? t('باقٍ %s أيام', $n) : t('باقٍ %s يومًا', $n); };
        $GT = ['winner' => [t('ترسيات أخرى للشركة نفسها'), 'trophy'], 'client' => [t('ترسيات أخرى للجهة نفسها'), 'building'], 'tenders' => [t('منافسات مفتوحة لدى الجهة نفسها'), 'target'],
            'tenders_act' => [t('منافسات مفتوحة في النشاط نفسه'), 'target'], 'sector' => [t('ترسيات في القطاع نفسه'), 'layers'], 'country' => [t('أحدث الترسيات'), 'clock']];
        $SHOW = 4;
        ?>
        <style>
          .awd-wrap{max-width:1440px;display:flex;flex-direction:column;gap:1rem}
          .awd-top{display:flex;align-items:center;justify-content:space-between;gap:.6rem;flex-wrap:wrap}
          .awd-back{display:inline-flex;align-items:center;gap:.3rem;font-size:.82rem;font-weight:600;color:rgb(var(--brand-600));width:max-content}.awd-back:hover{text-decoration:underline}
          .awd-acts{display:flex;align-items:center;gap:.4rem;flex-wrap:wrap}
          .awd-btn{display:inline-flex;align-items:center;gap:.35rem;height:2.1rem;padding:0 .75rem;border-radius:10px;border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));font-size:.78rem;font-weight:600;color:rgb(var(--ink-700));cursor:pointer;transition:.12s}
          .awd-btn:hover{border-color:rgb(var(--brand-300));color:rgb(var(--brand-700))}.awd-btn.ok{border-color:rgb(var(--brand-500));color:rgb(var(--brand-700));background:rgb(var(--brand-50))}
          .awd-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:1.1rem;align-items:start}
          @media(min-width:1100px){.awd-grid{grid-template-columns:minmax(0,1fr) minmax(19rem,23rem)}.awd-grid.solo{grid-template-columns:minmax(0,820px)}.awd-grid [data-stick].is-stick{position:sticky;top:5rem}}
          .awd{display:flex;flex-direction:column;gap:1rem;min-width:0}
          .awd-hero{border:1px solid rgb(var(--ink-200));border-radius:18px;background:rgb(var(--surface));padding:1.1rem 1.2rem;display:flex;flex-direction:column;gap:.85rem}
          .awd-hero h1{font-size:1.3rem;font-weight:800;line-height:1.65;color:rgb(var(--ink-900));overflow-wrap:anywhere}
          @media(max-width:640px){.awd-hero{padding:.9rem}.awd-hero h1{font-size:1.08rem}}
          .awd-meta{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem}
          .awd-chip{display:inline-flex;align-items:center;gap:.3rem;font-size:.74rem;font-weight:600;color:rgb(var(--ink-600));background:rgb(var(--ink-100));border-radius:8px;padding:.25rem .55rem}
          a.awd-chip:hover{background:rgb(var(--brand-50));color:rgb(var(--brand-700))}
          .awd-chip.s-gnews{background:#E0F2FE;color:#0369A1}.awd-chip.s-etimad{background:rgb(var(--brand-50));color:rgb(var(--brand-700))}
          .awd-fl{display:inline-block;width:1.2rem;height:.85rem;border-radius:2px;box-shadow:0 0 0 1px rgb(15 42 29/.12)}
          .awd-win{display:flex;align-items:center;gap:.75rem;background:rgb(var(--brand-50));border-radius:14px;padding:.7rem .85rem}
          .awd-win .av{flex:none;width:2.7rem;height:2.7rem;border-radius:12px;display:grid;place-items:center;background:rgb(var(--brand-500));color:#fff;font-weight:800;font-size:1.15rem}
          .awd-win .k{display:flex;align-items:center;gap:.3rem;font-size:.72rem;color:rgb(var(--brand-700));font-weight:700}
          .awd-win b{display:block;font-size:1rem;color:rgb(var(--ink-900));line-height:1.6;overflow-wrap:anywhere}
          .awd-kv{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.55rem}.awd-kv.n1{grid-template-columns:minmax(0,1fr)}
          @media (max-width:639px){.awd-kv.n3 div:last-child{grid-column:1/-1}}@media (min-width:640px){.awd-kv.n3{grid-template-columns:repeat(3,minmax(0,1fr))}}@media (min-width:1700px){.awd-kv.n4{grid-template-columns:repeat(4,minmax(0,1fr))}}
          .awd-kv div{border:1px solid rgb(var(--ink-200));border-radius:12px;padding:.6rem .75rem;min-width:0}
          .awd-kv dt{display:flex;align-items:center;gap:.3rem;font-size:.7rem;color:rgb(var(--ink-500));margin-bottom:.2rem}.awd-kv dt svg{color:rgb(var(--ink-400));flex:none}
          .awd-kv dd{font-size:.88rem;font-weight:700;color:rgb(var(--ink-900));line-height:1.6;overflow-wrap:anywhere}.awd-kv .v dd{color:rgb(var(--brand-700))}
          .awd-facts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.6rem}
          @media(max-width:640px){.awd-facts{grid-template-columns:1fr}}
          .awd-fact{border:1px solid rgb(var(--ink-200));border-radius:14px;background:rgb(var(--surface));padding:.8rem .9rem}
          .awd-fact dt{font-size:.72rem;color:rgb(var(--ink-500));margin-bottom:.25rem}
          .awd-fact dd{font-size:.88rem;font-weight:700;color:rgb(var(--ink-900));line-height:1.6;overflow-wrap:anywhere}
          .awd-box{border:1px solid rgb(var(--ink-200));border-radius:16px;background:rgb(var(--surface));padding:1rem 1.1rem}
          .awd-box h2{font-size:.95rem;font-weight:800;color:rgb(var(--ink-900));margin-bottom:.5rem}
          .awd-box p{font-size:.9rem;line-height:1.95;color:rgb(var(--ink-700));margin-bottom:.7rem;max-width:78ch}
          .awd-box p:last-child{margin-bottom:0}
          .awd-src{font-size:.78rem;color:rgb(var(--ink-500))}[dir=rtl] .awd-fact dd,[dir=rtl] .awd-kv dd{text-align:right}
          .awd-bids{display:flex;flex-direction:column;gap:.5rem;margin-bottom:.8rem}.awd-bids li{position:relative;overflow:hidden;display:flex;align-items:center;justify-content:space-between;gap:1rem;border:1px solid rgb(var(--ink-200));border-radius:12px;padding:.6rem .8rem .75rem}.awd-bids li.win{border-color:rgb(var(--brand-500));background:rgb(var(--brand-50))}.awd-bids b{font-size:.88rem;font-weight:700;color:rgb(var(--ink-900));overflow-wrap:anywhere}.awd-bids em{font-style:normal;font-size:.7rem;font-weight:700;background:rgb(var(--brand-600));color:#fff;border-radius:99px;padding:1px 8px;margin-inline-start:.4rem;white-space:nowrap}.awd-bids span{display:block;font-size:.74rem;color:rgb(var(--ink-500))}.awd-bids strong{font-size:.86rem;white-space:nowrap;color:rgb(var(--ink-900))}.awd-bids i{position:absolute;bottom:0;inset-inline-start:0;height:3px;background:rgb(var(--ink-300))}.awd-bids li.win i{background:rgb(var(--brand-500))}
          .awd-side{display:flex;flex-direction:column;gap:.85rem;min-width:0}
          .awd-rel{border:1px solid rgb(var(--ink-200));border-radius:16px;background:rgb(var(--surface));overflow:hidden}
          .awd-rel h2{display:flex;align-items:center;gap:.45rem;padding:.75rem .9rem .55rem;font-size:.86rem;font-weight:800;color:rgb(var(--ink-900));line-height:1.5}
          .awd-rel h2 svg{flex:none;color:rgb(var(--brand-600))}.awd-rel h2 span{flex:1;min-width:0}
          .awd-rel h2 em{font-style:normal;font-size:.7rem;font-weight:700;color:rgb(var(--ink-600));background:rgb(var(--ink-100));border-radius:99px;padding:1px 8px;flex:none}
          .awd-rel .sub{display:block;font-size:.72rem;font-weight:600;color:rgb(var(--ink-500));margin-top:.1rem}
          .awd-rel li{border-top:1px solid rgb(var(--ink-100))}.awd-rel li[hidden]{display:none}
          .awd-rel li a{display:block;padding:.6rem .9rem;transition:background .12s}.awd-rel li a:hover{background:rgb(var(--ink-50))}
          .awd-rel li b{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;font-size:.82rem;font-weight:700;line-height:1.6;color:rgb(var(--ink-900))}
          .awd-rel li a:hover b{color:rgb(var(--brand-700))}
          .awd-rel .m{display:flex;align-items:center;gap:.4rem;margin-top:.25rem;font-size:.72rem;color:rgb(var(--ink-500));min-width:0}
          .awd-rel .m .who{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
          .awd-rel .m .val{flex:none;font-weight:700;color:rgb(var(--brand-700));max-width:46%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
          .awd-rel .m .dt{flex:none;color:rgb(var(--ink-400))}
          .awd-rel .due{flex:none;font-weight:700;color:#92400E;background:#FEF3C7;border-radius:99px;padding:1px 8px}.awd-rel .due.soon{color:#991B1B;background:#FEE2E2}
          .awd-rel footer{display:flex;align-items:center;gap:.5rem;border-top:1px solid rgb(var(--ink-100));padding:.5rem .9rem}
          .awd-more{font-size:.76rem;font-weight:700;color:rgb(var(--brand-600));cursor:pointer;background:none;border:0;padding:.15rem 0}.awd-more:hover{text-decoration:underline}
          .awd-all{margin-inline-start:auto;display:inline-flex;align-items:center;gap:.25rem;font-size:.76rem;font-weight:700;color:rgb(var(--brand-600))}.awd-all:hover{text-decoration:underline}
          .dark .awd-hero,.dark .awd-fact,.dark .awd-box,.dark .awd-rel,.dark .awd-btn{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1)}
          .dark .awd-hero h1,.dark .awd-box h2,.dark .awd-rel h2,.dark .awd-rel li b,.dark .awd-win b,.dark .awd-bids b,.dark .awd-bids strong{color:rgb(var(--ink-800))}
          .dark .awd-kv dd,.dark .awd-fact dd{color:rgb(var(--ink-700))}.dark .awd-kv .v dd,.dark .awd-rel .m .val{color:#6ee7b7}.dark .awd-box p{color:rgb(var(--ink-600))}
          .dark .awd-kv div,.dark .awd-rel li,.dark .awd-rel footer,.dark .awd-bids li{border-color:rgb(255 255 255/.1)}
          .dark .awd-win,.dark .awd-bids li.win,.dark .awd-btn.ok{background:rgb(37 235 136/.1)}.dark .awd-win .k{color:rgb(var(--brand-200))}
          .dark .awd-chip,.dark .awd-rel h2 em{background:rgb(255 255 255/.08);color:rgb(var(--ink-600))}.dark .awd-chip.s-gnews{background:rgb(56 189 248/.15);color:#7dd3fc}.dark .awd-chip.s-etimad{background:rgb(37 235 136/.12);color:rgb(var(--brand-200))}
          .dark .awd-rel li a:hover{background:rgb(255 255 255/.04)}.dark .awd-rel .due{background:rgb(251 191 36/.15);color:#fcd34d}.dark .awd-rel .due.soon{background:rgb(248 113 113/.15);color:#fca5a5}
        </style>
        <div class="awd-wrap">
          <div class="awd-top">
            <a class="awd-back" href="<?= e(url('tender_awards')) ?>"><?= $en ? '←' : '→' ?> <?= e(t('رجوع لكل الترسيات')) ?></a>
            <div class="awd-acts">
              <button type="button" class="awd-btn" id="awd-copy" data-done="<?= e(t('نُسخ الرابط')) ?>"><?= ui_icon('link', 'w-3.5 h-3.5') ?><span><?= e(t('نسخ الرابط')) ?></span></button>
              <?php if ($sk !== 'gcc' && $aw['url']): ?><a class="awd-btn" href="<?= e((string)$aw['url']) ?>" target="_blank" rel="noopener"><?= e($sk === 'etimad' ? t('المنافسة على اعتماد') : t('الخبر في مصدره')) ?> ↗</a><?php endif; ?>
            </div>
          </div>
          <div class="awd-grid<?= $rel ? '' : ' solo' ?>">
            <article class="awd" data-stick>
              <header class="awd-hero">
                <div class="awd-meta">
                  <?php if ($aw['country']): ?><a class="awd-chip" href="<?= e(url('tender_awards', ['co' => strtoupper((string)$aw['country'])])) ?>"><?= tnd_flag_svg((string)$aw['country'], 'awd-fl') ?><?= e(tnd_country_name((string)$aw['country'], false)) ?></a><?php endif; ?>
                  <span class="awd-chip s-<?= e($sk) ?>"><?= e($SRC[$sk] ?? $sk) ?></span>
                  <?php if ($sk !== 'gnews' && trim((string)$aw['sector']) !== ''): ?><span class="awd-chip"><?= ui_icon('layers', 'w-3.5 h-3.5') ?><?= e((string)$aw['sector']) ?></span><?php endif; ?>
                  <?php if ($pubName !== ''): ?><span class="awd-chip"><?= e(t('المصدر: %s', $pubName)) ?></span><?php endif; ?>
                  <?php if ($aw['published_at']): ?><span class="awd-chip"><?= e(t('نُشر: %s', fmt_date($aw['published_at'], 'd/m/Y'))) ?></span><?php endif; ?>
                </div>
                <div class="min-w-0"><h1 dir="auto"><?= e((string)$aw['title']) ?></h1><?php if (!empty($aw['orig'])): ?><p class="td-on" dir="auto"><?= e($aw['orig']) ?></p><?php endif; ?></div>
                <?php if ($need): ?><p class="td-tr" id="awd-tr"><i></i><?= e(t('نترجم التفاصيل إلى الإنجليزية…')) ?></p><?php endif; ?>
                <?php if ($win !== ''): ?><div class="awd-win"><span class="av"><?= e($av($win)) ?></span><div class="min-w-0"><span class="k"><?= ui_icon('trophy', 'w-3.5 h-3.5') ?><?= e(t('الشركة الفائزة')) ?></span><b dir="auto"><?= e($win) ?></b></div></div><?php endif; ?>
                <?php if ($kv): ?><dl class="awd-kv n<?= count($kv) ?>"><?php foreach ($kv as [$k, $v, $ic]): ?><div class="<?= $ic === 'money' ? 'v' : '' ?>"><dt><?= ui_icon($ic, 'w-3.5 h-3.5') ?><?= e($k) ?></dt><dd dir="auto"><?= e($v) ?></dd></div><?php endforeach; ?></dl><?php endif; ?>
              </header>
              <?php if ($facts): ?><dl class="awd-facts"><?php foreach ($facts as $f): ?><div class="awd-fact"><dt><?= e((string)$f[0]) ?></dt><dd dir="auto"><?= e((string)$f[1]) ?></dd></div><?php endforeach; ?></dl><?php endif; ?>
              <?php if ($bids): $mx = max(array_map(fn($b) => (float)$b['amount'], $bids)) ?: 1; $cu = fn($v) => rtrim(rtrim(number_format((float)$v, 2), '0'), '.') . ' ' . tnd_cur('SAR'); ?>
              <div class="awd-box"><h2><?= e(t('المتقدمون وعروضهم')) ?> <span class="awd-chip"><?= count(array_unique(array_column($bids, 'ckey'))) ?></span></h2><ul class="awd-bids">
                <?php foreach (array_slice($bids, 0, 60) as $b): $v = $b['win'] && $b['awarded'] !== null ? $b['awarded'] : $b['amount']; ?><li class="<?= $b['win'] ? 'win' : '' ?>"><div><b dir="auto"><?= e($b['company']) ?></b><?php if ($b['win']): ?><em><?= e(t('رست عليه')) ?></em><?php endif; ?><span dir="auto"><?= e(implode(' · ', array_filter([(string)$b['grp'], tb_tech((string)$b['tech'])]))) ?></span></div><strong><?= $v === null ? e(t('لم يُعلن')) : e($cu($v)) ?></strong><i style="width:<?= round(max(2, (float)$b['amount'] / $mx * 100), 1) ?>%"></i></li><?php endforeach; ?>
              </ul><p class="awd-src"><?= e(t('المصدر: نتائج الترسية المعلنة على منصة اعتماد.')) ?></p></div><?php endif; ?>
              <?php if (($d['scope'] ?? '') !== ''): ?><div class="awd-box"><h2><?= e(t('نطاق العقد')) ?></h2><p dir="auto"><?= e($d['scope']) ?></p></div><?php endif; ?>
              <?php if ($story): ?><div class="awd-box"><h2><?= e(t('الخبر الكامل')) ?></h2><?php foreach ($story as $p): ?><p dir="auto"><?= e($p) ?></p><?php endforeach; ?>
                <?php if ($d['sources']): ?><p class="awd-src"><?= e(t('المصادر: %s', implode($en ? ', ' : '، ', array_map(fn($s) => trim((string)$s, " |\t"), $d['sources'])))) ?></p><?php endif; ?></div>
              <?php elseif ($sk === 'gnews'): ?><div class="awd-box"><p><?= e(empty($aw['detail']) && tnd_ai_on() ? t('جارٍ إعداد ملخص عربي لهذا الخبر، وسيظهر هنا خلال دقائق.') : t('لا يوجد ملخص لهذا الخبر هنا، ويمكنك قراءته في مصدره من الزر أعلى الصفحة.')) ?></p></div>
              <?php elseif (!$facts && !$bids && $sk === 'gcc'): ?><div class="awd-box"><p><?= e(t('تعذّر تحميل تفاصيل الخبر الآن، فحاول مرة أخرى بعد قليل.')) ?></p></div><?php endif; ?>
            </article>
            <?php if ($rel): ?>
            <aside class="awd-side" data-stick aria-label="<?= e(t('ذات صلة')) ?>">
              <?php foreach ($rel as $g): $k = $g['k']; $isT = $k === 'tenders' || $k === 'tenders_act'; $n = (int)$g['n']; $cnt = count($g['items']);
                $ttl = $k === 'country' && !empty($g['co']) ? t('أحدث الترسيات في %s', tnd_country_name((string)$g['co'], false)) : $GT[$k][0];
                $all = ''; $allL = '';
                if ($k === 'country') { $all = url('tender_awards', !empty($g['co']) ? ['co' => (string)$g['co']] : []); $allL = t('كل الترسيات'); }
                elseif ($k === 'sector') { $all = url('tender_awards', ['sec' => (string)$g['label']]); $allL = t('كل ترسيات القطاع'); }
                elseif (($k === 'winner' || $k === 'client') && $n > $cnt && $raw[$k] !== '') { $all = url('tender_awards', ['q' => $raw[$k]]); $allL = t('ابحث في كل الترسيات'); }
                elseif ($k === 'tenders' && $raw['agency'] !== '') { $all = url('tenders', ['all' => 1, 'q' => $raw['agency']]); $allL = t('كل منافسات الجهة'); } ?>
              <section class="awd-rel">
                <h2><?= ui_icon($GT[$k][1], 'w-4 h-4') ?><span><?= e($ttl) ?><?php if (!empty($g['label'])): ?><small class="sub" dir="auto"><?= e((string)$g['label']) ?></small><?php endif; ?></span><em><?= number_format($n) ?></em></h2>
                <ul>
                  <?php foreach ($g['items'] as $i => $r): ?>
                  <?php if ($isT): $days = $dleft($r['deadline']); ?>
                  <li<?= $i >= $SHOW ? ' hidden data-x' : '' ?>><a href="<?= e(url('tenders', ['all' => 1, 'open' => (int)$r['id']])) ?>"><b dir="auto"><?= e((string)$r['name']) ?></b>
                    <span class="m"><span class="who" dir="auto"><?= e($k === 'tenders_act' ? (string)$r['agency'] : fmt_date($r['deadline'], 'd/m/Y')) ?></span><span class="due<?= $days <= 3 ? ' soon' : '' ?>"><?= e($left($days)) ?></span></span></a></li>
                  <?php else: $rw = taws_blank($r['winner']); $rc = taws_blank($r['client']); $who = $k === 'winner' ? $rc : ($k === 'client' ? $rw : ($rw !== '' ? $rw : $rc)); $rv = taws_blank($r['value_text']); $rd = $r['awarded_at'] ?: $r['published_at']; ?>
                  <li<?= $i >= $SHOW ? ' hidden data-x' : '' ?>><a href="<?= e(url('tender_awards', ['id' => (int)$r['id']])) ?>"><b dir="auto"><?= e((string)$r['title']) ?></b>
                    <span class="m"><span class="who" dir="auto"><?= e($who !== '' ? $who : ($rd ? fmt_date($rd, 'd/m/Y') : '')) ?></span><?php if ($rv !== ''): ?><span class="val" dir="auto"><?= e($rv) ?></span><?php endif; ?><?php if ($who !== '' && $rd): ?><span class="dt"><?= e(fmt_date($rd, 'd/m/Y')) ?></span><?php endif; ?></span></a></li>
                  <?php endif; ?>
                  <?php endforeach; ?>
                </ul>
                <?php if ($cnt > $SHOW || $all !== ''): ?><footer>
                  <?php if ($cnt > $SHOW): ?><button type="button" class="awd-more" data-more data-less="<?= e(t('عرض أقل')) ?>"><?= e(t('عرض المزيد (%s)', $cnt - $SHOW)) ?></button><?php endif; ?>
                  <?php if ($all !== ''): ?><a class="awd-all" href="<?= e($all) ?>"><?= e($allL) ?> <?= $arr ?></a><?php endif; ?>
                </footer><?php endif; ?>
              </section>
              <?php endforeach; ?>
            </aside>
            <?php endif; ?>
          </div>
        </div>
        <script>
        (function () {
          var c = document.getElementById('awd-copy');
          if (c) c.addEventListener('click', function () { var s = c.querySelector('span'), o = s.textContent, ok = function () { s.textContent = c.dataset.done; c.classList.add('ok'); setTimeout(function () { s.textContent = o; c.classList.remove('ok'); }, 1600); };
            if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(location.href).then(ok, function () {}); else { var t = document.createElement('textarea'); t.value = location.href; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); ok(); } catch (e) {} t.remove(); } });
          document.querySelectorAll('.awd-rel [data-more]').forEach(function (b) { var o = b.textContent, sec = b.closest('.awd-rel'), open = false;
            b.addEventListener('click', function () { open = !open; sec.querySelectorAll('li[data-x]').forEach(function (li) { li.hidden = !open; }); b.textContent = open ? b.dataset.less : o; }); });
          // العمود الأقصر يثبت أثناء التمرير، والأطول يتحرك مع الصفحة
          var cols = [].slice.call(document.querySelectorAll('.awd-grid [data-stick]')), fit = function () { cols.forEach(function (el) { el.classList.toggle('is-stick', el.offsetHeight < innerHeight - 96); }); };
          if (cols.length > 1) { fit(); addEventListener('resize', fit); if (window.ResizeObserver) { var ro = new ResizeObserver(fit); cols.forEach(function (el) { ro.observe(el); }); } }
        })();
        </script>
        <?php if ($need): ?><script>(function(){var f=new FormData();f.append('_csrf',<?= json_encode(csrf_token()) ?>);f.append('action','tr');f.append('id',<?= (int)$aw['id'] ?>);var x=function(){var p=document.getElementById('awd-tr');if(p)p.remove();};fetch(<?= json_encode(url('tender_awards'), JSON_UNESCAPED_SLASHES) ?>,{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){j.ok&&j.n>0?location.reload():x();}).catch(x);})();</script><?php endif; ?>
        <?php
    }, ['hideTitle' => true]);
    return;
}

$co = strtoupper(preg_replace('/[^A-Za-z]/', '', (string)($_GET['co'] ?? '')));
$counts = tnd_awards_counts();
$rows = tnd_awards_list('', 2000);
// ما يخص مجال الشركة: كلمات البحث نفسها المستخدمة في صفحة المنافسات
$q0 = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 120); $sec0 = mb_substr(trim((string)($_GET['sec'] ?? '')), 0, 160); // روابط «عرض الكل» من صفحة التفاصيل
foreach ($rows as $i => $r) foreach (['client', 'winner', 'value_text'] as $k) $rows[$i][$k] = taws_blank($r[$k]); // «لم يُعلن في المصدر» وأمثالها ليست قيمة تُعرض
$cfg = tnd_cfg(); $mine = 0; foreach ($rows as $i => $r) { $rows[$i]['mine'] = $cfg['words'] && tnd_hits(['name' => (string)$r['title'], 'activity' => (string)$r['sector'], 'country' => (string)$r['country']], $cfg['words'], $cfg['not'], [], $cfg['noen']) ? 1 : 0; $mine += $rows[$i]['mine']; }
if (lang() === 'en') { $x = []; foreach ($rows as $r) array_push($x, (string)$r['title'], (string)$r['client'], (string)$r['winner'], (string)$r['sector'], (string)$r['value_text']); $m = tnl_get($x);
    foreach ($rows as $i => $r) { $rows[$i]['q0'] = $r['title'] . ' ' . $r['client'] . ' ' . $r['winner']; foreach (['title', 'client', 'sector', 'value_text', 'winner'] as $k) if (($k !== 'winner' || $r['src'] !== 'etimad') && isset($m[(string)$r[$k]])) $rows[$i][$k] = $m[(string)$r[$k]]; $rows[$i]['value_text'] = str_replace(['ر.س', 'ريال'], 'SAR', (string)$rows[$i]['value_text']); } unset($x, $m); }

$ix = function_exists('mi_ix_awards') ? mi_ix_awards($_GET) : null; if ($ix) { $co = ''; $sec0 = ''; $q0 = ''; } // رابط من مركز المؤشرات: العقود نفسها التي يتكوّن منها الرقم
render(t('ترسيات العقود'), 'tender_awards', function () use ($ix, $rows, $co, $counts, $mgr, $mine, $q0, $sec0) {
    // أحدث ترسية + إجمالي هذا الشهر
    $month = gmdate('Y-m'); $mNew = 0; foreach ($rows as $r) if (strpos((string)$r['awarded_at'], $month) === 0) $mNew++;
    $awAge = function_exists('tnd_pull_age') ? tnd_pull_age('awards_pulled_at') : null;
    $ago = function ($sec) { if ($sec === null) return t('لم تصل بيانات بعد'); if ($sec < 3600) return t('من %s دقيقة', max(1, intdiv($sec, 60))); if ($sec < 86400) return t('من %s ساعة', intdiv($sec, 3600)); return t('من %s يوم', intdiv($sec, 86400)); };
    ?>
    <style>
      .aw-wrap{display:flex;flex-direction:column;gap:1rem}
      .aw-intro{font-size:.85rem;color:var(--tmut,rgb(var(--ink-500)));line-height:1.7;max-width:60ch}
      .aw-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:.6rem}
      @media(max-width:720px){.aw-stats{grid-template-columns:repeat(2,1fr)}}
      .aw-stat{border:1px solid var(--tline,rgb(var(--ink-200)));border-radius:14px;background:var(--tbg,rgb(var(--surface)));padding:.8rem .9rem}
      .aw-stat .n{font-size:1.5rem;font-weight:800;color:rgb(var(--ink-900));line-height:1.1}
      .dark .aw-stat .n{color:rgb(var(--ink-800))}
      .dark .aw-stat{background:#113322;border-color:#1E4431}.dark .aw-stat .l{color:rgb(var(--ink-500))}
      .aw-stat .l{font-size:.72rem;color:rgb(var(--ink-500));margin-top:.15rem}
      .aw-bar{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem}
      .aw-chip{display:inline-flex;align-items:center;gap:.35rem;padding:.35rem .7rem;border-radius:999px;border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));font-size:.8rem;font-weight:600;color:rgb(var(--ink-600));cursor:pointer;transition:.12s}
      .aw-chip:hover{border-color:rgb(var(--brand-200))}.aw-chip.on{background:rgb(var(--brand-50));border-color:rgb(var(--brand-100));color:rgb(var(--brand-600))}
      .dark .aw-chip{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1);color:rgb(var(--ink-600))}.dark .aw-chip.on{background:rgb(37 235 136/.15);color:rgb(var(--brand-200))}
      .aw-chip em{font-style:normal;font-size:.7rem;background:rgba(0,0,0,.06);border-radius:99px;padding:0 .4rem}
      .aw-tools{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;margin:0 0 1rem}
      .aw-q{display:flex;align-items:center;gap:.4rem;flex:1 1 240px;min-width:200px;border:1px solid rgb(var(--ink-200));border-radius:12px;background:rgb(var(--surface));padding:0 .75rem;height:2.5rem;color:rgb(var(--ink-400))}.aw-q input{flex:1;border:0;outline:0;background:none;font-size:.88rem;color:rgb(var(--ink-900));min-width:0}
      .aw-sel{height:2.5rem;border:1px solid rgb(var(--ink-200));border-radius:12px;background:rgb(var(--surface));padding:0 .6rem;font-size:.84rem;max-width:220px}
      .aw-clr{display:inline-flex;align-items:center;gap:.25rem;height:2.5rem;padding:0 .7rem;border-radius:12px;color:#A52E3B;font-size:.82rem;font-weight:600}.aw-clr:hover{background:rgb(var(--red-50))}.aw-clr.hidden{display:none}
      .aw-n{margin-inline-start:auto;font-size:.8rem;color:rgb(var(--ink-500))}.aw-none{text-align:center;color:rgb(var(--ink-500));padding:2.5rem 0}
      .aw-fl{display:inline-block;width:1.3rem;height:.9rem;border-radius:2px;vertical-align:-2px;box-shadow:0 0 0 1px rgb(15 42 29/.12)}
      .aw-pager{display:flex;flex-wrap:wrap;justify-content:center;gap:.35rem;margin:1.2rem 0 .5rem}.aw-pager button,.aw-pager span{min-width:2.3rem;height:2.3rem;padding:0 .6rem;border-radius:10px;border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));font-weight:600;font-size:.85rem}.aw-pager span{border:0;background:none;display:grid;place-items:center;color:rgb(var(--ink-400))}.aw-pager button.on{background:rgb(var(--brand-600));border-color:rgb(var(--brand-600));color:#fff}.aw-pager button[disabled]{opacity:.4}
      .dark .aw-q,.dark .aw-sel,.dark .aw-pager button{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1);color:rgb(var(--ink-700))}.dark .aw-q input{color:rgb(var(--ink-800))}
      @media(max-width:640px){.aw-tools{flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none}.aw-q{flex:0 0 70vw}.aw-sel{flex:0 0 auto}}
      .aw-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:.85rem}
      .aw-card{display:flex;flex-direction:column;gap:.6rem;border:1px solid rgb(var(--ink-200));border-radius:16px;background:rgb(var(--surface));padding:1rem;transition:.15s}
      .aw-srcb{font-size:11px;font-weight:600;padding:2px 8px;border-radius:999px;background:rgb(var(--ink-100));color:rgb(var(--ink-600));white-space:nowrap}.aw-srcb.s-gnews{background:#E0F2FE;color:#0369A1}.aw-srcb.s-etimad{background:rgb(var(--brand-50));color:rgb(var(--brand-700))}
      .aw-card:hover{border-color:rgb(var(--brand-100));box-shadow:0 10px 30px -14px rgb(15 42 29/.22)}
      .dark .aw-card{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1)}
      .aw-top{display:flex;align-items:flex-start;gap:.5rem}
      .aw-flag{font-size:1.15rem;line-height:1.4;flex:none}
      .aw-ttl{font-size:.92rem;font-weight:700;color:rgb(var(--ink-900));line-height:1.5;flex:1}
      .dark .aw-ttl{color:rgb(var(--ink-800))}
      .aw-sec{display:inline-flex;align-items:center;gap:.3rem;font-size:.7rem;color:rgb(var(--ink-500));flex:none;white-space:nowrap}
      .aw-rows{display:flex;flex-direction:column;gap:.35rem;font-size:.8rem}
      .aw-r{display:flex;gap:.5rem;align-items:baseline}
      .aw-r .k{color:rgb(var(--ink-400));font-size:.72rem;flex:none;min-width:5.2rem}
      .aw-r .v{color:rgb(var(--ink-700));line-height:1.5}.dark .aw-r .v{color:rgb(var(--ink-600))}
      .aw-win{font-weight:700;color:rgb(var(--ink-900))}.dark .aw-win{color:rgb(var(--ink-700))}
      .aw-val{font-weight:700;color:#047857}.dark .aw-val{color:#6ee7b7}
      .aw-foot{display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-top:.1rem;padding-top:.5rem;border-top:1px dashed rgb(var(--ink-200))}
      .dark .aw-foot{border-color:rgb(255 255 255/.1)}
      .aw-date{font-size:.72rem;color:rgb(var(--ink-400))}
      .aw-src{display:inline-flex;align-items:center;gap:.25rem;font-size:.75rem;font-weight:600;color:rgb(var(--brand-600))}.aw-src:hover{text-decoration:underline}
      .aw-empty{padding:3rem 1rem;text-align:center;color:rgb(var(--ink-400));font-size:.9rem}
      .aw-upd{display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;color:rgb(var(--ink-500));white-space:nowrap}.aw-upd svg{color:rgb(var(--ink-400));flex:none}
      .aw-tags{display:flex;flex-wrap:wrap;align-items:center;gap:.35rem}
      .aw-tag{display:inline-flex;align-items:center;gap:.35rem;font-size:11.5px;font-weight:600;color:rgb(var(--ink-700));background:rgb(var(--ink-50));border:1px solid rgb(var(--ink-200));border-radius:999px;padding:2px 9px 2px 8px}
      .aw-card .aw-sec{font-size:11px;background:transparent;margin-inline-start:auto}
      .aw-card .aw-ttl{font-size:.98rem;line-height:1.65}.aw-ttl a:hover{color:rgb(var(--brand-600))}
      .aw-winner{display:flex;align-items:center;gap:.65rem;background:rgb(var(--brand-50));border-radius:12px;padding:.55rem .7rem}
      .aw-winner .k{display:block;font-size:11px;color:rgb(var(--brand-700));font-weight:600}.aw-winner b{display:block;font-size:.88rem;color:rgb(var(--ink-900));line-height:1.5;overflow-wrap:anywhere}
      .aw-av{flex:none;width:2.2rem;height:2.2rem;border-radius:10px;display:grid;place-items:center;background:rgb(var(--brand-500));color:#fff;font-weight:800;font-size:.95rem}.aw-av.sm{width:1.6rem;height:1.6rem;border-radius:8px;font-size:.75rem}
      .aw-valp{font-size:.82rem;font-weight:800;color:rgb(var(--brand-700));background:rgb(var(--brand-50));border-radius:8px;padding:3px 9px}
      .aw-foot{margin-top:auto}.aw-foot .aw-src{margin-inline-start:auto}
      .aw-lbl{display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;font-weight:700;color:rgb(var(--ink-500));margin-inline-end:.2rem}
      .aw-top6{display:flex;flex-wrap:wrap;align-items:center;gap:.45rem;margin:.2rem 0 .9rem}
      .aw-w{display:inline-flex;align-items:center;gap:.45rem;max-width:260px;border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));border-radius:12px;padding:.3rem .6rem .3rem .4rem;font-size:.8rem;font-weight:600;color:rgb(var(--ink-800));transition:.12s}
      .aw-w:hover{border-color:rgb(var(--brand-300));background:rgb(var(--brand-50))}.aw-w em{font-style:normal;font-size:11px;color:rgb(var(--ink-500))}
      .dark .aw-winner,.dark .aw-valp{background:rgb(37 235 136/.1)}.dark .aw-tag,.dark .aw-w{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1)}
      .js-aw-pull[disabled] svg{animation:awspin 1s linear infinite}@keyframes awspin{to{transform:rotate(360deg)}}
    </style>
    <div class="aw-wrap">
      <div class="flex items-start justify-between gap-3 flex-wrap">
        <p class="aw-intro"><?= e(t('آخر ترسيات العقود في دول الخليج: من فاز بالعقد، وبكم، ومع أي جهة.')) ?></p>
        <div class="flex items-center gap-2 flex-wrap">
          <span class="aw-upd"><?= ui_icon('timer', 'w-3.5 h-3.5') ?><span data-aw-ago><?= e($awAge === null ? t('لم تصل بيانات بعد') : t('آخر تحديث %s', $ago($awAge))) ?></span></span>
          <?php if ($mgr): ?><button type="button" class="btn-primary !py-2 js-aw-pull"><?= ui_icon('refresh', 'w-4 h-4') ?><span><?= e(t('تحديث')) ?></span></button><?php endif; ?>
        </div>
      </div>

      <div class="aw-stats">
        <div class="aw-stat"><div class="n"><?= number_format((int)$counts['all']) ?></div><div class="l"><?= e(t('إجمالي الترسيات')) ?></div></div>
        <div class="aw-stat"><div class="n"><?= number_format($mNew) ?></div><div class="l"><?= e(t('ترسيات هذا الشهر')) ?></div></div>
        <div class="aw-stat"><div class="n"><?= number_format(count($counts['by'])) ?></div><div class="l"><?= e(t('دول مغطّاة')) ?></div></div>
        <div class="aw-stat"><div class="n" dir="ltr"><?php $top = $counts['by'] ? array_key_first($counts['by']) : ''; echo $top ? tnd_flag_svg($top, 'aw-fl') . ' ' . number_format((int)reset($counts['by'])) : '—'; ?></div><div class="l"><?= e(t('الأكثر ترسيةً')) ?></div></div>
      </div>

      <?php $secs = []; foreach ($rows as $r) { $sx = ($r['src'] ?? '') === 'gnews' ? '' : trim((string)$r['sector']); if ($sx !== '') $secs[$sx] = ($secs[$sx] ?? 0) + 1; } arsort($secs); // في أخبار Google الخانة اسم الناشر لا القطاع ?>
      <?php if ($counts['by']): ?>
      <div class="aw-bar" id="aw-co">
        <button type="button" class="aw-chip <?= $co === '' ? 'on' : '' ?>" data-co=""><?= e(t('كل الدول')) ?><em><?= number_format((int)$counts['all']) ?></em></button>
        <?php foreach ($counts['by'] as $code => $n): ?>
        <button type="button" class="aw-chip <?= $co === $code ? 'on' : '' ?>" data-co="<?= e($code) ?>"><?= tnd_flag_svg($code, 'aw-fl') ?> <?= e(tnd_country_name($code, false)) ?><em><?= number_format((int)$n) ?></em></button>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php $srcN = []; $wins = []; foreach ($rows as $r) { $k0 = (string)($r['src'] ?? 'gcc'); $srcN[$k0] = ($srcN[$k0] ?? 0) + 1; $w0 = trim((string)$r['winner']); if ($w0 !== '') $wins[$w0] = ($wins[$w0] ?? 0) + 1; } arsort($wins); $wins = array_slice($wins, 0, 6, true);
        $SRCL = ['gcc' => t('أخبار المناقصات الخليجية'), 'gnews' => t('أخبار Google'), 'etimad' => t('منصة اعتماد')]; ?>
      <?php if (count($srcN) > 1 || $mine): ?>
      <div class="aw-bar" id="aw-srcs"><span class="aw-lbl"><?= e(t('المصدر')) ?></span>
        <button type="button" class="aw-chip on" data-src=""><?= e(t('كل المصادر')) ?><em><?= number_format(count($rows)) ?></em></button>
        <?php if ($mine): ?><button type="button" class="aw-chip" data-src="mine"><?= ui_icon('spark', 'w-3.5 h-3.5') ?><?= e(t('في مجالك')) ?><em><?= number_format($mine) ?></em></button><?php endif; ?>
        <?php foreach ($srcN as $k0 => $n0): ?><button type="button" class="aw-chip" data-src="<?= e($k0) ?>"><?= e($SRCL[$k0] ?? $k0) ?><em><?= number_format($n0) ?></em></button><?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if (count($wins) > 1): ?>
      <div class="aw-top6"><span class="aw-lbl"><?= ui_icon('trophy', 'w-4 h-4') ?><?= e(t('الأكثر فوزًا')) ?></span>
        <?php foreach ($wins as $w0 => $n0): ?><button type="button" class="aw-w" data-w="<?= e(mb_strtolower($w0)) ?>"><span class="aw-av sm"><?= e(mb_substr(preg_replace('/^(شركة|مجموعة|تحالف)\s+(ال)?/u', '', $w0), 0, 1)) ?></span><span class="truncate" dir="auto"><?= e($w0) ?></span><em><?= (int)$n0 ?></em></button><?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ($rows): ?>
      <?php if ($ix): ?><div class="tnd-ix" id="aw-ix"><span><small><?= e(t('من مركز المؤشرات')) ?></small><b><?= e($ix[1]) ?></b></span><button type="button" aria-label="<?= e(t('إلغاء هذا المرشح')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button></div><?php endif; ?>
      <div class="aw-tools">
        <label class="aw-q"><?= ui_icon('search', 'w-4 h-4') ?><input type="search" id="aw-q" value="<?= e($q0) ?>" placeholder="<?= e(t('ابحث بالشركة، العميل، أو المشروع…')) ?>"></label>
        <select id="aw-sec" class="aw-sel"><option value=""><?= e(t('كل القطاعات')) ?></option><?php foreach ($secs as $sx => $n): ?><option value="<?= e($sx) ?>"<?= (string)$sx === $sec0 ? ' selected' : '' ?>><?= e($sx) ?> (<?= (int)$n ?>)</option><?php endforeach; ?></select>
        <select id="aw-per" class="aw-sel"><option value="0"><?= e(t('أي وقت')) ?></option><option value="7"><?= e(t('آخر أسبوع')) ?></option><option value="30"><?= e(t('آخر شهر')) ?></option><option value="90"><?= e(t('آخر 3 شهور')) ?></option></select>
        <select id="aw-val" class="aw-sel"><option value=""><?= e(t('أي قيمة')) ?></option><option value="has"><?= e(t('القيمة معلنة')) ?></option><option value="1e8"><?= e(t('أكثر من 100 مليون')) ?></option><option value="1e9"><?= e(t('أكثر من مليار')) ?></option></select>
        <select id="aw-sort" class="aw-sel"><option value="new"><?= e(t('الأحدث')) ?></option><option value="old"><?= e(t('الأقدم')) ?></option><option value="val"><?= e(t('الأعلى قيمة')) ?></option></select>
        <button type="button" id="aw-clr" class="aw-clr hidden"><?= ui_icon('x', 'w-3.5 h-3.5') ?><?= e(t('مسح')) ?></button>
        <span class="aw-n" id="aw-n"></span>
      </div>
      <?php endif; ?>

      <?php if (!$rows): ?>
        <div class="card aw-empty"><?= e(t('لا توجد ترسيات بعد. ستظهر خلال ساعات، أو اضغط «تحديث» الآن.')) ?></div>
      <?php else: ?>
      <p class="aw-none hidden" id="aw-none"><?= e(t('لا توجد ترسيات تطابق هذه الفلاتر.')) ?></p>
      <div class="aw-grid">
        <?php foreach ($rows as $r):
          $fl = tnd_country_flag((string)$r['country']); $url = (string)$r['url'];
          $aw = $r['awarded_at'] ? fmt_date($r['awarded_at'], 'd/m/Y') : ''; $pub = $r['published_at'] ? fmt_date($r['published_at'], 'd/m/Y') : '';
          $ts = strtotime((string)($r['awarded_at'] ?: $r['published_at'] ?: $r['first_seen'])) ?: 0;
          $vt = (string)$r['value_text']; $vn = 0; if (preg_match('/([\d][\d,\.]*)/u', $vt, $vm)) { $vn = (float)str_replace(',', '', $vm[1]); if (preg_match('/مليار|billion|bn/iu', $vt)) $vn *= 1e9; elseif (preg_match('/مليون|million|\bm\b/iu', $vt)) $vn *= 1e6; elseif (preg_match('/ألف|الف|thousand/iu', $vt)) $vn *= 1e3; } ?>
        <?php $SRC = ['gcc' => t('أخبار المناقصات الخليجية'), 'gnews' => t('أخبار Google'), 'etimad' => t('منصة اعتماد')]; $sk = (string)($r['src'] ?? 'gcc'); $wn = trim((string)$r['winner']); ?>
        <article class="aw-card" data-id="<?= (int)$r['id'] ?>" data-mine="<?= (int)$r['mine'] ?>" data-src="<?= e($sk) ?>" data-co="<?= e(strtoupper((string)$r['country'])) ?>" data-sec="<?= e(($r['src'] ?? '') === 'gnews' ? '' : trim((string)$r['sector'])) ?>" data-ts="<?= (int)$ts ?>" data-val="<?= $vn ?>" data-q="<?= e(mb_strtolower($r['title'] . ' ' . $r['client'] . ' ' . $r['winner'] . ' ' . $r['sector'] . ' ' . ($r['q0'] ?? ''))) ?>">
          <div class="aw-tags">
            <?php if ($r['country']): ?><span class="aw-tag"><?= tnd_flag_svg((string)$r['country'], 'aw-fl') ?><?= e(tnd_country_name((string)$r['country'], false)) ?></span><?php endif; ?>
            <span class="aw-srcb s-<?= e($sk) ?>"><?= e($SRC[$sk] ?? $sk) ?></span>
            <?php if ($r['sector'] && $sk !== 'gnews'): ?><span class="aw-sec"><?= e((string)$r['sector']) ?></span><?php endif; ?>
          </div>
          <h3 class="aw-ttl" dir="auto"><a href="<?= e(url('tender_awards', ['id' => (int)$r['id']])) ?>"><?= e((string)$r['title']) ?></a></h3>
          <?php if ($wn !== ''): ?><div class="aw-winner"><span class="aw-av"><?= e(mb_substr(preg_replace('/^(شركة|مجموعة|تحالف)\s+(ال)?/u', '', $wn), 0, 1)) ?></span><div class="min-w-0"><span class="k"><?= e(t('الشركة الفائزة')) ?></span><b dir="auto"><?= e($wn) ?></b></div></div><?php endif; ?>
          <div class="aw-rows">
            <?php if ($r['client']): ?><div class="aw-r"><span class="k"><?= e(t('الجهة')) ?></span><span class="v" dir="auto"><?= e((string)$r['client']) ?></span></div><?php endif; ?>
          </div>
          <div class="aw-foot">
            <?php if ($r['value_text']): ?><span class="aw-valp"><?= e((string)$r['value_text']) ?></span><?php else: ?><span class="aw-date"><?= e(t('القيمة غير معلنة')) ?></span><?php endif; ?>
            <span class="aw-date"><?= $aw ? e($sk === 'etimad' ? t('أُغلق التقديم %s', $aw) : $aw) : e($pub) ?></span>
            <a class="aw-src" href="<?= e(url('tender_awards', ['id' => (int)$r['id']])) ?>"><?= e(t('التفاصيل')) ?> <?= lang() === 'en' ? '→' : '←' ?></a>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
      <nav class="aw-pager" id="aw-pg"></nav>
      <?php endif; ?>
    </div>
    <script>
    (function () {
      var grid = document.querySelector('.aw-grid'); if (!grid) return;
      var cards = [].slice.call(grid.querySelectorAll('.aw-card')), PS = 24, pg = 0, co = <?= json_encode($co) ?>;
      var $ = function (i) { return document.getElementById(i); }, q = $('aw-q'), sec = $('aw-sec'), per = $('aw-per'), val = $('aw-val'), srt = $('aw-sort'), clr = $('aw-clr');
      var now = Date.now() / 1000, src = '', ix = <?= json_encode($ix ? array_fill_keys($ix[0], 1) : null) ?>, ixb = $('aw-ix');
      function ixOff() { if (ix) { ix = null; ixb.remove(); history.replaceState(history.state, '', <?= json_encode(url('tender_awards'), JSON_UNESCAPED_SLASHES) ?>); } }
      if (ixb) ixb.querySelector('button').addEventListener('click', function () { ixOff(); run(); });
      function run(keep) {
        if (!keep) pg = 0;
        var v = (q.value || '').trim().toLowerCase(), d = +per.value, vv = val.value, hit = [];
        cards.forEach(function (c) { var x = c.dataset, ok = (!ix || ix[x.id]) && (!co || x.co === co) && (!src || (src === 'mine' ? x.mine === '1' : x.src === src)) && (!sec.value || x.sec === sec.value) && (!d || (+x.ts && +x.ts >= now - d * 86400)) && (!v || x.q.indexOf(v) > -1)
          && (!vv || (vv === 'has' ? +x.val > 0 : +x.val >= +vv)); if (ok) hit.push(c); c.style.display = 'none'; });
        var k = srt.value; hit.sort(function (a, b) { return k === 'val' ? (+b.dataset.val - +a.dataset.val) : (k === 'old' ? (+a.dataset.ts - +b.dataset.ts) : (+b.dataset.ts - +a.dataset.ts)); });
        hit.forEach(function (c) { grid.appendChild(c); });
        var pages = Math.ceil(hit.length / PS); if (pg >= pages) pg = Math.max(0, pages - 1);
        hit.slice(pg * PS, pg * PS + PS).forEach(function (c) { c.style.display = ''; });
        $('aw-n').textContent = hit.length + ' / ' + cards.length; $('aw-none').classList.toggle('hidden', hit.length > 0);
        clr.classList.toggle('hidden', !(ix || v || sec.value || d || vv || co || src || k !== 'new'));
        var h = '', last = -1, btn = function (i, l, dis) { return '<button type="button"' + (dis ? ' disabled' : ' data-pg="' + i + '"') + (l == null && i === pg ? ' class="on"' : '') + '>' + (l == null ? i + 1 : l) + '</button>'; };
        if (pages > 1) { h = btn(pg - 1, '‹', pg === 0); for (var i = 0; i < pages; i++) if (i === 0 || i === pages - 1 || Math.abs(i - pg) <= 1) { if (last > -1 && i - last > 1) h += '<span>…</span>'; h += btn(i); last = i; } h += btn(pg + 1, '›', pg >= pages - 1); }
        $('aw-pg').innerHTML = h;
      }
      $('aw-pg').addEventListener('click', function (e) { var b = e.target.closest('[data-pg]'); if (!b) return; pg = +b.dataset.pg; run(true); window.scrollTo({ top: grid.getBoundingClientRect().top + scrollY - 120, behavior: 'smooth' }); });
      var cb = $('aw-co'); if (cb) cb.addEventListener('click', function (e) { var b = e.target.closest('[data-co]'); if (!b) return; co = b.dataset.co; cb.querySelectorAll('[data-co]').forEach(function (x) { x.classList.toggle('on', x === b); }); run(); });
      var sb = $('aw-srcs'); if (sb) sb.addEventListener('click', function (e) { var b = e.target.closest('[data-src]'); if (!b) return; src = b.dataset.src; sb.querySelectorAll('[data-src]').forEach(function (x) { x.classList.toggle('on', x === b); }); run(); });
      document.querySelectorAll('.aw-w').forEach(function (b) { b.addEventListener('click', function () { q.value = b.dataset.w; run(); q.scrollIntoView({ behavior: 'smooth', block: 'center' }); }); });
      q.addEventListener('input', function () { run(); }); [sec, per, val, srt].forEach(function (el) { el.addEventListener('change', function () { run(); }); });
      clr.addEventListener('click', function () { ixOff(); q.value = ''; sec.value = ''; per.value = '0'; val.value = ''; srt.value = 'new'; co = ''; src = ''; if (sb) sb.querySelectorAll('[data-src]').forEach(function (x) { x.classList.toggle('on', x.dataset.src === ''); }); if (cb) cb.querySelectorAll('[data-co]').forEach(function (x) { x.classList.toggle('on', x.dataset.co === ''); }); run(); });
      run();
    })();
    </script>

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
      var C = <?= json_encode(['csrf' => csrf_token(), 'url' => url('tender_awards'), 'err' => t('حدثت مشكلة.'), 'busy' => t('جارٍ التحديث…'), 'done' => t('تمّ تحديث الترسيات ✓'), 'none' => t('لا توجد ترسيات جديدة الآن.'), 'bg' => t('بدأ التحديث، الترسيات هتظهر خلال دقيقتين تقريبًا.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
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
