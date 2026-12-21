# Mineirês — Correios (v1.0.0)

Plugin para WooCommerce que usa o **seu contrato dos Correios** para:

1. **Calcular o frete no checkout** (PAC, SEDEX… com prazo), com preço de reserva se a API cair.
2. **Gerar a pré-postagem** dos pedidos e **imprimir as etiquetas em PDF**, várias por folha A4.
3. **Rastreio automático**: o código gerado aparece no e-mail do cliente, em "Meus pedidos" e no pedido.
4. **Marcar como enviado**: conclui o pedido e avisa o cliente com o link de rastreio.

## Instalar

1. Plugins → Adicionar novo → Enviar plugin → `mineires-correios-1.0.0.zip` → Ativar.
2. **WooCommerce → Config. Correios**: preencha tudo.
   - *Usuário* e *Código de acesso à API*: portal Meu Correios → **Gestão de acesso a APIs** (o código NÃO é a senha do site). Você mesmo digita; ele fica guardado e nunca volta para a tela.
   - *Cartão de postagem*, *contrato* e *DR*: estão no seu contrato.
   - *Remetente*: seu nome, CPF/CNPJ, telefone, endereço e CEP de origem.
   - Mais seguro: em vez de salvar no painel, coloque no `wp-config.php`:
     `define( 'MC_CORREIOS_USUARIO', '...' ); define( 'MC_CORREIOS_CODIGO', '...' );`
3. Comece em **Homologação**, clique em **Testar agora** (token → CEP → cotação). Cada passo diz o que deu certo ou o erro exato dos Correios.
4. Só depois troque para **Produção** (credenciais de um ambiente não valem no outro) e teste de novo.

## Frete no checkout

WooCommerce → Configurações → Entrega → zona "Brasil" → Adicionar método → **Correios (contrato)**.
Em "Serviços" use `código|nome`, um por linha (ex.: `03298|PAC` e `03220|SEDEX` — **confira os códigos no seu contrato**, eles variam por contrato).
Cadastre **peso e medidas** nos produtos. Sem peso, usa 100 g por item (configurável).
Sem CEP/peso válido ou com a API fora do ar, o cliente vê o **preço de reserva** (padrão R$ 18; zere para desligar).

## Enviar pedidos

WooCommerce → **Envios Correios**: marque os pedidos e siga a ordem
**1. Gerar pré-postagem → 2. Imprimir etiquetas (PDF) → 3. Marcar como enviado e avisar o cliente.**
A tela avisa o que falta no endereço (número, bairro…). Dica: o plugin *Brazilian Market for WooCommerce* acrescenta número/bairro/CPF no checkout.
*Etiqueta de endereço simples*: folha A4 com 4 endereços, sem código — só para emergência.

## Limites que você precisa saber

- Os Correios mudam a API de vez em quando; os nomes de alguns campos (pré-postagem, rótulo) foram escritos a partir da documentação pública e **precisam ser confirmados no teste de Homologação**. Se algo recusar, a mensagem exata dos Correios aparece na tela — mande para ajuste.
- O PDF da etiqueta é feito pelos Correios; o layout (quantas por folha) é o deles.
- O rastreio é o **código e o link** dos Correios; o plugin não mostra o histórico de movimentação.
- Ao excluir o plugin, as configurações são apagadas; os códigos de rastreio nos pedidos ficam.
