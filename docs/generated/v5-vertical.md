## Campaign `v5-vertical`

registered: 2026-10-30T16:57:14Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet55=high, opus55=medium · sources: `results/results-v5-vertical.jsonl` · generated: 2026-10-31T10:12:53Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 112-ticket-priority-sla | haiku55 | 5 | 5/5 | 5/5 | — | — | — | $0.04 | — | 171 |
| 112-ticket-priority-sla | sonnet55 | 5 | 5/5 | 5/5 | — | — | — | $0.36 | — | 143 |
| 112-ticket-priority-sla | opus55 | 5 | 5/5 | 5/5 | — | — | — | $0.78 | — | 164 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

