<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use App\Core\Database;
if(PHP_SAPI!=='cli') exit(1);
try {
    $db=Database::connect();
    echo 'Driver: '.$db->getAttribute(PDO::ATTR_DRIVER_NAME).PHP_EOL;
    $queries=[
        'projects'=>'SELECT id,owner_id,department_id,status FROM projects WHERE 1=0',
        'project_members'=>'SELECT project_id,user_id,member_role FROM project_members WHERE 1=0',
        'project_progress'=>'SELECT id,project_id,author_id,content,percent,created_at FROM project_progress WHERE 1=0',
        'project_milestones'=>'SELECT id,project_id,name,due_date,status FROM project_milestones WHERE 1=0',
        'users'=>'SELECT id,role_id,department_id,active FROM users WHERE 1=0',
        'roles'=>'SELECT id,code FROM roles WHERE 1=0',
        'operation_logs'=>'SELECT user_id,action,detail,created_at FROM operation_logs WHERE 1=0',
    ];
    foreach($queries as $name=>$sql){$db->query($sql);echo "PASS: $name schema\n";}
    echo "Read-only schema check finished. No data modified.\n";
} catch(Throwable $e){fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL);exit(1);}
