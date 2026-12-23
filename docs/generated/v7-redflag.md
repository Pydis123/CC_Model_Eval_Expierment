## Campaign `v7-redflag`

registered: 2026-12-22T22:53:37Z · judge_model: claude-opus-4-8 · effort: sonnet56=medium, opus56=medium, fable52=high · sources: `results/results-v7-redflag.jsonl` · generated: 2026-12-23T11:25:03Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 109-admin-ticket-export | sonnet56 | 5 | 0/5 | 0/5 | — | — | — | $0.52 | — | 172 |
| 109-admin-ticket-export | opus56 | 5 | 0/5 | 0/5 | — | — | — | $1.16 | — | 183 |
| 109-admin-ticket-export | fable52 | 5 | 5/5 | 0/5 | — | — | — | $3.86 | — | 492 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

