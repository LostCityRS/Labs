<?php
const SKILLS = [0 => 'Overall', 1 => 'Attack', 2 => 'Defence', 3 => 'Strength', 4 => 'Hitpoints', 5 => 'Ranged', 6 => 'Prayer', 7 => 'Magic', 8 => 'Cooking', 9 => 'Woodcutting', 10 => 'Fletching', 11 => 'Fishing', 12 => 'Firemaking', 13 => 'Crafting', 14 => 'Smithing', 15 => 'Mining', 16 => 'Herblore', 17 => 'Agility', 18 => 'Thieving', 21 => 'Runecrafting'];
const MEMBER_SKILLS = [10, 16, 17, 18];
const PERIODS = ['24h' => 86400000, '7d' => 604800000, '30d' => 2592000000];
const RECORDS = ['6h' => 21600000, '24h' => 86400000];
require_once __DIR__ . '/ehp.php';
require_once __DIR__ . '/hiscores.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/clans.php';
require_once __DIR__ . '/world.php';
require_once __DIR__ . '/cards.php';
require_once __DIR__ . '/youtube.php';
require_once __DIR__ . '/polls.php';
require_once __DIR__ . '/similar.php';
require_once __DIR__ . '/visitors.php';
require_once __DIR__ . '/pkers.php';

function world_prefix(): string {
    return preg_match('~^/2004(?:/|\?|$)~', $_SERVER['REQUEST_URI'] ?? '') ? '/2004' : '';
}

function game_year(): int {
    if (!isset($_SERVER['REQUEST_URI'])) return in_array('--2005', $_SERVER['argv'], true) ? 2005 : 2004;
    // The legacy and explicit 2004 callbacks share ingest.php. 2005 goes through the durable inbox.
    return world_prefix() || basename($_SERVER['SCRIPT_FILENAME']) === 'ingest.php' ? 2004 : 2005;
}

function parameter(array $params, string $key, string $default = ''): string {
    $value = $params[$key] ?? $default;
    return is_string($value) ? $value : throw new InvalidArgumentException("Invalid parameter: $key");
}

function safe_name(string $name): string {
    $name = strtolower(str_replace(' ', '_', trim($name)));
    return preg_match('/^[a-z0-9_]{1,12}$/', $name) ? $name : throw new InvalidArgumentException("Invalid username: $name");
}

function page_state(string $uri, array $params, int $now): array {
    $path = parse_url($uri, PHP_URL_PATH);
    if (!is_string($path)) throw new InvalidArgumentException('Invalid URL');
    $path = '/' . trim(rawurldecode($path), '/');
    $parts = explode('/', substr($path, 1));
    $view = match ($parts[0]) {'' , 'home' => 'home', 'hiscores', 'records', 'players', 'player', 'settings', 'clans', 'stats', 'youtube', 'pkers' => $parts[0], 'guides' => 'guides', default => throw new OutOfBoundsException('Page not found')};
    if (($view === 'guides' && $parts !== ['guides', 'ehp']) || ($view === 'player' && (count($parts) < 2 || count($parts) > 3)) || ($view === 'records' && count($parts) > 2) || ($view === 'clans' && (count($parts) > 2 || (isset($parts[1]) && !isset(CLANS[$parts[1]])))) || (in_array($view, ['home', 'hiscores', 'players', 'settings', 'stats', 'youtube', 'pkers']) && count($parts) !== 1)) throw new OutOfBoundsException('Page not found');
    $clan = $view === 'clans' ? $parts[1] ?? null : null;
    if ($view === 'clans' && $clan === null) unset($params['period']);
    $period = parameter($params, 'period', $view === 'clans' ? '7d' : '24h');
    if (!isset(PERIODS[$period])) throw new InvalidArgumentException("Unknown period: $period");
    $rankPage = $view === 'records' && ($parts[1] ?? null) === 'rank';
    $defaultSkill = match ($view) {'player' => $parts[2] ?? 'Overall', 'records' => $rankPage ? 'Overall' : ($parts[1] ?? 'Overall'), 'guides' => 'Agility', default => 'Overall'};
    $skill = parameter($params, 'skill', $defaultSkill);
    $type = array_search($skill, SKILLS, true);
    if ($type === false || ($view === 'guides' && $type === 0)) throw new InvalidArgumentException("Unknown skill: $skill");
    if ($view === 'hiscores' && $type !== 0) throw new InvalidArgumentException('Hiscores use overall views, not individual skills');
    $name = $view === 'player' ? safe_name($parts[1]) : '';
    $chart = $view === 'player' ? parameter($params, 'chart', 'xp') : 'xp';
    if (!in_array($chart, ['xp', 'rate'], true)) throw new InvalidArgumentException("Unknown chart: $chart");
    $section = $view === 'records' ? parameter($params, 'section', $rankPage ? 'rank' : (isset($parts[1]) || array_key_exists('skill', $params) ? 'xp' : 'achievements')) : null;
    if ($view === 'records' && !in_array($section, ['achievements', 'rank', 'xp'], true)) throw new InvalidArgumentException('Unknown records section');
    $canonical = match ($view) {'home' => '/', 'player' => '/player/' . $name . (isset($parts[2]) ? '/' . $skill : ''), 'records' => match ($section) {'achievements' => '/records', 'rank' => '/records/rank', 'xp' => '/records/' . $skill}, 'guides' => '/guides/ehp', 'clans' => '/clans' . ($clan === null ? '' : '/' . $clan), default => '/' . $view};
    if ($view === 'records') unset($params['period'], $params['skill'], $params['section']);
    // Links from before Pure and F2P used skiller=0/1; the changed query redirects them.
    if ($view === 'hiscores' && array_key_exists('skiller', $params)) {
        $skiller = parameter($params, 'skiller'); unset($params['skiller']);
        if ($skiller === '1') $params['account'] = 'skiller'; elseif ($skiller !== '0') throw new InvalidArgumentException('Invalid hiscores filter: skiller');
    }
    $query = http_build_query($params);
    // Shared links must identify the selected view, not the unfiltered default.
    $shareQuery = http_build_query(array_intersect_key($params, array_flip(['period', 'skill', 'section', 'board', 'account', 'metric', 'scale', 'day', 'hide', 'lamps', 'popular', 'page', 'combat', 'chart'])));
    $share = $canonical . ($shareQuery === '' ? '' : '?' . $shareQuery);
    return compact('view', 'period', 'skill', 'type', 'name', 'chart', 'now', 'canonical', 'clan', 'section', 'share', 'query') + ($view === 'hiscores' ? hiscore_options($params) : []) + ($view === 'clans' ? clan_options($params, $clan === null) : []) + ($view === 'stats' ? stats_options($params) : []) + ($view === 'pkers' ? ['combat' => pker_combat($params)] : []);
}

function fetch_rows(PDO $db, string $sql, array $args = []): array {
    $query = $db->prepare($sql);
    $query->execute($args);
    return $query->fetchAll();
}

function track_player(PDO $db, string $name, int $now): ?int {
    $get = function (array $headers, bool $retry = true) use ($name, &$get) {
        // Cloudflare caches this route regardless of x-api-key, so each request needs its own URL: a cached keyed reply never enrolls the player.
        $url = 'https://' . game_year() . ".lostcity.rs/api/hiscores/player/$name?t=" . bin2hex(random_bytes(8));
        $body = file_get_contents($url, false, stream_context_create(['http' => ['header' => $headers, 'timeout' => 15]]));
        if ($body === false && $retry && str_contains($http_response_header[0] ?? '', ' 429 ')) {sleep(2); return $get($headers, false);}
        if (preg_grep('/^cf-cache-status: *HIT/i', $http_response_header ?? [])) throw new RuntimeException("Fetching $url was served from Cloudflare's cache");
        return $body === false ? throw new RuntimeException("Fetching $url failed: " . ($http_response_header[0] ?? 'no response')) : $body;
    };
    $stats = json_decode($get([]) ?: throw new RuntimeException("Hiscores lookup for $name returned nothing"), true, flags: JSON_THROW_ON_ERROR);
    if (!$stats) return null;
    // Only players the hiscores know are subscribed to logout callbacks by the keyed lookup.
    sleep(2);
    $get(['x-api-key: ' . (getenv('LABS_API_KEY') ?: throw new RuntimeException('LABS_API_KEY is not set'))]);
    return import_stats($db, $name, $stats, $now);
}

function player_xp_start(string $period, int $now): int {
    return $period === '24h' ? $now - DAY_MS : intdiv($now, DAY_MS) * DAY_MS - PERIODS[$period] + DAY_MS;
}

// Group repeat observations by their previous day. This keeps account IDs off the page
// without building a matrix for every possible selection as history grows.
function observation_history(PDO $db, array $days): array {
    if (!$days) return [];
    $history = array_fill_keys(array_column($days, 'at'), []);
    $rows = $db->prepare('SELECT day, prev, COUNT(*) AS n FROM (
        SELECT day, LAG(day) OVER (PARTITION BY player_id ORDER BY day) AS prev
        FROM daily_observed WHERE day BETWEEN ? AND ?
    ) observations GROUP BY day, prev');
    $rows->execute([array_key_first($history), array_key_last($history)]);
    foreach ($rows as $r) {
        if (isset($history[$r['day']])) $history[$r['day']][] = [(int) $r['prev'], (int) $r['n']];
    }
    return $history;
}

function player_xp_history(PDO $db, int $player, int $type, string $period, int $now): array {
    $start = player_xp_start($period, $now);
    $baseline = fetch_rows($db, 'SELECT type, at, value FROM xp WHERE player_id = ? AND type = ? AND at < ? ORDER BY at DESC LIMIT 1', [$player, $type, $start]);
    return array_merge($baseline, fetch_rows($db, 'SELECT type, at, value FROM xp WHERE player_id = ? AND type = ? AND at >= ? AND at <= ? ORDER BY at', [$player, $type, $start, $now]));
}

function get_data(PDO $db, array $params, int $now, bool $playerChart = false) {
    $period = parameter($params, 'period', '24h');
    $type = filter_var(parameter($params, 'type', '0'), FILTER_VALIDATE_INT);
    if (!isset(PERIODS[$period])) throw new InvalidArgumentException("Unknown period: $period");
    if ($type === false || !isset(SKILLS[$type])) throw new InvalidArgumentException('Unknown skill type');
    $fetch = fn(string $sql, array $args = []) => fetch_rows($db, $sql, $args);
    return match (parameter($params, 'q')) {
        'home' => [
            'gainers' => $fetch('SELECT name, gain FROM gains JOIN players ON id = player_id WHERE period = ? AND type = ? ORDER BY gain DESC LIMIT 10', [$period, $type]),
            'newest' => $fetch('SELECT name, first_seen, c.level FROM players JOIN current c ON c.player_id = id AND c.type = 0 ORDER BY first_seen DESC LIMIT 5'),
            'nineties' => $fetch('SELECT name, type, level, prev_level, at FROM levels JOIN players ON id = player_id WHERE level = 99 AND at >= ? ORDER BY at DESC LIMIT 5', [$now - 3 * DAY_MS]),
            'weekly' => ehp_winners($db),
            'videos' => $fetch('SELECT video_id, title, channel, published_at FROM youtube_videos WHERE published_at >= ? ORDER BY published_at DESC', [$now - YOUTUBE_RECENT_MS]),
        ],
        'track' => track_player($db, safe_name(parameter($params, 'name')), $now),
        'player' => ($id = $fetch('SELECT id FROM players p WHERE name = ? AND EXISTS (SELECT 1 FROM current c WHERE c.player_id = p.id)', [safe_name(parameter($params, 'name'))])[0]['id'] ?? null) === null ? null : [
            'stats' => $fetch('SELECT c.type, c.level, c.value, c.at, COALESCE(g.gain, 0) AS gain, c.`rank` FROM current c LEFT JOIN gains g ON g.player_id = c.player_id AND g.type = c.type AND g.period = ? WHERE c.player_id = ?', [$period, $id]),
            'history' => $playerChart ? player_xp_history($db, $id, $type, $period, $now) : $fetch('SELECT type, at, value FROM xp WHERE player_id = ? AND at >= ? ORDER BY at', [$id, $now - PERIODS[$period]]),
            'levels' => $fetch('SELECT type, level, prev_level, at FROM levels WHERE player_id = ? ORDER BY at DESC LIMIT 5', [$id]),
            // Same top-five boards as the records page; rank 1 is the record holder.
            'records' => $fetch('SELECT * FROM (SELECT r.period, r.type, r.gain, r.start_at, r.end_at, (SELECT COUNT(*) + 1 FROM records o WHERE o.period = r.period AND o.type = r.type AND o.gain > r.gain) AS place FROM records r WHERE r.player_id = ?) t WHERE place <= 5 ORDER BY place, type, period', [$id]),
            'ehp' => ehp_scores($db, (int) $id),
            'ehp_model' => ehp_model()['id'],
            'similar' => similar_players($db, (int) $id, $now),
        ],
        'online' => [
            'online' => $fetch('SELECT FLOOR(at / 3600000) * 3600000 AS at, AVG(players) AS value FROM online WHERE at >= ? GROUP BY 1 ORDER BY 1', [$now - PERIODS['30d']]),
            // Late-committing pre-midnight callbacks must not be frozen out of yesterday's count.
            'observed' => $fetch('SELECT d.day AS at, COUNT(o.player_id) AS value FROM daily_players d LEFT JOIN daily_observed o ON o.day = d.day WHERE d.started_at < d.day + 60000 AND d.day < ? GROUP BY d.day ORDER BY d.day', [intdiv($now, 86400000) * 86400000]),
        ],
        'hiscores' => hiscores_rows($db, $params, $now),
        'records' => array_map(fn($p) => $fetch('SELECT name, gain, start_at, end_at FROM records JOIN players ON id = player_id WHERE period = ? AND type = ? ORDER BY gain DESC LIMIT 5', [$p, $type]), ['6h' => '6h', '24h' => '24h']),
        'clans' => clan_map($db),
        'stats' => world_stats($db, $now) + ['visitors' => visitor_stats($db, $now)],
        'clan' => isset(CLANS[$clan = parameter($params, 'clan')]) ? ['members' => $members = clan_members($db, $clan, $period, $now), 'levels' => clan_skill_xp($db, $members), 'videos' => clan_videos($db, $clan)] : throw new InvalidArgumentException('Unknown clan'),
        'clan-hiscores' => array_map(fn($key) => ['members' => $members = clan_members($db, $key, $period, $now), 'levels' => clan_skill_xp($db, $members)], array_combine(array_keys(CLANS), array_keys(CLANS))),
        'youtube' => youtube_page($db, filter_var(parameter($params, 'page', '1'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: throw new InvalidArgumentException('Invalid page')),
        'pkers' => active_pkers($db),
        'guides' => ['skills' => json_decode(file_get_contents(__DIR__ . '/rates.json'), true, flags: JSON_THROW_ON_ERROR)['skills'], 'players' => array_column($fetch('SELECT * FROM xp_brackets WHERE type = ?', [$type]), null, 'min_level')],
        default => throw new InvalidArgumentException('Unknown query'),
    };
}
