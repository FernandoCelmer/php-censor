Login throttling and session protection
=======================================

Login throttling
----------------

Failed password logins are counted in the `login_attempts` table (created by the migrations on MySQL, PostgreSQL and
SQLite). Two counters exist for every failed attempt:

* the account counter, keyed by the e-mail (or login) and the client IP together;
* the IP counter, keyed by the client IP alone, with a higher ceiling.

The keys are stored as SHA-256 hashes: neither the e-mail nor the IP is written to the table.

When a counter reaches its limit, every login from that key is refused for `lock_seconds` with
`429 Too Many Requests` and a `Retry-After` header, even with the right password. Each further failure after a lock
doubles the lock, up to `max_lock_seconds`. A lock always ends: refused attempts during a lock are not counted, and a
counter with no failure for `window` seconds starts again from zero.

A successful login clears the account counter. It does not clear the IP counter, so one valid account cannot be used
to reset the ceiling of an address that tries many e-mails.

The answer is the same for a known and an unknown e-mail: the same "incorrect e-mail or password" page while under
the limit, the same `429` page once locked.

Because the account counter is tied to the client IP, an attacker cannot lock a real user out from the user's own
address: the attacker only locks the attacker's own address.

Every lock is logged on the `security` channel (PHP error log) with the client IP and the lock duration.

```yml
php-censor:
  security:
    trusted_proxies: []              # IPs or CIDR ranges of the reverse proxies allowed to set X-Forwarded-For
    login_throttle:
      enabled:                  true
      window:                   900  # seconds without a failure before a counter starts again
      max_failures_per_account: 5    # failures for one e-mail from one IP before a lock
      max_failures_per_ip:      20   # failures from one IP, all e-mails together, before a lock
      lock_seconds:             60   # first lock; doubled on each further failure
      max_lock_seconds:         900  # longest lock
```

### Client IP

The client IP is the TCP peer (`REMOTE_ADDR`). `X-Forwarded-For` is read only when the peer is listed in
`trusted_proxies`; the client is then the rightmost address of the header that is not itself a trusted proxy. Behind
a reverse proxy (nginx, a load balancer, Docker), list the proxy address, otherwise every user shares the proxy IP and
the IP ceiling applies to all of them together:

```yml
php-censor:
  security:
    trusted_proxies: ['127.0.0.1', '172.16.0.0/12']
```

Never list a range that clients can reach directly: they could then choose their own IP.

Session protection
------------------

* The session id is regenerated on every login (form, remember-me, password reset, OpenID Connect) and on logout.
* The session cookie is `HttpOnly` and `SameSite=Lax`. It is `Secure` when `php-censor.url` starts with `https://`,
  or when `cookie_secure` says so. The remember-me cookie follows the same `Secure` setting.
* A session ends after `idle_timeout` seconds without a request and `absolute_timeout` seconds after the login,
  whatever the activity. `0` disables a timeout. A remember-me cookie, when set, opens a new session.

```yml
php-censor:
  security:
    session:
      cookie_secure:    true  # default: true when php-censor.url is https
      idle_timeout:     7200
      absolute_timeout: 86400
```
