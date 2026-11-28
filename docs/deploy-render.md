# Host من البيت on Render Free

This is a preview host, not production. Render deletes a **free Postgres database 30 days after you create it**. The free web service sleeps after 15 minutes without a visit and takes about a minute to wake up. Uploaded files on the web service disk disappear when it sleeps.

The free setup does not use Redis. Cache lives in Postgres, sessions use a cookie, and queues run inside the web request (`sync`). A free Render Key Value instance forgets its data on restart.

Both services must stay in **Frankfurt** so the web app can reach the database over Render's private network.

## 1. Push the Docker files

The repo Render builds is https://github.com/NoorAlden21/min-albait. The `Dockerfile` and `render.yaml` have to be on `main` before the dashboard can see them.

## 2. Create the services from the Blueprint

1. Sign in at https://dashboard.render.com.
2. Click **New**, then **Blueprint**.
3. Connect GitHub if Render asks, and choose **NoorAlden21/min-albait**.
4. Render reads `render.yaml`. Confirm:
   - Web service `min-albait`, plan **Free**, region **Frankfurt**, runtime **Docker**.
   - Database `min-albait-db`, plan **Free**, PostgreSQL **16**, region **Frankfurt**.
5. Render asks for `APP_KEY`. On your machine, in this project, run:

```bash
php artisan key:generate --show
```

Paste the whole `base64:...` value. Do not generate a new key later or existing cookies become unreadable.

6. Click **Apply**.

The first deploy builds the image, then the container runs migrations and enables PostGIS. The first boot can take several minutes. Open the web service **Logs** and wait until Nginx is running. The URL looks like `https://min-albait.onrender.com`.

## 3. Check that it is alive

1. Open `https://min-albait.onrender.com/up`. You want a plain success page, not a 500.
2. Open `https://min-albait.onrender.com/`. You want the Laravel welcome page over HTTPS.
3. On the web service, set **Health Check Path** to `/up` if the Blueprint did not already set it.

## 4. What you will notice on the free plan

- After 15 minutes of no visitors, the site sleeps. The next visit shows Render's loading page, then the app.
- 750 free instance hours per workspace per month. A service that stays awake all month will be suspended. Sleeping hours do not count.
- The database and everything in it, including kitchens and orders, is removed about 30 days after creation. Create a new free database before that if you are still prototyping, and point `DB_URL` at it.
- The database does not accept connections from your laptop. The web service reaches it on the private network. That is what `ipAllowList: []` means.

## 5. If the deploy fails

- **`APP_KEY is not set`**: add the key from step 5 on the web service **Environment** page and redeploy.
- **`extension "postgis" is not available`**: the database must be PostgreSQL 16, not an older major version. Free Postgres 16 can run `CREATE EXTENSION postgis`.
- **Could not connect to the database**: the web service and the database are in different regions, or `DB_URL` is the external URL. Use the **Internal Database URL** from the database **Info** page, and keep both in Frankfurt.
- **Port scan timeout**: the container must listen on Render's `PORT` (default 10000). The image already does this. Read the logs above the timeout; a failed migration exits before Nginx starts.

## Manual path, if you skip the Blueprint

1. **New → Postgres**. Name `min-albait-db`, region **Frankfurt**, PostgreSQL **16**, plan **Free**. Create it.
2. **New → Web Service**. Connect the same GitHub repo, branch `main`.
3. Runtime **Docker**. Plan **Free**. Region **Frankfurt**. Health check path `/up`.
4. Environment variables:

| Key | Value |
|---|---|
| `APP_ENV` | `production` |
| `APP_KEY` | output of `php artisan key:generate --show` |
| `APP_LOCALE` | `ar` |
| `LOG_CHANNEL` | `stderr` |
| `LOG_LEVEL` | `info` |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | Internal Database URL from the Postgres info page |
| `CACHE_STORE` | `database` |
| `SESSION_DRIVER` | `cookie` |
| `QUEUE_CONNECTION` | `sync` |

Leave `APP_DEBUG` unset. The app already defaults to off. The word `false` in an environment variable is the string `"false"`, and PHP treats that string as true, which would turn debug mode on.
