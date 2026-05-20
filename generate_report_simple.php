<?php
session_start();
if (!isset($_SESSION['id']) || $_SESSION['role'] != "admin") {
    header("Location: index.php");
    exit;
}

require_once __DIR__ . '/config.php';

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$report_type = $_POST['report_type'] ?? 'member';
$format = $_POST['format'] ?? 'pdf';

// Function to generate printable HTML report
function generatePrintableReport($title, $content, $format = 'pdf') {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title><?= $title ?></title>
        <style>
            @page {
                size: A4;
                margin: 15mm;
            }
            
            * {
                margin: 0;
                padding: 0;
                box-sizing: border-box;
            }
            
            body {
                font-family: Arial, sans-serif;
                font-size: 11pt;
                line-height: 1.5;
                color: #000;
                padding: 20px;
                position: relative;
            }
            
            /* Watermark background */
            body::before {
                content: '';
                position: fixed;
                top: 50%;
                left: 50%;
                transform: translate(-50%, -50%);
                width: 700px;
                height: 700px;
                background-image: url('assets/images/logo masjid.png');
                background-size: contain;
                background-repeat: no-repeat;
                background-position: center;
                opacity: 0.10;
                z-index: -1;
                filter: blur(2px);
            }
            
            .header {
                text-align: center;
                margin-bottom: 35px;
                border-bottom: 4px double #2c5f2d;
                padding-bottom: 25px;
            }
            
            .header-logo {
                margin-bottom: 15px;
            }
            
            .header-logo img {
                width: 100px;
                height: 100px;
                object-fit: contain;
                border-radius: 50%;
                border: 3px solid #2c5f2d;
                padding: 5px;
                background: white;
            }
            
            .header-organization {
                margin-bottom: 20px;
            }
            
            .header-organization h1 {
                font-size: 22pt;
                color: #2c5f2d;
                margin: 8px 0;
                font-weight: bold;
                letter-spacing: 1px;
                text-transform: uppercase;
            }
            
            .header-organization .subtitle {
                font-size: 13pt;
                color: #1e3a5f;
                margin: 5px 0;
                font-weight: 600;
            }
            
            .header-organization .address {
                font-size: 10pt;
                color: #555;
                margin: 8px 0;
                line-height: 1.6;
            }
            
            .report-title {
                background: linear-gradient(135deg, #2c5f2d, #1e3a5f);
                color: white;
                padding: 15px;
                margin: 25px 0;
                border-radius: 8px;
                font-size: 16pt;
                font-weight: bold;
                text-align: center;
                letter-spacing: 0.5px;
            }
            
            .header .date {
                font-size: 10pt;
                color: #666;
                margin-top: 12px;
                font-style: italic;
            }
            
            .info-box {
                background: #f8f9fa;
                padding: 15px;
                border-radius: 8px;
                margin: 20px 0;
                border-left: 4px solid #2c5f2d;
            }
            
            table {
                width: 100%;
                border-collapse: collapse;
                margin: 25px 0;
            }
            
            th {
                background-color: #2c5f2d;
                color: white;
                padding: 12px 8px;
                text-align: left;
                font-weight: bold;
                font-size: 10pt;
                border: 1px solid #1e4620;
            }
            
            td {
                padding: 10px 8px;
                border: 1px solid #ddd;
                font-size: 9.5pt;
            }
            
            tr:nth-child(even) {
                background-color: #f8f9fa;
            }
            
            tr:hover {
                background-color: #e8f5e9;
            }
            
            .summary {
                margin-top: 30px;
                padding: 20px;
                background-color: #e8f5e9;
                border-left: 5px solid #2c5f2d;
                border-radius: 5px;
            }
            
            .summary strong {
                color: #2c5f2d;
                font-size: 12pt;
            }
            
            .footer {
                margin-top: 50px;
                padding-top: 20px;
                border-top: 3px double #2c5f2d;
                text-align: center;
                font-size: 9pt;
                color: #666;
                line-height: 1.8;
            }
            
            .footer strong {
                color: #2c5f2d;
                font-size: 10pt;
            }
            
            .print-instructions {
                background: #fff3cd;
                border: 2px solid #ffc107;
                padding: 20px;
                margin-bottom: 30px;
                border-radius: 10px;
                text-align: center;
            }
            
            .print-instructions h3 {
                color: #856404;
                margin-bottom: 15px;
            }
            
            .print-instructions p {
                margin: 10px 0;
                color: #856404;
            }
            
            .btn-group {
                margin-top: 20px;
            }
            
            .btn {
                display: inline-block;
                padding: 12px 30px;
                margin: 0 10px;
                border: none;
                border-radius: 8px;
                font-size: 14px;
                font-weight: bold;
                cursor: pointer;
                text-decoration: none;
                transition: all 0.3s;
            }
            
            .btn-print {
                background: #2c5f2d;
                color: white;
            }
            
            .btn-print:hover {
                background: #1e3a5f;
                transform: translateY(-2px);
            }
            
            .btn-close {
                background: #6b7280;
                color: white;
            }
            
            .btn-close:hover {
                background: #4b5563;
            }
            
            @media print {
                .print-instructions,
                .no-print {
                    display: none !important;
                }
                
                body {
                    padding: 0;
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                    color-adjust: exact;
                }
                
                .header {
                    page-break-after: avoid;
                }
                
                .header-logo img {
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                }
                
                .report-title {
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                    color-adjust: exact;
                }
                
                table {
                    page-break-inside: auto;
                }
                
                tr {
                    page-break-inside: avoid;
                    page-break-after: auto;
                }
                
                thead {
                    display: table-header-group;
                }
                
                th {
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                    color-adjust: exact;
                }
            }
        </style>
    </head>
    <body>
        <div class="print-instructions no-print">
            <h3>📄 Arahan Mencetak / Simpan PDF</h3>
            <p><strong>Langkah 1:</strong> Klik butang "Cetak / Simpan PDF" di bawah</p>
            <p><strong>Langkah 2:</strong> Dalam dialog cetak, pilih "Save as PDF" atau "Microsoft Print to PDF"</p>
            <p><strong>Langkah 3:</strong> PENTING: Pastikan pilihan "Background graphics" atau "Print backgrounds" diaktifkan untuk memaparkan logo dan warna</p>
            <p><strong>Langkah 4:</strong> Pilih lokasi untuk menyimpan fail dan klik "Save"</p>
            
            <div class="btn-group">
                <button onclick="window.print()" class="btn btn-print">
                    🖨️ Cetak / Simpan PDF
                </button>
                <button onclick="window.close()" class="btn btn-close">
                    ✖️ Tutup
                </button>
            </div>
        </div>
        
        <div class="header">
            <div class="header-logo">
                <img src="assets/images/logo masjid.png" alt="Logo Masjid Shuhada" onerror="this.style.display='none'">
            </div>
            
            <div class="header-organization">
                <h1>MASJID SHUHADA</h1>
                <div class="subtitle">BADAN KHAIRAT KEMATIAN</div>
                <div class="address">
                    FELDA BERSIA, 33320 GERIK, PERAK
                </div>
            </div>
            
            <div class="date">Tarikh Laporan: <?= date('d/m/Y H:i:s') ?></div>
        </div>
        
        <div class="report-title">
            <?= $title ?>
        </div>
        
        <?= $content ?>
        
        <div class="footer">
            Laporan ini dijana secara automatik oleh Sistem e-Khairat<br>
            <strong>BADAN KHAIRAT KEMATIAN MASJID SHUHADA</strong><br>
            Felda Bersia, 33320 Gerik, Perak<br>
            Dicetak pada: <?= date('d/m/Y H:i:s') ?>
        </div>
        
        <script>
            // Auto-trigger print dialog after page loads (for PDF option)
            var format = '<?php echo $format; ?>';
            if (format === 'pdf') {
                window.onload = function() {
                    // Small delay to ensure page is fully rendered
                    setTimeout(function() {
                        // Don't auto-print, let user click the button
                        // window.print();
                    }, 500);
                }
            }
        </script>
    </body>
    </html>
    <?php
    exit;
}

// Function to generate CSV/Excel
function generateCSV($title, $data, $filename) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($output, ['SISTEM E-KHAIRAT MASJID SHUHADA']);
    fputcsv($output, [$title]);
    fputcsv($output, ['Tarikh: ' . date('d/m/Y H:i:s')]);
    fputcsv($output, []);
    
    foreach ($data as $row) {
        fputcsv($output, $row);
    }
    
    fclose($output);
    exit;
}

// Generate reports based on type
switch ($report_type) {
    case 'member':
        // Member Report
        $status = $_POST['status'] ?? 'all';
        $status_perkahwinan = $_POST['status_perkahwinan'] ?? 'all';
        $fields = $_POST['fields'] ?? ['nama', 'no_kp', 'alamat', 'no_telefon'];
        
        $sql = "SELECT u.*, a.* FROM users u 
                LEFT JOIN ahli a ON u.id_user = a.id_ahli 
                WHERE u.role='ahli'";
        
        if ($status != 'all') {
            $sql .= " AND u.status_keahlian='" . $conn->real_escape_string($status) . "'";
        }
        if ($status_perkahwinan != 'all') {
            $sql .= " AND a.status_perkahwinan='" . $conn->real_escape_string($status_perkahwinan) . "'";
        }
        
        $sql .= " ORDER BY u.nama";
        $result = $conn->query($sql);
        
        if ($result->num_rows == 0) {
            echo "<html><body style='font-family: Arial; padding: 50px; text-align: center;'>";
            echo "<h2>Tiada Data</h2>";
            echo "<p>Tiada rekod ahli dijumpai berdasarkan kriteria yang dipilih.</p>";
            echo "<button onclick='window.close()' style='padding: 10px 20px; background: #2c5f2d; color: white; border: none; border-radius: 5px; cursor: pointer;'>Tutup</button>";
            echo "</body></html>";
            exit;
        }
        
        if ($format == 'pdf') {
            $filterInfo = '<div class="info-box">';
            $filterInfo .= '<strong>Kriteria Laporan:</strong><br>';
            $filterInfo .= 'Status Keahlian: ' . ($status == 'all' ? 'Semua' : $status) . '<br>';
            $filterInfo .= 'Status Perkahwinan: ' . ($status_perkahwinan == 'all' ? 'Semua' : $status_perkahwinan);
            $filterInfo .= '</div>';
            
            $content = $filterInfo;
            $content .= '<table>';
            $content .= '<thead><tr>';
            $content .= '<th style="width: 5%;">BIL</th>';
            if (in_array('nama', $fields)) $content .= '<th style="width: 25%;">NAMA</th>';
            if (in_array('no_kp', $fields)) $content .= '<th style="width: 15%;">NO. K/P</th>';
            if (in_array('alamat', $fields)) $content .= '<th style="width: 30%;">ALAMAT</th>';
            if (in_array('no_telefon', $fields)) $content .= '<th style="width: 15%;">NO. TELEFON</th>';
            if (in_array('waris', $fields)) $content .= '<th style="width: 20%;">MAKLUMAT WARIS</th>';
            $content .= '</tr></thead><tbody>';
            
            $bil = 1;
            while ($row = $result->fetch_assoc()) {
                $content .= '<tr>';
                $content .= '<td style="text-align: center;">' . $bil++ . '</td>';
                if (in_array('nama', $fields)) $content .= '<td>' . htmlspecialchars($row['nama'] ?? '-') . '</td>';
                if (in_array('no_kp', $fields)) $content .= '<td>' . htmlspecialchars($row['no_kp'] ?? '-') . '</td>';
                if (in_array('alamat', $fields)) $content .= '<td>' . htmlspecialchars($row['alamat'] ?? '-') . '</td>';
                if (in_array('no_telefon', $fields)) $content .= '<td>' . htmlspecialchars($row['no_telefon'] ?? '-') . '</td>';
                if (in_array('waris', $fields)) {
                    $waris = $row['nama_waris'] ? htmlspecialchars($row['nama_waris']) . ' (' . htmlspecialchars($row['hubungan_waris'] ?? '-') . ')' : '-';
                    $content .= '<td>' . $waris . '</td>';
                }
                $content .= '</tr>';
            }
            
            $content .= '</tbody></table>';
            $content .= '<div class="summary"><strong>Jumlah Keseluruhan: ' . ($bil - 1) . ' ahli</strong></div>';
            
            generatePrintableReport('LAPORAN MAKLUMAT AHLI', $content, $format);
        } else {
            $data = [];
            $header = ['BIL'];
            if (in_array('nama', $fields)) $header[] = 'NAMA';
            if (in_array('no_kp', $fields)) $header[] = 'NO. K/P';
            if (in_array('alamat', $fields)) $header[] = 'ALAMAT';
            if (in_array('no_telefon', $fields)) $header[] = 'NO. TELEFON';
            if (in_array('waris', $fields)) $header[] = 'MAKLUMAT WARIS';
            $data[] = $header;
            
            $bil = 1;
            $result->data_seek(0);
            while ($row = $result->fetch_assoc()) {
                $rowData = [$bil++];
                if (in_array('nama', $fields)) $rowData[] = $row['nama'] ?? '-';
                if (in_array('no_kp', $fields)) $rowData[] = $row['no_kp'] ?? '-';
                if (in_array('alamat', $fields)) $rowData[] = $row['alamat'] ?? '-';
                if (in_array('no_telefon', $fields)) $rowData[] = $row['no_telefon'] ?? '-';
                if (in_array('waris', $fields)) {
                    $waris = $row['nama_waris'] ? $row['nama_waris'] . ' (' . ($row['hubungan_waris'] ?? '-') . ')' : '-';
                    $rowData[] = $waris;
                }
                $data[] = $rowData;
            }
            
            $data[] = [];
            $data[] = ['JUMLAH KESELURUHAN:', ($bil - 1) . ' ahli'];
            
            generateCSV('LAPORAN MAKLUMAT AHLI', $data, 'Laporan_Ahli_' . date('Ymd') . '.csv');
        }
        break;
        
    case 'payment':
        // Payment Report
        $date_from = $_POST['date_from'] ?? date('Y-m-01');
        $date_to = $_POST['date_to'] ?? date('Y-m-d');
        $payment_status = $_POST['payment_status'] ?? 'all';
        $payment_method = $_POST['payment_method'] ?? 'all';
        
        $sql = "SELECT b.*, u.nama, u.no_kp 
                FROM bayaran b 
                JOIN users u ON b.id_ahli = u.id_user 
                WHERE DATE(b.tarikh_bayaran) BETWEEN '" . $conn->real_escape_string($date_from) . "' 
                AND '" . $conn->real_escape_string($date_to) . "'";
        
        if ($payment_status != 'all') {
            $sql .= " AND b.status='" . $conn->real_escape_string($payment_status) . "'";
        }
        if ($payment_method != 'all') {
            $sql .= " AND b.kaedah_bayaran='" . $conn->real_escape_string($payment_method) . "'";
        }
        
        $sql .= " ORDER BY b.tarikh_bayaran DESC";
        $result = $conn->query($sql);
        
        $total_kutipan = 0;
        $total_records = 0;
        
        if ($format == 'pdf') {
            $filterInfo = '<div class="info-box">';
            $filterInfo .= '<strong>Tempoh Laporan:</strong> ' . date('d/m/Y', strtotime($date_from)) . ' hingga ' . date('d/m/Y', strtotime($date_to)) . '<br>';
            $filterInfo .= '<strong>Status:</strong> ' . ($payment_status == 'all' ? 'Semua' : ucfirst($payment_status)) . '<br>';
            $filterInfo .= '<strong>Kaedah:</strong> ' . ($payment_method == 'all' ? 'Semua' : $payment_method);
            $filterInfo .= '</div>';
            
            $content = $filterInfo;
            $content .= '<table>';
            $content .= '<thead><tr>';
            $content .= '<th style="width: 5%;">BIL</th><th style="width: 12%;">TARIKH</th><th style="width: 28%;">NAMA AHLI</th><th style="width: 15%;">BULAN</th><th style="width: 12%;">JUMLAH (RM)</th><th style="width: 15%;">KAEDAH</th><th style="width: 13%;">STATUS</th>';
            $content .= '</tr></thead><tbody>';
            
            $bil = 1;
            while ($row = $result->fetch_assoc()) {
                $content .= '<tr>';
                $content .= '<td style="text-align: center;">' . $bil++ . '</td>';
                $content .= '<td>' . date('d/m/Y', strtotime($row['tarikh_bayaran'])) . '</td>';
                $content .= '<td>' . htmlspecialchars($row['nama'] ?? '-') . '</td>';
                $content .= '<td>' . htmlspecialchars($row['bulan_dipilih'] ?? '-') . '</td>';
                $content .= '<td style="text-align: right;">' . number_format($row['jumlah'], 2) . '</td>';
                $content .= '<td>' . htmlspecialchars($row['kaedah_bayaran'] ?? '-') . '</td>';
                $content .= '<td style="text-align: center;">' . strtoupper($row['status']) . '</td>';
                $content .= '</tr>';
                
                if ($row['status'] == 'berjaya') {
                    $total_kutipan += $row['jumlah'];
                }
                $total_records++;
            }
            
            $content .= '</tbody></table>';
            $content .= '<div class="summary">';
            $content .= '<strong>Jumlah Transaksi:</strong> ' . $total_records . ' transaksi<br>';
            $content .= '<strong>Jumlah Kutipan Berjaya:</strong> RM ' . number_format($total_kutipan, 2);
            $content .= '</div>';
            
            generatePrintableReport('LAPORAN KUTIPAN BAYARAN', $content, $format);
        } else {
            $data = [];
            $data[] = ['TEMPOH:', date('d/m/Y', strtotime($date_from)) . ' hingga ' . date('d/m/Y', strtotime($date_to))];
            $data[] = [];
            $data[] = ['BIL', 'TARIKH', 'NAMA AHLI', 'BULAN', 'JUMLAH (RM)', 'KAEDAH', 'STATUS'];
            
            $bil = 1;
            $result->data_seek(0);
            while ($row = $result->fetch_assoc()) {
                $data[] = [
                    $bil++,
                    date('d/m/Y', strtotime($row['tarikh_bayaran'])),
                    $row['nama'] ?? '-',
                    $row['bulan_dipilih'] ?? '-',
                    number_format($row['jumlah'], 2),
                    $row['kaedah_bayaran'] ?? '-',
                    strtoupper($row['status'] ?? '-')
                ];
                
                if ($row['status'] == 'berjaya') {
                    $total_kutipan += $row['jumlah'];
                }
                $total_records++;
            }
            
            $data[] = [];
            $data[] = ['JUMLAH TRANSAKSI:', $total_records . ' transaksi'];
            $data[] = ['JUMLAH KUTIPAN BERJAYA:', 'RM ' . number_format($total_kutipan, 2)];
            
            generateCSV('LAPORAN KUTIPAN', $data, 'Laporan_Kutipan_' . date('Ymd') . '.csv');
        }
        break;
        
    case 'block':
        // Block Report - LENGKAP
        $block = $_POST['block'] ?? 'all';
        $peringkat = $_POST['peringkat'] ?? 'all';
        $status = $_POST['status'] ?? 'all';
        
        $sql = "SELECT u.*, a.alamat 
                FROM users u 
                LEFT JOIN ahli a ON u.id_user = a.id_ahli 
                WHERE u.role='ahli'";
        
        if ($block != 'all') {
            $sql .= " AND a.alamat LIKE '%BLOCK " . $conn->real_escape_string($block) . "%'";
        }
        if ($peringkat != 'all') {
            $sql .= " AND a.alamat LIKE '%PERINGKAT " . $conn->real_escape_string($peringkat) . "%'";
        }
        if ($status != 'all') {
            $sql .= " AND u.status_keahlian='" . $conn->real_escape_string($status) . "'";
        }
        
        $sql .= " ORDER BY a.alamat, u.nama";
        $result = $conn->query($sql);
        
        if ($format == 'pdf') {
            $filterInfo = '<div class="info-box">';
            $filterInfo .= '<strong>Kriteria:</strong><br>';
            $filterInfo .= 'Blok: ' . ($block == 'all' ? 'Semua' : 'Blok ' . $block) . '<br>';
            $filterInfo .= 'Peringkat: ' . ($peringkat == 'all' ? 'Semua' : 'Peringkat ' . $peringkat) . '<br>';
            $filterInfo .= 'Status: ' . ($status == 'all' ? 'Semua' : $status);
            $filterInfo .= '</div>';
            
            $content = $filterInfo;
            $content .= '<table>';
            $content .= '<thead><tr>';
            $content .= '<th style="width: 5%;">BIL</th><th style="width: 30%;">NAMA</th><th style="width: 15%;">NO. K/P</th><th style="width: 35%;">ALAMAT</th><th style="width: 15%;">STATUS</th>';
            $content .= '</tr></thead><tbody>';
            
            $bil = 1;
            while ($row = $result->fetch_assoc()) {
                $content .= '<tr>';
                $content .= '<td style="text-align: center;">' . $bil++ . '</td>';
                $content .= '<td>' . htmlspecialchars($row['nama'] ?? '-') . '</td>';
                $content .= '<td>' . htmlspecialchars($row['no_kp'] ?? '-') . '</td>';
                $content .= '<td>' . htmlspecialchars($row['alamat'] ?? '-') . '</td>';
                $content .= '<td style="text-align: center;">' . $row['status_keahlian'] . '</td>';
                $content .= '</tr>';
            }
            
            $content .= '</tbody></table>';
            $content .= '<div class="summary"><strong>Jumlah Ahli:</strong> ' . ($bil - 1) . ' ahli</div>';
            
            generatePrintableReport('LAPORAN MENGIKUT BLOK', $content, $format);
        } else {
            $data = [];
            $data[] = ['BIL', 'NAMA', 'NO. K/P', 'ALAMAT', 'STATUS'];
            
            $bil = 1;
            while ($row = $result->fetch_assoc()) {
                $data[] = [
                    $bil++,
                    $row['nama'] ?? '-',
                    $row['no_kp'] ?? '-',
                    $row['alamat'] ?? '-',
                    $row['status_keahlian'] ?? '-'
                ];
            }
            
            $data[] = [];
            $data[] = ['JUMLAH AHLI:', ($bil - 1)];
            
            generateCSV('LAPORAN BLOK', $data, 'Laporan_Blok_' . date('Ymd') . '.csv');
        }
        break;
        
    case 'claim':
        // Claim Report - FIXED: id_user instead of id_ahli
        $date_from = $_POST['date_from'] ?? date('Y-m-01');
        $date_to = $_POST['date_to'] ?? date('Y-m-d');
        $claim_status = $_POST['claim_status'] ?? 'all';
        
        $sql = "SELECT t.*, u.nama as nama_ahli 
                FROM tuntutan t 
                JOIN users u ON t.id_user = u.id_user 
                WHERE DATE(t.tarikh_mohon) BETWEEN '" . $conn->real_escape_string($date_from) . "' 
                AND '" . $conn->real_escape_string($date_to) . "'";
        
        if ($claim_status != 'all') {
            $sql .= " AND t.status='" . $conn->real_escape_string($claim_status) . "'";
        }
        
        $sql .= " ORDER BY t.tarikh_mohon DESC";
        $result = $conn->query($sql);
        
        if ($format == 'pdf') {
            $filterInfo = '<div class="info-box">';
            $filterInfo .= '<strong>Tempoh:</strong> ' . date('d/m/Y', strtotime($date_from)) . ' hingga ' . date('d/m/Y', strtotime($date_to));
            $filterInfo .= '</div>';
            
            $content = $filterInfo;
            $content .= '<table>';
            $content .= '<thead><tr>';
            $content .= '<th style="width: 5%;">BIL</th><th style="width: 12%;">TARIKH</th><th style="width: 23%;">AHLI</th><th style="width: 23%;">SI MATI</th><th style="width: 20%;">WARIS</th><th style="width: 12%;">JUMLAH</th><th style="width: 10%;">STATUS</th>';
            $content .= '</tr></thead><tbody>';
            
            $bil = 1;
            $total_tuntutan = 0;
            while ($row = $result->fetch_assoc()) {
                $content .= '<tr>';
                $content .= '<td style="text-align: center;">' . $bil++ . '</td>';
                $content .= '<td>' . date('d/m/Y', strtotime($row['tarikh_mohon'])) . '</td>';
                $content .= '<td>' . htmlspecialchars($row['nama_ahli'] ?? '-') . '</td>';
                $content .= '<td>' . htmlspecialchars($row['nama_si_mati'] ?? '-') . '</td>';
                $content .= '<td>' . htmlspecialchars($row['nama_waris'] ?? '-') . '</td>';
                $content .= '<td style="text-align: right;">RM' . number_format($row['jumlah_tuntutan'], 2) . '</td>';
                $content .= '<td style="text-align: center;">' . strtoupper($row['status']) . '</td>';
                $content .= '</tr>';
                
                if ($row['status'] == 'diluluskan') {
                    $total_tuntutan += $row['jumlah_tuntutan'];
                }
            }
            
            $content .= '</tbody></table>';
            $content .= '<div class="summary"><strong>Jumlah Tuntutan Diluluskan:</strong> RM ' . number_format($total_tuntutan, 2) . '</div>';
            
            generatePrintableReport('LAPORAN TUNTUTAN', $content, $format);
        } else {
            $data = [];
            $data[] = ['BIL', 'TARIKH', 'AHLI', 'SI MATI', 'WARIS', 'JUMLAH (RM)', 'STATUS'];
            
            $bil = 1;
            $total_tuntutan = 0;
            while ($row = $result->fetch_assoc()) {
                $data[] = [
                    $bil++,
                    date('d/m/Y', strtotime($row['tarikh_mohon'])),
                    $row['nama_ahli'] ?? '-',
                    $row['nama_si_mati'] ?? '-',
                    $row['nama_waris'] ?? '-',
                    number_format($row['jumlah_tuntutan'], 2),
                    strtoupper($row['status'] ?? '-')
                ];
                
                if ($row['status'] == 'diluluskan') {
                    $total_tuntutan += $row['jumlah_tuntutan'];
                }
            }
            
            $data[] = [];
            $data[] = ['JUMLAH TUNTUTAN DILULUSKAN:', 'RM ' . number_format($total_tuntutan, 2)];
            
            generateCSV('LAPORAN TUNTUTAN', $data, 'Laporan_Tuntutan_' . date('Ymd') . '.csv');
        }
        break;
        
    case 'death':
        // Death Report - LENGKAP
        $date_from = $_POST['date_from'] ?? date('Y-m-01');
        $date_to = $_POST['date_to'] ?? date('Y-m-d');
        $death_status = $_POST['death_status'] ?? 'all';
        
        $sql = "SELECT k.*, u.nama as nama_ahli 
                FROM kematian k 
                JOIN users u ON k.id_ahli = u.id_user 
                WHERE DATE(k.tarikh_kematian) BETWEEN '" . $conn->real_escape_string($date_from) . "' 
                AND '" . $conn->real_escape_string($date_to) . "'";
        
        if ($death_status != 'all') {
            $sql .= " AND k.status_tuntutan='" . $conn->real_escape_string($death_status) . "'";
        }
        
        $sql .= " ORDER BY k.tarikh_kematian DESC";
        $result = $conn->query($sql);
        
        if ($format == 'pdf') {
            $filterInfo = '<div class="info-box">';
            $filterInfo .= '<strong>Tempoh:</strong> ' . date('d/m/Y', strtotime($date_from)) . ' hingga ' . date('d/m/Y', strtotime($date_to)) . '<br>';
            $filterInfo .= '<strong>Status:</strong> ' . ($death_status == 'all' ? 'Semua' : ucfirst(str_replace('_', ' ', $death_status)));
            $filterInfo .= '</div>';
            
            $content = $filterInfo;
            $content .= '<table>';
            $content .= '<thead><tr>';
            $content .= '<th style="width: 5%;">BIL</th><th style="width: 12%;">TARIKH</th><th style="width: 25%;">NAMA SI MATI</th><th style="width: 15%;">NO. K/P</th><th style="width: 20%;">AHLI</th><th style="width: 15%;">PELAPOR</th><th style="width: 13%;">STATUS</th>';
            $content .= '</tr></thead><tbody>';
            
            $bil = 1;
            while ($row = $result->fetch_assoc()) {
                $content .= '<tr>';
                $content .= '<td style="text-align: center;">' . $bil++ . '</td>';
                $content .= '<td>' . date('d/m/Y', strtotime($row['tarikh_kematian'])) . '</td>';
                $content .= '<td>' . htmlspecialchars($row['nama_simati'] ?? '-') . '</td>';
                $content .= '<td>' . htmlspecialchars($row['no_kp_simati'] ?? '-') . '</td>';
                $content .= '<td>' . htmlspecialchars($row['nama_ahli'] ?? '-') . '</td>';
                $content .= '<td>' . htmlspecialchars($row['nama_pelapor'] ?? '-') . '</td>';
                $content .= '<td style="text-align: center;">' . strtoupper(str_replace('_', ' ', $row['status_tuntutan'])) . '</td>';
                $content .= '</tr>';
            }
            
            $content .= '</tbody></table>';
            $content .= '<div class="summary"><strong>Jumlah Kematian:</strong> ' . ($bil - 1) . ' kes</div>';
            
            generatePrintableReport('LAPORAN KEMATIAN', $content, $format);
        } else {
            $data = [];
            $data[] = ['BIL', 'TARIKH', 'NAMA SI MATI', 'NO. K/P', 'AHLI', 'PELAPOR', 'STATUS'];
            
            $bil = 1;
            while ($row = $result->fetch_assoc()) {
                $data[] = [
                    $bil++,
                    date('d/m/Y', strtotime($row['tarikh_kematian'])),
                    $row['nama_simati'] ?? '-',
                    $row['no_kp_simati'] ?? '-',
                    $row['nama_ahli'] ?? '-',
                    $row['nama_pelapor'] ?? '-',
                    strtoupper(str_replace('_', ' ', $row['status_tuntutan'] ?? '-'))
                ];
            }
            
            $data[] = [];
            $data[] = ['JUMLAH KEMATIAN:', ($bil - 1) . ' kes'];
            
            generateCSV('LAPORAN KEMATIAN', $data, 'Laporan_Kematian_' . date('Ymd') . '.csv');
        }
        break;
        
    case 'comprehensive':
        // Comprehensive Report - WITH MULTIPLE MONTHS SUPPORT
        $selected_months = $_POST['months'] ?? []; // Array of selected months
        $year = $_POST['year'] ?? date('Y');
        $sections = $_POST['sections'] ?? ['members', 'payments', 'claims', 'deaths', 'statistics'];
        
        // Jika tiada bulan dipilih, guna bulan semasa
        if (empty($selected_months)) {
            $selected_months = [date('m')];
        }
        
        // Convert months array to comma-separated string for SQL IN clause
        $months_str = implode(',', array_map('intval', $selected_months));
        
        // Generate month names for display
        $month_names = [];
        foreach ($selected_months as $m) {
            $month_names[] = date('F', mktime(0,0,0,$m,1));
        }
        
        $content = '<div class="info-box">';
        if (count($selected_months) == 12) {
            // Semua bulan dipilih
            $content .= '<strong>Tempoh Laporan:</strong> Keseluruhan Tahun ' . $year . ' (Semua Bulan)';
        } else if (count($selected_months) == 1) {
            // Satu bulan sahaja
            $content .= '<strong>Tempoh Laporan:</strong> ' . $month_names[0] . ' ' . $year;
        } else {
            // Beberapa bulan dipilih
            $content .= '<strong>Tempoh Laporan:</strong> ' . implode(', ', $month_names) . ' ' . $year;
            $content .= '<br><strong>Jumlah Bulan:</strong> ' . count($selected_months) . ' bulan';
        }
        $content .= '</div>';
        
        // Build WHERE clause for multiple months
        $month_condition = "MONTH(tarikh_bayaran) IN ($months_str) AND YEAR(tarikh_bayaran)=$year";
        $month_condition_claim = "MONTH(tarikh_mohon) IN ($months_str) AND YEAR(tarikh_mohon)=$year";
        $month_condition_death = "MONTH(tarikh_kematian) IN ($months_str) AND YEAR(tarikh_kematian)=$year";
        
        // SECTION 1: STATISTICS
        if (in_array('statistics', $sections)) {
            $content .= '<h2 style="color: #2c5f2d; margin: 30px 0 15px 0; border-bottom: 2px solid #2c5f2d; padding-bottom: 10px;">STATISTIK KESELURUHAN</h2>';
            
            $total_ahli = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli'")->fetch_assoc()['total'];
            $ahli_aktif = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND status_keahlian='Aktif'")->fetch_assoc()['total'];
            $kutipan_tempoh = $conn->query("SELECT SUM(jumlah) as total FROM bayaran WHERE $month_condition AND status='berjaya'")->fetch_assoc()['total'] ?? 0;
            $tuntutan_tempoh = $conn->query("SELECT COUNT(*) as total FROM tuntutan WHERE $month_condition_claim")->fetch_assoc()['total'];
            $kematian_tempoh = $conn->query("SELECT COUNT(*) as total FROM kematian WHERE $month_condition_death")->fetch_assoc()['total'];
            
            $content .= '<table style="width: 100%; margin: 15px 0;">';
            $content .= '<tr><td style="width: 50%; padding: 10px; background: #f8f9fa;"><strong>Jumlah Ahli:</strong></td><td style="padding: 10px;">' . $total_ahli . ' ahli</td></tr>';
            $content .= '<tr><td style="padding: 10px; background: #f8f9fa;"><strong>Ahli Aktif:</strong></td><td style="padding: 10px;">' . $ahli_aktif . ' ahli</td></tr>';
            
            if (count($selected_months) == 12) {
                // Semua bulan
                $content .= '<tr><td style="padding: 10px; background: #f8f9fa;"><strong>Kutipan Tahun ' . $year . ':</strong></td><td style="padding: 10px;">RM ' . number_format($kutipan_tempoh, 2) . '</td></tr>';
                $content .= '<tr><td style="padding: 10px; background: #f8f9fa;"><strong>Tuntutan Tahun ' . $year . ':</strong></td><td style="padding: 10px;">' . $tuntutan_tempoh . ' tuntutan</td></tr>';
                $content .= '<tr><td style="padding: 10px; background: #f8f9fa;"><strong>Kematian Tahun ' . $year . ':</strong></td><td style="padding: 10px;">' . $kematian_tempoh . ' kes</td></tr>';
            } else if (count($selected_months) == 1) {
                // Satu bulan
                $content .= '<tr><td style="padding: 10px; background: #f8f9fa;"><strong>Kutipan Bulan Ini:</strong></td><td style="padding: 10px;">RM ' . number_format($kutipan_tempoh, 2) . '</td></tr>';
                $content .= '<tr><td style="padding: 10px; background: #f8f9fa;"><strong>Tuntutan Bulan Ini:</strong></td><td style="padding: 10px;">' . $tuntutan_tempoh . ' tuntutan</td></tr>';
                $content .= '<tr><td style="padding: 10px; background: #f8f9fa;"><strong>Kematian Bulan Ini:</strong></td><td style="padding: 10px;">' . $kematian_tempoh . ' kes</td></tr>';
            } else {
                // Beberapa bulan
                $content .= '<tr><td style="padding: 10px; background: #f8f9fa;"><strong>Kutipan Tempoh Dipilih:</strong></td><td style="padding: 10px;">RM ' . number_format($kutipan_tempoh, 2) . '</td></tr>';
                $content .= '<tr><td style="padding: 10px; background: #f8f9fa;"><strong>Tuntutan Tempoh Dipilih:</strong></td><td style="padding: 10px;">' . $tuntutan_tempoh . ' tuntutan</td></tr>';
                $content .= '<tr><td style="padding: 10px; background: #f8f9fa;"><strong>Kematian Tempoh Dipilih:</strong></td><td style="padding: 10px;">' . $kematian_tempoh . ' kes</td></tr>';
            }
            $content .= '</table>';
        }
        
        // SECTION 2: MEMBERS
        if (in_array('members', $sections)) {
            $content .= '<h2 style="color: #2c5f2d; margin: 30px 0 15px 0; border-bottom: 2px solid #2c5f2d; padding-bottom: 10px;">RINGKASAN AHLI</h2>';
            
            $aktif = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND status_keahlian='Aktif'")->fetch_assoc()['total'];
            $tidak_aktif = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND status_keahlian='Tidak Aktif'")->fetch_assoc()['total'];
            $belum_aktif = $conn->query("SELECT COUNT(*) as total FROM users WHERE role='ahli' AND status_keahlian='Belum Aktif'")->fetch_assoc()['total'];
            
            $content .= '<table style="width: 50%; margin: 15px 0;">';
            $content .= '<thead><tr><th>STATUS</th><th>BILANGAN</th></tr></thead>';
            $content .= '<tbody>';
            $content .= '<tr><td>Aktif</td><td style="text-align: center;">' . $aktif . '</td></tr>';
            $content .= '<tr><td>Tidak Aktif</td><td style="text-align: center;">' . $tidak_aktif . '</td></tr>';
            $content .= '<tr><td>Belum Aktif</td><td style="text-align: center;">' . $belum_aktif . '</td></tr>';
            $content .= '</tbody></table>';
        }
        
        // SECTION 3: PAYMENTS
        if (in_array('payments', $sections)) {
            $content .= '<h2 style="color: #2c5f2d; margin: 30px 0 15px 0; border-bottom: 2px solid #2c5f2d; padding-bottom: 10px;">RINGKASAN KUTIPAN</h2>';
            
            $payments = $conn->query("SELECT kaedah_bayaran, COUNT(*) as bilangan, SUM(jumlah) as total FROM bayaran WHERE $month_condition AND status='berjaya' GROUP BY kaedah_bayaran");
            
            $content .= '<table style="width: 60%; margin: 15px 0;">';
            $content .= '<thead><tr><th>KAEDAH</th><th>BILANGAN</th><th>JUMLAH (RM)</th></tr></thead>';
            $content .= '<tbody>';
            
            $grand_total = 0;
            while ($row = $payments->fetch_assoc()) {
                $content .= '<tr>';
                $content .= '<td>' . htmlspecialchars($row['kaedah_bayaran'] ?? '-') . '</td>';
                $content .= '<td style="text-align: center;">' . $row['bilangan'] . '</td>';
                $content .= '<td style="text-align: right;">' . number_format($row['total'], 2) . '</td>';
                $content .= '</tr>';
                $grand_total += $row['total'];
            }
            
            $content .= '<tr style="background: #e8f5e9; font-weight: bold;">';
            $content .= '<td>JUMLAH</td><td></td><td style="text-align: right;">' . number_format($grand_total, 2) . '</td>';
            $content .= '</tr>';
            $content .= '</tbody></table>';
        }
        
        // SECTION 4: CLAIMS
        if (in_array('claims', $sections)) {
            $content .= '<h2 style="color: #2c5f2d; margin: 30px 0 15px 0; border-bottom: 2px solid #2c5f2d; padding-bottom: 10px;">RINGKASAN TUNTUTAN</h2>';
            
            $pending = $conn->query("SELECT COUNT(*) as total FROM tuntutan WHERE $month_condition_claim AND status='pending'")->fetch_assoc()['total'];
            $diluluskan = $conn->query("SELECT COUNT(*) as total, SUM(jumlah_tuntutan) as jumlah FROM tuntutan WHERE $month_condition_claim AND status='diluluskan'")->fetch_assoc();
            $ditolak = $conn->query("SELECT COUNT(*) as total FROM tuntutan WHERE $month_condition_claim AND status='ditolak'")->fetch_assoc()['total'];
            
            $content .= '<table style="width: 60%; margin: 15px 0;">';
            $content .= '<thead><tr><th>STATUS</th><th>BILANGAN</th><th>JUMLAH (RM)</th></tr></thead>';
            $content .= '<tbody>';
            $content .= '<tr><td>Menunggu</td><td style="text-align: center;">' . $pending . '</td><td>-</td></tr>';
            $content .= '<tr><td>Diluluskan</td><td style="text-align: center;">' . $diluluskan['total'] . '</td><td style="text-align: right;">' . number_format($diluluskan['jumlah'] ?? 0, 2) . '</td></tr>';
            $content .= '<tr><td>Ditolak</td><td style="text-align: center;">' . $ditolak . '</td><td>-</td></tr>';
            $content .= '</tbody></table>';
        }
        
        // SECTION 5: DEATHS
        if (in_array('deaths', $sections)) {
            $content .= '<h2 style="color: #2c5f2d; margin: 30px 0 15px 0; border-bottom: 2px solid #2c5f2d; padding-bottom: 10px;">RINGKASAN KEMATIAN</h2>';
            
            $belum = $conn->query("SELECT COUNT(*) as total FROM kematian WHERE $month_condition_death AND status_tuntutan='belum'")->fetch_assoc()['total'];
            $sedang = $conn->query("SELECT COUNT(*) as total FROM kematian WHERE $month_condition_death AND status_tuntutan='sedang_proses'")->fetch_assoc()['total'];
            $selesai = $conn->query("SELECT COUNT(*) as total FROM kematian WHERE $month_condition_death AND status_tuntutan='selesai'")->fetch_assoc()['total'];
            
            $content .= '<table style="width: 50%; margin: 15px 0;">';
            $content .= '<thead><tr><th>STATUS</th><th>BILANGAN</th></tr></thead>';
            $content .= '<tbody>';
            $content .= '<tr><td>Belum</td><td style="text-align: center;">' . $belum . '</td></tr>';
            $content .= '<tr><td>Sedang Proses</td><td style="text-align: center;">' . $sedang . '</td></tr>';
            $content .= '<tr><td>Selesai</td><td style="text-align: center;">' . $selesai . '</td></tr>';
            $content .= '</tbody></table>';
        }
        
        // Generate report title based on months selection
        if (count($selected_months) == 12) {
            $report_title = 'LAPORAN KESELURUHAN - TAHUN ' . strtoupper($year) . ' (SEMUA BULAN)';
        } else if (count($selected_months) == 1) {
            $report_title = 'LAPORAN KESELURUHAN - ' . strtoupper($month_names[0]) . ' ' . $year;
        } else {
            // Multiple months selected
            $months_display = implode(', ', array_map('strtoupper', $month_names));
            $report_title = 'LAPORAN KESELURUHAN - ' . $months_display . ' ' . $year;
        }
        
        generatePrintableReport($report_title, $content, $format);
        break;
        
    default:
        header("Location: reports.php");
        exit;
}

$conn->close();
?>