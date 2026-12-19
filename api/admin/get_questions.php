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

// Retrieve all questions
$sql = "SELECT
            q.question_id,
            q.assessment_id,
            a.assessment_name,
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
        INNER JOIN assessments a
            ON q.assessment_id = a.assessment_id
        INNER JOIN skills s
            ON q.skill_id = s.skill_id
        ORDER BY q.question_id DESC";

$result = $conn->query($sql);

if (!$result) {
    http_response_code(500);

    echo json_encode([
        "status" => false,
        "message" => "Failed to retrieve questions"
    ]);

    $conn->close();
    exit;
}

$questions = [];

while ($row = $result->fetch_assoc()) {
    $questions[] = $row;
}

echo json_encode([
    "status" => true,
    "message" => "Questions retrieved successfully",
    "total_questions" => count($questions),
    "questions" => $questions
]);

$conn->close();

?>