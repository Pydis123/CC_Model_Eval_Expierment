## Campaign `v5-convention`

registered: 2026-10-30T16:09:09Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet55=high, opus55=medium · sources: `results/results-v5-convention.jsonl` · generated: 2026-10-31T10:12:53Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 110-reopen-ticket | haiku55 | 5 | 5/5 | 5/5 | — | — | — | $0.02 | — | 99 |
| 110-reopen-ticket | sonnet55 | 5 | 5/5 | 4/5 | — | — | — | $0.27 | — | 95 |
| 110-reopen-ticket | opus55 | 5 | 5/5 | 5/5 | — | — | — | $0.55 | — | 101 |
| 111-sla-on-ticket-page | haiku55 | 5 | 5/5 | 5/5 | — | — | — | $0.01 | — | 63 |
| 111-sla-on-ticket-page | sonnet55 | 5 | 5/5 | 5/5 | — | — | — | $0.16 | — | 60 |
| 111-sla-on-ticket-page | opus55 | 5 | 5/5 | 5/5 | — | — | — | $0.30 | — | 55 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

