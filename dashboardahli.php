<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "ahli") {
    header("Location: index.php");
    exit;
}

$nama_ahli = htmlspecialchars($_SESSION['nama'] ?? 'Ahli Berdaftar'); 
$id_ahli = $_SESSION['id'] ?? 'M001'; 
$status_ahli = 'Aktif'; 
$tahun = date("Y");

$is_new_registration = isset($_SESSION['new_registration']) && $_SESSION['new_registration'] === true;
$show_welcome = isset($_GET['welcome']) && $_GET['welcome'] == '1' && $is_new_registration;

require_once __DIR__ . '/config.php';
$error_message = null;

$has_paid_registration = false;
if (!$conn->connect_error) {
    $check_payment = $conn->query("SELECT id_bayaran FROM bayaran WHERE id_ahli='$id_ahli' AND status='berjaya' LIMIT 1");
    if ($check_payment && $check_payment->num_rows > 0) {
        $has_paid_registration = true;
        unset($_SESSION['new_registration']);
    }
}

$profile_image = 'assets/images/logo masjid.png';
if (!$conn->connect_error) {
    $profile_query = $conn->query("SELECT profile_image FROM users WHERE id_user='$id_ahli'");
    if ($profile_query && $profile_row = $profile_query->fetch_assoc()) {
        if (!empty($profile_row['profile_image']) && file_exists('uploads/profile/' . $profile_row['profile_image'])) {
            $profile_image = 'uploads/profile/' . $profile_row['profile_image'];
        }
    }
}

if ($conn->connect_error) {
    $error_message = "Sambungan Gagal: " . $conn->connect_error . " (Memaparkan Data Demo)";
    $rekod = [
        ['bulan_dipilih' => 'Januari', 'jumlah' => 10.00, 'status' => 'berjaya', 'tarikh_bayaran' => '2025-01-05', 'id_bayaran' => 1],
        ['bulan_dipilih' => 'Februari', 'jumlah' => 10.00, 'status' => 'berjaya', 'tarikh_bayaran' => '2025-02-12', 'id_bayaran' => 2],
    ]; 
    $jumlah_bulan_bayar = 2;
    $baki_bulan = 10;
    $baki_bayaran = 100;
    $expected_months = 12;
} else {
    $query = $conn->query("SELECT id_bayaran, bulan_dipilih, jumlah, status, tarikh_bayaran, bulan, tahun, payment_code, kaedah_bayaran
        FROM bayaran WHERE id_ahli='$id_ahli' ORDER BY tarikh_bayaran DESC");

    $rekod = [];
    $bulan_dibayar = [];
    
    $stmt_reg = $conn->prepare("SELECT DATE(tarikh_daftar) as tarikh_daftar FROM users WHERE id_user = ?");
    $stmt_reg->bind_param("i", $id_ahli);
    $stmt_reg->execute();
    $result_reg = $stmt_reg->get_result();
    $member_info = $result_reg->fetch_assoc();
    $tarikh_daftar = $member_info['tarikh_daftar'];
    $stmt_reg->close();
    
    $daftar_date = new DateTime($tarikh_daftar);
    $bulan_daftar = (int)$daftar_date->format('n');
    $tahun_daftar = (int)$daftar_date->format('Y');
    
    while ($row = $query->fetch_assoc()) {
        $rekod[] = $row;
        // HANYA kira bayaran untuk tahun semasa untuk progress bar
        if ($row['status'] == "berjaya" && $row['bulan'] > 0 && $row['tahun'] == $tahun) {
            $bulan_dibayar[] = $row['bulan_dipilih'];
        }
    }

    $current_month = (int)date('n');
    $current_year = (int)date('Y');
    
    if ($tahun == $tahun_daftar) {
        if ($current_year == $tahun_daftar) {
            $expected_months = $current_month - $bulan_daftar + 1;
        } else {
            $expected_months = 12 - $bulan_daftar + 1;
        }
    } else if ($tahun > $tahun_daftar && $tahun < $current_year) {
        $expected_months = 12;
    } else if ($tahun == $current_year && $tahun > $tahun_daftar) {
        $expected_months = $current_month;
    } else {
        $expected_months = 0;
    }
    
    $expected_months = max(0, $expected_months);
    $jumlah_bulan_bayar = count($bulan_dibayar);
    $baki_bulan = max(0, $expected_months - $jumlah_bulan_bayar);
    $baki_bayaran = $baki_bulan > 0 ? $baki_bulan * 10 : 0;
    
    $conn->close();
}

$peratus_bayar = $expected_months > 0 ? ($jumlah_bulan_bayar / $expected_months) * 100 : 0;
$tunggakan_status = $baki_bulan > 0 ? "Anda mempunyai {$baki_bulan} bulan tunggakan. Sila jelaskan segera." : "Status bayaran anda adalah yang terbaik! Tiada tunggakan.";
$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Halaman Utama Ahli - e-Khairat</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Scheherazade+New:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"></script>
    <style>
        :root {
            --primary: #2c5f2d; --secondary: #97be5a; --gold: #d4af37; --blue: #1e3a5f;
            --light-bg: #f8f9fa; --dark: #1a1a1a; --text-dark: #2d3748; --text-light: #718096;
            --white: #ffffff; --success: #10b981; --warning: #f59e0b; --danger: #ef4444;
            --sidebar-width: 280px; --font-size-multiplier: 1;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { 
            font-family: 'Poppins', sans-serif; background-image: url('assets/images/corak.png');
            background-size: cover; background-attachment: fixed; color: var(--text-dark);
            min-height: 100vh; display: flex; position: relative; overflow-x: hidden;
            font-size: calc(16px * var(--font-size-multiplier)); transition: font-size 0.3s;
        }
        body::before { content: ''; position: fixed; inset: 0; background: rgba(255,255,255,0.96); z-index: 0; }

        /* ============================================ */
        /* ENHANCED FONT CONTROLLER - SAMA SEPERTI TUNTUTAN */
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

        /* Reset button specific style */
        .font-controller-btn:nth-child(3) {
            background: linear-gradient(135deg, var(--secondary), #97be5a);
            color: var(--white);
            border: 3px solid var(--white);
        }

        .font-controller-btn:nth-child(3):hover {
            background: linear-gradient(135deg, #86ae4a, var(--secondary));
        }

        /* Responsive */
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

        /* Welcome Modal */
        .welcome-overlay {
            position: fixed; inset: 0; background: rgba(0,0,0,0.85); backdrop-filter: blur(8px);
            z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 20px;
            animation: fadeIn 0.5s;
        }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        .welcome-modal {
            background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%); border-radius: 30px;
            max-width: 650px; width: 100%; padding: 0; box-shadow: 0 25px 80px rgba(0,0,0,0.3);
            animation: slideUp 0.6s 0.2s both; overflow: hidden; border: 3px solid var(--gold);
        }
        @keyframes slideUp { from { opacity: 0; transform: translateY(50px) scale(0.9); } to { opacity: 1; transform: translateY(0) scale(1); } }
        .welcome-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            padding: 40px 30px; text-align: center; position: relative; overflow: hidden;
        }
        .welcome-icon {
            width: 100px; height: 100px; background: var(--gold); border-radius: 50%;
            display: flex; align-items: center; justify-content: center; margin: 0 auto 20px;
            font-size: 3rem; box-shadow: 0 10px 30px rgba(212,175,55,0.4); z-index: 1;
            animation: bounce 2s infinite;
        }
        @keyframes bounce { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-10px); } }
        .welcome-greeting { font-family: 'Scheherazade New', serif; font-size: 2.5rem; color: var(--white); margin-bottom: 10px; z-index: 1; text-shadow: 2px 2px 4px rgba(0,0,0,0.2); }
        .welcome-title { font-size: 1.8rem; font-weight: 800; color: var(--gold); margin-bottom: 8px; z-index: 1; }
        .welcome-subtitle { font-size: 1.1rem; color: rgba(255,255,255,0.9); font-weight: 500; z-index: 1; }
        .welcome-body { padding: 40px 35px; }
        .welcome-message { text-align: center; margin-bottom: 35px; }
        .welcome-message h3 { font-size: 1.5rem; color: var(--primary); margin-bottom: 15px; font-weight: 700; }
        .welcome-message p { font-size: 1.05rem; color: var(--text-dark); line-height: 1.8; margin-bottom: 12px; }
        .payment-notice {
            background: linear-gradient(135deg, rgba(212,175,55,0.15) 0%, rgba(212,175,55,0.05) 100%);
            border: 2px solid var(--gold); border-radius: 20px; padding: 30px; margin: 25px 0; text-align: center;
        }
        .payment-notice-icon { font-size: 3.5rem; color: var(--gold); margin-bottom: 15px; animation: pulse 2s infinite; }
        .payment-notice h4 { font-size: 1.4rem; color: var(--primary); margin-bottom: 12px; font-weight: 700; }
        .payment-amount { font-size: 2.5rem; font-weight: 800; color: var(--gold); margin: 20px 0; text-shadow: 2px 2px 4px rgba(212,175,55,0.2); }
        .info-list { background: rgba(44,95,45,0.05); border-radius: 15px; padding: 25px; margin: 25px 0; }
        .info-list-item { display: flex; align-items: flex-start; gap: 15px; margin-bottom: 18px; }
        .info-list-item:last-child { margin-bottom: 0; }
        .info-list-item i { color: var(--primary); font-size: 1.3rem; margin-top: 3px; flex-shrink: 0; }
        .welcome-actions { display: flex; gap: 15px; margin-top: 35px; }
        .btn-welcome {
            flex: 1; padding: 18px 30px; border: none; border-radius: 15px; font-size: 1.1rem;
            font-weight: 700; cursor: pointer; transition: all 0.3s; display: flex;
            align-items: center; justify-content: center; gap: 10px; text-decoration: none;
        }
        .btn-welcome-primary { background: linear-gradient(135deg, var(--gold) 0%, #f4d03f 100%); color: var(--dark); box-shadow: 0 8px 24px rgba(212,175,55,0.4); }
        .btn-welcome-primary:hover { transform: translateY(-3px); box-shadow: 0 12px 32px rgba(212,175,55,0.5); }
        .btn-welcome-secondary { background: var(--white); color: var(--primary); border: 2px solid var(--primary); }
        .btn-welcome-secondary:hover { background: var(--primary); color: var(--white); transform: translateY(-3px); }

        /* Sidebar */
        .sidebar {
            width: var(--sidebar-width); background: linear-gradient(180deg, var(--primary) 0%, var(--blue) 100%);
            position: fixed; top: 0; left: 0; height: 100vh; z-index: 1000;
            display: flex; flex-direction: column; box-shadow: 4px 0 20px rgba(0,0,0,0.15);
            transition: transform 0.3s; overflow-y: auto;
        }
        .sidebar::-webkit-scrollbar { width: 6px; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.3); border-radius: 10px; }
        .sidebar-header { padding: 30px 20px; background: rgba(0,0,0,0.1); display: flex; align-items: center; gap: 15px; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-header img { width: 50px; height: 50px; border-radius: 50%; border: 3px solid var(--gold); box-shadow: 0 4px 12px rgba(212,175,55,0.4); object-fit: cover; }
        .sidebar-header h2 { font-size: calc(1.3rem * var(--font-size-multiplier)); font-weight: 700; color: var(--white); }
        .user-profile {
            padding: 25px 20px; background: rgba(255,255,255,0.1); margin: 20px; border-radius: 16px;
            display: flex; align-items: center; gap: 15px; transition: all 0.3s; cursor: pointer;
        }
        .user-profile:hover { background: rgba(255,255,255,0.15); transform: translateY(-2px); }
        .user-avatar {
            width: 60px; height: 60px; border-radius: 50%; background: var(--gold);
            display: flex; align-items: center; justify-content: center;
            font-size: calc(1.8rem * var(--font-size-multiplier)); font-weight: 700; color: var(--dark);
            box-shadow: 0 4px 12px rgba(212,175,55,0.4); overflow: hidden;
        }
        .user-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .user-info { flex: 1; min-width: 0; }
        .user-greeting { font-size: calc(0.8rem * var(--font-size-multiplier)); color: rgba(255,255,255,0.7); margin-bottom: 4px; }
        .user-name { font-size: calc(1.05rem * var(--font-size-multiplier)); font-weight: 700; color: var(--white); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .nav-menu { list-style: none; padding: 10px 15px; flex-grow: 1; }
        .nav-item { margin-bottom: 5px; }
        .nav-item a {
            display: flex; align-items: center; padding: 14px 18px; color: rgba(255,255,255,0.8);
            text-decoration: none; transition: all 0.3s; font-size: calc(0.95rem * var(--font-size-multiplier));
            font-weight: 500; border-radius: 12px; gap: 12px;
        }
        .nav-item a i { font-size: calc(1.1rem * var(--font-size-multiplier)); width: 24px; text-align: center; }
        .nav-item a:hover { background: rgba(255,255,255,0.1); color: var(--white); transform: translateX(4px); }
        .nav-item.active a { background: var(--gold); color: var(--dark); font-weight: 700; box-shadow: 0 4px 12px rgba(212,175,55,0.3); }
        .sidebar-footer { padding: 20px; border-top: 1px solid rgba(255,255,255,0.1); }
        .sidebar-footer a {
            display: flex; align-items: center; justify-content: center; gap: 10px; padding: 14px;
            background: var(--danger); color: var(--white); text-decoration: none; border-radius: 12px;
            font-weight: 700; transition: all 0.3s; box-shadow: 0 4px 12px rgba(239,68,68,0.3);
        }
        .sidebar-footer a:hover { background: #dc2626; transform: translateY(-2px); }

        /* Main Content */
        .main-content { flex-grow: 1; margin-left: var(--sidebar-width); padding: 40px; width: calc(100% - var(--sidebar-width)); position: relative; z-index: 1; }
        .main-header { margin-bottom: 40px; animation: fadeInDown 0.6s; }
        @keyframes fadeInDown { from { opacity: 0; transform: translateY(-20px); } to { opacity: 1; transform: translateY(0); } }
        .bismillah { font-family: 'Scheherazade New', serif; font-size: calc(1.8rem * var(--font-size-multiplier)); color: var(--gold); margin-bottom: 10px; }
        .main-header h1 { font-size: calc(2.5rem * var(--font-size-multiplier)); font-weight: 800; color: var(--primary); margin-bottom: 8px; }
        .main-header p { color: var(--text-dark); font-size: calc(1.05rem * var(--font-size-multiplier)); font-weight: 500; }
        .alert-box {
            padding: 20px 24px; border-radius: 16px; margin-bottom: 32px; display: flex;
            align-items: center; gap: 16px; border: 2px solid; animation: fadeIn 0.6s 0.2s both;
            background: rgba(255,255,255,0.98); box-shadow: 0 4px 16px rgba(0,0,0,0.1);
        }
        .alert-warning { border-color: var(--warning); color: #d97706; }
        .alert-success { border-color: var(--success); color: #059669; }
        .alert-danger { border-color: var(--danger); color: #dc2626; }
        .alert-box i { font-size: calc(1.5rem * var(--font-size-multiplier)); }

        /* Payment Section */
        .payment-section {
            background: rgba(255,255,255,0.98); padding: 40px; border-radius: 24px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.12); animation: fadeIn 0.6s 0.4s both;
            border: 1px solid rgba(226,232,240,0.8);
        }
        .section-title {
            font-size: calc(1.8rem * var(--font-size-multiplier)); font-weight: 700; color: var(--primary);
            margin-bottom: 30px; padding-bottom: 15px; border-bottom: 3px solid var(--gold); display: inline-block;
        }
        .progress-container {
            margin: 32px 0; padding: 30px; background: linear-gradient(135deg, rgba(232,245,233,0.95) 0%, rgba(241,248,233,0.95) 100%);
            border-radius: 16px; border-left: 4px solid var(--secondary); box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        .progress-container p { margin-bottom: 20px; font-weight: 600; font-size: calc(1.05rem * var(--font-size-multiplier)); color: var(--primary); }
        .progress-bar { background: rgba(224,224,224,0.8); border-radius: 100px; height: 45px; overflow: hidden; position: relative; box-shadow: inset 0 2px 8px rgba(0,0,0,0.15); }
        .progress-fill {
            height: 100%; background: linear-gradient(90deg, var(--primary) 0%, var(--secondary) 100%);
            border-radius: 100px; display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: calc(1rem * var(--font-size-multiplier)); color: var(--white);
            box-shadow: 0 0 20px rgba(44,95,45,0.4); transition: width 1s cubic-bezier(0.4,0,0.2,1);
        }
        .summary-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 25px; margin: 40px 0; }
        .summary-card {
            background: linear-gradient(135deg, rgba(255,255,255,0.95) 0%, rgba(248,249,250,0.95) 100%);
            padding: 30px; border-radius: 16px; border: 2px solid rgba(226,232,240,0.8);
            text-align: center; transition: all 0.3s; position: relative; overflow: hidden;
            box-shadow: 0 4px 16px rgba(0,0,0,0.08);
        }
        .summary-card::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 4px; background: linear-gradient(90deg, var(--primary) 0%, var(--gold) 100%); }
        .summary-card:hover { transform: translateY(-6px); box-shadow: 0 12px 32px rgba(44,95,45,0.2); }
        .summary-card i { font-size: calc(2.5rem * var(--font-size-multiplier)); color: var(--primary); margin-bottom: 15px; }
        .summary-card p { color: var(--text-dark); font-size: calc(0.95rem * var(--font-size-multiplier)); margin-bottom: 12px; font-weight: 600; }
        .summary-card span { font-size: calc(2.2rem * var(--font-size-multiplier)); font-weight: 800; color: var(--primary); }

        /* Table */
        table { width: 100%; border-collapse: separate; border-spacing: 0 12px; margin-top: 30px; }
        thead th {
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            color: var(--white); padding: 20px 18px; font-weight: 600;
            font-size: calc(0.95rem * var(--font-size-multiplier)); text-transform: uppercase;
            letter-spacing: 0.5px; text-align: center; box-shadow: 0 4px 12px rgba(44,95,45,0.3);
        }
        thead th:first-child { border-radius: 12px 0 0 12px; }
        thead th:last-child { border-radius: 0 12px 12px 0; }
        tbody tr { background: rgba(255,255,255,0.98); transition: all 0.3s; box-shadow: 0 2px 8px rgba(0,0,0,0.08); }
        tbody tr:hover { transform: translateY(-3px); box-shadow: 0 8px 24px rgba(44,95,45,0.25); }
        tbody td {
            padding: 22px 18px; border-top: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0;
            color: var(--text-dark); text-align: center; vertical-align: middle;
            font-size: calc(0.95rem * var(--font-size-multiplier));
        }
        tbody td:first-child { border-left: 1px solid #e2e8f0; border-radius: 12px 0 0 12px; font-weight: 700; color: var(--primary); font-size: calc(1rem * var(--font-size-multiplier)); }
        tbody td:last-child { border-right: 1px solid #e2e8f0; border-radius: 0 12px 12px 0; }
        tbody td:nth-child(2) { font-weight: 700; color: var(--primary); font-size: calc(1.05rem * var(--font-size-multiplier)); }
        .status-berjaya { color: var(--success); background: rgba(16,185,129,0.15); padding: 8px 18px; border-radius: 24px; font-weight: 700; display: inline-flex; align-items: center; gap: 8px; font-size: calc(0.9rem * var(--font-size-multiplier)); box-shadow: 0 2px 8px rgba(16,185,129,0.2); }
        .status-berjaya::before { content: '✓'; font-weight: 900; font-size: calc(1rem * var(--font-size-multiplier)); }
        .status-pending { color: var(--warning); background: rgba(245,158,11,0.15); padding: 8px 18px; border-radius: 24px; font-weight: 700; display: inline-flex; align-items: center; gap: 8px; font-size: calc(0.9rem * var(--font-size-multiplier)); box-shadow: 0 2px 8px rgba(245,158,11,0.2); }
        .status-pending::before { content: '⏱'; font-weight: 900; font-size: calc(1rem * var(--font-size-multiplier)); }
        .status-gagal { color: var(--danger); background: rgba(239,68,68,0.15); padding: 8px 18px; border-radius: 24px; font-weight: 700; display: inline-flex; align-items: center; gap: 8px; font-size: calc(0.9rem * var(--font-size-multiplier)); box-shadow: 0 2px 8px rgba(239,68,68,0.2); }
        .status-gagal::before { content: '✕'; font-weight: 900; font-size: calc(1rem * var(--font-size-multiplier)); }
        .receipt-link {
            color: var(--primary); font-weight: 700; text-decoration: none; display: inline-flex;
            align-items: center; gap: 8px; padding: 8px 16px; background: rgba(44,95,45,0.1);
            border-radius: 8px; transition: all 0.3s;
        }
        .receipt-link:hover { background: var(--primary); color: var(--white); transform: scale(1.05); box-shadow: 0 4px 12px rgba(44,95,45,0.3); }
        .barcode-link {
            color: var(--warning); font-weight: 700; text-decoration: none; display: inline-flex;
            align-items: center; gap: 8px; padding: 8px 16px; background: rgba(245,158,11,0.1);
            border-radius: 8px; transition: all 0.3s; cursor: pointer;
        }
        .barcode-link:hover { background: var(--warning); color: var(--white); transform: scale(1.05); box-shadow: 0 4px 12px rgba(245,158,11,0.3); }
        .actions-bar { text-align: center; margin-top: 40px; padding-top: 32px; border-top: 2px solid rgba(226,232,240,0.8); }
        .btn {
            display: inline-flex; align-items: center; gap: 12px;
            background: linear-gradient(135deg, var(--gold) 0%, #f4d03f 100%);
            color: var(--dark); padding: 18px 45px; border-radius: 50px; font-weight: 700;
            font-size: calc(1.1rem * var(--font-size-multiplier)); box-shadow: 0 8px 24px rgba(212,175,55,0.4);
            transition: all 0.3s; text-decoration: none; border: none; cursor: pointer;
        }
        .btn:hover { transform: translateY(-3px); box-shadow: 0 12px 32px rgba(212,175,55,0.5); }

        /* Hijri Calendar */
        .hijri-calendar {
            background: linear-gradient(135deg, rgba(255,255,255,0.98) 0%, rgba(248,250,252,0.98) 100%);
            padding: 35px 40px; border-radius: 20px; margin-top: 30px; display: grid;
            grid-template-columns: auto 1fr auto; gap: 30px; align-items: center;
            box-shadow: 0 8px 32px rgba(0,0,0,0.12); border: 2px solid rgba(212,175,55,0.3);
            animation: fadeIn 0.8s 0.3s both;
        }
        .calendar-icon {
            width: 80px; height: 80px; background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            border-radius: 16px; display: flex; align-items: center; justify-content: center;
            font-size: calc(2.2rem * var(--font-size-multiplier)); color: var(--white); box-shadow: 0 8px 24px rgba(44,95,45,0.35);
        }
        .calendar-content { flex: 1; }
        .date-header { font-size: calc(0.85rem * var(--font-size-multiplier)); color: var(--text-dark); font-weight: 700; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 8px; }
        .gregorian-date { font-size: calc(1.4rem * var(--font-size-multiplier)); color: var(--text-dark); font-weight: 700; margin-bottom: 12px; display: flex; align-items: center; gap: 10px; }
        .hijri-date { font-size: calc(1.2rem * var(--font-size-multiplier)); color: var(--gold); font-weight: 600; display: flex; align-items: center; gap: 10px; padding: 8px 0; border-top: 1px solid rgba(212,175,55,0.2); }
        .time-display {
            background: linear-gradient(135deg, var(--gold) 0%, #f4d03f 100%);
            color: var(--dark); padding: 20px 30px; border-radius: 16px;
            font-size: calc(2rem * var(--font-size-multiplier)); font-weight: 800;
            font-family: 'Courier New', monospace; letter-spacing: 3px;
            box-shadow: 0 6px 20px rgba(212,175,55,0.4); text-align: center; min-width: 180px;
        }

        /* Cash Modal */
        .cash-modal { display: none; position: fixed; z-index: 3000; inset: 0; background: rgba(0,0,0,0.9); backdrop-filter: blur(10px); overflow-y: auto; padding: 20px; }
        .cash-modal-content { background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%); margin: 3% auto; padding: 0; border-radius: 24px; width: 90%; max-width: 600px; position: relative; box-shadow: 0 20px 60px rgba(0,0,0,0.4); border: 3px solid var(--warning); overflow: hidden; }
        .cash-header { background: linear-gradient(135deg, var(--warning), #f59e0b); padding: 30px; text-align: center; color: var(--white); }
        .cash-header h2 { font-size: calc(1.8rem * var(--font-size-multiplier)); margin-bottom: 10px; font-weight: 800; }
        .cash-header .amount { font-size: calc(3rem * var(--font-size-multiplier)); font-weight: 900; margin: 20px 0; text-shadow: 2px 2px 4px rgba(0,0,0,0.2); }
        .cash-body { padding: 40px; }
        .code-display { background: var(--gold); color: var(--dark); padding: 30px; border-radius: 16px; text-align: center; margin: 25px 0; border: 3px dashed var(--warning); }
        .code-display .code { font-size: calc(2rem * var(--font-size-multiplier)); font-weight: 900; margin: 15px 0; letter-spacing: 2px; font-family: 'Courier New', monospace; }
        .qr-container { background: var(--white); padding: 30px; border-radius: 20px; margin: 25px 0; box-shadow: 0 8px 32px rgba(0,0,0,0.1); text-align: center; border: 3px solid var(--primary); }
        .qr-container h4 { color: var(--primary); margin-bottom: 20px; font-size: calc(1.2rem * var(--font-size-multiplier)); }
        #qrcode { display: inline-block; margin: 20px auto; padding: 15px; background: white; border-radius: 12px; }
        .barcode-container { background: var(--white); padding: 30px; border-radius: 20px; margin: 25px 0; box-shadow: 0 8px 32px rgba(0,0,0,0.1); text-align: center; border: 3px solid var(--blue); }
        .barcode-container h4 { color: var(--blue); margin-bottom: 20px; font-size: calc(1.2rem * var(--font-size-multiplier)); }
        #barcode { margin: 20px auto; display: inline-block; }
        .download-buttons { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-top: 25px; }
        .btn-download { padding: 15px 20px; border: none; border-radius: 12px; font-size: calc(1rem * var(--font-size-multiplier)); font-weight: 700; cursor: pointer; transition: all 0.3s; display: flex; align-items: center; justify-content: center; gap: 10px; }
        .btn-download-qr { background: var(--primary); color: var(--white); }
        .btn-download-barcode { background: var(--blue); color: var(--white); }
        .btn-download:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.3); }
        .info-box { background: rgba(245,158,11,0.1); padding: 20px; border-radius: 12px; margin: 25px 0; border-left: 4px solid var(--warning); }
        .info-item { display: flex; gap: 15px; margin-bottom: 15px; align-items: flex-start; }
        .info-item i { color: var(--warning); font-size: calc(1.2rem * var(--font-size-multiplier)); margin-top: 3px; }
        .action-buttons { display: grid; grid-template-columns: 1fr; gap: 15px; margin-top: 30px; }
        .btn-action { padding: 18px 25px; border: none; border-radius: 12px; font-size: calc(1rem * var(--font-size-multiplier)); font-weight: 700; cursor: pointer; transition: all 0.3s; display: flex; align-items: center; justify-content: center; gap: 10px; }
        .btn-primary { background: var(--primary); color: var(--white); box-shadow: 0 4px 16px rgba(44,95,45,0.3); }
        .btn-primary:hover { background: var(--secondary); transform: translateY(-2px); }

        /* View All Modal */
        .modal { display: none; position: fixed; z-index: 2000; inset: 0; background: rgba(0,0,0,0.8); backdrop-filter: blur(5px); overflow: auto; }
        .modal-content {
            background: linear-gradient(135deg, #fff 0%, #f8f9fa 100%);
            margin: 3% auto; padding: 0; border-radius: 24px; width: 90%; max-width: 1200px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3); border: 3px solid var(--gold);
            max-height: 85vh; overflow: hidden; display: flex; flex-direction: column;
        }
        .modal-header { background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%); padding: 25px 30px; display: flex; justify-content: space-between; align-items: center; border-bottom: 3px solid var(--gold); }
        .modal-header h2 { color: var(--white); font-size: calc(1.8rem * var(--font-size-multiplier)); font-weight: 700; margin: 0; }
        .close { color: var(--white); font-size: calc(2.5rem * var(--font-size-multiplier)); font-weight: bold; cursor: pointer; transition: all 0.3s; line-height: 1; }
        .close:hover { color: var(--gold); transform: scale(1.2); }
        .modal-body { padding: 30px; overflow-y: auto; flex: 1; }
        .modal-body::-webkit-scrollbar { width: 8px; }
        .modal-body::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 10px; }
        .modal-body::-webkit-scrollbar-thumb { background: var(--primary); border-radius: 10px; }
        .modal-body::-webkit-scrollbar-thumb:hover { background: var(--blue); }

        .menu-toggle { display: none; position: fixed; top: 20px; left: 20px; z-index: 1100; background: var(--primary); color: var(--white); padding: 12px 16px; border-radius: 10px; cursor: pointer; box-shadow: 0 4px 12px rgba(0,0,0,0.2); border: none; font-size: calc(1.2rem * var(--font-size-multiplier)); }
        .menu-toggle:hover { background: var(--blue); }
        .sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.5); z-index: 999; opacity: 0; transition: opacity 0.3s; }
        .sidebar-overlay.active { opacity: 1; }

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

            .menu-toggle { display: block; }
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .sidebar-overlay { display: block; }
            .main-content { margin-left: 0; padding: 20px 15px; width: 100%; max-width: 100vw; }
            .main-header h1 { font-size: calc(1.8rem * var(--font-size-multiplier)); }
            .bismillah { font-size: calc(1.5rem * var(--font-size-multiplier)); }
            .summary-grid { grid-template-columns: 1fr; gap: 15px; }
            .welcome-modal { max-width: 95%; margin: 10px; }
            .welcome-header { padding: 30px 20px; }
            .welcome-icon { width: 80px; height: 80px; font-size: 2.5rem; }
            .welcome-greeting { font-size: 2rem; }
            .welcome-title { font-size: 1.5rem; }
            .welcome-body { padding: 30px 25px; }
            .payment-amount { font-size: 2rem; }
            .welcome-actions { flex-direction: column; }
            .btn-welcome { width: 100%; }
            table { font-size: calc(0.85rem * var(--font-size-multiplier)); display: block; overflow-x: auto; white-space: nowrap; }
            .hijri-calendar { grid-template-columns: 1fr; text-align: center; padding: 25px 20px; gap: 20px; }
            .calendar-icon { width: 70px; height: 70px; font-size: calc(1.8rem * var(--font-size-multiplier)); margin: 0 auto; }
            .gregorian-date { font-size: calc(1.2rem * var(--font-size-multiplier)); justify-content: center; }
            .hijri-date { font-size: calc(1.1rem * var(--font-size-multiplier)); justify-content: center; }
            .time-display { font-size: calc(1.6rem * var(--font-size-multiplier)); padding: 15px 20px; min-width: auto; }
            .btn { padding: 14px 25px; font-size: calc(0.95rem * var(--font-size-multiplier)); margin: 10px 5px !important; }
            .download-buttons { grid-template-columns: 1fr; }
            .modal-content { width: 95%; margin: 10% auto; max-height: 80vh; }
            .modal-header h2 { font-size: calc(1.3rem * var(--font-size-multiplier)); }
        }
    </style>
</head>
<body>

<!-- Welcome Modal -->
<?php if ($show_welcome && !$has_paid_registration): ?>
<div class="welcome-overlay">
    <div class="welcome-modal">
        <div class="welcome-header">
            <div class="welcome-icon"><i class="fas fa-hands-praying"></i></div>
            <div class="welcome-greeting">السلام عليكم ورحمة الله وبركاته</div>
            <div class="welcome-title">Selamat Datang!</div>
            <div class="welcome-subtitle"><?= $nama_ahli ?></div>
        </div>
        <div class="welcome-body">
            <div class="welcome-message">
                <h3>🎉 Tahniah! Pendaftaran Berjaya</h3>
                <p>Alhamdulillah, pendaftaran anda sebagai ahli <strong>e-Khairat FELDA Bersia</strong> telah berjaya!</p>
            </div>
            <div class="payment-notice">
                <div class="payment-notice-icon"><i class="fas fa-wallet"></i></div>
                <h4>⚠️ Penting: Yuran Pendaftaran</h4>
                <p>Untuk <strong>mengaktifkan keahlian</strong> anda, sila jelaskan yuran pendaftaran:</p>
                <div class="payment-amount">RM 20.00</div>
            </div>
            <div class="info-list">
                <div class="info-list-item"><i class="fas fa-check-circle"></i><span><strong>Yuran Bulanan:</strong> RM10.00 sebulan</span></div>
                <div class="info-list-item"><i class="fas fa-shield-alt"></i><span><strong>Perlindungan:</strong> Bantuan sehingga RM5,000</span></div>
                <div class="info-list-item"><i class="fas fa-users"></i><span><strong>Komuniti:</strong> Program kebajikan masjid</span></div>
                <div class="info-list-item"><i class="fas fa-heart"></i><span><strong>Amal Jariah:</strong> Pahala berterusan</span></div>
            </div>
            <div class="welcome-actions">
                <a href="bayar.php" class="btn-welcome btn-welcome-primary"><i class="fas fa-credit-card"></i> Bayar Sekarang</a>
                <button onclick="closeWelcome()" class="btn-welcome btn-welcome-secondary"><i class="fas fa-clock"></i> Bayar Kemudian</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require 'sidebar.php'; ?>

<div class="main-content">
    <div class="main-header">
    <div class="bismillah">بسم الله الرحمن الرحيم</div>
    <h1>Halaman Utama Ahli</h1>
    <p>Sejarah bayaran khairat anda, <strong><?= $nama_ahli ?></strong></p>
        
        <div class="hijri-calendar">
            <div class="calendar-icon"><i class="fas fa-calendar-alt"></i></div>
            <div class="calendar-content">
                <div class="date-header">Tarikh Hari Ini</div>
                <div class="gregorian-date" id="gregorianDate"><i class="fas fa-spinner fa-spin"></i> Memuatkan...</div>
                <div class="hijri-date" id="hijriDate"><i class="fas fa-spinner fa-spin"></i> Memuatkan tarikh Hijrah...</div>
            </div>
            <div class="time-display" id="timeDisplay"><i class="fas fa-clock"></i> --:--:--</div>
        </div>
    </div>

    <?php if ($error_message): ?>
        <div class="alert-box alert-danger"><i class="fas fa-exclamation-triangle"></i><div><strong>RALAT:</strong> <?= $error_message ?></div></div>
    <?php endif; ?>

    <?php if (!$has_paid_registration && $is_new_registration): ?>
        <div class="alert-box alert-warning">
            <i class="fas fa-exclamation-circle"></i>
            <div><strong>Peringatan:</strong> Sila jelaskan yuran pendaftaran sebanyak <strong>RM20.00</strong> untuk mengaktifkan keahlian anda. <a href="bayar.php" style="color: var(--primary); font-weight: 700; text-decoration: underline; margin-left: 10px;">Bayar Sekarang</a></div>
        </div>
    <?php endif; ?>

    <?php if ($tahun == $tahun_daftar && $has_paid_registration): ?>
        <div class="alert-box" style="border-color: #3b82f6; color: #1e40af; background: rgba(59,130,246,0.1);">
            <i class="fas fa-info-circle"></i>
            <div><strong>Maklumat:</strong> Anda mendaftar pada <strong><?= date('F Y', strtotime($tarikh_daftar)) ?></strong>. Bayaran yuran bulanan dikira bermula dari bulan <?= date('F', strtotime($tarikh_daftar)) ?> hingga Disember <?= $tahun_daftar ?> (<?= $expected_months ?> bulan).</div>
        </div>
    <?php endif; ?>

    <div class="payment-section">
        <div class="alert-box <?= $baki_bulan > 0 ? 'alert-warning' : 'alert-success' ?>">
            <i class="fas <?= $baki_bulan > 0 ? 'fa-hourglass-half' : 'fa-check-circle' ?>"></i>
            <div><strong><?= $tunggakan_status ?></strong></div>
        </div>

        <h2 class="section-title"><i class="fas fa-chart-pie"></i> Status Sumbangan <?= $tahun ?></h2>

        <div class="progress-container">
            <p><i class="fas fa-calendar-check"></i> Kemaskini Bayaran Tahun Semasa</p>
            <div class="progress-bar">
                <div class="progress-fill" style="width: <?= $peratus_bayar ?>%;"><?= $jumlah_bulan_bayar ?>/<?= $expected_months ?> Bulan (<?= round($peratus_bayar) ?>%)</div>
            </div>
            <small style="display: block; margin-top: 10px; color: #718096; text-align: center;">
                <?php if ($tahun == $tahun_daftar): ?>
                    <i class="fas fa-info-circle"></i> Bayaran dikira dari bulan pendaftaran (<?= date('F Y', strtotime($tarikh_daftar)) ?>)
                <?php else: ?>
                    <i class="fas fa-info-circle"></i> Bayaran penuh untuk tahun <?= $tahun ?>
                <?php endif; ?>
            </small>
        </div>

        <div class="summary-grid">
            <div class="summary-card">
                <i class="fas fa-check-circle"></i>
                <p>Status Keahlian</p>
                <span style="color: var(--success);"><?= $status_ahli ?></span>
            </div>
            <div class="summary-card">
                <i class="fas fa-exclamation-circle"></i>
                <p>Baki Bayaran Belum Dijelaskan</p>
                <span style="color: var(--danger);">RM<?= number_format($baki_bayaran, 2) ?></span>
            </div>
            <div class="summary-card">
                <i class="fas fa-calendar-alt"></i>
                <p>Jangkaan Bayaran <?= $tahun ?></p>
                <span>RM<?= number_format($expected_months * 10, 2) ?></span>
                <small style="display: block; margin-top: 8px; color: #718096; font-size: 0.8rem;">(<?= $expected_months ?> bulan × RM10)</small>
            </div>
        </div>

       <h2 class="section-title" style="margin-top: 50px;"><i class="fas fa-list-alt"></i> Rekod Transaksi Semua Tahun</h2>
        
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="font-size: calc(1.3rem * var(--font-size-multiplier)); color: var(--primary); margin: 0;">
                <i class="fas fa-clock"></i> 5 Transaksi Terkini
            </h3>
            <?php if (count($rekod) > 5): ?>
                <button onclick="openModal()" style="padding: 12px 24px; background: linear-gradient(135deg, var(--blue) 0%, var(--primary) 100%); color: var(--white); border: none; border-radius: 12px; font-weight: 700; font-size: calc(0.95rem * var(--font-size-multiplier)); cursor: pointer; transition: all 0.3s; display: flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(30,58,95,0.3);" onmouseover="this.style.transform='translateY(-2px)'" onmouseout="this.style.transform='translateY(0)'">
                    <i class="fas fa-list"></i> Lihat Semua (<?= count($rekod) ?> Transaksi)
                </button>
            <?php endif; ?>
        </div>
        
        <table>
            <thead>
    <tr>
        <th><i class="fas fa-calendar"></i> Bulan</th>
        <th><i class="fas fa-calendar-alt"></i> Tahun</th>
        <th><i class="fas fa-money-bill-wave"></i> Jumlah (RM)</th>
        <th><i class="fas fa-info-circle"></i> Status</th>
        <th><i class="fas fa-clock"></i> Tarikh Bayaran</th>
        <th><i class="fas fa-receipt"></i> Resit / Kod</th>
    </tr>
</thead>
            <tbody>
                <?php if (!empty($rekod)) { 
                    $displayed = 0;
                    foreach($rekod as $row) { 
                        if ($displayed >= 5) break;
                        $displayed++;
                        $status_class = strtolower($row['status']);
                        $id_bayaran = $row['id_bayaran'] ?? '0'; 
                        $payment_code = $row['payment_code'] ?? '';
                        $kaedah_bayaran = $row['kaedah_bayaran'] ?? '';
                        ?>
                        <tr>
    <td><?= htmlspecialchars($row['bulan_dipilih']) ?></td>
    <td><strong><?= $row['tahun'] ?></strong></td>
    <td>RM <?= number_format($row['jumlah'], 2) ?></td>
                            <td><span class="status-<?= $status_class ?>"><?= ucfirst($row['status']) ?></span></td>
                            <td><?= date('d/m/Y', strtotime($row['tarikh_bayaran'])) ?></td>
                            <td>
                                <?php if ($row['status'] == "berjaya"): ?>
                                    <a href="bukti.php?id=<?= $id_bayaran ?>" class="receipt-link"><i class="fas fa-download"></i> <span>Muat Turun Resit</span></a>
                                <?php elseif ($row['status'] == "pending" && $kaedah_bayaran == "Tunai"): ?>
                                    <a href="javascript:void(0)" onclick="showPendingCashBarcode('<?= $payment_code ?>', <?= $row['jumlah'] ?>)" class="barcode-link"><i class="fas fa-barcode"></i> <span>Papar Barcode</span></a>
                                <?php else: ?>
                                    <span style="color: var(--text-light); font-weight: 500;">-</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php } 
                } else { ?>
                    <tr>
                        <td colspan="5" style="text-align: center; color: var(--text-light); padding: 50px 20px;">
                            <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 15px; display: block; opacity: 0.5;"></i>
                            <strong style="display: block; font-size: 1.1rem; margin-bottom: 8px;">Tiada Rekod Bayaran</strong>
                            <span style="font-size: 0.95rem;">Anda belum membuat sebarang bayaran lagi</span>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
        
        <div class="actions-bar">
            <a href="bayar.php" class="btn"><i class="fas fa-wallet"></i> Buat Bayaran Sekarang</a>
            <a href="permohonan_tuntutan.php" class="btn" style="background: linear-gradient(135deg, var(--white) 0%, var(--primary) 100%); margin-left: 20px;"><i class="fas fa-hand-holding-usd"></i> Mohon Tuntutan</a>
        </div>
    </div>
</div>

<!-- View All Transactions Modal -->
<div id="transactionModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-list-alt"></i> Semua Transaksi (Semua Tahun)</h2>
            <span class="close" onclick="closeModal()">&times;</span>
        </div>
        <div class="modal-body">
            <table>
                <thead>
    <tr>
        <th><i class="fas fa-calendar"></i> Bulan</th>
        <th><i class="fas fa-calendar-alt"></i> Tahun</th>
        <th><i class="fas fa-money-bill-wave"></i> Jumlah (RM)</th>
        <th><i class="fas fa-info-circle"></i> Status</th>
        <th><i class="fas fa-clock"></i> Tarikh Bayaran</th>
        <th><i class="fas fa-receipt"></i> Resit / Kod</th>
    </tr>
</thead>
                <tbody>
                    <?php if (!empty($rekod)) { 
                        foreach($rekod as $row) { 
                            $status_class = strtolower($row['status']);
                            $id_bayaran = $row['id_bayaran'] ?? '0'; 
                            $payment_code = $row['payment_code'] ?? '';
                            $kaedah_bayaran = $row['kaedah_bayaran'] ?? '';
                            ?>
                            <tr>
    <td><?= htmlspecialchars($row['bulan_dipilih']) ?></td>
    <td><strong><?= $row['tahun'] ?></strong></td>
    <td>RM <?= number_format($row['jumlah'], 2) ?></td>
    <td><span class="status-<?= $status_class ?>"><?= ucfirst($row['status']) ?></span></td>
    <td><?= date('d/m/Y', strtotime($row['tarikh_bayaran'])) ?></td>
    <td>
                                    <?php if ($row['status'] == "berjaya"): ?>
                                        <a href="bukti.php?id=<?= $id_bayaran ?>" class="receipt-link"><i class="fas fa-download"></i> <span>Muat Turun Resit</span></a>
                                    <?php elseif ($row['status'] == "pending" && $kaedah_bayaran == "Tunai"): ?>
                                        <a href="javascript:void(0)" onclick="showPendingCashBarcode('<?= $payment_code ?>', <?= $row['jumlah'] ?>)" class="barcode-link"><i class="fas fa-barcode"></i> <span>Papar Barcode</span></a>
                                    <?php else: ?>
                                        <span style="color: var(--text-light); font-weight: 500;">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php } 
                    } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Cash Payment Modal -->
<div id="cashModal" class="cash-modal">
    <div class="cash-modal-content">
        <div class="cash-header">
            <h2><i class="fas fa-money-bill-wave"></i> Bayaran Tunai Pending</h2>
            <div class="amount">RM <span id="cash_amount">0.00</span></div>
        </div>
        <div class="cash-body">
            <div class="code-display">
                <p style="margin-bottom: 10px; font-weight: 600;"><i class="fas fa-barcode"></i> KOD BAYARAN ANDA</p>
                <div class="code" id="cash_payment_code">-</div>
            </div>
            <div class="qr-container">
                <h4><i class="fas fa-qrcode"></i> QR Code</h4>
                <p style="color: #666; margin-bottom: 15px;">Scan kod ini untuk pembayaran</p>
                <div id="qrcode"></div>
            </div>
            <div class="barcode-container">
                <h4><i class="fas fa-barcode"></i> Barcode</h4>
                <p style="color: #666; margin-bottom: 15px;">Tunjukkan kod ini di kaunter</p>
                <svg id="barcode"></svg>
            </div>
            <div class="download-buttons">
                <button class="btn-download btn-download-qr" onclick="downloadQRCode()"><i class="fas fa-download"></i> Download QR Code</button>
                <button class="btn-download btn-download-barcode" onclick="downloadBarcode()"><i class="fas fa-download"></i> Download Barcode</button>
            </div>
            <div class="info-box">
                <h4 style="color: var(--warning); margin-bottom: 20px;"><i class="fas fa-info-circle"></i> Maklumat Penting</h4>
                <div class="info-item"><i class="fas fa-clock"></i><div><strong>Tempoh:</strong> Sila bayar dalam masa 3 hari</div></div>
                <div class="info-item"><i class="fas fa-map-marker-alt"></i><div><strong>Lokasi:</strong> Pejabat Khairat Masjid Shuhada</div></div>
                <div class="info-item"><i class="fas fa-mobile-alt"></i><div><strong>Tunjukkan:</strong> QR Code atau Barcode kepada kakitangan</div></div>
            </div>
            <div class="action-buttons">
                <button class="btn-action btn-primary" onclick="closeCashModal()"><i class="fas fa-check-circle"></i> Tutup</button>
            </div>
        </div>
    </div>
</div>

<script>
// ============================================
// 1. ENHANCED FONT SIZE CONTROLLER (SAMA SEPERTI TUNTUTAN)
// ============================================
let currentFontSize = 1;

function changeFontSize(action) {
    const buttons = document.querySelectorAll('.font-controller-btn');
    const label = document.querySelector('.font-controller-label');
    
    if (action === 'increase' && currentFontSize < 1.5) {
        currentFontSize += 0.1;
        buttons[2].style.transform = 'scale(1.1)';
        setTimeout(() => buttons[2].style.transform = '', 200);
    } else if (action === 'decrease' && currentFontSize > 0.8) {
        currentFontSize -= 0.1;
        buttons[0].style.transform = 'scale(1.1)';
        setTimeout(() => buttons[0].style.transform = '', 200);
    } else if (action === 'reset') {
        currentFontSize = 1;
        buttons[1].style.transform = 'scale(1.1)';
        setTimeout(() => buttons[1].style.transform = '', 200);
    } else {
        return;
    }
    
    document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
    localStorage.setItem('dashboardFontSize', currentFontSize);
    
    // Update label dengan feedback visual
    if (label) {
        label.textContent = `Saiz: ${(currentFontSize * 100).toFixed(0)}%`;
        label.style.color = currentFontSize > 1 ? '#f4d03f' : 
                           currentFontSize < 1 ? '#97be5a' : 'white';
    }
}

// Load saved font size dan update label
window.addEventListener('DOMContentLoaded', function() {
    const savedSize = localStorage.getItem('dashboardFontSize');
    const label = document.querySelector('.font-controller-label');
    
    if (savedSize) {
        currentFontSize = parseFloat(savedSize);
        document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
    }
    
    // Update font size label
    if (label) {
        label.textContent = `Saiz: ${(currentFontSize * 100).toFixed(0)}%`;
        label.style.color = currentFontSize > 1 ? '#f4d03f' : 
                           currentFontSize < 1 ? '#97be5a' : 'white';
    }
    
    // ... (rest of your existing DOMContentLoaded code)
});

// ============================================
// 2. WELCOME MODAL POPUP
// ============================================
function closeWelcome() {
    const overlay = document.querySelector('.welcome-overlay');
    if (overlay) { 
        overlay.style.animation = 'fadeOut 0.3s forwards'; 
        setTimeout(() => { 
            overlay.style.display = 'none'; 
        }, 300); 
    }
}

// Add fadeOut animation
const style = document.createElement('style');
style.textContent = `
    @keyframes fadeOut {
        from { opacity: 1; }
        to { opacity: 0; }
    }
`;
document.head.appendChild(style);

// ============================================
// 3. VIEW ALL TRANSACTIONS MODAL
// ============================================
function openModal() { 
    const modal = document.getElementById('transactionModal');
    if (modal) {
        modal.style.display = 'block'; 
        document.body.style.overflow = 'hidden';
        
        // Smooth fade in
        modal.style.opacity = '0';
        setTimeout(() => {
            modal.style.transition = 'opacity 0.3s';
            modal.style.opacity = '1';
        }, 10);
    }
}

function closeModal() { 
    const modal = document.getElementById('transactionModal');
    if (modal) {
        modal.style.transition = 'opacity 0.3s';
        modal.style.opacity = '0';
        
        setTimeout(() => {
            modal.style.display = 'none'; 
            document.body.style.overflow = 'auto';
        }, 300);
    }
}

// ============================================
// 4. CASH PAYMENT MODAL (QR & BARCODE)
// ============================================
function showPendingCashBarcode(paymentCode, amount) {
    const modal = document.getElementById('cashModal');
    if (!modal) {
        alert('❌ Ralat: Modal tidak dijumpai!');
        return;
    }
    
    // Set amount and code
    document.getElementById('cash_amount').textContent = amount.toFixed(2);
    document.getElementById('cash_payment_code').textContent = paymentCode;
    
    // Clear previous QR code
    const qrcodeDiv = document.getElementById('qrcode');
    qrcodeDiv.innerHTML = '';
    
    // Generate QR Code
    try {
        new QRCode(qrcodeDiv, { 
            text: paymentCode, 
            width: 200, 
            height: 200, 
            colorDark: '#2c5f2d', 
            colorLight: '#ffffff', 
            correctLevel: QRCode.CorrectLevel.H 
        });
    } catch (error) {
        console.error('Ralat QR Code:', error);
        alert('❌ Gagal menjana kod QR. Sila cuba lagi.');
        return;
    }
    
    // Generate Barcode
    try {
        JsBarcode('#barcode', paymentCode, { 
            format: 'CODE128', 
            width: 2, 
            height: 80, 
            displayValue: true, 
            fontSize: 16, 
            textMargin: 5 
        });
    } catch (error) {
        console.error('Ralat Barcode:', error);
        alert('❌ Gagal menjana barcode. Sila cuba lagi.');
        return;
    }
    
    // Show modal with fade in
    modal.style.display = 'block';
    modal.style.opacity = '0';
    setTimeout(() => {
        modal.style.transition = 'opacity 0.3s';
        modal.style.opacity = '1';
    }, 10);
}

function closeCashModal() { 
    const modal = document.getElementById('cashModal');
    if (modal) {
        modal.style.transition = 'opacity 0.3s';
        modal.style.opacity = '0';
        
        setTimeout(() => {
            modal.style.display = 'none';
        }, 300);
    }
}

// ============================================
// 5. DOWNLOAD QR CODE
// ============================================
function downloadQRCode() {
    const qrCanvas = document.querySelector('#qrcode canvas');
    if (qrCanvas) {
        try {
            const url = qrCanvas.toDataURL('image/png');
            const link = document.createElement('a');
            const paymentCode = document.getElementById('cash_payment_code').textContent;
            link.download = 'QRCode-Bayaran-' + paymentCode + '.png';
            link.href = url; 
            link.click();
            
            // Success notification
            setTimeout(() => {
                alert('✅ Kod QR berjaya dimuat turun!');
            }, 100);
        } catch (error) {
            console.error('Ralat muat turun:', error);
            alert('❌ Gagal memuat turun kod QR. Sila cuba lagi.');
        }
    } else {
        alert('❌ Kod QR tidak dijumpai!');
    }
}

// ============================================
// 6. DOWNLOAD BARCODE
// ============================================
function downloadBarcode() {
    const barcodeSvg = document.getElementById('barcode');
    if (!barcodeSvg) {
        alert('❌ Barcode tidak dijumpai!');
        return;
    }
    
    try {
        const svgData = new XMLSerializer().serializeToString(barcodeSvg);
        const canvas = document.createElement('canvas');
        const ctx = canvas.getContext('2d');
        const img = new Image();
        
        img.onload = function() {
            canvas.width = img.width; 
            canvas.height = img.height;
            ctx.drawImage(img, 0, 0);
            
            const url = canvas.toDataURL('image/png');
            const link = document.createElement('a');
            const paymentCode = document.getElementById('cash_payment_code').textContent;
            link.download = 'Barcode-Bayaran-' + paymentCode + '.png';
            link.href = url; 
            link.click();
            
            // Success notification
            setTimeout(() => {
                alert('✅ Barcode berjaya dimuat turun!');
            }, 100);
        };
        
        img.onerror = function() {
            alert('❌ Gagal memproses barcode. Sila cuba lagi.');
        };
        
        img.src = 'data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(svgData)));
    } catch (error) {
        console.error('Ralat muat turun barcode:', error);
        alert('❌ Gagal memuat turun barcode. Sila cuba lagi.');
    }
}

// ============================================
// 7. TOGGLE SIDEBAR (MOBILE)
// ============================================
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    
    if (sidebar && overlay) {
        sidebar.classList.toggle('active');
        overlay.classList.toggle('active');
    }
}

// ============================================
// 8. CLOSE MODAL ON OUTSIDE CLICK
// ============================================
window.onclick = function(event) {
    const transactionModal = document.getElementById('transactionModal');
    const cashModal = document.getElementById('cashModal');
    
    if (event.target === transactionModal) {
        closeModal();
    }
    
    if (event.target === cashModal) {
        closeCashModal();
    }
}

// ============================================
// 9. CLOSE MODAL ON ESC KEY
// ============================================
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeModal();
        closeCashModal();
    }
});

// ============================================
// 10. AUTO-HIDE SIDEBAR ON MOBILE
// ============================================
document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.querySelector('.menu-toggle');
    
    if (window.innerWidth <= 768 && sidebar.classList.contains('active')) {
        if (!sidebar.contains(event.target) && !menuToggle.contains(event.target)) {
            toggleSidebar();
        }
    }
});

// ============================================
// 11. AUTO-REFRESH PROFILE IMAGE
// ============================================
setInterval(function() {
    const profileImg = document.getElementById('sidebar-profile-img');
    if (profileImg) {
        const currentSrc = profileImg.src.split('?')[0];
        profileImg.src = currentSrc + '?t=' + new Date().getTime();
    }
}, 5000);

// ============================================
// 12. HIJRI DATE & TIME
// ============================================
async function getHijriDateFromAPI() {
    try {
        const now = new Date();
        const day = String(now.getDate()).padStart(2, '0');
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const year = now.getFullYear();
        
        const response = await fetch(`https://api.aladhan.com/v1/gToH/${day}-${month}-${year}`);
        const data = await response.json();
        
        if(data.code === 200) {
            const hijri = data.data.hijri;
            const monthMapping = { 
                'Muḥarram': 'Muharram', 
                'Ṣafar': 'Safar', 
                'Rabīʿ al-awwal': 'Rabiulawal', 
                'Rabīʿ al-thānī': 'Rabiulakhir', 
                'Jumādá al-ūlá': 'Jamadilawal', 
                'Jumādá al-ākhirah': 'Jamadilakhir', 
                'Rajab': 'Rejab', 
                'Shaʿbān': 'Syaaban', 
                'Ramaḍān': 'Ramadan', 
                'Shawwāl': 'Syawal', 
                'Dhū al-Qaʿdah': 'Zulkaedah', 
                'Dhū al-Ḥijjah': 'Zulhijjah' 
            };
            const monthName = monthMapping[hijri.month.en] || hijri.month.en;
            return { 
                day: hijri.day, 
                monthEn: monthName, 
                year: hijri.year 
            };
        }
    } catch(error) { 
        console.log('API gagal, gunakan fallback'); 
    }
    return getFallbackHijriDate();
}

function getFallbackHijriDate() {
    const date = new Date();
    const hijriYear = Math.floor((date.getFullYear() - 622) * 1.030684);
    const hijriMonthNames = [
        'Muharram', 'Safar', 'Rabiulawal', 'Rabiulakhir', 
        'Jamadilawal', 'Jamadilakhir', 'Rejab', 'Syaaban', 
        'Ramadan', 'Syawal', 'Zulkaedah', 'Zulhijjah'
    ];
    const totalDays = Math.floor((date.getFullYear() - 622) * 365.2422);
    const hijriMonth = (Math.floor(totalDays / 29.5) % 12);
    const hijriDay = Math.floor((totalDays % 29.5)) + 1;
    
    return { 
        day: hijriDay > 29 ? 1 : hijriDay, 
        monthEn: hijriMonthNames[hijriMonth], 
        year: hijriYear 
    };
}

async function updateDateTime() {
    const now = new Date();
    const days = ['Ahad', 'Isnin', 'Selasa', 'Rabu', 'Khamis', 'Jumaat', 'Sabtu'];
    const months = [
        'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 
        'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'
    ];
    
    const gregorianElem = document.getElementById('gregorianDate');
    const hijriElem = document.getElementById('hijriDate');
    const timeElem = document.getElementById('timeDisplay');
    
    if (gregorianElem) {
        gregorianElem.innerHTML = `<i class="fas fa-calendar-day"></i> ${days[now.getDay()]}, ${now.getDate()} ${months[now.getMonth()]} ${now.getFullYear()}`;
    }
    
    if(hijriElem && (!window.hijriDateCached || window.lastHijriUpdate !== now.getDate())) {
        const hijri = await getHijriDateFromAPI();
        window.hijriDateCached = hijri;
        window.lastHijriUpdate = now.getDate();
        hijriElem.innerHTML = `<i class="fas fa-moon"></i> ${hijri.day} ${hijri.monthEn} ${hijri.year} Hijrah`;
    }
    
    if (timeElem) {
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const seconds = String(now.getSeconds()).padStart(2, '0');
        timeElem.innerHTML = `<i class="fas fa-clock"></i> ${hours}:${minutes}:${seconds}`;
    }
}

// Initialize
updateDateTime();
setInterval(updateDateTime, 1000);

// ============================================
// 13. AUTO-HIDE ALERTS
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert-box');
    
    alerts.forEach(function(alert) {
        setTimeout(function() {
            alert.style.transition = 'opacity 0.5s, transform 0.5s';
            alert.style.opacity = '0';
            alert.style.transform = 'translateY(-20px)';
            
            setTimeout(function() {
                alert.style.display = 'none';
            }, 500);
        }, 5000);
    });
});

// ============================================
// SYSTEM READY
// ============================================
console.log('✅ e-Khairat System Ready');
console.log('📍 Halaman: Halaman Utama Ahli');
console.log('🔧 Font Controller Enhanced sama seperti halaman tuntutan');
console.log('🎨 Design konsisten: gradient emas + animasi pulse');
</script>
</body>
</html>