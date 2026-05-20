<?php
session_start();

// Semak sama ada sesi wujud dan role adalah ahli
if (!isset($_SESSION['id']) || $_SESSION['role'] != "ahli") {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/config.php';

$id_ahli = $_SESSION['id'];
$nama_ahli = htmlspecialchars($_SESSION['nama']);

// Filter settings
$tahun_filter = isset($_GET['tahun']) ? $_GET['tahun'] : date('Y');
$status_filter = isset($_GET['status']) ? $_GET['status'] : 'semua';

// Build query with filters
$query = "SELECT * FROM bayaran WHERE id_ahli = ?";
$params = [$id_ahli];
$types = "s";

if ($tahun_filter != 'semua') {
    $query .= " AND tahun = ?";
    $params[] = $tahun_filter;
    $types .= "i";
}

if ($status_filter != 'semua') {
    $query .= " AND status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

$query .= " ORDER BY tarikh_bayaran DESC";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

$rekod_bayaran = [];
$total_bayaran = 0;
$total_berjaya = 0;
$total_pending = 0;

while ($row = $result->fetch_assoc()) {
    $rekod_bayaran[] = $row;
    if ($row['status'] == 'berjaya') {
        $total_berjaya += $row['jumlah'];
    }
    if ($row['status'] == 'pending') {
        $total_pending += $row['jumlah'];
    }
    $total_bayaran += $row['jumlah'];
}

// Get available years
$years_query = $conn->query("SELECT DISTINCT tahun FROM bayaran WHERE id_ahli='$id_ahli' ORDER BY tahun DESC");
$available_years = [];
while ($year_row = $years_query->fetch_assoc()) {
    $available_years[] = $year_row['tahun'];
}

$stmt->close();
$conn->close();
?>

<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sejarah Bayaran - e-Khairat Masjid Shuhada</title>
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
        }

        /* Sidebar - Reuse from dashboard */
        .sidebar {
            width: var(--sidebar-width);
            background: linear-gradient(180deg, var(--primary) 0%, var(--blue) 100%);
            position: fixed;
            height: 100vh;
            z-index: 1000;
            display: flex;
            flex-direction: column;
            box-shadow: 4px 0 20px rgba(0,0,0,0.1);
            transition: transform 0.3s;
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
            font-size: 1.3rem;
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
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--dark);
            box-shadow: 0 4px 12px rgba(212, 175, 55, 0.4);
        }

        .user-info {
            flex: 1;
        }

        .user-greeting {
            font-size: 0.8rem;
            color: rgba(255,255,255,0.7);
            margin-bottom: 4px;
        }

        .user-name {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--white);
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
            font-size: 0.95rem;
            font-weight: 500;
            border-radius: 12px;
            gap: 12px;
        }

        .nav-item a i {
            font-size: 1.1rem;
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
            font-size: 1.8rem;
            color: var(--gold);
            margin-bottom: 10px;
        }

        .main-header h1 {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 8px;
        }

        .main-header p {
            color: var(--text-light);
            font-size: 1.05rem;
        }

        /* Summary Cards */
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 25px;
            margin-bottom: 40px;
        }

        .summary-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 30px;
            border-radius: 16px;
            border: 1px solid rgba(226, 232, 240, 0.8);
            text-align: center;
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            animation: fadeIn 0.6s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .summary-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--primary) 0%, var(--gold) 100%);
        }

        .summary-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 12px 25px rgba(44, 95, 45, 0.15);
        }

        .summary-card i {
            font-size: 2.5rem;
            margin-bottom: 15px;
        }

        .summary-card p {
            color: var(--text-light);
            font-size: 0.95rem;
            margin-bottom: 12px;
            font-weight: 500;
        }

        .summary-card span {
            font-size: 2.2rem;
            font-weight: 800;
        }

        /* Filter Section */
        .filter-section {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(20px);
            padding: 30px;
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 30px;
            border: 1px solid rgba(255, 255, 255, 0.8);
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            align-items: end;
        }

        .filter-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--text-dark);
            font-size: 0.95rem;
        }

        .filter-group label i {
            color: var(--primary);
            margin-right: 8px;
        }

        .filter-group select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 0.95rem;
            font-family: 'Poppins', sans-serif;
            transition: all 0.3s;
            background: #f8f9fa;
        }

        .filter-group select:focus {
            outline: none;
            border-color: var(--primary);
            background: var(--white);
            box-shadow: 0 0 0 4px rgba(44, 95, 45, 0.1);
        }

        .btn-filter {
            padding: 12px 30px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            color: var(--white);
            border: none;
            border-radius: 10px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 10px;
            justify-content: center;
        }

        .btn-filter:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(44, 95, 45, 0.3);
        }

        /* History Table */
        .history-section {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(20px);
            padding: 40px;
            border-radius: 24px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12);
            border: 1px solid rgba(255, 255, 255, 0.8);
        }

        .section-title {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 3px solid var(--gold);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0 10px;
        }

        thead th {
            background: linear-gradient(135deg, var(--primary) 0%, var(--blue) 100%);
            color: var(--white);
            padding: 18px;
            font-weight: 600;
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        thead th:first-child { border-radius: 12px 0 0 12px; }
        thead th:last-child { border-radius: 0 12px 12px 0; }

        tbody tr {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            transition: all 0.3s;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }

        tbody tr:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(44, 95, 45, 0.2);
            background: rgba(255, 255, 255, 1);
        }

        tbody td {
            padding: 20px 18px;
            border-top: 1px solid #e2e8f0;
            border-bottom: 1px solid #e2e8f0;
        }

        tbody td:first-child {
            border-left: 1px solid #e2e8f0;
            border-radius: 12px 0 0 12px;
            font-weight: 600;
        }

        tbody td:last-child {
            border-right: 1px solid #e2e8f0;
            border-radius: 0 12px 12px 0;
        }

        .status-berjaya {
            color: var(--success);
            background: rgba(16, 185, 129, 0.1);
            padding: 6px 14px;
            border-radius: 20px;
            font-weight: 600;
            display: inline-block;
        }

        .status-pending {
            color: var(--warning);
            background: rgba(245, 158, 11, 0.1);
            padding: 6px 14px;
            border-radius: 20px;
            font-weight: 600;
            display: inline-block;
        }

        .status-gagal {
            color: var(--danger);
            background: rgba(239, 68, 68, 0.1);
            padding: 6px 14px;
            border-radius: 20px;
            font-weight: 600;
            display: inline-block;
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-light);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state p {
            font-size: 1.1rem;
            margin-bottom: 25px;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 16px;
            background: var(--primary);
            color: var(--white);
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.85rem;
            transition: all 0.3s;
        }

        .btn-action:hover {
            background: var(--blue);
            transform: translateY(-2px);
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
        }

        /* Responsive */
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
                font-size: 2rem;
            }

            .summary-grid {
                grid-template-columns: 1fr;
            }

            table {
                font-size: 0.85rem;
            }

            thead th, tbody td {
                padding: 12px 8px;
            }

            .menu-toggle {
                display: block;
            }

            .filter-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

<?php
$current_page = basename($_SERVER['PHP_SELF']);
require 'sidebar.php';
?>

<div class="main-content">

    <div class="main-header">
        <div class="bismillah">بسم الله الرحمن الرحيم</div>
        <h1>Sejarah Bayaran</h1>
        <p>Rekod lengkap semua transaksi pembayaran anda</p>
    </div>

    <!-- Summary Cards -->
    <div class="summary-grid">
        <div class="summary-card">
            <i class="fas fa-receipt" style="color: var(--primary);"></i>
            <p>Jumlah Transaksi</p>
            <span style="color: var(--primary);"><?= count($rekod_bayaran) ?></span>
        </div>
        <div class="summary-card">
            <i class="fas fa-check-circle" style="color: var(--success);"></i>
            <p>Bayaran Berjaya</p>
            <span style="color: var(--success);">RM<?= number_format($total_berjaya, 2) ?></span>
        </div>
        <div class="summary-card">
            <i class="fas fa-clock" style="color: var(--warning);"></i>
            <p>Bayaran Pending</p>
            <span style="color: var(--warning);">RM<?= number_format($total_pending, 2) ?></span>
        </div>
        <div class="summary-card">
            <i class="fas fa-money-bill-wave" style="color: var(--blue);"></i>
            <p>Jumlah Keseluruhan</p>
            <span style="color: var(--blue);">RM<?= number_format($total_bayaran, 2) ?></span>
        </div>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
        <form method="GET" action="">
            <div class="filter-grid">
                <div class="filter-group">
                    <label><i class="fas fa-calendar-alt"></i> Tahun</label>
                    <select name="tahun">
                        <option value="semua" <?= $tahun_filter == 'semua' ? 'selected' : '' ?>>Semua Tahun</option>
                        <?php foreach ($available_years as $year): ?>
                            <option value="<?= $year ?>" <?= $tahun_filter == $year ? 'selected' : '' ?>><?= $year ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label><i class="fas fa-filter"></i> Status</label>
                    <select name="status">
                        <option value="semua" <?= $status_filter == 'semua' ? 'selected' : '' ?>>Semua Status</option>
                        <option value="berjaya" <?= $status_filter == 'berjaya' ? 'selected' : '' ?>>Berjaya</option>
                        <option value="pending" <?= $status_filter == 'pending' ? 'selected' : '' ?>>Pending</option>
                        <option value="gagal" <?= $status_filter == 'gagal' ? 'selected' : '' ?>>Gagal</option>
                    </select>
                </div>
                <div class="filter-group">
                    <button type="submit" class="btn-filter">
                        <i class="fas fa-search"></i> Tapis
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- History Table -->
    <div class="history-section">
        <h2 class="section-title">
            <i class="fas fa-list-alt"></i> Rekod Transaksi
        </h2>

        <?php if (count($rekod_bayaran) > 0): ?>
        <table>
            <thead>
                <tr>
                    <th>ID Bayaran</th>
                    <th>Bulan</th>
                    <th>Jenis</th>
                    <th>Jumlah</th>
                    <th>Kaedah</th>
                    <th>Status</th>
                    <th>Tarikh</th>
                    <th>Resit</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rekod_bayaran as $row): ?>
                <tr>
                    <td><?= htmlspecialchars($row['id_bayaran']) ?></td>
                    <td><?= htmlspecialchars($row['bulan_dipilih']) ?></td>
                    <td><?= ucfirst(str_replace('_', ' ', $row['jenis_bayaran'])) ?></td>
                    <td><strong>RM<?= number_format($row['jumlah'], 2) ?></strong></td>
                    <td><?= ucfirst(str_replace('_', ' ', $row['kaedah'])) ?></td>
                    <td><span class="status-<?= strtolower($row['status']) ?>"><?= ucfirst($row['status']) ?></span></td>
                    <td><?= date('d/m/Y', strtotime($row['tarikh_bayaran'])) ?></td>
                    <td>
                        <?php if ($row['status'] == 'berjaya'): ?>
                            <a href="muat_turun_resit.php?id=<?= $row['id_bayaran'] ?>" class="btn-action">
                                <i class="fas fa-download"></i> Muat Turun
                            </a>
                        <?php else: ?>
                            <span style="color: var(--text-light);">-</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <div class="empty-state">
            <i class="fas fa-inbox"></i>
            <p>Tiada rekod bayaran dijumpai</p>
            <a href="bayar.php" class="btn-action">
                <i class="fas fa-plus"></i> Buat Bayaran Baru
            </a>
        </div>
        <?php endif; ?>
    </div>

</div>

</body>
</html>