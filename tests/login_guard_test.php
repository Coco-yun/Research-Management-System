<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';
use App\Core\LoginGuard;
$file = tempnam(sys_get_temp_dir(), 'research_guard_');
function check(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); echo "PASS: $label\n"; }
try {
    for ($i=0;$i<5;$i++) check(LoginGuard::reserve('Admin','127.0.0.1',$file,1000), 'attempt '.($i+1));
    check(!LoginGuard::reserve('admin','127.0.0.1',$file,1000), 'case-insensitive sixth attempt blocked');
    check(LoginGuard::reserve('other','127.0.0.1',$file,1000), 'other account available');
    check(LoginGuard::reserve('admin','127.0.0.2',$file,1000), 'other IP available');
    for ($i=0;$i<24;$i++) if (!LoginGuard::reserve('user'.$i,'127.0.0.1',$file,1000)) throw new RuntimeException('IP budget');
    check(!LoginGuard::reserve('fresh','127.0.0.1',$file,1000), 'IP limit');
    check(LoginGuard::reserve('admin','127.0.0.1',$file,1900), 'window expiry');
    check(!LoginGuard::validPassword('short') && LoginGuard::validPassword('LongPassword2026') && !LoginGuard::validPassword(str_repeat('a',73)), 'password policy');
} finally { unlink($file); }
