# Instalação do TudoPraPet Hub em VPS

Requisitos recomendados: Ubuntu 24.04, 2 vCPU, 4 GB RAM, domínio apontado para o IP e portas 80/443 liberadas.

## 1. Envio do projeto

Envie todo o projeto para `/var/www/tudoprapet/current`. O diretório deve conter `dist`, `backend` e `deploy`.

```bash
sudo mkdir -p /var/www/tudoprapet/current
sudo chown -R $USER:www-data /var/www/tudoprapet
```

## 2. Instalação dos serviços

Edite o domínio nos arquivos ou passe-o ao instalador:

```bash
sudo bash deploy/install-vps.sh hub.seudominio.com.br
```

## 3. Banco MySQL

```sql
CREATE DATABASE tudoprapet_hub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'tudoprapet'@'127.0.0.1' IDENTIFIED BY 'UMA_SENHA_FORTE';
GRANT ALL PRIVILEGES ON tudoprapet_hub.* TO 'tudoprapet'@'127.0.0.1';
FLUSH PRIVILEGES;
```

## 4. Segredos

Gere as chaves:

```bash
openssl rand -hex 32
openssl rand -hex 32
php backend/bin/create-password.php 'SUA-SENHA-DE-ADMIN'
```

Copie `.env.example` para `/etc/tudoprapet-hub.env`, preencha as credenciais e proteja o arquivo:

```bash
sudo cp .env.example /etc/tudoprapet-hub.env
sudo chown root:www-data /etc/tudoprapet-hub.env
sudo chmod 640 /etc/tudoprapet-hub.env
```

Cole o resultado de `create-password.php` em `ADMIN_PASSWORD_HASH`. Nunca coloque a senha pura nesse arquivo.

## 5. Migração

```bash
sudo -u www-data php backend/bin/migrate.php
```

## 6. HTTPS

Antes de ativar a configuração HTTPS pela primeira vez, obtenha o certificado:

```bash
sudo certbot --nginx -d hub.seudominio.com.br
```

Depois ative a configuração final com HTTPS, valide e recarregue:

```bash
sudo sed 's/hub\.seudominio\.com\.br/hub.seudominio.com.br/g' deploy/nginx.conf | sudo tee /etc/nginx/sites-available/tudoprapet >/dev/null
sudo nginx -t
sudo systemctl reload nginx
```

## 7. Integrações

Mercado Livre:

- Callback OAuth: `https://SEU_DOMINIO/api/oauth/mercadolivre/callback`
- Webhook: `https://SEU_DOMINIO/api/webhooks/mercadolivre?secret=SEU_WEBHOOK_SECRET`
- Preencha também `MERCADOPAGO_ACCESS_TOKEN`, pois Mercado Livre e Mercado Pago utilizam aplicações separadas.
- Configure `ML_RECEIPT_ACCOUNT_IDS` com as contas Omie que recebem os repasses do Mercado Livre.

Olist/Tiny:

- Webhook: `https://SEU_DOMINIO/api/webhooks/olist?secret=SEU_WEBHOOK_SECRET`
- Coloque o Token API em `OLIST_TOKEN`.

Omie:

- Webhook: `https://SEU_DOMINIO/api/webhooks/omie?secret=SEU_WEBHOOK_SECRET`
- Preencha `OMIE_APP_KEY` e `OMIE_APP_SECRET`.
- Preencha `CASH_DESTINATION_ACCOUNT_IDS` com os códigos `nCodCC` das contas Omie que podem confirmar o destino. Sem essa lista o sistema sugere correspondências, mas não encerra o caixa automaticamente.

Reinicie o worker após alterar segredos:

```bash
sudo supervisorctl restart tudoprapet-worker
sudo systemctl restart php8.3-fpm
```

## 8. Diagnóstico

```bash
curl https://SEU_DOMINIO/api/health
sudo supervisorctl status tudoprapet-worker
sudo tail -f /var/log/tudoprapet-worker.log
sudo tail -f /var/log/tudoprapet-sync.log
```

O cron executa uma varredura completa a cada 10 minutos. Os webhooks entram na fila imediatamente e normalmente aparecem no painel em poucos segundos.
