<?php
/** ملف جهة أو شركة من البيانات المرصودة على المنصة: منافساتها، وترسياتها، ومن يفوز لديها. قراءة من قاعدة البيانات فقط */

function mp_url(string $k, string $name): string { return url('market_party', ['k' => $k, 'n' => $name]); }

function mp_data(string $k, string $name): array
{
    $co = $k === 'company'; $keys = taws_keys(taws_blank($name)); $D = ['k' => $k, 'name' => $name, 'aw' => [], 'open' => [], 'seen' => 0, 'act' => [], 'win' => [], 'wn' => 0, 'days' => null, 'bids' => [], 'part' => 0, 'won' => 0, 'co' => []];
    if (!$keys) return $D;
    // الاسم نفسه يُكتب بصيغ مختلفة. الجهات تُطابق تمامًا حتى لا تختلط وزارة بإدارة تابعة لها
    $same = $co ? fn(string $v) => taws_same($keys, taws_keys(taws_blank($v))) : fn(string $v) => (bool)array_intersect($keys, taws_keys(taws_blank($v)));
    tnd_awards_ensure(); $f = $co ? 'winner' : 'client'; $names = [];
    foreach (db()->query("SELECT DISTINCT $f v FROM gcc_awards WHERE hidden = 0 AND $f <> ''")->fetchAll(PDO::FETCH_COLUMN) as $v) if ($same((string)$v)) $names[] = (string)$v;
    if ($names) {
        $st = db()->prepare("SELECT id, src, country, title, client, winner, sector, value_text, awarded_at, published_at FROM gcc_awards WHERE hidden = 0 AND $f IN (" . implode(',', array_fill(0, count($names), '?')) . ') ORDER BY COALESCE(awarded_at, published_at) DESC, id DESC'); $st->execute($names);
        $seen = []; foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $d = taws_deal_key($r); if (isset($seen[$d])) continue; $seen[$d] = 1; $D['aw'][] = $r; if ($r['country']) $D['co'][strtoupper($r['country'])] = 1; } // أخبار الصفقة الواحدة مرة واحدة
    }
    $o = []; $lab = []; foreach ($D['aw'] as $r) { $v = taws_blank($r[$co ? 'client' : 'winner']); if ($v === '') continue; $x = taws_keys($v)[0] ?? $v; $o[$x] = ($o[$x] ?? 0) + 1; $lab[$x] = $lab[$x] ?? $v; }
    if ($co) {
        tb_db(); $ck = tb_ckey($name); $all = tb_company($ck, 200); $D['part'] = count($all); $D['won'] = count(array_filter($all, fn($r) => (int)$r['win'] === 1)); $D['bids'] = $all;
    } else {
        $ag = []; foreach (db()->query("SELECT DISTINCT agency FROM tenders WHERE agency <> ''")->fetchAll(PDO::FETCH_COLUMN) as $v) if ($same((string)$v)) $ag[] = (string)$v;
        if ($ag) {
            $in = implode(',', array_fill(0, count($ag), '?'));
            $st = db()->prepare('SELECT t.id, t.name, t.activity, t.deadline, t.published_at, t.country FROM tenders t WHERE ' . TND_ONE . " AND t.agency IN ($in)"); $st->execute($ag); $dd = []; $mrg = tnd_merge()['to'] ?? [];
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (isset($mrg[(int)$r['id']]) && (int)$mrg[(int)$r['id']] !== (int)$r['id']) continue; $D['seen']++; if ($r['country']) $D['co'][strtoupper($r['country'])] = 1;
                if (($x = trim((string)$r['activity'])) !== '') $D['act'][$x] = ($D['act'][$x] ?? 0) + 1;
                if ($r['deadline'] && strtotime($r['deadline']) > time()) $D['open'][] = $r;
                if ($r['deadline'] && $r['published_at'] && ($n = (strtotime($r['deadline']) - strtotime($r['published_at'])) / 86400) > 0 && $n < 400) $dd[] = $n;
            }
            usort($D['open'], fn($a, $b) => strcmp((string)$a['deadline'], (string)$b['deadline'])); arsort($D['act']); $D['act'] = array_slice($D['act'], 0, 6, true);
            if (count($dd) >= 5) { sort($dd); $D['days'] = (int)round($dd[intdiv(count($dd), 2)]); }
        }
    }
    $D['wn'] = count($o); arsort($o); foreach (array_slice($o, 0, 8, true) as $x => $n) $D['win'][] = [$lab[$x], $n];
    $D['co'] = array_keys($D['co']); return $D;
}

/** ملف تقويم لموعد التقديم، ومعه الموعد الداخلي إن حُدّد. الأوقات بالتوقيت العالمي فيعرضها التقويم بتوقيت الجهاز */
function tnd_ics(array $t, string $due = ''): string
{
    $x = fn(string $s) => str_replace(["\\", ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\\;', '\\,', '\\n', '\\n', ''], $s); $now = gmdate('Ymd\THis\Z'); $id = (int)$t['id']; $h = (string)parse_url(base_url(), PHP_URL_HOST) ?: 'local';
    $u = base_url() . '/' . url('tender', ['id' => $id]); $desc = trim((string)$t['agency'] . ($t['ref'] ? "\n" . t('الرقم المرجعي') . ': ' . $t['ref'] : '') . "\n" . $u);
    $L = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Tenders//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH'];
    $ev = function (array $w, string $sum, string $uid, string $al) use (&$L, $x, $now, $desc, $u, $h) { array_push($L, 'BEGIN:VEVENT', 'UID:' . $uid . '@' . $h, 'DTSTAMP:' . $now, ...$w, ...['SUMMARY:' . $x($sum), 'DESCRIPTION:' . $x($desc), 'URL:' . $u, 'BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:' . $x($sum), 'TRIGGER:' . $al, 'END:VALARM', 'END:VEVENT']); };
    if ($t['deadline'] && ($d = strtotime((string)$t['deadline']))) $ev(['DTSTART:' . gmdate('Ymd\THis\Z', $d)], t('آخر موعد للتقديم: %s', (string)$t['name']), 'tender-' . $id, '-P1D');
    if ($due !== '') $ev(['DTSTART;VALUE=DATE:' . date('Ymd', (int)strtotime($due)), 'DTEND;VALUE=DATE:' . date('Ymd', (int)strtotime($due . ' +1 day'))], t('الموعد الداخلي: %s', (string)$t['name']), 'tender-due-' . $id, '-P1D');
    $L[] = 'END:VCALENDAR'; $o = '';
    foreach ($L as $l) { $b = ''; foreach (mb_str_split($l) as $c) { if (strlen($b . $c) > 73) { $o .= $b . "\r\n"; $b = ' '; } $b .= $c; } $o .= $b . "\r\n"; } // حد السطر 75 بايتًا
    return $o;
}

/** عمليات البحث المحفوظة لهذا المستخدم في هذه الشركة */
function tnd_ss_key(): string { return 'tnd_ss_' . (int)ws('id') . '_' . (int)(current_user()['id'] ?? 0); }
function tnd_ss_clean($s): array
{
    $s = is_array($s) ? $s : []; $o = ['s' => preg_match('/^[a-z]{0,8}$/', (string)(is_scalar($s['s'] ?? '') ? ($s['s'] ?? '') : '')) ? (string)($s['s'] ?? '') : '', 'q' => mb_substr(trim(is_scalar($s['q'] ?? '') ? (string)($s['q'] ?? '') : ''), 0, 120), 'f' => []];
    foreach (['src', 'co', 'rg', 'act', 'typ', 'agc', 'own', 'dl', 'df', 'dt', 'bk'] as $k) if (is_string($s['f'][$k] ?? null) && $s['f'][$k] !== '') $o['f'][$k] = mb_substr($s['f'][$k], 0, 255);
    return $o;
}

/** سطر عربي كما يُرسم: الكلمات من اليمين، والأرقام واللاتيني المتتابع على ترتيبه، والمسافة بينها محفوظة */
function tnd_og_rtl(string $s): string
{
    $g = []; $last = null; foreach (preg_split('/\s+/u', trim($s)) as $w) { $a = (bool)preg_match('/\p{Arabic}/u', $w); if (!$a && $last === false) $g[count($g) - 1] .= ' ' . $w; else $g[] = $a ? cpl_ar_shape($w) : $w; $last = $a; }
    return implode(' ', array_reverse($g));
}
/** صورة مشاركة المنافسة 1200×630: الاسم والدولة والموعد. تُرسم عند الطلب وتُحفظ في المتصفح والوسيط */
function tnd_og_image(array $t): void
{
    $W = 1200; $H = 630; $im = imagecreatetruecolor($W, $H); $f = cpl_font_file([]); $c = fn(int $r, int $g, int $b) => imagecolorallocate($im, $r, $g, $b);
    $bg = $c(11, 31, 22); $wh = $c(255, 255, 255); $gr = $c(37, 235, 136); $mu = $c(176, 200, 187); imagefilledrectangle($im, 0, 0, $W, $H, $bg); imagefilledrectangle($im, 0, $H - 12, $W, $H, $gr);
    $en = lang() === 'en'; $nm = trim((string)$t['name']); if ($en) $nm = tnl_get([$nm])[$nm] ?? $nm; $site = trim((string)setting('site_name', '')) ?: (string)parse_url(base_url(), PHP_URL_HOST);
    $put = function (string $s, int $size, int $y, int $col, bool $end = false) use ($im, $f, $W, $en) { // كل سطر يبدأ من جهة لغة الصفحة
        $ar = (bool)preg_match('/\p{Arabic}/u', $s); $x = $ar ? tnd_og_rtl($s) : $s; $b = imagettfbbox($size, 0, $f, $x); $w = abs($b[2] - $b[0]); imagettftext($im, $size, 0, $en !== $end ? 72 : $W - 72 - $w, $y, $col, $f, $x); };
    $put($site, 26, 96, $gr); $put(tnd_country_name(strtoupper((string)$t['country']) ?: 'SA', false), 26, 96, $mu, true);
    $rtl = (bool)preg_match('/\p{Arabic}/u', $nm); $size = 46; $l = cpl_wrap_lines($nm, $f, $size, $W - 144, $rtl); if (count($l) > 4) { $size = 36; $l = cpl_wrap_lines($nm, $f, $size, $W - 144, $rtl); }
    $max = $size === 46 ? 4 : 5; if (count($l) > $max) { $l = array_slice($l, 0, $max); $l[$max - 1] .= '…'; } $step = (int)round($size * 1.75); $y = 200; foreach ($l as $s) { $put($s, $size, $y, $wh); $y += $step; }
    $dl = $t['deadline'] ? strtotime((string)$t['deadline']) : 0; if ($dl) $put($dl <= time() ? t('انتهى موعد التقديم') : t('آخر موعد: %s', (new DateTime('@' . $dl))->setTimezone(new DateTimeZone('Asia/Riyadh'))->format('d/m/Y')), 32, 566, $gr);
    header('Content-Type: image/png'); header('Cache-Control: public, max-age=86400'); imagepng($im, null, 7); imagedestroy($im);
}
