=== Catálogo Digital (Flipbook) ===
Requires at least: 5.8
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0

Catálogo em formato de livro, com virada de página realista, busca no texto, zoom sempre nítido e suporte a celular.

== Descrição ==

* Abre na hora: as páginas já vêm prontas em imagens leves (WebP) e carregam aos poucos — nada de baixar o PDF inteiro antes de mostrar a capa.
* Texto vetorial: as letras ficam nítidas em qualquer zoom.
* Busca no texto do catálogo, com as palavras destacadas na página.
* Miniaturas, link direto para cada página (#p=12), compartilhar, baixar PDF, tela cheia, teclado.
* Português, inglês e espanhol — segue o idioma do site (Polylang, WPML ou TranslatePress), e o visitante troca de idioma no próprio catálogo (PT / EN / ES), na mesma página.
* Endereço próprio (/catalogo/, /catalogo/en/, /catalogo/es/) e janela sobre o site.

== Instalação ==

1. Plugins › Adicionar novo › Enviar plugin › escolha catalogo-digital-x.y.z.zip › Instalar › Ativar.
2. Menu Catálogo Digital › Enviar catálogo › escolha o .zip de cada idioma (gerado com tools/pdf2book.py --zip).
3. Coloque um link para /catalogo/ no menu do site, ou use o shortcode [catalogo_digital].

== Como atualizar o catálogo ==

Converta o PDF novo com o conversor e envie o .zip com o mesmo identificador (pt, en, es).
O catálogo anterior é substituído e os links já compartilhados continuam funcionando.

== Shortcode ==

[catalogo_digital]                                 botão que abre o catálogo do idioma da página
[catalogo_digital texto="Conheça nossos produtos"]  outro texto
[catalogo_digital livro="en" pagina="12"]           outro catálogo, abrindo na página 12
[catalogo_digital modo="link"]                     link em vez de botão
[catalogo_digital modo="embutido" altura="80vh"]   o catálogo dentro da página

== No tema ==

Qualquer elemento com o atributo data-catalogo-digital abre o catálogo numa janela sobre o site:
<button data-catalogo-digital>Catálogo</button>
<a href="/catalogo/" data-catalogo-digital="en" data-pagina="5">Catalog</a>

Por JavaScript: CatalogoDigital.open('pt', 12)

Com a opção "botões do catálogo antigo do tema" ligada, os elementos com data-catalog-flipbook
também abrem este catálogo, sem precisar mexer no tema.
