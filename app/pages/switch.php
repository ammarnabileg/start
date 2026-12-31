<?php
/** التنقل بين الشركات */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    foreach (user_workspaces(true) as $w) {
        if ((int)$w['id'] !== $id) continue;
        $_SESSION['ws'] = $id; if (empty($_SESSION['impersonator'])) save_setting('last_ws_u' . (int)current_user()['id'], (string)$id); // تُفتح هي نفسها بعد الدخول من جديد
        unset($_SESSION['mcp_new_token'], $_SESSION['acc_before']); // ما يخص الشركة السابقة لا ينتقل معه
        if (!ws_access_state($w)['ok']) redirect(url('ws_status', ['id' => $id]));
        flash('success', t('فُتحت شركة %s.', $w['name']));
        if (($aw = away_to($_POST)) !== '') redirect($aw);
        redirect(url(($_POST['to'] ?? '') === 'settings' && can('settings.manage') ? 'settings' : 'dashboard'));
    }
    flash('error', t('لست عضوًا في هذه الشركة، أو أُزيلت عضويتك منها.'));
    redirect(url('workspaces'));
}
redirect(url('dashboard'));
