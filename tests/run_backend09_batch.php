<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__);
$resume=($argv[1]??'')==='--resume-mysql';
if($argc>1&&(!$resume||$argc!==2))exit(2);
$secret=getenv('RESEARCH_TEST_PASSWORD');
if(!is_string($secret)||$secret===''){fwrite(STDERR,"Use Run_Backend09_Batch.cmd to enter the isolated account password.\n");exit(2);}
$dir=$root.'/reports';if(!is_dir($dir)&&!mkdir($dir,0700,true)){fwrite(STDERR,"Cannot create reports directory.\n");exit(2);}
$lock=fopen($dir.'/.backend09-batch.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){fwrite(STDERR,"Another batch is running.\n");exit(2);}
$report=$dir.'/Backend09_Batch_'.date('Ymd_His').'_'.bin2hex(random_bytes(3)).'.txt';
$fp=fopen($report,'xb');if(!$fp)throw new RuntimeException('Cannot create report');
$redact=static fn(string $s):string=>str_replace($secret,'[REDACTED]',$s);
$write=static function(string $s,bool $console=false)use($fp,$redact):void{$s=$redact($s);fwrite($fp,$s.PHP_EOL);fflush($fp);if($console)echo $s.PHP_EOL;};
$stats=['PASS'=>0,'FAIL'=>0,'WARN'=>0,'SKIP'=>0];
$record=static function(string $status,string $name,string $detail='')use(&$stats,$write):void{$stats[$status]++;$write("[$status] $name".($detail!==''?" - $detail":''),true);};
$run=static function(string $name,array $args,bool $mysql=false,?string $marker=null)use($root,$write,$record,$dir,$redact):string{
    $write("\n==== $name ====",true);
    $env=$mysql?null:getenv();if(!$mysql)unset($env['RESEARCH_TEST_PASSWORD']);
    $cmd=[PHP_BINARY];if(php_ini_loaded_file())array_push($cmd,'-c',php_ini_loaded_file());$cmd=array_merge($cmd,$args);
    $output=tempnam($dir,'run_');if($output===false){$record('FAIL',$name,'cannot allocate output file');return 'FAIL';}
    try {
        $p=proc_open($cmd,[0=>['file',PHP_OS_FAMILY==='Windows'?'NUL':'/dev/null','r'],1=>['file',$output,'w'],2=>['redirect',1]],$pipes,$root,$env,['bypass_shell'=>true]);
        if(!is_resource($p))throw new RuntimeException('Cannot start PHP process');
        $code=proc_close($p);$raw=(string)file_get_contents($output);$write(rtrim($raw));
        $write('Exit code: '.$code);
        $cleanup=preg_match('/WARNING: (?:isolated )?temporary directory remains/i',$raw)===1;
        $fatal=preg_match('/(?:^|\R)(?:FAIL:|BLOCKED:|PHP Fatal error:|Fatal error:|Uncaught |Cleanup failed:)/i',$raw)===1;
        $okMarker=$marker===null||str_contains($raw,$marker);
        if($name==='login_guard_test.php'){
            $expected=['attempt 1','attempt 2','attempt 3','attempt 4','attempt 5','case-insensitive sixth attempt blocked','other account available','other IP available','IP limit','window expiry','password policy'];
            preg_match_all('/^PASS: ([^\r\n]+)\r?$/m',$raw,$matches);
            $actual=array_map('trim',$matches[1]);sort($actual);sort($expected);$okMarker=$actual===$expected;
        }
        if($cleanup&&!$fatal&&$okMarker&&in_array($code,[0,1],true)){$record('WARN',$name,'business checks passed; temporary files remain');return 'WARN';}
        if($code!==0||$fatal||!$okMarker){$record('FAIL',$name,'see detailed output');return 'FAIL';}
        if(preg_match('/(?:^|\R)(?:PHP Warning:|Warning:|WARNING:)/i',$raw)){$record('WARN',$name,'see warning details');return 'WARN';}
        $record('PASS',$name);return 'PASS';
    }catch(Throwable $e){$record('FAIL',$name,$e->getMessage());return 'FAIL';}
    finally{@unlink($output);}
};
try {
    $write('Backend09 consolidated test report',true);$write('Started: '.date(DATE_ATOM));$write('PHP: '.PHP_VERSION.'; drivers: '.implode(', ',PDO::getAvailableDrivers()));
    $write('Scope: E2 current app, E3 disposable candidate, E4 current app, historical regression and read-only audits. No production schema changes.');
    if(!$resume){
    // Only known exact previous test file may be patched; preserve local customizations.
    $target=$root.'/tests/cross_module_transaction_http_test.php';$candidate=$root.'/tests/fixtures/cross_module_transaction_http_test_fixed.php';
    $before='5dbf0ac928530074fbceaf7edea5b83e8415f79b5c1ebfa6d14054a6a0dcd0a9';$after='c1be54bebed4824b458140425b919f9d68630852b452b795ab7c2ebd2dc52c74';
    if(is_file($target)&&is_file($candidate)&&hash_file('sha256',$candidate)===$after){
        $actual=hash_file('sha256',$target);
        if($actual===$after)$write('C3 test cleanup patch already installed.',true);
        elseif($actual===$before){
            $backup=$root.'/backups/Backend09_Batch_'.date('Ymd_His').'_'.bin2hex(random_bytes(3));
            if(!mkdir($backup,0700,true)||!copy($target,$backup.'/cross_module_transaction_http_test.php.bak')||hash_file('sha256',$backup.'/cross_module_transaction_http_test.php.bak')!==$before){$record('WARN','C3 cleanup patch','backup failed; original retained');}
            else {if(!copy($candidate,$target)||hash_file('sha256',$target)!==$after){if(!copy($backup.'/cross_module_transaction_http_test.php.bak',$target)||hash_file('sha256',$target)!==$before)throw new RuntimeException('Could not restore C3 test; manual backup available: '.$backup);$record('WARN','C3 cleanup patch','copy failed; backup restored');}else $write('C3 cleanup test patch applied; backup: '.$backup,true);}
        }else $record('WARN','C3 cleanup patch','local file differs; automatic overwrite refused');
    }else $record('WARN','C3 cleanup patch','expected files missing or invalid');
    // Lint all new/changed test sources before using them.
    foreach(['tests/mysql_fund_concurrency_test.php','tests/mysql_allocation_idempotency_candidate_test.php','tests/mysql_cross_module_concurrency_test.php','tests/fixtures/AllocationController_e3.php','tests/cross_module_transaction_http_test.php','tests/run_backend09_batch.php'] as $f){
        if(!is_file($root.'/'.$f)){$record('FAIL','lint '.$f,'file missing');continue;}$run('lint '.$f,['-l',$root.'/'.$f],false,'No syntax errors detected');
    }
    $known=[
      'scope_test.php'=>'PASS: 6 ', 'login_guard_test.php'=>'PASS: 11 ', 'project_lifecycle_test.php'=>'PASS: 55 ', 'project_execution_test.php'=>'PASS: 70 ',
      'achievement_management_test.php'=>'PASS: 51 ', 'achievement_reports_test.php'=>'PASS: 13 ', 'budget_policy_test.php'=>'PASS: 68 ',
      'allocation_policy_test.php'=>'PASS: 41 ', 'expense_policy_test.php'=>'PASS: 37 ', 'expense_approval_test.php'=>'PASS: 39 ',
      'fund_balances_test.php'=>'PASS: 40 ', 'fund_audit_test.php'=>'PASS: 12 ', 'permission_plan_test.php'=>'PASS: 10 ', 'route_access_test.php'=>'PASS: 101 ',
      'account_safety_test.php'=>'PASS: 19 ', 'rbac_http_test.php'=>'PASS: 22 isolated', 'account_safety_http_test.php'=>'PASS: 24 isolated',
      'achievement_http_test.php'=>'PASS: 44 isolated', 'fund_http_test.php'=>'PASS: 58 isolated', 'project_fund_http_test.php'=>'PASS: 19 isolated',
      'project_achievement_http_test.php'=>'PASS: 18 isolated', 'cross_module_transaction_http_test.php'=>'PASS: 25 isolated', 'dashboard_http_test.php'=>'PASS: 21 isolated'];
    foreach($known as $file=>$marker){if(!is_file($root.'/tests/'.$file)){$record('FAIL',$file,'expected test file missing');continue;}$run($file,[$root.'/tests/'.$file],false,$marker);}
    // Audit scripts only; never invoke install, seed, repair or --apply.
    foreach(['audit_permissions.php','audit_achievements.php','audit_workflow.php','audit_funds.php'] as $file){if(!is_file($root.'/scripts/'.$file)){$record('FAIL',$file,'audit script missing');continue;}$run($file.' (read-only)',[$root.'/scripts/'.$file],false,'Read-only');}
    }else{
        $write('Resume mode: prior successful checks not repeated; this report covers login guard and MySQL only.',true);
        $run('login_guard_test.php',[$root.'/tests/login_guard_test.php'],false);
    }
    $mysqlTests=[
      'mysql_isolation_test.php'=>'PASS: 8 isolated MySQL environment checks',
      'mysql_fund_concurrency_test.php'=>'isolated MySQL fund concurrency checks; live business database not selected.',
      'mysql_allocation_idempotency_candidate_test.php'=>'isolated MySQL allocation idempotency candidate checks; live business database not selected.',
      'mysql_cross_module_concurrency_test.php'=>'isolated MySQL cross-module concurrency checks; live business database not selected.'];
    $ready=true;
    foreach($mysqlTests as $file=>$marker){if(!$ready){$record('SKIP',$file,'isolated MySQL preflight failed');continue;}if(!is_file($root.'/tests/'.$file)){$record('FAIL',$file,'expected MySQL test file missing');if($file==='mysql_isolation_test.php')$ready=false;continue;}$status=$run($file,[$root.'/tests/'.$file],true,$marker);if($file==='mysql_isolation_test.php'&&$status!=='PASS')$ready=false;}
    $write("\n==== SUMMARY ====",true);foreach($stats as $k=>$v)$write("$k: $v",true);
    $write('Counts above are script-level results, not individual assertions. Review raw audit output for anomalies.');
    $write('E3 is a disposable candidate only. No allocation controller or production schema was installed.');
}catch(Throwable $e){$record('FAIL','batch runner',$e->getMessage());}
finally{$write('Finished: '.date(DATE_ATOM));$write('Report: '.$report,true);fclose($fp);flock($lock,LOCK_UN);fclose($lock);}
exit($stats['FAIL']||$stats['SKIP']?1:($stats['WARN']?2:0));
