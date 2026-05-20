<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/config.php';

// Handle delete
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $conn->query("DELETE FROM berita_terkini WHERE id = $id");
    header("Location: manage_announcements.php");
    exit;
}

// Handle toggle status
if (isset($_GET['toggle'])) {
    $id = intval($_GET['toggle']);
    $conn->query("UPDATE berita_terkini SET status = IF(status='aktif', 'tidak_aktif', 'aktif') WHERE id = $id");
    header("Location: manage_announcements.php");
    exit;
}

// Fetch announcements
$result = $conn->query("SELECT * FROM berita_terkini ORDER BY tarikh DESC, created_at DESC");
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <title>Urus Pengumuman</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Poppins', sans-serif;
            background: #f8f9fa;
            padding: 30px;
        }
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background: white;
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
        }
        h1 {
            color: #2c5f2d;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        th {
            background: linear-gradient(135deg, #2c5f2d, #1e3a5f);
            color: white;
            font-weight: 600;
        }
        tr:hover {
            background: #f8f9fa;
        }
        .badge {
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        .badge.aktif {
            background: #d1fae5;
            color: #065f46;
        }
        .badge.tidak_aktif {
            background: #fee2e2;
            color: #991b1b;
        }
        .badge.kematian {
            background: #fee2e2;
            color: #991b1b;
        }
        .badge.tuntutan {
            background: #dbeafe;
            color: #1e40af;
        }
        .badge.pengumuman {
            background: #fef3c7;
            color: #92400e;
        }
        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 600;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
        }
        .btn-warning {
            background: #f59e0b;
            color: white;
        }
        .btn-danger {
            background: #ef4444;
            color: white;
        }
        .btn-primary {
            background: #2c5f2d;
            color: white;
        }
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        }
        .actions {
            display: flex;
            gap: 8px;
        }
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #2c5f2d;
            text-decoration: none;
            font-weight: 600;
            margin-bottom: 20px;
            transition: all 0.3s;
        }
        .back-link:hover {
            color: #1e3a5f;
            transform: translateX(-5px);
        }
    </style>
</head>
<body>
    <div class="container">
        <a href="dashboard_admin.php" class="back-link">
            <i class="fas fa-arrow-left"></i> Kembali ke Dashboard
        </a>
        
        <h1>
            <i class="fas fa-bullhorn"></i>
            Urus Pengumuman
        </h1>
        
        <table>
            <thead>
                <tr>
                    <th>Bil</th>
                    <th>Jenis</th>
                    <th>Tajuk</th>
                    <th>Keterangan</th>
                    <th>Tarikh</th>
                    <th>Status</th>
                    <th>Tindakan</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                $bil = 1;
                while($row = $result->fetch_assoc()): 
                ?>
                <tr>
                    <td><?= $bil++ ?></td>
                    <td>
                        <span class="badge <?= $row['jenis'] ?>">
                            <?= ucfirst($row['jenis']) ?>
                        </span>
                    </td>
                    <td><strong><?= htmlspecialchars($row['tajuk'] ?? $row['nama']) ?></strong></td>
                    <td><?= htmlspecialchars(substr($row['keterangan'], 0, 100)) ?>...</td>
                    <td><?= date('d/m/Y', strtotime($row['tarikh'])) ?></td>
                    <td>
                        <span class="badge <?= $row['status'] ?>">
                            <?= $row['status'] == 'aktif' ? '✅ Aktif' : '❌ Tidak Aktif' ?>
                        </span>
                    </td>
                    <td>
                        <div class="actions">
                            <a href="?toggle=<?= $row['id'] ?>" class="btn btn-warning" title="Togol Status">
                                <i class="fas fa-toggle-on"></i>
                            </a>
                            <a href="?delete=<?= $row['id'] ?>" class="btn btn-danger" 
                               onclick="return confirm('Padam pengumuman ini?')" title="Padam">
                                <i class="fas fa-trash"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</body>
</html>