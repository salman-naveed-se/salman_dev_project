#!/usr/bin/env bash
# One-command Ansible run on the Docker host (EC2 Ubuntu). Installs Ansible the first time,
# runs the playbook twice (2nd run proves idempotency: changed=0) and saves the log as evidence.
set -euo pipefail
cd "$(dirname "$0")"

if ! command -v ansible-playbook >/dev/null; then
  sudo apt-get update -qq
  sudo apt-get install -y -qq pipx
  pipx install --include-deps ansible
  pipx inject ansible docker requests
  export PATH="$HOME/.local/bin:$PATH"
fi
ansible-galaxy collection install -r requirements.yml >/dev/null

mkdir -p logs
{
  echo "### Run 1 (installs packages)"
  ansible-playbook -i inventory.ini install_monitoring.yml
  echo
  echo "### Run 2 (idempotency check: expect changed=0)"
  ansible-playbook -i inventory.ini install_monitoring.yml
} 2>&1 | tee "logs/ansible-run-$(date +%Y%m%d-%H%M%S).log"
