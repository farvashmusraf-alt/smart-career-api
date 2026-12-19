-- Used by verify_backup.bat. Expects @dst (restored database name). READ-ONLY.
-- Prints one row per ORIGINAL table that is MISSING from the restored database (no rows = all 14 exist).
SELECT t.table_name AS missing_table
  FROM (SELECT 'admin_tokens' AS table_name UNION ALL SELECT 'admins' UNION ALL SELECT 'assessment_attempts'
        UNION ALL SELECT 'assessment_results' UNION ALL SELECT 'assessments' UNION ALL SELECT 'attempt_questions'
        UNION ALL SELECT 'career_roles' UNION ALL SELECT 'learning_resources' UNION ALL SELECT 'questions'
        UNION ALL SELECT 'skills' UNION ALL SELECT 'student_answers' UNION ALL SELECT 'student_careers'
        UNION ALL SELECT 'student_tokens' UNION ALL SELECT 'students') t
  LEFT JOIN information_schema.TABLES i
         ON i.TABLE_SCHEMA = @dst AND i.TABLE_NAME = t.table_name AND i.TABLE_TYPE = 'BASE TABLE'
 WHERE i.TABLE_NAME IS NULL;
