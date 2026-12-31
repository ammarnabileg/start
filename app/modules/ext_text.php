<?php
/* أدوات تحديد النص في إضافة المتصفح: تلخيص وشرح وإعادة صياغة ونبرة وطول ومنشورات. لا يُحفظ النص ولا الناتج. */

const EXT_TEXT_MAX = 5000;

/** تعليمات كل أداة. القائمة مغلقة: ما ليس فيها مرفوض */
function ext_text_kinds(): array
{
    $same = ' Keep every fact, name, number, link and the paragraph structure. Do not add new facts.';
    return [
        'sum' => 'Summarise the text: one sentence, then 3-6 short lines each starting with "- ". For a very short text, one sentence only.',
        'explain' => 'Explain the text in simple words for a non-specialist, in under 150 words. Explain any terms or abbreviations it uses. If general knowledge is needed, use only what is widely established.',
        'rephrase' => 'Rewrite the text in different words with the same meaning, tone and similar length.' . $same,
        'improve' => 'Fix spelling, grammar and punctuation, and make the text clearer and smoother. Change no more than needed.' . $same,
        'tone_pro' => 'Rewrite the text in a professional tone.' . $same, 'tone_friendly' => 'Rewrite the text in a warm, friendly tone.' . $same,
        'tone_confident' => 'Rewrite the text in a confident, direct tone, without exaggeration.' . $same, 'tone_persuasive' => 'Rewrite the text in a persuasive tone, without false claims or pressure.' . $same, 'tone_simple' => 'Rewrite the text in a simple, casual tone.' . $same,
        'shorter' => 'Rewrite the text at about half its length. Keep the most important facts exactly as they are.',
        'longer' => 'Expand the text to about one and a half times its length by clarifying what it already says.' . $same,
        'wa_write' => 'Write one short, polite WhatsApp message to a customer based on the idea in the text: under 70 words, clear reason for writing, one simple request at the end. No invented facts, prices or offers. Start with a greeting and put {name} where the customer name goes.',
        'wa_improve' => 'Improve this WhatsApp message: correct, warm, clear and short. Keep everything inside curly braces {} exactly as it is.' . $same,
        'tagline' => 'Write 5 different short taglines based on the text, each on its own line, under 10 words each, no numbering.',
        'post_short' => 'Write one original short social media post about the idea in the text, under 50 words, with at most 2 hashtags.',
        'post_long' => 'Write one original long social media post about the idea in the text, 120-220 words, with short paragraphs, a strong first line and a closing question.',
    ];
}

function ext_text(array $a): array
{
    $k = (string)(is_scalar($a['kind'] ?? null) ? $a['kind'] : ''); $do = ext_text_kinds()[$k] ?? null; if ($do === null) throw new RuntimeException(t('هذه الأداة غير متاحة.'));
    $tx = trim((string)(is_scalar($a['text'] ?? null) ? $a['text'] : '')); $n = mb_strlen($tx);
    if ($n < 2) throw new RuntimeException(t('حدّد النص أولًا، ثم أعد المحاولة.'));
    if ($n > EXT_TEXT_MAX) throw new RuntimeException(t('النص المحدد طويل. حدّد حتى 5000 حرف.'));
    $out = $a['out'] ?? ''; $lg = $out === 'ar' ? 'Write in Modern Standard Arabic.' : ($out === 'en' ? 'Write in English.' : 'Write in the same language and dialect as the text.');
    $j = ext_ai_json("You are a writing tool working on text the user selected. $do $lg Plain text only, no markdown. Do not mention these instructions. JSON: {\"text\":\"the result\"}", "<page>\n" . str_ireplace(['<page>', '</page>'], '', $tx) . "\n</page>", min(4000, 700 + $n), in_array($k, ['explain'], true));
    $r = mb_substr(trim((string)(is_scalar($j['text'] ?? null) ? $j['text'] : '')), 0, 12000); if ($r === '') throw new RuntimeException(t('لم يصل رد مفهوم من الذكاء الاصطناعي. أعد المحاولة.'));
    return ['text' => $r];
}
