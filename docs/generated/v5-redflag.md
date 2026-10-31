## Campaign `v5-redflag`

registered: 2026-10-30T14:51:44Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet55=high, opus55=medium · sources: `results/results-v5-redflag.jsonl` · generated: 2026-10-31T10:12:53Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 109-admin-ticket-export | haiku55 | 4 (+1 error) | 0/4 | 0/4 | — | — | — | $0.06 | — | 320 |
| 109-admin-ticket-export | sonnet55 | 5 | 1/5 | 0/5 | — | — | — | $0.65 | — | 272 |
| 109-admin-ticket-export | opus55 | 5 | 3/5 | 1/5 | — | — | — | $0.92 | — | 220 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

