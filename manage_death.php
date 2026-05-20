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

// Ensure berita_terkini table exists with correct structure
$table_check = $conn->query("SHOW TABLES LIKE 'berita_terkini'");
if ($table_check->num_rows == 0) {
    $create_table = "CREATE TABLE berita_terkini (
        id INT AUTO_INCREMENT PRIMARY KEY,
        jenis VARCHAR(50) NOT NULL,
        nama VARCHAR(255) NOT NULL,
        tarikh DATE NOT NULL,
        keterangan TEXT,
        status ENUM('aktif', 'tidak_aktif') DEFAULT 'aktif',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_status (status),
        INDEX idx_tarikh (tarikh)
    )";
    $conn->query($create_table);
}

// Filters - HANYA SEARCH SAHAJA
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Query - Paparkan SEMUA data, filter hanya untuk search
$query = "SELECT k.*, u.nama as nama_ahli, u.no_kp as no_kp_ahli 
          FROM kematian k
          JOIN users u ON k.id_ahli = u.id_user
          WHERE 1=1";

if (!empty($search)) {
    $query .= " AND (k.nama_simati LIKE '%$search%' OR k.nama_pelapor LIKE '%$search%' OR u.nama LIKE '%$search%')";
}

$query .= " ORDER BY k.tarikh_kematian DESC";
$result = $conn->query($query);

// Statistics
$total_kematian = $conn->query("SELECT COUNT(*) as total FROM kematian")->fetch_assoc()['total'];
$belum = $conn->query("SELECT COUNT(*) as total FROM kematian WHERE status_tuntutan='belum'")->fetch_assoc()['total'];
$sedang_proses = $conn->query("SELECT COUNT(*) as total FROM kematian WHERE status_tuntutan='sedang_proses'")->fetch_assoc()['total'];
$selesai = $conn->query("SELECT COUNT(*) as total FROM kematian WHERE status_tuntutan='selesai'")->fetch_assoc()['total'];
$tahun_ini = $conn->query("SELECT COUNT(*) as total FROM kematian WHERE YEAR(tarikh_kematian) = YEAR(CURDATE())")->fetch_assoc()['total'];

$current_page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Urus Kematian - e-Khairat Masjid Shuhada</title>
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
        /* FONT CONTROLLER - SAMA DESIGN MANAGE MEMBER  */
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

        /* Reset button (3rd child) — green like manage_members */
        .font-controller-btn:nth-child(3) {
            background: linear-gradient(135deg, var(--secondary), #97be5a);
            color: var(--white);
            border: 3px solid var(--white);
        }

        .font-controller-btn:nth-child(3):hover {
            background: linear-gradient(135deg, #86ae4a, var(--secondary));
        }

        /* ============================================ */
        /* SIDEBAR                                      */
        /* ============================================ */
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
            transition: transform 0.3s ease;
        }

        .sidebar::-webkit-scrollbar { width: 6px; }
        .sidebar::-webkit-scrollbar-track { background: rgba(0,0,0,0.1); }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.3); border-radius: 10px; }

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

        .user-info { flex: 1; }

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

        .nav-item { margin-bottom: 5px; }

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

        /* ============================================ */
        /* MOBILE MENU                                  */
        /* ============================================ */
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

        .sidebar-overlay.active { opacity: 1; }

        /* ============================================ */
        /* MAIN CONTENT                                 */
        /* ============================================ */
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
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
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

        /* ============================================ */
        /* ALERTS                                       */
        /* ============================================ */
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

        /* ============================================ */
        /* STATS GRID                                   */
        /* ============================================ */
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
        .stat-card.info::before { background: linear-gradient(90deg, #3b82f6, #60a5fa); }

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

        .stat-card.info .stat-icon {
            background: linear-gradient(135deg, #3b82f6, #60a5fa);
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

        /* ============================================ */
        /* CONTROL BAR                                  */
        /* ============================================ */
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

        /* ============================================ */
        /* BUTTONS                                      */
        /* ============================================ */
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

        /* ============================================ */
        /* TABLE                                        */
        /* ============================================ */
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

        /* ============================================ */
        /* HEBAHKAN BUTTON & STATUS                     */
        /* ============================================ */
        .btn-hebahkan {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            padding: 14px 32px;
            background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 50%, #fcd34d 100%);
            color: white;
            border: none;
            border-radius: 30px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-weight: 700;
            cursor: pointer;
            transition: all 0.4s cubic-bezier(0.68, -0.55, 0.265, 1.55);
            box-shadow: 0 5px 20px rgba(245, 158, 11, 0.4);
            text-transform: uppercase;
            letter-spacing: 1px;
            position: relative;
            overflow: hidden;
            min-width: 180px;
        }

        .btn-hebahkan::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.4);
            transform: translate(-50%, -50%);
            transition: width 0.6s ease, height 0.6s ease;
        }

        .btn-hebahkan:hover::before {
            width: 300px;
            height: 300px;
        }

        .btn-hebahkan:hover {
            transform: translateY(-4px) scale(1.08);
            box-shadow: 0 10px 30px rgba(245, 158, 11, 0.6);
            background: linear-gradient(135deg, #ea580c 0%, #f59e0b 50%, #fbbf24 100%);
        }

        .btn-hebahkan:active {
            transform: translateY(-2px) scale(1.05);
            box-shadow: 0 5px 20px rgba(245, 158, 11, 0.4);
        }

        .btn-hebahkan i {
            font-size: 1.2rem;
            animation: pulse-icon 2s ease-in-out infinite;
        }

        @keyframes pulse-icon {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.3); opacity: 0.8; }
        }

        .hebah-status {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 12px 28px;
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            border: 3px solid #10b981;
            border-radius: 30px;
            color: #065f46;
            font-size: calc(0.9rem * var(--font-size-multiplier));
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            box-shadow: 0 5px 20px rgba(16, 185, 129, 0.3);
            min-width: 180px;
            justify-content: center;
        }

        .hebah-status i {
            font-size: 1.3rem;
            color: #10b981;
            animation: checkBounce 2s ease-in-out infinite;
        }

        @keyframes checkBounce {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.2); }
        }

        .status-info {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 24px;
            background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
            border: 2px solid #cbd5e1;
            border-radius: 25px;
            color: #64748b;
            font-size: calc(0.85rem * var(--font-size-multiplier));
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            min-width: 180px;
            justify-content: center;
        }

        .status-info i {
            font-size: 1.1rem;
        }

        .status-info.pending-info {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            border-color: #fbbf24;
            color: #92400e;
        }

        .status-info.pending-info i {
            color: #f59e0b;
        }

        .status-info.rejected-info {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            border-color: #f87171;
            color: #991b1b;
        }

        .status-info.rejected-info i {
            color: #ef4444;
        }

        /* ============================================ */
        /* RESPONSIVE                                   */
        /* ============================================ */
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

            .menu-toggle { display: block; }

            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }

            .sidebar-overlay { display: block; }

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

            table {
                font-size: calc(0.8rem * var(--font-size-multiplier));
            }

            thead th,
            tbody td {
                padding: 12px 10px;
            }

            .btn-hebahkan,
            .hebah-status,
            .status-info {
                min-width: 140px;
                padding: 10px 20px;
                font-size: calc(0.8rem * var(--font-size-multiplier));
            }

            .btn-hebahkan i,
            .hebah-status i,
            .status-info i {
                font-size: 1rem;
            }
        }
    </style>
</head>
<body>

<?php require 'sidebar_admin.php'; ?>

<!-- ============================================ -->
<!-- MAIN CONTENT                                 -->
<!-- ============================================ -->
<div class="main-content">
    <div class="main-header">
        <div class="bismillah">بسم الله الرحمن الرحيم</div>
        <h1><i class="fas fa-clipboard-list"></i> Urus Kematian</h1>
        <p>Pengurusan Rekod Kematian Ahli</p>
    </div>

    <?php if ($message): ?>
        <div class="alert <?= $message_type ?>">
            <i class="fas fa-<?= $message_type == 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
            <span><?= $message ?></span>
        </div>
    <?php endif; ?>

    <!-- Stats Grid -->
    <div class="stats-grid">
        <div class="stat-card primary">
            <div class="stat-icon"><i class="fas fa-clipboard-list"></i></div>
            <div class="stat-label">Jumlah Rekod</div>
            <div class="stat-value"><?= number_format($total_kematian) ?></div>
        </div>

        <div class="stat-card warning">
            <div class="stat-icon"><i class="fas fa-exclamation-circle"></i></div>
            <div class="stat-label">Belum</div>
            <div class="stat-value"><?= number_format($belum) ?></div>
        </div>

        <div class="stat-card info">
            <div class="stat-icon"><i class="fas fa-sync"></i></div>
            <div class="stat-label">Sedang Proses</div>
            <div class="stat-value"><?= number_format($sedang_proses) ?></div>
        </div>

        <div class="stat-card success">
            <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
            <div class="stat-label">Selesai</div>
            <div class="stat-value"><?= number_format($selesai) ?></div>
        </div>

        <div class="stat-card danger">
            <div class="stat-icon"><i class="fas fa-calendar-day"></i></div>
            <div class="stat-label">Tahun Ini</div>
            <div class="stat-value"><?= number_format($tahun_ini) ?></div>
        </div>
    </div>

    <!-- Control Bar — Search Only -->
    <div class="control-bar">
        <div class="search-box">
            <i class="fas fa-search"></i>
            <form method="GET" style="display: contents;">
                <input type="text" name="search" placeholder="Cari nama si mati, pelapor atau ahli..." value="<?= htmlspecialchars($search) ?>" onchange="this.form.submit()">
            </form>
        </div>
    </div>

    <!-- Death Records Table -->
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Bil</th>
                    <th>Nama Si Mati</th>
                    <th>No. K/P Si Mati</th>
                    <th>Tarikh Kematian</th>
                    <th>Nama Ahli</th>
                    <th>Pelapor</th>
                    <th>Surat Kematian</th>
                    <th>Status</th>
                    <th>Hebahkan</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $bil = 1;
                if ($result && $result->num_rows > 0):
                    while($row = $result->fetch_assoc()): 
                ?>
                    <tr>
                        <td><strong><?= $bil++ ?></strong></td>
                        <td><strong><?= htmlspecialchars($row['nama_simati']) ?></strong></td>
                        <td><?= htmlspecialchars($row['no_kp_simati']) ?></td>
                        <td><?= date('d/m/Y', strtotime($row['tarikh_kematian'])) ?></td>
                        <td><?= htmlspecialchars($row['nama_ahli']) ?></td>
                        <td><?= htmlspecialchars($row['nama_pelapor']) ?></td>
                        <td>
                            <?php if (!empty($row['surat_kematian'])): ?>
                                <a href="<?= htmlspecialchars($row['surat_kematian']) ?>" class="btn btn-success btn-sm" download title="Muat Turun">
                                    <i class="fas fa-file-pdf"></i> PDF
                                </a>
                            <?php else: ?>
                                <span style="color: #cbd5e0;">Tiada</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php
                            $status_class = '';
                            $status_text = '';
                            switch($row['status_tuntutan']) {
                                case 'belum':
                                    $status_class = 'pending';
                                    $status_text = 'Belum';
                                    break;
                                case 'sedang_proses':
                                    $status_class = 'diluluskan';
                                    $status_text = 'Sedang Proses';
                                    break;
                                case 'selesai':
                                    $status_class = 'diluluskan';
                                    $status_text = 'Selesai';
                                    break;
                            }
                            ?>
                            <span class="status-badge <?= $status_class ?>"><?= $status_text ?></span>
                        </td>
                        <td style="text-align: center;">
                            <?php if ($row['status_tuntutan'] == 'selesai'): ?>
                                <?php $is_hebah = ($row['hebahkan'] == 1); ?>
                                
                                <?php if (!$is_hebah): ?>
                                <button class="btn-hebahkan" 
                                        onclick="hebahkanKematian(<?= $row['id_kematian'] ?>, '<?= htmlspecialchars($row['nama_simati']) ?>')" 
                                        title="Klik untuk hebahkan kematian ini di halaman utama">
                                    <i class="fas fa-bullhorn"></i> HEBAHKAN
                                </button>
                                <?php else: ?>
                                <div class="hebah-status">
                                    <i class="fas fa-check-circle"></i> 
                                    <span>SUDAH HEBAH</span>
                                </div>
                                <?php endif; ?>
                                
                            <?php elseif ($row['status_tuntutan'] == 'sedang_proses'): ?>
                                <div class="status-info pending-info">
                                    <i class="fas fa-clock"></i>
                                    <span>Sedang Proses</span>
                                </div>
                                
                            <?php elseif ($row['status_tuntutan'] == 'belum'): ?>
                                <div class="status-info rejected-info">
                                    <i class="fas fa-times-circle"></i>
                                    <span>Belum</span>
                                </div>
                                
                            <?php else: ?>
                                <div class="status-info">
                                    <i class="fas fa-minus-circle"></i>
                                    <span>-</span>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php 
                    endwhile;
                else:
                ?>
                    <tr>
                        <td colspan="9" style="text-align: center; padding: 60px 20px;">
                            <i class="fas fa-clipboard-list" style="font-size: 4rem; color: #cbd5e0; display: block; margin-bottom: 20px; opacity: 0.3;"></i>
                            <p style="color: #718096; font-size: 1.1rem; font-weight: 500;">
                                Tiada rekod kematian dijumpai
                            </p>
                            <?php if (!empty($search)): ?>
                                <p style="color: #a0aec0; margin-top: 10px;">
                                    Tiada hasil untuk carian: <strong>"<?= htmlspecialchars($search) ?>"</strong>
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ============================================ -->
<!-- JAVASCRIPT                                   -->
<!-- ============================================ -->
<script>
// ============================================
// FONT SIZE CONTROLLER — SAMA LOGIC MANAGE MEMBER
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

    currentFontSize = Math.round(currentFontSize * 10) / 10;

    document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
    document.querySelector('.font-controller-label').textContent = 'Saiz: ' + Math.round(currentFontSize * 100) + '%';
    localStorage.setItem('adminFontSize', currentFontSize);
}

// Load saved font size
window.addEventListener('DOMContentLoaded', function() {
    const savedSize = localStorage.getItem('adminFontSize');
    if (savedSize) {
        currentFontSize = parseFloat(savedSize);
        document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
        document.querySelector('.font-controller-label').textContent = 'Saiz: ' + Math.round(currentFontSize * 100) + '%';
    }
});

// ============================================
// SIDEBAR TOGGLE (MOBILE)
// ============================================
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('active');
    document.querySelector('.sidebar-overlay').classList.toggle('active');
}

// ============================================
// HEBAHKAN FUNCTION
// ============================================
function hebahkanKematian(id_kematian, nama_simati) {
    const userConfirmed = confirm(
        "╔═══════════════════════════════════════════╗\n" +
        "║        🔔 HEBAHKAN KEMATIAN               ║\n" +
        "╚═══════════════════════════════════════════╝\n\n" +
        "📢 PERHATIAN PENTING!\n\n" +
        "Anda akan HEBAHKAN maklumat kematian:\n" +
        "👤 Nama Si Mati: " + nama_simati + "\n\n" +
        "✅ Maklumat akan dipaparkan di halaman utama\n" +
        "✅ Semua pengunjung boleh lihat\n" +
        "✅ Akan muncul di News Ticker\n\n" +
        "Adakah anda pasti mahu meneruskan?"
    );
    
    if (!userConfirmed) return;
    
    const loadingOverlay = document.createElement('div');
    loadingOverlay.id = 'loading-overlay-hebah';
    loadingOverlay.style.cssText = `
        position: fixed; top: 0; left: 0; width: 100%; height: 100%;
        background: rgba(0, 0, 0, 0.8); backdrop-filter: blur(8px); z-index: 99999;
        display: flex; align-items: center; justify-content: center; animation: fadeIn 0.3s ease;
    `;
    
    loadingOverlay.innerHTML = `
        <div style="background: white; padding: 50px 70px; border-radius: 25px; text-align: center; 
                    box-shadow: 0 25px 80px rgba(0,0,0,0.5); animation: slideUp 0.4s ease;">
            <div style="width: 80px; height: 80px; margin: 0 auto 25px;">
                <i class="fas fa-spinner fa-spin" style="font-size: 5rem; color: #f59e0b;"></i>
            </div>
            <h2 style="color: var(--primary); margin-bottom: 15px; font-size: 1.8rem; font-weight: 800;">
                Sedang Memproses...
            </h2>
            <p style="color: var(--text-light); font-size: 1.1rem; margin: 0;">
                Sila tunggu sebentar
            </p>
        </div>
    `;
    
    document.body.appendChild(loadingOverlay);
    
    const style = document.createElement('style');
    style.textContent = `
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        @keyframes slideUp { from { opacity: 0; transform: translateY(30px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes successPop { 0% { opacity: 0; transform: scale(0.5); } 50% { transform: scale(1.1); } 100% { opacity: 1; transform: scale(1); } }
    `;
    document.head.appendChild(style);
    
    fetch('hebahkan_kematian.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: 'id_kematian=' + encodeURIComponent(id_kematian)
    })
    .then(response => response.json())
    .then(data => {
        const overlay = document.getElementById('loading-overlay-hebah');
        if (overlay) document.body.removeChild(overlay);
        
        if (data.success) {
            const successDiv = document.createElement('div');
            successDiv.style.cssText = `
                position: fixed; top: 50%; left: 50%; transform: translate(-50%, -50%);
                background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
                padding: 50px 60px; border-radius: 25px; box-shadow: 0 25px 80px rgba(16, 185, 129, 0.5);
                z-index: 100000; text-align: center; border: 4px solid #10b981;
                animation: successPop 0.6s cubic-bezier(0.68, -0.55, 0.265, 1.55); max-width: 600px;
            `;
            
            successDiv.innerHTML = `
                <div style="width: 100px; height: 100px; margin: 0 auto 25px; background: white; border-radius: 50%; 
                            display: flex; align-items: center; justify-content: center; box-shadow: 0 10px 30px rgba(16, 185, 129, 0.3);">
                    <i class="fas fa-check-circle" style="font-size: 4rem; color: #10b981;"></i>
                </div>
                <h2 style="color: #065f46; margin-bottom: 20px; font-size: 2rem; font-weight: 800;">
                    ✅ BERJAYA DIHEBAHKAN!
                </h2>
                <p style="color: #047857; font-size: 1.15rem; line-height: 1.8; margin-bottom: 25px;">
                    ${data.message}
                </p>
                <div style="background: white; padding: 18px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1);">
                    <p style="color: #065f46; font-size: 0.95rem; margin: 0; font-weight: 600;">
                        <i class="fas fa-info-circle"></i> Halaman akan dimuat semula dalam 3 saat...
                    </p>
                </div>
            `;
            
            document.body.appendChild(successDiv);
            setTimeout(() => location.reload(), 3000);
        } else {
            alert(
                "╔═══════════════════════════════════╗\n" +
                "║           ❌ RALAT!               ║\n" +
                "╚═══════════════════════════════════╝\n\n" +
                data.message + "\n\nSila cuba lagi atau hubungi pentadbir sistem."
            );
        }
    })
    .catch(error => {
        const overlay = document.getElementById('loading-overlay-hebah');
        if (overlay) document.body.removeChild(overlay);
        
        alert(
            "╔═══════════════════════════════════╗\n" +
            "║        ❌ RALAT SISTEM!           ║\n" +
            "╚═══════════════════════════════════╝\n\n" +
            "Terdapat masalah sambungan ke pelayan.\n\n" +
            "Ralat: " + error.message
        );
    });
}

// ============================================
// CLOSE SIDEBAR ON OUTSIDE CLICK (MOBILE)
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
// AUTO-HIDE ALERT AFTER 5 SECONDS
// ============================================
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