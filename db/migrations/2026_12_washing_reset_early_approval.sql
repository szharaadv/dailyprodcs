-- Washing Machine Liquid Monitoring: approval Supervisor hanya sah kalau bulannya sudah lengkap.
-- Bulan yang masih berjalan (Desember 2026 dan sesudahnya) tidak mungkin lengkap,
-- jadi approval Supervisor yang terlanjur masuk dibatalkan. Supervisor approve lagi
-- setelah semua hari kerja bulan itu terisi.
-- Jalankan di phpMyAdmin server: pilih database aplikasi -> tab SQL -> tempel -> Go.
UPDATE t_washing_header
SET supervisor_id = NULL, supervisor_at = NULL
WHERE supervisor_at IS NOT NULL AND (year * 100 + month) >= 202612;

-- Cek hasil
SELECT h.year, h.month, f.name AS foreman, h.checker_at, s.name AS supervisor, h.supervisor_at
FROM t_washing_header h
LEFT JOIN m_user f ON f.id = h.checker_id
LEFT JOIN m_user s ON s.id = h.supervisor_id
ORDER BY h.year, h.month;
