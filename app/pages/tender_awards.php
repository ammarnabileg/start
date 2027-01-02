<?php
/* ترسيات العقود: أخبار ترسيات العقود في دول الخليج (العميل · الشركة الفائزة · القيمة · تاريخ الترسية) — تُجمع مجانًا من GCC Tender News */
$mgr = is_ws_owner();
$J = function (array $d, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); exit(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); };

/** نصوص ترسية واحدة، لترجمتها عند التصفح بالإنجليزية (أسماء الشركات في اعتماد تبقى كما سُجّلت) */
$enV = fn($v) => str_replace('ر.س', 'SAR', taws_value_txt((string)$v, false)); // المبلغ بالإنجليزية بقواعد ثابتة
$awTexts = function (array $aw): array { $d = (array)($aw['detail_arr'] ?? []); $x = [$aw['title'], $aw['client'], $aw['sector'], $aw['value_text'], $d['scope'] ?? '']; if (!in_array($aw['src'] ?? '', ['etimad', 'bahrain'], true)) $x[] = $aw['winner'];
    foreach ((array)($d['facts'] ?? []) as $f) { $x[] = $f[0]; $x[] = $f[1]; } return array_values(array_filter(array_map('strval', array_merge($x, (array)($d['story'] ?? []), (array)($d['sources'] ?? []))), 'strlen')); };

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = (string)($_POST['action'] ?? '');
    // تحديث تلقائي خلفي: بيشتغل مع فتح الصفحة، محمي بالساعة داخليًا
    if ($a === 'autopull' && function_exists('tnd_awards_tick')) {
        $bg = tnd_bg_respond(['ok' => true, 'bg' => true, 'since' => time()]); if (!$bg) { session_write_close(); ignore_user_abort(true); @set_time_limit(300); }
        $new = 0;
        try { $r = tnd_awards_tick(); if (preg_match('/\+(\d+)\//', $r, $m)) $new = (int)$m[1]; } catch (Throwable $e) {}
        if ($bg) exit;
        $J(['ok' => true, 'new' => $new, 'at' => (string)setting('awards_pulled_at', '')]);
    }
    if ($a === 'state') { session_write_close(); $r = json_decode(tnd_live('awards_last_stats'), true); $J(['ok' => true, 'at' => is_array($r) ? (int)strtotime((string)($r['at'] ?? '')) : 0, 'new' => (int)($r['new'] ?? 0)]); }
    // تفاصيل الخبر وملخصه يُجلبان بعد ظهور الصفحة، ومحاولة واحدة كل ست ساعات لكل خبر
    if ($a === 'load') {
        session_write_close(); @set_time_limit(90); $lid = (int)($_POST['id'] ?? 0); $aw = tnd_award_get($lid, false); if (!$aw) $J(['ok' => false], 404);
        if (!empty($aw['detail'])) $J(['ok' => true, 'done' => true]);
        if (!ai_lock('awdet', $lid)) $J(['ok' => true, 'done' => false]);
        if (throttle_count('awdet', (string)$lid, 360) > 0) $J(['ok' => true, 'done' => false]); throttle_hit('awdet', (string)$lid);
        try { if ($aw['src'] === 'gnews') taws_enrich(1, $lid); else tnd_award_get($lid); } catch (Throwable $e) { error_log('award detail: ' . $e->getMessage()); }
        $x = tnd_award_get($lid, false); $J(['ok' => true, 'done' => !$x || !empty($x['detail'])]);
    }
    if ($a === 'pull') {
        if (!$mgr) $J(['ok' => false, 'error' => t('ليس لديك صلاحية لهذا الإجراء.')], 403);
        $ls = json_decode(tnd_live('awards_last_stats'), true); $la = is_array($ls) ? (int)strtotime((string)($ls['at'] ?? '')) : 0; // المصدر مشترك بين كل الشركات
        if (!is_admin() && $la > time() - 600) $J(['ok' => false, 'error' => t('حُدّثت المصادر قبل قليل. يمكنك التحديث مجددًا بعد عشر دقائق.')], 429);
        if (!ai_lock('aw_src', 0)) $J(['ok' => false, 'error' => t('التحديث جارٍ الآن. ستظهر الترسيات الجديدة عند انتهائه.')], 409);
        // السحب الكامل بياخد دقيقتين تقريبًا: نرد فورًا ونكمّل في الخلفية لو السيرفر يسمح
        if (function_exists('tnd_bg_respond') && tnd_bg_respond(['ok' => true, 'bg' => true, 'since' => time()])) { try { tnd_awards_pull_now(); } catch (Throwable $e) { error_log('awards pull: ' . $e->getMessage()); } exit; }
        session_write_close(); ignore_user_abort(true);
        try { @set_time_limit(300); $res = tnd_awards_pull_now(); $J(['ok' => true, 'res' => $res]); }
        catch (Throwable $e) { error_log('awards pull: ' . $e->getMessage()); $J(['ok' => false, 'error' => t('تعذّر التحديث الآن. حاول بعد قليل.')], 502); }
    }
    // الترجمة إلى الإنجليزية لخبر واحد عند فتحه، على رصيد الشركة إن شغّلت الذكاء الاصطناعي
    if ($a === 'tr') { session_write_close(); @set_time_limit(90); $aw = tnd_award_get((int)($_POST['id'] ?? 0)); if (!$aw || !tnd_ai_on() || !tnl_quota()) $J(['ok' => false]); $J(['ok' => true, 'n' => tnl_fill($awTexts($aw), 40, 60)]); }
    $J(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}

// صفحة تفاصيل ترسية واحدة (جوه الموقع، من غير ما نودّي المستخدم للمصدر)
$aid = (int)($_GET['id'] ?? 0);
if ($aid > 0) {
    $aw = tnd_award_get($aid, false); // بلا طلب خارجي أثناء فتح الصفحة
    $load = $aw && empty($aw['detail']) && ($aw['src'] === 'gnews' ? tnd_ai_on() : str_contains((string)$aw['url'], 'gcctendernews.com')) && throttle_count('awdet', (string)$aid, 360) < 1;
    if (!$aw) { flash('error', t('الترسية غير موجودة.')); redirect(url('tender_awards')); }
    // القوائم ذات الصلة تُحسب من البيانات الأصلية (قبل الترجمة) حتى تطابق الأسماء كما هي في القاعدة
    $rel = function_exists('taws_related') ? array_merge(taws_related($aw), taws_related_tenders($aw)) : [];
    $ord = ['same' => 0, 'winner' => 1, 'client' => 2, 'tenders' => 3, 'sector' => 4, 'tenders_act' => 5, 'country' => 6]; usort($rel, fn($a, $b) => $ord[$a['k']] <=> $ord[$b['k']]);
    $core = fn($s) => trim((string)preg_replace('/^(?:شركة|مؤسسة)\s+/u', '', trim((string)preg_replace('/\s*[\(（][^()（）]*[\)）]\s*$/u', '', (string)$s)))); // للبحث في قائمة الترسيات
    foreach ($rel as $g) if ($g['k'] === 'same') foreach ($g['items'] as $r) foreach (['client', 'winner', 'value_text'] as $k) if (taws_blank($aw[$k]) === '') $aw[$k] = $r[$k]; // ما ذكره خبر آخر عن الصفقة نفسها
    $rawP = [taws_blank($aw['winner']), taws_blank($aw['client'])]; // الاسم الأصلي قبل الترجمة
    $raw = ['winner' => $core(taws_blank($aw['winner'])), 'client' => $core(taws_blank($aw['client'])), 'agency' => ''];
    foreach ($rel as $g) if ($g['k'] === 'tenders' && $g['items']) $raw['agency'] = (string)$g['items'][0]['agency'];
    foreach ((array)($aw['detail_arr']['facts'] ?? []) as $i => $f) if (($f[0] ?? '') === 'طريقة القراءة') $aw['detail_arr']['facts'][$i] = [t('طريقة القراءة'), t('قراءة آلية من تقرير ممسوح ضوئيًّا. راجع التقرير الرسمي قبل الاعتماد عليها.')];
    $need = false;
    if (lang() === 'en') { $x = $awTexts($aw); $m = tnl_get($x); foreach ($x as $s) if (tnl_need($s) && !isset($m[$s])) $need = tnd_ai_on(); $tr = fn($s) => is_string($s) ? ($m[$s] ?? $s) : $s; $orig = (string)$aw['title'];
        foreach (['title', 'client', 'winner', 'sector'] as $k) $aw[$k] = $tr($aw[$k]); $aw['value_text'] = $enV($tr($aw['value_text'])); $d = $aw['detail_arr']; $d['scope'] = $tr($d['scope'] ?? '');
        foreach ((array)($d['facts'] ?? []) as $i => $f) $d['facts'][$i] = [$tr($f[0]), $tr($f[1])]; foreach (['story', 'sources'] as $k) $d[$k] = array_map($tr, (array)($d[$k] ?? [])); $aw['detail_arr'] = $d; $aw['orig'] = $orig !== $aw['title'] ? $orig : '';
        // القوائم ذات الصلة: ما تُرجم من قبل فقط (بلا أي طلب جديد للذكاء الاصطناعي)
        $x = []; foreach ($rel as $g) foreach ($g['items'] as $r) foreach (['title', 'client', 'winner', 'sector', 'value_text', 'name', 'agency'] as $k) if (isset($r[$k])) $x[] = (string)$r[$k]; foreach ($rel as $g) if (isset($g['label'])) $x[] = (string)$g['label'];
        $m2 = tnl_get($x); $t2 = fn($s) => $m2[(string)$s] ?? (string)$s;
        foreach ($rel as $gi => $g) { if (isset($g['label'])) $rel[$gi]['label'] = $t2($g['label']);
            foreach ($g['items'] as $ri => $r) { foreach (['title', 'client', 'sector', 'name', 'agency'] as $k) if (isset($r[$k])) $rel[$gi]['items'][$ri][$k] = $t2($r[$k]);
                if (isset($r['winner']) && !in_array($r['src'] ?? '', ['etimad', 'bahrain'], true)) $rel[$gi]['items'][$ri]['winner'] = $t2($r['winner']);
                if (isset($r['value_text'])) $rel[$gi]['items'][$ri]['value_text'] = $enV($t2($r['value_text'])); } } }
    $tid = (int)($aw['detail_arr']['tid'] ?? 0); $bids = $tid ? tb_rows($tid) : []; $tdr = null; if ($tid) { $q = db()->prepare('SELECT * FROM tenders WHERE id = ?'); $q->execute([$tid]); $tdr = $q->fetch(PDO::FETCH_ASSOC) ?: null; }
    render(mb_strimwidth((string)$aw['title'], 0, 70, '…'), 'tender_awards', function () use ($aw, $need, $bids, $tdr, $rel, $raw, $rawP, $load) {
        $d = $aw['detail_arr']; $sk = (string)($aw['src'] ?? 'gcc'); $en = lang() === 'en'; $arr = $en ? '→' : '←';
        $win = taws_blank($aw['winner']); $cli = taws_blank($aw['client']); $val = taws_blank($aw['value_text']); $ref = trim((string)($tdr['ref'] ?? $d['ref'] ?? ''));
        $date = $aw['awarded_at'] ? fmt_date($aw['awarded_at'], $sk === 'bahrain' ? 'm/Y' : 'd/m/Y') : ''; // تقرير البحرين يذكر الشهر لا اليوم
        $kv = array_values(array_filter([[t('القيمة'), $val, 'money'], [t('الجهة'), $cli, 'building'], [$sk === 'etimad' ? t('أُغلق تقديم العروض') : ($sk === 'gnews' ? t('تاريخ الخبر') : ($sk === 'bahrain' ? t('شهر الترسية') : t('تاريخ الترسية'))), $date, 'calendar'], [t('الرقم المرجعي'), $ref, 'hash']], fn($x) => $x[1] !== ''));
        // حقائق المصدر: بلا القيم الفارغة («لم يُعلن في المصدر») وبلا ما ظهر في الأعلى
        $top = array_map(fn($s) => preg_replace('/\s+/u', ' ', trim((string)$s)), [$win, $cli, $val]);
        $facts = array_values(array_filter((array)($d['facts'] ?? []), fn($f) => is_array($f) && taws_blank((string)($f[1] ?? '')) !== '' && !in_array(preg_replace('/\s+/u', ' ', trim((string)$f[1])), $top, true)));
        $story = array_values(array_filter(array_map('strval', (array)($d['story'] ?? [])), fn($p) => trim($p) !== '' && ($en || preg_match('/\p{Arabic}/u', $p)))); // في العرض العربي: لا فقرات إنجليزية
        $pubName = $sk === 'gnews' ? trim((string)$aw['sector'], " |\t") : '';
        $SRC = taws_src_names(); $aw['url'] = tnd_http((string)$aw['url']);
        $av = function ($n) { $x = trim((string)preg_replace('/^[«"\'\s(]*(?:(?:ال)?(?:شركة|مجموعة|تحالف|مؤسسة)\s+)?[«"\'\s]*(?:ال(?=\p{Arabic}{2}))?/u', '', (string)$n));
            if (preg_match('/^\p{Arabic}[\p{Arabic}\p{Mn}]?/u', $x, $m)) return $m[0]; return mb_strtoupper(mb_substr($x, 0, 1)); };
        $dleft = fn($dl) => (int)round((strtotime(fmt_date((string)$dl, 'Y-m-d')) - strtotime(fmt_date(date('Y-m-d H:i:s'), 'Y-m-d'))) / 86400); // الأيام بتوقيت الشركة
        $left = function (int $n) { if ($n <= 0) return t('ينتهي اليوم'); if ($n === 1) return t('باقٍ يوم واحد'); if ($n === 2) return t('باقٍ يومان'); return $n <= 10 ? t('باقٍ %s أيام', $n) : t('باقٍ %s يومًا', $n); };
        $GT = ['same' => [t('الخبر نفسه في مصادر أخرى'), 'link'], 'winner' => [t('ترسيات أخرى للشركة نفسها'), 'trophy'], 'client' => [t('ترسيات أخرى للجهة نفسها'), 'building'], 'tenders' => [t('منافسات مفتوحة لدى الجهة نفسها'), 'target'],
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
          .awd-chip{display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;font-weight:600;color:rgb(var(--ink-600));background:rgb(var(--ink-100));border-radius:8px;padding:.25rem .55rem}
          a.awd-chip:hover{background:rgb(var(--brand-50));color:rgb(var(--brand-700))}
          .awd-chip.s-gnews{background:#E0F2FE;color:#0369A1}.awd-chip.s-etimad{background:rgb(var(--brand-50));color:rgb(var(--brand-700))}
          .awd-fl{display:inline-block;width:1.2rem;height:.85rem;border-radius:2px;box-shadow:0 0 0 1px rgb(15 42 29/.12)}
          .awd-win{display:flex;align-items:center;gap:.75rem;background:rgb(var(--brand-50));border-radius:14px;padding:.7rem .85rem}
          .awd-win .av{flex:none;width:2.7rem;height:2.7rem;border-radius:12px;display:grid;place-items:center;background:rgb(var(--brand-500));color:#fff;font-weight:800;font-size:1.15rem}
          .awd-win .k{display:flex;align-items:center;gap:.3rem;font-size:.75rem;color:rgb(var(--brand-700));font-weight:700}
          .awd-win b{display:block;font-size:1rem;color:rgb(var(--ink-900));line-height:1.6;overflow-wrap:anywhere}
          .awd-kv{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.55rem}.awd-kv.n1{grid-template-columns:minmax(0,1fr)}
          @media (max-width:639px){.awd-kv.n3 div:last-child{grid-column:1/-1}}@media (min-width:640px){.awd-kv.n3{grid-template-columns:repeat(3,minmax(0,1fr))}}@media (min-width:1700px){.awd-kv.n4{grid-template-columns:repeat(4,minmax(0,1fr))}}
          .awd-kv div{border:1px solid rgb(var(--ink-200));border-radius:12px;padding:.6rem .75rem;min-width:0}
          .awd-kv dt{display:flex;align-items:center;gap:.3rem;font-size:.75rem;color:rgb(var(--ink-500));margin-bottom:.2rem}.awd-kv dt svg{color:rgb(var(--ink-400));flex:none}
          .awd-kv dd{font-size:.88rem;font-weight:700;color:rgb(var(--ink-900));line-height:1.6;overflow-wrap:anywhere}.awd-kv .v dd{color:rgb(var(--brand-700))}
          .awd-facts{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.6rem}
          @media(max-width:640px){.awd-facts{grid-template-columns:1fr}}
          .awd-fact{border:1px solid rgb(var(--ink-200));border-radius:14px;background:rgb(var(--surface));padding:.8rem .9rem}
          .awd-fact dt{font-size:.75rem;color:rgb(var(--ink-500));margin-bottom:.25rem}
          .awd-fact dd{font-size:.88rem;font-weight:700;color:rgb(var(--ink-900));line-height:1.6;overflow-wrap:anywhere}
          .awd-box{border:1px solid rgb(var(--ink-200));border-radius:16px;background:rgb(var(--surface));padding:1rem 1.1rem}
          .awd-box h2{font-size:.95rem;font-weight:800;color:rgb(var(--ink-900));margin-bottom:.5rem}
          .awd-box p{font-size:.9rem;line-height:1.95;color:rgb(var(--ink-700));margin-bottom:.7rem;max-width:78ch}
          .awd-box p:last-child{margin-bottom:0}
          .awd-src{font-size:.78rem;color:rgb(var(--ink-500))}[dir=rtl] .awd-fact dd,[dir=rtl] .awd-kv dd{text-align:right}
          .awd-bids{display:flex;flex-direction:column;gap:.5rem;margin-bottom:.8rem}.awd-bids li{position:relative;overflow:hidden;display:flex;align-items:center;justify-content:space-between;gap:1rem;border:1px solid rgb(var(--ink-200));border-radius:12px;padding:.6rem .8rem .75rem}.awd-bids li.win{border-color:rgb(var(--brand-500));background:rgb(var(--brand-50))}.awd-bids b{font-size:.88rem;font-weight:700;color:rgb(var(--ink-900));overflow-wrap:anywhere}.awd-bids em{font-style:normal;font-size:.75rem;font-weight:700;background:rgb(var(--brand-fill,7 130 72));color:#fff;border-radius:99px;padding:1px 8px;margin-inline-start:.4rem;white-space:nowrap}.awd-bids span{display:block;font-size:.75rem;color:rgb(var(--ink-500))}.awd-bids strong{font-size:.86rem;white-space:nowrap;color:rgb(var(--ink-900))}.awd-bids i{position:absolute;bottom:0;inset-inline-start:0;height:3px;background:rgb(var(--ink-300))}.awd-bids li.win i{background:rgb(var(--brand-500))}
          .awd-side{display:flex;flex-direction:column;gap:.85rem;min-width:0}
          .awd-rel{border:1px solid rgb(var(--ink-200));border-radius:16px;background:rgb(var(--surface));overflow:hidden}
          .awd-rel h2{display:flex;align-items:center;gap:.45rem;padding:.75rem .9rem .55rem;font-size:.86rem;font-weight:800;color:rgb(var(--ink-900));line-height:1.5}
          .awd-rel h2 svg{flex:none;color:rgb(var(--brand-600))}.awd-rel h2 span{flex:1;min-width:0}
          .awd-rel h2 em{font-style:normal;font-size:.75rem;font-weight:700;color:rgb(var(--ink-600));background:rgb(var(--ink-100));border-radius:99px;padding:1px 8px;flex:none}
          .awd-rel .sub{display:block;font-size:.75rem;font-weight:600;color:rgb(var(--ink-500));margin-top:.1rem}
          .awd-rel li{border-top:1px solid rgb(var(--ink-100))}.awd-rel li[hidden]{display:none}
          .awd-rel li a{display:block;padding:.6rem .9rem;transition:background .12s}.awd-rel li a:hover{background:rgb(var(--ink-50))}
          .awd-rel li b{display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;font-size:.82rem;font-weight:700;line-height:1.6;color:rgb(var(--ink-900))}
          .awd-rel li a:hover b{color:rgb(var(--brand-700))}
          .awd-rel .m{display:flex;align-items:center;gap:.4rem;margin-top:.25rem;font-size:.75rem;color:rgb(var(--ink-500));min-width:0}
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
          .dark .awd-chip,.dark .awd-rel h2 em{background:rgb(255 255 255/.08);color:rgb(var(--ink-600))}.dark .awd-chip.s-gnews{background:rgb(56 189 248/.15);color:#7dd3fc}.dark .awd-chip.s-etimad{background:rgb(37 235 136/.12);color:#6ee7b7}
          .dark .awd-rel li a:hover{background:rgb(255 255 255/.04)}.dark .awd-rel .due{background:rgb(251 191 36/.15);color:#fcd34d}.dark .awd-rel .due.soon{background:rgb(248 113 113/.15);color:#fca5a5}
        </style>
        <div class="awd-wrap">
          <div class="awd-top">
            <a class="awd-back" href="<?= e(url('tender_awards')) ?>"><?= $en ? '←' : '→' ?> <?= e(t('رجوع لكل الترسيات')) ?></a>
            <div class="awd-acts">
              <button type="button" class="awd-btn" id="awd-copy" data-done="<?= e(t('نُسخ الرابط')) ?>"><?= ui_icon('link', 'w-3.5 h-3.5') ?><span><?= e(t('نسخ الرابط')) ?></span></button>
              <?php if ($tdr && $sk === 'etimad'): ?><a class="awd-btn" href="<?= e(url('tenders', ['all' => 1, 'open' => (int)$tdr['id']])) ?>"><?= ui_icon('target', 'w-3.5 h-3.5') ?><?= e(t('المنافسة الأصلية')) ?></a><?php endif; ?>
              <?php if ($sk !== 'gcc' && $aw['url']): ?><a class="awd-btn" href="<?= e((string)$aw['url']) ?>" target="_blank" rel="noopener"><?= e($sk === 'etimad' ? t('المنافسة على اعتماد') : ($sk === 'bahrain' ? t('التقرير الرسمي') : t('الخبر في مصدره'))) ?> ↗</a><?php endif; ?>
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
                <?php if ($need): ?><p id="awd-tr" class="my-2"><button type="button" class="btn-ghost" data-wait="<?= e(t('نترجم التفاصيل إلى الإنجليزية…')) ?>"><?= e(t('ترجم التفاصيل بالذكاء الاصطناعي')) ?></button></p><?php endif; ?>
                <?php if ($win !== ''): ?><div class="awd-win"><span class="av"><?= e($av($win)) ?></span><div class="min-w-0"><span class="k"><?= ui_icon('trophy', 'w-3.5 h-3.5') ?><?= e(t('الشركة الفائزة')) ?></span><b dir="auto"><?= e($win) ?></b><?php if ($rawP[0] !== ''): ?><a class="link text-sm" href="<?= e(mp_url('company', $rawP[0])) ?>"><?= e(t('ملف الشركة')) ?></a><?php endif; ?></div></div><?php endif; ?>
                <?php if ($kv): ?><dl class="awd-kv n<?= count($kv) ?>"><?php foreach ($kv as [$k, $v, $ic]): ?><div class="<?= $ic === 'money' ? 'v' : '' ?>"><dt><?= ui_icon($ic, 'w-3.5 h-3.5') ?><?= e($k) ?></dt><dd dir="auto"><?= e($v) ?><?php if ($ic === 'building' && $rawP[1] !== ''): ?> <a class="link text-sm" href="<?= e(mp_url('agency', $rawP[1])) ?>"><?= e(t('ملف الجهة')) ?></a><?php endif; ?></dd></div><?php endforeach; ?></dl><?php endif; ?>
              </header>
              <?php if ($facts): ?><dl class="awd-facts"><?php foreach ($facts as $f): ?><div class="awd-fact"><dt><?= e((string)$f[0]) ?></dt><dd dir="auto"><?= e((string)$f[1]) ?></dd></div><?php endforeach; ?></dl><?php endif; ?>
              <?php if ($bids): $mx = max(array_map(fn($b) => (float)$b['amount'], $bids)) ?: 1; $cu = fn($v) => rtrim(rtrim(number_format((float)$v, 2), '0'), '.') . ' ' . tnd_cur((string)($bids[0]['cur'] ?? '') ?: 'SAR'); ?>
              <div class="awd-box"><h2><?= e(t('المتقدمون وعروضهم')) ?> <span class="awd-chip"><?= count(array_unique(array_column($bids, 'ckey'))) ?></span></h2><ul class="awd-bids">
                <?php foreach (array_slice($bids, 0, 60) as $b): $v = $b['win'] && $b['awarded'] !== null ? $b['awarded'] : $b['amount']; ?><li class="<?= $b['win'] ? 'win' : '' ?>"><div><b dir="auto"><?= e($b['company']) ?></b><?php if ($b['win']): ?><em><?= e(t('رست عليه')) ?></em><?php endif; ?><span dir="auto"><?= e(implode(' · ', array_filter([(string)$b['grp'], tb_tech((string)$b['tech'])]))) ?></span></div><strong><?= $v === null ? e(t('لم يُعلن')) : e($cu($v)) ?></strong><i style="width:<?= round(max(2, (float)$b['amount'] / $mx * 100), 1) ?>%"></i></li><?php endforeach; ?>
              </ul><?php if (count($bids) > 60): ?><p class="awd-src"><?= e(t('نعرض 60 عرضًا من %s.', number_format(count($bids)))) ?></p><?php endif; ?><p class="awd-src"><?= e(t('المصدر: نتائج الترسية المعلنة على منصة اعتماد.')) ?></p></div><?php endif; ?>
              <?php if (($d['scope'] ?? '') !== ''): ?><div class="awd-box"><h2><?= e(t('نطاق العقد')) ?></h2><p dir="auto"><?= e($d['scope']) ?></p></div><?php endif; ?>
              <?php if ($story): ?><div class="awd-box"><h2><?= e(t('الخبر الكامل')) ?></h2><?php foreach ($story as $p): ?><p dir="auto"><?= e($p) ?></p><?php endforeach; ?>
                <?php if ($d['sources']): ?><p class="awd-src"><?= e(t('المصادر: %s', implode($en ? ', ' : '، ', array_map(fn($s) => trim((string)$s, " |\t"), $d['sources'])))) ?></p><?php endif; ?></div>
              <?php elseif ($sk === 'gnews'): ?><div class="awd-box"><p id="awd-ld"><?= e(t('لا يوجد ملخص لهذا الخبر هنا، ويمكنك قراءته في مصدره من الزر أعلى الصفحة.')) ?></p><?php if ($load): ?><button type="button" class="btn-ghost mt-3" id="awd-ai" data-wait="<?= e(t('نُعدّ ملخصًا عربيًّا لهذا الخبر…')) ?>"><?= e(t('لخّص الخبر بالذكاء الاصطناعي')) ?></button><?php endif; ?></div>
              <?php elseif (!$facts && !$bids && $sk === 'gcc'): ?><div class="awd-box"><p id="awd-ld"><?= e($load ? t('نحمّل تفاصيل الخبر…') : t('تعذّر تحميل تفاصيل الخبر الآن، فحاول مرة أخرى بعد قليل.')) ?></p></div><?php endif; ?>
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
        <script<?= csp_nz() ?>>
        (function () {
          var c = document.getElementById('awd-copy');
          if (c) c.addEventListener('click', function () { var s = c.querySelector('span'), o = s.textContent, ok = function () { s.textContent = c.dataset.done; c.classList.add('ok'); setTimeout(function () { s.textContent = o; c.classList.remove('ok'); }, 1600); };
            if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(location.href).then(ok, function () { window.fxToast && fxToast(<?= json_encode(t('تعذّر النسخ. انسخ الرابط من شريط العنوان.'), JSON_UNESCAPED_UNICODE) ?>, 'error'); }); else { var t = document.createElement('textarea'); t.value = location.href; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); ok(); } catch (e) {} t.remove(); } });
          document.querySelectorAll('.awd-rel [data-more]').forEach(function (b) { var o = b.textContent, sec = b.closest('.awd-rel'), open = false;
            b.addEventListener('click', function () { open = !open; sec.querySelectorAll('li[data-x]').forEach(function (li) { li.hidden = !open; }); b.textContent = open ? b.dataset.less : o; }); });
          // العمود الأقصر يثبت أثناء التمرير، والأطول يتحرك مع الصفحة
          var cols = [].slice.call(document.querySelectorAll('.awd-grid [data-stick]')), fit = function () { cols.forEach(function (el) { el.classList.toggle('is-stick', el.offsetHeight < innerHeight - 96); }); };
          if (cols.length > 1) { fit(); addEventListener('resize', fit); if (window.ResizeObserver) { var ro = new ResizeObserver(fit); cols.forEach(function (el) { ro.observe(el); }); } }
        })();
        </script>
        <?php if ($load): ?><script<?= csp_nz() ?>>(function(){var go=function(){var f=new FormData();f.append('_csrf',<?= json_encode(csrf_token()) ?>);f.append('action','load');f.append('id',<?= (int)$aw['id'] ?>);var p=document.getElementById('awd-ld')||document.querySelector('.awd-box:last-child p'),bad=function(){if(p)p.textContent=<?= json_encode(t('لم نجد تفاصيل إضافية لهذا الخبر. يمكنك قراءته في مصدره.'), JSON_UNESCAPED_UNICODE) ?>;};fetch(<?= json_encode(url('tender_awards'), JSON_UNESCAPED_SLASHES) ?>,{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){j.done?location.reload():bad();}).catch(bad);};<?php if ($aw['src'] !== 'gnews'): ?>go();<?php else: ?>var b=document.getElementById('awd-ai');if(b)b.onclick=function(){b.disabled=true;b.textContent=b.dataset.wait;go();};<?php endif; ?>})();</script><?php endif; ?>
        <?php if ($need): ?><script<?= csp_nz() ?>>(function(){var f=new FormData();f.append('_csrf',<?= json_encode(csrf_token()) ?>);f.append('action','tr');f.append('id',<?= (int)$aw['id'] ?>);var p=document.getElementById('awd-tr'),b=p&&p.querySelector('button');if(!b)return;var x=function(){p.remove();if(window.fxToast)fxToast(<?= json_encode(t('تعذّرت الترجمة الآن. حاول مرة أخرى بعد قليل.'), JSON_UNESCAPED_UNICODE) ?>,'error');};b.onclick=function(){b.disabled=true;b.textContent=b.dataset.wait;fetch(<?= json_encode(url('tender_awards'), JSON_UNESCAPED_SLASHES) ?>,{method:'POST',body:f,credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){j.ok&&j.n>0?location.reload():x();}).catch(x);};})();</script><?php endif; ?>
        <?php
    }, ['hideTitle' => true]);
    return;
}

// روابط «عرض الكل» والفلاتر المحفوظة في العنوان
$gs = fn(string $k, int $n = 120) => is_string($_GET[$k] ?? null) ? mb_substr(trim($_GET[$k]), 0, $n) : '';
$counts = tnd_awards_counts(); $cap = 3000; $rows = tnd_awards_list('', $cap);
$ix = function_exists('mi_ix_awards') ? mi_ix_awards(array_filter($_GET, 'is_string')) : null; // رابط من مركز المؤشرات: العقود نفسها التي يتكوّن منها الرقم، ولو تجاوزت حد القائمة
if ($ix) { $have = array_flip(array_column($rows, 'id')); foreach (array_chunk(array_values(array_filter($ix[0], fn($x) => !isset($have[$x]))), 500) as $ch) $rows = array_merge($rows, db()->query('SELECT id, src, country, title, client, winner, sector, value_text, awarded_at, published_at, first_seen, url FROM gcc_awards WHERE hidden = 0 AND id IN (' . implode(',', array_map('intval', $ch)) . ')')->fetchAll()); }
$co = strtoupper(preg_replace('/[^A-Za-z]/', '', $gs('co'))); if (!isset($counts['by'][$co])) $co = ''; // دولة بلا ترسيات: كل الدول بدل قائمة فارغة بلا سبب ظاهر
$S0 = ['co' => $co, 'q' => $gs('q'), 'sec' => $gs('sec', 160), 'src' => preg_replace('/[^a-z]/', '', $gs('src')), 'per' => in_array($gs('per'), ['m', '7', '30', '90'], true) ? $gs('per') : '0', 'val' => in_array($gs('val'), ['has', '1e8', '1e9'], true) ? $gs('val') : '', 'sort' => in_array($gs('sort'), ['old', 'val'], true) ? $gs('sort') : 'new'];
if ($ix) $S0 = ['co' => '', 'q' => '', 'sec' => '', 'src' => '', 'per' => '0', 'val' => '', 'sort' => 'new']; // مرشحات الرابط تخص مركز المؤشرات وطُبّقت هناك
foreach ($rows as $i => $r) { foreach (['client', 'winner', 'value_text'] as $k) $rows[$i][$k] = taws_blank($r[$k]); $rows[$i]['sar'] = taws_value_sar($rows[$i]['value_text'], (string)$r['country']); } // «لم يُعلن في المصدر» وأمثالها ليست قيمة تُعرض
// ما يخص مجال الشركة: كلمات البحث ودول العمل نفسها المستخدمة في صفحة المنافسات
$cfg = tnd_cfg(); $mine = 0; $mk = 'aw_mine_' . (int)ws('id'); $mh = md5(json_encode([$cfg['words'], $cfg['not'], $cfg['co'], $cfg['noen'], array_map(fn($r) => [$r['id'], $r['title'], $r['sector'], $r['country']], $rows)])); // المطابقة تُحسب مرة لكل تغيّر في الكلمات أو الترسيات
$mc = mi_cache_get($mk, 7 * 86400); $mc = ($mc['h'] ?? '') === $mh ? array_flip($mc['ids']) : null;
foreach ($rows as $i => $r) { $rows[$i]['mine'] = $mc !== null ? (isset($mc[$r['id']]) ? 1 : 0) : ($cfg['words'] && tnd_hits(['name' => (string)$r['title'], 'activity' => $r['src'] === 'gnews' ? '' : (string)$r['sector'], 'country' => (string)$r['country']], $cfg['words'], $cfg['not'], $cfg['co'], $cfg['noen']) ? 1 : 0); $mine += $rows[$i]['mine']; }
if (!$mc) mi_cache_put($mk, ['h' => $mh, 'ids' => array_column(array_filter($rows, fn($r) => $r['mine']), 'id')]);
if (lang() === 'en') { $x = []; foreach ($rows as $r) array_push($x, (string)$r['title'], (string)$r['client'], (string)$r['winner'], (string)$r['sector'], (string)$r['value_text']); $m = tnl_get($x);
    foreach ($rows as $i => $r) { $rows[$i]['q0'] = $r['title'] . ' ' . $r['client'] . ' ' . $r['winner']; $rows[$i]['sec0'] = (string)$r['sector']; foreach (['title', 'client', 'sector', 'value_text', 'winner'] as $k) if (($k !== 'winner' || !in_array($r['src'], ['etimad', 'bahrain'], true)) && isset($m[(string)$r[$k]])) $rows[$i][$k] = $m[(string)$r[$k]]; $rows[$i]['value_text'] = $enV($rows[$i]['value_text']); } unset($x, $m); }

$more = fn(int $n) => $n < 1 ? '' : ($n === 1 ? t('في مصدرين') : ($n < 10 ? t('في %s مصادر', $n + 1) : t('في %s مصدرًا', $n + 1)));
$secs = $srcN = $wins = $coN = $flags = $D = []; $SRCL = taws_src_names();
foreach ($rows as $r) { $sk = (string)$r['src']; $cc = strtoupper((string)$r['country']); $sx = $sk === 'gnews' ? '' : trim((string)$r['sector']); $wn = trim((string)$r['winner']); // في أخبار Google الخانة اسم الناشر لا القطاع
    if ($sx !== '') $secs[$sx] = ($secs[$sx] ?? 0) + 1; $srcN[$sk] = ($srcN[$sk] ?? 0) + 1; if ($wn !== '') $wins[$wn] = ($wins[$wn] ?? 0) + 1; if ($cc !== '') { $coN[$cc] = ($coN[$cc] ?? 0) + 1; $flags[$cc] ??= [tnd_flag_svg($cc, 'aw-fl'), tnd_country_name($cc, false)]; }
    $dt = $r['awarded_at'] ?: $r['published_at']; $dx = $dt ? fmt_date($dt, $sk === 'bahrain' ? 'm/Y' : 'd/m/Y') : '';
    $D[] = [(int)$r['id'], (string)$r['title'], (string)$r['client'], $wn, (string)$r['value_text'], $cc, $sk, $sx, $sk === 'etimad' && $r['awarded_at'] ? t('أُغلق التقديم %s', $dx) : $dx, strtotime((string)($dt ?: $r['first_seen'])) ?: 0, (int)$r['sar'], (int)$r['mine'], (string)($r['q0'] ?? ''), $more((int)($r['more'] ?? 0))]; }
arsort($secs); arsort($wins); arsort($coN); $wins = array_slice($wins, 0, 6, true); if ($S0['co'] !== '' && !isset($coN[$S0['co']])) $S0['co'] = '';
foreach ($rows as $r) if ($S0['sec'] !== '' && ($r['sec0'] ?? '') === $S0['sec']) { $S0['sec'] = (string)$r['sector']; break; }
usort($D, fn($a, $b) => $b[9] <=> $a[9]); // ترتيب العرض نفسه في المتصفح
if (($_GET['ajax'] ?? '') === 'all') { header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: private, no-store'); exit(json_encode(['r' => $D, 'f' => (object)$flags], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)); }
// الصفحة تُفتح بأول البطاقات، ويُجلب الباقي عند أول بحث أو تصفية أو انتقال. الرابط الذي يحمل فلاتر يأخذها كاملة
$dN = count($D); $pre = null; if (!$ix && $dN > 96 && ($S0['co'] . $S0['src'] . $S0['sec']) !== '' && $S0['q'] === '' && $S0['per'] === '0' && $S0['val'] === '' && $S0['sort'] === 'new') { $pre = $S0['co'] . '|' . $S0['src'] . '|' . $S0['sec']; // رابط بدولة أو مصدر أو قطاع: صفوفه وحدها
    $D = array_values(array_filter($D, fn($r) => ($S0['co'] === '' || $r[5] === $S0['co']) && ($S0['src'] === '' || ($S0['src'] === 'mine' ? $r[11] : $r[6] === $S0['src'])) && ($S0['sec'] === '' || $r[7] === $S0['sec']))); }
if (!$ix && $dN > 96 && $S0 === ['co' => '', 'q' => '', 'sec' => '', 'src' => '', 'per' => '0', 'val' => '', 'sort' => 'new']) $D = array_slice($D, 0, 48);

render(t('ترسيات العقود'), 'tender_awards', function () use ($ix, $rows, $counts, $mgr, $mine, $S0, $cap, $D, $dN, $pre, $flags, $secs, $srcN, $wins, $coN, $SRCL) {
    $awAge = tnd_pull_age('awards_pulled_at');
    $ago = function ($sec) { if ($sec < 3600) return t('من %s دقيقة', max(1, intdiv($sec, 60))); if ($sec < 86400) return t('من %s ساعة', intdiv($sec, 3600)); return t('من %s يوم', intdiv($sec, 86400)); };
    $sel = fn(string $id, string $lbl, array $o, string $on) => '<select id="' . $id . '" class="aw-sel" aria-label="' . e($lbl) . '">' . implode('', array_map(fn($v, $l) => '<option value="' . e((string)$v) . '"' . ((string)$v === $on ? ' selected' : '') . '>' . e($l) . '</option>', array_keys($o), $o)) . '</select>';
    $chip = fn(string $k, string $v, string $h, int $n, bool $on) => '<button type="button" class="aw-chip' . ($on ? ' on' : '') . '" aria-pressed="' . ($on ? 'true' : 'false') . '" data-' . $k . '="' . e($v) . '">' . $h . '<em>' . number_format($n) . '</em></button>';
    ?>
    <style>
      .aw-wrap{display:flex;flex-direction:column;gap:1rem}
      .aw-bar{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem}
      .aw-chip{display:inline-flex;align-items:center;gap:.35rem;padding:.35rem .7rem;border-radius:999px;border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));font-size:.8rem;font-weight:600;color:rgb(var(--ink-600));cursor:pointer;transition:.12s}
      .aw-chip:hover{border-color:rgb(var(--brand-200))}.aw-chip.on{background:rgb(var(--brand-50));border-color:rgb(var(--brand-100));color:rgb(var(--brand-600))}
      .dark .aw-chip{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1);color:rgb(var(--ink-600))}.dark .aw-chip.on{background:rgb(37 235 136/.15);color:#6ee7b7}
      .aw-chip em{font-style:normal;font-size:.75rem;background:rgba(0,0,0,.06);border-radius:99px;padding:0 .4rem}
      .aw-tools{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;margin:0 0 1rem}
      .aw-q{display:flex;align-items:center;gap:.4rem;flex:1 1 240px;min-width:200px;border:1px solid rgb(var(--ink-200));border-radius:12px;background:rgb(var(--surface));padding:0 .75rem;height:2.5rem;color:rgb(var(--ink-400))}.aw-q input{flex:1;border:0;outline:0;background:none;font-size:.88rem;color:rgb(var(--ink-900));min-width:0}
      .aw-sel{height:2.5rem;border:1px solid rgb(var(--ink-200));border-radius:12px;background:rgb(var(--surface));padding:0 .6rem;font-size:.84rem;max-width:220px}
      .aw-clr{display:inline-flex;align-items:center;gap:.25rem;height:2.5rem;padding:0 .7rem;border-radius:12px;color:rgb(185 28 28);font-size:.82rem;font-weight:600}.aw-clr:hover{background:rgb(var(--red-50))}.aw-clr.hidden{display:none}
      .aw-n{flex:none;white-space:nowrap;margin-inline-start:auto;font-size:.8rem;color:rgb(var(--ink-500))}.aw-none{text-align:center;color:rgb(var(--ink-500));padding:2.5rem 0}
      .aw-fl{display:inline-block;width:1.3rem;height:.9rem;border-radius:2px;vertical-align:-2px;box-shadow:0 0 0 1px rgb(15 42 29/.12)}
      .aw-pager{display:flex;flex-wrap:wrap;justify-content:center;gap:.35rem;margin:1.2rem 0 .5rem}.aw-pager button,.aw-pager span{min-width:2.5rem;height:2.5rem;padding:0 .6rem;border-radius:10px;border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));font-weight:600;font-size:.85rem}.aw-pager span{border:0;background:none;display:grid;place-items:center;color:rgb(var(--ink-400))}.aw-pager button.on{background:rgb(var(--brand-fill,7 130 72));border-color:rgb(var(--brand-600));color:#fff}.aw-pager button[disabled]{opacity:.4}
      .dark .aw-q,.dark .aw-sel,.dark .aw-pager button{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1);color:rgb(var(--ink-700))}.dark .aw-q input{color:rgb(var(--ink-800))}
      @media(max-width:640px){.aw-tools{flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none}.aw-q{flex:0 0 70vw}.aw-sel{flex:0 0 auto}}
      .aw-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,320px),1fr));gap:.85rem}
      .aw-card{display:flex;flex-direction:column;gap:.6rem;border:1px solid rgb(var(--ink-200));border-radius:16px;background:rgb(var(--surface));padding:1rem;transition:.15s}
      .aw-srcb{font-size:.75rem;font-weight:600;padding:2px 8px;border-radius:999px;background:rgb(var(--ink-100));color:rgb(var(--ink-600));white-space:nowrap}.aw-srcb.s-etimad{background:rgb(var(--brand-50));color:rgb(var(--brand-700))}
      .aw-card:hover{border-color:rgb(var(--brand-100));box-shadow:0 10px 30px -14px rgb(15 42 29/.22)}
      .dark .aw-card{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1)}
      @media(max-width:640px){.aw-src{display:inline-flex;align-items:center;min-height:40px;padding-inline:.4rem}}
      .aw-top{display:flex;align-items:flex-start;gap:.5rem}
      .aw-ttl{font-size:.92rem;font-weight:700;color:rgb(var(--ink-900));line-height:1.5;flex:1}
      .aw-sec{display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;color:rgb(var(--ink-500));flex:none;white-space:nowrap}
      .aw-rows{display:flex;flex-direction:column;gap:.35rem;font-size:.8rem}
      .aw-r{display:flex;gap:.5rem;align-items:baseline}
      .aw-r .k{color:rgb(var(--ink-400));font-size:.76rem;flex:none;min-width:5.2rem}
      .aw-r .v{color:rgb(var(--ink-700));line-height:1.5}.dark .aw-r .v{color:rgb(var(--ink-600))}
      .aw-win{font-weight:700;color:rgb(var(--ink-900))}.dark .aw-win{color:rgb(var(--ink-700))}
      .aw-val{font-weight:700;color:#047857}.dark .aw-val{color:#6ee7b7}
      .aw-foot{display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-top:.1rem;padding-top:.5rem;border-top:1px dashed rgb(var(--ink-200))}
      .dark .aw-foot{border-color:rgb(255 255 255/.1)}
      .aw-date{font-size:.76rem;color:rgb(var(--ink-400))}
      .aw-src{display:inline-flex;align-items:center;gap:.25rem;font-size:.75rem;font-weight:600;color:rgb(var(--brand-600))}.aw-src:hover{text-decoration:underline}
      .aw-upd{display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;color:rgb(var(--ink-500))}.aw-upd svg{color:rgb(var(--ink-400));flex:none}
      .aw-tags{display:flex;flex-wrap:wrap;align-items:center;gap:.35rem}
      .aw-tag{display:inline-flex;align-items:center;gap:.35rem;font-size:.75rem;font-weight:600;color:rgb(var(--ink-700));background:rgb(var(--ink-50));border:1px solid rgb(var(--ink-200));border-radius:999px;padding:2px 9px 2px 8px}
      .aw-card .aw-sec{font-size:.75rem;background:transparent;margin-inline-start:auto}
      .aw-card .aw-ttl{font-size:.98rem;line-height:1.65}.aw-ttl a:hover{color:rgb(var(--brand-600))}
      .aw-winner{display:flex;align-items:center;gap:.65rem;background:rgb(var(--brand-50));border-radius:12px;padding:.55rem .7rem}
      .aw-winner .k{display:block;font-size:.75rem;color:rgb(var(--brand-700));font-weight:600}.aw-winner b{display:block;font-size:.88rem;color:rgb(var(--ink-900));line-height:1.5;overflow-wrap:anywhere}
      .aw-av{flex:none;width:2.2rem;height:2.2rem;border-radius:10px;display:grid;place-items:center;background:rgb(var(--brand-500));color:#fff;font-weight:800;font-size:.95rem}.aw-av.sm{width:1.6rem;height:1.6rem;border-radius:8px;font-size:.75rem}
      .aw-valp{font-size:.82rem;font-weight:800;color:rgb(var(--brand-700));background:rgb(var(--brand-50));border-radius:8px;padding:3px 9px}
      .aw-foot{margin-top:auto}.aw-foot .aw-src{margin-inline-start:auto}
      .aw-lbl{display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;font-weight:700;color:rgb(var(--ink-500));margin-inline-end:.2rem}
      .aw-top6{display:flex;flex-wrap:wrap;align-items:center;gap:.45rem;margin:.2rem 0 .9rem}
      .aw-w{display:inline-flex;align-items:center;gap:.45rem;max-width:260px;border:1px solid rgb(var(--ink-200));background:rgb(var(--surface));border-radius:12px;padding:.3rem .6rem .3rem .4rem;font-size:.8rem;font-weight:600;color:rgb(var(--ink-800));transition:.12s}
      .aw-w:hover{border-color:rgb(var(--brand-300));background:rgb(var(--brand-50))}.aw-w em{font-style:normal;font-size:.75rem;color:rgb(var(--ink-500))}
      .dark .aw-winner,.dark .aw-valp{background:rgb(37 235 136/.1)}.dark .aw-tag,.dark .aw-w{background:rgb(var(--ink-50));border-color:rgb(255 255 255/.1)}
      .js-aw-pull[disabled] svg{animation:awspin 1s linear infinite}@keyframes awspin{to{transform:rotate(360deg)}}
    </style>
    <div class="aw-wrap">
      <div class="ui-head"><div class="min-w-0"><p><?= e(t('آخر ترسيات العقود في دول الخليج والمنطقة: من فاز بالعقد، وبكم، ومع أي جهة.')) ?></p>
        <div class="flex items-center gap-x-3 gap-y-1 flex-wrap mt-1">
          <span class="aw-upd"><?= ui_icon('timer', 'w-3.5 h-3.5') ?><span><?= e($awAge === null ? t('لم تصل بيانات بعد') : t('آخر تحديث %s', $ago($awAge))) ?></span></span>
          <?php $bhS = is_admin() ? json_decode((string)setting('taws_bh_scan_last', ''), true) : null; if ($bhS && ($bhS['held'] > 0 || !empty($bhS['fail'])) && $bhS['at'] > time() - 30 * 86400): ?><span class="aw-upd"><span><?= e(!empty($bhS['fail']) ? t('تعذّرت قراءة تقرير البحرين المصوّر (%s).', substr((string)$bhS['day'], 0, 7)) : t('تقرير البحرين المصوّر (%1$s): أُضيف %2$s، وتُرك %3$s لم يُقرأ بثقة كافية.', substr((string)$bhS['day'], 0, 7), (int)$bhS['n'], (int)$bhS['held'])) ?> <a class="link" href="<?= e((string)$bhS['url']) ?>" target="_blank" rel="noopener"><?= e(t('التقرير الرسمي')) ?></a></span></span><?php endif; ?>
        </div></div>
        <?php pa_start(); ?><div class="flex items-center gap-2 flex-wrap">
          <?php if ($rows && module_enabled('ads') && can('ads.spend')): ?><a class="btn-ghost !py-2" href="<?= e(url('ad_audiences', ['co' => 'awards'])) ?>" title="<?= e(t('يظهر إعلانك على LinkedIn لموظفي الشركات التي فازت بعقود.')) ?>"><?= ui_icon('megaphone', 'w-4 h-4') ?><span><?= e(t('أعلن للشركات الفائزة')) ?></span></a><?php endif; ?>
          <?php if ($mgr): ?><button type="button" class="btn-primary !py-2 js-aw-pull"><?= ui_icon('refresh', 'w-4 h-4') ?><span><?= e(t('تحديث')) ?></span></button><?php endif; ?>
        </div><?php pa_end(); ?></div>
      <div id="aw-news" role="status"></div>

      <div class="ui-kpis">
        <div class="ui-kpi"><span><?= e(t('إجمالي الترسيات')) ?></span><b><?= number_format((int)$counts['all']) ?></b></div>
        <a class="ui-kpi" href="<?= e(url('tender_awards', ['per' => 'm'])) ?>" title="<?= e(t('اعرض ترسيات هذا الشهر')) ?>"><span><?= e(t('ترسيات هذا الشهر')) ?></span><b><?= number_format((int)$counts['month']) ?></b></a>
        <div class="ui-kpi"><span><?= e(t('دول عربية مغطّاة')) ?></span><b><?= number_format(count(array_filter(array_map('strval', array_keys($counts['by'])), 'mi_arab'))) ?></b></div>
        <?php $top = (string)array_key_first($counts['by']); ?><div class="ui-kpi"><span><?= e(t('الأكثر ترسيةً')) ?></span><b><?= $top !== '' ? tnd_flag_svg($top, 'aw-fl') . ' ' . e(tnd_country_name($top, false)) : '-' ?></b></div>
      </div>

      <?php if (!$rows): ?><div class="card"><?= ui_empty(t('لا توجد ترسيات بعد'), $mgr ? t('ستظهر خلال ساعات، أو اضغط «تحديث» الآن.') : t('ستظهر هنا تلقائيًّا خلال ساعات.'), 'trophy') ?></div><?php else: ?>
      <?php if ($counts['all'] > count($rows)): ?><p class="aw-upd"><?= e(t('نعرض أحدث %1$s ترسية من %2$s.', number_format(count($rows)), number_format((int)$counts['all']))) ?></p><?php endif; ?>
      <div class="aw-bar" id="aw-co" data-fold role="group" aria-label="<?= e(t('الدولة')) ?>"><?= $chip('co', '', e(t('كل الدول')), count($rows), $S0['co'] === '') ?><?php foreach ($coN as $code => $n) echo $chip('co', (string)$code, $flags[$code][0] . ' ' . e($flags[$code][1]), $n, $S0['co'] === (string)$code); ?></div>
      <?php if (count($srcN) > 1 || $mine): if ($S0['src'] !== 'mine' && !isset($srcN[$S0['src']])) $S0['src'] = ''; if ($S0['src'] === 'mine' && !$mine) $S0['src'] = ''; ?>
      <div class="aw-bar" id="aw-srcs" role="group" aria-label="<?= e(t('المصدر')) ?>"><span class="aw-lbl"><?= e(t('المصدر')) ?></span><?= $chip('src', '', e(t('كل المصادر')), count($rows), $S0['src'] === '') ?><?= $mine ? $chip('src', 'mine', ui_icon('spark', 'w-3.5 h-3.5') . e(t('في مجالك')), $mine, $S0['src'] === 'mine') : '' ?><?php foreach ($srcN as $k0 => $n0) echo $chip('src', (string)$k0, e($SRCL[$k0] ?? $k0), $n0, $S0['src'] === (string)$k0); ?></div>
      <?php else: $S0['src'] = ''; endif; ?>
      <?php if (count($wins) > 1): ?>
      <div class="aw-top6" data-fold><span class="aw-lbl"><?= ui_icon('trophy', 'w-4 h-4') ?><?= e(t('الأكثر فوزًا')) ?></span>
        <?php foreach ($wins as $w0 => $n0): ?><button type="button" class="aw-w" data-w="<?= e((string)$w0) ?>"><span class="truncate" dir="auto"><?= e((string)$w0) ?></span><em><?= (int)$n0 ?></em></button><?php endforeach; ?>
      </div>
      <?php endif; ?>
      <?php if ($ix): ?><div class="tnd-ix" id="aw-ix"><span><small><?= e(t('من مركز المؤشرات')) ?></small><b><?= e($ix[1]) ?></b></span><button type="button" aria-label="<?= e(t('إلغاء هذا المرشح')) ?>"><?= ui_icon('x', 'w-4 h-4') ?></button></div><?php endif; ?>
      <div class="aw-tools">
        <label class="aw-q"><?= ui_icon('search', 'w-4 h-4') ?><input type="search" id="aw-q" aria-label="<?= e(t('ابحث في الترسيات')) ?>" value="<?= e($S0['q']) ?>" placeholder="<?= e(t('ابحث بالشركة، العميل، أو المشروع…')) ?>"></label>
        <?php $so = ['' => t('كل القطاعات')]; foreach ($secs as $sx => $n) $so[$sx] = $sx . ' (' . $n . ')'; echo $sel('aw-sec', t('القطاع'), $so, $S0['sec']);
          echo $sel('aw-per', t('الفترة'), ['0' => t('أي وقت'), 'm' => t('هذا الشهر'), '7' => t('آخر أسبوع'), '30' => t('آخر شهر'), '90' => t('آخر 3 شهور')], $S0['per']);
          echo $sel('aw-val', t('القيمة'), ['' => t('أي قيمة'), 'has' => t('القيمة معلنة'), '1e8' => t('أكثر من 100 مليون ريال'), '1e9' => t('أكثر من مليار ريال')], $S0['val']);
          echo $sel('aw-sort', t('ترتيب'), ['new' => t('الأحدث'), 'old' => t('الأقدم'), 'val' => t('الأعلى قيمة')], $S0['sort']); ?>
        <button type="button" id="aw-clr" class="aw-clr hidden"><?= ui_icon('x', 'w-3.5 h-3.5') ?><?= e(t('مسح')) ?></button>
        <button type="button" id="aw-csv" class="btn-ghost !h-10 !py-0 text-sm flex-none whitespace-nowrap"><?= ui_icon('download', 'w-4 h-4') ?><?= e(t('تصدير CSV')) ?></button>
        <span class="aw-n" id="aw-n" role="status"></span>
      </div>
      <p class="aw-upd" id="aw-fx" hidden><?= e(t('المقارنة بالريال السعودي تقريبًا. القيم بعملات لا سعر ثابت لها تبقى خارجها.')) ?></p>
      <div class="hidden" id="aw-none"><?= ui_empty(t('لا توجد ترسيات تطابق هذه الفلاتر'), t('امسح الفلاتر أو جرّب كلمة أخرى.'), 'search') ?></div>
      <div class="aw-grid" id="aw-grid"></div>
      <nav class="aw-pager" id="aw-pg" aria-label="<?= e(t('صفحات الترسيات')) ?>"></nav>
      <script type="application/json" id="aw-data"><?= json_encode(['r' => $D, 'n' => $dN, 'pre' => $pre, 'fail' => t('تعذّر التحميل. تحقق من اتصالك ثم أعد المحاولة.'), 'again' => t('إعادة المحاولة'), 'wait' => t('جارٍ التحميل...'), 'f' => (object)$flags, 's' => $SRCL, 'u' => url('tender_awards', ['id' => '']), 'l' => ['win' => t('الشركة الفائزة'), 'cli' => t('الجهة'), 'noval' => t('القيمة غير معلنة'), 'det' => t('التفاصيل'), 'prev' => t('الصفحة السابقة'), 'next' => t('الصفحة التالية'), 'pg' => t('الصفحة %s'), 'of' => t('%1$s من %2$s'), 'arb' => t('المصدر بالعربية'), 'csvn' => t('صُدّرت الترسيات الظاهرة: %s'), 'csv' => [t('العقد'), t('الشركة الفائزة'), t('الجهة'), t('القيمة'), t('الدولة'), t('القطاع'), t('المصدر'), t('التاريخ')]], 'en' => lang() === 'en'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
      <script<?= csp_nz() ?>>
      (function () { // بيانات مضغوطة ونرسم 24 بطاقة فقط في كل صفحة
        var J = JSON.parse(document.getElementById('aw-data').textContent), R = J.r, L = J.l, PS = 24, pg = 0, $ = function (i) { return document.getElementById(i); }, grid = $('aw-grid'), S = <?= json_encode(['co' => $S0['co'], 'src' => $S0['src']]) ?>;
        var q = $('aw-q'), sec = $('aw-sec'), per = $('aw-per'), val = $('aw-val'), srt = $('aw-sort'), clr = $('aw-clr'), tm, ix = <?= json_encode($ix ? (object)array_fill_keys($ix[0], 1) : null) ?>, ixb = $('aw-ix');
        function ixOff() { if (ix) { ix = null; ixb.remove(); try { history.replaceState(history.state, '', <?= json_encode(url('tender_awards'), JSON_UNESCAPED_SLASHES) ?>); } catch (e) {} } }
        function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
        function nz(s) { s = String(s || '').toLowerCase(); return window.arNorm ? arNorm(s) : s; }
        var m0 = <?= (new DateTime('first day of this month 00:00', new DateTimeZone(site_timezone())))->getTimestamp() ?>, vis = [];
        function prep() { R.forEach(function (r) { r.q = nz([r[1], r[2], r[3], r[7], r[12]].join(' ')); }); } prep();
        // بقية الترسيات: طلب واحد عند أول حاجة إليها، ثم البحث والفرز على كل السجلات في المتصفح
        var full = R.length >= J.n, getting = null, src0 = location.pathname + location.search + (location.search ? '&' : '?') + 'ajax=all';
        function need(cb) { if (!getting) getting = fetch(src0, { credentials: 'same-origin' }).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (j) { R = j.r; J.f = j.f; J.n = R.length; prep(); full = true; }).catch(function (e) { getting = null; throw e; });
          grid.setAttribute('aria-busy', 'true'); $('aw-n').textContent = J.wait;
          getting.then(function () { prep.ar = window.arNorm ? 1 : 0; cb(); }, function () { $('aw-n').innerHTML = ''; $('aw-n').append(J.fail + ' '); var b = document.createElement('button'); b.type = 'button'; b.className = 'underline font-semibold'; b.textContent = J.again; b.onclick = function () { need(cb); }; $('aw-n').append(b); }).then(function () { grid.removeAttribute('aria-busy'); }); }
        function av(n) { var x = n.replace(/^(شركة|مجموعة|تحالف|مؤسسة)\s+/, '').replace(/^ال/, ''); return (Array.from(x)[0] || '').toUpperCase(); }
        function card(r) { var f = J.f[r[5]], u = esc(J.u + r[0]);
          return '<article class="aw-card" data-id="' + r[0] + '"><div class="aw-tags">' + (f ? '<span class="aw-tag">' + f[0] + esc(f[1]) + '</span>' : '') + '<span class="aw-srcb s-' + esc(r[6]) + '">' + esc(J.s[r[6]] || r[6]) + '</span>' + (r[13] ? '<span class="aw-srcb">' + esc(r[13]) + '</span>' : '') + (r[7] ? '<span class="aw-sec">' + esc(r[7]) + '</span>' : '') + (J.en && /[\u0600-\u06ff]/.test(r[1]) ? '<span class="aw-srcb">' + esc(L.arb) + '</span>' : '') + '</div>'
            + '<h2 class="aw-ttl" dir="auto"><a href="' + u + '">' + esc(r[1]) + '</a></h2>'
            + (r[3] ? '<div class="aw-winner"><span class="aw-av" aria-hidden="true">' + esc(av(r[3])) + '</span><div class="min-w-0"><span class="k">' + esc(L.win) + '</span><b dir="auto">' + esc(r[3]) + '</b></div></div>' : '')
            + (r[2] ? '<div class="aw-rows"><div class="aw-r"><span class="k">' + esc(L.cli) + '</span><span class="v" dir="auto">' + esc(r[2]) + '</span></div></div>' : '')
            + '<div class="aw-foot">' + (r[4] ? '<span class="aw-valp" dir="auto">' + esc(r[4]) + '</span>' : '<span class="aw-date">' + esc(L.noval) + '</span>') + '<span class="aw-date">' + esc(r[8]) + '</span><a class="aw-src" href="' + u + '" aria-label="' + esc(L.det + ': ' + r[1]) + '">' + esc(L.det) + ' ' + (J.en ? '→' : '←') + '</a></div></article>'; }
        function link() { if (ix) return; /* عنوان مركز المؤشرات يبقى كما هو حتى يعيد العدد نفسه */ var p = new URLSearchParams(location.search), set = function (k, v, d) { if (v && v !== d) p.set(k, v); else p.delete(k); }; set('co', S.co); set('src', S.src); set('q', q.value.trim()); set('sec', sec.value); set('per', per.value, '0'); set('val', val.value); set('sort', srt.value, 'new'); set('pg', String(pg + 1), '1'); var s = p.toString(); try { history.replaceState(history.state, '', location.pathname + (s ? '?' + s : '')); } catch (e) {} }
        function run(keep) { if (window.arNorm && !prep.ar) { prep.ar = 1; prep(); } if (!keep) pg = 0; var v = q.value.trim().toLowerCase(), ws = nz(v).split(/\s+/).filter(Boolean), t0 = per.value === '0' ? 0 : per.value === 'm' ? m0 : Date.now() / 1000 - per.value * 86400, vv = val.value, k = srt.value;
          var pre = J.pre && !v && !t0 && !vv && k === 'new' && [S.co, S.src, sec.value].join('|') === J.pre; // الصفوف المطلوبة وصلت مع الصفحة
          if (!full && !pre && (J.pre || v || t0 || vv || sec.value || S.co || S.src || k !== 'new' || (pg + 1) * PS > R.length)) { need(function () { run(true); }); return; }
          var hit = R.filter(function (r) { return (!ix || ix[r[0]]) && (!S.co || r[5] === S.co) && (!S.src || (S.src === 'mine' ? r[11] : r[6] === S.src)) && (!sec.value || r[7] === sec.value) && (!t0 || r[9] >= t0) && ws.every(function (w) { return r.q.indexOf(w) > -1; }) && (per.value !== 'm' || r[9] <= Date.now() / 1000) && (!vv || (vv === 'has' ? r[4] : r[10] >= +vv)); });
          hit.sort(function (a, b) { return k === 'val' ? b[10] - a[10] || b[9] - a[9] : k === 'old' ? a[9] - b[9] : b[9] - a[9]; });
          vis = hit; var cnt = full || pre ? hit.length : J.n, pages = Math.ceil(cnt / PS); pg = Math.max(0, Math.min(pg, pages - 1)); grid.innerHTML = hit.slice(pg * PS, pg * PS + PS).map(card).join('');
          $('aw-n').textContent = L.of.replace('%1$s', cnt.toLocaleString('en')).replace('%2$s', J.n.toLocaleString('en')); $('aw-none').classList.toggle('hidden', hit.length > 0); $('aw-fx').hidden = !(k === 'val' || (vv && vv !== 'has'));
          clr.classList.toggle('hidden', !(ix || v || sec.value || t0 || vv || S.co || S.src || k !== 'new'));
          var h = '', last = -1, btn = function (i, l, dis, lb) { return '<button type="button" aria-label="' + esc(lb || L.pg.replace('%s', i + 1)) + '"' + (dis ? ' disabled' : ' data-pg="' + i + '"') + (l == null && i === pg ? ' class="on" aria-current="page"' : '') + '>' + (l == null ? i + 1 : l) + '</button>'; };
          if (pages > 1) { h = btn(pg - 1, '‹', pg === 0, L.prev); for (var i = 0; i < pages; i++) if (i === 0 || i === pages - 1 || Math.abs(i - pg) <= 1) { if (last > -1 && i - last > 1) h += '<span>…</span>'; h += btn(i); last = i; } h += btn(pg + 1, '›', pg >= pages - 1, L.next); }
          $('aw-pg').innerHTML = h; }
        function go() { run(); link(); }
        function chips(box, k) { if (!box) return; box.addEventListener('click', function (e) { var b = e.target.closest('[data-' + k + ']'); if (!b) return; S[k] = b.dataset[k]; mark(box, k); go(); }); }
        function mark(box, k) { if (box) box.querySelectorAll('[data-' + k + ']').forEach(function (x) { var on = x.dataset[k] === S[k]; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on); }); }
        chips($('aw-co'), 'co'); chips($('aw-srcs'), 'src');
        $('aw-pg').addEventListener('click', function (e) { var b = e.target.closest('[data-pg]'); if (!b) return; pg = +b.dataset.pg; run(true); link(); window.scrollTo({ top: grid.getBoundingClientRect().top + scrollY - 120, behavior: matchMedia('(prefers-reduced-motion:reduce)').matches ? 'auto' : 'smooth' }); var c = $('aw-pg').querySelector('[aria-current]'); if (c) c.focus({ preventScroll: true }); });
        document.querySelectorAll('.aw-w').forEach(function (b) { b.addEventListener('click', function () { q.value = b.dataset.w; go(); q.scrollIntoView({ block: 'center' }); }); });
        q.addEventListener('input', function () { clearTimeout(tm); tm = setTimeout(go, 150); }); [sec, per, val, srt].forEach(function (el) { el.addEventListener('change', go); });
        if (ixb) ixb.querySelector('button').addEventListener('click', function () { ixOff(); go(); });
        clr.addEventListener('click', function () { ixOff(); q.value = ''; sec.value = ''; per.value = '0'; val.value = ''; srt.value = 'new'; S.co = S.src = ''; mark($('aw-co'), 'co'); mark($('aw-srcs'), 'src'); go(); q.focus(); });
        // رقم الصفحة في العنوان: الرجوع من ترسية يعيد إلى المكان نفسه
        pg = Math.max(0, (parseInt(new URLSearchParams(location.search).get('pg'), 10) || 1) - 1); run(true); if (q.value) document.addEventListener('DOMContentLoaded', function () { run(true); });
        $('aw-csv').addEventListener('click', function () { var put = function () { run(true); var c = function (x) { x = String(x == null ? '' : x); if (/^[=+\-@\t\r]/.test(x)) x = "'" + x; return '"' + x.replace(/"/g, '""') + '"'; };
          var a = document.createElement('a'); a.href = URL.createObjectURL(new Blob(['\ufeff' + [L.csv].concat(vis.map(function (r) { return [r[1], r[3], r[2], r[4], (J.f[r[5]] || ['', r[5]])[1], r[7], J.s[r[6]] || r[6], r[8]]; })).map(function (r) { return r.map(c).join(','); }).join('\r\n')], { type: 'text/csv;charset=utf-8' })); a.download = 'awards.csv'; a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); }, 5000); if (window.fxToast) fxToast(L.csvn.replace('%s', vis.length.toLocaleString('en'))); };
          if (full) put(); else need(put); });
      })();
      </script>
      <?php endif; ?>
    </div>
    <script<?= csp_nz() ?>>
    (function () {
      var C = <?= json_encode(['csrf' => csrf_token(), 'url' => url('tender_awards'), 'err' => t('حدثت مشكلة.'), 'busy' => t('جارٍ التحديث…'), 'none' => t('لا توجد ترسيات جديدة الآن.'), 'bg' => t('بدأ التحديث، وسنخبرك هنا عند انتهائه.'), 'news' => t('وصلت ترسيات جديدة: %s'), 'show' => t('عرض الجديد')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      function req(a) { var f = new FormData(); f.append('_csrf', C.csrf); f.append('action', a); return fetch(C.url, { method: 'POST', body: f, credentials: 'same-origin', keepalive: a === 'autopull' }).then(function (r) { return r.json(); }); }
      function toast(m, k) { if (window.fxToast) fxToast(m, k || 'success'); }
      // الجديد يُعرض بزر، حتى لا تضيع الفلاتر ومكان القراءة
      function news(n) { var b = document.getElementById('aw-news'); b.innerHTML = '<div class="card aw-newsb"><span></span><button type="button" class="btn-primary !py-1.5 !text-xs"></button></div>'; b.querySelector('span').textContent = C.news.replace('%s', n); var x = b.querySelector('button'); x.textContent = C.show; x.onclick = function () { location.reload(); }; }
      req('autopull').then(function (j) { if (j && j.ok && j.new > 0) news(j.new); else if (j && j.bg) [20, 90, 240].forEach(function (s) { setTimeout(function () { if (document.hidden || document.querySelector('.aw-newsb')) return; req('state').then(function (x) { if (x.at >= j.since && x.new > 0) news(x.new); }).catch(function () {}); }, s * 1000); }); }).catch(function () {});
      var b = document.querySelector('.js-aw-pull'); if (!b) return; var s = b.querySelector('span'), o = s.textContent, n = 0, since = 0;
      function end() { b.disabled = false; s.textContent = o; }
      function poll() { req('state').then(function (j) { if (j.at >= since) { end(); if (j.new > 0) news(j.new); else toast(C.none); } else again(); }).catch(again); }
      function again() { if (++n < 25) setTimeout(poll, 15000); else end(); }
      b.addEventListener('click', function () { b.disabled = true; s.textContent = C.busy;
        req('pull').then(function (j) { if (!j || !j.ok) { end(); return toast((j && j.error) || C.err, 'error'); } if (j.bg) { toast(C.bg); n = 0; since = j.since; return setTimeout(poll, 15000); } end(); var c = (j.res && j.res.new) || 0; if (c > 0) news(c); else toast(C.none); })
          .catch(function () { end(); toast(C.err, 'error'); }); });
    })();
    </script>
    <?php
});
