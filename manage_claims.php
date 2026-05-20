<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    header("Location: index.php");
    exit;
}

$nama_admin = htmlspecialchars($_SESSION['nama'] ?? 'Pentadbir'); 
$id_admin = $_SESSION['id'];

require_once __DIR__ . '/config.php';
$message = '';
$message_type = '';

if ($conn->connect_error) {
    die("Sambungan Gagal: " . $conn->connect_error);
}

// Handle Update Status
if (isset($_POST['update_status'])) {
    $id_tuntutan = intval($_POST['id_tuntutan']);
    $status = $_POST['status'];
    $catatan = $_POST['catatan'];
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Update tuntutan status
        $stmt = $conn->prepare("UPDATE tuntutan SET status = ?, catatan = ?, tarikh_proses = NOW(), diproses_oleh = ? WHERE id_tuntutan = ?");
        $stmt->bind_param("ssii", $status, $catatan, $id_admin, $id_tuntutan);
        $stmt->execute();
        
        // Get tuntutan details
        $result = $conn->query("SELECT * FROM tuntutan WHERE id_tuntutan = $id_tuntutan");
        $claim = $result->fetch_assoc();
        
        // Log aktiviti
        $aktiviti = "Kemaskini Status Tuntutan";
        $keterangan = "Admin mengubah status tuntutan ID: $id_tuntutan kepada $status";
        $ip = $_SERVER['REMOTE_ADDR'];
        $log_stmt = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
        $log_stmt->bind_param("isss", $id_admin, $aktiviti, $keterangan, $ip);
        $log_stmt->execute();
        
        // Send notification to member
        if ($status == 'diluluskan') {
            $tajuk = "Tuntutan Diluluskan";
            $mesej = "Tuntutan untuk si mati {$claim['nama_si_mati']} sebanyak RM{$claim['jumlah_tuntutan']} telah diluluskan.";
            $jenis = "tuntutan";
            
            $notif_stmt = $conn->prepare("INSERT INTO notifikasi (id_user, tajuk, mesej, jenis) VALUES (?, ?, ?, ?)");
            $notif_stmt->bind_param("isss", $claim['id_user'], $tajuk, $mesej, $jenis);
            $notif_stmt->execute();
            
            // AUTO-INSERT KE JADUAL KEMATIAN
            $check_kematian = $conn->query("SELECT id_kematian FROM kematian WHERE id_ahli = {$claim['id_user']} AND nama_simati = '{$claim['nama_si_mati']}'");
            
            if ($check_kematian->num_rows == 0) {
                $insert_kematian = $conn->prepare("INSERT INTO kematian (
                    id_ahli, 
                    nama_simati, 
                    no_kp_simati, 
                    tarikh_kematian, 
                    nama_pelapor, 
                    hubungan_pelapor, 
                    no_telefon_pelapor,
                    status_tuntutan,
                    catatan
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'selesai', 'Auto-generated dari tuntutan diluluskan')");
                
                $insert_kematian->bind_param("issssss", 
                    $claim['id_user'],
                    $claim['nama_si_mati'],
                    $claim['no_kp_si_mati'],
                    $claim['tarikh_kematian'],
                    $claim['nama_waris'],
                    $claim['hubungan'],
                    $claim['no_telefon_waris']
                );
                $insert_kematian->execute();
                
                $kem_aktiviti = "Auto-Insert Kematian";
                $kem_keterangan = "Rekod kematian untuk {$claim['nama_si_mati']} auto-generated dari tuntutan ID: $id_tuntutan";
                $kem_log = $conn->prepare("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan, ip_address) VALUES (?, ?, ?, ?)");
                $kem_log->bind_param("isss", $id_admin, $kem_aktiviti, $kem_keterangan, $ip);
                $kem_log->execute();
            } else {
                $update_kematian = $conn->prepare("UPDATE kematian SET status_tuntutan = 'selesai' WHERE id_ahli = ? AND nama_simati = ?");
                $update_kematian->bind_param("is", $claim['id_user'], $claim['nama_si_mati']);
                $update_kematian->execute();
            }
        }
        
        $conn->commit();
        
        $message = "Status tuntutan berjaya dikemaskini!";
        if ($status == 'diluluskan') {
            $message .= " Rekod kematian telah dikemaskini secara automatik.";
        }
        $message_type = "success";
        
    } catch (Exception $e) {
        $conn->rollback();
        $message = "Ralat: " . $e->getMessage();
        $message_type = "error";
    }
}

// Handle Delete
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    
    // Get file path before delete
    $file_query = $conn->query("SELECT surat_kematian FROM tuntutan WHERE id_tuntutan = $id");
    if ($file_query && $file_row = $file_query->fetch_assoc()) {
        $file_path = $file_row['surat_kematian'];
        if (!empty($file_path) && file_exists($file_path)) {
            unlink($file_path); // Delete file
        }
    }
    
    $stmt = $conn->prepare("DELETE FROM tuntutan WHERE id_tuntutan = ?");
    $stmt->bind_param("i", $id);
    
    if ($stmt->execute()) {
        $message = "Tuntutan berjaya dipadam!";
        $message_type = "success";
    } else {
        $message = "Ralat: " . $conn->error;
        $message_type = "error";
    }
}

// Filters
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status']) ? $_GET['status'] : '';

// Get count of pending claims for notification badge
$pending_count_query = $conn->query("SELECT COUNT(*) as count FROM tuntutan WHERE status='pending'");
$pending_count = $pending_count_query->fetch_assoc()['count'];

// Display data based on status filter
if (!empty($status_filter)) {
    $query = "SELECT t.*, u.nama as nama_ahli, u.no_kp as no_kp_ahli 
              FROM tuntutan t
              JOIN users u ON t.id_user = u.id_user
              WHERE t.status = ?";
    
    $params = [$status_filter];
    $types = "s";

    if (!empty($search)) {
        $query .= " AND (t.nama_si_mati LIKE ? OR t.nama_waris LIKE ? OR u.nama LIKE ?)";
        $search_param = "%$search%";
        $params[] = $search_param;
        $params[] = $search_param;
        $params[] = $search_param;
        $types .= "sss";
    }

    $query .= " ORDER BY t.tarikh_mohon DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

} else {
    $result = null;
}

// Statistics
$total_tuntutan = $conn->query("SELECT COUNT(*) as total FROM tuntutan")->fetch_assoc()['total'];
$pending = $pending_count;
$diluluskan = $conn->query("SELECT COUNT(*) as total FROM tuntutan WHERE status='diluluskan'")->fetch_assoc()['total'];
$ditolak = $conn->query("SELECT COUNT(*) as total FROM tuntutan WHERE status='ditolak'")->fetch_assoc()['total'];
$total_dibayar = $conn->query("SELECT SUM(jumlah_tuntutan) as total FROM tuntutan WHERE status='diluluskan'")->fetch_assoc()['total'] ?? 0;

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Urus Tuntutan - e-Khairat Masjid Shuhada</title>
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

         /* Notification Badge */
        .nav-item .notification-badge {
            position: absolute;
            top: 10px;
            right: 15px;
            background: #ef4444;
            color: white;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.75rem;
            font-weight: 700;
            animation: pulseBadge 2s infinite;
            box-shadow: 0 0 10px rgba(239, 68, 68, 0.5);
        }

        @keyframes pulseBadge {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
        }

        .nav-item {
            position: relative;
        }

        /* PDF Viewer Button Styles */
        .pdf-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-pdf {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            transition: all 0.3s;
            text-decoration: none;
            border: none;
            cursor: pointer;
        }

        .btn-view-pdf {
            background: linear-gradient(135deg, #10b981, #34d399);
            color: white;
        }

        .btn-view-pdf:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .btn-download-pdf {
            background: linear-gradient(135deg, #f59e0b, #fbbf24);
            color: white;
        }

        .btn-download-pdf:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
        }

        .no-pdf-badge {
            padding: 8px 16px;
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            display: inline-block;
        }

        /* PDF Modal Styles */
        .pdf-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            backdrop-filter: blur(5px);
            z-index: 5000;
            justify-content: center;
            align-items: center;
            animation: fadeIn 0.3s;
        }

        .pdf-modal.show {
            display: flex;
        }

        .pdf-modal-content {
            background: white;
            padding: 0;
            border-radius: 20px;
            max-width: 95%;
            width: 1200px;
            height: 90vh;
            display: flex;
            flex-direction: column;
            animation: slideUp 0.3s;
            box-shadow: 0 20px 60px rgba(0,0,0,0.4);
            overflow: hidden;
        }

        .pdf-modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 30px;
            background: linear-gradient(135deg, var(--primary), var(--blue));
            color: white;
            border-radius: 20px 20px 0 0;
        }

        .pdf-modal-header h2 {
            font-size: 1.5rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 0;
        }

        .pdf-modal-close {
            background: rgba(255,255,255,0.2);
            border: 2px solid rgba(255,255,255,0.3);
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            cursor: pointer;
            color: white;
            transition: all 0.3s;
        }

        .pdf-modal-close:hover {
            background: rgba(255,255,255,0.3);
            transform: rotate(90deg);
        }

        .pdf-viewer-container {
            flex: 1;
            padding: 20px;
            overflow: hidden;
            background: #f8f9fa;
        }

        .pdf-viewer-container iframe,
        .pdf-viewer-container img {
            width: 100%;
            height: 100%;
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            background: white;
        }

        .pdf-loading {
            text-align: center;
            padding: 50px;
            color: var(--primary);
        }

        .pdf-loading i {
            font-size: 3rem;
            margin-bottom: 20px;
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes slideUp {
            from { 
                opacity: 0;
                transform: translateY(50px);
            }
            to { 
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Image viewer for JPG/PNG */
        .image-viewer {
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100%;
            padding: 20px;
            background: #f8f9fa;
        }

        .image-viewer img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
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
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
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

        .stat-card.warning .stat-icon {
            background: linear-gradient(135deg, #f59e0b, #fbbf24);
            color: white;
        }

        .stat-card.danger .stat-icon {
            background: linear-gradient(135deg, #ef4444, #f87171);
            color: white;
        }

        .stat-card.gold .stat-icon {
            background: linear-gradient(135deg, #d4af37, #f4d03f);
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

        .btn-info {
            background: linear-gradient(135deg, var(--info), #60a5fa);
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

        .status-badge.pending {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            color: #92400e;
        }

        .status-badge.diluluskan {
            background: linear-gradient(135deg, #d1fae5, #a7f3d0);
            color: #065f46;
        }

        .status-badge.ditolak {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            color: #991b1b;
        }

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
            max-width: 750px;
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

        .detail-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            margin-bottom: 20px;
        }

        .detail-item {
            padding: 15px;
            background: #f7fafc;
            border-radius: 12px;
            border-left: 4px solid var(--primary);
        }

        .detail-label {
            font-size: 0.85rem;
            color: var(--text-light);
            margin-bottom: 5px;
            font-weight: 600;
        }

        .detail-value {
            font-size: 1.05rem;
            color: var(--text-dark);
            font-weight: 600;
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

            .modal-content {
                padding: 25px 20px;
                width: 95%;
            }

            .detail-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<?php require 'sidebar_admin.php'; ?>

<div class="main-content">
    <div class="main-header">
        <div class="bismillah">بسم الله الرحمن الرحيم</div>
        <h1><i class="fas fa-hand-holding-usd"></i> Urus Tuntutan</h1>
        <p>Pengurusan Tuntutan Khairat Kematian</p>
    </div>

    <?php if ($message): ?>
        <div class="alert <?= $message_type ?>">
            <i class="fas fa-<?= $message_type == 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <span><?= $message ?></span>
        </div>
    <?php endif; ?>

    <div class="stats-grid">
        <div class="stat-card primary">
            <div class="stat-icon">
                <i class="fas fa-list"></i>
            </div>
            <div class="stat-label">Jumlah Tuntutan</div>
            <div class="stat-value"><?= number_format($total_tuntutan) ?></div>
        </div>

        <div class="stat-card warning">
            <div class="stat-icon">
                <i class="fas fa-clock"></i>
            </div>
            <div class="stat-label">Menunggu</div>
            <div class="stat-value"><?= number_format($pending) ?></div>
        </div>

        <div class="stat-card success">
            <div class="stat-icon">
                <i class="fas fa-check-circle"></i>
            </div>
            <div class="stat-label">Diluluskan</div>
            <div class="stat-value"><?= number_format($diluluskan) ?></div>
        </div>

        <div class="stat-card danger">
            <div class="stat-icon">
                <i class="fas fa-times-circle"></i>
            </div>
            <div class="stat-label">Ditolak</div>
            <div class="stat-value"><?= number_format($ditolak) ?></div>
        </div>

        <div class="stat-card gold">
            <div class="stat-icon">
                <i class="fas fa-money-bill-wave"></i>
            </div>
            <div class="stat-label">Jumlah Dibayar</div>
            <div class="stat-value">RM<?= number_format($total_dibayar, 2) ?></div>
        </div>
    </div>

    <div class="control-bar">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <form method="GET" style="display: contents;">
                <input type="text" name="search" placeholder="Cari nama si mati, waris atau ahli..." value="<?= htmlspecialchars($search) ?>" onchange="this.form.submit()">
            </form>
        </div>

        <form method="GET" style="display: contents;">
            <?php if (!empty($search)): ?>
                <input type="hidden" name="search" value="<?= htmlspecialchars($search) ?>">
            <?php endif; ?>
            <select name="status" class="filter-select" onchange="this.form.submit()">
                <option value="">-- Pilih Status --</option>
                <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>⏳ Menunggu</option>
                <option value="diluluskan" <?= $status_filter == 'diluluskan' ? 'selected' : '' ?>>✅ Diluluskan</option>
                <option value="ditolak" <?= $status_filter == 'ditolak' ? 'selected' : '' ?>>❌ Ditolak</option>
            </select>
        </form>
    </div>

    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Bil</th>
                    <th>Nama Ahli</th>
                    <th>Nama Si Mati</th>
                    <th>Tarikh Kematian</th>
                    <th>Nama Waris</th>
                    <th>Hubungan</th>
                    <th>Jumlah (RM)</th>
                    <th>Status</th>
                    <th>Tarikh Mohon</th>
                    <th>Tindakan</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $bil = 1;
                if (empty($status_filter)):
                ?>
                    <tr>
                        <td colspan="10" style="text-align: center; padding: 80px 20px;">
                            <i class="fas fa-filter" style="font-size: 5rem; color: var(--gold); display: block; margin-bottom: 25px; opacity: 0.5;"></i>
                            <h3 style="color: var(--primary); font-size: 1.5rem; margin-bottom: 15px; font-weight: 700;">Sila Pilih Status Tuntutan</h3>
                            <p style="color: var(--text-light); font-size: 1.1rem; margin-bottom: 20px;">
                                Untuk memaparkan senarai tuntutan, sila pilih status daripada menu dropdown di atas.
                            </p>
                        </td>
                    </tr>
                <?php
                elseif ($result && $result->num_rows > 0):
                    while($row = $result->fetch_assoc()): 
                ?>
                    <tr>
                        <td><strong><?= $bil++ ?></strong></td>
                        <td><strong><?= htmlspecialchars($row['nama_ahli']) ?></strong></td>
                        <td><?= htmlspecialchars($row['nama_si_mati']) ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tarikh_kematian'])) ?></td>
                        <td><?= htmlspecialchars($row['nama_waris']) ?></td>
                        <td><?= htmlspecialchars($row['hubungan'] ?? '-') ?></td>
                        <td><strong>RM <?= number_format($row['jumlah_tuntutan'], 2) ?></strong></td>
                        <td>
                            <span class="status-badge <?= $row['status'] ?>">
                                <?php 
                                    if ($row['status'] == 'pending') echo 'Menunggu';
                                    elseif ($row['status'] == 'diluluskan') echo 'Diluluskan';
                                    else echo 'Ditolak';
                                ?>
                            </span>
                        </td>
                        <td><?= date('d/m/Y', strtotime($row['tarikh_mohon'])) ?></td>
                        <td>
                            <div class="pdf-buttons">
                                <button class="btn-pdf btn-view-pdf" 
                                        onclick="viewDetails(<?= htmlspecialchars(json_encode($row)) ?>)" 
                                        title="Lihat Butiran Lengkap">
                                    <i class="fas fa-eye"></i> Butiran
                                </button>
                                
                                <?php if (!empty($row['surat_kematian']) && file_exists($row['surat_kematian'])): ?>
                                    <?php 
                                    $file_ext = strtolower(pathinfo($row['surat_kematian'], PATHINFO_EXTENSION));
                                    $is_image = in_array($file_ext, ['jpg', 'jpeg', 'png']);
                                    $icon = $is_image ? 'fa-image' : 'fa-file-pdf';
                                    $file_size = filesize($row['surat_kematian']);
                                    $file_size_display = $file_size > 1024*1024 ? 
                                        number_format($file_size/(1024*1024), 2) . ' MB' : 
                                        number_format($file_size/1024, 2) . ' KB';
                                    ?>
                                    
                                    <button class="btn-pdf btn-view-pdf" 
                                            onclick="viewPDF('<?= htmlspecialchars($row['surat_kematian']) ?>', '<?= htmlspecialchars($row['nama_si_mati']) ?>', '<?= $file_ext ?>')" 
                                            title="Lihat Surat Kematian (<?= strtoupper($file_ext) ?> - <?= $file_size_display ?>)">
                                        <i class="fas <?= $icon ?>"></i> Surat
                                    </button>
                                    
                                    <a href="<?= htmlspecialchars($row['surat_kematian']) ?>" 
                                       class="btn-pdf btn-download-pdf" 
                                       download="Surat_Kematian_<?= preg_replace('/[^A-Za-z0-9]/', '_', $row['nama_si_mati']) ?>.<?= $file_ext ?>" 
                                       title="Muat Turun Surat Kematian (<?= $file_size_display ?>)">
                                        <i class="fas fa-download"></i>
                                    </a>
                                <?php else: ?>
                                    <span class="no-pdf-badge" title="⚠️ Tiada surat kematian dimuat naik">
                                        <i class="fas fa-exclamation-triangle"></i> Tiada Surat
                                    </span>
                                <?php endif; ?>
                                
                                <?php if ($row['status'] == 'pending'): ?>
                                <button class="btn-pdf" 
                                        style="background: linear-gradient(135deg, var(--warning), #fbbf24);" 
                                        onclick="processClaimModal(<?= htmlspecialchars(json_encode($row)) ?>)" 
                                        title="Proses Tuntutan">
                                    <i class="fas fa-edit"></i> Proses
                                </button>
                                <?php endif; ?>
                                
                                <button class="btn-pdf" 
                                        style="background: linear-gradient(135deg, var(--danger), #f87171);" 
                                        onclick="confirmDelete(<?= $row['id_tuntutan'] ?>)" 
                                        title="Padam Tuntutan">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php 
                    endwhile;
                else:
                ?>
                    <tr>
                        <td colspan="10" style="text-align: center; padding: 60px 20px;">
                            <i class="fas fa-hand-holding-usd" style="font-size: 4rem; color: #cbd5e0; display: block; margin-bottom: 20px; opacity: 0.3;"></i>
                            <p style="color: #718096; font-size: 1.1rem; font-weight: 500;">
                                Tiada rekod tuntutan <?php 
                                    if ($status_filter == 'pending') echo 'menunggu';
                                    elseif ($status_filter == 'diluluskan') echo 'diluluskan';
                                    else echo 'ditolak';
                                ?> dijumpai
                            </p>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- PDF Viewer Modal -->
<div id="pdfModal" class="pdf-modal">
    <div class="pdf-modal-content">
        <div class="pdf-modal-header">
            <h2><i class="fas fa-file-pdf"></i> Surat Kematian - <span id="pdfTitle"></span></h2>
            <button class="pdf-modal-close" onclick="closePDFModal()">&times;</button>
        </div>
        <div class="pdf-viewer-container" id="pdfViewerContainer">
            <div class="pdf-loading">
                <i class="fas fa-spinner"></i>
                <p>Memuatkan dokumen...</p>
            </div>
        </div>
    </div>
</div>

<!-- View Details Modal -->
<div id="viewModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-info-circle"></i> Butiran Tuntutan</h2>
            <button class="close-modal" onclick="closeModal('viewModal')">&times;</button>
        </div>
        <div id="claimDetails"></div>
        <div class="form-actions">
            <button type="button" class="btn btn-danger" onclick="closeModal('viewModal')">
                <i class="fas fa-times"></i> Tutup
            </button>
        </div>
    </div>
</div>

<!-- Process Claim Modal -->
<div id="processModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-tasks"></i> Proses Tuntutan</h2>
            <button class="close-modal" onclick="closeModal('processModal')">&times;</button>
        </div>
        <form method="POST" id="processForm">
            <input type="hidden" name="id_tuntutan" id="process_id">
            
            <div id="processDetails"></div>

            <div class="form-group">
                <label>Status Tuntutan <span>*</span></label>
                <select name="status" required>
                    <option value="">-- Pilih Status --</option>
                    <option value="diluluskan">✅ Diluluskan</option>
                    <option value="ditolak">❌ Ditolak</option>
                </select>
            </div>

            <div class="form-group">
                <label>Catatan/Alasan</label>
                <textarea name="catatan" rows="4" placeholder="Catatan atau alasan keputusan..."></textarea>
            </div>

            <div class="form-actions">
                <button type="button" class="btn btn-danger" onclick="closeModal('processModal')">
                    <i class="fas fa-times"></i> Batal
                </button>
                <button type="submit" name="update_status" class="btn btn-primary">
                    <i class="fas fa-save"></i> Simpan Keputusan
                </button>
            </div>
        </form>
    </div>
</div>

<script>
// ============================================
// ENHANCED FONT SIZE CONTROLLER - SAMA SEPERTI MANAGE MEMBERS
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

// Enhanced PDF/Image Viewer
function viewPDF(pdfPath, namaSimati, fileExt) {
    if (!pdfPath) {
        alert('❌ Tiada fail untuk dipaparkan');
        return;
    }
    
    fetch(pdfPath, {method: 'HEAD'})
        .then(response => {
            if (!response.ok) {
                alert('❌ Fail tidak dijumpai atau telah dipadam');
                return;
            }
            displayPDFModal(pdfPath, namaSimati, fileExt);
        })
        .catch(() => {
            displayPDFModal(pdfPath, namaSimati, fileExt);
        });
}

function displayPDFModal(pdfPath, namaSimati, fileExt) {
    const modal = document.getElementById('pdfModal');
    const container = document.getElementById('pdfViewerContainer');
    const title = document.getElementById('pdfTitle');
    
    const fileTypeLabel = fileExt ? `(${fileExt.toUpperCase()})` : '';
    title.textContent = `${namaSimati || 'Dokumen'} ${fileTypeLabel}`;
    
    modal.classList.add('show');
    document.body.style.overflow = 'hidden';
    
    container.innerHTML = `
        <div class="pdf-loading">
            <i class="fas fa-spinner fa-spin"></i>
            <p style="margin-top: 15px; font-size: 1.1rem; color: var(--primary);">Memuatkan dokumen...</p>
        </div>
    `;
    
    setTimeout(() => {
        const ext = fileExt || pdfPath.split('.').pop().toLowerCase();
        
        if (ext === 'pdf') {
            container.innerHTML = `
                <iframe src="${pdfPath}#toolbar=1&navpanes=1&scrollbar=1&view=FitH" 
                        type="application/pdf"
                        style="width: 100%; height: 100%; border: none; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); background: white;"
                        title="Surat Kematian PDF"></iframe>
            `;
        } else if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext)) {
            container.innerHTML = `
                <div class="image-viewer" style="display: flex; flex-direction: column; height: 100%; background: #f8f9fa; border-radius: 12px; padding: 20px;">
                    <div style="display: flex; justify-content: center; gap: 10px; margin-bottom: 15px; flex-wrap: wrap;">
                        <button onclick="zoomImage('in')" class="btn-pdf btn-view-pdf" title="Zoom In" style="font-size: 0.9rem; padding: 10px 18px;">
                            <i class="fas fa-search-plus"></i> Zoom In
                        </button>
                        <button onclick="zoomImage('out')" class="btn-pdf btn-view-pdf" title="Zoom Out" style="font-size: 0.9rem; padding: 10px 18px;">
                            <i class="fas fa-search-minus"></i> Zoom Out
                        </button>
                        <button onclick="zoomImage('reset')" class="btn-pdf btn-view-pdf" title="Reset Zoom" style="font-size: 0.9rem; padding: 10px 18px;">
                            <i class="fas fa-redo"></i> Reset
                        </button>
                        <button onclick="rotateImage()" class="btn-pdf btn-view-pdf" title="Rotate" style="font-size: 0.9rem; padding: 10px 18px; background: linear-gradient(135deg, #6366f1, #8b5cf6);">
                            <i class="fas fa-sync-alt"></i> Putar
                        </button>
                    </div>
                    <div style="flex: 1; display: flex; justify-content: center; align-items: center; overflow: auto; background: #ffffff; border-radius: 12px; padding: 20px;">
                        <img id="zoomableImage" 
                             src="${pdfPath}" 
                             alt="Surat Kematian" 
                             style="max-width: 100%; max-height: 100%; object-fit: contain; border-radius: 12px; box-shadow: 0 4px 20px rgba(0,0,0,0.1); transition: transform 0.3s; cursor: zoom-in;">
                    </div>
                    <div style="text-align: center; margin-top: 15px; padding: 12px; background: rgba(59,130,246,0.1); border-radius: 8px; color: #1e40af;">
                        <i class="fas fa-info-circle"></i> <strong>Tip:</strong> Klik pada gambar untuk zoom in/out pantas
                    </div>
                </div>
            `;
            
            setTimeout(() => {
                const img = document.getElementById('zoomableImage');
                if (img) {
                    img.addEventListener('click', function() {
                        const currentZoom = parseFloat(this.style.transform.match(/scale\(([^)]+)\)/)?.[1] || 1);
                        if (currentZoom > 1.5) {
                            this.style.transform = 'scale(1) rotate(0deg)';
                            this.style.cursor = 'zoom-in';
                        } else {
                            this.style.transform = 'scale(2) rotate(0deg)';
                            this.style.cursor = 'zoom-out';
                        }
                    });
                }
            }, 100);
        } else {
            container.innerHTML = `
                <div style="text-align: center; padding: 50px; color: var(--text-dark);">
                    <i class="fas fa-file-alt" style="font-size: 5rem; color: var(--gold); margin-bottom: 25px; opacity: 0.5;"></i>
                    <h3 style="color: var(--primary); margin-bottom: 15px; font-size: 1.8rem;">Format Fail: ${ext.toUpperCase()}</h3>
                    <p style="color: var(--text-light); margin-bottom: 30px; font-size: 1.1rem;">
                        Format fail ini tidak disokong untuk paparan dalam pelayar.
                    </p>
                    <a href="${pdfPath}" download class="btn-pdf btn-download-pdf" style="display: inline-flex; font-size: 1.1rem; padding: 16px 32px;">
                        <i class="fas fa-download"></i> Muat Turun Fail
                    </a>
                </div>
            `;
        }
    }, 300);
}

let currentZoom = 1;
let currentRotation = 0;

function zoomImage(action) {
    const img = document.getElementById('zoomableImage');
    if (!img) return;
    
    if (action === 'in') {
        currentZoom = Math.min(currentZoom + 0.25, 3);
    } else if (action === 'out') {
        currentZoom = Math.max(currentZoom - 0.25, 0.5);
    } else if (action === 'reset') {
        currentZoom = 1;
        currentRotation = 0;
    }
    
    img.style.transform = `scale(${currentZoom}) rotate(${currentRotation}deg)`;
    img.style.cursor = currentZoom > 1 ? 'zoom-out' : 'zoom-in';
}

function rotateImage() {
    const img = document.getElementById('zoomableImage');
    if (!img) return;
    
    currentRotation = (currentRotation + 90) % 360;
    img.style.transform = `scale(${currentZoom}) rotate(${currentRotation}deg)`;
}

function closePDFModal() {
    const modal = document.getElementById('pdfModal');
    modal.classList.remove('show');
    document.body.style.overflow = 'auto';
    currentZoom = 1;
    currentRotation = 0;
    
    setTimeout(() => {
        document.getElementById('pdfViewerContainer').innerHTML = `
            <div class="pdf-loading">
                <i class="fas fa-spinner fa-spin"></i>
                <p>Memuatkan dokumen...</p>
            </div>
        `;
    }, 300);
}

document.getElementById('pdfModal')?.addEventListener('click', function(e) {
    if (e.target === this) {
        closePDFModal();
    }
});

document.addEventListener('keydown', function(e) {
    const pdfModal = document.getElementById('pdfModal');
    if (pdfModal && pdfModal.classList.contains('show')) {
        if (e.key === 'Escape') {
            closePDFModal();
        } else if (e.key === '+' || e.key === '=') {
            zoomImage('in');
        } else if (e.key === '-' || e.key === '_') {
            zoomImage('out');
        } else if (e.key === '0') {
            zoomImage('reset');
        } else if (e.key === 'r' || e.key === 'R') {
            rotateImage();
        }
    }
});

function viewDetails(data) {
    const detailsHTML = `
        <div class="detail-grid">
            <div class="detail-item">
                <div class="detail-label">Nama Ahli</div>
                <div class="detail-value">${data.nama_ahli}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">No. K/P Ahli</div>
                <div class="detail-value">${data.no_kp_ahli}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Nama Si Mati</div>
                <div class="detail-value">${data.nama_si_mati}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">No. K/P Si Mati</div>
                <div class="detail-value">${data.no_kp_si_mati}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Tarikh Kematian</div>
                <div class="detail-value">${new Date(data.tarikh_kematian).toLocaleDateString('ms-MY')}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Nama Waris</div>
                <div class="detail-value">${data.nama_waris}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">No. K/P Waris</div>
                <div class="detail-value">${data.no_kp_waris || '-'}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Hubungan</div>
                <div class="detail-value">${data.hubungan || '-'}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">No. Telefon Waris</div>
                <div class="detail-value">${data.no_telefon_waris || '-'}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Jumlah Tuntutan</div>
                <div class="detail-value">RM ${parseFloat(data.jumlah_tuntutan).toFixed(2)}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Status</div>
                <div class="detail-value">
                    <span class="status-badge ${data.status}">${data.status === 'pending' ? 'Menunggu' : (data.status === 'diluluskan' ? 'Diluluskan' : 'Ditolak')}</span>
                </div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Tarikh Permohonan</div>
                <div class="detail-value">${new Date(data.tarikh_mohon).toLocaleDateString('ms-MY')}</div>
            </div>
        </div>
        ${data.surat_kematian ? `
            <div style="margin-top: 20px; padding: 20px; background: linear-gradient(135deg, #e0f2fe, #bae6fd); border-radius: 12px; border-left: 4px solid #0284c7;">
                <div style="font-weight: 700; margin-bottom: 12px; color: #075985; font-size: 1.05rem;">
                    <i class="fas fa-file-medical"></i> Surat Kematian
                </div>
                <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                    <button onclick="viewPDF('${data.surat_kematian}', '${data.nama_si_mati}', '${data.surat_kematian.split('.').pop()}')" class="btn-pdf btn-view-pdf">
                        <i class="fas fa-eye"></i> Lihat
                    </button>
                    <a href="${data.surat_kematian}" download class="btn-pdf btn-download-pdf">
                        <i class="fas fa-download"></i> Muat Turun
                    </a>
                </div>
            </div>
        ` : '<div style="margin-top: 20px; padding: 15px; background: #fef3c7; border-radius: 12px; border-left: 4px solid #f59e0b;"><i class="fas fa-info-circle"></i> Tiada surat kematian dimuat naik</div>'}
        ${data.catatan ? `
            <div style="margin-top: 20px; padding: 15px; background: #fef3c7; border-radius: 12px; border-left: 4px solid #f59e0b;">
                <div style="font-weight: 600; margin-bottom: 8px; color: #92400e;">
                    <i class="fas fa-comment"></i> Catatan
                </div>
                <div style="color: #78350f;">${data.catatan}</div>
            </div>
        ` : ''}
        ${data.tarikh_proses ? `
            <div style="margin-top: 15px; padding: 15px; background: #e0e7ff; border-radius: 12px; border-left: 4px solid #6366f1;">
                <div style="font-weight: 600; margin-bottom: 8px; color: #3730a3;">
                    <i class="fas fa-clock"></i> Maklumat Pemprosesan
                </div>
                <div style="color: #4338ca;">
                    Diproses pada: ${new Date(data.tarikh_proses).toLocaleDateString('ms-MY', {year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit'})}
                </div>
            </div>
        ` : ''}
    `;
    
    document.getElementById('claimDetails').innerHTML = detailsHTML;
    openModal('viewModal');
}

function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    
    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
}

function openModal(modalId) {
    document.getElementById(modalId).classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('show');
    document.body.style.overflow = 'auto';
}

function processClaimModal(data) {
    document.getElementById('process_id').value = data.id_tuntutan;
    
    const detailsHTML = `
        <div style="background: #f7fafc; padding: 20px; border-radius: 12px; margin-bottom: 20px; border-left: 4px solid var(--primary);">
            <h3 style="color: var(--primary); margin-bottom: 15px;">
                <i class="fas fa-user"></i> ${data.nama_si_mati}
            </h3>
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
                <div>
                    <div style="font-size: 0.85rem; color: var(--text-light); margin-bottom: 5px;">Ahli</div>
                    <div style="font-weight: 600;">${data.nama_ahli}</div>
                </div>
                <div>
                    <div style="font-size: 0.85rem; color: var(--text-light); margin-bottom: 5px;">Waris</div>
                    <div style="font-weight: 600;">${data.nama_waris}</div>
                </div>
                <div>
                    <div style="font-size: 0.85rem; color: var(--text-light); margin-bottom: 5px;">Hubungan</div>
                    <div style="font-weight: 600;">${data.hubungan || '-'}</div>
                </div>
                <div>
                    <div style="font-size: 0.85rem; color: var(--text-light); margin-bottom: 5px;">Jumlah Tuntutan</div>
                    <div style="font-weight: 700; color: var(--gold); font-size: 1.3rem;">RM ${parseFloat(data.jumlah_tuntutan).toFixed(2)}</div>
                </div>
                <div>
                    <div style="font-size: 0.85rem; color: var(--text-light); margin-bottom: 5px;">Tarikh Kematian</div>
                    <div style="font-weight: 600;">${new Date(data.tarikh_kematian).toLocaleDateString('ms-MY')}</div>
                </div>
                <div>
                    <div style="font-size: 0.85rem; color: var(--text-light); margin-bottom: 5px;">Tarikh Permohonan</div>
                    <div style="font-weight: 600;">${new Date(data.tarikh_mohon).toLocaleDateString('ms-MY')}</div>
                </div>
            </div>
            
            ${data.surat_kematian ? `
                <div style="margin-top: 20px; padding: 20px; background: linear-gradient(135deg, #d1fae5, #a7f3d0); border-radius: 12px; border-left: 4px solid var(--success);">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px;">
                        <div>
                            <div style="font-weight: 700; color: #065f46; font-size: 1.1rem; margin-bottom: 5px;">
                                <i class="fas fa-file-medical"></i> Surat Kematian Tersedia
                            </div>
                            <div style="color: #047857; font-size: 0.9rem;">
                                <i class="fas fa-info-circle"></i> Dokumen telah dimuat naik untuk pengesahan
                            </div>
                        </div>
                        <div style="display: flex; gap: 10px;">
                            <button type="button" onclick="viewPDF('${data.surat_kematian}', '${data.nama_si_mati}', '${data.surat_kematian.split('.').pop()}')" class="btn-pdf btn-view-pdf">
                                <i class="fas fa-eye"></i> Lihat
                            </button>
                            <a href="${data.surat_kematian}" download class="btn-pdf btn-download-pdf">
                                <i class="fas fa-download"></i> Muat Turun
                            </a>
                        </div>
                    </div>
                </div>
            ` : `
                <div style="margin-top: 20px; padding: 20px; background: linear-gradient(135deg, #fee2e2, #fecaca); border-radius: 12px; border-left: 4px solid var(--danger);">
                    <div style="font-weight: 700; color: #991b1b; font-size: 1.1rem; margin-bottom: 5px;">
                        <i class="fas fa-exclamation-triangle"></i> AMARAN: Tiada Surat Kematian
                    </div>
                    <div style="color: #7f1d1d; font-size: 0.9rem;">
                        <i class="fas fa-info-circle"></i> Tuntutan ini tidak mempunyai surat kematian. Sila semak dengan teliti sebelum meluluskan.
                    </div>
                </div>
            `}
        </div>
    `;
    
    document.getElementById('processDetails').innerHTML = detailsHTML;
    openModal('processModal');
}

function confirmDelete(id) {
    if (confirm('⚠️ AMARAN!\n\nAdakah anda pasti mahu memadam rekod tuntutan ini?\n\nTindakan ini tidak boleh dibatalkan!')) {
        window.location.href = `manage_claims.php?delete=${id}`;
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
</script>

</body>
</html>