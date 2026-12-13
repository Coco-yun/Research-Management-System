<?php
require dirname(__DIR__).'/bootstrap.php';
use App\Core\Database;
try {
    if (PHP_SAPI !== 'cli') throw new RuntimeException('CLI only');
    if (!is_file(ROOT.'/.env')) throw new RuntimeException('Copy .env.example to .env and configure DB first');
    $password=getenv('RESEARCH_ADMIN_PASSWORD');
    if ($password===false || strlen($password)<12) throw new RuntimeException('Set RESEARCH_ADMIN_PASSWORD to at least 12 characters before installation');
    $db=Database::connect(); $driver=$db->getAttribute(PDO::ATTR_DRIVER_NAME);
    $existing=$driver==='sqlite' ? $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll() : $db->query('SHOW TABLES')->fetchAll();
    if($existing) throw new RuntimeException('Database is not empty; installation stopped to protect existing data');
    if($driver==='sqlite') $db->beginTransaction();
    foreach(explode(';',file_get_contents(ROOT.'/database/'.$driver.'/schema.sql')) as $sql) if(trim($sql)!=='') $db->exec($sql);
    if(!$db->inTransaction()) $db->beginTransaction();
    $db->exec("INSERT INTO departments(id,name) VALUES(1,'示例学院')");
    $db->exec("INSERT INTO roles(id,code,name) VALUES(1,'admin','系统管理员'),(2,'secretary','科研秘书'),(3,'researcher','科研人员')");
    $db->exec("INSERT INTO permissions(id,code) VALUES(1,'dashboard.view')");
    $db->exec('INSERT INTO role_permissions(role_id,permission_id) VALUES(1,1),(2,1),(3,1)');
    $s=$db->prepare('INSERT INTO users(username,password,real_name,role_id,department_id) VALUES(?,?,?,?,?)');
    $s->execute(['admin',password_hash($password,PASSWORD_DEFAULT),'系统管理员',1,1]);
    $db->commit(); echo "Installation successful. Login username: admin\n";
} catch(Throwable $ex) { if(isset($db)&&$db->inTransaction())$db->rollBack(); fwrite(STDERR,'Install failed: '.$ex->getMessage().PHP_EOL); exit(1); }
