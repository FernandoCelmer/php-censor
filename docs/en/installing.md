Installing
==========

Requirements
------------

* PHP **8.4** or newer (CLI and web SAPI).
* PHP extensions: `PDO` (with the `pdo_mysql`, `pdo_pgsql` or `pdo_sqlite` driver for your database), `openssl`, `json`, `curl`,
  `dom`, `libxml`, `SimpleXML` and `bcmath`.
* The `exec`, `shell_exec` and `proc_open` functions must not be disabled in `php.ini` (the installer checks this).
* A database: MySQL/MariaDB, PostgreSQL or SQLite.
* Beanstalkd and a process manager (Systemd or Supervisord) if you are going to use the [worker](workers/worker.md).

* Go to the directory in which you want to install Action CI PHP, for example: `/var/www`:

```bash
cd /var/www
```

* Create project by Composer:

```bash
composer create-project \
    php-censor/php-censor \
    php-censor.local \
    --keep-vcs
```

Or download [latest archive](https://github.com/php-censor/php-censor/releases/latest) from GitHub, unzip it and run
`composer install`.

* Create an empty database for your application (MySQL/MariaDB or PostgreSQL). SQLite needs no database server: the
  installer creates the database file;

* Install Beanstalkd Queue (Optional, if you are going to use a queue with Worker):

```bash
# For Debian-based
aptitude install beanstalkd
# Check if the service is running:
/etc/init.d/beanstalkd status
# If it's not running, start it:
/etc/init.d/beanstalkd start
```

* Install Action CI PHP itself:

```bash
cd ./php-censor.local

# Interactive installation
./bin/console php-censor:install

# Non-interactive installation
./bin/console php-censor:install \
    --url='http://php-censor.local' \
    --db-type=pgsql \
    --db-host=localhost \
    --db-pgsql-sslmode=prefer \
    --db-name=php-censor \
    --db-user=php-censor \
    --db-password=php-censor \
    --db-port=default \ # Value 'default': 5432 for PostgreSQL and 3306 for MySQL
    --admin-name=admin \
    --admin-password=admin \
    --admin-email='admin@php-censor.local' \
    --queue-host=localhost \
    --queue-port=11300 \
    --queue-name=php-censor \
    --php='php8.4'

# Non-interactive installation with a SQLite database file (no database server needed)
./bin/console php-censor:install \
    --url='http://127.0.0.1:8080' \
    --db-type=sqlite \
    --db-name=/var/www/php-censor.local/runtime/php-censor.sqlite \
    --admin-name=admin \
    --admin-password=admin \
    --admin-email='admin@php-censor.local' \
    --queue-host=localhost \
    --queue-port=11300 \
    --queue-name=php-censor \
    --php='php8.4'

# Non-interactive installation with prepared config.yml file
./bin/console php-censor:install \
    --config-from-file=yes \
    --admin-name=admin \
    --admin-password=admin \
    --admin-email='admin@php-censor.local'
```

* [Add a virtual host to your web server](virtual_host.md), pointing to the `public` directory within your new
  Action CI PHP directory. You'll need to set up rewrite rules to point all non-existent requests to Action CI PHP;

* [Set up the Action CI PHP Worker](workers/worker.md);

## Running locally with SQLite

SQLite needs no database server, so Action CI PHP can run from a single file with the PHP built-in web server. Install
with the `sqlite` database type (the default file is `runtime/php-censor.sqlite`), then serve the `public` directory
using `public/index.php` as the router script:

```bash
./bin/console php-censor:install --db-type=sqlite --url='http://127.0.0.1:8080'

php -S 127.0.0.1:8080 -t public public/index.php
```

## Installing via Docker

The `docker/` directory holds Compose files for MySQL and PostgreSQL:

```bash
docker compose -f docker/docker-compose.mysql.yml up -d --build
docker compose -f docker/docker-compose.postgres.yml up -d --build
```

The UI is served on port `8080`. Only `nginx` publishes a port.

### Networks

Each role has its own network, and a service joins only the networks it needs:

| Network    | Internal | Services               | Purpose                                         |
|------------|----------|------------------------|-------------------------------------------------|
| `frontend` | no       | `nginx`, `web`         | HTTP in, FastCGI to `web`, outbound from `web`  |
| `backend`  | yes      | `db`, `web`, `worker`  | Database access                                 |
| `queue`    | yes      | `queue`, `web`, `worker` | Beanstalkd access                             |
| `egress`   | no       | `worker`               | Outbound access so builds can clone and fetch   |

* `db` and `queue` have no published ports and sit only on internal networks, so they cannot reach the outside and
  `nginx` can neither resolve nor reach them.
* `nginx` is only on `frontend`; it talks to `web:9000` and nothing else.
* `egress` exists because an internal network has no route out: the worker needs it to clone repositories and download
  dependencies. It does not carry any other service.

Smoke check after `up -d`:

```bash
docker compose -f docker/docker-compose.mysql.yml exec nginx getent hosts db      # no output
docker compose -f docker/docker-compose.mysql.yml exec nginx getent hosts queue   # no output
docker compose -f docker/docker-compose.mysql.yml exec web getent hosts db        # resolves
curl -I http://127.0.0.1:8080/                                                    # login page
```

Container hardening, resource limits and how to tune them: [Docker hardening](security/docker.md).

To use the original single-image setup, see
[php-censor/docker-php-censor](https://github.com/php-censor/docker-php-censor).
