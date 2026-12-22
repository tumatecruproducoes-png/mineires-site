# Livro Único — tema WordPress do Dicionário Mineirês

Tema feito para lojas de **um produto só**. A home é uma página de vendas: capa,
preço e botão de compra saem direto do WooCommerce; abaixo vem o "sobre o autor";
a home tem só isso — as quatro funções (vender, lote, corrigir e enviar expressão)
vivem apenas no menu principal; o rodapé traz apenas os ícones das redes sociais do autor. Cores e tipografia seguem a capa do livro.

---

## 1. Instalação

1. No painel do WordPress: **Aparência → Temas → Adicionar novo → Enviar tema**.
2. Escolha o arquivo `livro-unico.zip` e clique em **Instalar agora**.
3. Clique em **Ativar**.

Ao ativar, o tema cria sozinho:

- as páginas **Quero vender**, **Quero comprar em lote**, **Corrigir expressão** e **Enviar expressão**;
- o **Menu principal** já com essas quatro páginas, aplicado no lugar certo.

## 2. WooCommerce (obrigatório para vender)

1. **Plugins → Adicionar novo → WooCommerce → Instalar → Ativar**.
2. Rode o assistente (moeda BRL, endereço, formas de pagamento e frete).
3. **Produtos → Adicionar novo**: cadastre o livro.
   - Título = nome do livro
   - Preço normal / preço promocional
   - **Imagem do produto** = capa (recomendado 800 × 1200 px, proporção 2:3)
   - **Descrição curta** = o texto que aparece na home
   - Estoque, peso e dimensões (para calcular frete)
4. Publique.

O tema detecta o primeiro produto publicado automaticamente. Se você tiver mais de
um produto cadastrado, escolha qual é o livro em **Personalizar → Livro Único → 1. O livro**.

> A página "Loja" redireciona direto para o livro, já que só existe um produto.
> Para desativar isso, coloque `add_filter( 'lu_redirect_shop', '__return_false' );`
> no `functions.php` de um tema filho.

## 3. Configurar o site

Tudo em **Aparência → Personalizar → Livro Único**:

| Seção | O que configura |
|---|---|
| 1. O livro | Produto, subtítulo, selo da capa, textos dos botões, dados técnicos (páginas, formato, edição), faixa de garantias |
| 2. Sobre o autor | Foto, nome, descrição, biografia e frase de destaque |
| 3. Redes sociais | Instagram, Facebook, YouTube, TikTok, X, LinkedIn, Spotify e site — só aparecem as preenchidas. São a única coisa que o rodapé mostra |
| 4. Formulários e contato | E-mail que recebe as mensagens e aviso de privacidade |
| 5. Aparência | Cor principal (azul do azulejo) |

Logo do site: **Personalizar → Identidade do site → Logo**.

## 4. Os formulários

As quatro páginas usam formulários nativos do tema — nenhum plugin necessário.

- Envio por **AJAX** (sem recarregar a página), com fallback caso o JavaScript esteja desligado.
- Proteção contra spam: nonce, campo-armadilha (honeypot) e trava de tempo.
- Cada envio vai por e-mail para o endereço configurado, com **Responder para** o remetente.
- Uma cópia fica guardada no painel em **Mensagens do site** — assim nada se perde se o e-mail falhar.

**Se os e-mails não chegarem**, o problema é do servidor, não do tema: instale um plugin
de SMTP (WP Mail SMTP, FluentSMTP) e configure um remetente do seu próprio domínio.

### Mudar campos, textos ou adicionar formulários

Tudo está em `inc/forms.php`, na função `lu_forms()`. Também dá para alterar por
código sem editar o tema:

```php
add_filter( 'lu_forms', function ( $forms ) {
    $forms['lote']['fields']['cnpj'] = array(
        'label'    => 'CNPJ',
        'type'     => 'text',
        'required' => false,
    );
    return $forms;
} );
```

## 5. Estrutura dos arquivos

```
livro-unico/
├── style.css                    → identidade visual + todo o CSS
├── functions.php                → setup, assets, helpers, ícones
├── front-page.php               → home (capa + preço + sobre o autor)
├── header.php / footer.php      → cabeçalho e rodapé (só redes sociais)
├── page-quero-vender.php        → templates das 4 páginas de formulário
├── page-comprar-em-lote.php
├── page-corrigir-expressao.php
├── page-enviar-expressao.php
├── page.php / index.php / single.php / 404.php / searchform.php
├── inc/
│   ├── customizer.php           → opções do Personalizar
│   ├── forms.php                → formulários, envio, painel de mensagens
│   ├── woocommerce.php          → integração com a loja
│   └── setup-pages.php          → criação das páginas e do menu
├── template-parts/
│   ├── hero.php                 → capa 3D + preço + botão comprar
│   ├── author.php               → sobre o autor
│   └── form-page.php            → estrutura das páginas de formulário
└── assets/
    ├── js/theme.js              → menu, animações, envio dos formulários
    ├── js/customizer.js         → pré-visualização ao vivo
    └── editor-style.css         → estilo do editor
```

## 6. Personalizações comuns

**O menu é hambúrguer em qualquer tela.** Botão à esquerda, logo no centro, sacola à
direita — no celular e no computador. O menu abre numa cortina que desce do alto;
a logo e os dois botões continuam visíveis por cima dela. Para voltar ao menu em
linha no computador, no `style.css`: `.lu-burger` volta a `display: none`,
`.lu-header__inner` volta a `display: flex` e o bloco da `.lu-nav` volta para dentro
do `@media (max-width: 768px)`.

**Trocar as fontes.** As fontes vêm do Google Fonts (Playfair Display + Inter), carregadas em
`functions.php` na função `lu_assets()`. Troque a URL por outra família e ajuste as
variáveis `--lu-serif` e `--lu-sans` no topo do `style.css`.

**Mudar as cores.** A paleta sai da capa do livro: creme (`--lu-bg`), azul de azulejo
(`--lu-blue`, `--lu-blue-deep`) e o vermelho do título (`--lu-accent`). Todas ficam no
início do `style.css`, e o vermelho também pode ser trocado pelo Personalizar.

**Manter as alterações em atualizações.** Se for editar o código, crie um
[tema filho](https://developer.wordpress.org/themes/advanced-topics/child-themes/).

## 7. Requisitos

- WordPress 6.0 ou superior
- PHP 7.4 ou superior
- WooCommerce 6.0 ou superior (opcional, mas necessário para vender)

O tema funciona sem o WooCommerce: nesse caso a home usa a capa (`assets/images/capa-livro.jpg`)
e os textos alternativos definidos no Personalizar, sem preço nem botão de compra.

## Histórico

### 1.4.0
- **Imagens leves:** o tema cria uma cópia em WebP de cada PNG e JPG da biblioteca e entrega a cópia no site (a capa caiu de 1,7 MB para cerca de 180 KB). Roda em segundo plano; os originais não mudam. Para desligar: `add_filter( 'lu_webp', '__return_false' );`. O zoom da capa não abre mais o arquivo original e a logo vai no tamanho em que aparece.
- **Menos peso na home:** o CSS e os scripts do WooCommerce só carregam nas páginas da loja. Para voltar: `add_filter( 'lu_woo_leve', '__return_false' );`.
- **Livro esgotado:** os botões trocam "Comprar" por "Ver o livro", sem preço no botão do topo.
- **Rodapé:** novo grupo em **Personalizar → 6. Dados da empresa** (nome, CNPJ ou CPF, endereço, e-mail, telefone e página de termos). O que ficar em branco não aparece.
- **Google e WhatsApp:** descrição própria na home, nos formulários e nas páginas do UAI Card; título da página do livro sem repetição; prévia com a capa em JPG leve.
- **Visual:** preços com algarismos alinhados; página do produto alinhada e com a foto visível desde a chegada; carrinho e pagamento em duas colunas no computador e com botões na cor do site; tela de entrar da conta arrumada; busca sem vazar da tela no celular.

### 1.3.0
- **Velocidade:** fontes (Inter e Playfair Display) agora ficam dentro do tema, sem Google Fonts; a capa do livro tem carregamento prioritário; `screenshot` do tema de 618 KB para 127 KB; o CSS passa a usar a versão do tema na URL (o navegador baixa o novo a cada atualização).
- **Conteúdo sempre visível:** a animação de entrada só esconde o texto quando o JavaScript está ligado, e se o script demorar o texto aparece sozinho em 2,5 s.
- **Celular:** capa menor no topo (título e botão "Comprar" cabem na primeira tela) e barra fixa "Comprar o livro" que aparece quando o botão do topo sai da tela.
- **Computador:** menu horizontal no cabeçalho com o botão "Comprar o livro" à vista; o menu hambúrguer fica só no celular e no tablet.
- **Contraste:** cinza dos textos secundários e dos campos mais escuro (passa no padrão de acessibilidade AA); letras menores que 12 px aumentadas; alvos de toque de pelo menos 44 px.
- **Página do produto:** sem breadcrumb nem categoria; estoque aparece como "Disponível" em verde (sem a quantidade); botão "Comprar agora" leva direto ao pagamento. Para voltar ao carrinho: `add_filter( 'lu_buy_now', '__return_false' );`.
- **Formulários:** preenchimento automático do navegador (nome, e-mail, telefone, cidade), teclado certo no celular, exemplos dentro dos campos, aviso de privacidade e limite de 5 envios por hora por visitante e formulário (mude com o filtro `lu_rate_limit`; `0` desliga).
- **Busca e compartilhamento:** descrição e prévia para WhatsApp/Facebook quando nenhum plugin de SEO estiver ativo.
- **Textos:** título padrão "Dicionário Mineirês"; frase de apoio da capa mais curta; rodapé com ano e nome do site e mais enxuto quando não há redes sociais.
