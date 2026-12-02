# Acabamento visual do Hub TudoPraPet

Interface publicada em `https://hub.saofranciscopet.com.br` (e `https://tudoprapet.191-252-178-205.sslip.io`).
O frontend disponível na VPS contém apenas os bundles React compilados. Esta
camada mantém CSS e JavaScript legíveis em `current/deploy/hub-ui`, sem modificar
o bundle existente. GSAP é reutilizado da aplicação, sem outro download.

## Alterações

- Logos de empresas e plataformas circulares, sem o contorno colorido.
- Cartões sem bordas externas; espaçamentos, sombras e tipografia consistentes.
- Ajustes no seletor de empresa, navegação, filtros, tabelas e login.
- GSAP para entrada dos indicadores, traçado dos gráficos e ícones da navegação.
- Preferência de movimento reduzido, foco visível e link para pular a navegação.
- Layout responsivo e tratamento de nomes compridos.

Os textos, dados, autenticação, conexões, APIs e operações financeiras são
mantidos pela aplicação existente. O parâmetro `connected=1` da URL não é usado
como prova de conexão; o estado continua vindo da API.

## Publicação

`release.py` prepara `.local/hub-ui-release.py` para envio ao Python da VPS por
stdin do SSH. Use `--validate-only` para validar sem escrever no servidor.
A publicação verifica a sintaxe com Node e Lightning CSS já instalados, compara
o SHA-256 do HTML de entrada e salva uma cópia dele em
`/var/www/tudoprapet/backups/hub-ui-<data UTC>/index.html`.

Os novos assets incluem o hash do conteúdo no nome para respeitar o cache de um
ano do Nginx. A troca do `index.html` é atômica e acontece depois dos assets.
Não é necessário reiniciar Nginx, PHP ou workers.

Para reverter esta publicação, restaure o `index.html` do backup correspondente
depois de conferir que o HTML atual ainda pertence a esta versão. Os assets
adicionais podem permanecer no disco. Uma publicação futura do frontend deve
integrar estes estilos e comportamentos ao código-fonte ou reaplicar os dois
assets no novo HTML.

## Verificação

Checagens de sintaxe JS/CSS, integridade dos bundles existentes e respostas HTTP
da página, assets, logos e status de autenticação. A inspeção visual nesta sessão
foi limitada porque a ferramenta de navegador foi interrompida.
