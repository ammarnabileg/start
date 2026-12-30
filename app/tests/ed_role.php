<?php
/** للاختبارات: دور مخصص بصلاحيات النشر والرد في هذه الشركة */
function ed_role(int $wid): string
{
    static $c = [];
    if (isset($c[$wid])) return $c[$wid];
    db()->prepare('INSERT INTO workspace_roles (workspace_id, name, permissions) VALUES (?, ?, ?)')->execute([$wid, 'Publisher', json_encode(['posts.view', 'posts.create', 'posts.manage', 'crm.view', 'inbox.reply', 'comments.reply', 'whatsapp.view', 'analytics.view', 'ai.use', 'ads.view', 'gmb.view', 'phone.view', 'accounts.view'])]);
    return $c[$wid] = 'r' . (int)db()->lastInsertId();
}
