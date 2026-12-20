<h1><img src="public/assets/stats.png" width="44" height="42" align="absmiddle" alt=""> Lost City Labs</h1>

XP tracker for Lost City 2005 and 2004, inspired by anders' original Lost City Labs.

Live at https://labs.lostcity.rs

## Run locally

Install PHP and MySQL, then run:

```sh
mysql -e 'CREATE DATABASE labs' && mysql labs < schema.sql
mysql -e 'CREATE DATABASE labs_2005' && mysql labs_2005 < schema.sql && mysql labs_2005 < callbacks.sql
export LABS_DB_DSN='mysql:host=localhost;dbname=labs' LABS_2005_DSN='mysql:host=localhost;dbname=labs_2005'
export LABS_DB_USER=root LABS_API_KEY=dev LABS_SITE_ORIGIN=http://127.0.0.1:8080
php -S 127.0.0.1:8080 -t public
```

The site defaults to 2005. The `/2004/` prefix selects the original database. In production, the 2005 database uses views of the original clan, poll, video and visitor tables. XP, ranks, records and online counts are independent. Run `php src/refresh.php` and `php src/refresh.php --2005` every five minutes.

Legacy and explicit 2004 callbacks go to `public/ingest.php`. The 2005 receiver stores authenticated payloads in the 2005 inbox before acknowledging them. Run `php src/callbacks.php --2005` regularly. Failed imports remain pending; check the logged callback ID and player. The initial backlog has `is_logout=0` because delivery times are not reliable logout times.

## Similar players

For an installation predating Similar players, create the `similarity` table using its definition in the schema. For an existing single-model table, first run `ALTER TABLE similarity DROP PRIMARY KEY, ADD PRIMARY KEY (model, player_id);` so the next model can be built without replacing the live model's projections. Profiles are stored as `TEXT` because MySQL's `JSON` type re-serializes every profile on each player page; convert an older table with `ALTER TABLE similarity MODIFY profile TEXT NOT NULL;`.

Run `php src/refresh.php --similar` with the normal database environment before serving an updated similarity model or EHP rates. Incompatible projections fail with the rebuild command rather than serving an old ranking. Callbacks update each account, and the regular refresh job advances recent training windows hourly.

## XP per hour

For an installation predating XP/hr, create the `xp_brackets` table using its definition in the schema. The hourly refresh fills it with the EHP guide's player rate bars; until then they show "not enough data".

## Genie lamps

For an installation predating the lamp chart, create the `lamps` table using its definition in the schema. Every 5 minutes, the refresh counts a skill's XP from one logout to the next as lamped when it equals one, two or three lamps in a row, each giving 10 XP per level at the time it is rubbed. A lamp used on a skill trained in the same session is missed, and about 6% of matches are ordinary training that happens to equal a lamp, mostly in Woodcutting, Fishing and Mining.

## Popular skills by session

For an installation predating the Sessions view, create the `main_skills` table using its definition in the schema. The hourly refresh fills it; until then the view shows "No data yet". A login session is the gap between two snapshots of a player, counted for the skill that gained the most EHP in it. Hitpoints is passive and never wins; sessions gaining no EHP are skipped, and a player's first snapshot in the window is only a baseline.

## Labs visitors

Before deploying the redesign to an existing installation, run `mysql labs < migrations/site.sql` once. The deploy job only updates files. The counter starts at the first accepted page load, including refreshes, and returns the total in `X-Labs-Views`. It stores no per-view history. Both additions can remain in place if the application is rolled back.

For an existing installation, create the `visits` table using its definition in the schema before deploying visitor tracking. `/stats` counts distinct local-storage IDs, not people; only a UTC day and browser ID are retained. On `/hit`, HTTP 204 means accepted (possibly a repeat ID), and HTTP 200 with `X-Labs-Visit: crawler` means filtered without a write. Unknown automation can still count. Headline totals and returning visitors use the filtered baseline only; legacy data cannot be retroactively filtered. Returning visitors compares the last seven UTC days (including today) with the preceding seven, after 14 full days of filtered tracking.

## Community poll

For an installation predating the poll, create the `poll_weeks` and `poll_votes` tables using their definitions in the schema.

`src/polls.json` lists the polls. Each UTC week from `start` takes the next unused poll in file order. When no unused polls remain, the panel disappears until a new poll is added. Each week's poll is recorded in `poll_weeks` when the week is first viewed, so adding or reordering polls never swaps the running one; removing the running poll fails loudly until the week ends. Votes are stored per `slug` and option position, so give new polls new slugs and never reorder an existing poll's options. Icons are PNGs in `public/assets/poll`; `qty` draws an in-game stack count. Voting does not require signing in. A persistent browser session remembers each voter's first vote; clearing cookies or using another browser can allow another vote. Existing signed-in voters retain their account-keyed votes when their voting session is initialized. The legacy `discord_id` column also stores anonymous voter keys prefixed with `a:`.

## Historical records

The historical-records data file contains manually curated firsts and rank-one handovers from https://lostcity.rs/t/hiscore-history-2004/1811/2 . Its `source` field is a forum post number; dates are UTC calendar dates, and `note` preserves unresolved source discrepancies.

## YouTube

To add a creator, add their channel ID to `YOUTUBE_CHANNELS` in `src/youtube.php`; `youtube_listed()` decides which uploads count. For an installation predating feed failure tracking, create the `youtube_feed_failures` table using its definition in the schema.

## Hiscores account types

For an installation predating Pure and F2P, run `ALTER TABLE players ADD pure TINYINT AFTER skiller, ADD f2p TINYINT AFTER pure`, then `php src/refresh.php --ehp` to classify existing players. Only confirmed accounts are listed: omitted stats count as unknown unless Overall totals prove them.

## Active PKers

`/pkers` lists players who gained XP in the last seven days and whose Defence is at most 78% of the higher of their Strength and Ranged, most weekly XP first. The threshold was fitted to 30 hand-rated accounts; Attack and Magic did not separate PKers from mains. It is a guess from stats, not kill data: a main with balanced stats who PKs is not listed. The official hiscores omit levels below 15; an omitted level counts as 1 (Hitpoints as 10), so a listed combat level can be a few levels too low. A combat level shows the players within five levels of it (Wilderness level 5).

---

Join Discord: https://discord.gg/m5Q6ZZrbPH
