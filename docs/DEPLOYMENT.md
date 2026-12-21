# Deployment auf all-inkl

Gebaut und deployt wird ausschließlich in GitHub Actions (`.github/workflows/deploy.yml`), nie vom eigenen Rechner.
Der Workflow startet nach grüner CI auf `main` oder manuell.

## Einmalig einrichten

1. **Document Root** der Domain `singoldstrom.de` im KAS auf das Unterverzeichnis `public/` stellen.
2. **PHP-Version** im KAS auf 8.5 stellen.
3. **MariaDB-Datenbank** im KAS anlegen.
4. **`.env.local`** per FTP ins Projektverzeichnis legen (wird vom Deploy nie überschrieben):

   ```dotenv
   APP_ENV=prod
   APP_SECRET=<32 zufällige Hex-Zeichen>
   DATABASE_URL="mysql://<user>:<passwort>@localhost:3306/<db>?serverVersion=<Version aus dem KAS>&charset=utf8mb4"
   CRON_TOKEN=<openssl rand -hex 32>
   IMPORT_TOKEN=<openssl rand -hex 32, anderer Wert>
   MAILER_DSN=smtp://<user>:<passwort>@<host>:587
   ADMIN_EMAIL=<eigene Adresse>
   ```

   Ohne `CRON_TOKEN`/`IMPORT_TOKEN` in `.env.local` lehnen die internen Endpoints jede Anfrage ab
   (die Defaults in `.env` sind leer, die lokalen Dev-Tokens stehen nur in `.env.dev`).
5. **GitHub Secrets** (Environment `production`): `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `IMPORT_TOKEN`
   (gleicher Wert wie in `.env.local`). Optional als Variablen: `APP_URL`, `FTP_SERVER_DIR`.
6. **Cronjob** im KAS, alle 15 Minuten:
   `https://singoldstrom.de/api/internal/cron/irradiance?token=<CRON_TOKEN>`
   Dazu ein zweiter Cronjob alle 10 Minuten für den Live-Status der Ladepunkte (MobiData BW):
   `https://singoldstrom.de/api/internal/cron/charging?token=<CRON_TOKEN>`
   Dieser Cronjob verdichtet im ersten Lauf nach Mitternacht auch die Statushistorie zur Auslastung.
7. **Wöchentliche Importe** laufen in GitHub Actions und brauchen nur das Secret `IMPORT_TOKEN`:
   `import-mastr.yml` (Sonntag 02:00 UTC), `import-ladesaeulen.yml` (03:00 UTC) und `import-ladetarife.yml`
   (03:30 UTC, Ad-hoc-Tarife von MobiData BW; dauert wegen der Drosselung einige Minuten). Jeder lässt sich unter
   „Actions“ von Hand starten.

## Ablauf eines Deploys

1. `composer install --no-dev`, Vite-Build, `.env.prod` mit `APP_BUILD_ID` (Commit-Hash).
2. FTP-Sync (inkrementell über die Sync-State-Datei der FTP-Deploy-Action).
3. `POST /api/internal/migrate` mit Bearer-Token: führt Doctrine-Migrationen aus und löscht die
   Container-Caches älterer Builds. Jeder Build bekommt über `APP_BUILD_ID` ein eigenes Cache-Verzeichnis
   (`var/cache/prod-<id>`), weil sich ohne SSH kein Cache leeren lässt.
4. Smoke-Test: Startseite, `/api/meta` und `/api/internal/migrate` ohne Token (muss 401 liefern).

## Fehlersuche

- **404 auf `/api/*` mit Apache-Fehlerseite:** `public/.htaccess` fehlt auf dem Server, der Rewrite auf
  `index.php` greift nicht.
- **Leere 500 ohne `var/log/`:** Die App stirbt vor dem Symfony-Boot. Typisch: `.env` fehlt auf dem Server,
  `APP_SECRET` in `.env.local` leer oder falsche PHP-Version.
- **Dateien mit Punkt fehlen (`.env`, `.htaccess`):** Die FTP-Deploy-Action lädt nur Dateien hoch, die laut
  `.ftp-deploy-sync-state.json` auf dem Server geändert sind. Ist diese Datei veraltet, fehlen Dateien dauerhaft.
  Abhilfe: `.ftp-deploy-sync-state.json` per FTP löschen und den Deploy neu starten (lädt dann alles hoch).
- **Fehlermeldung ohne Log:** Kurzzeitig ein Skript in `public/` ablegen, das mit `display_errors` den Kernel
  bootet, Ausgabe abrufen und das Skript **sofort wieder löschen** (es zeigt Pfade und Konfiguration).
- **`Bearer ` ohne `***` im Log des Migrate-Schritts:** Secret `IMPORT_TOKEN` fehlt im Environment `production`.
