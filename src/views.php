<?php
require_once __DIR__ . '/data.php';
require_once __DIR__ . '/achievements.php';
const NAV = ['home' => 'Home', 'hiscores' => 'Hiscores', 'records' => 'Records', 'clans' => 'Clans', 'stats' => 'World stats', 'players' => 'Players online', 'pkers' => 'Active PKers', 'guides' => 'EHP rates', 'youtube' => 'YouTube'];

function e($text): string {return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');}
function fmt($number, int $decimals = 0): string {return number_format($decimals ? (float) $number : floor((float) $number), $decimals, '.', ',');}
function xp($value): string {return fmt($value / 10);}
function ehp($value): string {return fmt(round($value));}
function display_name(string $name): string {return e(ucwords(str_replace('_', ' ', $name)));}
function url(string $path, array $params = []): string {return e($path . ($params ? '?' . http_build_query($params) : ''));}
function player_name(string $name, array $clans): string {
    $label = display_name($name); $key = safe_name($name);
    return $label . implode('', array_map('clan_icon', $clans[$key] ?? []));
}
function clan_icon(string $key): string {
    if (!isset(CLANS[$key])) throw new RuntimeException("Unknown clan $key");
    // Assets are browser-cached for a week, so a redrawn icon needs a new URL.
    $version = filemtime(__DIR__ . '/../public' . CLANS[$key]['icon']) ?: throw new RuntimeException("Missing icon for clan $key");
    return '<img class="clan-icon" src="' . e(CLANS[$key]['icon']) . '?v=' . $version . '" alt="' . e(CLANS[$key]['name']) . '" title="' . e(CLANS[$key]['name']) . '">';}
function clan_link(string $key): string {return '<a href="/clans/' . $key . '">' . e(CLANS[$key]['name']) . clan_icon($key) . '</a>';}
function segments(array $s, string $key, array $options, string $label): string {
    $html = '<nav class="segments" aria-label="' . e($label) . '">';
    foreach ($options as $value => $text) $html .= '<a href="' . url($s['canonical'], [$key => $value] + array_intersect_key($s, ['period' => 1, 'metric' => 1, 'scale' => 1, 'day' => 1, 'hide' => 1, 'lamps' => 1, 'popular' => 1])) . '"' . ($s[$key] === $value ? ' aria-current="true"' : '') . '>' . e($text) . '</a>';
    return $html . '</nav>';
}
function player_link(string $name, array $clans): string {return '<a href="/player/' . rawurlencode($name) . '">' . player_name($name, $clans) . '</a>';}
function icon(string $skill): string {return '<span class="icon" data-skill="' . e($skill) . '" aria-hidden="true" style="background-position:-' . (array_search($skill, array_values(SKILLS), true) * 25) . 'px 0"></span>';}
function empty_message(string $text): string {return '<p class="empty">' . e($text) . '</p>';}
function ago(int $at, int $now): string {
    $minutes = (int) round(($now - $at) / 60000);
    return $minutes < 60 ? $minutes . 'm ago' : ($minutes < 2880 ? round($minutes / 60) . 'h ago' : round($minutes / 1440) . 'd ago');
}
function search_form(string $value = '', string $error = ''): string {
    return '<form id="search" class="panel" action="/search" method="post" role="search"><div><input name="name" aria-label="Player name" placeholder="Player name" autocomplete="off" maxlength="12" required value="' . e($value) . '"><button type="submit">Find player</button></div><span id="search-error" role="status">' . e($error) . '</span></form>';
}
function search_view(string $value, string $error): string {
    return '<div class="page-heading"><h1>Find player</h1></div>' . search_form($value, $error);
}
function skill_select(array $s): string {
    $action = $s['view'] === 'player' ? '/player/' . $s['name'] : $s['canonical'];
    $html = '<form class="skill-filter" action="' . url($action) . '" method="get">' . ($s['view'] === 'records' ? '' : '<input type="hidden" name="period" value="' . e($s['period']) . '">') . ($s['chart'] === 'rate' ? '<input type="hidden" name="chart" value="rate">' : '') . '<label class="select-label">Skill<select name="skill">';
    foreach (SKILLS as $name) $html .= '<option' . ($name === $s['skill'] ? ' selected' : '') . '>' . e($name) . '</option>';
    return $html . '</select></label></form>';
}
function hiscore_controls(array $s): string {
    $html = '<form class="skill-filter hiscore-controls" action="/hiscores" method="get"><label class="select-label"><span class="sr-only">Hiscores view</span><select name="board">';
    foreach (HISCORE_BOARDS as $key => $label) $html .= '<option value="' . $key . '"' . ($s['board'] === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    $html .= '</select></label><select name="account" aria-label="Account type" title="Only confirmed accounts are listed. Skiller: combat level 3. Pure: 1 Defence. F2P: no members-skill XP.">';
    foreach (['all' => 'All players'] + HISCORE_FILTERS as $key => $label) $html .= '<option value="' . $key . '"' . ($s['account'] === $key ? ' selected' : '') . '>' . e($label) . '</option>';
    return $html . '</select></form>';
}
function period_control(array $s): string {
    $html = '<nav class="segments" aria-label="Time period">';
    foreach (PERIODS as $period => $ms) $html .= '<a href="' . url($s['canonical'], ['period' => $period, 'skill' => $s['skill']] + ($s['chart'] === 'rate' ? ['chart' => 'rate'] : [])) . '"' . ($s['period'] === $period ? ' aria-current="true"' : '') . '>' . e($period) . '</a>';
    return $html . '</nav>';
}
function skill_tabs(array $s, bool $guides = false): string {
    $html = '<nav class="skill-tabs" aria-label="Skill">';
    foreach (SKILLS as $type => $name) {
        if ($guides && $type === 0) continue;
        $href = $guides ? url('/guides/ehp', ['skill' => $name]) : url('/records/' . $name);
        $html .= '<a href="' . $href . '"' . ($s['skill'] === $name ? ' aria-current="page"' : '') . '>' . icon($name) . e($name) . '</a>';
    }
    return $html . '</nav>';
}
function table(array $headers, array $rows, string $caption, ?string $sorted = null, string $direction = 'descending'): string {
    if (!$rows) return empty_message('Nothing yet.');
    $word = fn($i) => str_starts_with($headers[$i], 'Player') || in_array($headers[$i], ['Name', 'Clan']) ? ' class="word-column"' : '';
    $html = '<div class="table-wrap"><table><caption class="sr-only">' . e($caption) . '</caption><thead><tr>';
    foreach ($headers as $i => $h) $html .= '<th scope="col"' . ($h === $sorted ? ' aria-sort="' . e($direction) . '"' : '') . ($h === 'Maxing date' ? ' title="Overall max (' . fmt((count(SKILLS) - 1) * 99) . ' total), first observed in UTC"' : '') . $word($i) . '>' . e($h) . '</th>';
    $html .= '</tr></thead><tbody>';
    foreach ($rows as $row) {
        $html .= '<tr>';
        foreach ($row as $i => $cell) $html .= $i === 0 ? '<th scope="row"' . $word($i) . '>' . $cell . '</th>' : '<td' . $word($i) . '>' . $cell . '</td>';
        $html .= '</tr>';
    }
    return $html . '</tbody></table></div>';
}
function recent_99s(array $rows, int $now, array $clans): string {
    if (!$rows) return empty_message('None yet.');
    $html = '<div class="recent-99s">';
    foreach ($rows as $r) $html .= '<div title="' . e(SKILLS[$r['type']] . ' 99 · ' . gmdate('j M Y H:i', (int) ($r['at'] / 1000)) . ' UTC') . '">' . icon(SKILLS[$r['type']]) . player_link($r['name'], $clans) . '<small>' . ago($r['at'], $now) . '</small></div>';
    return $html . '</div>';
}
function recent_levels(array $rows): string {
    if (!$rows) return empty_message('None yet.');
    $html = '<ul class="recent-levels" role="list">';
    foreach ($rows as $r) {
        $skill = SKILLS[$r['type']]; $level = fmt($r['level']); $at = intdiv($r['at'], 1000);
        $html .= '<li><span class="level-gained" title="' . e($skill . ' ' . $level) . '">' . icon($skill) . '<span class="sr-only">' . e($skill) . ' level </span><b>' . $level . '</b></span><time datetime="' . gmdate('Y-m-d', $at) . '" title="' . gmdate('j M Y', $at) . ' UTC">' . gmdate('j M', $at) . '</time></li>';
    }
    return $html . '</ul>';
}
// $lines: one or more ['points' => [['at', 'value'], ...], 'label' => ?string, 'color' => ?string], in display units.
// $options: measure ('delta' between the window's ends, or 'sum' of daily values), signed, height, decimals,
// For non-time x: start, end, zero and axis ['format' => 'hour'|'players', 'total' => players (players only), 'ticks' => [[at, label], ...]], and suffix appended to readout values.
function chart(array $lines, string $name, string $unit, array $s, bool $daily = false, array $options = []): string {
    $ats = array_column(array_merge(...array_column($lines, 'points')), 'at');
    if (!$ats) return empty_message($daily ? "No $name data yet." : "No $name data in the last {$s['period']}.");
    $data = $options + ['name' => $name, 'unit' => $unit, 'daily' => $daily, 'zero' => $daily, 'now' => $s['now'], 'start' => $daily ? min($ats) : $s['now'] - PERIODS[$s['period']], 'end' => $daily ? max($ats) + DAY_MS : $s['now'],
        'lines' => array_map(fn($l) => ['label' => $l['label'] ?? null, 'color' => $l['color'] ?? null, 'points' => array_map(fn($p) => [$p['at'] + 0, (float) $p['value']], $l['points'])], $lines)];
    return '<p class="hover-readout chart-readout' . (count($lines) > 1 ? ' multi' : '') . '"></p><div class="hover-plot" data-chart="' . e(json_encode($data, JSON_THROW_ON_ERROR)) . '"></div><span class="sr-only hover-status" role="status"></span><noscript>Enable JavaScript to view this chart.</noscript>';
}
function ehp_inventory(array $ehp, string $name): string {
    $skills = array_filter($ehp, fn($value, $type) => $type !== 0 && $value > 0, ARRAY_FILTER_USE_BOTH);
    if (!$skills) return empty_message('No EHP yet.');
    arsort($skills);
    $total = array_sum($skills);
    $html = '<section class="panel ehp-breakdown"><h2>EHP by skill</h2><div class="ehp-wrap"><div class="ehp-grid" role="group" aria-label="EHP by skill for ' . display_name($name) . '">';
    foreach ($skills as $type => $value) {
        $share = $value / $total * 100;
        $label = SKILLS[$type] . ' · ' . ehp($value) . ' EHP';
        $html .= '<div class="ehp-slot" tabindex="0" role="img" data-type="' . $type . '" data-ehp="' . $value . '" data-share="' . $share . '" data-label="' . e($label) . '" title="' . e($label . ' · ' . fmt($share, 1) . '%') . '" aria-label="' . e($label . ' · ' . fmt($share, 1) . '%') . '">' . icon(SKILLS[$type]) . '<b>' . fmt($share, 1) . '%</b></div>';
    }
    return $html . '</div></div></section>';
}
function home_view(array $s, array $d): string {
    $rows = [];
    foreach ($d['gainers'] as $i => $g) {
        $width = 100 * $g['gain'] / $d['gainers'][0]['gain'];
        $rows[] = [$i + 1, player_link($g['name'], $s['clans']), '<span class="xp-bar" style="width:' . round($width, 2) . '%"></span><span class="gain">+' . xp($g['gain']) . '</span>'];
    }
    $html = '<h1 class="sr-only">Lost City Labs</h1><section id="gains" class="panel"><div class="panel-heading"><h2><img src="/assets/site/gains.png" alt="Most XP gained"></h2>' . skill_select($s) . period_control($s) . '</div>' . table(['Rank', 'Player', 'XP'], $rows, 'Most XP gained') . '</section>';
    $html .= '<div class="home-grid"><div><section class="panel"><h2>Recent 99s</h2>' . recent_99s($d['nineties'], $s['now'], $s['clans']) . '</section><section class="panel"><div class="panel-heading"><h2>Newly tracked players</h2></div>' . table(['Player', 'Total level', 'First tracked'], array_map(fn($p) => [player_link($p['name'], $s['clans']), fmt($p['level']), ago($p['first_seen'], $s['now'])], $d['newest']), 'Newly tracked players') . '</section></div><aside>';
    if (isset($d['weekly'])) {
        $html .= '<section class="panel weekly"><h2>Top EHP</h2>' . (!$d['weekly'] ? empty_message('No weekly winners yet.') : '');
        foreach ($d['weekly'] as $r) $html .= '<div class="winner"><small>' . e($r['week']) . '</small>' . player_link($r['name'], $s['clans']) . '<b>' . ehp($r['ehp']) . ' <span>EHP</span></b></div>';
        $html .= '</section>';
    }
    $html .= '<section class="panel recent-videos"><div class="panel-heading"><h2>Recent videos</h2><a href="/youtube">All →</a></div>' . ($d['videos'] ? '' : empty_message('None in the last 12 hours.'));
    foreach ($d['videos'] as $v) $html .= '<a class="video" href="' . youtube_url($v) . '" target="_blank" rel="noopener" title="' . e($v['title']) . '"><img src="' . youtube_thumb($v) . '" alt="" loading="lazy" width="80" height="45"><span>' . e($v['title']) . '</span><small>' . e($v['channel']) . ' · ' . ago($v['published_at'], $s['now']) . '</small></a>';
    return $html . '</section></aside></div>' . poll_panel($s, $d['poll']) . world_hours($s, $d['hours']);
}
function player_xp_chart(array $s, array $history): string {
    $samples = [];
    foreach ($history as $row) if ($row['type'] == $s['type']) $samples[] = [(int) $row['at'], (int) $row['value']];
    $rate = $s['chart'] === 'rate';
    $data = ['samples' => $samples, 'start' => player_xp_start($s['period'], $s['now']), 'now' => $s['now'], 'days' => $s['period'] === '24h' || $rate ? 0 : intdiv(PERIODS[$s['period']], DAY_MS)] + ($rate ? ['mode' => 'rate'] : []);
    $toggle = '<nav class="segments" aria-label="Chart">';
    foreach (['xp' => 'XP gained', 'rate' => 'XP/hr'] as $chart => $label) $toggle .= '<a href="' . url($s['canonical'], ['period' => $s['period'], 'skill' => $s['skill']] + ($chart === 'rate' ? ['chart' => 'rate'] : [])) . '"' . ($s['chart'] === $chart ? ' aria-current="true"' : '') . '>' . $label . '</a>';
    return '<section class="panel graph-panel player-xp" id="xp-chart"><div class="panel-heading"><h2>' . e($s['skill']) . '</h2><div class="chart-controls">' . $toggle . '</nav>' . period_control($s) . '</div></div><div class="hover-controls">' . skill_select($s) . '<span class="hover-readout"></span></div><div class="hover-plot" data-chart="' . e(json_encode($data, JSON_THROW_ON_ERROR)) . '"></div>' . ($rate ? '<p class="rate-summary"></p>' : '') . '<span class="sr-only hover-status" role="status"></span><noscript>Enable JavaScript to view XP history.</noscript></section>';
}
function player_view(array $s, ?array $d): string {
    if ($d === null) return '<div class="page-heading"><div><h1>' . player_name($s['name'], $s['clans']) . '</h1>' . historical_badges($s['name'], $s['now']) . '</div></div>' . empty_message('Not tracked yet.') . search_form(str_replace('_', ' ', $s['name']));
    $stats = array_column($d['stats'], null, 'type');
    $overall = $stats[0] ?? null;
    // EHP must come from an explicit provider; XP is never silently relabelled as EHP.
    $ehp = $d['ehp'] ?? null;
    if ($ehp !== null) {
        foreach ($ehp as $type => $value) if (!isset(SKILLS[$type]) || !is_numeric($value) || !is_finite((float) $value) || $value < 0) throw new RuntimeException('Invalid EHP breakdown');
        if (!isset($ehp[0]) || abs($ehp[0] - (array_sum($ehp) - $ehp[0])) > .001) throw new RuntimeException('EHP breakdown does not reconcile to Overall');
    }
    $rows = [];
    foreach (SKILLS as $type => $name) {
        $stat = $stats[$type] ?? null;
        $row = ['<a class="skill-link" href="' . url($s['canonical'], ['period' => $s['period'], 'skill' => $name] + ($s['chart'] === 'rate' ? ['chart' => 'rate'] : [])) . '#xp-chart">' . icon($name) . e($name) . '</a>'];
        $row[] = $stat ? fmt($stat['level']) : '–';
        if ($ehp !== null) $row[] = isset($ehp[$type]) ? ehp($ehp[$type]) : '–';
        array_push($row, $stat ? xp($stat['value']) : '–', !empty($stat['rank']) ? fmt($stat['rank']) : '–', $stat ? '<span class="gain">+' . xp($stat['gain']) . '</span>' : '–');
        $rows[] = $row;
    }
    $headers = $ehp === null ? ['Skill', 'Level'] : ['Skill', 'Level', 'EHP'];
    array_push($headers, 'Experience', 'Rank', 'Gained');
    return '<div class="page-heading"><div><h1>' . main_skill($ehp) . display_name($s['name']) . implode('', array_map(fn($clan) => '<a href="/clans/' . $clan . '">' . clan_icon($clan) . '</a>', $s['clans'][$s['name']] ?? [])) . '</h1>' . historical_badges($s['name'], $s['now']) . '<span class="muted">Updated ' . ago(max(array_column($d['stats'], 'at')), $s['now']) . '</span></div><div class="rank"><span>Overall rank</span><strong>' . (!empty($overall['rank']) ? '<a href="https://' . game_year() . '.lostcity.rs/hiscores?category=0&amp;rank=' . (int) $overall['rank'] . '" target="_blank" rel="noopener">' . fmt($overall['rank']) . '</a>' : '–') . '</strong></div></div><div class="stats"><div><span>Total level</span><strong>' . ($overall ? fmt($overall['level']) : '–') . '</strong></div><div><span>Total XP</span><strong>' . ($overall ? xp($overall['value']) : '–') . '</strong></div><div><span>Gained</span><strong class="gain">' . ($overall ? '+' . xp($overall['gain']) : '–') . '</strong></div></div><div class="detail-grid"><div>' . player_xp_chart($s, $d['history']) . '<section class="panel skills-panel"><div class="panel-heading"><h2>Skills</h2></div>' . table($headers, $rows, 'Player skills') . '</section></div><aside><section class="panel"><h2>Recent levels</h2>' . recent_levels($d['levels']) . '</section>' . ($ehp === null ? '' : ehp_inventory($ehp, $s['name'])) . held_records($d['records']) . similar_panel($d['similar']) . '</aside></div>';
}
function similar_panel(array $players): string {
    $html = '<section class="panel similar-players"><h2>Similar players</h2>';
    if (!$players) $html .= empty_message('Not enough shared traits yet.');
    foreach ($players as $p) $html .= '<div class="similar-player">' . player_link($p['name'], []) . '</div>';
    return $html . '</section>';
}
function main_skill(?array $ehp): string {
    $skills = array_diff_key($ehp ?? [], [0 => true]);
    if (!$skills || max($skills) <= 0) return '';
    $type = array_search(max($skills), $skills, true);
    return '<span class="main-skill">' . icon(SKILLS[$type]) . '</span>';
}
function held_records(array $rows): string {
    if (!$rows) return '';
    $bySkill = [];
    foreach ($rows as $r) $bySkill[$r['type']][$r['period']] = $r;
    $html = '<section class="panel held-records"><h2>XP gain placements</h2><div class="record-slots">';
    foreach (SKILLS as $type => $skill) {
        if (!isset($bySkill[$type])) continue;
        $lines = ''; $tips = [];
        foreach (RECORDS as $period => $ms) {
            if (!isset($bySkill[$type][$period])) continue;
            $r = $bySkill[$type][$period]; $place = $r['place'] == 1 ? 'Record' : '#' . $r['place'];
            $lines .= '<span><small>' . $period . '</small> #' . $r['place'] . '</span>';
            $tips[] = "$period $place · " . xp($r['gain']) . ' XP · ' . gmdate('j M Y', (int) ($r['end_at'] / 1000));
        }
        $html .= '<a class="record-slot" href="' . url('/records/' . $skill) . '" title="' . e($skill . ' · ' . implode(' · ', $tips)) . '">' . icon($skill) . $lines . '</a>';
    }
    return $html . '</div></section>';
}
function week_change(?float $value, string $text, string $sign = '+', string $what = ''): string {
    return $value !== null && round($value) > 0 ? '<small class="gain week" title="' . e($text . $what . ' in the last 7 days') . '">' . $sign . $text . '</small>' : '';
}
function hiscores_view(array $s, array $rows): string {
    $maxing = $s['board'] === 'max'; $cells = [];
    foreach ($rows as $i => $r) {
        if (!isset($r['ehp']) || !is_numeric($r['ehp']) || !is_finite((float) $r['ehp']) || $r['ehp'] < 0) throw new RuntimeException('Hiscores contain invalid EHP');
        // Only the column the board is sorted by shows the 7-day change, so each board keeps one focus.
        $w = $r['week']; $board = $s['board'];
        $row = [$i + 1, player_link($r['name'], $s['clans']), ($r['level'] === null ? '–' : fmt($r['level'])) . ($board === 'level' ? week_change($w['level'], fmt($w['level'] ?? 0)) : '')];
        array_push($row, ...($maxing
            ? [($r['to_max'] === null ? '–' : ehp($r['to_max'])) . week_change($w['to_max'], ehp($w['to_max'] ?? 0), '−', ' EHP closer to max')]
            : [($r['value'] === null ? '–' : xp($r['value'])) . ($board === 'xp' ? week_change(round(($w['xp'] ?? 0) / 1e6), fmt(round(($w['xp'] ?? 0) / 1e6)) . 'M', '+', ' XP') : ''), ehp($r['ehp']) . ($board === 'ehp' ? week_change($w['ehp'], ehp($w['ehp'] ?? 0)) : '')]));
        if ($maxing) $row[] = $r['maxed_at'] === null ? '–' : '<time datetime="' . gmdate('Y-m-d\TH:i:s\Z', (int) ($r['maxed_at'] / 1000)) . '" title="First observed maxed · UTC">' . gmdate('j M Y', (int) ($r['maxed_at'] / 1000)) . '</time>';
        $cells[] = $row;
    }
    $headers = $maxing ? ['Rank', 'Name', 'Level', 'EHP remaining', 'Maxing date'] : ['Rank', 'Name', 'Level', 'Exp', 'EHP'];
    $sorted = ['level' => 'Level', 'max' => 'EHP remaining', 'ehp' => 'EHP', 'xp' => 'Exp'][$s['board']];
    $body = !$rows && $s['account'] !== 'all' ? empty_message('No confirmed matches yet.') : table($headers, $cells, HISCORE_BOARDS[$s['board']] . ' hiscores', $sorted, $maxing ? 'ascending' : 'descending');
    return '<div class="page-heading hiscores-heading"><h1>Hiscores</h1>' . hiscore_controls($s) . '</div><section class="panel">' . $body . '</section>' . (($hidden = ['skiller' => ['your combat skills', 'combat levels'], 'pure' => ['Defence', 'Defence levels']][$s['account']] ?? null) ? '<p class="guide-credit">Technical limitation: To appear as a ' . HISCORE_FILTERS[$s['account']] . ', every skill you\'ve trained, other than ' . $hidden[0] . ', has to be at least level 15, because the hiscores hide anything lower and we can\'t tell whether those hidden levels are ' . $hidden[1] . '.</p>' : '');
}
function records_view(array $s, array $d): string {
    $html = '<div class="page-heading"><h1>Records</h1></div><nav class="record-nav" aria-label="Record collection">';
    foreach (['achievements' => ['Achievements', '/records'], 'rank' => ['Rank one', '/records/rank'], 'xp' => ['XP gains', '/records/Overall']] as $section => [$label, $href]) $html .= '<a href="' . e($href) . '"' . ($s['section'] === $section ? ' aria-current="page"' : '') . '>' . $label . '</a>';
    return $html . '</nav>' . match ($s['section']) {'achievements' => achievements_view($s['clans']), 'rank' => rank_history_view($s['now']), 'xp' => xp_records_view($s, $d)};
}
function xp_records_view(array $s, array $d): string {
    $html = '<div class="records-skill-filter">' . skill_select($s) . '</div><section class="panel"><div class="panel-heading"><h2>' . icon($s['skill']) . e($s['skill']) . ($s['type'] === 0 ? ' · all skills combined' : '') . '</h2></div><div class="boards">';
    foreach (['6h' => '6 hour', '24h' => '24 hour'] as $period => $label) {
        $best = $d[$period][0] ?? null;
        $when = fn($r) => gmdate('j M Y H:i:s', (int) ($r['start_at'] / 1000)) . ' – ' . gmdate('j M Y H:i:s', (int) ($r['end_at'] / 1000)) . ' UTC · ' . round(($r['end_at'] - $r['start_at']) / 3600000, 2) . ' hours between logout updates' . ($period === '6h' ? ' · Single logout update' : '');
        $html .= '<div><div class="holder"><small>' . $label . ' record</small>' . ($best ? '<strong title="' . e($when($best)) . '">' . xp($best['gain']) . '</strong>' . player_link($best['name'], $s['clans']) : empty_message('Nobody yet.')) . '</div>' . ($d[$period] ? table(['#', 'Player', 'XP'], array_map(fn($r, $i) => [$i + 1, player_link($r['name'], $s['clans']), '<span class="gain" title="' . e($when($r)) . '">' . xp($r['gain']) . '</span>'], $d[$period], array_keys($d[$period])), $s['skill'] . ' ' . $label . ' records') : '') . '</div>';
    }
    return $html . '</div></section>';
}
function players_view(array $s, array $d): string {
    // Through the stability update, not continuous downtime: https://rs.runescape.com/news/19736-november-28th-downtime
    $events = [
        ['at' => strtotime('2026-11-28 11:00 UTC') * 1000, 'until' => strtotime('2026-11-29 13:00 UTC') * 1000, 'text' => 'Jagex login outage and email delays.'],
        ['at' => strtotime('2026-12-19 17:30 UTC') * 1000, 'text' => '2005 release.'],
    ];
    $graph = chart([['points' => $d['online']]], 'Players online', 'players', array_replace($s, ['period' => '30d']), false, ['height' => 230, 'fill' => true, 'grid' => true, 'zero' => true, 'zoom' => true, 'every' => 3600000, 'events' => $events]);
    $daily = $d['observed'] ? chart([['points' => $d['observed']]], 'Daily observed players', 'players', $s, true, ['distinct' => $d['distinct'], 'fill' => true]) : empty_message('No complete days yet.');
    return '<section class="panel graph-panel silver"><div class="panel-heading"><h1>Players online</h1><small>Hourly average · 30 days</small></div>' . $graph . '</section>'
        . '<section class="panel graph-panel observed"><div class="panel-heading"><h2>Daily observed players</h2></div><p class="muted">Tracked accounts per completed UTC day. Drag or use Shift + arrows to count distinct accounts.</p>' . $daily . '</section>';
}
function guides_view(array $s, array $d): string {
    $rows = $d['skills'][$s['skill']] ?? throw new RuntimeException('Missing skill guide');
    $chart = $rows ? rate_bars($rows, $d['players']) : empty_message('Passive combat XP.');
    return '<div class="page-heading"><h1>EHP</h1></div>' . skill_tabs($s, true) . '<section class="panel guide-copy"><div class="panel-heading"><h2>' . icon($s['skill']) . e($s['skill']) . '</h2>' . ($rows ? '<span class="muted">Player rates · Last 30 days</span>' : '') . '</div>' . $chart . '</section><p class="guide-credit">Based on 2004Tracker by ' . player_link('pasta', $s['clans']) . '</p>';
}
function rate_bars(array $rows, array $players): string {
    // Under a couple of hours, one player's sessions would be drawn as everyone's.
    $players = array_filter($players, fn($p) => $p['hours'] >= 2);
    // Lamps and quest rewards in short gaps skew the maximum, so scale to p99 instead.
    $top = max([...array_column($rows, 'rate'), ...array_column($players, 'p99')]) * 1.05;
    $at = fn($v) => round(100 * $v / $top, 2) . '%';
    $short = fn($v) => $v >= 1e6 ? fmt($v / 1e6, 1) . 'M' : ($v >= 1000 ? fmt($v / 1000, 1) . 'k' : fmt(round($v)));
    $step = ceil($top / 5000) * 1000;
    $ticks = '<span>0</span>';
    for ($v = $step; $v < $top * .95; $v += $step) $ticks .= '<span style="left:' . $at($v) . '">' . ($v / 1000) . 'k</span>';

    $html = '<div class="rate-key muted"><span><i class="seg-guide"></i>Guide XP/h</span>';
    $labels = [];
    foreach (['p50', 'p75', 'p90', 'p99'] as $k) {
        $labels[$k] = '<i class="seg-' . $k . '"></i>' . ($k === 'p50' ? 'Median' : $k);
        $html .= '<span>' . $labels[$k] . '</span>';
    }
    $html .= '</div><div class="rates" style="--step:' . $at($step) . '"><div class="rate-head muted"><span>Level</span><span>Method</span><span>XP/h</span><span class="rate-axis">' . $ticks . '</span></div>';
    foreach ($rows as $r) {
        $p = $players[$r['min_level']] ?? null;
        $bands = $detail = '';
        if ($p) foreach ($labels as $k => $label) {
            $bands = '<i class="seg-' . $k . '" style="width:' . $at($p[$k]) . '"></i>' . $bands;
            $detail .= '<span>' . $label . ' <b>' . $short($p[$k]) . '</b>' . ($k === 'p99' ? ' XP/h' : '') . '</span>';
        }
        $method = e(trim(preg_replace('~https?://\S+~', '', $r['method'])));
        $html .= '<details name="rates"><summary><span>' . e($r['min_level'] . '–' . $r['max_level']) . '</span><span>' . $method . '</span>'
            . '<span class="rate-values"><span>Guide</span><span title="' . fmt($r['rate']) . ' XP/h">' . $short($r['rate']) . '</span><span>Median</span><span>' . ($p ? $short($p['p50']) : '—') . '</span></span>'
            . '<span class="rate-tracks"><i class="seg-guide" style="width:' . $at($r['rate']) . '"></i><span>' . ($p ? $bands : 'Not enough player data') . '</span></span></summary>'
            . '<div class="rate-detail">' . ($p ? $detail : 'not enough data') . '</div></details>';
    }
    return $html . '</div>';
}
function youtube_url(array $v): string {return e('https://www.youtube.com/watch?v=' . rawurlencode($v['video_id']));}
function youtube_thumb(array $v): string {return e('https://i.ytimg.com/vi/' . rawurlencode($v['video_id']) . '/mqdefault.jpg');}
function youtube_age(int $at, int $now): string {
    $days = intdiv($now - $at, 86400000);
    if ($days < 2) return ago($at, $now);
    [$n, $unit] = $days >= 365 ? [intdiv($days, 365), 'year'] : ($days >= 30 ? [intdiv($days, 30), 'month'] : ($days >= 7 ? [intdiv($days, 7), 'week'] : [$days, 'day']));
    return "$n $unit" . ($n > 1 ? 's' : '') . ' ago';
}
function youtube_view(array $s, array $d): string {
    $html = '<div class="page-heading"><div><h1>Latest films</h1></div></div><section class="panel">' . ($d['videos'] ? '' : empty_message('No videos yet.')) . '<div class="yt-grid">';
    foreach ($d['videos'] as $v) {
        $html .= '<article><a href="' . youtube_url($v) . '" target="_blank" rel="noopener"><img src="' . youtube_thumb($v) . '" alt="" loading="lazy" width="320" height="180"></a><div><h2><a href="' . youtube_url($v) . '" target="_blank" rel="noopener">' . e($v['title']) . '</a></h2><small><a href="https://www.youtube.com/channel/' . e($v['channel_id']) . '" target="_blank" rel="noopener">' . e($v['channel']) . '</a></small><small>' . fmt($v['views']) . ' views · <time title="' . gmdate('j M Y H:i', (int) ($v['published_at'] / 1000)) . ' UTC">' . youtube_age($v['published_at'], $s['now']) . '</time></small></div></article>';
    }
    $link = fn(int $page, string $text) => '<a href="' . url('/youtube', $page === 1 ? [] : ['page' => $page]) . '"' . ($page === $d['page'] && is_numeric($text) ? ' aria-current="true"' : '') . '>' . $text . '</a>';
    $first = ($d['page'] - 1) * YOUTUBE_PAGE;
    $html .= '</div><div class="pager"><small>' . fmt($first + min(1, count($d['videos']))) . '–' . fmt($first + count($d['videos'])) . ' of ' . fmt($d['total']) . ' videos</small><nav class="segments" aria-label="Pages">' . ($d['page'] > 1 ? $link($d['page'] - 1, '‹ Newer') : '');
    $shown = array_values(array_unique([1, ...range(max(1, $d['page'] - 1), min($d['pages'], $d['page'] + 1)), $d['pages']]));
    foreach ($shown as $i => $page) $html .= ($i && $page - $shown[$i - 1] > 1 ? '<span class="gap">…</span>' : '') . $link($page, (string) $page);
    return $html . ($d['page'] < $d['pages'] ? $link($d['page'] + 1, 'Older ›') : '') . '</nav></div></section>';
}
const PKER_SLOTS = [1, 3, 2, 4, 5, 7, 6];
function pkers_view(array $s, array $pkers): string {
    $html = '<div class="page-heading"><h1>Active PKers</h1></div>';
    if (!$pkers) return $html . empty_message('No active PKers yet.');
    $you = $s['combat']; $per = array_fill(3, 124, 0); $rows = ''; $count = 0;
    // Wilderness level 5: players within five combat levels can attack each other.
    $near = fn(int $combat) => $you === null || abs($combat - $you) <= PKER_WILDERNESS;
    foreach ($pkers as $p) {
        $per[$p['combat']]++;
        if (!$near($p['combat'])) continue;
        $count++;
        $rows .= '<tr><th scope="row">' . player_link($p['name'], $s['clans']) . '</th><td>' . $p['combat'] . '</td>';
        foreach (PKER_SLOTS as $type) $rows .= '<td>' . $p['levels'][$type] . '</td>';
        $rows .= '<td>+' . xp($p['gain']) . '</td></tr>';
    }
    $top = ceil(max($per) / 20) * 20; $plot = '';
    for ($v = 0; $v <= $top; $v += $top / 4) $plot .= '<i data-v="' . $v . '" style="bottom:' . $v / $top * 100 . '%"></i>';
    foreach ($per as $c => $n) $plot .= '<a href="/pkers?combat=' . $c . '" title="Combat ' . $c . '"' . ($c === $you ? ' class="you"' : ($near($c) ? ' class="near"' : '')) . ' style="--h:' . round($n / $top * 100, 1) . '%">' . (in_array($c, [3, 20, 40, 60, 80, 100, 126], true) ? "<span>$c</span>" : '') . '</a>';
    $label = $you === null ? 'All levels' : 'Combat ' . max(3, $you - PKER_WILDERNESS) . '–' . min(126, $you + PKER_WILDERNESS);
    $headers = '<th scope="col">Player</th><th scope="col" title="Combat level">Cmb</th>';
    foreach (PKER_SLOTS as $type) $headers .= '<th scope="col" title="' . SKILLS[$type] . '">' . icon(SKILLS[$type]) . '<span class="sr-only">' . SKILLS[$type] . '</span></th>';
    $headers .= '<th scope="col" aria-sort="descending" title="Total XP gained in the last 7 days">7d XP ↓</th>';
    $list = $rows ? '<table class="wilderness"><thead><tr>' . $headers . '</tr></thead><tbody>' . $rows . '</tbody></table>' : empty_message('No active PKers in this range.');
    return $html . '<section class="panel"><form class="pk-form" action="/pkers"><label for="combat">Combat level</label><input id="combat" name="combat" type="number" min="3" max="126" value="' . $you . '" required><button>Find</button>' . ($you !== null ? '<a href="/pkers">All levels</a>' : '') . '</form><div class="bar-plot">' . $plot . '</div></section><div class="pk-caption"><b>' . $label . '</b><strong class="pk-count">' . fmt($count) . ' active PKers</strong></div>' . $list . '<p class="guide-credit">Players who gained XP in the last 7 days, ranked by total XP gained. PKers are estimated from Strength or Ranged relative to Defence, not kills.</p>';
}
function settings_view(array $s, array $profiles): string {
    $body = '<div class="page-heading"><h1>Settings</h1></div><section class="panel"><h2>Character clans</h2>';
    if ($s['saved']) $body .= '<p class="gain" role="status">Settings saved.</p>';
    $logout = '<form class="logout" action="/logout" method="post"><input type="hidden" name="csrf" value="' . e($s['csrf']) . '"><button type="submit">Logout</button></form>';
    if (!$profiles) return $body . empty_message('No linked characters. Link your characters to Discord in Lost City, then refresh them here.') . '<a href="/login">Refresh linked characters</a></section>' . $logout;
    $rows = [];
    foreach ($profiles as $p) {
        $roster = $p['roster'] === null ? [] : explode(',', $p['roster']);
        // Show what the character currently displays; only someone on two rosters needs a combined entry.
        $current = $p['clan'] ?? (count($roster) === 1 ? $roster[0] : ($roster ? '' : 'none'));
        $options = ($current === '' ? ['' => implode(' + ', array_map(fn($k) => CLANS[$k]['name'], $roster))] : []) + ['none' => 'None'] + array_map(fn($clan) => $clan['name'], CLANS);
        $select = '<select name="clans[' . e($p['name']) . ']" aria-label="Clan for ' . display_name($p['name']) . '">';
        foreach ($options as $value => $label) $select .= '<option value="' . $value . '"' . ($current === (string) $value ? ' selected' : '') . '>' . e($label) . '</option>';
        $rows[] = [player_link($p['name'], $s['clans']), $select . '</select>'];
    }
    return $body . '<form class="settings-form" action="/settings" method="post"><input type="hidden" name="csrf" value="' . e($s['csrf']) . '">' . table(['Player', 'Clan'], $rows, 'Your linked characters') . '<div class="settings-actions"><a href="/login">Refresh linked characters</a><button type="submit">Save settings</button></div></form></section>' . $logout;
}
function clan_training(array $totals, string $metric): string {
    if (!$totals) return empty_message('No training this week.');
    arsort($totals);
    $max = max($totals);
    $html = '<div class="ink">';
    foreach ($totals as $key => $value) {
        $width = $max > 0 ? max(0, round(100 * $value / $max, 2)) : 0;
        $html .= '<div><a href="/clans/' . $key . '">' . e(CLANS[$key]['name']) . '</a><span><i style="width:' . $width . '%"></i></span><b>' . ($value > 0 ? '+' : '') . fmt($value, $metric === 'ehp' ? 1 : 0) . '</b></div>';
    }
    return $html . '</div>';
}
function clan_hiscores_view(array $s, array $d): string {
    $xp = $s['metric'] === 'xp'; $totals = []; $rows = [];
    foreach ($d as $key => ['members' => $members, 'levels' => $levels]) {
        $total = $xp ? array_sum(array_map(fn($m) => end($m['series'])['xp'], $members)) : (in_array(null, array_column($members, 'level'), true) || !$members ? null : array_sum(array_column($members, 'level')));
        $gain = array_sum(array_map(fn($m) => end($m['series'])[$xp ? 'xp' : 'levels'] - $m['series'][0][$xp ? 'xp' : 'levels'], $members));
        $training = $xp ? $gain : array_sum(array_map(fn($m) => end($m['series'])['ehp'] - $m['series'][0]['ehp'], $members));
        if ($members) $totals[$key] = $training / ($s['scale'] === 'average' ? count($members) : 1);
        $rows[] = ['key' => $key, 'members' => count($members), 'level' => clan_total_level($levels, 'total'), 'average' => $total === null || !$members ? null : $total / count($members), 'total' => $total, 'gain' => $gain / ($s['scale'] === 'average' && $members ? count($members) : 1)];
    }
    $average = $s['scale'] === 'average'; $sorted = $xp ? ($average ? 'Average XP' : 'Total XP') : ($average ? 'Average total' : 'Clan level'); $sort = $average ? 'average' : ($xp ? 'total' : 'level');
    usort($rows, fn($a, $b) => ($a[$sort] === null) <=> ($b[$sort] === null) ?: $b[$sort] <=> $a[$sort]);
    $cells = array_map(fn($r, $i) => array_merge([$i + 1, clan_link($r['key']), fmt($r['members'])], $average ? [$r['average'] === null ? '–' : fmt($r['average'], $xp ? 0 : 1)] : ($xp ? [fmt($r['total'])] : [fmt($r['level']), $r['total'] === null ? '–' : fmt($r['total'])]), ['<span class="gain">' . ($r['gain'] < 0 ? '−' : '+') . fmt(abs($r['gain']), $average && !$xp ? 1 : 0) . '</span>']), $rows, array_keys($rows));
    unset($s['period']);
    $controls = segments($s, 'scale', CLAN_SCALES, 'Average or total') . segments($s, 'metric', CLAN_METRICS, 'Metric');
    $board = table(array_merge(['Rank', 'Clan', 'Members'], $xp ? [$sorted] : ($average ? ['Average total'] : ['Clan level', 'Clan total level']), [$xp ? 'XP gained' : 'Levels gained']), $cells, 'Clan hiscores', $sorted);
    return '<h1>Clans</h1><section class="panel">' . $board . '</section><section class="panel"><h2>Training this week</h2><div class="clan-controls">' . $controls . '</div>' . clan_training($totals, $s['metric']) . '</section>';
}
// The 2004 stats tab, read left to right.
const STATS_TAB = [1, 4, 15, 3, 17, 14, 2, 16, 11, 5, 18, 8, 6, 13, 12, 7, 10, 9, 21];
// Levels come from the clan's combined XP per skill, run through the XP curve with no 99 or 126 cap.
function clan_total_level(array $skills, string $scale): int {
    return array_sum(array_map(fn($sk) => virtual_level($sk[$scale]), $skills));
}
// $cells: type => [value, tooltip], laid out like the in-game stats tab.
function skill_grid(array $cells): string {
    $html = '<div class="level-grid">';
    foreach (STATS_TAB as $type) $html .= '<div class="level-slot" tabindex="0" title="' . e($cells[$type][1]) . '">' . icon(SKILLS[$type]) . '<b>' . $cells[$type][0] . '</b></div>';
    return $html . '</div>';
}
function clan_levels(array $s, array $skills, array $ehp): string {
    $total = $s['scale'] === 'total'; $sum = clan_total_level($skills, $s['scale']); $cells = [];
    foreach (STATS_TAB as $type) {
        $sk = $skills[$type] ?? null;
        $level = $sk ? virtual_level($total ? $sk['total'] : $sk['average']) : null;
        $cells[$type] = [$level === null ? '–' : fmt($level), SKILLS[$type] . ($sk ? ' · ' . fmt($total ? $sk['total'] : $sk['average']) . ' XP' . ($total ? '' : ' average') : ' · no data')];
    }
    $points = array_sum($ehp) / ($total || !$ehp ? 1 : count($ehp));
    return '<section class="panel clan-levels"><div class="panel-heading"><h2>Clan levels</h2>' . segments($s, 'scale', CLAN_SCALES, 'Total or average') . '</div>' . skill_grid($cells) . '<p class="muted clan-total">Total level <b>' . fmt($sum) . '</b> · ' . CLAN_SCALES[$s['scale']] . ' EHP <b>' . ehp($points) . '</b></p></section>';
}
function visitors_view(array $s, array $v): string {
    $html = '<section class="panel graph-panel" id="labs-visitors"><h2>Labs visitors</h2><div class="stats">';
    foreach ([1 => 'Today', 7 => 'Last 7 days', 30 => 'Last 30 days'] as $days => $label) $html .= '<div><span>' . $label . '</span><strong>' . ($v['started'] === null ? '—' : fmt($v['counts'][$days])) . '</strong></div>';
    $html .= '</div>';
    if ($v['daily']) $html .= chart([['points' => $v['daily']]], 'Labs visitors per UTC day', 'browsers', $s, true);
    if ($v['returning'] !== null) $html .= '<p class="muted">Returning visitors: <b>' . fmt($v['returning']['percent'], 1) . '%</b></p>';
    return $html . '</section>';
}
function lamps_view(array $s, array $lamps): string {
    $values = array_map(fn($l) => $l[$s['lamps']], $lamps); arsort($values);
    $label = fn($v) => $s['lamps'] === 'xp' ? fmt($v / 1000, 1) . 'K' : fmt($v);
    $plot = '';
    if ($values) {
        $top = $s['lamps'] === 'xp' ? ceil(max($values) / 4000) * 4000 : ceil(max($values) / 4) * 4;
        for ($v = 0; $v <= $top; $v += $top / 4) $plot .= '<i data-v="' . $label($v) . '" style="bottom:' . $v / $top * 100 . '%"></i>';
        foreach ($values as $type => $v) $plot .= '<div tabindex="0" title="' . e(SKILLS[$type] . ' · ' . fmt($lamps[$type]['xp']) . ' XP · ' . fmt($lamps[$type]['count']) . ' lamp' . ($lamps[$type]['count'] === 1 ? '' : 's')) . '" style="--h:' . round($v / $top * 100, 1) . '%"><span>' . icon(SKILLS[$type]) . '</span></div>';
    }
    return '<section class="panel graph-panel"><div class="panel-heading"><h2>Genie lamps</h2>' . segments($s, 'lamps', LAMP_VIEWS, 'Lamp view') . '</div><p class="muted">' . ($s['lamps'] === 'xp' ? 'XP from lamps' : 'Lamps rubbed') . ' in the last 24 hours.</p>' . ($values ? '<div class="bar-plot lamp-plot">' . $plot . '</div>' : empty_message('No lamps in the last 24 hours.')) . '</section>';
}
const DAY_COLORS = ['weekday' => '#d9886f', 'saturday' => '#e0cf9c', 'sunday' => '#8fb4d9', 'holiday' => '#7fbf7f'];
function hour_chart(array $s, array $lines, bool $compact = false): string {
    $axis = ['format' => 'hour', 'ticks' => [[0, '00:00'], [6, '06:00'], [12, '12:00'], [18, '18:00'], [24, '24:00']]];
    return chart($lines, 'Average players online by UTC hour', 'players', $s, false, ['start' => 0, 'end' => 24, 'axis' => $axis, 'showTime' => !$compact, 'zero' => $compact, 'fill' => $compact, 'height' => $compact ? 133 : 212]);
}
function world_hours(array $s, array $hours): string {
    if (!$hours) return '';
    $points = [];
    foreach ($hours['all'] as $hour => $row) $points[] = ['at' => $hour, 'value' => $row['value']];
    return '<section class="panel graph-panel hours"><div class="panel-heading"><h2><a href="/stats#hours"><img src="/assets/site/hours.png" alt="When the world plays"></a></h2><small>Players by hour · UTC</small></div>' . hour_chart($s, [['points' => $points]], true) . '</section>';
}
function stats_view(array $s, array $d): string {
    $html = '<div class="page-heading"><h1>World stats</h1></div><div class="stats"><div><span>XP gained today</span><strong class="gain">+' . fmt($d['today']) . '</strong></div><div><span>Last 7 days</span><strong class="gain">+' . fmt($d['week'] / 1e6) . 'M</strong></div><div><span>Total XP</span><strong>' . fmt(array_sum($d['totals']) / 1e6) . 'M</strong></div></div>';
    $html .= '<section class="panel graph-panel"><h2>XP gained per day</h2>' . chart([['points' => $d['daily']]], 'World XP gained per UTC day', 'XP', $s, true, ['measure' => 'sum']) . '</section>';
    $sessions = $s['popular'] === 'sessions';
    [$values, $previous] = $sessions ? [$d['sessions'], $d['previous_sessions']] : [$d['skills'], $d['previous']];
    $total = array_sum($values); $skills = array_filter($values, fn($v) => $v > 0); arsort($skills); $slots = '';
    // Rank movement against the previous 7 days, once a full previous week exists.
    $before = null;
    if ($previous !== null) {arsort($previous); $before = array_flip(array_keys($previous));}
    $rank = 0;
    foreach ($skills as $type => $n) {
        $move = $before === null || !isset($before[$type]) ? 0 : $before[$type] - $rank++;
        $arrow = $move > 0 ? '<i class="up" title="Up ' . $move . ' since last week">▲' . $move . '</i>' : ($move < 0 ? '<i class="down" title="Down ' . -$move . ' since last week">▼' . -$move . '</i>' : '');
        $amount = fmt($n) . ($sessions ? ' session' . ($n === 1 ? '' : 's') : ' XP'); $share = fmt($n / $total * 100, 1) . '%';
        $slots .= '<div class="ehp-slot" tabindex="0" role="img" aria-label="' . e(SKILLS[$type] . ' · ' . $amount . ' · ' . $share . ($move ? ' · ' . ($move > 0 ? 'up ' : 'down ') . abs($move) : '')) . '" title="' . e(SKILLS[$type] . ' · ' . $amount) . '">' . icon(SKILLS[$type]) . '<b>' . $share . $arrow . '</b></div>';
    }
    $cells = [];
    foreach (STATS_TAB as $type) {
        $week = $d['new99s'][7][$type] ?? 0; $month = $d['new99s'][30][$type] ?? 0;
        $cells[$type] = ['<span class="pair">' . fmt($d['nineties'][$type] ?? 0) . ($week ? '<small class="gain">+' . fmt($week) . '</small>' : '') . '</span>', SKILLS[$type] . ' · ' . fmt($d['nineties'][$type] ?? 0) . ' players with 99 · +' . fmt($week) . ' this week · +' . fmt($month) . ' this month'];
    }
    $html .= '<div class="stats-pair"><section class="panel"><div class="panel-heading"><h2>Popular skills</h2>' . segments($s, 'popular', POPULAR_VIEWS, 'Popular skills view') . '</div><p class="muted">' . ($sessions ? 'Share of login sessions by the skill that gained the most EHP in the last 7 days.' : 'Share of all XP gained in the last 7 days.') . '</p>' . ($skills ? '<div class="ehp-grid">' . $slots . '</div>' : empty_message('No data yet.')) . '</section><section class="panel clan-levels"><h2>99s</h2><p class="muted">Tracked players with 99 in each skill.</p>' . skill_grid($cells) . '<p class="muted clan-total"><b>' . fmt(array_sum($d['nineties'])) . '</b> 99s · <b class="gain">+' . fmt(array_sum($d['new99s'][7])) . '</b> this week · <b>' . fmt($d['maxed']) . '</b> maxed</p></section></div>';
    $n = count($d['totals']); $sum = array_sum($d['totals']); $held = 0; $curve = [];
    // Log scale: the interesting part is the handful of players at the very top. Every point is an exact share at a real rank.
    foreach ($d['totals'] as $i => $xp) {
        $held += $xp; $at = log10(($i + 1) / $n * 100) + 2;
        if (!$curve || $at - end($curve)['at'] >= 0.01 || $i === $n - 1) $curve[] = ['at' => $at, 'value' => $held / $sum * 100];
    }
    $html .= lamps_view($s, $d['lamps']) . '<section class="panel graph-panel"><h2>Who holds the XP</h2>' . chart([['points' => $curve]], 'Share of XP held by the top players', '%', $s, false, ['start' => min(0, $curve[0]['at']), 'end' => 4, 'zero' => true, 'decimals' => 1, 'suffix' => ' of all XP', 'axis' => ['format' => 'players', 'total' => $n, 'ticks' => [[0, 'Top 0.01%'], [1, 'Top 0.1%'], [2, 'Top 1%'], [3, 'Top 10%'], [4, 'All players']]]]) . '</section>';
    $types = $s['day'] === 'all' ? ['all' => 'Average'] : DAY_TYPES; $lines = []; $legend = '';
    $holidays = 'Major US and European holidays: ' . implode(', ', holidays((int) gmdate('Y', (int) ($s['now'] / 1000))));
    $hidden = $s['hide'] === '' ? [] : explode(',', $s['hide']); $hasSamples = false;
    foreach ($types as $key => $label) {
        $points = [];
        foreach ($d['online'][$key] ?? [] as $hour => $h) $points[] = ['at' => $hour, 'value' => $h['value']];
        $off = in_array($key, $hidden, true);
        if ($points) $hasSamples = true;
        if ($points && !$off) $lines[] = ['points' => $points, 'label' => $label, 'color' => DAY_COLORS[$key] ?? null];
        if ($key !== 'all') {
            $toggle = implode(',', $off ? array_diff($hidden, [$key]) : [...$hidden, $key]);
            $tag = $points ? 'a href="' . url($s['canonical'], ['day' => 'split', 'hide' => $toggle, 'lamps' => $s['lamps'], 'popular' => $s['popular']]) . '" aria-label="' . ($off ? 'Show ' : 'Hide ') . $label . '"' : 'span';
            $legend .= '<' . $tag . ' class="' . ($off || !$points ? 'off' : 'on') . '" style="--chart:' . DAY_COLORS[$key] . '"' . ($key === 'holiday' ? ' title="' . e($holidays) . '"' : '') . '><span>' . $label . ($points ? '' : ' (no days yet)') . '</span></' . ($points ? 'a' : 'span') . '>';
        }
    }
    $html .= '<section id="hours" class="panel graph-panel day-lines"><div class="panel-heading"><h2>When the world plays</h2>' . segments($s, 'day', ONLINE_VIEWS, 'Online view') . '</div><p class="muted">Average players online by hour (UTC).</p>' . ($legend ? '<div class="legend">' . $legend . '</div>' : '') . ($lines ? hour_chart($s, $lines) : empty_message($hasSamples ? 'Choose a day type to display.' : 'No samples yet.')) . '</section>';
    return $html . visitors_view($s, $d['visitors']);
}
function clan_view(array $s, array $d): string {
    $clan = CLANS[$s['clan']]; $metric = CLAN_METRICS[$s['metric']]; $members = $d['members'];
    $about = array_filter([$clan['established'] === null ? null : 'Established ' . e($clan['established']), $clan['discord'] === null ? null : '<a href="' . e($clan['discord']) . '">Discord</a>', $clan['topic'] === null ? null : '<a href="https://lostcity.rs/t/' . $clan['topic'] . '">Forum thread</a>']);
    $html = '<div class="page-heading"><div><h1>' . e($clan['name']) . clan_icon($s['clan']) . '</h1>' . ($about ? '<span class="muted">' . implode(' · ', $about) . '</span>' : '') . '</div></div>';
    $average = clan_average($members, $s['metric'], false); $gained = clan_average($members, $s['metric'], true);
    $value = fn($v) => $s['metric'] === 'ehp' ? ehp($v) : fmt($v);
    $html .= '<div class="stats"><div><span>Tracked members</span><strong>' . fmt(count($members)) . '</strong></div><div><span>Average ' . $metric . '</span><strong>' . ($average ? $value(end($average)['value']) : '–') . '</strong></div><div><span>Average gained</span><strong class="gain">' . ($gained ? '+' . $value(end($gained)['value']) : '–') . '</strong></div></div>';
    if ($videos = $d['videos']) {
        $first = array_shift($videos);
        $html .= '<h2>Clan films</h2><section class="panel videos"><div class="video-main"><iframe loading="lazy" src="https://www.youtube-nocookie.com/embed/' . e($first['video_id']) . '" title="' . e($first['title']) . '" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe><p>' . e($first['title']) . ' <small>' . e($first['channel']) . ' · shared ' . gmdate('j M Y', (int) ($first['shared_at'] / 1000)) . '</small></p></div><div class="video-list">';
        foreach ($videos as $v) $html .= '<a href="https://www.youtube.com/watch?v=' . e($v['video_id']) . '" target="_blank" rel="noopener"><img src="https://i.ytimg.com/vi/' . e($v['video_id']) . '/mqdefault.jpg" alt="" loading="lazy" width="320" height="180"><span>' . e($v['title']) . '</span><small>Shared ' . gmdate('j M Y', (int) ($v['shared_at'] / 1000)) . '</small></a>';
        $html .= '</div></section>';
    }
    $html .= '<div class="clan-split"><section class="panel graph-panel"><div class="panel-heading"><h2>Average ' . $metric . ' per member</h2><div class="clan-controls">' . segments($s, 'metric', CLAN_METRICS, 'Metric') . segments($s, 'period', array_combine(array_keys(PERIODS), array_keys(PERIODS)), 'Time period') . '</div></div>' . chart([['points' => $average]], 'Average ' . $metric, $metric, $s, false, ['height' => 280]) . '</section>' . clan_levels($s, $d['levels'], array_map(fn($m) => end($m['series'])['ehp'], $members)) . '</div>';
    usort($members, fn($a, $b) => end($b['series'])['ehp'] <=> end($a['series'])['ehp']);
    $cells = array_map(fn($m) => [player_link($m['name'], $s['clans']), $m['level'] === null ? '–' : fmt($m['level']), ehp(end($m['series'])['ehp']), '<span class="gain">+' . $value(end($m['series'])[$s['metric']] - $m['series'][0][$s['metric']]) . '</span>'], $members);
    return $html . '<section class="panel"><h2>Members · ' . fmt(count($members)) . '</h2>' . table(['Player', 'Total level', 'EHP', $metric . ' gained'], $cells, $clan['name'] . ' members', 'EHP') . '</section>';
}
function account_nav(array $s): string {
    if (auth_user() === null) return '<nav class="account-nav" aria-label="Account"><a href="/login">Login</a></nav>';
    return '<nav class="account-nav" aria-label="Account"><a href="/settings"' . ($s['view'] === 'settings' ? ' aria-current="page"' : '') . '>Settings</a></nav>';
}
function page_body(array $s, $d): string {
    return match ($s['view']) {'home' => home_view($s, $d), 'player' => player_view($s, $d), 'hiscores' => hiscores_view($s, $d), 'records' => records_view($s, $d), 'players' => players_view($s, $d), 'guides' => guides_view($s, $d), 'clans' => $s['clan'] === null ? clan_hiscores_view($s, $d) : clan_view($s, $d), 'stats' => stats_view($s, $d), 'youtube' => youtube_view($s, $d), 'pkers' => pkers_view($s, $d)};
}
function site_header(array $s): string {
    $ways = $sub = '';
    foreach (['hiscores' => 'rank', 'clans' => 'clans', 'records' => 'hall', 'pkers' => 'wild'] as $view => $art) {
        $label = NAV[$view];
        $ways .= '<a href="/' . $view . '"><img width="170" height="66" src="/assets/site/go-' . $art . '.png" alt="' . $label . '"></a>';
        $sub .= '<a class="narrow" href="/' . $view . '">' . $label . '</a>';
    }
    if ($s['view'] !== 'home') $sub = '<a href="/">Home</a>' . $sub;
    $sub .= '<a href="/#gains">XP gains</a>';
    foreach (['stats', 'players', 'guides', 'youtube'] as $view) {
        $sub .= '<a href="/' . ($view === 'guides' ? 'guides/ehp' : $view) . '">' . NAV[$view] . '</a>';
    }
    $hero = '<header class="hero"><a href="/"><img src="/assets/site/map.gif" alt="Lost City Labs"></a><button id="door" aria-label="Enter the shed in Lumbridge Swamp" title="Enter the shed"></button></header>';
    $utility = '<div class="utility"><a href="https://' . game_year() . '.lostcity.rs/title" target="_blank" rel="noopener">Lost City</a> &nbsp; | &nbsp; ' . account_nav($s) . '</div>';
    $counter = '<a id="counter" hidden href="/stats#labs-visitors" title="Page loads, excluding known crawlers">Visits <b></b></a>';
    $search = !empty($s['inline_search']) ? '' : search_form();
    return $hero . '<div class="layout"><aside class="shelf"><nav class="ways" aria-label="Featured">' . $ways . '</nav><nav class="sub" aria-label="Site">' . $sub . '</nav>' . $counter . '</aside><div class="find">' . $search . $utility . '</div>';
}
function clan_register(array $s, string $body): string {
    $links = '<nav class="back"><a href="/">Return to Lost City Labs</a>' . ($s['clan'] ? ' &nbsp; · &nbsp; <a href="/clans">All clans</a>' : '') . '</nav>';
    $standards = '';
    foreach (CLANS as $key => $clan) {
        $standards .= '<a href="/clans/' . $key . '"><img alt="" src="/assets/site/' . $key . '.png" width="76" height="96">' . e($clan['name']) . '</a>';
    }
    return $links . '<nav class="standards" aria-label="Clans">' . $standards . '</nav><div class="roll"><main>' . $body . '<img class="wax" src="/assets/site/seal.png" width="64" height="64" alt=""></main></div>' . $links;
}
function document(array $s, string $body, string $notice = ''): string {
    $title = $s['view'] === 'player' ? display_name($s['name']) : (($s['clan'] ?? null) !== null ? e(CLANS[$s['clan']]['name']) : (['settings' => 'Settings', 'error' => 'Error'] + NAV)[$s['view']]);
    $prefix = world_prefix();
    $meta = '';
    if (isset($s['meta'])) {
        [$description, $image] = $s['meta']; $origin = auth_origin('LABS_SITE_ORIGIN');
        $meta = '<meta name="description" content="' . e($description) . '"><meta property="og:site_name" content="Lost City Labs"><meta property="og:title" content="' . ($s['view'] === 'home' ? 'Lost City Labs' : $title . ' · Lost City Labs') . '"><meta property="og:description" content="' . e($description) . '"><meta property="og:url" content="' . e($origin . $prefix . $s['share']) . '"><meta property="og:image" content="' . e($origin . $prefix . $image) . '"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta name="twitter:card" content="summary_large_image"><meta name="theme-color" content="#90c040">';
    }
    $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $title . ' · Lost City Labs</title>' . $meta . '<link rel="icon" href="/assets/stats.png" sizes="25x24"><link rel="icon" href="/assets/touch-icon.png" sizes="200x200"><link rel="apple-touch-icon" href="/assets/touch-icon.png"><link rel="stylesheet" href="/style.css?v=62"><script src="/app.js?v=23" defer></script><script type="module" src="/chart.js?v=13"></script></head><body class="' . e($s['view'] === 'stats' ? 'world' : $s['view']) . '"' . ($s['view'] !== 'error' && http_response_code() < 400 ? ' data-track-visits' : '') . '>' . $notice . (in_array($s['view'], ['records', 'player'], true) ? achievement_filter() : '');
    $page = $s['view'] === 'clans' ? clan_register($s, $body) : site_header($s) . '<main>' . $body . '</main></div>';
    // Only links and forms change worlds. Assets, external links and fragment targets are shared.
    if ($prefix) $page = str_replace(['href="/', 'action="/'], ['href="/2004/', 'action="/2004/'], $page);
    $switch = ($prefix ? '' : '/2004') . ($s['share'] ?? '/');
    $footer = '<footer><span><a href="https://discord.gg/yk4eC8jB8s">Discord</a> · <a href="https://github.com/LostCityRS/Labs">Source code</a></span><a href="' . e($switch) . '">Switch to ' . ($prefix ? '2005' : '2004') . ' →</a></footer>';
    return $html . '<div class="' . ($s['view'] === 'clans' ? 'register' : 'shell') . '">' . $page . $footer . '</div></body></html>';
}
