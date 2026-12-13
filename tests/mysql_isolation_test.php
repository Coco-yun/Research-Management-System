<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit(1);
function connectTest(?string $name=null): PDO {
    if ($name !== 'research_system_test') throw new RuntimeException('Only the fixed test database is allowed');
    $password=getenv('RESEARCH_TEST_PASSWORD');
    if ($password===false || $password==='') throw new RuntimeException('Set RESEARCH_TEST_PASSWORD in the current CMD first');
    return new PDO('mysql:host=127.0.0.1;port=3306;dbname=research_system_test;charset=utf8mb4','research_test',$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
}
function check(bool $ok,string $label): void {global $count;if(!$ok)throw new RuntimeException($label);++$count;echo "PASS: $label\n";}
function probe(string $name,string $token): void {
    $db=connectTest($name);
    if ($db->query('SELECT DATABASE()')->fetchColumn()!==$name || $db->query('SELECT token FROM e1_test_marker WHERE id=1')->fetchColumn()!==$token) throw new RuntimeException('Test marker mismatch');
    $db->exec('SET SESSION innodb_lock_wait_timeout=2');
    try {$db->exec('UPDATE e1_test_marker SET counter=counter+1 WHERE id=1');echo "UPDATED\n";}
    catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1205)throw $e;echo "LOCK_TIMEOUT\n";}
}
function worker(string $name,string $token): string {
    $cmd=[PHP_BINARY];if(php_ini_loaded_file())array_push($cmd,'-c',php_ini_loaded_file());array_push($cmd,__FILE__,'--worker',$name,$token);
    $p=proc_open($cmd,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__),null,['bypass_shell'=>true]);
    if(!is_resource($p))throw new RuntimeException('Worker launch failed');
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($p);
    if($code!==0)throw new RuntimeException('Worker failed: '.trim($err));return trim($out);
}
if (($argv[1]??'')==='--worker') {try{if($argc!==4)throw new RuntimeException('Invalid worker arguments');probe($argv[2],$argv[3]);exit(0);}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}}
if($argc!==1){fwrite(STDERR,"Run without arguments\n");exit(1);}
$count=0;$owned=[];$locked=false;$db=null;$exit=0;$name='research_system_test';$token=bin2hex(random_bytes(16));
try {
    if(!in_array('mysql',PDO::getAvailableDrivers(),true)||!function_exists('proc_open'))throw new RuntimeException('PDO MySQL and proc_open required');
    $db=connectTest($name);
    echo 'Server version: '.$db->query('SELECT VERSION()')->fetchColumn().PHP_EOL;
    echo 'Isolated database: '.$name.PHP_EOL;
    if ($db->query('SELECT DATABASE()')->fetchColumn()!==$name || $db->query('SELECT CURRENT_USER()')->fetchColumn()!=='research_test@127.0.0.1') throw new RuntimeException('Unexpected database or account');
    $locked=(int)$db->query("SELECT GET_LOCK('research_system_test_e1',0)")->fetchColumn()===1;
    if(!$locked)throw new RuntimeException('Another isolation test is running');
    if((int)$db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()!==0)throw new RuntimeException('Test database is not empty; no tables modified');
    check(true,'isolated database selected');
    $schema=file_get_contents(dirname(__DIR__).'/database/mysql/schema.sql');if($schema===false)throw new RuntimeException('Schema unavailable');
    // Accept only the known unqualified CREATE statements; never execute arbitrary migration SQL.
    $schema=preg_replace('/^\xEF\xBB\xBF/','',$schema);$statements=array_filter(array_map('trim',explode(';',$schema)));
    $tables=[];foreach($statements as $sql){if(preg_match('/^CREATE TABLE ([a-z_]+) \(/i',$sql,$m)){if(!preg_match('/\) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4$/i',$sql)||preg_match('/\b(?:REFERENCES|TABLE)\s+[`\w]+\s*\./i',$sql))throw new RuntimeException('Unsafe table definition');$tables[]=$m[1];}elseif(!preg_match('/^CREATE INDEX [a-z_]+ ON [a-z_]+\([a-z_, ]+\)$/i',$sql))throw new RuntimeException('Unexpected schema statement');}
    foreach($statements as $sql){$db->exec($sql);if(preg_match('/^CREATE TABLE ([a-z_]+) \(/i',$sql,$m))$owned[]=$m[1];}
    check(count($tables)===22 && (int)$db->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND engine='InnoDB'")->fetchColumn()===22,'22 business tables use InnoDB');
    $db->exec("INSERT INTO departments(id,name) VALUES(1,'Test department');");$db->exec("INSERT INTO roles(id,code,name) VALUES(1,'admin','Test admin'),(2,'secretary','Test secretary'),(3,'researcher','Test researcher')");
    $s=$db->prepare('INSERT INTO users(id,username,password,real_name,role_id,department_id,active) VALUES(?,?,?,?,?,?,?)');$s->execute([1,'test_owner',password_hash(bin2hex(random_bytes(16)),PASSWORD_DEFAULT),'Test owner',3,1,1]);$s=null;
    $db->exec("INSERT INTO projects(id,code,name,owner_id,department_id,status) VALUES(101,'TEST-E1','Test project',1,1,'active')");
    check((int)$db->query('SELECT COUNT(*) FROM projects')->fetchColumn()===1,'synthetic project seeded');
    $db->exec('CREATE TABLE e1_test_marker(id INT PRIMARY KEY,token CHAR(32) NOT NULL,counter INT NOT NULL) ENGINE=InnoDB');$owned[]='e1_test_marker';$s=$db->prepare('INSERT INTO e1_test_marker VALUES(1,?,0)');$s->execute([$token]);$s=null;
    $db->beginTransaction();$db->exec('UPDATE e1_test_marker SET counter=10 WHERE id=1');
    check(worker($name,$token)==='LOCK_TIMEOUT','independent process blocked by InnoDB row lock');
    $db->rollBack();check((int)$db->query('SELECT counter FROM e1_test_marker')->fetchColumn()===0,'transaction rollback restored counter');
    check(worker($name,$token)==='UPDATED','independent process writes after lock release');
    check((int)$db->query('SELECT counter FROM e1_test_marker')->fetchColumn()===1,'committed update visible across connections');
}catch(Throwable $e){fwrite(STDERR,'FAIL: '.$e->getMessage().PHP_EOL);$exit=1;}
finally{
    if($db instanceof PDO){
        try{
            if($db->inTransaction())$db->rollBack();$s=null;
            if($locked && $owned){
                $db->exec('SET SESSION FOREIGN_KEY_CHECKS=0');
                foreach(array_reverse($owned) as $table)$db->exec('DROP TABLE `'.$table.'`');
                $db->exec('SET SESSION FOREIGN_KEY_CHECKS=1');
            }
            if($locked && $exit===0)check((int)$db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()===0,'owned temporary tables removed; test database retained');
        }catch(Throwable $e){fwrite(STDERR,'WARNING: test cleanup failed: '.$e->getMessage().PHP_EOL);$exit=1;}
        $db=null;
    }
}
if($exit===0)echo "PASS: $count isolated MySQL environment checks; live business database not selected.\n";exit($exit);
