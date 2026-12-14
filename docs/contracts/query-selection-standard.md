# Paginated data selection standard

Applies to new and modified listings. The default rule is to **select a bounded number of candidates in the correct order, then load their details**. It is not a single SQL plan imposed on every domain. Evaluate plan changes against real data, correctness, and measurements.

## Selection and pagination

1. Select only keys and columns required for filtering, ordering, visibility, and the cursor. Join post bodies, profiles, and other display data after the final limit, unless they are essential to filtering or sorting.
2. Apply filters and visibility before limiting. Use an unambiguous final sort key, for example `published_at DESC, id DESC`. The cursor follows exactly the same order and is applied before expensive materialization, not after building all results.
3. Merge sources without duplicates before forming the final page. For a `top N` union under the same strict order, the `top N` unique items in each source are sufficient. Ordering and filtering must match. Group duplicate relationships in each source before applying its limit; preserve associated data such as the `MAX` of the matching link excerpt exactly.
4. LIMIT must not truncate global counts, aggregates, ranking, relevance scores, or the choice of a representative group record. These operations need their own justification. For example, “take 25 reports and then count all reports for the post” would change the meaning of the data.
5. Favor an existing owner-specific index (author, notification recipient) over a new universal window if the actual plan already reads few rows.

The mathematical correctness of an early limit is not enough to deploy it: with a literal `LIKE`, `ORDER BY … LIMIT` can cause MySQL to scan the entire chronological index instead of using a cheaper sequential selection. TinyCat therefore limits individual content-search branches only with FULLTEXT. It retains the original selection for literal terms; the final limit on narrow IDs before joining details applies in both cases.

## When to use a chronological probe

Use one only for an age-ordered listing where a dense filter through relationship tables causes needless lookup and sorting of many candidates. The probe reads a bounded chronological window, applies all necessary filters, and returns IDs. A full page from that window is the correct global result. An incomplete page **does not establish the end of the listing**: fall back to the original full selective path. Discard partial probe results when starting the fallback; do not return incomplete or duplicate results.

The bound must apply to work, not just to the number of returned rows. `LIMIT 50` over a filter that forces a scan of all 100,000 posts does not meet this condition. Check the materialized window and join order with `EXPLAIN ANALYZE`. A blanket chronological `FORCE INDEX` is not standard for sparse filters.

A probe needs a bounded size and a documented failure cost. A cheap necessary-condition check may skip the work (for example, when a tag has fewer relationships than the page size). Relationship count is not visible post count; the check must not replace active-author or publication filtering.

In TinyCat, `Social\Posts\Feed::recent_ids()` owns this mechanism: tags use a `max(256, limit × 16)` window and the media home feed uses `max(256, limit × 32)`, with a maximum limit of 100. The fallback for positive home filters does not force the chronological index. These sizes are bounded compromises verified against data, not a guarantee of an optimal plan for every distribution.

`Core/Database/Query::seek()` builds the lexicographic condition and bound
parameters for any number of keys with an explicit direction per column. Feeds,
content and entity search, comments, follows, and notifications use the same
mechanism, including in hand-written SQL. `Query::dateCursor()` standardizes the
`cursor_at` / `cursor_id` pair; an invalid or incomplete pair means the first page.
Numeric values are compared as exact integers, including IDs above 2^53.
The owner still determines order, filters, visibility, limits, and continuation
URLs. Using the shared predicate does not automatically change `limit + 1` or how
the end of the list is determined. `Posts/Archive::type()`, `predicate()`, and
`visible()` own media-filter normalization, its predicate, and post visibility.

## Acceptance criteria

- Preserve exact IDs, order, metadata, excerpts, visibility, and continuation URLs. Verify equal timestamps, multiple relationships, overlapping sources, new records between pages, and deep and invalid cursors.
- Verify common, rare, and empty results; hidden and future records; out-of-range limits; and full and incomplete pages on a real MySQL/MariaDB database.
- Save plans before and after the change with realistic parameters and data distributions. Distinguish candidates read from results, detail lookups, sorting, and materialization.
- Measure HTTP with identical data and settings, alternating baseline/candidate/candidate/baseline, without a concurrent test suite. Report p50, p95, SQL time and query count, all responses, and their normalized hashes. An in-process probe is diagnostic, not a substitute for HTTP results.
- Disclose fallback costs and regressions in other scenarios. Do not add an index, cache, or denormalization without further evidence and corresponding invalidation or write tests.

Measure changes using the [profiling guide](../performance/profiling.md).
Regression scenarios: `tests/performance/mysql-tag-window.php`, `tests/domains/search/search.php`
(MySQL/MariaDB), `tests/domains/status/archive-filters.php`, and query budgets.
