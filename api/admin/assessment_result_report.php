<?php

header("Content-Type: application/json");

// Allow only GET method
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only GET method is allowed"
    ]);
    exit;
}

header("Access-Control-Allow-Methods: GET");

require_once "../../config/dbconnect.php";
require_once "auth.php";

// Verify admin authentication
$admin = requireAdminAuth($conn);

// Read optional filters
$student_id = isset($_GET['student_id'])
    ? intval($_GET['student_id']) : 0;

$assessment_id = isset($_GET['assessment_id'])
    ? intval($_GET['assessment_id']) : 0;

$role_id = isset($_GET['role_id'])
    ? intval($_GET['role_id']) : 0;

$limit = isset($_GET['limit'])
    ? intval($_GET['limit']) : 100;

// Validate limit
if ($limit < 1 || $limit > 500) {
    $limit = 100;
}

// Base query
$sql = "
    SELECT
        ar.result_id,
        ar.attempt_id,
        s.student_id,
        s.student_name,
        s.email,
        cr.role_id,
        cr.role_name,
        a.assessment_id,
        a.assessment_name,
        ar.total_questions,
        ar.correct_answers,
        ar.wrong_answers,
        ar.total_score,
        ar.percentage,
        ar.time_taken,
        ar.completed_at

    FROM assessment_results ar

    INNER JOIN assessment_attempts aa
        ON ar.attempt_id = aa.attempt_id

    INNER JOIN students s
        ON aa.student_id = s.student_id

    INNER JOIN assessments a
        ON aa.assessment_id = a.assessment_id

    INNER JOIN career_roles cr
        ON a.role_id = cr.role_id

    WHERE 1 = 1
";

$types = "";
$params = [];

// Student filter
if ($student_id > 0) {
    $sql .= " AND s.student_id = ?";
    $types .= "i";
    $params[] = $student_id;
}

// Assessment filter
if ($assessment_id > 0) {
    $sql .= " AND a.assessment_id = ?";
    $types .= "i";
    $params[] = $assessment_id;
}

// Role filter
if ($role_id > 0) {
    $sql .= " AND cr.role_id = ?";
    $types .= "i";
    $params[] = $role_id;
}

// Ordering and limit
$sql .= " ORDER BY ar.completed_at DESC LIMIT ?";

$types .= "i";
$params[] = $limit;

// Prepare query
$stmt = $conn->prepare($sql);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Query preparation failed"
    ]);

    $conn->close();
    exit;
}

// Bind parameters
if (!$stmt->bind_param($types, ...$params)) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to bind query parameters"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

// Execute query
if (!$stmt->execute()) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve assessment reports"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

// Retrieve results
$result = $stmt->get_result();

$reports = [];

$total_results = 0;
$total_score = 0;
$total_percentage = 0;
$total_correct = 0;
$total_wrong = 0;

while ($row = $result->fetch_assoc()) {

    $row['result_id'] = (int)$row['result_id'];
    $row['attempt_id'] = (int)$row['attempt_id'];
    $row['student_id'] = (int)$row['student_id'];
    $row['role_id'] = (int)$row['role_id'];
    $row['assessment_id'] = (int)$row['assessment_id'];
    $row['total_questions'] = (int)$row['total_questions'];
    $row['correct_answers'] = (int)$row['correct_answers'];
    $row['wrong_answers'] = (int)$row['wrong_answers'];
    $row['total_score'] = (int)$row['total_score'];
    $row['percentage'] = (float)$row['percentage'];
    $row['time_taken'] = (int)$row['time_taken'];

    $total_results++;
    $total_score += $row['total_score'];
    $total_percentage += $row['percentage'];
    $total_correct += $row['correct_answers'];
    $total_wrong += $row['wrong_answers'];

    $reports[] = $row;
}

$stmt->close();

// Summary
$summary = [
    "total_results" => $total_results,
    "total_correct_answers" => $total_correct,
    "total_wrong_answers" => $total_wrong,
    "average_score" => $total_results > 0
        ? round($total_score / $total_results, 2) : 0,
    "average_percentage" => $total_results > 0
        ? round($total_percentage / $total_results, 2) : 0
];

// Final response
echo json_encode([
    "status" => true,
    "message" => "Assessment result reports retrieved successfully",
    "summary" => $summary,
    "reports" => $reports
], JSON_PRETTY_PRINT);

$conn->close();

?>