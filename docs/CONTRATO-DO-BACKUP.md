# Contrato do backup: o que cada sistema informa ao Ecossistema

O cartão **Backups** do Início do Ecossistema mostra o backup do próprio Ecossistema e o de cada item de **Sistemas** marcado como **sistema**. Os serviços ficam de fora, porque rodam dentro de um sistema e não têm backup próprio. Não há nome de sistema no código: um sistema cadastrado aparece sozinho no cartão.

Cada sistema informa o próprio backup por uma rota da API que ele já tem com o Ecossistema: o mesmo endereço e a mesma assinatura HMAC das outras chamadas. O alerta é decidido no Ecossistema, com a mesma regra para todos.

## A rota

`GET {endereço da API}/backup`, assinada como as outras chamadas do Ecossistema. Responde `200` com JSON.

## A resposta

São aceitas duas formas.

**Um item só**, quando o sistema tem um backup só (é o caso do Conectus):

```json
{
    "configurado": true,
    "horario": "03:30",
    "fuso": "America/Sao_Paulo",
    "ultimo": {
        "em": "2027-03-10T03:31:12-03:00",
        "ok": false,
        "partes": [
            { "parte": "Banco", "ok": true, "erro": null },
            { "parte": "Arquivos", "ok": false, "erro": "repositório ocupado" }
        ]
    },
    "ultimo_ok_em": "2027-03-09T03:30:58-03:00"
}
```

**Vários itens**, em `itens`, quando o sistema tem mais de um backup (é o caso do Encorpus: o banco central e cada clínica). Cada item tem os mesmos campos da forma de um item só, mais dois:

- `chave`: o identificador do item, que não muda (o slug da clínica, por exemplo);
- `nome`: o nome mostrado.

```json
{
    "fuso": "America/Sao_Paulo",
    "itens": [
        {
            "chave": "central",
            "nome": "central",
            "configurado": true,
            "horario": "03:00",
            "ultimo": null,
            "ultimo_ok_em": null
        },
        {
            "chave": "aurora",
            "nome": "Clínica Aurora",
            "configurado": true,
            "horario": "03:00",
            "ultimo": { "em": "…", "ok": true, "partes": [] },
            "ultimo_ok_em": "…"
        }
    ]
}
```

No cartão, cada item vira uma linha chamada "Sistema · nome", como "Encorpus · Clínica Aurora".

## Os campos

| Campo           | Tipo                         | O que é                                                                                                                    |
| --------------- | ---------------------------- | -------------------------------------------------------------------------------------------------------------------------- |
| `configurado`   | booleano                     | O backup tem para onde ir, por exemplo o repositório do restic definido. Com `false`, o backup não roda.                   |
| `horario`       | texto `HH:MM` ou `null`      | O horário diário do backup, no fuso do sistema.                                                                            |
| `fuso`          | texto, opcional              | O fuso do horário.                                                                                                         |
| `ultimo`        | objeto ou `null`             | A última execução, tenha dado certo ou não. `null` quando nunca rodou.                                                     |
| `ultimo.em`     | data ISO 8601                | Quando a execução terminou.                                                                                                |
| `ultimo.ok`     | booleano                     | `true` só se todas as partes deram certo.                                                                                  |
| `ultimo.partes` | lista de `{parte, ok, erro}` | O resultado de cada parte, como banco, arquivos ou retenção. O alerta cita as partes que falharam, com o erro de cada uma. |
| `ultimo_ok_em`  | data ISO 8601 ou `null`      | Quando terminou a última execução que deu certo. É dela que sai o "atrasado".                                              |

## A regra do alerta (no Ecossistema, igual para todos)

| Situação no cartão | Quando                                                                                                                                                                       |
| ------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Não configurado    | `configurado` não é `true`.                                                                                                                                                  |
| Nunca rodou        | `ultimo` é `null`.                                                                                                                                                           |
| Falhou             | `ultimo.ok` não é `true`.                                                                                                                                                    |
| Atrasado           | `ultimo_ok_em` é `null` ou tem mais de `ECOSSISTEMA_BACKUP_ATRASO_EM_HORAS` horas (padrão 26).                                                                               |
| Sem resposta       | O sistema não tem a conexão (API) cadastrada, ou não tem a rota (`404`), ou está fora do ar, ou devolveu `itens` vazio. A linha não some: aparece com alerta e com o motivo. |
| Em dia             | Nenhuma das situações acima. É a única sem alerta.                                                                                                                           |

## Para um sistema novo

1. Registre cada execução do backup, com a data, o resultado de cada parte e o erro, e guarde a data da última execução que deu certo.
2. Responda o `GET backup` numa das duas formas acima, na API assinada que o Ecossistema já usa.
3. Cadastre o sistema em Sistemas, marcado como sistema, com a conexão (API). Ele aparece no cartão sozinho; não há código a mudar no Ecossistema.

Onde já está implementado:

- **Conectus:** `app/Http/Controllers/Ecossistema/BackupController.php`, na forma de um item só.
- **Encorpus:** `app/Http/Controllers/Ecossistema/BackupPeloEcossistemaController.php`, em `itens`.
- **Ecossistema:** a leitura e o alerta estão em `app/Support/Backup/SituacaoDosBackups.php`.
