<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    header("Location: index.php");
    exit;
}

$nama_admin = htmlspecialchars($_SESSION['nama'] ?? 'Pentadbir');
$id_admin = $_SESSION['id'];
require_once __DIR__ . '/config.php';

// Check if connection successful
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$current_page = basename($_SERVER['PHP_SELF']);
$success_message = '';
$error_message = '';

// Auto-create is_ketua_admin column if not exists
$check_column = $conn->query("SHOW COLUMNS FROM users LIKE 'is_ketua_admin'");
if ($check_column->num_rows == 0) {
    // Column doesn't exist, create it
    $conn->query("ALTER TABLE users ADD COLUMN is_ketua_admin TINYINT(1) DEFAULT 0 AFTER role");
    
    // Set first admin as Ketua Admin
    $conn->query("UPDATE users SET is_ketua_admin = 1 WHERE id_user = 1 AND role = 'admin'");
    
    $success_message = "Sistem telah dikemaskini dengan peranan Ketua Pentadbir!";
}

// Check if current admin is Ketua Admin
$is_ketua_admin = false;
$ketua_admin_check = $conn->query("SELECT is_ketua_admin FROM users WHERE id_user='$id_admin'");
if ($ketua_admin_check && $ketua_admin_check->num_rows > 0) {
    $ketua_data = $ketua_admin_check->fetch_assoc();
    $is_ketua_admin = ($ketua_data['is_ketua_admin'] == 1);
}

// AJAX Response Handler
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: application/json');
    
    // Handle activate admin
    if (isset($_POST['action']) && $_POST['action'] == 'activate_admin') {
        $admin_id_activate = $conn->real_escape_string($_POST['admin_id']);
        
        $conn->query("UPDATE users SET status_keahlian='Aktif' WHERE id_user='$admin_id_activate' AND role='admin'");
        
        // Log activity
        $conn->query("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) 
                      VALUES ('$id_admin', 'Aktifkan Admin', 'Admin ID $admin_id_activate diaktifkan semula')");
        
        echo json_encode(['success' => true, 'message' => 'Admin berjaya diaktifkan semula!']);
        exit;
    }
    
    // Handle deactivate admin
    if (isset($_POST['action']) && $_POST['action'] == 'deactivate_admin') {
        $admin_id_deactivate = $conn->real_escape_string($_POST['admin_id']);
        
        if ($admin_id_deactivate == $id_admin) {
            echo json_encode(['success' => false, 'message' => 'Anda tidak boleh menyahaktifkan akaun sendiri!']);
            exit;
        }
        
        // Check if trying to deactivate Ketua Admin
        $check_ketua = $conn->query("SELECT is_ketua_admin FROM users WHERE id_user='$admin_id_deactivate'");
        if ($check_ketua->num_rows > 0) {
            $ketua_row = $check_ketua->fetch_assoc();
            if ($ketua_row['is_ketua_admin'] == 1) {
              echo json_encode(['success' => false, 'message' => 'Tidak boleh menyahaktifkan Ketua Pentadbir!']);
                exit;
            }
        }
        
        $conn->query("UPDATE users SET status_keahlian='Tidak Aktif' WHERE id_user='$admin_id_deactivate' AND role='admin'");
        
        // Log activity
        $conn->query("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) 
                      VALUES ('$id_admin', 'Nyahaktif Admin', 'Admin ID $admin_id_deactivate dinyahaktifkan')");
        
        echo json_encode(['success' => true, 'message' => 'Admin berjaya dinyahaktifkan!']);
        exit;
    }
    
    // Handle add admin
    if (isset($_POST['action']) && $_POST['action'] == 'add_admin') {
        $nama_baru = $conn->real_escape_string($_POST['nama']);
        $emel_baru = $conn->real_escape_string($_POST['emel']);
        $kata_laluan_baru = $_POST['kata_laluan'];
        
        // Check if email already exists
        $check = $conn->query("SELECT id_user FROM users WHERE emel='$emel_baru'");
        if ($check->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Emel sudah wujud dalam sistem!']);
            exit;
        }
        
        $hashed = hash('sha256', $kata_laluan_baru);
        $sql = "INSERT INTO users (nama, emel, kata_laluan, role, status_keahlian, is_ketua_admin) 
                VALUES ('$nama_baru', '$emel_baru', '$hashed', 'admin', 'Aktif', 0)";
        
        if ($conn->query($sql)) {
            // Log activity
            $conn->query("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) 
                          VALUES ('$id_admin', 'Tambah Admin', 'Admin baru ditambah: $nama_baru')");
            
            echo json_encode(['success' => true, 'message' => 'Admin baru berjaya ditambah!']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal menambah admin: ' . $conn->error]);
        }
        exit;
    }
    
    // Handle replace admin (Ketua Admin only)
    if (isset($_POST['action']) && $_POST['action'] == 'replace_admin') {
        if (!$is_ketua_admin) {
            echo json_encode(['success' => false, 'message' => 'Hanya Ketua Pentadbir boleh menggantikan pentadbir!']);
            exit;
        }
        
        $old_admin_id = $conn->real_escape_string($_POST['old_admin_id']);
        $new_nama = $conn->real_escape_string($_POST['new_nama']);
        $new_emel = $conn->real_escape_string($_POST['new_emel']);
        $new_password = $_POST['new_password'];
        
        // Check if trying to replace Ketua Admin
        $check_ketua = $conn->query("SELECT is_ketua_admin FROM users WHERE id_user='$old_admin_id'");
        if ($check_ketua->num_rows > 0) {
            $ketua_row = $check_ketua->fetch_assoc();
            if ($ketua_row['is_ketua_admin'] == 1) {
                echo json_encode(['success' => false, 'message' => 'Tidak boleh menggantikan Ketua Pentadbir!']);
                exit;
            }
        }
        
        $hashed = hash('sha256', $new_password);
        
        // Update the old admin record
        $sql = "UPDATE users 
                SET nama='$new_nama', emel='$new_emel', kata_laluan='$hashed' 
                WHERE id_user='$old_admin_id' AND role='admin'";
        
        if ($conn->query($sql)) {
            // Log activity
            $conn->query("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) 
                          VALUES ('$id_admin', 'Ganti Admin', 'Admin ID $old_admin_id digantikan dengan: $new_nama')");
            
            echo json_encode(['success' => true, 'message' => 'Maklumat admin berjaya digantikan!']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal menggantikan admin: ' . $conn->error]);
        }
        exit;
    }
    
    // Handle database backup
    if (isset($_POST['action']) && $_POST['action'] == 'backup_database') {
        if (!$is_ketua_admin) {
            echo json_encode(['success' => false, 'message' => 'Hanya Ketua Pentadbir boleh membuat backup!']);
            exit;
        }
        
        // Create backup directory if not exists
        $backup_dir = 'backups/';
        if (!file_exists($backup_dir)) {
            mkdir($backup_dir, 0777, true);
        }
        
        $backup_file = $backup_dir . 'backup_' . date('Y-m-d_H-i-s') . '.sql';
        
        // Get all tables
        $tables = array();
        $result = $conn->query("SHOW TABLES");
        while ($row = $result->fetch_row()) {
            $tables[] = $row[0];
        }
        
        $output = '';
        
        foreach ($tables as $table) {
            // Drop table if exists
            $output .= "DROP TABLE IF EXISTS `$table`;\n\n";
            
            // Create table structure
            $create_table = $conn->query("SHOW CREATE TABLE `$table`");
            $row = $create_table->fetch_row();
            $output .= $row[1] . ";\n\n";
            
            // Insert data
            $data = $conn->query("SELECT * FROM `$table`");
            while ($row_data = $data->fetch_assoc()) {
                $columns = implode('`, `', array_keys($row_data));
                $values = implode("', '", array_map([$conn, 'real_escape_string'], array_values($row_data)));
                $output .= "INSERT INTO `$table` (`$columns`) VALUES ('$values');\n";
            }
            $output .= "\n";
        }
        
        // Save to file
        if (file_put_contents($backup_file, $output)) {
            // Log activity
            $conn->query("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) 
                          VALUES ('$id_admin', 'Backup Database', 'Backup database berjaya dibuat: $backup_file')");
            
            echo json_encode(['success' => true, 'message' => 'Backup database berjaya dibuat!', 'file' => $backup_file]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Gagal membuat backup database!']);
        }
        exit;
    }
    
    // Handle clear logs
    if (isset($_POST['action']) && $_POST['action'] == 'clear_logs') {
        if (!$is_ketua_admin) {
            echo json_encode(['success' => false, 'message' => 'Hanya Ketua Pentadbir boleh membersihkan log!']);
            exit;
        }
        
        // Get count before clearing
        $count_result = $conn->query("SELECT COUNT(*) as total FROM log_aktiviti");
        $count_row = $count_result->fetch_assoc();
        $total_logs = $count_row['total'];
        
        // Clear logs older than 30 days
        $conn->query("DELETE FROM log_aktiviti WHERE created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $deleted_rows = $conn->affected_rows;
        
        // Log the activity
        $conn->query("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) 
                      VALUES ('$id_admin', 'Clear Logs', 'Log aktiviti lama dibersihkan. $deleted_rows rekod dipadam')");
        
        echo json_encode(['success' => true, 'message' => "Log berjaya dibersihkan! $deleted_rows rekod lama dipadam."]);
        exit;
    }
    
    // Get updated admin list
    if (isset($_GET['action']) && $_GET['action'] == 'get_admin_list') {
        $all_admins = [];
        $result = $conn->query("SELECT * FROM users WHERE role='admin' ORDER BY is_ketua_admin DESC, status_keahlian DESC, nama ASC");
        while ($row = $result->fetch_assoc()) {
            $all_admins[] = $row;
        }
        echo json_encode(['success' => true, 'admins' => $all_admins, 'current_admin_id' => $id_admin, 'is_ketua_admin' => $is_ketua_admin]);
        exit;
    }
    
    exit;
}

// Handle admin profile image upload
if (isset($_POST['upload_admin_profile'])) {
    $upload_dir = 'uploads/admin/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }
    
    if (isset($_FILES['admin_profile_image']) && $_FILES['admin_profile_image']['error'] == 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'gif'];
        $filename = $_FILES['admin_profile_image']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if (in_array($ext, $allowed)) {
            $new_filename = $id_admin . '_' . time() . '.' . $ext;
            $upload_path = $upload_dir . $new_filename;
            
            if (move_uploaded_file($_FILES['admin_profile_image']['tmp_name'], $upload_path)) {
                // Delete old image if exists
                $old_image = $conn->query("SELECT profile_image FROM users WHERE id_user='$id_admin'")->fetch_assoc();
                if (!empty($old_image['profile_image']) && file_exists($upload_dir . $old_image['profile_image'])) {
                    unlink($upload_dir . $old_image['profile_image']);
                }
                
                $conn->query("UPDATE users SET profile_image='$new_filename' WHERE id_user='$id_admin'");
                $success_message = "Gambar profil berjaya dikemaskini!";
            } else {
                $error_message = "Gagal memuat naik gambar.";
            }
        } else {
            $error_message = "Format fail tidak sah. Hanya JPG, JPEG, PNG, GIF dibenarkan.";
        }
    }
}

// Handle password change
if (isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    $result = $conn->query("SELECT kata_laluan FROM users WHERE id_user='$id_admin'");
    $user = $result->fetch_assoc();
    
    if (hash('sha256', $current_password) == $user['kata_laluan']) {
        if ($new_password == $confirm_password) {
            if (strlen($new_password) >= 6) {
                $hashed = hash('sha256', $new_password);
                $conn->query("UPDATE users SET kata_laluan='$hashed' WHERE id_user='$id_admin'");
                $success_message = "Kata laluan berjaya dikemaskini!";
            } else {
                $error_message = "Kata laluan baru mesti sekurang-kurangnya 6 aksara!";
            }
        } else {
            $error_message = "Kata laluan baru tidak sepadan!";
        }
    } else {
        $error_message = "Kata laluan semasa tidak betul!";
    }
}

// Handle profile update
if (isset($_POST['update_profile'])) {
    $nama = $conn->real_escape_string($_POST['nama']);
    $emel = $conn->real_escape_string($_POST['emel']);
    
    $conn->query("UPDATE users SET nama='$nama', emel='$emel' WHERE id_user='$id_admin'");
    $_SESSION['nama'] = $nama;
    $success_message = "Profil berjaya dikemaskini!";
}

// Get active tab from URL
$active_tab = isset($_GET['tab']) ? $_GET['tab'] : 'profile';

// Get admin data
$result = $conn->query("SELECT * FROM users WHERE id_user='$id_admin'");
$admin_data = $result->fetch_assoc();

// Get all admins for management
$all_admins = [];
$result = $conn->query("SELECT * FROM users WHERE role='admin' ORDER BY is_ketua_admin DESC, status_keahlian DESC, nama ASC");
while ($row = $result->fetch_assoc()) {
    $all_admins[] = $row;
}

// Get admin profile image
$admin_profile_image = 'assets/images/logo masjid.png';
if (!empty($admin_data['profile_image']) && file_exists('uploads/admin/' . $admin_data['profile_image'])) {
    $admin_profile_image = 'uploads/admin/' . $admin_data['profile_image'];
}
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tetapan - e-Khairat</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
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
            --info: #3b82f6;
            --sidebar-width: 280px;
            --font-size-multiplier: 1;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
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
        /* ENHANCED FONT CONTROLLER */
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
            margin: 20px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            gap: 15px;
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
            overflow: hidden;
        }

        .user-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .user-info {
            flex: 1;
        }

        .user-greeting {
            font-size: calc(0.8rem * var(--font-size-multiplier));
            color: rgba(255,255,255,0.7);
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

        .nav-item a:hover {
            background: rgba(255,255,255,0.1);
            color: var(--white);
        }

        .nav-item.active a {
            background: var(--gold);
            color: var(--dark);
            font-weight: 700;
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
        }

        .main-content {
            flex-grow: 1;
            margin-left: var(--sidebar-width);
            padding: 40px;
            position: relative;
            z-index: 1;
        }

        .page-header {
            margin-bottom: 30px;
        }

        .page-header h1 {
            font-size: calc(2rem * var(--font-size-multiplier));
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 8px;
        }

        .alert {
            padding: 15px 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .alert-success {
            background: #d1fae5;
            color: #065f46;
            border-left: 4px solid var(--success);
        }

        .alert-error {
            background: #fee;
            color: #991b1b;
            border-left: 4px solid var(--danger);
        }

        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 30px;
            border-bottom: 3px solid #e5e7eb;
            flex-wrap: wrap;
        }

        .tab-btn {
            padding: 12px 25px;
            background: none;
            border: none;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-weight: 600;
            color: var(--text-light);
            cursor: pointer;
            transition: all 0.3s;
            border-bottom: 3px solid transparent;
            margin-bottom: -3px;
        }

        .tab-btn:hover {
            color: var(--primary);
        }

        .tab-btn.active {
            color: var(--primary);
            border-bottom-color: var(--gold);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .settings-card {
            background: var(--white);
            padding: 35px;
            border-radius: 16px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.08);
            border: 2px solid rgba(226, 232, 240, 0.8);
            margin-bottom: 25px;
        }

        .settings-card h3 {
            font-size: calc(1.3rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--gold);
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-dark);
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            transition: all 0.3s;
            font-family: 'Poppins', sans-serif;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(44, 95, 45, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }

        .btn {
            padding: 12px 30px;
            border: none;
            border-radius: 10px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: var(--primary);
            color: var(--white);
        }

        .btn-primary:hover {
            background: var(--blue);
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(44, 95, 45, 0.3);
        }

        .btn-danger {
            background: var(--danger);
            color: var(--white);
        }

        .btn-danger:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        .btn-secondary {
            background: var(--text-light);
            color: var(--white);
        }

        .btn-success {
            background: var(--success);
            color: var(--white);
        }

        .btn-success:hover {
            background: #059669;
            transform: translateY(-2px);
        }

        .profile-image-preview {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            overflow: hidden;
            margin: 20px auto;
            border: 4px solid var(--gold);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .profile-image-preview img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .admin-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
        }

        .admin-table thead {
            background: var(--primary);
            color: var(--white);
        }

        .admin-table th,
        .admin-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }

        .admin-table tbody tr:hover {
            background: rgba(44, 95, 45, 0.05);
        }

        .badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: calc(0.8rem * var(--font-size-multiplier));
            font-weight: 600;
        }

        .badge-success {
            background: #d1fae5;
            color: #065f46;
        }

        .badge-danger {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge-warning {
            background: #fef3c7;
            color: #92400e;
        }

        .badge-ketua {
            background: var(--gold);
            color: var(--dark);
            font-weight: 700;
        }

        #replaceAdminCard {
            border: 3px solid var(--warning);
            background: #fffbeb;
        }

        .loading {
            opacity: 0.6;
            pointer-events: none;
        }

        .backup-status {
            margin-top: 15px;
            padding: 10px;
            border-radius: 8px;
            background: #f0f9ff;
            border-left: 4px solid var(--info);
        }

        .backup-file-link {
            display: inline-block;
            margin-top: 5px;
            color: var(--info);
            text-decoration: none;
            font-weight: 600;
        }

        .backup-file-link:hover {
            text-decoration: underline;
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

            .form-row {
                grid-template-columns: 1fr;
            }

            .tabs {
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>

<?php require 'sidebar_admin.php'; ?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-cog"></i> Tetapan Sistem</h1>
        <p>Urus tetapan akaun, admin dan sistem</p>
    </div>

    <div id="alertContainer">
        <?php if ($success_message): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?= $success_message ?>
            </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?= $error_message ?>
            </div>
        <?php endif; ?>
    </div>

    <div class="tabs">
        <button class="tab-btn <?= $active_tab == 'profile' ? 'active' : '' ?>" onclick="openTab('profile')">
            <i class="fas fa-user"></i> Profil
        </button>
        <button class="tab-btn <?= $active_tab == 'password' ? 'active' : '' ?>" onclick="openTab('password')">
            <i class="fas fa-lock"></i> Kata Laluan
        </button>
        <button class="tab-btn <?= $active_tab == 'manage-admin' ? 'active' : '' ?>" onclick="openTab('manage-admin')">
            <i class="fas fa-user-shield"></i> Urus Admin
        </button>
        <button class="tab-btn <?= $active_tab == 'system' ? 'active' : '' ?>" onclick="openTab('system')">
            <i class="fas fa-database"></i> Pengurusan Database
        </button>
    </div>

    <!-- Profile Tab -->
    <div id="profile" class="tab-content <?= $active_tab == 'profile' ? 'active' : '' ?>">
        <div class="settings-card">
            <h3><i class="fas fa-user-edit"></i> Kemaskini Profil</h3>
            
            <div class="profile-image-preview">
                <?php if (file_exists($admin_profile_image) && $admin_profile_image != 'assets/images/logo masjid.png'): ?>
                    <img src="<?= htmlspecialchars($admin_profile_image) ?>?t=<?= time() ?>" alt="Profile" id="profilePreview">
                <?php else: ?>
                    <img src="assets/images/logo masjid.png" alt="Profile" id="profilePreview">
                <?php endif; ?>
            </div>

            <form method="POST" enctype="multipart/form-data" style="margin-bottom: 30px;">
                <div class="form-group">
                    <label>Gambar Profil</label>
                    <input type="file" name="admin_profile_image" class="form-control" accept="image/*" onchange="previewImage(event)">
                    <small style="color: var(--text-light);">Format: JPG, JPEG, PNG, GIF (Max: 5MB)</small>
                </div>
                <button type="submit" name="upload_admin_profile" class="btn btn-primary">
                    <i class="fas fa-upload"></i> Muat Naik Gambar
                </button>
            </form>

            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label>Nama Penuh</label>
                        <input type="text" name="nama" class="form-control" value="<?= htmlspecialchars($admin_data['nama']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Emel</label>
                        <input type="email" name="emel" class="form-control" value="<?= htmlspecialchars($admin_data['emel'] ?? '') ?>">
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Peranan</label>
                    <input type="text" class="form-control" value="<?= $is_ketua_admin ? 'Ketua Pentadbir' : 'Pentadbir' ?>" disabled>
                </div>

                <button type="submit" name="update_profile" class="btn btn-primary">
                    <i class="fas fa-save"></i> Simpan Perubahan
                </button>
            </form>
        </div>
    </div>

    <!-- Password Tab -->
    <div id="password" class="tab-content <?= $active_tab == 'password' ? 'active' : '' ?>">
        <div class="settings-card">
            <h3><i class="fas fa-key"></i> Tukar Kata Laluan</h3>
            <form method="POST">
                <div class="form-group">
                    <label>Kata Laluan Semasa</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Kata Laluan Baru</label>
                        <input type="password" name="new_password" class="form-control" minlength="6" required>
                        <small style="color: var(--text-light);">Minimum 6 aksara</small>
                    </div>
                    <div class="form-group">
                        <label>Sahkan Kata Laluan Baru</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                </div>

                <button type="submit" name="change_password" class="btn btn-primary">
                    <i class="fas fa-lock"></i> Tukar Kata Laluan
                </button>
            </form>
        </div>
    </div>

    <!-- Manage Admin Tab -->
    <div id="manage-admin" class="tab-content <?= $active_tab == 'manage-admin' ? 'active' : '' ?>">
        <!-- Add New Admin -->
        <div class="settings-card">
            <h3><i class="fas fa-user-plus"></i> Tambah Admin Baru</h3>
            <form id="addAdminForm">
                <div class="form-row">
                    <div class="form-group">
                        <label>Nama Penuh</label>
                        <input type="text" name="nama" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Emel</label>
                        <input type="email" name="emel" class="form-control" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Kata Laluan</label>
                    <input type="password" name="kata_laluan" class="form-control" minlength="6" required>
                    <small style="color: var(--text-light);">Minimum 6 aksara</small>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-user-plus"></i> Tambah Admin
                </button>
            </form>
        </div>

        <!-- Replace Admin Form (Hidden by default, Ketua Admin only) -->
        <?php if ($is_ketua_admin): ?>
        <div class="settings-card" id="replaceAdminCard" style="display: none;">
            <h3><i class="fas fa-exchange-alt"></i> Ganti Maklumat Admin</h3>
            <p style="margin-bottom: 20px; color: var(--text-light);">
                Menggantikan admin <strong id="oldAdminName"></strong> dengan maklumat baru
            </p>
            <form id="replaceAdminForm">
                <input type="hidden" name="old_admin_id" id="oldAdminId">
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Nama Baru</label>
                        <input type="text" name="new_nama" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label>Emel Baru</label>
                        <input type="email" name="new_emel" class="form-control" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Kata Laluan Baru</label>
                    <input type="password" name="new_password" class="form-control" minlength="6" required>
                    <small style="color: var(--text-light);">Minimum 6 aksara</small>
                </div>

                <div style="display: flex; gap: 10px;">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Ganti Admin
                    </button>
                    <button type="button" class="btn btn-secondary" onclick="closeReplaceModal()">
                        <i class="fas fa-times"></i> Batal
                    </button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <!-- List of Admins -->
        <div class="settings-card">
            <h3><i class="fas fa-users-cog"></i> Senarai Admin (<span id="adminCount"><?= count($all_admins) ?></span>)</h3>
            <div id="adminTableContainer">
                <table class="admin-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nama</th>
                            <th>Emel</th>
                            <th>Peranan</th>
                            <th>Status</th>
                            <th>Tarikh Daftar</th>
                            <th>Tindakan</th>
                        </tr>
                    </thead>
                    <tbody id="adminTableBody">
                        <?php foreach ($all_admins as $admin): ?>
                            <tr>
                                <td><?= $admin['id_user'] ?></td>
                                <td><?= htmlspecialchars($admin['nama']) ?></td>
                                <td><?= htmlspecialchars($admin['emel'] ?? '-') ?></td>
                                <td>
                                    <?php if ($admin['is_ketua_admin'] == 1): ?>
                                        <span class="badge badge-ketua">Ketua Pentadbir</span>
                                    <?php else: ?>
                                        Pentadbir
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($admin['status_keahlian'] == 'Aktif'): ?>
                                        <span class="badge badge-success">Aktif</span>
                                    <?php else: ?>
                                        <span class="badge badge-danger">Tidak Aktif</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= date('d/m/Y', strtotime($admin['tarikh_daftar'])) ?></td>
                                <td>
                                    <?php if ($admin['id_user'] != $id_admin && $admin['is_ketua_admin'] != 1): ?>
                                        <?php if ($is_ketua_admin): ?>
                                            <button class="btn btn-secondary" style="padding: 8px 15px; margin-right: 5px;" 
                                                    onclick="openReplaceModal(<?= $admin['id_user'] ?>, '<?= htmlspecialchars($admin['nama'], ENT_QUOTES) ?>')">
                                                <i class="fas fa-exchange-alt"></i> Ganti
                                            </button>
                                        <?php endif; ?>
                                        
                                        <?php if ($admin['status_keahlian'] == 'Aktif'): ?>
                                            <button class="btn btn-danger" style="padding: 8px 15px;" 
                                                    onclick="deactivateAdmin(<?= $admin['id_user'] ?>)">
                                                <i class="fas fa-ban"></i> Nyahaktif
                                            </button>
                                        <?php else: ?>
                                            <button class="btn btn-success" style="padding: 8px 15px;" 
                                                    onclick="activateAdmin(<?= $admin['id_user'] ?>)">
                                                <i class="fas fa-check"></i> Aktifkan
                                            </button>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span style="color: var(--text-light); font-style: italic;">
                                            <?= $admin['id_user'] == $id_admin ? 'Akaun Anda' : 'Ketua Pentadbir' ?>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- System Tab (Pengurusan Database Sahaja) -->
    <div id="system" class="tab-content <?= $active_tab == 'system' ? 'active' : '' ?>">
        <div class="settings-card">
            <h3><i class="fas fa-database"></i> Pengurusan Database</h3>
            <p style="margin-bottom: 20px; color: var(--text-light);">
                Pilihan untuk backup dan pengurusan log database sistem
            </p>
            
            <div style="display: flex; gap: 15px; flex-wrap: wrap;">
                <button class="btn btn-primary" onclick="backupDatabase()">
                    <i class="fas fa-download"></i> Backup Database
                </button>
                <button class="btn btn-danger" onclick="clearLogs()">
                    <i class="fas fa-trash-alt"></i> Clear Logs (30+ hari)
                </button>
            </div>
            
            <div id="backupStatus" style="display: none;" class="backup-status">
                <i class="fas fa-info-circle"></i> <span id="backupMessage"></span>
                <div id="backupFileLink" style="display: none;">
                    <a href="#" id="downloadBackupLink" class="backup-file-link" target="_blank">
                        <i class="fas fa-download"></i> Muat Turun Backup
                    </a>
                </div>
            </div>
        </div>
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
  
  // Update label
  const label = document.querySelector('.font-controller-label');
  if (label) {
    label.textContent = `Saiz: ${Math.round(currentFontSize * 100)}%`;
  }
}

// Load saved font size
window.addEventListener('DOMContentLoaded', function() {
  const savedSize = localStorage.getItem('adminFontSize');
  if (savedSize) {
    currentFontSize = parseFloat(savedSize);
    document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
  }
  
  // Update label
  const label = document.querySelector('.font-controller-label');
  if (label) {
    label.textContent = `Saiz: ${Math.round(currentFontSize * 100)}%`;
  }
});

// Toggle Sidebar untuk Mobile
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    
    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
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

function openTab(tabName) {
    const tabs = document.querySelectorAll('.tab-content');
    tabs.forEach(tab => tab.classList.remove('active'));
    
    const buttons = document.querySelectorAll('.tab-btn');
    buttons.forEach(btn => btn.classList.remove('active'));
    
    document.getElementById(tabName).classList.add('active');
    event.target.classList.add('active');
}

function previewImage(event) {
    const file = event.target.files[0];
    if (file) {
        const reader = new FileReader();
        reader.onload = function(e) {
            document.getElementById('profilePreview').src = e.target.result;
        }
        reader.readAsDataURL(file);
    }
}

function showAlert(message, type = 'success') {
    const alertContainer = document.getElementById('alertContainer');
    const alertClass = type === 'success' ? 'alert-success' : 'alert-error';
    const icon = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
    
    const alertHTML = `
        <div class="alert ${alertClass}">
            <i class="fas ${icon}"></i>
            ${message}
        </div>
    `;
    
    alertContainer.innerHTML = alertHTML;
    
    // Auto-hide after 5 seconds
    setTimeout(() => {
        alertContainer.innerHTML = '';
    }, 5000);
    
    // Scroll to top
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function reloadAdminTable() {
    const container = document.getElementById('adminTableContainer');
    container.classList.add('loading');
    
    fetch('settings.php?ajax=1&action=get_admin_list')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                updateAdminTable(data.admins, data.current_admin_id, data.is_ketua_admin);
                document.getElementById('adminCount').textContent = data.admins.length;
            }
            container.classList.remove('loading');
        })
        .catch(error => {
            console.error('Error:', error);
            container.classList.remove('loading');
        });
}

function updateAdminTable(admins, currentAdminId, isKetuaAdmin) {
    const tbody = document.getElementById('adminTableBody');
    let html = '';
    
    admins.forEach(admin => {
        const isCurrentUser = admin.id_user == currentAdminId;
        const isKetua = admin.is_ketua_admin == 1;
        
        html += `
            <tr>
                <td>${admin.id_user}</td>
                <td>${admin.nama}</td>
                <td>${admin.emel || '-'}</td>
                <td>
                    ${isKetua ? '<span class="badge badge-ketua">Ketua Pentadbir</span>' : 'Pentadbir'}
                </td>
                <td>
                    ${admin.status_keahlian == 'Aktif' 
                        ? '<span class="badge badge-success">Aktif</span>' 
                        : '<span class="badge badge-danger">Tidak Aktif</span>'}
                </td>
                <td>${new Date(admin.tarikh_daftar).toLocaleDateString('ms-MY')}</td>
                <td>
                    ${!isCurrentUser && !isKetua ? `
                        ${isKetuaAdmin ? `
                            <button class="btn btn-secondary" style="padding: 8px 15px; margin-right: 5px;" 
                                    onclick="openReplaceModal(${admin.id_user}, '${admin.nama.replace(/'/g, "\\'")}')">
                                <i class="fas fa-exchange-alt"></i> Ganti
                            </button>
                        ` : ''}
                        
                        ${admin.status_keahlian == 'Aktif' ? `
                            <button class="btn btn-danger" style="padding: 8px 15px;" 
                                    onclick="deactivateAdmin(${admin.id_user})">
                                <i class="fas fa-ban"></i> Nyahaktif
                            </button>
                        ` : `
                            <button class="btn btn-success" style="padding: 8px 15px;" 
                                    onclick="activateAdmin(${admin.id_user})">
                                <i class="fas fa-check"></i> Aktifkan
                            </button>
                        `}
                    ` : `
                        <span style="color: var(--text-light); font-style: italic;">
                            ${isCurrentUser ? 'Akaun Anda' : 'Ketua Pentadbir'}
                        </span>
                    `}
                </td>
            </tr>
        `;
    });
    
    tbody.innerHTML = html;
}

// Add Admin Form Handler
document.getElementById('addAdminForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = new FormData(this);
    formData.append('action', 'add_admin');
    
    fetch('settings.php?ajax=1', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert(data.message, 'success');
            this.reset();
            reloadAdminTable();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(error => {
        showAlert('Ralat: Tidak dapat menambah admin', 'error');
        console.error('Error:', error);
    });
});

// Replace Admin Form Handler (if exists)
const replaceForm = document.getElementById('replaceAdminForm');
if (replaceForm) {
    replaceForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        if (!confirm('Gantikan maklumat admin ini?')) {
            return;
        }
        
        const formData = new FormData(this);
        formData.append('action', 'replace_admin');
        
        fetch('settings.php?ajax=1', {
            method: 'POST',
            body: formData
        })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert(data.message, 'success');
            closeReplaceModal();
            reloadAdminTable();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(error => {
        showAlert('Ralat: Tidak dapat menggantikan admin', 'error');
        console.error('Error:', error);
    });
});
}

function activateAdmin(adminId) {
    if (!confirm('Aktifkan admin ini?')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'activate_admin');
    formData.append('admin_id', adminId);
    
    fetch('settings.php?ajax=1', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert(data.message, 'success');
            reloadAdminTable();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(error => {
        showAlert('Ralat: Tidak dapat mengaktifkan admin', 'error');
        console.error('Error:', error);
    });
}

function deactivateAdmin(adminId) {
    if (!confirm('Nyahaktifkan admin ini?')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'deactivate_admin');
    formData.append('admin_id', adminId);
    
    fetch('settings.php?ajax=1', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert(data.message, 'success');
            reloadAdminTable();
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(error => {
        showAlert('Ralat: Tidak dapat menyahaktifkan admin', 'error');
        console.error('Error:', error);
    });
}

function openReplaceModal(adminId, adminName) {
    document.getElementById('replaceAdminCard').style.display = 'block';
    document.getElementById('oldAdminId').value = adminId;
    document.getElementById('oldAdminName').textContent = adminName;
    
    // Scroll to the replace form
    document.getElementById('replaceAdminCard').scrollIntoView({ behavior: 'smooth' });
}

function closeReplaceModal() {
    document.getElementById('replaceAdminCard').style.display = 'none';
    document.getElementById('oldAdminId').value = '';
    document.getElementById('oldAdminName').textContent = '';
    document.getElementById('replaceAdminForm').reset();
}

// Backup Database Function
function backupDatabase() {
    if (!confirm('Buat backup database sekarang?')) {
        return;
    }
    
    const backupStatus = document.getElementById('backupStatus');
    const backupMessage = document.getElementById('backupMessage');
    const backupFileLink = document.getElementById('backupFileLink');
    const downloadBackupLink = document.getElementById('downloadBackupLink');
    
    backupStatus.style.display = 'block';
    backupFileLink.style.display = 'none';
    backupMessage.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Membuat backup database...';
    
    const formData = new FormData();
    formData.append('action', 'backup_database');
    
    fetch('settings.php?ajax=1', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            backupMessage.innerHTML = '<i class="fas fa-check-circle"></i> ' + data.message;
            backupFileLink.style.display = 'block';
            downloadBackupLink.href = data.file;
            showAlert('Backup database berjaya dibuat!', 'success');
        } else {
            backupMessage.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + data.message;
            showAlert(data.message, 'error');
        }
    })
    .catch(error => {
        backupMessage.innerHTML = '<i class="fas fa-exclamation-circle"></i> Ralat membuat backup';
        showAlert('Ralat: Tidak dapat membuat backup', 'error');
        console.error('Error:', error);
    });
}

// Clear Logs Function
function clearLogs() {
    if (!confirm('Bersihkan log aktiviti yang lebih dari 30 hari?')) {
        return;
    }
    
    const formData = new FormData();
    formData.append('action', 'clear_logs');
    
    fetch('settings.php?ajax=1', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showAlert(data.message, 'success');
        } else {
            showAlert(data.message, 'error');
        }
    })
    .catch(error => {
        showAlert('Ralat: Tidak dapat membersihkan log', 'error');
        console.error('Error:', error);
    });
}
</script>

</body>
</html>