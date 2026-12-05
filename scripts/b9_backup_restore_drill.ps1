param(
    [string]$DbHost = "127.0.0.1",
    [string]$DbPort = "3306",
    [string]$DbName = "u646470441_ServicePlanBRA",
    [string]$DbUser = "root",
    [string]$DbPassword = "",
    [string]$LaragonRoot = "",
    [string]$BackupDir = ""
)

$ErrorActionPreference = "Stop"

if ([string]::IsNullOrWhiteSpace($LaragonRoot)) {
    if (Test-Path "C:\laragon") { $LaragonRoot = "C:\laragon" }
    elseif (Test-Path "C:\laragon2") { $LaragonRoot = "C:\laragon2" }
    else { $LaragonRoot = "C:\laragon" }
}
if ([string]::IsNullOrWhiteSpace($BackupDir)) {
    $BackupDir = Join-Path $LaragonRoot "backups\ServicePlan-BRA"
}

$mysqlDir = (Get-ChildItem "$LaragonRoot\bin\mysql\mysql*\bin", "$LaragonRoot\bin\mariadb\*\bin" -ErrorAction SilentlyContinue | Select-Object -First 1).FullName
if (-not $mysqlDir) {
    throw "Direktori binary MySQL/MariaDB Laragon tidak ditemukan."
}
$mysqlExe = Join-Path $mysqlDir "mysql.exe"
$mysqldumpExe = Join-Path $mysqlDir "mysqldump.exe"

if (-not (Test-Path $BackupDir)) {
    New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null
}

$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
$backupFile = Join-Path $BackupDir "b9-drill-$DbName-$stamp.sql"
$drillDb = "serviceplan_bra_b9_drill_$stamp" -replace '-', '_'

$authArgs = @("-h", $DbHost, "-P", $DbPort, "-u", $DbUser)
if ($DbPassword -ne "") { $authArgs += "-p$DbPassword" }

Write-Host "[1/4] Membuat backup penuh $DbName -> $backupFile" -ForegroundColor Cyan
& $mysqldumpExe @authArgs --single-transaction --routines --triggers --default-character-set=utf8mb4 $DbName | Out-File -FilePath $backupFile -Encoding utf8
if ($LASTEXITCODE -ne 0) { throw "mysqldump gagal." }

$hash = (Get-FileHash -Path $backupFile -Algorithm SHA256).Hash
$sizeKb = [Math]::Round((Get-Item $backupFile).Length / 1KB, 2)
Write-Host "      SHA-256: $hash ($sizeKb KB)" -ForegroundColor Gray

try {
    Write-Host "[2/4] Restore backup ke database uji sementara '$drillDb'..." -ForegroundColor Cyan
    & $mysqlExe @authArgs -e "CREATE DATABASE ``$drillDb`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    if ($LASTEXITCODE -ne 0) { throw "Gagal membuat database drill." }

    $escapedPath = $backupFile.Replace('\', '/')
    & $mysqlExe @authArgs --default-character-set=utf8mb4 $drillDb -e "source $escapedPath"
    if ($LASTEXITCODE -ne 0) { throw "Restore ke database drill gagal." }

    Write-Host "[3/4] Membandingkan jumlah baris 7 tabel inti antara '$DbName' dan '$drillDb'..." -ForegroundColor Cyan
    $tables = @("users", "assets", "work_orders", "parts", "purchase_requests", "purchase_orders", "asset_cost_transactions")
    $mismatches = 0
    foreach ($tbl in $tables) {
        $srcCnt = (& $mysqlExe @authArgs -N -B $DbName -e "SELECT COUNT(*) FROM ``$tbl``;").Trim()
        $dstCnt = (& $mysqlExe @authArgs -N -B $drillDb -e "SELECT COUNT(*) FROM ``$tbl``;").Trim()
        if ($srcCnt -ne $dstCnt) {
            Write-Host "      [MISMATCH] ${tbl}: source=$srcCnt vs restore=$dstCnt" -ForegroundColor Red
            $mismatches++
        } else {
            Write-Host "      [MATCH] ${tbl}: $srcCnt baris" -ForegroundColor Green
        }
    }
    if ($mismatches -gt 0) {
        throw "Backup/Restore drill gagal: ditemukan $mismatches ketidakcocokan tabel."
    }
    Write-Host "B9_BACKUP_RESTORE_DRILL_PASSED" -ForegroundColor Green
} finally {
    Write-Host "[4/4] Membersihkan database uji sementara '$drillDb'..." -ForegroundColor Cyan
    & $mysqlExe @authArgs -e "DROP DATABASE IF EXISTS ``$drillDb``;" | Out-Null
    Write-Host "      Backup tersimpan di: $backupFile" -ForegroundColor Gray
}
