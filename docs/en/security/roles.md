Project roles
=============

Every user has a role on each project: `viewer`, `developer`, `maintainer` or `admin`. Global administrators
(`is_admin`) are `admin` on every project. A user without a role on a project gets the default role
(`php-censor.security.default_project_role`, `viewer` by default).

| Operation | Viewer | Developer | Maintainer | Admin |
|---|---|---|---|---|
| View builds and authorized logs | yes | yes | yes | yes |
| Run build (build now, rebuild) | no | yes | yes | yes |
| Cancel own build | no | yes | yes | yes |
| Change pipeline config (project settings) | no | no | yes | yes |
| Manage secrets | no | no | restricted | yes |
| Manage users and roles | no | no | no | yes |
| Configure workers | no | no | no | yes |

* Secrets are global in this version, not per project, so the restricted maintainer access is none: only global
  administrators manage them.
* Managing users, secrets and workers are global operations: a project `admin` role does not grant them.
* There is no build cancel action and no worker settings page yet; their rules are ready in
  `PHPCensor\Security\ProjectAuthorization` for when they exist.

Every check goes through `ProjectAuthorization::can()` on the server (`WebController::requirePermission()`); the
interface only hides what the backend already refuses.

Assigning roles
---------------

Global administrators open a project's "Members and roles" page (project menu, or `/project/members/<id>`) and pick a
role per user, or "Default" to remove the membership.

Upgrading
---------

The migration gives every existing non-admin user the `developer` role on every existing project, so they keep
viewing and running builds as before. Users and projects created afterwards start from the default role.

```yml
php-censor:
  security:
    default_project_role: viewer # viewer, developer, maintainer or admin
```
