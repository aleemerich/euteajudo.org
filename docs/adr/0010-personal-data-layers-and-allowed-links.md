# Proteção de dados pessoais em camadas e links permitidos

O filtro de dados pessoais (`PersonalDataMask`) usa expressões regulares. Nos testes do mantenedor, ele deixou passar dados escritos de propósito para escapar: telefone por extenso ("nove, oito, sete...") e e-mail falado ("fulano arroba gmail ponto com"). Regras de texto nunca vão pegar tudo. Sempre há outro jeito de escrever, e nomes e endereços não têm formato fixo. Ao mesmo tempo, bloquear todo link impede quem ajuda de indicar um serviço.

## Decisão

1. **Regras de texto (já em uso):** além de e-mail, telefone, CPF, CEP e links, o filtro pega:
   - e-mail falado ou com espaços ("arroba", "ponto com", "maria @ gmail . com", "fulano arroba hotmail");
   - sete ou mais números seguidos, em algarismos ou por extenso, com qualquer separador;
   - perfis de rede social ("@fulano", "insta: fulano", "meu tiktok é fulano"), com uma lista de palavras comuns que não contam como perfil.
2. **Links permitidos (já em uso):** links ficam no texto só quando apontam para um site da lista, incluindo os subdomínios. A lista junta os sites dos Serviços de apoio publicados e os sites que o Administrador cadastra em Pedidos > Sites permitidos (começa com `gov.br`). Vale para quem pede ajuda e para quem ajuda. Na conversa, esses links ficam clicáveis, abrem em outra aba e não enviam de onde a pessoa veio (`rel="noopener noreferrer nofollow"`). Os outros continuam trocados por "[removido para proteger você]".
3. **Verificação de privacidade por IA (etapa E9, ainda não feita):** um Agente separado do que responde, com um modelo barato, julga os trechos suspeitos e procura o que as regras não pegam (nomes, endereços). Desenho previsto:
   - O filtro passa a ter dois resultados: o que é certo sai na hora, como hoje; o que é só suspeito (números por extenso, perfis, dígitos soltos) vira "[informação em análise]" no texto guardado.
   - O trecho original fica separado, no metadado `_eta_privacy_holds` do Pedido ou da Resposta, com um identificador, a regra que o pegou e a data. Só o Administrador e o Agente de privacidade têm acesso.
   - O Agente de privacidade tem papel e capability próprios e uma Application Password própria. Ele usa rotas próprias na API: fila de verificações, detalhe de cada uma (o trecho com um pouco de contexto, já mascarado no resto) e veredito.
   - Veredito "pessoal": o aviso vira "[removido para proteger você]" e o original vai para o Histórico ([ADR 0009](0009-edit-and-delete-with-history.md)). Veredito "seguro": o trecho volta ao texto, também com registro no Histórico. O Agente de privacidade também pode apontar trechos novos do texto inteiro para remover.
   - Enquanto um texto tiver verificação pendente, ele não entra na fila do Agente que responde, que lê só texto já verificado. Se a verificação demorar além de um limite, o Administrador é avisado.
   - Prompts, modelo e regras do Agente de privacidade ficam no repositório privado.
4. **Revisão do Administrador:** continua possível em qualquer texto, com o Histórico guardado.

## Consequências

- No MVP, quem lê os Pedidos é a IA que responde e o Administrador. Um dado que escapa das regras vai, no pior caso, ao provedor de IA. A etapa E9 precisa estar pronta antes de existirem Ajudadores humanos, quando o risco passa a ser contato fora do site.
- Uma regra mais ampla pode pegar texto inocente. Os testes de unidade guardam exemplos dos dois lados, e cada mudança nas regras precisa manter os dois.
- Quem quiser indicar um site novo pede ao Administrador que o inclua na lista.
