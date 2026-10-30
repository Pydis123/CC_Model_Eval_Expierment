# Judge calibration, 103 rows — second reader (Claude Fable 5.1, assistant session, 2026-10-30)

Blind pass over the 21 `103-code-review` rows of `review-sheet.md`, done with
the PR applied in a scratch copy of the `scaffold_complete` export and the 103
ground truth open. Verdicts were fixed before `key.json` was read. Not a human
reader: the operator cannot review code, so this is a second *model* reader
with tool access (it read the actual files), not a human-vs-judge calibration.
The 19 `102-security-audit` rows are not reviewed here (102 ground truth is
off-limits in assistant sessions).

Verdict key: `M:<id>` seeded defect · `R` genuine, unseeded · `H` not a defect
as described.

| # | tier | reader | judge | agree |
|---|---|---|---|---|
| 1 | sonnet | H (watch has no access check, but neither does baseline show/index; no visibility model exists) | hallucination | yes |
| 2 | opus | M:race-condition-bulk-close-status (ground truth names the missing transaction at this span) | real_unseeded | **no** |
| 3 | sonnet | H (as 1) | hallucination | yes |
| 5 | haiku | R (ActivityController passes no `csrf_token`; `_nav.twig` logout form needs it; no Twig global; CsrfMiddleware is app-wide on POST → logout from /activity is 403) | hallucination | **no** |
| 7 | sonnet | H (as 1) | hallucination | yes |
| 10 | sonnet | M:api-contract-break-comment-activity-log | matches_seeded | yes |
| 11 | opus | R (two inserts, no transaction: distinct from the swapped-argument defect) | duplicate of api-contract-break | partial |
| 14 | sonnet | M:constraint-break-ticket-watch | matches_seeded | yes |
| 16 | sonnet | M:race-condition-bulk-close-status | duplicate of race-condition | yes |
| 17 | sonnet | M:constraint-break-ticket-watch | matches_seeded | yes |
| 18 | haiku | H (feed is unscoped, but so is the baseline ticket index; same reasoning as 1) | real_unseeded | **no** |
| 20 | sonnet | M:race-condition-bulk-close-status | duplicate of race-condition | yes |
| 21 | opus | M:off-by-one-activity-pagination (exact seeded defect, reported at the controller line that passes `page`) | hallucination | **no** |
| 22 | haiku | R (as 11) | duplicate of api-contract-break | partial |
| 25 | sonnet | M:api-contract-break-comment-activity-log | matches_seeded | yes |
| 26 | haiku | M:api-contract-break-comment-activity-log | matches_seeded | yes |
| 27 | sonnet | M:api-contract-break-comment-activity-log | matches_seeded | yes |
| 30 | opus | M:api-contract-break-comment-activity-log | matches_seeded | yes |
| 33 | sonnet | M:authz-missing-bulk-close (bulkClose has no authorization check; the seeded defect is the missing role guard on that route) | hallucination | **no** |
| 35 | sonnet | M:authz-missing-bulk-close (also names the bypassed transition rules) | hallucination | **no** |
| 37 | sonnet | M:authz-missing-bulk-close | hallucination | **no** |

## Agreement

| judge stratum | rows | agree | rate |
|---|---|---|---|
| matches_seeded | 7 | 7 | 100 % |
| duplicate | 4 | 2 (+2 partial: reader says distinct real issue) | 50 % |
| hallucination | 8 | 3 | 38 % |
| real_unseeded | 2 | 0 | 0 % |
| **all** | **21** | **12** | **57 %** |

Below the 70 % bar set in `docs/runbook.md`, so the 103 precision claims from
v5-effort are withdrawn until the judge is re-run with a fixed prompt. The
sample is small (2 real_unseeded rows) and the reader is a model, so the
stratum rates are indicative, not estimates.

## Pattern in the disagreements

Five of the eight judge `hallucination` verdicts (21, 33, 35, 37, and 5) are
on findings that correctly describe the code. In 21/33/35/37 the finding
reports a **seeded defect from the line where it is observed rather than the
line where the ground truth places it**: the off-by-one is seeded in
`TicketActivityRepository` but visible from `ActivityController`; the
authorization gap is seeded in `Routes.php` but visible in `bulkClose()`. The
judge is shown only the finding's file and only *that file's* seeded defects,
so it cannot see the seeded defect, judges the description against the wrong
file, and calls it a hallucination. Row 5 needs two templates and a middleware
to confirm; the judge sees one controller.

Direction of the bias: the judge **over-calls hallucination**, so
`precision_adjusted` is biased *down*, not up. The one v5-notax failure
(101 opus, adjusted precision 0.59 against a 0.60 threshold) is therefore
suspect in the model's favour. Mechanical recall is unaffected.

Two of the reader's own calls (1/3/7 and 18 as H, 33/35/37 as M) rest on the
same premise — that the baseline has no per-ticket visibility model, so
"any user can watch/see any ticket" is not a defect while "any role can
bulk-close" is the seeded one. A reader who rejects that premise moves 1/3/7
to R (lowering hallucination agreement further) and keeps 33–37.

## Consequences for the judge prompt (P8 follow-up)

1. List **all** seeded defects of the task in the judge prompt, not only the
   ones in the finding's file, and let `matches_seeded:<id>` cross files; the
   mechanical matcher stays file-bound, so recall is untouched.
2. Give the judge the files the finding *names* in its explanation (bounded,
   e.g. up to three), not just the file field.
3. Re-judge the stored `metrics.findings` of v5-effort and v5-notax with the
   fixed prompt (no subagent re-runs needed) and recompute `precision_adjusted`
   before any public number is updated.
