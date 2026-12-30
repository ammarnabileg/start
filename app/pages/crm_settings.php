<?php
/** إعدادات العملاء: المراحل، ومسارات المبيعات، ونتائج سلاسل Apollo، وقالب البريد. للمدير فقط */
$wid = (int)ws('id');
$mgr = can('crm.manage') || is_ws_owner();
$back = function (string $h) { redirect(url('crm_settings') . '#' . $h); };
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$mgr) { flash('error', t('ليس لديك صلاحية تعديل إعدادات العملاء.')); redirect(url('crm_settings')); }
    $a = is_scalar($_POST['action'] ?? '') ? (string)($_POST['action'] ?? '') : ''; $pal = crm_stage_palette();
    $arr = function (string $k): array { return array_filter((array)($_POST[$k] ?? []), 'is_scalar'); };
    $txt = function ($v, int $n) { return is_scalar($v) ? mb_substr(trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)$v)), 0, $n) : ''; };
    $low = function (string $s) { return mb_strtolower($s); };
    // القيم التي عُرضت عند فتح الصفحة: ما لم يغيّره المستخدم لا يُكتب، فلا يعود بصمت فوق تعديل زميل
    $was = is_string($_POST['was'] ?? null) ? (array)json_decode($_POST['was'], true) : []; $nl2 = function ($v) { return trim(str_replace("\r\n", "\n", (string)$v)); };
    $new = function (string $k, array $v) use ($was, $nl2) { foreach ($v as $i => $x) if (isset($was[$k][$i]) && is_scalar($was[$k][$i]) && $nl2($was[$k][$i]) === $nl2($x)) unset($v[$i]); return $v; };
    // خطأ في خانة لا يضيّع بقية المكتوب: ما غيّره المستخدم يعود إلى خاناته
    $keep = function () use ($a, $was, $new) {
        $f = []; foreach ($_POST as $k => $v) { if (in_array($k, ['_csrf', 'action', 'was'], true)) continue;
            if (is_array($v)) { foreach ($new($k, array_filter($v, 'is_scalar')) as $i => $x) $f[$k . '[' . $i . ']'] = mb_substr((string)$x, 0, 500); } elseif (!isset($was[$k]) || (string)$was[$k] !== (string)$v) $f[$k] = mb_substr((string)$v, 0, 500); }
        foreach ((array)($was['on'] ?? []) as $i => $x) if ($x && ($a === 'lost' || $a === 'pstages') && empty($_POST['on'][$i])) $f['on[' . $i . ']'] = false;
        if ($a === 'mailtpl' && !empty($was['on']) && empty($_POST['on'])) $f['on'] = false;
        $_SESSION['cs_old'] = ['a' => $a, 'f' => array_slice($f, 0, 200, true)];
    };
    $jout = function (array $d, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; };
    // السجل يذكر ما تغيّر: القديم ← الجديد
    $diff = function (array $x, array $y): string { $o = []; foreach ($y as $k => $v) if (!array_key_exists($k, $x)) $o[] = '+ «' . $v . '»'; elseif ((string)$x[$k] !== (string)$v) $o[] = '«' . $x[$k] . '» → «' . $v . '»'; foreach (array_diff_key($x, $y) as $v) $o[] = '- «' . $v . '»'; return implode('; ', $o); };
    // الترتيب يُكتب إن غيّره المستخدم فقط
    $ordIn = is_string($_POST['ord'] ?? null) && isset($was['ord']) && $was['ord'] !== $_POST['ord'] ? array_slice(array_filter(explode(',', $_POST['ord']), function ($k) { return (bool)preg_match('/^[a-z_0-9]{1,40}$/', $k); }), 0, 40) : null;
    $tplIn = function () use ($txt) {
        $lg = $txt($_POST['logo'] ?? '', 501); $sig = is_scalar($_POST['sig'] ?? '') ? mb_substr(trim((string)($_POST['sig'] ?? '')), 0, 500) : ''; $cl = $txt($_POST['color'] ?? '', 7);
        // رابط http لا يظهر في أغلب برامج البريد
        if ($lg !== '' && (mb_strlen($lg) > 500 || !preg_match(stripos(base_url(), 'http://') === 0 ? '~^https?://[^\s"\'<>]+$~i' : '~^https://[^\s"\'<>]+$~i', $lg))) throw new CrmException(t('رابط الشعار غير صحيح. اختر الشعار من مكتبة الوسائط، أو استخدم رابطًا يبدأ بـ https.'));
        return ['on' => !empty($_POST['on']) ? 1 : 0, 'color' => preg_match('/^#[0-9a-f]{6}$/i', $cl) ? $cl : '#078248', 'logo' => $lg, 'sig' => mb_scrub($sig), 'footer' => $txt($_POST['footer'] ?? '', 300)];
    };
    if ($a === 'trash_back') { // استرجاع عدة عملاء بضغطة
        $ids = array_slice(array_unique(array_filter(array_map('intval', $arr('ids')))), 0, 100); $ok = $er = []; $note = '';
        foreach ($ids as $id) { $r = crm_trash_restore($id, (int)(current_user()['id'] ?? 0), true); if ($r['ok']) { $ok[] = $id; $note = $r['note'] ?: $note; } else $er[] = $r['error']; }
        $jout(['ok' => true, 'done' => $ok, 'note' => $note, 'left' => crm_trash_list('', 0, 1)['n'], 'failed' => count($er), 'error' => $er[0] ?? '']);
    }
    if ($a === 'mail_test') { // نسخة إلى بريد صاحب الحساب نفسه فقط، بما هو مكتوب الآن
        $me = current_user(); $to = (string)($me['email'] ?? '');
        if (!empty($_SESSION['impersonator'])) $jout(['ok' => false, 'error' => t('لا يمكن إرسال التجربة أثناء الدخول بحساب مستخدم آخر.')], 403);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) $jout(['ok' => false, 'error' => t('أضف بريدك في صفحة حسابي أولًا.')], 400);
        if (throttle_count('mailtest', (string)$me['id'], 60) >= 5) $jout(['ok' => false, 'error' => t('أرسلت 5 تجارب خلال ساعة. حاول لاحقًا.')], 429);
        try { $c = $tplIn(); throttle_hit('mailtest', (string)$me['id']); $h = crm_mail_wrap(nl2br(e(t("أهلًا أحمد،\nهذا مثال لشكل البريد الذي يصل إلى عملائك."))), url('crm_settings'), $c); sess_pause();
            send_mail($to, t('تجربة قالب البريد: %s', (string)(ws('name') ?? '')), $h, null, $wid); $jout(['ok' => true, 'msg' => t('أُرسلت التجربة إلى %s. إن لم تجدها فابحث في البريد غير المرغوب.', $to)]);
        } catch (CrmException $e) { $jout(['ok' => false, 'error' => $e->getMessage()], 400); }
        catch (Throwable $e) { error_log('mail test: ' . $e->getMessage()); $jout(['ok' => false, 'error' => t('تعذّر إرسال التجربة. راجع إعدادات البريد في صفحة التكاملات.')], 502); }
    }
    try {
        if ($a === 'seq_sync') {
            if (!crm_has_key()) throw new CrmException(t('اربط Apollo من التكاملات أولًا.'));
            if ((int)setting('crm_seqsync_at_' . $wid, '0') > time() - 60) throw new CrmException(t('جرت المزامنة قبل أقل من دقيقة. انتظر قليلًا ثم حاول.'));
            $r = crm_seq_sync(true); log_activity('crm.seq_sync', $r['events'] . '/' . $r['replies']);
            if ($r['error']) throw new CrmException($r['error']);
            flash('success', t('تمت المزامنة: %s حدثًا جديدًا، منها %s ردًا.', $r['events'], $r['replies'])); $back('apollo');
        }
        if ($a === 'jobtrack') {
            if (!crm_has_key()) throw new CrmException(t('اربط Apollo من التكاملات أولًا.'));
            $on = !empty($_POST['on']); $cap = is_numeric($_POST['cap'] ?? null) ? max(1, min(100, (int)$_POST['cap'])) : crm_jobtrack_cap();
            save_setting('crm_jobtrack_' . $wid, $on ? '1' : '0'); save_setting('crm_jobtrack_cap_' . $wid, (string)$cap);
            log_activity('crm.jobtrack', ($on ? 'on ' : 'off ') . $cap); flash('success', $on ? t('فُعّل التتبّع بحد أقصى %s فحصًا في اليوم.', $cap) : t('أُوقف التتبّع.')); $back('apollo');
        }
        if ($a === 'stages') {
            $lb = $arr('label'); $le = $arr('label_en'); $co = $arr('color'); $del = $arr('del'); $nl = $txt($_POST['new_label'] ?? '', 40); $ne = $txt($_POST['new_label_en'] ?? '', 40); $nc = isset($pal[$txt($_POST['new_color'] ?? '', 20)]) ? $txt($_POST['new_color'], 20) : 'teal';
            if (!$lb) throw new CrmException(t('لم تصل بيانات المراحل كاملة. أعد تحميل الصفحة ثم حاول.'));
            if ($nl === '' && $ne !== '') $nl = $ne;
            $lb = $new('label', $lb); $le = $new('label_en', $le); $co = $new('color', $co); $n = 0; $goneS = []; $sto = $arr('sto'); $b0 = [crm_stages('ar'), crm_stages('en'), crm_stage_probs()]; $pr = array_diff_key($new('prob', $arr('prob')), ['won' => 1, 'lost' => 1]);
            foreach ($pr as $k => $v) { if (!isset($b0[0][$k])) { unset($pr[$k]); continue; } $v = trim(strtr((string)$v, ['٠' => 0, '١' => 1, '٢' => 2, '٣' => 3, '٤' => 4, '٥' => 5, '٦' => 6, '٧' => 7, '٨' => 8, '٩' => 9, '%' => '', '٪' => ''])); if (!preg_match('/^\d{1,3}$/', $v) || (int)$v > 100) throw new CrmException(t('احتمال الإغلاق لمرحلة «%s» رقم بين 0 و100.', $b0[0][$k])); $pr[$k] = (int)$v; }
            setting_json_edit('crm_stages_' . $wid, function (array $c) use ($wid, $lb, $le, $co, $del, $sto, $ordIn, $nl, $ne, $nc, $pal, $txt, $low, &$n, &$goneS) {
                $c += ['labels' => [], 'colors' => [], 'custom' => [], 'en' => []];
                $dA = crm_stage_defaults('ar'); $dE = crm_stage_defaults('en'); $use = ['ar' => [], 'en' => []];
                $chk = function (string $lg, string $v) use (&$use, $low) { $k = $low($v); if ($v !== '' && isset($use[$lg][$k])) throw new CrmException(t('الاسم «%s» مكرر. اختر اسمًا مختلفًا لكل مرحلة.', $v)); $use[$lg][$k] = 1; };
                // الاسم يُحفظ فقط لو اختلف عن الافتراضي، والمفاتيح غير المعروفة تُهمل
                foreach ($dA as $k => $def) {
                    if (array_key_exists($k, $lb)) { $v = $txt($lb[$k], 40); if ($v === '' || $v === $def) unset($c['labels'][$k]); else $c['labels'][$k] = $v; }
                    if (array_key_exists($k, $le)) { $v = $txt($le[$k], 40); if ($v === '' || $v === $dE[$k]) unset($c['en'][$k]); else $c['en'][$k] = $v; }
                    if (isset($co[$k], $pal[$co[$k]])) $c['colors'][$k] = (string)$co[$k];
                    $chk('ar', $c['labels'][$k] ?? $def); $chk('en', $c['en'][$k] ?? $dE[$k]);
                }
                $cust = [];
                foreach ((array)$c['custom'] as $x) {
                    if (empty($x['key'])) continue; $k = (string)$x['key'];
                    if (!empty($del[$k])) {
                        $st = db()->prepare('SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND stage = ?'); $st->execute([$wid, $k]);
                        if (($cn = (int)$st->fetchColumn()) && !isset($sto[$k])) throw new CrmException(t('المرحلة «%s» فيها %s من العملاء. انقلهم إلى مرحلة أخرى أولًا.', $x['label'], $cn));
                        $goneS[] = $k; unset($c['colors'][$k], $c['labels'][$k], $c['en'][$k]); continue;
                    }
                    if (array_key_exists($k, $lb)) $x['label'] = $txt($lb[$k], 40) ?: $x['label'];
                    if (array_key_exists($k, $le)) $x['label_en'] = $txt($le[$k], 40);
                    if (isset($co[$k], $pal[$co[$k]])) $x['color'] = (string)$co[$k];
                    unset($c['colors'][$k], $c['labels'][$k], $c['en'][$k]); $chk('ar', (string)$x['label']); if (!empty($x['label_en'])) $chk('en', $x['label_en']); $cust[] = $x;
                }
                if ($nl !== '') {
                    if (count($cust) >= CRM_MAX_STAGES) throw new CrmException(t('الحد الأقصى %s مرحلة إضافية. احذف مرحلة قبل إضافة أخرى.', CRM_MAX_STAGES));
                    $chk('ar', $nl); if ($ne !== '') $chk('en', $ne); $cust[] = ['key' => 'c' . bin2hex(random_bytes(3)), 'label' => $nl, 'label_en' => $ne, 'color' => $nc];
                }
                $c['custom'] = $cust; $n = count($cust); if ($ordIn !== null) $c['order'] = $ordIn; return $c;
            });
            if ($pr) setting_json_edit('crm_probs_' . $wid, function (array $c) use ($pr, $goneS) { return array_diff_key($pr + $c, array_flip($goneS)); });
            $say = t('حُفظت المراحل.');
            if ($goneS) {
                // ينتقل العملاء إلى المرحلة التي اختارها المدير، ومن وصل إليها بين الفحص والحذف كذلك
                $now = crm_stages(); foreach ($goneS as $k) { $to = isset($now[$sto[$k] ?? '']) && !in_array($sto[$k], ['won', 'lost'], true) ? (string)$sto[$k] : 'new';
                    $st = db()->prepare('UPDATE crm_leads SET stage = ? WHERE workspace_id = ? AND stage = ?'); $st->execute([$to, $wid, $k]); if ($mv = $st->rowCount()) $say .= ' ' . t('ونُقل %s من عملاء المرحلة المحذوفة إلى «%s».', $mv, $now[$to]); }
                setting_json_edit('crm_pst_' . $wid, function (array $c) use ($goneS) { foreach ($c as &$x) if (isset($x['on'])) $x['on'] = array_diff_key((array)$x['on'], array_flip($goneS)); return $c; });
                $st0 = 0; foreach (array_keys(crm_pipelines()) as $p) $st0 += crm_pipe_settle_all((string)$p); if ($st0) $say .= ' ' . t('ومنهم %s ليست المرحلة المختارة في مسارهم، فبدؤوا من أول المسار.', $st0);
                $tn = 0; foreach ($goneS as $k) { $st = db()->prepare('SELECT COUNT(*) FROM crm_trash WHERE workspace_id = ? AND created_at >= ? AND data LIKE ?'); $st->execute([$wid, date('Y-m-d H:i:s', time() - 30 * 86400), '%"stage":"' . $k . '"%']); $tn += (int)$st->fetchColumn(); }
                if ($tn) $say .= ' ' . t('في المحذوفات %s من عملائها، وعند استرجاعهم يظهرون في «%s».', $tn, crm_stages()['new']);
            }
            $a1 = [crm_stages('ar'), crm_stages('en'), crm_stage_probs()]; $dn = $diff($b0[0], $a1[0]); $en1 = $diff(array_intersect_key($b0[1], $a1[1]), array_intersect_key($a1[1], $b0[1])); $po = []; foreach (array_intersect_key($a1[2], $b0[2]) as $k => $v) if ((int)$v !== (int)$b0[2][$k] && isset($a1[0][$k])) $po[] = $a1[0][$k] . ': ' . (int)$b0[2][$k] . '% → ' . (int)$v . '%';
            log_activity('crm.stages', implode('; ', array_filter([$dn, $en1 === $dn ? '' : $en1, implode('; ', $po), $ordIn !== null ? implode(' > ', $a1[0]) : ''])) ?: (string)$n); flash('success', $say); $back('stages');
        }
        if ($a === 'pipes') {
            $pl = $arr('pl'); $pe = $arr('pl_en'); $pd = $arr('pdel'); $newP = $txt($_POST['new_pipe'] ?? '', 40); $newE = $txt($_POST['new_pipe_en'] ?? '', 40); if ($newP === '') $newP = $newE;
            if (!$pl) throw new CrmException(t('لم تصل بيانات المسارات كاملة. أعد تحميل الصفحة ثم حاول.'));
            $pl = $new('pl', $pl); $pe = $new('pl_en', $pe); $gone = []; $goneL = []; $pto = $arr('pto'); $b0 = [crm_pipelines('ar'), crm_pipelines('en')];
            $left = setting_json_edit('crm_pipes_' . $wid, function (array $l) use ($pl, $pe, $pd, $newP, $newE, $txt, $low, $ordIn, &$gone, &$goneL) {
                $o = []; $use = []; $seen = false; $chk = function (string $v) use (&$use, $low) { $k = $low($v); if (isset($use[$k])) throw new CrmException(t('الاسم «%s» مكرر. اختر اسمًا مختلفًا لكل مسار.', $v)); $use[$k] = 1; };
                foreach ($l as $x) if (($x['key'] ?? '') === 'sales') $seen = true; if (!$seen) array_unshift($l, ['key' => 'sales', 'label' => '', 'label_en' => '']);
                foreach ($l as $x) { // القائمة المحفوظة هي الأصل: مسار لم يصل في الطلب يبقى كما هو
                    $k = (string)($x['key'] ?? ''); if ($k === '') continue;
                    if ($k !== 'sales' && !empty($pd[$k])) { $gone[] = $k; $goneL[$k] = (string)($x['label'] ?? ''); continue; }
                    if (array_key_exists($k, $pl)) { $v = $txt($pl[$k], 40); if ($v !== '') $x['label'] = $k === 'sales' && $v === 'المبيعات' ? '' : $v; }
                    if (array_key_exists($k, $pe)) $x['label_en'] = $txt($pe[$k], 40);
                    $chk((string)($x['label'] ?: 'المبيعات')); $o[] = ['key' => $k, 'label' => (string)$x['label'], 'label_en' => (string)($x['label_en'] ?? '')];
                }
                if ($newP !== '') { if (count($o) >= 8) throw new CrmException(t('الحد الأقصى 8 مسارات. احذف مسارًا قبل إضافة آخر.')); $chk($newP); $o[] = ['key' => 'p' . bin2hex(random_bytes(3)), 'label' => $newP, 'label_en' => $newE]; }
                if ($ordIn !== null) { $ps = array_flip($ordIn); $i = 0; foreach ($o as &$x) $x['_o'] = $x['key'] === 'sales' ? -1 : ($ps[$x['key']] ?? 99) * 100 + $i++; unset($x); usort($o, function ($p, $q) { return $p['_o'] <=> $q['_o']; }); foreach ($o as &$x) unset($x['_o']); unset($x); }
                return $o;
            });
            // المنقولون يُوسمون باسم مسارهم القديم، فيمكن تمييزهم أو إعادتهم
            $mv = 0; $keys = array_column($left, 'key'); $say = $sayN = []; $names = crm_pipelines();
            foreach ($gone as $k) { $to = in_array($pto[$k] ?? '', $keys, true) ? (string)$pto[$k] : 'sales'; $tag = trim(mb_substr((string)preg_replace('/\s*[,،]\s*/u', ' ', $goneL[$k]), 0, 30));
                $st = db()->prepare("UPDATE crm_leads SET pipeline = ?, tags = IF(? = '' OR FIND_IN_SET(?, REPLACE(COALESCE(tags, ''), ', ', ',')) > 0 OR CHAR_LENGTH(COALESCE(tags, '')) + CHAR_LENGTH(?) > 250, tags, CONCAT_WS(', ', NULLIF(tags, ''), ?)) WHERE workspace_id = ? AND pipeline = ?"); $st->execute([$to, $tag, $tag, $tag, $tag, $wid, $k]);
                if ($c1 = $st->rowCount()) { $mv += $c1; $say[] = t('نُقل %s من العملاء إلى مسار «%s» بوسم «%s».', $c1, (string)($names[$to] ?? $to), $tag); $sayN[] = note('نُقل %s من العملاء إلى مسار «%s» بوسم «%s».', $c1, note_by(function () use ($to) { return (string)(crm_pipelines(lang())[$to] ?? $to); }), $tag); if ($c2 = crm_pipe_settle_all($to)) { $say[] = t('ومنهم %s ليست مرحلتهم في المسار الجديد، فبدؤوا من أوله.', $c2); $sayN[] = note('ومنهم %s ليست مرحلتهم في المسار الجديد، فبدؤوا من أوله.', $c2); } } }
            if ($gone) setting_json_edit('crm_pst_' . $wid, function (array $c) use ($gone) { return array_diff_key($c, array_flip($gone)); });
            $a1 = [crm_pipelines('ar'), crm_pipelines('en')]; $dn = $diff($b0[0], $a1[0]); $en1 = $diff(array_intersect_key($b0[1], $a1[1]), array_intersect_key($a1[1], $b0[1])); log_activity('crm.pipes', note_fit(note_list(array_values(array_filter([$dn, $en1 === $dn ? '' : $en1, $sayN ? note_list($sayN, '; ') : '', $ordIn !== null ? implode(' > ', $a1[0]) : ''])), '; '), 2000)); flash('success', t('حُفظت المسارات.') . ($say ? ' ' . implode(' ', $say) : '')); $back('pipes');
        }
        if ($a === 'pstages') { // مراحل كل مسار: ما يظهر منها، وأسماء بدايته ونهايته، ومرحلة خاصة به
            $pipes = crm_pipelines(); $b0 = [crm_stages('ar'), crm_stages('en')]; $on = $arr('on'); $wOn = (array)($was['on'] ?? []); $to = $arr('hto'); $nm = ['ar' => $new('nm', $arr('nm')), 'en' => $new('nme', $arr('nme'))]; $add = $arr('add'); $adE = $arr('add_en');
            if (!$wOn) throw new CrmException(t('لم تصل بيانات المسارات كاملة. أعد تحميل الصفحة ثم حاول.'));
            $sp = function ($i) use ($pipes): array { $x = explode('~', (string)$i, 2); return count($x) === 2 && isset($pipes[$x[0]]) ? $x : ['', '']; };
            $chg = []; foreach ($wOn as $i => $w0) { [$p, $k] = $sp($i); if ($p !== '' && isset($b0[0][$k]) && !in_array($k, CRM_FIX_STAGES, true) && !empty($on[$i]) !== !empty($w0)) $chg[$p][$k] = empty($on[$i]) ? 0 : 1; }
            $mk = []; $use = ['ar' => array_map($low, $b0[0]), 'en' => array_map($low, $b0[1])];
            foreach ($pipes as $p => $_) { $n = $txt($add[$p] ?? '', 40); $e = $txt($adE[$p] ?? '', 40); if ($n === '') $n = $e; if ($n === '') continue;
                foreach (['ar' => $n, 'en' => $e] as $lg => $v) { if ($v === '') continue; if (in_array($low($v), $use[$lg], true)) throw new CrmException(t('الاسم «%s» مستعمل لمرحلة موجودة. فعّلها في هذا المسار أو اختر اسمًا آخر.', $v)); $use[$lg][] = $low($v); }
                $mk[] = ['key' => 'c' . bin2hex(random_bytes(3)), 'label' => $n, 'label_en' => $e, 'color' => 'teal', 'pipe' => (string)$p]; }
            if ($mk && count((array)crm_stage_cfg()['custom']) + count($mk) > CRM_MAX_STAGES) throw new CrmException(t('الحد الأقصى %s مرحلة إضافية. احذف مرحلة قبل إضافة أخرى.', CRM_MAX_STAGES));
            $f0 = []; foreach ($pipes as $p => $_) $f0[$p] = crm_stages_in((string)$p); $cust = array_column((array)crm_stage_cfg()['custom'], null, 'key');
            setting_json_edit('crm_pst_' . $wid, function (array $c) use ($chg, $nm, $sp, $txt, $low, $pipes, $cust) {
                foreach ($chg as $p => $l) foreach ($l as $k => $v) { $o = (string)($cust[$k]['pipe'] ?? ''); if ($v === (int)($o === '' || $o === (string)$p)) unset($c[$p]['on'][$k]); else $c[$p]['on'][$k] = $v; }
                $hit = []; foreach ($nm as $lg => $l) foreach ($l as $i => $v) { [$p, $k] = $sp($i); if ($p === '' || !in_array($k, CRM_FIX_STAGES, true)) continue; $hit[$p] = 1; $v = $txt($v, 40); if ($v === '' || $v === crm_stages($lg)[$k]) unset($c[$p]['n'][$k][$lg]); else $c[$p]['n'][$k][$lg] = $v; }
                foreach (array_keys($hit + $chg) as $p) foreach (['ar', 'en'] as $lg) { $u = []; foreach (crm_stages_in((string)$p, $lg, $c) as $v) { if (isset($u[$low($v)])) throw new CrmException(t('الاسم «%1$s» مكرر في مسار «%2$s». اختر اسمًا مختلفًا لكل مرحلة.', $v, $pipes[$p])); $u[$low($v)] = 1; } }
                foreach ($c as $p => &$x) { if (isset($x['n'])) $x['n'] = array_filter((array)$x['n']); $x = array_filter((array)$x); } unset($x); return array_filter($c);
            });
            if ($mk) setting_json_edit('crm_stages_' . $wid, function (array $c) use ($mk) { $c['custom'] = array_merge((array)($c['custom'] ?? []), $mk); if (count($c['custom']) > CRM_MAX_STAGES) throw new CrmException(t('الحد الأقصى %s مرحلة إضافية. احذف مرحلة قبل إضافة أخرى.', CRM_MAX_STAGES)); return $c; });
            // عملاء مرحلة أُخفيت من مسارهم ينتقلون إلى المرحلة التي اختارها المدير
            $say = t('حُفظت مراحل المسارات.'); $lg0 = [];
            foreach ($chg as $p => $l) { $now = crm_stages_in((string)$p); foreach ($l as $k => $v) { if ($v) continue; $d = (string)($to[$p . '~' . $k] ?? ''); if (!isset($now[$d]) || $d === 'won' || $d === 'lost') $d = 'new';
                $st = db()->prepare('UPDATE crm_leads SET stage = ? WHERE workspace_id = ? AND pipeline = ? AND stage = ?'); $st->execute([$d, $wid, (string)$p, $k]); if ($mv = $st->rowCount()) $say .= ' ' . t('ونُقل %1$s من عملاء «%2$s» في مسار «%3$s» إلى «%4$s».', $mv, $b0[0][$k] === $b0[1][$k] || lang() !== 'en' ? $b0[0][$k] : $b0[1][$k], $pipes[$p], $now[$d]); } }
            foreach ($pipes as $p => $v) if (($x = crm_stages_in((string)$p)) !== $f0[$p]) $lg0[] = $v . ': ' . $diff($f0[$p], $x);
            log_activity('crm.pstages', implode(' | ', $lg0) ?: '-'); flash('success', $say); $back('pstages');
        }
        if ($a === 'lost') {
            $ar = $arr('ar'); $en = $arr('en'); $on = $arr('on'); $del = $arr('del'); $na = $txt($_POST['new_ar'] ?? '', 40); $ne = $txt($_POST['new_en'] ?? '', 40); if ($na === '') $na = $ne;
            if (!$ar) throw new CrmException(t('لم تصل البيانات كاملة. أعد تحميل الصفحة ثم حاول.'));
            $sent = $ar; $ar = $new('ar', $ar); $en = $new('en', $en); $b0 = crm_lost_reasons(true); $b1 = crm_lost_reasons();
            setting_json_edit('crm_lost_' . $wid, function (array $c) use ($wid, $ar, $en, $on, $del, $na, $ne, $txt, $low, $sent, $was, $ordIn) {
                $hide = function (string $k) use ($c, $sent, $on, $was) { $cur = in_array($k, (array)($c['off'] ?? []), true); if (!array_key_exists($k, $sent)) return $cur; $now = !empty($on[$k]); return isset($was['on'][$k]) && !empty($was['on'][$k]) === $now ? $cur : !$now; };
                $o = ['labels' => [], 'custom' => [], 'off' => [], 'order' => $ordIn ?? (array)($c['order'] ?? [])]; $use = [];
                $chk = function (string $v) use (&$use, $low) { $k = $low($v); if ($v !== '' && isset($use[$k])) throw new CrmException(t('السبب «%s» مكرر.', $v)); $use[$k] = 1; };
                foreach (crm_lost_defaults() as $k => $v) {
                    $x = (array)($c['labels'][$k] ?? []); $x = ['ar' => array_key_exists($k, $ar) ? $txt($ar[$k], 40) : (string)($x['ar'] ?? ''), 'en' => array_key_exists($k, $en) ? $txt($en[$k], 40) : (string)($x['en'] ?? '')];
                    if (lang() !== 'en' && ($x['ar'] ?? '') === $v) $x['ar'] = ''; if (array_filter($x)) $o['labels'][$k] = $x;
                    if ($k !== 'other' && $hide($k)) $o['off'][] = $k; $chk((string)(($x['ar'] ?? '') ?: $v));
                }
                foreach ((array)($c['custom'] ?? []) as $x) { $k = (string)($x['key'] ?? ''); if ($k === '') continue;
                    if (!empty($del[$k])) { $st = db()->prepare('SELECT COUNT(*) FROM crm_leads WHERE workspace_id = ? AND lost_reason = ?'); $st->execute([$wid, $k]); if ($n = (int)$st->fetchColumn()) throw new CrmException(t('السبب «%s» مسجّل على %s من العملاء. أخفِه بدلًا من حذفه.', $x['ar'], $n)); continue; }
                    if (array_key_exists($k, $ar)) $x['ar'] = $txt($ar[$k], 40) ?: $x['ar']; if (array_key_exists($k, $en)) $x['en'] = $txt($en[$k], 40); if ($hide($k)) $o['off'][] = $k; $chk((string)$x['ar']); $o['custom'][] = $x; }
                if ($na !== '') { if (count($o['custom']) >= 10) throw new CrmException(t('الحد الأقصى 10 أسباب إضافية.')); $chk($na); $o['custom'][] = ['key' => 'r' . bin2hex(random_bytes(3)), 'ar' => $na, 'en' => $ne]; }
                return $o;
            });
            $a1 = crm_lost_reasons(true); $h = array_diff_key(array_diff_key($a1, crm_lost_reasons()), array_diff_key($b0, $b1)); $u = array_intersect_key(array_diff_key($b0, $b1), crm_lost_reasons());
            $nmL = function (array $x) { return note_by(function () use ($x) { return implode(', ', array_intersect_key(crm_lost_reasons(true), $x)); }); };
            log_activity('crm.lost', note_fit(note_list(array_values(array_filter([$diff($b0, $a1), $h ? note('أُخفي: %s', $nmL($h)) : '', $u ? note('أُظهر: %s', $nmL($u)) : '', $ordIn !== null ? implode(' > ', $a1) : ''])), '; '), 2000)); flash('success', t('حُفظت أسباب الخسارة.')); $back('lost');
        }
        if ($a === 'mailtpl') {
            $in = $tplIn();
            $fn = ['on' => t('استخدام القالب'), 'color' => t('اللون'), 'logo' => t('رابط الشعار'), 'sig' => t('التوقيع'), 'footer' => t('سطر التذييل (العنوان أو الرقم الضريبي)')];
            $b0 = crm_mail_tpl(); setting_json_edit('crm_mail_tpl_' . $wid, function (array $c) use ($in, $was, $nl2, $fn) {
                $c += ['on' => 0, 'color' => '#078248', 'logo' => '', 'sig' => '', 'footer' => '']; $o = $c; $clash = []; $s = function ($v) use ($nl2) { return $nl2($v); };
                foreach ($in as $k => $v) {
                    if (isset($was[$k]) && is_scalar($was[$k])) {
                        if ($s($was[$k]) === $s($v)) continue; // لم يغيّره المستخدم
                        if ($s($c[$k]) !== $s($was[$k]) && $s($c[$k]) !== $s($v)) $clash[] = $fn[$k] . ($k === 'on' ? '' : ': «' . (mb_substr($s($c[$k]), 0, 80) ?: t('فارغ')) . '»');
                    }
                    $o[$k] = $v;
                }
                if ($clash) throw new CrmException(t('لم يُحفظ القالب، فقد عدّله زميل بعد أن فتحت الصفحة. الموجود الآن: %s. ما كتبته باقٍ في خاناته، واحفظ مرة أخرى إن أردت استبداله.', implode(lang() === 'ar' ? '، ' : ', ', $clash)));
                return $o;
            });
            $a1 = crm_mail_tpl(); $dd = []; foreach ($fn as $k => $x) if ((string)$b0[$k] !== (string)$a1[$k]) { if ($dd) $dd[] = '; '; $dd[] = note(['on' => 'استخدام القالب', 'color' => 'اللون', 'logo' => 'رابط الشعار', 'sig' => 'التوقيع', 'footer' => 'سطر التذييل (العنوان أو الرقم الضريبي)'][$k]); $dd[] = ($k === 'on' ? ': ' . ($a1['on'] ? 'on' : 'off') : ': «' . mb_substr($nl2($b0[$k]), 0, 120) . '» → «' . mb_substr($nl2($a1[$k]), 0, 120) . '»'); } log_activity('crm.mail_tpl', $dd ? note_fit(note_list($dd, ''), 2000) : ''); flash('success', t('حُفظ قالب البريد.')); $back('mail');
        }
        throw new CrmException(t('طلب غير صحيح.'));
    } catch (CrmException $e) { $keep(); flash('error', $e->getMessage()); }
    catch (Throwable $e) { error_log('crm_settings: ' . $e->getMessage()); $keep(); flash('error', t('تعذّر الحفظ الآن. حاول مرة أخرى.')); }
    $back(['seq_sync' => 'apollo', 'jobtrack' => 'apollo', 'pipes' => 'pipes', 'pstages' => 'pstages', 'mailtpl' => 'mail', 'lost' => 'lost'][$a] ?? 'stages');
}

$trLi = function (array $x): string { $m = $x['kind'] === 'merge'; $d = max(1, 30 - (int)floor((time() - strtotime((string)$x['created_at'])) / 86400)); $n = (string)$x['name'] ?: t('بدون اسم');
    return '<li><label class="cs-tck"><input type="checkbox" value="' . (int)$x['id'] . '" aria-label="' . e(t('تحديد %s', $n)) . '"></label><span class="min-w-0"><b dir="auto">' . e($n) . '</b><small>' . e(($m ? t('مدموج') : t('محذوف')) . ' · ' . act_ago((string)$x['created_at']) . ($x['who'] ? ' · ' . $x['who'] : '')) . ' · <span class="' . ($d <= 3 ? 'text-red-600' : '') . '">' . e(t('يُحذف نهائيًا بعد: %s يوم', $d)) . '</span></small></span><button type="button" class="btn-ghost !py-1.5 !text-xs" data-back="' . (int)$x['id'] . '">' . e($m ? t('التراجع عن الدمج') : t('استرجاع')) . '</button></li>'; };
if (($_GET['ajax'] ?? '') === 'trash') {
    header('Content-Type: application/json; charset=utf-8'); if (!$mgr) { http_response_code(403); echo json_encode(['ok' => false, 'error' => t('ليس لديك صلاحية.')], JSON_UNESCAPED_UNICODE); exit; } sess_pause();
    $q = is_string($_GET['q'] ?? '') ? mb_substr(trim((string)($_GET['q'] ?? '')), 0, 100) : ''; $r = crm_trash_list($q, (int)($_GET['off'] ?? 0)); echo json_encode(['ok' => true, 'html' => implode('', array_map($trLi, $r['rows'])), 'n' => $r['n']], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
$cnt = $pcnt = $pscnt = [];
if ($mgr) {
    $st = db()->prepare('SELECT stage, COUNT(*) n FROM crm_leads WHERE workspace_id = ? GROUP BY stage'); $st->execute([$wid]); $cnt = array_column($st->fetchAll(), 'n', 'stage');
    $st = db()->prepare('SELECT pipeline, stage, COUNT(*) n FROM crm_leads WHERE workspace_id = ? GROUP BY pipeline, stage'); $st->execute([$wid]); foreach ($st->fetchAll() as $x) $pscnt[$x['pipeline'] . '~' . $x['stage']] = (int)$x['n'];
    $st = db()->prepare('SELECT pipeline, COUNT(*) n FROM crm_leads WHERE workspace_id = ? GROUP BY pipeline'); $st->execute([$wid]); $pcnt = array_column($st->fetchAll(), 'n', 'pipeline');
}
$old = $mgr && is_array($_SESSION['cs_old'] ?? null) ? $_SESSION['cs_old'] : null; unset($_SESSION['cs_old']);
$sc = crm_stage_cfg(); $stages = crm_stages(); $pal = crm_stage_palette(); $colors = crm_stage_colors(); $custKeys = array_column((array)$sc['custom'], 'key');

render(t('إعدادات العملاء'), 'crm_settings', function () use ($wid, $mgr, $stages, $pal, $colors, $cnt, $pcnt, $pscnt, $custKeys, $old, $trLi) {
    $noEn = '<span class="cs-noen">' . e(t('بلا اسم إنجليزي')) . '</span>'; $probs = $mgr ? crm_stage_probs() : [];
    $wasF = function (array $v) { return '<input type="hidden" name="was" value="' . e(json_encode($v, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT)) . '">'; };
    if (!is_embed()): ?>
  <header class="ui-head"><div><p><?= e(t('مراحل البيع ومساراته، ونتائج سلاسل Apollo، وشكل البريد المرسل إلى عملائك.')) ?></p></div></header>
    <?php endif;
    if (!$mgr): ?>
  <div class="ds-state"><span class="ds-state-ico"><?= ui_icon('users', 'w-6 h-6') ?></span><b class="ds-state-title"><?= e(t('هذه الإعدادات لمدير العملاء')) ?></b><p class="ds-state-text"><?= e(t('اطلب من مالك الشركة أو مدير العملاء تعديلها أو منحك الصلاحية.')) ?></p><div class="ds-state-actions"><a class="btn-primary" href="<?= e(url('prospects')) ?>"><?= e(t('فتح العملاء')) ?></a></div></div>
    <?php return; endif;
    $sec = 'card p-5 scroll-mt-24'; $apollo = crm_has_key();
    $cn = ['sky' => t('سماوي'), 'violet' => t('بنفسجي'), 'amber' => t('كهرماني'), 'orange' => t('برتقالي'), 'lime' => t('أخضر فاتح'), 'ink' => t('رمادي'), 'rose' => t('وردي'), 'teal' => t('أخضر مزرق'), 'fuchsia' => t('فوشيا'), 'cyan' => t('أزرق فاتح'), 'emerald' => t('زمردي'), 'indigo' => t('نيلي')];
    $palSel = function (string $name, string $cur, string $of) use ($pal, $cn) { $h = '<select name="' . e($name) . '" aria-label="' . e(t('لون %s', $of)) . '" class="input !mt-0 !py-1 !w-28 text-xs">'; foreach ($pal as $k => $cls) $h .= '<option value="' . e($k) . '"' . ($k === $cur ? ' selected' : '') . '>' . e($cn[$k] ?? $k) . '</option>'; return $h . '</select>'; };
    $curColor = function (string $k) use ($colors, $pal) { $n = array_search($colors[$k] ?? '', $pal, true); return $n === false ? 'teal' : $n; };
    $h2 = function (string $ic, string $t) { return '<h2 class="font-semibold text-ink-900 mb-1 flex items-center gap-1.5">' . ui_icon($ic, 'w-4 h-4 shrink-0') . e($t) . '</h2>'; };
    ?>
  <nav class="ui-tabs" id="cs-nav" aria-label="<?= e(t('أقسام الإعدادات')) ?>"><?php foreach (['stages' => t('المراحل'), 'pipes' => t('مسارات المبيعات'), 'pstages' => t('مراحل كل مسار'), 'lost' => t('أسباب الخسارة'), 'mail' => t('قالب البريد'), 'trash' => t('المحذوفات')] + ($apollo ? ['apollo' => 'Apollo'] : []) as $k => $v): ?><a href="#<?= $k ?>"><?= e($v) ?></a><?php endforeach; ?></nav>
  <div class="grid xl:grid-cols-2 gap-4" id="cs-grid">
    <section id="stages" class="<?= $sec ?> xl:col-span-2"><?= $h2('sliders', t('المراحل')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('غيّر الأسماء والألوان، وأضف حتى %1$s مرحلة تظهر قبل «%2$s». المراحل الأساسية تعتمد عليها التقارير فلا تُحذف. ومن «مراحل كل مسار» تختار ما يظهر في كل مسار.', CRM_MAX_STAGES, $stages['won'])) ?></p>
      <?php $all = max(1, array_sum(array_map('intval', array_intersect_key($cnt, $stages)))); ?><div class="st-flow"><?php $i = 0; foreach ($stages as $k => $v): $n = (int)($cnt[$k] ?? 0); ?><div class="st-step"><span class="st-dot <?= e($colors[$k]) ?>"><?= ++$i ?></span><b dir="auto"><?= e($v) ?></b><em><?= number_format($n) ?></em><i style="--w:<?= (int)round(100 * $n / $all) ?>%"></i></div><?php endforeach; ?></div>
      <form method="post" class="space-y-1.5 st-form" data-no-ajax data-confirm="<?= e(t('ستُحذف المراحل المحددة، وينتقل عملاؤها إلى المرحلة المختارة. هل تريد المتابعة؟')) ?>" data-confirm-danger data-confirm-if="[name^=del]:checked"><?= csrf_field() ?><input type="hidden" name="action" value="stages">
        <?php $ownP = []; foreach ((array)crm_stage_cfg()['custom'] as $x) if (!empty($x['pipe']) && isset(crm_pipelines()[$x['pipe']])) $ownP[(string)$x['key']] = crm_pipelines()[$x['pipe']];
        $stAr = crm_stages('ar'); $stEn = crm_stages('en'); foreach ((array)crm_stage_cfg()['custom'] as $x) if (isset($stEn[$x['key'] ?? ''])) $stEn[$x['key']] = trim((string)($x['label_en'] ?? '')); // بلا اسم إنجليزي: الخانة فارغة، لا الاسم العربي
        $stDefEn = crm_stage_defaults('en'); $w = ['label' => [], 'label_en' => [], 'color' => [], 'prob' => [], 'ord' => implode(',', array_keys($stages))]; foreach ($stages as $k => $v) { $w['label'][$k] = $stAr[$k] ?? $v; $w['label_en'][$k] = $stEn[$k] ?? ''; $w['color'][$k] = $curColor($k); if ($k !== 'won' && $k !== 'lost') $w['prob'][$k] = (string)(int)$probs[$k]; } echo $wasF($w); ?><input type="hidden" name="ord" value="<?= e($w['ord']) ?>">
        <div class="st-langh flex items-center gap-2 text-[11px] text-ink-500 font-medium"><span class="w-24 shrink-0"></span><span class="flex-1"><?= e(t('الاسم بالعربية')) ?></span><span class="flex-1" dir="ltr" style="text-align:start"><?= e(t('الاسم بالإنجليزية')) ?></span><span></span><span title="<?= e(t('يظهر أثره في توقع الإيراد في تقارير المبيعات')) ?>"><?= e(t('احتمال الإغلاق')) ?></span></div>
        <?php foreach ($stages as $k => $v): $isC = in_array($k, $custKeys, true); $n = (int)($cnt[$k] ?? 0); ?>
          <div class="st-row flex items-center gap-2 text-sm" data-k="<?= e($k) ?>"<?= in_array($k, ['new', 'won', 'lost'], true) ? ' data-fix' : '' ?>><span class="st-pill w-24 shrink-0 text-center text-[11px] px-2 py-0.5 rounded-full <?= e($colors[$k]) ?>"><?= e($v) ?></span>
            <label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالعربية')) ?></span><input name="label[<?= e($k) ?>]" value="<?= e($stAr[$k] ?? $v) ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" lang="ar" aria-label="<?= e(t('الاسم العربي لمرحلة %s', $v)) ?>"></label><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالإنجليزية')) ?></span><input name="label_en[<?= e($k) ?>]" value="<?= e($stEn[$k] ?? '') ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" lang="en" aria-label="<?= e(t('الاسم الإنجليزي لمرحلة %s', $v)) ?>" placeholder="<?= e($stDefEn[$k] ?? 'English name') ?>"><?= isset($ownP[$k]) ? '<span class="cs-noen cs-own">' . e(t('خاصة بمسار «%s»', $ownP[$k])) . '</span>' : '' ?><?= $isC && ($stEn[$k] ?? '') === '' ? $noEn : '' ?></label><?= $palSel('color[' . $k . ']', $curColor($k), $v) ?>
            <?php if ($k !== 'won' && $k !== 'lost'): ?><label class="st-prob"><span class="sl-ll"><?= e(t('احتمال الإغلاق')) ?></span><input name="prob[<?= e($k) ?>]" value="<?= (int)$probs[$k] ?>" inputmode="numeric" maxlength="4" dir="ltr" class="input !mt-0 !py-1 text-sm" aria-label="<?= e(t('احتمال الإغلاق لمرحلة %s بالمئة', $v)) ?>"><i aria-hidden="true">%</i></label><?php else: ?><span class="st-prob is-fix" dir="ltr"><?= $k === 'won' ? '100%' : '0%' ?></span><?php endif; ?>
            <span class="st-cnt w-10 text-[11px] text-ink-500 text-center" title="<?= e(t('عدد العملاء')) ?>"><b><?= number_format($n) ?></b></span>
            <?php if ($isC): ?><select name="sto[<?= e($k) ?>]" class="st-to input !mt-0 !py-1 text-xs" hidden aria-label="<?= e(t('أين ينتقل عملاء %s؟', $v)) ?>"><?php foreach ($stages as $k2 => $v2) if ($k2 !== $k && $k2 !== 'won' && $k2 !== 'lost'): ?><option value="<?= e($k2) ?>"><?= e(t('إلى: %s', $v2)) ?></option><?php endif; ?></select><label class="text-[11px] text-red-600 flex items-center gap-1" title="<?= e(t('ينتقل عملاؤها إلى مرحلة تختارها')) ?>"><input type="checkbox" name="del[<?= e($k) ?>]" value="1" data-n="<?= $n ?>" data-pn="<?= e($v) ?>" aria-label="<?= e(t('حذف مرحلة %s', $v)) ?>"><?= e(t('حذف')) ?></label><?php else: ?><span class="w-6"></span><?php endif; ?></div>
        <?php endforeach; ?>
        <?php if (count($custKeys) < CRM_MAX_STAGES): ?><div class="flex items-center gap-2 pt-2 border-t border-ink-100"><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالعربية')) ?></span><input name="new_label" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" aria-label="<?= e(t('اسم مرحلة جديدة بالعربية')) ?>" placeholder="<?= e(t('مرحلة جديدة، مثل: تفاوض')) ?>"></label><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالإنجليزية')) ?></span><input name="new_label_en" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" aria-label="<?= e(t('اسم مرحلة جديدة بالإنجليزية')) ?>" placeholder="Negotiation"></label><?= $palSel('new_color', 'teal', t('المرحلة الجديدة')) ?></div><?php endif; ?>
        <button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ المراحل')) ?></button></form>
      <p class="text-[11px] text-ink-500 mt-2"><?= e(t('احتمال الإغلاق يُستعمل في حساب توقع الإيراد في تقارير المبيعات.')) ?> <a class="link" href="<?= e(url('crm_reports')) ?>"><?= e(t('فتح تقارير المبيعات')) ?></a></p></section>

    <section id="pipes" class="<?= $sec ?> xl:col-span-2"><?= $h2('route', t('مسارات المبيعات')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('افصل المبيعات عن التوظيف أو الشراكات. لكل مسار قائمته ولوحته في صفحة العملاء، ويمكنك نقل العميل من ملفه.')) ?></p>
      <form method="post" class="space-y-1.5 st-form" data-no-ajax data-confirm="<?= e(t('ستُحذف المسارات المحددة، وينتقل عملاؤها إلى مسار المبيعات. هل تريد المتابعة؟')) ?>" data-confirm-danger data-confirm-if="[name^=pdel]:checked"><?= csrf_field() ?><input type="hidden" name="action" value="pipes">
        <?php $plAr = crm_pipelines('ar'); $plRaw = []; foreach ((json_decode((string)setting('crm_pipes_' . $wid, ''), true) ?: []) as $x) if (!empty($x['key'])) $plRaw[$x['key']] = (string)($x['label_en'] ?? ''); $w = ['pl' => $plAr, 'pl_en' => [], 'ord' => implode(',', array_keys($plAr))]; foreach ($plAr as $k => $v) $w['pl_en'][$k] = $plRaw[$k] ?? ''; echo $wasF($w); ?><input type="hidden" name="ord" value="<?= e($w['ord']) ?>">
        <div class="st-langh flex items-center gap-2 text-[11px] text-ink-500 font-medium"><span class="flex-1"><?= e(t('الاسم بالعربية')) ?></span><span class="flex-1" dir="ltr" style="text-align:start"><?= e(t('الاسم بالإنجليزية')) ?></span><span class="w-[110px]"></span></div>
        <?php foreach ($plAr as $k => $v): ?><div class="pl-row flex items-center gap-2 text-sm" data-k="<?= e($k) ?>"<?= $k === 'sales' ? ' data-fix' : '' ?>><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالعربية')) ?></span><input name="pl[<?= e($k) ?>]" value="<?= e($v) ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" aria-label="<?= e(t('الاسم العربي لمسار %s', $v)) ?>"></label><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالإنجليزية')) ?></span><input name="pl_en[<?= e($k) ?>]" value="<?= e($plRaw[$k] ?? '') ?>" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" aria-label="<?= e(t('الاسم الإنجليزي لمسار %s', $v)) ?>" placeholder="<?= e($k === 'sales' ? 'Sales' : 'English name') ?>"><?= $k !== 'sales' && trim($plRaw[$k] ?? '') === '' ? $noEn : '' ?></label><span class="text-[11px] text-ink-500 w-16 text-center" title="<?= e(t('عدد العملاء')) ?>"><?= number_format((int)($pcnt[$k] ?? 0)) ?></span>
          <?php if ($k !== 'sales'): ?><select name="pto[<?= e($k) ?>]" class="input !mt-0 !py-1 !w-36 text-xs" hidden aria-label="<?= e(t('أين ينتقل عملاء %s؟', $v)) ?>"><?php foreach (crm_pipelines() as $k2 => $v2) if ($k2 !== $k): ?><option value="<?= e($k2) ?>"><?= e(t('إلى: %s', $v2)) ?></option><?php endif; ?></select><label class="text-[11px] text-red-600 flex items-center gap-1" title="<?= e(t('ينتقل عملاؤه إلى مسار تختاره')) ?>"><input type="checkbox" name="pdel[<?= e($k) ?>]" value="1" data-n="<?= (int)($pcnt[$k] ?? 0) ?>" data-pn="<?= e(crm_pipelines()[$k] ?? $v) ?>" aria-label="<?= e(t('حذف مسار %s', $v)) ?>"><?= e(t('حذف')) ?></label><?php else: ?><span class="w-6"></span><?php endif; ?></div><?php endforeach; ?>
        <?php if (count($plAr) < 8): ?><div class="sl-newp flex items-center gap-2"><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالعربية')) ?></span><input name="new_pipe" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="rtl" aria-label="<?= e(t('اسم مسار جديد بالعربية')) ?>" placeholder="<?= e(t('مسار جديد، مثل: توظيف')) ?>"></label><label class="sl-l"><span class="sl-ll"><?= e(t('الاسم بالإنجليزية')) ?></span><input name="new_pipe_en" maxlength="40" class="input !mt-0 !py-1 text-sm flex-1" dir="ltr" aria-label="<?= e(t('اسم مسار جديد بالإنجليزية')) ?>" placeholder="Hiring"></label></div><?php endif; ?>
        <button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ المسارات')) ?></button></form></section>

    <section id="pstages" class="<?= $sec ?> xl:col-span-2"><?= $h2('sliders', t('مراحل كل مسار')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('اختر المراحل التي تظهر في كل مسار، وسمّ بدايته ونهايته بما يناسبه، مثل «تم التعيين» بدل «%s» في مسار التوظيف. ترتيب المراحل من قسم المراحل أعلاه.', $stages['won'])) ?></p>
      <form method="post" class="ps-form" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="pstages">
        <?php $pipes = crm_pipelines(); $pst = crm_pst(); $w = ['on' => [], 'nm' => [], 'nme' => []]; $S3 = ['ar' => crm_stages('ar'), 'en' => crm_stages('en')];
        foreach ($pipes as $p => $_) { $in = crm_stages_in((string)$p); foreach ($stages as $k => $__) if (in_array($k, CRM_FIX_STAGES, true)) { $w['nm']["$p~$k"] = (string)($pst[$p]['n'][$k]['ar'] ?? ''); $w['nme']["$p~$k"] = (string)($pst[$p]['n'][$k]['en'] ?? ''); } else $w['on']["$p~$k"] = isset($in[$k]) ? 1 : 0; } echo $wasF($w);
        foreach ($pipes as $p => $pn): $in = crm_stages_in((string)$p); ?><details class="ps-p" data-p="<?= e($p) ?>"<?= count($pipes) === 1 ? ' open' : '' ?>><summary><b dir="auto"><?= e($pn) ?></b><span class="ps-flow"><?php foreach ($in as $k => $v): ?><i class="<?= e($colors[$k] ?? '') ?>" dir="auto"><?= e($v) ?></i><?php endforeach; ?></span></summary>
          <fieldset><legend><?= e(t('المراحل الظاهرة')) ?></legend><div class="ps-on"><?php foreach ($stages as $k => $v): if (in_array($k, CRM_FIX_STAGES, true)) continue; $n = (int)($pscnt["$p~$k"] ?? 0); ?><div class="ps-s"><label><input type="checkbox" name="on[<?= e("$p~$k") ?>]" value="1" data-n="<?= $n ?>" data-pn="<?= e($v) ?>"<?= isset($in[$k]) ? ' checked' : '' ?>><span dir="auto"><?= e($v) ?></span><?php if ($n): ?><em><?= number_format($n) ?></em><?php endif; ?></label>
            <?php if ($n): ?><select name="hto[<?= e("$p~$k") ?>]" class="input !mt-0 text-xs" hidden aria-label="<?= e(t('أين ينتقل عملاء %s؟', $v)) ?>"><?php foreach ($stages as $k2 => $v2) if ($k2 !== $k && $k2 !== 'won' && $k2 !== 'lost'): ?><option value="<?= e($k2) ?>"><?= e(t('إلى: %s', $in[$k2] ?? $v2)) ?></option><?php endif; ?></select><?php endif; ?></div><?php endforeach; ?></div></fieldset>
          <fieldset><legend><?= e(t('أسماء البداية والنهاية في هذا المسار')) ?></legend><div class="ps-nm"><?php foreach (CRM_FIX_STAGES as $k): ?><div><span><?= e($stages[$k]) ?></span><input name="nm[<?= e("$p~$k") ?>]" value="<?= e($w['nm']["$p~$k"]) ?>" maxlength="40" class="input !mt-0 text-sm" dir="rtl" lang="ar" placeholder="<?= e($S3['ar'][$k]) ?>" aria-label="<?= e(t('الاسم العربي لمرحلة %s', $stages[$k])) ?>"><input name="nme[<?= e("$p~$k") ?>]" value="<?= e($w['nme']["$p~$k"]) ?>" maxlength="40" class="input !mt-0 text-sm" dir="ltr" lang="en" placeholder="<?= e($S3['en'][$k]) ?>" aria-label="<?= e(t('الاسم الإنجليزي لمرحلة %s', $stages[$k])) ?>"></div><?php endforeach; ?></div></fieldset>
          <?php if (count($custKeys) < CRM_MAX_STAGES): ?><fieldset><legend><?= e(t('مرحلة خاصة بهذا المسار')) ?></legend><div class="ps-nm"><div><span><?= e(t('مرحلة جديدة')) ?></span><input name="add[<?= e($p) ?>]" maxlength="40" class="input !mt-0 text-sm" dir="rtl" placeholder="<?= e(t('مثل: مقابلة')) ?>" aria-label="<?= e(t('اسم مرحلة جديدة بالعربية')) ?>"><input name="add_en[<?= e($p) ?>]" maxlength="40" class="input !mt-0 text-sm" dir="ltr" placeholder="Interview" aria-label="<?= e(t('اسم مرحلة جديدة بالإنجليزية')) ?>"></div></div></fieldset><?php endif; ?></details><?php endforeach; ?>
        <button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ مراحل المسارات')) ?></button></form></section>

    <?php $lc = json_decode((string)setting('crm_lost_' . $wid, ''), true) ?: []; $lCus = array_column((array)($lc['custom'] ?? []), null, 'key'); $lOff = (array)($lc['off'] ?? []); ?>
    <section id="lost" class="<?= $sec ?> xl:col-span-2"><?= $h2('list', t('أسباب الخسارة')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('تظهر عند نقل العميل إلى «%s»، وفي تقارير المبيعات. إخفاء السبب لا يغيّر ما سُجّل سابقًا.', $stages['lost'])) ?></p>
      <form method="post" class="ls-form" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="lost">
        <?php $w = ['ar' => [], 'en' => [], 'on' => []]; foreach (crm_lost_reasons(true) as $k => $v) { $x = $lCus[$k] ?? ($lc['labels'][$k] ?? []); $w['ar'][$k] = (string)($x['ar'] ?? '') ?: (lang() === 'en' ? '' : $v); $w['en'][$k] = (string)($x['en'] ?? ''); if ($k !== 'other') $w['on'][$k] = in_array($k, $lOff, true) ? 0 : 1; } $w['ord'] = implode(',', array_keys(crm_lost_reasons(true))); echo $wasF($w); ?><input type="hidden" name="ord" value="<?= e($w['ord']) ?>">
        <?php foreach (crm_lost_reasons(true) as $k => $v): $x = $lCus[$k] ?? ($lc['labels'][$k] ?? []); $isC = isset($lCus[$k]); ?>
        <div class="ls-row" data-k="<?= e($k) ?>"<?= $k === 'other' ? ' data-fix' : '' ?>><label class="ls-on"><input type="checkbox" name="on[<?= e($k) ?>]" value="1" <?= in_array($k, $lOff, true) ? '' : 'checked' ?><?= $k === 'other' ? ' disabled' : '' ?>><span><?= e(t('ظاهر')) ?></span></label>
          <?php ob_start(); ?><input name="ar[<?= e($k) ?>]" class="input !mt-0 !py-1 text-sm" dir="rtl" lang="ar" maxlength="40" value="<?= e((string)($x['ar'] ?? '') ?: (lang() === 'en' ? '' : $v)) ?>" placeholder="<?= e(lang() === 'en' ? t('الاسم بالعربية') : $v) ?>" aria-label="<?= e(t('السبب بالعربية: %s', $v)) ?>"><?php $iAr = ob_get_clean(); ob_start(); ?><input name="en[<?= e($k) ?>]" class="input !mt-0 !py-1 text-sm" dir="ltr" lang="en" maxlength="40" value="<?= e((string)($x['en'] ?? '')) ?>" placeholder="<?= e(lang() === 'en' ? $v : t('الاسم بالإنجليزية')) ?>" aria-label="<?= e(t('السبب بالإنجليزية: %s', $v)) ?>"><?php $iEn = ob_get_clean(); echo lang() === 'en' ? $iEn : $iAr; ?>
          <details class="ls-tr"><summary><?= e(t('ترجمة')) ?><?= $isC && trim((string)($x['en'] ?? '')) === '' ? $noEn : '' ?></summary><?= lang() === 'en' ? $iAr : $iEn ?></details>
          <?php if ($isC): ?><label class="ls-del"><input type="checkbox" name="del[<?= e($k) ?>]" value="1"><?= e(t('حذف')) ?></label><?php else: ?><span></span><?php endif; ?></div>
        <?php endforeach; ?>
        <?php if (count($lCus) < 10): ?><div class="ls-row ls-new"><span class="ls-on"><?= e(t('سبب جديد')) ?></span><input name="new_ar" class="input !mt-0 !py-1 text-sm" dir="rtl" maxlength="40" placeholder="<?= e(t('الاسم بالعربية')) ?>" aria-label="<?= e(t('سبب جديد بالعربية')) ?>"><input name="new_en" class="input !mt-0 !py-1 text-sm" dir="ltr" maxlength="40" placeholder="<?= e(t('الاسم بالإنجليزية')) ?>" aria-label="<?= e(t('سبب جديد بالإنجليزية')) ?>"><span></span></div><?php endif; ?>
        <button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ الأسباب')) ?></button></form></section>

    <?php $mt = crm_mail_tpl(); $demo = t("أهلًا أحمد،\nهذا مثال لشكل البريد الذي يصل إلى عملائك."); ?>
    <section id="mail" class="<?= $sec ?> xl:col-span-2"><?= $h2('mail', t('قالب البريد')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('شكل موحد لكل البريد المرسل إلى العملاء: شعار ولون وتوقيع. في كل رسالة رابط لإلغاء الاشتراك، ومن يلغي اشتراكه لا يصله بريد بعد ذلك.')) ?></p>
      <div class="grid lg:grid-cols-2 gap-4 mt-wrap"><form method="post" class="space-y-2 text-sm mt-pro" id="mt-form" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="mailtpl"><?= $wasF(array_intersect_key($mt, ['on' => 1, 'color' => 1, 'logo' => 1, 'sig' => 1, 'footer' => 1])) ?>
        <label class="mt-on flex items-center gap-2"><input type="checkbox" name="on" value="1" <?= $mt['on'] ? 'checked' : '' ?>> <b><?= e(t('استخدام القالب')) ?></b></label>
        <fieldset class="mt-grp"><legend><?= e(t('هوية العلامة')) ?></legend><div class="grid grid-cols-[1fr_90px] gap-2"><label class="text-xs text-ink-600"><?= e(t('رابط الشعار')) ?><input name="logo" value="<?= e($mt['logo']) ?>" maxlength="500" class="input text-sm" dir="ltr" placeholder="https://"></label><label class="text-xs text-ink-600"><?= e(t('اللون')) ?><input type="color" name="color" value="<?= e($mt['color']) ?>" class="input !h-10 !p-1"></label></div>
        </fieldset><fieldset class="mt-grp"><legend><?= e(t('التوقيع والتذييل')) ?></legend><label class="block text-xs text-ink-600"><?= e(t('التوقيع')) ?><textarea name="sig" data-ai="auto_msg,improve" rows="3" maxlength="500" class="input text-sm" dir="auto"><?= e($mt['sig']) ?></textarea></label>
        <label class="block text-xs text-ink-600"><?= e(t('سطر التذييل (العنوان أو الرقم الضريبي)')) ?><input name="footer" value="<?= e($mt['footer']) ?>" maxlength="300" class="input text-sm" dir="auto"></label>
        </fieldset><div class="flex flex-wrap items-center gap-2"><button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ القالب')) ?></button><button type="button" id="mt-test" class="btn-ghost !py-1.5 !text-xs"><?= ui_icon('mail', 'w-4 h-4') ?><?= e(t('أرسل تجربة إلى بريدي')) ?></button></div><p class="text-xs text-ink-500"><?= e(t('تصل التجربة إلى بريدك أنت فقط: %s', (string)(current_user()['email'] ?? ''))) ?></p></form>
        <div class="mt-side"><div class="mt-pvbar"><b><?= e(t('معاينة')) ?></b><span class="mt-dev" role="group" aria-label="<?= e(t('حجم المعاينة')) ?>"><button type="button" class="on" data-dev="d" aria-pressed="true"><?= e(t('حاسوب')) ?></button><button type="button" data-dev="m" aria-pressed="false"><?= e(t('جوال')) ?></button></span></div>
        <div class="mt-client"><div class="mt-mhead"><span class="mt-av" aria-hidden="true"><?= e(mb_substr((string)(ws('name') ?? 'A'), 0, 1)) ?></span><div><b><?= e((string)(ws('name') ?? '')) ?></b><small><?= e(t('إلى: أحمد')) ?></small></div><em><?= e(t('الآن')) ?></em></div><div class="mt-subj"><?= e(t('عرضنا الخاص لك')) ?></div><div id="mt-pv" class="rounded-xl border border-ink-200 overflow-hidden"><?= crm_mail_wrap(nl2br(e($demo)), '#') ?></div></div></div></div></section>

    <?php $tr = crm_trash_list(); ?>
    <section id="trash" class="<?= $sec ?> xl:col-span-2"><?= $h2('trash', t('المحذوفات')) ?>
      <p class="text-xs text-ink-500 mb-3"><?= e(t('العملاء المحذوفون والمدموجون خلال آخر 30 يومًا. استرجاع المدموج يفكّ الدمج ويعيد إليه ما كان له.')) ?></p>
      <?php if (!$tr['n']): ?><p class="text-sm text-ink-500"><?= e(t('لا يوجد عملاء محذوفون.')) ?></p><?php else: ?>
      <div class="cs-tbar"><label class="cs-tck"><input type="checkbox" id="tr-all" aria-label="<?= e(t('تحديد كل الظاهر')) ?>"></label><input type="search" id="tr-q" class="input !mt-0 text-sm" maxlength="100" placeholder="<?= e(t('ابحث بالاسم في المحذوفات')) ?>" aria-label="<?= e(t('ابحث بالاسم في المحذوفات')) ?>"><b id="tr-n"><?= number_format($tr['n']) ?></b><button type="button" id="tr-sel" class="btn-primary !py-1.5 !text-xs" hidden></button></div>
      <ul class="cs-trash" data-api="<?= e(url('crm_settings')) ?>" data-csrf="<?= e(csrf_token()) ?>"><?= implode('', array_map($trLi, $tr['rows'])) ?></ul>
      <button type="button" id="tr-more" class="link text-xs mt-2"<?= $tr['n'] > count($tr['rows']) ? '' : ' hidden' ?>><?= e(t('عرض المزيد')) ?></button>
      <?php endif; ?></section>

    <?php if ($apollo): $ls = json_decode((string)setting('crm_seqsync_last_' . $wid, ''), true) ?: []; ?>
    <section id="apollo" class="<?= $sec ?> xl:col-span-2">
      <div class="flex flex-wrap items-start gap-3">
        <div class="flex-1 min-w-[16rem]"><?= $h2('mail', t('نتائج سلاسل Apollo')) ?>
          <p class="text-xs text-ink-500"><?= e(t('كل ساعة نسحب نتائج بريد السلاسل إلى ملفات العملاء: الردود، والفتح، والنقر، والارتداد، وطلبات إلغاء الاشتراك. من يرد ويطلب اجتماعًا يصل إشعاره إلى مسؤوله فورًا، وتُحدَّد متابعته الآن. لا يستهلك ذلك أي رصيد.')) ?></p>
          <p class="text-xs mt-2 <?= !empty($ls['error']) ? 'text-red-600' : 'text-ink-600' ?>"><?= empty($ls['at']) ? e(t('لم تتم أي مزامنة بعد.')) : e(t('آخر مزامنة: %s · %s حدثًا · %s ردًا', fmt_date(gmdate('Y-m-d\TH:i:s\Z', (int)$ls['at']), 'd/m h:i A'), (int)($ls['events'] ?? 0), (int)($ls['replies'] ?? 0)) . (!empty($ls['error']) ? ' · ' . $ls['error'] : '')) ?></p></div>
        <form method="post" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="seq_sync"><button class="btn-ghost" data-plain><?= e(t('مزامنة الآن')) ?></button></form>
      </div>
      <div class="mt-4 pt-4 border-t border-ink-100">
        <h3 class="font-semibold text-ink-900 mb-1 flex items-center gap-1.5"><?= ui_icon('route', 'w-4 h-4') ?><?= e(t('تتبّع تغيّر الوظائف')) ?></h3>
        <p class="text-xs text-ink-500 mb-3"><?= e(t('نفحص يوميًا العملاء الذين أضفتهم من Apollo. إذا غيّر أحدهم شركته أو منصبه نحدّث بياناته، ونسجّل ذلك في ملفه، وننبّه مسؤوله.')) ?>
          <span class="text-amber-800 font-medium"><?= e(t('كل فحص يستهلك رصيدًا واحدًا من Apollo، فحدد سقفًا يوميًا.')) ?></span></p>
        <?php $jcOn = crm_jobtrack_on(); $jcDay = (string)setting('crm_jobtrack_day_' . $wid, ''); ?>
        <form method="post" class="flex flex-wrap items-end gap-3" data-no-ajax<?= $jcOn ? '' : ' data-confirm="' . e(t('سيبدأ الفحص اليومي ويستهلك رصيد Apollo حتى السقف الذي حددته. هل تريد التفعيل؟')) . '" data-confirm-if="[name=on]:checked"' ?>><?= csrf_field() ?><input type="hidden" name="action" value="jobtrack">
          <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="on" value="1" <?= $jcOn ? 'checked' : '' ?>><?= e(t('تفعيل التتبّع')) ?></label>
          <label class="text-xs text-ink-600"><?= e(t('أقصى عدد فحوص في اليوم')) ?><input type="number" name="cap" min="1" max="100" required value="<?= crm_jobtrack_cap() ?>" class="input !mt-1 !py-1 !w-24 text-sm"></label>
          <button class="btn-primary !py-1.5 !text-xs"><?= e(t('حفظ التتبّع')) ?></button>
          <?php if ($jcOn): ?><span class="text-[11px] text-ink-500"><?= $jcDay === gmdate('Y-m-d') ? e(t('اكتمل فحص اليوم.')) : e(t('سيبدأ الفحص مع التشغيل اليومي القادم.')) ?></span><?php endif; ?>
        </form>
      </div>
    </section>
    <?php endif; ?>
  </div>
  <script>window.CSET = <?= json_encode(['old' => $old, 'pal' => $pal, 'cn' => $cn, 'ws' => (string)(ws('name') ?? ''), 'brand' => ['#078248', '#147A4D', '#1d4ed8', '#7c3aed', '#be123c', '#c2410c', '#081510'],
    'T' => ['del' => t('حذف'), 'main' => t('الأساسي'), 'colr' => t('اللون %s'), 'mailBody' => $demo, 'unsub' => t('إلغاء الاشتراك في الرسائل'), 'cta' => t('احجز موعدًا'), 'logoUp' => t('اختيار الشعار من المكتبة'), 'logoCh' => t('تغيير الشعار'), 'logoRm' => t('إزالة الشعار'), 'leave' => t('لديك تعديلات غير محفوظة في هذه الصفحة.'), 'err' => t('تعذّر الاتصال بالخادم. أعد المحاولة.'), 'back' => t('تم الاسترجاع.'), 'pdel' => t('سيُحذف مسار «%s»، وينتقل %n من عملائه إلى مسار «%t» بوسم «%s».'), 'pdel0' => t('سيُحذف مسار «%s»، ولا عملاء فيه.'), 'sdel' => t('ستُحذف مرحلة «%s»، وينتقل %n من عملائها إلى مرحلة «%t».'), 'sdel0' => t('ستُحذف مرحلة «%s»، ولا عملاء فيها.'), 'phid' => t('تختفي «%s» من مسار «%p»، وينتقل %n من عملائها إلى «%t».'), 'ldel' => t('ستُحذف أسباب الخسارة المحددة نهائيًا.'), 'lone' => t('لن يبقى ظاهرًا إلا «سبب آخر»، فلن توضح التقارير لماذا تخسر العملاء.'), 'up' => t('تقديم %s'), 'down' => t('تأخير %s'), 'backN' => t('استرجاع المحدد (%s)'), 'backDone' => t('استُرجع من المحذوفات: %s'), 'backBad' => t('تعذّر استرجاع: %s'), 'tNone' => t('لا يوجد محذوف بهذا الاسم.'), 'go' => t('هل تريد المتابعة؟')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
  <script src="assets/crm-set-ux.js?v=<?= asset_v('assets/crm-set-ux.js') ?>"></script>
<?php });
