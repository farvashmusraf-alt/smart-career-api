-- =====================================================================
-- sets_check.sql  |  READ-ONLY.  MariaDB 10.4.x   (for Phase 3, after the 400 questions are seeded)
-- Verifies the four fixed sets per role. Expected after seeding:
--   8 sets (2 roles x A-D); every set 50 items = 15 Easy + 25 Medium + 10 Hard;
--   no item in two sets; all items 'v1' bank, 'published', and in the set's role.
-- Every row of the final result must say PASS. Phase 1 has no sets yet, so it returns 0 sets.
-- =====================================================================
SET NAMES utf8mb4;
SELECT s.role_id, r.role_name, s.set_code, s.bank_version,
       COUNT(*) AS items,
       SUM(v.difficulty='Easy')   AS easy,
       SUM(v.difficulty='Medium') AS medium,
       SUM(v.difficulty='Hard')   AS hard,
       IF(COUNT(*)=50 AND SUM(v.difficulty='Easy')=15 AND SUM(v.difficulty='Medium')=25 AND SUM(v.difficulty='Hard')=10,'PASS','FAIL') AS status
  FROM question_sets s
  JOIN career_roles r ON r.role_id = s.role_id
  JOIN question_set_items si ON si.set_id = s.set_id
  JOIN question_items i ON i.item_id = si.item_id
  JOIN question_versions v ON v.version_id = i.current_version_id
 GROUP BY s.role_id, r.role_name, s.set_code, s.bank_version
 ORDER BY s.role_id, s.set_code;

SELECT check_name, expected, actual, IF(expected=actual,'PASS','FAIL') AS status FROM (
  SELECT 'sets per role = 4' AS check_name, '4' AS expected,
         CAST((SELECT IFNULL(MIN(c),0) FROM (SELECT COUNT(*) c FROM question_sets GROUP BY role_id, bank_version) z) AS CHAR) AS actual
  UNION ALL SELECT 'items in more than one set (bank_version)', '0',
         CAST((SELECT COUNT(*) FROM (SELECT item_id, bank_version FROM question_set_items GROUP BY item_id, bank_version HAVING COUNT(*)>1) z) AS CHAR)
  UNION ALL SELECT 'set items that are not v1/published', '0',
         CAST((SELECT COUNT(*) FROM question_set_items si JOIN question_items i ON i.item_id=si.item_id WHERE i.bank<>'v1' OR i.status<>'published') AS CHAR)
  UNION ALL SELECT 'v1 published items outside any set', '0',
         CAST((SELECT COUNT(*) FROM question_items i WHERE i.bank='v1' AND i.status='published'
                AND NOT EXISTS (SELECT 1 FROM question_set_items si WHERE si.item_id=i.item_id)) AS CHAR)
  UNION ALL SELECT 'published v1 items per role (expected 200 each)', '200',
         CAST((SELECT IFNULL(MIN(c),0) FROM (SELECT COUNT(*) c FROM question_items WHERE bank='v1' AND status='published' GROUP BY role_id) z) AS CHAR)
  UNION ALL SELECT 'items missing module/topic/skill', '0',
         CAST((SELECT COUNT(*) FROM question_items WHERE bank='v1' AND (module_id IS NULL OR topic_id IS NULL OR skill_id IS NULL)) AS CHAR)
  UNION ALL SELECT 'versions with identical options', '0',
         CAST((SELECT COUNT(*) FROM question_versions v JOIN question_items i ON i.item_id=v.item_id
                WHERE i.bank='v1' AND (v.option_a=v.option_b OR v.option_a=v.option_c OR v.option_a=v.option_d
                   OR v.option_b=v.option_c OR v.option_b=v.option_d OR v.option_c=v.option_d)) AS CHAR)
  UNION ALL SELECT 'v1 versions without explanation', '0',
         CAST((SELECT COUNT(*) FROM question_versions v JOIN question_items i ON i.item_id=v.item_id
                WHERE i.bank='v1' AND (v.explanation IS NULL OR CHAR_LENGTH(v.explanation)<20)) AS CHAR)
) t;
