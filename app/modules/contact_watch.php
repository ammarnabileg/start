<?php
/**
 * متابعتان مغلقتان حتى يفعّلهما صاحب الصلاحية: تنبيه التقييم المنخفض، ومهمة لكل مكالمة فائتة.
 * قراءة من الخدمة وإشعار داخل المنصة فقط: لا رسالة لعميل ولا ذكاء اصطناعي ولا إنشاء عملاء.
 */
function cw_cfg(int $wid): array { return (json_decode((string)setting('cw_' . $wid, ''), true) ?: []) + ['rv' => 0, 'call' => 0, 'seen' => []]; }
/** القيمة وقت التفعيل: ما قبله لا يُنبَّه عنه */
function cw_set(int $wid, string $k, bool $on): void
{
    setting_json_edit('cw_' . $wid, function (array $m) use ($k, $on) { $m[$k] = $on ? ((int)($m[$k] ?? 0) ?: time()) : 0; return $m; });
}
/** يحجز العنصر قبل التنبيه: فحصان في اللحظة نفسها لا ينبهان مرتين */
function cw_take(int $wid, string $id): bool
{
    $ok = false;
    setting_json_edit('cw_' . $wid, function (array $m) use ($id, &$ok) { $s = (array)($m['seen'] ?? []); $ok = !isset($s[$id]); $s[$id] = $s[$id] ?? time(); $m['seen'] = array_slice($s, -500, null, true); return $m; });
    return $ok;
}
function cw_missed(array $c): bool
{
    return ($c['direction'] ?? '') === 'inbound' && cw_unanswered($c);
}
/** لم يُرد عليها (واردة أو صادرة). القاعدة نفسها في صفحة المكالمات وفي المهام */
function cw_unanswered(array $c): bool
{
    if (!empty($c['isVoicemail']) || ($c['status'] ?? '') === 'failed' || in_array($c['endReason'] ?? '', ['no_answer', 'rejected', 'busy', 'canceled'], true)) return true;
    // أغلق المتصل قبل الرد: وصل وقت الرد فارغًا صراحةً، والمكالمة انتهت بمدة صفر. الحقل الغائب لا يعني شيئًا
    return ($c['direction'] ?? '') === 'inbound' && array_key_exists('answeredAt', $c) && $c['answeredAt'] === null && (!empty($c['endedAt']) || ($c['endReason'] ?? '') !== '' || ($c['status'] ?? '') === 'completed') && (int)($c['durationSeconds'] ?? 0) === 0;
}
/** من يملك الصلاحية ويُسمح له بهذا الحساب. المالك ومدير الفريق لا يُقيَّدان */
function cw_users(string $perm, string $acc, bool $strict = true): array
{
    $full = array_flip(ws_can_users('team.manage'));
    return array_values(array_filter(ws_can_users($perm), function ($u) use ($acc, $full, $strict) {
        if (isset($full[$u])) return true;
        $al = acc_allowed($u); return $al === null || ($acc === '' ? !$strict : in_array($acc, $al, true));
    }));
}

function cw_reviews(int $wid, Zernio $z, int $since): int
{
    $r = gmb_inbox_reviews($z, ['platform' => 'googlebusiness', 'limit' => 50, 'minRating' => 1, 'maxRating' => 2, 'sortBy' => 'date', 'sortOrder' => 'desc']); $n = 0; $by = [];
    foreach ((array)($r['data'] ?? []) as $x) {
        $s = (int)($x['rating'] ?? 0); $id = (string)($x['id'] ?? ''); $at = strtotime((string)($x['created'] ?? '')) ?: 0;
        if ($id === '' || $s < 1 || $s > 2 || $at < $since || !empty($x['hasReply']) || !acc_ok((string)($x['accountId'] ?? '')) || !cw_take($wid, 'r' . substr(sha1($id), 0, 16))) continue;
        $who = trim((string)($x['reviewer']['name'] ?? '')); $txt = mb_substr(trim((string)($x['text'] ?? '')), 0, 120); $n++;
        foreach (cw_users('gmb.manage', (string)($x['accountId'] ?? '')) as $u) $by[$u][] = ['تقييم منخفض (%s من 5) من %s ينتظر ردكم: %s', $s, $who !== '' ? $who : '-', $txt !== '' ? $txt : '-'];
    }
    // أكثر من تقييم في الفحص نفسه: سطر واحد بعددها، لا نص آخرها وحده
    foreach ($by as $u => $l) { $k = count($l); crm_notify((int)$u, null, 'review', $k === 1 ? $l[0] : ($k === 2 ? ['تقييمان منخفضان ينتظران ردكم'] : [$k <= 10 ? '%s تقييمات منخفضة تنتظر ردكم' : '%s تقييمًا منخفضًا تنتظر ردكم', $k])); }
    return $n;
}

function cw_calls(int $wid, Zernio $z, int $since): int
{
    if (!module_enabled('crm')) return 0;
    $L = array_values(array_filter((array)(ph_calls($z, ['limit' => 100])['calls'] ?? []), function ($c) { return is_array($c) && ph_call_ok($c); })); $n = 0;
    foreach ($L as $c) {
        $at = strtotime((string)($c['startedAt'] ?? '')) ?: 0; $id = (string)($c['id'] ?? $c['_id'] ?? ''); $ph = ph_e164((string)($c['from'] ?? ''));
        if ($id === '' || $ph === '' || $at < $since || $at > time() - 60 || !cw_missed($c)) continue;
        foreach ($L as $o) { // تواصلنا معه بعدها، أو عاود هو ورُدّ عليه
            $k = ph_e164((string)(($o['direction'] ?? '') === 'outbound' ? ($o['to'] ?? '') : ($o['from'] ?? '')));
            if ($k === $ph && (strtotime((string)($o['startedAt'] ?? '')) ?: 0) > $at && !cw_missed($o) && ($o['endReason'] ?? '') === 'hangup') continue 2;
        }
        if (!cw_take($wid, 'c' . substr(sha1($id), 0, 16))) continue;
        $title = with_lang((string)setting('ws_lang_' . $wid, '') ?: lang(), function () use ($ph) { return t('معاودة الاتصال: %s', "\u{2066}" . $ph . "\u{2069}"); });
        $q = db()->prepare('SELECT 1 FROM crm_tasks WHERE workspace_id = ? AND title = ? AND done_at IS NULL LIMIT 1'); $q->execute([$wid, $title]); if ($q->fetchColumn()) continue; // مهمة مفتوحة للرقم نفسه تكفي
        $q = db()->prepare('SELECT id, owner_id FROM crm_leads WHERE workspace_id = ? AND phone = ? ORDER BY id LIMIT 1'); $q->execute([$wid, $ph]); $l = $q->fetch() ?: null;
        $ac = $c['accountId'] ?? ''; if (is_array($ac)) $ac = $ac['_id'] ?? '';
        $all = array_values(array_intersect(cw_users('phone.view', (string)$ac, false), ws_can_users('crm.view'))); // المهمة تظهر في قسم العملاء
        $to = $l && in_array((int)$l['owner_id'], $all, true) ? (int)$l['owner_id'] : (int)($all[0] ?? 0); if (!$to) continue;
        db()->prepare('INSERT INTO crm_tasks (workspace_id, user_id, lead_id, title, due_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())')->execute([$wid, $to, $l ? (int)$l['id'] : null, $title]);
        crm_notify($to, $l ? (int)$l['id'] : null, 'call', ['مكالمة فائتة من %s. أُضيفت لك مهمة لمعاودة الاتصال.', $ph]); $n++;
    }
    return $n;
}

function cw_tick(int $wid): int
{
    if (defined('DEMO_MODE') && DEMO_MODE) return 0;
    $c = cw_cfg($wid); if (!$c['rv'] && !$c['call']) return 0; $z = zernio_or_null(); if (!$z) return 0; $n = 0;
    foreach (['rv' => 'cw_reviews', 'call' => 'cw_calls'] as $k => $fn) if ($c[$k]) try { $n += $fn($wid, $z, (int)$c[$k]); } catch (Throwable $e) { error_log('cw ' . $k . ' ws ' . $wid . ': ' . mb_substr($e->getMessage(), 0, 200)); }
    return $n;
}

/** مفتاح التشغيل في صفحته */
function cw_switch(string $k, string $label, string $help): string
{
    $on = (bool)cw_cfg((int)ws('id'))[$k];
    return '<form method="post" data-no-ajax class="cw">' . csrf_field() . '<input type="hidden" name="action" value="cw_set"><input type="hidden" name="on" value="' . ($on ? '0' : '1') . '"><button class="cw-b" role="switch" aria-checked="' . ($on ? 'true' : 'false') . '" aria-label="' . e($label) . '"><i></i></button><span><b>' . e($label) . '</b><small>' . e($help) . '</small></span></form>';
}

/** إرسال تجربة إلى رقم العضو نفسه المربوط في «حسابي». لا يقبل رقمًا من النموذج أبدًا */
function wa_test_number(): string { $l = uc_wa_mine((int)(current_user()['id'] ?? 0)); return $l ? wa_digits((string)$l[0]['number']) : ''; }
function wa_test_send(Zernio $z, array $b, array $accounts): void
{
    $to = wa_test_number(); $acc = wa_id($b['accountId'] ?? ''); if (strlen($to) < 8) throw new ZernioException(t('اربط رقم واتساب الخاص بك في «حسابي» أولًا.'), 422);
    foreach ($accounts as $a) if ((string)($a['_id'] ?? '') === $acc && wa_digits((string)($a['username'] ?? '')) === $to) throw new ZernioException(t('رقمك هو رقم الإرسال نفسه، فلا يمكن التجربة عليه.'), 422);
    if (wa_opted_out($to)) throw new ZernioException(t('رقمك في قائمة من ألغوا الاشتراك، فلا تُرسل إليه رسائل جماعية.'), 422);
    $tn = (string)($b['template']['name'] ?? ''); $tl = (string)($b['template']['language'] ?? '');
    $tp = wa_find_template(wa_fresh(function () use ($z, $acc) { return wa_templates($z, $acc, 'APPROVED'); }), $tn, $tl); if (!$tp) throw new ZernioException(t('القالب «%s» لم يعد مقبولًا لدى Meta، فلن تصل الرسالة. أنشئ حملة بقالب آخر.', $tn), 422);
    if (wa_template_warning($tp) !== '') throw new ZernioException(t('التجربة غير متاحة لهذا القالب: فيه ملف أو متغير خارج نص الرسالة.'), 422);
    $u = current_user(); $val = ['name' => (string)($u['name'] ?? ''), 'phone' => '+' . $to, 'email' => (string)($u['email'] ?? ''), 'company' => (string)ws('name')]; $pr = [];
    foreach (wa_template_var_keys($tp) as $k) { $x = (array)($b['template']['variableMapping'][$k] ?? []); $f = (string)($x['field'] ?? ''); $v = trim($f === 'custom' ? (string)($x['customValue'] ?? '') : ($val[$f] ?? '')); if ($v === '') throw new ZernioException(t('المتغير %s بلا قيمة، فلم تُرسل التجربة.', '{{' . $k . '}}'), 422); $pr[] = $v; }
    if (!ph_quota('wa_test', 5, 3600)) throw new ZernioException(t('أرسلت 5 تجارب خلال ساعة. حاول لاحقًا.'), 429);
    $z->request('POST', '/v1/inbox/conversations', [], array_filter(['accountId' => $acc, 'participantId' => $to, 'templateName' => $tn, 'templateLanguage' => $tl, 'templateParams' => $pr]));
}
