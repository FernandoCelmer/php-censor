Webhook verification
====================

Webhooks start builds, so a webhook is accepted only when it proves it knows the project's webhook secret.

Policy
------

* Every project has its own webhook secret, stored in the `webhook_secret` column of `projects`.
* A project without a secret refuses every webhook with `403 Forbidden`, and its page says so.
* A request with a missing or wrong signature or token is refused with `401 Unauthorized`.
* A request is accepted only when it carries a valid signature or token for its route:

| Route                           | Provider                       | Proof                                                        |
|---------------------------------|--------------------------------|--------------------------------------------------------------|
| `/webhook/github/<id>`          | GitHub                         | `X-Hub-Signature-256: sha256=<HMAC-SHA256 of the body>`      |
| `/webhook/gitlab/<id>`          | GitLab                         | `X-Gitlab-Token: <secret>`                                   |
| `/webhook/bitbucket/<id>`       | Bitbucket Cloud and Server     | `X-Hub-Signature: sha256=<HMAC-SHA256 of the body>`          |
| `/webhook/gogs/<id>`            | Gogs, Gitea                    | `X-Gogs-Signature` or `X-Gitea-Signature: <HMAC-SHA256>`     |
| `/webhook/git/<id>`, `hg`, `svn`| repository hooks (curl)        | `X-Webhook-Token: <secret>` header, or `?token=<secret>`     |

Every comparison runs in constant time (`hash_equals`). The HMAC is computed over the raw request body with the
project secret as the key. Prefer the header to the `token` query parameter: query strings end up in access logs.

Bitbucket's legacy "POST" services cannot sign their requests and are refused; use a Bitbucket webhook with a secret.

Secret management
-----------------

* A new project, and a clone, gets a random 256-bit secret.
* An administrator sees the secret in the "Webhooks" section of the project page, next to the webhook URL, with a
  "Rotate secret" button. Rotating replaces the secret at once: update the provider settings right after.
* A project without a secret shows a warning and a "Generate secret" button.

Migration for existing projects
-------------------------------

The upgrade generates a random 256-bit secret for every project that has none, so existing projects keep a secret
without any admin action. Until the provider is updated with it, deliveries are refused with `401 Unauthorized`. For
each project that receives webhooks:

1. Run the migrations (`./bin/console php-censor-migrations:migrate`).
2. Open the project page as an administrator and expand "Webhooks".
3. Copy the secret into the provider:
   * GitHub: repository settings, Webhooks, edit the hook, "Secret".
   * GitLab: project settings, Webhooks, edit the hook, "Secret token".
   * Bitbucket: repository settings, Webhooks, edit the hook, "Secret".
   * Gogs or Gitea: repository settings, Webhooks, edit the hook, "Secret".
   * git, hg or svn hooks: add `-H "X-Webhook-Token: <secret>"` to the `curl` call of the hook script.
4. Send a test delivery from the provider and check that it gets a `2xx` answer.

Builds started from the web interface, the console or periodical builds are not affected.
