# Retroactive RSS feed attribution

Standalone SQL scripts for MySQL/Percona 8.0+. The queries use the currently selected database and contain no credentials. Scripts 00–10 only read data.

## What counts as a match

- The post belongs to a user with the `bot` role, and the candidate feed belongs to the same bot.
- Stored Social links `social_post_links` → `social_links.normalized_url` are used, not a free-text mention of a domain.
- The host is converted to lowercase, and the leading `www.`, port, and trailing dot are removed. Other subdomains remain distinct. `example.com.evil.test` is not a match.
- An automatic proposal requires exactly one link domain and exactly one feed. Multiple feeds belonging to the same bot on the same domain are not attributed by choosing the lowest ID.
- A separate rule applies to Steam: `/groups/<group>/rss/` must match `/groups/<same-group>/announcements/…`. URL parameters and partial group names are not used. Numeric `/gid/…` URLs remain unresolved.

An unambiguous candidate under these rules is not proof of historical origin. Before writing, review the feed list and a sample of proposals, especially if feed URLs have changed in the past or some sources have been removed.

## Procedure

1. `00_inventory.sql`: verify the correct database, counts, and existence of the target table.
2. `01_summary.sql`: counts by match confidence.
3. `02_unique_candidates.sql`: specific `content_id` / `source_id` pairs with the supporting domain, feed URL, and a sample post. Before writing, export this list from HeidiSQL as a review reference.
4. `03_review_ambiguous.sql`, `04_unmatched_domains.sql`, `06_feed_collisions.sql`: ambiguous cases, missing domains, and feed collisions.
5. `07_steam_group_candidates.sql`, `08_steam_group_summary.sql`: separate proposals and counts by exact Steam group; export these specific pairs as well.
6. `09_apokalypsa_aliases_to_review.sql`: proposals for several specific RSS/web domain aliases for the `apokalypsa` database. **They are not included in any write.** Verify each one individually for factual correctness. The script also checks the feed ID, its expected domain, and its owner, so the rule does not extend to other feeds. `10_combined_summary.sql` then measures all groups in a single SELECT, without overlaps and at a common read time. It is suitable as a final overview.
7. After installing TinyCat 5.6.0, run `05_verify_known.sql`. The preceding SELECTs can also work without the new `bot_source_posts` table.
8. Only after reviewing the proposals and making a backup can `90_apply_unique_dry_run.sql` and `91_apply_steam_groups_dry_run.sql` be used separately. Both temporarily insert associations, and **the default final command is `ROLLBACK`**. They were not run in production as part of this task. A permanent write requires deliberately changing the final command to `COMMIT`. If an error occurs, first execute `ROLLBACK`.

The write scripts preserve existing associations and modify only `bot_source_posts`. They do not change text, author, publication time, GUID history, or feed definitions. Repeated runs skip already attributed posts; any concurrent conflict raises an error instead of overwriting someone else's association. They do not perform any domain alias attribution.

After the associations are added, subsequent imports will also follow on from previously scheduled posts newly attributed to a specific feed. Their stored times are not recalculated.

## Production findings on 2026-10-29

The check was performed through HeidiSQL on the `apokalypsa` database, Percona 8.0.46-37. Only SELECTs were executed; no migration or association backfill was performed.

| Final summary audit result | Posts |
| --- | ---: |
| One domain, one feed belonging to the same bot | 9,184 |
| Exact Steam group path | 153 |
| Domain alias proposals requiring verification | 288 |
| Domain matches neither a feed nor a proposed alias | 130 |
| Multiple candidate feeds; the path did not distinguish the source | 44 |
| Multiple domains in links | 9 |
| No usable link domain | 1 |
| Total bot posts at a single read time | 9,809 |

The initial inventory showed 9,810 posts in total, 9,802 bot posts, and 50 feeds. The data changed during the check; the final summary above uses one SELECT to avoid adding counts from different points in time. The target table `bot_source_posts` did not yet exist during the check, so the 5.6.0 migration is required before writing. The counts are a snapshot; further imports may change them.

Of the original 197 collisions, 153 posts were distinguished by the exact Steam group path: feed 12: 51, feed 28: 34, feed 29: 68. The basic and Steam proposals do not overlap; their final combined total is **9,337 posts (95.19%)**.

Alias proposals: feed 55 → `modrak.opinio.cz`: 100; feed 36 → `darknetdiaries.com`: 99; feed 49 → `novinky.cz`: 67; feed 59 → subdomains `mobilmania.zive.cz`, `vtm.zive.cz`, `doupe.zive.cz`, `avmania.zive.cz`: 22. If all these specific associations are confirmed, coverage would be 9,625 / 9,809 (98.12%). **These are proposals, not verified historical attributions**, and they are not included in the write scripts. Another 184 cases remain for manual review.

## Production backfill performed on 2026-10-29

After the update and verification of the target table, **9,330 associations** were added transactionally in the `apokalypsa` database: 9,177 by unambiguous domain and 153 by exact Steam group path. The original 12 associations were preserved; after COMMIT, a total of 9,342 associations and 472 unattributed bot posts were verified. Domain aliases were not used. The check before COMMIT confirmed zero missing planned associations, changed original associations, or changes to the text, authors, source feeds, or publication times of the monitored posts.

The tables `tinycat_feed_backup_20261029_01` (12 original associations) and `tinycat_feed_plan_20261029_01` (9,330 added associations, including the attribution rule and check values) were retained in production. They are audit records; the application does not use them. Do not reuse this batch's table names.

## Local verification of the scripts

### Second production batch after owner confirmation

On 2026-10-29, another 337 associations were added: darknetdiaries (36) 104, modrak (55) 100, novinky krimi (49) 67, Živě (59) 22, indiegala steam (28) 40, and Steam free / GrabFreeGames (12) 4. The owner explicitly confirmed the domain aliases; for Steam, all three RSS feeds were loaded and the group names verified. The extended rule accepts the exact prefix `/groups/<slug>/`, including `/events/`, and requires a single matching source belonging to the same bot even when there are multiple links.

The backup `tinycat_feed_backup_20261029_02` contains 9,343 original associations; the plan `tinycat_feed_plan_20261029_02` contains 337 new ones. All new and original associations were verified before COMMIT. The publication time of post 9287 changed concurrently from 2026-10-30 04:50:35 to 2026-10-29 20:43:54; the author, text, and feed remained the same. The association was subsequently inserted with a check of the new time, without modifying the post. After COMMIT: 9,680 associations in total, 135 unattributed bot posts. iDNES and removed sources were left untouched.

`php tests/tools/bot-source-attribution.php` uses an isolated test MySQL database. It verifies host normalization, restriction to the same bot, feed collisions, multiple domains, Steam paths, unchanged publication times, and the actual rollback of both write scripts using `ROLLBACK`. It does not use a production connection for the test.
