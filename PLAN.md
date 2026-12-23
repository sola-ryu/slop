# SLOP Feature Plan

Goal: rough feature parity with Fat-Free Framework (F3) and comparable
microframeworks (Slim), while keeping the slop philosophy: **zero runtime
dependencies, small readable core, no magic you can't grep.**

Each phase is independently shippable: tested, documented in README, and the
app still runs. Phases are ordered by dependency, not by glamour — later
phases build on earlier ones.

## Current state

Four classes: `App` (route registration + dispatch), `Router` (exact +
`{param}` matching), `Request` (globals capture, JSON/form bodies),
`Response` (json/html/text, immutable `with*`). Closures only, no
middleware, no config, no views, no DB.

## Feature map — F3 → SLOP

| F3 concept | SLOP equivalent | Phase |
|---|---|---|
| `$f3->route()` with patterns/groups | `Router` gaps: groups, names, wildcards, constraints | 1 |
| `Hive` (global variable store) | `Container` (service registry + config access) | 1–2 |
| `Config` (INI/PHP/JSON/YAML load) | `Config` loader for `config/` | 1 |
| `ERROR`/`TRACE` handling | Exception classes + handler + debug mode | 1 |
| `BEFORE`/`AFTER`/`AFTER_ROUTE` hooks | Middleware pipeline | 2 |
| `MAP`/`MODULE` controller dispatch | Controller classes with action methods | 2 |
| `Session` | `Session` wrapper | 2 |
| HTML templates + `{{ sections }}` + layouts | `View` (native PHP templates, `e()` escaping) | 3 |
| `DB`/`DBL` query builder | `Db` (thin PDO wrapper: query builder + tx) | 4 |
| `Cache` (memcache/memory) | `Cache` (array/file) | 4 |
| `Web`/`Auth`/JWT | Auth helpers (basic, session), CSRF | 5 |
| `POPO`/`Validate` | Request validation rules | 5 |
| `Debug` (Tracy-style bar) | Debug page/exception renderer | 6 |
| i18n language files | Deferred — decide at Phase 5 | — |

## Phase 1 — Foundations ✅ (router gaps, config, errors)

- **Router**: route groups with shared prefix (`$app->group('/api', ...)`),
  named routes + URL generation, `{name}` constraints (`{id:\d+}`),
  405 Method Not Allowed, `HEAD` falls back to `GET` routes, optional
  wildcard tail `{...}`.
- **Config**: load `config/*.php|json|ini` into the app; `config('db.host')`
  dot access. Replaces the empty `config/` dir's purpose.
- **Error handling**: `Slop\HttpException` (4xx with status), handler maps
  exceptions to responses; `app.debug` flag — traces in debug, generic 500
  in prod. Currently `App::run` swallows everything into a 500 JSON blob.
- **Request**: file uploads (`$_FILES`), raw body accessor, `_method`
  override for HTML forms, cookie read access.

## Phase 2 — App architecture ✅ (middleware, controllers, container, sessions)

- **Middleware pipeline**: ordered callables wrapping the whole app or a
  single route; `$app->add($middleware)` global, `$route->middleware(...)`.
  Each receives `(Request, Closure $next): Response`. This is the F3
  BEFORE/AFTER hook model, made explicit.
- **Controllers**: handlers may be `[ControllerClass, 'method']` strings or
  invokables; constructor injection from the container. Enables the
  F3 MODULE style without a routing DSL.
- **Container**: minimal service registry (`$app->set/get`) holding config,
  db, session, views — the Hive replacement. No auto-wiring magic; explicit
  closures only.
- **Session**: `Session` wrapper over `$_SESSION` — get/set/flash/remove,
  id regeneration, started lazily.

## Phase 3 — Views ✅

- **View**: native PHP templates in `views/` with a layout wrapper
  (`{{ layout }}`-free: a `render($template, $data, $layout)` call, or a
  `extend` convention — pick at implementation, keep it one file).
- **Escaping**: global `e()` helper; auto-escape is out of scope (PHP
  templates don't do it safely without a compiler).
- **Response integration**: handlers returning `View` or a string get sent
  through `Response::html`; partials via `$this->include()`.

## Phase 4 — Data ✅ (DB + cache)

- **Db**: thin PDO wrapper — `select/insert/update/delete` query builder,
  prepared statements only, transactions (`$db->tx(fn)`), sqlite/mysql/pgsql
  DSNs. Not an ORM. F3 DBL parity in spirit, not API.
- **Cache**: `get/set/delete/remember` over an array or file store, with
  TTL. Memcached/APCu adapters only if someone asks.

## Phase 5 — HTTP toolbox ✅

- **Validation**: declarative rules on `Request` (`required`, `email`,
  `min`, `max`, `in`) returning a clean error bag — POPO/Validate parity.
- **Cookies + flash**: `Response::cookie()`, session flash messages.
- **Redirects**: `Response::redirect($url)`, 301/302 helpers.
- **Auth**: HTTP basic auth helper and a session-guard middleware. JWT is
  optional — flag it, don't build it unless wanted.
- **CORS**: small middleware (header set + preflight), ~20 lines.

## Phase 6 — DX and polish ✅

- **Debug**: rich exception page in debug mode (trace, request dump);
  keep the JSON 500 for APIs (`Accept` sniff or path prefix).
- **Tests**: PHPUnit (dev-only dependency — the runtime stays
  dependency-free) covering router, middleware, request parsing, views,
  db builder against sqlite.
- **CLI**: `composer serve` exists; add `php public/index.php routes` to
  list registered routes (helps debugging, ~15 lines).
- **README**: rewrite Features section per phase.

## Explicitly out of scope

ORM, auto-wiring DI container, template compilation, asset pipeline,
queues, i18n tooling, migration tooling. Slop is a layer of slop, not a
platform — say no and mean it.

## Working agreements

- Every phase: tests first for anything non-trivial (router matching,
  middleware order, db quoting), README updated in the same commit.
- New classes stay in `src/` under the `Slop\` PSR-4 root; no sub-namespaces
  until there's a real reason.
- Zero new runtime dependencies, ever. Dev deps (PHPUnit, PHPStan) only.
