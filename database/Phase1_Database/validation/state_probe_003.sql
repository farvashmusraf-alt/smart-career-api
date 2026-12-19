-- SC_HELPER: state_probe_003
-- Hand-written state probe for DATA migration 003. READ-ONLY (one SELECT).
-- Run by tools\apply_migrations.bat ONLY when 003 is the next unrecorded migration (so 001/002 objects exist).
-- Prints 003:NONE | 003:PARTIAL | 003:COMPLETE by counting how many of 5 expected effects are already present:
--   legacy snapshot items = questions | every legacy item has a current version | every legacy attempt has role
--   and deadline | career history rows >= current selections | at least one role marked available
SELECT CONCAT('003:', CASE WHEN p = 0 THEN 'NONE' WHEN p = 5 THEN 'COMPLETE' ELSE 'PARTIAL' END) AS state
  FROM (SELECT
      ((SELECT COUNT(*) FROM question_items WHERE bank = 'legacy_v0') = (SELECT COUNT(*) FROM questions)
         AND (SELECT COUNT(*) FROM questions) > 0)
    + ((SELECT COUNT(*) FROM question_items WHERE bank = 'legacy_v0' AND current_version_id IS NOT NULL) = (SELECT COUNT(*) FROM questions)
         AND (SELECT COUNT(*) FROM questions) > 0)
    + (NOT EXISTS (SELECT 1 FROM assessment_attempts WHERE question_model = 'legacy' AND (role_id IS NULL OR deadline_at IS NULL))
         AND EXISTS (SELECT 1 FROM assessment_attempts))
    + ((SELECT COUNT(*) FROM career_selection_history) >= (SELECT COUNT(*) FROM student_careers)
         AND (SELECT COUNT(*) FROM student_careers) > 0)
    + (EXISTS (SELECT 1 FROM career_roles WHERE availability = 'available'))
    AS p) t;
