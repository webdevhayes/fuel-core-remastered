# Installer directory permissions

The `php oil r install` task prepares `app/cache`, `app/logs`, `app/tmp` and `app/config` without changing permissions on existing paths. It no longer applies `chmod(..., 0777)` to those directories.

- An existing directory keeps its mode, ownership and ACLs. This includes tighter modes and setgid deployment directories.
- A missing required directory is created with requested mode **0750**, subject to the process umask and the parent directory's filesystem policy. A restrictive `0077` umask therefore creates mode `0700`. The task does not change the process umask.
- Creation is non-recursive. The application/deployment parent must already exist.
- Existing files and dangling symlinks are rejected. A symlink to a usable directory is accepted without changing the target's permissions.
- Runtime directories (`cache`, `logs` and `tmp`) must be readable and writable by the CLI user, and traversable on POSIX systems. Configuration needs read/traverse access only; existing immutable modes such as `0500` or `0550` are accepted. A failure raises an actionable `FuelException`; Oil exits with a nonzero status. The task does not attempt to repair ownership or broaden permissions.
- Nested files and directories are never recursively changed. Repeating the task preserves the configured modes and existing contents.

The task checks the current CLI user. Deployment owners must separately arrange the needed access for their PHP worker user, for example through the appropriate owner/group or ACL policy. **Pre-existing mode `0777` is preserved.** This correction prevents installation from newly widening permissions; owners of earlier deployments should explicitly correct their directory ownership, group and modes. The installer cannot choose the application's sharing policy. POSIX mode bits do not replace Windows ACL configuration.

The ordinary install task does not write configuration. Commands that generate or persist configuration, including migration config updates and first-time encryption-key generation, still need explicit write access during the appropriate deployment stage. Provision those values before making production configuration immutable; do not grant routine write access merely to run this install task. `composer install --no-scripts` remains available when deployment automation performs its own setup, followed by an explicit `php oil r install` when appropriate.

The starter's Composer post-install hook invokes this task when installing from a lock file. A first installation without a lock file resolves dependencies through Composer's update path, so run `php oil r install` explicitly after that initial resolution. This task does not create database credentials or change application configuration values.

`tests/remaster/InstallerPermissionsTest.php` uses disposable directories and real unprivileged POSIX permission checks. It verifies restricted creation, a restrictive umask, preservation of modes/setgid/content across repeated runs, immutable configuration, explicit preservation of existing `0777`, rejection of insufficient runtime read/write/traverse access, non-directory and dangling-link failures, non-recursive creation and directory symlink compatibility. The previous chmod implementation failed the initial eleven regressions before the correction.
