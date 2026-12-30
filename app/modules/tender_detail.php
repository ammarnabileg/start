<?php
/**
 * تفاصيل المنافسة الموسّعة ودرجة ملاءمتها للشركة.
 * - الحقائق (x) محايدة وتُحفظ مع المنافسة في tenders.detail لأنها واحدة لكل الشركات.
 * - الملاءمة وأسبابها خاصة بكل شركة: تُحسب وقت الطلب من إعداداتها ولا تُحفظ مع المنافسة أبدًا.
 * - لا يُستدعى الذكاء الاصطناعي هنا: النسبتان محسوبتان من بيانات فعلية.
 */
const TDX_V = 2;

/** طلبات متوازية بسقف زمني واحد: [المفتاح => النص أو null عند الفشل] */
function tdx_multi(array $urls, int $cap = 14, array $post = []): array
{
    $mh = curl_multi_init(); $hs = []; $out = [];
    foreach ($urls as $k => $u) {
        $ch = net_curl_init($u); $h = ['User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0.0.0 Safari/537.36', 'Accept-Language: ar,en;q=0.8', 'X-Requested-With: XMLHttpRequest'];
        $o = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $cap, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_FOLLOWLOCATION => true];
        if (isset($post[$k])) { $o[CURLOPT_POST] = true; $o[CURLOPT_POSTFIELDS] = $post[$k]; $h[] = 'Content-Type: application/json; charset=utf-8'; }
        curl_setopt_array($ch, $o + [CURLOPT_HTTPHEADER => $h]); curl_multi_add_handle($mh, $ch); $hs[$k] = $ch;
    }
    do { curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, .4); } while ($run);
    foreach ($hs as $k => $ch) { $b = curl_multi_getcontent($ch); $out[$k] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE) === 200 && is_string($b) && $b !== '' ? $b : null; curl_multi_remove_handle($mh, $ch); curl_close($ch); }
    curl_multi_close($mh);
    return $out;
}

function tdx_clean($s): string
{
    $s = html_entity_decode(strip_tags((string)$s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $s)));
}

/** تاريخ من نص (يوم/شهر/سنة، أو شهر/يوم/سنة لتنافس، أو صيغة قياسية) إلى Y-m-d أو Y-m-d H:i */
function tdx_date(string $s, bool $us = false): string
{
    $s = tdx_clean($s);
    if (preg_match('/(20\d{2})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2}))?/', $s, $m)) return $m[1] . '-' . $m[2] . '-' . $m[3] . (isset($m[4]) && $m[4] . $m[5] !== '0000' ? ' ' . $m[4] . ':' . $m[5] : '');
    if (!preg_match('#(\d{1,2})/(\d{1,2})/(20\d{2})#', $s, $m)) return '';
    [$d, $mo] = $us ? [(int)$m[2], (int)$m[1]] : [(int)$m[1], (int)$m[2]];
    if (!checkdate($mo, $d, (int)$m[3])) return '';
    $o = sprintf('%04d-%02d-%02d', $m[3], $mo, $d);
    if (preg_match('/(\d{1,2}):(\d{2})(?::\d{2})?\s*(AM|PM|ص|م)?/iu', $s, $t)) { $h = (int)$t[1]; $a = mb_strtolower($t[3] ?? ''); if (in_array($a, ['pm', 'م'], true) && $h < 12) $h += 12; if (in_array($a, ['am', 'ص'], true) && $h === 12) $h = 0; if ($h . $t[2] !== '000') $o .= sprintf(' %02d:%s', $h, $t[2]); }
    return $o;
}

/** أزواج «العنوان: القيمة» من صفحات اعتماد: [العنوان => [نصوص القيمة]] */
function tdx_etd_pairs(?string $html): array
{
    if ($html === null || trim($html) === '') return [];
    $doc = new DOMDocument(); libxml_use_internal_errors(true); $doc->loadHTML('<?xml encoding="UTF-8"?>' . $html); libxml_clear_errors();
    $xp = new DOMXPath($doc); $o = [];
    foreach ($xp->query('//div[contains(concat(" ",normalize-space(@class)," ")," etd-item-title ")]') as $el) {
        $k = tdx_clean($el->textContent); $n = $el->nextSibling; while ($n && $n->nodeType !== XML_ELEMENT_NODE) $n = $n->nextSibling;
        if ($k === '' || !$n) continue;
        $v = []; foreach ($xp->query('.//text()[not(ancestor::script) and not(ancestor::style)]', $n) as $tx) { $x = tdx_clean($tx->nodeValue); if ($x !== '') $v[] = $x; }
        if (!isset($o[$k]) || !$o[$k]) $o[$k] = $v;
    }
    return $o;
}

/** يجلب حقائق المنافسة من مصدرها. null = تعذّر الجلب (نُبقي ما عندنا) */
function tdx_fetch(array $t): ?array
{
    $src = (string)$t['src']; $url = tnd_src_url($t); $x = []; $desc = ''; $part = false;
    $yn = fn($s) => $s === '' ? '' : (preg_match('/^(نعم|yes)/iu', $s) ? 'yes' : (preg_match('/^(لا|no)(\s|$)/iu', $s) ? 'no' : $s));
    if ($src === 'etimad') {
        if (trim((string)$t['id_str']) === '') return null;
        $e = rawurlencode((string)$t['id_str']); $b = tnd_etimad_base() . '/Tender/';
        $r = tdx_multi(['d' => $b . 'DetailsForVisitor?STenderId=' . $e, 'w' => $b . 'GetTenderDatesViewComponenet?tenderIdStr=' . $e, 'r' => $b . 'GetRelationsDetailsViewComponenet?tenderIdStr=' . $e, 'l' => $b . 'GetLocalContentDetailsViewComponenet?tenderIdStr=' . $e]);
        if ($r['d'] === null && $r['w'] === null) return null;
        $part = in_array(null, $r, true); $p = []; foreach ($r as $h) $p += tdx_etd_pairs($h);
        $g = fn(string $k) => implode(' ', $p[$k] ?? []); $no = fn(string $s) => in_array($s, ['لا يوجد', '-', ''], true) ? '' : $s;
        $desc = $g('الغرض من المنافسة'); if (preg_match('/\.\.\.\s*عرض المزيد\s*\.\.\.(.*?)(?:\.\.\.\s*عرض الأقل|$)/us', $desc, $m)) $desc = trim($m[1]);
        $x = ['price' => $g('قيمة وثائق المنافسة'), 'status' => $g('حالة المنافسة'), 'duration' => $no($g('مدة العقد')), 'insurance' => $yn($g('هل التأمين من متطلبات المنافسة')), 'type' => $g('نوع المنافسة'),
            'submit' => $g('طريقة تقديم العروض'), 'guar_init' => $no($g('مطلوب ضمان الإبتدائي') ?: $g('مطلوب ضمان الابتدائي')), 'guar_addr' => $no($g('عنوان الضمان الإبتدائى') ?: $g('عنوان الضمان الابتدائي')), 'guar_final' => $no($g('الضمان النهائي')),
            'inq_to' => tdx_date($g('آخر موعد لإستلام الإستفسارات') ?: $g('آخر موعد لاستلام الاستفسارات')), 'deadline' => tdx_date($g('آخر موعد لتقديم العروض')), 'open_at' => tdx_date($g('تاريخ فتح العروض')), 'exam_at' => tdx_date($g('تاريخ فحص العروض')),
            'stop' => $no($g('فترة التوقف')), 'award_at' => tdx_date($g('التاريخ المتوقع للترسية')), 'start_at' => tdx_date($g('تاريخ بدء الأعمال / الخدمات')), 'open_place' => $no($g('مكان فتح العرض')),
            'class' => $no($g('مجال التصنيف')), 'place' => implode(' · ', array_slice($p['مكان التنفيذ'] ?? [], 0, 14)), 'acts' => array_slice($p['نشاط المنافسة'] ?? [], 0, 8), 'supply' => $yn($g('تشمل المنافسة على بنود توريد')),
            'works' => implode('، ', array_slice($p['أعمال الإنشاء'] ?? [], 0, 8)), 'maint' => implode('، ', array_slice($p['أعمال الصيانة والتشغيل'] ?? [], 0, 8)),
            'local' => array_values(array_filter(array_slice($p['آليات المحتوى المحلي المطبقة في المنافسة'] ?? [], 0, 6), fn($s) => mb_strlen($s) < 90 && !str_contains($s, 'الشروط والأحكام')))];
        if ($x['guar_final'] !== '' && is_numeric($x['guar_final'])) $x['guar_final'] = rtrim(rtrim($x['guar_final'], '0'), '.') . '%';
        $x['guar_init'] = $x['guar_init'] === '' ? '' : (preg_match('/^(لا|غير)/u', $x['guar_init']) ? 'no' : 'req');
        $x['cur'] = 'SAR'; $x['signin'] = 1;
    } elseif ($src === 'tanafos' && preg_match('#competition-details/(\d+)#', $url, $m)) {
        $j = json_decode((string)(tdx_multi(['t' => tnd_tanafos_api() . '/api/Bid/public-bid-details/' . $m[1]])['t'] ?? ''), true); if (!is_array($j) || empty($j['id'])) return null;
        $a = (array)($j['bidAddressesTime'] ?? []); $desc = tdx_clean($j['objective'] ?? '');
        $x = ['price' => isset($j['bid_Documents_Price']) ? (string)$j['bid_Documents_Price'] : '', 'submit' => tdx_clean($j['bidOffersSubmissionTypeName'] ?? ''), 'inq_to' => tdx_date((string)($a['lastDateInReceivingEnquiries'] ?? ''), true), 'deadline' => tdx_date((string)($a['lastDateInOffersSubmission'] ?? ''), true),
            'open_at' => tdx_date((string)($a['offersOpeningDate'] ?? ''), true), 'award_at' => tdx_date((string)($a['expectedAnchoringDate'] ?? ''), true), 'acts' => array_values(array_filter(array_map('trim', preg_split('/[،,]/u', (string)($j['industriesName'] ?? ''))))),
            'place' => implode(' · ', array_slice((array)($j['regions'] ?? []), 0, 14)), 'cur' => 'SAR', 'signin' => 1];
    } elseif ($src === 'forsah' && preg_match('#([0-9a-f]{8}-[0-9a-f\-]{27})#', $url, $m)) {
        $j = json_decode((string)(tdx_multi(['f' => 'https://forsah-api.910ths.sa/api/v1/opportunities/' . $m[1]])['f'] ?? ''), true); if (!is_array($j) || empty($j['id'])) return null;
        $nm = fn($n) => tdx_clean(is_array($n) ? ($n['ar'] ?? $n['en'] ?? '') : $n); $pd = preg_match('/days_(\d+)_(\d+)/', (string)($j['paymentDays'] ?? ''), $pm) ? $pm[1] . '-' . $pm[2] : '';
        $desc = tdx_clean($j['description'] ?? '');
        $x = ['status' => ($j['statusKey'] ?? '') === 'open' ? 'open' : (string)($j['statusKey'] ?? ''), 'deadline' => tdx_date((string)($j['dueDate'] ?? '')), 'type' => $nm($j['type']['name'] ?? ''), 'value' => $nm($j['valueRange']['name'] ?? ''), 'pay_days' => $pd,
            'deliver' => isset($j['daysToDeliver']) ? (string)$j['daysToDeliver'] : '', 'acts' => array_values(array_filter(array_map(fn($c) => $nm($c['name'] ?? ''), array_slice((array)($j['categories'] ?? []), 0, 8)))),
            'place' => implode(' · ', array_unique(array_filter(array_map(fn($c) => $nm($c['city']['name'] ?? ''), (array)($j['deliveryLocations'] ?? []))))), 'docs_req' => !empty($j['hasRequiredGlobalOrCustomDocuments']) ? 'yes' : '', 'price' => '0', 'cur' => 'SAR', 'signin' => 1];
    } elseif (str_starts_with($src, 'f_wb') && preg_match('#(OP\d{6,})#', $url . ' ' . $t['ref'], $m)) {
        $j = json_decode((string)(tdx_multi(['w' => 'https://search.worldbank.org/api/v2/procnotices?format=json&fl=*&id=' . $m[1]])['w'] ?? ''), true); $j = (array)(array_values((array)($j['procnotices'] ?? []))[0] ?? []); if (!$j) return null;
        $tx = tdx_clean(preg_replace('#</(p|div|li|tr|h\d)>|<br\s*/?>#i', ' ', preg_replace('#<(style|script)[^>]*>.*?</\1>#is', '', (string)($j['notice_text'] ?? '')))); $desc = mb_substr($tx !== '' ? $tx : tdx_clean($j['bid_description'] ?? ''), 0, 3000);
        $dl = tdx_date((string)($j['submission_deadline_date'] ?? '')); if ($dl !== '' && preg_match('/^\d{1,2}:\d{2}$/', (string)($j['submission_deadline_time'] ?? ''))) $dl = substr($dl, 0, 10) . ' ' . $j['submission_deadline_time'];
        $x = ['type' => tdx_clean($j['notice_type'] ?? ''), 'method' => tdx_clean($j['procurement_method_name'] ?? ''), 'project' => tdx_clean($j['project_name'] ?? ''), 'deadline' => $dl, 'cur' => (string)($j['bid_currency_code'] ?? 'USD'),
            'value' => (float)($j['bid_estimate_amount'] ?? 0) > 0 ? number_format((float)$j['bid_estimate_amount']) . ' ' . ($j['bid_currency_code'] ?? 'USD') : '', 'acts' => array_values(array_unique(array_filter(array_map(fn($u) => tdx_clean($u['proc_voc_title'] ?? ''), array_slice((array)($j['unspsc_classification'] ?? []), 0, 8))))),
            'lang' => tdx_clean($j['notice_lang_name'] ?? ''), 'c_name' => trim(tdx_clean($j['contact_name'] ?? '') . (($j['contact_job_title'] ?? '') ? ' · ' . tdx_clean($j['contact_job_title']) : '')), 'c_email' => tdx_clean($j['contact_email'] ?? ''), 'c_phone' => tdx_clean($j['contact_phone_no'] ?? ''), 'c_addr' => mb_substr(tdx_clean($j['contact_address'] ?? ''), 0, 200)];
    } elseif ($src === 'bahrain' && str_contains($url, 'TenderDetails')) {
        $h = tdx_multi(['b' => $url])['b']; if ($h === null || !str_contains($h, '<dt')) return null;
        $p = []; if (preg_match_all('#<dt[^>]*>(.*?)</dt>\s*(?:<!--.*?-->\s*)*<dd[^>]*>(.*?)</dd>#is', preg_replace('#<!--.*?-->#s', '', $h), $mm, PREG_SET_ORDER)) foreach ($mm as $z) $p[strtolower(tdx_clean($z[1]))] = tdx_clean($z[2]);
        if (preg_match('#Tender Description</h4>\s*<p>(.*?)</p>#is', $h, $m)) $desc = tdx_clean($m[1]);
        $dt = function (string $k) use ($p): string { $ts = isset($p[$k]) ? strtotime($p[$k]) : false; return $ts ? date('Y-m-d', $ts) : ''; };
        $x = ['type' => $p['invitation method'] ?? '', 'guar_init' => $p['initial bond'] ?? '', 'validity' => $p['bid validity / initial bond validity period (days)'] ?? '', 'price' => preg_replace('/^BD\s*/', '', $p['tender fees'] ?? ''), 'cur' => 'BHD', 'duration' => $p['contract duration'] ?? '',
            'alt' => $yn($p['is alternate bid allowed'] ?? ''), 'buy_to' => $dt('purchase before'), 'deadline' => $dt('closing date'), 'open_at' => $dt('opening date'), 'sme' => $yn($p['is this tender/auction allocated exclusively for smes?'] ?? ''), 'signin' => 1];
    } else return null;
    $x = array_filter($x, fn($v) => $v !== '' && $v !== null && $v !== []);
    if (count($x) <= 2 && $desc === '') return null;
    $desc = trim($desc); if ($desc !== '' && tnd_norm($desc) === tnd_norm((string)$t['name'])) $desc = '';
    return ['v' => TDX_V, 'at' => time(), 'part' => $part ? 1 : 0, 'x' => $x, 'facts' => tdx_legacy_facts($x), 'story' => $desc !== '' ? [['h2', 'وصف المنافسة'], ['p', mb_substr($desc, 0, 3000)]] : [], 'sources' => []];
}

function tdx_has(array $t): bool { return in_array($t['src'], ['etimad', 'tanafos', 'forsah', 'bahrain'], true) || str_starts_with((string)$t['src'], 'f_wb'); }

/** هل يلزم تجديد الحقائق المحفوظة؟ (المفتوحة يوميًا لأن المواعيد تُمدّد، والمغلقة لا تتغير) */
function tdx_stale(array $t, ?array $d): bool
{
    if (!$d || (int)($d['v'] ?? 0) < TDX_V) return true;
    $age = time() - (int)($d['at'] ?? 0); if (!empty($d['part'])) return $age > 3600;
    return $t['deadline'] && strtotime((string)$t['deadline']) > time() ? $age > 86400 : false;
}

/** صيغة [العنوان، القيمة] العربية القديمة: تستعملها الصفحة العامة ونسخة العرض */
function tdx_legacy_facts(array $x): array
{
    $m = ['duration' => 'مدة العقد', 'price' => 'قيمة وثائق المنافسة', 'open_at' => 'تاريخ فتح العروض', 'place' => 'مكان التنفيذ', 'submit' => 'طريقة تقديم العروض', 'award_at' => 'التاريخ المتوقع للترسية']; $o = [];
    foreach ($m as $k => $l) if (isset($x[$k])) $o[] = [$l, (string)$x[$k]];
    return $o;
}

/** أسماء الحقول للعرض، بترتيب الظهور ومجموعاته */
function tdx_groups(): array
{
    return [
        'dates' => [t('مواعيد المنافسة'), ['inq_to' => t('آخر موعد للاستفسارات'), 'buy_to' => t('آخر موعد لشراء الوثائق'), 'deadline' => t('آخر موعد لتقديم العروض'), 'open_at' => t('فتح العروض'), 'exam_at' => t('فحص العروض'), 'award_at' => t('الترسية المتوقعة'), 'start_at' => t('بدء الأعمال'), 'stop' => t('فترة التوقف')]],
        'terms' => [t('شروط الدخول'), ['price' => t('قيمة وثائق المنافسة'), 'value' => t('القيمة التقديرية'), 'type' => t('نوع المنافسة'), 'method' => t('أسلوب الشراء'), 'submit' => t('طريقة تقديم العروض'), 'class' => t('التصنيف المطلوب'), 'guar_init' => t('الضمان الابتدائي'), 'guar_addr' => t('يُقدَّم الضمان إلى'), 'guar_final' => t('الضمان النهائي'), 'validity' => t('سريان العرض'), 'insurance' => t('التأمين مطلوب'), 'docs_req' => t('مستندات مطلوبة مع العرض'), 'alt' => t('يُقبل عرض بديل'), 'sme' => t('مخصصة للمنشآت الصغيرة والمتوسطة'), 'lang' => t('لغة الإعلان')]],
        'scope' => [t('نطاق العمل'), ['duration' => t('مدة العقد'), 'deliver' => t('مهلة التسليم'), 'pay_days' => t('مدة السداد'), 'place' => t('مكان التنفيذ'), 'acts' => t('أنشطة المنافسة'), 'supply' => t('تشمل بنود توريد'), 'works' => t('أعمال الإنشاء'), 'maint' => t('أعمال الصيانة والتشغيل'), 'local' => t('آليات المحتوى المحلي'), 'project' => t('المشروع'), 'status' => t('حالة المنافسة'), 'open_place' => t('مكان فتح العروض')]],
        'contact' => [t('جهة التواصل'), ['c_name' => t('المسؤول'), 'c_email' => t('البريد الإلكتروني'), 'c_phone' => t('الهاتف'), 'c_addr' => t('العنوان')]],
    ];
}

/** قيمة الحقل للعرض: القيم المتكررة المعروفة تُترجم، وما عداها يبقى كما نشره المصدر */
function tdx_val(string $k, $v, array $x)
{
    if (is_array($v)) return array_values(array_map(fn($s) => t((string)$s), $v));
    $v = (string)$v; if ($v === 'yes') return t('نعم'); if ($v === 'no') return $k === 'guar_init' ? t('غير مطلوب') : t('لا'); if ($v === 'req') return t('مطلوب'); if ($k === 'status' && in_array($v, ['open', 'canceled', 'cancelled', 'closed'], true)) return $v === 'open' ? t('مفتوحة') : ($v === 'closed' ? t('مغلقة') : t('ملغاة'));
    if ($k === 'price' && is_numeric(str_replace(',', '', $v))) { $n = (float)str_replace(',', '', $v); return $n > 0 ? rtrim(rtrim(number_format($n, 2), '0'), '.') . ' ' . tnd_cur((string)($x['cur'] ?? 'SAR')) : t('مجانية'); }
    if (preg_match('/^(20\d{2})-(\d{2})-(\d{2})( \d{2}:\d{2})?$/', $v, $m)) return $m[3] . '/' . $m[2] . '/' . $m[1] . ($m[4] ?? '');
    if (in_array($k, ['stop', 'deliver', 'pay_days'], true) && preg_match('/^[\d–\-]+$/u', $v)) return tdx_span($v, 'يوم');
    if (preg_match('/^(\d+)\s*(يوم|شهر|سنة|سنه|أسبوع|اسبوع)$/u', $v, $m)) return tdx_span($m[1], ['سنه' => 'سنة', 'اسبوع' => 'أسبوع'][$m[2]] ?? $m[2]);
    return in_array($k, ['type', 'submit', 'status', 'class', 'guar_init', 'method', 'value'], true) ? t($v) : $v;
}

/** مدة بصيغة العدد العربية الصحيحة: يومان، 5 أيام، 90 يومًا */
function tdx_span(string $n, string $u): string
{
    $m = ['يوم' => [t('يوم واحد'), t('يومان'), t('%s أيام'), t('%s يومًا')], 'أسبوع' => [t('أسبوع واحد'), t('أسبوعان'), t('%s أسابيع'), t('%s أسبوعًا')], 'شهر' => [t('شهر واحد'), t('شهران'), t('%s أشهر'), t('%s شهرًا')], 'سنة' => [t('سنة واحدة'), t('سنتان'), t('%s سنوات'), t('%s سنة')]][$u];
    $i = ctype_digit($n) ? (int)$n : 0; $r = $i % 100;
    if ($i === 1) return $m[0]; if ($i === 2) return $m[1];
    return sprintf($r >= 3 && $r <= 10 ? $m[2] : $m[3], $n);
}

function tnd_cur(string $c): string
{
    static $M = []; $m = $M[lang()] ?? $M[lang()] = ['SAR' => t('ريال'), 'BHD' => t('دينار بحريني'), 'USD' => t('دولار'), 'OMR' => t('ريال عماني'), 'AED' => t('درهم'), 'QAR' => t('ريال قطري'), 'KWD' => t('دينار كويتي')];
    return $m[strtoupper($c)] ?? strtoupper($c);
}

/** اكتمال بيانات المنافسة: نسبة موزونة لما نشره المصدر فعلًا، مع أهم ما ينقصها */
function tnd_quality(array $t, array $d): array
{
    $x = (array)($d['x'] ?? []); $f = [];
    foreach ((array)($d['facts'] ?? []) as $z) if (is_array($z) && ($z[1] ?? '') !== '') $f[(string)$z[0]] = $z[1];
    $has = fn(...$k) => (bool)array_filter($k, fn($q) => !empty($x[$q])); $desc = mb_strlen((string)(array_values(array_filter((array)($d['story'] ?? []), fn($p) => ($p[0] ?? '') === 'p'))[0][1] ?? ''));
    $c = [
        [t('وصف نطاق العمل'), 18, $desc >= 120 ? 1 : ($desc >= 30 ? .7 : (mb_strlen((string)$t['name']) >= 45 ? .35 : 0))],
        [t('الجهة الطارحة'), 10, trim((string)$t['agency']) !== '' ? 1 : 0], [t('آخر موعد للتقديم'), 12, $t['deadline'] ? 1 : 0],
        [t('النشاط'), 10, $has('acts') ? 1 : (trim((string)$t['activity']) !== '' ? .8 : 0)], [t('مكان التنفيذ'), 8, $has('place') || trim((string)$t['region']) !== '' ? 1 : 0],
        [t('مدة العقد'), 7, $has('duration', 'deliver') || isset($f['مدة العقد']) ? 1 : 0], [t('قيمة الوثائق أو القيمة التقديرية'), 7, $has('value') || isset($x['price']) || $t['booklet'] !== null || isset($f['قيمة المنافسة']) ? 1 : 0],
        [t('مواعيد الفتح والترسية'), 8, $has('open_at', 'award_at') ? 1 : 0], [t('الضمانات'), 6, $has('guar_init', 'guar_final') ? 1 : 0], [t('طريقة تقديم العروض'), 5, $has('submit', 'method') ? 1 : 0],
        [t('التصنيف المطلوب'), 4, $has('class') ? 1 : 0], [t('الكراسة وجدول الكميات'), 5, 0],
    ];
    $s = 0; $w = 0; $miss = []; foreach ($c as [$l, $p, $v]) { $w += $p; $s += $p * $v; if ($v < .5) $miss[] = [$p, $l]; }
    usort($miss, fn($a, $b) => $b[0] <=> $a[0]);
    return ['pct' => (int)round($s / $w * 100), 'miss' => array_slice(array_column($miss, 1), 0, 5)];
}

/** ما عملت عليه الشركة عند هذه الجهة (أرقام المنافسات)، وعدد ما طرحته الجهة في 90 يومًا. العلامات تُقرأ مرة لكل طلب، والعدد لجهة واحدة في النافذة، ولكل الجهات مرة واحدة في القائمة */
function tnd_agency_stats(string $ag): array
{
    static $mk = [], $n = [], $all = false; $wid = (int)ws('id'); $k = mb_strtolower(trim($ag));
    if (!isset($mk[$wid])) { $mk[$wid] = [];
        $st = db()->prepare("SELECT z.id, z.agency FROM tender_marks m JOIN tenders z ON z.id = m.tender_id WHERE m.workspace_id = ? AND (m.status IN ('applied','won','lost') OR m.lead_id IS NOT NULL)"); $st->execute([$wid]);
        foreach ($st->fetchAll(PDO::FETCH_NUM) as [$id, $a]) $mk[$wid][mb_strtolower(trim((string)$a))][] = (int)$id; }
    if (!isset($n[$k]) && !$all) {
        if (count($n) < 2) { $st = db()->prepare('SELECT COUNT(*) FROM tenders WHERE agency = ? AND first_seen > NOW() - INTERVAL 90 DAY'); $st->execute([$ag]); $n[$k] = (int)$st->fetchColumn(); }
        else { $all = true; $n = []; foreach (db()->query("SELECT agency, COUNT(*) c FROM tenders WHERE agency <> '' AND first_seen > NOW() - INTERVAL 90 DAY GROUP BY agency") as $r) { $x = mb_strtolower(trim((string)$r['agency'])); $n[$x] = ($n[$x] ?? 0) + (int)$r['c']; } }
    }
    return [$mk[$wid][$k] ?? [], $n[$k] ?? 0];
}

/** ملاءمة المنافسة لشركة المستخدم: تقدير من 100 مع أسبابه وما يجب الانتباه إليه */
function tnd_fit(array $t, array $d): array
{
    $cfg = tnd_cfg(); $x = (array)($d['x'] ?? []); $why = []; $warn = []; $s = 0.0; $now = time(); $fmt = fn(string $v) => fmt_date(substr($v, 0, 10), 'd/m/Y');
    if (!$cfg['words']) return ['need' => true];
    $desc = implode(' ', array_map(fn($p) => ($p[0] ?? '') === 'p' ? (string)($p[1] ?? '') : '', (array)($d['story'] ?? [])));
    $hit = fn(string $txt) => trim($txt) === '' ? [] : array_values(array_unique(tnd_hits(['name' => $txt, 'activity' => '', 'country' => $t['country']], $cfg['words'], [], [], $cfg['noen'])));
    $n = $hit((string)$t['name']); $a = $hit($t['activity'] . ' ' . implode(' ، ', (array)($x['acts'] ?? []))); $b = $hit($desc); $q = fn(array $l) => implode('، ', array_slice($l, 0, 4));
    // النطاق (55)
    if (count($n) >= 2) { $s += 55; $why[] = sprintf(t('عنوانها يطابق مجالك في أكثر من كلمة: %s.'), $q($n)); }
    elseif ($n) { $s += 45; $why[] = sprintf(t('عنوانها يطابق مجالك: %s.'), $q($n)); }
    elseif ($a) { $s += 30; $why[] = sprintf(t('نشاطها يطابق مجالك: %s، لكن العنوان نفسه لا يذكره.'), $q($a)); }
    elseif ($b) { $s += 25; $why[] = sprintf(t('وصفها يذكر ما تقدّمه: %s.'), $q($b)); }
    else $warn[] = t('لم نجد في عنوانها أو نشاطها أو وصفها كلمة من مجالات شركتك.');
    if ($n && $b && ($m = array_values(array_diff($b, $n)))) $why[] = sprintf(t('يذكر الوصف أيضًا: %s.'), $q($m));
    if ($cfg['not'] && ($ex = array_values(array_unique(tnd_hits(['name' => $t['name'] . ' ' . $desc, 'activity' => $t['activity'], 'country' => $t['country']], $cfg['not'], [], [], $cfg['noen']))))) { $s = min($s, 15); $warn[] = sprintf(t('فيها كلمة استبعدتها: %s.'), $q($ex)); }
    // السوق (15)
    $cn = tnd_country_name((string)$t['country'], false);
    if (!$cfg['co']) $s += 12; elseif (in_array(strtoupper((string)$t['country']), $cfg['co'], true)) { $s += 15; $why[] = sprintf(t('في سوق اخترتَ متابعته: %s.'), $cn); } else $warn[] = sprintf(t('خارج الأسواق التي تتابعها: %s.'), $cn);
    // الوقت (15)
    $dl = $t['deadline'] ? strtotime((string)$t['deadline']) : 0; $days = $dl ? (int)floor(($dl - $now) / 86400) : null; $closed = $dl && $dl < $now;
    if ($days === null) $s += 8; elseif (!$closed) {
        $s += $days >= 14 ? 15 : ($days >= 7 ? 12 : ($days >= max(1, $cfg['min_days']) ? 7 : 2));
        if ($days >= 7) $why[] = sprintf(t('المتبقي %s يومًا، وهو وقت كافٍ لإعداد عرض جيد.'), $days); else $warn[] = $days < 1 ? t('تُغلق خلال أقل من يوم.') : sprintf(t('المتبقي %s أيام فقط، فابدأ اليوم.'), $days);
    }
    // شروط الدخول (10)
    $k = $x['class'] ?? ''; if ($k === '') $s += 2; elseif ($k === 'غير مطلوب') { $s += 4; $why[] = t('لا تشترط شهادة تصنيف.'); } else $warn[] = sprintf(t('تشترط تصنيفًا: %s.'), mb_substr($k, 0, 90));
    $p = isset($x['price']) && is_numeric(str_replace(',', '', (string)$x['price'])) ? (float)str_replace(',', '', (string)$x['price']) : ($t['booklet'] !== null ? (float)$t['booklet'] : null);
    if ($p === null) $s += 1.5; elseif ($p <= 1000) $s += 3; else { $s += $p <= 3000 ? 1.5 : 0; $warn[] = sprintf(t('ثمن الوثائق مرتفع نسبيًا: %s.'), tdx_val('price', (string)$p, $x)); }
    $g = $x['guar_init'] ?? ''; if ($g === 'no') { $s += 3; $why[] = t('لا تطلب ضمانًا ابتدائيًا.'); } elseif ($g === '') $s += 1.5; else { $s += 1; if (!$closed) $warn[] = isset($x['guar_addr']) ? sprintf(t('تطلب ضمانًا ابتدائيًا يُسلَّم إلى: %s.'), mb_substr($x['guar_addr'], 0, 90)) : t('تطلب ضمانًا ابتدائيًا، فجهّزه مع البنك مبكرًا.'); }
    // العلاقة بالجهة (5)
    $ag = trim((string)$t['agency']);
    if ($ag !== '') { try {
        [$mk, $act] = tnd_agency_stats($ag); $c = count(array_diff($mk, [(int)$t['id']]));
        if ($c) { $s += 5; $why[] = sprintf(t('سبق أن عملتَ على %s من منافسات هذه الجهة.'), $c); }
        $c = $act;
        if ($c >= 5) $why[] = sprintf(t('جهة نشطة: طرحت %s منافسة خلال آخر 90 يومًا.'), $c);
    } catch (Throwable $e) {} }
    if (!$closed && !empty($x['inq_to'])) { $iq = strtotime($x['inq_to']); if ($iq && $iq > $now && $iq < $now + 5 * 86400) $warn[] = sprintf(t('آخر موعد للاستفسارات قريب: %s.'), $fmt($x['inq_to'])); elseif ($iq && $iq + 86400 < $now) $warn[] = t('انتهى موعد استقبال الاستفسارات.'); }
    if (!empty($x['local']) && in_array('القائمة الإلزامية', (array)$x['local'], true)) $warn[] = t('تطبّق القائمة الإلزامية للمنتجات الوطنية، فراجع بلد منشأ ما ستورّده.');
    $s = (int)round(min(99, $s)); if (!$n && !$a && !$b) $s = min($s, 25);
    return ['pct' => $s, 'level' => $s >= 75 ? 'high' : ($s >= 50 ? 'mid' : 'low'), 'why' => array_slice($why, 0, 6), 'warn' => array_slice($warn, 0, 6), 'closed' => $closed, 'days' => $days];
}

/** كل ما تعرضه نافذة المنافسة لشركة المستخدم الحالية */
function tnd_view(int $id): array
{
    $st = db()->prepare('SELECT * FROM tenders WHERE id = ?'); $st->execute([$id]); $t = $st->fetch(PDO::FETCH_ASSOC); if (!$t) return [];
    $d = tnd_detail($id); $x = (array)($d['x'] ?? []); $gr = [];
    foreach (tdx_groups() as $k => [$l, $m]) { $r = []; foreach ($m as $f => $n) if (isset($x[$f])) $r[] = [$f, $n, tdx_val($f, $x[$f], $x)]; if ($r) $gr[] = ['k' => $k, 'l' => $l, 'r' => $r]; }
    $o = ['facts' => $gr ? [] : (array)($d['facts'] ?? []), 'story' => (array)($d['story'] ?? []), 'sources' => (array)($d['sources'] ?? []), 'locked' => !empty($d['locked']), 'groups' => $gr, 'quality' => tnd_quality($t, $d), 'fit' => tnd_fit($t, $d)];
    if (function_exists('tb_view')) { try { $o['bids'] = tb_view($t); } catch (Throwable $e) {} }
    // الإعلان نفسه في مصادر أخرى دُمجت معه: رابط لكل مصدر
    $M = tnd_merge(); $al = array_keys($M['to'], $M['to'][$id] ?? $id, true); if (isset($M['to'][$id])) $al[] = $M['to'][$id]; $al = array_values(array_diff($al, [$id]));
    if ($al) { $aq = db()->prepare('SELECT src, url FROM tenders WHERE id IN (' . implode(',', array_map('intval', array_slice($al, 0, 12))) . ')'); $aq->execute(); $o['also'] = []; foreach ($aq->fetchAll(PDO::FETCH_ASSOC) as $r) if ($r['src'] !== $t['src'] && !isset($o['also'][$r['src']])) $o['also'][$r['src']] = [tnd_src_label((string)$r['src']), preg_match('~^https?://~i', (string)$r['url']) ? (string)$r['url'] : '']; $o['also'] = array_values($o['also']); }
    if (!empty($x['signin'])) $o['docs'] = ['t' => sprintf(t('الكراسة وجدول الكميات متاحان على %s بعد تسجيل الدخول'), tnd_src_name($t)), 'p' => isset($x['price']) ? tdx_val('price', $x['price'], $x) : ''];
    return $o;
}
