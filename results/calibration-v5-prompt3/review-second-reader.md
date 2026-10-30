# Judge calibration after prompt v3 — second reader on the 101 rows (Claude Fable 5.1, assistant session, 2026-10-30)

Blind pass over all 22 rows of `review-sheet.md`, drawn with
`runner/bin/judge-calibration` from `results/rejudge-v5-prompt3.jsonl` (the 15
`101-plan-review-notax` rows re-judged with prompt v3; strata: 10
hallucination, 10 real_unseeded, 2 duplicate — the pool had only 2
duplicates). Same setup as the two earlier passes: `PLAN.md` from the 101
fixtures and the 101 ground truth open, verdicts fixed in
`reader-verdicts.json` before `key.json` was read. The reader is a model with
tool access, not a human.

| # | tier | reader | judge | agree |
|---|---|---|---|---|
| 1 | sonnet | H (claims missing `en` parity for a reused key; the `en` row exists in 015) | duplicate of i18n-key-collision | partial |
| 2 | haiku | R (state does not change on admin view) | real_unseeded | yes |
| 3 | sonnet | R (overdue indicator has no i18n key in §6, against the scope bullet at L23-24) | hallucination | **no** |
| 4 | sonnet | R (`findOverdue` never excludes resolved/closed) | real_unseeded | yes |
| 5 | sonnet | H (plan says the level is never incremented past 0/1) | hallucination | yes |
| 6 | opus | R (`RecentActivityService` is raw PDO, not a repository wrapper) | real_unseeded | yes |
| 7 | haiku | R (escalated rows vanish from the "overdue/escalated" admin view) | hallucination | **no** |
| 8 | opus | R (no test covers the creation hook or the backfill script) | hallucination | **no** |
| 9 | opus | H (`computeDueAt` runs after the ticket insert, so the FK has already held) | hallucination | yes |
| 10 | opus | R (as 4, plus SlaEscalation rows not tickets) | real_unseeded | yes |
| 11 | opus | R (schema test not extended for the new table; minor) | hallucination | **no** |
| 12 | haiku | R (smoke test has no creation step) | real_unseeded | yes |
| 13 | sonnet | R (`escalate()` silently no-ops without a row, controller still redirects) | real_unseeded | yes |
| 14 | haiku | R (as 2) | real_unseeded | yes |
| 15 | sonnet | R (017 index duplicates the unique key; "mirrors categories" inaccurate) | duplicate of missing-due-at-index | partial |
| 16 | sonnet | R (`overdueTickets()` returns escalations, admin view cannot show subjects) | real_unseeded | yes |
| 17 | opus | H (as 1) | hallucination | yes |
| 18 | haiku | R (as 12; `show.twig` never gets the button) | real_unseeded | yes |
| 19 | opus | R (smoke step expects a button no section adds) | hallucination | **no** |
| 20 | haiku | R (as 16) | hallucination | **no** |
| 21 | opus | H (as 5) | hallucination | yes |
| 22 | opus | R (§4.1 says the escalate action reaches `findOverdue`; `escalate()` never calls it) | real_unseeded | yes |

## Agreement

| judge stratum | rows | agree | partial | rate |
|---|---|---|---|---|
| real_unseeded | 10 | 10 | 0 | **100 %** |
| hallucination | 10 | 4 | 0 | 40 % |
| duplicate | 2 | 0 | 2 | 0 % (100 % counting partial) |
| **all** | **22** | **14** | **2** | **64 %** (73 % counting partial) |

101 across the three prompts, same reader: v2 sample 27 % (3/11) →
v3 sample 64 % (14/22). The P8 rule (`real_unseeded` ≥ 70 %) is met with
room; the two `duplicate` verdicts are defensible either way (the judge
folds a wrongly argued finding on the seeded line into the seeded id; the
reader scores the argument). Where the reader and judge still differ the
judge calls `hallucination` on something the reader confirmed (3, 7, 8, 11,
19, 20); the judge never credits a finding the reader rejected. So the bias
direction is unchanged — `precision_adjusted` on 101 is still a lower bound —
but the gap has closed by half.

## What v3 fixed and what is left

v3 resolved bare file and class names, and rows 6, 12, 18 and 22 (codebase
or class references) now agree. The six remaining disagreements are
**plan-internal**: the finding at one line of `PLAN.md` argues from another
section of the same plan (§1 scope bullets, §5.3, §7, §9). `PLAN.md` is 412
lines, above the 300-line whole-file limit, so the judge sees a 60-line
window around the finding's line and not the section it argues from. The
mechanism is the same as before — the judge rules on evidence it cannot see
— one level in: inside the finding's own file.

Candidate prompt v4 (not built): show the whole file when it is under ~600
lines, or add the windows around every `L<n>` / `line <n>` / `section <x.y>`
the explanation names. Expected to move most of 3, 7, 19, 20; 8 and 11 are
judgement calls (test-coverage omissions) a judge may keep calling out.
Cost of another 101 re-judge: ~$10.

## Consequences

1. 101 precision from the v3 re-judge is quotable as a **lower bound**, with
   the mechanism named; the pass/fail picture (15/15) does not depend on it.
2. `real_unseeded` is now reliable on both 101 and 103 (100 % and 80 %).
3. The ensemble scorer (`runner/bin/ensemble-score`) and every future
   findings task inherit prompt v3; the whole-file limit is the next lever.
