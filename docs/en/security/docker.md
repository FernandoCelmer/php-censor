Docker hardening
================

The Compose files in `docker/` (`docker-compose.mysql.yml`, `docker-compose.postgres.yml`) harden every service. The
network layout is described in [Installing](../installing.md#networks).

What every service gets
-----------------------

* `read_only: true`: the root filesystem is read-only. Writable paths are explicit tmpfs mounts or volumes.
* `cap_drop: [ALL]` and no capability added back, so no service holds any Linux capability.
* `security_opt: [no-new-privileges:true]`: no process can gain privileges through setuid binaries.
* A memory limit (`mem_limit`, with `memswap_limit` equal to it so swap is off), `cpus` and `pids_limit`.
* A healthcheck and `restart: unless-stopped`.
* No `privileged` mode and no Docker socket mount in any service.

Users and writable paths
------------------------

| Service  | Runs as              | Writable paths                                                        |
|----------|----------------------|-----------------------------------------------------------------------|
| `nginx`  | `nginx`              | `/tmp` (tmpfs: pid file, temp dirs)                                   |
| `web`    | `www-data` (uid 82)  | `/tmp` and `app/` (tmpfs), `runtime/` (volume), `public/artifacts`     |
| `worker` | `www-data` (uid 82)  | `/tmp` and `app/` (tmpfs), `runtime/` (volume), `public/artifacts`     |
| `db`     | `mysql` / `postgres` | data volume, `/tmp` and the socket directory (tmpfs)                  |
| `queue`  | `nobody` (65534)     | none                                                                  |

* `app/config.yml` is generated from the environment at start and lives on a tmpfs, so the database password never
  reaches an image layer or a volume.
* `nginx` listens on port 8080 inside the container (an unprivileged user cannot bind port 80 on every host). The
  published port is still `8080` on the host.
* `./artifacts` is a bind mount written by `web` and `worker` as uid 82. Give it to that user once:

```bash
chown -R 82:82 docker/artifacts
```

The worker
----------

The worker clones repositories and runs the commands of your build plugins, so its profile is looser than the others:

* It has the `egress` network, the only one with a route to the internet.
* Its `/tmp` tmpfs is larger (`WORKER_TMP_SIZE`, default 512m) because Composer caches and temporary files land there;
  `HOME` and `COMPOSER_HOME` point to it. `/tmp` is not `noexec`, because build tools run executables from it.
* Its limits are higher (1 GiB, 2 CPUs, 512 processes) because a build spawns many processes.
* It still drops all capabilities and runs as non-root. A build that needs more, for example one that runs
  `apk add` from `/docker-init.d/install.sh`, needs an override file that sets `user: root` and adds back only what the
  script needs. A build that writes outside `/tmp`, `runtime/` and `public/artifacts` needs an extra volume.

Resource limits
---------------

The values are starting points. Override them through the environment or an `.env` file next to the Compose file:

| Variable                               | Default (web, worker, nginx, db, queue) |
|----------------------------------------|------------------------------------------|
| `WEB_MEM_LIMIT`, `WEB_CPUS`, `WEB_PIDS_LIMIT`       | 512m, 1.0, 256            |
| `WORKER_MEM_LIMIT`, `WORKER_CPUS`, `WORKER_PIDS_LIMIT` | 1g, 2.0, 512           |
| `NGINX_MEM_LIMIT`, `NGINX_CPUS`, `NGINX_PIDS_LIMIT` | 128m, 0.5, 64             |
| `DB_MEM_LIMIT`, `DB_CPUS`, `DB_PIDS_LIMIT`          | 1g, 1.0, 512              |
| `QUEUE_MEM_LIMIT`, `QUEUE_CPUS`, `QUEUE_PIDS_LIMIT` | 128m, 0.5, 64             |
| `WORKER_TMP_SIZE`                                   | 512m                      |

Check the effective configuration and the users with:

```bash
docker compose -f docker/docker-compose.mysql.yml config
docker compose -f docker/docker-compose.mysql.yml exec web id
docker compose -f docker/docker-compose.mysql.yml exec worker id
docker compose -f docker/docker-compose.mysql.yml exec nginx id
```
