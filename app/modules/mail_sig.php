<?php
/* توقيع البريد كما لُصق: الجدول والألوان والصور كما هي، ويُحذف ما ينفّذ أوامر فقط */
const SIG_IMG = 1048576; // مجموع صور التوقيع
const SIG_KILL = ['script', 'style', 'iframe', 'frame', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'template', 'noscript', 'head', 'title', 'meta', 'link', 'base', 'xml', 'audio', 'video'];
const SIG_TAGS = ['div', 'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'strike', 'ul', 'ol', 'li', 'a', 'blockquote', 'span', 'font', 'hr', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'colgroup', 'col', 'caption', 'img', 'center', 'small', 'big', 'sup', 'sub', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'pre', 'code', 'address'];
const SIG_ATTR = ['align', 'valign', 'width', 'height', 'border', 'cellpadding', 'cellspacing', 'bgcolor', 'color', 'face', 'size', 'dir', 'colspan', 'rowspan', 'span', 'nowrap', 'alt', 'title', 'lang', 'start', 'type', 'hspace', 'vspace'];

/** تنسيق الخانة كما كُتب، دون ما يحمّل ملفًا أو ينفّذ أمرًا أو يخرج عن مكانه */
function sig_css(string $v): string
{
    $o = []; foreach (preg_split('/;(?=(?:[^"\']|"[^"]*"|\'[^\']*\')*$)/', $v) ?: [] as $x) {
        if (!preg_match('/^\s*(-?[a-z][a-z0-9-]{0,60})\s*:\s*(.{1,300}?)\s*$/is', $x, $m)) continue; $p = strtolower($m[1]);
        if (in_array($p, ['position', 'behavior', '-moz-binding', 'z-index', 'content'], true) || preg_match('~url\s*\(|expression|javascript|image-set|@|\\\\|/\*|[<>{}]~i', $m[2])) continue;
        $o[] = $p . ':' . $m[2];
    }
    return implode(';', $o);
}
/** وسوم Office مثل o:p: القارئ يحسبها فقرات جديدة فتضيف أسطرًا فارغة. يبقى نصها */
function sig_ns(string $h): string { return (string)preg_replace('~</?[a-z][a-z0-9]*:[a-z][^<>]*>~i', '', $h); }
/** ينظّف ما داخل العنصر. $cid: وقت الإرسال، الصور مرفقة داخل الرسالة. وإلا فهي محفوظة مع التوقيع */
function sig_walk(DOMNode $n, bool $cid, int $deep = 0): void
{
    foreach (iterator_to_array($n->childNodes) as $c) {
        if ($c instanceof DOMText) continue; if (!$c instanceof DOMElement) { $n->removeChild($c); continue; }
        $t = strtolower($c->tagName); if (in_array($t, SIG_KILL, true) || $deep > 60) { $n->removeChild($c); continue; }
        sig_walk($c, $cid, $deep + 1); if (!in_array($t, SIG_TAGS, true)) { while ($c->firstChild) $n->insertBefore($c->firstChild, $c); $n->removeChild($c); continue; }
        $at = []; foreach ($c->attributes as $a) $at[strtolower($a->name)] = $a->value; foreach (array_keys($at) as $k) $c->removeAttribute($k);
        foreach (SIG_ATTR as $k) if (isset($at[$k])) $c->setAttribute($k, mb_substr($at[$k], 0, 300));
        $css = sig_css($at['style'] ?? '');
        if ($t === 'a' && preg_match('~^(https?://|mailto:|tel:)[^\s"\'<>]+$~i', trim($at['href'] ?? ''))) $c->setAttribute('href', trim($at['href']));
        if ($t === 'img') { $s = trim($at['src'] ?? ''); $ci = (string)($at['data-ci'] ?? '');
            $ok = preg_match('~^https://[^\s"\'<>]+$~i', $s) || ($cid ? preg_match('/^cid:ci-[a-z0-9]{6,20}$/', $s) : preg_match('/^ci-[a-z0-9]{6,20}$/', $ci) && preg_match('~^data:image/(png|jpeg|gif);base64,[A-Za-z0-9+/=\s]+$~', $s));
            if (!$ok) { $n->removeChild($c); continue; } $c->setAttribute('src', $s); if (!$cid && strpos($s, 'data:') === 0) $c->setAttribute('data-ci', $ci);
            foreach (['width', 'height'] as $k) if (preg_match('/^\d{1,4}$/', $at[$k] ?? '') && !preg_match('/(^|;)' . $k . ':/', $css)) $css .= ($css === '' ? '' : ';') . $k . ':' . $at[$k] . 'px'; }
        if ($css !== '') $c->setAttribute('style', $css);
    }
}
function sig_doc(string $h): ?array
{
    $d = new DOMDocument(); $was = libxml_use_internal_errors(true); $d->loadHTML('<?xml encoding="UTF-8"?><html><body><div id="r">' . $h . '</div></body></html>', LIBXML_NONET); libxml_clear_errors(); libxml_use_internal_errors($was);
    $r = $d->getElementsByTagName('div')->item(0); return $r ? [$d, $r] : null;
}
/** التوقيع للحفظ. الصور الخارجية تُضم إليه حتى لا تختفي إن حُذفت من مصدرها، وإن تعذّر جلبها بقي رابطها */
function sig_clean(string $h, bool $fetch = true): string
{
    $h = sig_ns(trim(mb_scrub($h, 'UTF-8'))); if ($h === '') return ''; if (strlen($h) > 2200000) throw new RuntimeException(t('التوقيع كبير جدًا. صغّر الصور ثم حاول مرة أخرى.'));
    $x = sig_doc($h); if (!$x) return ''; [$d, $r] = $x; sig_walk($r, false); $sum = 0; $n = 0; $end = microtime(true) + 12;
    foreach (iterator_to_array($r->getElementsByTagName('img')) as $i) {
        if (++$n > 10) throw new RuntimeException(t('الحد الأقصى 10 صور في التوقيع.')); $s = $i->getAttribute('src');
        if (strpos($s, 'data:') === 0) { $b = base64_decode((string)preg_replace('/\s+/', '', substr($s, strpos($s, ',') + 1)), true); $g = $b === false ? false : @getimagesizefromstring($b); if (!$g || !in_array($g[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF], true)) throw new RuntimeException(t('إحدى صور التوقيع غير صالحة. احذفها ثم أضفها من جديد.')); $sum += strlen($b); }
        elseif ($fetch && microtime(true) < $end) { $f = safe_fetch($s, ['max' => SIG_IMG, 'timeout' => 5, 'ua' => 'Mozilla/5.0 (compatible; media-fetch)']); $b = (string)($f['body'] ?? ''); $g = $b !== '' && empty($f['err']) && strlen($b) < SIG_IMG ? @getimagesizefromstring($b) : false;
            if ($g && in_array($g[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF], true) && $g[0] > 2 && $sum + strlen($b) <= SIG_IMG) { $sum += strlen($b); $i->setAttribute('src', 'data:' . $g['mime'] . ';base64,' . base64_encode($b)); $i->setAttribute('data-ci', 'ci-' . bin2hex(random_bytes(8))); } }
    }
    if ($sum > SIG_IMG) throw new RuntimeException(t('صور التوقيع أكبر من 1 ميجابايت. صغّرها ثم حاول مرة أخرى.'));
    $o = ''; foreach ($r->childNodes as $c) $o .= $d->saveHTML($c);
    return trim(html_entity_decode(strip_tags($o), ENT_QUOTES, 'UTF-8'), " \n\r\t\u{a0}") === '' && $n === 0 ? '' : $o;
}
function sig_get(int $me, string $k): string
{
    $st = db()->prepare('SELECT html FROM mail_sigs WHERE user_id = ? AND box = ?'); $st->execute([$me, $k]); $h = $st->fetchColumn();
    return $h !== false ? (string)$h : (string)setting(mi_sig_key($me, $k), ''); // ما حُفظ قبل دعم الصور
}
function sig_put(int $me, string $k, string $h): void { db()->prepare('INSERT INTO mail_sigs (user_id, box, html) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE html = VALUES(html)')->execute([$me, $k, $h]); }
/** بيانات التوقيع المصمم: تُحفظ للعضو ليعدّلها لاحقًا. k: التواقيع التي بُنيت منها */
function sig_card(int $me): array { $c = json_decode((string)setting('mi_card_' . $me, ''), true); return is_array($c) && $c ? $c : ['k' => []]; }
function sig_card_put(int $me, string $key, $json): void
{
    $p = is_string($json) && strlen($json) < 8000 ? json_decode($json, true) : null; if (!is_array($p) && !in_array($key, sig_card($me)['k'] ?? [], true)) return;
    setting_json_edit('mi_card_' . $me, function (array $s) use ($p, $key) {
        $k = array_values(array_diff(array_filter((array)($s['k'] ?? []), 'is_string'), [$key]));
        if (is_array($p)) { $k[] = $key; foreach (['n', 't', 'c', 'p', 'm', 'w', 'a', 'l', 'h'] as $f) $s[$f] = is_string($p[$f] ?? null) ? mb_substr(trim((string)preg_replace('/\s+/u', ' ', mb_scrub($p[$f], 'UTF-8'))), 0, 160) : ''; $s['st'] = max(0, min(5, (int)(is_scalar($p['st'] ?? 0) ? $p['st'] ?? 0 : 0))); $s['col'] = is_string($p['col'] ?? null) && preg_match('/^#[0-9a-f]{6}$/', $p['col']) ? $p['col'] : ''; }
        $s['k'] = array_slice($k, -40); return $s;
    });
}
