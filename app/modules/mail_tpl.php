<?php
/** قوالب البريد المشتركة لأعضاء الشركة، والخانات التي تُملأ من ملف العميل، والوقت المناسب في بلده */
function mt_can(array $r): bool { return (int)$r['user_id'] === (int)(current_user()['id'] ?? 0) || can('team.manage') || can('crm.manage'); }
function mt_list(int $wid): array
{
    $q = db()->prepare('SELECT id, user_id, name, code, subject, body FROM mail_templates WHERE workspace_id = ? ORDER BY name LIMIT 200'); $q->execute([$wid]);
    return array_map(function ($r) { return ['id' => (int)$r['id'], 'n' => (string)$r['name'], 'c' => (string)$r['code'], 's' => (string)$r['subject'], 'b' => (string)$r['body'], 'ed' => mt_can($r)]; }, $q->fetchAll());
}
function mt_one(int $wid, int $id): array
{
    $q = db()->prepare('SELECT id, user_id FROM mail_templates WHERE id = ? AND workspace_id = ?'); $q->execute([$id, $wid]); $r = $q->fetch(); if (!$r) throw new RuntimeException(t('لم نجد هذا القالب. ربما حُذف.'));
    if (!mt_can($r)) throw new RuntimeException(t('يعدّل القالب من أنشأه أو مدير الشركة.')); return $r;
}
function mt_save(int $wid, int $uid, array $p): void
{
    $s = function (string $k, int $n) use ($p): string { return is_string($p[$k] ?? null) ? mb_substr(trim((string)preg_replace('/\s+/u', ' ', mb_scrub($p[$k], 'UTF-8'))), 0, $n) : ''; };
    $n = $s('name', 80); $c = mb_strtolower(ltrim($s('code', 31), '/')); $id = (int)$s('id', 12); $h = is_string($p['html'] ?? null) ? $p['html'] : ''; if ($n === '') throw new RuntimeException(t('اكتب اسم القالب.'));
    if ($c !== '' && !preg_match('/^[\p{L}\p{N}_-]{2,30}$/u', $c)) throw new RuntimeException(t('الاختصار من حرفين إلى 30 حرفًا أو رقمًا، بلا مسافات.')); if (strlen($h) > 100000) throw new RuntimeException(t('نص القالب طويل جدًا.'));
    $h = mi_html_out($h, 1); if (utrim(html_entity_decode(strip_tags($h), ENT_QUOTES, "UTF-8"), " \n\r\t\u{a0}") === '') throw new RuntimeException(t('اكتب نص القالب.')); if ($id) mt_one($wid, $id);
    ai_lock('mail_tpl', $wid, 5);
    try {
        if ($c !== '') { $q = db()->prepare('SELECT 1 FROM mail_templates WHERE workspace_id = ? AND code = ? AND id <> ?'); $q->execute([$wid, $c, $id]); if ($q->fetchColumn()) throw new RuntimeException(t('هذا الاختصار مستخدم في قالب آخر.')); }
        if ($id) db()->prepare('UPDATE mail_templates SET name = ?, code = ?, subject = ?, body = ? WHERE id = ? AND workspace_id = ?')->execute([$n, $c, $s('subject', 250), $h, $id, $wid]);
        else { $q = db()->prepare('SELECT COUNT(*) FROM mail_templates WHERE workspace_id = ?'); $q->execute([$wid]); if ((int)$q->fetchColumn() >= 200) throw new RuntimeException(t('وصلت الشركة إلى 200 قالب. احذف قالبًا أولًا.')); db()->prepare('INSERT INTO mail_templates (workspace_id, user_id, name, code, subject, body) VALUES (?, ?, ?, ?, ?, ?)')->execute([$wid, $uid, $n, $c, $s('subject', 250), $h]); }
    } finally { ai_unlock('mail_tpl', $wid); }
    log_activity('mail.tpl_save', $n);
}
function mt_del(int $wid, int $id): void { mt_one($wid, $id); db()->prepare('DELETE FROM mail_templates WHERE id = ? AND workspace_id = ?')->execute([$id, $wid]); log_activity('mail.tpl_del', '#' . $id); }

/** البلد: [المنطقة الزمنية، أيام العطلة (0 = الأحد)، الاسم، أسماء في ملفات العملاء]. دول بمنطقة زمنية واحدة فقط */
function mt_countries(): array
{
    $g = [5, 6]; $w = [6, 0];
    return ['sa' => ['Asia/Riyadh', $g, t('السعودية'), 'saudi|سعودي'], 'ae' => ['Asia/Dubai', $w, t('الإمارات'), 'emirates|uae|الإمارات|الامارات'], 'eg' => ['Africa/Cairo', $g, t('مصر'), 'egypt|مصر'], 'kw' => ['Asia/Kuwait', $g, t('الكويت'), 'kuwait|الكويت'], 'qa' => ['Asia/Qatar', $g, t('قطر'), 'qatar|قطر'], 'bh' => ['Asia/Bahrain', $g, t('البحرين'), 'bahrain|البحرين'], 'om' => ['Asia/Muscat', $g, t('عُمان'), 'oman|عمان|عُمان'], 'jo' => ['Asia/Amman', $g, t('الأردن'), 'jordan|الأردن|الاردن'], 'ma' => ['Africa/Casablanca', $w, t('المغرب'), 'morocco|المغرب'], 'tn' => ['Africa/Tunis', $w, t('تونس'), 'tunisia|تونس'], 'tr' => ['Europe/Istanbul', $w, t('تركيا'), 'turkey|türkiye|تركيا'], 'in' => ['Asia/Kolkata', $w, t('الهند'), '^india|الهند'], 'pk' => ['Asia/Karachi', $w, t('باكستان'), 'pakistan|باكستان'], 'uk' => ['Europe/London', $w, t('المملكة المتحدة'), 'united kingdom|بريطانيا|المملكة المتحدة'], 'de' => ['Europe/Berlin', $w, t('ألمانيا'), 'germany|ألمانيا|المانيا'], 'fr' => ['Europe/Paris', $w, t('فرنسا'), 'france|فرنسا'], 'it' => ['Europe/Rome', $w, t('إيطاليا'), 'italy|إيطاليا|ايطاليا'], 'nl' => ['Europe/Amsterdam', $w, t('هولندا'), 'netherlands|هولندا']];
}
/** أول 10 صباحًا في يوم عمل ببلد المستلم، مكتوبًا بتوقيت الشركة */
function mt_when(string $email, string $country): ?array
{
    $l = mt_countries(); $k = ''; $c = mb_strtolower(trim($country)); if ($c !== '') { if (isset($l[$c])) $k = $c; elseif ($c === 'gb') $k = 'uk'; else foreach ($l as $i => $x) if (preg_match('/' . $x[3] . '/u', $c)) { $k = $i; break; } }
    if ($k === '' && $c === '') { $d = strtolower((string)substr((string)strrchr($email, '.'), 1)); if (isset($l[$d])) $k = $d; } if ($k === '') return null;
    $d = new DateTime('now', new DateTimeZone($l[$k][0])); $now = clone $d; $d->setTime(10, 0); for ($i = 0; $i < 9 && ($d->getTimestamp() < $now->getTimestamp() + 300 || in_array((int)$d->format('w'), $l[$k][1], true)); $i++) $d->modify('+1 day')->setTime(10, 0);
    $d->setTimezone(new DateTimeZone(site_timezone())); return ['at' => $d->format('Y-m-d\TH:i'), 'l' => t('10 صباحًا بتوقيت %s', $l[$k][2])];
}
/** اسم المستلم وشركته مما يحق للعضو رؤيته */
function mt_fill(string $em): array
{
    if (!filter_var($em, FILTER_VALIDATE_EMAIL)) return ['n' => '', 'c' => '', 'w' => null]; $n = $c = $k = '';
    if (ms_crm()) {
        $l = crm_dup_lead(0, '', $em); if ($l && crm_can_edit($l)) { $n = trim((string)$l['name']); $c = trim((string)$l['company']); $k = (string)($l['country'] ?? ''); }
        if ($n === '' && ($v = ms_vendor($em))) { $q = db()->prepare('SELECT name FROM vendor_contacts WHERE vendor_id = ? AND workspace_id = ? AND LOWER(email) = ? ORDER BY id LIMIT 1'); $q->execute([(int)$v['id'], (int)ws('id'), mb_strtolower($em)]); $n = trim((string)$q->fetchColumn()); $c = (string)$v['name']; }
    }
    return ['n' => $n, 'c' => $c, 'w' => mt_when($em, $k)];
}
/** مواعيد جاهزة بتوقيت الشركة */
function mt_slots(): array
{
    $z = new DateTimeZone(site_timezone()); $o = []; foreach ([['tomorrow', t('غدًا 9 صباحًا')], ['next sunday', t('الأحد القادم 9 صباحًا')], ['next monday', t('الاثنين القادم 9 صباحًا')]] as [$d, $l]) { $v = (new DateTime($d, $z))->setTime(9, 0)->format('Y-m-d\TH:i'); if (!in_array($v, array_column($o, 0), true)) $o[] = [$v, $l]; } return $o;
}
