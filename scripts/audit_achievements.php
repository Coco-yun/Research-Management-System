<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(403); exit; }
require dirname(__DIR__).'/bootstrap.php';
use App\Core\Database;
try {
    $db=Database::connect();
    echo 'Driver: '.$db->getAttribute(PDO::ATTR_DRIVER_NAME).PHP_EOL;
    $queries=[
        'Achievements by type'=>"SELECT type, COUNT(*) AS total FROM achievements GROUP BY type ORDER BY type",
        'Achievements by status'=>"SELECT status, COUNT(*) AS total FROM achievements GROUP BY status ORDER BY status",
        'Invalid owner department'=>"SELECT a.id FROM achievements a JOIN users u ON u.id=a.owner_id WHERE a.department_id<>u.department_id",
        'Submitted without exactly one pending achievement review'=>"SELECT a.id FROM achievements a WHERE a.status='submitted' AND (SELECT COUNT(*) FROM approval_records ar WHERE ar.achievement_id=a.id AND ar.stage='成果审核' AND ar.decision='pending')<>1",
        'Pending achievement reviews with invalid stage, status or reviewer'=>"SELECT ar.id FROM approval_records ar JOIN achievements a ON a.id=ar.achievement_id JOIN users u ON u.id=ar.reviewer_id JOIN roles r ON r.id=u.role_id WHERE ar.decision='pending' AND (ar.stage<>'成果审核' OR a.status<>'submitted' OR u.active<>1 OR u.id=a.owner_id OR r.code<>'secretary' OR u.department_id<>a.department_id)",
        'Author order gaps'=>"SELECT achievement_id FROM achievement_authors GROUP BY achievement_id HAVING MIN(author_order)<>1 OR MAX(author_order)<>COUNT(*)",
        'Historical records without author rows (informational)'=>"SELECT a.id FROM achievements a WHERE NOT EXISTS (SELECT 1 FROM achievement_authors aa WHERE aa.achievement_id=a.id)",
        'Records with authors but owner absent (informational)'=>"SELECT a.id FROM achievements a WHERE EXISTS (SELECT 1 FROM achievement_authors aa WHERE aa.achievement_id=a.id) AND NOT EXISTS (SELECT 1 FROM achievement_authors aa WHERE aa.achievement_id=a.id AND aa.user_id=a.owner_id)",
        'Project achievement links (informational)'=>"SELECT project_id,achievement_id FROM project_achievements ORDER BY project_id,achievement_id"
    ];
    foreach($queries as $label=>$sql){$rows=$db->query($sql)->fetchAll(PDO::FETCH_ASSOC);echo PHP_EOL.$label.': '.count($rows).PHP_EOL;foreach($rows as $row) echo json_encode($row,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL;}
    echo PHP_EOL.'Read-only audit finished. No data modified.'.PHP_EOL;
} catch(Throwable $e){fwrite(STDERR,'Audit failed: '.$e->getMessage().PHP_EOL);exit(1);}
