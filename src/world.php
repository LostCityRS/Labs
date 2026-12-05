<?php
const ONLINE_VIEWS = ['all' => 'Average', 'split' => 'By day type'];
const DAY_TYPES = ['weekday' => 'Weekday', 'saturday' => 'Saturday', 'sunday' => 'Sunday', 'holiday' => 'Holiday'];
const DAY_MS = 86400000;

function online_options(array $params): array {
    $day = parameter($params, 'day', 'all');
    if (!isset(ONLINE_VIEWS[$day])) throw new InvalidArgumentException("Unknown view: $day");
    $hide = parameter($params, 'hide');
    if ($hide !== '' && array_diff(explode(',', $hide), array_keys(DAY_TYPES))) throw new InvalidArgumentException("Unknown hidden day type: $hide");
    return compact('day', 'hide');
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

function refresh_xp_rates(PDO $db, int $now): void {
    $started = microtime(true);
    $p75 = $db->prepare('SELECT type, MIN(rate) AS p75 FROM (SELECT type, rate, SUM(ms) OVER (PARTITION BY type ORDER BY rate) AS cum, SUM(ms) OVER (PARTITION BY type) AS total FROM ' . XP_GAPS . ' s) c WHERE cum >= 0.75 * total GROUP BY type');
    $rates = [];
    foreach (array_keys(PERIODS) as $period) {
        $start = player_xp_start($period, $now);
        $p75->execute([$start - 3600000, $start, $now]);
        $rates[$period] = $p75->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    $brackets = xp_brackets($db, $now);
    transaction($db, 'refreshing XP rates', function () use ($db, $rates, $brackets) {
        $db->exec('DELETE FROM xp_rates');
        $insert = $db->prepare('INSERT INTO xp_rates (period, type, p75) VALUES (?, ?, ?)');
        foreach ($rates as $period => $types) foreach ($types as $type => $rate) $insert->execute([$period, $type, $rate]);
        $db->exec('DELETE FROM xp_brackets');
        $insert = $db->prepare('INSERT INTO xp_brackets (type, min_level, p10, p25, p50, p75, p90, p99, hours, players) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($brackets as $b) $insert->execute(array_values($b));
    });
    error_log('Labs: refreshed XP rates, seconds=' . round(microtime(true) - $started, 2));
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
    ];
}
