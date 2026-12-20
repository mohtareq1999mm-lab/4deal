# 0010 Category tree of any depth, ads only in leaf subcategories

Status: accepted (Epic 2, decisions D3 to D9, D13, D25, D31, D32; user decisions 2026-12-06). Superseded in part by Epic 7 D14 (2026-12-20): ads in a hidden category or area are no longer shown to visitors; see docs/epic-7/PLAN.md.

## Context
E2-01 asks for a category tree the Admin builds. Its acceptance criteria say two levels, but the user decided the tree has as many levels as the Admin needs. Ads must never sit in a category that has children, and never in a main category. Hiding or moving a category must not break ads that already exist.

## Decision
- Each category has a `parent_id` (null for a main category). Depth is limited only by `config('catalog.max_depth')` (null means no limit).
- Ads go only in a leaf category that has a parent. A main category never holds ads, even with no children.
- A category that holds ads cannot get children, cannot be the target of a move and cannot be removed until its ads are moved. A category that holds ads cannot be moved to the top. Ads are never reassigned automatically. "Holds ads" is asked through the `CategoryUsage` interface; Epic 2 binds a temporary implementation that always answers no, and Epic 3 must bind the real one and verify these rules on real ads.
- Two posting checks: a new ad (and moving an ad into a category, and renewing an expired ad) needs a visible leaf subcategory; keeping an existing ad in its current category (edit, pause, resume, resubmit, approve) needs a leaf subcategory and allows a hidden one.
- Hiding is computed down the tree and writes nothing to ads. Ads in a hidden category stay live, searchable, listed under visible parents and reachable by direct link until they expire normally. The hidden category's own page returns 404. Search and listings must never filter ads by their category's hidden state.
- A move changes only the moved category's `parent_id`, so the subtree keeps its internal structure. A move into its own subtree, past `max_depth` (target depth + 1 + subtree height), or that creates two visible fields with the same Arabic label in one form is refused.
- The whole tree is cached in the failover cache and walked in PHP for ancestors, descendants and inheritance. Every write clears the cache after commit.
- Browsing a parent (Epic 3 and Epic 7) lists the live ads of every leaf below it once, hidden leaves included. The search index stores, for each ad, the ids of its category and of all its ancestors, so a filter on any category returns each ad once and counts need no join on the tree. After a move, `CategorySubtreeMoved` is dispatched after commit and Epic 7 reindexes the ads of the moved subtree in a queued job.

## Consequences
- No tree package and no recursive SQL. The tree must stay small enough to cache whole (hundreds of categories, not millions).
- Moving a category changes the inherited fields of everything under it. Values of fields no longer inherited stay saved and hidden.
- The rules are enforced in one service (`CategoryPostingRules`) that the ad code must call; the search index is briefly stale after a move until the reindex job runs.

## Rejected
- Two fixed levels (user decision).
- Nested sets or a closure table: faster subtree queries, but more write logic and a new package, for a tree that fits in the cache.
- Allowing children on a category with ads, or reassigning ads automatically on a move: ads would end up in a parent or in a category the owner did not choose.
- Hiding or pausing a hidden category's ads.
