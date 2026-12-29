# دخول مستخدمي الشركات من نظام خارجي

يفتح مستخدم الشركة مساحته هنا من نظامه بضغطة، بصلاحيات دوره كاملة. لا تعمل أي شركة قبل موافقة مدير المنصة.

`POST /link_api`، والجسم JSON فيه `op`، والترويسة `Authorization: Bearer aip_sys_…`. يُستدعى من خادم النظام فقط، ولا يوضع المفتاح في المتصفح أو التطبيق.
الرد `{"ok":true,"data":{…}}` أو `{"ok":false,"error":{"code":"…"}}`. الحد 120 طلبًا في الدقيقة.

## 1. ربط الشركة
- **شركة موجودة هنا:** يطلب مالكها الربط من «الإعدادات العامة ← الدخول من نظام آخر». بعد الموافقة يظهر له رمز شركته `co_…`، فيضعه في النظام.
- **شركة جديدة:** `company.request` مع `ref` (رقمها عندكم) و`name` و`owner: {id, name, email}`، واختياريًا `timezone` و`country`. يرد بـ`company` و`status: pending`. النداء نفسه بالرقم نفسه آمن للتكرار.

`company.status` مع `company` أو `ref`: الحالة `pending` أو `approved` أو `rejected` أو `stopped` أو `cancelled` (أوقفتها الشركة)، و`can_login`.

## 2. دخول مستخدم
`user.login` مع `company` و`user: {id, name, email}`. يرد بـ`url` صالح مرة واحدة. حوّل متصفح المستخدم إليه فورًا (60 ثانية)، ولا تحفظه.
- `id` ثابت لا يتغير للمستخدم؛ هو هويته، لا البريد.
- `needs_confirm: true`: للبريد حساب سابق هنا. يسجّل صاحبه الدخول بنفسه ويوافق (الرابط 15 دقيقة).

## 3. إدارة المستخدمين
`user.remove` مع `company` و`user_id`: يمنع دخوله ويخرجه فورًا. `still_member: true` تعني أنه كان عضوًا قبل الربط فبقيت عضويته. `users.list` مع `company`: يعيد حتى 500 مستخدم. إن كانت `has_more` تساوي `true` فأعد النداء مع `after` بقيمة `next`.

## الأخطاء
`unauthorized` 401 · `company_unknown` 404 · `company_pending|rejected|stopped|cancelled`، `system_off`، `workspace_blocked`، `user_blocked`، `member_removed`، `users_limit`، `owner_protected` 403 · `busy` 409 (أعد المحاولة) · `role_missing` 409 · `owner_email` 403 (بريد المالك يختلف عن البريد الذي ووفق عليه) · `rate_limited` 429 · `bad_…` 422
