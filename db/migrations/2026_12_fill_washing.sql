-- Washing Machine Liquid Monitoring (Assembling) 2026 — isi hari yang belum diisi sesuai standar,
-- sama seperti database lokal per 09/12/2026.
--   Hari kosong  : 22, 29, 30 Sep · 1, 2 Des  → Ganti Air 30, Temperatur 60, Gildaon 4, Total Acid 3,5
--   Tanda tangan : Checker = Basuki Rachman (Foreman), Control = Rinaldi (Supervisor) bila masih kosong
--                  (07/09, 18/09, 30/11, 04/12, 05/12, 07/12, 08/12)
-- AMAN: hanya mengisi kolom yang masih kosong; isian yang sudah ada di server tidak ditimpa.
-- Department & user dicari berdasarkan nama, jadi tidak tergantung id di server.
-- Jalankan di phpMyAdmin server: pilih database aplikasi → tab SQL → tempel → Go.
SET NAMES utf8mb4;

SET @dept    = (SELECT id FROM m_department WHERE name = 'Assembling' LIMIT 1);
SET @checker = (SELECT id FROM m_user WHERE name = 'Basuki Rachman' LIMIT 1);
SET @control = (SELECT id FROM m_user WHERE name = 'Rinaldi' LIMIT 1);

-- Header bulanan (dibuat kalau belum ada)
INSERT IGNORE INTO t_washing_header (department_id, month, year) VALUES
  (@dept, 9, 2026), (@dept, 11, 2026), (@dept, 12, 2026);

DROP TEMPORARY TABLE IF EXISTS tmp_wash_fill;
CREATE TEMPORARY TABLE tmp_wash_fill (m TINYINT, d TINYINT);
INSERT INTO tmp_wash_fill VALUES
  (9,7),(9,18),(9,22),(9,29),(9,30),
  (11,30),
  (12,1),(12,2),(12,4),(12,5),(12,7),(12,8);

-- Hari yang belum punya baris sama sekali → baris baru berisi standar
INSERT IGNORE INTO t_washing_detail (header_id, day, ganti_air, temperatur_air, penambahan_gildaon, total_acid, checker_id, control_id)
SELECT h.id, f.d, '30', '60', '4', '3,5', @checker, @control
FROM tmp_wash_fill f
JOIN t_washing_header h ON h.department_id = @dept AND h.year = 2026 AND h.month = f.m;

-- Baris yang sudah ada → hanya kolom yang masih kosong yang diisi
UPDATE t_washing_detail w
JOIN t_washing_header h ON h.id = w.header_id AND h.department_id = @dept AND h.year = 2026
JOIN tmp_wash_fill f ON f.m = h.month AND f.d = w.day
SET w.ganti_air          = COALESCE(NULLIF(TRIM(w.ganti_air), ''), '30'),
    w.temperatur_air     = COALESCE(NULLIF(TRIM(w.temperatur_air), ''), '60'),
    w.penambahan_gildaon = COALESCE(NULLIF(TRIM(w.penambahan_gildaon), ''), '4'),
    w.total_acid         = COALESCE(NULLIF(TRIM(w.total_acid), ''), '3,5'),
    w.checker_id         = COALESCE(w.checker_id, @checker),
    w.control_id         = COALESCE(w.control_id, @control);

DROP TEMPORARY TABLE tmp_wash_fill;

-- Cek hasil: tanggal-tanggal di atas
SELECT h.month, w.day, w.ganti_air, w.temperatur_air, w.penambahan_gildaon, w.total_acid,
       ck.name AS checker, ct.name AS control
FROM t_washing_detail w
JOIN t_washing_header h ON h.id = w.header_id
LEFT JOIN m_user ck ON ck.id = w.checker_id
LEFT JOIN m_user ct ON ct.id = w.control_id
WHERE h.department_id = @dept AND h.year = 2026
  AND ((h.month = 9 AND w.day IN (7,18,22,29,30)) OR (h.month = 11 AND w.day = 30) OR (h.month = 12 AND w.day IN (1,2,4,5,7,8)))
ORDER BY h.month, w.day;

-- Tanggal yang sekarang sudah terisi tidak perlu lagi ada di "Tidak Ada Pengerjaan".
-- (Kalau tabel t_missing_exempt belum ada di server, baris ini error — abaikan saja.)
DELETE FROM t_missing_exempt
WHERE scope = 'washing' AND department_id = @dept
  AND tanggal IN ('2026-09-22','2026-09-29','2026-09-30','2026-12-01','2026-12-02');
