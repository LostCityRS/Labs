<?php
require __DIR__ . '/../src/lib.php';
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'labs_records_test') throw new RuntimeException('Callback tests require labs_records_test');
$db->exec(file_get_contents(__DIR__ . '/../callbacks.sql'));
$add = $db->prepare("INSERT INTO callbacks (username,payload,is_logout,received_at) VALUES ('forktest',?,?,FROM_UNIXTIME(?))");
foreach ([20000, 21000] as $i => $value) {
    $add->execute([json_encode([['type' => 0, 'level' => 35, 'value' => $value, 'rank' => 1]]), $i, time() - 60 + $i]);
}
putenv('LABS_2005_DSN=' . getenv('LABS_DB_DSN'));
putenv('LABS_DB_DSN=invalid:');
for ($run = 1; $run <= 2; $run++) {
    passthru(PHP_BINARY . ' ' . escapeshellarg(__DIR__ . '/../src/callbacks.php') . ' --2005', $status);
    if ($status !== 0) throw new RuntimeException("Importer failed on run $run");
}
if ($db->query('SELECT SUM(applied) FROM callbacks')->fetchColumn() != 2) throw new RuntimeException('Unprocessed callback');
$values = $db->query("SELECT value FROM xp JOIN players ON players.id = player_id WHERE name = 'forktest' ORDER BY at")->fetchAll(PDO::FETCH_COLUMN);
if ($values !== [20000, 21000]) throw new RuntimeException('Lost or replayed XP: ' . json_encode($values));
echo "Callbacks: 2005 database, history and repeat processing passed\n";
