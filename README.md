# Forest Cover Type: Reproducible PHP + Angular DevOps Research Platform

BSSE Semester VII (Fall 2026) DevOps capstone: *End-to-End Multi-Technology DevOps & Reproducible Research*.

A research model for forest cover type classification is served by a **PHP 8.6 REST API**, used through an
**Angular 22** web app, packaged with **Docker Compose**, tested by **three GitHub Actions pipelines**, hosted on
**AWS EC2**, configured with **Ansible**, and written up as an **IEEE LaTeX paper**.

| Item | Where |
|---|---|
| Repository | https://github.com/salman-naveed-se/salman_dev_project |
| Live application | `http://<EC2-PUBLIC-IP>/` *(add after deployment)* |
| Paper (PDF) | [`paper/Journal_Manuscript.pdf`](paper/Journal_Manuscript.pdf) (12 pages, IEEE format, 20 references) |
| Dataset | [`dataset/`](dataset/README.md) |
| Pipelines | [`backend-ci.yml`](.github/workflows/backend-ci.yml), [`frontend-ci.yml`](.github/workflows/frontend-ci.yml), [`integration-e2e.yml`](.github/workflows/integration-e2e.yml) |
| AWS guide | [`docs/AWS_EC2_DEPLOYMENT.md`](docs/AWS_EC2_DEPLOYMENT.md) |
| Lab requirement checklist | [`docs/LAB_COVERAGE.md`](docs/LAB_COVERAGE.md) |

---

## 1. Research contribution & dataset

**Title:** Hydrology-Relative Distance Features for Forest Cover Type Classification with Parity-Verified, Python-Free Model Serving on a Reproducible PHP and Angular DevOps Platform

**Problem.** Predict which of 7 tree cover types grows on a 30 m × 30 m land cell from cartographic data only
(elevation, slope, distances to water, roads and fire points, wilderness area, soil type), without a field survey.

**Baseline paper.** D. T. Muhamediyeva, L. U. Safarova, S. S. Nabiyeva, "Solving the problem of classifying forest cover types
based on soil characteristics," *Proc. SPIE* 13065, 2024. https://doi.org/10.1117/12.3024969 (decision tree, naive Bayes).

**Novel contribution.** A decision tree trained on 8 engineered distance features (Euclidean distance to water,
elevation above water, sums and absolute differences of the water/road/fire distances), and a Python-free deployment:
the fitted models are exported to JSON and executed **inside PHP** with probabilities identical to scikit-learn (tested).

**Dataset.** UCI Covertype, 581,012 rows × 55 columns (≥ 100k rows, ≥ 35 columns as required by Lab 2). Details, data dictionary
and preprocessing: [`dataset/README.md`](dataset/README.md).

**Results** (stratified 80/20 split, `random_state=42`, 116,203 test cells, weighted averages; from
[`research/results/model_results.csv`](research/results/model_results.csv)):

| Model | Accuracy | Precision | Recall | F1 | ROC-AUC | Leaves |
|---|---:|---:|---:|---:|---:|---:|
| Paper: decision tree | *enter* | *enter* | *enter* | *enter* | *enter* | |
| Decision tree (our reproduction) | 0.9389 | 0.9389 | 0.9389 | 0.9389 | 0.9506 | 23,956 |
| Gaussian naive Bayes (our reproduction) | 0.4598 | 0.6463 | 0.4598 | 0.4176 | 0.7810 | |
| **Proposed: decision tree + engineered distances** | **0.9531** | **0.9531** | **0.9531** | **0.9531** | **0.9624** | **17,998** |

The proposed model cuts the error rate from 6.11% to 4.69% (−23%) with 25% fewer leaves.

Further evidence ([`research/results/experiments.json`](research/results/experiments.json), produced by `research/experiments.py`):

* **Ablation:** elevation above water alone gives 94.47%; all six pairwise features 94.83%; all eight 95.31%. Euclidean distance to water alone does not help (93.84%).
* **Balance:** macro-F1 0.9034 → 0.9180, balanced accuracy 0.9038 → 0.9167; F1 improves for 6 of 7 classes (not for the rarest, Cottonwood/Willow).
* **Stability:** on five other stratified splits 94.01% ± 0.12 → 95.42% ± 0.07 (gain +1.32 to +1.60 points every time).
* **Significance:** McNemar χ² = 322.3 (p < 0.001) on the shared test set.
* **PHP = Python:** `research/parity_check.py` sends all 700 catalog records to the running API for all three models: 2,100 / 2,100 classes equal, largest probability difference 5·10⁻⁵ ([`research/results/parity.json`](research/results/parity.json)).
Confusion matrix: [`paper/figures/confusion_matrix.png`](paper/figures/confusion_matrix.png).
The paper's own numbers go in [`research/paper_baseline.json`](research/paper_baseline.json) (left `null`, never guessed); the app then shows the differences automatically.

## 2. Multi-technology architecture

```
                         AWS EC2 (Ubuntu 24.04) · Docker Compose · bridge network "covertype-net"
 Browser ──HTTP :80──►  ┌──────────────────────────┐   /api/*   ┌───────────────────────────────┐
                        │ frontend (Nginx 1.29)    │ ─────────► │ backend (PHP 8.6 + Apache)    │
                        │ Angular 22 SPA           │            │ REST API, Composer, PSR-4     │
                        │ config.json from env     │            │ ├─ auth: register/login/token │
                        └──────────────────────────┘            │ ├─ catalog: 7 types, 700 rows │
 Angular dev server :4200 ──CORS──► :8080 ─────────────────────►│ ├─ inference: DT, NB, proposed│
                                                                │ └─ submissions ─► db (MariaDB)│
                                                                └───────────────────────────────┘
 research/train_model.py (scikit-learn) ──exports──► backend-php/models/*.json ──executed by──► PHP
```

* **Angular → PHP.** In Docker/EC2 the browser calls `/api/...` on the same origin; Nginx proxies it to the `backend`
  service over the bridge network. With `ng serve` (port 4200) the browser calls `http://localhost:8080` directly and the PHP API
  answers with CORS headers for origins listed in `CORS_ORIGINS`.
* **PHP → database.** Users, login tokens and saved submissions live in the `db` container (MariaDB 11.4, MySQL-compatible).
  `Database.php` connects with PDO (`pdo_mysql`) over the bridge network, creates the tables on first start, and uses prepared
  statements everywhere. PHPUnit runs the same code against in-memory SQLite, so CI needs no database server.
* **PHP → research model.** No Python at runtime: `DecisionTree.php` walks the exported tree, `GaussianNaiveBayes.php` evaluates the
  Gaussian likelihoods, `FeatureBuilder.php` builds the same 62 features as Python. `ModelParityTest` proves the probabilities match.

### REST API

| Method | Path | Auth | Purpose |
|---|---|---|---|
| GET | `/api/health` | | status, PHP version, loaded models |
| POST | `/api/auth/register` | | `{name, email, password}` → 201 |
| POST | `/api/auth/login` | | `{email, password}` → `{token, user}` |
| GET | `/api/auth/me` · POST `/api/auth/logout` | Bearer | current user / revoke token |
| GET | `/api/cover-types` · `/api/cover-types/{id}` | | catalog list / detail with statistics |
| GET | `/api/records?cover_type=&page=&per_page=` · `/api/records/{id}` | | dataset records list / detail |
| GET | `/api/models` · `/api/results` | | model metadata / metrics + paper comparison |
| POST | `/api/predict` | | 10 numbers + `Wilderness_Area` (0-3) + `Soil_Type` (0-39) + optional `model` |
| POST | `/api/submissions` · GET `/api/submissions[/{id}]` | Bearer | save / list the user's prediction results |

## 3. Running it

### With Docker (one command)

**Windows shortcut:** start Docker Desktop, then double-click `run-project.bat`. It creates `.env`, starts all three containers,
saves the `docker compose ps` output in `docs/evidence/` and pushes the repository to GitHub.

```powershell
Copy-Item .env.example .env          # Linux/macOS: cp .env.example .env
docker compose up -d --build
docker compose ps
```

Open http://localhost (app) and http://localhost:8080/api/health (API). Stop with `docker compose down`.

Three containers start on the bridge network `covertype-net`: `covertype-frontend` (Nginx + Angular), `covertype-backend`
(PHP + Apache) and `covertype-db` (MariaDB 11.4, MySQL-compatible). PHP connects with **PDO (`pdo_mysql`)** using the
credentials from `.env` and creates the tables (`users`, `tokens`, `submissions`) on first start. Look inside the database:

```powershell
docker compose exec db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -e "SHOW TABLES; SELECT id, name, email FROM users;"'
```
Images are tagged with the semantic version from `.env`: `covertype/backend-php:1.0.0`, `covertype/frontend:1.0.0`
(CI also pushes `:1.0.0` and `:latest` to GHCR).

| Variable | Default | Meaning |
|---|---|---|
| `APP_VERSION` | `1.0.0` | image tag and version shown by `/api/health` |
| `FRONTEND_PORT` / `BACKEND_PORT` | `80` / `8080` | host ports |
| `CORS_ORIGINS` | `http://localhost:4200,http://localhost` | browser origins allowed to call the API directly |
| `API_BASE_URL` | *(empty)* | API base for the browser; empty = same origin via Nginx |
| `TOKEN_TTL_SECONDS` | `86400` | login session lifetime |
| `DB_NAME` / `DB_USER` / `DB_PASSWORD` / `DB_ROOT_PASSWORD` | see `.env.example` | database credentials (change the passwords) |

### Without Docker (development)

```powershell
# 1. Research (Python 3.11-3.13)
python -m venv .venv; .\.venv\Scripts\Activate.ps1
pip install -r research/requirements.txt
python dataset/preprocess.py           # downloads + cleans the dataset
python research/train_model.py          # trains, evaluates, exports models for PHP
python research/experiments.py          # ablation, per-class, depth, splits, McNemar + paper figures
python research/parity_check.py http://localhost:8080   # Python vs running PHP API on 700 records
python -m unittest discover -s research -v

# 2. PHP API on :8080 (PHP 8.4+ with pdo_sqlite, Composer 2). Without Docker it uses a local SQLite file;
#    set DB_DRIVER=mysql + DB_HOST/DB_NAME/DB_USER/DB_PASSWORD to use a MySQL server instead.
cd backend-php
composer install
composer test                           # PHPUnit
vendor/bin/phpstan analyse              # static analysis
php -S localhost:8080 -t public public/index.php

# 3. Angular on :4200 (Node 22+)
cd ../frontend
npm ci
npx ng serve                            # http://localhost:4200
npx ng lint; npx ng test --watch=false; npx ng build
```

## 4. Decoupled & combined CI/CD

| # | Workflow | Trigger | Steps |
|---|---|---|---|
| 1 | `backend-ci.yml` | changes in `backend-php/**` only | setup PHP 8.6 → `composer validate` → `composer install` → `php -l` → PHPStan → PHPUnit (31 tests, JUnit report) → archive build artifact |
| 2 | `frontend-ci.yml` | changes in `frontend/**` only | setup Node 26 → `npm ci` → ESLint → `tsc` → Vitest unit tests → production build → archive bundle |
| 3 | `integration-e2e.yml` | push to `main`/`develop`, PR to `main` | `docker compose up -d --build --wait` → 45 curl/jq E2E assertions (`tests/e2e/e2e.sh`) → **only if green:** push images `:1.0.0`/`:latest` to GHCR, deploy to EC2, optional GitHub Pages |

Failure isolation: pipelines 1 and 2 use `paths:` filters and separate workflow files, so a PHP failure is reported only
in *Backend CI* and never marks *Frontend CI* as passed or failed. Deployment jobs declare `needs: e2e`.

Branching: `main` (release) ← `develop` (integration) ← `feature/*` (work). CI runs on all three.

**Evidence** *(add screenshots after the first push)*: `docs/screenshots/backend-ci.png`, `frontend-ci.png`, `integration-e2e.png`.

## 5. AWS EC2 & Ansible proof of work

Step-by-step guide: [`docs/AWS_EC2_DEPLOYMENT.md`](docs/AWS_EC2_DEPLOYMENT.md). One script installs Docker and starts the stack:
[`deploy/ec2-setup.sh`](deploy/ec2-setup.sh).

| Item | Value *(fill after deployment)* |
|---|---|
| Instance | `t3.small`, Ubuntu 24.04 LTS, 20 GiB gp3, region … |
| Public URL | `http://<EC2-PUBLIC-IP>/` |
| Security group inbound | 22/tcp from my IP · 80/tcp 0.0.0.0/0 · 443/tcp 0.0.0.0/0 · 8080/tcp from my IP |

**Ansible.** [`ansible/inventory.ini`](ansible/inventory.ini) targets all three running containers through the
`community.docker.docker` connection plugin; [`ansible/install_monitoring.yml`](ansible/install_monitoring.yml) installs and verifies
`curl`, `htop` and `net-tools` (apt in the PHP and database containers, apk in the Nginx container) in one run, and is idempotent
(second run: `changed=0`). Run it on the EC2 host with `bash ansible/run_playbook.sh`; the log is saved in `ansible/logs/`.

**Evidence** *(add)*: `docs/screenshots/ec2-instance.png`, `security-group.png`, `live-app.png`, `ansible-recap.png`.

## 6. Research manuscript

* LaTeX source (IEEE conference template, `IEEEtran`): [`paper/main.tex`](paper/main.tex), [`paper/refs.bib`](paper/refs.bib), [`paper/figures/`](paper/figures)
* Compiled PDF: [`paper/Journal_Manuscript.pdf`](paper/Journal_Manuscript.pdf) (12 pages, 20 references)
* Project report with application screenshots: [`docs/DevOps_Project_Report_Salman_Naveed.docx`](docs/DevOps_Project_Report_Salman_Naveed.docx); screenshots in [`docs/screenshots/`](docs/screenshots)
* Includes the required section *System Architecture, DevOps Pipeline & Reproducibility*.
* Target venue: *IEEE conference proceedings (IEEEtran template)*; change if your instructor names another journal.

## Repository layout

```
backend-php/         PHP 8.6 API: src/, public/, tests/ (PHPUnit), models/ (exported), data/, Dockerfile, .dockerignore
frontend/            Angular 22 app: src/, nginx/, Dockerfile, .dockerignore, unit tests, ESLint
dataset/             Covertype data (csv.gz + sample), data dictionary, preprocess.py
research/            train_model.py, experiments.py, parity_check.py, utils.py, tests, results/, paper_baseline.json
ansible/             inventory.ini, install_monitoring.yml, run_playbook.sh
deploy/              ec2-setup.sh
tests/e2e/           e2e.sh (full-stack quality gate)
paper/               LaTeX manuscript + figures (+ compiled PDF)
docs/                AWS guide, lab coverage checklist, screenshots
.github/workflows/   backend-ci.yml, frontend-ci.yml, integration-e2e.yml
compose.yaml         Multi-container orchestration
.env.example         Documented environment variables (no secrets)
```

## Limitations

* HTTP only on EC2 (port 443 is open for a future TLS certificate).
* One database container on the same host: no replication or automated backups yet.
* GitHub Pages (optional) can only show the static UI: the browser blocks calls from HTTPS Pages to an HTTP EC2 API.
