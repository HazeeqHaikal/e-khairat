<?php
// Fail ini perlu dijalankan setiap hari menggunakan cron job
// Contoh cron: 0 9 * * * /usr/bin/php /path/to/auto_notification_cron.php

require_once __DIR__ . '/config.php';

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$bulan_semasa = date('m');
$tahun_semasa = date('Y');
$hari_semasa = date('d');

// 1. PERINGATAN AKHIR BULAN (30/31) - Untuk ahli yang belum bayar bulan semasa
if ($hari_semasa == date('t')) { // date('t') = jumlah hari dalam bulan semasa
    
    $query = "
        SELECT DISTINCT u.id_user, u.nama
        FROM users u
        WHERE u.role = 'ahli' 
        AND u.status_keahlian = 'Aktif'
        AND u.id_user NOT IN (
            SELECT id_ahli 
            FROM bayaran 
            WHERE bulan = '$bulan_semasa' 
            AND tahun = '$tahun_semasa' 
            AND status = 'berjaya'
        )
    ";
    
    $result = $conn->query($query);
    
    while ($row = $result->fetch_assoc()) {
        $id_user = $row['id_user'];
        $nama = $row['nama'];
        
        $bulan_nama = getBulanNama($bulan_semasa);
        
        $tajuk = "Peringatan Bayaran Yuran";
        $mesej = "Assalamualaikum $nama, ini adalah peringatan untuk membuat bayaran yuran bulan $bulan_nama $tahun_semasa. Hari ini adalah hari terakhir bulan ini. Sila buat bayaran segera untuk mengelakkan tunggakan.";
        
        // Semak jika notifikasi yang sama belum dihantar hari ini
        $check = $conn->query("SELECT id_notifikasi FROM notifikasi 
                               WHERE id_user='$id_user' 
                               AND jenis='bayaran' 
                               AND DATE(tarikh_hantar) = CURDATE()
                               AND mesej LIKE '%hari terakhir%'");
        
        if ($check->num_rows == 0) {
            $conn->query("INSERT INTO notifikasi (id_user, tajuk, mesej, jenis, status) 
                         VALUES ('$id_user', '$tajuk', '$mesej', 'bayaran', 'belum_baca')");
            
            echo "Peringatan akhir bulan dihantar kepada: $nama\n";
        }
    }
}

// 2. PERINGATAN AWAL BULAN (Hari ke-5) - Untuk ahli yang belum bayar bulan lepas
if ($hari_semasa == '05') {
    
    $bulan_lepas = $bulan_semasa - 1;
    $tahun_lepas = $tahun_semasa;
    
    if ($bulan_lepas == 0) {
        $bulan_lepas = 12;
        $tahun_lepas = $tahun_semasa - 1;
    }
    
    $query = "
        SELECT DISTINCT u.id_user, u.nama
        FROM users u
        WHERE u.role = 'ahli' 
        AND u.status_keahlian = 'Aktif'
        AND u.id_user NOT IN (
            SELECT id_ahli 
            FROM bayaran 
            WHERE bulan = '$bulan_lepas' 
            AND tahun = '$tahun_lepas' 
            AND status = 'berjaya'
        )
    ";
    
    $result = $conn->query($query);
    
    while ($row = $result->fetch_assoc()) {
        $id_user = $row['id_user'];
        $nama = $row['nama'];
        
        $bulan_nama = getBulanNama($bulan_lepas);
        
        $tajuk = "Peringatan Bayaran Tertunggak";
        $mesej = "Assalamualaikum $nama, kami ingin memaklumkan bahawa bayaran yuran bulan $bulan_nama $tahun_lepas masih belum dijelaskan. Sila buat bayaran segera untuk mengelakkan tindakan lanjut.";
        
        $check = $conn->query("SELECT id_notifikasi FROM notifikasi 
                               WHERE id_user='$id_user' 
                               AND jenis='bayaran' 
                               AND DATE(tarikh_hantar) = CURDATE()
                               AND mesej LIKE '%tertunggak%'");
        
        if ($check->num_rows == 0) {
            $conn->query("INSERT INTO notifikasi (id_user, tajuk, mesej, jenis, status) 
                         VALUES ('$id_user', '$tajuk', '$mesej', 'bayaran', 'belum_baca')");
            
            echo "Peringatan awal bulan dihantar kepada: $nama\n";
        }
    }
}

// 3. SEMAK AHLI YANG TIDAK BAYAR 3 BULAN BERTURUT-TURUT
$tiga_bulan_lepas = date('Y-m-d', strtotime('-3 months'));

$query = "
    SELECT u.id_user, u.nama, u.status_keahlian,
           COUNT(DISTINCT CONCAT(b.bulan, '-', b.tahun)) as jumlah_bayaran_3bulan
    FROM users u
    LEFT JOIN bayaran b ON u.id_user = b.id_ahli 
        AND b.status = 'berjaya'
        AND b.tarikh_bayaran >= '$tiga_bulan_lepas'
    WHERE u.role = 'ahli'
    GROUP BY u.id_user, u.nama, u.status_keahlian
    HAVING jumlah_bayaran_3bulan = 0
";

$result = $conn->query($query);

while ($row = $result->fetch_assoc()) {
    $id_user = $row['id_user'];
    $nama = $row['nama'];
    $status_semasa = $row['status_keahlian'];
    
    // Hantar amaran terakhir
    $tajuk = "AMARAN: Keahlian Akan Dibatalkan";
    $mesej = "Assalamualaikum $nama, kami perhatikan bahawa anda tidak membuat sebarang bayaran yuran dalam tempoh 3 bulan yang lalu. Ini adalah amaran terakhir. Sila selesaikan bayaran anda dengan segera atau keahlian anda akan dibatalkan dan status akan ditukar kepada 'Tidak Aktif'.";
    
    // Semak jika amaran belum dihantar dalam 7 hari lepas
    $check = $conn->query("SELECT id_notifikasi FROM notifikasi 
                           WHERE id_user='$id_user' 
                           AND jenis='sistem' 
                           AND tarikh_hantar >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                           AND mesej LIKE '%dibatalkan%'");
    
    if ($check->num_rows == 0) {
        $conn->query("INSERT INTO notifikasi (id_user, tajuk, mesej, jenis, status) 
                     VALUES ('$id_user', '$tajuk', '$mesej', 'sistem', 'belum_baca')");
        
        echo "Amaran keahlian dihantar kepada: $nama\n";
        
        // Tukar status kepada Tidak Aktif jika sudah 3 bulan
        if ($status_semasa == 'Aktif') {
            $conn->query("UPDATE users SET status_keahlian='Tidak Aktif' WHERE id_user='$id_user'");
            
            // Log aktiviti
            $conn->query("INSERT INTO log_aktiviti (id_user, aktiviti, keterangan) 
                         VALUES (1, 'Status Keahlian Dikemaskini', 
                         'Sistem menukar status $nama kepada Tidak Aktif kerana tidak bayar 3 bulan')");
            
            // Hantar notifikasi status dibatalkan
            $tajuk_batal = "Keahlian Telah Dibatalkan";
            $mesej_batal = "Assalamualaikum $nama, status keahlian anda telah ditukar kepada 'Tidak Aktif' kerana tidak membuat bayaran selama 3 bulan berturut-turut. Untuk mengaktifkan semula keahlian, sila hubungi pihak pentadbir dan selesaikan semua tunggakan.";
            
            $conn->query("INSERT INTO notifikasi (id_user, tajuk, mesej, jenis, status) 
                         VALUES ('$id_user', '$tajuk_batal', '$mesej_batal', 'sistem', 'belum_baca')");
            
            echo "Status keahlian $nama ditukar kepada Tidak Aktif\n";
        }
    }
}

// 4. PERINGATAN PERTENGAHAN BULAN (Hari ke-15) - Untuk bulan semasa
if ($hari_semasa == '15') {
    
    $query = "
        SELECT DISTINCT u.id_user, u.nama
        FROM users u
        WHERE u.role = 'ahli' 
        AND u.status_keahlian = 'Aktif'
        AND u.id_user NOT IN (
            SELECT id_ahli 
            FROM bayaran 
            WHERE bulan = '$bulan_semasa' 
            AND tahun = '$tahun_semasa' 
            AND status = 'berjaya'
        )
    ";
    
    $result = $conn->query($query);
    
    while ($row = $result->fetch_assoc()) {
        $id_user = $row['id_user'];
        $nama = $row['nama'];
        
        $bulan_nama = getBulanNama($bulan_semasa);
        
        $tajuk = "Peringatan Bayaran Yuran Bulanan";
        $mesej = "Assalamualaikum $nama, ini adalah peringatan mesra untuk membuat bayaran yuran bulan $bulan_nama $tahun_semasa. Sila buat bayaran sebelum akhir bulan.";
        
        $check = $conn->query("SELECT id_notifikasi FROM notifikasi 
                               WHERE id_user='$id_user' 
                               AND jenis='bayaran' 
                               AND DATE(tarikh_hantar) = CURDATE()
                               AND mesej LIKE '%pertengahan%'");
        
        if ($check->num_rows == 0) {
            $conn->query("INSERT INTO notifikasi (id_user, tajuk, mesej, jenis, status) 
                         VALUES ('$id_user', '$tajuk', '$mesej', 'bayaran', 'belum_baca')");
            
            echo "Peringatan pertengahan bulan dihantar kepada: $nama\n";
        }
    }
}

$conn->close();

echo "\n=== Automatic Notification Cron Job Selesai ===\n";
echo "Tarikh: " . date('d/m/Y H:i:s') . "\n";

// Fungsi helper
function getBulanNama($bulan) {
    $bulan_array = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Mac', 4 => 'April',
        5 => 'Mei', 6 => 'Jun', 7 => 'Julai', 8 => 'Ogos',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Disember'
    ];
    return $bulan_array[$bulan] ?? 'Unknown';
}
?>