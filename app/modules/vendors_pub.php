<?php
/** روابط الموردين العامة: رابط يحدّث منه المورد بياناته باعتماد، ورابط قائمة مختصرة للقراءة. مغلقة حتى يفعّلها مدير الموردين، ولكل رابط تاريخ انتهاء */
function vendors_db17(): void
{
    vendors_db16(); if (setting('vendors_db_v19', '') === '1') return;
    ai_lock('vendors_db', 0, 20); unset($GLOBALS['__settings']); if (setting('vendors_db_v19', '') === '1') { ai_unlock('vendors_db', 0); return; }
    db()->exec('CREATE TABLE IF NOT EXISTS vendor_pub (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, workspace_id INT UNSIGNED NOT NULL, kind VARCHAR(4) NOT NULL, vendor_id INT UNSIGNED NOT NULL DEFAULT 0, user_id INT UNSIGNED NULL, title VARCHAR(160) NOT NULL DEFAULT \'\', vids TEXT NULL, reach TINYINT(1) NOT NULL DEFAULT 0, token_hash CHAR(64) NOT NULL, token_enc VARCHAR(400) NOT NULL, data TEXT NULL, expires_at DATETIME NOT NULL, opened_at DATETIME NULL, sent_at DATETIME NULL, revoked_at DATETIME NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY tk (token_hash), INDEX wk (workspace_id, kind, vendor_id)) DEFAULT CHARSET=utf8mb4');
    save_setting('vendors_db_v19', '1'); ai_unlock('vendors_db', 0);
}
const VPB_F = ['domain', 'email', 'phone', 'country', 'city', 'services'];
function vpb_set(int $wid): array { $s = json_decode((string)setting('vendor_pub_set_' . $wid, ''), true) ?: []; return ['up' => empty($s['up']) ? 0 : 1, 'list' => empty($s['list']) ? 0 : 1]; }
function vpb_labels(): array { return ['domain' => t('الموقع الإلكتروني'), 'email' => t('البريد الإلكتروني'), 'phone' => t('الهاتف'), 'country' => t('الدولة'), 'city' => t('المدينة'), 'services' => t('الخدمات والمنتجات'), 'person' => t('شخص للتواصل')]; }

function vpb_make(int $wid, string $kind, int $vid, array $vids, string $title, bool $reach, int $days, int $uid): int
{
    $t = bin2hex(random_bytes(20)); if ($kind === 'up') db()->prepare("UPDATE vendor_pub SET revoked_at = NOW() WHERE workspace_id = ? AND kind = 'up' AND vendor_id = ? AND sent_at IS NULL AND revoked_at IS NULL")->execute([$wid, $vid]); // رابط واحد لكل شركة، وما أرسله المورد وينتظر الاعتماد يبقى
    db()->prepare('INSERT INTO vendor_pub (workspace_id, kind, vendor_id, user_id, title, vids, reach, token_hash, token_enc, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW() + INTERVAL ' . max(1, min(60, $days)) . ' DAY)')->execute([$wid, $kind, $vid, $uid, $title, $vids ? implode(',', $vids) : null, $reach ? 1 : 0, hash('sha256', $t), encrypt_secret($t)]);
    $id = (int)db()->lastInsertId(); log_activity('vendors.pub_link', $kind === 'up' ? '#' . $vid : $title); return $id;
}
function vpb_row(array $l): array
{
    $t = decrypt_secret((string)$l['token_enc']); return ['id' => (int)$l['id'], 't' => (string)$l['title'], 'n' => $l['vids'] ? count(explode(',', (string)$l['vids'])) : 0, 'reach' => (int)$l['reach'], 'url' => $t === '' || (int)$l['late'] ? '' : clean_url(rtrim(base_url(), '/') . '/' . url('vendor_link', ['t' => $t])), 'exp' => fmt_date((string)$l['expires_at'], 'Y-m-d'), 'late' => (int)$l['late'], 'seen' => $l['opened_at'] ? fmt_date((string)$l['opened_at'], 'Y-m-d H:i') : ''];
}
/** ما أرسله المورد مقابل المحفوظ الآن: ما اختلف فقط */
function vpb_diff(array $v, array $d): array
{
    $o = []; $lb = vpb_labels();
    foreach (VPB_F as $k) { if (!array_key_exists($k, $d)) continue; $old = $k === 'services' ? vendors_svc_names($v['services']) : trim((string)$v[$k]); $new = $k === 'services' ? array_values((array)$d[$k]) : (string)$d[$k]; if ($new === '' || $new === [] || $new === $old || ($k === 'country' && vendors_country_key($new) === vendors_country_key($old))) continue; $j = function ($x) use ($k) { return is_array($x) ? implode(lang() === 'en' ? ', ' : '، ', $x) : ($k === 'country' ? vendors_country_name($x) : $x); }; $o[] = ['k' => $k, 'l' => $lb[$k], 'old' => $j($old), 'new' => $j($new)]; }
    if (!empty($d['person']['name'])) $o[] = ['k' => 'person', 'l' => $lb['person'], 'old' => '', 'new' => implode(' · ', array_filter([$d['person']['name'], $d['person']['title'], $d['person']['email'], $d['person']['phone']]))];
    return $o;
}
function vpb_info(int $wid, int $vid): ?array
{
    $q = db()->prepare('SELECT * FROM vendors WHERE id = ? AND workspace_id = ?'); $q->execute([$vid, $wid]); $v = $q->fetch(); if (!$v) return null;
    $q = db()->prepare("SELECT *, expires_at < NOW() late FROM vendor_pub WHERE workspace_id = ? AND kind = 'up' AND vendor_id = ? AND revoked_at IS NULL ORDER BY sent_at IS NULL, id DESC"); $q->execute([$wid, $vid]); $w = null; $l = null;
    foreach ($q->fetchAll() as $r) { if ($r['sent_at']) { $w = $w ?? ['id' => (int)$r['id'], 'at' => fmt_date((string)$r['sent_at'], 'Y-m-d H:i'), 'd' => vpb_diff($v, json_decode((string)$r['data'], true) ?: [])]; } elseif (!$l) $l = vpb_row($r); }
    return ['name' => (string)$v['name'], 'link' => $l, 'wait' => $w, 'set' => vpb_set($wid)];
}

/** الرابط العام. لا يعود شيء من رابط أُوقف أو رمز غير صحيح */
function vpb_get(string $t): ?array
{
    if (!preg_match('/^[a-f0-9]{40}$/', $t)) return null; vendors_db17(); $q = db()->prepare('SELECT l.*, l.expires_at < NOW() late, w.name co, w.status ws FROM vendor_pub l JOIN workspaces w ON w.id = l.workspace_id WHERE l.token_hash = ? AND l.revoked_at IS NULL'); $q->execute([hash('sha256', $t)]); $l = $q->fetch(); if (!$l || !in_array($l['kind'], ['up', 'list'], true)) return null;
    $wid = (int)$l['workspace_id']; $ids = $l['kind'] === 'up' ? [(int)$l['vendor_id']] : array_filter(array_map('intval', explode(',', (string)$l['vids']))); if (!$ids) return null;
    // الحقول العامة وحدها تُقرأ: لا تقييم ولا ملاحظات ولا حالة ولا أشخاص
    $q = db()->prepare('SELECT id, name, domain, country, city, services' . ($l['kind'] === 'up' || (int)$l['reach'] ? ', email, phone' : '') . ' FROM vendors WHERE workspace_id = ? AND id IN (' . implode(',', $ids) . ') ORDER BY name'); $q->execute([$wid]); $vs = $q->fetchAll(PDO::FETCH_ASSOC);
    return $vs ? ['l' => $l, 'vs' => $vs] : null;
}
/** يحفظ ما كتبه المورد في انتظار الاعتماد، ولا يغيّر بيانات الشركة. يعيد نص الخطأ أو '' */
function vpb_save(array $p, array $in): string
{
    $l = $p['l']; $s = function ($k, $n) use ($in) { return is_scalar($in[$k] ?? '') ? mb_substr(trim((string)($in[$k] ?? '')), 0, $n) : ''; }; $d = [];
    $d['domain'] = vendors_dom($s('domain', 190)); if ($d['domain'] === null) return t('اكتب الدومين بشكل صحيح، مثل company.com');
    foreach (['email', 'p_email'] as $k) { $d[$k] = mb_strtolower($s($k, 190)); if ($d[$k] !== '' && !filter_var($d[$k], FILTER_VALIDATE_EMAIL)) return t('اكتب البريد الإلكتروني بشكل صحيح.'); }
    foreach (['phone', 'p_phone'] as $k) { $d[$k] = vendors_phone_in($s($k, 40)); if ($d[$k] === null) return t('اكتب رقم هاتف صحيحًا، من 7 إلى 15 رقمًا.'); }
    $d['country'] = $s('country', 80); $d['city'] = $s('city', 80); $sv = []; foreach (preg_split('/\r\n|\r|\n/', $s('services', 4000)) as $x) { $x = mb_substr(trim($x), 0, 80); $lk = mb_strtolower($x, 'UTF-8'); if ($x !== '' && !isset($sv[$lk])) $sv[$lk] = $x; } $d['services'] = array_slice(array_values($sv), 0, 60);
    $d['person'] = ['name' => $s('p_name', 160), 'title' => $s('p_title', 160), 'email' => $d['p_email'], 'phone' => $d['p_phone']]; unset($d['p_email'], $d['p_phone']); if ($d['person']['name'] === '' && $d['person']['email'] . $d['person']['phone'] !== '') return t('اكتب اسم شخص التواصل.'); if ($d['person']['name'] !== '' && $d['person']['email'] . $d['person']['phone'] === '') return t('أضف إيميل الشخص أو رقمه.');
    if (!vpb_diff($p['vs'][0], $d)) return t('لم تغيّر شيئًا. عدّل ما تريد ثم أرسل.');
    $first = !$l['sent_at']; $up = db()->prepare('UPDATE vendor_pub SET data = ?, sent_at = NOW() WHERE id = ? AND revoked_at IS NULL'); $up->execute([json_encode($d, JSON_UNESCAPED_UNICODE), (int)$l['id']]); if (!$up->rowCount()) return t('هذا الرابط لم يعد متاحًا. اطلب رابطًا جديدًا ممن أرسله.');
    if ($first) notif_add((int)$l['workspace_id'], (int)$l['user_id'], null, 'vendor', ['أرسلت «%1$s» بياناتها المحدّثة، وتنتظر اعتمادك', (string)$p['vs'][0]['name'], '#' . (int)$l['vendor_id']]); return '';
}
/** يعتمد الحقول المختارة أو يرفض الكل. الحجز أولًا، فلا يعتمد عضوان معًا */
function vpb_decide(int $wid, int $id, array $keys, int $uid): string
{
    $pdo = db(); if (!ai_lock('vendor_dom', $wid, 5)) return t('يحفظ زميل شركة أخرى الآن. أعد المحاولة بعد لحظات.'); $pdo->beginTransaction();
    try { $no = function (string $m) use ($pdo) { $pdo->rollBack(); return $m; };
        $q = $pdo->prepare("SELECT * FROM vendor_pub WHERE id = ? AND workspace_id = ? AND kind = 'up' AND sent_at IS NOT NULL AND revoked_at IS NULL FOR UPDATE"); $q->execute([$id, $wid]); $l = $q->fetch(); if (!$l) return $no(t('اعتمد زميل هذه البيانات أو رفضها. حدّث الصفحة.'));
        $q = $pdo->prepare('SELECT * FROM vendors WHERE id = ? AND workspace_id = ? FOR UPDATE'); $q->execute([(int)$l['vendor_id'], $wid]); $v = $q->fetch(); if (!$v) return $no(t('الشركة غير موجودة.')); $d = json_decode((string)$l['data'], true) ?: []; $ok = array_intersect($keys, array_column(vpb_diff($v, $d), 'k')); $u = [];
        foreach (VPB_F as $k) if (in_array($k, $ok, true)) $u[$k] = $k === 'services' ? json_encode(array_values((array)$d[$k]), JSON_UNESCAPED_UNICODE) : $d[$k];
        if (isset($u['domain'])) { $q = $pdo->prepare('SELECT name FROM vendors WHERE workspace_id = ? AND domain = ? AND id <> ?'); $q->execute([$wid, $u['domain'], (int)$v['id']]); $n = $q->fetchColumn(); if ($n !== false) return $no(t('الدومين مسجّل بالفعل لشركة «%s».', (string)$n)); }
        if ($u) $pdo->prepare('UPDATE vendors SET ' . implode(' = ?, ', array_keys($u)) . ' = ? WHERE id = ? AND workspace_id = ?')->execute(array_merge(array_values($u), [(int)$v['id'], $wid]));
        if (in_array('person', $ok, true)) { $c = $d['person']; $q = $pdo->prepare("SELECT 1 FROM vendor_contacts WHERE vendor_id = ? AND workspace_id = ? AND ((email <> '' AND email = ?) OR (name = ? AND phone <> '' AND phone = ?))"); $q->execute([(int)$v['id'], $wid, $c['email'], $c['name'], $c['phone']]); if (!$q->fetchColumn()) $pdo->prepare('INSERT INTO vendor_contacts (vendor_id, workspace_id, name, title, email, phone) VALUES (?, ?, ?, ?, ?, ?)')->execute([(int)$v['id'], $wid, $c['name'], $c['title'] ?: null, $c['email'] ?: null, $c['phone'] ?: null]); }
        $pdo->prepare('UPDATE vendor_pub SET revoked_at = NOW() WHERE id = ?')->execute([$id]); if (isset($u['services'])) vendors_roles_sync((int)$v['id']); $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log('vendor pub: ' . $e->getMessage()); return t('تعذّر الحفظ. حاول مرة أخرى.'); } finally { ai_unlock('vendor_dom', $wid); }
    log_activity($ok ? 'vendors.pub_ok' : 'vendors.pub_no', '#' . (int)$v['id'] . ' ' . $v['name']); return '';
}


/** عمليات الروابط والبطاقة. null إن لم تكن منها */
function vpb_act(string $a, int $wid, int $uid, bool $edit, bool $mgr): ?array
{
    if (!in_array($a, ['p_set', 'p_up', 'p_list', 'p_stop', 'p_dec'], true)) return null; $s = function (string $k, int $n) { return is_scalar($_POST[$k] ?? '') ? mb_substr(trim((string)($_POST[$k] ?? '')), 0, $n) : ''; }; $no = function (string $m, int $c = 422) { return ['ok' => false, 'error' => $m, '_c' => $c]; };
    if (!$edit) return $no(t('دورك يسمح بعرض الموردين فقط. اطلب صلاحية التعديل من مالك الشركة.'), 403); if (in_array($a, ['p_set', 'p_list'], true) && !$mgr) return $no(t('هذه الروابط يديرها مدير الموردين فقط.'), 403);
    if ($a === 'p_set') { $k = $s('k', 4); if (!in_array($k, ['up', 'list'], true)) return $no(t('طلب غير صحيح.')); $on = $s('on', 1) === '1'; setting_json_edit('vendor_pub_set_' . $wid, function (array $x) use ($k, $on) { $x[$k] = $on ? 1 : 0; return $x; }); log_activity('vendors.pub_set', $k . ':' . ($on ? 1 : 0)); return ['ok' => true]; }
    $set = vpb_set($wid); $off = t('هذه الروابط متوقفة. يفعّلها مدير الموردين.');
    if ($a === 'p_up') { if (!$set['up']) return $no($off, 403); $v = (int)$s('id', 12); if (!vpb_info($wid, $v)) return $no(t('الشركة غير موجودة.'), 404); vpb_make($wid, 'up', $v, [], '', false, (int)$s('days', 3) ?: 7, $uid); return ['ok' => true] + vpb_info($wid, $v); }
    if ($a === 'p_list') { if (!$set['list']) return $no($off, 403); $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $s('ids', 4000)))))), 0, 100); $tt = $s('title', 160); if ($tt === '') return $no(t('اكتب عنوان القائمة.')); if ($ids) { $q = db()->prepare('SELECT id FROM vendors WHERE workspace_id = ? AND id IN (' . implode(',', $ids) . ')'); $q->execute([$wid]); $ids = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)); } if (!$ids) return $no(t('اختر شركة واحدة على الأقل.')); $id = vpb_make($wid, 'list', 0, $ids, $tt, $s('reach', 1) === '1', (int)$s('days', 3) ?: 7, $uid); return ['ok' => true, 'new' => $id, 'items' => vpb_lists($wid)]; }
    if ($a === 'p_stop') { $q = db()->prepare('UPDATE vendor_pub SET revoked_at = NOW() WHERE id = ? AND workspace_id = ? AND revoked_at IS NULL AND sent_at IS NULL' . ($mgr ? '' : " AND kind = 'up'")); $q->execute([(int)$s('id', 12), $wid]); return $q->rowCount() ? ['ok' => true] : $no(t('هذا الرابط متوقف بالفعل.'), 409); }
    $k = json_decode($s('keys', 300), true); $e = vpb_decide($wid, (int)$s('id', 12), array_filter(is_array($k) ? $k : [], 'is_string'), $uid); return $e === '' ? ['ok' => true] : $no($e, 409);
}
function vpb_lists(int $wid): array { $q = db()->prepare("SELECT *, expires_at < NOW() late FROM vendor_pub WHERE workspace_id = ? AND kind = 'list' AND revoked_at IS NULL ORDER BY id DESC LIMIT 50"); $q->execute([$wid]); return array_map('vpb_row', $q->fetchAll()); }

function vpb_words(): array
{
    return ['upB' => t('رابط تحديث البيانات'), 'upH' => t('تحديث بيانات «%s»'), 'upP' => t('يكتب المورد بياناته من الرابط، ولا يتغيّر شيء حتى تعتمده.'), 'on' => t('تفعيل روابط تحديث البيانات'), 'onL' => t('تفعيل روابط القوائم'), 'off' => t('هذه الروابط متوقفة. يفعّلها مدير الموردين.'), 'stopAll' => t('إيقاف كل الروابط من هذا النوع'), 'make' => t('أنشئ رابطًا'), 'again' => t('رابط جديد'), 'copy' => t('نسخ الرابط'), 'copied' => t('نُسخ الرابط.'), 'stop' => t('إيقاف الرابط'), 'stopped' => t('توقف الرابط.'), 'days' => t('مدة الرابط'), 'dn' => [7 => t('7 أيام'), 14 => t('14 يومًا'), 30 => t('30 يومًا')], 'exp' => t('ينتهي في %s'), 'late' => t('انتهت مدته'), 'seen' => t('فُتح %s'), 'unseen' => t('لم يُفتح بعد'),
        'wait' => t('أرسل المورد هذه البيانات في %s. اختر ما تعتمده.'), 'f' => t('الحقل'), 'now' => t('المحفوظ الآن'), 'new' => t('ما كتبه المورد'), 'ok' => t('اعتماد المحدد'), 'no' => t('رفض الكل'), 'done' => t('حُفظت البيانات المعتمدة.'), 'rej' => t('رُفضت البيانات.'), 'same' => t('ما أرسله المورد مطابق للمحفوظ الآن.'), 'pick' => t('اختر حقلًا واحدًا على الأقل، أو ارفض الكل.'),
        'shB' => t('مشاركة'), 'shH' => t('مشاركة قائمة مختصرة'), 'shP' => t('صفحة للقراءة فقط: الاسم والموقع والدولة والخدمات. لا تعرض التقييم ولا الملاحظات ولا الأسعار.'), 'shT' => t('عنوان القائمة'), 'shR' => t('اعرض بريد الشركة وهاتفها'), 'shN' => t('الشركات: %s'), 'shL' => t('القوائم المشاركة'), 'shM' => t('تصل القائمة إلى 100 شركة.'),
        'call' => t('اتصال'), 'noTel' => t('لا يوجد رقم لهذه الشركة.'), 'sw' => t('اسحب الشركة يمينًا للاتصال، ويسارًا لواتساب.'), 'close' => t('إغلاق'), 'err' => t('تعذّر التحميل. حاول مرة أخرى.')];
}

/** أعلى صفحات المورد العامة: لوحة بهوية المنصة فيها من أرسل الرابط والعنوان والخطوات، ثم يبدأ المحتوى */
// شعار الشركة على لوحة داكنة: الشعار الشفاف ذو الأجزاء البيضاء يُعرض دون مربع أبيض، وتُقص الحواف الفارغة
function vpb_logo(array $l): array
{
    $o = ['src' => 'data:' . $l['mime'] . ';base64,' . base64_encode($l['data']), 'cls' => ''];
    if (!function_exists('imagecreatefromstring') || !($z = @getimagesizefromstring($l['data'])) || $z[0] * $z[1] > 16000000 || !($im = @imagecreatefromstring($l['data']))) return $o;
    imagepalettetotruecolor($im); $w = imagesx($im); $h = imagesy($im); $st = max(1, (int)(max($w, $h) / 160)); $x0 = $w; $y0 = $h; $x1 = $y1 = -1; $see = $lt = $cl = 0;
    for ($y = 0; $y < $h; $y += $st) for ($x = 0; $x < $w; $x += $st) { $c = imagecolorat($im, $x, $y); if ((($c >> 24) & 127) > 100) { $cl++; continue; } $see++; $x0 = min($x0, $x); $y0 = min($y0, $y); $x1 = max($x1, $x); $y1 = max($y1, $y); if (min(($c >> 16) & 255, ($c >> 8) & 255, $c & 255) > 215) $lt++; }
    if (!$see) { imagedestroy($im); return $o; }
    if ($cl > $see * .15) {
        $x0 = max(0, $x0 - $st); $y0 = max(0, $y0 - $st); $cw = min($w, $x1 + $st + 1) - $x0; $ch = min($h, $y1 + $st + 1) - $y0;
        if (($cw < $w * .95 || $ch < $h * .95) && ($cp = imagecrop($im, ['x' => $x0, 'y' => $y0, 'width' => $cw, 'height' => $ch]))) { imagesavealpha($cp, true); ob_start(); imagepng($cp); $b = (string)ob_get_clean(); imagedestroy($cp); if ($b !== '' && strlen($b) < 400 * 1024) { $o['src'] = 'data:image/png;base64,' . base64_encode($b); $w = $cw; $h = $ch; } }
        if ($lt > $see * .12) $o['cls'] = 'lt';
    }
    imagedestroy($im); if ($w > $h * 1.4) $o['cls'] = trim($o['cls'] . ' wd');
    return $o;
}
// خدمات الشركة صاحبة الرابط، تُقترح على المورد أثناء الكتابة
function vpb_svcs(int $wid): array
{
    $o = []; $r = ai_as_workspace($wid, function () use ($wid) { return kb_get($wid)['services']['rows'] ?? []; });
    foreach ((array)$r as $x) { $n = trim((string)($x['name'] ?? '')); if ($n !== '' && mb_strlen($n) <= 80 && count($o) < 300) $o[mb_strtolower($n)] = [$n, trim((string)($x['scope'] ?? ''))]; }
    return array_values($o);
}
function vpb_shell(array $o): void
{
    $h = function (string $f) { return e(base_url() . '/assets/' . $f . '?v=' . asset_v('assets/' . $f)); }; $ol = lang() === 'ar' ? 'en' : 'ar'; $ung = brand_is_ungiz(); $lg = null;
    try { $lg = ai_as_workspace($o['wid'], function () use ($o) { return vendors_rfq_logo($o['wid']); }); } catch (Throwable $e) { error_log('vendor page logo: ' . $e->getMessage()); } if ($lg && strlen($lg['data']) > 200 * 1024) $lg = null;
    header("Content-Security-Policy: default-src 'none'; font-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'"); ?><!doctype html>
<html lang="<?= lang() ?>" dir="<?= is_rtl() ? 'rtl' : 'ltr' ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="theme-color" content="#081510"><title><?= e($o['title']) ?></title><?php if ($ung): ?><link rel="icon" href="<?= $h('ungiz-icon.png') ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= $h('quote-view.css') ?>"><link rel="stylesheet" href="<?= $h('vendor-quote.css') ?>"></head>
<body class="vp"><?php if ($o['pv'] !== ''): ?><p class="pv"><?= e($o['pv']) ?></p><?php endif; ?><div class="vp-w"><aside class="vp-a"><div class="vp-t"><?php if ($ung): ?><img src="<?= $h('ungiz-logo-dark.svg') ?>" alt="ungiz.com" width="95" height="38"><?php else: ?><b><?= e((string)setting('site_name', '') ?: 'ungiz.com') ?></b><?php endif; ?><a href="<?= e(url($o['page'], ['t' => $o['tok'], 'lang' => $ol])) ?>" lang="<?= $ol ?>"><?= $ol === 'ar' ? 'العربية' : 'English' ?></a></div>
<div class="vp-c"><?php if ($lg): $lv = vpb_logo($lg); ?><img src="<?= e($lv['src']) ?>" class="<?= $lv['cls'] ?>" alt=""><?php else: ?><span aria-hidden="true"><?= e(mb_strtoupper(mb_substr($o['co'], 0, 1))) ?></span><?php endif; ?><div><b dir="auto"><?= e($o['co']) ?></b><small><?= e($o['kind']) ?></small></div></div>
<h1 dir="auto"><?= e($o['title']) ?></h1><p class="lead"><?= $o['lead'] ?></p><?php if ($o['steps']): ?><ol><?php foreach ($o['steps'] as $i => $x): ?><li><i><?= $i + 1 ?></i><span><?= e($x) ?></span></li><?php endforeach; ?></ol><?php endif; ?><p class="vp-s"><?= ui_icon('lock', 'w-4 h-4') ?><span><?= e($o['safe']) ?></span></p></aside><main class="vp-m vq"><?php
}
function vpb_sec(string $ic, string $t, string $s = ''): string { return '<div class="vp-h"><i>' . ui_icon($ic, 'w-5 h-5') . '</i><div><h2>' . e($t) . '</h2>' . ($s !== '' ? '<p>' . e($s) . '</p>' : '') . '</div></div>'; }
function vpb_done(string $t, string $s): string { return '<div class="ok" role="status"><i>' . ui_icon('check', 'w-5 h-5') . '</i><div><b>' . e($t) . '</b><p>' . e($s) . '</p></div></div>'; }
