# Tetra3D Change Log

Detailed record of every change made to this codebase (by people or AI).
Newest entries at the top. AI assistants: read this file before working on the code,
and add an entry for every change you make (see `CLAUDE.md` for the format).

---

## 2026-12-14 — Employees can no longer create, edit or delete projects

**Type:** Feature
**Made by:** Claude (AI), requested by Nova (LuckyRyo)
**Status:** Local only (not committed, not deployed). PHP lint OK; both changed Blade views compile to valid PHP;
route middleware checked with `gatherMiddleware()`. Not tested with a logged-in employee (local MySQL not running).

### Problem
Follow-up to the entry "Employees see (and can open/edit) company projects they are not assigned to" (same day,
commit `55a0705`). Employees still saw "Create New Project" and the edit/delete icons on `/tour-360`, the
"Create New Project" / "Edit project" buttons on 2D Curate (`/photo`), and could create projects and edit or delete
the projects they are assigned to. Nova decided: employees must not create, edit or delete projects at all.

### Root cause
The project create/edit/delete routes in `routes/web.php` (`Tour360Controller::create/edit/store/update/destroy`,
`PhotoController::storeProject/updateProject`, `ProjectController::update`) only had the `auth` middleware, and the
views showed the buttons to every user. `App\Policies\ProjectPolicy` (company admins only) exists but is used only
by the backend `Backend\ProjectController`.

### Decision
New gate `manage-projects` = "not an employee", used as route middleware and with `@can` in the views.
Not `ProjectPolicy`: it allows only company admins, which would also block users **without a role** ("Individual" /
"My Workspace" accounts, see `User::role()`), who create their own projects. Super admins pass via the existing
`Gate::after` in `AuthServiceProvider`.
Employees keep working **inside** their assigned projects (Enter, layouts, photos, collections, surfaces) — only
creating/editing/deleting the project itself is blocked.

### Changes
1. `app/Providers/AuthServiceProvider.php` → `boot()`: new `Gate::define('manage-projects', fn (User $user) => ! $user->isEmployee())`.
2. `routes/web.php`
   - `Tour360Controller` group: `tour360.create`, `tour360.edit`, `tour360.store`, `tour360.update`,
     `tour360.destroy` wrapped in `Route::middleware('can:manage-projects')->group(...)` (same URLs and names).
     `tour-360.index` and `tour360.toggle-favorite` unchanged.
   - `photo.store-project`, `photo.update-project`, `project.update`: `->middleware('can:manage-projects')`.
3. `resources/views/tour360/index.blade.php`: `@can('manage-projects')` around the "Create New Project" card, the
   edit/delete icons on each project card, and the "Edit Project" button in the "No Tours Assigned" modal
   (`#editProjectBtn`); `handleEnterProject()` JS now checks the button exists before setting `onclick`.
   Note: do not write `@can(...)` inside JS comments in Blade — Blade compiles it (this broke the view once while
   making this change).
4. `resources/views/photo/index.blade.php`: `@can('manage-projects')` around the "Create New Project" card and the
   "Edit project" button.

### Not changed / follow-ups
- Employees with an employee role get **403** if they call these URLs directly (e.g. old open tab).
- "No Tours Assigned" modal: employees now only see "Close" — a company admin must add tours to the project.
- Inside a 2D project employees can still add/remove collections (`photo.collections.update`, `photo.destroy`
  module `artworks`) — that is working in the project, not editing the project; change if Nova wants otherwise.
- Remaining follow-ups from the previous entry (Share page layouts, layout favorite/delete without project check)
  still open.
- After deploying: `php artisan route:clear` (or `route:cache`) and `php artisan view:clear`.

### How to test
1. Employee: `/tour-360` → no "Create New Project" card, no edit/delete icons; "Enter" still works.
   A project without tours → modal shows only "Close".
2. Employee: `/photo` → no "Create New Project" card; inside a project no "Edit project" button.
3. Employee: `GET /tour360/edit/{id}` or `POST /tour360/destroy/{id}` (e.g. from the console with the CSRF token)
   → 403.
4. Company admin and an "Individual" (My Workspace) user: create, edit, delete projects on `/tour-360` and create/edit
   on `/photo` still work.
5. Super admin: unchanged.

---

## 2026-12-14 — Employees see (and can open/edit) company projects they are not assigned to

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova (LuckyRyo)
**Status:** Local only (not committed, not deployed). PHP lint OK on all changed files. Not tested against data:
the local MySQL (127.0.0.1:3306) was not running, so no logged-in browser test was done.

### Problem
An employee account sees projects on https://app.tetra3d.com/tour-360 that she is not a contributor (user) of.
Expected: employees only see projects they are assigned to; company admins see all projects of their company;
super admins see everything.

### Root cause
The rule already exists in `App\Models\Project::scopeRelevant()`: for employees it limits projects to
`user()->projects()` (the `project_user` pivot = the project's "Contributors"); for other roles it does nothing.
The company limit comes from the `forCurrentCompany` global scope in `App\Traits\HasCompany`.
`scopeRelevant` was used by `HomeController::index`, `Livewire\ProjectsList`, `Backend\ProjectController` and
`TourController::show` (opening a layout), but not by the newer pages:
- `Tour360Controller::index()` (the main page after login, `/` redirects to `/tour-360`) loaded *all* company
  projects for every non-super-admin, plus all company layouts in favorites and the global search data
  (`$favorites`, `$allLayouts`, sent to the page as JSON).
- `Tour360Controller::edit()` / `update()` / `destroy()` loaded any company project by id (edit returns the full
  project as JSON), so an employee could also view, change or delete unassigned projects by id.
- `Livewire\UpdatedTourSwitcher::mount()` (the "Enter" slide-over) listed tours/layouts of any company project.
- `PhotoController` (2D Curate, `/photo`): `index()` listed all company `is_curate_2d` projects; `getProject()`,
  `updateProject()`, `updateCollections()`, `destroy()` (collection detach), `storePhotoState()`, `storeSurface()`
  loaded any company project by id.
- `ProjectController::update()` (`POST project/update/{id}`, rename) and `SharePageController::index()` (`/share`
  project list) did the same.

### Decision
Reuse `Project::relevant()` everywhere a project is listed or loaded by id, instead of a new rule, so all pages
follow the same definition (assigned via Contributors = visible). Company admins and super admins are unaffected
(`scopeRelevant` returns no extra condition for them). Lookups by id return 404 for unassigned projects (in
`Tour360Controller` the lookup was moved above the `try`, so it is a real 404, not a 500 JSON from the catch).
Not chosen: hiding projects only in the Blade view — the data was still in the page JSON and reachable by id.

### Changes
1. `app/Http/Controllers/Tour360Controller.php`
   - `index()` (non-super-admin branch): projects eager load gets `->relevant()`; new `$visibleProjectIds =
     Project::relevant()->pluck('id')`; `$favorites` and `$allLayouts` get `->whereIn('project_id', $visibleProjectIds)`.
   - `edit()`, `update()`, `destroy()`: `Project::relevant()->findOrFail($id)` before the `try`.
2. `app/Livewire/UpdatedTourSwitcher.php` → `mount()`: `abort_unless(Project::relevant()->whereKey($project->id)->exists(), 404)`.
3. `app/Http/Controllers/PhotoController.php` → `index()`: `Project::relevant()->where('is_curate_2d', true)`;
   all 6 `Project::findOrFail(` → `Project::relevant()->findOrFail(` (`updateCollections`, `destroy`,
   `storePhotoState`, `storeSurface`, `getProject`, `updateProject`).
4. `app/Http/Controllers/ProjectController.php` → `update()`: `Project::relevant()->findOrFail($id)`.
5. `app/Http/Controllers/SharePageController.php` → `index()`: non-super-admin project list gets `->relevant()`.

### Not changed / follow-ups
- `/tour-360` still shows "Create New Project" and the edit/delete icons to employees, and employees can still
  edit/delete projects they *are* assigned to (`ProjectPolicy` says only company admins may create/update/delete,
  but these routes don't use the policy). Needs a decision from Nova.
- `$allTours` on `/tour-360` (global search) still lists all company tours; tours are company resources, opening
  one without a layout is already blocked for non-admins in `TourController::show`.
- `SharePageController::index()` builds `$layouts` from `Layout::all()` (company scope only) and `$sharedLayouts`
  by company — employees still see shared layouts of unassigned projects there.
- `Tour360Controller::toggleFavorite()`, `UpdatedTourSwitcher::toggleFavorite()/deleteLayout()` take a layout id
  without a project check.
- Employees with **no** projects assigned now see an empty project list — assign them under the project's
  Contributors.
- Check on production which employees were seeing unassigned projects (read-only):
  ```sql
  SELECT u.id, u.email, u.company_id, p.id AS project_id, p.name AS project_name
  FROM users u
  JOIN model_has_roles mr ON mr.model_id = u.id AND mr.model_type = 'App\\Models\\User'
  JOIN roles r ON r.id = mr.role_id AND r.name = 'employee'
  JOIN projects p ON p.company_id = u.company_id
  LEFT JOIN project_user pu ON pu.project_id = p.id AND pu.user_id = u.id
  WHERE pu.user_id IS NULL
  ORDER BY u.id, p.id;
  ```
  (Rows = projects each employee could see before this fix but is not assigned to.)

### How to test
1. Log in as an employee assigned to project A but not project B (same company) → `/tour-360` shows only A;
   favorites and the global search show no layouts of B.
2. As that employee: `GET /tour360/edit/{B id}` → 404; Enter on A still opens the tour/layout switcher.
3. `/photo` (2D Curate) → only assigned 2D projects; `GET /photo/projects/{B id}` → error, not B's data.
4. Log in as a company admin → `/tour-360` still shows all company projects; edit/delete still work.
5. Super admin → unchanged (all companies, all projects).

---

## 2026-12-14 — Log Viewer (/log-viewer) shows "Request failed with status code 500" and "No log files were found"

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova (LuckyRyo)
**Status:** Deployed (2026-12-14). Confirmed on production: https://app.tetra3d.com/log-viewer lists `/var/log/nginx`
and `root` (`laravel.log`, `collector.log`), with no red error and no "assets outdated" warning.

### Problem
https://app.tetra3d.com/log-viewer loads, but the file list shows a red "Request failed with status code 500:
Server Error" and "No log files were found". There is also a yellow "Front-end assets are outdated. To update, please
run php artisan log-viewer:publish" warning.

Production `storage/logs/laravel.log` (2026-12-14 16:47:01):
`Call to a member function isAdmin() on null at /var/www/tetra3d/app/Providers/AuthServiceProvider.php:60`,
called from `Opcodes\LogViewer\Http\Middleware\AuthorizeLogViewer` → `LogViewerService::auth()` → `Gate::authorize`.

### Root cause
Two separate issues:
1. **500 crash:** the `viewLogViewer` gate in `app/Providers/AuthServiceProvider.php` → `boot()` accepts `?User $user`
   but called `$user->isAdmin()` without a null check. The Log Viewer page itself (web middleware) has a session,
   but its JS API calls (`/log-viewer/api/...`) go through
   `Opcodes\LogViewer\Http\Middleware\EnsureFrontendRequestsAreStateful`, which only starts the session when the
   request's `Referer`/`Origin` host matches `config('log-viewer.api_stateful_domains')` or `config('sanctum.stateful')`.
   On production that does not match, so the API request has no user → `null->isAdmin()` → 500.
   The exact reason it doesn't match is in the production environment, not in the repo (no Referrer-Policy found in
   the code). Likely: production `.env` sets `SANCTUM_STATEFUL_DOMAINS` without `app.tetra3d.com`, `APP_URL` is
   wrong, nginx sends `Referrer-Policy: no-referrer`, or the config cache is stale.
2. **Yellow warning:** `public/vendor/log-viewer/` holds assets from an older package version (its
   `mix-manifest.json` hashes differ from `vendor/opcodesio/log-viewer/public/mix-manifest.json`, package v3.24.0).

### Decision
1. Make the gate null-safe in code (a guest must get 403, never 500).
2. After that was deployed, the page showed "Request failed with status code 403: This action is unauthorized." So
   the API requests still had no session. Production `.env` checked: only `APP_URL=http://app.tetra3d.com`; no
   `SANCTUM_STATEFUL_DOMAINS` / `SESSION_DOMAIN`, so by config the host should match. The exact reason the Referer
   check fails on the server was not found. Instead of depending on it, `log-viewer.api_middleware` now uses the
   normal `web` middleware group (session, cookies, CSRF). The API then gets the same login session as the page
   (whose `web` route already passes the gate). Rejected: `LOG_VIEWER_API_STATEFUL_DOMAINS` in `.env` — it still
   depends on the browser sending a Referer that matches, which is what fails.
   CSRF stays protected: `web` includes CSRF verification, and Log Viewer's axios sends `X-XSRF-TOKEN` from the
   `XSRF-TOKEN` cookie on POST/DELETE.

### Changes
1. `app/Providers/AuthServiceProvider.php` → `boot()` → `viewLogViewer` gate: `return $user->isAdmin();` →
   `return $user?->isAdmin() ?? false;` (with comment).
2. `config/log-viewer.php` → `api_middleware`: replaced
   `\Opcodes\LogViewer\Http\Middleware\EnsureFrontendRequestsAreStateful::class` with `'web'` (kept
   `AuthorizeLogViewer::class`), with comment.

### Not changed / follow-ups
- Server steps (from `/var/www/tetra3d`). Steps 1–2 are no longer needed for the fix after change 2, but they are
  still worth doing:
  1. `grep -E '^(APP_URL|SANCTUM_STATEFUL_DOMAINS|SESSION_DOMAIN)' .env` — `APP_URL` should be
     `https://app.tetra3d.com`; `SANCTUM_STATEFUL_DOMAINS` should be absent or contain `app.tetra3d.com`.
     Alternative: add `'api_stateful_domains' => ['app.tetra3d.com'],` to `config/log-viewer.php`.
  2. `sudo grep -ri referrer /etc/nginx/` — a `no-referrer` policy breaks the check; use
     `strict-origin-when-cross-origin` or `same-origin`.
  3. After pulling change 2: `php artisan config:clear` (or `config:cache` if the site uses a cached config) and
     `php artisan route:clear` (or `route:cache`) — the API middleware is read when routes are registered.
  4. `php artisan log-viewer:publish` to remove the "assets outdated" warning; commit the updated
     `public/vendor/log-viewer/` files so the next deploy doesn't restore the old ones.

### How to test
0. `php artisan tinker --execute="echo implode(', ', app('router')->getRoutes()->getByName('log-viewer.folders')->gatherMiddleware());"`
   → shows `web` and `AuthorizeLogViewer`, not `EnsureFrontendRequestsAreStateful`.
1. Log in as an admin, open https://app.tetra3d.com/log-viewer → file list shows `laravel.log` etc., no red error,
   no yellow warning.
2. Logged out, open https://app.tetra3d.com/log-viewer/api/folders → 403 (not 500), and no new
   `isAdmin() on null` entry in `storage/logs/laravel.log`.

---

## 2026-12-08 — Login sometimes shows "419 Page Expired", user is logged in after refresh (port of earlier fix)

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova (LuckyRyo)
**Status:** Local only (not committed, not deployed). Checked locally by sending requests through the HTTP kernel:
`GET /login` → 200 with `Cache-Control: no-store, private`; form `POST /login` with a stale token → 302 back to
`/login`; same POST with `Accept: application/json` → 419. PHP lint OK.

### Problem
On https://app.tetra3d.com/login, submitting the login form sometimes showed **419 Page Expired**. After refreshing
once or twice the user was logged in (taken to `/tour-360`). This only happened in a browser that still had a live
session from an earlier visit; never after an explicit logout, and never in a fresh browser.

This was already fixed once, by kent on 2026-06-11 in commit `18a30e2` ("upgrade medialibrarypro and create storage
folder cleaning"), with a write-up in `docs/login-419-fix.md`. That commit only exists on
`origin/feature/upgrade-laravel-2` and never reached `app` (or `master`/`dev`/`staging`), so the live site still has
the bug. This entry ports the fix to `app`.

### Root cause
The user was still logged in (`SESSION_LIFETIME=120`), but the browser showed a **stale cached copy** of the login
form (back button, history, restored tab). That copy carries a CSRF token from an old session, so the POST fails the
CSRF check → `Illuminate\Session\TokenMismatchException` → 419 page. A fresh GET of `/login` would never show the form
at all, because the `guest` middleware (`App\Http\Middleware\RedirectIfAuthenticated`) redirects logged-in users to
the dashboard — which is why refreshing "fixed" it.
- `App\Http\Controllers\Auth\LoginController::__construct()` set no cache headers on `showLoginForm`.
- `bootstrap/app.php` → `withExceptions` was empty, so a token mismatch always rendered the 419 error page.

### Decision
Port only the two code changes from `18a30e2`, not the whole commit (it also contains medialibrarypro / composer /
`auth.json` / temp-upload-cleanup changes that are unrelated).

One deliberate difference from `18a30e2`: the exception handler only redirects normal (HTML) requests. For AJAX/JSON
requests (`$request->expectsJson()`) it returns `null`, so Laravel still sends the real **419**. The original version
redirected every request, which would have turned an AJAX 419 into a 302/200 HTML response and broken the
"session has expired" alert in `resources/views/pages/tour.blade.php` (`xhr.status === 401 || xhr.status === 419`,
see entry "Company admins can save / delete sculptures in tour layouts", 2026-10-13).

Second difference — **the handler in `18a30e2` never worked**: it type-hinted
`Illuminate\Session\TokenMismatchException`, but in Laravel 12 `Illuminate\Foundation\Exceptions\Handler::render()`
calls `prepareException()` first, which turns it into `Symfony\...\HttpException(419)` (original kept as
`getPrevious()`) *before* render callbacks run, so that callback never matched and users still got the 419 page.
Verified locally: with the original handler a stale-token POST to `/login` still returned 419. The ported handler
type-hints `HttpException` and checks `$e->getPrevious() instanceof TokenMismatchException`.

Also added a small `session('status')` alert to the login view (the original doc noted the message was flashed but
not displayed).

### Changes
1. `app/Http/Controllers/Auth/LoginController.php` → `__construct()` → added
   `$this->middleware('cache.headers:no_store')->only('showLoginForm');` so `/login` is sent with
   `Cache-Control: no-store` and the browser always fetches a fresh form + CSRF token. (`cache.headers` alias is
   registered in `bootstrap/app.php`.)
2. `bootstrap/app.php` → `withExceptions` → render callback on `Symfony\Component\HttpKernel\Exception\HttpException`;
   when `getPrevious()` is a `Illuminate\Session\TokenMismatchException` and the request is not JSON, returns
   `redirect()->back()->withInput(except _token, password, password_confirmation)->with('status', 'Your session
   expired — please try again.')`. JSON/AJAX requests fall through to the default 419.
3. `resources/views/auth/login.blade.php` → added a dismissible `alert-info` box showing `session('status')`, below
   the existing `session('success')` alert.

### Not changed / follow-ups
- `docs/login-419-fix.md` from `18a30e2` was not copied; this entry replaces it on `app`.
- The redirect-back handler applies to **every** web form with an expired token (not just login): the user is sent
  back to the form with their input (minus passwords) and the "session expired" message, instead of the 419 page.
  If they are logged out, the `auth` middleware sends them to `/login` as usual.
- Users with the login page already cached in their browser may hit it once more; after that the page is no longer
  cached. Even then they now see the login page with the message (or go straight to `/tour-360`), not the 419 page.
- After deploy run `php artisan optimize:clear` (config/route/view caches) so the new handler and view are used.

### How to test
1. Open `/login` → in DevTools → Network, the response has `Cache-Control: no-store` (with `private`).
2. Log in, then press Back to the login page (or open `/login` from history) and submit the form again →
   expected: no 419 page; you land on `/tour-360` (already logged in).
3. Logged out: open `/login`, delete the session cookie (or wait > 120 min), submit → expected: back on `/login`
   with email filled in and the blue "Your session expired — please try again." message; logging in again works.
4. Tour editor (`/tours/{id}`): expire the session (log out in another tab), then save a sculpture → expected: the
   existing "session has expired" alert still appears (AJAX still gets 419).
5. Normal login in a fresh browser works as before.

---

## 2026-12-01 — HOTFIX: 500 Server Error on every page using layouts.redesign (e.g. /tours/13)

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova (LuckyRyo)
**Status:** Local only (compiled layout checked: no raw Blade left, PHP lint OK; helper output checked). Must be deployed
right away — production is broken until then.

### Problem
After deploying the entry below ("Surface editor JS cached by browsers…"), `https://app.tetra3d.com/tours/13` (and
every other page that extends `layouts.redesign`) returned **500 Server Error**.

### Root cause
That entry added a multi-line `@php … @endphp` block to `resources/views/layouts/redesign.blade.php`. The same layout
already uses inline `@php(...)` (line ~84, `@php($notifications = …)`). Blade's PHP-block regex matched from that inline
`@php(` all the way to the new `@endphp`, so the notifications HTML/Blade (`@foreach`, `@if`, `{{ }}`) between them was
written into the compiled view as raw PHP → error at render time. The previous check (only `php -l` on the compiled
file) did not catch it.

### Decision
No `@php` block in the layout. The import-map logic moved into a helper function; the layout only prints it. Rejected:
converting the inline `@php(...)` calls — that touches unrelated code.

### Changes
1. `app/Helpers/general.php` → new `editorImportMap(): array` (same logic as before: `three` entries + `canvas/*.js`
   modules with `?v=<filemtime>`). Already autoloaded via `composer.json` → `autoload.files`. The file's last lines were
   LF-only; they are now CRLF like the rest of the repo (no code change there).
2. `resources/views/layouts/redesign.blade.php` → import map: the `@php … @endphp` block removed; now
   `{!! json_encode(['imports' => editorImportMap()], …) !!}`, with a Blade comment warning not to add a PHP block here
   (the comment deliberately does not contain the directive names).

### Not changed / follow-ups
- Supersedes the import-map part of the entry below; the `editor.blade.php` `?v=` change from that entry stays.
- Lesson: when checking a Blade change, inspect the compiled output for leftover raw `@…` / `{{ }}`, not only `php -l`.

### How to test
1. Deploy both files, then `php artisan view:clear`.
2. Open `/tours/13`. Expected: the tour loads (no 500).
3. View source: the import map shows `three`, `three/addons/` and the three `…/canvas/*.js?v=<number>` entries.
4. Any page with a flash message (e.g. save a surface) still shows the toastr notification.

---

## 2026-12-01 — Surface editor JS cached by browsers after deploy (transparency fix not used)

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova (LuckyRyo)
**Status:** Local only (Blade views compiled and PHP-linted; not tested in a browser)

### Problem
After deploying the transparency fix (entry "2D surfaces: wall not transparent…" below), a 3'x3' artwork saved on
tour 13 / Layout 1 / spot p38015 (surface 865) still looked like it had a non-transparent rectangle around it in the tour.

### Root cause
Production serves `public/canvas/*.js` with no `Cache-Control` header (checked with `curl -I`: only `Last-Modified` /
`ETag`). The editor loads `canvas/canvas.js` as a module, which imports `./CanvasManager.js` → `./ArtSelection.js`,
`./CanvasApi.js` with plain URLs. Without `Cache-Control`, browsers cache heuristically (≈10% of the file's age); the old
`CanvasManager.js` was months old, so a browser could keep running the old `captureHotspot()` for days after the deploy
and save the grey overlay into `hotspot.png` again. Production does have the new file (checked: it contains the new
`captureHotspot()` code, Last-Modified 2026-12-01).

### Decision
Version the module URLs with the file's modification time. The modules import each other with relative URLs, so a
`?v=` on `canvas.js` alone does not reach `CanvasManager.js`; an import map remaps the resolved URLs. The layout already
has an import map (three.js) and older browsers accept only one, so the entries are added to that map instead of a
second one. Rejected: changing server cache headers (server config, outside the repo).

### Changes
1. `resources/views/layouts/redesign.blade.php` → the `<script type="importmap">`: built in PHP; keeps the `three` /
   `three/addons/` entries and adds `asset('canvas/X.js') → asset('canvas/X.js')?v=<filemtime>` for
   `CanvasManager.js`, `ArtSelection.js`, `CanvasApi.js` (skipped if a file is missing).
2. `resources/views/pages/editor.blade.php` → `canvas.js` script tag: `?v=<filemtime>`.

### Not changed / follow-ups
- Surfaces saved with the old JS keep the grey overlay in their `hotspot.png` until they are opened in the editor and
  saved again (after this deploy).
- If `APP_URL`/`ASSET_URL` does not match the URL the browser uses (e.g. http vs https), the import-map keys do not match
  and the modules load unversioned as before (no breakage, just no cache-busting).
- Other `public/canvas` files (`artwork_assignment.js`, `crop_*.js`, `maineditor.js`) are not versioned; the editor
  page does not load them.

### How to test
1. Deploy both views, then `php artisan view:clear`.
2. Open `/surfaces/865?spot_id=68&layout_id=355`, view source: the import map lists
   `.../canvas/CanvasManager.js?v=<number>`; DevTools → Network shows `CanvasManager.js?v=<number>` loaded.
3. Place the 3'x3' artwork, save. In the tour only the artwork is drawn on the wall, no lighter rectangle. Opening the
   state's `hotspot.png` directly shows a transparent (checkerboard) background around the artwork.

---

## 2026-12-01 — Editor: artwork count badge shows on an empty wall; emptied version deleted on save

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova (LuckyRyo)
**Status:** Local only (PHP syntax checked; not tested on the server)

### Problem
After deploying the entry below, in the surface editor for tour 13 / Layout 1 / spot p38015
(`/surfaces/865?spot_id=68&layout_id=355`) the wall is empty, but the sidebar shows a "1" badge on "Kent 1x1".

### Root cause
1. `app/Models/Layout.php` → `getArtworkCounts()` (used for `layoutArtworkCounts` in
   `SurfaceStateController::show()`, shown by `CanvasManager.js` → `updateArtworkBadges()`) counted the artworks of
   **every** surface version in the layout, active or not. An artwork that is only in an old, inactive version of a wall
   was counted, although nothing shows it.
2. `app/Http/Controllers/SurfaceStateController.php` → `update()`: when a surface has more than one version, the
   cleanup deletes all versions with no artworks — including the version just saved. Emptying a wall therefore deleted
   the active version and left the surface with no active version, only the older versions with art (which still counted
   in the badge, see 1). Pre-existing, but hit much more now that emptying a wall works (entry below).

### Decision
The badge stays a **layout-wide** count (how many times the artwork is on walls in this layout), as designed — but
only the active version of each surface counts, i.e. what the tour shows. A "1" on an empty wall is still correct if the
artwork hangs on another wall of the same layout.

### Changes
1. `app/Models/Layout.php` → `getArtworkCounts()`: only `active = 1` surface states.
2. `app/Http/Controllers/SurfaceStateController.php` → `update()` → empty-version cleanup: excludes the saved state
   (`where('surface_states.id', '!=', $state->id)`), so an emptied version stays and stays active.

### Not changed / follow-ups
- Surfaces emptied between the previous deploy and this one may have **no active version** in their layout. The tour
  shows them empty (correct). To make one active again, open the surface's versions list and select a version, or empty
  and save the wall again. Find them with:
  ```sql
  SELECT surface_id, layout_id, COUNT(*) versions
  FROM surface_states GROUP BY surface_id, layout_id HAVING SUM(active) = 0;
  ```
- While editing an inactive version, its artworks are not in the starting badge counts (they are added when you drop
  artworks, as before).

### How to test
1. Deploy both files (no migration, no cache clear needed).
2. Open `/surfaces/865?spot_id=68&layout_id=355`. Expected: Kent 1x1 has no badge unless it is on another wall of
   Layout 1 (check that wall in the tour).
3. On a surface with 2+ versions: open the active one, remove all artworks, save. Expected: the wall is empty in the tour,
   the versions list still has that (empty) version marked active, and reopening the editor shows the empty wall.

---

## 2026-12-01 — 2D surfaces: wall not transparent after saving artwork; emptied wall still shows old artwork

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova (LuckyRyo), after client feedback
**Status:** Local only (PHP/JS syntax checked; not tested in a browser; not deployed)

### Problem
Client report on tour 13 "56 Crosby-2026", Layout 1, spot p38015
(`/tours/13?spot_id=68&layout_id=355&hlookat=147&vlookat=-16`):
1. After saving artwork to a 2D surface, the surface in the tour is no longer transparent — the whole wall area gets a
   pale grey/greenish tint around the artwork.
2. Removing all artwork from a surface and saving still shows the old artwork in the tour; you cannot get an empty wall.

### Root cause
1. The image shown on the wall in the tour is the state's `hotspot` media, a PNG captured from the editor canvas in
   `public/canvas/CanvasManager.js` → `exportArtAssignments()` → `captureHotspot()`. It only hid the bounding box and the
   background image. `addWallColorOverlay()` (added 2025-09-23, commit `a4bf0ef`; colour changed in `c56819b`) puts a
   full-canvas `rgba(245,245,245,0.3)` rect on the canvas, and the "area" polygon (`rgba(0,255,0,0.1)` + green stroke)
   and any visible guide lines / labels are also canvas objects. All of them were baked into `hotspot.png`.
2. `app/Http/Controllers/SurfaceStateController.php` → `update()` only writes the `thumbnail` / `hotspot` media when
   there are artworks. With no artworks it left the previous `hotspot.png` in place, and `Surface::getStateThumbnail()`
   kept returning it, so the tour showed the old artworks.

### Decision
- Hide every non-artwork canvas object during the capture, instead of listing objects one by one, so future overlays
  cannot leak into the PNG again. Artworks are `type === 'image'` objects, the same rule `removeAllArtwork()` uses.
- An empty version is treated as an empty wall (same as no version): `''` in shared tours, the existing
  `images/defaults/no-artwork.png` ("Place Art", near-transparent) in the normal tour. The check uses the artworks,
  not the media, so versions emptied before this fix display correctly without a data fix. Clicking still works because
  the click area is the separate `surface_{id}_click` polygon hotspot (`SpotXmlGenerator::addSurfaceClick()`).

### Changes
1. `public/canvas/CanvasManager.js` → `exportArtAssignments()` → `captureHotspot()`: hides all non-`image` objects and
   the background image, captures, then restores visibility and the background's original opacity (before it was
   restored to `100` instead of the original value) and re-renders.
2. `app/Http/Controllers/SurfaceStateController.php` → `update()`: when there are no assigned artworks, clears the
   state's `thumbnail` and `hotspot` media collections (thumbnail falls back to the surface background).
3. `app/Models/Surface.php` → `getStateThumbnail()`: a state with no artworks (`! $state->artworks()->exists()`) is
   handled like no state (one extra small query per surface on the tour page).

### Not changed / follow-ups
- Hotspot PNGs saved before this fix still contain the grey overlay. They are fixed by opening the surface in the
  editor and saving again (e.g. surfaces on tour 13 / layout 355). No automatic regeneration — the PNG is built in the
  browser.
- `update()` still deletes all empty versions of the surface/layout when there is more than one version (query-builder
  delete with a join), which can delete the version just saved. The wall then shows empty, which is what the user
  wanted, but that delete skips model events (comments, likes, media of those versions are left behind). Pre-existing.
- `public/canvas/artwork_assignment.js` has an old copy of the same capture code but is not loaded by any view; not
  changed.

### How to test
1. Deploy the files (no migration). Hard-refresh the editor page (or bump the cache) so the new `CanvasManager.js` loads.
2. Open tour 13, layout 355, spot 68 → click a surface → place an artwork → Save. Expected: in the tour only the artwork
   is drawn; the rest of the wall shows the panorama with no grey/green tint.
3. Open the same surface → remove all artworks → Save. Expected: the wall shows no artwork in the tour (only the faint
   "Place Art" placeholder in the normal tour, nothing in a shared tour), and the surface is still clickable.
4. Versions page (`/tours/13/surfaces?layout_id=355`): the emptied version's thumbnail is the plain wall background.

---

## 2026-11-11 — Collector sync reports what changed (new / updated with changes / no changes)

**Type:** Feature
**Made by:** Claude (AI), requested by Nova (LuckyRyo), after client feedback from Tishman Speyer
**Status:** Local only. Tested against a scratch copy of `tetra_test.sql` with live Collector Systems API calls; the
Collector Tools modal could not be tested locally (the paid `wire-elements/pro` package is not installed here); not deployed

### Problem
Client feedback after the Collector API 2.0 upgrade (entry below): "Is it possible when updating the artwork, it can also
tell what the change is?" Before this change, Backend → Companies → Tishman Speyer → ⋮ → **Collector Tools** only said
"Artwork synced successfully", and the collection report (`/backend/collector-sync-report`) only said
"Syncing Object X - n/39". Nobody could see whether an artwork was new, changed or untouched, or what changed.

### Root cause
`App\Services\CollectorApi::syncArtwork()` always overwrote every field and downloaded the image again, without looking
at the values already in Tetra3D.

### Decision
- Before saving, compare the Tetra3D values with Collector: **name, artist, type, collection, width, height and image**.
  Each artwork ends as `created`, `updated` (with a list like `Height: 70" → 78.75"`) or `unchanged`.
- The image is compared by Collector's main-image attachment ID, now stored in `artworks.data.collector_image_id`.
  Comparing files is not possible, because `resizeImage()` changes the stored file. Artworks synced before this change
  have no stored ID, so their first sync reports "Image: downloaded again (first sync since the Collector API upgrade)".
  After that they show "No changes".
- Unchanged artworks are **not saved** and their image is **not downloaded** again. A re-sync of a single unchanged
  artwork took 1.3 s in testing, against 8–12 s with the download and resize.
- The image is downloaded again when it changed **or the size changed**, because `resizeImage()` resizes the stored
  file and needs the original.
- `original_unit` / `original_value` are only rewritten when the size changed, so a unit someone set by hand in Tetra3D
  is kept when nothing changed.
- No permanent history table (not asked for). The report lives in `storage/logs/collector.log`, which the next
  collection sync replaces, and in the modal.

### Changes
1. `app/Services/CollectorApi.php`
   - New public properties `$lastSyncStatus` ('created' | 'updated' | 'unchanged') and `$lastSyncChanges` (list of
     texts).
   - `syncArtwork()`: dimensions → `Artwork::firstOrNew(company_id, collector_object_id)` → compare (`compareText()` for
     name / artist / type / collection, `compareInches()` for width / height, attachment ID for the image) → return
     early if nothing changed → download the image only if the image or size changed → save, with
     `data.collector_image_id` added → attach and resize the image only if it was downloaded.
   - Name, artist and type are compared with the raw DB values (`getRawOriginal()`), because
     `Artwork::getTypeAttribute()` shows an empty type as "Unknown". Otherwise "Tulip Bed" (no type in Collector)
     reported `Type: "Unknown" → (empty)` on every sync.
   - New `lastSyncSummary()`: "New artwork added" / "No changes (already up to date)" / "Updated: a; b; c".
   - `syncArtworksFromCollection()`: one report line per artwork, e.g.
     `[3/39] Object 2364753 (2022-RJS_05_) "Untitled (Days)": Updated: Height: 100" → 120"`. Errors now include the
     title. The last line is "Collection synced: X of Y artworks — N new, N updated, N unchanged, N skipped".
     The report file is now emptied (`File::put(..., '')`) instead of deleted. Deleting it while Monolog still had it
     open made the next write fail with `fileinode(): stat failed`. In a long-running queue worker, Laravel turns that
     warning into an exception, so a second collection sync in the same worker would fail. Found while testing two
     syncs in one process.
2. `app/Livewire/Modals/CollectorTools.php` → `getArtwork()`: the message is "New artwork added", "No changes, the
   artwork is already up to date" or "Artwork updated:" with a bullet list of the changes. Each change is escaped with
   `e()`, because the view prints `$output` unescaped.

### Not changed / follow-ups
- On the first collection sync after deploying, every artwork synced before reports the one-time "Image: downloaded
  again" line. Expected, not a real change.
- Only the fields Tetra3D uses are compared. Changes to other Collector fields (description, medium, location, ...) are
  not reported, because Tetra3D does not store them.
- Changes someone makes by hand in Tetra3D (e.g. renaming an artwork in Inventory) are overwritten by the next sync and
  reported as a change (`Name: "my name" → "Collector name"`). Same overwrite behaviour as before; now it is visible.
- If the client wants a permanent change history (e.g. a "last synced / changes" column in Inventory, or an emailed
  report), that is a separate feature.

### How to test
1. Deploy, then `php artisan view:clear` (no migration needed for this change).
2. Collector Tools (Tishman Speyer) → Object `2364364` → Sync. Expected: "New artwork added" (or the one-time
   "Image: downloaded again" if it was synced before).
3. Sync it again. Expected: "No changes, the artwork is already up to date", and it returns quickly.
4. In Inventory, rename that artwork, then sync object `2364364` again. Expected: "Artwork updated:" with
   `Name: "<your name>" → "Geometric Mirror H"`. The name is back.
5. Collection `71438` → Sync → report link. Expected: one line per artwork with "New artwork added", "Updated: ..." or
   "No changes". 2 errors (2364954, 2364956: no dimensions). The last line has the new / updated / unchanged / skipped
   counts.
6. Sync the collection again. Expected last line: "Collection synced: 37 of 39 artworks — 0 new, 0 updated,
   37 unchanged, 2 skipped". Much faster than the first run.

---

## 2026-11-11 — Collector Systems sync moved to Public API 2.0 (old API returns 404)

**Type:** Upgrade + Bug fix
**Made by:** Claude (AI), requested by Nova (LuckyRyo)
**Status:** Local only. Tested against a scratch copy of `tetra_test.sql` with live Collector Systems API calls (single
object, re-sync, an old 11184 artwork, full collection 71438 → 37 of 39, error cases); the Livewire UI was not clicked
through; not deployed

### Problem
Laurel (Tishman Speyer) asked to sync new artworks from the Collector Systems collection **"AC/Rob Art"**.
Backend → Companies → ⋮ → **Collector Tools** could no longer sync anything. The old API
`https://api.collectorsystems.com/{subscription_id}/objects/...` (set up in May 2024, ticket PP6M6N-93RYK) returns **404**
for every account. Collector Systems retired it and replaced it with **Public API 2.0**:
- Docs: https://apis.collectorsystems.com/swagger/index.html (spec: `/swagger/2.0/swagger.json`)
- Base URL: `https://apis.collectorsystems.com/public/v2/{AccountGUID}/...`
- Auth: header `Ocp-Apim-Subscription-Key: <key>`. The key is in Collector Systems → gear icon → Account Settings → **API** tab.
- AccountGUID: from the Collector web address `https://app.collectorsystems.com/Items/Index/{AccountGUID}?subscriptionId=...`.
  The old numeric subscription ID (168001 / 11184) is **not** accepted (401).
- OData (`$filter`, `$expand`, `$select`, `$top`, `$skip`). Responses use **PascalCase** field names (`ObjectId`, `Title`),
  not the camelCase shown in the swagger schemas.

Tishman Speyer's account GUID `99d5121f-3ae6-4864-9989-161be577bed6` covers both subscriptions 11184 (old Tishman
artworks) and 168001 ("AC/Rob Art" = collection **71438**, 39 objects).

### Root cause
1. `app/Services/CollectorApi.php` used the retired API: wrong host and paths, no API key, the old lowercase field names
   (`objectid`, `artistname`, `widthimperial`, ...) and `/objects/{id}/mainimage`.
2. Found while testing, and fixed too: since commit `5521ddd` (2025-07-01) `Artwork::$fillable` does not include
   `collector_object_id` or `artist`. `CollectorApi::syncArtwork()` used `Artwork::updateOrCreate()`, so both values were
   silently dropped. Synced artworks were saved without Collector ID or artist, and every re-sync made duplicates.
3. Found while testing, and fixed too: the `HasCompany` trait's `created` hook sets `company_id` to the **logged-in
   user's** company. When a super admin synced for another company, new artworks and collections could end up in the
   admin's company.
4. `SyncArtworksJob` serialized the whole `CollectorApi` object plus the raw API response into the queue.

### Decision
- Use the API 2.0 **`Art`** endpoint, not `Objects`: only `Art` can expand `Artist` (on these records `ArtistMaker` is
  empty). One call per page returns everything: `Art?$filter=CollectionId eq {id}&$expand=Artist,MainDimension,ObjectType,Collection,MainImageAttachment`.
- One API key for the app in `.env` (`COLLECTOR_API_KEY`), because one key covers the whole Collector account. The
  **AccountGUID is per company**, in the new column `companies.collector_account_guid`.
- Keep `collector_subscription_id` (reference only). Not reused for the GUID: in the DB dump it is `bigint`.
- Only **Tishman Speyer** gets the GUID (decided by Nova). Ford Foundation and Nova Concepts also had subscription 11184
  but stay without a GUID, so Collector Tools is hidden for them (`Company::hasCollector()` now checks the GUID).
- Match artworks on **company_id + collector_object_id** (was collector_object_id only), so companies sharing a Collector
  account never move each other's artworks. Old object IDs still work in API 2.0 (e.g. 379399, 379565), so artworks
  synced before are updated in place, not duplicated.
- Image: download the **original** when it is JPEG/PNG/GIF/WebP and ≤ 50 MB, else Collector's `size=iphone` rendition
  (~1440px JPEG). Needed because object 2364822 ("Day and Night") has a 181 MB TIFF original (over the 100 MB media limit,
  and not viewable in a browser). Collector's renditions are JPEG even though it sends `Content-Type: image/tiff`, so the
  file extension is taken from the bytes (`getimagesizefromstring`). Other sizes are small: `detail` is 200px,
  `detailxlarge` 500px.
- The image is downloaded **before** the artwork is saved, so a failed download never leaves an artwork without an image.
- Artworks with width or height 0 or missing are **skipped** and logged (as the old code did when the dimensions were
  missing). Saving them would break scale and placement.

### Changes
1. `app/Services/CollectorApi.php`: rewritten for API 2.0.
   - `__construct()`: base URL from `config('services.collector.url')` + `/public/v2/{collector_account_guid}`. The key
     comes from `config('services.collector.key')`. Clear error when the GUID or key is missing.
   - `getObjectById()` → `GET Art({id})?$expand=...`. `getCollectionById()` → `GET Collections({id})`.
     `getCollectionObjects()` → pages through `GET Art?$filter=CollectionId eq {id}` (100 per page).
   - `syncCollection()` checks the collection exists, then dispatches `SyncArtworksJob` with IDs only.
   - `syncArtworksFromCollection(int $collection_id, string $collection_name)`: logs progress and errors to
     `storage/logs/collector.log`, and ends with "synced X of Y".
   - `syncArtwork()`: dimensions → download image → `ArtworkCollection` (by company + `Collection.CollectionName`) →
     `Artwork::firstOrNew(company_id, collector_object_id)` with every field set explicitly (name = `Title`,
     artist = `Artist.ArtistName`, type = `ObjectType.ObjectTypeName`, `data.width_inch` / `data.height_inch` merged into
     the existing data, `original_unit` = inch, `original_value` = {height, width, unit: inch}) → `addMediaFromString()`
     → `resizeImage()` (unchanged).
   - New private helpers: `downloadMainImage()`, `getDimensions()` (`MainDimension.WidthImperial/HeightImperial`),
     `forceCompany()` (undoes the HasCompany hook), `request()` (key header, 60s timeout, 2 retries on connection errors
     only), `ensureSuccessful()` (readable messages for 401/403/500; logs URL, status and body to laravel.log).
2. `app/Jobs/SyncArtworksJob.php`: constructor is now `(Company $company, int $collectionId, string $collectionName)`.
   `handle()` builds a new `CollectorApi`. `$tries = 1`. The old `fail()` (never called by Laravel) is now `failed()`.
3. `app/Livewire/Modals/CollectorTools.php`: `sync()` checks `accessCollector` (the modal could be opened by
   dispatching the event). `new CollectorApi()` is moved inside the try blocks. Error messages are escaped with `e()`,
   because the view prints `$output` unescaped.
4. `database/migrations/2026_11_11_000000_add_collector_account_guid_to_companies_table.php`: new nullable
   `companies.collector_account_guid` varchar(36), after `collector_subscription_id`.
5. `app/Models/Company.php`: `collector_account_guid` added to `$fillable`. `hasCollector()` returns true only when the
   GUID is set.
6. `app/Http/Controllers/Backend/CompanyController.php`: `store()` and `update()` also save `collector_account_guid`.
7. `app/Helpers/ValidationRules.php` → `storeCompany()` (also used by `updateCompany()`): `collector_account_guid` =>
   `nullable|uuid`.
8. `resources/views/backend/company/form.blade.php`: new field "Collector Account GUID".
9. `config/services.php`: new `collector` entry (`url` = `COLLECTOR_API_URL`, default `https://apis.collectorsystems.com`;
   `key` = `COLLECTOR_API_KEY`).
10. `.env.example`: added `COLLECTOR_API_URL` and `COLLECTOR_API_KEY` (empty). The real key is only in the server `.env`;
    never commit it.

### Not changed / follow-ups
- **Deploy steps** (server):
  1. Add to `.env`: `COLLECTOR_API_URL=https://apis.collectorsystems.com` and `COLLECTOR_API_KEY=<Primary key from Collector → Account Settings → API>`
  2. `php artisan migrate --force` (adds `companies.collector_account_guid`)
  3. `php artisan config:clear` (or `config:cache`) and `php artisan view:clear`
  4. Set the GUID for Tishman Speyer only: Backend → Companies → Tishman Speyer → Edit → "Collector Account GUID" =
     `99d5121f-3ae6-4864-9989-161be577bed6`. Or with SQL, after checking that the name matches exactly one row (not
     "Tishman Speyer - One Canal Park"):
     `UPDATE companies SET collector_account_guid = '99d5121f-3ae6-4864-9989-161be577bed6' WHERE name = 'Tishman Speyer';`
  5. If the server uses a real queue (not `QUEUE_CONNECTION=sync`), restart the workers (`php artisan queue:restart`),
     because the job's constructor changed. Any old `SyncArtworksJob` still waiting in the queue will fail.
- **Two "AC/Rob Art" artworks are skipped** because they have 0×0 dimensions in Collector: 2364954 "Chandelier" and
  2364956 "51st and 7th" (both Installations). Either the client adds dimensions in Collector and we re-sync, or they are
  added by hand in Tetra3D.
- 2364953 "Japanese Print" has no artist in Collector (`ArtistId` null), so it syncs with an empty artist.
- Before this fix, artworks synced after 2025-07-01 may exist **without** `collector_object_id` / `artist`, and may be
  duplicated. Not cleaned up. Check with
  `SELECT company_id, name, COUNT(*) FROM artworks WHERE collector_object_id IS NULL GROUP BY company_id, name HAVING COUNT(*) > 1;`
- `Artwork::resizeImage()` (unchanged) resizes the image to `scale × height_inch` px, which **upscales** small images a
  lot (e.g. a 650×603 original becomes 10951×10159 for a 78.75" tall work). Existing behaviour, not changed here, but it
  makes syncing slow and uses a lot of disk and memory.
- Sub-collections are not included (filter is `CollectionId eq {id}`). "AC/Rob Art" has none.
- Ford Foundation / Nova Concepts (subscription 11184) have no GUID now, so Collector Tools is hidden for them. Add the
  GUID to them later if they need the sync.
- `accessCollector` in `app/Policies/CompanyPolicy.php` still returns nothing when the company has a GUID, so only super
  admins (via `Gate::after`) can use Collector Tools. Unchanged.
- The Collector API key was shared in chat and screenshots. Consider regenerating it in Collector (then update `.env`).
  You can use the Secondary key in the meantime so the sync keeps working.
- The API is sometimes slow (some test requests timed out after 30s). Requests use a 60s timeout (300s for images)
  and retry twice on connection errors.

### How to test
1. Do the deploy steps above.
2. Backend → Companies: the ⋮ menu of **Tishman Speyer** shows **Collector Tools**. Ford Foundation / Nova Concepts do not.
3. Collector Tools → Sync By **Object** → `2364364` → Sync. Expected: "Artwork synced successfully", card shows
   "Geometric Mirror H", artist "Hein, Jeppe b. 1974", type Sculpture, collection "AC/Rob Art", image visible.
4. Sync the same object again. Expected: still one artwork (same ID), still one image.
5. Sync By **Collection** → `71438` → Sync → open the report link (`/backend/collector-sync-report`). Expected: 39 objects
   processed, "Collection synced: 37 of 39 artworks". Errors only for 2364954 and 2364956 (no dimensions).
   2364822 "Day and Night" syncs with a ~1440px JPEG.
6. Inventory (as Tishman Speyer): collection "AC/Rob Art" shows 37 artworks with size in inches and image, and an
   artist on all except "Japanese Print".
7. Error cases: object `1` → "No artwork found in Collector Systems with Object ID 1". Wrong GUID → "...Account GUID is
   wrong". Missing key → "Collector Systems API key is missing...".

---

## 2026-10-19 — Krpano Tools button in Backend → Tours → Spots does nothing

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova
**Status:** Code changed locally — not yet deployed / not tested on app.tetra3d.com

### Problem
`/backend/tours/2/spots` → ⋮ menu on a spot → **Krpano Tools**: nothing happens (no modal, no error shown).

### Root cause
The menu item (`resources/views/backend/spot/index.blade.php`) runs
`Livewire.dispatch('modal.open', {component: 'modals.krpano-tools', arguments: {spot: <id>}})`.
`modal.open` is the Wire Elements Pro event; it is handled only by the `modal-pro` Livewire component.
In `resources/views/layouts/backend.blade.php` that component was commented out (`{{-- @livewire('modal-pro') --}}`),
so the event was dispatched with no listener and silently ignored. `App\Livewire\Modals\KrpanoTools` (a WEP `Modal`)
and its view were never loaded. The front-end layout `layouts/redesign.blade.php` does include `@livewire('modal-pro')`,
which is why WEP modals work there.

### Decision
Re-enable `@livewire('modal-pro')` in the backend layout, placed before `@livewireScripts` and guarded with
`class_exists(WireElements\Pro\Components\Modal\Modal::class)` — same pattern as `layouts/redesign.blade.php`.
Rejected: rewriting the menu item to use the old `<livewire:modals.base-modal />` (`showModal`) flow, because
`KrpanoTools` extends the WEP `Modal` class and its view uses `<x-wire-elements-pro::bootstrap.modal>`.

### Changes
1. `resources/views/layouts/backend.blade.php` → bottom scripts → replaced the commented-out
   `{{-- @livewire('modal-pro') --}}` (after `@livewireScripts`) with a guarded `@livewire('modal-pro')` before `@livewireScripts`.

### Not changed / follow-ups
- `public/js/modals.js` (old base-modal flow) still calls `Livewire.emit('resetModal')`, which does not exist in Livewire 3
  (should be `Livewire.dispatch`). Not touched; it only affects the legacy `base-modal`.
- "Make Panos" inside the modal still depends on the krpano binary (`config('krpano.path')`) and Pusher/Echo for live output —
  not tested here.
- `slide-over-pro` stays disabled in the backend (nothing in the backend uses it).

### How to test
1. Deploy, then `php artisan view:clear`.
2. Log in as super admin → Backend → Tours → a tour → Spots → ⋮ on a spot → **Krpano Tools**.
3. Expected: "Krpano Tools" modal opens with a **Make Panos** button; **Close** closes it.
4. Browser console shows no errors on click. Other backend pages (Tours, Projects) still load normally.

---

## 2026-10-13 — Company admins can save / delete sculptures in tour layouts

**Type:** Bug fix (permissions)
**Made by:** Claude (AI), requested by Nova
**Status:** Code changed locally — PHP syntax-checked; not yet deployed / not tested on app.tetra3d.com

### Problem
Live (app.tetra3d.com): company admins (reported by Kris Nuzzi, Ford Foundation; reproduced by Nova with Lisa Kim's
account) cannot save or delete sculptures in a tour. E.g. `/tours/2?layout_id=390` → place/move a sculpture → save →
alert "The sculpture could not be saved: your account is not allowed to change sculptures." Super admin works.
Employees not tested yet.

### Root cause
`routes/web.php` → group `sculpture-placements` (`sculpture_save`, `sculpture_delete`) uses middleware
`can:perform-admin-actions`, and that gate (`AuthServiceProvider`) is **super admin only** → 403 for everyone else.
This was noted as an open decision in the 2026-10-09 "sculpture placement routes" entry (the routes had moved from
`routes/api.php`, where they were also 401 for everybody). The Sculpture List button in the tour is shown to all
logged-in users, so company users can place a sculpture but never save it.

### Decision
- New gate `place-sculptures` instead of loosening `perform-admin-actions` (that gate is also used for the tracker and
  other super-admin-only things in the tour page).
- Allowed: **super admins** (any layout) and **company admins** for layouts whose project belongs to **their own
  company**. Other companies' layouts → 403.
- **Employees: still not allowed** — waiting for Nova's decision (they also see the Sculpture List button and get the
  "not allowed" alert).
- The layout check is done in the controller (route middleware cannot see the layout id in the POST body).

### Changes
1. `app/Providers/AuthServiceProvider.php` → `boot()` → new gate `place-sculptures(User, ?Layout)`: super admin true;
   non-company-admin false; company admin true without a layout (route check), with a layout only if
   `projects.company_id` of `layout.project_id` = `user.company_id` (queried `withoutGlobalScope('forCurrentCompany')`).
   Added `use App\Models\Layout;`.
2. `routes/web.php` → sculpture placement routes split in two groups (same URLs and route names):
   `save` + `delete` → `can:place-sculptures`; `load` + `canvas-image` stay `can:perform-admin-actions`.
3. `app/Http/Controllers/SculptureController.php`
   - `save()` → loads the layout first and calls `Gate::authorize('place-sculptures', $layout)` (403 if not allowed),
     before reading/creating sculpture rows.
   - `delete()` → same check **before** deleting (previously the layout was only loaded after deleting, for the activity log).
   - Added `use Illuminate\Support\Facades\Gate;`.

### Not changed / follow-ups
- Employees: decide whether they may place sculptures (e.g. on layouts of projects they are assigned to — artworks
  have no extra permission check). If yes, extend the `place-sculptures` gate.
- Company admins can place any sculpture shown in the Sculpture List; the list itself was not changed.
- `tour.blade.php` not changed (its 403 alert is what users saw; still used for real 403s).
- After deploying: `php artisan route:clear` (or `route:cache`) and `php artisan optimize:clear`.

### How to test
1. Deploy, clear caches. Log in as a company admin (e.g. Ford Foundation) → open a layout of an own-company project
   (e.g. `/tours/2?layout_id=390`) → add a sculpture, move it, save → no alert. Go to another spot / reload → it is still there.
2. Same user → delete the sculpture → reload → gone (tidy test sculptures off client layouts afterwards).
3. Company admin posting to `sculpture-placements/save` with a layout of another company → 403.
4. Employee → save shows "not allowed" (unchanged, by design for now).
5. Super admin → save / delete work as before.

---

## 2026-10-09 — Tour editor: new sculptures dropped at a size-aware distance (gizmo visible)

**Type:** Improvement
**Made by:** Claude (AI), requested by Nova
**Status:** Code changed locally — JS syntax-checked; not yet tested in a browser / not deployed

### Problem
Clicking a sculpture in the Sculpture List always dropped it **1 m in front of the camera** (`findAddModelPosition()` returned
the camera's unit direction × 200). Large sculptures then filled the whole screen and you had to zoom out to find the gizmo.

### Decision
Keep dropping it in the direction you are looking, but choose the distance so the whole sculpture fits in the view,
and never behind a wall.

### Changes
**`resources/views/pages/tour.blade.php`**
1. `findAddModelPosition(maxDimension)` — horizontal direction you are looking at (same `-direction` convention as before);
   distance = `size*1.2 / (2*tan(fov/2)) + size/2` using krpano `view.fov` and the sculpture's largest dimension
   (min 0.5 m), clamped to **1.5 m – 15 m**, and shortened to stay in front of the first wall. Returns `{x, z}` in scene
   units (200 = 1 m) — callers no longer multiply by `offsetScale`.
2. New `distanceToWall(direction)` — raycast from the viewer against the (invisible) 3D space model `model`; `null` if no model.
3. `add_model()` — computes the drop position **after** the GLB is loaded, from its bounding box × `sculptureScaleFor(imageId)`
   (so the resize factor from the sculpture page is included), and passes it to `addTemp()`.
4. `addTemp(object, url, spherical_position)` — uses the given position so the invisible interaction model sits exactly on the
   sculpture (falls back to computing one if not given).

### Not changed / follow-ups
- Height is unchanged (`offset_y`, as before). Rotation unchanged (`rz: -180`).
- Loading saved sculptures (`load_model`) is unchanged — only newly added ones.
- If the space model has furniture/low walls at camera height, the wall check may place the sculpture closer (min 0.5 m).

### How to test
1. Open a layout, Sculpture List → click a large sculpture → it appears fully in view in front of you, gizmo/label reachable without zooming.
2. Click a small sculpture → appears ~1.5 m away (not tiny far away).
3. Face a nearby wall and add a big sculpture → it stays in front of the wall, not behind it.
4. Drag / rotate / save the new sculpture → move to another spot → it is where you saved it.

---

## 2026-10-09 — Company admins can upload / edit sculptures from Inventory (backend stays super-admin only)

**Type:** Feature (permissions)
**Made by:** Claude (AI), requested by Nova
**Status:** Code changed locally — PHP/JS syntax-checked; not yet tested in a browser / not deployed

### Problem
Only super admins could add sculptures (backend `/backend/sculptures`, `SculptureModelPolicy` = super admin only).
Company admins need to upload and edit their company's sculptures — but from the **Inventory** page, not the backend.
Sculptures were not shown on the Inventory page at all.

### Decision
- New front-end section **Inventory → Sculptures** (`/inventory/sculptures`): list, add, edit, delete.
- Who: **company admins** (own company only) and super admins (all companies). Employees: no access.
- Backend sculpture pages unchanged: still super-admin only (policy not touched, so the backend sidebar item stays hidden for company admins).
- Re-use the existing sculpture form (3D preview, auto size, resize) instead of a copy, rendered with the front-end layout.
- Company admins cannot choose the company; collections are limited to their company.

### Changes
1. **`app/Providers/AuthServiceProvider.php`** — new gate `manage-inventory-sculptures` = `isSuperAdmin() || isCompanyAdmin()`.
2. **`routes/web.php`** — in the `auth` group: `inventory/sculptures` group with `can:manage-inventory-sculptures`, names
   `inventory.sculptures.index|create|store|edit|update|destroy` → `InventorySculptureController`.
3. **`app/Http/Controllers/InventorySculptureController.php`** (new)
   - `index` (optional `collection_id` filter), `create`, `store`, `edit`, `update`, `destroy`.
   - Company admin: `company_id` is always `user()->company_id`; super admin: `company_id` from the form (required).
   - `ensureCollectionBelongsToCompany()` — collection must belong to that company (validation error otherwise).
   - `ensureCanManage()` — 403 if a company admin opens another company's sculpture (HasCompany global scope already hides them; double check).
   - Validation: `ValidationRules::storeSculpture()` / `updateSculpture()` + `artwork_collection_id` required.
   - Redirects back to `inventory.sculptures.index` with a success message.
4. **`resources/views/inventory/sculptures/index.blade.php`** (new) — table: thumbnail, (company for super admin), collection,
   name, artist, type, size L x W x H m (+ "% of model" if resized), edit / delete (with confirm). Collection filter, "Add Sculpture", back to Inventory.
5. **`resources/views/backend/sculpture/form.blade.php`** (shared)
   - `@extends($layout ?? 'layouts.backend')`; optional `$backUrl` (back button + page padding).
   - `$lockCompany`: shows the company as read-only text instead of the select; collection select lists that company's collections.
   - Front-end layout: adds `@mediaLibraryStyles` (missing from `layouts.redesign`) and skips the duplicate three.js import map
     (already in `layouts.redesign`).
   - JS: company-select listeners are skipped when there is no company select.
   - Backend behaviour unchanged (no `$layout` / `$lockCompany` passed).
6. **`resources/views/inventory/index.blade.php`** — "Sculptures" button in the toolbar (next to "+ Artwork"), shown with `@can('manage-inventory-sculptures')`.

### Not changed / follow-ups
- **Placing sculptures in tours** (`sculpture_save` / `sculpture_delete`, gate `perform-admin-actions`) is still **super admin only**.
  Company admins can upload sculptures but cannot save their placement in a layout yet — waiting for Nova's decision.
- Pre-existing: `HasCompany::booted()` sets `company_id` to the *logged-in user's* company on `created`. When a super admin
  creates a sculpture for another company (backend or inventory), it ends up in the super admin's own company. Not changed.
- Company admins can also **delete** their sculptures (deleting removes them from every layout where they are placed).
- Backend `SculptureController::update()` returns a view instead of a redirect (pre-existing).

### How to test
1. Log in as a **company admin** → Inventory → "Sculptures" button → list shows only own company's sculptures.
2. Add Sculpture → company is fixed, collections are own company's → upload GLB/thumbnail/interaction → preview + size work → Create → back on the list.
3. Edit it (change size/name) → Update → list shows new values. Delete → gone.
4. Company admin opens `/backend/sculptures` → still not allowed; backend sidebar has no Sculptures item.
5. Company admin opens `/inventory/sculptures/{id of another company}/edit` → 404/403.
6. **Employee** → no Sculptures button; `/inventory/sculptures` → 403.
7. **Super admin** → Inventory → Sculptures shows all companies with a Company column; backend sculpture pages still work as before.

---

## 2026-10-09 — Backend sculpture page: sculpture size can be changed (proportional resize)

**Type:** Feature
**Made by:** Claude (AI), requested by Nova
**Status:** Code changed locally — PHP/JS syntax-checked; not yet tested in a browser / not deployed

### Problem
On `/backend/sculptures/create` (and edit) the Length / Width / Height fields were read-only and always equal to the size
of the GLB file. There was no way to make a sculpture bigger or smaller than the exported model.

### Decision
- **Uniform (proportional) resize only** — changing one value updates the other two, so the sculpture is never stretched.
- Store a size factor `data.scale` (1 = model as exported) plus the measured model size
  (`data.original_length/width/height`). `data.length/width/height` keep holding the **displayed / real size in metres**
  (already used for the sculpture list "L x W x H meter" in the tour).
- The tour multiplies its fixed sculpture scale (200) by `data.scale`, so placed sculptures appear at the new size.
- Allowed factor: 0.01–100 (1%–10000%).

### Changes
1. **`resources/views/backend/sculpture/form.blade.php`**
   - Length / Width / Height are editable number inputs (`step="any"`, `min="0.01"`), labelled "(m)".
   - New hidden inputs `data[scale]`, `data[original_length]`, `data[original_width]`, `data[original_height]`.
   - New "Reset to model size" button and an info line ("Resized to 150% of the original model (…)").
   - JS: `GLTFLoad(url, initialScale)` measures the model at scale 1 → `originalSize`, then `applyScale()` scales the preview,
     fills all fields and hidden inputs, and re-frames the camera. Typing in a size field → `onSizeFieldInput()` computes the
     factor from that field and updates the others. `getSize()` no longer writes to the fields.
   - New upload starts at scale 1; editing an existing sculpture starts at its saved `data.scale` (old sculptures → 1).
2. **`app/Helpers/ValidationRules.php`** — `storeSculpture()` (and so `updateSculpture()`): `data.length/width/height`
   `nullable|numeric|gt:0`, `data.scale` `nullable|numeric|between:0.01,100`, `data.original_*` `nullable|numeric`.
   (Controller already saves the whole `data` array via `$request->only([... 'data' ...])` — no controller change.)
3. **`resources/views/pages/tour.blade.php`**
   - `sculptureUrls[id]` now includes `scale` (from `data.scale`, default 1).
   - New `sculptureScaleFor(imageId)` = `sculptureScale * scale`; used in `add_model()`, `load_model()`, and for the invisible
     interaction model in `loadTemp()` / `addTemp()` (addTemp used `tourScale`, same value 200) so click/drag area matches.

### Not changed / follow-ups
- Changing a sculpture's size also changes it in **every layout** where it is already placed (positions stay the same).
- Assumes GLB units are metres (glTF standard). A model exported in cm/mm will show 100×/1000× too big — fix with the size fields.
- No non-uniform (stretch) resize.

### How to test
1. Create a sculpture with a GLB → fields fill with the model size, info says "Original model size".
2. Change Height to double → Length and Width double, preview grows, info "Resized to 200%". Save.
3. Edit it again → preview opens at the saved size; "Reset to model size" returns to 100%.
4. In a tour/layout, add the sculpture → it appears at the new size; click/drag/save still work on it.
5. Existing sculptures (created before this change) → open edit → shown at 100%, unchanged in tours.
6. Try 0 or a negative value → not accepted.

---

## 2026-10-09 — Tour editor: placed sculptures disappear after moving to another spot

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova
**Status:** Code changed locally — PHP/JS syntax-checked; not yet tested in a browser / not deployed

### Problem
In a layout, a sculpture (e.g. "sculpture 01", 3ds max) is placed in the 360 view and saved with the save button.
After clicking a navigation hotspot to move to another spot, the sculpture is gone (and it is also gone after a reload).

### Root cause
The sculpture was **never saved**:
1. The tour page (`resources/views/pages/tour.blade.php`) posts to `route('sculpture_save')` / `route('sculpture_delete')`,
   which were defined in **`routes/api.php`** with `auth:sanctum`.
2. Since the Laravel 12 upgrade, routes are registered in `bootstrap/app.php`; the old `app/Http/Kernel.php` (which
   defined the `api` group) is no longer used, and `statefulApi()` is not enabled. So `/api/*` requests get **no session**,
   `auth:sanctum` cannot see the browser login, and every save/delete returned **401 Unauthenticated**.
3. The `$.ajax` `success` / `error` callbacks were empty, and the save button set `userData.changed = false` *before*
   the request — so nothing told the user the save failed.
4. Moving to another spot is a full page load (`NavigateTo` in `public/krpano/action.xml` → `tours.show?spot_id=…&layout_id=…`),
   which loads sculptures from the `sculptures` table for the layout — empty, so nothing is drawn.
(The save/load position maths — `position + spot offset` on save, `position − spot offset` on load — is consistent; not the cause.)

### Decision
Move these routes into the authenticated **web** route group (session + CSRF), keep the **same route names** so the
Blade code keeps working, keep the existing permission (`can:perform-admin-actions`), and show an error when a save fails.

### Changes
1. **`routes/web.php`** — inside the `auth` group, new group `prefix('sculpture-placements')` with
   `can:perform-admin-actions`: `POST save` → `sculpture_save`, `POST delete` → `sculpture_delete`, `POST load` → `sculpture_load`
   (`App\Http\Controllers\SculptureController`), `POST canvas-image` → `store_canvas_image` (`Backend\SculptureController`).
   Full class names are used because `web.php` already imports `Backend\SculptureController` as `SculptureController`.
2. **`routes/api.php`** — removed the 4 sculpture routes and their `use` lines (comment points to web.php).
   URLs change from `/api/sculpture_save` etc. to `/sculpture-placements/save` etc.; nothing hard-codes the old URLs.
3. **`resources/views/pages/tour.blade.php`**
   - Save and delete `$.ajax` calls send `X-CSRF-TOKEN` (from `<meta name="csrf-token">` in `layouts/redesign`).
   - Save: `object.userData.changed = false` only in `success`; on `error` it stays "changed" and an alert explains why.
   - Delete: alert on error.
   - New helper `sculptureRequestErrorMessage(xhr, action)` (401/419 → session expired, 403 → not allowed, else status + message).

### Not changed / follow-ups
- **Permission:** `perform-admin-actions` = **super admin only** (`AuthServiceProvider`). Company users see the save
  button but will now get "your account is not allowed to change sculptures". Decide whether company admins/users should
  be allowed to place sculptures; if so, change the gate on this route group.
- Sculptures placed before this fix were never stored — they need to be placed and saved again.
- `store_canvas_image` route points to `Backend\SculptureController::store_canvas_image`, which **does not exist**
  (pre-existing, nothing calls it).
- Other routes left in `routes/api.php` (`/api/user`, `/api/companies*`) get no session either; check they don't rely on login.
- After deploying run `php artisan route:clear` (or `route:cache`) so the new routes are picked up.

### How to test
1. Log in as super admin, open a layout in the tour, add a sculpture, move/rotate it, click save → no alert.
2. Click a navigation hotspot to another spot → the sculpture is there (in the same place in the room).
3. Reload the page → still there. Delete it → reload → gone.
4. As a non-super-admin user → clicking save shows the "not allowed" alert (and nothing disappears silently).
5. Let the session expire (or log out in another tab) → save shows the "session has expired" alert.

---

## 2026-10-09 — Backend "Add New Sculpture": 3D preview stays empty, Length/Width/Height not filled

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova
**Status:** Code changed locally — JS syntax-checked; not yet tested in a browser / not deployed

### Problem
`/backend/sculptures/create`: after choosing a GLB in **Sculpture Model**, the file uploads ("GLB 2.23 MB  Remove")
but the 3D preview on the right stays empty grey and Length / Width / Height stay empty. Tried with 2 different models.
This used to work.

### Root cause
The preview and size fill-in are done in the browser (three.js) in `resources/views/backend/sculpture/form.blade.php`,
by reading the chosen file from the upload `<input>`. Not reproduced in a browser (no access to the backend login from
the AI session), but the code has three ways to fail silently:
1. **Listener attached to the wrong thing for the new uploader.** The old code attached a `change` listener directly
   to each `<input>` inside `#sculpture-model-upload` (re-attached every animation frame). Since the Laravel 12 /
   Livewire 3 / medialibrary-pro 6 upgrade, that uploader is a Livewire component:
   - **dragging** a file onto the drop zone calls `$wire.upload()` directly (`handleDrop` in
     `vendor/spatie/laravel-medialibrary-pro/resources/views/livewire/uploader.blade.php`) — the input never fires `change`,
     so the preview code never runs;
   - Livewire can re-render/replace the input.
2. **Compressed GLB files.** `GLTFLoader` had no `DRACOLoader` / `MeshoptDecoder`, so Draco- or Meshopt-compressed GLBs
   (common from exporters/optimisers) fail to load.
3. **No error callback** on `loader.load()`, so any load failure was invisible (only in the browser console).
Also `OrbitControls` was imported without `.js` (`three/addons/controls/OrbitControls`).

### Decision
Make the preview independent of how the file is chosen (click or drag), support compressed GLBs, and show an alert when
a model cannot be previewed instead of failing silently. No server-side change: sizes are still computed in the browser.

### Changes
1. **`resources/views/backend/sculpture/form.blade.php`** (module script)
   - Imports `DRACOLoader` (decoder path `https://unpkg.com/three@0.161.0/examples/jsm/libs/draco/gltf/`) and
     `MeshoptDecoder` (`three/addons/libs/meshopt_decoder.module.js`); `GLTFLoad()` calls
     `loader.setDRACOLoader()` / `loader.setMeshoptDecoder()`. (Paths checked on unpkg for three@0.161.0.)
   - `OrbitControls` import fixed to `three/addons/controls/OrbitControls.js`.
   - Removed `eventFuntion()` and the per-frame re-attaching from `animate()`.
   - `addSculptureModelUploadListener()` now runs once and adds **capture-phase** `change` and `drop` listeners on the
     wrapper `#sculpture-model-upload` (outside the Livewire component, so they survive re-renders). Both call new
     `loadSculptureFile(file)`, which only previews `.glb` / `.gltf` files.
   - `loader.load()` has an error callback: logs to console and alerts "The 3D model could not be previewed…" with the reason.

### Not changed / follow-ups
- Not tested in a real browser yet. If it still fails, the new alert / console message shows the exact reason.
- Models with KTX2/Basis textures would still need a `KTX2Loader` (not added).
- The upload limit is still `max:20480` (20 MB) per file.

### How to test
1. `/backend/sculptures/create` → click **Sculpture Model** and pick a GLB → model appears, Length/Width/Height fill in.
2. Reload, **drag** a GLB onto the Sculpture Model drop zone → same result.
3. Try a Draco-compressed GLB → loads.
4. Pick a broken/non-3D file renamed to .glb → alert explains it could not be previewed.
5. Edit an existing sculpture → its model still loads on page open.
6. Uploading a JPG in **Thumbnail Image** must not affect the 3D preview.

---

## 2026-10-08 — Inventory: "Server Error" when adding artworks, duplicate rows, broken images

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova
**Status:** Code changed locally — image code tested against spatie/image 3.9.4 + GD; not yet tested in the full app / not deployed

### Problem
On `app.tetra3d.com/inventory`, adding artworks with an image (one or many, via **+ Artwork → Save All**):
- An alert said **"Error saving items: Server Error"**.
- But the artworks *were* created — trying 3 times created 3 copies (collection `test`: "379233" and two "tumblr_lo2srfoT4D1qikgdeo1_r1_1280").
- Those artworks had **no image**: placeholder in Inventory, and in the tour editor the artwork list showed "card-img" and the alert **"Image could not be loaded..."**.
- The description typed in the row was also not saved.

### Root cause
1. `app/Models/Artwork.php` and `app/Http/Controllers/InventoryController.php` use `Intervention\Image\Facades\Image`,
   but the **`intervention/image` package is not installed** (it is not in `composer.json` / `composer.lock`; it was
   dropped during the Laravel 12 upgrade — medialibrary 11 now uses `spatie/image` 3 instead).
   Calling `Image::make()` throws `Error: Class "Intervention\Image\Facades\Image" not found`.
2. That is a PHP `Error`, not an `Exception`. Every `catch (\Exception $e)` around the image code missed it, so it went
   straight to Laravel's handler → HTTP 500 with the generic message "Server Error".
3. The artwork row is saved (`$artwork->save()`) **before** the image code runs, so each attempt left an artwork with no
   image behind. The front-end kept the unsaved rows on screen after the error, so the user clicked Save again → duplicates.
   With several rows, the request died on the first image, so only the first row was saved each time.
4. `bulkStore()` never copied `description` onto the artwork.

### Decision
- Use **`spatie/image`** (already installed as a dependency of spatie/laravel-medialibrary; picks Imagick or GD
  automatically). No `composer require` needed, so deploying the code is enough.
- If an image cannot be stored, the artwork is **deleted again** and reported as failed — never leave an artwork without its image.
- Catch `\Throwable` (not only `\Exception`) and log it, so the user sees the real error message.
- Front-end removes only the rows the server confirms as saved; failed rows stay (red border) so they can be retried without duplicates.

### Changes
1. **`app/Http/Controllers/InventoryController.php`**
   - `use Intervention\Image\Facades\Image` → `use Spatie\Image\Image`.
   - `compressImage()` rewritten with spatie/image: writes the upload to a temp file, `Image::load()`, `width($maxWidth)` if wider,
     `background('#ffffff')` (transparent PNG → white, not black), same quality loop 70→40 and the extra 80% shrink pass as before,
     returns `data:image/jpeg;base64,...`. Temp file deleted in `finally`. Catches `\Throwable`.
   - New private `attachArtworkImage(Artwork $artwork, string $base64Image): ?string` — compress → `addMediaFromBase64()` →
     `updateSizeData()` → `resizeImage()`. Returns `null` on success or the error message if the image could not be stored.
     Errors after the image is stored (size data/resize) are only logged as warnings.
   - `bulkStore()`: saves `description`; reads `row_key` from each item; uses `attachArtworkImage()` and deletes the artwork if
     it returns an error; catches `\Throwable` per item and overall (logged with `\Log::error`). Response now includes
     `saved_row_keys`, `failed_row_keys`, `errors` (also on the 400 "nothing saved" response).
   - `addArtworks()` (the multi-upload / import modal): same `attachArtworkImage()` + delete-on-failure, `\Throwable` catches, logging.
2. **`app/Models/Artwork.php`**
   - `use Intervention\Image\Facades\Image` → `use Spatie\Image\Image`.
   - `getOriginalAspectRatio()`: uses `getimagesize()` on the media file (no full decode, no 1G memory bump); returns 1 if unreadable.
   - `resizeImage()`: returns early if there is no media or the target size is < 1px; uses `Image::load()->resize(w, h)` and
     `base64($format)` keeping the original file format (was `encode('data-url')`).
3. **`resources/views/inventory/index.blade.php`** (Save All for new rows)
   - Each new row gets `data-save-key` and sends `row_key` with its data.
   - New `handleBulkSaveResult(response)`: removes only rows in `saved_row_keys`, adds `border-danger` to rows in
     `failed_row_keys`, reloads the table if anything was saved, and shows the message plus each error line.
   - `error:` handler: if the server sent `failed_row_keys` (400) it uses the same handler; for unexpected errors it shows the
     message, warns that some items may already be saved, and reloads the table.

### Not changed / follow-ups
- **Existing broken artworks are still in the database** (the 3 in collection `test`, and any others created while this bug
  was live). Delete them from Inventory, or find them with:
  ```sql
  SELECT a.id, a.name, a.created_at FROM artworks a
  LEFT JOIN media m ON m.model_type = 'App\\Models\\Artwork' AND m.model_id = a.id AND m.collection_name = 'image'
  WHERE m.id IS NULL ORDER BY a.created_at DESC;
  ```
  Some may be on layouts already (surface states) — check before deleting.
- `compressImage()` target size is still **2 KB** (pre-existing) — in practice every image ends at quality 40 and ~640px wide.
  Consider raising `$targetSizeKB` if images look too soft.
- The server must have the PHP **GD or Imagick** extension (needed by spatie/image and medialibrary anyway).
- No other files in `app/` use Intervention. If any other code (outside `app/`) does, it will fail the same way.

### How to test
1. Inventory → **+ Artwork** → one row with a JPG, collection, title, description → **Save All**.
   Expect "Successfully saved 1 item(s)."; row disappears; artwork shows with its image and description; only 1 artwork created.
2. Same with a transparent PNG → image saved, background white.
3. Several rows at once (like the 11-row test) → all saved with images; no duplicates.
4. Open a layout in the tour editor and add one of the new artworks → image loads, no "Image could not be loaded".
5. Multi-upload / import modal (`/inventory/artworks/add`) with images → artworks created with images.
6. Force a failure (e.g. temporarily rename the media disk folder) → alert lists the failed item; that row stays with a red border;
   no artwork without an image is left in the table. Check `storage/logs/laravel.log` for the logged error.

---

## 2026-10-08 — Layouts left behind after a tour is removed from a project

**Type:** Bug fix
**Made by:** Claude (AI), requested by Nova
**Status:** Code changed locally — not yet tested on staging / not deployed

### Problem
Project `2234` (company Renata) has only one tour attached (Template Gallery 09), but its
Layouts panel showed 3 layouts on other tours (Template Gallery 01, 02, 07), and you could
click **Enter** and open them.

### Root cause
There are two places to edit a project's tours, and they behaved differently:

| Place | File | What it did when a tour was removed |
|---|---|---|
| Backend admin "Edit Project" | `app/Http/Controllers/Backend/ProjectController.php` → `update()` | Deleted that tour's layouts in the project ✅ |
| Front-end Tour 360 "Edit project" | `app/Http/Controllers/Tour360Controller.php` → `update()` | Only ran `tours()->sync()` — **layouts were left behind** ❌ |

On top of that, nothing checked whether a layout's tour was still attached:
- The Layouts panel (`resources/views/livewire/updated-tour-switcher.blade.php`) listed `$project->layouts()` — every layout.
- `TourController@show` (the **Enter** link) only checked that the user can see the project.

Also found: the backend deleted layouts with a mass query (`Layout::where(...)->delete()`),
which does **not** fire the `Layout::deleted` model event, so the layouts' `surface_states`
were never deleted.

### Decision
Option A : removing a tour from a project **permanently deletes** that
tour's layouts in that project — same rule as the backend. The front-end now asks for
confirmation first. Orphaned layouts that already exist are hidden and cannot be opened.

### Changes
1. **`app/Models/Layout.php`**
   - Added scope `scopeOnAttachedTour()` → only layouts whose `(project_id, tour_id)` exists in the `project_tour` pivot.
   - Added `isOnAttachedTour(): bool` → same check for a single layout.
2. **`app/Models/Project.php`**
   - Added `activeLayouts()` → `layouts()->onAttachedTour()`. Use this for anything users see.
   - Added `deleteLayoutsForTours(array $tourIds): int` → deletes layouts one by one so
     `Layout::deleted` fires and their surface states are deleted too. Returns how many were deleted.
3. **`app/Http/Controllers/Tour360Controller.php`**
   - `update()`: captures the result of `tours()->sync()`. For detached tours, calls
     `$project->deleteLayoutsForTours()`. Logs a `tours_updated` activity (like the backend).
     JSON response now includes `deleted_layouts`.
   - `edit()`: JSON now includes `layoutCountsByTour` (`{tour_id: count}`) for the confirmation dialog.
   - `index()`: project `layouts_count`, `$favorites` and `$allLayouts` (global search) only include layouts on attached tours.
4. **`app/Http/Controllers/Backend/ProjectController.php`**
   - `update()`: uses `$project->deleteLayoutsForTours()` instead of the mass delete, so surface states are cleaned up.
5. **`app/Http/Controllers/TourController.php`**
   - `show()`: when opened with `layout_id`, returns **404** if the layout's tour is no longer attached to its project.
6. **`app/Livewire/UpdatedTourSwitcher.php`**
   - `toggleFavorite()`: refreshed favourites list only includes layouts on attached tours.
7. **`resources/views/livewire/updated-tour-switcher.blade.php`**
   - Layouts panel uses `$project->activeLayouts()` instead of `$project->layouts()`.
8. **`resources/views/tour360/index.blade.php`**
   - Project card layout count falls back to `activeLayouts()->count()`.
   - Edit project: remembers the original tours and layout counts when the form loads.
   - `handleUpdateProject()`: if any removed tour has layouts, shows a `confirm()` listing
     `tour name: N layout(s)` and stops if the user cancels.

### Not changed / follow-ups
- **Existing orphaned layouts are still in the database** (e.g. layouts `A`, `1`, `b` in project 2234).
  They are now hidden and blocked. If the tour is attached to the project again, they reappear.
  To find them:
  ```sql
  SELECT l.id, l.name, l.project_id, l.tour_id
  FROM layouts l
  LEFT JOIN project_tour pt ON pt.project_id = l.project_id AND pt.tour_id = l.tour_id
  WHERE pt.project_id IS NULL;
  ```
  Decide later whether to delete them.
- Sculptures linked by `layout_id` are not deleted when a layout is deleted (pre-existing behaviour, `Layout::boot` only deletes surface states).
- `Backend/ProjectController.php` still imports `App\Models\Layout` (now unused, harmless).

### How to test
1. Project with tours A and B, with a layout on each. Front-end **Edit project** → remove B → **Update**.
   Expect a confirmation listing B's layouts. Cancel → nothing changes. Confirm → B's layouts are gone; A's remain.
2. Open project 2234's Layouts panel → only layouts on Template Gallery 09 show; the card count matches.
3. Open an old Enter URL for an orphaned layout (`/tours/{tour}?layout_id={id}`) → 404.
4. Favourites row and global search no longer show orphaned layouts.
5. Backend admin → edit project → remove a tour → its layouts **and** their surface states are deleted.
