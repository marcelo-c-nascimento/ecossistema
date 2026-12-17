# syntax=docker/dockerfile:1

# A imagem do Ecossistema em produção (o mesmo modelo do Conectus e do Encorpus). Uma imagem só,
# três papéis no docker-compose.producao.yml: a aplicação (Nginx + PHP-FPM, o padrão desta imagem),
# a fila (queue:work: a ativação, a conversão e a exclusão) e o agendador (schedule:work: o backup).

############################################
# Node 22 (o mesmo do CI; só para copiar o binário)
############################################
FROM node:22-trixie-slim AS node

############################################
# Build: PHP + Composer + Node
# O plugin Wayfinder do Vite executa "php artisan wayfinder:generate"
# durante o build, então este estágio precisa de PHP e do vendor.
############################################
FROM serversideup/php:8.5-cli AS build

USER root
WORKDIR /var/www/html

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

# Dependências PHP (camada em cache enquanto o composer.lock não mudar)
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

# Dependências JS (camada em cache enquanto o package-lock.json não mudar)
COPY package.json package-lock.json .npmrc ./
RUN npm ci

# Código da aplicação
COPY . .

# Autoload otimizado + package:discover (gera bootstrap/cache/packages.php sem pacotes dev)
RUN composer dump-autoload --optimize --classmap-authoritative --no-dev --no-interaction

# Build client-side apenas (sem SSR).
RUN npm run build

############################################
# Produção
############################################
FROM serversideup/php:8.5-fpm-nginx AS production

ENV PHP_OPCACHE_ENABLE=1 \
    NGINX_FASTCGI_BUFFER_SIZE=32k \
    NGINX_FASTCGI_BUFFERS="16 16k" \
    HEALTHCHECK_PATH=/up \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=true \
    AUTORUN_LARAVEL_MIGRATION_TIMEOUT=60

WORKDIR /var/www/html

# Extensões instaladas como root; o USER www-data no fim do estágio devolve o usuário.
# intl: números, datas e textos em português.
USER root
RUN install-php-extensions intl

# Backup (ecossistema:backup e ecossistema:restaurar): o pg_dump e o pg_restore do PostgreSQL 18 (o
# do servidor; o da distribuição é mais antigo), pelo repositório oficial do PostgreSQL, e o restic
# 0.18 (o --stdin-from-command é da 0.17), pelo binário oficial conferido pelo SHA256SUMS.
ARG TARGETARCH
ARG RESTIC_VERSAO=0.18.0
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl gnupg bzip2 \
    && install -d /usr/share/postgresql-common/pgdg \
    && curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc \
    && . /etc/os-release \
    && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt ${VERSION_CODENAME}-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update \
    && apt-get install -y --no-install-recommends postgresql-client-18 \
    && arquitetura="${TARGETARCH:-amd64}" \
    && cd /tmp \
    && curl -fsSLO "https://github.com/restic/restic/releases/download/v${RESTIC_VERSAO}/restic_${RESTIC_VERSAO}_linux_${arquitetura}.bz2" \
    && curl -fsSLO "https://github.com/restic/restic/releases/download/v${RESTIC_VERSAO}/SHA256SUMS" \
    && grep " restic_${RESTIC_VERSAO}_linux_${arquitetura}.bz2\$" SHA256SUMS | sha256sum -c - \
    && bunzip2 "restic_${RESTIC_VERSAO}_linux_${arquitetura}.bz2" \
    && install -m 755 "restic_${RESTIC_VERSAO}_linux_${arquitetura}" /usr/local/bin/restic \
    && rm -f /tmp/restic_* /tmp/SHA256SUMS \
    && apt-get purge -y --auto-remove gnupg bzip2 \
    && rm -rf /var/lib/apt/lists/* \
    && pg_dump --version && restic version

COPY --chown=www-data:www-data . .
COPY --from=build --chown=www-data:www-data /var/www/html/vendor ./vendor
COPY --from=build --chown=www-data:www-data /var/www/html/bootstrap/cache ./bootstrap/cache
COPY --from=build --chown=www-data:www-data /var/www/html/public/build ./public/build

# Em produção, storage/app é um volume persistente, o mesmo na aplicação, na fila e no agendador.
# Um volume novo pode vir vazio: cria as pastas que o Laravel espera antes do storage:link do
# 50-laravel-automations.sh. Sem permissão de escrita, o contêiner não sobe.
COPY --chmod=755 <<'SCRIPT' /etc/entrypoint.d/45-ecossistema-storage.sh
#!/bin/sh
STORAGE_APP="${APP_BASE_DIR:-/var/www/html}/storage/app"

if [ ! -w "$STORAGE_APP" ]; then
    echo "❌ $STORAGE_APP sem permissão de escrita para $(id -un) (uid $(id -u)). O volume deve pertencer a 33:33 (www-data)."
    exit 1
fi

mkdir -p "$STORAGE_APP/private" "$STORAGE_APP/public"
echo "📁 Pastas de storage/app prontas."
SCRIPT

# A versão: no Ecossistema, o número fica no arquivo VERSAO do repositório (App\Support\VersaoDoCodigo),
# que a imagem leva como está; o deploy confere que ele é o da tag. O commit e a data da publicação
# vão no ambiente, para conferir no terminal (printenv). No fim, para não invalidar o cache.
ARG ECOSSISTEMA_VERSAO=
ARG ECOSSISTEMA_COMMIT=
ARG ECOSSISTEMA_PUBLICADA_EM=
ENV ECOSSISTEMA_VERSAO=${ECOSSISTEMA_VERSAO} \
    ECOSSISTEMA_COMMIT=${ECOSSISTEMA_COMMIT} \
    ECOSSISTEMA_PUBLICADA_EM=${ECOSSISTEMA_PUBLICADA_EM}

USER www-data

EXPOSE 8080
