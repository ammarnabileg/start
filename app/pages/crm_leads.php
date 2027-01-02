<?php
/** إدارة العملاء ← Leads: كل العملاء المحتملين في مكان واحد، قائمة أو لوحة، متابعات، توزيع، دمج المكرر */
$wid = (int)ws('id');
$uid = (int)(current_user()['id'] ?? 0);
$canManage = can('crm.manage') || is_ws_owner();
$stages = crm_stages();
$sources = crm_sources();
$members = crm_members();
$memberIds = array_map('intval', array_column($members, 'id'));
/* مزامنة «تم البيع» بعد ما قد يغيّر المرحلة وحده، لا مع كل تثبيت ومهمة وملاحظة */
$noStage = ['move_ask', 'move_cancel', 'move_decide', 'acts', 'signals', 'pin', 'task_add', 'task_done', 'notifs_seen', 'voice', 'log', 'send_email', 'track_link', 'next_quick', 'import', 'opp_import', 'seqs', 'social', 'tpl_save', 'cta_save', 'auto_capture', 'sla_save', 'track_save', 'book_save', 'form_save', 'ai_scan', 'enrich', 'enrich_stale', 'add'];
$json = function (array $a) use ($noStage) { if ($_SERVER['REQUEST_METHOD'] === 'POST') { $x = (string)($_POST['action'] ?? ''); if (!in_array($x, $noStage, true) && ($x !== 'bulk' || in_array($_POST['op'] ?? '', ['stage', 'pipe', 'delete'], true))) crm_sync_won(); if (($a['ok'] ?? null) === false) http_response_code(400); } header('Cache-Control: no-store'); header('Content-Type: application/json; charset=utf-8'); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; };
$out = function (array $l) {
    return ['id' => (int)$l['id'], 'name' => crm_name_of($l), 'title' => (string)$l['title'], 'company' => (string)$l['company'], 'email' => (string)$l['email'],
        'phone' => (string)$l['phone'], 'pending' => crm_phone_waiting($l), 'wa' => crm_wa_digits($l['phone']), 'linkedin' => (string)$l['linkedin'],
        'country' => crm_country_label((string)$l['country']), 'cc' => crm_country_iso((string)$l['country']), 'stage' => $l['stage'], 'source' => $l['source'], 'value' => crm_num_out($l['deal_value']),
        'note' => (string)$l['note'], 'tags' => (string)$l['tags'], 'owner' => (int)$l['owner_id'], 'next_at' => $l['next_at'] ? fmt_date($l['next_at'], 'Y-m-d\TH:i') : '', // بتوقيت الشركة (اللي الموظف شايفه)
        'next_note' => crm_note_tr((string)$l['next_note']), 'created' => fmt_date((string)$l['created_at'], 'Y-m-d H:i'), 'last' => $l['last_contact_at'] ? fmt_date((string)$l['last_contact_at'], 'Y-m-d H:i') : '', 'src_url' => (string)($l['src_url'] ?? ''), 'es' => (string)($l['email_status'] ?? ''), 'edit' => crm_can_edit($l),
        'pl' => (string)($l['pipeline'] ?? 'sales'), 'pin' => (int)($l['pinned'] ?? 0), 'cf' => json_decode((string)($l['custom'] ?? ''), true) ?: (object)[], 'unsub' => (int)($l['unsub'] ?? 0)];
};

$sugZ = function () {
    $fxd = getenv('UI_FIXTURES');
    if ($fxd && is_file($fxd . '/inbox_fake_z.php')) return require $fxd . '/inbox_fake_z.php'; // اختبارات بس
    $e = null; return zernio_or_null($e);
};
$fail = function (Throwable $ex, string $msg) use ($json) { /* رسالة مفهومة للمستخدم، والتفاصيل التقنية في السجل فقط */
    if ($ex instanceof CrmException || $ex instanceof ZernioException) $json(['ok' => false, 'error' => $ex->getMessage()]);
    error_log('crm_leads: ' . $ex->getMessage()); $json(['ok' => false, 'error' => $msg]);
};
$canSocial = $canManage || can('inbox.reply') || can('comments.reply');
if (($_GET['ajax'] ?? '') === 'suggest') {
    if (!$canSocial) $json(['ok' => false, 'error' => t('لا تملك صلاحية قراءة الرسائل أو التعليقات.')]);
    $z = $sugZ();
    if (!$z) $json(['ok' => false, 'error' => t('اربط Zernio الأول.')]);
    // كاش 10 دقايق في الجلسة عشان العداد مايعملش طلبات لـ Zernio مع كل فتحة صفحة
    $ck = 'crm_sug_' . $wid . '_' . $uid; $c = $_SESSION[$ck] ?? null;
    if (empty($_GET['fresh']) && $c && $c[0] > time() - 600) $items = $c[1];
    else { try { $items = crm_suggestions($z); } catch (Throwable $ex) { $fail($ex, t('تعذّر جلب الاقتراحات. حاول مرة أخرى.')); } $_SESSION[$ck] = [time(), $items]; }
    session_write_close();
    $json(['ok' => true, 'items' => $items, 'ai' => (bool)ai_connection() && can('ai.use')]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'social_bulk') {
        if (!$canSocial) $json(['ok' => false, 'error' => t('لا تملك صلاحية قراءة الرسائل أو التعليقات.')]);
        $items = json_decode((string)($_POST['items'] ?? ''), true);
        if (!is_array($items) || !$items) $json(['ok' => false, 'error' => t('لم تحدد أي شخص.')]);
        $n = 0; $m = 0; $lk = 0;
        foreach (array_slice((array)$items, 0, 100) as $it) {
            if (!is_array($it) || trim((string)($it['ext'] ?? '')) === '') continue;
            $l = crm_from_social(['source' => $it['source'] ?? '', 'ext' => $it['ext'], 'name' => $it['name'] ?? '', 'phone' => $it['phone'] ?? '', 'email' => $it['email'] ?? '',
                'text' => $it['text'] ?? '', 'url' => $it['url'] ?? '', 'where' => $it['where'] ?? '', 'owner_id' => $canManage ? null : $uid, 'respect_owner' => 1]);
            if (!$l) continue;
            if (!empty($l['locked'])) { $lk++; continue; } // عميل زميل: يتخطى
            if ($l['merged']) $m++; else $n++;
        }
        log_activity('crm.suggest_add', "$n new");
        unset($_SESSION['crm_sug_' . $wid . '_' . $uid]);
        $json(['ok' => true, 'new' => $n, 'merged' => $m, 'locked' => $lk, 'over' => max(0, count($items) - 100)]);
    }
    if ($action === 'cta_save' && $canManage) {
        $wl = array_values(array_unique(array_filter(array_map(function ($x) { return mb_substr(trim($x), 0, 40); }, explode(',', str_replace('،', ',', (string)($_POST['words'] ?? '')))), 'strlen'))); // كلمة كاملة لا مقصوصة
        if (count($wl) > 40) $json(['ok' => false, 'error' => t('الحد الأقصى 40 كلمة.')]);
        save_setting('crm_cta_words_' . $wid, implode(', ', $wl)); log_activity('crm.cta_save', (string)count($wl));
        unset($_SESSION['crm_sug_' . $wid . '_' . $uid]);
        $json(['ok' => true, 'words' => crm_cta_words()]);
    }
    if ($action === 'auto_capture' && $canManage) {
        $on = !empty($_POST['on']);
        save_setting('crm_auto_capture_' . $wid, $on ? '1' : '0');
        $n = 0;
        if ($on) { $z = $sugZ(); if ($z) { try { $n = crm_auto_capture($z); } catch (Throwable $e) { error_log('crm auto_capture: ' . $e->getMessage()); } } unset($_SESSION['crm_sug_' . $wid . '_' . $uid]); }
        $json(['ok' => true, 'on' => $on, 'n' => $n]);
    }
    if ($action === 'ai_scan') {
        if (!can('ai.use') || !$canSocial) $json(['ok' => false, 'error' => t('مالكش صلاحية استخدام الذكاء الاصطناعي.')]);
        if (!ai_connection()) $json(['ok' => false, 'error' => t('لا يوجد مزود ذكاء اصطناعي مربوط. اربطه من التكاملات.')]);
        session_write_close();
        try { $n = ai_classify_conversations($wid, 40); } catch (Throwable $e) { $fail($e, t('تعذّر تحليل المحادثات. حاول مرة أخرى.')); }
        $json(['ok' => true, 'n' => $n]);
    }
    if ($action === 'sync_ads') {
        if (!$canManage && !can('ads.view')) { flash('error', t('لا تملك صلاحية عرض الإعلانات.')); redirect(url('prospects')); }
        @set_time_limit(120);
        $zerr = null;
        $z = zernio_or_null($zerr);
        if (!$z && !getenv('UI_FIXTURES')) { flash('error', $zerr ?: t('اربط Zernio الأول.')); redirect(url('prospects')); }
        try {
            [$n, $m] = crm_sync_ads($z ?? new Zernio('fixture'), 10);
            log_activity('crm.sync_ads', $n . ' new');
            flash('success', $n ? t('اتضاف %s Lead جديد من الإعلانات.', $n) : t('مفيش Leads جديدة في الإعلانات.'));
        } catch (ZernioException $ex) {
            flash('error', $ex->getMessage());
        } catch (Throwable $ex) { error_log('crm sync_ads: ' . $ex->getMessage()); flash('error', t('تعذّرت مزامنة الإعلانات. حاول مرة أخرى.')); }
        redirect(url('prospects'));
    }
    if ($action === 'add') {
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '' || (trim((string)($_POST['email'] ?? '')) === '' && trim((string)($_POST['phone'] ?? '')) === '')) $json(['ok' => false, 'error' => t('اكتب الاسم ورقم أو إيميل على الأقل.')]);
        $em = trim((string)($_POST['email'] ?? '')); $ph = trim((string)($_POST['phone'] ?? ''));
        if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) $json(['ok' => false, 'error' => t('البريد الإلكتروني غير صحيح.')]);
        if ($ph !== '' && crm_norm_phone($ph) === '') $json(['ok' => false, 'error' => t('الرقم غير صحيح.')]);
        // مسجّل من قبل: يختار المستخدم، ولا نقول «أُضيف» لعميل لم يُضف. عميل الزميل يرد عليه الشرط التالي دون ذكر اسمه
        if (!empty($_POST['ask']) && ($dup = crm_dup_lead(0, crm_norm_phone($ph), $em)) && crm_can_edit($dup)) $json(['ok' => true, 'exists' => true, 'name' => (string)$dup['name']]);
        $l = crm_lead_upsert(['source' => 'manual', 'name' => $name, 'company' => $_POST['company'] ?? '', 'title' => $_POST['title'] ?? '',
            'email' => $_POST['email'] ?? '', 'phone' => $_POST['phone'] ?? '', 'owner_id' => $canManage ? null : $uid, 'respect_owner' => 1]);
        if (!empty($l['locked'])) $json(['ok' => false, 'error' => t('هذا الشخص مسجّل بالفعل كعميل لزميل آخر.')]);
        if (empty($l['merged']) && isset(crm_pipelines()[$_POST['pl'] ?? '']) && $_POST['pl'] !== 'sales') { db()->prepare('UPDATE crm_leads SET pipeline = ? WHERE id = ?')->execute([(string)$_POST['pl'], (int)$l['id']]); crm_pipe_settle((int)$l['id']); $l = crm_lead((int)$l['id']) + ['merged' => false]; }
        log_activity(empty($l['merged']) ? 'crm.add' : 'crm.add_merged', (int)$l['id'] . ' ' . mb_substr($name, 0, 120));
        $json(['ok' => true, 'merged' => !empty($l['merged']), 'lead' => $out($l)]);
    }
    if ($action === 'social') {
        // من صفحة الرسائل أو التعليقات
        $name = trim((string)($_POST['name'] ?? ''));
        if ($name === '' && trim((string)($_POST['ext'] ?? '')) === '') $json(['ok' => false, 'error' => t('بيانات ناقصة')]);
        $l = crm_from_social(['source' => $_POST['source'] ?? '', 'ext' => $_POST['ext'] ?? '', 'name' => $name, 'phone' => $_POST['phone'] ?? '', 'email' => $_POST['email'] ?? '',
            'text' => $_POST['text'] ?? '', 'url' => $_POST['url'] ?? '', 'where' => $_POST['where'] ?? '', 'owner_id' => $canManage ? null : $uid, 'respect_owner' => 1]);
        if (!$l) $json(['ok' => false, 'error' => t('حصل خطأ، جرب تاني')]);
        if (!empty($l['locked'])) $json(['ok' => false, 'error' => t('هذا الشخص مسجّل بالفعل كعميل لزميل آخر.')]);
        log_activity('crm.from_social', (string)$l['id']);
        $json(['ok' => true, 'merged' => $l['merged'], 'id' => (int)$l['id'], 'phone' => (string)$l['phone'], 'email' => (string)$l['email'], 'url' => url('prospects', ['lead' => (int)$l['id']])]);
    }
    if ($action === 'bulk' || $action === 'enrich_stale') {
        // عمليات على عملاء كتير مرة واحدة
        $op = $action === 'enrich_stale' ? 'enrich' : (string)($_POST['op'] ?? '');
        if (!in_array($op, ['stage', 'owner', 'tag', 'untag', 'pipe', 'delete', 'enrich', 'seq'], true)) $json(['ok' => false, 'error' => t('طلب غير صحيح.')]);
        if ($op === 'delete' && !$canManage) $json(['ok' => false, 'error' => t('هذا الإجراء متاح لمدير العملاء فقط.')]);
        if ($op === 'pipe' && !isset(crm_pipelines()[(string)($_POST['pl'] ?? '')])) $json(['ok' => false, 'error' => t('هذا المسار لم يعد موجودًا.')]);
        if ($op === 'owner' && !can('crm.assign')) $json(['ok' => false, 'error' => t('إسناد العملاء متاح لمن يملك صلاحية نقل العملاء.')]);
        if ($action === 'enrich_stale') {
            $st = db()->prepare("SELECT id FROM crm_leads WHERE workspace_id = ? AND stage NOT IN ('won','lost') AND (email IS NOT NULL OR company IS NOT NULL OR (ext_id IS NOT NULL AND ext_id NOT LIKE 'ib:%' AND ext_id NOT LIKE 'cm:%' AND ext_id NOT LIKE 'dom:%'))
                AND ((enriched_at IS NULL AND (title IS NULL OR email IS NULL OR phone IS NULL)) OR enriched_at < ?) " . ($canManage ? '' : 'AND (owner_id = ' . (int)$uid . crm_free_sql('owner_id') . ')') . " ORDER BY enriched_at IS NOT NULL, enriched_at, id DESC LIMIT 25");
            $st->execute([$wid, date('Y-m-d H:i:s', time() - 90 * 86400)]);
            $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        } else $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $lim = $op === 'enrich' ? 25 : ($op === 'seq' ? 50 : 200); $over = max(0, count($ids) - $lim); $ids = array_slice($ids, 0, $lim); /* الزائد يُرجع في over ولا يسقط بصمت */
        if (!$ids) $json($action === 'enrich_stale' ? ['ok' => true, 'done' => 0, 'skip' => 0, 'error' => null] : ['ok' => false, 'error' => t('لم تحدد أي عميل.')]);
        $ok = 0; $err = null; $skip = 0; $given = []; $prev = []; $trash = []; $moved = []; $mvL = [];
        if (in_array($op, ['enrich', 'seq'], true)) {
            if (!crm_has_key()) $json(['ok' => false, 'error' => t('اربط حساب Apollo.io من التكاملات الأول.')]);
            if (!can('crm.reveal')) $json(['ok' => false, 'error' => t('مالكش صلاحية الكشف.')]);
            @set_time_limit(300);
        }
        if ($op === 'stage' && !isset($stages[(string)($_POST['stage'] ?? '')])) $json(['ok' => false, 'error' => t('المرحلة غير موجودة.')]);
        if (($op === 'tag' || $op === 'untag') && trim((string)($_POST['tag'] ?? '')) === '') $json(['ok' => false, 'error' => t('اكتب التاج.')]);
        $newOwner = (int)($_POST['owner'] ?? 0);
        if ($op === 'owner' && $newOwner !== 0 && !in_array($newOwner, $memberIds, true)) $json(['ok' => false, 'error' => t('هذا العضو لم يعد ضمن فريق العملاء.')]);
        if ($op === 'seq' && (!preg_match('/^[\w-]{1,64}$/', (string)($_POST['seq'] ?? '')) || !preg_match('/^[\w-]{1,64}$/', (string)($_POST['acc'] ?? '')))) $json(['ok' => false, 'error' => t('اختر التسلسل وحساب الإرسال.')]);
        $prefs = crm_prefs(); session_write_close(); /* العمل الطويل لا يوقف بقية صفحات المستخدم */
        $all = []; $q = db()->prepare('SELECT * FROM crm_leads WHERE workspace_id = ? AND id IN (' . implode(',', $ids) . ')'); $q->execute([$wid]); foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $x) $all[(int)$x['id']] = $x;
        foreach ($ids as $i => $id) {
            $l = $all[$id] ?? null;
            if (!$l || !($op === 'owner' || crm_can_edit($l))) { $skip++; continue; }
            try {
                if ($op === 'stage') {
                    if (!isset(crm_stages_in((string)($l['pipeline'] ?? 'sales'))[(string)$_POST['stage']])) throw new CrmException(t('هذه المرحلة ليست ضمن مراحل مسار هذا العميل.'));
                    if (!crm_stage_set($l, (string)$_POST['stage'], (string)($_POST['lost_reason'] ?? ''))) { $skip++; continue; } if ($l['stage'] !== 'lost') $prev[(string)$l['stage']][] = $id;
                } elseif ($op === 'owner') {
                    $o = $newOwner ?: null; if ((int)($l['owner_id'] ?? 0) === (int)$o) { $skip++; continue; }
                    $moved[] = $id; $mvL[] = $l; $prev[(string)(int)$l['owner_id']][] = $id;
                    if ($o && $o !== $uid) $given[] = $l;
                } elseif ($op === 'tag') {
                    if (!crm_add_tag($id, (string)$_POST['tag'])) { $skip++; continue; }
                } elseif ($op === 'untag') {
                    $rm = mb_strtolower(trim((string)$_POST['tag'])); $k0 = array_values(array_filter(array_map('trim', explode(',', (string)$l['tags'])), 'strlen')); $k1 = array_values(array_filter($k0, function ($x) use ($rm) { return mb_strtolower($x) !== $rm; }));
                    if (count($k0) === count($k1)) { $skip++; continue; }
                    $q = db()->prepare('UPDATE crm_leads SET tags = ? WHERE id = ? AND workspace_id = ? AND tags = ?'); $q->execute([$k1 ? implode(', ', $k1) : null, $id, $wid, $l['tags']]); if (!$q->rowCount()) { $skip++; continue; }
                } elseif ($op === 'pipe') {
                    $np = (string)$_POST['pl']; if ($np === ((string)($l['pipeline'] ?? '') ?: 'sales')) { $skip++; continue; }
                    db()->prepare('UPDATE crm_leads SET pipeline = ? WHERE id = ? AND workspace_id = ?')->execute([$np, $id, $wid]); crm_pipe_settle($id); crm_act_add($id, 'note', note('نُقل إلى المسار: %s', note_by(function () use ($np) { return (string)(crm_pipelines()[$np] ?? $np); })));
                } elseif ($op === 'delete') {
                    $trash[] = crm_delete_lead($l, $uid);
                } elseif ($op === 'enrich') {
                    crm_reveal_guard($prefs, function () use ($l, $prefs) { return crm_enrich_lead($l, $prefs); });
                } elseif ($op === 'seq') {
                    if (empty($l['email']) || !empty($l['unsub'])) { $skip++; continue; }
                    crm_add_to_sequence($l, (string)$_POST['seq'], (string)$_POST['acc'], mb_substr((string)($_POST['seq_name'] ?? ''), 0, 120));
                }
                $ok++;
            } catch (CrmPlanException $ex) { $err = t('خطة Apollo بتاعتك مش بتسمح بالعملية دي.') . ' (' . $ex->getMessage() . ')'; break; }
            catch (CrmLimitException $ex) { $err = $ex->getMessage(); break; }
            catch (CrmException $ex) { $skip++; $err = $ex->getMessage(); }
            catch (Throwable $ex) { if ($op !== 'delete') throw $ex; error_log('crm bulk delete: ' . $ex->getMessage()); $skip++; $err = t('تعذّر حذف بعض العملاء.'); }
        }
        $back = [];
        if ($moved) { /* استعلامان مهما كان العدد */
            $o = $newOwner ?: null; $back = crm_move_apply($mvL, $o);
            $nt = $o ? note('تغيّر المسؤول إلى %s', note_raw((string)(array_column($members, 'name', 'id')[$o] ?? $o))) : note('أُزيل المسؤول'); $av = []; foreach ($moved as $id) array_push($av, $wid, $id, $uid ?: null, 'note', $nt);
            db()->prepare('INSERT INTO crm_acts (workspace_id, lead_id, user_id, kind, body) VALUES ' . rtrim(str_repeat('(?, ?, ?, ?, ?),', count($moved)), ','))->execute($av);
        }
        if ($given) crm_notify($newOwner, count($given) === 1 ? (int)$given[0]['id'] : null, 'handoff', count($given) === 1 ? ['%s سلّمك العميل %s', (string)(current_user()['name'] ?? ''), (string)$given[0]['name']] : ['أسند إليك %s عدد %s من العملاء.', (string)(current_user()['name'] ?? ''), count($given)]);
        log_activity('crm.bulk_' . $op, $ok . '/' . count($ids));
        $json(['ok' => $ok > 0 || $err === null, 'done' => $ok, 'skip' => $skip, 'over' => $over, 'error' => $err] + ($prev ? ['prev' => $prev] : []) + ($back ? ['back' => $back] : []) + ($trash ? ['trash' => $trash] : []));
    }
    if ($action === 'move_undo') { /* تراجع عن نقل: ما انتقل وحده يعود، ومن تغيّر مسؤوله بعدها يُترك */
        if (!can('crm.assign')) $json(['ok' => false, 'error' => t('إسناد العملاء متاح لمن يملك صلاحية نقل العملاء.')]);
        $b = json_decode(is_string($_POST['back'] ?? null) ? $_POST['back'] : '', true); if (!is_array($b) || !is_array($b['lead'] ?? null) || count($b['lead']) > 200) $json(['ok' => false, 'error' => t('طلب غير صحيح.')]);
        [$n, $sk] = crm_move_back($b, (int)($_POST['was'] ?? 0)); log_activity('crm.bulk_owner', $n . '/' . ($n + $sk)); $json(['ok' => true, 'done' => $n, 'skip' => $sk]);
    }
    if ($action === 'notifs_seen') {
        db()->prepare("UPDATE crm_notifs SET seen = 1 WHERE workspace_id = ? AND user_id = ? AND seen = 0 AND kind NOT IN ('team','settings','approval','ads','adapp','ai','review','bc')")->execute([$wid, $uid]);
        $json(['ok' => true]);
    }
    /* إجراءات الإعدادات للمدير: رسالة صلاحية واضحة بدل «بيانات ناقصة» */
    if (in_array($action, ['cta_save', 'auto_capture', 'sla_save', 'track_save', 'book_save', 'form_save', 'tpl_save', 'delete'], true) && !$canManage) $json(['ok' => false, 'error' => t('هذا الإجراء متاح لمدير العملاء فقط.')]);
    if ($action === 'sla_save' && $canManage) {
        $sl0 = crm_sla_cfg(); $idl = isset($_POST['idle']) ? max(0, min(180, (int)$_POST['idle'])) : (int)$sl0['idle'];
        save_setting('crm_sla_' . $wid, json_encode(['mins' => max(0, min(1440, (int)($_POST['mins'] ?? 60))), 'move_hours' => max(0, min(72, (int)($_POST['move_hours'] ?? 0))), 'idle' => $idl])); if (isset($_POST['hide'])) save_setting('crm_free_mgr_' . $wid, $_POST['hide'] === '1' ? '1' : '0');
        if ($idl && !(int)$sl0['idle']) save_setting('crm_idle_at_' . $wid, (string)time()); /* من لحظة التفعيل: لا تنبيهات قديمة دفعة واحدة */
        if (isset($_POST['rr'])) crm_save_prefs(['auto_assign' => $_POST['rr'] === '1' ? 1 : 0]);
        $rules = [];
        foreach ((array)($_POST['rule'] ?? []) as $r) { if (!is_array($r)) continue; $v = is_scalar($r['value'] ?? '') ? mb_substr(trim((string)($r['value'] ?? '')), 0, 60) : ''; $o = (int)($r['owner'] ?? 0); $f = is_scalar($r['field'] ?? '') ? (string)($r['field'] ?? '') : '';
            if ($v !== '' && $o && in_array($f, ['source', 'country', 'phone', 'keyword'], true) && in_array($o, $memberIds, true)) $rules[] = ['field' => $f, 'value' => $v, 'owner' => $o]; }
        $rules = array_values(array_unique(array_map('json_encode', $rules))); $rules = array_map(function ($x) { return json_decode($x, true); }, $rules);
        save_setting('crm_routes_' . $wid, json_encode(array_slice($rules, 0, 20), JSON_UNESCAPED_UNICODE));
        // يصل ما غيّره المستخدم فقط: صفحة مفتوحة من قبل لا تعيد نسبًا عدّلها زميل
        $pr = []; $pin = is_array($_POST['prob'] ?? null) ? $_POST['prob'] : []; foreach (array_keys(crm_stages()) as $k) if ($k !== 'won' && $k !== 'lost' && isset($pin[$k]) && is_scalar($pin[$k])) $pr[$k] = max(0, min(100, (int)$pin[$k]));
        if ($pr) setting_json_edit('crm_probs_' . $wid, function (array $c) use ($pr) { return $pr + $c; }); log_activity('crm.sla_save', count($rules) . ' rules');
        $json(['ok' => true]);
    }
    if ($action === 'opp_import') {
        // فرص من ملف: المعاينة أولًا، ثم التنفيذ بالخطة نفسها. إن تغيّر شيء بينهما تُعرض المعاينة من جديد
        $rows = json_decode((string)($_POST['rows'] ?? ''), true); if (!is_array($rows) || !$rows) $json(['ok' => false, 'error' => t('مفيش صفوف')]); if (count($rows) > 2000) $json(['ok' => false, 'error' => t('الحد الأقصى 2000 صف في الطلب الواحد. قسّم الملف.')]);
        session_write_close(); @set_time_limit(300); $sg = is_string($_POST['sig'] ?? null) ? $_POST['sig'] : '';
        if ($sg === '') $json(['ok' => true, 'plan' => opi_public(opi_plan($rows, $canManage, $uid))]);
        if (!ai_lock('opp_import', $wid, 15)) $json(['ok' => false, 'error' => t('يستورد زميل ملفًا الآن. انتظر لحظات ثم أعد المحاولة.')]);
        $P = null; $er = ''; try { $P = opi_plan($rows, $canManage, $uid); if ($P['sig'] === $sg && $P['deals']) opi_apply($P, $uid); } catch (Throwable $e) { error_log('opp import: ' . $e->getMessage()); $er = t('تعذّر الاستيراد، ولم يُحفظ شيء. أعد المحاولة.'); } finally { ai_unlock('opp_import', $wid); }
        if ($er !== '') $json(['ok' => false, 'error' => $er]); if ($P['sig'] !== $sg) $json(['ok' => true, 'again' => 1, 'plan' => opi_public($P)]);
        log_activity('crm.opp_import', count($P['deals']) . ' opportunities, ' . count($P['new']) . ' clients'); $json(['ok' => true, 'done' => 1, 'plan' => opi_public($P)]);
    }
    if ($action === 'import') {
        // صفوف جاية من المتصفح بعد ربط الأعمدة: [{name, phone, email, company, title, country, tags, note}]
        $rows = json_decode((string)($_POST['rows'] ?? ''), true);
        if (!is_array($rows) || !$rows) $json(['ok' => false, 'error' => t('مفيش صفوف')]);
        if (count($rows) > 2000) $json(['ok' => false, 'error' => t('الحد الأقصى 2000 صف في الطلب الواحد. قسّم الملف.')]);
        session_write_close(); @set_time_limit(300);
        $new = 0; $merged = 0; $skip = 0; $lk = 0; $bad = []; $pl = isset(crm_pipelines()[$_POST['pl'] ?? '']) ? (string)$_POST['pl'] : 'sales';
        $ex2 = []; $q = db()->prepare('SELECT id, phones, emails FROM crm_leads WHERE workspace_id = ? AND (phones IS NOT NULL OR emails IS NOT NULL)'); $q->execute([$wid]); /* الأرقام والعناوين الإضافية: قراءة واحدة للدفعة */
        while ($x = $q->fetch(PDO::FETCH_NUM)) foreach ([$x[1], $x[2]] as $js) foreach (json_decode((string)$js, true) ?: [] as $v) if (is_string($v) && $v !== '') $ex2[mb_strtolower($v)] = (int)$x[0];
        foreach ($rows as $ri => $r) {
            if (!is_array($r)) { $skip++; $bad[] = [(int)$ri, 'contact']; continue; }
            $r = array_map(function ($x) { return is_scalar($x) ? (string)$x : ''; }, $r);
            $nm = trim((string)($r['name'] ?? ''));
            $ph = trim((string)($r['phone'] ?? '')); $em = trim((string)($r['email'] ?? ''));
            if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) $em = '';
            if ($ph !== '' && crm_norm_phone($ph, (string)($r['country'] ?? '')) === '') $ph = '';
            if ($ph === '' && $em === '') { $skip++; $bad[] = [(int)$ri, 'contact']; continue; } /* قيم غير صالحة كانت تُضاف عميلًا بلا أي وسيلة تواصل */
            $di = ($ph !== '' ? ($ex2[crm_norm_phone($ph, (string)($r['country'] ?? ''))] ?? 0) : 0) ?: ($em !== '' ? ($ex2[mb_strtolower($em)] ?? 0) : 0);
            try { $l = crm_lead_upsert(['bulk' => 1, 'dup_id' => $di, 'respect_owner' => 1, 'source' => 'import', 'name' => $nm !== '' ? $nm : ($em ?: $ph), 'company' => $r['company'] ?? '', 'title' => $r['title'] ?? '',
                'email' => $em, 'phone' => $ph, 'country' => $r['country'] ?? '', 'owner_id' => $canManage ? null : $uid]); } catch (Throwable $ex) { error_log('crm import: ' . $ex->getMessage()); $l = []; } /* صف واحد لا يوقف الملف */
            if (!$l) { $skip++; $bad[] = [(int)$ri, 'err']; continue; }
            $tg = implode(', ', array_slice(array_unique(array_filter(array_map(function ($x) { return mb_substr(trim($x), 0, 30); }, preg_split('/[,،]/u', (string)($r['tags'] ?? ''))))), 0, 8)); $nt = trim((string)($r['note'] ?? ''));
            if (!empty($l['locked'])) { $lk++; $skip++; $bad[] = [(int)$ri, 'mate']; continue; } // عميل زميل: ماتلمسش
            if (!empty($l['merged'])) { $merged++; // عميل موجود: التاجات بتتضاف والملاحظة بتتلحق (لو ليك صلاحية عليه)
                if ($tg !== '') foreach (explode(', ', $tg) as $x) { try { crm_add_tag((int)$l['id'], $x); } catch (CrmException $ex) { break; } } /* دون تكرار التاج */
                if ($nt !== '' && mb_strpos((string)$l['note'], $nt) === false) db()->prepare('UPDATE crm_leads SET note = ? WHERE id = ? AND workspace_id = ?')->execute([mb_substr(trim((string)$l['note'] . "\n" . $nt), 0, 2000), (int)$l['id'], $wid]);
                continue; }
            $new++; if ($pl !== 'sales') { db()->prepare('UPDATE crm_leads SET pipeline = ? WHERE id = ? AND workspace_id = ?')->execute([$pl, (int)$l['id'], $wid]); crm_pipe_settle((int)$l['id']); }
            if ($tg !== '') foreach (explode(', ', $tg) as $x) { try { crm_add_tag((int)$l['id'], $x); } catch (CrmException $ex) { break; } }
            if ($nt !== '') db()->prepare('UPDATE crm_leads SET note = ? WHERE id = ? AND workspace_id = ?')->execute([mb_substr($nt, 0, 2000), (int)$l['id'], $wid]);
        }
        log_activity('crm.import', "$new new, $merged merged, $skip skipped");
        $json(['ok' => true, 'new' => $new, 'merged' => $merged, 'skip' => $skip, 'locked' => $lk, 'bad' => $bad]);
    }
    if ($action === 'track_save' && $canManage) {
        $site = mb_substr(trim((string)($_POST['site'] ?? '')), 0, 300);
        if ($site !== '' && !preg_match('~^https?://~i', $site)) $site = 'https://' . $site;
        if ($site !== '' && (!filter_var($site, FILTER_VALIDATE_URL) || strpos((string)parse_url($site, PHP_URL_HOST), '.') === false)) $json(['ok' => false, 'error' => t('رابط الموقع غير صحيح.')]);
        save_setting('crm_track_cfg_' . $wid, json_encode(['hot' => mb_substr(trim((string)($_POST['hot'] ?? '')), 0, 300), 'wa' => preg_replace('/[^\d+]/', '', (string)($_POST['wa'] ?? '')),
            'btn' => !empty($_POST['btn']) ? 1 : 0, 'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)($_POST['color'] ?? '')) ? $_POST['color'] : '#078248', 'label' => mb_substr(trim((string)($_POST['label'] ?? '')), 0, 40), 'side' => ($_POST['side'] ?? '') === 'left' ? 'left' : 'right', 'gap' => max(8, min(200, (int)($_POST['gap'] ?? 20)))], JSON_UNESCAPED_UNICODE));
        save_setting('crm_site_url_' . $wid, $site); log_activity('crm.track_save', '');
        $json(['ok' => true, 'site' => $site]);
    }
    if ($action === 'book_save' && $canManage) {
        $days = array_values(array_intersect(array_map('intval', (array)($_POST['days'] ?? [])), range(0, 6)));
        $tm = function ($v, $d) { return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$v) ? $v : $d; };
        $c = ['title' => mb_substr(trim((string)($_POST['title'] ?? '')), 0, 120), 'days' => $days, 'from' => $tm($_POST['from'] ?? '', '10:00'), 'to' => $tm($_POST['to'] ?? '', '17:00'),
            'len' => max(15, min(240, (int)($_POST['len'] ?? 30))), 'ahead' => max(1, min(60, (int)($_POST['ahead'] ?? 14))), 'notice' => max(0, min(72, (int)($_POST['notice'] ?? 3))), 'color' => crm_book_cfg()['color']];
        // مواعيد مستحيلة كانت بتقفل الحجز من غير ما حد يعرف
        if (!$c['days']) $json(['ok' => false, 'error' => t('اختر يومًا واحدًا على الأقل للحجز.')]);
        if (strtotime('2000-01-01 ' . $c['from'] . ' +' . $c['len'] . ' minutes') > strtotime('2000-01-01 ' . $c['to'])) $json(['ok' => false, 'error' => t('وقت البداية لازم يكون قبل النهاية بمدة موعد واحد على الأقل.')]);
        save_setting('crm_book_cfg_' . $wid, json_encode($c, JSON_UNESCAPED_UNICODE));
        save_setting('crm_book_on_' . $wid, !empty($_POST['on']) ? '1' : '0'); log_activity('crm.book_save', !empty($_POST['on']) ? 'on' : 'off');
        $json(['ok' => true, 'url' => crm_book_url()]);
    }
    if ($action === 'form_save' && $canManage) {
        $c = ['title' => mb_substr(trim((string)($_POST['title'] ?? '')), 0, 120), 'thanks' => mb_substr(trim((string)($_POST['thanks'] ?? '')), 0, 300),
            'company' => !empty($_POST['company']) ? 1 : 0, 'message' => !empty($_POST['message']) ? 1 : 0,
            'color' => preg_match('/^#[0-9a-f]{6}$/i', (string)($_POST['color'] ?? '')) ? $_POST['color'] : '#078248'] + (isset($_POST['qualify_set']) ? ['qualify' => !empty($_POST['qualify']) ? 1 : 0] : []);
        setting_json_edit('crm_form_cfg_' . $wid, function (array $cur) use ($c) { return $c + $cur; }); // أسئلة التأهيل المحفوظة تبقى كما هي
        save_setting('crm_form_on_' . $wid, !empty($_POST['on']) ? '1' : '0'); log_activity('crm.form_save', !empty($_POST['on']) ? 'on' : 'off');
        $json(['ok' => true, 'url' => crm_form_url(!empty($_POST['regen']))]);
    }
    if ($action === 'tpl_save' && $canManage) {
        $t = json_decode((string)($_POST['tpl'] ?? ''), true); /* $t محلي هنا */
        $clean = [];
        if (!is_array($t)) $json(['ok' => false, 'error' => t('طلب غير صحيح.')]);
        foreach ($t as $x) { if (!is_array($x)) continue; $n = mb_substr(trim((string)($x['n'] ?? '')), 0, 40); $b = mb_substr(trim((string)($x['b'] ?? '')), 0, 1000); if ($n === '' && $b === '') continue; if ($n === '' || $b === '') $json(['ok' => false, 'error' => t('لكل قالب اسم ونص. أكمل الناقص ثم احفظ.')]); $clean[] = ['n' => $n, 'b' => $b]; } // كان القالب الناقص يُحذف بلا تنبيه
        if (count($clean) > 10) $json(['ok' => false, 'error' => t('الحد الأقصى 10 قوالب.')]);
        save_setting('crm_tpl_' . $wid, json_encode($clean, JSON_UNESCAPED_UNICODE)); log_activity('crm.tpl_save', (string)count($clean));
        $json(['ok' => true, 'tpl' => crm_templates()]);
    }
    // #83 المهام
    if (in_array($action, ['task_add', 'task_done', 'task_del'], true)) {
        if ($action === 'task_add') {
            $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 255); if ($title === '') $json(['ok' => false, 'error' => t('اكتب المهمة.')]);
            $due = crm_local_dt($_POST['due'] ?? ''); if ($due === false) $json(['ok' => false, 'error' => t('التاريخ مش صحيح.')]);
            $to = (int)($_POST['user'] ?? 0) ?: $uid; if ($to !== $uid && (!$canManage || !in_array($to, $memberIds, true))) $json(['ok' => false, 'error' => t('لا يمكنك إسناد المهمة إلى هذا العضو.')]);
            $lid = (int)($_POST['lead'] ?? 0); $ll = $lid ? crm_lead($lid) : null; if ($lid && (!$ll || !crm_can_edit($ll))) $json(['ok' => false, 'error' => t('مش مسموحلك تعدّل العميل ده.')]);
            $lid = $ll ? (int)$ll['id'] : 0;
            db()->prepare('INSERT INTO crm_tasks (workspace_id, user_id, lead_id, title, due_at, created_by) VALUES (?, ?, ?, ?, ?, ?)')->execute([$wid, $to, $ll ? (int)$ll['id'] : null, $title, $due, $uid]);
            if ($to !== $uid) crm_notify($to, $ll ? (int)$ll['id'] : null, 'task', ['%s ضاف لك مهمة: %s', (string)(current_user()['name'] ?? ''), $title]);
            if ($ll) crm_act_add((int)$ll['id'], 'task', note_list([note('أُضيفت مهمة: %s', note_raw($title)), $due ? ' · ' . fmt_date($due, 'd/m H:i') : ''], ''));
        } else {
            $tid = (int)($_POST['task'] ?? 0); $st = db()->prepare('SELECT lead_id, title, due_at, done_at, user_id, created_by FROM crm_tasks WHERE id = ? AND workspace_id = ?'); $st->execute([$tid, $wid]); $tk = $st->fetch() ?: [];
            if (!$tk) $json(['ok' => false, 'error' => t('المهمة غير موجودة.')]);
            $mine = $tk['user_id'] !== null && (int)$tk['user_id'] === $uid; $made = (int)$tk['created_by'] === $uid; $tl = !$mine && !$made && (int)$tk['lead_id'] ? crm_lead((int)$tk['lead_id']) : null;
            if (!$canManage && !$mine && !($action === 'task_done' ? $tk['user_id'] === null && (!$tl || crm_can_edit($tl)) : $made)) $json(['ok' => false, 'error' => t('مالكش صلاحية.')]);
            $lid = (int)($tk['lead_id'] ?? 0); $doneDue = empty($tk['done_at']) ? ($tk['due_at'] ?? null) : null;
            /* كان الحذف مربوطًا بشرط السجل: إنهاء مهمة مستقلة يمسحها، وحذف مهمة عميل لا يحذفها */
            if ($action === 'task_done') db()->prepare('UPDATE crm_tasks SET done_at = IF(done_at IS NULL, NOW(), NULL) WHERE id = ? AND workspace_id = ?')->execute([$tid, $wid]);
            else db()->prepare('DELETE FROM crm_tasks WHERE id = ? AND workspace_id = ?')->execute([$tid, $wid]);
            if ($lid) crm_act_add($lid, 'task', $action === 'task_done' ? note(empty($tk['done_at']) ? 'أُنجزت مهمة: %s' : 'أُعيد فتح مهمة: %s', note_raw((string)$tk['title'])) : note('حُذفت مهمة: %s', note_raw((string)$tk['title'])));
        }
        // المهام والمتابعة حاجة واحدة: المتابعة الجاية = أقرب مهمة مفتوحة ليها ميعاد
        if (!empty($lid)) crm_sync_next_from_tasks((int)$lid, $doneDue ?? null);
        $json(['ok' => true, 'tasks' => crm_tasks_open($uid)]);
    }
    if ($action === 'merge_pair' || $action === 'merge') {
        $a = crm_lead((int)($_POST['a'] ?? 0)); $b = crm_lead((int)($_POST['b'] ?? 0));
        if (!$a || !$b || !crm_can_edit($a) || !crm_can_edit($b)) $json(['ok' => false, 'error' => t('مش مسموحلك تعدّل العميل ده.')]);
        if ($action === 'merge_pair') $json(['ok' => true, 'a' => $out($a), 'b' => $out($b), 'acts' => [count(crm_acts((int)$a['id'])), count(crm_acts((int)$b['id']))]]);
        if ((int)$a['id'] === (int)$b['id']) $json(['ok' => false, 'error' => t('اختر عميلين مختلفين.')]);
        if (!in_array((int)($_POST['keep'] ?? 0), [(int)$a['id'], (int)$b['id']], true)) $json(['ok' => false, 'error' => t('اختر النسخة التي ستبقى.')]);
        $keep = (int)$_POST['keep'] === (int)$b['id'] ? $b : $a; $drop = $keep === $b ? $a : $b;
        $pk = array_filter((array)($_POST['pick'] ?? []), function ($v, $k) use ($canManage) { return $v === 'drop' && ($k !== 'owner_id' || $canManage); }, ARRAY_FILTER_USE_BOTH);
        try { $mok = crm_merge_leads((int)$keep['id'], (int)$drop['id'], $pk); } catch (Throwable $ex) { error_log('crm merge: ' . $ex->getMessage()); $mok = 0; }
        if (!$mok) $json(['ok' => false, 'error' => t('تعذّر دمج العميلين.')]);
        crm_push_ad_stage(crm_lead((int)$keep['id']));
        log_activity('crm.merge', $keep['id'] . ' <- ' . $drop['id']);
        $json(['ok' => true, 'lead' => $out(crm_lead((int)$keep['id'])), 'gone' => (int)$drop['id'], 'trash' => $mok]);
    }
    if ($action === 'restore' && is_array($_POST['trash'] ?? null)) { /* تراجع عن حذف جماعي */
        $n = 0; $er = ''; $tids = array_slice(array_filter(array_map('intval', $_POST['trash'])), 0, 200); foreach ($tids as $x) { $r = crm_trash_restore($x, $uid, $canManage); if (!empty($r['ok'])) $n++; else $er = (string)($r['error'] ?? ''); }
        $json(['ok' => $n > 0, 'done' => $n, 'skip' => count($tids) - $n, 'error' => $er]);
    }
    if ($action === 'restore') $json(crm_trash_restore((int)($_POST['trash'] ?? 0), $uid, $canManage));
    $l = crm_lead((int)($_POST['id'] ?? 0));
    if ($l && in_array($action, ['move_ask', 'move_cancel', 'move_decide'], true)) {
        if (!crm_can_see($l)) $json(['ok' => false, 'error' => t('مش مسموحلك تعدّل العميل ده.')]); $s = function (string $k) { return is_string($_POST[$k] ?? null) ? $_POST[$k] : ''; };
        try {
            if ($action === 'move_ask') crm_move_ask($l, (int)$s('to'), $s('why')); elseif ($action === 'move_cancel') crm_move_cancel($l); else crm_move_decide($l, (int)$s('rid'), $s('yes') === '1', (int)$s('to'), $s('note'));
        } catch (CrmException $ex) { $json(['ok' => false, 'error' => $ex->getMessage()]); }
        $l = crm_lead((int)$l['id']); $json(['ok' => true, 'mv' => crm_move_state($l), 'owner' => (int)$l['owner_id']]);
    }
    if ($l && $action === 'signals' && crm_can_edit($l)) { $json(crm_signals($l, !empty($_POST['fetch']) && can('crm.reveal'))); }
    if ($l && $action === 'acts' && crm_can_see($l)) { $ac = crm_acts((int)$l['id']); $mails = crm_mails((int)$l['id']); $json(['ok' => true, 'acts' => $ac, 'run' => null, 'intel' => crm_intel($l, $ac), 'mails' => $mails, 'deals' => crm_deals((int)$l['id']), 'visits' => crm_visits((int)$l['id'])]); }
    if (!$l || !crm_can_edit($l)) $json(['ok' => false, 'error' => t('مش مسموحلك تعدّل العميل ده.')]);
    if ($action === 'stage') {
        $s = (string)($_POST['stage'] ?? '');
        if (!isset($stages[$s])) $json(['ok' => false, 'error' => t('بيانات ناقصة')]);
        if (!isset(crm_stages_in((string)($l['pipeline'] ?? 'sales'))[$s])) $json(['ok' => false, 'error' => t('هذه المرحلة ليست ضمن مراحل مسار هذا العميل.')]);
        if (crm_stage_set($l, $s, (string)($_POST['lost_reason'] ?? ''))) log_activity('crm.stage', $l['id'] . ' ' . $s);
        $json(['ok' => true, 'lead' => $out(crm_lead((int)$l['id']))]);
    }
    if ($action === 'save') {
        /* حقل لم يُرسل يبقى كما هو؛ والقيمة الخاطئة تُرفض برسالة بدل أن تمسح الموجود بصمت */
        $has = function (string $k) { return isset($_POST[$k]) && is_scalar($_POST[$k]); }; $in = function (string $k, int $n) { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $n); };
        $bad = function (string $m) use ($json) { $json(['ok' => false, 'error' => $m]); };
        $set = [];
        if ($has('name')) { if ($in('name', 255) === '') $bad(t('اكتب الاسم.')); $set['name'] = $in('name', 255); }
        foreach (['company' => 255, 'title' => 255, 'note' => 2000, 'next_note' => 255] as $k => $n) if ($has($k)) $set[$k] = $k === 'next_note' ? crm_next_in($in($k, $n), $l['next_note']) : ($in($k, $n) ?: null);
        if ($has('stage') && !isset($stages[$_POST['stage']])) $bad(t('المرحلة غير موجودة.'));
        $np = $has('pipeline') && isset(crm_pipelines()[$_POST['pipeline']]) ? (string)$_POST['pipeline'] : (string)($l['pipeline'] ?? 'sales'); if ($has('stage') && (string)$_POST['stage'] !== (string)$l['stage'] && !isset(crm_stages_in($np)[$_POST['stage']])) $bad(t('هذه المرحلة ليست ضمن مراحل مسار هذا العميل.'));
        if ($has('value')) { $v = crm_num($_POST['value']); if ($v === false) $bad(t('اكتب القيمة رقمًا صحيحًا.')); if (crm_num_out($v) !== crm_num_out($l['deal_value'])) { if (crm_deals((int)$l['id'])) $bad(t('القيمة محسوبة من الصفقات. عدّلها من الصفقات.')); $set['deal_value'] = $v; } }
        if ($has('email')) { $em = mb_strtolower($in('email', 255)); if ($em !== '' && !filter_var($em, FILTER_VALIDATE_EMAIL)) $bad(t('الإيميل مش صحيح')); if ($em !== mb_strtolower((string)$l['email'])) { $set['email'] = $em ?: null; $set['email_status'] = null; } }
        if ($has('phone') && trim((string)$_POST['phone']) !== (string)$l['phone']) { $raw = trim((string)$_POST['phone']); $ph = $raw === '' ? '' : crm_norm_phone($raw, (string)$l['country']); if ($raw !== '' && $ph === '') $bad(t('الرقم غير صحيح.')); $set['phone'] = $ph ?: null; if ($ph !== '') $set['phone_pending'] = 0; }
        if (($dup = crm_dup_lead((int)$l['id'], (string)($set['phone'] ?? ''), (string)($set['email'] ?? '')))) $bad(crm_dup_msg($dup));
        if ($has('tags')) $set['tags'] = implode(', ', array_slice(array_unique(array_filter(array_map(function ($x) { return mb_substr(trim($x), 0, 30); }, preg_split('/[,،]/u', (string)$_POST['tags'])))), 0, 8)) ?: null;
        if ($has('next_at')) { $nx = crm_local_dt($_POST['next_at']); if ($nx === false) $bad(t('التاريخ مش صحيح.')); $set['next_at'] = $nx; if ($nx === null) $set['next_note'] = null; }
        $owner = (int)$l['owner_id'] ?: null;
        if (can('crm.assign') && $has('owner')) { $o = (int)$_POST['owner']; if ($o && !in_array($o, $memberIds, true) && $o !== (int)$l['owner_id']) $bad(t('هذا العضو لم يعد ضمن فريق العملاء.')); $owner = $o ?: null; }
        if ($has('pipeline')) { if (!isset(crm_pipelines()[$_POST['pipeline']])) $bad(t('طلب غير صحيح.')); $set['pipeline'] = (string)$_POST['pipeline']; }
        if (isset($_POST['cf'])) { $oldCf = json_decode((string)($l['custom'] ?? ''), true) ?: []; $cf = crm_custom_clean((array)$_POST['cf'] + $oldCf); $set['custom'] = $cf ? json_encode($cf, JSON_UNESCAPED_UNICODE) : null; }
        if ($set) db()->prepare('UPDATE crm_leads SET ' . implode(', ', array_map(function ($k) { return "$k = ?"; }, array_keys($set))) . ' WHERE id = ? AND workspace_id = ?')->execute(array_merge(array_values($set), [(int)$l['id'], $wid]));
        if ($owner !== ((int)$l['owner_id'] ?: null)) {
            crm_move_apply([$l], $owner);
            $hn = $in('handoff', 500); $toName = (string)(array_column($members, 'name', 'id')[$owner] ?? '');
            crm_act_add((int)$l['id'], 'note', $owner ? note_list(['🤝 ', note('اتسلّم لـ %s', note_raw($toName)), $hn !== '' ? ': ' . $hn : ''], '') : note('أُزيل المسؤول'));
            if ($owner && $owner !== $uid) crm_notify($owner, (int)$l['id'], 'handoff', ['%s سلّمك العميل %s', (string)(current_user()['name'] ?? ''), $l['name'] . ($hn !== '' ? ' - ' . $hn : '')]);
        }
        if (isset($set['pipeline']) && $np !== (string)($l['pipeline'] ?? 'sales')) { crm_pipe_settle((int)$l['id']); $l = crm_lead((int)$l['id']); }
        $chg = $has('stage') && crm_stage_set($l, (string)$_POST['stage'], (string)($_POST['lost_reason'] ?? ''));
        crm_auto_tag(crm_lead((int)$l['id']));
        log_activity('crm.save', $l['id'] . ' ' . implode(',', array_keys($set)));
        $nl = crm_lead((int)$l['id']);
        if (!$chg && array_key_exists('deal_value', $set)) crm_push_ad_stage($nl);
        $json(['ok' => true, 'lead' => $out($nl)]);
    }
    if (in_array($action, ['enrich', 'seqs', 'seq_add'], true)) {
        if (!crm_has_key()) $json(['ok' => false, 'error' => t('اربط حساب Apollo.io من التكاملات الأول.')]);
        if (!can('crm.reveal')) $json(['ok' => false, 'error' => t('مالكش صلاحية الكشف.')]); /* التسلسل يرسل من حساب Apollo نفسه، فيحتاج الصلاحية نفسها */
        try {
            if ($action === 'enrich') {
                $prefs = crm_prefs();
                $r = crm_reveal_guard($prefs, function () use ($l, $prefs) { return crm_enrich_lead($l, $prefs); });
                $json(['ok' => true, 'got' => $r['got'], 'pending' => $r['pending'], 'lead' => $out(crm_lead((int)$l['id']))]);
            }
            if ($action === 'seqs') $json(['ok' => true] + crm_sequences());
            $seq = (string)($_POST['seq'] ?? ''); $acc = (string)($_POST['acc'] ?? '');
            if (!preg_match('/^[\w-]{1,64}$/', $seq) || !preg_match('/^[\w-]{1,64}$/', $acc)) $json(['ok' => false, 'error' => t('بيانات ناقصة')]);
            crm_add_to_sequence($l, $seq, $acc, mb_substr((string)($_POST['seq_name'] ?? ''), 0, 120));
            $json(['ok' => true, 'lead' => $out(crm_lead((int)$l['id'])), 'acts' => crm_acts((int)$l['id'])]);
        } catch (CrmException $ex) {
            $json(['ok' => false, 'error' => $ex instanceof CrmPlanException && $action !== 'enrich' ? t('خطة Apollo بتاعتك مش بتسمح بالعملية دي. الـ Sequences محتاجة خطة مدفوعة و Master Key.') . ' (' . $ex->getMessage() . ')' : $ex->getMessage()]);
        } catch (Throwable $ex) { $fail($ex, t('تعذّر الاتصال بـ Apollo. حاول مرة أخرى.')); }
    }
    if ($action === 'deal_move') {
        $q = db()->prepare('SELECT * FROM crm_deals WHERE id = ? AND workspace_id = ? AND lead_id = ?'); $q->execute([(int)($_POST['deal'] ?? 0), $wid, (int)$l['id']]); $dv = $q->fetch(); if (!$dv) $json(['ok' => false, 'error' => t('الصفقة غير موجودة.')]);
        $to = crm_lead((int)($_POST['to'] ?? 0)); if (!$to || !crm_can_edit($to)) $json(['ok' => false, 'error' => t('مش مسموحلك تعدّل العميل ده.')]); if ((int)$to['id'] === (int)$l['id']) $json(['ok' => false, 'error' => t('اختر عميلين مختلفين.')]);
        opp_move($l, $to, $dv); $json(['ok' => true]);
    }
    if ($action === 'deal_save' || $action === 'deal_del') {
        $did = (int)($_POST['deal'] ?? 0); $old = null;
        if ($did) { $q = db()->prepare('SELECT * FROM crm_deals WHERE id = ? AND workspace_id = ? AND lead_id = ?'); $q->execute([$did, $wid, (int)$l['id']]); $old = $q->fetch() ?: null; }
        if (($did || $action === 'deal_del') && !$old) $json(['ok' => false, 'error' => t('الصفقة غير موجودة.')]);
        if ($action === 'deal_del') { crm_act_add((int)$l['id'], 'note', note('حُذفت الصفقة: %s', note_raw((string)$old['title']))); log_activity('crm.deal_del', $l['id'] . ' ' . $did); db()->prepare('DELETE FROM settings WHERE name = ?')->execute(['crm_deal_items_' . $did]); db()->prepare('DELETE FROM settings WHERE name = ?')->execute(['crm_doc_' . $did]); db()->prepare('DELETE FROM crm_deals WHERE id = ? AND workspace_id = ? AND lead_id = ?')->execute([$did, $wid, (int)$l['id']]); $dn = db()->prepare('SELECT COUNT(*) FROM crm_deals WHERE workspace_id = ? AND lead_id = ?'); $dn->execute([$wid, (int)$l['id']]); if (!(int)$dn->fetchColumn()) db()->prepare('UPDATE crm_leads SET deal_value = NULL WHERE id = ? AND workspace_id = ?')->execute([(int)$l['id'], $wid]); } // آخر صفقة اتمسحت
        else {
            $title = mb_substr(trim((string)($_POST['title'] ?? '')), 0, 190); if ($title === '') $json(['ok' => false, 'error' => t('اكتب اسم الصفقة.')]);
            $val = crm_num($_POST['value'] ?? ''); if ($val === false) $json(['ok' => false, 'error' => t('اكتب القيمة رقمًا صحيحًا.')]); $val = (float)$val;
            $stt = isset(crm_deal_statuses()[$_POST['status'] ?? '']) ? $_POST['status'] : 'open';
            $close = trim((string)($_POST['close_at'] ?? '')) ?: null; if ($close !== null && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $close, $cm) || !checkdate((int)$cm[2], (int)$cm[3], (int)$cm[1]))) $json(['ok' => false, 'error' => t('التاريخ مش صحيح.')]);
            $ex = []; foreach (['ref' => 120, 'our_ref' => 120, 'phase' => 60, 'note' => 4000] as $k => $m) if (isset($_POST[$k]) && is_string($_POST[$k])) $ex[$k] = mb_substr(trim($_POST[$k]), 0, $m); // ما لم يُرسل يبقى كما هو
            if (isset($ex['ref'])) { $ex['ref_key'] = opp_key($ex['ref']);
                if ($ex['ref_key'] !== '' && $ex['ref_key'] !== (string)($old['ref_key'] ?? '') && empty($_POST['force']) && ($dx = array_values(array_filter(opp_dups($wid, [$ex['ref_key']])[$ex['ref_key']] ?? [], function ($r) use ($did) { return $r['id'] !== $did; })))) $json(['ok' => false, 'dup' => array_slice($dx, 0, 3), 'error' => t('رقم العميل نفسه مسجّل في فرصة أخرى.')]); }
            if ($did) db()->prepare("UPDATE crm_deals SET title = ?, value = ?, close_at = ?, closed_at = IF(? = 'open', NULL, IF(status = ?, closed_at, NOW())), owner_id = IF(? = 'won' AND status <> 'won', COALESCE(?, owner_id), owner_id), status = ? WHERE id = ? AND workspace_id = ? AND lead_id = ?")->execute([$title, $val, $close, $stt, $stt, $stt, (int)$l['owner_id'] ?: null, $stt, $did, $wid, (int)$l['id']]);
            else {
                // قيمة مكتوبة على العميل قبل أول صفقة: بيع سابق يبقى صفقة بتاريخه، وتقدير يُذكر في السجل قبل أن تحل محله الصفقات
                $past = crm_past_sale($l, $val, $stt);
                db()->prepare('INSERT INTO crm_deals (workspace_id, lead_id, owner_id, title, value, status, close_at, closed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute([$wid, (int)$l['id'], (int)$l['owner_id'] ?: ($uid ?: null), $title, $val, $stt, $close, $stt === 'open' ? null : ($stt === 'won' && $l['stage'] === 'won' && !empty($l['won_at']) && !$past && (float)$l['deal_value'] === $val && !crm_deals((int)$l['id']) ? (string)$l['won_at'] : date('Y-m-d H:i:s'))]); $did = (int)db()->lastInsertId(); }
            if ($ex) db()->prepare('UPDATE crm_deals SET ' . implode(' = ?, ', array_keys($ex)) . ' = ? WHERE id = ? AND workspace_id = ?')->execute(array_merge(array_values($ex), [$did, $wid]));
            if (!$old || (string)$old['title'] !== $title || (float)$old['value'] !== (float)$val || $old['status'] !== $stt) crm_act_add((int)$l['id'], 'note', note_list(['💼 ' . $title . ' · ' . crm_num_out($val) . ' · ', note_by(function () use ($stt) { return crm_deal_statuses()[$stt]; })], ''));
            // أول صفقة تتقفل بنجاح بتنقل العميل لـ "بقى عميل"
            if ($stt === 'won' && $l['stage'] !== 'won') $pushWon = crm_stage_set($l, 'won');
        }
        crm_deals_rollup((int)$l['id']);
        if ((!empty($pushWon) || $l['stage'] === 'won') && function_exists('crm_push_ad_stage') && ($fresh = crm_lead((int)$l['id']))) { try { crm_push_ad_stage($fresh); } catch (Throwable $e) {} } // منصة الإعلانات تعرف إنه اشترى، بالقيمة الجديدة
        $json(['ok' => true, 'deals' => crm_deals((int)$l['id']), 'lead' => $out(crm_lead((int)$l['id']))]);
    }
    if ($action === 'track_link') {
        $u = trim((string)($_POST['url'] ?? '')) ?: (string)setting('crm_site_url_' . $wid, '');
        if (!preg_match('~^https?://~i', $u) || !filter_var(preg_replace('/[^\x20-\x7e]/', 'x', $u), FILTER_VALIDATE_URL)) $json(['ok' => false, 'error' => t('اكتب رابط يبدأ بـ https://')]);
        $json(['ok' => true, 'link' => crm_track_link($l, $u)]);
    }
    if ($action === 'send_email') {
        if (trim((string)($_POST['body'] ?? '')) === '') $json(['ok' => false, 'error' => t('اكتب نص الرسالة.')]);
        $q = db()->prepare('SELECT COUNT(*) FROM crm_mails WHERE workspace_id = ? AND lead_id = ? AND created_at >= ?'); $q->execute([$wid, (int)$l['id'], date('Y-m-d H:i:s', time() - 30)]);
        if ((int)$q->fetchColumn()) $json(['ok' => false, 'error' => t('أُرسلت رسالة لهذا العميل قبل لحظات. انتظر نصف دقيقة.')]); /* ضغطة مزدوجة */
        try { crm_send_email($l, crm_fill_vars((string)($_POST['subject'] ?? ''), $l), crm_fill_vars(trim((string)$_POST['body']), $l)); }
        catch (MailException $ex) { $json(['ok' => false, 'error' => $ex->getMessage()]); }
        catch (Throwable $ex) { $fail($ex, t('تعذّر إرسال الرسالة. راجع إعدادات البريد ثم حاول.')); }
        log_activity('crm.email', (string)$l['id']);
        $json(['ok' => true, 'lead' => $out(crm_lead((int)$l['id'])), 'acts' => crm_acts((int)$l['id']), 'mails' => crm_mails((int)$l['id'])]);
    }
    if ($action === 'next_quick') {
        // "⏰ بعدين": المتابعة بكرة الساعة 11 بتوقيت الشركة
        $w = (string)($_POST['when'] ?? ''); $tz = new DateTimeZone(site_timezone());
        if (!in_array($w, ['none', 'today', '1d', '3d', 'week', 'days', ''], true)) $json(['ok' => false, 'error' => t('طلب غير صحيح.')]);
        if ($w === 'none') db()->prepare('UPDATE crm_leads SET next_at = NULL, next_note = NULL WHERE id = ?')->execute([(int)$l['id']]);
        else {
            if ($w === 'today') { $d = new DateTime('today 16:00', $tz); if ($d < new DateTime('now', $tz)) $d = (new DateTime('now', $tz))->modify('+1 hour'); }
            else { $days = $w === '3d' ? 3 : ($w === 'week' ? 7 : max(1, min(30, (int)($_POST['days'] ?? 1)))); $d = (new DateTime('today 11:00', $tz))->modify("+$days days"); }
            db()->prepare('UPDATE crm_leads SET next_at = ? WHERE id = ?')->execute([$d->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s'), (int)$l['id']]);
        }
        $json(['ok' => true, 'lead' => $out(crm_lead((int)$l['id']))]);
    }
    // #76 ملاحظة صوتية
    if ($action === 'voice') {
        $f = $_FILES['audio'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 6 * 1024 * 1024) $json(['ok' => false, 'error' => t('التسجيل كبير أو مااترفعش (الحد 6 ميجا).')]);
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        $ext = ['audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'audio/mp4' => 'm4a', 'video/mp4' => 'm4a', 'audio/mpeg' => 'mp3', 'audio/x-m4a' => 'm4a'][$mime] ?? '';
        if ($ext === '') $json(['ok' => false, 'error' => t('نوع الملف مش صوت.')]);
        $dir = media_dir($wid) . '/voice'; if (!is_dir($dir)) @mkdir($dir, 0750, true);
        if (!is_dir($dir) || !is_writable($dir)) $json(['ok' => false, 'error' => t('حصلت مشكلة في الحفظ.')]);
        $name = (int)$l['id'] . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) $json(['ok' => false, 'error' => t('حصلت مشكلة في الحفظ.')]);
        $sec = max(0, min(3600, (int)($_POST['sec'] ?? 0)));
        crm_act_add((int)$l['id'], 'note', '🎙 voice:' . $name . ' ' . gmdate($sec >= 3600 ? 'H:i:s' : 'i:s', $sec) . (trim((string)($_POST['body'] ?? '')) !== '' ? "\n" . mb_substr(trim((string)$_POST['body']), 0, 1500) : ''));
        $json(['ok' => true, 'acts' => crm_acts((int)$l['id'])]);
    }
    if ($action === 'pin') { db()->prepare('UPDATE crm_leads SET pinned = 1 - pinned WHERE id = ? AND workspace_id = ?')->execute([(int)$l['id'], $wid]); $json(['ok' => true, 'lead' => $out(crm_lead((int)$l['id']))]); }
    if ($action === 'log') {
        // تسجيل تواصل؛ أول تواصل مع عميل جديد بينقله لـ "اتكلمنا معاه" لوحده
        $k = (string)($_POST['kind'] ?? '');
        if (!isset(crm_act_kinds()[$k]) || $k === 'stage') $json(['ok' => false, 'error' => t('بيانات ناقصة')]);
        $oc = (string)($_POST['outcome'] ?? ''); $ocs = crm_call_outcomes();
        $typed = trim((string)($_POST['body'] ?? '')); $body = isset($ocs[$oc]) ? note_list(['[', note(CRM_OUTCOMES[$oc]), ']' . ($typed !== '' ? ' ' . $typed : '')], '') : crm_typed($typed);
        if ($oc !== '' && ($k !== 'call' || !isset($ocs[$oc]))) $json(['ok' => false, 'error' => t('نتيجة المكالمة غير معروفة.')]);
        if ($k === 'note' && $body === '') $json(['ok' => false, 'error' => t('اكتب الملاحظة.')]);
        /* الاتصال من الصف: يُسجَّل عند الضغط، ثم تُلحق النتيجة بالسجل نفسه */
        $of = 0; if ($k === 'call' && (int)($_POST['of'] ?? 0)) { $st = db()->prepare("SELECT id FROM crm_acts WHERE id = ? AND workspace_id = ? AND lead_id = ? AND user_id <=> ? AND kind = 'call' AND body IS NULL AND created_at > NOW() - INTERVAL 1 DAY"); $st->execute([(int)$_POST['of'], $wid, (int)$l['id'], $uid]); $of = (int)$st->fetchColumn(); }
        if ($of) db()->prepare('UPDATE crm_acts SET body = ? WHERE id = ?')->execute([note_fit($body, 2000) ?: null, $of]);
        elseif (crm_act_again((int)$l['id'], $k, $body)) $json(['ok' => true, 'again' => true, 'lead' => $out($l)]);
        else crm_act_add((int)$l['id'], $k, $body);
        if ($k === 'call' && $oc === '' && !empty($_POST['pending'])) { $act = (int)db()->lastInsertId(); db()->prepare('UPDATE crm_leads SET last_contact_at = NOW() WHERE id = ?')->execute([(int)$l['id']]); $json(['ok' => true, 'act' => $act, 'lead' => $out(crm_lead((int)$l['id']))]); }
        if ($k === 'note' && function_exists('crm_mentions')) crm_mentions($typed, (int)$l['id']);
        if ($k === 'call' && in_array($oc, ['no_answer', 'busy'], true)) {
            // محاولة تانية بكرة في نفس الوقت تقريبًا
            $ra = date('Y-m-d H:i:s', strtotime('+1 day')); db()->prepare('UPDATE crm_leads SET next_note = IF(next_at IS NULL OR next_at > ? OR next_at < NOW(), ?, next_note), next_at = IF(next_at IS NULL OR next_at > ? OR next_at < NOW(), ?, next_at) WHERE id = ?')->execute([$ra, note('محاولة اتصال تانية (%s)', note(CRM_OUTCOMES[$oc])), $ra, $ra, (int)$l['id']]); // متابعة أقرب (زي اجتماع) تفضل
        }
        $keep = '';
        if ($k === 'call' && $oc === 'wrong') {
            // يُحذف الرقم الذي اتُّصل به وحده؛ وإن لم يُعرف وللعميل أكثر من رقم فلا يُحذف شيء
            $all = array_values(array_filter(array_merge([(string)$l['phone']], json_decode((string)($l['phones'] ?? ''), true) ?: []), 'strlen'));
            $dg = function ($x) { return substr(preg_replace('/\D+/', '', (string)$x), -9); };
            $num = $dg($_POST['num'] ?? ''); $bad = count($all) === 1 && $num === '' ? $all : ($num === '' ? [] : array_values(array_filter($all, function ($x) use ($dg, $num) { return $dg($x) === $num; })));
            if ($bad) {
                $left = array_values(array_diff($all, $bad)); $first = array_shift($left);
                crm_act_add((int)$l['id'], 'note', note('الرقم الخاطئ الذي أُزيل: %s', implode('، ', $bad)));
                db()->prepare('UPDATE crm_leads SET phone = ?, phones = ? WHERE id = ?')->execute([$first, $left ? json_encode($left) : null, (int)$l['id']]);
            } elseif ($all) $keep = t('سُجّلت النتيجة ولم يُحذف أي رقم. احذف الرقم الخاطئ من بيانات التواصل.');
        }
        if ($k === 'call' && function_exists('crm_on_call_outcome')) crm_on_call_outcome($l, $oc);
        if ($k !== 'note' && $l['stage'] === 'new' && !in_array($oc, ['no_answer', 'busy', 'wrong'], true)) {
            crm_stage_set($l, 'contacted');
        }
        if (!in_array($k, ['note', 'task'], true)) db()->prepare('UPDATE crm_leads SET last_contact_at = NOW() WHERE id = ?')->execute([(int)$l['id']]); /* الملاحظة الداخلية ليست تواصلًا */
        $json(['ok' => true, 'keep' => $keep, 'lead' => $out(crm_lead((int)$l['id'])), 'acts' => crm_acts((int)$l['id'])]);
    }
    if ($action === 'delete' && $canManage) {
        try { $trashId = crm_delete_lead($l, $uid); } catch (Throwable $ex) { $fail($ex, t('تعذّر حذف العميل. لم يتغيّر شيء.')); }
        log_activity('crm.delete', $l['id'] . ' ' . $l['name']);
        $json(['ok' => true, 'trash' => $trashId]);
    }
    $json(['ok' => false, 'error' => t('بيانات ناقصة')]);
}

// تشغيل الملاحظة الصوتية (للي بيشوف العميل بس)
if (preg_match('/^(\d+)_[0-9a-f]{16}\.(webm|ogg|m4a|mp3)$/', (string)($_GET['voice'] ?? ''), $vm)) {
    $vl = crm_lead((int)$vm[1]); $vf = media_dir($wid) . '/voice/' . $_GET['voice'];
    $vOk = function ($l) { return $l && crm_can_see($l); }; $see = $vOk($vl);
    if (!$see) foreach (crm_voice_leads($wid, (string)$_GET['voice']) as $x) if ($vOk(crm_lead($x))) { $see = true; break; } // تسجيل عميل دُمج في بطاقة أخرى
    if (!$see || !is_file($vf)) { http_response_code(404); exit; }
    header('Content-Type: ' . ['webm' => 'audio/webm', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4', 'mp3' => 'audio/mpeg'][$vm[2]]); header('Cache-Control: private, max-age=86400'); header('X-Content-Type-Options: nosniff'); header('Accept-Ranges: bytes');
    $sz = (int)filesize($vf); $f0 = 0; $f1 = $sz - 1; session_write_close(); /* Range: بدونه لا يعمل التسجيل على Safari ولا التقديم */
    if (preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $rg) && $rg[1] . $rg[2] !== '') {
        if ($rg[1] === '') $f0 = max(0, $sz - (int)$rg[2]); else { $f0 = (int)$rg[1]; if ($rg[2] !== '') $f1 = min($f1, (int)$rg[2]); }
        if ($f0 > $f1) { http_response_code(416); header("Content-Range: bytes */$sz"); exit; }
        http_response_code(206); header("Content-Range: bytes $f0-$f1/$sz"); }
    header('Content-Length: ' . ($f1 - $f0 + 1)); $h = fopen($vf, 'rb'); fseek($h, $f0); $left = $f1 - $f0 + 1;
    while ($left > 0 && !feof($h)) { $b = fread($h, min(65536, $left)); $left -= strlen($b); echo $b; } fclose($h); exit;
}
// الموظف العادي بيشوف بتوعه واللي من غير مسؤول، والمدير بيشوف الكل
$where = 'workspace_id = ?';
$args = [$wid];
if (!crm_sees_all()) { $where .= ' AND (owner_id = ?' . crm_free_sql('owner_id') . ')'; $args[] = $uid; }
// الصفحة اتدمجت في "العملاء المستهدفين": أي رابط قديم (#lead-ID أو ?lead= أو طابور الاتصال) بيفتح نفس العميل هناك
if (($_GET['export'] ?? '') !== 'csv') {
    $to = url('prospects'); header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><script' . csp_nz() . '>var u=' . json_encode($to) . ',m=location.hash.match(/^#lead-(\\d+)/),q=new URLSearchParams(location.search);'
        . 'if(m)u+="&lead="+m[1];else if(q.get("lead"))u+="&lead="+encodeURIComponent(q.get("lead"));if(q.get("go")==="queue")u+="&queue=1";location.replace(u);</script><noscript><a href="' . e($to) . '">' . e(t('العملاء المستهدفين')) . '</a></noscript>';
    exit;
}
if (!can('crm.export') && !is_ws_owner()) { http_response_code(403); exit(e(t('لا تملك صلاحية تصدير بيانات العملاء.'))); }
$pipes = crm_pipelines(); $curPl = isset($pipes[$_GET['pl'] ?? '']) ? (string)$_GET['pl'] : '';
if (count($pipes) > 1 && $curPl !== '') { $where .= " AND COALESCE(NULLIF(pipeline, ''), 'sales') = ?"; $args[] = $curPl; } /* دون pl: كل المسارات، لا المبيعات وحدها */
$q = db()->prepare("SELECT COUNT(*) FROM crm_leads WHERE $where"); $q->execute($args); log_activity('crm.export', (string)(int)$q->fetchColumn());
$st = db()->prepare("SELECT * FROM crm_leads WHERE $where ORDER BY COALESCE(pinned, 0) DESC, (next_at IS NULL), next_at, id DESC"); $st->execute($args);
session_write_close(); @set_time_limit(300);
header('Content-Type: text/csv; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
header('Content-Disposition: attachment; filename="leads-' . fmt_date(date('Y-m-d H:i:s'), 'Y-m-d') . '.csv"');
$f = fopen('php://output', 'w'); fwrite($f, "\xEF\xBB\xBF"); $names = array_column($members, 'name', 'id'); $dt = function ($v) { return $v ? fmt_date((string)$v, 'Y-m-d H:i') : ''; };
fputcsv($f, csv_safe([t('الاسم'), t('المسمى'), t('الشركة'), t('الإيميل'), t('الرقم'), t('الدولة'), t('المرحلة'), t('المصدر'), t('القيمة'), t('المسؤول'), t('المتابعة الجاية'), t('التاجات'), t('ملاحظة'), t('اتضاف')]));
while ($r = $st->fetch()) fputcsv($f, csv_safe([$r['name'], $r['title'], $r['company'], $r['email'], $r['phone'], crm_country_label((string)$r['country']), crm_stage_name($r), $sources[$r['source']] ?? $r['source'], crm_num_out($r['deal_value']), $names[$r['owner_id']] ?? '', $dt($r['next_at']), $r['tags'], $r['note'], $dt($r['created_at'])]));
fclose($f); exit;

// واجهة الصفحة القديمة اتشالت: الصفحة دي بقت API لنافذة العميل + تصدير CSV بس، والعرض في صفحة العملاء (prospects)
