<?php
mysqli_report(MYSQLI_REPORT_OFF);

$c = new mysqli('127.0.0.1', 'root', '', 'smart_career_phase1_rehearsal');
if ($c->connect_error) die("CONNECTION FAILED: " . $c->connect_error . PHP_EOL);

$sql = file_get_contents(__DIR__ . '/verify_restore_fingerprints.sql');
if ($sql === false) die("Could not read verification SQL file." . PHP_EOL);

if (!$c->multi_query($sql)) {
    die("VERIFICATION SQL FAILED: " . $c->error . PHP_EOL);
}

$verification = [];

do {
    $result = $c->store_result();

    if ($result) {
        while ($row = $result->fetch_assoc()) {
            if (isset($row['table_name'], $row['fingerprint'])) {
                $verification[$row['table_name']] = $row['fingerprint'];
            }
        }
        $result->free();
    }
} while ($c->more_results() && $c->next_result());

if ($c->errno) die("SQL RESULT ERROR: " . $c->error . PHP_EOL);

$result = $c->query("SELECT table_name, fingerprint FROM v_migration_fingerprints");
if (!$result) die("VIEW QUERY FAILED: " . $c->error . PHP_EOL);

$view = [];
while ($row = $result->fetch_assoc()) {
    $view[$row['table_name']] = $row['fingerprint'];
}

echo "TABLE | COMPARISON" . PHP_EOL;
echo str_repeat("-", 55) . PHP_EOL;

foreach ($verification as $table => $hash) {
    if (!isset($view[$table])) {
        echo $table . " | MISSING FROM VIEW" . PHP_EOL;
    } elseif ($hash === $view[$table]) {
        echo $table . " | MATCH" . PHP_EOL;
    } else {
        echo $table . " | DIFFERENT" . PHP_EOL;
    }
}

$c->close();
?>
