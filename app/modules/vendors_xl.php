<?php
/**
 * الموردون والموزعون: تصدير إلى Excel واستيراد منه.
 * الملف: الشركات، الأشخاص، روابط المورد بالموزّع، ثم ورقتان للقراءة فقط (قائمة الخدمات، التعليمات).
 * الاستيراد: المطابقة بالكود ثم الدومين ثم الاسم (والأشخاص: الكود ثم الإيميل ثم الرقم ثم الاسم داخل الشركة).
 * الخانة الفارغة تُبقي القيمة الحالية، و«-» تمسحها، والصف المحذوف من الملف لا يحذف شيئًا.
 * لا يُحفظ شيء قبل المعاينة والتأكيد، والأدوار (مورد / موزّع) تُحسب تلقائيًا ولا تُقرأ من الملف.
 */

function vxl_l(array $pair): string { return $pair[(function_exists('lang') && lang() === 'en') ? 1 : 0]; }

/** الأوراق والأعمدة: المفتاح => [عربي، إنجليزي، العرض، نظامي (لا يُعدَّل)] */
function vxl_def(): array
{
    return [
        'c' => ['name' => ['الشركات', 'Companies'], 'cols' => [
            'code' => ['كود الشركة', 'Company code', 14, 1],
            'name' => ['اسم الشركة', 'Company name', 32, 0],
            'domain' => ['الدومين', 'Domain', 24, 0],
            'email' => ['إيميل الشركة', 'Company email', 28, 0],
            'phone' => ['هاتف الشركة', 'Company phone', 19, 0],
            'country' => ['الدولة', 'Country', 16, 0],
            'city' => ['المدينة', 'City', 16, 0],
            'status' => ['الحالة', 'Status', 15, 0],
            'rating' => ['التقييم (0-5)', 'Rating (0-5)', 13, 0],
            'services' => ['الخدمات والمنتجات (افصل بينها بـ ; )', 'Services & products (separate with ;)', 62, 0],
            'notes' => ['ملاحظات', 'Notes', 42, 0],
            'role' => ['النوع (يُحدَّد تلقائيًا)', 'Type (set automatically)', 22, 1],
        ]],
        'p' => ['name' => ['الأشخاص', 'People'], 'cols' => [
            'pcode' => ['كود الشخص', 'Person code', 13, 1],
            'ccode' => ['كود الشركة', 'Company code', 14, 0],
            'company' => ['اسم الشركة', 'Company name', 30, 0],
            'name' => ['اسم الشخص', 'Person name', 28, 0],
            'title' => ['المسمى الوظيفي', 'Job title', 26, 0],
            'email' => ['الإيميل', 'Email', 30, 0],
            'phone' => ['الجوال / واتساب', 'Mobile / WhatsApp', 20, 0],
            'linkedin' => ['لينكدإن', 'LinkedIn', 34, 0],
            'notes' => ['ملاحظات', 'Notes', 40, 0],
        ]],
        'l' => ['name' => ['المورد والموزّع', 'Vendor - distributor'], 'cols' => [
            'vcode' => ['كود المورد', 'Vendor code', 14, 0],
            'vendor' => ['اسم المورد', 'Vendor name', 32, 0],
            'dcode' => ['كود الموزّع', 'Distributor code', 16, 0],
            'dist' => ['اسم الموزّع', 'Distributor name', 32, 0],
        ]],
    ];
}

/** عناوين بديلة مقبولة عند الاستيراد (لمن يجهّز ملفه بنفسه) */
function vxl_alias(): array
{
    return [
        'c' => ['code' => ['كود المورد', 'الكود', 'vendor code', 'code'], 'name' => ['الشركة', 'اسم المورد', 'المورد', 'الاسم', 'company', 'vendor', 'vendor name', 'name'],
            'domain' => ['الموقع', 'الموقع الإلكتروني', 'الموقع الالكتروني', 'website', 'site', 'url'], 'email' => ['الإيميل', 'البريد', 'البريد الإلكتروني', 'email', 'e-mail'],
            'phone' => ['الهاتف', 'الجوال', 'رقم الهاتف', 'رقم الجوال', 'phone', 'mobile', 'tel'], 'country' => ['البلد'], 'city' => [], 'status' => [], 'rating' => ['التقييم', 'rating'],
            'services' => ['الخدمات والمنتجات', 'الخدمات', 'المجالات', 'المجال', 'التخصصات', 'services', 'products', 'services & products', 'fields', 'scopes'], 'notes' => ['ملاحظة', 'note'], 'role' => ['النوع', 'type', 'role']],
        'p' => ['pcode' => [], 'ccode' => ['كود المورد', 'vendor code'], 'company' => ['الشركة', 'اسم المورد', 'المورد', 'company', 'vendor', 'vendor name'], 'name' => ['الاسم', 'الشخص', 'اسم جهة الاتصال', 'جهة الاتصال', 'الاسم الكامل', 'name', 'person', 'contact name', 'contact person', 'contact', 'full name'],
            'title' => ['المسمى', 'الوظيفة', 'title', 'position'], 'email' => ['البريد', 'البريد الإلكتروني', 'إيميل الشخص', 'e-mail'], 'phone' => ['الجوال', 'الهاتف', 'واتساب', 'رقم الجوال', 'mobile', 'phone', 'whatsapp'],
            'linkedin' => ['لينكدان', 'linkedin url', 'linkedin profile'], 'notes' => ['ملاحظة', 'note']],
        'l' => ['vcode' => [], 'vendor' => ['المورد', 'vendor'], 'dcode' => ['كود الموزع', 'distributor code'], 'dist' => ['الموزع', 'الموزّع', 'distributor']],
    ];
}

function vxl_status(): array { return ['active' => ['نتعامل معه', 'Working with'], 'review' => ['تحت التقييم', 'Under review'], 'potential' => ['محتمل', 'Potential'], 'paused' => ['متوقف', 'Paused']]; }

function vxl_role(array $v): string
{
    $a = (int)($v['is_vendor'] ?? 0); $d = (int)($v['is_dist'] ?? 0);
    return vxl_l($a && $d ? ['مورد وموزّع', 'Vendor & distributor'] : ($a ? ['مورد', 'Vendor'] : ($d ? ['موزّع', 'Distributor'] : ['بلا دور بعد', 'No role yet'])));
}

/** مفتاح المطابقة لاسم أو عنوان عمود: بلا تشكيل ولا رموز ولا فرق في الهمزات وحالة الأحرف */
function vxl_key(string $s, bool $head = false): string
{
    if ($head) $s = preg_replace('/\([^)]*\)|（[^）]*）/u', ' ', $s);
    $s = mb_strtolower($s, 'UTF-8');
    $s = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $s);
    $s = strtr($s, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي']);
    $s = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s);
    return trim(preg_replace('/\s+/u', ' ', (string)$s));
}

function vxl_digits(string $s): string
{
    $s = strtr($s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']);
    return $s;
}

/** الدومين كما تحفظه نافذة المورد. يعيد [الدومين، صحيح؟] */
function vxl_domain(string $s): array
{
    $d = vendors_dom($s); return $d === null ? [mb_strtolower(trim($s), 'UTF-8'), false] : [$d, true]; // القاعدة نفسها في النافذة والاستيراد
}

/** نص للمقارنة: بلا رموز تحكّم وبأسطر موحّدة */
function vxl_cmp($v): string
{
    $v = str_replace(["\r\n", "\r", '_x000D_', "\u{00A0}", "\u{202F}", "\u{200B}", "\u{FEFF}"], ["\n", "\n", '', ' ', ' ', '', ''], (string)$v); // مسافات النسخ واللصق غير المرئية
    return trim((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $v));
}

/** قائمة خدمات من خانة واحدة: الفاصل ; أو ؛ أو سطر جديد. $known = [مفتاح صغير => الاسم المعتمد] */
function vxl_svc_list(string $cell, array $known = []): array
{
    $out = []; $seen = [];
    foreach (preg_split('/[;؛\n]+/u', $cell) ?: [] as $x) {
        $x = mb_substr(trim((string)$x), 0, 80); if ($x === '' || $x === '[]') continue;
        $k = mb_strtolower($x, 'UTF-8'); if (isset($known[$k])) $x = $known[$k];
        if (isset($seen[$k])) continue; $seen[$k] = true; $out[] = $x;
    }
    return $out;
}

/* ============================== التصدير ============================== */

/** يبني ملف xlsx. كل ورقة: name, cols [[عنوان، عرض، نظامي، نوع]], rows, filter, valid (XML), plain */
function vxl_xlsx(array $sheets, bool $rtl): string
{
    $x = function ($s) { return htmlspecialchars((string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', (string)$s), ENT_QUOTES | ENT_XML1, 'UTF-8'); };
    $cl = function (int $i) { $s = ''; for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s; return $s; };
    $cell = function (int $c, int $r, $v, int $st) use ($x, $cl) {
        if (is_int($v)) return '<c r="' . $cl($c) . $r . '" s="' . $st . '"><v>' . $v . '</v></c>';
        if ((string)$v === '') return '<c r="' . $cl($c) . $r . '" s="' . $st . '"/>';
        return '<c r="' . $cl($c) . $r . '" s="' . $st . '" t="inlineStr"><is><t xml:space="preserve">' . $x($v) . '</t></is></c>';
    };
    $ct = ''; $wbs = ''; $rels = ''; $names = ''; $files = [];
    foreach (array_values($sheets) as $i => $sh) {
        $cols = $sh['cols']; $n = count($cols); $plain = !empty($sh['plain']);
        $colsXml = '<cols>'; foreach ($cols as $k => $c) $colsXml .= '<col min="' . ($k + 1) . '" max="' . ($k + 1) . '" width="' . (int)$c[1] . '" customWidth="1" style="' . ($plain ? 5 : (($c[3] ?? '') === 'int' ? 7 : (!empty($c[2]) ? 3 : 1))) . '"/>'; $colsXml .= '</cols>';
        $rows = '';
        if (!$plain) { $rows .= '<row r="1" ht="30" customHeight="1">'; foreach ($cols as $k => $c) $rows .= $cell($k, 1, $c[0], !empty($c[2]) ? 4 : 2); $rows .= '</row>'; }
        foreach (array_values($sh['rows']) as $ri => $row) {
            $r = $ri + ($plain ? 1 : 2); $rows .= '<row r="' . $r . '">';
            foreach ($cols as $k => $c) { $v = $row[$k] ?? ''; $st = $plain ? (!empty($row['_b']) ? 6 : 5) : (($c[3] ?? '') === 'int' ? 7 : (!empty($c[2]) ? 3 : 1)); $rows .= $cell($k, $r, $v, $st); }
            $rows .= '</row>';
        }
        $last = $cl(max(0, $n - 1)) . (count($sh['rows']) + 1);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView' . ($rtl ? ' rightToLeft="1"' : '') . ($i === 0 ? ' tabSelected="1"' : '') . ' workbookViewId="0">'
            . ($plain ? '' : '<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>') . '</sheetView></sheetViews>' . $colsXml . '<sheetData>' . $rows . '</sheetData>'
            . (!empty($sh['filter']) ? '<autoFilter ref="A1:' . $last . '"/>' : '')
            . (!empty($sh['valid']) ? '<dataValidations count="' . count($sh['valid']) . '">' . implode('', $sh['valid']) . '</dataValidations>' : '') . '</worksheet>';
        $files['xl/worksheets/sheet' . ($i + 1) . '.xml'] = $xml;
        $ct .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        $wbs .= '<sheet name="' . $x(mb_substr($sh['name'], 0, 31)) . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        $rels .= '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . ($i + 1) . '.xml"/>';
        if (!empty($sh['filter'])) $names .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">' . $x("'" . str_replace("'", "''", mb_substr($sh['name'], 0, 31)) . "'!\$A\$1:\$" . $cl(max(0, $n - 1)) . '$' . (count($sh['rows']) + 1)) . '</definedName>';
    }
    $ns = count($sheets);
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<fonts count="3"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font><font><b/><sz val="12"/><color rgb="FF111827"/><name val="Calibri"/></font></fonts>'
        . '<fills count="5"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F2937"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF1F5F9"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FF64748B"/></patternFill></fill></fills>'
        . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="8"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment wrapText="1" vertical="center"/></xf>'
        . '<xf numFmtId="49" fontId="0" fillId="3" borderId="0" xfId="0" applyNumberFormat="1" applyFill="1" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="1" fillId="4" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment wrapText="1" vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="center" vertical="top"/></xf>'
        . '</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    $tmp = tempnam(sys_get_temp_dir(), 'vxl'); $z = new ZipArchive(); $z->open($tmp, ZipArchive::OVERWRITE);
    $z->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>' . $ct . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
    $z->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><bookViews><workbookView/></bookViews><sheets>' . $wbs . '</sheets>' . ($names !== '' ? '<definedNames>' . $names . '</definedNames>' : '') . '</workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '<Relationship Id="rId' . ($ns + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    foreach ($files as $p => $xml) $z->addFromString($p, $xml);
    $z->addFromString('xl/styles.xml', $styles); $z->close();
    $b = (string)file_get_contents($tmp); @unlink($tmp); return $b;
}

/** خدمات قاعدة المعرفة: [[النطاق، الخدمة]] */
function vxl_kb_services(int $wid): array
{
    $out = [];
    if (function_exists('kb_get')) foreach ((array)(kb_get($wid)['services']['rows'] ?? []) as $r) { $n = trim((string)($r['name'] ?? '')); if ($n !== '') $out[] = [trim((string)($r['scope'] ?? '')), $n]; }
    return $out;
}

/** ملف التصدير كاملًا. يعيد [المحتوى، عدد الشركات، عدد الأشخاص، عدد الروابط] */
function vxl_export(int $wid): array
{
    $def = vxl_def(); $stl = vxl_status(); $L = 'vxl_l';
    $q = db()->prepare('SELECT * FROM vendors WHERE workspace_id = ? ORDER BY name, id'); $q->execute([$wid]); $vs = $q->fetchAll();
    $byId = []; foreach ($vs as $v) $byId[(int)$v['id']] = $v;
    $cRows = []; $used = [];
    $D = function ($s) { $s = (string)$s; return trim($s) === '-' ? '' : (mb_strlen($s) > 32000 ? mb_substr($s, 0, 32000) : $s); }; // «-» تعني المسح عند الاستيراد، وحد خانة Excel 32767 حرفًا
    foreach ($vs as $v) {
        $svc = vendors_svc_names($v['services']); foreach ($svc as $s) $used[mb_strtolower($s, 'UTF-8')] = $s;
        $cRows[] = ['V-' . (int)$v['id'], $D($v['name']), $D($v['domain']), $D($v['email']), $D($v['phone']), $D($v['country']), $D($v['city']), isset($stl[$v['status']]) ? $L($stl[$v['status']]) : '', (int)$v['rating'], implode('; ', $svc), $D($v['notes']), vxl_role($v)];
    }
    $pRows = []; $lRows = [];
    if ($byId) {
        $in = implode(',', array_keys($byId));
        $ps = db()->query("SELECT * FROM vendor_contacts WHERE vendor_id IN ($in) ORDER BY id")->fetchAll();
        usort($ps, function ($a, $b) use ($byId) { return strcasecmp((string)$byId[(int)$a['vendor_id']]['name'], (string)$byId[(int)$b['vendor_id']]['name']) ?: ((int)$a['id'] <=> (int)$b['id']); });
        foreach ($ps as $p) { $v = $byId[(int)$p['vendor_id']]; $pRows[] = ['P-' . (int)$p['id'], 'V-' . (int)$v['id'], (string)$v['name'], $D($p['name']), $D($p['title']), $D($p['email']), $D($p['phone']), $D($p['linkedin']), $D($p['notes'])]; }
        foreach (db()->query("SELECT vendor_id, dist_id FROM vendor_links WHERE vendor_id IN ($in) ORDER BY vendor_id, dist_id")->fetchAll() as $l) { $a = $byId[(int)$l['vendor_id']] ?? null; $b = $byId[(int)$l['dist_id']] ?? null; if ($a && $b) $lRows[] = ['V-' . (int)$a['id'], (string)$a['name'], 'V-' . (int)$b['id'], (string)$b['name']]; }
        usort($lRows, function ($a, $b) { return strcasecmp($a[1], $b[1]) ?: strcasecmp($a[3], $b[3]); });
    }
    $sRows = []; $kbSeen = [];
    foreach (vxl_kb_services($wid) as [$scope, $n]) { $kbSeen[mb_strtolower($n, 'UTF-8')] = true; $sRows[] = [$scope !== '' ? $scope : 'Other', $n]; }
    usort($sRows, function ($a, $b) { return strcasecmp($a[0], $b[0]) ?: strcasecmp($a[1], $b[1]); });
    $extra = array_diff_key($used, $kbSeen); natcasesort($extra);
    foreach ($extra as $n) $sRows[] = [$L(['خارج قاعدة المعرفة', 'Not in the knowledge base']), $n];
    $cols = function (string $k) use ($def, $L) { $o = []; foreach ($def[$k]['cols'] as $key => $c) $o[] = [$L($c), $c[2], $c[3], $key === 'rating' ? 'int' : '']; return $o; };
    $nC = count($cRows) + 3000; $stList = implode(',', array_map($L, array_values($stl)));
    $valid = ['<dataValidation type="list" allowBlank="1" showErrorMessage="1" errorTitle="' . htmlspecialchars($L(['الحالة', 'Status']), ENT_QUOTES | ENT_XML1) . '" error="' . htmlspecialchars($L(['اختر قيمة من القائمة.', 'Pick a value from the list.']), ENT_QUOTES | ENT_XML1) . '" sqref="H2:H' . $nC . '"><formula1>"' . htmlspecialchars($stList, ENT_QUOTES | ENT_XML1) . '"</formula1></dataValidation>',
        '<dataValidation type="whole" operator="between" allowBlank="1" showErrorMessage="1" errorTitle="' . htmlspecialchars($L(['التقييم', 'Rating']), ENT_QUOTES | ENT_XML1) . '" error="' . htmlspecialchars($L(['اكتب رقمًا من 0 إلى 5.', 'Enter a number from 0 to 5.']), ENT_QUOTES | ENT_XML1) . '" sqref="I2:I' . $nC . '"><formula1>0</formula1><formula2>5</formula2></dataValidation>'];
    $help = [
        [$L(['كيف تستخدم هذا الملف', 'How to use this file']), '', '_b' => 1],
        ['1', $L(['عدّل أي خانة في أوراق «الشركات» و«الأشخاص»، أو أضف صفوفًا جديدة في آخرها، ثم ارفع الملف من زر Excel في صفحة الموردين.', 'Edit any cell in the Companies and People sheets, or add new rows at the end, then upload the file from the Excel button on the Vendors page.'])],
        ['2', $L(['الكود (مثل V-12 و P-7) هو المرجع الذي نطابق به: لا تغيّره. الصف الجديد يُترك كوده فارغًا.', 'The code (like V-12 or P-7) is how we match rows: do not change it. Leave the code empty for a new row.'])],
        ['3', $L(['بلا كود نطابق الشركة بالدومين ثم بالاسم، والشخص بإيميله ثم رقمه ثم اسمه داخل شركته. لذلك لا يتكرر شيء لو رفعت الملف أكثر من مرة.', 'Without a code we match a company by domain then by name, and a person by email, then number, then name inside the company. So nothing is duplicated if you upload the file more than once.'])],
        ['4', $L(['الخانة الفارغة تُبقي القيمة الحالية كما هي. لمسح قيمة اكتب علامة - في خانتها.', 'An empty cell keeps the current value. To clear a value, type - in its cell.'])],
        ['5', $L(['حذف صف من الملف لا يحذف شيئًا من النظام. الحذف يتم من الصفحة نفسها.', 'Deleting a row from the file deletes nothing in the system. Deleting is done from the page itself.'])],
        ['6', $L(['الخدمات: اكتبها في خانة واحدة وافصل بينها بـ ; والأسماء المعتمدة في ورقة «قائمة الخدمات». ما تكتبه يصبح قائمة خدمات الشركة كاملة.', 'Services: write them in one cell separated by ; and use the names in the Services list sheet. What you write becomes the company\'s full list of services.'])],
        ['7', $L(['لكل شخص إيميل أو رقم على الأقل، ولكل شركة اسم أو دومين على الأقل.', 'Each person needs an email or a number, and each company needs a name or a domain.'])],
        ['8', $L(['ورقة «المورد والموزّع»: كل صف يربط موردًا بموزّع له، بالكود أو بالاسم كما في ورقة الشركات. نوع الشركة (مورد أو موزّع) يُحدَّد تلقائيًا: من لها خدمات أو موزّعون فهي مورد، ومن رُبطت بمورد فهي موزّع.', 'Vendor - distributor sheet: each row links a vendor to one of its distributors, by code or by name as in the Companies sheet. A company\'s type is set automatically: with services or distributors it is a vendor; linked to a vendor it is a distributor.'])],
        ['9', $L(['قبل الحفظ نعرض لك معاينة بكل إضافة وتعديل وصف مرفوض وسببه، ولا يُحفظ شيء إلا بعد تأكيدك.', 'Before saving we show a preview of every addition, change and rejected row with its reason, and nothing is saved until you confirm.'])],
        ['', ''],
        [$L(['الحالات المقبولة', 'Accepted statuses']), implode(' · ', array_map($L, array_values($stl)))],
        [$L(['تاريخ التصدير', 'Exported on']), fmt_date(gmdate('Y-m-d H:i:s') . ' UTC', 'Y-m-d H:i')],
    ];
    $sheets = [
        ['name' => $L($def['c']['name']), 'cols' => $cols('c'), 'rows' => $cRows, 'filter' => true, 'valid' => $valid],
        ['name' => $L($def['p']['name']), 'cols' => $cols('p'), 'rows' => $pRows, 'filter' => true],
        ['name' => $L($def['l']['name']), 'cols' => $cols('l'), 'rows' => $lRows, 'filter' => true],
        ['name' => $L(['قائمة الخدمات', 'Services list']), 'cols' => [[$L(['النطاق', 'Scope']), 30, 1, ''], [$L(['الخدمة', 'Service']), 50, 1, '']], 'rows' => $sRows, 'filter' => true],
        ['name' => $L(['تعليمات', 'Instructions']), 'cols' => [['', 22, 0, ''], ['', 120, 0, '']], 'rows' => $help, 'plain' => true],
    ];
    return [vxl_xlsx($sheets, !(function_exists('lang') && lang() === 'en')), count($cRows), count($pRows), count($lRows)];
}

/* ============================== الاستيراد ============================== */

/** نوع الورقة من عناوينها: c شركات، p أشخاص، l روابط، أو '' (ورقة مرجعية تُتجاهل) */
function vxl_kind(array $head): string
{
    $h = array_map(function ($s) { return vxl_key((string)$s, true); }, $head);
    $has = function (array $labels) use ($h) { foreach ($labels as $l) if (in_array(vxl_key($l, true), $h, true)) return true; return false; };
    if ($has(['كود الشخص', 'اسم الشخص', 'person code', 'person name', 'المسمى الوظيفي', 'job title', 'اسم جهة الاتصال', 'contact name', 'الشخص', 'person', 'جهة الاتصال', 'contact person', 'contact'])) return 'p';
    if ($has(['كود الموزّع', 'اسم الموزّع', 'distributor code', 'distributor name', 'الموزع', 'distributor']) && $has(['كود المورد', 'اسم المورد', 'vendor code', 'vendor name', 'المورد', 'vendor'])) return 'l';
    // ورقة جهّزها المستخدم: عمود للشركة ومعه عمود لاسم الشخص أو مسمّاه
    if ($has(['اسم الشركة', 'company name', 'الشركة', 'company', 'اسم المورد', 'vendor name', 'المورد', 'vendor']) && $has(['الاسم', 'name', 'الاسم الكامل', 'full name', 'المسمى', 'الوظيفة', 'position', 'title', 'لينكدإن', 'لينكدان', 'linkedin'])) return 'p';
    if ($has(['اسم الشركة', 'company name', 'الدومين', 'domain', 'الشركة', 'company', 'اسم المورد', 'vendor name', 'المورد', 'vendor', 'الموقع', 'website'])) return 'c';
    return '';
}

/** خريطة العمود => المفتاح لورقة من نوع معيّن */
function vxl_map(array $head, string $kind): array
{
    $def = vxl_def()[$kind]['cols']; $ali = vxl_alias()[$kind]; $lab = [];
    foreach ($def as $key => $c) { foreach ([$c[0], $c[1]] as $l) { $k = vxl_key($l, true); if (!isset($lab[$k])) $lab[$k] = $key; } }
    foreach ($ali as $key => $ls) foreach ($ls as $l) { $k = vxl_key($l, true); if (!isset($lab[$k])) $lab[$k] = $key; }
    $map = []; foreach ($head as $i => $hd) { $k = vxl_key((string)$hd, true); if ($k !== '' && isset($lab[$k]) && !in_array($lab[$k], $map, true)) $map[$i] = $lab[$k]; }
    return $map;
}

/**
 * خطة الاستيراد: تقرأ الملف وتقارنه بما في مساحة العمل دون أن تحفظ شيئًا.
 * تعيد: co / pe / li (العمليات)، rej (المرفوض)، sum (الأعداد)، sig (بصمة التغييرات).
 */
function vxl_plan(int $wid, string $path): array
{
    try { $sheets = xlsx_sheets($path, 20001, true); } catch (Throwable $e) { return ['ok' => false, 'error' => $e->getMessage()]; }
    // القارئ يتوقف عند هذا العدد: نرفض الملف بدل أن نتجاهل بقيته دون علم المستخدم
    if (array_sum(array_map(function ($s) { return count($s['rows']); }, $sheets)) > 20000) return ['ok' => false, 'error' => vxl_l(['في الملف أكثر من 20,000 صف. قسّمه إلى ملفات أصغر.', 'The file has more than 20,000 rows. Split it into smaller files.'])];
    $def = vxl_def(); $T = 'vxl_l';
    $F = ['name' => ['اسم الشركة', 'Company name'], 'domain' => ['الدومين', 'Domain'], 'email' => ['الإيميل', 'Email'], 'phone' => ['الهاتف', 'Phone'], 'country' => ['الدولة', 'Country'], 'city' => ['المدينة', 'City'], 'status' => ['الحالة', 'Status'], 'rating' => ['التقييم', 'Rating'], 'services' => ['الخدمات', 'Services'], 'notes' => ['ملاحظات', 'Notes'], 'pname' => ['الاسم', 'Name'], 'title' => ['المسمى الوظيفي', 'Job title'], 'linkedin' => ['لينكدإن', 'LinkedIn']];

    // ما في مساحة العمل الآن
    $V = []; $byDom = []; $byName = []; $known = [];
    $q = db()->prepare('SELECT * FROM vendors WHERE workspace_id = ? ORDER BY id'); $q->execute([$wid]);
    foreach ($q->fetchAll() as $v) {
        $id = (int)$v['id']; $V[$id] = $v;
        $d = strtolower(trim((string)$v['domain'])); if ($d !== '' && !isset($byDom[$d])) $byDom[$d] = $id;
        $k = vxl_key((string)$v['name']); if ($k !== '' && !isset($byName[$k])) $byName[$k] = $id;
    }
    foreach (vxl_kb_services($wid) as [, $n]) $known[mb_strtolower($n, 'UTF-8')] = $n;
    $kbKnown = $known;
    foreach ($V as $v) foreach (vendors_svc_names($v['services']) as $n) { $k = mb_strtolower($n, 'UTF-8'); if (!isset($known[$k])) $known[$k] = $n; }
    $P = []; $PV = []; $LK = [];
    if ($V) {
        $in = implode(',', array_keys($V));
        foreach (db()->query("SELECT * FROM vendor_contacts WHERE vendor_id IN ($in) ORDER BY id")->fetchAll() as $p) { $P[(int)$p['id']] = $p; $PV[(int)$p['vendor_id']][] = (int)$p['id']; }
        foreach (db()->query("SELECT vendor_id, dist_id FROM vendor_links WHERE vendor_id IN ($in)")->fetchAll() as $l) $LK[(int)$l['vendor_id'] . ':' . (int)$l['dist_id']] = true;
    }
    $stMap = []; foreach (vxl_status() as $k => $ls) { $stMap[$k] = $k; foreach ($ls as $l) $stMap[vxl_key($l)] = $k; } $stMap += ['فعال' => 'active', 'نشط' => 'active', 'active' => 'active', 'عميل' => 'active', 'موقوف' => 'paused', 'inactive' => 'paused'];

    $co = []; $pe = []; $li = []; $rej = []; $found = [];
    // بدايات أسماء الشركات المسجّلة (كلمة كلمة) للتنبيه إلى الاسم القريب دون المرور على كل الشركات لكل صف
    $heads = []; $wordHeads = function (string $k): array { $o = []; $x = ''; foreach (explode(' ', $k) as $w) { $x .= ($x === '' ? '' : ' ') . $w; if (mb_strlen($x) >= 4) $o[] = $x; } return $o; };
    foreach ($byName as $ek => $eid) foreach ($wordHeads((string)$ek) as $x) if (!isset($heads[$x])) $heads[$x] = $eid;
    $seenV = []; $newDom = []; $newName = []; $fileName = []; $domClaim = []; $nNew = 0;
    $rejAdd = function (string $kind, int $row, string $name, string $why) use (&$rej, $def, $T) { $rej[] = ['k' => $kind, 'sheet' => $T($def[$kind]['name']), 'row' => $row, 'name' => mb_substr($name, 0, 120), 'why' => $why]; };
    $cut = function ($v, int $n = 140) { $v = (string)$v; return mb_strlen($v) > $n ? mb_substr($v, 0, $n) . '…' : $v; };

    // نقسّم الأوراق حسب نوعها
    $byKind = ['c' => [], 'p' => [], 'l' => []]; $flat = [];
    foreach ($sheets as $sh) {
        $rows = $sh['rows']; if (!$rows) continue; $hr = null; $kind = ''; $i = 0;
        foreach ($rows as $rn => $cells) { $kind = vxl_kind($cells); if ($kind !== '') { $hr = $rn; break; } if (++$i >= 5) break; } // صف العناوين قد يسبقه عنوان أو سطر فارغ
        if ($kind === '') continue; $head = $rows[$hr]; $map = vxl_map($head, $kind); $found[$kind] = true;
        $mapC = $kind === 'p' ? array_intersect(vxl_map($head, 'c'), ['domain', 'country', 'city', 'services', 'status', 'rating']) : []; // أعمدة الشركة داخل ورقة الأشخاص
        foreach ($rows as $rn => $cells) {
            if ($rn <= $hr) continue; $r = []; foreach ($map as $i => $key) $r[$key] = vxl_cmp(vxl_digits_keep((string)($cells[$i] ?? ''), $key)); $byKind[$kind][] = [$rn, $r, array_flip(array_values($map))];
            if ($kind === 'p' && ($r['company'] ?? '') !== '' && ($r['ccode'] ?? '') === '') { $x = ['name' => $r['company']]; foreach ($mapC as $i => $key) $x[$key] = vxl_cmp(vxl_digits_keep((string)($cells[$i] ?? ''), $key)); $flat[] = [$rn, $x]; }
        }
    }
    // ملف مسطّح (ورقة أشخاص بلا ورقة شركات): الشركة غير الموجودة في النظام تُنشأ من الورقة نفسها، والموجودة لا تُمسّ
    if (!isset($found['c']) && $flat) {
        $syn = [];
        foreach ($flat as [$rn, $x]) {
            $k = vxl_key($x['name']); if ($k === '' || isset($byName[$k])) continue;
            if (isset($syn[$k])) { foreach ($x as $f => $v) if ($v !== '' && ($syn[$k][1][$f] ?? '') === '') $syn[$k][1][$f] = $v; continue; }
            [$d, $ok] = vxl_domain($x['name']); $asDom = $ok && $d !== '' && !preg_match('/\s/u', $x['name']);
            if ($asDom && isset($byDom[$d])) continue; // كُتب الدومين مكان الاسم وهو موجود
            [$d2, $ok2] = vxl_domain((string)($x['domain'] ?? ''));
            if ($ok2 && $d2 !== '' && isset($byDom[$d2])) { $fileName[$k] = $byDom[$d2]; continue; } // موجودة بدومينها تحت اسم آخر
            if ($asDom) { if (($x['domain'] ?? '') === '') $x['domain'] = $d; $x['name'] = ''; }
            $syn[$k] = [$rn, $x];
        }
        foreach ($syn as [$rn, $x]) $byKind['c'][] = [$rn, $x, array_fill_keys(array_keys($x), 0)];
    }
    if (!$found) return ['ok' => false, 'error' => $T(['لم نجد في الملف ورقة للشركات أو الأشخاص. استخدم الملف الذي نزّلته من هنا، أو اجعل الصف الأول عناوين مثل: اسم الشركة، الدومين.', 'We could not find a Companies or People sheet in the file. Use the file you downloaded here, or make the first row headers such as: Company name, Domain.'])];

    /* ---------- الشركات ---------- */
    foreach ($byKind['c'] as [$rn, $r, $has]) {
        $g = function (string $k) use ($r) { return (string)($r[$k] ?? ''); };
        $name = mb_substr($g('name'), 0, 190); if ($name === '-') $name = '';
        $rawDom = $g('domain'); $clearDom = $rawDom === '-'; [$dom, $domOk] = vxl_domain($clearDom ? '' : $rawDom); if (strlen($dom) > 190) $domOk = false;
        $label = $name !== '' ? $name : ($dom !== '' ? $dom : $g('code'));
        if ($name === '' && $dom === '' && !preg_match('/^v-?\d+$/i', $g('code'))) { if (trim(implode('', $r)) !== '') $rejAdd('c', $rn, $label, $T(['اكتب اسم الشركة أو دومينها على الأقل.', 'Enter the company name or its domain at least.'])); continue; }
        // المطابقة: الكود، ثم الدومين، ثم الاسم
        $id = 0; $how = ''; $note = '';
        if (preg_match('/^v-?(\d+)$/i', $g('code'), $m)) { if (isset($V[(int)$m[1]])) { $id = (int)$m[1]; $how = 'code'; } else $note = sprintf($T(['الكود %s غير موجود في هذه المساحة', 'Code %s was not found in this workspace']), strtoupper($g('code'))); }
        elseif ($g('code') !== '') $note = sprintf($T(['الكود «%s» ليس بصيغة V-رقم فتجاهلناه', 'Code "%s" is not in the V-number format, so it was ignored']), $cut($g('code'), 30));
        if (!$id && $dom !== '' && isset($byDom[$dom])) { $id = $byDom[$dom]; $how = 'domain'; }
        if (!$id && $name !== '' && isset($byName[vxl_key($name)])) { $id = $byName[vxl_key($name)]; $how = 'name'; }
        if ($id && isset($seenV[$id])) { $rejAdd('c', $rn, $label, sprintf($T(['مكرر في الملف: يطابق الشركة نفسها في الصف %d.', 'Duplicate in the file: it matches the same company as row %d.']), $seenV[$id])); continue; }
        if (!$id) { $dupRow = ($dom !== '' && isset($newDom[$dom])) ? $newDom[$dom][1] : (($name !== '' && isset($newName[vxl_key($name)])) ? $newName[vxl_key($name)][1] : 0);
            if ($dupRow) { $rejAdd('c', $rn, $label, sprintf($T(['مكرر في الملف: يطابق الشركة الجديدة في الصف %d.', 'Duplicate in the file: it matches the new company in row %d.']), $dupRow)); continue; } }
        // القيم. ما بقي في الملف كما هو مخزَّن لا يُفحص ولا يُعدّ تغييرًا، حتى لو كان المخزَّن خارج القواعد الحالية
        $bad = ''; $set = []; $ch = [];
        $old = $id ? $V[$id] : null;
        $domSame = $old && !$clearDom && $rawDom !== '' && strcasecmp($rawDom, vxl_cmp($old['domain'])) === 0;
        if (!$domOk && !$domSame) { $rejAdd('c', $rn, $label, $T(['الدومين غير صحيح. اكتبه مثل company.com', 'The domain is not valid. Write it like company.com'])); continue; }
        $same = function (string $col, string $v) use ($old) { if (!$old) return false; $a = vxl_cmp($old[$col]); if ($col === 'phone') $a = vxl_digits($a); return $a === $v || (mb_strlen($a) > 32000 && mb_substr($a, 0, 32000) === $v); };
        $put = function (string $col, $new, $oldVal, array $lab, bool $ci = false) use (&$set, &$ch, $T, $cut) {
            $a = vxl_cmp($oldVal); $b = vxl_cmp($new); if ($ci ? mb_strtolower($a, 'UTF-8') === mb_strtolower($b, 'UTF-8') : $a === $b) return;
            $set[$col] = $new; $ch[] = ['f' => $T($lab), 'a' => $cut($a), 'b' => $cut($b)];
        };
        if ($name !== '') { if ($old) $put('name', $name, $old['name'], $F['name']); else $set['name'] = $name; }
        if ($clearDom) { if ($old) $put('domain', '', $old['domain'], $F['domain'], true); }
        elseif ($dom !== '' && !$domSame) {
            $own = $byDom[$dom] ?? 0; if (($own && $own !== $id) || (isset($domClaim[$dom]))) { $rejAdd('c', $rn, $label, sprintf($T(['الدومين %s مستخدم لشركة أخرى.', 'The domain %s is used by another company.']), $dom)); continue; }
            if ($old) $put('domain', $dom, $old['domain'], $F['domain'], true); else $set['domain'] = $dom;
        }
        foreach (['email' => 190, 'phone' => 40, 'country' => 80, 'city' => 80, 'notes' => 4000] as $col => $max) {
            if (!isset($has[$col])) continue; $v = $g($col); if ($v === '') continue;
            if ($v === '-') { if ($old) $put($col, '', $old[$col], $F[$col]); continue; }
            if ($same($col, $v)) continue;
            $v = mb_substr($v, 0, $max);
            if ($col === 'email') { $v = mb_strtolower($v, 'UTF-8'); if (!filter_var($v, FILTER_VALIDATE_EMAIL)) { $bad = sprintf($T(['الإيميل «%s» غير صحيح.', 'The email "%s" is not valid.']), $cut($v, 60)); break; } }
            if ($old) $put($col, $v, $old[$col], $F[$col], $col === 'email'); else $set[$col] = $v;
        }
        if ($bad === '' && isset($has['status']) && ($v = $g('status')) !== '' && $v !== '-') {
            $st = $stMap[vxl_key($v)] ?? null;
            if (!$st) $bad = sprintf($T(['الحالة «%s» غير معروفة. المقبول: %s.', 'The status "%s" is unknown. Accepted: %s.']), $cut($v, 40), implode($T(['، ', ', ']), array_map($T, array_values(vxl_status()))));
            elseif ($old) { if ($st !== (string)$old['status']) { $set['status'] = $st; $ch[] = ['f' => $T($F['status']), 'a' => $T(vxl_status()[$old['status']] ?? [$old['status'], $old['status']]), 'b' => $T(vxl_status()[$st])]; } }
            else $set['status'] = $st;
        }
        if ($bad === '' && isset($has['rating']) && ($v = $g('rating')) !== '') {
            if ($v === '-') $v = '0';
            if (!preg_match('/^[0-5]$/', $v)) $bad = $T(['التقييم رقم صحيح من 0 إلى 5.', 'The rating is a whole number from 0 to 5.']);
            elseif ($old) { if ((int)$v !== (int)$old['rating']) { $set['rating'] = (int)$v; $ch[] = ['f' => $T($F['rating']), 'a' => (string)(int)$old['rating'], 'b' => $v]; } }
            else $set['rating'] = (int)$v;
        }
        $newSvc = [];
        if ($bad === '' && isset($has['services']) && ($v = $g('services')) !== '') {
            $list = $v === '-' ? [] : vxl_svc_list($v, $known);
            $oldList = $old ? vxl_svc_list(implode(';', vendors_svc_names($old['services'])), $known) : [];
            $lk = function (array $a) { $o = []; foreach ($a as $x) $o[mb_strtolower($x, 'UTF-8')] = $x; return $o; };
            $A = $lk($oldList); $B = $lk($list); $add = array_values(array_diff_key($B, $A)); $del = array_values(array_diff_key($A, $B));
            if (!$old || $add || $del) { $set['services'] = json_encode(array_values($list), JSON_UNESCAPED_UNICODE); if ($old) $ch[] = ['f' => $T($F['services']), 'add' => $add, 'del' => $del]; }
            foreach ($old ? $add : $list as $s) if (!isset($kbKnown[mb_strtolower($s, 'UTF-8')])) $newSvc[] = $s; // الجديد على الشركة فقط
        }
        if ($bad !== '') { $rejAdd('c', $rn, $label, $bad); continue; }
        if ($id) {
            $seenV[$id] = $rn; $ref = $id; if (isset($set['domain']) && $set['domain'] !== '') $domClaim[$set['domain']] = $rn;
            $fileName[vxl_key($name !== '' ? $name : (string)$old['name'])] = $id;
            $co[] = ['ref' => $ref, 'id' => $id, 'op' => $set ? 'upd' : 'same', 'set' => $set, 'ch' => $ch, 'row' => $rn, 'name' => $name !== '' ? $name : (string)$old['name'], 'sub' => (string)($set['domain'] ?? $old['domain']), 'how' => $how, 'note' => $how !== 'code' && $note !== '' ? $note : '', 'nsvc' => $newSvc];
        } else {
            if ($name === '') { $name = ucfirst((string)preg_replace('~\..*$~', '', $dom)); $set['name'] = $name; }
            $ref = 'n' . (++$nNew); if ($dom !== '') { $newDom[$dom] = [$ref, $rn]; $domClaim[$dom] = $rn; } $newName[vxl_key($name)] = [$ref, $rn];
            $nk = vxl_key($name); if (mb_strlen($nk) >= 4) { $eid = $heads[$nk] ?? 0; if (!$eid) foreach ($wordHeads($nk) as $x) if (isset($byName[$x])) { $eid = $byName[$x]; break; }
                if ($eid) $note = trim($note . ($note !== '' ? ' · ' : '') . sprintf($T(['في النظام اسم قريب: %1$s (%2$s). إن كانت الشركة نفسها فاكتب كودها في الصف.', 'A similar name exists: %1$s (%2$s). If it is the same company, put its code in the row.']), (string)$V[$eid]['name'], 'V-' . $eid)); }
            $set += ['domain' => '', 'email' => '', 'phone' => '', 'country' => '', 'city' => '', 'notes' => '', 'status' => 'potential', 'rating' => 0, 'services' => '[]'];
            $co[] = ['ref' => $ref, 'id' => 0, 'op' => 'new', 'set' => $set, 'ch' => [], 'row' => $rn, 'name' => $name, 'sub' => $dom, 'how' => '', 'note' => $note, 'nsvc' => $newSvc];
        }
    }

    // البحث عن شركة بالكود أو الدومين أو الاسم (في الملف ثم في النظام). يعيد رقمها، أو مرجع شركة جديدة، أو null
    $find = function (string $code, string $text) use ($V, $byDom, $byName, $newDom, $newName, $fileName) {
        if (preg_match('/^v-?(\d+)$/i', trim($code), $m) && isset($V[(int)$m[1]])) return (int)$m[1];
        $text = trim($text); if ($text === '') return null;
        if (preg_match('/^v-?(\d+)$/i', $text, $m) && isset($V[(int)$m[1]])) return (int)$m[1];
        $k = vxl_key($text);
        if (isset($fileName[$k])) return $fileName[$k];
        if (isset($newName[$k])) return $newName[$k][0];
        if (isset($byName[$k])) return $byName[$k];
        [$d, $ok] = vxl_domain($text); if ($ok && $d !== '') { if (isset($byDom[$d])) return $byDom[$d]; if (isset($newDom[$d])) return $newDom[$d][0]; }
        return null;
    };
    $refName = []; foreach ($co as $c) if (!is_int($c['ref'])) $refName[$c['ref']] = (string)$c['name'];
    $coName = function ($ref) use ($V, $refName) { return is_int($ref) ? (string)($V[$ref]['name'] ?? '') : ($refName[$ref] ?? ''); };
    $samePhone = function (string $a, string $b) { $a = ltrim(preg_replace('/\D+/', '', vxl_digits($a)), '0'); $b = ltrim(preg_replace('/\D+/', '', vxl_digits($b)), '0'); if ($a === '' || $b === '') return false; return $a === $b || (strlen($a) >= 9 && strlen($b) >= 9 && substr($a, -9) === substr($b, -9)); };

    /* ---------- الأشخاص ---------- */
    $seenP = []; $newP = [];
    foreach ($byKind['p'] as [$rn, $r, $has]) {
        $g = function (string $k) use ($r) { return (string)($r[$k] ?? ''); };
        if (trim(implode('', $r)) === '') continue;
        $nm = mb_substr($g('name'), 0, 160); if ($nm === '-') $nm = '';
        $em = $g('email'); $ph = $g('phone'); $label = $nm !== '' ? $nm : ($em !== '' && $em !== '-' ? $em : ($ph !== '-' ? $ph : ''));
        $emBad = false; if ($em !== '' && $em !== '-') { $em = mb_strtolower(mb_substr($em, 0, 190), 'UTF-8'); $emBad = !filter_var($em, FILTER_VALIDATE_EMAIL); }
        if ($ph !== '' && $ph !== '-') $ph = mb_substr($ph, 0, 40);
        $cref = $find($g('ccode'), $g('company'));
        $pid = 0; if (preg_match('/^p-?(\d+)$/i', $g('pcode'), $m) && isset($P[(int)$m[1]])) $pid = (int)$m[1];
        if ($pid) {
            $own = (int)$P[$pid]['vendor_id'];
            if ($cref !== null && $cref !== $own) { $rejAdd('p', $rn, $label, sprintf($T(['هذا الشخص مسجّل في شركة أخرى (%s). انقله من الصفحة نفسها.', 'This person belongs to another company (%s). Move them from the page itself.']), (string)$V[$own]['name'])); continue; }
            $cref = $own;
        } else {
            if ($cref === null) { $rejAdd('p', $rn, $label, ($g('ccode') === '' && $g('company') === '') ? $T(['اكتب كود الشركة أو اسمها.', 'Enter the company code or its name.']) : sprintf($T(['الشركة «%s» غير موجودة في النظام ولا في ورقة الشركات.', 'The company "%s" is not in the system or in the Companies sheet.']), $cut($g('company') !== '' ? $g('company') : $g('ccode'), 60))); continue; }
            if (is_int($cref)) foreach (['email', 'phone', 'name'] as $by) {
                foreach ($PV[$cref] ?? [] as $x) {
                    $o = $P[$x];
                    if ($by === 'email' && $em !== '' && $em !== '-' && mb_strtolower(trim((string)$o['email']), 'UTF-8') === $em) { $pid = $x; break 2; }
                    if ($by === 'phone' && $ph !== '' && $ph !== '-' && $samePhone($ph, (string)$o['phone'])) { $pid = $x; break 2; }
                    if ($by === 'name' && $nm !== '' && vxl_key($nm) === vxl_key((string)$o['name'])) { $pid = $x; break 2; }
                }
            }
        }
        if ($emBad && !($pid && mb_strtolower(trim((string)$P[$pid]['email']), 'UTF-8') === $em)) { $rejAdd('p', $rn, $label, sprintf($T(['الإيميل «%s» غير صحيح.', 'The email "%s" is not valid.']), $cut($em, 60))); continue; } // المخزَّن كما هو لا يُرفض
        if ($pid && isset($seenP[$pid])) { $rejAdd('p', $rn, $label, sprintf($T(['مكرر في الملف: يطابق الشخص نفسه في الصف %d.', 'Duplicate in the file: it matches the same person as row %d.']), $seenP[$pid])); continue; }
        $set = []; $ch = []; $old = $pid ? $P[$pid] : null; $lk = $g('linkedin');
        if ($lk !== '' && $lk !== '-' && vendors_linkedin_in($lk) === null && !($old && vxl_cmp($old['linkedin']) === $lk)) { $rejAdd('p', $rn, $label, $T(['اكتب رابط LinkedIn كاملًا، مثل linkedin.com/in/name', 'Enter the full LinkedIn link, such as linkedin.com/in/name'])); continue; }
        $put = function (string $col, $new, $oldVal, array $lab, bool $ci = false) use (&$set, &$ch, $T, $cut) {
            $a = vxl_cmp($oldVal); $b = vxl_cmp($new); if ($a === '-' && $col === 'name') $a = ''; if ($ci ? mb_strtolower($a, 'UTF-8') === mb_strtolower($b, 'UTF-8') : $a === $b) return;
            $set[$col] = $new; $ch[] = ['f' => $T($lab), 'a' => $cut($a), 'b' => $cut($b)];
        };
        $vals = ['name' => $nm, 'title' => mb_substr($g('title'), 0, 160), 'email' => $em, 'phone' => $ph, 'linkedin' => $lk === '-' || ($old && vxl_cmp($old['linkedin']) === $lk) ? $lk : (string)(vendors_linkedin_in($lk) ?? mb_substr($lk, 0, 255)), 'notes' => mb_substr($g('notes'), 0, 1000)];
        $labs = ['name' => $F['pname'], 'title' => $F['title'], 'email' => $F['email'], 'phone' => $F['phone'], 'linkedin' => $F['linkedin'], 'notes' => $F['notes']];
        foreach ($vals as $col => $v) {
            if ($v === '') continue;
            if ($v === '-') { if ($old && $col !== 'name') $put($col, '', $old[$col], $labs[$col]); continue; }
            if ($old && $col === 'phone' && vxl_digits(vxl_cmp($old['phone'])) === $v) continue; // أرقام عربية مخزَّنة ليست تغييرًا
            if ($old) $put($col, $v, $old[$col], $labs[$col], $col === 'email'); else $set[$col] = $v;
        }
        $fe = array_key_exists('email', $set) ? $set['email'] : ($old['email'] ?? ''); $fp = array_key_exists('phone', $set) ? $set['phone'] : ($old['phone'] ?? '');
        if (trim((string)$fe) === '' && trim((string)$fp) === '') { $rejAdd('p', $rn, $label !== '' ? $label : $coName($cref), $T(['أضف إيميل الشخص أو رقمه.', 'Add the person\'s email or number.'])); continue; }
        if ($pid) { $seenP[$pid] = $rn; $pe[] = ['id' => $pid, 'co' => $cref, 'op' => $set ? 'upd' : 'same', 'set' => $set, 'ch' => $ch, 'row' => $rn, 'name' => $nm !== '' ? $nm : (trim((string)$old['name']) === '-' ? (string)($old['email'] ?: $old['phone']) : (string)$old['name']), 'sub' => $coName($cref)]; }
        else {
            if ($em === '-') $em = ''; if ($ph === '-') $ph = '';
            $dk = (is_int($cref) ? 'e' . $cref : $cref) . '|'; $dup = 0;
            foreach ($newP[$dk] ?? [] as $x) { if (($em !== '' && $x[0] === $em) || ($ph !== '' && $x[1] !== '' && $samePhone($ph, $x[1])) || ($nm !== '' && $x[2] === vxl_key($nm) && $em === '' && $ph === '')) { $dup = $x[3]; break; } }
            if ($dup) { $rejAdd('p', $rn, $label, sprintf($T(['مكرر في الملف: يطابق الشخص الجديد في الصف %d.', 'Duplicate in the file: it matches the new person in row %d.']), $dup)); continue; }
            $newP[$dk][] = [$em, $ph, vxl_key($nm), $rn];
            $set += ['name' => '', 'title' => '', 'email' => '', 'phone' => '', 'linkedin' => '', 'notes' => ''];
            $pe[] = ['id' => 0, 'co' => $cref, 'op' => 'new', 'set' => $set, 'ch' => [], 'row' => $rn, 'name' => $nm !== '' ? $nm : ($em !== '' ? $em : $ph), 'sub' => $coName($cref)];
        }
    }

    /* ---------- روابط المورد بالموزّع ---------- */
    $seenL = [];
    foreach ($byKind['l'] as [$rn, $r, $has]) {
        $g = function (string $k) use ($r) { return (string)($r[$k] ?? ''); };
        if (trim(implode('', $r)) === '') continue;
        $label = trim(($g('vendor') !== '' ? $g('vendor') : $g('vcode')) . ' ← ' . ($g('dist') !== '' ? $g('dist') : $g('dcode')));
        $a = $find($g('vcode'), $g('vendor')); $b = $find($g('dcode'), $g('dist'));
        if ($a === null || $b === null) { $miss = $a === null ? ($g('vendor') !== '' ? $g('vendor') : $g('vcode')) : ($g('dist') !== '' ? $g('dist') : $g('dcode')); $rejAdd('l', $rn, $label, $miss === '' ? $T(['اكتب المورد والموزّع (بالكود أو الاسم).', 'Enter both the vendor and the distributor (by code or name).']) : sprintf($T(['الشركة «%s» غير موجودة في النظام ولا في ورقة الشركات.', 'The company "%s" is not in the system or in the Companies sheet.']), $cut($miss, 60))); continue; }
        if ($a === $b) { $rejAdd('l', $rn, $label, $T(['لا يمكن ربط الشركة بنفسها.', 'A company cannot be linked to itself.'])); continue; }
        $k = (is_int($a) ? $a : $a) . ':' . (is_int($b) ? $b : $b); if (isset($seenL[$k])) continue; $seenL[$k] = true;
        $exists = is_int($a) && is_int($b) && isset($LK[$a . ':' . $b]);
        $li[] = ['v' => $a, 'd' => $b, 'op' => $exists ? 'same' : 'new', 'row' => $rn, 'name' => $coName($a), 'sub' => $coName($b)];
    }

    $cnt = function (array $a, string $op) { return count(array_filter($a, function ($x) use ($op) { return $x['op'] === $op; })); };
    $sum = ['c' => ['new' => $cnt($co, 'new'), 'upd' => $cnt($co, 'upd'), 'same' => $cnt($co, 'same')], 'p' => ['new' => $cnt($pe, 'new'), 'upd' => $cnt($pe, 'upd'), 'same' => $cnt($pe, 'same')], 'l' => ['new' => $cnt($li, 'new'), 'same' => $cnt($li, 'same')], 'rej' => count($rej)];
    // البصمة تشمل حالة السجل قبل التعديل: إن غيّره أحد بين المعاينة والحفظ أُعيدت المعاينة بدل الكتابة فوقه
    $was = function (?array $row, array $cols) { if (!$row) return ''; $o = []; foreach ($cols as $k) $o[] = (string)($row[$k] ?? ''); return sha1(implode("\x1f", $o)); };
    $ops = [];
    foreach ($co as $c) if ($c['op'] !== 'same') $ops[] = ['c', $c['ref'], $c['set'], $c['id'] ? $was($V[$c['id']] ?? null, ['name', 'domain', 'email', 'phone', 'country', 'city', 'status', 'rating', 'services', 'notes']) : ''];
    foreach ($pe as $p) if ($p['op'] !== 'same') $ops[] = ['p', $p['id'], $p['co'], $p['set'], $p['id'] ? $was($P[$p['id']] ?? null, ['vendor_id', 'name', 'title', 'email', 'phone', 'linkedin', 'notes']) : ''];
    foreach ($li as $l) if ($l['op'] === 'new') $ops[] = ['l', $l['v'], $l['d']];
    return ['ok' => true, 'co' => $co, 'pe' => $pe, 'li' => $li, 'rej' => $rej, 'sum' => $sum, 'found' => array_keys($found), 'sig' => sha1(json_encode($ops, JSON_UNESCAPED_UNICODE)), 'total' => $sum['c']['new'] + $sum['c']['upd'] + $sum['p']['new'] + $sum['p']['upd'] + $sum['l']['new']];
}

/** الأرقام العربية تتحول إلى لاتينية في خانات الأكواد والتقييم والهاتف فقط */
function vxl_digits_keep(string $v, string $key): string
{
    return in_array($key, ['code', 'pcode', 'ccode', 'vcode', 'dcode', 'rating', 'phone'], true) ? vxl_digits($v) : $v;
}

/** ما يُرسل إلى المتصفح من الخطة (المعاينة) */
function vxl_public(array $plan, int $cap = 400): array
{
    $T = 'vxl_l'; $items = ['c' => [], 'p' => [], 'l' => []]; $more = ['c' => 0, 'p' => 0, 'l' => 0];
    $howL = ['domain' => ['طابقناها بالدومين', 'Matched by domain'], 'name' => ['طابقناها بالاسم', 'Matched by name']];
    foreach ([['c', $plan['co']], ['p', $plan['pe']], ['l', $plan['li']]] as [$k, $list]) {
        foreach ($list as $x) {
            if ($x['op'] === 'same') continue; if (count($items[$k]) >= $cap) { $more[$k]++; continue; }
            $it = ['op' => $x['op'], 'name' => (string)$x['name'], 'sub' => (string)($x['sub'] ?? ''), 'row' => (int)$x['row'], 'ch' => $x['ch'] ?? []];
            if ($k === 'c') {
                $notes = []; if (!empty($x['how']) && isset($howL[$x['how']])) $notes[] = $T($howL[$x['how']]); if (!empty($x['note'])) $notes[] = $x['note'];
                if (!empty($x['nsvc'])) $notes[] = sprintf($T(['خدمات ليست في قاعدة المعرفة: %s', 'Services not in the knowledge base: %s']), implode($T(['، ', ', ']), array_slice($x['nsvc'], 0, 6)) . (count($x['nsvc']) > 6 ? '…' : ''));
                $it['note'] = implode(' · ', $notes);
                if ($x['op'] === 'new') { $s = $x['set']; $it['facts'] = array_values(array_filter([(string)($s['email'] ?? ''), (string)($s['phone'] ?? ''), trim(($s['city'] ?? '') . ' ' . ($s['country'] ?? '')), implode($T(['، ', ', ']), array_slice((array)json_decode((string)($s['services'] ?? '[]'), true), 0, 5))])); }
            }
            if ($k === 'p' && $x['op'] === 'new') { $s = $x['set']; $it['facts'] = array_values(array_filter([(string)($s['title'] ?? ''), (string)($s['email'] ?? ''), (string)($s['phone'] ?? '')])); }
            $items[$k][] = $it;
        }
    }
    return ['ok' => true, 'sum' => $plan['sum'], 'total' => $plan['total'], 'sig' => $plan['sig'], 'items' => $items, 'more' => $more, 'rej' => array_slice($plan['rej'], 0, $cap), 'rejMore' => max(0, count($plan['rej']) - $cap), 'found' => $plan['found']];
}

/** تنفيذ الخطة دفعة واحدة: إمّا أن يُحفظ كل شيء أو لا يُحفظ شيء */
function vxl_apply(int $wid, array $plan): array
{
    $pdo = db(); $uid = (int)(current_user()['id'] ?? 0) ?: null; $ids = []; $touch = [];
    $cCols = ['name', 'domain', 'email', 'phone', 'country', 'city', 'status', 'rating', 'services', 'notes']; $pCols = ['name', 'title', 'email', 'phone', 'linkedin', 'notes'];
    $nul = function ($v) { return ($v === '' || $v === null) ? null : $v; };
    $pdo->beginTransaction();
    try {
        foreach ($plan['co'] as $c) {
            $s = array_intersect_key($c['set'], array_flip($cCols));
            if ($c['op'] === 'new') {
                $pdo->prepare('INSERT INTO vendors (workspace_id, name, domain, country, city, services, status, rating, notes, email, phone, created_by, is_dist, is_vendor) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0)')
                    ->execute([$wid, (string)$s['name'], $nul($s['domain'] ?? ''), $nul($s['country'] ?? ''), $nul($s['city'] ?? ''), (string)($s['services'] ?? '[]'), (string)($s['status'] ?? 'potential'), (int)($s['rating'] ?? 0), $nul($s['notes'] ?? ''), $nul($s['email'] ?? ''), $nul($s['phone'] ?? ''), $uid]);
                $ids[$c['ref']] = (int)$pdo->lastInsertId(); $touch[] = $ids[$c['ref']];
            } elseif ($c['op'] === 'upd' && $s) {
                $sql = []; $args = [];
                foreach ($s as $col => $v) { $sql[] = "$col = ?"; $args[] = in_array($col, ['name', 'status', 'services'], true) ? (string)$v : ($col === 'rating' ? (int)$v : $nul($v)); }
                $args[] = (int)$c['id']; $args[] = $wid;
                $pdo->prepare('UPDATE vendors SET ' . implode(', ', $sql) . ' WHERE id = ? AND workspace_id = ?')->execute($args); $touch[] = (int)$c['id'];
            }
        }
        $rid = function ($ref) use (&$ids) { return is_int($ref) ? $ref : (int)($ids[$ref] ?? 0); };
        foreach ($plan['pe'] as $p) {
            $s = array_intersect_key($p['set'], array_flip($pCols)); $vid = $rid($p['co']); if (!$vid) continue;
            if ($p['op'] === 'new') {
                $pdo->prepare('INSERT INTO vendor_contacts (vendor_id, workspace_id, name, title, email, phone, linkedin, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                    ->execute([$vid, $wid, (string)($s['name'] ?? ''), $nul($s['title'] ?? ''), $nul($s['email'] ?? ''), $nul($s['phone'] ?? ''), $nul($s['linkedin'] ?? ''), $nul($s['notes'] ?? '')]);
            } elseif ($p['op'] === 'upd' && $s) {
                $sql = []; $args = [];
                foreach ($s as $col => $v) { $sql[] = "$col = ?"; $args[] = $col === 'name' ? (string)$v : $nul($v); }
                $args[] = (int)$p['id']; $args[] = $vid;
                $pdo->prepare('UPDATE vendor_contacts SET ' . implode(', ', $sql) . ' WHERE id = ? AND vendor_id = ?')->execute($args);
            }
        }
        foreach ($plan['li'] as $l) {
            if ($l['op'] !== 'new') continue; $a = $rid($l['v']); $b = $rid($l['d']); if (!$a || !$b || $a === $b) continue;
            $pdo->prepare('INSERT IGNORE INTO vendor_links (vendor_id, dist_id) VALUES (?, ?)')->execute([$a, $b]); $touch[] = $a; $touch[] = $b;
        }
        foreach (array_unique($touch) as $id) vendors_roles_sync((int)$id); // داخل المعاملة: فشلها بعد الحفظ كان يقول «لم يُحفظ شيء»
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    return $plan['sum'];
}
