<?php
// student/dashboard.php — Personal Academic Student Dashboard
require_once '../config/config.php';
require_once '../config/security.php';
require_once '../includes/FeeBalanceHelper.php';

Security::requireRole('student');

$pageTitle = 'Student Dashboard';
$extraCSS  = ['dashboard.css'];

include '../includes/header.php';

$db = db();
$userId = $_SESSION['user_id'];

$student = $db->getRow(
    "SELECT s.*, u.first_name, u.last_name, u.email, u.phone, u.profile_image,
            c.class_name, c.section
     FROM students s
     JOIN users u ON s.user_id = u.id
     LEFT JOIN classes c ON s.class_id = c.id
     WHERE s.user_id = ?",
    [$userId]
);

if (!$student) {
    echo '<div class="container" style="padding:24px"><div class="alert alert-error">Your student profile is incomplete. Please contact the school office.</div></div>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// Canonical fee clearance status (consistent with api/results.php and parent/dashboard.php)
$studentFeeDetails = FeeBalanceHelper::getStudentFeeStatus((int)$student['id'], currentAcademicYear());
$canViewResults    = !empty($studentFeeDetails['is_cleared']);
$feeStatus = [
    'paid'        => (float)($studentFeeDetails['total_paid'] ?? 0),
    'outstanding' => (float)($studentFeeDetails['outstanding_debt'] ?? 0),
    'total'       => (float)($studentFeeDetails['total_fees'] ?? 0),
];

// Only expose approved results when fee clearance is satisfied
$recentResults = [];
if ($canViewResults) {
    $recentResults = $db->getRows(
        "SELECT r.*, s.subject_name, r.score, r.max_score, r.grade, r.term, r.academic_year
         FROM results r
         JOIN subjects s ON r.subject_id = s.id
         WHERE r.student_id = ? AND r.is_approved = 1
         ORDER BY r.created_at DESC LIMIT 6",
        [$student['id']]
    ) ?: [];
}

// Attendance summary (last 30 days)
$attendanceSummary = $db->getRow(
    "SELECT
        COUNT(*) as total_days,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
        SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
        SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late
     FROM attendance
     WHERE student_id = ? AND date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)",
    [$student['id']]
) ?: ['total_days' => 0, 'present' => 0, 'absent' => 0, 'late' => 0];

// Upcoming assignments & deadlines
$pendingAssignments = $db->getRows(
    "SELECT a.*, s.subject_name, c.class_name,
            (SELECT submission_date FROM homework_submissions
             WHERE homework_id = a.id AND student_id = ?) as submitted
     FROM homework a
     JOIN subjects s ON a.subject_id = s.id
     JOIN classes c ON a.class_id = c.id
     WHERE a.class_id = ? AND a.is_published = 1 AND a.due_date >= CURDATE()
     ORDER BY a.due_date ASC LIMIT 6",
    [$student['id'], $student['class_id']]
) ?: [];

// Today's class timetable
$todayDay = date('l');
$todayTimetable = [];
if (!empty($student['class_id'])) {
    try {
        $todayTimetable = $db->getRows(
            "SELECT tt.start_time, tt.end_time, tt.room, s.subject_name
             FROM timetable tt
             LEFT JOIN subjects s ON tt.subject_id = s.id
             WHERE tt.class_id = ? AND LOWER(tt.day_of_week) = LOWER(?)
             ORDER BY tt.start_time ASC LIMIT 8",
            [(int)$student['class_id'], $todayDay]
        ) ?: [];
    } catch (Throwable $e) {
        $todayTimetable = [];
    }
}

// Announcements for students
$announcements = $db->getRows(
    "SELECT * FROM announcements
     WHERE (audience = 'all' OR audience = 'students')
       AND is_published = 1
       AND (expires_at IS NULL OR expires_at > NOW())
     ORDER BY created_at DESC LIMIT 4"
) ?: [];

$attendanceRate = ((int)($attendanceSummary['total_days'] ?? 0) > 0)
    ? round(((int)$attendanceSummary['present'] / (int)$attendanceSummary['total_days']) * 100, 1)
    : 0;

$headerActions = '<span class="badge badge-navy"><i class="fas fa-id-card"></i> ' . e($student['admission_number']) . '</span>'
    . '<a href="assignments" class="btn btn-sm btn-primary"><i class="fas fa-tasks"></i> Assignments</a>';

dashboard_open('student', 'Student Dashboard', $headerActions);
?>

<div class="erp-page-inner">

    <!-- Student Profile Banner -->
    <div class="child-header" style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px;">
        <div class="child-info" style="display:flex; align-items:center; gap:14px;">
            <div class="child-avatar">
                <?php if (!empty($student['profile_image'])): ?>
                    <img src="<?php echo BASE_URL; ?>/uploads/students/<?php echo e($student['profile_image']); ?>" alt="<?php echo e($student['first_name']); ?>" style="width:100%;height:100%;object-fit:cover;">
                <?php else: ?>
                    <i class="fas fa-user-graduate"></i>
                <?php endif; ?>
            </div>
            <div class="child-details">
                <h2><?php echo e($student['first_name'] . ' ' . $student['last_name']); ?></h2>
                <p class="class-info">
                    <i class="fas fa-school"></i> <?php echo e(trim(($student['class_name'] ?? 'Unassigned') . ' ' . ($student['section'] ?? ''))); ?>
                    &nbsp;&middot;&nbsp;
                    <i class="fas fa-id-card"></i> Adm No: <?php echo e($student['admission_number']); ?>
                </p>
            </div>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <a href="timetable" class="btn btn-sm btn-secondary">Timetable</a>
            <a href="results" class="btn btn-sm btn-secondary">My Results</a>
        </div>
    </div>

    <!-- KPI Overview -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon kpi-tone-navy"><i class="fas fa-calendar-check"></i></div>
            <div class="stat-content">
                <h3><?php echo $attendanceRate; ?>%</h3>
                <p>Attendance Rate</p>
                <div class="kpi-meta"><?php echo (int)($attendanceSummary['present'] ?? 0); ?> present (last 30 days)</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-burgundy"><i class="fas fa-star"></i></div>
            <div class="stat-content">
                <h3><?php echo $canViewResults ? count($recentResults) : 'Locked'; ?></h3>
                <p>Approved Results</p>
                <div class="kpi-meta"><?php echo $canViewResults ? 'Available to view' : 'Pending fee clearance'; ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-gold"><i class="fas fa-tasks"></i></div>
            <div class="stat-content">
                <h3><?php echo count($pendingAssignments); ?></h3>
                <p>Upcoming Assignments</p>
                <div class="kpi-meta">Active deadlines</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon <?php echo ($feeStatus['outstanding'] > 0) ? 'kpi-tone-amber' : 'kpi-tone-green'; ?>"><i class="fas fa-money-bill-wave"></i></div>
            <div class="stat-content">
                <h3><?php echo formatCurrency($feeStatus['outstanding']); ?></h3>
                <p>Outstanding Fees</p>
                <div class="kpi-meta">Paid: <?php echo formatCurrency($feeStatus['paid']); ?></div>
            </div>
        </div>
    </div>

    <!-- Upcoming Assignments & Today's Timetable -->
    <div class="erp-grid-2">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-tasks" style="color:var(--brand-gold);"></i> Upcoming Assignments</h3>
                <a href="assignments" class="btn btn-sm btn-secondary">View All</a>
            </div>
            <div class="card-body">
                <?php if (!empty($pendingAssignments)): ?>
                    <?php foreach ($pendingAssignments as $asg): ?>
                    <div class="erp-list-row">
                        <div>
                            <strong><?php echo e($asg['title']); ?></strong>
                            <div style="font-size:0.78rem; color:var(--text-muted);">
                                <?php echo e($asg['subject_name']); ?> &middot; Due <?php echo e(formatDate($asg['due_date'])); ?>
                            </div>
                        </div>
                        <?php if (!empty($asg['submitted'])): ?>
                            <span class="badge badge-success">Submitted</span>
                        <?php else: ?>
                            <a href="assignments?submit=<?php echo (int)$asg['id']; ?>" class="btn btn-sm btn-primary">Submit</a>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="erp-empty-state"><i class="fas fa-check-circle"></i><p>No upcoming assignments due.</p></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-clock" style="color:var(--brand-gold);"></i> Today's Timetable (<?php echo e($todayDay); ?>)</h3>
                <a href="timetable" class="btn btn-sm btn-secondary">Full Week</a>
            </div>
            <div class="card-body">
                <?php if (!empty($todayTimetable)): ?>
                    <?php foreach ($todayTimetable as $tt): ?>
                    <div class="erp-list-row">
                        <div>
                            <strong><?php echo e($tt['subject_name'] ?: 'Lesson'); ?></strong>
                            <?php if (!empty($tt['room'])): ?>
                            <div style="font-size:0.76rem; color:var(--text-muted);">Room <?php echo e($tt['room']); ?></div>
                            <?php endif; ?>
                        </div>
                        <span class="badge badge-navy"><?php echo e(substr((string)$tt['start_time'], 0, 5)); ?> – <?php echo e(substr((string)$tt['end_time'], 0, 5)); ?></span>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="erp-empty-state"><i class="fas fa-calendar-day"></i><p>No classes scheduled for <?php echo e($todayDay); ?>.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Recent Results & Announcements -->
    <div class="erp-grid-2">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-chart-line" style="color:var(--brand-gold);"></i> Recent Academic Results</h3>
                <a href="results" class="btn btn-sm btn-secondary">All Results</a>
            </div>
            <div class="card-body">
                <?php if (!$canViewResults): ?>
                <div style="background:#FFFBEB; border:1px solid #FDE68A; border-radius:10px; padding:18px; text-align:center;">
                    <i class="fas fa-lock" style="font-size:1.5rem; color:var(--brand-burgundy); margin-bottom:8px;"></i>
                    <p style="margin:0 0 6px; font-weight:700; color:var(--brand-navy);">Results Locked — Pending Fee Clearance</p>
                    <p style="margin:0 0 12px; font-size:0.85rem; color:var(--text-secondary);">Outstanding fee balance: <strong><?php echo formatCurrency($feeStatus['outstanding']); ?></strong>.</p>
                    <a href="fees" class="btn btn-sm btn-secondary">View Fee Status</a>
                </div>
                <?php elseif (!empty($recentResults)): ?>
                    <?php foreach ($recentResults as $res): ?>
                    <div class="erp-list-row">
                        <div>
                            <strong><?php echo e($res['subject_name']); ?></strong>
                            <div style="font-size:0.76rem; color:var(--text-muted);"><?php echo e($res['term']); ?> &middot; <?php echo e($res['academic_year']); ?></div>
                        </div>
                        <div style="font-variant-numeric:tabular-nums;">
                            <strong><?php echo e($res['score']); ?>/<?php echo e($res['max_score']); ?></strong>
                            <span class="badge badge-navy" style="margin-left:6px;">Grade <?php echo e($res['grade']); ?></span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="erp-empty-state"><i class="fas fa-chart-line"></i><p>No results published yet.</p></div>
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
                    <div class="erp-empty-state"><i class="fas fa-bullhorn"></i><p>No announcements at this time.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Student Shortcuts -->
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-bolt" style="color:var(--brand-gold);"></i> Quick Links</h3>
        </div>
        <div class="card-body">
            <div class="erp-quick-grid">
                <a href="report-card" class="erp-quick-tile"><i class="fas fa-file-alt"></i><div>Report Card<span class="qt-sub">View &amp; print</span></div></a>
                <a href="assignments" class="erp-quick-tile"><i class="fas fa-upload"></i><div>Submit Homework<span class="qt-sub">Active tasks</span></div></a>
                <a href="attendance" class="erp-quick-tile"><i class="fas fa-calendar-check"></i><div>My Attendance<span class="qt-sub">Daily record</span></div></a>
                <a href="messages" class="erp-quick-tile"><i class="fas fa-envelope"></i><div>Message Teacher<span class="qt-sub">Inbox &amp; replies</span></div></a>
            </div>
        </div>
    </div>

</div>

<?php
dashboard_close();
include __DIR__ . '/../includes/footer.php';
