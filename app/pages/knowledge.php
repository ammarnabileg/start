<?php
/** قاعدة المعرفة: كل اللي الذكاء الاصطناعي يعرفه عن الشركة، والملفات، وقواعد التحويل لموظف */
$wid = (int)ws('id');
$schema = kb_schema();
$canEdit = is_ws_owner() || can('knowledge.manage');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $json = function (array $d, int $c = 200) { http_response_code($c); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); };
    $action = (string)($_POST['action'] ?? '');
    if ($action !== 'kb_test' && !$canEdit) $json(['error' => t('مالكش صلاحية تعدّل قاعدة المعرفة. اطلبها من صاحب الشركة.')], 403);
    // عمليات قاعدة المعرفة (قراءة ملف/موقع، حفظ، إعادة قراءة) تقيلة وممكن تاخد دقيقة. PHP بيقفل ملف
    // الجلسة طول الطلب، فلو سبناه مقفول بيجمّد باقي تبويبات وطلبات نفس المستخدم (اللي بتعمل poll
    // باستمرار) لحد ما العملية تخلص. بنقفل كتابة الجلسة بدري (الصلاحيات اتقرت فوق) فالموقع مايهنجش.
    session_write_close();
    @set_time_limit(180); $GLOBALS['ai_deadline'] = microtime(true) + 270; // خادم الويب يقطع الطلب بعد 300 ثانية، فننتهي قبله ويصل ما اكتمل
    $cutN = 0;
    $str = function ($v, $max = 4000) use (&$cutN, $json) { if (is_array($v)) $json(['error' => t('طلب غير صحيح.')], 400); $v = trim((string)$v); if (mb_strlen($v) > $max) $cutN++; return mb_substr($v, 0, $max); };
    $kbErr = function (Throwable $e, string $what) { error_log('knowledge ' . $what . ': ' . $e->getMessage()); $m = trim((string)preg_replace('~https?://\S+|\b(sk|key|pk)[-_][\w-]{8,}|\{.*\}~su', '', $e->getMessage())); return $m !== '' && mb_strlen($m) <= 180 && !preg_match('/cURL|SQLSTATE|Stack trace|line \d+/i', $m) ? $m : t('تعذّر تنفيذ الطلب الآن. حاول مرة أخرى بعد قليل.'); };

    // حد استعمال الذكاء من هذه الصفحة: عدد الطلبات الفعلية للمستخدم في آخر ساعة (من سجل الاستهلاك نفسه)
    $aiCap = function (string $ref, int $max) use ($wid, $json) {
        $GLOBALS['ai_usage_ref'] = $ref; $n = 0;
        try { $q = db()->prepare('SELECT COUNT(*) FROM ai_usage WHERE workspace_id = ? AND user_id = ? AND ref = ? AND created_at > NOW() - INTERVAL 1 HOUR'); $q->execute([$wid, (int)(current_user()['id'] ?? 0), $ref]); $n = (int)$q->fetchColumn(); } catch (Throwable $e) {}
        if ($n >= $max) $json(['error' => t('وصلت إلى حد استخدام الذكاء الاصطناعي هنا في الساعة (%s طلب). حاول بعد قليل.', $max)], 422);
    };

    // ملء الملف من الموقع: اقتراحات + تطبيق اللي المستخدم يختاره (من غير ذكاء اصطناعي)
    $kbGroups = function (array $r) use ($wid, $schema) {
        $cur = kb_get($wid); $out = [];
        foreach ($r['sections'] as $sec => $data) {
            if (!isset($schema[$sec])) continue; $sd = $schema[$sec];
            if (($sd['type'] ?? '') === 'rows') {
                $have = array_map(function ($x) { return mb_strtolower(trim((string)(reset($x) ?: ''))); }, (array)($cur[$sec]['rows'] ?? []));
                $rows = array_values(array_filter($data['rows'], function ($x) use ($have) { return !in_array(mb_strtolower(trim((string)(reset($x) ?: ''))), $have, true); }));
                if ($rows) $out[] = ['sec' => $sec, 'label' => $sd['label'], 'type' => 'rows', 'cols' => $sd['cols'], 'rows' => $rows, 'have' => count($have)];
            } else {
                $fs = [];
                foreach ($data as $f => $v) { if (!isset($sd['fields'][$f]) || $sd['fields'][$f][1] === 'media') continue; $old = trim((string)($cur[$sec][$f] ?? '')); if ($old === trim((string)$v)) continue;
                    $fs[] = ['f' => $f, 'label' => $sd['fields'][$f][0], 'old' => $old, 'new' => (string)$v, 'src' => $r['src'][$sec . '.' . $f] ?? '']; }
                if ($fs) $out[] = ['sec' => $sec, 'label' => $sd['label'], 'type' => 'fields', 'fields' => $fs];
            }
        }
        return $out;
    };
    if ($action === 'kb_site') {
        // طلب تفاعلي: قراءة سريعة بس. مانشغلش العامل 90-100 ثانية في انتظار Apify (ده بيخلص
        // عمّال السيرفر فيهنج الموقع على الكل لو كذا واحد بيقرا في نفس الوقت)؛ القراءة الكاملة
        // للمواقع العنيدة موجودة في «اقرأ الموقع كله» اللي بتشتغل بالخلفية على خطوات.
        $GLOBALS['net_quick'] = true;
        $r = kb_import_site(trim((string)($_POST['url'] ?? '')));
        if ($r['err'] !== '') $json(['error' => !empty($GLOBALS['net_quick_skipped']) ? t('الموقع رفض القراءة السريعة. استخدم «اقرأ الموقع كله» عشان يتقرا في الخلفية من غير ما يبطّئ الموقع.') : $r['err']], 422);
        $json(['ok' => true, 'groups' => $kbGroups($r), 'pages' => $r['pages']]);
    }
    // قراءة الموقع كله في الخلفية (حتى 10,000 صفحة)
    $kbcOut = function (array $c) use ($kbGroups) { $p = ['id' => (int)$c['id'], 'status' => (string)$c['status'], 'root' => (string)$c['root'], 'found' => (int)$c['found'], 'done' => (int)$c['done'], 'failed' => (int)$c['failed'], 'chars' => (int)($c['chars'] ?? 0), 'cap' => KBC_CAP, 'reading' => array_values(array_slice((array)((json_decode((string)($c['meta'] ?? ''), true) ?: [])['cur'] ?? []), 0, 3))];
        if (in_array($c['status'], ['done', 'stopped'], true)) { $acc = json_decode((string)$c['acc'], true) ?: []; $p['groups'] = $kbGroups(['sections' => (array)($acc['sections'] ?? []), 'src' => (array)($acc['src'] ?? [])]); }
        return ['ok' => true, 'crawl' => $p]; };
    if ($action === 'kb_crawl_start') { $r = kbc_start($wid, (string)($_POST['url'] ?? '')); if (!empty($r['err'])) $json(['error' => $r['err']], 422); $json($kbcOut(kbc_step(kbc_get($wid, $r['id']), 8.0))); }
    if ($action === 'kb_crawl_step') { $c = kbc_get($wid, (int)($_POST['id'] ?? 0)); if (!$c) $json(['error' => t('طلب غير صحيح.')], 404); if ($c['status'] === 'running') $c = kbc_step($c, 12.0); $json($kbcOut($c)); }
    if ($action === 'kb_crawl_status') { $c = kbc_active($wid); $json($c ? $kbcOut($c) : ['ok' => true, 'crawl' => null]); }
    if ($action === 'kb_crawl_pages') { $c = kbc_get($wid, (int)($_POST['id'] ?? 0)); if (!$c) $json(['error' => t('طلب غير صحيح.')], 404); $json(['ok' => true] + kbc_pages($c, mb_substr(trim((string)($_POST['q'] ?? '')), 0, 100), (int)($_POST['off'] ?? 0))); }
    if ($action === 'kb_crawl_page') { $c = kbc_get($wid, (int)($_POST['id'] ?? 0)); $pg = $c ? kbc_page_text($c, (int)($_POST['pid'] ?? 0)) : null; $pg ? $json(['ok' => true] + $pg) : $json(['error' => t('طلب غير صحيح.')], 404); }
    if ($action === 'kb_crawl_cancel') { $cid = (int)($_POST['id'] ?? 0); db()->prepare("UPDATE kb_crawls SET status = 'stopped' WHERE workspace_id = ? AND id = ? AND status = 'running'")->execute([$wid, $cid]); $c = kbc_get($wid, $cid); if ($c && $c['status'] === 'stopped' && (int)$c['done'] > 0) kbc_to_kb($c); if ($c) $json($kbcOut($c)); $json(['ok' => true]); }
    if ($action === 'kb_logo_colors') { $pal = function_exists('kb_logo_palette') ? kb_logo_palette($wid) : []; $json($pal ? ['ok' => true, 'colors' => implode(', ', $pal)] : ['ok' => false, 'error' => t('أضف الشعار في «عن الشركة» أولًا.')]); }
    if ($action === 'kb_site_apply') {
        $pick = json_decode((string)($_POST['pick'] ?? '{}'), true) ?: []; $was = json_decode((string)($_POST['was'] ?? '{}'), true) ?: []; $n = 0; $skip = 0; $rowsCut = 0;
        // كل قسم يُقرأ ويُكتب داخل قفل؛ وحقل تغيّر بعد أن عُرض على المستخدم لا يُستبدل
        foreach ($pick as $sec => $data) {
            if (!isset($schema[$sec]) || !is_array($data)) continue; $sd = $schema[$sec];
            try { kb_update($wid, (string)$sec, function (array $old) use ($sec, $sd, $data, $was, $str, &$n, &$skip, &$rowsCut) {
            if (($sd['type'] ?? '') === 'rows') {
                $rows = (array)($old['rows'] ?? []);
                foreach ((array)($data['rows'] ?? []) as $rw) { if (!is_array($rw)) continue; $clean = []; foreach ($sd['cols'] as $ck => $_) $clean[$ck] = $str(is_scalar($rw[$ck] ?? '') ? $rw[$ck] ?? '' : '', 1500); if (implode('', $clean) !== '') { $rows[] = $clean; $n++; } }
                $over = max(0, count($rows) - 3000); $rowsCut += $over; $n -= $over; $old['rows'] = array_slice($rows, 0, 3000);
            } else foreach ($data as $f => $v) if (isset($sd['fields'][$f]) && $sd['fields'][$f][1] !== 'media' && is_scalar($v)) {
                if (isset($was[$sec]) && array_key_exists($f, (array)$was[$sec]) && trim((string)($old[$f] ?? '')) !== trim((string)$was[$sec][$f])) { $skip++; continue; }
                $old[$f] = $str($v, $sd['fields'][$f][1] === 'area' ? 4000 : 500); $n++; }
            return $old; }); } catch (Throwable $e) { $json(['error' => $kbErr($e, 'site apply')], 500); }
        }
        log_activity('kb.site_import', (string)$n);
        $json(['ok' => true, 'done' => $n, 'note' => implode(' ', array_filter([$cutN ? t('بعض الخانات تجاوزت الحد الأقصى للطول فقُصّت عند الحفظ.') : '', $rowsCut ? t('الحد الأقصى 3000 صف؛ لم تُحفظ آخر %s صف.', $rowsCut) : '', $skip ? t('%s خانة عُدّلت بعد عرضها عليك فلم تُستبدل. أعد القراءة لمراجعتها.', $skip) : '']))]);
    }
    if ($action === 'kb_save') {
        $sec = (string)($_POST['section'] ?? '');
        if (!isset($schema[$sec])) $json(['error' => t('طلب غير صحيح.')], 400);
        $type = $schema[$sec]['type'];
        $rowsCut = 0; $badEm = []; $badF = []; $patch = null;
        $in = (array)($_POST['d'] ?? []);
        switch ($type) {
            case 'fields':
                $data = [];
                foreach ($schema[$sec]['fields'] as $fk => $f) $data[$fk] = $f[1] === 'media' ? (array_key_exists($fk, $in) ? ((int)$in[$fk] > 0 ? (string)(int)$in[$fk] : '') : (string)(kb_get($wid)[$sec][$fk] ?? '')) : $str($in[$fk] ?? '', $f[1] === 'area' ? 4000 : 500);
                // رابط أو بريد أو رقم غير صالح لا يصل إلى العملاء: يبقى المحفوظ سابقًا ويُذكر السبب، وبقية القسم تُحفظ
                foreach ($schema[$sec]['fields'] as $fk => $f) if (($data[$fk] ?? '') !== '' && !kb_field_ok($f[1], $data[$fk])) { $badF[] = $f[0]; $data[$fk] = kb_field_ok($f[1], $o0 = (string)(kb_get($wid)[$sec][$fk] ?? '')) ? $o0 : ''; }
                break;
            case 'rows':
                $rows = [];
                // صفوف لم تتغير تصل بأرقامها في النسخة المحفوظة [من، إلى]، والمتغير وحده يصل كاملًا
                if (isset($_POST['rows_patch'])) { $patch = json_decode((string)$_POST['rows_patch'], true); if (!is_array($patch) || empty($_POST['base'])) $json(['ok' => false, 'full' => true]); $data = ['rows' => []]; break; }
                // القوائم الكبيرة بتيجي JSON (max_input_vars في PHP بيقطع آلاف الخانات من غير ما يقول)
                if (isset($_POST['rows_json'])) $in['rows'] = json_decode((string)$_POST['rows_json'], true) ?: [];
                foreach ((array)($in['rows'] ?? []) as $r) {
                    if (!is_array($r)) $json(['error' => t('طلب غير صحيح.')], 400);
                    $row = [];
                    foreach (array_keys($schema[$sec]['cols']) as $c) $row[$c] = $str($r[$c] ?? '', 2000);
                    if (implode('', $row) !== '') $rows[] = $row;
                }
                $rowsCut = max(0, count($rows) - 3000);
                $data = ['rows' => array_slice($rows, 0, 3000)];
                break;
            case 'tone':
                $data = ['style' => array_values(array_intersect((array)($in['style'] ?? []), array_keys(kb_tone_options()))), 'langs' => array_values(array_intersect((array)($in['langs'] ?? []), array_keys(kb_lang_options()))), 'lang_rule' => 'match', // قاعدة واحدة ثابتة: لغة العميل أولًا
                     'dialect' => isset(kb_dialect_options()[$in['dialect'] ?? '']) ? $in['dialect'] : 'match',
                    'emoji' => in_array($in['emoji'] ?? '', ['none', 'light', 'normal'], true) ? $in['emoji'] : 'light', 'notes' => $str($in['notes'] ?? '', 2000)];
                break;
            case 'antihype':
                $data = ['rules' => array_values(array_intersect((array)($in['rules'] ?? []), array_keys(kb_antihype_rules()))), 'words' => $str($in['words'] ?? '', 1000)];
                break;
            case 'visual':
                $data = ['colors' => $str($in['colors'] ?? '', 500), 'style' => $str($in['style'] ?? '', 1500)];
                break;
            case 'escalation':
                $emails = array_filter(array_map('trim', preg_split('/[,;\s]+/', $str($in['email'] ?? '', 2000))));
                foreach ($emails as $ei => $em) if (!filter_var($em, FILTER_VALIDATE_EMAIL)) { $badEm[] = $em; unset($emails[$ei]); } // العنوان الخاطئ يُستبعد وحده ويبقى باقي القسم محفوظًا
                // عنوان غير مكتمل أثناء الكتابة: تُحفظ العناوين الصحيحة، وإن لم يبقَ عنوان صحيح بقي المحفوظ سابقًا كما هو
                $data = ['email' => ($badEm && !$emails) ? (string)(kb_get($wid)['escalation']['email'] ?? '') : implode(', ', $emails), 'triggers' => array_values(array_intersect((array)($in['triggers'] ?? []), array_keys(kb_trigger_options()))),
                    'keywords' => $str($in['keywords'] ?? '', 1000), 'message' => $str($in['message'] ?? '', 600)];
                break;
            default:
                $data = ['text' => $str($in['text'] ?? '', 8000)];
        }
        // الفحص والكتابة معًا داخل قفل؛ وطلب بلا رقم نسخة يُعامل كقسم فُتح فارغًا، فلا يكتب فوق محتوى موجود بلا تأكيد
        $mk = function (array $old) use (&$data, &$rowsCut, $patch, $str, $schema, $sec, $json) {
            if ($patch === null) return $data;
            $have = array_values((array)($old['rows'] ?? [])); $rows = []; $n = 0;
            foreach ($patch as $x) {
                if (!is_array($x)) throw new UnexpectedValueException('patch');
                if (isset($x[0], $x[1])) { [$a, $b] = [(int)$x[0], (int)$x[1]]; if ($a < 0 || $b < $a || !isset($have[$b]) || ($n += $b - $a + 1) > 20000) throw new UnexpectedValueException('patch'); array_push($rows, ...array_slice($have, $a, $b - $a + 1)); continue; }
                $row = []; foreach (array_keys($schema[$sec]['cols']) as $c) $row[$c] = $str($x[$c] ?? '', 2000);
                if (implode('', $row) !== '') $rows[] = $row;
            }
            $rowsCut = max(0, count($rows) - 3000); return $data = ['rows' => array_slice($rows, 0, 3000)];
        };
        try { $up = kb_update($wid, $sec, $mk, empty($_POST['force']) ? (string)($_POST['base'] ?? '') : null, !empty($_POST['force'])); } catch (UnexpectedValueException $e) { $json(['ok' => false, 'full' => true]); } catch (Throwable $e) { $json(['error' => $kbErr($e, 'save')], 500); }
        if ($up['conflict']) $json(['ok' => false, 'conflict' => true, 'rev' => $up['rev'], 'cur' => (object)(kb_get($wid)[$sec] ?? []), 'last' => kb_last_editor($wid, $sec), 'error' => t('عُدّل هذا القسم من نافذة أو مستخدم آخر بعد أن فتحته.')]);
        log_activity('kb.save', $sec);
        $notes = [];
        if ($cutN) $notes[] = t('بعض الخانات تجاوزت الحد الأقصى للطول فقُصّت عند الحفظ.');
        if ($rowsCut) $notes[] = t('الحد الأقصى 3000 صف؛ لم تُحفظ آخر %s صف.', $rowsCut);
        $json(['ok' => true, 'filled' => kb_filled($data, $type), 'rev' => $up['rev'], 'rowsCut' => $rowsCut, 'note' => implode(' ', $notes), 'at' => fmt_date(gmdate('Y-m-d H:i:s'), 'H:i'), 'soft' => $badF ? t('لم تُحفظ قيمة غير صالحة في: %s', implode('، ', $badF)) : ($badEm ? ($emails ? t('لم يُحفظ هذا العنوان لأنه غير صحيح: %s', mb_substr(implode(', ', $badEm), 0, 120)) : t('عنوان البريد غير مكتمل؛ بقي العنوان المحفوظ سابقًا.')) : '')]);
    }

    // جدول ملصوق أو ملف: يُقرأ ويُعرض للمراجعة، ولا يُحفظ إلا بعد الموافقة
    if ($action === 'kb_rows_read') {
        $sec = (string)($_POST['section'] ?? ''); if (!in_array($sec, ['services', 'faq'], true)) $json(['error' => t('طلب غير صحيح.')], 400);
        $grid = [];
        if (!empty($_FILES['file']['tmp_name']) && is_uploaded_file($_FILES['file']['tmp_name'])) {
            $fn = (string)$_FILES['file']['name']; if ($_FILES['file']['size'] > 5 * 1048576) $json(['error' => t('الملف أكبر من 5 ميغابايت.')], 422);
            if (preg_match('/\.xlsx$/i', $fn)) { try { $sh = xlsx_sheets($_FILES['file']['tmp_name'], 3001); $f0 = $sh ? reset($sh) : []; $grid = (array)($f0['rows'] ?? $f0); } catch (Throwable $e) { $json(['error' => $kbErr($e, 'rows file')], 422); } }
            elseif (preg_match('/\.(csv|tsv|txt)$/i', $fn)) { try { $raw = (string)preg_replace('/^\x{FEFF}/u', '', kb_utf8((string)file_get_contents($_FILES['file']['tmp_name']))); } catch (Throwable $e) { $json(['error' => $kbErr($e, 'rows file')], 422); } }
            else $json(['error' => t('استعمل ملف Excel (‏xlsx) أو CSV.')], 422);
        } else $raw = $str($_POST['text'] ?? '', 1000000);
        if (isset($raw)) {
            $l1 = (string)strtok($raw, "\n"); $sep = "\t"; foreach ([',', ';'] as $c) if (substr_count($l1, $c) > substr_count($l1, $sep)) $sep = $c;
            $fh = fopen('php://temp', 'r+'); fwrite($fh, $raw); rewind($fh); while (count($grid) <= 3000 && ($g = fgetcsv($fh, 0, $sep, '"', '')) !== false) $grid[] = $g; fclose($fh);
        }
        $o = kb_table_rows($grid, $schema[$sec]['cols']); if (!$o['rows']) $json(['error' => t('لم نجد صفوفًا يمكن قراءتها.')], 422);
        $json(['ok' => true] + $o);
    }
    if ($action === 'kb_files_bulk') {
        $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $str($_POST['ids'] ?? '', 8000)))))); $op = (string)($_POST['op'] ?? '');
        if (!$ids || count($ids) > 1000 || !in_array($op, ['on', 'off', 'delete'], true)) $json(['error' => t('طلب غير صحيح.')], 400);
        $q = db()->prepare("SELECT id, name FROM kb_files WHERE workspace_id = ? AND method <> 'auto_brief' AND id IN (" . implode(',', $ids) . ')'); $q->execute([$wid]); $fs = $q->fetchAll(PDO::FETCH_KEY_PAIR); $in = implode(',', array_map('intval', array_keys($fs)));
        if (!$fs) $json(['error' => t('الملف غير موجود.')], 404);
        if ($op === 'delete') { foreach (['kb_files' => 'id', 'kb_chunks' => 'file_id'] as $tb => $c) db()->prepare("DELETE FROM $tb WHERE workspace_id = ? AND $c IN ($in)")->execute([$wid]); foreach (array_keys($fs) as $x) kb_orig_del($wid, (int)$x); }
        else db()->prepare("UPDATE kb_files SET enabled = ? WHERE workspace_id = ? AND id IN ($in)")->execute([$op === 'on' ? 1 : 0, $wid]);
        log_activity(['on' => 'kb.file_on', 'off' => 'kb.file_off', 'delete' => 'kb.file_delete'][$op], mb_substr(implode('، ', $fs), 0, 500)); $json(['ok' => true, 'ids' => array_map('intval', array_keys($fs))]);
    }

    if ($action === 'kb_ask_set') { $st = ($_POST['st'] ?? '') === 'done' ? 'done' : 'skip'; if (!kbq_set($wid, (string)($_POST['k'] ?? ''), $st)) $json(['error' => t('هذا العنصر لم يعد موجودًا. حدّث الصفحة.')], 404); log_activity('kb.ask', $st); $json(['ok' => true]); }
    if ($action === 'kb_reviewed') {
        $sec = (string)($_POST['section'] ?? ''); if (!isset($schema[$sec]) || !kb_filled((array)(kb_get($wid)[$sec] ?? []), $schema[$sec]['type'])) $json(['error' => t('طلب غير صحيح.')], 400);
        kbr_mark($wid, $sec, (int)(current_user()['id'] ?? 0)); log_activity('kb.reviewed', $sec); $json(['ok' => true]);
    }
    if ($action === 'kb_review_bell') { $on = !empty($_POST['on']); setting_json_edit('kb_review_' . $wid, function ($m) use ($on) { if ($on) unset($m['off']); else $m['off'] = 1; return $m; }); $json(['ok' => true]); }
    if ($action === 'kb_scan') { try { $json(['ok' => true] + kbx_scan($wid)); } catch (Throwable $e) { $json(['error' => $kbErr($e, 'scan')], 500); } }
    if ($action === 'kb_scan_hide') { kbx_hide($wid, (string)($_POST['h'] ?? '')); $json(['ok' => true]); }

    if ($action === 'kb_hist_list') {
        $sec = (string)($_POST['section'] ?? ''); if (!isset($schema[$sec])) $json(['error' => t('طلب غير صحيح.')], 400);
        kb_hist_table(); $json(['ok' => true, 'items' => array_map(function ($r) { return ['id' => (int)$r['id'], 'at' => fmt_date($r['created_at'], 'd/m/Y H:i'), 'by' => (string)($r['name'] ?? ''), 'n' => (int)$r['chars']]; }, kb_hist_items($wid, $sec))]);
    }
    if ($action === 'kb_hist_get') { // معاينة نسخة قبل استرجاعها
        $st = db()->prepare('SELECT section, data FROM kb_history WHERE id = ? AND workspace_id = ?'); $st->execute([(int)($_POST['id'] ?? 0), $wid]); $h = $st->fetch(); if (!$h || !isset($schema[$h['section']])) $json(['error' => t('طلب غير صحيح.')], 404);
        $json(['ok' => true, 'text' => mb_substr(kb_plain((string)$h['section'], (array)json_decode((string)$h['data'], true)), 0, 100000), 'now' => mb_substr(kb_plain((string)$h['section'], (array)(kb_get($wid)[$h['section']] ?? [])), 0, 100000)]);
    }
    if ($action === 'kb_hist_restore') {
        kb_hist_table(); $st = db()->prepare('SELECT section, data FROM kb_history WHERE id = ? AND workspace_id = ?'); $st->execute([(int)($_POST['id'] ?? 0), $wid]); $h = $st->fetch();
        $hd = $h ? json_decode((string)$h['data'], true) : null; if (!$h || !isset($schema[$h['section']]) || !is_array($hd)) $json(['error' => t('طلب غير صحيح.')], 404);
        try { $up = kb_update($wid, (string)$h['section'], function () use ($hd) { return $hd; }, empty($_POST['force']) ? (string)($_POST['base'] ?? '') : null, true); } catch (Throwable $e) { $json(['error' => $kbErr($e, 'restore')], 500); }
        if ($up['conflict']) $json(['ok' => false, 'conflict' => true, 'error' => t('عُدّل هذا القسم من نافذة أو مستخدم آخر بعد أن فتحته.')]);
        log_activity('kb.restore', (string)$h['section']); $json(['ok' => true]);
    }

    // الاستبدال (إعادة القراءة) لا يطول الملخص التلقائي، والملف المجزّأ يُقبل نصه كاملًا لتُعاد تجزئته
    $repChunked = false; $repId = max(0, (int)($_POST['replace'] ?? 0)); $repKeep = ($_POST['keep_name'] ?? '') === '1';
    if ($action === 'kb_upload' && (int)($_POST['replace'] ?? 0) > 0) { $gm = db()->prepare('SELECT method, chunked FROM kb_files WHERE id = ? AND workspace_id = ?'); $gm->execute([(int)$_POST['replace'], $wid]); $gr = $gm->fetch();
        if ($gr && $gr['method'] === 'auto_brief') $json(['ok' => false, 'error' => t('هذا الملف مرجع تلقائي للذكاء الاصطناعي؛ لا يمكن تعديله.')], 403); $repChunked = $gr && (int)$gr['chunked'] === 1; }
    $txtCap = $repChunked ? 4000000 : 200000;
    if ($action === 'kb_upload' && empty($_FILES['file']) && isset($_POST['client_text'], $_POST['client_name'])) {
        // الملف كبير: المتصفح طلّع النص وبعته لوحده من غير الملف نفسه
        $name = mb_substr(preg_replace('/[\x00-\x1f\/\\\\]+/u', '_', basename((string)$_POST['client_name'])), 0, 180);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $text = kb_clean((string)$_POST['client_text']);
        if (!in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'bmp'], true)) $json(['error' => t('نوع الملف غير مدعوم: %s', $ext)], 422);
        if (kb_too_short($text)) $json(['error' => t('لم نجد في الملف نصًا كافيًا للقراءة.')], 422);
        $tcut = mb_strlen($text) > $txtCap; $text = mb_substr($text, 0, $txtCap);
        if (!$repId && ($same = kb_file_same($wid, $text))) $json(['ok' => false, 'same' => (int)$same['id'], 'error' => $name . ': ' . ((int)$same['enabled'] ? t('محتواه مطابق لملف موجود «%s»، فلم يُضف مرة ثانية.', (string)$same['name']) : t('محتواه مطابق لملف موجود وموقوف «%s». شغّله بدل رفعه مرة ثانية.', (string)$same['name']))], 422);
        $method = preg_replace('/[^a-z+]/', '', (string)($_POST['client_method'] ?? '')) ?: 'browser';
        $mime = $ext === 'pdf' ? 'application/pdf' : 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext);
        try { kb_file_store($wid, $name, $mime, (int)($_POST['client_size'] ?? 0), $method, $text, $repId, $repKeep); } catch (Throwable $e) { $json(['ok' => false, 'error' => $kbErr($e, 'store')]); }
        log_activity('kb.file', $name);
        $json(['ok' => true, 'id' => $GLOBALS['kb_last_id'], 'name' => $name, 'chars' => mb_strlen($text), 'method' => $method, 'preview' => mb_substr($text, 0, 600), 'cut' => $tcut, 'note' => kb_phone_note($text)]);
    }

    if ($action === 'kb_upload') {
        if (empty($_FILES['file']['tmp_name']) || !is_uploaded_file($_FILES['file']['tmp_name'])) $json(['error' => t('فشل رفع الملف.')], 422);
        $f = $_FILES['file'];
        if (preg_match('/\.(xls|doc|ppt)$/i', (string)$f['name'], $oldX)) $json(['error' => (string)$f['name'] . ': ' . t('صيغة %1$s القديمة لا يمكن قراءتها. احفظ الملف بصيغة %2$s ثم أعد رفعه.', strtolower($oldX[1]), strtolower($oldX[1]) . 'x')], 422);
        if ($f['size'] > 15 * 1048576) $json(['error' => t('الملف أكبر من 15 ميجا.')], 422);
        $name = mb_substr(preg_replace('/[\x00-\x1f\/\\\\]+/u', '_', basename((string)$f['name'])), 0, 180);
        $mime = (string)mime_content_type($f['tmp_name']);
        try {
            [$text, $method] = kb_extract($f['tmp_name'], $name, $mime, isset($_POST['client_text']) ? ['text' => (string)$_POST['client_text'], 'method' => (string)($_POST['client_method'] ?? '')] : null);
        } catch (Throwable $e) {
            $json(['error' => $name . ': ' . $kbErr($e, 'upload')], 422);
        }
        if (kb_too_short($text)) $json(['error' => $name . ': ' . t('لم نجد في الملف نصًا كافيًا للقراءة.')], 422);
        $tcut = mb_strlen($text) > $txtCap; $text = mb_substr($text, 0, $txtCap);
        if (!$repId && ($same = kb_file_same($wid, $text))) $json(['ok' => false, 'same' => (int)$same['id'], 'error' => $name . ': ' . ((int)$same['enabled'] ? t('محتواه مطابق لملف موجود «%s»، فلم يُضف مرة ثانية.', (string)$same['name']) : t('محتواه مطابق لملف موجود وموقوف «%s». شغّله بدل رفعه مرة ثانية.', (string)$same['name']))], 422);
        try { kb_file_store($wid, $name, $mime, (int)$f['size'], $method, $text, $repId, $repKeep); } catch (Throwable $e) { $json(['ok' => false, 'error' => $kbErr($e, 'store')]); }
        kb_orig_save($wid, (int)$GLOBALS['kb_last_id'], $f['tmp_name'], $name);
        log_activity('kb.file', $name);
        $json(['ok' => true, 'id' => $GLOBALS['kb_last_id'], 'name' => $name, 'chars' => mb_strlen($text), 'method' => $method, 'preview' => mb_substr($text, 0, 600), 'cut' => $tcut, 'note' => kb_phone_note($text)]);
    }

    // الملف الأصلي بيترفع على أجزاء صغيرة (عشان حد الرفع في الاستضافة)
    if ($action === 'kb_chunk') {
        $id = (int)($_POST['id'] ?? 0); $i = (int)($_POST['i'] ?? 0);
        $st = db()->prepare("SELECT name FROM kb_files WHERE id = ? AND workspace_id = ?"); $st->execute([$id, $wid]); $name = $st->fetchColumn();
        if ($name === false || empty($_FILES['part']['tmp_name']) || !is_uploaded_file($_FILES['part']['tmp_name'])) $json(['error' => t('فشل رفع الملف.')], 422);
        $d = kb_orig_dir($wid); if (!is_dir($d)) @mkdir($d, 0750, true);
        $part = $d . '/' . $id . '.part';
        if ($i === 0) @unlink($part); // الأصل القديم يبقى حتى يكتمل الجديد
        if ((int)($_POST['off'] ?? 0) + filesize($_FILES['part']['tmp_name']) > 15 * 1048576) { @unlink($part); $json(['error' => t('الملف أكبر من 15 ميجا.')], 422); }
        // الجزء يُكتب في موضعه: إعادة إرسال جزء لا تكرّره، وجزء سابق لأوانه يُرفض بدل أن يُفسد الملف
        $off = (int)($_POST['off'] ?? 0); $h = fopen($part, 'c+b'); if (!$h || !flock($h, LOCK_EX)) $json(['error' => t('فشل رفع الملف.')], 500);
        $have = (int)fstat($h)['size']; if ($off < 0 || $off > $have || ($i > 0 && $off === 0)) { fclose($h); $json(['error' => t('فشل رفع الملف.'), 'have' => $have], 409); }
        ftruncate($h, $off); fseek($h, $off); $pb = (string)file_get_contents($_FILES['part']['tmp_name']); $wr = fwrite($h, $pb); fflush($h); fclose($h);
        if ($wr !== strlen($pb)) { @unlink($part); $json(['error' => t('فشل رفع الملف.')], 500); }
        clearstatcache(true, $part);
        if (($_POST['last'] ?? '') === '1' && filesize($part) !== (int)($_POST['size'] ?? -1)) { @unlink($part); $json(['error' => t('فشل رفع الملف.')], 409); }
        if (($_POST['last'] ?? '') === '1') foreach ((array)glob($d . '/' . $id . '.*') as $og) if ($og !== $part) @unlink($og); // اكتمل الجديد: الآن يُحذف الأصل القديم
        if (($_POST['last'] ?? '') === '1') rename($part, $d . '/' . $id . '.' . kb_orig_ext((string)($_POST['name'] ?? $name)));
        $json(['ok' => true]);
    }

    if ($action === 'kb_file_raw') {
        $id = (int)($_POST['id'] ?? 0); $st = db()->prepare("SELECT name, mime FROM kb_files WHERE id = ? AND workspace_id = ?"); $st->execute([$id, $wid]); $fr = $st->fetch();
        $o = $fr ? kb_orig($wid, $id) : null;
        if (!$o) $json(['error' => 'none'], 404);
        header('Content-Type: application/octet-stream'); header('X-Content-Type-Options: nosniff'); header('X-Ext: ' . kb_orig_real_ext($o, (string)$fr['name'], (string)$fr['mime']));
        readfile($o); exit;
    }

    // إعادة بناء ملخص الشركة من الصفر (يتجاهل الملخص القديم ويقرأ قاعدة المعرفة كاملة من جديد)
    if ($action === 'kb_rebrief') {
        if (!$canEdit) $json(['ok' => false, 'error' => t('ليست لديك صلاحية.')]);
        if (!function_exists('cpl_company_brief')) $json(['ok' => false, 'error' => 'n/a']);
        if (!can('ai.use')) $json(['ok' => false, 'error' => t('استخدام الذكاء الاصطناعي غير متاح لدورك.')], 403);
        if (!ai_connection()) $json(['ok' => false, 'error' => t('اربط مزود ذكاء اصطناعي الأول من صفحة التكاملات (OpenRouter أو Anthropic أو OpenAI أو Gemini).')], 422);
        $aiCap('kb:rebrief', 10);
        $oldB = (string)setting('cpl_cbrief_' . $wid, ''); $oldH = (string)setting('cpl_cbrief_hash_' . $wid, '');
        save_setting('cpl_cbrief_' . $wid, ''); save_setting('cpl_cbrief_hash_' . $wid, '');
        try { $b = cpl_company_brief($wid, true); } catch (Throwable $e) { save_setting('cpl_cbrief_' . $wid, $oldB); save_setting('cpl_cbrief_hash_' . $wid, $oldH); $json(['ok' => false, 'error' => t('تعذّر إعادة بناء الملخص الآن. حاول مرة أخرى.')]); }
        if (trim((string)$b) === '' && $oldB !== '') { save_setting('cpl_cbrief_' . $wid, $oldB); save_setting('cpl_cbrief_hash_' . $wid, $oldH); $json(['ok' => false, 'error' => t('تعذّر إعادة بناء الملخص الآن. حاول مرة أخرى.')]); } // فشل صامت: يبقى الملخص السابق
        log_activity('kb.rebrief', '');
        $json(['ok' => true, 'chars' => mb_strlen((string)$b)]);
    }
    // إعادة قراءة على السيرفر (Word/Excel/نص، أو لو المتصفح ماعرفش يقرا)
    if ($action === 'kb_reread') {
        { $gid = (int)($_POST['id'] ?? 0); $gm = db()->prepare('SELECT method FROM kb_files WHERE id = ? AND workspace_id = ?'); $gm->execute([$gid, $wid]); if ($gm->fetchColumn() === 'auto_brief') $json(['ok' => false, 'error' => t('هذا الملف مرجع تلقائي للذكاء الاصطناعي؛ لا يمكن تعديله.')], 403); }
        $id = (int)($_POST['id'] ?? 0); $st = db()->prepare("SELECT name, mime FROM kb_files WHERE id = ? AND workspace_id = ?"); $st->execute([$id, $wid]); $row = $st->fetch();
        $o = $row ? kb_orig($wid, $id) : null; if (!$o) $json(['error' => t('فشل رفع الملف.')], 404);
        $ext = kb_orig_real_ext($o, (string)$row['name'], (string)$row['mime']); $nm = preg_replace('/\.[^.]*$/', '', (string)$row['name']) . '.' . $ext;
        try { [$text, $method] = kb_extract($o, $nm, (string)mime_content_type($o), null); } catch (Throwable $e) { $json(['error' => $kbErr($e, 'reread')], 422); }
        if (kb_too_short($text)) $json(['error' => t('لم نجد في الملف نصًا كافيًا للقراءة.')], 422); // يبقى النص السابق
        $rc = db()->prepare('SELECT chunked FROM kb_files WHERE id = ? AND workspace_id = ?'); $rc->execute([$id, $wid]); $cap = (int)$rc->fetchColumn() === 1 ? 4000000 : 200000;
        $tcut = mb_strlen($text) > $cap; $text = mb_substr($text, 0, $cap);
        try { kb_file_set_text($wid, $id, $text, $method); } catch (Throwable $e) { $json(['error' => $kbErr($e, 'reread')], 500); }
        log_activity('kb.file_reread', (string)$row['name']);
        $json(['ok' => true, 'id' => $id, 'chars' => mb_strlen($text), 'method' => $method, 'cut' => $tcut]);
    }

    if ($action === 'kb_file_rename') {
        { $gid = (int)($_POST['id'] ?? 0); $gm = db()->prepare('SELECT method FROM kb_files WHERE id = ? AND workspace_id = ?'); $gm->execute([$gid, $wid]); $gv = $gm->fetchColumn(); if ($gv === false) $json(['ok' => false, 'error' => t('الملف غير موجود.')], 404); if ($gv === 'auto_brief') $json(['ok' => false, 'error' => t('هذا الملف مرجع تلقائي للذكاء الاصطناعي؛ لا يمكن تعديله.')], 403); }
        $name = trim(mb_substr(preg_replace('/[\x00-\x1f\/\\\\]+/u', '_', (string)($_POST['name'] ?? '')), 0, 180));
        if ($name === '') $json(['error' => t('اكتب اسم للملف.')], 422);
        db()->prepare("UPDATE kb_files SET name = ? WHERE id = ? AND workspace_id = ?")->execute([$name, (int)($_POST['id'] ?? 0), $wid]);
        log_activity('kb.file_rename', $name);
        $json(['ok' => true, 'name' => $name]);
    }

    if ($action === 'kb_file_get') {
        $gid = (int)($_POST['id'] ?? 0);
        $st = db()->prepare("SELECT content, chunked FROM kb_files WHERE id = ? AND workspace_id = ?"); $st->execute([$gid, $wid]);
        $row = $st->fetch(); if (!$row) $json(['error' => t('طلب غير صحيح.')], 404);
        if ((int)$row['chunked'] === 1) { // ملف كبير/موقع: النص الكامل محفوظ في الأجزاء، و content مجرد معاينة
            // فوق مليون حرف: صفحات من 60 جزءًا مع بحث، والنص الكامل ملفًا بزر التحميل
            $cn = db()->prepare('SELECT COUNT(*), SUM(CHAR_LENGTH(body)) FROM kb_chunks WHERE file_id = ? AND workspace_id = ?'); $cn->execute([$gid, $wid]); [$chN, $chL] = $cn->fetch(PDO::FETCH_NUM);
            if (!empty($_POST['raw'])) { header('Content-Type: text/plain; charset=utf-8'); for ($i = 0; $i < $chN; $i += 500) { $cs = db()->prepare("SELECT body FROM kb_chunks WHERE file_id = ? AND workspace_id = ? ORDER BY seq LIMIT 500 OFFSET $i"); $cs->execute([$gid, $wid]); echo implode("\n\n", $cs->fetchAll(PDO::FETCH_COLUMN)), "\n\n"; } exit; }
            if ((int)$chL > 1000000) {
                $pages = (int)ceil($chN / 60); $pg = max(0, min($pages - 1, (int)($_POST['pg'] ?? 0))); $find = $str($_POST['find'] ?? '', 100); $hit = null;
                if ($find !== '') { $fq = db()->prepare('SELECT COUNT(*) FROM kb_chunks c WHERE c.file_id = ? AND c.workspace_id = ? AND c.seq < (SELECT MIN(seq) FROM kb_chunks WHERE file_id = ? AND workspace_id = ? AND seq > ? AND body LIKE ?)'); $fm = db()->prepare('SELECT MIN(seq) FROM kb_chunks WHERE file_id = ? AND workspace_id = ? AND seq > ? AND body LIKE ?');
                    $lk = '%' . addcslashes($find, '%_\\') . '%'; $aft = max(0, (int)($_POST['after'] ?? 0)); $fm->execute([$gid, $wid, $aft, $lk]); $hit = $fm->fetchColumn(); if ($hit === null && $aft) { $aft = 0; $fm->execute([$gid, $wid, 0, $lk]); $hit = $fm->fetchColumn(); }
                    if ($hit === null || $hit === false) $json(['ok' => true, 'paged' => 1, 'none' => 1]); $fq->execute([$gid, $wid, $gid, $wid, $aft, $lk]); $pg = intdiv((int)$fq->fetchColumn(), 60); }
                $cs = db()->prepare('SELECT body FROM kb_chunks WHERE file_id = ? AND workspace_id = ? ORDER BY seq LIMIT 60 OFFSET ' . ($pg * 60)); $cs->execute([$gid, $wid]);
                $json(['ok' => true, 'paged' => 1, 'pg' => $pg, 'pages' => $pages, 'total' => (int)$chL, 'hit' => $hit === null ? 0 : (int)$hit, 'content' => implode("\n\n", $cs->fetchAll(PDO::FETCH_COLUMN))]);
            }
            $cs = db()->prepare("SELECT body FROM kb_chunks WHERE file_id = ? AND workspace_id = ? ORDER BY seq"); $cs->execute([$gid, $wid]);
            $json(['ok' => true, 'content' => implode("\n\n", $cs->fetchAll(PDO::FETCH_COLUMN)), 'chunked' => 1]);
        }
        $json(['ok' => true, 'content' => (string)$row['content'], 'chunked' => 0]);
    }

    if ($action === 'kb_big_start') { try { $bs = kb_big_start($wid, (string)($_POST['name'] ?? 'file'), (string)($_POST['mime'] ?? ''), (int)($_POST['size'] ?? 0), mb_substr((string)($_POST['fp'] ?? ''), 0, 160), (int)($_POST['total'] ?? 0)); } catch (Throwable $e) { $json(['ok' => false, 'error' => $kbErr($e, 'big start')]); } $json(['ok' => true] + $bs); }
    if ($action === 'kb_big_append') { $json(kb_big_append($wid, (int)($_POST['id'] ?? 0), (int)($_POST['from'] ?? 0), (int)($_POST['to'] ?? 0), (string)($_POST['text'] ?? ''))); }
    if ($action === 'kb_big_finish') { try { $bid = kb_big_finish($wid, (int)($_POST['id'] ?? 0), (string)($_POST['method'] ?? 'big'), $repId, $repKeep); } catch (Throwable $e) { $json(['ok' => false, 'error' => $kbErr($e, 'big finish')]); } log_activity($repId ? 'kb.file_reread' : 'kb.file', (string)$bid); $bq = db()->prepare('SELECT body FROM kb_chunks WHERE file_id = ? AND workspace_id = ? ORDER BY id LIMIT 300'); $bq->execute([$bid, $wid]); $json(['ok' => true, 'id' => $bid, 'note' => kb_phone_note(implode("\n", $bq->fetchAll(PDO::FETCH_COLUMN)))]); }
    if (in_array($action, ['kb_file_toggle', 'kb_file_delete', 'kb_file_save'], true)) {
        $id = (int)($_POST['id'] ?? 0);
        $mm = db()->prepare('SELECT name, method FROM kb_files WHERE id = ? AND workspace_id = ?'); $mm->execute([$id, $wid]); $fx = $mm->fetch(); if (!$fx) $json(['ok' => false, 'error' => t('الملف غير موجود.')], 404); if ($fx['method'] === 'auto_brief') $json(['ok' => false, 'error' => t('هذا الملف مرجع تلقائي للذكاء الاصطناعي ويتحدّث وحده؛ لا يمكن تعديله.')], 403);
        if ($action === 'kb_file_delete') { log_activity('kb.file_delete', (string)$fx['name']); db()->prepare("DELETE FROM kb_files WHERE id = ? AND workspace_id = ?")->execute([$id, $wid]); db()->prepare("DELETE FROM kb_chunks WHERE file_id = ? AND workspace_id = ?")->execute([$id, $wid]); kb_orig_del($wid, $id); }
        elseif ($action === 'kb_file_save') {
            $nc = (string)($_POST['content'] ?? ''); if (mb_strlen($nc) > 4000000) $json(['ok' => false, 'error' => t('النص أطول من 4 ملايين حرف، فلم يُحفظ شيء وبقي الملف كما كان. قسّمه إلى ملفات أصغر.')], 422);
            try { kb_file_set_text($wid, $id, $nc); } catch (Throwable $e) { $json(['ok' => false, 'error' => $kbErr($e, 'file save')], 500); } // يعيد تجزئة الملف المجزّأ في معاملة واحدة
            log_activity('kb.file_edit', (string)$fx['name']);
        }
        else { $on = ($_POST['on'] ?? '') === '1' ? 1 : 0; db()->prepare("UPDATE kb_files SET enabled = ? WHERE id = ? AND workspace_id = ?")->execute([$on, $id, $wid]); log_activity($on ? 'kb.file_on' : 'kb.file_off', (string)$fx['name']); }
        $json(['ok' => true]);
    }

    // ملء قسم بالذكاء الاصطناعي من الملفات والأقسام التانية وبيانات الحساب. بيرجع اقتراح، مش بيحفظ.
    if ($action === 'kb_fill') {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // الأجزاء تُطلب بالتوازي: لا ينتظر أحدها قفل الجلسة حتى تنتهي مهلة الخادم
        $sec = (string)($_POST['section'] ?? '');
        if (!isset($schema[$sec])) $json(['error' => t('طلب غير صحيح.')], 400);
        if (!can('ai.use')) $json(['error' => t('استخدام الذكاء الاصطناعي غير متاح لدورك.')], 403);
        if (!ai_connection()) $json(['error' => t('اربط مزود ذكاء اصطناعي الأول من صفحة التكاملات (OpenRouter أو Anthropic أو OpenAI أو Gemini).')], 422);
        $aiCap('kb:fill', 400);
        $type = $schema[$sec]['type'];
        $lang = lang() === 'ar' ? 'Modern Standard Arabic (العربية الفصحى المبسطة), never colloquial dialect' : 'English';
        $shape = [
            'text' => '{"text":"..."}',
            'rows' => $sec === 'faq' ? '{"rows":[{"q":"<customer question>","a":"<approved answer>"}]}' : ($sec === 'pos_offers' ? '{"rows":[{"offer":"<exact offering name>","audience":"<who buys it>","problem":"<their need>","frame":"<category + competitor types>","pod":"<point of difference>","rtb":"<proof>"}]}' : '{"rows":[{"name":"<exact product/service name>","price":"<price only if written in the sources, else empty>","details":"<one short line>","scope":"<the business scope/category this item belongs to, short, in the language of the sources; Other if unclear>"}]}'),
            'list' => '{"text":"one item per line"}',
            'tone' => '{"langs":[' . implode('|', array_map(function ($k) { return '"' . $k . '"'; }, array_keys(kb_lang_options()))) . '],"style":[' . implode('|', array_map(function ($k) { return '"' . $k . '"'; }, array_keys(kb_tone_options()))) . '],"dialect":"' . implode('|', array_keys(kb_dialect_options())) . '","emoji":"none|light|normal","notes":"..."}',
            'antihype' => '{"rules":[' . implode('|', array_map(function ($k) { return '"' . $k . '"'; }, array_keys(kb_antihype_rules()))) . '],"words":"comma separated banned words"}',
            'visual' => '{"colors":"...","style":"..."}',
            'escalation' => '{"triggers":[' . implode('|', array_map(function ($k) { return '"' . $k . '"'; }, array_keys(kb_trigger_options()))) . '],"keywords":"comma separated","message":"short polite hand-off message to the customer"}',
            'fields' => '',
        ][$type];
        // fields: المفتاح = اسم الخانة، والقيمة = وصف اللي المفروض يتكتب (مش نص فاضي، عشان الموديل مايرجّعش النموذج فاضي زي ما هو)
        if ($type === 'fields') $shape = json_encode(array_map(function ($f) { return '<' . $f[0] . (($f[2] ?? '') !== '' ? ' - ' . mb_substr((string)$f[2], 0, 80) : '') . '>'; }, array_filter($schema[$sec]['fields'], function ($f) { return $f[1] !== 'media'; })), JSON_UNESCAPED_UNICODE) . ' (exactly these keys; replace every <...> with real content written for this company; use an empty string only for a hard fact that is truly unknown)';
        $guide = [
            'contact' => 'Contact channels. Copy ONLY exact website, emails, phone/WhatsApp numbers, map links and social links found in the sources (account data included). Never invent or guess any of them; leave the field empty if unknown.',
            'hours' => 'Working hours per day. ONLY times written in the sources; never guess. Leave a day empty if unknown. Use one format: 10:00 - 22:00, or مغلق.',
            'company' => 'Describe the company like a professional profile: what it sells, its value, location/branches, hours, payment and delivery. Hard facts only from the sources; placeholders for missing ones.',
            'services' => 'Extract EVERY product, service, package and plan mentioned anywhere in the DOCUMENTS (catalogues, company profile, price lists), the other sections and the account data. Read the whole documents; do not stop at the first few. Use the exact names as written; put a short concrete description in "details" (what it is, for whom, what is included). PRICES: copy a price ONLY if it is written in the sources, exactly as written. If not written, leave "price" as an empty string. Never suggest, estimate, round or use a placeholder for prices.',
            'faq' => 'Write 8-15 FAQs. Prefer questions customers actually asked in the recent messages, then the questions customers of this kind of business usually ask. Answer from the sources; where a hard fact is missing use a placeholder instead of guessing.',
            'tone' => 'Infer the tone from how the company writes its posts and replies.',
            'audience' => 'Positioning step 1. Write two short labelled parts: the precise TARGET AUDIENCE (who, age, place, situation) and the PROBLEM/NEED that makes them look for a solution. Base it on posts, messages, documents and the business type; be specific, not generic.',
            'pos_offers' => 'Per-offering positioning. One row per product/service from the SERVICES section and documents (use the exact offering name). For each: the specific target audience of THAT offering, their problem/need, the category it competes in with competitor types, its point of difference, and reasons to believe (only proof found in the sources; otherwise suggest proof to collect, marked as a suggestion). Different offerings usually have different audiences: do not copy the same audience to every row unless it is truly the same.',
            'frame_ref' => 'Positioning step 2 (frame of reference). category = the CATEGORY the customer puts this business in (one line); competitors = competitors or competitor types in that same category, one per line.',
            'pod' => 'Positioning step 3 (point of difference). State the 1-3 most important, customer-relevant differences versus competitors in the same category. Only differences the sources support; mark expert suggestions.',
            'rtb' => 'Positioning step 4 (reasons to believe). List concrete proof that makes the point of difference credible: facts, numbers, certifications, experience, guarantees, reviews - ONLY those found in the sources; never invent numbers or testimonials. If proof is missing, suggest what proof to collect, marked as a suggestion.',
            'focus' => 'Suggest what to promote now, based on the best-performing posts and the services.',
            'never_say' => 'Suggest things the AI must never say for this kind of business: unlisted prices, delivery promises, competitor talk, medical/legal claims, etc. 5-10 lines.',
            'anti_hype' => 'Choose suitable anti-hype rules and suggest banned hype words in the company language.',
            'visual_style' => 'Infer brand colors and image style from documents/posts if mentioned; otherwise suggest a fitting style and say so in "style".',
            'escalation' => 'Choose sensible hand-off triggers for this business, instant hand-off keywords in the customer language (incl. dialect), and a short polite hand-off message.',
        ][$sec] ?? '';
        // المصادر تُجمع عند الحاجة فقط: خطوات الكتالوج الطويل ترسل جزءها وحده ولا تحتاجها
        $mkFiles = function () use ($wid) { $files = '';
        try {
            $st = db()->prepare("SELECT name, content FROM kb_files WHERE workspace_id = ? AND enabled = 1 ORDER BY id");
            $st->execute([$wid]);
            $all = $st->fetchAll(); $per = max(6000, intdiv(45000, max(1, count($all))));
            foreach ($all as $f) { $files .= "\n### " . $f['name'] . "\n" . mb_substr((string)$f['content'], 0, $per); if (mb_strlen($files) > 45000) break; }
        } catch (Throwable $e) {}
        return $files; };
        $cur = kb_get($wid)[$sec] ?? []; $userTxt = null;
        $update = ($_POST['mode'] ?? '') === 'update' && kb_filled($cur, $type); // rewrite/fill: من الأول
        if ($update) $guide .= ' UPDATE MODE: the CURRENT CONTENT below was written by the owner. Keep everything that is still correct (do not remove the owner\'s entries unless the sources clearly contradict them), add what is missing from the sources, fix contradictions, and improve clarity. Return the full updated section.';
        $sys = "You fill one section of a company's knowledge base. You are four experts at once: a senior marketing strategist (positioning, audience, messaging), a professional brand consultant for this industry, a sales psychology expert (buyer motivations, pains and desires, objections and how to handle them, trust triggers, social proof, decision barriers - ethical persuasion only, no manipulation, fake scarcity or pressure), and an expert prompt engineer. Apply the sales-psychology lens wherever relevant: audience pains and desires, objections, the difference that matters to the buyer, the proof that builds trust, FAQ answers that remove doubts, and hand-off moments."
            . " This text will be fed back to other AI models as context for replies, posts, ads and strategy, so write it the way an AI uses best: clear, specific, unambiguous and dense."
            . " STYLE: short labelled lines or bullets; one fact per line; concrete nouns and numbers over adjectives; consistent terms (same name for the same thing everywhere); no filler, no slogans, no hype, no repetition of other sections; state rules as direct instructions (\"Do X\" / \"Never Y\") where the section is about behaviour."
            . " Section: \"" . $schema[$sec]['label'] . "\". " . $guide
            . " Act as a senior expert consultant for this kind of business. Use EVERYTHING you know from the SOURCES (documents, the other knowledge-base sections, posts, messages, metrics) and connect the dots."
            . " Where the sources are silent, propose what a seasoned professional would recommend for this specific business and market, so the section is complete and useful."
            . " PRICES ARE ABSOLUTE: never suggest, estimate, compare or invent any price, fee, cost or discount anywhere (including FAQ answers); mention a price only if it is written in the sources, copied exactly. HARD LIMITS: never invent hard facts the business would be held to: prices, phone numbers, addresses, opening hours, delivery times, discounts, guarantees or legal/medical claims. If such a fact is missing, leave it empty or write it as a placeholder like [أضف السعر] / [add price]."
            . " Mark professional assumptions (not from the sources) with \"(" . (lang() === 'ar' ? 'اقتراح' : 'suggested') . ")\" at the end of that line. Write in $lang (keep product names as written)."
            . " Return ONLY valid JSON in exactly this shape (no markdown, no comments; use \\n for line breaks inside strings): " . $shape;
        $user = function () use (&$userTxt, $update, $cur, $wid, $mkFiles) { if ($userTxt !== null) return $userTxt; $files = $mkFiles(); return $userTxt = ($update ? "CURRENT CONTENT OF THIS SECTION (JSON):\n" . json_encode($cur, JSON_UNESCAPED_UNICODE) . "\n\n" : '') . "SOURCES\n\n## EXISTING KNOWLEDGE BASE\n" . (kb_compile($wid) ?: '-') . "\n\n## DOCUMENTS" . ($files ?: "\n-") . "\n\n## ACCOUNT DATA (posts, messages, metrics)\n" . assistant_context(true); };
        try {
            // طلب واحد للموديل بنفس محاولات الإصلاح (نموذج فاضي، أو JSON مقطوع)
            $cost = 0.0; $part = false;
            $ask = function (string $sysX) use ($user, $type, $schema, $sec, &$cost) {
                $msgs = [['role' => 'system', 'content' => $sysX], ['role' => 'user', 'content' => mb_substr($user(), 0, 75000)]];
                $r = ai_chat($msgs, 6000, 'analyze'); $cost += (float)($r['cost'] ?? 0);
                $d = kb_fill_norm(kb_parse_json((string)$r['text']), $type, $schema[$sec], $sec);
                if (is_array($d) && !kb_fill_has($d)) { // رجّع النموذج فاضي: نطلب تاني بوضوح
                    $msgs[] = ['role' => 'assistant', 'content' => mb_substr((string)$r['text'], 0, 4000)];
                    $msgs[] = ['role' => 'user', 'content' => 'You returned the template with empty values. Fill every field with real, specific content for THIS company from the sources (and professional suggestions marked as such where the sources are silent). Reply with ONLY the JSON.'];
                    $r = ai_chat($msgs, 6000, 'analyze'); $cost += (float)($r['cost'] ?? 0); $d = kb_fill_norm(kb_parse_json((string)$r['text']), $type, $schema[$sec], $sec);
                }
                if (!is_array($d)) { // محاولة تانية: نطلب JSON سليم بس
                    $msgs[] = ['role' => 'assistant', 'content' => mb_substr((string)$r['text'], 0, 6000)];
                    $msgs[] = ['role' => 'user', 'content' => 'Your reply was cut off or was not valid JSON. Reply again with ONLY a complete JSON object in the exact shape requested. Be more concise (shorter values) so it fits.'];
                    $r = ai_chat($msgs, 6000, 'analyze'); $cost += (float)($r['cost'] ?? 0); $d = kb_fill_norm(kb_parse_json((string)$r['text']), $type, $schema[$sec], $sec);
                }
                return [$d, $r];
            };
            $key = $sec === 'pos_offers' ? 'offer' : ($sec === 'faq' ? 'q' : 'name');
            // ---- القوائم الطويلة (كتالوج +1000 منتج): الشغل بيتقسم خطوات، والمتصفح بيطلب الخطوة اللي بعدها ----
            $step = isset($_POST['step']) ? max(0, (int)$_POST['step']) : -1;
            // طلب جزء واحد بس (من غير "رجّع فاضي؟ اطلب تاني": جزء من غير منتجات ممكن يبقى فاضي فعلًا)
            $askPart = function (string $sysX, string $userX) use ($type, $schema, $sec, &$cost) {
                $msgs = [['role' => 'system', 'content' => $sysX], ['role' => 'user', 'content' => mb_substr($userX, 0, 40000)]];
                $r = ai_chat($msgs, 6000, 'analyze'); $cost += (float)($r['cost'] ?? 0);
                $d = kb_fill_norm(kb_parse_json((string)$r['text']), $type, $schema[$sec], $sec);
                if (!is_array($d)) {
                    $msgs[] = ['role' => 'assistant', 'content' => mb_substr((string)$r['text'], 0, 6000)];
                    $msgs[] = ['role' => 'user', 'content' => 'Your reply was cut off or was not valid JSON. Reply again with ONLY a complete JSON object in the exact shape requested. Keep each value short so it fits.'];
                    $r = ai_chat($msgs, 6000, 'analyze'); $cost += (float)($r['cost'] ?? 0); $d = kb_fill_norm(kb_parse_json((string)$r['text']), $type, $schema[$sec], $sec);
                }
                return [is_array($d) ? $d : ['rows' => []], $r];
            };
            // التحقق من الأسعار بيبقى ضد الجزء اللي المنتجات اتطلعت منه (مش ضد المصادر المقصوصة على 45 ألف حرف)
            $stepOut = function (array $rows, int $step, int $total, $r, string $src = '') use ($json, &$cost, $type, $schema, $sec, $user) {
                $d = kb_norm_rows(['rows' => $rows], array_keys($schema[$sec]['cols']));
                $d = kb_strip_unsourced_prices($d, $src !== '' ? $src : $user());
                $json(['ok' => true, 'data' => $d, 'step' => $step, 'total' => $total, 'meta' => (string)($r['model'] ?? '') . ($cost > 0 ? ' · $' . rtrim(rtrim(number_format($cost, 5), '0'), '.') : '')]);
            };
            if ($step >= 0 && $sec === 'services') {
                // المستندات كاملة (من غير حد 45 ألف حرف) مقسومة أجزاء ~9000 حرف على حدود السطور
                // التقسيم مرة واحدة في الخطوة الأولى، وبقية الخطوات تقرؤه جاهزًا من ملف مؤقت خاص بالمستخدم (ساعة كحد أقصى)
                $pf = sys_get_temp_dir() . '/kbparts_' . substr(hash('sha256', ROOT_DIR . '|' . $wid . '|' . (int)(current_user()['id'] ?? 0) . '|' . session_id()), 0, 32);
                $parts = $step > 0 && is_file($pf) && filemtime($pf) > time() - 3600 ? json_decode((string)@file_get_contents($pf), true) : null;
                if (!is_array($parts)) {
                $docs = ''; $st = db()->prepare("SELECT name, content FROM kb_files WHERE workspace_id = ? AND enabled = 1 ORDER BY id"); $st->execute([$wid]);
                foreach ($st->fetchAll() as $f) $docs .= "\n### " . $f['name'] . "\n" . (string)$f['content'];
                $parts = []; $cur2 = '';
                foreach (preg_split('/\R/u', $docs) as $ln) { if (mb_strlen($cur2) + mb_strlen($ln) > 9000 && $cur2 !== '') { $parts[] = $cur2; $cur2 = ''; } $cur2 .= mb_substr($ln, 0, 9000) . "\n"; }
                if (trim($cur2) !== '') $parts[] = $cur2;
                // سقف للأجزاء: مستندات ضخمة (موقع مقروء بمليون حرف) كانت بتولّد +100 طلب ذكاء اصطناعي بالتسلسل = بطء شديد واستهلاك رصيد كبير. ندمج الأجزاء لحد 16 خطوة كحد أقصى.
                $MAXP = 16;
                if (count($parts) > $MAXP) { $grp = (int)ceil(count($parts) / $MAXP); $merged = []; for ($pi = 0; $pi < count($parts); $pi += $grp) $merged[] = implode("\n", array_slice($parts, $pi, $grp)); $parts = $merged; }
                if (count($parts) > 1 && @file_put_contents($pf, json_encode($parts, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX) !== false) @chmod($pf, 0600);
                }
                if ($step >= count($parts) - 1) @unlink($pf); // الخطوة الأخيرة
                if (count($parts) > 1) {
                    $i = min($step, count($parts) - 1);
                    [$dd, $r] = $askPart($sys . ' PART MODE: the documents are a long catalogue split into parts. Extract EVERY product, service, package and plan that appears in THIS PART only - do not skip any, do not add items from elsewhere. One row per item with its exact name as written; "details" under 20 words; "price" only if written next to the item in this part. If this part has no products, return {"rows":[]}.',
                        "DOCUMENT PART " . ($i + 1) . " of " . count($parts) . ":\n" . $parts[$i]);
                    $stepOut((array)($dd['rows'] ?? []), $i, count($parts), $r, $parts[$i]);
                }
                // مستند قصير: الطريقة العادية تحت
            }
            if ($step >= 0 && $sec === 'pos_offers') {
                $svc = []; foreach ((array)(kb_get($wid)['services']['rows'] ?? []) as $sr) { $n = trim((string)($sr['name'] ?? '')); if ($n !== '' && !isset($svc[mb_strtolower($n)])) $svc[mb_strtolower($n)] = $sr; }
                $svc = array_values($svc); $per = 10;
                if (count($svc) > 6) {
                    $total = (int)ceil(count($svc) / $per); $i = min($step, $total - 1); $chunk = array_slice($svc, $i * $per, $per);
                    $names = array_map(function ($x) { return trim((string)$x['name']); }, $chunk);
                    // سياق خفيف: ملخص الشركة + الخدمات دي بس (مش الكتالوج كله في كل طلب)
                    $ctx = "SOURCES\n" . mb_substr(kb_compile($wid, implode(' ', $names), true), 0, 12000) . "\n\n## THESE OFFERINGS\n" . implode("\n", array_map(function ($x) { return '- ' . trim((string)$x['name']) . (trim((string)($x['price'] ?? '')) !== '' ? ' - ' . trim((string)$x['price']) : '') . (trim((string)($x['details'] ?? '')) !== '' ? ': ' . trim((string)$x['details']) : ''); }, $chunk));
                    [$dd, $r] = $askPart($sys . ' ONLY these offerings, exactly one row each, using these exact names in "offer". Every field must be filled with specific content (mark expert suggestions): ' . json_encode($names, JSON_UNESCAPED_UNICODE) . '.', $ctx);
                    $stepOut((array)($dd['rows'] ?? []), $i, $total, $r, $ctx);
                }
            }
            $empty = function (array $row) use ($key) { foreach ($row as $k => $v) if ($k !== $key && $k !== 'price' && trim((string)$v) !== '') return false; return true; };
            if ($sec === 'pos_offers') {
                // تموضع كل خدمة: الخدمات كتير فبنطلبها على دفعات (6 في كل طلب) بالأسامي بالظبط، عشان الرد مايتقطعش والموديل مايملاش الأول بس
                $names = [];
                foreach ((array)(kb_get($wid)['services']['rows'] ?? []) as $sr) { $n = trim((string)($sr['name'] ?? '')); if ($n !== '') $names[mb_strtolower($n)] = $n; }
                foreach ((array)($cur['rows'] ?? []) as $cr) { $n = trim((string)($cr['offer'] ?? '')); if ($n !== '') $names[mb_strtolower($n)] = $names[mb_strtolower($n)] ?? $n; }
                $names = array_values($names);
                if (count($names) > 6) {
                    $all = []; $r = null;
                    foreach (array_chunk(array_slice($names, 0, 60), 6) as $chunk) {
                        try { [$dd, $r3] = $ask($sys . ' ONLY these offerings, exactly one row each, using these exact names in "offer": ' . json_encode($chunk, JSON_UNESCAPED_UNICODE) . '.'); $r = $r3; } catch (AiException $e) { if (!$all) throw $e; $part = true; break; } // ما اكتمل لا يضيع
                        foreach ((array)($dd['rows'] ?? []) as $row) if (is_array($row) && trim((string)($row['offer'] ?? '')) !== '') $all[mb_strtolower(trim((string)$row['offer']))] = $row;
                    }
                    // اللي رجع فاضي أو مارجعش خالص: طلب تاني ليهم بس
                    $miss = array_values(array_filter($names, function ($n) use ($all, $empty) { $k = mb_strtolower($n); return !isset($all[$k]) || $empty($all[$k]); }));
                    foreach ($part ? [] : array_chunk(array_slice($miss, 0, 18), 6) as $chunk) {
                        try { [$dd, $r2] = $ask($sys . ' ONLY these offerings, exactly one row each, using these exact names in "offer". Every field must be filled with specific content (mark expert suggestions): ' . json_encode($chunk, JSON_UNESCAPED_UNICODE) . '.'); } catch (AiException $e) { $part = true; break; }
                        if ($r2) $r = $r2;
                        foreach ((array)($dd['rows'] ?? []) as $row) if (is_array($row) && trim((string)($row['offer'] ?? '')) !== '' && !$empty($row)) $all[mb_strtolower(trim((string)$row['offer']))] = $row;
                    }
                    $d = ['rows' => array_values($all)];
                } else [$d, $r] = $ask($sys);
            } elseif ($sec === 'services') {
                // الخدمات: لو القايمة طويلة الرد ممكن يتقطع، فبنطلب "كمّل" لحد 3 مرات
                [$d, $r] = $ask($sys);
                for ($i = 0; $i < 3 && is_array($d) && count((array)($d['rows'] ?? [])) >= 12; $i++) {
                    $have = array_map(function ($x) { return (string)($x['name'] ?? ''); }, (array)$d['rows']);
                    try { [$more, $r2] = $ask($sys . ' CONTINUE: these items are already listed, do NOT repeat them; return ONLY the remaining products/services from the sources (empty rows array if none): ' . json_encode(array_slice($have, 0, 120), JSON_UNESCAPED_UNICODE)); } catch (AiException $e) { $part = true; break; }
                    $seenN = array_flip(array_map('mb_strtolower', $have)); $added = 0;
                    foreach ((array)($more['rows'] ?? []) as $row) { $n = mb_strtolower(trim((string)($row['name'] ?? ''))); if ($n !== '' && !isset($seenN[$n])) { $d['rows'][] = $row; $seenN[$n] = 1; $added++; } }
                    if (!$added) break;
                }
            } else [$d, $r] = $ask($sys);
            if (is_array($d) && $type === 'rows') $d = kb_norm_rows($d, array_keys($schema[$sec]['cols']));
            if (is_array($d)) { $d = kb_strip_unsourced_prices($d, $user()); if (in_array($sec, ['contact', 'hours'], true)) $d = kb_strip_unsourced_facts($d, $user()); }
            if (!is_array($d) && in_array($type, ['text', 'list'], true) && trim((string)$r['text']) !== '') $d = kb_strip_unsourced_prices(['text' => trim(preg_replace('/^```\w*|```$/m', '', (string)$r['text']))], $user());
        } catch (Throwable $e) {
            $json(['error' => $kbErr($e, 'fill ' . ($sec ?? ''))], 502);
        }
        if (is_array($d) && !kb_fill_has($d)) $json(['error' => t('الموديل رجّع الخانات فاضية. غالبًا الموديل ضعيف على المهمة دي: جرّب موديل أقوى لمهمة "التحليل والتلخيص" من صفحة الذكاء الاصطناعي، أو ارفع ملفات عن الشركة الأول.') . ' (' . ($r['model'] ?? '') . ')'], 502);
        if (!is_array($d)) $json(['error' => t('الموديل لم يرجع اقتراحًا مفهومًا. جرّب مرة أخرى أو موديلًا أقوى.') . ' (' . ($r['model'] ?? '') . (trim((string)($r['text'] ?? '')) === '' ? ' · ' . t('رد فارغ') : '') . ')'], 502);
        $log = $r['model'] . ($cost > 0 ? ' · $' . rtrim(rtrim(number_format($cost, 5), '0'), '.') : '');
        $json(['ok' => true, 'data' => $d, 'meta' => $log . ($part ? ' · ' . t('اكتمل جزء من القائمة فقط. احفظه، ثم أعد التعبئة لإكمال الباقي.') : ''), 'mode' => $update ? 'update' : 'fill']);
    }

    if ($action === 'kb_test') {
        if (!can('ai.use')) $json(['error' => t('استخدام الذكاء الاصطناعي غير متاح لدورك.')], 403);
        $msg = $str($_POST['message'] ?? '', 2000);
        if ($msg === '') $json(['error' => t('اكتب رسالة العميل أولًا.')], 422);
        if (!ai_connection()) $json(['error' => t('اربط مزود ذكاء اصطناعي الأول من صفحة التكاملات (OpenRouter أو Anthropic أو OpenAI أو Gemini).')], 422);
        $aiCap('kb:test', 60);
        try {
            $GLOBALS['__kb_trace_on'] = 1; unset($GLOBALS['__kb_trace']);
            $d = kb_decide($wid, $msg, ($_POST['channel'] ?? '') === 'comment' ? 'comment' : 'message');
            // كلمة تحويل محددة: لم يُستدعَ الذكاء ولم تُقرأ قاعدة المعرفة
            $json($d + ['ok' => true, 'asked' => $d['model'] !== ''] + ($d['model'] !== '' ? kbs_view($GLOBALS['__kb_trace'] ?? [], $msg, $d['action'] === 'handoff' ? '' : $d['reply'], $schema) : []));
        } catch (Throwable $e) {
            $json(['error' => $kbErr($e, 'test')], 502);
        }
    }
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $json(['error' => t('الملف أكبر من المسموح على السيرفر (%s ميجا) ومش قادر أقرا نصه في المتصفح. صغّر الملف أو قسّمه.', (string)round(kb_upload_limit() / 1048576, 1))], 413);
    $json(['error' => t('طلب غير صحيح.')], 400);
}

// تحميل قاعدة المعرفة كملف (Markdown لـ Claude / ChatGPT، أو JSON)
if (isset($_GET['export'])) {
    if (!$canEdit && empty($_GET['nofiles'])) { http_response_code(403); exit(t('التصدير الكامل مع نصوص الملفات متاح لمن يملك تعديل قاعدة المعرفة.')); }
    if (!in_array($_GET['export'], ['md', 'json'], true)) { http_response_code(400); exit(t('صيغة التصدير غير معروفة. المتاح: md وjson.')); }
    $fmt = $_GET['export'];
    $slug = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', (string)(ws('name') ?? '')), '-'); $fn = 'knowledge-base-' . ($slug !== '' ? $slug . '-' : '') . date('Y-m-d') . '.' . $fmt;
    header('Content-Type: ' . ($fmt === 'json' ? 'application/json' : 'text/markdown') . '; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $fn . '"');
    log_activity('kb.export', $fmt);
    echo kb_export($wid, $fmt, empty($_GET['nofiles']));
    exit;
}
$kb = kb_get($wid);
// أحدث 50 ملفًا والبقية بزر «عرض المزيد»؛ وطول المحتوى يُحسب فقط لملفات قديمة لم يُسجَّل عدد أحرفها
$fn = db()->prepare('SELECT COUNT(*) FROM kb_files WHERE workspace_id = ?'); $fn->execute([$wid]); $fileN = (int)$fn->fetchColumn();
$fSel = "SELECT id, name, size, method, enabled, IF(chars > 0, chars, CHAR_LENGTH(content)) chars, read_state, read_done, read_total, read_fp, " . ($canEdit ? "''" : 'LEFT(content, 600)') . " preview, created_at FROM kb_files WHERE workspace_id = ? AND method ";
$fPage = function (int $off, string $q = '') use ($fSel, $wid): array {
    $lk = '%' . addcslashes($q, '%_\\') . '%'; $st = db()->prepare($fSel . "<> 'auto_brief'" . ($q !== '' ? ' AND name LIKE ?' : '') . ' ORDER BY id DESC LIMIT 51 OFFSET ' . max(0, $off)); $st->execute($q !== '' ? [$wid, $lk] : [$wid]); $r = $st->fetchAll();
    if (!$off) { $b = db()->prepare($fSel . "= 'auto_brief' LIMIT 1"); $b->execute([$wid]); if ($q === '' && ($x = $b->fetch())) array_unshift($r, $x); }
    // الموقع نفسه مقروء مرتين (كان الاسم يتبع لغة الواجهة): الأحدث يبقى والأقدم يُعلَّم
    $sq = db()->prepare("SELECT id, name FROM kb_files WHERE workspace_id = ? AND method = 'site' ORDER BY id DESC"); $sq->execute([$wid]); $seen = $dup = [];
    foreach ($sq->fetchAll() as $f) if (($h = kbc_host_of((string)$f['name'])) !== '') { if (isset($seen[$h])) $dup[(int)$f['id']] = 1; else $seen[$h] = 1; }
    foreach ($r as $i => $f) if (isset($dup[(int)$f['id']])) $r[$i]['dup'] = 1;
    $own = count(array_filter($r, function ($f) { return $f['method'] !== 'auto_brief'; })); if ($own > 50) array_pop($r);
    return [$r, $own > 50];
};

if (function_exists('cpl_brief_refresh_if_stale') && $canEdit && time() - (int)($_SESSION['kb_maint_' . $wid] ?? 0) > 600) { $_SESSION['kb_maint_' . $wid] = time(); try { cpl_brief_refresh_if_stale($wid); } catch (Throwable $e) {} db()->prepare("UPDATE kb_files SET enabled = 1 WHERE workspace_id = ? AND method = 'auto_brief' AND enabled <> 1")->execute([$wid]); $fn->execute([$wid]); $fileN = (int)$fn->fetchColumn(); }
if (($_GET['ajax'] ?? '') === 'files') {
    [$fr, $fMore] = $fPage(max(0, (int)($_GET['off'] ?? 0)), mb_substr(trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : ''), 0, 100));
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode(['ok' => true, 'more' => $fMore, 'html' => implode('', array_map(function ($f) use ($canEdit) { return kb_file_row($f, $canEdit); }, $fr))], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
[$files, $fMore] = $fPage(0);
$revs = []; $rq = db()->prepare('SELECT section, data FROM kb_sections WHERE workspace_id = ?'); $rq->execute([$wid]); foreach ($rq->fetchAll() as $rr) $revs[$rr['section']] = kb_rev($rr['data']);
$asks = $canEdit ? kbq_open($wid) : []; $revw = kbr_state($wid); $dueN = count(array_filter($revw, function ($x) { return $x['due']; }));
// صفوف الخدمات والأسئلة وبطاقات المنتجات: تُرسم داخل الصفحة، أو وحدها عند فتح قسم كبير
$kbRows = function (string $k, array $s, array $rows) use ($canEdit): string {
    $dis = $canEdit ? '' : 'disabled'; ob_start();
    if ($k === 'services') {
        $oth = t('أخرى'); $grp = [];
        foreach ($rows as $ri => $r) { $r['__i'] = $ri; $sc = trim((string)($r['scope'] ?? '')); $grp[$sc !== '' ? $sc : $oth][] = $r; }
        if (isset($grp[$oth])) { $o = $grp[$oth]; unset($grp[$oth]); $grp[$oth] = $o; }
        if (!$grp) $grp[$oth] = [[]]; ?>
                <?php foreach ($grp as $sc => $rs): ?>
                <section class="kb-scope">
                  <header class="kb-sc-h"><span class="kb-sc-ic"><?= ui_icon('layers', 'w-4 h-4') ?></span><input class="kb-sc-name" maxlength="2000" aria-label="<?= e(t('اسم النطاق')) ?>" value="<?= e($sc) ?>" placeholder="<?= e(t('اسم النطاق')) ?>" dir="auto" <?= $dis ?>><span class="kb-sc-n"><?= count(array_filter($rs, function ($x) { return trim((string)($x['name'] ?? '')) !== ''; })) ?></span>
                    <?php if ($canEdit): ?><button type="button" class="kb-sc-del" title="<?= e(t('حذف النطاق وخدماته')) ?>" aria-label="<?= e(t('حذف النطاق وخدماته')) ?>"><?= ui_icon('trash', 'w-4 h-4') ?></button><?php endif; ?></header>
                  <div class="kb-rows space-y-2">
                    <?php foreach ($rs as $r): ?>
                      <div class="kb-row kb-svc" data-i="<?= $r['__i'] ?? '' ?>">
                        <input maxlength="2000" data-col="name" aria-label="<?= e(t('الاسم')) ?>" class="input !mt-0 text-sm font-semibold" placeholder="<?= e(t('الاسم')) ?>" value="<?= e($r['name'] ?? '') ?>" <?= $dis ?>>
                        <input maxlength="2000" data-col="price" aria-label="<?= e(t('السعر')) ?>" class="input !mt-0 text-sm" placeholder="<?= e(t('السعر')) ?>" value="<?= e($r['price'] ?? '') ?>" <?= $dis ?>>
                        <textarea maxlength="2000" data-col="details" aria-label="<?= e(t('وصف مختصر للخدمة')) ?>" rows="2" class="input !mt-0 text-sm kb-svc-d" placeholder="<?= e(t('وصف مختصر للخدمة')) ?>" <?= $dis ?>><?= e($r['details'] ?? '') ?></textarea>
                        <input type="hidden" data-col="scope" value="<?= e($sc) ?>">
                        <?php if ($canEdit): ?><button type="button" class="kb-del kb-svc-x" title="<?= e(t('حذف')) ?>" aria-label="<?= e(t('حذف')) ?>"><?= ui_icon('trash', 'w-4 h-4') ?></button><?php endif; ?>
                      </div>
                    <?php endforeach; ?>
                  </div>
                  <?php if ($canEdit): ?><button type="button" class="kb-add btn-ghost !py-1.5 !text-xs">+ <?= e(t('خدمة جديدة')) ?></button><?php endif; ?>
                </section>
                <?php endforeach; ?>
    <?php } else { if (!$rows) $rows = [[]]; ?>
                <?php foreach ($rows as $i => $r): ?>
                  <div data-i="<?= $r ? $i : '' ?>" class="kb-row grid gap-2 <?= $k === 'faq' ? 'sm:grid-cols-[1fr_1.4fr_auto]' : ($k === 'pos_offers' ? 'sm:grid-cols-2 relative pe-11 !p-3 bg-ink-50/40' : 'sm:grid-cols-[1fr_8rem_1.4fr_auto]') ?> items-start rounded-xl border border-ink-200 p-2">
                    <?php foreach ($s['cols'] as $ck => $cl): ?>
                      <?php if ($k === 'pos_offers'): ?><label class="block <?= in_array($ck, ['offer', 'rtb'], true) ? 'sm:col-span-2' : '' ?>"><span class="text-[11px] font-medium text-ink-500"><?= e($cl) ?></span><?php if ($ck === 'offer'): ?><input maxlength="2000" data-col="offer" list="kb-offers" class="input !mt-1 text-sm font-semibold" placeholder="<?= e(t('اختار من الخدمات أو اكتب اسم')) ?>" value="<?= e($r[$ck] ?? '') ?>" <?= $dis ?>><?php else: ?><textarea maxlength="2000" data-col="<?= $ck ?>" rows="2" class="input !mt-1 text-sm" <?= $dis ?>><?= e($r[$ck] ?? '') ?></textarea><?php endif; ?></label>
                      <?php elseif ($ck === 'details' || $ck === 'a'): ?><textarea maxlength="2000" data-col="<?= $ck ?>" aria-label="<?= e($cl) ?>" rows="1" class="input !mt-0 text-sm" placeholder="<?= e($cl) ?>" <?= $dis ?>><?= e($r[$ck] ?? '') ?></textarea>
                      <?php else: ?><input maxlength="2000" data-col="<?= $ck ?>" aria-label="<?= e($cl) ?>" class="input !mt-0 text-sm" placeholder="<?= e($cl) ?>" value="<?= e($r[$ck] ?? '') ?>" <?= $dis ?>><?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($canEdit): ?><button type="button" class="kb-del <?= $k === 'pos_offers' ? 'absolute top-2 end-2 ' : '' ?>p-2 rounded-lg text-ink-400 hover:text-red-600 hover:bg-red-50" title="<?= e(t('حذف')) ?>" aria-label="<?= e(t('حذف')) ?>"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg></button><?php endif; ?>
                  </div>
                <?php endforeach; ?>
    <?php }
    return (string)ob_get_clean();
};
// قسم فيه أكثر من 50 صفًا لا يُرسل مع الصفحة: يُجلب عند فتحه. الخدمات وبطاقاتها مرتبطتان، فتُجلبان معًا
$coldN = []; foreach ($schema as $k => $s) if ($s['type'] === 'rows' && ($n = count((array)($kb[$k]['rows'] ?? []))) > 50) $coldN[$k] = $n;
if (isset($schema['services'], $schema['pos_offers']) && (isset($coldN['services']) || isset($coldN['pos_offers']))) foreach (['services', 'pos_offers'] as $k) $coldN[$k] = count((array)($kb[$k]['rows'] ?? []));
if (($_GET['ajax'] ?? '') === 'rows') {
    $k = is_string($_GET['k'] ?? null) ? $_GET['k'] : ''; $o = [];
    foreach (in_array($k, ['services', 'pos_offers'], true) ? ['services', 'pos_offers'] : [$k] as $x) if (($schema[$x]['type'] ?? '') === 'rows') $o[$x] = ['rev' => $revs[$x] ?? '', 'html' => $kbRows($x, $schema[$x], (array)($kb[$x]['rows'] ?? []))];
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($o ? ['ok' => true, 'sec' => $o] : ['error' => t('القسم غير موجود.')], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
render(t('قاعدة المعرفة'), 'knowledge', function () use ($kbRows, $coldN, $wid, $asks, $revw, $dueN, $schema, $kb, $files, $fileN, $fMore, $canEdit, $revs) {
    $filled = 0; foreach ($schema as $k => $s) if (kb_filled($kb[$k] ?? [], $s['type'])) $filled++;
    $total = count($schema) + 1; $done = $filled + ($files ? 1 : 0);
    $ico = function ($d) { return '<svg class="w-[18px] h-[18px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="' . $d . '"/></svg>'; };
    $icons = ['care' => 'M9 5H6a1 1 0 00-1 1v14a1 1 0 001 1h12a1 1 0 001-1V6a1 1 0 00-1-1h-3M9 4h6v3H9zM9 14l2 2 4-4', 'files' => 'M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6', 'company' => 'M4 21V5a1 1 0 011-1h9a1 1 0 011 1v16M15 9h4a1 1 0 011 1v11M3 21h18M8 8h3M8 12h3M8 16h3',
        'services' => 'M12 3l8 4.5v9L12 21l-8-4.5v-9zM4 7.5l8 4.5 8-4.5M12 12v9', 'faq' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM9.5 9.5a2.5 2.5 0 114 2c-.9.6-1.5 1-1.5 2M12 17h.01',
        'tone' => 'M4 5h16v11H9l-5 4zM8 9h8M8 12h5', 'audience' => 'M9 11a4 4 0 100-8 4 4 0 000 8zM2 21v-1a6 6 0 0112 0v1M16 3.5a4 4 0 010 7.5M22 21v-1a6 6 0 00-4-5.6',
        'focus' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 17a5 5 0 100-10 5 5 0 000 10zM12 13a1 1 0 100-2 1 1 0 000 2z', 'never_say' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM5.6 5.6l12.8 12.8',
        'anti_hype' => 'M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6zM9 12l2 2 4-4', 'visual_style' => 'M12 21a9 9 0 110-18c5 0 9 3.6 9 8a4 4 0 01-4 4h-2a2 2 0 00-1 3.7A2 2 0 0112 21zM7.5 11h.01M10.5 7.5h.01M15 7.5h.01',
        'escalation' => 'M16 3h5v5M21 3l-7 7M8 21H3v-5M3 21l7-7', 'pos_offers' => 'M4 6h16M4 12h10M4 18h7M17 15l2 2 3-4', 'contact' => 'M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z', 'hours' => 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2', 'frame_ref' => 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z', 'pod' => 'M12 3l2.5 5.5L20 9l-4 4 1 6-5-3-5 3 1-6-4-4 5.5-.5z', 'rtb' => 'M9 12l2 2 4-4M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z', 'test' => 'M7 4l12 8-12 8z'];
    $dis = $canEdit ? '' : 'disabled'; $pct = (int)round(100 * $done / $total);
    // ما ينقص مرتبًا بأثره في الردود؛ يظهر أول ثلاثة فقط
    $miss = []; foreach (array_unique(array_merge(['company', 'contact', 'services', 'faq', 'files', 'hours', 'escalation'], array_keys($schema))) as $mk) if ($mk === 'files' ? !$files : (isset($schema[$mk]) && !kb_filled($kb[$mk] ?? [], $schema[$mk]['type']))) $miss[$mk] = $mk === 'files' ? t('ملفات الشركة') : ($schema[$mk]['nav'] ?? $schema[$mk]['label']);
    ?>

    <div class="card kb-head p-5 mb-5 flex flex-wrap items-center gap-5">
      <div class="relative w-16 h-16 shrink-0" title="<?= e(t('%s من %s قسمًا فيه بيانات', (string)$done, (string)$total)) ?>">
        <svg viewBox="0 0 36 36" class="w-16 h-16 -rotate-90"><circle cx="18" cy="18" r="15.5" fill="none" stroke="rgb(var(--ink-200))" stroke-width="3.5"/><circle id="kb-ring" cx="18" cy="18" r="15.5" fill="none" stroke="rgb(var(--brand-600))" stroke-width="3.5" stroke-linecap="round" stroke-dasharray="<?= round(97.4 * $done / $total, 1) ?> 97.4" style="transition:stroke-dasharray .5s"/></svg>
        <div dir="ltr" class="absolute inset-0 flex items-center justify-center text-sm font-semibold text-ink-900"><span id="kb-done"><?= $pct ?></span>%</div>
      </div>
      <div class="flex-1 min-w-[240px]">
        <h2 class="text-lg font-semibold text-ink-900"><?= e(t('كل ما يعرفه الذكاء الاصطناعي عن شركتك')) ?></h2>
        <p class="text-sm text-ink-500 mt-0.5"><?= e(t('يُستخدم في كل الردود والمنشورات والتحليلات. كلما كان أكمل، كانت الردود أدق وأقل خطأ. الحفظ تلقائي.')) ?></p>
        <div id="kb-miss" class="kb-miss"<?= $miss ? '' : ' hidden' ?>><b><?= e(t('ما ينقصك:')) ?></b><?php foreach ($miss as $mk => $ml): ?><button type="button" data-kb-go="<?= e($mk) ?>" data-miss="<?= e($mk) ?>"><?= e($ml) ?></button><?php endforeach; ?></div>
      </div>
      <details class="relative" id="kb-exp">
        <summary class="btn-ghost list-none cursor-pointer"><?= ui_icon('download', 'w-4 h-4') ?> <span><?= e(t('تصدير كملف')) ?></span></summary>
        <div class="absolute start-0 sm:start-auto sm:end-0 z-30 mt-2 w-72 max-w-[calc(100vw-2rem)] rounded-2xl border border-ink-200 bg-white p-2 shadow-xl text-sm">
          <?php if ($canEdit): ?><a class="block rounded-xl px-3 py-2 hover:bg-ink-50" href="<?= e(url('knowledge', ['export' => 'md'])) ?>"><b class="block text-ink-900"><?= e(t('Markdown (موصى به)')) ?></b><span class="text-xs text-ink-500"><?= e(t('ارفعه في Claude Projects أو ChatGPT كملف معرفة.')) ?></span></a><?php endif; ?>
          <a class="block rounded-xl px-3 py-2 hover:bg-ink-50" href="<?= e(url('knowledge', ['export' => 'md', 'nofiles' => 1])) ?>"><b class="block text-ink-900"><?= e(t('Markdown مختصر')) ?></b><span class="text-xs text-ink-500"><?= e(t('بدون نصوص المستندات المرفوعة، مناسب للتعليمات المخصصة.')) ?></span></a>
          <?php if ($canEdit): ?><a class="block rounded-xl px-3 py-2 hover:bg-ink-50" href="<?= e(url('knowledge', ['export' => 'json'])) ?>"><b class="block text-ink-900">JSON</b><span class="text-xs text-ink-500"><?= e(t('للربط مع أنظمة أو أدوات أخرى.')) ?></span></a><?php endif; ?>
        </div>
      </details>
      <?php if ($canEdit): ?>
        <button type="button" id="kbs-open" class="<?= $pct < 40 ? 'btn-primary' : 'btn-ghost border border-ink-200' ?>"><?= ui_icon('link', 'w-4 h-4') ?> <span><?= e(t('املأ من موقعك')) ?></span></button>
        <button type="button" id="kb-ai-pick" class="btn-ghost" title="<?= e(t('يستهلك من رصيد الذكاء الاصطناعي، وتظهر التكلفة بعد التنفيذ.')) ?>"><?= ui_icon('spark', 'w-4 h-4 text-brand-600') ?> <span><?= e(t('املأ بالذكاء الاصطناعي')) ?></span></button>
      <?php endif; ?>
      <button type="button" data-kb-go="test" class="<?= $canEdit && $pct < 40 ? 'btn-ghost border border-ink-200' : 'btn-primary' ?>"><?= $ico($icons['test']) ?> <?= e(t('جرّب الرد')) ?></button>
      <?php if (!$canEdit): ?><p class="w-full text-xs text-amber-700"><?= e(t('عرض فقط. التعديل لمالك الشركة أو من لديه صلاحية تعديل قاعدة المعرفة.')) ?></p><?php endif; ?>
    </div>

    <?php if ($canEdit): ?>
    <dialog id="kbs" aria-labelledby="kbs-h" class="w-[min(760px,96vw)] max-h-[90vh] p-0 rounded-2xl border border-ink-200 bg-white shadow-2xl backdrop:bg-ink-900/40">
      <div class="flex items-center gap-2 px-5 border-b border-ink-200"><b id="kbs-h" class="flex-1 inline-flex items-center gap-2"><?= ui_icon('link', 'w-4 h-4 text-brand-600') ?><?= e(t('املأ ملف الشركة من موقعك')) ?></b><button type="button" data-kbs-x aria-label="<?= e(t('إغلاق')) ?>" class="p-2 rounded-lg text-ink-400 hover:bg-ink-100"><?= ui_icon('x', 'w-5 h-5') ?></button></div>
      <div class="p-5 space-y-3 overflow-y-auto max-h-[calc(90vh-7.5rem)]">
        <p class="text-xs text-ink-500"><?= e(t('نقرأ موقع الشركة كله، حتى 10,000 صفحة، من خريطة الموقع والروابط الداخلية، ونستخرج منها البيانات: من نحن، والتواصل، والخدمات، والأسعار، والأسئلة الشائعة. بدون ذكاء اصطناعي وبدون استهلاك أي رصيد. تراجع وتختار قبل حفظ أي شيء.')) ?></p>
        <form id="kbs-f" class="flex gap-2" data-no-ajax><input name="url" type="url" required aria-label="<?= e(t('رابط الموقع')) ?>" class="input !mt-0 flex-1" dir="ltr" placeholder="https://example.com" value="<?= e((string)($kb['contact']['website'] ?? '')) ?>"><button class="btn-primary"><?= e(t('اقرا الموقع')) ?></button></form>
        <div id="kbs-out"></div>
      </div>
      <div id="kbs-foot" class="hidden flex items-center gap-2 px-5 py-3 border-t border-ink-200"><span id="kbs-n" class="text-xs text-ink-500"></span><button type="button" data-kbs-x class="ms-auto btn-ghost"><?= e(t('إلغاء')) ?></button><button type="button" id="kbs-apply" class="btn-primary"><?= e(t('احفظ المختار')) ?></button></div>
    </dialog>
    <script<?= csp_nz() ?>>window.KBS = <?= json_encode(['crawling' => t('جارٍ قراءة الموقع كله…'), 'crawlNote' => t('نقرأ كل صفحات الموقع (حتى %s صفحة) من خريطة الموقع والروابط الداخلية، دون ذكاء اصطناعي ودون استهلاك أي رصيد. يمكنك إغلاق النافذة؛ القراءة تستمر في الخلفية، وتجد النتيجة عند فتحها مرة أخرى.'), 'failed' => t('%s صفحة تعذّرت قراءتها وتم تخطيها.'), 'stop' => t('إيقاف القراءة'), 'stoppedAt' => t('أُوقفت القراءة. هذه نتيجة ما قُرئ حتى الآن، وأُضيف نصه إلى ملفات الشركة.'), 'addedKb' => t('أُضيف نص الموقع إلى ملفات الشركة.'), 'stats' => t('قُرئت %s صفحة · %s حرف'), 'viewPages' => t('عرض الصفحات المقروءة'), 'search' => t('ابحث في الصفحات…'), 'more' => t('المزيد'), 'back' => t('رجوع'), 'chars' => t('%s حرف'), 'saved' => t('كل ما قُرئ محفوظ؛ لو انقطع الاتصال أو أُغلق الجهاز تجده هنا وتكمل القراءة من حيث توقفت.'), 'reading' => t('جارٍ بدء القراءة…'), 'readingNow' => t('بيقرا دلوقتي:'), 'none' => t('مالقيناش بيانات جديدة. يا إما الملف متعبّي، يا إما الموقع مافيهوش بيانات واضحة.'), 'from' => t('من'), 'pages' => t('اتقرت %s صفحة'), 'sel' => t('%s مختار'), 'done' => t('اتحفظ %s خانة ✓'), 'cur' => t('الحالي'), 'new' => t('الجديد'), 'add' => t('هيتضاف'), 'rows' => t('%s جديد (عندك %s)'), 'err' => t('حصلت مشكلة في الاتصال. جرب تاني.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/kb-site.js?v=<?= asset_v('assets/kb-site.js') ?>"></script>
    <?php endif; ?>
    <?php $cc = countries()[ws_country()]; ?>
    <?php $ctyTag = $canEdit && can('settings.manage') ? 'a' : 'div'; ?>
    <<?= $ctyTag ?><?= $ctyTag === 'a' ? ' href="' . e(url('settings')) . '#cty"' : '' ?> class="group mb-4 flex items-center gap-3 rounded-2xl border <?= ws_country_set() ? 'border-ink-200 bg-white' : 'border-amber-200 bg-amber-50' ?> px-4 py-2.5 text-sm hover:border-brand-300 transition">
      <span class="text-xl leading-none"><?= $cc['flag'] ?></span>
      <span class="flex-1 text-ink-700"><?= ws_country_set() ? e(t('الأمثلة والذكاء الاصطناعي مبنيين على: %s', cx_name())) : e(t('لم تحدد دولة الشركة بعد. الأمثلة الآن مبنية على %s. حددها ليتكيف كل شيء مع سوقك.', cx_name())) ?> <span class="text-ink-400 whitespace-nowrap"><?= e(t('العملة')) ?> <bdi><?= e($cc['cur']) ?></bdi></span></span>
      <?php if ($ctyTag === 'a'): ?><span class="text-xs font-medium text-brand-700 group-hover:underline"><?= e(t('تغيير')) ?></span><?php endif; ?>
    </<?= $ctyTag ?>>
    <div class="grid lg:grid-cols-[15rem_1fr] gap-5 items-start" id="kb">
      <nav class="card p-2 lg:sticky lg:top-20 flex lg:flex-col gap-1 overflow-x-auto" id="kb-nav">
        <?php $items = ['files' => [t('ملفات الشركة'), $fileN]] + array_map(function ($s) { return [$s['nav'] ?? $s['label'], null]; }, $schema) + ($canEdit ? ['care' => [t('المراجعة والأسئلة'), count($asks) + $dueN]] : []) + ['test' => [t('جرّب الرد'), null]]; $grp = null; ?>
        <?php foreach ($items as $k => [$l, $n]): $ok = $k === 'files' ? (bool)$files : (in_array($k, ['test', 'care'], true) ? null : kb_filled($kb[$k] ?? [], $schema[$k]['type']));
          $g = $k === 'files' ? 'info' : ($schema[$k]['group'] ?? 'end');
          if ($g !== $grp): $grp = $g; if ($g === 'end'): ?><div class="hidden lg:block my-1 border-t border-ink-100"></div><?php else: ?>
          <div class="shrink-0 px-3 pt-2 pb-1 text-[11px] font-semibold uppercase tracking-wide text-ink-400 <?= $g !== 'info' ? 'lg:mt-2 lg:border-t lg:border-ink-100 lg:pt-3' : '' ?>"><?= e(kb_groups()[$g]) ?></div>
          <?php endif; endif; ?>
          <button type="button" data-kb-go="<?= $k ?>" class="kb-tab shrink-0 flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm text-ink-600 hover:bg-ink-100 hover:text-ink-900 text-start transition">
            <?= $ico($icons[$k]) ?><span class="flex-1 whitespace-nowrap lg:truncate lg:min-w-0"><?= e($l) ?></span>
            <?php if ($n): ?><span class="<?= $k === 'files' ? 'kb-fn' : 'kbc-n' ?> text-[11px] text-ink-500 tabular-nums"><?= (int)$n ?></span><?php endif; ?>
            <?php if ($ok !== null): ?><span class="kb-dot w-2 h-2 rounded-full <?= $ok ? 'bg-lime-500' : 'bg-ink-300' ?>" role="img" aria-label="<?= e($ok ? t('فيه بيانات') : t('فاضي')) ?>" data-dot="<?= $k ?>"></span><?php endif; ?>
          </button>
        <?php endforeach; ?>
      </nav>

      <div class="min-w-0">
        <!-- الملفات -->
        <section data-kb="files" class="card p-5 hidden">
          <h3 class="font-semibold text-ink-900"><?= e(t('ملفات الشركة')) ?></h3>
          <p class="text-sm text-ink-500 mt-1"><?= e(t('ارفع كتالوج، قائمة أسعار، سياسات، أي ملف عن الشركة. يتحول لنص، والذكاء الاصطناعي يستخدم الأجزاء المناسبة لكل سؤال.')) ?></p>
          <?php if ($canEdit): ?>
          <label id="kb-drop" class="mt-4 flex flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-ink-300 bg-ink-50 px-4 py-8 text-center cursor-pointer hover:border-brand-400 hover:bg-brand-50/40 transition">
            <span class="w-12 h-12 rounded-2xl bg-white border border-ink-200 text-brand-600 flex items-center justify-center"><svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M12 16V4M7 9l5-5 5 5M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"/></svg></span>
            <b class="text-sm text-ink-900"><?= e(t('اسحب الملفات هنا أو اضغط للاختيار')) ?></b>
            <span class="text-xs text-ink-500">PDF · Word · Excel · PowerPoint · TXT · CSV · HTML · <?= e(t('صور')) ?> - <?= e(t('ملفات PDF وWord وExcel وPowerPoint بأي حجم، وبقية الأنواع حتى 15 ميغابايت. يُقرأ النص الموجود على الصور.')) ?></span>
            <input type="file" id="kb-file" class="hidden" multiple accept=".pdf,.docx,.xlsx,.pptx,.txt,.md,.csv,.tsv,.json,.html,.htm,.png,.jpg,.jpeg,.webp">
          </label>
          <?php endif; ?>
          <?php if ($fileN > 5): ?><div class="kb-ftools mt-4"><input type="search" id="kb-fq" class="input !mt-0 text-sm" maxlength="100" placeholder="<?= e(t('ابحث باسم الملف')) ?>" aria-label="<?= e(t('ابحث باسم الملف')) ?>"></div><?php endif; ?>
          <?php if ($canEdit): ?><div id="kb-fbar" class="kb-fbar mt-3" role="status" hidden><b></b><button type="button" data-op="on"><?= e(t('تشغيل')) ?></button><button type="button" data-op="off"><?= e(t('إيقاف')) ?></button><button type="button" data-op="delete" class="kb-fdel"><?= e(t('حذف')) ?></button><button type="button" data-op=""><?= e(t('إلغاء التحديد')) ?></button></div><?php endif; ?>
          <div id="kb-files" class="mt-4 space-y-2">
            <?php foreach ($files as $f): ?>
              <?= kb_file_row($f, $canEdit) ?>
            <?php endforeach; ?>
          </div>
          <button type="button" id="kb-fmore" class="btn-ghost !text-xs border border-ink-200 mt-3"<?= $fMore ? '' : ' hidden' ?>><?= e(t('عرض المزيد')) ?></button>
          <p class="text-xs text-ink-400 mt-3"><?= e(t('الملفات الموقوفة لا تُستخدم في الردود. الذكاء الاصطناعي يأخذ أنسب 5 أجزاء من الملفات لكل سؤال، وليس الملف كله.')) ?></p>
        </section>

        <?php foreach ($schema as $k => $s): $d = $kb[$k] ?? []; ?>
        <section data-kb="<?= $k ?>" class="card p-5 hidden">
          <?php $steps = ['audience', 'frame_ref', 'pod', 'rtb']; $n = array_search($k, $steps, true); if ($n !== false): ?>
          <div class="mb-5">
            <div class="flex items-center gap-1.5 mb-3"><?php foreach ($steps as $i => $st): ?><button type="button" data-kb-go="<?= $st ?>" class="flex-1 h-1.5 rounded-full <?= $i <= $n ? 'bg-brand-600' : 'bg-ink-200' ?>" title="<?= e($schema[$st]['label']) ?>" aria-label="<?= e($schema[$st]['label']) ?>"<?= $i === $n ? ' aria-current="step"' : '' ?>></button><?php endforeach; ?></div>
            <p class="text-[11px] font-semibold text-brand-700"><?= e(t('بيان التموضع')) ?> · <?= e(t('الخطوة %s من 4', (string)($n + 1))) ?></p>
            <div class="kb-pos-stmt mt-2 rounded-xl bg-gradient-to-br from-brand-50 to-cyan-50 border border-brand-100 p-3.5 text-sm text-ink-700 leading-relaxed" dir="auto"></div>
          </div>
          <?php endif; ?>
          <form class="kb-form space-y-4" data-section="<?= $k ?>" data-type="<?= $s['type'] ?>" data-rev="<?= e($revs[$k] ?? '') ?>" data-filled="<?= kb_filled($d, $s['type']) ? 1 : 0 ?>"<?= isset($coldN[$k]) ? ' data-cold="' . (int)$coldN[$k] . '"' : '' ?>>
            <?php if (isset($coldN[$k])): ?><p class="kb-coldmsg text-sm text-ink-500 py-6 text-center" role="status"><?= e(t('جارٍ التحميل…')) ?></p><?php endif; ?>
            <div class="flex items-start justify-between gap-3">
              <div><h3 class="font-semibold text-ink-900"><?= e($s['label']) ?></h3><p class="text-sm text-ink-500 mt-1"><?= e($s['hint']) ?></p><?php if (isset($revw[$k])): ?><p class="kbc-rv text-xs mt-1 <?= $revw[$k]['due'] ? 'text-amber-700' : 'text-ink-500' ?>" data-rv="<?= $k ?>"><?= e(t('آخر مراجعة: %s', fmt_date(date('Y-m-d H:i:s', $revw[$k]['t']), 'd/m/Y'))) ?></p><?php endif; ?></div>
              <div class="flex items-center gap-2 shrink-0">
                <span class="kb-saved text-xs text-lime-700 opacity-0 transition whitespace-nowrap" role="status"><?= e(t('تم الحفظ')) ?></span>
                <?php if ($canEdit): ?><button type="button" class="kb-hist btn-ghost !py-1.5 !px-2.5 !text-xs" title="<?= e(t('النسخ السابقة من هذا القسم')) ?>"><?= e(t('النسخ السابقة')) ?></button><?php endif; ?>
                <?php if ($canEdit): ?>
                <button type="button" class="kb-undo hidden btn-ghost !py-1.5 !px-2.5 !text-xs"><?= e(t('تراجع')) ?></button>
                <button type="button" class="kb-fill inline-flex items-center gap-1.5 rounded-xl border border-brand-200 bg-brand-50 px-3 py-1.5 text-xs font-medium text-brand-700 hover:bg-brand-100 disabled:opacity-60 transition"><?= ui_icon('spark', 'w-3.5 h-3.5') ?><span data-l-fill="<?= e(t('املأ بالذكاء الاصطناعي')) ?>" data-l-update="<?= e(t('حدّث بالذكاء الاصطناعي')) ?>"><?= e(kb_filled($d, $s['type']) ? t('حدّث بالذكاء الاصطناعي') : t('املأ بالذكاء الاصطناعي')) ?></span></button>
                <?php endif; ?>
              </div>
            </div>
            <?php if ($s['type'] === 'fields'): ?>
              <div class="grid sm:grid-cols-2 gap-x-4 gap-y-3">
                <?php foreach ($s['fields'] as $fk => $f): $span = ($f[3] ?? 1) === 2; ?>
                  <<?= $f[1] === 'media' ? 'div' : 'label' ?> class="block <?= $span ? 'sm:col-span-2' : '' ?>"><span class="label"><?= e($f[0]) ?></span>
                    <?php if ($f[1] === 'media'): $lr = function_exists('kb_logo') && (int)($d[$fk] ?? 0) ? kb_logo((int)ws('id')) : null; $lr = $lr ? media_row($lr) : null; ?>
                      <span class="kb-media flex items-center gap-3 rounded-xl border border-dashed border-ink-300 p-2"><input type="hidden" name="d[<?= $fk ?>]" value="<?= $lr ? (int)$lr['id'] : '' ?>">
                        <img alt="" class="w-14 h-14 rounded-lg object-contain bg-ink-50 <?= $lr ? '' : 'hidden' ?>" src="<?= e($lr['thumb'] ?? $lr['url'] ?? '') ?>">
                        <button type="button" class="btn-ghost !text-xs border border-ink-200" data-kb-media <?= $dis ?>><?= ui_icon('folder', 'w-4 h-4 inline-block align-[-3px]') ?> <?= e(t('اختر من مكتبة الوسائط')) ?></button>
                        <button type="button" class="text-xs text-red-600 <?= $lr ? '' : 'hidden' ?>" data-kb-media-x <?= $dis ?>><?= e(t('إزالة')) ?></button>
                        <span class="text-[11px] text-ink-500"><?= e($f[2]) ?></span></span>
                    <?php elseif ($f[1] === 'area'): ?><textarea name="d[<?= $fk ?>]" maxlength="4000" rows="<?= $span ? 3 : 2 ?>" class="input text-sm leading-relaxed" dir="auto" placeholder="<?= e($f[2]) ?>" <?= $dis ?>><?= e($d[$fk] ?? '') ?></textarea>
                    <?php else: ?><input <?= $f[1] === 'tel' ? 'data-phone="' . ($fk === 'whatsapp' ? 'mobile' : 'any') . '"' : '' ?> name="d[<?= $fk ?>]" maxlength="500" type="<?= in_array($f[1], ['url', 'email', 'tel'], true) ? $f[1] : 'text' ?>" <?= in_array($f[1], ['url', 'email', 'tel'], true) ? 'dir="ltr"' : 'dir="auto"' ?> class="input text-sm" placeholder="<?= e($f[2]) ?>" value="<?= e($d[$fk] ?? '') ?>" <?= $dis ?>><?php endif; ?>
                  </<?= $f[1] === 'media' ? 'div' : 'label' ?>>
                <?php endforeach; ?>
              </div>
            <?php elseif ($s['type'] === 'text'): ?>
              <textarea name="d[text]" aria-label="<?= e($s['label']) ?>" maxlength="8000" rows="9" class="input text-sm leading-relaxed" <?= $dis ?> placeholder="<?= e($s['ph'] ?? '') ?>"><?= e($d['text'] ?? '') ?></textarea>
            <?php elseif ($s['type'] === 'rows' && $k === 'services'):
              $rows = (array)($d['rows'] ?? []); $oth = t('أخرى'); $cold = isset($coldN[$k]); ?>
              <p class="text-xs text-ink-500"><?= e(t('رتّب خدماتك ومنتجاتك في نطاقات عمل. كل نطاق يضم الخدمات التابعة له، وما لا يتبع نطاقًا يوضع في «أخرى».')) ?></p>
              <div class="kb-scopes" data-other="<?= e($oth) ?>">
                <?= $cold ? $kbRows($k, $s, []) : $kbRows($k, $s, $rows) ?>
              </div>
              <?php if ($canEdit): ?><button type="button" class="kb-sc-add btn-ghost !py-2 !text-sm border border-dashed border-ink-300 w-full justify-center">+ <?= e(t('نطاق جديد')) ?></button><?php endif; ?>
            <?php elseif ($s['type'] === 'rows'): $rows = (array)($d['rows'] ?? []); ?>
              <div class="kb-rows space-y-2">
                <?= $kbRows($k, $s, isset($coldN[$k]) ? [] : $rows) ?>
              </div>
              <?php if ($canEdit): ?><button type="button" class="kb-add btn-ghost !py-1.5 !text-xs">+ <?= e($k === 'faq' ? t('سؤال جديد') : ($k === 'pos_offers' ? t('منتج أو خدمة') : t('خدمة جديدة'))) ?></button><?php endif; ?>
              <?php if ($k === 'pos_offers'): ?><datalist id="kb-offers"><?php foreach (isset($coldN['services']) ? [] : (array)($kb['services']['rows'] ?? []) as $sr): if (trim((string)($sr['name'] ?? '')) !== ''): ?><option value="<?= e(trim($sr['name'])) ?>"><?php endif; endforeach; ?></datalist><?php endif; ?>
            <?php elseif ($s['type'] === 'list'): ?>
              <textarea name="d[text]" aria-label="<?= e($s['label']) ?>" maxlength="8000" rows="8" class="input text-sm" <?= $dis ?> placeholder="<?= e(t("مثال:\nأي سعر غير موجود في قائمة الخدمات\nمواعيد توصيل محددة\nالكلام عن المنافسين\nخصومات غير معلنة")) ?>"><?= e($d['text'] ?? '') ?></textarea>
            <?php elseif ($s['type'] === 'tone'): ?>
              <div><span class="label"><?= e(t('الأسلوب')) ?></span><div class="flex flex-wrap gap-2 mt-2"><?php foreach (kb_tone_options() as $ok => $ol): ?><label class="chip cursor-pointer has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 has-[:checked]:text-brand-700"><input type="checkbox" name="d[style][]" value="<?= $ok ?>" class="sr-only" <?= in_array($ok, (array)($d['style'] ?? []), true) ? 'checked' : '' ?> <?= $dis ?>><?= e($ol) ?></label><?php endforeach; ?></div></div>
              <div><span class="label"><?= e(t('اللغات التي يتحدث بها')) ?></span><p class="text-xs text-ink-500 mt-0.5"><?= e(t('اختر كل اللغات واللهجات التي يرد بها على العملاء.')) ?></p>
                <div class="flex flex-wrap gap-2 mt-2"><?php foreach (kb_lang_options() as $ok => $ol): ?><label class="chip cursor-pointer has-[:checked]:border-brand-600 has-[:checked]:bg-brand-50 has-[:checked]:text-brand-700"><input type="checkbox" name="d[langs][]" value="<?= $ok ?>" class="sr-only" <?= in_array($ok, (array)($d['langs'] ?? []), true) ? 'checked' : '' ?> <?= $dis ?>><?= e($ol) ?></label><?php endforeach; ?></div>
                <div class="mt-3 flex flex-wrap gap-2 text-sm">
                  <p class="rounded-xl bg-brand-50 px-3 py-2 text-brand-800"><?= e(t('يرد دائمًا بلغة العميل ولهجته أولًا. اللغة الافتراضية تُستخدم فقط عندما لا تكون لغة الرسالة واضحة (رموز أو أرقام فقط).')) ?></p>
                </div>
              </div>
              <div class="grid sm:grid-cols-2 gap-4">
                <label class="block"><span class="label"><?= e(t('اللغة الافتراضية')) ?></span><select name="d[dialect]" class="input" <?= $dis ?>><?php foreach (kb_dialect_options() as $ok => $ol): ?><option value="<?= $ok ?>" <?= ($d['dialect'] ?? 'match') === $ok ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?></select></label>
                <label class="block"><span class="label"><?= e(t('الإيموجي')) ?></span><select name="d[emoji]" class="input" <?= $dis ?>><?php foreach (['none' => t('بدون'), 'light' => t('قليل'), 'normal' => t('عادي')] as $ok => $ol): ?><option value="<?= $ok ?>" <?= ($d['emoji'] ?? 'light') === $ok ? 'selected' : '' ?>><?= e($ol) ?></option><?php endforeach; ?></select></label>
              </div>
              <label class="block"><span class="label"><?= e(t('ملاحظات إضافية')) ?></span><textarea name="d[notes]" maxlength="2000" rows="3" class="input text-sm" <?= $dis ?> placeholder="<?= e(t('مثلاً: نادي العميل باسمه، ونقول "حضرتك"، ونختم بـ "في خدمتك دايمًا"')) ?>"><?= e($d['notes'] ?? '') ?></textarea></label>
            <?php elseif ($s['type'] === 'antihype'): ?>
              <div class="space-y-2"><?php foreach (kb_antihype_rules() as $rk => $rl): ?><label class="flex items-start gap-3 rounded-xl border border-ink-200 px-3 py-2.5 cursor-pointer hover:border-brand-300 has-[:checked]:bg-brand-50/50 has-[:checked]:border-brand-300"><input type="checkbox" name="d[rules][]" value="<?= $rk ?>" class="mt-0.5" <?= in_array($rk, (array)($d['rules'] ?? ($kb ? [] : array_keys(kb_antihype_rules()))), true) ? 'checked' : '' ?> <?= $dis ?>><span class="text-sm text-ink-800"><?= e($rl) ?></span></label><?php endforeach; ?></div>
              <label class="block"><span class="label"><?= e(t('كلمات ممنوعة')) ?></span><input name="d[words]" maxlength="1000" class="input" value="<?= e($d['words'] ?? '') ?>" <?= $dis ?> placeholder="<?= e(t('مثلاً: خرافي، لا يُصدق، الأفضل في العالم، مضمون 100%')) ?>"></label>
            <?php elseif ($s['type'] === 'visual'): ?>
              <label class="block"><span class="label"><?= e(t('الألوان')) ?></span><input name="d[colors]" maxlength="500" class="input" value="<?= e($d['colors'] ?? '') ?>" <?= $dis ?> placeholder="<?= e(t('مثلاً: أخضر #078248 وأبيض، ولمسات ذهبية')) ?>"></label>
              <div class="flex flex-wrap items-center gap-2"><div class="flex flex-wrap gap-2" id="kb-swatches"></div><button type="button" class="btn-ghost !text-xs border border-ink-200 ms-auto" data-kb-logo-colors <?= $dis ?>><?= ui_icon('palette', 'w-4 h-4 inline-block align-[-3px]') ?> <?= e(t('استخرج الألوان من الشعار')) ?></button></div>
              <label class="block"><span class="label"><?= e(t('ستايل الصور')) ?></span><textarea name="d[style]" maxlength="1500" rows="4" class="input text-sm" <?= $dis ?> placeholder="<?= e(t('مثلاً: تصوير منتجات بإضاءة طبيعية، خلفيات فاتحة بسيطة، أشخاص حقيقيين مش رسومات')) ?>"><?= e($d['style'] ?? '') ?></textarea></label>
              <p class="text-xs text-ink-400"><?= e(t('بيتضاف تلقائيًا لكل صورة بتتولد من Higgsfield، لو مفيش ستايل مكتوب في إعدادات Higgsfield.')) ?></p>
            <?php elseif ($s['type'] === 'escalation'): $tr = (array)($d['triggers'] ?? ['angry', 'refund', 'complaint', 'human']); ?>
              <label class="block"><span class="label"><?= e(t('إيميل الموظف المسؤول')) ?></span><input name="d[email]" dir="ltr" class="input" value="<?= e($d['email'] ?? '') ?>" <?= $dis ?> placeholder="support@company.com, manager@company.com"></label>
              <div><span class="label"><?= e(t('حوّل لموظف لما')) ?></span><div class="grid sm:grid-cols-2 gap-2 mt-2"><?php foreach (kb_trigger_options() as $tk => $tl): ?><label class="flex items-center gap-2 rounded-xl border border-ink-200 px-3 py-2 text-sm cursor-pointer hover:border-brand-300 has-[:checked]:bg-brand-50/50 has-[:checked]:border-brand-300"><input type="checkbox" name="d[triggers][]" value="<?= $tk ?>" <?= in_array($tk, $tr, true) ? 'checked' : '' ?> <?= $dis ?>><?= e($tl) ?></label><?php endforeach; ?></div></div>
              <label class="block"><span class="label"><?= e(t('كلمات تحوّل فورًا')) ?></span><input name="d[keywords]" maxlength="1000" class="input" value="<?= e($d['keywords'] ?? '') ?>" <?= $dis ?> placeholder="<?= e(t('مثلاً: محامي، نصب، أبلغ، فلوسي')) ?>"></label>
              <label class="block"><span class="label"><?= e(t('الرسالة اللي العميل يشوفها وقت التحويل')) ?></span><textarea name="d[message]" maxlength="600" rows="2" class="input text-sm" <?= $dis ?> placeholder="<?= e(t('شكرًا لتواصلك، حوّلنا طلبك لأحد الزملاء وهيرد عليك في أقرب وقت.')) ?>"><?= e($d['message'] ?? '') ?></textarea><span class="block text-xs text-ink-400 mt-1"><?= e(t('اكتبها بلغة واحدة. تصل إلى العميل بلغته تلقائيًا، وتبقى الأرقام والبريد كما كتبتها.')) ?></span></label>
            <?php endif; ?>
          </form>
        </section>
        <?php endforeach; ?>

        <?php if ($canEdit) require __DIR__ . '/../views/kb_care.php'; ?>

        <!-- جرّب الرد -->
        <section data-kb="test" class="card p-5 hidden">
          <h3 class="font-semibold text-ink-900"><?= e(t('جرّب الرد')) ?></h3>
          <p class="text-sm text-ink-500 mt-1"><?= e(t('اكتب رسالة كأنك عميل، وشوف الذكاء الاصطناعي هيرد إزاي أو هيحوّل لموظف. ده نفس اللي هيحصل في الرد التلقائي.')) ?></p>
          <div class="seg mt-4 w-fit" id="kb-ch"><a href="#" role="button" aria-pressed="true" class="on" data-ch="message"><?= e(t('رسالة خاصة')) ?></a><a href="#" role="button" aria-pressed="false" data-ch="comment"><?= e(t('تعليق عام')) ?></a></div>
          <div class="flex flex-wrap gap-2 mt-3" id="kb-samples">
            <?php foreach ([t('بكام الأوردر وبيوصل إمتى؟'), t('الطلب وصل بايظ وأنا عايز فلوسي'), t('عندكم فروع فين؟'), t('ممكن أكلم حد من الإدارة؟')] as $smp): ?><button type="button" class="chip !py-1 text-xs"><?= e($smp) ?></button><?php endforeach; ?>
          </div>
          <div class="flex gap-2 mt-3 items-end">
            <textarea id="kb-msg" rows="2" maxlength="2000" aria-label="<?= e(t('رسالة العميل...')) ?>" class="input !mt-0 flex-1 text-sm" placeholder="<?= e(t('رسالة العميل...')) ?>"></textarea>
            <button type="button" id="kb-run" class="btn-primary"><?= e(t('جرّب')) ?></button>
          </div>
          <p class="text-xs text-ink-500 mt-1.5"><?= e(t('Ctrl + Enter للتجربة')) ?></p>
          <p id="kb-msg-err" class="text-xs text-red-600 mt-1" role="alert" hidden><?= e(t('اكتب رسالة العميل أولًا.')) ?></p>
          <div id="kb-out" class="mt-4" role="status"></div>
        </section>
      </div>
    </div>

    <script<?= csp_nz() ?>>window.KB = <?= json_encode(['filesU' => url('knowledge', ['ajax' => 'files']), 'saveAgain' => t('أعد الحفظ'), 'def' => t('افتراضي'), 'find' => t('ابحث في هذا القسم'), 'found' => t('النتائج: %s'), 'noFound' => t('لا نتائج.'), 'pasteB' => t('استيراد من Excel'), 'pasteT' => t('استيراد صفوف من Excel أو CSV'),
      'pasteH' => t('انسخ الصفوف من Excel والصقها هنا، أو اختر ملفًا. إن كان أول صف عناوين الأعمدة رتّبنا الأعمدة بها، وإلا فبهذا الترتيب: %s'), 'pasteF' => t('اختر ملفًا'), 'pasteGo' => t('اقرأ الصفوف'), 'pasteAdd' => t('أضف %s'), 'pasteDup' => t('موجود من قبل، يُتخطى: %s'), 'pasteNone' => t('كل الصفوف موجودة من قبل.'), 'back' => t('رجوع'), 'colNames' => ['name' => t('الاسم'), 'price' => t('السعر'), 'details' => t('الوصف'), 'scope' => t('النطاق'), 'q' => t('السؤال'), 'a' => t('الإجابة')],
      'cfT' => t('عُدّل هذا القسم أثناء تعديلك'), 'cfBy' => t('حفظه %1$s الساعة %2$s. اختر ما يبقى في كل سطر.'), 'cfAny' => t('اختر ما يبقى في كل سطر.'), 'cfMine' => t('ما كتبته'), 'cfTheirs' => t('المحفوظ الآن'), 'cfNone' => t('غير موجود'), 'cfSave' => t('احفظ اختياري'), 'cfSame' => t('لا فرق بين النسختين.'),
      'dfBack' => t('سيعود'), 'dfGone' => t('سيُحذف'), 'dfSame' => t('هذه النسخة مطابقة للمحفوظ الآن.'), 'histEmptyQ' => t('هذه النسخة فارغة، واسترجاعها يُفرّغ القسم. هل تريد المتابعة؟'), 'fSelN' => t('المحدد: %s'), 'fDelQ' => t('حذف %s ملف نهائيًا من قاعدة المعرفة؟'), 'pgOf' => t('صفحة %1$s من %2$s'), 'pgPrev' => t('السابق'), 'pgNext' => t('التالي'), 'pgFind' => t('ابحث داخل النص'), 'pgHint' => t('الملف كبير، فيُعرض على صفحات للقراءة. لتعديله نزّله ثم أعد رفعه.'), 'rowsU' => url('knowledge', ['ajax' => 'rows']), 'rowsErr' => t('تعذّر تحميل هذا القسم.'), 'again' => t('إعادة المحاولة'), 'loading' => t('جارٍ التحميل…'), 'canEdit' => $canEdit, 'who' => $wid . ':' . (int)(current_user()['id'] ?? 0), 'rowDel' => t('حُذف «%s».'), 'draftT' => t('لديك تعديل في هذا القسم لم يصل إلى الخادم في آخر زيارة.'), 'draftOld' => t('وقد عُدّل القسم بعده، فاستعادته تستبدل التعديل الأحدث.'), 'draftY' => t('استعادة التعديل'), 'sameFile' => t('اختر الملف نفسه لإكمال قراءته: %s'), 'colQ' => t('هل تريد استبدال الألوان الحالية بألوان الشعار؟'), 'srcT' => t('ما اطّلع عليه المساعد'), 'srcH' => t('المعلومات التي أُرسلت إليه قبل الرد، والأقرب إلى رده أولًا. اضغط على أي منها لتعديلها.'), 'srcNone' => t('لم يجد في قاعدة المعرفة ما يناسب هذا السؤال.'), 'srcNear' => t('الأقرب إلى الرد'), 'srcRules' => t('قواعد طُبّقت:'), 'expired' => t('انتهت الجلسة. حدّث الصفحة.'), 'secs' => t('أقسام قاعدة المعرفة'), 'conflictT' => t('تعارض في الحفظ'), 'conflictQ' => t('عُدّل هذا القسم من نافذة أو مستخدم آخر بعد أن فتحته. هل تريد الكتابة فوق تعديله؟ للاطلاع عليه أولًا ألغِ وأعد تحميل الصفحة.'), 'notSaved' => t('لم يُحفظ'), 'retrying' => t('تعذّر الحفظ، نعيد المحاولة…'), 'savedAt' => t('حُفظ %s'), 'cutNote' => t('النص أطول من الحد المسموح، فحُفظ جزء منه فقط.'), 'histT' => t('النسخ السابقة'), 'histNote' => t('تُحفظ نسخة من القسم قبل تعديله، بحد أقصى نسخة كل عشر دقائق وآخر عشرين نسخة.'), 'histNone' => t('لا توجد نسخ سابقة لهذا القسم بعد.'), 'histRestore' => t('استرجاع'), 'histQ' => t('استرجاع هذه النسخة سيستبدل محتوى القسم الحالي. هل تريد المتابعة؟'), 'close' => t('إغلاق'), 'preview' => t('معاينة'), 'hide' => t('إخفاء'), 'histEmpty' => t('لا نص في هذه النسخة.'), 'aiCost' => t('يستهلك من رصيد الذكاء الاصطناعي، وتظهر التكلفة بعد التنفيذ.'), 'delSoon' => t('سيُحذف «%s»'), 'undo' => t('تراجع'), 'scDel' => t('حذف هذا النطاق وكل خدماته؟'), 'rebriefAsk' => t('إعادة بناء ملخص الشركة من الصفر؟ سيقرأ الذكاء الاصطناعي قاعدة المعرفة كاملة ويكتب ملخصًا جديدًا يحلّ محل الحالي.'), 'rebriefing' => t('جارٍ إعادة البناء…'), 'bigRead' => t('صفحة %s من %s'), 'bigOcr' => t('قراءة الصور… %s من %s'), 'bigOffline' => t('انقطع الاتصال، سنكمل تلقائيًا… %s من %s'), 'bigChars' => t('%s حرف'), 'bigResumed' => t('استكمال من آخر نقطة'), 'bigFail' => t('تعذّرت القراءة. اختر الملف نفسه مرة أخرى لتكمل من آخر صفحة حُفظت.'), 'saved' => t('تم الحفظ'), 'err' => t('حصلت مشكلة في الاتصال. جرب تاني.'), 'reply' => t('هيرد'), 'handoff' => t('هيحوّل لموظف'), 'reason' => t('السبب'), 'conf' => t('الثقة'), 'uploading' => t('جاري التحويل لنص...'), 'reading' => t('بيقرا الملف في المتصفح (من غير ذكاء اصطناعي)...'), 'ocr' => t('بيقرا الكلام من الصور (OCR)...'), 'del' => t('حذف الملف؟'), 'saving' => t('بيحفظ نسخة من الملف...'), 'saveText' => t('حفظ النص'), 'editHint' => t('ده النص الكامل اللي بيستخدمه الذكاء الاصطناعي. امسح أي سطور ملهاش معنى واحفظ.'), 'chars' => t('حرف'), 'partsFail' => t('%s جزء تعذّر تحميله واتخطّيناه؛ دي نتيجة الباقي.'), 'readingSrc' => t('بنقرا مصادرك ونجمّع الاقتراحات…'), 'foundN' => t('لقينا %s'), 'selAll' => t('تحديد الكل'), 'selNone' => t('إلغاء تحديد الكل'), 'dlTxt' => t('تحميل .txt'), 'loadingTxt' => t('بنحمّل النص الكامل…'), 'getErr' => t('تعذّر تحميل النص الكامل. جرب تاني.'), 'maxUp' => kb_upload_limit(), 'tooBig' => t('الملف أكبر من المسموح على السيرفر (%s ميجا) ومش قادر أقرا نصه في المتصفح. صغّر الملف أو قسّمه.'), 'shrink' => t('بيصغّر الصورة...'), 'total' => $total, 'filling' => t('بيقرا الملفات وبياناتك...'), 'filled' => t('راجع الاقتراح وعدّل عليه. اتحفظ تلقائيًا، وتقدر تتراجع.'), 'allDone' => t('اتملت %s أقسام'), 'none' => t('مفيش أقسام فاضية.'), 'allUpdated' => t('اتحدّثت %s أقسام'), 'updated' => t('اتحدّث القسم. راجع التغييرات، وتقدر تتراجع.'), 'pickTitle' => t('املأ بالذكاء الاصطناعي'), 'pickHint' => t('اختار الأقسام. الذكاء الاصطناعي هيستخدم كل الملفات والأقسام التانية وبيانات حسابك، ويكمّل الناقص كخبير. كل قسم بيطلع كاقتراح تراجعه.'), 'pAll' => t('الكل'), 'pEmpty' => t('الفاضية'), 'pFull' => t('المليانة'), 'pNone' => t('ولا حاجة'), 'mKeep' => t('كمّل على الموجود'), 'mNew' => t('اكتبه من جديد'), 'mLbl' => t('الأقسام المليانة:'), 'stFull' => t('فيه بيانات'), 'stEmpty' => t('فاضي'), 'go' => t('ابدأ'), 'cancel' => t('إلغاء'), 'cols' => $schema['pos_offers']['cols'], 'ux' => ['filledOf' => t('%1 من %2 مكتمل'), 'bad_url' => t('الرابط غير صحيح'), 'bad_email' => t('البريد غير صحيح'), 'bad_tel' => t('الرقم غير صحيح'), 'open' => t('فتح'), 'mail' => t('إرسال'), 'call' => t('اتصال'), 'chat' => t('محادثة'), 'dial' => ws_country_set() ? (string)(countries()[ws_country()]['dial'] ?? '') : '', 'sameAll' => t('نفس الميعاد لكل الأيام'), 'weekdays' => t('نفس الميعاد وإجازة %s', implode(' + ', cx_weekend_days())), 'weekend' => array_values((array)cx('weekend')), 'clearAll' => t('مسح الكل'), 'closed' => t('مغلق'), 'next' => t('التالي'), 'linked' => t('مرتبط بالخدمات'), 'orphan' => t('غير موجود في الخدمات'), 'linkedHint' => t('الاسم يأتي من قسم الخدمات والمنتجات. غيّره من هناك.'), 'toPos' => t('التموضع')], 'stop' => t('إيقاف'), 'stopped' => t('تم الإيقاف.'), 'stoppedAll' => t('تم إيقاف الملء. الاقتراحات التي اكتملت باقية للمراجعة.'), 'posTpl' => t('لـ %1، اللي %2، إحنا %3. على عكس %6، %4. والدليل: %5.'), 'posEmpty' => t('[...]'), 'confirmAll' => t('هيتحدّث كل الأقسام المليانة بالذكاء الاصطناعي. تقدر تتراجع في كل قسم لوحده. تكمل؟'),
      'sugTitle' => t('اقتراح الذكاء الاصطناعي'), 'sugHint' => t('مفيش حاجة اتحفظت لسه. راجع الاقتراح، وشيل العلامة من أي عنصر مش عايزه، وبعدين اعتمد.'), 'apply' => t('اعتمد الاقتراح'), 'dismiss' => t('تجاهل'),
      'newTag' => t('جديد'), 'changed' => t('متعدّل'), 'same' => t('زي ما هو'), 'pending' => t('%s اقتراحات مستنية مراجعتك'), 'noChange' => t('الذكاء الاصطناعي ما اقترحش أي تغيير.'),
      'labels' => ['langs' => t('اللغات التي يتحدث بها')] + array_merge(...array_map(function ($x) { return array_map(function ($f) { return $f[0]; }, $x['fields'] ?? []); }, array_values($schema))) + ['style' => t('الأسلوب'), 'dialect' => t('اللغة واللهجة'), 'emoji' => t('الإيموجي'), 'notes' => t('ملاحظات إضافية'), 'rules' => t('القواعد'), 'words' => t('كلمات ممنوعة'), 'colors' => t('الألوان'), 'triggers' => t('حوّل لموظف لما'), 'keywords' => t('كلمات تحوّل فورًا'), 'message' => t('الرسالة اللي العميل يشوفها وقت التحويل')]], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/extract.js?v=<?= asset_v('assets/extract.js') ?>"></script>
    <script src="assets/kb-big.js?v=<?= asset_v('assets/kb-big.js') ?>"></script>
    <script src="assets/knowledge.js?v=<?= asset_v('assets/knowledge.js') ?>"></script>
    <script src="assets/kb-tools.js?v=<?= asset_v('assets/kb-tools.js') ?>"></script>
    <?php if ($canEdit): ?><script src="assets/kb-care.js?v=<?= asset_v('assets/kb-care.js') ?>"></script><?php endif; ?>
    <script src="assets/kb-ux.js?v=<?= asset_v('assets/kb-ux.js') ?>"></script>
    <?php
});

/** صف ملف في القائمة */
function kb_file_row(array $f, bool $canEdit): string
{
    $auto = ($f['method'] ?? '') === 'auto_brief'; // ملخص الشركة: مرجع تلقائي، للقراءة فقط، ويُستخدم دائمًا في الردود
    $m = $auto ? t('ملخص تلقائي') : (['pdftotext' => 'PDF', 'pdfparser' => 'PDF', 'pdfjs' => 'PDF', 'pdfjs+ocr' => 'PDF · OCR', 'ocr' => 'OCR', 'claude' => 'PDF · ' . t('ذكاء اصطناعي'), 'basic' => 'PDF', 'vision' => t('صورة') . ' · ' . t('ذكاء اصطناعي'), 'docx' => 'Word', 'xlsx' => 'Excel', 'pptx' => 'PowerPoint', 'html' => 'HTML', 'text' => t('نص'), 'big' => t('نص'), 'browser' => t('نص'), 'note' => t('ملاحظة'), 'site' => t('الموقع')][$f['method']] ?? $f['method']);
    $part = ($f['read_state'] ?? '') === 'reading';
    $h = '<div class="kb-file rounded-xl border ' . ($auto ? 'border-brand-200 bg-brand-50/40' : 'border-ink-200 ' . ($f['enabled'] ? '' : 'opacity-60')) . '" data-id="' . (int)$f['id'] . '"' . ($auto ? ' data-auto="1"' : '') . ($part ? ' data-fp="' . e((string)($f['read_fp'] ?? '')) . '"' : '') . '>'
        . '<div class="flex items-center gap-3 p-3">' . ($canEdit && !$auto ? '<label class="kb-fck"><input type="checkbox" class="kb-fsel" aria-label="' . e(t('تحديد %s', (string)$f['name'])) . '"></label>' : '')
        . '<span class="w-9 h-9 rounded-lg bg-brand-50 text-brand-700 flex items-center justify-center shrink-0"><svg class="w-[18px] h-[18px]" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M7 3h7l5 5v13H7zM14 3v5h5M10 13h6M10 17h6"/></svg></span>'
        . '<div class="flex-1 min-w-0"><div class="flex items-center gap-1 min-w-0"><div class="kb-name text-sm font-medium text-ink-900 truncate" dir="auto">' . e($auto ? t('ملخص الشركة (تلقائي)') : (($f['method'] ?? '') === 'site' && kbc_host_of((string)$f['name']) !== '' ? t('الموقع: %s', kbc_host_of((string)$f['name'])) : $f['name'])) . '</div>'
        . (($canEdit && !$auto) ? '<button type="button" class="kb-ren shrink-0 p-1 rounded-md text-ink-400 hover:text-brand-700 hover:bg-brand-50" title="' . e(t('تغيير الاسم')) . '" aria-label="' . e(t('تغيير الاسم')) . '"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16zM13.5 6.5l4 4"/></svg></button>' : '') . '</div><div class="text-xs text-ink-500">' . e($m) . ' · ' . e(t('%s حرف', number_format((int)$f['chars']))) . ($auto ? ' · <span class="text-brand-700 font-medium">' . e(t('يُستخدم دائمًا في الردود')) . '</span>' : '') . '</div></div>'
        . '<button type="button" class="kb-view text-xs link">' . e(t('عرض النص')) . '</button>'
        . (($auto || !$canEdit || $part) ? '' : '<button type="button" class="kb-reread text-xs link" title="' . e(t('يقرا الملف تاني ويبدّل النص القديم بالجديد')) . '">' . e(t('إعادة قراءة')) . '</button>');
    if ($part) $h .= '<span class="text-xs text-amber-700" title="' . e(t('لا يُستخدم الملف في الردود حتى تكتمل قراءته.')) . '">' . e(t('توقفت القراءة عند %s من %s', number_format((int)$f['read_done']), number_format((int)$f['read_total']))) . '</span>' . ($canEdit ? '<button type="button" class="kb-resume text-xs link">' . e(t('أكمل القراءة')) . '</button>' : '');
    if (!empty($f['dup'])) $h .= '<span class="text-xs text-amber-700">' . e(t('نسخة أقدم من الموقع نفسه')) . '</span>' . ($canEdit ? '<button type="button" class="kb-rm text-xs link">' . e(t('احذف النسخة الأقدم')) . '</button>' : '');
    if ($auto) {
        if ($canEdit) $h .= '<button type="button" class="kb-rebrief text-xs link inline-flex items-center gap-1" title="' . e(t('يقرأ قاعدة المعرفة كاملة من جديد ويكتب الملخص من الصفر')) . '">' . ui_icon('spark', 'w-3.5 h-3.5') . e(t('إعادة بناء الملخص من الصفر')) . '</button>';
        $h .= '<span class="inline-flex items-center gap-1 text-[11px] text-brand-700 bg-brand-100 rounded-full px-2 py-1" title="' . e(t('يتحدّث تلقائيًا مع أي تعديل في قاعدة المعرفة، وغير قابل للإيقاف أو التعديل')) . '"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M6 10V8a6 6 0 1112 0v2M5 10h14v10H5z"/></svg>' . e(t('مثبّت')) . '</span>';
    } elseif ($canEdit) {
        $h .= '<label class="relative inline-flex cursor-pointer" title="' . e(t('استخدام في الردود')) . '"><input type="checkbox" class="kb-on sr-only peer" aria-label="' . e(t('استخدام في الردود')) . '" ' . ($f['enabled'] ? 'checked' : '') . '><span class="w-9 h-5 rounded-full bg-ink-300 peer-checked:bg-lime-500 transition after:absolute after:top-0.5 after:start-0.5 after:w-4 after:h-4 after:rounded-full after:bg-[#fff] after:shadow after:transition-transform peer-checked:after:translate-x-4 rtl:peer-checked:after:-translate-x-4"></span></label>'
            . '<button type="button" class="kb-rm p-1.5 rounded-lg text-ink-400 hover:text-red-600 hover:bg-red-50" title="' . e(t('حذف')) . '" aria-label="' . e(t('حذف')) . '">' . ui_icon('trash', 'w-4 h-4') . '</button>';
    }
    return $h . '</div><div class="kb-prev hidden border-t border-ink-100 p-3"><pre class="text-xs whitespace-pre-wrap max-h-64 overflow-auto text-ink-700" dir="auto">' . e((string)$f['preview']) . ((int)$f['chars'] > 600 ? "\n…" : '') . '</pre></div></div>';
}
