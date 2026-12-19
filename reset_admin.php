<?php
require __DIR__ . '/config/dbconnect.php';

$newPassword = 'admin';
$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

$stmt = $conn->prepare(
    "UPDATE admins SET password = ? WHERE admin_id = 1 AND username = 'admin'"
);

$stmt->bind_param("s", $hashedPassword);

if ($stmt->execute() && $stmt->affected_rows === 1) {
    echo "SUCCESS: Admin password updated!";
} else {
    echo "Password update failed. Please check the database.";
}

$stmt->close();
?>
