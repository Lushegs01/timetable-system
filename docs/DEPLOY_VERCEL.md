# Deploying on Vercel

Vercel has no built-in PHP support. This project ships a `Dockerfile`, so Vercel
runs it with its **Container Runtime** (currently in beta, available on all plans).
The image serves PHP 8.3 through FrankenPHP; only `public/` is reachable from the web.

Vercel runs several short-lived copies ("instances") of the app and keeps no files
between requests. The image is set up for that:

| Concern | How it is handled |
|---------|-------------------|
| Sign-ins | `SESSION_DRIVER=database`: sessions live in the `sessions` table, so every instance sees them |
| HTTPS | Vercel terminates TLS; `TRUST_PROXY_HEADERS=true` lets the app see the original `https` scheme |
| Visitor IP (login throttling, audit log) | Read from `X-Forwarded-For`, which Vercel sets |
| Logs | `LOG_FILE=php://stderr`: shown in the project's **Logs** tab |
| Database schema | `MIGRATE_ON_START=true`: pending migrations are applied when an instance starts |
| Exports | Built in memory or in `/tmp`; nothing needs to persist |

These are defaults inside the image, so you do not need to set them yourself.

## 1. A MySQL database that Vercel can reach

Vercel does not host MySQL. Use any managed MySQL 8.0.16+ or MariaDB 10.4+ service
that accepts connections from the internet (allow `0.0.0.0/0`: Vercel has no fixed IP
addresses), and create an empty database (utf8mb4) and a user for the app.

If the provider requires encrypted connections (most do), set `DB_SSL=true`. Many
providers (Aiven, for example) sign their servers with their **own CA certificate**.
Then also set `DB_SSL_CA` to that certificate: download it from the provider's console
(Aiven: the service's *Overview* page, *CA certificate*) and paste its whole text,
from `-----BEGIN CERTIFICATE-----` to `-----END CERTIFICATE-----`, as the value. Without
it the connection fails with `[2002] Cannot connect to MySQL using SSL`.

## 2. Environment variables in Vercel

In the Vercel project: **Settings → Environment Variables**. Add them for *Production*
(and *Preview* if you use preview deployments):

| Variable | Example | Required |
|----------|---------|----------|
| `DB_HOST` | `mysql.example-provider.com` | yes |
| `DB_PORT` | `3306` | if not 3306 |
| `DB_DATABASE` | `timetable_db` | yes |
| `DB_USERNAME` | `timetable_app` | yes |
| `DB_PASSWORD` | *(your password)* | yes |
| `DB_SSL` | `true` | if your provider requires TLS |
| `DB_SSL_CA` | `-----BEGIN CERTIFICATE-----…` | if the provider uses its own CA (e.g. Aiven) |
| `APP_TIMEZONE` | `Africa/Lagos` | recommended |

Do **not** set `APP_DEBUG`, and do not upload a `.env` file. After changing variables,
redeploy so that the new values are used.

## 3. Use the Container preset

Vercel picks the *Container* preset automatically when it finds the root `Dockerfile`
and no other framework. If the project was first deployed before the `Dockerfile`
existed, it may still use another preset: in **Settings → Build and Deployment** set the
**Framework Preset** to **Container** and clear any custom Build Command or Output
Directory, or run:

```bash
vercel project update --framework container --yes
```

Remove any `vercel.json` you added for a PHP runtime; this setup needs none.

## 4. Create the tables and the first administrator

**Tables.** Every time the container starts it applies any pending migrations
(`MIGRATE_ON_START=true`, the image default). This is safe to repeat: applied migrations
are skipped, a lock stops two instances migrating at once, and migrations never delete
data. Set `MIGRATE_ON_START=false` if you prefer to run them yourself.

**First administrator.** Add these variables in Vercel, then redeploy:

| Variable | Value |
|----------|-------|
| `INITIAL_ADMIN_EMAIL` | your e-mail address |
| `INITIAL_ADMIN_NAME` | your name |
| `TT_ADMIN_PASSWORD` | a password of at least 12 characters |

The account is created only while the database has **no users at all**, so these
variables can never add a second administrator or reset a password. After you have
signed in, delete `TT_ADMIN_PASSWORD` (and the other two) from Vercel and change your
password under *Account*.

If start-up cannot do either step, the **Logs** tab shows a line starting with
`start-up:` after the reason.

**From a command line instead** (optional). With PHP 8.1+, put the same `DB_*` values in
a local `.env`. A `.env` value must fit on one line, so for `DB_SSL_CA` save the
certificate as `ca.pem` next to `.env` and set `DB_SSL_CA=ca.pem`. Then run:

```bash
php bin/migrate.php up
```

```bash
php bin/create-admin.php --email=you@example.edu --name="Your Name"
```

With Docker instead of PHP: put the `DB_*` values in a file named `vercel.env` (one
`NAME=value` per line, never commit it) with `DB_SSL_CA=/ca.pem`, save the certificate as
`ca.pem`, then:

```bash
docker build -t timetable .
```

```bash
docker run --rm --env-file vercel.env -v "$PWD/ca.pem:/ca.pem:ro" timetable php bin/migrate.php up
```

```bash
docker run --rm -it --env-file vercel.env -v "$PWD/ca.pem:/ca.pem:ro" timetable php bin/create-admin.php --email=you@example.edu --name="Your Name"
```

`create-admin.php` asks for the password without showing it.

## 5. Deploy and check

Push to the branch Vercel deploys (or redeploy from the dashboard), open the site and
sign in. If a page shows "Something went wrong", the **Logs** tab shows the error with
the same reference code. Common database errors:

| Error | Meaning |
|-------|---------|
| `[2002] Connection refused` | No `DB_*` variables in this deployment (redeploy after adding them) |
| `[2002] Connection timed out` | The database does not accept connections from the internet |
| `[2002] Cannot connect to MySQL using SSL` | `DB_SSL_CA` is missing or is not the provider's CA certificate |
| `[1045] Access denied` | Wrong `DB_USERNAME` / `DB_PASSWORD` |
| `Table ... doesn't exist` | Migrations have not run: check the `start-up:` lines in the logs, or run them yourself (step 4) |

## Limits to know

* **Generation time.** One generation run uses up to `SOLVER_TIME_LIMIT_SECONDS`
  (default 20) plus `SOLVER_IMPROVEMENT_SECONDS` (default 3). Keep the sum below your
  plan's maximum function duration.
* **Cold starts.** After a few minutes without traffic Vercel stops all instances; the
  next visit waits a moment while one starts.
* **Database latency.** Choose a database region close to the Vercel function region.

## Running the image locally

```bash
docker run --rm -p 8080:80 --env-file vercel.env -e APP_FORCE_HTTPS=false -e TRUST_PROXY_HEADERS=false timetable
```

Then open <http://localhost:8080>. The two extra variables are only for local use,
where there is no HTTPS proxy in front of the container.
