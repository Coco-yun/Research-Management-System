<?php
declare(strict_types=1);
// Test fixture only: caller must supply disposable SQLite PDO.
function seedRbacFixture(PDO $db): void {
    if($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite') throw new RuntimeException('SQLite fixture only');
    $roles = [1=>['achievements.edit','achievements.view','admin.manage','announcements.edit','announcements.view','approvals.decide','approvals.view','dashboard.view','funds.allocations.manage','funds.budgets.manage','funds.expenses.manage','funds.view','notifications.view','projects.edit','projects.view','researchers.view','todos.manage'],2=>['achievements.edit','achievements.view','announcements.edit','announcements.view','approvals.decide','approvals.view','dashboard.view','funds.allocations.manage','funds.budgets.manage','funds.expenses.manage','funds.view','notifications.view','projects.edit','projects.view','researchers.view','todos.manage'],3=>['achievements.edit','achievements.view','announcements.view','approvals.view','dashboard.view','funds.expenses.manage','funds.view','notifications.view','projects.edit','projects.view','researchers.view','todos.manage']];
    $insert=$db->prepare('INSERT INTO permissions(code) VALUES (?)');
    $grant=$db->prepare('INSERT INTO role_permissions(role_id,permission_id) SELECT ?,id FROM permissions WHERE code=?');
    foreach($roles[1] as $code) $insert->execute([$code]);
    foreach($roles as $role=>$codes) foreach($codes as $code) $grant->execute([$role,$code]);
}
