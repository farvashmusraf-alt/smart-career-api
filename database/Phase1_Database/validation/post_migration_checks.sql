-- =====================================================================
-- post_migration_checks.sql  |  READ-ONLY.  MariaDB 10.4.x
-- Run after migrations 000-007. Every row should say PASS.
-- "expected" values are for the SUPPLIED DUMP; if your live data differs, the
-- baseline comparison (section 1) is the authoritative preservation check.
-- Phase 1 creates NO new-bank content, so versioned/set counts are expected to be 0.
-- =====================================================================
SET NAMES utf8mb4;

-- 1. Preservation: all 14 original tables vs the pre-migration baseline -----------
--    Same SHA-256 fingerprint over every original column (see pre_migration_checks.sql).
--    Stop all application writes first: logins create tokens and would legitimately change
--    student_tokens / admin_tokens.
SET SESSION group_concat_max_len = 67108864;
SET SESSION time_zone = '+05:30';

SELECT c.table_name,
       b.row_count AS rows_before, c.row_count AS rows_after,
       (b.fingerprint = c.fingerprint) AS fingerprint_equal,
       c.complete AS fingerprint_complete,
       IF(b.table_name IS NOT NULL AND b.row_count = c.row_count AND b.fingerprint = c.fingerprint AND c.complete = 1 AND b.complete = 1,
          'PASS', 'FAIL') AS status
  FROM v_migration_fingerprints c
  LEFT JOIN migration_baseline_v2 b ON b.table_name = c.table_name
 ORDER BY c.table_name;

-- 1b. Attempt status: the ONLY approved change is a legacy attempt that was in_progress and
--     was marked abandoned by migration 004 (finalize_reason = legacy_interrupted_expired).
SELECT x.attempt_id, x.baseline_status, x.current_status, x.finalize_reason,
       CASE WHEN x.current_status IS NULL                         THEN 'FAIL: attempt missing'
            WHEN x.baseline_status IS NULL                        THEN 'FAIL: attempt not in baseline'
            WHEN x.baseline_status = x.current_status             THEN 'PASS'
            WHEN x.baseline_status = 'in_progress' AND x.current_status = 'abandoned'
                 AND x.finalize_reason = 'legacy_interrupted_expired'
                 AND (SELECT COUNT(*) FROM admin_audit_log l
                       WHERE l.action = 'legacy_attempt_marked_abandoned' AND l.entity_type = 'assessment_attempt'
                         AND l.entity_id = CAST(x.attempt_id AS CHAR)
                         AND l.details LIKE '%"original_status":"in_progress"%') = 1 THEN 'APPROVED CHANGE (migration 004, one matching audit record)'
            WHEN x.baseline_status = 'in_progress' AND x.current_status = 'abandoned'
                 AND x.finalize_reason = 'legacy_interrupted_expired' THEN 'FAIL: no (or duplicate) matching audit record'
            ELSE 'FAIL: unapproved status change' END AS status
  FROM (SELECT COALESCE(b.attempt_id, a.attempt_id) AS attempt_id, b.status AS baseline_status,
               a.status AS current_status, a.finalize_reason
          FROM migration_baseline_attempts b
          LEFT JOIN assessment_attempts a ON a.attempt_id = b.attempt_id
        UNION
        SELECT a.attempt_id, NULL, a.status, a.finalize_reason
          FROM assessment_attempts a
          LEFT JOIN migration_baseline_attempts b ON b.attempt_id = a.attempt_id
         WHERE b.attempt_id IS NULL) x
 ORDER BY x.attempt_id;

-- 2. Structure, data and invariant checks -----------------------------------
SELECT check_name, expected, actual, IF(expected = actual, 'PASS', 'FAIL') AS status FROM (

  SELECT 'migrations recorded 000-007' AS check_name, '8' AS expected,
         CAST((SELECT COUNT(*) FROM schema_migrations WHERE version IN ('000','001','002','003','004','005','006','007')) AS CHAR) AS actual
  UNION ALL SELECT 'new tables present (18 + schema_migrations)', '19',
         CAST((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
           ('learning_modules','learning_topics','learning_notes','topic_progress','youtube_resources','recommended_books',
            'external_links','mini_tests','mini_test_questions','mini_test_attempts','mini_test_attempt_answers',
            'question_items','question_versions','question_sets','question_set_items','career_selection_history',
            'student_role_attempt_counter','admin_audit_log','schema_migrations')) AS CHAR)
  UNION ALL SELECT 'non-InnoDB tables', '0',
         CAST((SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE='BASE TABLE' AND ENGINE <> 'InnoDB') AS CHAR)
  UNION ALL SELECT 'attempt status enum contains abandoned', '1',
         CAST((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME='assessment_attempts'
                  AND COLUMN_NAME='status' AND COLUMN_TYPE LIKE '%''abandoned''%') AS CHAR)
  UNION ALL SELECT 'student/status active-attempt lookup index', '1',
         CAST((SELECT COUNT(DISTINCT INDEX_NAME) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE()
                 AND TABLE_NAME='assessment_attempts' AND INDEX_NAME='idx_attempt_student_status') AS CHAR)
  UNION ALL SELECT 'triggers installed (6 from 006 + 9 from 007)', '15',
         CAST((SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME IN
           ('trg_qv_no_update','trg_qv_no_delete','trg_attempt_one_active_bi','trg_attempt_terminal_bu','trg_result_no_update','trg_result_no_delete',
            'trg_attempt_legacy_defaults_bi','trg_aq_autopin_bi','trg_sa_autopin_bi','trg_questions_snapshot_ai',
            'trg_questions_version_au','trg_student_career_locked_bu','trg_attempt_legacy_lock_bi',
            'trg_attempt_legacy_lock_ai','trg_attempt_legacy_unlock_au')) AS CHAR)
  UNION ALL SELECT 'old CASCADE FK attempt_questions_ibfk_2 removed', '0',
         CAST((SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND CONSTRAINT_NAME='attempt_questions_ibfk_2') AS CHAR)
  UNION ALL SELECT 'history FKs to questions use RESTRICT', '2',
         CAST((SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE()
                  AND CONSTRAINT_NAME IN ('fk_aq_legacy_question','fk_sa_legacy_question') AND DELETE_RULE='RESTRICT') AS CHAR)
  UNION ALL SELECT 'no generated columns used', '0',
         CAST((SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND EXTRA LIKE '%GENERATED%') AS CHAR)

  -- legacy snapshot
  UNION ALL SELECT 'legacy items snapshotted equals source questions',
         CAST((SELECT COUNT(*) FROM questions) AS CHAR),
         CAST((SELECT COUNT(*) FROM question_items WHERE bank='legacy_v0') AS CHAR)
  UNION ALL SELECT 'legacy versions (v1) created equals source questions',
         CAST((SELECT COUNT(*) FROM questions) AS CHAR),
         CAST((SELECT COUNT(*) FROM question_versions v JOIN question_items i ON i.item_id=v.item_id WHERE i.bank='legacy_v0' AND v.version_no=1) AS CHAR)
  UNION ALL SELECT 'legacy items without current version', '0', CAST((SELECT COUNT(*) FROM question_items WHERE bank='legacy_v0' AND current_version_id IS NULL) AS CHAR)
  UNION ALL SELECT 'legacy items not archived', '0', CAST((SELECT COUNT(*) FROM question_items WHERE bank='legacy_v0' AND status <> 'archived') AS CHAR)
  UNION ALL SELECT 'snapshot differs from source question', '0',
         CAST((SELECT COUNT(*) FROM question_items i
                 JOIN questions q ON q.question_id=i.legacy_question_id
                 JOIN question_versions v ON v.version_id=i.current_version_id
                WHERE NOT (v.question_text=q.question_text AND v.option_a=q.option_a AND v.option_b=q.option_b
                       AND v.option_c=q.option_c AND v.option_d=q.option_d AND v.correct_option=UPPER(q.correct_answer)
                       AND v.difficulty=q.difficulty_level AND v.marks=q.marks AND (v.explanation <=> q.explanation))) AS CHAR)
  UNION ALL SELECT 'legacy snapshot matches source count per role', '0',
         CAST((SELECT COUNT(*) FROM (
             SELECT a.role_id
               FROM assessments a
               LEFT JOIN (SELECT q.assessment_id, COUNT(*) AS source_count FROM questions q GROUP BY q.assessment_id) src
                 ON src.assessment_id=a.assessment_id
               LEFT JOIN (SELECT qi.role_id, COUNT(*) AS snapshot_count
                            FROM question_items qi WHERE qi.bank='legacy_v0' GROUP BY qi.role_id) snap
                 ON snap.role_id=a.role_id
              GROUP BY a.role_id, snap.snapshot_count
             HAVING SUM(COALESCE(src.source_count,0)) <> COALESCE(snap.snapshot_count,0)
         ) mismatches) AS CHAR)
  UNION ALL SELECT 'legacy attempt_questions linked to snapshot', '0',
         CAST((SELECT COUNT(*) FROM attempt_questions WHERE question_id IS NOT NULL AND question_version_id IS NULL) AS CHAR)
  UNION ALL SELECT 'legacy student_answers linked to snapshot', '0',
         CAST((SELECT COUNT(*) FROM student_answers WHERE question_id IS NOT NULL AND question_version_id IS NULL) AS CHAR)
  UNION ALL SELECT 'attempt_questions pinned version matches its question', '0',
         CAST((SELECT COUNT(*) FROM attempt_questions aq JOIN question_versions v ON v.version_id=aq.question_version_id
                 JOIN question_items i ON i.item_id=v.item_id WHERE i.legacy_question_id <> aq.question_id) AS CHAR)

  -- attempts
  UNION ALL SELECT 'attempts total matches pre-migration baseline',
         CAST((SELECT row_count FROM migration_baseline_v2 WHERE table_name='assessment_attempts') AS CHAR),
         CAST((SELECT COUNT(*) FROM assessment_attempts) AS CHAR)
  UNION ALL SELECT 'legacy attempts missing role/deadline/number', '0',
         CAST((SELECT COUNT(*) FROM assessment_attempts WHERE question_model='legacy' AND (role_id IS NULL OR deadline_at IS NULL OR attempt_no IS NULL OR duration_seconds IS NULL)) AS CHAR)
  UNION ALL SELECT 'migration-004 approved transitions remain unsubmitted', '0',
         CAST((SELECT COUNT(*) FROM assessment_attempts
                WHERE status='abandoned' AND finalize_reason='legacy_interrupted_expired' AND submitted_at IS NOT NULL) AS CHAR)
  UNION ALL SELECT 'migration-004 approved transitions contain no saved answers', '0',
         CAST((SELECT COUNT(*) FROM assessment_attempts a
                JOIN student_answers sa ON sa.attempt_id=a.attempt_id
               WHERE a.status='abandoned' AND a.finalize_reason='legacy_interrupted_expired') AS CHAR)
  UNION ALL SELECT 'legacy in-progress attempts have a matching current-role lock',
         '0',
         CAST((SELECT COUNT(*) FROM assessment_attempts aa
                LEFT JOIN student_careers sc ON sc.student_id=aa.student_id AND sc.role_id=aa.role_id
               WHERE aa.question_model='legacy' AND aa.status='in_progress'
                 AND (sc.student_career_id IS NULL OR sc.is_locked<>1 OR sc.locking_attempt_id<>aa.attempt_id)) AS CHAR)

  UNION ALL SELECT 'attempts with an unapproved status change', '0',
         CAST((SELECT COUNT(*) FROM migration_baseline_attempts b JOIN assessment_attempts a ON a.attempt_id=b.attempt_id
                WHERE b.status <> a.status
                  AND NOT (b.status='in_progress' AND a.status='abandoned' AND COALESCE(a.finalize_reason,'')='legacy_interrupted_expired'
                           AND (SELECT COUNT(*) FROM admin_audit_log l
                                 WHERE l.action='legacy_attempt_marked_abandoned' AND l.entity_type='assessment_attempt'
                                   AND l.entity_id=CAST(a.attempt_id AS CHAR)
                                   AND l.details LIKE '%"original_status":"in_progress"%') = 1)) AS CHAR)
  UNION ALL SELECT 'migration-004 abandoned transitions each have exactly one audit record',
         CAST((SELECT COUNT(*) FROM assessment_attempts a
                WHERE a.status='abandoned' AND a.finalize_reason='legacy_interrupted_expired') AS CHAR),
         CAST((SELECT COUNT(*) FROM assessment_attempts a
                WHERE a.status='abandoned' AND a.finalize_reason='legacy_interrupted_expired'
                  AND (SELECT COUNT(*) FROM admin_audit_log l
                        WHERE l.action='legacy_attempt_marked_abandoned'
                          AND l.entity_type='assessment_attempt'
                          AND l.entity_id=CAST(a.attempt_id AS CHAR)
                          AND l.details LIKE '%"original_status":"in_progress"%')=1) AS CHAR)
  UNION ALL SELECT 'migration-004 did not invent result rows', '0',
         CAST((SELECT COUNT(*) FROM assessment_attempts a
                JOIN assessment_results r ON r.attempt_id=a.attempt_id
               WHERE a.status='abandoned' AND a.finalize_reason='legacy_interrupted_expired') AS CHAR)
  UNION ALL SELECT 'migration-004 abandoned attempts retained their assigned questions', '0',
         CAST((SELECT COUNT(*) FROM assessment_attempts a
                WHERE a.status='abandoned' AND a.finalize_reason='legacy_interrupted_expired'
                  AND (SELECT COUNT(*) FROM attempt_questions aq WHERE aq.attempt_id=a.attempt_id)=0) AS CHAR)

  -- results
  UNION ALL SELECT 'legacy result unanswered backfill matches source arithmetic', '0',
         CAST((SELECT COUNT(*) FROM assessment_results r
                JOIN assessment_attempts aa ON aa.attempt_id=r.attempt_id
               WHERE aa.question_model='legacy'
                 AND r.unanswered_answers <> GREATEST(r.total_questions-r.correct_answers-r.wrong_answers,0)) AS CHAR)
  UNION ALL SELECT 'legacy result max_score matches assigned question marks', '0',
         CAST((SELECT COUNT(*) FROM assessment_results r
                JOIN assessment_attempts aa ON aa.attempt_id=r.attempt_id
               WHERE aa.question_model='legacy'
                 AND EXISTS (SELECT 1 FROM attempt_questions aq0 WHERE aq0.attempt_id=r.attempt_id)
                 AND (r.max_score IS NULL OR r.max_score <> (SELECT SUM(q.marks)
                      FROM attempt_questions aq JOIN questions q ON q.question_id=aq.question_id
                      WHERE aq.attempt_id=r.attempt_id))) AS CHAR)

  -- roles and history
  UNION ALL SELECT 'available roles = all four roles', 'Data Analyst,Python Developer,Software Developer,Web Developer',
         (SELECT IFNULL(GROUP_CONCAT(role_name ORDER BY role_name SEPARATOR ','),'') FROM career_roles WHERE availability='available')
  UNION ALL SELECT 'coming-soon roles = none', '',
         (SELECT IFNULL(GROUP_CONCAT(role_name ORDER BY role_name SEPARATOR ','),'') FROM career_roles WHERE availability='coming_soon')
  UNION ALL SELECT 'roles still present', '4', CAST((SELECT COUNT(*) FROM career_roles) AS CHAR)
  UNION ALL SELECT 'every current career selection has a matching history entry', '0',
         CAST((SELECT COUNT(*) FROM student_careers sc
                WHERE NOT EXISTS (SELECT 1 FROM career_selection_history h
                                   WHERE h.student_id=sc.student_id AND h.role_id=sc.role_id)) AS CHAR)

  -- lock invariants
  UNION ALL SELECT 'locked student without in-progress attempt', '0',
         CAST((SELECT COUNT(*) FROM student_careers sc WHERE sc.is_locked=1 AND NOT EXISTS
                (SELECT 1 FROM assessment_attempts aa WHERE aa.attempt_id=sc.locking_attempt_id AND aa.status='in_progress')) AS CHAR)
  UNION ALL SELECT 'in-progress attempt on current role without lock', '0',
         CAST((SELECT COUNT(*) FROM assessment_attempts aa JOIN student_careers sc ON sc.student_id=aa.student_id AND sc.role_id=aa.role_id
                WHERE aa.status='in_progress' AND sc.is_locked=0) AS CHAR)
  UNION ALL SELECT 'students with more than one in-progress attempt', '0',
         CAST((SELECT COUNT(*) FROM (SELECT student_id FROM assessment_attempts WHERE status='in_progress' GROUP BY student_id HAVING COUNT(*)>1) z) AS CHAR)

  -- Phase 1 must not have created new-bank content yet
  UNION ALL SELECT 'versioned attempts (Phase 1: none)', '0', CAST((SELECT COUNT(*) FROM assessment_attempts WHERE question_model='versioned') AS CHAR)
  UNION ALL SELECT 'new-bank (v1) items (Phase 1: none)', '0', CAST((SELECT COUNT(*) FROM question_items WHERE bank='v1') AS CHAR)
  UNION ALL SELECT 'question sets (Phase 1: none)', '0', CAST((SELECT COUNT(*) FROM question_sets) AS CHAR)
) t ORDER BY (status='PASS'), check_name;

-- 3. All foreign keys now present (visual review) ---------------------------
SELECT rc.TABLE_NAME, rc.CONSTRAINT_NAME, rc.REFERENCED_TABLE_NAME, rc.DELETE_RULE, rc.UPDATE_RULE
  FROM information_schema.REFERENTIAL_CONSTRAINTS rc
 WHERE rc.CONSTRAINT_SCHEMA = DATABASE()
 ORDER BY rc.TABLE_NAME, rc.CONSTRAINT_NAME;

-- 4. Manual trigger tests (each statement below MUST fail with ERROR 1644 / SQLSTATE 45000).
--    They are commented out so this file stays read-only. Run them one at a time:
--    UPDATE question_versions SET marks = marks WHERE version_id = 1;
--    DELETE FROM question_versions WHERE version_id = 1;
--    UPDATE assessment_results SET total_score = total_score WHERE result_id = 1;
--    DELETE FROM assessment_results WHERE result_id = 1;      (blocked unless @sc_allow_result_delete = 1)
--    UPDATE assessment_attempts SET status = 'in_progress' WHERE attempt_id = 1;
--    INSERT a second in_progress attempt for the same student: trg_attempt_one_active_bi must reject it.
--    Insert a legacy attempt for a student with a selected role: the career row must lock to its attempt_id.
--    Finalize that legacy attempt: the career row must unlock.
--    Insert a legacy attempt_question/answer for a question with no snapshot: the insert must be rejected.
--    Update only questions.skill_id or questions.assessment_id: question_items metadata must stay synchronized.
--    These are scratch-database tests; do not run destructive variants against the original database.
