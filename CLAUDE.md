# SingoldStrom

Energie-Dashboard für Schwabmünchen (PV-Erzeugung, Ausbau, Ladesäulen). Der Plan liegt in `docs/PLAN.md`.
Arbeite die Phasen dort der Reihe nach ab und hake erledigte Punkte ab.
Das Layout ist in `docs/DESIGN.md` festgelegt (Stadtfarben, Hell/Dunkel, Typo, Seitenaufbau); halte dich daran.
Referenz-Entwurf: https://claude.ai/artifact/TqMYX26Dc2648xqXcpntz9

## Stack
- Backend: Symfony 8, PHP 8.5, Doctrine, MariaDB. Reine JSON-API unter `/api`.
- Frontend: React 19, TypeScript (strict), Tailwind CSS 4, Vite in `frontend/`, Build nach `public/build` (pentatrion/vite-bundle).
- Lokal: Docker Compose (`compose.yaml`, `make help` zeigt alle Befehle). App unter http://localhost:8080, Vite unter :5173, Adminer unter :8081.
- Hosting: all-inkl, **nur FTP, kein SSH**. Cronjobs bei all-inkl rufen URLs auf; schwere Arbeit (MaStR-Export) läuft in GitHub Actions.

## Regeln
- Sprache in UI und Doku: Deutsch. Code, Bezeichner und Commits: Englisch.
- Commits nach **Conventional Commits**: `<type>(<scope>): <description>`, Beschreibung im Imperativ, klein geschrieben, ohne Punkt.
  - Typen: `feat`, `fix`, `docs`, `style`, `refactor`, `perf`, `test`, `build`, `ci`, `chore`, `revert`
  - Scopes: `api`, `import`, `mastr`, `charging`, `estimation`, `frontend`, `ui`, `docker`, `deploy`, `deps`
  - Breaking Changes mit `!` und `BREAKING CHANGE:` im Body
  - Keine `Co-Authored-By`-Zeile und kein „Generated with Claude Code“ in Commits oder PR-Beschreibungen.
  - Ein Commit pro logischer Änderung. Der Hook `.githooks/commit-msg` prüft mit commitlint und `commitlint.config.mjs`, also mit denselben Regeln wie die CI. Nur die Scopes oben sind erlaubt, sonst keinen Scope angeben.
- Testabdeckung mindestens 80 %, sowohl Backend (PHPUnit 13) als auch Frontend (Vitest). Die CI bricht darunter ab.
- Lokal läuft alles, was die CI prüft, bevor es dort landet. Die Git-Hooks (`make hooks`) erzwingen das für Menschen und Agenten:
  - `commit-msg`: commitlint
  - `pre-commit`: `make precommit` (Mago lint, format, analyze, `tsc --noEmit`)
  - `pre-push`: commitlint über die neuen Commits und `make check` (zusätzlich Migrationen gegen MariaDB mit `doctrine:schema:validate`, PHPUnit und Vitest mit Coverage ≥ 80 %, Vite-Build, Playwright mit `make e2e` und das Lighthouse-Budget mit `make lighthouse`)
- Agenten führen diese Checks selbst aus: `make precommit` vor jedem Commit, `make check` und commitlint vor jedem Merge, Push oder „fertig“. Kommt ein neuer Check in `.github/workflows/ci.yml` dazu, gehört er auch in `make check`.
- Kann ein Check in der Umgebung nicht laufen (z. B. MariaDB oder Docker in einer Sandbox), ihn mit dem nächstbesten Ersatz ausführen und im Bericht ausdrücklich nennen, was nicht geprüft wurde. `--no-verify` nur in diesem Fall und nie stillschweigend.
- Im Frontend kein `any`.
- Gebaut wird ausschließlich in GitHub Actions (Composer ohne Dev-Pakete, Vite-Build). Deployment per FTP auf all-inkl aus der Action, nie manuell vom Rechner.
- Externe HTTP-Calls (Open-Meteo, Downloads) in Tests immer mocken.
- MaStR-Daten: Einzelne Anlagen auf Karten nur zeigen, wenn der Betreiber keine natürliche Person ist oder es sich um PV-Freifläche, Wasserkraft oder Batteriespeicher handelt (siehe Phase 11 in `docs/PLAN.md`); alles andere nur aggregiert je Ortsteil. Keine personenbezogenen Daten speichern.
- Keine Cookies, kein Tracking, keine Drittanbieter-Skripte, keine extern geladenen Fonts. Kein Stadtlogo oder -wappen; Footer-Hinweis „kein offizielles Angebot der Stadt“.
- Interne Endpoints (`/api/internal/*`) nur mit Token; Tokenvergleich mit `hash_equals`.
- Annahmen der Ertragsschätzung (Performance Ratio, Fallback-Ausrichtung) liegen in der Config und werden auf `/methodik` angezeigt.
- Quellenangaben (MaStR, Ladesäulenregister, Open-Meteo) immer im Footer.
