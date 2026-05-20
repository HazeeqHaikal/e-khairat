<?php
session_start();

// Redirect jika tiada data pendaftaran
if (!isset($_SESSION['pending_registration'])) {
    header("Location: register.php");
    exit;
}

$registration_data = $_SESSION['pending_registration'];

require_once __DIR__ . '/config.php';

$error = "";
$success = "";
$yuran_pendaftaran = 20.00;
$payment_success = false;
$show_qr = false;
$show_barcode = false;
$payment_code = "";

// ============================================
// GET PAYMENT HISTORY FOR THIS IC (IF EXISTS)
// ============================================
$payment_history = [];
$ic_number = $registration_data['ic'];

// Check if user already registered (get id_user by IC)
$check_user = $conn->query("SELECT id_user FROM users WHERE no_kp='$ic_number'");
if($check_user && $check_user->num_rows > 0) {
    $user_row = $check_user->fetch_assoc();
    $id_user_existing = $user_row['id_user'];
    
    // Get registration payment history
    $reg_query = $conn->query("
        SELECT 
            'Yuran Pendaftaran' as jenis,
            jumlah,
            tarikh_bayar as tarikh,
            kaedah_bayaran,
            status_bayaran as status,
            keterangan
        FROM pembayaran 
        WHERE id_user = '$id_user_existing'
        ORDER BY tarikh_bayar DESC
    ");
    
    if($reg_query) {
        while($row = $reg_query->fetch_assoc()) {
            $payment_history[] = $row;
        }
    }
}

// ============================================
// PROSES PEMBAYARAN
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['confirm_payment'])) {
    $payment_method = $_POST['payment_method'];
    $transaction_id = "REG" . time() . rand(1000, 9999);
    $tarikh_bayaran = date('Y-m-d H:i:s');
    $payment_code = $transaction_id;
    
    // 1️⃣ Masukkan data ke jadual USERS
    $stmt_user = $conn->prepare("INSERT INTO users (nama, no_kp, kata_laluan, role, status_keahlian, tarikh_daftar) VALUES (?, ?, ?, 'ahli', 'Aktif', NOW())");
    $stmt_user->bind_param("sss", 
        $registration_data['nama'], 
        $registration_data['ic'], 
        $registration_data['kata_laluan_hashed']
    );

    if ($stmt_user->execute()) {
        $id_user = $stmt_user->insert_id;

        // 2️⃣ Masukkan ke jadual AHLI
        $stmt_ahli = $conn->prepare("INSERT INTO ahli (id_ahli, alamat, tarikh_lahir, status_perkahwinan, koordinat_rumah) VALUES (?, ?, ?, ?, ?)");
        $stmt_ahli->bind_param("issss", 
            $id_user, 
            $registration_data['alamat_penuh'], 
            $registration_data['tarikh_lahir'], 
            $registration_data['status_perkahwinan'], 
            $registration_data['koordinat']
        );
        
        if ($stmt_ahli->execute()) {
            // 3️⃣ Determine status based on payment method
            $receipt_path = NULL;
            
            if($payment_method == "QR DuitNow" || $payment_method == "Tunai") {
                $status_bayaran = "Pending";
                
                // Handle receipt upload for QR DuitNow
                if($payment_method == "QR DuitNow" && isset($_FILES['resit']) && $_FILES['resit']['error'] == 0) {
                    $upload_dir = 'uploads/resit/';
                    if (!file_exists($upload_dir)) {
                        mkdir($upload_dir, 0777, true);
                    }
                    
                    $file_extension = pathinfo($_FILES['resit']['name'], PATHINFO_EXTENSION);
                    $new_filename = 'resit_reg_' . $id_user . '_' . time() . '.' . $file_extension;
                    $upload_path = $upload_dir . $new_filename;
                    
                    if(move_uploaded_file($_FILES['resit']['tmp_name'], $upload_path)) {
                        $receipt_path = "'" . $conn->real_escape_string($upload_path) . "'";
                    }
                }
                
                $keterangan = "Yuran Pendaftaran - Kod: $payment_code - Menunggu Pengesahan";
            } else {
                $status_bayaran = "Dibayar";
                $keterangan = "Yuran Pendaftaran - Bayaran Berjaya";
            }
            
            $receipt_path_sql = $receipt_path ? $receipt_path : "NULL";
            
            // 4️⃣ Rekod pembayaran dalam table PEMBAYARAN
            $stmt_payment = $conn->prepare("INSERT INTO pembayaran (id_user, jumlah, tarikh_bayar, kaedah_bayaran, status_bayaran, keterangan, jenis_bayaran, bukti_bayaran) VALUES (?, ?, ?, ?, ?, ?, 'Yuran Pendaftaran', $receipt_path_sql)");
            $stmt_payment->bind_param("idssss", 
                $id_user, 
                $yuran_pendaftaran, 
                $tarikh_bayaran, 
                $payment_method, 
                $status_bayaran, 
                $keterangan
            );
            
            if ($stmt_payment->execute()) {
                if($payment_method == "QR DuitNow") {
                    $show_qr = true;
                    $success = "Sila upload resit pembayaran untuk pengesahan.";
                } elseif($payment_method == "Tunai") {
                    $show_barcode = true;
                    $success = "Kod bayaran telah dijana. Sila bayar di kaunter dalam 3 hari.";
                } else {
                    $payment_success = true;
                    $success = "Pembayaran berjaya! Akaun anda telah didaftarkan.";
                    
                    // Set session for login
                    $_SESSION['id'] = $id_user;
                    $_SESSION['nama'] = $registration_data['nama'];
                    $_SESSION['role'] = 'ahli';
                    $_SESSION['new_registration'] = true;
                    
                    // Clear pending registration
                    unset($_SESSION['pending_registration']);
                }
            } else {
                $error = "❌ Ralat semasa merekod pembayaran: " . $stmt_payment->error;
            }
            $stmt_payment->close();
        } else {
            $error = "❌ Ralat semasa memasukkan data ahli: " . $stmt_ahli->error;
        }
        $stmt_ahli->close();
    } else {
        $error = "❌ Ralat semasa pendaftaran pengguna: " . $stmt_user->error;
    }
    $stmt_user->close();
}

// ============================================
// HANDLE RECEIPT UPLOAD (POST REGISTRATION)
// ============================================
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_upload'])) {
    $payment_code_upload = $_POST['payment_code_upload'];
    
    if(isset($_FILES['resit']) && $_FILES['resit']['error'] == 0) {
        $upload_dir = 'uploads/resit/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_extension = pathinfo($_FILES['resit']['name'], PATHINFO_EXTENSION);
        $new_filename = 'resit_upload_' . time() . '.' . $file_extension;
        $upload_path = $upload_dir . $new_filename;
        
        if(move_uploaded_file($_FILES['resit']['tmp_name'], $upload_path)) {
            // Update pembayaran table with receipt
            $update_receipt = $conn->prepare("UPDATE pembayaran SET bukti_bayaran = ? WHERE keterangan LIKE ?");
            $keterangan_search = "%Kod: $payment_code_upload%";
            $update_receipt->bind_param("ss", $upload_path, $keterangan_search);
            
            if($update_receipt->execute()) {
                $success = "✅ Resit berjaya dihantar untuk pengesahan!";
                header("Location: payment.php?upload_success=1");
                exit;
            } else {
                $error = "❌ Gagal menyimpan resit. Sila cuba lagi.";
            }
            $update_receipt->close();
        } else {
            $error = "❌ Gagal memuat naik fail resit.";
        }
    } else {
        $error = "❌ Sila pilih fail resit.";
    }
}

// Check for upload success
if(isset($_GET['upload_success']) && $_GET['upload_success'] == 1) {
    $success = "✅ Resit berjaya dihantar! Admin akan sahkan dalam 1-2 hari bekerja.";
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pembayaran Yuran Pendaftaran - e-Khairat</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
<style>
:root {
    --primary: #2c5f2d;
    --secondary: #97be5a;
    --gold: #d4af37;
    --blue: #1e3a5f;
    --success: #10b981;
    --danger: #ef4444;
    --warning: #f59e0b;
}

body {
    font-family: 'Poppins', sans-serif;
    margin: 0; padding: 0;
    display: flex; justify-content: center; align-items: center;
    min-height: 100vh;
    background-image: url('assets/images/corak.png'); 
    background-size: cover;
    background-repeat: no-repeat;
    background-position: center;
    position: relative;
    color: #2d3748;
}

body::before {
    content: '';
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(255, 255, 255, 0.96);
    z-index: 0;
}

.container { 
    max-width: 900px; 
    width: 95%; 
    margin: 20px auto; 
    z-index: 1; 
    position: relative; 
}

.logo { 
    text-align: center; 
    margin-bottom: 15px; 
}

.logo img { 
    width: 90px; 
    height: 90px; 
    border-radius: 50%; 
    border: 3px solid var(--gold);
    box-shadow: 0 4px 16px rgba(212, 175, 55, 0.4);
}

.card { 
    background: rgba(255, 255, 255, 0.98);
    backdrop-filter: blur(10px);
    border-radius: 24px; 
    padding: 40px; 
    border: 1px solid rgba(226, 232, 240, 0.8);
    box-shadow: 0 8px 32px rgba(0,0,0,0.12);
}

h2 { 
    color: var(--primary); 
    margin-bottom: 10px; 
    text-align: center; 
    font-size: 2rem; 
    font-weight: 700;
}

.subtitle { 
    text-align: center; 
    color: #718096;
    font-size: 1rem; 
    margin-bottom: 30px;
    font-weight: 500;
}

.alert {
    padding: 20px 24px;
    border-radius: 16px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 15px;
    animation: slideIn 0.5s ease-out;
}

@keyframes slideIn {
    from { opacity: 0; transform: translateY(-20px); }
    to { opacity: 1; transform: translateY(0); }
}

.alert-success {
    background: rgba(16, 185, 129, 0.15);
    border: 2px solid rgba(16, 185, 129, 0.3);
    color: #10b981;
}

.alert-error {
    background: rgba(239, 68, 68, 0.15);
    border: 2px solid rgba(239, 68, 68, 0.3);
    color: #ef4444;
}

.alert i {
    font-size: 1.5rem;
}

.info-box {
    background: linear-gradient(135deg, rgba(232, 245, 233, 0.95) 0%, rgba(241, 248, 233, 0.95) 100%);
    border-left: 4px solid var(--secondary);
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 30px;
}

.info-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 1px solid rgba(151, 190, 90, 0.2);
}

.info-row:last-child {
    margin-bottom: 0;
    padding-bottom: 0;
    border-bottom: none;
}

.info-label {
    font-weight: 600;
    color: #718096;
}

.info-value {
    font-weight: 700;
    color: var(--primary);
}

.amount-box {
    background: linear-gradient(135deg, var(--gold) 0%, #f4d03f 100%);
    border-radius: 16px;
    padding: 30px;
    text-align: center;
    margin-bottom: 35px;
    box-shadow: 0 6px 24px rgba(212, 175, 55, 0.3);
}

.amount-label {
    font-size: 1.1rem;
    color: #1a1a1a;
    margin-bottom: 10px;
    font-weight: 600;
}

.amount-value {
    font-size: 3.5rem;
    font-weight: 800;
    color: #1a1a1a;
}

.payment-methods {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
    gap: 15px;
    margin-top: 20px;
}

.payment-method {
    position: relative;
}

.payment-method input[type="radio"] {
    position: absolute;
    opacity: 0;
}

.method-label {
    display: flex;
    flex-direction: column;
    align-items: center;
    padding: 25px 15px;
    border: 2px solid #e2e8f0;
    border-radius: 16px;
    cursor: pointer;
    transition: all 0.3s;
    background: white;
    text-align: center;
}

.method-label:hover {
    border-color: var(--primary);
    transform: translateY(-3px);
    box-shadow: 0 6px 20px rgba(44,95,45,0.2);
}

.payment-method input[type="radio"]:checked + .method-label {
    border-color: var(--primary);
    background: linear-gradient(135deg, rgba(44,95,45,0.1) 0%, rgba(44,95,45,0.05) 100%);
    box-shadow: 0 6px 20px rgba(44,95,45,0.25);
}

.method-icon {
    font-size: 3rem;
    color: var(--primary);
    margin-bottom: 15px;
}

.payment-method input[type="radio"]:checked + .method-label .method-icon {
    color: var(--gold);
}

.method-name {
    font-weight: 700;
    color: #2d3748;
    font-size: 1.1rem;
    margin-bottom: 8px;
}

.method-desc {
    color: #718096;
    font-size: 0.9rem;
    line-height: 1.6;
}

.btn-submit-payment {
    position: relative;
    width: 100%;
    padding: 0;
    background: linear-gradient(135deg, #2c5f2d 0%, #1e5631 50%, #2c5f2d 100%);
    background-size: 200% 100%;
    color: white;
    border: none;
    border-radius: 20px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    margin-top: 30px;
    box-shadow: 
        0 10px 30px rgba(44, 95, 45, 0.4),
        0 0 0 0 rgba(212, 175, 55, 0.5);
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    min-height: 80px;
}

.btn-submit-payment:hover {
    background-position: 100% 0;
    transform: translateY(-4px) scale(1.02);
    box-shadow: 
        0 15px 40px rgba(44, 95, 45, 0.5),
        0 0 30px rgba(212, 175, 55, 0.4);
}

.btn-payment-icon {
    width: 80px;
    height: 80px;
    background: rgba(212, 175, 55, 0.2);
    border-right: 2px solid rgba(212, 175, 55, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.btn-payment-icon i {
    font-size: 2.5rem;
    color: var(--gold);
}

.btn-payment-content {
    flex: 1;
    text-align: left;
    padding: 0 20px;
}

.btn-payment-label {
    font-size: 1rem;
    font-weight: 600;
    color: rgba(255,255,255,0.9);
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 5px;
}

.btn-payment-amount {
    font-size: 2rem;
    font-weight: 900;
    color: var(--gold);
    text-shadow: 0 2px 4px rgba(0,0,0,0.3);
}

.btn-payment-arrow {
    width: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.btn-payment-arrow i {
    font-size: 2rem;
    color: white;
}

/* Success Modal */
.success-modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.9);
    backdrop-filter: blur(10px);
    z-index: 5000;
    align-items: center;
    justify-content: center;
}

.success-modal.show {
    display: flex;
}

.success-content {
    background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%);
    padding: 50px;
    border-radius: 30px;
    max-width: 600px;
    width: 90%;
    text-align: center;
    box-shadow: 0 25px 80px rgba(0,0,0,0.4);
    border: 3px solid var(--success);
}

.success-icon {
    width: 120px;
    height: 120px;
    background: var(--success);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 30px;
}

.success-icon i {
    font-size: 4rem;
    color: white;
}

.success-content h2 {
    font-size: 2.5rem;
    color: var(--success);
    margin-bottom: 20px;
}

.success-content p {
    font-size: 1.2rem;
    color: #2d3748;
    margin-bottom: 30px;
    line-height: 1.8;
}

.success-amount {
    font-size: 3rem;
    font-weight: 900;
    color: var(--gold);
    margin: 30px 0;
}

.btn-close-modal {
    padding: 16px 40px;
    background: var(--primary);
    color: white;
    border: none;
    border-radius: 12px;
    font-size: 1.1rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s;
    margin-top: 20px;
}

.btn-close-modal:hover {
    background: var(--blue);
    transform: translateY(-2px);
}

/* QR & Barcode Modals */
.qr-modal, .barcode-modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0, 0, 0, 0.95);
    backdrop-filter: blur(10px);
    z-index: 5000;
    align-items: center;
    justify-content: center;
    padding: 20px;
    overflow-y: auto;
}

.qr-modal.show, .barcode-modal.show {
    display: flex;
}

.qr-content, .barcode-content {
    background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%);
    border-radius: 24px;
    max-width: 1200px;
    width: 95%;
    max-height: 90vh;
    box-shadow: 0 25px 80px rgba(0,0,0,0.4);
    border: 3px solid var(--warning);
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

.qr-modal-header {
    padding: 25px 40px;
    background: linear-gradient(135deg, var(--primary), var(--blue));
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-shrink: 0;
    border-bottom: 3px solid var(--gold);
}

.qr-modal-header h2 {
    margin: 0;
    color: white;
    font-size: 1.8rem;
    font-weight: 800;
}

.qr-modal-close {
    background: rgba(255,255,255,0.2);
    border: 2px solid white;
    color: white;
    width: 50px;
    height: 50px;
    border-radius: 50%;
    cursor: pointer;
    font-size: 1.5rem;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    justify-content: center;
}

.qr-modal-close:hover {
    background: var(--danger);
    transform: rotate(90deg) scale(1.1);
}

.qr-modal-body {
    display: grid;
    grid-template-columns: 400px 1fr;
    gap: 30px;
    padding: 40px;
    overflow-y: auto;
    flex: 1;
}

.qr-left-section {
    display: flex;
    flex-direction: column;
    gap: 20px;
}

.qr-image-container {
    background: white;
    padding: 25px;
    border-radius: 20px;
    border: 4px solid var(--primary);
    box-shadow: 0 8px 24px rgba(44,95,45,0.2);
}

.qr-image-container img {
    width: 100%;
    height: auto;
    display: block;
    border-radius: 12px;
}

.payment-code-display {
    background: linear-gradient(135deg, var(--gold), #f4d03f);
    padding: 20px;
    border-radius: 16px;
    text-align: center;
    font-size: 1.3rem;
    font-weight: 900;
    color: #1a1a1a;
    font-family: 'Courier New', monospace;
    letter-spacing: 2px;
}

.qr-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

.btn-action {
    padding: 14px 20px;
    background: linear-gradient(135deg, var(--primary), var(--blue));
    color: white;
    border: none;
    border-radius: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.btn-action:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(44,95,45,0.3);
}

.qr-right-section {
    display: flex;
    flex-direction: column;
    gap: 25px;
    overflow-y: auto;
}

.qr-steps-section {
    background: linear-gradient(135deg, rgba(44,95,45,0.05), rgba(44,95,45,0.02));
    padding: 25px;
    border-radius: 16px;
    border-left: 4px solid var(--gold);
}

.qr-steps-section h3 {
    color: var(--primary);
    margin-bottom: 20px;
    font-size: 1.3rem;
    font-weight: 700;
}

.steps-container {
    display: grid;
    gap: 12px;
}

.step {
    display: flex;
    align-items: flex-start;
    gap: 15px;
    padding: 15px;
    background: white;
    border-radius: 12px;
    border-left: 4px solid var(--gold);
}

.step-number {
    width: 40px;
    height: 40px;
    background: var(--gold);
    color: #1a1a1a;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 900;
    font-size: 1.3rem;
    flex-shrink: 0;
}

.step-content strong {
    color: var(--primary);
    display: block;
    margin-bottom: 5px;
}

.upload-section {
    background: linear-gradient(135deg, rgba(16,185,129,0.08), rgba(16,185,129,0.03));
    padding: 25px;
    border-radius: 16px;
    border: 3px dashed var(--success);
}

.upload-section h4 {
    color: var(--primary);
    margin-bottom: 15px;
    font-size: 1.2rem;
    font-weight: 700;
}

.file-upload-wrapper {
    position: relative;
    padding: 30px 20px;
    border: 3px dashed #cbd5e0;
    border-radius: 16px;
    text-align: center;
    cursor: pointer;
    transition: all 0.3s;
    background: white;
}

.file-upload-wrapper:hover {
    border-color: var(--success);
    transform: translateY(-2px);
}

.upload-placeholder i {
    font-size: 3rem;
    color: var(--success);
    margin-bottom: 12px;
    display: block;
}

.file-preview {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 20px;
    background: rgba(16,185,129,0.1);
    border-radius: 12px;
    gap: 15px;
}

.btn-submit-receipt {
    padding: 16px;
    background: linear-gradient(135deg, var(--success), #059669);
    color: white;
    border: none;
    border-radius: 12px;
    font-weight: 700;
    cursor: pointer;
    width: 100%;
    margin-top: 15px;
}

.btn-submit-receipt:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(16,185,129,0.4);
}

.btn-submit-receipt:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

/* ===================================== */
/* TRANSACTION HISTORY SECTION */
/* ===================================== */
.transaction-history-section {
    margin-top: 50px;
    background: rgba(255,255,255,0.98);
    padding: 40px;
    border-radius: 24px;
    box-shadow: 0 8px 32px rgba(0,0,0,0.12);
    border: 1px solid #e2e8f0;
}

.section-title {
    font-size: 1.8rem;
    font-weight: 700;
    color: var(--primary);
    margin-bottom: 30px;
    padding-bottom: 15px;
    border-bottom: 3px solid var(--gold);
    display: inline-block;
}

.transaction-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0 12px;
    margin-top: 30px;
}

.transaction-table thead th {
    background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
    color: white;
    padding: 20px 18px;
    font-weight: 700;
    text-align: center;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.transaction-table thead th:first-child {
    border-radius: 12px 0 0 12px;
}

.transaction-table thead th:last-child {
    border-radius: 0 12px 12px 0;
}

.transaction-table tbody tr {
    background: white;
    transition: all 0.3s;
    box-shadow: 0 2px 8px rgba(0,0,0,0.08);
}

.transaction-table tbody tr:hover {
    transform: translateY(-3px);
    box-shadow: 0 8px 24px rgba(44,95,45,0.25);
}

.transaction-table tbody td {
    padding: 22px 18px;
    border-top: 1px solid #e2e8f0;
    border-bottom: 1px solid #e2e8f0;
    text-align: center;
}

.transaction-table tbody td:first-child {
    border-left: 1px solid #e2e8f0;
    border-radius: 12px 0 0 12px;
    font-weight: 700;
    color: var(--primary);
}

.transaction-table tbody td:last-child {
    border-right: 1px solid #e2e8f0;
    border-radius: 0 12px 12px 0;
}

.status-badge {
    padding: 8px 16px;
    border-radius: 20px;
    font-weight: 700;
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 0.9rem;
    text-transform: uppercase;
}

.status-dibayar {
    background: rgba(16,185,129,0.15);
    color: var(--success);
    border: 2px solid var(--success);
}

.status-pending {
    background: rgba(245,158,11,0.15);
    color: var(--warning);
    border: 2px solid var(--warning);
}

.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #718096;
}

.empty-state i {
    font-size: 4rem;
    opacity: 0.3;
    margin-bottom: 20px;
}

@media (max-width: 1024px) {
    .qr-modal-body {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 768px) {
    .card {
        padding: 25px;
    }
    
    h2 {
        font-size: 1.6rem;
    }
    
    .amount-value {
        font-size: 2.5rem;
    }
    
    .payment-methods {
        grid-template-columns: repeat(2, 1fr);
    }
    
    .btn-submit-payment {
        min-height: 70px;
    }
}
</style>
</head>
<body>

<div class="container">
<div class="logo"><img src="assets/images/logo masjid.png" alt="Logo Masjid"></div>
<div class="card">
<h2>💳 Pembayaran Yuran Pendaftaran</h2>
<p class="subtitle">Sila lengkapkan pembayaran untuk menyempurnakan pendaftaran anda</p>

<?php if($success): ?>
<div class="alert alert-success">
    <i class="fas fa-check-circle"></i>
    <span><?= $success ?></span>
</div>
<?php endif; ?>

<?php if($error): ?>
<div class="alert alert-error">
    <i class="fas fa-exclamation-circle"></i>
    <span><?= $error ?></span>
</div>
<?php endif; ?>

<div class="info-box">
    <div class="info-row">
        <span class="info-label"><i class="fas fa-user"></i> Nama:</span>
        <span class="info-value"><?= htmlspecialchars($registration_data['nama']); ?></span>
    </div>
    <div class="info-row">
        <span class="info-label"><i class="fas fa-id-card"></i> No. K/P:</span>
        <span class="info-value"><?= htmlspecialchars($registration_data['ic']); ?></span>
    </div>
    <div class="info-row">
        <span class="info-label"><i class="fas fa-home"></i> Alamat:</span>
        <span class="info-value"><?= htmlspecialchars($registration_data['no_rumah']); ?></span>
    </div>
</div>

<div class="amount-box">
    <div class="amount-label">💰 Yuran Pendaftaran Ahli</div>
    <div class="amount-value">RM <?= number_format($yuran_pendaftaran, 2); ?></div>
</div>

<form method="POST" action="" enctype="multipart/form-data" id="paymentForm">
<input type="hidden" name="confirm_payment" value="1">

<h3 style="color: var(--primary); margin: 40px 0 20px; font-size: 1.3rem;">
    <i class="fas fa-wallet"></i> Pilih Kaedah Bayaran
</h3>

<div class="payment-methods">
    <div class="payment-method">
        <input type="radio" name="payment_method" value="Online Banking" id="online" required>
        <label for="online" class="method-label">
            <div class="method-icon"><i class="fas fa-university"></i></div>
            <div class="method-name">Online Banking</div>
            <div class="method-desc">Bayaran segera</div>
        </label>
    </div>
    
    <div class="payment-method">
        <input type="radio" name="payment_method" value="QR DuitNow" id="qr" required>
        <label for="qr" class="method-label">
            <div class="method-icon"><i class="fas fa-qrcode"></i></div>
            <div class="method-name">QR DuitNow</div>
            <div class="method-desc">Scan & Upload</div>
        </label>
    </div>
    
    <div class="payment-method">
        <input type="radio" name="payment_method" value="E-Wallet" id="ewallet" required>
        <label for="ewallet" class="method-label">
            <div class="method-icon"><i class="fas fa-mobile-alt"></i></div>
            <div class="method-name">E-Wallet</div>
            <div class="method-desc">TnG, Boost, dll</div>
        </label>
    </div>
    
    <div class="payment-method">
        <input type="radio" name="payment_method" value="Tunai" id="cash" required>
        <label for="cash" class="method-label">
            <div class="method-icon"><i class="fas fa-money-bill-wave"></i></div>
            <div class="method-name">Tunai</div>
            <div class="method-desc">Bayar di kaunter</div>
        </label>
    </div>
</div>

<button type="submit" class="btn-submit-payment">
    <div class="btn-payment-icon">
        <i class="fas fa-money-check-alt"></i>
    </div>
    <div class="btn-payment-content">
        <div class="btn-payment-label">Bayar Yuran Keahlian</div>
        <div class="btn-payment-amount">RM20.00</div>
    </div>
    <div class="btn-payment-arrow">
        <i class="fas fa-arrow-right"></i>
    </div>
</button>
</form>

<div style="text-align: center; margin-top: 25px;">
    <a href="register.php" style="color: var(--primary); text-decoration: none; font-weight: 600;">
        <i class="fas fa-arrow-left"></i> Kembali ke Pendaftaran
    </a>
</div>

</div>

<!-- ===================================== -->
<!-- TRANSACTION HISTORY SECTION -->
<!-- ===================================== -->
<?php if(!empty($payment_history)): ?>
<div class="transaction-history-section">
    <h2 class="section-title"><i class="fas fa-history"></i> Sejarah Transaksi</h2>
    
    <table class="transaction-table">
        <thead>
            <tr>
                <th><i class="fas fa-hashtag"></i> BIL</th>
                <th><i class="fas fa-calendar-alt"></i> TARIKH & MASA</th>
                <th><i class="fas fa-file-invoice"></i> JENIS</th>
                <th><i class="fas fa-credit-card"></i> KAEDAH</th>
                <th><i class="fas fa-money-bill-wave"></i> JUMLAH</th>
                <th><i class="fas fa-info-circle"></i> STATUS</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $bil = 1;
            foreach($payment_history as $payment): 
                // CHANGE STATUS DISPLAY
                if($payment['status'] == 'Dibayar' || $payment['status'] == 'berjaya') {
                    $status_text = 'Berjaya';
                    $status_class = 'status-dibayar';
                    $status_icon = 'check-circle';
                } else {
                    // CHANGE "Pending" to "Sedang Diproses"
                    $status_text = 'Sedang Diproses';
                    $status_class = 'status-pending';
                    $status_icon = 'clock';
                }
            ?>
            <tr>
                <td>
                    <div style="width: 40px; height: 40px; background: linear-gradient(135deg, var(--gold), #f4d03f); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 900; color: #1a1a1a; margin: 0 auto;">
                        <?= $bil++ ?>
                    </div>
                </td>
                <td>
                    <div style="font-weight: 700; color: #2d3748; margin-bottom: 5px;">
                        <?= date('d/m/Y', strtotime($payment['tarikh'])) ?>
                    </div>
                    <small style="color: #718096;">
                        <i class="fas fa-clock"></i> <?= date('h:i A', strtotime($payment['tarikh'])) ?>
                    </small>
                </td>
                <td style="font-weight: 700; color: var(--primary);">
                    <?= htmlspecialchars($payment['jenis']) ?>
                </td>
                <td>
                    <span style="padding: 6px 12px; background: rgba(44,95,45,0.1); border-radius: 15px; font-size: 0.85rem; font-weight: 600; color: var(--primary);">
                        <?= htmlspecialchars($payment['kaedah_bayaran']) ?>
                    </span>
                </td>
                <td>
                    <div style="font-size: 1.3rem; font-weight: 900; color: var(--gold);">
                        RM<?= number_format($payment['jumlah'], 2) ?>
                    </div>
                </td>
                <td>
                    <span class="status-badge <?= $status_class ?>">
                        <i class="fas fa-<?= $status_icon ?>"></i>
                        <?= $status_text ?>
                    </span>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

</div>

<!-- Success Modal -->
<div class="success-modal <?= $payment_success ? 'show' : '' ?>" id="successModal">
    <div class="success-content">
        <div class="success-icon">
            <i class="fas fa-check"></i>
        </div>
        <h2>Bayaran Berjaya!</h2>
        <p>Alhamdulillah! Pendaftaran anda telah lengkap.</p>
        <div class="success-amount">RM20.00</div>
        <p style="color: #718096;">Anda kini boleh menggunakan sistem e-Khairat.</p>
        <button class="btn-close-modal" onclick="window.location.href='dashboardahli.php'">
            <i class="fas fa-home"></i> Pergi ke Dashboard
        </button>
    </div>
</div>

<!-- QR Modal -->
<div class="qr-modal <?= $show_qr ? 'show' : '' ?>" id="qrModal">
    <div class="qr-content">
        <div class="qr-modal-header">
            <h2><i class="fas fa-qrcode"></i> Bayaran QR DuitNow</h2>
            <button class="qr-modal-close" onclick="closeQRModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div class="qr-modal-body">
            <div class="qr-left-section">
                <div class="qr-image-container">
                    <img src="assets/images/qr.png" alt="QR DuitNow" id="qrImage">
                </div>
                
                <div class="payment-code-display">
                    <i class="fas fa-hashtag"></i> <?= $payment_code ?>
                </div>
                
                <div class="qr-actions">
                    <button type="button" class="btn-action" onclick="downloadQRImage()">
                        <i class="fas fa-download"></i> Muat Turun
                    </button>
                    <button type="button" class="btn-action" onclick="copyPaymentCode()">
                        <i class="fas fa-copy"></i> Salin Kod
                    </button>
                </div>
            </div>
            
            <div class="qr-right-section">
                <div class="qr-steps-section">
                    <h3><i class="fas fa-list-ol"></i> Langkah Pembayaran</h3>
                    <div class="steps-container">
                        <div class="step">
                            <div class="step-number">1</div>
                            <div class="step-content">
                                <strong>Scan QR Code</strong>
                                Gunakan aplikasi banking untuk scan kod QR
                            </div>
                        </div>
                        <div class="step">
                            <div class="step-number">2</div>
                            <div class="step-content">
                                <strong>Bayar RM20.00</strong>
                                Pastikan jumlah tepat
                            </div>
                        </div>
                        <div class="step">
                            <div class="step-number">3</div>
                            <div class="step-content">
                                <strong>Upload Resit</strong>
                                Muat naik screenshot resit di bawah
                            </div>
                        </div>
                        <div class="step">
                            <div class="step-number">4</div>
                            <div class="step-content">
                                <strong>Tunggu Pengesahan</strong>
                                Admin akan sahkan dalam 1-2 hari bekerja
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="upload-section">
                    <h4><i class="fas fa-upload"></i> Upload Resit Bayaran</h4>
                    <form method="POST" action="" enctype="multipart/form-data" id="uploadForm">
                        <input type="hidden" name="payment_code_upload" value="<?= $payment_code ?>">
                        <input type="hidden" name="submit_upload" value="1">
                        
                        <div class="file-upload-wrapper" onclick="document.getElementById('resitFile').click()">
                            <input type="file" name="resit" id="resitFile" accept="image/*,.pdf" 
                                   onchange="handleFileSelect(event)" style="display: none;">
                            
                            <div class="upload-placeholder" id="uploadPlaceholder">
                                <i class="fas fa-cloud-upload-alt"></i>
                                <div>Klik untuk upload resit</div>
                                <small>JPG, PNG atau PDF (Max 5MB)</small>
                            </div>
                            
                            <div class="file-preview" id="filePreview" style="display: none;">
                                <i class="fas fa-file-invoice"></i>
                                <div>
                                    <span id="fileName"></span>
                                    <small id="fileSize"></small>
                                </div>
                                <button type="button" onclick="removeFile(event)" style="background: var(--danger); color: white; border: none; border-radius: 50%; width: 40px; height: 40px; cursor: pointer;">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        
                        <button type="submit" class="btn-submit-receipt" id="submitReceiptBtn" disabled>
                            <i class="fas fa-check"></i> Hantar Resit
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Barcode Modal -->
<div class="barcode-modal <?= $show_barcode ? 'show' : '' ?>" id="barcodeModal">
    <div class="barcode-content">
        <div class="qr-modal-header">
            <h2><i class="fas fa-barcode"></i> Bayaran Tunai</h2>
            <button class="qr-modal-close" onclick="closeBarcodeModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div style="padding: 40px; text-align: center;">
            <div class="payment-code-display" style="margin: 20px 0;">
                <i class="fas fa-hashtag"></i> <?= $payment_code ?>
            </div>
            
            <div style="background: white; padding: 30px; border-radius: 16px; margin: 30px 0; border: 3px solid var(--blue);">
                <svg id="barcode"></svg>
            </div>
            
            <div style="background: rgba(245,158,11,0.1); padding: 25px; border-radius: 16px; border-left: 4px solid var(--warning); text-align: left;">
                <h4 style="color: var(--warning); margin-bottom: 15px;">
                    <i class="fas fa-info-circle"></i> Maklumat Penting
                </h4>
                <p style="margin-bottom: 10px;">
                    <i class="fas fa-clock"></i> Bayar dalam masa 3 hari
                </p>
                <p style="margin-bottom: 10px;">
                    <i class="fas fa-map-marker-alt"></i> Pejabat Khairat Masjid Shuhada
                </p>
                <p>
                    <i class="fas fa-barcode"></i> Tunjukkan kod ini kepada kakitangan
                </p>
            </div>
            
            <button class="btn-close-modal" onclick="closeBarcodeModal()">
                <i class="fas fa-check-circle"></i> Tutup
            </button>
        </div>
    </div>
</div>

<script>
// File Upload Handler
function handleFileSelect(event) {
    const file = event.target.files[0];
    if(!file) return;
    
    if(file.size > 5 * 1024 * 1024) {
        alert('❌ Saiz fail terlalu besar! Maksimum: 5MB');
        event.target.value = '';
        return;
    }
    
    const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
    if(!allowedTypes.includes(file.type)) {
        alert('❌ Format fail tidak sah! Hanya JPG, PNG atau PDF dibenarkan.');
        event.target.value = '';
        return;
    }
    
    document.getElementById('uploadPlaceholder').style.display = 'none';
    document.getElementById('filePreview').style.display = 'flex';
    document.getElementById('fileName').textContent = file.name;
    document.getElementById('fileSize').textContent = (file.size / 1024).toFixed(2) + ' KB';
    document.getElementById('submitReceiptBtn').disabled = false;
}

function removeFile(event) {
    event.preventDefault();
    event.stopPropagation();
    document.getElementById('resitFile').value = '';
    document.getElementById('uploadPlaceholder').style.display = 'block';
    document.getElementById('filePreview').style.display = 'none';
    document.getElementById('submitReceiptBtn').disabled = true;
}

function closeQRModal() {
    if(confirm('⚠️ Adakah anda pasti?\n\nJika anda belum upload resit, pembayaran tidak akan disahkan.')) {
        window.location.href = 'payment.php';
    }
}

function closeBarcodeModal() {
    if(confirm('✅ Tutup dan kembali?')) {
        window.location.href = 'payment.php';
    }
}

function downloadQRImage() {
    const qrImage = document.getElementById('qrImage');
    if(!qrImage) {
        alert('❌ Kod QR tidak dijumpai!');
        return;
    }
    
    const link = document.createElement('a');
    link.href = qrImage.src;
    link.download = 'QR-Bayaran-<?= $payment_code ?>.png';
    link.click();
    
    alert('✅ Kod QR berjaya dimuat turun!');
}

function copyPaymentCode() {
    const code = '<?= $payment_code ?>';
    
    if(navigator.clipboard) {
        navigator.clipboard.writeText(code).then(() => {
            alert('✅ Kod bayaran berjaya disalin!\n\n' + code);
        });
    } else {
        const textarea = document.createElement('textarea');
        textarea.value = code;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        alert('✅ Kod bayaran berjaya disalin!\n\n' + code);
    }
}

// Generate Barcode
<?php if($show_barcode): ?>
document.addEventListener('DOMContentLoaded', function() {
    JsBarcode('#barcode', '<?= $payment_code ?>', {
        format: 'CODE128',
        width: 2,
        height: 80,
        displayValue: true,
        fontSize: 16,
        textMargin: 5
    });
});
<?php endif; ?>

console.log('✅ Payment Page Ready');
</script>

</body>
</html>