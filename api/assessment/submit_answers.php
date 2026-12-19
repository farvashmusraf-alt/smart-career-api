
<?php
header("Content-Type: application/json");

require_once "../../config/dbconnect.php";
require_once "../../config/student_auth.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

// Verify login token and get student ID
$studentAuth = requireStudentAuth($conn);
$student_id = intval($studentAuth["student_id"]);

// Read JSON input
$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);
    exit;
}

$attempt_id = filter_var(
    $data["attempt_id"] ?? null,
    FILTER_VALIDATE_INT
);

$answers = $data["answers"] ?? [];

if (!$attempt_id || $attempt_id <= 0 ||
    !is_array($answers) || count($answers) == 0) {

    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Valid attempt ID and answers are required"
    ]);
    exit;
}

try {

    $conn->begin_transaction();

    // Verify attempt ownership and lock the attempt
    $sql = "SELECT
                aa.attempt_id,
                aa.assessment_id,
                aa.status,
                a.total_questions,
                a.duration_minutes,
                TIMESTAMPDIFF(SECOND, aa.started_at, NOW()) AS elapsed_seconds
            FROM assessment_attempts aa
            INNER JOIN assessments a
                ON aa.assessment_id = a.assessment_id
            WHERE aa.attempt_id = ?
              AND aa.student_id = ?
            FOR UPDATE";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ii", $attempt_id, $student_id);
    $stmt->execute();

    $attempt_result = $stmt->get_result();

    if ($attempt_result->num_rows == 0) {
        throw new Exception("Assessment attempt not found for this student");
    }

    $attempt = $attempt_result->fetch_assoc();

    if ($attempt["status"] !== "in_progress") {
        throw new Exception("This assessment is already submitted");
    }

    $time_taken = max(0, intval($attempt["elapsed_seconds"]));

    // Check assessment duration
    if ($time_taken >= (intval($attempt["duration_minutes"]) * 60)) {

        $timeout = $conn->prepare(
            "UPDATE assessment_attempts
             SET status = 'timed_out', submitted_at = NOW()
             WHERE attempt_id = ? AND student_id = ?"
        );

        $timeout->bind_param("ii", $attempt_id, $student_id);
        $timeout->execute();

        $conn->commit();

        http_response_code(400);
        echo json_encode([
            "status" => false,
            "message" => "Assessment time has expired"
        ], JSON_PRETTY_PRINT);

        $conn->close();
        exit;
    }

    // Count assigned questions
    $count_sql = "SELECT COUNT(*) AS assigned_count
                  FROM attempt_questions
                  WHERE attempt_id = ?";

    $count_stmt = $conn->prepare($count_sql);
    $count_stmt->bind_param("i", $attempt_id);
    $count_stmt->execute();

    $count_result = $count_stmt->get_result();
    $count_data = $count_result->fetch_assoc();

    $assigned_count = intval($count_data["assigned_count"]);

    if ($assigned_count != intval($attempt["total_questions"])) {
        throw new Exception(
            "Assigned question count does not match assessment"
        );
    }

    // Require answers for all assigned questions
    if (count($answers) != $assigned_count) {
        throw new Exception(
            "Please submit answers for all " . $assigned_count . " questions"
        );
    }

    $correct_count = 0;
    $wrong_count = 0;
    $total_score = 0;
    $submitted_questions = [];

    // Verify each question belongs to this attempt
    $check_question = $conn->prepare(
        "SELECT q.question_id, q.correct_answer, q.marks
         FROM attempt_questions aq
         INNER JOIN questions q
            ON aq.question_id = q.question_id
         WHERE aq.attempt_id = ?
           AND aq.question_id = ?
           AND q.assessment_id = ?"
    );

    // Save answers
    $insert_answer = $conn->prepare(
        "INSERT INTO student_answers
         (attempt_id, question_id, selected_answer, is_correct, answered_at)
         VALUES (?, ?, ?, ?, NOW())"
    );

    foreach ($answers as $answer) {

        if (!is_array($answer)) {
            throw new Exception("Invalid answer format");
        }

        $question_id = filter_var(
            $answer["question_id"] ?? null,
            FILTER_VALIDATE_INT
        );

        $selected_answer = strtoupper(
            trim($answer["selected_answer"] ?? "")
        );

        if (!$question_id || $question_id <= 0 ||
            !in_array($selected_answer, ["A", "B", "C", "D"], true)) {

            throw new Exception("Invalid question ID or answer");
        }

        // Prevent duplicate question answers
        if (in_array($question_id, $submitted_questions, true)) {
            throw new Exception("Duplicate question submitted");
        }

        $submitted_questions[] = $question_id;

        $check_question->bind_param(
            "iii",
            $attempt_id,
            $question_id,
            $attempt["assessment_id"]
        );

        $check_question->execute();

        $question_result = $check_question->get_result();

        if ($question_result->num_rows == 0) {
            throw new Exception(
                "Question ID " . $question_id .
                " is not assigned to this assessment attempt"
            );
        }

        $question = $question_result->fetch_assoc();

        $is_correct = (
            $selected_answer === strtoupper($question["correct_answer"])
        ) ? 1 : 0;

        if ($is_correct === 1) {
            $correct_count++;
            $total_score += intval($question["marks"]);
        } else {
            $wrong_count++;
        }

        $insert_answer->bind_param(
            "iisi",
            $attempt_id,
            $question_id,
            $selected_answer,
            $is_correct
        );

        $insert_answer->execute();
    }

    // Calculate percentage
    $total_questions = $assigned_count;

    $percentage = ($correct_count / $total_questions) * 100;

    // Complete assessment attempt
    $update_attempt = $conn->prepare(
        "UPDATE assessment_attempts
         SET status = 'completed', submitted_at = NOW()
         WHERE attempt_id = ?
           AND student_id = ?
           AND status = 'in_progress'"
    );

    $update_attempt->bind_param(
        "ii",
        $attempt_id,
        $student_id
    );

    $update_attempt->execute();

    if ($update_attempt->affected_rows != 1) {
        throw new Exception("Unable to complete assessment attempt");
    }

    // Insert assessment result
    $insert_result = $conn->prepare(
        "INSERT INTO assessment_results
         (attempt_id, total_questions, correct_answers, wrong_answers,
          total_score, percentage, time_taken, completed_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
    );

    $insert_result->bind_param(
        "iiiiidi",
        $attempt_id,
        $total_questions,
        $correct_count,
        $wrong_count,
        $total_score,
        $percentage,
        $time_taken
    );

    $insert_result->execute();

    $result_id = $conn->insert_id;

    $conn->commit();

    echo json_encode([
        "status" => true,
        "message" => "Assessment submitted successfully",
        "result" => [
            "result_id" => $result_id,
            "attempt_id" => $attempt_id,
            "total_questions" => $total_questions,
            "correct_answers" => $correct_count,
            "wrong_answers" => $wrong_count,
            "total_score" => $total_score,
            "percentage" => round($percentage, 2),
            "time_taken_seconds" => $time_taken
        ]
    ], JSON_PRETTY_PRINT);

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
