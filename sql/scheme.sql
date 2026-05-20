-- ==============================================================================
-- SKEMA PANGKALAN DATA - e-Khairat Masjid Shuhada Felda Bersia
-- Diekstrak terus dari pangkalan data hidup menggunakan mysqldump --no-data
-- dan disahkan silang dengan semua fail PHP dalam projek.
-- Tarikh: 2026-05-18  |  Database: khairat
-- 14 jadual  |  MySQL 9.x / InnoDB / utf8mb4_0900_ai_ci
-- ==============================================================================

-- Urutan penciptaan jadual mesti mengikut susunan ini untuk mengelakkan ralat
-- kekangan kunci asing (foreign key constraint errors).

SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
-- 1. users
--    Jadual induk untuk semua pengguna (admin & ahli).
--    Hampir semua jadual lain merujuk kepada id_user di sini.
-- ============================================================
CREATE TABLE `users` (
  `id_user`         int            NOT NULL AUTO_INCREMENT,
  `nama`            varchar(255)   NOT NULL,
  `no_kp`           varchar(14)    DEFAULT NULL,          -- IC tanpa atau dengan dash
  `emel`            varchar(255)   DEFAULT NULL,
  `kata_laluan`     varchar(255)   NOT NULL,              -- SHA-256 hash
  `role`            enum('admin','ahli') NOT NULL DEFAULT 'ahli',
  `is_ketua_admin`  tinyint(1)     DEFAULT '0',
  `status_keahlian` varchar(50)    NOT NULL DEFAULT 'Belum Aktif',
                                                          -- Nilai: 'Aktif', 'Tidak Aktif', 'Belum Aktif'
  `tarikh_daftar`   timestamp      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `profile_image`   varchar(255)   DEFAULT NULL,
  `nama_waris`      varchar(255)   DEFAULT NULL,
  `no_kp_waris`     varchar(14)    DEFAULT NULL,
  `hubungan_waris`  varchar(100)   DEFAULT NULL,
  `no_tel_waris`    varchar(15)    DEFAULT NULL,
  `created_at`      timestamp      NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_user`),
  KEY `no_kp` (`no_kp`),   -- Bukan UNIQUE kerana admin boleh ada no_kp kosong
  KEY `emel`  (`emel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 2. ahli
--    Butiran tambahan profil ahli (1-to-1 dengan users).
--    id_ahli = id_user (tiada AUTO_INCREMENT tersendiri).
-- ============================================================
CREATE TABLE `ahli` (
  `id_ahli`            int         NOT NULL,
  `alamat`             text,
  `tarikh_lahir`       date        DEFAULT NULL,
  `no_telefon`         varchar(15) DEFAULT NULL,
  `status_perkahwinan` enum('Bujang','Berkahwin','Duda','Janda') DEFAULT 'Bujang',
  `koordinat_rumah`    varchar(50) DEFAULT NULL,
  `gambar_profil`      varchar(255) DEFAULT NULL,
  `tarikh_kemaskini`   timestamp   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_ahli`),
  CONSTRAINT `fk_ahli_users`
    FOREIGN KEY (`id_ahli`) REFERENCES `users` (`id_user`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 3. waris
--    Maklumat waris ahli (1-to-1 dengan users).
-- ============================================================
CREATE TABLE `waris` (
  `id_waris`    int          NOT NULL AUTO_INCREMENT,
  `id_user`     int          NOT NULL,
  `nama_waris`  varchar(100) NOT NULL,
  `no_kp_waris` varchar(20)  NOT NULL,
  `hubungan`    varchar(50)  NOT NULL,
  PRIMARY KEY (`id_waris`),
  UNIQUE KEY `unique_ahli` (`id_user`),
  CONSTRAINT `waris_ibfk_1`
    FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 4. bayaran
--    Rekod bayaran yuran bulanan ahli.
-- ============================================================
CREATE TABLE `bayaran` (
  `id_bayaran`      int            NOT NULL AUTO_INCREMENT,
  `id_ahli`         int            NOT NULL,              -- FK → users.id_user
  `bulan_dipilih`   varchar(50)    DEFAULT NULL,
  `jumlah`          decimal(10,2)  NOT NULL DEFAULT '10.00',
  `bulan`           int            NOT NULL,
  `tahun`           int            NOT NULL,
  `status`          enum('pending','berjaya','gagal') NOT NULL DEFAULT 'pending',
  `tarikh_bayaran`  datetime       NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `kaedah_bayaran`  varchar(50)    DEFAULT NULL,          -- 'online', 'tunai', 'transfer'
  `bank_name`       varchar(100)   DEFAULT NULL,
  `ewallet_type`    varchar(50)    DEFAULT NULL,
  `no_rujukan`      varchar(100)   DEFAULT NULL,
  `tarikh_luput_kod` datetime      DEFAULT NULL,
  `bank_type`       varchar(50)    DEFAULT NULL,
  `payment_code`    varchar(50)    DEFAULT NULL,
  `resit`           varchar(255)   DEFAULT NULL,
  `resit_path`      varchar(255)   DEFAULT NULL,
  `uploaded_at`     datetime       DEFAULT NULL,
  `expiry_date`     datetime       DEFAULT NULL,
  `kod_bayaran`     varchar(50)    DEFAULT NULL,
  PRIMARY KEY (`id_bayaran`),
  KEY `fk_bayaran_ahli` (`id_ahli`),
  CONSTRAINT `fk_bayaran_ahli`
    FOREIGN KEY (`id_ahli`) REFERENCES `users` (`id_user`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 5. pembayaran
--    Rekod yuran pendaftaran ahli baharu (berbeza dengan bayaran bulanan).
-- ============================================================
CREATE TABLE `pembayaran` (
  `id_pembayaran`  int            NOT NULL AUTO_INCREMENT,
  `no_rujukan`     varchar(100)   DEFAULT NULL,
  `id_user`        int            DEFAULT NULL,
  `jumlah`         decimal(10,2)  NOT NULL,
  `tarikh_bayar`   datetime       NOT NULL,
  `kaedah_bayaran` varchar(50)    DEFAULT NULL,
  `status_bayaran` varchar(50)    DEFAULT 'Belum Dibayar',
  `keterangan`     text,
  `jenis_bayaran`  varchar(50)    DEFAULT 'Yuran Pendaftaran',
  `bukti_bayaran`  varchar(255)   DEFAULT NULL,
  `resit_path`     varchar(255)   DEFAULT NULL,
  `tarikh_dibuat`  timestamp      NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_pembayaran`),
  KEY `id_user` (`id_user`),
  CONSTRAINT `pembayaran_ibfk_1`
    FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 6. kematian
--    Laporan kematian ahli atau ahli isi rumah ahli.
-- ============================================================
CREATE TABLE `kematian` (
  `id_kematian`        int          NOT NULL AUTO_INCREMENT,
  `id_ahli`            int          NOT NULL,             -- Ahli yang melaporkan
  `nama_simati`        varchar(255) NOT NULL,
  `no_kp_simati`       varchar(14)  NOT NULL,
  `tarikh_kematian`    date         NOT NULL,
  `tarikh_pengebumian` date         DEFAULT NULL,
  `tempat_kematian`    varchar(255) DEFAULT NULL,
  `punca_kematian`     varchar(255) DEFAULT NULL,
  `nama_hospital`      varchar(255) DEFAULT NULL,
  `nama_pelapor`       varchar(255) NOT NULL,
  `hubungan_pelapor`   varchar(100) DEFAULT NULL,
  `no_telefon_pelapor` varchar(15)  DEFAULT NULL,
  `status_tuntutan`    enum('belum','sedang_proses','selesai') DEFAULT 'belum',
  `dari_tuntutan`      tinyint(1)   DEFAULT '0',          -- 1 = ada tuntutan dikaitkan
  `catatan`            text,
  `hebahkan`           tinyint(1)   DEFAULT '0',          -- 1 = telah diwar-warkan
  `tarikh_hebah`       datetime     DEFAULT NULL,
  `tarikh_laporan`     timestamp    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `dikemaskini_pada`   timestamp    NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_kematian`),
  KEY `fk_kematian_ahli` (`id_ahli`),
  CONSTRAINT `fk_kematian_ahli`
    FOREIGN KEY (`id_ahli`) REFERENCES `users` (`id_user`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 7. berita_terkini
--    Pengumuman kematian yang diwar-warkan kepada semua ahli.
--    Dicipta apabila admin menekan "Hebahkan" pada rekod kematian.
-- ============================================================
CREATE TABLE `berita_terkini` (
  `id_berita`       int          NOT NULL AUTO_INCREMENT,
  `id_kematian`     int          NOT NULL,
  `nama_simati`     varchar(255) NOT NULL,
  `tarikh_kematian` date         NOT NULL,
  `status`          enum('aktif','tidak_aktif') DEFAULT 'aktif',
  `created_at`      timestamp    NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_berita`),
  KEY `idx_id_kematian` (`id_kematian`),
  KEY `idx_status`      (`status`),
  CONSTRAINT `berita_terkini_ibfk_1`
    FOREIGN KEY (`id_kematian`) REFERENCES `kematian` (`id_kematian`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 8. tuntutan
--    Permohonan tuntutan khairat kematian oleh waris ahli.
-- ============================================================
CREATE TABLE `tuntutan` (
  `id_tuntutan`      int            NOT NULL AUTO_INCREMENT,
  `id_user`          int            NOT NULL,             -- Ahli yang membuat tuntutan
  `nama_si_mati`     varchar(255)   NOT NULL,
  `no_kp_si_mati`    varchar(14)    NOT NULL,
  `tarikh_kematian`  date           NOT NULL,
  `nama_waris`       varchar(255)   NOT NULL,
  `no_kp_waris`      varchar(14)    NOT NULL,
  `hubungan`         varchar(100)   DEFAULT NULL,
  `no_telefon_waris` varchar(15)    DEFAULT NULL,
  `surat_kematian`   varchar(255)   DEFAULT NULL,         -- Nama fail surat kematian
  `jumlah_tuntutan`  decimal(10,2)  DEFAULT '3000.00',
  `status`           enum('pending','diluluskan','ditolak') NOT NULL DEFAULT 'pending',
  `catatan`          text,
  `kategori_bantuan` varchar(20)    DEFAULT NULL,         -- 'Kematian Ahli', 'Kematian Tanggungan'
  `sebab_kematian`   varchar(100)   DEFAULT NULL,
  `nama_bank`        varchar(50)    DEFAULT NULL,
  `no_akaun_bank`    varchar(30)    DEFAULT NULL,
  `tarikh_mohon`     timestamp      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `tarikh_proses`    datetime       DEFAULT NULL,
  `diproses_oleh`    int            DEFAULT NULL,         -- FK → users.id_user (admin)
  PRIMARY KEY (`id_tuntutan`),
  KEY `fk_tuntutan_ahli`  (`id_user`),
  KEY `fk_tuntutan_admin` (`diproses_oleh`),
  CONSTRAINT `fk_tuntutan_ahli`
    FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`)
    ON DELETE CASCADE,
  CONSTRAINT `fk_tuntutan_admin`
    FOREIGN KEY (`diproses_oleh`) REFERENCES `users` (`id_user`)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 9. notifikasi
--    Notifikasi dalam sistem kepada ahli atau admin.
-- ============================================================
CREATE TABLE `notifikasi` (
  `id_notifikasi` int          NOT NULL AUTO_INCREMENT,
  `id_user`       int          NOT NULL,
  `tajuk`         varchar(255) NOT NULL,
  `mesej`         text         NOT NULL,
  `jenis`         enum('bayaran','tuntutan','sistem','umum') DEFAULT 'umum',
  `status`        enum('belum_baca','sudah_baca') DEFAULT 'belum_baca',
  `tarikh_hantar` timestamp    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_notifikasi`),
  KEY `fk_notifikasi_user` (`id_user`),
  CONSTRAINT `fk_notifikasi_user`
    FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 10. log_aktiviti
--     Jejak audit semua tindakan pengguna dalam sistem.
-- ============================================================
CREATE TABLE `log_aktiviti` (
  `id_log`     int          NOT NULL AUTO_INCREMENT,
  `id_user`    int          NOT NULL,
  `aktiviti`   varchar(255) NOT NULL,
  `keterangan` text,
  `ip_address` varchar(50)  DEFAULT NULL,
  `tarikh_masa` timestamp   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_log`),
  KEY `fk_log_user` (`id_user`),
  CONSTRAINT `fk_log_user`
    FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 11. rumah_felda
--     Peta lot rumah di Felda Bersia.
--     Koordinat disimpan sebagai DECIMAL (bukan varchar).
-- ============================================================
CREATE TABLE `rumah_felda` (
  `id_rumah`         int              NOT NULL AUTO_INCREMENT,
  `no_rumah`         varchar(10)      NOT NULL,
  `alamat_penuh`     varchar(255)     NOT NULL,
  `latitude`         decimal(10,8)    NOT NULL,
  `longitude`        decimal(11,8)    NOT NULL,
  `status_dihuni`    enum('Ya','Tidak') DEFAULT 'Tidak',
  `id_penghuni`      int              DEFAULT NULL,        -- FK → users.id_user
  `tarikh_kemaskini` timestamp        NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_rumah`),
  UNIQUE KEY `no_rumah`    (`no_rumah`),
  KEY `id_penghuni`        (`id_penghuni`),
  KEY `idx_no_rumah`       (`no_rumah`),
  KEY `idx_status`         (`status_dihuni`),
  CONSTRAINT `rumah_felda_ibfk_1`
    FOREIGN KEY (`id_penghuni`) REFERENCES `users` (`id_user`)
    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 12. system_settings
--     Tetapan konfigurasi sistem (key-value store).
--     Contoh: jumlah_tuntutan, yuran_bulanan, dsb.
-- ============================================================
CREATE TABLE `system_settings` (
  `id`            int          NOT NULL AUTO_INCREMENT,
  `setting_key`   varchar(100) NOT NULL,
  `setting_value` text,
  `created_at`    timestamp    NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    timestamp    NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 13. sms_log
--     Log penghantaran SMS (melalui API luaran).
-- ============================================================
CREATE TABLE `sms_log` (
  `id`           int          NOT NULL AUTO_INCREMENT,
  `phone_number` varchar(20)  DEFAULT NULL,
  `message`      text,
  `http_code`    int          DEFAULT NULL,
  `response`     text,
  `status`       varchar(20)  DEFAULT NULL,
  `created_at`   timestamp    NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


-- ============================================================
-- 14. whatsapp_log
--     Log penghantaran WhatsApp (melalui API luaran).
--     Struktur sama dengan sms_log.
-- ============================================================
CREATE TABLE `whatsapp_log` (
  `id`           int          NOT NULL AUTO_INCREMENT,
  `phone_number` varchar(20)  DEFAULT NULL,
  `message`      text,
  `http_code`    int          DEFAULT NULL,
  `response`     text,
  `status`       varchar(20)  DEFAULT NULL,
  `created_at`   timestamp    NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;


SET FOREIGN_KEY_CHECKS = 1;

-- ==============================================================================
-- NOTA PEPIJAT (BUGS) DITEMUI DALAM KOD PHP
-- Lajur-lajur berikut TIDAK WUJUD dalam pangkalan data tetapi dirujuk dalam kod:
--   1. ahli.email         → dirujuk dalam "Receipt registration.php" baris 36
--                           (sepatutnya users.emel)
--   2. users.no_telefon   → dirujuk dalam get_claim_details.php baris 20
--                           (tiada lajur no_telefon dalam users; no_telefon ada dalam ahli)
-- ==============================================================================