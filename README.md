# classling

Teacher / class / student management for 3D modelling courses (adult education, schools,
makerspaces), in the spirit of Tinkercad Classrooms, with the unmodified static export of
[layerling](https://github.com/henmedia/layerling) (AGPL-3.0) as the modelling tool.

classling is an independent project and not an official part of layerling. The name is
used with the kind permission of layerling's author.

- Teachers create classes with a short class code, add students by nickname (or let
  them join themselves), hand out starter designs and look at every student's work.
- Class dates per class; course material and starter designs are released right away or
  from a class date on.
- Course material per class: teachers upload files (PDFs, pictures, models, anything but
  scripts), and only the students of that class see them on their start page.
- Students log in with class code and nickname, no e-mail or password, and get their
  own server folder in layerling.
- One click on a design opens it in layerling, for students their own and for teachers a
  read-only copy of a student's (needs a layerling with the embedding messages
  `layerling:open` and `layerling:saved`, see [Opening designs with one click](#opening-designs-with-one-click)).
- Per class, layerling in its simple mode (fewer tools, larger buttons) or with all features,
  through layerling's editor profiles.
- Login slips to print and cut: class code and nickname for every student, twelve to a page.
- Runs on plain PHP shared hosting (PHP ≥ 8.1, SQLite), no reverse proxy, no Docker.
- English and German, more languages through a pull request (see [Translations](#translations)).

| | |
|---|---|
| ![Login with class code and nickname](docs/screenshots/login.png) | ![Teacher page with a class opened](docs/screenshots/teacher.png) |
| Students log in with class code and nickname. | Teachers manage classes, codes and participants. |
| ![The designs of a class with previews](docs/screenshots/class.png) | ![Login slips to print and cut](docs/screenshots/slips.png) |
| Starter designs and every participant's work at a glance. | Login slips, one strip per participant. |

## How it works

layerling's `store.php` supports per-user folders via `LAYERLING_USER_HEADER` and a
read-only "Students" folder for teachers via `LAYERLING_TEACHERS`. Instead of a reverse
proxy, `app/store.php` wraps the original: it checks the PHP session, sets both
variables and the user header, and then includes layerling's `store.php`, which lives
outside the web root in `vendor/`. Likewise `server/index.php` (built to `public/index.php`)
serves layerling's start page with the editor profile of the participant's class in its head,
as layerling's README describes for hosts that generate the HTML themselves.

Each user gets a folder `.users/<name>` in layerling's shared projects folder: teachers
`teacher-<username>`, participants `<class name>-<nickname>`. layerling lists the folders
by name, so participants of one class stand together; class names that start with year
and month (`2027-03 3D printing`) sort by date. Renaming a class or a nickname renames
the folders too.

```
public/            web root (built, not in git): layerling export + our store.php and index.php
public/class/      the class management app (copied from app/)
lib/               shared PHP (config, DB, session, layout), outside the web root
vendor/            layerling's original store.php (built, not in git)
data/              SQLite DB, sessions, designs (server only, not in git)
server/            .htaccess and .user.ini templates
lang/              translations (JSON), outside the web root
tools/             i18n-check.php, run on every pull request
```

## Installation

You need a host with PHP ≥ 8.1 (`pdo_sqlite`, `zip`), Apache with `.htaccess` and
`mod_rewrite`, and a (sub)domain of its own: layerling has to sit at the root of an
address, classling runs under `/class/` next to it. The folder above the web root has to
be writable for PHP (for `data/`).

1. **Build layerling's static export** in a clone of
   [henmedia/layerling](https://github.com/henmedia/layerling) (`NEXT_PUBLIC_ANNOUNCEMENTS=off node scripts/build-static-export.mjs`,
   see layerling's README; the variable keeps layerling's announcements off the start page). The result is in `apps/web/.next-export/`.
2. **Assemble the web root** (bash, e.g. WSL or Linux):

   ```sh
   ./build.sh --editor /path/to/layerling/apps/web/.next-export
   ```

   This copies the export into `public/`, moves layerling's `store.php` to `vendor/`,
   puts our wrapper and the app in place and runs the syntax and translation checks.
   Later runs without `--editor` copy only the app.
3. **Set a setup key** in `lib/config.local.php` (not in git):

   ```php
   <?php
   const KURS_EINRICHT_SCHLUESSEL = 'some-long-random-string';
   // optional: address printed on the login slips, if the server sees another host name behind a proxy
   // define('KURS_ADRESSE', 'classling.example.org');
   // optional: origins allowed to open designs in layerling, if the guess from the host name is wrong
   // define('KURS_EINBETTEN', 'https://classling.example.org');
   ```

4. **Upload** `public/`, `lib/`, `vendor/` and `lang/` next to each other and point the
   domain's web root at `public/`. `upload.py` does this over FTPS (host, user and
   target folder in `upload.ini`, see the top of the script); any other way works too.
5. **Check** the installation: upload once with `python3 upload.py --with-check`, open
   `https://your-domain/class/check.php` (everything should be green), then upload again
   with `python3 upload.py --delete`, which takes the check page off the server.
   `./remote-check.sh https://your-domain` checks the access rules from outside.
6. **Create the first teacher account** at
   `https://your-domain/class/setup.php?schluessel=<your setup key>`. After that the
   setup page is closed for good.

Behind Cloudflare or another proxy, classling uses `CF-Connecting-IP` only for requests
that really come from Cloudflare's networks (`lib/db.php`), so the login lock counts
the real visitors.

The options of the helper scripts (`build.sh`, `upload.py`, `remote-check.sh`) are
described at the top of each file.

## Updating

**A new layerling version**

1. Read layerling's [changelog](https://github.com/henmedia/layerling/blob/main/docs/CHANGELOG.md)
   for changes to `store.php`, `LAYERLING_USER_HEADER`, `LAYERLING_TEACHERS`,
   `LAYERLING_EMBED_HOST_ORIGINS`, the embedding messages or the localStorage keys listed
   below: classling depends on exactly these.
2. Pull and build the static export in your layerling clone as in step 1 above, with
   `NEXT_PUBLIC_ANNOUNCEMENTS=off` (see [Settings classling passes to layerling](#settings-classling-passes-to-layerling)).
3. Run `./build.sh --editor /path/to/layerling/apps/web/.next-export`. Do not copy the
   export over `public/` by hand: `build.sh` moves layerling's `store.php` out of the web
   root, and only then is every save checked by classling's wrapper.
4. Upload with `python3 upload.py --delete`: a new export brings new file names, and the
   old ones should not stay on the server.
5. Run `./remote-check.sh https://your-domain` and save a design once as a participant.

Open browsers pick up the new layerling version through its service worker by themselves.

**A new classling version**

Use a release, not whatever is on `main`: `git fetch --tags`, `git checkout vX.Y.Z` (the newest
under [Releases](https://github.com/ProggroP/classling/releases)), `./build.sh`,
`python3 upload.py --delete`. Read its section in [CHANGELOG.md](CHANGELOG.md) first: a new
major version names the manual steps it needs. Changes to the database or the data folder are
applied by the app itself on the first request.

In both cases `data/` (database, designs, starters, course material) is never uploaded or overwritten.

## Releases

`main` is where development happens and may be unfinished; what runs on a server should be a
release. Releases are git tags `vX.Y.Z` following [Semantic Versioning](https://semver.org/),
each with a GitHub release and a section in [CHANGELOG.md](CHANGELOG.md). The footer of every
page and the self-test show which classling and layerling versions a server runs.

To make a release:

1. Under `## [Unreleased]` in `CHANGELOG.md`, every change since the last release is listed.
   Rename that heading to `## [X.Y.Z] - YYYY-MM-DD`, put an empty `## [Unreleased]` above it
   and update the compare links at the bottom.
2. Commit, then `git tag -a vX.Y.Z -m "classling X.Y.Z"` and `git push origin main vX.Y.Z`.
3. The workflow `release.yml` checks the code and creates the GitHub release with that
   changelog section as its notes. A tag with a suffix (`v1.1.0-rc.1`) becomes a pre-release.

Larger features can live on a branch until they are ready; `main` should stay releasable.

## Settings classling passes to layerling

The static export does not ask the server for defaults, so `class/open.php` sets these
localStorage keys (same origin) before it opens layerling:

| Key | Value | Why |
|---|---|---|
| `layerling.newDesignsOnServer` | `1` | new designs are saved in the user's server folder |
| `layerling.language` | class or user language | only when layerling knows it and the user has not picked another one in layerling |
| `layerling.installHintDismissed` | `1` | no "install as app" hint: the app would start without sign-in on classroom computers |
| `layerling.persistentStorageAsked` | `1` | no "store data persistently?" prompt in Firefox: the server copy is the one that counts |
| `layerling.welcomeHidden` | `1` | no welcome guide on every start (still reachable through layerling's footer) |
| `layerling.tabletHintDismissed` | `1` | no tablet hint |
| `layerling.updateCheck` | the running version, now | no "a newer version is available": users cannot update the server; only when `build.sh` recorded the version |

Announcements on layerling's start page (such as live streams) are switched off when the
export is built: `NEXT_PUBLIC_ANNOUNCEMENTS=off node scripts/build-static-export.mjs`. The notice
"a new version of layerling is here, save and reload" stays on purpose: it comes once after an
update and keeps an open page from mixing old and new code.

If layerling ever renames one of these, the matching line in `layerling_vorbereiten_js()`
in `lib/layout.php` needs to follow.

## Opening designs with one click

A click on a design tile (a student's own designs on their start page, a student's designs
on a teacher's class page) goes to `class/edit.php`. That page frames layerling under a
slim classling bar and uses layerling's embedding messages
([docs/EMBEDDING.md](https://github.com/henmedia/layerling/blob/main/docs/EMBEDDING.md),
"Opening and saving for a listed host"): it sends `layerling:open` with the design's path,
and shows "Saved" with the time on every `layerling:saved`.

layerling takes these messages only from origins listed in `LAYERLING_EMBED_HOST_ORIGINS`.
The wrapper sets it to the address classling runs on (from the `Host` header, `https` and
`http`), since `edit.php` and layerling share it; `KURS_EINBETTEN` in `config.local.php`
overrides that. Whether it works is decided by layerling, as for a click in its server tab:
a student opens only their own designs, a teacher gets a read-only copy of a student's.

With a layerling export older than these messages, `edit.php` says so in its bar and the
design is picked on the "Server" tab as before. Teachers can still download each design.

## Backup

Everything worth keeping is in `data/` next to the web root: the database
`classling.sqlite` (classes, participants, teacher accounts) and the designs in
`designs/` and `starters/`, the course material in `materials/`. `sessions/` and `.thumbnails/` folders can be left out;
layerling recreates thumbnails when a design is saved. Copy `classling.sqlite` together
with any `classling.sqlite-wal` / `-shm` files, ideally when nobody is working (e.g. at
night). To restore, put the folder back and make it writable for PHP.

An FTP account limited to `data/` is enough for an off-site copy, e.g. with
`rclone sync` from the hosting's FTPS to any storage rclone supports.

## Translations

English is the default; teachers and participants pick a language at the bottom of each
page, and each class has a language that participants get (also in layerling) unless they
chose one themselves. Texts live in `lang/*.json`; see [lang/README.md](lang/README.md)
for how to fix a text or add a language through a pull request.

## License

classling is free software under the [GNU Affero General Public License v3.0](LICENSE),
like layerling. If you run a modified version for others, offer them its source code.
layerling is served unmodified; its source is linked in the page footer.
