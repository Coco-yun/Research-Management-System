$ErrorActionPreference='Stop'
try {
  $root=$PSScriptRoot
  $parent=Split-Path -Parent $root
  $private=Join-Path $parent 'ResearchSystem_private'
  $dest=Join-Path $parent ('ResearchSystem_delivery_backup_'+(Get-Date -Format 'yyyyMMdd_HHmmss')+'_'+[guid]::NewGuid().ToString('N').Substring(0,6))
  $dump='D:\phpstudy_pro\Extensions\MySQL5.7.26\bin\mysqldump.exe'
  if(!(Test-Path -LiteralPath $dump -PathType Leaf)){throw 'mysqldump not found'}
  New-Item -ItemType Directory -Path $dest | Out-Null
  $sql=Join-Path $dest 'research_system.sql'
  Write-Host 'Enter MySQL root password at the native prompt; it is not written to the report.'
  & $dump --host=127.0.0.1 --user=root --password --ssl-mode=DISABLED --single-transaction --quick --no-tablespaces --default-character-set=utf8mb4 --set-gtid-purged=OFF --routines --events --triggers --databases research_system "--result-file=$sql"
  if($LASTEXITCODE -ne 0 -or !(Test-Path -LiteralPath $sql) -or (Get-Item -LiteralPath $sql).Length -eq 0){throw 'Database dump failed; backup incomplete'}
  function CopyTree($source,$target){
    & robocopy $source $target /E /XJ /SL /R:1 /W:1 /NP /NFL /NDL
    if($LASTEXITCODE -ge 8){throw "Copy failed: $source"}
  }
  CopyTree $root (Join-Path $dest 'ResearchSystem')
  if(Test-Path -LiteralPath $private -PathType Container){CopyTree $private (Join-Path $dest 'ResearchSystem_private')}else{Write-Host 'Private attachment directory does not exist; no directory copied.'}
  Get-FileHash -LiteralPath $sql -Algorithm SHA256 | Format-List | Out-File -FilePath (Join-Path $dest 'database_sha256.txt') -Encoding utf8
  'Backup commands completed. Restore has NOT been tested. Contains confidential data and credentials.' | Set-Content -LiteralPath (Join-Path $dest 'BACKUP_STATUS.txt')
  Write-Host "Backup created: $dest"
  Write-Host 'Keep local and confidential. Do not upload the backup or SQL dump to chat.'
  exit 0
}catch{Write-Host ('FAIL: '+$_.Exception.Message);Write-Host 'Any partially created backup is incomplete; do not use it as a verified restore point.';exit 1}
