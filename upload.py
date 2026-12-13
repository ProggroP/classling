#!/usr/bin/env python3
"""Lädt classling per FTPS auf das Hetzner-Webhosting.

Spiegelt public/, lib/, vendor/ und lang/ nach <ziel>/ (Standard: /public_html/kurs).
data/ wird nie hochgeladen: dort entstehen auf dem Server Datenbank, Sitzungen
und Entwürfe. Übertragen wird, was neu ist, eine andere Größe hat oder hier
später geändert wurde als auf dem Server (nur die Größe reicht nicht: aus
sitzung.php wurde session.php, gleich lang, und store.php blieb alt).

Aufruf aus WSL im Projektordner, in einem eigenen Terminal (fragt nach dem Passwort):
    python3 upload.py                 Upload
    python3 upload.py --dry-run       nur zeigen, was übertragen würde (alt: --probe)
    python3 upload.py --with-check    check.php mit hochladen, Selbsttest (alt: --mit-check)
    python3 upload.py --delete        auf dem Server Dateien entfernen, die es hier nicht mehr gibt (alt: --loeschen)

Zugangsdaten: Host und Benutzer stehen in upload.ini (nicht im Repo):
    [ftp]
    host = wwwXXX.your-server.de
    benutzer = ...
    ziel = /public_html/kurs
Das Passwort wird bei jedem Aufruf abgefragt, oder aus der Umgebung KURS_FTP_PASSWORT gelesen.
"""
import calendar
import configparser
import ftplib
import getpass
import os
import posixpath
import sys
import time

HIER = os.path.dirname(os.path.abspath(__file__))
ORDNER = ["public", "lib", "vendor", "lang"]


def lokale_dateien(mit_check: bool) -> dict:
    """Pfad relativ zum Projekt (mit /) -> (Größe, Änderungszeit)."""
    dateien = {}
    for ordner in ORDNER:
        basis = os.path.join(HIER, ordner)
        if not os.path.isdir(basis):
            sys.exit(f"{ordner}/ fehlt. Erst ./build.sh ausführen.")
        for wurzel, _, namen in os.walk(basis):
            for name in namen:
                voll = os.path.join(wurzel, name)
                rel = os.path.relpath(voll, HIER).replace(os.sep, "/")
                if rel == "public/class/check.php" and not mit_check:
                    continue
                dateien[rel] = (os.path.getsize(voll), os.path.getmtime(voll))
    return dateien


def entfernte_dateien(ftp: ftplib.FTP_TLS, ziel: str) -> dict:
    """Wie lokale_dateien, für den Server (per MLSD)."""
    dateien = {}

    def lauf(pfad: str, rel: str) -> None:
        try:
            eintraege = list(ftp.mlsd(pfad, facts=["type", "size", "modify"]))
        except ftplib.error_perm:
            return
        for name, fakten in eintraege:
            if name in (".", ".."):
                continue
            unter_rel = f"{rel}/{name}" if rel else name
            if fakten.get("type") == "dir":
                lauf(posixpath.join(pfad, name), unter_rel)
            elif fakten.get("type") == "file":
                dateien[unter_rel] = (int(fakten.get("size", -1)), mlsd_zeit(fakten.get("modify", "")))

    for ordner in ORDNER:
        lauf(posixpath.join(ziel, ordner), ordner)
    return dateien


def mlsd_zeit(wert: str) -> float:
    """MLSD-Zeitstempel (UTC, JJJJMMTTHHMMSS[.sss]) als Unix-Zeit; 0, wenn keiner da ist."""
    try:
        return float(calendar.timegm(time.strptime(wert[:14], "%Y%m%d%H%M%S")))
    except ValueError:
        return 0.0


def muss_hoch(lokal: tuple, fern) -> bool:
    if fern is None or fern[0] != lokal[0]:
        return True
    return lokal[1] > fern[1] + 2


def ordner_anlegen(ftp: ftplib.FTP_TLS, pfad: str, bekannt: set) -> None:
    teile = pfad.strip("/").split("/")
    for i in range(1, len(teile) + 1):
        stueck = "/" + "/".join(teile[:i])
        if stueck in bekannt:
            continue
        try:
            ftp.mkd(stueck)
        except ftplib.error_perm:
            pass  # gibt es schon
        bekannt.add(stueck)


def main() -> None:
    # English options; the German ones from before keep working.
    probe = "--dry-run" in sys.argv or "--probe" in sys.argv
    mit_check = "--with-check" in sys.argv or "--mit-check" in sys.argv
    loeschen = "--delete" in sys.argv or "--loeschen" in sys.argv

    ini = configparser.ConfigParser()
    if not ini.read(os.path.join(HIER, "upload.ini")):
        sys.exit("upload.ini fehlt (siehe Kopf dieser Datei).")
    host = ini["ftp"]["host"]
    benutzer = ini["ftp"]["benutzer"]
    ziel = ini["ftp"].get("ziel", "/public_html/kurs").rstrip("/")
    passwort = os.environ.get("KURS_FTP_PASSWORT") or getpass.getpass(f"FTP-Passwort für {benutzer}@{host}: ")

    lokal = lokale_dateien(mit_check)
    ftp = ftplib.FTP_TLS(host, timeout=60)
    ftp.login(benutzer, passwort)
    ftp.prot_p()
    ftp.set_pasv(True)
    print(f"Verbunden mit {host}, Ziel {ziel}. Vergleiche …")
    fern = entfernte_dateien(ftp, ziel)

    neu = [p for p, werte in sorted(lokal.items()) if muss_hoch(werte, fern.get(p))]
    weg = [p for p in sorted(fern) if p not in lokal] if loeschen else []
    print(f"{len(lokal)} Dateien hier, {len(fern)} auf dem Server: {len(neu)} zu übertragen"
          + (f", {len(weg)} zu löschen" if loeschen else ""))
    if probe:
        for p in neu[:50]:
            print("  +", p)
        for p in weg[:50]:
            print("  -", p)
        ftp.quit()
        return

    bekannt: set = set()
    for i, rel in enumerate(neu, 1):
        entfernt = posixpath.join(ziel, rel)
        ordner_anlegen(ftp, posixpath.dirname(entfernt), bekannt)
        with open(os.path.join(HIER, rel), "rb") as f:
            ftp.storbinary(f"STOR {entfernt}", f)
        if i % 50 == 0 or i == len(neu):
            print(f"  {i}/{len(neu)}")
    for rel in weg:
        ftp.delete(posixpath.join(ziel, rel))
        print("  gelöscht", rel)
    ftp.quit()
    print("Fertig.")


if __name__ == "__main__":
    main()
