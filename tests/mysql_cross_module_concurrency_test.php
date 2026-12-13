<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
function connectTest(?string $name=null): PDO {
    if ($name !== 'research_system_test') throw new RuntimeException('Only the fixed test database is allowed');
    $password=getenv('RESEARCH_TEST_PASSWORD');
    if ($password===false || $password==='') throw new RuntimeException('Set RESEARCH_TEST_PASSWORD in the current CMD first');
    return new PDO('mysql:host=127.0.0.1;port=3306;dbname=research_system_test;charset=utf8mb4','research_test',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
function check(bool $ok,string $label): void { global $count; if(!$ok) throw new RuntimeException($label); ++$count; echo "PASS: $label\n"; }
function copyPhp(string $from,string $to): void { if(!is_dir($to) && !mkdir($to,0700,true)) throw new RuntimeException('mkdir failed'); foreach(new DirectoryIterator($from) as $f){ if($f->isDot()||$f->isLink())continue; $dest=$to.DIRECTORY_SEPARATOR.$f->getFilename(); if($f->isDir())copyPhp($f->getPathname(),$dest); elseif($f->getExtension()==='php'&&!copy($f->getPathname(),$dest))throw new RuntimeException('copy failed'); } }
function removeTree(string $p): void { if(!is_dir($p))return; foreach(new DirectoryIterator($p) as $f){if($f->isDot())continue; if($f->isDir()&&!$f->isLink())removeTree($f->getPathname()); else @unlink($f->getPathname());} @rmdir($p); }
function scalar(PDO $db,string $sql,array $params=[]): mixed { $s=$db->prepare($sql); $s->execute($params); return $s->fetchColumn(); }
final class Client {
    private array $cookies=[]; private string $csrf='';
    public function __construct(private string $base){}
    public function req(string $method,string $path,?array $body=null,int|array $expected=200): array {
        $headers=['Accept: application/json','Connection: close'];
        if($this->cookies)$headers[]='Cookie: '.implode('; ',array_map(fn($k,$v)=>$k.'='.$v,array_keys($this->cookies),$this->cookies));
        if($this->csrf!=='')$headers[]='X-CSRF-Token: '.$this->csrf;
        $opts=['method'=>$method,'header'=>implode("\r\n",$headers),'ignore_errors'=>true,'timeout'=>10,'follow_location'=>0];
        if($body!==null){$opts['header'].="\r\nContent-Type: application/json";$opts['content']=json_encode($body,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
        $raw=@file_get_contents($this->base.'/api/v1/'.$path,false,stream_context_create(['http'=>$opts]));
        $response=$http_response_header??[]; preg_match('/\s(\d{3})\s/', $response[0]??'', $m); $status=(int)($m[1]??0);
        foreach($response as $h)if(preg_match('/^Set-Cookie:\s*([^=;]+)=([^;]*)/i',$h,$m))$this->cookies[$m[1]]=$m[2];
        $json=is_string($raw)?json_decode($raw,true):null;
        if(!in_array($status,(array)$expected,true)||!is_array($json)||!array_key_exists($status>=400?'error':'data',$json))throw new RuntimeException("$method $path unexpected status, got $status: ".substr((string)$raw,0,500));
        return $json+['httpStatus'=>$status];
    }
    public function credentials(): array {return [$this->base,$this->cookies,$this->csrf];}
    public static function restore(array $a): self {$c=new self($a[0]);$c->cookies=$a[1];$c->csrf=$a[2];return $c;}
    public function login(string $name,string $password): array {
        $this->csrf=$this->req('GET','csrf')['data']['csrfToken'];
        $data=$this->req('POST','auth/login',['username'=>$name,'password'=>$password])['data'];
        $this->csrf=$data['csrfToken']; return $data['user'];
    }
}
function seedRbacFixture(PDO $db): void {
    if($db->query('SELECT DATABASE()')->fetchColumn()!=='research_system_test') throw new RuntimeException('Test database only');
    $roles = [1=>['achievements.edit','achievements.view','admin.manage','announcements.edit','announcements.view','approvals.decide','approvals.view','dashboard.view','funds.allocations.manage','funds.budgets.manage','funds.expenses.manage','funds.view','notifications.view','projects.edit','projects.view','researchers.view','todos.manage'],2=>['achievements.edit','achievements.view','announcements.edit','announcements.view','approvals.decide','approvals.view','dashboard.view','funds.allocations.manage','funds.budgets.manage','funds.expenses.manage','funds.view','notifications.view','projects.edit','projects.view','researchers.view','todos.manage'],3=>['achievements.edit','achievements.view','announcements.view','approvals.view','dashboard.view','funds.expenses.manage','funds.view','notifications.view','projects.edit','projects.view','researchers.view','todos.manage']];
    $insert=$db->prepare('INSERT INTO permissions(code) VALUES (?)');
    $grant=$db->prepare('INSERT INTO role_permissions(role_id,permission_id) SELECT ?,id FROM permissions WHERE code=?');
    foreach($roles[1] as $code) $insert->execute([$code]);
    foreach($roles as $role=>$codes) foreach($codes as $code) $grant->execute([$role,$code]);
}

function command(array $args): array {$cmd=[PHP_BINARY];if(php_ini_loaded_file())array_push($cmd,'-c',php_ini_loaded_file());return array_merge($cmd,$args);}
if(($argv[1]??'')==='--request'){
    try{$a=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$c=Client::restore($a[0]);echo json_encode($c->req($a[1],$a[2],$a[3],[200,401,403,409,422,500]),JSON_THROW_ON_ERROR);exit(0);}catch(Throwable $e){fwrite(STDERR,$e->getMessage());exit(1);}
}
if($argc!==1)exit(1);
function launchServer(string $tmp,int $i,array $env): array {
    $sock=stream_socket_server('tcp://127.0.0.1:0',$errno,$errstr);if(!$sock)throw new RuntimeException('Cannot allocate port');$addr=stream_socket_get_name($sock,false);fclose($sock);
    $sessions=$tmp.'/sessions'.$i;mkdir($sessions,0700);
    $p=proc_open(command(['-d','session.save_path='.$sessions,'-S',$addr,'-t',$tmp.'/public',$tmp.'/public/index.php']),[0=>['pipe','r'],1=>['file',$tmp.'/server'.$i.'.log','a'],2=>['file',$tmp.'/server'.$i.'.log','a']],$pipes,$tmp,$env,['bypass_shell'=>true]);
    if(!is_resource($p))throw new RuntimeException('Server launch failed');fclose($pipes[0]);
    for($j=0;$j<60;$j++){ $s=@stream_socket_client('tcp://'.$addr,$errno,$errstr,0.2);if($s){fclose($s);return [$p,'http://'.$addr];}usleep(100000);}
    proc_terminate($p);proc_close($p);throw new RuntimeException('Server not ready');
}
function startRequest(array $request): array {
    $p=proc_open(command([__FILE__,'--request']),[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),null,['bypass_shell'=>true]);if(!is_resource($p))throw new RuntimeException('Request process failed');
    fwrite($pipes[0],json_encode($request,JSON_THROW_ON_ERROR));fclose($pipes[0]);return [$p,$pipes[1],$pipes[2]];
}
function race(PDO $db,array $a,array $b,string $lockSql='SELECT id FROM projects WHERE id=101 FOR UPDATE',array $allowed=[[200,409]]): array {
    $workers=[];$out=[];$db->beginTransaction();
    try{
        if($db->query($lockSql)->fetchColumn()===false)throw new RuntimeException('Coordinator lock target missing');
        $workers[]=startRequest($a);$workers[]=startRequest($b);usleep(700000);
        foreach($workers as $w)if(!proc_get_status($w[0])['running'])throw new RuntimeException('Request ended before project lock release');
        $db->commit();
        foreach($workers as $i=>$w){$raw=stream_get_contents($w[1]);$err=stream_get_contents($w[2]);fclose($w[1]);fclose($w[2]);$code=proc_close($w[0]);unset($workers[$i]);if($code!==0)throw new RuntimeException('Concurrent request failed: '.$err);$out[]=json_decode($raw,true,512,JSON_THROW_ON_ERROR);}
        $statuses=array_column($out,'httpStatus');sort($statuses);if(!in_array($statuses,$allowed,true))throw new RuntimeException('Unexpected race outcomes: '.json_encode($statuses));return $out;
    }finally{if($db->inTransaction())$db->rollBack();foreach($workers as $w){proc_terminate($w[0]);fclose($w[1]);fclose($w[2]);proc_close($w[0]);}}
}
function request(Client $c,string $method,string $path,array $data): array {return [$c->credentials(),$method,$path,$data];}
$root=dirname(__DIR__);$tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'research-e4-'.bin2hex(random_bytes(10));$db=null;$owned=[];$locked=false;$servers=[];$count=0;$exit=0;
try {
    $db=connectTest('research_system_test');
    if($db->query('SELECT DATABASE()')->fetchColumn()!=='research_system_test'||$db->query('SELECT CURRENT_USER()')->fetchColumn()!=='research_test@127.0.0.1')throw new RuntimeException('Unexpected database or account');
    $locked=(int)$db->query("SELECT GET_LOCK('research_system_test_e1',0)")->fetchColumn()===1;if(!$locked)throw new RuntimeException('Another test running');
    if((int)$db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('Test database is not empty; no changes made');
    check(true,'fixed isolated database and account verified');
    $schema=file_get_contents(dirname(__DIR__).'/database/mysql/schema.sql');if($schema===false)throw new RuntimeException('Schema unavailable');
    // Accept only the known unqualified CREATE statements; never execute arbitrary migration SQL.
    $schema=preg_replace('/^\xEF\xBB\xBF/','',$schema);$statements=array_filter(array_map('trim',explode(';',$schema)));
    $tables=[];foreach($statements as $sql){if(preg_match('/^CREATE TABLE ([a-z_]+) \(/i',$sql,$m)){if(!preg_match('/\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4$/i',$sql)||preg_match('/\b(?:REFERENCES|TABLE)\s+[`\w]+\s*\./i',$sql))throw new RuntimeException('Unsafe table definition');$tables[]=$m[1];}elseif(!preg_match('/^CREATE INDEX [a-z_]+ ON [a-z_]+\([a-z_, ]+\)$/i',$sql))throw new RuntimeException('Unexpected schema statement');}
    foreach($statements as $sql){$db->exec($sql);if(preg_match('/^CREATE TABLE ([a-z_]+) \(/i',$sql,$m))$owned[]=$m[1];}
    check(count($tables)===22 && (int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND engine='InnoDB'")->fetchColumn()===22,'22 business tables use InnoDB');

    $db->exec("INSERT INTO departments(id,name) VALUES(1,'Test department')");$db->exec("INSERT INTO roles(id,code,name) VALUES(1,'admin','Admin'),(2,'secretary','Secretary'),(3,'researcher','Researcher')");seedRbacFixture($db);
    $password=bin2hex(random_bytes(16));$hash=password_hash($password,PASSWORD_DEFAULT);$s=$db->prepare('INSERT INTO users(id,username,password,real_name,role_id,department_id,active) VALUES(?,?,?,?,?,?,1)');foreach([[1,'admin',1],[2,'secretary',2],[3,'owner',3]] as [$id,$name,$role])$s->execute([$id,$name,$hash,$name,$role,1]);$s=null;
    $db->exec("INSERT INTO projects(id,code,name,owner_id,department_id,status) VALUES(101,'TEST-E4','Test project',3,1,'active')");
    if(!mkdir($tmp,0700))throw new RuntimeException('Cannot create test directory');mkdir($tmp.'/storage',0700);mkdir($tmp.'/public',0700);
    copyPhp($root.'/app',$tmp.'/app');copyPhp($root.'/routes',$tmp.'/routes');foreach(['bootstrap.php','public/index.php'] as $f)if(!copy($root.'/'.$f,$tmp.'/'.$f))throw new RuntimeException('Copy failed');
    // Guard the disposable clone against any unexpected database configuration. The original files are untouched.
    $path=$tmp.'/app/Core/Database.php';$source=file_get_contents($path);$needle="static \$connection = null;";
    $guard=<<<'GUARD'
if (\env('DB_DRIVER') !== 'mysql' || \env('DB_HOST') !== '127.0.0.1' || (string)\env('DB_PORT') !== '3306' || \env('DB_NAME') !== 'research_system_test' || \env('DB_USER') !== 'research_test' || \env('DB_PASSWORD') !== getenv('RESEARCH_TEST_PASSWORD')) throw new \RuntimeException('Isolated database configuration refused');
GUARD;
    if(substr_count($source,$needle)!==1)throw new RuntimeException('Unexpected database connector');file_put_contents($path,str_replace($needle,$guard."\n".$needle,$source));
    $env=getenv();$env=array_replace($env,['DB_DRIVER'=>'mysql','DB_HOST'=>'127.0.0.1','DB_PORT'=>'3306','DB_NAME'=>'research_system_test','DB_USER'=>'research_test','DB_PASSWORD'=>getenv('RESEARCH_TEST_PASSWORD')]);unset($env['PHP_CLI_SERVER_WORKERS']);
    for($i=0;$i<2;$i++){$server=launchServer($tmp,$i,$env);$servers[]=$server[0];$bases[]=$server[1];}
    foreach($bases as $base){$o=new Client($base);$o->login('owner',$password);$owners[]=$o;$c=new Client($base);$c->login('secretary',$password);$secs[]=$c;}
    check(true,'two independent HTTP servers and separate sessions authenticated');
    [$o1,$o2]=$owners;[$s1,$s2]=$secs;
    $budget=function(string $cat,int $amount)use($s1):int{return (int)$s1->req('POST','funds/budgets',['projectId'=>101,'category'=>$cat,'amountCents'=>$amount])['data']['id'];};
    $alloc=function(int $bid,int $amount):array{return ['budgetId'=>$bid,'amountCents'=>$amount,'receivedDate'=>'2026-02-01','note'=>'synthetic receipt'];};
    $expense=function(int $bid,int $amount):array{return ['budgetId'=>$bid,'applicantId'=>3,'amountCents'=>$amount,'description'=>'synthetic expense'];};
    // Independent synthetic project: duplicate submissions and initial decisions.
    $p=$o1->req('POST','projects',['code'=>'E4-DUP','name'=>'Concurrent project','ownerId'=>3,'departmentId'=>1,'status'=>'draft'])['data'];$pid=(int)$p['id'];
    $projectLock="SELECT id FROM projects WHERE id=$pid FOR UPDATE";
    race($db,request($o1,'POST',"projects/$pid/submit",[]),request($o2,'POST',"projects/$pid/submit",[]),$projectLock);
    check(scalar($db,'SELECT status FROM projects WHERE id=?',[$pid])==='submitted'&&(int)scalar($db,"SELECT COUNT(*) FROM approval_records WHERE project_id=? AND decision='pending'",[$pid])===1,'duplicate project submission creates one pending review');
    $rid=(int)scalar($db,"SELECT id FROM approval_records WHERE project_id=? AND decision='pending'",[$pid]);
    race($db,request($s1,'POST',"approvals/$rid/decision",['decision'=>'approved']),request($s2,'POST',"approvals/$rid/decision",['decision'=>'approved']),$projectLock);
    check((int)scalar($db,"SELECT COUNT(*) FROM approval_records WHERE project_id=?",[$pid])===2&&(int)scalar($db,"SELECT COUNT(*) FROM approval_records WHERE project_id=? AND decision='pending' AND reviewer_id=1",[$pid])===1,'duplicate initial decision creates one final review');
    $a=$o1->req('POST','achievements',['title'=>'Concurrent achievement','type'=>'paper','ownerId'=>3,'departmentId'=>1,'status'=>'draft'])['data'];$aid=(int)$a['id'];$achLock="SELECT id FROM achievements WHERE id=$aid FOR UPDATE";
    race($db,request($o1,'POST',"achievements/$aid/submit",[]),request($o2,'POST',"achievements/$aid/submit",[]),$achLock);
    check((int)scalar($db,"SELECT COUNT(*) FROM approval_records WHERE achievement_id=? AND decision='pending'",[$aid])===1,'duplicate achievement submission creates one review');
    $rid=(int)scalar($db,"SELECT id FROM approval_records WHERE achievement_id=? AND decision='pending'",[$aid]);
    race($db,request($s1,'POST',"approvals/$rid/decision",['decision'=>'approved']),request($s2,'POST',"approvals/$rid/decision",['decision'=>'approved']),$achLock);
    check(scalar($db,'SELECT status FROM achievements WHERE id=?',[$aid])==='approved'&&(int)scalar($db,"SELECT COUNT(*) FROM approval_records WHERE achievement_id=? AND decision='approved'",[$aid])===1,'duplicate achievement approval commits once');
    $o1->req('POST','projects/101/progress',['percent'=>100,'content'=>'Synthetic complete']);
    $bid=$budget('Closure race',100000);$s1->req('POST','funds/allocations',$alloc($bid,100000));
    $eid=(int)$o1->req('POST','funds/expenses',$expense($bid,50000))['data']['id'];
    race($db,request($o1,'POST','projects/101/close',['report'=>'Synthetic closure']),request($o2,'POST',"funds/expenses/$eid/submit",[]));
    $ps=scalar($db,'SELECT status FROM projects WHERE id=101');$es=scalar($db,'SELECT status FROM fund_expenses WHERE id=?',[$eid]);
    $pr=(int)scalar($db,"SELECT COUNT(*) FROM approval_records WHERE project_id=101 AND decision='pending'");$er=(int)scalar($db,"SELECT COUNT(*) FROM approval_records WHERE expense_id=? AND decision='pending'",[$eid]);
    check(($ps==='closing'&&$es==='draft'&&$pr===1&&$er===0)||($ps==='active'&&$es==='submitted'&&$pr===0&&$er===1),'closure versus expense submission preserves compatible states');
    // Two administrators try to disable each other. Use fresh accounts without assigned reviews.
    // Existing admin has pending project review: resolve it first, and resolve whichever closure/expense won.
    $admin=new Client($bases[0]);$admin->login('admin',$password);
    $rid=(int)scalar($db,"SELECT id FROM approval_records WHERE project_id=? AND decision='pending'",[$pid]);$admin->req('POST',"approvals/$rid/decision",['decision'=>'approved']);
    if($ps==='closing'){$rid=(int)scalar($db,"SELECT id FROM approval_records WHERE project_id=101 AND decision='pending'");$admin->req('POST',"approvals/$rid/decision",['decision'=>'approved']);}
    else {$rid=(int)scalar($db,"SELECT id FROM approval_records WHERE expense_id=? AND decision='pending'",[$eid]);$s1->req('POST',"approvals/$rid/decision",['decision'=>'approved']);}
    $s=$db->prepare('INSERT INTO users(id,username,password,real_name,role_id,department_id,active) VALUES(4,?,?,?,?,1,1)');$s->execute(['admin2',$hash,'Admin 2',1]);$s=null;
    $admin2=new Client($bases[1]);$admin2->login('admin2',$password);
    race($db,request($admin,'PATCH','admin/users/4',['active'=>false]),request($admin2,'PATCH','admin/users/1',['active'=>false]),"SELECT id FROM roles WHERE code='admin' FOR UPDATE",[[200,401],[200,403],[200,409]]);
    check((int)scalar($db,'SELECT COUNT(*) FROM users WHERE role_id=1 AND active=1')===1,'concurrent administrator disabling retains one active admin');
    check((int)scalar($db,"SELECT COUNT(*) FROM approval_records WHERE decision='pending'")===0,'all completed workflows retain no orphan pending reviews');

}catch(Throwable $e){$exit=1;fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL);}
finally{
    foreach($servers as $p){if(is_resource($p)){proc_terminate($p);proc_close($p);}}$s=null;
    if($db instanceof PDO){try{if($db->inTransaction())$db->rollBack();if($locked&&$owned){$db->exec('SET SESSION FOREIGN_KEY_CHECKS=0');foreach(array_reverse($owned) as $table)$db->exec('DROP TABLE `'.$table.'`');$db->exec('SET SESSION FOREIGN_KEY_CHECKS=1');}if($locked&&$exit===0)check((int)$db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()===0,'test tables removed; database retained');}catch(Throwable $e){$exit=1;fwrite(STDERR,'Cleanup failed: '.$e->getMessage().PHP_EOL);}$db=null;}
    if(is_dir($tmp)){for($i=0;$i<10&&is_dir($tmp);$i++){removeTree($tmp);usleep(100000);}if(is_dir($tmp))fwrite(STDERR,"WARNING: temporary directory remains: $tmp\n");}
}
if($exit===0)echo "PASS: $count isolated MySQL cross-module concurrency checks; live business database not selected.\n";exit($exit);
