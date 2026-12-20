# Security Policy

This is the policy GitHub shows on the "Security" tab. It is the one place for
supported versions, the reporting channel and response times. Root
[`SECURITY.md`](../SECURITY.md) gives an overview of the security design for
reporters; the implementation guide for developers is
[`docs/security/SECURITY.md`](../docs/security/SECURITY.md).

Little ISMS Helper stores risk registers, audit findings, control evidence,
incident timelines and, depending on the organisation, personal data. Security
issues in the tool itself are fixed before feature work.

## Supported Versions

Only the latest stable release receives security fixes. The current version is
on the [Releases page][releases] and in the `version` field of `composer.json`.
Older minor lines, dev builds (`-dev.N`) and release candidates (`-rc.N`) are
not supported.

A fix ships as the next patch release (`fix:` commit, see
[`CONTRIBUTING.md`](../CONTRIBUTING.md) "Release Cadence") and appears in the
[changelog][changelog]. A fix for a live exploit may be released outside the
Monday cadence.

## Reporting a Vulnerability

**Do not open a public issue for a security finding.**

1. **GitHub Private Vulnerability Reporting** (preferred):
   <https://github.com/moag1000/Little-ISMS-Helper/security/advisories/new>
2. **E-mail** to `moag2000s@gmail.com` with the subject prefix
   `[security] Little-ISMS-Helper`.

Please include:

- Affected version or commit SHA (value of `version` in `composer.json`).
- Steps to reproduce or a proof of concept.
- Expected and observed behaviour.
- Impact: data exposure, privilege escalation, tenant isolation break, and so on.
- Deployment type (Docker, Composer, shared hosting), and the role and
  organisation needed for the attack.
- Optional: a suggested fix and your CVSS 4.0 vector.

### What to expect

| Step | Time |
| --- | --- |
| Acknowledgement | within 72 hours |
| Triage and severity (CVSS 4.0) | within 7 days |
| Fix or mitigation plan | within 14 days |
| Public advisory | after a patched release exists, normally 30 to 90 days after the report, depending on severity |

Reporters are credited in the release notes unless they ask for anonymity.
There is no bug bounty.

### Severity

CVSS 4.0 base score, read in the context of a multi-tenant application:

| Rating | CVSS | Examples |
| --- | --- | --- |
| Critical | 9.0 to 10.0 | Unauthenticated RCE, full database dump, tenant isolation break |
| High | 7.0 to 8.9 | Authenticated privilege escalation, mass data exposure |
| Medium | 4.0 to 6.9 | Stored XSS with limited reach, information disclosure |
| Low | 0.1 to 3.9 | Defence-in-depth gaps, theoretical vectors |

### Out of scope

- Findings that affect only a fork or a local change.
- Attacks that need physical access or already compromised admin credentials.
- Theoretical findings without a working attack path in the default configuration.
- Volume-based denial of service without amplification.
- Vulnerabilities in third-party packages: report them upstream. Dependabot, the CI
  "Security Checks" job (Symfony security checker) and the Trivy image scan
  track them here.
- Findings on unsupported versions.

## Hardening for operators

The deployment checklist and the settings behind it are in
[`docs/security/SECURITY.md`](../docs/security/SECURITY.md) ("Deployment Checklist").
The ones operators most often miss:

- Set `SYMFONY_TRUSTED_HOSTS` and, behind a public proxy, `SYMFONY_TRUSTED_PROXIES`.
- Provide a dedicated `MFA_ENCRYPTION_KEY`. Without it TOTP secrets are encrypted
  with a key derived from `APP_SECRET` (`MfaEncryptionService`).
- On a publicly reachable instance require the installer token for `/quick-fix`
  (Admin > Quick Fix settings, `/admin/quick-fix-settings`).
- Keep audit log retention at 365 days or more (`/admin/audit-log/retention`).

[releases]: https://github.com/moag1000/Little-ISMS-Helper/releases
[changelog]: https://github.com/moag1000/Little-ISMS-Helper/blob/main/CHANGELOG.md
