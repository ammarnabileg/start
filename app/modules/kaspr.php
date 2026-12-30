<?php
/** Kaspr: مصدر احتياطي لأرقام الجوال والإيميلات من رابط لينكدإن، حين لا يجد Apollo شيئًا */
function kaspr_key(?int $wid = null): string { $c = connector('kaspr', $wid); return trim((string)($c['credentials']['api_key'] ?? '')); }
function kaspr_on(?int $wid = null): bool { return kaspr_key($wid) !== ''; }

/** طلب لواجهة Kaspr. يرمي استثناء برسالة مفهومة */
function kaspr_req(string $method, string $path, ?array $body, string $key): array
{
    foreach (['Bearer ' . $key, $key] as $i => $auth) {
        $ch = curl_init('https://api.developers.kaspr.io' . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => ['authorization: ' . $auth, 'accept-version: v2.0', 'Content-Type: application/json', 'Accept: application/json']] + ($body !== null ? [CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE)] : []));
        $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
        if ($r === false) throw new RuntimeException(t('تعذّر الاتصال بخدمة البيانات: %s', $err));
        if ($code === 401 && $i === 0) continue; // بعض المفاتيح تُرسل بلا Bearer
        $j = json_decode((string)$r, true);
        if ($code === 401 || $code === 403) throw new RuntimeException(t('مفتاح Kaspr غير صحيح أو ملغى.'));
        if ($code === 402) throw new RuntimeException(t('نفد رصيد Kaspr.'));
        if ($code === 404) return [];
        if ($code === 429) throw new RuntimeException(t('تجاوزت حد الطلبات في Kaspr، حاول بعد قليل.'));
        if ($code >= 400) throw new RuntimeException('Kaspr ' . $code . ': ' . mb_substr(is_array($j) ? (string)($j['message'] ?? $j['error'] ?? '') : (string)$r, 0, 160));
        return is_array($j) ? $j : [];
    }
    throw new RuntimeException(t('مفتاح Kaspr غير صحيح أو ملغى.'));
}

/** يبحث عن صاحب رابط لينكدإن ويرجّع [name, title, company, phones[], emails[]] */
function kaspr_linkedin(string $url, string $name = '', ?int $wid = null): array
{
    $key = kaspr_key($wid); if ($key === '') return [];
    if (!preg_match('~linkedin\.com/in/([^/?#\s]+)~i', $url, $m)) return [];
    $slug = rawurldecode($m[1]);
    if ($name === '') $name = ucwords(str_replace('-', ' ', preg_replace('~-[a-z0-9]*\d[a-z0-9]*$~i', '', $slug)));
    $j = kaspr_req('POST', '/profile/linkedin', ['id' => $slug, 'name' => $name, 'dataToGet' => ['phone', 'workEmail', 'directEmail']], $key);
    $phones = []; $emails = []; $P = (array)($j['profile'] ?? $j);
    $walk = function ($n, $k = '') use (&$walk, &$phones, &$emails) { // شكل الرد يختلف بين النسخ: نجمع أي رقم أو إيميل
        if (is_array($n)) { foreach ($n as $kk => $v) $walk($v, is_string($kk) ? strtolower($kk) : $k); return; }
        if (!is_string($n) || $n === '') return;
        if (strpos($k, 'mail') !== false && filter_var($n, FILTER_VALIDATE_EMAIL)) $emails[] = strtolower($n);
        elseif (strpos($k, 'phone') !== false && preg_match('/^\+?[\d\s().-]{7,}$/', $n)) $phones[] = preg_replace('/[^\d+]/', '', $n);
    };
    if (!empty($P['starryPhone'])) $walk($P['starryPhone'], 'phone');
    $walk($P);
    $title = (string)($P['title'] ?? ($P['jobTitle'] ?? '')); $company = '';
    if (isset($P['company'])) $company = is_array($P['company']) ? (string)($P['company']['name'] ?? '') : (string)$P['company'];
    return ['name' => (string)($P['name'] ?? $name), 'title' => $title, 'company' => $company, 'phones' => array_values(array_unique($phones)), 'emails' => array_values(array_unique($emails))];
}
