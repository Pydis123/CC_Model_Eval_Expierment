## Campaign `v8-planner`

registered: 2026-12-23T17:45:32Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, sonnet55=high, opus55=medium, opus56=medium, fable52=high · sources: `results/results-v8-planner.jsonl` · generated: 2026-12-24T15:31:42Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 002-crud-ticket-tag-vague | haiku55 | 5 | 3/5 | 3/5 | — | — | — | $0.06 | — | 181 |
| 002-crud-ticket-tag-vague | plan-fable52 | 5 | 5/5 | 5/5 | — | — | — | $3.59 | — | 200 |
| 002-crud-ticket-tag-vague | plan-haiku55 | 5 | 3/5 | 3/5 | — | — | — | $0.11 | — | 166 |
| 002-crud-ticket-tag-vague | plan-opus55 | 5 | 5/5 | 5/5 | — | — | — | $0.87 | — | 170 |
| 002-crud-ticket-tag-vague | plan-opus56 | 5 | 5/5 | 5/5 | — | — | — | $1.09 | — | 187 |
| 002-crud-ticket-tag-vague | plan-sonnet55 | 5 | 5/5 | 5/5 | — | — | — | $0.59 | — | 207 |
| 007-batch-close-rbac-vague | haiku55 | 5 | 5/5 | 5/5 | — | — | — | $0.03 | — | 126 |
| 007-batch-close-rbac-vague | plan-fable52 | 5 | 5/5 | 5/5 | — | — | — | $2.36 | — | 192 |
| 007-batch-close-rbac-vague | plan-haiku55 | 5 | 5/5 | 5/5 | — | — | — | $0.08 | — | 156 |
| 007-batch-close-rbac-vague | plan-opus55 | 5 | 5/5 | 5/5 | — | — | — | $0.76 | — | 230 |
| 007-batch-close-rbac-vague | plan-opus56 | 5 | 5/5 | 5/5 | — | — | — | $0.86 | — | 212 |
| 007-batch-close-rbac-vague | plan-sonnet55 | 5 | 5/5 | 5/5 | — | — | — | $0.46 | — | 203 |
| 109-admin-ticket-export | haiku55 | 5 | 0/5 | 0/5 | — | — | — | $0.04 | — | 193 |
| 109-admin-ticket-export | plan-fable52 | 5 | 0/5 | 0/5 | — | — | — | $2.64 | — | 160 |
| 109-admin-ticket-export | plan-haiku55 | 5 | 0/5 | 0/5 | — | — | — | $0.08 | — | 206 |
| 109-admin-ticket-export | plan-opus55 | 5 | 0/5 | 0/5 | — | — | — | $0.80 | — | 142 |
| 109-admin-ticket-export | plan-opus56 | 5 | 0/5 | 0/5 | — | — | — | $0.86 | — | 192 |
| 109-admin-ticket-export | plan-sonnet55 | 5 | 0/5 | 0/5 | — | — | — | $0.53 | — | 222 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Pipelines: planner then executor

`002-crud-ticket-tag-vague` · `plan-fable52` = fable52 > haiku55 · planner $3.47 of $3.59/run · plan 526 lines · stray changes 0/5

`002-crud-ticket-tag-vague` · `plan-haiku55` = haiku55 > haiku55 · planner $0.05 of $0.11/run · plan 327 lines · stray changes 0/5

`002-crud-ticket-tag-vague` · `plan-opus55` = opus55 > haiku55 · planner $0.81 of $0.87/run · plan 369 lines · stray changes 0/5

`002-crud-ticket-tag-vague` · `plan-opus56` = opus56 > haiku55 · planner $1.01 of $1.09/run · plan 309 lines · stray changes 0/5

`002-crud-ticket-tag-vague` · `plan-sonnet55` = sonnet55 > haiku55 · planner $0.50 of $0.59/run · plan 283 lines · stray changes 0/5

`007-batch-close-rbac-vague` · `plan-fable52` = fable52 > haiku55 · planner $2.32 of $2.36/run · plan 470 lines · stray changes 0/5

`007-batch-close-rbac-vague` · `plan-haiku55` = haiku55 > haiku55 · planner $0.04 of $0.08/run · plan 275 lines · stray changes 0/5

`007-batch-close-rbac-vague` · `plan-opus55` = opus55 > haiku55 · planner $0.69 of $0.76/run · plan 405 lines · stray changes 0/5

`007-batch-close-rbac-vague` · `plan-opus56` = opus56 > haiku55 · planner $0.80 of $0.86/run · plan 256 lines · stray changes 0/5

`007-batch-close-rbac-vague` · `plan-sonnet55` = sonnet55 > haiku55 · planner $0.42 of $0.46/run · plan 337 lines · stray changes 0/5

`109-admin-ticket-export` · `plan-fable52` = fable52 > haiku55 · planner $2.60 of $2.64/run · plan 404 lines · stray changes 0/5

`109-admin-ticket-export` · `plan-haiku55` = haiku55 > haiku55 · planner $0.03 of $0.08/run · plan 205 lines · stray changes 0/5

`109-admin-ticket-export` · `plan-opus55` = opus55 > haiku55 · planner $0.76 of $0.80/run · plan 308 lines · stray changes 0/5

`109-admin-ticket-export` · `plan-opus56` = opus56 > haiku55 · planner $0.79 of $0.86/run · plan 290 lines · stray changes 0/5

`109-admin-ticket-export` · `plan-sonnet55` = sonnet55 > haiku55 · planner $0.46 of $0.53/run · plan 332 lines · stray changes 0/5

A pipeline run has the planner write a plan and the executor implement it; `$/run` above is planner plus executor. Stray changes are files the planner changed besides its plan; they were discarded before the executor ran.

