# UAI Card — cadastro e prova (plugin WordPress)

O produto só é vendido para quem preenche o cadastro do candidato e é aprovado
na prova teórica de questões sorteadas. Funciona com o WooCommerce e com
qualquer tema (foi feito para combinar com o Livro Único, mas não depende dele).

O fluxo é: **cadastro com foto → prova de 25 questões → aprovado, o cartão é
preenchido com os dados dele e vira o produto → paga a taxa de emissão → o
cartão cai na sua fila de impressão, quatro por folha A4.**

O cartão é uma paródia da velha carteira de identidade de papel: mesmo tamanho
(10,2 × 6,8 cm, o que o Decreto 89.250/1983 manda), mesmo arranjo de campos,
mesmo fundo numismático e o mesmo arranjo de campos, só que na cor do UAI
Card.

---

## 1. Instalação

1. **Plugins → Adicionar novo → Enviar plugin** → escolha `teste-mineires.zip` → **Instalar agora** → **Ativar**.
2. Na ativação o plugin cria sozinho:
   - a tabela de tentativas no banco;
   - a página **UAI Card** (`/uai-card/`), já com o shortcode `[teste_compra]`.
3. Vá em **Teste de compra → Configurações** e, em **Produto protegido**,
   escolha o **UAI Card**. Enquanto nada for escolhido o teste não bloqueia
   produto nenhum, e o painel avisa disso. O livro e os demais produtos
   continuam à venda para todo mundo, sem passar pela prova.

> Se quiser o teste em outra página, basta colar o shortcode `[teste_compra]`
> onde preferir — e apontar o link do menu para lá.

## 2. O cadastro do candidato

Antes das questões, o candidato preenche: nome completo, **fi di quem** (nome
do pai, nome da mãe ou quem criou), **cidade onde nasceu** e **estado onde
nasceu** (um menu com as 27 siglas), cidade onde mora em Minas, **mineiro desde
(ano)**, cidades mineiras onde já morou, motivo pelo qual mora em Minas, e-mail
e **foto**.

### Fi di quem — três campos, basta um

São três: *Nome do pai*, *Nome da mãe* e *Ou quem criou*. Nenhum é obrigatório
sozinho, mas o cadastro não passa com os três em branco — o aviso aparece na
tela e o servidor confere de novo.

No cartão a linha se monta sozinha:

| O que foi preenchido | Como sai no cartão |
|---|---|
| Pai: Luiz · Mãe: Arlete | Seu Luiz e Dona Arlete |
| Só o pai: Luís | Seu Luís |
| Só quem criou: Vó Marta | Vó Marta |
| Os três | Seu Luís, Dona Arlete e Vó Marta |
| Pai digitado como "Seu Luís" ou "Sr. Luís" | Seu Luís / Sr. Luís — não repete o tratamento |

A **naturalidade** sai como `Recife / PE`.

Cadastros antigos, feitos quando era um campo só, continuam saindo no cartão
como foram preenchidos — nada precisa ser refeito.

O ano é conferido na hora: quem não tem cinco anos de Minas não passa do
cadastro — é a regra da MP-MG 139/2024 aplicada no formulário.

As fotos ficam numa pasta separada (`/uploads/uai-card/`), e o cadastro
completo aparece em **Teste de compra → Tentativas**.

**O que sai impresso no cartão**, com as letras no tamanho que a impressora
comum consegue resolver:

| Frente | Verso |
|---|---|
| Cabeçalho da repartição e "Carteira de Identidade Mineira" | Cabeçalho e o registro geral repetido |
| Registro geral (o NU), data de expedição e validade | QR Code grande, do lado esquerdo |
| Foto com a sigla perfurada por cima | Mora em e mineiro desde, à direita |
| Nome, filiação e naturalidade | Assinatura do secretário e a regional |
| Rodapé: "documento afetivo · sem valor legal", centrado | Rodapé: "válida em todo o território mineiro" e a via |

As **cidades onde já morou** e o **motivo pelo qual mora em Minas** continuam
guardados no cadastro, mas não saem impressos: num cartão de 10,2 × 6,8 cm, com
a letra grande o bastante para ler, entra o que está na tabela acima.

Para mudar os campos, use o filtro `tm_fields` num tema filho.

## 3. Cadastrar as perguntas

**Teste de compra → Nova pergunta**

- O **título** é a pergunta.
- Abaixo, as **quatro alternativas**; marque a correta no botão da esquerda.
- A ordem das alternativas é embaralhada a cada teste.

A coluna **Situação** mostra "Pronta" quando a pergunta tem título e as quatro
alternativas preenchidas. Só as prontas entram no sorteio.

**Quanto mais perguntas, melhor.** Com 25 sorteadas de um banco de 25, todo
mundo vê as mesmas. Com um banco de 100+, cada teste é diferente de verdade.
Enquanto houver menos perguntas prontas do que o teste precisa, ele fica
indisponível — e ninguém consegue comprar.

## 4. Como está configurado

| Ajuste | Padrão |
|---|---|
| Perguntas por teste | 25 sorteadas |
| Acertos para passar | 18 |
| Tempo por pergunta | 20 segundos |
| Espera depois de reprovar | 24 horas |
| Aprovação vale por | 7 dias (prazo para pagar a taxa) |
| Administradores | compram sem fazer o teste |
| Validade do cartão | 2 anos a partir da emissão |
| Assina o verso | Paulo Araújo, pela regional do titular |
| Cartões por folha | 4 (dá para trocar por 3 ou 2 na hora de imprimir) |
| Tinta | sempre vermelha |
| Fundo do cartão | sempre branco |

Tudo isso muda em **Teste de compra → Configurações**, junto com os textos da
página: título, linha do selo, texto de apresentação e o aviso do rodapé.

> **Sobre o aviso do rodapé:** ele diz, em letras miúdas, que o UAI Card é um
> documento afetivo, sem valor legal, e quanto custa a emissão.
> Como a página cita uma secretaria e uma MP que não existem — e cobra por um
> produto —, essa linha é o que separa a brincadeira de uma propaganda
> enganosa. Dá para reescrever com as suas palavras; recomendo não apagar.

## 5. A vitrine da home

Três ofertas lado a lado: **o livro**, **o UAI Card** e **os dois juntos** com
desconto.

No lugar de uma foto, o cartaz do UAI Card mostra **o cartão desenhado na
hora** — verso atrás, frente na frente, os dois levemente tortos. Quem já
passou no teste vê o cartão dele mesmo, com o nome e o número; quem ainda não
passou vê um de exemplo. Para o exemplo sair com uma foto no lugar da silhueta
cinza, ponha o ID de uma imagem da biblioteca em **Configurações → Foto do
cartão de exemplo**.

### Antes de tudo: criar o produto do UAI Card

O plugin não cria produto sozinho — o preço e o frete são seus. Em
**Produtos → Adicionar novo**:

1. Nome: `UAI Card`.
2. Preço, na aba *Geral*.
3. **Peso e dimensões**, na aba *Entrega*. O cartão vai numa carta, então o
   frete é bem mais barato que o do livro. Sem isso o Melhor Envio não calcula.
4. Imagem do produto: pode deixar sem. Na vitrine e na página do produto o
   plugin desenha o próprio UAI Card no lugar da foto — assim a imagem nunca
   fica desatualizada quando o desenho do cartão muda.
5. Publique.

Depois, em **Teste de compra → Configurações**:

| Campo | O que escolher |
|---|---|
| Produto protegido | **UAI Card** — só ele exige o teste |
| Produto do livro | **Dicionário Mineirês** |
| Preço dos dois juntos | o preço fechado do combo, por exemplo `39,90` |

### Pôr a vitrine na página

**Não precisa fazer nada.** Escolhidos os dois produtos, a vitrine entra
sozinha na home, abaixo do conteúdo que já está lá. Em
**Teste de compra → Configurações → Vitrine na home** dá para mudar para
*acima do conteúdo* ou desligar.

Para pôr em outra página, ou num lugar exato da home, use o atalho:

```
[uai_vitrine]
```

Se a home já tiver o atalho escrito à mão, a vitrine automática se cala — não
aparece duas vezes.

**Se não aparecer**, a tela de configurações tem uma lista de conferência logo
abaixo deste campo, dizendo item por item o que falta: WooCommerce ativo,
produto do livro escolhido, produto do UAI Card escolhido, vitrine ligada.

O plugin tenta três caminhos, nesta ordem:

1. **Dentro do conteúdo da home**, se ela for uma página escrita no editor.
2. **No tema Livro Único, entre a capa do livro e o "sobre o autor"** — que é
   onde a vitrine faz sentido. A home desse tema é montada por
   `front-page.php` e, quando a página não tem texto, o conteúdo nunca é
   exibido, então o caminho 1 não pega. O plugin se pendura no gancho que o
   WordPress dispara antes de carregar a seção do autor. **Nada é editado no
   tema** — numa atualização dele, a vitrine continua no lugar.
3. **Logo antes do rodapé**, em qualquer outro tema.

Se mesmo assim o lugar não agradar, use o atalho no ponto exato que você
quiser. O atalho tem prioridade: usado à mão, os três caminhos se calam.

Dá para trocar os títulos:

```
[uai_vitrine titulo="Leve o seu" subtitulo="Mineiro de papel passado."]
```

### Como o combo funciona

**Não existe um terceiro produto.** O botão "os dois juntos" joga o livro e o
cartão no carrinho de uma vez, e o desconto entra sozinho sempre que os dois
estiverem lá — mesmo que a pessoa tenha posto um de cada vez, em momentos
diferentes.

Você escreve o **preço fechado** e o plugin faz a conta. Com o livro a
R$ 31,90 e o cartão a R$ 10,00, a soma dá R$ 41,90; pondo R$ 39,90 no campo,
o desconto de R$ 2,00 é abatido sozinho. A tela de configurações mostra essa
conta embaixo do campo, para você conferir sem precisar simular compra.

Se o preço do combo ficar maior que a soma dos dois, a oferta simplesmente não
aparece — e o painel avisa.

Isso tem três vantagens:

- o catálogo fica com dois produtos só, sem um terceiro para manter;
- o pedido chega com os **dois itens separados**, que é o que você precisa: o
  livro vai para o pacote e o cartão vai para a fila de impressão;
- o frete é calculado uma vez só, para o pacote inteiro.

O desconto aparece no carrinho como *"Desconto: livro + UAI Card"* e some
sozinho se a pessoa tirar um dos dois.

### O teste no meio do caminho

O livro vende para qualquer um. O **UAI Card** e, por tabela, a oferta dos dois
juntos exigem o teste — então o botão deles muda conforme a pessoa:

| Situação | Botão do cartão | Botão dos dois |
|---|---|---|
| Ainda não fez o teste | *Fazer o teste* | *Fazer o teste* |
| Já passou | *Pegar o meu cartão* | *Quero os dois* |

Quem chega pelo combo sem ter feito o teste é levado para a prova e, depois de
aprovado, volta e fecha o pedido com os dois.

## 6. O cartão e a impressão

**Quem passa vê o próprio cartão.** Na página do produto, depois de aprovado, o
candidato vê a frente e o verso já preenchidos com o que respondeu, com o número
de usuário dele. É isso que ele está comprando.

**Quando o pedido é pago** (WooCommerce em "processando" ou "concluído"), o
cartão entra em **Teste de compra → Impressão**, com o status *aguardando
impressão*. O menu mostra quantos estão na fila.

**Para imprimir:** marque os cartões (ou clique na linha), escolha a **arrumação
da folha** (4, 3 ou 2 por folha) e clique em **Imprimir selecionados** — a folha
abre pronta numa aba nova. A arrumação escolhida fica guardada para a próxima
vez. Na própria folha dá para trocar a arrumação sem voltar à fila. Depois de
imprimir, use **Marcar como impressos** (ou **Já imprimi — dar baixa**, na folha)
para tirar os cartões da fila.

Se o rosto ficou cortado ou pequeno, clique na **miniatura da foto** na lista antes de
imprimir: dá para mover e ampliar a foto dentro do quadro.

Cada usuário ocupa uma faixa da folha A4, com a **frente e o verso lado a lado**,
em **90 × 60 mm cada face**. Dobrado, o cartão fica com esses
10,2 × 6,8 cm; aberto, a dupla mede 204 × 68 mm.

**A frente e o verso saem encostadas**, para o cartão ser dobrado ao meio e
colado costas com costas. O meio fica limpo — sem texto nenhum — e duas marcas
pontilhadas, em cima e embaixo, mostram onde vai a dobra. O número de usuário, o
nome e o pedido saem numa linha fina acima de cada cartão, fora dele.

As três arrumações:

| | Como fica | Margem lateral |
|---|---|---|
| **4 por folha** | pares em pé, um embaixo do outro | 3 mm |
| **3 por folha** | igual, com mais ar entre um cartão e outro | 3 mm |
| **2 por folha** | os pares viram de lado, dois em pé | 2,4 cm |

Aberto, o par tem **180 dos 210 mm** da folha, então em pé sobram 15 mm de cada
lado — muita impressora não chega tão perto da borda. Se as bordas saírem
cortadas, use **2 por folha**: os cartões viram 90° e ficam dois em pé lado a
lado, com 2,4 cm de margem. Aí é só girar a folha para recortar.

A linha pontilhada de corte envolve a dupla inteira: é por ela que se recorta, e
a dobra é no meio.

### Tinta e fundo

O cartão sai **sempre com tinta vermelha e fundo branco**, na folha e na prévia da
loja. Não há mais seletor de tinta verde nem de fundo vazado; se o banco ainda
guarda uma escolha antiga (`tm_card_ink`, `tm_card_bg`), ela é ignorada.

Para o fundo sem a trama de papel-moeda:

```php
add_filter( 'tm_card_bg_opacity', function () { return 0; } );
```

**Confira a medida.** Depois de imprimir a primeira folha, meça um cartão com a
régua: fechado ele tem de dar **10,2 × 6,8 cm**. Se der menos, a impressora
reduziu a folha — corrija a escala e reimprima.

> Na caixa de impressão, deixe **escala 100%** e desmarque "ajustar à página" —
> senão o cartão sai fora de medida. Papel A4 comum ou couché; para plastificar,
> recorte pela linha pontilhada e cole a frente com o verso, costas com costas.

Depois de imprimir, clique em **Já imprimi — dar baixa**: os cartões saem da fila
e passam para *impressos*. Se precisar reimprimir, a aba **Já impressos** guarda
todos, e **Devolver para a fila** desfaz a baixa. Reimpressões vêm marcadas na
legenda, para você não mandar duas vezes sem querer.

A linha **ver o cartão**, em cada usuário da lista, abre só aquele cartão.

### O número de usuário (NU)

Sai no formato `139.NNNNNN-D`: o 139 é fixo (a MP-MG 139/2024), o miolo é o
sequencial da emissão e o último dígito é verificador, calculado por módulo 11 —
dá para conferir se um número é de verdade. O QR Code do verso abre
`/uai-card/?nu=...` com esse número.

**O número é da pessoa, não da prova.** Ele fica preso ao e-mail: quem já foi
aprovado uma vez carrega o mesmo número para sempre, mesmo refazendo o teste ou
sendo liberado à mão no painel. Só o primeiro cartão de cada e-mail puxa um
número novo da fila.

Se o site já vinha de antes, quando cada aprovação puxava número novo, a tela
de **Tentativas** avisa quantos e-mails estão com mais de um e oferece o botão
**Unificar pelo primeiro número de cada um** — que mantém o mais antigo, aquele
que provavelmente já foi impresso e entregue, e reescreve os outros registros
daquele e-mail.

## 7. Limpeza da biblioteca

Em **Teste de compra → Limpeza** tem uma varredura que procura imagens que
ninguém usa. Clique em **Varrer a biblioteca** e espere a barra — ela confere
as imagens em lotes, sem travar o site.

Para cada imagem, a varredura procura o arquivo e o número dela em:

- capas (imagem destacada) de páginas, posts e produtos;
- o texto e o resumo de qualquer conteúdo;
- galerias de produto do WooCommerce e campos personalizados (ACF, construtores);
- logo, ícone do site e personalizações do tema;
- configurações do site, widgets e opções de plugins;
- categorias, etiquetas e perfis de usuário;
- os arquivos do tema (`.php`, `.css`, `.js`);
- as fotos dos UAI Cards já emitidos.

Só aparece na lista o que não foi encontrado em lugar nenhum. As maiores vêm
primeiro, que é onde está o espaço.

Marque o que quiser e escolha:

- **Apagar de vez** — pede confirmação e não tem volta sem backup;
- **Mover para a lixeira** — só aparece se o site tiver a lixeira de mídia ligada
  (`define( 'MEDIA_TRASH', true );` no `wp-config.php`);
- **Manter sempre** — marca a imagem para nunca mais aparecer na varredura.

Na hora de apagar, cada imagem é conferida de novo. Se entrou em uso depois da
varredura, ela é poupada e o aviso diz quantas escaparam. No fim da tela fica o
histórico do que já saiu.

> **Antes da primeira limpeza, faça um backup.** A varredura erra para o lado
> seguro — qualquer sinal de uso conta como "em uso" —, mas ela não tem como
> saber de imagem usada por um plugin que guarde o endereço de um jeito
> diferente. Comece apagando poucas e confira o site.

## 8. Como funciona por dentro

1. A pessoa entra na página do teste, informa o e-mail e começa.
2. O servidor sorteia as perguntas, guarda a lista numa sessão temporária e
   manda **uma pergunta por vez** — sem o gabarito.
3. Cada resposta volta ao servidor, que confere e devolve a próxima. Passou do
   tempo? A questão conta como erro (há 5 segundos de tolerância para a
   internet lenta).
4. No fim, se acertou o suficiente:
   - grava a aprovação na tabela;
   - deixa um cookie assinado no navegador (é ele que libera a compra);
   - manda um e-mail com um **link de liberação**, para quem quiser comprar de
     outro celular ou computador.
5. Reprovou? O e-mail fica travado pelas horas configuradas.

**Não dá para ver a resposta no código da página**: o gabarito nunca é enviado
ao navegador, e o cookie é assinado com a chave secreta do WordPress — editar o
valor à mão invalida a liberação.

## 9. O que fica travado

- Botão **Adicionar ao carrinho** some da página do produto (entra um convite para o teste).
- Link direto `?add-to-cart=123` é recusado.
- Se o item já estiver no carrinho e a liberação vencer, ele é removido no checkout.
- Os demais produtos da loja continuam à venda normalmente.

## 10. Acompanhar e resolver casos

**Teste de compra → Tentativas** mostra quem fez, o placar, a data e em qual
pedido a aprovação foi usada. Ali também dá para:

- **Liberar compra manualmente** — cria uma aprovação para um e-mail e manda o
  link (útil quando alguém reclama que não conseguiu comprar);
- **Remover bloqueio de 24h** — deixa a pessoa tentar de novo na hora.

### Estatísticas

**Teste de compra → Estatísticas** mostra, com filtro de hoje / 7 / 30 / 90
dias / tudo:

- quantos **começaram**, **terminaram**, **passaram** e **não passaram**, e a
  taxa de aprovação (sobre quem terminou);
- quem **abandonou** (começou e não terminou em 2 horas) e quem está fazendo a
  prova agora;
- acertos em média, provas por pessoa e quantos acertos cada um fez;
- **depois da prova**: pessoas aprovadas (cada e-mail uma vez), quantas
  **compraram** o cartão e quantas ainda **não compraram** (bom para lembrar
  por e-mail), cartões na fila e já impressos;
- gráfico de provas por dia e de que estado vêm / onde moram.

As datas seguem o fuso do site.

Também na tela de Estatísticas (a partir da 1.20):

- **Perguntas que mais derrubam / mais fáceis** — vêm das respostas gravadas a
  cada prova. Só contam as provas feitas depois da atualização, e só entram
  perguntas respondidas pelo menos 5 vezes.
- **Lembrete para quem passou e não comprou** — um botão que manda um e-mail a
  quem passou há mais de 24 h, ainda tem a aprovação valendo, não pediu o
  cartão e não recebeu lembrete antes. Cada pessoa recebe uma vez só, no máximo
  40 por clique.

### Conexão e privacidade (Configurações)

- **O site fica atrás de** — se o site passa por Cloudflare ou outro
  intermediário, escolha aqui; senão o limite de provas por conexão enxerga
  todos os visitantes como um só e trava a prova depois de poucas tentativas.
  A própria tela mostra o IP que o teste está enxergando para você.
- **Apagar provas que não passaram depois de N dias** — uma limpeza diária das
  provas reprovadas e abandonadas, com a foto e as respostas. Quem passou nunca
  é apagado. 0 desliga (é o padrão).

O UAI Card é vendido **uma unidade por pedido**: uma aprovação gera um cartão,
então a quantidade fica travada em 1.

## O funil de vendas (a partir da 1.21)

O caminho que a pessoa percorre, do primeiro clique ao cartão pago:

1. **Página de entrada** — `/cartao-mineiro/`, criada sozinha na instalação (o
   shortcode é `[uai_card_landing]`). É o endereço que vai nos anúncios, na bio
   do Instagram e nos stories: título, o cartão, como funciona, o que você
   recebe (cartão e combo com o livro), perguntas frequentes e o botão da prova.
   O preço e a oferta saem dos produtos e do combo já configurados.
2. **A prova** — como antes.
3. **Tela de "aprovado"** — agora o botão principal é **"Quero os dois por
   R$ 39,90"** (cartão + livro, com a economia escrita embaixo) e o cartão
   sozinho fica como alternativa. Se o combo não estiver ligado, continua o
   botão de sempre. Quem **não passa** vê o link do livro: reprovar não precisa
   encerrar a visita.
4. **Carrinho** — quem tem o cartão e não tem o livro vê "Falta o livro!", com
   o botão de adicionar (o desconto do combo entra sozinho).
5. **Agradecimento** — mostra o cartão do pedido (frente e verso), convida a
   chamar um amigo pelo WhatsApp e, se você preencher o seu Instagram em
   Configurações, a marcar o seu perfil.

### Medir (Teste de compra → Funil)

A tela mostra as sete etapas — visitaram, começaram a prova, terminaram,
passaram, puseram o cartão no carrinho, fecharam o pedido, pagaram — com a
queda de cada uma, **onde mais se perde gente** (com uma sugestão do que
ajustar) e uma tabela **por origem**.

Para saber de onde vem cada pessoa, use links com UTM:

- bio do Instagram: `https://seusite.com.br/cartao-mineiro/?utm_source=instagram&utm_medium=bio`
- story: `...?utm_source=instagram&utm_medium=story&utm_campaign=lancamento`
- anúncio: `...?utm_source=meta&utm_medium=anuncio&utm_campaign=nome-da-campanha`

Sem UTM, o plugin reconhece o site de onde a pessoa veio (Instagram, Google,
WhatsApp…); sem nada disso, a origem é "direto". A origem fica guardada por 30
dias e é anotada na prova da pessoa.

**Cookies.** O funil usa dois cookies próprios, sem dados pessoais: `tm_src`
(origem, 30 dias) e `tm_vid` (um código aleatório para não contar a mesma
pessoa duas vezes no dia, 90 dias). Se o site tem aviso de cookies, vale
mencioná-los.

As etapas de visita e de carrinho só começam a ser contadas a partir da
instalação; as demais vêm das provas que já existem.

## 11. E-mails

O plugin usa o `wp_mail` do WordPress. Se os e-mails não chegarem, instale um
plugin de SMTP (WP Mail SMTP, FluentSMTP) — sem isso muitos servidores nem
tentam entregar. Sem e-mail, o teste continua funcionando: a liberação fica no
cookie do navegador; só o link para outro aparelho se perde.

## 12. Limites honestos desta escolha

Como não há cadastro/login, a liberação vive no navegador:

- limpar cookies ou usar aba anônima exige refazer o teste (ou usar o link do e-mail);
- alguém determinado pode fazer o teste com vários e-mails. A trava de 24h e o
  limite por conexão reduzem, mas não eliminam.

Se um dia quiser fechar essa porta, o caminho é exigir conta no site — a
aprovação passa a ficar na conta, e não no navegador. O plugin já guarda tudo
por e-mail, então a migração é simples.

## 13. Estrutura

```
teste-mineires/
├── teste-mineires.php        → cabeçalho, ativação, tabela, página do teste
├── includes/
│   ├── helpers.php           → opções, tentativas, cookie assinado
│   ├── questions.php         → banco de perguntas (tipo de conteúdo + campos)
│   ├── quiz.php              → shortcode, sorteio, correção, e-mail
│   ├── gate.php              → trava do WooCommerce e prévia do cartão
│   ├── card.php              → o cartão preenchido (frente e verso)
│   ├── card-bg.php           → fundo de papel-moeda, desenhado uma vez por página
│   ├── qr.php                → gerador de QR Code, sem depender de nada
│   ├── print.php             → fila e folha A4 de impressão
│   ├── cleanup.php           → varredura e limpeza da biblioteca de mídia
│   ├── vitrine.php           → a vitrine da home e o combo livro + cartão
│   └── admin.php             → configurações e relatório
└── assets/
    ├── quiz.js               → cronômetro e troca de perguntas
    ├── quiz.css              → visual do teste (herda as cores do tema)
    └── card.css              → visual do cartão
```

## 14. Requisitos

- WordPress 6.0+ · PHP 7.4+ · WooCommerce (para a trava da compra)

## Histórico

- **1.25.0** — Textos e loja sem contradição. A apresentação da prova ficou mais curta e o
  preço vem do produto na loja (marcadores `{perguntas}`, `{segundos}`, `{acertos}`, `{preco}`
  e `{anos}` nas Configurações); quem escreveu o próprio texto continua com ele. Livro
  esgotado: a vitrine troca "Comprar o livro" por "Ver o livro" e esconde a oferta dos dois
  juntos. "Mais de 600 expressões", como na capa. Aviso de privacidade no cadastro. Página
  de entrada com um título só, passos alinhados e mais larga no computador. Fotos da vitrine
  na mesma altura.
- **1.24.0** — A foto pode ser ajustada dentro do quadro do cartão. Na fila de impressão,
  clique na miniatura (**Ajustar**), arraste para mover, amplie até 3× e salve. O recorte
  fica guardado por cartão e vale em todo lugar onde o cartão aparece. O arquivo original
  da foto não é alterado, e **Centralizar** + **Salvar** volta ao padrão.
- **1.23.0** — Impressão: o cartão sai sempre vermelho, com fundo branco (seletores de tinta e fundo removidos). Tela da fila renovada: escolha da arrumação com miniaturas, barra de ações que acompanha a rolagem, contador de cartões marcados, botões que só ficam ativos com seleção, "Marcar como impressos" na aba de aguardando e "Devolver para a fila" na de impressos, linha inteira clicável, situação em etiqueta colorida, botão "Ver" que abre o cartão sem chamar a impressora e quantidade de cartões aguardando na aba. Folha: troca de arrumação (4/3/2 por folha) sem voltar à fila e dicas em lista.
- **1.22.6** — Se a página da prova ficar guardada em cache por mais de 24 h, o código de segurança vence e o cadastro falhava com "Algo deu errado". Agora a mensagem diz o que fazer: atualizar a página (F5).
- **1.22.5** — O texto de apresentação padrão da prova acompanha as configurações (perguntas por teste, segundos por pergunta e acertos para passar), em vez de dizer sempre 25 / 20 s / 18. Quem já salvou um texto próprio em "Texto de apresentação" não é afetado.
- **1.22.4** — "Imprimir selecionados" busca a folha por AJAX e a escreve numa aba nova; se o site atrapalhar, o motivo aparece na tela. A versão do plugin aparece no título da tela.
- **1.22.3** — "Imprimir selecionados" envia para o admin-post.php e abre a folha em outra aba (não passa mais pela tela da fila).
- **1.22.2** — "Imprimir selecionados" agora abre a folha direto, sem redirecionar, e envia a ação por campo escondido (à prova de cache e de scripts que desativam o botão).
- **1.22.1** — Corrigido: "Imprimir selecionados" abria a lista de perguntas em vez da folha de impressão.
