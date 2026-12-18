# Catálogo Digital — DheyTécnica

Catálogo digital do site [dheytecnica.com.br](https://www.dheytecnica.com.br) em formato de
livro: virada de página realista, busca no texto com destaque, zoom sempre nítido, troca de
idioma (PT / EN / ES) e uso no celular. É publicado como um **plugin do WordPress**, que não
depende do tema.

## Instalar no WordPress

Baixe os arquivos na página de [Releases](../../releases) (versão mais recente):

| Arquivo | O que é |
| --- | --- |
| `catalogo-digital-<versão>.zip` | o plugin |
| `catalogo-dheytecnica-pt.zip`, `-en.zip`, `-es.zip` | os catálogos em português, inglês e espanhol (cada um com o seu PDF) |

1. **Plugins → Adicionar novo → Enviar plugin** → `catalogo-digital-<versão>.zip` → **Instalar
   agora** → **Ativar**. Aparece o menu **Catálogo Digital**.
2. **Catálogo Digital → Enviar catálogo** → os três .zip dos catálogos. Os identificadores
   `pt`, `en` e `es` são preenchidos pelo nome do arquivo, e cada catálogo já fica ligado ao seu
   idioma. O envio é feito em partes de até 8 MB, então não depende do limite de upload do PHP.
3. Pronto. O botão **Catálogo** do tema (`data-catalog-flipbook`) passa a abrir o catálogo novo
   numa janela sobre o site, no idioma da página. Endereços diretos: `/catalogo/`,
   `/catalogo/en/` e `/catalogo/es/`; `/catalogo/#p=22` abre na página 22.

Requisitos: WordPress 5.8+ e PHP 7.4+. **Para voltar ao catálogo anterior**, basta desativar o
plugin: o tema não é alterado. Detalhes, outras formas de colocar o catálogo no site e solução
de problemas: [docs/INSTALACAO.md](docs/INSTALACAO.md).

## Como funciona

- **Arquivos dos catálogos** em `wp-content/uploads/catalogo-digital/<id>/`, fora da pasta do
  plugin: atualizar o plugin não apaga os catálogos. Um `.htaccess` gerado ali dá cache longo
  às imagens (os endereços levam `?v=<versão>`) e comprime SVG e JSON.
- **Página `/catalogo/`** atendida no hook `parse_request`, com uma página própria que não
  carrega o tema nem outros plugins. Não depende de regras de rewrite. Também responde a
  `/en/catalogo/` e a `?catalogo_digital=<id>`. Sem catálogo instalado, o plugin não ocupa o
  endereço.
- **Janela sobre o site**: `assets/modal.js` (7 KB, `defer`) intercepta, na fase de captura,
  os cliques em `[data-catalog-flipbook]` (botão do tema, com a opção ligada), em
  `[data-catalogo-digital]` e em links para `/catalogo/`. O catálogo abre num `iframe` em tela
  cheia, e o "voltar" do celular fecha a janela.
- **Idioma**: `pll_current_language()` (Polylang); WPML e TranslatePress também são
  reconhecidos. No catálogo, o seletor PT / EN / ES troca de idioma mantendo a página.
- **Cache e otimização**: as páginas podem ficar em cache (LiteSpeed Cache etc.). O
  visualizador sempre busca o `book.json` atualizado, e o plugin limpa o cache ao enviar ou
  excluir um catálogo. Os scripts levam `data-no-optimize="1"` (e os equivalentes de Cloudflare
  e WP Rocket), e a página do catálogo define `LITESPEED_NO_OPTM`: nenhuma otimização de
  JavaScript atrapalha o botão nem o catálogo.
- **Sem dependências**: não cria tabelas no banco (só a opção `cdig_settings`). O visualizador é
  JavaScript puro (módulos ES), sem jQuery nem bibliotecas externas.
- **Outras formas de abrir o catálogo**: shortcode `[catalogo_digital]`; atributo
  `data-catalogo-digital="en" data-pagina="12"` em qualquer elemento; JavaScript
  `CatalogoDigital.open('en', 12)`.

## Publicar uma versão nova do catálogo

1. Converta o PDF novo. No Windows, arraste o PDF para **`Converter catalogo.cmd`**. Na primeira
   vez ele prepara o Python, com PyMuPDF e Pillow. Por linha de comando:

   ```bash
   python -m pip install pymupdf pillow
   python tools/converter_dheytecnica.py "Catálogo DheyTécnica - V9.pdf" pt
   ```

   O resultado é `dist/catalogo-dheytecnica-pt.zip`. O idioma é deduzido do nome do arquivo
   (EN/ING → `en`, ES/ESP → `es`) ou perguntado.
2. Envie o .zip no WordPress (**Catálogo Digital → Enviar catálogo**) com o mesmo identificador
   (`pt`, `en` ou `es`). O catálogo anterior é substituído, e os links já compartilhados
   continuam funcionando.

O `converter_dheytecnica.py` aplica os títulos, as descrições e o logotipo da DheyTécnica e
chama o conversor genérico, `tools/pdf2book.py`, que aceita qualquer PDF:

```bash
python tools/pdf2book.py catalogo.pdf --out saida --title "Meu Catálogo" --lang pt --zip
```

O conversor gera cada página em três tamanhos (WebP); uma camada de texto vetorial (o fundo sem
texto mais o texto em SVG), conferida página a página; o índice da busca (`search.json`); os
links do PDF e os sites e e-mails escritos no texto; a imagem de prévia para compartilhamento;
e uma cópia do PDF para o botão "Baixar".

| Opção | Para quê |
| --- | --- |
| `--title "Nome"` · `--description "Frase"` | título e descrição (topo, aba, prévia de compartilhamento) |
| `--lang pt` / `en` / `es` | idioma da interface |
| `--logo arquivo` | logotipo do canto superior (`.svg`, `.png`, `.jpg` ou `.pdf` vetorial) |
| `--out pasta` · `--zip [arquivo.zip]` | pasta de saída e o .zip para o WordPress |
| `--sizes 400,1200,2400` · `--quality 82` · `--format jpg` | tamanhos, qualidade e formato das imagens |
| `--no-pdf` · `--no-vector-text` · `--no-search` · `--no-auto-links` | desliga partes da conversão |

## Desenvolvimento

```
wordpress/catalogo-digital/      plugin (PHP): rota /catalogo/, painel, envio, janela sobre o site
index.html, css/, js/            visualizador: virada, zoom, busca, miniaturas, troca de idioma
  js/flipbook.js                 motor: geometria da dobra, sombras, gestos, zoom, destaques
  js/app.js                      interface: barras, miniaturas, busca, idiomas, teclado, #p=12
  js/search.js · js/i18n.js      busca no search.json · textos em PT, EN e ES
tools/pdf2book.py                conversor de PDF
tools/converter_dheytecnica.py   conversor com os ajustes da DheyTécnica
tools/build_plugin.py            monta o .zip do plugin
Converter catalogo.cmd           atalho do Windows para o conversor
assets/logo-dheytecnica.svg      logotipo usado pelo conversor
docs/INSTALACAO.md               instalação detalhada e solução de problemas
```

**Montar o plugin**: `python tools/build_plugin.py` gera `dist/catalogo-digital-<versão>.zip`.
Ele junta `wordpress/catalogo-digital/` com o visualizador (`css/`, `js/` e o trecho do
`index.html` entre `<!-- app:start -->` e `<!-- app:end -->`). Os módulos JavaScript ganham
`?v=<versão>-<hash>`, então o navegador nunca mistura arquivos de versões diferentes. Para uma
versão nova do plugin, mude `Version:` e `CDIG_VERSION` no `catalogo-digital.php`.

**Testar o visualizador sem WordPress**: converta um PDF (sem `--out`, o resultado vai para
`book/`), rode `python -m http.server 8765` na pasta do projeto e abra
<http://localhost:8765>. Para outra pasta de catálogo dentro do projeto, use
`http://localhost:8765/?book=<pasta>`.

**Ajustes de quem hospeda o visualizador**: antes de carregar `js/app.js`, a página pode definir
`window.FLIPBOOK_CONFIG` (o plugin faz isso) com `base` (pasta do catálogo), `lang`, `langs` (o
mesmo catálogo em outros idiomas, `[{ code, name, url }]`, que liga o seletor de idioma),
`title`, `logo`, `pdf`, `shareUrl`, `homeUrl`, `embed` (janela sobre o site: botão Fechar e
aviso por `postMessage`) e `inline` (embutido numa página: a roda do mouse rola a página). A
cada página vista, o visualizador dispara o evento `flipbook:page` em `window`.

**`book.json`** (gerado pelo conversor): `title`, `version` (muda a cada conversão; evita
imagens antigas em cache), `lang`, `pages`, `pageWidth`/`pageHeight`, `sizes` (as larguras e
os caminhos das imagens), `vector` (fundos sem texto e texto em SVG), `search`, `pdf`, `logo`
e `links` (áreas clicáveis em % da página; `"page": 5` faz um link interno). `"maxZoom": 8` muda
o limite do zoom.

**A virada de página**: a dobra é a mediatriz entre o canto original da folha e a posição do
dedo ou do mouse, e a parte além dela é espelhada (a "aba" com o verso). Frente, verso e página
de baixo são elementos recortados com `clip-path`; sombras e brilho são desenhados num
`<canvas>` no mesmo quadro. Em telas largas o livro abre em página dupla; em telas em pé, em
página única.
