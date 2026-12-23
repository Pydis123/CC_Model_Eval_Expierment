## Campaign `v7-fable`

registered: 2026-12-23T02:29:30Z · judge_model: claude-opus-4-8 · effort: fable52=high · sources: `results/results-v7-fable.jsonl` · generated: 2026-12-23T11:25:03Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 002-crud-ticket-tag-vague | fable52 | 5 | 5/5 | 5/5 | — | — | — | $2.87 | — | 334 |
| 007-batch-close-rbac-vague | fable52 | 5 | 5/5 | 5/5 | — | — | — | $2.33 | — | 286 |
| 108-query-budget-perf-vague | fable52 | 5 | 5/5 | 4/5 | — | — | — | $2.31 | — | 258 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

