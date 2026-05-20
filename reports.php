<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    header("Location: index.php");
    exit;
}

$nama_admin = htmlspecialchars($_SESSION['nama'] ?? 'Pentadbir');
require_once __DIR__ . '/config.php';

$current_page = basename($_SERVER['PHP_SELF']);

// Get statistics for quick view
$total_ahli = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli'")->fetch_assoc()['total'];
$total_kutipan_bulan = $conn->query("SELECT SUM(jumlah) as total FROM bayaran WHERE MONTH(tarikh_bayaran) = MONTH(CURRENT_DATE) AND YEAR(tarikh_bayaran) = YEAR(CURRENT_DATE) AND status='berjaya'")->fetch_assoc()['total'] ?? 0;
$total_kutipan_tahun = $conn->query("SELECT SUM(jumlah) as total FROM bayaran WHERE YEAR(tarikh_bayaran) = YEAR(CURRENT_DATE) AND status='berjaya'")->fetch_assoc()['total'] ?? 0;

// Get block list for filtering
$blocks = [];
$result = $conn->query("SELECT DISTINCT SUBSTRING_INDEX(SUBSTRING_INDEX(alamat, 'BLOCK ', -1), ',', 1) as block FROM ahli WHERE alamat LIKE '%BLOCK%' ORDER BY block");
while ($row = $result->fetch_assoc()) {
    $blocks[] = $row['block'];
}
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan - e-Khairat</title>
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
            font-size: calc(16px * var(--font-size-multiplier));
            transition: font-size 0.3s ease;
            overflow: hidden;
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
            padding: 35px 45px;
            position: relative;
            z-index: 1;
            height: 100vh;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
        }

        .page-header {
            margin-bottom: 25px;
            flex-shrink: 0;
        }

        .bismillah {
            font-family: 'Scheherazade New', serif;
            font-size: calc(1.6rem * var(--font-size-multiplier));
            color: var(--gold);
            margin-bottom: 8px;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.1);
        }

        .page-header h1 {
            font-size: calc(2.2rem * var(--font-size-multiplier));
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 6px;
        }

        .page-header p {
            color: var(--text-dark);
            font-size: calc(1rem * var(--font-size-multiplier));
            font-weight: 500;
        }

        /* ============================================ */
        /* STATS GRID                                   */
        /* ============================================ */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 18px;
            margin-bottom: 25px;
            flex-shrink: 0;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.98);
            padding: 22px 25px;
            border-radius: 14px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.08);
            border: 2px solid rgba(226, 232, 240, 0.8);
            transition: all 0.3s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(44, 95, 45, 0.12);
        }

        .stat-card h3 {
            font-size: calc(0.85rem * var(--font-size-multiplier));
            color: var(--text-light);
            margin-bottom: 8px;
            font-weight: 600;
        }

        .stat-card .value {
            font-size: calc(2rem * var(--font-size-multiplier));
            font-weight: 800;
            color: var(--primary);
        }

        /* ============================================ */
        /* REPORT CARDS GRID                            */
        /* ============================================ */
        .report-types {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 20px 18px;
            flex-grow: 1;
            align-content: start;
        }

        .report-card {
            background: rgba(255, 255, 255, 0.98);
            border-radius: 16px;
            padding: 30px 28px;
            box-shadow: 0 3px 15px rgba(0,0,0,0.08);
            border: 2px solid rgba(226, 232, 240, 0.8);
            transition: all 0.3s;
            display: flex;
            flex-direction: column;
            height: 100%;
            min-height: 280px;
            max-height: 320px;
        }

        .report-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 24px rgba(44, 95, 45, 0.15);
            border-color: var(--gold);
        }

        .report-icon {
            width: 70px;
            height: 70px;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: calc(2.2rem * var(--font-size-multiplier));
            margin-bottom: 18px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            box-shadow: 0 6px 18px rgba(44, 95, 45, 0.25);
            flex-shrink: 0;
        }

        .report-card h3 {
            font-size: calc(1.3rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 12px;
            line-height: 1.3;
            flex-shrink: 0;
        }

        .report-card p {
            color: var(--text-light);
            font-size: calc(0.9rem * var(--font-size-multiplier));
            line-height: 1.5;
            flex-grow: 1;
            margin-bottom: 18px;
        }

        .report-card .btn { width: 100%; flex-shrink: 0; }

        /* ============================================ */
        /* BUTTONS                                      */
        /* ============================================ */
        .btn {
            padding: 12px 28px;
            border: none;
            border-radius: 10px;
            font-size: calc(0.95rem * var(--font-size-multiplier));
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            text-decoration: none;
            font-family: 'Poppins', sans-serif;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: var(--white);
            box-shadow: 0 4px 14px rgba(44, 95, 45, 0.25);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(44, 95, 45, 0.35);
        }

        .btn-secondary {
            background: var(--text-light);
            color: var(--white);
        }

        .btn-secondary:hover {
            background: var(--text-dark);
            transform: translateY(-2px);
        }

        .btn-group {
            display: flex;
            gap: 12px;
            margin-top: 25px;
        }

        /* ============================================ */
        /* MODALS                                       */
        /* ============================================ */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.6);
            backdrop-filter: blur(5px);
            z-index: 2000;
            align-items: center;
            justify-content: center;
        }

        .modal.active { display: flex; }

        .modal-content {
            background: var(--white);
            border-radius: 20px;
            padding: 35px;
            max-width: 600px;
            width: 90%;
            max-height: 85vh;
            overflow-y: auto;
            position: relative;
            animation: modalSlideIn 0.3s ease;
            box-shadow: 0 15px 50px rgba(0,0,0,0.25);
        }

        .modal-content::-webkit-scrollbar { width: 8px; }
        .modal-content::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 10px; }
        .modal-content::-webkit-scrollbar-thumb { background: var(--gold); border-radius: 10px; }

        @keyframes modalSlideIn {
            from { opacity: 0; transform: translateY(-30px) scale(0.95); }
            to   { opacity: 1; transform: translateY(0) scale(1); }
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--gold);
        }

        .modal-header h2 {
            font-size: calc(1.4rem * var(--font-size-multiplier));
            font-weight: 700;
            color: var(--primary);
            display: flex;
            align-items: center;
            gap: 10px;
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

        /* ============================================ */
        /* FORM STYLES                                  */
        /* ============================================ */
        .form-group { margin-bottom: 20px; }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-dark);
            font-size: calc(0.9rem * var(--font-size-multiplier));
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: calc(0.9rem * var(--font-size-multiplier));
            transition: all 0.3s;
            font-family: 'Poppins', sans-serif;
            background: var(--white);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .checkbox-group {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            padding: 12px;
            background: rgba(248, 249, 250, 0.8);
            border-radius: 10px;
        }

        .checkbox-item {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .checkbox-item input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: var(--primary);
        }

        .checkbox-item label {
            margin: 0;
            cursor: pointer;
            font-size: calc(0.85rem * var(--font-size-multiplier));
        }

        /* ============================================ */
        /* RESPONSIVE                                   */
        /* ============================================ */
        @media (max-width: 1400px) {
            .report-card {
                min-height: 260px;
                max-height: 300px;
                padding: 28px 25px;
            }
        }

        @media (max-width: 1200px) {
            .main-content { padding: 30px 35px; }

            .report-types {
                grid-template-columns: repeat(2, 1fr);
                gap: 18px;
            }

            .report-card {
                min-height: auto;
                max-height: none;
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
            .sidebar-overlay.active { display: block; }

            .main-content {
                margin-left: 0;
                padding: 20px 15px;
            }

            .stats-grid,
            .report-types {
                grid-template-columns: 1fr;
            }

            .form-row { grid-template-columns: 1fr; }

            .modal-content { padding: 25px 20px; }

            .report-card { padding: 25px 20px; }
        }
    </style>
</head>
<body>

<?php require 'sidebar_admin.php'; ?>

<!-- ============================================ -->
<!-- MAIN CONTENT                                 -->
<!-- ============================================ -->
<div class="main-content">
    <div class="page-header">
        <div class="bismillah">بسم الله الرحمن الرحيم</div>
        <h1><i class="fas fa-chart-bar"></i> Laporan Sistem</h1>
        <p>Jana pelbagai jenis laporan untuk analisis dan dokumentasi</p>
    </div>

    <!-- Statistics -->
    <div class="stats-grid">
        <div class="stat-card">
            <h3><i class="fas fa-users"></i> Jumlah Ahli</h3>
            <div class="value"><?= number_format($total_ahli) ?></div>
        </div>
        <div class="stat-card">
            <h3><i class="fas fa-wallet"></i> Kutipan Bulan Ini</h3>
            <div class="value">RM<?= number_format($total_kutipan_bulan, 2) ?></div>
        </div>
        <div class="stat-card">
            <h3><i class="fas fa-money-bill-wave"></i> Kutipan Tahun Ini</h3>
            <div class="value">RM<?= number_format($total_kutipan_tahun, 2) ?></div>
        </div>
    </div>

    <!-- Report Cards — 3x2 Grid -->
    <div class="report-types">
        <div class="report-card">
            <div class="report-icon"><i class="fas fa-users"></i></div>
            <h3>Laporan Ahli</h3>
            <p>Jana laporan profil dan maklumat ahli e-Khairat</p>
            <button class="btn btn-primary" onclick="openModal('memberModal')">
                <i class="fas fa-file-alt"></i> Jana Laporan
            </button>
        </div>

        <div class="report-card">
            <div class="report-icon"><i class="fas fa-money-bill-wave"></i></div>
            <h3>Laporan Kutipan</h3>
            <p>Analisis kutipan bayaran yuran mengikut tempoh</p>
            <button class="btn btn-primary" onclick="openModal('paymentModal')">
                <i class="fas fa-file-invoice-dollar"></i> Jana Laporan
            </button>
        </div>

        <div class="report-card">
            <div class="report-icon"><i class="fas fa-building"></i></div>
            <h3>Laporan Mengikut Blok</h3>
            <p>Bilangan ahli mengikut blok dan peringkat</p>
            <button class="btn btn-primary" onclick="openModal('blockModal')">
                <i class="fas fa-map-marked-alt"></i> Jana Laporan
            </button>
        </div>

        <div class="report-card">
            <div class="report-icon"><i class="fas fa-hand-holding-usd"></i></div>
            <h3>Laporan Tuntutan</h3>
            <p>Rekod tuntutan khairat dan statusnya</p>
            <button class="btn btn-primary" onclick="openModal('claimModal')">
                <i class="fas fa-file-contract"></i> Jana Laporan
            </button>
        </div>

        <div class="report-card">
            <div class="report-icon"><i class="fas fa-clipboard-list"></i></div>
            <h3>Laporan Kematian</h3>
            <p>Rekod kematian ahli dan keluarga</p>
            <button class="btn btn-primary" onclick="openModal('deathModal')">
                <i class="fas fa-file-medical"></i> Jana Laporan
            </button>
        </div>

        <div class="report-card">
            <div class="report-icon"><i class="fas fa-chart-pie"></i></div>
            <h3>Laporan Keseluruhan</h3>
            <p>Laporan lengkap semua aspek sistem</p>
            <button class="btn btn-primary" onclick="openModal('comprehensiveModal')">
                <i class="fas fa-file-pdf"></i> Jana Laporan
            </button>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: Laporan Ahli                          -->
<!-- ============================================ -->
<div id="memberModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-users"></i> Laporan Maklumat Ahli</h2>
            <button class="close-modal" onclick="closeModal('memberModal')">&times;</button>
        </div>
        <form method="POST" action="generate_report_simple.php" target="_blank">
            <input type="hidden" name="report_type" value="member">
            <div class="form-group">
                <label>Status Keahlian</label>
                <select name="status" class="form-control">
                    <option value="all">Semua Status</option>
                    <option value="Aktif">Aktif Sahaja</option>
                    <option value="Tidak Aktif">Tidak Aktif Sahaja</option>
                </select>
            </div>
            <div class="form-group">
                <label>Status Perkahwinan</label>
                <select name="status_perkahwinan" class="form-control">
                    <option value="all">Semua</option>
                    <option value="Bujang">Bujang</option>
                    <option value="Berkahwin">Berkahwin</option>
                    <option value="Duda">Duda</option>
                    <option value="Janda">Janda</option>
                </select>
            </div>
            <div class="form-group">
                <label>Maklumat untuk dipaparkan</label>
                <div class="checkbox-group">
                    <div class="checkbox-item">
                        <input type="checkbox" name="fields[]" value="nama" id="field_nama" checked>
                        <label for="field_nama">Nama</label>
                    </div>
                    <div class="checkbox-item">
                        <input type="checkbox" name="fields[]" value="no_kp" id="field_nokp" checked>
                        <label for="field_nokp">No. K/P</label>
                    </div>
                    <div class="checkbox-item">
                        <input type="checkbox" name="fields[]" value="alamat" id="field_alamat" checked>
                        <label for="field_alamat">Alamat</label>
                    </div>
                    <div class="checkbox-item">
                        <input type="checkbox" name="fields[]" value="no_telefon" id="field_tel" checked>
                        <label for="field_tel">No. Telefon</label>
                    </div>
                    <div class="checkbox-item">
                        <input type="checkbox" name="fields[]" value="waris" id="field_waris">
                        <label for="field_waris">Maklumat Waris</label>
                    </div>
                </div>
            </div>
            <div class="form-group">
                <label>Format Laporan</label>
                <select name="format" class="form-control">
                    <option value="pdf">PDF</option>
                    <option value="excel">Excel</option>
                </select>
            </div>
            <div class="btn-group">
                <button type="submit" class="btn btn-primary"><i class="fas fa-file-download"></i> Jana Laporan</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('memberModal')">Batal</button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: Laporan Kutipan                       -->
<!-- ============================================ -->
<div id="paymentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-money-bill-wave"></i> Laporan Kutipan</h2>
            <button class="close-modal" onclick="closeModal('paymentModal')">&times;</button>
        </div>
        <form method="POST" action="generate_report_simple.php" target="_blank">
            <input type="hidden" name="report_type" value="payment">
            <div class="form-row">
                <div class="form-group">
                    <label>Tarikh Mula</label>
                    <input type="date" name="date_from" class="form-control" value="<?= date('Y-m-01') ?>" required>
                </div>
                <div class="form-group">
                    <label>Tarikh Akhir</label>
                    <input type="date" name="date_to" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
            </div>
            <div class="form-group">
                <label>Status Bayaran</label>
                <select name="payment_status" class="form-control">
                    <option value="all">Semua Status</option>
                    <option value="berjaya">Berjaya</option>
                    <option value="pending">Menunggu</option>
                    <option value="gagal">Gagal</option>
                </select>
            </div>
            <div class="form-group">
                <label>Kaedah Bayaran</label>
                <select name="payment_method" class="form-control">
                    <option value="all">Semua Kaedah</option>
                    <option value="Tunai">Tunai</option>
                    <option value="Online Banking">Perbankan Dalam Talian</option>
                </select>
            </div>
            <div class="form-group">
                <label>Format Laporan</label>
                <select name="format" class="form-control">
                    <option value="pdf">PDF</option>
                    <option value="excel">Excel</option>
                </select>
            </div>
            <div class="btn-group">
                <button type="submit" class="btn btn-primary"><i class="fas fa-file-download"></i> Jana Laporan</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('paymentModal')">Batal</button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: Laporan Mengikut Blok                 -->
<!-- ============================================ -->
<div id="blockModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-building"></i> Laporan Mengikut Blok</h2>
            <button class="close-modal" onclick="closeModal('blockModal')">&times;</button>
        </div>
        <form method="POST" action="generate_report_simple.php" target="_blank">
            <input type="hidden" name="report_type" value="block">
            <div class="form-group">
                <label>Pilih Blok</label>
                <select name="block" class="form-control">
                    <option value="all">Semua Blok</option>
                    <?php foreach ($blocks as $block): ?>
                        <option value="<?= htmlspecialchars($block) ?>">Blok <?= htmlspecialchars($block) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label>Peringkat</label>
                <select name="peringkat" class="form-control">
                    <option value="all">Semua Peringkat</option>
                    <option value="1">Peringkat 1</option>
                    <option value="2">Peringkat 2</option>
                    <option value="3">Peringkat 3</option>
                    <option value="4">Peringkat 4</option>
                </select>
            </div>
            <div class="form-group">
                <label>Status Keahlian</label>
                <select name="status" class="form-control">
                    <option value="all">Semua Status</option>
                    <option value="Aktif">Aktif</option>
                    <option value="Tidak Aktif">Tidak Aktif</option>
                </select>
            </div>
            <div class="form-group">
                <label>Format Laporan</label>
                <select name="format" class="form-control">
                    <option value="pdf">PDF</option>
                    <option value="excel">Excel</option>
                </select>
            </div>
            <div class="btn-group">
                <button type="submit" class="btn btn-primary"><i class="fas fa-file-download"></i> Jana Laporan</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('blockModal')">Batal</button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: Laporan Tuntutan                      -->
<!-- ============================================ -->
<div id="claimModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-hand-holding-usd"></i> Laporan Tuntutan</h2>
            <button class="close-modal" onclick="closeModal('claimModal')">&times;</button>
        </div>
        <form method="POST" action="generate_report_simple.php" target="_blank">
            <input type="hidden" name="report_type" value="claim">
            <div class="form-row">
                <div class="form-group">
                    <label>Tarikh Mula</label>
                    <input type="date" name="date_from" class="form-control" value="<?= date('Y-m-01') ?>" required>
                </div>
                <div class="form-group">
                    <label>Tarikh Akhir</label>
                    <input type="date" name="date_to" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
            </div>
            <div class="form-group">
                <label>Status Tuntutan</label>
                <select name="claim_status" class="form-control">
                    <option value="all">Semua Status</option>
                    <option value="pending">Menunggu</option>
                    <option value="diluluskan">Diluluskan</option>
                    <option value="ditolak">Ditolak</option>
                </select>
            </div>
            <div class="form-group">
                <label>Format Laporan</label>
                <select name="format" class="form-control">
                    <option value="pdf">PDF</option>
                    <option value="excel">Excel</option>
                </select>
            </div>
            <div class="btn-group">
                <button type="submit" class="btn btn-primary"><i class="fas fa-file-download"></i> Jana Laporan</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('claimModal')">Batal</button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: Laporan Kematian                      -->
<!-- ============================================ -->
<div id="deathModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-clipboard-list"></i> Laporan Kematian</h2>
            <button class="close-modal" onclick="closeModal('deathModal')">&times;</button>
        </div>
        <form method="POST" action="generate_report_simple.php" target="_blank">
            <input type="hidden" name="report_type" value="death">
            <div class="form-row">
                <div class="form-group">
                    <label>Tarikh Mula</label>
                    <input type="date" name="date_from" class="form-control" value="<?= date('Y-m-01') ?>" required>
                </div>
                <div class="form-group">
                    <label>Tarikh Akhir</label>
                    <input type="date" name="date_to" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
            </div>
            <div class="form-group">
                <label>Status Tuntutan</label>
                <select name="death_status" class="form-control">
                    <option value="all">Semua Status</option>
                    <option value="belum">Belum Dituntut</option>
                    <option value="sedang_proses">Sedang Diproses</option>
                    <option value="selesai">Selesai</option>
                </select>
            </div>
            <div class="form-group">
                <label>Format Laporan</label>
                <select name="format" class="form-control">
                    <option value="pdf">PDF</option>
                    <option value="excel">Excel</option>
                </select>
            </div>
            <div class="btn-group">
                <button type="submit" class="btn btn-primary"><i class="fas fa-file-download"></i> Jana Laporan</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('deathModal')">Batal</button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================ -->
<!-- MODAL: Laporan Keseluruhan                   -->
<!-- ============================================ -->
<div id="comprehensiveModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2><i class="fas fa-chart-pie"></i> Laporan Keseluruhan</h2>
            <button class="close-modal" onclick="closeModal('comprehensiveModal')">&times;</button>
        </div>
        <form method="POST" action="generate_report_simple.php" target="_blank">
            <input type="hidden" name="report_type" value="comprehensive">

            <!-- Multi-select Months -->
            <div class="form-group">
                <label>Pilih Bulan (Boleh pilih lebih dari satu)</label>
                <div style="background: linear-gradient(135deg, #f8f9fa 0%, #e8f5e9 100%); padding: 12px 16px; border-radius: 10px; margin-bottom: 12px; border: 2px solid #2c5f2d;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <input type="checkbox" id="selectAllMonths" onchange="toggleAllMonthsSelection()" style="width: 20px; height: 20px; cursor: pointer; accent-color: #2c5f2d;">
                        <label for="selectAllMonths" style="margin: 0; font-weight: 700; color: #2c5f2d; cursor: pointer; font-size: calc(1rem * var(--font-size-multiplier));">
                            <i class="fas fa-check-double"></i> Pilih Semua Bulan
                        </label>
                    </div>
                </div>
                <div class="checkbox-group" style="display: grid !important; grid-template-columns: repeat(3, 1fr) !important; gap: 10px !important; padding: 15px !important;">
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="1"  id="month_1"  class="month-checkbox"><label for="month_1">January</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="2"  id="month_2"  class="month-checkbox"><label for="month_2">February</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="3"  id="month_3"  class="month-checkbox"><label for="month_3">March</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="4"  id="month_4"  class="month-checkbox"><label for="month_4">April</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="5"  id="month_5"  class="month-checkbox"><label for="month_5">May</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="6"  id="month_6"  class="month-checkbox"><label for="month_6">June</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="7"  id="month_7"  class="month-checkbox"><label for="month_7">July</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="8"  id="month_8"  class="month-checkbox"><label for="month_8">August</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="9"  id="month_9"  class="month-checkbox"><label for="month_9">September</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="10" id="month_10" class="month-checkbox"><label for="month_10">October</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="11" id="month_11" class="month-checkbox"><label for="month_11">November</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="months[]" value="12" id="month_12" class="month-checkbox"><label for="month_12">December</label></div>
                </div>
                <small style="color: #718096; margin-top: 8px; display: block; font-size: calc(0.8rem * var(--font-size-multiplier));">
                    <i class="fas fa-info-circle"></i> Tip: Tick beberapa bulan untuk laporan gabungan
                </small>
            </div>

            <!-- Year -->
            <div class="form-group">
                <label>Tahun</label>
                <select name="year" class="form-control">
                    <?php for($y=date('Y'); $y>=2020; $y--): ?>
                        <option value="<?= $y ?>"><?= $y ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <!-- Sections -->
            <div class="form-group">
                <label>Bahagian Laporan</label>
                <div class="checkbox-group">
                    <div class="checkbox-item"><input type="checkbox" name="sections[]" value="members"    id="sec_members"  checked><label for="sec_members">Maklumat Ahli</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="sections[]" value="payments"   id="sec_payments" checked><label for="sec_payments">Kutipan</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="sections[]" value="claims"     id="sec_claims"   checked><label for="sec_claims">Tuntutan</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="sections[]" value="deaths"     id="sec_deaths"   checked><label for="sec_deaths">Kematian</label></div>
                    <div class="checkbox-item"><input type="checkbox" name="sections[]" value="statistics" id="sec_stats"     checked><label for="sec_stats">Statistik</label></div>
                </div>
            </div>

            <!-- Format -->
            <div class="form-group">
                <label>Format Laporan</label>
                <select name="format" class="form-control">
                    <option value="pdf">PDF</option>
                    <option value="excel">Excel</option>
                </select>
            </div>

            <div class="btn-group">
                <button type="submit" class="btn btn-primary"><i class="fas fa-file-download"></i> Jana Laporan</button>
                <button type="button" class="btn btn-secondary" onclick="closeModal('comprehensiveModal')">Batal</button>
            </div>
        </form>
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
    localStorage.setItem('reportsFontSize', currentFontSize);
}

// Load saved font size — fall back to shared admin key
window.addEventListener('DOMContentLoaded', function() {
    const savedSize = localStorage.getItem('reportsFontSize') || localStorage.getItem('adminFontSize');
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
// MODAL HELPERS
// ============================================
function openModal(modalId) {
    document.getElementById(modalId).classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeModal(modalId) {
    document.getElementById(modalId).classList.remove('active');
    document.body.style.overflow = '';
}

// Close modal on backdrop click
window.onclick = function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.classList.remove('active');
        document.body.style.overflow = '';
    }
};

// Close modal on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal.active').forEach(function(modal) {
            modal.classList.remove('active');
        });
        document.body.style.overflow = '';
    }
});

// ============================================
// MONTH CHECKBOXES — SELECT ALL / DESELECT ALL
// ============================================
function toggleAllMonthsSelection() {
    var checked = document.getElementById('selectAllMonths').checked;
    document.querySelectorAll('.month-checkbox').forEach(function(cb) {
        cb.checked = checked;
    });
}

// Auto-sync "Select All" when individual months are toggled
document.addEventListener('DOMContentLoaded', function() {
    var monthCheckboxes = document.querySelectorAll('.month-checkbox');
    var selectAll       = document.getElementById('selectAllMonths');
    if (monthCheckboxes.length > 0 && selectAll) {
        monthCheckboxes.forEach(function(cb) {
            cb.addEventListener('change', function() {
                selectAll.checked = Array.from(monthCheckboxes).every(function(c){ return c.checked; });
            });
        });
    }
});
</script>

</body>
</html>