<?php
// التقويم عرضٌ داخل صفحة المنشورات. تبقى الفلاتر المرسلة في الرابط القديم
redirect(url('posts', ['view' => 'cal'] + array_filter(array_intersect_key($_GET, array_flip(['status', 'q', 'from', 'to', 'sort'])), 'is_string')));
