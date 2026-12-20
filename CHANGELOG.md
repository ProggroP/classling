# Changelog

All notable changes to classling. Versions follow [Semantic Versioning](https://semver.org/):
a new major version when an update needs more than `./build.sh` and an upload (manual steps,
a newer PHP, a newer layerling), a minor version for new features, a patch version for fixes.

Each release is a git tag `vX.Y.Z` with a [GitHub release](https://github.com/ProggroP/classling/releases)
whose notes are the section below. How to make one: [README, Releases](README.md#releases).

## [Unreleased]

## [1.1.0] - 2026-12-20

### Added
- Class dates: teachers enter the dates of a class (date, start, optional end) on the class page;
  participants see the coming ones on their start page.
- Course material can be released right away or from a class date on. Until then participants
  neither see nor download it. The release can be changed later for every file.
- Starter designs can wait for a class date too: they are handed out to every participant when
  the date begins (on the first request from then on), including those who joined meanwhile.
- A date that files are still waiting for cannot be removed.
- Editor profile per class: teachers choose whether their participants get layerling's simple
  mode, all features, or what the browser chose, and can show or hide single tools (JSON as in
  layerling's editor profiles). layerling's start page is now served by `index.php`, which puts
  in the profile of the participant's class; `public.htaccess` prefers it to `index.html`.
- The page footer and the self-test show the classling and layerling versions of the build.
  `build.sh` records classling's from the git tag (`vendor/CLASSLING_VERSION.txt`).
- This changelog, and a workflow that turns a pushed tag `vX.Y.Z` into a GitHub release.

### Changed
- layerling opens without its welcome guide, tablet hint and "newer version available" notice.
  Announcements are switched off when the export is built (`NEXT_PUBLIC_ANNOUNCEMENTS=off`).

## [1.0.0] - 2026-12-17

First numbered release: the version that had been running on a course server since
December 2026. Tested with layerling 1.204.0 and 1.207.0.

- Teachers create classes with a short class code, add students by nickname or let them join
  themselves, hand out starter designs and look at every student's work.
- Course material per class: files that only the students of that class see.
- Students log in with class code and nickname, no e-mail or password, and get their own
  server folder in layerling, named after class and nickname.
- One click on a design opens it in layerling (embedding messages `layerling:open` and
  `layerling:saved`, layerling 1.204.0 or newer).
- Login slips to print and cut, twelve to a page.
- Plain PHP shared hosting (PHP ≥ 8.1, SQLite), English and German.

[Unreleased]: https://github.com/ProggroP/classling/compare/v1.1.0...HEAD
[1.1.0]: https://github.com/ProggroP/classling/releases/tag/v1.1.0
[1.0.0]: https://github.com/ProggroP/classling/releases/tag/v1.0.0
