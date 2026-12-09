-- Painting checksheets imported in bulk (2026-09-14) were saved as 'submitted'
-- with a filler (checker_id) but no checker_at, so the PDF footer and the
-- sign-off stepper showed the Foreman ("Diperiksa oleh") box as unsigned even
-- though the Supervisor had approved. A submitted daily sheet is signed by its
-- filler on submission, so use the sheet's created_at as that sign time.
-- Idempotent: only touches rows still missing checker_at.
UPDATE t_checksheet_header
   SET checker_at = created_at
 WHERE status = 'submitted'
   AND checker_id IS NOT NULL
   AND checker_at IS NULL;
