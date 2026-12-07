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
| Exports | Built in memory or in `/tmp`; nothing needs to persist |

These are defaults inside the image, so you do not need to set them yourself.

## 1. A MySQL database that Vercel can reach

Vercel does not host MySQL. Use any managed MySQL 8.0.16+ or MariaDB 10.4+ service
that accepts connections from the internet, and create an empty database (utf8mb4) and
a user for the app. If the provider requires encrypted connections (most do), set
`DB_SSL=true`; the image already trusts the public certificate authorities. If your
provider gives you its own CA certificate, see `DB_SSL_CA` in `.env.example`.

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

## 4. Create the tables and the first administrator (once)

The database schema and the first account are created from a command line that can
reach the database. With PHP 8.1+ installed, put the same `DB_*` values (and `DB_SSL`)
in a local `.env` and run:

```bash
php bin/migrate.php up
```

```bash
php bin/create-admin.php --email=you@example.edu --name="Your Name"
```

Without PHP, use Docker and the same image Vercel builds. Put the `DB_*` values in a
file named `vercel.env` (one `NAME=value` per line, never commit it), then:

```bash
docker build -t timetable .
```

```bash
docker run --rm --env-file vercel.env timetable php bin/migrate.php up
```

```bash
docker run --rm -it --env-file vercel.env timetable php bin/create-admin.php --email=you@example.edu --name="Your Name"
```

`create-admin.php` asks for the password without showing it. Run `migrate.php up`
again after every update that adds a migration; it is safe to repeat.

## 5. Deploy and check

Push to the branch Vercel deploys (or redeploy from the dashboard), open the site and
sign in. If a page shows "Something went wrong", the **Logs** tab shows the error with
the same reference code.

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
