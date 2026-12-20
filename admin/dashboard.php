<?php
// admin/dashboard.php — Role-Specific Leadership Dashboard
// Serves Super Administrator, Administrator, Head Teacher, and Supervisor with
// permission-scoped KPIs, charts, operational panels, and shortcuts.
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/security.php';

Security::requireRole(['super_admin', 'admin', 'head_teacher', 'supervisor']);

$dashRole = Security::currentRole() ?: 'admin';
$isSuperAdmin = ($dashRole === Security::ROLE_SUPER_ADMIN);
$isAdminRole  = in_array($dashRole, [Security::ROLE_SUPER_ADMIN, Security::ROLE_ADMIN], true);
$isHeadTeacher = ($dashRole === Security::ROLE_HEAD_TEACHER);
$isSupervisor  = ($dashRole === Security::ROLE_SUPERVISOR);

$roleTitles = [
    Security::ROLE_SUPER_ADMIN  => 'Executive Dashboard',
    Security::ROLE_ADMIN        => 'Administration Dashboard',
    Security::ROLE_HEAD_TEACHER => 'Head Teacher Dashboard',
    Security::ROLE_SUPERVISOR   => 'Academic Supervision Dashboard',
];
$pageTitle = $roleTitles[$dashRole] ?? 'Dashboard';
$extraCSS  = ['dashboard.css'];
$extraJS   = ['charts.js', 'dashboard.js'];

include __DIR__ . '/../includes/header.php';

$db = Database::getInstance();

// Initialize defaults safely
$stats = [
    'total_students'       => 0,
    'total_teachers'       => 0,
    'total_parents'        => 0,
    'total_classes'        => 0,
    'total_subjects'       => 0,
    'pending_admissions'   => 0,
    'pending_fees'         => 0.0,
    'total_payments'       => 0.0,
    'today_attendance'     => 0,
    'classes_marked_today' => 0,
    'pending_results'      => 0,
    'recent_activities'    => [],
];
$attendanceData      = [];
$feeData             = [];
$genderStats         = [];
$classDistribution   = [];
$recentAdmissions    = [];
$recentPayments      = [];
$todayClassAtt       = [];
$totalClassStudents  = 0;
$totalClassCapacity  = 0;
$overallFillPercent  = 0;

try {
    // Core academic & enrollment metrics (permitted for all 4 leadership roles)
    $stats['total_students'] = (int)($db->getRow(
        "SELECT COUNT(*) as count FROM students s JOIN users u ON s.user_id = u.id WHERE u.is_active = 1 AND u.deleted_at IS NULL"
    )['count'] ?? 0);

    $stats['total_teachers'] = (int)($db->getRow(
        "SELECT COUNT(*) as count FROM teachers t JOIN users u ON t.user_id = u.id WHERE u.is_active = 1 AND u.deleted_at IS NULL"
    )['count'] ?? 0);

    $stats['total_classes'] = (int)($db->getRow(
        "SELECT COUNT(*) as count FROM classes WHERE is_active = 1"
    )['count'] ?? 0);

    $stats['total_subjects'] = (int)($db->getRow(
        "SELECT COUNT(*) as count FROM subjects WHERE is_active = 1"
    )['count'] ?? 0);

    $stats['today_attendance'] = (int)($db->getRow(
        "SELECT COUNT(DISTINCT student_id) as count FROM attendance WHERE date = CURDATE() AND status = 'present'"
    )['count'] ?? 0);

    $stats['classes_marked_today'] = (int)($db->getRow(
        "SELECT COUNT(DISTINCT class_id) as count FROM attendance WHERE date = CURDATE()"
    )['count'] ?? 0);

    $stats['pending_results'] = (int)($db->getRow(
        "SELECT COUNT(*) as count FROM results WHERE is_approved = 0"
    )['count'] ?? 0);

    // Attendance trend (last 30 days)
    $attendanceData = $db->getRows(
        "SELECT
            DATE_FORMAT(date, '%Y-%m-%d') as date,
            COUNT(DISTINCT student_id) as total_students,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late
         FROM attendance
         WHERE date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
         GROUP BY date
         ORDER BY date"
    ) ?: [];

    // Gender distribution
    $genderStats = $db->getRows(
        "SELECT gender, COUNT(*) as count
         FROM students s
         JOIN users u ON s.user_id = u.id
         WHERE u.is_active = 1 AND u.deleted_at IS NULL AND gender IS NOT NULL
         GROUP BY gender"
    ) ?: [];

    // Class distribution (deduplicated by class_name & section)
    $classDistribution = $db->getRows(
        "SELECT MIN(c.id) as id,
                c.class_name,
                COALESCE(c.section, '') as section,
                MAX(COALESCE(c.capacity, 25)) as capacity,
                COUNT(s.id) as student_count
         FROM classes c
         LEFT JOIN students s ON c.id = s.class_id
         WHERE c.is_active = 1
         GROUP BY c.class_name, COALESCE(c.section, '')
         ORDER BY c.class_name, section"
    ) ?: [];

    foreach ($classDistribution as $cd) {
        $totalClassStudents += (int)$cd['student_count'];
        $totalClassCapacity += (int)$cd['capacity'];
    }
    $overallFillPercent = $totalClassCapacity > 0 ? round(($totalClassStudents / $totalClassCapacity) * 100) : 0;

    // Academic supervision breakdown for Head Teacher & Supervisor
    if ($isHeadTeacher || $isSupervisor) {
        $todayClassAtt = $db->getRows(
            "SELECT c.id, c.class_name, COALESCE(c.section, '') as section,
                    (SELECT COUNT(*) FROM students st JOIN users su ON st.user_id = su.id WHERE st.class_id = c.id AND su.is_active = 1 AND su.deleted_at IS NULL) as enrolled,
                    (SELECT COUNT(*) FROM attendance a WHERE a.class_id = c.id AND a.date = CURDATE()) as marked,
                    (SELECT COUNT(*) FROM attendance a WHERE a.class_id = c.id AND a.date = CURDATE() AND a.status = 'present') as present_cnt
             FROM classes c
             WHERE c.is_active = 1
             ORDER BY c.class_name, c.section
             LIMIT 10"
        ) ?: [];
    }

    // Financial, Admissions & Audit metrics — strictly scoped to Super Admin & Admin
    if ($isAdminRole) {
        if ($isSuperAdmin) {
            $stats['total_parents'] = (int)($db->getRow(
                "SELECT COUNT(*) as count FROM parents p JOIN users u ON p.user_id = u.id WHERE u.is_active = 1 AND u.deleted_at IS NULL"
            )['count'] ?? 0);
        }

        $stats['pending_admissions'] = (int)(($db->getRow("SELECT COUNT(*) as count FROM admissions WHERE status = 'pending'")['count'] ?? 0)
            + ($db->getRow("SELECT COUNT(*) as count FROM applications WHERE status = 'pending'")['count'] ?? 0));

        $stats['pending_fees'] = (float)($db->getRow(
            "SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE status = 'pending'"
        )['total'] ?? 0);

        $stats['total_payments'] = (float)($db->getRow(
            "SELECT COALESCE(SUM(amount), 0) as total FROM payments WHERE status = 'completed'"
        )['total'] ?? 0);

        $feeData = $db->getRows(
            "SELECT
                DATE_FORMAT(payment_date, '%Y-%m') as month,
                COUNT(*) as transaction_count,
                SUM(amount) as total
             FROM payments
             WHERE payment_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
               AND status = 'completed'
             GROUP BY DATE_FORMAT(payment_date, '%Y-%m')
             ORDER BY month"
        ) ?: [];

        $recentAdmissions = $db->getRows(
            "SELECT application_number, first_name, last_name, class_applying_for, status, submitted_at
             FROM admissions
             ORDER BY id DESC LIMIT 5"
        ) ?: [];

        $recentPayments = $db->getRows(
            "SELECT p.receipt_number, p.amount, p.payment_method, p.payment_date, p.status,
                    u.first_name, u.last_name
             FROM payments p
             LEFT JOIN students s ON p.student_id = s.id
             LEFT JOIN users u ON s.user_id = u.id
             ORDER BY p.id DESC LIMIT 5"
        ) ?: [];

        $stats['recent_activities'] = $db->getRows(
            "SELECT a.*, u.first_name, u.last_name, u.role
             FROM audit_logs a
             LEFT JOIN users u ON a.user_id = u.id
             ORDER BY a.created_at DESC LIMIT 8"
        ) ?: [];
    }
} catch (Throwable $e) {
    error_log("Dashboard error: " . $e->getMessage());
}

$maleCount = 0;
$femaleCount = 0;
foreach ($genderStats as $g) {
    if (($g['gender'] ?? '') === 'male') $maleCount = (int)$g['count'];
    if (($g['gender'] ?? '') === 'female') $femaleCount = (int)$g['count'];
}

if (!function_exists('formatCurrency')) {
    function formatCurrency($amount) {
        return '₦' . number_format((float)$amount, 2);
    }
}

$headerActions = '';
if ($isAdminRole) {
    $headerActions = '<a href="new-admission" class="btn btn-sm btn-primary"><i class="fas fa-user-plus"></i> New Admission</a>'
        . '<a href="quick-fee-collect" class="btn btn-sm btn-secondary"><i class="fas fa-money-bill-wave"></i> Collect Fees</a>';
} elseif ($isHeadTeacher) {
    $headerActions = '<a href="results" class="btn btn-sm btn-primary"><i class="fas fa-poll"></i> Review Results</a>'
        . '<a href="attendance" class="btn btn-sm btn-secondary"><i class="fas fa-calendar-check"></i> Attendance</a>';
} else {
    $headerActions = '<a href="attendance" class="btn btn-sm btn-primary"><i class="fas fa-calendar-check"></i> Monitor Attendance</a>'
        . '<a href="timetable" class="btn btn-sm btn-secondary"><i class="fas fa-clock"></i> Timetables</a>';
}

dashboard_open('admin', $pageTitle, $headerActions);
?>

<div class="erp-page-inner">

    <!-- ==================== 1. ROLE-SPECIFIC KPI OVERVIEW ==================== -->
    <?php if ($isSuperAdmin): ?>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon kpi-tone-navy"><i class="fas fa-user-graduate"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['total_students']; ?></h3>
                <p>Active Students</p>
                <div class="kpi-meta"><?php echo $maleCount; ?>M / <?php echo $femaleCount; ?>F enrolled</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-burgundy"><i class="fas fa-chalkboard-teacher"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['total_teachers']; ?></h3>
                <p>Active Teachers</p>
                <div class="kpi-meta"><?php echo $stats['total_parents']; ?> registered parents</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-gold"><i class="fas fa-school"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['total_classes']; ?></h3>
                <p>Active Classes</p>
                <div class="kpi-meta"><?php echo $stats['total_subjects']; ?> curriculum subjects</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-amber"><i class="fas fa-clipboard-list"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['pending_admissions']; ?></h3>
                <p>Pending Admissions</p>
                <div class="kpi-meta"><?php echo $stats['pending_results']; ?> results awaiting approval</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-green"><i class="fas fa-check-circle"></i></div>
            <div class="stat-content">
                <h3><?php echo formatCurrency($stats['total_payments']); ?></h3>
                <p>Total Fee Collected</p>
                <div class="kpi-meta">Pending: <?php echo formatCurrency($stats['pending_fees']); ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-slate"><i class="fas fa-calendar-check"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['today_attendance']; ?></h3>
                <p>Present Today</p>
                <div class="kpi-meta"><?php echo $stats['classes_marked_today']; ?> / <?php echo $stats['total_classes']; ?> classes marked</div>
            </div>
        </div>
    </div>

    <?php elseif ($isAdminRole): ?>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon kpi-tone-navy"><i class="fas fa-user-graduate"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['total_students']; ?></h3>
                <p>Total Students</p>
                <div class="kpi-meta"><?php echo $maleCount; ?>M / <?php echo $femaleCount; ?>F</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-burgundy"><i class="fas fa-chalkboard-teacher"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['total_teachers']; ?></h3>
                <p>Total Teachers</p>
                <div class="kpi-meta"><?php echo $stats['total_classes']; ?> active classes</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-amber"><i class="fas fa-clock"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['pending_admissions']; ?></h3>
                <p>Pending Applications</p>
                <div class="kpi-meta">Awaiting admissions review</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-green"><i class="fas fa-money-bill-wave"></i></div>
            <div class="stat-content">
                <h3><?php echo formatCurrency($stats['total_payments']); ?></h3>
                <p>Total Collected</p>
                <div class="kpi-meta">Pending: <?php echo formatCurrency($stats['pending_fees']); ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-slate"><i class="fas fa-calendar-check"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['today_attendance']; ?></h3>
                <p>Present Today</p>
                <div class="kpi-meta"><?php echo $stats['classes_marked_today']; ?> classes recorded</div>
            </div>
        </div>
    </div>

    <?php elseif ($isHeadTeacher): ?>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon kpi-tone-navy"><i class="fas fa-user-graduate"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['total_students']; ?></h3>
                <p>Student Population</p>
                <div class="kpi-meta"><?php echo $maleCount; ?>M / <?php echo $femaleCount; ?>F</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-burgundy"><i class="fas fa-chalkboard-teacher"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['total_teachers']; ?></h3>
                <p>Teaching Staff</p>
                <div class="kpi-meta"><?php echo $stats['total_classes']; ?> active classes</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-gold"><i class="fas fa-book-open"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['total_subjects']; ?></h3>
                <p>Active Subjects</p>
                <div class="kpi-meta">Curriculum offerings</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-amber"><i class="fas fa-poll"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['pending_results']; ?></h3>
                <p>Results Awaiting Approval</p>
                <div class="kpi-meta">Pending academic sign-off</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-green"><i class="fas fa-calendar-check"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['today_attendance']; ?></h3>
                <p>Present Today</p>
                <div class="kpi-meta"><?php echo $stats['classes_marked_today']; ?> / <?php echo $stats['total_classes']; ?> classes marked</div>
            </div>
        </div>
    </div>

    <?php else: /* Supervisor */ ?>
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon kpi-tone-navy"><i class="fas fa-school"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['total_classes']; ?></h3>
                <p>Classes Monitored</p>
                <div class="kpi-meta"><?php echo $overallFillPercent; ?>% capacity filled</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-green"><i class="fas fa-clipboard-check"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['classes_marked_today']; ?> / <?php echo $stats['total_classes']; ?></h3>
                <p>Attendance Completion</p>
                <div class="kpi-meta">Classes marked today</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-burgundy"><i class="fas fa-user-check"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['today_attendance']; ?></h3>
                <p>Students Present Today</p>
                <div class="kpi-meta">Of <?php echo $stats['total_students']; ?> active pupils</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-gold"><i class="fas fa-book"></i></div>
            <div class="stat-content">
                <h3><?php echo $stats['total_subjects']; ?></h3>
                <p>Subjects &amp; Exams</p>
                <div class="kpi-meta"><?php echo $stats['pending_results']; ?> results in review</div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ==================== 2. ROLE-SPECIFIC QUICK SHORTCUTS ==================== -->
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-bolt" style="color:var(--brand-gold);"></i>
                <?php
                if ($isSuperAdmin) echo 'Executive &amp; System Shortcuts';
                elseif ($isAdminRole) echo 'Daily Administrative Actions';
                elseif ($isHeadTeacher) echo 'Academic Leadership Shortcuts';
                else echo 'Supervision Shortcuts';
                ?>
            </h3>
            <span class="badge badge-navy"><?php echo e(Security::roleTitle($dashRole)); ?></span>
        </div>
        <div class="card-body">
            <div class="erp-quick-grid">
                <?php if ($isSuperAdmin): ?>
                    <a href="new-admission" class="erp-quick-tile"><i class="fas fa-user-plus"></i><div>Register Student<span class="qt-sub">New enrollment</span></div></a>
                    <a href="administrators" class="erp-quick-tile"><i class="fas fa-user-shield"></i><div>User &amp; Role Access<span class="qt-sub">Manage permissions</span></div></a>
                    <a href="fees" class="erp-quick-tile"><i class="fas fa-money-bill-wave"></i><div>Fee Collection<span class="qt-sub">Structures &amp; ledger</span></div></a>
                    <a href="audit-logs" class="erp-quick-tile"><i class="fas fa-history"></i><div>Security Audit Logs<span class="qt-sub">System trail</span></div></a>
                    <a href="site-content" class="erp-quick-tile"><i class="fas fa-cog"></i><div>Website &amp; Settings<span class="qt-sub">CMS &amp; configuration</span></div></a>
                    <a href="reports" class="erp-quick-tile"><i class="fas fa-file-contract"></i><div>School Reports<span class="qt-sub">Academic &amp; financial</span></div></a>
                <?php elseif ($isAdminRole): ?>
                    <a href="new-admission" class="erp-quick-tile"><i class="fas fa-user-plus"></i><div>Register Student<span class="qt-sub">Enroll pupil</span></div></a>
                    <a href="teachers" class="erp-quick-tile"><i class="fas fa-chalkboard-teacher"></i><div>Add / Manage Staff<span class="qt-sub">Teachers directory</span></div></a>
                    <a href="quick-fee-collect" class="erp-quick-tile"><i class="fas fa-money-bill-wave"></i><div>Collect Fees<span class="qt-sub">Record payment</span></div></a>
                    <a href="admissions-enquiry" class="erp-quick-tile"><i class="fas fa-clipboard-list"></i><div>Manage Admissions<span class="qt-sub"><?php echo $stats['pending_admissions']; ?> pending</span></div></a>
                    <a href="reports" class="erp-quick-tile"><i class="fas fa-file-contract"></i><div>View Reports<span class="qt-sub">Summary exports</span></div></a>
                <?php elseif ($isHeadTeacher): ?>
                    <a href="classes" class="erp-quick-tile"><i class="fas fa-school"></i><div>Manage Classes<span class="qt-sub"><?php echo $stats['total_classes']; ?> active</span></div></a>
                    <a href="subjects" class="erp-quick-tile"><i class="fas fa-book"></i><div>Manage Subjects<span class="qt-sub"><?php echo $stats['total_subjects']; ?> subjects</span></div></a>
                    <a href="results" class="erp-quick-tile"><i class="fas fa-poll"></i><div>Review Results<span class="qt-sub"><?php echo $stats['pending_results']; ?> pending</span></div></a>
                    <a href="attendance" class="erp-quick-tile"><i class="fas fa-calendar-check"></i><div>Monitor Attendance<span class="qt-sub">Daily registers</span></div></a>
                    <a href="session-report" class="erp-quick-tile"><i class="fas fa-file-invoice"></i><div>Academic Reports<span class="qt-sub">Session overview</span></div></a>
                <?php else: ?>
                    <a href="attendance" class="erp-quick-tile"><i class="fas fa-calendar-check"></i><div>Class Attendance<span class="qt-sub">Daily check</span></div></a>
                    <a href="attendance-report" class="erp-quick-tile"><i class="fas fa-chart-line"></i><div>Attendance Report<span class="qt-sub">Completion logs</span></div></a>
                    <a href="timetable" class="erp-quick-tile"><i class="fas fa-clock"></i><div>Timetables<span class="qt-sub">Class schedules</span></div></a>
                    <a href="exams" class="erp-quick-tile"><i class="fas fa-file-alt"></i><div>Examinations<span class="qt-sub">Exam monitoring</span></div></a>
                    <a href="students" class="erp-quick-tile"><i class="fas fa-user-graduate"></i><div>Student Records<span class="qt-sub">Directory</span></div></a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ==================== 3. ANALYTICS & MONITORING CHARTS ==================== -->
    <div class="<?php echo $isAdminRole ? 'erp-grid-2' : 'erp-grid-asymmetric'; ?>">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-chart-line" style="color:var(--brand-gold);"></i> Attendance Overview (Last 30 Days)</h3>
                <a href="attendance-report" class="btn btn-sm btn-secondary">Full Report</a>
            </div>
            <div class="card-body">
                <?php if (!empty($attendanceData)): ?>
                <div style="position:relative; height:260px;">
                    <canvas id="attendanceChart"></canvas>
                </div>
                <?php else: ?>
                <div class="erp-empty-state">
                    <i class="fas fa-chart-line"></i>
                    <p>No attendance records logged in the last 30 days.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($isAdminRole): ?>
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-chart-bar" style="color:var(--brand-gold);"></i> Fee Collection (Last 6 Months)</h3>
                <a href="fees" class="btn btn-sm btn-secondary">Fee Ledger</a>
            </div>
            <div class="card-body">
                <?php if (!empty($feeData)): ?>
                <div style="position:relative; height:260px;">
                    <canvas id="feeChart"></canvas>
                </div>
                <?php else: ?>
                <div class="erp-empty-state">
                    <i class="fas fa-chart-bar"></i>
                    <p>No completed fee transactions recorded in the last 6 months.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-clipboard-check" style="color:var(--brand-gold);"></i> Today's Class Attendance Status</h3>
                <a href="attendance" class="btn btn-sm btn-secondary">View All</a>
            </div>
            <div class="card-body" style="padding:0 !important;">
                <?php if (!empty($todayClassAtt)): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Class</th>
                                <th>Present</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($todayClassAtt as $ca):
                                $isDone = ((int)$ca['marked'] > 0);
                            ?>
                            <tr>
                                <td><strong><?php echo e(trim($ca['class_name'] . ' ' . $ca['section'])); ?></strong></td>
                                <td><?php echo (int)$ca['present_cnt']; ?> / <?php echo (int)$ca['enrolled']; ?></td>
                                <td>
                                    <?php if ($isDone): ?>
                                        <span class="badge badge-success">Marked</span>
                                    <?php else: ?>
                                        <span class="badge badge-warning">Pending</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="erp-empty-state">
                    <i class="fas fa-school"></i>
                    <p>No active classes configured yet.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ==================== 4. RECENT ADMISSIONS & TRANSACTIONS (ADMIN ONLY) ==================== -->
    <?php if ($isAdminRole): ?>
    <div class="erp-grid-2">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-user-plus" style="color:var(--brand-gold);"></i> Recent Admissions</h3>
                <a href="admissions-enquiry" class="btn btn-sm btn-secondary">View All</a>
            </div>
            <div class="card-body" style="padding:0 !important;">
                <?php if (!empty($recentAdmissions)): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Applicant</th>
                                <th>Class</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentAdmissions as $adm): ?>
                            <tr>
                                <td>
                                    <strong><?php echo e(trim(($adm['first_name'] ?? '') . ' ' . ($adm['last_name'] ?? ''))); ?></strong>
                                    <div style="font-size:0.75rem; color:var(--text-muted);"><?php echo e($adm['application_number'] ?? ''); ?></div>
                                </td>
                                <td><?php echo e($adm['class_applying_for'] ?? '—'); ?></td>
                                <td>
                                    <?php $st = strtolower((string)($adm['status'] ?? 'pending')); ?>
                                    <span class="badge <?php echo $st === 'accepted' ? 'badge-success' : ($st === 'rejected' ? 'badge-danger' : 'badge-warning'); ?>">
                                        <?php echo e(ucfirst($st)); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="erp-empty-state"><i class="fas fa-inbox"></i><p>No admission applications yet.</p></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-receipt" style="color:var(--brand-gold);"></i> Recent Fee Transactions</h3>
                <a href="fees" class="btn btn-sm btn-secondary">All Payments</a>
            </div>
            <div class="card-body" style="padding:0 !important;">
                <?php if (!empty($recentPayments)): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Student / Receipt</th>
                                <th>Amount</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentPayments as $pay): ?>
                            <tr>
                                <td>
                                    <strong><?php echo e(trim(($pay['first_name'] ?? '') . ' ' . ($pay['last_name'] ?? '')) ?: 'Student'); ?></strong>
                                    <div style="font-size:0.75rem; color:var(--text-muted);"><?php echo e($pay['receipt_number'] ?? ''); ?></div>
                                </td>
                                <td style="font-weight:700; font-variant-numeric:tabular-nums;"><?php echo formatCurrency($pay['amount'] ?? 0); ?></td>
                                <td>
                                    <?php $pst = strtolower((string)($pay['status'] ?? 'completed')); ?>
                                    <span class="badge <?php echo $pst === 'completed' ? 'badge-success' : 'badge-warning'; ?>">
                                        <?php echo e(ucfirst($pst)); ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="erp-empty-state"><i class="fas fa-receipt"></i><p>No fee payments recorded yet.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ==================== 5. CLASS DISTRIBUTION & ENROLLMENT ==================== -->
    <?php if (!empty($classDistribution)): ?>
    <div class="card class-distribution-card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-layer-group" style="color:var(--brand-gold);"></i> Class Distribution &amp; Enrollment</h3>
                <div style="font-size:0.78rem; color:var(--text-muted); margin-top:2px;">Active classes, student enrollment, and capacity utilization</div>
            </div>
            <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                <span class="badge badge-navy"><i class="fas fa-layer-group"></i> <?php echo count($classDistribution); ?> Classes</span>
                <span class="badge badge-success"><i class="fas fa-user-graduate"></i> <?php echo $totalClassStudents; ?> / <?php echo $totalClassCapacity; ?> Enrolled (<?php echo $overallFillPercent; ?>%)</span>
                <a href="classes" class="btn btn-sm btn-secondary"><i class="fas fa-cog"></i> Manage Classes</a>
            </div>
        </div>
        <div class="card-body">
            <div class="class-distribution-grid" style="display:grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap:14px;">
                <?php foreach ($classDistribution as $class):
                    $capacity = max(1, (int)$class['capacity']);
                    $count = (int)$class['student_count'];
                    $pct = min(100, round(($count / $capacity) * 100));
                    $section = trim((string)($class['section'] ?? ''));
                    $availableSeats = max(0, $capacity - $count);
                ?>
                <div class="class-enrollment-card" style="background:var(--surface-subtle); border:1px solid var(--border-default); border-radius:10px; padding:14px; display:flex; flex-direction:column; gap:10px;">
                    <div style="display:flex; align-items:center; justify-content:space-between; gap:8px;">
                        <div>
                            <h4 style="margin:0; font-size:0.92rem; font-weight:700; color:var(--brand-navy);">
                                <?php echo e($class['class_name']); ?>
                            </h4>
                            <?php if ($section !== '' && strtolower($section) !== 'null'): ?>
                            <span class="badge badge-info" style="margin-top:4px;">Section <?php echo e($section); ?></span>
                            <?php endif; ?>
                        </div>
                        <div style="text-align:right; font-variant-numeric:tabular-nums;">
                            <span style="font-size:1.1rem; font-weight:700; color:<?php echo $count > 0 ? 'var(--brand-navy)' : 'var(--text-muted)'; ?>;"><?php echo $count; ?></span>
                            <span style="font-size:0.75rem; color:var(--text-muted);">/ <?php echo $capacity; ?></span>
                            <div style="font-size:0.72rem; font-weight:600; color:<?php echo $pct >= 90 ? '#991B1B' : ($pct >= 50 ? '#92400E' : 'var(--text-muted)'); ?>;"><?php echo $pct; ?>% full</div>
                        </div>
                    </div>

                    <div style="width:100%; height:6px; background:#E2E8F0; border-radius:999px; overflow:hidden;">
                        <?php if ($count > 0): ?>
                        <div style="height:100%; width:<?php echo $pct; ?>%; background:var(--brand-navy); border-radius:999px;"></div>
                        <?php endif; ?>
                    </div>

                    <div style="display:flex; align-items:center; justify-content:space-between; font-size:0.76rem;">
                        <span style="color:<?php echo $pct >= 100 ? '#991B1B' : ($count > 0 ? '#166534' : 'var(--text-muted)'); ?>; font-weight:600;">
                            <?php echo $pct >= 100 ? 'Class Full' : ($count > 0 ? "{$availableSeats} seats available" : "All {$capacity} seats open"); ?>
                        </span>
                        <a href="students?class_id=<?php echo (int)$class['id']; ?>" style="color:var(--brand-burgundy); font-weight:600; text-decoration:none;">
                            View <i class="fas fa-chevron-right" style="font-size:9px;"></i>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ==================== 6. SYSTEM & SECURITY AUDIT TRAIL (ADMIN ONLY) ==================== -->
    <?php if ($isAdminRole): ?>
    <div class="card">
        <div class="card-header">
            <div>
                <h3><i class="fas fa-history" style="color:var(--brand-gold);"></i> Recent System &amp; Security Activity</h3>
                <div style="font-size:0.78rem; color:var(--text-muted); margin-top:2px;">Latest administrative events and audit log trail</div>
            </div>
            <a href="audit-logs" class="btn btn-sm btn-secondary"><i class="fas fa-shield-alt"></i> View All Audit Logs</a>
        </div>
        <div class="card-body" style="padding:0 !important;">
            <?php if (!empty($stats['recent_activities'])): ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>User</th>
                            <th>Action</th>
                            <th>IP Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($stats['recent_activities'] as $log): ?>
                        <tr>
                            <td><?php echo e(timeAgo($log['created_at'])); ?></td>
                            <td>
                                <?php if (!empty($log['first_name'])): ?>
                                    <strong><?php echo e($log['first_name'] . ' ' . $log['last_name']); ?></strong>
                                    <div style="font-size:0.74rem; color:var(--text-muted);"><?php echo e(Security::roleTitle($log['role'] ?? '')); ?></div>
                                <?php else: ?>
                                    <em>System</em>
                                <?php endif; ?>
                            </td>
                            <td><?php echo e($log['action']); ?></td>
                            <td style="font-family:monospace; font-size:0.8rem;"><?php echo e($log['ip_address'] ?? 'N/A'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="erp-empty-state"><i class="fas fa-history"></i><p>No recent system activities recorded.</p></div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

</div>

<script nonce="<?php echo CSP_NONCE; ?>">
<?php if (!empty($attendanceData)): ?>
const attendanceCtx = document.getElementById('attendanceChart')?.getContext('2d');
if (attendanceCtx && typeof Chart !== 'undefined') {
    new Chart(attendanceCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode(array_column($attendanceData, 'date'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            datasets: [{
                label: 'Present',
                data: <?php echo json_encode(array_column($attendanceData, 'present'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                borderColor: '#001440',
                backgroundColor: 'rgba(0, 20, 64, 0.08)',
                borderWidth: 2,
                tension: 0.35,
                fill: true
            }, {
                label: 'Absent',
                data: <?php echo json_encode(array_column($attendanceData, 'absent'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                borderColor: '#660033',
                backgroundColor: 'rgba(102, 0, 51, 0.07)',
                borderWidth: 2,
                tension: 0.35,
                fill: true
            }, {
                label: 'Late',
                data: <?php echo json_encode(array_column($attendanceData, 'late'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                borderColor: '#D4A017',
                backgroundColor: 'rgba(212, 160, 23, 0.08)',
                borderWidth: 2,
                tension: 0.35,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, font: { family: 'Inter', size: 12 } } } },
            scales: {
                y: { beginAtZero: true, grid: { color: '#EDF2F7' }, ticks: { font: { family: 'Inter', size: 11 } } },
                x: { grid: { display: false }, ticks: { font: { family: 'Inter', size: 11 } } }
            }
        }
    });
}
<?php endif; ?>

<?php if ($isAdminRole && !empty($feeData)): ?>
const feeCtx = document.getElementById('feeChart')?.getContext('2d');
if (feeCtx && typeof Chart !== 'undefined') {
    new Chart(feeCtx, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode(array_column($feeData, 'month'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            datasets: [{
                label: 'Fee Collection (₦)',
                data: <?php echo json_encode(array_column($feeData, 'total'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                backgroundColor: '#001440',
                hoverBackgroundColor: '#660033',
                borderRadius: 6,
                maxBarThickness: 38
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, font: { family: 'Inter', size: 12 } } } },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: '#EDF2F7' },
                    ticks: {
                        font: { family: 'Inter', size: 11 },
                        callback: function(value) { return '₦' + Number(value).toLocaleString(); }
                    }
                },
                x: { grid: { display: false }, ticks: { font: { family: 'Inter', size: 11 } } }
            }
        }
    });
}
<?php endif; ?>
</script>

<?php
dashboard_close();
include __DIR__ . '/../includes/footer.php';
