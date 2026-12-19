Audit log
=========

Sensitive operations are recorded in the `audit_log` table, independent of build logs. Administrators read it at
`/audit-log` (menu "Audit log"), filtered by event, result, project and actor, 50 entries per page.

Each entry stores the actor (user id and name, or `webhook`, `console`, `system`), the project, the event, the result
(`success` or `failure`), the client IP, a request id (the `X-Request-Id` header when it is safe, otherwise a random
id) and a redacted JSON detail. Values under keys such as `secret`, `token`, `password`, `value`, `key` or `hash`
are replaced with `[REDACTED]`, and token shapes in other strings are masked: no secret value or token is stored.
Recording an event never makes the operation fail.

| Event | Recorded when |
|---|---|
| `auth.login` | A user signs in (password, remember-me cookie or OpenID Connect). |
| `auth.login_failed` | A password sign-in fails (detail: the login name entered). |
| `auth.logout` | A signed-in user signs out. |
| `project.created` | A project is added or cloned. |
| `project.deleted` | A project is deleted. |
| `pipeline.updated` | A project's settings or build configuration are saved. |
| `build.triggered` | A build is started from the web, a rebuild, a webhook or `php-censor:create-build`. |
| `build.cancelled` | A build stuck in running is cancelled (`php-censor:cancel-stuck-builds` or the periodical worker). |
| `secret.created`, `secret.updated`, `secret.deleted` | A secret is changed from the web or `php-censor:add-secret` (name only). |
| `permission.changed` | A user is promoted to or demoted from administrator, or created as administrator. |
| `worker.registered` | A `php-censor:worker` process starts (detail: host and queue). |
| `token.revoked` | A project's webhook secret is rotated (the old one stops working). |
