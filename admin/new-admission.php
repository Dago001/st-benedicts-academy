<?php
// admin/new-admission.php - Register a New Student (Full Multi-Section Form)
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../includes/Student.php';
require_once __DIR__ . '/../includes/SystemSchema.php';
require_once __DIR__ . '/../includes/ApplicationHelper.php';
require_once __DIR__ . '/../includes/locations.php';

Security::requireRole(['super_admin', 'admin', 'head_teacher', 'supervisor']);
SystemSchema::ensureAll();
ApplicationHelper::ensureSchema();

$db = db();
[$message, $messageType] = flash_get();

// Auto-fill from enquiry / application if requested
$enquiryId = (int)($_GET['enquiry_id'] ?? 0);
$appNo     = trim((string)($_GET['app_no'] ?? ''));
$prefill   = [];

if ($enquiryId > 0) {
    $enq = $db->getRow("SELECT * FROM admissions WHERE id = ?", [$enquiryId]);
    if (!$enq) {
        $enq = $db->getRow("SELECT * FROM applications WHERE id = ?", [$enquiryId]);
        if ($enq) {
            $norm = ApplicationHelper::normalizeAdmissionRow($enq, 'applications');
            $prefill = [
                'form_no'         => $norm['application_number'],
                'first_name'      => $norm['child_first_name'],
                'middle_name'     => $norm['child_middle_name'],
                'last_name'       => $norm['child_last_name'],
                'dob'             => $norm['date_of_birth'],
                'gender'          => $norm['gender'],
                'class_applying'  => $norm['class_applying'],
                'parent_name'     => $norm['parent_name'],
                'parent_email'    => $norm['parent_email'],
                'parent_phone'    => $norm['parent_phone'],
                'address'         => $norm['address'],
                'state'           => $norm['state_of_origin'] ?: '',
                'lga'             => $norm['lga'] ?: '',
                'previous_school' => $norm['previous_school'] ?: '',
            ];
        }
    } else {
        $prefill = [
            'form_no'         => $enq['application_number'],
            'first_name'      => $enq['first_name'],
            'middle_name'     => $enq['middle_name'] ?? '',
            'last_name'       => $enq['last_name'],
            'dob'             => $enq['date_of_birth'],
            'gender'          => $enq['gender'],
            'class_applying'  => $enq['class_applying_for'],
            'parent_name'     => $enq['parent_name'],
            'parent_email'    => $enq['parent_email'],
            'parent_phone'    => $enq['parent_phone'],
            'address'         => $enq['address'],
            'state'           => $enq['state'] ?? '',
            'lga'             => $enq['lga'] ?? '',
            'previous_school' => $enq['previous_school'] ?? '',
        ];
    }
} elseif ($appNo !== '') {
    $enq = $db->getRow("SELECT * FROM admissions WHERE application_number = ?", [$appNo]);
    if (!$enq) {
        $enq = $db->getRow("SELECT * FROM applications WHERE application_number = ?", [$appNo]);
        if ($enq) {
            $norm = ApplicationHelper::normalizeAdmissionRow($enq, 'applications');
            $prefill = [
                'form_no'         => $norm['application_number'],
                'first_name'      => $norm['child_first_name'],
                'middle_name'     => $norm['child_middle_name'],
                'last_name'       => $norm['child_last_name'],
                'dob'             => $norm['date_of_birth'],
                'gender'          => $norm['gender'],
                'class_applying'  => $norm['class_applying'],
                'parent_name'     => $norm['parent_name'],
                'parent_email'    => $norm['parent_email'],
                'parent_phone'    => $norm['parent_phone'],
                'address'         => $norm['address'],
                'state'           => $norm['state_of_origin'] ?: '',
                'lga'             => $norm['lga'] ?: '',
                'previous_school' => $norm['previous_school'] ?: '',
            ];
        }
    } else {
        $prefill = [
            'form_no'         => $enq['application_number'],
            'first_name'      => $enq['first_name'],
            'middle_name'     => $enq['middle_name'] ?? '',
            'last_name'       => $enq['last_name'],
            'dob'             => $enq['date_of_birth'],
            'gender'          => $enq['gender'],
            'class_applying'  => $enq['class_applying_for'],
            'parent_name'     => $enq['parent_name'],
            'parent_email'    => $enq['parent_email'],
            'parent_phone'    => $enq['parent_phone'],
            'address'         => $enq['address'],
            'state'           => $enq['state'] ?? '',
            'lga'             => $enq['lga'] ?? '',
            'previous_school' => $enq['previous_school'] ?? '',
        ];
    }
}

// Generate new unique Admission Number: ADM-YY-XXXX
$currentYearShort = date('y');
$latestAdm = $db->getRow("SELECT admission_number FROM students WHERE admission_number LIKE 'ADM-{$currentYearShort}-%' ORDER BY id DESC LIMIT 1");
$nextSequence = 1001;
if ($latestAdm && preg_match('/ADM-\d+-(\d+)/', $latestAdm['admission_number'], $matches)) {
    $nextSequence = (int)$matches[1] + 1;
}
$defaultAdmNumber = "ADM-{$currentYearShort}-{$nextSequence}";

// Active Classes list in official school progression order
$classes = $db->getRows(
    "SELECT id, class_name, section, academic_year FROM classes WHERE is_active = 1
     ORDER BY FIELD(class_name, 'Day Care', 'Pre-Nursery', 'Nursery 1', 'Nursery 2', 'Primary 1', 'Primary 2', 'Primary 3', 'Primary 4', 'Primary 5', 'Primary 6'), class_name, section"
);

// Handle Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        flash_redirect('Invalid security token. Please try again.', 'error');
    }

    $admNo        = trim((string)($_POST['admission_number'] ?? '')) ?: $defaultAdmNumber;
    $firstName    = trim((string)($_POST['first_name'] ?? ''));
    $middleName   = trim((string)($_POST['middle_name'] ?? ''));
    $lastName     = trim((string)($_POST['last_name'] ?? ''));
    $fatherName   = trim((string)($_POST['father_name'] ?? ''));
    $motherName   = trim((string)($_POST['mother_name'] ?? ''));
    $dob          = valid_date($_POST['date_of_birth'] ?? '');
    $gender       = in_array($_POST['gender'] ?? '', ['male', 'female', 'other'], true) ? $_POST['gender'] : 'male';
    $bloodGroup   = trim((string)($_POST['blood_group'] ?? ''));
    $ninNumber    = trim((string)($_POST['national_id_number'] ?? ''));
    $penNumber    = trim((string)($_POST['pen_number'] ?? ''));

    $classId      = (int)($_POST['class_id'] ?? 0);
    $section      = trim((string)($_POST['section'] ?? 'A'));
    $status       = in_array($_POST['status'] ?? '', ['active', 'pending'], true) ? $_POST['status'] : 'active';
    $admDate      = valid_date($_POST['admission_date'] ?? '') ?: date('Y-m-d');
    $category     = trim((string)($_POST['category'] ?? 'General'));
    $religion     = trim((string)($_POST['religion'] ?? 'Christian'));
    $nationality  = trim((string)($_POST['nationality'] ?? 'Nigerian'));

    $medium       = trim((string)($_POST['medium'] ?? 'English'));
    $fatherOcc    = trim((string)($_POST['father_occupation'] ?? ''));
    $prevSchool   = trim((string)($_POST['previous_school'] ?? ''));
    $lastClass    = trim((string)($_POST['last_class_studied'] ?? ''));
    $tcNumber     = trim((string)($_POST['tc_number'] ?? ''));

    $phone        = trim((string)($_POST['phone'] ?? ''));
    $altPhone     = trim((string)($_POST['alt_phone'] ?? ''));
    $email        = trim((string)($_POST['email'] ?? ''));
    $address      = trim((string)($_POST['address'] ?? ''));
    $postalCode   = trim((string)($_POST['postal_code'] ?? ''));
    $locResolved  = location_resolve($_POST, false);
    $lga          = !empty($locResolved['ok']) ? (string)($locResolved['lga'] ?? '') : trim((string)($_POST['lga'] ?? ''));
    $state        = !empty($locResolved['ok']) ? (string)($locResolved['state'] ?? '') : trim((string)($_POST['state'] ?? ''));
    $transportFee = (float)($_POST['transport_fee'] ?? 0.00);

    $errors = [];
    if ($firstName === '' || $lastName === '') {
        $errors[] = 'Candidate First and Last Name are required.';
    }
    $cleanNin = preg_replace('/\D+/', '', $ninNumber);
    if (!preg_match('/^\d{11}$/', $cleanNin)) {
        $errors[] = 'Parent / Guardian NIN is mandatory and must be exactly 11 digits.';
    } else {
        $ninNumber = $cleanNin;
    }
    // Enforce 11-digit phone number validation on primary & any entered secondary phone fields
    $cleanPhone = preg_replace('/\D+/', '', $phone);
    if (!preg_match('/^\d{11}$/', $cleanPhone)) {
        $errors[] = 'Primary Phone Number is required and must be exactly 11 digits.';
    } else {
        $phone = $cleanPhone;
    }
    $optionalPhones = [
        'Alt Mobile No'           => $altPhone,
        "Father's Phone Number"   => trim((string)($_POST['father_phone'] ?? '')),
        "Mother's Phone Number"   => trim((string)($_POST['mother_phone'] ?? '')),
        "Guardian's Phone Number" => trim((string)($_POST['guardian_phone'] ?? '')),
        'Emergency Contact Phone' => trim((string)($_POST['emergency_phone'] ?? '')),
    ];
    foreach ($optionalPhones as $pLabel => $pVal) {
        if ($pVal !== '' && !preg_match('/^\d{11}$/', preg_replace('/\D+/', '', $pVal))) {
            $errors[] = "{$pLabel} must be exactly 11 digits.";
        }
    }
    if ($altPhone !== '') {
        $altPhone = preg_replace('/\D+/', '', $altPhone);
    }
    if (!$classId) {
        $errors[] = 'Please select a Class for this student.';
    }
    if (!$dob) {
        $errors[] = 'Please provide a valid Date of Birth.';
    }
    if ($email !== '' && !Security::validateEmail($email)) {
        $errors[] = 'The contact email address format is invalid.';
    }

    // Check duplicate admission number
    $existing = $db->getRow("SELECT id FROM students WHERE admission_number = ?", [$admNo]);
    if ($existing) {
        $errors[] = "Admission number {$admNo} is already in use by another student.";
    }

    if (!empty($errors)) {
        $message = implode(' ', $errors);
        $messageType = 'error';
    } else {
        try {
            $db->beginTransaction();

            // Generate official student email & clean username
            $officialEmail = generate_student_official_email($admNo, $firstName, $lastName);
            $usernameBase = strtolower(preg_replace('/[^a-z0-9]/i', '', $firstName . '.' . $lastName));
            $username = $usernameBase ?: 'student.' . mt_rand(100, 999);
            $userEmail = $officialEmail;

            // Ensure unique username
            $uExists = $db->getRow("SELECT id FROM users WHERE username = ? OR email = ?", [$username, $userEmail]);
            if ($uExists) {
                $username .= '.' . mt_rand(10, 99);
            }

            $rawDefaultPassword = 'Student@123';
            $hashedPassword = Security::hashPassword($rawDefaultPassword); // Default initial password
            $userId = $db->insert(
                "INSERT INTO users (username, email, password_hash, first_name, last_name, phone, role, is_active, must_change_password)
                 VALUES (?, ?, ?, ?, ?, ?, 'student', ?, 1)",
                [$username, $userEmail, $hashedPassword, $firstName, $lastName, $phone, ($status === 'active' ? 1 : 0)]
            );

            // Handle parent linkage
            $parentId = null;
            $parentFullName = $fatherName ?: ($motherName ?: ($prefill['parent_name'] ?? ''));
            $parentEmail = $email ?: ('parent.' . $username . '@stbenedictsacademy.com');
            $pUserId = null;
            if ($parentFullName !== '') {
                $pUser = $db->getRow("SELECT id FROM users WHERE email = ? AND role = 'parent'", [$parentEmail]);
                if ($pUser) {
                    $pRec = $db->getRow("SELECT id FROM parents WHERE user_id = ?", [$pUser['id']]);
                    $parentId = $pRec['id'] ?? null;
                    $pUserId = $pUser['id'];
                } else {
                    $pUserId = $db->insert(
                        "INSERT INTO users (username, email, password_hash, first_name, last_name, phone, role, is_active, must_change_password)
                         VALUES (?, ?, ?, ?, 'Parent', ?, 'parent', 1, 1)",
                        ['p.' . $username, $parentEmail, $hashedPassword, $parentFullName, $phone]
                    );
                    $parentId = $db->insert(
                        "INSERT INTO parents (user_id, occupation, address, emergency_contact, relationship)
                         VALUES (?, ?, ?, ?, 'Parent')",
                        [$pUserId, $fatherOcc, $address, $altPhone]
                    );
                }
            }

            // Optional Student & Parent Photographs (validated uploads)
            $studentPhotoFile = null;
            if (isset($_FILES['student_photo']) && $_FILES['student_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $chkSp = Security::validateFileUpload($_FILES['student_photo'], ['jpg', 'jpeg', 'png']);
                if ($chkSp['valid']) {
                    $spDir = UPLOAD_PATH . 'students/';
                    if (!is_dir($spDir)) { @mkdir($spDir, 0755, true); }
                    $spName = 'stu_' . bin2hex(random_bytes(8)) . '.' . $chkSp['extension'];
                    if (move_uploaded_file($_FILES['student_photo']['tmp_name'], $spDir . $spName)) {
                        $studentPhotoFile = $spName;
                        $db->query("UPDATE users SET profile_image = ? WHERE id = ?", [$spName, $userId]);
                    }
                }
            }
            if (!empty($pUserId) && isset($_FILES['parent_photo']) && $_FILES['parent_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $chkPp = Security::validateFileUpload($_FILES['parent_photo'], ['jpg', 'jpeg', 'png']);
                if ($chkPp['valid']) {
                    $ppDir = UPLOAD_PATH . 'parents/';
                    if (!is_dir($ppDir)) { @mkdir($ppDir, 0755, true); }
                    $ppName = 'par_' . bin2hex(random_bytes(8)) . '.' . $chkPp['extension'];
                    if (move_uploaded_file($_FILES['parent_photo']['tmp_name'], $ppDir . $ppName)) {
                        $db->query("UPDATE users SET profile_image = ? WHERE id = ?", [$ppName, $pUserId]);
                    }
                }
            }

            $motherTongue      = trim((string)($_POST['mother_tongue'] ?? ''));
            $hasMedCond        = in_array($_POST['has_medical_condition'] ?? 'no', ['yes', 'no'], true) ? $_POST['has_medical_condition'] : 'no';
            $medCondition      = trim((string)($_POST['medical_conditions'] ?? ''));
            $hasAllergies      = in_array($_POST['has_allergies'] ?? 'no', ['yes', 'no'], true) ? $_POST['has_allergies'] : 'no';
            $allergies         = trim((string)($_POST['allergies_details'] ?? ''));
            $fatherWorkplace   = trim((string)($_POST['father_workplace'] ?? ''));
            $fatherPhone       = trim((string)($_POST['father_phone'] ?? ''));
            $fatherEmail       = trim((string)($_POST['father_email'] ?? ''));
            $motherOcc         = trim((string)($_POST['mother_occupation'] ?? ''));
            $motherWorkplace   = trim((string)($_POST['mother_workplace'] ?? ''));
            $motherPhone       = trim((string)($_POST['mother_phone'] ?? ''));
            $motherEmail       = trim((string)($_POST['mother_email'] ?? ''));
            $guardianName      = trim((string)($_POST['guardian_name'] ?? ''));
            $guardianRel       = trim((string)($_POST['guardian_relationship'] ?? ''));
            $guardianPhone     = trim((string)($_POST['guardian_phone'] ?? ''));
            $emergName         = trim((string)($_POST['emergency_name'] ?? ''));
            $emergRel          = trim((string)($_POST['emergency_relationship'] ?? ''));
            $emergPhone        = trim((string)($_POST['emergency_phone'] ?? ''));
            $docsSubmitted     = array_values(array_filter(array_map('trim', (array)($_POST['documents_submitted'] ?? []))));
            $declName          = trim((string)($_POST['declaration_name'] ?? ''));
            $declDate          = valid_date($_POST['declaration_date'] ?? '') ?: date('Y-m-d');

            $medicalNotesCombined = implode(' | ', array_filter([
                $motherTongue !== '' ? "Mother Tongue: {$motherTongue}" : '',
                "Medical Condition: " . strtoupper($hasMedCond) . ($medCondition !== '' ? " ({$medCondition})" : ''),
                "Allergies: " . strtoupper($hasAllergies) . ($allergies !== '' ? " ({$allergies})" : ''),
                ($fatherWorkplace || $fatherPhone || $fatherEmail) ? "Father: " . implode(', ', array_filter([$fatherWorkplace, $fatherPhone, $fatherEmail])) : '',
                ($motherOcc || $motherWorkplace || $motherPhone || $motherEmail) ? "Mother: " . implode(', ', array_filter([$motherOcc, $motherWorkplace, $motherPhone, $motherEmail])) : '',
                ($guardianName || $guardianRel || $guardianPhone) ? "Guardian: " . implode(', ', array_filter([$guardianName, $guardianRel, $guardianPhone])) : '',
                ($emergName || $emergRel || $emergPhone) ? "Emergency: " . implode(', ', array_filter([$emergName, $emergRel, $emergPhone])) : '',
                !empty($docsSubmitted) ? "Docs: " . implode(', ', $docsSubmitted) : '',
                $declName !== '' ? "Declaration: {$declName} ({$declDate})" : '',
            ]));

            // Insert Student Record with official_email
            $studentId = $db->insert(
                "INSERT INTO students (
                    user_id, admission_number, official_email, class_id, parent_id, date_of_birth, gender,
                    admission_date, address, blood_group, medical_notes,
                    status, category, religion, nationality, medium,
                    national_id_number, pen_number, father_name, mother_name, father_occupation,
                    previous_school, last_class_studied, tc_number, transport_fee, alt_phone, postal_code, lga, state
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $userId, $admNo, $officialEmail, $classId, $parentId, $dob, $gender,
                    $admDate, $address, $bloodGroup, $medicalNotesCombined,
                    $status, $category, $religion, $nationality, $medium,
                    $ninNumber, $penNumber, $fatherName, $motherName, $fatherOcc,
                    $prevSchool, $lastClass, $tcNumber, $transportFee, $altPhone, $postalCode, $lga, $state
                ]
            );

            // Record any selected initial class fee payments (parents can pay selected fees now & balance later)
            $selectedFeeIds = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['selected_fees'] ?? [])))));
            $feePayAmounts  = (array)($_POST['fee_pay_amount'] ?? []);
            $payMethod      = in_array($_POST['initial_payment_method'] ?? '', ['cash', 'bank_transfer', 'pos', 'cheque', 'online'], true)
                ? $_POST['initial_payment_method']
                : 'cash';
            $curYear        = currentAcademicYear();
            $initialPaidSum = 0.0;

            if (!empty($selectedFeeIds) && $classId > 0) {
                $inClause = implode(',', array_fill(0, count($selectedFeeIds), '?'));
                $validFees = $db->getRows(
                    "SELECT id, fee_type, amount, term, academic_year
                     FROM fee_structure
                     WHERE id IN ($inClause) AND (class_id = ? OR class_id IS NULL)",
                    array_merge($selectedFeeIds, [$classId])
                );
                foreach ($validFees as $vf) {
                    $fid = (int)$vf['id'];
                    $maxAmt = (float)$vf['amount'];
                    $payAmt = isset($feePayAmounts[$fid]) && is_numeric($feePayAmounts[$fid])
                        ? (float)$feePayAmounts[$fid]
                        : $maxAmt;
                    $payAmt = min($maxAmt, max(0.0, round($payAmt, 2)));
                    if ($payAmt <= 0) continue;

                    $receiptNo = 'RCP-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
                    $db->insert(
                        "INSERT INTO payments (
                            student_id, receipt_number, fee_structure_id, amount, payment_date,
                            payment_method, term, academic_year, status, recorded_by, remarks
                        ) VALUES (?, ?, ?, ?, CURDATE(), ?, ?, ?, 'completed', ?, ?)",
                        [
                            $studentId,
                            $receiptNo,
                            $fid,
                            $payAmt,
                            $payMethod,
                            $vf['term'] ?: 'Term 1',
                            $vf['academic_year'] ?: $curYear,
                            $_SESSION['user_id'] ?? null,
                            'Initial admission payment: ' . $vf['fee_type'],
                        ]
                    );
                    $initialPaidSum += $payAmt;
                }
            }

            // If converted from enquiry / application, mark enquiry as accepted in both admissions & applications
            $formNo = trim((string)($_POST['enquiry_number'] ?? ''));
            $admitRemarks = " [Admitted with Adm No: {$admNo}]";
            if ($enquiryId > 0) {
                $db->query("UPDATE admissions SET status = 'accepted', remarks = CONCAT(COALESCE(remarks, ''), ?) WHERE id = ?", [$admitRemarks, $enquiryId]);
                $enqRow = $db->getRow("SELECT application_number FROM admissions WHERE id = ?", [$enquiryId]);
                if ($enqRow && !empty($enqRow['application_number'])) {
                    $db->query("UPDATE applications SET status = 'accepted', remarks = CONCAT(COALESCE(remarks, ''), ?) WHERE application_number = ?", [$admitRemarks, $enqRow['application_number']]);
                }
            }
            if ($formNo !== '') {
                $db->query("UPDATE admissions SET status = 'accepted', remarks = CONCAT(COALESCE(remarks, ''), ?) WHERE application_number = ?", [$admitRemarks, $formNo]);
                $db->query("UPDATE applications SET status = 'accepted', remarks = CONCAT(COALESCE(remarks, ''), ?) WHERE application_number = ?", [$admitRemarks, $formNo]);
            }

            $db->commit();

            // Dispatch welcome & one-time password emails to Student and Parent
            send_account_welcome_email([
                'id'             => $userId,
                'first_name'     => $firstName,
                'last_name'      => $lastName,
                'email'          => $userEmail,
                'official_email' => $officialEmail,
                'username'       => $username,
                'role'           => 'student'
            ], $rawDefaultPassword, 'student');

            if (!empty($parentEmail) && filter_var($parentEmail, FILTER_VALIDATE_EMAIL)) {
                send_account_welcome_email([
                    'id'         => $pUserId,
                    'first_name' => $parentFullName,
                    'last_name'  => '',
                    'email'      => $parentEmail,
                    'username'   => 'p.' . $username,
                    'role'       => 'parent'
                ], $rawDefaultPassword, 'parent');
            }
            Security::logAudit('NEW_STUDENT_ADMISSION', 'students', $studentId, null, [
                'admission_number' => $admNo,
                'name'             => $firstName . ' ' . $lastName,
                'class_id'         => $classId
            ]);

            flash_redirect("Student admitted successfully! Admission Number: {$admNo}", 'success', BASE_URL . '/admin/students');
        } catch (Throwable $e) {
            $db->rollback();
            error_log("new-admission error: " . $e->getMessage());
            $message = 'Error saving student record: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Load active fee_structure items grouped by class_id for dynamic class-fee selection on the form
$curAcademicYear = currentAcademicYear();
$allClassFeeRows = $db->getRows(
    "SELECT id, class_id, fee_type, amount, term, academic_year, is_mandatory
     FROM fee_structure
     WHERE academic_year = ?
     ORDER BY is_mandatory DESC, id ASC",
    [$curAcademicYear]
);
if (empty($allClassFeeRows)) {
    $allClassFeeRows = $db->getRows(
        "SELECT id, class_id, fee_type, amount, term, academic_year, is_mandatory
         FROM fee_structure
         ORDER BY academic_year DESC, is_mandatory DESC, id ASC"
    );
}
$feesByClass = [];
foreach ($allClassFeeRows as $fr) {
    // Skip any legacy demo fee rows that couldn't be deleted due to historical payment links
    if (in_array($fr['fee_type'], ['Sports Fee', 'Development Levy'], true) && in_array((float)$fr['amount'], [25000.0, 50000.0], true)) {
        continue;
    }
    $cidKey = $fr['class_id'] !== null ? (string)(int)$fr['class_id'] : 'all';
    $feesByClass[$cidKey][] = [
        'id'           => (int)$fr['id'],
        'fee_type'     => $fr['fee_type'],
        'amount'       => (float)$fr['amount'],
        'term'         => $fr['term'] ?: 'Term 1',
        'is_mandatory' => (int)($fr['is_mandatory'] ?? 1),
    ];
}

$pageTitle = 'New Admission - Register Student';
$extraCSS = ['admin.css', 'dashboard.css'];
$extraJS = ['location-picker.js'];
include __DIR__ . '/../includes/header.php';
dashboard_open('admin', 'New Admission');
render_alert($message, $messageType);
?>

<style>
.admission-form-wrapper {
    max-width: 1100px;
    margin: 0 auto;
}
.admission-top-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 14px;
    margin-bottom: 22px;
}
.adm-title-sub {
    font-size: 0.88rem;
    color: #64748b;
    margin: 3px 0 0;
}
.adm-top-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}
.session-tag-badge {
    background: #e0f2fe;
    color: #0369a1;
    padding: 6px 14px;
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.btn-back-students {
    background: #001440;
    color: #ffffff;
    padding: 8px 16px;
    border-radius: 8px;
    text-decoration: none;
    font-size: 0.88rem;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: background 0.2s;
}
.btn-back-students:hover {
    background: #001440;
    color: #FFD700;
}

/* Card Form Sections */
.adm-section-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04);
}
.adm-section-header {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 18px;
    padding-bottom: 12px;
    border-bottom: 1px solid #f1f5f9;
}
.adm-section-icon {
    width: 32px;
    height: 32px;
    border-radius: 8px;
    background: rgba(0, 20, 64, 0.08);
    color: #001440;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
}
.adm-section-title {
    font-size: 1.05rem;
    font-weight: 700;
    color: #001440;
    margin: 0;
}
.adm-section-title small {
    font-size: 0.8rem;
    color: #64748b;
    font-weight: 400;
}

/* Grid Layouts */
.adm-grid-4 {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}
.adm-grid-3 {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
}
.adm-grid-2 {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}
.col-span-2 {
    grid-column: span 2;
}

.adm-form-group {
    display: flex;
    flex-direction: column;
    gap: 6px;
    margin-bottom: 12px;
}
.adm-form-group label {
    font-size: 0.8rem;
    font-weight: 700;
    color: #334155;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}
.adm-form-group .form-control {
    width: 100%;
    padding: 10px 14px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    font-size: 0.92rem;
    color: #0f172a;
    background: #ffffff;
    transition: border-color 0.2s, box-shadow 0.2s;
}
.adm-form-group .form-control:focus {
    border-color: #001440;
    outline: none;
    box-shadow: 0 0 0 3px rgba(0, 20, 64, 0.12);
}
.adm-form-group .form-control[readonly] {
    background: #f8fafc;
    color: #64748b;
}
.adm-input-hint {
    font-size: 0.76rem;
    color: #64748b;
    margin-top: 2px;
}

/* Transport Fee Special Box */
.transport-card {
    background: #fffdf5;
    border-color: #fed7aa;
}
.transport-card .adm-section-icon {
    background: #ffedd5;
    color: #ea580c;
}

/* Action Bar */
.adm-submit-bar {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 14px;
    margin-top: 10px;
    margin-bottom: 40px;
}
.btn-save-admission {
    background: #001440;
    color: #ffffff;
    border: none;
    padding: 13px 26px;
    font-size: 0.94rem;
    font-weight: 700;
    border-radius: 8px;
    cursor: pointer;
    box-shadow: 0 2px 8px rgba(0, 20, 64, 0.22);
    display: inline-flex;
    align-items: center;
    gap: 10px;
    transition: background 0.18s;
}
.btn-save-admission:hover {
    background: #0f275c;
}

@media (max-width: 991px) {
    .adm-grid-4, .adm-grid-3, .adm-grid-2 {
        grid-template-columns: 1fr;
    }
    .col-span-2 { grid-column: span 1; }
    .btn-save-admission { width: 100%; justify-content: center; }
}
</style>

<div class="admission-form-wrapper">
    <div class="admission-top-bar">
        <div>
            <h2 style="margin:0; font-size:1.35rem; color:#001440;">New Admission</h2>
            <p class="adm-title-sub">Register a new student into the Academy database</p>
        </div>
        <div class="adm-top-actions">
            <span class="session-tag-badge"><i class="fas fa-calendar-alt"></i> Academic Session: 2026/2027</span>
            <a href="students" class="btn-back-students"><i class="fas fa-arrow-left"></i> Back to Students</a>
        </div>
    </div>

    <form method="POST" action="" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>

        <!-- SECTION 1: Class Applying For & Child's Personal Information -->
        <div class="adm-section-card">
            <div class="adm-section-header">
                <div class="adm-section-icon"><i class="fas fa-id-card"></i></div>
                <h3 class="adm-section-title">1. Class Applying For &amp; Child's Personal Information</h3>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="admission_number">Admission No *</label>
                    <input type="text" id="admission_number" name="admission_number" class="form-control"
                           value="<?php echo e($defaultAdmNumber); ?>" required readonly>
                    <span class="adm-input-hint">Unique official student enrollment ID</span>
                </div>
                <div class="adm-form-group">
                    <label for="enquiry_number">Admission Form No (Optional)</label>
                    <input type="text" id="enquiry_number" name="enquiry_number" class="form-control"
                           placeholder="e.g. APP-2026-1001"
                           value="<?php echo e($prefill['form_no'] ?? ''); ?>">
                    <span class="adm-input-hint">Enquiry or portal application reference</span>
                </div>
                <div class="adm-form-group">
                    <label for="admission_date">Date *</label>
                    <input type="date" id="admission_date" name="admission_date" class="form-control" required
                           value="<?php echo date('Y-m-d'); ?>">
                </div>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="class_id">Class Applying For *</label>
                    <select id="class_id" name="class_id" class="form-control" required>
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo e($c['id']); ?>">
                                <?php echo htmlspecialchars($c['class_name'] . ($c['section'] ? ' - ' . $c['section'] : '')); ?> (<?php echo e($c['academic_year']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-form-group">
                    <label for="section">Section</label>
                    <select id="section" name="section" class="form-control">
                        <option value="A">Section A</option>
                        <option value="B">Section B</option>
                        <option value="C">Section C</option>
                    </select>
                </div>
                <div class="adm-form-group">
                    <label for="status">Enrollment Status *</label>
                    <select id="status" name="status" class="form-control" required>
                        <option value="active" selected>Active</option>
                        <option value="pending">Pending</option>
                    </select>
                </div>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="last_name">Surname *</label>
                    <input type="text" id="last_name" name="last_name" class="form-control" required
                           placeholder="Child's surname" value="<?php echo e($prefill['last_name'] ?? ''); ?>">
                </div>
                <div class="adm-form-group">
                    <label for="first_name">First Name *</label>
                    <input type="text" id="first_name" name="first_name" class="form-control" required
                           placeholder="Child's first name" value="<?php echo e($prefill['first_name'] ?? ''); ?>">
                </div>
                <div class="adm-form-group">
                    <label for="middle_name">Middle Name</label>
                    <input type="text" id="middle_name" name="middle_name" class="form-control"
                           placeholder="Middle name (optional)" value="<?php echo e($prefill['middle_name'] ?? ''); ?>">
                </div>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="gender">Gender *</label>
                    <select id="gender" name="gender" class="form-control" required>
                        <option value="male" <?php echo ($prefill['gender'] ?? '') === 'male' ? 'selected' : ''; ?>>Male</option>
                        <option value="female" <?php echo ($prefill['gender'] ?? '') === 'female' ? 'selected' : ''; ?>>Female</option>
                    </select>
                </div>
                <div class="adm-form-group">
                    <label for="date_of_birth">Date of Birth *</label>
                    <input type="date" id="date_of_birth" name="date_of_birth" class="form-control" required
                           max="<?php echo date('Y-m-d'); ?>"
                           value="<?php echo e($prefill['dob'] ?? ''); ?>">
                </div>
                <div class="adm-form-group">
                    <label for="student_age">Age</label>
                    <input type="text" id="student_age" name="student_age" class="form-control"
                           placeholder="Auto-calculated from DOB" readonly>
                </div>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="nationality">Nationality</label>
                    <select id="nationality" name="nationality" class="form-control">
                        <option value="Nigerian" selected>Nigerian</option>
                        <option value="British">British</option>
                        <option value="American">American</option>
                        <option value="Canadian">Canadian</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="adm-form-group">
                    <label for="religion">Religion</label>
                    <select id="religion" name="religion" class="form-control">
                        <option value="Christian" selected>Christianity</option>
                        <option value="Catholic">Catholic</option>
                        <option value="Anglican">Anglican</option>
                        <option value="Pentecostal">Pentecostal</option>
                        <option value="Muslim">Islam</option>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="adm-form-group">
                    <label for="mother_tongue">Mother Tongue</label>
                    <input type="text" id="mother_tongue" name="mother_tongue" class="form-control" placeholder="e.g. Igbo, Yoruba, Hausa, English">
                </div>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="blood_group">Blood Group</label>
                    <select id="blood_group" name="blood_group" class="form-control">
                        <option value="">Select Blood Group</option>
                        <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $bg): ?>
                            <option value="<?php echo $bg; ?>"><?php echo $bg; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="adm-form-group">
                    <label for="student_photo">Student Passport Photo (Optional)</label>
                    <input type="file" id="student_photo" name="student_photo" class="form-control" accept=".jpg,.jpeg,.png">
                </div>
                <div class="adm-form-group">
                    <label for="parent_photo">Parent / Guardian Photo (Optional)</label>
                    <input type="file" id="parent_photo" name="parent_photo" class="form-control" accept=".jpg,.jpeg,.png">
                </div>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group" style="grid-column: span 2;">
                    <label for="address">Home Address *</label>
                    <input type="text" id="address" name="address" class="form-control" required
                           placeholder="Full residential home address" value="<?php echo e($prefill['address'] ?? ''); ?>">
                </div>
                <div class="adm-form-group">
                    <label for="postal_code">Pin Code / Postal Code</label>
                    <input type="text" id="postal_code" name="postal_code" class="form-control" placeholder="e.g. 400001">
                </div>
            </div>

            <?php
                $locPrefill = [
                    'state' => $prefill['state'] ?? '',
                    'lga'   => $prefill['lga'] ?? '',
                ];
                location_fields($locPrefill, '', false);
            ?>
        </div>

        <!-- SECTION 2: Parents' / Guardians' Information -->
        <div class="adm-section-card">
            <div class="adm-section-header">
                <div class="adm-section-icon" style="background:#f0fdf4; color:#16a34a;"><i class="fas fa-users"></i></div>
                <h3 class="adm-section-title">2. Parents' / Guardians' Information</h3>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="national_id_number">Parent / Guardian NIN (11 Digits) *</label>
                    <input type="text" id="national_id_number" name="national_id_number" class="form-control"
                           placeholder="11-digit National ID Number" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" required>
                </div>
                <div class="adm-form-group">
                    <label for="phone">Primary Phone Number (11 Digits) *</label>
                    <input type="tel" id="phone" name="phone" class="form-control" required
                           pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits"
                           placeholder="e.g. 08012345678" value="<?php echo e($prefill['parent_phone'] ?? ''); ?>">
                </div>
                <div class="adm-form-group">
                    <label for="email">Primary Parent / Contact Email</label>
                    <input type="email" id="email" name="email" class="form-control"
                           placeholder="parent@example.com" value="<?php echo e($prefill['parent_email'] ?? ''); ?>">
                </div>
            </div>

            <h4 style="margin:14px 0 10px; font-size:0.88rem; color:#001440; text-transform:uppercase; letter-spacing:0.4px; border-bottom:1px solid #f1f5f9; padding-bottom:6px;">Father's Details</h4>
            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="father_name">Father's Name</label>
                    <input type="text" id="father_name" name="father_name" class="form-control"
                           placeholder="Father's full name" value="<?php echo e($prefill['parent_name'] ?? ''); ?>">
                </div>
                <div class="adm-form-group">
                    <label for="father_occupation">Father's Occupation</label>
                    <input type="text" id="father_occupation" name="father_occupation" class="form-control"
                           placeholder="e.g. Business, Doctor, Civil Servant">
                </div>
                <div class="adm-form-group">
                    <label for="father_workplace">Father's Place of Work</label>
                    <input type="text" id="father_workplace" name="father_workplace" class="form-control"
                           placeholder="Company / Organization">
                </div>
            </div>
            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="father_phone">Father's Phone Number (11 Digits)</label>
                    <input type="tel" id="father_phone" name="father_phone" class="form-control"
                           pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits"
                           placeholder="e.g. 08012345678">
                </div>
                <div class="adm-form-group">
                    <label for="father_email">Father's Email Address</label>
                    <input type="email" id="father_email" name="father_email" class="form-control" placeholder="father@example.com">
                </div>
                <div class="adm-form-group">
                    <label for="alt_phone">Alt Mobile No (11 Digits)</label>
                    <input type="tel" id="alt_phone" name="alt_phone" class="form-control"
                           pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits"
                           placeholder="e.g. 08087654321">
                </div>
            </div>

            <h4 style="margin:14px 0 10px; font-size:0.88rem; color:#001440; text-transform:uppercase; letter-spacing:0.4px; border-bottom:1px solid #f1f5f9; padding-bottom:6px;">Mother's Details</h4>
            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="mother_name">Mother's Name</label>
                    <input type="text" id="mother_name" name="mother_name" class="form-control" placeholder="Mother's full name">
                </div>
                <div class="adm-form-group">
                    <label for="mother_occupation">Mother's Occupation</label>
                    <input type="text" id="mother_occupation" name="mother_occupation" class="form-control" placeholder="Occupation">
                </div>
                <div class="adm-form-group">
                    <label for="mother_workplace">Mother's Place of Work</label>
                    <input type="text" id="mother_workplace" name="mother_workplace" class="form-control" placeholder="Company / Organization">
                </div>
            </div>
            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="mother_phone">Mother's Phone Number (11 Digits)</label>
                    <input type="tel" id="mother_phone" name="mother_phone" class="form-control"
                           pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits"
                           placeholder="e.g. 08012345678">
                </div>
                <div class="adm-form-group">
                    <label for="mother_email">Mother's Email Address</label>
                    <input type="email" id="mother_email" name="mother_email" class="form-control" placeholder="mother@example.com">
                </div>
                <div class="adm-form-group">
                    <label for="pen_number">PEN No (Optional)</label>
                    <input type="text" id="pen_number" name="pen_number" class="form-control" placeholder="Permanent Education Number">
                </div>
            </div>

            <h4 style="margin:14px 0 10px; font-size:0.88rem; color:#001440; text-transform:uppercase; letter-spacing:0.4px; border-bottom:1px solid #f1f5f9; padding-bottom:6px;">Guardian's Details (If Different)</h4>
            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="guardian_name">Guardian's Name</label>
                    <input type="text" id="guardian_name" name="guardian_name" class="form-control" placeholder="Guardian's full name">
                </div>
                <div class="adm-form-group">
                    <label for="guardian_relationship">Relationship</label>
                    <input type="text" id="guardian_relationship" name="guardian_relationship" class="form-control" placeholder="e.g. Aunt, Uncle, Grandparent">
                </div>
                <div class="adm-form-group">
                    <label for="guardian_phone">Guardian's Phone Number (11 Digits)</label>
                    <input type="tel" id="guardian_phone" name="guardian_phone" class="form-control"
                           pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits"
                           placeholder="e.g. 08012345678">
                </div>
            </div>
        </div>

        <!-- SECTION 3: Previous School, Health Information, Emergency Contact & Documents -->
        <div class="adm-section-card">
            <div class="adm-section-header">
                <div class="adm-section-icon" style="background:#f5f3ff; color:#7c3aed;"><i class="fas fa-heartbeat"></i></div>
                <h3 class="adm-section-title">3. Previous School, Health, Emergency Contact &amp; Documents</h3>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="previous_school">Name of Previous School (if any)</label>
                    <input type="text" id="previous_school" name="previous_school" class="form-control"
                           placeholder="Name of last school attended" value="<?php echo e($prefill['previous_school'] ?? ''); ?>">
                </div>
                <div class="adm-form-group">
                    <label for="last_class_studied">Last Class Attended</label>
                    <input type="text" id="last_class_studied" name="last_class_studied" class="form-control"
                           placeholder="e.g. Pre-Nursery, Nursery 1">
                </div>
                <div class="adm-form-group">
                    <label for="tc_number">Transfer Letter / TC No.</label>
                    <input type="text" id="tc_number" name="tc_number" class="form-control"
                           placeholder="Transfer Certificate No. (where applicable)">
                </div>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="has_medical_condition">Any Medical Condition?</label>
                    <select id="has_medical_condition" name="has_medical_condition" class="form-control">
                        <option value="no" selected>No</option>
                        <option value="yes">Yes</option>
                    </select>
                </div>
                <div class="adm-form-group" style="grid-column: span 2;">
                    <label for="medical_conditions">If Yes, Please Specify Medical Condition</label>
                    <input type="text" id="medical_conditions" name="medical_conditions" class="form-control"
                           placeholder="Specify medical condition or leave blank">
                </div>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="has_allergies">Any Allergies?</label>
                    <select id="has_allergies" name="has_allergies" class="form-control">
                        <option value="no" selected>No</option>
                        <option value="yes">Yes</option>
                    </select>
                </div>
                <div class="adm-form-group" style="grid-column: span 2;">
                    <label for="allergies_details">If Yes, Please State Allergies</label>
                    <input type="text" id="allergies_details" name="allergies_details" class="form-control"
                           placeholder="State food, drug, or environmental allergies or leave blank">
                </div>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="emergency_name">Emergency Contact Name</label>
                    <input type="text" id="emergency_name" name="emergency_name" class="form-control" placeholder="Full name">
                </div>
                <div class="adm-form-group">
                    <label for="emergency_relationship">Emergency Contact Relationship</label>
                    <input type="text" id="emergency_relationship" name="emergency_relationship" class="form-control" placeholder="e.g. Uncle, Aunt, Neighbour">
                </div>
                <div class="adm-form-group">
                    <label for="emergency_phone">Emergency Contact Phone (11 Digits)</label>
                    <input type="tel" id="emergency_phone" name="emergency_phone" class="form-control"
                           pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits"
                           placeholder="e.g. 08012345678">
                </div>
            </div>

            <div class="adm-grid-3">
                <div class="adm-form-group">
                    <label for="declaration_name">Parent / Guardian Declaration Name</label>
                    <input type="text" id="declaration_name" name="declaration_name" class="form-control" placeholder="Parent / Guardian's full name">
                </div>
                <div class="adm-form-group">
                    <label for="declaration_date">Declaration Date</label>
                    <input type="date" id="declaration_date" name="declaration_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                </div>
                <div class="adm-form-group">
                    <label for="category">Category</label>
                    <select id="category" name="category" class="form-control">
                        <option value="General" selected>General</option>
                        <option value="Early Years">Early Years (EYFS)</option>
                        <option value="Scholarship">Scholarship</option>
                        <option value="Staff Ward">Staff Ward</option>
                    </select>
                </div>
            </div>

            <div style="margin-top:8px; padding:12px 14px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px;">
                <div style="font-size:0.78rem; font-weight:700; color:#334155; text-transform:uppercase; margin-bottom:8px;">Documents Submitted (Tick all received)</div>
                <div class="adm-grid-3" style="gap:8px;">
                    <label style="display:flex; align-items:center; gap:8px; font-size:0.86rem; color:#0f172a; cursor:pointer;">
                        <input type="checkbox" name="documents_submitted[]" value="Birth Certificate"> Birth Certificate
                    </label>
                    <label style="display:flex; align-items:center; gap:8px; font-size:0.86rem; color:#0f172a; cursor:pointer;">
                        <input type="checkbox" name="documents_submitted[]" value="Passport Photographs"> Passport Photograph(s) (Optional)
                    </label>
                    <label style="display:flex; align-items:center; gap:8px; font-size:0.86rem; color:#0f172a; cursor:pointer;">
                        <input type="checkbox" name="documents_submitted[]" value="Previous School Report"> Previous School Report
                    </label>
                    <label style="display:flex; align-items:center; gap:8px; font-size:0.86rem; color:#0f172a; cursor:pointer;">
                        <input type="checkbox" name="documents_submitted[]" value="Transfer Letter"> Transfer Letter (where applicable)
                    </label>
                    <label style="display:flex; align-items:center; gap:8px; font-size:0.86rem; color:#0f172a; cursor:pointer;">
                        <input type="checkbox" name="documents_submitted[]" value="Immunization Card"> Immunization Card (Day Care / Nursery)
                    </label>
                </div>
            </div>
            <input type="hidden" name="medium" value="English">
        </div>

        <!-- SECTION 5: Class Fees & Initial Payment -->
        <div class="adm-section-card transport-card" id="classFeesCard">
            <div class="adm-section-header" style="justify-content:space-between; flex-wrap:wrap; gap:10px;">
                <div style="display:flex; align-items:center; gap:10px;">
                    <div class="adm-section-icon"><i class="fas fa-money-bill-wave"></i></div>
                    <div>
                        <h3 class="adm-section-title" style="margin:0;">Class Fees &amp; Initial Payment</h3>
                        <small style="color:#64748b; font-size:0.78rem;">Select the fees the parent is paying now; any unpaid fees remain as balance to pay later.</small>
                    </div>
                </div>
                <div id="feeQuickActions" style="display:none; gap:8px;">
                    <button type="button" class="btn btn-sm btn-secondary" id="btnSelectAllFees">Select All</button>
                    <button type="button" class="btn btn-sm btn-secondary" id="btnClearAllFees">Clear All</button>
                </div>
            </div>

            <div id="classFeesPlaceholder" style="padding:16px; background:#f8fafc; border:1px dashed #cbd5e1; border-radius:10px; color:#475569; font-size:0.9rem; text-align:center;">
                <i class="fas fa-arrow-up" style="margin-right:6px; color:#001440;"></i>
                Select a <strong>Class</strong> above to load the fee schedule for that class.
            </div>

            <div id="classFeesContainer" style="display:none;">
                <div class="table-responsive" style="margin-bottom:14px;">
                    <table class="table" style="width:100%; border-collapse:collapse;">
                        <thead>
                            <tr>
                                <th style="width:44px; text-align:center;">Pay</th>
                                <th>Fee Item</th>
                                <th>Term</th>
                                <th style="text-align:right;">Fee Amount (&#8358;)</th>
                                <th style="width:180px; text-align:right;">Paying Now (&#8358;)</th>
                            </tr>
                        </thead>
                        <tbody id="classFeesTableBody"></tbody>
                    </table>
                </div>

                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(180px, 1fr)); gap:12px; margin-bottom:16px;">
                    <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px;">
                        <div style="font-size:0.72rem; font-weight:700; color:#64748b; text-transform:uppercase;">Total Class Fees</div>
                        <div id="summaryTotalFees" style="font-size:1.15rem; font-weight:800; color:#001440;">&#8358;0.00</div>
                    </div>
                    <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-radius:10px; padding:12px 14px;">
                        <div style="font-size:0.72rem; font-weight:700; color:#15803d; text-transform:uppercase;">Paying Now (Selected)</div>
                        <div id="summaryPayingNow" style="font-size:1.15rem; font-weight:800; color:#15803d;">&#8358;0.00</div>
                    </div>
                    <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:10px; padding:12px 14px;">
                        <div style="font-size:0.72rem; font-weight:700; color:#660033; text-transform:uppercase;">Balance to Pay Later</div>
                        <div id="summaryBalanceLater" style="font-size:1.15rem; font-weight:800; color:#660033;">&#8358;0.00</div>
                    </div>
                </div>
            </div>

            <div class="adm-grid-2" style="margin-top:14px; padding-top:14px; border-top:1px solid #e2e8f0;">
                <div class="adm-form-group">
                    <label for="initial_payment_method">Payment Method (for selected fees)</label>
                    <select id="initial_payment_method" name="initial_payment_method" class="form-control">
                        <option value="cash">Cash</option>
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="pos">POS</option>
                        <option value="cheque">Cheque</option>
                        <option value="online">Online / Paystack</option>
                    </select>
                </div>
                <div class="adm-form-group">
                    <label for="transport_fee">Optional Transport Fee (Yearly Total)</label>
                    <div style="display:flex; align-items:center; gap:8px;">
                        <span style="font-size:1.1rem; font-weight:700; color:#001440;">&#8358;</span>
                        <input type="number" step="0.01" min="0" id="transport_fee" name="transport_fee" class="form-control" value="0.00">
                    </div>
                    <span class="adm-input-hint"><i class="fas fa-info-circle"></i> Leave 0.00 if the pupil does not use school transport.</span>
                </div>
            </div>
        </div>

        <script nonce="<?php echo CSP_NONCE; ?>">
        (function () {
            var feesByClass = <?php echo json_encode($feesByClass, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            var classSelect = document.getElementById('class_id');
            var placeholder = document.getElementById('classFeesPlaceholder');
            var container = document.getElementById('classFeesContainer');
            var quickActions = document.getElementById('feeQuickActions');
            var tbody = document.getElementById('classFeesTableBody');
            var elTotal = document.getElementById('summaryTotalFees');
            var elPaying = document.getElementById('summaryPayingNow');
            var elBalance = document.getElementById('summaryBalanceLater');

            function fmt(n) {
                return '\u20A6' + Number(n || 0).toLocaleString('en-NG', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }

            function recalc() {
                var totalFees = 0;
                var payingNow = 0;
                tbody.querySelectorAll('tr[data-fee-amount]').forEach(function (tr) {
                    var full = parseFloat(tr.getAttribute('data-fee-amount')) || 0;
                    var cb = tr.querySelector('input[type="checkbox"]');
                    var inp = tr.querySelector('input[type="number"]');
                    totalFees += full;
                    if (cb && cb.checked) {
                        var val = parseFloat(inp.value) || 0;
                        if (val < 0) val = 0;
                        if (val > full) val = full;
                        payingNow += val;
                    }
                });
                elTotal.textContent = fmt(totalFees);
                elPaying.textContent = fmt(payingNow);
                elBalance.textContent = fmt(Math.max(0, totalFees - payingNow));
            }

            function renderForClass(classId) {
                tbody.innerHTML = '';
                if (!classId) {
                    placeholder.style.display = 'block';
                    placeholder.innerHTML = '<i class="fas fa-arrow-up" style="margin-right:6px; color:#001440;"></i> Select a <strong>Class</strong> above to load the fee schedule for that class.';
                    container.style.display = 'none';
                    quickActions.style.display = 'none';
                    return;
                }
                var list = (feesByClass[String(classId)] || []).concat(feesByClass['all'] || []);
                if (!list.length) {
                    placeholder.style.display = 'block';
                    placeholder.textContent = 'No fee schedule configured for this class yet.';
                    container.style.display = 'none';
                    quickActions.style.display = 'none';
                    return;
                }
                placeholder.style.display = 'none';
                container.style.display = 'block';
                quickActions.style.display = 'flex';

                list.forEach(function (item) {
                    var tr = document.createElement('tr');
                    tr.setAttribute('data-fee-amount', item.amount);

                    var tdCheck = document.createElement('td');
                    tdCheck.style.textAlign = 'center';
                    var cb = document.createElement('input');
                    cb.type = 'checkbox';
                    cb.name = 'selected_fees[]';
                    cb.value = String(item.id);
                    cb.style.width = '18px';
                    cb.style.height = '18px';
                    cb.style.cursor = 'pointer';
                    tdCheck.appendChild(cb);

                    var tdType = document.createElement('td');
                    tdType.innerHTML = '<strong>' + String(item.fee_type).replace(/[&<>"']/g, function(m){ return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[m]; }) + '</strong>';

                    var tdTerm = document.createElement('td');
                    tdTerm.textContent = item.term;

                    var tdAmt = document.createElement('td');
                    tdAmt.style.textAlign = 'right';
                    tdAmt.style.fontWeight = '700';
                    tdAmt.textContent = fmt(item.amount);

                    var tdPay = document.createElement('td');
                    tdPay.style.textAlign = 'right';
                    var inp = document.createElement('input');
                    inp.type = 'number';
                    inp.name = 'fee_pay_amount[' + item.id + ']';
                    inp.className = 'form-control';
                    inp.step = '0.01';
                    inp.min = '0';
                    inp.max = String(item.amount);
                    inp.value = '0.00';
                    inp.disabled = true;
                    inp.style.textAlign = 'right';
                    tdPay.appendChild(inp);

                    cb.addEventListener('change', function () {
                        inp.disabled = !cb.checked;
                        inp.value = cb.checked ? item.amount.toFixed(2) : '0.00';
                        recalc();
                    });
                    inp.addEventListener('input', recalc);

                    tr.appendChild(tdCheck);
                    tr.appendChild(tdType);
                    tr.appendChild(tdTerm);
                    tr.appendChild(tdAmt);
                    tr.appendChild(tdPay);
                    tbody.appendChild(tr);
                });
                recalc();
            }

            if (classSelect) {
                classSelect.addEventListener('change', function () { renderForClass(this.value); });
                if (classSelect.value) renderForClass(classSelect.value);
            }
            // Auto-calculate Age from Date of Birth
            var dobEl = document.getElementById('date_of_birth');
            var ageEl = document.getElementById('student_age');
            function calcAdminAge() {
                if (!dobEl || !ageEl || !dobEl.value) { if (ageEl) ageEl.value = ''; return; }
                var d = new Date(dobEl.value), now = new Date();
                if (isNaN(d.getTime()) || d > now) { ageEl.value = ''; return; }
                var y = now.getFullYear() - d.getFullYear(), m = now.getMonth() - d.getMonth();
                if (now.getDate() < d.getDate()) m--;
                if (m < 0) { y--; m += 12; }
                ageEl.value = y > 0 ? y + (y === 1 ? ' yr' : ' yrs') + (m > 0 ? ', ' + m + ' mo' : '') : m + (m === 1 ? ' month' : ' months');
            }
            if (dobEl) { dobEl.addEventListener('change', calcAdminAge); calcAdminAge(); }
            // Restrict all 11-digit phone & NIN fields to numeric digits only (max 11)
            ['phone', 'father_phone', 'alt_phone', 'mother_phone', 'guardian_phone', 'emergency_phone', 'national_id_number'].forEach(function (fid) {
                var el = document.getElementById(fid);
                if (el) {
                    el.addEventListener('input', function () {
                        this.value = this.value.replace(/\D+/g, '').slice(0, 11);
                    });
                }
            });
            var btnAll = document.getElementById('btnSelectAllFees');
            var btnClear = document.getElementById('btnClearAllFees');
            if (btnAll) {
                btnAll.addEventListener('click', function () {
                    tbody.querySelectorAll('input[type="checkbox"]').forEach(function (cb) {
                        if (!cb.checked) { cb.checked = true; cb.dispatchEvent(new Event('change')); }
                    });
                });
            }
            if (btnClear) {
                btnClear.addEventListener('click', function () {
                    tbody.querySelectorAll('input[type="checkbox"]').forEach(function (cb) {
                        if (cb.checked) { cb.checked = false; cb.dispatchEvent(new Event('change')); }
                    });
                });
            }
        })();
        </script>

        <!-- Submit Bar -->
        <div class="adm-submit-bar">
            <a href="students" class="btn btn-outline">Cancel</a>
            <button type="submit" class="btn-save-admission">
                <i class="fas fa-check-circle"></i> Save &amp; Admit Student
            </button>
        </div>
    </form>
</div>

<?php
dashboard_close();
include __DIR__ . '/../includes/footer.php';
