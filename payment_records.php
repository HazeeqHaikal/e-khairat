<?php
session_start();

// ============================================
// CRITICAL FIX: Save payment to DATABASE first
// ============================================

// Redirect jika tiada data resit
if (!isset($_SESSION['payment_records'])) {
    header("Location: login.php");
    exit;
}

$receipt = $_SESSION['payment_records'];

// ============================================
// SAVE PAYMENT TO DATABASE (IF NOT ALREADY SAVED)
// ============================================
require_once __DIR__ . '/config.php';
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$id_ahli = $receipt['id_ahli'];
$transaction_id = $receipt['transaction_id'];

// Check if payment already recorded
$check_existing = $conn->query("SELECT id_pembayaran FROM pembayaran WHERE id_user='$id_ahli' AND keterangan LIKE '%$transaction_id%'");

if($check_existing && $check_existing->num_rows == 0) {
    // Payment NOT yet in database - SAVE IT NOW
    $jumlah = $receipt['amount'];
    $tarikh_bayar = $receipt['payment_date'];
    $kaedah_bayaran = $receipt['payment_method'];
    $status_bayaran = "Dibayar"; // Registration payment is always successful
    $keterangan = "Yuran Pendaftaran - ID: " . $transaction_id . " - Bayaran Berjaya";
    $jenis_bayaran = "Yuran Pendaftaran";
    
    $stmt = $conn->prepare("INSERT INTO pembayaran (id_user, jumlah, tarikh_bayar, kaedah_bayaran, status_bayaran, keterangan, jenis_bayaran) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("idsssss", $id_ahli, $jumlah, $tarikh_bayar, $kaedah_bayaran, $status_bayaran, $keterangan, $jenis_bayaran);
    $stmt->execute();
    $stmt->close();
}

// ============================================
// ALSO INSERT INTO BAYARAN TABLE (Monthly payment table)
// ============================================
// Check if registration payment already in bayaran table
$check_bayaran = $conn->query("SELECT id_bayaran FROM bayaran WHERE id_ahli='$id_ahli' AND payment_code='$transaction_id'");

if($check_bayaran && $check_bayaran->num_rows == 0) {
    // Insert as a special entry so it appears in dashboardahli.php
    $bulan_dipilih = "Yuran Keahlian";
    $bulan = 0; // 0 indicates registration payment
    $tahun = date('Y');
    $jumlah = $receipt['amount'];
    $status = "berjaya";
    $kaedah_bayaran = $receipt['payment_method'];
    $payment_code = $transaction_id;
    $tarikh_bayaran = $receipt['payment_date'];
    
    $stmt2 = $conn->prepare("INSERT INTO bayaran (id_ahli, bulan, bulan_dipilih, tahun, jumlah, status, kaedah_bayaran, payment_code, tarikh_bayaran) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt2->bind_param("iisidssss", $id_ahli, $bulan, $bulan_dipilih, $tahun, $jumlah, $status, $kaedah_bayaran, $payment_code, $tarikh_bayaran);
    $stmt2->execute();
    $stmt2->close();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="ms">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Resit Pembayaran - e-Khairat FELDA Bersia</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
<style>
:root {
    --primary: #2c5f2d;
    --secondary: #97be5a;
    --gold: #d4af37;
    --blue: #1e3a5f;
    --success: #10b981;
}

body {
    font-family: 'Poppins', sans-serif;
    margin: 0; padding: 0;
    display: flex; 
    justify-content: center; 
    align-items: center;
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
    max-width: 700px; 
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

.success-icon {
    text-align: center;
    margin-bottom: 25px;
    animation: checkmark 0.6s ease-in-out;
}

@keyframes checkmark {
    0% { transform: scale(0); opacity: 0; }
    50% { transform: scale(1.2); }
    100% { transform: scale(1); opacity: 1; }
}

.success-icon i {
    font-size: 5rem;
    color: var(--success);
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
    color: var(--success);
    font-size: 1.1rem; 
    margin-bottom: 35px;
    font-weight: 700;
}

.receipt-box {
    background: linear-gradient(135deg, rgba(248, 249, 250, 0.95) 0%, rgba(255, 255, 255, 0.95) 100%);
    border-radius: 16px;
    padding: 30px;
    margin-bottom: 30px;
    border: 2px dashed rgba(44, 95, 45, 0.3);
}

.receipt-header {
    text-align: center;
    margin-bottom: 25px;
    padding-bottom: 20px;
    border-bottom: 2px solid rgba(212, 175, 55, 0.3);
}

.receipt-title {
    font-size: 1.5rem;
    font-weight: 700;
    color: var(--primary);
    margin-bottom: 8px;
}

.receipt-subtitle {
    font-size: 0.9rem;
    color: #718096;
    font-weight: 500;
}

.receipt-row {
    display: flex;
    justify-content: space-between;
    margin-bottom: 18px;
    padding: 12px 0;
    align-items: center;
}

.receipt-label {
    font-weight: 600;
    color: #718096;
    display: flex;
    align-items: center;
    gap: 8px;
}

.receipt-value {
    font-weight: 700;
    color: var(--primary);
    text-align: right;
}

.receipt-total {
    background: linear-gradient(135deg, var(--gold) 0%, #f4d03f 100%);
    border-radius: 12px;
    padding: 20px;
    margin-top: 25px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 4px 16px rgba(212, 175, 55, 0.3);
}

.total-label {
    font-size: 1.3rem;
    font-weight: 700;
    color: #1a1a1a;
}

.total-value {
    font-size: 2rem;
    font-weight: 800;
    color: #1a1a1a;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    background-color: var(--success);
    color: white;
    padding: 8px 18px;
    border-radius: 20px;
    font-size: 0.9rem;
    font-weight: 700;
}

.btn-group {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
    margin-top: 30px;
}

.btn {
    padding: 16px 0;
    border: none;
    border-radius: 12px;
    cursor: pointer;
    text-transform: uppercase;
    font-size: 1rem;
    font-weight: 700;
    transition: all 0.3s;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
}

.btn-primary {
    background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
    color: white;
    box-shadow: 0 4px 16px rgba(44, 95, 45, 0.3);
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 24px rgba(44, 95, 45, 0.4);
}

.btn-secondary {
    background: white;
    color: var(--primary);
    border: 2px solid var(--primary);
}

.btn-secondary:hover {
    background: rgba(44, 95, 45, 0.05);
    transform: translateY(-2px);
}

.note-box {
    background: linear-gradient(135deg, rgba(232, 245, 233, 0.95) 0%, rgba(241, 248, 233, 0.95) 100%);
    border-left: 4px solid var(--secondary);
    padding: 20px;
    border-radius: 12px;
    margin-top: 25px;
}

.note-box strong {
    color: var(--primary);
    display: block;
    margin-bottom: 12px;
    font-size: 1.05rem;
}

.note-box ul {
    list-style: none;
    padding: 0;
    margin: 0;
}

.note-box li {
    color: #718096;
    font-size: 0.95rem;
    margin: 8px 0;
    padding-left: 25px;
    position: relative;
    line-height: 1.6;
}

.note-box li::before {
    content: '✓';
    position: absolute;
    left: 0;
    color: var(--success);
    font-weight: 700;
    font-size: 1.1rem;
}

@media print {
    body::before { display: none; }
    body { background: white; }
    .card { box-shadow: none; border: 2px solid #000; }
    .btn-group { display: none; }
    .note-box { border-color: #000; color: #000; }
}

@media (max-width: 768px) {
    .card {
        padding: 25px;
    }
    
    h2 {
        font-size: 1.6rem;
    }
    
    .success-icon i {
        font-size: 4rem;
    }
    
    .total-value {
        font-size: 1.6rem;
    }
    
    .btn-group {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
function printReceipt() {
    window.print();
}

function downloadPDF() {
    alert('Untuk muat turun PDF, sila gunakan Print dan pilih "Save as PDF" dalam pilihan pencetak.');
}
</script>
</head>
<body>

<div class="container">
<div class="logo"><img src="assets/images/logo masjid.png" alt="Logo Masjid"></div>
<div class="card">

<div class="success-icon">
    <i class="fas fa-check-circle"></i>
</div>

<h2>✅ Pembayaran Berjaya!</h2>
<p class="subtitle">Pendaftaran anda telah selesai dan diluluskan</p>

<div class="receipt-box">
    <div class="receipt-header">
        <div class="receipt-title">RESIT PEMBAYARAN RASMI</div>
        <div class="receipt-subtitle">e-Khairat FELDA Bersia, 33320</div>
    </div>
    
    <div class="receipt-row">
        <span class="receipt-label">
            <i class="fas fa-hashtag"></i> ID Transaksi
        </span>
        <span class="receipt-value"><?= htmlspecialchars($receipt['transaction_id']); ?></span>
    </div>
    
    <div class="receipt-row">
        <span class="receipt-label">
            <i class="fas fa-calendar-alt"></i> Tarikh & Masa
        </span>
        <span class="receipt-value"><?= date('d/m/Y, h:i A', strtotime($receipt['payment_date'])); ?></span>
    </div>
    
    <div class="receipt-row">
        <span class="receipt-label">
            <i class="fas fa-user-circle"></i> ID Ahli
        </span>
        <span class="receipt-value"><?= htmlspecialchars($receipt['id_ahli']); ?></span>
    </div>
    
    <div class="receipt-row">
        <span class="receipt-label">
            <i class="fas fa-user"></i> Nama
        </span>
        <span class="receipt-value"><?= htmlspecialchars($receipt['nama']); ?></span>
    </div>
    
    <div class="receipt-row">
        <span class="receipt-label">
            <i class="fas fa-id-card"></i> No. K/P
        </span>
        <span class="receipt-value"><?= htmlspecialchars($receipt['ic']); ?></span>
    </div>
    
    <div class="receipt-row">
        <span class="receipt-label">
            <i class="fas fa-home"></i> Alamat
        </span>
        <span class="receipt-value"><?= htmlspecialchars($receipt['alamat']); ?></span>
    </div>
    
    <div class="receipt-row">
        <span class="receipt-label">
            <i class="fas fa-credit-card"></i> Kaedah Bayaran
        </span>
        <span class="receipt-value"><?= htmlspecialchars($receipt['payment_method']); ?></span>
    </div>
    
    <div class="receipt-row">
        <span class="receipt-label">
            <i class="fas fa-file-invoice"></i> Jenis Bayaran
        </span>
        <span class="receipt-value"><?= htmlspecialchars($receipt['payment_type']); ?></span>
    </div>
    
    <div class="receipt-row">
        <span class="receipt-label">
            <i class="fas fa-check-circle"></i> Status
        </span>
        <span class="receipt-value">
            <span class="status-badge">
                <i class="fas fa-check"></i> SELESAI
            </span>
        </span>
    </div>
    
    <div class="receipt-total">
        <span class="total-label">
            <i class="fas fa-money-bill-wave"></i> JUMLAH DIBAYAR
        </span>
        <span class="total-value">RM <?= number_format($receipt['amount'], 2); ?></span>
    </div>
</div>

<div class="note-box">
    <strong><i class="fas fa-info-circle"></i> Nota Penting</strong>
    <ul>
        <li>Sila simpan resit ini untuk rujukan masa hadapan</li>
        <li>Anda kini boleh log masuk menggunakan No. K/P dan kata laluan anda</li>
        <li>Yuran bulanan sebanyak RM10.00 perlu dibayar setiap bulan</li>
        <li>Sebarang pertanyaan, sila hubungi pihak pengurusan masjid</li>
        <li><strong>Pembayaran RM20.00 ini akan dipaparkan di Dashboard Ahli anda</strong></li>
    </ul>
</div>

<div class="btn-group">
    <button class="btn btn-secondary" onclick="printReceipt()">
        <i class="fas fa-print"></i> Cetak Resit
    </button>
    <button class="btn btn-primary" onclick="window.location.href='login.php'">
        <i class="fas fa-sign-in-alt"></i> Log Masuk
    </button>
</div>

</div>
</div>

</body>
</html>