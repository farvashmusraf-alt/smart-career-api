
<?php

header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "../../config/student_auth.php";

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);

    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);

    exit;
}

// Verify student token
$studentAuth = requireStudentAuth($conn);

// Get authenticated student ID
$student_id = intval($studentAuth["student_id"]);

// Get JSON input
$data = json_decode(file_get_contents("php://input"), true);

// Validate JSON
if (!is_array($data)) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);

    exit;
}

// Get assessment ID
$assessment_id = filter_var(
    $data["assessment_id"] ?? null,
    FILTER_VALIDATE_INT
);

// Validate assessment ID
if (!$assessment_id || $assessment_id <= 0) {
    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => "Valid assessment ID is required"
    ]);

    exit;
}

try {

    $conn->begin_transaction();

    // Verify student career selection and assessment
    $sql = "SELECT
                a.assessment_id,
                a.assessment_name,
                a.total_questions,
                a.duration_minutes
            FROM student_careers sc
            INNER JOIN assessments a
                ON sc.role_id = a.role_id
            WHERE sc.student_id = ?
            AND a.assessment_id = ?";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        throw new Exception("Unable to verify assessment");
    }

    $stmt->bind_param("ii", $student_id, $assessment_id);
    $stmt->execute();

    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception(
            "Student career selection or assessment not found"
        );
    }

    $assessment = $result->fetch_assoc();
    $required_questions = intval($assessment["total_questions"]);

    if ($required_questions <= 0) {
        throw new Exception("Invalid assessment question count");
    }

    // Check existing attempt
    $check_sql = "SELECT attempt_id, started_at
                  FROM assessment_attempts
                  WHERE student_id = ?
                  AND assessment_id = ?
                  AND status = 'in_progress'
                  ORDER BY attempt_id DESC
                  LIMIT 1";

    $check_stmt = $conn->prepare($check_sql);

    if (!$check_stmt) {
        throw new Exception("Unable to check assessment attempt");
    }

    $check_stmt->bind_param("ii", $student_id, $assessment_id);
    $check_stmt->execute();

    $check_result = $check_stmt->get_result();

    $is_existing_attempt = false;

    if ($check_result->num_rows > 0) {

        $existing_attempt = $check_result->fetch_assoc();

        $attempt_id = intval($existing_attempt["attempt_id"]);
        $started_at = $existing_attempt["started_at"];

        $is_existing_attempt = true;

    } else {

        // Create a new attempt
        $insert_sql = "INSERT INTO assessment_attempts
                       (student_id, assessment_id, started_at, status)
                       VALUES (?, ?, NOW(), 'in_progress')";

        $insert_stmt = $conn->prepare($insert_sql);

        if (!$insert_stmt) {
            throw new Exception("Unable to create assessment attempt");
        }

        $insert_stmt->bind_param(
            "ii",
            $student_id,
            $assessment_id
        );

        if (!$insert_stmt->execute()) {
            throw new Exception("Failed to start assessment");
        }

        $attempt_id = $conn->insert_id;

        $time_sql = "SELECT started_at
                     FROM assessment_attempts
                     WHERE attempt_id = ?";

        $time_stmt = $conn->prepare($time_sql);

        if (!$time_stmt) {
            throw new Exception("Unable to retrieve assessment start time");
        }

        $time_stmt->bind_param("i", $attempt_id);
        $time_stmt->execute();

        $time_result = $time_stmt->get_result();
        $time_data = $time_result->fetch_assoc();

        $started_at = $time_data["started_at"];

        $time_stmt->close();
        $insert_stmt->close();
    }

    // Check assigned questions
    $assigned_sql = "SELECT COUNT(*) AS assigned_count
                     FROM attempt_questions
                     WHERE attempt_id = ?";

    $assigned_stmt = $conn->prepare($assigned_sql);

    if (!$assigned_stmt) {
        throw new Exception("Unable to check assigned questions");
    }

    $assigned_stmt->bind_param("i", $attempt_id);
    $assigned_stmt->execute();

    $assigned_result = $assigned_stmt->get_result();
    $assigned_data = $assigned_result->fetch_assoc();

    $assigned_count = intval($assigned_data["assigned_count"]);

    if ($assigned_count === 0) {

        // Select random questions
        $random_sql = "SELECT question_id
                       FROM questions
                       WHERE assessment_id = ?
                       ORDER BY RAND()
                       LIMIT ?";

        $random_stmt = $conn->prepare($random_sql);

        if (!$random_stmt) {
            throw new Exception("Unable to select assessment questions");
        }

        $random_stmt->bind_param(
            "ii",
            $assessment_id,
            $required_questions
        );

        $random_stmt->execute();
        $random_result = $random_stmt->get_result();

        $selected_questions = [];

        while ($row = $random_result->fetch_assoc()) {
            $selected_questions[] = intval($row["question_id"]);
        }

        $random_stmt->close();

        if (count($selected_questions) < $required_questions) {
            throw new Exception(
                "Not enough questions available for this assessment"
            );
        }

        // Save questions and display order
        $save_sql = "INSERT INTO attempt_questions
                     (attempt_id, question_id, display_order)
                     VALUES (?, ?, ?)";

        $save_stmt = $conn->prepare($save_sql);

        if (!$save_stmt) {
            throw new Exception("Unable to save assigned questions");
        }

        foreach ($selected_questions as $index => $question_id) {

            $display_order = $index + 1;

            $save_stmt->bind_param(
                "iii",
                $attempt_id,
                $question_id,
                $display_order
            );

            if (!$save_stmt->execute()) {
                throw new Exception("Failed to save assigned questions");
            }
        }

        $save_stmt->close();

        $assigned_count = count($selected_questions);

    } elseif ($assigned_count !== $required_questions) {

        throw new Exception(
            "Saved question assignment is incomplete. Please contact the administrator."
        );
    }

    // Commit transaction
    $conn->commit();

    echo json_encode([
        "status" => true,
        "message" => $is_existing_attempt
            ? "Existing assessment attempt resumed successfully"
            : "Assessment started and random questions assigned successfully",
        "attempt" => [
            "attempt_id" => $attempt_id,
            "assessment_id" => $assessment_id,
            "assessment_name" => $assessment["assessment_name"],
            "total_questions" => $required_questions,
            "assigned_questions" => $assigned_count,
            "duration_minutes" => $assessment["duration_minutes"],
            "started_at" => $started_at,
            "attempt_status" => "in_progress"
        ]
    ], JSON_PRETTY_PRINT);

    $stmt->close();
    $check_stmt->close();
    $assigned_stmt->close();

} catch (Throwable $e) {

    $conn->rollback();

    http_response_code(400);

    echo json_encode([
        "status" => false,
        "message" => $e->getMessage()
    ], JSON_PRETTY_PRINT);
}

$conn->close();

?>
