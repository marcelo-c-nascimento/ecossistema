# Ecossistema em produção

O passo a passo do que se faz à mão para pôr o Ecossistema no ar em **https://ecossistema.markcel.com.br**. É o mesmo modelo do Conectus (`conectus/docs/PRODUCAO.md`), que já está no ar: onde um passo aqui é igual ao de lá, este arquivo diz qual é. O repositório já traz o resto:

| Arquivo                        | O que é                                                                                                      |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------ |
| `Dockerfile`                   | A imagem de produção (o mesmo modelo do Conectus: `serversideup/php:8.5-fpm-nginx`, pg_dump 18, restic 0.18) |
| `docker-compose.producao.yml`  | Os serviços do projeto Ecossistema no Coolify                                                                |
| `.github/workflows/deploy.yml` | A publicação: só a tag `vX.Y.Z` dispara os testes, a imagem e a chamada ao Coolify                           |
| `.github/workflows/tests.yml`  | Os testes, chamados só pelo deploy.yml (o push no main não roda nada)                                        |
| `.env.production.example`      | As variáveis do Coolify, sem nenhum valor secreto, com o comando que gera cada segredo                       |
| `VERSAO`                       | O número da versão. No Ecossistema ele fica no repositório; o deploy para se a tag não for o mesmo número    |

## Como fica

```
Navegador ──https──▶ Cloudflare ──▶ Traefik do Coolify ──▶ ecossistema:8080   (ecossistema.markcel.com.br)

Rede interna do projeto (sem domínio, sem porta publicada):
  ecossistema ─▶ pgsql:5432 (PostgreSQL 18: os dados, o cache, as sessões e a fila)
  fila (queue:work) · agendador (schedule:work): a mesma imagem da aplicação

Para fora, pela internet: as APIs do Encorpus (https://app.encorpus.com.br/ecossistema/v1)
e do Conectus (https://conectus.markcel.com.br/api/ecossistema/v1), assinadas por HMAC.
```

- **Uma imagem, três papéis:** `ghcr.io/marcelo-c-nascimento/ecossistema:latest`, como `ecossistema` (Nginx e PHP-FPM; o único que roda as migrations ao subir), `fila` e `agendador`. O ambiente é o mesmo nos três (`tests/Feature/ComposeDeProducaoTest.php` confere); só `AUTORUN_ENABLED` muda.
- **A fila é obrigatória.** A ativação, a conversão e a exclusão de empresas rodam nela, até 900 s cada, um job por vez (`--timeout=900`). `DB_QUEUE_RETRY_AFTER` fica em 960, acima disso, para um job em andamento não ser entregue de novo. Sem a fila, essas ações ficam paradas em "na fila".
- **O agendador** roda o backup diário. No Coolify, **não** se cria Scheduled Task.
- **A carga inicial** (os sistemas Encorpus, Conectus, Suporte e Enfeites, com os módulos) vem por migration: entra sozinha no primeiro deploy.
- **Sem Redis e sem e-mail.** Cache, sessões e fila ficam no PostgreSQL. A 1.0 sobe com `MAIL_MAILER=log`: os usuários nascem pelo terminal e pela tela **Usuários**, e a senha esquecida é refeita pelo terminal.
- **Os arquivos** (`storage/app`) ficam no volume `ecossistema-storage`, o mesmo nos três papéis.

## Ordem

1. Cloudflare: o registro de DNS.
2. Backblaze: o bucket e a chave do backup.
3. Coolify: a chave de acesso ao GitHub, o projeto, o recurso, o domínio e as variáveis. **Não clique em Deploy ainda.**
4. GitHub: o repositório, a chave de deploy e os dois segredos.
5. A primeira publicação (a tag), que já chama o Coolify.
6. Depois do primeiro deploy: o repositório do backup, o primeiro usuário e as conexões com os sistemas.

---

## 1. Cloudflare

Na zona **markcel.com.br**, em **DNS › Records**, clique em **Add record**:

| Type | Name          | IPv4 address                                                   | Proxy status      | TTL  |
| ---- | ------------- | -------------------------------------------------------------- | ----------------- | ---- |
| A    | `ecossistema` | o IP do servidor do Coolify (o mesmo de `painel` e `conectus`) | Proxied (laranja) | Auto |

Clique em **Save**. O modo de **SSL/TLS** é o da zona, o mesmo do Conectus. Se o certificado do Coolify não sair no primeiro deploy (erro 526), troque o registro para **DNS only**, faça **Redeploy** no Coolify, espere o certificado e volte para **Proxied**.

## 2. Backblaze (backup)

O mesmo esquema do Conectus (passo 2 de `conectus/docs/PRODUCAO.md`), num **bucket só do Ecossistema**:

1. **B2 Cloud Storage › Buckets › Create a Bucket**: `markcel-ecossistema` (ou outro nome livre), **Private**, Default Encryption **Enable**, Object Lock **Disable**. Anote o **Endpoint**.
2. No bucket, **Lifecycle Settings › Keep only the last version of the file › Update Bucket**.
3. **Application Keys › Add a New Application Key**: Name `ecossistema-restic`, só o bucket `markcel-ecossistema`, **Read and Write**. Copie o **keyID** e a **applicationKey** (ela aparece uma vez só).
4. A senha do repositório: `openssl rand -base64 33`. **Guarde-a também fora do servidor**: sem ela, nenhum backup abre.

A cada noite, às 4h (depois do Encorpus, às 3h, e do Conectus, às 3h30, no mesmo servidor), o `ecossistema:backup` copia o banco, por `pg_dump` direto para o restic (host e tag `ecossistema`, tag `banco`), e a pasta `storage/app` (tag `arquivos`). A retenção é de 14 diários, 8 semanais e 12 mensais, só nos snapshots do Ecossistema.

## 3. Coolify (painel.markcel.com.br)

Os passos 3.1 a 3.5 e 3.7 são os do Conectus, com estes valores:

| Passo do Conectus                 | No Ecossistema                                                                                                                                                                                                          |
| --------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 3.1 A chave de acesso             | Private Key `github-ecossistema`                                                                                                                                                                                        |
| 3.2 O projeto                     | Name `Ecossistema`, Description `Empresas, sistemas e serviços (MarkCel)`                                                                                                                                               |
| 3.3 O recurso                     | Repository URL `git@github.com:marcelo-c-nascimento/ecossistema.git`, Branch `main`, **Docker Compose**, Location `/docker-compose.producao.yml`. O Coolify lista quatro serviços: ecossistema, fila, agendador e pgsql |
| 3.4 Os domínios                   | Domains for **ecossistema**: `https://ecossistema.markcel.com.br:8080`. fila, agendador e pgsql: em branco                                                                                                              |
| 3.5 Sem deploy automático         | **Advanced › Auto Deploy** desligado                                                                                                                                                                                    |
| 3.7 O token e o webhook           | API Token `github-ecossistema`, com **deploy**; o **Deploy Webhook** do recurso                                                                                                                                         |
| 3.8 O acesso do servidor à imagem | O mesmo login do Docker no GHCR serve, se o token for _classic_ com `read:packages`                                                                                                                                     |

### 3.6 As variáveis

Na aba **Environment Variables**, clique em **Developer view** e cole o bloco abaixo, com os valores. A lista comentada está em `.env.production.example`. Gere cada segredo na hora, no seu terminal, e cole só aqui.

```
APP_KEY=base64:…                      # echo "base64:$(openssl rand -base64 32)"
APP_URL=https://ecossistema.markcel.com.br
LOG_LEVEL=warning
DB_DATABASE=ecossistema
DB_USERNAME=ecossistema
DB_PASSWORD=…                         # openssl rand -hex 24
RESTIC_REPOSITORY=s3:https://s3.<região>.backblazeb2.com/markcel-ecossistema
RESTIC_PASSWORD=…                     # passo 2.4
AWS_ACCESS_KEY_ID=…                   # keyID do Backblaze
AWS_SECRET_ACCESS_KEY=…               # applicationKey do Backblaze
ECOSSISTEMA_BACKUP_AS=04:00
ECOSSISTEMA_FUSO_DO_BACKUP=America/Sao_Paulo
MAIL_MAILER=log
```

Apague os comentários antes de salvar. Deixe desmarcado **Available at Buildtime** e clique em **Save All Environment Variables**.

Cuidados:

- **Nunca troque `APP_KEY` depois do primeiro deploy.** Os segredos das conexões com os sistemas e as credenciais das ligações ficam cifrados com ela.
- **`DB_PASSWORD` vale só na primeira subida.** O PostgreSQL grava a senha no volume ao criar o banco.
- **Nunca em produção:** `ECOSSISTEMA_REDIRECIONAR_NOMES`. Ela só serve para a demonstração local (os `*.localhost`); o compose não a repassa.
- Os tempos dos pedidos aos sistemas têm padrão no código (`config/services.php`) e não estão no compose. Para mudar um, acrescente a variável aos três papéis do `docker-compose.producao.yml` e publique.

## 4. GitHub (marcelo-c-nascimento/ecossistema)

O Ecossistema ainda não tem repositório remoto.

1. No GitHub, **+ › New repository**: `ecossistema`, **Private**, sem README. Depois, no seu terminal:

    ```
    cd ~/Projetos/ecossistema
    git remote add origin git@github.com:marcelo-c-nascimento/ecossistema.git
    git push -u origin main
    ```

2. **Settings › Deploy keys › Add deploy key**: Title `Coolify painel.markcel.com.br`, a Public Key do 3.1, **sem** write access. Faça isto antes do 3.3.
3. **Settings › Secrets and variables › Actions › New repository secret**: `COOLIFY_WEBHOOK_URL` (o Deploy Webhook) e `COOLIFY_TOKEN` (só o token, sem `Bearer`).
4. As conferências do passo 4.3 do Conectus valem igual.

## 5. A primeira publicação

No `main`, com tudo enviado e o arquivo `VERSAO` com o número da tag:

```
cat VERSAO                 # 1.0.0
git tag -a v1.0.0 -m "Ecossistema v1.0.0"
git push --follow-tags
```

O `deploy.yml` confere que a tag é o número do `VERSAO` (se não for, para antes da imagem), roda os testes (PostgreSQL), gera a imagem com o commit e a data (`ECOSSISTEMA_VERSAO`, `ECOSSISTEMA_COMMIT`, `ECOSSISTEMA_PUBLICADA_EM`), envia `:latest` e `:<sha>` ao GHCR e chama o Coolify. Acompanhe em **Actions** no GitHub e em **Deployments** no recurso.

No primeiro deploy, o contêiner `ecossistema` roda as migrations, com a carga inicial. A fila e o agendador esperam por ele (`service_healthy`). Para conferir:

```
https://ecossistema.markcel.com.br/up    → 200
https://ecossistema.markcel.com.br/login → a tela de entrada
```

No **Logs** da fila, o worker está rodando. Uma publicação que falha nos testes ou na imagem não chama o Coolify. Para repetir só a etapa que falhou: `gh run rerun <id> --failed`.

## 6. Depois do primeiro deploy

Os comandos rodam no **Terminal** do Coolify, no recurso Ecossistema, contêiner **ecossistema**.

### 6.1 O repositório do backup (uma vez)

```
restic init
php artisan ecossistema:backup
restic snapshots --host ecossistema
```

O backup deve terminar com "Banco: ok.", "Arquivos: ok." e "Retenção: ok.". Daí em diante, ele roda sozinho às 4h, pelo agendador (`php artisan schedule:list`, no contêiner **agendador**, mostra a hora em UTC).

### 6.2 O primeiro usuário

```
php artisan ecossistema:usuario seu-email@markcel.com.br --nome="Seu Nome"
```

O comando pede a senha duas vezes, sem mostrar, e recusa senha fraca. O papel padrão é `administrador`. Entre em `https://ecossistema.markcel.com.br/login`: a verificação em duas etapas é configurada no primeiro acesso. Guarde os códigos de recuperação no gerenciador de senhas. Os outros usuários nascem em **Usuários › Novo usuário**.

Sem e-mail, a senha esquecida é refeita no mesmo Terminal: `php artisan ecossistema:redefinir-acesso email@...` troca a senha e apaga a verificação em duas etapas, que volta a ser configurada no próximo acesso.

### 6.3 As conexões com os sistemas

Em **Sistemas › (o sistema)**, cartão **Conexão com o sistema**: o **Endereço da API** e o **Segredo da API** (o mesmo `ECOSSISTEMA_SEGREDO` do Coolify do sistema), **Salvar** (na barra no pé da tela) e **Testar a conexão**.

| Sistema  | Endereço da API                                      |
| -------- | ---------------------------------------------------- |
| Encorpus | `https://app.encorpus.com.br/ecossistema/v1`         |
| Conectus | `https://conectus.markcel.com.br/api/ecossistema/v1` |

O Suporte e os Enfeites não têm conexão própria: são serviços que rodam dentro do Encorpus e do Conectus. A adoção das empresas que já existem está em `docs/PUBLICACAO-1.0.md`.

## 7. Rotina

| O quê                             | Como                                                                                                                                                                                                                                   |
| --------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Publicar                          | mude o `VERSAO`, faça o commit no main e a tag anotada com o mesmo número: `git tag -a vX.Y.Z -m …` + `git push --follow-tags`                                                                                                         |
| Ver a versão no ar                | na tela ("Versão X.Y.Z", no painel), ou no Terminal: `cat VERSAO` e `printenv ECOSSISTEMA_COMMIT ECOSSISTEMA_PUBLICADA_EM`                                                                                                             |
| Logs                              | Coolify › recurso › **Logs**, por serviço (os da aplicação vão para o stderr)                                                                                                                                                          |
| Backup manual                     | `php artisan ecossistema:backup`                                                                                                                                                                                                       |
| Ver os snapshots                  | `restic snapshots --host ecossistema`                                                                                                                                                                                                  |
| Teste de restauração (trimestral) | `php artisan ecossistema:restaurar --no-banco=ecossistema_teste_de_restauracao`. Restaura noutro banco, sem mexer no Ecossistema; os arquivos vão para `storage/app/restauracoes/{data}`. Depois de conferir, apague o banco e a pasta |
| Restaurar de verdade              | pare **fila** e **agendador** no Coolify. Depois rode `php artisan down`, `php artisan ecossistema:restaurar --confirmar=ecossistema` (ou `--snapshot=<id>`) e `php artisan up`, e suba os dois de novo                                |

Depois de uma restauração de verdade, o que mudou nos sistemas depois do backup (uma empresa ativada, por exemplo) continua lá: confira as empresas recentes em **Registros**.

## O que ainda não foi conferido

- **O deploy pelo Coolify nunca rodou.** A imagem foi gerada e o compose de produção subiu localmente (17/12/2026), com os quatro serviços saudáveis: `/up` e `/login` com 200, as 16 migrations e a carga inicial (os quatro sistemas), um job processado pela fila, a agenda do backup às 4h, um backup real (restic e pg_dump dentro da imagem) e a restauração num banco à parte, que bateu com o banco em uso. Faltam o que só o servidor mostra: o certificado atrás do Cloudflare, o login do servidor no GHCR para o pacote novo e o Coolify ler o compose pela Deploy key.
- **O alerta de backup só aparece no Início.** Cada execução do `ecossistema:backup`, do `conectus:backup` e do `clinicas:backup` do Encorpus fica gravada, e o Início mostra o último de cada um (no Encorpus, o central e cada clínica), com alerta vermelho quando falhou, atrasou (mais de 26 horas sem um que deu certo; `ECOSSISTEMA_BACKUP_ATRASO_EM_HORAS` muda esse limite), nunca rodou, não está configurado ou o Conectus não respondeu. Não há aviso por e-mail nem por celular: a 1.0 não manda e-mail.
- **E-mail.** A 1.0 não manda e-mail. Para ligar depois: `MAIL_MAILER=smtp` e as variáveis `MAIL_*` do `.env.production.example`, que o compose já repassa.
