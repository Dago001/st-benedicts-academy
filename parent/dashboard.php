<?php
// parent/dashboard.php
require_once '../config/config.php';
require_once '../config/security.php';
require_once '../includes/FeeBalanceHelper.php';

Security::requireRole('parent');

$pageTitle = 'Parent Dashboard';
$extraCSS = ['dashboard.css'];

include '../includes/header.php';

$db = db();
$userId = $_SESSION['user_id'];

// Get parent info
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

// Get children (students) of this parent
$children = $db->getRows(
    "SELECT s.*, u.first_name, u.last_name, u.email, u.profile_image,
            c.class_name, c.section
     FROM students s
     JOIN users u ON s.user_id = u.id
     LEFT JOIN classes c ON s.class_id = c.id
     WHERE s.parent_id = ? AND u.is_active = 1 AND u.deleted_at IS NULL",
    [$parent['id']]
);

// Get selected child
// A parent may only look at their own children: unknown ids fall back to the first child
$selectedChildId = $children[0]['id'] ?? null;
if (isset($_GET['child']) && in_array((int)$_GET['child'], array_map('intval', array_column($children, 'id')), true)) {
    $selectedChildId = (int)$_GET['child'];
}

// Get child's performance summary if child selected
$childPerformance = [];
$recentResults = [];
$attendanceSummary = [];
$feeStatus = [];
$childFeeDetails = null;
$canViewChildResults = true;
$latestApprovedReport = null;

if ($selectedChildId) {
    // Fee status using canonical FeeBalanceHelper (consistent with parent/fees.php & results clearance gate)
    $childFeeDetails = FeeBalanceHelper::getStudentFeeStatus((int)$selectedChildId, currentAcademicYear());
    $canViewChildResults = !empty($childFeeDetails['is_cleared']);
    $feeStatus = [
        'paid' => (float)($childFeeDetails['total_paid'] ?? 0),
        'outstanding' => (float)($childFeeDetails['outstanding_debt'] ?? 0),
        'total' => (float)($childFeeDetails['total_fees'] ?? 0),
    ];

    // Check whether an approved End-of-Term Report Sheet is ready for this child
    // (Owing parents are told the report sheet is ready, but CANNOT view or print it)
    $latestApprovedReport = $db->getRow(
        "SELECT term, academic_year, COUNT(*) AS subject_count
         FROM results
         WHERE student_id = ? AND is_approved = 1
         GROUP BY term, academic_year
         ORDER BY academic_year DESC, term DESC
         LIMIT 1",
        [$selectedChildId]
    );

    // Only load child's results when fee clearance is satisfied
    if ($canViewChildResults) {
        $recentResults = $db->getRows(
            "SELECT r.*, s.subject_name, r.score, r.max_score, r.grade, r.term, r.academic_year
             FROM results r
             JOIN subjects s ON r.subject_id = s.id
             WHERE r.student_id = ? AND r.is_approved = 1
             ORDER BY r.created_at DESC LIMIT 5",
            [$selectedChildId]
        );
    }

    // Get attendance summary
    $attendanceSummary = $db->getRow(
        "SELECT
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late
         FROM attendance
         WHERE student_id = ? AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)",
        [$selectedChildId]
    );

    // Calculate performance metrics (zero-division safe)
    if (!empty($recentResults)) {
        $totalPercentage = 0;
        $countedResults = 0;
        foreach ($recentResults as $result) {
            $maxScore = (float)($result['max_score'] ?? 0);
            if ($maxScore > 0) {
                $totalPercentage += ((float)$result['score'] / $maxScore) * 100;
                $countedResults++;
            }
        }
        if ($countedResults > 0) {
            $childPerformance['average'] = $totalPercentage / $countedResults;
        }
    }
}

// Get recent announcements for parents
$announcements = $db->getRows(
    "SELECT * FROM announcements
     WHERE (audience = 'all' OR audience = 'parents')
       AND is_published = 1
       AND (expires_at IS NULL OR expires_at > NOW())
     ORDER BY created_at DESC LIMIT 5"
);
?>

<div class="dashboard-container">
    <?php render_sidebar('parent'); ?>

    <!-- Main Content -->
    <main class="dashboard-main">
        <div class="dashboard-header">
            <h1>Welcome, <?php echo htmlspecialchars($parent['first_name'] . ' ' . $parent['last_name']); ?></h1>
            <div class="header-right-cluster" style="display:flex;align-items:center;gap:12px;">
                <span class="badge" style="background:rgba(0,20,64,0.08);color:#001440;padding:6px 12px;border-radius:999px;font-weight:600;font-size:0.82rem;">
                    <i class="fas fa-users"></i> <?php echo count($children); ?> Child(ren) Enrolled
                </span>
                <?php echo render_user_dropdown(); ?>
            </div>
        </div>

        <!-- Child Selection -->
        <?php if (count($children) > 1): ?>
        <div class="card">
            <div class="card-body">
                <form method="GET" class="form-inline">
                    <div class="form-group">
                        <label for="child">Select Child:</label>
                        <select name="child" id="child" onchange="this.form.submit()">
                            <?php foreach ($children as $child): ?>
                            <option value="<?php echo e($child['id']); ?>"
                                <?php echo ($selectedChildId == $child['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($child['first_name'] . ' ' . $child['last_name']); ?>
                                - <?php echo htmlspecialchars($child['class_name'] . ' ' . $child['section']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($selectedChildId && !empty($children)):
            $selectedChild = array_filter($children, function($c) use ($selectedChildId) {
                return $c['id'] == $selectedChildId;
            });
            $selectedChild = reset($selectedChild);
        ?>

        <!-- Child Overview -->
        <div class="child-header">
            <div class="child-info">
                <div class="child-avatar">
                    <?php if ($selectedChild['profile_image']): ?>
                    <img src="<?php echo BASE_URL; ?>/uploads/students/<?php echo e($selectedChild['profile_image']); ?>"
                         alt="<?php echo htmlspecialchars($selectedChild['first_name']); ?>">
                    <?php else: ?>
                    <i class="fas fa-user-graduate"></i>
                    <?php endif; ?>
                </div>
                <div class="child-details">
                    <h2><?php echo htmlspecialchars($selectedChild['first_name'] . ' ' . $selectedChild['last_name']); ?></h2>
                    <p class="class-info">
                        <i class="fas fa-school"></i> <?php echo htmlspecialchars($selectedChild['class_name'] . ' ' . $selectedChild['section']); ?>
                        <span class="separator">|</span>
                        <i class="fas fa-id-card"></i> Adm No: <?php echo e($selectedChild['admission_number']); ?>
                    </p>
                </div>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon" style="background: rgba(0, 20, 64, 0.1);">
                    <i class="fas fa-calendar-check" style="color: #001440;"></i>
                </div>
                <div class="stat-content">
                    <h3><?php
                        $attendanceRate = $attendanceSummary['total_days'] > 0
                            ? round(($attendanceSummary['present'] / $attendanceSummary['total_days']) * 100, 1)
                            : 0;
                        echo $attendanceRate . '%';
                    ?></h3>
                    <p>Attendance Rate</p>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon" style="background: rgba(102, 0, 51, 0.1);">
                    <i class="fas fa-star" style="color: #660033;"></i>
                </div>
                <div class="stat-content">
                    <h3><?php echo $canViewChildResults ? count($recentResults) : 'Locked'; ?></h3>
                    <p>Results Available</p>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon" style="background: rgba(255, 215, 0, 0.1);">
                    <i class="fas fa-trophy" style="color: #ffd700;"></i>
                </div>
                <div class="stat-content">
                    <h3><?php echo !$canViewChildResults ? 'Locked' : (isset($childPerformance['average']) ? number_format($childPerformance['average'], 1) . '%' : 'N/A'); ?></h3>
                    <p>Average Performance</p>
                </div>
            </div>

            <div class="stat-card">
                <div class="stat-icon" style="background: rgba(0, 128, 0, 0.1);">
                    <i class="fas fa-money-bill" style="color: #008000;"></i>
                </div>
                <div class="stat-content">
                    <h3><?php echo formatCurrency($feeStatus['outstanding'] ?? 0); ?></h3>
                    <p>Outstanding Fees</p>
                </div>
            </div>
        </div>

        <!-- End-of-Term Report Sheet Status Banner -->
        <?php if (!empty($latestApprovedReport)): ?>
        <div class="dashboard-card" style="margin-bottom:22px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px; background:<?php echo $canViewChildResults ? '#f0fdf4' : '#fffbeb'; ?> !important; border:1px solid <?php echo $canViewChildResults ? '#bbf7d0' : '#fde68a'; ?> !important;">
            <div style="display:flex; align-items:center; gap:14px;">
                <div style="width:46px; height:46px; border-radius:12px; background:<?php echo $canViewChildResults ? '#15803d' : '#660033'; ?>; color:#fff; display:flex; align-items:center; justify-content:center; font-size:1.25rem; flex-shrink:0;">
                    <i class="fas <?php echo $canViewChildResults ? 'fa-file-alt' : 'fa-lock'; ?>"></i>
                </div>
                <div>
                    <h4 style="margin:0 0 3px; color:#001440; font-size:1rem;">
                        <?php echo e($latestApprovedReport['term'] . ' (' . $latestApprovedReport['academic_year'] . ')'); ?> End-of-Term Report Sheet is Ready!
                    </h4>
                    <?php if ($canViewChildResults): ?>
                    <p style="margin:0; font-size:0.86rem; color:#166534;">All school fees have been cleared. You can view and print your child's official report sheet now.</p>
                    <?php else: ?>
                    <p style="margin:0; font-size:0.86rem; color:#7c2d12;">Your child's report sheet is ready, but you cannot view or print it until your outstanding school fee balance of <strong><?php echo formatCurrency($feeStatus['outstanding'] ?? 0); ?></strong> is cleared.</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($canViewChildResults): ?>
            <a href="download-report?child=<?php echo e($selectedChildId); ?>&term=<?php echo e(urlencode($latestApprovedReport['term'])); ?>&year=<?php echo e(urlencode($latestApprovedReport['academic_year'])); ?>" target="_blank" class="btn btn-success">
                <i class="fas fa-print"></i> Print Official Report Sheet
            </a>
            <?php else: ?>
            <a href="fees?child=<?php echo e($selectedChildId); ?>" class="btn btn-primary">
                <i class="fas fa-credit-card"></i> Clear Outstanding Fees
            </a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="dashboard-grid">
            <!-- Recent Results -->
            <div class="dashboard-card">
                <h3><i class="fas fa-chart-line"></i> Recent Results</h3>
                <?php if (!$canViewChildResults): ?>
                <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px;padding:16px;text-align:center;">
                    <i class="fas fa-lock" style="font-size:1.6rem;color:#660033;margin-bottom:8px;"></i>
                    <p style="margin:0 0 8px;font-weight:700;color:#001440;">Results Locked — Outstanding Balance</p>
                    <p style="margin:0 0 12px;font-size:0.88rem;color:#4a5568;">
                        Outstanding fee debt: <strong><?php echo formatCurrency($feeStatus['outstanding'] ?? 0); ?></strong>. Clear pending fees to unlock results.
                    </p>
                    <a href="fees?child=<?php echo e($selectedChildId); ?>" class="btn btn-primary btn-sm">
                        <i class="fas fa-credit-card"></i> Clear Outstanding Fees
                    </a>
                </div>
                <?php elseif (!empty($recentResults)): ?>
                <div class="results-list">
                    <?php foreach ($recentResults as $result): ?>
                    <div class="result-item">
                        <div class="result-info">
                            <h4><?php echo htmlspecialchars($result['subject_name']); ?></h4>
                            <p><?php echo e($result['term']); ?> - <?php echo e($result['academic_year']); ?></p>
                        </div>
                        <div class="result-score <?php echo $result['score'] >= 70 ? 'high' : ($result['score'] >= 50 ? 'medium' : 'low'); ?>">
                            <?php echo e($result['score']); ?>/<?php echo e($result['max_score']); ?>
                            <small>Grade <?php echo e($result['grade']); ?></small>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <a href="child-performance?child=<?php echo e($selectedChildId); ?>" class="btn-link">
                    View All Results <i class="fas fa-arrow-right"></i>
                </a>
                <?php else: ?>
                <p class="no-data">No results available yet.</p>
                <?php endif; ?>
            </div>

            <!-- Attendance Summary -->
            <div class="dashboard-card">
                <h3><i class="fas fa-calendar-alt"></i> Attendance (Last 30 Days)</h3>
                <?php if ($attendanceSummary['total_days'] > 0): ?>
                <div class="attendance-summary">
                    <div class="attendance-chart">
                        <?php
                        $presentPercent = ($attendanceSummary['present'] / $attendanceSummary['total_days']) * 100;
                        $absentPercent = ($attendanceSummary['absent'] / $attendanceSummary['total_days']) * 100;
                        $latePercent = ($attendanceSummary['late'] / $attendanceSummary['total_days']) * 100;
                        ?>
                        <div class="progress-circle" data-value="<?php echo e($presentPercent); ?>">
                            <span><?php echo round($presentPercent); ?>%</span>
                        </div>
                    </div>
                    <div class="attendance-stats">
                        <div class="stat-row">
                            <span class="label present"><i class="fas fa-circle"></i> Present:</span>
                            <span class="value"><?php echo e($attendanceSummary['present']); ?> days</span>
                        </div>
                        <div class="stat-row">
                            <span class="label absent"><i class="fas fa-circle"></i> Absent:</span>
                            <span class="value"><?php echo e($attendanceSummary['absent']); ?> days</span>
                        </div>
                        <div class="stat-row">
                            <span class="label late"><i class="fas fa-circle"></i> Late:</span>
                            <span class="value"><?php echo e($attendanceSummary['late']); ?> days</span>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                <p class="no-data">No attendance data available.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Fee Status -->
        <div class="dashboard-card">
            <h3><i class="fas fa-money-check-alt"></i> Fee Status - Current Term</h3>
            <?php if ($feeStatus): ?>
            <div class="fee-progress">
                <div class="fee-info">
                    <div class="fee-item">
                        <label>Total Paid:</label>
                        <span class="amount paid"><?php echo formatCurrency($feeStatus['paid'] ?? 0); ?></span>
                    </div>
                    <div class="fee-item">
                        <label>Outstanding:</label>
                        <span class="amount outstanding <?php echo ($feeStatus['outstanding'] ?? 0) > 0 ? 'warning' : 'success'; ?>">
                            <?php echo formatCurrency($feeStatus['outstanding'] ?? 0); ?>
                        </span>
                    </div>
                </div>
                <?php
                $totalFees = ($feeStatus['paid'] ?? 0) + ($feeStatus['outstanding'] ?? 0);
                if ($totalFees > 0):
                    $paidPercent = ($feeStatus['paid'] / $totalFees) * 100;
                ?>
                <div class="progress-bar large">
                    <div class="progress-fill success" style="width: <?php echo e($paidPercent); ?>%">
                        <?php echo round($paidPercent); ?>% Paid
                    </div>
                </div>
                <?php endif; ?>
            </div>
            <a href="fees?child=<?php echo e($selectedChildId); ?>" class="btn-link">View Fee Details</a>
            <?php else: ?>
            <p class="no-data">No fee records available.</p>
            <?php endif; ?>
        </div>

        <?php else: ?>
        <!-- No children or no child selected -->
        <div class="alert alert-info">
            <i class="fas fa-info-circle"></i>
            <?php if (empty($children)): ?>
                No children are currently linked to your account. Please contact the school administration.
            <?php else: ?>
                Please select a child to view their information.
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- School Announcements -->
        <div class="dashboard-card full-width">
            <h3><i class="fas fa-bullhorn"></i> School Announcements</h3>
            <?php if (!empty($announcements)): ?>
            <div class="announcements-list">
                <?php foreach ($announcements as $announcement): ?>
                <div class="announcement-item priority-<?php echo e($announcement['priority']); ?>">
                    <div class="announcement-header">
                        <h4><?php echo htmlspecialchars($announcement['title']); ?></h4>
                        <span class="announcement-date">
                            <i class="far fa-clock"></i> <?php echo timeAgo($announcement['created_at']); ?>
                        </span>
                    </div>
                    <p><?php echo nl2br(htmlspecialchars($announcement['content'])); ?></p>
                </div>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <p class="no-data">No announcements at this time.</p>
            <?php endif; ?>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <h3>Quick Actions</h3>
            <div class="actions-grid">
                <a href="messages?compose" class="action-card">
                    <i class="fas fa-envelope"></i>
                    <span>Message Teacher</span>
                </a>
                <a href="fees" class="action-card">
                    <i class="fas fa-credit-card"></i>
                    <span>Pay Fees</span>
                </a>
                <a href="schedule" class="action-card">
                    <i class="fas fa-calendar-alt"></i>
                    <span>View Schedule</span>
                </a>
                <a href="children" class="action-card">
                    <i class="fas fa-file-alt"></i>
                    <span>My Children</span>
                </a>
            </div>
        </div>
    </main>
</div>

<?php
include '../includes/footer.php';
?>