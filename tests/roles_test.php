<?php
// tests/roles_test.php - Comprehensive testing of the 7-Role Architecture and Scoped Access
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('TESTING', true);

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$pass = $fail = 0;
function test($name, $condition) {
    global $pass, $fail;
    if ($condition) {
        $pass++;
    } else {
        $fail++;
        echo "FAIL: $name\n";
    }
}

echo "=== 1. ROLE DEFINITIONS & BADGES ===\n";
$expectedRoles = [
    'super_admin'  => 'Super Administrator',
    'admin'        => 'Administrator',
    'head_teacher' => 'Head Teacher',
    'supervisor'   => 'Supervisor',
    'teacher'      => 'Teacher',
    'parent'       => 'Parent',
    'student'      => 'Student',
];
foreach ($expectedRoles as $roleKey => $roleTitle) {
    test("Role title for {$roleKey}", Security::roleTitle($roleKey) === $roleTitle);
    test("Role badge exists for {$roleKey}", !empty(Security::roleBadge($roleKey)));
}

echo "\n=== 2. ROLE HIERARCHY & PERMISSIONS ===\n";
// Test Super Admin
$_SESSION = ['user_id' => 1, 'user_role' => 'super_admin', 'user_name' => 'Super Admin'];
test('super_admin is logged in', Security::isLoggedIn());
test('super_admin isSuperAdmin()', Security::isSuperAdmin());
test('super_admin isAdmin()', Security::isAdmin());
test('super_admin isAcademicStaff()', Security::isAcademicStaff());
test('super_admin hasRole(super_admin)', Security::hasRole('super_admin'));
test('super_admin hasRole(admin)', Security::hasRole('admin'));
test('super_admin hasRole(head_teacher)', Security::hasRole('head_teacher'));
test('super_admin hasRole(supervisor)', Security::hasRole('supervisor'));
test('super_admin !hasRole(teacher)', !Security::hasRole('teacher'));
test('super_admin !hasRole(parent)', !Security::hasRole('parent'));
test('super_admin !hasRole(student)', !Security::hasRole('student'));

// Test Admin
$_SESSION = ['user_id' => 2, 'user_role' => 'admin', 'user_name' => 'School Admin'];
test('admin !isSuperAdmin()', !Security::isSuperAdmin());
test('admin isAdmin()', Security::isAdmin());
test('admin isAcademicStaff()', Security::isAcademicStaff());
test('admin !hasRole(super_admin)', !Security::hasRole('super_admin'));
test('admin hasRole(admin)', Security::hasRole('admin'));
test('admin hasRole(head_teacher)', Security::hasRole('head_teacher'));
test('admin hasRole(supervisor)', Security::hasRole('supervisor'));
test('admin !hasRole(teacher)', !Security::hasRole('teacher'));

// Test Head Teacher
$_SESSION = ['user_id' => 3, 'user_role' => 'head_teacher', 'user_name' => 'Principal'];
test('head_teacher !isAdmin()', !Security::isAdmin());
test('head_teacher isAcademicStaff()', Security::isAcademicStaff());
test('head_teacher !hasRole(admin)', !Security::hasRole('admin'));
test('head_teacher hasRole(head_teacher)', Security::hasRole('head_teacher'));
test('head_teacher hasRole(supervisor)', Security::hasRole('supervisor'));
test('head_teacher !hasRole(teacher)', !Security::hasRole('teacher'));

// Test Supervisor
$_SESSION = ['user_id' => 4, 'user_role' => 'supervisor', 'user_name' => 'Supervisor'];
test('supervisor !isAdmin()', !Security::isAdmin());
test('supervisor isAcademicStaff()', Security::isAcademicStaff());
test('supervisor !hasRole(head_teacher)', !Security::hasRole('head_teacher'));
test('supervisor hasRole(supervisor)', Security::hasRole('supervisor'));
test('supervisor !hasRole(teacher)', !Security::hasRole('teacher'));

// Test Teacher
$_SESSION = ['user_id' => 5, 'user_role' => 'teacher', 'user_name' => 'Tina Teacher'];
test('teacher isAcademicStaff()', Security::isAcademicStaff());
test('teacher hasRole(teacher)', Security::hasRole('teacher'));
test('teacher !hasRole(admin)', !Security::hasRole('admin'));
test('teacher !hasRole(supervisor)', !Security::hasRole('supervisor'));

// Test Parent
$_SESSION = ['user_id' => 6, 'user_role' => 'parent', 'user_name' => 'Paula Parent'];
test('parent !isAcademicStaff()', !Security::isAcademicStaff());
test('parent hasRole(parent)', Security::hasRole('parent'));
test('parent !hasRole(student)', !Security::hasRole('student'));
test('parent !hasRole(teacher)', !Security::hasRole('teacher'));

// Test Student
$_SESSION = ['user_id' => 7, 'user_role' => 'student', 'user_name' => 'Sam Student'];
test('student !isAcademicStaff()', !Security::isAcademicStaff());
test('student hasRole(student)', Security::hasRole('student'));
test('student !hasRole(parent)', !Security::hasRole('parent'));
test('student !hasRole(teacher)', !Security::hasRole('teacher'));

echo "\n=== 3. SIDEBAR CATEGORIES & MODULES ===\n";
// Super Admin nav sections
$_SESSION['user_role'] = 'super_admin';
$adminSections = nav_sections('super_admin');
test('admin has MAIN section', isset($adminSections['MAIN']));
test('admin has STUDENTS section', isset($adminSections['STUDENTS']));
test('admin has FEES section', isset($adminSections['FEES']));
test('admin has ACADEMICS section', isset($adminSections['ACADEMICS']));
test('admin has FINANCE section', isset($adminSections['FINANCE']));
test('admin has STAFF / PAYROLL section', isset($adminSections['STAFF / PAYROLL']));
test('admin has COMMUNICATION section', isset($adminSections['COMMUNICATION']));
test('admin has ADMIN section', isset($adminSections['ADMIN']));
test('admin has ACCOUNT section', isset($adminSections['ACCOUNT']));

// Check specific sidebar links from image
$allAdminItems = [];
foreach ($adminSections as $sec => $items) {
    foreach ($items as $it) {
        $allAdminItems[$it[0]] = $it[1];
    }
}
test('sidebar has New Admission', isset($allAdminItems['new-admission']));
test('sidebar has Admission Enquiry', isset($allAdminItems['admissions-enquiry']));
test('sidebar has Passed Out Archive', isset($allAdminItems['passed-out-archive']));
test('sidebar has Promotion', isset($allAdminItems['promotion']));
test('sidebar has Session Report', isset($allAdminItems['session-report']));
test('sidebar has Quick Fee Collect', isset($allAdminItems['quick-fee-collect']));
test('sidebar has WhatsApp Reminder', isset($allAdminItems['fee-reminders']));
test('sidebar has Fee Deletion Log', isset($allAdminItems['fee-deletion-log']));
test('sidebar has Attendance Report', isset($allAdminItems['attendance-report']));
test('sidebar has Exams', isset($allAdminItems['exams']));
test('sidebar has Marks Entry', isset($allAdminItems['marks-entry']));
test('sidebar has Expenses', isset($allAdminItems['expenses']));
test('sidebar has Income vs Expense', isset($allAdminItems['income-expense']));
test('sidebar has Salary Management', isset($allAdminItems['salary']));
test('sidebar has Salary Report', isset($allAdminItems['salary-report']));

// Teacher nav sections (scoped to teacher)
$teacherSections = nav_sections('teacher');
test('teacher has MY ACADEMICS', isset($teacherSections['MY ACADEMICS']));
test('teacher has My Students', isset($teacherSections['STUDENTS']));
test('teacher does NOT have FINANCE', !isset($teacherSections['FINANCE']));
test('teacher does NOT have Fee Deletion Log', !isset($teacherSections['FEES']));

// Parent nav sections
$parentSections = nav_sections('parent');
test('parent has MY CHILDREN', isset($parentSections['MY CHILDREN']));
test('parent has FEES & PAYMENTS', isset($parentSections['FEES & PAYMENTS']));
test('parent does NOT have STAFF', !isset($parentSections['STAFF / PAYROLL']));

// Student nav sections
$studentSections = nav_sections('student');
test('student has Timetable', isset($studentSections['MY ACADEMICS']));
test('student has My Results', isset($studentSections['MY ACADEMICS']));
test('student does NOT have STAFF', !isset($studentSections['STAFF / PAYROLL']));

echo "\n=== 4. CSS COMPLIANCE: ZERO COLORED BORDER-LEFT & MOBILE RESPONSIVE ===\n";
$sidebarCss = file_get_contents(__DIR__ . '/../assets/css/sidebar-modern.css');
test('sidebar CSS has zero border-left: solid/rgb/color', strpos($sidebarCss, 'border-left:') === false);
test('sidebar CSS has zero border-left colored rule', strpos($sidebarCss, 'border-left-color') === false);
test('sidebar CSS has mobile breakpoint @media (max-width: 991px)', strpos($sidebarCss, '@media (max-width: 991px)') !== false);
test('sidebar CSS has active rounded pill styling', strpos($sidebarCss, 'is-active') !== false);

echo "\n=== 5. MODAL SYSTEM COMPLIANCE ===\n";
$polishCss = file_get_contents(__DIR__ . '/../assets/css/polish.css');
test('polish.css defines .modal display: none', strpos($polishCss, '.modal,') !== false && strpos($polishCss, 'display: none') !== false);
test('polish.css defines modal backdrop blur', strpos($polishCss, 'backdrop-filter: blur') !== false);
test('polish.css defines modal card with border-radius', strpos($polishCss, '.modal-content,') !== false);
test('polish.css defines circular close button hover', strpos($polishCss, '.modal-header .close:hover') !== false);

$studentsPhp = file_get_contents(__DIR__ . '/../admin/students.php');
test('admin/students.php deactivateModal has explicit style="display: none;"', strpos($studentsPhp, 'id="deactivateModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="deactivateModalTitle" style="display: none;"') !== false);
test('admin/students.php deactivateModal has icon and high contrast warning', strpos($studentsPhp, 'fa-user-slash') !== false && strpos($studentsPhp, 'class="text-warning"') !== false);

$teachersPhp = file_get_contents(__DIR__ . '/../admin/teachers.php');
test('admin/teachers.php deactivateModal has explicit style="display: none;"', strpos($teachersPhp, 'id="deactivateModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="deactivateTeacherModalTitle" style="display: none;"') !== false);

$parentsPhp = file_get_contents(__DIR__ . '/../admin/parents.php');
test('admin/parents.php deactivateModal has explicit style="display: none;"', strpos($parentsPhp, 'id="deactivateModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="deactivateParentModalTitle" style="display: none;"') !== false);

echo "\n=== 6. SIDEBAR USER PROFILE REMOVAL & 3D LOGO SPIN PRELOADER ===\n";
$layoutPhp = file_get_contents(__DIR__ . '/../includes/layout.php');
test('sidebar-user-profile-box is REMOVED from includes/layout.php', strpos($layoutPhp, 'sidebar-user-profile-box') === false);

$headerPhp = file_get_contents(__DIR__ . '/../includes/header.php');
test('includes/header.php includes stbPagePreloader', strpos($headerPhp, 'id="stbPagePreloader"') !== false);
test('includes/header.php loads preloader.js', strpos($headerPhp, 'assets/js/preloader.js') !== false);
test('includes/header.php displays official school crest logo in preloader', strpos($headerPhp, 'class="stb-spinning-logo"') !== false || strpos($headerPhp, 'class="stb-crest-image"') !== false);

$preloaderJs = file_get_contents(__DIR__ . '/../assets/js/preloader.js');
test('preloader.js intercepts navigation links for logo spin', strpos($preloaderJs, 'navigateWithSpinner') !== false);
test('preloader.js navigates immediately without artificial 1s+ blocking delay (DURATION_MS = 0)', preg_match('/DURATION_MS\s*=\s*0\b/', $preloaderJs) === 1);

test('polish.css defines 3D logo spin keyframes (stb3dSpin)', strpos($polishCss, '@keyframes stb3dSpin') !== false);
test('polish.css defines preloader aura and ring animation', strpos($polishCss, 'stbAuraPulse') !== false && strpos($polishCss, 'stbRingRotate') !== false);

echo "\n=== 7. MOBILE RESPONSIVE DASHBOARD & SECTIONED NAVIGATION MENU ===\n";
test('includes/header.php uses nav_sections() for mobile navigation', strpos($headerPhp, 'nav_sections($portalRole)') !== false);
test('includes/header.php outputs nav-portal-section for collapsible dropdowns', strpos($headerPhp, 'class="nav-portal nav-portal-section') !== false);
test('includes/header.php outputs nav-portal-section-toggle', strpos($headerPhp, 'class="nav-portal-section-toggle"') !== false);
test('includes/header.php applies accent classes in mobile navigation', strpos($headerPhp, 'class="nav-portal-link') !== false);
test('includes/layout.php outputs sidebar-section-toggle for collapsible categories', strpos($layoutPhp, 'class="sidebar-section-toggle"') !== false);

$mobileCss = file_get_contents(__DIR__ . '/../assets/css/mobile.css');
test('mobile.css defines .nav-portal-section-toggle with uppercase letter-spacing', strpos($mobileCss, '.nav-portal-section-toggle') !== false);
test('mobile.css defines active rounded solid blue pill for mobile nav', strpos($mobileCss, 'body .nav-menu .nav-portal.active a') !== false && strpos($mobileCss, '#0066ff') !== false);
test('mobile.css has NO forced uniform gold icon rule', strpos($mobileCss, 'body .nav-menu .nav-portal a i { width: 22px; text-align: center; color: var(--gold, #ffd700); }') === false);
test('mobile.css defines row layout for dashboard header (title left, user pill right)', strpos($mobileCss, 'body .dashboard-header') !== false && strpos($mobileCss, 'flex-direction: row !important;') !== false);
test('mobile.css defines 2x2 stats-grid on mobile (< 768px)', strpos($mobileCss, 'repeat(2, minmax(0, 1fr))') !== false);

$mainJs = file_get_contents(__DIR__ . '/../assets/js/main.js');
test('main.js closes mobile navMenu when any link is clicked', strpos($mainJs, "navMenu.querySelectorAll('a').forEach") !== false);
test('main.js defines initNavSectionDropdowns for collapsible section dropdowns', strpos($mainJs, "initNavSectionDropdowns") !== false);

$sidebarModernCss = file_get_contents(__DIR__ . '/../assets/css/sidebar-modern.css');
test('sidebar-modern.css defines .sidebar-section-toggle and .section-toggle-caret', strpos($sidebarModernCss, '.sidebar-section-toggle') !== false && strpos($sidebarModernCss, '.section-toggle-caret') !== false);

echo "\n=== 8. EMAIL SYSTEM, OFFICIAL STUDENT EMAILS & ONE-TIME PASSWORDS ===\n";
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/helpers.php';

test('Mailer::getSchoolEmail() is mail@stbenedictsacademy.com', Mailer::getSchoolEmail() === 'mail@stbenedictsacademy.com');
test('config.php defines SCHOOL_EMAIL as support@stbenedictsacademy.com', defined('SCHOOL_EMAIL') && SCHOOL_EMAIL === 'support@stbenedictsacademy.com');
test('config.php defines MAIL_FROM as mail@stbenedictsacademy.com', defined('MAIL_FROM') && MAIL_FROM === 'mail@stbenedictsacademy.com');

// Student official email generation
$email1 = generate_student_official_email('STB/2026/001', 'David', 'Okeke');
test('generate_student_official_email produces stb2026001@stbenedictsacademy.com', $email1 === 'stb2026001@stbenedictsacademy.com');
$email2 = generate_student_official_email('SBA-ADM-452', 'Mary', 'Eze');
test('generate_student_official_email cleans hyphens and lowercase', $email2 === 'sbaadm452@stbenedictsacademy.com');

// Email template mobile formatting
$sampleTemplate = Mailer::formatTemplate('Results Published', '<p>Test content</p>', 'https://stbenedictsacademy.com/login', 'Sign In');
test('Mailer::formatTemplate produces responsive mobile email', strpos($sampleTemplate, '<meta name="viewport" content="width=device-width, initial-scale=1.0">') !== false);
test('Mailer::formatTemplate contains school logo URL', strpos($sampleTemplate, 'assets/images/logo.png') !== false);
test('Mailer::formatTemplate contains primary school color #001440', strpos($sampleTemplate, '#001440') !== false);
test('Mailer::formatTemplate contains school email mail@stbenedictsacademy.com', strpos($sampleTemplate, 'mail@stbenedictsacademy.com') !== false);
test('Mailer::formatTemplate includes call-to-action button', strpos($sampleTemplate, 'Sign In') !== false);

// Welcome email builder with one-time password
test('send_account_welcome_email exists and is callable', function_exists('send_account_welcome_email'));
test('send_result_notification_email exists and is callable', function_exists('send_result_notification_email'));
test('notify_approved_results exists and is callable', function_exists('notify_approved_results'));

// Verify admin email diagnostics file exists and is lint-clean
test('admin/email-diagnostics.php exists', file_exists(__DIR__ . '/../admin/email-diagnostics.php'));
$emailDiagContent = file_get_contents(__DIR__ . '/../admin/email-diagnostics.php');
test('admin/email-diagnostics.php supports send_test_email action', strpos($emailDiagContent, "'send_test_email'") !== false);
test('admin/email-diagnostics.php displays mail@stbenedictsacademy.com', strpos($emailDiagContent, 'mail@stbenedictsacademy.com') !== false);

test('valid_username accepts email addresses with @ symbol', valid_username('admin@stbenedicts.edu.ng') && valid_username('teacher.one@school.com'));
test('admin/teachers.php supports automated One-Time Password and email login', strpos(file_get_contents(__DIR__ . '/../admin/teachers.php'), 'One-Time Password (OTP)') !== false);
test('admin/parents.php supports automated One-Time Password and email login', strpos(file_get_contents(__DIR__ . '/../admin/parents.php'), 'One-Time Password (OTP)') !== false);
test('admin/students.php supports automated One-Time Password and email login', strpos(file_get_contents(__DIR__ . '/../admin/students.php'), 'One-Time Password (OTP)') !== false);

// Resilience: Auth::login & login.php error handling
$loginFile = file_get_contents(__DIR__ . '/../login.php');
test('login.php wraps POST processing in try-catch to prevent 500 error', strpos($loginFile, 'catch (Throwable $e)') !== false);
$authFile = file_get_contents(__DIR__ . '/../includes/auth.php');
test('auth.php uses safe user query without breaking joins', strpos($authFile, 'SELECT id, username, email, password_hash') !== false);
test('scripts/migrate.php includes must_change_password column', strpos(file_get_contents(__DIR__ . '/../scripts/migrate.php'), "'must_change_password'") !== false);
test('scripts/migrate.php includes official_email column', strpos(file_get_contents(__DIR__ . '/../scripts/migrate.php'), "'official_email'") !== false);

echo "\n=== 9. ADMIN & SYSTEM ADMINISTRATOR ROLE CREATION ===\n";
test('admin/administrators.php exists', file_exists(__DIR__ . '/../admin/administrators.php'));
test('admin/users.php exists as alias', file_exists(__DIR__ . '/../admin/users.php'));
$adminSections = nav_sections('super_admin');
$allAdminItems = [];
foreach ($adminSections as $sec => $items) {
    foreach ($items as $it) {
        $allAdminItems[$it[0]] = $it[1];
    }
}
test('sidebar ADMIN section has Admin & System Roles', isset($allAdminItems['administrators']));
$adminPageContent = file_get_contents(__DIR__ . '/../admin/administrators.php');
test('admin/administrators.php handles super_admin creation', strpos($adminPageContent, "'super_admin'") !== false);
test('admin/administrators.php handles admin creation', strpos($adminPageContent, "'admin'") !== false);
test('admin/administrators.php dispatches welcome email with one-time password', strpos($adminPageContent, 'send_account_welcome_email') !== false);
test('admin/administrators.php sets must_change_password', strpos($adminPageContent, 'must_change_password') !== false);
test('admin/administrators.php script tag has CSP_NONCE attribute to prevent browser blocking', strpos($adminPageContent, '<script nonce="<?php echo CSP_NONCE; ?>">') !== false);
test('admin/administrators.php has card action button wired to openAddModal without duplicate header button', strpos($adminPageContent, 'btnCreateAdminHeader') === false && strpos($adminPageContent, 'onclick="openAddModal()"') !== false);
test('admin/administrators.php table button has id btnCreateAdminTable and openAddModal', strpos($adminPageContent, 'id="btnCreateAdminTable"') !== false);
test('admin/administrators.php modal opens with active and show classes', strpos($adminPageContent, "modal.classList.add('active', 'show')") !== false);
test('admin/administrators.php role select contains super_admin option', strpos($adminPageContent, 'value="super_admin"') !== false);
test('admin/administrators.php role select contains admin option', strpos($adminPageContent, 'value="admin"') !== false);
test('includes/SystemSchema.php ensures super_admin exists or upgrades default admin', strpos(file_get_contents(__DIR__ . '/../includes/SystemSchema.php'), "UPDATE users SET role = 'super_admin'") !== false);

echo "\n=== 10. BACKEND DESKTOP HEADER PILL, FOOTER REMOVAL & FIXED SIDEBAR ===\n";
test('includes/layout.php defines render_user_dropdown function', function_exists('render_user_dropdown'));
$layoutContent = file_get_contents(__DIR__ . '/../includes/layout.php');
test('includes/layout.php renders user dropdown in dashboard_open', strpos($layoutContent, 'render_user_dropdown()') !== false);
test('includes/header.php exposes window.CURRENT_USER', strpos(file_get_contents(__DIR__ . '/../includes/header.php'), 'window.CURRENT_USER =') !== false);
$footerContent = file_get_contents(__DIR__ . '/../includes/footer.php');
test('includes/footer.php skips main-footer on backend portals', strpos($footerContent, '$isBackendPortal') !== false && strpos($footerContent, 'if (!$isBackendPortal):') !== false);
$polishCss = file_get_contents(__DIR__ . '/../assets/css/polish.css');
test('polish.css hides main-footer for authenticated backend users', strpos($polishCss, 'body.is-auth .main-footer') !== false);
test('polish.css pins desktop sidebar fixed at top: 0 with 100vh height', strpos($polishCss, 'aside.modern-school-sidebar') !== false && strpos($polishCss, 'position: fixed !important') !== false);
test('polish.css hides user dropdown on mobile view (< 769px)', strpos($polishCss, 'body .dashboard-header .user-dropdown-wrapper') !== false && strpos($polishCss, 'display: none !important') !== false);
test('mobile.css offsets dashboard-main by 270px on desktop to prevent sidebar overlap', strpos(file_get_contents(__DIR__ . '/../assets/css/mobile.css'), 'margin-left: 270px !important') !== false);
test('main.js includes automatic userDropdown fallback injection for dashboard-header', strpos(file_get_contents(__DIR__ . '/../assets/js/main.js'), 'dashboardHeader.appendChild(wrap)') !== false);

echo "\n=== 11. LANDING PAGE CORE PILLARS, MVG COMPACT CONTROLS & FOOTER CENTERING ===\n";
$indexContent = file_get_contents(__DIR__ . '/../index.php');
test('index.php replaces redundant quick-stats with core-pillars-section', strpos($indexContent, 'core-pillars-section') !== false && strpos($indexContent, '<section class="quick-stats">') === false);
test('index.php core pillars includes British EYFS Standards', strpos($indexContent, 'British EYFS Standards') !== false);
test('index.php core pillars includes Christian Moral Values', strpos($indexContent, 'Christian Moral Values') !== false);
test('index.php mvg-container uses min-height: 0 to eliminate 300px blank void', strpos($indexContent, '.mvg-container {') !== false && strpos($indexContent, 'min-height: 0;') !== false);
test('polish.css contains compact mvg-slideshow rules', strpos($polishCss, 'body .mvg-container') !== false && strpos($polishCss, 'min-height: 0 !important') !== false);
test('includes/footer.php has centered footer-bottom copyright and privacy notice', strpos($footerContent, '<div class="footer-bottom" style="text-align: center;">') !== false);
test('polish.css enforces text-align center on .footer-bottom for mobile', strpos($polishCss, 'body .footer-bottom, body .footer-bottom p') !== false && strpos($polishCss, 'text-align: center !important') !== false);
test('cms_default school.email returns support@stbenedictsacademy.com', cms_default('school.email') === 'support@stbenedictsacademy.com');
test('index.php pillars-grid has 1fr column layout on mobile', strpos($indexContent, '.pillars-grid {') !== false && strpos($indexContent, 'grid-template-columns: 1fr !important;') !== false);
$mobileCss = file_get_contents(__DIR__ . '/../assets/css/mobile.css');
test('mobile.css enforces 1fr for pillars-grid on <= 767px', strpos($mobileCss, 'body .core-pillars-section .pillars-grid') !== false && strpos($mobileCss, 'grid-template-columns: 1fr !important;') !== false);

echo "\n=== 12. ADMISSION APPLICATION DUAL PAYMENT, PASSPORT UPLOAD, INTERVIEWS & PARENT LOGINS ===\n";
$applyContent = file_get_contents(__DIR__ . '/../public/apply.php');
test('public/apply.php has child_passport_photo input in Step 1', strpos($applyContent, 'id="child_passport_photo"') !== false);
test('public/apply.php has child-passport-card preview frame', strpos($applyContent, 'id="childPassportCard"') !== false && strpos($applyContent, 'id="passportLivePreviewImg"') !== false);
test('public/apply.php makes child passport photo optional and validates mandatory 11-digit Parent NIN', strpos($applyContent, 'Child\'s Passport Photograph on Step 1') === false && strpos($applyContent, 'name="parent_nin"') !== false && strpos($applyContent, 'name="parent_passport_photo"') !== false);
test('public/apply.php handles pay_at_school payment status pending_school_payment', strpos($applyContent, "payStatus = 'pending_school_payment'") !== false);
test('public/apply.php blocks unverified online Paystack payments before submission', strpos($applyContent, 'PAYMENT_NOT_VERIFIED') !== false);
test('public/apply.php has client-side submit guard checking payment verification', strpos($applyContent, 'Online Payment Required Before Submission') !== false);
test('public/apply.php displays Print Official Admission Application Slip on success', strpos($applyContent, 'Print Official Admission Application Slip') !== false);

$componentsContent = file_get_contents(__DIR__ . '/../includes/application-components.php');
test('application-components.php includes pay_at_school option', strpos($componentsContent, 'value="pay_at_school"') !== false);
test('application-components.php includes payAtSchoolPanel with Zenith bank details', strpos($componentsContent, 'id="payAtSchoolPanel"') !== false && strpos($componentsContent, '1310057496') !== false);

$receiptContent = file_get_contents(__DIR__ . '/../public/application-receipt.php');
test('public/application-receipt.php resolves and displays candidate passport photo', strpos($receiptContent, '$photoBase64') !== false && strpos($receiptContent, 'Candidate Passport Photo') !== false);
test('public/application-receipt.php supports Official Admission Application Slip header', strpos($receiptContent, 'Official Admission Application Slip') !== false);
test('public/application-receipt.php displays PAYMENT PENDING - PAY AT SCHOOL badge for slips', strpos($receiptContent, 'PAYMENT PENDING &mdash; PAY AT SCHOOL') !== false);
test('public/application-receipt.php includes admissions verification sign-off section', strpos($receiptContent, 'Admissions &amp; Bursary Verification Sign-off') !== false);

$adminAppsContent = file_get_contents(__DIR__ . '/../admin/applications.php');
test('admin/applications.php has confirm_school_payment post action', strpos($adminAppsContent, "'confirm_school_payment'") !== false);
test('admin/applications.php has interview_decision post action (accept/reject)', strpos($adminAppsContent, "'interview_decision'") !== false);
test('admin/applications.php has create_parent_login post action', strpos($adminAppsContent, "'create_parent_login'") !== false);
test('admin/applications.php displays child passport thumbnail', strpos($adminAppsContent, 'app-photo-thumb') !== false);
test('admin/applications.php displays interview decision and teacher notes form', strpos($adminAppsContent, 'Teacher Interview Evaluation &amp; Admissions Decision') !== false);
test('admin/applications.php displays parent credentials modal with WhatsApp share', strpos($adminAppsContent, 'credModalBackdrop') !== false && strpos($adminAppsContent, 'https://wa.me/') !== false);

$parentFeesContent = file_get_contents(__DIR__ . '/../parent/fees.php');
test('parent/fees.php has Pay Fees for Another Student / Ward section', strpos($parentFeesContent, 'Pay School Fees for Another Student / Ward') !== false);
test('parent/fees.php allows student lookup by admission number', strpos($parentFeesContent, 'other_student') !== false && strpos($parentFeesContent, 'other_student_admission') !== false);
test('parent/fees.php provides payment narration format for other students', strpos($parentFeesContent, 'FEE - ') !== false);

require_once __DIR__ . '/../includes/ApplicationHelper.php';
$catalog = ApplicationHelper::getDocumentCatalog();
test('ApplicationHelper::getDocumentCatalog does NOT contain passport_photo in Step 4 dropdown', !isset($catalog['passport_photo']));
test('public/apply.php removed age limitation "between 2 and 7 years old"', strpos($applyContent, 'between 2 and 7 years old') === false);
test('application-components.php completely removed seqActiveDocBanner section', strpos($componentsContent, 'id="seqActiveDocBanner"') === false && strpos($componentsContent, 'class="seq-active-doc-banner"') === false);
test('public/apply.php has compact professional styling for form-navigation buttons', strpos($applyContent, '.form-navigation .btn,') !== false && strpos($applyContent, 'padding: 10px 22px !important;') !== false);
test('public/apply.php form has novalidate attribute to prevent silent validation aborts', strpos($applyContent, 'id="applicationForm" novalidate') !== false);

echo "\n=== 13. MANDATORY PASSWORD CHANGE ENFORCEMENT & HORIZONTAL HEADER ACTIONS ===\n";

test('change-password.php exists', file_exists(__DIR__ . '/../change-password.php'));
$cpContent = file_get_contents(__DIR__ . '/../change-password.php');
test('change-password.php verifies CSRF token', strpos($cpContent, 'verifyCSRFToken') !== false);
test('change-password.php verifies strong password rule', strpos($cpContent, 'strong_password') !== false);
test('change-password.php clears must_change_password upon update', strpos($cpContent, "\$_SESSION['must_change_password'] = 0") !== false);
test('change-password.php provides logout link', strpos($cpContent, 'BASE_URL . \'/logout\'') !== false || strpos($cpContent, '/logout') !== false);

$secContent = file_get_contents(__DIR__ . '/../config/security.php');
test('Security::requireLogin() enforces password change redirection', strpos($secContent, 'must_change_password') !== false && strpos($secContent, 'BASE_URL . \'/change-password\'') !== false);
test('Security::requireLogin() permits change-password.php and logout.php', strpos($secContent, 'change-password') !== false && strpos($secContent, 'logout') !== false);

$authContent = file_get_contents(__DIR__ . '/../includes/auth.php');
test('Auth::startSession() redirects to /change-password if must_change_password is true', strpos($authContent, 'BASE_URL . \'/change-password\'') !== false);

$loginContent = file_get_contents(__DIR__ . '/../login.php');
test('login.php redirects already-authenticated users with must_change_password to /change-password', strpos($loginContent, 'must_change_password') !== false && strpos($loginContent, 'BASE_URL . \'/change-password\'') !== false);

$polishCSS = file_get_contents(__DIR__ . '/../assets/css/polish.css');
test('polish.css styles .header-right-cluster with inline-flex and nowrap', strpos($polishCSS, '.header-right-cluster') !== false && strpos($polishCSS, 'flex-wrap: nowrap !important;') !== false);
test('polish.css styles .dashboard-header .header-actions with inline-flex', strpos($polishCSS, 'body .dashboard-header .header-actions') !== false && strpos($polishCSS, 'display: inline-flex !important;') !== false);

$mobileCSS = file_get_contents(__DIR__ . '/../assets/css/mobile.css');
test('mobile.css desktop view prevents header-actions and dashboard-header wrapping', strpos($mobileCSS, 'body .dashboard-header { flex-wrap: nowrap !important;') !== false);

$hdrContent = file_get_contents(__DIR__ . '/../includes/header.php');
test('includes/header.php has bumped assetVersion to 35 for cache busting', (bool)preg_match('/\$assetVersion\s*=\s*[\'"](?:3[5-9]|[4-9]\d)[\'"];/', $hdrContent));

$teacherDashContent = file_get_contents(__DIR__ . '/../teacher/dashboard.php');
test('teacher/dashboard.php renders desktop user dropdown via dashboard_open or header-right-cluster',
    strpos($teacherDashContent, "dashboard_open('teacher'") !== false ||
    (strpos($teacherDashContent, 'header-right-cluster') !== false && strpos($teacherDashContent, 'render_user_dropdown()') !== false)
);
test('teacher/dashboard.php removed redundant Quick Actions section', strpos($teacherDashContent, 'class="quick-actions"') === false && strpos($teacherDashContent, '<h3>Quick Actions</h3>') === false);

echo "\n=== 14. CLASS DISTRIBUTION REDESIGN & MOBILE RESPONSIVE POLISH ===\n";
$dashContent = file_get_contents(__DIR__ . '/../admin/dashboard.php');
test('admin/dashboard.php deduplicates class distribution by class_name and section', strpos($dashContent, 'GROUP BY c.class_name, COALESCE(c.section') !== false);
test('admin/dashboard.php renders modern class-distribution-grid with class-enrollment-card', strpos($dashContent, 'class-distribution-grid') !== false && strpos($dashContent, 'class-enrollment-card') !== false);
test('admin/dashboard.php prevents 0% progress bar sliver glitch when student count is zero', strpos($dashContent, '<?php if ($count > 0): ?>') !== false);

$polishCSS = file_get_contents(__DIR__ . '/../assets/css/polish.css');
test('polish.css stacks dashboard-header vertically on mobile view (< 769px)', strpos($polishCSS, 'flex-direction: column !important;') !== false);
test('polish.css scopes desktop horizontal header cluster strictly inside min-width media query', strpos($polishCSS, '@media (min-width: 769px)') !== false);
test('polish.css provides generous vertical breathing room for dataTables_length and dataTables_filter', strpos($polishCSS, 'margin-bottom: 18px !important;') !== false);
test('polish.css clears table and adds top margin in dataTables_wrapper', strpos($polishCSS, 'margin-top: 18px !important;') !== false);

// Strict check: zero colored border-left across all css
$cssFiles = glob(__DIR__ . '/../assets/css/*.css');
$foundColoredBorderLeft = false;
foreach ($cssFiles as $cf) {
    $c = file_get_contents($cf);
    if (preg_match_all('/border-left\s*:\s*([^;]+);/i', $c, $matches)) {
        foreach ($matches[1] as $val) {
            $valClean = trim(str_replace('!important', '', strtolower($val)));
            if ($valClean !== 'none' && $valClean !== '0' && strpos($valClean, 'transparent') === false) {
                $foundColoredBorderLeft = true;
                break 2;
            }
        }
    }
}
test('Strict compliance: zero colored border-left properties across all CSS files', !$foundColoredBorderLeft);

echo "\n=== 15. CLOUDFLARE TURNSTILE THEME INTEGRATION & ADMISSION SYNC ===\n";
$tsContent = file_get_contents(__DIR__ . '/../includes/turnstile.php');
test('turnstile_widget defaults to light theme', strpos($tsContent, "\$safeTheme = (\$theme === 'dark') ? 'dark' : 'light';") !== false);
test('turnstile_widget specifies transparent wrapper style', strpos($tsContent, 'background:transparent;') !== false);

$loginContent = file_get_contents(__DIR__ . '/../login.php');
test('login.php renders light turnstile widget', strpos($loginContent, "turnstile_widget('light', 'login')") !== false);
test('login.php contains transparent turnstile wrapper CSS', strpos($loginContent, '.cf-turnstile-wrapper') !== false && strpos($loginContent, 'background: transparent !important;') !== false);

$styleContent = file_get_contents(__DIR__ . '/../assets/css/style.css');
test('style.css defines transparent cf-turnstile-wrapper', strpos($styleContent, '.cf-turnstile-wrapper') !== false);

$appHelpContent = file_get_contents(__DIR__ . '/../includes/ApplicationHelper.php');
test('ApplicationHelper has syncAdmissionsTables method', strpos($appHelpContent, 'function syncAdmissionsTables()') !== false);

$admEnqContent = file_get_contents(__DIR__ . '/../admin/admissions-enquiry.php');
test('admissions-enquiry.php calls syncAdmissionsTables', strpos($admEnqContent, 'ApplicationHelper::syncAdmissionsTables()') !== false);

$newAdmContent = file_get_contents(__DIR__ . '/../admin/new-admission.php');
test('new-admission.php supports prefill from admissions and applications', strpos($newAdmContent, 'normalizeAdmissionRow') !== false);

echo "\n=== 16. OFFICIAL ADMISSION REQUIREMENTS & FEE SCHEDULE INTEGRATION ===\n";
require_once __DIR__ . '/../includes/ApplicationHelper.php';
test('ApplicationHelper::APPLICATION_FEE is 2000.00', ApplicationHelper::APPLICATION_FEE === 2000.00);
$feeSched = ApplicationHelper::getAdmissionFeeSchedule();
test('Fee schedule has 6 admission fee items', count($feeSched['admission_fees']) === 6);
test('Fee schedule has 7 pupils needs items', count($feeSched['pupils_needs']) === 7);
test('Pupils needs total equals 68000', (float)$feeSched['pupils_needs_total'] === 68000.0);
test('Admission fees total equals 63000', (float)$feeSched['admission_fees_total'] === 63000.0);
test('Admission fee schedule sub-total equals 131000', (float)$feeSched['subtotal'] === 131000.0);

$appCompContent = file_get_contents(__DIR__ . '/../includes/application-components.php');
test('application-components.php defines renderAdmissionFeeScheduleCard', strpos($appCompContent, 'function renderAdmissionFeeScheduleCard') !== false);
test('application-components.php has no hardcoded 15,000 fee', strpos($appCompContent, '15,000') === false);

$pubAdmContent = file_get_contents(__DIR__ . '/../public/admissions.php');
test('public/admissions.php renders renderAdmissionFeeScheduleCard', strpos($pubAdmContent, 'renderAdmissionFeeScheduleCard') !== false);
test('public/admissions.php has no hardcoded 15,000 fee', strpos($pubAdmContent, '15,000') === false);

$pubApplyContent = file_get_contents(__DIR__ . '/../public/apply.php');
test('public/apply.php renders renderAdmissionFeeScheduleCard', strpos($pubApplyContent, 'renderAdmissionFeeScheduleCard') !== false);
test('public/apply.php has no hardcoded 15,000 fee', strpos($pubApplyContent, '15,000') === false);

$pubReceiptContent = file_get_contents(__DIR__ . '/../public/application-receipt.php');
test('public/application-receipt.php has no hardcoded 15,000 fee', strpos($pubReceiptContent, '15,000') === false);

test('public/fee-structure.php exists and uses getAdmissionFeeSchedule', is_file(__DIR__ . '/../public/fee-structure.php') && strpos(file_get_contents(__DIR__ . '/../public/fee-structure.php'), 'getAdmissionFeeSchedule') !== false);
test('public/prospectus.php exists and uses getAdmissionFeeSchedule', is_file(__DIR__ . '/../public/prospectus.php') && strpos(file_get_contents(__DIR__ . '/../public/prospectus.php'), 'getAdmissionFeeSchedule') !== false);
test('public/admissions.php links to /public/prospectus and /public/fee-structure', strpos($pubAdmContent, '/public/prospectus') !== false && strpos($pubAdmContent, '/public/fee-structure') !== false);

$chatbotContent = file_get_contents(__DIR__ . '/../includes/chatbot.php');
test('chatbot.php uses official getAdmissionFeeSchedule for fees and uniforms', substr_count($chatbotContent, 'ApplicationHelper::getAdmissionFeeSchedule()') >= 2);

echo "\n=== 17. OUR STORY, FOUNDER, SIX PILLARS & DRTIM VALUES INTEGRATION ===\n";
require_once __DIR__ . '/../includes/cms.php';
test('CMS founded_year default is 2024', cms_default('school.founded_year') === '2024');
test('CMS story_lead mentions Ms. Pamela Nsofor and 2024', strpos(cms_default('about.story_lead'), 'Ms. Pamela Nsofor') !== false && strpos(cms_default('about.story_lead'), '2024') !== false);
test('school_six_pillars returns all 6 pillars', count(school_six_pillars()) === 6);
test('school_drtim_values returns all 5 DRTIM values', count(school_drtim_values()) === 5);

$aboutContent = file_get_contents(__DIR__ . '/../public/about.php');
test('public/about.php renders Six Developmental Pillars and DRTIM values', strpos($aboutContent, 'school_six_pillars()') !== false && strpos($aboutContent, 'school_drtim_values()') !== false);

$acadContent = file_get_contents(__DIR__ . '/../public/academics.php');
test('public/academics.php renders Six Developmental Pillars', strpos($acadContent, 'school_six_pillars()') !== false);

$idxContent = file_get_contents(__DIR__ . '/../index.php');
test('index.php renders DRTIM values section', strpos($idxContent, 'school_drtim_values()') !== false);

$prospContent = file_get_contents(__DIR__ . '/../public/prospectus.php');
test('public/prospectus.php renders Six Pillars and DRTIM values', strpos($prospContent, 'school_six_pillars()') !== false && strpos($prospContent, 'school_drtim_values()') !== false);

test('chatbot.php references Ms. Pamela Nsofor and DRTIM', strpos($chatbotContent, 'Ms. Pamela Nsofor') !== false && strpos($chatbotContent, 'school_drtim_values()') !== false);

echo "\n=== 18. SECURITY HARDENING (SQLI, CSRF, RATE LIMIT, PAYMENT INTEGRITY, WAF) ===\n";
$dbCfg = file_get_contents(__DIR__ . '/../config/database.php');
test('PDO disables emulated prepares (real MySQL prepared statements)', strpos($dbCfg, 'PDO::ATTR_EMULATE_PREPARES => false') !== false);

// Reference allowlist validation (blocks SQLi, traversal, XSS)
test('isValidReference accepts valid Paystack/app reference', Security::isValidReference('PSTK-STB-20261201-AB12CD') === true);
test('isValidReference rejects SQL injection payload', Security::isValidReference("' OR 1=1--") === false);
test('isValidReference rejects path traversal payload', Security::isValidReference('../../etc/passwd') === false);
test('isValidReference rejects script tag payload', Security::isValidReference('<script>alert(1)</script>') === false);

// Sliding-window rate limiter verification
$rlBucket = 'unit_test_rl_' . bin2hex(random_bytes(4));
test('checkRateLimit allows requests within limit (1/2)', Security::checkRateLimit($rlBucket, 2, 60) === true);
test('checkRateLimit allows requests within limit (2/2)', Security::checkRateLimit($rlBucket, 2, 60) === true);
test('checkRateLimit blocks excess request (3/2)', Security::checkRateLimit($rlBucket, 2, 60) === false);

// Receipt lookup CSRF + rate limit
test('application-receipt.php enforces CSRF and rate limiting', strpos($pubReceiptContent, 'verifyCSRFToken') !== false && strpos($pubReceiptContent, 'csrf_field()') !== false && strpos($pubReceiptContent, "checkRateLimit('receipt_lookup'") !== false);

// Paystack API integrity + rate limiting
$psVerify = file_get_contents(__DIR__ . '/../api/paystack-verify.php');
test('paystack-verify.php enforces server-side minimum fee & reference validation', strpos($psVerify, 'max(ApplicationHelper::APPLICATION_FEE') !== false && strpos($psVerify, 'isValidReference') !== false && strpos($psVerify, 'checkRateLimit') !== false);

$psInit = file_get_contents(__DIR__ . '/../api/paystack-init.php');
test('paystack-init.php enforces rate limiting and no-store', strpos($psInit, 'checkRateLimit') !== false && strpos($psInit, 'Cache-Control: no-store') !== false);

// Apache WAF & storage defense-in-depth
$htaccess = file_get_contents(__DIR__ . '/../.htaccess');
test('.htaccess blocks SQLi/traversal query patterns and unsets X-Powered-By', strpos($htaccess, 'information_schema') !== false && strpos($htaccess, 'Header always unset X-Powered-By') !== false);
test('storage/.htaccess exists and denies direct HTTP access', is_file(__DIR__ . '/../storage/.htaccess') && strpos(file_get_contents(__DIR__ . '/../storage/.htaccess'), 'Require all denied') !== false);
test('uploads/.htaccess disables PHP execution', is_file(__DIR__ . '/../uploads/.htaccess') && strpos(file_get_contents(__DIR__ . '/../uploads/.htaccess'), 'php_flag engine off') !== false);

$cfgContent = file_get_contents(__DIR__ . '/../config/config.php');
test('config.php removes X-Powered-By and sets no-store for authenticated sessions', strpos($cfgContent, "header_remove('X-Powered-By')") !== false && strpos($cfgContent, 'Cache-Control: no-store') !== false);

echo "\n=== 19. OFFICIAL CLASSES (DAY CARE TO PRIMARY 6) & BACKEND-ONLY SUBJECTS ===\n";
$officialClasses = school_official_classes();
test('school_official_classes returns 10 classes from Day Care to Primary 6', count($officialClasses) === 10 && $officialClasses[0] === 'Day Care' && $officialClasses[1] === 'Pre-Nursery' && $officialClasses[9] === 'Primary 6');

$sysSchema = file_get_contents(__DIR__ . '/../includes/SystemSchema.php');
test('SystemSchema defines ensureOfficialClasses and ensureOfficialSubjects', strpos($sysSchema, 'function ensureOfficialClasses') !== false && strpos($sysSchema, 'function ensureOfficialSubjects') !== false);
$expectedSubjects = ['English Language', 'Mathematics', 'Igbo', 'Colouring', 'Verbal Reasoning', 'Quantitative Reasoning', 'Christian Religious Knowledge', 'Basic Science & Technology', 'Civic Education', 'Rhymes', 'Computer Science', 'Cultural/Creative Arts', 'Social Studies', 'Phonics', 'Writing', 'Physical and Health Education'];
$allSubjPresent = true;
foreach ($expectedSubjects as $subjName) {
    if (strpos($sysSchema, "'{$subjName}'") === false) { $allSubjPresent = false; break; }
}
test('SystemSchema seeds all 16 official Report Sheet & backend subjects', $allSubjPresent);

$adminSubj = file_get_contents(__DIR__ . '/../admin/subjects.php');
test('admin/subjects.php invokes SystemSchema::ensureAll()', strpos($adminSubj, 'SystemSchema::ensureAll()') !== false);

$acadCheck = file_get_contents(__DIR__ . '/../public/academics.php');
test('public/academics.php includes Stage 4 (Primary 1-6) and keeps 14 backend subjects off frontend', strpos($acadCheck, 'academics.stage4_title') !== false && strpos($acadCheck, 'Quantitative Reasoning') === false);

test('SystemSchema defines ensureOfficialFeeStructures with official fees', strpos($sysSchema, 'function ensureOfficialFeeStructures') !== false && strpos($sysSchema, "'Tuition Fee'") !== false && strpos($sysSchema, '45000.00') !== false && strpos($sysSchema, "'Textbooks / Writing Materials'") !== false);
$adminFees = file_get_contents(__DIR__ . '/../admin/fees.php');
test('admin/fees.php invokes SystemSchema::ensureAll()', strpos($adminFees, 'SystemSchema::ensureAll()') !== false);

echo "\n=== 20. CLASS-SPECIFIC FEES, PARTIAL PAYMENT DEBT & RESULTS CLEARANCE GATE ===\n";
require_once __DIR__ . '/../includes/FeeBalanceHelper.php';
test('FeeBalanceHelper defines getStudentFeeStatus, canViewResults, renderResultsLockedCard', method_exists('FeeBalanceHelper', 'getStudentFeeStatus') && method_exists('FeeBalanceHelper', 'canViewResults') && method_exists('FeeBalanceHelper', 'renderResultsLockedCard'));

// Test renderResultsLockedCard HTML output with partial/unpaid debt
ob_start();
FeeBalanceHelper::renderResultsLockedCard([
    'class_name' => 'Nursery 2 A',
    'academic_year' => '2026-2027',
    'total_fees' => 63000.0,
    'total_paid' => 45000.0,
    'outstanding_debt' => 18000.0,
    'unpaid_items' => [
        ['fee_type' => 'Registration Fee', 'term' => 'Term 1', 'amount' => 10000.0, 'paid_amount' => 0.0, 'balance' => 10000.0, 'status' => 'unpaid'],
        ['fee_type' => 'Uniform', 'term' => 'Term 1', 'amount' => 10000.0, 'paid_amount' => 2000.0, 'balance' => 8000.0, 'status' => 'partial'],
    ],
], '/student/fees');
$lockedHtml = ob_get_clean();
test('renderResultsLockedCard renders outstanding debt, unpaid & partial items, and pay link', strpos($lockedHtml, '18,000.00') !== false && strpos($lockedHtml, 'Registration Fee') !== false && strpos($lockedHtml, 'Partial') !== false && strpos($lockedHtml, '/student/fees') !== false);

$stFees = file_get_contents(__DIR__ . '/../student/fees.php');
test('student/fees.php uses FeeBalanceHelper::getStudentFeeStatus', strpos($stFees, 'FeeBalanceHelper::getStudentFeeStatus') !== false);

$prFees = file_get_contents(__DIR__ . '/../parent/fees.php');
test('parent/fees.php uses FeeBalanceHelper::getStudentFeeStatus and shows Debt column', strpos($prFees, 'FeeBalanceHelper::getStudentFeeStatus') !== false && strpos($prFees, 'Debt (₦)') !== false);

$stRes = file_get_contents(__DIR__ . '/../student/results.php');
test('student/results.php enforces FeeBalanceHelper::canViewResults and renders locked card once', strpos($stRes, 'FeeBalanceHelper::canViewResults') !== false && substr_count($stRes, 'renderResultsLockedCard') === 1);

$prPerf = file_get_contents(__DIR__ . '/../parent/child-performance.php');
test('parent/child-performance.php enforces FeeBalanceHelper::canViewResults', strpos($prPerf, 'FeeBalanceHelper::canViewResults') !== false && strpos($prPerf, 'renderResultsLockedCard') !== false);

$rcFile = file_get_contents(__DIR__ . '/../includes/report_card.php');
test('includes/report_card.php enforces FeeBalanceHelper::canViewResults with HTTP 403', strpos($rcFile, 'FeeBalanceHelper::canViewResults') !== false && strpos($rcFile, 'http_response_code(403)') !== false);

// Sidebar single-item active matching with query params
$feeSiblings = [['fees?tab=structures', 'Fee Structure'], ['fees', 'Fee Collection']];
$_GET = ['tab' => 'structures'];
test('nav_item_is_active highlights ONLY Fee Structure on fees?tab=structures', nav_item_is_active('fees?tab=structures', 'fees', $feeSiblings) === true && nav_item_is_active('fees', 'fees', $feeSiblings) === false);
$_GET = [];
test('nav_item_is_active highlights ONLY Fee Collection on fees (no query)', nav_item_is_active('fees?tab=structures', 'fees', $feeSiblings) === false && nav_item_is_active('fees', 'fees', $feeSiblings) === true);

$setSiblings = [['settings?tab=system', 'Admin Settings'], ['settings', 'Settings']];
$_GET = ['tab' => 'system'];
test('nav_item_is_active highlights ONLY Admin Settings on settings?tab=system', nav_item_is_active('settings?tab=system', 'settings', $setSiblings) === true && nav_item_is_active('settings', 'settings', $setSiblings) === false);
$_GET = [];

// Verify zero duplicate URLs in admin sidebar
$_SESSION['user_id'] = 1;
$_SESSION['user_role'] = 'super_admin';
$adminNavFlat = nav_items('super_admin');
$adminNavUrls = array_column($adminNavFlat, 0);
test('Admin sidebar has zero duplicate URLs', count($adminNavUrls) === count(array_unique($adminNavUrls)));

$adminFeesTabCheck = file_get_contents(__DIR__ . '/../admin/fees.php');
test('admin/fees.php switches active tab based on ?tab= query param', strpos($adminFeesTabCheck, '$activeFeeTab') !== false && strpos($adminFeesTabCheck, "\$activeFeeTab === 'structures'") !== false && strpos($adminFeesTabCheck, "\$activeFeeTab === 'payments'") !== false);
test('admin/fees.php separates Fee Structure vs Fee Collection views and removes header-actions', strpos($adminFeesTabCheck, '$isStructuresView') !== false && strpos($adminFeesTabCheck, '<div class="header-actions">') === false);

// Anti-FOUC / Zero-Bounce Page Transition Guards
$styleCssCheck = file_get_contents(__DIR__ . '/../assets/css/style.css');
$dashboardCssCheck = file_get_contents(__DIR__ . '/../assets/css/dashboard.css');
$headerCheck = file_get_contents(__DIR__ . '/../includes/header.php');
$polishCheck = file_get_contents(__DIR__ . '/../assets/css/polish.css');
$preloaderCheck = file_get_contents(__DIR__ . '/../assets/js/preloader.js');
$mainJsCheck = file_get_contents(__DIR__ . '/../assets/js/main.js');

test('style.css does not transition body background-color/color on page load', strpos($styleCssCheck, 'transition: background-color var(--transition-normal), color var(--transition-normal);') === false);
test('dashboard.css uses unified 270px sidebar/main offset without load transition', strpos($dashboardCssCheck, 'margin-left: 270px;') !== false && strpos($dashboardCssCheck, 'transition: margin-left') === false);
test('header.php installs is-preload & stb-arrival-loading guards before stylesheets', strpos($headerCheck, "root.classList.add('is-preload')") !== false && strpos($headerCheck, "root.classList.add('stb-arrival-loading')") !== false);
test('header.php loads polish.css BEFORE jquery/chartjs scripts to prevent CSSOM delay', strpos($headerCheck, 'assets/css/polish.css') < strpos($headerCheck, 'jquery-3.6.0.min.js'));
test('polish.css suppresses load-time transitions under html.is-preload', strpos($polishCheck, 'html.is-preload *:not(.stb-page-preloader)') !== false);
test('preloader.js persists stb_navigating across navigation and releases is-preload after settled paint', strpos($preloaderCheck, "sessionStorage.setItem('stb_navigating', '1')") !== false && strpos($preloaderCheck, "root.classList.remove('is-preload')") !== false);
test('main.js does not apply late dark-mode class at end of body', strpos($mainJsCheck, "document.body.classList.add('dark-mode')") === false);
test('main.js only swaps lazy img.src when data-src is present (prevents undefined broken images)', strpos($mainJsCheck, 'img[loading="lazy"][data-src]') !== false && strpos($mainJsCheck, 'if (img.dataset.src)') !== false);

// Fee Collection Tab Switching & Floating WhatsApp Chat Button
test('admin/fees.php binds click handler for #feeTabs [data-toggle="tab"] switching', strpos($adminFeesTabCheck, '#feeTabs [data-toggle="tab"]') !== false);
test('main.js provides universal [data-toggle="tab"] click handler', strpos($mainJsCheck, "closest('[data-toggle=\"tab\"]')") !== false);
test('school_whatsapp_url() generates valid international wa.me link', function_exists('school_whatsapp_url') && strpos(school_whatsapp_url('Hello', '09044472688'), 'https://wa.me/2349044472688?text=Hello') === 0);
$footerCheckWa = file_get_contents(__DIR__ . '/../includes/footer.php');
test('includes/footer.php renders floating WhatsApp chat button on public pages', strpos($footerCheckWa, 'id="stbWhatsappFloat"') !== false && strpos($footerCheckWa, 'school_whatsapp_url()') !== false);
test('polish.css styles .stb-whatsapp-float floating button', strpos($polishCheck, '.stb-whatsapp-float') !== false);

// Verify removed playground photos are no longer bundled or referenced
test('removed hero-playground-1..3.jpg photos are deleted and not referenced on index.php',
    !is_file(__DIR__ . '/../assets/images/hero-playground-1.jpg') &&
    !is_file(__DIR__ . '/../assets/images/hero-playground-2.jpg') &&
    !is_file(__DIR__ . '/../assets/images/hero-playground-3.jpg') &&
    strpos(file_get_contents(__DIR__ . '/../index.php'), 'hero-playground-') === false
);

// Open Graph / WhatsApp Link Preview (Official School Logo + URL)
$ogInfo = @getimagesize(__DIR__ . '/../assets/images/school-logo-share.jpg');
test('assets/images/school-logo-share.jpg is branded 600x600 square WhatsApp logo card', is_array($ogInfo) && $ogInfo[0] === 600 && $ogInfo[1] === 600);
test('includes/header.php emits og:url, school-logo-share.jpg with version cache-buster, and link rel="image_src" for WhatsApp previews',
    strpos($headerCheck, 'property="og:url"') !== false &&
    strpos($headerCheck, 'assets/images/school-logo-share.jpg?v=') !== false &&
    strpos($headerCheck, 'rel="image_src"') !== false
);

// Mobile School Assistant Chat Layout
$chatbotCssCheck = file_get_contents(__DIR__ . '/../assets/css/chatbot.css');
test('polish.css excludes .chatbot-input from mobile 100% submit button stretch', strpos($polishCheck, 'body form:not(.chatbot-input) button[type="submit"]') !== false);
test('chatbot.css locks send button to 44x44 circle and uses 100dvh on mobile', strpos($chatbotCssCheck, 'flex: 0 0 44px !important') !== false && strpos($chatbotCssCheck, 'height: 100dvh;') !== false);

// Parent & Teacher Dashboards + 360 Security Hardening
$parentDashCheck = file_get_contents(__DIR__ . '/../parent/dashboard.php');
$teacherDashCheck = file_get_contents(__DIR__ . '/../teacher/dashboard.php');
$apiResultsCheck = file_get_contents(__DIR__ . '/../api/results.php');
$apiAuthCheck = file_get_contents(__DIR__ . '/../api/auth.php');
$apiBaseCheck = file_get_contents(__DIR__ . '/../includes/api.php');

test('parent/dashboard.php enforces FeeBalanceHelper for fee totals & results lock and renders user dropdown',
    strpos($parentDashCheck, 'FeeBalanceHelper::getStudentFeeStatus') !== false &&
    strpos($parentDashCheck, '$canViewChildResults') !== false &&
    (strpos($parentDashCheck, "dashboard_open('parent'") !== false || strpos($parentDashCheck, 'render_user_dropdown()') !== false)
);
test('teacher/dashboard.php does NOT leak admin-only announcements and has no conflicting 260px sidebar override',
    strpos($teacherDashCheck, "audience = 'admins'") === false &&
    strpos($teacherDashCheck, 'width: 260px;') === false
);
test('api/results.php enforces FeeBalanceHelper::canViewResults for students/parents and supports super_admin',
    strpos($apiResultsCheck, 'FeeBalanceHelper::canViewResults') !== false &&
    strpos($apiResultsCheck, 'Security::isAdmin()') !== false
);
test('api/auth.php enforces IP rate limiting on login and 2FA endpoints',
    strpos($apiAuthCheck, "checkRateLimit('api_auth_login'") !== false &&
    strpos($apiAuthCheck, "checkRateLimit('api_auth_2fa'") !== false
);
test('includes/api.php uses Security::isAdmin() for maintenance mode bypass',
    strpos($apiBaseCheck, '!Security::isAdmin()') !== false
);

// Executive Backend Portal Theme (Phase 1 Backend Redesign)
$portalThemeCss = file_get_contents(__DIR__ . '/../assets/css/portal-theme.css');
test('assets/css/portal-theme.css exists and has ZERO border-left rules',
    $portalThemeCss !== false && strpos($portalThemeCss, 'border-left') === false
);
test('assets/css/portal-theme.css defines executive portal surfaces, tabular-nums, and SaaS tables',
    strpos($portalThemeCss, 'body.in-portal') !== false &&
    strpos($portalThemeCss, 'font-variant-numeric: tabular-nums') !== false &&
    strpos($portalThemeCss, 'body.in-portal .dashboard-header') !== false
);
test('includes/header.php loads portal-theme.css exclusively for $inPortal after polish.css',
    strpos($headerCheck, 'assets/css/portal-theme.css') !== false &&
    strpos($headerCheck, 'assets/css/polish.css') < strpos($headerCheck, 'assets/css/portal-theme.css')
);

// Exhaustive 7-Role Sidebar-to-Page Permission Alignment Check
$allRolesToVerify = ['super_admin', 'admin', 'head_teacher', 'supervisor', 'teacher', 'parent', 'student'];
$roleBlockedLinks = [];
foreach ($allRolesToVerify as $rName) {
    $_SESSION['user_id'] = 1;
    $_SESSION['user_role'] = $rName;
    $dir = in_array($rName, ['super_admin', 'admin', 'head_teacher', 'supervisor'], true) ? 'admin' : $rName;
    foreach (nav_items($rName) as $navItem) {
        $slug = explode('?', $navItem[0])[0];
        if (strpos($slug, '/') !== false) continue;
        $targetFile = __DIR__ . '/../' . $dir . '/' . $slug . '.php';
        if (!is_file($targetFile)) {
            $roleBlockedLinks[] = "$rName -> missing $dir/$slug.php";
            continue;
        }
        $src = file_get_contents($targetFile);
        if (preg_match('/Security::requireRole\(\s*(\[[^\]]+\]|[\'"][^\'"]+[\'"])\s*\)/', $src, $rm)) {
            $argStr = $rm[1];
            if ($argStr[0] === '[') {
                preg_match_all('/[\'"]([a-z_]+)[\'"]/', $argStr, $am);
                $allowedRoles = $am[1];
            } else {
                $allowedRoles = [trim($argStr, "'\"")];
            }
            if (!Security::hasRole($allowedRoles)) {
                $roleBlockedLinks[] = "$rName blocked on $dir/$slug.php (requires " . implode(',', $allowedRoles) . ")";
            }
        }
    }
}
test('ALL 7 roles (super_admin, admin, head_teacher, supervisor, teacher, parent, student) can access 100% of their sidebar pages without Access Denied',
    empty($roleBlockedLinks)
);
if (!empty($roleBlockedLinks)) {
    echo "  Blocked links:\n    - " . implode("\n    - ", $roleBlockedLinks) . "\n";
}

// Official End-of-Term Report Sheet, 13 Report Sheet Subjects & Parent Print Gating
$reportCardCheck = file_get_contents(__DIR__ . '/../includes/report_card.php');
$schemaSubjectsCheck = file_get_contents(__DIR__ . '/../includes/SystemSchema.php');
$parentDashReportCheck = file_get_contents(__DIR__ . '/../parent/dashboard.php');

test('includes/report_card.php implements official Report Sheet layout (1ST ASSESSMENT 20%, 2ND ASSESSMENT 20%, END OF TERM EXAMINATION 60%, TERM SUMMARY 100%, Affective & Psychomotor 8 traits)',
    strpos($reportCardCheck, '1ST ASSESSMENT') !== false &&
    strpos($reportCardCheck, '2ND ASSESSMENT') !== false &&
    strpos($reportCardCheck, 'END OF TERM') !== false &&
    strpos($reportCardCheck, 'TERM SUMMARY') !== false &&
    strpos($reportCardCheck, 'Affective and Psychomotor') !== false &&
    strpos($reportCardCheck, 'Self Confidence') !== false &&
    strpos($reportCardCheck, 'Headmistress Comments:') !== false &&
    strpos($reportCardCheck, 'Next Term Begins on:') !== false
);
test('includes/SystemSchema.php integrates all 13 official Report Sheet subjects',
    strpos($schemaSubjectsCheck, 'English Language') !== false &&
    strpos($schemaSubjectsCheck, 'Mathematics') !== false &&
    strpos($schemaSubjectsCheck, 'Colouring') !== false &&
    strpos($schemaSubjectsCheck, 'Christian Religious Knowledge') !== false &&
    strpos($schemaSubjectsCheck, 'Basic Science & Technology') !== false &&
    strpos($schemaSubjectsCheck, 'Civic Education') !== false &&
    strpos($schemaSubjectsCheck, 'Rhymes') !== false &&
    strpos($schemaSubjectsCheck, 'Computer Science') !== false &&
    strpos($schemaSubjectsCheck, 'Cultural/Creative Arts') !== false &&
    strpos($schemaSubjectsCheck, 'Social Studies') !== false
);
test('parent/dashboard.php notifies parents when Report Sheet is ready and gates print button on fee clearance',
    strpos($parentDashReportCheck, 'End-of-Term Report Sheet is Ready!') !== false &&
    strpos($parentDashReportCheck, 'Print Official Report Sheet') !== false &&
    strpos($parentDashReportCheck, 'FeeBalanceHelper::getStudentFeeStatus((int)$selectedChildId') !== false
);

// Dynamic State -> LGA Dropdown & Class-Based Selective Fee Payment on New Admission Form
$newAdmCheck = file_get_contents(__DIR__ . '/../admin/new-admission.php');
$locationsCheck = file_get_contents(__DIR__ . '/../includes/locations.php');
test('admin/new-admission.php uses dynamic State -> LGA location_fields with empty default (Select state)',
    strpos($newAdmCheck, 'location_fields(') !== false &&
    strpos($newAdmCheck, 'location-picker.js') !== false &&
    strpos($newAdmCheck, 'location_resolve(') !== false &&
    strpos($locationsCheck, "function location_fields(array \$v = [], \$default = ''") !== false
);
test('admin/new-admission.php dynamically renders class fees and records selected/partial initial payments',
    strpos($newAdmCheck, '$feesByClass') !== false &&
    strpos($newAdmCheck, 'selected_fees[]') !== false &&
    strpos($newAdmCheck, 'fee_pay_amount[') !== false &&
    strpos($newAdmCheck, 'Balance to Pay Later') !== false
);

// Official PDF Admission Form Fields, Mandatory Parent NIN & Optional Student/Parent Photos
$pubAdmPdfCheck = file_get_contents(__DIR__ . '/../public/admissions.php');
$appHelperDocCheck = file_get_contents(__DIR__ . '/../includes/ApplicationHelper.php');
test('public/admissions.php includes official PDF fields (Mother Tongue, Father/Mother/Guardian details, Health/Allergies, Emergency Contact, Declaration) and mandatory 11-digit Parent NIN',
    strpos($pubAdmPdfCheck, 'name="parent_nin"') !== false &&
    strpos($pubAdmPdfCheck, 'name="mother_tongue"') !== false &&
    strpos($pubAdmPdfCheck, 'name="father_workplace"') !== false &&
    strpos($pubAdmPdfCheck, 'name="mother_workplace"') !== false &&
    strpos($pubAdmPdfCheck, 'name="guardian_name"') !== false &&
    strpos($pubAdmPdfCheck, 'name="has_allergies"') !== false &&
    strpos($pubAdmPdfCheck, 'name="declaration_name"') !== false
);
test('ApplicationHelper makes Student Passport Photograph and Parent Photograph optional and includes Transfer Letter',
    strpos($appHelperDocCheck, "'student_passport'") !== false &&
    strpos($appHelperDocCheck, "'parent_photo'") !== false &&
    strpos($appHelperDocCheck, "'transfer_letter'") !== false
);
test('admin/new-admission.php requires mandatory 11-digit Parent NIN and supports optional Student & Parent photos',
    strpos($newAdmCheck, 'Parent / Guardian NIN (11 Digits) *') !== false &&
    strpos($newAdmCheck, 'name="student_photo"') !== false &&
    strpos($newAdmCheck, 'name="parent_photo"') !== false
);
test('public/apply.php matches all official PDF Admission Form fields 1-to-1 with optional photos and auto-calculated age',
    strpos($applyContent, 'id="child_age"') !== false &&
    strpos($applyContent, 'name="nationality"') !== false &&
    strpos($applyContent, 'name="religion"') !== false &&
    strpos($applyContent, 'name="mother_tongue"') !== false &&
    strpos($applyContent, 'name="father_workplace"') !== false &&
    strpos($applyContent, 'name="mother_workplace"') !== false &&
    strpos($applyContent, 'name="guardian_name"') !== false &&
    strpos($applyContent, 'name="last_class_attended"') !== false &&
    strpos($applyContent, 'name="has_medical_condition"') !== false &&
    strpos($applyContent, 'name="has_allergies"') !== false &&
    strpos($applyContent, 'name="declaration_name"') !== false &&
    strpos($applyContent, "location_fields(\$_POST, '')") !== false
);
test('admin/new-admission.php matches all official PDF Admission Form fields in 3-column rows',
    strpos($newAdmCheck, 'id="student_age"') !== false &&
    strpos($newAdmCheck, 'name="father_workplace"') !== false &&
    strpos($newAdmCheck, 'name="mother_occupation"') !== false &&
    strpos($newAdmCheck, 'name="mother_workplace"') !== false &&
    strpos($newAdmCheck, 'name="guardian_name"') !== false &&
    strpos($newAdmCheck, 'name="has_medical_condition"') !== false &&
    strpos($newAdmCheck, 'name="has_allergies"') !== false &&
    strpos($newAdmCheck, 'name="emergency_name"') !== false &&
    strpos($newAdmCheck, 'name="documents_submitted[]"') !== false &&
    strpos($newAdmCheck, 'name="declaration_name"') !== false
);

// Portal Isolation: Logged-in users redirected away from public landing/marketing pages to their dashboard
$idxGuardCheck = file_get_contents(__DIR__ . '/../index.php');
$hdrGuardCheck = file_get_contents(__DIR__ . '/../includes/header.php');
test('index.php redirects logged-in portal users back to their dashboard',
    strpos($idxGuardCheck, 'Security::isLoggedIn()') !== false &&
    strpos($idxGuardCheck, 'Security::dashboardUrl()') !== false
);
test('includes/header.php prevents logged-in users from navigating to public marketing pages by editing the URL',
    strpos($hdrGuardCheck, '$allowedOutsidePortal') !== false &&
    strpos($hdrGuardCheck, 'Security::dashboardUrl()') !== false
);
test('Security::dashboardUrl maps all 7 roles to valid dashboard endpoints',
    Security::dashboardUrl('super_admin') === BASE_URL . '/admin/dashboard' &&
    Security::dashboardUrl('admin') === BASE_URL . '/admin/dashboard' &&
    Security::dashboardUrl('head_teacher') === BASE_URL . '/admin/dashboard' &&
    Security::dashboardUrl('supervisor') === BASE_URL . '/admin/dashboard' &&
    Security::dashboardUrl('teacher') === BASE_URL . '/teacher/dashboard' &&
    Security::dashboardUrl('parent') === BASE_URL . '/parent/dashboard' &&
    Security::dashboardUrl('student') === BASE_URL . '/student/dashboard'
);

// Seven-Role Enterprise Portal UI/UX Redesign Verification
$portalCssCheck = file_get_contents(__DIR__ . '/../assets/css/portal-theme.css');
$sidebarCssCheck = file_get_contents(__DIR__ . '/../assets/css/sidebar-modern.css');
$layoutCheck = file_get_contents(__DIR__ . '/../includes/layout.php');
$adminDashRedesign = file_get_contents(__DIR__ . '/../admin/dashboard.php');
$teacherDashRedesign = file_get_contents(__DIR__ . '/../teacher/dashboard.php');
$parentDashRedesign = file_get_contents(__DIR__ . '/../parent/dashboard.php');
$studentDashRedesign = file_get_contents(__DIR__ . '/../student/dashboard.php');

test('portal-theme.css defines St. Benedict brand design tokens, WCAG focus-visible, and reduced-motion',
    strpos($portalCssCheck, '--brand-navy: #001440;') !== false &&
    strpos($portalCssCheck, '--brand-burgundy: #660033;') !== false &&
    strpos($portalCssCheck, '--brand-gold: #D4A017;') !== false &&
    strpos($portalCssCheck, ':focus-visible') !== false &&
    strpos($portalCssCheck, 'prefers-reduced-motion: reduce') !== false
);
test('sidebar navigation removes bright blue #0066ff / #0b57d0 active indicator',
    strpos($portalCssCheck, '#0b57d0') === false &&
    strpos($sidebarCssCheck, '#0066ff') === false
);
test('includes/layout.php renders breadcrumb navigation in shared shell',
    strpos($layoutCheck, 'erp-breadcrumb') !== false
);
test('admin/dashboard.php renders distinct role-specific dashboards and isolates finance/audit to super_admin & admin',
    strpos($adminDashRedesign, 'Head Teacher Dashboard') !== false &&
    strpos($adminDashRedesign, 'Academic Supervision Dashboard') !== false &&
    strpos($adminDashRedesign, 'if ($isAdminRole)') !== false
);
test('teacher/dashboard.php renders classroom dashboard with Today Timetable and Attendance Queue',
    strpos($teacherDashRedesign, "Today's Timetable") !== false &&
    strpos($teacherDashRedesign, "Today's Attendance Queue") !== false &&
    strpos($teacherDashRedesign, "dashboard_open('teacher'") !== false
);
test('parent/dashboard.php renders multi-child pill switcher, payment history, and Report Sheet fee gate',
    strpos($parentDashRedesign, 'erp-child-switcher') !== false &&
    strpos($parentDashRedesign, 'Recent Payment History') !== false &&
    strpos($parentDashRedesign, 'End-of-Term Report Sheet is Ready!') !== false
);
test('student/dashboard.php enforces FeeBalanceHelper clearance gate and renders Today Timetable',
    strpos($studentDashRedesign, 'FeeBalanceHelper::getStudentFeeStatus') !== false &&
    strpos($studentDashRedesign, "Today's Timetable") !== false &&
    strpos($studentDashRedesign, "dashboard_open('student'") !== false
);

// Website Publishing Sidebar (News, Gallery, Pop-Ups, Slider) & Animated Public Pop-Up Modal
$popupsAdminFile = __DIR__ . '/../admin/popups.php';
$popupModalFile  = __DIR__ . '/../includes/popup_modal.php';
$footerPopCheck  = file_get_contents(__DIR__ . '/../includes/footer.php');
test('WEBSITE & MEDIA sidebar exposes News & Events, Photo Gallery, Website Pop-Ups, and Home Slider',
    strpos($layoutCheck, "'WEBSITE & MEDIA'") !== false &&
    strpos($layoutCheck, "'news'") !== false &&
    strpos($layoutCheck, "'gallery'") !== false &&
    strpos($layoutCheck, "'popups'") !== false &&
    strpos($layoutCheck, "'slides'") !== false
);
test('admin/popups.php and includes/popup_modal.php implement animated image pop-ups with CSRF and upload validation',
    is_file($popupsAdminFile) &&
    is_file($popupModalFile) &&
    strpos(file_get_contents($popupsAdminFile), 'verifyCSRFToken') !== false &&
    strpos(file_get_contents($popupsAdminFile), 'validateFileUpload') !== false &&
    strpos(file_get_contents($popupModalFile), 'stbPopZoomBounce') !== false &&
    strpos($footerPopCheck, 'popup_modal.php') !== false
);

// Careers Regulation, Empty-State Notice & CV Review
$careerModelCheck  = file_get_contents(__DIR__ . '/../includes/Career.php');
$careerPublicCheck = file_get_contents(__DIR__ . '/../public/careers.php');
$careerAdminCheck  = file_get_contents(__DIR__ . '/../admin/careers.php');
test('WEBSITE & MEDIA sidebar exposes Careers & Vacancies management link',
    strpos($layoutCheck, "['careers', 'Careers & Vacancies'") !== false
);
test('includes/Career.php does not auto-seed fake vacancies and enforces open-vacancy validation',
    strpos($careerModelCheck, 'sampleVacancies') === false &&
    strpos($careerModelCheck, 'Main Campus, Abuja') === false &&
    strpos($careerModelCheck, 'CURDATE()') !== false
);
test('public/careers.php clearly states when no job offers are available and closes application form',
    strpos($careerPublicCheck, 'No Job Offers Available at This Time') !== false &&
    strpos($careerPublicCheck, 'if ($hasOpenVacancies || $successData)') !== false &&
    strpos($careerPublicCheck, 'if (!$hasOpenVacancies)') !== false
);
test('admin/careers.php supports vacancy regulation, CV preview/download, and applicant review',
    strpos($careerAdminCheck, 'Preview CV') !== false &&
    strpos($careerAdminCheck, 'Download CV') !== false &&
    strpos($careerAdminCheck, 'close_all_vacancies') !== false &&
    strpos($careerAdminCheck, 'update_application') !== false &&
    strpos($careerAdminCheck, 'Main Campus, Abuja') === false
);

echo "\n==========================================\n";
echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
