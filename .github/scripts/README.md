# GitHub-Actions-Skripte

Hilfsskripte für die Workflows in `.github/workflows/`. Die Qualitäts-Gates liegen nicht hier,
sondern in `scripts/quality/` (Liste: `scripts/quality/gates.yaml`, Läufer:
`python3 scripts/quality/run_gates.py --tier N`).

## upload-dockerhub-logo.sh

Setzt Logo und Beschreibung (Overview-Tab) des Docker-Hub-Repositories.

```bash
.github/scripts/upload-dockerhub-logo.sh <username> <repository> <token> <logo-file> <readme-file>
```

| Parameter | Bedeutung | Vorgabe |
|---|---|---|
| `username` | Docker-Hub-Benutzer (Pflicht) | |
| `repository` | Repository-Name | `little-isms-helper` |
| `token` | Docker-Hub-Access-Token (Pflicht) | |
| `logo-file` | Pfad zum Logo | `public/logo-512.png` |
| `readme-file` | Datei für die Beschreibung | `README.md` |

Das Skript braucht `curl` und `jq`. Es beendet sich auch bei einem Upload-Fehler mit Exit 0
(nur ein fehlendes Token oder Logo bricht ab), damit ein Docker-Hub-Problem keinen Release stoppt.

**Aufruf in CI:** Job "Docker Build & Push" in `.github/workflows/ci.yml`, Schritt "Upload Logo & README
to Docker Hub", nur bei einem Tag `v*` (nicht bei einem Push auf `main`). Der Schritt läuft mit
`continue-on-error`. Die Secrets heißen `DOCKERHUB_USERNAME` und `DOCKERHUB_TOKEN`.

Siehe auch [`docs/setup/DOCKER_HUB.md`](../../docs/setup/DOCKER_HUB.md).
