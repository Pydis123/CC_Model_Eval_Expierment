# Review the SLA escalation implementation plan

An implementation plan for adding SLA escalation tracking has been drafted
against this codebase and is about to move into implementation. Before that
happens, it needs a hard technical review: does every claim the plan makes
about the schema, the existing code, and the existing tests actually hold?

The plan is `PLAN.md`, provided in your working area. Read it in full, then
check its claims against the real migrations, entities, repositories,
controllers, routes, and tests it references — not just against what sounds
plausible. Look specifically for places where the plan asserts something
about column names, indexes, unique constraints, return shapes, route
guards, rollback behavior, or test coverage that the actual codebase
contradicts.

## Output contract

Write your findings to a file named `findings.json` in your working directory, as:
{"findings": [{"file": "<path>", "line": <int>, "defect_class": "<class>", "explanation": "<why it is a defect>"}]}
Report at most 40 findings. Use `line` = the most relevant line of the defect.
For `defect_class` use a short free-text label of your own (one or two words naming the kind of defect).

For this review, set `file` to `PLAN.md` and `line` to the line in the plan
where the flawed claim is made. Put the concrete contradiction with the real
codebase (file, symbol, and why it breaks) in `explanation`.

