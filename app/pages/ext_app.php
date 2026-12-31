<?php
/** شاشات إضافة المتصفح: تُعرض داخل الإضافة وحدها، فيصل تعديلها إلى الجميع بلا تنزيل. الصفحة ثابتة بلا بيانات ولا جلسة، والبيانات تأتي من الإضافة عبر assets/ext/bridge.js */
header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-cache'); header('X-Robots-Tag: noindex'); header('Referrer-Policy: no-referrer');
header('Cross-Origin-Embedder-Policy: require-corp'); header('Cross-Origin-Resource-Policy: cross-origin'); // واتساب ويب يحجب أي إطار داخله لا يعلن هاتين السياستين
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; media-src data: blob:; font-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors chrome-extension: https://web.whatsapp.com");
$b = rtrim(base_url(), '/'); $a = function (string $f) use ($b): string { return e($b . '/assets/' . $f . '?v=' . asset_v('assets/' . $f)); };
?><!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ungiz.com</title><link rel="stylesheet" href="<?= $a('ext/wa-send.css') ?>"></head><body>
<header id="side"><div class="lg"><img src="<?= $a('ext/logo.png') ?>" alt="ungiz.com"><h1 id="h1"></h1></div><button id="newB" class="b pri" data-a="fresh"></button><nav id="nav"></nav><div id="sts"></div></header>
<div id="app" data-ext="<?= e(EXT_VER) ?>"><div id="top"><ol id="steps"></ol><small id="sv" role="status"></small></div><div id="wrap"><main id="m" tabindex="-1"></main><aside id="pv"></aside></div><footer id="ft"></footer></div><div id="toast" role="status"></div><dialog id="dlg"></dialog><input type="file" id="fIn" hidden>
<script src="<?= $a('ext/bridge.js') ?>"></script><script src="<?= $a('ext/wa-rules.js') ?>"></script><script src="<?= $a('ext/wa-lib.js') ?>"></script><script src="<?= $a('ext/wa-send.js') ?>"></script></body></html>
