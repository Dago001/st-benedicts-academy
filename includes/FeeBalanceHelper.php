<?php
/**
 * FeeBalanceHelper
 * Computes class-specific itemized fees, partial payments, and outstanding debt
 * for any student, and enforces fee-clearance gating before students/parents view results.
 */
require_once __DIR__ . '/../config/database.php';

class FeeBalanceHelper
{
    /**
     * Returns full itemized fee status for a student based on their assigned class.
     */
    public static function getStudentFeeStatus(int $studentId, ?string $academicYear = null, ?string $term = null): array
    {
        $db = Database::getInstance();
        $year = $academicYear ?: (function_exists('currentAcademicYear') ? currentAcademicYear() : (date('Y') . '-' . (date('Y') + 1)));

        $student = $db->getRow(
            "SELECT s.id, s.class_id, s.admission_number, u.first_name, u.last_name, c.class_name, c.section
             FROM students s
             JOIN users u ON s.user_id = u.id
             LEFT JOIN classes c ON s.class_id = c.id
             WHERE s.id = ?",
            [$studentId]
        );

        if (!$student || empty($student['class_id'])) {
            return [
                'student_id'       => $studentId,
                'class_id'         => 0,
                'class_name'       => 'Unassigned',
                'academic_year'    => $year,
                'items'            => [],
                'unpaid_items'     => [],
                'total_fees'       => 0.0,
                'total_paid'       => 0.0,
                'outstanding_debt' => 0.0,
                'payment_percent'  => 100.0,
                'is_cleared'       => true,
            ];
        }

        $classId = (int)$student['class_id'];
        $className = trim(($student['class_name'] ?? '') . ' ' . ($student['section'] ?? ''));

        $where = "fs.class_id = ? AND fs.academic_year = ?";
        $params = [$studentId, $classId, $year];
        if ($term !== null && $term !== '') {
            $where .= " AND fs.term = ?";
            $params[] = $term;
        }

        $rows = $db->getRows(
            "SELECT fs.*,
                    COALESCE((
                        SELECT SUM(p.amount)
                        FROM payments p
                        WHERE p.fee_structure_id = fs.id
                          AND p.student_id = ?
                          AND p.status = 'completed'
                    ), 0) AS direct_paid
             FROM fee_structure fs
             WHERE {$where}
             ORDER BY fs.term, fs.is_mandatory DESC, fs.fee_type",
            $params
        );

        // Also include any unallocated completed payments (fee_structure_id IS NULL) for this student & year
        $unallocWhere = "student_id = ? AND academic_year = ? AND status = 'completed' AND fee_structure_id IS NULL";
        $unallocParams = [$studentId, $year];
        if ($term !== null && $term !== '') {
            $unallocWhere .= " AND term = ?";
            $unallocParams[] = $term;
        }
        $unallocatedPaid = (float)($db->getRow(
            "SELECT COALESCE(SUM(amount), 0) AS total FROM payments WHERE {$unallocWhere}",
            $unallocParams
        )['total'] ?? 0.0);

        $items = [];
        $unpaidItems = [];
        $totalFees = 0.0;
        $totalPaid = 0.0;
        $remainingUnalloc = $unallocatedPaid;

        foreach ($rows as $r) {
            $feeAmount = (float)$r['amount'];
            $paid = (float)$r['direct_paid'];

            // Credit unallocated general payments toward remaining balance of each fee item
            $gap = max(0.0, $feeAmount - $paid);
            if ($gap > 0 && $remainingUnalloc > 0) {
                $credit = min($gap, $remainingUnalloc);
                $paid += $credit;
                $remainingUnalloc -= $credit;
            }

            $balance = max(0.0, $feeAmount - $paid);
            if ($balance <= 0.01) {
                $balance = 0.0;
                $status = 'paid';
            } elseif ($paid > 0.01) {
                $status = 'partial';
            } else {
                $status = 'unpaid';
            }

            $item = [
                'id'           => (int)$r['id'],
                'fee_type'     => $r['fee_type'],
                'term'         => $r['term'] ?? 'Term 1',
                'academic_year'=> $r['academic_year'],
                'is_mandatory' => (int)($r['is_mandatory'] ?? 1),
                'amount'       => $feeAmount,
                'paid_amount'  => $paid,
                'balance'      => $balance,
                'status'       => $status,
                'due_date'     => $r['due_date'] ?? null,
                'description'  => $r['description'] ?? '',
            ];

            $items[] = $item;
            if ($balance > 0.0) {
                $unpaidItems[] = $item;
            }

            $totalFees += $feeAmount;
            $totalPaid += min($feeAmount, $paid);
        }

        // If any unallocated payments exceeded fee_structure rows, still reflect them in totalPaid
        if ($remainingUnalloc > 0) {
            $totalPaid += $remainingUnalloc;
        }

        $outstandingDebt = max(0.0, $totalFees - $totalPaid);
        $pct = $totalFees > 0 ? min(100.0, round(($totalPaid / $totalFees) * 100, 1)) : 100.0;

        return [
            'student_id'       => $studentId,
            'student_name'     => trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? '')),
            'admission_number' => $student['admission_number'] ?? '',
            'class_id'         => $classId,
            'class_name'       => $className,
            'academic_year'    => $year,
            'items'            => $items,
            'unpaid_items'     => $unpaidItems,
            'total_fees'       => $totalFees,
            'total_paid'       => $totalPaid,
            'outstanding_debt' => $outstandingDebt,
            'payment_percent'  => $pct,
            'is_cleared'       => ($outstandingDebt <= 0.01),
        ];
    }

    /**
     * Checks whether the current user is allowed to view a student's results.
     * Staff (super_admin, admin, head_teacher, teacher) always have access.
     * Students and parents must have zero outstanding debt for the student's class fees.
     */
    public static function canViewResults(int $studentId, ?string $academicYear = null): array
    {
        $role = $_SESSION['user_role'] ?? '';
        if (in_array($role, ['super_admin', 'admin', 'head_teacher', 'supervisor', 'teacher'], true)) {
            return ['allowed' => true, 'status' => null];
        }

        $status = self::getStudentFeeStatus($studentId, $academicYear);
        return [
            'allowed' => $status['is_cleared'],
            'status'  => $status,
        ];
    }

    /**
     * Renders a clear, mobile-responsive Results Locked card listing exact unpaid class fees.
     */
    public static function renderResultsLockedCard(array $feeStatus, string $feesUrl): void
    {
        $debt = number_format((float)($feeStatus['outstanding_debt'] ?? 0), 2);
        $paid = number_format((float)($feeStatus['total_paid'] ?? 0), 2);
        $total = number_format((float)($feeStatus['total_fees'] ?? 0), 2);
        $className = htmlspecialchars((string)($feeStatus['class_name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $year = htmlspecialchars((string)($feeStatus['academic_year'] ?? ''), ENT_QUOTES, 'UTF-8');
        $unpaid = $feeStatus['unpaid_items'] ?? [];
        ?>
        <div class="card" style="border:1px solid #e2e8f0; border-radius:14px; overflow:hidden; box-shadow:0 6px 24px rgba(0,20,64,0.08); margin-bottom:24px;">
            <div style="background:linear-gradient(135deg, #660033 0%, #4d0026 100%); color:#ffffff; padding:22px 24px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px;">
                <div style="display:flex; align-items:center; gap:14px;">
                    <div style="width:48px; height:48px; border-radius:12px; background:rgba(255,255,255,0.14); color:#FFD700; display:flex; align-items:center; justify-content:center; font-size:1.35rem; flex-shrink:0;">
                        <i class="fas fa-lock"></i>
                    </div>
                    <div>
                        <h3 style="margin:0 0 4px; color:#ffffff; font-size:1.15rem;">Report Sheet Ready &mdash; Locked Due to Outstanding School Fees</h3>
                        <p style="margin:0; font-size:0.88rem; color:rgba(255,255,255,0.88);">
                            Your end-of-term report sheet for <strong><?php echo $className; ?></strong> (<?php echo $year; ?>) is ready, but cannot be viewed or printed until all outstanding fees are cleared.
                        </p>
                    </div>
                </div>
                <div style="background:rgba(0,20,64,0.35); border:1px solid rgba(255,215,0,0.35); padding:10px 16px; border-radius:10px; text-align:right;">
                    <div style="font-size:0.72rem; text-transform:uppercase; color:#FFD700; font-weight:700;">Outstanding Debt</div>
                    <div style="font-size:1.3rem; font-weight:800; color:#ffffff;">&#8358;<?php echo $debt; ?></div>
                </div>
            </div>

            <div class="card-body" style="padding:22px 24px;">
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px; margin-bottom:18px;">
                    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px;">
                        <div style="font-size:0.76rem; color:#64748b; text-transform:uppercase; font-weight:700;">Total Class Fees</div>
                        <div style="font-size:1.1rem; font-weight:800; color:#001440;">&#8358;<?php echo $total; ?></div>
                    </div>
                    <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:12px 14px;">
                        <div style="font-size:0.76rem; color:#15803d; text-transform:uppercase; font-weight:700;">Amount Paid</div>
                        <div style="font-size:1.1rem; font-weight:800; color:#15803d;">&#8358;<?php echo $paid; ?></div>
                    </div>
                    <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:10px; padding:12px 14px;">
                        <div style="font-size:0.76rem; color:#660033; text-transform:uppercase; font-weight:700;">Outstanding Debt</div>
                        <div style="font-size:1.1rem; font-weight:800; color:#660033;">&#8358;<?php echo $debt; ?></div>
                    </div>
                </div>

                <?php if (!empty($unpaid)): ?>
                <h4 style="color:#001440; margin:0 0 10px; font-size:0.95rem;"><i class="fas fa-exclamation-triangle" style="color:#660033;"></i> Unpaid / Partially Paid Fee Items (<?php echo count($unpaid); ?>)</h4>
                <div class="table-responsive" style="margin-bottom:18px;">
                    <table class="data-table" style="width:100%; border-collapse:collapse;">
                        <thead>
                            <tr>
                                <th>Fee Item</th>
                                <th>Term</th>
                                <th>Total Fee</th>
                                <th>Paid</th>
                                <th>Outstanding Debt</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($unpaid as $item): ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($item['fee_type'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                <td><?php echo htmlspecialchars($item['term'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>&#8358;<?php echo number_format($item['amount'], 2); ?></td>
                                <td style="color:#15803d;">&#8358;<?php echo number_format($item['paid_amount'], 2); ?></td>
                                <td><strong style="color:#660033;">&#8358;<?php echo number_format($item['balance'], 2); ?></strong></td>
                                <td>
                                    <span class="badge badge-<?php echo $item['status'] === 'partial' ? 'warning' : 'danger'; ?>">
                                        <?php echo $item['status'] === 'partial' ? 'Partial' : 'Unpaid'; ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
                    <p style="margin:0; font-size:0.86rem; color:#475569;">
                        Once the remaining fees are paid and verified, your term results and printable report card will unlock automatically.
                    </p>
                    <a href="<?php echo htmlspecialchars($feesUrl, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary" style="white-space:nowrap;">
                        <i class="fas fa-credit-card"></i> View &amp; Pay Outstanding Fees
                    </a>
                </div>
            </div>
        </div>
        <?php
    }
}
