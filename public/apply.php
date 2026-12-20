<?php
// public/apply.php - Online Application Form
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../includes/ApplicationHelper.php';
require_once __DIR__ . '/../includes/application-components.php';
require_once __DIR__ . '/../includes/SystemSchema.php';

SystemSchema::ensureAll();
ApplicationHelper::ensureSchema();

$pageTitle = 'Apply Now - Online Admission Application';
$pageDescription = 'Apply online for admission to ST. BENEDICT\'S EARLY YEARS BRITISH ACADEMY. Start your child\'s educational journey with us.';

include __DIR__ . '/../includes/header.php';

$db = db();
$message = '';
$messageType = '';
$applied = null;

// Get available classes ordered by official school progression
$classes = $db->getRows(
    "SELECT * FROM classes WHERE is_active = 1 ORDER BY FIELD(class_name, 'Day Care', 'Pre-Nursery', 'Nursery 1', 'Nursery 2', 'Primary 1', 'Primary 2', 'Primary 3', 'Primary 4', 'Primary 5', 'Primary 6'), class_name, section"
);
if (empty($classes)) {
    foreach (school_official_classes() as $idx => $clsName) {
        $classes[] = ['id' => $idx + 1, 'class_name' => $clsName, 'section' => ''];
    }
}

$catalog = ApplicationHelper::getDocumentCatalog();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $errors = [];
    if (!Security::verifyCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Your session expired. Please reload the page and try again.';
    } else {
        $ts = turnstile_verify();
        if (!$ts['success']) {
            $errors[] = $ts['error'];
        }
    }
    if (!empty($_POST['website'])) {
        // Honeypot field filled in: pretend success, store nothing
        $message = 'Thank you.';
        $messageType = 'success';
    } elseif (($_SESSION['apply_attempts'][date('YmdH')] ?? 0) >= 8) {
        $errors[] = 'Too many submissions from this device. Please try again later or call the school office.';
    } else {
        $_SESSION['apply_attempts'] = [date('YmdH') => ($_SESSION['apply_attempts'][date('YmdH')] ?? 0) + 1];

        $text = function ($key, $max = 100) {
            return mb_substr(Security::sanitize($_POST[$key] ?? ''), 0, $max);
        };
        $classNames = array_column($classes, 'class_name');
        $fatherName       = $text('father_name', 150);
        $fatherOccupation = $text('father_occupation', 120);
        $fatherWorkplace  = $text('father_workplace', 150);
        $fatherPhone      = $text('father_phone', 30);
        $fatherEmail      = $text('father_email', 120);
        $motherName       = $text('mother_name', 150);
        $motherOccupation = $text('mother_occupation', 120);
        $motherWorkplace  = $text('mother_workplace', 150);
        $motherPhone      = $text('mother_phone', 30);
        $motherEmail      = $text('mother_email', 120);
        $guardianName     = $text('guardian_name', 150);
        $guardianRel      = $text('guardian_relationship', 60);
        $guardianPhone    = $text('guardian_phone', 30);
        $parentNin        = preg_replace('/\D+/', '', (string)($_POST['parent_nin'] ?? ''));

        $primaryParentFull = $fatherName ?: ($motherName ?: $guardianName);
        $parentNameParts   = preg_split('/\s+/', trim($primaryParentFull), 2);
        $parentFirstAuto   = $text('parent_first_name', 50) ?: ($parentNameParts[0] ?? '');
        $parentLastAuto    = $text('parent_last_name', 50) ?: ($parentNameParts[1] ?? $parentFirstAuto);
        $parentEmailAuto   = $text('parent_email', 100) ?: ($fatherEmail ?: $motherEmail);
        $parentPhoneAuto   = $text('parent_phone', 20) ?: ($fatherPhone ?: ($motherPhone ?: $guardianPhone));
        $parentOccAuto     = $text('parent_occupation', 100) ?: ($fatherOccupation ?: $motherOccupation);

        $formData = [
            'child_first_name'       => $text('child_first_name', 50),
            'child_middle_name'      => $text('child_middle_name', 50),
            'child_last_name'        => $text('child_last_name', 50),
            'child_dob'              => $_POST['child_dob'] ?? '',
            'child_gender'           => $_POST['child_gender'] ?? '',
            'class_applying'         => $text('class_applying', 50),
            'academic_session'       => $text('academic_session', 30) ?: '2026/2027',
            'entry_term'             => $text('entry_term', 50) ?: 'First Term',
            'nationality'            => $text('nationality', 80) ?: 'Nigerian',
            'religion'               => $text('religion', 50),
            'mother_tongue'          => $text('mother_tongue', 80),
            'blood_group'            => $text('blood_group', 10),
            'genotype'               => $text('genotype', 10),
            'has_medical_condition'  => in_array($_POST['has_medical_condition'] ?? 'no', ['yes', 'no'], true) ? $_POST['has_medical_condition'] : 'no',
            'medical_conditions'     => $text('medical_conditions', 500),
            'has_allergies'          => in_array($_POST['has_allergies'] ?? 'no', ['yes', 'no'], true) ? $_POST['has_allergies'] : 'no',
            'allergies_details'      => $text('allergies_details', 500),
            'parent_title'           => in_array($_POST['parent_title'] ?? '', ['Mr', 'Mrs', 'Ms', 'Dr', 'Chief', 'Prof', 'Engr', 'Barr'], true) ? $_POST['parent_title'] : '',
            'parent_first_name'      => $parentFirstAuto,
            'parent_last_name'       => $parentLastAuto,
            'parent_relationship'    => $text('parent_relationship', 50) ?: ($fatherName ? 'Father' : ($motherName ? 'Mother' : ($guardianRel ?: 'Parent'))),
            'parent_nin'             => $parentNin,
            'parent_email'           => $parentEmailAuto,
            'parent_phone'           => $parentPhoneAuto,
            'parent_occupation'      => $parentOccAuto,
            'father_name'            => $fatherName,
            'father_occupation'      => $fatherOccupation,
            'father_workplace'       => $fatherWorkplace,
            'father_phone'           => $fatherPhone,
            'father_email'           => $fatherEmail,
            'mother_name'            => $motherName,
            'mother_occupation'      => $motherOccupation,
            'mother_workplace'       => $motherWorkplace,
            'mother_phone'           => $motherPhone,
            'mother_email'           => $motherEmail,
            'guardian_name'          => $guardianName,
            'guardian_relationship'  => $guardianRel,
            'guardian_phone'         => $guardianPhone,
            'address'                => $text('address', 500),
            'city'                   => $text('city', 100),
            'previous_school'        => $text('previous_school', 200),
            'last_class_attended'    => $text('last_class_attended', 80),
            'reason_applying'        => $text('reason_applying', 1000),
            'how_hear'               => $text('how_hear', 100),
            'emergency_name'         => $text('emergency_name', 100),
            'emergency_phone'        => $text('emergency_phone', 20),
            'emergency_relationship' => $text('emergency_relationship', 50),
            'declaration_name'       => $text('declaration_name', 150) ?: $primaryParentFull,
            'declaration_date'       => valid_date($_POST['declaration_date'] ?? '') ?: date('Y-m-d'),
            'payment_method'         => $text('payment_method', 50) ?: 'online_card',
            'payment_reference'      => $text('payment_reference', 80) ?: ApplicationHelper::generatePaymentReference(),
        ];

        if ($formData['child_last_name'] === '') $errors[] = "Child's surname is required";
        if ($formData['child_first_name'] === '') $errors[] = "Child's first name is required";
        if (!in_array($formData['child_gender'], ['male', 'female'], true)) $errors[] = "Child's gender is required";
        if (!in_array($formData['class_applying'], $classNames, true)) $errors[] = 'Please choose a class to apply for';
        if (!preg_match('/^\d{11}$/', $formData['parent_nin'])) $errors[] = 'Parent / Guardian NIN is mandatory and must be exactly 11 digits';
        if ($primaryParentFull === '' && $formData['parent_first_name'] === '') $errors[] = "At least one parent or guardian's name is required";
        if (!Security::validateEmail($formData['parent_email'])) $errors[] = 'A valid primary parent/guardian email is required';
        $loc = location_resolve($_POST);
        if (!$loc['ok']) $errors[] = $loc['error'];
        if (!preg_match('/^\d{11}$/', preg_replace('/\D+/', '', $formData['parent_phone']))) {
            $errors[] = 'Primary phone number is required and must be exactly 11 digits (e.g. 08012345678)';
        }
        foreach ([
            "Father's phone number"   => $formData['father_phone'],
            "Mother's phone number"   => $formData['mother_phone'],
            "Guardian's phone number" => $formData['guardian_phone'],
            'Emergency contact phone' => $formData['emergency_phone'],
        ] as $pLbl => $pNum) {
            if ($pNum !== '' && !preg_match('/^\d{11}$/', preg_replace('/\D+/', '', $pNum))) {
                $errors[] = "{$pLbl} must be exactly 11 digits";
            }
        }
        if ($formData['address'] === '') $errors[] = 'Home address is required';

        $dob = valid_date($formData['child_dob']);
        if (!$dob || $dob > date('Y-m-d')) {
            $errors[] = "A valid child's date of birth is required";
        }

        // Uploads: validated by real content type, stored outside the public web root
        // Student & Parent photographs are OPTIONAL per school policy
        $stored = [];
        if (!$errors) {
            $privateDir = PRIVATE_PATH . 'applications/';
            if (!is_dir($privateDir)) { @mkdir($privateDir, 0750, true); }

            // Handle optional Child Passport Photograph
            if (isset($_FILES['child_passport_photo']) && $_FILES['child_passport_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $checkPhoto = Security::validateFileUpload($_FILES['child_passport_photo'], ['jpg', 'jpeg', 'png']);
                if (!$checkPhoto['valid']) {
                    $errors[] = "Child's Passport Photograph: " . $checkPhoto['message'];
                } else {
                    $photoName = 'student_passport_' . bin2hex(random_bytes(12)) . '.' . $checkPhoto['extension'];
                    if (move_uploaded_file($_FILES['child_passport_photo']['tmp_name'], $privateDir . $photoName)) {
                        @chmod($privateDir . $photoName, 0640);
                        $stored['student_passport'] = $photoName;
                        $pubPassportsDir = __DIR__ . '/../uploads/passports/';
                        if (!is_dir($pubPassportsDir)) { @mkdir($pubPassportsDir, 0755, true); }
                        @copy($privateDir . $photoName, $pubPassportsDir . $photoName);
                    } else {
                        $errors[] = "Could not store Child's Passport Photograph";
                    }
                }
            }

            // Handle optional Parent / Guardian Photograph
            if (isset($_FILES['parent_passport_photo']) && $_FILES['parent_passport_photo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $checkPPhoto = Security::validateFileUpload($_FILES['parent_passport_photo'], ['jpg', 'jpeg', 'png']);
                if (!$checkPPhoto['valid']) {
                    $errors[] = "Parent / Guardian Photograph: " . $checkPPhoto['message'];
                } else {
                    $pPhotoName = 'parent_photo_' . bin2hex(random_bytes(12)) . '.' . $checkPPhoto['extension'];
                    if (move_uploaded_file($_FILES['parent_passport_photo']['tmp_name'], $privateDir . $pPhotoName)) {
                        @chmod($privateDir . $pPhotoName, 0640);
                        $stored['parent_photo'] = $pPhotoName;
                    } else {
                        $errors[] = "Could not store Parent / Guardian Photograph";
                    }
                }
            }

            foreach ($catalog as $field => $meta) {
                if (in_array($field, ['student_passport', 'parent_photo'], true) && !empty($stored[$field])) continue;
                if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) continue;
                $check = Security::validateFileUpload($_FILES[$field], $meta['allowed']);
                if (!$check['valid']) {
                    $errors[] = $meta['short'] . ': ' . $check['message'];
                    continue;
                }
                $name = $field . '_' . bin2hex(random_bytes(12)) . '.' . $check['extension'];
                if (move_uploaded_file($_FILES[$field]['tmp_name'], $privateDir . $name)) {
                    @chmod($privateDir . $name, 0640);
                    $stored[$field] = $name;
                } else {
                    $errors[] = 'Could not store ' . $meta['short'];
                }
            }
        }

        if (!$errors) {
            try {
                $appNumber     = generateApplicationNumber();
                $receiptNumber = ApplicationHelper::generateReceiptNumber();
                $receiptToken  = ApplicationHelper::generateReceiptToken($appNumber, $formData['parent_email']);
                $amountPaid    = ApplicationHelper::APPLICATION_FEE;
                $payMethod     = $formData['payment_method'];

                if ($payMethod === 'pay_at_school') {
                    $payStatus = 'pending_school_payment';
                    $paidAt    = null;
                } elseif ($payMethod === 'bank_transfer') {
                    $payStatus = 'pending_verification';
                    $paidAt    = null;
                } else {
                    // Paystack Online: Strictly validate that payment was completed before proceeding!
                    $ref = $formData['payment_reference'];
                    $isVerified = ApplicationHelper::isPaymentVerified($ref);
                    if (!$isVerified) {
                        $vRes = paystack_verify_transaction($ref, (float)$amountPaid);
                        if (!empty($vRes['success'])) {
                            ApplicationHelper::recordPaymentVerification($ref, $vRes);
                            $isVerified = true;
                        }
                    }
                    if (!$isVerified) {
                        throw new RuntimeException("PAYMENT_NOT_VERIFIED");
                    }
                    $payStatus = 'paid';
                    $paidAt    = date('Y-m-d H:i:s');
                }

                $db->insert(
                    "INSERT INTO applications (
                        application_number, child_first_name, child_middle_name, child_last_name, child_dob, child_gender,
                        class_applying, academic_session, entry_term, nationality, religion, mother_tongue,
                        blood_group, genotype, has_medical_condition, medical_conditions, has_allergies, allergies_details,
                        parent_title, parent_first_name, parent_last_name, parent_relationship, parent_nin,
                        parent_email, parent_phone, parent_occupation,
                        father_name, father_occupation, father_workplace, father_phone, father_email,
                        mother_name, mother_occupation, mother_workplace, mother_phone, mother_email,
                        guardian_name, guardian_relationship, guardian_phone,
                        address, city, state, lga, country,
                        previous_school, last_class_attended, reason_applying, how_hear,
                        emergency_name, emergency_phone, emergency_relationship,
                        declaration_name, declaration_date,
                        birth_certificate_path, passport_photo_path, documents_path,
                        payment_method, payment_reference, receipt_number, amount_paid, payment_status, receipt_token, paid_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $appNumber, $formData['child_first_name'], $formData['child_middle_name'] ?: null, $formData['child_last_name'], $dob, $formData['child_gender'],
                        $formData['class_applying'], $formData['academic_session'], $formData['entry_term'], $formData['nationality'], $formData['religion'] ?: null, $formData['mother_tongue'] ?: null,
                        $formData['blood_group'] ?: null, $formData['genotype'] ?: null, $formData['has_medical_condition'], $formData['medical_conditions'] ?: null, $formData['has_allergies'], $formData['allergies_details'] ?: null,
                        $formData['parent_title'], $formData['parent_first_name'], $formData['parent_last_name'], $formData['parent_relationship'], $formData['parent_nin'],
                        $formData['parent_email'], $formData['parent_phone'], $formData['parent_occupation'],
                        $formData['father_name'] ?: null, $formData['father_occupation'] ?: null, $formData['father_workplace'] ?: null, $formData['father_phone'] ?: null, $formData['father_email'] ?: null,
                        $formData['mother_name'] ?: null, $formData['mother_occupation'] ?: null, $formData['mother_workplace'] ?: null, $formData['mother_phone'] ?: null, $formData['mother_email'] ?: null,
                        $formData['guardian_name'] ?: null, $formData['guardian_relationship'] ?: null, $formData['guardian_phone'] ?: null,
                        $formData['address'], $formData['city'], $loc['state'] ?? '', $loc['lga'] ?? '', $loc['country'] ?? 'Nigeria',
                        $formData['previous_school'], $formData['last_class_attended'] ?: null, $formData['reason_applying'], $formData['how_hear'],
                        $formData['emergency_name'], $formData['emergency_phone'], $formData['emergency_relationship'],
                        $formData['declaration_name'], $formData['declaration_date'],
                        $stored['birth_certificate'] ?? null, $stored['student_passport'] ?? null, json_encode($stored),
                        $formData['payment_method'], $formData['payment_reference'], $receiptNumber, $amountPaid, $payStatus, $receiptToken, $paidAt
                    ]
                );

                // Dual-write into admissions table so landing page applications immediately appear in Admission Enquiries
                try {
                    $parentFullName = trim(($formData['parent_title'] ? $formData['parent_title'] . ' ' : '') . ($primaryParentFull ?: ($formData['parent_first_name'] . ' ' . $formData['parent_last_name'])));
                    $db->insert(
                        "INSERT INTO admissions (
                            application_number, first_name, middle_name, last_name, date_of_birth, gender,
                            class_applying_for, academic_session, entry_term, nationality, religion, mother_tongue,
                            blood_group, genotype, has_medical_condition, medical_conditions, has_allergies, allergies_details,
                            parent_title, parent_name, parent_relationship, parent_occupation, parent_nin, parent_email, parent_phone,
                            father_name, father_occupation, father_workplace, father_phone, father_email,
                            mother_name, mother_occupation, mother_workplace, mother_phone, mother_email,
                            guardian_name, guardian_relationship, guardian_phone,
                            address, city, state, lga, country,
                            emergency_name, emergency_phone, emergency_relationship,
                            previous_school, last_class_attended, declaration_name, declaration_date,
                            documents_path,
                            payment_method, payment_reference, receipt_number, amount_paid, payment_status, receipt_token, paid_at,
                            status
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')",
                        [
                            $appNumber, $formData['child_first_name'], $formData['child_middle_name'] ?: null, $formData['child_last_name'], $dob, $formData['child_gender'],
                            $formData['class_applying'], $formData['academic_session'], $formData['entry_term'], $formData['nationality'], $formData['religion'] ?: null, $formData['mother_tongue'] ?: null,
                            $formData['blood_group'] ?: null, $formData['genotype'] ?: null, $formData['has_medical_condition'], $formData['medical_conditions'] ?: null, $formData['has_allergies'], $formData['allergies_details'] ?: null,
                            $formData['parent_title'] ?: null, $parentFullName, $formData['parent_relationship'], $formData['parent_occupation'] ?: null, $formData['parent_nin'], $formData['parent_email'], $formData['parent_phone'],
                            $formData['father_name'] ?: null, $formData['father_occupation'] ?: null, $formData['father_workplace'] ?: null, $formData['father_phone'] ?: null, $formData['father_email'] ?: null,
                            $formData['mother_name'] ?: null, $formData['mother_occupation'] ?: null, $formData['mother_workplace'] ?: null, $formData['mother_phone'] ?: null, $formData['mother_email'] ?: null,
                            $formData['guardian_name'] ?: null, $formData['guardian_relationship'] ?: null, $formData['guardian_phone'] ?: null,
                            $formData['address'], $formData['city'] ?: null, $loc['state'] ?? '', $loc['lga'] ?? '', $loc['country'] ?? 'Nigeria',
                            $formData['emergency_name'] ?: null, $formData['emergency_phone'] ?: null, $formData['emergency_relationship'] ?: null,
                            $formData['previous_school'] ?: null, $formData['last_class_attended'] ?: null, $formData['declaration_name'], $formData['declaration_date'],
                            json_encode($stored),
                            $formData['payment_method'], $formData['payment_reference'], $receiptNumber, $amountPaid, $payStatus, $receiptToken, $paidAt
                        ]
                    );
                } catch (Throwable $eAdm) {
                    error_log("apply.php admissions mirror: " . $eAdm->getMessage());
                }

                ApplicationHelper::syncApplicationPayment(
                    $appNumber,
                    $receiptNumber,
                    $formData['payment_reference'],
                    $formData['payment_method'],
                    (float)$amountPaid,
                    $payStatus,
                    trim($formData['child_first_name'] . ' ' . $formData['child_middle_name'] . ' ' . $formData['child_last_name']),
                    trim($formData['parent_title'] . ' ' . $formData['parent_first_name'] . ' ' . $formData['parent_last_name']),
                    $formData['parent_email'],
                    $formData['parent_phone']
                );

                $_SESSION['recent_application_receipts'][] = $appNumber;
                $receiptUrl = BASE_URL . '/public/application-receipt?app=' . urlencode($appNumber) . '&token=' . urlencode($receiptToken);

                $name = e(trim($formData['parent_title'] . ' ' . $formData['parent_last_name']));
                sendEmail($formData['parent_email'], 'Application & Official Receipt - ' . SCHOOL_NAME,
                    "<div style='font-family:Arial,sans-serif;max-width:600px;margin:0 auto'>"
                    . "<h2 style='background:#001440;color:#fff;padding:16px;text-align:center'>Application &amp; Payment Receipt</h2>"
                    . "<p>Dear $name,</p><p>Thank you for applying to <strong>" . e(SCHOOL_NAME) . "</strong>.</p>"
                    . "<ul><li><strong>Application number:</strong> " . e($appNumber) . "</li>"
                    . "<li><strong>Official Receipt:</strong> " . e($receiptNumber) . "</li>"
                    . "<li><strong>Payment Reference:</strong> " . e($formData['payment_reference']) . " (&#8358;" . number_format($amountPaid, 2) . ")</li>"
                    . "<li><strong>Child:</strong> " . e($formData['child_first_name'] . ' ' . $formData['child_last_name']) . "</li>"
                    . "<li><strong>Class:</strong> " . e($formData['class_applying']) . "</li></ul>"
                    . "<p style='text-align:center;margin:20px 0'><a href='" . e($receiptUrl) . "' style='background:#001440;color:#ffd700;padding:12px 20px;text-decoration:none;border-radius:6px;font-weight:bold'>View &amp; Print Official Receipt</a></p>"
                    . "<p>We will contact you within 3-5 working days to schedule an assessment. Questions? Call " . e(school_phone()) . ".</p>"
                    . "<p><strong>Admissions Office</strong><br>" . e(SCHOOL_NAME) . "</p></div>");

                $applied = [
                    'number'         => $appNumber,
                    'receipt'        => $receiptNumber,
                    'reference'      => $formData['payment_reference'],
                    'amount'         => $amountPaid,
                    'payment_status' => $payStatus,
                    'payment_method' => $formData['payment_method'],
                    'email'          => $formData['parent_email'],
                    'receipt_url'    => $receiptUrl
                ];
                $messageType = 'success';
                $_POST = [];
            } catch (RuntimeException $re) {
                foreach ($stored as $f) { if ($f) @unlink(PRIVATE_PATH . 'applications/' . $f); }
                if ($re->getMessage() === 'PAYMENT_NOT_VERIFIED') {
                    $errors[] = "Online Payment Required: You selected online payment via Paystack, but payment of ₦" . number_format(ApplicationHelper::APPLICATION_FEE, 2) . " has not been verified. Please click 'Pay ₦" . number_format(ApplicationHelper::APPLICATION_FEE, 2) . " on Paystack' before submitting, or select 'Pay at School & Print Application Slip' to pay at the school admissions office.";
                } else {
                    $errors[] = 'An error occurred during submission: ' . $re->getMessage();
                }
            } catch (Exception $e) {
                foreach ($stored as $f) { if ($f) @unlink(PRIVATE_PATH . 'applications/' . $f); }
                error_log('Application error: ' . $e->getMessage());
                $errors[] = 'An error occurred. Please try again or contact us directly.';
            }
        } else {
            foreach ($stored as $f) { if ($f) @unlink(PRIVATE_PATH . 'applications/' . $f); }
        }
    }
    if ($errors) {
        $messageType = 'error';
        $message = implode("\n", $errors);
    }
}
?>

<?php renderApplicationComponentsAssets(); ?>

<!-- Page Header -->
<section class="page-header">
    <div class="container">
        <h1>Online Application</h1>
        <div class="breadcrumb">
            <a href="<?php echo BASE_URL; ?>/">Home</a> / Apply Now
        </div>
    </div>
</section>

<!-- Application Form -->
<section class="application-section">
    <div class="container">
        <?php if ($messageType === 'success'): ?>
        <?php $isSchoolPayment = (($applied['payment_status'] ?? '') === 'pending_school_payment'); ?>
        <div class="success-card">
            <div style="text-align:center">
                <?php if ($isSchoolPayment): ?>
                    <i class="fas fa-file-invoice" style="font-size:3.8rem; color:#d97706; margin-bottom:16px;"></i>
                    <h3 style="color:#001440; font-size:1.45rem;">Application Registered &mdash; Official Application Slip Ready!</h3>
                    <p style="color:#475569; font-size:0.95rem;">Your admission application has been recorded. Please print your official application slip below and take it to the school admissions office to complete payment and validate your child's application.</p>
                    <div style="display:inline-flex; align-items:center; gap:6px; background:#fef3c7; color:#92400e; padding:6px 16px; border-radius:999px; font-weight:700; font-size:0.85rem; margin-bottom:16px;">
                        <i class="fas fa-clock"></i> Payment Pending &mdash; Pay at School Admissions Office
                    </div>
                <?php else: ?>
                    <i class="fas fa-check-circle" style="font-size:3.8rem; color:#16a34a; margin-bottom:16px;"></i>
                    <h3 style="color:#001440; font-size:1.45rem;">Application Submitted &amp; Fee Payment Verified!</h3>
                    <p style="color:#475569; font-size:0.95rem;">Thank you! Your application and payment have been successfully verified.</p>
                    <div style="display:inline-flex; align-items:center; gap:6px; background:#dcfce7; color:#15803d; padding:6px 16px; border-radius:999px; font-weight:700; font-size:0.85rem; margin-bottom:16px;">
                        <i class="fas fa-shield-alt"></i> Official Receipt Issued
                    </div>
                <?php endif; ?>

                <?php if (!empty($applied)): ?>
                <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px; background:#f8fafc; border:1px solid #cbd5e1; border-radius:12px; padding:16px; margin:18px 0; text-align:left;">
                    <div>
                        <div style="font-size:0.75rem; color:#64748b; text-transform:uppercase; font-weight:700;">Application Number</div>
                        <div style="font-size:1.05rem; font-weight:800; color:#001440;"><?php echo e($applied['number']); ?></div>
                    </div>
                    <div>
                        <div style="font-size:0.75rem; color:#64748b; text-transform:uppercase; font-weight:700;">Document Ref / Receipt</div>
                        <div style="font-size:0.95rem; font-weight:700; color:#0f172a;"><?php echo e($applied['receipt']); ?></div>
                    </div>
                    <div>
                        <div style="font-size:0.75rem; color:#64748b; text-transform:uppercase; font-weight:700;">Amount <?php echo $isSchoolPayment ? 'Payable' : 'Paid'; ?></div>
                        <div style="font-size:1.05rem; font-weight:800; color:<?php echo $isSchoolPayment ? '#d97706' : '#15803d'; ?>;">&#8358;<?php echo number_format($applied['amount'], 2); ?></div>
                    </div>
                </div>

                <?php if ($isSchoolPayment): ?>
                <div style="background:#fffbeb; border:1px solid #fde68a; border-radius:12px; padding:18px 20px; text-align:left; margin:18px 0;">
                    <div style="font-weight:800; color:#001440; font-size:0.95rem; margin-bottom:8px;">
                        <i class="fas fa-university" style="color:#660033;"></i> Next Steps to Complete Admission &amp; Validate Application:
                    </div>
                    <ol style="margin:0; padding-left:20px; font-size:0.88rem; color:#334155; line-height:1.65;">
                        <li>Click <strong>Print Official Admission Application Slip</strong> below and print or save the PDF slip.</li>
                        <li>Take the printed slip to St. Benedict's Early Years British Academy Admissions Office (Plot 560 A A Ngbowo street New G.R.A TRANS- EKULU, Enugu.).</li>
                        <li>Pay the <strong>&#8358;<?php echo number_format(ApplicationHelper::APPLICATION_FEE, 0); ?></strong> form fee via POS / Cash at the bursary or via bank transfer to Zenith Bank: <strong>1310057496</strong> (St. Benedict's Early Years British Academy).</li>
                        <li>The Admissions Office validates the application and confirms the child's entrance interview schedule with teachers.</li>
                    </ol>
                </div>
                <?php endif; ?>

                <p>We have sent a copy of this confirmation to <strong><?php echo e($applied['email']); ?></strong>.</p>
                <?php endif; ?>
            </div>
            <div style="margin-top: 26px; display:flex; justify-content:center; gap:12px; flex-wrap:wrap;">
                <?php if (!empty($applied['receipt_url'])): ?>
                <a href="<?php echo e($applied['receipt_url']); ?>" target="_blank" class="btn btn-primary" style="background:#001440; color:#FFD700; font-weight:700; padding:12px 24px;">
                    <i class="fas fa-print"></i> <?php echo $isSchoolPayment ? 'Print Official Admission Application Slip (PDF)' : 'View &amp; Print Official Receipt'; ?>
                </a>
                <?php endif; ?>
                <a href="<?php echo BASE_URL; ?>/" class="btn btn-primary">Return to Home</a>
                <a href="apply" class="btn btn-outline">Submit Another Application</a>
            </div>
        </div>
        <?php else: ?>

        <?php if ($message): ?>
        <div class="alert alert-<?php echo e($messageType); ?>" role="alert">
            <ul style="margin:0;padding-left:18px"><?php foreach (explode("\n", $message) as $line): ?><li><?php echo e($line); ?></li><?php endforeach; ?></ul>
        </div>
        <?php endif; ?>

        <?php renderAdmissionFeeScheduleCard(true); ?>

        <div class="application-progress">
            <div class="progress-step active">
                <span class="step-number">1</span>
                <span class="step-label">Child's Information</span>
            </div>
            <div class="progress-step">
                <span class="step-number">2</span>
                <span class="step-label">Parents / Guardians</span>
            </div>
            <div class="progress-step">
                <span class="step-number">3</span>
                <span class="step-label">School, Health &amp; Emergency</span>
            </div>
            <div class="progress-step">
                <span class="step-number">4</span>
                <span class="step-label">Documents, Payment &amp; Declaration</span>
            </div>
        </div>

        <div class="application-card">
            <form method="POST" enctype="multipart/form-data" id="applicationForm" novalidate>
                <?php echo csrf_field(); ?>
                <div style="position:absolute;left:-9999px" aria-hidden="true"><label>Leave this empty <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                <!-- Step 1: Class Applying For & Child's Personal Information -->
                <div class="form-step active" id="step1">
                    <h3><i class="fas fa-child"></i> 1. Class Applying For &amp; Child's Personal Information</h3>

                    <!-- Optional Child Passport Photograph Upload with Live Preview -->
                    <div class="child-passport-card" id="childPassportCard">
                        <div class="passport-avatar-wrap">
                            <div class="passport-avatar-box" id="passportAvatarBox">
                                <img id="passportLivePreviewImg" src="" alt="Child Passport Preview" style="display:none;">
                                <div id="passportPlaceholderBox" class="passport-placeholder-box">
                                    <i class="fas fa-camera"></i>
                                    <span>Passport Photo</span>
                                </div>
                            </div>
                        </div>
                        <div class="passport-details-wrap">
                            <label class="passport-input-title" for="child_passport_photo">
                                <i class="fas fa-id-badge"></i> Child's Passport Photograph <span style="color:#64748b; font-weight:500; font-size:0.85rem;">(Optional)</span>
                            </label>
                            <p class="passport-input-hint">
                                Optional: You may upload a recent color passport photograph of the child (JPG or PNG, max 5MB). You can also submit without uploading a photo now.
                            </p>
                            <div class="passport-action-controls">
                                <label for="child_passport_photo" class="btn-passport-pick">
                                    <i class="fas fa-upload"></i> Choose Passport Photograph
                                </label>
                                <input type="file" id="child_passport_photo" name="child_passport_photo" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="passport-hidden-input">
                                <span id="passportSelectedFilename" class="passport-filename-label">No photo chosen (Optional)</span>
                                <button type="button" id="clearPassportPhotoBtn" class="btn-passport-clear" style="display:none;">
                                    <i class="fas fa-times"></i> Remove
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="class_applying">Class Applying For *</label>
                            <select id="class_applying" name="class_applying" class="form-control" required>
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $class): ?>
                                <option value="<?php echo e($class['class_name']); ?>"
                                    <?php echo ($_POST['class_applying'] ?? '') === $class['class_name'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars(trim($class['class_name'] . ' ' . ($class['section'] ?? ''))); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="academic_session">Academic Session</label>
                            <select id="academic_session" name="academic_session" class="form-control">
                                <option value="2026/2027" <?php echo (($_POST['academic_session'] ?? '2026/2027') === '2026/2027') ? 'selected' : ''; ?>>2026/2027 Session</option>
                                <option value="2025/2026" <?php echo (($_POST['academic_session'] ?? '') === '2025/2026') ? 'selected' : ''; ?>>2025/2026 Session</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="entry_term">Entry Term</label>
                            <select id="entry_term" name="entry_term" class="form-control">
                                <option value="First Term" <?php echo (($_POST['entry_term'] ?? 'First Term') === 'First Term') ? 'selected' : ''; ?>>First Term (September)</option>
                                <option value="Second Term" <?php echo (($_POST['entry_term'] ?? '') === 'Second Term') ? 'selected' : ''; ?>>Second Term (January)</option>
                                <option value="Third Term" <?php echo (($_POST['entry_term'] ?? '') === 'Third Term') ? 'selected' : ''; ?>>Third Term (April)</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="child_last_name">Surname *</label>
                            <input type="text" id="child_last_name" name="child_last_name"
                                   value="<?php echo htmlspecialchars($_POST['child_last_name'] ?? ''); ?>"
                                   class="form-control" placeholder="Enter child's surname" required>
                        </div>

                        <div class="form-group">
                            <label for="child_first_name">First Name *</label>
                            <input type="text" id="child_first_name" name="child_first_name"
                                   value="<?php echo htmlspecialchars($_POST['child_first_name'] ?? ''); ?>"
                                   class="form-control" placeholder="Enter child's first name" required>
                        </div>

                        <div class="form-group">
                            <label for="child_middle_name">Middle Name</label>
                            <input type="text" id="child_middle_name" name="child_middle_name"
                                   value="<?php echo htmlspecialchars($_POST['child_middle_name'] ?? ''); ?>"
                                   class="form-control" placeholder="Optional">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="child_gender">Gender *</label>
                            <select id="child_gender" name="child_gender" class="form-control" required>
                                <option value="">Select Gender</option>
                                <option value="male" <?php echo ($_POST['child_gender'] ?? '') === 'male' ? 'selected' : ''; ?>>Male</option>
                                <option value="female" <?php echo ($_POST['child_gender'] ?? '') === 'female' ? 'selected' : ''; ?>>Female</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="child_dob">Date of Birth *</label>
                            <input type="date" id="child_dob" name="child_dob"
                                   value="<?php echo htmlspecialchars($_POST['child_dob'] ?? ''); ?>"
                                   class="form-control" required
                                   max="<?php echo date('Y-m-d'); ?>">
                        </div>

                        <div class="form-group">
                            <label for="child_age">Age</label>
                            <input type="text" id="child_age" name="child_age" class="form-control" placeholder="Auto-calculated from DOB" readonly>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="nationality">Nationality *</label>
                            <input type="text" id="nationality" name="nationality"
                                   value="<?php echo htmlspecialchars($_POST['nationality'] ?? 'Nigerian'); ?>"
                                   class="form-control" placeholder="e.g. Nigerian" required>
                        </div>

                        <div class="form-group">
                            <label for="religion">Religion</label>
                            <select id="religion" name="religion" class="form-control">
                                <option value="">Select Religion</option>
                                <?php foreach (['Christianity', 'Islam', 'Other'] as $rel): ?>
                                    <option value="<?php echo $rel; ?>" <?php echo (($_POST['religion'] ?? '') === $rel) ? 'selected' : ''; ?>><?php echo $rel; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="mother_tongue">Mother Tongue</label>
                            <input type="text" id="mother_tongue" name="mother_tongue"
                                   value="<?php echo htmlspecialchars($_POST['mother_tongue'] ?? ''); ?>"
                                   class="form-control" placeholder="e.g. Igbo, Yoruba, Hausa, English">
                        </div>
                    </div>

                    <div class="form-group">
                        <?php location_fields($_POST, ''); ?>
                    </div>

                    <div class="form-row">
                        <div class="form-group" style="flex:2;">
                            <label for="address">Home Address *</label>
                            <textarea id="address" name="address" class="form-control" rows="2" placeholder="Enter complete residential home address" required><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                        </div>
                        <div class="form-group" style="flex:1;">
                            <label for="city">City / Town</label>
                            <input type="text" id="city" name="city"
                                   value="<?php echo htmlspecialchars($_POST['city'] ?? ''); ?>"
                                   class="form-control" placeholder="e.g. Enugu">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="blood_group">Blood Group (Optional)</label>
                            <select id="blood_group" name="blood_group" class="form-control">
                                <option value="">Optional</option>
                                <?php foreach (['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'] as $bg): ?>
                                    <option value="<?php echo $bg; ?>" <?php echo (($_POST['blood_group'] ?? '') === $bg) ? 'selected' : ''; ?>><?php echo $bg; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="genotype">Genotype (Optional)</label>
                            <select id="genotype" name="genotype" class="form-control">
                                <option value="">Optional</option>
                                <?php foreach (['AA', 'AS', 'AC', 'SS'] as $gt): ?>
                                    <option value="<?php echo $gt; ?>" <?php echo (($_POST['genotype'] ?? '') === $gt) ? 'selected' : ''; ?>><?php echo $gt; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-navigation">
                        <button type="button" class="btn btn-primary" onclick="nextStep(1)">
                            Next Step <i class="fas fa-arrow-right"></i>
                        </button>
                    </div>
                </div>

                <!-- Step 2: Parents' / Guardians' Information -->
                <div class="form-step" id="step2">
                    <h3><i class="fas fa-users"></i> 2. Parents' / Guardians' Information</h3>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="parent_nin">Parent / Guardian NIN (11 Digits) *</label>
                            <input type="text" id="parent_nin" name="parent_nin"
                                   value="<?php echo htmlspecialchars($_POST['parent_nin'] ?? ''); ?>"
                                   class="form-control" placeholder="Enter 11-digit National ID Number"
                                   pattern="[0-9]{11}" maxlength="11" inputmode="numeric" required>
                            <small class="form-text" style="color:#660033; font-weight:600;">Mandatory — 11-digit National Identification Number (NIN).</small>
                        </div>
                        <div class="form-group">
                            <label for="parent_email">Primary Email Address (for Receipt) *</label>
                            <input type="email" id="parent_email" name="parent_email"
                                   value="<?php echo htmlspecialchars($_POST['parent_email'] ?? ''); ?>"
                                   class="form-control" placeholder="parent@example.com" required>
                        </div>
                        <div class="form-group">
                            <label for="parent_phone">Primary Phone Number (11 Digits) *</label>
                            <input type="tel" id="parent_phone" name="parent_phone"
                                   value="<?php echo htmlspecialchars($_POST['parent_phone'] ?? ''); ?>"
                                   class="form-control" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits"
                                   placeholder="08012345678" required>
                            <small class="form-text text-muted">Must be exactly 11 digits (e.g. 08012345678)</small>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="parent_passport_photo">Parent / Guardian Photograph <span style="color:#64748b; font-weight:400;">(Optional — JPG or PNG, max 5MB)</span></label>
                        <input type="file" id="parent_passport_photo" name="parent_passport_photo" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="form-control">
                    </div>

                    <h4 style="margin:20px 0 12px; color:#001440; font-size:0.98rem; border-bottom:2px solid #f1f5f9; padding-bottom:6px;">Father's Details</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="father_name">Name</label>
                            <input type="text" id="father_name" name="father_name" value="<?php echo htmlspecialchars($_POST['father_name'] ?? ''); ?>" class="form-control" placeholder="Father's full name">
                        </div>
                        <div class="form-group">
                            <label for="father_occupation">Occupation</label>
                            <input type="text" id="father_occupation" name="father_occupation" value="<?php echo htmlspecialchars($_POST['father_occupation'] ?? ''); ?>" class="form-control" placeholder="Occupation">
                        </div>
                        <div class="form-group">
                            <label for="father_workplace">Place of Work</label>
                            <input type="text" id="father_workplace" name="father_workplace" value="<?php echo htmlspecialchars($_POST['father_workplace'] ?? ''); ?>" class="form-control" placeholder="Company / Organization">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="father_phone">Phone Number (11 Digits)</label>
                            <input type="tel" id="father_phone" name="father_phone" value="<?php echo htmlspecialchars($_POST['father_phone'] ?? ''); ?>" class="form-control" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits" placeholder="08012345678">
                        </div>
                        <div class="form-group">
                            <label for="father_email">Email Address</label>
                            <input type="email" id="father_email" name="father_email" value="<?php echo htmlspecialchars($_POST['father_email'] ?? ''); ?>" class="form-control" placeholder="father@example.com">
                        </div>
                    </div>

                    <h4 style="margin:20px 0 12px; color:#001440; font-size:0.98rem; border-bottom:2px solid #f1f5f9; padding-bottom:6px;">Mother's Details</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="mother_name">Name</label>
                            <input type="text" id="mother_name" name="mother_name" value="<?php echo htmlspecialchars($_POST['mother_name'] ?? ''); ?>" class="form-control" placeholder="Mother's full name">
                        </div>
                        <div class="form-group">
                            <label for="mother_occupation">Occupation</label>
                            <input type="text" id="mother_occupation" name="mother_occupation" value="<?php echo htmlspecialchars($_POST['mother_occupation'] ?? ''); ?>" class="form-control" placeholder="Occupation">
                        </div>
                        <div class="form-group">
                            <label for="mother_workplace">Place of Work</label>
                            <input type="text" id="mother_workplace" name="mother_workplace" value="<?php echo htmlspecialchars($_POST['mother_workplace'] ?? ''); ?>" class="form-control" placeholder="Company / Organization">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="mother_phone">Phone Number (11 Digits)</label>
                            <input type="tel" id="mother_phone" name="mother_phone" value="<?php echo htmlspecialchars($_POST['mother_phone'] ?? ''); ?>" class="form-control" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits" placeholder="08012345678">
                        </div>
                        <div class="form-group">
                            <label for="mother_email">Email Address</label>
                            <input type="email" id="mother_email" name="mother_email" value="<?php echo htmlspecialchars($_POST['mother_email'] ?? ''); ?>" class="form-control" placeholder="mother@example.com">
                        </div>
                    </div>

                    <h4 style="margin:20px 0 12px; color:#001440; font-size:0.98rem; border-bottom:2px solid #f1f5f9; padding-bottom:6px;">Guardian's Details (If Different)</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="guardian_name">Name</label>
                            <input type="text" id="guardian_name" name="guardian_name" value="<?php echo htmlspecialchars($_POST['guardian_name'] ?? ''); ?>" class="form-control" placeholder="Guardian's full name">
                        </div>
                        <div class="form-group">
                            <label for="guardian_relationship">Relationship</label>
                            <input type="text" id="guardian_relationship" name="guardian_relationship" value="<?php echo htmlspecialchars($_POST['guardian_relationship'] ?? ''); ?>" class="form-control" placeholder="e.g. Aunt, Uncle, Grandparent">
                        </div>
                        <div class="form-group">
                            <label for="guardian_phone">Phone Number (11 Digits)</label>
                            <input type="tel" id="guardian_phone" name="guardian_phone" value="<?php echo htmlspecialchars($_POST['guardian_phone'] ?? ''); ?>" class="form-control" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits" placeholder="08012345678">
                        </div>
                    </div>

                    <div class="form-navigation">
                        <button type="button" class="btn btn-outline" onclick="prevStep(2)">
                            <i class="fas fa-arrow-left"></i> Previous
                        </button>
                        <button type="button" class="btn btn-primary" onclick="nextStep(2)">
                            Next Step <i class="fas fa-arrow-right"></i>
                        </button>
                    </div>
                </div>

                <!-- Step 3: Previous School, Health Information & Emergency Contact -->
                <div class="form-step" id="step3">
                    <h3><i class="fas fa-heartbeat"></i> 3. Previous School, Health Information &amp; Emergency Contact</h3>

                    <h4 style="margin:0 0 12px; color:#001440; font-size:0.98rem; border-bottom:2px solid #f1f5f9; padding-bottom:6px;">Previous School Information</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="previous_school">Name of Previous School (if any)</label>
                            <input type="text" id="previous_school" name="previous_school"
                                   value="<?php echo htmlspecialchars($_POST['previous_school'] ?? ''); ?>"
                                   class="form-control" placeholder="Name of previous school">
                        </div>
                        <div class="form-group">
                            <label for="last_class_attended">Last Class Attended</label>
                            <input type="text" id="last_class_attended" name="last_class_attended"
                                   value="<?php echo htmlspecialchars($_POST['last_class_attended'] ?? ''); ?>"
                                   class="form-control" placeholder="e.g. Pre-Nursery, Nursery 1">
                        </div>
                    </div>

                    <h4 style="margin:20px 0 12px; color:#001440; font-size:0.98rem; border-bottom:2px solid #f1f5f9; padding-bottom:6px;">Health Information</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="has_medical_condition">Does the child have any medical condition?</label>
                            <select id="has_medical_condition" name="has_medical_condition" class="form-control">
                                <option value="no" <?php echo (($_POST['has_medical_condition'] ?? 'no') === 'no') ? 'selected' : ''; ?>>No</option>
                                <option value="yes" <?php echo (($_POST['has_medical_condition'] ?? '') === 'yes') ? 'selected' : ''; ?>>Yes</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="medical_conditions">If Yes, please specify</label>
                            <input type="text" id="medical_conditions" name="medical_conditions"
                                   value="<?php echo htmlspecialchars($_POST['medical_conditions'] ?? ''); ?>"
                                   class="form-control" placeholder="Specify medical condition (optional)">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="has_allergies">Does the child have any allergies?</label>
                            <select id="has_allergies" name="has_allergies" class="form-control">
                                <option value="no" <?php echo (($_POST['has_allergies'] ?? 'no') === 'no') ? 'selected' : ''; ?>>No</option>
                                <option value="yes" <?php echo (($_POST['has_allergies'] ?? '') === 'yes') ? 'selected' : ''; ?>>Yes</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="allergies_details">If Yes, please state</label>
                            <input type="text" id="allergies_details" name="allergies_details"
                                   value="<?php echo htmlspecialchars($_POST['allergies_details'] ?? ''); ?>"
                                   class="form-control" placeholder="State food, drug, or environmental allergies (optional)">
                        </div>
                    </div>

                    <h4 style="margin:20px 0 12px; color:#001440; font-size:0.98rem; border-bottom:2px solid #f1f5f9; padding-bottom:6px;">Emergency Contact</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="emergency_name">Name *</label>
                            <input type="text" id="emergency_name" name="emergency_name"
                                   value="<?php echo htmlspecialchars($_POST['emergency_name'] ?? ''); ?>"
                                   class="form-control" placeholder="Full name" required>
                        </div>
                        <div class="form-group">
                            <label for="emergency_relationship">Relationship *</label>
                            <input type="text" id="emergency_relationship" name="emergency_relationship"
                                   value="<?php echo htmlspecialchars($_POST['emergency_relationship'] ?? ''); ?>"
                                   class="form-control" placeholder="e.g. Grandparent, Aunt, Uncle" required>
                        </div>
                        <div class="form-group">
                            <label for="emergency_phone">Phone Number (11 Digits) *</label>
                            <input type="tel" id="emergency_phone" name="emergency_phone"
                                   value="<?php echo htmlspecialchars($_POST['emergency_phone'] ?? ''); ?>"
                                   class="form-control" pattern="[0-9]{11}" maxlength="11" inputmode="numeric" title="Phone number must be exactly 11 digits"
                                   placeholder="08012345678" required>
                        </div>
                    </div>

                    <div class="form-navigation">
                        <button type="button" class="btn btn-outline" onclick="prevStep(3)">
                            <i class="fas fa-arrow-left"></i> Previous
                        </button>
                        <button type="button" class="btn btn-primary" onclick="nextStep(3)">
                            Next Step <i class="fas fa-arrow-right"></i>
                        </button>
                    </div>
                </div>

                <!-- Step 4: Documents Submitted, Fee Payment & Parent/Guardian's Declaration -->
                <div class="form-step" id="step4">
                    <h3><i class="fas fa-file-upload"></i> 4. Documents Submitted, Fee Payment &amp; Declaration</h3>

                    <?php renderSequentialDocumentsUploader(); ?>

                    <div style="margin-top: 24px;">
                        <?php renderOnlinePaymentSection(); ?>
                    </div>

                    <div class="terms-section">
                        <h4>Parent / Guardian's Declaration</h4>
                        <div class="checkbox-group">
                            <label class="checkbox-label">
                                <input type="checkbox" name="declaration" required>
                                <span>I hereby certify that the information provided in this application form is true and correct to the best of my knowledge. I agree to abide by the rules and regulations of St. Benedict's Early Years British Academy.</span>
                            </label>
                        </div>
                        <div class="form-row" style="margin-top:14px;">
                            <div class="form-group">
                                <label for="declaration_name">Parent / Guardian's Name *</label>
                                <input type="text" id="declaration_name" name="declaration_name"
                                       value="<?php echo htmlspecialchars($_POST['declaration_name'] ?? ''); ?>"
                                       class="form-control" placeholder="Type your full name as digital signature" required>
                            </div>
                            <div class="form-group">
                                <label for="declaration_date">Date</label>
                                <input type="date" id="declaration_date" name="declaration_date"
                                       value="<?php echo htmlspecialchars($_POST['declaration_date'] ?? date('Y-m-d')); ?>"
                                       class="form-control">
                            </div>
                        </div>
                    </div>

                    <div class="form-navigation">
                        <button type="button" class="btn btn-outline" onclick="prevStep(4)">
                            <i class="fas fa-arrow-left"></i> Previous
                        </button>
                        <?php if (function_exists('turnstile_widget')) echo turnstile_widget('light', 'apply'); ?>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-paper-plane"></i> Submit Application &amp; Generate Receipt
                        </button>
                    </div>
                </div>
            </form>
        </div>
        <?php endif; ?>
    </div>
</section>

<style>
/* Step 1 Child Passport Card */
.child-passport-card {
    display: flex;
    align-items: center;
    gap: 22px;
    background: #f8fafc;
    border: 1px solid #cbd5e1;
    border-radius: 14px;
    padding: 18px 22px;
    margin-bottom: 24px;
    box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
}
.passport-avatar-wrap {
    flex-shrink: 0;
}
.passport-avatar-box {
    width: 110px;
    height: 130px;
    border: 2px dashed #94a3b8;
    border-radius: 12px;
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: hidden;
    position: relative;
    box-shadow: inset 0 2px 6px rgba(0,0,0,0.05);
}
.passport-avatar-box img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.passport-placeholder-box {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 8px;
    color: #64748b;
}
.passport-placeholder-box i {
    font-size: 2rem;
    color: #94a3b8;
    margin-bottom: 6px;
}
.passport-placeholder-box span {
    font-size: 0.72rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #475569;
}
.passport-details-wrap {
    flex: 1;
}
.passport-input-title {
    font-size: 1rem;
    font-weight: 700;
    color: #001440;
    margin-bottom: 4px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.passport-input-hint {
    font-size: 0.85rem;
    color: #475569;
    margin-bottom: 12px;
    line-height: 1.45;
}
.passport-action-controls {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
}
.btn-passport-pick {
    background: #001440;
    color: #FFD700;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 0.85rem;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    transition: all 0.2s ease;
    margin-bottom: 0;
}
.btn-passport-pick:hover {
    background: #001440;
    color: #ffffff;
}
.passport-hidden-input {
    display: none;
}
.passport-filename-label {
    font-size: 0.82rem;
    color: #64748b;
    font-weight: 600;
}
.btn-passport-clear {
    background: #fef2f2;
    color: #dc2626;
    border: 1px solid #fecaca;
    padding: 6px 12px;
    border-radius: 6px;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
}
@media (max-width: 640px) {
    .child-passport-card {
        flex-direction: column;
        text-align: center;
        gap: 14px;
    }
    .passport-input-title {
        justify-content: center;
    }
    .passport-action-controls {
        justify-content: center;
    }
}

/* Application Progress */
.application-progress {
    display: flex;
    justify-content: space-between;
    margin: 40px 0;
    position: relative;
}

.application-progress::before {
    content: '';
    position: absolute;
    top: 25px;
    left: 0;
    right: 0;
    height: 2px;
    background: var(--light-gray);
    z-index: 1;
}

.progress-step {
    position: relative;
    z-index: 2;
    background: var(--white);
    text-align: center;
    flex: 1;
}

.step-number {
    display: block;
    width: 50px;
    height: 50px;
    background: var(--light-gray);
    border-radius: 50%;
    margin: 0 auto 10px;
    line-height: 50px;
    font-weight: 700;
    color: var(--gray);
    transition: all 0.3s ease;
}

.step-label {
    font-size: 0.9rem;
    color: var(--gray);
}

.progress-step.active .step-number {
    background: var(--navy);
    color: var(--white);
}

.progress-step.active .step-label {
    color: var(--navy);
    font-weight: 500;
}

.progress-step.completed .step-number {
    background: var(--success);
    color: var(--white);
}

/* Application Card */
.application-card {
    background: var(--white);
    border-radius: 20px;
    padding: 40px;
    box-shadow: var(--shadow-lg);
    margin-bottom: 40px;
}

.form-step {
    display: none;
}

.form-step.active {
    display: block;
    animation: fadeIn 0.5s ease;
}

@keyframes fadeIn {
    from { opacity: 0; transform: translateY(20px); }
    to { opacity: 1; transform: translateY(0); }
}

.form-step h3 {
    color: var(--navy);
    margin-bottom: 25px;
    padding-bottom: 15px;
    border-bottom: 2px solid var(--gold);
}

.form-step h3 i {
    color: var(--gold);
    margin-right: 10px;
}

.info-text {
    color: var(--info);
    background: rgba(23, 162, 184, 0.1);
    padding: 10px 15px;
    border-radius: 8px;
    margin-bottom: 20px;
}

.form-navigation {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    margin-top: 30px;
    padding-top: 20px;
    border-top: 1px solid var(--light-gray);
    flex-wrap: wrap;
}

.form-navigation .btn,
.form-navigation button {
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 8px !important;
    padding: 10px 22px !important;
    font-size: 0.9rem !important;
    font-weight: 600 !important;
    line-height: 1.4 !important;
    min-height: auto !important;
    height: auto !important;
    border-radius: 8px !important;
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08) !important;
    transition: all 0.2s ease !important;
    cursor: pointer !important;
}

.form-navigation .btn-outline {
    background: #ffffff !important;
    border: 1.5px solid #cbd5e1 !important;
    color: #334155 !important;
}

.form-navigation .btn-outline:hover:not(:disabled) {
    background: #f1f5f9 !important;
    border-color: #94a3b8 !important;
    color: #0f172a !important;
    transform: translateY(-1px) !important;
    box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1) !important;
}

.form-navigation .btn-primary {
    background: #001440 !important;
    border: 1.5px solid #001440 !important;
    color: #ffffff !important;
}

.form-navigation .btn-primary:hover:not(:disabled) {
    background: #001440 !important;
    border-color: #001440 !important;
    color: #ffffff !important;
    transform: translateY(-1px) !important;
    box-shadow: 0 4px 10px rgba(0, 20, 64, 0.25) !important;
}

.form-navigation .btn-success {
    background: #16a34a !important;
    border: 1.5px solid #15803d !important;
    color: #ffffff !important;
}

.form-navigation .btn-success:hover:not(:disabled) {
    background: #15803d !important;
    border-color: #166534 !important;
    color: #ffffff !important;
    transform: translateY(-1px) !important;
    box-shadow: 0 4px 10px rgba(22, 163, 74, 0.3) !important;
}

/* Terms Section */
.terms-section {
    background: var(--light-gray);
    border-radius: 15px;
    padding: 20px;
    margin-top: 20px;
}

.terms-section h4 {
    color: var(--navy);
    margin-bottom: 15px;
}

.checkbox-group {
    display: flex;
    flex-direction: column;
    gap: 10px;
}

.checkbox-label {
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: pointer;
}

.checkbox-label input[type="checkbox"] {
    width: 18px;
    height: 18px;
    cursor: pointer;
}

/* Success Card */
.success-card {
    background: var(--white);
    border-radius: 20px;
    padding: 50px;
    box-shadow: var(--shadow-lg);
    text-align: center;
    max-width: 800px;
    margin: 40px auto;
}

.success-card h3 {
    color: var(--navy);
    margin: 20px 0 10px;
}

.success-card p {
    color: var(--gray);
    margin-bottom: 10px;
}

/* Responsive */
@media (max-width: 768px) {
    .application-progress {
        flex-direction: column;
        gap: 15px;
    }

    .application-progress::before {
        display: none;
    }

    .progress-step {
        display: flex;
        align-items: center;
        gap: 15px;
    }

    .step-number {
        margin: 0;
    }

    .application-card {
        padding: 20px;
    }

    .form-navigation {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }

    .form-navigation button,
    .form-navigation .btn {
        width: 100% !important;
        justify-content: center !important;
    }
}
</style>

<script nonce="<?php echo CSP_NONCE; ?>">
let currentStep = 1;

// Step 1 Child Passport Photo Live Preview & Sync
document.addEventListener('DOMContentLoaded', function() {
    const passportInput = document.getElementById('child_passport_photo');
    const liveImg = document.getElementById('passportLivePreviewImg');
    const placeholder = document.getElementById('passportPlaceholderBox');
    const filenameLabel = document.getElementById('passportSelectedFilename');
    const clearBtn = document.getElementById('clearPassportPhotoBtn');
    const avatarBox = document.getElementById('passportAvatarBox');

    if (passportInput) {
        passportInput.addEventListener('change', function() {
            if (this.files && this.files[0]) {
                const file = this.files[0];
                if (file.size > 5 * 1024 * 1024) {
                    alert('Photo file size exceeds 5MB limit. Please select a smaller photo.');
                    this.value = '';
                    return;
                }
                const reader = new FileReader();
                reader.onload = function(e) {
                    liveImg.src = e.target.result;
                    liveImg.style.display = 'block';
                    placeholder.style.display = 'none';
                    avatarBox.style.border = '2px solid #001440';
                    filenameLabel.textContent = file.name + ' (' + Math.round(file.size / 1024) + ' KB)';
                    clearBtn.style.display = 'inline-block';


                };
                reader.readAsDataURL(file);
            }
        });
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', function() {
            if (passportInput) passportInput.value = '';
            liveImg.src = '';
            liveImg.style.display = 'none';
            placeholder.style.display = 'flex';
            avatarBox.style.border = '2px dashed #94a3b8';
            filenameLabel.textContent = 'No photo chosen yet';
            clearBtn.style.display = 'none';
        });
    }

    // Auto-calculate Child Age from Date of Birth
    const dobInput = document.getElementById('child_dob');
    const ageInput = document.getElementById('child_age');
    function updateChildAge() {
        if (!dobInput || !ageInput || !dobInput.value) {
            if (ageInput) ageInput.value = '';
            return;
        }
        const dob = new Date(dobInput.value);
        const today = new Date();
        if (isNaN(dob.getTime()) || dob > today) {
            ageInput.value = '';
            return;
        }
        let years = today.getFullYear() - dob.getFullYear();
        let months = today.getMonth() - dob.getMonth();
        if (today.getDate() < dob.getDate()) months--;
        if (months < 0) { years--; months += 12; }
        ageInput.value = years > 0
            ? years + (years === 1 ? ' yr' : ' yrs') + (months > 0 ? ', ' + months + ' mo' : '')
            : months + (months === 1 ? ' month' : ' months');
    }
    if (dobInput) {
        dobInput.addEventListener('change', updateChildAge);
        updateChildAge();
    }
    ['parent_nin', 'parent_phone', 'father_phone', 'mother_phone', 'guardian_phone', 'emergency_phone'].forEach(function(fid) {
        const el = document.getElementById(fid);
        if (el) {
            el.addEventListener('input', function() {
                this.value = this.value.replace(/\D+/g, '').slice(0, 11);
            });
        }
    });

    // Guard on Form Submission: Validate declaration, steps, payment, and submit cleanly
    const appForm = document.getElementById('applicationForm');
    if (appForm) {
        appForm.addEventListener('submit', function(e) {
            // 1. Check Parent/Guardian Declaration checkbox & Name
            const decl = appForm.querySelector('input[name="declaration"]');
            const declName = document.getElementById('declaration_name');
            if (decl && !decl.checked) {
                e.preventDefault();
                alert("Please accept the Parent / Guardian's Declaration checkbox before submitting.");
                decl.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }
            if (declName && !declName.value.trim()) {
                e.preventDefault();
                alert("Please enter Parent / Guardian's Name in the Declaration section.");
                declName.focus();
                return false;
            }

            // 2. Validate all steps 1-3
            for (let s = 1; s <= 3; s++) {
                if (!validateStep(s)) {
                    e.preventDefault();
                    document.querySelectorAll('.form-step').forEach(st => st.classList.remove('active'));
                    document.getElementById('step' + s)?.classList.add('active');
                    currentStep = s;
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    return false;
                }
            }

            // 3. Payment verification check
            const selectedMethodRadio = document.querySelector('input[name="payment_method"]:checked');
            const methodVal = selectedMethodRadio ? selectedMethodRadio.value : 'paystack_card';
            const verifiedUi = document.getElementById('input_payment_verified_ui')?.value;

            const isOnlineMethod = (methodVal.indexOf('paystack') !== -1 || methodVal === 'online_card');

            if (isOnlineMethod && verifiedUi !== '1') {
                e.preventDefault();
                const choice = confirm(
                    "Online Payment Required Before Submission:\n\n" +
                    "You have selected online payment via Paystack, but payment of ₦<?php echo number_format(ApplicationHelper::APPLICATION_FEE, 0); ?> has not been made or verified yet.\n\n" +
                    "• Click 'OK' to switch to 'Pay at School & Print Application Slip' now so you can submit immediately and pay at the school.\n" +
                    "• Click 'Cancel' to pay online with Paystack before submitting."
                );

                if (choice) {
                    const schoolRadio = document.querySelector('input[name="payment_method"][value="pay_at_school"]');
                    if (schoolRadio) {
                        const opt = schoolRadio.closest('.pay-method-option');
                        if (opt) {
                            opt.click();
                        } else {
                            schoolRadio.checked = true;
                            const payStatusInp = document.getElementById('input_payment_status');
                            if (payStatusInp) payStatusInp.value = 'pending_school_payment';
                        }
                    }
                    setTimeout(function() {
                        const submitBtn = appForm.querySelector('button[type="submit"]');
                        if (submitBtn) {
                            submitBtn.disabled = true;
                            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting Application...';
                        }
                        appForm.submit();
                    }, 100);
                    return true;
                } else {
                    const paySec = document.getElementById('onlinePaymentSection');
                    if (paySec) {
                        paySec.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                    return false;
                }
            }

            // 4. Submission visual feedback
            const submitBtn = appForm.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting Application...';
            }
        });
    }
});

function nextStep(step) {
    if (!validateStep(step)) {
        return;
    }

    document.getElementById(`step${step}`).classList.remove('active');
    document.getElementById(`step${step + 1}`).classList.add('active');

    document.querySelectorAll('.progress-step')[step].classList.add('completed');
    document.querySelectorAll('.progress-step')[step + 1].classList.add('active');

    currentStep = step + 1;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function prevStep(step) {
    document.getElementById(`step${step}`).classList.remove('active');
    document.getElementById(`step${step - 1}`).classList.add('active');

    document.querySelectorAll('.progress-step')[step - 1].classList.remove('completed');
    document.querySelectorAll('.progress-step')[step - 1].classList.add('active');
    document.querySelectorAll('.progress-step')[step].classList.remove('active');

    currentStep = step - 1;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function validateStep(step) {
    switch(step) {
        case 1: {
            const childFirst = document.getElementById('child_first_name').value.trim();
            const childLast = document.getElementById('child_last_name').value.trim();
            const childDob = document.getElementById('child_dob').value;
            const childGender = document.getElementById('child_gender').value;
            const classApply = document.getElementById('class_applying').value;
            const address = document.getElementById('address').value.trim();
            const state = document.getElementById('loc_state') ? document.getElementById('loc_state').value : '';
            const abroad = state === '__other';

            if (!childLast || !childFirst || !childDob || !childGender || !classApply || !address || !state) {
                alert('Please fill in all required Child Personal Information fields (Class, Surname, First Name, Gender, Date of Birth, State of Origin, and Home Address).');
                return false;
            }
            if (abroad && (!document.getElementById('loc_country').value.trim() || !document.getElementById('loc_state_other').value.trim())) {
                alert('Please enter your country and state/province/region');
                return false;
            }
            if (!abroad && document.getElementById('loc_lga') && !document.getElementById('loc_lga').value) {
                alert('Please select your local government area');
                return false;
            }
            const dob = new Date(childDob);
            const today = new Date();
            if (dob > today) {
                alert('Please enter a valid date of birth');
                return false;
            }
            break;
        }

        case 2: {
            const parentNin = (document.getElementById('parent_nin')?.value || '').replace(/\D+/g, '');
            const parentEmail = document.getElementById('parent_email').value.trim();
            const parentPhone = document.getElementById('parent_phone').value.trim();
            const fatherName = (document.getElementById('father_name')?.value || '').trim();
            const motherName = (document.getElementById('mother_name')?.value || '').trim();
            const guardianName = (document.getElementById('guardian_name')?.value || '').trim();
            const state = document.getElementById('loc_state') ? document.getElementById('loc_state').value : '';
            const abroad = state === '__other';

            if (!/^\d{11}$/.test(parentNin)) {
                alert('Parent / Guardian NIN is mandatory and must be exactly 11 digits.');
                document.getElementById('parent_nin')?.focus();
                return false;
            }
            if (!fatherName && !motherName && !guardianName) {
                alert("Please enter at least one parent or guardian's name (Father, Mother, or Guardian).");
                return false;
            }
            if (!parentEmail || !isValidEmail(parentEmail)) {
                alert('Please enter a valid primary email address.');
                return false;
            }
            if (!parentPhone || !/^\d{11}$/.test(parentPhone.replace(/\D+/g, ''))) {
                alert('Primary phone number must be exactly 11 digits (e.g., 08012345678)');
                return false;
            }
            const optPhones = [
                { id: 'father_phone', label: "Father's phone number" },
                { id: 'mother_phone', label: "Mother's phone number" },
                { id: 'guardian_phone', label: "Guardian's phone number" }
            ];
            for (const op of optPhones) {
                const v = (document.getElementById(op.id)?.value || '').trim();
                if (v && !/^\d{11}$/.test(v.replace(/\D+/g, ''))) {
                    alert(op.label + ' must be exactly 11 digits.');
                    document.getElementById(op.id)?.focus();
                    return false;
                }
            }
            break;
        }

        case 3: {
            const emergName = document.getElementById('emergency_name').value.trim();
            const emergPhone = document.getElementById('emergency_phone').value.trim();
            const emergRelation = document.getElementById('emergency_relationship').value.trim();

            if (!emergName || !emergPhone || !emergRelation) {
                alert('Please fill in all emergency contact fields (Name, Relationship, Phone Number).');
                return false;
            }
            if (!/^\d{11}$/.test(emergPhone.replace(/\D+/g, ''))) {
                alert('Emergency contact phone number must be exactly 11 digits.');
                return false;
            }
            break;
        }
    }

    return true;
}

function isValidEmail(email) {
    const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return re.test(email);
}

function isValidPhone(phone) {
    const re = /^0[789][01]\d{8}$/;
    return re.test(phone);
}
</script>

<?php
$extraJS = ['location-picker.js'];
include '../includes/footer.php';
?>
