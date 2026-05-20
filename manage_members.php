<?php
session_start();
// Semak sama ada sesi wujud dan role adalah admin
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    header("Location: index.php");
    exit;
}

// Tetapkan nilai dari sesi
$nama_admin = htmlspecialchars($_SESSION['nama'] ?? 'Pentadbir'); 
$id_admin = $_SESSION['id'] ?? 'A001'; 

// Sambungan ke Pangkalan Data
require_once __DIR__ . '/config.php';
$message = '';
$message_type = '';

if ($conn->connect_error) {
    die("Sambungan Gagal: " . $conn->connect_error);
}

// Handle Delete Member
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $stmt = $conn->prepare("DELETE FROM users WHERE id_user = ? AND role = 'ahli'");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $message = "Ahli berjaya dipadam!";
        $message_type = "success";
        
        // Log aktiviti
        $aktiviti = "Padam Ahli";
        $keterangan = "Admin telah memadam ahli ID: $id";
        $ip = $_SERVER['REMOTE_ADDR'];
        $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
        $log_stmt->bind_param("isss", $id_admin, $aktiviti, $keterangan, $ip);
        $log_stmt->execute();
    } else {
        $message = "Ralat: " . $conn->error;
        $message_type = "error";
    }
    $stmt->close();
}

// Handle Activate Member
if (isset($_POST['activate_member'])) {
    $id = intval($_POST['member_id']);
    
    $stmt = $conn->prepare("UPDATE users SET status_keahlian = 'Aktif' WHERE id_user = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $message = "Ahli berjaya diaktifkan!";
        $message_type = "success";
        
        // Log aktiviti
        $aktiviti = "Aktifkan Ahli";
        $keterangan = "Admin mengaktifkan ahli ID: $id";
        $ip = $_SERVER['REMOTE_ADDR'];
        $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
        $log_stmt->bind_param("isss", $id_admin, $aktiviti, $keterangan, $ip);
        $log_stmt->execute();
    } else {
        $message = "Ralat: " . $conn->error;
        $message_type = "error";
    }
    $stmt->close();
}

// Handle Status Update
if (isset($_POST['update_status'])) {
    $id = intval($_POST['member_id']);
    $status = $_POST['status'];
    
    $stmt = $conn->prepare("UPDATE users SET status_keahlian = ? WHERE id_user = ?");
    $stmt->bind_param("si", $status, $id);
    
    if ($stmt->execute()) {
        $message = "Status ahli berjaya dikemaskini!";
        $message_type = "success";
        
        // Log aktiviti
        $aktiviti = "Kemaskini Status Ahli";
        $keterangan = "Admin mengubah status ahli ID: $id kepada $status";
        $ip = $_SERVER['REMOTE_ADDR'];
        $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
        $log_stmt->bind_param("isss", $id_admin, $aktiviti, $keterangan, $ip);
        $log_stmt->execute();
    } else {
        $message = "Ralat: " . $conn->error;
        $message_type = "error";
    }
    $stmt->close();
}

// Handle Add New Member
if (isset($_POST['add_member'])) {
    $nama = $_POST['nama'];
    $no_kp = $_POST['no_kp'];
    $kata_laluan = hash('sha256', $_POST['kata_laluan']);
    $alamat = $_POST['alamat'];
    $tarikh_lahir = $_POST['tarikh_lahir'];
    $no_telefon = $_POST['no_telefon'];
    $status_perkahwinan = $_POST['status_perkahwinan'];
    
    // Check if IC already exists
    $check = $conn->prepare("SELECT id_user FROM users WHERE no_kp = ?");
    $check->bind_param("s", $no_kp);
    $check->execute();
    $check->store_result();
    
    if ($check->num_rows > 0) {
        $message = "No. Kad Pengenalan sudah wujud dalam sistem!";
        $message_type = "error";
    } else {
        // Insert into users with "Belum Aktif" status
$stmt = $conn->prepare("INSERT INTO users (nama, no_kp, kata_laluan, role, status_keahlian) VALUES (?, ?, ?, 'ahli', 'Belum Aktif')");
        $stmt->bind_param("sss", $nama, $no_kp, $kata_laluan);
        
        if ($stmt->execute()) {
            $new_id = $stmt->insert_id;
            
            // Insert into ahli
            $stmt2 = $conn->prepare("INSERT INTO ahli (id_ahli, alamat, tarikh_lahir, no_telefon, status_perkahwinan) VALUES (?, ?, ?, ?, ?)");
            $stmt2->bind_param("issss", $new_id, $alamat, $tarikh_lahir, $no_telefon, $status_perkahwinan);
            $stmt2->execute();
            
            $message = "Ahli baru berjaya didaftarkan!";
            $message_type = "success";
            
            // Log aktiviti
            $aktiviti = "Daftar Ahli Baru";
            $keterangan = "Admin mendaftarkan ahli baru: $nama (IC: $no_kp)";
            $ip = $_SERVER['REMOTE_ADDR'];
            $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
            $log_stmt->bind_param("isss", $id_admin, $aktiviti, $keterangan, $ip);
            $log_stmt->execute();
        } else {
            $message = "Ralat: " . $conn->error;
            $message_type = "error";
        }
    }
    $check->close();
}

// Handle Edit Member
if (isset($_POST['edit_member'])) {
    $id = intval($_POST['member_id']);
    $nama = $_POST['nama'];
    $no_kp = $_POST['no_kp'];
    $alamat = $_POST['alamat'];
    $tarikh_lahir = $_POST['tarikh_lahir'];
    $no_telefon = $_POST['no_telefon'];
    $status_perkahwinan = $_POST['status_perkahwinan'];
    $status_keahlian = $_POST['status_keahlian'];
    
    // Update users table
    $stmt = $conn->prepare("UPDATE users SET nama = ?, no_kp = ?, status_keahlian = ? WHERE id_user = ?");
    $stmt->bind_param("sssi", $nama, $no_kp, $status_keahlian, $id);
    
    if ($stmt->execute()) {
        // Update ahli table
        $stmt2 = $conn->prepare("UPDATE ahli SET alamat = ?, tarikh_lahir = ?, no_telefon = ?, status_perkahwinan = ? WHERE id_ahli = ?");
        $stmt2->bind_param("ssssi", $alamat, $tarikh_lahir, $no_telefon, $status_perkahwinan, $id);
        $stmt2->execute();
        
        $message = "Maklumat ahli berjaya dikemaskini!";
        $message_type = "success";
        
        // Log aktiviti
        $aktiviti = "Kemaskini Maklumat Ahli";
        $keterangan = "Admin mengemaskini maklumat ahli: $nama (ID: $id)";
        $ip = $_SERVER['REMOTE_ADDR'];
        $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
        $log_stmt->bind_param("isss", $id_admin, $aktiviti, $keterangan, $ip);
        $log_stmt->execute();
    } else {
        $message = "Ralat: " . $conn->error;
        $message_type = "error";
    }
}

// Search and Filter
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// PENTING: Hanya paparkan data jika status filter dipilih
if (!empty($status_filter)) {
    $query = "SELECT u.id_user, u.nama, u.no_kp, u.status_keahlian, u.tarikh_daftar,
              a.alamat, a.tarikh_lahir, a.no_telefon, a.status_perkahwinan
              FROM users u
              LEFT JOIN ahli a ON u.id_user = a.id_ahli
              WHERE u.role = 'ahli'
              AND u.status_keahlian = '$status_filter'";
    
    if (!empty($search)) {
        $query .= " AND (u.nama LIKE '%$search%' OR u.no_kp LIKE '%$search%')";
    }
    
    $query .= " ORDER BY u.tarikh_daftar DESC";
    
    $result = $conn->query($query);
} else {
    // Jika tiada status filter, buat result kosong
    $result = null;
}

// Statistics
$total_ahli = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli'")->fetch_assoc()['total'];
$ahli_aktif = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND status_keahlian='Aktif'")->fetch_assoc()['total'];
$ahli_belum_aktif = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND status_keahlian='Belum Aktif'")->fetch_assoc()['total'];
$ahli_tidak_aktif = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND status_keahlian='Tidak Aktif'")->fetch_assoc()['total'];
$current_page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Urus Ahli - e-Khairat Masjid Shuhada</title>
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
        /* ENHANCED FONT CONTROLLER - SAMA SEPERTI DASHBOARD ADMIN */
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

        /* Sidebar */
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

        /* Main Content */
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

        /* Alert Messages */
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
    grid-template-columns: repeat(4, 1fr);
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
.stat-card.danger::before { background: linear-gradient(90deg, #ef4444, #f87171); }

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
            margin-bottom: 20px;
        }

        .stat-card.primary .stat-icon {
            background: linear-gradient(135deg, #2c5f2d, #4caf50);
            color: white;
        }

        .stat-card.success .stat-icon {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: white;
        }

        .stat-card.danger .stat-icon {
            background: linear-gradient(135deg, #ef4444, #f87171);
            color: white;
        }

        .stat-card.warning .stat-icon {
    background: linear-gradient(135deg, #f59e0b, #fbbf24);
    color: white;
}
        .stat-label {
            font-size: calc(0.9rem * var(--font-size-multiplier));
            color: #4b5563;
            margin-bottom: 10px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-value {
            font-size: calc(2.5rem * var(--font-size-multiplier));
            font-weight: 800;
            color: #1f2937;
            line-height: 1;
        }

        /* Control Bar */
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
            justify-content: space-between;
            border: 2px solid rgba(226, 232, 240, 0.8);
        }

        .search-box {
            flex: 1;
            min-width: 300px;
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
            min-width: 180px;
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

        /* Table */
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

        .status-badge.aktif {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            color: #065f46;
        }

        .status-badge.tidak-aktif {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            color: #991b1b;
        }

        .status-badge.belum-aktif {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        /* Modal */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.7);
            backdrop-filter: blur(5px);
            z-index: 4000;
            justify-content: center;
            align-items: center;
            animation: fadeIn 0.3s;
        }

        .modal.show {
            display: flex;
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
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 120px;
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

    .stats-grid {
        grid-template-columns: repeat(2, 1fr);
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

            .stats-grid {
                grid-template-columns: 1fr;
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

            .action-buttons {
                flex-direction: column;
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

<!-- Main Content -->
<div class="main-content">
    <div class="main-header">
        <div class="bismillah">بسم الله الرحمن الرحيم</div>
        <h1><i class="fas fa-users"></i> Urus Ahli</h1>
        <p>Pengurusan Keahlian e-Khairat Masjid Shuhada</p>
    </div>

    <?php if ($message): ?>
        <div class="alert <?= $message_type ?>">
            <i class="fas fa-<?= $message_type == 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <span><?= $message ?></span>
        </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card primary">
            <div class="stat-icon">
                <i class="fas fa-users"></i>
            </div>
            <div class="stat-label">Jumlah Ahli</div>
            <div class="stat-value"><?= number_format($total_ahli) ?></div>
        </div>

        <div class="stat-card success">
            <div class="stat-icon">
                <i class="fas fa-user-check"></i>
            </div>
            <div class="stat-label">Ahli Aktif</div>
            <div class="stat-value"><?= number_format($ahli_aktif) ?></div>
        </div>

        <div class="stat-card warning">
    <div class="stat-icon">
        <i class="fas fa-user-clock"></i>
    </div>
    <div class="stat-label">Belum Aktif</div>
    <div class="stat-value"><?= number_format($ahli_belum_aktif) ?></div>
</div>

        <div class="stat-card danger">
            <div class="stat-icon">
                <i class="fas fa-user-times"></i>
            </div>
            <div class="stat-label">Tidak Aktif</div>
            <div class="stat-value"><?= number_format($ahli_tidak_aktif) ?></div>
        </div>
    </div>

    <!-- Control Bar -->
    <div class="control-bar">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <form method="GET" style="display: contents;">
                <input type="text" name="search" placeholder="Cari nama atau No. K/P..." value="<?= htmlspecialchars($search) ?>" onchange="this.form.submit()">
            </form>
        </div>

        <form method="GET" style="display: contents;">
            <?php if (!empty($search)): ?>
                <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
            <?php endif; ?>
           <select name="status" class="filter-select" onchange="this.form.submit()" required>
    <option value="">-- Pilih Status Ahli --</option>
    <option value="Aktif" <?= $status_filter == 'Aktif' ? 'selected' : '' ?>>✅ Aktif</option>
    <option value="Belum Aktif" <?= $status_filter == 'Belum Aktif' ? 'selected' : '' ?>>⏳ Belum Aktif</option>
    <option value="Tidak Aktif" <?= $status_filter == 'Tidak Aktif' ? 'selected' : '' ?>>❌ Tidak Aktif</option>
</select>
        </form>

        <button class="btn btn-primary" onclick="openModal('addModal')">
            <i class="fas fa-user-plus"></i> Tambah Ahli Baru
        </button>
    </div>

    <!-- Members Table -->
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Bil</th>
                    <th>Nama</th>
                    <th>No. K/P</th>
                    <th>No. Telefon</th>
                    <th>Alamat</th>
                    <th>Tarikh Lahir</th>
                    <th>Status</th>
                    <th>Tarikh Daftar</th>
                    <th>Tindakan</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $bil = 1;
                // Jika tiada status filter dipilih, tunjuk mesej arahan
                if (empty($status_filter)):
                ?>
                    <tr>
                        <td colspan="9" style="text-align: center; padding: 80px 20px;">
                            <i class="fas fa-filter" style="font-size: 5rem; color: var(--gold); display: block; margin-bottom: 25px; opacity: 0.5;"></i>
                            <h3 style="color: var(--primary); font-size: 1.5rem; margin-bottom: 15px; font-weight: 700;">Sila Pilih Status Ahli</h3>
                            <p style="color: var(--text-light); font-size: 1.1rem; margin-bottom: 20px;">
                                Untuk memaparkan senarai ahli, sila pilih status keahlian daripada menu pilihan di atas.
                            </p>
                            <div style="display: flex; gap: 15px; justify-content: center; margin-top: 30px;">
                                <div style="padding: 15px 25px; background: linear-gradient(135deg, #d1fae5, #a7f3d0); border-radius: 12px; border-left: 4px solid var(--success);">
                                    <i class="fas fa-user-check" style="color: #065f46; margin-right: 8px;"></i>
                                    <strong style="color: #065f46;">Aktif</strong>
                                </div>
                                <div style="padding: 15px 25px; background: linear-gradient(135deg, #fef3c7, #fde68a); border-radius: 12px; border-left: 4px solid var(--warning);">
    <i class="fas fa-user-clock" style="color: #92400e; margin-right: 8px;"></i>
    <strong style="color: #92400e;">Belum Aktif</strong>
</div>
                                <div style="padding: 15px 25px; background: linear-gradient(135deg, #fee2e2, #fecaca); border-radius: 12px; border-left: 4px solid var(--danger);">
                                    <i class="fas fa-user-times" style="color: #991b1b; margin-right: 8px;"></i>
                                    <strong style="color: #991b1b;">Tidak Aktif</strong>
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
                        <td><?= htmlspecialchars($row['no_telefon'] ?? '-') ?></td>
                        <td><?= htmlspecialchars(substr($row['alamat'] ?? '-', 0, 40)) ?><?= strlen($row['alamat'] ?? '') > 40 ? '...' : '' ?></td>
                        <td><?= $row['tarikh_lahir'] ? date('d/m/Y', strtotime($row['tarikh_lahir'])) : '-' ?></td>
                        <td>
                            <span class="status-badge <?= strtolower(str_replace(' ', '-', $row['status_keahlian'])) ?>">
                                <?= $row['status_keahlian'] ?>
                            </span>
                        </td>
                        <td><?= date('d/m/Y', strtotime($row['tarikh_daftar'])) ?></td>
                        <td>
    <div class="action-buttons">
        <?php if ($row['status_keahlian'] == 'Belum Aktif'): ?>
            <form method="POST" style="display: inline;" onsubmit="return confirm('Adakah anda pasti mahu mengaktifkan ahli ini?');">
                <input type="hidden" name="member_id" value="<?= $row['id_user'] ?>">
                <button type="submit" name="activate_member" class="btn btn-success btn-sm">
                    <i class="fas fa-check-circle"></i> Aktifkan
                </button>
            </form>
        <?php endif; ?>
        <button class="btn btn-warning btn-sm" onclick="openEditModal(<?= htmlspecialchars(json_encode($row)) ?>)">
            <i class="fas fa-edit"></i> Kemaskini
        </button>
        <button class="btn btn-danger btn-sm" onclick="confirmDelete(<?= $row['id_user'] ?>, '<?= htmlspecialchars($row['nama']) ?>')">
            <i class="fas fa-trash"></i> Padam
        </button>
    </div>
</td>
                    </tr>
                <?php 
                    endwhile;
                else:
                ?>
                    <tr>
                        <td colspan="9" style="text-align: center; padding: 60px 20px;">
                            <i class="fas fa-users" style="font-size: 4rem; color: #cbd5e0; display: block; margin-bottom: 20px; opacity: 0.3;"></i>
                            <p style="color: #718096; font-size: 1.1rem; font-weight: 500;">
                                Tiada rekod ahli <?= $status_filter ?> dijumpai
                            </p>
                            <?php if (!empty($search)): ?>
                                <p style="color: #a0aec0; margin-top: 10px;">
                                    Tiada hasil untuk carian: <strong>"<?= htmlspecialchars($search) ?>"</strong>
                                </p>
                                <p style="color: #a0aec0;">Cuba ubah kata kunci carian anda</p>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Member Modal -->
<div id="addModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-user-plus"></i> Tambah Ahli Baru</h2>
            <button class="close-modal" onclick="closeModal('addModal')">&times;</button>
        </div>
        <form method="POST">
            <div class="form-group">
                <label>Nama Penuh <span>*</span></label>
                <input type="text" name="nama" required placeholder="Contoh: Ahmad bin Abdullah">
            </div>

            <div class="form-group">
                <label>No. Kad Pengenalan <span>*</span></label>
                <input type="text" name="no_kp" required placeholder="Contoh: 900101-01-1234" pattern="[0-9]{6}-[0-9]{2}-[0-9]{4}">
            </div>

            <div class="form-group">
                <label>Kata Laluan <span>*</span></label>
                <input type="password" name="kata_laluan" required placeholder="Minimum 6 karakter" minlength="6">
            </div>

            <div class="form-group">
                <label>Alamat <span>*</span></label>
                <textarea name="alamat" required placeholder="Alamat lengkap termasuk poskod dan negeri"></textarea>
            </div>

            <div class="form-group">
                <label>Tarikh Lahir <span>*</span></label>
                <input type="date" name="tarikh_lahir" required>
            </div>

            <div class="form-group">
                <label>No. Telefon</label>
                <input type="text" name="no_telefon" placeholder="Contoh: 012-3456789">
            </div>

            <div class="form-group">
                <label>Status Perkahwinan <span>*</span></label>
                <select name="status_perkahwinan" required>
                    <option value="">-- Pilih Status --</option>
                    <option value="Bujang">Bujang</option>
                    <option value="Berkahwin">Berkahwin</option>
                    <option value="Duda">Duda</option>
                    <option value="Janda">Janda</option>
                </select>
            </div>

            <div class="form-actions">
                <button type="button" class="btn btn-danger" onclick="closeModal('addModal')">
                    <i class="fas fa-times"></i> Batal
                </button>
                <button type="submit" name="add_member" class="btn btn-primary">
                    <i class="fas fa-save"></i> Simpan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Member Modal -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-edit"></i> Kemaskini Maklumat Ahli</h2>
            <button class="close-modal" onclick="closeModal('editModal')">&times;</button>
        </div>
        <form method="POST" id="editForm">
            <input type="hidden" name="member_id" id="edit_member_id">

            <div class="form-group">
                <label>Nama Penuh <span>*</span></label>
                <input type="text" name="nama" id="edit_nama" required>
            </div>

            <div class="form-group">
                <label>No. Kad Pengenalan <span>*</span></label>
                <input type="text" name="no_kp" id="edit_no_kp" required pattern="[0-9]{6}-[0-9]{2}-[0-9]{4}">
            </div>

            <div class="form-group">
                <label>Alamat <span>*</span></label>
                <textarea name="alamat" id="edit_alamat" required></textarea>
            </div>

            <div class="form-group">
                <label>Tarikh Lahir <span>*</span></label>
                <input type="date" name="tarikh_lahir" id="edit_tarikh_lahir" required>
            </div>

            <div class="form-group">
                <label>No. Telefon</label>
                <input type="text" name="no_telefon" id="edit_no_telefon">
            </div>

            <div class="form-group">
                <label>Status Perkahwinan <span>*</span></label>
                <select name="status_perkahwinan" id="edit_status_perkahwinan" required>
                    <option value="Bujang">Bujang</option>
                    <option value="Berkahwin">Berkahwin</option>
                    <option value="Duda">Duda</option>
                    <option value="Janda">Janda</option>
                </select>
            </div>

            <div class="form-group">
    <label>Status Keahlian <span>*</span></label>
    <select name="status_keahlian" id="edit_status_keahlian" required>
        <option value="Belum Aktif">Belum Aktif</option>
        <option value="Aktif">Aktif</option>
        <option value="Tidak Aktif">Tidak Aktif</option>
    </select>
</div>

            <div class="form-actions">
                <button type="button" class="btn btn-danger" onclick="closeModal('editModal')">
                    <i class="fas fa-times"></i> Batal
                </button>
                <button type="submit" name="edit_member" class="btn btn-primary">
                    <i class="fas fa-save"></i> Kemaskini
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// Font Size Controller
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
}

// Load saved font size
window.addEventListener('DOMContentLoaded', function() {
  const savedSize = localStorage.getItem('adminFontSize');
  if (savedSize) {
    currentFontSize = parseFloat(savedSize);
    document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
  }
});

// Toggle Sidebar untuk Mobile
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    
    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
}

// Modal Functions
function openModal(modalId) {
    document.getElementById(modalId).classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
    document.body.style.overflow = 'auto';
}

// Open Edit Modal with data
function openEditModal(data) {
    document.getElementById('edit_member_id').value = data.id_user;
    document.getElementById('edit_nama').value = data.nama;
    document.getElementById('edit_no_kp').value = data.no_kp;
    document.getElementById('edit_alamat').value = data.alamat || '';
    document.getElementById('edit_tarikh_lahir').value = data.tarikh_lahir || '';
    document.getElementById('edit_no_telefon').value = data.no_telefon || '';
    document.getElementById('edit_status_perkahwinan').value = data.status_perkahwinan || 'Bujang';
    document.getElementById('edit_status_keahlian').value = data.status_keahlian;
    
    openModal('editModal');
}

// Confirm Delete
function confirmDelete(id, nama) {
    if (confirm(`⚠️ AMARAN!\n\nAdakah anda pasti mahu memadam ahli "${nama}"?\n\nTindakan ini tidak boleh dibatalkan dan akan memadam semua rekod berkaitan ahli ini!`)) {
        window.location.href = `manage_members.php?delete=${id}`;
    }
}

// Close modal when clicking outside
window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('show');
        document.body.style.overflow = 'auto';
    }
}

// Close sidebar when clicking outside on mobile
document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.querySelector('.menu-toggle');
    
    if (window.innerWidth <= 768 && sidebar.classList.contains('active')) {
        if (!sidebar.contains(event.target) && !menuToggle.contains(event.target)) {
            toggleSidebar();
        }
    }
});

// Auto-hide alert after 5 seconds
setTimeout(function() {
    const alert = document.querySelector('.alert');
    if (alert) {
        alert.style.opacity = '0';
        alert.style.transform = 'translateY(-20px)';
        setTimeout(() => alert.remove(), 300);
    }
}, 5000);
</script>

</body>
</html>