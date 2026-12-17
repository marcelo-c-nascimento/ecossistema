# Publicação da versão 1.0: Ecossistema, Encorpus e Conectus

Roteiro para executar passo a passo. Hoje estão no ar o Encorpus (v0.47.0) e o Conectus (v0.4.0), com a Spazio Salute em uso, ligados do jeito antigo. O Ecossistema ainda não existe no servidor.

Regras durante todo o roteiro:

- **Segredo nenhum no chat nem no repositório.** Gere no seu terminal, guarde no gerenciador de senhas e cole só no Coolify e nas telas indicadas.
- **No Ecossistema, nunca use "Excluir" na empresa da clínica.** Desde a Etapa 3, a exclusão apaga a clínica de verdade, no Encorpus e no Conectus.
- Onde este roteiro diz **"não sei o caminho exato"**, é porque ele não está documentado nos repositórios. Siga pela tela; não há caminho inventado aqui.
- Cada passo tem: **Fazer**, **Onde**, **Conferir** e **Se der errado**.

Referências que este roteiro usa: `conectus/docs/PRODUCAO.md` (Coolify, GitHub, Cloudflare), `encorpus/docs/operacao/multiclinica.md` (backup e restauração por clínica) e `encorpus/docs/operacao/virada-da-spazio.md` (terminais do Coolify e o "preparo da conexão").

---

## O que entra nesta publicação

| Sistema     | No ar hoje | Vai para | Commits desde a tag | Migrations novas                                                        |
| ----------- | ---------- | -------- | ------------------- | ----------------------------------------------------------------------- |
| Encorpus    | v0.47.0    | v1.0.0   | 88                  | 11 em cada clínica + 3 no central                                       |
| Conectus    | v0.4.0     | v1.0.0   | 96                  | 23                                                                      |
| Ecossistema | (nenhuma)  | v1.0.0   | 27 (sem remoto)     | instalação nova; a carga inicial (sistemas e módulos) vem por migration |

**Migrations que mexem em dado que já existe (nenhuma apaga dado da clínica):**

- **Encorpus:**
    - `orientacoes_viram_perguntas_frequentes`: copia `configuracoes_da_secretaria.orientacoes` para a tabela nova `perguntas_das_orientacoes`; o original fica.
    - `empresa_chamada_de_na_clinica`: `clinicas.chamada_de` = "Clínica".
    - `ficha_de_prontuario_da_especialidade`: preenche `especialidades.modelo_de_ficha_id` onde está vazio.
    - `chave_generica_do_contrato_de_plano_de_aulas`: renomeia a chave do modelo `contrato-pilates` para `contrato-plano-de-aulas`.
    - Duas migrations antigas (de 04/11) foram editadas; em produção elas já rodaram, então não rodam de novo.
- **Conectus:**
    - `perguntas_frequentes_a_partir_do_conhecimento`: as antigas "Perguntas e respostas" viram perguntas frequentes **ativas**. O texto livre "Informações da empresa" (`ia.informacoes`) vira um item **inativo**, "Informações da empresa (a revisar)". As chaves antigas ficam guardadas, mas a secretária deixa de ler esse texto (veja o passo F8).
    - `variacoes_do_aniversario`, `brinde_unico_do_aniversario` e `configuracoes_e_beneficios_do_aniversario`: os textos, as fotos, o modo e os códigos do aniversário passam ao modelo novo, com as configurações e os benefícios concedidos. Os códigos já entregues, e a baixa deles, viram benefícios. As colunas e chaves antigas saem depois de copiadas.
    - Nas campanhas, o desconto inteiro vira o percentual do desconto oferecido. Ele fica desligado, como antes, quando o desconto só existia no texto.
    - `modulos_da_empresa`: com o perfil "clinica", desliga Cupons, Catálogo, Vendas do ERP, Clientes VIP, Metas e Perguntas de fechamento. É exatamente o que esse perfil já escondia na v0.4.0, em que a clínica só mandava a felicitação de aniversário.
    - `negocio_fornecido_pelo_sistema`: preenche, só onde está vazio, a palavra da pessoa atendida, o nome da assistente e os resultados de atendimento.
    - `enfeites_sem_escolhas_da_empresa`: apaga as chaves `enfeites.*`. A produção não as tem, porque os Enfeites vieram depois da v0.4.0.
- **Central do Encorpus:** só colunas novas, as do Ecossistema (código, gerida, demonstração, módulos, serviços, tarefa).

**Ensaio feito em 17/12/2026 (local, bancos descartáveis, dados fictícios):**

1. Montei o esquema das duas tags com uma clínica ligada do jeito antigo, com:
    - aniversário em "brinde e desconto", códigos entregues e baixados;
    - campanhas e conversas;
    - 25 consultas marcadas pela secretária;
    - usuários e perfis.
2. Migrei até o código atual, rodando o mesmo que a imagem roda ao subir.
3. Resultado da migração: **nenhuma tabela perdeu linha**, e o conteúdo convertido conferiu (textos, percentuais, validades, prefixos e baixas).
4. Adoção pelo Ecossistema: o Encorpus, o Conectus, o Suporte e os Enfeites foram adotados sem gerar credencial nova. **O banco da clínica ficou idêntico**; no central mudaram só a marca, o código e os serviços.
5. Volta pelas migrations (`migrate:rollback`): no Encorpus e no Conectus, ela volta ao esquema da tag sem perder dado antigo.

---

## A) Conferências antes de começar

### A1. Decisões tomadas

**Fazer:** confira que as decisões da lista "Antes de começar" (no fim da resposta que acompanhou este arquivo) estão resolvidas. A D1 é obrigatória: sem o empacotamento do Ecossistema, a etapa C não existe.

### A2. Os ramos

**Fazer:** confira que os três repositórios estão limpos e no ramo certo.

**Onde:** no seu terminal.

```
git -C ~/Projetos/encorpus status --short --branch
git -C ~/Projetos/conectus status --short --branch
git -C ~/Projetos/ecossistema status --short --branch
git -C ~/Projetos/encorpus merge-base --is-ancestor origin/main v1 && echo "encorpus: main é ancestral do v1"
git -C ~/Projetos/conectus merge-base --is-ancestor origin/main v1 && echo "conectus: main é ancestral do v1"
```

**Conferir:**

- Encorpus e Conectus no `v1`, o Ecossistema no `main`, sem arquivo alterado.
- As duas linhas "main é ancestral do v1" aparecem.
- O Conectus tem o commit `e31e940` (o compose com as variáveis do Ecossistema), e o Ecossistema tem o `997f9e0` (a fila).

**Se der errado:** não comece. Se o main não for ancestral do v1, a fusão do passo E não será um fast-forward. Me chame.

### A3. As suítes

**Fazer:** rode as três suítes completas.

**Onde:** no seu terminal, com os bancos de teste da demo de pé.

```
cd ~/Projetos/encorpus && env DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=testing PHP_INI_SCAN_DIR=":$PWD/scripts" php artisan test --compact
cd ~/Projetos/conectus && env DB_HOST=127.0.0.1 DB_PORT=5462 php artisan test --compact
cd ~/Projetos/ecossistema && env DB_HOST=127.0.0.1 DB_PORT=5492 php artisan test --compact
```

**Conferir:** a última linha de cada uma tem `"result":"passed"` e `"failed"` ausente ou zero. Em 17/12/2026: Conectus 891/891 e Ecossistema 148/148.

**Se der errado:** não publique. A publicação roda as mesmas suítes no GitHub Actions e para nelas.

### A4. O que guardar antes (porque as telas antigas somem)

Ao subir, o painel `https://app.encorpus.com.br/plataforma` e o Painel MarkCel (`https://conectus.markcel.com.br/markcel`) deixam de existir: tudo passa pelo Ecossistema.

**Fazer:** anote, no gerenciador de senhas e não no chat:

1. **No Encorpus:**
    - **Onde:** `https://app.encorpus.com.br/plataforma` › Clínicas › Spazio Salute › Conectus.
    - **O que anotar:** o endereço da API, a empresa e a unidade da conexão (hoje, pela virada, `spaziosalute` e `principal`).
2. **No Conectus:**
    - **Onde:** Painel MarkCel › Empresas.
    - **O que anotar:** o identificador (slug) da empresa da clínica. Ele vai no passo F6.
    - Não sei o nome exato da coluna nessa lista.
3. **No Conectus:**
    - **Onde:** Painel MarkCel › Provedor do WhatsApp e › Sistemas ligados.
    - **O que fazer:** só olhar, para comparar depois. Os dados ficam no banco e aparecem no Ecossistema.

**Conferir:** o slug da empresa no Conectus e a empresa e unidade da conexão estão anotados.

**Se der errado:** se não achar o slug, o passo F6 falha sem mudar nada e a mensagem do passo diz qual ligação o Encorpus usa.

### A5. Avisar a clínica

**Fazer:** combine uma janela de pouco uso. Não pode ser perto das 3h, do backup do Encorpus, nem das 3h30, do Conectus. Mande o aviso da seção J.

**Conferir:** a clínica confirmou a janela e sabe que, durante a troca, o sistema e o WhatsApp podem ficar fora do ar.

**Se der errado:** remarque. Nada foi feito ainda.

---

## B) Backup completo e conferido

Faça tudo no começo da janela, com a clínica avisada.

### B1. Encorpus: backup restic do central e da clínica

**Onde:** `https://painel.markcel.com.br` › Projects › (o projeto do Encorpus) › (o ambiente, ex.: production) › (a aplicação do Encorpus) › aba **Terminal**.

**Fazer:**

```
php artisan clinicas:backup
restic snapshots --tag clinica:spaziosalute
restic snapshots --tag plataforma
```

**Conferir:**

- O backup termina sem erro (o comando sai com 0).
- As duas listas mostram um snapshot de agora: o banco e os arquivos da clínica, e o banco central.

**Se der errado:** pare aqui. O erro do backup também fica no central (`clinicas:listar`).

### B2. Encorpus: cópia dos bancos no volume

**Onde:** o mesmo Terminal.

**Fazer:**

1. Cole antes o **preparo da conexão**, a linha do início de `encorpus/docs/operacao/virada-da-spazio.md`. Ela exporta `PGHOST`, `PGPORT`, `PGUSER`, `PGPASSWORD` e `PGDATABASE` da configuração, sem mostrar a senha.
2. Depois rode:

```
pg_dump --format=custom --dbname encorpus_central --file /var/www/html/storage/app/antes-da-1.0-central.dump && echo "central: OK"
pg_dump --format=custom --dbname encorpus_spaziosalute --file /var/www/html/storage/app/antes-da-1.0-spaziosalute.dump && echo "spaziosalute: OK"
ls -lh /var/www/html/storage/app/antes-da-1.0-*.dump
pg_restore --list /var/www/html/storage/app/antes-da-1.0-spaziosalute.dump | head -12
```

**Conferir:**

- As duas linhas "OK" aparecem, e os tamanhos são maiores que zero.
- O cabeçalho do `pg_restore --list` mostra `Format: CUSTOM` e `dbname: encorpus_spaziosalute`.

**Se der errado:** se o nome de um banco não existir, confira com `psql --dbname postgres -c "\l"`. Os nomes vêm da virada da Spazio.

### B3. Conectus: backup restic e cópia do banco

**Onde:** `https://painel.markcel.com.br` › Projects › Conectus › production › (o recurso Conectus) › aba **Terminal**, contêiner **conectus**.

**Fazer:**

```
php artisan conectus:backup
restic snapshots --host conectus
PGPASSWORD="$DB_PASSWORD" pg_dump --host pgsql --username "$DB_USERNAME" --format=custom --file /var/www/html/storage/app/antes-da-1.0-conectus.dump "$DB_DATABASE" && echo "conectus: OK"
ls -lh /var/www/html/storage/app/antes-da-1.0-conectus.dump
```

**Conferir:**

- O backup termina com "Banco: ok.", "Arquivos: ok." e "Retenção: ok.".
- Há um snapshot de agora.
- Aparece "conectus: OK", com tamanho maior que zero.

**Se der errado:** pare aqui.

### B4. As variáveis de ambiente

**Onde:**

- Coolify › (a aplicação do Encorpus) › aba **Environment Variables** › **Developer view**.
- O mesmo no recurso Conectus.

**Fazer:** copie o bloco inteiro de cada um para o gerenciador de senhas, em dois itens: "Encorpus env antes da 1.0" e "Conectus env antes da 1.0". Nunca em arquivo do repositório nem no chat.

**Conferir:** os dois itens estão salvos, e você consegue abri-los.

**Se der errado:** sem essa cópia, não siga. Uma variável apagada sem querer não teria volta.

### B5. Segunda camada: o backup do servidor pelo Coolify

**Fazer:** confira que o backup do Coolify do PostgreSQL do Encorpus (com os bancos `encorpus_central` e `encorpus_spaziosalute`) rodou na última noite.

**Onde:** no recurso PostgreSQL do Encorpus, no Coolify. Não sei o caminho exato da aba de backups nem se ela tem um botão para rodar agora.

**Conferir:** a data do último backup.

**Se der errado:** não é bloqueante. B1 a B3 são a camada principal.

### B6. Teste de restauração (antes de mexer em qualquer coisa)

**Fazer:**

1. No Terminal do Encorpus, restaure a clínica num banco à parte, sem tocar nela:

    ```
    php artisan clinicas:restaurar spaziosalute --no-banco=encorpus_teste_de_restauracao
    ```

2. Depois do preparo da conexão, compare uma contagem e apague o banco de teste e a pasta que o comando indicar:

    ```
    psql --dbname encorpus_teste_de_restauracao -Atc "select count(*) from pessoas"
    psql --dbname encorpus_spaziosalute -Atc "select count(*) from pessoas"
    psql --dbname postgres -c "drop database encorpus_teste_de_restauracao"
    ```

3. No Terminal do Conectus, faça o mesmo com `php artisan conectus:restaurar --no-banco=conectus_teste_de_restauracao` e apague o banco de teste depois.

**Conferir:** as contagens batem.

**Se der errado:** o backup não serve. Não siga.

### Como restaurar (se precisar, em qualquer ponto)

- **Clínica do Encorpus** (a clínica fica "em manutenção" durante a restauração):

    ```
    php artisan clinicas:restaurar spaziosalute --confirmar=spaziosalute
    php artisan clinicas:restaurar spaziosalute --snapshot=<id> --confirmar=spaziosalute
    ```

    O primeiro restaura o último snapshot; o segundo, um snapshot específico. O comando existe na v0.47.0 e na v1.0.0.

- **Central do Encorpus**, a partir da cópia do B2, depois do preparo da conexão:

    ```
    pg_restore --clean --if-exists --single-transaction --dbname encorpus_central /var/www/html/storage/app/antes-da-1.0-central.dump
    ```

- **Conectus:**

    ```
    php artisan conectus:restaurar --confirmar=conectus
    ```

    O comando existe na v0.4.0 e na v1.0.0. Pela cópia do B3, use `pg_restore --clean --if-exists --single-transaction` com as mesmas variáveis do B3.

- **Variáveis:** cole de volta o bloco salvo no B4, em **Developer view**, e salve.

---

## C) O Ecossistema no servidor

> **Pré-requisito (decisão D1):** o Ecossistema ainda não tem `Dockerfile`, `docker-compose.producao.yml`, `.github/workflows/deploy.yml`, `.env.production.example`, repositório no GitHub nem rotina de backup. Os passos abaixo seguem o modelo do Conectus, que é o documentado e já funciona. Só podem ser executados depois que esses arquivos existirem.

Do que o Ecossistema precisa em produção:

- **A aplicação**, com o domínio `ecossistema.markcel.com.br`.
- **A fila**: `php artisan queue:work --tries=1 --timeout=900 --sleep=1`, o mesmo do `compose.yaml` local. Sem fila, a ativação, a conversão e a exclusão não rodam. `QUEUE_CONNECTION=database`, nunca `sync`.
- **Um PostgreSQL só dele.**
- **Sem agendador:** `routes/console.php` não tem tarefa.

### C1. Cloudflare: o domínio

**Onde:** zona **markcel.com.br** › **DNS › Records** › **Add record**.

**Fazer:** Type `A`, Name `ecossistema`, IPv4 = o IP do servidor do Coolify (o mesmo de `painel` e `conectus`), Proxy status **Proxied**, TTL Auto. Clique em **Save**.

**Conferir:** o registro aparece na lista.

**Se der errado:** se o certificado não sair no primeiro deploy (erro 526), troque para **DNS only**, faça **Redeploy** no Coolify e volte para **Proxied**, como no PRODUCAO.md do Conectus.

### C2. GitHub: o repositório

**Fazer:** crie o repositório privado `marcelo-c-nascimento/ecossistema` e envie o `main`.

**Onde:** no GitHub, botão **+** › **New repository**. Depois, no seu terminal:

```
cd ~/Projetos/ecossistema
git remote add origin git@github.com:marcelo-c-nascimento/ecossistema.git
git push -u origin main
```

Em seguida, como nos passos 4.1 e 4.2 do PRODUCAO.md do Conectus:

- **Settings › Deploy keys › Add deploy key**: a chave pública do Coolify.
- **Settings › Secrets and variables › Actions › New repository secret**: `COOLIFY_WEBHOOK_URL` e `COOLIFY_TOKEN`, do C3.

**Conferir:** o `main` aparece no GitHub, e os dois segredos estão listados (só os nomes).

**Se der errado:** nada foi publicado. Repita.

### C3. Coolify: projeto, recurso, domínio e fila

**Onde:** `https://painel.markcel.com.br`. Os passos seguem o 3.1 a 3.8 do PRODUCAO.md do Conectus.

**Fazer:**

1. **Keys & Tokens › Private Keys › + Add**: `github-ecossistema`.
2. **Projects › + Add**: `Ecossistema`. Abra o ambiente `production`.
3. **+ New › Private Repository (with Deploy Key)**:
    - Repository URL: `git@github.com:marcelo-c-nascimento/ecossistema.git`.
    - Branch: `main`.
    - Build Pack: **Docker Compose**.
    - Docker Compose Location: `/docker-compose.producao.yml`.
4. Aba **General**, Domains do serviço da aplicação: `https://ecossistema.markcel.com.br:8080`, se a imagem seguir a do Conectus, na porta 8080. A fila e o banco ficam sem domínio. **Save**.
5. **Advanced**: desligue **Auto Deploy**.
6. **Keys & Tokens › API Tokens**: `github-ecossistema`, com permissão **deploy**. Copie o token.
7. Aba **Webhooks**: copie o **Deploy Webhook** para o C2.

**Conferir:** o Coolify lista os serviços do compose: aplicação, fila e banco.

**Se der errado:** se o Coolify não ler o compose, confira a Deploy key (C2).

### C4. Coolify: as variáveis do Ecossistema

**Onde:** recurso Ecossistema › **Environment Variables** › **Developer view**.

**Fazer:** cole os nomes abaixo com os valores, gerados no seu terminal e guardados no gerenciador:

- `APP_KEY`: `echo "base64:$(openssl rand -base64 32)"`.
- `APP_URL`: `https://ecossistema.markcel.com.br`.
- `DB_PASSWORD`: `openssl rand -hex 24`. O host, a porta, o banco e o usuário ficam fixos no compose, como no Conectus.
- `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` e `MAIL_FROM_ADDRESS`: só se o Ecossistema for mandar convites de usuários (decisão D6). Sem isso, `MAIL_MAILER=log`.
- Opcionais, todos com padrão no código: `ECOSSISTEMA_TIMEOUT`, `ECOSSISTEMA_ESPERA_DA_CRIACAO`, `ECOSSISTEMA_INTERVALO_DA_ESPERA`, `ECOSSISTEMA_ESPERA_DA_TAREFA`, `ECOSSISTEMA_CODIGO_DO_CONECTUS` (padrão `conectus`) e `DB_QUEUE_RETRY_AFTER` (padrão 960, acima dos 900 s dos jobs).
- **Nunca em produção:** `ECOSSISTEMA_REDIRECIONAR_NOMES`. Ele só serve para a demo, porque troca os `*.localhost`. Deixe ausente.

Deixe desmarcado **Available at Buildtime** e clique em **Save All Environment Variables**.

**Conferir:** os nomes aparecem, e nenhum valor foi para o chat ou o repositório.

**Se der errado:** corrija e salve. Nada subiu ainda.

### C5. A primeira publicação do Ecossistema

**Fazer:** com o arquivo `VERSAO` em `1.0.0` (decisão D3) e tudo enviado:

```
cd ~/Projetos/ecossistema
git tag -a v1.0.0 -m "Ecossistema v1.0.0"
git push --follow-tags
```

**Onde acompanhar:** **Actions** no GitHub e **Deployments** no recurso do Coolify.

**Conferir:**

- `https://ecossistema.markcel.com.br/up` responde 200.
- `https://ecossistema.markcel.com.br/login` mostra a tela de entrada.
- No **Logs** do serviço da fila, o worker está rodando.

**Se der errado:**

- Se falhar nos testes ou na imagem, o Coolify não é chamado. Corrija e rode de novo só a etapa que falhou: `gh run rerun <id> --failed`.
- Se o contêiner não subir, veja o **Logs**. O Encorpus e o Conectus não dependem do Ecossistema para funcionar.

### C6. O primeiro usuário, com senha oculta e verificação em duas etapas

**Onde:** recurso Ecossistema › **Terminal**, contêiner da aplicação.

**Fazer:**

```
php artisan ecossistema:usuario seu-email@markcel.com.br --nome="Seu Nome"
```

O comando pede a senha duas vezes, sem mostrar na tela, e nunca por argumento. O papel padrão é `administrador`. Depois, entre em `https://ecossistema.markcel.com.br/login`. A verificação em duas etapas é configurada no primeiro acesso. Guarde os códigos de recuperação no gerenciador.

**Conferir:**

- Você entra e vê o **Início**.
- Em **Minha conta**, a verificação em duas etapas aparece ligada.
- Em **Sistemas**, estão Encorpus, Conectus, Suporte e Enfeites, vindos da carga inicial.

**Se der errado:** se perder o acesso, rode no mesmo Terminal `php artisan ecossistema:redefinir-acesso seu-email@markcel.com.br`. Os outros usuários nascem em **Usuários › Novo usuário**.

---

## D) Os segredos entre os três sistemas

Gere cada um no seu terminal (`openssl rand -hex 32`), guarde no gerenciador e cole nos dois lugares. **Faça o D1 e o D2 antes de subir o Conectus e o Encorpus (etapa E)**, para os contêineres já nascerem com eles.

| Segredo                                                 | Onde colar 1                                                     | Onde colar 2 (no passo F)                                                      |
| ------------------------------------------------------- | ---------------------------------------------------------------- | ------------------------------------------------------------------------------ |
| D1. `ECOSSISTEMA_SEGREDO` **do Encorpus**               | Coolify › aplicação do Encorpus › Environment Variables          | Ecossistema › Sistemas › Encorpus › Conexão com o sistema › **Segredo da API** |
| D2. `ECOSSISTEMA_SEGREDO` **do Conectus** (outro valor) | Coolify › recurso Conectus › Environment Variables               | Ecossistema › Sistemas › Conectus › Conexão com o sistema › **Segredo da API** |
| D3. `ECOSSISTEMA_ENDERECO` (não é segredo)              | Coolify › recurso Conectus: `https://ecossistema.markcel.com.br` | (não vai a outro lugar: são os links dos avisos de chamado)                    |
| D4. Os do próprio Ecossistema                           | C4: `APP_KEY`, `DB_PASSWORD` e, se houver, `MAIL_PASSWORD`       | (nenhum)                                                                       |

**Não mexa em nenhum destes:**

- o token e o segredo dos avisos da ligação antiga Encorpus↔Conectus (a adoção os mantém);
- `WAHA_API_KEY`;
- `RESTIC_*`;
- `AWS_*`;
- `COOLIFY_API_TOKEN`, `COOLIFY_API_URL` e `COOLIFY_APP_UUID`, do Encorpus;
- `PLATAFORMA_HOST` (`app.encorpus.com.br`) e `MULTICLINICA=true`.

Variáveis novas que não precisam de valor: `CONECTUS_ENFEITES`, do Encorpus (padrão `true`, veja D4 das decisões), e `CONECTUS_ENFEITES_ARQUIVO`, do Conectus (o padrão serve). `ENCORPUS_PACOTE_DE_PARTIDA` saiu do código; se existir no Coolify, pode ficar, porque é ignorada.

**Conferir:** nos dois recursos, as variáveis aparecem pelo nome. O valor só confere na hora do F1 e do F2 ("Testar a conexão").

**Se der errado:** um segredo diferente nos dois lados faz o "Testar a conexão" responder 401. Gere de novo e cole nos dois lados.

---

## E) A ordem de subida

**A ordem: Ecossistema (etapa C) › Conectus › Encorpus.** O Conectus e o Encorpus sobem um logo depois do outro, na mesma janela.

O motivo:

1. **O Ecossistema primeiro.** Nada depende dele para funcionar, e ao subir os outros dois, o painel da Plataforma do Encorpus e o Painel MarkCel do Conectus deixam de existir. Sem o Ecossistema no ar, só sobra o terminal para administrar.
2. **O Conectus antes do Encorpus.** O Conectus é o lado passivo: o Encorpus novo chama APIs novas do Conectus (consultas da secretária, Enfeites, Suporte), e o Conectus não depende de nada novo do Encorpus. Com o Encorpus subindo primeiro, essas telas dariam erro até o Conectus subir.
3. **A janela entre os dois deve ser curta.** O par "Encorpus v0.47.0 com Conectus v1.0.0" **não foi ensaiado**. O ensaio cobriu as duas tags juntas e as duas versões novas juntas.

### E1. Fundir o v1 no main (os dois)

**Onde:** no seu terminal.

```
cd ~/Projetos/conectus && git switch main && git merge --ff-only v1 && git push
cd ~/Projetos/encorpus && git switch main && git merge --ff-only v1 && git push
```

**Conferir:**

- Os dois `merge` dizem "Fast-forward".
- O push do main **sem tag** não publica nada, porque o workflow só roda com tag `v*`.

**Se der errado:** se o `--ff-only` recusar, pare e me chame.

### E2. Subir o Conectus

**Fazer:** confira que D2 e D3 estão no Coolify. Depois:

```
cd ~/Projetos/conectus && git tag -a v1.0.0 -m "Conectus v1.0.0" && git push --follow-tags
```

**Onde acompanhar:** Actions › Deployments do recurso Conectus.

**Conferir:**

1. `https://conectus.markcel.com.br/up` responde 200.
2. `https://conectus.markcel.com.br/markcel/login` responde 404: o Painel saiu, e isso é o esperado.
3. No Terminal do contêiner conectus, rode:

    ```
    php artisan migrate:status | tail -3
    printenv CONECTUS_VERSAO
    ```

    O esperado: a última migration é `2027_02_10_000100_configuracoes_e_beneficios_do_aniversario`, e a versão é `1.0.0`.

4. No **Logs** da fila e do agendador, nenhum erro repetido.
5. O WAHA reconectou. A sessão do WhatsApp fica no volume do WAHA; confira no Encorpus, em Conectus › Configurações › Números de WhatsApp.

**O que a clínica vê:** enquanto o compose é refeito (todos os serviços reiniciam, inclusive o WAHA), o Conectus dentro do Encorpus não carrega, e o WhatsApp fica desconectado. Mensagens que chegarem nesse intervalo devem ser entregues quando o WAHA reconectar; confira no H3.

**Se der errado:** veja a seção I, etapa E2.

### E3. Subir o Encorpus

**Fazer:** confira que D1 está no Coolify. Logo depois do E2 conferido:

```
cd ~/Projetos/encorpus && git tag -a v1.0.0 -m "Encorpus v1.0.0" && git push --follow-tags
```

**Onde acompanhar:** Actions › Deployments da aplicação do Encorpus.

**Conferir:**

1. `https://portal.clinicaspaziosalute.com.br/login` mostra a entrada da clínica.
2. `https://app.encorpus.com.br/plataforma` responde 404 (a tela saiu, e é o esperado). `https://app.encorpus.com.br/ecossistema/v1/estado` responde 401 sem assinatura, o que quer dizer que a API está no ar.
3. No Terminal da aplicação:

    ```
    php artisan clinicas:listar
    ```

    A Spazio aparece "ativa", não "em manutenção".

4. No **Logs**, o entrypoint terminou com "Todas as clínicas migradas.".

**O que a clínica vê:** durante a troca do contêiner, o sistema não abre. Depois, a entrada é a mesma, com as novidades da seção J.

**Se der errado:**

- Se a clínica ficou "em manutenção", a migração dela falhou, e o log diz onde. Veja a seção I, etapa E3.
- Não tente outra coisa antes de ler o log.

---

## F) Depois de no ar: cadastrar e adotar

No Ecossistema, `https://ecossistema.markcel.com.br`, com o seu usuário.

### F1. A conexão com o Encorpus

**Onde:** **Sistemas › Encorpus**, cartão **Conexão com o sistema**.

**Fazer:**

1. Preencha os campos:
    - Endereço da API: `https://app.encorpus.com.br/ecossistema/v1`.
    - Segredo da API: o D1.
2. **Desmarque "Pede o primeiro administrador na criação"**. A clínica já tem administrador, e com isso marcado a ativação pediria um que não é usado.
3. **Salvar a conexão** › **Testar a conexão**.

**Conferir:** a mensagem é "Encorpus respondeu (versão 1.0.0)".

**Se der errado:**

- Um 401 é segredo diferente nos dois lados: volte ao D.
- Um 404 é o endereço errado, ou falta `PLATAFORMA_HOST` ou `MULTICLINICA` no Encorpus.

### F2. A conexão com o Conectus

**Onde:** **Sistemas › Conectus**, cartão **Conexão com o sistema**.

**Fazer:** Endereço da API `https://conectus.markcel.com.br/api/ecossistema/v1`, Segredo da API = o D2. **Salvar a conexão** › **Testar a conexão**.

**Conferir:**

- A mensagem é "Conectus respondeu (versão 1.0.0)".
- O botão **Painel do Conectus** abre as abas Início, **Provedor do WhatsApp** e **Sistemas ligados**, com o que você viu no A4.

**Se der errado:** um 404 em `/api/ecossistema/v1` quer dizer que `ECOSSISTEMA_SEGREDO` não chegou ao contêiner. Confira o D2 e se o compose em produção é o do commit `e31e940`.

### F3. A empresa da clínica

**Onde:** **Empresas › Nova empresa**.

**Fazer:** Nome `Spazio Salute`. Os outros campos (razão social, CNPJ, cidade) são opcionais e só do Ecossistema. **Salvar**.

**Conferir:** a mensagem "Empresa cadastrada com o código 0001", que abre a aba **Sistemas**.

**Se der errado:** se a empresa sair com o nome errado, corrija em **Dados**. Nada foi mandado aos sistemas ainda.

### F4. Adotar o Encorpus

**Onde:** na empresa, aba **Sistemas** › **Contratar sistema**: Encorpus › **Contratar**.

**Fazer:** no painel do Encorpus:

1. **Identificador no sistema**: troque a sugestão por `spaziosalute`.
2. Deixe **Demonstração** desmarcada.
3. **Ativar**.

**Conferir:** os passos terminam assim (foram as mensagens do ensaio):

- "Empresa spaziosalute adotada em Encorpus: nada dela mudou lá; ganhou o código e a marca do Ecossistema. O Ecossistema leu de lá o nome, os módulos, a demonstração e os serviços."
- "Não precisou esperar."
- "Encorpus confirmou a empresa (ativa)."

O **Suporte** e os **Enfeites** aparecem ativados dentro do Encorpus, lidos da clínica.

**Se der errado:**

- Se o passo falhar, a mensagem diz o motivo, e nada da clínica muda. O Encorpus só grava a marca quando adota.
- Não use **Excluir**. Use **Tentar de novo** depois de corrigir.

### F5. Religar o pedido do administrador

**Onde:** **Sistemas › Encorpus** › Conexão com o sistema.

**Fazer:** marque de novo **Pede o primeiro administrador na criação** › **Salvar a conexão**. Vale para as próximas clínicas.

**Conferir:** a caixa fica marcada depois de recarregar a página.

**Se der errado:** não afeta a Spazio.

### F6. Adotar o Conectus dentro do Encorpus

**Onde:** no painel do Encorpus da empresa: ligar o **Conectus** dentro dele. Não sei o rótulo exato do botão; a rota é a de "ligar dentro".

**Fazer:** no painel do Conectus que aparece:

1. **Identificador no sistema**: o slug da empresa no Conectus, anotado no A4.
2. **Ativar**.

**Conferir:** os cinco passos terminam assim (as mensagens do ensaio):

- "Empresa (slug) adotada em Conectus: nada dela mudou lá; ganhou o código e a marca do Ecossistema…"
- "A ligação de Conectus com Encorpus já existia: ficou como está, com o token e o segredo que já funcionam (nada foi gerado)."
- "A conexão que Encorpus já tem com Conectus ficou como está."
- O teste da conexão com o nome da empresa e da clínica.
- "A conexão já existia e segue sincronizando como antes: nada foi pedido agora."

**Se der errado:** se o identificador estiver errado, o primeiro passo falha **antes de mexer em qualquer coisa**, dizendo por qual ligação o Encorpus está ligado. Corrija o identificador e use **Tentar de novo**.

### F7. Suporte e Enfeites

**Onde:** na empresa, dentro do Encorpus.

**Fazer:** confira que os dois estão como você decidiu (D4). A adoção mantém os dois ligados, como a clínica antiga tinha. Mudar aqui é mudança na clínica: faça só se tiver decidido.

**Conferir:** os dois aparecem "ativada" e ligados, ou como decidido.

**Se der errado:** se desligar sem querer, religue.

### F8. A secretária: o que a migração deixou para revisar

**Onde:** no Encorpus da clínica, em **Conectus › Configurações**, aba **Secretária virtual** › **Perguntas frequentes**.

**Fazer:** se existir o item inativo **"Informações da empresa (a revisar)"**, leia o texto. Ative-o, ou separe-o em perguntas. Até isso, a secretária não usa esse texto, que antes ela lia. Perguntas antigas sem resposta também vieram inativas.

**Conferir:** os itens que a clínica quer estão ativos.

**Se der errado:** o texto original continua guardado. É só editar o item.

---

## G) O que refazer à mão em produção (só existe na demo)

| O quê                                         | Na demo                                                                                     | Em produção                                                                                                                                                                           |
| --------------------------------------------- | ------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Enfeites: imagens das datas**               | 4 peças enviadas: Natal (topo, lateral esquerda, lateral direita) e Ano Novo (topo animado) | As 4 datas (Natal, Ano Novo, Carnaval, Páscoa) já vêm da migration, mas **sem peça**: sem Topo válido, nada aparece. Envie as imagens em **Serviços › Enfeites** (cada data › peças). |
| **Enfeites: transparência e efeito do mouse** | transparência 70/80 e efeito 70                                                             | **Serviços › Enfeites**: ajuste. Sem isso, valem os padrões.                                                                                                                          |
| **Enfeites: ordem e padrão das datas**        | ajustadas à mão                                                                             | Confira em **Serviços › Enfeites**.                                                                                                                                                   |
| **Suporte: quem recebe os chamados**          | configurado                                                                                 | **Serviços › Suporte › Configurações**: e-mail, celular e prazos (normal e urgente). Sem isso, os chamados chegam, mas ninguém é avisado.                                             |
| **Conexões dos sistemas no Ecossistema**      | apontam para `*.localhost`                                                                  | F1 e F2.                                                                                                                                                                              |
| **Usuários do Ecossistema**                   | os da demo                                                                                  | C6 e **Usuários › Novo usuário**.                                                                                                                                                     |
| **Empresas do Ecossistema**                   | as da demo                                                                                  | Só a Spazio, pela adoção (F3 a F7). Nada da demo vai para produção.                                                                                                                   |

Do código que só funciona na demo: em produção, nada disto é usado nem precisa de nada.

| Onde        | O que é                                                                                                                                                                                                                                                  |
| ----------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Ecossistema | `ECOSSISTEMA_REDIRECIONAR_NOMES` (os `*.localhost`) e o mailpit.                                                                                                                                                                                         |
| Encorpus    | `demo:popular`, que só roda em ambiente local; `conectus:ligar-demonstracao` e `scripts/ligar-demonstracoes.sh`, este com o `php -S` da IA falsa; `encorpus:preparar-e2e`; e `PLATAFORMA_HOST`/`DOMINIO_DAS_CLINICAS` com `*.localhost` no `.env` local. |
| Conectus    | `conectus:exemplo`, desligado em produção por `CONECTUS_EXEMPLO=false` no compose; `conectus:demonstracao-do-encorpus`; e o endereço `127.0.0.1:8062` do exemplo.                                                                                        |

---

## H) Conferência final na clínica

Use o seu usuário e o seu número. Não crie nem altere cadastro real.

### H1. Entrar

**Onde:** `https://portal.clinicaspaziosalute.com.br/login`.

**Fazer:** entre com a verificação em duas etapas.

**Conferir:** o Painel abre. No rodapé ou em "Sobre o sistema", a versão é 1.0.0.

**Se der errado:** se a entrada falhar para todos, veja o log (seção I, etapa E3).

### H2. Agenda

**Onde:** **Agenda**, dia de hoje e amanhã.

**Conferir:**

- As consultas estão lá, inclusive as marcadas pela secretária.
- Feriados e recessos aparecem como pendências, não como cancelamentos.

**Se der errado:** compare uma contagem com a cópia do B2, depois do preparo da conexão:

```
psql --dbname encorpus_spaziosalute -Atc "select count(*) from agendamentos"
```

### H3. WhatsApp para o seu número

**Onde:** **Conectus › Atendimento** › **Nova conversa**.

**Fazer:** mande uma mensagem curta para o **seu** celular.

**Conferir:**

- Ela chega ao seu celular.
- A situação na conversa passa a "enviada"/"entregue".
- Responda do seu celular, e a resposta aparece na conversa.

**Se der errado:** confira em Conectus › Configurações › Números de WhatsApp se o número está conectado. Se pedir QR Code, a sessão do WAHA caiu no E2: leia com o celular da clínica.

### H4. Secretária virtual

**Fazer:** do seu celular, mande ao número da clínica "Qual o endereço da clínica?".

**Conferir:**

- A secretária responde.
- Em teste, ela só responde aos números da lista de teste; confira em Configurações › Secretária virtual.

**Se der errado:** veja o F8 (o conhecimento que ficou inativo) e o **Logs** da fila do Conectus.

### H5. Lembretes

**Onde:** no Encorpus, **Conectus › Configurações › Lembretes**, e a **Fila do WhatsApp**.

**Conferir:**

- Os lembretes de amanhã estão agendados.
- No dia seguinte, eles saem no horário.

**Se der errado:** os lembretes nascem no agendador do Encorpus. Veja o **Logs** da aplicação.

### H6. Aniversário

**Onde:** no Encorpus, **Conectus › Aniversário**.

**Conferir:**

- A configuração aparece "Trazida da configuração anterior", com os textos de antes.
- A lista dos aniversariantes de hoje está certa.
- Na clínica (perfil "clinica", Cupons desligado como antes), sai só a felicitação, como já era. O aviso do módulo Cupons aparece na tela, e é esperado.

**Se der errado:** compare com o que você viu antes da subida.

### H7. Ecossistema

**Onde:** **Início** e **Registros**.

**Conferir:**

- 1 empresa, e Encorpus e Conectus "ativada".
- Nos registros, as chamadas aos sistemas, todas com 200.

**Se der errado:** um erro aqui não afeta a clínica.

### H8. Backups da noite

**Onde:** nos Terminais, no dia seguinte.

**Fazer:**

```
restic snapshots --tag clinica:spaziosalute
restic snapshots --host conectus
```

**Conferir:** há snapshots das 3h e das 3h30.

**Se der errado:** rode à mão (B1 e B3) e veja o **Logs** do agendador.

---

## I) Volta atrás

Antes de qualquer volta, faça de novo o backup do B1 e do B3: ele guarda o que a clínica fez na versão nova.

O `migrate:rollback` desfaz o **último lote**. Antes de usá-lo, confira com `php artisan migrate:status` (no Encorpus, `php artisan clinicas:executar "migrate:status"`) que as migrations novas estão todas no mesmo lote, o mais alto. Se uma subida falhou e foi repetida, pode haver dois lotes: nesse caso, use `--step=` com o número de migrations novas (23 no Conectus, 11 em cada clínica do Encorpus).

| Etapa                                   | Como desfazer                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| --------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| A, B                                    | Nada a desfazer. Apague as cópias `antes-da-1.0-*.dump` só depois da seção H.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| C (Ecossistema)                         | Pare ou apague o recurso no Coolify e o registro DNS. Não afeta o Encorpus nem o Conectus.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| D (segredos)                            | Remova as variáveis novas. Com o código antigo, elas são ignoradas.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| E1 (fusão no main)                      | Sem tag, nada foi publicado. Se precisar, `git push --force-with-lease origin <commit-da-tag>:main`. O commit da v0.4.0 é `1aadf6c48d372c0b8ccfb5747d702b58a09d6e8f`; o da v0.47.0 é `aeee18b045eac3c70055c35463f38ea983106b18`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| E2 (Conectus), se o contêiner subiu     | **1)** No Terminal do contêiner conectus **novo**: `php artisan migrate:rollback --force`. Desfaz o lote da subida (as 23 migrations). Ensaiado: volta ao esquema da v0.4.0 sem perder dado antigo; perde o que foi criado depois nas tabelas novas (chamados, perguntas frequentes, benefícios de campanha). **2)** Imagem antiga: num computador com `docker login ghcr.io` de escrita, rode `docker pull ghcr.io/marcelo-c-nascimento/conectus:1aadf6c48d372c0b8ccfb5747d702b58a09d6e8f`, depois `docker tag` da mesma imagem como `:latest`, e `docker push ghcr.io/marcelo-c-nascimento/conectus:latest`. **3)** No Coolify, **Redeploy** do recurso. **4)** O Painel MarkCel volta em `/markcel`. |
| E2 (Conectus), se o contêiner não subiu | Faça o passo 2 da linha acima (imagem antiga) e, no contêiner antigo, `php artisan conectus:restaurar --confirmar=conectus`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| E3 (Encorpus), se o contêiner subiu     | **1)** No Terminal novo: `php artisan clinicas:executar "migrate:rollback --force"`. Desfaz o lote da subida em cada clínica (as 11 migrations). Ensaiado na cópia da clínica: volta ao esquema da v0.47.0 sem perder dado antigo. O central fica como está: as 3 migrations dele só acrescentam colunas, que o código antigo ignora. **2)** Imagem antiga: o mesmo processo, com `ghcr.io/marcelo-c-nascimento/encorpus:aeee18b045eac3c70055c35463f38ea983106b18`. **3)** **Redeploy**. O `/plataforma` volta.                                                                                                                                                                                         |
| E3 (Encorpus), clínica "em manutenção"  | A migração dela falhou. Com a imagem nova, leia o log. Com a imagem antiga (passo 2 acima), `php artisan clinicas:restaurar spaziosalute --confirmar=spaziosalute`.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |
| F (adoção)                              | A adoção não muda dado da clínica. Para voltar ao código antigo, não é preciso desfazê-la: o código antigo ignora a marca. **Não use "Excluir" no Ecossistema.**                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |
| G (à mão)                               | Apague ou desfaça na mesma tela.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        |

**A partir de que ponto só dá para voltar restaurando o backup:**

- **Conectus:** se o contêiner novo não subir, porque o `migrate:rollback` precisa dele. Também quando a clínica já criou algo que importa nas tabelas novas: o rollback apaga isso, e o backup novo (feito antes da volta) é a única cópia.
- **Encorpus:** se a migração da clínica falhar no meio ("em manutenção"), ou quando a clínica já usou o que é novo (pedidos da secretária, documentos esperados, links de comprovante, recessos).
- **Em qualquer caso:** depois de uma restauração, tudo o que a clínica fez entre o backup e a restauração se perde. Por isso, decida a volta cedo, de preferência ainda na janela.

---

## J) O que muda na tela para a clínica (para avisar antes)

- **Enfeites de datas especiais** podem aparecer nas telas (moldura de Natal, Ano Novo…), quando as imagens forem enviadas (G). Cada pessoa ajusta o tamanho em Minha conta › Aparência.
- **Suporte**: um item novo no menu, abaixo de Ajuda, para abrir chamados à MarkCel, com aviso no sino.
- **Secretária virtual numa tela só**, com o que ela consulta e faz.
    - Ela passa a mandar recibo, nota e declaração em PDF na conversa.
    - Ela abre **pedidos para a equipe**, que o Administrador e o Supervisor aprovam ou recusam.
- **Perguntas frequentes** substituem "Perguntas e respostas". O texto livre de informações virou um item "a revisar" (F8).
- **Documentos recebidos**:
    - a secretária confere guia e comprovante;
    - cada aviso diz qual é o documento;
    - documento repetido aparece marcado na ficha;
    - há "Montar com IA" no novo documento.
- **Feriado e recesso não cancelam consulta:** ficam pendentes, com aviso no sino, na Agenda e no Painel.
- **Arquivos abrem num visualizador** (imagem e PDF na tela, com zoom).
- **Aniversário**: tela nova, com o histórico de configurações e os benefícios concedidos. Na clínica, segue só a felicitação, como antes.
- **Campanhas**: início e fim, brinde e desconto (estes dependem do módulo Cupons, desligado na clínica).
- No Conectus, **Secretária virtual e Inteligência artificial** viraram abas de Configurações.
- A versão mostrada passa a ser só o número (1.0.0).
