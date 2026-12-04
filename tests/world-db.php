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
$db->rollBack();
if ($gained !== [3 => 210.0, 5 => 0.0]) throw new RuntimeException('XP gained must count from the last value before the window, ignore first observations, Overall and later rows; got ' . json_encode($gained));
echo "World XP: gains in a window passed\n";
