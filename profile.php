<?php
session_start();

// Semak sama ada sesi wujud dan role adalah ahli
if (!isset($_SESSION['id']) || $_SESSION['role'] != "ahli") {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/config.php';

$id_ahli = $_SESSION['id'];
$mesej = "";
$mesej_jenis = "";

// Tentukan menu aktif berdasarkan halaman semasa
$current_page = basename($_SERVER['PHP_SELF']);

// Ambil maklumat pengguna dari database
$stmt = $conn->prepare("SELECT u.*, a.alamat, a.no_telefon FROM users u LEFT JOIN ahli a ON u.id_user = a.id_ahli WHERE u.id_user = ?");
$stmt->bind_param("i", $id_ahli);
$stmt->execute();
$result = $stmt->get_result();
$user_data = $result->fetch_assoc();
$stmt->close();

// Ambil maklumat waris - DIPERBAIKI: Guna id_user
$waris_query = $conn->prepare("SELECT * FROM waris WHERE id_user = ?");
$waris_query->bind_param("i", $id_ahli);
$waris_query->execute();
$waris_result = $waris_query->get_result();
$waris_data = $waris_result->fetch_assoc();
$waris_query->close();

// Ambil maklumat bayaran terkini
$payment_query = $conn->prepare("SELECT * FROM bayaran WHERE id_ahli = ? ORDER BY tahun DESC, bulan DESC LIMIT 1");
$payment_query->bind_param("i", $id_ahli);
$payment_query->execute();
$latest_payment = $payment_query->get_result()->fetch_assoc();
$payment_query->close();

// Kira jumlah tunggakan
$tunggakan_query = $conn->prepare("SELECT COUNT(*) as total_tunggakan FROM bayaran WHERE id_ahli = ? AND status = 'pending'");
$tunggakan_query->bind_param("i", $id_ahli);
$tunggakan_query->execute();
$tunggakan_result = $tunggakan_query->get_result()->fetch_assoc();
$tunggakan_query->close();

$total_tunggakan = $tunggakan_result['total_tunggakan'];

// Proses upload gambar profil
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_FILES['profile_image'])) {
    $target_dir = "uploads/profile/";
    
    // Buat folder jika belum wujud
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    
    $file_extension = strtolower(pathinfo($_FILES["profile_image"]["name"], PATHINFO_EXTENSION));
    $new_filename = $id_ahli . "_" . time() . "." . $file_extension;
    $target_file = $target_dir . $new_filename;
    
    $allowed_types = array('jpg', 'jpeg', 'png', 'gif');
    $max_size = 5 * 1024 * 1024; // 5MB
    
    if (!in_array($file_extension, $allowed_types)) {
        $mesej = "Hanya fail JPG, JPEG, PNG & GIF dibenarkan!";
        $mesej_jenis = "error";
    } elseif ($_FILES["profile_image"]["size"] > $max_size) {
        $mesej = "Saiz fail terlalu besar! Maksimum 5MB.";
        $mesej_jenis = "error";
    } else {
        if (move_uploaded_file($_FILES["profile_image"]["tmp_name"], $target_file)) {
            // Update database dengan path gambar baru
            $stmt = $conn->prepare("UPDATE users SET profile_image = ? WHERE id_user = ?");
            $stmt->bind_param("si", $new_filename, $id_ahli);
            
            if ($stmt->execute()) {
                $mesej = "Gambar profil berjaya dikemaskini!";
                $mesej_jenis = "success";
                $user_data['profile_image'] = $new_filename;
            } else {
                $mesej = "Ralat menyimpan gambar: " . $conn->error;
                $mesej_jenis = "error";
            }
            $stmt->close();
        } else {
            $mesej = "Ralat upload gambar!";
            $mesej_jenis = "error";
        }
    }
}

// Proses kemaskini maklumat profil
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_profile'])) {
    $no_telefon = trim($_POST['no_telefon']);
    $alamat = trim($_POST['alamat']);
    $kata_laluan_lama = $_POST['kata_laluan_lama'] ?? '';
    $kata_laluan_baru = $_POST['kata_laluan_baru'] ?? '';
    $kata_laluan_confirm = $_POST['kata_laluan_confirm'] ?? '';
    
    // Update ahli table
    $stmt_ahli = $conn->prepare("UPDATE ahli SET no_telefon = ?, alamat = ? WHERE id_ahli = ?");
    $stmt_ahli->bind_param("ssi", $no_telefon, $alamat, $id_ahli);
    $ahli_updated = $stmt_ahli->execute();
    $stmt_ahli->close();
    
    // Jika mahu tukar password
    if (!empty($kata_laluan_lama) && !empty($kata_laluan_baru)) {
        $hashed_old = hash('sha256', $kata_laluan_lama);
        
        if ($hashed_old !== $user_data['kata_laluan']) {
            $mesej = "Kata laluan lama tidak betul!";
            $mesej_jenis = "error";
        } elseif ($kata_laluan_baru !== $kata_laluan_confirm) {
            $mesej = "Kata laluan baru tidak sepadan!";
            $mesej_jenis = "error";
        } elseif (strlen($kata_laluan_baru) < 4) {
            $mesej = "Kata laluan baru minimum 4 aksara!";
            $mesej_jenis = "error";
        } else {
            $hashed_new = hash('sha256', $kata_laluan_baru);
            $stmt = $conn->prepare("UPDATE users SET kata_laluan = ? WHERE id_user = ?");
            $stmt->bind_param("si", $hashed_new, $id_ahli);
            
            if ($stmt->execute() && $ahli_updated) {
                $mesej = "Profil dan kata laluan berjaya dikemaskini!";
                $mesej_jenis = "success";
                $user_data['no_telefon'] = $no_telefon;
                $user_data['alamat'] = $alamat;
            } else {
                $mesej = "Ralat kemaskini: " . $conn->error;
                $mesej_jenis = "error";
            }
            $stmt->close();
        }
    } else {
        // Update tanpa tukar password
        if ($ahli_updated) {
            $mesej = "Profil berjaya dikemaskini!";
            $mesej_jenis = "success";
            $user_data['no_telefon'] = $no_telefon;
            $user_data['alamat'] = $alamat;
        } else {
            $mesej = "Ralat kemaskini: " . $conn->error;
            $mesej_jenis = "error";
        }
    }
}

// Proses kemaskini maklumat waris - DIPERBAIKI: Guna id_user
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_waris'])) {
    $nama_waris = trim($_POST['nama_waris']);
    $no_kp_waris = trim($_POST['no_kp_waris']);
    $hubungan = trim($_POST['hubungan']);
    
    // Validate inputs
    if (empty($nama_waris) || empty($no_kp_waris) || empty($hubungan)) {
        $mesej = "Sila isi semua maklumat waris!";
        $mesej_jenis = "error";
    } elseif (!preg_match('/^[0-9]{6}-[0-9]{2}-[0-9]{4}$/', $no_kp_waris) && 
               !preg_match('/^[0-9]{12}$/', $no_kp_waris)) {
        $mesej = "Format No. Kad Pengenalan Waris tidak sah! Gunakan format 123456-12-1234 atau 123456789012";
        $mesej_jenis = "error";
    } else {
        // Check if waris record exists - DIPERBAIKI: Guna id_user
        $check_query = $conn->prepare("SELECT id_waris FROM waris WHERE id_user = ?");
        $check_query->bind_param("i", $id_ahli);
        $check_query->execute();
        $exists = $check_query->get_result()->num_rows > 0;
        $check_query->close();
        
        if ($exists) {
            // Update existing waris record - DIPERBAIKI: Guna id_user
            $stmt = $conn->prepare("UPDATE waris SET nama_waris = ?, no_kp_waris = ?, hubungan = ? WHERE id_user = ?");
            $stmt->bind_param("sssi", $nama_waris, $no_kp_waris, $hubungan, $id_ahli);
        } else {
            // Insert new waris record - DIPERBAIKI: Guna id_user
            $stmt = $conn->prepare("INSERT INTO waris (id_user, nama_waris, no_kp_waris, hubungan) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("isss", $id_ahli, $nama_waris, $no_kp_waris, $hubungan);
        }
        
        if ($stmt->execute()) {
            $mesej = "Maklumat waris berjaya dikemaskini!";
            $mesej_jenis = "success";
            // Update local waris data
            $waris_data = [
                'nama_waris' => $nama_waris,
                'no_kp_waris' => $no_kp_waris,
                'hubungan' => $hubungan
            ];
        } else {
            $mesej = "Ralat kemaskini waris: " . $conn->error;
            $mesej_jenis = "error";
        }
        $stmt->close();
    }
}

$conn->close();

// Set profile image path
$profile_image_path = !empty($user_data['profile_image']) ? 'uploads/profile/' . $user_data['profile_image'] : 'assets/images/logo masjid.png';

// Format tarikh bayaran terakhir
$tarikh_bayaran = '-';
$status_bayaran = 'Tiada Rekod';
if ($latest_payment) {
    $bulan_array = ['', 'Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    $bulan_nama = $latest_payment['bulan_dipilih'] ?? ($latest_payment['bulan'] > 0 ? $bulan_array[$latest_payment['bulan']] : '-');
    $tarikh_bayaran = $bulan_nama . ' ' . ($latest_payment['tahun'] ?? date('Y'));
    $status_bayaran = $latest_payment['status'];
}

// Default waris data jika tiada
if (!$waris_data) {
    $waris_data = [
        'nama_waris' => '',
        'no_kp_waris' => '',
        'hubungan' => ''
    ];
}
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - e-Khairat</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Scheherazade+New:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --primary: #2c5f2d;      
            --secondary: #97be5a;     
            --gold: #d4af37;          
            --blue: #1e3a5f;          
            --light-bg: #f8f9fa;      
            --dark: #1a1a1a;
            --text-dark: #2d3748;
            --text-light: #718096;
            --white: #ffffff;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --sidebar-width: 280px;
            --font-size-multiplier: 1;
        }

        /* ============================================ */
        /* ENHANCED FONT CONTROLLER - SAMA SEPERTI DASHBOARDAHLI */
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

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, rgba(248, 249, 250, 0.95) 0%, rgba(233, 236, 239, 0.95) 100%), 
                        url('assets/images/corak.png');
            background-size: cover;
            background-position: center;
            background-attachment: fixed;
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            font-size: calc(16px * var(--font-size-multiplier));
            transition: font-size 0.3s ease;
        }

        /* Sidebar - DISERAGAMKAN */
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
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.2);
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
            transition: all 0.3s;
            cursor: pointer;
            border: 1px solid rgba(255,255,255,0.15);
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
            color: var(--dark);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
            flex-shrink: 0;
            overflow: hidden;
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
            overflow-y: auto;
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
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
        }

        /* Main Content */
        .main-content {
            flex-grow: 1;
            margin-left: var(--sidebar-width);
            padding: 40px;
            position: relative;
            z-index: 1;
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
            color: var(--text-light);
            font-size: calc(1.05rem * var(--font-size-multiplier));
        }

        /* Alert Message */
        .message {
            padding: 18px 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 15px;
            animation: slideIn 0.5s ease-out;
            backdrop-filter: blur(10px);
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateX(-20px);
            }
            to {
                opacity: 1;
                transform: translateX(0);
            }
        }

        .message.success {
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: var(--success);
        }

        .message.error {
            background: rgba(239, 68, 68, 0.15);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: var(--danger);
        }

        .message i {
            font-size: calc(1.5rem * var(--font-size-multiplier));
        }

        /* Profile Container */
        .profile-container {
            display: grid;
            grid-template-columns: 1fr 2fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        /* Profile Card */
        .profile-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(20px);
            padding: 40px;
            border-radius: 24px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.8);
            text-align: center;
            animation: fadeIn 0.6s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .profile-image-container {
            position: relative;
            width: 200px;
            height: 200px;
            margin: 0 auto 25px;
        }

        .profile-image {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 5px solid var(--gold);
            box-shadow: 0 8px 24px rgba(212, 175, 55, 0.4);
        }

        .profile-image-overlay {
            position: absolute;
            bottom: 10px;
            right: 10px;
            background: var(--gold);
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.5);
        }

        .profile-image-overlay:hover {
            background: #f4d03f;
            transform: scale(1.1);
        }

        .profile-image-overlay i {
            color: var(--dark);
            font-size: calc(1.3rem * var(--font-size-multiplier));
        }

        #profile_image_input {
            display: none;
        }

        .profile-name {
            font-size: calc(1.8rem * var(--font-size-multiplier));
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 8px;
        }

        .profile-id {
            color: var(--text-light);
            font-size: calc(0.95rem * var(--font-size-multiplier));
            margin-bottom: 20px;
        }

        .profile-status {
            display: inline-block;
            padding: 8px 20px;
            background: rgba(16, 185, 129, 0.15);
            color: var(--success);
            border-radius: 20px;
            font-weight: 600;
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        .profile-stats {
            margin-top: 30px;
            padding-top: 25px;
            border-top: 2px solid #e2e8f0;
        }

        .stat-item {
            display: flex;
            justify-content: space-between;
            padding: 12px 0;
            border-bottom: 1px solid #f1f5f9;
        }

        .stat-item:last-child {
            border-bottom: none;
        }

        .stat-label {
            color: var(--text-light);
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        .stat-value {
            font-weight: 700;
            color: var(--primary);
        }

        .stat-value.success {
            color: var(--success);
        }

        .stat-value.danger {
            color: var(--danger);
        }

        .waris-info {
            margin-top: 25px;
            padding-top: 25px;
            border-top: 2px solid #e2e8f0;
        }

        .waris-info h4 {
            color: var(--primary);
            font-size: calc(1.1rem * var(--font-size-multiplier));
            margin-bottom: 15px;
            text-align: left;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .waris-info h4 i {
            color: var(--gold);
        }

        .waris-details {
            background: rgba(30, 58, 95, 0.05);
            padding: 18px;
            border-radius: 10px;
            border-left: 4px solid var(--blue);
            text-align: left;
        }

        .waris-detail {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid rgba(30, 58, 95, 0.1);
        }

        .waris-detail:last-child {
            margin-bottom: 0;
            padding-bottom: 0;
            border-bottom: none;
        }

        .waris-label {
            color: var(--text-light);
            font-weight: 600;
            font-size: calc(0.85rem * var(--font-size-multiplier));
        }

        .waris-value {
            color: var(--primary);
            font-weight: 600;
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        .payment-alert {
            margin-top: 20px;
            padding: 15px;
            border-radius: 10px;
            text-align: left;
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        .payment-alert.success {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: var(--success);
        }

        .payment-alert.danger {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: var(--danger);
        }

        .payment-alert i {
            margin-right: 8px;
        }

        /* Edit Form Container */
        .edit-form-container {
            display: grid;
            grid-template-columns: 1fr;
            gap: 30px;
        }

        /* Edit Form Card */
        .edit-form-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(20px);
            padding: 40px;
            border-radius: 24px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.8);
            animation: fadeIn 0.6s ease-out 0.2s both;
        }

        .section-title {
            font-size: calc(1.5rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 25px;
            padding-bottom: 12px;
            border-bottom: 3px solid var(--gold);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 20px;
        }

        .form-grid-2 {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .form-group {
            margin-bottom: 5px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--text-dark);
            font-size: calc(0.95rem * var(--font-size-multiplier));
        }

        .form-group label i {
            color: var(--primary);
            margin-right: 8px;
        }

        .required {
            color: var(--danger);
        }

        .input-wrapper {
            position: relative;
        }

        .input-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
            font-size: calc(1.1rem * var(--font-size-multiplier));
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 14px 14px 14px 45px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
            background: #f8f9fa;
        }

        .form-group select {
            padding-left: 45px;
            cursor: pointer;
        }

        .form-group textarea {
            padding: 14px;
            min-height: 100px;
            resize: vertical;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary);
            background: var(--white);
            box-shadow: 0 0 0 4px rgba(44, 95, 45, 0.1);
        }

        .form-group input:disabled {
            background: #e9ecef;
            cursor: not-allowed;
            color: var(--text-light);
        }

        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: var(--text-light);
            transition: 0.3s;
        }

        .toggle-password:hover {
            color: var(--primary);
        }

        .info-note {
            background: rgba(212, 175, 55, 0.1);
            padding: 12px 18px;
            border-radius: 8px;
            border-left: 4px solid var(--gold);
            margin-bottom: 20px;
            font-size: calc(0.9rem * var(--font-size-multiplier));
            color: var(--text-dark);
        }

        .info-note i {
            color: var(--gold);
            margin-right: 8px;
        }

        .btn-submit {
            width: 100%;
            padding: 16px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            color: var(--white);
            border: none;
            border-radius: 12px;
            font-size: calc(1.05rem * var(--font-size-multiplier));
            font-weight: 700;
            cursor: pointer;
            box-shadow: 0 6px 20px rgba(44, 95, 45, 0.3);
            transition: all 0.3s;
            margin-top: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
        }

        .btn-submit:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(44, 95, 45, 0.4);
        }

        .btn-warning {
            background: linear-gradient(135deg, var(--warning) 0%, #f59e0b 100%);
        }

        /* Tabs Navigation - BOLD & CLEAR FOR OLDER USERS */
        .tabs {
            display: flex;
            gap: 12px;
            margin-bottom: 30px;
            border-bottom: 3px solid #cbd5e1;
            padding-bottom: 12px;
        }

        .tab-btn {
            padding: 16px 28px;
            background: #f1f5f9;
            border: 2px solid #cbd5e1;
            border-radius: 10px;
            font-size: calc(1.05rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--text-dark);
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 10px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .tab-btn i {
            font-size: calc(1.3rem * var(--font-size-multiplier));
        }

        .tab-btn:hover {
            background: #e2e8f0;
            color: var(--primary);
            border-color: var(--primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(44, 95, 45, 0.2);
        }

        .tab-btn.active {
            background: var(--primary);
            color: var(--white);
            border-color: var(--primary);
            box-shadow: 0 6px 18px rgba(44, 95, 45, 0.4);
            transform: scale(1.03);
        }

        .tab-content {
            display: none;
            animation: fadeIn 0.5s ease;
        }

        .tab-content.active {
            display: block;
        }

        /* Mobile Menu Toggle */
        .menu-toggle {
            display: none;
            position: fixed;
            top: 20px;
            left: 20px;
            z-index: 1100;
            background: var(--primary);
            color: var(--white);
            padding: 12px;
            border-radius: 10px;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
            border: none;
            font-size: calc(1.2rem * var(--font-size-multiplier));
        }

        /* Responsive */
        @media (max-width: 1024px) {
            .profile-container {
                grid-template-columns: 1fr;
            }

            .form-grid-2 {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
                padding: 24px;
            }

            .main-header h1 {
                font-size: calc(2rem * var(--font-size-multiplier));
            }

            .profile-image-container {
                width: 150px;
                height: 150px;
            }

            .tabs {
                flex-direction: column;
                gap: 10px;
            }

            .tab-btn {
                width: 100%;
                justify-content: center;
                font-size: calc(1.05rem * var(--font-size-multiplier));
                padding: 16px 24px;
            }

            .menu-toggle {
                display: block;
            }
        }
    </style>

</head>
<body>

<?php
$nama_ahli     = htmlspecialchars($user_data['nama']);
$profile_image = $profile_image_path;
require 'sidebar.php';
?>

<div class="main-content">
    
    <div class="main-header">
        <div class="bismillah">بِسْمِ اللهِ الرَّحْمٰنِ الرَّحِيْمِ</div>
        <h1>Profil Saya</h1>
        <p>Kemaskini maklumat peribadi dan tetapan akaun anda</p>
    </div>

    <?php if (!empty($mesej)): ?>
    <div class="message <?= $mesej_jenis ?>">
        <i class="fas fa-<?= $mesej_jenis == 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
        <div><?= $mesej ?></div>
    </div>
    <?php endif; ?>

    <!-- Tabs Navigation -->
    <div class="tabs">
        <button class="tab-btn active" onclick="showTab('profil-tab')">
            <i class="fas fa-user"></i> Profil Peribadi
        </button>
        <button class="tab-btn" onclick="showTab('waris-tab')">
            <i class="fas fa-users"></i> Maklumat Waris
        </button>
        <button class="tab-btn" onclick="showTab('password-tab')">
            <i class="fas fa-lock"></i> Kata Laluan
        </button>
    </div>

    <div class="profile-container">
        
        <!-- Profile Card (Left Side) -->
        <div class="profile-card">
            <form id="upload_form" method="POST" enctype="multipart/form-data">
                <div class="profile-image-container">
                    <img src="<?= $profile_image_path ?>?t=<?= time() ?>" alt="Profile" class="profile-image" id="profile_img">
                    <div class="profile-image-overlay" onclick="triggerFileInput()">
                        <i class="fas fa-camera"></i>
                    </div>
                    <input type="file" id="profile_image_input" name="profile_image" accept="image/*" onchange="previewImage(this)">
                </div>
            </form>
            
            <div class="profile-name"><?= htmlspecialchars($user_data['nama']) ?></div>
            <div class="profile-id">ID: <?= htmlspecialchars($user_data['id_user']) ?></div>
            <div class="profile-status">
                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($user_data['status_keahlian']) ?>
            </div>
            
            <div class="profile-stats">
                <div class="stat-item">
                    <span class="stat-label"><i class="fas fa-id-card"></i> No. KP</span>
                    <span class="stat-value"><?= htmlspecialchars($user_data['no_kp']) ?></span>
                </div>
                <div class="stat-item">
                    <span class="stat-label"><i class="fas fa-calendar-check"></i> Bayaran Terakhir</span>
                    <span class="stat-value <?= $status_bayaran == 'berjaya' ? 'success' : 'danger' ?>">
                        <?= htmlspecialchars($tarikh_bayaran) ?>
                    </span>
                </div>
                <div class="stat-item">
                    <span class="stat-label"><i class="fas fa-exclamation-triangle"></i> Tunggakan</span>
                    <span class="stat-value <?= $total_tunggakan > 0 ? 'danger' : 'success' ?>">
                        <?= $total_tunggakan ?> bulan
                    </span>
                </div>
                <div class="stat-item">
                    <span class="stat-label"><i class="fas fa-calendar-alt"></i> Tarikh Daftar</span>
                    <span class="stat-value"><?= date('d/m/Y', strtotime($user_data['tarikh_daftar'])) ?></span>
                </div>
            </div>

            <!-- Waris Information Section -->
            <div class="waris-info">
                <h4><i class="fas fa-users"></i> Maklumat Waris</h4>
                <?php if (!empty($waris_data['nama_waris'])): ?>
                <div class="waris-details">
                    <div class="waris-detail">
                        <span class="waris-label">Nama Waris:</span>
                        <span class="waris-value"><?= htmlspecialchars($waris_data['nama_waris']) ?></span>
                    </div>
                    <div class="waris-detail">
                        <span class="waris-label">No. KP Waris:</span>
                        <span class="waris-value"><?= htmlspecialchars($waris_data['no_kp_waris']) ?></span>
                    </div>
                    <div class="waris-detail">
                        <span class="waris-label">Hubungan:</span>
                        <span class="waris-value"><?= htmlspecialchars($waris_data['hubungan']) ?></span>
                    </div>
                </div>
                <?php else: ?>
                <div class="waris-details">
                    <div style="text-align: center; color: var(--text-light); padding: 10px;">
                        <i class="fas fa-info-circle" style="font-size: 2rem; margin-bottom: 10px; display: block;"></i>
                        <span>Tiada maklumat waris direkodkan</span>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($total_tunggakan > 0): ?>
            <div class="payment-alert danger">
                <i class="fas fa-exclamation-circle"></i>
                <strong>Peringatan:</strong> Anda mempunyai <?= $total_tunggakan ?> bulan tunggakan. Sila buat bayaran segera!
            </div>
            <?php else: ?>
            <div class="payment-alert success">
                <i class="fas fa-check-circle"></i>
                <strong>Status Baik:</strong> Tiada tunggakan bayaran. Terima kasih!
            </div>
            <?php endif; ?>
        </div>

        <!-- Edit Form Container (Right Side) -->
        <div class="edit-form-container">
            
            <!-- Tab 1: Profil Peribadi -->
            <div class="tab-content active" id="profil-tab">
                <div class="edit-form-card">
                    <h2 class="section-title">
                        <i class="fas fa-edit"></i> Kemaskini Maklumat Peribadi
                    </h2>

                    <div class="info-note">
                        <i class="fas fa-info-circle"></i>
                        <strong>Nota:</strong> Anda boleh kemaskini No. Telefon dan Alamat. Maklumat lain tidak boleh diubah.
                    </div>

                    <form method="POST">
                        <div class="form-grid">
                            <!-- Nama (Read-only) -->
                            <div class="form-group">
                                <label><i class="fas fa-user"></i> Nama Penuh</label>
                                <div class="input-wrapper">
                                    <i class="input-icon fas fa-user"></i>
                                    <input type="text" value="<?= htmlspecialchars($user_data['nama']) ?>" disabled>
                                </div>
                            </div>

                            <!-- No KP (Read-only) -->
                            <div class="form-group">
                                <label><i class="fas fa-id-card"></i> No. Kad Pengenalan</label>
                                <div class="input-wrapper">
                                    <i class="input-icon fas fa-id-card"></i>
                                    <input type="text" value="<?= htmlspecialchars($user_data['no_kp']) ?>" disabled>
                                </div>
                            </div>

                            <!-- No Telefon (Editable) -->
                            <div class="form-group">
                                <label><i class="fas fa-phone"></i> No. Telefon <span class="required">*</span></label>
                                <div class="input-wrapper">
                                    <i class="input-icon fas fa-phone"></i>
                                    <input type="text" name="no_telefon" value="<?= htmlspecialchars($user_data['no_telefon'] ?? '') ?>" placeholder="019-1234567" required>
                                </div>
                            </div>

                            <!-- Alamat (Editable) -->
                            <div class="form-group">
                                <label><i class="fas fa-map-marker-alt"></i> Alamat Lengkap <span class="required">*</span></label>
                                <textarea name="alamat" placeholder="Masukkan alamat lengkap anda..." required><?= htmlspecialchars($user_data['alamat'] ?? '') ?></textarea>
                            </div>
                        </div>

                        <input type="hidden" name="update_profile" value="1">
                        
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-save"></i> Simpan Kemaskini
                        </button>
                    </form>
                </div>
            </div>

            <!-- Tab 2: Maklumat Waris -->
            <div class="tab-content" id="waris-tab">
                <div class="edit-form-card">
                    <h2 class="section-title">
                        <i class="fas fa-users"></i> Kemaskini Maklumat Waris
                    </h2>

                    <div class="info-note">
                        <i class="fas fa-info-circle"></i>
                        <strong>Penting:</strong> Maklumat waris diperlukan untuk proses tuntutan khairat.
                    </div>

                    <form method="POST">
                        <div class="form-grid">
                            <!-- Nama Waris -->
                            <div class="form-group">
                                <label><i class="fas fa-user-friends"></i> Nama Waris <span class="required">*</span></label>
                                <div class="input-wrapper">
                                    <i class="input-icon fas fa-user-friends"></i>
                                    <input type="text" name="nama_waris" value="<?= htmlspecialchars($waris_data['nama_waris'] ?? '') ?>" placeholder="Nama penuh waris" required>
                                </div>
                            </div>

                            <!-- No KP Waris -->
                            <div class="form-group">
                                <label><i class="fas fa-id-card"></i> No. Kad Pengenalan Waris <span class="required">*</span></label>
                                <div class="input-wrapper">
                                    <i class="input-icon fas fa-id-card"></i>
                                    <input type="text" name="no_kp_waris" value="<?= htmlspecialchars($waris_data['no_kp_waris'] ?? '') ?>" placeholder="Format: 123456-12-1234" required pattern="[0-9]{6}-[0-9]{2}-[0-9]{4}|[0-9]{12}" title="Gunakan format 123456-12-1234 atau 123456789012">
                                </div>
                                <small style="display: block; margin-top: 5px; color: var(--text-light); font-size: 0.8rem;">
                                    <i class="fas fa-info-circle"></i> Contoh: 123456-12-1234 atau 123456789012
                                </small>
                            </div>

                            <!-- Hubungan -->
                            <div class="form-group">
                                <label><i class="fas fa-heart"></i> Hubungan dengan Waris <span class="required">*</span></label>
                                <div class="input-wrapper">
                                    <i class="input-icon fas fa-heart"></i>
                                    <select name="hubungan" required>
                                        <option value="">Pilih Hubungan</option>
                                        <option value="Suami" <?= ($waris_data['hubungan'] ?? '') == 'Suami' ? 'selected' : '' ?>>Suami</option>
                                        <option value="Isteri" <?= ($waris_data['hubungan'] ?? '') == 'Isteri' ? 'selected' : '' ?>>Isteri</option>
                                        <option value="Bapa" <?= ($waris_data['hubungan'] ?? '') == 'Bapa' ? 'selected' : '' ?>>Bapa</option>
                                        <option value="Ibu" <?= ($waris_data['hubungan'] ?? '') == 'Ibu' ? 'selected' : '' ?>>Ibu</option>
                                        <option value="Anak" <?= ($waris_data['hubungan'] ?? '') == 'Anak' ? 'selected' : '' ?>>Anak</option>
                                        <option value="Adik-beradik" <?= ($waris_data['hubungan'] ?? '') == 'Adik-beradik' ? 'selected' : '' ?>>Adik-beradik</option>
                                        <option value="Saudara" <?= ($waris_data['hubungan'] ?? '') == 'Saudara' ? 'selected' : '' ?>>Saudara</option>
                                        <option value="Lain-lain" <?= ($waris_data['hubungan'] ?? '') == 'Lain-lain' ? 'selected' : '' ?>>Lain-lain</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <input type="hidden" name="update_waris" value="1">
                        
                        <button type="submit" class="btn-submit btn-warning">
                            <i class="fas fa-user-check"></i> Simpan Maklumat Waris
                        </button>
                    </form>
                </div>
            </div>

            <!-- Tab 3: Kata Laluan -->
            <div class="tab-content" id="password-tab">
                <div class="edit-form-card">
                    <h2 class="section-title">
                        <i class="fas fa-lock"></i> Tukar Kata Laluan
                    </h2>

                    <div class="info-note">
                        <i class="fas fa-shield-alt"></i>
                        Pastikan kata laluan baru anda selamat dan mudah diingati.
                    </div>

                    <form method="POST">
                        <div class="form-grid">
                            <!-- Kata Laluan Lama -->
                            <div class="form-group">
                                <label><i class="fas fa-key"></i> Kata Laluan Lama</label>
                                <div class="input-wrapper">
                                    <i class="input-icon fas fa-lock"></i>
                                    <input type="password" name="kata_laluan_lama" id="kata_laluan_lama" placeholder="Masukkan kata laluan lama">
                                    <span class="toggle-password" onclick="togglePassword('kata_laluan_lama', 'toggleIcon1')">
                                        <i id="toggleIcon1" class="fas fa-eye"></i>
                                    </span>
                                </div>
                            </div>

                            <!-- Kata Laluan Baru -->
                            <div class="form-group">
                                <label><i class="fas fa-key"></i> Kata Laluan Baru</label>
                                <div class="input-wrapper">
                                    <i class="input-icon fas fa-lock"></i>
                                    <input type="password" name="kata_laluan_baru" id="kata_laluan_baru" placeholder="Masukkan kata laluan baru (min. 4 aksara)">
                                    <span class="toggle-password" onclick="togglePassword('kata_laluan_baru', 'toggleIcon2')">
                                        <i id="toggleIcon2" class="fas fa-eye"></i>
                                    </span>
                                </div>
                            </div>

                            <!-- Sahkan Kata Laluan -->
                            <div class="form-group">
                                <label><i class="fas fa-key"></i> Sahkan Kata Laluan Baru</label>
                                <div class="input-wrapper">
                                    <i class="input-icon fas fa-lock"></i>
                                    <input type="password" name="kata_laluan_confirm" id="kata_laluan_confirm" placeholder="Sahkan kata laluan baru">
                                    <span class="toggle-password" onclick="togglePassword('kata_laluan_confirm', 'toggleIcon3')">
                                        <i id="toggleIcon3" class="fas fa-eye"></i>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <input type="hidden" name="no_telefon" value="<?= htmlspecialchars($user_data['no_telefon'] ?? '') ?>">
                        <input type="hidden" name="alamat" value="<?= htmlspecialchars($user_data['alamat'] ?? '') ?>">
                        <input type="hidden" name="update_profile" value="1">
                        
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-key"></i> Tukar Kata Laluan
                        </button>
                    </form>
                </div>
            </div>

        </div>

    </div>

</div>

<script>
// ============================================
// ENHANCED FONT SIZE CONTROLLER - SAMA SEPERTI DASHBOARDAHLI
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
    localStorage.setItem('profileFontSize', currentFontSize);
    
    // Update label dengan feedback visual
    if (label) {
        label.textContent = `Saiz: ${(currentFontSize * 100).toFixed(0)}%`;
        label.style.color = currentFontSize > 1 ? '#f4d03f' : 
                           currentFontSize < 1 ? '#97be5a' : 'white';
    }
}

// Load saved font size dan update label
window.addEventListener('DOMContentLoaded', function() {
    const savedSize = localStorage.getItem('profileFontSize');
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
});

// ============================================
// OTHER FUNCTIONS
// ============================================

// Tab Navigation
function showTab(tabId) {
    // Hide all tabs
    document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.remove('active');
    });
    
    // Show selected tab
    document.getElementById(tabId).classList.add('active');
    
    // Update tab buttons
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    
    // Activate clicked button
    event.currentTarget.classList.add('active');
}

// Profile Image Upload
function triggerFileInput() {
    document.getElementById('profile_image_input').click();
}

function previewImage(input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        
        // Validate size
        if (file.size > 5 * 1024 * 1024) {
            alert('❌ Saiz fail terlalu besar! Maksimum 5MB sahaja.');
            input.value = '';
            return;
        }
        
        // Validate type
        const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        const fileType = file.type;
        
        if (!allowedTypes.includes(fileType)) {
            alert('❌ Format fail tidak sah! Hanya JPG, PNG atau GIF dibenarkan.');
            input.value = '';
            return;
        }
        
        if (confirm('✅ Muat naik gambar profil ini?')) {
            const reader = new FileReader();
            reader.onload = function(e) {
                document.getElementById('profile_img').src = e.target.result;
                const navAvatar = document.querySelector('.user-avatar img');
                if (navAvatar) {
                    navAvatar.src = e.target.result;
                }
            }
            reader.readAsDataURL(file);
            
            // Auto submit
            document.getElementById('upload_form').submit();
        } else {
            input.value = '';
        }
    }
}

// Toggle Password Visibility
function togglePassword(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
    
    if (input.type === "password") {
        input.type = "text";
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        input.type = "password";
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}

// Toggle Sidebar
function toggleSidebar() {
    const sidebar = document.querySelector('.sidebar');
    sidebar.classList.toggle('active');
}

// Profile Form Validation
document.addEventListener('DOMContentLoaded', function() {
    const profileForms = document.querySelectorAll('form');
    
    profileForms.forEach(function(form) {
        form.addEventListener('submit', function(e) {
            // Password change validation
            const oldPassword = document.getElementById('kata_laluan_lama');
            const newPassword = document.getElementById('kata_laluan_baru');
            const confirmPassword = document.getElementById('kata_laluan_confirm');
            
            if (oldPassword && (oldPassword.value || newPassword.value || confirmPassword.value)) {
                if (!oldPassword.value) {
                    alert('❌ Sila masukkan kata laluan lama!');
                    oldPassword.focus();
                    e.preventDefault();
                    return false;
                }
                
                if (!newPassword.value) {
                    alert('❌ Sila masukkan kata laluan baru!');
                    newPassword.focus();
                    e.preventDefault();
                    return false;
                }
                
                if (newPassword.value.length < 4) {
                    alert('❌ Kata laluan baru mestilah sekurang-kurangnya 4 aksara!');
                    newPassword.focus();
                    e.preventDefault();
                    return false;
                }
                
                if (newPassword.value !== confirmPassword.value) {
                    alert('❌ Kata laluan baru tidak sepadan!');
                    confirmPassword.focus();
                    e.preventDefault();
                    return false;
                }
            }
            
            // Waris form validation
            const namaWaris = document.querySelector('input[name="nama_waris"]');
            const noKpWaris = document.querySelector('input[name="no_kp_waris"]');
            const hubungan = document.querySelector('select[name="hubungan"]');
            
            if (form.querySelector('input[name="update_waris"]')) {
                if (!namaWaris.value.trim() || !noKpWaris.value.trim() || !hubungan.value) {
                    alert('❌ Sila lengkapkan semua maklumat waris!');
                    e.preventDefault();
                    return false;
                }
                
                // Validate IC format
                const icPattern = /^[0-9]{6}-[0-9]{2}-[0-9]{4}$|^[0-9]{12}$/;
                if (!icPattern.test(noKpWaris.value.trim())) {
                    alert('❌ Format No. Kad Pengenalan tidak sah!\nGunakan format: 123456-12-1234 atau 123456789012');
                    noKpWaris.focus();
                    e.preventDefault();
                    return false;
                }
                
                if (!confirm('✅ Simpan maklumat waris ini?')) {
                    e.preventDefault();
                    return false;
                }
            }
        });
    });
});

// Auto-hide messages
setTimeout(function() {
    const message = document.querySelector('.message');
    if (message) {
        message.style.transition = 'opacity 0.5s';
        message.style.opacity = '0';
        setTimeout(() => message.remove(), 500);
    }
}, 5000);

// Format No KP input
document.addEventListener('DOMContentLoaded', function() {
    const noKpInput = document.querySelector('input[name="no_kp_waris"]');
    if (noKpInput) {
        noKpInput.addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            
            if (value.length > 6) {
                value = value.substring(0, 6) + '-' + value.substring(6);
            }
            if (value.length > 9) {
                value = value.substring(0, 9) + '-' + value.substring(9);
            }
            if (value.length > 14) {
                value = value.substring(0, 14);
            }
            
            e.target.value = value;
        });
    }
});

console.log('✅ Profile Page Ready');
console.log('🔧 Font Controller Enhanced - SAMA SEPERTI DASHBOARDAHLI');
console.log('🎨 Design: Gradient emas + animasi pulse konsisten');
</script>
</body>
</html>