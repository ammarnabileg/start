<?php
/* منشورات بأسلوب المرجع: يُقرأ التصميم المرجعي مرة واحدة، ثم تُكتب لكل منشور فكرة مشهد بالمنطق نفسه،
   وتُولَّد الصورة بلا عنوان، ثم يُكتب العنوان ويوضع الشعار في موضعيهما كما في المرجع */

/** وصف المرجع: عالمه البصري ومنطق فكرته وموضع العنوان والشعار. محفوظ ببصمة الملف فلا يُقرأ مرتين */
function crf_recipe(string $file): array
{
    if (!is_file($file)) return []; $c = UPLOADS_DIR . '/cache/refr3_' . (int)ws('id') . '_' . sha1_file($file) . '.json';
    if (is_file($c) && ($j = json_decode((string)file_get_contents($c), true))) return $j;
    $u = cpl_small_image($file, 1280); if ($u === '') return [];
    $sys = 'You are an art director reverse-engineering a finished social post so that another designer can make the NEXT post of the same series. Study the picture very closely. Return ONLY JSON: '
        . '{"kind":"photo|3d|illustration|flat","idea":"the creative mechanism in one sentence, stated without naming this post\'s topic (e.g. one everyday professional object magnifies or exposes the detail the headline talks about)",'
        . '"world":"background, surface, props style, depth and atmosphere, 60-90 words, concrete materials",'
        . '"light":"key, rim and practical lights with direction, colour and contrast, where the accent colour appears in the light, 40-60 words",'
        . '"camera":"angle, distance, lens feel, focus and where the hero object sits and how much of the frame it fills, in percent",'
        . '"finish":"colour grade, texture, grain, realism cues, 20-40 words","palette":["#hex x5, dominant first"],"accent":"#hex of the single bright accent",'
        . '"scene_text":"does the scene itself carry readable text (document, label, screen)? how large, which language, and what role; or none",'
        . '"headline":{"x":0,"y":0,"w":0,"h":0,"align":"center|right|left","lines":1,"cap":0,"color":"#hex","key_color":"#hex or empty"},'
        . '"logo":{"corner":"top-left|top-right|bottom-left|bottom-right|none","w":0},"dark":true}'
        . ' headline x,y,w,h are the tight box of the main headline in percent of the canvas; cap is the height of one line of letters in percent of canvas height; logo.w is its width in percent.';
    $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => [['type' => 'text', 'text' => 'The reference post.'], ['type' => 'image_url', 'image_url' => ['url' => $u]]]]], 1600, 'cp_plan');
    $j = kb_parse_json((string)($r['text'] ?? '')); if (!is_array($j) || empty($j['world'])) return [];
    @mkdir(dirname($c), 0750, true); @file_put_contents($c, json_encode($j, JSON_UNESCAPED_UNICODE)); return $j;
}

/** فكرة المشهد لمنشور واحد: شيء حقيقي يُثبت معنى العنوان بالعين، بمنطق المرجع نفسه وبموضوع مختلف */
function crf_scene(array $rec, string $headline, string $post, string $about, array $used = []): array
{
    $sys = "You are the art director of an award-winning campaign. You receive the design recipe of an approved post and the headline of the NEXT post in the series. Invent its scene.\n"
        . "THINK LIKE THIS: what ONE physical object, caught in ONE telling state, makes a stranger understand the headline in a second, even before reading it? The object must SHOW the meaning (a cause, a flaw, a contrast, a consequence), exactly as the reference's own mechanism does. It must belong to the company's real work.\n"
        . "REJECT the first obvious idea and every cliche: glowing padlocks, shields, hooded hackers, holograms, floating icons, blue network lines, handshakes, a person smiling at a laptop, a generic server room with nothing happening.\n"
        . "RULES: a photographable, physically plausible still life or moment; one hero that fills about as much of the frame as in the recipe, with two to four supporting props that deepen the same story; the accent colour comes from a real light source or material in the scene; the headline zone stays calm and dark or plain as in the recipe.\n"
        . "SCENE TEXT: only if the recipe uses it AND it carries the idea (a label, a page, a tag, a screen). Then give the exact words in the headline's language: at most 3 short lines, at most 5 words each, correct spelling, true to the post and with no invented numbers, names or brands. They must add to the headline, never repeat its words. Everything else that looks like writing stays small, soft and unreadable.\n"
        . "Return ONLY JSON: {\"idea\":\"one sentence in English\",\"why\":\"how a viewer gets the headline from it, in Arabic, one short sentence\",\"hero\":\"2-5 words\",\"scene\":\"130-180 words of concrete English art direction: hero object, its exact state, materials, wear, props and where each sits, foreground/background, where the accent light falls\",\"scene_text\":[\"...\"]}";
    $usr = "REFERENCE RECIPE:\n" . json_encode(array_intersect_key($rec, array_flip(['kind', 'idea', 'world', 'light', 'camera', 'finish', 'scene_text', 'headline'])), JSON_UNESCAPED_UNICODE) . "\n\nCOMPANY:\n" . mb_substr($about, 0, 1500) . "\n\nHEADLINE: " . $headline . "\n\nPOST:\n" . mb_substr($post, 0, 1800) . ($used ? "\n\nHEROES ALREADY USED IN THIS SERIES (pick something else): " . implode('; ', $used) : '');
    $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $usr]], 1400, 'cp_plan'); $j = kb_parse_json((string)($r['text'] ?? ''));
    return is_array($j) && trim((string)($j['scene'] ?? '')) !== '' ? $j : [];
}

/** جدول وصفات الصور المولّدة بأسلوب المرجع: يعيد كتابة العنوان في موضعه كلما عُدّل. الرقم السالب: منشور كتب المستخدم وصف صورته بنفسه */
function crf_db(): PDO
{
    static $ok = false; if (!$ok) { try { db()->query('SELECT 1 FROM cp_ref_img LIMIT 1'); $ok = true; return db(); } catch (PDOException $e) {} // إنشاء الجدول يُنهي أي معاملة مفتوحة، فلا يُستدعى إلا أول مرة
        db()->exec('CREATE TABLE IF NOT EXISTS cp_ref_img (media_id BIGINT NOT NULL, workspace_id INT NOT NULL, rec MEDIUMTEXT NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (workspace_id, media_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'); $ok = true; }
    return db();
}
function crf_mark(array $ids, array $rec): void
{
    $q = crf_db()->prepare('REPLACE INTO cp_ref_img (media_id, workspace_id, rec) VALUES (?, ?, ?)'); foreach ($ids as $m) $q->execute([(int)$m, (int)ws('id'), json_encode($rec, JSON_UNESCAPED_UNICODE)]);
}
function crf_of(int $mid): ?array
{
    $q = crf_db()->prepare('SELECT rec FROM cp_ref_img WHERE workspace_id = ? AND media_id = ?'); $q->execute([(int)ws('id'), $mid]); $r = json_decode((string)$q->fetchColumn(), true); return is_array($r) && $r ? $r : null;
}

/** مهمة صورة بأسلوب المرجع: [الطلب، الملفات المؤقتة، الوصفة]. null حين لا مرجع أو تعذّرت قراءته، فيكمل المسار المعتاد */
function crf_job(array $p, array $it, array $j, int $wid): ?array
{
    try { return crf_job_do($p, $it, $j, $wid); } catch (Throwable $e) { error_log('crf_job: ' . mb_substr($e->getMessage(), 0, 200)); return null; } // تعطل خدمة النص لا يوقف دفعة الصور
}
function crf_job_do(array $p, array $it, array $j, int $wid): ?array
{
    $o = cpl_opts($p); if ($j['kind'] !== 'image' || (string)($o['design_mode'] ?? 'photo') === 'layout' || (string)($o['lang_img'] ?? '') === 'none') return null;
    $ov = cpl_item_ref_override($it); $ts = cpl_style_tiles($p, $wid, $ov, 1280); if (!$ts) return null;
    $ref = $ts[((int)$it['seq'] - 1) % count($ts)]; foreach ($ts as $t) if ($t !== $ref) @unlink($t); // كل منشور يأخذ مرجعًا واحدًا، فلا تختلط الأساليب
    $head = trim((string)((is_array($it['txt_opts'] ?? null) ? $it['txt_opts']['headline'] ?? '' : '') ?: $it['headline']));
    $rec = crf_recipe($ref); if (!$rec) { @unlink($ref); return null; }
    if (crf_of(-(int)$it['id'])) $sc = ['scene' => (string)$it['image_prompt'], 'scene_text' => []]; // وصف كتبه المستخدم: يُنفَّذ كما هو بأسلوب المرجع
    else { $used = []; foreach (cpl_items((int)$p['id']) as $x) if ((int)$x['id'] !== (int)$it['id'] && !empty($x['media_raw'][0]) && ($r = crf_of((int)$x['media_raw'][0]))) $used[] = (string)($r['hero'] ?? '');
        $sc = crf_scene($rec, str_replace(['«', '»'], '', $head), (string)$it['linkedin'], cpl_company_brief($wid, false, false) . "\n" . (string)($o['about'] ?? ''), array_slice(array_filter($used), -14)); }
    if (!$sc) { @unlink($ref); return null; }
    $pr = crf_prompt($rec, $sc, cpl_dims($p)); $files = [$ref]; $n = 0;
    foreach ($ov !== null ? (array)$ov['products'] : cpl_prod_ids($p) as $pid) if ($n < 2 && ($m = media_get($wid, (int)$pid)) && ($d = cpl_small_image(media_file_path($wid, $m), 1024))) { $f = cpl_tmp('jpg', 'crp'); file_put_contents($f, base64_decode(substr($d, strpos($d, ',') + 1))); $files[] = $f; $n++; }
    if ($n) $pr .= "\n\nPRODUCT: picture" . ($n > 1 ? 's 2 and 3 show' : ' 2 shows') . " the client's real product. It is the hero. Keep its shape, colours, label and logo exactly, lit by this scene.";
    return [$pr, $files, array_intersect_key($rec, array_flip(['headline', 'logo', 'accent', 'dark'])) + ['hero' => mb_substr((string)($sc['hero'] ?? ''), 0, 80), 'why' => mb_substr((string)($sc['why'] ?? ''), 0, 300)]];
}

/** الصورة الخام بمقاس الخطة، وفوقها العنوان والشعار */
function crf_compose(array $p, int $rawMid, array $rec, string $headline, ?array $lopts): int
{
    $src = cpl_open_im($rawMid); if (!$src) return $rawMid; [$W, $H] = ['4:5' => [1080, 1350], '1:1' => [1080, 1080], '9:16' => [1080, 1920], '16:9' => [1920, 1080]][cpl_aspect($p)];
    $w = imagesx($src); $h = imagesy($src); $k = max($W / $w, $H / $h); $im = imagecreatetruecolor($W, $H); imagecopyresampled($im, $src, (int)(($W - $w * $k) / 2), (int)(($H - $h * $k) / 2), 0, 0, (int)ceil($w * $k), (int)ceil($h * $k), $w, $h);
    return cpl_store_im(crf_finish($im, $p, $rec, $headline, $lopts), $rawMid, 'logo-txt');
}

/** طلب الصورة: قصير وبلا تعارض. المشهد أولًا، ثم عالم المرجع، ثم المساحة الفارغة للعنوان */
function crf_prompt(array $rec, array $sc, string $dims): string
{
    $h = (array)($rec['headline'] ?? []); $y1 = max(0, (int)round((float)($h['y'] ?? 12)) - 4); $y2 = min(100, (int)round((float)($h['y'] ?? 12) + (float)($h['h'] ?? 12)) + 4);
    $lg = (string)($rec['logo']['corner'] ?? 'top-right'); $st = array_slice(array_values(array_filter(array_map('trim', array_map('strval', (array)($sc['scene_text'] ?? []))), 'strlen')), 0, 3);
    $y3 = $y2 + 3;
    return "Create one finished advertising photograph, {$dims}, filling the whole frame edge to edge.\n\nSCENE\n" . trim((string)$sc['scene'])
        . "\n\nLOOK: the attached picture is the previous post of this campaign. Make the new one look shot in the same session: same darkness and contrast, same surfaces, same lamp light, same colour grade, same lens, same closeness to the subject, same level of detail and realism. Use its look only. Do not repeat its objects, its page content, its words or its logos.\nWorld: " . (string)($rec['world'] ?? '') . "\nLight: " . (string)($rec['light'] ?? '') . "\nCamera: " . (string)($rec['camera'] ?? '') . "\nFinish: " . (string)($rec['finish'] ?? '') . "\nAccent colour: " . (string)($rec['accent'] ?? '') . ", used once, as light or as one material."
        . "\n\nSPACE: the band from {$y1}% to {$y2}% of the height, across the full width, and the " . ($lg === 'none' ? 'top' : 'two top') . " corners are almost empty: near-black, out of focus background in which every object stops. No lamp, head, edge, cable or paper enters that band; if the scene has a lamp, only its light or its outermost edge at a corner is seen. The whole hero is below {$y3}% of the height and is never cropped by accident."
        . ($st ? "\n\nTEXT INSIDE THE SCENE: on the hero, large, sharp and perfectly spelled, exactly these lines and nothing more: " . implode(' / ', array_map(function ($x) { return '"' . $x . '"'; }, $st)) . ". If Arabic, letters are joined and read right to left. It follows the perspective and the material it is printed on. Any other writing is in the same script as those lines, tiny, soft and unreadable: no names, no English words, no readable table." : "\n\nTEXT: none that can be read.")
        . "\n\nDo not draw a headline, a caption, a title, a logo, a watermark, a button, a frame or a border. No plastic surfaces, no extra fingers, no impossible geometry, no holograms, no floating icons.";
}

/** العنوان والشعار فوق الصورة كما في المرجع: الموضع والحجم والمحاذاة واللون المميز */
function crf_finish($im, array $p, array $rec, string $headline, ?array $lopts = null)
{
    $W = imagesx($im); $H = imagesy($im); $h = (array)($rec['headline'] ?? []); $hx = function ($c, $d) { return preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', (string)$c, $m) ? [hexdec($m[1]), hexdec($m[2]), hexdec($m[3])] : $d; };
    $rtl = (bool)preg_match('/\p{Arabic}/u', $headline); $key = preg_match('/«\s*(.+?)\s*»/u', $headline, $m) ? $m[1] : ''; $txt = trim((string)preg_replace('/\s+/u', ' ', str_replace(['«', '»', "\n", '|'], ['', '', ' ', ' '], $headline)));
    if ($key === '') { $ws = preg_split('/\s+/u', $txt); $key = count($ws) > 1 ? end($ws) : ''; }
    $cy = ((float)($h['y'] ?? 14) + (float)($h['h'] ?? 10) / 2) / 100 * $H; $bh = max((float)($h['h'] ?? 10) * 1.9, 17) / 100 * $H; $top = max($H * .115, $cy - $bh / 2); $mg = (int)round($W * .075);
    $box = [$mg, (int)round($top), $W - $mg, (int)round(min($H * .95, $top + $bh))]; $size = (int)round(max(5.2, min(9, (float)($h['cap'] ?? 6.5))) / 100 * $H); $al = in_array($h['align'] ?? '', ['center', 'right', 'left'], true) ? $h['align'] : 'center';
    if (!empty($rec['dark'])) { // أعلى الصورة أو أسفلها يخفت تدريجيًا كما في المرجع، فيبقى العنوان فوق خلفية هادئة
        $up = $cy < $H / 2; $end = (int)($up ? min($H * .5, $box[3] + $H * .1) : max($H * .5, $box[1] - $H * .1)); imagealphablending($im, true);
        $n = $up ? $end : $H - $end; for ($i = 0; $i < $n; $i++) { $q = 1 - $i / max(1, $n); $a = (int)round(127 - 127 * .78 * ($q * $q * (3 - 2 * $q))); $y = $up ? $i : $H - 1 - $i; imageline($im, 0, $y, $W, $y, imagecolorallocatealpha($im, 4, 8, 7, $a)); } }
    // تباين العنوان يُقاس من الصورة الفعلية، لا من وصفها
    $s = 0; $n = 0; for ($y = $box[1]; $y < $box[3]; $y += 12) for ($x = $box[0]; $x < $box[2]; $x += 16) { $c = imagecolorat($im, $x, $y); $s += (($c >> 16) & 255) * .299 + (($c >> 8) & 255) * .587 + ($c & 255) * .114; $n++; } $lum = $n ? $s / $n : 0;
    $acc = $hx($h['key_color'] ?? '', $hx($rec['accent'] ?? '', cpl_accent_rgb($p))); $fg = $lum < 140 ? [255, 255, 255] : [16, 22, 20]; $al2 = $acc[0] * .299 + $acc[1] * .587 + $acc[2] * .114;
    if ($lum < 140 && $al2 < 120) $acc = array_map(function ($v) use ($al2) { return (int)min(255, $v * 130 / max(30, $al2) + 20); }, $acc); elseif ($lum >= 140 && $al2 > 120) $acc = array_map(function ($v) { return (int)($v * .55); }, $acc);
    if ($txt !== '') cpl_draw_title_box($im, cpl_font_file($p), $txt, $key, $size, $box, $al, [$fg, $acc], $rtl, 2, .5);
    $o = $lopts ?: cpl_opts($p); $lg = kb_logo((int)ws('id')); $cn = (string)($rec['logo']['corner'] ?? 'none');
    if (!$lopts && $cn !== 'none' && $lg && ($li = @getimagesize(media_file_path((int)ws('id'), $lg)))) { // الشعار داخل هامش المرجع، مهما كانت أبعاده
        $ar = $li[0] / max(1, $li[1]); $lw = max(13, min(22, (float)($rec['logo']['w'] ?? 17))) / 100 * $W; $lh = $lw / $ar; if ($lh > $H * .11) { $lh = $H * .11; $lw = $lh * $ar; }
        $mx = $W * .05; $my = $H * .032; $lx = strpos($cn, 'left') !== false ? $mx + $lw / 2 : $W - $mx - $lw / 2; $ly = strpos($cn, 'top') === 0 ? $my + $lh / 2 : $H - $my - $lh / 2;
        $o = ['logo_on' => $o['logo_on'] ?? 1, 'logo_x' => $lx / $W * 100, 'logo_y' => $ly / $H * 100, 'logo_w' => $lw / $W * 100, 'logo_plate' => 'none', 'logo_op' => 100] + $o; $src = @imagecreatefromstring((string)@file_get_contents(media_file_path((int)ws('id'), $lg)));
        $o['logo_tint'] = $src ? cim_logo_tint($im, $src, array_map('intval', [$lx - $lw / 2, $ly - $lh / 2, $lw, $lh])) : 'orig'; }
    cpl_logo_on($im, $p, $o); return $im;
}
