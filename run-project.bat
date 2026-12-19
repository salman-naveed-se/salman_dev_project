@echo off
rem One-click helper for Windows: starts the whole stack in Docker Desktop and pushes the project to GitHub.
rem Safe to run again: it only rebuilds, commits new changes and pushes.
setlocal
cd /d "%~dp0"
title Covertype DevOps project

echo.
echo === 1/4 Checking tools ===
if not exist .github\workflows\backend-ci.yml goto noworkflows
where git >nul 2>&1
if errorlevel 1 goto nogit
docker info >nul 2>&1
if errorlevel 1 goto nodocker
if not exist .env copy .env.example .env >nul
rem Port 8080 is often taken on this PC (for example by Jenkins), so the API uses 8090 locally. .env is not pushed to GitHub.
powershell -NoProfile -Command "(Get-Content .env) -replace '^BACKEND_PORT=.*','BACKEND_PORT=8090' | Set-Content .env"

echo.
echo === 2/4 Building and starting the containers: frontend, backend-php, db ===
docker compose up -d --build --wait
if errorlevel 1 goto dockerfail
if not exist docs\evidence mkdir docs\evidence
docker compose ps
docker compose ps > docs\evidence\docker-compose-ps.txt
curl -s http://localhost:8090/api/health > docs\evidence\api-health.json
type docs\evidence\api-health.json
echo.
echo App:  http://localhost        API:  http://localhost:8090/api/health

echo.
echo === 3/4 Git commit ===
if not exist .git git init -b main
git config user.email >nul 2>&1
if errorlevel 1 goto askidentity
:commit
git add -A
git diff --cached --quiet
if errorlevel 1 git commit -m "Capstone: PHP API with database container, Angular UI, Docker Compose, CI/CD, Ansible, paper"

echo.
echo === 4/4 Push to GitHub ===
git remote get-url origin >nul 2>&1
if not errorlevel 1 goto push
where gh >nul 2>&1
if errorlevel 1 goto askurl
gh auth status >nul 2>&1
if errorlevel 1 goto askurl
gh repo create semester-research-devops --public --source . --remote origin
if errorlevel 1 goto askurl
goto push

:askurl
echo.
echo Your browser will open GitHub. Create an EMPTY repository named  semester-research-devops
echo - do NOT tick README, .gitignore or license - then copy its URL and paste it here.
start "" https://github.com/new
set /p REPO_URL=Repository URL, for example https://github.com/yourname/semester-research-devops.git : 
git remote add origin %REPO_URL%

:push
git push -u origin main
if errorlevel 1 goto pushfail
git branch -f develop main
git push -u origin develop
echo.
echo DONE. Open the repository on GitHub and look at the Actions tab: three workflows should turn green.
start "" http://localhost
pause
exit /b 0

:askidentity
set /p GIT_NAME=Your name for the commits: 
set /p GIT_EMAIL=Your GitHub email: 
git config user.name "%GIT_NAME%"
git config user.email "%GIT_EMAIL%"
goto commit

:noworkflows
echo The folder .github\workflows is missing here, so GitHub Actions would not run.
echo Extract the full project zip again and run this file from the extracted folder.
pause
exit /b 1

:nogit
echo Git is not installed. Install it from https://git-scm.com/download/win and run this file again.
pause
exit /b 1

:nodocker
echo Docker Desktop is not running. Start Docker Desktop, wait for "Engine running", then run this file again.
pause
exit /b 1

:dockerfail
echo.
echo The containers did not start. Last log lines:
docker compose logs --tail 40
echo.
echo If the message says port 80 is already in use, open .env and set FRONTEND_PORT=8081, then run this file again.
pause
exit /b 1

:pushfail
echo.
echo Push failed. Check the repository URL with:  git remote -v   then run this file again.
pause
exit /b 1
