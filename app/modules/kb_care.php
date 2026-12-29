<?php
/* العناية بقاعدة المعرفة: أسئلة حُوّلت إلى الفريق، ومصادر رد التجربة، وتاريخ مراجعة كل قسم، والمعلومات المتعارضة.
   كل ما هنا مقارنة نصوص محلية: لا استدعاء للذكاء الاصطناعي ولا تعديل تلقائي للمحتوى. */

const KBR_DAYS = 90;   // بعدها يُعدّ القسم محتاجًا إلى مراجعة
const KBQ_MAX = 80;    // أقصى عدد أسئلة محفوظة للشركة

/** أرقام عربية وفارسية إلى أرقام لاتينية */
function kbx_digits(string $s): string
{
    return strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٫' => '.', '٬' => ',']);
}

/* ---------- أسئلة حوّلها الرد الذكي إلى الفريق ---------- */

/** مفتاح السؤال: الكلمات نفسها بأي ترتيب سؤال واحد */
function kbq_key(string $q): string
{
    $n = ai_norm_q(kbx_digits($q)); $w = ai_words($n); sort($w);
    return substr(md5($w ? implode(' ', $w) : $n), 0, 12);
}
/** لا يُحفظ رقم هاتف ولا بريد ولا رابط من رسالة العميل */
function kbq_mask(string $q): string
{
    $q = (string)preg_replace(['~https?://\S+~u', '/[^\s@]+@[^\s@]+\.[^\s@]+/u'], '…', kbx_digits($q));
    $q = (string)preg_replace('/\+?\d[\d\s\-().]{5,}\d/u', '…', $q);
    return mb_substr(trim((string)preg_replace('/\s+/u', ' ', $q)), 0, 240);
}
/** يُستدعى من الردود الفعلية فقط. التحويل بكلمة محددة أو بسبب الحد اليومي أو رد معطوب ليس نقصًا في المعلومات */
function kbq_log(int $wid, string $q, string $acc, array $d, string $channel): void
{
    try {
        if (($d['action'] ?? '') !== 'handoff' || ($d['src'] ?? '') !== 'ai' || !empty($d['broken']) || (string)($d['model'] ?? '') === '') return;
        $q = kbq_mask($q); if (mb_strlen(str_replace('…', '', $q)) < 4) return;
        $k = kbq_key($q); $why = mb_substr(trim((string)($d['reason'] ?? '')), 0, 120);
        setting_json_edit('kb_asks_' . $wid, function ($l) use ($k, $q, $acc, $why, $channel) {
            $x = $l[$k] ?? ['q' => $q, 'n' => 0, 'accs' => [], 'first' => time()];
            $x['n'] = (int)$x['n'] + 1; $x['t'] = time(); $x['why'] = $why; $x['ch'] = $channel;
            if ($acc !== '' && !in_array($acc, (array)$x['accs'], true)) $x['accs'] = array_slice(array_merge((array)$x['accs'], [$acc]), -10);
            // سؤال أُجيب عنه ثم تكرر تحويله يعود إلى القائمة، والذي استُبعد يبقى مستبعدًا
            if (($x['st'] ?? '') === 'done') $x['st'] = '';
            unset($l[$k]); $l = [$k => $x] + $l;
            return array_slice($l, 0, KBQ_MAX, true);
        });
    } catch (Throwable $e) { error_log('kbq: ' . $e->getMessage()); }
}
/** الأسئلة المفتوحة التي يحق للعضو رؤيتها، الأكثر تكرارًا أولًا */
function kbq_open(int $wid): array
{
    $l = json_decode((string)setting('kb_asks_' . $wid, ''), true); if (!is_array($l)) return [];
    $al = function_exists('acc_allowed') ? acc_allowed() : null; $sug = [];
    foreach ((array)json_decode((string)setting('ai_kb_suggest_' . $wid, ''), true) as $s) if (trim((string)($s['q'] ?? '')) !== '') $sug[kbq_key(kbq_mask((string)$s['q']))] = (string)($s['a'] ?? '');
    $o = [];
    foreach ($l as $k => $x) {
        if (($x['st'] ?? '') !== '') continue;
        if ($al !== null && !array_intersect(array_map('strval', (array)($x['accs'] ?? [])), $al)) continue;
        $o[] = ['k' => (string)$k, 'q' => (string)$x['q'], 'n' => (int)$x['n'], 't' => (int)$x['t'], 'why' => (string)($x['why'] ?? ''), 'ch' => (string)($x['ch'] ?? 'message'), 'a' => $sug[$k] ?? ''];
    }
    usort($o, function ($a, $b) { return ($b['n'] <=> $a['n']) ?: ($b['t'] <=> $a['t']); });
    return $o;
}
/** $st: done أُجيب، skip استُبعد. يعيد false إن لم يعد السؤال موجودًا أو لا يحق للعضو */
function kbq_set(int $wid, string $k, string $st): bool
{
    if (!in_array($k, array_column(kbq_open($wid), 'k'), true)) return false;
    setting_json_edit('kb_asks_' . $wid, function ($l) use ($k, $st) { if (isset($l[$k])) $l[$k]['st'] = $st; return $l; });
    // اقتراح الفريق للسؤال نفسه لم يعد لازمًا
    if ($st === 'done') setting_json_edit('ai_kb_suggest_' . $wid, function ($s) use ($k) { return array_filter($s, function ($x) use ($k) { return kbq_key(kbq_mask((string)($x['q'] ?? ''))) !== $k; }); });
    return true;
}

/* ---------- مصادر رد التجربة ---------- */

/** يسجّل ما دخل فعلًا في نص قاعدة المعرفة المرسل، بعد حد الطول. يعمل في التجربة فقط */
function kbs_trace(array $parts, array $chunks, int $max): void
{
    $map = ['COMPANY' => 'company', 'CONTACT' => 'contact', 'WORKING HOURS' => 'hours', 'SERVICES' => 'services', 'FAQ' => 'faq', 'TONE' => 'tone', 'CURRENT FOCUS' => 'focus', 'NEVER SAY' => 'never_say', 'ANTI-HYPE' => 'anti_hype', 'POSITIONING' => 'pod', 'VISUAL' => 'visual_style'];
    $o = []; $pos = 0;
    foreach ($parts as $p) {
        $room = $max - $pos; $pos += mb_strlen($p) + 2; if ($room <= 0) break; $p = mb_substr($p, 0, $room);
        [$h, $b] = array_pad(explode("\n", $p, 2), 2, ''); if (trim($b) === '') continue;
        foreach ($map as $m => $k) if (strpos($h, '## ' . $m) === 0) { $o[] = ['k' => $k, 'file' => '', 'text' => $b]; break; }
    }
    $pos += 25; // عنوان المستندات
    foreach ($chunks as $c) {
        $room = $max - $pos; $pos += mb_strlen($c) + 5; if ($room <= 0) break; $c = mb_substr($c, 0, $room);
        [$h, $b] = array_pad(explode("]\n", $c, 2), 2, ''); if (trim($b) !== '') $o[] = ['k' => 'files', 'file' => ltrim($h, '['), 'text' => $b];
    }
    $GLOBALS['__kb_trace'] = $o;
}
/** المصادر للعرض: السطر الأقرب إلى السؤال والرد من كل مصدر، والأقرب أولًا */
function kbs_view(array $trace, string $msg, string $reply, array $schema): array
{
    $qr = array_unique(array_merge(kb_terms($reply), kb_terms($msg))); $rt = kb_terms($reply); $src = []; $rules = [];
    foreach ($trace as $x) {
        $lab = $x['k'] === 'files' ? $x['file'] : (string)($schema[$x['k']]['label'] ?? $x['k']);
        if (in_array($x['k'], ['tone', 'never_say', 'anti_hype'], true)) { $rules[] = $lab; continue; }
        $best = ''; $bs = -1; $lines = $x['k'] === 'faq' ? preg_split('/\n(?=Q: )/u', $x['text']) : explode("\n", $x['text']);
        foreach ($lines as $ln) { $ln = trim($ln); if ($ln === '') continue; $w = kb_terms($ln); $s = count(array_intersect($w, $qr)) + count(array_intersect($w, $rt)); if ($s > $bs) { $bs = $s; $best = $ln; } }
        $hit = $bs >= 0 ? count(array_intersect(kb_terms($best), $rt)) : 0;
        $src[] = ['k' => $x['k'], 'label' => $lab, 'text' => mb_substr(preg_replace(['/^- /u', '/^Q: /u', '/\nA: /u'], ['', '', ' — '], $best), 0, 220), 'near' => $hit >= 2, 's' => $hit * 100 + $bs];
    }
    usort($src, function ($a, $b) { return $b['s'] <=> $a['s']; });
    return ['src' => array_map(function ($s) { unset($s['s']); return $s; }, $src), 'rules' => $rules];
}

/* ---------- آخر مراجعة لكل قسم ---------- */

/** [القسم => ['t' => آخر تعديل أو تأكيد، 'by' => من أكّد، 'due' => تجاوز المدة]] للأقسام التي فيها بيانات */
function kbr_state(int $wid): array
{
    $m = json_decode((string)setting('kb_review_' . $wid, ''), true) ?: []; $sch = kb_schema(); $kb = kb_get($wid); $o = [];
    $st = db()->prepare('SELECT section, UNIX_TIMESTAMP(updated_at) t FROM kb_sections WHERE workspace_id = ?'); $st->execute([$wid]);
    foreach ($st->fetchAll() as $r) {
        $k = (string)$r['section']; if (!isset($sch[$k]) || !kb_filled((array)($kb[$k] ?? []), $sch[$k]['type'])) continue;
        $ok = (int)($m['s'][$k]['t'] ?? 0); $up = (int)$r['t']; $t = max($ok, $up);
        $o[$k] = ['t' => $t, 'ok' => $ok >= $up && $ok > 0, 'by' => $ok >= $up ? (int)($m['s'][$k]['u'] ?? 0) : 0, 'due' => $t < time() - KBR_DAYS * 86400];
    }
    return $o;
}
function kbr_mark(int $wid, string $sec, int $uid): void
{
    setting_json_edit('kb_review_' . $wid, function ($m) use ($sec, $uid) { $m['s'][$sec] = ['t' => time(), 'u' => $uid]; return $m; });
}
function kbr_bell_on(int $wid): bool { $m = json_decode((string)setting('kb_review_' . $wid, ''), true) ?: []; return empty($m['off']); }
/** إشعار داخل المنصة فقط لمن يملك التعديل، مرة كل 90 يومًا على الأكثر */
function kbr_tick(int $wid): int
{
    if (defined('DEMO_MODE') && DEMO_MODE) return 0;
    $m = json_decode((string)setting('kb_review_' . $wid, ''), true) ?: [];
    if (!empty($m['off']) || (int)($m['sent'] ?? 0) > time() - KBR_DAYS * 86400) return 0;
    $n = count(array_filter(kbr_state($wid), function ($x) { return $x['due']; })); if (!$n) return 0;
    $go = false;
    setting_json_edit('kb_review_' . $wid, function ($x) use (&$go) { if ((int)($x['sent'] ?? 0) <= time() - KBR_DAYS * 86400) { $x['sent'] = time(); $go = true; } return $x; });
    if (!$go) return 0;
    $us = ws_can_users('settings.manage'); foreach ($us as $u) crm_notify((int)$u, null, 'kb', ['أقسام في قاعدة المعرفة لم تُراجع منذ 90 يومًا: %s', (string)$n]);
    return count($us);
}

/* ---------- معلومات قد تكون متعارضة ---------- */

const KBX_CUR = 'ريال|ر\.?\s?س|درهم|دينار|جنيه|دولار|يورو|ليره|SAR|AED|EGP|KWD|QAR|BHD|OMR|JOD|USD|EUR|\$|€|﷼';
/** الأسعار المذكورة بعملة في النص */
function kbx_prices(string $s): array
{
    $s = kbx_digits($s); $o = []; $num = '\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d+(?:\.\d+)?';
    preg_match_all('/(?:(' . $num . ')\s*(?:' . KBX_CUR . ')|(?:' . KBX_CUR . ')\s*(' . $num . '))/iu', $s, $m, PREG_SET_ORDER);
    foreach ($m as $x) { $v = (float)str_replace(',', '', ($x[1] ?? '') !== '' ? $x[1] : ($x[2] ?? '')); if ($v > 0) $o[(string)$v] = $v; }
    return array_values($o);
}
/** سعر الخدمة المسجّل: بعملة أو رقم وحده */
function kbx_price_field(string $s): array
{
    $p = kbx_prices($s); if ($p) return $p;
    return preg_match('/^\s*(\d{1,3}(?:,\d{3})+(?:\.\d+)?|\d+(?:\.\d+)?)\s*$/', kbx_digits($s), $m) && (float)str_replace(',', '', $m[1]) > 0 ? [(float)str_replace(',', '', $m[1])] : [];
}
/** @return array ['items' => [...], 'files' => عدد الملفات المفحوصة، 'cut' => ملفات لم تُفحص كاملة] */
function kbx_scan(int $wid): array
{
    $kb = kb_get($wid); $sch = kb_schema(); $hide = array_flip((array)json_decode((string)setting('kb_cx_' . $wid, ''), true)); $items = [];
    $add = function (string $type, string $title, array $a, array $b, string $sig) use (&$items, $hide) {
        $h = substr(md5($type . '|' . $sig), 0, 14); if (isset($hide[$h]) || isset($items[$h]) || count($items) >= 60) return;
        foreach ([&$a, &$b] as &$s) $s['text'] = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $s['text'])), 0, 220); unset($s);
        $items[$h] = ['h' => $h, 'type' => $type, 'title' => mb_substr($title, 0, 120), 'a' => $a, 'b' => $b];
    };
    $sec = function (string $k, string $text) use ($sch) { return ['k' => $k, 'label' => (string)$sch[$k]['label'], 'text' => $text]; };
    // الخدمات: سعران للاسم نفسه
    $svc = [];
    foreach ((array)($kb['services']['rows'] ?? []) as $r) {
        $name = trim((string)($r['name'] ?? '')); $n = ai_norm_q($name); $line = $name . ' — ' . trim((string)($r['price'] ?? '')); $p = kbx_price_field((string)($r['price'] ?? ''));
        if (mb_strlen($n) < 4 || !$p) continue;
        if (isset($svc[$n])) { if (!array_intersect(array_map('strval', $p), array_map('strval', $svc[$n]['p']))) $add('price', $name, $sec('services', $svc[$n]['line']), $sec('services', $line), $n . implode(',', $p) . implode(',', $svc[$n]['p'])); continue; }
        $svc[$n] = ['name' => $name, 'p' => $p, 'line' => $line];
    }
    // الأسئلة: السؤال نفسه بإجابتين
    $fq = [];
    foreach ((array)($kb['faq']['rows'] ?? []) as $r) {
        $q = trim((string)($r['q'] ?? '')); $a = trim((string)($r['a'] ?? '')); if ($q === '' || $a === '') continue; $k = kbq_key($q);
        if (isset($fq[$k]) && ai_norm_q($fq[$k]) !== ai_norm_q($a)) $add('faq', $q, $sec('faq', $fq[$k]), $sec('faq', $a), $k . $fq[$k] . $a); else $fq[$k] = $a;
    }
    $names = array_keys($svc); usort($names, function ($a, $b) { return mb_strlen($b) <=> mb_strlen($a); }); $names = array_slice($names, 0, 400);
    $offP = []; foreach (['phone', 'whatsapp'] as $f) { $d = (string)preg_replace('/\D/', '', kbx_digits((string)($kb['contact'][$f] ?? ''))); if (strlen($d) >= 7) $offP[substr($d, -8)] = trim((string)$kb['contact'][$f]); }
    $labels = []; // الوصف نفسه بسعرين في ملفين
    $check = function (array $src, string $text, bool $isFile) use (&$labels, $svc, $names, $offP, $add, $sec) {
        foreach (preg_split('/\R/u', $text) ?: [] as $ln) {
            $ln = trim($ln); if ($ln === '' || !preg_match('/\p{N}/u', $ln)) continue; $ln = mb_substr($ln, 0, 600); $at = $src + ['text' => $ln];
            if ($pr = kbx_prices($ln)) {
                $nl = ' ' . ai_norm_q($ln) . ' '; $hit = [];
                foreach ($names as $n) if (mb_strpos($nl, ' ' . $n . ' ') !== false || mb_strpos($nl, ' و' . $n . ' ') !== false) { // «وباقة»: الواو الملتصقة
                    foreach ($hit as $h) if (mb_strpos(' ' . $h . ' ', ' ' . $n . ' ') !== false) continue 2; $hit[] = $n; }
                // سطر فيه أكثر من خدمة لا يُعرف أي سعر لأيها، فيُترك
                if (count($hit) === 1) { $s = $svc[$hit[0]]; if (!array_intersect(array_map('strval', $pr), array_map('strval', $s['p']))) $add('price', $s['name'], $sec('services', $s['line']), $at, $hit[0] . implode(',', $s['p']) . $src['label'] . implode(',', $pr)); }
                elseif (!$hit && $isFile && count($pr) === 1 && count($labels) < 5000 && preg_match('/^(.{4,80}?)[\s:|\-–—]+(?:' . KBX_CUR . ')?\s*[\d,.]+\s*(?:' . KBX_CUR . ')?\s*[|.]?$/iu', kbx_digits($ln), $m)) {
                    $l = ai_norm_q($m[1]); if (mb_strlen($l) < 4 || !ai_words($l) || preg_match('/^(total|subtotal|vat|price|المجموع|الاجمالي|الضريبه|السعر|المبلغ)\b/u', $l)) continue;
                    if (!isset($labels[$l])) $labels[$l] = [$pr[0], $at]; elseif ($labels[$l][0] !== $pr[0] && $labels[$l][1]['label'] !== $src['label']) $add('price', trim($m[1]), $labels[$l][1], $at, $l . $labels[$l][0] . $pr[0]);
                }
            }
            if ($offP && $isFile && preg_match('/(هاتف|جوال|موبايل|تليفون|تلفون|واتس|اتصل|phone|mobile|tel\b|whats|call us)/iu', $ln) && preg_match_all('/\+?\d[\d\s\-()]{6,16}\d/', kbx_digits($ln), $mm)) {
                foreach ($mm[0] as $ph) { $d = (string)preg_replace('/\D/', '', $ph); if (strlen($d) < 8 || strlen($d) > 15) continue; if (!isset($offP[substr($d, -8)])) $add('phone', trim($ph), $sec('contact', implode(' · ', array_unique($offP))), $at, $src['label'] . $d . implode(',', array_keys($offP))); }
            }
        }
    };
    foreach ((array)($kb['faq']['rows'] ?? []) as $r) if (trim((string)($r['a'] ?? '')) !== '') $check(['k' => 'faq', 'label' => (string)$sch['faq']['label']], trim((string)($r['q'] ?? '')) . ' ' . trim((string)$r['a']), false);
    // الملفات واحدًا واحدًا: لا تُحمَّل كلها في الذاكرة
    $st = db()->prepare("SELECT id, name, chunked, CHAR_LENGTH(content) len FROM kb_files WHERE workspace_id = ? AND enabled = 1 AND COALESCE(method, '') <> 'auto_brief' ORDER BY id DESC LIMIT 300"); $st->execute([$wid]);
    $fs = $st->fetchAll(); $get = db()->prepare('SELECT LEFT(content, 400000) FROM kb_files WHERE id = ? AND workspace_id = ?'); $n = 0; $cut = 0; $t0 = microtime(true); $seen = [];
    foreach ($fs as $f) {
        if (microtime(true) - $t0 > 15) { $cut++; continue; }
        $get->execute([(int)$f['id'], $wid]); $tx = (string)$get->fetchColumn(); $n++; if ((int)$f['len'] > 400000 || (int)$f['chunked'] === 1) $cut++;
        $h = md5($tx); if (isset($seen[$h])) continue; $seen[$h] = 1; // نسخة مطابقة من ملف آخر
        $check(['k' => 'files', 'label' => (string)$f['name']], $tx, true);
    }
    return ['items' => array_values($items), 'files' => $n, 'cut' => $cut];
}
function kbx_hide(int $wid, string $h): void
{
    if (!preg_match('/^[a-f0-9]{14}$/', $h)) return;
    setting_json_edit('kb_cx_' . $wid, function ($l) use ($h) { $l = array_values(array_diff((array)$l, [$h])); $l[] = $h; return array_slice($l, -500); });
}
