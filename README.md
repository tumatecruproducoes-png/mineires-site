# Dicionário Mineirês — site (tema + plugins)

Tudo o que roda no site fica aqui. Quando você publica uma versão nova, os sites **atualizam sozinhos**.

```
themes/livro-unico            tema do site
plugins/teste-mineires        UAI Card: quiz, cartão, fila de impressão, estatísticas, funil
plugins/mineires-perguntas    importa as perguntas do quiz por CSV
plugins/mineires-correios     frete, pré-postagem e etiquetas dos Correios
plugins/mineires-atendimento  página de atendimento com botão do WhatsApp
shared/atualizador-github.php o atualizador (uma cópia dentro de cada pasta acima)
```

## Colocar no GitHub (uma vez só)

1. No GitHub, crie um repositório novo (sugestão: `mineires-site`). **Público** é o mais simples:
   o site baixa as versões sem precisar de senha. Nada aqui contém senhas — códigos dos Correios etc.
   ficam só no banco/`wp-config.php` do site, nunca nestes arquivos.
2. No terminal, dentro desta pasta:
   ```
   scripts/definir-repositorio.sh SEU-USUARIO/mineires-site
   git init -b main && git add -A && git commit -m "primeira versão"
   git remote add origin https://github.com/SEU-USUARIO/mineires-site.git
   git push -u origin main
   ```
3. Publique a primeira versão de cada pasta (cria a Release que os sites enxergam):
   ```
   git tag teste-mineires-v1.22.0 && git tag mineires-perguntas-v1.1.1 \
     && git tag mineires-correios-v1.1.0 && git tag mineires-atendimento-v1.1.0 \
     && git tag livro-unico-v1.2.0
   git push --tags
   ```
   Em *Actions* aparece o trabalho "Publicar versão"; em 1–2 minutos as Releases existem, cada uma com o `.zip`.
4. **No site, uma única vez**, instale à mão as versões desta pasta (o zip de cada Release, em
   Plugins → Adicionar novo → Enviar plugin; e Aparência → Temas → Adicionar → Enviar tema).
   Elas já trazem o atualizador. A partir daí, não precisa mais enviar zip.

## Corrigir algo e publicar

Edite os arquivos, e então:

```
scripts/publicar.sh teste-mineires 1.22.1
```

O script troca o número da versão, faz o commit, cria a tag `teste-mineires-v1.22.1` e envia. O GitHub monta a
Release sozinho. O WordPress consulta o GitHub a cada ~6 h e instala a atualização automaticamente
(Painel → Atualizações → "Verificar novamente" faz na hora).

## Regras que o atualizador segue

- A tag é `nome-da-pasta-vX.Y.Z` e a versão no cabeçalho do plugin (`Version:`) ou do tema (`style.css`) tem
  que ser a mesma da tag — o GitHub recusa a publicação se forem diferentes.
- Só conta Release publicada, sem ser rascunho ou pré-lançamento.
- Requer WordPress 6.1 ou mais novo.
- Para **desligar** a instalação automática (o painel continua avisando): no `wp-config.php`,
  `define( 'MINEIRES_AUTO_UPDATE', false );`
- Repositório **privado**: crie no GitHub um token só de leitura (*Contents: read*) e ponha no
  `wp-config.php`: `define( 'MINEIRES_GITHUB_TOKEN', 'o-token' );`
- Se mexer em `shared/atualizador-github.php`, rode `scripts/sincronizar-atualizador.sh` para copiar para as pastas.

## Cuidado

Atualização automática significa que um erro publicado vai para o site sozinho. Teste antes de publicar e, se
algo der errado, publique a versão seguinte com a correção (ou desligue a automática enquanto isso).


## Publicação automática
A cada envio para a `main` que mexa em `plugins/` ou `themes/`, o workflow *Publicar automaticamente*
(`.github/workflows/auto-release.yml`) cria a Release de toda pasta cuja `Version:` ainda não tem tag.
**Para lançar: aumente o `Version:` e envie.** Antes de publicar ele roda `php -l` em tudo; se houver
erro de sintaxe, nada é publicado. Sem aumentar a versão, nada sai (o site só compara o número).
O botão manual *Publicar versão* continua existindo.
