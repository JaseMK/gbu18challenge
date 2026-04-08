# GB U18 Dragon Boat — "Paddle to Munich" Tracker

A web app that aggregates Strava activities from a small group of GB U18 dragon boat paddlers, totals their distance, and visualises progress along a route from their UK clubs to the European Dragon Boat Championships in Munich. Built as a fundraising / engagement tool.

---

## 1. Goals & Scope

**Primary goals**
- Show a single, headline figure: collective km paddled vs. target (~1600 km, adjustable).
- Visualise progress as a moving marker along a fixed route on a map.
- Show a leaderboard of paddlers (distance, # sessions).
- Award "club reached" badges as the cumulative distance passes each UK club waypoint on the route.
- Be embeddable / shareable for fundraising (JustGiving link, social share).

**Out of scope (v1)**
- Visitor accounts / login.
- Individual paddler OAuth — see §4.
- Donation processing (we link out to an existing fundraising page).
- Historical replay / time-lapse animation (nice-to-have, v2).

---

## 2. User-Facing Features (v1)

- **Hero panel**: total km, % of target, km remaining, days to event.
- **Map**: full route polyline, waypoint pins for each UK club + Munich, an animated/positioned marker showing current cumulative position along the route.
- **Badges row**: one badge per club waypoint, greyed out until the cumulative distance passes that waypoint, then "unlocked" with the date it was reached.
- **Leaderboard**: paddler name/alias, total km, # sessions, last activity date. Sortable.
- **Recent activities feed**: last ~10 activities with paddler, distance, date.
- **Fundraising CTA**: prominent link/button to the fundraising page.
- **Footer**: "last updated X minutes ago", short blurb about the team and the championships.

---

## 3. Non-Functional Requirements

- **Runs on standard shared PHP hosting** with SQLite — no Node, no Postgres, no paid services.
- **Low maintenance**: should keep working unattended for the duration of the campaign.
- **Resilient to Strava outages / rate limits**: cache the club feed; the public site never calls Strava directly.
- **Safeguarding-aware**: minors involved — no precise GPS traces shown publicly; only aggregated distances and approved display names.
- **Mobile-first**: most viewers will be on phones (parents, supporters).

---

## 4. Strava Integration — Approach (decided)

**Decided: Strava Club feed polling, with one admin OAuth account + manual override.**

Rationale: per-paddler OAuth is too much friction for U18 paddlers and parents. We accept the limitations of the Club API in exchange for zero onboarding.

### How it works
1. **One Strava account** (the team manager's, or a dedicated "GB U18" account) authorises the app once via OAuth and stores a refresh token. That account must be a **member of the Strava Club** containing the paddlers.
2. A **cron job** (PHP script triggered by the host's cron, or a free external pinger like cron-job.org if shared hosting cron is unavailable) polls `GET /clubs/{id}/activities` every ~30 minutes.
3. Each returned activity is **deduped** by a synthetic key — Strava's club endpoint **does not return a stable activity ID**, so we hash `(athlete_firstname, athlete_lastname, sport_type, distance, moving_time, elapsed_time)` plus a "first seen" timestamp. This is imperfect but acceptable; the admin UI lets the manager fix mistakes.
4. New activities are inserted into SQLite with `source = 'strava'` and `status = 'pending'` or `'approved'` depending on settings.
5. The admin reviews the feed every few days.

### Known limitations of the Club feed (we accept these)
- Only the **most recent ~30 activities** are visible. If the squad logs more than ~30 between polls we'll miss some — at 30-minute polling and a small squad this is fine.
- **No stable activity ID** → dedupe is heuristic. Mitigated by manual edit.
- **No start date / GPS / detailed fields** beyond name, sport, distance, time. We won't store or display GPS — good for safeguarding anyway.
- **Athletes are identified by first + last name only** as returned by the club endpoint. We map these to internal `Paddler` records on first sight (admin confirms / merges).
- Activities older than the campaign start are ignored.

### Admin capabilities (team manager)
A password-protected `/admin` area lets the manager:
- Log in (single shared password, stored as a hash in SQLite or env config).
- See all activities (Strava-imported + manual), most recent first.
- **Approve / unapprove** an activity (toggle whether it counts toward the total).
- **Edit** distance, sport type, paddler, date.
- **Delete** an activity.
- **Manually add** an activity (paddler, distance, date, sport type, note).
- **Manage paddlers**: add, rename, set display name, merge duplicates (e.g. if Strava returns the same person under two name variants), deactivate.
- **Trigger a manual poll** of the Strava club feed.
- **Edit campaign config**: target km, start date, allowed sport types.

### Optional setting: auto-approve vs. review queue
Two modes, switchable in admin:
- **Auto-approve** (default): new activities count immediately. Manager spot-checks every few days.
- **Review queue**: new activities don't count until manager approves. Safer but higher workload.

---

## 5. Tech Stack (decided)

| Concern | Choice |
|---|---|
| Language / runtime | **PHP 8.1+** on standard shared hosting |
| Database | **SQLite** (single file in a non-web-accessible directory) |
| Templating | Plain PHP templates, or a tiny lib like **Latte** / **Twig** if available — defaulting to plain PHP to minimise dependencies |
| Frontend JS | Vanilla JS + **MapLibre GL JS** (CDN) + **Turf.js** (CDN, only the `along` module) |
| CSS | Plain CSS, mobile-first. (Optional: a small utility set, but no Tailwind build step.) |
| Map tiles | **OpenFreeMap** (no API key) — fallback to MapTiler free tier if quality is insufficient |
| HTTP client (PHP → Strava) | Built-in `cURL` |
| Cron | Host cron if available; otherwise a free external pinger hitting `/cron.php?key=…` |
| Dependency mgmt | None ideally; if needed, **Composer** with a tiny vendor dir committed to repo |
| Deployment | Plain SFTP / Git pull on the host |

**No build step.** Everything runs as plain PHP files. Static assets (JS, CSS, route GeoJSON) are served directly. This keeps the project portable to any LAMP host.

**Open question**: does your host support **`pdo_sqlite`** (almost certainly yes) and **outbound HTTPS via cURL** (almost certainly yes)? Worth confirming before we start.
Answer: yes

---

## 6. Data Model (SQLite)

```sql
CREATE TABLE config (
  key   TEXT PRIMARY KEY,
  value TEXT NOT NULL
);
-- keys: target_km, campaign_start_date, auto_approve, allowed_sport_types (JSON array),
--       strava_club_id, strava_client_id, strava_client_secret, strava_refresh_token,
--       strava_access_token, strava_token_expires_at, admin_password_hash

CREATE TABLE paddler (
  id            INTEGER PRIMARY KEY,
  display_name  TEXT NOT NULL,
  strava_first  TEXT,           -- as seen in club feed
  strava_last   TEXT,
  active        INTEGER NOT NULL DEFAULT 1,
  created_at    TEXT NOT NULL
);
CREATE UNIQUE INDEX idx_paddler_strava_name ON paddler(strava_first, strava_last);

CREATE TABLE activity (
  id              INTEGER PRIMARY KEY,
  paddler_id      INTEGER NOT NULL REFERENCES paddler(id) ON DELETE CASCADE,
  source          TEXT NOT NULL,           -- 'strava' | 'manual'
  sport_type      TEXT NOT NULL,
  distance_m      INTEGER NOT NULL,
  moving_time_s   INTEGER,
  activity_date   TEXT NOT NULL,           -- ISO date; for Strava feed = first-seen date
  dedupe_hash     TEXT,                    -- null for manual
  approved        INTEGER NOT NULL DEFAULT 1,
  note            TEXT,
  created_at      TEXT NOT NULL
);
CREATE UNIQUE INDEX idx_activity_dedupe ON activity(dedupe_hash) WHERE dedupe_hash IS NOT NULL;

CREATE TABLE waypoint (
  id            INTEGER PRIMARY KEY,
  ord           INTEGER NOT NULL,
  name          TEXT NOT NULL,
  lat           REAL NOT NULL,
  lon           REAL NOT NULL,
  cum_km        REAL NOT NULL,             -- precomputed distance from start along the route
  unlocked_at   TEXT
);

CREATE TABLE poll_log (
  id           INTEGER PRIMARY KEY,
  ran_at       TEXT NOT NULL,
  ok           INTEGER NOT NULL,
  inserted     INTEGER NOT NULL,
  skipped      INTEGER NOT NULL,
  error        TEXT
);
```

Aggregations are computed with simple `SUM()` queries on read — trivial at this scale.

---

## 7. How the Map Position Is Calculated

1. Route is a single LineString GeoJSON with known total length L (committed to repo).
2. Cumulative team distance D = `SUM(distance_m) WHERE approved = 1`.
3. Progress fraction = `min(D / L, 1.0)`.
4. Marker position computed client-side with `@turf/along` on the GeoJSON.
5. A waypoint is "unlocked" when `D >= waypoint.cum_km`. The `unlocked_at` date is set the first time the cron run sees the threshold crossed.

---

## 8. Strava OAuth (one-time, admin only)

- Manager (or you) creates a Strava API application at developers.strava.com.
- Visit `/admin/strava/connect` once → OAuth → callback stores refresh token in SQLite `config`.
- A helper refreshes the access token automatically when expired (Strava refresh tokens don't expire on their own as long as they're used).
- The Strava app needs `read` scope (sufficient for club activities). The authorising account must be a club member.

---

## 9. Project Structure (planned)

```
gbu18map/
  PLAN.md
  README.md
  CLAUDE.md
  public/                          <-- web root
    index.php                      (public dashboard)
    admin/
      index.php                    (login + dashboard)
      activities.php
      paddlers.php
      config.php
      strava.php
    cron.php                       (?key=… → polls Strava)
    assets/
      app.css
      app.js
      route.geojson
      waypoints.json
  src/                             <-- not web-accessible
    db.php                         (PDO + migrations)
    strava.php                     (cURL client + token refresh + club feed parser)
    progress.php                   (aggregations, waypoint unlocks)
    auth.php                       (admin session)
    helpers.php
  data/                            <-- not web-accessible
    app.sqlite
  scripts/
    init-db.php
    build-route.php                (one-off: GPX -> GeoJSON + waypoint cum_km)
```

`public/` is the document root. `src/` and `data/` sit above it (or are protected by `.htaccess` deny rules if the host doesn't allow a custom doc root).

---

## 10. Build Phases & Todo

**Phase 0 — Decisions** ✅
- [x] Confirm host capabilities, target km, start date, route, paddler list.

**Phase 1 — Skeleton** ✅
- [x] PHP project layout, SQLite schema, init script.
- [x] Static dashboard with hardcoded numbers and a placeholder route.
- [x] MapLibre map rendering with the route line.
- [x] Docker Compose dev environment.

**Phase 2 — Admin area** ✅
- [x] Session-based login with password hashing (`src/auth.php`).
- [x] First-run setup flow (set password on first visit).
- [x] CSRF protection on all POST actions.
- [x] Admin dashboard (`/admin/`) with key stats.
- [x] Activity management: add manual, approve/unapprove, edit, delete (`/admin/activities.php`).
- [x] Paddler management: add, edit, deactivate, merge duplicates (`/admin/paddlers.php`).
- [x] Config editor: target km, start date, sport types, auto-approve, password change (`/admin/config.php`).

**Phase 3 — Strava integration** ← next
- [ ] Register a Strava API application at developers.strava.com.
- [ ] One-time OAuth connect page (`/admin/strava.php`) — authorise, store refresh token.
- [ ] Token auto-refresh helper (`src/strava.php`).
- [ ] Club activities fetcher + heuristic dedupe hash.
- [ ] Paddler auto-mapping (first+last name → `paddler` row, admin confirms).
- [ ] Cron endpoint (`/public/cron.php`) secured with shared-secret key.
- [ ] Poll log entries written on each run.
- [ ] "Trigger manual poll" button in admin.

**Phase 4 — Aggregation & UI polish**
- [ ] Wire up real Strava data to the public dashboard.
- [ ] Animated/smooth progress marker on the map.
- [ ] Badge unlock dates displayed correctly.
- [ ] Replace placeholder route with real GPX → GeoJSON for UK clubs → Munich.
- [ ] Fundraising CTA (link to JustGiving / donation page).
- [ ] Mobile polish pass.

**Phase 5 — Launch**
- [ ] Deploy to shared host (SFTP / git pull).
- [ ] Point `data/` outside web root (or verify `.htaccess` deny is in place).
- [ ] Set up host cron (or external pinger at cron-job.org) for `/cron.php?key=…`.
- [ ] Smoke-test end-to-end with real Strava club.
- [ ] Share public URL.

---

## 11. Risks & Mitigations

| Risk | Mitigation |
|---|---|
| Club feed truncation (~30 activities) loses entries | Poll every 30 min; admin can manually add anything missed. |
| Heuristic dedupe creates duplicates or false matches | Admin can edit/delete; dedupe hash is conservative (more dupes accepted than missed inserts). |
| Two paddlers with same name | Manual rename / merge in admin. |
| Token expiry | Auto-refresh on each poll. |
| Inflated distances or wrong sport | Sport-type filter + admin edit/unapprove. |
| Paddler wants data removed | Admin "delete paddler" cascades to activities. |
| 1600 km estimate wrong | `target_km` editable from `/admin`. |
| Shared hosting has no cron | External pinger (cron-job.org) hitting `/cron.php?key=…`. |
| SQLite file exposed via web | Stored outside doc root, or `.htaccess` deny. |

---

## 12. Confirmed Decisions

- **Host**: PHP available, `pdo_sqlite` OK, cron OK, SQLite file lives outside doc root.
- **Display names**: first name + surname initial (e.g. "Alex P").
- **Auto-approve**: new activities count immediately; manager spot-checks.
- **Dev/test**: build against athlete ID `686430` and club ID `1927857` until the real GB U18 club ID and team manager's athlete ID are provided.

## 13. Still To Confirm (can be filled in later as config)

- Target km, campaign start date.
- Real Strava Club ID + authorising athlete account.
- Paddler list (will be auto-discovered from club feed; admin renames to "First L" format).
- UK club waypoints + GPX route to Munich.
- Final sport types (starting with `StandUpPaddling` + `Canoeing`).
- Fundraising URL.
- Domain.

Ready to move to Phase 3 — Strava OAuth connect and club feed polling.
