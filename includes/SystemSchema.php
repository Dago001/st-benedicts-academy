<?php
/**
 * SystemSchema.php - Database self-healing schema manager for Global Standard School Application
 * Automatically creates and updates tables for:
 * 1. 7-Role Architecture (super_admin, admin, head_teacher, supervisor, teacher, parent, student)
 * 2. New Admission extra fields & student metadata
 * 3. Operational Expenses & Financial Tracking
 * 4. Staff Payroll & Salary Management
 * 5. Fee Deletion Logs & Audit Accountability
 * 6. Student Academic Promotions & Archive
 * 7. Examination Schedules & Timetables
 */
require_once __DIR__ . '/../config/database.php';

class SystemSchema
{
    public static function ensureAll(): void
    {
        static $executed = false;
        if ($executed) {
            return;
        }
        $executed = true;

        try {
            $db = Database::getInstance()->getConnection();

            // 1. Expand users.role column to support all 7 roles
            try {
                $db->exec("ALTER TABLE users MODIFY COLUMN role VARCHAR(30) NOT NULL DEFAULT 'student'");
            } catch (Throwable $e) {}

            // Ensure at least one System Administrator (super_admin) exists
            try {
                $countSuperAdmins = (int)$db->query("SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND deleted_at IS NULL")->fetchColumn();
                if ($countSuperAdmins === 0) {
                    $db->exec("UPDATE users SET role = 'super_admin' WHERE (email = 'admin@stbenedicts.edu.ng' OR username = 'admin') AND deleted_at IS NULL LIMIT 1");
                }
            } catch (Throwable $e) {}

            // Ensure deleted_at, profile_image and must_change_password exist on users
            $userCols = self::getTableColumns($db, 'users');
            if (!in_array('deleted_at', $userCols, true)) {
                $db->exec("ALTER TABLE users ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL");
            }
            if (!in_array('profile_image', $userCols, true)) {
                $db->exec("ALTER TABLE users ADD COLUMN profile_image VARCHAR(255) NULL DEFAULT NULL");
            }
            if (!in_array('must_change_password', $userCols, true)) {
                $db->exec("ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0");
            }

            // Sync public contact/support email, official school address, school motto, and founding year in site_content
            try {
                $db->exec("UPDATE site_content SET content_value = 'support@stbenedictsacademy.com' WHERE content_key = 'school.email'");
                $db->exec("UPDATE site_content SET content_value = 'Plot 560 A A Ngbowo street New G.R.A TRANS- EKULU, Enugu.' WHERE content_key = 'school.address' AND content_value LIKE '%560%' AND content_value NOT LIKE '%Ngbowo%'");
                $db->exec("UPDATE site_content SET content_value = 'Christo Duce, Simul Crescimus' WHERE content_key = 'school.motto' AND (content_value LIKE '%Una Sapientia%' OR content_value LIKE '%Christo Dulce%')");
                $db->exec("UPDATE site_content SET content_value = '2024' WHERE content_key IN ('school.founded_year', 'about.stat1_value') AND content_value = '2010'");
                $db->exec("DELETE FROM site_content WHERE content_key IN ('about.story_lead', 'about.story_p1', 'about.story_p2', 'about.story_title') AND content_value LIKE '%2010%'");
                $db->exec("DELETE FROM site_content WHERE content_key LIKE 'home.prog%' AND (content_value LIKE '%Reception%' OR content_value LIKE '%Year 1%')");
                $db->exec("DELETE FROM site_content WHERE content_key LIKE 'academics.stage%' AND (content_value LIKE '%Reception%' OR content_value LIKE '%Year 1%')");
            } catch (Throwable $e) {}

            // Ensure official school classes, backend subjects & official fee structures exist
            self::ensureOfficialClasses($db);
            self::ensureOfficialSubjects($db);
            self::ensureOfficialFeeStructures($db);

            // 2. Expand students table with extra fields from the New Admission form
            $studentCols = self::getTableColumns($db, 'students');
            $newStudentFields = [
                'official_email'     => "VARCHAR(150) NULL DEFAULT NULL",
                'status'             => "VARCHAR(20) NOT NULL DEFAULT 'active'",
                'admission_date'     => "DATE NULL DEFAULT NULL",
                'category'           => "VARCHAR(50) NULL DEFAULT 'General'",
                'religion'           => "VARCHAR(50) NULL DEFAULT 'Christian'",
                'nationality'        => "VARCHAR(50) NULL DEFAULT 'Nigerian'",
                'medium'             => "VARCHAR(50) NULL DEFAULT 'English'",
                'national_id_number' => "VARCHAR(50) NULL DEFAULT NULL",
                'pen_number'         => "VARCHAR(50) NULL DEFAULT NULL",
                'father_name'        => "VARCHAR(100) NULL DEFAULT NULL",
                'mother_name'        => "VARCHAR(100) NULL DEFAULT NULL",
                'father_occupation'  => "VARCHAR(100) NULL DEFAULT NULL",
                'previous_school'    => "VARCHAR(200) NULL DEFAULT NULL",
                'last_class_studied' => "VARCHAR(50) NULL DEFAULT NULL",
                'tc_number'          => "VARCHAR(50) NULL DEFAULT NULL",
                'transport_fee'      => "DECIMAL(10,2) NOT NULL DEFAULT 0.00",
                'alt_phone'          => "VARCHAR(30) NULL DEFAULT NULL",
                'postal_code'        => "VARCHAR(30) NULL DEFAULT NULL",
                'lga'                => "VARCHAR(100) NULL DEFAULT NULL",
                'state'              => "VARCHAR(100) NULL DEFAULT NULL",
                'archive_year'       => "VARCHAR(30) NULL DEFAULT NULL"
            ];
            foreach ($newStudentFields as $field => $type) {
                if (!in_array($field, $studentCols, true)) {
                    try {
                        $db->exec("ALTER TABLE students ADD COLUMN {$field} {$type}");
                    } catch (Throwable $e) {}
                }
            }

            // 3. Operational Expenses Table
            $db->exec("CREATE TABLE IF NOT EXISTS expenses (
                id INT PRIMARY KEY AUTO_INCREMENT,
                title VARCHAR(200) NOT NULL,
                category VARCHAR(100) NOT NULL DEFAULT 'General',
                amount DECIMAL(12,2) NOT NULL,
                expense_date DATE NOT NULL,
                payment_method VARCHAR(50) NOT NULL DEFAULT 'bank_transfer',
                recipient VARCHAR(150) NULL,
                receipt_path VARCHAR(255) NULL,
                description TEXT NULL,
                recorded_by INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_exp_date (expense_date),
                INDEX idx_exp_cat (category)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // 4. Staff Salary & Payroll Table
            $db->exec("CREATE TABLE IF NOT EXISTS salary_payments (
                id INT PRIMARY KEY AUTO_INCREMENT,
                staff_id INT NOT NULL,
                user_id INT NULL,
                month_year VARCHAR(20) NOT NULL,
                basic_salary DECIMAL(12,2) NOT NULL,
                allowances DECIMAL(12,2) DEFAULT 0.00,
                deductions DECIMAL(12,2) DEFAULT 0.00,
                net_salary DECIMAL(12,2) NOT NULL,
                payment_date DATE NOT NULL,
                payment_method VARCHAR(50) DEFAULT 'bank_transfer',
                reference VARCHAR(100) NULL,
                status ENUM('paid', 'pending', 'cancelled') DEFAULT 'paid',
                remarks TEXT NULL,
                recorded_by INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_sal_month (month_year),
                INDEX idx_sal_staff (staff_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // 5. Fee Deletion Log Table
            $db->exec("CREATE TABLE IF NOT EXISTS fee_deletion_logs (
                id INT PRIMARY KEY AUTO_INCREMENT,
                item_type ENUM('structure', 'payment') NOT NULL,
                item_id INT NOT NULL,
                student_name VARCHAR(150) NULL,
                admission_number VARCHAR(50) NULL,
                amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                reference VARCHAR(100) NULL,
                reason TEXT NOT NULL,
                deleted_by INT NOT NULL,
                deleted_by_name VARCHAR(100) NOT NULL,
                ip_address VARCHAR(45) NULL,
                deleted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_fee_del_type (item_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // 6. Student Academic Promotions Table
            $db->exec("CREATE TABLE IF NOT EXISTS student_promotions (
                id INT PRIMARY KEY AUTO_INCREMENT,
                student_id INT NOT NULL,
                from_class_id INT NOT NULL,
                to_class_id INT NOT NULL,
                from_academic_year VARCHAR(30) NOT NULL,
                to_academic_year VARCHAR(30) NOT NULL,
                status ENUM('promoted', 'retained', 'graduated') NOT NULL DEFAULT 'promoted',
                promoted_by INT NULL,
                promoted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_promo_student (student_id),
                INDEX idx_promo_year (from_academic_year)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // 7. Exam Schedules Table
            $db->exec("CREATE TABLE IF NOT EXISTS exam_schedules (
                id INT PRIMARY KEY AUTO_INCREMENT,
                exam_name VARCHAR(150) NOT NULL,
                term VARCHAR(50) NOT NULL,
                academic_year VARCHAR(30) NOT NULL,
                class_id INT NOT NULL,
                subject_id INT NOT NULL,
                exam_date DATE NOT NULL,
                start_time TIME NOT NULL,
                end_time TIME NOT NULL,
                room VARCHAR(100) NULL,
                max_marks DECIMAL(5,2) DEFAULT 100,
                created_by INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_exam_date (exam_date),
                INDEX idx_exam_class (class_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // 8. Ensure website_popups table for animated public announcement pop-ups
            $db->exec("CREATE TABLE IF NOT EXISTS website_popups (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(180) NOT NULL,
                badge_text VARCHAR(80) NULL,
                message TEXT NULL,
                image_path VARCHAR(255) NULL,
                button_text VARCHAR(80) NULL,
                button_url VARCHAR(255) NULL,
                animation_style VARCHAR(30) NOT NULL DEFAULT 'zoom_bounce',
                display_pages VARCHAR(20) NOT NULL DEFAULT 'home',
                show_delay_ms INT NOT NULL DEFAULT 1200,
                show_once_per_session TINYINT(1) NOT NULL DEFAULT 1,
                starts_at DATE NULL,
                ends_at DATE NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                INDEX idx_popup_active (is_active, starts_at, ends_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

            // 9. Ensure ApplicationHelper schema is also ensured
            if (class_exists('ApplicationHelper') && method_exists('ApplicationHelper', 'ensureSchema')) {
                ApplicationHelper::ensureSchema();
            }

            // 10. Backfill Student Official School Emails (@stbenedictsacademy.com)
            self::backfillStudentOfficialEmails($db);

        } catch (Throwable $e) {
            error_log("SystemSchema::ensureAll error: " . $e->getMessage());
        }
    }

    /**
     * Ensures all students have a valid official email in the domain @stbenedictsacademy.com
     */
    public static function backfillStudentOfficialEmails(PDO $db): int
    {
        $updated = 0;
        try {
            $stmt = $db->query(
                "SELECT s.id, s.admission_number, s.official_email, u.id AS user_id, u.first_name, u.last_name, u.email
                 FROM students s
                 JOIN users u ON s.user_id = u.id
                 WHERE s.official_email IS NULL OR s.official_email = '' OR s.official_email LIKE '%@stbenedicts.edu.ng'"
            );
            $students = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
            foreach ($students as $st) {
                $adm = trim((string)($st['admission_number'] ?? ''));
                $clean = strtolower(preg_replace('/[^a-z0-9]/i', '', $adm));
                if ($clean === '') {
                    $clean = strtolower(preg_replace('/[^a-z0-9]/i', '', ($st['first_name'] ?? '') . '.' . ($st['last_name'] ?? ''))) . $st['id'];
                }
                $officialEmail = $clean . '@stbenedictsacademy.com';

                $uStmt = $db->prepare("UPDATE students SET official_email = ? WHERE id = ?");
                $uStmt->execute([$officialEmail, $st['id']]);

                // Update users.email if it is empty or placeholder domain
                $currentEmail = (string)($st['email'] ?? '');
                if (empty($currentEmail) || strpos($currentEmail, '@stbenedicts.edu.ng') !== false || strpos($currentEmail, 'student.') === 0) {
                    $chk = $db->prepare("SELECT id FROM users WHERE email = ? AND id <> ?");
                    $chk->execute([$officialEmail, $st['user_id']]);
                    if (!$chk->fetch()) {
                        $upU = $db->prepare("UPDATE users SET email = ? WHERE id = ?");
                        $upU->execute([$officialEmail, $st['user_id']]);
                    }
                }
                $updated++;
            }
        } catch (Throwable $e) {
            error_log("backfillStudentOfficialEmails error: " . $e->getMessage());
        }
        return $updated;
    }

    private static function ensureOfficialClasses(PDO $db): void
    {
        try {
            $official = [
                'Day Care', 'Pre-Nursery',
                'Nursery 1', 'Nursery 2',
                'Primary 1', 'Primary 2', 'Primary 3', 'Primary 4', 'Primary 5', 'Primary 6'
            ];
            $year = function_exists('currentAcademicYear') ? currentAcademicYear() : (date('Y') . '-' . (date('Y') + 1));

            foreach ($official as $clsName) {
                $chk = $db->prepare("SELECT id FROM classes WHERE class_name = ? AND is_active = 1 LIMIT 1");
                $chk->execute([$clsName]);
                if (!$chk->fetchColumn()) {
                    $chkAny = $db->prepare("SELECT id FROM classes WHERE class_name = ? ORDER BY id ASC LIMIT 1");
                    $chkAny->execute([$clsName]);
                    $reactivateId = $chkAny->fetchColumn();
                    if ($reactivateId) {
                        $db->prepare("UPDATE classes SET is_active = 1 WHERE id = ?")->execute([$reactivateId]);
                    } else {
                        $ins = $db->prepare("INSERT INTO classes (class_name, section, academic_year, capacity, is_active) VALUES (?, 'A', ?, 30, 1)");
                        $ins->execute([$clsName, $year]);
                    }
                }
            }

            // Safely deduplicate active classes sharing the same (class_name, section)
            // Re-points all student/academic/fee references to the canonical class ID before deactivating duplicates.
            $activeRows = $db->query(
                "SELECT c.id, LOWER(TRIM(c.class_name)) AS norm_name, UPPER(COALESCE(TRIM(c.section), '')) AS norm_sec,
                        (SELECT COUNT(*) FROM students s WHERE s.class_id = c.id) AS student_cnt
                 FROM classes c
                 WHERE c.is_active = 1
                 ORDER BY student_cnt DESC, c.id ASC"
            )->fetchAll(PDO::FETCH_ASSOC);

            $canonicalByKey = [];
            $refTables = ['students', 'subjects', 'attendance', 'results', 'fee_structure', 'homework', 'timetable', 'exams'];
            foreach ($activeRows as $row) {
                $key = $row['norm_name'] . '|' . $row['norm_sec'];
                $cid = (int)$row['id'];
                if (!isset($canonicalByKey[$key])) {
                    $canonicalByKey[$key] = $cid;
                    continue;
                }
                $keepId = $canonicalByKey[$key];
                foreach ($refTables as $tbl) {
                    try {
                        $db->prepare("UPDATE `{$tbl}` SET class_id = ? WHERE class_id = ?")->execute([$keepId, $cid]);
                    } catch (Throwable $eRef) {
                        // Ignore if table doesn't exist or unique key prevents duplicate move
                    }
                }
                $db->prepare("UPDATE classes SET is_active = 0 WHERE id = ?")->execute([$cid]);
            }

            // Safely deactivate legacy placeholder classes (Reception, Year 1, Year 2) only if no students are enrolled in them
            $legacy = ['Reception', 'Year 1', 'Year 2'];
            foreach ($legacy as $oldName) {
                $stmt = $db->prepare("SELECT c.id FROM classes c LEFT JOIN students s ON s.class_id = c.id WHERE c.class_name = ? AND c.is_active = 1 GROUP BY c.id HAVING COUNT(s.id) = 0");
                $stmt->execute([$oldName]);
                foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $oldId) {
                    $up = $db->prepare("UPDATE classes SET is_active = 0 WHERE id = ?");
                    $up->execute([$oldId]);
                }
            }
        } catch (Throwable $e) {
            error_log("SystemSchema::ensureOfficialClasses warning: " . $e->getMessage());
        }
    }

    /**
     * Backend-only seeding of the official school & Report Sheet subjects into `subjects` table.
     */
    private static function ensureOfficialSubjects(PDO $db): void
    {
        try {
            $subjects = [
                // Official 13 End-of-Term Report Sheet Subjects (in exact report sheet order)
                ['ENG', 'English Language', 'English language, comprehension, grammar, and communication'],
                ['MTH', 'Mathematics', 'Mathematics and foundational numeracy'],
                ['IGB', 'Igbo', 'Igbo language and cultural literacy'],
                ['CLR', 'Colouring', 'Early years colouring, motor control, and visual recognition'],
                ['VRB', 'Verbal Reasoning', 'Logical word relationships, comprehension, and verbal aptitude'],
                ['QNT', 'Quantitative Reasoning', 'Numerical logic, patterns, and mathematical reasoning'],
                ['CRK', 'Christian Religious Knowledge', 'Christian faith, scripture, and moral formation'],
                ['BST', 'Basic Science & Technology', 'Foundational science, observation, technology, and discovery'],
                ['CVE', 'Civic Education', 'Citizenship, national values, ethics, and civic responsibility'],
                ['RHY', 'Rhymes', 'Nursery rhymes, rhythm, spoken fluency, and musical expression'],
                ['CMP', 'Computer Science', 'Early digital literacy, computing basics, and ICT skills'],
                ['CCA', 'Cultural/Creative Arts', 'Creative arts, crafts, music, drama, and visual expression'],
                ['SST', 'Social Studies', 'Community, family life, civic awareness, and environment'],
                // Additional core early-years & primary subjects
                ['PHN', 'Phonics', 'Phonemic awareness, letter sounds, and early reading'],
                ['WRT', 'Writing', 'Handwriting, penmanship, and written expression'],
                ['PHE', 'Physical and Health Education', 'Physical fitness, sports, hygiene, and health education'],
            ];

            foreach ($subjects as [$code, $name, $desc]) {
                $chk = $db->prepare("SELECT id FROM subjects WHERE subject_code = ? OR LOWER(subject_name) = LOWER(?) LIMIT 1");
                $chk->execute([$code, $name]);
                if (!$chk->fetchColumn()) {
                    $ins = $db->prepare("INSERT INTO subjects (subject_name, subject_code, description, class_id, is_active) VALUES (?, ?, ?, NULL, 1)");
                    $ins->execute([$name, $code, $desc]);
                }
            }
        } catch (Throwable $e) {
            error_log("SystemSchema::ensureOfficialSubjects warning: " . $e->getMessage());
        }
    }

    /**
     * Removes legacy 2024-2025 demo fee rows (if unreferenced by payments) and seeds
     * the official school fee structure across all active official classes.
     */
    private static function ensureOfficialFeeStructures(PDO $db): void
    {
        try {
            // 1. Update any legacy ₦150,000 Tuition Fee rows to the official ₦45,000 across all years
            $db->exec(
                "UPDATE fee_structure
                 SET amount = 45000.00, description = 'Termly tuition fee'
                 WHERE fee_type = 'Tuition Fee' AND amount = 150000.00"
            );

            // Remove old demo Development Levy (₦50k) and Sports Fee (₦25k) rows across all years when unreferenced
            $db->exec(
                "DELETE fs FROM fee_structure fs
                 LEFT JOIN payments p ON p.fee_structure_id = fs.id
                 WHERE fs.fee_type IN ('Development Levy', 'Sports Fee')
                   AND fs.amount IN (50000.00, 25000.00)
                   AND p.id IS NULL"
            );

            // 2. Seed official fee items for current academic year across all active classes
            $year = function_exists('currentAcademicYear') ? currentAcademicYear() : (date('Y') . '-' . (date('Y') + 1));
            $officialFees = [
                ['Form',                          2000.00,  1, 'Admission application form fee'],
                ['Registration Fee',              10000.00, 1, 'New student registration fee'],
                ['Tuition Fee',                   45000.00, 1, 'Termly tuition fee'],
                ['Development Fee',               2000.00,  1, 'School development levy'],
                ['PTA Levy',                      2000.00,  1, 'Parents Teachers Association levy'],
                ['Exam Fee',                      2000.00,  1, 'Termly examination fee'],
                ['Uniform',                       10000.00, 0, 'Official school uniform'],
                ['1 Pair of Stocking',            1500.00,  0, '1 pair of school stockings'],
                ['1 P.E. Uniform',                9000.00,  0, 'Physical Education uniform'],
                ['1 Friday Wear',                 5000.00,  0, 'Official Friday wear'],
                ['1 Outing Polo',                 5000.00,  0, 'Official school outing polo'],
                ['1 Tie',                         1500.00,  0, 'Official school tie'],
                ['Textbooks / Writing Materials', 36000.00, 0, 'Textbooks and writing materials'],
            ];

            $classes = $db->query("SELECT id FROM classes WHERE is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
            if (!$classes) {
                return;
            }

            $chk = $db->prepare("SELECT id FROM fee_structure WHERE class_id = ? AND fee_type = ? AND academic_year = ? LIMIT 1");
            $ins = $db->prepare("INSERT INTO fee_structure (class_id, fee_type, amount, term, academic_year, is_mandatory, description) VALUES (?, ?, ?, 'Term 1', ?, ?, ?)");

            foreach ($classes as $classId) {
                foreach ($officialFees as [$feeType, $amount, $mandatory, $desc]) {
                    $chk->execute([$classId, $feeType, $year]);
                    if (!$chk->fetchColumn()) {
                        $ins->execute([$classId, $feeType, $amount, $year, $mandatory, $desc]);
                    }
                }
            }
        } catch (Throwable $e) {
            error_log("SystemSchema::ensureOfficialFeeStructures warning: " . $e->getMessage());
        }
    }

    private static function getTableColumns(PDO $db, string $table): array
    {
        try {
            $stmt = $db->query("SHOW COLUMNS FROM `{$table}`");
            return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        } catch (Throwable $e) {
            return [];
        }
    }
}
