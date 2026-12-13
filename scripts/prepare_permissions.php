<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit(1);
require dirname(__DIR__).'/bootstrap.php';
use App\Core\Database;
use App\Core\PermissionPlan;
$mode=$argv[1]??'--preview';
if(!in_array($mode,['--preview','--apply'],true)||$argc>2){fwrite(STDERR,"Use --preview or --apply\n");exit(1);}
try {
    $db=Database::connect();
    if($mode==='--apply') $db->beginTransaction();
    $lock=$mode==='--apply'&&$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';
    $roles=$db->query('SELECT id,code FROM roles ORDER BY id'.$lock)->fetchAll(PDO::FETCH_KEY_PAIR);
    $roles=array_flip($roles);
    foreach(PermissionPlan::ADD as $r=>$codes) if(!isset($roles[$r])) throw new RuntimeException('Missing role: '.$r);
    $perms=array_flip($db->query('SELECT id,code FROM permissions ORDER BY id'.$lock)->fetchAll(PDO::FETCH_KEY_PAIR));
    $rows=$db->query('SELECT r.code AS role,p.code AS permission FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id')->fetchAll(PDO::FETCH_ASSOC);
    $existing=[];foreach($rows as $row)$existing[$row['role']][]=$row['permission'];
    $missing=PermissionPlan::missing($existing);$new=[];
    foreach(PermissionPlan::ADD as $codes)foreach($codes as $code)if(!isset($perms[$code]))$new[$code]=true;
    echo 'Mode: '.$mode.PHP_EOL.'Driver: '.$db->getAttribute(PDO::ATTR_DRIVER_NAME).PHP_EOL;
    foreach(array_keys($new) as $code)echo 'ADD permission '.$code.PHP_EOL;
    foreach($missing as [$role,$code])echo 'GRANT '.$role.' '.$code.PHP_EOL;
    echo 'Missing permissions: '.count($new).PHP_EOL.'Missing assignments: '.count($missing).PHP_EOL;
    if($mode==='--apply'){
        $stmt=$db->prepare('INSERT INTO permissions(code) VALUES(?)');
        foreach(array_keys($new) as $code){$stmt->execute([$code]);$perms[$code]=(int)$db->lastInsertId();}
        $stmt=$db->prepare('INSERT INTO role_permissions(role_id,permission_id) VALUES(?,?)');
        foreach($missing as [$role,$code])$stmt->execute([$roles[$role],$perms[$code]]);
        $db->commit();echo 'Committed additive permission changes only.'.PHP_EOL;
    }else echo 'Preview only; no data modified.'.PHP_EOL;
}catch(Throwable $e){if(isset($db)&&$db->inTransaction())$db->rollBack();fwrite(STDERR,'Failed: '.$e->getMessage().PHP_EOL);exit(1);}
