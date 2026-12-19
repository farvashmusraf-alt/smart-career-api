<?php
mysqli_report(MYSQLI_REPORT_OFF);

$c = new mysqli('127.0.0.1', 'root', '', 'smart_career_phase1_rehearsal');

if ($c->connect_error) {
    die("CONNECTION FAILED: " . $c->connect_error . PHP_EOL);
}

$r = $c->query("SELECT table_name, row_count, fingerprint, complete FROM v_migration_fingerprints ORDER BY table_name");

if (!$r) {
    die("QUERY FAILED: " . $c->error . PHP_EOL);
}

while ($row = $r->fetch_assoc()) {
    echo $row['table_name']
        . " | rows=" . $row['row_count']
        . " | complete=" . $row['complete']
        . " | hash=" . $row['fingerprint']
        . PHP_EOL;
}

$c->close();
?>
