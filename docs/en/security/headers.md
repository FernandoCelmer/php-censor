HTTP security headers
=====================

Every response carries the headers below. They are set in two places, so the policy holds with or without a reverse
proxy in front of the application.

| Header | Value |
| --- | --- |
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Content-Security-Policy` | see below |
| `Strict-Transport-Security` | `max-age=31536000`, only when the request is HTTPS |

`X-Powered-By` is removed from responses (`public/index.php` and nginx), so the PHP version is not disclosed.

Where they are set
------------------

* `docker/nginx/nginx.conf` adds them with `always`, so error responses (including those nginx generates) carry them
  too. nginx drops the same headers coming from PHP (`fastcgi_hide_header`) so each header appears once.
* `PHPCensor\Security\SecurityHeaders` adds the same headers to every response built by the application, only when a
  header is not already present. It is the fallback for deployments that serve the application without this nginx
  (Apache, the PHP built-in server).

HSTS
----

`Strict-Transport-Security` is sent only when the request reached the server over HTTPS: nginx checks `$scheme` and
`X-Forwarded-Proto`, PHP checks the request scheme and `X-Forwarded-Proto`. Plain HTTP responses never carry it.
`includeSubDomains` and `preload` are not set, because the application cannot know whether sibling hosts speak HTTPS.

Content Security Policy
-----------------------

```
default-src 'self';
script-src 'self' 'unsafe-inline';
style-src 'self' 'unsafe-inline' https://fonts.googleapis.com;
img-src 'self' data: https://www.gravatar.com;
font-src 'self' data: https://fonts.gstatic.com;
connect-src 'self';
object-src 'none';
base-uri 'self';
form-action 'self';
frame-ancestors 'none'
```

* Scripts, styles, images and fonts load from the application itself.
* `'unsafe-inline'` is needed for `script-src` and `style-src` because several views embed inline `<script>` blocks
  (page configuration, build view, project edit) and `style` attributes. Removing it requires moving those blocks to
  files under `public/assets/js` or adding per-request nonces; until then it stays.
* `style-src` and `font-src` also allow `https://fonts.googleapis.com` and `https://fonts.gstatic.com`: the AdminLTE stylesheet imports the Source Sans Pro web font from Google Fonts.
* `img-src` allows `data:` (inline SVG backgrounds) and `https://www.gravatar.com` (committer avatars on the build page).
* `frame-ancestors 'none'` and `X-Frame-Options: DENY` forbid embedding the UI in a frame. Status images
  (`build-status/image/...`) are plain images and are not affected.
* The UI makes no cross-origin requests: `connect-src` is `'self'`.

Changing the policy
-------------------

Edit the value in both `docker/nginx/nginx.conf` and `SecurityHeaders::CONTENT_SECURITY_POLICY`; a unit test pins the PHP
side.
