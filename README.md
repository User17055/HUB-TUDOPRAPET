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

### Cálculo gerencial do imposto

No cadastro e nas listagens, o campo `extra_cost` é exibido como **Custo operacional por unidade**. Embalagem, etiqueta e outros gastos por unidade vendida são somados ao custo total e descontados do lucro, sem gerar crédito de ICMS. Exemplo: venda de R$ 150, compra de R$ 132, operacional de R$ 5 e saldo de ICMS de R$ 3,24 resultam em R$ 9,76 antes das tarifas e do frete do vendedor.

O custo tem vigência (`hub_product_costs`). Ao alterar o custo de um produto, informe a data a partir da qual ele vale: as vendas anteriores mantêm o custo antigo. **Corrigir também as vendas anteriores** troca o custo em todo o histórico, para quando o valor estava errado. Produto sem histórico usa o custo atual em todas as vendas; na primeira mudança, o custo anterior passa a valer para as vendas de antes. Antes do deploy, rode `php backend/bin/migrate.php` para criar a tabela.

Os resultados da API separam `purchase_cost` e `operational_cost`; `cost` continua representando a soma dos dois. A separação aparece nas vendas e seus itens, nos produtos, nos totais do Dashboard, na Curva ABC, nos anúncios, no Full, no DRE e nos arquivos CSV. Em Recebimentos, os custos são informativos por venda e o líquido permanece o repasse oficial. No Full, o operacional é identificado como previsto para vender o estoque. O DRE não desconta novamente o operacional já incluído nas vendas.

O site abre no Dashboard após entrar, recarregar ou retornar da conexão do Mercado Livre. O Dashboard mostra as dez últimas vendas do período, ordenadas por data e hora, e recarrega os dados quando uma sincronização termina. Avisos do retorno da conexão aparecem no Dashboard e os parâmetros de retorno são removidos da URL.

ICMS estimado no modo Lucro Real: `débito = valor dos produtos vendidos × alíquota`; `crédito = custo de compra cadastrado × unidades vendidas × a mesma alíquota`; `saldo = débito − crédito`. Compra de R$ 132 a 18% gera crédito de R$ 23,76; venda de R$ 150 a 18% gera débito de R$ 27,00; diferença de R$ 3,24. Tarifas, frete do vendedor e custo extra não reduzem essa compensação nem geram crédito nessa estimativa. O custo deve representar a base com crédito aproveitável da nota de entrada. Saldo negativo permanece como crédito estimado, sem simular reembolso. Produtos com ICMS desmarcado não geram débito ou crédito estimado.

As demais alíquotas mantêm a regra gerencial anterior sobre `máximo(0, valor dos produtos − (custo + custo extra) × unidades − tarifas − frete do vendedor)`. As marcações de monofásico e ICMS selecionam as parcelas aplicadas no modo Lucro Real. Uma venda com prejuízo após tarifas ainda pode ter saldo de ICMS a descontar. Em kits, cada componente usa seu custo de compra e suas unidades para estimar o crédito. Produtos sem custo ficam sinalizados, com crédito de compra considerado zero: lucro, impostos e DRE são estimativas incompletas até o cadastro ser preenchido. Despesas operacionais do DRE são descontadas depois do lucro das vendas.

### Fotos dos anúncios

A integração consulta `thumbnail`, `secure_thumbnail` e `pictures` no Mercado Livre, incluindo as fotos das variações. O aplicativo que fornece o token de cada empresa precisa da permissão funcional **Publicação e sincronização**, com acesso de leitura. A conta que usa o acesso do CONCILIA depende das permissões desse aplicativo.

Depois de corrigir as permissões, execute no servidor:

```bash
php backend/bin/sync.php mercadolivre-anuncios
```

Se a API continuar respondendo `403 / PA_UNAUTHORIZED_RESULT_FROM_POLICIES` depois de salvar a permissão, confira o aplicativo e renove o acesso pelo processo que mantém os tokens da empresa. Em 30/11/2026, os tokens emitidos antes da mudança continuavam bloqueados; a renovação OAuth retornou os novos escopos e restabeleceu a consulta dos anúncios nas duas contas, sem nova autorização pelo navegador.

Na TudoPraPet, renove pelo CONCILIA, preservando sua trava de execução e salvando o novo par de access/refresh token na configuração do robô. Depois execute `php backend/bin/borrow-concilia-token.php` e sincronize os anúncios. O Hub não deve renovar independentemente o acesso compartilhado. Na Pet Delivery, a renovação é mantida pelo próprio Hub. Não exiba tokens em logs ou no terminal.

Outro erro observado foi `403 / ResourceDeprecated` em determinados lotes do multiget, embora os mesmos anúncios respondessem normalmente por `GET /items/{id}`. A integração usa lotes de até 10 e, somente nesse erro de descontinuação, consulta individualmente os anúncios preservando os parâmetros de atributos e fotos. Negativas de autorização continuam sendo propagadas, sem repetir consultas individuais.

### Promoções dos anúncios

A cada hora a sincronização consulta, para cada anúncio ativo, `/items/{id}/sale_price` (preço com desconto) e `/seller-promotions/items/{id}` (campanha e prazo). Só entram promoções em andamento; agendadas e convites não aceitos ficam de fora, e campanhas vencidas somem na leitura. Se a consulta de um anúncio falhar, o último dado dele é mantido. `php backend/bin/sync.php mercadolivre-anuncios` força a consulta.

### Relatórios pelo WhatsApp

Em Configurações > Relatórios ficam os números, o horário e a conexão com a API oficial da Meta (token criptografado na tabela `settings`). `backend/app/Reports.php` roda no `worker.php`, a cada 10 minutos cheios (07:00, 07:10…): todo dia envia as vendas do dia anterior e na segunda o fechamento da semana, uma vez por número (`report_sends`), com até 5 tentativas nas 3 horas depois do horário. A mensagem leva o resumo e um link assinado para o PDF completo (`/api/relatorios/…`, `backend/app/Pdf.php`, fonte Poppins em `backend/assets/fonts`), com uma parte separada por empresa e a logo clara no fundo (`backend/assets/logos/<id>.jpg`, JPEG de fundo branco; troque o arquivo para trocar a logo),, que abre sem login, vence 30 dias depois do período e mostra os números do momento em que é aberto. O texto é um modelo aprovado pela Meta (`hub_vendas_diario`, `hub_fechamento_semanal`); se mudar o texto ou as variáveis, mude também o nome do modelo. "Enviado" quer dizer aceito pela Meta: a confirmação de entrega não é acompanhada.

### Calculadora

`src/calculator.js` repete no navegador a regra de imposto de `backend/app/Profit.php`; ao mudar uma, mude a outra. Em Anúncios, o ícone da calculadora preenche preço (o promocional, se houver), custos e a tarifa média cobrada nos últimos 30 dias. O frete é informado à mão.

As configurações estão documentadas em `.env.example`. O schema inicial está em `backend/database/schema.sql`.

Endpoints financeiros da Olist: `/api/olist/receivables`, `/api/olist/payables`, `/api/olist/sales`, `/api/olist/summary` e `/api/olist/sync`.

```bash
php backend/bin/create-password.php 'uma-senha-forte'
php backend/bin/migrate.php
php backend/bin/sync.php all
php backend/bin/worker.php
```

Consulte [deploy/INSTALL.md](deploy/INSTALL.md) para a instalação completa em Ubuntu com Nginx, PHP-FPM, MySQL, Supervisor, cron e HTTPS.
