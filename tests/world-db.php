<?php
require __DIR__ . '/../src/lib.php';
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'labs_records_test') throw new RuntimeException('World integration tests require labs_records_test');
// Rolled back so other suites sharing this database never see these rows.
$db->beginTransaction();
// player => [type, at, xp10]; the window is [100, 200).
$rows = [
    1 => [[3, 50, 1000], [3, 120, 1500], [3, 150, 2500], [3, 200, 9000], [0, 150, 99999]],
    2 => [[3, 110, 4000], [3, 130, 4600], [5, 140, 700]],
    3 => [[5, 60, 300], [5, 90, 500]],
];
foreach ($rows as $id => $xp) foreach ($xp as [$type, $at, $value]) $db->prepare('INSERT INTO xp VALUES (?, ?, ?, 1, ?)')->execute([$id, $type, $at, $value]);
$gained = xp_gained($db, 100, 200);
ksort($gained);
if ($gained !== [3 => 210.0, 5 => 0.0]) throw new RuntimeException('XP gained must count from the last value before the window, ignore first observations, Overall and later rows; got ' . json_encode($gained));
// Yesterday ($day) is frozen only five minutes after midnight; until then it must count live instead of failing.
foreach (['xp', 'world_xp'] as $table) $db->exec("DELETE FROM $table");
$day = 10 * DAY_MS;
foreach ([[$day - DAY_MS, 1000], [$day, 3000], [$day + DAY_MS, 6000]] as [$at, $value]) $db->prepare('INSERT INTO xp VALUES (1, 3, ?, 1, ?)')->execute([$at + 1000, $value]);
$db->prepare('INSERT INTO world_xp VALUES (?, 0, 0), (?, 3, 0)')->execute([$day - DAY_MS, $day - DAY_MS]);
$stats = world_stats($db, $day + DAY_MS + 60000);
if ($stats['today'] !== 300.0 || $stats['week'] !== 500.0 || end($stats['daily']) !== ['at' => $day, 'value' => 200.0]) throw new RuntimeException('Yesterday must count live until it is frozen; got ' . json_encode($stats));
try {world_stats($db, $day + DAY_MS + 400000); throw new LogicException('An unfrozen day after the grace period must fail');}
catch (RuntimeException $e) {if (!str_contains($e->getMessage(), 'no frozen world XP')) throw $e;}
$db->rollBack();
// Same samples as the XP/hr case in chart.mjs, so server and player p75s agree; a far-future window sees only these rows.
$now = 4102444800000 + 7 * 3600000; $hr = 3600000; $base = $now - DAY_MS - $hr / 2;
foreach ([[0, 0], [$hr / 2, 150000], [$hr, 150000], [2 * $hr, 450000], [5 * $hr, 480000], [5 * $hr + $hr / 4, 505000]] as [$at, $value]) $db->prepare('INSERT INTO xp VALUES (999999, 3, ?, 1, ?)')->execute([$base + $at, $value]);
try {
    refresh_xp_rates($db, $now);
    $rates = fetch_rows($db, "SELECT type, p75 FROM xp_rates WHERE period = '24h'");
    if ($rates !== [['type' => 3, 'p75' => 30000.0]]) throw new RuntimeException('Server p75 must use the same gaps as the player chart; got ' . json_encode($rates));
} finally {
    $db->exec('DELETE FROM xp WHERE player_id = 999999');
    $db->exec('DELETE FROM xp_rates');
}
echo "World XP: gains in a window, the unfrozen day after midnight and server XP/hr p75 passed\n";
