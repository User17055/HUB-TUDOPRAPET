#!/usr/bin/env bash
set -euo pipefail

APP_DIR=/var/www/tudoprapet/current
DOMAIN=${1:-hub.seudominio.com.br}

if [[ $EUID -ne 0 ]]; then
  echo "Execute como root: sudo bash deploy/install-vps.sh $DOMAIN"
  exit 1
fi

apt-get update
apt-get install -y nginx mysql-server php8.3-fpm php8.3-cli php8.3-mysql php8.3-curl php8.3-mbstring php8.3-xml supervisor certbot python3-certbot-nginx

mkdir -p /var/www/tudoprapet
chown -R www-data:www-data /var/www/tudoprapet

sed "s/hub\.seudominio\.com\.br/$DOMAIN/g" "$APP_DIR/deploy/nginx-bootstrap.conf" > /etc/nginx/sites-available/tudoprapet
ln -sfn /etc/nginx/sites-available/tudoprapet /etc/nginx/sites-enabled/tudoprapet
cp "$APP_DIR/deploy/tudoprapet-worker.conf" /etc/supervisor/conf.d/tudoprapet-worker.conf
cp "$APP_DIR/deploy/tudoprapet-cron" /etc/cron.d/tudoprapet

nginx -t
systemctl reload nginx
supervisorctl reread
supervisorctl update

echo "Base HTTP instalada. Configure o banco e os segredos, emita o certificado e ative nginx.conf conforme INSTALL.md."
