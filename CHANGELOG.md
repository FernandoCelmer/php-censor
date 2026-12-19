# Changelog

## v0.2.0 — 2026-12-19

### Features
- **security:** add per-project roles with a single authorization check (#61) (#91)
- **security:** record sensitive operations in an audit log (#58) (#90)
- **security:** mask secrets in build logs and scrub Sentry events (#57) (#89)
- **worker:** enforce build execution limits (#56) (#88)

### Bug Fixes
- **build:** never answer 500 from GET /build/ajax-meta (#79) (#87)

### Docs
- **security:** add SECURITY.md, threat model, Gitleaks and Scorecard (#62) (#92)
- rewrite the README around real dark-theme screenshots (#93) (#94)

## v0.1.1 — 2026-12-19

### Bug Fixes
- **webhook:** backfill webhook secrets for existing projects (#84)

## v0.1.0 — 2026-12-19

### Features
- **webhook:** require a per-project secret or signature on every webhook (#59)
- **security:** throttle failed logins and expire idle sessions (#60)
- **ui:** rebuild the dashboard (#67)
- **ui:** rebuild the project builds page (#66)
- **ui:** match the platform sidebar with icon rail, user menu and project panel (#45) (#47)
- **monitoring:** report errors to Sentry when a DSN is configured (#36) (#37)
- **ui:** page header breadcrumbs for project, build, group, secret and user pages (#31) (#34)
- **ui:** list pages, build errors and a theme-aware build log (#29) (#30)
- **ui:** form validation after interaction, sections, sticky actions and full width content (#27) (#28)
- **ui:** project page actions, More menu and responsive builds table (#25) (#26)
- **ui:** button hierarchy, badges, empty states and dashboard cards (#23) (#24)
- **ui:** responsive app shell with left drawer, focus rings and favicon (#21) (#22)
- **ui:** use the Action Platform favicon (#19) (#20)
- **database:** add sqlite database type (#16)
- **ui:** shared UI components and session pages (#11)
- **ui:** rebuild the app shell in the Action Platform pattern (#9)
- **ui:** add design tokens and theme toggle (#6) (#7)

### Bug Fixes
- **security:** allow the Google Fonts stylesheet and files in the CSP (#78) (#80)
- **dashboard:** pass an empty footer URL on the full history page (#72) (#73)
- **http:** answer 404 for malformed or missing route ids (#69) (#75)
- **security:** add HTTP security headers in nginx and PHP (#68) (#70)
- **ui:** stop dashboard widgets inheriting the context panel width (#49)
- **ui:** version asset URLs and shorten css/js cache (#43) (#44)
- **ui:** transparent box and primary text colors in session card (#41) (#42)
- **public:** restore .htaccess rewrite rules (#39) (#40)

### Docs
- refresh the README screenshots with the new dashboard and builds page (#71) (#74)

### CI
- audit composer dependencies and document the dependency policy (#65)

### Style
- **ui:** scroll plugin tables on information tab (#33) (#38)
- **ui:** theme-aware CodeMirror editors (#32) (#35)
- **ui:** restyle users, groups and secrets screens (#14) (#15)
- **ui:** restyle dashboard, project and build screens (#13)

### Chores
- **docker:** add resource limits and container hardening (#53) (#82)
- **docker:** segment networks per role (#52) (#77)
- **docker:** pin base images by digest and add dependabot (#64)
- rename product to Action CI PHP (#46)
- **platform:** adapt the fork to the Action Platform (#5)

Changelog 3.0
=============

The format is based on [Keep a Changelog](http://keepachangelog.com/en/1.0.0/) and this project adheres to
[Semantic Versioning](http://semver.org/spec/v2.0.0.html).


## [3.0.0](https://github.com/php-censor/php-censor/tree/3.0.0) (2025-03-30)

[Full Changelog](https://github.com/php-censor/php-censor/compare/2.1.6...3.0.0)

### [How tp upgrade from v2 to v3](/docs/en/upgrades/UPGRADE_3.0.md)

### Added

- CLI commands for management secrets.
- PHP executable path in `build_settings` config.
- OpenID Connect authentication provider (`type: openid`). See: [documentaion](docs/en/configuring_application.md). Pull request [#454](https://github.com/php-censor/php-censor/pull/454). Thanks to [@gnomii](https://github.com/gnomii).

### Changed

- **Minimal PHP version increased to 8.4 (from 7.4)**.
- Reworked SSH key management in the project (added editing, deletion, etc.). Generated SSH deploy keys (option `php-censor.ssh.type`) are Ed25519 by default (were RSA). Pull request [#451](https://github.com/php-censor/php-censor/pull/451). Thanks to [@gnomii](https://github.com/gnomii).
- **[TelegramNotify]** Notifications in telegram group topics. Pull request [#440](https://github.com/php-censor/php-censor/pull/440). Thanks to [@yugeon](https://github.com/yugeon).

### Fixed

- CSRF: a form was accepted without a token when no token had been issued in the session, and the profile form did
  not check its token at all. Tokens are now compared in constant time.
- Session fixation: the session id was kept when logging in (form, "remember me" cookie, password reset) and when
  logging out. It is now regenerated.
- Saving the user edit form reset the user's language and "items per page" preferences to the defaults.
- PHP 8.6 deprecation in `Model`: `is_a()` called with a string.

### Removed

- **[HipchatNotify]** HipChat notification plugin (It was shut down in 2019). Pull request [#433](https://github.com/php-censor/php-censor/pull/433). Thanks to [@StudioMaX](https://github.com/StudioMaX).
- **[FlowdockNotify]** Flowdock notification plugin (It was shut down in 2022).


## Other versions

- [0.x Changelog](/docs/en/changelogs/CHANGELOG_0.x.md)
- [1.0 Changelog](/docs/en/changelogs/CHANGELOG_1.0.md)
- [1.1 Changelog](/docs/en/changelogs/CHANGELOG_1.1.md)
- [1.2 Changelog](/docs/en/changelogs/CHANGELOG_1.2.md)
- [1.3 Changelog](/docs/en/changelogs/CHANGELOG_1.3.md)
- [2.0 Changelog](/docs/en/changelogs/CHANGELOG_2.0.md)
- [2.1 Changelog](/docs/en/changelogs/CHANGELOG_2.1.md)
