<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/Core/BudgetPolicy.php';
require_once dirname(__DIR__).'/app/Core/ExpensePolicy.php';
require_once dirname(__DIR__).'/app/Core/ExpenseApproval.php';
use App\Core\ExpenseApproval as A;
use App\Core\ExpensePolicy as E;
$n=0;
function check(bool $pass,string $label): void {global $n;if(!$pass){fwrite(STDERR,"FAIL: $label\n");exit(1);}++$n;}
$u=['id'=>2,'role'=>'secretary','department_id'=>1];$p=['id'=>101,'department_id'=>1,'status'=>'active'];$e=['id'=>501,'applicant_id'=>3,'status'=>'submitted'];$ar=['id'=>602,'expense_id'=>501,'reviewer_id'=>2,'stage'=>'经费审批','decision'=>'pending'];
check(A::authorized($u,$p,$e,$ar),'legacy valid review');
foreach([['role'=>'admin'],['role'=>'researcher'],['id'=>4],['id'=>3],['department_id'=>2],['department_id'=>0]] as $v)check(!A::authorized(array_replace($u,$v),$p,$e,$ar),'invalid reviewer');
check(!A::authorized($u,array_replace($p,['department_id'=>2]),$e,$ar),'cross department');
foreach([['applicant_id'=>2],['status'=>'draft'],['status'=>'returned'],['status'=>'approved'],['id'=>500]] as $v)check(!A::authorized($u,$p,array_replace($e,$v),$ar),'invalid expense');
foreach([['reviewer_id'=>3],['decision'=>'approved'],['decision'=>'returned'],['stage'=>'成果审核'],['expense_id'=>999],['expense_id'=>null]] as $v)check(!A::authorized($u,$p,$e,array_replace($ar,$v)),'invalid approval');
foreach([['approved','',true],['returned','补充材料',true],['returned','',false],['returned','  ',false],['returned',"\n\t",false],['returned',"\u{3000}",false],['approved',str_repeat('a',4000),true],['approved',str_repeat('a',4001),false],['approved',"\0",false],['approved',"\xff",false],['pending','ok',false]] as [$d,$c,$ok])check(A::validComment($d,$c)===$ok,'comment validation');
foreach([[50000000,50000000,0,1250000,true],[100,100,30,70,true],[100,100,30,71,false],[100,70,30,41,false],[70,100,30,41,false],[0,0,0,0,true]] as [$b,$r,$s,$pnd,$ok])check(A::funded($b,$r,$s,$pnd)===$ok,'funding check');
check(E::available(50000000,50000000,0,1250000)===E::available(50000000,50000000,1250000,0),'approval no double deduction');
check(E::available(50000000,50000000,0,0)-E::available(50000000,50000000,0,1250000)===1250000,'return releases reservation');
$workflow=file_get_contents(dirname(__DIR__).'/app/Core/Workflow.php');check(str_contains($workflow,'ExpenseApproval::decide($id,$user,$decision,$comment)'),'workflow dispatch present');
echo "PASS: $n expense approval policy and dispatch checks\n";
