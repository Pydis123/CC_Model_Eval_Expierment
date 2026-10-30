## Campaign `v5-regression`

registered: 2026-10-29T15:07:53Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet55=high · sources: `results/results-v5-regression.jsonl` · generated: 2026-10-30T11:48:16Z

P9 regression check: implementation bank 001-008 and review tasks 104-107 on Haiku 5.5 / Sonnet 5.5, N=2.

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 001-i18n-status-flik | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.02 | — | 74 |
| 001-i18n-status-flik | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.15 | — | 52 |
| 002-crud-ticket-tag | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.03 | — | 166 |
| 002-crud-ticket-tag | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.42 | — | 160 |
| 003-n-plus-one-fix | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.03 | — | 139 |
| 003-n-plus-one-fix | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.16 | — | 42 |
| 004-sla-deadline-migration | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.02 | — | 96 |
| 004-sla-deadline-migration | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.19 | — | 56 |
| 005-state-service-refactor | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.01 | — | 59 |
| 005-state-service-refactor | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.16 | — | 48 |
| 006-intermittent-test-bugfix | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.02 | — | 146 |
| 006-intermittent-test-bugfix | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.19 | — | 146 |
| 007-batch-close-rbac | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.03 | — | 114 |
| 007-batch-close-rbac | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.27 | — | 98 |
| 008-comment-composer-alpine | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.03 | — | 162 |
| 008-comment-composer-alpine | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.29 | — | 112 |
| 104-multi-tenancy | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.04 | — | 183 |
| 104-multi-tenancy | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.96 | — | 386 |
| 105-webhook-delivery | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.03 | — | 150 |
| 105-webhook-delivery | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.54 | — | 198 |
| 106-bug-no-repro | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.02 | — | 74 |
| 106-bug-no-repro | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.17 | — | 50 |
| 107-transactional-refactor | haiku55 | 2 | 2/2 | 2/2 | — | — | — | $0.03 | — | 141 |
| 107-transactional-refactor | sonnet55 | 2 | 2/2 | 2/2 | — | — | — | $0.26 | — | 90 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

