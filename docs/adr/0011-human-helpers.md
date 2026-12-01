# Ajudadores humanos no lançamento

O MVP previa só o Agente de IA respondendo e deixava os Ajudadores humanos para depois, por causa da carga emocional sobre quem ajudava no projeto anterior. Em 29/11/2026 o mantenedor decidiu abrir o site já com Ajudadores, com estas regras.

## Quem é Ajudador

- Qualquer Amigo com e-mail confirmado pode se candidatar em "Quero ajudar" (`/quero-ajudar/`). O formulário pergunta a motivação, a experiência, as Categorias em que a pessoa se sente à vontade, os assuntos que prefere evitar, o tempo disponível, como ela responderia a uma mensagem de exemplo e como cuida de si. Ela também aceita os combinados (termo de responsabilidade). Não pedimos nome, telefone nem documento: o anonimato vale também para quem ajuda.
- O Administrador lê a candidatura no painel e aprova ou responde "Agora não". Aprovar muda o papel da conta para `eta_helper`; quem é Ajudador continua podendo pedir ajuda como qualquer Amigo. "Agora não" permite nova candidatura depois de 30 dias. O Administrador também pode mudar o papel direto em Usuários e tirar o papel de Ajudador a qualquer momento.
- A candidatura fica ligada à conta e nunca é editada nem apagada, nem pelo Administrador. A pessoa lê as próprias candidaturas em "Quero ajudar", com a data do envio, a situação e a data de cada decisão com o Apelido de quem decidiu (aprovação, "Agora não" e, se houver, a retirada do papel, registrada à parte); o Administrador lê no painel, junto com a observação particular, que a pessoa não vê. Depois da exclusão da conta, as candidaturas continuam guardadas com o Apelido, como referência se houver algum problema.

## Como o Ajudador chega a um Pedido

- **Pedidos para ajudar:** lista dos Pedidos abertos a novos Ajudadores. Mostra só o Resumo e a Categoria, nunca o texto. Pedidos de Gravidade crítica não aparecem: crise fica com o Agente, os serviços de emergência e o Administrador.
- **Ver o Pedido:** o Ajudador pode abrir o Pedido para ler a conversa inteira e decidir. A leitura fica registrada (quem e quando), visível só para o Administrador.
- **Entrar para ajudar:** a partir daí ele participa da conversa e o Pedido aparece em "Conversas que acompanho". Muda o ADR 0005 só nisto: além do autor e do Administrador, podem ver um Pedido os Ajudadores que entraram nele e, enquanto o Pedido estiver aberto a novos Ajudadores, os que abrirem para decidir.
- **Sem limites:** não há teto de Ajudadores por Pedido nem de conversas por Ajudador.

## O que o Amigo controla

- **Aberto a novos Ajudadores (sim ou não):** com "não", o Pedido sai da lista e só quem já entrou continua. O Amigo muda quando quiser.
- **Desconforto:** numa Resposta de Ajudador, o autor marca "Não me senti confortável" e escolhe entre "Só avisar o site" e "Também tirar esta pessoa da minha conversa" (Afastamento). O Ajudador não fica sabendo. O Administrador recebe um e-mail sem conteúdo a cada marca e um alerta quando um Ajudador chega a 3 Desconfortos, somando os Pedidos; tirar o papel de Ajudador continua sendo decisão dele.
- **Afastamento:** o Ajudador afastado deixa de acompanhar o Pedido, não volta pela lista e vê a conversa como encerrada, só até o momento do Afastamento. O Administrador também pode afastar um Ajudador pela caixa Pedido no painel.
- **Denúncia:** o autor denuncia uma Resposta de Ajudador, e um Ajudador da conversa denuncia o que o autor escreveu, com um motivo e um texto opcional. O Administrador recebe um e-mail sem conteúdo, vê as denúncias no painel (filtro "Com denúncia") e as marca como vistas. Nada acontece automaticamente. Mensagens do Agente e do Administrador não são denunciadas por aqui.

## Como ficou na tela

- A página "Ajudar" (`/ajudar/`, no menu só para Ajudadores) tem duas abas: "Pedidos para ajudar" e "Conversas que acompanho", com paginação de 20 em 20. A lista de Pedidos mostra Resumo, Categoria principal, quantos Ajudadores já estão e a data; os mais antigos primeiro. Um Pedido só entra nela depois da Triagem (precisa de Resumo) e sem verificação de privacidade pendente.
- O Ajudador abre a conversa em `/ajudar/<código>/`; o autor continua em `/meus-pedidos/<código>/`. Antes de entrar, o Ajudador vê o Resumo, a conversa inteira e o botão "Quero ajudar neste pedido", sem campo de resposta. Depois de entrar, responde e pode "Deixar de acompanhar"; o que escreveu fica.
- O autor vê "Quem pode entrar" na conversa, com o botão para deixar só quem já está ou abrir de novo. O autor nunca vê o Resumo.
- Quando o autor escreve, cada Ajudador da conversa recebe um e-mail sem conteúdo, e só um até abrir a conversa de novo. Quando um Ajudador escreve, o autor recebe o aviso de Resposta nova de sempre.
- No painel, a caixa "Pedido" mostra os Ajudadores com a data de entrada, se o Pedido está fechado a novos e cada abertura por Ajudador que estava decidindo.
- O consentimento do cadastro (versão 2026-11-29), o aviso na conversa, a Política de privacidade e os Termos de uso dizem que Ajudadores aprovados também leem e respondem.

## Agente e privacidade

- O Agente continua respondendo mesmo com Ajudadores na conversa.
- A verificação de privacidade (ADR 0010) precisa estar ligada antes de Ajudadores lerem Pedidos, porque um dado que escapa passa a poder virar contato fora do site.

## Listas grandes

Meus pedidos, Pedidos para ajudar e Conversas que acompanho têm busca, filtros e paginação no servidor (20 por página), com os filtros no endereço da página (`busca`, `situacao`, `categoria`, `sem_ajudador`, `pagina`):

- Meus pedidos: busca no título e situação (Resposta nova, Aguardando resposta, Em conversa, Encerrado). O formulário só aparece quando há mais de 20 Pedidos ou um filtro em uso.
- Pedidos para ajudar: busca no Resumo, assunto (um específico ou "os assuntos que escolhi" na candidatura) e "só pedidos ainda sem Ajudador".
- Conversas que acompanho: busca no título e situação (mensagem nova, abertas, encerradas).

"Resposta nova" e "mensagem nova" dependem da última visita de cada pessoa, então esses dois filtros são resolvidos em PHP sobre a lista da pessoa, que é pequena. A participação fica num metadado por Ajudador no Pedido (uma linha por pessoa), dentro das estruturas nativas (ADR 0003). Se o volume passar de centenas de milhares de Pedidos, vale rever com uma tabela própria.

## Etapas

1. Papel Ajudador, candidatura e aprovação no painel (0.16.0).
2. Pedidos para ajudar, Ver o Pedido e Entrar para ajudar (0.17.0).
3. Conversa com várias pessoas e Conversas que acompanho (0.17.0).
4. Aberto a novos Ajudadores (0.17.0).
5. Busca, filtros e paginação nas três listas (0.17.0, sem migração).
6. Desconforto, Afastamento e Denúncia (0.17.0, sem migração).
