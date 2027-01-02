<?php /* قسم «المراجعة والأسئلة» في قاعدة المعرفة. يُحمَّل لمن يملك التعديل فقط */
$who = array_column(crm_members(), 'name', 'id'); $due = array_filter($revw, function ($x) { return $x['due']; }); uasort($revw, function ($a, $b) { return $a['t'] <=> $b['t']; }); ?>
        <section data-kb="care" class="card p-5 hidden kbc">
          <h3 class="font-semibold text-ink-900"><?= e(t('المراجعة والأسئلة')) ?></h3>
          <p class="text-sm text-ink-500 mt-1"><?= e(t('ما ينقص قاعدة المعرفة وما يحتاج إلى تأكيد. لا يستهلك هذا القسم رصيد الذكاء الاصطناعي، ولا يغيّر شيئًا من تلقاء نفسه.')) ?></p>

          <div class="kbc-b" id="kbc-asks">
            <h4><?= e(t('أسئلة حوّلها الرد الذكي إلى الفريق')) ?> <span class="badge" data-asks-n <?= $asks ? '' : 'hidden' ?>><?= count($asks) ?></span></h4>
            <p class="kbc-h"><?= e(t('الأكثر تكرارًا أولًا. اكتب الإجابة فتُضاف إلى الأسئلة الشائعة، ويجيب عنها المساعد بعد ذلك. تُحذف الأرقام والروابط من نص العميل.')) ?></p>
            <?php foreach ($asks as $x): ?>
            <div class="kbc-ask" data-k="<?= e($x['k']) ?>">
              <div class="kbc-q"><b dir="auto"><?= e($x['q']) ?></b><?php if ($x['n'] > 1): ?><span class="badge badge-amber"><?= e(t('عدد المرات: %s', (string)$x['n'])) ?></span><?php endif; ?></div>
              <small><?= e($x['ch'] === 'comment' ? t('تعليق عام') : t('رسالة خاصة')) ?> · <?= e(act_ago(gmdate('Y-m-d H:i:s', $x['t']))) ?><?php if ($x['why'] !== ''): ?> · <bdi><?= e($x['why']) ?></bdi><?php endif; ?></small>
              <div class="kbc-f" hidden>
                <label><span class="label"><?= e(t('السؤال')) ?></span><input class="input text-sm" data-q maxlength="300" dir="auto" value="<?= e($x['q']) ?>"></label>
                <label><span class="label"><?= e(t('الإجابة')) ?></span><textarea class="input text-sm" data-a rows="3" maxlength="1500" dir="auto"><?= e($x['a']) ?></textarea></label>
                <?php if ($x['a'] !== ''): ?><p class="kbc-h"><?= e(t('هذه إجابة كتبها فريقك لعميل. راجعها قبل إضافتها.')) ?></p><?php endif; ?>
                <div class="flex gap-2"><button type="button" class="btn-primary !py-1.5 !text-xs" data-add><?= e(t('أضف إلى الأسئلة الشائعة')) ?></button><button type="button" class="btn-ghost !py-1.5 !text-xs" data-cancel><?= e(t('إلغاء')) ?></button></div>
              </div>
              <div class="kbc-a flex gap-2"><button type="button" class="btn-ghost !py-1.5 !text-xs" data-open><?= e(t('أضف الإجابة')) ?></button><button type="button" class="btn-ghost !py-1.5 !text-xs" data-skip><?= e(t('لا يحتاج إجابة')) ?></button></div>
            </div>
            <?php endforeach; ?>
            <p class="kbc-e" data-asks-e <?= $asks ? 'hidden' : '' ?>><?= e(t('لا توجد أسئلة تنتظر إجابة.')) ?></p>
          </div>

          <div class="kbc-b">
            <h4><?= e(t('آخر مراجعة لكل قسم')) ?></h4>
            <p class="kbc-h"><?= e(t('تُعدّ الأقسام التي مضى عليها أكثر من %s يومًا بلا تعديل أو تأكيد محتاجة إلى مراجعة.', (string)KBR_DAYS)) ?></p>
            <?php if (!$revw): ?><p class="kbc-e"><?= e(t('لا توجد أقسام فيها بيانات بعد.')) ?></p><?php endif; ?>
            <?php foreach ($revw as $k => $x): ?>
            <div class="kbc-r" data-sec="<?= e($k) ?>">
              <button type="button" data-kb-go="<?= e($k) ?>"><?= e($schema[$k]['label']) ?></button>
              <span data-st class="badge <?= $x['due'] ? 'badge-amber' : 'badge-green' ?>"><?= e($x['due'] ? t('يحتاج إلى مراجعة') : t('محدَّث')) ?></span>
              <small data-at><?= e(fmt_date(date('Y-m-d H:i:s', $x['t']), 'd/m/Y')) ?><?php if ($x['by'] && isset($who[$x['by']])): ?> · <bdi><?= e($who[$x['by']]) ?></bdi><?php endif; ?></small>
              <button type="button" class="btn-ghost !py-1.5 !text-xs" data-ok><?= e(t('راجعته وهو صحيح')) ?></button>
            </div>
            <?php endforeach; ?>
            <label class="kbc-sw"><input type="checkbox" id="kbc-bell" <?= kbr_bell_on($wid) ? 'checked' : '' ?>> <span><?= e(t('ذكّرنا داخل المنصة حين يحتاج قسم إلى مراجعة (مرة كل 90 يومًا على الأكثر، بلا بريد).')) ?></span></label>
          </div>

          <div class="kbc-b">
            <h4><?= e(t('معلومات قد تكون متعارضة')) ?></h4>
            <p class="kbc-h"><?= e(t('يقارن الأسعار وأرقام الهاتف والأسئلة المكررة بين الأقسام والملفات المفعّلة. النتائج للمراجعة فقط، وقد يكون بعضها صحيحًا، كسعر قديم في عرض سابق. لا يقارن ساعات العمل ولا نصوص الوصف.')) ?></p>
            <button type="button" id="kbc-scan" class="btn-ghost border border-ink-200"><?= ui_icon('search', 'w-4 h-4') ?><?= e(t('افحص الآن')) ?></button>
            <div id="kbc-out" role="status"></div>
          </div>
          <script<?= csp_nz() ?>>window.KBC = <?= json_encode(['today' => fmt_date(date('Y-m-d H:i:s'), 'd/m/Y'), 'ok' => t('محدَّث'), 'dup' => t('هذا السؤال موجود في الأسئلة الشائعة. عدّل إجابته هناك.'), 'need' => t('اكتب السؤال والإجابة أولًا.'), 'added' => t('أُضيفت الإجابة إلى الأسئلة الشائعة.'), 'wait' => t('جارٍ الفحص…'), 'none' => t('لم نجد تعارضًا. عدد الملفات المفحوصة: %s'), 'found' => t('نتائج للمراجعة: %s، والملفات المفحوصة: %f'), 'cut' => t('ملفات كبيرة لم تُفحص كاملة: %s'), 'price' => t('سعران مختلفان'), 'phone' => t('رقم غير موجود في بيانات التواصل'), 'faq' => t('إجابتان للسؤال نفسه'), 'hide' => t('ليس تعارضًا'), 'err' => t('تعذّر التنفيذ. حاول مرة أخرى.')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
        </section>
