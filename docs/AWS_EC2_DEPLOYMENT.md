# AWS EC2 deployment (Module 4)

Follow these steps in order. Each step lists the screenshot to take for the README and the report.

## 1. Launch the instance

AWS Console → **EC2** → **Launch instance**:

| Setting | Value |
|---|---|
| Name | `covertype-devops` |
| AMI | Ubuntu Server 24.04 LTS (64-bit x86) |
| Instance type | `t3.small` (2 vCPU, 2 GiB). `t2.micro` / `t3.micro` (free tier) also works but builds are slower |
| Key pair | Create new → `covertype-key`, type RSA, format `.pem` → the browser downloads it. Keep it private, never commit it |
| Storage | 20 GiB gp3 |
| Network | default VPC, auto-assign public IP **enabled** |

📸 Screenshot: instance summary (instance ID, type, public IPv4, state *Running*).

## 2. Security group (least privilege)

Create the security group `covertype-sg` with **only** these inbound rules:

| Type | Port | Source | Why |
|---|---|---|---|
| SSH | 22 | **My IP** (your address /32) | administration only from your computer |
| HTTP | 80 | 0.0.0.0/0 | the Angular site and `/api` through Nginx |
| HTTPS | 443 | 0.0.0.0/0 | reserved for TLS (Let's Encrypt) |
| Custom TCP | 8080 | **My IP** | direct PHP API access for testing (optional) |

Outbound: allow all (default). No database port is exposed: the MariaDB container is reachable only from the PHP container on the Docker bridge network.

📸 Screenshot: the *Inbound rules* tab.

## 3. Connect with SSH

```powershell
# Windows PowerShell, in the folder with the key
icacls covertype-key.pem /inheritance:r /grant:r "$($env:USERNAME):R"
ssh -i covertype-key.pem ubuntu@<EC2-PUBLIC-IP>
```

## 4. Install Docker and start the stack (one script)

```bash
curl -fsSL https://raw.githubusercontent.com/<github-user>/<repo>/main/deploy/ec2-setup.sh -o ec2-setup.sh
bash ec2-setup.sh https://github.com/<github-user>/<repo>.git
```

The script installs Docker Engine and the Compose plugin from Docker's official repository, clones the repository,
writes `.env` with the instance's public IP in `CORS_ORIGINS`, runs `docker compose up -d --build`, and checks `/api/health`.

Then log out and in again (`exit`, then ssh again) so your user can run `docker` without `sudo`.

📸 Screenshots: `docker --version`, `docker compose version`, `docker compose ps`.

## 5. Verify from the internet

From your own computer (not the EC2 shell):

```powershell
curl.exe http://<EC2-PUBLIC-IP>/api/health
curl.exe http://<EC2-PUBLIC-IP>/api/cover-types
```

Open `http://<EC2-PUBLIC-IP>/` in a browser: register, log in, predict, save a submission, view *My submissions*.

📸 Screenshots: browser with the public IP in the address bar (home page + a prediction result), and the curl output.

Optional: run the full E2E suite against the live server from any Linux/Git Bash shell with jq:

```bash
bash tests/e2e/e2e.sh http://<EC2-PUBLIC-IP> http://<EC2-PUBLIC-IP>:8080
```

## 6. Ansible across all containers (Module 5)

On the EC2 instance:

```bash
cd ~/covertype
bash ansible/run_playbook.sh
```

It installs Ansible (pipx), the `community.docker` collection, then runs `ansible/install_monitoring.yml` twice.
Run 1 shows `changed` for all three containers. Run 2 must show `changed=0` (idempotent). The log is saved in
`ansible/logs/`; copy it into the repository as evidence.

📸 Screenshot: the PLAY RECAP of both runs.

## 7. Automatic deployment from GitHub Actions (optional)

GitHub repository → Settings → Secrets and variables → Actions → *New repository secret*:

| Secret | Value |
|---|---|
| `EC2_HOST` | the public IP or DNS name |
| `EC2_USER` | `ubuntu` |
| `EC2_SSH_KEY` | the full contents of `covertype-key.pem` |

From then on every push to `main` runs `integration-e2e.yml`. **Only if all E2E checks pass** does the
`deploy-ec2` job SSH in, pull `main` and restart the stack. Note: with the SSH rule restricted to *My IP*,
GitHub's runners cannot reach port 22. Either keep deploying by hand (step 4 re-run: `git pull && docker compose up -d --build`)
or temporarily widen the SSH rule while demonstrating automatic deployment, then restrict it again.

## 8. Costs and clean-up

Stop the instance when not demonstrating it (EC2 → Instance state → Stop). After grading: terminate it and delete
the key pair and the security group, so nothing keeps billing.
