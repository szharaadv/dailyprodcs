-- Isi No. Document / Revisi / Tanggal ke m_checksheet_section.
-- Dicocokkan lewat route + nama departemen (BUKAN id) supaya aman di server
-- walau id-nya beda dari lokal. Jalankan di phpMyAdmin server (DB produksi).
-- Tanggal "4/1/2026" diartikan 1 April 2026.

-- Painting
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-PS-01', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='painting_list.php'        AND d.name='Painting'   AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-PS-07', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='bakeoven_list.php'        AND d.name='Painting'   AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-PS-08', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='paint_viscosity_list.php' AND d.name='Painting'   AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-PS-09', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='3s3t_list.php'            AND d.name='Painting'   AND s.is_active=1;

-- Assembling
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-AS-06', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='assembly_list.php'        AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-SUB-01', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='sub_assembly_list.php'    AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-AS-09', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='washing_list.php'         AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-AS-10', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='3s3t_list.php'            AND d.name='Assembling' AND s.is_active=1;

-- FO Pump (departemen Assembling)
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-FOP-01', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='fopump_list.php'          AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-FOP-02', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='fopump_check_list.php'    AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-FOP-03', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='fopump_test_list.php'     AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id
  SET s.doc_no='F-FOP-04', s.doc_rev='0', s.doc_date='01 April 2026'
  WHERE s.route='fopump_reject_list.php'   AND d.name='Assembling' AND s.is_active=1;

-- Cek hasil:
-- SELECT d.name dept, s.route, s.doc_no, s.doc_rev, s.doc_date
--   FROM m_checksheet_section s JOIN m_department d ON d.id=s.department_id
--   WHERE s.is_active=1 ORDER BY d.name, s.doc_no;

-- =====================================================================
-- Judul Export (doc_title) — pola: GRUP — NAMA CHECK SHEET REPORT
-- =====================================================================
-- Painting
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='PAINTING — PAINTING CHECKLIST CHECK SHEET REPORT'      WHERE s.route='painting_list.php'        AND d.name='Painting'   AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='PAINTING — PAINTING DAILY REPORT'                      WHERE s.route='painting_prod_list.php'   AND d.name='Painting'   AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='PAINTING — BAKE OVEN TEMPERATURE CHECK SHEET REPORT'    WHERE s.route='bakeoven_list.php'        AND d.name='Painting'   AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='PAINTING — PAINT VISCOSITY CHECK SHEET REPORT'          WHERE s.route='paint_viscosity_list.php' AND d.name='Painting'   AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='PAINTING — 3S-3T CHECK SHEET REPORT'                    WHERE s.route='3s3t_list.php'            AND d.name='Painting'   AND s.is_active=1;
-- Assembling
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='ASSEMBLING — TORQUE CHECK SHEET REPORT'                 WHERE s.route='assembly_list.php'        AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='ASSEMBLING — SUB ASSEMBLY CHECK SHEET REPORT'           WHERE s.route='sub_assembly_list.php'    AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='ASSEMBLING — WASHING MACHINE LIQUID MONITORING REPORT' WHERE s.route='washing_list.php'         AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='ASSEMBLING — 3S-3T CHECK SHEET REPORT'                  WHERE s.route='3s3t_list.php'            AND d.name='Assembling' AND s.is_active=1;
-- FO Pump (departemen Assembling)
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='FO PUMP — DAILY PRODUCTION REPORT' WHERE s.route='fopump_list.php'        AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='FO PUMP — CHECK SHEET REPORT'      WHERE s.route='fopump_check_list.php'  AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='FO PUMP — TEST RECORD'            WHERE s.route='fopump_test_list.php'   AND d.name='Assembling' AND s.is_active=1;
UPDATE m_checksheet_section s JOIN m_department d ON d.id=s.department_id SET s.doc_title='FO PUMP — DAILY REJECT REPORT'    WHERE s.route='fopump_reject_list.php' AND d.name='Assembling' AND s.is_active=1;
