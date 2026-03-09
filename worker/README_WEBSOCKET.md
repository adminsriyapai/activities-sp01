# Realtime WebSocket Setup

## 1) Start WebSocket worker

Run on server:

```bash
php worker/ws_server.php --host=127.0.0.1 --port=8081 --tick=1000
```

You can also use env:

- `REALTIME_WS_SERVER_PORT` (default `8081`)
- `REALTIME_WS_BIND` (default `0.0.0.0`)
- `REALTIME_WS_TICK_MS` (default `1000`)

## 2) Nginx reverse proxy

Add websocket location into vhost:

`config/nginx.websocket.conf.example`

Recommended route:

- Public URL: `wss://your-domain/ws`
- Internal upstream: `http://127.0.0.1:8081`

## 3) Client config (already wired)

Pages now read realtime config from `config/realtime.php`:

- `REALTIME_WS_ENABLED=true|false`
- `REALTIME_WS_SCHEME=auto|ws|wss`
- `REALTIME_WS_HOST=` (empty = current host)
- `REALTIME_WS_PORT=0` (0 = current page port, recommended with nginx `/ws`)
- `REALTIME_WS_PATH=/ws`
- `REALTIME_FALLBACK_MIN_MS=20000`
- `REALTIME_FALLBACK_MAX_MS=30000`

## 4) Fallback behavior

When WebSocket disconnects, frontend automatically switches to polling every 20-30 seconds.
When reconnect succeeds, fallback polling stops automatically.

## 5) Realtime payload (optimized)

`booking_update` now includes lightweight delta fields to reduce full API refresh storms:

- `club_counts`: latest member counts per club id (from Redis seat authority)
- `changed_club_ids`: club ids with count changes since previous tick
- `meta_changed`: `true` when club metadata changed (rename, active flag, seats, etc.)

Frontend should apply `club_counts` directly and only trigger full `api/clubs.php` reload when `meta_changed` is `true` or delta data is unavailable.

## 6) Throughput notes for 3,200+ concurrent users

- Keep Redis seat authority enabled (`SEAT_AUTHORITY_ENABLED=true`).
- Run websocket worker with low tick (`REALTIME_WS_TICK_MS=250..500`).
- Keep websocket behind nginx reverse proxy (`/ws`) and enable keepalive.
- Optional high-write mode:
  - `SEAT_DB_WRITE_THROUGH=false`
  - run `php worker/booking_worker.php --sleep=100` as a supervised background process.
