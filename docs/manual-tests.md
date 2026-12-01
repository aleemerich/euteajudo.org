# Roteiro de testes manuais

Passo a passo para ver no site local tudo o que foi implementado até a E8. Cada item diz o que fazer e o que deve acontecer. Marque `[x]` no que conferiu; anote o que estranhar, com a tela e o passo.

Tempo estimado: de 1h30 a 2h para o roteiro inteiro. Os blocos são independentes; dá para fazer em partes.

## Preparação

- [ ] No terminal, na pasta `platform/`: `ddev start`.
- [ ] Abra três abas fixas:
  - **Site**: https://euteajudo.ddev.site
  - **Mailpit** (todos os e-mails que o site manda localmente): https://euteajudo.ddev.site:8026
  - **Painel**: https://euteajudo.ddev.site/wp-admin (usuário `admin`, senha `admin`)
- [ ] Use **duas janelas**: uma normal, para o Administrador, e uma anônima, para o Amigo. Assim as duas sessões não se misturam.
- [ ] Para ver como celular: na janela anônima, F12 > ícone de celular (Toggle device toolbar) > Pixel 7.

Comandos úteis (no terminal, em `platform/`):

| Comando | Faz |
|---|---|
| `ddev wp euteajudo seed --friends=2` | Cria Amigos e Pedidos fictícios. Mostra e-mails e códigos. Senha de todos: `seed password 123` |
| `ddev wp euteajudo reply <código> "texto"` | Responde a um Pedido como Administrador |
| `ddev wp euteajudo age <código> --days=31` | Joga um Pedido para o passado (também aceita `--hours=25`) |
| `ddev wp cron event run <evento>` | Roda um agendamento na hora |
| `ddev wp euteajudo seed --clean` | Remove só o que o seed criou |

O **código** de um Pedido é a última parte do endereço da conversa: em `/meus-pedidos/k3x9q2m7a1bz/`, o código é `k3x9q2m7a1bz`.

## A. Início, identidade e páginas públicas

- [ ] **Início sem login** (janela anônima): título "Uma luz pra você.", a janela âmbar acende uma vez, há o bloco "Como funciona" e a caixa "Se não der para esperar uma resposta..." com "Ligar para o 188". O aviso de IA não fica no Início: aparece no cadastro e na conversa ([ADR 0002](adr/0002-ai-disclosure-in-the-interface.md)).
- [ ] **Início no painel**: em Páginas, a página "Início" aparece como página inicial. Edite uma frase e salve.
  - Esperado: a mudança aparece no site; a rua e a janela acesa continuam lá.
- [ ] **Imagem do tema**: em Aparência > Temas, o tema EuTeAjudo mostra a rua à noite com a janela acesa.
  - Esperado: só os botões e a janela usam âmbar.
- [ ] **Noite e Dia**: troque o tema do sistema operacional (ou, no DevTools, Rendering > `prefers-color-scheme`).
  - Esperado: o site segue o aparelho, e Noite é o padrão.
- [ ] **Rodapé**: abra "Sobre", "Termos de uso" e "Política de privacidade".
  - Esperado: as três abrem e mostram campos `[preencher: ...]`.
- [ ] **Botão "Quero começar"** sem login.
  - Esperado: leva para Criar conta.

## B. Cadastro e conta

- [ ] **Validação**: em Criar conta, clique em "Criar conta" sem marcar nada.
  - Esperado: um aviso pede a idade e o aceite.
- [ ] **Menor de 18**: marque "Tenho menos de 18 anos" e envie.
  - Esperado: a tela indica o Pode Falar e o CVV, e nenhuma conta é criada.
- [ ] **Cadastro por e-mail**: marque 18+, aceite os termos e use um e-mail inventado, como `teste1@example.org`, com senha de 6 caracteres ou mais.
  - Antes, teste os erros: sem marcar a concordância e com a senha `123`, rolando a página até o botão antes de enviar. Esperado: cada problema aparece logo acima do seu campo, o cursor vai para o primeiro campo a corrigir, a lista completa fica no topo, e a idade e o e-mail continuam preenchidos.
  - Esperado: tela "Quase lá".
  - O texto do aceite tem links para os Termos e a Política.
- [ ] **Confirmação**: no Mailpit, abra o e-mail "EuTeAjudo: confirme seu e-mail" e clique no link.
  - Esperado: você entra e cai direto em Escrever, com a mensagem de e-mail confirmado.
  - No celular aparece a barra inferior (Escrever, Meus pedidos, Conta).
- [ ] **Sair e entrar de novo**: clique em "Sair" e entre com o mesmo e-mail e senha. Tente também uma senha errada.
  - Esperado: sem pedidos, você cai em Escrever; com pedidos, em Meus pedidos.
  - A senha errada mostra uma mensagem genérica, sem dizer se o e-mail existe, e o e-mail continua preenchido.
  - Depois de 5 senhas erradas seguidas, o site pede para esperar 15 minutos.
- [ ] **Esqueci minha senha**: peça o link, abra o e-mail no Mailpit, crie uma senha nova e entre com ela.
- [ ] **Login com Google**: crie uma conta e entre com "Continuar com o Google".
  - Esperado: a conta Google também ganha um Apelido.
- [ ] **Minha conta**: clique no seu Apelido no topo.
  - Esperado: o e-mail aparece mascarado.
  - Troque a aparência entre Automática, Noite e Dia e recarregue: a escolha fica.
- [ ] **Exclusão de conta** (faça por último neste bloco, com uma conta descartável):
  - Escreva um Pedido com essa conta.
  - Em Minha conta, tente excluir sem marcar a caixa: aparece um aviso.
  - Marque a caixa e exclua: a conta some e você não consegue mais entrar com ela.
  - No Painel, o Pedido dessa conta aparece como "Encerrado".

## B2. Candidatura a Ajudador

- [ ] **Minha conta**: com um Amigo comum, a seção "Ajudar outros Amigos" tem o link "Quero ajudar".
- [ ] **Formulário incompleto**: em "Quero ajudar", envie sem responder nada.
  - Esperado: cada campo obrigatório mostra o que falta (motivação, assuntos, tempo, exemplo, cuidado de si, combinados), e o que foi escrito continua lá.
- [ ] **Enviar**: preencha tudo, com um telefone no texto da motivação, e envie.
  - Esperado: "Sua candidatura chegou". No Mailpit, o Administrador recebe "EuTeAjudo: nova candidatura a Ajudador" só com o link.
  - Voltar a "Quero ajudar" mostra que a candidatura está sendo lida e, embaixo, "Suas candidaturas", com as respostas só para leitura.
- [ ] **Painel**: em Usuários > Candidaturas a Ajudador, a candidatura aparece como "Aguardando decisão". Abra: as respostas aparecem, com o telefone trocado por "[removido para proteger você]", e ao lado estão o Apelido, a data da conta e os botões.
- [ ] **Agora não**: com outro Amigo, envie uma candidatura e responda "Agora não".
  - Esperado: o e-mail "EuTeAjudo: sobre sua candidatura", e "Quero ajudar" diz a data a partir da qual pode tentar de novo.
- [ ] **Aprovar**: na primeira candidatura, escreva uma observação e clique em "Aprovar".
  - Esperado: o e-mail "EuTeAjudo: agora você é Ajudador". Em Minha conta: "Você é Ajudador". Em Usuários, o papel é "Helper".
  - O Ajudador continua conseguindo escrever Pedidos e não entra no painel.
- [ ] **Quem decidiu**: na candidatura aprovada, o painel mostra "Aprovada em ... por" com o nome e o Apelido do Administrador. Em "Quero ajudar", o Ajudador vê a mesma linha só com o Apelido.
- [ ] **Tirar o papel**: na candidatura aprovada, clique em "Tirar o papel de Ajudador". A conta volta a ser Amigo, sem e-mail. A candidatura mostra as duas linhas: a aprovação e a retirada.
- [ ] **Só leitura**: na lista de candidaturas não há "Lixeira" nem ações em massa. Exclua a conta do Amigo recusado em Minha conta: a candidatura continua no painel, com o aviso de que a conta foi excluída.

## B3. Ajudadores na conversa

Use três janelas: o autor (Amigo comum), o Ajudador aprovado na parte B2 e o painel.

- [ ] **Sem Resumo, sem lista**: como autor, escreva um Pedido. Como Ajudador, abra "Ajudar" no menu: o Pedido não aparece, porque ainda não tem Resumo.
- [ ] **Resumo**: rode `ddev wp euteajudo summary <código> "Perdeu o emprego e não dorme."` (faz o papel da Triagem do Agente).
  - Esperado: na aba "Pedidos para ajudar", o Pedido aparece com o Resumo, "Emocional" e "Ainda sem Ajudador". O título e o texto não aparecem.
- [ ] **Ler para decidir**: abra o Pedido.
  - Esperado: o endereço é `/ajudar/<código>/`. Aparecem o Resumo, a conversa inteira e "Quero ajudar neste pedido", sem campo de resposta.
  - No painel, a caixa "Pedido" mostra "Aberto 1 vez por Ajudadores decidindo".
- [ ] **Entrar**: clique em "Quero ajudar neste pedido" e responda.
  - Esperado: o aviso "Agora você acompanha esta conversa". O Pedido sai de "Pedidos para ajudar" e aparece em "Conversas que acompanho".
  - O autor recebe "EuTeAjudo: você tem uma nova mensagem", e na conversa a resposta aparece com o Apelido do Ajudador.
- [ ] **Autor escreve de volta**: como autor, responda duas vezes seguidas.
  - Esperado: o Ajudador recebe um único "EuTeAjudo: mensagem nova numa conversa que você acompanha", sem texto. Em "Conversas que acompanho", o Pedido mostra "Mensagem nova".
- [ ] **Quem pode entrar**: como autor, em "Quem pode entrar", clique em "Deixar só quem já está aqui".
  - Esperado: o Pedido some de "Pedidos para ajudar" para outros Ajudadores. O Ajudador que já está continua lendo e respondendo. Um segundo Ajudador que tente abrir o endereço recebe página não encontrada.
  - Clique em "Abrir para novos Ajudadores": o Pedido volta à lista.
- [ ] **Deixar de acompanhar**: como Ajudador, use "Deixar de acompanhar esta conversa".
  - Esperado: o que ele escreveu fica, e o campo de resposta some.
- [ ] **Gravidade crítica**: no painel, marque a Gravidade "crítica" no Pedido. Ele some de "Pedidos para ajudar".
- [ ] **Cadastro**: numa janela anônima, em Criar conta, o consentimento fala da inteligência artificial e dos Ajudadores aprovados.
- [ ] **Busca em Pedidos para ajudar**: dê Resumo a dois Pedidos com assuntos diferentes (`ddev wp euteajudo summary <código> "Dívidas" --category=financial`). Busque uma palavra do Resumo, filtre por assunto, por "Os assuntos que escolhi" e por "Só pedidos ainda sem Ajudador".
  - Esperado: só os Pedidos certos, a contagem "N resultados" e "Limpar busca". Sem resultado: "Nenhum pedido combina com esta busca".
- [ ] **Busca em Conversas que acompanho**: filtre por "Mensagem nova" e "Encerradas", e busque pelo título.
- [ ] **Meus pedidos com muitos Pedidos**: rode `ddev wp euteajudo seed --friends=1` ou escreva mais de 20 Pedidos com o mesmo Amigo.
  - Esperado: aparecem a busca, o filtro de situação e "Página 1 de 2" com "Próxima". Os filtros continuam ao trocar de página.

## B4. Desconforto, Afastamento e Denúncia

Continue com o autor e o Ajudador da parte B3, numa conversa aberta em que o Ajudador respondeu.

- [ ] **Desconforto sem afastar**: como autor, numa Resposta do Ajudador, clique em "Não me senti confortável", deixe "Só avisar o site" e envie.
  - Esperado: embaixo da Resposta, "Você contou que não se sentiu confortável...". O Ajudador continua na conversa e não vê nada disso.
  - No Mailpit, o Administrador recebe "EuTeAjudo: desconforto com a resposta de um Ajudador", só com o link. No painel, a Resposta mostra "Desconforto marcado pelo autor em ...", e a candidatura do Ajudador mostra "Desconfortos recebidos: 1".
- [ ] **Desconforto com Afastamento**: o Ajudador responde de novo. Como autor, marque desconforto e escolha "Também tirar esta pessoa da minha conversa".
  - Esperado: como Ajudador, em "Conversas que acompanho" o Pedido aparece como encerrado. Ao abrir: "Esta conversa foi encerrada", sem campo de resposta e sem o que o autor escrever depois.
  - O Pedido não volta para "Pedidos para ajudar" desse Ajudador.
- [ ] **Alerta com 3**: repita o Desconforto em mais Pedidos com o mesmo Ajudador até somar 3. O e-mail ao Administrador muda para "EuTeAjudo: um Ajudador recebeu vários desconfortos".
- [ ] **Denúncia do autor**: numa Resposta de Ajudador, clique em "Denunciar", escolha "Pediu contato ou dados pessoais", escreva algo e envie.
  - Esperado: "Você denunciou esta mensagem...". O Administrador recebe "EuTeAjudo: uma mensagem foi denunciada". No painel, a coluna Status mostra "Denúncia nova", o filtro "Com denúncia" encontra o Pedido, e a Resposta mostra o motivo e o texto.
  - Clique em "Marcar denúncias como vistas": "Denúncia nova" some.
- [ ] **Denúncia do Ajudador**: como Ajudador que entrou numa conversa, denuncie o texto do Pedido. O Administrador recebe o e-mail.
- [ ] **Afastar pelo painel**: na caixa Pedido, clique em "Afastar deste pedido" ao lado de um Ajudador e salve. Ele passa para "Afastados".

## C. Pedido do Amigo

- [ ] **Escrever**: com um Amigo, vá em Escrever. Use o título "Teste de pedido" e um texto com um telefone, como "me liga 11912345678", e um e-mail.
  - Esperado: a conversa abre com "Pedido enviado".
  - O telefone e o e-mail viram "[removido para proteger você]".
  - O aviso sobre a IA aparece embaixo.
- [ ] **Dados escritos para escapar**: numa Resposta, escreva "meu número é nove oito sete seis cinco quatro três dois um", "meu e-mail é fulano arroba gmail ponto com" e "meu insta é fulano.silva".
  - Esperado: os três viram "[removido para proteger você]". Frases como "eu sei, eu sei" ou "o instagram é muito ruim" ficam como estão.
- [ ] **Links**: escreva "veja https://cvv.org.br e https://instagram.com/alguem".
  - Esperado: o link do CVV fica e é clicável (abre em outra aba). O do Instagram vira "[removido para proteger você]".
- [ ] **Meus pedidos**: o Pedido aparece como "Aguardando resposta".
- [ ] **Acesso de outra pessoa**: copie o endereço da conversa. Numa terceira janela anônima, entre com outro Amigo (use um do seed) e cole o endereço.
  - Esperado: página não encontrada (404).
- [ ] **Sem login**: abra o mesmo endereço numa janela anônima sem login.
  - Esperado: vai para Entrar e, depois de entrar como o autor, volta para a conversa.

## D. Respostas, agradecimento, encerramento

- [ ] **Resposta**: no terminal, rode `ddev wp euteajudo reply <código> "Oi. Estou aqui com você."`.
  - Esperado: em Meus pedidos aparece "Resposta nova" com o ponto âmbar.
  - No Mailpit chega "EuTeAjudo: você tem uma nova mensagem", sem título nem texto do Pedido.
- [ ] **Agradecimento**: abra a conversa e clique em "Isso me ajudou".
  - Esperado: o botão fica marcado. Clique de novo para desmarcar.
- [ ] **Responder**: escreva uma resposta e envie.
  - Esperado: ela aparece na conversa como "Você", e o Pedido volta para "Aguardando resposta".
- [ ] **Editar a Resposta**: embaixo da Resposta que você acabou de enviar, clique em "Editar", mude o texto e clique em "Salvar alterações".
  - Esperado: o texto novo aparece com "Editada em dd/mm/aaaa hh:mm" embaixo, no horário de Brasília.
  - A conversa não fala em versões guardadas.
- [ ] **Apagar a Resposta**: clique em "Apagar" e confirme em "Apagar mensagem".
  - Esperado: no lugar do texto aparece "Mensagem apagada em dd/mm/aaaa hh:mm".
  - "Isso me ajudou", "Editar" e "Apagar" somem dessa mensagem.
- [ ] **Texto do Pedido**: num Pedido novo, ainda sem Resposta, clique em "Editar" embaixo do texto, mude o título e o texto e salve.
  - Esperado: o título novo aparece no topo e em Meus pedidos, com "Editada em ..." embaixo do texto.
  - O texto do Pedido não tem "Apagar".
- [ ] **Depois de uma Resposta**: rode `ddev wp euteajudo reply <código> "Estou aqui."` nesse Pedido e recarregue a conversa.
  - Esperado: "Editar" some do texto do Pedido e das suas Respostas anteriores.
- [ ] **Quem ajuda também edita**: entre como Administrador, abra a conversa pelo endereço do Pedido e escreva uma Resposta.
  - Esperado: ela tem "Editar" e "Apagar" enquanto o Amigo não escrever de novo.
  - Apague essa Resposta: o Amigo vê "Mensagem apagada em ..." e volta a poder editar o que escreveu antes dela.
- [ ] **Encerrar**: em "Encerrar pedido", escolha "Estou melhor" e confirme.
  - Esperado: o aviso diz que o Pedido está encerrado, e em Meus pedidos o Pedido fica apagado.
- [ ] **Reabrir**: clique em "Reabrir pedido".
  - Esperado: o campo de resposta volta.

## E. Painel do Administrador

- [ ] **Widget**: no Painel, o widget "EuTeAjudo: Agente" mostra a última consulta (em vermelho se nunca houve consulta ou se passou de 30 minutos), a fila, os atrasados e as falhas.
- [ ] **Aviso de páginas**: há o aviso amarelo "preencha os campos marcados com [preencher: ...]", com links para as páginas.
- [ ] **Usuários**: a lista mostra a coluna de Apelido, e a busca por número encontra o Amigo.
- [ ] **Lista de Pedidos**: em Pedidos, as colunas mostram Autor (Apelido), Status, Última mensagem do autor e Respostas.
  - Teste os filtros de Gravidade, Categoria e Situação.
  - "Novo" não aparece: Pedidos não são criados pelo painel.
- [ ] **Abrir um Pedido**: a caixa "Pedido" mostra status, Apelido do autor, Apelido do Agente e falhas. As caixas "Resumo (o autor não vê)" e "Conversa" aparecem.
- [ ] **Editar com auditoria**: mude uma palavra do texto e clique em "Salvar alterações". Depois mude outra e salve de novo.
  - Esperado: o status não muda.
  - A caixa "Pedido" mostra "Histórico: 2 versões anteriores". Ao abrir, cada versão aparece com "Substituída por ... em ...".
  - Na conversa do Amigo, essa edição não aparece como "Editada", porque foi do Administrador.
- [ ] **Resposta com o próprio Apelido**: em Conversa, escreva e envie com "Responder como Amigo N (você)".
- [ ] **Resposta com o Apelido do Agente**: envie outra com "Responder como Amigo M (Apelido do Agente neste Pedido)".
  - Esperado: na janela do Amigo, cada Resposta aparece com o Apelido escolhido.
  - No painel, entre parênteses, aparece quem escreveu de verdade.
- [ ] **Editar uma Resposta**: clique em "Editar" numa Resposta, mude o texto e salve.
  - Esperado: ao voltar ao Pedido, a Resposta mostra o histórico com a versão anterior.
- [ ] **Histórico das mudanças do Amigo**: abra o Pedido em que o Amigo editou e apagou mensagens na parte D.
  - Esperado: a Resposta apagada mostra "Apagada por Amigo N em ..." e, no histórico, todas as versões, inclusive o último texto antes de apagar.
  - O texto do Pedido mostra o histórico com a versão anterior.
- [ ] **Serviços de apoio**: em Pedidos > Serviços de apoio, os 6 serviços iniciais estão lá (CVV, SAMU, 190, 180, Disque 100, Pode Falar).
  - Abra um, mude o horário e salve: o campo fica.
- [ ] **Sites permitidos**: em Pedidos > Sites permitidos, a lista começa com "gov.br", e embaixo aparecem os sites dos Serviços de apoio.
  - Inclua "https://www.mapadasaudemental.com.br/inicio" e uma linha qualquer sem site, e salve: fica só "mapadasaudemental.com.br".
  - Como Amigo, escreva um link para esse site: ele fica no texto.

## F. API do Agente

No terminal, em `platform/`:

```bash
ddev wp euteajudo agent create          # anote USER e PASSWORD (a senha só aparece agora)
U='amigo-NNNNNN'                         # o EUTEAJUDO_API_USER mostrado
P='xxxx xxxx xxxx xxxx xxxx xxxx'        # o EUTEAJUDO_API_PASSWORD mostrado
API=https://euteajudo.ddev.site/wp-json/euteajudo/v1
```

- [ ] **Sem login**: `curl -sk $API/queue`.
  - Esperado: `rest_forbidden`.
- [ ] **Fila**: `curl -sk -u "$U:$P" $API/queue`.
  - Esperado: lista de `id` dos Pedidos que aguardam. Escreva um Pedido novo como Amigo e anote o `id` dele: `ID=...`.
- [ ] **Reserva**: `curl -sk -u "$U:$P" -X POST $API/requests/$ID/reservation`.
  - Esperado: `reserved_until` 10 minutos à frente.
- [ ] **Detalhe**: `curl -sk -u "$U:$P" $API/requests/$ID`.
  - Esperado: o texto já mascarado, `author_alias`, `agent_alias` e `last_author_message_id` (0).
  - Não aparecem e-mail nem ID do autor.
- [ ] **Triagem**:

  ```bash
  curl -sk -u "$U:$P" -X POST -H 'Content-Type: application/json' \
    -d '{"categories":["emotional"],"severity":"high","risk_signals":["suicidal-ideation"],"summary":"Teste manual."}' \
    $API/requests/$ID/triage
  ```

  - Esperado: no Painel, o Pedido mostra Gravidade, Categoria e Resumo.
  - De novo no Detalhe: `support_services` traz o CVV primeiro.
- [ ] **Conflito**: como Amigo, responda no Pedido. Depois tente responder pela API:

  ```bash
  curl -sk -u "$U:$P" -X POST -H 'Content-Type: application/json' \
    -d '{"text":"Oi. Li o que você escreveu.","in_reply_to":0}' $API/requests/$ID/replies
  ```

  - Esperado: `eta_author_wrote_again` (409).
  - Refaça a Reserva, o Detalhe (anote o novo `last_author_message_id`) e a Triagem. Responda com `"in_reply_to":<esse número>`.
  - Esperado: `{"id":...}`. O Amigo vê a Resposta com o Apelido do Agente e recebe o e-mail de Resposta nova.
- [ ] **Edição durante a Reserva**: reserve o Pedido de novo. Como Amigo, escreva uma Resposta e depois edite essa Resposta. Tente a Triagem pela API.
  - Esperado: `eta_not_reserved` (409). Reserve e leia de novo: o Detalhe traz só o texto editado.
  - Como Amigo, apague essa Resposta. No Detalhe, ela vem com `"deleted": true` e `text` vazio.
- [ ] **Falha na verificação**: reserve outro Pedido e rode `curl -sk -u "$U:$P" -X POST $API/requests/<outro id>/failures`.
  - Esperado: `failures: 1`, `retry_in: 300`. No Mailpit chega um e-mail para o Administrador, sem o texto do Pedido.
  - O Pedido sai da fila por 5 minutos e aparece no filtro "Falha na verificação" do painel.
- [ ] **Widget**: no Painel, a última consulta virou "há alguns segundos".
- [ ] `ddev wp euteajudo agent list` mostra o Agente e a última consulta.

## F2. Verificação de privacidade

Liga uma regra nova para todo o site local. No fim desta parte, desligue (último passo).

- [ ] **Ligar**: rode `ddev wp euteajudo agent create --privacy` e anote USER e PASSWORD como `PU` e `PP`.
  - Esperado: a mensagem "Privacy checks are on". No Painel, o widget ganha a linha "aguardando verificação de privacidade".
- [ ] **Trecho em análise**: como Amigo, escreva um Pedido com "meu número é nove oito sete seis cinco quatro três dois e meu insta é maria.silva".
  - Esperado: a conversa mostra "[informação em análise]" nos dois lugares.
  - Em "Editar", o formulário mostra o texto completo, como você escreveu.
- [ ] **O Agente que responde espera**: com o Agente da parte F, `curl -sk -u "$U:$P" $API/queue`.
  - Esperado: o Pedido novo não aparece. Reservar devolve `eta_privacy_pending` (409).
- [ ] **Painel**: em Pedidos, o filtro "Verificação de privacidade pendente" mostra o Pedido, e a coluna Status diz "Verificação de privacidade pendente".
  - Abra o Pedido: a caixa "Verificação de privacidade" mostra cada trecho com o texto em volta.
- [ ] **Veredito pela API**:

  ```bash
  curl -sk -u "$PU:$PP" $API/privacy/queue
  curl -sk -u "$PU:$PP" $API/privacy/checks/request/<id>     # anote revision e os hold_id
  curl -sk -u "$PU:$PP" -X POST -H 'Content-Type: application/json' \
    -d '{"revision":"<revision>","holds":[{"hold_id":"<1º>","verdict":"personal","reason":"telefone"},{"hold_id":"<2º>","verdict":"safe"}]}' \
    $API/privacy/checks/request/<id>
  ```

  - Esperado: `{"checked":true}`. Na conversa, o número vira "[removido para proteger você]" e "maria.silva" volta ao texto, sem "Editada".
  - No painel, o Histórico do Pedido mostra "Verificação de privacidade por ..." com os dois trechos e o veredito de cada um.
  - Agora o Pedido aparece em `$API/queue` para o Agente que responde.
- [ ] **Decisão no painel**: escreva outra Resposta com "@maria_s". No Pedido, na caixa "Verificação de privacidade", escolha "É dado pessoal: remover" e clique em "Concluir esta verificação".
  - Esperado: o aviso "Verificação concluída" e a Resposta com "[removido para proteger você]".
- [ ] **Atraso**: escreva mais uma Resposta com "@maria_s". Rode `ddev wp post meta update <id> _eta_privacy_pending_since $(( $(date +%s) - 3600 ))` e `ddev wp cron event run euteajudo_alert_privacy_late`.
  - Esperado: no Mailpit chega "EuTeAjudo: verificações de privacidade atrasadas", só com o link, sem texto.
- [ ] **Desligar**: `ddev wp option delete eta_privacy_checks`. Conclua no painel a verificação que ficou pendente.

## G. Agendamentos

- [ ] **Encerramento por inatividade**: rode `ddev wp euteajudo age <código> --days=31` e depois `ddev wp cron event run euteajudo_close_inactive`.
  - Esperado: o Pedido fica "Encerrado" e chega o e-mail "EuTeAjudo: um pedido seu foi encerrado".
  - O Amigo consegue reabrir.
- [ ] **Alerta de 24h**: com um Pedido aguardando resposta, rode `ddev wp euteajudo age <código> --hours=25` e depois `ddev wp cron event run euteajudo_alert_late`.
  - Esperado: chega ao Administrador "EuTeAjudo: pedidos esperando há mais de 24 horas", com o link do Pedido.
  - Rodando de novo, nenhum e-mail novo chega.

## H. Celular, teclado e acessibilidade

- [ ] No modo celular, percorra Início, Criar conta, Escrever, Meus pedidos e Conversa.
  - Esperado: nada corta, nada rola para o lado, e os botões são fáceis de tocar.
- [ ] Só com o teclado (Tab, Shift+Tab, Enter, espaço), crie um Pedido e encerre.
  - Esperado: o foco aparece sempre, em Noite e em Dia.
- [ ] Opcional: com um leitor de tela (Orca no Linux), ouça a tela Escrever e uma conversa.

## I. Revisão de textos (R1)

- [ ] Leia [texts-review.md](texts-review.md): todos os textos das telas, agrupados por tela, com o texto atual e o original em inglês.
- [ ] Anote o que quer mudar (tela, texto atual, texto novo). Também valem ajustes nas páginas Sobre, Termos e Política, que são editadas direto no painel.

## Limpeza

- [ ] `ddev wp euteajudo seed --clean`. Contas criadas à mão podem ser excluídas em Minha conta ou em Usuários.
