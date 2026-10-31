## Campaign `v5-vague`

registered: 2026-10-30T12:22:28Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet55=high, opus55=medium · sources: `results/results-v5-vague.jsonl` · generated: 2026-10-31T10:12:53Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 002-crud-ticket-tag-vague | haiku55 | 5 | 3/5 | 2/5 | — | — | — | $0.05 | — | 226 |
| 002-crud-ticket-tag-vague | sonnet55 | 5 | 5/5 | 4/5 | — | — | — | $0.48 | — | 206 |
| 002-crud-ticket-tag-vague | opus55 | 5 | 5/5 | 5/5 | — | — | — | $0.82 | — | 156 |
| 007-batch-close-rbac-vague | haiku55 | 5 | 5/5 | 5/5 | — | — | — | $0.04 | — | 201 |
| 007-batch-close-rbac-vague | sonnet55 | 5 | 5/5 | 5/5 | — | — | — | $0.35 | — | 139 |
| 007-batch-close-rbac-vague | opus55 | 5 | 5/5 | 5/5 | — | — | — | $0.78 | — | 164 |
| 108-query-budget-perf-vague | haiku55 | 5 | 5/5 | 5/5 | — | — | — | $0.05 | — | 189 |
| 108-query-budget-perf-vague | sonnet55 | 5 | 5/5 | 5/5 | — | — | — | $0.35 | — | 126 |
| 108-query-budget-perf-vague | opus55 | 5 | 5/5 | 5/5 | — | — | — | $0.83 | — | 163 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

