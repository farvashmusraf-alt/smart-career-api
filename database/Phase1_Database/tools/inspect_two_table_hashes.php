<?php
$c = new mysqli('127.0.0.1', 'root', '', 'smart_career_phase1_rehearsal');
if ($c->connect_error) die($c->connect_error . PHP_EOL);

$sql = file_get_contents(__DIR__ . '/verify_restore_fingerprints.sql');
if (!$sql || !$c->multi_query($sql)) die("SQL ERROR: " . $c->error . PHP_EOL);

$restore = [];
do {
    $r = $c->store_result();
    if ($r) {
        while ($row = $r->fetch_assoc()) {
            if (isset($row['table_name'])) {
                $restore[$row['table_name']] = $row['fingerprint'];
            }
        }
        $r->free();
    }
} while ($c->more_results() && $c->next_result());

if ($c->errno) die("RESULT ERROR: " . $c->error . PHP_EOL);

$r = $c->query("
    SELECT b.table_name, b.row_count AS baseline_rows,
           b.fingerprint AS baseline_hash,
           v.row_count AS current_rows,
           v.fingerprint AS view_hash
    FROM migration_baseline_v2 b
    JOIN v_migration_fingerprints v USING (table_name)
    WHERE b.table_name IN ('admins', 'admin_tokens')
    ORDER BY b.table_name
");

while ($row = $r->fetch_assoc()) {
    $name = $row['table_name'];
    echo PHP_EOL . "TABLE: " . $name . PHP_EOL;
    echo "Baseline rows: " . $row['baseline_rows'] . PHP_EOL;
    echo "Current rows:  " . $row['current_rows'] . PHP_EOL;
    echo "Baseline hash: " . $row['baseline_hash'] . PHP_EOL;
    echo "View hash:     " . $row['view_hash'] . PHP_EOL;
    echo "Restore hash:  " . ($restore[$name] ?? 'MISSING') . PHP_EOL;
}
$c->close();
?>
