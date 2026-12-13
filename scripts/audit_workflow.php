<?php
declare(strict_types=1);
// Read-only deployment audit; never changes business records or credentials.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require dirname(__DIR__) . '/bootstrap.php';
use App\Core\FundAudit;
use App\Core\Database;
try {
    $db = Database::connect();
    echo 'Driver: '.$db->getAttribute(PDO::ATTR_DRIVER_NAME).PHP_EOL;
    $queries = [
        'Pending project reviews with wrong reviewer/department' => "SELECT ar.id AS approval_id,p.id AS project_id,p.department_id,ar.reviewer_id,u.department_id AS reviewer_department,r.code AS reviewer_role FROM approval_records ar JOIN projects p ON p.id=ar.project_id JOIN users u ON u.id=ar.reviewer_id JOIN roles r ON r.id=u.role_id WHERE ar.decision='pending' AND (u.active<>1 OR u.id=p.owner_id OR NOT ((p.status='submitted' AND ar.stage='院系初审' AND r.code='secretary' AND u.department_id=p.department_id) OR (p.status='submitted' AND ar.stage='管理员终审' AND r.code='admin') OR (p.status='active' AND ar.stage='中期检查' AND r.code='secretary' AND u.department_id=p.department_id) OR (p.status='closing' AND ar.stage='结项验收' AND r.code='admin')))",
        'Submitted projects without pending review' => "SELECT p.id,p.code FROM projects p WHERE p.status='submitted' AND NOT EXISTS (SELECT 1 FROM approval_records ar WHERE ar.project_id=p.id AND ar.decision='pending')",
        'Closing projects without pending closure review' => "SELECT p.id,p.code FROM projects p WHERE p.status='closing' AND NOT EXISTS (SELECT 1 FROM approval_records ar WHERE ar.project_id=p.id AND ar.stage='结项验收' AND ar.decision='pending')",
        'Submitted achievements without pending review' => "SELECT a.id,a.title FROM achievements a WHERE a.status='submitted' AND NOT EXISTS (SELECT 1 FROM approval_records ar WHERE ar.achievement_id=a.id AND ar.decision='pending')",
        'Pending achievement reviews with wrong reviewer/department' => "SELECT ar.id AS approval_id,a.id AS achievement_id,a.department_id,ar.reviewer_id,u.department_id AS reviewer_department FROM approval_records ar JOIN achievements a ON a.id=ar.achievement_id JOIN users u ON u.id=ar.reviewer_id JOIN roles r ON r.id=u.role_id WHERE ar.decision='pending' AND (u.active<>1 OR u.id=a.owner_id OR a.status<>'submitted' OR ar.stage<>'成果审核' OR r.code<>'secretary' OR u.department_id<>a.department_id)",
        'Departments without active secretary' => "SELECT d.id,d.name FROM departments d WHERE NOT EXISTS (SELECT 1 FROM users u JOIN roles r ON r.id=u.role_id WHERE u.department_id=d.id AND u.active=1 AND r.code='secretary')",
    ];
    foreach($queries + FundAudit::QUERIES as $name=>$sql) {
        $rows=$db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        echo PHP_EOL.$name.': '.count($rows).PHP_EOL;
        foreach($rows as $row) echo json_encode($row,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;
    }
    echo PHP_EOL.'Read-only audit finished. No data modified.'.PHP_EOL;
} catch(Throwable $e) {
    fwrite(STDERR,'Audit failed: '.$e->getMessage().PHP_EOL); exit(1);
}
