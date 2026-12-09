-- Checksheet 3S-3T 2026: isi OP (Operator) & PIC yang masih kosong, supaya kotak
-- "Diperiksa oleh" / "Disetujui oleh" di report terisi. Sama dengan database lokal per 09/12/2026.
--   Painting   Jan–Sep : OP  = Tri Prayitno
--   Assembling Agustus : OP  = Yayat
--   Assembling Okt–Des : PIC = Rinaldi (Supervisor)
-- AMAN: hanya mengisi yang masih kosong. User & department dicari berdasarkan nama.
-- Jalankan di phpMyAdmin server: pilih database aplikasi -> tab SQL -> tempel -> Go.
SET NAMES utf8mb4;
SET @painting = (SELECT id FROM m_department WHERE name = 'Painting'   LIMIT 1);
SET @assy     = (SELECT id FROM m_department WHERE name = 'Assembling' LIMIT 1);
SET @tri      = (SELECT id FROM m_user WHERE name = 'Tri Prayitno' LIMIT 1);
SET @yayat    = (SELECT id FROM m_user WHERE name = 'Yayat'        LIMIT 1);
SET @rinaldi  = (SELECT id FROM m_user WHERE name = 'Rinaldi'      LIMIT 1);

UPDATE t_3s3t_header SET operator_id = @tri
WHERE department_id = @painting AND year = 2026 AND month BETWEEN 1 AND 9 AND operator_id IS NULL AND @tri IS NOT NULL;

UPDATE t_3s3t_header SET operator_id = @yayat
WHERE department_id = @assy AND year = 2026 AND month = 8 AND operator_id IS NULL AND @yayat IS NOT NULL;

UPDATE t_3s3t_detail d
JOIN t_3s3t_header h ON h.id = d.header_id
SET d.pic_id = @rinaldi
WHERE h.department_id = @assy AND h.year = 2026 AND h.month BETWEEN 10 AND 12 AND d.pic_id IS NULL AND @rinaldi IS NOT NULL;

-- Cek hasil: semua bulan 2026 harus punya OP dan PIC
SELECT dp.name AS department, h.month, op.name AS operator,
       (SELECT GROUP_CONCAT(DISTINCT u.name) FROM t_3s3t_detail d JOIN m_user u ON u.id = d.pic_id WHERE d.header_id = h.id) AS pic,
       (SELECT COUNT(*) FROM t_3s3t_detail d WHERE d.header_id = h.id AND d.pic_id IS NULL) AS pic_kosong
FROM t_3s3t_header h
JOIN m_department dp ON dp.id = h.department_id
LEFT JOIN m_user op ON op.id = h.operator_id
WHERE h.year = 2026
ORDER BY dp.name, h.month;
