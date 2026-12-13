<?php
declare(strict_types=1);
if(PHP_SAPI !== 'cli') {http_response_code(403);exit(1);}
$root=__DIR__;chdir($root);$dir=$root.'/reports';if(!is_dir($dir)&&!mkdir($dir,0775,true))exit(1);
$report=$dir.'/Backend12_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.txt';
function logLine(string $s):void{global $report;echo $s.PHP_EOL;file_put_contents($report,$s.PHP_EOL,FILE_APPEND|LOCK_EX);}
$fail=0;$warn=0;
function check(bool $ok,string $label,bool $warning=false):void{global $fail,$warn;if(!$ok){if($warning)$warn++;else $fail++;}logLine(($ok?'PASS':($warning?'WARN':'FAIL')).': '.$label);}
function runPhp(string $file):?string{global $root;if(!is_file($file)){check(false,'Missing '.$file);return null;}$cmd=[PHP_BINARY];if(php_ini_loaded_file())array_push($cmd,'-c',php_ini_loaded_file());$cmd[]=$file;if(str_ends_with($file,'/deploy.php'))$cmd[]='--verify';$p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['redirect',1]],$pipes,$root,null,['bypass_shell'=>true]);if(!is_resource($p)){check(false,'Cannot start '.$file);return null;}fclose($pipes[0]);$raw=stream_get_contents($pipes[1]);fclose($pipes[1]);$code=proc_close($p);logLine('---- '.basename($file).' ----');logLine(trim($raw));check($code===0,'Exit code '.$code.' for '.basename($file));return $code===0?$raw:null;}
logLine('Backend12 final acceptance: read-only business audits; no repair, migration or reset.');
logLine('PHP '.PHP_VERSION.'; ini: '.(php_ini_loaded_file()?:'none'));
foreach(['pdo_mysql','pdo_sqlite','fileinfo','json'] as $ext)check(extension_loaded($ext),'PHP extension '.$ext);
check(class_exists('ZipArchive'),'ZipArchive / Office uploads enabled',true);
$raw=runPhp($root.'/backend11b_patch/deploy.php');check($raw!==null&&str_contains($raw,'installed 11 files verified'),'Backend11B installed verification');
foreach(['audit_permissions.php','audit_workflow.php','audit_achievements.php','audit_funds.php'] as $name){$raw=runPhp($root.'/scripts/'.$name);if($raw!==null){check(str_contains($raw,'Driver: mysql'),'Audit uses MySQL: '.$name);check(str_contains($raw,'Read-only'),'Audit completion: '.$name);}}
logLine('Audit execution success does not certify zero anomalies. Review all counts and informational historical records.');
foreach(['/api/v1/health','/frontend/index.html'] as $path){$url='http://127.0.0.1:8088'.$path;$ctx=stream_context_create(['http'=>['timeout'=>5,'ignore_errors'=>true,'follow_location'=>0]]);$http_response_header=[];$body=@file_get_contents($url,false,$ctx);$status=$http_response_header[0]??'';$ok=is_string($body)&&preg_match('~^HTTP/\S+ 200\b~',$status);if($path==='/api/v1/health'){$data=json_decode(is_string($body)?$body:'',true)['data']??[];$ok=$ok&&($data['database']??null)==='connected'&&($data['driver']??null)==='mysql';if($ok)logLine('Live health PHP: '.($data['phpVersion']??'unknown'));}else{$ok=$ok&&stripos($body,'<html')!==false;}check((bool)$ok,'Live HTTP '.$path);}
logLine('Manual pending: three-role browser workflows, Office upload, backup/restore rehearsal.');
logLine("SUMMARY: $fail failed execution checks; $warn warnings. See audit counts separately.");logLine('Report: '.$report);exit($fail?1:0);
