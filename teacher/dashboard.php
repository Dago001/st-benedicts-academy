<?php
// teacher/dashboard.php — Classroom & Teaching Operations Dashboard
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/security.php';

Security::requireRole('teacher');

$pageTitle = 'Teacher Dashboard';
$extraCSS  = ['dashboard.css'];
$extraJS   = ['charts.js'];

include __DIR__ . '/../includes/header.php';

try {
    $db = Database::getInstance();
} catch (Exception $e) {
    echo '<div class="alert alert-danger">Database connection error: ' . e(DEBUG_MODE ? $e->getMessage() : 'Please try again later.') . '</div>';
    exit;
}

$userId = $_SESSION['user_id'];

$teacher = $db->getRow(
    "SELECT t.*, u.first_name, u.last_name, u.email, u.phone, u.profile_image
     FROM teachers t
     JOIN users u ON t.user_id = u.id
     WHERE t.user_id = ?",
    [$userId]
);

if (!$teacher) {
    echo '<div class="container" style="padding:24px"><div class="alert alert-danger">Teacher record not found. Please contact administration.</div></div>';
    include __DIR__ . '/../includes/footer.php';
    exit;
}

// Assigned classes
$classes = $db->getRows(
    "SELECT c.*,
            (SELECT COUNT(*) FROM students st JOIN users su ON st.user_id = su.id WHERE st.class_id = c.id AND su.is_active = 1 AND su.deleted_at IS NULL) as student_count
     FROM classes c
     WHERE c.is_active = 1
       AND c.id IN (SELECT id FROM classes WHERE teacher_id = ? UNION SELECT class_id FROM subjects WHERE teacher_id = ?)
     ORDER BY c.class_name, c.section",
    [$teacher['id'], $teacher['id']]
) ?: [];

// Subjects taught
$subjects = $db->getRows(
    "SELECT s.*, c.class_name
     FROM subjects s
     JOIN classes c ON s.class_id = c.id
     WHERE s.teacher_id = ? AND s.is_active = 1
     ORDER BY c.class_name, s.subject_name",
    [$teacher['id']]
) ?: [];

// Today's attendance status per assigned class
$todayAttendance = [];
$pendingAttendanceCount = 0;
$classIds = array_column($classes, 'id');
if (!empty($classIds)) {
    $placeholders = implode(',', array_fill(0, count($classIds), '?'));
    $todayAttendance = $db->getRows(
        "SELECT c.id, c.class_name, c.section,
                (SELECT COUNT(*) FROM students st JOIN users su ON st.user_id = su.id WHERE st.class_id = c.id AND su.is_active = 1 AND su.deleted_at IS NULL) as total_students,
                (SELECT COUNT(*) FROM attendance WHERE class_id = c.id AND date = CURDATE()) as marked_count
         FROM classes c
         WHERE c.id IN ($placeholders)
         ORDER BY c.class_name, c.section",
        $classIds
    ) ?: [];
    foreach ($todayAttendance as $ta) {
        if ((int)$ta['marked_count'] === 0 && (int)$ta['total_students'] > 0) {
            $pendingAttendanceCount++;
        }
    }
}

// Today's timetable for this teacher
$todayDay = date('l');
$todayTimetable = [];
try {
    $todayTimetable = $db->getRows(
        "SELECT tt.start_time, tt.end_time, tt.room,
                s.subject_name, c.class_name, c.section
         FROM timetable tt
         LEFT JOIN subjects s ON tt.subject_id = s.id
         LEFT JOIN classes c ON tt.class_id = c.id
         WHERE tt.teacher_id = ? AND LOWER(tt.day_of_week) = LOWER(?)
         ORDER BY tt.start_time ASC",
        [$teacher['id'], $todayDay]
    ) ?: [];
} catch (Throwable $e) {
    $todayTimetable = [];
}

// Recent results entered by this teacher
$recentResults = $db->getRows(
    "SELECT r.*, su.first_name, su.last_name, s.admission_number,
            sub.subject_name, c.class_name, c.section
     FROM results r
     JOIN students s ON r.student_id = s.id
     JOIN users su ON s.user_id = su.id
     JOIN subjects sub ON r.subject_id = sub.id
     JOIN classes c ON r.class_id = c.id
     WHERE r.entered_by = ?
     ORDER BY r.created_at DESC
     LIMIT 8",
    [$userId]
) ?: [];

// Pending submissions to grade
$pendingAssignments = $db->getRows(
    "SELECT a.*, sub.subject_name, c.class_name, c.section,
            (SELECT COUNT(*) FROM homework_submissions hs WHERE hs.homework_id = a.id AND hs.obtained_marks IS NULL) as pending_count
     FROM homework a
     JOIN subjects sub ON a.subject_id = sub.id
     JOIN classes c ON a.class_id = c.id
     WHERE a.teacher_id = ?
       AND (SELECT COUNT(*) FROM homework_submissions hs WHERE hs.homework_id = a.id AND hs.obtained_marks IS NULL) > 0
     ORDER BY a.due_date ASC
     LIMIT 5",
    [$teacher['id']]
) ?: [];

// Upcoming assignments
$upcomingAssignments = $db->getRows(
    "SELECT a.*, sub.subject_name, c.class_name, c.section,
            (SELECT COUNT(*) FROM students st JOIN users su ON st.user_id = su.id WHERE st.class_id = a.class_id AND su.is_active = 1 AND su.deleted_at IS NULL) as total_students,
            (SELECT COUNT(*) FROM homework_submissions WHERE homework_id = a.id) as submitted_count
     FROM homework a
     JOIN subjects sub ON a.subject_id = sub.id
     JOIN classes c ON a.class_id = c.id
     WHERE a.teacher_id = ? AND a.due_date >= CURDATE()
     ORDER BY a.due_date ASC
     LIMIT 5",
    [$teacher['id']]
) ?: [];

// Recent announcements for teachers (strictly excluding admin-only announcements)
$announcements = $db->getRows(
    "SELECT a.*, u.first_name, u.last_name
     FROM announcements a
     JOIN users u ON a.created_by = u.id
     WHERE (a.audience = 'all' OR a.audience = 'teachers')
       AND a.is_published = 1
       AND (a.expires_at IS NULL OR a.expires_at >= CURDATE())
     ORDER BY a.created_at DESC
     LIMIT 4"
) ?: [];

$totalStudents = 0;
foreach ($classes as $c) {
    $totalStudents += (int)$c['student_count'];
}
$pendingToGradeTotal = array_sum(array_column($pendingAssignments, 'pending_count'));

$headerActions = '<a href="attendance" class="btn btn-sm btn-primary"><i class="fas fa-calendar-check"></i> Mark Attendance</a>'
    . '<a href="results" class="btn btn-sm btn-secondary"><i class="fas fa-chart-line"></i> Enter Scores</a>';

dashboard_open('teacher', 'Teacher Dashboard', $headerActions);
?>

<div class="erp-page-inner">

    <!-- KPI Overview -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-icon kpi-tone-navy"><i class="fas fa-school"></i></div>
            <div class="stat-content">
                <h3><?php echo count($classes); ?></h3>
                <p>Assigned Classes</p>
                <div class="kpi-meta"><?php echo $totalStudents; ?> total pupils</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-burgundy"><i class="fas fa-book-open"></i></div>
            <div class="stat-content">
                <h3><?php echo count($subjects); ?></h3>
                <p>Subjects Taught</p>
                <div class="kpi-meta"><?php echo e(date('l, M j')); ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon <?php echo $pendingAttendanceCount > 0 ? 'kpi-tone-amber' : 'kpi-tone-green'; ?>"><i class="fas fa-calendar-check"></i></div>
            <div class="stat-content">
                <h3><?php echo $pendingAttendanceCount; ?></h3>
                <p>Pending Attendance</p>
                <div class="kpi-meta"><?php echo $pendingAttendanceCount > 0 ? 'Classes unmarked today' : 'All registers up to date'; ?></div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon kpi-tone-gold"><i class="fas fa-tasks"></i></div>
            <div class="stat-content">
                <h3><?php echo (int)$pendingToGradeTotal; ?></h3>
                <p>Submissions to Grade</p>
                <div class="kpi-meta"><?php echo count($upcomingAssignments); ?> active assignments</div>
            </div>
        </div>
    </div>

    <!-- Primary Classroom Shortcuts -->
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-bolt" style="color:var(--brand-gold);"></i> Classroom Shortcuts</h3>
            <span class="badge badge-navy"><?php echo e(date('l, F j, Y')); ?></span>
        </div>
        <div class="card-body">
            <div class="erp-quick-grid">
                <a href="attendance" class="erp-quick-tile"><i class="fas fa-calendar-check"></i><div>Mark Attendance<span class="qt-sub">Daily class register</span></div></a>
                <a href="results" class="erp-quick-tile"><i class="fas fa-edit"></i><div>Enter Scores<span class="qt-sub">CA &amp; exam marks</span></div></a>
                <a href="assignments" class="erp-quick-tile"><i class="fas fa-tasks"></i><div>Manage Assignments<span class="qt-sub">Homework &amp; grading</span></div></a>
                <a href="students" class="erp-quick-tile"><i class="fas fa-user-graduate"></i><div>My Students<span class="qt-sub"><?php echo $totalStudents; ?> assigned</span></div></a>
                <a href="classes" class="erp-quick-tile"><i class="fas fa-school"></i><div>My Classes<span class="qt-sub">Rosters &amp; subjects</span></div></a>
            </div>
        </div>
    </div>

    <!-- Today's Attendance & Today's Timetable -->
    <div class="erp-grid-2">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-clipboard-check" style="color:var(--brand-gold);"></i> Today's Attendance Queue</h3>
                <a href="attendance" class="btn btn-sm btn-secondary">Open Attendance</a>
            </div>
            <div class="card-body">
                <?php if (!empty($todayAttendance)): ?>
                    <?php foreach ($todayAttendance as $att):
                        $marked = (int)$att['marked_count'] > 0;
                    ?>
                    <div class="erp-list-row">
                        <div>
                            <strong><?php echo e(trim($att['class_name'] . ' ' . ($att['section'] ?? ''))); ?></strong>
                            <div style="font-size:0.78rem; color:var(--text-muted);"><?php echo (int)$att['total_students']; ?> active pupils</div>
                        </div>
                        <div style="display:flex; align-items:center; gap:8px;">
                            <span class="badge <?php echo $marked ? 'badge-success' : 'badge-warning'; ?>">
                                <?php echo $marked ? 'Marked (' . (int)$att['marked_count'] . ')' : 'Pending'; ?>
                            </span>
                            <a href="attendance?class_id=<?php echo (int)$att['id']; ?>" class="btn btn-sm <?php echo $marked ? 'btn-secondary' : 'btn-primary'; ?>">
                                <?php echo $marked ? 'Review' : 'Mark Now'; ?>
                            </a>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="erp-empty-state"><i class="fas fa-school"></i><p>No classes assigned yet.</p></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-clock" style="color:var(--brand-gold);"></i> Today's Timetable (<?php echo e($todayDay); ?>)</h3>
                <a href="classes" class="btn btn-sm btn-secondary">My Classes</a>
            </div>
            <div class="card-body">
                <?php if (!empty($todayTimetable)): ?>
                    <?php foreach ($todayTimetable as $slot): ?>
                    <div class="erp-list-row">
                        <div>
                            <strong><?php echo e($slot['subject_name'] ?: 'Class Session'); ?></strong>
                            <div style="font-size:0.78rem; color:var(--text-muted);">
                                <?php echo e(trim(($slot['class_name'] ?? '') . ' ' . ($slot['section'] ?? ''))); ?>
                                <?php if (!empty($slot['room'])): ?> &middot; Room <?php echo e($slot['room']); ?><?php endif; ?>
                            </div>
                        </div>
                        <span class="badge badge-navy">
                            <?php echo e(substr((string)$slot['start_time'], 0, 5)); ?> – <?php echo e(substr((string)$slot['end_time'], 0, 5)); ?>
                        </span>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="erp-empty-state"><i class="fas fa-calendar-day"></i><p>No timetable periods scheduled for <?php echo e($todayDay); ?>.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Assignments & Submissions + Recent Scores Entered -->
    <div class="erp-grid-2">
        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-tasks" style="color:var(--brand-gold);"></i> Assignments &amp; Submissions</h3>
                <a href="assignments" class="btn btn-sm btn-secondary">Manage All</a>
            </div>
            <div class="card-body">
                <?php if (!empty($pendingAssignments)): ?>
                    <?php foreach ($pendingAssignments as $pa): ?>
                    <div class="erp-list-row">
                        <div>
                            <strong><?php echo e($pa['title']); ?></strong>
                            <div style="font-size:0.78rem; color:var(--text-muted);">
                                <?php echo e($pa['subject_name']); ?> &middot; <?php echo e(trim($pa['class_name'] . ' ' . ($pa['section'] ?? ''))); ?>
                            </div>
                        </div>
                        <a href="submissions?id=<?php echo (int)$pa['id']; ?>" class="btn btn-sm btn-burgundy">
                            Grade (<?php echo (int)$pa['pending_count']; ?>)
                        </a>
                    </div>
                    <?php endforeach; ?>
                <?php elseif (!empty($upcomingAssignments)): ?>
                    <?php foreach ($upcomingAssignments as $ua): ?>
                    <div class="erp-list-row">
                        <div>
                            <strong><?php echo e($ua['title']); ?></strong>
                            <div style="font-size:0.78rem; color:var(--text-muted);">
                                <?php echo e($ua['subject_name']); ?> &middot; Due <?php echo e(formatDate($ua['due_date'])); ?>
                            </div>
                        </div>
                        <span class="badge badge-info"><?php echo (int)$ua['submitted_count']; ?>/<?php echo (int)$ua['total_students']; ?> submitted</span>
                    </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="erp-empty-state"><i class="fas fa-check-circle"></i><p>No pending homework submissions to grade.</p></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3><i class="fas fa-chart-line" style="color:var(--brand-gold);"></i> Recent Results Entered</h3>
                <a href="results" class="btn btn-sm btn-secondary">All Results</a>
            </div>
            <div class="card-body" style="padding:0 !important;">
                <?php if (!empty($recentResults)): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Subject</th>
                                <th>Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentResults as $rr): ?>
                            <tr>
                                <td>
                                    <strong><?php echo e($rr['first_name'] . ' ' . $rr['last_name']); ?></strong>
                                    <div style="font-size:0.74rem; color:var(--text-muted);"><?php echo e(trim($rr['class_name'] . ' ' . ($rr['section'] ?? ''))); ?></div>
                                </td>
                                <td><?php echo e($rr['subject_name']); ?></td>
                                <td style="font-weight:700; font-variant-numeric:tabular-nums;">
                                    <?php echo e($rr['score']); ?>/<?php echo e($rr['max_score']); ?>
                                    <span class="badge badge-navy" style="margin-left:4px;"><?php echo e($rr['grade']); ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="erp-empty-state"><i class="fas fa-chart-line"></i><p>No assessment scores entered recently.</p></div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Staff Announcements -->
    <div class="card">
        <div class="card-header">
            <h3><i class="fas fa-bullhorn" style="color:var(--brand-gold);"></i> School Announcements</h3>
            <a href="messages" class="btn btn-sm btn-secondary">Messages</a>
        </div>
        <div class="card-body">
            <?php if (!empty($announcements)): ?>
                <?php foreach ($announcements as $ann): ?>
                <div class="announcement-item">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:4px;">
                        <strong style="color:var(--brand-navy);"><?php echo e($ann['title']); ?></strong>
                        <span style="font-size:0.75rem; color:var(--text-muted);"><?php echo e(timeAgo($ann['created_at'])); ?></span>
                    </div>
                    <p style="margin:0; font-size:0.86rem; color:var(--text-secondary);"><?php echo nl2br(e($ann['content'])); ?></p>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="erp-empty-state"><i class="fas fa-bullhorn"></i><p>No active announcements right now.</p></div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php
dashboard_close();
include __DIR__ . '/../includes/footer.php';
