# layerling-klasse – Plan

> **Name:** seit 13.12.2026 **classling** (vorher „Kurswerkstatt“), Repo `ProggroP/classling`.

Eine Klassenverwaltung im Stil von Tinkercad für die VHS-Kurse, mit layerling als
Editor. Lehrkraft legt Klassen an, Teilnehmende melden sich mit Klassencode und
Spitzname an, jeder arbeitet in seinem eigenen Ordner, die Lehrkraft sieht alle
Entwürfe schreibgeschützt.

Ausgangslage: Diskussion henmedia/layerling#2536. Stefan hat dafür
`LAYERLING_TEACHERS` gebaut (im `main`, noch nicht im Release, neuestes ist
1.200.0). Öffnen und Speicher-Meldung per `postMessage` sind offen; joaobordignon
ist gefragt, sonst PR von uns.

## Idee in einem Satz

layerling bleibt unverändert (statischer Export + `store.php`); davor sitzt eine
kleine PHP-App, die anmeldet und für jede Anfrage an `store.php` den Benutzer
setzt, so wie es sonst ein Reverse-Proxy täte.

## Architektur

layerling muss an der **Wurzel** einer Adresse liegen (README: kein Unterordner,
Pfade beginnen mit `/_next/`). Deshalb eigene Subdomain `kurs.kark.org`
(angelegt am 13.12.2026, Webroot `public_html/kurs/public`), layerling an der
Wurzel, unsere App unter `/klasse/`. Gleiche Herkunft: Sitzungs-Cookie und
`localStorage` werden geteilt.

```
Quelle (dieser Ordner)          Server: public_html/kurs/
├── app/store.php      ──────►  public/store.php           unser Wrapper
├── app/index.php      ──────►  public/klasse/index.php    unsere App
│   (layerling-Export) ──────►  public/…                   unverändert
│                               public/store-layerling.php Original, umbenannt
├── lib/               ──────►  lib/                       nicht erreichbar
└── daten/             ──────►  daten/kurs.sqlite, daten/entwuerfe/.users/<kennung>/
```

`editor-einbauen.sh` (aus WSL) baut `public/` aus dem Export im Klon
(`node scripts/build-static-export.mjs`, ca. 10 min) zusammen. `kark.org` hat
den eigenen Webroot `public_html/kark.org`, damit sind `lib/` und `daten/` über
keine Adresse erreichbar; trotzdem `.htaccess` mit `Require all denied` hinein.

**Der Wrapper `store.php`** (Quelle `app/store.php`) ist der Kern:

1. Sitzung prüfen. Ohne Anmeldung sofort `401`. Wichtig: `store.php` ohne
   Benutzer gibt den **ganzen** Ordner frei, das darf nie passieren.
2. Einen vom Browser mitgeschickten Header gleichen Namens löschen
   (`unset($_SERVER['HTTP_X_KURS_USER'])`), dann aus der Sitzung setzen:
   `$_SERVER['HTTP_X_KURS_USER'] = '<klasse>-<spitzname>'`.
3. `$_SERVER['LAYERLING_USER_HEADER'] = 'X-Kurs-User'`,
   `$_SERVER['LAYERLING_TEACHERS']` (Lehrer-Kennungen),
   `$_SERVER['LAYERLING_SHARED_PROJECTS_DIR']` setzen. `store.php` liest diese
   Werte aus `$_SERVER`, wenn `getenv` leer ist (Zeilen 129–131, 212–214, 240–242).
4. `require __DIR__ . '/store-layerling.php';`

Damit braucht es keinen Proxy, kein Docker, kein Root: das Hetzner-Webhosting
(PHP 8.3, `.htaccess`) wie beim Stundenzettel reicht, und es ist aus jedem
Kursraum erreichbar.

**Benutzerkennung:** `<klassenname>-<spitzname>` klein geschrieben, nur
`a-z0-9-`, der Klassenteil auf höchstens 30 Zeichen am Wortende gekürzt
(seit 13.12.2026; vorher `<klassencode>-<spitzname>` und `lehrer-<name>`, die
Datenbank stellt einmal um, `PRAGMA user_version = 1`). Kursleitung:
`teacher-<benutzername>`. Genau so formt layerling den Namen auch selbst um
(`user_folder_name`), also stimmen Ordner und Kennung überein. layerling sortiert
nach Namen, also stehen die Ordner einer Klasse in „Students“ beieinander;
Klassennamen mit Jahr und Monat vorn (`2027-03 VHS Frühjahr`) sortieren
zeitlich, ein „z“ vorn schiebt alte Klassen nach unten. Beim Umbenennen von
Klasse oder Spitzname ziehen die Ordner mit (`kennungen_auffrischen`);
store.php holt die Kennung bei jeder Anfrage, ein offener Editor speichert
danach in den neuen Ordner.
Liegt schon ein Ordner gleichen Namens (gelöschter Teilnehmer), gibt es `-2`.

**Startentwürfe:** Die Lehrkraft lädt eine `.lyl` hoch oder wählt eine aus ihrem
Ordner; die App kopiert sie in `.users/<kennung>/` jedes Teilnehmenden der Klasse.

**Editor-Profil je Klasse (später):** `index.html` über ein PHP ausliefern,
das `<script id="layerling-editor-profile">` mit dem Profil der Klasse in den
Kopf setzt. Die README warnt: nicht über den Service-Worker-Cache, also prüfen.

## Look & Feel

Wie die layerling-Startseite. Werte aus `apps/web/src/app/globals.css` und
`dashboard.css` übernehmen, nicht die Dateien selbst einbinden:

- Hintergrund `#fafafa`, Text `#5d4731`, Leiste `#f3f2f1`, Kacheln `#f7f6f4`
  (Hover `#ffffff`), Rahmen `#e9e4dc` / `#dacfc2`, gedämpft `#9e8c78`
- Akzent `#dd7906`, aktiver Tab `#c57828`, Schatten
  `0 2px 6px rgba(75, 56, 35, 0.12)`
- Schrift `"Avenir Next", Avenir, "Helvetica Neue", Arial, sans-serif`
- Obere Leiste 70 px hoch, Kacheln mit 10 px Radius, Knöpfe 6 px
- Entwurfs-Kacheln mit Vorschaubild wie auf der Startseite (`store.php` liefert
  Vorschaubilder mit)

Eigener Name (z. B. „Kurs-Werkstatt“) und „mit layerling“ als Hinweis, **nicht**
das layerling-Logo als eigenes Markenzeichen verwenden.

## Datenmodell (SQLite)

- `lehrer(id, name, kennung, passwort_hash)`
- `klasse(id, lehrer_id, name, code, aktiv, angelegt)`
- `teilnehmer(id, klasse_id, spitzname, kennung, angelegt)`

Keine E-Mail-Adressen, keine Klarnamen nötig. Teilnehmende werden von der
Lehrkraft angelegt (wie bei Tinkercad) oder treten mit Code und freiem Spitznamen
bei, wenn die Klasse das erlaubt.

## Ergebnis Spike (13.12.2026, layerling 0d95c2b6c = main nach 1.200.0)

Lokal: `preview_start` „layerling-klasse“ (`3d/.claude/launch.json`, `php -S`
in WSL mit `PHP_CLI_SERVER_WORKERS=8`, sonst blockiert das Vorladen des Service
Workers mit 949 Dateien), `http://localhost:8098/klasse/` ist die Test-Anmeldung.

Bestanden (curl und Browser):
- ohne Sitzung `401`, auch mit gefälschtem `X-Kurs-User`
- angemeldet mit gefälschtem Header: Wrapper überschreibt, eigener Ordner
- Teilnehmende speichern in `.users/<kennung>/`, sehen nur den eigenen Ordner;
  `.users` und `../` werden abgelehnt (`400`)
- Lehrkraft: Ordner „Schüler“ im Server-Tab, Entwürfe lesbar, Schreiben und
  Löschen dort `403`
- fremder `Origin` beim Speichern `403`
- neuer Entwurf aus dem Server-Tab landet im eigenen Server-Ordner

Gefunden:
- **Neue Entwürfe:** Der statische Export fragt keine Server-Vorgaben ab
  (`page.tsx`, `if (!STATIC_EXPORT_BUILD)`), `LAYERLING_NEW_DESIGNS_ON_SERVER`
  und `LAYERLING_SIMPLE_MODE` lassen sich also nicht erzwingen. Steht die
  Startseite auf dem Tab „Browser“, landet ein neuer Entwurf im Browser.
  Umgehung: Unsere App setzt beim Anmelden `localStorage`
  `layerling.newDesignsOnServer = "1"` (gleiche Herkunft); der Haken bleibt
  aber abwählbar. Sauber wäre, wenn `store.php` die Vorgaben liefern dürfte
  → **Frage an Stefan**.
- **Browser-Tab ist pro Rechner, nicht pro Person:** Auf einem gemeinsam
  genutzten Kurs-PC sieht Ben im Tab „Browser“, was Anna dort gespeichert hat.
  Beim Abmelden sollte unsere App layerlings Browser-Speicher (IndexedDB,
  `localStorage` `layerling.*`) leeren, oder Stefan bietet „nur Server“ an.
- Die Lehrkraft sieht ihren eigenen Ordner in „Schüler“ mit. Harmlos.
- Für Schritt 2 fehlt in WSL `pdo_sqlite` (`sudo apt install php8.3-sqlite3`).

## Schritte

1. **Spike (lokal):** erledigt, siehe oben. Ursprüngliche Aufgabe: layerling statisch exportieren (`npm run export` im Klon,
   Stand `main` wegen `LAYERLING_TEACHERS`), Wrapper bauen, mit `php -S` in WSL
   testen: zwei Teilnehmende, eine Lehrkraft. Prüfen: Isolation, Ordner
   „Students“ schreibgeschützt, Anfrage ohne Sitzung → 401, gefälschter Header
   wirkungslos. Offene Frage klären: Im statischen Export kann
   `LAYERLING_NEW_DESIGNS_ON_SERVER` nicht vom Server kommen (`store.php` kennt es
   nicht). Wie startet ein neuer Entwurf dann auf dem Server? Ggf. über das
   Editor-Profil oder Stefan fragen.
2. **Anmeldung + Klassen:** erledigt 13.12.2026. `app/`: `index.php`
   (Teilnehmen mit Code + Spitzname, Kursleitung mit Passwort), `einrichten.php`
   (erste Lehrkraft, danach gesperrt), `lehrer.php` (Klassen anlegen, ruhen
   lassen, neuer Code, selbst beitreten an/aus, Teilnehmende eintragen und
   entfernen; Entwürfe bleiben dabei auf dem Server), `weiter.php` (setzt
   `layerling.newDesignsOnServer`, öffnet `/`), `abmelden.php` (leert
   layerlings `localStorage` und IndexedDB, Offline-Cache bleibt), `kurs.css`.
   `lib/`: `db.php` (SQLite, Schema, Codes, Kennungen), `sitzung.php`
   (Sitzung, CSRF, `angemeldet()` prüft bei jeder Anfrage gegen die Datenbank,
   auch im Wrapper), `layout.php`. Kennungen: damals `<code>-<spitzname>` bzw.
   `lehrer-<benutzername>` (heute siehe „Benutzerkennung“), Umlaute umgeschrieben. Kein `mbstring` nötig.
   Getestet: Einrichtung, Klasse, Eintragen (mit Umlauten), Anmeldung mit
   Code in Kleinbuchstaben und Leerzeichen, falscher Code, CSRF fehlt → 400,
   Teilnehmer auf Lehrerseite → umgeleitet, ruhende Klasse → store.php 401,
   selbst beitreten, Sperre nach 10 Fehlversuchen je IP, Abmelden räumt auf,
   neuer Entwurf aus dem Tab „Browser“ landet trotzdem auf dem Server.
   Lokaler Testzugang der Kursleitung in `data/TEST-LOGIN.txt`.
   Offen: Sperre zählt je IP. Im Kursraum hinter einem NAT teilen sich alle
   eine IP, zehn Vertipper sperren dann alle; vor dem Kurs auf Code+IP oder
   höhere Grenze umstellen.
3. **Übersichten:** erledigt 13.12.2026.
   - `klasse.php?id=` (Kursleitung): je Teilnehmer Kacheln aller Entwürfe
     (auch Unterordner) mit Vorschaubild über `store.php`, Klick lädt die
     `.lyl`. Startentwürfe aus dem eigenen Server-Ordner wählen oder `.lyl`
     hochladen; sie liegen in `daten/vorlagen/<klasse>/` und werden an alle
     kopiert, samt Vorschaubild. Vorhandene Dateien gleichen Namens bleiben
     unangetastet. Nachzügler (eingetragen oder selbst beigetreten) bekommen
     sie beim Anlegen (`teilnehmer_anlegen` → `vorlagen_geben`). „Fehlende
     nachreichen“ für gelöschte Kopien.
   - Teilnehmende: eigene Entwürfe zeigt layerling selbst (Tab „Server“).
     `/klasse/` ist ihre Startseite mit „layerling öffnen“ und **Abmelden**;
     layerling selbst hat keinen Abmelde-Knopf, deshalb der Hinweis dort.
   - Sitzungen: eigener Ordner `daten/sitzungen`, Lebensdauer 4 h ohne
     Aktivität (`KURS_LEERLAUF_SEKUNDEN`). Der PHP-Standard (24 min) hätte
     Teilnehmende beim späten Speichern ausgesperrt.
   - `lib/entwuerfe.php`: Dateisystem-Funktionen, Revision und Vorschaubild
     nach den Regeln von `store.php`.
   Getestet: Verteilen an 5, erneutes Verteilen überschreibt nichts,
   Pfad-Trick abgewiesen, Nicht-`.lyl` abgewiesen, Upload mit „&“ im Namen,
   Nachzüglerin bekommt beide, Teilnehmer auf `klasse.php` umgeleitet, fremde
   Klassen-ID 404, Download und Vorschaubild als Lehrer.
4. **Look & Feel** durchziehen, auf Tablet und Laptop prüfen. Erledigt
   13.12.2026: Handy (375) und Tablet (768) geprüft, Kacheln ab 140 px.
   Außerdem vor dem Upload:
   - Sperre je Schlüssel statt je IP (Kursraum hinter NAT): Kursleitung je
     IP+Benutzername 10, gültiger Klassencode je IP+Klasse 40, unbekannter
     Code je IP 20, jeweils 10 Minuten. Getestet.
   - Original-`store.php` liegt jetzt in `vendor/layerling-store.php`,
     außerhalb des Webroots; vorher war es als `store-layerling.php` direkt
     aufrufbar und hätte den Wrapper umgangen.
   - `server/public.htaccess`: `/` ohne Cookie `kurs` → `/klasse/`, alle
     `.php` im Webroot gesperrt außer `store.php`, `/klasse/` freigegeben
     (`server/klasse.htaccess`). `server/user.ini`: 64 MB Upload.
   - Abmelden löscht auch das Cookie.
   - `app/check.php` (Selbsttest), `hochladen.py` (FTPS-Spiegel, fragt nach
     dem Passwort, `upload.ini` mit Host/Benutzer, nicht im Repo),
     `fernpruefung.sh` (prüft `.htaccess` und Sperren von außen mit curl).
   - `.htaccess` ließ sich lokal nicht prüfen (kein Apache in WSL), dafür
     `fernpruefung.sh` nach dem Upload.
5. **Hetzner:** DNS von kark.org liegt bei **Cloudflare** (Nameserver
   aldo/melinda.ns.cloudflare.com), die Subdomain in konsoleH legt keinen
   DNS-Eintrag an: in Cloudflare `kurs` wie `kark.org` eintragen (Hetzner
   www604 = 162.55.254.102). Hinter dem Proxy ist `REMOTE_ADDR` eine
   Cloudflare-Adresse; `client_ip()` in `lib/db.php` nimmt dann
   `CF-Connecting-IP`, aber nur, wenn der Absender in Cloudflares Netzen liegt
   (Liste `CLOUDFLARE_NETZE`, bei Änderungen von cloudflare.com/ips
   nachziehen). Bei SSL-Modus „Flexible“ käme PHP ohne HTTPS an, dann zeigt
   `check.php` HTTPS rot: Modus „Full (strict)“ nehmen.
   **Erledigt 13.12.2026:** läuft, Kursleitungskonto angelegt, `check.php`
   wieder entfernt, Einrichtung gesperrt. Selbsttest und `fernpruefung.sh`
   grün. Hetzner setzt hinter Cloudflare die echte Besucher-Adresse schon
   selbst in `REMOTE_ADDR` (CF-Connecting-IP == REMOTE_ADDR), `client_ip()`
   ist dort also nur Rückfall. SSL: konsoleH stellt für die
   Subdomain ein eigenes Zertifikat aus (Let's Encrypt), ohne das liefert
   Hetzner bei HTTPS nur „HTTPS Not Available“. Klappt die Ausstellung hinter
   dem Cloudflare-Proxy nicht, den DNS-Eintrag kurz auf „DNS only“ stellen.
   `einrichten.php` braucht den Einmal-Schlüssel aus `lib/config.local.php`
   (fertige Adresse in `EINRICHTEN.txt`, beides nicht im Repo); ohne
   Schlüssel in der Konfiguration nur von localhost.
   Ablauf (Upload ca. 280 MB, 1400 Dateien):
   1. `upload.ini` anlegen (Host, Benutzer, `ziel = /public_html/kurs`).
   2. In WSL: `python3 hochladen.py --probe`, dann `python3 hochladen.py --mit-check`.
   3. `https://kurs.kark.org/klasse/check.php` muss überall grün sein, dann
      `python3 hochladen.py --loeschen` (entfernt `check.php` wieder).
   4. `./fernpruefung.sh` muss „Alles in Ordnung“ melden.
   5. `https://kurs.kark.org/klasse/` öffnen und das echte Konto der
      Kursleitung anlegen (Einrichtung geht nur einmal).
   Ursprünglich: Upload nach `public_html/kurs/` (Webroot `public/`, Subdomain `kurs.kark.org`),
   Selbsttest `check.php` wie beim Stundenzettel, Backup des Datenordners.
6. **Probelauf** mit einem Testkurs, dann im echten VHS-Kurs.
7. **Später:** layerling-Updates einspielen (Export neu bauen, Wrapper bleibt),
   `postMessage` für Öffnen/Gespeichert (PR oder joaobordignon), Editor-Profil
   je Klasse.

## Lizenz

layerling ist AGPL. Der Export bleibt unverändert und wird nur aufgerufen. Trotzdem
im Fuß auf den Quellcode verlinken (github.com/henmedia/layerling) und die eigene
App als eigenes Repo führen (`ProggroP/…`, privat oder öffentlich).

## Nachträge 13.12.2026

- **Klassen** als aufklappbare Zeilen (`<details>`), offen bleibt die zuletzt
  bearbeitete (`#klasse-N`). `kurs.css` mit `?v=<mtime>` gegen alte Kopien
  im Cache.
- **Umbenennen:** Teilnehmende auf ihrer Startseite, Kursleitung in der
  Liste. Der Ordner hängt an der Kennung, die Entwürfe bleiben liegen.
- **Sprachen:** Standard Englisch (`KURS_STANDARD_SPRACHE`). Texte in
  `lang/<code>.json`, Englisch ist Vorlage und Rückfall; Anleitung in
  `lang/README.md`, Prüfung `tools/i18n-check.php` (auch als GitHub Action).
  Reihenfolge: eigene Wahl (Cookie `kurs_lang`, Auswahl im Fuß) > Sprache
  der Klasse (Spalte `klasse.sprache`, für Teilnehmende) > Standard.
  `weiter.php` setzt `layerling.language`, wenn layerling die Sprache kennt;
  nur bei Änderung oder wenn layerling keine hat (Merker
  `kurs.layerlingLanguage`), damit eine Wahl in layerling selbst bleibt.
  Getestet: layerling öffnet nach Wechsel auf Deutsch bzw. Englisch in der
  jeweiligen Sprache.
- `check.php` ist noch deutsch (nur für die Einrichtung).
- **Englische Namen** (13.12.2026): App unter `/class/` statt `/klasse/`
  (alte Adresse leitet per `.htaccess` weiter), Seiten `setup.php`,
  `teacher.php`, `class.php`, `open.php`, `logout.php`, in `lib/`
  `session.php` und `designs.php`. Funktionen, Variablen und Kommentare
  im Code bleiben deutsch.
