# Security Policy

## Supported Versions

| Version | Supported          |
| ------- | ------------------ |
| 1.x     | :white_check_mark: |

## Reporting a Vulnerability

If you discover a security vulnerability within this project, please **do not** open a public issue. Follow these steps:

1. **Email the Maintainers**: Send details to the project administrator privately.
2. **Include Details**:
   - Description of the vulnerability.
   - Steps to reproduce or proof-of-concept.
   - Potential impact.
   - Any suggested remediations.
3. **Response Timeline**: The maintainers will acknowledge receipt within 48 hours and work on a fix promptly.

## Security Best Practices for Deployment

- **Never commit `.env`** or production database credentials to version control.
- Ensure `APP_ENV=production` in live environments.
- Keep `ALLOW_ADMINER=false` in production.
- Use TLS/SSL connections (`DB_SSL=true`) when connecting to remote cloud databases.
- Regularly rotate `ADMIN_SECRET_KEY` and database passwords.
