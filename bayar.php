<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "ahli") {
    header("Location: index.php");
    exit;
}

$nama_ahli = htmlspecialchars($_SESSION['nama'] ?? 'Ahli Berdaftar');
$id_ahli = $_SESSION['id'] ?? 'M001';

require_once __DIR__ . '/config.php';
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
// Get all payment history (REGISTRATION + MONTHLY)
$payment_history = [];

// Get registration payment from 'pembayaran' table
$reg_query = $conn->query("
    SELECT 
        'Yuran Pendaftaran' as jenis,
        jumlah,
        tarikh_bayar as tarikh,
        kaedah_bayaran,
        status_bayaran as status,
        keterangan
    FROM pembayaran 
    WHERE id_user = '$id_ahli'
    ORDER BY tarikh_bayar DESC
");

if($reg_query) {
    while($row = $reg_query->fetch_assoc()) {
        $payment_history[] = $row;
    }
}

// Get monthly payments from 'bayaran' table
$monthly_query = $conn->query("
    SELECT 
        CONCAT('Yuran Bulanan - ', bulan_dipilih, ' ', tahun) as jenis,
        jumlah,
        tarikh_bayaran as tarikh,
        kaedah_bayaran,
        status,
        CONCAT(bulan_dipilih, ' ', tahun) as keterangan
    FROM bayaran 
    WHERE id_ahli = '$id_ahli'
    ORDER BY tarikh_bayaran DESC
");

if($monthly_query) {
    while($row = $monthly_query->fetch_assoc()) {
        $payment_history[] = $row;
    }
}

// Sort by date (newest first)
usort($payment_history, function($a, $b) {
    return strtotime($b['tarikh']) - strtotime($a['tarikh']);
});
// Get profile image
$profile_image = 'assets/images/logo masjid.png';
$profile_query = $conn->query("SELECT profile_image FROM users WHERE id_user='$id_ahli'");
if ($profile_query && $profile_row = $profile_query->fetch_assoc()) {
    if (!empty($profile_row['profile_image']) && file_exists('uploads/profile/' . $profile_row['profile_image'])) {
        $profile_image = 'uploads/profile/' . $profile_row['profile_image'];
    }
}

$error = "";
$success = "";
$payment_success = false;
$show_qr = false;
$show_barcode = false;
$payment_code = "";
$total_payment = 0;

// Check if member has paid registration fee
$has_paid_registration = false;
$check_reg_query = $conn->query("SELECT id_pembayaran FROM pembayaran WHERE id_user='$id_ahli' AND status_bayaran='Dibayar' LIMIT 1");
if($check_reg_query && $check_reg_query->num_rows > 0) {
    $has_paid_registration = true;
}

// Get member registration date
$member_query = $conn->query("SELECT DATE(tarikh_daftar) as tarikh_daftar FROM users WHERE id_user='$id_ahli'");
$member_info = $member_query->fetch_assoc();
$tarikh_daftar = $member_info['tarikh_daftar'];

$daftar_date = new DateTime($tarikh_daftar);
$bulan_daftar = (int)$daftar_date->format('n');
$tahun_daftar = (int)$daftar_date->format('Y');

$current_year = (int)date('Y');
$current_month = (int)date('n');

// Process REGISTRATION payment
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_registration'])) {
    $kaedah_bayaran = $conn->real_escape_string($_POST['kaedah_bayaran'] ?? '');
    $jumlah = 20.00;
    
    if(empty($kaedah_bayaran)) {
        $error = "Sila pilih kaedah bayaran.";
    } else {
        
        $payment_code = 'REG' . $id_ahli . time();
        $receipt_path = NULL;
        
        // For QR DuitNow and Cash, status is pending
        if($kaedah_bayaran == "QR DuitNow" || $kaedah_bayaran == "Tunai") {
            $status_bayaran = "Pending";
            
            // Handle receipt upload for QR DuitNow
            if($kaedah_bayaran == "QR DuitNow" && isset($_FILES['resit']) && $_FILES['resit']['error'] == 0) {
                $upload_dir = 'uploads/resit/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_extension = pathinfo($_FILES['resit']['name'], PATHINFO_EXTENSION);
                $new_filename = 'resit_' . $id_ahli . '_' . time() . '.' . $file_extension;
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
        
        $sql = "INSERT INTO pembayaran (id_user, jumlah, tarikh_bayar, kaedah_bayaran, status_bayaran, keterangan, jenis_bayaran, bukti_bayaran, no_rujukan) 
VALUES ($id_ahli, $jumlah, NOW(), '$kaedah_bayaran', '$status_bayaran', '$keterangan', 'Yuran Pendaftaran', $receipt_path_sql, '$no_rujukan')";
        if($conn->query($sql)) {
            if($kaedah_bayaran == "QR DuitNow") {
                $show_qr = true;
                $total_payment = $jumlah;
                $success = "Sila upload resit pembayaran untuk pengesahan.";
            } elseif($kaedah_bayaran == "Tunai") {
                $show_barcode = true;
                $total_payment = $jumlah;
                $success = "Kod bayaran telah dijana. Sila bayar di kaunter dalam 3 hari.";
            } else {
                $payment_success = true;
                $total_payment = $jumlah;
                $success = "Bayaran yuran keahlian berjaya!";
                header("Location: bayar.php?registration_success=1");
                exit;
            }
        } else {
            $error = "Ralat: " . $conn->error;
        }
    }
}

// Process MONTHLY payment
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_payment'])) {
    $payment_type = $_POST['payment_type'] ?? 'custom';
    $bulan_dipilih = [];
    $kaedah_bayaran = $conn->real_escape_string($_POST['kaedah_bayaran'] ?? '');
    
    if($payment_type == '6month' || $payment_type == '12month') {
        // Auto-select unpaid months
        $bulan_array = ['Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
        $target_count = ($payment_type == '6month') ? 6 : 12;
        
        $paid_months = [];
        $end_year = $current_year + 4;
        $paid_query = $conn->query("SELECT bulan_dipilih, tahun FROM bayaran WHERE id_ahli='$id_ahli' AND status='berjaya' AND tahun BETWEEN $current_year AND $end_year");
        if($paid_query) {
            while($row = $paid_query->fetch_assoc()) {
                $paid_months[$row['tahun']][] = $row['bulan_dipilih'];
            }
        }
        
        $selected_count = 0;
        for($year = $current_year; $year <= $current_year + 4 && $selected_count < $target_count; $year++) {
            foreach($bulan_array as $bulan) {
                if($selected_count >= $target_count) break;
                
                if(isset($paid_months[$year]) && in_array($bulan, $paid_months[$year])) {
                    continue;
                }
                
                if($year == $tahun_daftar) {
                    $bulan_num = array_search($bulan, $bulan_array) + 1;
                    if($bulan_num < $bulan_daftar) continue;
                }
                
                $bulan_dipilih[] = ['bulan' => $bulan, 'tahun' => $year];
                $selected_count++;
            }
        }
    } else {
        // Custom selection
        $bulan_dipilih_raw = $_POST['bulan_dipilih'] ?? [];
        foreach($bulan_dipilih_raw as $item) {
            $parts = explode('|', $item);
            if(count($parts) == 2) {
                $bulan_dipilih[] = ['bulan' => $parts[0], 'tahun' => (int)$parts[1]];
            }
        }
    }
    
    if(empty($bulan_dipilih)) {
        $error = "Sila pilih sekurang-kurangnya satu bulan untuk bayaran.";
        
    } elseif(empty($kaedah_bayaran)) {
        $error = "Sila pilih kaedah bayaran.";
   } else {
        $total_amount = count($bulan_dipilih) * 10;
        $payment_code = 'PAY' . $id_ahli . time();

        $payment_code = 'REG' . $id_ahli . time();
        
        // ✅ ADD THIS NEW LINE
        $no_rujukan = 'REG' . $id_ahli . date('Ymd') . time();
        
        
        $bank_name = isset($_POST['bank_name']) ? "'" . $conn->real_escape_string($_POST['bank_name']) . "'" : "NULL";
        $ewallet_type = isset($_POST['ewallet_type']) ? "'" . $conn->real_escape_string($_POST['ewallet_type']) . "'" : "NULL";
        $receipt_path = "NULL";
        
        if($kaedah_bayaran == "QR DuitNow" || $kaedah_bayaran == "Tunai") {

            $status = "pending";
            
            if($kaedah_bayaran == "QR DuitNow" && isset($_FILES['resit']) && $_FILES['resit']['error'] == 0) {
                $upload_dir = 'uploads/resit/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                $file_extension = pathinfo($_FILES['resit']['name'], PATHINFO_EXTENSION);
                $new_filename = 'resit_' . $id_ahli . '_' . time() . '.' . $file_extension;
                $upload_path = $upload_dir . $new_filename;
                
                if(move_uploaded_file($_FILES['resit']['tmp_name'], $upload_path)) {
                    $receipt_path = "'" . $conn->real_escape_string($upload_path) . "'";
                }
            }
        } else {
            $status = "berjaya";
        }
        
        $success_count = 0;
        $bulan_num_map = [
            'Januari' => 1, 'Februari' => 2, 'Mac' => 3, 'April' => 4,
            'Mei' => 5, 'Jun' => 6, 'Julai' => 7, 'Ogos' => 8,
            'September' => 9, 'Oktober' => 10, 'November' => 11, 'Disember' => 12
        ];
        
        foreach($bulan_dipilih as $item) {
            $bulan_nama = $conn->real_escape_string($item['bulan']);
            $tahun = (int)$item['tahun'];
            $bulan_num = $bulan_num_map[$item['bulan']] ?? 0;
            
            // Check if already paid
            $check = $conn->query("SELECT id_bayaran FROM bayaran WHERE id_ahli='$id_ahli' AND bulan_dipilih='$bulan_nama' AND tahun=$tahun AND status='berjaya'");
            if($check && $check->num_rows > 0) {
                continue;
            }
            
            $jumlah = 10.00;
            $jumlah = 10.00;
    
    // ✅ ADD THESE NEW LINES
    $no_rujukan = 'BYR' . $id_ahli . $tahun . str_pad($bulan_num, 2, '0', STR_PAD_LEFT) . time() . rand(100, 999);
    $no_rujukan_escaped = $conn->real_escape_string($no_rujukan);

            $sql = "INSERT INTO bayaran (id_ahli, bulan, bulan_dipilih, tahun, jumlah, status, kaedah_bayaran, bank_name, ewallet_type, payment_code, no_rujukan, resit, tarikh_bayaran) 
VALUES ($id_ahli, $bulan_num, '$bulan_nama', $tahun, $jumlah, '$status', '$kaedah_bayaran', $bank_name, $ewallet_type, '$payment_code', '$no_rujukan_escaped', $receipt_path, NOW())";
            
            if($conn->query($sql)) {
                $success_count++;
            }
        }
        
        if($success_count > 0) {
            if($kaedah_bayaran == "QR DuitNow") {
                $show_qr = true;
                $total_payment = $total_amount;
                $success = "Sila upload resit pembayaran untuk pengesahan.";
            } elseif($kaedah_bayaran == "Tunai") {
                $show_barcode = true;
                $total_payment = $total_amount;
                $success = "Kod bayaran telah dijana. Sila bayar di kaunter dalam 3 hari.";
            } else {
                $payment_success = true;
                $total_payment = $total_amount;
                $success = "Bayaran berjaya! Total: RM" . number_format($total_amount, 2);
            }
        } else {
            $error = "Gagal memproses bayaran atau bulan telah dibayar.";
        }
    }
}

// Check for registration success
if(isset($_GET['registration_success']) && $_GET['registration_success'] == 1) {
    $success = "Yuran keahlian berjaya dibayar! Sekarang anda boleh membayar yuran bulanan.";
    $has_paid_registration = true;
}

$current_page = basename($_SERVER['PHP_SELF']);

// ============================================
// BUILD PAID MONTHS MAP FOR JS (sequential logic)
// ============================================
$paid_months_map = [];
if($has_paid_registration) {
    $end_year = $current_year + 4;
    $paid_map_query = $conn->query("SELECT bulan_dipilih, tahun FROM bayaran WHERE id_ahli='$id_ahli' AND status='berjaya' AND tahun BETWEEN $tahun_daftar AND $end_year ORDER BY tahun ASC, bulan ASC");
    if($paid_map_query) {
        while($row = $paid_map_query->fetch_assoc()) {
            $paid_months_map[$row['tahun']][] = $row['bulan_dipilih'];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Bayaran - e-Khairat Masjid Shuhada</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Scheherazade+New:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <style>
        :root {
            --primary: #2c5f2d;
            --secondary: #97be5a;
            --gold: #d4af37;
            --blue: #1e3a5f;
            --white: #ffffff;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --sidebar-width: 280px;
            --font-size-multiplier: 1;
        }

        /* ============================================ */
/* FIX 1: FONT CONTROLLER - FULLY STATIC, NO MOVEMENT */
/* ============================================ */
.font-controller {
    position: fixed;
    bottom: 40px;
    right: 40px;
    z-index: 3000;
    background: linear-gradient(135deg, var(--primary), var(--blue));
    padding: 15px 20px;
    border-radius: 50px;
    box-shadow: 0 10px 35px rgba(0,0,0,0.25);
    display: flex;
    gap: 15px;
    align-items: center;
    border: 3px solid var(--gold);
    /* NO animation property here */
}

/* REMOVED: @keyframes pulse - tidak ada */

.font-controller-label {
    font-size: calc(1rem * var(--font-size-multiplier));
    color: var(--white);
    font-weight: 700;
    margin: 0 10px;
    white-space: nowrap;
    text-shadow: 1px 1px 2px rgba(0,0,0,0.3);
}

.font-controller-btn {
    width: 45px;
    height: 45px;
    border-radius: 50%;
    border: 3px solid var(--white);
    background: linear-gradient(135deg, var(--gold), #f4d03f);
    color: #1a1a1a;
    font-size: calc(1.5rem * var(--font-size-multiplier));
    font-weight: 900;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 5px 15px rgba(0,0,0,0.2);
    /* NO transition, NO transform on hover */
}

.font-controller-btn:hover {
    /* ONLY change color, NO movement */
    background: linear-gradient(135deg, #f4d03f, var(--gold));
    box-shadow: 0 5px 15px rgba(212,175,55,0.4);
}

.font-controller-btn:nth-child(3) {
    background: linear-gradient(135deg, var(--secondary), #97be5a);
    color: var(--white);
    border: 3px solid var(--white);
}

.font-controller-btn:nth-child(3):hover {
    background: linear-gradient(135deg, #86ae4a, var(--secondary));
}

@media (max-width: 768px) {
    .font-controller {
        bottom: 20px;
        right: 20px;
        padding: 10px 15px;
        gap: 8px;
    }
    
    .font-controller-btn {
        width: 35px;
        height: 35px;
        font-size: calc(1.2rem * var(--font-size-multiplier));
    }
    
    .font-controller-label {
        font-size: calc(0.8rem * var(--font-size-multiplier));
    }
}

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Poppins', sans-serif;
            background-image: url('assets/images/corak.png');
            background-size: cover;
            background-attachment: fixed;
            color: #2d3748;
            min-height: 100vh;
            display: flex;
            position: relative;
            font-size: calc(16px * var(--font-size-multiplier));
            transition: font-size 0.3s ease;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background: rgba(255, 255, 255, 0.96);
            z-index: 0;
        }

        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary) 0%, var(--blue) 100%);
            position: fixed;
            height: 100vh;
            z-index: 1000;
            display: flex;
            flex-direction: column;
            box-shadow: 4px 0 20px rgba(0,0,0,0.15);
            transition: transform 0.3s ease;
            overflow-y: auto;
        }

        .sidebar::-webkit-scrollbar { width: 6px; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.3); border-radius: 10px; }

        .sidebar-header {
            padding: 30px 20px;
            background: rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 15px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            flex-shrink: 0;
        }

        .sidebar-header img {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            border: 3px solid var(--gold);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
            object-fit: cover;
        }

        .sidebar-header h2 {
            font-size: calc(1.3rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--white);
        }

        .user-profile {
            padding: 25px 20px;
            background: rgba(255,255,255,0.1);
            margin: 20px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s;
            cursor: pointer;
            flex-shrink: 0;
        }

        .user-profile:hover {
            background: rgba(255,255,255,0.15);
            transform: translateY(-2px);
        }

        .user-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: var(--gold);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: calc(1.8rem * var(--font-size-multiplier));
            font-weight: 700;
            color: #1a1a1a;
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
            overflow: hidden;
            flex-shrink: 0;
        }

        .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-info {
            flex: 1;
            min-width: 0;
        }

        .user-greeting {
            font-size: calc(0.8rem * var(--font-size-multiplier));
            color: rgba(255,255,255,0.7);
            margin-bottom: 4px;
        }

        .user-name {
            font-size: calc(1.05rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--white);
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .nav-menu {
            list-style: none;
            padding: 10px 15px;
            flex-grow: 1;
        }

        .nav-item {
            margin-bottom: 5px;
        }

        .nav-item a {
            display: flex;
            align-items: center;
            padding: 14px 18px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-weight: 500;
            border-radius: 12px;
            gap: 12px;
            transition: all 0.3s;
        }

        .nav-item a i {
            font-size: calc(1.1rem * var(--font-size-multiplier));
            width: 24px;
            text-align: center;
        }

        .nav-item a:hover {
            background: rgba(255,255,255,0.1);
            color: var(--white);
            transform: translateX(4px);
        }

        .nav-item.active a {
            background: var(--gold);
            color: #1a1a1a;
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.3);
        }

        .sidebar-footer {
            padding: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
            flex-shrink: 0;
        }

        .sidebar-footer a {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 14px;
            background: var(--danger);
            color: var(--white);
            text-decoration: none;
            border-radius: 12px;
            font-weight: 700;
            transition: all 0.3s;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
        }

        .sidebar-footer a:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        .main-content {
            flex-grow: 1;
            margin-left: var(--sidebar-width);
            padding: 40px;
            position: relative;
            z-index: 1;
        }

        .bismillah {
            font-family: 'Scheherazade New', serif;
            font-size: calc(1.8rem * var(--font-size-multiplier));
            color: var(--gold);
            margin-bottom: 10px;
        }

        .main-header h1 {
            font-size: calc(2.5rem * var(--font-size-multiplier));
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 8px;
        }

        .main-header p {
            color: #718096;
            font-size: calc(1.05rem * var(--font-size-multiplier));
        }

        .alert {
            padding: 20px 24px;
            border-radius: 16px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: slideIn 0.5s ease-out;
            backdrop-filter: blur(10px);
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
            font-size: calc(1.5rem * var(--font-size-multiplier));
        }

        .success-modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.9);
            backdrop-filter: blur(10px);
            z-index: 5000;
            align-items: center;
            justify-content: center;
            animation: fadeIn 0.5s;
        }

        .success-modal.show {
            display: flex;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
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
            animation: scaleIn 0.6s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        @keyframes scaleIn {
            from { transform: scale(0.5) rotate(-5deg); opacity: 0; }
            to { transform: scale(1) rotate(0); opacity: 1; }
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
            animation: checkmark 0.8s ease 0.3s both;
        }

        @keyframes checkmark {
            0% { transform: scale(0) rotate(45deg); }
            50% { transform: scale(1.2) rotate(-10deg); }
            100% { transform: scale(1) rotate(0); }
        }

        .success-icon i {
            font-size: calc(4rem * var(--font-size-multiplier));
            color: white;
            animation: iconPop 0.6s ease 0.6s both;
        }

        @keyframes iconPop {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.3); }
        }

        .success-content h2 {
            font-size: calc(2.5rem * var(--font-size-multiplier));
            color: var(--success);
            margin-bottom: 20px;
            animation: slideDown 0.6s ease 0.4s both;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .success-content p {
            font-size: calc(1.2rem * var(--font-size-multiplier));
            color: #2d3748;
            margin-bottom: 30px;
            line-height: 1.8;
            animation: slideDown 0.6s ease 0.5s both;
        }

        .success-amount {
            font-size: calc(3rem * var(--font-size-multiplier));
            font-weight: 900;
            color: var(--gold);
            margin: 30px 0;
            text-shadow: 2px 2px 4px rgba(212,175,55,0.3);
            animation: slideDown 0.6s ease 0.6s both;
        }

        .btn-close-modal {
            padding: 16px 40px;
            background: var(--primary);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: calc(1.1rem * var(--font-size-multiplier));
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            margin-top: 20px;
            animation: slideDown 0.6s ease 0.7s both;
        }

        .btn-close-modal:hover {
            background: var(--blue);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(44,95,45,0.3);
        }

        .payment-card {
            background: rgba(255, 255, 255, 0.98);
            padding: 40px;
            border-radius: 24px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.12);
            border: 1px solid #e2e8f0;
            margin-top: 30px;
            animation: fadeInUp 0.6s ease;
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .section-title {
            font-size: calc(1.8rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--gold);
            display: inline-block;
        }

      .info-banner {
    background: linear-gradient(135deg, rgba(212,175,55,0.1) 0%, rgba(212,175,55,0.05) 100%);
    border-left: 4px solid var(--gold);
    padding: 20px 25px;
    border-radius: 12px;
    margin-bottom: 30px;
    cursor: pointer;
    transition: all 0.3s;
    position: relative;
}

.info-banner:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 20px rgba(212,175,55,0.3);
}

.info-banner h3 {
    color: var(--primary);
    margin-bottom: 12px;
    font-size: calc(1.2rem * var(--font-size-multiplier));
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.info-banner h3 .toggle-icon {
    font-size: calc(1.5rem * var(--font-size-multiplier));
    color: var(--gold);
    transition: transform 0.3s;
}

.info-banner ul {
    margin-left: 20px;
    color: #2d3748;
    line-height: 2;
    display: none;
}

.info-banner.expanded ul {
    display: block;
    animation: slideDown 0.3s ease;
}

        .quick-payment-section {
            margin: 30px 0;
            padding: 25px;
            background: linear-gradient(135deg, rgba(44,95,45,0.05) 0%, rgba(30,58,95,0.05) 100%);
            border-radius: 16px;
            border: 2px solid rgba(44,95,45,0.2);
        }

        .quick-payment-section h3 {
            color: var(--primary);
            margin-bottom: 20px;
            font-size: calc(1.3rem * var(--font-size-multiplier));
        }

        .quick-payment-buttons {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }

        .btn-quick-payment {
    position: relative;
    padding: 20px;
    background: linear-gradient(145deg, #ffffff, #f0f0f0);
    color: #1a1a1a;
    border: 3px solid #e2e8f0;
    border-radius: 16px;
    font-size: calc(1.05rem * var(--font-size-multiplier));
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s;
    box-shadow: 
        5px 5px 10px rgba(0,0,0,0.1),
        -5px -5px 10px rgba(255,255,255,0.9);
    text-align: center;
    overflow: hidden;
}

.btn-quick-payment:hover {
    transform: translateY(-5px);
    box-shadow: 
        8px 8px 15px rgba(0,0,0,0.15),
        -8px -8px 15px rgba(255,255,255,1);
    border-color: var(--gold);
}

.btn-quick-payment.active {
    background: linear-gradient(145deg, var(--gold), #f4d03f);
    border-color: var(--gold);
    box-shadow: 
        inset 3px 3px 8px rgba(0,0,0,0.2),
        inset -3px -3px 8px rgba(255,255,255,0.3),
        0 8px 20px rgba(212,175,55,0.5);
    transform: scale(0.98);
}

.btn-quick-payment.active .toggle-indicator {
    background: var(--success);
    transform: translateX(24px);
}

.btn-quick-payment i {
    display: block;
    font-size: calc(2rem * var(--font-size-multiplier));
    margin-bottom: 10px;
}

.toggle-switch {
    position: absolute;
    top: 12px;
    right: 12px;
    width: 50px;
    height: 26px;
    background: #cbd5e0;
    border-radius: 13px;
    transition: all 0.3s;
    box-shadow: 
        inset 2px 2px 4px rgba(0,0,0,0.2),
        inset -2px -2px 4px rgba(255,255,255,0.5);
}

.btn-quick-payment.active .toggle-switch {
    background: linear-gradient(145deg, #10b981, #059669);
}

.toggle-indicator {
    position: absolute;
    top: 3px;
    left: 3px;
    width: 20px;
    height: 20px;
    background: white;
    border-radius: 50%;
    transition: all 0.3s;
    box-shadow: 2px 2px 4px rgba(0,0,0,0.3);
}

.quick-payment-status {
    margin-top: 10px;
    padding: 8px 12px;
    background: rgba(16,185,129,0.1);
    border-radius: 8px;
    font-size: calc(0.85rem * var(--font-size-multiplier));
    font-weight: 600;
    color: var(--success);
    display: none;
}

.btn-quick-payment.active .quick-payment-status {
    display: block;
}

        .year-tabs {
            display: flex;
            gap: 10px;
            margin: 30px 0 20px;
            flex-wrap: wrap;
        }

        .year-tab {
            padding: 12px 24px;
            background: #f1f5f9;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
            color: #2d3748;
        }

        .year-tab:hover {
            background: #e2e8f0;
            border-color: var(--primary);
        }

        .year-tab.active {
            background: var(--primary);
            color: white;
            border-color: var(--primary);
        }

        .month-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
            margin: 30px 0;
        }

        .month-checkbox {
            position: relative;
        }

        .month-checkbox input[type="checkbox"] {
            position: absolute;
            opacity: 0;
            cursor: pointer;
        }

       .month-label {
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
            padding: 18px 20px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s;
            background: white;
            position: relative;
            overflow: hidden;
        }

        .month-label:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(44,95,45,0.2);
        }

        .month-checkbox input[type="checkbox"]:checked + .month-label {
            border-color: var(--primary);
            background: linear-gradient(135deg, rgba(44,95,45,0.1) 0%, rgba(44,95,45,0.05) 100%);
        }

        .month-checkbox input[type="checkbox"]:disabled + .month-label {
            opacity: 0.5;
            cursor: not-allowed;
            background: #f1f5f9;
        }

        /* LOCKED style: bulan yang tidak boleh dipilih kerana sequential */
        .month-checkbox input[type="checkbox"]:disabled + .month-label.locked-sequential {
            opacity: 0.35;
            background: #f1f5f9;
            border-color: #e2e8f0;
        }
        .month-checkbox input[type="checkbox"]:disabled + .month-label.locked-sequential .month-name {
            color: #a0aec0;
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

.btn-submit-payment:hover:not(:disabled) {
    background-position: 100% 0;
    transform: translateY(-4px) scale(1.02);
    box-shadow: 
        0 15px 40px rgba(44, 95, 45, 0.5),
        0 0 30px rgba(212, 175, 55, 0.4);
}

.btn-submit-payment:active:not(:disabled) {
    transform: translateY(-2px) scale(1.01);
}

.btn-submit-payment:disabled {
    background: linear-gradient(135deg, #94a3b8 0%, #64748b 50%, #94a3b8 100%);
    cursor: not-allowed;
    opacity: 0.6;
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
}

.btn-submit-payment:disabled:hover {
    transform: none;
    box-shadow: 0 4px 15px rgba(0,0,0,0.2);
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
    font-size: calc(2.5rem * var(--font-size-multiplier));
    color: var(--gold);
    filter: drop-shadow(0 2px 4px rgba(0,0,0,0.3));
}

.btn-submit-payment:disabled .btn-payment-icon {
    background: rgba(255,255,255,0.1);
    border-right: 2px solid rgba(255,255,255,0.1);
}

.btn-submit-payment:disabled .btn-payment-icon i {
    color: rgba(255,255,255,0.5);
}

.btn-payment-content {
    flex: 1;
    text-align: left;
    padding: 0 20px;
}

.btn-payment-label {
    font-size: calc(1rem * var(--font-size-multiplier));
    font-weight: 600;
    color: rgba(255,255,255,0.9);
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 5px;
}

.btn-payment-amount {
    font-size: calc(2rem * var(--font-size-multiplier));
    font-weight: 900;
    color: var(--gold);
    text-shadow: 0 2px 4px rgba(0,0,0,0.3);
    letter-spacing: 1px;
}

.btn-submit-payment:disabled .btn-payment-amount {
    color: rgba(255,255,255,0.5);
    text-shadow: none;
}

.btn-payment-arrow {
    width: 60px;
    height: 80px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.btn-payment-arrow i {
    font-size: calc(2rem * var(--font-size-multiplier));
    color: white;
}

.btn-submit-payment:disabled .btn-payment-arrow i {
    color: rgba(255,255,255,0.3);
}

@media (max-width: 768px) {
    .btn-submit-payment {
        min-height: 70px;
        border-radius: 16px;
    }
    .btn-payment-icon {
        width: 70px;
        height: 70px;
    }
    .btn-payment-icon i {
        font-size: calc(2rem * var(--font-size-multiplier));
    }
    .btn-payment-label {
        font-size: calc(0.85rem * var(--font-size-multiplier));
    }
    .btn-payment-amount {
        font-size: calc(1.5rem * var(--font-size-multiplier));
    }
    .btn-payment-arrow {
        width: 50px;
    }
    .btn-payment-arrow i {
        font-size: calc(1.5rem * var(--font-size-multiplier));
    }
}

        .month-name {
            font-weight: 600;
            color: #2d3748;
            font-size: calc(1rem * var(--font-size-multiplier));
            position: relative;
            z-index: 1;
        }

        .month-checkbox input[type="checkbox"]:checked + .month-label .month-name {
            color: var(--primary);
        }

       .month-price {
    display: none;
}

        .month-status {
            position: absolute;
            top: 8px;
            right: 8px;
            background: var(--success);
            color: white;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: calc(0.7rem * var(--font-size-multiplier));
            font-weight: 700;
            z-index: 1;
        }

        /* Lock icon for sequential blocked months */
        .month-lock-icon {
            position: absolute;
            top: 8px;
            right: 8px;
            color: #a0aec0;
            font-size: calc(0.75rem * var(--font-size-multiplier));
            z-index: 1;
        }

        .payment-summary {
            background: linear-gradient(135deg, rgba(44,95,45,0.05) 0%, rgba(30,58,95,0.05) 100%);
            padding: 30px;
            border-radius: 16px;
            margin: 30px 0;
            border: 2px solid rgba(44,95,45,0.2);
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 15px 0;
            border-bottom: 1px solid rgba(44,95,45,0.1);
        }

        .summary-row:last-child {
            border-bottom: none;
            padding-top: 20px;
            margin-top: 10px;
            border-top: 2px solid var(--gold);
        }

        .summary-label {
            font-weight: 600;
            color: #2d3748;
            font-size: calc(1rem * var(--font-size-multiplier));
        }

        .summary-value {
            font-weight: 700;
            color: var(--primary);
            font-size: calc(1.1rem * var(--font-size-multiplier));
        }

        .summary-row:last-child .summary-label {
            font-size: calc(1.3rem * var(--font-size-multiplier));
            color: var(--primary);
        }

        .summary-row:last-child .summary-value {
            font-size: calc(1.8rem * var(--font-size-multiplier));
            color: var(--gold);
        }

        .payment-methods {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin: 30px 0;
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
            padding: 30px 20px;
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
            font-size: calc(3rem * var(--font-size-multiplier));
            color: var(--primary);
            margin-bottom: 15px;
        }

        .payment-method input[type="radio"]:checked + .method-label .method-icon {
            color: var(--gold);
        }

        .method-name {
            font-weight: 700;
            color: #2d3748;
            font-size: calc(1.1rem * var(--font-size-multiplier));
            margin-bottom: 8px;
        }

        .method-desc {
            color: #718096;
            font-size: calc(0.9rem * var(--font-size-multiplier));
            line-height: 1.6;
        }

        .dropdown-options {
            display: none;
            margin-top: 15px;
            padding: 15px;
            background: rgba(44,95,45,0.05);
            border-radius: 10px;
        }

        .dropdown-options.show {
            display: block;
        }

        .dropdown-options select {
            width: 100%;
            padding: 12px;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-family: 'Poppins', sans-serif;
            background: white;
        }

        .dropdown-options select:focus {
            outline: none;
            border-color: var(--primary);
        }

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
    overflow: hidden;
}

.qr-modal.show, .barcode-modal.show {
    display: flex;
}

.qr-content, .barcode-content {
    background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%);
    border-radius: 24px;
    max-width: 1400px;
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
    font-size: calc(1.8rem * var(--font-size-multiplier));
    font-weight: 800;
    display: flex;
    align-items: center;
    gap: 12px;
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
    flex-shrink: 0;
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
    font-size: calc(1.3rem * var(--font-size-multiplier));
    font-weight: 900;
    color: #1a1a1a;
    font-family: 'Courier New', monospace;
    letter-spacing: 2px;
    box-shadow: 0 6px 20px rgba(212,175,55,0.4);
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
    font-size: calc(0.95rem * var(--font-size-multiplier));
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
    padding-right: 15px;
}

.qr-right-section::-webkit-scrollbar { width: 8px; }
.qr-right-section::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 10px; }
.qr-right-section::-webkit-scrollbar-thumb { background: var(--gold); border-radius: 10px; }

.qr-steps-section {
    background: linear-gradient(135deg, rgba(44,95,45,0.05), rgba(44,95,45,0.02));
    padding: 25px;
    border-radius: 16px;
    border-left: 4px solid var(--gold);
}

.qr-steps-section h3 {
    color: var(--primary);
    margin-bottom: 20px;
    font-size: calc(1.3rem * var(--font-size-multiplier));
    font-weight: 700;
    display: flex;
    align-items: center;
    gap: 10px;
}

.steps-container { display: grid; gap: 12px; }

.step {
    display: flex;
    align-items: flex-start;
    gap: 15px;
    padding: 15px;
    background: white;
    border-radius: 12px;
    border-left: 4px solid var(--gold);
    transition: all 0.3s;
}

.step:hover {
    transform: translateX(5px);
    box-shadow: 0 4px 12px rgba(44,95,45,0.15);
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
    font-size: calc(1.3rem * var(--font-size-multiplier));
    flex-shrink: 0;
    box-shadow: 0 4px 12px rgba(212,175,55,0.3);
}

.step-content { flex: 1; line-height: 1.6; }
.step-content strong { color: var(--primary); display: block; margin-bottom: 5px; font-size: calc(1.05rem * var(--font-size-multiplier)); }

.upload-section {
    background: linear-gradient(135deg, rgba(16,185,129,0.08), rgba(16,185,129,0.03));
    padding: 25px;
    border-radius: 16px;
    border: 3px dashed var(--success);
}

.upload-section h4 {
    color: var(--primary);
    margin-bottom: 15px;
    font-size: calc(1.2rem * var(--font-size-multiplier));
    display: flex;
    align-items: center;
    gap: 10px;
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
    background: rgba(16,185,129,0.02);
    transform: translateY(-2px);
}

.upload-placeholder i { font-size: 3rem; color: var(--success); margin-bottom: 12px; display: block; }
.upload-text { font-size: calc(1.1rem * var(--font-size-multiplier)); font-weight: 700; color: var(--primary); margin-bottom: 6px; }
.upload-subtext { color: #718096; font-size: calc(0.85rem * var(--font-size-multiplier)); }

.file-preview {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 20px;
    background: rgba(16,185,129,0.1);
    border-radius: 12px;
    gap: 15px;
}

.file-preview i { font-size: 2.5rem; color: var(--success); flex-shrink: 0; }
.file-info { flex: 1; text-align: left; }
.file-info span { display: block; font-weight: 700; color: var(--primary); margin-bottom: 5px; font-size: calc(0.95rem * var(--font-size-multiplier)); }
.file-info small { color: #718096; font-size: calc(0.85rem * var(--font-size-multiplier)); }

.btn-remove { width: 40px; height: 40px; background: var(--danger); color: white; border: none; border-radius: 50%; cursor: pointer; transition: all 0.3s; font-size: 1.2rem; flex-shrink: 0; }
.btn-remove:hover { transform: scale(1.1); box-shadow: 0 4px 12px rgba(239,68,68,0.4); }

.upload-buttons { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 20px; }

.btn-submit-receipt {
    padding: 16px;
    background: linear-gradient(135deg, var(--success), #059669);
    color: white;
    border: none;
    border-radius: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.3s;
    font-size: calc(1rem * var(--font-size-multiplier));
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

.btn-submit-receipt:hover:not(:disabled) { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(16,185,129,0.4); }
.btn-submit-receipt:disabled { opacity: 0.5; cursor: not-allowed; }

.btn-cancel { padding: 16px; background: #718096; color: white; border: none; border-radius: 12px; font-weight: 700; cursor: pointer; transition: all 0.3s; font-size: calc(1rem * var(--font-size-multiplier)); }
.btn-cancel:hover { background: #4a5568; transform: translateY(-2px); }

.barcode-content h2 { color: var(--primary); margin-bottom: 20px; font-size: calc(2rem * var(--font-size-multiplier)); text-align: center; padding: 30px 40px; background: linear-gradient(135deg, rgba(44,95,45,0.1), rgba(30,58,95,0.1)); border-bottom: 3px solid var(--gold); }
.barcode-content .payment-code-display { margin: 20px 40px; }
.barcode-container { margin: 20px 40px; padding: 30px; background: white; border-radius: 16px; border: 3px solid var(--blue); box-shadow: 0 8px 24px rgba(30,58,95,0.2); }
.barcode-content .info-note { margin: 20px 40px; }
.barcode-content .btn-submit { margin: 20px 40px; }
.barcode-content .btn-close-modal { margin: 20px 40px 40px; }

@media (max-width: 1024px) {
    .qr-modal-body { grid-template-columns: 1fr; padding: 30px; gap: 25px; }
    .qr-left-section { order: 1; }
    .qr-right-section { order: 2; padding-right: 0; }
    .qr-image-container { max-width: 350px; margin: 0 auto; }
}

@media (max-width: 768px) {
    .qr-content, .barcode-content { width: 98%; max-height: 95vh; }
    .qr-modal-header { padding: 20px 25px; }
    .qr-modal-header h2 { font-size: calc(1.4rem * var(--font-size-multiplier)); }
    .qr-modal-close { width: 40px; height: 40px; font-size: 1.2rem; }
    .qr-modal-body { padding: 20px; }
    .qr-actions, .upload-buttons { grid-template-columns: 1fr; }
    .qr-image-container { padding: 20px; }
    .upload-placeholder i { font-size: 2.5rem; }
}

    </style>
</head>
<body>

<?php require 'sidebar.php'; ?>

<div class="main-content">
    <div class="main-header">
        <div class="bismillah">بسم الله الرحمن الرحيم</div>
        <h1><?= !$has_paid_registration ? 'Bayaran Yuran Keahlian' : 'Buat Bayaran Bulanan' ?></h1>
        <p><?= !$has_paid_registration ? 'Sila jelaskan yuran keahlian terlebih dahulu' : 'Bayaran yuran bulanan e-Khairat' ?></p>
    </div>

    <?php if($success): ?>
    <div class="alert alert-success">
        <i class="fas fa-check-circle"></i>
        <div><?= $success ?></div>
    </div>
    <?php endif; ?>

    <?php if($error): ?>
    <div class="alert alert-error">
        <i class="fas fa-exclamation-circle"></i>
        <div><?= htmlspecialchars($error) ?></div>
    </div>
    <?php endif; ?>

    <?php if(!$has_paid_registration): ?>
    <!-- REGISTRATION PAYMENT PAGE -->
    <div class="payment-card">
        <h2 class="section-title"><i class="fas fa-user-plus"></i> Yuran Keahlian</h2>

        <div class="info-banner">
            <h3><i class="fas fa-info-circle"></i> Maklumat Bayaran Keahlian</h3>
            <ul>
                <li>Yuran keahlian: <strong>RM20.00</strong> (Bayaran sekali sahaja)</li>
                <li>Bayaran ini diperlukan untuk mengaktifkan keahlian anda</li>
                <li>Selepas bayaran, anda boleh membayar yuran bulanan</li>
                <li>QR DuitNow: Upload resit untuk pengesahan admin</li>
                <li>Bayaran Tunai: Bayar di kaunter dalam 3 hari</li>
            </ul>
        </div>

        <div class="payment-summary">
            <div class="summary-row">
                <span class="summary-label">Yuran Keahlian:</span>
                <span class="summary-value">RM20.00</span>
            </div>
            <div class="summary-row">
                <span class="summary-label">JUMLAH KESELURUHAN:</span>
                <span class="summary-value">RM20.00</span>
            </div>
        </div>

        <form method="POST" action="" enctype="multipart/form-data" id="registrationForm">
            <h3 style="color: var(--primary); margin: 40px 0 20px; font-size: calc(1.3rem * var(--font-size-multiplier));">
                <i class="fas fa-wallet"></i> Pilih Kaedah Bayaran
            </h3>

            <div class="payment-methods">
                <div class="payment-method">
                    <input type="radio" name="kaedah_bayaran" value="Online Banking" id="reg_online" required onchange="showDropdown('online')">
                    <label for="reg_online" class="method-label">
                        <div class="method-icon"><i class="fas fa-university"></i></div>
                        <div class="method-name">Online Banking</div>
                        <div class="method-desc">Bayaran segera melalui bank</div>
                    </label>
                    <div class="dropdown-options" id="dropdown_online">
                        <select name="bank_name">
                            <option value="">Pilih Bank...</option>
                            <option value="Maybank">Maybank</option>
                            <option value="CIMB Bank">CIMB Bank</option>
                            <option value="Public Bank">Public Bank</option>
                            <option value="RHB Bank">RHB Bank</option>
                            <option value="Hong Leong Bank">Hong Leong Bank</option>
                            <option value="AmBank">AmBank</option>
                            <option value="Bank Islam">Bank Islam</option>
                            <option value="Bank Rakyat">Bank Rakyat</option>
                            <option value="BSN">BSN</option>
                            <option value="HSBC">HSBC</option>
                            <option value="Standard Chartered">Standard Chartered</option>
                            <option value="Affin Bank">Affin Bank</option>
                            <option value="Alliance Bank">Alliance Bank</option>
                            <option value="OCBC">OCBC</option>
                            <option value="UOB">UOB</option>
                            <option value="Lain-lain">Lain-lain</option>
                        </select>
                    </div>
                </div>

                <div class="payment-method">
                    <input type="radio" name="kaedah_bayaran" value="QR DuitNow" id="reg_qr" required onchange="showDropdown('qr')">
                    <label for="reg_qr" class="method-label">
                        <div class="method-icon"><i class="fas fa-qrcode"></i></div>
                        <div class="method-name">QR DuitNow</div>
                        <div class="method-desc">Scan QR & upload resit</div>
                    </label>
                </div>

                <div class="payment-method">
                    <input type="radio" name="kaedah_bayaran" value="E-Wallet" id="reg_ewallet" required onchange="showDropdown('ewallet')">
                    <label for="reg_ewallet" class="method-label">
                        <div class="method-icon"><i class="fas fa-mobile-alt"></i></div>
                        <div class="method-name">E-Wallet</div>
                        <div class="method-desc">Touch 'n Go, GrabPay, Boost, Alipay</div>
                    </label>
                    <div class="dropdown-options" id="dropdown_ewallet">
                        <select name="ewallet_type">
                            <option value="">Pilih E-Wallet...</option>
                            <option value="Touch 'n Go">Touch 'n Go</option>
                            <option value="GrabPay">GrabPay</option>
                            <option value="Boost">Boost</option>
                            <option value="Alipay">Alipay</option>
                            <option value="ShopeePay">ShopeePay</option>
                            <option value="MAE by Maybank">MAE by Maybank</option>
                        </select>
                    </div>
                </div>

                <div class="payment-method">
                    <input type="radio" name="kaedah_bayaran" value="Tunai" id="reg_cash" required onchange="showDropdown('cash')">
                    <label for="reg_cash" class="method-label">
                        <div class="method-icon"><i class="fas fa-money-bill-wave"></i></div>
                        <div class="method-name">Tunai</div>
                        <div class="method-desc">Bayar di kaunter (3 hari)</div>
                    </label>
                </div>
            </div>

            <input type="hidden" name="submit_registration" value="1">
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
    </div>

    <?php else: ?>
    <!-- MONTHLY PAYMENT PAGE -->
    <div class="payment-card">
        <h2 class="section-title"><i class="fas fa-credit-card"></i> Maklumat Bayaran Bulanan</h2>

        <div class="info-banner" onclick="toggleInfoBanner(this)">
    <h3>
        <span><i class="fas fa-info-circle"></i> Maklumat Penting</span>
        <i class="fas fa-chevron-down toggle-icon"></i>
    </h3>
    <ul>
                <li>Yuran bulanan: <strong>RM10.00</strong> sebulan</li>
                <li>Anda boleh membayar <strong>4 tahun ke hadapan</strong></li>
                <li>Bayaran mesti mengikut urutan bulan — bulan sebelum mesti dibayar dahulu</li>
                <li>Pilih beberapa bulan sekaligus atau gunakan bayaran pantas</li>
                <li>Bulan yang telah dibayar akan ditanda <span style="color: var(--success);"><strong>DIBAYAR</strong></span></li>
                <li>QR DuitNow: Upload resit untuk pengesahan</li>
                <li>Bayaran Tunai: Bayar di kaunter dalam 3 hari</li>
            </ul>
        </div>

        <!-- Quick Payment Section -->
        <div class="quick-payment-section">
            <h3><i class="fas fa-bolt"></i> Bayaran Pantas</h3>
            <div class="quick-payment-buttons">
               <button type="button" class="btn-quick-payment" id="quick6months" onclick="toggleQuickPayment('6month', this)">
    <div class="toggle-switch">
        <div class="toggle-indicator"></div>
    </div>
    <i class="fas fa-calendar-alt"></i>
    <div>6 Bulan</div>
    <div style="font-size: 0.9rem; margin-top: 5px;">RM60.00</div>
    <div class="quick-payment-status">
        <i class="fas fa-check-circle"></i> Aktif
    </div>
</button>
<button type="button" class="btn-quick-payment" id="quick12months" onclick="toggleQuickPayment('12month', this)">
    <div class="toggle-switch">
        <div class="toggle-indicator"></div>
    </div>
    <i class="fas fa-calendar-check"></i>
    <div>12 Bulan</div>
    <div style="font-size: 0.9rem; margin-top: 5px;">RM120.00</div>
    <div class="quick-payment-status">
        <i class="fas fa-check-circle"></i> Aktif
    </div>
</button>
        </div>
        </div>

        <form method="POST" action="" enctype="multipart/form-data" id="paymentForm">
            <input type="hidden" name="payment_type" id="payment_type" value="custom">
            
            <h3 style="color: var(--primary); margin-bottom: 20px; font-size: calc(1.3rem * var(--font-size-multiplier));">
                <i class="fas fa-calendar-check"></i> Pilih Tahun dan Bulan
            </h3>

            <!-- Year Tabs -->
            <div class="year-tabs">
                <?php for($y = $current_year; $y <= $current_year + 4; $y++): ?>
                <div class="year-tab <?= $y == $current_year ? 'active' : '' ?>" onclick="showYear(<?= $y ?>, this)">
                    <?= $y ?>
                </div>
                <?php endfor; ?>
            </div>

            <!-- Month Grids for Each Year -->
            <?php 
            $bulan_array = ['Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
            
            for($year = $current_year; $year <= $current_year + 4; $year++): 
                $bulan_bayar_query = $conn->prepare("SELECT bulan_dipilih FROM bayaran WHERE id_ahli = ? AND tahun = ? AND status = 'berjaya'");
                $bulan_bayar_query->bind_param("ii", $id_ahli, $year);
                $bulan_bayar_query->execute();
                $result = $bulan_bayar_query->get_result();
                
                $paid_months_year = [];
                while($row = $result->fetch_assoc()) {
                    $paid_months_year[] = $row['bulan_dipilih'];
                }
                $bulan_bayar_query->close();
            ?>
            
            <div class="month-grid year-content" id="year_<?= $year ?>" style="<?= $year != $current_year ? 'display:none;' : '' ?>">
                <?php foreach($bulan_array as $index => $bulan):
    $bulan_num = $index + 1;
    $is_paid = in_array($bulan, $paid_months_year);
    $is_available = true;
    
    // ✅ IMPROVED LOGIC - DISABLE months before registration
    if($year == $tahun_daftar && $bulan_num < $bulan_daftar) {
        $is_available = false;  // ← Changed from 'continue' to disable properly
    }
    
    // ✅ ALSO DISABLE if year is before registration year
    if($year < $tahun_daftar) {
        $is_available = false;
    }
?>
                <div class="month-checkbox">
                    <input type="checkbox" 
       name="bulan_dipilih[]" 
       value="<?= $bulan ?>|<?= $year ?>" 
       id="bulan_<?= $year ?>_<?= $bulan_num ?>"
       <?= ($is_paid || !$is_available) ? 'disabled' : '' ?>
       data-year="<?= $year ?>"
       data-month-num="<?= $bulan_num ?>"
       data-paid="<?= $is_paid ? '1' : '0' ?>"
       data-available="<?= $is_available ? '1' : '0' ?>"
       onchange="onCheckboxChange(this)">
                  <label for="bulan_<?= $year ?>_<?= $bulan_num ?>" class="month-label <?= (!$is_available && !$is_paid) ? 'locked-sequential' : '' ?>">
    <?php if($is_paid): ?>
    <span class="month-status">DIBAYAR</span>
    <?php elseif(!$is_available): ?>
    <i class="fas fa-lock month-lock-icon"></i>
    <?php endif; ?>
    <span class="month-name"><?= $bulan ?></span>
</label>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endfor; ?>

            <div class="payment-summary">
                <div class="summary-row">
                    <span class="summary-label">Bulan Dipilih:</span>
                    <span class="summary-value" id="selectedMonthsCount">0</span>
                </div>
                <div class="summary-row">
                    <span class="summary-label">Harga Per Bulan:</span>
                    <span class="summary-value">RM10.00</span>
                </div>
                <div class="summary-row">
                    <span class="summary-label">JUMLAH KESELURUHAN:</span>
                    <span class="summary-value" id="totalAmount">RM0.00</span>
                </div>
            </div>

            <h3 style="color: var(--primary); margin: 40px 0 20px; font-size: calc(1.3rem * var(--font-size-multiplier));">
                <i class="fas fa-wallet"></i> Pilih Kaedah Bayaran
            </h3>

            <div class="payment-methods">
                <div class="payment-method">
                    <input type="radio" name="kaedah_bayaran" value="Online Banking" id="online" required onchange="showDropdown('online')">
                    <label for="online" class="method-label">
                        <div class="method-icon"><i class="fas fa-university"></i></div>
                        <div class="method-name">Online Banking</div>
                        <div class="method-desc">Bayaran segera melalui bank</div>
                    </label>
                    <div class="dropdown-options" id="dropdown_online">
                        <select name="bank_name">
                            <option value="">Pilih Bank...</option>
                            <option value="Maybank">Maybank</option>
                            <option value="CIMB Bank">CIMB Bank</option>
                            <option value="Public Bank">Public Bank</option>
                            <option value="RHB Bank">RHB Bank</option>
                            <option value="Hong Leong Bank">Hong Leong Bank</option>
                            <option value="AmBank">AmBank</option>
                            <option value="Bank Islam">Bank Islam</option>
                            <option value="Bank Rakyat">Bank Rakyat</option>
                            <option value="BSN">BSN</option>
                            <option value="HSBC">HSBC</option>
                            <option value="Standard Chartered">Standard Chartered</option>
                            <option value="Affin Bank">Affin Bank</option>
                            <option value="Alliance Bank">Alliance Bank</option>
                            <option value="OCBC">OCBC</option>
                            <option value="UOB">UOB</option>
                            <option value="Lain-lain">Lain-lain</option>
                        </select>
                    </div>
                </div>

                <div class="payment-method">
                    <input type="radio" name="kaedah_bayaran" value="QR DuitNow" id="qr" required onchange="showDropdown('qr')">
                    <label for="qr" class="method-label">
                        <div class="method-icon"><i class="fas fa-qrcode"></i></div>
                        <div class="method-name">QR DuitNow</div>
                        <div class="method-desc">Scan QR & upload resit</div>
                    </label>
                </div>

                <div class="payment-method">
                    <input type="radio" name="kaedah_bayaran" value="E-Wallet" id="ewallet" required onchange="showDropdown('ewallet')">
                    <label for="ewallet" class="method-label">
                        <div class="method-icon"><i class="fas fa-mobile-alt"></i></div>
                        <div class="method-name">E-Wallet</div>
                        <div class="method-desc">Touch 'n Go, GrabPay, Boost, Alipay</div>
                    </label>
                    <div class="dropdown-options" id="dropdown_ewallet">
                        <select name="ewallet_type">
                            <option value="">Pilih E-Wallet...</option>
                            <option value="Touch 'n Go">Touch 'n Go</option>
                            <option value="GrabPay">GrabPay</option>
                            <option value="Boost">Boost</option>
                            <option value="Alipay">Alipay</option>
                            <option value="ShopeePay">ShopeePay</option>
                            <option value="MAE by Maybank">MAE by Maybank</option>
                        </select>
                    </div>
                </div>

                <div class="payment-method">
                    <input type="radio" name="kaedah_bayaran" value="Tunai" id="cash" required onchange="showDropdown('cash')">
                    <label for="cash" class="method-label">
                        <div class="method-icon"><i class="fas fa-money-bill-wave"></i></div>
                        <div class="method-name">Tunai</div>
                        <div class="method-desc">Bayar di kaunter (3 hari)</div>
                    </label>
                </div>
            </div>

          <input type="hidden" name="submit_payment" value="1">
<button type="submit" class="btn-submit-payment" id="submitBtn" disabled>
    <div class="btn-payment-icon">
        <i class="fas fa-lock"></i>
    </div>
    <div class="btn-payment-content">
        <div class="btn-payment-label">Pilih Bulan Untuk Bayar</div>
        <div class="btn-payment-amount" id="buttonAmount">RM0.00</div>
    </div>
    <div class="btn-payment-arrow">
        <i class="fas fa-arrow-right"></i>
    </div>
</button>
        </form>
    </div>
    <?php endif; ?>

<!-- SEJARAH TRANSAKSI BAYARAN -->
<div class="payment-card" style="margin-top: 50px;">
    
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px;">
        <h2 class="section-title" style="margin-bottom: 0;">
            <i class="fas fa-history"></i> Sejarah Transaksi Bayaran
        </h2>
        
        <?php if(count($payment_history) > 5): ?>
        <button onclick="openTransactionModal()" style="padding: 12px 24px; background: linear-gradient(135deg, var(--gold), #f4d03f); color: #1a1a1a; border: none; border-radius: 12px; font-weight: 700; cursor: pointer; transition: all 0.3s; box-shadow: 0 4px 12px rgba(212,175,55,0.3); display: flex; align-items: center; gap: 8px;">
            <i class="fas fa-list-ul"></i> 
            Lihat Semua (<?= count($payment_history) ?>)
        </button>
        <?php endif; ?>
    </div>
    
    <?php if(empty($payment_history)): ?>
        
        <div style="text-align: center; padding: 60px 20px;">
            <div style="width: 120px; height: 120px; background: rgba(203, 213, 224, 0.3); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 25px;">
                <i class="fas fa-receipt" style="font-size: 4rem; color: #cbd5e0; opacity: 0.5;"></i>
            </div>
            <p style="color: #718096; font-size: 1.2rem; font-weight: 600; margin-bottom: 10px;">
                Tiada Rekod Bayaran
            </p>
            <p style="color: #a0aec0; font-size: 0.95rem;">
                Sejarah bayaran anda akan dipaparkan di sini selepas selesai
            </p>
        </div>
    
    <?php else: 
        $displayed_payments = array_slice($payment_history, 0, 5);
    ?>
        
        <div style="background: white; border-radius: 20px; overflow: hidden; border: 2px solid #e2e8f0; box-shadow: 0 4px 16px rgba(0,0,0,0.08);">
            
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; min-width: 900px;">
                    
                    <thead>
                        <tr style="background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%); color: white;">
                            <th style="padding: 20px 18px; text-align: center; font-weight: 700; font-size: calc(0.9rem * var(--font-size-multiplier)); text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap;">
                                <i class="fas fa-hashtag"></i> BIL
                            </th>
                            <th style="padding: 20px 18px; text-align: left; font-weight: 700; font-size: calc(0.9rem * var(--font-size-multiplier)); text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap;">
                                <i class="fas fa-calendar-alt"></i> TARIKH & MASA
                            </th>
                            <th style="padding: 20px 18px; text-align: left; font-weight: 700; font-size: calc(0.9rem * var(--font-size-multiplier)); text-transform: uppercase; letter-spacing: 0.5px;">
                                <i class="fas fa-file-invoice"></i> JENIS BAYARAN
                            </th>
                            <th style="padding: 20px 18px; text-align: left; font-weight: 700; font-size: calc(0.9rem * var(--font-size-multiplier)); text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap;">
                                <i class="fas fa-credit-card"></i> KAEDAH
                            </th>
                            <th style="padding: 20px 18px; text-align: right; font-weight: 700; font-size: calc(0.9rem * var(--font-size-multiplier)); text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap;">
                                <i class="fas fa-money-bill-wave"></i> JUMLAH
                            </th>
                            <th style="padding: 20px 18px; text-align: center; font-weight: 700; font-size: calc(0.9rem * var(--font-size-multiplier)); text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap;">
                                <i class="fas fa-info-circle"></i> STATUS
                            </th>
                        </tr>
                    </thead>
                    
                    <tbody>
                        <?php 
                        $bil = 1;
                        foreach($displayed_payments as $payment): 
                            
if($payment['status'] == 'Dibayar' || $payment['status'] == 'berjaya') {
    $status_text = 'Berjaya';
    $status_bg = 'linear-gradient(135deg, #d1fae5, #a7f3d0)';
    $status_color = '#065f46';
    $status_icon = 'check-circle';
} elseif($payment['status'] == 'Pending' || $payment['status'] == 'pending') {
    $kaedah = $payment['kaedah_bayaran'] ?? '';
    if($kaedah == 'QR DuitNow' || $kaedah == 'Tunai') {
        $status_text = 'Sedang Diproses';
    } else {
        $status_text = 'Pending';
    }
    $status_bg = 'linear-gradient(135deg, #fef3c7, #fde68a)';
    $status_color = '#92400e';
    $status_icon = 'clock';
} else {
    $status_text = 'Gagal';
    $status_bg = 'linear-gradient(135deg, #fee2e2, #fecaca)';
    $status_color = '#991b1b';
    $status_icon = 'times-circle';
}
                        ?>
                        
                        <tr style="border-bottom: 1px solid #e2e8f0; transition: all 0.3s; cursor: pointer;" 
                            onmouseover="this.style.background='rgba(44, 95, 45, 0.05)'; this.style.transform='scale(1.01)'" 
                            onmouseout="this.style.background=''; this.style.transform='scale(1)'">
                            
                            <td style="padding: 18px; text-align: center;">
                                <div style="width: 40px; height: 40px; background: linear-gradient(135deg, var(--gold), #f4d03f); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 900; color: #1a1a1a; font-size: 1.1rem; margin: 0 auto; box-shadow: 0 4px 12px rgba(212,175,55,0.3);">
                                    <?= $bil++ ?>
                                </div>
                            </td>
                            
                            <td style="padding: 18px;">
                                <div style="display: flex; flex-direction: column; gap: 5px;">
                                    <div style="font-weight: 700; color: #2d3748; font-size: 1rem; display: flex; align-items: center; gap: 6px;">
                                        <i class="fas fa-calendar" style="color: var(--primary);"></i>
                                        <?= date('d/m/Y', strtotime($payment['tarikh'])) ?>
                                    </div>
                                    <div style="font-size: 0.85rem; color: #718096; display: flex; align-items: center; gap: 6px;">
                                        <i class="fas fa-clock" style="color: var(--gold);"></i>
                                        <?= date('h:i A', strtotime($payment['tarikh'])) ?>
                                    </div>
                                </div>
                            </td>
                            
                            <td style="padding: 18px;">
                                <div style="display: flex; flex-direction: column; gap: 5px;">
                                    <div style="font-weight: 700; color: var(--primary); font-size: 1rem;">
                                        <?= htmlspecialchars($payment['jenis']) ?>
                                    </div>
                                    <div style="font-size: 0.85rem; color: #718096;">
                                        <?= htmlspecialchars($payment['keterangan']) ?>
                                    </div>
                                </div>
                            </td>
                            
                            <td style="padding: 18px;">
                                <span style="padding: 8px 14px; background: rgba(44,95,45,0.1); border-radius: 20px; font-size: 0.85rem; font-weight: 600; color: var(--primary); display: inline-flex; align-items: center; gap: 6px; border: 1px solid rgba(44,95,45,0.2);">
                                    <i class="fas fa-wallet"></i>
                                    <?= htmlspecialchars($payment['kaedah_bayaran'] ?? 'Tidak Dinyatakan') ?>
                                </span>
                            </td>
                            
                            <td style="padding: 18px; text-align: right;">
                                <div style="font-size: 1.4rem; font-weight: 900; color: var(--gold); text-shadow: 1px 1px 2px rgba(212,175,55,0.3);">
                                    RM<?= number_format($payment['jumlah'], 2) ?>
                                </div>
                            </td>
                            
                            <td style="padding: 18px; text-align: center;">
                                <span style="padding: 10px 18px; border-radius: 25px; font-size: 0.85rem; font-weight: 700; display: inline-flex; align-items: center; gap: 8px; text-transform: uppercase; letter-spacing: 0.5px; background: <?= $status_bg ?>; color: <?= $status_color ?>; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                                    <i class="fas fa-<?= $status_icon ?>"></i>
                                    <?= $status_text ?>
                                </span>
                            </td>
                        </tr>
                        
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- QUICK STATS CARDS -->
        <div style="margin-top: 30px; display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px;">
            
            <?php
            $total_transactions = count($payment_history);
            $total_paid = 0;
            $total_pending = 0;
            $count_success = 0;
            $count_pending = 0;
            
            foreach($payment_history as $p) {
                if($p['status'] == 'Dibayar' || $p['status'] == 'berjaya') {
                    $total_paid += $p['jumlah'];
                    $count_success++;
                } elseif($p['status'] == 'Pending' || $p['status'] == 'pending') {
                    $total_pending += $p['jumlah'];
                    $count_pending++;
                }
            }
            ?>
            
            <div style="position: relative; overflow: hidden; padding: 25px; background: linear-gradient(135deg, rgba(44,95,45,0.1), rgba(44,95,45,0.05)); border-radius: 20px; border: 2px solid rgba(44,95,45,0.2); box-shadow: 0 4px 16px rgba(44,95,45,0.1); transition: all 0.3s;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 8px 24px rgba(44,95,45,0.2)'" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 4px 16px rgba(44,95,45,0.1)'">
                <div style="position: absolute; top: -20px; right: -20px; width: 100px; height: 100px; background: var(--primary); opacity: 0.05; border-radius: 50%;"></div>
                <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 15px;">
                    <div style="width: 50px; height: 50px; background: linear-gradient(135deg, var(--primary), var(--blue)); border-radius: 12px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 12px rgba(44,95,45,0.3);">
                        <i class="fas fa-list" style="font-size: 1.5rem; color: white;"></i>
                    </div>
                    <div>
                        <div style="font-size: 0.85rem; color: #718096; margin-bottom: 5px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">
                            Jumlah Transaksi
                        </div>
                        <div style="font-size: 2.5rem; font-weight: 900; color: var(--primary); line-height: 1;">
                            <?= $total_transactions ?>
                        </div>
                    </div>
                </div>
            </div>
            
            <div style="position: relative; overflow: hidden; padding: 25px; background: linear-gradient(135deg, rgba(16,185,129,0.1), rgba(16,185,129,0.05)); border-radius: 20px; border: 2px solid rgba(16,185,129,0.2); box-shadow: 0 4px 16px rgba(16,185,129,0.1); transition: all 0.3s;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 8px 24px rgba(16,185,129,0.2)'" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 4px 16px rgba(16,185,129,0.1)'">
                <div style="position: absolute; top: -20px; right: -20px; width: 100px; height: 100px; background: var(--success); opacity: 0.05; border-radius: 50%;"></div>
                <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 15px;">
                    <div style="width: 50px; height: 50px; background: linear-gradient(135deg, var(--success), #059669); border-radius: 12px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 12px rgba(16,185,129,0.3);">
                        <i class="fas fa-check-circle" style="font-size: 1.5rem; color: white;"></i>
                    </div>
                    <div>
                        <div style="font-size: 0.85rem; color: #718096; margin-bottom: 5px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">
                            Jumlah Dibayar
                        </div>
                        <div style="font-size: 2.5rem; font-weight: 900; color: var(--success); line-height: 1;">
                            RM<?= number_format($total_paid, 2) ?>
                        </div>
                    </div>
                </div>
                <div style="margin-top: 10px; font-size: 0.85rem; color: #718096;">
                    <i class="fas fa-check"></i> <?= $count_success ?> transaksi berjaya
                </div>
            </div>
            
            <div style="position: relative; overflow: hidden; padding: 25px; background: linear-gradient(135deg, rgba(245,158,11,0.1), rgba(245,158,11,0.05)); border-radius: 20px; border: 2px solid rgba(245,158,11,0.2); box-shadow: 0 4px 16px rgba(245,158,11,0.1); transition: all 0.3s;" onmouseover="this.style.transform='translateY(-5px)'; this.style.boxShadow='0 8px 24px rgba(245,158,11,0.2)'" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 4px 16px rgba(245,158,11,0.1)'">
                <div style="position: absolute; top: -20px; right: -20px; width: 100px; height: 100px; background: var(--warning); opacity: 0.05; border-radius: 50%;"></div>
                <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 15px;">
                    <div style="width: 50px; height: 50px; background: linear-gradient(135deg, var(--warning), #f59e0b); border-radius: 12px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 12px rgba(245,158,11,0.3);">
                        <i class="fas fa-clock" style="font-size: 1.5rem; color: white;"></i>
                    </div>
                    <div>
                        <div style="font-size: 0.85rem; color: #718096; margin-bottom: 5px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">
    Sedang Diproses
</div>
                        <div style="font-size: 2.5rem; font-weight: 900; color: var(--warning); line-height: 1;">
                            RM<?= number_format($total_pending, 2) ?>
                        </div>
                    </div>
                </div>
                <div style="margin-top: 10px; font-size: 0.85rem; color: #718096;">
                    <i class="fas fa-hourglass-half"></i> <?= $count_pending ?> transaksi pending
                </div>
            </div>
            
        </div>
        
        <?php if($total_pending > 0): ?>
        <div style="margin-top: 25px; padding: 20px; background: rgba(245,158,11,0.1); border-left: 4px solid var(--warning); border-radius: 12px; display: flex; align-items: start; gap: 15px;">
            <div style="width: 40px; height: 40px; background: var(--warning); border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                <i class="fas fa-info-circle" style="color: white; font-size: 1.2rem;"></i>
            </div>
            <div>
                <div style="font-weight: 700; color: var(--warning); margin-bottom: 8px; font-size: 1.05rem;">
    Bayaran Menunggu Pengesahan
</div>
<div style="color: #2d3748; line-height: 1.6;">
    Anda mempunyai <strong><?= $count_pending ?> bayaran</strong> yang sedang menunggu pengesahan daripada admin.
                    Bayaran akan diproses dalam <strong>1-2 hari bekerja</strong>. 
                    Terima kasih atas kesabaran anda.
                </div>
            </div>
        </div>
        <?php endif; ?>
        
    <?php endif; ?>
</div>

<!-- MODAL: SEMUA TRANSAKSI POPUP -->
<div id="allTransactionsModal" style="display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.92); backdrop-filter: blur(10px); z-index: 6000; align-items: center; justify-content: center; padding: 20px; overflow-y: auto;">
    <div style="background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%); border-radius: 24px; max-width: 1400px; width: 100%; max-height: 95vh; overflow: hidden; box-shadow: 0 25px 80px rgba(0,0,0,0.5); border: 3px solid var(--gold); margin: auto;">
        
        <div style="padding: 30px 40px; background: linear-gradient(135deg, var(--primary), var(--blue)); color: white; display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid var(--gold);">
            <div>
                <h2 style="margin: 0 0 8px 0; font-size: 2rem; font-weight: 800;">
                    <i class="fas fa-history"></i> Semua Sejarah Transaksi
                </h2>
                <p style="margin: 0; opacity: 0.9; font-size: 0.95rem;">
                    Jumlah: <strong><?= count($payment_history) ?> transaksi</strong>
                </p>
            </div>
            <button onclick="closeTransactionModal()" style="background: rgba(255,255,255,0.2); border: 2px solid white; color: white; width: 50px; height: 50px; border-radius: 50%; cursor: pointer; font-size: 1.5rem; transition: all 0.3s; display: flex; align-items: center; justify-content: center; flex-shrink: 0;" onmouseover="this.style.background='rgba(255,255,255,0.3)'; this.style.transform='rotate(90deg)'" onmouseout="this.style.background='rgba(255,255,255,0.2)'; this.style.transform='rotate(0)'">
                <i class="fas fa-times"></i>
            </button>
        </div>
        
        <div style="padding: 30px 40px; overflow-y: auto; max-height: calc(95vh - 200px);">
            <?php if(!empty($payment_history)): ?>
            
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; min-width: 1000px;">
                    
                    <thead style="position: sticky; top: 0; z-index: 10;">
                        <tr style="background: #f8f9fa; box-shadow: 0 2px 8px rgba(0,0,0,0.1);">
                            <th style="padding: 18px 15px; text-align: center; font-weight: 700; color: var(--primary); border-bottom: 3px solid var(--gold); white-space: nowrap;"><i class="fas fa-hashtag"></i> BIL</th>
                            <th style="padding: 18px 15px; text-align: left; font-weight: 700; color: var(--primary); border-bottom: 3px solid var(--gold); white-space: nowrap;"><i class="fas fa-calendar-alt"></i> TARIKH & MASA</th>
                            <th style="padding: 18px 15px; text-align: left; font-weight: 700; color: var(--primary); border-bottom: 3px solid var(--gold);"><i class="fas fa-file-invoice"></i> JENIS BAYARAN</th>
                            <th style="padding: 18px 15px; text-align: left; font-weight: 700; color: var(--primary); border-bottom: 3px solid var(--gold); white-space: nowrap;"><i class="fas fa-credit-card"></i> KAEDAH</th>
                            <th style="padding: 18px 15px; text-align: right; font-weight: 700; color: var(--primary); border-bottom: 3px solid var(--gold); white-space: nowrap;"><i class="fas fa-money-bill-wave"></i> JUMLAH</th>
                            <th style="padding: 18px 15px; text-align: center; font-weight: 700; color: var(--primary); border-bottom: 3px solid var(--gold); white-space: nowrap;"><i class="fas fa-info-circle"></i> STATUS</th>
                        </tr>
                    </thead>
                    
                    <tbody>
                        <?php 
                        $bil = 1;
                        foreach($payment_history as $payment): 
                            
if($payment['status'] == 'Dibayar' || $payment['status'] == 'berjaya') {
    $status_text = 'Berjaya';
    $status_bg = 'linear-gradient(135deg, #d1fae5, #a7f3d0)';
    $status_color = '#065f46';
    $status_icon = 'check-circle';
} elseif($payment['status'] == 'Pending' || $payment['status'] == 'pending') {
    $kaedah = $payment['kaedah_bayaran'] ?? '';
    if($kaedah == 'QR DuitNow' || $kaedah == 'Tunai') {
        $status_text = 'Sedang Diproses';
    } else {
        $status_text = 'Pending';
    }
    $status_bg = 'linear-gradient(135deg, #fef3c7, #fde68a)';
    $status_color = '#92400e';
    $status_icon = 'clock';
} else {
    $status_text = 'Gagal';
    $status_bg = 'linear-gradient(135deg, #fee2e2, #fecaca)';
    $status_color = '#991b1b';
    $status_icon = 'times-circle';
}
                        ?>
                        
                        <tr style="border-bottom: 1px solid #e2e8f0; transition: all 0.3s;" 
                            onmouseover="this.style.background='rgba(44,95,45,0.05)'" 
                            onmouseout="this.style.background=''">
                            
                            <td style="padding: 15px; text-align: center;">
                                <div style="width: 35px; height: 35px; background: linear-gradient(135deg, var(--gold), #f4d03f); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 900; color: #1a1a1a; font-size: 0.95rem; margin: 0 auto;">
                                    <?= $bil++ ?>
                                </div>
                            </td>
                            
                            <td style="padding: 15px;">
                                <div style="font-weight: 700; color: #2d3748; margin-bottom: 4px;">
                                    <?= date('d/m/Y', strtotime($payment['tarikh'])) ?>
                                </div>
                                <small style="color: #718096;">
                                    <i class="fas fa-clock"></i> <?= date('h:i A', strtotime($payment['tarikh'])) ?>
                                </small>
                            </td>
                            
                            <td style="padding: 15px;">
                                <div style="font-weight: 700; color: var(--primary); font-size: 0.95rem; margin-bottom: 4px;">
                                    <?= htmlspecialchars($payment['jenis']) ?>
                                </div>
                                <small style="color: #718096;">
                                    <?= htmlspecialchars($payment['keterangan']) ?>
                                </small>
                            </td>
                            
                            <td style="padding: 15px;">
                                <span style="padding: 6px 12px; background: rgba(44,95,45,0.1); border-radius: 15px; font-size: 0.8rem; font-weight: 600; color: var(--primary); display: inline-block;">
                                    <?= htmlspecialchars($payment['kaedah_bayaran'] ?? 'N/A') ?>
                                </span>
                            </td>
                            
                            <td style="padding: 15px; text-align: right;">
                                <div style="font-size: 1.3rem; font-weight: 900; color: var(--gold);">
                                    RM<?= number_format($payment['jumlah'], 2) ?>
                                </div>
                            </td>
                            
                            <td style="padding: 15px; text-align: center;">
                                <span style="padding: 8px 14px; border-radius: 20px; font-size: 0.75rem; font-weight: 700; display: inline-flex; align-items: center; gap: 5px; text-transform: uppercase; background: <?= $status_bg ?>; color: <?= $status_color ?>;">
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
        
        <div style="padding: 25px 40px; background: #f8f9fa; border-top: 2px solid #e2e8f0; text-align: center;">
            <button onclick="closeTransactionModal()" style="padding: 16px 50px; background: linear-gradient(135deg, var(--primary), var(--blue)); color: white; border: none; border-radius: 12px; font-weight: 700; cursor: pointer; transition: all 0.3s; box-shadow: 0 4px 12px rgba(44,95,45,0.3); font-size: 1.05rem; display: inline-flex; align-items: center; gap: 10px;" onmouseover="this.style.transform='translateY(-2px)'; this.style.boxShadow='0 8px 20px rgba(44,95,45,0.4)'" onmouseout="this.style.transform='translateY(0)'; this.style.boxShadow='0 4px 12px rgba(44,95,45,0.3)'">
                <i class="fas fa-check-circle"></i> Tutup
            </button>
        </div>
        
    </div>
</div>

    <div style="text-align: center; margin-top: 30px;">
    <a href="dashboardahli.php" style="color: var(--primary); text-decoration: none; font-weight: 600;">
        <i class="fas fa-arrow-left"></i> Kembali ke Halaman Utama
    </a>
</div>
</div>

<!-- Success Modal -->
<div class="success-modal <?= $payment_success ? 'show' : '' ?>" id="successModal">
    <div class="success-content">
        <div class="success-icon">
            <i class="fas fa-check"></i>
        </div>
        <h2>Bayaran Berjaya!</h2>
        <p>Terima kasih atas pembayaran anda.</p>
        <div class="success-amount" id="modalAmount">RM<?= number_format($total_payment, 2) ?></div>
        <p style="color: #718096; font-size: calc(1rem * var(--font-size-multiplier));">
            Resit pembayaran boleh dimuat turun di halaman dashboard.
        </p>
        <button class="btn-close-modal" onclick="closeSuccessModal()">
            <i class="fas fa-check-circle"></i> Tutup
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
                    <img src="assets/images/qr.png" alt="QR DuitNow" id="qrImage" 
                         onerror="this.src='data:image/svg+xml,%3Csvg xmlns=%22http://www.w3.org/2000/svg%22 width=%22300%22 height=%22300%22%3E%3Crect fill=%22%23e2e8f0%22 width=%22300%22 height=%22300%22/%3E%3Ctext x=%2250%25%22 y=%2250%25%22 font-family=%22Arial%22 font-size=%2220%22 fill=%22%232d3748%22 text-anchor=%22middle%22 dy=%22.3em%22%3EQR Code%3C/text%3E%3C/svg%3E'">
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
                                Gunakan aplikasi banking/e-wallet untuk scan kod QR di sebelah kiri
                            </div>
                        </div>
                        <div class="step">
                            <div class="step-number">2</div>
                            <div class="step-content">
                                <strong>Masukkan Jumlah</strong>
                                Bayar sebanyak <strong style="color: var(--gold);">RM<?= number_format($total_payment, 2) ?></strong>
                            </div>
                        </div>
                        <div class="step">
                            <div class="step-number">3</div>
                            <div class="step-content">
                                <strong>Upload Resit</strong>
                                Muat naik resit pembayaran di bahagian bawah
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
                                <div class="upload-text">Klik untuk upload resit</div>
                                <div class="upload-subtext">JPG, PNG atau PDF (Max 5MB)</div>
                            </div>
                            
                            <div class="file-preview" id="filePreview" style="display: none;">
                                <i class="fas fa-file-invoice"></i>
                                <div class="file-info">
                                    <span id="fileName"></span>
                                    <small id="fileSize"></small>
                                </div>
                                <button type="button" class="btn-remove" onclick="removeFile(event)">
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="upload-buttons">
                            <button type="submit" class="btn-submit-receipt" id="submitReceiptBtn" disabled>
                                <i class="fas fa-check"></i> Hantar Resit
                            </button>
                            <button type="button" class="btn-cancel" onclick="closeQRModal()">
                                <i class="fas fa-times"></i> Tutup
                            </button>
                        </div>
                    </form>
                </div>

            </div>
        </div>

    </div>
</div>

<script>
// ============================================
// PAID MONTHS DATA FROM SERVER
// ============================================
var PAID_MONTHS = <?= json_encode($paid_months_map) ?>;
var TAHUN_DAFTAR = <?= $tahun_daftar ?>;
var BULAN_DAFTAR = <?= $bulan_daftar ?>;
var BULAN_NAMES = ['Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];

// Track quick-pay state globally
var quickPayActive = false;
var quickPayType = null;

// ============================================
// CORE: Is (year, monthNum) "covered"?
// Covered = paid in DB  OR  currently checked in UI
// ============================================
function isMonthCovered(year, monthNum) {
    var bulanNama = BULAN_NAMES[monthNum - 1];
    var yearPaid = PAID_MONTHS[year] || [];
    if (yearPaid.indexOf(bulanNama) !== -1) return true;

    var cb = document.getElementById('bulan_' + year + '_' + monthNum);
    if (cb && cb.checked) return true;

    return false;
}

// ============================================
// CORE: Can user select (year, monthNum)?
// Every month from registration up to the one BEFORE this must be covered.
// ============================================
function canSelectMonth(year, monthNum) {
    var checkYear  = year;
    var checkMonth = monthNum - 1;

    while (true) {
        if (checkMonth === 0) { checkMonth = 12; checkYear--; }
        if (checkYear < TAHUN_DAFTAR) return true;
        if (checkYear === TAHUN_DAFTAR && checkMonth < BULAN_DAFTAR) return true;

        if (!isMonthCovered(checkYear, checkMonth)) return false;
        checkMonth--;
    }
}

// ============================================
// Refresh lock/unlock on every unpaid checkbox
// ============================================
function refreshAllLocks() {
    document.querySelectorAll('input[name="bulan_dipilih[]"]').forEach(function(cb) {
        var year     = parseInt(cb.getAttribute('data-year'));
        var monthNum = parseInt(cb.getAttribute('data-month-num'));
        var isPaid   = cb.getAttribute('data-paid') === '1';
        var label    = cb.nextElementSibling;

        if (isPaid) return;

        if (canSelectMonth(year, monthNum)) {
            cb.disabled = false;
            label.classList.remove('locked-sequential');
        } else {
            if (cb.checked) cb.checked = false;
            cb.disabled = true;
            label.classList.add('locked-sequential');
        }
    });
}

// ============================================
// 1. Font Size Controller
// ============================================
let currentFontSize = 1;

function changeFontSize(action) {
    if (action === 'increase' && currentFontSize < 1.5) {
        currentFontSize += 0.1;
    } else if (action === 'decrease' && currentFontSize > 0.8) {
        currentFontSize -= 0.1;
    } else if (action === 'reset') {
        currentFontSize = 1;
    }
    
    document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
    localStorage.setItem('bayarFontSize', currentFontSize);
}

window.addEventListener('DOMContentLoaded', function() {
    const savedSize = localStorage.getItem('bayarFontSize');
    if (savedSize) {
        currentFontSize = parseFloat(savedSize);
        document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
    }
    
    // Initial lock pass on page load
    refreshAllLocks();
    
    <?php if($show_barcode): ?>
    JsBarcode('#barcode', '<?= $payment_code ?>', {
        format: 'CODE128',
        width: 2,
        height: 80,
        displayValue: true,
        fontSize: 16,
        textMargin: 5
    });
    <?php endif; ?>
});

// ============================================
// 2. Toggle Sidebar
// ============================================
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
}

// ============================================
// 3. Show Year Tabs — ONLY swaps visible grid
// ============================================
function showYear(year, tabElement) {
    document.querySelectorAll('.year-content').forEach(function(c) { c.style.display = 'none'; });
    document.getElementById('year_' + year).style.display = 'grid';
    document.querySelectorAll('.year-tab').forEach(function(t) { t.classList.remove('active'); });
    if (tabElement) tabElement.classList.add('active');
}

// ============================================
// 4. Toggle Info Banner
// ============================================
function toggleInfoBanner(element) {
    element.classList.toggle('expanded');
    const icon = element.querySelector('.toggle-icon');
    if(element.classList.contains('expanded')) {
        icon.style.transform = 'rotate(180deg)';
    } else {
        icon.style.transform = 'rotate(0deg)';
    }
}

// ============================================
// 5. Toggle Quick Payment
//    ON  → auto-check N months sequentially, lock the button ON
//    OFF → uncheck everything, reset to custom
// ============================================
function toggleQuickPayment(type, button) {
    var wasActive = button.classList.contains('active');

    // Always clear all quick-pay UI first
    document.querySelectorAll('.btn-quick-payment').forEach(function(b) { b.classList.remove('active'); });

    if (wasActive) {
        // ---- TURNING OFF ----
        quickPayActive = false;
        quickPayType   = null;
        document.getElementById('payment_type').value = 'custom';

        // Uncheck every non-paid checkbox
        document.querySelectorAll('input[name="bulan_dipilih[]"]').forEach(function(cb) {
            if (cb.getAttribute('data-paid') !== '1') cb.checked = false;
        });

        refreshAllLocks();
        syncButtonUI();
    } else {
        // ---- TURNING ON ----
        quickPayActive = true;
        quickPayType   = type;
        button.classList.add('active');
        document.getElementById('payment_type').value = type;

        // Uncheck everything first, then auto-select N months in order
        document.querySelectorAll('input[name="bulan_dipilih[]"]').forEach(function(cb) {
            if (cb.getAttribute('data-paid') !== '1') cb.checked = false;
        });
        refreshAllLocks();
        autoSelectMonths(type === '6month' ? 6 : 12);
        // refreshAllLocks again so months AFTER the auto-selected ones unlock
        refreshAllLocks();
        syncButtonUI();
    }
}

// ============================================
// 6. Auto Select — checks the next N selectable months in order
//    (respects sequential: only checks a month if it's enabled)
// ============================================
function autoSelectMonths(count) {
    var selected = 0;
    var allYears = document.querySelectorAll('.year-content');

    allYears.forEach(function(yearDiv) {
        if (selected >= count) return;
        yearDiv.querySelectorAll('input[name="bulan_dipilih[]"]').forEach(function(cb) {
            if (selected >= count) return;
            if (cb.getAttribute('data-paid') === '1') return; // already paid, skip
            if (cb.disabled) return;                           // locked by sequential, skip
            cb.checked = true;
            selected++;
            // After each check, refresh locks so the NEXT month unlocks
            refreshAllLocks();
        });
    });
    return selected;
}

// ============================================
// 7. onCheckboxChange — fires when user manually checks/unchecks a month
//    • If quick-pay is active, do nothing (quick-pay controls everything)
//    • Otherwise enforce sequential then update UI
// ============================================
function onCheckboxChange(cb) {
    // If quick-pay is ON, ignore manual checkbox clicks entirely
    if (quickPayActive) {
        // Revert the click the user just did — quick-pay owns the checkboxes
        cb.checked = !cb.checked;
        return;
    }

    // Manual mode: refresh locks (unchecking a month may lock later months)
    refreshAllLocks();
    syncButtonUI();
}

// ============================================
// 8. Sync the submit button + summary to current checked state
// ============================================
function syncButtonUI() {
    var checked = document.querySelectorAll('input[name="bulan_dipilih[]"]:checked');
    var count   = checked.length;
    var total   = count * 10;

    document.getElementById('selectedMonthsCount').textContent = count;
    document.getElementById('totalAmount').textContent = 'RM' + total.toFixed(2);

    var submitBtn   = document.getElementById('submitBtn');
    var buttonAmt   = document.getElementById('buttonAmount');
    var buttonIcon  = submitBtn.querySelector('.btn-payment-icon i');
    var buttonLabel = submitBtn.querySelector('.btn-payment-label');

    if (count > 0) {
        submitBtn.disabled   = false;
        buttonIcon.className = 'fas fa-money-check-alt';
        buttonLabel.textContent = 'Bayar Sekarang';
        buttonAmt.textContent   = 'RM' + total.toFixed(2);
    } else {
        submitBtn.disabled   = true;
        buttonIcon.className = 'fas fa-lock';
        buttonLabel.textContent = quickPayActive ? 'Tiada Bulan Tersedia' : 'Pilih Bulan Untuk Bayar';
        buttonAmt.textContent   = 'RM0.00';
    }
}

// ============================================
// 9. Show Payment Method Dropdown
// ============================================
function showDropdown(type) {
    document.querySelectorAll('.dropdown-options').forEach(function(dropdown) {
        dropdown.classList.remove('show');
    });
    
    var dropdown = document.getElementById('dropdown_' + type);
    if(dropdown) {
        dropdown.classList.add('show');
    }
}

// ============================================
// 9. Close Modals
// ============================================
function closeSuccessModal() {
    if(confirm('✅ Tutup halaman ini dan kembali ke Halaman Utama?')) {
        document.getElementById('successModal').classList.remove('show');
        window.location.href = 'dashboardahli.php';
    }
}

function closeQRModal() {
    if(confirm('⚠️ Adakah anda pasti?\n\nJika anda belum upload resit, pembayaran tidak akan disahkan.')) {
        document.getElementById('qrModal').classList.remove('show');
        window.location.href = 'bayar.php';
    }
}

function closeBarcodeModal() {
    if(confirm('✅ Tutup dan kembali ke Halaman Utama?')) {
        document.getElementById('barcodeModal').classList.remove('show');
        window.location.href = 'dashboardahli.php';
    }
}

// ============================================
// 10. QR Functions
// ============================================
function downloadQRImage() {
    var qrImage = document.getElementById('qrImage');
    if(!qrImage || !qrImage.src) {
        alert('❌ Kod QR tidak dijumpai!');
        return;
    }
    var link = document.createElement('a');
    link.href = qrImage.src;
    link.download = 'QR-DuitNow-Bayaran-<?= $payment_code ?>.png';
    link.click();
    setTimeout(function() { alert('✅ Kod QR berjaya dimuat turun!'); }, 200);
}

function copyPaymentCode() {
    var code = '<?= $payment_code ?>';
    if(navigator.clipboard) {
        navigator.clipboard.writeText(code).then(function() {
            alert('✅ Kod bayaran berjaya disalin!\n\n' + code);
        }).catch(function() {
            copyToClipboardFallback(code);
        });
    } else {
        copyToClipboardFallback(code);
    }
}

function copyToClipboardFallback(text) {
    var textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.style.position = 'fixed';
    textarea.style.opacity = '0';
    document.body.appendChild(textarea);
    textarea.select();
    try {
        document.execCommand('copy');
        alert('✅ Kod bayaran berjaya disalin!\n\n' + text);
    } catch(err) {
        alert('❌ Gagal menyalin kod. Sila salin secara manual:\n\n' + text);
    }
    document.body.removeChild(textarea);
}

// ============================================
// 11. File Upload Handler
// ============================================
function handleFileSelect(event) {
    var file = event.target.files[0];
    if(!file) return;
    
    if(file.size > 5 * 1024 * 1024) {
        alert('❌ Saiz fail terlalu besar!\n\nMaksimum: 5MB\nSaiz fail anda: ' + (file.size / 1024 / 1024).toFixed(2) + 'MB');
        event.target.value = '';
        return;
    }
    
    var allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
    if(allowedTypes.indexOf(file.type) === -1) {
        alert('❌ Format fail tidak sah!\n\nHanya format JPG, PNG atau PDF dibenarkan.');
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
    if(event) { event.preventDefault(); event.stopPropagation(); }
    document.getElementById('resitFile').value = '';
    document.getElementById('uploadPlaceholder').style.display = 'block';
    document.getElementById('filePreview').style.display = 'none';
    document.getElementById('submitReceiptBtn').disabled = true;
}

// ============================================
// 12. Form Submission Validation
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    var regForm = document.getElementById('registrationForm');
    if(regForm) {
        regForm.addEventListener('submit', function(e) {
            var kaedah = document.querySelector('input[name="kaedah_bayaran"]:checked');
            if(!kaedah) { alert('❌ Sila pilih kaedah bayaran!'); e.preventDefault(); return false; }
            if(kaedah.value === 'Online Banking') {
                var bank = document.querySelector('select[name="bank_name"]');
                if(bank && !bank.value) { alert('❌ Sila pilih bank anda!'); e.preventDefault(); return false; }
            }
            if(kaedah.value === 'E-Wallet') {
                var wallet = document.querySelector('select[name="ewallet_type"]');
                if(wallet && !wallet.value) { alert('❌ Sila pilih jenis e-wallet!'); e.preventDefault(); return false; }
            }
            if(!confirm('✅ Sahkan Bayaran\n\nJumlah: RM20.00\nKaedah: ' + kaedah.value + '\n\nTeruskan dengan bayaran?')) {
                e.preventDefault(); return false;
            }
        });
    }
    
    var paymentForm = document.getElementById('paymentForm');
    if(paymentForm) {
        paymentForm.addEventListener('submit', function(e) {
            var paymentType = document.getElementById('payment_type').value;
            var kaedah = document.querySelector('input[name="kaedah_bayaran"]:checked');
            
            if(!kaedah) { alert('❌ Sila pilih kaedah bayaran!'); e.preventDefault(); return false; }
            
            if(paymentType === 'custom') {
                var selected = document.querySelectorAll('input[name="bulan_dipilih[]"]:checked:not(:disabled)').length;
                if(selected === 0) { alert('❌ Sila pilih sekurang-kurangnya satu bulan untuk bayaran!'); e.preventDefault(); return false; }
            }
            
            if(kaedah.value === 'Online Banking') {
                var bank = document.querySelector('select[name="bank_name"]');
                if(bank && !bank.value) { alert('❌ Sila pilih bank anda!'); e.preventDefault(); return false; }
            }
            if(kaedah.value === 'E-Wallet') {
                var wallet = document.querySelector('select[name="ewallet_type"]');
                if(wallet && !wallet.value) { alert('❌ Sila pilih jenis e-wallet!'); e.preventDefault(); return false; }
            }
            
            var totalAmount = document.getElementById('totalAmount').textContent;
            if(!confirm('✅ Sahkan Bayaran\n\nJumlah: ' + totalAmount + '\nKaedah: ' + kaedah.value + '\n\nTeruskan dengan bayaran?')) {
                e.preventDefault(); return false;
            }
        });
    }
    
    var uploadForm = document.getElementById('uploadForm');
    if(uploadForm) {
        uploadForm.addEventListener('submit', function(e) {
            var file = document.getElementById('resitFile').files[0];
            if(!file) { alert('❌ Sila pilih fail resit terlebih dahulu!'); e.preventDefault(); return false; }
            if(!confirm('✅ Hantar Resit Bayaran?\n\nFail: ' + file.name + '\nSaiz: ' + (file.size / 1024).toFixed(2) + ' KB\n\nResit akan dihantar untuk pengesahan admin.')) {
                e.preventDefault(); return false;
            }
            var submitBtn = document.getElementById('submitReceiptBtn');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menghantar...';
            submitBtn.disabled = true;
        });
    }
});

// ============================================
// 13. Download Barcode
// ============================================
function downloadBarcode() {
    var barcodeSvg = document.getElementById('barcode');
    if(!barcodeSvg) { alert('❌ Barcode tidak dijumpai!'); return; }
    try {
        var svgData = new XMLSerializer().serializeToString(barcodeSvg);
        var canvas = document.createElement('canvas');
        var ctx = canvas.getContext('2d');
        var img = new Image();
        img.onload = function() {
            canvas.width = img.width;
            canvas.height = img.height;
            ctx.drawImage(img, 0, 0);
            var url = canvas.toDataURL('image/png');
            var link = document.createElement('a');
            link.download = 'Barcode-Bayaran-<?= $payment_code ?>.png';
            link.href = url;
            link.click();
            setTimeout(function() { alert('✅ Barcode berjaya dimuat turun!'); }, 200);
        };
        img.onerror = function() { alert('❌ Gagal memproses barcode. Sila cuba lagi.'); };
        img.src = 'data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(svgData)));
    } catch(error) {
        console.error('Error:', error);
        alert('❌ Ralat memuat turun barcode. Sila cuba lagi.');
    }
}

// ============================================
// 14. Auto-hide alerts
// ============================================
setTimeout(function() {
    var alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        alert.style.transition = 'opacity 0.5s, transform 0.5s';
        alert.style.opacity = '0';
        alert.style.transform = 'translateY(-20px)';
        setTimeout(function() { alert.remove(); }, 500);
    });
}, 5000);

// ============================================
// 15. Confetti Effect for Success
// ============================================
<?php if($payment_success): ?>
function createConfetti() {
    var colors = ['#d4af37', '#2c5f2d', '#97be5a', '#1e3a5f'];
    for(var i = 0; i < 50; i++) {
        (function(idx) {
            setTimeout(function() {
                var confetti = document.createElement('div');
                confetti.style.position = 'fixed';
                confetti.style.width = '10px';
                confetti.style.height = '10px';
                confetti.style.background = colors[Math.floor(Math.random() * colors.length)];
                confetti.style.left = Math.random() * 100 + '%';
                confetti.style.top = '-10px';
                confetti.style.opacity = '1';
                confetti.style.animation = 'confetti-fall ' + (Math.random() * 3 + 2) + 's linear forwards';
                confetti.style.zIndex = '6000';
                document.body.appendChild(confetti);
                setTimeout(function() { confetti.remove(); }, 5000);
            }, idx * 50);
        })(i);
    }
}

var confettiStyle = document.createElement('style');
confettiStyle.textContent = '@keyframes confetti-fall { to { transform: translateY(100vh) rotate(360deg); opacity: 0; } }';
document.head.appendChild(confettiStyle);
createConfetti();
<?php endif; ?>

// ============================================
// TRANSACTION MODAL FUNCTIONS
// ============================================
function openTransactionModal() {
    var modal = document.getElementById('allTransactionsModal');
    if(modal) {
        modal.style.display = 'flex';
        modal.style.opacity = '0';
        setTimeout(function() {
            modal.style.transition = 'opacity 0.3s ease';
            modal.style.opacity = '1';
        }, 10);
        document.body.style.overflow = 'hidden';
    }
}

function closeTransactionModal() {
    var modal = document.getElementById('allTransactionsModal');
    if(modal) {
        modal.style.transition = 'opacity 0.3s ease';
        modal.style.opacity = '0';
        setTimeout(function() {
            modal.style.display = 'none';
            document.body.style.overflow = 'auto';
        }, 300);
    }
}

document.addEventListener('keydown', function(e) {
    if(e.key === 'Escape') {
        var modal = document.getElementById('allTransactionsModal');
        if(modal && modal.style.display === 'flex') { closeTransactionModal(); }
    }
});

document.addEventListener('click', function(e) {
    var modal = document.getElementById('allTransactionsModal');
    if(e.target === modal) { closeTransactionModal(); }
});

// ============================================
// SYSTEM READY
// ============================================
console.log('✅ e-Khairat Bayar Page Ready');
console.log('📍 Halaman: Buat Bayaran');
console.log('🔧 Sequential month lock + static font controller aktif');
console.log('📅 Tahun Daftar:', TAHUN_DAFTAR);
console.log('📅 Bulan Daftar:', BULAN_DAFTAR, '(' + BULAN_NAMES[BULAN_DAFTAR - 1] + ')');
console.log('🔧 Sequential month lock + static font controller aktif');
</script>

</body>
</html>