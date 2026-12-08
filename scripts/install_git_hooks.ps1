param(
    [string]$RepoRoot = ""
)

$ErrorActionPreference = "Stop"
if ([string]::IsNullOrWhiteSpace($RepoRoot)) {
    $RepoRoot = (Get-Item $PSScriptRoot).Parent.FullName
}

$hooksSrc = Join-Path $RepoRoot "scripts\hooks"
$hooksDst = Join-Path $RepoRoot ".git\hooks"

if (-not (Test-Path -LiteralPath $hooksDst -PathType Container)) {
    Write-Host "[!] .git/hooks not found; skipping hook installation." -ForegroundColor Yellow
    exit 0
}

foreach ($hookName in @("pre-commit", "pre-merge-commit", "pre-push")) {
    $src = Join-Path $hooksSrc $hookName
    $dst = Join-Path $hooksDst $hookName
    if (Test-Path -LiteralPath $src -PathType Leaf) {
        # Ensure LF line endings so Git for Windows /bin/sh executes cleanly
        $content = (Get-Content -LiteralPath $src -Raw) -replace "`r`n", "`n"
        [System.IO.File]::WriteAllText($dst, $content, (New-Object System.Text.UTF8Encoding($false)))
    }
}

Write-Host "Git integrity hooks installed (pre-commit, pre-merge-commit, pre-push)." -ForegroundColor Green
