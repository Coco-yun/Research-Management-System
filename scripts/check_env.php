<?php
require dirname(__DIR__).'/bootstrap.php';
echo 'PHP: '.PHP_VERSION.PHP_EOL;
echo 'PHP binary: '.PHP_BINARY.PHP_EOL;
echo 'php.ini: '.(php_ini_loaded_file()?:'none').PHP_EOL;
echo 'OS: '.PHP_OS_FAMILY.PHP_EOL;
foreach(['PDO','pdo_mysql','pdo_sqlite','session','openssl','mbstring','fileinfo'] as $ext) echo $ext.': '.(extension_loaded($ext)?'OK':'MISSING').PHP_EOL;
echo 'PDO drivers: '.implode(', ',class_exists('PDO')?PDO::getAvailableDrivers():[]).PHP_EOL;
echo 'Storage writable: '.(is_writable(ROOT.'/storage/database')?'YES':'NO').PHP_EOL;
echo '.env exists: '.(is_file(ROOT.'/.env')?'YES':'NO').PHP_EOL;
if(is_file(ROOT.'/.env')) {try {$db=App\Core\Database::connect(); echo 'Database connection: OK ('.$db->getAttribute(PDO::ATTR_DRIVER_NAME).')'.PHP_EOL;}catch(Throwable $e){echo 'Database connection: FAILED ('.get_class($e).')'.PHP_EOL;}}
