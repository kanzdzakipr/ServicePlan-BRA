<?php
declare(strict_types=1);

$rootDir = realpath(__DIR__ . '/..');
$guardScript = $rootDir . '/scripts/check_repo_integrity.ps1';

$passed = 0;
$failed = 0;
$assert = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
};

// 1. Guard passes on live repository
$out = [];
$code = 0;
exec('powershell -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($guardScript) . ' -Mode PreSync -AllowLargeDiff -RepoRoot ' . escapeshellarg($rootDir), $out, $code);
$assert($code === 0, 'Guard PreSync lulus pada repository aktif');

// 2. Installed hooks check
$assert(is_file($rootDir . '/.git/hooks/pre-commit'), 'Git hook pre-commit terpasang');
$assert(is_file($rootDir . '/.git/hooks/pre-merge-commit'), 'Git hook pre-merge-commit terpasang');
$assert(is_file($rootDir . '/.git/hooks/pre-push'), 'Git hook pre-push terpasang');

// 3. Isolated temp repo simulation: conflict markers & forbidden rollback pattern
$tmpDir = sys_get_temp_dir() . '/bra_guard_sim_' . uniqid();
mkdir($tmpDir . '/scripts', 0777, true);
mkdir($tmpDir . '/core', 0777, true);
mkdir($tmpDir . '/api', 0777, true);
copy($rootDir . '/scripts/protected_contracts.json', $tmpDir . '/scripts/protected_contracts.json');
copy($rootDir . '/scripts/check_repo_integrity.ps1', $tmpDir . '/scripts/check_repo_integrity.ps1');
file_put_contents($tmpDir . '/scripts/dashboard.js', "// ok\n");
file_put_contents($tmpDir . '/scripts/dashboard.css', "body { color: #000; }\n");
file_put_contents($tmpDir . '/scripts/MIGRATION_MANIFEST.json', "{}");
file_put_contents($tmpDir . '/core/SourceImportService.php', "<?php\n");
file_put_contents($tmpDir . '/api/payroll.php', "<?php\n");
file_put_contents($tmpDir . '/api/costs.php', "<?php\n");
// Inject simulated conflict marker + deprecated pattern into dashboard.view.php
file_put_contents($tmpDir . '/dashboard.view.php', "<?php\n<<<<<<< HEAD\nhttps://ui-avatars.com/api/\n=======\n>>>>>>> old\n");

$simOut = [];
$simCode = 0;
exec('powershell -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($tmpDir . '/scripts/check_repo_integrity.ps1') . ' -Mode PreSync -RepoRoot ' . escapeshellarg($tmpDir), $simOut, $simCode);
$simText = implode("\n", $simOut);
$assert($simCode === 1, 'Simulasi: Guard memblokir workspace dengan exit code 1');
$assert(strpos($simText, 'conflict marker') !== false, 'Simulasi: Guard mendeteksi marker konflik <<<<<<<');
$assert(strpos($simText, 'deprecated/forbidden pattern') !== false, 'Simulasi: Guard mendeteksi kembalinya pola deprecated (ui-avatars.com)');
$assert(strpos($simText, 'required anchor') !== false, 'Simulasi: Guard mendeteksi hilangnya anchor wajib');

// Cleanup temp simulation directory
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmpDir, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $file) {
    $file->isDir() ? rmdir($file->getRealPath()) : unlink($file->getRealPath());
}
rmdir($tmpDir);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
