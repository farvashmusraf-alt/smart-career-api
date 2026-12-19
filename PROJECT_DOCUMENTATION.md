# Smart Career System — Full Project Documentation

A complete, end-to-end **Career Assessment, Skill-Gap Analysis & Learning Guidance Platform** built with **PHP/MySQL (XAMPP)**, **REST API v2**, **Admin Panel**, and a **Native Android App (Gradle/Kotlin)**.

---

## 1. Project Overview & Environment

| Property | Value |
| :--- | :--- |
| **Project Path** | `E:\xampp\htdocs\smart_career_system` |
| **Database Name** | `smart_career_phase1_rehearsal` |
| **Database Backup** | `E:\xampp\htdocs\smart_career_system\database\smart_career_phase1_rehearsal.sql` |
| **Backend API Base** | `http://localhost/smart_career_system/api/v2/index.php?route=` |
| **LAN / Mobile API Base** | `http://10.99.196.126/smart_career_system/api/v2/index.php?route=` |
| **Admin Panel** | `http://localhost/smart_career_system/admin/` |
| **Android App Path** | `E:\xampp\htdocs\smart_career_system\android_app` |
| **Android Build Type** | Native Android (Gradle / `gradlew.bat` + `build.gradle.kts`) |
| **Debug APK Output** | `E:\xampp\htdocs\smart_career_system\android_app\app\build\outputs\apk\debug\app-debug.apk` |

---

## 2. Database Schema & Core Tables

### Assessment & Question Bank Tables
* **`career_roles`**: Stores the 7 career tracks (`R1`–`R7`).
* **`assessments`**: Per-role assessment configuration (`AssessCfg = 1` for every role).
* **`question_items`**: Master question metadata
  * Columns: `item_id`, `item_uid`, `bank`, `role_id`, `module_id`, `topic_id`, `skill_id`, `legacy_question_id`, `status`, `current_version_id`, `created_at`, `updated_at`
* **`question_versions`**: Versioned MCQ content and grading fields
  * Columns: `version_id`, `item_id`, `version_no`, `question_text`, `option_a`, `option_b`, `option_c`, `option_d`, `correct_option`, `explanation`, `difficulty`, `question_type`, `marks`, `content_hash`, `created_by_admin_id`, `created_at`
* **`question_sets`**: Published sets (`A`, `B`, `C`, `D`) per role (`bank_version = 1`, `status = 'published'`).
* **`question_set_items`**: Maps questions to sets with strict ordering (`position 1–50`).
  * **Unique Constraint:** `uq_item_once_per_bank (item_id, bank_version)` — guarantees zero question reuse across sets inside the database engine itself.

### Learning & Skill-Gap Tables
* **`learning_modules`**: Structured study modules mapped to each career role.
* **`learning_topics`**: Detailed topics inside each module, linked directly via `module_id` and `topic_id` to every assessment question for accurate skill-gap recommendations.

---

## 3. Career Roles & Question Bank Summary

All **7 career roles** contain **200+ unique, published, interview-level questions** distributed across **28 published sets** (`7 roles × 4 sets × 50 questions = 1,400 active set questions`).

| Role ID | Career Role Name | Total Qs (Published) | Difficulty Split (E / M / H) | Sets (`A–D`) | Unique Qs in Sets | Modules | Topics |
| :---: | :--- | :---: | :---: | :---: | :---: | :---: | :---: |
| **R1** | Software Developer | 250 (250) | 75 / 125 / 50 | 4 | 200 | 11 | 61 |
| **R2** | Web Developer | 200 (200) | 60 / 100 / 40 | 4 | 200 | 7 | 14 |
| **R3** | Python Developer | 250 (250) | 75 / 125 / 50 | 4 | 200 | 7 | 31 |
| **R4** | Data Analyst | 200 (200) | 60 / 100 / 40 | 4 | 200 | 7 | 14 |
| **R5** | AI & Generative AI Engineer | 200 (200) | 60 / 100 / 40 | 4 | 200 | 7 | 14 |
| **R6** | Cybersecurity & SOC Analyst | 200 (200) | 60 / 100 / 40 | 4 | 200 | 7 | 14 |
| **R7** | Cloud & DevOps Engineer | 200 (200) | 60 / 100 / 40 | 4 | 200 | 7 | 14 |

### Per-Set Structure (All 28 Sets)
* **Total Questions per Set:** `50` (`marks = 1` each)
* **Difficulty Balance:** `15 Easy` (positions 1–15) / `25 Medium` (positions 16–40) / `10 Hard` (positions 41–50)
* **Cross-Set Duplicates:** `0` across `Set A`, `Set B`, `Set C`, and `Set D`
* **Module/Topic Mapping:** `100%` (zero `NULL` `module_id`/`topic_id` values across all 1,400 set questions)
* **Rotation Behavior:** Consecutive attempts by a student rotate cleanly `Set A → Set B → Set C → Set D`

---

## 4. Seeding Scripts (`tools/`)

All question-seeding scripts use `tools/seed_helper.php` (`getPdo()`) with prepared statements, SHA-256 `content_hash`, transactions, and exact `module_id`/`topic_id` mappings:

| Script | Scope | Questions Added |
| :--- | :--- | :---: |
| `tools/seed_r2_set_c.php` | R2 (Web Developer) — Set C | 50 (15E / 25M / 10H) |
| `tools/seed_r2_set_d.php` | R2 (Web Developer) — Set D | 50 (15E / 25M / 10H) |
| `tools/seed_r4_100.php` | R4 (Data Analyst) — Set C & D | 100 (30E / 50M / 20H) |
| `tools/seed_r5_150.php` | R5 (AI & GenAI Engineer) — Set B, C & D | 150 (45E / 75M / 30H) |
| `tools/seed_r6_150.php` | R6 (Cybersecurity & SOC Analyst) — Set B, C & D | 150 (45E / 75M / 30H) |
| `tools/seed_r7_150.php` | R7 (Cloud & DevOps Engineer) — Set B, C & D | 150 (45E / 75M / 30H) |

* **R1 & R3 Backfill:** All 100 previously unmapped `R1`/`R3` question rows were backfilled cleanly from existing `skill_id → (module_id, topic_id)` mappings.

---

## 5. REST API v2 Endpoints

Base URL: `/smart_career_system/api/v2/index.php?route=<route>`

| Route | Method | Auth | Purpose |
| :--- | :---: | :---: | :--- |
| `student.register` | `POST` | Public | Register a new student account |
| `student.login` | `POST` | Public | Authenticate student & issue Bearer `access_token` |
| `roles.select` | `POST` | Bearer | Select target career role (`role_id: 1–7`) |
| `assessment.start` | `POST` | Bearer | Start a new attempt (rotates `Set A → B → C → D`) |
| `assessment.get&attempt_id={id}` | `GET` | Bearer | Fetch the 50 ordered questions for the attempt |
| `assessment.submit` | `POST` | Bearer | Submit answers & compute score |
| `assessment.skill_gap&attempt_id={id}` | `GET` | Bearer | Return topic-level skill-gap performance |
| `learning.modules&role_id={id}` | `GET` | Bearer | Fetch learning modules & topics for the selected role |

---

## 6. Security & Verification Audit Results

### Full System Audit (Passed)
* **Corrupt / Blank Set Questions:** `0` (`OK`)
* **Null `module_id` / `topic_id` in Sets:** `0` (`OK`)
* **Cross-Set Duplicates:** `0` (`OK`)
* **Published Sets:** `28 / 28` (`OK`)
* **Unauthenticated Access (`learning.modules`):** `HTTP 401` (`OK`)
* **Invalid / Fake Bearer Token:** `HTTP 401` (`OK`)
* **Invalid Login Credentials:** `HTTP 401` (`OK`)
* **Valid Student Login:** `OK`
* **Admin Panel Health Check (`/admin/`):** `HTTP 302` redirect to login (`OK`)
* **All 28 Set Rotations (API E2E Test):** `28 / 28 PASS` (`0` duplicate sets, `50` Qs each, populated `GapTopics` across every role)

---

## 7. Quick Operational Commands (XAMPP Shell)

### Backup Database
```cmd
E:\xampp\mysql\bin\mysqldump.exe -u root smart_career_phase1_rehearsal > E:\xampp\htdocs\smart_career_system\database\smart_career_phase1_rehearsal.sql