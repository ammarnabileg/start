<?php
$err = null;
$z = zernio_or_null($err);
$apiError = null;

$fxd = getenv('UI_FIXTURES'); $fx = $fxd && PHP_SAPI === 'cli-server' && is_file($fxd . '/calls.json') ? json_decode((string)file_get_contents($fxd . '/calls.json'), true) : null;

// رابط تسجيل مكالمة: نتأكد أنها للشركة، ونسجّل من استمع، ثم نطلب رابطًا جديدًا (الروابط تنتهي بعد دقائق)
$recUrl = function (string $id) use ($z): string {
    $c = ph_call($z, $id);
    $u = ph_https(ph_call_recording($z, $id));
    if ($u !== '') log_activity('call.recording', (string)($c['from'] ?? '') . ' -> ' . (string)($c['to'] ?? ''));
    return $u;
};
if ($z && !empty($_GET['rec']) && is_string($_GET['rec'])) {
    try {
        $u = $recUrl($_GET['rec']);
        if ($u !== '') redirect($u);
        flash('error', t('مفيش تسجيل للمكالمة دي.'));
    } catch (ZernioException $ex) {
        flash('error', ph_err($ex));
    }
    redirect(url('calls'));
}

// ===== واجهة تفاعلية: طلبات JSON من غير تحميل الصفحة =====
$cj = function (array $d, int $c = 200) { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); exit(json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)); };
$leadOk = module_enabled('crm') && can('crm.view');
/** عميل بهذا الرقم يحق للعضو رؤيته */
$leadBy = function (string $ph) use ($leadOk): ?array {
    if (!$leadOk || $ph === '') return null;
    $st = db()->prepare("SELECT id, name, company, stage, owner_id FROM crm_leads WHERE workspace_id = ? AND phone IN (?, ?) ORDER BY updated_at DESC LIMIT 10"); $st->execute([(int)ws('id'), $ph, ltrim($ph, '+')]);
    foreach ($st->fetchAll() as $r) if (crm_can_edit($r)) return $r;
    return null;
};
$aj = (string)($_GET['ajax'] ?? '');
if ($aj !== '') {
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close(); // لا نحجز بقية صفحات العضو أثناء انتظار الخدمة
    if (!$z && !$fx) $cj(['ok' => false, 'error' => t('لم يُنفّذ الطلب: خدمة الاتصال غير مربوطة بهذه الشركة.')], 409);
    try {
        if ($aj === 'estimate') {
            if (!can('phone.spend')) $cj(['ok' => false, 'error' => t('المكالمات وإعداداتها لصاحب الشركة بس لأنها بتكلف فلوس.')], 403);
            $to = ph_e164((string)($_GET['to'] ?? '')); $from = ph_e164((string)($_GET['from'] ?? ''));
            if ($to === '') $cj(['ok' => false, 'error' => t('اكتب رقم العميل بالصيغة الدولية.')]);
            $es = $fx ? ($fx['estimate'] ?? []) : ph_call_estimate($z, $to, $from);
            $pm = $es['perMinuteUsd'] ?? $es['breakdown']['billableCostUSD'] ?? $es['estimate']['cost'] ?? null; // غير معروف ≠ مجاني
            $cj(['ok' => true, 'perMin' => is_numeric($pm) ? (float)$pm : null, 'country' => (string)($es['destinationCountry'] ?? '')]);
        }
        if ($aj === 'rec') {
            $u = $fx ? ph_https($fx['recording'] ?? '') : $recUrl((string)($_GET['id'] ?? ''));
            $cj(['ok' => $u !== '', 'url' => $u, 'error' => $u !== '' ? '' : t('لا يوجد تسجيل لهذه المكالمة.')]);
        }
        if ($aj === 'leads') {
            if (!$leadOk) $cj(['ok' => true, 'items' => []]);
            $q = mb_substr(trim(ph_digits((string)($_GET['q'] ?? ''))), 0, 60); if (mb_strlen($q) < 2) $cj(['ok' => true, 'items' => []]);
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $dg = preg_replace('/\D/', '', $q); $own = can('crm.manage') ? '' : ' AND (owner_id = ' . (int)(current_user()['id'] ?? 0) . crm_free_sql('owner_id') . ')';
            $st = db()->prepare("SELECT id, name, company, phone FROM crm_leads WHERE workspace_id = ? AND phone IS NOT NULL AND phone <> '' AND (name LIKE ? OR company LIKE ?" . (strlen($dg) >= 3 ? " OR REPLACE(phone, '+', '') LIKE ?" : '') . ")" . $own . " ORDER BY updated_at DESC LIMIT 8");
            $p = [(int)ws('id'), $like, $like]; if (strlen($dg) >= 3) $p[] = '%' . $dg . '%'; $st->execute($p);
            $cj(['ok' => true, 'items' => array_map(function ($r) { return ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'co' => (string)$r['company'], 'phone' => (string)$r['phone']]; }, $st->fetchAll())]);
        }
        if ($aj === 'lead') {
            $r = $leadBy(ph_e164((string)($_GET['phone'] ?? '')));
            $cj(['ok' => true, 'lead' => $r ? ['id' => (int)$r['id'], 'name' => (string)$r['name'], 'co' => (string)$r['company'], 'url' => url('prospects', ['lead' => (int)$r['id']])] : null]);
        }
        if ($aj === 'latest') {
            $to = ph_e164((string)($_GET['to'] ?? '')); $from = ph_e164((string)($_GET['from'] ?? '')); $since = strtotime((string)($_GET['since'] ?? '')) ?: 0;
            Zernio::$noCache = true; // متابعة حيّة: النسخة المؤقتة (30 ثانية) تعرض حالة قديمة
            $list = $fx ? [] : (ph_calls($z, ['direction' => 'outbound', 'limit' => 20])['calls'] ?? []);
            foreach ($list as $c) if (ph_call_ok((array)$c) && ph_e164((string)($c['to'] ?? '')) === $to && ($from === '' || ph_e164((string)($c['from'] ?? '')) === $from) && (strtotime((string)($c['startedAt'] ?? $c['createdAt'] ?? '')) ?: 0) >= $since - 5) $cj(['ok' => true, 'call' => ['id' => (string)($c['_id'] ?? ''), 'status' => (string)($c['status'] ?? ''), 'end' => (string)($c['endReason'] ?? ''), 'dur' => (int)($c['durationSeconds'] ?? 0)]]);
            $cj(['ok' => true, 'call' => null]);
        }
    } catch (ZernioException $ex) { $cj(['ok' => false, 'error' => ph_err($ex)]); }
    catch (Throwable $ex) { error_log('calls ajax: ' . $ex->getMessage()); $cj(['ok' => false, 'error' => t('حدث خطأ غير متوقع. حاول مرة أخرى.')], 500); }
    $cj(['ok' => false, 'error' => t('طلب غير صحيح.')], 400);
}

/** طلب مكالمة مدفوعة: كل الفحوص هنا، للوحة التفاعلية وللنموذج العادي معًا. يرجع نص الخطأ أو null */
$place = function () use ($z, $fx, $leadBy, &$leadId): ?string {
    if (!can('phone.spend')) return t('المكالمات وإعداداتها لصاحب الشركة بس لأنها بتكلف فلوس.');
    if (!$z && !$fx) return t('لم يُنفّذ الطلب: خدمة الاتصال غير مربوطة بهذه الشركة.');
    $to = ph_e164((string)($_POST['to'] ?? '')); $from = ph_e164((string)($_POST['from'] ?? '')); $fwd = ph_e164((string)($_POST['forward'] ?? '')); $claim = null;
    try {
        $mine = array_map(function ($n) { return ph_e164((string)($n['phoneNumber'] ?? '')); }, ph_voice_numbers($fx ? ($fx['numbers'] ?? []) : (ph_numbers($z)['numbers'] ?? [])));
        if (!in_array($from, $mine, true) || $to === '') return t('اختار رقم من أرقامك واكتب رقم صحيح بالصيغة الدولية.');
        if (empty($_POST['confirm'])) return t('لازم تعلّم على مربع التأكيد إن المكالمة بتتحسب.');
        if ($fwd === '') return t('اكتب رقم جوالك في «حوّلها إلى» حتى تصلك المكالمة.');
        if ($to === $from || $fwd === $to || $fwd === $from) return t('يجب أن تكون الأرقام الثلاثة مختلفة: رقم الشركة، ورقم العميل، ورقم جوالك.');
        if (!ph_claim('call', $from . '|' . $to, 180)) return t('طُلبت مكالمة إلى هذا الرقم قبل لحظات. انتظر حتى ثلاث دقائق قبل إعادة الاتصال.');
        $claim = $from . '|' . $to;
        if (!ph_quota('call', 10, 60)) { ph_unclaim('call', $claim); return t('طلبت مكالمات كثيرة خلال دقيقة. انتظر قليلًا ثم تابع.'); }
        $body = ['to' => $to, 'fromNumber' => $from, 'forwardTo' => 'tel:' . $fwd];
        $g = trim((string)($_POST['greeting'] ?? '')); if ($g !== '') $body['greeting'] = mb_substr($g, 0, 1000);
        if (session_status() === PHP_SESSION_ACTIVE && !empty($_POST['action']) && $_POST['action'] === 'call_json') session_write_close();
        if (!$fx) sess_free(function () use ($z, $body) { return ph_place_call($z, $body); });
        ph_unclaim('call', $claim); ph_claim('call', $claim, 60); // الحجز أطول من مهلة الطلب (120 ثانية)، ويقصر بعد نجاح مؤكد
        log_activity('call.place', $from . ' -> ' . $to);
        $l = $leadBy($to); // النشاط يُكتب في ملف عميل يحق للعضو تعديله فقط
        if ($l) { $leadId = (int)$l['id']; crm_act_add($leadId, 'call', note('مكالمة من رقم الشركة %s', $from)); }
        return null;
    } catch (ZernioException $ex) {
        if ($claim) { if (ph_unknown($ex)) log_activity('call.unknown', $from . ' -> ' . $to); else ph_unclaim('call', $claim); }
        return ph_err($ex, $claim !== null);
    }
};
$leadId = 0;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'cw_set') {
        if (!can('phone.spend') || !module_enabled('crm')) { flash('error', t('لا تملك صلاحية تغيير هذا الإعداد.')); redirect(url('calls')); }
        cw_set((int)ws('id'), 'call', !empty($_POST['on'])); log_activity('call.missed_task', !empty($_POST['on']) ? 'on' : 'off'); flash('success', !empty($_POST['on']) ? t('فُعّلت المتابعة. تُضاف مهمة لكل مكالمة فائتة جديدة من الآن.') : t('أُوقفت المتابعة.')); redirect(url('calls'));
    }
    if ($action === 'call_json') {
        $at = gmdate('Y-m-d\TH:i:s\Z'); $e1 = $place();
        $cj($e1 === null ? ['ok' => true, 'at' => $at, 'lead' => $leadId] : ['ok' => false, 'error' => $e1], $e1 !== null && !can('phone.spend') ? 403 : 200);
    }
    $back = url('calls');
    try {
        if (!can('phone.spend')) {
            flash('error', t('المكالمات وإعداداتها لصاحب الشركة بس لأنها بتكلف فلوس.'));
        } elseif ($action === 'call') {
            $e1 = $place();
            flash($e1 === null ? 'success' : 'error', $e1 ?? t('المكالمة بتتطلب دلوقتي. هتظهر في السجل.'));
            if ($e1 !== null) $back = url('calls', ['dial' => 1]);
        } elseif ($action === 'settings' && $z) {
            $fwdRaw = trim((string)($_POST['forward'] ?? ''));
            $fwd = ph_e164($fwdRaw);
            $back = url('calls', ['settings' => 1]);
            $own = ph_own_number($z, (string)($_POST['id'] ?? ''));
            $adv = $own && !empty($own['pstnForwardTo']) && !preg_match('/^tel:/', (string)$own['pstnForwardTo']);
            if (!$own || ($own['status'] ?? '') !== 'active' || (isset($own['hostedByZernio']) && !$own['hostedByZernio'])) {
                flash('error', t('الرقم مش موجود.'));
            } elseif (is_string($_POST['was'] ?? null) && $_POST['was'] !== ph_voice_sig($own)) {
                flash('error', t('غيّر زميلك إعدادات هذا الرقم بعد أن فتحت الصفحة، فلم نحفظ حتى لا يضيع تعديله. راجع القيم الجديدة ثم احفظ.'));
            } elseif (!empty($own['ivrEnabled'])) {
                flash('error', t('على هذا الرقم قائمة اختيارات آلية، فلم تُحفظ الإعدادات حتى لا تُمسح. عدّلها من حساب خدمة الاتصال.'));
            } elseif ($fwdRaw !== '' && $fwd === '') {
                flash('error', t('رقم التحويل لازم يكون بالصيغة الدولية، مثلاً %s.', cx_phone()));
            } elseif ($fwd !== '' && $fwd === ph_e164((string)($own['phoneNumber'] ?? ''))) {
                flash('error', t('لا يمكن تحويل الرقم إلى نفسه.'));
            } else {
                $body = [
                    'forwardTo' => $fwd !== '' ? 'tel:' . $fwd : '',
                    'voicemailEnabled' => !empty($_POST['voicemail']),
                    'voicemailGreeting' => mb_substr(trim((string)($_POST['greeting'] ?? '')), 0, 1000),
                ];
                if ($fwd === '' && $adv) unset($body['forwardTo']); // تحويل متقدم (sip/wss) قائم والخانة فارغة: يبقى كما هو
                sess_free(function () use ($z, $body) { return ph_voice_settings($z, (string)$_POST['id'], $body); });
                log_activity('call.settings', (string)($own['phoneNumber'] ?? '') . ($fwd !== '' ? ' -> ' . $fwd : ''));
                flash('success', t('إعدادات المكالمات اتحفظت.'));
            }
        } else flash('error', t('طلب غير صحيح.'));
    } catch (ZernioException $ex) {
        flash('error', ph_err($ex, true));
    }
    redirect($back);
}

$direction = in_array($_GET['direction'] ?? '', ['inbound', 'outbound'], true) ? $_GET['direction'] : '';
$channel = in_array($_GET['channel'] ?? '', ['whatsapp', 'pstn'], true) ? $_GET['channel'] : '';
$before = is_string($_GET['before'] ?? '') ? mb_substr((string)($_GET['before'] ?? ''), 0, 300) : '';
$id = is_string($_GET['id'] ?? '') ? (string)($_GET['id'] ?? '') : '';
$showDial = !empty($_GET['dial']);
$showSettings = !empty($_GET['settings']);
$numbers = [];
$calls = [];
$next = null;
$detail = null;
$estimate = null;
$estimateErr = null;
$branded = [];
$dialTo = ph_e164((string)($_GET['to'] ?? ''));
$dialFrom = ph_e164((string)($_GET['from'] ?? ''));
if ($z) {
    try {
        if (!$id && method_exists($z, 'prefetch')) $z->prefetch([['/v1/phone-numbers', ['profileId' => zernio_profile()]], ['/v1/calls', ['direction' => $direction, 'channel' => $channel, 'before' => $before, 'limit' => 50, 'profileId' => zernio_profile()]], ['/v1/branded-calling/identities']]);
        $numbers = array_values(array_filter(ph_numbers($z)['numbers'] ?? [], function ($n) { return ($n['status'] ?? '') !== 'released'; }));
        if ($id) {
            $detail = ph_call($z, $id);
            // نص المكالمة يُسجَّل فتحه كما يُسجَّل الاستماع إليها: مرة في الساعة لكل عضو
            if (!empty($detail['transcript']) && ph_claim('transcript', (int)(current_user()['id'] ?? 0) . '|' . $id, 3600)) log_activity('call.transcript', (string)($detail['from'] ?? '') . ' -> ' . (string)($detail['to'] ?? ''));
        } else {
            $r = ph_calls($z, ['direction' => $direction, 'channel' => $channel, 'before' => $before, 'limit' => 50]);
            $calls = array_values(array_filter((array)($r['calls'] ?? []), function ($c) { return is_array($c) && ph_call_ok($c); }));
            $next = $r['nextCursor'] ?? null;
        }
        if ($showDial && $dialTo && can('phone.spend')) {
            try {
                $estimate = ph_call_estimate($z, $dialTo, $dialFrom);
            } catch (ZernioException $ex) {
                $estimateErr = ph_err($ex);
            }
        }
        if (!$id) try { $branded = ph_branded_identities($z); } catch (ZernioException $ex) { $branded = null; error_log('branded: ' . $ex->getMessage()); }
    } catch (ZernioException $ex) {
        $apiError = ph_err($ex);
    }
}

if ($fx) {
    $apiError = null;
    $numbers = $fx['numbers'];
    if ($id) $detail = ($fx['detail']['_id'] ?? '') === $id ? $fx['detail'] : (array_values(array_filter($fx['calls'], function ($c) use ($id) { return $c['_id'] === $id; }))[0] ?? null);
    else $calls = array_values(array_filter($fx['calls'], function ($c) use ($direction, $channel) { return (!$direction || $c['direction'] === $direction) && (!$channel || $c['channel'] === $channel); }));
    if ($showDial && $dialTo) $estimate = $fx['estimate'];
    $branded = $fx['branded'] ?? [];
}

render(t('المكالمات'), 'calls', function () use ($fx, $z, $apiError, $numbers, $calls, $next, $detail, $direction, $channel, $showDial, $showSettings, $estimate, $estimateErr, $dialTo, $dialFrom, $branded, $before) {
    if (!$z && !$fx) { no_api_box(); return; }
    if ($apiError) { ph_error_state($apiError); if ($detail === null && !empty($_GET['id'])) echo '<p class="mt-4"><a class="link text-sm" href="' . e(url('calls')) . '">' . e(t('← رجوع للسجل')) . '</a></p>'; return; }
    $owner = can('phone.spend');
    $voice = ph_voice_numbers($numbers);
    // لم يُرد عليها (واردة أو صادرة). «فائتة» تعني الواردة فقط
    $missed = 'cw_unanswered';
    $tz = new DateTimeZone(site_timezone()); $dayOf = function ($iso) use ($tz): string { try { return $iso ? (new DateTime((string)$iso))->setTimezone($tz)->format('Y-m-d') : ''; } catch (Throwable $e) { return ''; } };
    $ico = function (bool $miss, bool $in): string { return ui_icon($miss ? 'x' : 'phone', 'w-5 h-5') . '<span class="sr-only">' . e($in ? ($miss ? t('فايتة') : t('واردة')) : ($miss ? t('صادرة لم يُرد عليها') : t('صادرة'))) . '</span>'; };

    if ($detail) {
        $c = $detail;
        ?>
        <?php $in = ($c['direction'] ?? '') === 'inbound'; $other = (string)($in ? ($c['from'] ?? '') : ($c['to'] ?? '')); $miss = $missed($c); ?>
        <a class="link text-sm" href="<?= e(url('calls')) ?>"><?= e(t('← رجوع للسجل')) ?></a>
        <div class="card p-6 mt-3">
          <div class="flex flex-wrap items-center gap-4">
            <span class="w-14 h-14 rounded-2xl flex items-center justify-center <?= $miss ? 'bg-red-50 text-red-600' : ($in ? 'bg-lime-50 text-lime-700' : 'bg-brand-50 text-brand-700') ?>"><?= $ico($miss, $in) ?></span>
            <div class="min-w-0 flex-1">
              <div class="text-xl font-bold text-ink-900"><?= e(($c['contactName'] ?? '') ?: '') ?> <span dir="ltr" class="<?= !empty($c['contactName']) ? 'text-base font-medium text-ink-500' : '' ?>" style="unicode-bidi:isolate"><?= e($other) ?></span></div>
              <div class="text-sm text-ink-500 mt-0.5"><?= e(implode(' · ', [$in ? t('واردة') : t('صادرة'), ($c['channel'] ?? '') === 'whatsapp' ? t('واتساب') : t('تليفون'), fmt_date($c['startedAt'] ?? null, 'd/m/Y h:i A')])) ?></div>
            </div>
            <div class="flex gap-2">
              <button type="button" class="ph-copy btn-ghost !py-1.5" data-v="<?= e($other) ?>"><?= e(t('انسخ الرقم')) ?></button>
              <?php if ($owner && $voice && ($c['channel'] ?? '') !== 'whatsapp'): ?><a class="btn-primary !py-1.5" href="<?= e(url('calls', ['dial' => 1, 'to' => $other])) ?>"><?= e(t('اتصل تاني')) ?></a><?php endif; ?>
            </div>
          </div>
          <div class="grid grid-cols-3 gap-3 mt-5">
            <div class="rounded-xl bg-ink-50 p-3"><div class="text-xs text-ink-500"><?= e(t('المدة')) ?></div><div class="font-bold text-ink-900" dir="ltr" style="text-align:start"><?= e(ph_duration((int)($c['durationSeconds'] ?? 0))) ?></div></div>
            <div class="rounded-xl bg-ink-50 p-3"><div class="text-xs text-ink-500"><?= e(t('النتيجة')) ?></div><div class="font-bold <?= $miss ? 'text-red-600' : 'text-ink-900' ?>"><?= e(!empty($c['isVoicemail']) ? t('بريد صوتي') : ($miss ? ($in ? t('مااتردش') : t('لم يرد العميل')) : t('اترد عليها'))) ?></div></div>
            <div class="rounded-xl bg-ink-50 p-3"><div class="text-xs text-ink-500"><?= e(t('من رقم')) ?></div><div class="font-bold text-ink-900 truncate" dir="ltr" style="text-align:start"><?= e((string)($in ? ($c['to'] ?? '') : ($c['from'] ?? ''))) ?></div></div>
          </div>
          <?php if (!empty($c['isVoicemail'])): ?><p class="text-sm text-amber-700 mt-3"><?= e(t('المكالمة راحت للبريد الصوتي.')) ?></p><?php endif; ?>
          <?php if (!empty($c['recordingUrl']) || (!empty($c['recordingEnabled']) && (int)($c['durationSeconds'] ?? 0) > 0)): ?>
            <a class="btn-ghost mt-3 inline-block" href="<?= e(url('calls', ['rec' => $c['_id'] ?? ''])) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('اسمع التسجيل')) ?></a>
          <?php endif; ?>
          <?php if (!empty($c['transcript'])): ?>
            <div class="flex items-center gap-2 mt-6 mb-3"><h3 class="font-semibold text-ink-900"><?= e(t('نص المكالمة')) ?></h3>
              <input type="search" id="tr-q" class="input !mt-0 !py-1 !w-48 text-sm ms-auto" placeholder="<?= e(t('دوّر في الكلام...')) ?>" aria-label="<?= e(t('دوّر في الكلام...')) ?>"></div>
            <div id="tr" class="space-y-2 text-sm rounded-2xl bg-ink-50 p-4 max-h-[32rem] overflow-y-auto">
              <?php $first = null; foreach ((array)$c['transcript'] as $seg): $sp = (string)($seg['speaker'] ?? $seg['role'] ?? $seg['track'] ?? ''); if ($first === null) $first = $sp; $mine = $sp === $first; ?>
                <div class="tr-seg flex <?= $mine ? 'justify-start' : 'justify-end' ?>">
                  <div class="max-w-[80%] rounded-2xl px-3.5 py-2 <?= $mine ? 'bg-white border border-ink-200 rounded-ss-sm' : 'bg-brand-600 text-white rounded-se-sm' ?>">
                    <?php if ($sp !== ''): ?><div class="text-[11px] opacity-80 mb-0.5"><?= e(['inbound' => t('المتصل'), 'outbound' => t('المستقبِل'), 'agent' => t('الشركة'), 'customer' => t('العميل'), 'user' => t('العميل'), 'assistant' => t('الشركة')][strtolower($sp)] ?? $sp) ?></div><?php endif; ?><div class="tr-t" dir="auto"><?= e($seg['text'] ?? '') ?></div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php elseif (!empty($c['lastTranscriptSnippet'])): ?>
            <p class="text-sm mt-3" dir="auto"><?= e($c['lastTranscriptSnippet']) ?></p>
          <?php endif; ?>
          <?php if (ai_connection() && can('ai.use') && ai_feature_on('calls') && (!empty($c['transcript']) || !empty($c['recordingUrl']) || (!empty($c['recordingEnabled']) && (int)($c['durationSeconds'] ?? 0) > 0))): ?>
          <div class="mt-5 rounded-2xl border border-brand-200 bg-brand-50/40 p-4" id="call-ai" data-id="<?= e($c['_id'] ?? '') ?>">
            <div class="flex flex-wrap gap-2">
              <button type="button" data-mode="summary" class="btn-primary !py-1.5 !text-xs"><?= ai_icon('spark', 'w-3.5 h-3.5') ?> <?= e(t('لخّص واستخرج المهام')) ?></button>
              <?php if (setting('ai_call_consent_' . (int)ws('id'), '0') === '1'): ?><button type="button" data-mode="score" class="btn-ghost !py-1.5 !text-xs"><?= ai_icon('competitors', 'w-3.5 h-3.5') ?> <?= e(t('تقييم جودة المكالمة')) ?></button><?php endif; ?>
            </div>
            <div role="status" class="call-out mt-3 text-sm leading-relaxed hidden"></div>
          </div>
          <script<?= csp_nz() ?>>
          (function () {
            var box = document.getElementById('call-ai'), out = box.querySelector('.call-out');
            box.addEventListener('click', function (e) {
              var b = e.target.closest('[data-mode]'); if (!b) return; b.disabled = true; b.classList.add('animate-pulse');
              out.classList.remove('hidden'); out.textContent = (window.T && T.working) || '...';
              var fd = new FormData(); fd.append('task', 'call'); fd.append('id', box.dataset.id); fd.append('mode', b.dataset.mode);
              fetch('index.php?p=ai_task', { method: 'POST', body: fd, headers: { 'X-CSRF-Token': document.querySelector('meta[name=csrf-token]').content } }).then(function (r) { return r.json(); })
                .then(function (d) { if (d.error) { out.innerHTML = '<p class="text-red-600"></p>'; out.firstChild.textContent = d.error; } else out.innerHTML = d.html; })
                .catch(function () { out.textContent = (window.T && T.liveFailed) || 'Error'; })
                .finally(function () { b.disabled = false; b.classList.remove('animate-pulse'); });
            });
          })();
          </script>
          <?php endif; ?>
        </div>
        <script<?= csp_nz() ?>>window.CLX = <?= json_encode(['copied' => t('اتنسخ'), 'copyFail' => t('تعذّر النسخ. حدّد الرقم وانسخه يدويًا.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
        <script src="assets/ui-calls.js?v=<?= asset_v('assets/ui-calls.js') ?>"></script>
        <?php
        return;
    }
    ?>
    <div class="ui-head"><div><p><?= e(t('سجل المكالمات الواردة والصادرة على أرقام الشركة، مع التسجيلات والملخصات.')) ?></p></div>
      <?php if ($owner && $voice): ?>
        <div class="flex gap-2">
          <a class="btn-ghost" href="<?= e(url('calls', ['settings' => 1])) ?>"><?= e(t('إعدادات الأرقام')) ?></a>
          <a class="btn-primary !bg-lime-600 hover:!bg-lime-700 inline-flex items-center gap-1.5" href="<?= e(url('calls', ['dial' => 1])) ?>"><?= ui_icon('phone', 'w-4 h-4') ?> <?= e(t('اعمل مكالمة')) ?></a>
        </div>
      <?php endif; ?>
    </div>
    <?php if (!$numbers && !$calls): // لا رقم ولا سجل: حالة فارغة واحدة بلا تبويبات ?>
      <?php ph_empty_numbers('calls'); return; ?>
    <?php endif; ?>
    <nav class="ui-tabs" aria-label="<?= e(t('اتجاه المكالمة')) ?>">
      <?php foreach (['' => t('الكل'), 'inbound' => t('واردة'), 'outbound' => t('صادرة')] as $k => $l): ?>
        <a <?= $direction === $k ? 'class="on" aria-current="page"' : '' ?> href="<?= e(url('calls', array_filter(['direction' => $k, 'channel' => $channel]))) ?>"><?= e($l) ?></a>
      <?php endforeach; ?>
    </nav>
    <nav class="mb-4" aria-label="<?= e(t('القناة')) ?>">
      <span class="seg">
        <?php foreach (['' => t('كل القنوات'), 'pstn' => t('تليفون'), 'whatsapp' => t('واتساب')] as $k => $l): ?>
          <a <?= $channel === $k ? 'class="on" aria-current="true"' : '' ?> href="<?= e(url('calls', array_filter(['direction' => $direction, 'channel' => $k]))) ?>"><?= e($l) ?></a>
        <?php endforeach; ?>
      </span>
    </nav>

    <?php if (!$numbers): ?><div class="mb-6"><?php ph_empty_numbers('calls'); ?></div><?php endif; ?>
    <?php if ($numbers && !$voice): ?>
      <p class="text-sm text-amber-700 mb-4"><?= e(t('المكالمات العادية مش مفعلة على أي رقم. صاحب الشركة يقدر يفعلها من "إعدادات الأرقام".')) ?>
        <?php if ($owner): ?><a class="link" href="<?= e(url('calls', ['settings' => 1])) ?>"><?= e(t('افتح الإعدادات')) ?></a><?php endif; ?></p>
    <?php endif; ?>

    <?php if ($showDial && $owner && $voice): ?>
      <div class="card p-5 mb-6" id="cl-dial">
        <h2 class="font-bold mb-1"><?= e(t('مكالمة صادرة')) ?></h2>
        <p class="text-xs text-ink-500 mb-3"><?= e(t('النظام هيتصل بالعميل من رقم الشركة، ولما يرد هيوصله بالرقم اللي تكتبه في "وصّلها على" (موبايلك مثلاً). المكالمة بتتحسب بالدقيقة.')) ?></p>
        <form method="get" class="grid sm:grid-cols-3 gap-3 items-end">
          <input type="hidden" name="p" value="calls"><input type="hidden" name="dial" value="1">
          <label class="block"><span class="label"><?= e(t('من رقم')) ?></span>
            <select name="from" class="input" dir="ltr"><?php foreach ($voice as $n): ?><option <?= ph_e164($n['phoneNumber']) === $dialFrom ? 'selected' : '' ?>><?= e($n['phoneNumber']) ?></option><?php endforeach; ?></select></label>
          <label class="block"><span class="label"><?= e(t('رقم العميل')) ?></span><input name="to" required data-phone="any" data-phone-req class="input" dir="ltr" value="<?= e($dialTo) ?>"></label>
          <button class="btn-ghost"><?= e(t('احسب التكلفة')) ?></button>
        </form>
        <?php if ($estimateErr): ?><div class="mt-3"><?php error_box($estimateErr); ?></div><?php endif; ?>
        <?php if ($estimate): $cost = $estimate['perMinuteUsd'] ?? $estimate['breakdown']['billableCostUSD'] ?? $estimate['estimate']['cost'] ?? null; $sel = $dialFrom ?: ph_e164($voice[0]['phoneNumber']); $fwdDefault = ''; foreach ($voice as $n) { if (ph_e164($n['phoneNumber']) === $sel) $fwdDefault = preg_replace('/^tel:/', '', (string)($n['pstnForwardTo'] ?? '')); } ?>
          <form method="post" data-fx-reload class="mt-4 space-y-3" data-confirm="<?= e(t('المكالمة هتتطلب فعلاً وهتتحسب. نكمل؟')) ?>">
            <?= csrf_field() ?><input type="hidden" name="action" value="call"><input type="hidden" name="to" value="<?= e($dialTo) ?>"><input type="hidden" name="from" value="<?= e($sel) ?>">
            <p class="text-sm font-semibold"><?= e(is_numeric($cost) ? t('التكلفة التقريبية: $%s للدقيقة (%s).', number_format((float)$cost, 3), (string)($estimate['destinationCountry'] ?? '')) : t('تعذّرت معرفة تكلفة الدقيقة إلى هذا الرقم. قد تختلف عن المعتاد.')) ?></p>
            <label class="block"><span class="label"><?= e(t('وصّلها على (رقمك)')) ?></span><input name="forward" required data-phone="any" data-phone-req class="input" dir="ltr" placeholder="<?= e(cx_phone()) ?>" value="<?= e($fwdDefault) ?>"></label>
            <label class="block"><span class="label"><?= e(t('رسالة تتقال للعميل لما يرد (اختياري)')) ?></span><input name="greeting" data-ai="auto_msg,improve,shorten" maxlength="1000" class="input"></label>
            <label class="flex items-start gap-2 text-sm p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900"><input type="checkbox" name="confirm" value="1" required class="mt-1">
              <span><?= e(t('فاهم إن المكالمة بتتحسب بالدقيقة على فاتورة الاشتراك.')) ?></span></label>
            <button class="btn-primary"><?= e(t('اتصل دلوقتي')) ?></button>
          </form>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($showSettings && $owner && $numbers): ?>
      <div class="card p-5 mb-6">
        <h2 class="font-bold mb-1"><?= e(t('إعدادات المكالمات لكل رقم')) ?></h2>
        <p class="text-xs text-ink-500 mb-3"><?= e(t('الحفظ بيفعّل المكالمات العادية على الرقم لو مش مفعلة. المكالمات الواردة بتتحول على رقم التحويل، ولو مفيش حد رد بتروح للبريد الصوتي.')) ?></p>
        <?php $setN = array_filter($numbers, function ($n) { return ($n['status'] ?? '') === 'active' && (!isset($n['hostedByZernio']) || $n['hostedByZernio']); });
        if (!$setN): ?><p class="text-sm text-ink-600"><?= e(t('لا يوجد رقم مفعّل يمكن ضبط مكالماته الآن. تظهر الإعدادات هنا بعد تفعيل الرقم.')) ?> <a class="link" href="<?= e(url('phone_numbers')) ?>"><?= e(t('أرقام الشركة')) ?></a></p><?php endif; ?>
        <?php foreach ($numbers as $n): if (($n['status'] ?? '') !== 'active' || (isset($n['hostedByZernio']) && !$n['hostedByZernio'])) continue; ?>
          <form method="post" id="n-<?= e((string)($n['_id'] ?? '')) ?>" class="border-t border-ink-100 pt-4 mt-4 grid sm:grid-cols-2 gap-3 scroll-mt-24">
            <?= csrf_field() ?><input type="hidden" name="action" value="settings"><input type="hidden" name="was" value="<?= e(ph_voice_sig($n)) ?>"><input type="hidden" name="id" value="<?= e($n['_id'] ?? '') ?>">
            <?php $customFwd = !empty($n['pstnForwardTo']) && !preg_match('/^tel:/', (string)$n['pstnForwardTo']); $ivr = !empty($n['ivrEnabled']); ?>
            <div class="sm:col-span-2 font-semibold" dir="ltr" style="unicode-bidi:plaintext"><?= e($n['phoneNumber'] ?? '') ?> <?php if (empty($n['pstnVoiceEnabled'])): ?><span class="badge"><?= e(t('المكالمات مقفولة')) ?></span><?php endif; ?></div>
            <label class="block"><span class="label"><?= e(t('حوّل المكالمات على')) ?></span><input name="forward" data-phone="any" data-phone-req <?= $ivr ? 'disabled' : '' ?> class="input" dir="ltr" placeholder="<?= e(cx_phone()) ?>" value="<?= e($customFwd ? '' : preg_replace('/^tel:/', '', (string)($n['pstnForwardTo'] ?? ''))) ?>"></label>
            <label class="flex items-center gap-2 text-sm mt-6"><input type="checkbox" name="voicemail" value="1" <?= !isset($n['voicemailEnabled']) || $n['voicemailEnabled'] ? 'checked' : '' ?>> <?= e(t('البريد الصوتي شغال')) ?></label>
            <label class="block sm:col-span-2"><span class="label"><?= e(t('رسالة البريد الصوتي (فاضية = الرسالة الافتراضية)')) ?></span><textarea name="greeting" data-ai="auto_msg,improve,shorten,translate_en,translate_ar" maxlength="1000" rows="2" class="input"><?= e($n['voicemailGreeting'] ?? '') ?></textarea></label>
            <?php if (!empty($n['ivrEnabled']) || (!empty($n['pstnForwardTo']) && !preg_match('/^tel:/', (string)$n['pstnForwardTo']))): ?>
              <p class="sm:col-span-2 text-xs text-amber-700"><?= e(t('الرقم ده عليه إعدادات متقدمة (قايمة اختيارات أو تحويل لنظام آلي). عدلها من لوحة التكامل عشان ماتتمسحش.')) ?></p>
            <?php endif; ?>
            <div><button class="btn-primary disabled:opacity-50" <?= $ivr ? 'disabled' : '' ?> <?php if (empty($n['pstnVoiceEnabled'])): ?>data-confirm="<?= e(t('حفظ الإعدادات هيفعّل المكالمات على الرقم ده. نكمل؟')) ?>"<?php endif; ?>><?= e(t('احفظ')) ?></button></div>
          </form>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($calls):
      $tot = count($calls); $inN = 0; $missN = 0; $talk = 0; $ans = 0; $missIn = [];
      foreach ($calls as $c) {
          $in = ($c['direction'] ?? '') === 'inbound'; if ($in) $inN++;
          $ts = (int)strtotime((string)($c['startedAt'] ?? ''));
          if ($missed($c)) { if ($in) { $missN++; $k = ph_e164((string)($c['from'] ?? '')) ?: (string)($c['from'] ?? ''); if ($k !== '' && (!isset($missIn[$k]) || $ts > $missIn[$k]['_ts'])) $missIn[$k] = $c + ['_ts' => $ts]; } }
          else { $ans++; $talk += (int)($c['durationSeconds'] ?? 0); }
      }
      // اللي فاتتنا ومحدش رجع كلمهم بعدها
      foreach ($calls as $c) { if (!$missed($c)) { $o = (string)(($c['direction'] ?? '') === 'outbound' ? ($c['to'] ?? '') : ($c['from'] ?? '')); $k = ph_e164($o) ?: $o; if (isset($missIn[$k]) && (int)strtotime((string)($c['startedAt'] ?? '')) > $missIn[$k]['_ts']) unset($missIn[$k]); } }
      uasort($missIn, function ($a, $b) { return $b['_ts'] <=> $a['_ts']; });
      $scope = $next || $before !== '' || $direction !== '' || $channel !== '' ? t('محسوبة من %s مكالمة معروضة هنا، لا من السجل كله.', $tot) : '';
    ?>
    <div class="ui-kpis">
      <div class="ui-kpi"><b><?= $tot ?></b><span class="block"><?= e(t('المكالمات')) ?></span><span class="block"><?= e(t('%s واردة · %s صادرة', $inN, $tot - $inN)) ?></span></div>
      <div class="ui-kpi"><b><bdi dir="ltr"><?= round($ans / max(1, $tot) * 100) ?>%</bdi></b><span class="block"><?= e(t('نسبة الرد')) ?></span><span class="block"><?= e(t('%s من %s رُدّ عليها', $ans, $tot)) ?></span></div>
      <button type="button" data-kpi="long" class="ui-kpi text-start hover:border-brand-300 transition"><b><bdi dir="ltr"><?= e(ph_duration(intdiv($talk, max(1, $ans)))) ?></bdi></b><span class="block"><?= e(t('متوسط المكالمة')) ?></span><span class="block"><?= e(t('%s دقيقة كلام', round($talk / 60))) ?></span></button>
      <button type="button" data-kpi="back" class="ui-kpi text-start hover:border-brand-300 transition"><b<?= $missIn ? ' class="!text-red-600"' : '' ?>><?= count($missIn) ?></b><span class="block"><?= e(t('فايتة ومحدش رجعلها')) ?></span><span class="block"><?= e(t('%s مكالمة واردة فائتة إجمالًا', $missN)) ?></span></button>
    </div>
    <?php if ($scope !== ''): ?><p class="text-xs text-ink-500 -mt-2 mb-4"><?= e($scope) ?></p><?php endif; ?>
    <?php if ($missIn): ?>
      <div class="rounded-2xl border border-red-200 bg-white p-4 mb-5">
        <div class="font-bold text-ink-900 mb-1"><?= e(t('ناس اتصلت ومحدش رد عليها')) ?></div>
        <p class="text-xs text-ink-500 mb-3"><?= e(t('مفيش مكالمة صادرة ليهم بعد ما فاتتهم. كل دقيقة بتتأخر فيها العميل ممكن يروح لحد تاني.')) ?></p>
        <div class="flex flex-wrap gap-2">
          <?php foreach (array_slice($missIn, 0, 8) as $k => $c): ?>
            <span class="inline-flex items-center gap-2 rounded-full border border-ink-200 ps-3 pe-1 py-1 text-sm">
              <span><?= e(($c['contactName'] ?? '') ?: '') ?> <span dir="ltr" class="text-ink-600" style="unicode-bidi:isolate"><?= e($k) ?></span></span>
              <span class="text-[11px] text-ink-500" data-ago="<?= e((string)($c['startedAt'] ?? '')) ?>"></span>
              <?php if ($owner && $voice && ($c['channel'] ?? '') !== 'whatsapp'): ?><a class="rounded-full bg-brand-600 text-white text-xs px-2.5 py-1 hover:bg-brand-700" href="<?= e(url('calls', ['dial' => 1, 'to' => $k])) ?>"><?= e(t('اتصل')) ?></a><?php endif; ?>
            </span>
          <?php endforeach; ?>
          <?php if (count($missIn) > 8): ?><button type="button" data-kpi="back" class="link text-sm"><?= e(t('عرض الباقي (%s)', count($missIn) - 8)) ?></button><?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
    <div id="cl-chart" class="card p-5 mb-5"></div>
    <?php endif; ?>

    <?php if ($owner && module_enabled('crm')): ?><div class="card p-4 mb-5 space-y-3"><?= cw_switch('call', t('أضف مهمة معاودة اتصال لكل مكالمة فائتة'), t('تُسند إلى مسؤول العميل، أو إلى أول من يملك صلاحية المكالمات. لا يُنشأ عميل جديد من رقم مجهول.')) ?></div><?php endif; ?>
    <div class="card cl-card">
      <?php if ($calls): ?>
      <div class="flex flex-wrap items-center gap-2 p-3 border-b border-ink-100">
        <input type="search" id="cl-q" class="input !mt-0 !py-1.5 flex-1 min-w-[12rem] text-sm" placeholder="<?= e(t('دوّر برقم أو اسم أو كلام من المكالمة...')) ?>" aria-label="<?= e(t('دوّر برقم أو اسم أو كلام من المكالمة...')) ?>">
        <div id="cl-chips" class="flex flex-wrap gap-1.5 text-xs">
          <?php foreach (['' => t('الكل'), 'missed' => t('فايتة')] + ($missIn ? ['back' => t('لم يُعاود الاتصال بها')] : []) + ['vm' => t('بريد صوتي'), 'rec' => t('متسجلة'), 'long' => t('أطول من 5 دقايق')] as $k => $l): ?>
            <button type="button" data-f="<?= $k ?>" aria-pressed="<?= $k === '' ? 'true' : 'false' ?>" class="rounded-full px-3 min-h-[36px] <?= $k === '' ? 'bg-brand-600 text-white' : 'bg-ink-50 text-ink-700 hover:bg-ink-100' ?>"><?= e($l) ?></button>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
      <?php if (!$calls): ?><div class="ds-state m-4"><div class="ds-state-ico"><?= ui_icon('phone', 'w-7 h-7') ?></div><div class="ds-state-text"><?= e($direction !== '' || $channel !== '' ? t('مفيش مكالمات مطابقة.') : t('مفيش مكالمات لسه.')) ?></div><?php if ($direction !== '' || $channel !== ''): ?><div class="ds-state-actions"><a class="btn-ghost" href="<?= e(url('calls')) ?>"><?= e(t('عرض كل المكالمات')) ?></a></div><?php endif; ?></div><?php endif; ?>
      <div id="cl-list">
      <?php $curDay = null; $today = $dayOf('now'); $yest = $dayOf('-1 day'); $wd = [t('الأحد'), t('الاثنين'), t('الثلاثاء'), t('الأربعاء'), t('الخميس'), t('الجمعة'), t('السبت')];
      foreach ($calls as $c): $in = ($c['direction'] ?? '') === 'inbound'; $miss = $missed($c); $vm = !empty($c['isVoicemail']); $day = $dayOf($c['startedAt'] ?? '');
        if ($day !== $curDay): $curDay = $day; ?><div class="cl-day sticky top-16 z-[1] bg-ink-50 px-4 py-1.5 text-xs font-medium text-ink-600 border-b border-ink-100" data-k="<?= e($day) ?>"><?= e($day === '' ? t('بلا تاريخ') : ($day === $today ? t('النهارده') : ($day === $yest ? t('امبارح') : $wd[(int)date('w', strtotime($day))] . ' ' . date('d/m/Y', strtotime($day))))) ?></div><?php endif; $other = (string)($in ? ($c['from'] ?? '') : ($c['to'] ?? '')); $dur = (int)($c['durationSeconds'] ?? 0); ?>
        <div class="cl-row group flex flex-wrap items-center gap-3 px-4 py-3 border-b border-ink-100 last:border-0 hover:bg-ink-50"
             data-k="<?= e($day) ?>" data-in="<?= $in ? 1 : 0 ?>" data-miss="<?= $miss && $in ? 1 : 0 ?>" data-back="<?php $mk = ph_e164((string)($c['from'] ?? '')) ?: (string)($c['from'] ?? ''); $isB = $miss && $in && isset($missIn[$mk]) && empty($bkSeen[$mk]) && (int)strtotime((string)($c['startedAt'] ?? '')) === $missIn[$mk]['_ts']; if ($isB) $bkSeen[$mk] = 1; echo $isB ? 1 : 0; ?>" data-vm="<?= empty($c['isVoicemail']) ? 0 : 1 ?>" data-rec="<?= empty($c['recordingUrl']) && (empty($c['recordingEnabled']) || (int)($c['durationSeconds'] ?? 0) < 1) ? 0 : 1 ?>" data-dur="<?= $dur ?>"
             data-q="<?= e(mb_strtolower(preg_replace('/\D/', '', $other) . ' ' . preg_replace('/\D/', '', (string)($in ? ($c['to'] ?? '') : ($c['from'] ?? ''))) . ' ' . ($c['contactName'] ?? '') . ' ' . ($c['lastTranscriptSnippet'] ?? ''))) ?>">
          <span class="w-9 h-9 shrink-0 rounded-full flex items-center justify-center <?= $miss ? 'bg-red-50 text-red-600' : ($in ? 'bg-lime-50 text-lime-700' : 'bg-brand-50 text-brand-700') ?>" title="<?= e($in ? t('واردة') : t('صادرة')) ?>"><?= $ico($miss, $in) ?></span>
          <a href="<?= e(url('calls', ['id' => $c['_id'] ?? ''])) ?>" class="min-w-0" style="flex:1 1 11rem">
            <div class="font-medium text-ink-900 truncate <?= $miss ? '!text-red-700' : '' ?>"><?php if (!empty($c['contactName'])): ?><?= e($c['contactName']) ?> <span class="text-ink-500 font-normal text-sm" dir="ltr" style="unicode-bidi:isolate"><?= e($other) ?></span><?php else: ?><span dir="ltr" style="unicode-bidi:isolate"><?= e($other) ?></span><?php endif; ?></div>
            <div class="text-xs text-ink-500 truncate"><?= e(implode(' · ', array_filter([$in ? t('واردة') : t('صادرة'), ($c['channel'] ?? '') === 'whatsapp' ? t('واتساب') : '', fmt_date($c['startedAt'] ?? null, 'h:i A'), $c['lastTranscriptSnippet'] ?? '']))) ?></div>
          </a>
          <div class="flex flex-wrap justify-end items-center gap-1">
            <?php if ($vm): ?><span class="rounded-full bg-amber-50 text-amber-700 text-[11px] px-2 py-0.5"><?= e(t('بريد صوتي')) ?></span><?php endif; ?>
            <?php if (!empty($c['recordingUrl']) || (!empty($c['recordingEnabled']) && (int)($c['durationSeconds'] ?? 0) > 0)): ?><a href="<?= e(url('calls', ['rec' => $c['_id'] ?? ''])) ?>" target="_blank" rel="noopener noreferrer" class="rounded-full bg-ink-100 text-ink-700 text-[11px] px-2 py-0.5 hover:bg-ink-200"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4l13 8-13 8z"/></svg> <?= e(t('متسجلة')) ?></a><?php endif; ?>
          </div>
          <span class="w-14 text-end text-sm tabular-nums <?= $miss ? 'text-red-600' : 'text-ink-700' ?>" dir="ltr"><?= $miss && !$vm ? '-' : e(ph_duration($dur)) ?></span>
          <span class="mbx-tool flex items-center gap-1 transition">
            <button type="button" class="ph-copy w-9 h-9 rounded-lg text-ink-500 hover:bg-ink-100" data-v="<?= e($other) ?>" title="<?= e(t('انسخ الرقم')) ?>" aria-label="<?= e(t('نسخ الرقم %s', $other)) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M8 8h11v12H8zM5 16V4h11"/></svg></button>
            <?php if ($owner && $voice && ($c['channel'] ?? '') !== 'whatsapp'): ?><a class="w-9 h-9 rounded-lg text-brand-600 hover:bg-brand-50 flex items-center justify-center" href="<?= e(url('calls', ['dial' => 1, 'to' => $other])) ?>" title="<?= e(t('اتصل تاني')) ?>" aria-label="<?= e(t('الاتصال بالرقم %s', $other)) ?>"><svg class="w-4 h-4 inline-block align-[-3px] shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a1 1 0 01-1 1A16 16 0 014 5a1 1 0 011-1z"/></svg></a><?php endif; ?>
          </span>
        </div>
      <?php endforeach; ?>
      </div>
      <p id="cl-none" role="status" class="p-6 text-center text-sm text-ink-500" style="display:none"><?= e(t('مفيش مكالمات مطابقة.')) ?></p>
      <?php if ($next || $before !== ''): ?><div class="flex justify-center gap-6 p-3 text-sm border-t border-ink-100"><?php if ($before !== ''): ?><a class="link" href="<?= e(url('calls', array_filter(['direction' => $direction, 'channel' => $channel]))) ?>"><?= e(t('العودة إلى الأحدث')) ?></a><?php endif; ?><?php if ($next): ?><a class="link" href="<?= e(url('calls', array_filter(['direction' => $direction, 'channel' => $channel, 'before' => $next]))) ?>"><?= e(t('أقدم ←')) ?></a><?php endif; ?></div><?php endif; ?>
    </div>

    <?php if ($branded === null): ?><p class="mt-6 text-xs text-ink-500"><?= e(t('تعذّر تحميل حالة اسم الشركة على شاشة المتصل الآن.')) ?></p><?php endif; ?>
    <?php if ($branded): ?>
      <h2 class="font-bold mt-6 mb-2"><?= e(t('اسم الشركة على شاشة المتصل (Branded Calling)')) ?></h2>
      <div class="card">
        <?php foreach ($branded as $b): ?>
          <div class="p-3 border-b border-ink-100 last:border-0 text-sm flex justify-between gap-2">
            <span><?= e($b['displayName'] ?? $b['name'] ?? t('بلا اسم')) ?></span><?= ph_reg_status_badge((string)($b['status'] ?? '')) ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php $days14 = []; for ($i = 13; $i >= 0; $i--) $days14[] = $dayOf('-' . $i . ' day'); ?>
    <script<?= csp_nz() ?>>window.CLX = <?= json_encode(['copied' => t('اتنسخ'), 'copyFail' => t('تعذّر النسخ. حدّد الرقم وانسخه يدويًا.'), 'days' => $days14, 'clear' => t('إلغاء تصفية اليوم'), 'chart' => t('المكالمات في آخر 14 يوم') . ($next || $before !== '' ? ' ' . t('(من المكالمات المعروضة)') : ''), 'in' => t('واردة'), 'out' => t('صادرة'), 'miss' => t('فايتة'),
      'ago' => [t('دلوقتي'), t('من %s دقيقة'), t('من %s ساعة'), t('من %s يوم')], 'lang' => lang()], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/ui-calls.js?v=<?= asset_v('assets/ui-calls.js') ?>"></script>
    <?php $clpT = ['close' => t('إغلاق'), 'newCall' => t('مكالمة جديدة'), 'howSub' => t('من رقم الشركة إلى العميل، ثم إلى جوالك'), 'stepCo' => t('رقم الشركة'), 'stepCust' => t('العميل'), 'stepYou' => t('جوالك'),
      'flowNote' => t('نتصل بالعميل من رقم الشركة، وعندما يرد يرنّ جوالك فتتحدث معه منه. لا يمر الصوت عبر المتصفح.'), 'from' => t('من الرقم'), 'to' => t('اتصل بـ'), 'toPh' => t('اسم العميل أو رقمه'), 'keypad' => t('لوحة الأرقام'),
      'fwd' => t('حوّلها إلى (جوالك)'), 'fwdHint' => t('سيرنّ هذا الرقم عندما يرد العميل. نحفظه لك للمرة القادمة.'), 'cost' => t('التكلفة'), 'perMin' => t('دقيقة'), 'ifLasts' => t('لو استمرت'), 'min' => t('%s د'), 'total' => t('مكالمة %s دقائق ≈ %s'),
      'greet' => t('رسالة ترحيب للعميل (اختياري)'), 'greetPh' => t('تُقال للعميل عندما يرد، قبل توصيله بك'), 'agree' => t('أفهم أن المكالمة تُحتسب بالدقيقة على الاشتراك.'), 'callNow' => t('اتصل الآن'), 'calling' => t('جارٍ الطلب…'),
      'needTo' => t('اكتب رقم العميل بالصيغة الدولية'), 'needFwd' => t('اكتب رقم جوالك حتى تصلك المكالمة'), 'needOk' => t('فعّل مربع الموافقة على التكلفة'), 'needDiff' => t('يجب أن تكون الأرقام الثلاثة مختلفة: رقم الشركة، ورقم العميل، ورقم جوالك.'), 'noCost' => t('غير معروفة لهذا الرقم'), 'del' => t('حذف آخر رقم'), 'lsUnknown' => t('لم تصل حالة المكالمة. راجع السجل بعد دقائق.'), 'leadLog' => t('ستُسجَّل المكالمة في نشاطه'),
      'liveTitle' => t('جارٍ الاتصال'), 'lsDialing' => t('نتصل بالعميل الآن…'), 'lsRinging' => t('الهاتف يرنّ…'), 'lsTalking' => t('المكالمة جارية'), 'lsEnded' => t('انتهت المكالمة · %s'), 'lsNoAns' => t('لم يرد العميل'),
      'ls1' => t('نتصل بالعميل من رقم الشركة'), 'ls2' => t('عندما يرد يرنّ جوالك %s'), 'ls3' => t('تظهر المكالمة وتسجيلها في السجل'), 'liveNote' => t('يمكنك إغلاق هذه اللوحة؛ المكالمة مستمرة على جوالك.'),
      'another' => t('مكالمة أخرى'), 'done' => t('تم'), 'details' => t('تفاصيل المكالمة'), 'prev' => t('السابقة'), 'next' => t('التالية'), 'fullPage' => t('فتح في صفحة كاملة'), 'rec' => t('تسجيل المكالمة'), 'loadRec' => t('▶ تشغيل التسجيل'),
      'openLead' => t('افتح ملف العميل'), 'err' => t('تعذّر الاتصال. حاول مرة أخرى.'), 'noPerm' => t('المكالمات لصاحب الشركة فقط لأنها بتكلفة.')];
    $clpVoice = array_map(function ($n) { return ['n' => ph_e164((string)$n['phoneNumber']), 'fwd' => preg_match('/^tel:/', (string)($n['pstnForwardTo'] ?? '')) ? substr((string)$n['pstnForwardTo'], 4) : '']; }, $voice); ?>
    <script<?= csp_nz() ?>>window.CLP = <?= json_encode(['url' => url('calls'), 'csrf' => csrf_token(), 'canCall' => $owner, 'uid' => (int)(current_user()['id'] ?? 0) . '_' . (int)ws('id'), 'voice' => $clpVoice, 'phEx' => cx_phone(), 't' => $clpT], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
    <script src="assets/calls-pro.js?v=<?= asset_v('assets/calls-pro.js') ?>"></script>
    <?php
});
