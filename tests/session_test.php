<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
use App\Core\Auth;
$now=time();
foreach ([['user_id'=>1], ['user_id'=>1,'credential_stamp'=>'x','issued_at'=>$now-1801,'last_seen'=>$now-1801], ['user_id'=>1,'credential_stamp'=>'x','issued_at'=>$now-28801,'last_seen'=>$now]] as $session) {
    $_SESSION=$session;
    if(Auth::user()!==null || $_SESSION!==[]) throw new RuntimeException('Expired session not cleared');
}
echo "PASS: 3 expired/legacy session cases\n";
