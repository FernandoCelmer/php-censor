Dependency policy
=================

Direct dependencies live in `composer.json`; the resolved tree, direct and transitive, is `composer.lock` and is always committed.

Vulnerability gate
------------------

The `Composer Audit` workflow runs `composer audit --locked` on every pull request, on every push to `main` and every Monday. An advisory fails the build.

An advisory that cannot be fixed yet is accepted explicitly in `composer.json`:

```json
"config": {
    "audit": {
        "ignore": {
            "PKSA-xxxx-xxxx": "reason and expiry date, YYYY-MM-DD"
        }
    }
}
```

An accepted advisory carries a reason and an expiry date and is removed when the date passes.

Composer plugins
----------------

Composer plugins run code during `composer install`. The `allow-plugins` list in `composer.json` is the only place a plugin gets permission. A pull request that changes the list needs a reviewer to confirm the package, its maintainer and why it is needed.

Abandoned packages
------------------

The audit reports abandoned packages. An abandoned package gets an issue with the replacement or the removal plan, and is replaced in the next minor release.

Inventory
---------

`composer show --tree` prints the direct and transitive tree; `composer licenses` prints the licenses. Dependabot opens weekly pull requests for composer, GitHub Actions and Docker.
