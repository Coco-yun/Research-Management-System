<?php
declare(strict_types=1);
// Run only against a disposable clone with SQLite. Never loads the live bootstrap.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) { fwrite(STDERR,"BLOCKED: enable pdo_sqlite in the CLI php.ini. No data modified.\n"); exit(2); }
if (!function_exists('proc_open') || !ini_get('allow_url_fopen')) { fwrite(STDERR,"BLOCKED: proc_open and allow_url_fopen are required.\n"); exit(2); }
$root=dirname(__DIR__); $tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'research08g-'.bin2hex(random_bytes(10));
$proc=null; $db=null; $count=0; $exit=0;
function check(bool $ok,string $label): void { global $count; if(!$ok) throw new RuntimeException($label); ++$count; echo "PASS: $label\n"; }
function copyPhp(string $from,string $to): void { if(!is_dir($to) && !mkdir($to,0700,true)) throw new RuntimeException('mkdir failed'); foreach(new DirectoryIterator($from) as $f){ if($f->isDot()||$f->isLink())continue; $dest=$to.DIRECTORY_SEPARATOR.$f->getFilename(); if($f->isDir())copyPhp($f->getPathname(),$dest); elseif($f->getExtension()==='php'&&!copy($f->getPathname(),$dest))throw new RuntimeException('copy failed'); } }
function removeTree(string $p): void { if(!is_dir($p))return; foreach(new DirectoryIterator($p) as $f){if($f->isDot())continue; if($f->isDir()&&!$f->isLink())removeTree($f->getPathname()); else @unlink($f->getPathname());} @rmdir($p); }
function scalar(PDO $db,string $sql,array $params=[]): mixed { $s=$db->prepare($sql); $s->execute($params); return $s->fetchColumn(); }
final class Client {
    private array $cookies=[]; private string $csrf='';
    public function __construct(private string $base){}
    public function req(string $method,string $path,?array $body=null,int $expected=200): array {
        $headers=['Accept: application/json','Connection: close'];
        if($this->cookies)$headers[]='Cookie: '.implode('; ',array_map(fn($k,$v)=>$k.'='.$v,array_keys($this->cookies),$this->cookies));
        if($this->csrf!=='')$headers[]='X-CSRF-Token: '.$this->csrf;
        $opts=['method'=>$method,'header'=>implode("\r\n",$headers),'ignore_errors'=>true,'timeout'=>10,'follow_location'=>0];
        if($body!==null){$opts['header'].="\r\nContent-Type: application/json";$opts['content']=json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
        $raw=@file_get_contents($this->base.'/api/v1/'.$path,false,stream_context_create(['http'=>$opts]));
        $response=$http_response_header??[]; preg_match('/\s(\d{3})\s/', $response[0]??'', $m); $status=(int)($m[1]??0);
        foreach($response as $h)if(preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i',$h,$m))$this->cookies[$m[1]]=$m[2];
        $json=is_string($raw)?json_decode($raw,true):null;
        if($status!==$expected||!is_array($json)||!array_key_exists($expected>=400?'error':'data',$json))throw new RuntimeException("$method $path expected $expected, got $status: ".substr((string)$raw,0,500));
        return $json;
    }
    public function login(string $name,string $password): array {
        $this->csrf=$this->req('GET','csrf')['data']['csrfToken'];
        $data=$this->req('POST','auth/login',['username'=>$name,'password'=>$password])['data'];
        $this->csrf=$data['csrfToken']; return $data['user'];
    }
}
try {
    if(!mkdir($tmp,0700))throw new RuntimeException('Cannot create isolated directory');
    foreach(['storage','sessions','public'] as $dir)mkdir($tmp.'/'.$dir,0700);
    copyPhp($root.'/app',$tmp.'/app'); copyPhp($root.'/routes',$tmp.'/routes');
    foreach(['bootstrap.php','public/index.php'] as $f)if(!copy($root.'/'.$f,$tmp.'/'.$f))throw new RuntimeException('Cannot copy '.$f);
    $db=new PDO('sqlite:'.$tmp.'/storage/test.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA foreign_keys=ON'); $db->exec('PRAGMA busy_timeout=5000');
    $schema=file_get_contents($root.'/database/sqlite/schema.sql'); if($schema===false)throw new RuntimeException('Cannot read SQLite schema'); $db->exec($schema);
    $db->exec("INSERT INTO departments(id,name) VALUES (1,'Test A'),(2,'Test B'),(3,'No reviewer'); INSERT INTO roles(id,code,name) VALUES (1,'admin','Admin'),(2,'secretary','Secretary'),(3,'researcher','Researcher')");
    require_once __DIR__.'/rbac_fixture.php'; seedRbacFixture($db);
    $password=bin2hex(random_bytes(16)); $hash=password_hash($password,PASSWORD_DEFAULT);
    $s=$db->prepare('INSERT INTO users(id,username,password,real_name,role_id,department_id,active) VALUES (?,?,?,?,?,?,?)');
    foreach([[1,'admin',1,1,1],[2,'secretary',2,1,1],[3,'owner',3,1,1],[4,'other',3,2,1],[5,'inactive',3,1,0],[6,'noReviewer',3,3,1]] as [$id,$name,$role,$dept,$active])$s->execute([$id,$name,$hash,$name,$role,$dept,$active]);
    $db->exec("INSERT INTO projects(id,code,name,owner_id,department_id,status) VALUES (101,'TEST-A','Test project A',3,1,'active'),(102,'TEST-B','Test project B',4,2,'active')");
    $socket=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr); if(!$socket)throw new RuntimeException('Cannot allocate local port'); $address=stream_socket_get_name($socket,false); fclose($socket);
    $env=getenv(); $env['DB_DRIVER']='sqlite'; $env['DB_SQLITE']='storage/test.sqlite';
    $cmd=[PHP_BINARY]; if(php_ini_loaded_file())array_push($cmd,'-c',php_ini_loaded_file()); array_push($cmd,'-d','session.save_path='.$tmp.'/sessions','-S',$address,'-t',$tmp.'/public',$tmp.'/public/index.php');
    $proc=proc_open($cmd,[0=>['pipe','r'],1=>['file',$tmp.'/server.log','a'],2=>['file',$tmp.'/server.log','a']],$pipes,$tmp,$env,['bypass_shell'=>true]); if(!is_resource($proc))throw new RuntimeException('Server launch failed'); fclose($pipes[0]);
    $ready=false; for($i=0;$i<60;$i++){ $sock=@stream_socket_client('tcp://'.$address,$errno,$errstr,0.2); if($sock){fclose($sock);$ready=true;break;} usleep(100000); } if(!$ready)throw new RuntimeException('Local HTTP server did not start');
    $base='http://'.$address; $anon=new Client($base); $anon->req('GET','funds/summary',null,401); check(true,'anonymous funds denied');
    $admin=new Client($base); $owner=new Client($base); $sec=new Client($base); $other=new Client($base); $nr=new Client($base);
    foreach([[$admin,'admin','admin'],[$owner,'owner','researcher'],[$sec,'secretary','secretary'],[$other,'other','researcher'],[$nr,'noReviewer','researcher']] as [$c,$name,$role])check($c->login($name,$password)['role']===$role,'login '.$name);
    // Deliberate failures are injected into the disposable database only.
    $snapshot=static function() use($db): array {
        $out=[]; foreach(['projects','achievements','achievement_authors','project_achievements','approval_records','notifications','operation_logs','fund_budgets','fund_allocations','fund_expenses'] as $table) $out[$table]=$db->query("SELECT * FROM $table ORDER BY 1,2")->fetchAll(PDO::FETCH_ASSOC);
        return $out;
    };
    $fault=static function(string $table,callable $request,string $label) use($db,$snapshot): void {
        if(!in_array($table,['notifications','operation_logs'],true))throw new RuntimeException('Invalid fault table');
        $before=$snapshot();
        $db->exec("CREATE TRIGGER test_failure BEFORE INSERT ON $table BEGIN SELECT RAISE(ABORT, 'isolated fault'); END");
        try { $request(); } finally { $db->exec('DROP TRIGGER test_failure'); }
        check($snapshot()===$before,$label);
    };
    $data=['code'=>'CHAIN-X','name'=>'Full chain project','ownerId'=>3,'departmentId'=>1,'status'=>'submitted'];
    $fault('notifications',fn()=>$owner->req('POST','projects',$data,500),'project creation and submission atomic');
    $project=$owner->req('POST','projects',$data)['data']; $pid=(int)$project['id'];
    check($project['status']==='submitted','project submitted');
    $pending=static fn(string $col,int $id)=>(int)scalar($db,"SELECT id FROM approval_records WHERE $col=? AND decision='pending'",[$id]);
    $rid=$pending('project_id',$pid);
    $fault('operation_logs',fn()=>$sec->req('POST','approvals/'.$rid.'/decision',['decision'=>'approved'],500),'initial review and next approval rollback');
    $sec->req('POST','approvals/'.$rid.'/decision',['decision'=>'approved']);
    $rid=$pending('project_id',$pid);check($rid>0 && (int)scalar($db,'SELECT reviewer_id FROM approval_records WHERE id=?',[$rid])===1,'final reviewer assigned');
    $admin->req('POST','approvals/'.$rid.'/decision',['decision'=>'approved']);
    $owner->req('POST','projects/'.$pid.'/start'); check(scalar($db,'SELECT status FROM projects WHERE id=?',[$pid])==='active','project started');
    $a=['title'=>'Chain achievement','type'=>'paper','ownerId'=>3,'departmentId'=>1,'projectIds'=>[$pid],'status'=>'submitted'];
    $fault('notifications',fn()=>$owner->req('POST','achievements',$a,500),'achievement authors and links rollback');
    $ach=$owner->req('POST','achievements',$a)['data'];$aid=(int)$ach['id'];
    $sec->req('POST','approvals/'.$pending('achievement_id',$aid).'/decision',['decision'=>'approved']);check(scalar($db,'SELECT status FROM achievements WHERE id=?',[$aid])==='approved','linked achievement approved');
    $b=$admin->req('POST','funds/budgets',['projectId'=>$pid,'category'=>'Equipment','amountCents'=>100000])['data'];$bid=(int)$b['id'];
    $allocation=['budgetId'=>$bid,'amountCents'=>60000,'receivedDate'=>'2026-01-01'];
    $fault('operation_logs',fn()=>$admin->req('POST','funds/allocations',$allocation,500),'allocation and log atomic');
    $admin->req('POST','funds/allocations',$allocation);
    $expense=['budgetId'=>$bid,'amountCents'=>20000,'description'=>'Chain expense','status'=>'submitted'];
    $fault('notifications',fn()=>$owner->req('POST','funds/expenses',$expense,500),'expense reservation and approval rollback');
    $e=$owner->req('POST','funds/expenses',$expense)['data'];$eid=(int)$e['id'];$rid=$pending('expense_id',$eid);
    $fault('operation_logs',fn()=>$sec->req('POST','approvals/'.$rid.'/decision',['decision'=>'approved'],500),'expense approval and notification rollback');
    $sec->req('POST','approvals/'.$rid.'/decision',['decision'=>'approved']);check(scalar($db,'SELECT status FROM fund_expenses WHERE id=?',[$eid])==='approved','expense approved');
    $owner->req('POST','projects/'.$pid.'/progress',['percent'=>100,'content'=>'Completed']);
    $fault('notifications',fn()=>$owner->req('POST','projects/'.$pid.'/close',['report'=>'Completed'],500),'closure submission rollback');
    $close=$owner->req('POST','projects/'.$pid.'/close',['report'=>'Completed'])['data'];$rid=(int)$close['approvalId'];
    $fault('operation_logs',fn()=>$admin->req('POST','approvals/'.$rid.'/decision',['decision'=>'approved'],500),'closure decision rollback');
    $admin->req('POST','approvals/'.$rid.'/decision',['decision'=>'approved']);
    $fault('operation_logs',fn()=>$admin->req('POST','projects/'.$pid.'/archive',null,500),'archive rollback');
    $admin->req('POST','projects/'.$pid.'/archive');check(scalar($db,'SELECT status FROM projects WHERE id=?',[$pid])==='archived','full chain archived');
    check((int)scalar($db,'SELECT COUNT(*) FROM project_achievements WHERE project_id=? AND achievement_id=?',[$pid,$aid])===1,'achievement link retained');
    $sum=$owner->req('GET','funds/summary')['data'];check($sum['receivedCents']===60000 && $sum['spentCents']===20000 && $sum['pendingCents']===0 && $sum['availableCents']===40000,'fund reconciliation');
    check((int)scalar($db,"SELECT COUNT(*) FROM approval_records WHERE decision='pending'")===0,'no pending approvals remain');
    check((int)scalar($db,'SELECT COUNT(*) FROM approval_records')===5,'five review records retained');
    echo "PASS: $count isolated cross-module transaction checks\n";
} catch(Throwable $e){$exit=1;fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL);if(is_file($tmp.'/server.log'))fwrite(STDERR,substr((string)file_get_contents($tmp.'/server.log'),-3500));}
finally {
    if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}
    unset($fault,$snapshot,$pending,$s,$st); $db=null; gc_collect_cycles();
    for($i=0;$i<20 && is_dir($tmp);$i++){removeTree($tmp);if(is_dir($tmp))usleep(100000);}
    if(is_dir($tmp)){fwrite(STDERR,"WARNING: isolated temporary directory remains: $tmp\n");$exit=1;}
    else echo "Isolated test cleanup complete; live MySQL not used.\n";
}
exit($exit);
