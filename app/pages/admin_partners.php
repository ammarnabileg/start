<?php
/** إدارة المنصة: الشركاء الذين يفتحون شركات لعملائهم عبر API. المفاتيح تُحفظ مشفّرة ولا تُعرض بعد الحفظ */
admin_only();
$back = url('admin_partners');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = in_str($_POST, 'action', 20); $id = (int)in_str($_POST, 'id', 12); $_SESSION['partner_old'] = ['id' => $id, 'name' => in_str($_POST, 'name', 120), 'return_hosts' => in_str($_POST, 'return_hosts', 500), 'ai_model' => in_str($_POST, 'ai_model', 120)]; // تعود مع الخطأ، بلا مفاتيح
    if ($bad = admin_password_error()) { flash('error', $bad); redirect($back); }
    $st = db()->prepare('SELECT * FROM partners WHERE id = ?'); $st->execute([$id]); $p = $st->fetch() ?: null;
    if ($id && !$p) { flash('error', t('الشريك غير موجود.')); redirect($back); }
    if ($act === 'save') {
        $name = in_str($_POST, 'name', 120); $hosts = [];
        foreach (preg_split('/[\s,]+/', strtolower(in_str($_POST, 'return_hosts', 500)), -1, PREG_SPLIT_NO_EMPTY) as $h) { if (!preg_match('/^(?=.{4,190}$)(\*\.)?([a-z0-9-]+\.)+[a-z]{2,}$/', $h)) { flash('error', t('اكتب نطاقات العودة مثل kuw1.com بلا https.')); redirect($back); } $hosts[] = $h; }
        $c = $p ? partner_creds($p) : []; $prov = in_str($_POST, 'ai_provider', 20);
        foreach (['zernio_key', 'ai_key'] as $k) if (($v = trim(in_pass($k))) !== '') { if (!preg_match('/^[\x21-\x7E]{16,400}$/', $v)) { flash('error', t('مفتاح الـ API غير صحيح. انسخه كاملًا دون مسافات.')); redirect($back); } $c[$k] = $v; }
        if (!empty($_POST['ai_key_del']) && trim(in_pass('ai_key')) === '') unset($c['ai_key']); $c['ai_provider'] = in_array($prov, ai_provider_keys(), true) ? $prov : ''; $c['ai_model'] = in_str($_POST, 'ai_model', 120);
        if ($name === '' || !$hosts || ($c['zernio_key'] ?? '') === '') { flash('error', t('اكتب الاسم ونطاق العودة ومفتاح Zernio.')); redirect($back); }
        $row = [$name, encrypt_secret(json_encode($c)), implode(',', array_unique($hosts)), !empty($_POST['active']) ? 1 : 0];
        if ($p) db()->prepare('UPDATE partners SET name = ?, credentials = ?, return_hosts = ?, active = ? WHERE id = ?')->execute(array_merge($row, [$id]));
        else { $key = partner_new_key('partner'); db()->prepare('INSERT INTO partners (name, credentials, return_hosts, active, key_hash, created_by) VALUES (?, ?, ?, ?, ?, ?)')->execute(array_merge($row, [hash('sha256', $key), (int)current_user()['id']])); $_SESSION['partner_key'] = $key; }
        unset($_SESSION['partner_old']); log_activity('partner.save', $name); flash('success', t('تم الحفظ.'));
        $kn = []; foreach ($c['ai_model'] !== '' && $c['ai_provider'] !== '' ? ai_catalog() : [] as $m) if ($m['provider'] === $c['ai_provider']) $kn[] = $m['model'];
        if ($kn && !in_array($c['ai_model'], $kn, true)) flash('info', t('الموديل «%1$s» ليس في قائمة %2$s المعروفة هنا. تأكد من كتابة اسمه.', $c['ai_model'], ai_provider_name($c['ai_provider'])));
    } elseif ($act === 'rotate' && $p) {
        $key = partner_new_key('partner'); db()->prepare('UPDATE partners SET key_hash = ? WHERE id = ?')->execute([hash('sha256', $key), $id]); $_SESSION['partner_key'] = $key;
        unset($_SESSION['partner_old']); log_activity('partner.rotate', $p['name']); flash('success', t('صدر مفتاح جديد، وتوقف القديم.'));
    }
    redirect($back);
}
$rows = db()->query('SELECT p.*, (SELECT COUNT(*) FROM partner_companies c WHERE c.partner_id = p.id) AS n FROM partners p ORDER BY p.id')->fetchAll();
$new = (string)($_SESSION['partner_key'] ?? ''); $old = (array)($_SESSION['partner_old'] ?? []); unset($_SESSION['partner_key'], $_SESSION['partner_old']);
$mods = []; foreach (ai_catalog() as $m) $mods[$m['provider']][] = $m['model'];
render(t('الشركاء'), 'admin_partners', function () use ($rows, $new, $old, $mods) {
    $in = function (string $n, string $l, string $v = '', string $type = 'text', string $ph = '', string $dl = '') { return '<label class="block"><span class="label">' . e($l) . '</span><input class="input" dir="auto" name="' . $n . '" type="' . $type . '" value="' . e($v) . '" placeholder="' . e($ph) . '" autocomplete="' . ($type === 'password' ? 'new-password' : 'off') . '"' . ($dl !== '' ? ' list="' . e($dl) . '"' : '') . '></label>'; };
    echo '<p class="text-sm text-ink-600 mb-4">' . e(t('الشريك نظام خارجي يفتح شركات لعملائه ويشغّل النشر من شاشاته. كل شركة لها مفتاحها وحدودها، ومفتاح Zernio محدود بملفها وحدها يصدر تلقائيًّا من المفتاح المسجّل هنا، فيلزم أن يكون كامل الصلاحية.')) . '</p>';
    if ($new !== '') echo '<div class="card p-4 mb-4"><b>' . e(t('مفتاح الشريك. انسخه الآن، فلن يظهر مرة أخرى:')) . '</b><code dir="ltr" class="block break-all text-sm mt-2">' . e($new) . '</code><button type="button" class="btn-ghost mt-3" data-copy-key>' . e(t('نسخ')) . '</button><script>document.querySelector("[data-copy-key]").onclick=function(){var b=this,c=b.previousElementSibling;navigator.clipboard.writeText(c.textContent).then(function(){fxToast(' . json_encode(t('نُسخ'), JSON_HEX_TAG) . ')},function(){getSelection().selectAllChildren(c)})}</script></div>';
    // قائمة لكل مزود مربوط في مساحتك، والكتابة الحرة تبقى متاحة
    foreach ($mods as $k => $l) echo '<datalist id="pm-' . e($k) . '">' . implode('', array_map(function ($m) { return '<option value="' . e($m) . '">'; }, $l)) . '</datalist>';
    foreach (array_merge($rows, [null]) as $p) {
        $c = $p ? partner_creds($p) : []; $id = (int)($p['id'] ?? 0); $o = $old && (int)$old['id'] === $id ? $old : []; $saved = t('محفوظ. اتركه فارغًا ليبقى كما هو');
        echo '<form method="post" class="card p-5 mb-4 space-y-3">' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '"><h2 class="font-bold">' . e($p ? $p['name'] : t('شريك جديد')) . ($p ? ' <span class="text-sm text-ink-500">' . e(t('%s شركة', (int)$p['n']) . ' · ' . (($ls = (int)setting('partner_seen_' . $id, '0')) ? t('آخر طلب: %s', fmt_date('@' . $ls, 'd/m/Y H:i')) : t('لم يصل منه طلب بعد'))) . '</span>' : '') . '</h2><div class="grid sm:grid-cols-2 gap-3">'
            . $in('name', t('الاسم'), (string)($o['name'] ?? $p['name'] ?? '')) . $in('return_hosts', t('نطاقات العودة بعد ربط الحساب'), (string)($o['return_hosts'] ?? $p['return_hosts'] ?? ''), 'text', 'kuw1.com')
            . $in('zernio_key', t('مفتاح Zernio'), '', 'password', !empty($c['zernio_key']) ? $saved : '')
            . '<label class="block"><span class="label">' . e(t('مزود الذكاء الاصطناعي')) . '</span><select class="input" name="ai_provider"><option value="">-</option>' . implode('', array_map(function ($x) use ($c) { return '<option value="' . $x . '"' . (($c['ai_provider'] ?? '') === $x ? ' selected' : '') . '>' . e(ai_provider_name($x)) . '</option>'; }, ai_provider_keys())) . '</select></label>'
            . $in('ai_key', t('مفتاح الذكاء الاصطناعي'), '', 'password', !empty($c['ai_key']) ? $saved : '') . $in('ai_model', t('اسم الموديل'), (string)($o['ai_model'] ?? $c['ai_model'] ?? ''), 'text', '', 'pm-' . ($c['ai_provider'] ?? ''))
            . '</div><label class="flex items-center gap-2"><input type="checkbox" name="active" value="1"' . (!empty($p['active']) ? ' checked' : '') . '> ' . e(t('مفعّل')) . '</label>' . (!empty($c['ai_key']) ? '<label class="flex items-center gap-2"><input type="checkbox" name="ai_key_del" value="1"> ' . e(t('احذف مفتاح الذكاء الاصطناعي المحفوظ')) . '</label>' : '') . admin_password_field('pw' . $id)
            . '<div class="flex gap-2"><button class="btn-primary" name="action" value="save">' . e(t('حفظ')) . '</button>' . ($p ? '<button class="btn-ghost" name="action" value="rotate">' . e(t('إصدار مفتاح جديد')) . '</button>' : '') . '</div></form>';
    }
    echo '<script>document.querySelectorAll("[name=ai_provider]").forEach(function(s){s.addEventListener("change",function(){s.form.elements.ai_model.setAttribute("list","pm-"+s.value)})})</script>';
});
