# São Francisco Pet Hub

Hub financeiro integrado a Mercado Livre/Mercado Pago, Olist/Tiny e Omie.

## Componentes

- Painel React/Vite responsivo.
- API PHP 8.3 sem dependências externas.
- MySQL para dados normalizados, tokens e fila persistente.
- OAuth 2.0 do Mercado Livre.
- Webhooks das três plataformas.
- Worker supervisionado com retentativas exponenciais.
- Conciliação Pix × contas a pagar do Omie.
- Conferência de caixa em duas pontas: o Pix só é resolvido após débito aprovado na origem e crédito localizado no extrato da conta de destino no Omie.
- Agenda Mercado Livre com bruto, taxas, líquido, prazo de liberação e conciliação do recebimento no Omie.
- Financeiro Olist/Tiny com contas abertas, pagas, parciais e canceladas, conciliadas contra o Omie.
- Sessão segura, CSRF e tokens criptografados em AES-256-GCM.
- Atualização do painel por Server-Sent Events.

## Desenvolvimento do painel

```bash
npm install
npm run dev
npm run build
```

Sem a API PHP disponível, a tela oferece um modo demonstrativo. Em produção, o acesso utiliza o e-mail e o hash de senha definidos no arquivo de ambiente.

## Backend

As configurações estão documentadas em `.env.example`. O schema inicial está em `backend/database/schema.sql`.

Endpoints financeiros da Olist: `/api/olist/receivables`, `/api/olist/payables`, `/api/olist/sales`, `/api/olist/summary` e `/api/olist/sync`.

```bash
php backend/bin/create-password.php 'uma-senha-forte'
php backend/bin/migrate.php
php backend/bin/sync.php all
php backend/bin/worker.php
```

Consulte [deploy/INSTALL.md](deploy/INSTALL.md) para a instalação completa em Ubuntu com Nginx, PHP-FPM, MySQL, Supervisor, cron e HTTPS.
