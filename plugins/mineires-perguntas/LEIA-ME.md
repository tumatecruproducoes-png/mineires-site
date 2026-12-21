# Importar perguntas — Dicionário Mineirês

Põe no teste as perguntas de uma planilha, de uma vez. Depois de importadas,
elas são perguntas normais: aparecem na lista do painel e você edita, apaga
ou cria outras como sempre.

## Instalar

No painel: **Plugins → Adicionar novo → Enviar plugin**, escolha o zip e
ative. Depois vá em **Ferramentas → Importar perguntas**.

## A planilha

Você envia a sua pela própria tela, em **Ferramentas → Importar perguntas**,
no passo 1: escolha o arquivo `.csv` e clique em **Enviar planilha**. Ela
substitui a anterior, e um botão devolve a de exemplo quando você quiser.

O plugin já vem com duas: `perguntas-mineires.csv`, de exemplo, com 140
perguntas, e `modelo-perguntas.csv`, só com o cabeçalho e duas linhas para
você copiar. Abrem no Excel, no Google Planilhas ou no Numbers. Colunas:

| coluna | o que é |
|---|---|
| `tema` | o assunto, para agrupar |
| `pergunta` | o enunciado |
| `a` `b` `c` `d` | as quatro alternativas |
| `correta` | a letra da resposta certa |
| `justificativa` | a explicação |

Obrigatórias: `pergunta`, as quatro alternativas e `correta` (A, B, C ou D).
`tema` e `justificativa` podem ficar em branco. A ordem das colunas não
importa — o plugin se guia pelo nome no cabeçalho — e coluna a mais é
ignorada.

Salve sempre como **CSV**, nunca como `.xlsx`. O separador pode ser ponto e
vírgula ou vírgula; o plugin aceita os dois. Limite de 2 MB por arquivo.

A planilha enviada fica em `uploads/mineires-perguntas/`, com nome sorteado,
um `.htaccess` que nega acesso e um `index.html` vazio — ela traz o gabarito
junto, e gabarito não pode ficar à mão de quem acerta o endereço.

Não se preocupe se o gabarito da sua planilha for torto, com quase tudo em
A e B: o teste embaralha as quatro alternativas a cada tentativa, então a
letra da resposta na tela muda de candidato para candidato.

## Os quatro passos da tela

**1. A planilha** — envia o seu arquivo, diz qual está em uso, mostra
quantas perguntas tem e avisa se alguma está torta (sem enunciado, com
alternativa vazia, com resposta inválida, ou repetida dentro do arquivo).
Planilha sem as colunas obrigatórias é recusada na hora do envio, antes de
entrar no site.

**2. Inspecionar** — abre uma pergunta que já existe no seu site e mostra
com que nomes o teste guarda cada parte dela. Na maioria dos casos ele
**deduz sozinho** e mostra um botão "Usar esta sugestão", que preenche o
passo 3 para você.

> Para deduzir, ele precisa de pelo menos **uma pergunta criada à mão** no
> painel, com as alternativas preenchidas. Perguntas vindas de importação
> ele ignora de propósito — elas é que podem estar erradas.

**3. Apontar os campos** — você diz onde ficam as alternativas, a resposta e
a explicação. No fim tem uma caixa de confirmação: enquanto não marcar, o
ensaio e a importação ficam travados. É proposital.

**4. Ensaiar e importar** — o ensaio cria **uma** pergunta como rascunho,
com link para abrir e conferir. Se as alternativas caíram nos campos certos,
importe o resto. Vai de dez em dez, para não pesar na memória do servidor.

Rodar a importação de novo não duplica: perguntas com enunciado já existente
são puladas.

## Voltar atrás

O botão **Apagar as perguntas importadas** remove só o que este plugin
criou. Cada pergunta importada leva um carimbo próprio, e o botão se guia
por ele — o que você escreveu à mão não é tocado.

## Depois

Terminada a importação, pode desativar e apagar o plugin. As perguntas ficam.

## Sobre o gabarito

Nas perguntas como foram escritas, as respostas certas estavam quase todas
na mesma letra — 75 na B no primeiro lote, e todas as 40 do segundo na A.
Quem marcasse sempre a mesma letra passava sem saber nada do assunto.

A ordem das alternativas de cada pergunta foi sorteada. As frases são as
mesmas, só mudou a posição. O gabarito das 140 ficou 37 A, 34 B, 33 C e
36 D.

As 40 perguntas do segundo lote vieram sem explicação, então a coluna
`justificativa` delas está vazia. O teste funciona assim mesmo; se quiser
preencher, dá para fazer na planilha ou depois, no painel.
