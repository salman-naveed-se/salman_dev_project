#!/usr/bin/env bash
# Run ONCE on a fresh Ubuntu 24.04 EC2 instance (as the default "ubuntu" user):
#   curl -fsSL https://raw.githubusercontent.com/<you>/<repo>/main/deploy/ec2-setup.sh -o ec2-setup.sh
#   bash ec2-setup.sh https://github.com/<you>/<repo>.git
# Installs Docker Engine + Compose plugin (official Docker apt repo), clones the project,
# writes .env with this instance's public IP, and starts the stack.
set -euo pipefail
REPO_URL="${1:?Usage: bash ec2-setup.sh <git repository URL>}"
APP_DIR="$HOME/covertype"

echo "== 1/5 Docker Engine + Compose plugin"
if ! command -v docker >/dev/null; then
  sudo apt-get update -qq
  sudo apt-get install -y -qq ca-certificates curl git
  sudo install -m 0755 -d /etc/apt/keyrings
  sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
  sudo chmod a+r /etc/apt/keyrings/docker.asc
  echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
    | sudo tee /etc/apt/sources.list.d/docker.list >/dev/null
  sudo apt-get update -qq
  sudo apt-get install -y -qq docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
  sudo usermod -aG docker "$USER"
fi
sudo systemctl enable --now docker
sudo docker --version
sudo docker compose version

echo "== 2/5 Project source"
if [ -d "$APP_DIR/.git" ]; then git -C "$APP_DIR" pull --ff-only; else git clone "$REPO_URL" "$APP_DIR"; fi
cd "$APP_DIR"

echo "== 3/5 Environment (.env)"
TOKEN=$(curl -fsS -X PUT http://169.254.169.254/latest/api/token -H "X-aws-ec2-metadata-token-ttl-seconds: 60")
PUBLIC_IP=$(curl -fsS -H "X-aws-ec2-metadata-token: $TOKEN" http://169.254.169.254/latest/meta-data/public-ipv4)
cp -n .env.example .env
sed -i "s#^CORS_ORIGINS=.*#CORS_ORIGINS=http://localhost:4200,http://$PUBLIC_IP#" .env
echo "Public IP: $PUBLIC_IP"

echo "== 4/5 Build and start (single command)"
sudo docker compose up -d --build --wait
sudo docker compose ps

echo "== 5/5 Verify"
curl -fsS http://localhost/api/health && echo
echo "Open in your browser:  http://$PUBLIC_IP/"
echo "Log out and back in once so 'docker' works without sudo (needed for Ansible)."
