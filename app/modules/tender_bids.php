<?php
/**
 * المتقدمون إلى المنافسات ومبالغ عروضهم، كما تنشرها الجهات الرسمية:
 * - اعتماد: بعد إعلان الترسية (المتقدمون، نتيجة الفحص الفني، ومن رست عليه وبكم).
 * - مجلس المناقصات البحريني: بعد جلسة فتح العروض (المتقدمون والمبالغ، دون إعلان فائز).
 * البيانات عامة ومشتركة بين الشركات. لا نستنتج فائزًا أبدًا: الفائز هو من يسمّيه المصدر فقط.
 */
const TB_NONE = 0; const TB_OPEN = 1; const TB_AWARD = 2; const TB_EMPTY = 3; // لم يُعلن · فُتحت العروض · رست · لا عروض

function tb_db(): void
{
    static $ok = false; if ($ok) return; $ok = true;
    if (setting('tender_bids_db', '') === '3') return;
    db()->exec("CREATE TABLE IF NOT EXISTS tender_bids (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, src VARCHAR(20) NOT NULL, tkey VARCHAR(80) NOT NULL, tender_id INT UNSIGNED NULL, grp VARCHAR(160) NULL, company VARCHAR(255) NOT NULL, ckey VARCHAR(140) NOT NULL,
        amount DECIMAL(18,3) NULL, cur CHAR(3) NOT NULL DEFAULT 'SAR', tech VARCHAR(80) NULL, status VARCHAR(80) NULL, awarded DECIMAL(18,3) NULL, win TINYINT NOT NULL DEFAULT 0, opened_at DATE NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX t (tender_id), INDEX k (src, tkey), INDEX c (ckey)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    foreach (['ADD COLUMN bids_st TINYINT NULL', 'ADD COLUMN bids_at DATETIME NULL', 'ADD COLUMN bids_n SMALLINT UNSIGNED NULL', 'ADD INDEX bids (bids_st, deadline)', 'ADD COLUMN aw_at DATETIME NULL', 'ADD INDEX aw_at (aw_at)'] as $q) { try { db()->exec('ALTER TABLE tenders ' . $q); } catch (Throwable $e) {} }
    save_setting('tender_bids_db', '3');
}

/** مفتاح موحّد لاسم الشركة: بلا الصيغة القانونية، حتى تُحسب الشركة مرة واحدة مهما اختلفت كتابتها */
function tb_ckey(string $s): string
{
    $n = ' ' . tnd_norm($s) . ' ';
    $n = preg_replace('/ (?:شركه|مؤسسه|موسسه|مكتب|مجموعه|فرع|المحدوده|محدوده|ذات|مسؤوليه|المسؤوليه|مسووليه|المسووليه|شخص|واحد|مساهمه|مقفله|سعوديه|wll|w l l|bsc|b s c|spc|s p c|llc|l l c|ltd|limited|closed|co|company|est|establishment)(?= )/u', '', $n);
    $k = trim(preg_replace('/\s+/u', ' ', $n)); return mb_substr($k !== '' ? $k : trim(tnd_norm($s)), 0, 140);
}

function tb_num($s): ?float
{
    $s = strtr((string)$s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '٫' => '.', '٬' => '']);
    $s = str_replace(',', '', preg_replace('/[^\d.,]/', '', $s)); return $s !== '' && is_numeric($s) ? (float)$s : null;
}

/** نتيجة مجموعة واحدة من اعتماد: ['st' => حالة, 'bids' => عروض] أو null لو الصفحة غير مفهومة */
function tb_parse_etimad(string $html): ?array
{
    $t = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if (str_contains($t, 'لم يتم اعلان') || str_contains($t, 'لم يتم إعلان')) return ['st' => TB_NONE, 'bids' => []];
    if (str_contains($t, 'لا توجد عروض مقدمة') && !str_contains($t, '<td')) return ['st' => TB_EMPTY, 'bids' => []];
    $doc = new DOMDocument(); libxml_use_internal_errors(true); $doc->loadHTML('<?xml encoding="UTF-8"?>' . $t); libxml_clear_errors(); $xp = new DOMXPath($doc);
    $bids = []; $wins = []; $seen = false;
    foreach ($xp->query('//table') as $tb) {
        $h = []; foreach ($xp->query('.//th', $tb) as $th) $h[] = tdx_clean($th->textContent); if (!$h) continue;
        $ix = function (string $re) use ($h) { foreach ($h as $i => $x) if (preg_match($re, $x)) return $i; return null; };
        $cn = $ix('/اسم|إسم/u'); $ca = $ix('/العرض المالي/u'); $cw = $ix('/قيمة الترسية/u'); $ct = $ix('/الفنية/u'); if ($cn === null) continue; $seen = true;
        foreach ($xp->query('.//tr[td]', $tb) as $tr) {
            $c = []; foreach ($xp->query('./td', $tr) as $td) $c[] = tdx_clean($td->textContent); $name = $c[$cn] ?? ''; if (mb_strlen($name) < 3 || count($c) < 2) continue;
            $a = $ca !== null ? tb_num($c[$ca] ?? '') : null;
            if ($cw !== null) $wins[] = ['company' => $name, 'amount' => $a, 'awarded' => tb_num($c[$cw] ?? '')];
            else $bids[] = ['company' => $name, 'amount' => $a, 'tech' => $ct !== null ? mb_substr($c[$ct] ?? '', 0, 80) : '', 'awarded' => null, 'win' => 0];
        }
    }
    if (!$seen) return null;
    foreach ($wins as $w) { // نُلصق الترسية بعرض الشركة نفسه: الأقرب مبلغًا ثم أول عرض لها
        $k = tb_ckey($w['company']); $best = null;
        foreach ($bids as $i => $b) if (!$b['win'] && tb_ckey($b['company']) === $k && ($best === null || ($w['amount'] !== null && $b['amount'] !== null && abs($b['amount'] - $w['amount']) < .01))) { $best = $i; if ($w['amount'] !== null && $b['amount'] !== null && abs($b['amount'] - $w['amount']) < .01) break; }
        if ($best === null) $bids[] = ['company' => $w['company'], 'amount' => $w['amount'], 'tech' => '', 'awarded' => $w['awarded'], 'win' => 1];
        else { $bids[$best]['win'] = 1; $bids[$best]['awarded'] = $w['awarded']; }
    }
    return ['st' => $wins ? TB_AWARD : ($bids ? TB_OPEN : TB_EMPTY), 'bids' => $bids];
}

/** حفظ نتيجة منافسة (تستبدل القديمة) */
function tb_save(array $t, string $tkey, int $st, array $bids, string $cur, ?string $opened = null): void
{
    tb_db(); $pdo = db(); $id = (int)$t['id'];
    $pdo->beginTransaction();
    try {
        if ($bids) {
            $pdo->prepare('DELETE FROM tender_bids WHERE tender_id = ?')->execute([$id]);
            $in = $pdo->prepare('INSERT INTO tender_bids (src, tkey, tender_id, grp, company, ckey, amount, cur, tech, status, awarded, win, opened_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            foreach (array_slice($bids, 0, 400) as $b) $in->execute([$t['src'], mb_substr($tkey, 0, 80), $id, ($b['grp'] ?? '') !== '' ? mb_substr($b['grp'], 0, 160) : null, mb_substr($b['company'], 0, 255), tb_ckey($b['company']), $b['amount'], ($b['cur'] ?? '') ?: $cur, ($b['tech'] ?? '') ?: null, ($b['status'] ?? '') ?: null, $b['awarded'] ?? null, (int)($b['win'] ?? 0), $opened]);
        }
        $n = count(array_unique(array_map(fn($b) => tb_ckey($b['company']), $bids)));
        if ($bids || $st !== TB_NONE) $pdo->prepare('UPDATE tenders SET bids_st = ?, bids_at = UTC_TIMESTAMP(), bids_n = ? WHERE id = ?')->execute([$st, $n ?: null, $id]);
        else $pdo->prepare('UPDATE tenders SET bids_st = COALESCE(bids_st, 0), bids_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]); // لم تُعلن بعد: لا نمحو ما سبق حفظه
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
}

/** يسأل اعتماد عن نتيجة منافسة ويحفظها. يرجع الحالة، أو -1 عند تعذّر الوصول */
function tb_etimad(array $t): int
{
    $id = trim((string)$t['id_str']); if ($id === '') return -1; $b = tnd_etimad_base() . '/Tender/'; $e = rawurlencode($id);
    $g = tdx_multi(['g' => $b . 'GetAwardingTenderGroupsForVisitorViewComponent?tenderIdStr=' . $e], 15)['g']; if ($g === null) return -1;
    $gr = []; if (preg_match_all('#data-id="([^"]*)"[^>]*>(.*?)</(?:a|button|li|div)>#is', $g, $m, PREG_SET_ORDER)) foreach ($m as $x) $gr[$x[1]] = tdx_clean($x[2]);
    if (!$gr && preg_match_all('/data-id="([^"]*)"/', $g, $m)) foreach ($m[1] as $x) $gr[$x] = '';
    if (!$gr) { tb_save($t, (string)$t['ref'], TB_NONE, [], 'SAR'); return TB_NONE; }
    $gr = array_slice($gr, 0, 8, true); $u = []; foreach ($gr as $k => $n) $u['k' . $k] = $b . 'GetAwardingResultsForVisitorViewComponenet?tenderIdStr=' . $e . '&groupId=' . rawurlencode((string)$k);
    $st = null; $all = []; $empty = 0;
    foreach (tdx_multi($u, 15) as $k => $h) {
        if ($h === null) return -1; $p = tb_parse_etimad($h); if ($p === null) return -1;
        if ($p['st'] === TB_EMPTY) $empty++; $st = max($st ?? 0, $p['st'] === TB_EMPTY ? 0 : $p['st']); $n = $gr[substr($k, 1)] ?? '';
        foreach ($p['bids'] as $x) $all[] = $x + ['grp' => count($gr) > 1 && strcasecmp($n, 'Default') ? $n : ''];
    }
    if (!$all && $empty === count($u)) $st = TB_EMPTY;
    tb_save($t, (string)$t['ref'], (int)$st, $all, 'SAR');
    if ((int)$st === TB_AWARD && function_exists('taws_from_tender')) { try { taws_from_tender($t); } catch (Throwable $e) {} } // عُرف الفائز: تظهر فورًا في ترسيات العقود
    return (int)$st;
}

/** مهلة إعادة السؤال: ما لم يُعلن نعود إليه، وما أُعلن لا يتغير */
function tb_due(array $t, int $hours = 12): bool
{
    if ($t['src'] !== 'etimad' || !$t['deadline'] || strtotime((string)$t['deadline']) > time()) return false;
    if (in_array((int)($t['bids_st'] ?? 0), [TB_AWARD, TB_EMPTY], true)) return false;
    return empty($t['bids_at']) || strtotime($t['bids_at'] . ' UTC') < time() - $hours * 3600;
}

/** قائمة اعتماد الرسمية للمنافسات التي أُعلنت ترسيتها (المنشورة خلال 3 أشهر): نضع علامة على ما نعرفه منها، فنسأل عن فائزها أولًا */
function tb_awarded_walk(int $maxPages = 110, int $sec = 420): array
{
    tb_db(); $r = ['pages' => 0, 'aw' => 0, 'mark' => 0, 'end' => 0]; $t0 = time(); $at = gmdate('Y-m-d H:i:s');
    for ($pg = 1; $pg <= $maxPages && time() - $t0 < $sec; $pg++) {
        $d = tnd_etimad_req(['PageSize' => 24, 'PageNumber' => $pg, 'PublishDateId' => 5, 'TenderCategory' => 6]); $r['pages']++;
        $ref = []; foreach ($d as $x) if ((int)($x['tenderStatusId'] ?? 0) === 15 && trim((string)($x['referenceNumber'] ?? '')) !== '') $ref[] = (string)$x['referenceNumber']; $r['aw'] += count($ref); // 15 = تم إعلان الترسية
        if ($ref) { $u = db()->prepare("UPDATE tenders SET aw_at = ? WHERE src = 'etimad' AND COALESCE(bids_st, 0) <> 2 AND ref IN (" . implode(',', array_fill(0, count($ref), '?')) . ')'); $u->execute(array_merge([$at], $ref)); $r['mark'] += $u->rowCount(); }
        if (count($d) < 24) { $r['end'] = 1; break; } usleep(1500000); // الصفحات بالترتيب وبهدوء
    }
    if ($r['end']) save_setting('tb_aw_walk', $at);
    return $r;
}

/** جولة اعتماد بهدوء: الأحدث إغلاقًا أولًا، ثم إعادة سؤال ما لم يُعلن. تتوقف فورًا إذا بدأ الموقع يرفض */
function tb_etimad_tick(int $max = 40, int $sec = 75, ?callable $onAward = null, ?callable $match = null): array
{
    tb_db(); $r = ['scan' => 0, 'aw' => 0, 'fail' => 0]; $t0 = time(); $bad = 0;
    $base = "SELECT * FROM tenders WHERE src = 'etimad' AND id_str <> '' AND deadline < UTC_TIMESTAMP() - INTERVAL 3 DAY AND "; $rows = [];
    // المعلنة ترسيتها أولًا. وما دامت القائمة حديثة فلا حاجة إلى السؤال عمّا نُشر خلال مدتها ولم يظهر فيها
    $first = function (array $a) use ($match): array { if (!$match) return $a; $y = $n = []; foreach ($a as $t) { if ($match($t)) $y[] = $t; else $n[] = $t; } return array_merge($y, $n); }; // ما يخص مجال شركاتنا أولًا
    $full = function (array $a, int $k): array { $ids = array_map('intval', array_column(array_slice($a, 0, max(0, $k)), 'id')); return $ids ? db()->query('SELECT * FROM tenders WHERE id IN (' . implode(',', $ids) . ') ORDER BY FIELD(id, ' . implode(',', $ids) . ')')->fetchAll(PDO::FETCH_ASSOC) : []; };
    $aw = $full($first(db()->query(str_replace(['SELECT *', ' - INTERVAL 3 DAY'], ['SELECT id, name, activity', ''], $base) . 'aw_at IS NOT NULL AND COALESCE(bids_st, 0) <> 2 AND (bids_at IS NULL OR bids_at < aw_at) ORDER BY deadline DESC')->fetchAll(PDO::FETCH_ASSOC)), $max); $max -= count($aw);
    if (strtotime((string)setting('tb_aw_walk', '2000-01-01') . ' UTC') > time() - 3 * 86400) $base .= 'published_at < UTC_TIMESTAMP() - INTERVAL 88 DAY AND ';
    $a = $max < 1 ? [] : db()->query(str_replace('SELECT *', 'SELECT id, name, activity', $base) . 'bids_at IS NULL ORDER BY (deadline < UTC_TIMESTAMP() - INTERVAL 40 DAY) DESC, deadline DESC')->fetchAll(PDO::FETCH_ASSOC);
    $a = $full($first($a), (int)ceil($max * .7)); // ثلثا الباقي لما لم يُسأل عنه قط، والثلث لإعادة سؤال ما لم تُعلن نتيجته
    $b = $max - count($a) < 1 ? [] : db()->query($base . 'COALESCE(bids_st, 0) = 0 AND bids_at < UTC_TIMESTAMP() - INTERVAL 5 DAY AND deadline > UTC_TIMESTAMP() - INTERVAL 240 DAY ORDER BY bids_at LIMIT ' . ($max - count($a)))->fetchAll(PDO::FETCH_ASSOC);
    foreach (array_merge($aw, $a, $b) as $t) {
        if (time() - $t0 > $sec) break;
        try { $s = tb_etimad($t); } catch (Throwable $e) { $s = -1; }
        if ($s === -1 && time() - $t0 < $sec - 40) { sleep(35); try { $s = tb_etimad($t); } catch (Throwable $e) { $s = -1; } } // يطلب الموقع التمهّل (429): ننتظر المدة التي يحددها ثم نعيد مرة واحدة
        $r['scan']++; if ($s === -1) { $r['fail']++; db()->prepare('UPDATE tenders SET bids_at = UTC_TIMESTAMP() WHERE id = ?')->execute([(int)$t['id']]); // تعود لاحقًا ولا توقف الطابور
            if (++$bad >= 2) break; } else { $bad = 0; if ($s === TB_AWARD) { $r['aw']++; if ($onAward) { try { $onAward($t); } catch (Throwable $e) {} } } }
        usleep(4200000); // طلبان لكل منافسة، ومهلة كافية بينها لأن اعتماد يرد بـ 429 عند التسارع
    }
    return $r;
}

/* ---------- مجلس المناقصات البحريني: جلسات فتح العروض ---------- */

/** رقم المنافسة الرسمي من رابطها: 79/2026/CSD */
function tb_bh_key(string $url): string { return preg_match('#[?&]id=([^&]+)#', $url, $m) && preg_match('#^\s*(\d+/\d{4}/[A-Za-z]+)#', urldecode($m[1]), $z) ? strtoupper($z[1]) : ''; }

/** صفحات من قائمة المحاضر معًا: [رقم الصفحة => [المفتاح => ['url','at']]]، وnull لما تعذّر */
function tb_bh_list(array $pages): array
{
    $u = []; $q = []; $out = [];
    foreach ($pages as $p) { $u['p' . $p] = 'https://www.tenderboard.gov.bh/Templates/TenderBoardWebService.aspx/GetOpenedTenderF'; $q['p' . $p] = "{'tenderNumber':'','ministry':'','category':'0','tendertype':'0','openedDate_filter':'','endDate_filter':'','sortingType':'0','pageIndex':'" . (int)$p . "','sectionName':''}"; }
    foreach (tdx_multi($u, 30, $q) as $pk => $h) {
        $s = $h === null ? '' : html_entity_decode((string)(json_decode($h, true)['d'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'); if (!str_contains($s, '<RecordCount>')) { $out[(int)substr($pk, 1)] = null; continue; } $o = [];
        if (preg_match_all("#<div data-ref='\d+' class='rows'>(.*?)(?=<div data-ref=|</Content>|$)#is", $s, $m)) foreach ($m[1] as $r) {
            if (!preg_match("#href='(/OpenedTenderDetails/[^']+)'#", $r, $x)) continue; $url = html_entity_decode($x[1], ENT_QUOTES | ENT_HTML5); $k = tb_bh_key($url); if ($k === '') continue;
            $d = preg_match("#data-label='Date Opened'>\s*([^<]+)<#", $r, $x) ? strtotime(str_replace(',', ' ', $x[1])) : false;
            $o[$k] = ['url' => 'https://www.tenderboard.gov.bh' . $url, 'at' => $d ? date('Y-m-d', $d) : null];
        }
        $out[(int)substr($pk, 1)] = $o;
    }
    return $out;
}

function tb_parse_bahrain(string $h): ?array
{
    if (!str_contains($h, 'divBiddersTable') && !str_contains($h, 'openedtenders')) return null; $o = [];
    if (preg_match_all("#<div class='rows'>(.*?)(?=<div class='rows'>|$)#is", $h, $m)) foreach ($m[1] as $r) {
        $g = fn(string $l) => preg_match("#data-label='" . $l . "'>(.*?)</div>#is", $r, $x) ? tdx_clean($x[1]) : ''; $n = $g('Bidder Name'); if ($n === '') continue; $v = $g('Bidder Value');
        $o[] = ['company' => $n, 'amount' => tb_num($v), 'cur' => preg_match('/\b([A-Z]{3})\b/', $v, $c) ? $c[1] : 'BHD', 'tech' => '', 'status' => mb_substr($g('Status'), 0, 80), 'awarded' => null, 'win' => 0];
    }
    return $o;
}

/** جولة البحرين: أحدث الصفحات دائمًا، ثم التقدّم في الأرشيف حتى بداية بياناتنا */
function tb_bahrain_tick(int $back = 6, int $sec = 60): array
{
    tb_db(); $r = ['pages' => 0, 'hit' => 0, 'fail' => 0]; $t0 = time(); $map = [];
    foreach (db()->query("SELECT * FROM tenders WHERE src = 'bahrain' AND (bids_st IS NULL OR bids_st = 0) AND id IN (SELECT MIN(id) FROM tenders WHERE src = 'bahrain' GROUP BY url)")->fetchAll(PDO::FETCH_ASSOC) as $t) if (($k = tb_bh_key((string)$t['url'])) !== '') $map[$k] = $t;
    if (!$map) return $r; $cur = max(3, (int)setting('tb_bh_page', '3')); $pages = [1, 2]; $done = (string)setting('tb_bh_done', '') === '1';
    if (!$done) for ($i = 0; $i < $back; $i++) $pages[] = $cur + $i;
    foreach (array_chunk($pages, 4) as $ch) {
        if (time() - $t0 > $sec) break; $ls = tb_bh_list($ch); ksort($ls); $end = false;
        foreach ($ls as $p => $l) {
            if ($l === null) { $r['fail']++; if ($p >= 3) { $end = true; break; } continue; } // نعود إلى الصفحة نفسها في الجولة القادمة
            $r['pages']++; $u = []; foreach ($l as $k => $x) if (isset($map[$k])) $u[$k] = $x['url'];
            foreach (array_chunk($u, 3, true) as $c) foreach (tdx_multi($c, 20) as $k => $h) {
                $b = $h === null ? null : tb_parse_bahrain($h); if ($b === null) { $r['fail']++; continue; }
                $by = array_count_values(array_column($b, 'cur')); arsort($by); tb_save($map[$k], $k, $b ? TB_OPEN : TB_EMPTY, $b, (string)(array_key_first($by) ?? 'BHD'), $l[$k]['at']); if ($b) $r['hit']++; unset($map[$k]);
            }
            if ($p >= 3) { save_setting('tb_bh_page', (string)($p + 1)); $dt = array_filter(array_column($l, 'at')); if (!$l || ($dt && max($dt) < '2025-12-20')) { save_setting('tb_bh_done', '1'); $end = true; break; } }
        }
        if ($end) break; usleep(400000);
    }
    return $r;
}

/* ---------- العرض ---------- */

function tb_rows(int $tid): array
{
    tb_db(); $st = db()->prepare('SELECT * FROM tender_bids WHERE tender_id = ? ORDER BY win DESC, amount IS NULL, amount, id'); $st->execute([$tid]); return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** ملخص المتقدمين لنافذة المنافسة */
function tb_view(array $t, bool $live = true): array
{
    tb_db(); $closed = $t['deadline'] && strtotime((string)$t['deadline']) < time(); $src = (string)$t['src']; $can = in_array($src, ['etimad', 'bahrain'], true);
    $off = false; if ($live && !(defined('DEMO_MODE') && DEMO_MODE) && tb_due($t)) { try { $off = tb_etimad($t) === -1; } catch (Throwable $e) { $off = true; } $s = db()->prepare('SELECT * FROM tenders WHERE id = ?'); $s->execute([(int)$t['id']]); $t = $s->fetch(PDO::FETCH_ASSOC) ?: $t; }
    $rows = tb_rows((int)$t['id']); $st = (int)($t['bids_st'] ?? 0);
    if (!$rows) {
        if ($off) return ['st' => $st, 'note' => t('تعذّر جلب نتيجة هذه المنافسة من اعتماد الآن. أعد فتحها بعد قليل.')];
        $m = $st === TB_EMPTY ? t('أُغلقت المنافسة دون أن يتقدم إليها أحد.') : (!$can ? '' : (!$closed ? ($src === 'etimad' ? t('تُعلن أسماء المتقدمين ومبالغهم على اعتماد بعد الترسية، وسنعرضها هنا تلقائيًّا.') : t('تُعلن أسماء المتقدمين ومبالغهم بعد جلسة فتح العروض، وسنعرضها هنا تلقائيًّا.'))
            : ($src === 'etimad' ? t('لم تُعلن الجهة نتيجة الترسية بعد. نعيد الفحص تلقائيًّا ونعرض المتقدمين فور إعلانهم.') : t('لم تُنشر نتيجة فتح العروض لهذه المنافسة بعد.'))));
        return ['st' => $st, 'note' => $m];
    }
    $by = array_count_values(array_column($rows, 'cur')); arsort($by); $cur = (string)array_key_first($by); $co = []; // المقارنة بين العروض داخل العملة الغالبة فقط
    $f = fn($n, string $c = '') => $n === null ? '' : rtrim(rtrim(number_format((float)$n, 2), '0'), '.') . ' ' . tnd_cur($c ?: $cur);
    foreach ($rows as $r) {
        $k = $r['ckey']; if (!isset($co[$k])) $co[$k] = ['k' => $k, 'n' => $r['company'], 'win' => 0, 'o' => []]; $co[$k]['win'] |= (int)$r['win'];
        $co[$k]['o'][] = ['a' => $f($r['amount'], $r['cur']), 'v' => $r['amount'] === null || $r['cur'] !== $cur ? null : (float)$r['amount'], 'aw' => $r['win'] ? $f($r['awarded'] ?? $r['amount'], $r['cur']) : '', 'g' => (string)$r['grp'], 't' => tb_tech((string)$r['tech']), 's' => tb_status((string)$r['status']), 'bad' => tb_bad((string)$r['tech'] . ' ' . $r['status'])];
    }
    $hist = tb_history(array_keys($co), (int)$t['id']); foreach ($co as $k => &$c) { $c['h'] = $hist[$k] ?? null; } unset($c);
    $am = array_values(array_filter(array_map(fn($r) => $r['amount'] === null || $r['cur'] !== $cur ? null : (float)$r['amount'], $rows), fn($v) => $v !== null && $v > 0)); $aw = array_values(array_filter(array_map(fn($r) => $r['win'] ? (float)($r['awarded'] ?? $r['amount']) : 0, $rows)));
    $tech = count(array_unique(array_column(array_filter($rows, fn($r) => $r['tech'] && !tb_bad((string)$r['tech'])), 'ckey'))); $k = [];
    $k[] = [t('شركات متقدمة'), (string)count($co)]; if (count($rows) > count($co)) $k[] = [t('عروض مقدّمة'), (string)count($rows)]; if ($tech) $k[] = [t('مطابقة فنيًّا'), (string)$tech];
    $wn = count(array_filter($co, fn($c) => $c['win'])); if ($wn) { $k[] = [$wn > 1 ? t('شركات رست عليها') : t('رست على'), (string)$wn]; $k[] = [t('إجمالي الترسية'), $f(array_sum($aw))]; }
    if (count($am) > 1) { $k[] = [t('أقل عرض'), $f(min($am))]; $k[] = [t('أعلى عرض'), $f(max($am))]; $k[] = [t('متوسط العروض'), $f(array_sum($am) / count($am))]; }
    $tip = ''; if ($wn === 1 && count($am) > 1 && $aw) { $lo = min($am); $d = $lo > 0 ? ($aw[0] / $lo - 1) * 100 : 0; $tip = abs($d) < .5 ? t('رست على أقل عرض.') : ($d > 0 ? sprintf(t('رست بمبلغ أعلى من أقل عرض بنسبة %s%%.'), round($d)) : ''); }
    return ['st' => $st, 'kpi' => $k, 'co' => array_values($co), 'tip' => $tip, 'multi' => count($rows) > count($co), 'src' => $src === 'bahrain' ? t('المصدر: محضر فتح العروض في مجلس المناقصات البحريني. لا يعني أقل سعر الفوز بالمنافسة.') : t('المصدر: نتائج الترسية المعلنة على منصة اعتماد.')];
}

function tb_bad(string $s): bool { return (bool)preg_match('/غير مطابق|مرفوض|مستبعد|Suspend|Reject|Disqual/iu', $s); }
function tb_tech(string $s): string { return $s === '' ? '' : (str_contains($s, 'غير مطابق') ? t('غير مطابق فنيًّا') : (str_contains($s, 'مطابق') ? t('مطابق فنيًّا') : t($s))); }
function tb_status(string $s): string { $m = ['accepted' => t('مقبول'), 'suspended' => t('معلّق'), 'accepted with condition' => t('مقبول بشرط'), 'rejected' => t('مرفوض')]; return $s === '' ? '' : ($m[strtolower($s)] ?? $s); }

/** سجل الشركات في بقية المنافسات: [المفتاح => ['n' => مشاركات, 'w' => مرات الفوز]] */
function tb_history(array $keys, int $not = 0): array
{
    if (!$keys) return []; $keys = array_slice($keys, 0, 200); $st = db()->prepare('SELECT ckey, COUNT(DISTINCT tender_id) n, COUNT(DISTINCT IF(win = 1, tender_id, NULL)) w FROM tender_bids WHERE tender_id <> ? AND ckey IN (' . implode(',', array_fill(0, count($keys), '?')) . ') GROUP BY ckey');
    $st->execute(array_merge([$not], $keys)); $o = []; foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) $o[$r['ckey']] = ['n' => (int)$r['n'], 'w' => (int)$r['w']]; return $o;
}

/** مشاركات شركة واحدة: أحدث المنافسات التي ظهرت فيها */
function tb_company(string $key, int $limit = 12): array
{
    tb_db(); $st = db()->prepare('SELECT t.id, t.name, t.agency, t.deadline, t.src, MIN(b.amount) amount, MAX(b.awarded) awarded, MAX(b.win) win, MAX(b.cur) cur, MAX(b.company) company FROM tender_bids b JOIN tenders t ON t.id = b.tender_id WHERE b.ckey = ? GROUP BY t.id ORDER BY t.deadline DESC LIMIT ' . max(1, min(50, $limit)));
    $st->execute([$key]); return $st->fetchAll(PDO::FETCH_ASSOC);
}

/** بحث بالاسم في كل الشركات المتقدمة */
function tb_find(string $q, int $limit = 20): array
{
    tb_db(); $k = tb_ckey($q); if (mb_strlen($k) < 2) return [];
    $st = db()->prepare('SELECT ckey, MAX(company) company, COUNT(DISTINCT tender_id) n, COUNT(DISTINCT IF(win = 1, tender_id, NULL)) w FROM tender_bids WHERE ckey LIKE ? GROUP BY ckey ORDER BY n DESC LIMIT ' . max(1, min(50, $limit))); $st->execute(['%' . addcslashes($k, '%_\\') . '%']); return $st->fetchAll(PDO::FETCH_ASSOC);
}
