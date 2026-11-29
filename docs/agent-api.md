# API dos Agentes

Contrato entre a plataforma e qualquer Agente ([ADR 0001](adr/0001-external-agents-via-api.md), [ADR 0007](adr/0007-agent-api-namespace.md)). Base: `https://<site>/wp-json/euteajudo/v1`. Autenticação: HTTP Basic com o login e a Application Password do usuário do Agente, só por HTTPS.

Criar a conta do Agente: `wp euteajudo agent create` (mostra login, senha e URL uma única vez). Ver quando cada Agente consultou a API pela última vez: `wp euteajudo agent list`.

## Ciclo

1. `GET /queue?limit=10`: Pedidos que esperam um Agente (`eta_awaiting_triage` ou `eta_awaiting_reply`), sem reserva de outro Agente e fora da espera depois de uma falha. Ordem: autor ativo há mais tempo primeiro.
2. `POST /requests/{id}/reservation`: reserva por 10 minutos. 409 `eta_reserved` se outro Agente tiver a reserva. Renovar chamando de novo.
3. `GET /requests/{id}`: tudo o que o Agente precisa (abaixo).
4. `POST /requests/{id}/triage`: grava a Triagem e o Resumo; o status vai para `eta_awaiting_reply`.
5. `POST /requests/{id}/replies`: publica a Resposta com o Apelido de Agente do Pedido; o status vai para `eta_in_conversation` e a reserva é liberada.
6. Se a verificação falhar: `POST /requests/{id}/failures`. A reserva é liberada e o Pedido volta à fila depois de `retry_in` segundos (5, 10, 20, 40 e no máximo 60 minutos). O Administrador recebe um e-mail na primeira falha de cada Pedido. Uma nova mensagem do autor, ou uma Edição ou Resposta apagada dele, zera o contador.
7. `DELETE /requests/{id}/reservation`: devolve a reserva sem fazer nada.

`GET /vocabulary` lista os slugs aceitos na Triagem.

## Detalhe do Pedido

| Campo | Conteúdo |
|---|---|
| `id`, `status`, `title` | Pedido |
| `author_alias` | Apelido do autor, ex.: "Amigo 48213" |
| `agent_alias` | Apelido com que a Resposta será publicada neste Pedido |
| `created_at`, `author_active_at` | Datas em ISO 8601 (UTC). `author_active_at` serve para a espera de 10 minutos antes de responder |
| `messages` | Em ordem. A primeira (`id` 0) é o texto do Pedido. Cada item: `id`, `from` (`author` ou `helper`; `helper` vale para Agentes, Administradores e Ajudadores humanos), `alias`, `text`, `date`, `deleted` (Resposta apagada: `text` vem vazio), `thanked` (o autor marcou "isso me ajudou"). Só a versão atual de cada texto vem pela API |
| `last_author_message_id` | Valor que deve ir em `in_reply_to` ao responder |
| `failures`, `reserved_by_you` | Controle |
| `triage` | `main_category`, `categories`, `severity`, `risk_signals`, `summary` (vazios antes da primeira Triagem) |
| `support_services` | Serviços de apoio que combinam com a Triagem, os que batem com algum Sinal de risco primeiro: `name`, `description`, `phone`, `url`, `hours`, `scope`, `categories`, `risk_signals`, `matches_risk` |

O texto já chega com dados pessoais mascarados. A API nunca devolve ID, e-mail ou login do autor.

## Corpos

Triagem:

```json
{ "categories": ["emotional", "work-study"], "severity": "high", "risk_signals": ["suicidal-ideation"], "summary": "Uma frase." }
```

De 1 a 3 categorias, a principal primeiro; uma Gravidade; Sinais de risco opcionais; Resumo de até 300 caracteres. Slug desconhecido: 400 `eta_invalid_triage`.

Resposta:

```json
{ "text": "Texto da Resposta.", "in_reply_to": 0 }
```

## Erros

| Código | HTTP | Quando |
|---|---|---|
| `rest_forbidden` | 401/403 | Sem autenticação ou sem o papel de Agente |
| `eta_not_found` | 404 | Pedido inexistente ou encerrado |
| `eta_not_pending` | 409 | Pedido não espera Agente (em conversa ou encerrado) |
| `eta_reserved` | 409 | Outro Agente tem a reserva |
| `eta_not_reserved` | 409 | Triagem, Resposta ou falha sem reserva válida. Também quando o autor editou ou apagou o que escreveu durante a reserva ([ADR 0009](adr/0009-edit-and-delete-with-history.md)): reservar e ler de novo |
| `eta_author_wrote_again` | 409 | `in_reply_to` não é a última mensagem do autor: ler de novo e refazer |
| `eta_triage_required` | 409 | O autor escreveu e a Triagem precisa ser refeita antes da Resposta |
| `eta_invalid_triage` | 400 | Slug desconhecido, categorias demais ou Resumo vazio |

## Agente de privacidade

Rotas só para o papel `eta_privacy_agent` (capability `eta_check_privacy`), criado com `wp euteajudo agent create --privacy` ([ADR 0010](adr/0010-personal-data-layers-and-allowed-links.md)). O Agente de privacidade não acessa as rotas acima, e o Agente que responde não acessa estas. A verificação só fica ligada depois que o primeiro Agente de privacidade é criado.

1. `GET /privacy/queue?limit=20`: textos aguardando verificação, os mais antigos primeiro. Cada item: `kind` (`request` para o texto do Pedido, `reply` para uma Resposta), `id`, `waiting_since`.
2. `GET /privacy/checks/{kind}/{id}`: `revision`, `text` (como está gravado, já sem os dados certos), `hold_placeholder` (o aviso que marca cada trecho em análise) e `holds`, na ordem dos avisos no texto. Cada trecho: `hold_id`, `original`, `rule` (`number_run`, `handle` ou `network_handle`), `before` e `after` (até 80 caracteres em volta). Não traz autor, título nem nada que identifique a conta. 404 `eta_not_pending` se o texto não espera verificação.
3. `POST /privacy/checks/{kind}/{id}`: o veredito de cada trecho e, opcionalmente, trechos novos a remover.

   ```json
   {
     "revision": "…",
     "holds": [ { "hold_id": "…", "verdict": "personal", "reason": "telefone por extenso" } ],
     "remove": [ { "text": "Rua das Flores, 120", "reason": "endereço" } ]
   }
   ```

   `verdict` é `personal` (o trecho vira "[removido para proteger você]") ou `safe` (volta ao texto). Cada `remove.text` precisa aparecer exatamente no texto; todas as ocorrências são removidas. `reason` vai para o Histórico, até 200 caracteres. Resposta: `{ "checked": true }`.

| Código | HTTP | Quando |
|---|---|---|
| `eta_not_pending` | 409 | O texto não espera verificação (outro Agente ou o Administrador já concluiu) |
| `eta_changed` | 409 | O autor editou depois da leitura: ler de novo |
| `eta_invalid_verdict` | 400 | Falta veredito para algum trecho, ou o veredito é desconhecido |
| `eta_remove_not_found` | 400 | Um trecho de `remove` não está no texto (ou tem menos de 2 caracteres) |

Do lado do Agente que responde: enquanto algum texto do Pedido espera verificação, o Pedido não aparece em `/queue`, e reserva, Triagem e Resposta devolvem 409 `eta_privacy_pending`.

