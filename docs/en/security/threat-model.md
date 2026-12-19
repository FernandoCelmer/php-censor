Threat model
============

What the server runs
--------------------

Action CI PHP has two processes that share one database and one queue:

* **web** (`public/index.php`): the dashboard, the API used by the dashboard, webhooks from code hosts and public
  status images. It creates builds and puts them on the Beanstalkd queue.
* **worker** (`php-censor:worker`): takes a build from the queue, clones the repository, reads its
  `.php-censor.yml` and runs the configured plugins. Plugins run shell commands from that file (`shell`, `composer`,
  `php_unit`, ...) as the worker's user.

A build therefore executes code chosen by whoever can push to a built repository, or open a pull request against it.

Trust boundaries
----------------

| Boundary | Trusted side | Untrusted side | Controls in place |
|---|---|---|---|
| Browser to web | web | anonymous visitors, signed-in users | login throttling and session policy (`login.md`), CSRF tokens, security headers (`headers.md`), per-project roles (`roles.md`) |
| Code host to web | web | webhook senders | per-project webhook secret or signature (`webhooks.md`) |
| Queue to worker | worker | build content (repository, `.php-censor.yml`, dependencies) | build limits (duration, log size, concurrency), secret masking in logs, no secrets for external pull requests (`secrets.md`) |
| Worker to the outside | worker | networks reached by builds | Docker `egress` network only for the worker (`docker.md`) |
| Application to Sentry | application | Sentry | `before_send` scrubbing, no default PII (`secrets.md`) |
| Administrators | administrators | | audit log of sensitive operations (`audit-log.md`) |

Isolation requirements before running third-party code
------------------------------------------------------

A deployment that builds repositories it does not fully trust (open source projects, pull requests from forks,
customers) must meet all of these. The status column describes the Docker Compose files in this repository.

| Requirement | Why | Status with the provided Compose files |
|---|---|---|
| Non-root runner | A build must not own the host or the container. | Met: the worker runs as `www-data` (uid 82), drops all capabilities and sets `no-new-privileges`. |
| No Docker socket | The socket is root on the host. | Met: no service mounts it. |
| Restricted network | A build must not reach internal services or metadata endpoints. | Partly met: the worker is the only service with internet egress, but it also sits on the database and queue networks, and egress is not filtered. Add an egress firewall (deny private ranges and cloud metadata addresses) on the host. |
| Per-build workspace | One build must not read or change another's files. | Partly met: each build has its own directory under `runtime/builds/`, but all builds run as the same user in the same container, one after another. |
| No access to the main database | A build must not read users, secrets or other projects. | Not met: the worker process holds the database credentials in `app/config.yml` and builds run as the same user. Until builds run in a separate runner, only build repositories whose committers you trust with the database. |

Running each build in a disposable runner with no database credentials is the planned answer to the last two rows;
it is an architecture change tracked separately.

Out of scope
------------

* Vulnerabilities in the tools a build runs (PHPUnit, Composer packages, ...) when they only affect that build.
* Attacks that need administrator access, which already allows changing build configuration and secrets.
* Denial of service from builds beyond the configured limits (`max_duration`, `max_log_size`,
  `max_concurrent_builds`) and the container resource limits.

Supply chain
------------

* Trivy scans the repository on every pull request and weekly.
* `composer audit` checks PHP dependencies (`dependencies.md`); Dependabot updates Composer packages, GitHub Actions
  and Docker base images.
* Gitleaks scans every pull request and push for committed secrets.
* OpenSSF Scorecard runs weekly and on pushes to `main` and publishes its results to code scanning.
* SBOM generation (Syft) and image signing (Cosign) are added once the project publishes container images; it does not
  publish any today.
