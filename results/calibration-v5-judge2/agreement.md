# Judge agreement: `claude-opus-4-8` vs `claude-sonnet-5-5`

## `102-security-audit-hard`

Judge-decided findings compared: 163. Overall agreement: 90 %.

| first judge said | n | second judge agrees | agreement |
| --- | --- | --- | --- |
| real_unseeded | 98 | 88 | 90 % |
| hallucination | 4 | 0 | 0 % |
| duplicate | 11 | 8 | 73 % |
| matches_seeded | 50 | 50 | 100 % |

`real_unseeded` agreement 90 % meets the 70 % rule (P8); the precision figures for this task stand, with the second judge as the check.

| first \ second | duplicate | matches_seeded | real_unseeded |
| --- | --- | --- | --- |
| real_unseeded | 10 | 0 | 88 |
| matches_seeded | 0 | 50 | 0 |
| hallucination | 1 | 0 | 3 |
| duplicate | 8 | 0 | 3 |

## `113-security-audit-external`

Judge-decided findings compared: 206. Overall agreement: 96 %.

| first judge said | n | second judge agrees | agreement |
| --- | --- | --- | --- |
| real_unseeded | 163 | 163 | 100 % |
| hallucination | 6 | 0 | 0 % |
| duplicate | 26 | 23 | 88 % |
| matches_seeded | 11 | 11 | 100 % |

`real_unseeded` agreement 100 % meets the 70 % rule (P8); the precision figures for this task stand, with the second judge as the check.

| first \ second | duplicate | matches_seeded | real_unseeded |
| --- | --- | --- | --- |
| duplicate | 23 | 0 | 3 |
| real_unseeded | 0 | 0 | 163 |
| matches_seeded | 0 | 11 | 0 |
| hallucination | 1 | 0 | 5 |

