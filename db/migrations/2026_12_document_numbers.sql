-- Document Numbers (Management → Document Numbers), sama dengan database lokal per 09/12/2026.
-- Dicocokkan per department + halaman checksheet (bukan id), jadi aman walau id di server berbeda.
-- Jalankan di phpMyAdmin server: pilih database aplikasi → tab SQL → tempel → Go.
SET NAMES utf8mb4;

UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'PAINTING — PAINTING CHECKLIST CHECK SHEET REPORT', s.doc_no = 'F-PS-01', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Painting' AND s.route = 'painting_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'PAINTING — BAKE OVEN TEMPERATURE CHECK SHEET', s.doc_no = 'F-PS-07', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Painting' AND s.route = 'bakeoven_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'PAINTING — PAINTING DAILY REPORT', s.doc_no = 'F-PS-10', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Painting' AND s.route = 'painting_prod_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'PAINTING — PAINT VISCOSITY CHECK SHEET', s.doc_no = 'F-PS-08', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Painting' AND s.route = 'paint_viscosity_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'PAINTING — 3S-3T CHECK SHEET REPORT', s.doc_no = 'F-PS-09', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Painting' AND s.route = '3s3t_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'ASSEMBLING — TORQUE CHECK SHEET REPORT', s.doc_no = 'F-AS-06', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Assembling' AND s.route = 'assembly_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'ASSEMBLING — SUB ASSEMBLY CHECK SHEET', s.doc_no = 'F-SUB-01', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Assembling' AND s.route = 'sub_assembly_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'FO PUMP — DAILY PRODUCTION REPORT', s.doc_no = 'F-FOP-01', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Assembling' AND s.route = 'fopump_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'FO PUMP — CHECK SHEET REPORT', s.doc_no = 'F-FOP-02', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Assembling' AND s.route = 'fopump_check_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'FO PUMP — TEST RECORD', s.doc_no = 'F-FOP-03', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Assembling' AND s.route = 'fopump_test_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'FO PUMP — DAILY REJECT REPORT', s.doc_no = 'F-FOP-04', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Assembling' AND s.route = 'fopump_reject_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'ASSEMBLING — WASHING MACHINE LIQUID MONITORING', s.doc_no = 'F-AS-09', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Assembling' AND s.route = 'washing_list.php';
UPDATE m_checksheet_section s JOIN m_department d ON d.id = s.department_id SET s.doc_title = 'ASSEMBLING — 3S-3T CHECK SHEET REPORT', s.doc_no = 'F-AS-10', s.doc_rev = NULL, s.doc_date = '01 April 2026' WHERE d.name = 'Assembling' AND s.route = '3s3t_list.php';

SELECT d.name AS department, s.name AS checksheet, s.doc_title, s.doc_no, s.doc_rev, s.doc_date FROM m_checksheet_section s JOIN m_department d ON d.id = s.department_id ORDER BY d.sort_order, s.sort_order;
