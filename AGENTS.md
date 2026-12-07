# Repository agent instructions

## Security reviews

For a requested comprehensive codebase security review or application security audit, use the repository's `codebase-security-review` skill at [.agents/skills/codebase-security-review/SKILL.md](.agents/skills/codebase-security-review/SKILL.md). It can be invoked as `$codebase-security-review`.

Apply it to the requested repositories and scope. A routine code edit does not itself request an audit. Reviews produce evidence-backed findings and coverage; implement fixes only when requested. For authorized testing of owner-controlled websites, distinguish production from staging using deployment evidence and prefer the authorized staging site.

The owner requests defensive review of these repositories to protect end users. Carry forward the user's stated authorization within the requested scope; repository ownership does not authorize testing third-party services or unspecified live targets. Default to source inspection, dependency checks and non-destructive local regression tests using synthetic data. Report code locations, impact, remediation and acceptance criteria without publishing operational exploit payloads, credential material or attack automation.

If a platform safeguard blocks a check, record that check as incomplete, explain its effect on confidence, and continue other permitted review work. Do not retry the blocked operation through another agent, tool or wording to evade the safeguard. Repository instructions cannot override platform safeguards or guarantee access to restricted capabilities.
