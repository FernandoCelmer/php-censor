Secrets
=======

Project secrets (`%SECRET:NAME%`, see [interpolation](../interpolation.md#secret-variables)) must never reach build
logs, error pages or Sentry.

Storage findings
----------------

* Secrets live in the `secrets` table (`name`, `value`). Before this change the `value` column held the secret in
  clear text: anyone with read access to the database or a backup could read every secret.
* Values are now encrypted at rest with libsodium `crypto_secretbox` (XSalsa20-Poly1305). A stored value looks like
  `enc:v1:<base64 nonce + ciphertext>`.
* The key never lives in the database. It is read from the `SECRETS_KEY` environment variable, a base64 encoded
  32 byte key. The web and worker processes need the same key (with Docker Compose, put it in
  `docker/env/phpcensor.env`, which both services load).
* Without `SECRETS_KEY` new values are still stored in clear, as before. Set the key to turn encryption on.
* Values stored before the key was set stay readable. Encrypt them with one command.

```bash
./bin/console php-censor:encrypt-secrets --generate-key   # prints a new key, store it as SECRETS_KEY
SECRETS_KEY=... ./bin/console php-censor:encrypt-secrets  # encrypts every secret still stored in clear
```

Losing the key makes the encrypted secrets unreadable: keep it in the same place as the database credentials, not
in the database backup.

Build logs
----------

Every line written to a build log is masked before it is stored:

* the value of every secret is replaced with its `%SECRET:NAME%` placeholder;
* common secret shapes are replaced with `***`: private key blocks, GitHub, GitLab and Slack tokens, AWS access key
  ids, `Bearer` tokens and credentials in URLs (`https://user:password@host`).

Sentry
------

`SentryReporter` sends no default PII and its `before_send` hook removes the request data, cookies, headers, query
string and environment values from every event, and strips the query string from the URL.

External pull requests
----------------------

A build of a pull request whose head repository is not the project repository (a fork) gets no secrets by default:
`%SECRET:NAME%` stays unresolved and the build log says so. To allow it anyway:

```yml
php-censor:
  build:
    secrets_for_external_pull_requests: false # default
```
