param(
    [ValidateSet("PreCommit", "PreMerge", "PrePush", "PreSync", "All")]
    [string]$Mode = "All",
    [switch]$AllowLargeDiff,
    [switch]$CheckRemote,
    [string]$RepoRoot = ""
)

$ErrorActionPreference = "Continue"

if ([string]::IsNullOrWhiteSpace($RepoRoot)) {
    $RepoRoot = (Get-Item $PSScriptRoot).Parent.FullName
}
$RepoRoot = [System.IO.Path]::GetFullPath($RepoRoot).TrimEnd('\')
$skipChurn = $AllowLargeDiff -or ($env:SKIP_CHURN_GUARD -eq "1")

$failures = New-Object System.Collections.Generic.List[string]
$warnings = New-Object System.Collections.Generic.List[string]

function Add-Failure([string]$msg) {
    $failures.Add($msg)
}

function Add-Warning([string]$msg) {
    $warnings.Add($msg)
}

function Resolve-PhpExe {
    $candidates = @(
        "C:\laragon\bin\php",
        "C:\laragon2\bin\php"
    )
    foreach ($dir in $candidates) {
        if (Test-Path -LiteralPath $dir) {
            $found = Get-ChildItem -Path $dir -Filter "php.exe" -Recurse -ErrorAction SilentlyContinue | Sort-Object FullName -Descending | Select-Object -First 1 -ExpandProperty FullName
            if ($found) { return $found }
        }
    }
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    return $null
}

Push-Location $RepoRoot
try {
    $contractsPath = Join-Path $RepoRoot "scripts\protected_contracts.json"
    if (-not (Test-Path -LiteralPath $contractsPath)) {
        throw "Protected contracts manifest missing: $contractsPath"
    }
    $contracts = Get-Content -LiteralPath $contractsPath -Raw | ConvertFrom-Json

    # 1. Half-finished merge/rebase/cherry-pick & unmerged paths
    $gitDir = Join-Path $RepoRoot ".git"
    if (Test-Path -LiteralPath $gitDir) {
        foreach ($stateFile in @("MERGE_HEAD", "REBASE_HEAD", "CHERRY_PICK_HEAD")) {
            if ((Test-Path -LiteralPath (Join-Path $gitDir $stateFile)) -and $Mode -eq "PreSync") {
                Add-Failure "Git operation in progress ($stateFile detected). Resolve or abort before syncing."
            }
        }
        $unmerged = & git diff --name-only --diff-filter=U 2>$null
        if ($unmerged) {
            Add-Failure ("Unmerged conflict paths present: " + (($unmerged -split "`n") -join ", "))
        }
    }

    # 2. Required core files check
    foreach ($req in $contracts.required_files) {
        $reqPath = Join-Path $RepoRoot ($req.Replace('/', '\'))
        if (-not (Test-Path -LiteralPath $reqPath)) {
            Add-Failure "Required critical file missing: $req"
        }
    }

    # 3. Determine changed files for syntax & churn checks
    $changedFiles = @()
    $numstatLines = @()
    $deletedFiles = @()
    if (Test-Path -LiteralPath $gitDir) {
        if ($Mode -eq "PreCommit") {
            $changedFiles = @(& git diff --cached --name-only --diff-filter=ACMR 2>$null)
            $deletedFiles = @(& git diff --cached --name-only --diff-filter=D 2>$null)
            $numstatLines = @(& git diff --cached --numstat 2>$null)
        } elseif ($Mode -eq "PrePush") {
            $hasOrigin = & git rev-parse --verify origin/main 2>$null
            if ($LASTEXITCODE -eq 0) {
                $changedFiles = @(& git diff --name-only origin/main...HEAD --diff-filter=ACMR 2>$null)
                $deletedFiles = @(& git diff --name-only origin/main...HEAD --diff-filter=D 2>$null)
                $numstatLines = @(& git diff --numstat origin/main...HEAD 2>$null)
            }
        } else {
            $changedFiles = @(& git status --porcelain 2>$null | ForEach-Object {
                if ($_.Length -gt 3) { $_.Substring(3).Trim().Trim('"') }
            })
            $numstatLines = @(& git diff --numstat 2>$null) + @(& git diff --cached --numstat 2>$null)
            $deletedFiles = @(& git diff --name-only --diff-filter=D 2>$null) + @(& git diff --cached --name-only --diff-filter=D 2>$null)
        }
    }

    $changedFiles = @($changedFiles | Where-Object { -not [string]::IsNullOrWhiteSpace($_) } | Select-Object -Unique)
    $deletedFiles = @($deletedFiles | Where-Object { -not [string]::IsNullOrWhiteSpace($_) } | Select-Object -Unique)

    # 4. Conflict markers scan across changed files (and key active files on PreSync/All)
    $scanTargets = New-Object System.Collections.Generic.HashSet[string] ([System.StringComparer]::OrdinalIgnoreCase)
    foreach ($f in $changedFiles) { [void]$scanTargets.Add($f) }
    if ($Mode -in @("PreSync", "All")) {
        foreach ($rf in $contracts.required_files) { [void]$scanTargets.Add($rf) }
    }
    foreach ($rel in $scanTargets) {
        if ($rel -match '\.(png|jpg|jpeg|gif|pdf|xlsx|zip|woff2?|ttf|eot|ico)$') { continue }
        $full = Join-Path $RepoRoot ($rel.Replace('/', '\'))
        if (Test-Path -LiteralPath $full -PathType Leaf) {
            $hit = Select-String -LiteralPath $full -Pattern '^(<{7}|={7}|>{7})(\s|$)' -ErrorAction SilentlyContinue | Select-Object -First 1
            if ($hit) {
                Add-Failure "Git conflict marker detected in $rel (line $($hit.LineNumber))."
            }
        }
    }

    # 5. Generic Syntax Integrity Checks (PHP, JSON, CSS, SQL)
    $phpExe = Resolve-PhpExe
    foreach ($rel in $changedFiles) {
        $full = Join-Path $RepoRoot ($rel.Replace('/', '\'))
        if (-not (Test-Path -LiteralPath $full -PathType Leaf)) { continue }

        if ($rel -match '\.php$' -and $phpExe) {
            $lintOut = & $phpExe -l $full 2>&1
            if ($LASTEXITCODE -ne 0) {
                Add-Failure "PHP syntax error in ${rel}: $lintOut"
            }
        } elseif ($rel -match '\.json$') {
            try {
                Get-Content -LiteralPath $full -Raw | ConvertFrom-Json | Out-Null
            } catch {
                Add-Failure "Invalid JSON in ${rel}: $($_.Exception.Message)"
            }
        } elseif ($rel -match '\.css$') {
            $cssText = Get-Content -LiteralPath $full -Raw
            $opens = ([regex]::Matches($cssText, '\{')).Count
            $closes = ([regex]::Matches($cssText, '\}')).Count
            if ($opens -ne $closes) {
                Add-Failure "Unbalanced CSS braces in ${rel} (open=$opens, close=$closes)."
            }
        } elseif ($rel -match '^scripts/(schema_|migrate_).*\.sql$') {
            $sqlText = Get-Content -LiteralPath $full -Raw
            if ($sqlText -match '(?i)\b(DROP\s+TABLE|TRUNCATE\s+TABLE)\b') {
                Add-Failure "Destructive DDL (DROP/TRUNCATE TABLE) detected in active migration ${rel}."
            }
        }
    }

    # 6. Generic Mass-Churn / Bulk-Overwrite & Critical Deletion Guard
    if (-not $skipChurn) {
        $maxDelta = [int]$contracts.churn_thresholds.max_single_file_delta_lines
        $maxPct = [double]$contracts.churn_thresholds.max_single_file_pct_change
        $minLines = [int]$contracts.churn_thresholds.min_file_lines_for_pct_check

        foreach ($line in $numstatLines) {
            if ([string]::IsNullOrWhiteSpace($line)) { continue }
            $parts = $line -split "`t"
            if ($parts.Count -lt 3) { continue }
            $ins = 0; $del = 0
            if (-not [int]::TryParse($parts[0], [ref]$ins)) { continue }
            if (-not [int]::TryParse($parts[1], [ref]$del)) { continue }
            $fileRel = $parts[2].Trim()
            if ($fileRel -match '^(material/|raw-material/|scripts/u646470441_ServicePlanBRA\.sql)') { continue }

            $delta = $ins + $del
            $full = Join-Path $RepoRoot ($fileRel.Replace('/', '\'))
            $lineCount = if (Test-Path -LiteralPath $full -PathType Leaf) {
                (Get-Content -LiteralPath $full -ReadCount 0 | Measure-Object).Count
            } else { 0 }

            if ($delta -gt $maxDelta -and $lineCount -ge $minLines) {
                $ratio = $delta / [math]::Max(1, $lineCount)
                if ($ratio -gt $maxPct) {
                    Add-Failure "Mass-churn anomaly in ${fileRel} (+$ins/-$del, delta=$delta vs $lineCount lines). Possible accidental overwrite/rollback. Use -AllowLargeDiff or SKIP_CHURN_GUARD=1 if intentional."
                }
            }
        }

        foreach ($delFile in $deletedFiles) {
            foreach ($critPrefix in $contracts.critical_directories) {
                if ($delFile.StartsWith($critPrefix, [System.StringComparison]::OrdinalIgnoreCase)) {
                    Add-Failure "Deletion of critical file '$delFile' blocked by anti-rollback guard. Use -AllowLargeDiff or SKIP_CHURN_GUARD=1 if intentional."
                    break
                }
            }
        }
    }

    # 7. Protected File Contracts (Anchors & Retired Patterns)
    foreach ($prop in $contracts.file_contracts.PSObject.Properties) {
        $rel = $prop.Name
        $rule = $prop.Value
        $full = Join-Path $RepoRoot ($rel.Replace('/', '\'))
        if (-not (Test-Path -LiteralPath $full -PathType Leaf)) { continue }
        $content = Get-Content -LiteralPath $full -Raw
        $lineCount = ($content -split "`n").Count

        if ($rule.max_lines -and $lineCount -gt [int]$rule.max_lines) {
            Add-Failure "Contract violation in ${rel}: line count ($lineCount) exceeds max_lines ($($rule.max_lines)). Possible monolithic rollback."
        }
        foreach ($reqSub in ($rule.required_substrings | Where-Object { $_ })) {
            if (-not $content.Contains($reqSub)) {
                Add-Failure "Contract violation in ${rel}: required anchor '$reqSub' is missing."
            }
        }
        foreach ($forbSub in ($rule.forbidden_substrings | Where-Object { $_ })) {
            if ($content.Contains($forbSub)) {
                Add-Failure "Contract violation in ${rel}: deprecated/forbidden pattern '$forbSub' reappeared."
            }
        }
    }

    # 8. Optional Remote Divergence Check (non-blocking if offline unless PrePush)
    if ($CheckRemote -or $Mode -eq "PrePush") {
        $hasOrigin = & git rev-parse --verify origin/main 2>$null
        if ($LASTEXITCODE -eq 0) {
            $lr = (& git rev-list --left-right --count HEAD...origin/main 2>$null) -split '\s+'
            if ($lr.Count -ge 2) {
                $behind = [int]$lr[1]
                if ($behind -gt 0) {
                    $msg = "Local branch is $behind commit(s) behind origin/main. Pull/merge safely before pushing."
                    if ($Mode -eq "PrePush") { Add-Failure $msg } else { Add-Warning $msg }
                }
            }
        }
    }

    foreach ($w in $warnings) {
        Write-Host "[WARN] $w" -ForegroundColor Yellow
    }

    if ($failures.Count -gt 0) {
        Write-Host "`n[GUARD BLOCKED] Repo integrity guard ($Mode) found $($failures.Count) issue(s):" -ForegroundColor Red
        foreach ($f in $failures) {
            Write-Host "  - $f" -ForegroundColor Red
        }
        exit 1
    }

    Write-Host "[GUARD PASS] Repo integrity check ($Mode) passed with 0 issues." -ForegroundColor Green
    exit 0
} finally {
    Pop-Location
}
