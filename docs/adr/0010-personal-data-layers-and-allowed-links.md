# Proteção de dados pessoais em camadas e links permitidos

O filtro de dados pessoais (`PersonalDataMask`) usa expressões regulares. Nos testes do mantenedor, ele deixou passar dados escritos de propósito para escapar: telefone por extenso ("nove, oito, sete...") e e-mail falado ("fulano arroba gmail ponto com"). Regras de texto nunca vão pegar tudo. Sempre há outro jeito de escrever, e nomes e endereços não têm formato fixo. Ao mesmo tempo, bloquear todo link impede quem ajuda de indicar um serviço.

## Decisão

1. **Regras de texto (já em uso):** além de e-mail, telefone, CPF, CEP e links, o filtro pega:
   - e-mail falado ou com espaços ("arroba", "ponto com", "maria @ gmail . com", "fulano arroba hotmail");
   - sete ou mais números seguidos, em algarismos ou por extenso, com qualquer separador;
   - perfis de rede social ("@fulano", "insta: fulano", "meu tiktok é fulano"), com uma lista de palavras comuns que não contam como perfil.
2. **Links permitidos (já em uso):** links ficam no texto só quando apontam para um site da lista, incluindo os subdomínios. A lista junta os sites dos Serviços de apoio publicados e os sites que o Administrador cadastra em Pedidos > Sites permitidos (começa com `gov.br`). Vale para quem pede ajuda e para quem ajuda. Na conversa, esses links ficam clicáveis, abrem em outra aba e não enviam de onde a pessoa veio (`rel="noopener noreferrer nofollow"`). Os outros continuam trocados por "[removido para proteger você]".
3. **Verificação de privacidade por IA (etapa E9; a plataforma está pronta desde a 0.15.0):** um Agente separado do que responde, com um modelo barato, julga os trechos suspeitos e procura o que as regras não pegam (nomes, endereços).
   - **Certo ou suspeito:** o filtro tem dois resultados. O que é certo (e-mail com @ ou falado, telefone com dígitos, CPF, CEP, link fora da lista) sai na hora e é descartado: nunca é gravado. O que é só suspeito (sete ou mais números seguidos, "@perfil", "insta é fulano") vira "[informação em análise]" no texto gravado.
   - **Onde fica o original:** no metadado `_eta_privacy_holds` do Pedido ou da Resposta, na ordem dos avisos no texto, com um identificador e a regra que o pegou. Só o Administrador e o Agente de privacidade têm acesso. Se alguém digitar "[informação em análise]" de propósito, o filtro troca os colchetes por parênteses, para a ordem não mudar.
   - **Quem passa pela verificação:** todo texto novo ou editado de um Amigo, mesmo sem trecho suspeito, porque o Agente de privacidade lê o texto inteiro. Textos do Administrador e dos Agentes só passam pelo filtro.
   - **Agente de privacidade:** papel `eta_privacy_agent`, capability `eta_check_privacy` e Application Password própria, criada com `wp euteajudo agent create --privacy`. Ele usa só as rotas `/privacy/` da API ([agent-api.md](../agent-api.md)) e não acessa as do Agente que responde, nem o contrário.
   - **Ele decide sozinho, sem aprovação do mantenedor:** veredito "pessoal" troca o aviso por "[removido para proteger você]"; "seguro" devolve o trecho ao texto; trechos novos apontados por ele também são removidos. Todos os originais e vereditos, com o motivo, ficam no Histórico ([ADR 0009](0009-edit-and-delete-with-history.md)), visível só para o Administrador, para auditoria. A conversa não mostra "Editada" por causa disso.
   - **O Agente que responde espera:** enquanto um texto do Pedido tiver verificação pendente, o Pedido fica fora da fila e a Reserva, a Triagem e a Resposta são recusadas com `eta_privacy_pending`.
   - **Atraso:** depois de 30 minutos sem verificação, o Administrador recebe um e-mail sem conteúdo e pode concluir a verificação na caixa "Verificação de privacidade" do Pedido. O widget do Painel mostra pendentes e atrasados, e a lista de Pedidos tem o filtro "Verificação de privacidade pendente".
   - **Liga e desliga:** a verificação só liga quando o primeiro Agente de privacidade é criado. Antes disso, os trechos suspeitos também são removidos na hora, para nada esperar por um Agente que não existe.
   - **Edição:** quem escreveu vê o próprio texto completo no formulário de edição. Ao salvar, o texto novo passa pelo filtro de novo, e os trechos que estavam em análise ficam na versão anterior do Histórico.
   - Prompts, modelo e regras do Agente de privacidade ficam no repositório privado (`docs/privacy-agent.md`).
4. **Revisão do Administrador:** continua possível em qualquer texto, com o Histórico guardado.

## Consequências

- No MVP, quem lê os Pedidos é a IA que responde e o Administrador. Um dado que escapa das regras vai, no pior caso, ao provedor de IA. A etapa E9 precisa estar pronta antes de existirem Ajudadores humanos, quando o risco passa a ser contato fora do site.
- Uma regra mais ampla pode pegar texto inocente. Os testes de unidade guardam exemplos dos dois lados, e cada mudança nas regras precisa manter os dois.
- Quem quiser indicar um site novo pede ao Administrador que o inclua na lista.
