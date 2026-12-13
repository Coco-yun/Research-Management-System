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
function removeTree(string $p): void { if(!is_dir($p))return; foreach(new DirectoryIterator($p) as $f){if($f->isDot())continue; if($f->isDir()&&!$f->isLink())removeTree($f->getPathname()); else unlink($f->getPathname());} rmdir($p); }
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
    $summary=static function(Client $c,array $expected): bool { $actual=$c->req('GET','funds/summary')['data']; foreach($expected as $k=>$v)if(!array_key_exists($k,$actual)||(int)$actual[$k]!==$v)throw new RuntimeException('Summary mismatch '.$k.': '.json_encode($actual));return true; };
    $budget=['projectId'=>101,'category'=>'Equipment','amountCents'=>100000];
    check($summary($admin,['budgetCents'=>0,'receivedCents'=>0,'spentCents'=>0,'pendingCents'=>0,'balanceCents'=>0,'availableCents'=>0]),'empty funds summary');
    $owner->req('POST','funds/budgets',$budget,403);check(true,'researcher budget write denied');
    $sec->req('POST','funds/budgets',array_replace($budget,['projectId'=>102]),404);check(true,'cross-department budget create denied');
    $sec->req('POST','funds/budgets',array_replace($budget,['amountCents'=>-1]),422);check((int)scalar($db,'SELECT COUNT(*) FROM fund_budgets')===0,'negative budget rejected');
    $b=$sec->req('POST','funds/budgets',$budget)['data'];$bid=(int)$b['id'];$bp='funds/budgets/'.$bid;
    check((int)$b['amountCents']===100000,'budget created');
    check((int)$owner->req('GET',$bp)['data']['id']===$bid,'owner budget detail');
    $other->req('GET',$bp,null,404);check(true,'other owner budget detail denied');
    $sec->req('POST','funds/budgets',$budget,409);check((int)scalar($db,'SELECT COUNT(*) FROM fund_budgets')===1,'duplicate category denied');
    check((int)$sec->req('PATCH',$bp,['amountCents'=>120000])['data']['amountCents']===120000,'budget adjusted');
    $sec->req('PATCH',$bp,['amountCents'=>120000,'category'=>'Other'],409);check(true,'budget category immutable');
    $alloc=['budgetId'=>$bid,'amountCents'=>40000,'receivedDate'=>'2026-02-01','note'=>'isolated receipt'];
    $owner->req('POST','funds/allocations',$alloc,403);check(true,'researcher allocation denied');
    $sec->req('POST','funds/allocations',array_replace($alloc,['receivedDate'=>'2026-02-30']),422);check(true,'invalid receipt date denied');
    $a=$sec->req('POST','funds/allocations',$alloc)['data'];check((int)$a['amountCents']===40000,'first allocation');
    check((int)$owner->req('GET','funds/allocations/'.$a['id'])['data']['id']===(int)$a['id'],'allocation detail');
    $other->req('GET','funds/allocations/'.$a['id'],null,404);check(true,'cross-scope allocation detail denied');
    $admin->req('POST','funds/allocations',array_replace($alloc,['amountCents'=>20000]));check($summary($admin,['receivedCents'=>60000,'availableCents'=>60000]),'second allocation and summary');
    $sec->req('POST','funds/allocations',array_replace($alloc,['amountCents'=>60001]),409);check((int)scalar($db,'SELECT COUNT(*) FROM fund_allocations')===2,'over-allocation rejected');
    $sec->req('PATCH',$bp,['amountCents'=>59999],409);check((int)scalar($db,'SELECT amount_cents FROM fund_budgets WHERE id=?',[$bid])===120000,'budget below receipts denied');
    $b2=$admin->req('POST','funds/budgets',['projectId'=>102,'category'=>'Materials','amountCents'=>90000])['data'];$bid2=(int)$b2['id'];
    $sec->req('POST','funds/allocations',array_replace($alloc,['budgetId'=>$bid2]),404);check(true,'cross-department allocation denied');
    check($summary($owner,['budgetCents'=>120000,'receivedCents'=>60000])&&$summary($other,['budgetCents'=>90000,'receivedCents'=>0]),'summary scope');
    $expense=['budgetId'=>$bid,'applicantId'=>3,'amountCents'=>25000,'description'=>'isolated expense'];
    $other->req('POST','funds/expenses',$expense,404);check(true,'cross-owner expense denied');
    $owner->req('POST','funds/expenses',array_replace($expense,['applicantId'=>4]),403);check(true,'foreign applicant denied');
    $owner->req('POST','funds/expenses',array_replace($expense,['amountCents'=>0]),422);check(true,'zero expense denied');
    $e=$owner->req('POST','funds/expenses',$expense)['data'];$eid=(int)$e['id'];$ep='funds/expenses/'.$eid;
    check($e['status']==='draft'&&$summary($owner,['pendingCents'=>0,'availableCents'=>60000]),'draft does not reserve funds');
    $other->req('GET',$ep,null,404);$other->req('PATCH',$ep,['amountCents'=>1],404);check(true,'cross-owner expense read/write denied');
    $e=$owner->req('PATCH',$ep,['amountCents'=>30000,'description'=>'updated'])['data'];check((int)$e['amountCents']===30000,'draft edit');
    $owner->req('PATCH',$ep,['budgetId'=>$bid2],409);check(true,'expense budget immutable');
    $owner->req('POST','funds/expenses',array_replace($expense,['amountCents'=>60001,'status'=>'submitted']),409);check((int)scalar($db,'SELECT COUNT(*) FROM fund_expenses')===1,'over-limit create rollback');
    check($owner->req('POST',$ep.'/submit',[])['data']['status']==='submitted','submit expense');
    $rid=(int)scalar($db,"SELECT id FROM approval_records WHERE expense_id=? AND decision='pending'",[$eid]);
    check($rid>0&&(int)scalar($db,'SELECT reviewer_id FROM approval_records WHERE id=?',[$rid])===2,'assigned secretary');
    check($summary($owner,['spentCents'=>0,'pendingCents'=>30000,'balanceCents'=>60000,'availableCents'=>30000]),'submission reserves amount');
    $owner->req('POST',$ep.'/submit',[],409);$owner->req('PATCH',$ep,['amountCents'=>1],409);check(true,'duplicate submission and pending edit denied');
    $owner->req('POST','funds/expenses',array_replace($expense,['amountCents'=>30001,'status'=>'submitted']),409);check((int)scalar($db,'SELECT COUNT(*) FROM fund_expenses')===1,'reservation prevents overspending');
    $other->req('GET','approvals/'.$rid,null,404);check((int)$sec->req('GET','approvals/'.$rid)['data']['id']===$rid,'approval scope');
    $admin->req('POST','approvals/'.$rid.'/decision',['decision'=>'approved','comment'=>'not assigned'],409);check(true,'unassigned administrator denied');
    $sec->req('POST','approvals/'.$rid.'/decision',['decision'=>'returned','comment'=>''],422);check(true,'return comment required');
    $r=$sec->req('POST','approvals/'.$rid.'/decision',['decision'=>'returned','comment'=>'revise'])['data'];check($r['decision']==='returned'&&$owner->req('GET',$ep)['data']['status']==='returned','return response and state');
    check($summary($owner,['pendingCents'=>0,'availableCents'=>60000]),'return releases reservation');
    $owner->req('DELETE',$ep,null,409);check(true,'review history prevents deletion');
    $e=$owner->req('PATCH',$ep,['amountCents'=>20000,'status'=>'submitted'])['data'];check($e['status']==='submitted','edit and resubmit');
    $rid2=(int)scalar($db,"SELECT id FROM approval_records WHERE expense_id=? AND decision='pending'",[$eid]);check($rid2>$rid,'new review preserves history');
    check($summary($owner,['pendingCents'=>20000,'availableCents'=>40000]),'resubmission reserves revised amount');
    $r=$sec->req('POST','approvals/'.$rid2.'/decision',['decision'=>'approved','comment'=>'confirmed'])['data'];check($r['decision']==='approved'&&$owner->req('GET',$ep)['data']['status']==='approved','approval response and state');
    check($summary($owner,['spentCents'=>20000,'pendingCents'=>0,'balanceCents'=>40000,'availableCents'=>40000]),'approval does not double deduct');
    $sec->req('POST','approvals/'.$rid2.'/decision',['decision'=>'approved','comment'=>'repeat'],409);check($summary($owner,['spentCents'=>20000,'availableCents'=>40000]),'duplicate approval no extra spending');
    $owner->req('PATCH',$ep,['amountCents'=>1],409);$owner->req('DELETE',$ep,null,409);check(true,'approved expense protected');
    $draft=$owner->req('POST','funds/expenses',$expense)['data'];$owner->req('DELETE','funds/expenses/'.$draft['id']);check((int)scalar($db,'SELECT COUNT(*) FROM fund_expenses')===1,'unreferenced draft deleted');
    // Simulate a historical submitted expense and its assigned approval, in the disposable database only.
    $st=$db->prepare("INSERT INTO fund_expenses(id,budget_id,applicant_id,amount_cents,status,description) VALUES(501,?,3,10000,'submitted','legacy fixture')");$st->execute([$bid]);
    $db->exec("INSERT INTO approval_records(id,expense_id,reviewer_id,stage,decision,comment) VALUES(602,501,2,'经费审批','pending','')");
    check($summary($owner,['pendingCents'=>10000,'availableCents'=>30000]),'legacy reservation counted');
    $sec->req('POST','approvals/602/decision',['decision'=>'approved','comment'=>'isolated legacy check']);check($summary($owner,['spentCents'=>30000,'pendingCents'=>0,'availableCents'=>30000]),'legacy approval preserves balance');
    check((int)scalar($db,'SELECT COUNT(*) FROM approval_records WHERE expense_id=?',[$eid])===2,'review history retained');
    check((int)scalar($db,'SELECT COUNT(*) FROM notifications')>=5,'workflow notifications');
    check($summary($admin,['budgetCents'=>210000,'receivedCents'=>60000,'spentCents'=>30000,'pendingCents'=>0,'balanceCents'=>30000,'availableCents'=>30000,'deficitCents'=>0,'anomalyCount'=>0]),'final global summary reconciliation');
    echo "PASS: $count isolated fund HTTP/SQLite business checks\n";
} catch(Throwable $e){$exit=1;fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL);if(is_file($tmp.'/server.log'))fwrite(STDERR,substr((string)file_get_contents($tmp.'/server.log'),-3500));}
finally { if(is_resource($proc)){proc_terminate($proc);proc_close($proc);} $db=null; unset($s,$st); if(is_dir($tmp))removeTree($tmp); echo "Isolated test cleanup complete; live MySQL not used.\n"; }
exit($exit);
