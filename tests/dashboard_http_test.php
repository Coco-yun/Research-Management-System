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
    $anon->req('GET','dashboard',null,401);check(true,'anonymous dashboard denied');
    $d=$owner->req('GET','dashboard')['data'];check($d['counts']['projects']===1 && count($d['recentProjects'])===1 && (int)$d['recentProjects'][0]['id']===101,'owner project scope');
    check($admin->req('GET','dashboard')['data']['counts']['projects']===2,'admin global scope');
    check($sec->req('GET','dashboard')['data']['counts']['projects']===1,'secretary department scope');
    $a=$owner->req('POST','achievements',['title'=>'Dashboard paper','type'=>'paper','ownerId'=>3,'departmentId'=>1,'status'=>'submitted'])['data'];
    $d=$owner->req('GET','dashboard')['data'];check($d['achievementStatistics']['total']===1 && $d['approvalStatistics']['myPendingApplications']===1,'achievement and own application count');
    $d=$sec->req('GET','dashboard')['data'];check($d['approvalStatistics']['assignedPending']===1 && $d['notificationStatistics']['unread']===1,'secretary assigned review and notification');
    check($other->req('GET','dashboard')['data']['approvalStatistics']['visiblePending']===0,'foreign approvals hidden');
    check($admin->req('GET','dashboard')['data']['approvalStatistics']['assignedPending']===0,'visible not assigned');
    $b=$admin->req('POST','funds/budgets',['projectId'=>101,'category'=>'Test','amountCents'=>100000])['data'];
    $admin->req('POST','funds/allocations',['budgetId'=>$b['id'],'amountCents'=>60000,'receivedDate'=>'2026-01-01']);
    $owner->req('POST','funds/expenses',['budgetId'=>$b['id'],'amountCents'=>20000,'description'=>'Test','status'=>'submitted']);
    $d=$owner->req('GET','dashboard')['data'];check($d['funds']['availableCents']===40000 && $d['funds']['pendingCents']===20000,'fund reservation reconciled');
    check($other->req('GET','dashboard')['data']['funds']['budgetCents']===0,'foreign funds hidden');
    $notes=$sec->req('GET','notifications')['data'];$sec->req('PATCH','notifications/'.$notes[0]['id'],[]);
    check($sec->req('GET','dashboard')['data']['notificationStatistics']['unread']===1,'read notification reconciled');
    $today=$owner->req('GET','dashboard')['data']['todoStatistics']['date'];
    $owner->req('POST','todos',['title'=>'Today','date'=>$today]);
    $owner->req('POST','todos',['title'=>'Overdue','date'=>'2000-01-01']);
    $done=$owner->req('POST','todos',['title'=>'Done','date'=>$today])['data'];$owner->req('PATCH','todos/'.$done['id'].'/toggle',[]);
    $d=$owner->req('GET','dashboard')['data'];check($d['todoStatistics']['todayPending']===1 && $d['todoStatistics']['overdue']===1 && $d['todoStatistics']['completed']===1,'todo counts reconciled');
    check($admin->req('GET','dashboard')['data']['todoStatistics']['total']===0,'personal todos isolated from admin');
    $db->exec("DELETE FROM role_permissions WHERE role_id=3 AND permission_id IN (SELECT id FROM permissions WHERE code IN ('projects.view','achievements.view','funds.view','approvals.view','notifications.view','todos.manage'))");
    $d=$owner->req('GET','dashboard')['data'];check($d['counts']===['projects'=>0,'achievements'=>0] && $d['recentProjects']===[] && $d['approvalDecisions']===[] && $d['achievementStatistics']===null && $d['funds']===null && $d['approvalStatistics']===null && $d['notificationStatistics']===null && $d['todoStatistics']===null,'revoked modules hidden');
    $db->exec("DELETE FROM role_permissions WHERE role_id=3 AND permission_id IN (SELECT id FROM permissions WHERE code='dashboard.view')");$owner->req('GET','dashboard',null,403);check(true,'dashboard permission revoked');
    echo "PASS: $count isolated dashboard HTTP checks\n";
} catch(Throwable $e){$exit=1;fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL);if(is_file($tmp.'/server.log'))fwrite(STDERR,substr((string)file_get_contents($tmp.'/server.log'),-3500));}
finally {
    if(is_resource($proc)){proc_terminate($proc);proc_close($proc);}
    unset($fault,$snapshot,$s,$st); $db=null; gc_collect_cycles();
    for($i=0;$i<20 && is_dir($tmp);$i++){removeTree($tmp);if(is_dir($tmp))usleep(100000);}
    if(is_dir($tmp)){fwrite(STDERR,"WARNING: isolated temporary directory remains: $tmp\n");$exit=1;}
    else echo "Isolated test cleanup complete; live MySQL not used.\n";
}
exit($exit);
