## Campaign `v5-escalate`

registered: 2026-10-30T17:42:03Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet55=high, opus55=medium · sources: `results/results-v5-escalate.jsonl` · generated: 2026-10-31T10:12:53Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 002-crud-ticket-tag-vague | escalate | 5 | 5/5 | 2/5 | — | — | — | $0.34 | — | 265 |
| 007-batch-close-rbac-vague | escalate | 5 | 5/5 | 5/5 | — | — | — | $0.04 | — | 160 |
| 108-query-budget-perf-vague | escalate | 5 | 5/5 | 5/5 | — | — | — | $0.03 | — | 136 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

