<?php
// sidebar_admin.php - Komponen sidebar admin (dipanggil dari halaman admin)
// Pemboleh ubah diperlukan dari halaman induk:
//   $nama_admin   - nama admin yang log masuk
//   $current_page - nama fail semasa (basename($_SERVER['PHP_SELF']))
?>

<button class="menu-toggle" onclick="toggleSidebar()">
    <i class="fas fa-bars"></i>
</button>

<div class="sidebar-overlay" onclick="toggleSidebar()"></div>

<div class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <img src="assets/images/logo masjid.png" alt="Logo" onerror="this.style.display='none'">
        <h2>Panel Admin</h2>
    </div>

    <div class="user-profile">
        <div class="user-avatar">
            <?= strtoupper(substr($nama_admin, 0, 1)) ?>
        </div>
        <div class="user-info">
            <div class="user-greeting">Assalamualaikum</div>
            <div class="user-name"><?= $nama_admin ?></div>
        </div>
    </div>

    <ul class="nav-menu">
        <li class="nav-item <?= ($current_page == 'dashboard_admin.php') ? 'active' : '' ?>">
            <a href="dashboard_admin.php"><i class="fas fa-tachometer-alt"></i> Halaman Utama</a>
        </li>
        <li class="nav-item <?= ($current_page == 'manage_members.php') ? 'active' : '' ?>">
            <a href="manage_members.php"><i class="fas fa-users"></i> Urus Ahli</a>
        </li>
        <li class="nav-item <?= ($current_page == 'manage_payments.php') ? 'active' : '' ?>">
            <a href="manage_payments.php"><i class="fas fa-money-check-alt"></i> Urus Bayaran</a>
        </li>
        <li class="nav-item <?= ($current_page == 'manage_claims.php') ? 'active' : '' ?>">
            <a href="manage_claims.php"><i class="fas fa-hand-holding-usd"></i> Urus Tuntutan</a>
        </li>
        <li class="nav-item <?= ($current_page == 'manage_death.php') ? 'active' : '' ?>">
            <a href="manage_death.php"><i class="fas fa-clipboard-list"></i> Urus Kematian</a>
        </li>
        <li class="nav-item <?= ($current_page == 'notifications.php') ? 'active' : '' ?>">
            <a href="notifications.php"><i class="fas fa-bell"></i> Hantar Notifikasi</a>
        </li>
        <li class="nav-item <?= ($current_page == 'reports.php') ? 'active' : '' ?>">
            <a href="reports.php"><i class="fas fa-chart-bar"></i> Laporan</a>
        </li>
        <li class="nav-item <?= ($current_page == 'settings.php') ? 'active' : '' ?>">
            <a href="settings.php"><i class="fas fa-cog"></i> Tetapan</a>
        </li>
    </ul>

    <div class="sidebar-footer">
        <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Log Keluar</a>
    </div>
</div>
