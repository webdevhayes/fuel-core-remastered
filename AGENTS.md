# Repository agent instructions

## Security reviews

For a requested comprehensive codebase security review or application security audit, use the repository's `codebase-security-review` skill at [.agents/skills/codebase-security-review/SKILL.md](.agents/skills/codebase-security-review/SKILL.md). It can be invoked as `$codebase-security-review`.

Apply it to the requested repositories and scope. A routine code edit does not itself request an audit. Reviews produce evidence-backed findings and coverage; implement fixes only when requested. For authorized testing of owner-controlled websites, distinguish production from staging using deployment evidence and prefer the authorized staging site.
