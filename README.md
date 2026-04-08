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

## Admin area

Visit `/admin/` to manage the campaign. On first visit you'll be prompted to set a password.

- **Dashboard** — headline stats, last Strava poll status.
- **Activities** — add manual activities, approve/unapprove, edit, delete.
- **Paddlers** — add, edit, deactivate, merge duplicates.
- **Config** — target km, campaign start date, allowed sport types, auto-approve toggle, password change.

## Status

| Phase | Description | Status |
|---|---|---|
| 0 | Decisions & planning | ✅ complete |
| 1 | Project skeleton, schema, static dashboard, MapLibre map | ✅ complete |
| 2 | Admin area — login, activity & paddler CRUD, config | ✅ complete |
| 3 | Strava OAuth, club feed poller, cron endpoint | ⬜ next |
| 4 | Real data wired up, map polish, fundraising CTA | ⬜ |
| 5 | Deploy to shared host, cron, launch | ⬜ |
