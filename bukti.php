<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "ahli") {
    header("Location: index.php");
    exit;
}

// Get payment ID from URL
$id_bayaran = isset($_GET['id']) ? intval($_GET['id']) : 0;

if($id_bayaran == 0) {
    header("Location: dashboardahli.php");
    exit;
}

$nama_ahli = htmlspecialchars($_SESSION['nama'] ?? 'Ahli Berdaftar');
$id_ahli = $_SESSION['id'] ?? 'M001';

// Connect to database
require_once __DIR__ . '/config.php';

// Get payment details
$payment_data = null;
$ahli_data = null;

if(!$conn->connect_error) {
    $stmt = $conn->prepare("SELECT * FROM bayaran WHERE id_bayaran = ? AND id_ahli = ?");
    $stmt->bind_param("is", $id_bayaran, $id_ahli);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if($result->num_rows > 0) {
        $payment_data = $result->fetch_assoc();
        
        $stmt2 = $conn->prepare("SELECT * FROM ahli WHERE id_ahli = ?");
        $stmt2->bind_param("s", $id_ahli);
        $stmt2->execute();
        $ahli_result = $stmt2->get_result();
        
        if($ahli_result->num_rows > 0) {
            $ahli_data = $ahli_result->fetch_assoc();
            $payment_data['nama_ahli'] = $ahli_data['nama_ahli'] ?? $nama_ahli;
            $payment_data['no_tel'] = $ahli_data['no_tel'] ?? '';
            $payment_data['alamat'] = $ahli_data['alamat'] ?? '';
            $payment_data['email'] = $ahli_data['email'] ?? '';
        }
        $stmt2->close();
    } else {
        header("Location: dashboardahli.php");
        exit;
    }
    $stmt->close();
}

$conn->close();

// Generate receipt number and verification code
$receipt_no = "RS/" . date('dmY', strtotime($payment_data['tarikh_bayaran'])) . str_pad($id_bayaran, 4, '0', STR_PAD_LEFT);
$verification_code = strtoupper(substr(md5($id_bayaran . $payment_data['tarikh_bayaran']), 0, 12));
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resit - <?= $receipt_no ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        @page {
            size: A4 landscape;
            margin: 0;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
        }

        .receipt-wrapper {
            width: 297mm;
            height: 210mm;
            background: white;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            position: relative;
            padding: 15mm;
        }

        .receipt-page {
            width: 100%;
            height: 100%;
            border: 4px solid #2c5f2d;
            position: relative;
            overflow: hidden;
        }

        /* Decorative Corners */
        .corner-decoration {
            position: absolute;
            width: 40px;
            height: 40px;
            border-style: solid;
            border-color: #d4af37;
        }

        .corner-decoration.top-left {
            top: -2px;
            left: -2px;
            border-width: 4px 0 0 4px;
        }

        .corner-decoration.top-right {
            top: -2px;
            right: -2px;
            border-width: 4px 4px 0 0;
        }

        .corner-decoration.bottom-left {
            bottom: -2px;
            left: -2px;
            border-width: 0 0 4px 4px;
        }

        .corner-decoration.bottom-right {
            bottom: -2px;
            right: -2px;
            border-width: 0 4px 4px 0;
        }

        /* Header Section */
        .receipt-header {
            background: linear-gradient(135deg, #2c5f2d 0%, #1e3a5f 100%);
            padding: 20px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: relative;
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 20px;
        }

        .logo-box {
            width: 80px;
            height: 80px;
            background: white;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 20px rgba(0,0,0,0.2);
        }

        .logo-box img {
            width: 65px;
            height: 65px;
            object-fit: contain;
        }

        .logo-box i {
            font-size: 2.5rem;
            color: #2c5f2d;
        }

        .company-info {
            color: white;
        }

        .company-info h1 {
            font-size: 1.3rem;
            font-weight: 800;
            margin-bottom: 5px;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .company-info p {
            font-size: 0.85rem;
            opacity: 0.9;
        }

        .header-right {
            text-align: right;
            color: white;
        }

        .receipt-title {
            font-size: 2.2rem;
            font-weight: 900;
            letter-spacing: 3px;
            margin-bottom: 8px;
        }

        .receipt-number {
            font-size: 0.95rem;
            opacity: 0.9;
        }

        .receipt-number span {
            font-weight: 700;
            color: #d4af37;
        }

        /* Body Grid */
        .receipt-body {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0;
            height: calc(100% - 120px - 60px);
        }

        /* Left Section */
        .left-section {
            padding: 30px 40px;
            background: #f8f9fa;
            border-right: 3px solid #e9ecef;
        }

        .info-block {
            margin-bottom: 25px;
        }

        .info-title {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            color: #6c757d;
            margin-bottom: 10px;
            letter-spacing: 1px;
        }

        .info-grid {
            display: grid;
            gap: 8px;
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid #dee2e6;
        }

        .info-label {
            font-size: 0.85rem;
            color: #495057;
            font-weight: 500;
        }

        .info-value {
            font-size: 0.85rem;
            color: #212529;
            font-weight: 600;
            text-align: right;
        }

        /* Payment Details Table */
        .payment-table {
            background: white;
            border-radius: 8px;
            overflow: hidden;
            margin-top: 15px;
        }

        .payment-table table {
            width: 100%;
            border-collapse: collapse;
        }

        .payment-table th {
            background: #2c5f2d;
            color: white;
            padding: 10px;
            font-size: 0.8rem;
            font-weight: 600;
            text-align: left;
        }

        .payment-table td {
            padding: 12px 10px;
            font-size: 0.85rem;
            border-bottom: 1px solid #e9ecef;
        }

        .payment-table .item-desc {
            color: #6c757d;
            font-size: 0.8rem;
            margin-top: 4px;
        }

        /* Right Section */
        .right-section {
            padding: 30px 40px;
            background: white;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        /* Transaction Summary */
        .transaction-summary {
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .summary-title {
            font-size: 0.7rem;
            font-weight: 700;
            text-transform: uppercase;
            color: #6c757d;
            margin-bottom: 12px;
            letter-spacing: 1px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            font-size: 0.9rem;
        }

        .summary-row.total {
            border-top: 2px solid #2c5f2d;
            margin-top: 8px;
            padding-top: 12px;
            font-size: 1rem;
            font-weight: 700;
        }

        .summary-label {
            color: #495057;
        }

        .summary-value {
            font-weight: 600;
            color: #212529;
        }

        .summary-row.total .summary-value {
            color: #2c5f2d;
            font-size: 1.3rem;
        }

        /* Amount Display */
        .amount-highlight {
            background: linear-gradient(135deg, #2c5f2d 0%, #1e3a5f 100%);
            border-radius: 16px;
            padding: 25px;
            text-align: center;
            box-shadow: 0 10px 40px rgba(44, 95, 45, 0.3);
            margin-bottom: 20px;
        }

        .amount-label {
            color: rgba(255,255,255,0.8);
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 2px;
            margin-bottom: 8px;
        }

        .amount-value {
            color: white;
            font-size: 2.5rem;
            font-weight: 900;
            margin-bottom: 8px;
        }

        .amount-words {
            color: rgba(255,255,255,0.7);
            font-size: 0.8rem;
            font-style: italic;
        }

        /* Verification Stamp */
        .verification-section {
            background: white;
            border: 3px dashed #d4af37;
            border-radius: 12px;
            padding: 18px;
            text-align: center;
            position: relative;
        }

        .stamp-circle {
            width: 100px;
            height: 100px;
            margin: 0 auto 12px;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .stamp-circle img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            filter: drop-shadow(0 4px 12px rgba(44, 95, 45, 0.3));
        }

        .stamp-circle i {
            font-size: 2.5rem;
            color: #2c5f2d;
        }

        .stamp-circle::after {
            content: '';
            position: absolute;
            width: 110px;
            height: 110px;
            border: 2px dashed #d4af37;
            border-radius: 50%;
            animation: rotate 20s linear infinite;
        }

        @keyframes rotate {
            100% { transform: rotate(360deg); }
        }

        .verification-label {
            font-size: 0.7rem;
            color: #6c757d;
            font-weight: 600;
            text-transform: uppercase;
            margin-bottom: 6px;
        }

        .verification-code {
            font-family: 'Courier New', monospace;
            font-size: 1rem;
            font-weight: 700;
            color: #2c5f2d;
            letter-spacing: 2px;
        }

        /* Footer */
        .receipt-footer {
            background: #f8f9fa;
            border-top: 3px solid #2c5f2d;
            padding: 15px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .footer-note {
            font-size: 0.75rem;
            color: #6c757d;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .footer-note i {
            color: #2c5f2d;
        }

        .footer-contact {
            font-size: 0.75rem;
            color: #495057;
            font-weight: 600;
        }

        .qr-code {
            width: 45px;
            height: 45px;
            background: linear-gradient(135deg, #2c5f2d 0%, #1e3a5f 100%);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.3rem;
        }

        /* Action Buttons */
        .action-buttons {
            position: fixed;
            bottom: 30px;
            right: 30px;
            display: flex;
            gap: 15px;
            z-index: 1000;
        }

        .btn {
            padding: 15px 30px;
            border-radius: 12px;
            font-weight: 700;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            transition: all 0.3s;
            font-size: 0.9rem;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 20px rgba(0,0,0,0.2);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .btn-print {
            background: linear-gradient(135deg, #d4af37 0%, #f4d03f 100%);
            color: #1a1a1a;
        }

        .btn-back {
            background: white;
            color: #2c5f2d;
            border: 2px solid #2c5f2d;
        }

        .btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.3);
        }

        /* Print Styles */
        @media print {
            body {
                background: white;
                padding: 0;
            }

            .receipt-wrapper {
                box-shadow: none;
                margin: 0;
                padding: 15mm;
            }

            .action-buttons {
                display: none !important;
            }
        }
    </style>
</head>
<body>

<div class="receipt-wrapper">
    <div class="receipt-page">
        <!-- Corner Decorations -->
        <div class="corner-decoration top-left"></div>
        <div class="corner-decoration top-right"></div>
        <div class="corner-decoration bottom-left"></div>
        <div class="corner-decoration bottom-right"></div>

        <!-- Header -->
        <div class="receipt-header">
            <div class="header-left">
                <div class="logo-box">
                    <?php if(file_exists('assets/images/logo masjid.png')): ?>
                        <img src="assets/images/logo masjid.png" alt="Logo">
                    <?php else: ?>
                        <i class="fas fa-mosque"></i>
                    <?php endif; ?>
                </div>
                <div class="company-info">
                    <h1>E-Khairat Masjid Shuhada</h1>
                    <p>Sistem Pengurusan Khairat Kematian</p>
                </div>
            </div>
            <div class="header-right">
                <div class="receipt-title">RESIT</div>
                <div class="receipt-number">No. Resit: <span><?= $receipt_no ?></span></div>
            </div>
        </div>

        <!-- Body -->
        <div class="receipt-body">
            <!-- Left Section -->
            <div class="left-section">
                <!-- Receive From -->
                <div class="info-block">
                    <div class="info-title">Diterima Daripada:</div>
                    <div class="info-grid">
                        <div style="font-size: 1rem; font-weight: 700; color: #212529; margin-bottom: 5px;">
                            <?= htmlspecialchars($payment_data['nama_ahli']) ?>
                        </div>
                        <div style="font-size: 0.85rem; color: #6c757d;">
                            <?= htmlspecialchars($payment_data['email'] ?? '-') ?>
                        </div>
                        <div style="font-size: 0.85rem; color: #6c757d;">
                            <?= htmlspecialchars($payment_data['no_tel'] ?? '-') ?>
                        </div>
                    </div>
                </div>

                <!-- Transaction Details -->
                <div class="info-block">
                    <div class="info-title">No. Rujukan:</div>
                    <div class="info-item">
                        <span class="info-label">Tarikh Transaksi:</span>
                        <span class="info-value"><?= date('d/m/Y h:i A', strtotime($payment_data['tarikh_bayaran'])) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Kaedah:</span>
                        <span class="info-value">BAYARAN ONLINE</span>
                    </div>
                </div>

                <!-- Payment Items -->
                <div class="payment-table">
                    <table>
                        <thead>
                            <tr>
                                <th style="width: 50px;">No.</th>
                                <th>Butiran</th>
                                <th style="width: 130px; text-align: right;">Jumlah (RM)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>1.</td>
                                <td>
                                    <div style="font-weight: 600;">ID Ahli: <?= $payment_data['id_ahli'] ?></div>
                                    <div class="item-desc">
                                        Bayaran Khairat - <?= htmlspecialchars($payment_data['bulan_dipilih']) ?> <?= date('Y', strtotime($payment_data['tarikh_bayaran'])) ?>
                                    </div>
                                </td>
                                <td style="text-align: right; font-weight: 700;">
                                    <?= number_format($payment_data['jumlah'], 2) ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Notes -->
                <div style="margin-top: 15px; padding: 12px; background: white; border-radius: 8px;">
                    <div style="font-size: 0.7rem; font-weight: 700; text-transform: uppercase; color: #6c757d; margin-bottom: 8px;">
                        Catatan/Nota:
                    </div>
                    <div style="font-size: 0.8rem; color: #495057;">
                        Terima kasih atas sumbangan anda. Semoga Allah memberkati.
                    </div>
                </div>
            </div>

            <!-- Right Section -->
            <div class="right-section">
                <!-- Transaction Summary -->
                <div class="transaction-summary">
                    <div class="summary-title">Ringkasan Transaksi</div>
                    <div class="summary-row">
                        <span class="summary-label">Jumlah Kecil</span>
                        <span class="summary-value">RM <?= number_format($payment_data['jumlah'], 2) ?></span>
                    </div>
                    <div class="summary-row">
                        <span class="summary-label">Caj Transaksi</span>
                        <span class="summary-value">RM 0.00</span>
                    </div>
                    <div class="summary-row total">
                        <span class="summary-label">Jumlah Keseluruhan</span>
                        <span class="summary-value">RM <?= number_format($payment_data['jumlah'], 2) ?></span>
                    </div>
                </div>

                <!-- Amount Highlight -->
                <div class="amount-highlight">
                    <div class="amount-label">Jumlah Bayaran</div>
                    <div class="amount-value">RM <?= number_format($payment_data['jumlah'], 2) ?></div>
                    <div class="amount-words">
                        <?php
                        $amount = $payment_data['jumlah'];
                        if ($amount == 10.00) {
                            echo "Sepuluh Ringgit Sahaja";
                        } else {
                            echo number_format($amount, 2) . " Ringgit Sahaja";
                        }
                        ?>
                    </div>
                </div>

                <!-- Verification -->
                <div class="verification-section">
                    <div class="stamp-circle">
                        <?php if(file_exists('assets/images/cop.png')): ?>
                            <img src="assets/images/cop.png" alt="Cop Rasmi">
                        <?php else: ?>
                            <i class="fas fa-stamp"></i>
                        <?php endif; ?>
                    </div>
                    <div class="verification-label">Kod Pengesahan</div>
                    <div class="verification-code"><?= $verification_code ?></div>
                    <div style="margin-top: 8px; font-size: 0.7rem; color: #6c757d;">
                        <i class="fas fa-shield-alt"></i> Disahkan Secara Digital
                    </div>
                </div>
            </div>
        </div>

        <!-- Footer -->
        <div class="receipt-footer">
            <div>
                <div class="footer-note">
                    <i class="fas fa-info-circle"></i>
                    Resit ini adalah sah dan dijana secara automatik oleh sistem.
                </div>
                <div class="footer-contact" style="margin-top: 5px;">
                    <i class="fas fa-mosque"></i> Masjid Shuhada | 
                    <i class="fas fa-phone"></i> 03-1234-5678 | 
                    <i class="fas fa-envelope"></i> info@masjidshuhada.com
                </div>
            </div>
            <div class="qr-code">
                <i class="fas fa-qrcode"></i>
            </div>
        </div>
    </div>
</div>

<!-- Action Buttons -->
<div class="action-buttons">
    <button onclick="window.print()" class="btn btn-print">
        <i class="fas fa-print"></i> Cetak / PDF
    </button>
   <button onclick="window.location.href='dashboardahli.php'" class="btn btn-back">
    <i class="fas fa-arrow-left"></i> Kembali
</button>
</div>

</body>
</html>