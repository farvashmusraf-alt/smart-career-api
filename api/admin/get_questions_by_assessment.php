<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "auth.php";

// Allow only GET method
if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only GET method is allowed"
    ]);
    exit;
}

// Verify admin authentication
$admin = requireAdminAuth($conn);

// Get assessment ID
$assessment_id = isset($_GET["assessment_id"])
    ? (int)$_GET["assessment_id"] : 0;

if ($assessment_id <= 0) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Valid assessment ID is required"
    ]);

    $conn->close();
    exit;
}

// Check assessment exists
$stmt = $conn->prepare(
    "SELECT assessment_id, assessment_name, role_id
     FROM assessments
     WHERE assessment_id = ?"
);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to prepare assessment query"
    ]);

    $conn->close();
    exit;
}

$stmt->bind_param("i", $assessment_id);

if (!$stmt->execute()) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve assessment"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$assessment_result = $stmt->get_result();

if ($assessment_result->num_rows === 0) {
    http_response_code(404);

    echo json_encode([
        "status" => false,
        "message" => "Assessment not found"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$assessment = $assessment_result->fetch_assoc();
$stmt->close();

// Retrieve questions for selected assessment
$stmt = $conn->prepare(
    "SELECT
        q.question_id,
        q.assessment_id,
        q.skill_id,
        s.skill_name,
        q.question_text,
        q.option_a,
        q.option_b,
        q.option_c,
        q.option_d,
        q.correct_answer,
        q.difficulty_level,
        q.explanation,
        q.marks
     FROM questions q
     INNER JOIN skills s
        ON q.skill_id = s.skill_id
     WHERE q.assessment_id = ?
     ORDER BY q.question_id ASC"
);

if (!$stmt) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to prepare questions query"
    ]);

    $conn->close();
    exit;
}

$stmt->bind_param("i", $assessment_id);

if (!$stmt->execute()) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve assessment questions"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$result = $stmt->get_result();

$questions = [];

while ($row = $result->fetch_assoc()) {
    $questions[] = $row;
}

echo json_encode([
    "status" => true,
    "message" => "Assessment questions retrieved successfully",
    "assessment" => [
        "assessment_id" => $assessment["assessment_id"],
        "assessment_name" => $assessment["assessment_name"],
        "role_id" => $assessment["role_id"]
    ],
    "total_questions" => count($questions),
    "questions" => $questions
]);

$stmt->close();
$conn->close();

?>