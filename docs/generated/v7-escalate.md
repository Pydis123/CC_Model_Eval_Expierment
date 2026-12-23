## Campaign `v7-escalate`

registered: 2026-12-23T01:36:56Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet56=medium, opus56=medium · sources: `results/results-v7-escalate.jsonl` · generated: 2026-12-23T11:25:03Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 002-crud-ticket-tag-vague | escalate | 5 | 5/5 | 4/5 | — | — | — | $0.21 | — | 184 |
| 007-batch-close-rbac-vague | escalate | 5 | 5/5 | 5/5 | — | — | — | $0.03 | — | 169 |
| 108-query-budget-perf-vague | escalate | 5 | 5/5 | 5/5 | — | — | — | $0.04 | — | 203 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Escalation chains: rung that passed

`002-crud-ticket-tag-vague` · `escalate` = haiku55 > sonnet56 > opus56 · passed at rung: haiku55 4 · sonnet56 0 · opus56 1

`007-batch-close-rbac-vague` · `escalate` = haiku55 > sonnet56 > opus56 · passed at rung: haiku55 5 · sonnet56 0 · opus56 0

`108-query-budget-perf-vague` · `escalate` = haiku55 > sonnet56 > opus56 · passed at rung: haiku55 5 · sonnet56 0 · opus56 0

Iteration i of a chain run is dispatched to the chain's i-th tier; `$/run` above is the whole chain's cost, so it is the cost of the policy, not of the tier that finally passed. `none` = no rung passed.

