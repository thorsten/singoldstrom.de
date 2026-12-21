# singoldstrom.de

Wie viel Sonnenstrom erzeugt Schwabmünchen gerade? Singoldstrom zeigt die geschätzte PV-Erzeugung
der Stadt, den Ausbau von Photovoltaik und Speichern über die Jahre und alle öffentlichen Ladesäulen.

- Backend: Symfony 8 / PHP 8.5, MariaDB, reine JSON-API unter `/api`
- Frontend: React 19, TypeScript, Tailwind CSS 4, Vite (`frontend/`)
- Daten: Marktstammdatenregister und Ladesäulenregister der Bundesnetzagentur, Einstrahlung von Open-Meteo

## Lokal starten

```
make hooks          # Git-Hooks aktivieren: commitlint, schnelle Checks vor dem Commit, make check vor dem Push
make up             # Docker-Umgebung: App http://localhost:8080, Vite :5173, Adminer :8081
make install        # Composer-Abhängigkeiten (npm installiert der node-Service beim Start)
make db-reset       # Dev-Datenbank anlegen und migrieren
make fixtures       # Daten laden: echte Exporte aus var/ (falls vorhanden) oder tests/Fixtures
```

Echte Daten statt Fixtures:

```
make mastr-extract     # MaStR-Gesamtexport laden (ca. 3 GB) und auf Schwabmünchen filtern
make charging-extract  # Ladesäulenregister laden und auf 5 km Umkreis filtern
make fixtures          # beides in die Dev-DB laden, Einstrahlung synthetisch (Klarhimmel)
```

Prüfen wie die CI: `make check` (Mago, Migrationen gegen MariaDB mit `doctrine:schema:validate`, PHPUnit mit Coverage ≥ 80 %, `tsc`, Vitest mit Coverage ≥ 80 %, Vite-Build, Playwright, Lighthouse-Budget).
Einzeln: `make e2e` (Playwright, Desktop und Mobil) und `make lighthouse`. Beide bauen das Frontend nach `frontend/e2e/.build` und starten dafür einen kleinen Testserver mit festen API-Daten (`frontend/e2e/server.mjs`), ohne PHP und Datenbank.
Commit-Nachrichten: `make commitlint MSG=<Datei>` oder `make commitlint FROM=<sha> TO=<sha>`.
Die Hooks (`make hooks`) führen `make precommit` vor jedem Commit und `make check` vor jedem Push aus; sie brauchen laufende Container (`make up`).
Ohne Docker, z. B. in einer Sandbox: `LOCAL=1` an `make` bzw. an `git commit`/`git push` hängen. Nach dem Update einmal `make build` (git und Chromium im node-Image) und `make npm-install` (commitlint, Playwright, Lighthouse CI).

## Dokumentation

- [docs/PLAN.md](docs/PLAN.md) – Projektplan und Phasen
- [docs/DESIGN.md](docs/DESIGN.md) – Layout, Farben, Barrierefreiheit
- [docs/DECISIONS.md](docs/DECISIONS.md) – getroffene Entscheidungen
- [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) – Deployment auf all-inkl, Secrets, Cronjob
