<?php
// public/prospectus.php - Printable Official School Prospectus
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../includes/ApplicationHelper.php';
require_once __DIR__ . '/../includes/paystack.php';

$schedule = ApplicationHelper::getAdmissionFeeSchedule();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>School Prospectus - <?php echo e(SCHOOL_NAME); ?></title>
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/vendor/fontawesome/all.min.css">
    <link rel="icon" type="image/png" sizes="32x32" href="<?php echo BASE_URL; ?>/assets/images/favicon-32x32.png?v=39">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0;
            padding: 24px 16px 48px;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            font-size: 14px;
            background: #f1f5f9;
            color: #1e293b;
        }
        .toolbar {
            max-width: 860px;
            margin: 0 auto 16px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 18px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.9rem;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
        }
        .btn-primary { background: #660033; color: #ffffff; }
        .btn-primary:hover { background: #4d0026; }
        .btn-outline { background: #ffffff; color: #001440; border-color: #cbd5e1; }
        .btn-outline:hover { background: #f8fafc; }
        .sheet {
            max-width: 860px;
            margin: 0 auto;
            background: #ffffff;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 20, 64, 0.08);
            border: 1px solid #cbd5e1;
        }
        .cover {
            background: linear-gradient(135deg, #001440 0%, #000c29 100%);
            color: #ffffff;
            padding: 36px 30px;
            text-align: center;
            border-bottom: 5px solid #FFD700;
        }
        .cover img {
            width: 96px;
            height: 96px;
            object-fit: contain;
            background: #ffffff;
            border-radius: 14px;
            padding: 6px;
            margin-bottom: 14px;
        }
        .cover h1 { margin: 0 0 6px; font-size: 1.5rem; color: #ffffff; }
        .cover .motto { color: #FFD700; font-style: italic; font-weight: 600; margin-bottom: 10px; }
        .cover .pill {
            display: inline-block;
            background: #660033;
            color: #ffffff;
            padding: 5px 16px;
            border-radius: 999px;
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 0.8px;
            text-transform: uppercase;
        }
        .body { padding: 28px 32px; }
        .sec { margin-bottom: 24px; }
        .sec h2 {
            margin: 0 0 10px;
            color: #001440;
            font-size: 1.1rem;
            padding-bottom: 6px;
            border-bottom: 2px solid #001440;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .sec h2 i { color: #660033; }
        .grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
        .grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px 16px;
        }
        .box h3 { margin: 0 0 6px; font-size: 0.95rem; color: #001440; }
        .box p { margin: 0; font-size: 0.86rem; color: #475569; line-height: 1.55; }
        .footer-bar {
            background: #001440;
            color: #ffffff;
            padding: 18px 24px;
            text-align: center;
            font-size: 0.86rem;
            line-height: 1.6;
        }
        @media (max-width: 700px) {
            .grid-3, .grid-2 { grid-template-columns: 1fr; }
            .body { padding: 18px 16px; }
        }
        @media print {
            body { background: #ffffff; padding: 0; }
            .toolbar { display: none !important; }
            .sheet { box-shadow: none; border: none; max-width: 100%; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="<?php echo BASE_URL; ?>/public/admissions" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Back to Admissions</a>
        <div style="display:flex; gap:10px; flex-wrap:wrap;">
            <a href="<?php echo BASE_URL; ?>/public/fee-structure" class="btn btn-outline"><i class="fas fa-file-invoice-dollar"></i> Fee Structure</a>
            <button type="button" class="btn btn-primary" onclick="window.print()"><i class="fas fa-print"></i> Print / Save as PDF</button>
        </div>
    </div>

    <div class="sheet">
        <div class="cover">
            <img src="<?php echo BASE_URL; ?>/assets/images/logo.png?v=39" alt="<?php echo e(SCHOOL_NAME); ?>">
            <h1><?php echo e(SCHOOL_NAME); ?></h1>
            <div class="motto"><?php echo e(school_motto()); ?></div>
            <span class="pill">Official School Prospectus</span>
        </div>

        <div class="body">
            <div class="sec">
                <h2><i class="fas fa-school"></i> Our Story &amp; Philosophy</h2>
                <p style="margin:0 0 10px; line-height:1.65; color:#334155;"><?php echo e(cms('about.story_lead')); ?></p>
                <p style="margin:0 0 10px; line-height:1.65; color:#475569; font-size:0.88rem;"><?php echo e(cms('about.story_p1')); ?></p>
                <p style="margin:0; line-height:1.65; color:#475569; font-size:0.88rem;"><?php echo e(cms('about.story_p2')); ?></p>
            </div>

            <div class="sec">
                <h2><i class="fas fa-columns"></i> Educational Philosophy: The Six Pillars</h2>
                <div class="grid-3">
                    <?php foreach (school_six_pillars() as $pillar): ?>
                    <div class="box"><h3><?php echo e($pillar['title']); ?></h3><p><?php echo e($pillar['desc']); ?></p></div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="sec">
                <h2><i class="fas fa-award"></i> Our Values: DRTIM</h2>
                <div class="grid-2">
                    <?php foreach (school_drtim_values() as $val): ?>
                    <div class="box"><h3><?php echo e($val['letter'] . ' – ' . $val['title']); ?></h3><p><?php echo e($val['desc']); ?></p></div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="sec">
                <h2><i class="fas fa-bullseye"></i> Mission, Vision &amp; Goal</h2>
                <div class="grid-3">
                    <div class="box"><h3>Our Mission</h3><p><?php echo e(cms('home.mission')); ?></p></div>
                    <div class="box"><h3>Our Vision</h3><p><?php echo e(cms('home.vision')); ?></p></div>
                    <div class="box"><h3>Our Goal</h3><p><?php echo e(cms('home.goal')); ?></p></div>
                </div>
            </div>

            <div class="sec">
                <h2><i class="fas fa-book-open"></i> Academic Programmes (British EYFS)</h2>
                <div class="grid-2">
                    <div class="box"><h3><?php echo e(cms('home.prog1_title')); ?> (<?php echo e(cms('home.prog1_age')); ?>)</h3><p><?php echo e(cms('home.prog1_text')); ?></p></div>
                    <div class="box"><h3><?php echo e(cms('home.prog2_title')); ?> (<?php echo e(cms('home.prog2_age')); ?>)</h3><p><?php echo e(cms('home.prog2_text')); ?></p></div>
                    <div class="box"><h3><?php echo e(cms('home.prog3_title')); ?> (<?php echo e(cms('home.prog3_age')); ?>)</h3><p><?php echo e(cms('home.prog3_text')); ?></p></div>
                    <div class="box"><h3><?php echo e(cms('home.prog4_title')); ?> (<?php echo e(cms('home.prog4_age')); ?>)</h3><p><?php echo e(cms('home.prog4_text')); ?></p></div>
                </div>
            </div>

            <div class="sec">
                <h2><i class="fas fa-file-invoice-dollar"></i> Admissions &amp; Fees Summary</h2>
                <div class="box">
                    <p>
                        <strong>Admission Form Fee:</strong> &#8358;<?php echo number_format($schedule['form_fee'], 0); ?> &nbsp;&bull;&nbsp;
                        <strong>Registration:</strong> &#8358;10,000 &nbsp;&bull;&nbsp;
                        <strong>Tuition:</strong> &#8358;45,000 &nbsp;&bull;&nbsp;
                        <strong>Development / PTA / Exam:</strong> &#8358;2,000 each<br>
                        <strong>Pupils' Needs (Uniforms, Stockings, P.E., Friday Wear, Outing Polo, Tie &amp; Textbooks):</strong> &#8358;<?php echo number_format($schedule['pupils_needs_total'], 0); ?><br>
                        <strong>Total Admission &amp; Pupils' Needs Sub-Total:</strong> <strong style="color:#660033;">&#8358;<?php echo number_format($schedule['subtotal'], 0); ?></strong>
                    </p>
                </div>
            </div>
        </div>

        <div class="footer-bar">
            <strong><?php echo e(SCHOOL_NAME); ?></strong><br>
            <?php echo e(school_address()); ?><br>
            Phone: <?php echo e(school_phone()); ?> &nbsp;&bull;&nbsp; Email: <?php echo e(school_email()); ?>
        </div>
    </div>
</body>
</html>
