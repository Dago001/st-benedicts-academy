<?php
// parent/dashboard.php — Parent Family & Ward Overview Dashboard
require_once '../config/config.php';
require_once '../config/security.php';
require_once '../includes/FeeBalanceHelper.php';

Security::requireRole('parent');

$pageTitle = 'Parent Dashboard';
$extraCSS  = ['dashboard.css'];

include '../includes/header.php';

$db = db();
$userId = $_SESSION['user_id'];

$parent = $db->getRow(
    "SELECT p.*, u.first_name, u.last_name, u.email, u.phone
     FROM parents p
     JOIN users u ON p.user_id = u.id
     WHERE p.user_id = ?",
    [$userId]
);

if (!$parent) {
    echo '<div class="container" style="padding:24px"><div class="alert alert-error">Your parent profile is incomplete. Please contact the school office.</div></div>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// Strict parent ownership: only children linked to this authenticated parent
$children = $db->getRows(
    "SELECT s.*, u.first_name, u.last_name, u.email, u.profile_image,
            c.class_name, c.section
     FROM students s
     JOIN users u ON s.user_id = u.id
     LEFT JOIN classes c ON s.class_id = c.id
     WHERE s.parent_id = ? AND u.is_active = 1 AND u.deleted_at IS NULL
     ORDER BY u.first_name, u.last_name",
    [$parent['id']]
) ?: [];

$selectedChildId = $children[0]['id'] ?? null;
if (isset($_GET['child']) && in_array((int)$_GET['child'], array_map('intval', array_column($children, 'id')), true)) {
    $selectedChildId = (int)$_GET['child'];
}

$selectedChild = null;
foreach ($children as $c) {
    if ((int)$c['id'] === (int)$selectedChildId) {
        $selectedChild = $c;
        break;
    }
}

$childPerformance     = [];
$recentResults        = [];
$attendanceSummary    = ['total_days' => 0, 'present' => 0, 'absent' => 0, 'late' => 0];
$feeStatus            = ['paid' => 0.0, 'outstanding' => 0.0, 'total' => 0.0];
$canViewChildResults  = true;
$latestApprovedReport = null;
$recentPayments       = [];
$todayTimetable       = [];

if ($selectedChildId && $selectedChild) {
    // Canonical fee clearance status
    $childFeeDetails = FeeBalanceHelper::getStudentFeeStatus((int)$selectedChildId, currentAcademicYear());
    $canViewChildResults = !empty($childFeeDetails['is_cleared']);
    $feeStatus = [
        'paid'        => (float)($childFeeDetails['total_paid'] ?? 0),
        'outstanding' => (float)($childFeeDetails['outstanding_debt'] ?? 0),
        'total'       => (float)($childFeeDetails['total_fees'] ?? 0),
    ];

    // Check End-of-Term Report Sheet availability (owing parents see readiness notice, print locked)
    $latestApprovedReport = $db->getRow(
        "SELECT term, academic_year, COUNT(*) AS subject_count
         FROM results
         WHERE student_id = ? AND is_approved = 1
         GROUP BY term, academic_year
         ORDER BY academic_year DESC, term DESC
         LIMIT 1",
        [$selectedChildId]
    );

    if ($canViewChildResults) {
        $recentResults = $db->getRows(
            "SELECT r.*, s.subject_name, r.score, r.max_score, r.grade, r.term, r.academic_year
             FROM results r
             JOIN subjects s ON r.subject_id = s.id
             WHERE r.student_id = ? AND r.is_approved = 1
             ORDER BY r.created_at DESC LIMIT 6",
            [$selectedChildId]
        ) ?: [];

        $totalPct = 0.0;
        $counted = 0;
        foreach ($recentResults as $res) {
            $mx = (float)($res['max_score'] ?? 0);
            if ($mx > 0) {
                $totalPct += ((float)$res['score'] / $mx) * 100;
                $counted++;
            }
        }
        if ($counted > 0) {
            $childPerformance['average'] = $totalPct / $counted;
        }
    }

    $attendanceSummary = $db->getRow(
        "SELECT
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late
         FROM attendance
         WHERE student_id = ? AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)",
        [$selectedChildId]
    ) ?: $attendanceSummary;

    $recentPayments = $db->getRows(
        "SELECT p.id, p.receipt_number, p.amount, p.payment_date, p.payment_method, p.status,
                fs.fee_type
         FROM payments p
         LEFT JOIN fee_structure fs ON p.fee_structure_id = fs.id
         WHERE p.student_id = ?
         ORDER BY p.payment_date DESC, p.id DESC
         LIMIT 5",
        [$selectedChildId]
    ) ?: [];

    if (!empty($selectedChild['class_id'])) {
        try {
            $todayTimetable = $db->getRows(
                "SELECT tt.start_time, tt.end_time, s.subject_name
                 FROM timetable tt
                 LEFT JOIN subjects s ON tt.subject_id = s.id
                 WHERE tt.class_id = ? AND LOWER(tt.day_of_week) = LOWER(?)
                 ORDER BY tt.start_time ASC LIMIT 6",
                [(int)$selectedChild['class_id'], date('l')]
            ) ?: [];
        } catch (Throwable $e) {
            $todayTimetable = [];
        }
    }
}

$announcements = $db->getRows(
    "SELECT * FROM announcements
     WHERE (audience = 'all' OR audience = 'parents')
       AND is_published = 1
       AND (expires_at IS NULL OR expires_at > NOW())
     ORDER BY created_at DESC LIMIT 4"
) ?: [];

$headerActions = '<span class="badge badge-navy"><i class="fas fa-users"></i> ' . count($children) . ' Child(ren) Enrolled</span>'
    . '<a href="fees' . ($selectedChildId ? '?child=' . (int)$selectedChildId : '') . '" class="btn btn-sm btn-primary"><i class="fas fa-credit-card"></i> Fees &amp; Payments</a>';

dashboard_open('parent', 'Parent Dashboard', $headerActions);
?>

<div class="erp-page-inner">

    <!-- Multi-Child Switcher -->
    <?php if (count($children) > 1): ?>
    <div class="erp-child-switcher" role="navigation" aria-label="Select child">
        <?php foreach ($children as $child):
            $isSel = ((int)$child['id'] === (int)$selectedChildId);
        ?>
        <a href="dashboard?child=<?php echo (int)$child['id']; ?>" class="erp-child-pill<?php echo $isSel ? ' is-selected' : ''; ?>">
            <i class="fas fa-user-graduate"></i>
            <span><?php echo e($child['first_name'] . ' ' . $child['last_name']); ?></span>
            <small style="opacity:0.78;">(<?php echo e(trim(($child['class_name'] ?? '') . ' ' . ($child['section'] ?? ''))); ?>)</small>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($selectedChild): ?>
    <!-- Selected Child Profile Banner -->
    <div class="child-header" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px;">
        <div class="child-info" style="display:flex; align-items:center; gap:14px;">
            <div class="child-avatar">
                <?php if (!empty($selectedChild['profile_image'])): ?>
                    <img src="<?php echo BASE_URL; ?>/uploads/students/<?php echo e($selectedChild['profile_image']); ?>" alt="<?php echo e($selectedChild['first_name']); ?>" style="width:100%;height:100%;object-fit:cover;">
                <?php else: ?>
                    <i class="fas fa-user-graduate"></i>
                <?php endif; ?>
            </div>
            <div class="child-details">
                <h2><?php echo e($selectedChild['first_name'] . ' ' . $selectedChild['last_name']); ?></h2>
                <p class="class-info">
                    <i class="fas fa-school"></i> <?php echo e(trim(($selectedChild['class_name'] ?? 'Unassigned') . ' ' . ($selectedChild['section'] ?? ''))); ?>
                    &nbsp;&middot;&nbsp;
                    <i class="fas fa-id-card"></i> Adm No: <?php echo e($selectedChild['admission_number']); ?>
                </p>
            </div>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="child-performance?child=<?php echo (int)$selectedChildId; ?>" class="btn btn-sm btn-secondary">Performance</a>
            <a href="schedule?child=<?php echo (int)$selectedChildId; ?>" class="btn btn-sm btn-secondary">Timetable</a>
        </div>
    </div>

    <!-- KPI Cards -->
    <?php
    $attendanceRate = ((int)($attendanceSummary['total_days'] ?? 0) > 0)
        ? round(((int)$attendanceSummary['present'] / (int)$attendanceSummary['total_days']) * 100, 1)
        : 0;
    ?>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon kpi-tone-navy"><i class="fas fa-calendar-check"></i></div>
            <div class="stat-content">
                <h3><?php echo $attendanceRate; ?>%</h3>
                <p>30-Day Attendance</p>
                <div class="kpi-meta"><?php echo (int)($attendanceSummary['present'] ?? 0); ?> present of <?php echo (int)($attendanceSummary['total_days'] ?? 0); ?> days</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-burgundy"><i class="fas fa-star"></i></div>
            <div class="stat-content">
                <h3><?php echo $canViewChildResults ? count($recentResults) : 'Locked'; ?></h3>
                <p>Approved Results</p>
                <div class="kpi-meta"><?php echo $canViewChildResults ? 'Fee clearance verified' : 'Clear fees to view'; ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-gold"><i class="fas fa-trophy"></i></div>
            <div class="stat-content">
                <h3><?php echo !$canViewChildResults ? 'Locked' : (isset($childPerformance['average']) ? number_format($childPerformance['average'], 1) . '%' : 'N/A'); ?></h3>
                <p>Average Performance</p>
                <div class="kpi-meta">Recent approved subjects</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon <?php echo ($feeStatus['outstanding'] > 0) ? 'kpi-tone-amber' : 'kpi-tone-green'; ?>"><i class="fas fa-money-bill-wave"></i></div>
            <div class="stat-content">
                <h3><?php echo formatCurrency($feeStatus['outstanding']); ?></h3>
                <p>Outstanding Balance</p>
                <div class="kpi-meta">Paid: <?php echo formatCurrency($feeStatus['paid']); ?></div>
            </div>
        </div>
    </div>

    <!-- End-of-Term Report Sheet Status Banner (Strict Fee-Clearance Gate) -->
    <?php if (!empty($latestApprovedReport)): ?>
    <div class="dashboard-card" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px; background:<?php echo $canViewChildResults ? '#F0FDF4' : '#FFFBEB'; ?> !important; border:1px solid <?php echo $canViewChildResults ? '#BBF7D0' : '#FDE68A'; ?> !important;">
        <div style="display:flex; align-items:center; gap:14px;">
            <div style="width:44px; height:44px; border-radius:10px; background:<?php echo $canViewChildResults ? '#15803D' : '#660033'; ?>; color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.15rem; flex-shrink:0;">
                <i class="fas <?php echo $canViewChildResults ? 'fa-file-alt' : 'fa-lock'; ?>"></i>
            </div>
            <div>
                <h4 style="margin:0 0 3px; color:#001440; font-size:0.98rem;">
                    <?php echo e($latestApprovedReport['term'] . ' (' . $latestApprovedReport['academic_year'] . ')'); ?> End-of-Term Report Sheet is Ready!
                </h4>
                <?php if ($canViewChildResults): ?>
                <p style="margin:0; font-size:0.85rem; color:#166534;">All school fees have been cleared. You can view and print your child's official report sheet now.</p>
                <?php else: ?>
                <p style="margin:0; font-size:0.85rem; color:#7C2D12;">Your child's report sheet is ready, but viewing and printing are locked until your outstanding school fee balance of <strong><?php echo formatCurrency($feeStatus['outstanding']); ?></strong> is cleared.</p>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($canViewChildResults): ?>
        <a href="download-report?child=<?php echo e($selectedChildId); ?>&term=<?php echo e(urlencode($latestApprovedReport['term'])); ?>&year=<?php echo e(urlencode($latestApprovedReport['academic_year'])); ?>" target="_blank" class="btn btn-success">
            <i class="fas fa-print"></i> Print Official Report Sheet
        </a>
        <?php else: ?>
        <a href="fees?child=<?php echo e($selectedChildId); ?>" class="btn btn-burgundy">
            <i class="fas fa-credit-card"></i> Clear Outstanding Fees
        </a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Academic Results & Recent Payments -->
    <div class="erp-grid-2">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-chart-line" style="color:var(--brand-gold);"></i> Recent Results</h3>
                <a href="child-performance?child=<?php echo (int)$selectedChildId; ?>" class="btn btn-sm btn-secondary">Full Performance</a>
            </div>
            <div class="card-body">
                <?php if (!$canViewChildResults): ?>
                <div style="background:#FFFBEB; border:1px solid #FDE68A; border-radius:10px; padding:18px; text-align:center;">
                    <i class="fas fa-lock" style="font-size:1.5rem; color:var(--brand-burgundy); margin-bottom:8px;"></i>
                    <p style="margin:0 0 6px; font-weight:700; color:var(--brand-navy);">Results Locked — Outstanding Balance</p>
                    <p style="margin:0 0 12px; font-size:0.86rem; color:var(--text-secondary);">
                        Outstanding balance: <strong><?php echo formatCurrency($feeStatus['outstanding']); ?></strong>. Clear pending fees to unlock results.
                    </p>
                    <a href="fees?child=<?php echo (int)$selectedChildId; ?>" class="btn btn-sm btn-primary">Clear Outstanding Fees</a>
                </div>
                <?php elseif (!empty($recentResults)): ?>
                    <?php foreach ($recentResults as $res): ?>
                    <div class="erp-list-row">
                        <div>
                            <strong><?php echo e($res['subject_name']); ?></strong>
                            <div style="font-size:0.76rem; color:var(--text-muted);"><?php echo e($res['term']); ?> &middot; <?php echo e($res['academic_year']); ?></div>
                        </div>
                        <div style="text-align:right; font-variant-numeric:tabular-nums;">
                            <strong><?php echo e($res['score']); ?>/<?php echo e($res['max_score']); ?></strong>
                            <span class="badge badge-navy" style="margin-left:6px;">Grade <?php echo e($res['grade']); ?></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="erp-empty-state"><i class="fas fa-chart-line"></i><p>No approved results published yet.</p></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-receipt" style="color:var(--brand-gold);"></i> Recent Payment History</h3>
                <a href="fees?child=<?php echo (int)$selectedChildId; ?>" class="btn btn-sm btn-secondary">Manage Fees</a>
            </div>
            <div class="card-body" style="padding:0 !important;">
                <?php if (!empty($recentPayments)): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Fee / Receipt</th>
                                <th>Amount</th>
                                <th>Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentPayments as $pmt): ?>
                            <tr>
                                <td>
                                    <strong><?php echo e($pmt['fee_type'] ?: 'School Fee'); ?></strong>
                                    <div style="font-size:0.74rem; color:var(--text-muted);"><?php echo e($pmt['receipt_number']); ?> &middot; <?php echo e(formatDate($pmt['payment_date'])); ?></div>
                                </td>
                                <td style="font-weight:700; font-variant-numeric:tabular-nums;"><?php echo formatCurrency($pmt['amount']); ?></td>
                                <td>
                                    <a href="view-receipt?id=<?php echo (int)$pmt['id']; ?>" target="_blank" class="btn btn-sm btn-secondary">Print</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="erp-empty-state"><i class="fas fa-receipt"></i><p>No payment records found for this child yet.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Today's Timetable & Announcements -->
    <div class="erp-grid-2">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-clock" style="color:var(--brand-gold);"></i> Today's Class Timetable (<?php echo e(date('l')); ?>)</h3>
                <a href="schedule?child=<?php echo (int)$selectedChildId; ?>" class="btn btn-sm btn-secondary">Full Schedule</a>
            </div>
            <div class="card-body">
                <?php if (!empty($todayTimetable)): ?>
                    <?php foreach ($todayTimetable as $tt): ?>
                    <div class="erp-list-row">
                        <strong><?php echo e($tt['subject_name'] ?: 'Lesson'); ?></strong>
                        <span class="badge badge-navy"><?php echo e(substr((string)$tt['start_time'], 0, 5)); ?> – <?php echo e(substr((string)$tt['end_time'], 0, 5)); ?></span>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="erp-empty-state"><i class="fas fa-calendar-day"></i><p>No classes scheduled for <?php echo e(date('l')); ?>.</p></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-bullhorn" style="color:var(--brand-gold);"></i> School Announcements</h3>
                <a href="messages" class="btn btn-sm btn-secondary">Messages</a>
            </div>
            <div class="card-body">
                <?php if (!empty($announcements)): ?>
                    <?php foreach ($announcements as $ann): ?>
                    <div class="announcement-item">
                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:4px;">
                            <strong style="color:var(--brand-navy);"><?php echo e($ann['title']); ?></strong>
                            <span style="font-size:0.74rem; color:var(--text-muted);"><?php echo e(timeAgo($ann['created_at'])); ?></span>
                        </div>
                        <p style="margin:0; font-size:0.85rem; color:var(--text-secondary);"><?php echo nl2br(e($ann['content'])); ?></p>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="erp-empty-state"><i class="fas fa-bullhorn"></i><p>No recent announcements.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php else: ?>
    <div class="card">
        <div class="card-body">
            <div class="erp-empty-state">
                <i class="fas fa-child"></i>
                <p>No active children are currently linked to your parent account. Please contact the school office.</p>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<?php
dashboard_close();
include __DIR__ . '/../includes/footer.php';
