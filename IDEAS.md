# IDEAS

A curated someday-list: things deliberately left out of the six-phase plan,
or that surfaced while building it. Nothing here is committed — each item is
a judgment call for a real need, not a backlog. Slop earns its additions by
being asked for, not by being imagined.

## Data

- **Joins, groupBy, having** — the query builder is single-table; joins are
  the first real gap a user will hit. `->join('posts', 'posts.user_id = users.id')`
  keeps the current raw-SQL ethos.
- **`paginate()`** — limit/offset and `count()` already exist; a small wrapper
  returning rows + total + page metadata is almost free.
- **Migrations** — versioned schema files run through a CLI command; pairs
  naturally with `Db` and the `routes`-style CLI pattern.
- **Micro-ORM / data mapper** — only if row↔object boilerplate keeps getting
  written by hand. The thin layer is the product; an ORM is a different one.

## Auth & security

- **CSRF tokens** — session-backed form tokens, ~20 lines. Worth it the
  moment HTML forms with side effects exist.
- **JWT** — flagged optional in the plan; only for API-only consumers who
  can't hold session cookies.
- **Rate limiting middleware** — a simple per-IP/per-route token bucket;
  pairs with the middleware factory pattern.
- **Signed cookies** — tamper-evident cookie values without a full session.

## App plumbing

- **`.env` loading** — Config already handles php/json/ini; dotenv is the
  most-asked config source and parses in a dozen lines.
- **`onException` hook** — a seam for error reporting (Sentry & friends)
  without touching `renderException` internals.
- **Request-id / access-log middleware** — structured log line per request;
  pairs with `onException`.
- **Streaming / SSE responses** — `Response` buffers the whole body today;
  long-lived output wants chunks. Bigger change than it looks.
- **`Response::download()`** — file response with Content-Disposition.

## Testing & DX

- **Test request sugar** — `$app->get('/x')` style helpers returning a
  Response. `dispatch()` already does the work; this is just shorter tests.
- **Route docs generation** — `routes()` + constraints/names → an OpenAPI 3
  spec or a markdown table. The metadata is all there.
- **Project scaffolding** — a starter repo or `slop init` that generates
  routes/web.php, views/, config/ and a first test.
- **More validation rules** — `unique` (needs Db), `confirmed`, `regex`,
  nested-array rules. Add per demand, not preemptively.

## Explicitly not ideas

ORM auto-wiring, template compilation, asset pipeline, queues, i18n
tooling, WebSocket server. The plan's out-of-scope list stays out of scope
until a real need forces the conversation. "Be small" is a feature — every
item above has to beat it, not just arrive.
