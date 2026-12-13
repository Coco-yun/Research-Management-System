<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/Core/RouteAccess.php';
use App\Core\RouteAccess as R;
$text=file_get_contents(dirname(__DIR__).'/routes/api.php');
preg_match_all("/^\s*'((?:GET|POST|PATCH|DELETE) \/api\/v1\/[^']+)'\s*=>/m",$text,$m);
$routes=$m[1]; $count=0;
function verify(bool $ok,string $label):void {global $count;if(!$ok)throw new RuntimeException($label);++$count;}
verify(count($routes)===count(array_unique($routes)),'duplicate routes');
verify(count($routes)===count(R::RULES),'route count');
foreach($routes as $r)verify(isset(R::RULES[$r]),$r);
foreach(['1','101',(string)PHP_INT_MAX] as $v)verify(R::validId($v),$v);
foreach(['0','-1','01','1abc','1.0','1e2',' 1','999999999999999999999999',''] as $v)verify(!R::validId($v),$v);
echo "PASS: $count route coverage and ID checks\n";
