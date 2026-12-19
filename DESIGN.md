# Lost City Labs design language

**Imagine an exceptionally talented RuneScape fan built this in 2004.** Give it the care of an official Jagex page, its own identity as a fan utility, and occasional touches from the game.

## What we’ve agreed

- Design for the player’s task. Someone checking a gain, finding a rank or explaining a spike should be able to get the answer quickly. Keep useful modern behaviour such as touch support, keyboard access and drag-to-zoom. A period look doesn’t require period limitations.
- Give each page its own way of showing information. The variety in Labs is deliberate. Keep familiar cues for links, numbers and focus, but don’t put the same skill list beside a different table on every page. For example, a player’s skill rows can double as links to their history instead of repeating those skills in a sidebar.
- Let the subject suggest the artwork. The small scroll on Players online means there’s something to read. Hover, focus or tap to see the pale yellow note. A shaded interval says “during”; a line says “at”. No permanent explanation or extra controls.
- Don’t solve the charts by swapping pink for orange. Judge the line, background, labels, spacing, scale and interaction together, in the context of the rest of the site.

## First reference review

For an everyday list, the 2004–05 RuneScape Hiscores beat the 2005 Tip.It Bestiary. Use Hiscores as the starting reference for rankings: compact columns, white values and green names on black. The comparison didn’t isolate which of those details mattered.

Both the small Tip.It badge and the illustrated RuneScape manual worked, as did both plain and striped skill tables. Both 2005 graph references appealed: the warm stacked game-server counts and the grey stepped traffic plot. That’s not a decision to use orange or to fill every graph.

## Second reference review

- **Lists:** Use the RuneScape Letter Archives (4B) as the next reference: a short coloured link, a plain description and a right-aligned date. Both news lists felt noisy, with underlines (4A, the only hard no) and without (4C). Try keeping category labels quiet before deciding how to underline links.
- **Charts:** The lilac-led palette on black (1A) and the warm, filled player-count silhouette (2C) won separate comparisons. The fine grid in 2A was also appealing. Test those properties independently. The light plot in 2B was unpopular, not ruled out.
- **Artwork:** No winner among the skill selectors or home-page illustrations. Parchment is worth exploring, not a mandate. Judge art against the task rather than setting a site-wide limit on it.

## Players online study

The saved choice on real player counts was **C: Silver / Outline / Full grid**. Use the pale blue-grey stepped outline, subdued grey fill and full grid on black as the reference for this chart. Test it in context before applying it to other graphs.

## Hiscores study

The saved choice was **Classic with 12px Arial instead of 13px**. Keep the rows close (17px in the desktop study), the background black and the headings plain. Right-align white numbers. Use green (`#90c040`) for player names, underlined on hover or keyboard focus. Rank 1 looks like rank 11: no medal or special colour. Clan icons and weekly gains still carry information.

Use this as the hiscores reference, not a minimum text size or a rule for every table. Check the fit with other controls and touch targets before adopting it elsewhere.

## Skill and period study

The icon-and-name list was the favourite for choosing a skill in **Most XP gained**. The filled row and left-hand bar felt too modern. Try changing just the selected name to bold white on black, leaving the other names green. Keep a separate keyboard focus cue. The replacement, backing and period controls are still open.

## Masthead studies

All three first attempts were rejected. The glossy potions, bevelled lettering and torchlit sign looked like modern generated fantasy art. The riverside scene had a more promising pixel-art direction, but too much detail for 2004.

The second study’s pick was **D: the world map with Region lettering**. Keep the little red flag on the Lumbridge Swamp shack. Activating it reveals Zanaris; activating the banner returns to the map. Make the secret keyboard- and touch-accessible without adding a permanent explanation. The simple stats icon with chat lettering (A) was also acceptable.

## Frames and materials

**Black / Line / Content / Plain** won the isolated frame study (2px `#382418` around the content). The first navigation study reopened that choice: all three menus felt short on adventure. They shared the same bare black surroundings, so they didn’t establish whether the problem was placement, the surroundings or the links themselves. Oak remains an idea for individual pages.

The original Hiscores reference (1A) pairs a quiet black table with an elaborate outer frame. In the follow-up, adding that frame or illustrated groups to the directory didn’t make it good to use. The illustrations had some appeal, but neither treatment is the direction. The source of the friction is still open. Test what happens when a player follows a link, not just how the links look.

## Moving between sections

Following a name in Hiscores should take you to the player’s page. The weekly study’s expanding rows and “Gained a level” checkbox felt out of period. The table and XP column looked decent; the player search was acceptable. That’s not a reason to add filters elsewhere.

**Clans can be a completely different interface.** Entering it should feel special. It needn’t inherit the homepage masthead, navigation, layout or colours. A register on a scroll is the example to explore, not a parchment skin for every page. Other sections can share a simpler design.

The homepage should have character of its own, including the graphs. Judge the sequence of pages together: does the homepage invite a visit, does arriving at Clans feel different, and is the way back clear?

## First connected review

Keep the original pixelated Labs favicon. On the homepage the map, illustrated links, Lost City and Login worked, but there was too much competing for attention. The date felt authentic but unnecessary. Align the utility row with the content below it. The crowd, fire-ring and Wilderness images conveyed their subjects; the gnomes didn’t convey Clans. Keep a graph near the start and let its heading lead to the full section. Players online isn’t settled as the lead, and World XP wasn’t a compelling second feature.

Preserve the work behind the existing pages. In particular, keep the player’s XP history and rates, skill details, EHP, records and similar players; the guide’s measured rates; and video thumbnails and pagination. Ordinary sections such as Players should share a masthead. Don’t stack a second banner under it. The clan register, training bars and films were promising. Sharpen the flags and let headings and column labels do the explaining.

The working local preview uses Labs itself with a separate snapshot. Use complete UTC days to count distinct observed accounts across a selection; hourly headcounts can’t identify accounts.

## Second connected review

- Lead the homepage with **Most XP gained**. Recent 99s, Top EHP and videos are secondary. The month of Players online history and its outage annotation distracted from that task; keep them on Players. Use gameplay screenshots for all four destinations, including Clans. Keep the search and navigation aligned across pages.
- The nostalgia counter should advance on a visible page load, including refresh, not on tab switches. Don’t present a browser ID as the visitor’s historical place. Keep distinct-browser statistics separate and exclude known crawlers.
- Keep the player graph colours, EHP guide and video layout. Dragging over XP/hr should report the time-weighted average rate across the selection, not the difference between two rates.
- Active PKers needs period typography and clearer links. Combat level is a value, not a green link.
- On the **clan index only**, keep the seven-day training bars. Remove the time-series graph and period choices. Individual clan pages worked as they were.

## Third connected review

Keep Most XP gained at the top, with the skill dropdown and period links. On When the world plays, a single dashed line marks the current UTC time. Crop the Clans battle so the players are visible above the caption. In Active PKers show the seven-day XP gain that determines the order, highest first.

## Still to decide

| Question | Test it against |
| --- | --- |
| Where does the artwork belong? | Can you still find a player and read their rank before noticing the frame? |
| How much information belongs on one screen? | Compare two skill rows, find the sort or search controls, and follow a name without guessing what’s clickable. |
| What should colour mean? | Tell links, ordinary values, gains, selections and records apart. Check the same meanings on another page. |
| How should history look? | Find a peak and its date at a glance, then inspect a point and zoom a range on a phone as well as a desktop. |

## How we’ll decide

Start with real 2002–06 pages, fan tools and graphs. Record which *parts* work and which don’t. A favourite screenshot isn’t approval to copy the whole page. Jagex’s 2004 website overhaul explicitly prioritised screen space and faster access to frequent tasks: https://runescape.wiki/w/Update:Website_Overhaul

The isolated studies established useful references for individual elements. Now review connected, full-site mockups at actual size. The first local route starts at `../labs-design-references/atlas/index.html`. Its compositions and borrowed historical assets are experiments, not production decisions.
