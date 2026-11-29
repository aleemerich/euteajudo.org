# Editar e apagar mensagens, com o histórico guardado

Quem escreve no EuTeAjudo.org fala de si mesmo. É comum perceber depois que algo saiu errado, ou se arrepender de ter contado alguma coisa. Até a versão 0.12.0, nada podia ser mudado depois do envio. Decidimos que **quem escreveu um texto pode editá-lo, ou apagá-lo se for uma Resposta, enquanto ninguém mais tiver escrito depois dele e o Pedido estiver aberto**. A regra vale para o Amigo e para quem ajuda. Quando chega uma Resposta de outra pessoa, o texto anterior fica fixo, para que ninguém leia uma resposta a palavras que já mudaram.

## Regras

- O texto do Pedido (título e texto) pode ser editado, mas não apagado. Para tirar um Pedido de cena existe o Encerramento.
- Respostas podem ser editadas e apagadas. Vários textos seguidos do mesmo autor continuam alteráveis até alguém responder.
- Uma Resposta apagada não conta como "alguém escreveu depois". Se quem ajuda apaga a sua Resposta, o Amigo volta a poder editar o texto anterior.
- A edição passa pelo mesmo mascaramento de dados pessoais de um texto novo.
- Na conversa, as duas pessoas veem "Editada em dd/mm/aaaa hh:mm" embaixo do texto, ou "Mensagem apagada em dd/mm/aaaa hh:mm" no lugar dele, no fuso do site. Edições que o Administrador faz no painel em texto de outra pessoa (por exemplo, para tirar um dado pessoal) não aparecem como edição na conversa.
- A conversa não avisa que as versões anteriores ficam guardadas, para não pesar para quem pede ajuda. Isso fica explicado na Política de privacidade e nos Termos de uso.

## Histórico

- Toda mudança de texto, por qualquer caminho (conversa, painel, API REST), guarda a versão substituída com quem mudou e quando (`MessageHistory`, metadado `_eta_versions` no Pedido e na Resposta). O histórico só aparece no painel, para o Administrador. Ele serve para entender o que aconteceu se houver um problema ou um desentendimento.
- Uma Resposta apagada tem o texto esvaziado no próprio comentário e guardado só no histórico (`_eta_deleted_at`, `_eta_deleted_by`). Assim, nada que leia comentários consegue mostrá-lo.
- Antes da 0.13.0 o site guardava só o primeiro texto original de uma edição. A migração 0.13.0 move esse original para o histórico.

## Agentes

- A API devolve só a versão atual. Uma Resposta apagada aparece com `deleted: true` e `text` vazio.
- Quando o autor edita ou apaga, o Pedido volta para Aguardando Triagem (ou Em conversa, se o que ficou por último é uma Resposta de quem ajuda) e a Reserva termina. A Triagem ou a Resposta que o Agente estava preparando é recusada com `eta_not_reserved`, e ele reserva e lê o Pedido de novo. O contador de falhas zera, como acontece com uma mensagem nova do autor.
- Agentes não editam nem apagam pela API.

## Consequências

- Quem apaga ou edita por arrependimento tira o texto da conversa, mas não do histórico nem do que um Agente já tinha lido e enviado a um provedor de IA. A Política de privacidade diz isso.
- Depois que a conta é excluída, o histórico segue a mesma regra dos textos: fica guardado com o Apelido, sem ligação com dado de contato.
