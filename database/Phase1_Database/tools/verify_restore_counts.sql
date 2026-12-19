-- Used by verify_backup.bat. Expects @src (source database) and @dst (restored database).
-- READ-ONLY on BOTH databases: only SELECT COUNT(*) is executed; nothing is written to @src.
SET @sc_tables = 'admin_tokens,admins,assessment_attempts,assessment_results,assessments,attempt_questions,career_roles,learning_resources,questions,skills,student_answers,student_careers,student_tokens,students';
SET @sc_sql = (
  SELECT GROUP_CONCAT(
           CONCAT('SELECT ''', t.table_name, ''' AS table_name, ',
                  '(SELECT COUNT(*) FROM `', @src, '`.`', t.table_name, '`) AS source_rows, ',
                  '(SELECT COUNT(*) FROM `', @dst, '`.`', t.table_name, '`) AS restored_rows')
           SEPARATOR ' UNION ALL ')
    FROM (SELECT 'admin_tokens' AS table_name UNION ALL SELECT 'admins' UNION ALL SELECT 'assessment_attempts'
          UNION ALL SELECT 'assessment_results' UNION ALL SELECT 'assessments' UNION ALL SELECT 'attempt_questions'
          UNION ALL SELECT 'career_roles' UNION ALL SELECT 'learning_resources' UNION ALL SELECT 'questions'
          UNION ALL SELECT 'skills' UNION ALL SELECT 'student_answers' UNION ALL SELECT 'student_careers'
          UNION ALL SELECT 'student_tokens' UNION ALL SELECT 'students') t);
SET @sc_sql = CONCAT('SELECT table_name, source_rows, restored_rows, IF(source_rows = restored_rows, ''MATCH'', ''MISMATCH'') AS status FROM (',
                     @sc_sql, ') z ORDER BY table_name');
PREPARE sc_stmt FROM @sc_sql;
EXECUTE sc_stmt;
DEALLOCATE PREPARE sc_stmt;
