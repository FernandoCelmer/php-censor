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

If you want to install Action CI PHP as a Docker container, you can use
[php-censor/docker-php-censor](https://github.com/php-censor/docker-php-censor) project.

### Image pinning

The Dockerfiles and the compose files in `docker/` reference every base image by tag and SHA-256 digest, so a build always pulls the same bytes. Dependabot opens a weekly pull request when a newer image exists.

To refresh a digest by hand:

```bash
docker buildx imagetools inspect mysql:lts | grep '^Digest:'
```

Replace the digest after the `@` in the Dockerfile or compose file and run the stack once before merging.
