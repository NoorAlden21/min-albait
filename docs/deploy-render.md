# Host من البيت on Render Free

Create three separate resources in the dashboard. Do not use **New → Blueprint**. `render.yaml` is only a leftover from that attempt, and its empty `ipAllowList` blocks pgAdmin.

This is a preview. Render deletes a free Postgres database 30 days after you create it. The free web service sleeps after 15 minutes without a visit. A free Key Value instance forgets everything when it restarts. Uploaded files on the web service disk disappear when it sleeps.

Put the web service, Postgres, and Key Value in **Frankfurt**. The private network does not cross regions.

## 0. Remove the failed Blueprint

In the dashboard, open the `min-albait` Blueprint and delete it. If it asks about associated services, leave them unselected when the sync never created any. Deleting the Blueprint does not delete the GitHub repo.

## 1. Postgres

1. **New → Postgres**.
2. Name `min-albait-db`. Database name `minalbait`. Region **Frankfurt**. PostgreSQL **16**. Instance type **Free**.
3. After it is available, open **Access Control** and add source `0.0.0.0/0` so pgAdmin on your PC can connect. A home IP changes often. The database password is the lock, and this database is deleted in 30 days.
4. From **Connect**, copy two different URLs:
   - **Internal Database URL** for the Laravel web service.
   - **External Database URL** for pgAdmin. Also copy Hostname, Port, Database, Username, and Password as separate fields.

## 2. Key Value (Redis)

1. **New → Key Value**.
2. Name `min-albait-redis`. Region **Frankfurt**. Plan **Free**. Maxmemory policy `allkeys-lru`.
3. Copy the **Internal** URL. It looks like `redis://red-…:6379`.
4. Leave external access off. The web service uses the private URL. pgAdmin does not connect to Redis.

A free instance can hold one Key Value datastore per workspace, and a restart wipes it. Sessions stored there log people out when that happens. Jobs are not put in Redis: the free plan has no worker process to run them, so the web service uses `QUEUE_CONNECTION=sync`.

## 3. Web service

1. **New → Web Service**. Connect `NoorAlden21/min-albait`, branch `main`.
2. Runtime **Docker**. Region **Frankfurt**. Plan **Free**. Health check path `/up`.
3. Environment:

| Key | Value |
|---|---|
| `APP_NAME` | `Min Al-Bait` |
| `APP_ENV` | `production` |
| `APP_KEY` | `base64:WDnwHkw+8JgCPjkD2jQ7m3h8vnAk9tjCCjp2INxIFoc=` |
| `APP_LOCALE` | `ar` |
| `APP_FALLBACK_LOCALE` | `en` |
| `LOG_CHANNEL` | `stderr` |
| `LOG_LEVEL` | `info` |
| `DB_CONNECTION` | `pgsql` |
| `DB_URL` | Internal Database URL |
| `REDIS_CLIENT` | `phpredis` |
| `REDIS_URL` | Internal Key Value URL |
| `CACHE_STORE` | `redis` |
| `SESSION_DRIVER` | `redis` |
| `QUEUE_CONNECTION` | `sync` |

Leave `APP_DEBUG` unset. The word `false` is the string `"false"`, and PHP treats that string as true.

The image already includes the Redis PHP extension. On boot it migrates, enables PostGIS, and seeds settings.

## 4. Check the site

Wait until the logs show Nginx. Then open:

- `https://min-albait.onrender.com/up`
- `https://min-albait.onrender.com/`

## 5. pgAdmin 4

pgAdmin runs on your PC. It connects to the same Postgres database the web service uses. It does not sit between the app and the database.

1. Register a server. Name it `Min Al-Bait`.
2. Connection: paste Hostname, Port `5432`, Maintenance database `minalbait`, Username, and Password from the database **Connect** menu. Use those fields. The host box is not the full URL.
3. SSL: SSL mode **Require**. Render rejects external connections without TLS.
4. Save.

Tables appear after the web service has booted and migrated. An empty database before that first boot is expected.

## If the web service fails

- **`APP_KEY is not set`**: set the key above and redeploy.
- **`extension "postgis" is not available`**: the database must be PostgreSQL 16.
- **Could not connect to the database**: `DB_URL` must be the Internal URL, and the web service and database must both be in Frankfurt.
- **Redis connection refused**: `REDIS_URL` must be the Internal Key Value URL, and Key Value must be in Frankfurt.
- **Port scan timeout**: a failed migration exits before Nginx starts. Read the logs above the timeout.
