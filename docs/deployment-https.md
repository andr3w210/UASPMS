# HTTPS deployment

HTTPS enforcement is opt-in so local XAMPP remains usable over HTTP by default.

1. Configure `APP_URL` with the deployment's public HTTPS origin in the ignored
   environment file.
2. Set `FORCE_HTTPS=1` to redirect HTTP requests to that origin. The redirect
   uses the host from `APP_URL` and preserves the request path and query.
3. If TLS terminates at a reverse proxy, leave `TRUSTED_PROXY=0` unless that
   proxy strips client-supplied `X-Forwarded-Proto` and sets its own exact
   `X-Forwarded-Proto: https` value. Then set `TRUSTED_PROXY=1`. Do not enable
   this option for a proxy that forwards the header without sanitizing it.
4. Direct HTTPS is detected from PHP's HTTPS/server-port values. A trusted
   forwarded HTTPS request is also treated as HTTPS for the session cookie's
   `Secure` flag and HSTS handling.
5. Verify HTTP redirects to the configured HTTPS hostname, HTTPS sets a Secure
   session cookie, and ordinary local XAMPP requests remain HTTP when
   `FORCE_HTTPS=0`.

`X-Forwarded-Proto` is ignored unless `TRUSTED_PROXY=1`. Keep both settings in
the deployment environment, never in tracked secrets.
