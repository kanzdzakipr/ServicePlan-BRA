<?php
declare(strict_types=1);

if (!defined('API_SKIP_ROUTING')) {
    require_once 'db.php';
}
require_once dirname(__DIR__) . '/core/SourceImportService.php';

final class PayrollService
{
    public static function canReadPayroll(): bool
    {
        return api_current_user_can('payroll.read') || in_array(api_current_role_name(), ['Administrator', 'HRD Manager', 'Equipment Manager'], true);
    }

    public static function canApprovePayroll(): bool
    {
        return api_current_user_can('payroll.approve') || in_array(api_current_role_name(), ['Administrator', 'HRD Manager'], true);
    }

    public static function getSummary(PDO $db, string $periodCode = '2026-11'): array
    {
        $pStmt = $db->prepare("SELECT * FROM payroll_periods WHERE period_code = :pc LIMIT 1");
        $pStmt->execute([':pc' => $periodCode]);
        $period = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$period) {
            return ['period' => null, 'lines' => [], 'by_category' => []];
        }

        $lStmt = $db->prepare(
            "SELECT rl.line_id, rl.employee_id, pe.badge_no, pe.full_name, pe.department_group, pe.employment_status,
                    pe.job_title, pe.grade_label, pe.bank_name, pe.bank_account_masked,
                    rl.category_group, rl.attendance_month_id, rl.kj_days, rl.kl_days, rl.total_days,
                    rl.job_order_count, rl.base_salary, rl.gross_earnings, rl.kasbon_deduction, rl.net_salary,
                    rl.has_source_issue, rl.issue_notes
             FROM payroll_result_lines rl
             JOIN payroll_employees pe ON pe.employee_id = rl.employee_id
             WHERE rl.payroll_period_id = :pid
             ORDER BY rl.source_row_no ASC"
        );
        $lStmt->execute([':pid' => $period['payroll_period_id']]);
        $lines = $lStmt->fetchAll(PDO::FETCH_ASSOC);

        $byCat = [];
        foreach ($lines as $ln) {
            $c = $ln['category_group'];
            if (!isset($byCat[$c])) {
                $byCat[$c] = ['category' => $c, 'headcount' => 0, 'net_idr' => 0.0, 'kasbon_idr' => 0.0];
            }
            $byCat[$c]['headcount']++;
            $byCat[$c]['net_idr'] += (float) $ln['net_salary'];
            $byCat[$c]['kasbon_idr'] += (float) $ln['kasbon_deduction'];
        }

        return [
            'period' => $period,
            'by_category' => array_values($byCat),
            'lines' => $lines,
        ];
    }

    public static function getEmployeeSlip(PDO $db, int $periodId, int $employeeId, int $currentUserId, bool $isPrivileged): array
    {
        $stmt = $db->prepare(
            "SELECT rl.*, pp.period_code, pp.period_label, pp.status AS period_status,
                    pe.badge_no, pe.full_name, pe.department_group, pe.employment_status,
                    pe.job_title, pe.grade_label, pe.bank_name, pe.bank_account_masked, pe.user_id AS linked_user_id
             FROM payroll_result_lines rl
             JOIN payroll_periods pp ON pp.payroll_period_id = rl.payroll_period_id
             JOIN payroll_employees pe ON pe.employee_id = rl.employee_id
             WHERE rl.payroll_period_id = :pid AND rl.employee_id = :eid
             LIMIT 1"
        );
        $stmt->execute([':pid' => $periodId, ':eid' => $employeeId]);
        $slip = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$slip) {
            return ['forbidden' => false, 'slip' => null];
        }

        // IDOR protection: non-privileged users can only inspect their own linked slip
        if (!$isPrivileged && (int) ($slip['linked_user_id'] ?? 0) !== $currentUserId) {
            return ['forbidden' => true, 'slip' => null];
        }

        $db->prepare("INSERT INTO payroll_audit_trail (payroll_period_id, action, actor_user_id, notes) VALUES (:pid, 'SLIP_VIEW', :uid, :n)")
            ->execute([':pid' => $periodId, ':uid' => $currentUserId, ':n' => "Slip employee_id={$employeeId}"]);

        return ['forbidden' => false, 'slip' => $slip];
    }

    public static function transitionStatus(PDO $db, int $periodId, string $targetStatus, int $actorUserId, string $notes = ''): array
    {
        $allowed = ['REVIEWED', 'APPROVED', 'LOCKED', 'DRAFT'];
        if (!in_array($targetStatus, $allowed, true)) {
            throw new InvalidArgumentException("Status payroll tidak valid: {$targetStatus}");
        }

        $stmt = $db->prepare("SELECT payroll_period_id, status FROM payroll_periods WHERE payroll_period_id = :pid LIMIT 1");
        $stmt->execute([':pid' => $periodId]);
        $cur = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cur) {
            throw new RuntimeException("Payroll period #{$periodId} tidak ditemukan.");
        }

        $curStatus = $cur['status'];
        if ($curStatus === 'LOCKED' && $targetStatus !== 'DRAFT') {
            throw new RuntimeException('Payroll periode sudah LOCKED; lakukan REOPEN terlebih dahulu.');
        }

        $actionMap = ['REVIEWED' => 'REVIEW', 'APPROVED' => 'APPROVE', 'LOCKED' => 'LOCK', 'DRAFT' => 'REOPEN'];
        if ($targetStatus === 'REVIEWED') {
            $db->prepare("UPDATE payroll_periods SET status='REVIEWED', reviewed_by=:u, reviewed_at=NOW() WHERE payroll_period_id=:p")->execute([':u' => $actorUserId, ':p' => $periodId]);
        } elseif ($targetStatus === 'APPROVED') {
            $db->prepare("UPDATE payroll_periods SET status='APPROVED', approved_by=:u, approved_at=NOW() WHERE payroll_period_id=:p")->execute([':u' => $actorUserId, ':p' => $periodId]);
        } elseif ($targetStatus === 'LOCKED') {
            $db->prepare("UPDATE payroll_periods SET status='LOCKED', locked_by=:u, locked_at=NOW() WHERE payroll_period_id=:p")->execute([':u' => $actorUserId, ':p' => $periodId]);
        } else {
            $db->prepare("UPDATE payroll_periods SET status='DRAFT' WHERE payroll_period_id=:p")->execute([':p' => $periodId]);
        }

        $db->prepare("INSERT INTO payroll_audit_trail (payroll_period_id, action, actor_user_id, notes) VALUES (:pid, :act, :uid, :n)")
            ->execute([':pid' => $periodId, ':act' => $actionMap[$targetStatus], ':uid' => $actorUserId, ':n' => $notes]);

        return ['payroll_period_id' => $periodId, 'previous_status' => $curStatus, 'status' => $targetStatus];
    }
}

if (!defined('API_SKIP_ROUTING')) {
    $db = Database::getInstance();
    api_require_authenticated();
    $currentUser = api_current_user();
    $userId = (int) ($currentUser['user_id'] ?? 0);
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        $action = trim((string) ($_GET['action'] ?? 'summary'));
        if ($action === 'slip') {
            $periodId = (int) ($_GET['payroll_period_id'] ?? 1);
            $empId = (int) ($_GET['employee_id'] ?? 0);
            $res = PayrollService::getEmployeeSlip($db, $periodId, $empId, $userId, PayrollService::canReadPayroll());
            if ($res['forbidden']) {
                api_json_response(403, ['status' => 'error', 'code' => 'PAYROLL_IDOR_FORBIDDEN', 'message' => 'Akses slip gaji karyawan lain ditolak.']);
            }
            if (!$res['slip']) {
                api_json_response(404, ['status' => 'error', 'code' => 'SLIP_NOT_FOUND', 'message' => 'Slip gaji tidak ditemukan.']);
            }
            api_json_response(200, ['status' => 'success', 'data' => $res['slip']]);
        }

        if (!PayrollService::canReadPayroll()) {
            api_json_response(403, ['status' => 'error', 'code' => 'PAYROLL_FORBIDDEN', 'message' => 'Hak akses payroll.read dibutuhkan.']);
        }
        $periodCode = trim((string) ($_GET['period'] ?? '2026-11'));
        api_json_response(200, ['status' => 'success', 'data' => PayrollService::getSummary($db, $periodCode)]);
    }

    if ($method === 'POST') {
        if (!PayrollService::canApprovePayroll()) {
            api_json_response(403, ['status' => 'error', 'code' => 'PAYROLL_APPROVE_FORBIDDEN', 'message' => 'Hak akses payroll.approve dibutuhkan.']);
        }
        $body = json_decode((string) file_get_contents('php://input'), true) ?: [];
        $periodId = (int) ($body['payroll_period_id'] ?? 0);
        $targetStatus = strtoupper(trim((string) ($body['status'] ?? '')));
        $notes = trim((string) ($body['notes'] ?? ''));
        $res = PayrollService::transitionStatus($db, $periodId, $targetStatus, $userId, $notes);
        api_json_response(200, ['status' => 'success', 'data' => $res]);
    }
}
