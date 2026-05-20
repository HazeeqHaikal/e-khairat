<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    header("Location: index.php");
    exit;
}

$nama_admin = htmlspecialchars($_SESSION['nama'] ?? 'Pentadbir');
$id_admin = $_SESSION['id'] ?? 'A001'; 

require_once __DIR__ . '/config.php';
$message = '';
$message_type = '';

if ($conn->connect_error) {
    die("Sambungan Gagal: " . $conn->connect_error);
}

// ============================================
// HANDLE PAYMENT VERIFICATION (QR & CASH)
// ============================================

// 1. SEMAKAN TUNAI - Auto-populate from payment code
if (isset($_POST['verify_cash'])) {
    $payment_code = trim($_POST['payment_code']);
    
    if(empty($payment_code)) {
        $message = "Sila masukkan kod bayaran!";
        $message_type = "error";
    } else {
        // Get payment details by code
        $check_stmt = $conn->prepare("SELECT b.*, u.nama, u.no_kp FROM bayaran b 
                                       JOIN users u ON b.id_ahli = u.id_user 
                                       WHERE b.payment_code = ? AND b.status = 'pending' AND b.kaedah_bayaran = 'Tunai'");
        $check_stmt->bind_param("s", $payment_code);
        $check_stmt->execute();
        $result = $check_stmt->get_result();
        
        if($result->num_rows > 0) {
            $payment_info = $result->fetch_assoc();
            
            // Check if code expired (3 days)
            $tarikh_bayaran = new DateTime($payment_info['tarikh_bayaran']);
            $now = new DateTime();
            $diff = $now->diff($tarikh_bayaran)->days;
            
            if($diff > 3) {
                $message = "Kod bayaran telah tamat tempoh! (Lebih 3 hari)";
                $message_type = "error";
            } else {
                // Approve payment
                $update_stmt = $conn->prepare("UPDATE bayaran SET status = 'berjaya' WHERE payment_code = ?");
                $update_stmt->bind_param("s", $payment_code);
                
                if($update_stmt->execute()) {
                    $message = "Bayaran tunai berjaya disahkan untuk " . $payment_info['nama'] . " - RM" . number_format($payment_info['jumlah'], 2);
                    $message_type = "success";
                    
                    // Log aktiviti
                    $aktiviti = "Semakan Bayaran Tunai";
                    $keterangan = "Admin sahkan bayaran tunai: Kod {$payment_code} - {$payment_info['nama']} - RM{$payment_info['jumlah']}";
                    $ip = $_SERVER['REMOTE_ADDR'];
                    $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
                    $log_stmt->bind_param("isss", $id_admin, $aktiviti, $keterangan, $ip);
                    $log_stmt->execute();
                } else {
                    $message = "Ralat: " . $conn->error;
                    $message_type = "error";
                }
            }
        } else {
            $message = "Kod bayaran tidak sah atau telah disahkan!";
            $message_type = "error";
        }
    }
}

// 2. SEMAKAN QR - Approve QR payment
if (isset($_POST['verify_qr'])) {
    $id_bayaran = intval($_POST['id_bayaran']);
    
    $stmt = $conn->prepare("UPDATE bayaran SET status = 'berjaya' WHERE id_bayaran = ? AND kaedah_bayaran = 'QR DuitNow'");
    $stmt->bind_param("i", $id_bayaran);
    
    if($stmt->execute()) {
        $message = "Bayaran QR berjaya disahkan!";
        $message_type = "success";
        
        // Log aktiviti
        $aktiviti = "Semakan Bayaran QR";
        $keterangan = "Admin sahkan bayaran QR: ID Bayaran {$id_bayaran}";
        $ip = $_SERVER['REMOTE_ADDR'];
        $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
        $log_stmt->bind_param("isss", $id_admin, $aktiviti, $keterangan, $ip);
        $log_stmt->execute();
    } else {
        $message = "Ralat: " . $conn->error;
        $message_type = "error";
    }
}

// 3. REJECT PAYMENT (QR or Cash)
if (isset($_POST['reject_payment'])) {
    $id_bayaran = intval($_POST['id_bayaran']);
    
    $stmt = $conn->prepare("UPDATE bayaran SET status = 'gagal' WHERE id_bayaran = ?");
    $stmt->bind_param("i", $id_bayaran);
    
    if($stmt->execute()) {
        $message = "Bayaran telah ditolak!";
        $message_type = "success";
    } else {
        $message = "Ralat: " . $conn->error;
        $message_type = "error";
    }
}

// Handle Delete Payment (KEKALKAN INI)
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $stmt = $conn->prepare("DELETE FROM bayaran WHERE id_bayaran = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $message = "Bayaran berjaya dipadam!";
        $message_type = "success";
    } else {
        $message = "Ralat: " . $conn->error;
        $message_type = "error";
    }
}
// Filters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';
$bulan_filter = isset($_GET['bulan']) ? $_GET['bulan'] : '';
$tahun_filter = isset($_GET['tahun']) ? $_GET['tahun'] : '';

// PENTING: Hanya paparkan data jika sekurang-kurangnya satu filter dipilih
if (!empty($status_filter) || !empty($bulan_filter) || !empty($tahun_filter)) {
    $query = "SELECT b.*, u.nama, u.no_kp 
              FROM bayaran b
              JOIN users u ON b.id_ahli = u.id_user
              WHERE 1=1";

    if (!empty($search)) {
        $query .= " AND (u.nama LIKE '%$search%' OR u.no_kp LIKE '%$search%')";
    }

    if (!empty($status_filter)) {
        $query .= " AND b.status = '$status_filter'";
    }

    if (!empty($bulan_filter)) {
        $query .= " AND b.bulan_dipilih = '$bulan_filter'";
    }

    if (!empty($tahun_filter)) {
        $query .= " AND b.tahun = '$tahun_filter'";
    }

    $query .= " ORDER BY b.tarikh_bayaran DESC";
    $result = $conn->query($query);
} else {
    // Jika tiada filter dipilih, buat result kosong
    $result = null;
}

// Statistics
$total_bayaran = $conn->query("SELECT COUNT(*) as total FROM bayaran")->fetch_assoc()['total'];
$bayaran_berjaya = $conn->query("SELECT COUNT(*) as total FROM bayaran WHERE status='berjaya'")->fetch_assoc()['total'];
$bayaran_pending = $conn->query("SELECT COUNT(*) as total FROM bayaran WHERE status='pending'")->fetch_assoc()['total'];
$total_kutipan = $conn->query("SELECT SUM(jumlah) as total FROM bayaran WHERE status='berjaya'")->fetch_assoc()['total'] ?? 0;

// TAMBAH INI: Count pending QR for notification
$pending_qr_count = $conn->query("SELECT COUNT(*) as total FROM bayaran WHERE status='pending' AND kaedah_bayaran='QR DuitNow'")->fetch_assoc()['total'];
$pending_cash_count = $conn->query("SELECT COUNT(*) as total FROM bayaran WHERE status='pending' AND kaedah_bayaran='Tunai'")->fetch_assoc()['total'];
$total_pending_verification = $pending_qr_count + $pending_cash_count;

// Get all members for dropdown
$members = $conn->query("SELECT id_user, nama, no_kp FROM users WHERE role='ahli' ORDER BY nama");

$current_page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Urus Bayaran - e-Khairat Masjid Shuhada</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Scheherazade+New:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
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
            --info: #3b82f6;
            --text-dark: #2d3748;
            --text-light: #718096;
            --sidebar-width: 280px;
            --font-size-multiplier: 1;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background-image: url('assets/images/corak.png');
            background-size: cover;
            background-attachment: fixed;
            background-position: center;
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            position: relative;
            overflow-x: hidden;
            font-size: calc(16px * var(--font-size-multiplier));
            transition: font-size 0.3s ease;
        }

        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.96);
            z-index: 0;
        }

        /* ============================================ */
        /* ENHANCED FONT CONTROLLER - SAMA SEPERTI MANAGE MEMBERS */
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
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0% { box-shadow: 0 10px 35px rgba(0,0,0,0.25); }
            50% { box-shadow: 0 10px 35px rgba(212,175,55,0.5); }
            100% { box-shadow: 0 10px 35px rgba(0,0,0,0.25); }
        }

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
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }

        .font-controller-btn:hover {
            transform: scale(1.15);
            background: linear-gradient(135deg, #f4d03f, var(--gold));
            box-shadow: 0 8px 20px rgba(212,175,55,0.6);
        }

        .font-controller-btn:active {
            transform: scale(0.95);
        }

        .font-controller-btn:nth-child(3) {
            background: linear-gradient(135deg, var(--secondary), #97be5a);
            color: var(--white);
            border: 3px solid var(--white);
        }

        .font-controller-btn:nth-child(3):hover {
            background: linear-gradient(135deg, #86ae4a, var(--secondary));
        }

        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary) 0%, var(--blue) 100%);
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            z-index: 1000;
            display: flex;
            flex-direction: column;
            box-shadow: 4px 0 20px rgba(0,0,0,0.15);
            overflow-y: auto;
        }

        .sidebar::-webkit-scrollbar {
            width: 6px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: rgba(0,0,0,0.1);
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(255,255,255,0.3);
            border-radius: 10px;
        }

        .sidebar-header {
            padding: 30px 20px;
            background: rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 15px;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }

        .sidebar-header img {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            border: 3px solid var(--gold);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
        }

        .sidebar-header h2 {
            font-size: calc(1.3rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--white);
        }

        .user-profile {
            padding: 25px 20px;
            background: rgba(255,255,255,0.1);
            backdrop-filter: blur(10px);
            margin: 20px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            gap: 15px;
            border: 1px solid rgba(255,255,255,0.15);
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
            color: var(--text-dark);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
        }

        .user-info {
            flex: 1;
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
        }

        .nav-menu {
            list-style: none;
            padding: 10px 15px;
            flex-grow: 1;
        }

        .nav-item {
            margin-bottom: 5px;
            position: relative;
        }

        .nav-item a {
            display: flex;
            align-items: center;
            padding: 14px 18px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-weight: 500;
            border-radius: 12px;
            gap: 12px;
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
            color: var(--dark);
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.3);
        }

        .sidebar-footer {
            padding: 20px;
            border-top: 1px solid rgba(255,255,255,0.1);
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
            font-size: calc(0.95rem * var(--font-size-multiplier));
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
            padding: 50px 60px 60px 60px;
            width: calc(100% - var(--sidebar-width));
            position: relative;
            z-index: 1;
            max-width: calc(100vw - var(--sidebar-width));
        }

        .main-header {
            margin-bottom: 40px;
            animation: fadeInDown 0.6s ease-out;
        }

        @keyframes fadeInDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes pulseBadge {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.2); }
        }
        
        .bismillah {
            font-family: 'Scheherazade New', serif;
            font-size: calc(1.8rem * var(--font-size-multiplier));
            color: var(--gold);
            margin-bottom: 10px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
        }

        .main-header h1 {
            font-size: calc(2.5rem * var(--font-size-multiplier));
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 8px;
        }

        .main-header p {
            color: var(--text-dark);
            font-size: calc(1.05rem * var(--font-size-multiplier));
            font-weight: 500;
        }

        .alert {
            padding: 20px 25px;
            border-radius: 16px;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: slideDown 0.3s ease;
            box-shadow: 0 4px 16px rgba(0,0,0,0.1);
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert.success {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            border-left: 4px solid var(--success);
        }

        .alert.error {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            border-left: 4px solid var(--danger);
        }

        .alert i {
            font-size: calc(1.5rem * var(--font-size-multiplier));
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
            animation: fadeIn 0.6s ease-out 0.2s both;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            padding: 30px 25px;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            display: flex;
            align-items: center;
            gap: 20px;
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
            border: 2px solid rgba(226, 232, 240, 0.8);
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
        }

        .stat-card.primary::before { background: linear-gradient(90deg, #2c5f2d, #4caf50); }
        .stat-card.success::before { background: linear-gradient(90deg, #10b981, #34d399); }
        .stat-card.warning::before { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
        .stat-card.gold::before { background: linear-gradient(90deg, #d4af37, #f4d03f); }

        .stat-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 12px 32px rgba(0,0,0,0.15);
        }

        .stat-icon {
            width: 70px;
            height: 70px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: calc(2rem * var(--font-size-multiplier));
            color: white;
        }

        .stat-card.primary .stat-icon {
            background: linear-gradient(135deg, #2c5f2d, #4caf50);
        }

        .stat-card.success .stat-icon {
            background: linear-gradient(135deg, #10b981, #34d399);
        }

        .stat-card.warning .stat-icon {
            background: linear-gradient(135deg, #f59e0b, #fbbf24);
        }

        .stat-card.gold .stat-icon {
            background: linear-gradient(135deg, #d4af37, #f4d03f);
        }

        .stat-content h3 {
            font-size: calc(0.9rem * var(--font-size-multiplier));
            color: #4b5563;
            margin-bottom: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-content p {
            font-size: calc(2rem * var(--font-size-multiplier));
            font-weight: 800;
            color: #1f2937;
            line-height: 1;
        }

        .control-bar {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            padding: 30px;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            margin-bottom: 30px;
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            align-items: center;
            border: 2px solid rgba(226, 232, 240, 0.8);
        }

        .search-box {
            flex: 1;
            min-width: 250px;
            position: relative;
        }

        .search-box input {
            width: 100%;
            padding: 14px 50px 14px 50px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            transition: all 0.3s;
            font-family: 'Poppins', sans-serif;
        }

        .search-box input:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .search-box i {
            position: absolute;
            left: 18px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
            font-size: calc(1.1rem * var(--font-size-multiplier));
        }

        .filter-select {
            padding: 14px 20px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            cursor: pointer;
            transition: all 0.3s;
            font-family: 'Poppins', sans-serif;
            background: white;
            min-width: 150px;
        }

        .filter-select:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .btn {
            padding: 14px 28px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-family: 'Poppins', sans-serif;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--blue));
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(44, 95, 45, 0.3);
        }

        .btn-success {
            background: linear-gradient(135deg, var(--success), #34d399);
            color: white;
        }

        .btn-danger {
            background: linear-gradient(135deg, var(--danger), #f87171);
            color: white;
        }

        .btn-warning {
            background: linear-gradient(135deg, var(--warning), #fbbf24);
            color: white;
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: calc(0.85rem * var(--font-size-multiplier));
        }

        .table-container {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            overflow: hidden;
            border: 2px solid rgba(226, 232, 240, 0.8);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead {
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            color: white;
        }

        thead th {
            padding: 20px 18px;
            text-align: left;
            font-weight: 700;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tbody tr {
            border-bottom: 1px solid #e2e8f0;
            transition: all 0.3s;
        }

        tbody tr:hover {
            background: rgba(44, 95, 45, 0.05);
        }

        tbody td {
            padding: 18px;
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        .status-badge {
            padding: 6px 14px;
            border-radius: 25px;
            font-size: calc(0.85rem * var(--font-size-multiplier));
            font-weight: 600;
            display: inline-block;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-badge.berjaya {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            color: #065f46;
        }

        .status-badge.pending {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
        }

        .status-badge.menunggu {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
        }

        .status-badge.gagal {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            color: #991b1b;
        }

        .modal {
            display: none !important;
            position: fixed !important;
            top: 0 !important;
            left: 0 !important;
            width: 100% !important;
            height: 100% !important;
            background: rgba(0,0,0,0.7) !important;
            backdrop-filter: blur(5px);
            z-index: 99999 !important;
            justify-content: center !important;
            align-items: center !important;
            animation: fadeIn 0.3s;
        }

        .modal.show {
            display: flex !important;
        }

        .modal-content {
            background: white;
            padding: 40px;
            border-radius: 20px;
            max-width: 650px;
            width: 90%;
            max-height: 90vh;
            overflow-y: auto;
            animation: slideUp 0.3s;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }

        .modal-content::-webkit-scrollbar {
            width: 8px;
        }

        .modal-content::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        .modal-content::-webkit-scrollbar-thumb {
            background: var(--gold);
            border-radius: 10px;
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(50px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid var(--gold);
        }

        .modal-header h2 {
            color: var(--primary);
            font-size: calc(1.8rem * var(--font-size-multiplier));
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .close-modal {
            background: rgba(239, 68, 68, 0.1);
            border: 2px solid rgba(239, 68, 68, 0.3);
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: calc(1.5rem * var(--font-size-multiplier));
            cursor: pointer;
            color: var(--danger);
            transition: all 0.3s;
        }

        .close-modal:hover {
            background: var(--danger);
            color: white;
            transform: rotate(90deg);
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 10px;
            font-weight: 600;
            color: var(--text-dark);
            font-size: calc(0.95rem * var(--font-size-multiplier));
        }

        .form-group label span {
            color: var(--danger);
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 14px 18px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            transition: all 0.3s;
            font-family: 'Poppins', sans-serif;
        }

        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 25px;
            border-top: 2px solid #e2e8f0;
        }

        /* Mobile Menu */
        .menu-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1100;
            background: var(--primary);
            color: var(--white);
            padding: 12px 16px;
            border-radius: 10px;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
            border: none;
            font-size: calc(1.2rem * var(--font-size-multiplier));
        }

        .sidebar-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            z-index: 999;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .sidebar-overlay.active {
            opacity: 1;
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .main-content {
                padding: 40px 40px 50px 40px;
            }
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

            .menu-toggle {
                display: block;
            }

            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }

            .sidebar-overlay {
                display: block;
            }
            
            .main-content {
                margin-left: 0;
                padding: 25px 20px 30px 20px;
                width: 100%;
            }

            .control-bar {
                flex-direction: column;
                padding: 20px;
            }

            .search-box {
                width: 100%;
                min-width: auto;
            }

            .filter-select {
                width: 100%;
            }

            table {
                font-size: calc(0.8rem * var(--font-size-multiplier));
            }

            thead th,
            tbody td {
                padding: 12px 10px;
            }

            .modal-content {
                padding: 25px 20px;
                width: 95%;
            }
        }
    </style>
</head>
<body>

<?php require 'sidebar_admin.php'; ?>

<div class="main-content">
    <div class="main-header">
        <div class="bismillah">بسم الله الرحمن الرحيم</div>
        <h1><i class="fas fa-money-check-alt"></i> Urus Bayaran</h1>
        <p>Pengurusan Bayaran Yuran Ahli e-Khairat</p>
    </div>

    <?php if ($message): ?>
        <div class="alert <?= $message_type ?>" style="display: flex; align-items: center; gap: 15px; padding: 25px 30px; border-radius: 16px; font-size: 1.05rem; font-weight: 600; box-shadow: 0 6px 20px rgba(0,0,0,0.15);">
            <?php if ($message_type == 'success'): ?>
                <div style="width: 60px; height: 60px; background: linear-gradient(135deg, #10b981, #34d399); border-radius: 50%; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.4);">
                    <i class="fas fa-check-circle" style="font-size: 2rem; color: white;"></i>
                </div>
                <div style="flex: 1;">
                    <div style="font-size: 1.3rem; margin-bottom: 5px; color: #065f46;">✅ BAYARAN BERJAYA!</div>
                    <div style="color: #047857;"><?= $message ?></div>
                </div>
            <?php else: ?>
                <div style="width: 60px; height: 60px; background: linear-gradient(135deg, #ef4444, #f87171); border-radius: 50%; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);">
                    <i class="fas fa-times-circle" style="font-size: 2rem; color: white;"></i>
                </div>
                <div style="flex: 1;">
                    <div style="font-size: 1.3rem; margin-bottom: 5px; color: #991b1b;">❌ BAYARAN TIDAK BERJAYA!</div>
                    <div style="color: #b91c1c;"><?= $message ?></div>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-card primary">
            <div class="stat-icon">
                <i class="fas fa-file-invoice-dollar"></i>
            </div>
            <div class="stat-content">
                <h3>Jumlah Bayaran</h3>
                <p><?= number_format($total_bayaran) ?></p>
            </div>
        </div>

        <div class="stat-card success">
            <div class="stat-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-content">
                <h3>Berjaya</h3>
                <p><?= number_format($bayaran_berjaya) ?></p>
            </div>
        </div>

        <div class="stat-card warning">
            <div class="stat-icon">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-content">
                <h3>Menunggu</h3>
                <p><?= number_format($bayaran_pending) ?></p>
            </div>
        </div>

        <div class="stat-card gold">
            <div class="stat-icon">
                <i class="fas fa-wallet"></i>
            </div>
            <div class="stat-content">
                <h3>Total Kutipan</h3>
                <p>RM<?= number_format($total_kutipan, 2) ?></p>
            </div>
        </div>
    </div>

    <div class="control-bar">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <form method="GET" style="display: contents;">
                <input type="text" name="search" placeholder="Cari nama atau No. KP..." value="<?= htmlspecialchars($search) ?>" onchange="this.form.submit()">
            </form>
        </div>

        <form method="GET" style="display: contents;">
            <?php if (!empty($search)): ?>
                <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
            <?php endif; ?>
            <select name="status" class="filter-select" onchange="this.form.submit()">
                <option value="">-- Pilih Status --</option>
                <option value="berjaya" <?= $status_filter == 'berjaya' ? 'selected' : '' ?>>✅ Berjaya</option>
                <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>⏳ Menunggu</option>
                <option value="gagal" <?= $status_filter == 'gagal' ? 'selected' : '' ?>>❌ Gagal</option>
            </select>
        </form>

        <form method="GET" style="display: contents;">
            <?php if (!empty($search)): ?>
                <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
            <?php endif; ?>
            <?php if (!empty($status_filter)): ?>
                <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
            <?php endif; ?>
            <select name="bulan" class="filter-select" onchange="this.form.submit()">
                <option value="">-- Pilih Bulan --</option>
                <?php
                $bulan_list = ['Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
                foreach($bulan_list as $b) {
                    $selected = ($bulan_filter == $b) ? 'selected' : '';
                    echo "<option value='$b' $selected>$b</option>";
                }
                ?>
            </select>
        </form>

        <form method="GET" style="display: contents;">
            <?php if (!empty($search)): ?>
                <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
            <?php endif; ?>
            <?php if (!empty($status_filter)): ?>
                <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
            <?php endif; ?>
            <?php if (!empty($bulan_filter)): ?>
                <input type="hidden" name="bulan" value="<?= htmlspecialchars($bulan_filter) ?>">
            <?php endif; ?>
            <select name="tahun" class="filter-select" onchange="this.form.submit()">
                <option value="">-- Pilih Tahun --</option>
                <option value="2025" <?= $tahun_filter == '2025' ? 'selected' : '' ?>>2025</option>
                <option value="2026" <?= $tahun_filter == '2026' ? 'selected' : '' ?>>2026</option>
                <option value="2027" <?= $tahun_filter == '2027' ? 'selected' : '' ?>>2027</option>
                <option value="2028" <?= $tahun_filter == '2028' ? 'selected' : '' ?>>2028</option>
            </select>
        </form>

        <button type="button" class="btn btn-primary" 
                style="background: linear-gradient(135deg, #f59e0b, #fbbf24); cursor: pointer;"
                onclick="
                    event.preventDefault();
                    event.stopPropagation();
                    var modal = document.getElementById('verifyCashModal');
                    if(modal) {
                        modal.classList.add('show');
                        modal.style.display = 'flex';
                        modal.style.zIndex = '99999';
                        document.body.style.overflow = 'hidden';
                    }
                ">
            <i class="fas fa-money-bill-wave"></i> Semakan Tunai
            <?php if($pending_cash_count > 0): ?>
            <span style="background: #ef4444; padding: 4px 10px; border-radius: 50%; margin-left: 8px; font-weight: 900;">
                <?= $pending_cash_count ?>
            </span>
            <?php endif; ?>
        </button>

        <button type="button" class="btn btn-success" 
                style="margin-left: 12px; cursor: pointer;"
                onclick="
                    event.preventDefault();
                    event.stopPropagation();
                    var modal = document.getElementById('verifyQRModal');
                    if(modal) {
                        modal.classList.add('show');
                        modal.style.display = 'flex';
                        modal.style.zIndex = '99999';
                        document.body.style.overflow = 'hidden';
                    }
                ">
            <i class="fas fa-qrcode"></i> Semakan QR
            <?php if($pending_qr_count > 0): ?>
            <span style="background: #ef4444; padding: 4px 10px; border-radius: 50%; margin-left: 8px; font-weight: 900;">
                <?= $pending_qr_count ?>
            </span>
            <?php endif; ?>
        </button>
    </div>

    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Bil</th>
                    <th>Nama Ahli</th>
                    <th>No. K/P</th>
                    <th>Bulan</th>
                    <th>Tahun</th>
                    <th>Jumlah (RM)</th>
                    <th>Kaedah</th>
                    <th>No. Rujukan</th>
                    <th>Status</th>
                    <th>Tarikh</th>
                    <th>Tindakan</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $bil = 1;
                if (empty($status_filter) && empty($bulan_filter) && empty($tahun_filter)):
                ?>
                    <tr>
                        <td colspan="11" style="text-align: center; padding: 80px 20px;">
                            <i class="fas fa-filter" style="font-size: 5rem; color: var(--gold); display: block; margin-bottom: 25px; opacity: 0.5;"></i>
                            <h3 style="color: var(--primary); font-size: 1.5rem; margin-bottom: 15px; font-weight: 700;">Sila Pilih Kriteria Carian</h3>
                            <p style="color: var(--text-light); font-size: 1.1rem; margin-bottom: 20px;">
                                Untuk memaparkan senarai bayaran, sila pilih sekurang-kurangnya satu filter:
                            </p>
                            <div style="display: flex; gap: 15px; justify-content: center; margin-top: 30px; flex-wrap: wrap;">
                                <div style="padding: 15px 25px; background: linear-gradient(135deg, #d1fae5, #a7f3d0); border-radius: 12px; border-left: 4px solid var(--success);">
                                    <i class="fas fa-check-circle" style="color: #065f46; margin-right: 8px;"></i>
                                    <strong style="color: #065f46;">Status Bayaran</strong>
                                </div>
                                <div style="padding: 15px 25px; background: linear-gradient(135deg, #dbeafe, #bfdbfe); border-radius: 12px; border-left: 4px solid var(--info);">
                                    <i class="fas fa-calendar-alt" style="color: #1e40af; margin-right: 8px;"></i>
                                    <strong style="color: #1e40af;">Bulan</strong>
                                </div>
                                <div style="padding: 15px 25px; background: linear-gradient(135deg, #fef3c7, #fde68a); border-radius: 12px; border-left: 4px solid var(--warning);">
                                    <i class="fas fa-calendar" style="color: #92400e; margin-right: 8px;"></i>
                                    <strong style="color: #92400e;">Tahun</strong>
                                </div>
                            </div>
                        </td>
                    </tr>
                <?php
                elseif ($result && $result->num_rows > 0):
                    while($row = $result->fetch_assoc()): 
                ?>
                    <tr>
                        <td><strong><?= $bil++ ?></strong></td>
                        <td><strong><?= htmlspecialchars($row['nama']) ?></strong></td>
                        <td><?= htmlspecialchars($row['no_kp']) ?></td>
                        <td><?= htmlspecialchars($row['bulan_dipilih']) ?></td>
                        <td><?= htmlspecialchars($row['tahun']) ?></td>
                        <td><strong>RM <?= number_format($row['jumlah'], 2) ?></strong></td>
                        <td><?= htmlspecialchars($row['kaedah_bayaran'] ?? '-') ?></td>
                        <td><?= htmlspecialchars($row['no_rujukan'] ?? '-') ?></td>
                        <td>
                            <span class="status-badge <?= $row['status'] ?>">
                                <?php 
                                if ($row['status'] == 'berjaya') echo 'Berjaya';
                                elseif ($row['status'] == 'pending') echo 'Menunggu';
                                else echo 'Gagal';
                                ?>
                            </span>
                        </td>
                        <td><?= date('d/m/Y H:i', strtotime($row['tarikh_bayaran'])) ?></td>
                        <td>
                            <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?= $row['id_bayaran'] ?>)">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                    </tr>
                <?php 
                    endwhile;
                else:
                ?>
                    <tr>
                        <td colspan="11" style="text-align: center; padding: 60px 20px;">
                            <i class="fas fa-file-invoice" style="font-size: 4rem; color: #cbd5e0; display: block; margin-bottom: 20px; opacity: 0.3;"></i>
                            <p style="color: #718096; font-size: 1.1rem; font-weight: 500;">
                                Tiada rekod bayaran dijumpai untuk kriteria yang dipilih
                            </p>
                            <?php if (!empty($search)): ?>
                                <p style="color: #a0aec0; margin-top: 10px;">
                                    Tiada hasil untuk carian: <strong>"<?= htmlspecialchars($search) ?>"</strong>
                                </p>
                            <?php endif; ?>
                            <p style="color: #a0aec0; margin-top: 10px;">Cuba ubah kriteria carian anda</p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL 1: SEMAKAN BAYARAN TUNAI -->
<!-- ============================================ -->
<div id="verifyCashModal" class="modal">
    <div class="modal-content" style="max-width: 700px;">
        <div class="modal-header">
            <h2><i class="fas fa-money-bill-wave"></i> Semakan Bayaran Tunai</h2>
            <button class="close-modal" onclick="closeModal('verifyCashModal')">&times;</button>
        </div>

        <form method="POST" id="cashVerifyForm">
            <div class="form-group">
                <label>Masukkan Kod Bayaran <span>*</span></label>
                <input type="text" name="payment_code" id="cashPaymentCode" 
                       placeholder="Contoh: PAY12345..." 
                       required 
                       style="text-transform: uppercase; font-family: 'Courier New', monospace; font-weight: 700; font-size: 1.2rem;">
            </div>

            <div id="cashPaymentInfo" style="display: none; background: linear-gradient(135deg, rgba(16,185,129,0.1), rgba(16,185,129,0.05)); padding: 25px; border-radius: 16px; border: 2px solid var(--success); margin: 25px 0;">
                <h4 style="color: var(--success); margin-bottom: 20px; font-size: 1.3rem;">
                    <i class="fas fa-check-circle"></i> Maklumat Bayaran
                </h4>
                
                <div style="display: grid; gap: 15px;">
                    <div style="display: flex; justify-content: space-between; padding: 12px; background: white; border-radius: 10px;">
                        <strong>Nama Ahli:</strong>
                        <span id="cashNamaAhli">-</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding: 12px; background: white; border-radius: 10px;">
                        <strong>No. K/P:</strong>
                        <span id="cashNoKP">-</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding: 12px; background: white; border-radius: 10px;">
                        <strong>Bulan Dipilih:</strong>
                        <span id="cashBulan">-</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding: 12px; background: white; border-radius: 10px;">
                        <strong>Jumlah Bayaran:</strong>
                        <span id="cashJumlah" style="font-size: 1.5rem; font-weight: 900; color: var(--gold);">-</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding: 12px; background: white; border-radius: 10px;">
                        <strong>Tarikh Bayaran:</strong>
                        <span id="cashTarikh">-</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding: 12px; background: white; border-radius: 10px;">
                        <strong>Status:</strong>
                        <span id="cashStatus">-</span>
                    </div>
                </div>
            </div>

            <div class="form-actions">
                <button type="button" class="btn btn-danger" onclick="closeModal('verifyCashModal')">
                    <i class="fas fa-times"></i> Tutup
                </button>
                <button type="button" class="btn btn-primary" onclick="verifyCashCode()">
                    <i class="fas fa-search"></i> Semak Kod
                </button>
                <button type="submit" name="verify_cash" class="btn btn-success" id="approveCashBtn" style="display: none;">
                    <i class="fas fa-check"></i> Sahkan Bayaran
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL 2: SEMAKAN BAYARAN QR -->
<!-- ============================================ -->
<div id="verifyQRModal" class="modal">
    <div class="modal-content" style="max-width: 1200px;">
        <div class="modal-header">
            <h2><i class="fas fa-qrcode"></i> Semakan Bayaran QR DuitNow</h2>
            <button class="close-modal" onclick="closeModal('verifyQRModal')">&times;</button>
        </div>

        <div class="modal-body" style="max-height: 70vh; overflow-y: auto;">
            <?php
            $qr_query = $conn->query("SELECT b.*, u.nama, u.no_kp 
                                       FROM bayaran b 
                                       JOIN users u ON b.id_ahli = u.id_user 
                                       WHERE b.status = 'pending' AND b.kaedah_bayaran = 'QR DuitNow' 
                                       ORDER BY b.tarikh_bayaran DESC");
            
            if($qr_query && $qr_query->num_rows > 0):
            ?>
            
            <div style="display: grid; gap: 25px;">
                <?php while($qr = $qr_query->fetch_assoc()): ?>
                
                <div style="border: 3px solid var(--gold); border-radius: 20px; padding: 30px; background: linear-gradient(135deg, rgba(255,255,255,0.98), rgba(248,249,250,0.98)); box-shadow: 0 8px 24px rgba(0,0,0,0.1);">
                    
                    <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 25px; padding-bottom: 20px; border-bottom: 2px solid var(--gold);">
                        <div>
                            <h3 style="color: var(--primary); font-size: 1.4rem; margin-bottom: 8px;">
                                <i class="fas fa-user"></i> <?= htmlspecialchars($qr['nama']) ?>
                            </h3>
                            <div style="color: #718096; font-size: 0.9rem;">
                                <i class="fas fa-id-card"></i> <?= htmlspecialchars($qr['no_kp']) ?>
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <div style="font-size: 2rem; font-weight: 900; color: var(--gold); margin-bottom: 5px;">
                                RM<?= number_format($qr['jumlah'], 2) ?>
                            </div>
                            <div style="font-size: 0.85rem; color: #718096;">
                                <i class="fas fa-calendar"></i> <?= date('d/m/Y h:i A', strtotime($qr['tarikh_bayaran'])) ?>
                            </div>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: 1.2fr 1fr; gap: 30px;">
                        
                        <div>
                            <h4 style="color: var(--primary); margin-bottom: 15px; font-size: 1.1rem;">
                                <i class="fas fa-file-invoice"></i> Butiran Bayaran
                            </h4>
                            
                            <div style="display: grid; gap: 12px;">
                                <div style="background: white; padding: 15px; border-radius: 10px; border-left: 4px solid var(--gold);">
                                    <div style="font-size: 0.8rem; color: #718096; margin-bottom: 5px;">Bulan Dipilih:</div>
                                    <div style="font-weight: 700; color: var(--primary); font-size: 1.05rem;">
                                        <?= htmlspecialchars($qr['bulan_dipilih']) ?> <?= $qr['tahun'] ?>
                                    </div>
                                </div>
                                
                                <div style="background: white; padding: 15px; border-radius: 10px; border-left: 4px solid var(--blue);">
                                    <div style="font-size: 0.8rem; color: #718096; margin-bottom: 5px;">Kod Bayaran:</div>
                                    <div style="font-weight: 700; font-family: 'Courier New', monospace; color: var(--blue); font-size: 1.05rem;">
                                        <?= htmlspecialchars($qr['payment_code']) ?>
                                    </div>
                                </div>
                                
                                <?php if(!empty($qr['uploaded_at'])): ?>
                                <div style="background: white; padding: 15px; border-radius: 10px; border-left: 4px solid var(--success);">
                                    <div style="font-size: 0.8rem; color: #718096; margin-bottom: 5px;">Resit Diupload:</div>
                                    <div style="font-weight: 600; color: var(--success);">
                                        <i class="fas fa-check-circle"></i> <?= date('d/m/Y h:i A', strtotime($qr['uploaded_at'])) ?>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <h4 style="color: var(--primary); margin-bottom: 15px; font-size: 1.1rem;">
                                <i class="fas fa-receipt"></i> Resit Pembayaran
                            </h4>
                            
                            <?php if(!empty($qr['resit']) && file_exists($qr['resit'])): ?>
                            <div style="background: white; padding: 15px; border-radius: 12px; border: 2px solid var(--gold); text-align: center;">
                                <?php 
                                $ext = strtolower(pathinfo($qr['resit'], PATHINFO_EXTENSION));
                                if(in_array($ext, ['jpg', 'jpeg', 'png', 'gif'])):
                                ?>
                                <img src="<?= htmlspecialchars($qr['resit']) ?>" 
                                     style="max-width: 100%; max-height: 300px; border-radius: 8px; cursor: pointer;" 
                                     onclick="window.open('<?= htmlspecialchars($qr['resit']) ?>', '_blank')">
                                <div style="margin-top: 10px;">
                                    <a href="<?= htmlspecialchars($qr['resit']) ?>" target="_blank" 
                                       style="color: var(--primary); text-decoration: none; font-weight: 600;">
                                        <i class="fas fa-external-link-alt"></i> Lihat Penuh
                                    </a>
                                </div>
                                <?php elseif($ext == 'pdf'): ?>
                                <div style="padding: 40px; background: rgba(239,68,68,0.1); border-radius: 10px;">
                                    <i class="fas fa-file-pdf" style="font-size: 4rem; color: #ef4444; margin-bottom: 15px; display: block;"></i>
                                    <a href="<?= htmlspecialchars($qr['resit']) ?>" target="_blank" 
                                       style="color: var(--primary); text-decoration: none; font-weight: 700; font-size: 1.1rem;">
                                        <i class="fas fa-download"></i> Muat Turun PDF
                                    </a>
                                </div>
                                <?php endif; ?>
                            </div>
                            <?php else: ?>
                            <div style="background: rgba(239,68,68,0.1); padding: 30px; border-radius: 12px; text-align: center; border: 2px dashed #ef4444;">
                                <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: #ef4444; margin-bottom: 15px; display: block;"></i>
                                <div style="color: #ef4444; font-weight: 600;">Tiada resit diupload</div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div style="display: flex; gap: 15px; justify-content: flex-end; margin-top: 25px; padding-top: 20px; border-top: 2px solid #e2e8f0;">
                        <form method="POST" style="display: inline;" onsubmit="return confirm('❌ Adakah anda pasti mahu TOLAK bayaran ini?')">
                            <input type="hidden" name="id_bayaran" value="<?= $qr['id_bayaran'] ?>">
                            <button type="submit" name="reject_payment" class="btn btn-danger">
                                <i class="fas fa-times"></i> Tolak
                            </button>
                        </form>
                        
                        <form method="POST" style="display: inline;" onsubmit="return confirm('✅ Sahkan bayaran sebanyak RM<?= number_format($qr['jumlah'], 2) ?> untuk <?= htmlspecialchars($qr['nama']) ?>?')">
                            <input type="hidden" name="id_bayaran" value="<?= $qr['id_bayaran'] ?>">
                            <button type="submit" name="verify_qr" class="btn btn-success" style="padding: 14px 35px;">
                                <i class="fas fa-check-circle"></i> Sahkan Bayaran
                            </button>
                        </form>
                    </div>

                </div>
                
                <?php endwhile; ?>
            </div>

            <?php else: ?>
            
            <div style="text-align: center; padding: 80px 20px;">
                <div style="width: 120px; height: 120px; background: rgba(16,185,129,0.1); border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 25px;">
                    <i class="fas fa-check-circle" style="font-size: 4rem; color: var(--success);"></i>
                </div>
                <h3 style="color: var(--success); font-size: 1.5rem; margin-bottom: 12px;">
                    Semua Bayaran Telah Disahkan!
                </h3>
                <p style="color: #718096; font-size: 1.05rem;">
                    Tiada bayaran QR yang menunggu pengesahan pada masa ini.
                </p>
            </div>

            <?php endif; ?>
        </div>

        <div style="padding: 20px 40px; background: #f8f9fa; border-top: 2px solid #e2e8f0; text-align: center;">
            <button type="button" class="btn btn-primary" onclick="closeModal('verifyQRModal')">
                <i class="fas fa-times"></i> Tutup
            </button>
        </div>
    </div>
</div>

<script>
// ============================================
// ENHANCED FONT SIZE CONTROLLER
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
  localStorage.setItem('adminFontSize', currentFontSize);
  
  // Update percentage display
  updateFontSizeDisplay();
}

function updateFontSizeDisplay() {
  const percentage = Math.round(currentFontSize * 100);
  const displayElement = document.getElementById('fontSizeDisplay');
  if (displayElement) {
    displayElement.textContent = percentage;
  }
}

// Load saved font size on page load
window.addEventListener('DOMContentLoaded', function() {
  const savedSize = localStorage.getItem('adminFontSize');
  if (savedSize) {
    currentFontSize = parseFloat(savedSize);
    document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
  }
  updateFontSizeDisplay();
});

function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    
    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
}

function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (!modal) return;
    
    modal.classList.add('show');
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (!modal) return;
    
    modal.classList.remove('show');
    modal.style.display = 'none';
    document.body.style.overflow = 'auto';
}

function confirmDelete(id) {
    if (confirm('⚠️ AMARAN!\n\nAdakah anda pasti mahu memadam rekod bayaran ini?\n\nTindakan ini tidak boleh dibatalkan!')) {
        window.location.href = `manage_payments.php?delete=${id}`;
    }
}

window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
        document.body.style.overflow = 'auto';
    }
}

document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.querySelector('.menu-toggle');
    
    if (window.innerWidth <= 768 && sidebar.classList.contains('active')) {
        if (!sidebar.contains(event.target) && !menuToggle.contains(event.target)) {
            toggleSidebar();
        }
    }
});

setTimeout(function() {
    const alert = document.querySelector('.alert');
    if (alert) {
        alert.style.opacity = '0';
        alert.style.transform = 'translateY(-20px)';
        setTimeout(() => alert.remove(), 300);
    }
}, 5000);

// SEMAKAN BAYARAN TUNAI - AJAX
function verifyCashCode() {
    const code = document.getElementById('cashPaymentCode').value.trim().toUpperCase();
    
    if(!code) {
        alert('❌ Sila masukkan kod bayaran!');
        return;
    }
    
    const btn = event.target;
    const originalHTML = btn.innerHTML;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Menyemak...';
    btn.disabled = true;
    
    fetch('ajax_verify_cash.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'payment_code=' + encodeURIComponent(code)
    })
    .then(response => response.json())
    .then(data => {
        btn.innerHTML = originalHTML;
        btn.disabled = false;
        
        if(data.success) {
            document.getElementById('cashNamaAhli').textContent = data.nama;
            document.getElementById('cashNoKP').textContent = data.no_kp;
            document.getElementById('cashBulan').textContent = data.bulan_dipilih + ' ' + data.tahun;
            document.getElementById('cashJumlah').textContent = 'RM' + parseFloat(data.jumlah).toFixed(2);
            document.getElementById('cashTarikh').textContent = data.tarikh_bayaran;
            document.getElementById('cashStatus').innerHTML = '<span style="color: var(--warning); font-weight: 700;">⏳ Menunggu Pengesahan</span>';
            
            document.getElementById('cashPaymentInfo').style.display = 'block';
            document.getElementById('approveCashBtn').style.display = 'inline-flex';
        } else {
            alert('❌ ' + data.message);
            document.getElementById('cashPaymentInfo').style.display = 'none';
            document.getElementById('approveCashBtn').style.display = 'none';
        }
    })
    .catch(error => {
        btn.innerHTML = originalHTML;
        btn.disabled = false;
        alert('❌ Ralat sistem: ' + error);
    });
}

</script>

</body>
</html>