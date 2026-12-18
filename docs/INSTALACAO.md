# Catálogo Digital no WordPress: instalação

## O que vai para o WordPress

Os arquivos ficam na página de [Releases](../../../releases) do projeto. Quem montar localmente
encontra os mesmos arquivos na pasta `dist/`.

| Arquivo                              | O que é                                    | Tamanho |
| ------------------------------------ | ------------------------------------------ | ------- |
| `catalogo-digital-1.0.0.zip`         | o plugin                                   | 67 KB   |
| `catalogo-dheytecnica-pt.zip`        | catálogo em português (V8.4)               | 44 MB   |
| `catalogo-dheytecnica-en.zip`        | catálogo em inglês (V8 EN FINAL)           | 42 MB   |
| `catalogo-dheytecnica-es.zip`        | catálogo em espanhol (V8 ES FINAL)         | 44 MB   |

Requisitos: WordPress 5.8 ou mais novo e PHP 7.4 ou mais novo.

## 1. Instalar o plugin

Painel do WordPress → **Plugins** → **Adicionar novo** → **Enviar plugin** → escolha
`catalogo-digital-1.0.0.zip` → **Instalar agora** → **Ativar plugin**.

Aparece o menu **Catálogo Digital** (ícone de livro) na barra lateral.

## 2. Enviar os catálogos

Menu **Catálogo Digital** → quadro **Enviar catálogo**:

1. Escolha `catalogo-dheytecnica-pt.zip`. O identificador `pt` é preenchido sozinho.
2. Clique em **Enviar**. O arquivo sobe em partes de até 8 MB, por isso não esbarra no
   limite de upload da hospedagem. Leva alguns minutos; não feche a página até aparecer
   "instalado".
3. Repita com `en` e `es`.

O primeiro catálogo de cada idioma já fica configurado como o catálogo daquele idioma. O
de português também vira o padrão, usado quando o idioma da página é desconhecido.

## 3. Conferir

- `https://SEU-SITE/catalogo/`: português
- `https://SEU-SITE/catalogo/en/`: inglês
- `https://SEU-SITE/catalogo/es/`: espanhol
- `https://SEU-SITE/catalogo/#p=22`: abre direto na página 22

Teste também no celular: deslizar para virar, pinça para zoom, busca (lupa), miniaturas.

No canto superior direito do catálogo fica o botão de idioma (**PT**, **EN**, **ES**): ele troca
para o mesmo catálogo em outro idioma, na mesma página. O botão só aparece quando há mais de um
idioma configurado.

## 4. Colocar no site

- **Menu**: Aparência → Menus → Links personalizados → URL `/catalogo/`, texto "Catálogo".
  O clique abre o catálogo numa janela sobre o site. O endereço também funciona sozinho,
  para compartilhar.
- **Numa página ou post**: shortcode `[catalogo_digital]` (botão). Outras formas:
  `[catalogo_digital texto="Conheça nossos produtos"]`, `[catalogo_digital pagina="12"]`,
  `[catalogo_digital modo="link"]`, `[catalogo_digital modo="embutido" altura="80vh"]`.
- **No site da DheyTécnica (tema da agência)**: com a opção *"Os botões do catálogo antigo
  do tema abrem este catálogo"* ligada (já vem ligada), o botão **Catálogo** do topo passa
  a abrir o catálogo novo, no idioma da página (PT, EN ou ES pelo Polylang). Não precisa
  mexer no tema.

## Configurações (menu Catálogo Digital → Configurações)

- **Endereço**: troca o `catalogo` de `/catalogo/` por outro nome.
- **Catálogo de cada idioma**: qual catálogo abre em cada idioma do site.
- **Janela sobre o site**: liga ou desliga a janela e a troca do botão do tema.
- **Cor de destaque** e **PDF do botão "Baixar"**: este último pode apontar
  para um PDF da biblioteca de mídia em vez do que veio no .zip.
- **Código no `<head>`**: a página do catálogo não carrega o tema nem os plugins do site.
  Para medir as visitas, cole aqui o código do Google Analytics ou do Tag Manager. Cada
  página vista gera o evento `catalogo_pagina`.

## Atualizar para uma versão nova do catálogo (V9, por exemplo)

1. No computador com este projeto, arraste o PDF novo para **`Converter catalogo.cmd`**. Na
   primeira vez ele prepara o Python e precisa de internet. O idioma é deduzido do nome do
   arquivo (EN/ING → inglês, ES/ESP → espanhol); se não der para deduzir, ele pergunta.
2. Envie o .zip gerado (`dist/catalogo-dheytecnica-pt.zip`) no WordPress **com o mesmo
   identificador** (`pt`). O catálogo anterior é substituído, e os links já compartilhados
   (inclusive os com `#p=12`) continuam funcionando.

Linha de comando equivalente:

```
python tools/converter_dheytecnica.py "Catálogo DheyTécnica - V9.pdf" pt
```

## Se algo der errado

- **O envio para no meio**: envie de novo; ele recomeça do zero e descarta a tentativa anterior.
- **"A pasta ... não aceita gravação"**: a pasta `wp-content/uploads` precisa permitir
  gravação pelo WordPress (é o mesmo requisito da biblioteca de mídia).
- **Enviar pelo cPanel em vez do painel**: no Gerenciador de Arquivos, crie
  `wp-content/uploads/catalogo-digital/pt/`, envie o .zip para dentro dela e use
  **Extrair**. O `book.json` precisa ficar direto em `.../catalogo-digital/pt/book.json`.
  Depois apague o .zip dessa pasta.
- **`/catalogo/` mostra "página não encontrada"**: confira se há pelo menos um catálogo
  enviado (sem catálogo, o plugin não ocupa o endereço). Num site sem links permanentes,
  use `https://SEU-SITE/?catalogo_digital=pt` ou ative os links permanentes em
  Configurações → Links permanentes.
- **Cache de páginas**: ao enviar ou excluir um catálogo, o plugin limpa sozinho o cache do
  LiteSpeed Cache, WP Rocket, W3 Total Cache e WP Super Cache. Com outro sistema de cache,
  o catálogo novo já aparece certo; só o título da aba e a prévia de compartilhamento podem
  demorar até o cache expirar.
- **Desinstalar**: desativar e excluir o plugin apaga as configurações. Os catálogos
  continuam em `wp-content/uploads/catalogo-digital/`; apague a pasta se não forem mais usados.
