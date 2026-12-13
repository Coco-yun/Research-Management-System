<?php
declare(strict_types=1);
namespace App\Core;

/** New documents are opaque files outside the public document root; never resolve legacy keys. */
final class DocumentPolicy
{
    public const MAX_BYTES = 10485760;
    public const MAX_FILES = 50;
    public const CATEGORIES = ['projects'=>['project','finance','closure'], 'achievements'=>['achievement']];
    private const MIME = ['pdf'=>['application/pdf'], 'png'=>['image/png'], 'jpg'=>['image/jpeg'], 'jpeg'=>['image/jpeg'], 'txt'=>['text/plain']];
    private const OFFICE = ['docx'=>'word/document.xml','xlsx'=>'xl/workbook.xml','pptx'=>'ppt/presentation.xml'];

    public static function category(string $kind, mixed $value): string
    {
        if (!is_string($value) || !in_array($value,self::CATEGORIES[$kind]??[],true)) throw new \DomainException('资料分类无效。',422);
        return $value;
    }
    public static function categoryOf(mixed $key): ?string
    {
        return is_string($key)&&preg_match('/^b11b-(project|finance|closure|achievement)-[0-9a-f]{64}$/D',$key,$m) ? $m[1] : null;
    }
    public static function filename(mixed $name): string
    {
        if (!is_string($name)||$name===''||strlen($name)>240||!preg_match('//u',$name)||trim($name)!==$name||preg_match('/[\x00-\x1f\x7f]/',$name)||strpbrk($name,"/\\:*?\"<>|")!==false||str_ends_with($name,'.')) throw new \DomainException('文件名无效，请使用简洁文件名。',422);
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        if (!isset(self::MIME[$ext])&&!isset(self::OFFICE[$ext])) throw new \DomainException('不支持此文件类型。允许 PDF、PNG、JPG、TXT、DOCX、XLSX、PPTX。',422);
        return $name;
    }
    public static function validateFile(string $path,mixed $name): string
    {
        $name=self::filename($name);
        $size=@filesize($path);
        if (!is_file($path)||is_link($path)||$size===false||$size<=0) throw new \DomainException('文件为空或不可读取。',422);
        if ($size>self::MAX_BYTES) throw new \DomainException('文件不得超过 10 MiB。',413);
        if (!class_exists(\finfo::class)) throw new \DomainException('服务器未启用 fileinfo 扩展，暂不能上传。',503);
        $ext=strtolower(pathinfo($name,PATHINFO_EXTENSION));
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($path);
        if (isset(self::MIME[$ext])) {
            if (!in_array($mime,self::MIME[$ext],true)) throw new \DomainException('文件内容与扩展名不匹配。',422);
            return $name;
        }
        if (!class_exists(\ZipArchive::class)) throw new \DomainException('Office 文件需要启用 PHP zip 扩展；可先上传 PDF。',503);
        $officeMime=['docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document','xlsx'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','pptx'=>'application/vnd.openxmlformats-officedocument.presentationml.presentation'];
        if (!in_array($mime,['application/zip',$officeMime[$ext]],true)) throw new \DomainException('Office 文件内容无效。',422);
        $zip=new \ZipArchive();
        if ($zip->open($path,\ZipArchive::RDONLY)!==true) throw new \DomainException('Office 文档结构无效。',422);
        try {
            if ($zip->numFiles>5000||$zip->locateName('[Content_Types].xml')===false||$zip->locateName(self::OFFICE[$ext])===false) throw new \DomainException('Office 文档类型或结构无效。',422);
            for($i=0;$i<$zip->numFiles;$i++) {
                $entry=$zip->getNameIndex($i);
                if ($entry===false||str_contains(strtolower($entry),'vbaproject.bin')||preg_match('~(^|/)\.\.(/|$)~',$entry)||str_starts_with($entry,'/')||str_contains($entry,'\\')) throw new \DomainException('不允许包含宏或异常路径的 Office 文件。',422);
            }
        } finally {$zip->close();}
        return $name;
    }
    private static function normalized(string $path): string
    {
        $path=rtrim(str_replace('\\','/',$path),'/');
        return PHP_OS_FAMILY==='Windows'?strtolower($path):$path;
    }
    public static function isUnder(string $path,string $root): bool
    {
        $p=self::normalized($path);$r=self::normalized($root);
        return $p===$r||str_starts_with($p,$r.'/');
    }
    public static function directory(string $projectRoot,bool $create=false): ?string
    {
        $root=realpath($projectRoot);
        if ($root===false||!is_dir($root)) throw new \DomainException('项目目录不可用。',503);
        $private=dirname($root).DIRECTORY_SEPARATOR.basename($root).'_private';
        $directory=$private.DIRECTORY_SEPARATOR.'documents';
        // Refuse public storage even when the web server is misconfigured to serve a parent directory.
        $documentRoot=(string)($_SERVER['DOCUMENT_ROOT']??'');
        $web=$documentRoot!==''?realpath($documentRoot):false;
        if (($web!==false&&self::isUnder($directory,$web))||self::isUnder($directory,$root)) throw new \DomainException('资料存储目录处于网站公开范围，请将站点根目录设为 public。',503);
        foreach([$private,$directory] as $dir){
            if (is_link($dir)) throw new \DomainException('资料存储目录不能是链接。',503);
            if (!is_dir($dir)) {
                if (!$create) return null;
                if (!@mkdir($dir,0700)&&!is_dir($dir)) throw new \DomainException('无法创建私有资料存储目录。',503);
            }
            $resolved=realpath($dir);
            if ($resolved===false||self::normalized($resolved)!==self::normalized($dir)) throw new \DomainException('资料存储目录路径不安全。',503);
        }
        return $directory;
    }
    public static function path(?string $directory,mixed $key): ?string
    {
        if ($directory===null||self::categoryOf($key)===null) return null;
        $path=$directory.DIRECTORY_SEPARATOR.$key.'.blob';
        if (is_link($path)) return null;
        if (file_exists($path)) {
            $real=realpath($path);
            if ($real===false||self::normalized($real)!==self::normalized($path)||!is_file($path)) return null;
        }
        return $path;
    }
    public static function editable(array $u,array $parent,string $kind): bool
    {
        $id=(int)($u['id']??0);$dept=(int)($u['department_id']??0);
        $allowed=$id>0&&match($u['role']??''){
            'admin'=>true,
            'secretary'=>$dept>0&&$dept===(int)$parent['department_id'],
            'researcher'=>$id===(int)$parent['owner_id'],
            default=>false,
        };
        return $allowed&&in_array($parent['status'],$kind==='projects'?['draft','returned','approved','active']:['draft','returned'],true);
    }
}
