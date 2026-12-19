# Smart Career Assessment System — API v2

**Runtime target:** PHP 8.2, MySQLi, MariaDB 10.4.32, InnoDB, `utf8mb4`.

API v2 is an additive replacement for the old assessment/learning flows. The original `/api/student`, `/api/assessment`, `/api/career`, `/api/admin` endpoints remain in place for compatibility. New Android work should use v2 after Phase 1 migrations `000`–`007` have been successfully applied and verified on a disposable test database.

## Base URL

```text
http://YOUR-LAN-IP/smart_career_system/api/v2/index.php?route=
```

Example:

```text
GET /api/v2/index.php?route=roles.list
POST /api/v2/index.php?route=student.login
```

Send JSON request bodies with `Content-Type: application/json`. Authenticated student requests require:

```http
Authorization: Bearer <64-character-access-token>
```

The API uses UTC for persisted timestamps and deadline calculations. The client should display the remaining time returned by the server and must not be the authority for expiry.

## Response format

Success:

```json
{
  "status": true,
  "message": "OK",
  "data": {}
}
```

Error:

```json
{
  "status": false,
  "error": {
    "code": "INVALID_TOKEN",
    "message": "Session expired or invalid. Please sign in again."
  }
}
```

HTTP status codes are meaningful: `400` validation, `401` authentication, `403` ownership/permission, `404` missing resource, `409` state conflict, `503` schema/database not ready, `500` unexpected server error. SQL details are written to the PHP error log, not returned to clients.

## Student and public routes

| Route | Method | Auth | Purpose |
|---|---|---:|---|
| `student.register` | POST | No | Create student account |
| `student.login` | POST | No | Login; returns 8-hour bearer token |
| `student.logout` | POST | Student | Revoke current token |
| `student.me` | GET | Student | Profile |
| `student.profile.update` | PATCH | Student | Update name/contact/education fields |
| `student.dashboard` | GET | Student | Selected role, active attempt, summaries |
| `roles.list` | GET | No | All roles and availability |
| `roles.select` | POST | Student | Select/change available role; blocked during an active attempt |

Registration body:

```json
{
  "student_name": "Student Name",
  "email": "student@example.com",
  "password": "AtLeast8Characters",
  "phone": "optional",
  "department": "optional",
  "year_of_study": "optional"
}
```

Login body:

```json
{"email":"student@example.com","password":"AtLeast8Characters"}
```

Role selection body:

```json
{"role_id":2}
```

Roles with `availability="coming_soon"` or `hidden` cannot be selected. The intended active roles are Web Developer and Python Developer; Software Developer and Data Analyst remain Coming Soon unless an administrator changes availability.

## Main assessment lifecycle

| Route | Method | Auth | Purpose |
|---|---|---:|---|
| `assessment.start` | POST | Student | Start the next A/B/C/D attempt or resume the current versioned attempt |
| `assessment.get` | GET | Student | Retrieve assigned questions and server-calculated remaining seconds |
| `assessment.save_answer` | POST/PUT | Student | Save one answer |
| `assessment.submit` | POST | Student | Submit; partial answers are accepted |
| `assessment.result` | GET | Student | Retrieve saved result |
| `assessment.review` | GET | Student | Post-submit review with correct answers and explanations |
| `assessment.skill_gap` | GET | Student | Per-skill/topic performance and linked published learning resources |
| `assessment.history` | GET | Student | All student attempts, including migrated legacy history |

Start body:

```json
{"role_id":2}
```

Save answer body:

```json
{
  "attempt_id": 101,
  "question_version_id": 901,
  "selected_answer": "B"
}
```

Submit body (answers are optional; omitted questions become unanswered):

```json
{
  "attempt_id": 101,
  "answers": [
    {"question_version_id":901,"selected_answer":"B"},
    {"question_version_id":902,"selected_answer":"A"}
  ]
}
```

### Assessment rules enforced by the API

- Exactly 50 assigned questions, 60 minutes, one mark per question.
- Set cycle per student and role: A → B → C → D → A.
- Every set must contain 15 Easy, 25 Medium, 10 Hard questions.
- No question item can occur in more than one set within the same bank version; the database unique key enforces this.
- The server records a fixed `question_version_id` for each assigned question. Later content edits cannot alter an existing attempt's review.
- Answer saves are ownership-checked and upserted by attempt + question version.
- Submit accepts partial answers. Missing assigned questions receive a saved answer row with `selected_answer=NULL` and `is_correct=NULL`.
- Correct, wrong and unanswered are separate counts. Unanswered is never counted as wrong.
- Score is calculated on the server from immutable question versions. Main-bank questions are constrained to one mark, so a full set has a maximum score of 50.
- The attempt is locked with `student_careers.is_locked`; role change is blocked until the attempt is finalized. Deadline expiry creates a timed-out result and releases the lock.
- Duplicate submissions return the existing result; saved results are protected by database triggers.
- Legacy attempts are visible in history/review but cannot be started or resumed through v2. A legacy in-progress attempt must be reviewed before a new v2 assessment can begin.

## Learning routes

| Route | Method | Auth | Purpose |
|---|---|---:|---|
| `learning.modules` | GET | Student | Published modules for selected role |
| `learning.topics` | GET | Student | Topics and per-topic progress for a module |
| `learning.topic` | GET | Student | Topic notes, examples, code, outputs, interview Q&A and progress |
| `learning.progress.update` | POST/PATCH | Student | Mark topic `in_progress` or `completed` |
| `learning.resources` | GET | Student | YouTube videos, books and external links |
| `mini_test.list` | GET | Student | Published mini-tests for selected role |
| `mini_test.get` | GET | Student | Mini-test questions (without answers) |
| `mini_test.submit` | POST | Student | Submit mini-test answers and get score |

Examples:

```text
GET learning.modules
GET learning.topics&module_id=1
GET learning.topic&topic_id=1
GET learning.resources
GET mini_test.list
GET mini_test.get&mini_test_id=1
```

Progress body:

```json
{"topic_id":1,"status":"completed"}
```

Mini-test submit body:

```json
{
  "mini_test_id":1,
  "answers":[
    {"question_id":1,"selected_answer":"C"}
  ]
}
```

Learning modules, notes and resources are not fabricated by the API. They must be authored and published by an administrator. Only published content is visible to students. There is no PDF resource type.

## Administrator routes

Admin login uses the existing `api/admin/login.php` endpoint or the existing dashboard login flow. V2 admin routes use the same `admin_tokens` bearer-token table.

For browser administration, use `admin/content_manager.php`; it sends the session-held token through `admin/api_proxy.php` and uses the existing CSRF protection. Do not expose the raw admin token to browser JavaScript.

| Route | Methods | Purpose |
|---|---|---|
| `admin.dashboard` | GET | Admin summary |
| `admin.modules` | GET, POST, PATCH | Learning modules |
| `admin.topics` | GET, POST, PATCH | Learning topics |
| `admin.notes` | GET, POST, PATCH | Topic learning notes |
| `admin.resources` | GET, POST, PATCH | YouTube/books/external links |
| `admin.skills` | GET | Skills lookup |
| `admin.questions` | GET, POST, PATCH | Versioned v1 question items |
| `admin.questions.bulk_import` | POST | Import 1–200 question items in one transaction |
| `admin.questions.bulk_status` | POST | Publish/archive/draft up to 200 question items in one transaction |
| `admin.question_bank_status` | GET | Per-role question counts and set readiness |
| `admin.sets` | GET, POST, PATCH | Create, replace draft items, publish A/B/C/D sets |
| `admin.mini_tests` | GET, POST, PATCH | Mini-test metadata |
| `admin.mini_test_questions` | GET, POST, PATCH | Mini-test question management |
| `admin.role_availability` | PATCH | Change role availability/order |
| `admin.students` | GET | Student list |
| `admin.attempts` | GET | Recent attempts/results |

### Question authoring

A question batch can be imported as draft using `admin.questions.bulk_import` POST. After review, publish up to 200 item IDs in one call using `admin.questions.bulk_status` POST:

```json
{"item_ids":[101,102,103],"status":"published"}
```

A single question is created as a draft using `admin.questions` POST. For one item, publish it using `admin.questions` PATCH:

```json
{"item_id":123,"action":"set_status","status":"published"}
```

Editing an item creates a new immutable question version. Once an item belongs to a published set, the API refuses edits/archive so that a published set remains stable. Create a new item for a future bank version instead.

Bulk import body:

```json
{
  "role_id":2,
  "status":"draft",
  "questions":[
    {
      "module_id":1,
      "topic_id":1,
      "skill_id":10,
      "question_text":"Which HTML element represents a paragraph?",
      "option_a":"<p>",
      "option_b":"<h1>",
      "option_c":"<head>",
      "option_d":"<title>",
      "correct_option":"A",
      "difficulty":"Easy",
      "question_type":"conceptual",
      "marks":1,
      "explanation":"The p element represents a paragraph."
    }
  ]
}
```

Question content must be reviewed before publication. The import API checks required fields, role/module/topic/skill ownership, one-mark rule, valid difficulty/type and duplicate content hashes.

### Set creation and publication

1. Import/create and publish all 200 question items for a role.
2. Create each draft set with exactly 50 unique `item_ids`.
3. Verify A/B/C/D each contain 15 Easy, 25 Medium, 10 Hard and one mark per question.
4. Publish only after all four sets exist and all 200 items are unique across the role's bank version.

Automatically split a published 200-question role bank into four non-overlapping draft sets:

```json
{"action":"auto_build","role_id":2}
```

Auto-build requires exactly 200 published one-mark questions with 60 Easy, 100 Medium and 40 Hard. It creates A/B/C/D with 15/25/10 per set, without overlap.

Alternatively, create a single draft set manually:

```json
{"role_id":2,"set_code":"A","item_ids":[/* exactly 50 item IDs */]}
```

Publish a set:

```json
{"set_id":1,"action":"publish"}
```

Replace items in a draft set:

```json
{"set_id":1,"action":"replace_items","item_ids":[/* exactly 50 item IDs */]}
```

The API and database both prevent duplicate question assignment across sets. A published set cannot be edited. Students cannot start until all four sets have been published.

## Database readiness

API v2 intentionally refuses student learning/assessment routes until `schema_migrations` contains version `007`. Apply Claude's Phase 1 migrations only after:
1. A verified backup exists.
2. The backup restores successfully to a new scratch database.
3. Pre-migration checks pass on that scratch database.
4. Migrations `000`–`007` complete on the scratch database.
5. Post-migration checks pass.
6. The migration 004 and post-check SQL in the delivered Phase 1 package has been reviewed for MariaDB 10.4.32.

Do not run the migrations against the live database as a first test.

## Important content status

The supplied original SQL dump contains the legacy question bank. Migration 003 snapshots those questions into `bank='legacy_v0'` with status `archived`; they are retained for historical review and are never used in the new A/B/C/D assessment sets.

The new bank is `bank='v1'`. The required 400 new active questions (200 Web Developer + 200 Python Developer) are **not present in the supplied SQL dump**. The API supports bulk import and set publishing, but it does not invent those 400 questions. They must be supplied/curated, imported and validated before assessments can start.

Likewise, the learning schema is prepared and APIs are implemented, but actual Simple English modules, topics, examples, code outputs, interview Q&A, books and YouTube resources still need authored content and admin publication.

## Testing status and limitations

- PHP syntax lint can validate source syntax.
- The current build environment does not have the `mysqli` extension or a MariaDB client/server, so no real DB integration test was possible here.
- Claude's migration tools include simulation and SQLite logic tests; those are not proof of MariaDB execution.
- Before production use, run the documented API integration test plan against a disposable MariaDB 10.4.32 database with Phase 1 migrations applied.
