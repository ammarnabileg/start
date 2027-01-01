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
        . "SCENE TEXT: only if the recipe uses it AND it carries the idea (a label, a page, a tag, a screen). Then give the exact words in the headline's language: at most 3 short lines, at most 5 words each, correct spelling, true to the post and with no invented numbers, names or brands. Everything else that looks like writing stays small, soft and unreadable.\n"
        . "Return ONLY JSON: {\"idea\":\"one sentence in English\",\"why\":\"how a viewer gets the headline from it, in Arabic, one short sentence\",\"hero\":\"2-5 words\",\"scene\":\"130-180 words of concrete English art direction: hero object, its exact state, materials, wear, props and where each sits, foreground/background, where the accent light falls\",\"scene_text\":[\"...\"]}";
    $usr = "REFERENCE RECIPE:\n" . json_encode(array_intersect_key($rec, array_flip(['kind', 'idea', 'world', 'light', 'camera', 'finish', 'scene_text', 'headline'])), JSON_UNESCAPED_UNICODE) . "\n\nCOMPANY:\n" . mb_substr($about, 0, 1500) . "\n\nHEADLINE: " . $headline . "\n\nPOST:\n" . mb_substr($post, 0, 1800) . ($used ? "\n\nHEROES ALREADY USED IN THIS SERIES (pick something else): " . implode('; ', $used) : '');
    $r = ai_chat([['role' => 'system', 'content' => $sys], ['role' => 'user', 'content' => $usr]], 1400, 'cp_plan'); $j = kb_parse_json((string)($r['text'] ?? ''));
    return is_array($j) && trim((string)($j['scene'] ?? '')) !== '' ? $j : [];
}

/** طلب الصورة: قصير وبلا تعارض. المشهد أولًا، ثم عالم المرجع، ثم المساحة الفارغة للعنوان */
function crf_prompt(array $rec, array $sc, string $dims): string
{
    $h = (array)($rec['headline'] ?? []); $y1 = max(0, (int)round((float)($h['y'] ?? 12)) - 4); $y2 = min(100, (int)round((float)($h['y'] ?? 12) + (float)($h['h'] ?? 12)) + 4);
    $lg = (string)($rec['logo']['corner'] ?? 'top-right'); $st = array_slice(array_values(array_filter(array_map('trim', array_map('strval', (array)($sc['scene_text'] ?? []))), 'strlen')), 0, 3);
    return "Create one finished advertising photograph, {$dims}, filling the whole frame edge to edge.\n\nSCENE\n" . trim((string)$sc['scene'])
        . "\n\nLOOK: the attached picture is the previous post of this campaign. Make the new one look shot in the same session: same darkness and contrast, same surfaces, same lamp light, same colour grade, same lens, same closeness to the subject, same level of detail and realism. Use its look only. Do not repeat its objects, its page content, its words or its logos.\nWorld: " . (string)($rec['world'] ?? '') . "\nLight: " . (string)($rec['light'] ?? '') . "\nCamera: " . (string)($rec['camera'] ?? '') . "\nFinish: " . (string)($rec['finish'] ?? '') . "\nAccent colour: " . (string)($rec['accent'] ?? '') . ", used once, as light or as one material."
        . "\n\nSPACE: the band from {$y1}% to {$y2}% of the height, across the full width, and the " . ($lg === 'none' ? 'top' : 'two top') . " corners are simple, out of focus background with no object, detail or bright spot crossing them. The hero begins below that band and is never cropped by accident."
        . ($st ? "\n\nTEXT INSIDE THE SCENE: on the hero, large, sharp and perfectly spelled, exactly these lines and nothing more: " . implode(' / ', array_map(function ($x) { return '"' . $x . '"'; }, $st)) . ". If Arabic, letters are joined and read right to left. It follows the perspective and the material it is printed on. Any other writing in the scene is tiny, blurred and unreadable." : "\n\nTEXT: none that can be read.")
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
    // تباين العنوان يُقاس من الصورة الفعلية، لا من وصفها
    $s = 0; $n = 0; for ($y = $box[1]; $y < $box[3]; $y += 12) for ($x = $box[0]; $x < $box[2]; $x += 16) { $c = imagecolorat($im, $x, $y); $s += (($c >> 16) & 255) * .299 + (($c >> 8) & 255) * .587 + ($c & 255) * .114; $n++; } $lum = $n ? $s / $n : 0;
    $acc = $hx($h['key_color'] ?? '', $hx($rec['accent'] ?? '', cpl_accent_rgb($p))); $fg = $lum < 140 ? [255, 255, 255] : [16, 22, 20]; $al2 = $acc[0] * .299 + $acc[1] * .587 + $acc[2] * .114;
    if ($lum < 140 && $al2 < 120) $acc = array_map(function ($v) use ($al2) { return (int)min(255, $v * 130 / max(30, $al2) + 20); }, $acc); elseif ($lum >= 140 && $al2 > 120) $acc = array_map(function ($v) { return (int)($v * .55); }, $acc);
    cpl_draw_title_box($im, cpl_font_file($p), $txt, $key, $size, $box, $al, [$fg, $acc], $rtl, 2, .5);
    $o = $lopts ?: cpl_opts($p); if (!$lopts && ($rec['logo']['corner'] ?? 'none') !== 'none') { $cn = (string)$rec['logo']['corner']; $o = ['logo_on' => $o['logo_on'] ?? 1, 'logo_x' => strpos($cn, 'left') !== false ? 0 : 100, 'logo_y' => strpos($cn, 'top') === 0 ? 0 : 100, 'logo_w' => (int)max(14, min(24, (float)($rec['logo']['w'] ?? 17))), 'logo_tint' => $lum < 140 ? 'white' : 'orig'] + $o; }
    cpl_logo_on($im, $p, $o); return $im;
}
