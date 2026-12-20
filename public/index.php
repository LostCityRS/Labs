<?php
require __DIR__ . '/../src/views.php';
ini_set('zend.exception_ignore_args', '1');
set_exception_handler(function (Throwable $e) {
    error_log((string) $e);
    $status = $e instanceof LoginException ? 502 : ($e instanceof AuthorizationException ? 403 : ($e instanceof OutOfBoundsException ? 404 : ($e instanceof InvalidArgumentException ? 400 : 500)));
    http_response_code($status);
    echo document(['view' => 'error'], '<div class="page-heading"><h1>' . ($status === 500 ? 'Could not load this page' : e($e->getMessage())) . '</h1></div>' . ($status === 500 ? empty_message('The error has been logged. Please try again.') : ''));
});
require __DIR__ . '/../src/lib.php';
$prefix = world_prefix();
$path = substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), strlen($prefix));
if ($path === '') $path = '/';
if (visitor_routes($db, $path, $now) || auth_routes($db, $path) || poll_routes($db, $path, $now)) exit;
if ($path === '/search' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $value = parameter($_POST, 'name');
    try {$name = safe_name($value);}
    catch (InvalidArgumentException $e) {
        http_response_code(400);
        echo document(['view' => 'home', 'inline_search' => true], search_view($value, $e->getMessage()));
        exit;
    }
    if (fetch_rows($db, 'SELECT id FROM players WHERE name = ?', [$name]) || track_player($db, $name, $now) !== null) {
        header('Location: ' . $prefix . '/player/' . rawurlencode($name), true, 303);
        exit;
    }
    http_response_code(404);
    echo document(['view' => 'home', 'inline_search' => true], search_view($name, str_replace('_', ' ', $name) . ' is not on the hiscores.'));
    exit;
}
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'])) {
    header('Allow: GET, HEAD' . ($path === '/search' ? ', POST' : ''));
    http_response_code(405);
    echo document(['view' => 'error'], empty_message('Method not allowed.'));
    exit;
}
if (preg_match('~^/og(/|$)~', $path)) {
    $card = card_image($db, $path, $now);
    header('Content-Type: image/png');
    // Chat apps cache unfurls anyway; this spares the server re-drawing a card on every crawler hit.
    header('Cache-Control: public, max-age=3600');
    imagepng($card, null, 9);
    exit;
}
$s = page_state($path, $_GET, $now) + site_context($db);
if (rawurldecode($path) !== $s['canonical'] || $s['query'] !== http_build_query($_GET)) {
    header('Location: ' . $prefix . $s['canonical'] . ($s['query'] === '' ? '' : '?' . $s['query']), true, 301);
    exit;
}
$query = ['q' => match ($s['view']) {'players' => 'online', 'clans' => $s['clan'] === null ? 'clan-hiscores' : 'clan', default => $s['view']}, 'name' => $s['name'], 'type' => (string) $s['type'], 'period' => $s['period'], 'clan' => (string) $s['clan'], 'day' => $s['day'] ?? 'all'];
if ($s['view'] === 'hiscores') $query += array_intersect_key($_GET, ['board' => true, 'account' => true]);
if ($s['view'] === 'youtube') $query += array_intersect_key($_GET, ['page' => true]);
$d = get_data($db, $query, $now, playerChart: $s['view'] === 'player');
// Kept out of get_data so the public JSON API cannot reveal results before someone votes.
if ($s['view'] === 'home') {
    $d['hours'] = online_by_hour($db);
    $d['poll'] = poll_results($db, $now, poll_voter());
    $s['csrf'] = csrf_token();
}
if ($s['view'] === 'players') $d['distinct'] = observation_history($db, $d['observed']);
if ($d === null) {
    $s['inline_search'] = $s['view'] === 'player';
    if ($s['view'] !== 'player' || !has_historical_record($s['name'])) http_response_code(404);
}
echo document($s + ['meta' => card_meta($s, $d)], page_body($s, $d));
