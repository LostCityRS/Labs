<?php
// Cron, every 5 minutes, including 00:00 UTC.
require __DIR__ . '/lib.php';
if (($argv[1] ?? null) === '--ehp') {rebuild_ehp($db); exit;}
if (($argv[1] ?? null) === '--similar') {rebuild_similar($db, $now); exit;}
if (($argv[1] ?? null) === '--records') {rebuild_records($db, isset($argv[2]) ? [$argv[2]] : array_keys(RECORDS)); exit;}
// A count-site outage must not stop XP gains and weekly awards from refreshing.
try {
    refresh_players($db, $now, function () use ($now) {
        // Cloudflare otherwise reuses an old reading across sampling runs.
        $title = file_get_contents("https://2004.lostcity.rs/title?t=$now", false, stream_context_create(['http' => ['timeout' => 10]]));
        if ($title === false) throw new RuntimeException('Fetching the online player count failed');
        preg_match('/currently ([\d,]+) people playing/', $title, $match) ?: throw new RuntimeException('Player count not found on /title');
        return (int) str_replace(',', '', $match[1]);
    });
} finally {
    transaction($db, 'refreshing gains', fn() => refresh_gains($db, $now));
    refresh_ehp_weeks($db, $now);
    refresh_world_xp($db, $now);
    refresh_lamps($db, $now);
    // Quiet accounts still need their rolling training window advanced.
    if (intdiv($now, 300000) % 12 === 0) {
        rebuild_similar($db, $now, true);
        refresh_xp_brackets($db, $now);
        refresh_main_skills($db, $now);
        try {refresh_clan_videos($db);} finally {refresh_youtube_videos($db, $now, 'youtube_feed', 'youtube_unavailable');}
    }
}
