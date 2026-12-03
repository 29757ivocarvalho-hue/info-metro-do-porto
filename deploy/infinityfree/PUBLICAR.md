# Publicar Metro do Porto no InfinityFree

A password é introduzida exclusivamente pelo proprietário num `.env` privado, depois dos testes HTTP. Não a colocar em PHP, JavaScript, GitHub, screenshots ou conversas.

## O que foi preparado

- XAMPP continua a usar o `.env` local existente. Não foi alterada nem apagada a base local.
- `database.php` centraliza PDO/MySQL, `utf8mb4`, prepared statements nativos, exceções tratadas sem mensagens SQL públicas, timeout e proibição de múltiplas instruções. `inc.php` mantém a interface `q()` usada pela aplicação.
- A distribuição inclui `deployment.php`, sem segredos. A sua presença seleciona produção; começa com `enabled=false`. Não copiar este ficheiro para a raiz do projeto XAMPP.
- Em produção, não há fallback de host/nome SQL para os valores locais. `.env` e armazenamento privado são lidos exclusivamente do diretório definido no perfil.
- Os dados de sessão, CSRF, verificações de administrador e controlo de documentos continuam no servidor. Não foram alteradas as permissões.
- Nenhum dump, documento de maquinista, cache local ou credencial integra a distribuição.

## Gerar e localizar a distribuição

Na pasta do projeto, em PowerShell:

```powershell
powershell -NoProfile -File deploy/infinityfree/build-release.ps1
```

Se o Windows bloquear apenas a execução do script local por Execution Policy, pode executar o mesmo comando com `-ExecutionPolicy Bypass` antes de `-File`; aplica-se só a esse processo, sem mudar a política permanente do computador.

O script cria uma nova pasta `dist/infinityfree-AAAAMMDD-HHMMSS/`, sem sobrescrever distribuições anteriores. Não publica. Usa uma lista explícita de ficheiros e as dependências locais já instaladas. Se `vendor` não existir, executar primeiro `composer install --no-dev --prefer-dist` a partir de `composer.lock`, localmente. Não é necessário Composer ou Node no alojamento.

```text
dist/infinityfree-.../
  PUBLICAR.md                 instruções: manter no computador
  production.env.example      modelo sem passwords: manter no computador
  verify-schema.sql           executar no phpMyAdmin, não em htdocs
  manifest.csv                lista, tamanhos e SHA-256: manter no computador
  01-preflight/htdocs/         primeiro envio: só testes sem segredos
  02-site/htdocs/              segundo envio: aplicação, inicialmente bloqueada
```

O pacote inclui `vendor` de execução. O catálogo gerado de serviços Google não usados foi excluído da cópia; conservam-se o cliente OAuth, validação de ID tokens, dependências e serviço OAuth2. O `vendor` original não é alterado. O script verifica os limites de tamanho de ficheiros e limita o número de ficheiros. Se adicionar outros serviços Google no futuro, rever esta seleção.

## 1. Confirmar o domínio, HTTPS e a base existente

1. No painel InfinityFree, abre **Control Panel → MySQL Databases** e regista os valores de host, nome da base e utilizador indicados para o teu alojamento. Usa esses valores em `DB_HOST`, `DB_NAME` e `DB_USER`.
2. Usar a password MySQL indicada/configurada no painel. Não presumir que é a password de login da área de cliente; não a incluir neste guia.
3. Abrir **phpMyAdmin**, selecionar a base **já importada** e executar o conteúdo de `verify-schema.sql` no separador **SQL**. É apenas leitura de metadados. A primeira resposta deve indicar a base correta e todos os campos devem aparecer como `OK`.
4. Tabelas esperadas, exatamente em minúsculas: `users`, `password_resets`, `maquinistas`, `noticias`, `horarios`, `modelos`, `notificacoes`, `atividade`, `chat_settings`, `escalas`, `operacoes`. Não acrescentar o prefixo da conta aos nomes das tabelas: o prefixo pertence à base/utilizador.
5. Numa base nova e vazia, seleciona a base de destino no phpMyAdmin. Importa uma cópia local de `sql/metro.sql` sem as duas primeiras instruções (`CREATE DATABASE` e `USE metro_porto`), seguida de `sql/escalas.sql`. Volta a executar `verify-schema.sql`. Numa base existente, investiga os campos `MISSING` e aplica apenas as migrações em falta. Para criar a primeira conta de produção, prepara-a numa base local isolada com `setup.php` e transfere apenas esse registo por via privada.
6. Ativar um certificado HTTPS válido para o domínio no painel. Usar o domínio HTTPS final para os testes. A aplicação rejeita HTTP em produção; não confiar arbitrariamente em `X-Forwarded-Proto`. Se o alojamento terminar TLS sem informar `HTTPS` ao PHP, pedir confirmação da configuração ao suporte antes de mudar esse controlo.

## 2. Primeiro envio pelo Online File Manager: sem segredos

1. Abrir **Online File Manager / File Manager** na conta do alojamento.
2. Entrar no `htdocs` associado ao domínio. Pode ser o principal ou `dominio/htdocs`. Confirmar no painel; não criar `htdocs/htdocs` nem enviar a pasta inteira do projeto.
3. Se já existir um site, guardar uma cópia no computador antes de substituir ficheiros. Não deixar `.bak`, ZIPs ou dumps no alojamento. Este guia não autoriza apagar dados existentes.
4. Ativar a visualização de ficheiros ocultos, se existir essa opção. Usar **Upload Files** e **New Folder** para reproduzir o conteúdo de `01-preflight/htdocs`. Enviar `.htaccess` da raiz e `.metro-private/.htaccess` antes dos restantes ficheiros.
5. Confirmar a presença de `uploads/.htaccess`, das sentinelas e de `verify-host.php`. Todos os ficheiros `.env` nesta fase contêm apenas `METRO_SENTINEL_NOT_A_SECRET`, nunca credenciais.
6. Se o gestor não suportar envio de pastas, criá-las primeiro e enviar os ficheiros por pasta. Não presumir que aceita extrair ZIPs. Não enviar os arquivos do projeto como alternativa.
7. Se existir uma página inicial de boas-vindas `index.html`/`index2.html`, verificar que pertence ao alojamento e guardá-la localmente antes de a remover, para que `index.php` seja usado.

## 3. Provar a proteção HTTP antes de preencher passwords

Abrir `https://SEU-DOMINIO/verify-host.php` num navegador com JavaScript e cookies e clicar **Testar proteção HTTP**. Não usar apenas curl: a validação de navegador do InfinityFree pode devolver uma página HTML com HTTP 200 antes de chegar à aplicação.

O resultado só é `PASSOU` quando:

- O domínio está em HTTPS e PHP é 8.1 ou superior.
- Estão presentes PDO MySQL, mbstring, cURL, OpenSSL, fileinfo, SimpleXML e sessões.
- As sentinelas existem no servidor.
- O ficheiro público de controlo carrega com o conteúdo exato.
- Cada caminho privado devolve **403**, sem redirecionamento e com a mensagem Apache exata `METRO_PRIVATE_DENIED`.

São testados `.env` na raiz, `.metro-private/.env`, ficheiros estáticos e PHP privados, cache, contadores, documentos e acesso direto a `vendor` e a PHP em `uploads`. Um 404, 500, desafio de navegador, página em branco ou simples ficheiro PHP que não imprime nada **não** prova o bloqueio e reprova o teste.

Guardar a evidência, domínio e data localmente. Se algum teste falhar, **não enviar segredos, não ativar o site e não remover as proteções para o fazer funcionar**. Corrigir as regras/extensões ou escolher alojamento com armazenamento fora da raiz pública. A validação local não substitui este teste na conta real.

## 4. Segundo envio e configuração privada

Só depois de `PASSOU`:

1. Eliminar apenas as sentinelas do preflight: `.env` da raiz, `.metro-private/.env`, `.metro-private/probe.txt`, `.metro-private/probe.php`, `.metro-private/uploads/probe.pdf`, `.metro-private/cache/probe.json`, `.metro-private/rate/probe.json`, `vendor/probe.txt` e `uploads/probe.php`. Conservar os `.htaccess` e as pastas privadas vazias.
2. Enviar o **conteúdo** de `02-site/htdocs` para o `htdocs` do domínio, preservando caminhos e nomes. Começar pelas proteções `.htaccess` e pelo perfil `deployment.php`. O perfil mantém a aplicação em HTTP 503, mesmo com os ficheiros já presentes. Não substituir uma configuração privada real com um exemplo.
3. Usar a lista `manifest.csv` no computador para confirmar que o envio ficou completo. Verificar especialmente `vendor/autoload.php`, `vendor/composer/`, CSS, JS e imagens. O gestor pode mostrar erros se exceder limites; não ignorá-los.
4. Dentro de `.metro-private`, criar **`.env`** pelo editor do gestor. Copiar o modelo `production.env.example` e preencher aí `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` e o domínio real em `APP_BASE_URL`. Aspas simples no dotenv permitem passwords com espaços, `#` ou `$`; seguir a sintaxe dotenv e validar se a password contiver a própria aspa. Nunca copiar a password para `deployment.php` ou `database.php`.
5. Manter `METRO_CHAT_ENABLED=0` e as credenciais opcionais vazias nesta fase. Não copiar chaves, configurações cifradas ou caches de desenvolvimento. O armazenamento privado é calculado automaticamente pelo perfil; não colocar caminhos Windows no `.env` de produção.
6. Editar **apenas** `http_protection_verified` para `true` em `deployment.php`, como registo explícito do teste real. Este booleano não substitui o teste e não prova automaticamente a configuração Apache.
7. Confirmar que a pasta privada é gravável pelo PHP. Usar as permissões normais do alojamento; não usar `777`. O PHP cria cache, contadores e uploads nessa pasta. Conservar a regra privada exata: `Require all denied` e `ErrorDocument 403 "METRO_PRIVATE_DENIED"`. Se desaparecer ou mudar, a aplicação falha de forma fechada.
8. Verificar que os dados importados são apropriados para publicação. Usar contas de homologação sem dados pessoais na primeira validação; não disponibilizar publicamente relatórios, fichas ou dumps de maquinistas.
9. Para iniciar a validação funcional, mudar `enabled` para `true`. Este é o passo manual que ativa a aplicação. Remover `verify-host.php` e `host-control.txt` depois de guardar a evidência. Repetir o preflight com sentinelas não secretas se mudar domínio, `.htaccess` ou alojamento, sem substituir o `.env` real.

No alojamento gratuito, ficheiros fora de `htdocs` podem ser eliminados automaticamente. Por isso o pacote usa `.metro-private` dentro de `htdocs`, com bloqueio Apache e autorização manual obrigatória. Num alojamento que permita uma pasta fora de **todas** as raízes públicas, mover `.env` e armazenamento para essa pasta e definir `private_dir` para o caminho absoluto em `deployment.php`. Nessa opção o código dispensa a exceção de pasta pública, mas continua a exigir produção e configuração privada existente. Não mover ficheiros na conta InfinityFree sem confirmar que o alojamento os conserva.

## 5. Validação funcional e permissões

- Abrir a página inicial e confirmar estilos, imagens, horários e notícias em desktop e telemóvel.
- Numa sessão anónima, `dashboard.php`, `maquinistas.php`, `atividade.php`, `export.php` e `ficheiro_maquinista.php?id=1` não devem devolver dados privados; devem exigir login. Não partilhar exportações ou capturas com dados reais.
- Entrar com uma conta administrativa autorizada; confirmar os acessos e sair. Testar uma conta de maquinista separada: pedidos diretos a páginas administrativas devem devolver 403 e o painel deve restringir-se à própria conta. Não alterar `role` via frontend nem criar um admin através de um instalador público.
- Confirmar cookies de sessão `Secure`, `HttpOnly`, `SameSite=Lax`, token CSRF em formulários e bloqueio de POST com token inválido. Os controlos existentes foram mantidos.
- Abrir uma imagem pública de `assets/` e confirmar que os pedidos diretos a ficheiros de `uploads/` são bloqueados. Os documentos privados são servidos pelo endpoint autorizado.
- Se ocorrer erro 500/503, consultar logs privados pelo painel. Não ativar `display_errors`, não criar `phpinfo.php`, não imprimir PDOException, passwords, chaves ou conteúdo de `$_ENV`.
- A aplicação não confirma cifragem do SQL se `DB_TLS_CA` estiver vazio. Só configurar TLS SQL com CA e parâmetros confirmados pelo fornecedor; não desativar verificação de certificado para contornar erros. O HTTPS do site e do Gemini não prova TLS entre PHP e MySQL.

## 6. Gemini, Google OAuth e email

**Compatibilidade Gemini: prevista, não homologada remotamente.** A integração faz uma chamada PHP/cURL HTTPS na porta 443 para `generativelanguage.googleapis.com`, com a chave no header `x-goog-api-key`. Mantém verificação TLS, limites de utilização, timeouts e uma nova tentativa limitada. Não envia a chave ao frontend. As consultas de pessoal permanecem no PHP e passam pelas permissões antes de construir respostas; a seleção Gemini trabalha com referências públicas limitadas.

O InfinityFree permite ligações HTTPS de saída e AJAX no mesmo domínio após a validação de navegador. O administrador esclarece que pedidos/respostas a provedores de IA são aceitáveis; polling contínuo de chat não é. Não transformar este endpoint numa API para apps externas, webhooks ou clientes sem navegador.

Para validar depois do site e da proteção privada:

1. Criar/verificar uma chave de produção no Google AI Studio, com acesso à Gemini API e quotas adequadas. Confirmar as regras atuais da chave e a disponibilidade regional. O servidor do alojamento e o projeto Google podem ter restrições; não inferir que funciona por funcionar em XAMPP.
2. Guardar `GEMINI_API_KEY` no `.env` privado. Se preferir guardar a chave cifrada através da administração, definir primeiro uma `CHAT_KEY_ENCRYPTION_KEY` aleatória e exclusiva no `.env`; sem essa chave mestra, dados cifrados importados não serão decifráveis. Nunca reutilizar automaticamente a chave de desenvolvimento.
3. Confirmar que o valor `GEMINI_MODEL` existe e é acessível ao projeto. O alias do modelo é configurável; não se garante disponibilidade futura. Não pôr a API key em URLs de teste.
4. Ativar `METRO_CHAT_ENABLED=1` só para o piloto autorizado. Iniciar sessão no mesmo domínio e enviar uma pergunta pública, por exemplo sobre a frota. Inspecionar a resposta de `chat_api.php` no separador Network: deve ser JSON e `source: gemini` comprova utilização do provedor; uma resposta local/fallback não confirma conectividade Gemini.
5. Verificar separadamente erros de credenciais/permissões, modelo, quota (429), rede e TLS. Se falhar, voltar a `METRO_CHAT_ENABLED=0`. Não expor a chave ao navegador nem desativar TLS. Sem teste remoto bem-sucedido, considerar a integração pendente.

O IP de saída do alojamento não é fixo; restrições de chave por um IP fixo podem não funcionar. OAuth Google requer `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `APP_BASE_URL` e a URI exata `https://SEU-DOMINIO/google_callback.php` registada na consola Google. A recuperação de password usa SMTP 587 com STARTTLS, compatível com a porta permitida, mas exige teste de entrega. Não anunciar estas opções como operacionais antes de validar.

## Enviar e nunca enviar

**Enviar:** primeiro o conteúdo de `01-preflight/htdocs`, depois o de `02-site/htdocs`. Este último contém os PHP necessários (incluindo os internos bloqueados a HTTP), `style.css`, `assets/`, `css/`, `js/`, `vendor/`, as regras de bloqueio HTTP de `uploads/`, os restantes `.htaccess` e `deployment.php`. Criar o novo `.metro-private/.env` de produção **somente após** o teste real.

**Nunca enviar para o htdocs público:** `.env` local ou na raiz, `.git/`, `.codex/`, `.agents/`, `sql/`, dumps `.sql`, backups, ZIPs, `.metro-private` local com dados, documentos pessoais, exports CSV/PDF, caches/logs locais, credenciais/chaves, `setup.php`, `teste_config.php`, `tests/`, `manutencao/`, `frontend/`, `node_modules/`, `previews/`, `deploy/`, `dist/`, os guias, o manifesto e o modelo de configuração. A única exceção deliberada para segredos é o novo `.env` dentro da pasta privada protegida e previamente verificada; nunca fica acessível por HTTP.

## Fontes oficiais e limites da verificação

- [InfinityFree: ficheiros fora de htdocs e limites por ficheiro](https://forum.infinityfree.com/t/why-are-my-files-deleted-after-uploading-them/49310).
- [InfinityFree: PDO e colocação dos ficheiros](https://forum.infinityfree.com/t/how-to-add-mysql-to-website-and-where-to-put-php-file/70677/2).
- [InfinityFree: segurança de navegador e AJAX no mesmo domínio](https://forum.infinityfree.com/t/browser-security-system-features-and-limitations/49353).
- [InfinityFree: portas de saída, SMTP e IP não fixo](https://forum.infinityfree.com/t/can-i-connect-to-other-servers-from-my-website-sockets-curl-and-apis/49348).
- [InfinityFree: esclarecimento do administrador sobre IA request/response](https://forum.infinityfree.com/t/code-upload-restrictions/115074?page=2).
- [Google: chaves Gemini](https://ai.google.dev/gemini-api/docs/api-key) e [regiões disponíveis](https://ai.google.dev/gemini-api/docs/available-regions).

Não houve publicação, ligação à base remota nem teste Gemini a partir da conta InfinityFree. A validação real de HTTPS, Apache, extensões, SQL, login, limites da conta e APIs faz parte dos passos anteriores e bloqueia a ativação até ser concluída.
