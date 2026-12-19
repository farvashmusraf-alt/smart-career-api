
<?php
header("Content-Type: application/json");

require_once "../../config/dbconnect.php";

// Allow POST requests only
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "status" => false,
        "message" => "Only POST method is allowed"
    ]);
    exit;
}

// Get JSON input
$data = json_decode(file_get_contents("php://input"), true);

// Validate JSON input
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Invalid JSON input"
    ]);
    exit;
}

// Get input values
$name = trim($data["student_name"] ?? "");
$email = trim($data["email"] ?? "");
$password = $data["password"] ?? "";

// Validate required fields
if ($name === "" || $email === "" || !is_string($password) || $password === "") {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "All fields are required"
    ]);
    exit;
}

// Validate email
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Invalid email address"
    ]);
    exit;
}

// Validate password length
if (strlen($password) < 8) {
    http_response_code(400);
    echo json_encode([
        "status" => false,
        "message" => "Password must contain at least 8 characters"
    ]);
    exit;
}

// Check existing email
$check = $conn->prepare(
    "SELECT student_id FROM students WHERE email = ?"
);

if (!$check) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Registration service error"
    ]);
    exit;
}

$check->bind_param("s", $email);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    http_response_code(409);
    echo json_encode([
        "status" => false,
        "message" => "Email already registered"
    ]);
    $check->close();
    $conn->close();
    exit;
}
$check->close();

// Hash password
$hashedPassword = password_hash($password, PASSWORD_DEFAULT);

// Insert student
$stmt = $conn->prepare(
    "INSERT INTO students (student_name, email, password)
     VALUES (?, ?, ?)"
);

if (!$stmt) {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Registration service error"
    ]);
    $conn->close();
    exit;
}

$stmt->bind_param("sss", $name, $email, $hashedPassword);

if ($stmt->execute()) {
    http_response_code(201);
    echo json_encode([
        "status" => true,
        "message" => "Student registered successfully",
        "student_id" => $stmt->insert_id
    ]);
} else {
    http_response_code(500);
    echo json_encode([
        "status" => false,
        "message" => "Registration failed"
    ]);
}

$stmt->close();
$conn->close();
?>
