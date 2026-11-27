#!/usr/bin/env bash
set -euo pipefail
umask 077

app_dir=/var/www/tudoprapet/current
env_file=/etc/tudoprapet-hub.env
credentials_file=/root/tudoprapet-initial-credentials.txt

tpp_db_pass=$(openssl rand -hex 24)
tpp_app_key=$(openssl rand -hex 32)
tpp_webhook_secret=$(openssl rand -hex 32)
tpp_admin_pass=$(openssl rand -base64 18 | tr -d '=/+')
tpp_admin_hash=$(TPP_PLAIN="$tpp_admin_pass" php -r 'echo password_hash(getenv("TPP_PLAIN"), PASSWORD_ARGON2ID);')

mysql --no-defaults -uroot <<SQL
CREATE DATABASE IF NOT EXISTS tudoprapet_hub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'tudoprapet'@'127.0.0.1' IDENTIFIED BY '${tpp_db_pass}';
ALTER USER 'tudoprapet'@'127.0.0.1' IDENTIFIED BY '${tpp_db_pass}';
GRANT ALL PRIVILEGES ON tudoprapet_hub.* TO 'tudoprapet'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

{
  printf '%s\n' 'APP_ENV=production'
  printf '%s\n' 'APP_URL=https://hub.example.invalid'
  printf 'APP_KEY=%s\n' "$tpp_app_key"
  printf '%s\n' 'ADMIN_EMAIL=admin@tudoprapet.local'
  printf 'ADMIN_PASSWORD_HASH=%s\n' "$tpp_admin_hash"
  printf '%s\n' 'DB_HOST=127.0.0.1' 'DB_PORT=3306' 'DB_NAME=tudoprapet_hub' 'DB_USER=tudoprapet'
  printf 'DB_PASSWORD=%s\n' "$tpp_db_pass"
  printf '%s\n' 'MELI_CLIENT_ID=' 'MELI_CLIENT_SECRET=' 'MELI_REDIRECT_URI=https://hub.example.invalid/api/oauth/mercadolivre/callback'
  printf '%s\n' 'MERCADOPAGO_ACCESS_TOKEN=' 'ML_RECEIPT_ACCOUNT_IDS=' 'ML_RECEIPT_MAX_HOURS=48'
  printf '%s\n' 'OLIST_TOKEN=' 'OLIST_SYNC_DAYS_BACK=3650' 'OLIST_RECONCILIATION_MAX_HOURS=48'
  printf '%s\n' 'OMIE_APP_KEY=' 'OMIE_APP_SECRET=' 'CASH_DESTINATION_ACCOUNT_IDS=' 'CASH_CONFIRMATION_MAX_HOURS=24'
  printf 'WEBHOOK_SECRET=%s\n' "$tpp_webhook_secret"
  printf '%s\n' 'SYNC_DAYS_BACK=45'
} > "$env_file"

chown root:www-data "$env_file"
chmod 640 "$env_file"
printf 'ADMIN_EMAIL=%s\nADMIN_PASSWORD=%s\n' 'admin@tudoprapet.local' "$tpp_admin_pass" > "$credentials_file"
chmod 600 "$credentials_file"

cd "$app_dir"
sudo -u www-data php backend/bin/migrate.php
printf 'SETUP_OK\n'
