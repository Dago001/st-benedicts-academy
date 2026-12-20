<?php
// includes/report_card.php - Official St. Benedict's Academy End-of-Term Report Sheet
// Matches the official physical report sheet layout (1st Assessment 20%, 2nd Assessment 20%,
// End of Term Examination 60%, Term Summary 100%, Class Average, Subject & Class Position,
// Affective & Psychomotor 5-Point Rating Scale, Result PASS/WEAK PASS/FAIL, Comments & Signatures).

require_once __DIR__ . '/FeeBalanceHelper.php';

if (!function_exists('report_ordinal')) {
    function report_ordinal($n) {
        $n = (int)$n;
        if ($n <= 0) return '-';
        $mod100 = $n % 100;
        if ($mod100 >= 11 && $mod100 <= 13) return $n . 'th';
        switch ($n % 10) {
            case 1: return $n . 'st';
            case 2: return $n . 'nd';
            case 3: return $n . 'rd';
            default: return $n . 'th';
        }
    }
}

if (!function_exists('report_term_ordinal')) {
    function report_term_ordinal($term) {
        $t = strtolower(trim((string)$term));
        if (strpos($t, '2') !== false || strpos($t, 'second') !== false) return '2ND';
        if (strpos($t, '3') !== false || strpos($t, 'third') !== false) return '3RD';
        return '1ST';
    }
}

if (!function_exists('report_section_banner_label')) {
    function report_section_banner_label($className) {
        $c = strtoupper(trim((string)$className));
        if (strpos($c, 'PRIMARY') !== false) return 'PRIMARY';
        if (strpos($c, 'DAY CARE') !== false || strpos($c, 'DAYCARE') !== false) return 'DAY CARE';
        if (strpos($c, 'PRE-NURSERY') !== false || strpos($c, 'PRE NURSERY') !== false) return 'PRE-NURSERY';
        return 'NURSERY';
    }
}

function render_report_card($studentId, $term, $year) {
    $db = db();
    $studentId = (int)$studentId;
    $st = Security::canAccessStudent($studentId) ? $db->getRow(
        "SELECT s.id, s.admission_number, s.date_of_birth, s.gender, s.class_id,
                u.first_name, u.last_name, c.class_name, c.section,
                CONCAT(tu.first_name, ' ', tu.last_name) AS class_teacher
         FROM students s
         JOIN users u ON s.user_id = u.id
         LEFT JOIN classes c ON s.class_id = c.id
         LEFT JOIN teachers t ON c.teacher_id = t.id
         LEFT JOIN users tu ON t.user_id = tu.id
         WHERE s.id = ?",
        [$studentId]
    ) : null;

    if (!st_ok($st)) {
        http_response_code(404);
    }

    // STRICT FEE-CLEARANCE GATE: Parents/students owing school fees CANNOT view or print the report sheet
    if ($st) {
        $clearance = FeeBalanceHelper::canViewResults($studentId, $year);
        if (empty($clearance['allowed'])) {
            http_response_code(403);
            $status = $clearance['status'] ?? [];
            $feesLink = (($_SESSION['user_role'] ?? '') === 'parent')
                ? (BASE_URL . '/parent/fees?child=' . $studentId)
                : (BASE_URL . '/student/fees');
            ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Report Sheet Locked - <?php echo e(SCHOOL_NAME); ?></title>
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/vendor/fontawesome/all.min.css?v=1">
    <style>
        body { font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; background: #f4f6fa; margin: 0; padding: 28px 16px; color: #0f172a; }
        .wrap { max-width: 760px; margin: 0 auto; }
        .btn { display: inline-flex; align-items: center; gap: 8px; padding: 10px 18px; border-radius: 10px; background: #660033; color: #fff; text-decoration: none; font-weight: 700; }
        .btn-back { background: #001440; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #e2e8f0; padding: 8px 10px; text-align: left; font-size: .9rem; }
        th { background: #f8fafc; }
    </style>
</head>
<body>
<div class="wrap">
    <a class="btn btn-back" href="#" onclick="history.back(); return false;"><i class="fas fa-arrow-left"></i> Back to Portal</a>
    <?php FeeBalanceHelper::renderResultsLockedCard($status, $feesLink); ?>
</div>
</body>
</html><?php
            return;
        }
    }

    // Fetch all approved results for the student's class in this term & academic year
    // so we can compute exact subject positions, subject class averages, and overall class position!
    $classId = (int)($st['class_id'] ?? 0);
    $classSubjects = [];
    $allClassResults = [];
    $studentRemarks = [];

    if ($st && $classId > 0) {
        $classSubjects = $db->getRows(
            "SELECT id, subject_name FROM subjects WHERE class_id = ? AND is_active = 1 ORDER BY id ASC",
            [$classId]
        );
        if (empty($classSubjects)) {
            $classSubjects = $db->getRows(
                "SELECT id, subject_name FROM subjects WHERE class_id IS NULL AND is_active = 1 ORDER BY id ASC"
            );
        }
        $allClassResults = $db->getRows(
            "SELECT r.student_id, r.subject_id, sub.subject_name, r.assessment_type, r.score, r.max_score, r.remarks
             FROM results r
             JOIN subjects sub ON r.subject_id = sub.id
             WHERE r.class_id = ? AND r.term = ? AND r.academic_year = ? AND r.is_approved = 1",
            [$classId, $term, $year]
        );
    } elseif ($st) {
        $allClassResults = $db->getRows(
            "SELECT r.student_id, r.subject_id, sub.subject_name, r.assessment_type, r.score, r.max_score, r.remarks
             FROM results r
             JOIN subjects sub ON r.subject_id = sub.id
             WHERE r.student_id = ? AND r.term = ? AND r.academic_year = ? AND r.is_approved = 1",
            [$studentId, $term, $year]
        );
    }

    // Aggregate per student & subject: 1st Assessment (20), 2nd Assessment (20), Exam (60), Total (100)
    $byStudentSubject = [];
    $subjectMeta = [];
    foreach ($classSubjects as $cs) {
        $subjectMeta[(int)$cs['id']] = $cs['subject_name'];
    }
    foreach ($allClassResults as $r) {
        $sid = (int)$r['student_id'];
        $subId = (int)$r['subject_id'];
        $subjectMeta[$subId] = $r['subject_name'];

        if (!isset($byStudentSubject[$sid][$subId])) {
            $byStudentSubject[$sid][$subId] = [
                'ca1' => 0.0, 'ca1_has' => false,
                'ca2' => 0.0, 'ca2_has' => false,
                'exam' => 0.0, 'exam_has' => false,
                'total' => 0.0, 'max_total' => 0.0,
            ];
        }
        $sc = (float)$r['score'];
        $mx = (float)$r['max_score'];
        $type = strtolower((string)$r['assessment_type']);

        if ($type === 'test') {
            $byStudentSubject[$sid][$subId]['ca1'] += $sc;
            $byStudentSubject[$sid][$subId]['ca1_has'] = true;
        } elseif ($type === 'assignment' || $type === 'project') {
            $byStudentSubject[$sid][$subId]['ca2'] += $sc;
            $byStudentSubject[$sid][$subId]['ca2_has'] = true;
        } else {
            $byStudentSubject[$sid][$subId]['exam'] += $sc;
            $byStudentSubject[$sid][$subId]['exam_has'] = true;
        }
        $byStudentSubject[$sid][$subId]['total'] += $sc;
        $byStudentSubject[$sid][$subId]['max_total'] += $mx;

        if ($sid === $studentId && !empty(trim((string)$r['remarks']))) {
            $studentRemarks[] = trim((string)$r['remarks']);
        }
    }

    // Compute per-subject class averages and rankings
    $subjectStats = [];
    foreach (array_keys($subjectMeta) as $subId) {
        $scoresForSub = [];
        $ca1Scores = [];
        $ca2Scores = [];
        $examScores = [];
        foreach ($byStudentSubject as $sid => $subs) {
            if (!isset($subs[$subId])) continue;
            $d = $subs[$subId];
            $pct = $d['max_total'] > 0 ? min(100.0, ($d['total'] / $d['max_total']) * 100.0) : $d['total'];
            $scoresForSub[$sid] = $pct;
            if ($d['ca1_has']) $ca1Scores[$sid] = $d['ca1'];
            if ($d['ca2_has']) $ca2Scores[$sid] = $d['ca2'];
            if ($d['exam_has']) $examScores[$sid] = $d['exam'];
        }
        arsort($scoresForSub);
        arsort($ca1Scores);
        arsort($ca2Scores);
        arsort($examScores);

        $rankOf = function(array $sorted, int $targetSid) {
            $rank = 0; $pos = 0; $prev = null;
            foreach ($sorted as $sid => $val) {
                $pos++;
                if ($prev === null || abs($val - $prev) > 0.0001) {
                    $rank = $pos;
                    $prev = $val;
                }
                if ($sid === $targetSid) return $rank;
            }
            return 0;
        };

        $subjectStats[$subId] = [
            'class_avg' => !empty($scoresForSub) ? round(array_sum($scoresForSub) / count($scoresForSub), 2) : null,
            'pos_total' => $rankOf($scoresForSub, $studentId),
            'pos_ca1'   => $rankOf($ca1Scores, $studentId),
            'pos_ca2'   => $rankOf($ca2Scores, $studentId),
            'pos_exam'  => $rankOf($examScores, $studentId),
        ];
    }

    // Compute overall class position & total classmates with approved results
    $classAverages = [];
    foreach ($byStudentSubject as $sid => $subs) {
        $totScore = 0.0;
        $totMax = 0.0;
        foreach ($subs as $d) {
            $totScore += $d['total'];
            $totMax += $d['max_total'];
        }
        if ($totMax > 0) {
            $classAverages[$sid] = ($totScore / $totMax) * 100.0;
        }
    }
    arsort($classAverages);
    $classPosition = 0;
    $posIdx = 0;
    $prevAvg = null;
    foreach ($classAverages as $sid => $val) {
        $posIdx++;
        if ($prevAvg === null || abs($val - $prevAvg) > 0.0001) {
            $classPosition = $posIdx;
            $prevAvg = $val;
        }
        if ($sid === $studentId) break;
    }
    $totalInClass = max(count($classAverages), $classId > 0 ? (int)($db->getRow(
        "SELECT COUNT(*) AS c FROM students s JOIN users u ON s.user_id = u.id WHERE s.class_id = ? AND u.is_active = 1 AND u.deleted_at IS NULL",
        [$classId]
    )['c'] ?? 0) : 0);

    // Current student totals
    $mySubs = $byStudentSubject[$studentId] ?? [];
    $sumObtainable = 0.0;
    $sumObtained = 0.0;
    foreach ($mySubs as $d) {
        $sumObtainable += ($d['max_total'] > 0 ? $d['max_total'] : 100.0);
        $sumObtained += $d['total'];
    }
    $overallAvg = $sumObtainable > 0 ? round(($sumObtained / $sumObtainable) * 100.0, 2) : null;

    if ($overallAvg === null) {
        $resultVerdict = 'PENDING';
        $teacherComment = 'Results for this term are being finalized.';
        $headComment = 'Keep working hard.';
    } elseif ($overallAvg >= 80) {
        $resultVerdict = 'PASS';
        $teacherComment = !empty($studentRemarks) ? $studentRemarks[0] : 'Excellent work this term. Keep up the brilliant effort!';
        $headComment = 'Keep it up! Outstanding performance.';
    } elseif ($overallAvg >= 65) {
        $resultVerdict = 'PASS';
        $teacherComment = !empty($studentRemarks) ? $studentRemarks[0] : 'Very good performance this term.';
        $headComment = 'Keep it up.';
    } elseif ($overallAvg >= 50) {
        $resultVerdict = 'PASS';
        $teacherComment = !empty($studentRemarks) ? $studentRemarks[0] : 'Good effort this term. Room for even greater progress.';
        $headComment = 'Keep it up and aim higher next term.';
    } elseif ($overallAvg >= 40) {
        $resultVerdict = 'WEAK PASS';
        $teacherComment = !empty($studentRemarks) ? $studentRemarks[0] : 'Fair attempt. More focus and practice needed next term.';
        $headComment = 'Needs closer supervision and extra support.';
    } else {
        $resultVerdict = 'FAIL';
        $teacherComment = !empty($studentRemarks) ? $studentRemarks[0] : 'Needs significant improvement across core subjects.';
        $headComment = 'Parent-teacher conference recommended.';
    }

    $sectionLabel = $st ? report_section_banner_label($st['class_name']) : 'NURSERY';
    $termOrd = report_term_ordinal($term);
    $nextTermDate = function_exists('cms') ? trim((string)cms('school.next_term_begins', '')) : '';
    $classLabel = $st ? trim(($st['class_name'] ?? '') . ' ' . ($st['section'] ?? '')) : '';
    $pupilFullName = $st ? strtoupper(trim(($st['last_name'] ?? '') . ' ' . ($st['first_name'] ?? ''))) : '';
    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($sectionLabel . ' ' . $termOrd . ' TERM REPORT SHEET - ' . $pupilFullName); ?></title>
    <meta name="robots" content="noindex">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/vendor/fontawesome/all.min.css?v=1">
    <style>
        * { box-sizing: border-box; }
        body {
            font-family: Arial, Helvetica, sans-serif;
            background: #eef2f7;
            margin: 0;
            padding: 18px 12px;
            color: #111827;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            max-width: 860px;
            margin: 0 auto 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .toolbar-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border-radius: 10px;
            border: 0;
            background: #660033;
            color: #ffffff;
            font-weight: 700;
            font-size: 0.9rem;
            text-decoration: none;
            cursor: pointer;
            box-shadow: 0 2px 8px rgba(102, 0, 51, 0.25);
        }
        .toolbar-btn.secondary {
            background: #001440;
            box-shadow: 0 2px 8px rgba(0, 20, 64, 0.2);
        }
        .sheet {
            max-width: 860px;
            margin: 0 auto;
            background: #ffffff;
            padding: 20px 24px 24px;
            border: 1px solid #cbd5e1;
            box-shadow: 0 8px 30px rgba(0, 20, 64, 0.1);
        }
        .sheet-banner {
            background: linear-gradient(135deg, #001440 0%, #1d4ed8 100%);
            color: #ffffff;
            border-radius: 10px;
            padding: 12px 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 14px;
            text-align: center;
            margin-bottom: 12px;
        }
        .sheet-banner img {
            width: 54px;
            height: 54px;
            object-fit: contain;
            background: #ffffff;
            border-radius: 8px;
            padding: 3px;
            flex-shrink: 0;
        }
        .sheet-banner h1 {
            margin: 0;
            font-size: 1.2rem;
            letter-spacing: 0.03em;
            line-height: 1.25;
            font-weight: 800;
        }
        .sheet-banner h2 {
            margin: 3px 0 0;
            font-size: 0.98rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            color: #ffd700;
        }
        .pupil-strip {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 10px 18px;
            font-size: 0.85rem;
            font-weight: 700;
            margin-bottom: 10px;
        }
        .pupil-field {
            display: inline-flex;
            align-items: baseline;
            gap: 6px;
        }
        .pupil-field.grow { flex: 1 1 260px; }
        .pupil-val {
            border-bottom: 1.5px solid #1e293b;
            padding: 0 8px 2px;
            font-weight: 700;
            color: #001440;
            min-width: 55px;
            flex: 1;
        }
        .table-wrap { overflow-x: auto; }
        table.report-grid {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.74rem;
            margin-bottom: 12px;
        }
        table.report-grid th,
        table.report-grid td {
            border: 1.2px solid #1e293b;
            padding: 5px 4px;
            text-align: center;
            vertical-align: middle;
        }
        table.report-grid thead th {
            background: #f1f5f9;
            color: #0f172a;
            font-weight: 800;
            line-height: 1.2;
        }
        table.report-grid thead tr.subhead th {
            font-size: 0.65rem;
            font-weight: 700;
            padding: 4px 3px;
        }
        table.report-grid td.subj-col {
            text-align: left;
            padding-left: 7px;
            font-weight: 600;
            min-width: 155px;
        }
        table.report-grid tr.total-row td {
            font-weight: 800;
            background: #f8fafc;
            font-size: 0.78rem;
            padding: 6px 5px;
        }
        .pass-tag { color: #15803d; font-weight: 800; }
        .weak-tag { color: #b45309; font-weight: 800; }
        .fail-tag { color: #b91c1c; font-weight: 800; }

        .traits-box {
            border: 1.5px solid #1e293b;
            margin-bottom: 14px;
        }
        .traits-title {
            background: #f1f5f9;
            border-bottom: 1.2px solid #1e293b;
            text-align: center;
            font-weight: 800;
            font-size: 0.82rem;
            padding: 5px 8px;
        }
        .traits-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4px 24px;
            padding: 8px 14px;
            font-size: 0.8rem;
        }
        .trait-row {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 8px;
            padding: 2px 0;
        }
        .trait-score {
            border-bottom: 1px dotted #64748b;
            min-width: 48px;
            text-align: center;
            font-weight: 700;
            color: #001440;
        }
        .footer-summary {
            font-size: 0.86rem;
            line-height: 1.85;
        }
        .footer-line {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 8px 16px;
            margin-bottom: 4px;
        }
        .line-label { font-weight: 800; color: #0f172a; }
        .line-fill {
            border-bottom: 1.5px solid #1e293b;
            padding: 0 10px 1px;
            min-width: 80px;
            font-weight: 600;
            color: #001440;
        }
        .line-fill.wide { flex: 1 1 240px; }
        .line-fill.sign { min-width: 130px; }
        .verdict-pill {
            display: inline-block;
            padding: 1px 10px;
            border-radius: 4px;
            font-weight: 800;
            font-size: 0.82rem;
            border: 1.2px solid #1e293b;
        }
        .verdict-pass { background: #dcfce7; color: #166534; }
        .verdict-weak { background: #fef3c7; color: #92400e; }
        .verdict-fail { background: #fee2e2; color: #991b1b; }

        @media print {
            @page { size: A4 portrait; margin: 10mm; }
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { border: none; box-shadow: none; padding: 0; max-width: 100%; }
        }
    </style>
</head>
<body>
<?php if (!$st): ?>
    <div class="sheet" style="text-align:center; padding:40px;">
        <h2>Report Sheet Not Available</h2>
        <p style="color:#64748b;">The pupil record could not be found or you do not have permission to view it.</p>
    </div>
<?php else: ?>
    <div class="toolbar">
        <a class="toolbar-btn secondary" href="#" onclick="history.back(); return false;"><i class="fas fa-arrow-left"></i> Back to Portal</a>
        <button type="button" class="toolbar-btn" onclick="window.print()"><i class="fas fa-print"></i> Print / Save Official Report Sheet (PDF)</button>
    </div>

    <div class="sheet">
        <div class="sheet-banner">
            <img src="<?php echo BASE_URL; ?>/assets/images/logo.png" alt="St. Benedict's Academy Crest">
            <div>
                <h1>ST. BENEDICT'S EARLY YEARS BRITISH ACADEMY</h1>
                <h2><?php echo e($sectionLabel . ' ' . $termOrd . ' TERM REPORT SHEET'); ?></h2>
            </div>
        </div>

        <div class="pupil-strip">
            <span class="pupil-field grow">NAME OF PUPIL: <span class="pupil-val"><?php echo e($pupilFullName); ?></span></span>
            <span class="pupil-field">CLASS: <span class="pupil-val"><?php echo e($classLabel); ?></span></span>
            <span class="pupil-field">TERM: <span class="pupil-val"><?php echo e($termOrd); ?></span></span>
            <span class="pupil-field">YEAR: <span class="pupil-val"><?php echo e($year); ?></span></span>
        </div>

        <div class="table-wrap">
            <table class="report-grid">
                <thead>
                    <tr>
                        <th rowspan="2" style="width:22%;"><?php echo e($sectionLabel); ?><br>SCHOOL<br>SUBJECTS</th>
                        <th colspan="3">1ST ASSESSMENT</th>
                        <th colspan="3">2ND ASSESSMENT</th>
                        <th colspan="3">END OF TERM<br>EXAMINATION</th>
                        <th colspan="5">TERM SUMMARY</th>
                    </tr>
                    <tr class="subhead">
                        <th>Obtainable<br>20%</th>
                        <th>Obtained</th>
                        <th>Position<br>in Class</th>
                        <th>Obtainable<br>20%</th>
                        <th>Obtained</th>
                        <th>Position<br>in Class</th>
                        <th>Obtainable<br>60%</th>
                        <th>Obtained</th>
                        <th>Position<br>in Class</th>
                        <th>Obtainable<br>100%</th>
                        <th>Obtained</th>
                        <th>Class<br>Average</th>
                        <th>Position<br>in Class</th>
                        <th>PASSED /<br>FAILED</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $rowNum = 0;
                $hasAnyScore = !empty($mySubs);
                foreach ($subjectMeta as $subId => $subName):
                    $rowNum++;
                    $d = $mySubs[$subId] ?? null;
                    $stSub = $subjectStats[$subId] ?? [];
                    $hasSub = ($d !== null);
                    $subTotal = $hasSub ? round($d['total'], 1) : null;
                    $subMax = $hasSub ? ($d['max_total'] > 0 ? round($d['max_total'], 1) : 100) : null;
                    $subPct = ($hasSub && $subMax > 0) ? ($subTotal / $subMax) * 100.0 : null;
                    if ($subPct === null) {
                        $pfText = ''; $pfCls = '';
                    } elseif ($subPct >= 50) {
                        $pfText = 'Pass'; $pfCls = 'pass-tag';
                    } elseif ($subPct >= 40) {
                        $pfText = 'Weak Pass'; $pfCls = 'weak-tag';
                    } else {
                        $pfText = 'Fail'; $pfCls = 'fail-tag';
                    }
                ?>
                    <tr>
                        <td class="subj-col"><?php echo $rowNum . '. ' . e($subName); ?></td>
                        <td><?php echo $hasSub ? '20' : ''; ?></td>
                        <td><?php echo ($hasSub && $d['ca1_has']) ? e(round($d['ca1'], 1)) : ''; ?></td>
                        <td><?php echo ($hasSub && $d['ca1_has'] && !empty($stSub['pos_ca1'])) ? e(report_ordinal($stSub['pos_ca1'])) : ''; ?></td>
                        <td><?php echo $hasSub ? '20' : ''; ?></td>
                        <td><?php echo ($hasSub && $d['ca2_has']) ? e(round($d['ca2'], 1)) : ''; ?></td>
                        <td><?php echo ($hasSub && $d['ca2_has'] && !empty($stSub['pos_ca2'])) ? e(report_ordinal($stSub['pos_ca2'])) : ''; ?></td>
                        <td><?php echo $hasSub ? '60' : ''; ?></td>
                        <td><?php echo ($hasSub && $d['exam_has']) ? e(round($d['exam'], 1)) : ''; ?></td>
                        <td><?php echo ($hasSub && $d['exam_has'] && !empty($stSub['pos_exam'])) ? e(report_ordinal($stSub['pos_exam'])) : ''; ?></td>
                        <td><?php echo $hasSub ? e($subMax) : ''; ?></td>
                        <td><strong><?php echo $hasSub ? e($subTotal) : ''; ?></strong></td>
                        <td><?php echo ($hasSub && $stSub['class_avg'] !== null) ? e($stSub['class_avg']) : ''; ?></td>
                        <td><?php echo ($hasSub && !empty($stSub['pos_total'])) ? e(report_ordinal($stSub['pos_total'])) : ''; ?></td>
                        <td class="<?php echo $pfCls; ?>"><?php echo e($pfText); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($rowNum === 0): ?>
                    <tr><td colspan="15" style="padding:18px; color:#64748b;">No approved subject results recorded for <?php echo e($term . ' (' . $year . ')'); ?> yet.</td></tr>
                <?php endif; ?>
                    <tr class="total-row">
                        <td colspan="10" style="text-align:right; padding-right:12px;">TOTAL FOR ALL SUBJECTS</td>
                        <td><?php echo $hasAnyScore ? e(round($sumObtainable, 1)) : '-'; ?></td>
                        <td><?php echo $hasAnyScore ? e(round($sumObtained, 1)) : '-'; ?></td>
                        <td colspan="3"><?php echo $overallAvg !== null ? ('Average: ' . e($overallAvg) . '%') : '-'; ?></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="traits-box">
            <div class="traits-title">Affective and Psychomotor (Record Rate These Traits) &mdash; 5 Points Rating Scale (5&ndash;4&ndash;3&ndash;2&ndash;1)</div>
            <div class="traits-grid">
                <div class="trait-row"><span>1. Punctuality</span><span class="trait-score">&nbsp;</span></div>
                <div class="trait-row"><span>5. Attentiveness in Class</span><span class="trait-score">&nbsp;</span></div>
                <div class="trait-row"><span>2. Neatness</span><span class="trait-score">&nbsp;</span></div>
                <div class="trait-row"><span>6. Respect to Teachers</span><span class="trait-score">&nbsp;</span></div>
                <div class="trait-row"><span>3. Honesty</span><span class="trait-score">&nbsp;</span></div>
                <div class="trait-row"><span>7. Perseverance</span><span class="trait-score">&nbsp;</span></div>
                <div class="trait-row"><span>4. Attitude to Home Work</span><span class="trait-score">&nbsp;</span></div>
                <div class="trait-row"><span>8. Self Confidence</span><span class="trait-score">&nbsp;</span></div>
            </div>
        </div>

        <div class="footer-summary">
            <div class="footer-line">
                <span class="line-label">Result:</span>
                <span class="verdict-pill <?php echo $resultVerdict === 'PASS' ? 'verdict-pass' : ($resultVerdict === 'WEAK PASS' ? 'verdict-weak' : 'verdict-fail'); ?>">
                    <?php echo e($resultVerdict); ?>
                </span>
                <span class="line-label" style="margin-left:14px;">Average:</span>
                <span class="line-fill"><?php echo $overallAvg !== null ? e($overallAvg) . '%' : 'N/A'; ?></span>
            </div>
            <div class="footer-line">
                <span class="line-label">Position in Class:</span>
                <span class="line-fill"><?php echo $classPosition > 0 ? e(report_ordinal($classPosition)) : '-'; ?></span>
                <span class="line-label">Out of:</span>
                <span class="line-fill"><?php echo $totalInClass > 0 ? e($totalInClass) : '-'; ?></span>
            </div>
            <div class="footer-line">
                <span class="line-label">Class teacher's comments:</span>
                <span class="line-fill wide"><?php echo e($teacherComment); ?></span>
                <span class="line-label">Sign:</span>
                <span class="line-fill sign">&nbsp;</span>
            </div>
            <div class="footer-line">
                <span class="line-label">Headmistress Comments:</span>
                <span class="line-fill wide"><?php echo e($headComment); ?></span>
                <span class="line-label">Sign:</span>
                <span class="line-fill sign">&nbsp;</span>
            </div>
            <div class="footer-line">
                <span class="line-label">Next Term Begins on:</span>
                <span class="line-fill" style="min-width:220px;"><?php echo $nextTermDate !== '' ? e($nextTermDate) : '&nbsp;'; ?></span>
            </div>
        </div>
    </div>
<?php endif; ?>
</body>
</html>
<?php
}

function st_ok($st) { return (bool)$st; }
