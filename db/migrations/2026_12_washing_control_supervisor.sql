-- Washing Machine Liquid Monitoring: Checker harus Foreman, Control harus Supervisor.
--   Checker yang diisi bukan Foreman (Yayat/Syahdan = Operator)          → Basuki Rachman (Foreman)
--   Control yang diisi bukan Supervisor (Jumadi/Basuki = Foreman, Yayat) → Rinaldi (Supervisor)
-- Sama dengan database lokal per 09/12/2026.
-- User dicari berdasarkan nama/jabatan, jadi tidak tergantung id di server.
-- Jalankan di phpMyAdmin server: pilih database aplikasi → tab SQL → tempel → Go.
SET NAMES utf8mb4;
SET @foreman = (SELECT id FROM m_user WHERE name = 'Basuki Rachman' LIMIT 1);
SET @spv     = (SELECT id FROM m_user WHERE name = 'Rinaldi' LIMIT 1);

UPDATE t_washing_detail d
JOIN m_user u ON u.id = d.checker_id
SET d.checker_id = @foreman
WHERE COALESCE(u.title, '') <> 'Foreman' AND @foreman IS NOT NULL;

UPDATE t_washing_detail d
JOIN m_user u ON u.id = d.control_id
SET d.control_id = @spv
WHERE COALESCE(u.title, '') <> 'Supervisor' AND @spv IS NOT NULL;

-- Cek: harus kosong (tidak ada lagi Checker bukan Foreman / Control bukan Supervisor)
SELECT h.year, h.month, d.day, ck.name AS checker, ck.title AS checker_title, ct.name AS control, ct.title AS control_title
FROM t_washing_detail d
JOIN t_washing_header h ON h.id = d.header_id
LEFT JOIN m_user ck ON ck.id = d.checker_id
LEFT JOIN m_user ct ON ct.id = d.control_id
WHERE (d.checker_id IS NOT NULL AND COALESCE(ck.title, '') <> 'Foreman')
   OR (d.control_id IS NOT NULL AND COALESCE(ct.title, '') <> 'Supervisor');
