<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "ahli") {
    header("Location: index.php");
    exit;
}

$nama_ahli = htmlspecialchars($_SESSION['nama'] ?? 'Ahli Berdaftar');
$id_ahli = $_SESSION['id'] ?? 'M001';

// Sambungan database
require_once __DIR__ . '/config.php';

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Mark notification as read
if (isset($_GET['mark_read']) && !empty($_GET['mark_read'])) {
    $notif_id = $conn->real_escape_string($_GET['mark_read']);
    $conn->query("UPDATE notifikasi SET status='sudah_baca' WHERE id_notifikasi='$notif_id' AND id_user='$id_ahli'");
    header("Location: Notifikasi.php");
    exit;
}

// Mark all as read
if (isset($_POST['mark_all_read'])) {
    $conn->query("UPDATE notifikasi SET status='sudah_baca' WHERE id_user='$id_ahli' AND status='belum_baca'");
    header("Location: Notifikasi.php");
    exit;
}

// Get profile image
$profile_image = 'assets/images/logo masjid.png';
$profile_query = $conn->query("SELECT profile_image FROM users WHERE id_user='$id_ahli'");
if ($profile_query && $profile_row = $profile_query->fetch_assoc()) {
    if (!empty($profile_row['profile_image']) && file_exists('uploads/profile/' . $profile_row['profile_image'])) {
        $profile_image = 'uploads/profile/' . $profile_row['profile_image'];
    }
}

// Dapatkan semua notifikasi untuk ahli ini
$notifications = [];
$unread_count = 0;

// Query untuk notifikasi dari admin (dari table notifikasi)
$admin_notif_query = "
    SELECT 
        CONCAT('admin_', id_notifikasi) as id,
        id_notifikasi,
        tajuk as jenis,
        mesej,
        tarikh_hantar as tarikh,
        CASE 
            WHEN jenis = 'bayaran' THEN 'warning'
            WHEN jenis = 'tuntutan' THEN 'success'
            WHEN jenis = 'sistem' THEN 'danger'
            ELSE 'info'
        END as kategori,
        status,
        jenis as type_notif
    FROM notifikasi 
    WHERE id_user = ?
    ORDER BY tarikh_hantar DESC
";

$stmt = $conn->prepare($admin_notif_query);
$stmt->bind_param("i", $id_ahli);
$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $notifications[] = $row;
    if ($row['status'] == 'belum_baca') {
        $unread_count++;
    }
}
$stmt->close();

// Query untuk bayaran gagal (30 hari terakhir)
$bayaran_query = "
    SELECT 
        CONCAT('bayaran_', id_bayaran) as id,
        NULL as id_notifikasi,
        'Bayaran Gagal' as jenis,
        CONCAT('Bayaran untuk bulan ', 
            CASE 
                WHEN bulan_dipilih IS NOT NULL AND bulan_dipilih != '' THEN bulan_dipilih
                WHEN bulan > 0 THEN 
                    CASE bulan
                        WHEN 1 THEN 'Januari'
                        WHEN 2 THEN 'Februari'
                        WHEN 3 THEN 'Mac'
                        WHEN 4 THEN 'April'
                        WHEN 5 THEN 'Mei'
                        WHEN 6 THEN 'Jun'
                        WHEN 7 THEN 'Julai'
                        WHEN 8 THEN 'Ogos'
                        WHEN 9 THEN 'September'
                        WHEN 10 THEN 'Oktober'
                        WHEN 11 THEN 'November'
                        WHEN 12 THEN 'Disember'
                        ELSE 'Tidak Diketahui'
                    END
                ELSE 'Tidak Diketahui'
            END,
        ' telah GAGAL. Sila cuba lagi.') as mesej,
        tarikh_bayaran as tarikh,
        'danger' as kategori,
        'belum_baca' as status,
        'bayaran' as type_notif
    FROM bayaran 
    WHERE id_ahli = ? AND status = 'gagal'
    AND DATE(tarikh_bayaran) >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ORDER BY tarikh_bayaran DESC
";

$stmt1 = $conn->prepare($bayaran_query);
$stmt1->bind_param("i", $id_ahli);
$stmt1->execute();
$result1 = $stmt1->get_result();

while ($row = $result1->fetch_assoc()) {
    $notifications[] = $row;
}
$stmt1->close();

// Query untuk tuntutan ditolak
$tuntutan_ditolak_query = "
    SELECT 
        CONCAT('tuntutan_', id_tuntutan) as id,
        NULL as id_notifikasi,
        'Tuntutan Ditolak' as jenis,
        CONCAT('Permohonan tuntutan untuk si mati ', nama_si_mati, 
               ' telah DITOLAK.', 
               CASE WHEN catatan IS NOT NULL AND catatan != '' 
                    THEN CONCAT(' Sebab: ', catatan)
                    ELSE ''
               END) as mesej,
        COALESCE(tarikh_proses, tarikh_mohon) as tarikh,
        'danger' as kategori,
        'belum_baca' as status,
        'tuntutan' as type_notif
    FROM tuntutan 
    WHERE id_user = ? AND status = 'ditolak'
    AND DATE(COALESCE(tarikh_proses, tarikh_mohon)) >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ORDER BY tarikh DESC
";

$stmt2 = $conn->prepare($tuntutan_ditolak_query);
$stmt2->bind_param("i", $id_ahli);
$stmt2->execute();
$result2 = $stmt2->get_result();

while ($row = $result2->fetch_assoc()) {
    $notifications[] = $row;
}
$stmt2->close();

// Query untuk tuntutan diluluskan
$tuntutan_lulus_query = "
    SELECT 
        CONCAT('tuntutan_approved_', id_tuntutan) as id,
        NULL as id_notifikasi,
        'Tuntutan Diluluskan' as jenis,
        CONCAT('Permohonan tuntutan untuk si mati ', nama_si_mati, 
               ' telah DILULUSKAN. Jumlah: RM', FORMAT(jumlah_tuntutan, 2)) as mesej,
        COALESCE(tarikh_proses, tarikh_mohon) as tarikh,
        'success' as kategori,
        'belum_baca' as status,
        'tuntutan' as type_notif
    FROM tuntutan 
    WHERE id_user = ? AND status = 'diluluskan'
    AND DATE(COALESCE(tarikh_proses, tarikh_mohon)) >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    ORDER BY tarikh DESC
";

$stmt3 = $conn->prepare($tuntutan_lulus_query);
$stmt3->bind_param("i", $id_ahli);
$stmt3->execute();
$result3 = $stmt3->get_result();

while ($row = $result3->fetch_assoc()) {
    $notifications[] = $row;
}
$stmt3->close();

$conn->close();

// Sort notifications by date
usort($notifications, function($a, $b) {
    return strtotime($b['tarikh']) - strtotime($a['tarikh']);
});

// Count statistics
$total_notifications = count($notifications);
$read_count = count(array_filter($notifications, function($n) { 
    return $n['status'] == 'sudah_baca'; 
}));
$attention_count = count(array_filter($notifications, function($n) { 
    return $n['kategori'] == 'danger'; 
}));
$success_count = count(array_filter($notifications, function($n) { 
    return $n['kategori'] == 'success'; 
}));

// Tentukan menu aktif
$current_page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifikasi - e-Khairat</title>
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
            --info: #3b82f6;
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
            background-image: url('assets/images/corak.png');
            background-size: cover;
            background-attachment: fixed;
            background-position: center;
            background-repeat: repeat;
            color: var(--text-dark);
            min-height: 100vh;
            display: flex;
            position: relative;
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
            overflow-y: auto;
        }

        .nav-item {
            margin-bottom: 5px;
        }

        .nav-item a {
            display: flex;
            align-items: center;
            padding: 14px 18px;
            color: rgba(255,255,255,0.85);
            text-decoration: none;
            transition: all 0.3s;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-weight: 500;
            border-radius: 12px;
            gap: 12px;
            white-space: nowrap;
            position: relative;
        }

        .nav-item a i {
            font-size: calc(1.1rem * var(--font-size-multiplier));
            width: 24px;
            text-align: center;
            flex-shrink: 0;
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

        .notification-badge {
            position: absolute;
            top: 8px;
            right: 15px;
            background: var(--danger);
            color: var(--white);
            font-size: calc(0.7rem * var(--font-size-multiplier));
            font-weight: 700;
            padding: 3px 7px;
            border-radius: 10px;
            min-width: 20px;
            text-align: center;
            animation: badgePulse 2s infinite;
        }

        @keyframes badgePulse {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.1); }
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

        .main-content {
            flex-grow: 1;
            margin-left: var(--sidebar-width);
            padding: 40px;
            width: calc(100% - var(--sidebar-width));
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
            text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
        }

        .main-header h1 {
            font-size: calc(2.5rem * var(--font-size-multiplier));
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 8px;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.05);
        }

        .main-header p {
            color: var(--text-dark);
            font-size: calc(1.05rem * var(--font-size-multiplier));
            font-weight: 500;
        }

        .notification-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 40px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            padding: 25px;
            border-radius: 16px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.08);
            border-left: 4px solid var(--primary);
            transition: all 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.12);
        }

        .stat-card i {
            font-size: calc(2rem * var(--font-size-multiplier));
            color: var(--primary);
            margin-bottom: 12px;
        }

        .stat-card h3 {
            font-size: calc(2rem * var(--font-size-multiplier));
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 5px;
        }

        .stat-card p {
            color: var(--text-light);
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        .notification-container {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            padding: 40px;
            border-radius: 24px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.12);
            border: 1px solid rgba(226, 232, 240, 0.8);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--gold);
        }

        .section-title {
            font-size: calc(1.8rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
        }

        .mark-all-btn {
            padding: 10px 20px;
            background: var(--primary);
            color: var(--white);
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .mark-all-btn:hover {
            background: var(--blue);
            transform: translateY(-2px);
        }

        .view-all-btn {
            padding: 12px 24px;
            background: linear-gradient(135deg, var(--gold), #f4d03f);
            color: var(--dark);
            border: none;
            border-radius: 12px;
            font-weight: 700;
            font-size: calc(1rem * var(--font-size-multiplier));
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin: 30px auto 0;
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.3);
        }

        .view-all-btn:hover {
            background: linear-gradient(135deg, #f4d03f, var(--gold));
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(212, 175, 55, 0.5);
        }

        .notification-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        .notification-item {
            padding: 25px;
            border-radius: 16px;
            border-left: 4px solid;
            background: rgba(255, 255, 255, 0.95);
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            transition: all 0.3s;
            animation: slideIn 0.5s ease-out;
            position: relative;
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

        .notification-item:hover {
            transform: translateY(-3px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.12);
        }

        .notification-item.danger {
            border-left-color: var(--danger);
            background: linear-gradient(135deg, rgba(239, 68, 68, 0.05) 0%, rgba(255, 255, 255, 0.95) 100%);
        }

        .notification-item.success {
            border-left-color: var(--success);
            background: linear-gradient(135deg, rgba(16, 185, 129, 0.05) 0%, rgba(255, 255, 255, 0.95) 100%);
        }

        .notification-item.warning {
            border-left-color: var(--warning);
            background: linear-gradient(135deg, rgba(245, 158, 11, 0.05) 0%, rgba(255, 255, 255, 0.95) 100%);
        }

        .notification-item.info {
            border-left-color: var(--info);
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.05) 0%, rgba(255, 255, 255, 0.95) 100%);
        }

        .notification-item.unread {
            background: linear-gradient(135deg, rgba(212, 175, 55, 0.08) 0%, rgba(255, 255, 255, 0.95) 100%);
            border-left-width: 6px;
        }

        .unread-indicator {
            position: absolute;
            top: 25px;
            right: 25px;
            background: var(--danger);
            color: var(--white);
            padding: 4px 10px;
            border-radius: 12px;
            font-size: calc(0.75rem * var(--font-size-multiplier));
            font-weight: 700;
        }

        .notification-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
        }

        .notification-type {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .notification-type i {
            font-size: calc(1.5rem * var(--font-size-multiplier));
        }

        .notification-item.danger .notification-type i {
            color: var(--danger);
        }

        .notification-item.success .notification-type i {
            color: var(--success);
        }

        .notification-item.warning .notification-type i {
            color: var(--warning);
        }

        .notification-item.info .notification-type i {
            color: var(--info);
        }

        .notification-type span {
            font-weight: 700;
            font-size: calc(1.1rem * var(--font-size-multiplier));
            color: var(--text-dark);
        }

        .notification-date {
            color: var(--text-light);
            font-size: calc(0.85rem * var(--font-size-multiplier));
            font-weight: 500;
        }

        .notification-message {
            color: var(--text-dark);
            line-height: 1.6;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            margin-bottom: 15px;
        }

        .notification-actions {
            display: flex;
            gap: 10px;
        }

        .mark-read-btn {
            padding: 8px 16px;
            background: var(--success);
            color: var(--white);
            border: none;
            border-radius: 8px;
            font-size: calc(0.85rem * var(--font-size-multiplier));
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
        }

        .mark-read-btn:hover {
            background: #059669;
            transform: translateY(-2px);
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-light);
        }

        .empty-state i {
            font-size: calc(5rem * var(--font-size-multiplier));
            color: var(--text-light);
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: calc(1.5rem * var(--font-size-multiplier));
            color: var(--text-dark);
            margin-bottom: 10px;
        }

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

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 2000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(5px);
            animation: fadeIn 0.3s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .modal.active {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-content {
            background: var(--white);
            border-radius: 24px;
            width: 90%;
            max-width: 900px;
            max-height: 85vh;
            overflow-y: auto;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            animation: slideUp 0.4s ease;
            position: relative;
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

        .modal-header {
            padding: 30px;
            background: linear-gradient(135deg, var(--primary), var(--blue));
            border-radius: 24px 24px 0 0;
            color: var(--white);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .modal-header h2 {
            font-size: calc(1.8rem * var(--font-size-multiplier));
            font-weight: 700;
            margin: 0;
        }

        .modal-close {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: var(--white);
            font-size: calc(2rem * var(--font-size-multiplier));
            width: 40px;
            height: 40px;
            border-radius: 50%;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-close:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 30px;
        }

        .modal-notification-list {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }

        @media (max-width: 768px) {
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
                padding: 24px;
                width: 100%;
            }

            .main-header h1 {
                font-size: calc(2rem * var(--font-size-multiplier));
            }

            .notification-stats {
                grid-template-columns: 1fr;
            }

            .section-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }

            .modal-content {
                width: 95%;
                max-height: 90vh;
            }

            .modal-header {
                padding: 20px;
            }

            .modal-body {
                padding: 20px;
            }
        }
    </style>
</head>
<body>

<?php require 'sidebar.php'; ?>

<div class="main-content">
    
    <div class="main-header">
        <div class="bismillah">بسم الله الرحمن الرحيم</div>
        <h1>Notifikasi</h1>
        <p>Paparan status bayaran, tuntutan dan makluman dari admin</p>
    </div>

    <div class="notification-stats">
        <div class="stat-card">
            <i class="fas fa-bell"></i>
            <h3><?= $total_notifications ?></h3>
            <p>Jumlah Notifikasi</p>
        </div>
        <div class="stat-card" style="border-left-color: var(--warning);">
            <i class="fas fa-envelope" style="color: var(--warning);"></i>
            <h3 style="color: var(--warning);"><?= $unread_count ?></h3>
            <p>Belum Dibaca</p>
        </div>
        <div class="stat-card" style="border-left-color: var(--danger);">
            <i class="fas fa-exclamation-circle" style="color: var(--danger);"></i>
            <h3 style="color: var(--danger);"><?= $attention_count ?></h3>
            <p>Memerlukan Perhatian</p>
        </div>
        <div class="stat-card" style="border-left-color: var(--success);">
            <i class="fas fa-check-circle" style="color: var(--success);"></i>
            <h3 style="color: var(--success);"><?= $success_count ?></h3>
            <p>Diluluskan</p>
        </div>
    </div>

    <div class="notification-container">
        <div class="section-header">
            <h2 class="section-title"><i class="fas fa-list"></i> Notifikasi Terkini (5 Terbaru)</h2>
            <?php if ($unread_count > 0): ?>
                <form method="POST" style="display: inline;" onsubmit="return confirmMarkAll()">
                    <button type="submit" name="mark_all_read" class="mark-all-btn">
                        <i class="fas fa-check-double"></i> Tandakan Semua Dibaca
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (empty($notifications)): ?>
            <div class="empty-state">
                <i class="fas fa-bell-slash"></i>
                <h3>Tiada Notifikasi</h3>
                <p>Anda tidak mempunyai sebarang notifikasi pada masa ini.</p>
            </div>
        <?php else: ?>
            <div class="notification-list">
                <?php 
                $recent_notifications = array_slice($notifications, 0, 5);
                foreach ($recent_notifications as $notif): 
                ?>
                    <div class="notification-item <?= $notif['kategori'] ?> <?= $notif['status'] == 'belum_baca' ? 'unread' : '' ?>">
                        <?php if ($notif['status'] == 'belum_baca'): ?>
                            <span class="unread-indicator">BARU</span>
                        <?php endif; ?>
                        
                        <div class="notification-header">
                            <div class="notification-type">
                                <i class="fas fa-<?= $notif['kategori'] == 'danger' ? 'exclamation-circle' : ($notif['kategori'] == 'success' ? 'check-circle' : ($notif['kategori'] == 'warning' ? 'exclamation-triangle' : 'info-circle')) ?>"></i>
                                <span><?= htmlspecialchars($notif['jenis']) ?></span>
                            </div>
                            <div class="notification-date">
                                <i class="fas fa-clock"></i>
                                <?= date('d/m/Y H:i', strtotime($notif['tarikh'])) ?>
                            </div>
                        </div>
                        
                        <div class="notification-message">
                            <?= htmlspecialchars($notif['mesej']) ?>
                        </div>

                        <?php if ($notif['status'] == 'belum_baca' && !empty($notif['id_notifikasi'])): ?>
                            <div class="notification-actions">
                                <a href="Notifikasi.php?mark_read=<?= $notif['id_notifikasi'] ?>" class="mark-read-btn">
                                    <i class="fas fa-check"></i> Tandakan Dibaca
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (count($notifications) > 5): ?>
                <button class="view-all-btn" onclick="openModal()">
                    <i class="fas fa-expand-alt"></i>
                    Lihat Semua Notifikasi (<?= count($notifications) - 5 ?> Lagi)
                </button>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div style="text-align: center; margin-top: 30px;">
        <a href="dashboardahli.php" style="color: var(--primary); text-decoration: none; font-weight: 600;">
            <i class="fas fa-arrow-left"></i> Kembali ke Halaman Utama
        </a>
    </div>
</div>

<!-- Modal untuk semua notifikasi -->
<div id="notificationModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-bell"></i> Semua Notifikasi (<?= $total_notifications ?>)</h2>
            <button class="modal-close" onclick="closeModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">
            <div class="modal-notification-list">
                <?php foreach ($notifications as $notif): ?>
                    <div class="notification-item <?= $notif['kategori'] ?> <?= $notif['status'] == 'belum_baca' ? 'unread' : '' ?>">
                        <?php if ($notif['status'] == 'belum_baca'): ?>
                            <span class="unread-indicator">BARU</span>
                        <?php endif; ?>
                        
                        <div class="notification-header">
                            <div class="notification-type">
                                <i class="fas fa-<?= $notif['kategori'] == 'danger' ? 'exclamation-circle' : ($notif['kategori'] == 'success' ? 'check-circle' : ($notif['kategori'] == 'warning' ? 'exclamation-triangle' : 'info-circle')) ?>"></i>
                                <span><?= htmlspecialchars($notif['jenis']) ?></span>
                            </div>
                            <div class="notification-date">
                                <i class="fas fa-clock"></i>
                                <?= date('d/m/Y H:i', strtotime($notif['tarikh'])) ?>
                            </div>
                        </div>
                        
                        <div class="notification-message">
                            <?= htmlspecialchars($notif['mesej']) ?>
                        </div>

                        <?php if ($notif['status'] == 'belum_baca' && !empty($notif['id_notifikasi'])): ?>
                            <div class="notification-actions">
                                <a href="Notifikasi.php?mark_read=<?= $notif['id_notifikasi'] ?>" class="mark-read-btn">
                                    <i class="fas fa-check"></i> Tandakan Dibaca
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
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
    localStorage.setItem('notifikasiFontSize', currentFontSize);
    
    // Update label dengan feedback visual
    if (label) {
        label.textContent = `Saiz: ${(currentFontSize * 100).toFixed(0)}%`;
        label.style.color = currentFontSize > 1 ? '#f4d03f' : 
                           currentFontSize < 1 ? '#97be5a' : 'white';
    }
}

// Load saved font size dan update label
window.addEventListener('DOMContentLoaded', function() {
    const savedSize = localStorage.getItem('notifikasiFontSize');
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
// MODAL FUNCTIONS
// ============================================
function openModal() {
    document.getElementById('notificationModal').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeModal() {
    document.getElementById('notificationModal').classList.remove('active');
    document.body.style.overflow = 'auto';
}

// Close modal when clicking outside
window.onclick = function(event) {
    const modal = document.getElementById('notificationModal');
    if (event.target == modal) {
        closeModal();
    }
}

// Close modal with ESC key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeModal();
    }
});

// ============================================
// OTHER FUNCTIONS
// ============================================

function confirmMarkAll() {
    return confirm('✅ Tandakan semua notifikasi sebagai sudah dibaca?\n\nTindakan ini tidak boleh dibatalkan.');
}

function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    
    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
}

// Auto-hide sidebar overlay
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    
    if (overlay) {
        overlay.addEventListener('click', function() {
            sidebar.classList.remove('active');
            overlay.classList.remove('active');
        });
    }
});

// Auto-hide alerts
setTimeout(function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(function(alert) {
        alert.style.transition = 'opacity 0.5s';
        alert.style.opacity = '0';
        setTimeout(function() {
            alert.style.display = 'none';
        }, 500);
    });
}, 5000);

console.log('✅ Notifikasi Page Ready');
console.log('🔧 Font Controller Enhanced - SAMA SEPERTI DASHBOARDAHLI');
console.log('🎨 Design: Gradient emas + animasi pulse konsisten');
console.log('📋 Modal: Showing all <?= $total_notifications ?> notifications');
</script>

</body>
</html>