# Database architecture (Phase 1) — smart_career_db, MariaDB 10.4.32

## 1. Principles
1. **Additive only.** 18 new tables, new nullable/defaulted columns, one widened enum. No drop/truncate/reset of any original table, column or row.
2. **History is immutable.** Attempts point at *versions* of questions. Versions cannot be updated or deleted (trigger-enforced), and the FKs that used to CASCADE-delete history are now RESTRICT.
3. **Old and new banks are separate.** Old question rows stay in `questions`; a read-only snapshot of them lives in the versioned tables as `bank='legacy_v0'`, status `archived`, never in any set. The 400 new questions will be `bank='v1'`.
4. **The database enforces what it can** (unique keys, composite FKs, triggers); the PHP API (Phase 2) enforces the rest inside transactions.

## 2. Relationship overview
```mermaid
erDiagram
  career_roles ||--o{ learning_modules : has
  learning_modules ||--o{ learning_topics : has
  learning_topics ||--o{ learning_notes : has
  learning_topics ||--o{ mini_tests : has
  mini_tests ||--o{ mini_test_questions : has
  students ||--o{ topic_progress : tracks
  learning_topics ||--o{ topic_progress : tracked_by
  students ||--o{ mini_test_attempts : takes
  mini_test_attempts ||--o{ mini_test_attempt_answers : holds
  career_roles ||--o{ question_items : owns
  question_items ||--o{ question_versions : "immutable versions"
  question_items ||--o| question_set_items : "in one set per bank"
  question_sets ||--o{ question_set_items : contains
  career_roles ||--o{ question_sets : has
  students ||--o{ assessment_attempts : starts
  question_sets ||--o{ assessment_attempts : "set used (new model)"
  assessment_attempts ||--o{ attempt_questions : assigns
  question_versions ||--o{ attempt_questions : "pinned version"
  assessment_attempts ||--o{ student_answers : has
  question_versions ||--o{ student_answers : "pinned version"
  assessment_attempts ||--o| assessment_results : "exactly one"
  students ||--o| student_careers : "current role + lock"
  students ||--o{ career_selection_history : logs
  students ||--o{ student_role_attempt_counter : "per role"
```

## 3. New tables (18) and their purpose
| Table | Purpose | Key constraints |
|---|---|---|
| `schema_migrations` | applied-migration ledger | PK version |
| `learning_modules` / `learning_topics` / `learning_notes` | Role → Module → Topic → content (Simple English notes, code + expected output, interview Q&A, practice) | UNIQUE(role,module_no), UNIQUE(module,topic_no); parents RESTRICT |
| `topic_progress` | Not started / In progress / Completed per student+topic; module progress is **derived** (no duplicate table) | PK(student,topic) |
| `youtube_resources`, `recommended_books`, `external_links` | Videos, books (title/author/publisher/description/purchase link), trusted links. **No PDF/document type exists.** | role required; module/topic optional; `url_check_status` |
| `mini_tests`, `mini_test_questions`, `mini_test_attempts`, `mini_test_attempt_answers` | Optional self-checks, stored completely apart from assessment tables | CHECK on option letters |
| `question_items` | Stable identity of a question (uid, bank, role, module, topic, skill, status, current version) | UNIQUE uid; UNIQUE(item,role) for composite FK |
| `question_versions` | Immutable content: text, 4 options, correct option, explanation, difficulty, type, marks, SHA-256 hash | UNIQUE(item,version_no); CHECK correct ∈ A–D; **no UPDATE/DELETE (trigger)** |
| `question_sets` | Sets A–D per role and `bank_version` | UNIQUE(role,bank_version,set_code); CHECK set_code |
| `question_set_items` | Items in a set (position 1–50) | **UNIQUE(item,bank_version)** ⇒ no overlap; composite FKs force item.role = set.role |
| `career_selection_history` | Full history of role selections/changes (`student_careers` holds only the current role) | FK student CASCADE |
| `student_role_attempt_counter` | Per student+role+bank_version attempt counter (row-locked by the API) ⇒ set = (n−1) mod 4 | PK(student,role,bank) |
| `admin_audit_log` | Audit trail (also records the migration-004 change) | FK admin SET NULL |

## 4. Changes to existing tables (all additive/widening)
| Table | Change |
|---|---|
| `career_roles` | + `availability` (available / coming_soon / hidden, default coming_soon), `display_order`, `updated_at` |
| `assessment_attempts` | + `role_id`, `attempt_no`, `question_model` (legacy/versioned, default legacy), `set_id`, `duration_seconds`, `deadline_at`, `last_saved_at`, `finalize_reason`; status enum + `abandoned`, now NOT NULL; unique (student,role,model,attempt_no); FKs to role and set |
| `attempt_questions` | `question_id` now NULLable (new-bank rows have none); + `question_version_id`; FK to `questions` CASCADE → **RESTRICT** |
| `student_answers` | `question_id` now NULLable; + `question_version_id`; unique (attempt, version); FK RESTRICT. Unanswered = row with `selected_answer` and `is_correct` NULL |
| `assessment_results` | + `unanswered_answers` (default 0), `max_score` (NULL) |
| `student_careers` | + `is_locked`, `locking_attempt_id` (UNIQUE, FK SET NULL), `updated_at` |

Already in the original schema and **kept**: UNIQUE `assessment_results.attempt_id`, UNIQUE `(attempt_id, question_id)` on `attempt_questions` and `student_answers`, UNIQUE `(attempt_id, display_order)`.

## 5. How the agreed rules map onto the schema
| Rule | Mechanism |
|---|---|
| Versioned history | `attempt_questions` / `student_answers` → `question_versions`; triggers block UPDATE/DELETE of versions; admin edit = new version, delete = `status='archived'` |
| 4 sets × 50, 15/25/10, no overlap | `question_sets` + `question_set_items`; non-overlap by UNIQUE(item, bank_version); counts/difficulty checked by `validation/sets_check.sql` and the Phase 2 publish guard (counts cannot be a plain constraint) |
| Attempt n → set (n−1) mod 4, per student+role | `student_role_attempt_counter` row locked `FOR UPDATE` in the start transaction; UNIQUE(student, role, model, attempt_no) |
| Results cannot be altered | `trg_result_no_update` and `trg_result_no_delete` on `assessment_results`; original cascade (student → attempts → results) is expected not to fire triggers (to be confirmed by `validation/cascade_delete_test.sql` on a scratch copy); deliberate cleanup needs `SET @sc_allow_result_delete = 1` in the operator's own session |
| Role lock | `student_careers.is_locked` + `locking_attempt_id` (UNIQUE), set/cleared in the same transaction as attempt start / result insert |
| One in-progress attempt | trigger `trg_attempt_one_active_bi` + locked `student_careers` row; start is idempotent |
| Server timer | `deadline_at` computed from the DB clock (`NOW()`); API compares with `NOW()` |
| Duplicate submission | attempt row `FOR UPDATE`; UNIQUE `assessment_results.attempt_id`; terminal-status trigger |
| Unanswered ≠ wrong | NULL answer rows + `unanswered_answers` column |
| Role availability | `career_roles.availability` (admin-editable, no APK update) |
| Old assessments untouched | `question_model='legacy'` keeps the old read/score path |

## 5b. Legacy bridge (migration 007)
The existing PHP (old model) still runs until Phase 2. Triggers make it safe without editing PHP: new legacy attempts get role/duration/deadline/number; legacy `attempt_questions` and `student_answers` rows are pinned to the question's current immutable version; a question inserted into the legacy `questions` table gets a snapshot, and an edit creates version n+1 (attempts already started stay on their older version); a locked student's role cannot be changed. The old PHP does **not** set the lock itself, so the lock becomes active only when the Phase 2 API (or migration 004's backfill) sets it. See `PHP_DB_IMPACT_AUDIT.md`.

## 6. Deliberate design decisions
- **No generated columns.** MariaDB/MySQL restrict foreign-key actions on base columns of stored generated columns, and `assessment_attempts.student_id` has `ON DELETE CASCADE`. I cannot test that here, so the one-active-attempt rule uses a lock row + trigger instead.
- **No `student_role_state` table** (changed from the earlier plan). `student_careers` already has one row per student (UNIQUE `student_id`), so the lock lives there. `career_selection_history` was kept because `student_careers` holds only the current role.
- **Set items point to items, not versions.** A typo fix reaches future attempts automatically; each attempt pins the version in force when it started. Editing difficulty of a set member is blocked by the API/validation, which keeps 15/25/10 intact.
- **RESTRICT everywhere on content**, so nothing cascades away. Only student-owned rows (progress, mini-test attempts, history, counters) cascade with the student, as the original schema already did.
- **Legacy snapshot only has the data as it exists at migration time.** If an old question had been edited before migration, its earlier text cannot be recovered; the original `questions` rows are untouched.
