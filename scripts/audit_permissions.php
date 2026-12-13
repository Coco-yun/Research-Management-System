<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require dirname(__DIR__).'/bootstrap.php';
use App\Core\Database;
try {
 $db=Database::connect();
 echo 'Driver: '.$db->getAttribute(PDO::ATTR_DRIVER_NAME).PHP_EOL;
 $queries=[
 'Roles and active user counts'=>"SELECT r.id,r.code,COUNT(u.id) AS active_users FROM roles r LEFT JOIN users u ON u.role_id=r.id AND u.active=1 GROUP BY r.id,r.code ORDER BY r.id",
 'Permission catalog'=>'SELECT code FROM permissions ORDER BY code',
 'Role permission assignments'=>'SELECT r.code AS role,p.code AS permission FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id ORDER BY r.code,p.code',
 'Roles without dashboard.view'=>"SELECT r.code FROM roles r WHERE NOT EXISTS (SELECT 1 FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=r.id AND p.code='dashboard.view')",
 'Active accounts with unsupported roles'=>"SELECT u.id,r.code FROM users u JOIN roles r ON r.id=u.role_id WHERE u.active=1 AND r.code NOT IN ('admin','secretary','researcher')",
 'Project owner department mismatch'=>'SELECT p.id,p.owner_id FROM projects p JOIN users u ON u.id=p.owner_id WHERE p.department_id<>u.department_id',
 'Achievement owner department mismatch'=>'SELECT a.id,a.owner_id FROM achievements a JOIN users u ON u.id=a.owner_id WHERE a.department_id<>u.department_id',
 'Closing or completed projects with pending expenses'=>"SELECT p.id AS project_id,e.id AS expense_id FROM projects p JOIN fund_budgets b ON b.project_id=p.id JOIN fund_expenses e ON e.budget_id=b.id WHERE p.status IN ('closing','closed','archived') AND e.status='submitted'",
 ];
 foreach($queries as $label=>$sql){$rows=$db->query($sql)->fetchAll(PDO::FETCH_ASSOC);echo PHP_EOL.$label.': '.count($rows).PHP_EOL;foreach($rows as $row)echo json_encode($row,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR).PHP_EOL;}
 echo PHP_EOL.'Read-only permission audit finished. No data modified.'.PHP_EOL;
} catch(Throwable $e){fwrite(STDERR,'Audit failed: '.$e->getMessage().PHP_EOL);exit(1);}
