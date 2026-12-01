<?php
// public/fee-structure.php - Printable Official Admission Requirements & Fee Structure
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/security.php';
require_once __DIR__ . '/../includes/ApplicationHelper.php';
require_once __DIR__ . '/../includes/paystack.php';

$schedule = ApplicationHelper::getAdmissionFeeSchedule();
$bankName = school_bank_name();
$acctName = school_account_name();
$acctNum  = school_account_number();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official Fee Structure - <?php echo e(SCHOOL_NAME); ?></title>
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
        .sheet-head {
            background: linear-gradient(135deg, #001440 0%, #000c29 100%);
            color: #ffffff;
            padding: 26px 30px;
            display: flex;
            align-items: center;
            gap: 18px;
            border-bottom: 4px solid #FFD700;
        }
        .sheet-head img {
            width: 72px;
            height: 72px;
            object-fit: contain;
            background: #ffffff;
            border-radius: 10px;
            padding: 4px;
            flex-shrink: 0;
        }
        .sheet-head h1 {
            margin: 0 0 4px;
            font-size: 1.3rem;
            letter-spacing: 0.3px;
            color: #ffffff;
        }
        .sheet-head .meta {
            font-size: 0.84rem;
            color: rgba(255, 255, 255, 0.88);
            line-height: 1.45;
        }
        .sheet-body { padding: 26px 30px; }
        .doc-title {
            text-align: center;
            margin: 0 0 22px;
            padding-bottom: 14px;
            border-bottom: 2px solid #001440;
        }
        .doc-title h2 {
            margin: 0 0 4px;
            color: #001440;
            font-size: 1.25rem;
            text-transform: uppercase;
            letter-spacing: 0.6px;
        }
        .doc-title p {
            margin: 0;
            color: #475569;
            font-size: 0.86rem;
        }
        .fee-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
            margin-bottom: 22px;
        }
        .fee-box {
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            overflow: hidden;
        }
        .fee-box-head {
            background: #001440;
            color: #FFD700;
            padding: 11px 16px;
            font-weight: 800;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        td, th {
            padding: 10px 16px;
            border-bottom: 1px solid #e2e8f0;
            font-size: 0.9rem;
        }
        tfoot th {
            background: #f8fafc;
            border-top: 2px solid #001440;
            border-bottom: none;
            color: #001440;
            font-weight: 800;
        }
        .amt { text-align: right; font-weight: 700; white-space: nowrap; color: #001440; }
        .subtotal-bar {
            background: #001440;
            color: #ffffff;
            border-radius: 10px;
            padding: 16px 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 22px;
        }
        .subtotal-bar span { color: #FFD700; font-weight: 700; font-size: 0.92rem; letter-spacing: 0.6px; }
        .subtotal-bar strong { font-size: 1.4rem; font-weight: 800; }
        .bank-card {
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 16px 20px;
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 14px;
        }
        .bank-card h4 { margin: 0 0 6px; color: #001440; font-size: 0.92rem; }
        .bank-card p { margin: 0; font-size: 0.86rem; color: #334155; line-height: 1.55; }
        @media (max-width: 700px) {
            .sheet-head { flex-direction: column; text-align: center; padding: 20px 16px; }
            .sheet-body { padding: 18px 16px; }
            .fee-grid { grid-template-columns: 1fr; }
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
            <a href="<?php echo BASE_URL; ?>/public/apply" class="btn btn-outline"><i class="fas fa-edit"></i> Apply Online</a>
            <button type="button" class="btn btn-primary" onclick="window.print()"><i class="fas fa-print"></i> Print / Save as PDF</button>
        </div>
    </div>

    <div class="sheet">
        <div class="sheet-head">
            <img src="<?php echo BASE_URL; ?>/assets/images/logo.png?v=39" alt="<?php echo e(SCHOOL_NAME); ?>">
            <div>
                <h1><?php echo e(SCHOOL_NAME); ?></h1>
                <div class="meta">
                    <i class="fas fa-map-marker-alt"></i> <?php echo e(school_address()); ?><br>
                    <i class="fas fa-phone"></i> <?php echo e(school_phone()); ?> &nbsp;&bull;&nbsp;
                    <i class="fas fa-envelope"></i> <?php echo e(school_email()); ?>
                </div>
            </div>
        </div>

        <div class="sheet-body">
            <div class="doc-title">
                <h2>Admission Requirements &amp; Official Fee Structure</h2>
                <p>Only the <strong>&#8358;<?php echo number_format($schedule['form_fee'], 0); ?> Admission Form fee</strong> is required to submit an online application.</p>
            </div>

            <div class="fee-grid">
                <div class="fee-box">
                    <div class="fee-box-head"><i class="fas fa-graduation-cap"></i> Admission &amp; Term Fees</div>
                    <table>
                        <tbody>
                            <?php foreach ($schedule['admission_fees'] as $item): ?>
                            <tr>
                                <td><?php echo e($item['label']); ?></td>
                                <td class="amt">&#8358;<?php echo number_format($item['amount'], 0); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>Total</th>
                                <th class="amt">&#8358;<?php echo number_format($schedule['admission_fees_total'], 0); ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="fee-box">
                    <div class="fee-box-head"><i class="fas fa-tshirt"></i> Pupils Needs</div>
                    <table>
                        <tbody>
                            <?php foreach ($schedule['pupils_needs'] as $item): ?>
                            <tr>
                                <td><?php echo e($item['label']); ?></td>
                                <td class="amt">&#8358;<?php echo number_format($item['amount'], 0); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th>Total</th>
                                <th class="amt">&#8358;<?php echo number_format($schedule['pupils_needs_total'], 0); ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            <div class="subtotal-bar">
                <span>SUB-TOTAL (ADMISSION FEES + PUPILS NEEDS)</span>
                <strong>&#8358;<?php echo number_format($schedule['subtotal'], 0); ?></strong>
            </div>

            <div class="bank-card">
                <div>
                    <h4><i class="fas fa-university" style="color:#660033;"></i> Official Bank Details</h4>
                    <p>
                        <strong>Bank:</strong> <?php echo e($bankName); ?><br>
                        <strong>Account Name:</strong> <?php echo e($acctName); ?><br>
                        <strong>Account Number:</strong> <strong style="color:#660033;"><?php echo e($acctNum); ?></strong>
                    </p>
                </div>
                <div>
                    <h4><i class="fas fa-file-alt" style="color:#660033;"></i> Required Documents</h4>
                    <p>
                        &bull; Birth Certificate (original &amp; copy)<br>
                        &bull; Recent Passport Photograph<br>
                        &bull; Immunization / Health Record<br>
                        &bull; Previous School Report (if applicable)
                    </p>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
