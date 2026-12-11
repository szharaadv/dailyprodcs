-- Painting Report: Remarks becomes ONE free-text box per report (header),
-- instead of one small box per line. Each point is written on its own line
-- starting with "- ".
--
-- Safe to run more than once:
--   * the column is only added if it doesn't exist yet;
--   * only reports whose new Remarks is still empty are filled;
--   * the old per-line remarks (t_painting_prod_line.keterangan) are NOT deleted.

-- 1) New column (skipped if it already exists).
SET @has := (SELECT COUNT(*) FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 't_painting_prod_header' AND COLUMN_NAME = 'remarks');
SET @sql := IF(@has = 0,
    'ALTER TABLE t_painting_prod_header ADD COLUMN remarks TEXT NULL AFTER employee_count',
    'SELECT ''kolom remarks sudah ada'' AS info');
PREPARE st FROM @sql; EXECUTE st; DEALLOCATE PREPARE st;

-- 2) Copy the old per-line remarks into it, one "- " point per line, in line order.
SET SESSION group_concat_max_len = 65535;
UPDATE t_painting_prod_header h
JOIN (
    SELECT header_id,
           GROUP_CONCAT(CONCAT('- ', TRIM(keterangan)) ORDER BY line_no SEPARATOR '\n') AS txt
    FROM t_painting_prod_line
    WHERE COALESCE(TRIM(keterangan), '') <> ''
    GROUP BY header_id
) x ON x.header_id = h.id
SET h.remarks = x.txt
WHERE COALESCE(h.remarks, '') = '';

-- 3) Check: reports with old remarks vs. reports that now have the new Remarks.
SELECT
    (SELECT COUNT(DISTINCT header_id) FROM t_painting_prod_line WHERE COALESCE(TRIM(keterangan), '') <> '') AS laporan_dgn_remarks_lama,
    (SELECT COUNT(*) FROM t_painting_prod_header WHERE COALESCE(remarks, '') <> '')                          AS laporan_dgn_remarks_baru;
