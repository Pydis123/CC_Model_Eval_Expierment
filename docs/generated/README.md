# Generated result tables

One fragment per campaign in `results/campaigns.json`, written by

```bash
php runner/bin/cli report-campaigns            # all capacity campaigns
php runner/bin/cli report-campaigns --campaign=v5-effort,v5-notax
```

from the result rows the manifest names, plus any re-judge files it lists
(`rejudge`). Do not edit these files; regenerate them after a campaign
finishes or a re-judge lands, and commit them with the results. The public
documents (`README.md`, `docs/findings-v*.md`, `docs/presentation/`) quote
from here.

Columns: `N scored` excludes rerouted and errored runs (listed in
parentheses); `pass` is the frozen gate; `pass iter 1` is the first-iteration
pass; recall is the mechanical recall with its min–max over the cell; the two
precisions are mechanical and judge-adjusted; `$/run` is the subagent's
list-price cost summed over iterations, judge cost separate.
