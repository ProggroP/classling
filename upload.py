#!/usr/bin/env python3
"""Uploads classling to a web host over FTPS.

Mirrors public/, lib/, vendor/ and lang/ to <ziel>/ (default: /public_html/kurs).
data/ is never uploaded: database, sessions and designs come into being there
on the server. A file is sent when it is new, has another size, or was changed
here later than on the server (size alone is not enough: sitzung.php once became
session.php with the same length, and store.php stayed old).

Run from WSL or Linux in the project folder, in a terminal of its own (asks for the password):
    python3 upload.py                 upload
    python3 upload.py --dry-run       only show what would be sent (old name: --probe)
    python3 upload.py --with-check    also upload check.php, the self-test (old name: --mit-check)
    python3 upload.py --delete        remove files on the server that no longer exist here (old name: --loeschen)

Access: host, user and target folder are in upload.ini (not in the repo):
    [ftp]
    host = wwwXXX.your-server.de
    benutzer = ...
    ziel = /public_html/kurs
The password is asked for on every run, or read from the environment variable KURS_FTP_PASSWORT.

lib/config.local.php belongs to the server: it is sent only when the server has none, and never
deleted, so an upload from a folder without it (an update bundle) leaves the server's settings alone.
Entry files (*.html, sw.js) go last and deletions come after every upload, so an open browser never
gets a page that names files not yet on the server, nor misses files the old page still names.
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
# Files the server keeps for itself (see above).
NUR_SERVER = {"lib/config.local.php"}


def einstieg_zuletzt(rel: str) -> tuple:
    """Sort key: pages and the service worker after everything they load."""
    name = posixpath.basename(rel)
    return (name.endswith(".html") or name in ("sw.js", "manifest.webmanifest"), rel)


def lokale_dateien(mit_check: bool) -> dict:
    """Path relative to the project (with /) -> (size, modification time)."""
    dateien = {}
    for ordner in ORDNER:
        basis = os.path.join(HIER, ordner)
        if not os.path.isdir(basis):
            sys.exit(f"{ordner}/ is missing. Run ./build.sh first.")
        for wurzel, _, namen in os.walk(basis):
            for name in namen:
                voll = os.path.join(wurzel, name)
                rel = os.path.relpath(voll, HIER).replace(os.sep, "/")
                if rel == "public/class/check.php" and not mit_check:
                    continue
                dateien[rel] = (os.path.getsize(voll), os.path.getmtime(voll))
    return dateien


def entfernte_dateien(ftp: ftplib.FTP_TLS, ziel: str) -> dict:
    """Like lokale_dateien, for the server (via MLSD)."""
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
    """MLSD time stamp (UTC, YYYYMMDDHHMMSS[.sss]) as Unix time; 0 when there is none."""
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
            pass  # exists already
        bekannt.add(stueck)


def main() -> None:
    # English options; the German ones from before keep working.
    probe = "--dry-run" in sys.argv or "--probe" in sys.argv
    mit_check = "--with-check" in sys.argv or "--mit-check" in sys.argv
    loeschen = "--delete" in sys.argv or "--loeschen" in sys.argv

    ini = configparser.ConfigParser()
    if not ini.read(os.path.join(HIER, "upload.ini")):
        sys.exit("upload.ini is missing (see the top of this file).")
    host = ini["ftp"]["host"]
    benutzer = ini["ftp"]["benutzer"]
    ziel = ini["ftp"].get("ziel", "/public_html/kurs").rstrip("/")
    passwort = os.environ.get("KURS_FTP_PASSWORT") or getpass.getpass(f"FTP password for {benutzer}@{host}: ")

    lokal = lokale_dateien(mit_check)
    ftp = ftplib.FTP_TLS(host, timeout=60)
    ftp.login(benutzer, passwort)
    ftp.prot_p()
    ftp.set_pasv(True)
    print(f"Connected to {host}, target {ziel}. Comparing …")
    fern = entfernte_dateien(ftp, ziel)

    neu = sorted((p for p, werte in lokal.items()
                  if (p not in fern if p in NUR_SERVER else muss_hoch(werte, fern.get(p)))), key=einstieg_zuletzt)
    weg = [p for p in sorted(fern) if p not in lokal and p not in NUR_SERVER] if loeschen else []
    print(f"{len(lokal)} files here, {len(fern)} on the server: {len(neu)} to send"
          + (f", {len(weg)} to delete" if loeschen else ""))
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
        print("  deleted", rel)
    ftp.quit()
    print("Done.")


if __name__ == "__main__":
    main()
