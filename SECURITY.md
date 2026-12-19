# Security policy

## Reporting a vulnerability

Report vulnerabilities privately through a draft security advisory:
[Report a vulnerability](https://github.com/actionplatform/action-ci-php/security/advisories/new)
(repository "Security" tab, "Report a vulnerability").

Do not open a public issue, pull request or discussion for a vulnerability.

Include the affected version or commit, the component (web, worker, a plugin, the Docker images), the steps to
reproduce and the impact you expect.

## Response policy

* We acknowledge a report within 3 business days.
* We confirm or reject it, with a first severity assessment, within 10 business days.
* We fix confirmed vulnerabilities in the latest release. Critical and high severity fixes ship as soon as they are
  ready; lower severities ship with the next release.
* We publish the advisory, with a CVE when one applies, once a fixed release is available, and credit the reporter
  unless they ask us not to.

## Supported versions

Only the latest release receives security fixes.

## Scope

The threat model, trust boundaries and the isolation a deployment must provide before running third-party code are
in [docs/en/security/threat-model.md](docs/en/security/threat-model.md).
