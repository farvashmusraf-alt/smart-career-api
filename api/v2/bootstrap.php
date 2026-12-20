<?php
declare(strict_types=1);

/**
 * Smart Career Assessment API v2
 * PHP 8.1+ / MariaDB 10.4+
 * This API is additive. Legacy endpoints remain available during Android migration.
 */

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, max-age=0');
date_default_timezone_set('UTC');

final class ApiError extends RuntimeException {
    public int $httpStatus;
    public string $errorCode;
    public function __construct(string $message, int $httpStatus = 400, string $errorCode = 'BAD_REQUEST') {
        parent::__construct($message);
        $this->httpStatus = $httpStatus;
        $this->errorCode = $errorCode;
    }
}

function api_response(array $payload, int $status = 200): never {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function api_ok(array $data = [], string $message = 'OK', int $status = 200): never {
    api_response(['status' => true, 'message' => $message, 'data' => $data], $status);
}
function api_fail(string $message, int $status = 400, string $code = 'BAD_REQUEST'): never {
    throw new ApiError($message, $status, $code);
}
function api_method(string ...$allowed): void {
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, $allowed, true)) {
        header('Allow: ' . implode(', ', $allowed));
        api_fail('Method not allowed', 405, 'METHOD_NOT_ALLOWED');
    }
}
function api_input(): array {
    $raw = file_get_contents('php://input');
    if ($raw === '' || $raw === false) return [];
    try {
        $value = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        api_fail('Request body must contain valid JSON', 400, 'INVALID_JSON');
    }
    if (!is_array($value)) api_fail('JSON object expected', 400, 'INVALID_JSON');
    return $value;
}
function api_required_string(array $data, string $key, int $max, int $min = 1): string {
    $value = $data[$key] ?? null;
    if (!is_string($value)) api_fail("$key is required");
    $value = trim($value);
    $len = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if ($len < $min || $len > $max) api_fail("$key must be between $min and $max characters");
    return $value;
}
function api_optional_string(array $data, string $key, int $max): ?string {
    if (!array_key_exists($key, $data) || $data[$key] === null) return null;
    if (!is_string($data[$key])) api_fail("$key must be a string");
    $value = trim($data[$key]);
    if ((function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value)) > $max) api_fail("$key is too long");
    return $value === '' ? null : $value;
}
function api_positive_int(mixed $value, string $label): int {
    $n = filter_var($value, FILTER_VALIDATE_INT);
    if ($n === false || $n < 1) api_fail("$label must be a positive integer");
    return (int)$n;
}function api_db(): mysqli {
    static $conn = null;
    if ($conn instanceof mysqli) return $conn;
    if (!extension_loaded('mysqli')) {
        error_log('SmartCareer v2: mysqli extension is not loaded');
        api_fail('Database driver is unavailable. Enable mysqli in PHP.', 503, 'DB_DRIVER_UNAVAILABLE');
    }
    $configPath = __DIR__ . '/../../config/database.local.php';
    $cfg = [];
    if (is_file($configPath)) {
        $loaded = require $configPath;
        if (is_array($loaded)) $cfg = $loaded;
    }
    $databaseUrl = getenv('DATABASE_URL') ?: ($_ENV['DATABASE_URL'] ?? ($_SERVER['DATABASE_URL'] ?? ''));
if ($databaseUrl !== '') {
        $parts = parse_url($databaseUrl);
        if (is_array($parts)) {
            $cfg = [
                'host' => $parts['host'] ?? '127.0.0.1',
                'username' => isset($parts['user']) ? urldecode($parts['user']) : 'root',
                'password' => isset($parts['pass']) ? urldecode($parts['pass']) : '',
                'database' => isset($parts['path']) ? ltrim($parts['path'], '/') : '',
                'port' => (int)($parts['port'] ?? 3306),
            ];
        }
    }
    $cfg = array_merge([
        'host' => getenv('SC_DB_HOST') ?: 'localhost',
        'username' => getenv('SC_DB_USER') ?: 'root',
        'password' => getenv('SC_DB_PASSWORD') !== false ? getenv('SC_DB_PASSWORD') : '',
        'database' => getenv('SC_DB_NAME') ?: 'smart_career_db_test',
        'port' => (int)(getenv('SC_DB_PORT') ?: 3306),
        'socket' => getenv('SC_DB_SOCKET') ?: null,
    ], $cfg);
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn = new mysqli(
            (string)$cfg['host'],
            (string)$cfg['username'],
            (string)$cfg['password'],
            (string)$cfg['database'],
            (int)$cfg['port'],
            $cfg['socket'] ?: null
        );
        $conn->set_charset('utf8mb4');
        $conn->query("SET time_zone = '+00:00'");
        return $conn;
    } catch (Throwable $e) {
        error_log('SmartCareer v2 DB connection failed: ' . $e->getMessage());
        api_fail('Database connection failed. Check config/database.local.php.', 503, 'DB_UNAVAILABLE');
    }
}
function api_stmt(string $sql, array $params = []): mysqli_stmt {
    $stmt = api_db()->prepare($sql);
    if ($params) {
        $types = '';
        foreach ($params as $value) {
            if (is_int($value) || is_bool($value)) $types .= 'i';
            elseif (is_float($value)) $types .= 'd';
            else $types .= 's';
        }
        $refs = [];
        foreach ($params as $i => &$value) $refs[$i] = &$value;
        unset($value);
        $stmt->bind_param($types, ...$refs);
    }
    $stmt->execute();
    return $stmt;
}
function api_one(string $sql, array $params = []): ?array {
    $stmt = api_stmt($sql, $params);
    $row = $stmt->get_result()->fetch_assoc() ?: null;
    $stmt->close();
    return $row;
}
function api_all(string $sql, array $params = []): array {
    $stmt = api_stmt($sql, $params);
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    return $rows;
}
function api_exec(string $sql, array $params = []): int {
    $stmt = api_stmt($sql, $params);
    $n = $stmt->affected_rows;
    $stmt->close();
    return $n;
}
function api_http_url(mixed $value, string $label): string {
    if (!is_string($value)) api_fail("$label must be a URL");
    $url = trim($value);
    if (strlen($url) > 500 || !filter_var($url, FILTER_VALIDATE_URL)) api_fail("$label must be a valid HTTP or HTTPS URL");
    $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
    if (!in_array($scheme, ['http','https'], true)) api_fail("$label must use HTTP or HTTPS");
    return $url;
}
function api_bearer(): string {
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $header = $headers['Authorization'] ?? $headers['authorization']
        ?? $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/i', trim((string)$header), $m)) {
        api_fail('Bearer token required', 401, 'UNAUTHENTICATED');
    }
    return strtolower($m[1]);
}
function api_student(): array {
    $hash = hash('sha256', api_bearer());
    $row = api_one(
        "SELECT s.student_id, s.student_name, s.email, s.account_status, t.token_id
           FROM student_tokens t JOIN students s ON s.student_id=t.student_id
          WHERE t.token_hash=? AND t.revoked_at IS NULL AND t.expires_at>UTC_TIMESTAMP()
            AND s.account_status='active' LIMIT 1",
        [$hash]
    );
    if (!$row) api_fail('Session expired or invalid. Please sign in again.', 401, 'INVALID_TOKEN');
    $row['student_id'] = (int)$row['student_id'];
    $row['token_id'] = (int)$row['token_id'];
    return $row;
}
function api_admin(): array {
    $hash = hash('sha256', api_bearer());
    $row = api_one(
        "SELECT a.admin_id, a.username, t.token_id
           FROM admin_tokens t JOIN admins a ON a.admin_id=t.admin_id
          WHERE t.token_hash=? AND t.revoked_at IS NULL AND t.expires_at>UTC_TIMESTAMP()
          LIMIT 1",
        [$hash]
    );
    if (!$row) api_fail('Admin session expired or invalid', 401, 'INVALID_ADMIN_TOKEN');
    $row['admin_id'] = (int)$row['admin_id'];
    $row['token_id'] = (int)$row['token_id'];
    return $row;
}
function api_require_schema(): void {
    try {
        $row = api_one("SELECT COUNT(*) AS n FROM schema_migrations WHERE version='007'");
        if (!$row || (int)$row['n'] !== 1) api_fail('Database Phase 1 migrations 000–007 are not fully applied. Use the documented scratch-database process first.', 503, 'SCHEMA_NOT_READY');
    } catch (ApiError $e) { throw $e; }
    catch (Throwable $e) {
        api_fail('Database schema is not ready for API v2. Apply and verify Phase 1 migrations on a test database first.', 503, 'SCHEMA_NOT_READY');
    }
}
function api_audit(?int $adminId, string $action, string $entity, ?string $entityId, array $details = []): void {
    api_exec(
        "INSERT INTO admin_audit_log (admin_id, action, entity_type, entity_id, details) VALUES (?, ?, ?, ?, ?)",
        [$adminId, $action, $entity, $entityId, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]
    );
}
function api_transaction(callable $fn): mixed {
    $db = api_db();
    $db->begin_transaction();
    try {
        $result = $fn($db);
        $db->commit();
        return $result;
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}
function api_public_question(array $row): array {
    return [
        'question_id' => (int)$row['question_id'],
        'question_version_id' => (int)$row['question_version_id'],
        'display_order' => (int)$row['display_order'],
        'question_text' => $row['question_text'],
        'options' => ['A' => $row['option_a'], 'B' => $row['option_b'], 'C' => $row['option_c'], 'D' => $row['option_d']],
        'difficulty' => $row['difficulty'],
        'selected_answer' => $row['selected_answer'] ?? null,
        'marks' => (int)$row['marks'],
    ];
}
function api_finalize_attempt(int $attemptId, int $studentId, bool $forceTimeout = false, array $finalAnswers = []): array {
    return api_transaction(function () use ($attemptId, $studentId, $forceTimeout, $finalAnswers) {
        $attempt = api_one(
            "SELECT aa.*, a.total_questions, a.duration_minutes
               FROM assessment_attempts aa JOIN assessments a ON a.assessment_id=aa.assessment_id
              WHERE aa.attempt_id=? AND aa.student_id=? FOR UPDATE",
            [$attemptId, $studentId]
        );
        if (!$attempt) api_fail('Assessment attempt not found', 404, 'ATTEMPT_NOT_FOUND');
        $existing = api_one("SELECT * FROM assessment_results WHERE attempt_id=? LIMIT 1", [$attemptId]);
        if ($existing) return $existing;
        if ($attempt['status'] !== 'in_progress') api_fail('Assessment is already finalized', 409, 'ATTEMPT_FINALIZED');
        if ($attempt['question_model'] !== 'versioned') api_fail('Legacy attempts are read-only in API v2', 409, 'LEGACY_ATTEMPT');
        $nowExpired = strtotime((string)$attempt['deadline_at'] . ' UTC') <= time();
        $timedOut = $forceTimeout || $nowExpired;
        // The final payload is accepted only if the server deadline is still open.
        if (!$timedOut && $finalAnswers) {
            $seen = [];
            foreach ($finalAnswers as $answer) {
                if (!is_array($answer)) api_fail('Each answer must be an object');
                $versionId = api_positive_int($answer['question_version_id'] ?? null, 'question_version_id');
                $selected = strtoupper(trim((string)($answer['selected_answer'] ?? '')));
                if (!in_array($selected, ['A','B','C','D'], true)) api_fail('Each selected_answer must be A, B, C or D');
                if (isset($seen[$versionId])) api_fail('Duplicate question answer submitted');
                $seen[$versionId] = true;
                $question = api_one(
                    "SELECT qv.correct_option FROM attempt_questions aq JOIN question_versions qv ON qv.version_id=aq.question_version_id WHERE aq.attempt_id=? AND aq.question_version_id=?",
                    [$attemptId, $versionId]
                );
                if (!$question) api_fail('One or more questions do not belong to this attempt', 403, 'QUESTION_NOT_ASSIGNED');
                $correct = ($selected === $question['correct_option']) ? 1 : 0;
                api_exec(
                    "INSERT INTO student_answers (attempt_id,question_id,question_version_id,selected_answer,is_correct,answered_at) VALUES (?,NULL,?,?,?,UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE selected_answer=VALUES(selected_answer),is_correct=VALUES(is_correct),answered_at=UTC_TIMESTAMP()",
                    [$attemptId, $versionId, $selected, $correct]
                );
            }
        }
        $status = $timedOut ? 'timed_out' : 'completed';
        $reason = $timedOut ? 'deadline_expired' : 'student_submit';
        api_exec(
            "INSERT INTO student_answers (attempt_id, question_id, question_version_id, selected_answer, is_correct, answered_at)
             SELECT aq.attempt_id, NULL, aq.question_version_id, NULL, NULL, UTC_TIMESTAMP()
               FROM attempt_questions aq
              WHERE aq.attempt_id=? AND aq.question_version_id IS NOT NULL
                AND NOT EXISTS (SELECT 1 FROM student_answers sa WHERE sa.attempt_id=aq.attempt_id AND sa.question_version_id=aq.question_version_id)",
            [$attemptId]
        );
        $counts = api_one(
            "SELECT COUNT(*) AS total_questions,
                    SUM(CASE WHEN sa.selected_answer IS NOT NULL AND sa.is_correct=1 THEN 1 ELSE 0 END) AS correct_answers,
                    SUM(CASE WHEN sa.selected_answer IS NOT NULL AND sa.is_correct=0 THEN 1 ELSE 0 END) AS wrong_answers,
                    SUM(CASE WHEN sa.selected_answer IS NULL THEN 1 ELSE 0 END) AS unanswered_answers,
                    SUM(qv.marks) AS max_score,
                    SUM(CASE WHEN sa.is_correct=1 THEN qv.marks ELSE 0 END) AS total_score
               FROM attempt_questions aq
               JOIN question_versions qv ON qv.version_id=aq.question_version_id
               LEFT JOIN student_answers sa ON sa.attempt_id=aq.attempt_id AND sa.question_version_id=aq.question_version_id
              WHERE aq.attempt_id=?",
            [$attemptId]
        );
        if (!$counts || (int)$counts['total_questions'] !== 50) api_fail('Attempt question snapshot is incomplete; result was not created', 409, 'INCOMPLETE_ATTEMPT');
        $elapsed = max(0, min((int)$attempt['duration_seconds'], time() - strtotime((string)$attempt['started_at'])));
        $percentage = ((int)$counts['max_score'] > 0) ? ((int)$counts['total_score'] / (int)$counts['max_score']) * 100 : 0.0;
        api_exec(
            "INSERT INTO assessment_results (attempt_id,total_questions,correct_answers,wrong_answers,unanswered_answers,total_score,max_score,percentage,time_taken,completed_at)
             VALUES (?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())",
            [$attemptId, (int)$counts['total_questions'], (int)$counts['correct_answers'], (int)$counts['wrong_answers'],
             (int)$counts['unanswered_answers'], (int)$counts['total_score'], (int)$counts['max_score'], round($percentage, 2), $elapsed]
        );
        api_exec(
            "UPDATE assessment_attempts SET status=?, submitted_at=UTC_TIMESTAMP(), finalize_reason=? WHERE attempt_id=? AND status='in_progress'",
            [$status, $reason, $attemptId]
        );
        api_exec("UPDATE student_careers SET is_locked=0, locking_attempt_id=NULL WHERE student_id=? AND locking_attempt_id=?", [$studentId, $attemptId]);
        return api_one("SELECT * FROM assessment_results WHERE attempt_id=? LIMIT 1", [$attemptId]);
    });
}
