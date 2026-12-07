# Audit report contract

Use this contract for a full audit. For a narrower requested review, retain the same evidence quality and explicitly limit scope. Do not fill missing evidence with assumptions.

## Report sections

1. **Executive summary:** leading risks and immediate priorities, including an explicit statement if no vulnerabilities were confirmed.
2. **Security posture:** evidence-based assessment; distinguish tested controls from unknowns. A coverage percentage is not a security score.
3. **Scope:** repositories, branches/commits, inspected files/components, entry points, trust boundaries, environments and exclusions.
4. **Standards:** ASVS Level 2 baseline and applicable Level 3 requirements; other applicable OWASP, CWE, SSDF, CIS, Cyber Essentials and data-protection guidance. Record verified editions/identifiers, source URLs and lookup dates; state offline/unverified mappings.
5. **Findings:** severity-ordered, with the record below for each root cause and every affected location.
6. **Dependency and maintenance report:** installed versus declared/deployed versions; direct/transitive/bundled components; advisory sources/dates, affected and fixed versions, applicability, active exploitation evidence, unsupported/abandoned software and unavailable inventory. A clean scanner result does not verify current dependencies.
7. **Missing controls:** separate exploitable failures, missing defense in depth, maintenance risk and best-practice improvements.
8. **Missing regression tests:** behavioral cases for authorization, multiple users/tenants, state/concurrency, alternate endpoints, bypasses and failure paths relevant to the findings.
9. **Prioritized remediation:** root cause, affected locations, practical project-compatible fix, dependencies/order, acceptance criteria and verification. Review alone does not authorize applying fixes.
10. **Manual/runtime verification:** exact local/staging conditions, steps, expected result and why static evidence is insufficient. Mark unexecuted tests explicitly.
11. **Coverage matrix:** account for every category below.
12. **Unreviewed material:** identify unavailable or unread files, components, companion applications, environments, configuration and services.
13. **Limitations/blockers:** tool/access failures, missing policy, assumptions, offline advisories and unresolved questions; state how they affect confidence and completion.

Report defensive evidence and secure acceptance criteria under the skill's defensive review scope. A verification plan need not contain an operational exploit or attack script. Record blocked checks and their effect on confidence explicitly.

## Finding record

- **ID/title:** stable unique identifier and specific root cause.
- **Severity:** Critical, High, Medium, Low or Informational, justified by impact and prerequisites. Include a CVSS vector only if actually assessed; distinguish severity from confidence.
- **Confidence/status:** High/Medium/Low confidence and Confirmed, Potential or Requires Runtime Verification. Confirmed code evidence does not imply a runtime exploit was executed. Not Applicable is a disposition for a rejected candidate, not an actionable vulnerability.
- **Classification:** relevant CWE and OWASP category/ASVS requirement with version; explicitly flag an unverified or unavailable mapping.
- **Location/evidence:** affected repository, commit, exact file/line references and minimal redacted code evidence; include all locations for a shared root cause.
- **Behavior/data flow:** entry point, attacker control, reachable sink/action, relevant validation/authorization/ownership checks and compensating controls, and why those controls fail or might fail.
- **Prerequisites/impact:** authentication and permissions required, deployment assumptions, affected users/tenants, security and business consequences, and safe reproduction or verification steps.
- **Remediation/tests:** practical secure implementation, root-cause fix and behavioral regression/acceptance tests; state what remains unverified.
- **References:** relevant official advisories/CVEs and authoritative implementation guidance, with applicability distinguished from mere package presence.

Group duplicate root causes without dropping locations. Keep hypotheses, observed hardening gaps and verified vulnerabilities distinct. An actionable record should contain enough evidence and acceptance criteria to create an issue without guessing.

## Coverage categories

For each category give **status**, **files/components and evidence or commands inspected**, **finding IDs/verified controls**, and **gaps or next verification step**. Status is Reviewed, Partial, Not Reviewed, Requires Runtime Verification, Not Applicable (with rationale), or Outside Requested Scope. Missing runtime/configuration evidence is not automatically Not Applicable. Mark independent or remediation verification complete only when actually performed.

| # | Category |
| --- | --- |
| 1 | Architecture and threat modelling |
| 2 | Authentication and account security |
| 3 | Authorisation and access control |
| 4 | Injection vulnerabilities |
| 5 | Request and browser security |
| 6 | Input validation and output sanitisation |
| 7 | File uploads and file handling |
| 8 | API security |
| 9 | JWT, OAuth and SSO |
| 10 | Business logic |
| 11 | Race conditions and concurrency |
| 12 | Multi-tenancy and tenant isolation |
| 13 | Cryptography and secrets |
| 14 | Database security |
| 15 | Dependencies and CVEs |
| 16 | Unsupported and abandoned software |
| 17 | PHP-specific security |
| 18 | Laravel-specific security |
| 19 | FuelPHP-specific security |
| 20 | Video and third-party integrations |
| 21 | Logging and monitoring |
| 22 | Error handling and information disclosure |
| 23 | Infrastructure and deployment |
| 24 | HTTP security headers |
| 25 | CI/CD and Git security |
| 26 | Denial of service and resource abuse |
| 27 | GDPR and data protection |
| 28 | Security regression tests |
| 29 | Independent verification |
| 30 | Remediation verification |
