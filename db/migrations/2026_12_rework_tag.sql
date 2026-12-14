-- Assembling: Rework / HOLD Tag (kartu "IDENTIFICATION · QUALITY CONTROL").
-- Satu tag = satu kejadian part/unit yang ditahan (HOLD), lalu alurnya:
--   HOLD -> REWORK (sudah dikerjakan) -> OK (release) / SCRAP
-- Setiap perubahan status dicatat di t_rework_tag_log.
--
-- Aman dijalankan lebih dari sekali:
--   * tabel dibuat hanya kalau belum ada;
--   * menu check sheet ditambahkan hanya kalau belum ada;
--   * akses user hanya ditambah (disalin dari check sheet Torque), tidak ada yang dihapus.
-- Jalankan di phpMyAdmin server: pilih database aplikasi -> tab SQL -> tempel -> Go.

CREATE TABLE IF NOT EXISTS t_rework_tag (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    department_id  INT NOT NULL,
    tag_no         VARCHAR(20) NOT NULL,
    model          VARCHAR(100) NOT NULL,
    part_name      VARCHAR(150) NOT NULL,
    op             VARCHAR(100) NULL COMMENT 'OP = proses / stasiun tempat NG ditemukan',
    qty            INT NOT NULL,
    tanggal        DATE NOT NULL COMMENT 'Tgl. produksi',
    status         ENUM('hold','rework','ok','scrap') NOT NULL DEFAULT 'hold',
    remarks        TEXT NULL,
    operator_id    INT NULL COMMENT 'Incharge (yang membuat tag)',
    foreman_id     INT NULL,
    foreman_at     DATETIME NULL,
    supervisor_id  INT NULL,
    supervisor_at  DATETIME NULL,
    closed_at      DATETIME NULL COMMENT 'Waktu status jadi OK / SCRAP',
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rework_tag_no (tag_no),
    KEY idx_rework_dept_date (department_id, tanggal),
    KEY idx_rework_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS t_rework_tag_log (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    tag_id       INT NOT NULL,
    from_status  VARCHAR(10) NULL,
    to_status    VARCHAR(10) NOT NULL,
    note         TEXT NULL,
    user_id      INT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_rework_log_tag (tag_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Kolom OP (nomor proses) untuk tabel yang sudah terlanjur dibuat sebelumnya.
SET @add_op := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE t_rework_tag ADD COLUMN op VARCHAR(100) NULL AFTER part_name',
    'SELECT 1')
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 't_rework_tag' AND COLUMN_NAME = 'op');
PREPARE st_add_op FROM @add_op;
EXECUTE st_add_op;
DEALLOCATE PREPARE st_add_op;

-- Menu check sheet "Rework (HOLD Tag)" di department Assembling.
INSERT INTO m_checksheet_section
    (department_id, name, group_label, route, fill_frequency, section_type, sort_order, is_active, doc_title, doc_no, doc_rev, doc_date)
SELECT d.id, 'Rework (HOLD Tag)', NULL, 'rework_list.php', 'as_needed', 'rework_tag',
       COALESCE((SELECT MAX(s.sort_order) FROM m_checksheet_section s WHERE s.department_id = d.id), 0) + 1,
       1, 'ASSEMBLING — IDENTIFICATION QUALITY CONTROL (HOLD / REWORK)', NULL, NULL, NULL
FROM m_department d
WHERE d.name = 'Assembling'
  AND NOT EXISTS (SELECT 1 FROM m_checksheet_section x WHERE x.department_id = d.id AND x.route = 'rework_list.php');

-- Akses: semua user yang punya akses ke Torque di Assembling ikut dapat akses Rework.
INSERT IGNORE INTO m_user_section (user_id, section_id)
SELECT us.user_id, rw.id
FROM m_user_section us
JOIN m_checksheet_section tq ON tq.id = us.section_id AND tq.route = 'assembly_list.php'
JOIN m_department d          ON d.id = tq.department_id AND d.name = 'Assembling'
JOIN m_checksheet_section rw ON rw.department_id = d.id AND rw.route = 'rework_list.php';

-- Cek hasil (kolom op harus ada = 1)
SELECT COUNT(*) AS kolom_op_ada FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 't_rework_tag' AND COLUMN_NAME = 'op';

SELECT s.id, d.name AS department, s.name, s.route, s.is_active,
       (SELECT COUNT(*) FROM m_user_section us WHERE us.section_id = s.id) AS jumlah_user
FROM m_checksheet_section s JOIN m_department d ON d.id = s.department_id
WHERE s.route = 'rework_list.php';
