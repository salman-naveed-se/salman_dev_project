# Lab requirement coverage

Status: ✅ done and tested locally · 🟡 built, needs an action from the student (account, screenshot, value) · ⬜ not done

## Capstone project (DevOps_Lab_SemesterVII_Project_Final.pdf)

### Module 1: Source control & separate CI (20%)
| Requirement | Status | Where |
|---|---|---|
| PHP backend, Angular frontend, dataset, Ansible, paper in one structured monorepo | ✅ | repository root |
| Dataset in repo (CSV), data dictionary, preprocessing script | ✅ | `dataset/` |
| Branching `main`, `develop`, `feature/*` | 🟡 | created when the repo is pushed to GitHub |
| `backend-ci.yml`: checkout, PHP, `composer install`, `php -l`, PHPStan, PHPUnit, archive artifacts, backend paths only | ✅ | `.github/workflows/backend-ci.yml` |
| `frontend-ci.yml`: checkout, Node, `npm ci`, ESLint/TS lint, unit tests, production build, frontend paths only | ✅ | `.github/workflows/frontend-ci.yml` |
| Strict failure isolation | ✅ | separate workflows + `paths:` filters |
| Green CI screenshots | 🟡 | after first push |

### Module 2: Docker & Compose (20%)
| Requirement | Status | Where |
|---|---|---|
| PHP Dockerfile (PHP 8.6 + Apache + Composer deps) + `.dockerignore` | ✅ | `backend-php/Dockerfile` |
| Angular Dockerfile (multi-stage, Nginx) + `.dockerignore` | ✅ | `frontend/Dockerfile` |
| Semantic tags `1.0.0` + `latest` | ✅ | `compose.yaml` (`APP_VERSION`), CI `publish-images` job |
| Runtime config through `.env` (ports, CORS, database credentials) | ✅ | `.env.example` |
| Database handled by PHP (PDO) in its own container | ✅ | `db` service (MariaDB 11.4), `backend-php/src/Repository/Database.php` |
| `compose.yaml`, custom bridge network, ports, single command | ✅ | `docker compose up -d --build` |
| `docker compose ps` output | 🟡 | after installing Docker |

### Module 3: Integration & combined E2E (20%)
| Requirement | Status | Where |
|---|---|---|
| REST API + CORS across containers | ✅ | `backend-php/src/App.php`, `frontend/nginx/default.conf.template` |
| Registration/login, catalog list + details, inference, result submission | ✅ | API + Angular pages |
| `integration-e2e.yml` starts all containers and runs E2E tests | ✅ | 45 checks in `tests/e2e/e2e.sh` (43 passed locally against PHP + a MySQL-compatible server + built Angular; the 2 database-row checks need Docker) |
| Deployment blocked on E2E failure | ✅ | `needs: e2e` on publish/deploy jobs |
| UI screenshots | 🟡 | after Docker / EC2 |

### Module 4: AWS EC2 (20%)
| Requirement | Status | Where |
|---|---|---|
| EC2 Ubuntu, SSH key pair, Docker Engine + Compose plugin | 🟡 | `docs/AWS_EC2_DEPLOYMENT.md`, `deploy/ec2-setup.sh` |
| Least-privilege security group | 🟡 | rule table in the guide |
| Public URL working | 🟡 | needs the AWS account |

### Module 5: Ansible & paper (20%)
| Requirement | Status | Where |
|---|---|---|
| `ansible/inventory.ini` targeting all containers (community.docker.docker) | ✅ | `ansible/` |
| Idempotent `install_monitoring.yml` installing + verifying tools in every container | ✅ | `ansible/install_monitoring.yml` |
| Playbook output log | 🟡 | run `bash ansible/run_playbook.sh` on EC2 |
| LaTeX manuscript in a journal template (IEEEtran) with the reproducibility section | ✅ | `paper/main.tex`, `paper/refs.bib` |
| Compiled PDF in repo | ✅ | `paper/Journal_Manuscript.pdf` (12 pages, 20 references) |
| EC2 measurements in the paper | 🟡 | the paper reports local measurements; add EC2 numbers after deployment |
| UI screenshots (local run) | ✅ | `docs/screenshots/`, project report in `docs/` |

### README sections 1-6
✅ All six sections are written in `README.md`; screenshots and the EC2 IP are marked *(add)*.

## Lab 13 (Angular + backend + Docker + GitHub Actions)
| Requirement | Status |
|---|---|
| Angular app calling a backend REST API and showing the response | ✅ (backend is PHP instead of Flask, as the capstone requires) |
| Dockerfiles + `.dockerignore` for both tiers, Compose for both | ✅ |
| One root Git repo with `.gitignore`, pushed to GitHub | 🟡 push pending |
| GitHub Actions Docker build | ✅ inside `integration-e2e.yml` (`docker compose up --build`) |

## ML full-stack CI/CD manual (model → API → Angular → CI → Pages)
| Stage | Status |
|---|---|
| 1-5 Model inventory, packaging, sample payload, direct inference check | ✅ `research/train_model.py` exports models + `parity.json`; PHP parity test |
| 6-7 REST API + local tests | ✅ PHP API + 31 PHPUnit tests (Flask replaced by PHP) |
| 8-10 Angular form connected end to end | ✅ predict page with validated 12-field form |
| 11-12 Root Git repo + GitHub remote | 🟡 push pending |
| 13 Automated backend tests + Angular build | ✅ backend-ci / frontend-ci |
| 14 GitHub Pages (static Angular) | ✅ optional `pages` job (set repo variable `ENABLE_PAGES=true`) |
| 15 Validate, document, submit | ✅ README / 🟡 screenshots |

## Lab 2 (dataset + paper reproduction)
| Requirement | Status |
|---|---|
| Dataset ≥ 35 columns and ≥ 100,000 rows | ✅ 55 columns × 581,012 rows |
| Paper after 2020 on the same dataset | ✅ Muhamediyeva et al., Proc. SPIE 13065, 2024 (confirm with the instructor that SPIE proceedings are accepted) |
| Identify the paper's models and their performance | 🟡 models: decision tree + naive Bayes; type the paper's reported metrics into `research/paper_baseline.json` |
| Implement the same models and compare metrics (accuracy, precision, recall, F1, ROC-AUC, confusion matrix) | ✅ `research/train_model.py`, `research/results/`, `paper/figures/confusion_matrix.png` |
