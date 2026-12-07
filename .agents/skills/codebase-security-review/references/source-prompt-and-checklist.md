# Supplied security audit prompt and checklist

This is the user-supplied prompt/response, reformatted for reference. It is a proposed audit standard, not an assessment of these repositories. Verify time-sensitive claims (including framework maintenance, advisories and standard versions) against current evidence. Suggested schedules and tooling are reference options, not instructions to create automations or execute live tests. The skill entrypoint defines the requested review's scope and permissions.

When asking an AI model to perform a security review of your codebase, I would go significantly beyond the common vulnerabilities such as CSRF, XSS and SQL injection.
You want the AI to review the application as a whole, including its architecture, authentication, authorisation, business logic, dependencies, infrastructure, data handling and configuration. A codebase can be free of common injection vulnerabilities but still have significant security flaws.
For your PHP, FuelPHP, Laravel, API and SaaS applications, I would use the following as a comprehensive security audit checklist.
## 1. Comprehensive security checklist
Authentication and account security
* Authentication bypass
* Broken authentication
* Weak password hashing algorithms
* Weak password policies
* Brute-force attacks
* Credential stuffing
* Username and email enumeration
* Missing login rate limiting
* Insecure password reset mechanisms
* Password reset token reuse
* Missing token expiration
* Multi-factor authentication bypass
* Insecure remember-me functionality
* Hardcoded credentials
* Default credentials
* Insecure account recovery
* Account takeover vulnerabilities
* Session fixation
* Session hijacking
* Session replay attacks
* Sessions not invalidated after logout
* Sessions not invalidated after password changes
* Incorrect session-to-user association
* Authentication race conditions
* Incorrect handling of concurrent logins
* Insecure impersonation functionality
Authorisation and access control
This is particularly important because automated vulnerability scanners often struggle to identify these issues.
* Broken access control
* Insecure Direct Object References (IDOR)
* Broken Object Level Authorization (BOLA)
* Broken Function Level Authorization (BFLA)
* Broken Object Property Level Authorization (BOPLA)
* Horizontal privilege escalation
* Vertical privilege escalation
* Missing permission checks
* Incorrect role-based access control (RBAC)
* Incorrect ownership validation
* Unprotected administrative endpoints
* Unprotected API endpoints
* Client-side-only permission checks
* Mass assignment vulnerabilities
* Parameter tampering
* Access to another user's records
* Unauthorised file and media access
* Permission changes not reflected in active sessions
* Fail-open authorisation mechanisms
* Inconsistent authorisation between application and API
Injection vulnerabilities
Vulnerability	What the AI should check
SQL injection (SQLi)	Manipulation of database queries
Blind SQL injection	Indirect exploitation of database queries
Cross-site scripting (XSS)	Stored, reflected and DOM-based XSS
Command injection	User input reaching operating system commands
Remote code execution (RCE)	Execution of unauthorised code
Server-side template injection (SSTI)	Malicious input processed by template engines
Client-side template injection	Unsafe client-side template evaluation
NoSQL injection	Manipulation of NoSQL queries
LDAP injection	Manipulation of directory queries
XML injection	Unsafe construction of XML
XML External Entity (XXE)	Unsafe XML parsing
HTML injection	Unauthorised HTML rendering
CSS injection	Manipulation of styles and potential data leakage
HTTP header injection	Manipulation of HTTP headers
CRLF injection	HTTP response splitting
Email header injection	Manipulation of email recipients or headers
CSV/formula injection	Malicious formulas in exported spreadsheets
Log injection	Manipulation of application logs
PHP object injection	Unsafe object deserialisation
Expression language injection	Unsafe evaluation of expressions
Prototype pollution	Manipulation of JavaScript object prototypes
Regular expression injection	Unsafe user-controlled regular expressions
Request and browser security
* Cross-Site Request Forgery (CSRF)
* Server-Side Request Forgery (SSRF)
* Cross-Origin Resource Sharing (CORS) misconfiguration
* Cross-Site WebSocket Hijacking (CSWSH)
* Clickjacking
* Open redirects
* Host header injection
* HTTP request smuggling
* HTTP response splitting
* HTTP parameter pollution
* Web cache poisoning
* Web cache deception
* Cross-origin information leakage
* Insecure cookie configuration
* Missing Secure cookie attributes
* Missing HttpOnly cookie attributes
* Incorrect SameSite cookie attributes
* Sensitive information in URLs
* Unsafe browser local storage usage
* Unsafe postMessage() handling
* Mixed HTTP and HTTPS content
* Unsafe third-party scripts
* Missing Subresource Integrity (SRI), where appropriate
Input validation and output sanitisation
* Missing server-side validation
* Reliance on frontend validation
* Incorrect input sanitisation
* Incorrect context-specific output encoding
* Missing allowlist validation
* Type juggling vulnerabilities
* Unsafe type coercion
* Integer overflows
* Negative value manipulation
* Null value manipulation
* Unexpected array or object input
* Unicode and encoding bypasses
* Double URL encoding
* Validation bypass through alternative content types
* Oversized input payloads
* Missing minimum and maximum length restrictions
* Unsafe rich-text editors
* Unsafe Markdown rendering
* Unsafe user-generated HTML
* Unsafe dynamic URLs
* Trusting hidden form fields
* Trusting user-supplied identifiers
* Unsafe handling of JSON, XML and multipart requests
* Regular Expression Denial of Service (ReDoS)
File uploads and file handling
* Unrestricted file uploads
* Malicious file uploads
* Executable file uploads
* PHP web shell upload risks
* File extension validation bypass
* MIME type spoofing
* Missing file signature validation
* Double file extensions
* Path traversal / directory traversal
* Local File Inclusion (LFI)
* Remote File Inclusion (RFI)
* Arbitrary file reads
* Arbitrary file writes
* Arbitrary file deletion
* Zip Slip vulnerabilities
* Zip bombs
* Decompression bombs
* Unsafe archive extraction
* Unsafe symbolic link handling
* Predictable filenames
* File overwrite vulnerabilities
* Missing file ownership checks
* Publicly accessible private uploads
* Missing file size restrictions
* Unsafe SVG uploads
* Unsafe image processing
* Unsafe PDF processing
* Unsafe document conversion
* Temporary file exposure
* Insecure file permissions
* Missing malware scanning where appropriate
* Unsafe file metadata handling
* Unsafe FFmpeg or ImageMagick invocation
API security
The AI should specifically review against the OWASP API Security Top 10 as well as the general OWASP standards.
* Missing API authentication
* Broken object-level authorisation
* Broken function-level authorisation
* Broken object property-level authorisation
* Excessive data exposure
* Unrestricted resource consumption
* Missing API rate limiting
* API enumeration
* Predictable resource identifiers
* Unsafe API consumption
* Unprotected legacy API versions
* Undocumented and forgotten endpoints
* Debug and development endpoints
* Insecure webhook endpoints
* Missing webhook signature verification
* Webhook replay attacks
* API token leakage
* Overprivileged API tokens
* Tokens without expiration
* Incorrect token revocation
* Insecure pagination
* Unrestricted bulk operations
* Unsafe filtering and sorting parameters
* Sensitive information in API responses
* Missing request schema validation
* GraphQL introspection exposure where inappropriate
* GraphQL query complexity and depth abuse
* WebSocket authentication and authorisation
* Insecure API versioning
JWT, OAuth and SSO security
* JWT signature verification bypass
* JWT algorithm confusion
* Acceptance of unsigned tokens
* Weak signing secrets
* Missing token expiration validation
* Missing issuer validation
* Missing audience validation
* Token substitution attacks
* Refresh token reuse
* Insecure refresh token storage
* OAuth redirect URI manipulation
* Missing OAuth state validation
* Missing PKCE where required
* Missing OpenID Connect nonce validation
* Excessive OAuth scopes
* SSO account linking vulnerabilities
* Incorrect identity provider trust
* Token leakage through URLs and logs
* Incorrect token revocation
Business logic vulnerabilities
These are some of the most important issues to ask an AI to investigate because they are highly specific to how your application operates.
* Bypassing required workflow steps
* Performing actions in an incorrect order
* Manipulating application state
* Invalid state transitions
* Bypassing approval processes
* Duplicate submissions
* Duplicate transaction processing
* Race conditions
* Time-of-check to time-of-use vulnerabilities (TOCTOU)
* Missing database transactions
* Missing idempotency protections
* Replay attacks
* Manipulating prices, quantities or balances
* Bypassing usage restrictions
* Bypassing account restrictions
* Manipulating booking or scheduling systems
* Unauthorised record modification
* Unauthorised record deletion
* Abuse of legitimate application functionality
* Inconsistent validation between endpoints
* Trusting client-supplied timestamps
* Incorrect handling of simultaneous requests
* Incorrect association of users with records
* Unsafe handling of partial failures
* Fail-open behaviour when services are unavailable
Multi-tenancy and SaaS security
Given your Laravel tenant/landlord architecture, I would make this a dedicated section of any security review.
* Cross-tenant data leakage
* Cross-tenant authentication
* Cross-tenant authorisation
* Tenant identifier manipulation
* Incorrect tenant database selection
* Missing tenant query scoping
* Tenant global scope bypass
* Incorrect landlord database access
* Incorrect tenant context initialisation
* Tenant context persisting between requests
* Tenant context persisting between queue jobs
* Shared Redis cache leakage
* Cache key collisions between tenants
* Shared session leakage
* Shared file storage leakage
* Incorrect S3 bucket or object permissions
* Incorrect tenant-specific configuration
* Cross-tenant search results
* Cross-tenant exports and reports
* Cross-tenant notifications
* Cross-tenant WebSocket channels
* Cross-tenant scheduled tasks
* Tenant impersonation vulnerabilities
* Tenant provisioning vulnerabilities
* Tenant deletion and data retention issues
* Tenant isolation failures in long-running workers
* Unauthorised access to landlord administration
* Incorrect tenant resolution through domains or HTTP headers
Cryptography and secrets management
* Hardcoded secrets
* Exposed API keys
* Exposed database credentials
* Exposed encryption keys
* Secrets committed to Git history
* Secrets included in frontend bundles
* Secrets included in logs
* Weak encryption algorithms
* Deprecated cryptographic algorithms
* Weak password hashing
* Insecure random number generation
* Predictable security tokens
* Insufficient token entropy
* Encryption without integrity protection
* Encryption key reuse
* Missing encryption key rotation
* Insecure key storage
* Incorrect initialisation vector or nonce usage
* Timing attacks
* Unsafe comparison of security tokens
* Missing encryption in transit
* Missing encryption at rest where required
* Disabled TLS certificate verification
* Custom cryptography implementations
Database security
* Excessive database user privileges
* Unsafe raw SQL queries
* Incorrect prepared statement usage
* Unsafe dynamic table or column names
* Unencrypted sensitive database fields where required
* Missing database constraints
* Missing unique constraints affecting identity or security
* Missing referential integrity
* Orphaned records
* Incorrect cascade deletion
* Unsafe database migrations
* Production data in development environments
* Sensitive data in database seeds
* Sensitive data in database backups
* Publicly accessible database backups
* Incorrect soft-delete handling
* Unauthorised access to soft-deleted records
* Database connection leakage
* Database transaction isolation issues
* Unsafe database connection switching
Dependencies and software supply chain
This should cover direct and transitive dependencies, not just the packages explicitly installed by developers.
* Known CVEs
* Vulnerable Composer packages
* Vulnerable NPM packages
* Vulnerable Python packages
* Vulnerable system packages
* Vulnerable Docker base images
* End-of-life PHP versions
* End-of-life Node.js versions
* End-of-life operating systems
* Unsupported frameworks
* Abandoned packages
* Unmaintained libraries
* Vulnerabilities without available patches
* Dependency confusion
* Package typosquatting
* Malicious dependencies
* Untrusted package repositories
* Unsafe Composer or NPM installation scripts
* Unpinned dependencies
* Missing dependency lock files
* Dependency integrity verification
* Vulnerable bundled JavaScript libraries
* Vulnerable manually installed libraries
* Vulnerable forked or modified dependencies
* Missing Software Bill of Materials (SBOM)
* Unsafe automatic dependency updates
* Unverified third-party binaries
For abandoned frameworks such as FuelPHP, the AI should not assume that a lack of published CVEs means the framework is secure. It should also inspect the framework's actual implementation where source code is available.
PHP-specific security
Area	Examples to inspect
Dynamic execution	eval(), dynamic includes, unsafe callbacks
Shell execution	exec(), shell_exec(), system(), passthru(), proc_open()
Deserialisation	unserialize() and object injection
File handling	include(), require(), file_get_contents()
Type juggling	Loose comparisons using == and !=
Randomness	rand(), mt_rand(), uniqid() used for security tokens
Cryptography	MD5, SHA1 and obsolete encryption used for security purposes
Database access	Raw queries and unsafe query concatenation
User input	Direct usage of $_GET, $_POST, $_REQUEST, $_FILES
PHP wrappers	Unsafe php://, phar://, data:// and remote stream usage
Error handling	Exposed stack traces and PHP errors
Configuration	Unsafe PHP configuration and exposed phpinfo()
Object handling	Magic methods and potential deserialisation gadget chains
Dynamic variables	Unsafe extract() and variable variables
HTTP requests	Unsafe cURL configuration and disabled certificate verification
The presence of one of these functions does not automatically constitute a vulnerability. The AI should trace whether untrusted data can reach it and whether effective security controls exist.
Laravel-specific security
* Incorrect $fillable and $guarded configuration
* Mass assignment vulnerabilities
* Unsafe DB::raw() usage
* Unsafe whereRaw() usage
* Unsafe Blade unescaped output using {!! !!}
* Missing route middleware
* Incorrect middleware ordering
* Missing policies and gates
* Incorrect policy implementation
* Unauthorised route model binding
* Missing scoped route model binding
* Incorrect Form Request authorisation
* Missing Form Request validation
* CSRF middleware exclusions
* Incorrect Sanctum configuration
* Incorrect Passport configuration
* Unsafe signed URL implementation
* Incorrect trusted proxy configuration
* Incorrect trusted host configuration
* Exposed .env files
* Production APP_DEBUG enabled
* Exposed Telescope dashboards
* Exposed Horizon dashboards
* Exposed development tools
* Unsafe public storage links
* Incorrect filesystem disk permissions
* Unsafe queue payload handling
* Missing broadcast channel authorisation
* Incorrect Eloquent global scopes
* Global scope bypass
* Unsafe model serialisation
* Sensitive model attributes exposed in responses
* Insecure Laravel scheduler tasks
* Unsafe Artisan commands
* Incorrect cache and session configuration
FuelPHP-specific security
* Missing Security::check_token() where required
* Incorrect CSRF token implementation
* Unsafe Input class usage
* Incorrect input filtering
* Incorrect output encoding
* Unsafe View::forge() usage
* Incorrect view auto-filtering configuration
* Unsafe raw database queries
* Unsafe DB::expr() usage
* Missing controller-level authentication
* Missing controller-level authorisation
* Incorrect Auth package configuration
* Insecure session configuration
* Unsafe file upload configuration
* Unsafe routing and controller exposure
* Insecure environment configuration
* Vulnerabilities in framework core code
* Vulnerabilities in legacy framework packages
* Deprecated PHP functionality
* Security controls dependent on unsupported components
* Custom framework modifications that weaken security
Video, media and third-party integrations
For applications using services such as Twilio, 100ms, FFmpeg and cloud storage, I would also include these checks.
* Unauthorised video room access
* Predictable room identifiers
* Incorrect participant identity association
* Excessive video access token permissions
* Video access tokens without suitable expiration
* Unauthorised recording access
* Publicly accessible recordings
* Insecure recording download URLs
* Missing signed URL expiration
* Missing recording ownership validation
* Cross-user media leakage
* Incorrect recording-to-user association
* Unverified third-party callbacks
* Webhook signature validation
* Webhook replay protection
* Third-party credential exposure
* Unsafe processing of third-party responses
* Unsafe FFmpeg command construction
* Unsafe remote media fetching
* SSRF through media URLs
* Unrestricted media processing resources
* Incorrect recording retention and deletion
* Sensitive information sent to external services
Logging, auditing and monitoring
* Missing authentication audit logs
* Missing authorisation failure logs
* Missing administrative action logs
* Missing permission change logs
* Missing sensitive data access logs
* Missing record ownership change logs
* Missing security event monitoring
* Missing suspicious activity alerts
* Missing brute-force detection
* Missing request correlation identifiers
* Incorrect user attribution in audit logs
* Passwords written to logs
* Tokens written to logs
* Personal information written to logs
* Log injection
* Log tampering
* Unauthorised access to logs
* Excessive log retention
* Insufficient log retention
* Silent security failures
* Suppressed exceptions
* Missing monitoring of failed background jobs
Error handling and information disclosure
* Exposed stack traces
* Exposed database errors
* Exposed filesystem paths
* Exposed server configuration
* Exposed framework versions
* Exposed dependency versions
* Exposed environment variables
* Exposed source code
* Exposed Git directories
* Exposed backup files
* Exposed development files
* Directory listing
* Verbose API error messages
* Sensitive information in exception messages
* Sensitive information in monitoring platforms
* Different error responses enabling user enumeration
* Fail-open exception handling
* Security checks bypassed when exceptions occur
Infrastructure and deployment security
* Publicly accessible administrative services
* Unnecessary open ports
* Insecure firewall rules
* Excessive IAM permissions
* Publicly accessible databases
* Publicly accessible Redis instances
* Publicly accessible storage buckets
* Insecure SSH configuration
* Root-level application processes
* Excessive filesystem permissions
* Insecure web server configuration
* Incorrect document root configuration
* Exposed configuration files
* Missing TLS enforcement
* Weak TLS configuration
* Insecure reverse proxy configuration
* Incorrect load balancer trust configuration
* Insecure Docker configuration
* Privileged containers
* Containers running unnecessarily as root
* Exposed Docker sockets
* Secrets embedded in Docker images
* Missing network segmentation
* Insecure infrastructure-as-code configuration
* Missing backup protections
* Missing disaster recovery mechanisms
* Production and development environment isolation
* Missing security patching processes
HTTP security headers
Header	Purpose
Content-Security-Policy	Restricts executable and loadable content
Strict-Transport-Security	Enforces HTTPS
X-Content-Type-Options	Prevents MIME sniffing
X-Frame-Options	Helps prevent clickjacking
Referrer-Policy	Restricts referrer information leakage
Permissions-Policy	Restricts browser feature access
Cache-Control	Prevents inappropriate caching of sensitive content
Cross-Origin-Opener-Policy	Provides browsing context isolation
Cross-Origin-Resource-Policy	Restricts cross-origin resource loading
Cross-Origin-Embedder-Policy	Supports cross-origin isolation where needed
The AI should check whether these are correctly configured and appropriate for the application, rather than simply checking whether they exist.
CI/CD and Git repository security
* Secrets committed to repositories
* Secrets exposed in Git history
* Secrets exposed in build logs
* Overprivileged CI/CD tokens
* Unsafe GitHub Actions workflows
* Untrusted workflow inputs
* CI/CD command injection
* Unpinned third-party GitHub Actions
* Unsafe pull request workflows
* Untrusted code executing with production secrets
* Unprotected deployment environments
* Missing branch protection
* Missing required security checks
* Unauthorised production deployments
* Insecure build artifacts
* Build artifact tampering
* Dependency supply chain attacks
* Missing secret scanning
* Missing static analysis
* Missing dependency scanning
* Missing container scanning
* Missing infrastructure scanning
Denial of service and resource abuse
* Missing request rate limiting
* Unrestricted file upload sizes
* Unrestricted request body sizes
* Unrestricted database queries
* Unrestricted API pagination
* Expensive search operations
* Unrestricted report generation
* Unrestricted video processing
* Unrestricted email sending
* Unrestricted SMS sending
* Unrestricted background job creation
* Queue flooding
* Cache exhaustion
* Database connection exhaustion
* Memory exhaustion
* Disk space exhaustion
* CPU exhaustion
* Recursive processing vulnerabilities
* ReDoS
* Missing execution timeouts
* Missing external request timeouts
* Unbounded retries
* Resource consumption resulting in excessive cloud costs
Data protection and GDPR
* Excessive personal data collection
* Unnecessary storage of personal information
* Missing data minimisation
* Missing data retention controls
* Incorrect data deletion
* Personal data remaining in backups
* Personal data remaining in caches
* Personal data remaining in logs
* Personal data exposed in exports
* Personal data exposed through APIs
* Production personal data used in testing
* Missing anonymisation or pseudonymisation where appropriate
* Insecure data transfers
* Unauthorised third-party data sharing
* Missing access restrictions for sensitive information
* Incorrect account deletion processes
* Missing audit trails for sensitive data access
* Insecure subject access request exports
* Exposure of special category data
* Insecure retention of video and audio recordings
These checks support GDPR compliance but do not, by themselves, demonstrate legal compliance.
## 2. Security standards the AI should follow
Rather than relying exclusively on a manually maintained checklist, instruct the AI to use established security standards.
Standard	Purpose	Priority
OWASP ASVS	Detailed application security verification requirements	Essential
OWASP Top 10	Common critical web application security risks	Essential
OWASP API Security Top 10	API-specific security vulnerabilities	Essential
OWASP WSTG	Web application security testing methodology	Essential
OWASP Cheat Sheet Series	Secure implementation guidance	Essential
MITRE CWE	Classification of software security weaknesses	Essential
MITRE CWE Top 25	Particularly dangerous software weaknesses	High
NIST SSDF	Secure software development practices	High
CIS Benchmarks	Infrastructure and software configuration hardening	High
Cyber Essentials	UK baseline cybersecurity controls	High
UK GDPR / Data Protection Act 2018	Personal data protection requirements	High
CISA KEV	Vulnerabilities known to be exploited	High
CVSS	Vulnerability severity scoring	High
EPSS	Estimated likelihood of CVE exploitation	High
I would make OWASP ASVS Level 2 the baseline for your applications and consider applicable Level 3 requirements for particularly sensitive functionality.
OWASP Top 10 alone is not comprehensive enough for a full security audit.
## 3. Master AI security audit prompt
Below is a reusable prompt that you could give to ChatGPT, Codex, Claude or another AI coding agent with access to your repositories.
Comprehensive Application Security Audit
Objective
Perform a comprehensive, evidence-based security audit of the entire repository and its associated application architecture.
Act as a senior application security engineer, penetration tester, secure software architect and experienced developer.
Do not limit the review to common vulnerabilities, known CVEs or automated scanner results. Investigate application-specific security weaknesses, insecure business logic, architectural weaknesses and security controls that may be missing, incorrectly implemented or bypassable.
Security standards
Use the latest applicable versions of:
* OWASP Application Security Verification Standard (ASVS), targeting Level 2 as a minimum.
* Applicable OWASP ASVS Level 3 requirements for sensitive functionality.
* OWASP Top 10.
* OWASP API Security Top 10.
* OWASP Web Security Testing Guide.
* OWASP Cheat Sheet Series.
* MITRE CWE and CWE Top 25.
* NIST Secure Software Development Framework.
* CIS Benchmarks.
* UK Cyber Essentials and Cyber Essentials Plus requirements.
* UK GDPR and Data Protection Act 2018 security considerations.
* Official framework, language and package security recommendations.
Follow existing repository instructions, coding standards, architectural conventions and project-specific rules.
Audit scope
Review all applicable areas, including:
* Application source code.
* Framework source code and custom framework modifications.
* Frontend and backend code.
* API endpoints and routes.
* Controllers, models, services and repositories.
* Authentication and authorisation middleware.
* Policies, gates, roles and permissions.
* Input validation and output encoding.
* Database queries, schemas and migrations.
* File uploads, downloads and processing.
* User-generated content.
* Templates and frontend rendering.
* Sessions, cookies and security tokens.
* Background jobs, queues and scheduled tasks.
* Webhooks and third-party integrations.
* Video, audio and media processing.
* Multi-tenancy and tenant isolation.
* Configuration and environment files.
* Dependencies and transitive dependencies.
* Docker and infrastructure configuration.
* CI/CD pipelines and deployment scripts.
* Logging, monitoring and audit trails.
* Error handling and exception management.
* Automated tests and missing security test coverage.
* Legacy, deprecated and apparently unused code.
Vulnerability categories
Investigate, at a minimum:
1. Authentication bypass, account takeover and insecure account recovery.
2. Broken access control, IDOR, BOLA, BFLA, BOPLA and privilege escalation.
3. SQL injection, XSS, CSRF, SSRF, XXE and command injection.
4. Remote code execution, template injection and insecure deserialisation.
5. Path traversal, file inclusion and unrestricted file uploads.
6. Mass assignment, parameter tampering and unsafe type coercion.
7. Session hijacking, session fixation, replay attacks and token misuse.
8. JWT, OAuth, SSO and webhook security.
9. CORS, browser security, HTTP security headers and cookie security.
10. Missing or insufficient server-side validation.
11. Unsafe handling of user-controlled data.
12. Sensitive information disclosure and excessive API data exposure.
13. Weak cryptography, insecure randomness and secrets management.
14. Business logic vulnerabilities and workflow bypasses.
15. Race conditions, concurrency issues and unsafe state transitions.
16. Missing database transactions, constraints and idempotency protections.
17. Multi-tenant isolation failures and cross-tenant data exposure.
18. Vulnerable, abandoned, deprecated and unsupported dependencies.
19. Software supply chain and CI/CD vulnerabilities.
20. Security misconfiguration and infrastructure weaknesses.
21. Denial of service, unrestricted resource consumption and cost abuse.
22. Insufficient logging, monitoring, auditing and security alerting.
23. Insecure error handling and fail-open security mechanisms.
24. Personal data exposure, retention and deletion weaknesses.
25. Missing security controls and defence-in-depth mechanisms.
26. Framework-specific and language-specific vulnerabilities.
27. Unsafe third-party integrations and trust boundaries.
28. Insecure video, audio, recording and media access.
29. Incorrect user, session, tenant or record ownership association.
30. Missing regression tests for security-sensitive functionality.
This list is a minimum requirement, not an exhaustive restriction. Investigate additional weaknesses discovered during the review.
Review methodology
Map the application's architecture, entry points, data flows, trust boundaries and sensitive functionality before assessing individual vulnerabilities.
Trace user-controlled data from its entry point through validation, transformations, middleware, services and database operations to its final destination.
For each potentially vulnerable operation, determine:
* Whether the input is externally controllable.
* Whether the affected code is reachable.
* Whether authentication is required.
* Whether authorisation and ownership checks exist.
* Whether existing security controls are effective.
* Whether those controls can be bypassed.
* Whether alternative endpoints expose the same functionality.
* Whether concurrent requests can cause unexpected behaviour.
* Whether errors or partial failures weaken security.
* Whether exploitation could affect another user or tenant.
Do not rely exclusively on keyword searches, function names, dependency scanners or static analysis tools.
Review the actual implementation and surrounding context.
Inspect all relevant application layers, including framework behaviour and interactions between repositories where access is available.
Use safe, non-destructive testing in authorised environments only. Do not execute destructive tests or modify production data.
Dependency and CVE review
Identify installed dependency versions using lock files and other reliable evidence.
Review direct and transitive dependencies against authoritative vulnerability databases and official security advisories.
Identify:
* Known CVEs.
* Affected version ranges.
* Fixed versions.
* Exploitability within this application.
* Known active exploitation.
* End-of-life software.
* Unsupported frameworks.
* Abandoned packages.
* Vulnerabilities without available fixes.
* Vulnerable bundled or manually installed libraries.
Do not assume that software is secure because no published CVEs exist.
Where a component is unsupported or abandoned, inspect its implementation where possible and identify additional risks associated with the absence of ongoing security maintenance.
Evidence requirements
Do not invent vulnerabilities or present assumptions as confirmed findings.
For every finding, provide:
* A unique finding identifier.
* A clear title.
* Severity: Critical, High, Medium, Low or Informational.
* Confidence level.
* Finding status: Confirmed, Potential, Requires Runtime Verification or Not Applicable.
* Relevant CWE identifier.
* Relevant OWASP category or ASVS requirement.
* Affected repository.
* Exact file paths and line numbers.
* Relevant code evidence.
* Entry point and affected functionality.
* Explanation of the vulnerability.
* Data flow and relevant security controls.
* Exploitation prerequisites.
* Potential security and business impact.
* Whether authentication is required.
* Whether another user or tenant could be affected.
* Recommended remediation.
* Suggested secure implementation.
* Recommended regression tests.
* Relevant CVE or official advisory references, where applicable.
Where runtime verification is required, explain exactly what needs to be verified and why.
Distinguish between confirmed vulnerabilities, insecure patterns, missing defence-in-depth controls, unsupported software risks and general best-practice improvements.
Remediation requirements
Recommend practical fixes that follow existing project architecture and coding conventions.
Prioritise addressing root causes rather than applying superficial fixes.
Avoid introducing unnecessary dependencies, complexity or breaking changes.
Identify whether similar vulnerabilities exist elsewhere in the codebase.
Do not make code changes unless explicitly instructed.
Final deliverables
Provide:
1. Executive summary.
2. Application security posture assessment.
3. Scope and repositories reviewed.
4. Security standards applied.
5. Detailed findings ordered by severity.
6. Dependency and unsupported software report.
7. Missing security controls.
8. Missing security regression tests.
9. Prioritised remediation plan.
10. Findings requiring manual or runtime verification.
11. Security coverage matrix showing which areas were reviewed.
12. Files, components and areas that could not be reviewed.
13. Limitations and blockers encountered during the audit.
Group duplicate findings where they share the same root cause, but list every affected location.
Ensure each actionable finding contains sufficient information to create an individual Jira issue or subtask.
Do not claim that the application is secure simply because no vulnerabilities were identified.
## 4. Tools the AI should use alongside its own review
I would not rely on the AI's reasoning alone. Where available, give it access to dedicated security tools and ask it to manually verify their findings.
Tool	Purpose
Semgrep	Static application security analysis
CodeQL	Advanced source code and data flow analysis
SonarQube	Code security and quality analysis
Psalm	PHP static analysis and taint analysis
PHPStan / Larastan	PHP and Laravel static analysis
Composer Audit	PHP dependency vulnerability checks
NPM Audit	JavaScript dependency vulnerability checks
OSV-Scanner	Open-source dependency vulnerability scanning
Trivy	Container, dependency and configuration scanning
Grype	Software and container vulnerability scanning
Syft	Software Bill of Materials generation
Gitleaks	Secret detection
TruffleHog	Secret detection, including Git history
OWASP ZAP	Dynamic web application security testing
Burp Suite	Manual and automated web security testing
Checkov	Infrastructure-as-code security scanning
Prowler	AWS and cloud security assessments
Hadolint	Dockerfile best-practice checks
zizmor	GitHub Actions security analysis
Lynis	Linux system security auditing
You do not necessarily need all of these. Several overlap, and some require additional configuration or licensing.
## 5. Recommended audit approach
One of the biggest mistakes when using AI for security reviews is asking it to review an entire repository in a single pass. It may run into context limitations, overlook files or focus disproportionately on obvious vulnerabilities.
I would split the audit into dedicated passes.
01
Architecture and attack surface
Map routes, entry points, sensitive data and trust boundaries.

02
Dependencies and unsupported software
Identify CVEs, abandoned packages and end-of-life components.

03
Authentication and access control
Review identities, sessions, permissions and ownership.

04
Injection and user input
Trace untrusted data through the entire application.

05
Files and media
Review uploads, downloads, recordings and processing.

06
Business logic and concurrency
Investigate workflow bypasses, race conditions and state management.

07
API and multi-tenancy
Verify endpoint security and isolation between users and tenants.

08
Infrastructure and CI/CD
Review configuration, secrets and deployment security.

09
Data protection and monitoring
Review personal data, logging, auditing and retention.

10
Independent verification
Reassess findings, identify missed areas and verify existing controls.

11
Remediation and regression testing
Fix root causes and verify that vulnerabilities cannot return.
## 6. Interactive audit tracking checklist
You can use this to track which categories have been reviewed.
Security audit coverage

0 / 30

0% of review categories completed — not a security score.
Architecture and threat modelling
Authentication and account security
Authorisation and access control
Injection vulnerabilities
Request and browser security
Input validation and output sanitisation
File uploads and file handling
API security
JWT, OAuth and SSO
Business logic
Race conditions and concurrency
Multi-tenancy and tenant isolation
Cryptography and secrets
Database security
Dependencies and CVEs
Unsupported and abandoned software
PHP-specific security
Laravel-specific security
FuelPHP-specific security
Video and third-party integrations
Logging and monitoring
Error handling and information disclosure
Infrastructure and deployment
HTTP security headers
CI/CD and Git security
Denial of service and resource abuse
GDPR and data protection
Security regression tests
Independent verification
Remediation verification

## 7. Additional instructions to prevent poor AI security reviews
I would include these instructions in every security audit, regardless of which AI model is being used.
* Do not assume that authentication means authorisation. A logged-in user should not automatically have access to every resource.
* Do not assume that framework defaults are secure. Inspect how the framework is actually configured and used.
* Do not assume that no CVEs means no vulnerabilities. This is particularly important for abandoned software.
* Do not assume frontend restrictions provide security. All security-sensitive restrictions must be enforced server-side.
* Do not report theoretical vulnerabilities as confirmed. Provide actual code evidence and explain reachability.
* Do not ignore vulnerabilities because they require authentication. Authenticated users can still abuse an application.
* Do not ignore vulnerabilities because an identifier is difficult to guess. Unpredictable identifiers are not an authorisation mechanism.
* Do not ignore legacy code. Determine whether it remains reachable or deployed.
* Do not ignore interactions between repositories. An application and its API may each appear secure individually but have weaknesses in how they communicate.
* Do not stop after finding the first vulnerability of a particular type. Identify every affected location.
* Do not treat scanner output as definitive evidence. Verify both false positives and potential false negatives.
* Do not claim full coverage without evidence. Report which files and components were actually inspected.
* Do not confuse security best practices with exploitable vulnerabilities. Categorise them separately.
* Do not assume a security fix works. Require regression tests and verification.
## 8. How I would implement this within your development process
For your repositories, I would establish three levels of security review.
Review	Frequency	Scope
Pull request security review	Every PR	Changed code, affected dependencies and related functionality
Full repository security audit	Monthly and before major releases	Entire codebase, including unchanged legacy code
Dependency and CVE monitoring	Daily	Dependencies, frameworks, runtimes and infrastructure
Independent penetration testing	Periodically and after significant changes	Deployed application and real-world exploitability
I would also maintain a central security policy or repository instruction file that every AI coding agent is required to follow, such as AGENTS.md referencing a dedicated SECURITY_REVIEW.md.
This means the security requirements become part of everyday development rather than something that is only considered during a dedicated security ticket.
The most important distinction is between finding vulnerable code and finding insecure application behaviour. Automated tools are generally better at identifying known vulnerable patterns, whereas AI can add significant value by examining business logic, user ownership, permissions, tenant isolation and interactions between different parts of your system.
This checklist is intentionally broad and tailored towards your PHP, FuelPHP, Laravel and SaaS environment. It is a proposed audit standard, not a completed assessment of your repositories. Actual coverage and exploitability would need to be verified against your source code, deployed configuration and runtime behaviour.
