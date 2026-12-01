# EuTeAjudo.org

Espaço anônimo onde pessoas que precisam de ajuda publicam o que estão vivendo e recebem respostas de quem se dispõe a ajudar.

Os termos do domínio são em português. O código é em inglês: a linha _Código_ de cada termo é a tradução oficial e deve ser usada em nomes de classes, funções, variáveis e identificadores do WordPress. Tudo o que é registrado no WordPress leva o prefixo `eta_`.

## Pessoas e papéis

**Amigo**:
Qualquer pessoa cadastrada. Para os outros Amigos, é identificada apenas pelo Apelido.
_Evitar_: usuário, pessoa, amigo aflito, membro
_Código_: `friend` · papel `eta_friend`

**Apelido**:
Nome público e anônimo, no formato "Amigo NNNNN", com número aleatório atribuído pelo sistema a toda conta do site, qualquer que seja o papel ou a forma de cadastro.
_Evitar_: nick, nome de usuário, login
_Código_: `alias` · `user_meta` `_eta_alias` (não usar `nickname`, campo nativo do WordPress)

**Ajudador**:
Amigo que completou o perfil de ajudador e aceitou o termo de responsabilidade, e por isso pode responder a Pedidos de outros Amigos.
_Evitar_: voluntário, amigo que ajuda, helper
_Código_: `helper` · papel `eta_helper`

**Candidatura**:
Formulário "Quero ajudar" que um Amigo envia para virar Ajudador: motivação, experiência, assuntos, tempo, resposta a um exemplo, cuidado de si e combinados. O Administrador aprova ou responde "Agora não". Ninguém edita nem apaga uma Candidatura; a pessoa e o Administrador podem lê-la a qualquer momento ([ADR 0011](docs/adr/0011-human-helpers.md)).
_Evitar_: inscrição, cadastro de voluntário
_Código_: `helper_application` · CPT `eta_helper_app`

**Pedidos para ajudar**:
Lista dos Pedidos que esperam Ajudadores, com só o Resumo e a Categoria de cada um. Ficam de fora os de Gravidade crítica, os ainda sem Triagem e os fechados a novos Ajudadores.
_Evitar_: mural, feed, fila
_Código_: `board` · `Participation::board()`

**Aberto a novos Ajudadores**:
Escolha do autor de um Pedido: com "não", só quem já está na conversa continua, e o Pedido sai de Pedidos para ajudar. O autor muda quando quiser.
_Evitar_: conversa fechada, privado
_Código_: `open_to_new` · metadado `_eta_closed_to_new`

**Combinados**:
Termo de responsabilidade do Ajudador, aceito item por item na Candidatura.
_Evitar_: regras, contrato
_Código_: `agreements`

**Agente**:
Sistema externo à plataforma (uma IA própria ou de terceiros) autorizado a ler Pedidos e publicar Respostas. Aparece aos Amigos com um Apelido diferente em cada Pedido.
_Evitar_: bot, robô, IA de apoio, serviço de IA
_Código_: `agent` · papel `eta_agent`

**Administrador**:
Pessoa que administra o site e pode ler, editar e responder qualquer Pedido para fins de operação e segurança.
_Evitar_: gestor, admin, moderador
_Código_: `administrator` · papel nativo `administrator`

## Pedido de ajuda

**Pedido**:
Título e texto livre, escritos pelo Amigo, em que ele conta o que está vivendo e pede ajuda.
_Evitar_: post, chamado, ticket, caso
_Código_: `help_request` · CPT `eta_help_request`

**Resumo**:
Frase única que descreve o problema de um Pedido. Todos os envolvidos a veem, exceto o autor do Pedido.
_Evitar_: título, assunto
_Código_: `summary` · `post_excerpt` do Pedido

**Resposta**:
Texto publicado dentro de um Pedido, escrito por um Ajudador, por um Agente, por um Administrador ou pelo próprio autor do Pedido.
_Evitar_: comentário, mensagem, post
_Código_: `reply` · `comment_type` `eta_reply`

**Edição**:
Mudança que quem escreveu faz no texto do Pedido ou numa Resposta, permitida enquanto ninguém mais tiver escrito depois e o Pedido estiver aberto. A conversa mostra "Editada em" com data e hora.
_Evitar_: alteração, correção
_Código_: `edit` · `MessageChanges`

**Resposta apagada**:
Resposta que quem a escreveu tirou da conversa, nas mesmas condições da Edição. A conversa mostra "Mensagem apagada em" com data e hora no lugar do texto. O texto do Pedido não pode ser apagado.
_Evitar_: excluída, removida
_Código_: `deleted` · metadado de comentário `_eta_deleted_at`

**Histórico**:
Todas as versões anteriores de um texto, com quem mudou e quando. Só o Administrador o vê, no painel, para fins de segurança e auditoria.
_Evitar_: log, revisões
_Código_: `MessageHistory` · metadado `_eta_versions`

**Verificação de privacidade**:
Leitura de cada texto novo ou editado de um Amigo por um Agente de privacidade, antes de o Agente que responde lê-lo, para tirar dados pessoais que o filtro automático não pegou.
_Evitar_: moderação, revisão
_Código_: `privacy_check` · `PrivacyChecks`

**Trecho em análise**:
Parte de um texto que o filtro achou suspeita e que aparece como "[informação em análise]" até a Verificação de privacidade decidir se é dado pessoal.
_Evitar_: trecho bloqueado, censura
_Código_: `hold` · metadado `_eta_privacy_holds`

**Agente de privacidade**:
Agente separado do que responde, com um modelo mais barato, que só faz a Verificação de privacidade. Decide sozinho; o Administrador pode concluir uma verificação atrasada pelo painel.
_Evitar_: moderador, filtro de IA
_Código_: `privacy_agent` · papel `eta_privacy_agent`

**Triagem**:
Avaliação de um Pedido que estima a Gravidade da situação e a Categoria da ajuda necessária. Todos os envolvidos a veem, exceto o autor do Pedido.
_Evitar_: classificação, análise
_Código_: `triage`

**Categoria**:
Tipo de ajuda de que o Pedido precisa, como emocional, trabalho ou violência.
_Evitar_: tipo, assunto, tag
_Código_: `category` · taxonomia `eta_category`

**Gravidade**:
Quanto a situação ameaça a vida ou a integridade e com que urgência: baixa, média, alta ou crítica.
_Evitar_: urgência, prioridade, severidade
_Código_: `severity` · taxonomia `eta_severity`

**Sinal de risco**:
Marcador objetivo detectado no texto, como ideação suicida ou pedido de dinheiro, que pode elevar a Gravidade.
_Evitar_: alerta, flag
_Código_: `risk_signal` · taxonomia `eta_risk_signal`

**Encaminhamento**:
Indicação, feita dentro de uma Resposta, de um Serviço de apoio adequado ao caso.
_Evitar_: referência, indicação, redirecionamento
_Código_: `referral`

**Serviço de apoio**:
Organização ou canal de alcance nacional ou digital, cadastrado pelo Administrador, para onde um Encaminhamento pode levar o Amigo, como o CVV.
_Evitar_: parceiro, recurso, contato
_Código_: `support_service` · CPT `eta_support_service`

**Encerramento**:
Fim de um Pedido, declarado pelo autor ou aplicado pelo sistema após 30 dias sem Respostas novas. O autor pode reabrir o Pedido.
_Evitar_: fechamento, resolução, arquivamento
_Código_: `closure` · status `eta_closed`

**Reserva**:
Marca temporária, de 10 minutos, que um Agente põe num Pedido enquanto trabalha nele, para que outro Agente não faça o mesmo trabalho.
_Evitar_: trava, lock
_Código_: `reservation` · metadado `_eta_reservation`

**Falha na verificação**:
Resposta gerada pelo Agente que não passou nas regras de conduta. O Pedido espera um intervalo crescente antes de nova tentativa, e o Administrador é avisado uma vez.
_Evitar_: erro, rejeição
_Código_: `failure` · metadado `_eta_failures`

## Situação do Pedido

**Aguardando Triagem**:
O autor publicou o Pedido ou uma Resposta nova, ou editou ou apagou o que escreveu, e o Agente ainda não refez a Triagem.
_Código_: status `eta_awaiting_triage`

**Aguardando Resposta**:
A Triagem está feita e o Pedido espera uma Resposta do Agente.
_Código_: status `eta_awaiting_reply`

**Em conversa**:
A última manifestação no Pedido é de quem ajuda.
_Código_: status `eta_in_conversation`

## Sinais do autor

**Agradecimento**:
Marca que o autor coloca numa Resposta para dizer "isso me ajudou". Só quem escreveu a Resposta a vê.
_Evitar_: curtida, like, voto
_Código_: `thanks` · metadado de comentário

**Desconforto**:
Marca que o autor do Pedido coloca numa Resposta de Ajudador para dizer "não me senti confortável com essa resposta". Ao marcar, o autor escolhe entre só avisar o site e também afastar o Ajudador (Afastamento). O Ajudador não fica sabendo; o Administrador recebe um e-mail a cada marca e um alerta quando um mesmo Ajudador chega a 3, somando os Pedidos. Respostas de Agente e do Administrador não recebem Desconforto.
_Evitar_: denúncia, reclamação, dislike
_Código_: `discomfort` · metadado de comentário

**Denúncia**:
Aviso ao Administrador sobre uma mensagem: o autor denuncia uma Resposta de Ajudador, e um Ajudador da conversa denuncia o que o autor escreveu. Tem um motivo (contato ou dados pessoais, dinheiro ou troca, ofensa ou assédio, golpe, risco, outro) e um texto opcional. Nada acontece sozinho: o Administrador lê e decide.
_Evitar_: reclamação, flag
_Código_: `report` · metadado `_eta_reports`

**Afastamento**:
Remoção silenciosa de um Ajudador de um Pedido, escolhida pelo autor junto com um Desconforto ou feita pelo Administrador no painel. Para o Ajudador afastado, o Pedido aparece como encerrado, só com o que foi escrito até o Afastamento, e ele não pode voltar.
_Evitar_: bloqueio, banimento, suspensão
_Código_: `removal` · metadado de post
