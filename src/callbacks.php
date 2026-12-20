<?php
require __DIR__ . '/lib.php';
if (game_year() !== 2005) throw new RuntimeException('Run callbacks.php with --2005');
if (!$db->query("SELECT GET_LOCK('labs_2005.callbacks', 0)")->fetchColumn()) throw new RuntimeException('Another callback importer is running');

$failed = 0;
$rows = fetch_rows($db, 'SELECT id, username, FLOOR(UNIX_TIMESTAMP(received_at)*1000) AS at, payload, is_logout FROM callbacks WHERE applied = 0 ORDER BY id LIMIT 5000');
foreach ($rows as ['id' => $id, 'username' => $name, 'at' => $at, 'payload' => $payload, 'is_logout' => $logout]) {
    try {
        $stats = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        if (!$stats || !array_is_list($stats)) throw new RuntimeException('Missing hiscores');
        // Retrying after a crash must not apply a logout twice.
        transaction($db, "callback $id for $name", function () use ($db, $id, $name, $stats, $at, $logout) {
            import_once($db, safe_name($name), $stats, (int) $at, (bool) $logout);
            $db->prepare('UPDATE callbacks SET applied = 1 WHERE id = ?')->execute([$id]);
        });
    } catch (Throwable $e) {
        error_log("Labs 2005 callback $id for $name: $e");
        $failed++;
    }
}
if ($rows) error_log('Labs 2005 callbacks: received=' . count($rows) . " failed=$failed");
if ($failed) exit(1);
