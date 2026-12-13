<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Core\{ApiResponse,ApiSupport as S,ArchiveStore,DocumentPolicy};
final class ArchiveController
{
    private static function root():string{return dirname(__DIR__,3);}
    private static function error(\DomainException $e):void
    {
        $status=in_array($e->getCode(),[403,404,409,413,422,503],true)?$e->getCode():422;
        ApiResponse::error(match($status){403=>'FORBIDDEN',404=>'NOT_FOUND',409=>'STATE_CONFLICT',413=>'FILE_TOO_LARGE',503=>'STORAGE_UNAVAILABLE',default=>'VALIDATION_ERROR'},$e->getMessage(),$status);
    }
    private static function listing(string $kind):void
    {
        try{$r=ArchiveStore::listing(S::user(),$kind,$_GET,self::root());}catch(\DomainException $e){self::error($e);return;}
        ApiResponse::success($r['rows'],200,$r['meta']);
    }
    private static function upload(string $kind,string $target):void
    {
        $u=S::writeUser();$f=$_FILES['file']??null;
        if(!is_array($f)||!isset($f['error'])||!is_int($f['error'])){ApiResponse::error('VALIDATION_ERROR','请选择文件。请求也可能超出 PHP 上传限制。',422);return;}
        if(in_array($f['error'],[UPLOAD_ERR_INI_SIZE,UPLOAD_ERR_FORM_SIZE],true)){ApiResponse::error('FILE_TOO_LARGE','文件超出 PHP 上传限制。',413);return;}
        if($f['error']!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])){ApiResponse::error('VALIDATION_ERROR','上传未成功，请重新选择文件。',422);return;}
        try{$r=ArchiveStore::store($u,$kind,(int)$target,$f['tmp_name'],$f['name']??null,$_POST['category']??null,self::root(),'move_uploaded_file');}catch(\DomainException $e){self::error($e);return;}
        ApiResponse::success($r,201);
    }
    private static function download(string $kind,string $target,string $id):void
    {
        try{$r=ArchiveStore::download(S::user(),$kind,(int)$target,(int)$id,self::root());}catch(\DomainException $e){self::error($e);return;}
        $handle=@fopen($r['path'],'rb');if(!$handle){ApiResponse::error('NOT_FOUND','文件不可读取。',404);return;}
        $stat=fstat($handle);if(!$stat||$stat['size']>DocumentPolicy::MAX_BYTES||$stat['size']<1){fclose($handle);ApiResponse::error('STATE_CONFLICT','文件大小异常。',409);return;}
        $ext=strtolower(pathinfo($r['name'],PATHINFO_EXTENSION));
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        header('Content-Type: application/octet-stream');header('X-Content-Type-Options: nosniff');header('Cache-Control: private, no-store');
        header("Content-Security-Policy: sandbox; default-src 'none'");
        header('Content-Disposition: attachment; filename="document.'.$ext.'"; filename*=UTF-8\'\''.rawurlencode($r['name']));
        header('Content-Length: '.(string)$stat['size']);fpassthru($handle);fclose($handle);exit;
    }
    private static function remove(string $kind,string $target,string $id):void
    {
        try{$r=ArchiveStore::remove(S::writeUser(),$kind,(int)$target,(int)$id,self::root());}catch(\DomainException $e){self::error($e);return;}
        ApiResponse::success($r);
    }
    public static function projects():void{self::listing('projects');}
    public static function achievements():void{self::listing('achievements');}
    public static function uploadProject(string $id):void{self::upload('projects',$id);}
    public static function uploadAchievement(string $id):void{self::upload('achievements',$id);}
    public static function downloadProject(string $id,string $attachmentId):void{self::download('projects',$id,$attachmentId);}
    public static function downloadAchievement(string $id,string $attachmentId):void{self::download('achievements',$id,$attachmentId);}
    public static function deleteProject(string $id,string $attachmentId):void{self::remove('projects',$id,$attachmentId);}
    public static function deleteAchievement(string $id,string $attachmentId):void{self::remove('achievements',$id,$attachmentId);}
}
