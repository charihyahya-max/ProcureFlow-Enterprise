# Security checklist — required before production

- [ ] Sanctum cookie authentication configured correctly for the deployment domains.
- [ ] CSRF protection and CORS allowlist configured.
- [ ] Every tenant-owned query scoped by authenticated organization membership.
- [ ] Policies/Gates protect every read and write endpoint.
- [ ] No client-supplied organization/user IDs trusted.
- [ ] Approval self-approval prevention enforced server-side.
- [ ] Sensitive transitions use database transactions and row locks.
- [ ] Money uses DECIMAL(18,4) and decimal-safe calculations; no PHP/JS float totals trusted.
- [ ] Upload MIME, extension, size and file signature validated; private storage used.
- [ ] Rate limiting enabled for login and sensitive endpoints.
- [ ] Audit log append-only and includes actor, organization, action and target.
- [ ] Secrets kept outside source control.
- [ ] HTTPS, secure cookies, HSTS and security headers configured.
- [ ] Dependency and static-analysis checks run in CI.
- [ ] Cross-tenant access tests pass.
