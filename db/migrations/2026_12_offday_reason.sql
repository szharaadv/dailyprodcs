-- Keterangan masuk kerja di hari Sabtu / Minggu (YADIN Calendar).
-- Aturan:
--   * Tanggal merah / libur di YADIN Calendar -> check sheet DIKUNCI.
--   * Sabtu / Minggu biasa -> setiap user yang login wajib mengisi keterangan dulu
--     (Lembur / Ganti hari kerja / View = hanya melihat), sekali per hari. Setelah itu bisa mengisi check sheet.
--   * Sabtu yang ditandai "Working Day" di YADIN Calendar -> hari kerja biasa, tanpa keterangan.
--   * Sabtu / Minggu tetap TIDAK dihitung "terlewat" kalau kosong.
--
-- Aman dijalankan lebih dari sekali (hanya membuat tabel baru, tidak ada data diubah).
-- Jalankan di phpMyAdmin server: KLIK NAMA DATABASE APLIKASI di panel kiri dulu -> tab SQL -> tempel -> Go.

CREATE TABLE IF NOT EXISTS t_offday_reason (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    tanggal     DATE NOT NULL,
    jenis       ENUM('lembur','ganti_hari','view') NOT NULL DEFAULT 'lembur',
    keterangan  VARCHAR(255) NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_offday_user_date (user_id, tanggal),
    KEY idx_offday_date (tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Cek hasil: tabel ada (jumlah baris awal 0)
SELECT COUNT(*) AS jumlah_keterangan FROM t_offday_reason;
