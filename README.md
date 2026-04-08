# GB U18 Dragon Boat — Paddle to Munich

Tracks the GB U18 dragon boat squad's collective paddling distance toward a fundraising target, visualised on a map of the route to the European Dragon Boat Championships in Munich. See `PLAN.md` for the full design.

## Stack
PHP 8.1+ / SQLite (PDO) / MapLibre GL JS / Turf.js. No build step.

## Layout
- `public/` — web root (PHP entry points + static assets)
- `src/` — PHP libraries (not web-accessible)
- `data/` — SQLite database (place outside doc root in production)
- `scripts/` — one-off scripts (DB init, route building)

## Local development (Docker — recommended)

No PHP install needed. Requires Docker Desktop with Docker Compose.

```
docker compose up
```

Then open http://localhost:8000. The container runs `init-db.php` automatically on start. All PHP/CSS/JS edits are reflected immediately (bind-mounted). To stop: `Ctrl+C` then `docker compose down`.

The SQLite file is written to `data/app.sqlite` on your host machine, so it persists between container restarts.

## Local development (PHP directly)
```
php scripts/init-db.php
php -S localhost:8000 -t public
```

The DB path can be overridden with the `GBU18_DB_PATH` env var.

## Status
Phase 1 complete: project skeleton, SQLite schema, static dashboard with placeholder UK→Munich route and MapLibre map. No Strava integration yet — that's Phase 3. Phase 2 (admin area + manual activity entry) is next.
