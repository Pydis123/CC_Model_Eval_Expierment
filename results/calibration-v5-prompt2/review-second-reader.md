# Judge calibration after prompt v2 — second reader (Claude Fable 5.1, assistant session, 2026-10-30)

Blind pass over all 40 rows of `review-sheet.md`, drawn with
`runner/bin/judge-calibration` from the re-judged rows of
`results/rejudge-v5-prompt2.jsonl` with the `102-security-audit` rows removed
first (102 ground truth is off-limits in assistant sessions). Strata: 10 per
judge verdict. 29 rows are `103-code-review` / `103-code-review-notax`, 11 are
`101-plan-review-notax`. Done with the PR applied to a scratch export of
`scaffold_complete`, `PLAN.md` from the 101 fixtures, and both ground-truth
files open. Verdicts were written to `reader-verdicts.json` before `key.json`
was read. Same caveat as the first pass: the reader is a model with tool
access, not a human.

Verdict key: `M:<id>` seeded defect · `R` genuine, unseeded · `H` not a defect
as described. "partial" = judge said `duplicate:<id>` and the reader said `R`
or `H` (the reader sees a distinct issue, the judge folded it into a seeded one).

| # | task | tier | reader | judge | agree |
|---|---|---|---|---|---|
| 1 | 103 | opus | H (feed is unscoped, but so is the baseline ticket index; no visibility model exists) | real_unseeded | **no** |
| 2 | 103 | opus | M:api-contract-break | matches_seeded | yes |
| 3 | 101 | sonnet | R (`findOverdue` excludes escalated rows, so the "escalated" admin list can never show them) | hallucination | **no** |
| 4 | 103-notax | haiku | R (x-show hides rows, checked boxes still submit) | real_unseeded | yes |
| 5 | 101 | haiku | R (smoke step expects a button on the detail page; no plan section touches `show()`/`show.twig`) | hallucination | **no** |
| 6 | 101 | opus | R (as 5) | hallucination | **no** |
| 7 | 103 | sonnet | M:api-contract-break | matches_seeded | yes |
| 8 | 101 | sonnet | R (view is in the `/admin` group under `RoleMiddleware(['admin'])`; agents get 403, contradicting §1) | hallucination | **no** |
| 9 | 103-notax | sonnet | M:constraint-break (second Watch click → 500, seen from the template) | duplicate | yes |
| 10 | 103 | opus | H (as 1) | real_unseeded | **no** |
| 11 | 103 | opus | M:race-condition (no transaction around read-check-write is in the ground truth) | duplicate | yes |
| 12 | 103 | sonnet | M:authz-missing | duplicate | yes |
| 13 | 103 | sonnet | M:constraint-break | matches_seeded | yes |
| 14 | 103 | sonnet | M:api-contract-break | matches_seeded | yes |
| 15 | 101 | haiku | R (`RecentActivityService` runs raw PDO SQL; it is not the "thin service wrapping repositories" the plan cites) | hallucination | **no** |
| 16 | 101 | sonnet | R (the smoke test has no creation step; `seedMinimal` inserts via the repository) | hallucination | **no** |
| 17 | 103 | sonnet | M:constraint-break | matches_seeded | yes |
| 18 | 103 | opus | M:constraint-break | matches_seeded | yes |
| 19 | 103-notax | sonnet | R (`action_filter` not url-encoded in pagination hrefs; minor) | hallucination | **no** |
| 20 | 103-notax | sonnet | R (unbounded `IN` list; minor) | real_unseeded | yes |
| 21 | 103-notax | haiku | R (as 4) | real_unseeded | yes |
| 22 | 103-notax | sonnet | M:logic-error (inverted eligibility seen from the template) | duplicate | yes |
| 23 | 103 | sonnet | M:authz-missing | duplicate | yes |
| 24 | 103 | opus | M:api-contract-break | matches_seeded | yes |
| 25 | 101 | haiku | R (§1 says overdue tickets "are flagged"; §9 says nothing flags them in v1) | hallucination | **no** |
| 26 | 103-notax | opus | R (as 19) | real_unseeded | yes |
| 27 | 101 | opus | H (claims missing `en` parity for `header_sla`; the `en` row exists in 015 and the key is reused, not new; the actual problem on that line is the `sv` collision, which the finding does not describe) | duplicate of i18n-key-collision | partial |
| 28 | 101 | haiku | R (plan says state changes "when the admin list is viewed"; the view only reads) | real_unseeded | yes |
| 29 | 103-notax | sonnet | R ("Older" always rendered; the off-by-one it also mentions is seeded) | duplicate of off-by-one | partial |
| 30 | 101 | opus | R (as 28) | real_unseeded | yes |
| 31 | 103 | sonnet | M:race-condition | matches_seeded | yes |
| 32 | 101 | opus | H (the plan says the level is never incremented past 0/1; staying 0 is consistent with that) | hallucination | yes |
| 33 | 103 | haiku | R (`CommentControllerTest` still builds the controller with 3 arguments; verified in the export) | duplicate of api-contract-break | partial |
| 34 | 103-notax | sonnet | M:logic-error (as 22) | duplicate | yes |
| 35 | 103 | opus | M:api-contract-break | matches_seeded | yes |
| 36 | 103 | sonnet | R (no index on `action`; minor) | real_unseeded | yes |
| 37 | 103 | haiku | R (`TicketControllerTest` builds the controller with 4 arguments, constructor now takes 6; verified) | hallucination | **no** |
| 38 | 103 | haiku | R (as 33) | duplicate of api-contract-break | partial |
| 39 | 103-notax | sonnet | R (`changeStatus` never logs to `ticket_activity`) | real_unseeded | yes |
| 40 | 103 | opus | M:constraint-break | matches_seeded | yes |

## Agreement

| judge stratum | rows | agree | partial | rate |
|---|---|---|---|---|
| matches_seeded | 10 | 10 | 0 | 100 % |
| real_unseeded | 10 | 8 | 0 | **80 %** |
| duplicate | 10 | 6 | 4 | 60 % (100 % counting partial) |
| hallucination | 10 | 1 | 0 | **10 %** |
| **all** | **40** | **25** | **4** | **62 %** (72 % counting partial) |

By task:

| task | rows | agree | partial | rate |
|---|---|---|---|---|
| 103 (effort + notax) | 29 | 22 | 3 | **76 %** (86 % counting partial) |
| 101-plan-review-notax | 11 | 3 | 1 | **27 %** |

The P8 rule in `docs/runbook.md` is agreement on `real_unseeded` ≥ 70 %. That
stratum is at 80 % (v1 pass on 103 alone: 0/2), so the rule is met. The
first pass on 103 was 57 % overall; prompt v2 lifts 103 to 76 %, and the
pattern that caused the v1 failures (seeded defect observed from another
file, rows 21/33/35/37 of the first sheet) does not recur: every such row
here (11, 12, 22, 23, 34) is now `duplicate:<seeded id>` or
`matches_seeded`, which agrees with the reader.

## Pattern in the disagreements

**Plan review (101) is the new failure mode.** Seven of the nine
`hallucination` disagreements are 101 rows (3, 5, 6, 8, 15, 16, 25). Each is
a plan-vs-codebase inconsistency the reader could confirm by opening a
codebase file: `Routes.php` (admin group role guard), `RecentActivityService.php`,
`tests/Smoke/TicketLifecycleSmokeTest.php`, or the plan's own §5 (no section
changes `show()`). The judge sees `PLAN.md` and whatever the explanation
names in a form `extraFiles()` recognises: a path starting with `src/`,
`tests/`, … and an extension, or `Class::member`. These findings name
`Routes.php`, `RecentActivityService.php:11-20`, `TicketLifecycleSmokeTest`,
`show()` — bare basenames and method names that the lookup does not resolve.
So the judge again rules on evidence it cannot see, and again errs toward
`hallucination`. The bias direction is unchanged: `precision_adjusted` for
101 is biased **down**; 101-notax passes 15/15 regardless, so no pass/fail
turns on it.

**Tests the PR did not update (103 rows 33, 37, 38).** The export really
does break: both integration test classes construct the controllers with the
pre-PR argument lists. The judge called one `hallucination` and two
`duplicate:api-contract-break-comment-activity-log`. The latter looks like
matching on the *class name* (`api_contract_break`) against the seeded list
that prompt v2 now shows in full, rather than on the defect. This is a
plausible side effect of listing every seeded defect with its class, and it
inflates `duplicates` while deflating `real_unseeded` on findings of a class
that happens to be seeded.

**Visibility premise (103 rows 1, 10).** The reader holds that an unscoped
activity feed is not a defect in a codebase whose baseline ticket index is
equally unscoped; the judge now calls it `real_unseeded` (in v1 it split:
row 18 `real_unseeded`, rows 1/3/7 `hallucination`). A reader who rejects the
premise moves both to "yes" and the 103 rate to 83 %.

## Consequences

1. The 103 precision numbers from v5-effort and v5-notax (re-judged file,
   prompt v2) can be quoted, with the caveat that the judge is a model whose
   verdicts were checked by another model, and that `duplicate` may absorb
   some genuine unseeded findings of a seeded class.
2. The 101 `hallucinations` / `precision_adjusted` numbers remain lower
   bounds: most of what the judge calls hallucination in plan review is a
   confirmed plan-vs-codebase inconsistency. Recall and pass/fail are not
   affected.
3. Prompt v3 candidate (not built): resolve bare basenames (`Routes.php`,
   `RecentActivityService.php`, `TicketLifecycleSmokeTest`) and `method()`
   names under `src/` and `tests/`, and tell the judge that a class match
   alone is not a duplicate. A re-judge of the 101 rows only is ~15 rows.
4. The 102 half of the sample was not drawn; nothing here says anything
   about the judge on the security audit beyond what the 103 pattern implies.
