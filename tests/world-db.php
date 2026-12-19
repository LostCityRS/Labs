<?php
require __DIR__ . '/../src/lib.php';
if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'labs_records_test') throw new RuntimeException('World integration tests require labs_records_test');
// Rolled back so other suites sharing this database never see these rows.
$db->beginTransaction();
$db->exec('INSERT INTO daily_observed VALUES (100,42), (200,42), (200,57), (400,42)');
$history = observation_history($db, [['at' => 100], ['at' => 200], ['at' => 300], ['at' => 400]]);
sort($history[200]);
if ($history !== [100 => [[0,1]], 200 => [[0,1],[100,1]], 300 => [], 400 => [[200,1]]]) throw new RuntimeException('Distinct chart needs first and repeat observations, including empty days');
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
// Same samples as the XP/hr case in chart.mjs; a far-future window sees only these rows.
$now = 4102444800000 + 7 * 3600000; $hr = 3600000; $base = $now - DAY_MS - $hr / 2;
// Overall matches Strength except in the last gap, where another skill earned most of the XP.
foreach ([[0, 0, 0], [$hr / 2, 150000, 150000], [$hr, 150000, 150000], [2 * $hr, 450000, 450000], [5 * $hr, 480000, 480000], [5 * $hr + $hr / 4, 505000, 605000]] as [$at, $value, $overall]) $db->prepare('INSERT INTO xp VALUES (999999, 3, ?, 1, ?), (999999, 0, ?, 1, ?)')->execute([$base + $at, $value, $base + $at, $overall]);
try {
    refresh_xp_brackets($db, $now);
    // Every sample is level 1, so all land in Strength's first guide bracket.
    $brackets = fetch_rows($db, 'SELECT * FROM xp_brackets');
    if ($brackets !== [['type' => 3, 'min_level' => 1, 'p10' => 30000.0, 'p25' => 30000.0, 'p50' => 30000.0, 'p75' => 30000.0, 'p90' => 30000.0, 'p99' => 30000.0, 'hours' => 1.5, 'players' => 1]]) throw new RuntimeException('Guide brackets must hold the time-weighted spread of gaps where the skill earned most of the XP; got ' . json_encode($brackets));
} finally {
    $db->exec('DELETE FROM xp WHERE player_id = 999999');
    $db->exec('DELETE FROM xp_brackets');
}
// 111,600 XP is level 50, and the first lamp reaches 51; 1,000 XP is level 9, and the fourth lamp would be the first at level 10.
if ([lamps_in(1116000, 10100), lamps_in(10000, 900), lamps_in(10000, 2800), lamps_in(10000, 3800), lamps_in(10000, 1000)] !== [2, 1, 3, 0, 0]) throw new RuntimeException('Lamp chains must use the level each lamp started at and stop at three');
$now = 4102444800000 + 30 * DAY_MS; $from = $now - DAY_MS;
// player => [type, at, xp10]: a lamp counts from the value before the window or the previous in-window row, never from a first observation or after $now.
$rows = [
    999991 => [[21, $from - 1000, 1116000], [21, $from + 1000, 1126100], [6, $from - 1000, 10000], [6, $from + 1000, 10900], [6, $from + 2000, 23240]],
    999992 => [[6, $from + 1000, 10000], [6, $from + 3000, 10900], [6, $now + 1, 11800]],
    999993 => [[15, $from + 1000, 500000], [15, $from - 1000, 495799]],
];
foreach ($rows as $id => $xp) foreach ($xp as [$type, $at, $value]) $db->prepare('INSERT INTO xp VALUES (?, ?, ?, 1, ?)')->execute([$id, $type, $at, $value]);
try {
    refresh_lamps($db, $now);
    $lamps = fetch_rows($db, 'SELECT type, xp, count FROM lamps ORDER BY type');
    if ($lamps !== [['type' => 6, 'xp' => 180.0, 'count' => 2], ['type' => 21, 'xp' => 1010.0, 'count' => 2]]) throw new RuntimeException('Lamps must count sessions ending in the last 24 hours; got ' . json_encode($lamps));
} finally {
    $db->exec('DELETE FROM xp WHERE player_id IN (999991, 999992, 999993)');
    $db->exec('DELETE FROM lamps');
}
// Sessions are classified by the skill with the most EHP gained: Hitpoints is passive and only gaining it counts for nothing, and a player's first snapshot is just a baseline.
$now = 30 * DAY_MS + 3600000; $today = 30 * DAY_MS; $from = $today - 6 * DAY_MS; $first = $today - 13 * DAY_MS;
// player => [at, strength, hitpoints, woodcutting] in xp10
$snapshots = [
    1 => [[$first + 1000, 100000, 100000, 100000], [$first + 2000, 100000, 120000, 150000], [$from + 1000, 100000, 120000, 150000], [$from + 2000, 300000, 130000, 150100], [$from + 3000, 300000, 200000, 150100]],
    2 => [[$from + 1000, 0, 0, 0], [$from + 2000, 0, 0, 50000], [$from + 3000, 0, 0, 50000]],
    3 => [[$from + 1000, 0, 0, 0]],
];
foreach ($snapshots as $id => $rows) foreach ($rows as [$at, $str, $hp, $wc]) $db->prepare('INSERT INTO xp VALUES (?, 3, ?, 1, ?), (?, 4, ?, 1, ?), (?, 9, ?, 1, ?)')->execute([$id, $at, $str, $id, $at, $hp, $id, $at, $wc]);
$db->exec('DELETE FROM world_xp');
$main = fn() => json_encode(fetch_rows($db, 'SELECT type, sessions, previous FROM main_skills ORDER BY type'));
refresh_main_skills($db, $now);
if ($main() !== json_encode([['type' => 3, 'sessions' => 1, 'previous' => null], ['type' => 9, 'sessions' => 1, 'previous' => null]])) throw new RuntimeException('Sessions must count for their top-EHP skill and skip Hitpoints-only and unchanged ones; got ' . $main());
// A full previous week turns on the comparison, and its first snapshot per player is a baseline too.
for ($day = $first; $day < $from; $day += DAY_MS) $db->prepare('INSERT INTO world_xp VALUES (?, 0, 0)')->execute([$day]);
refresh_main_skills($db, $now);
if ($main() !== json_encode([['type' => 3, 'sessions' => 1, 'previous' => 0], ['type' => 9, 'sessions' => 1, 'previous' => 1]])) throw new RuntimeException('Previous-week sessions must come from the 7 days before the window; got ' . $main());
$db->exec('DELETE FROM xp WHERE player_id IN (1, 2, 3)');
$db->exec('DELETE FROM world_xp');
$db->exec('DELETE FROM main_skills');
echo "World XP: gains in a window, the unfrozen day after midnight, XP/hr guide brackets, lamps and session main skills passed\n";
