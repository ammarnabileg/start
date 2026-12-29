<?php
/** أرقام الحملات الجماعية ومعاينتها وتقريرها، ومن وصلته رسالة قريبًا. قراءة فقط: لا شيء هنا يرسل */

/** الخدمة تعدّ كل مستلم مرة واحدة تحت آخر حالة له، فمن قرأ لا يدخل في «وصلت». هنا نجمعها: «وصلت» تشمل من قرأ */
function wa_bc_nums(array $b): array
{
    $n = (int)($b['recipientCount'] ?? 0); $s = (int)($b['sentCount'] ?? 0); $d = (int)($b['deliveredCount'] ?? 0); $r = (int)($b['readCount'] ?? 0); $f = (int)($b['failedCount'] ?? 0);
    if ($s + $d + $r + $f > max($n, 1) && $s >= $d && $d >= $r) return ['n' => $n, 'out' => $s, 'got' => $d, 'read' => $r, 'fail' => $f]; // أرقام تراكمية أصلًا
    return ['n' => $n, 'out' => $s + $d + $r, 'got' => $d + $r, 'read' => $r, 'fail' => $f];
}

function wa_bc_people_rows(Zernio $z, string $id, int $max = 10000): array
{
    return wa_pages(function ($l, $s) use ($z, $id) { return wa_broadcast_recipients($z, $id, $l, $s); }, 'recipients', $max, 100);
}

/**
 * من وصلته رسالة جماعية خلال الأيام الماضية من أي رقم للشركة، ومعه ($soon) من تنتظره حملة مجدولة خلال المدة نفسها: مفاتيح بالرقم و«c:معرّف الجهة».
 * يرمي خطأ إن تعذّرت القراءة كاملة: لا نستبعد بقائمة ناقصة ونقول إننا استبعدنا.
 */
function wa_recent_to(Zernio $z, array $accounts, int $days, string $except = '', bool $soon = true): array
{
    if ($days < 1) return [];
    return wa_fresh(function () use ($z, $accounts, $days, $except, $soon) {
        $cut = time() - $days * 86400; $o = []; $k = 0;
        $fail = function () use ($days) { throw new ZernioException(t('تعذّرت قراءة كل من راسلتموهم خلال المدة المختارة (%s)، فلم يُنفَّذ شيء. اختر مدة أقصر أو أعد المحاولة.', wa_days($days)), 503); };
        $all = wa_pages(function ($l, $s) use ($z) { return wa_broadcasts($z, ['limit' => $l, 'skip' => $s ?: null]); }, 'broadcasts', 1000, 50); if (!$all['complete']) $fail();
        foreach ($all['rows'] as $b) {
            $id = wa_id($b['id'] ?? $b['_id'] ?? ''); $st = (string)($b['status'] ?? '');
            if ($id === '' || $id === $except || $st === 'draft' || !wa_owned($b, $accounts)) continue;
            $wait = $st === 'scheduled'; if ($wait && (!$soon || (strtotime((string)($b['scheduledAt'] ?? '')) ?: 0) > time() + $days * 86400)) continue;
            $end = strtotime((string)($b['completedAt'] ?? '')) ?: 0; if ($st !== 'sending' && $end && $end < $cut) continue;
            if (!$end && $st !== 'sending' && !$wait && !wa_bc_nums($b)['out']) continue; // أُلغيت أو فشلت قبل أن تصل إلى أحد
            if (++$k > 30) $fail();
            $rec = wa_bc_people_rows($z, $id); if (!$rec['complete']) $fail();
            foreach ($rec['rows'] as $r) {
                $rs = (string)($r['status'] ?? ''); $at = strtotime((string)($r['sentAt'] ?? '')) ?: ($end ?: time());
                if (!(in_array($rs, ['sent', 'delivered', 'read'], true) && $at >= $cut) && !(($st === 'sending' || $wait) && $rs !== 'failed')) continue;
                if (($d = wa_digits((string)($r['platformIdentifier'] ?? ''))) !== '') $o[$d] = 1;
                if (($c = wa_id($r['contactId'] ?? '')) !== '') $o['c:' . $c] = 1;
            }
        }
        return $o;
    });
}
/** «يوم واحد» و«7 أيام» و«14 يومًا» */
function wa_days(int $n): string { return $n === 1 ? t('يوم واحد') : ($n <= 10 ? t('%s أيام', $n) : t('%s يومًا', $n)); }
function wa_recent_hit(array $recent, string $contactId, string $phone): bool { $d = wa_digits($phone); return isset($recent['c:' . $contactId]) || ($d !== '' && isset($recent[$d])); }

/** نص الرسالة كما تصل إلى جهة محددة. miss: متغيرات لا تملؤها بيانات الجهة */
function wa_tpl_render(array $tpl, array $map, array $c): array
{
    $h = wa_component($tpl, 'header'); $miss = [];
    $val = ['name' => (string)($c['name'] ?? ''), 'phone' => wa_contact_phone($c), 'email' => (string)($c['email'] ?? ''), 'company' => (string)($c['company'] ?? '')];
    $body = preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function ($m) use ($map, $val, &$miss) {
        $x = (array)($map[$m[1]] ?? []); $f = (string)($x['field'] ?? ''); $v = $f === 'custom' ? (string)($x['customValue'] ?? '') : ($val[$f] ?? '');
        if (trim($v) === '') { $miss[] = $m[0]; return $m[0]; }
        return $v;
    }, (string)(wa_component($tpl, 'body')['text'] ?? ''));
    $btn = []; foreach ((array)(wa_component($tpl, 'buttons')['buttons'] ?? []) as $b) if (($b['text'] ?? '') !== '') $btn[] = (string)$b['text'];
    return ['head' => (string)($h['text'] ?? ''), 'media' => $h && empty($h['text']), 'body' => $body, 'foot' => (string)(wa_component($tpl, 'footer')['text'] ?? ''), 'btn' => $btn, 'miss' => array_values(array_unique($miss))];
}
/** معاينة المسودة ببيانات أول مستلم فيها، أو null إن تعذّرت */
function wa_bc_preview(Zernio $z, array $b, ?array $r): ?array
{
    if (!$r) return null;
    try {
        $tp = wa_find_template(wa_templates($z, wa_id($b['accountId'] ?? '')), (string)($b['template']['name'] ?? ''), (string)($b['template']['language'] ?? '')); if (!$tp) return null;
        $cid = wa_id($r['contactId'] ?? ''); $c = array_filter($cid !== '' ? wa_contact($z, $cid) : []) + ['name' => (string)($r['contactName'] ?? ''), 'platformIdentifier' => (string)($r['platformIdentifier'] ?? '')];
        return wa_tpl_render($tp, (array)($b['template']['variableMapping'] ?? []), $c) + ['who' => (string)$c['name'] !== '' ? (string)$c['name'] : wa_contact_phone($c), 'map' => isset($b['template']['variableMapping'])];
    } catch (ZernioException $ex) { return null; }
}
function wa_bubble(array $p): string
{
    $h = '<div class="wa-bub" dir="auto">' . ($p['media'] ? '<small>' . e(t('[ملف وسائط في رأس الرسالة]')) . '</small>' : '') . ($p['head'] !== '' ? '<b>' . e($p['head']) . '</b>' : '') . '<p>' . e($p['body']) . '</p>' . ($p['foot'] !== '' ? '<small>' . e($p['foot']) . '</small>' : '');
    foreach ($p['btn'] as $x) $h .= '<span class="bt">' . e($x) . '</span>';
    return $h . '</div>';
}

/** سطر «استُبعد من القائمة» من سجل المسودة */
function wa_bc_excluded(array $x): string
{
    $l = [];
    if (!empty($x['out'])) $l[] = (int)$x['out'] === 1 ? t('شخص واحد ألغى الاشتراك أو حُظر') : t('%s ألغوا الاشتراك أو حُظروا', (int)$x['out']);
    if (!empty($x['dup'])) $l[] = t('%s رقمًا مكررًا', (int)$x['dup']);
    if (!empty($x['near'])) $l[] = t('%s وصلتهم رسالة جماعية أو جُدولت لهم خلال المدة المختارة (%s)', (int)$x['near'], wa_days((int)($x['gap'] ?? 0)));
    if (!empty($x['drop'])) $l[] = t('%s لا يمكن مراسلتهم', (int)$x['drop']);
    return $l ? t('استُبعد من القائمة: %s.', wa_join($l)) : '';
}

/**
 * من ردّ على الحملة: الخدمة لا تعطي هذا الرقم، فنقرأ محادثات المستلمين ونعدّ من كتب خلال 72 ساعة بعد خروج رسالته.
 * yes ردّوا، seen محادثات فُحصت، all من خرجت إليهم، full فُحص الجميع. بلا full يكون الرقم حدًّا أدنى.
 */
function wa_bc_replies(Zernio $z, array $b, int $cap = 80): array
{
    $id = wa_id($b['id'] ?? $b['_id'] ?? ''); $acc = wa_id($b['accountId'] ?? ''); $t0 = time(); $rec = wa_bc_people_rows($z, $id, 2000); $to = [];
    foreach ($rec['rows'] as $r) if (in_array((string)($r['status'] ?? ''), ['sent', 'delivered', 'read'], true) && ($d = wa_digits((string)($r['platformIdentifier'] ?? ''))) !== '')
        $to[$d] = strtotime((string)($r['sentAt'] ?? '')) ?: (strtotime((string)($b['startedAt'] ?? '')) ?: 0);
    $conv = []; $cur = null; $end = !$to; $first = $to ? min($to) : 0;
    for ($i = 0; $i < 5 && !$end; $i++) {
        $r = $z->conversations(['limit' => 100, 'accountId' => $acc, 'cursor' => $cur]);
        foreach ((array)($r['data'] ?? []) as $c) {
            if (wa_id($c['accountId'] ?? '') !== $acc) continue;
            foreach (['participantId', 'participantUsername'] as $k) { $d = wa_digits((string)($c[$k] ?? '')); if (isset($to[$d]) && !isset($conv[$d])) $conv[$d] = [(string)($c['id'] ?? ''), strtotime((string)($c['lastMessageAt'] ?? $c['updatedTime'] ?? '')) ?: PHP_INT_MAX]; }
        }
        $cur = $r['pagination']['nextCursor'] ?? null; if (empty($r['pagination']['hasMore']) || !$cur) $end = true;
    }
    $conv = array_filter($conv, function ($c) use ($first) { return $c[1] >= $first; }); $yes = 0; $seen = 0;
    foreach (array_chunk(array_slice($conv, 0, $cap, true), 8, true) as $g) {
        if (time() - $t0 > 40) break;
        $z->prefetch(array_map(function ($c) use ($acc) { return ['/v1/inbox/conversations/' . rawurlencode($c[0]) . '/messages', Zernio::messagesQuery((string)$acc)]; }, array_values($g)));
        foreach ($g as $d => $c) try {
            $ms = $z->messages($c[0], $acc); $seen++;
            foreach ((array)($ms['messages'] ?? $ms['data'] ?? []) as $m) { $at = strtotime((string)($m['createdAt'] ?? '')) ?: 0; if (($m['direction'] ?? '') === 'incoming' && $at > $to[$d] && $at <= $to[$d] + 259200) { $yes++; break; } }
        } catch (ZernioException $e) {}
    }
    return ['yes' => $yes, 'seen' => $seen, 'all' => count($to), 'full' => $end && $rec['complete'] && $seen === count($conv)];
}
