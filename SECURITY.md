# Security

## Reporting a vulnerability

Contact the repository owner privately before disclosing an exploitable issue. Use GitHub private vulnerability reporting if enabled. Do not post passwords, invoice documents, employee details or production database exports in public issues.

Include the affected revision, a minimal reproduction with synthetic data, required account role and the observed impact. No response-time guarantee or formal supported-release policy is currently published.

## Deployment responsibilities

- Restrict access to the intended network and use HTTPS where credentials are transmitted.
- Configure private database credentials and registration/recovery keys. Use environment variables or ignored local overrides; do not reintroduce shared defaults.
- Keep database backups and runtime uploads outside Git; protect uploaded invoices and maintenance tooling from public access.
- Disable database administration tools in production unless explicitly required and protected.
- Run migrations on a test copy before applying them to a live database; review their data mutations.
- Use a separate database and a schema-limited database account for QA. Keep test uploads and generated fixtures apart from live files.
- Treat System Info as sensitive even when password values are masked. Limit directory access and exports to authorized users, and keep exported asset and network details out of public issues and commits.
- Keep PHP, Composer packages and the web/database servers updated. Repository CI is not a security audit.

Earlier repository revisions may contain database dumps or credentials. Removing them from the latest tree does not remove Git history; treat historically committed credentials as exposed and rotate them. History rewriting requires a separately coordinated migration for all clones.
