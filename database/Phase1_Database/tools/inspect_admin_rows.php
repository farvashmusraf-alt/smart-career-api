<?php
$c = new mysqli('127.0.0.1', 'root', '', 'smart_career_phase1_rehearsal');
if ($c->connect_error) die($c->connect_error . PHP_EOL);

$r = $c->query("
    SELECT admin_id, username,
           LENGTH(password) AS password_length,
           SHA2(password, 256) AS password_fingerprint,
           created_at
    FROM admins
    ORDER BY admin_id
");

if (!$r) die($c->error . PHP_EOL);

while ($row = $r->fetch_assoc()) {
    echo json_encode($row, JSON_UNESCAPED_UNICODE) . PHP_EOL;
}
$c->close();
?>
