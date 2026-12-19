
<?php
header("Content-Type: application/json");
require_once "../../config/dbconnect.php";
require_once "auth.php";
$admin = requireAdminAuth($conn);
function respond($status, $message, $data = null) {
    echo json_encode([
        "status" => $status,
        "message" => $message,
        "data" => $data
    ]);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    respond(false, "POST method required");
}

$data = json_decode(file_get_contents("php://input"), true);

if (!is_array($data)) {
    respond(false, "Invalid JSON input");
}

$question_id = filter_var(
    $data["question_id"] ?? null,
    FILTER_VALIDATE_INT
);

if (!$question_id || $question_id < 1) {
    respond(false, "Valid question_id is required");
}

$conn->begin_transaction();

try {
    // Check whether question exists
    $stmt = $conn->prepare(
        "SELECT question_id, assessment_id, question_text
         FROM questions
         WHERE question_id = ?
         FOR UPDATE"
    );
    $stmt->bind_param("i", $question_id);
    $stmt->execute();

    $question = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$question) {
        throw new Exception("Question not found");
    }

    // Check whether question is assigned to any attempt
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM attempt_questions
         WHERE question_id = ?"
    );
    $stmt->bind_param("i", $question_id);
    $stmt->execute();

    $assigned = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ((int)$assigned["total"] > 0) {
        throw new Exception(
            "Cannot delete this question because it is already assigned to an assessment attempt"
        );
    }

    // Check whether student answers exist
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total
         FROM student_answers
         WHERE question_id = ?"
    );
    $stmt->bind_param("i", $question_id);
    $stmt->execute();

    $answered = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ((int)$answered["total"] > 0) {
        throw new Exception(
            "Cannot delete this question because student answers are recorded"
        );
    }

    // Delete question
    $stmt = $conn->prepare(
        "DELETE FROM questions WHERE question_id = ?"
    );
    $stmt->bind_param("i", $question_id);
    $stmt->execute();

    if ($stmt->affected_rows !== 1) {
        throw new Exception("Question deletion failed");
    }

    $stmt->close();

    $conn->commit();

    respond(true, "Question deleted successfully", [
        "question_id" => (int)$question_id,
        "assessment_id" => (int)$question["assessment_id"],
        "question_text" => $question["question_text"]
    ]);

} catch (Exception $e) {
    $conn->rollback();
    respond(false, $e->getMessage());
}
?>
