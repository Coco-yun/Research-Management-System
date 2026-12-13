<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__);$mode=$argv[1]??'--preview';if(!in_array($mode,['--preview','--apply'],true))exit(2);
$dir=$root.'/reports';if(!is_dir($dir))mkdir($dir,0700,true);$report=$dir.'/Backend10_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.txt';
function out(string $s):void{global $report;echo $s.PHP_EOL;file_put_contents($report,$s.PHP_EOL,FILE_APPEND);}
function digest(string $p):string{return hash('sha256',trim(str_replace("\r\n","\n",(string)file_get_contents($p))));}
function requireOk(bool $b,string $s):void{if(!$b)throw new RuntimeException($s);out('PASS: '.$s);}
function runCheck(array $args):void{global $root;$cmd=[PHP_BINARY];if(php_ini_loaded_file())array_push($cmd,'-c',php_ini_loaded_file());$cmd=array_merge($cmd,$args);$p=proc_open($cmd,[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['pipe','w'],2=>['redirect',1]],$pipes,$root,null,['bypass_shell'=>true]);if(!is_resource($p))throw new RuntimeException('Cannot start check');$raw=stream_get_contents($pipes[1]);fclose($pipes[1]);$code=proc_close($p);out(trim($raw));if($code!==0||preg_match('/(?:^|\R)(?:FAIL:|PHP Fatal error:|WARNING:|PHP Warning:)/i',$raw))throw new RuntimeException('Check failed: '.end($args));}
$lock=fopen($dir.'/.backend10.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){out('FAIL: another deployment running');exit(1);}
$exit=0;
try{
 out('Backend10 deployment and frontend inventory '.$mode);$pkg=$root.'/backend10';$target=$root.'/app/Controllers/Api/AllocationController.php';$candidate=$pkg.'/AllocationController.php';$h=json_decode(file_get_contents($pkg.'/hashes.json'),true,512,JSON_THROW_ON_ERROR);
 requireOk(digest($candidate)===$h['new']&&digest($pkg.'/migration.sql')===$h['sql'],'tested candidate and migration verified');
 requireOk(in_array(digest($target),[$h['old'],$h['new']],true),'installed controller matches known version');runCheck(['-l',$candidate]);
 require $root.'/bootstrap.php';$db=\App\Core\Database::connect();requireOk($db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'&&$db->query('SELECT DATABASE()')->fetchColumn()==='research_system','production database identity verified');
 $exists=(int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='fund_allocation_requests'")->fetchColumn();out('Migration table exists: '.$exists);
 // Inventory only: never collect page contents, credentials, or query strings.
 $routes=require $root.'/routes/api.php';out('API route count: '.count($routes));$skip=['app','tests','scripts','database','storage','backups','reports','backend10','vendor','node_modules','.git'];$n=0;$hits=0;$paths=[];
 $walk=function(string $dir)use(&$walk,$root,$skip,&$n,&$hits,&$paths):void{foreach(new DirectoryIterator($dir) as $f){if($f->isDot()||$f->isLink())continue;if($f->isDir()){if(!in_array(strtolower($f->getFilename()),$skip,true))$walk($f->getPathname());continue;}if(!in_array(strtolower($f->getExtension()),['html','htm','js','mjs','ts','vue','jsx','tsx'],true)||$f->getSize()>4000000)continue;$n++;$rel=str_replace('\\','/',substr($f->getPathname(),strlen($root)+1));$paths[]=$rel;$src=file_get_contents($f->getPathname());if(preg_match_all('~(?:/api/v1/|/api/)[a-zA-Z0-9_/{}/.\-]+~',$src,$m)){foreach(array_unique($m[0]) as $ep){out('API literal: '.$rel.' => '.$ep);$hits++;}}}};
 $walk($root);out('Frontend files: '.$n.'; API literals: '.$hits);foreach($paths as $p)out('Frontend path: '.$p);
 if($mode==='--preview'){out('PREVIEW ONLY: no business data, schema or controller changes.');}
 else{
  $backup=$root.'/backups/Backend10_'.date('Ymd_His').'_'.bin2hex(random_bytes(3));if(!mkdir($backup,0700,true)||!copy($target,$backup.'/AllocationController.php.bak')||digest($backup.'/AllocationController.php.bak')!==digest($target))throw new RuntimeException('Backup failed');out('Backup: '.$backup);
  if(!$exists){try{$db->exec(file_get_contents($pkg.'/migration.sql'));out('PASS: additive table created');}catch(PDOException $e){throw new RuntimeException('Migration refused; controller unchanged. Ask administrator to execute backend10/migration.sql in research_system. SQLSTATE '.$e->getCode());}}
  $cols=$db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLLATION_NAME FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='fund_allocation_requests' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_NUM);
  requireOk($cols===[['user_id','bigint unsigned','NO',null],['budget_id','bigint unsigned','NO',null],['key_hash','char(64)','NO','ascii_bin'],['payload_hash','char(64)','NO','ascii_bin'],['allocation_id','bigint unsigned','NO',null]],'migration column layout verified');
  $keys=$db->query("SELECT GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='fund_allocation_requests' AND non_unique=0 GROUP BY index_name")->fetchAll(PDO::FETCH_COLUMN);sort($keys);requireOk($keys===['allocation_id','user_id,budget_id,key_hash'],'unique keys verified');
  $fk=$db->query("SELECT CONCAT(column_name,':',referenced_table_name,':',referenced_column_name) FROM information_schema.key_column_usage WHERE table_schema=DATABASE() AND table_name='fund_allocation_requests' AND referenced_table_schema=DATABASE() ORDER BY column_name")->fetchAll(PDO::FETCH_COLUMN);requireOk($fk===['allocation_id:fund_allocations:id','budget_id:fund_budgets:id','user_id:users:id'],'foreign keys verified');
  requireOk($db->query("SELECT engine FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='fund_allocation_requests'")->fetchColumn()==='InnoDB','InnoDB verified');
  if(digest($target)!==$h['new']){if(!copy($candidate,$target)||digest($target)!==$h['new']){copy($backup.'/AllocationController.php.bak',$target);throw new RuntimeException('Controller installation failed; inspect backup');}}out('PASS: E3 controller installed');
  try{runCheck(['-l',$target]);foreach(['route_access_test.php','allocation_policy_test.php','fund_http_test.php','project_fund_http_test.php','rbac_http_test.php','dashboard_http_test.php'] as $f)runCheck([$root.'/tests/'.$f]);}catch(Throwable $e){if(!copy($backup.'/AllocationController.php.bak',$target)||digest($target)!==digest($backup.'/AllocationController.php.bak'))throw new RuntimeException('Rollback copy failed; restore backup manually');throw new RuntimeException('Regression failed; controller restored, additive table retained. '.$e->getMessage());}
  foreach(['audit_permissions.php','audit_workflow.php','audit_funds.php','audit_achievements.php'] as $f)runCheck([$root.'/scripts/'.$f]);out('PASS: deployment and targeted regression completed. Frontend browser acceptance pending.');
 }
}catch(Throwable $e){out('FAIL: '.$e->getMessage());$exit=1;}finally{out('Report: '.$report);flock($lock,LOCK_UN);fclose($lock);}exit($exit);
