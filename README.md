<p align="center">
  <img src="https://raw.githubusercontent.com/actionplatform/action-ci-php/main/docs/assets/icon.svg" alt="Action CI PHP" width="120">
</p>

<p align="center">
  <strong>Self-hosted continuous integration for PHP. Every push built, tested and reported.</strong>
</p>

<p align="center">
  <a href="https://github.com/actionplatform/action-ci-php/actions"><img alt="CI" src="https://img.shields.io/github/actions/workflow/status/actionplatform/action-ci-php/ci.yaml?branch=main&style=flat-square&label=CI"></a>
  <img alt="PHP 8.4+" src="https://img.shields.io/badge/PHP-8.4%2B-777bb4?style=flat-square&logo=php&logoColor=white">
  <a href="LICENSE"><img alt="License" src="https://img.shields.io/badge/license-BSD--2--Clause-blue?style=flat-square"></a>
</p>

<p align="center">
  <img src="docs/screenshots/dashboard.png" alt="Action CI PHP dashboard" width="900">
</p>

---

Hosted CI bills by the minute and keeps your code on someone else's machines. **Action CI PHP** runs on your own server: it clones the repository, installs Composer dependencies, runs your tests and code checks, and tells you what broke, with the full log one click away.

Part of [Action Platform](https://actionplatform.io). It follows the same UI, the same git-flow and the same release flow as the platform, and it builds on [PHP Censor](https://github.com/php-censor/php-censor).

## Why

- **Your server, your data.** No per-minute billing, no code leaving your network.
- **Zero config to start.** Add a project and it runs Composer, PHPUnit, PHPCodeSniffer, PHPMessDetector, PHPCpd, PHPLoc, lint and technical-debt checks without a config file.
- **One file when you need more.** Drop a `.php-censor.yml` in the repository to choose plugins, order and failure rules.
- **Every source.** GitHub, GitLab, Bitbucket, Gogs, plain Git, Mercurial, Subversion or a local directory.
- **Know when it breaks.** Email, Slack, Telegram, IRC, XMPP and webhooks, plus build status images for your README.
- **Sign in your way.** Built-in accounts, LDAP or OpenID Connect.
- **Errors reported.** Set `SENTRY_DSN` and unhandled errors from the web app and the workers reach Sentry.

## A look inside

<p align="center">
  <img src="docs/screenshots/project.png" alt="Builds of a project: search, filters, sortable columns and a split Build now button" width="900">
</p>
<p align="center">
  <img src="docs/screenshots/builds-row-menu.png" alt="Row menu: view, logs, rebuild, rebuild with debug, copy link, delete" width="900">
</p>
<p align="center">
  <img src="docs/screenshots/build-log.png" alt="Build log" width="440">
  <img src="docs/screenshots/build-errors.png" alt="Build errors" width="440">
</p>

## Quick start

```bash
git clone https://github.com/actionplatform/action-ci-php.git
cd action-ci-php
composer install --no-dev
./bin/console php-censor:install
```

Point your web server at `public/`, run the worker with `./bin/console php-censor:worker`, then open the site and add your first project. See [Installing](docs/en/installing.md) for the web server, queue and database options, or run it with [Docker](docs/en/installing.md#installing-via-docker).

Requires PHP 8.4+ with OpenSSL and `exec()`, `shell_exec()` and `proc_open()` enabled, a web server (Nginx or Apache), MySQL, PostgreSQL or SQLite, and Beanstalkd for the worker queue. Unix-like systems only.

## Configure a project

```yml
setup:
  composer:
    action: "install"
test:
  php_unit:
    config: "phpunit.xml"
  php_code_sniffer:
    standard: "PSR12"
complete:
  email_notify:
    default_mailto_address: team@example.com
```

Every option is in [Configuring a project](docs/en/configuring_project.md) and the [plugin reference](docs/en/README.md#plugins).

## What it runs

Tests: PHPUnit, Atoum, Behat, Codeception, PHPSpec. Checks: Lint, PHPParallelLint, Pdepend, PHPCodeSniffer, PHPCpd, PHPCsFixer, PHPDocblockChecker, PHPLoc, PHPMessDetector, PHPTalLint, TechnicalDebt. Also: Composer, CopyBuild, Deployer, Env, Git, Grunt, Gulp, PackageBuild, Phar, Phing, Shell, Wipe and database setup for MySQL, PostgreSQL and SQLite.

## Documentation

Start at the [documentation index](docs/en/README.md). Useful pages: [Installing](docs/en/installing.md), [Updating](docs/en/updating.md), [Configuring the application](docs/en/configuring_application.md), [Workers](docs/en/workers/worker.md) and [Build status images](docs/en/status.md). Release history is in the [changelog](CHANGELOG.md).

## Contributing

Branches follow git-flow, commits follow Conventional Commits, one pull request per change.

```bash
./vendor/bin/php-cs-fixer fix --allow-risky=yes
make tests-unit
```

Database tests run with `make tests`. The Phar plugin tests need `phar.readonly = 0` in `php.ini`.

## License

BSD-2-Clause. See [LICENSE](LICENSE). Based on PHP Censor, copyright its contributors.
