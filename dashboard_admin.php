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
$tahun = date("Y");

// Ambil tahun pilihan dari parameter GET
$tahun_pilihan = isset($_GET['tahun']) ? intval($_GET['tahun']) : $tahun;

// Sambungan ke Pangkalan Data
require_once __DIR__ . '/config.php';
$error_message = null;

// Statistik Halaman Utama
$total_ahli = 0;
$ahli_aktif = 0;
$ahli_tidak_aktif = 0;
$bayaran_bulan_ini = 0;
$tuntutan_pending = 0;
$total_kutipan_tahun = 0;
$kematian_bulan_ini = 0;
$pendaftaran_bulan_ini = 0;

// Data untuk graf
$data_bayaran_bulanan = [];
$data_pendaftaran_bulanan = [];
$aktiviti_terkini = [];
$semua_aktiviti = []; // Untuk modal
$tahun_tersedia = []; // Senarai tahun yang ada data

if ($conn->connect_error) {
    $error_message = "Sambungan Gagal: " . $conn->connect_error;
} else {
    // Dapatkan senarai tahun yang ada dalam pangkalan data
    $result = $conn->query("SELECT DISTINCT YEAR(tarikh_bayaran) as tahun FROM bayaran WHERE status='berjaya' AND YEAR(tarikh_bayaran) IS NOT NULL ORDER BY tahun DESC");
    if ($result && $result->num_rows > 0) {
        while($row = $result->fetch_assoc()) {
            $tahun_tersedia[] = $row['tahun'];
        }
    }
    
    // Jika tiada data, tambah tahun semasa
    if(empty($tahun_tersedia)) {
        $tahun_tersedia[] = $tahun;
    }
    
    // Pastikan tahun pilihan ada dalam senarai
    if(!in_array($tahun_pilihan, $tahun_tersedia)) {
        $tahun_pilihan = $tahun;
    }
    
    // Jumlah Ahli
    $result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli'");
    $total_ahli = $result->fetch_assoc()['total'];
    
    // Ahli Aktif
    $result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND status_keahlian='Aktif'");
    $ahli_aktif = $result->fetch_assoc()['total'];
    
    // Ahli Tidak Aktif
    $ahli_tidak_aktif = $total_ahli - $ahli_aktif;
    
    // Bayaran Bulan Ini
    $bulan_ini = date('Y-m');
    $result = $conn->query("SELECT SUM(jumlah) as total FROM bayaran WHERE DATE_FORMAT(tarikh_bayaran, '%Y-%m') = '$bulan_ini' AND status='berjaya'");
    $row = $result->fetch_assoc();
    $bayaran_bulan_ini = $row['total'] ?? 0;

    // Tuntutan Menunggu
    $result = $conn->query("SELECT COUNT(*) as total FROM tuntutan WHERE status='pending'");
    $tuntutan_pending = $result->fetch_assoc()['total'];
    
    // Jumlah Kutipan Tahun Dipilih
    $result = $conn->query("SELECT SUM(jumlah) as total FROM bayaran WHERE YEAR(tarikh_bayaran) = '$tahun_pilihan' AND status='berjaya'");
    $row = $result->fetch_assoc();
    $total_kutipan_tahun = $row['total'] ?? 0;
    
    // Kematian Bulan Ini
    $result = $conn->query("SELECT COUNT(*) as total FROM kematian WHERE DATE_FORMAT(tarikh_kematian, '%Y-%m') = '$bulan_ini'");
    $kematian_bulan_ini = $result->fetch_assoc()['total'];
    
    // Pendaftaran Bulan Ini
    $result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND DATE_FORMAT(tarikh_daftar, '%Y-%m') = '$bulan_ini'");
    $pendaftaran_bulan_ini = $result->fetch_assoc()['total'];
    
    // Data Bayaran Bulanan untuk Graf (Tahun Pilihan)
    $months = ['Jan', 'Feb', 'Mac', 'Apr', 'Mei', 'Jun', 'Jul', 'Ogos', 'Sep', 'Okt', 'Nov', 'Dis'];
    for($i = 1; $i <= 12; $i++) {
        $month = str_pad($i, 2, '0', STR_PAD_LEFT);
        $result = $conn->query("SELECT SUM(jumlah) as total FROM bayaran WHERE YEAR(tarikh_bayaran) = '$tahun_pilihan' AND MONTH(tarikh_bayaran) = '$i' AND status='berjaya'");
        $row = $result->fetch_assoc();
        $data_bayaran_bulanan[] = [
            'bulan' => $months[$i-1],
            'jumlah' => $row['total'] ?? 0
        ];
    }
    
    // Data Pendaftaran Bulanan (Tahun Pilihan)
    for($i = 1; $i <= 12; $i++) {
        $month = str_pad($i, 2, '0', STR_PAD_LEFT);
        $result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND YEAR(tarikh_daftar) = '$tahun_pilihan' AND MONTH(tarikh_daftar) = '$i'");
        $row = $result->fetch_assoc();
        $data_pendaftaran_bulanan[] = [
            'bulan' => $months[$i-1],
            'jumlah' => $row['total'] ?? 0
        ];
    }
    
    // Aktiviti Terkini - HANYA 5 TERKINI
   $query_aktiviti = "
    SELECT 'bayaran' as jenis, 
           CONCAT(u.nama, ' telah membuat bayaran RM', FORMAT(b.jumlah, 2)) as keterangan, 
           b.tarikh_bayaran as tarikh
    FROM bayaran b 
    JOIN users u ON b.id_ahli = u.id_user
    WHERE b.status = 'berjaya'
    
    UNION ALL
    
    SELECT 'tuntutan' as jenis, 
           CONCAT(u.nama, ' telah membuat permohonan tuntutan') as keterangan, 
           t.tarikh_mohon as tarikh
    FROM tuntutan t
    JOIN users u ON t.id_user = u.id_user
    WHERE t.status = 'pending'
    
    UNION ALL
    
    SELECT 'kematian' as jenis, 
           CONCAT('Laporan kematian: ', k.nama_simati) as keterangan, 
           k.tarikh_kematian as tarikh
    FROM kematian k
    
    UNION ALL
    
    SELECT 'status_update' as jenis,
           CONCAT('Status keahlian ', u.nama, ' dikemaskini kepada ', u.status_keahlian) as keterangan,
           COALESCE(la.tarikh_masa, NOW()) as tarikh
    FROM log_aktiviti la
    JOIN users u ON la.id_user = u.id_user
    WHERE la.aktiviti LIKE '%Status keahlian%' OR la.aktiviti LIKE '%Kemaskini ahli%'
    
    UNION ALL
    
    SELECT 'ahli_baru' as jenis,
           CONCAT('Ahli baru berdaftar: ', u.nama, ' (', u.no_kp, ')') as keterangan,
           COALESCE(u.tarikh_daftar, NOW()) as tarikh
    FROM users u
    WHERE u.role = 'ahli' AND u.tarikh_daftar IS NOT NULL
    
    ORDER BY tarikh DESC
    LIMIT 5
";
    $result_aktiviti = $conn->query($query_aktiviti);
    if ($result_aktiviti) {
        while($row = $result_aktiviti->fetch_assoc()) {
            $aktiviti_terkini[] = $row;
        }
    }
    
    // SEMUA Aktiviti untuk Modal
   $query_semua = "
    SELECT 'bayaran' as jenis, 
           CONCAT(u.nama, ' telah membuat bayaran RM', FORMAT(b.jumlah, 2)) as keterangan, 
           b.tarikh_bayaran as tarikh
    FROM bayaran b 
    JOIN users u ON b.id_ahli = u.id_user
    WHERE b.status = 'berjaya'
    
    UNION ALL
    
    SELECT 'tuntutan' as jenis, 
           CONCAT(u.nama, ' telah membuat permohonan tuntutan') as keterangan, 
           t.tarikh_mohon as tarikh
    FROM tuntutan t
    JOIN users u ON t.id_user = u.id_user
    WHERE t.status = 'pending'
    
    UNION ALL
    
    SELECT 'kematian' as jenis, 
           CONCAT('Laporan kematian: ', k.nama_simati) as keterangan, 
           k.tarikh_kematian as tarikh
    FROM kematian k
    
    UNION ALL
    
    SELECT 'status_update' as jenis,
           CONCAT('Status keahlian ', u.nama, ' dikemaskini kepada ', u.status_keahlian) as keterangan,
           COALESCE(la.tarikh_masa, NOW()) as tarikh
    FROM log_aktiviti la
    JOIN users u ON la.id_user = u.id_user
    WHERE la.aktiviti LIKE '%Status keahlian%' OR la.aktiviti LIKE '%Kemaskini ahli%'
    
    UNION ALL
    
    SELECT 'ahli_baru' as jenis,
           CONCAT('Ahli baru berdaftar: ', u.nama, ' (', u.no_kp, ')') as keterangan,
           COALESCE(u.tarikh_daftar, NOW()) as tarikh
    FROM users u
    WHERE u.role = 'ahli' AND u.tarikh_daftar IS NOT NULL
    
    ORDER BY tarikh DESC
    LIMIT 100
";
    
    $result_semua = $conn->query($query_semua);
    if ($result_semua) {
        while($row = $result_semua->fetch_assoc()) {
            $semua_aktiviti[] = $row;
        }
    }
}

// Tentukan menu aktif
$current_page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Halaman Utama Admin - e-Khairat Masjid Shuhada</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&family=Scheherazade+New:wght@400;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

        /* Lapisan Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(5px);
            z-index: 4000;
            animation: fadeIn 0.3s ease;
        }

        .modal-overlay.active {
            display: flex;
            justify-content: center;
            align-items: center;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        /* Kandungan Modal */
        .modal-content {
            background: var(--white);
            width: 90%;
            max-width: 1200px;
            max-height: 85vh;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            display: flex;
            flex-direction: column;
            animation: slideUp 0.3s ease;
            overflow: hidden;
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
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            padding: 30px 40px;
            color: var(--white);
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 3px solid var(--gold);
        }

        .modal-header h2 {
            font-size: calc(1.8rem * var(--font-size-multiplier));
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .modal-close-btn {
            background: rgba(255, 255, 255, 0.2);
            border: 2px solid rgba(255, 255, 255, 0.3);
            color: var(--white);
            width: 45px;
            height: 45px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s;
            font-size: calc(1.3rem * var(--font-size-multiplier));
        }

        .modal-close-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: rotate(90deg);
        }

        .modal-body {
            padding: 30px 40px;
            overflow-y: auto;
            flex: 1;
        }

        .modal-body::-webkit-scrollbar {
            width: 8px;
        }

        .modal-body::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }

        .modal-body::-webkit-scrollbar-thumb {
            background: var(--gold);
            border-radius: 10px;
        }

        .modal-search {
            margin-bottom: 25px;
            position: relative;
        }

        .modal-search input {
            width: 100%;
            padding: 15px 50px 15px 20px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: calc(1rem * var(--font-size-multiplier));
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
        }

        .modal-search input:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .modal-search i {
            position: absolute;
            right: 20px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-light);
            font-size: calc(1.2rem * var(--font-size-multiplier));
        }

        .modal-filters {
            display: flex;
            gap: 10px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .filter-chip {
            padding: 10px 20px;
            border: 2px solid var(--primary);
            background: var(--white);
            color: var(--primary);
            border-radius: 25px;
            font-size: calc(0.9rem * var(--font-size-multiplier));
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .filter-chip:hover, .filter-chip.active {
            background: var(--primary);
            color: var(--white);
        }

        /* Bar Sisi */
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
            color: var(--dark);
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

        /* Kandungan Utama */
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

        /* Widget Kalendar Hijrah */
        .hijri-calendar {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.98) 0%, rgba(248, 250, 252, 0.98) 100%);
            backdrop-filter: blur(20px);
            padding: 35px 40px;
            border-radius: 20px;
            margin-top: 30px;
            display: grid;
            grid-template-columns: auto 1fr auto;
            gap: 30px;
            align-items: center;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
            border: 2px solid rgba(212, 175, 55, 0.3);
            animation: fadeIn 0.8s ease-out 0.3s both;
            position: relative;
            overflow: hidden;
        }

        .hijri-calendar::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, rgba(44, 95, 45, 0.03) 0%, rgba(212, 175, 55, 0.05) 100%);
            pointer-events: none;
        }

        .calendar-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: calc(2.2rem * var(--font-size-multiplier));
            color: var(--white);
            box-shadow: 0 8px 24px rgba(44, 95, 45, 0.35);
            position: relative;
            z-index: 1;
        }

        .calendar-content {
            flex: 1;
            position: relative;
            z-index: 1;
        }

        .date-header {
            font-size: calc(0.85rem * var(--font-size-multiplier));
            color: var(--text-dark);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 8px;
        }

        .gregorian-date {
            font-size: calc(1.4rem * var(--font-size-multiplier));
            color: var(--text-dark);
            font-weight: 700;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .gregorian-date i {
            color: var(--primary);
            font-size: calc(1.2rem * var(--font-size-multiplier));
        }

        .hijri-date {
            font-size: calc(1.2rem * var(--font-size-multiplier));
            color: var(--gold);
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 0;
            border-top: 1px solid rgba(212, 175, 55, 0.2);
        }

        .hijri-date i {
            font-size: calc(1rem * var(--font-size-multiplier));
        }

        .time-display {
            background: linear-gradient(135deg, var(--gold) 0%, #f4d03f 100%);
            color: var(--dark);
            padding: 20px 30px;
            border-radius: 16px;
            font-size: calc(2rem * var(--font-size-multiplier));
            font-weight: 800;
            font-family: 'Courier New', monospace;
            letter-spacing: 3px;
            box-shadow: 0 6px 20px rgba(212, 175, 55, 0.4);
            text-align: center;
            min-width: 180px;
            position: relative;
            z-index: 1;
        }

        .time-display i {
            font-size: calc(1rem * var(--font-size-multiplier));
            display: block;
            margin-bottom: 8px;
            font-family: 'Poppins', sans-serif;
            letter-spacing: normal;
        }

        /* Grid Statistik - SUSUN ATUR 4x2 DIKEMASKINI */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 25px;
            margin-bottom: 50px;
            animation: fadeIn 0.6s ease-out 0.2s both;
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
        .stat-card.danger::before { background: linear-gradient(90deg, #ef4444, #f87171); }
        .stat-card.warning::before { background: linear-gradient(90deg, #f59e0b, #fbbf24); }
        .stat-card.info::before { background: linear-gradient(90deg, #3b82f6, #60a5fa); }
        .stat-card.gold::before { background: linear-gradient(90deg, #d4af37, #f4d03f); }

        .stat-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 12px 32px rgba(0,0,0,0.15);
        }

        .stat-icon {
            width: 65px;
            height: 65px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: calc(1.9rem * var(--font-size-multiplier));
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

        .stat-card.info .stat-icon {
            background: linear-gradient(135deg, #3b82f6, #60a5fa);
            color: white;
        }

        .stat-card.gold .stat-icon {
            background: linear-gradient(135deg, #d4af37, #f4d03f);
            color: #1a1a1a;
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
            margin-bottom: 10px;
        }

        .stat-change {
            font-size: calc(0.85rem * var(--font-size-multiplier));
            margin-top: 10px;
            display: flex;
            align-items: center;
            gap: 5px;
            font-weight: 600;
        }

        .stat-change.positive {
            color: #10b981;
        }

        .stat-change.negative {
            color: #ef4444;
        }

        /* Pemilih Tahun */
        .year-filter-section {
            background: rgba(255, 255, 255, 0.98);
            padding: 25px 30px;
            border-radius: 16px;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            border: 2px solid rgba(226, 232, 240, 0.8);
            animation: fadeIn 0.6s ease-out;
        }

        .year-filter-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }

        .year-filter-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .year-filter-info i {
            font-size: calc(1.5rem * var(--font-size-multiplier));
            color: var(--gold);
        }

        .year-filter-info h3 {
            font-size: calc(1.3rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 5px;
        }

        .year-filter-info p {
            color: var(--text-light);
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        .year-filter-controls {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .year-filter-controls label {
            font-weight: 600;
            color: var(--text-dark);
            font-size: calc(1rem * var(--font-size-multiplier));
        }

        .year-filter-controls select {
            padding: 12px 20px;
            border: 2px solid var(--gold);
            border-radius: 10px;
            font-size: calc(1rem * var(--font-size-multiplier));
            font-weight: 600;
            color: var(--primary);
            background: white;
            cursor: pointer;
            min-width: 150px;
            font-family: 'Poppins', sans-serif;
        }

        .year-filter-controls select:focus {
            outline: none;
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.2);
        }

        .reset-year-btn {
            padding: 12px 20px;
            background: var(--danger);
            color: white;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
        }

        .reset-year-btn:hover {
            background: #dc2626;
            transform: translateY(-2px);
        }

        .year-summary {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 2px solid rgba(212, 175, 55, 0.2);
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
        }

        .summary-item {
            text-align: center;
            padding: 15px;
            border-radius: 12px;
        }

        .summary-item.kutipan {
            background: linear-gradient(135deg, rgba(44, 95, 45, 0.1), rgba(76, 175, 80, 0.1));
        }

        .summary-item.pendaftaran {
            background: linear-gradient(135deg, rgba(59, 130, 246, 0.1), rgba(96, 165, 250, 0.1));
        }

        .summary-item.purata {
            background: linear-gradient(135deg, rgba(212, 175, 55, 0.1), rgba(244, 208, 63, 0.1));
        }

        .summary-item-label {
            font-size: calc(0.85rem * var(--font-size-multiplier));
            color: var(--text-dark);
            font-weight: 600;
            margin-bottom: 8px;
        }

        .summary-item-value {
            font-size: calc(1.8rem * var(--font-size-multiplier));
            font-weight: 800;
        }

        .summary-item.kutipan .summary-item-value {
            color: var(--primary);
        }

        .summary-item.pendaftaran .summary-item-value {
            color: #3b82f6;
        }

        .summary-item.purata .summary-item-value {
            color: var(--gold);
        }

        /* Bahagian Carta */
        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(450px, 1fr));
            gap: 35px;
            margin-bottom: 50px;
        }

        .chart-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            border: 2px solid rgba(226, 232, 240, 0.8);
        }

        .chart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 3px solid var(--gold);
        }

        .chart-title {
            font-size: calc(1.4rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
        }

        /* Tindakan Pantas */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 25px;
            margin-bottom: 50px;
        }

        .action-btn {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 35px 25px;
            background: rgba(255, 255, 255, 0.98);
            border-radius: 18px;
            text-decoration: none;
            color: var(--text-dark);
            transition: all 0.3s;
            border: 2px solid rgba(226, 232, 240, 0.8);
            box-shadow: 0 4px 16px rgba(0,0,0,0.08);
        }

        .action-btn:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 24px rgba(44, 95, 45, 0.2);
            border-color: var(--gold);
        }

        .action-btn i {
            font-size: calc(2.8rem * var(--font-size-multiplier));
            margin-bottom: 18px;
            color: var(--primary);
        }

        .action-btn span {
            font-weight: 600;
            font-size: calc(1rem * var(--font-size-multiplier));
            text-align: center;
        }

        /* Aktiviti Terkini */
        .activity-section {
            background: rgba(255, 255, 255, 0.98);
            padding: 40px;
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            border: 2px solid rgba(226, 232, 240, 0.8);
            margin-bottom: 50px;
        }

        .activity-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 18px;
            border-bottom: 3px solid var(--gold);
        }

        .section-title {
            font-size: calc(1.6rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .view-all-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            background: linear-gradient(135deg, var(--primary), var(--blue));
            color: var(--white);
            text-decoration: none;
            border-radius: 12px;
            font-weight: 600;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            transition: all 0.3s;
            box-shadow: 0 4px 12px rgba(44, 95, 45, 0.3);
            border: none;
            cursor: pointer;
        }

        .view-all-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(44, 95, 45, 0.4);
        }

        .activity-list {
            list-style: none;
        }

        .activity-item {
            display: flex;
            align-items: center;
            gap: 22px;
            padding: 24px;
            background: rgba(248, 249, 250, 0.8);
            border-radius: 14px;
            margin-bottom: 18px;
            transition: all 0.3s;
            border-left: 4px solid var(--gold);
        }

        .activity-item:hover {
            background: rgba(232, 245, 233, 0.8);
            transform: translateX(5px);
        }

        .activity-icon {
            width: 55px;
            height: 55px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: calc(1.6rem * var(--font-size-multiplier));
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
        }

        .activity-content {
            flex: 1;
        }

        .activity-title {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 6px;
            font-size: calc(1rem * var(--font-size-multiplier));
        }

        .activity-time {
            font-size: calc(0.88rem * var(--font-size-multiplier));
            color: var(--text-light);
        }

        /* Menu Mudah Alih */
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

        /* Responsif */
        @media (max-width: 1200px) {
            .main-content {
                padding: 40px 40px 50px 40px;
            }

            .stats-grid {
                grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
                gap: 25px;
            }

            .charts-grid {
                grid-template-columns: 1fr;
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
                gap: 20px;
            }

            .charts-grid {
                grid-template-columns: 1fr;
            }

            .quick-actions {
                grid-template-columns: repeat(2, 1fr);
                gap: 15px;
            }

            .stat-card {
                padding: 25px;
            }

            .chart-card {
                padding: 25px;
            }

            .activity-section {
                padding: 25px;
            }

            .activity-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }

            .hijri-calendar {
                grid-template-columns: 1fr;
                text-align: center;
                padding: 25px 20px;
                gap: 20px;
            }

            .calendar-icon {
                width: 70px;
                height: 70px;
                font-size: calc(1.8rem * var(--font-size-multiplier));
                margin: 0 auto;
            }

            .gregorian-date {
                font-size: calc(1.2rem * var(--font-size-multiplier));
                justify-content: center;
            }

            .hijri-date {
                font-size: calc(1.1rem * var(--font-size-multiplier));
                justify-content: center;
            }

            .time-display {
                font-size: calc(1.6rem * var(--font-size-multiplier));
                padding: 15px 20px;
                min-width: auto;
            }

            .modal-content {
                width: 95%;
                max-height: 90vh;
            }

            .modal-header {
                padding: 20px 25px;
            }

            .modal-header h2 {
                font-size: calc(1.4rem * var(--font-size-multiplier));
            }

            .modal-body {
                padding: 20px 25px;
            }

            .year-filter-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .year-filter-controls {
                width: 100%;
                flex-direction: column;
                align-items: stretch;
            }

            .year-filter-controls select {
                width: 100%;
            }

            .reset-year-btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>



<!-- Lapisan Modal untuk Semua Aktiviti -->
<div class="modal-overlay" id="modalOverlay" onclick="closeModal(event)">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h2><i class="fas fa-history"></i> Semua Aktiviti Sistem</h2>
            <button class="modal-close-btn" onclick="closeModal()">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="modal-body">
            <div class="modal-search">
                <input type="text" id="modalSearchInput" placeholder="Cari aktiviti..." onkeyup="searchModalActivities()">
                <i class="fas fa-search"></i>
            </div>
            
            <div class="modal-filters">
                <button class="filter-chip active" onclick="filterModalActivities('semua', this)">Semua</button>
                <button class="filter-chip" onclick="filterModalActivities('bayaran', this)">Bayaran</button>
                <button class="filter-chip" onclick="filterModalActivities('tuntutan', this)">Tuntutan</button>
                <button class="filter-chip" onclick="filterModalActivities('kematian', this)">Kematian</button>
                <button class="filter-chip" onclick="filterModalActivities('status_update', this)">Kemaskini Status</button>
                <button class="filter-chip" onclick="filterModalActivities('ahli_baru', this)">Ahli Baru</button>
            </div>
            
            <ul class="activity-list" id="modalActivityList">
                <?php if (empty($semua_aktiviti)): ?>
                    <p style="text-align: center; color: var(--text-light); padding: 50px;">
                        <i class="fas fa-inbox" style="font-size: 3.5rem; display: block; margin-bottom: 18px; opacity: 0.3;"></i>
                        Tiada aktiviti dijumpai
                    </p>
                <?php else: ?>
                    <?php foreach($semua_aktiviti as $aktiviti): 
                        $icon = 'fa-circle';
                        $jenis = $aktiviti['jenis'];
                        
                        if ($jenis == 'bayaran') {
                            $icon = 'fa-wallet';
                        } elseif ($jenis == 'tuntutan') {
                            $icon = 'fa-hand-holding-usd';
                        } elseif ($jenis == 'kematian') {
                            $icon = 'fa-book-medical';
                        } elseif ($jenis == 'status_update') {
                            $icon = 'fa-user-edit';
                        } elseif ($jenis == 'ahli_baru') {
                            $icon = 'fa-user-plus';
                        }
                    ?>
                        <li class="activity-item" data-type="<?= htmlspecialchars($jenis) ?>">
                            <div class="activity-icon">
                                <i class="fas <?= $icon ?>"></i>
                            </div>
                            <div class="activity-content">
                                <div class="activity-title"><?= htmlspecialchars($aktiviti['keterangan']) ?></div>
                                <div class="activity-time">
                                    <i class="fas fa-clock"></i> <?= date('d/m/Y H:i', strtotime($aktiviti['tarikh'])) ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</div>

<?php require 'sidebar_admin.php'; ?>

<div class="main-content">
    <div class="main-header">
        <div class="bismillah">بسم الله الرحمن الرحيم</div>
        <h1>Halaman Utama Admin</h1>
        <p>Sistem Pengurusan e-Khairat Masjid Shuhada</p>

        <!-- Widget Kalendar Hijrah -->
        <div class="hijri-calendar">
            <div class="calendar-icon">
                <i class="fas fa-calendar-alt"></i>
            </div>
            <div class="calendar-content">
                <div class="date-header">Tarikh Hari Ini</div>
                <div class="gregorian-date" id="gregorianDate">
                    <i class="fas fa-spinner fa-spin"></i> Memuatkan...
                </div>
                <div class="hijri-date" id="hijriDate">
                    <i class="fas fa-spinner fa-spin"></i> Memuatkan tarikh Hijrah...
                </div>
            </div>
            <div class="time-display" id="timeDisplay">
                <i class="fas fa-clock"></i>
                --:--:--
            </div>
        </div>
    </div>

    <?php if ($error_message): ?>
        <div style="padding: 20px; background: rgba(254, 243, 243, 0.95); border-left: 4px solid #e53e3e; color: #c53030; border-radius: 12px; margin-bottom: 30px;">
            <strong>RALAT:</strong> <?= $error_message ?>
        </div>
    <?php endif; ?>

    <!-- Grid Statistik -->
    <div class="stats-grid">
        <div class="stat-card primary">
            <div class="stat-icon">
                <i class="fas fa-users"></i>
            </div>
            <div class="stat-label">Jumlah Ahli</div>
            <div class="stat-value"><?= number_format($total_ahli) ?></div>
            <div class="stat-change positive">
                <i class="fas fa-arrow-up"></i> <?= $total_ahli > 0 ? round(($ahli_aktif/$total_ahli)*100) : 0 ?>% aktif
            </div>
        </div>

        <div class="stat-card success">
            <div class="stat-icon">
                <i class="fas fa-user-check"></i>
            </div>
            <div class="stat-label">Ahli Aktif</div>
            <div class="stat-value"><?= number_format($ahli_aktif) ?></div>
            <div class="stat-change positive">
                <i class="fas fa-percentage"></i> <?= $total_ahli > 0 ? round(($ahli_aktif/$total_ahli)*100) : 0 ?>% dari jumlah
            </div>
        </div>

        <div class="stat-card danger">
            <div class="stat-icon">
                <i class="fas fa-user-times"></i>
            </div>
            <div class="stat-label">Ahli Tidak Aktif</div>
            <div class="stat-value"><?= number_format($ahli_tidak_aktif) ?></div>
            <div class="stat-change negative">
                <i class="fas fa-percentage"></i> <?= $total_ahli > 0 ? round(($ahli_tidak_aktif/$total_ahli)*100) : 0 ?>% dari jumlah
            </div>
        </div>

        <div class="stat-card gold">
            <div class="stat-icon">
                <i class="fas fa-wallet"></i>
            </div>
            <div class="stat-label">Bayaran Bulan Ini</div>
            <div class="stat-value">RM<?= number_format($bayaran_bulan_ini, 2) ?></div>
            <div class="stat-change positive">
                <i class="fas fa-calendar"></i> <?= date('F Y') ?>
            </div>
        </div>

        <div class="stat-card warning">
            <div class="stat-icon">
                <i class="fas fa-hourglass-half"></i>
            </div>
            <div class="stat-label">Tuntutan Menunggu</div>
            <div class="stat-value"><?= number_format($tuntutan_pending) ?></div>
            <div class="stat-change">
                <i class="fas fa-clock"></i> Perlu tindakan
            </div>
        </div>

        <div class="stat-card info">
            <div class="stat-icon">
                <i class="fas fa-money-bill-wave"></i>
            </div>
            <div class="stat-label">Kutipan Tahun <?= $tahun_pilihan ?></div>
            <div class="stat-value">RM<?= number_format($total_kutipan_tahun, 2) ?></div>
            <div class="stat-change positive">
                <i class="fas fa-chart-line"></i> Tahun <?= $tahun_pilihan ?>
            </div>
        </div>

        <div class="stat-card danger">
            <div class="stat-icon">
                <i class="fas fa-clipboard-list"></i>
            </div>
            <div class="stat-label">Kematian Bulan Ini</div>
            <div class="stat-value"><?= number_format($kematian_bulan_ini) ?></div>
            <div class="stat-change">
                <i class="fas fa-calendar-day"></i> Bulan ini
            </div>
        </div>

        <div class="stat-card success">
            <div class="stat-icon">
                <i class="fas fa-user-plus"></i>
            </div>
            <div class="stat-label">Pendaftaran Bulan Ini</div>
            <div class="stat-value"><?= number_format($pendaftaran_bulan_ini) ?></div>
            <div class="stat-change positive">
                <i class="fas fa-arrow-up"></i> Ahli baru
            </div>
        </div>
    </div>

    <!-- Tindakan Pantas -->
    <div class="quick-actions">
        <a href="manage_members.php" class="action-btn">
            <i class="fas fa-users-cog"></i>
            <span>Urus Ahli</span>
        </a>
        <a href="manage_payments.php" class="action-btn">
            <i class="fas fa-file-invoice-dollar"></i>
            <span>Urus Bayaran</span>
        </a>
        <a href="manage_claims.php" class="action-btn">
            <i class="fas fa-hand-holding-usd"></i>
            <span>Urus Tuntutan</span>
        </a>
        <a href="manage_death.php" class="action-btn">
            <i class="fas fa-clipboard-list"></i>
            <span>Urus Kematian</span>
        </a>
        <a href="notifications.php" class="action-btn">
            <i class="fas fa-paper-plane"></i>
            <span>Hantar Notifikasi</span>
        </a>
        <a href="reports.php" class="action-btn">
            <i class="fas fa-file-pdf"></i>
            <span>Jana Laporan</span>
        </a>
    </div>

    <!-- Pemilih Tahun untuk Graf -->
    <div class="year-filter-section">
        <div class="year-filter-header">
            <div class="year-filter-info">
                <i class="fas fa-calendar-alt"></i>
                <div>
                    <h3>Tapis Mengikut Tahun</h3>
                    <p>Pilih tahun untuk melihat statistik bayaran dan pendaftaran</p>
                </div>
            </div>
            
            <div class="year-filter-controls">
                <label>Tahun:</label>
                <select id="yearFilter" onchange="filterByYear()">
                    <?php foreach($tahun_tersedia as $t): ?>
                        <option value="<?= $t ?>" <?= ($t == $tahun_pilihan) ? 'selected' : '' ?>>
                            <?= $t ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                
                <?php if($tahun_pilihan != $tahun): ?>
                    <button onclick="resetYear()" class="reset-year-btn">
                        <i class="fas fa-redo"></i> Reset
                    </button>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Ringkasan Tahun Dipilih -->
        <div class="year-summary">
            <div class="summary-item kutipan">
                <div class="summary-item-label">
                    <i class="fas fa-wallet"></i> Jumlah Kutipan
                </div>
                <div class="summary-item-value">
                    RM<?= number_format($total_kutipan_tahun, 2) ?>
                </div>
            </div>
            
            <div class="summary-item pendaftaran">
                <div class="summary-item-label">
                    <i class="fas fa-user-plus"></i> Jumlah Pendaftaran
                </div>
                <div class="summary-item-value">
                    <?php 
                    $result = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND YEAR(tarikh_daftar) = '$tahun_pilihan'");
                    $jumlah_pendaftaran_tahun = $result->fetch_assoc()['total'];
                    echo number_format($jumlah_pendaftaran_tahun);
                    ?>
                </div>
            </div>
            
            <div class="summary-item purata">
                <div class="summary-item-label">
                    <i class="fas fa-chart-line"></i> Purata Bulanan
                </div>
                <div class="summary-item-value">
                    RM<?= number_format($total_kutipan_tahun / 12, 2) ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Bahagian Carta -->
    <div class="charts-grid" id="chartsSection">
        <div class="chart-card">
            <div class="chart-header">
                <h3 class="chart-title">
                    <i class="fas fa-chart-line"></i> Kutipan Bayaran Bulanan <?= $tahun_pilihan ?>
                </h3>
            </div>
            <canvas id="paymentChart"></canvas>
        </div>

        <div class="chart-card">
            <div class="chart-header">
                <h3 class="chart-title">
                    <i class="fas fa-chart-bar"></i> Pendaftaran Ahli Bulanan <?= $tahun_pilihan ?>
                </h3>
            </div>
            <canvas id="registrationChart"></canvas>
        </div>
    </div>

    <!-- Bahagian Aktiviti Terkini -->
    <div class="activity-section">
        <div class="activity-header">
            <h2 class="section-title">
                <i class="fas fa-history"></i> Aktiviti Terkini
            </h2>
            <button class="view-all-btn" onclick="openModal()">
                <i class="fas fa-list"></i> Lihat Semua Aktiviti
            </button>
        </div>
        
        <?php if (empty($aktiviti_terkini)): ?>
            <p style="text-align: center; color: var(--text-light); padding: 50px;">
                <i class="fas fa-inbox" style="font-size: 3.5rem; display: block; margin-bottom: 18px; opacity: 0.3;"></i>
                Tiada aktiviti terkini
            </p>
        <?php else: ?>
            <ul class="activity-list">
                <?php foreach($aktiviti_terkini as $aktiviti): 
                    $icon = 'fa-circle';
                    $jenis = $aktiviti['jenis'];
                    
                    if ($jenis == 'bayaran') {
                        $icon = 'fa-wallet';
                    } elseif ($jenis == 'tuntutan') {
                        $icon = 'fa-hand-holding-usd';
                    } elseif ($jenis == 'kematian') {
                        $icon = 'fa-book-medical';
                    } elseif ($jenis == 'status_update') {
                        $icon = 'fa-user-edit';
                    } elseif ($jenis == 'ahli_baru') {
                        $icon = 'fa-user-plus';
                    }
                ?>
                    <li class="activity-item">
                        <div class="activity-icon">
                            <i class="fas <?= $icon ?>"></i>
                        </div>
                        <div class="activity-content">
                            <div class="activity-title"><?= htmlspecialchars($aktiviti['keterangan']) ?></div>
                            <div class="activity-time">
                                <i class="fas fa-clock"></i> <?= date('d/m/Y H:i', strtotime($aktiviti['tarikh'])) ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

</div>

<script>
// Pengawal Saiz Tulisan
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

// Muat saiz tulisan yang disimpan
window.addEventListener('DOMContentLoaded', function() {
  const savedSize = localStorage.getItem('adminFontSize');
  if (savedSize) {
    currentFontSize = parseFloat(savedSize);
    document.documentElement.style.setProperty('--font-size-multiplier', currentFontSize);
  }
});

// Fungsi Modal
function openModal() {
    document.getElementById('modalOverlay').classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeModal(event) {
    if (!event || event.target.id === 'modalOverlay') {
        document.getElementById('modalOverlay').classList.remove('active');
        document.body.style.overflow = 'auto';
    }
}

// Tutup modal dengan kekunci Escape
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeModal();
    }
});

// Cari dalam Modal
function searchModalActivities() {
    const input = document.getElementById('modalSearchInput');
    const filter = input.value.toLowerCase();
    const activityList = document.getElementById('modalActivityList');
    const items = activityList.getElementsByClassName('activity-item');

    for (let i = 0; i < items.length; i++) {
        const title = items[i].querySelector('.activity-title').textContent.toLowerCase();
        const time = items[i].querySelector('.activity-time').textContent.toLowerCase();
        
        if (title.indexOf(filter) > -1 || time.indexOf(filter) > -1) {
            items[i].style.display = 'flex';
        } else {
            items[i].style.display = 'none';
        }
    }
}

// Tapis dalam Modal - DIPERBAIKI
function filterModalActivities(type, button) {
    const activityList = document.getElementById('modalActivityList');
    const items = activityList.getElementsByClassName('activity-item');
    const filterBtns = document.querySelectorAll('.modal-filters .filter-chip');
    
    // Kemaskini butang aktif
    filterBtns.forEach(btn => btn.classList.remove('active'));
    button.classList.add('active');
    
    // Tapis item
    for (let i = 0; i < items.length; i++) {
        const itemType = items[i].getAttribute('data-type');
        
        if (type === 'semua' || itemType === type) {
            items[i].style.display = 'flex';
        } else {
            items[i].style.display = 'none';
        }
    }
}

// Fungsi untuk menapis mengikut tahun
function filterByYear() {
    const yearSelect = document.getElementById('yearFilter');
    const selectedYear = yearSelect.value;
    
    // Redirect ke halaman yang sama dengan parameter tahun
    window.location.href = 'dashboard_admin.php?tahun=' + selectedYear;
}

// Fungsi untuk reset tahun ke tahun semasa
function resetYear() {
    window.location.href = 'dashboard_admin.php';
}

// Tambah smooth scroll untuk perubahan tahun
window.addEventListener('load', function() {
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.has('tahun')) {
        // Scroll ke bahagian graf
        setTimeout(function() {
            const chartsSection = document.getElementById('chartsSection');
            if (chartsSection) {
                chartsSection.scrollIntoView({ 
                    behavior: 'smooth', 
                    block: 'start' 
                });
            }
        }, 500);
    }
});

// Fungsi Kalendar Hijrah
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
        console.log('API gagal, guna sandaran');
    }
    
    return getFallbackHijriDate();
}

function getFallbackHijriDate() {
    const date = new Date();
    const gregorianDate = {
        day: date.getDate(),
        month: date.getMonth() + 1,
        year: date.getFullYear()
    };
    
    const hijriYear = Math.floor((gregorianDate.year - 622) * 1.030684);
    const hijriMonthNames = [
        'Muharram', 'Safar', 'Rabiulawal', 'Rabiulakhir',
        'Jamadilawal', 'Jamadilakhir', 'Rejab', 'Syaaban',
        'Ramadan', 'Syawal', 'Zulkaedah', 'Zulhijjah'
    ];
    
    const totalDays = Math.floor((gregorianDate.year - 622) * 365.2422);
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
    const months = ['Januari', 'Februari', 'Mac', 'April', 'Mei', 'Jun', 
                    'Julai', 'Ogos', 'September', 'Oktober', 'November', 'Disember'];
    
    const dayName = days[now.getDay()];
    const day = now.getDate();
    const month = months[now.getMonth()];
    const year = now.getFullYear();
    
    document.getElementById('gregorianDate').innerHTML = 
        `<i class="fas fa-calendar-day"></i> ${dayName}, ${day} ${month} ${year}`;
    
    if(!window.hijriDateCached || window.lastHijriUpdate !== day) {
        const hijri = await getHijriDateFromAPI();
        window.hijriDateCached = hijri;
        window.lastHijriUpdate = day;
        
        document.getElementById('hijriDate').innerHTML = 
            `<i class="fas fa-moon"></i> ${hijri.day} ${hijri.monthEn} ${hijri.year} Hijrah`;
    }
    
    const hours24 = now.getHours();
    const minutes = String(now.getMinutes()).padStart(2, '0');
    const seconds = String(now.getSeconds()).padStart(2, '0');
    
    const hours = String(hours24).padStart(2, '0');
    
    document.getElementById('timeDisplay').innerHTML = 
        `<i class="fas fa-clock"></i> ${hours}:${minutes}:${seconds}`;
}

updateDateTime();
setInterval(updateDateTime, 1000);

// Togol Bar Sisi untuk Mudah Alih
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.querySelector('.sidebar-overlay');
    
    sidebar.classList.toggle('active');
    overlay.classList.toggle('active');
}

// Tutup bar sisi apabila klik di luar pada mudah alih
document.addEventListener('click', function(event) {
    const sidebar = document.getElementById('sidebar');
    const menuToggle = document.querySelector('.menu-toggle');
    
    if (window.innerWidth <= 768 && sidebar.classList.contains('active')) {
        if (!sidebar.contains(event.target) && !menuToggle.contains(event.target)) {
            toggleSidebar();
        }
    }
});

// Data untuk Carta Bayaran
const paymentData = <?= json_encode($data_bayaran_bulanan) ?>;
const paymentLabels = paymentData.map(item => item.bulan);
const paymentValues = paymentData.map(item => parseFloat(item.jumlah));

// Carta Bayaran Bulanan
const paymentCtx = document.getElementById('paymentChart').getContext('2d');
const paymentChart = new Chart(paymentCtx, {
    type: 'line',
    data: {
        labels: paymentLabels,
        datasets: [{
            label: 'Kutipan (RM)',
            data: paymentValues,
            backgroundColor: 'rgba(44, 95, 45, 0.1)',
            borderColor: 'rgba(44, 95, 45, 1)',
            borderWidth: 3,
            fill: true,
            tension: 0.4,
            pointRadius: 6,
            pointBackgroundColor: 'rgba(212, 175, 55, 1)',
            pointBorderColor: '#fff',
            pointBorderWidth: 2,
            pointHoverRadius: 8
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: {
                display: true,
                position: 'top',
                labels: {
                    font: {
                        family: 'Poppins',
                        size: 13,
                        weight: '600'
                    },
                    padding: 18
                }
            },
            tooltip: {
                backgroundColor: 'rgba(0, 0, 0, 0.8)',
                padding: 14,
                titleFont: {
                    size: 15,
                    weight: 'bold'
                },
                bodyFont: {
                    size: 14
                },
                callbacks: {
                    label: function(context) {
                        return 'RM ' + context.parsed.y.toFixed(2);
                    }
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    callback: function(value) {
                        return 'RM ' + value.toFixed(0);
                    },
                    font: {
                        family: 'Poppins',
                        size: 12
                    }
                },
                grid: {
                    color: 'rgba(0, 0, 0, 0.05)'
                }
            },
            x: {
                ticks: {
                    font: {
                        family: 'Poppins',
                        size: 12
                    }
                },
                grid: {
                    display: false
                }
            }
        }
    }
});

// Data untuk Carta Pendaftaran
const registrationData = <?= json_encode($data_pendaftaran_bulanan) ?>;
const registrationLabels = registrationData.map(item => item.bulan);
const registrationValues = registrationData.map(item => parseInt(item.jumlah));

// Carta Pendaftaran Bulanan
const registrationCtx = document.getElementById('registrationChart').getContext('2d');
const registrationChart = new Chart(registrationCtx, {
    type: 'bar',
    data: {
        labels: registrationLabels,
        datasets: [{
            label: 'Pendaftaran Ahli',
            data: registrationValues,
            backgroundColor: 'rgba(59, 130, 246, 0.8)',
            borderColor: 'rgba(59, 130, 246, 1)',
            borderWidth: 2,
            borderRadius: 10,
            barThickness: 45
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: true,
        plugins: {
            legend: {
                display: true,
                position: 'top',
                labels: {
                    font: {
                        family: 'Poppins',
                        size: 13,
                        weight: '600'
                    },
                    padding: 18
                }
            },
            tooltip: {
                backgroundColor: 'rgba(0, 0, 0, 0.8)',
                padding: 14,
                titleFont: {
                    size: 15,
                    weight: 'bold'
                },
                bodyFont: {
                    size: 14
                },
                callbacks: {
                    label: function(context) {
                        return context.parsed.y + ' ahli';
                    }
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    stepSize: 1,
                    font: {
                        family: 'Poppins',
                        size: 12
                    }
                },
                grid: {
                    color: 'rgba(0, 0, 0, 0.05)'
                }
            },
            x: {
                ticks: {
                    font: {
                        family: 'Poppins',
                        size: 12
                    }
                },
                grid: {
                    display: false
                }
            }
        }
    }
});

</script>

</body>
</html>