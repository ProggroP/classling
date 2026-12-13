# Kurswerkstatt

Teacher / class / student management for 3D modelling courses (adult education, VHS),
in the spirit of Tinkercad Classrooms, with the unmodified static export of
[layerling](https://github.com/henmedia/layerling) (AGPL-3.0) as the modelling tool.

- Teachers create classes with a short class code, add students by nickname (or let
  them join themselves), hand out starter designs and look at every student's work.
- Students log in with class code and nickname, no e-mail or password, and get their
  own server folder in layerling.
- Runs on plain PHP shared hosting (PHP ≥ 8.1, SQLite), no reverse proxy needed.

## How it works

layerling's `store.php` supports per-user folders via `LAYERLING_USER_HEADER` and a
read-only "Students" folder for teachers via `LAYERLING_TEACHERS`. Instead of a reverse
proxy, `app/store.php` wraps the original: it checks the PHP session, sets both
variables and the user header, and then includes layerling's `store.php`, which lives
outside the web root in `vendor/`.

```
public/            web root (built, not in git): layerling export + our store.php
public/klasse/     the class management app (copied from app/)
lib/               shared PHP (config, DB, session, layout), outside the web root
vendor/            layerling's original store.php (built, not in git)
daten/             SQLite DB, sessions, designs (server only, not in git)
server/            .htaccess and .user.ini templates
lang/              translations (JSON), outside the web root
tools/             i18n-check.php, run on every pull request
```

## Build and deploy

```sh
./bauen.sh --editor      # copy the layerling static export into public/ (WSL)
./bauen.sh               # copy only the app
python3 hochladen.py     # FTPS mirror to the host (asks for the password)
./fernpruefung.sh        # check access rules from outside
```

`lib/config.local.php` (setup key) and `upload.ini` (FTP host and user) are local
only. Details and decisions are in `PLAN.md` (German).

## Translations

English is the default; teachers and participants pick a language at the bottom of each
page, and each class has a language that participants get (also in layerling) unless they
chose one themselves. Texts live in `lang/*.json`; see [lang/README.md](lang/README.md)
for how to fix a text or add a language through a pull request.

## License

The code in this repository is private. layerling is served unmodified; its source is
linked in the page footer.
