<?php
declare(strict_types=1);
// Run only against a disposable clone with SQLite. Never loads the live bootstrap.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) { fwrite(STDERR,"BLOCKED: enable pdo_sqlite in the CLI php.ini. No data modified.\n"); exit(2); }
if (!function_exists('proc_open') || !ini_get('allow_url_fopen')) { fwrite(STDERR,"BLOCKED: proc_open and allow_url_fopen are required.\n"); exit(2); }
$root=dirname(__DIR__); $tmp=sys_get_temp_dir().DIRECTORY_SEPARATOR.'research07c-'.bin2hex(random_bytes(10));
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
    $base='http://'.$address; $anon=new Client($base); $anon->req('GET','achievement-statistics',null,401); check(true,'anonymous reports denied');
    $admin=new Client($base); $owner=new Client($base); $sec=new Client($base); $other=new Client($base); $nr=new Client($base);
    foreach([[$admin,'admin','admin'],[$owner,'owner','researcher'],[$sec,'secretary','secretary'],[$other,'other','researcher'],[$nr,'noReviewer','researcher']] as [$c,$name,$role])check($c->login($name,$password)['role']===$role,'login '.$name);
    check(count($owner->req('GET','achievement-categories')['data'])===4,'four categories');
    check($admin->req('GET','achievement-statistics')['data']['total']===0,'empty statistics');
    $owner->req('GET','achievement-statistics?year=bad',null,422);check(true,'invalid year rejected');
    $data=['title'=>'Backend07C test','type'=>'paper','ownerId'=>3,'departmentId'=>1,'publicationDate'=>'2026-02-01','description'=>'isolated fixture','authorIds'=>[3,4],'projectIds'=>[101]];
    $owner->req('POST','achievements',array_replace($data,['title'=>'   ']),422);check((int)scalar($db,'SELECT COUNT(*) FROM achievements')===0,'invalid title rejected');
    $owner->req('POST','achievements',array_replace($data,['projectIds'=>[102]]),422);check((int)scalar($db,'SELECT COUNT(*) FROM achievements')===0 && (int)scalar($db,'SELECT COUNT(*) FROM achievement_authors')===0,'cross-scope project rolls back create');
    $owner->req('POST','achievements',array_replace($data,['authorIds'=>[3,3]]),422);check((int)scalar($db,'SELECT COUNT(*) FROM achievements')===0,'duplicate author rejected');
    $owner->req('POST','achievements',array_replace($data,['authorIds'=>[3,5]]),422);check((int)scalar($db,'SELECT COUNT(*) FROM achievements')===0,'inactive author rejected');
    $a=$owner->req('POST','achievements',$data)['data'];$id=(int)$a['id'];$path='achievements/'.$id;
    check($a['status']==='draft'&&$a['authorIds']===[3,4]&&$a['projectIds']===[101],'create draft with authors and project');
    check((int)scalar($db,'SELECT COUNT(*) FROM project_achievements WHERE achievement_id=?',[$id])===1,'project link persisted');
    $authors=$owner->req('GET',$path.'/authors')['data'];check(array_map('intval',array_column($authors,'authorOrder'))===[1,2],'author order persisted');
    $other->req('GET',$path,null,404);$other->req('PATCH',$path,['title'=>'unauthorized'],404);check(true,'cross-owner read/write denied');
    check($other->req('GET','achievement-statistics')['data']['total']===0 && $sec->req('GET','achievement-statistics')['data']['total']===1,'statistics scope');
    check($admin->req('GET','achievement-statistics?year=2026')['data']['total']===1&&$admin->req('GET','achievement-statistics?year=2025')['data']['total']===0,'year filter');
    $owner->req('PATCH',$path,['title'=>'Should rollback','projectIds'=>[102]],422);check(scalar($db,'SELECT title FROM achievements WHERE id=?',[$id])===$data['title'],'invalid relation rolls back edit');
    $a=$owner->req('PATCH',$path,['title'=>'Updated test','authorIds'=>[4,3]])['data'];check($a['title']==='Updated test'&&$a['authorIds']===[4,3],'edit and reorder');
    $nr->req('POST','achievements',array_replace($data,['ownerId'=>6,'departmentId'=>3,'authorIds'=>[6],'projectIds'=>[],'status'=>'submitted']),409);check((int)scalar($db,'SELECT COUNT(*) FROM achievements')===1,'no reviewer rolls back submission');
    check($owner->req('POST',$path.'/submit',[])['data']['status']==='submitted','submit draft');
    $review=(int)scalar($db,"SELECT id FROM approval_records WHERE achievement_id=? AND decision='pending'",[$id]);check($review>0&&(int)scalar($db,'SELECT reviewer_id FROM approval_records WHERE id=?',[$review])===2,'assigned department secretary');
    $reviewPath='approvals/'.$review;
    check((int)$sec->req('GET',$reviewPath)['data']['id']===$review,'secretary approval detail visible before decision');
    check((int)$owner->req('GET',$reviewPath)['data']['id']===$review,'owner approval detail visible');
    $other->req('GET',$reviewPath,null,404);check(true,'other owner approval detail denied');
    $nr->req('GET',$reviewPath,null,404);check(true,'other department approval detail denied');
    check(in_array($review,array_map('intval',array_column($sec->req('GET','approvals?decision=pending')['data'],'id')),true),'secretary pending approval listed');
    check(count($other->req('GET','approvals')['data'])===0,'other owner approval list empty');
    $owner->req('POST',$path.'/submit',[],409);$owner->req('PATCH',$path,['title'=>'blocked'],409);check(true,'duplicate submission and submitted edit denied');
    $admin->req('POST','approvals/'.$review.'/decision',['decision'=>'approved','comment'=>'wrong reviewer'],409);check(true,'unassigned admin cannot approve');
    $sec->req('POST','approvals/'.$review.'/decision',['decision'=>'returned','comment'=>''],422);check(true,'return requires comment');
    $returned=$sec->req('POST','approvals/'.$review.'/decision',['decision'=>'returned','comment'=>'Test return'])['data'];check($returned['decision']==='returned' && (int)$returned['id']===$review && scalar($db,'SELECT decision FROM approval_records WHERE id=?',[$review])==='returned','return response matches committed approval');check($owner->req('GET',$path)['data']['status']==='returned','returned status');
    $a=$owner->req('PATCH',$path,['title'=>'Resubmitted test','status'=>'submitted'])['data'];check($a['status']==='submitted','edit and resubmit');
    $review2=(int)scalar($db,"SELECT id FROM approval_records WHERE achievement_id=? AND decision='pending'",[$id]);check($review2>$review,'new pending review');
    $approved=$sec->req('POST','approvals/'.$review2.'/decision',['decision'=>'approved','comment'=>'Test approved'])['data'];check($approved['decision']==='approved' && (int)$approved['id']===$review2 && scalar($db,'SELECT decision FROM approval_records WHERE id=?',[$review2])==='approved','approve response matches committed approval');check($owner->req('GET',$path)['data']['status']==='approved','approval updates status');
    $sec->req('POST','approvals/'.$review2.'/decision',['decision'=>'approved','comment'=>'repeat'],409);check(true,'duplicate approval denied');
    $owner->req('PATCH',$path,['title'=>'blocked'],409);$owner->req('DELETE',$path,null,409);check(true,'approved edit and delete denied');
    $draft=$owner->req('POST','achievements',array_replace($data,['projectIds'=>[]]))['data'];$draftId=(int)$draft['id'];$owner->req('DELETE','achievements/'.$draftId);check((int)scalar($db,'SELECT COUNT(*) FROM achievements WHERE id=?',[$draftId])===0,'unreferenced draft deleted');
    check((int)scalar($db,'SELECT COUNT(*) FROM approval_records WHERE achievement_id=?',[$id])===2,'review history preserved');
    check((int)scalar($db,'SELECT COUNT(*) FROM notifications')>=4,'workflow notifications written');
    echo "PASS: $count isolated HTTP/SQLite business checks\n";
} catch(Throwable $e){$exit=1;fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL);if(is_file($tmp.'/server.log'))fwrite(STDERR,substr((string)file_get_contents($tmp.'/server.log'),-3500));}
finally { if(is_resource($proc)){proc_terminate($proc);proc_close($proc);} $db=null; unset($s); if(is_dir($tmp))removeTree($tmp); echo "Isolated test cleanup complete; live MySQL not used.\n"; }
exit($exit);
