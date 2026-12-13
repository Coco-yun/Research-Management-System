<?php
declare(strict_types=1);
// Targeted repair for project 105 only. Default mode is read-only preview.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require dirname(__DIR__) . '/bootstrap.php';
use App\Core\Database;
if (count($argv)>2 || (isset($argv[1]) && !in_array($argv[1], ['--preview','--apply'], true))) {
    fwrite(STDERR,"Usage: php scripts/repair_closure_workflow.php [--preview|--apply]\n"); exit(2);
}
$apply=($argv[1]??'--preview')==='--apply';
function rows(PDO $db,string $sql,array $args=[]): array {
    $s=$db->prepare($sql); $s->execute($args); return $s->fetchAll(PDO::FETCH_ASSOC);
}
function report(string $msg,array $data=[]): void {
    echo $msg.($data?' '.json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR):'').PHP_EOL;
}
try {
    $db=Database::connect();
    if ($db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') throw new RuntimeException('This repair requires MySQL.');
    $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    report('Mode: '.($apply?'APPLY':'PREVIEW'));
    report('Database: '.(string)$db->query('SELECT DATABASE()')->fetchColumn());
    $db->beginTransaction();
    $lock=$apply?' FOR UPDATE':'';
    $p=rows($db,'SELECT id,code,owner_id,department_id,status FROM projects WHERE id=?'.$lock,[105])[0]??null;
    if (!$p || $p['code']!=='KY-2023-031') throw new RuntimeException('BLOCKED: target project missing or code mismatch.');
    report('Project:', $p);
    if ($p['status']!=='closing') throw new RuntimeException('BLOCKED: project is not closing.');
    $history=rows($db,'SELECT id,reviewer_id,stage,decision FROM approval_records WHERE project_id=? ORDER BY id DESC'.$lock,[105]);
    report('Approval history:', $history);
    $pending=array_values(array_filter($history,fn($r)=>$r['decision']==='pending'));
    $valid=rows($db,"SELECT u.id,u.username FROM users u JOIN roles r ON r.id=u.role_id WHERE u.active=1 AND r.code='admin' AND u.id<>? ORDER BY u.id".$lock,[$p['owner_id']]);
    report('Eligible administrators:', $valid);
    if ($pending) {
        if (count($pending)===1 && $pending[0]['stage']==='结项验收' && in_array((int)$pending[0]['reviewer_id'],array_map(fn($r)=>(int)$r['id'],$valid),true)) {
            $db->rollBack(); report('Already valid. No data modified. Planned: 0; blocked: 0'); exit(0);
        }
        throw new RuntimeException('BLOCKED: conflicting or invalid pending approval.');
    }
    $closure=array_values(array_filter($history,fn($r)=>$r['stage']==='结项验收'));
    if ($closure) throw new RuntimeException('BLOCKED: previous closure approval exists; inspect history before recreating.');
    if (!$valid) throw new RuntimeException('BLOCKED: no eligible administrator.');
    $reviewer=(int)$valid[0]['id'];
    report('PLAN: create pending closure review.', ['project_id'=>105,'reviewer_id'=>$reviewer,'stage'=>'结项验收','decision'=>'pending']);
    if (!$apply) {
        $db->rollBack(); report('No data modified. Planned: 1; blocked: 0'); exit(0);
    }
    // Require transactional tables for all writes and relevant locking reads.
    $tables=rows($db,"SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('projects','users','roles','approval_records','operation_logs','notifications')");
    if (count($tables)!==6 || array_filter($tables,fn($t)=>strtolower((string)$t['engine'])!=='innodb')) throw new RuntimeException('BLOCKED: required tables are missing or not InnoDB.');
    $s=$db->prepare("INSERT INTO approval_records (project_id,reviewer_id,stage,decision,comment) VALUES (?,?,'结项验收','pending','')");
    $s->execute([105,$reviewer]);
    if ($s->rowCount()!==1) throw new RuntimeException('Expected exactly one approval insert.');
    $id=$db->lastInsertId();
    $db->prepare('INSERT INTO operation_logs (user_id,action,detail) VALUES (NULL,?,?)')->execute(['CLI workflow repair','project 105: created closure approval '.$id.' reviewer '.$reviewer]);
    $db->prepare('INSERT INTO notifications (user_id,body) VALUES (?,?)')->execute([$reviewer,'历史科研结项审批记录已修复，请查看待办审批。']);
    $db->commit(); report('Committed changes: 1', ['approval_id'=>$id,'reviewer_id'=>$reviewer]);
    report('Project status, existing approvals, expenses and user roles untouched.');
} catch (Throwable $e) {
    if (isset($db)&&$db->inTransaction()) $db->rollBack();
    fwrite(STDERR,'Repair failed: '.$e->getMessage().PHP_EOL); exit(1);
}
