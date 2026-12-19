
<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "../../config/student_auth.php";

// Allow POST only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);

    exit;
}

// Verify student authentication token
$studentAuth = requireStudentAuth($conn);

// Get authenticated student ID from token
$student_id = intval($studentAuth["student_id"]);

// Get student and selected career
$sql = "SELECT
            s.student_id,
            s.student_name,
            cr.role_name
        FROM students s
        LEFT JOIN student_careers sc
            ON s.student_id = sc.student_id
        LEFT JOIN career_roles cr
            ON sc.role_id = cr.role_id
        WHERE s.student_id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $student_id);
$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 0) {
    http_response_code(404);

    echo json_encode([
        "status" => false,
        "message" => "Student not found"
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

$student = $result->fetch_assoc();

// Get latest assessment
$attempt_sql = "SELECT
                    r.result_id,
                    r.attempt_id,
                    r.total_questions,
                    r.correct_answers,
                    r.wrong_answers,
                    r.percentage,
                    r.completed_at
                FROM assessment_results r
                INNER JOIN assessment_attempts aa
                    ON r.attempt_id = aa.attempt_id
                WHERE aa.student_id = ?
                ORDER BY r.completed_at DESC
                LIMIT 1";

$attempt_stmt = $conn->prepare($attempt_sql);
$attempt_stmt->bind_param("i", $student_id);
$attempt_stmt->execute();

$attempt_result = $attempt_stmt->get_result();

$latest_assessment = null;

if ($attempt_result->num_rows > 0) {
    $latest_assessment = $attempt_result->fetch_assoc();
}

// Count completed assessments
$count_sql = "SELECT COUNT(*) AS total_attempts
              FROM assessment_results r
              INNER JOIN assessment_attempts aa
                  ON r.attempt_id = aa.attempt_id
              WHERE aa.student_id = ?";

$count_stmt = $conn->prepare($count_sql);
$count_stmt->bind_param("i", $student_id);
$count_stmt->execute();

$count_result = $count_stmt->get_result();
$count_data = $count_result->fetch_assoc();

// Dashboard response
echo json_encode([
    "status" => true,
    "message" => "Student dashboard retrieved successfully",
    "dashboard" => [
        "student_id" => intval($student["student_id"]),
        "student_name" => $student["student_name"],
        "selected_career" => $student["role_name"],
        "total_completed_assessments" => intval($count_data["total_attempts"]),
        "latest_assessment" => $latest_assessment
    ]
], JSON_PRETTY_PRINT);

// Close statements and connection
$stmt->close();
$attempt_stmt->close();
$count_stmt->close();
$conn->close();

?>
