<?php
const ONLINE_VIEWS = ['all' => 'Average', 'split' => 'By day type'];
const DAY_TYPES = ['weekday' => 'Weekday', 'saturday' => 'Saturday', 'sunday' => 'Sunday', 'holiday' => 'Holiday'];
const DAY_MS = 86400000;
const LAMP_VIEWS = ['xp' => 'XP', 'count' => 'Lamps'];
const POPULAR_VIEWS = ['xp' => 'XP', 'sessions' => 'Sessions'];

function stats_options(array $params): array {
    $day = parameter($params, 'day', 'all');
    if (!isset(ONLINE_VIEWS[$day])) throw new InvalidArgumentException("Unknown view: $day");
    $hide = parameter($params, 'hide');
    if ($hide !== '' && array_diff(explode(',', $hide), array_keys(DAY_TYPES))) throw new InvalidArgumentException("Unknown hidden day type: $hide");
    $lamps = parameter($params, 'lamps', 'xp');
    if (!isset(LAMP_VIEWS[$lamps])) throw new InvalidArgumentException("Unknown lamp view: $lamps");
    $popular = parameter($params, 'popular', 'xp');
    if (!isset(POPULAR_VIEWS[$popular])) throw new InvalidArgumentException("Unknown popular skills view: $popular");
    return compact('day', 'hide', 'lamps', 'popular');
}

// Major US and European public holidays as 'm-d' => name.
function holidays(int $year): array {
    // Anonymous Gregorian algorithm for Easter Sunday.
    $a = $year % 19; $b = intdiv($year, 100); $c = $year % 100; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - intdiv($b, 4) - $g + 15) % 30; $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $easter = gmmktime(0, 0, 0, intdiv($h + $l - 7 * $m + 114, 31), ($h + $l - 7 * $m + 114) % 31 + 1, $year);
    $on = fn(string $rule) => gmdate('m-d', strtotime("$rule $year 00:00 UTC"));
    return ['01-01' => "New Year's Day", gmdate('m-d', $easter - 2 * 86400) => 'Good Friday', gmdate('m-d', $easter + 86400) => 'Easter Monday', '05-01' => 'May Day', $on('last monday of may') => 'Memorial Day (US)', '07-04' => 'Independence Day (US)', $on('first monday of september') => 'Labor Day (US)', $on('fourth thursday of november') => 'Thanksgiving (US)', '12-24' => 'Christmas Eve', '12-25' => 'Christmas Day', '12-26' => 'Boxing Day', '12-31' => "New Year's Eve"];
}
function day_type(int $day): string {
    if (isset(holidays((int) gmdate('Y', intdiv($day, 1000)))[gmdate('m-d', intdiv($day, 1000))])) return 'holiday';
    return ['6' => 'saturday', '0' => 'sunday'][gmdate('w', intdiv($day, 1000))] ?? 'weekday';
}
function online_count(string $title, int $year): int {
    preg_match("/([0-9,]+) of them on {$year}Scape!/", $title, $match) ?: throw new RuntimeException("Missing {$year}Scape player count on /title");
    return (int) str_replace(',', '', $match[1]);
}

// Average players online per UTC hour, overall and per day type; 'days' counts the distinct days behind each hour.
function online_by_hour(PDO $db): array {
    $hours = [];
    foreach (fetch_rows($db, 'SELECT FLOOR(at / 86400000) * 86400000 AS day, FLOOR(MOD(at, 86400000) / 3600000) AS hour, SUM(players) AS players, COUNT(*) AS samples FROM online GROUP BY day, hour') as $r) {
        foreach (['all', day_type((int) $r['day'])] as $type) {
            $h = &$hours[$type][(int) $r['hour']];
            $h['players'] = ($h['players'] ?? 0) + $r['players']; $h['samples'] = ($h['samples'] ?? 0) + $r['samples']; $h['days'] = ($h['days'] ?? 0) + 1;
            unset($h);
        }
    }
    return array_map(function ($byHour) {ksort($byHour); return array_map(fn($h) => ['value' => $h['players'] / $h['samples'], 'days' => $h['days']], $byHour);}, $hours);
}

// XP gained per skill for xp rows in [$from, $to); a skill's first observation has no previous value and adds nothing.
// XP never decreases, so each player's gains telescope to their highest value minus the last one before $from;
// one lookup per player and skill instead of one per row keeps /stats fast.
function xp_gained(PDO $db, int $from, int $to): array {
    return array_map('floatval', array_column(fetch_rows($db, 'SELECT t.type, SUM(t.hi - COALESCE((SELECT p.value FROM xp p WHERE p.player_id = t.player_id AND p.type = t.type AND p.at < ? ORDER BY p.at DESC LIMIT 1), t.lo)) / 10 AS gain FROM (SELECT player_id, type, MAX(value) AS hi, MIN(value) AS lo FROM xp WHERE type > 0 AND at >= ? AND at < ? GROUP BY player_id, type) t GROUP BY t.type', [$from, $from, $to]), 'gain', 'type'));
}

// Freezes each finished UTC day once; type 0 holds the day's total and marks the day as done.
function refresh_world_xp(PDO $db, int $now): void {
    $first = $db->query('SELECT MIN(at) FROM xp')->fetchColumn();
    if ($first === null) return;
    // Same grace as weekly awards: let pre-midnight imports commit first.
    for ($day = intdiv((int) $first, DAY_MS) * DAY_MS; $day + DAY_MS + 300000 <= $now; $day += DAY_MS) {
        if (fetch_rows($db, 'SELECT day FROM world_xp WHERE day = ? AND type = 0', [$day])) continue;
        $gains = xp_gained($db, $day, $day + DAY_MS);
        transaction($db, "freezing world XP for $day", function () use ($db, $day, $gains) {
            $insert = $db->prepare('INSERT INTO world_xp (day, type, gain) VALUES (?, ?, ?)');
            foreach ([0 => array_sum($gains)] + $gains as $type => $gain) $insert->execute([$day, $type, $gain]);
        });
        error_log("Labs: froze world XP for day $day: " . array_sum($gains));
    }
}

// A genie lamp gives 10 XP per level before it is rubbed, so a session's gain (xp10) is that many lamps in a row if each is worth the level the last one reached.
// Chains longer than three were mostly Fishing and Woodcutting training that happened to match.
function lamps_in(int $start, int $gain): int {
    for ($n = 1, $xp = $start; $n <= 3; $n++) if (($xp += min(99, virtual_level($xp / 10)) * 100) - $start === $gain) return $n;
    return 0;
}

// Lamps in sessions that ended in the last 24 hours. Finding each skill's value before the window takes seconds, so cron keeps a copy for /stats.
function refresh_lamps(PDO $db, int $now): void {
    $from = $now - DAY_MS; $lamps = [];
    $start = 'COALESCE(LAG(x.value) OVER w, s.value)';
    foreach (fetch_rows($db, "SELECT * FROM (SELECT x.type, $start AS start, x.value - $start AS gain FROM xp x JOIN (SELECT g.player_id, g.type, (SELECT p.value FROM xp p WHERE p.player_id = g.player_id AND p.type = g.type AND p.at <= ? ORDER BY p.at DESC LIMIT 1) AS value FROM (SELECT DISTINCT player_id, type FROM xp WHERE type > 0 AND at > ? AND at <= ?) g) s ON s.player_id = x.player_id AND s.type = x.type WHERE x.at > ? AND x.at <= ? WINDOW w AS (PARTITION BY x.player_id, x.type ORDER BY x.at)) t WHERE gain > 0", [$from, $from, $now, $from, $now]) as $r) {
        if (!$n = lamps_in((int) $r['start'], (int) $r['gain'])) continue;
        $lamps[$r['type']]['xp'] = ($lamps[$r['type']]['xp'] ?? 0) + $r['gain'] / 10;
        $lamps[$r['type']]['count'] = ($lamps[$r['type']]['count'] ?? 0) + $n;
    }
    transaction($db, 'refreshing lamps', function () use ($db, $lamps) {
        $db->exec('DELETE FROM lamps');
        $insert = $db->prepare('INSERT INTO lamps (type, xp, count) VALUES (?, ?, ?)');
        foreach ($lamps as $type => $l) $insert->execute([$type, $l['xp'], $l['count']]);
    });
    error_log('Labs: refreshed lamps, count=' . array_sum(array_column($lamps, 'count')) . ' xp=' . array_sum(array_column($lamps, 'xp')));
}

// A login session is the gap between two snapshots of a player; it counts for the skill that gained the most EHP in it (Hitpoints is passive, so never).
// Returns session counts per skill for [from, to) and, when $start < $from, for [$start, $from). A player's first snapshot in range is only a baseline.
function main_skills(PDO $db, int $start, int $from, int $to): array {
    $counts = [[], []]; $id = null; $known = []; $snapshot = []; $at = null;
    $close = function () use (&$known, &$snapshot, &$at, &$counts, $from) {
        if ($known) {
            // A skill newly reported (omitted below level 15 before) has no start value, so it cannot show a gain.
            $after = array_intersect_key($snapshot + $known, $known);
            $then = calculate_ehp($known); $gains = [];
            foreach (calculate_ehp($after) as $type => $ehp) if ($type !== 0) $gains[$type] = $ehp - $then[$type];
            $top = array_keys($gains, max($gains))[0] ?? null;
            if ($top !== null && $gains[$top] > 1e-9) $counts[$at >= $from ? 0 : 1][$top] = ($counts[$at >= $from ? 0 : 1][$top] ?? 0) + 1;
        }
        $known = $snapshot + $known; $snapshot = [];
    };
    $query = $db->prepare('SELECT player_id, at, type, value FROM xp WHERE type > 0 AND at >= ? AND at < ? ORDER BY player_id, at, type');
    $query->execute([$start, $to]);
    foreach ($query as $r) {
        if ($id !== $r['player_id'] || $at !== $r['at']) {
            if ($id !== null) $close();
            if ($id !== $r['player_id']) $known = [];
            [$id, $at] = [$r['player_id'], $r['at']];
        }
        $snapshot[$r['type']] = $r['value'];
    }
    if ($id !== null) $close();
    return $counts;
}

// Sessions are classified in one pass over both weeks (it takes seconds), so the hourly cron keeps a copy for /stats; previous is NULL until a full previous week exists.
function refresh_main_skills(PDO $db, int $now): void {
    $today = intdiv($now, DAY_MS) * DAY_MS; $from = $today - 6 * DAY_MS;
    $hasPrevious = previous_week($db, $today) !== null;
    [$current, $previous] = main_skills($db, $hasPrevious ? $today - 13 * DAY_MS : $from, $from, $now + 1);
    transaction($db, 'refreshing main skills', function () use ($db, $current, $previous, $hasPrevious) {
        $db->exec('DELETE FROM main_skills');
        $insert = $db->prepare('INSERT INTO main_skills (type, sessions, previous) VALUES (?, ?, ?)');
        foreach (array_keys($current + $previous) as $type) $insert->execute([$type, $current[$type] ?? 0, $hasPrevious ? $previous[$type] ?? 0 : null]);
    });
    error_log('Labs: refreshed main skills, sessions=' . array_sum($current));
}

// Same gaps as the player XP/hr chart in chart.js: any gain within an hour, weighted by gap length. Binds window start - 1h, start, end.
const XP_GAPS = '(SELECT player_id, type, lvl, at, prev_at, value - prev_value AS gain, at - prev_at AS ms, (value - prev_value) / 10 / ((at - prev_at) / 3600000) AS rate FROM (SELECT player_id, type, at, value, LAG(at) OVER w AS prev_at, LAG(value) OVER w AS prev_value, LAG(level) OVER w AS lvl FROM xp WHERE at >= ? WINDOW w AS (PARTITION BY player_id, type ORDER BY at)) g WHERE at > ? AND at <= ? AND at - prev_at <= 3600000 AND value > prev_value)';

// Spread of the last 30 days' rates within each EHP guide level bracket; a gap belongs to the level it started at.
// Only gaps where the skill earned at least half the XP count, so XP picked up while training something else (Strength while PKing) is not read as a slow method.
function xp_brackets(PDO $db, int $now): array {
    $start = player_xp_start('30d', $now);
    $brackets = []; $args = [$start - 3600000, $start, $now];
    foreach (json_decode(file_get_contents(__DIR__ . '/rates.json'), true, flags: JSON_THROW_ON_ERROR)['skills'] as $skill => $rows) foreach ($rows as $r) {
        $brackets[] = 'SELECT ? AS type, ? AS lo, ? AS hi';
        array_push($args, array_flip(SKILLS)[$skill] ?? throw new RuntimeException("Unknown guide skill $skill"), $r['min_level'], $r['max_level']);
    }
    $q = fn(float $p) => "MIN(CASE WHEN cum >= $p * total THEN rate END)";
    $query = $db->prepare('SELECT type, lo AS min_level, ' . $q(.1) . ' AS p10, ' . $q(.25) . ' AS p25, ' . $q(.5) . ' AS p50, ' . $q(.75) . ' AS p75, ' . $q(.9) . ' AS p90, ' . $q(.99) . ' AS p99, MAX(total) / 3600000 AS hours, COUNT(DISTINCT player_id) AS players FROM (SELECT b.type, b.lo, g.player_id, g.rate, SUM(g.ms) OVER (PARTITION BY b.type, b.lo ORDER BY g.rate) AS cum, SUM(g.ms) OVER (PARTITION BY b.type, b.lo) AS total FROM ' . XP_GAPS . ' g JOIN xp o ON o.player_id = g.player_id AND o.type = 0 AND o.at = g.at JOIN xp p ON p.player_id = g.player_id AND p.type = 0 AND p.at = g.prev_at JOIN (' . implode(' UNION ALL ', $brackets) . ') b ON b.type = g.type AND g.lvl >= b.lo AND (g.lvl < b.hi OR b.hi = 99) WHERE 2 * g.gain >= o.value - p.value) c GROUP BY type, lo');
    $query->execute($args);
    return $query->fetchAll();
}

function refresh_xp_brackets(PDO $db, int $now): void {
    $started = microtime(true);
    $brackets = xp_brackets($db, $now);
    transaction($db, 'refreshing XP brackets', function () use ($db, $brackets) {
        $db->exec('DELETE FROM xp_brackets');
        $insert = $db->prepare('INSERT INTO xp_brackets (type, min_level, p10, p25, p50, p75, p90, p99, hours, players) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($brackets as $b) $insert->execute(array_values($b));
    });
    error_log('Labs: refreshed XP brackets, seconds=' . round(microtime(true) - $started, 2));
}

// XP per skill for the 7 days before the current 7-day window, or null until all of them are frozen.
function previous_week(PDO $db, int $today): ?array {
    $from = $today - 13 * DAY_MS; $to = $today - 6 * DAY_MS;
    if ((int) fetch_rows($db, 'SELECT COUNT(*) AS n FROM world_xp WHERE type = 0 AND day >= ? AND day < ?', [$from, $to])[0]['n'] !== 7) return null;
    return array_map('floatval', array_column(fetch_rows($db, 'SELECT type, SUM(gain) AS gain FROM world_xp WHERE type > 0 AND day >= ? AND day < ? GROUP BY type', [$from, $to]), 'gain', 'type'));
}

function world_stats(PDO $db, int $now): array {
    $today = intdiv($now, DAY_MS) * DAY_MS;
    // refresh_world_xp freezes a day five minutes after it ends, so just after midnight yesterday is still live.
    $frozen = intdiv($now - 300000, DAY_MS) * DAY_MS;
    $first = (int) ($db->query('SELECT MIN(at) FROM xp')->fetchColumn() ?: throw new RuntimeException('No XP history yet'));
    $live = xp_gained($db, $today, $now + 1);
    $days = fetch_rows($db, 'SELECT day AS at, gain AS value FROM world_xp WHERE type = 0 ORDER BY day');
    $missing = (int) (($frozen - intdiv($first, DAY_MS) * DAY_MS) / DAY_MS) - count($days);
    if ($missing > 0) throw new RuntimeException("$missing finished days have no frozen world XP; run refresh");
    $week = $live;
    if ($frozen < $today && !in_array($frozen, array_column($days, 'at'))) {
        $pending = xp_gained($db, $frozen, $today);
        $days[] = ['at' => $frozen, 'value' => array_sum($pending)];
        foreach ($pending as $type => $gain) $week[$type] = ($week[$type] ?? 0) + $gain;
    }
    foreach (fetch_rows($db, 'SELECT type, SUM(gain) AS gain FROM world_xp WHERE type > 0 AND day >= ? GROUP BY type', [$today - 6 * DAY_MS]) as $r) $week[$r['type']] = ($week[$r['type']] ?? 0) + $r['gain'];
    $main = fetch_rows($db, 'SELECT type, sessions, previous FROM main_skills');
    $totals = array_map('floatval', array_column(fetch_rows($db, 'SELECT SUM(value) / 10 AS xp FROM current WHERE type > 0 GROUP BY player_id ORDER BY xp DESC'), 'xp'));
    return [
        'first' => $first,
        'today' => array_sum($live),
        'week' => array_sum($week),
        // The first day started mid-day, so it would read as a slump.
        'daily' => array_values(array_filter($days, fn($d) => $d['at'] > $first)),
        'skills' => $week,
        'players' => count($totals),
        'totals' => $totals,
        'nineties' => array_map('intval', array_column(fetch_rows($db, 'SELECT type, COUNT(*) AS n FROM current WHERE type > 0 AND level >= 99 GROUP BY type'), 'n', 'type')),
        'new99s' => array_map(fn($days) => array_map('intval', array_column(fetch_rows($db, 'SELECT type, COUNT(*) AS n FROM levels WHERE level = 99 AND at >= ? GROUP BY type', [$now - $days * DAY_MS]), 'n', 'type')), [7 => 7, 30 => 30]),
        'previous' => previous_week($db, $today),
        'maxed' => (int) $db->query('SELECT COUNT(*) FROM current WHERE type = 0 AND level >= ' . ((count(SKILLS) - 1) * 99))->fetchColumn(),
        'online' => online_by_hour($db),
        'lamps' => array_column(fetch_rows($db, 'SELECT type, xp, count FROM lamps'), null, 'type'),
        'sessions' => array_map('intval', array_column($main, 'sessions', 'type')),
        'previous_sessions' => $main && $main[0]['previous'] !== null ? array_map('intval', array_column($main, 'previous', 'type')) : null,
    ];
}
