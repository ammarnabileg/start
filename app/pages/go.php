<?php
/* لينك قصير متتبع للمنشورات: بيعد الضغطة ويحوّل للرابط الأصلي ومعاه utm عشان الفورم/الحجز يعرف العميل جه منين */
$c = preg_replace('/[^A-Za-z0-9]/', '', (string)($_GET['c'] ?? ''));
$st = $c !== '' ? db()->prepare('SELECT * FROM crm_links WHERE code = ?') : null;
$l = null; if ($st) { $st->execute([$c]); $l = $st->fetch(); }
if (!$l) lv_dead(404);
if (function_exists('ws_closed') && ws_closed((int)$l['workspace_id'])) lv_dead(410, (int)$l['workspace_id']);
if (lv_real((int)$l['workspace_id'])) db()->prepare('UPDATE crm_links SET clicks = clicks + 1, last_click = NOW() WHERE id = ?')->execute([(int)$l['id']]);
$u = (string)$l['url'];
$q = implode('&', array_filter(['utm_source=aipush', 'utm_medium=post', 'utm_campaign=' . rawurlencode($c)], function ($x) use ($u) { return !preg_match('/[?&]' . strstr($x, '=', true) . '=/i', $u); })); // ما كتبه المستخدم في رابطه يبقى كما هو ولا يتكرر
if ($q !== '' && strpos($u, 'wa.me/') === false) { $h = ''; if (($hp = strpos($u, '#')) !== false) { $h = substr($u, $hp); $u = substr($u, 0, $hp); } $u .= (strpos($u, '?') === false ? '?' : '&') . $q . $h; }
header('Location: ' . $u, true, 302); exit;
