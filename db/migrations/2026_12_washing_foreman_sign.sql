-- Washing Machine Liquid Monitoring: kotak "Diperiksa oleh (Foreman)" di PDF.
-- Kolom Checker harian diisi Foreman, jadi bulan yang sudah ada isian Checker dianggap
-- sudah ditandatangani Foreman: nama = Checker hari terakhir yang diisi, waktu = isian terakhir.
-- Setelah ini bulan tersebut masuk antrean approval Supervisor.
-- Hanya mengisi bulan yang tanda tangan Foreman-nya masih kosong.
-- Jalankan di phpMyAdmin server SETELAH 2026_12_washing_control_supervisor.sql.
SET NAMES utf8mb4;

UPDATE t_washing_header h
JOIN (
    SELECT d.header_id,
           SUBSTRING_INDEX(GROUP_CONCAT(d.checker_id ORDER BY d.day DESC), ',', 1) AS last_checker,
           MAX(d.updated_at) AS last_at
    FROM t_washing_detail d
    WHERE d.checker_id IS NOT NULL
    GROUP BY d.header_id
) x ON x.header_id = h.id
SET h.checker_id = x.last_checker,
    h.checker_at = COALESCE(x.last_at, NOW())
WHERE h.checker_at IS NULL;

-- Cek hasil
SELECT h.year, h.month, u.name AS foreman, h.checker_at, s.name AS supervisor, h.supervisor_at
FROM t_washing_header h
LEFT JOIN m_user u ON u.id = h.checker_id
LEFT JOIN m_user s ON s.id = h.supervisor_id
ORDER BY h.year, h.month;
