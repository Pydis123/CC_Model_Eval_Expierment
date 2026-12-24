## Campaign `v8-pilot`

registered: 2026-12-23T17:28:45Z · judge_model: claude-opus-4-8 · effort: haiku55=medium, fable52=high · sources: `results/results-v8-pilot.jsonl` · generated: 2026-12-24T15:31:42Z

| task | tier | N scored | pass | pass iter 1 | recall mean (min–max) | prec. mech. | prec. adj. | $/run | judge $/run | wall s |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 002-crud-ticket-tag-vague | plan-fable52 | 1 | 1/1 | 1/1 | — | — | — | $3.93 | — | 183 |
| 002-crud-ticket-tag-vague | plan-haiku55 | 1 | 1/1 | 1/1 | — | — | — | $0.08 | — | 154 |

`pass` is the frozen pipeline gate (recall ≥ 0.5 and adjusted precision ≥ 0.6 on findings tasks); `$/run` is the subagent's list-price cost summed over its iterations, judge cost separate. Rerouted and errored runs are listed in `N scored` and excluded from every rate.

### Pipelines: planner then executor

`002-crud-ticket-tag-vague` · `plan-fable52` = fable52 > haiku55 · planner $3.84 of $3.93/run · plan 500 lines · stray changes 0/1

`002-crud-ticket-tag-vague` · `plan-haiku55` = haiku55 > haiku55 · planner $0.03 of $0.08/run · plan 364 lines · stray changes 0/1

A pipeline run has the planner write a plan and the executor implement it; `$/run` above is planner plus executor. Stray changes are files the planner changed besides its plan; they were discarded before the executor ran.

