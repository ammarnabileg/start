<?php
/** إرسال مرحلة العميل إلى Meta، لتبحث الحملات عن عملاء يشبهون من اشترى. متوقف حتى يفعّله صاحب الصلاحية.
    لا نرسل اسمًا ولا رقمًا ولا بريدًا: نحدّث حالة العميل بمعرّفه لدى خدمة الربط، وهي تطابقه بمعرّف النموذج لدى Meta. */
const ADST_DAY = 300; // أقصى عدد يوميًا لكل شركة

function adst_get(int $wid): array { $c = json_decode((string)setting('adst_' . $wid, ''), true); return is_array($c) ? $c : []; }
function adst_put(int $wid, array $c): void { save_setting('adst_' . $wid, json_encode($c, JSON_UNESCAPED_UNICODE)); }
function adst_can(): bool { return ads_sales_ok() && can('ads.spend'); }
/** مرحلتنا إلى حالة العميل لدى الخدمة. المراحل التي أضافتها الشركة لا مقابل لها فلا تُرسل */
function adst_status(string $s): string { return ['contacted' => 'contacted', 'qualified' => 'qualified', 'proposal' => 'qualified', 'won' => 'converted', 'lost' => 'disqualified', 'new' => 'new'][$s] ?? ''; }

/** وجهات Meta: [معرّف الربط|معرّف البكسل => الاسم]، وأخطاء القراءة */
function adst_pixels(Zernio $z, array &$errs): array
{
    $o = []; foreach (ads_connections($z) as $c) {
        if (!preg_match('/^(facebook|instagram|metaads)$/', (string)($c['platform'] ?? ''))) continue; $n = (string)($c['displayName'] ?? $c['username'] ?? '');
        try { foreach ((array)($z->request('GET', '/v1/ads/conversions/destinations', ['accountId' => (string)$c['_id']])['destinations'] ?? []) as $d) if (preg_match('/^\d{5,30}$/', $i = (string)($d['id'] ?? '')) && !array_filter(array_keys($o), function ($k) use ($i) { return substr($k, -strlen($i) - 1) === '|' . $i; })) $o[$c['_id'] . '|' . $i] = (string)(($d['name'] ?? '') ?: $i) . ' · ' . $i; }
        catch (ZernioException $e) { $errs[] = $n . ': ' . ads_err($e); }
    }
    return $o;
}
function adst_on(Zernio $z, int $wid, string $pick, bool $agree): void
{
    if (!adst_can()) throw new RuntimeException(t('مالكش صلاحية.'));
    if (!$agree) throw new RuntimeException(t('أكّد أن سياسة الخصوصية لديك تسمح بمشاركة نتيجة العميل مع Meta.'));
    $er = []; $px = adst_pixels($z, $er); if (!isset($px[$pick])) throw new RuntimeException(t('اختر البكسل من القائمة.'));
    [$conn, $id] = explode('|', $pick); if (!ai_lock('adst', $wid, 10)) throw new RuntimeException(t('العملية قيد التنفيذ الآن. انتظر لحظات ثم حاول.'));
    try {
        $was = adst_get($wid); if (!empty($was['on'])) throw new RuntimeException(t('الإرسال مفعّل بالفعل. أوقفه أولًا لتغيير البكسل.'));
        // قاعدة بقيت من إيقاف لم يكتمل: نحذفها أولًا، فلا تعمل قاعدتان
        if (($was['rule'] ?? '') !== '') try { $z->request('DELETE', '/v1/events/forwarding-rules/' . rawurlencode($was['rule'])); } catch (ZernioException $e) { if ((int)$e->status !== 404) throw $e; }
        try { $r = $z->request('POST', '/v1/events/forwarding-rules', [], ['profileId' => zernio_profile(), 'accountId' => $conn, 'destinationId' => $id, 'eventNames' => ['QualifiedLead', 'Purchase'], 'sources' => ['meta_leads']]); }
        catch (ZernioException $e) { if ((int)$e->status === 409) throw new RuntimeException(t('هذا البكسل يستقبل أحداثًا من ربط آخر بالفعل، أو أن حسابه موقوف. اختر بكسلًا آخر.')); throw $e; }
        $rid = (string)($r['forwardingRule']['id'] ?? $r['forwardingRule']['_id'] ?? '');
        if ($rid === '') foreach ((array)($z->request('GET', '/v1/events/forwarding-rules', ['profileId' => zernio_profile()])['forwardingRules'] ?? []) as $x) if ((string)($x['destinationId'] ?? '') === $id) $rid = (string)($x['id'] ?? $x['_id'] ?? '');
        if ($rid === '') throw new RuntimeException(t('لم تؤكد خدمة الربط التفعيل، فلم يبدأ الإرسال. حاول مرة أخرى.')); // بلا رقم لا نستطيع إيقافها لاحقًا
        $q = db()->prepare('SELECT COALESCE(MAX(id), 0) FROM crm_acts WHERE workspace_id = ?'); $q->execute([$wid]); // من الآن فقط: لا نرسل ما سبق التفعيل
        adst_put($wid, ['on' => 1, 'rule' => $rid, 'px' => $px[$pick], 'by' => (int)(current_user()['id'] ?? 0), 'at' => time(), 'cur' => (int)$q->fetchColumn(), 'n' => 0, 'miss' => 0]);
    } finally { ai_unlock('adst', $wid); }
    log_activity('ads.stages_on', $px[$pick]);
}
function adst_off(?Zernio $z, int $wid): void
{
    if (!adst_can()) throw new RuntimeException(t('مالكش صلاحية.')); if (!ai_lock('adst', $wid, 20)) throw new RuntimeException(t('العملية قيد التنفيذ الآن. انتظر لحظات ثم حاول.'));
    try {
        $c = adst_get($wid); $c['on'] = 0; adst_put($wid, $c); // يتوقف عندنا أولًا حتى لو تعذّر حذف القاعدة
        if (($c['rule'] ?? '') !== '') { if (!$z) throw new RuntimeException(t('توقّف الإرسال، وتعذّر حذف الربط لدى الخدمة. اضغط «أوقف» مرة أخرى لاحقًا.'));
            try { $z->request('DELETE', '/v1/events/forwarding-rules/' . rawurlencode($c['rule'])); } catch (ZernioException $e) { if ((int)$e->status !== 404) throw new RuntimeException(t('توقّف الإرسال، وتعذّر حذف الربط لدى الخدمة. اضغط «أوقف» مرة أخرى لاحقًا.')); }
            $c['rule'] = ''; adst_put($wid, $c); }
    } finally { ai_unlock('adst', $wid); }
    log_activity('ads.stages_off', (string)($c['px'] ?? ''));
}
/** من المهمة الدورية: يرسل المراحل التي تغيّرت منذ آخر مرة. خطأ مؤقت يوقف الدورة دون أن يضيع شيء */
function adst_tick(): int
{
    $wid = (int)ws('id'); $c = adst_get($wid); if (empty($c['on']) || (int)($c['wait'] ?? 0) > time() || !module_enabled('crm') || !module_enabled('ads') || !($z = zernio_or_null()) || !ai_lock('adst', $wid)) return 0;
    $n = 0;
    try {
        $c = adst_get($wid); if (empty($c['on'])) return 0; $day = (new DateTime('now', new DateTimeZone(site_timezone())))->format('Y-m-d'); if (($c['day'] ?? '') !== $day) { $c['day'] = $day; $c['dn'] = 0; }
        $q = db()->prepare("SELECT id, lead_id FROM crm_acts WHERE workspace_id = ? AND id > ? AND kind = 'stage' ORDER BY id LIMIT 200"); $q->execute([$wid, (int)$c['cur']]); $rows = $q->fetchAll(PDO::FETCH_ASSOC); $done = []; $t0 = microtime(true); $cur = strtoupper((string)setting('crm_currency_' . $wid, ''));
        foreach ($rows as $r) {
            if ($c['dn'] >= ADST_DAY || microtime(true) - $t0 > 25) break; $id = (int)$r['lead_id'];
            if (!isset($done[$id])) {
                $l = crm_lead($id); $st = $l ? adst_status((string)$l['stage']) : '';
                if ($st !== '' && empty($l['unsub']) && strpos((string)$l['ext_id'], 'ad:') === 0 && ($x = substr((string)$l['ext_id'], 3)) !== '') {
                    $b = ['status' => $st]; if ($st === 'converted' && (float)$l['deal_value'] > 0 && preg_match('/^[A-Z]{3}$/', $cur)) $b += ['value' => (float)$l['deal_value'], 'currency' => $cur];
                    try { $z->request('PATCH', '/v1/ads/leads/' . rawurlencode($x), [], $b); $n++; $c['n']++; $c['dn']++; $c['last'] = time(); $c['err'] = 0; }
                    catch (ZernioException $e) { $h = (int)$e->status; if (in_array($h, [400, 404, 409, 422], true)) $c['miss']++; // حساب موقوف (409) يخص هذا العميل وحده، فلا يوقف من بعده
                        else { $c['err'] = $h ?: 1; $c['wait'] = time() + (in_array($h, [401, 402, 403], true) ? 6 * 3600 : 600); break; } }
                }
                $done[$id] = 1; // المرحلة الحالية هي ما يُرسل، فتكرار التغيير لا يُرسل مرتين
            }
            $c['cur'] = (int)$r['id'];
        }
        adst_put($wid, $c);
    } finally { ai_unlock('adst', $wid); }
    return $n;
}
function adst_html(?Zernio $z, bool $setup): string
{
    if (!adst_can()) return ''; $c = adst_get((int)ws('id')); $on = !empty($c['on']); $u = url('ads', ['view' => 'results']); ob_start(); ?>
    <section class="card p-5" id="adst">
      <div class="flex flex-wrap items-center gap-2 mb-1"><b class="text-ink-900"><?= e(t('إرسال نتيجة العميل إلى Meta')) ?></b><span class="text-xs font-semibold rounded-full px-2.5 py-1 <?= $on ? 'bg-green-50 text-green-800' : 'bg-ink-100 text-ink-600' ?>"><?= e($on ? t('مفعّل') : t('متوقف')) ?></span></div>
      <p class="text-sm text-ink-600"><?= e(t('عندما يصبح العميل مهتمًا أو يشتري، نخبر Meta لتبحث إعلاناتك عن أشخاص يشبهونه. يشمل من ملأ نموذج إعلان على Meta فقط.')) ?></p>
      <?php if ($on || ($c['rule'] ?? '') !== ''): ?>
      <p class="text-sm text-ink-800 mt-3"><?= e(t('البكسل: %s', $c['px'] ?? '')) ?> · <?= e(t('أُرسل: %s', ads_num($c['n'] ?? 0))) ?><?php if (!empty($c['last'])): ?> · <?= e(t('آخر إرسال: %s', fmt_date('@' . (int)$c['last'], 'Y-m-d H:i'))) ?><?php endif; ?><?php if (!empty($c['miss'])): ?> · <?= e(t('لم تتعرف المنصة عليهم: %s', ads_num($c['miss']))) ?><?php endif; ?></p>
      <?php if ($on && !empty($c['err'])): ?><p class="text-sm rounded-xl bg-amber-50 text-amber-900 p-3 mt-3"><?= e(in_array((int)$c['err'], [401, 402, 403], true) ? t('رفضت خدمة الربط الإرسال. راجع حالة الربط، وسنعيد المحاولة تلقائيًا.') : t('تعذّر آخر إرسال، وسنعيد المحاولة تلقائيًا دون أن يضيع شيء.')) ?></p><?php endif; ?>
      <form method="post" action="<?= e($u) ?>" class="mt-3" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="stages_off"><button class="btn-ghost"><?= e(t('أوقف الإرسال')) ?></button></form>
      <?php elseif (!$setup): ?><a class="btn-ghost mt-3" href="<?= e(url('ad_builder', ['view' => 'results', 'stages' => 1]) . '#adst') ?>"><?= e(t('إعداد الإرسال')) ?></a>
      <?php else: $er = []; $px = []; if ($z) try { $px = adst_pixels($z, $er); } catch (ZernioException $e) { $er[] = ads_err($e); } ?>
      <?php foreach ($er as $x): ?><p class="text-sm text-amber-800 mt-3"><?= e($x) ?></p><?php endforeach; ?>
      <?php if (!$px): ?><p class="text-sm text-ink-600 mt-3"><?= e(t('لم نجد بكسل Meta في الحسابات المربوطة. أنشئ واحدًا من مدير الأحداث في Meta ثم حدّث الصفحة.')) ?></p>
      <?php else: ?><form method="post" action="<?= e($u) ?>" class="mt-4 space-y-3 max-w-xl" data-no-ajax><?= csrf_field() ?><input type="hidden" name="action" value="stages_on">
        <label class="block"><span class="label"><?= e(t('البكسل')) ?></span><select name="pick" class="input" required><option value=""><?= e(t('اختر البكسل')) ?></option><?php foreach ($px as $k => $v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
        <ul class="text-sm text-ink-700 list-disc ps-5 space-y-1"><li><?= e(t('نرسل إلى Meta: «مهتم» أو «أصبح عميلًا»، وقيمة الصفقة وعملتها.')) ?></li><li><?= e(t('لا نرسل: الاسم أو الرقم أو البريد أو الملاحظات. ومن ألغى الاشتراك لا يُرسل.')) ?></li><li><?= e(t('يبدأ من لحظة التفعيل، وبحد %s عميل يوميًا، ويمكنك إيقافه في أي وقت.', ADST_DAY)) ?></li></ul>
        <label class="flex items-start gap-2 text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-xl p-3"><input type="checkbox" name="agree" value="1" class="mt-0.5" required><span><?= e(t('أؤكد أن سياسة الخصوصية لدينا تسمح بمشاركة نتيجة العميل مع Meta.')) ?></span></label>
        <button class="btn-primary"><?= e(t('فعّل الإرسال')) ?></button></form><?php endif; endif; ?>
    </section>
    <?php return (string)ob_get_clean();
}
