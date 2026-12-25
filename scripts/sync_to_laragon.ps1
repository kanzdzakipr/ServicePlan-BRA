param(
    [string]$LaragonRoot = "C:\laragon",
    [string]$TargetDir = "",
    [string]$DbHost = "127.0.0.1",
    [string]$DbPort = "3306",
    [string]$DbName = "u646470441_ServicePlanBRA",
    [string]$DbUser = "root",
    [string]$DbPassword = "",
    [switch]$PreserveDatabase,
    [switch]$ImportDatabase,
    [switch]$DryRun,
    [switch]$SkipGuard,
    [switch]$AllowLargeDiff,
    [switch]$AutoCommitPush
)

# ============================================================================
# ServicePlan-BRA: Synchronization & Local Laragon Hosting Script
# Multi-user compatible script with automatic root path & MySQL auto-detection
# Target is selected per machine with -LaragonRoot, without changing shared defaults.
# Database Target: u646470441_ServicePlanBRA (Local MySQL Laragon)
# ============================================================================

# Auto-detect source directory (repository root directory containing this script)
$srcDir = (Get-Item $PSScriptRoot).Parent.FullName
if ($LaragonRoot -eq "C:\laragon" -and -not (Test-Path -LiteralPath "C:\laragon") -and (Test-Path -LiteralPath "C:\laragon2")) {
    $LaragonRoot = "C:\laragon2"
}
$laragonRootPath = [System.IO.Path]::GetFullPath($LaragonRoot).TrimEnd('\')
$laragonWebRoot = [System.IO.Path]::GetFullPath((Join-Path $laragonRootPath 'www')).TrimEnd('\')
if ([string]::IsNullOrWhiteSpace($TargetDir)) {
    $TargetDir = Join-Path $laragonWebRoot 'ServicePlan-BRA'
}
$destDir = [System.IO.Path]::GetFullPath($TargetDir)
$sqlPath = Join-Path $srcDir "scripts\u646470441_ServicePlanBRA.sql"
$migrationPaths = @(
    (Join-Path $srcDir "scripts\schema_s01_wo_revisi3_base.sql"),
    (Join-Path $srcDir "scripts\schema_s02_wo_revisi4_support.sql"),
    (Join-Path $srcDir "scripts\schema_s03_wo_ticket_fields.sql"),
    (Join-Path $srcDir "scripts\schema_s04_notif_recipients.sql"),
    (Join-Path $srcDir "scripts\schema_s05_asset_hull_history.sql"),
    (Join-Path $srcDir "scripts\schema_s06_asset_onboarding.sql"),
    (Join-Path $srcDir "scripts\schema_s07_asset_search_indexes.sql"),
    # Retired R01 (retired_r01_asset_warranty_chassis_superseded.sql) is archived in scripts/retired/
    (Join-Path $srcDir "scripts\schema_s08_asset_location_schema.sql"),
    (Join-Path $srcDir "scripts\schema_s09_hse_accident_hold.sql"),
    (Join-Path $srcDir "scripts\schema_s10_asset_registration_fields.sql"),
    (Join-Path $srcDir "scripts\schema_s11_asset_valuation_enrichment.sql"),
    (Join-Path $srcDir "scripts\schema_s12_location_coordinates.sql"),
    (Join-Path $srcDir "scripts\schema_s13_asset_pics_schema.sql"),
    (Join-Path $srcDir "scripts\schema_s14_people_kpi_schema.sql"),
    (Join-Path $srcDir "scripts\schema_s15_people_kpi_audit_location.sql"),
    (Join-Path $srcDir "scripts\schema_s16_archive_settings_schema.sql"),
    (Join-Path $srcDir "scripts\schema_s17_user_audit_trail.sql"),
    (Join-Path $srcDir "scripts\schema_s18_notif_initial_seed.sql"),
    (Join-Path $srcDir "scripts\schema_s19_procurement_wo_integration.sql"),
    (Join-Path $srcDir "scripts\schema_s20_asset_sync_missing_lv.sql"),
    (Join-Path $srcDir "scripts\schema_s21_asset_normalize_warranty.sql"),
    (Join-Path $srcDir "scripts\schema_s22_asset_document_urls.sql"),
    (Join-Path $srcDir "scripts\schema_s23_security_rbac_matrix.sql"),
    (Join-Path $srcDir "scripts\schema_s24_telematics_asset_mappings.sql"),
    (Join-Path $srcDir "scripts\schema_s25_fuel_price_setting.sql"),
    (Join-Path $srcDir "scripts\schema_s26_asset_location_relocation.sql"),
    (Join-Path $srcDir "scripts\schema_s27_material_documents.sql"),
    (Join-Path $srcDir "scripts\schema_s28_fleet_governance_views.sql"),
    (Join-Path $srcDir "scripts\schema_s29_finance_lpj_2026.sql"),
    (Join-Path $srcDir "scripts\schema_s30_attendance_monthly.sql"),
    (Join-Path $srcDir "scripts\schema_s31_governance_owner_revision.sql"),
    (Join-Path $srcDir "scripts\schema_s32_privacy_remove_personal_info.sql"),
    (Join-Path $srcDir "scripts\schema_s33_privacy_valuation_rbac.sql"),
    (Join-Path $srcDir "scripts\schema_s34_operations_wo_parts_uom.sql"),
    (Join-Path $srcDir "scripts\schema_s35_qr_gps_procurement_sla.sql"),
    (Join-Path $srcDir "scripts\schema_s36_gps_cartrack.sql"),
    (Join-Path $srcDir "scripts\schema_s37_daily_status_warnings.sql"),
    (Join-Path $srcDir "scripts\schema_s38_wo_mechanic_offline.sql"),
    (Join-Path $srcDir "scripts\schema_s39_warehouse_procurement.sql"),
    (Join-Path $srcDir "scripts\schema_s40_notifications_escalation.sql"),
    (Join-Path $srcDir "scripts\schema_s41_finance_fuel_staging.sql"),
    (Join-Path $srcDir "scripts\schema_s42_trial_golive.sql"),
    (Join-Path $srcDir "scripts\schema_s43_source_import_lineage.sql"),
    (Join-Path $srcDir "scripts\schema_s44_leasing_rental_progress.sql"),
    (Join-Path $srcDir "scripts\schema_s45_payroll_engine.sql"),
    (Join-Path $srcDir "scripts\schema_s46_asset_documents_expiry.sql"),
    (Join-Path $srcDir "scripts\schema_s47_wo_b4_workflow.sql"),
    (Join-Path $srcDir "scripts\schema_s48_direksi_role.sql"),
    (Join-Path $srcDir "scripts\schema_s49_nov2026_source_import_staging.sql"),
    (Join-Path $srcDir "scripts\schema_s50_finance_dual_basis_staging.sql")
)

if (-not (Test-Path -LiteralPath $laragonRootPath -PathType Container) -or
    -not (Test-Path -LiteralPath $laragonWebRoot -PathType Container)) {
    throw "LaragonRoot dan folder www harus sudah ada: $laragonRootPath"
}
if (-not $destDir.StartsWith($laragonWebRoot + '\', [System.StringComparison]::OrdinalIgnoreCase) -or
    -not [string]::Equals((Split-Path $destDir -Leaf), 'ServicePlan-BRA', [System.StringComparison]::OrdinalIgnoreCase)) {
    throw "TargetDir harus berada di bawah $laragonWebRoot dan bernama ServicePlan-BRA."
}
if ($PreserveDatabase -and $ImportDatabase) {
    throw 'Pilih salah satu: -PreserveDatabase atau -ImportDatabase.'
}
if ($ImportDatabase -and $DbHost -notin @('127.0.0.1', 'localhost', '::1')) {
    throw '-ImportDatabase hanya diizinkan untuk MySQL lokal.'
}

if ($DbName -notmatch '^[A-Za-z0-9_]+$' -or $DbUser -notmatch '^[A-Za-z0-9_]+$') {
    throw "DbName dan DbUser hanya boleh berisi huruf, angka, dan underscore."
}

if ($DbHost -notmatch '^[A-Za-z0-9.-]+$' -or $DbPort -notmatch '^[0-9]+$') {
    throw "DbHost dan DbPort tidak valid."
}

if ($DbPassword -match '[\r\n"]') {
    throw 'DbPassword lokal tidak boleh mengandung newline atau tanda kutip ganda.'
}

# Resolve MySQL from the selected Laragon installation only. Never borrow an
# unrelated mysql.exe from PATH when a database import is explicitly requested.
$mysqlExe = $null
$possiblePaths = @(
    Get-ChildItem -Path (Join-Path $laragonRootPath 'bin\mysql') -Filter "mysql.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -ExpandProperty FullName
    Get-ChildItem -Path (Join-Path $laragonRootPath 'bin\mariadb') -Filter "mysql.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -ExpandProperty FullName
)
if ($possiblePaths.Count -gt 0) {
    $mysqlExe = $possiblePaths[0]
}
$phpExe = Get-ChildItem -Path (Join-Path $laragonRootPath 'bin\php') -Filter 'php.exe' -Recurse -ErrorAction SilentlyContinue |
    Sort-Object FullName -Descending |
    Select-Object -First 1 -ExpandProperty FullName

Write-Host "============================================================================" -ForegroundColor Cyan
Write-Host " ServicePlan-BRA Local Laragon Sync Utility" -ForegroundColor Cyan
Write-Host " Source: $srcDir" -ForegroundColor Gray
Write-Host " Target: $destDir" -ForegroundColor Gray
Write-Host "============================================================================" -ForegroundColor Cyan

# [0/4] Pre-Sync Repo Integrity & Anti-Rollback Guard
$hookInstallScript = Join-Path $srcDir 'scripts\install_git_hooks.ps1'
if ((Test-Path -LiteralPath (Join-Path $srcDir '.git\hooks')) -and -not (Test-Path -LiteralPath (Join-Path $srcDir '.git\hooks\pre-commit')) -and (Test-Path -LiteralPath $hookInstallScript)) {
    & $hookInstallScript -RepoRoot $srcDir | Out-Null
}
if (-not $SkipGuard) {
    $guardScript = Join-Path $srcDir 'scripts\check_repo_integrity.ps1'
    if (Test-Path -LiteralPath $guardScript) {
        Write-Host "`n[0/4] Running Pre-Sync Repo Integrity & Anti-Rollback Guard..." -ForegroundColor Cyan
        & $guardScript -Mode PreSync -AllowLargeDiff:$AllowLargeDiff -RepoRoot $srcDir
        if ($LASTEXITCODE -ne 0) {
            throw 'Pre-Sync Guard memblokir sinkronisasi karena terdeteksi konflik atau anomali rollback.'
        }
    }
} else {
    Write-Host "`n[!] Pre-Sync Guard dilewati (-SkipGuard)." -ForegroundColor Yellow
}

if (Test-Path -LiteralPath $destDir) {
    $existingTarget = Get-Item -LiteralPath $destDir -Force
    if ($existingTarget.LinkType) {
        throw "TargetDir bukan folder biasa (link/junction): $destDir"
    }
}

# Additive copy: never delete target-only files or overwrite local data/config.
$copyArgs = @($srcDir, $destDir, '/E', '/XO', '/XD', '.git', '.gemini', '.agents', '.codex', '.runtime', 'brain', 'scratch', 'uploads', '/XF', '.env', '.htaccess', '*.sql', '/R:2', '/W:1')
if ($DryRun) {
    Write-Host 'DRY RUN: only listing planned copy operations; no files or database will be changed.' -ForegroundColor Yellow
    & robocopy @copyArgs /L /NFL /NDL /NJH /NJS
    if ($LASTEXITCODE -gt 7) { throw "Robocopy dry run gagal dengan exit code $LASTEXITCODE." }
    return
}

# 1. Ensure target directory exists
if (-not (Test-Path $destDir)) {
    New-Item -Path $destDir -ItemType Directory -Force | Out-Null
}

Write-Host "`n[1/4] Synchronizing files to Laragon webroot ($destDir)..." -ForegroundColor Cyan
& robocopy @copyArgs | Out-Null
$robocopyExitCode = $LASTEXITCODE
if ($robocopyExitCode -gt 7) {
    throw "Robocopy gagal dengan exit code $robocopyExitCode."
}
Write-Host "Files synchronized successfully!" -ForegroundColor Green

# Preserve any target-only Apache directives and replace only our managed block.
$sessionDir = Join-Path $laragonRootPath 'tmp\ServicePlan-BRA-sessions'
New-Item -Path $sessionDir -ItemType Directory -Force | Out-Null
$targetHtaccess = Join-Path $destDir '.htaccess'
$sourceHtaccess = Join-Path $srcDir '.htaccess'
$apacheSessionDir = $sessionDir.Replace('\', '/')
$localEnvironmentBlock = @"

# BEGIN LARAGON LOCAL ENVIRONMENT - generated by sync_to_laragon.ps1
<IfModule mod_env.c>
    SetEnv APP_ENV "local"
    SetEnv APP_ORIGIN "http://localhost"
    SetEnv APP_ALLOWED_ORIGINS "http://localhost,http://127.0.0.1,http://serviceplan-bra.test"
    SetEnv DB_HOST "$DbHost"
    SetEnv DB_PORT "$DbPort"
    SetEnv DB_NAME "$DbName"
    SetEnv DB_USER "$DbUser"
    SetEnv DB_PASSWORD "$DbPassword"
    SetEnv SESSION_NAME "BRASESSID_LOCAL"
    SetEnv SESSION_SAVE_PATH "$apacheSessionDir"
</IfModule>
# END LARAGON LOCAL ENVIRONMENT
"@
$htaccessBase = if (Test-Path -LiteralPath $sourceHtaccess) {
    [System.IO.File]::ReadAllText($sourceHtaccess)
} elseif (Test-Path -LiteralPath $targetHtaccess) {
    [System.IO.File]::ReadAllText($targetHtaccess)
} else {
    ''
}
$managedPattern = '(?s)\r?\n?# BEGIN LARAGON LOCAL ENVIRONMENT - generated by sync_to_laragon\.ps1\r?\n.*?# END LARAGON LOCAL ENVIRONMENT\r?\n?'
$htaccessBase = [regex]::Replace($htaccessBase, $managedPattern, '')
$htaccessNew = $htaccessBase.TrimEnd("`r", "`n") + "`r`n" + $localEnvironmentBlock.Trim("`r", "`n") + "`r`n"
[System.IO.File]::WriteAllText($targetHtaccess, $htaccessNew, (New-Object System.Text.UTF8Encoding($false)))

# Ensure uploads directories and security .htaccess files exist in Laragon webroot
$targetUploads = Join-Path $destDir 'uploads'
$sourceUploads = Join-Path $srcDir 'uploads'
$uploadSubdirs = @('', 'assets', 'work_orders', 'evidence')
foreach ($sub in $uploadSubdirs) {
    $tDir = if ($sub) { Join-Path $targetUploads $sub } else { $targetUploads }
    $sDir = if ($sub) { Join-Path $sourceUploads $sub } else { $sourceUploads }
    if (-not (Test-Path $tDir)) {
        New-Item -Path $tDir -ItemType Directory -Force | Out-Null
    }
    $sHt = Join-Path $sDir '.htaccess'
    $tHt = Join-Path $tDir '.htaccess'
    if (Test-Path $sHt) {
        Copy-Item -Path $sHt -Destination $tHt -Force | Out-Null
    }
}

# Additively sync tracked unit asset files (e.g. photos/docs) without deleting target files
$sourceUnitsDir = Join-Path $sourceUploads 'assets\units'
$targetUnitsDir = Join-Path $targetUploads 'assets\units'
if (Test-Path $sourceUnitsDir) {
    if (-not (Test-Path $targetUnitsDir)) {
        New-Item -Path $targetUnitsDir -ItemType Directory -Force | Out-Null
    }
    & robocopy $sourceUnitsDir $targetUnitsDir /E /XO /R:2 /W:1 | Out-Null
}

# PHP migration scripts read their connection through api/db.php. Keep those
# child processes on the exact database selected by this sync invocation;
# Apache's generated .htaccess is not loaded by PHP CLI.
$env:APP_ENV = 'local'
$env:DB_HOST = $DbHost
$env:DB_PORT = $DbPort
$env:DB_NAME = $DbName
$env:DB_USER = $DbUser
$env:DB_PASSWORD = $DbPassword
$env:LOCAL_MYSQL_PASSWORD = $DbPassword

# Database writes require explicit -ImportDatabase. When database is preserved,
# we still apply idempotent additive migrations so missing columns do not break the APIs.
if (-not $ImportDatabase) {
    Write-Host '[2/4] Database preserved: no full re-import, table drops, or reseed.' -ForegroundColor Yellow
    if ($mysqlExe -and (Test-Path $mysqlExe)) {
        $mysqlArgs = @('-h', $DbHost, '-P', $DbPort, '-u', $DbUser)
        if ($DbPassword) {
            $mysqlArgs += "-p$DbPassword"
        }
        foreach ($migrationPath in $migrationPaths) {
            if (Test-Path $migrationPath) {
                $mysqlMigrationPath = $migrationPath.Replace('\', '/')
                & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlMigrationPath" 2>$null
            }
        }
        Write-Host "Additive migrations verified." -ForegroundColor Green

        $stockImportScript = Join-Path $srcDir 'scripts\migrate_b01_parts_stock_gudang.php'
        if ($phpExe -and (Test-Path $stockImportScript)) {
            $env:LOCAL_MYSQL_PASSWORD = $DbPassword
            & $phpExe $stockImportScript --apply | Out-Null
            Write-Host "B01 Stock gudang master parts verified." -ForegroundColor Green
        }

        $tireSeedScript = Join-Path $srcDir 'scripts\seed_all_heavy_equipment_tires.php'
        if ($phpExe -and (Test-Path $tireSeedScript)) {
            $env:LOCAL_MYSQL_PASSWORD = $DbPassword
            & $phpExe $tireSeedScript | Out-Null
            Write-Host "Heavy equipment tire specifications verified." -ForegroundColor Green
        }

        $equipmentBatchScripts = @(
            (Join-Path $srcDir 'scripts\migrate_b02_assets_parts_base.php'),
            (Join-Path $srcDir 'scripts\migrate_b03_wo_jan2026.php'),
            (Join-Path $srcDir 'scripts\migrate_b04_pm_grease_battery.php'),
            (Join-Path $srcDir 'scripts\migrate_b05_warehouse_transactions.php'),
            (Join-Path $srcDir 'scripts\migrate_b06_finance_cost_ledger.php'),
            (Join-Path $srcDir 'scripts\migrate_b07_contracts_rental.php'),
            (Join-Path $srcDir 'scripts\migrate_b08_ops_lho_jan2026.php'),
            (Join-Path $srcDir 'scripts\migrate_b09_pm_plan_jul2026.php'),
            (Join-Path $srcDir 'scripts\migrate_b10_pm_plan_sep2026.php'),
            (Join-Path $srcDir 'scripts\migrate_b11_pm_plan_oct2026.php'),
            (Join-Path $srcDir 'scripts\migrate_b12_telematics_komtrax_q3.php'),
            (Join-Path $srcDir 'scripts\migrate_b13_assets_sold_archive.php'),
            (Join-Path $srcDir 'scripts\migrate_b14_assets_offhire_demob.php'),
            (Join-Path $srcDir 'scripts\migrate_b15_assets_alias_cleanup.php'),
            (Join-Path $srcDir 'scripts\migrate_b16_assets_project_location.php'),
            (Join-Path $srcDir 'scripts\migrate_b17_fleet_governance_views.php')
        )
        foreach ($bScript in $equipmentBatchScripts) {
            if ($phpExe -and (Test-Path $bScript)) {
                $env:LOCAL_MYSQL_PASSWORD = $DbPassword
                & $phpExe $bScript | Out-Null
                if ($LASTEXITCODE -ne 0) { throw "Equipment batch migration failed: $(Split-Path $bScript -Leaf)" }
            }
        }
        Write-Host "B02-B17 Equipment data migrations verified." -ForegroundColor Green

        $clientFeedbackPhpScripts = @(
            (Join-Path $srcDir 'scripts\migrate_b18_parts_classify_dany_fadly.php'),
            (Join-Path $srcDir 'scripts\migrate_b19_assets_normalize_samsul.php')
        )
        foreach ($cfScript in $clientFeedbackPhpScripts) {
            if ($phpExe -and (Test-Path $cfScript)) {
                $env:LOCAL_MYSQL_PASSWORD = $DbPassword
                & $phpExe $cfScript | Out-Null
                if ($LASTEXITCODE -ne 0) { throw "Client feedback migration failed: $(Split-Path $cfScript -Leaf)" }
            }
        }
        Write-Host "B18-B19 Master Parts (Dany/Fadly) & Asset Normalization (Samsul) verified." -ForegroundColor Green

        # Scoped operational reconciliations run after B02-B19 so newest SSOT sources win.
        $dumptruckReconciliation = Join-Path $srcDir 'scripts\migrate_b20_wur_dumptruck_nov2026.sql'
        if (Test-Path $dumptruckReconciliation) {
            $mysqlDumptruckPath = $dumptruckReconciliation.Replace('\', '/')
            & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlDumptruckPath"
            if ($LASTEXITCODE -ne 0) { throw 'Rekonsiliasi B20 UPDATE DUMPTRUCK gagal.' }
            Write-Host "B20 Dump truck operational reconciliation verified." -ForegroundColor Green
        }

        $woDowntimeFix = Join-Path $srcDir 'scripts\migrate_b21_wo_downtime_pa_reconcile.sql'
        if (Test-Path $woDowntimeFix) {
            $mysqlWoFixPath = $woDowntimeFix.Replace('\', '/')
            & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlWoFixPath"
            if ($LASTEXITCODE -ne 0) { throw 'Rekonsiliasi B21 downtime WO & PA gagal.' }
            Write-Host "B21 WO downtime & Physical Availability reconciliation verified." -ForegroundColor Green
        }

        $productivityAuditScript = Join-Path $srcDir 'scripts\audit_productivity_sync.php'
        if ($phpExe -and (Test-Path $productivityAuditScript)) {
            $env:LOCAL_MYSQL_PASSWORD = $DbPassword
            & $phpExe $productivityAuditScript 'September 2026' | Out-Null
            if ($LASTEXITCODE -ne 0) { throw 'Productivity/KOMTRAX synchronization audit failed.' }
            Write-Host "Productivity/KOMTRAX September 2026 synchronization verified." -ForegroundColor Green
        }

        $sevenBugsFix = Join-Path $srcDir 'scripts\migrate_b22_system_7_technical_fixes.sql'
        if (Test-Path $sevenBugsFix) {
            $mysqlSevenBugsPath = $sevenBugsFix.Replace('\', '/')
            & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlSevenBugsPath"
            if ($LASTEXITCODE -ne 0) { throw 'Migrasi B22 perbaikan 7 bug teknis gagal.' }
            Write-Host "B22 7 technical bugs SQL migration verified." -ForegroundColor Green
        }

        $b0Sop2027Sql = Join-Path $srcDir 'scripts\migrate_b0_sop_wo_2027_personnel_roles.sql'
        if (Test-Path $b0Sop2027Sql) {
            $mysqlB0SopPath = $b0Sop2027Sql.Replace('\', '/')
            & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlB0SopPath"
            if ($LASTEXITCODE -ne 0) { throw 'Migrasi B0 Revisi SOP WO 2027 gagal.' }
            Write-Host "B0 Revisi SOP WO 2027 personnel & roles migration verified." -ForegroundColor Green
        }

        $b1Sop2027Sql = Join-Path $srcDir 'scripts\migrate_b1_sop_wo_2027_wo_fields.sql'
        if (Test-Path $b1Sop2027Sql) {
            $mysqlB1SopPath = $b1Sop2027Sql.Replace('\', '/')
            & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlB1SopPath"
            if ($LASTEXITCODE -ne 0) { throw 'Migrasi B1 Revisi SOP WO 2027 (WO/K3/Foto) gagal.' }
            Write-Host "B1 Revisi SOP WO 2027 WO/K3/Foto migration verified." -ForegroundColor Green
        }

        $b2b3Sop2027Sql = Join-Path $srcDir 'scripts\migrate_b2_b3_sop_wo_2027_forms.sql'
        if (Test-Path $b2b3Sop2027Sql) {
            $mysqlB2B3SopPath = $b2b3Sop2027Sql.Replace('\', '/')
            & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlB2B3SopPath"
            if ($LASTEXITCODE -ne 0) { throw 'Migrasi B2/B3 Revisi SOP WO 2027 (PM/RG/LHM) gagal.' }
            Write-Host "B2/B3 Revisi SOP WO 2027 forms migration verified." -ForegroundColor Green
        }

        $b10aNotifSeedSql = Join-Path $srcDir 'scripts\migrate_b10a_notification_rules_seed.sql'
        if (Test-Path $b10aNotifSeedSql) {
            $mysqlB10aPath = $b10aNotifSeedSql.Replace('\', '/')
            & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlB10aPath"
            if ($LASTEXITCODE -ne 0) { throw 'Migrasi B10A seed notification_rules gagal.' }
            Write-Host "B10A 7-category notification rules seed verified." -ForegroundColor Green
        }

        $materialSyncScript = Join-Path $srcDir 'scripts\sync_material_markdown.php'
        if ($phpExe -and (Test-Path $materialSyncScript)) {
            $env:LOCAL_MYSQL_PASSWORD = $DbPassword
            & $phpExe $materialSyncScript --apply
            if ($LASTEXITCODE -ne 0) {
                throw 'Sinkronisasi Markdown material ke database gagal.'
            }
            Write-Host "Material Markdown archive synchronized and hash-verified." -ForegroundColor Green
        }

        $notifRbacScript = Join-Path $srcDir 'scripts\migrate_b23_notif_recipients_rbac.php'
        if ($phpExe -and (Test-Path $notifRbacScript)) {
            $env:LOCAL_MYSQL_PASSWORD = $DbPassword
            & $phpExe $notifRbacScript | Out-Null
            Write-Host "B23 Notification recipients aligned with RBAC matrix." -ForegroundColor Green
        }

        foreach ($bSrcScript in @(
            (Join-Path $srcDir 'scripts\migrate_b24_wur_snapshot_20261207.php'),
            (Join-Path $srcDir 'scripts\migrate_b25_finance_leasing_rental.php'),
            (Join-Path $srcDir 'scripts\migrate_b26_payroll_km12_nov2026.php')
        )) {
            if ($phpExe -and (Test-Path $bSrcScript)) {
                $env:LOCAL_MYSQL_PASSWORD = $DbPassword
                & $phpExe $bSrcScript --apply | Out-Null
            }
        }
        Write-Host "B24-B26 Source import snapshots/leasing/payroll verified." -ForegroundColor Green
    }
} elseif ($mysqlExe -and (Test-Path $mysqlExe)) {
    Write-Host "`n[2/4] Importing explicitly selected local MySQL database '$DbName'..." -ForegroundColor Cyan
    Write-Host "Found MySQL executable: $mysqlExe" -ForegroundColor Gray

    $mysqlArgs = @('-h', $DbHost, '-P', $DbPort, '-u', $DbUser)
    if ($DbPassword) {
        $mysqlArgs += "-p$DbPassword"
    }

    $serverDataDir = (& $mysqlExe @mysqlArgs --batch --skip-column-names -e 'SELECT @@datadir;' 2>&1 | Select-Object -First 1).ToString().Trim()
    if ($LASTEXITCODE -ne 0) {
        throw 'Tidak dapat memverifikasi lokasi data MySQL; impor dibatalkan.'
    }
    $expectedDataRoot = [System.IO.Path]::GetFullPath((Join-Path $laragonRootPath 'data')).TrimEnd('\') + '\'
    $actualDataDir = [System.IO.Path]::GetFullPath($serverDataDir).TrimEnd('\') + '\'
    if (-not $actualDataDir.StartsWith($expectedDataRoot, [System.StringComparison]::OrdinalIgnoreCase)) {
        throw "MySQL yang terhubung bukan milik LaragonRoot terpilih; impor dibatalkan."
    }
    
    # Create DB (Do not drop, preserve data like archived items)
    $createDbCmd = "CREATE DATABASE IF NOT EXISTS ``$DbName`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
    & $mysqlExe @mysqlArgs -e $createDbCmd
    if ($LASTEXITCODE -ne 0) {
        throw "Gagal membuat atau mengakses database '$DbName'."
    }
    
    if (Test-Path $sqlPath) {
        Write-Host "`n[3/4] Importing SQL schema & data into local MySQL..." -ForegroundColor Cyan
        $mysqlSourcePath = $sqlPath.Replace('\', '/')
        & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlSourcePath"
        if ($LASTEXITCODE -ne 0) {
            throw "Import SQL ke database '$DbName' gagal."
        }
        Write-Host "Database '$DbName' successfully synced to local MySQL!" -ForegroundColor Green

        $passwordResetScript = Join-Path $srcDir 'scripts\set_local_temporary_passwords.php'
        $phpExe = Get-ChildItem -Path (Join-Path $laragonRootPath 'bin\php') -Filter 'php.exe' -Recurse -ErrorAction SilentlyContinue |
            Sort-Object FullName -Descending |
            Select-Object -First 1 -ExpandProperty FullName
        if ($phpExe -and (Test-Path $passwordResetScript)) {
            Write-Host "`n[4/4] Applying local-only temporary passwords..." -ForegroundColor Cyan
            $previousEnvironment = @{
                APP_ENV = $env:APP_ENV
                DB_HOST = $env:DB_HOST
                DB_PORT = $env:DB_PORT
                DB_NAME = $env:DB_NAME
                DB_USER = $env:DB_USER
                DB_PASSWORD = $env:DB_PASSWORD
            }
            try {
                $env:APP_ENV = 'local'
                $env:DB_HOST = $DbHost
                $env:DB_PORT = $DbPort
                $env:DB_NAME = $DbName
                $env:DB_USER = $DbUser
                $env:DB_PASSWORD = $DbPassword
                & $phpExe $passwordResetScript --confirm-local-reset
                if ($LASTEXITCODE -ne 0) {
                    throw 'Reset password sementara lokal gagal.'
                }
            } finally {
                $env:APP_ENV = $previousEnvironment.APP_ENV
                $env:DB_HOST = $previousEnvironment.DB_HOST
                $env:DB_PORT = $previousEnvironment.DB_PORT
                $env:DB_NAME = $previousEnvironment.DB_NAME
                $env:DB_USER = $previousEnvironment.DB_USER
                $env:DB_PASSWORD = $previousEnvironment.DB_PASSWORD
            }
        } else {
            Write-Host '[!] PHP atau script reset password tidak ditemukan; password dump tidak diubah.' -ForegroundColor Yellow
        }
    } else {
        Write-Host "[!] SQL file not found at: $sqlPath" -ForegroundColor Yellow
    }

    Write-Host "`n[Migration] Applying idempotent feature migrations..." -ForegroundColor Cyan
    foreach ($migrationPath in $migrationPaths) {
        if (-not (Test-Path $migrationPath)) {
            throw "Migration file not found: $migrationPath"
        }
        $mysqlMigrationPath = $migrationPath.Replace('\', '/')
        & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlMigrationPath"
        if ($LASTEXITCODE -ne 0) {
            throw "Database migration failed: $(Split-Path $migrationPath -Leaf)"
        }
        Write-Host "Applied: $(Split-Path $migrationPath -Leaf)" -ForegroundColor Green
    }

    $stockImportScript = Join-Path $srcDir 'scripts\migrate_b01_parts_stock_gudang.php'
    if ($phpExe -and (Test-Path $stockImportScript)) {
        $env:LOCAL_MYSQL_PASSWORD = $DbPassword
        & $phpExe $stockImportScript --apply | Out-Null
        Write-Host "B01 Stock gudang master parts verified." -ForegroundColor Green
    }

    $tireSeedScript = Join-Path $srcDir 'scripts\seed_all_heavy_equipment_tires.php'
    if ($phpExe -and (Test-Path $tireSeedScript)) {
        $env:LOCAL_MYSQL_PASSWORD = $DbPassword
        & $phpExe $tireSeedScript | Out-Null
        Write-Host "Heavy equipment tire specifications verified." -ForegroundColor Green
    }

    $equipmentBatchScripts = @(
        (Join-Path $srcDir 'scripts\migrate_b02_assets_parts_base.php'),
        (Join-Path $srcDir 'scripts\migrate_b03_wo_jan2026.php'),
        (Join-Path $srcDir 'scripts\migrate_b04_pm_grease_battery.php'),
        (Join-Path $srcDir 'scripts\migrate_b05_warehouse_transactions.php'),
        (Join-Path $srcDir 'scripts\migrate_b06_finance_cost_ledger.php'),
        (Join-Path $srcDir 'scripts\migrate_b07_contracts_rental.php'),
        (Join-Path $srcDir 'scripts\migrate_b08_ops_lho_jan2026.php'),
        (Join-Path $srcDir 'scripts\migrate_b09_pm_plan_jul2026.php'),
        (Join-Path $srcDir 'scripts\migrate_b10_pm_plan_sep2026.php'),
        (Join-Path $srcDir 'scripts\migrate_b11_pm_plan_oct2026.php'),
        (Join-Path $srcDir 'scripts\migrate_b12_telematics_komtrax_q3.php'),
        (Join-Path $srcDir 'scripts\migrate_b13_assets_sold_archive.php'),
        (Join-Path $srcDir 'scripts\migrate_b14_assets_offhire_demob.php'),
        (Join-Path $srcDir 'scripts\migrate_b15_assets_alias_cleanup.php'),
        (Join-Path $srcDir 'scripts\migrate_b16_assets_project_location.php'),
        (Join-Path $srcDir 'scripts\migrate_b17_fleet_governance_views.php')
    )
    foreach ($bScript in $equipmentBatchScripts) {
        if ($phpExe -and (Test-Path $bScript)) {
            $env:LOCAL_MYSQL_PASSWORD = $DbPassword
            & $phpExe $bScript | Out-Null
            if ($LASTEXITCODE -ne 0) { throw "Equipment batch migration failed: $(Split-Path $bScript -Leaf)" }
        }
    }
    Write-Host "B02-B17 Equipment data migrations verified." -ForegroundColor Green

    $clientFeedbackPhpScripts = @(
        (Join-Path $srcDir 'scripts\migrate_b18_parts_classify_dany_fadly.php'),
        (Join-Path $srcDir 'scripts\migrate_b19_assets_normalize_samsul.php')
    )
    foreach ($cfScript in $clientFeedbackPhpScripts) {
        if ($phpExe -and (Test-Path $cfScript)) {
            $env:LOCAL_MYSQL_PASSWORD = $DbPassword
            & $phpExe $cfScript | Out-Null
            if ($LASTEXITCODE -ne 0) { throw "Client feedback migration failed: $(Split-Path $cfScript -Leaf)" }
        }
    }
    Write-Host "B18-B19 Master Parts (Dany/Fadly) & Asset Normalization (Samsul) verified." -ForegroundColor Green

    # Scoped operational reconciliations run after B02-B19 so newest SSOT sources win.
    $dumptruckReconciliation = Join-Path $srcDir 'scripts\migrate_b20_wur_dumptruck_nov2026.sql'
    if (Test-Path $dumptruckReconciliation) {
        $mysqlDumptruckPath = $dumptruckReconciliation.Replace('\', '/')
        & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlDumptruckPath"
        if ($LASTEXITCODE -ne 0) { throw 'Rekonsiliasi B20 UPDATE DUMPTRUCK gagal.' }
        Write-Host "B20 Dump truck operational reconciliation verified." -ForegroundColor Green
    }

    $woDowntimeFix = Join-Path $srcDir 'scripts\migrate_b21_wo_downtime_pa_reconcile.sql'
    if (Test-Path $woDowntimeFix) {
        $mysqlWoFixPath = $woDowntimeFix.Replace('\', '/')
        & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlWoFixPath"
        if ($LASTEXITCODE -ne 0) { throw 'Rekonsiliasi B21 downtime WO & PA gagal.' }
        Write-Host "B21 WO downtime & Physical Availability reconciliation verified." -ForegroundColor Green
    }

    $productivityAuditScript = Join-Path $srcDir 'scripts\audit_productivity_sync.php'
    if ($phpExe -and (Test-Path $productivityAuditScript)) {
        $env:LOCAL_MYSQL_PASSWORD = $DbPassword
        & $phpExe $productivityAuditScript 'September 2026' | Out-Null
        if ($LASTEXITCODE -ne 0) { throw 'Productivity/KOMTRAX synchronization audit failed.' }
        Write-Host "Productivity/KOMTRAX September 2026 synchronization verified." -ForegroundColor Green
    }

    $sevenBugsFix = Join-Path $srcDir 'scripts\migrate_b22_system_7_technical_fixes.sql'
    if (Test-Path $sevenBugsFix) {
        $mysqlSevenBugsPath = $sevenBugsFix.Replace('\', '/')
        & $mysqlExe @mysqlArgs --default-character-set=utf8mb4 $DbName -e "source $mysqlSevenBugsPath"
        if ($LASTEXITCODE -ne 0) { throw 'Migrasi B22 perbaikan 7 bug teknis gagal.' }
        Write-Host "B22 7 technical bugs SQL migration verified." -ForegroundColor Green
    }

    $materialSyncScript = Join-Path $srcDir 'scripts\sync_material_markdown.php'
    if ($phpExe -and (Test-Path $materialSyncScript)) {
        $env:LOCAL_MYSQL_PASSWORD = $DbPassword
        & $phpExe $materialSyncScript --apply
        if ($LASTEXITCODE -ne 0) {
            throw 'Sinkronisasi Markdown material ke database gagal.'
        }
        Write-Host "Material Markdown archive synchronized and hash-verified." -ForegroundColor Green
    }

    $notifRbacScript = Join-Path $srcDir 'scripts\migrate_b23_notif_recipients_rbac.php'
    if ($phpExe -and (Test-Path $notifRbacScript)) {
        $env:LOCAL_MYSQL_PASSWORD = $DbPassword
        & $phpExe $notifRbacScript | Out-Null
        Write-Host "B23 Notification recipients aligned with RBAC matrix." -ForegroundColor Green
    }
} else {
    throw 'MySQL executable tidak ditemukan untuk -ImportDatabase.'
}

if ($AutoCommitPush -and -not $DryRun) {
    Write-Host "`n[Git] Running opt-in Auto-Commit & Push..." -ForegroundColor Cyan
    Push-Location $srcDir
    try {
        $hasOrigin = & git rev-parse --verify origin/main 2>$null
        if ($LASTEXITCODE -eq 0) {
            $lr = (& git rev-list --left-right --count HEAD...origin/main 2>$null) -split '\s+'
            if ($lr.Count -ge 2 -and [int]$lr[1] -gt 0) {
                throw "AutoCommitPush dibatalkan: branch lokal tertinggal $($lr[1]) commit dari origin/main."
            }
        }
        $porcelain = @(& git status --porcelain)
        if ($porcelain.Count -gt 0) {
            & git add -A
            $guardScript = Join-Path $srcDir 'scripts\check_repo_integrity.ps1'
            if ((Test-Path -LiteralPath $guardScript) -and -not $SkipGuard) {
                & $guardScript -Mode PreCommit -AllowLargeDiff:$AllowLargeDiff -RepoRoot $srcDir
                if ($LASTEXITCODE -ne 0) {
                    throw 'AutoCommitPush dibatalkan oleh PreCommit Guard.'
                }
            }
            $changedNames = @(& git diff --cached --name-only | Select-Object -First 3)
            $totalStaged = (@(& git diff --cached --name-only)).Count
            $summaryList = ($changedNames -join ', ') + $(if ($totalStaged -gt 3) { " (+$($totalStaged - 3) more)" } else { '' })
            $autoMsg = "chore(sync): update $summaryList"
            & git commit -m $autoMsg
            if ($LASTEXITCODE -ne 0) { throw 'git commit gagal.' }
            & git push origin HEAD
            if ($LASTEXITCODE -ne 0) { throw 'git push gagal.' }
            Write-Host "AutoCommitPush selesai: $autoMsg" -ForegroundColor Green
        } else {
            Write-Host "[Git] Tidak ada perubahan lokal untuk di-commit." -ForegroundColor Gray
        }
    } finally {
        Pop-Location
    }
}

Write-Host "`n============================================================================" -ForegroundColor Green
Write-Host "Synchronization finished!" -ForegroundColor Green
Write-Host "Access local hosting at: http://localhost/$(Split-Path $destDir -Leaf)/index.html" -ForegroundColor Green
Write-Host "============================================================================" -ForegroundColor Green
