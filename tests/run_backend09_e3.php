<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
$root=dirname(__DIR__);
if($argc!==1)exit(2);
$secret=getenv('RESEARCH_TEST_PASSWORD');
if(!is_string($secret)||$secret===''){fwrite(STDERR,"Use Resume_Backend09_E3.cmd to enter the isolated account password.\n");exit(2);}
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
    $write('Backend09 E3 focused retest',true);$write('Started: '.date(DATE_ATOM));
    $write('Scope: isolated MySQL preflight and E3 candidate only. No production schema or controller changes.');
    $file=$root.'/tests/mysql_allocation_idempotency_candidate_test.php';
    $lint=$run('lint E3',['-l',$file],false,'No syntax errors detected');
    if($lint==='PASS'){
        $status=$run('mysql_isolation_test.php',[$root.'/tests/mysql_isolation_test.php'],true,'PASS: 8 isolated MySQL environment checks');
        if($status==='PASS')$run('mysql_allocation_idempotency_candidate_test.php',[$file],true,'PASS: 13 isolated MySQL allocation idempotency candidate checks; live business database not selected.');
        else $record('SKIP','E3','isolated MySQL preflight failed');
    }else $record('SKIP','E3','syntax check failed');
    $write("\n==== SUMMARY ====",true);foreach($stats as $k=>$v)$write("$k: $v",true);
}catch(Throwable $e){$record('FAIL','E3 runner',$e->getMessage());}
finally{$write('Finished: '.date(DATE_ATOM));$write('Report: '.$report,true);fclose($fp);flock($lock,LOCK_UN);fclose($lock);}
exit($stats['FAIL']||$stats['SKIP']?1:($stats['WARN']?2:0));
