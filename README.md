# info-metro-do-porto
Portal informativo independente sobre o Metro do Porto

## Configuração local com XAMPP

1. Inicia Apache e MySQL/MariaDB no painel do XAMPP. Coloca a cópia de trabalho em `C:\xampp\htdocs\info-metro-do-porto` ou aponta um VirtualHost para a pasta onde tens o clone. Mantém o projeto original separado. Usa PHP 8.1 ou superior com `pdo_mysql`, `mbstring`, `iconv`, `openssl`, `curl`, `fileinfo` e `SimpleXML`. O Apache deve permitir `.htaccess` e ter `mod_rewrite` e `mod_headers` ativos.
2. Na raiz da aplicação, executa `composer install` com o PHP do XAMPP. O CSS e JavaScript usados pelo site já estão incluídos. Se alterares o componente React, podes recompilá-lo com `npm ci` e `npm run build` na pasta `frontend/`.
3. Numa instalação nova, importa `sql/metro.sql` no phpMyAdmin, seleciona `metro_porto` e importa `sql/escalas.sql`. O esquema inclui exemplos públicos de notícias, horários e frota. Cria o utilizador MariaDB `metro_app` com uma palavra-passe própria e aplica `sql/privilegios.sql`. Numa base existente, aplica apenas as migrações em falta, como `sql/gemini_chat.sql` se faltar a tabela de configuração do assistente.
4. Copia `.env.example` para `.env` na raiz da instalação local. Define `DB_PASSWORD` e ajusta `APP_BASE_URL` para o endereço da cópia, por exemplo `http://localhost/info-metro-do-porto`. Abre esse endereço no navegador. Se preferires guardar o `.env` fora da raiz pública, define `METRO_ENV_DIR` no ambiente do Apache com o caminho absoluto da pasta que contém o ficheiro.
5. Para criar o primeiro administrador local, gera um `METRO_SETUP_TOKEN` com `php -r "echo bin2hex(random_bytes(32));"`, guarda-o no `.env` e abre `setup.php` pelo endereço local no próprio computador. Remove o token depois de criar a conta. Configura Google OAuth, email e Gemini no `.env` se fores usar essas integrações. Para desativar o assistente, usa `METRO_CHAT_ENABLED=0`.

A aplicação cria o armazenamento privado quando precisa dele. Podes indicar uma pasta gravável fora da raiz pública com `METRO_PRIVATE_DIR`. Mantém os documentos de maquinistas e a configuração local fora do Git. A pasta `uploads/` contém as regras de bloqueio de acesso HTTP. O portal consulta os mapas através de uma ligação ao operador e carrega as fotografias da frota a partir das fontes identificadas nas respetivas fichas.

## Publicação no InfinityFree

1. Instala as dependências em Windows com `composer install --no-dev --prefer-dist` e executa `powershell -NoProfile -File deploy/infinityfree/build-release.ps1` na raiz. O script gera `dist/infinityfree-…/` com as dependências e os ficheiros para as duas fases de publicação.
2. No painel InfinityFree, confirma o domínio HTTPS e os dados MySQL. No phpMyAdmin, seleciona a base de destino e executa `verify-schema.sql` da distribuição para confirmar o esquema. Segue o guia para preparar uma base nova ou verificar uma base existente.
3. Envia primeiro o conteúdo de `01-preflight/htdocs/` para a raiz pública do domínio e executa `verify-host.php` no endereço HTTPS. Só avança para `02-site/htdocs/` após o teste de proteção HTTP passar. O perfil de produção vem desativado.
4. Cria um novo `.env` na pasta privada do alojamento a partir de `production.env.example`. Define aí `APP_BASE_URL`, `DB_HOST`, `DB_NAME`, `DB_USER` e `DB_PASSWORD`. Segue o guia para ativar o perfil após a validação e remover os ficheiros de teste.

[Guia completo de publicação no InfinityFree](deploy/infinityfree/PUBLICAR.md) · [Instalação e manutenção](LEIAME.txt)
