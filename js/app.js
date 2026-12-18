/*
 * app.js — interface do flipbook: barras, miniaturas, busca, troca de idioma, controle
 * de páginas, zoom, tela cheia, teclado e link direto para a página (#p=12).
 * O conteúdo vem de book/book.json (gerado por tools/pdf2book.py).
 *
 * Quem hospeda o visualizador (por exemplo, o plugin do WordPress) pode passar
 * ajustes em window.FLIPBOOK_CONFIG antes de carregar este arquivo:
 *   base       endereço da pasta do livro (termina em /)
 *   book       o próprio book.json, já embutido na página (poupa um download)
 *   lang       idioma da interface (pt, en, es)
 *   langs      o mesmo catálogo em outros idiomas: [{ code, name, url }] — mostra o
 *              seletor de idioma (a troca mantém a página aberta)
 *   title      título (no lugar do book.json)
 *   logo       endereço do logotipo ('' esconde)
 *   pdf        endereço do PDF do botão Baixar ('' esconde)
 *   shareUrl   endereço "oficial" para compartilhar (o #p=N é acrescentado)
 *   homeUrl    para onde o logotipo leva (fora do modo embutido)
 *   embed      true quando está dentro de uma janela sobreposta (mostra o botão Fechar)
 *   keepDocumentTitle  true: não troca o <title> da página
 */

import { FlipBook } from './flipbook.js';
import { BookSearch } from './search.js';
import { pickLang, applyLang } from './i18n.js';

const CFG = window.FLIPBOOK_CONFIG || {};
const QS = new URLSearchParams(location.search);

// textos da interface: começa no idioma pedido (ou do navegador); depois de ler o
// book.json passa a valer o "lang" definido lá (se houver)
let t = applyLang(pickLang(CFG.lang));

// Pasta do livro. Padrão: book/. Para ter vários catálogos no mesmo site,
// crie outras pastas e abra com  index.html?book=nome-da-pasta
const BASE = (() => {
  if (CFG.base) return String(CFG.base).replace(/\/?$/, '/');
  const q = QS.get('book') || '';
  return /^[\w-]+(\/[\w-]+)*\/?$/.test(q) ? q.replace(/\/?$/, '/') : 'book/';
})();
const EMBED = !!CFG.embed || QS.get('embed') === '1';
const INLINE = !!CFG.inline || QS.get('embed') === 'inline'; // embutido no meio de uma página
const $ = (s, r = document) => r.querySelector(s);

const app = $('#app');
const stage = $('#stage');
const el = {
  title: $('#title'),
  titleText: $('#titleText'),
  brand: $('#brand'),
  tools: $('#tools'),
  zoombar: $('#zoombar'),
  zoomRange: $('#zoomRange'),
  pageLabel: $('#pageLabel'),
  pageTotal: $('#pageTotal'),
  pageRange: $('#pageRange'),
  tip: $('#tip'),
  tipImgs: $('#tipImgs'),
  tipLabel: $('#tipLabel'),
  prev: $('#btnPrev'),
  next: $('#btnNext'),
  full: $('#btnFull'),
  close: $('#btnClose'),
  download: $('#btnDownload'),
  searchBtn: $('#btnSearch'),
  panel: $('#panel'),
  thumbs: $('#thumbs'),
  spanel: $('#searchPanel'),
  sForm: $('#searchForm'),
  sInput: $('#searchInput'),
  sClear: $('#searchClear'),
  sInfo: $('#searchInfo'),
  sResults: $('#searchResults'),
  scrim: $('#scrim'),
  toast: $('#toast'),
  loaderTitle: $('#loaderTitle'),
  loaderMsg: $('#loaderMsg'),
  langBox: $('#langBox'),
  langBtn: $('#btnLang'),
  langCode: $('#langCode'),
  langMenu: $('#langMenu'),
};

function pageFromHash() {
  const m = /[#&]p=(\d+)/.exec(location.hash);
  return m ? parseInt(m[1], 10) : 0;
}

/* Painéis laterais (miniaturas, busca). Em telas largas o painel "encaixa" ao lado
   do livro, que encolhe para caber; nas estreitas ele cobre o livro. */
const DOCK_MIN = 1000;
let panelName = '';
const docked = () => window.innerWidth >= DOCK_MIN;

/** Espaço reservado para as barras, as setas e o painel aberto: o livro ocupa o que sobra. */
function insets(sw, sh) {
  const small = sw < 720 || sh < 480;
  const top = $('.fb-top').offsetHeight || 48;
  const bottom = $('.fb-bottom').offsetHeight || 46;
  const side = small ? 10 : 74;
  const dock = panelName && docked() ? Math.min(320, sw * 0.86) - 20 : 0;
  return { top: top + (small ? 8 : 14), bottom: bottom + (small ? 14 : 24), left: side + dock, right: side };
}

let toastTimer = 0;
function toast(msg) {
  el.toast.textContent = msg;
  el.toast.classList.add('on');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => el.toast.classList.remove('on'), 1900);
}

/** Avisa a página que abriu o catálogo numa janela sobreposta que é para fechar. */
function closeEmbed() {
  try {
    window.parent.postMessage({ type: 'catalogo-digital:close' }, '*');
  } catch (_) {}
}

async function main() {
  let meta = CFG.book && typeof CFG.book === 'object' ? CFG.book : null;
  if (!meta) {
    try {
      const r = await fetch(BASE + 'book.json', { cache: 'no-cache' });
      if (!r.ok) throw new Error('HTTP ' + r.status);
      meta = await r.json();
    } catch (err) {
      el.loaderMsg.textContent = `${t('loadError')} (${BASE}book.json)`;
      console.error(err);
      return;
    }
  }

  t = applyLang(pickLang(CFG.lang || meta.lang));
  const fmt = (key, n) => t(key).replace('{n}', n);
  const ver = meta.version ? '?v=' + encodeURIComponent(meta.version) : '';
  const title = CFG.title || meta.title || 'Flipbook';
  if (!CFG.keepDocumentTitle) document.title = title;
  el.titleText.textContent = title;
  el.loaderTitle.textContent = title;
  el.pageTotal.textContent = meta.pages;

  const logo = CFG.logo !== undefined ? CFG.logo : meta.logo ? BASE + meta.logo + ver : '';
  if (logo) {
    const img = new Image();
    img.className = 'fb-logo';
    img.src = logo;
    img.alt = meta.brand || title;
    if (CFG.homeUrl && !EMBED) {
      const a = document.createElement('a');
      a.href = CFG.homeUrl;
      a.className = 'fb-home';
      a.append(img);
      el.title.prepend(a);
    } else {
      el.title.prepend(img);
    }
    app.classList.add('has-logo');
    const big = img.cloneNode();
    big.className = 'fb-loader-logo';
    el.loaderTitle.replaceChildren(big);
  } else if (meta.brand) {
    const s = document.createElement('span');
    s.textContent = meta.brand;
    el.brand.append(s);
  }

  const pdf = CFG.pdf !== undefined ? CFG.pdf : meta.pdf ? BASE + meta.pdf : '';
  if (pdf) {
    el.download.href = pdf;
    el.download.setAttribute('download', decodeURIComponent(pdf.split('?')[0].split('/').pop()) || 'catalogo.pdf');
    el.download.target = '_blank'; // PDF de outro endereço não baixa direto: abre numa aba nova
    el.download.rel = 'noopener';
    el.download.hidden = false;
  }

  if (EMBED) {
    app.classList.add('is-embed');
    el.close.hidden = false;
  }
  if (INLINE) app.classList.add('is-inline');

  const book = new FlipBook(stage, meta, {
    base: BASE,
    startPage: pageFromHash() || 1,
    insets,
    wheelFlip: !INLINE,
    goToLabel: (n) => `${t('goTo')} ${n}`,
  });
  window.flipbook = book; // útil para depurar pelo console
  el.zoomRange.max = book.o.maxZoom;

  const finder = meta.search ? new BookSearch(BASE + meta.search + ver) : null;
  if (finder) el.searchBtn.hidden = false;

  /* ---------------- troca de idioma ---------------- */

  // o mesmo catálogo em outros idiomas (o plugin do WordPress informa em CFG.langs)
  const langs = Array.isArray(CFG.langs) ? CFG.langs.filter((l) => l && l.code && l.url) : [];
  const curLang = String(CFG.lang || meta.lang || '').toLowerCase();
  if (langs.length > 1) {
    el.langCode.textContent = (curLang || langs[0].code).toUpperCase();
    el.langBox.hidden = false;
  }

  /** Endereço do catálogo em outro idioma, na mesma página e no mesmo modo (janela, embutido). */
  function langHref(url) {
    const u = new URL(url, location.href);
    if (EMBED) u.searchParams.set('embed', '1');
    else if (INLINE) u.searchParams.set('embed', 'inline');
    const p = book.info().pages[0];
    u.hash = p > 1 ? 'p=' + p : '';
    return u.toString();
  }

  function setLangMenu(open) {
    if (open && !langs.length) return;
    if (open) {
      const frag = document.createDocumentFragment();
      for (const l of langs) {
        const a = document.createElement('a');
        a.className = 'fb-lang-item';
        a.setAttribute('role', 'menuitemradio');
        a.lang = l.code;
        a.hreflang = l.code;
        a.dataset.url = l.url;
        a.href = langHref(l.url);
        const on = l.code === curLang;
        a.setAttribute('aria-checked', String(on));
        a.classList.toggle('cur', on);
        const name = document.createElement('span');
        name.textContent = l.name || l.code.toUpperCase();
        const code = document.createElement('small');
        code.textContent = l.code.toUpperCase();
        a.append(name, code);
        frag.append(a);
      }
      el.langMenu.replaceChildren(frag);
    }
    el.langMenu.hidden = !open;
    el.langBtn.setAttribute('aria-expanded', String(open));
    el.langBox.classList.toggle('open', open);
    if (open) {
      const first = el.langMenu.querySelector('.cur') || el.langMenu.firstElementChild;
      if (first) first.focus({ preventScroll: true });
    }
  }

  el.langMenu.addEventListener('click', (e) => {
    const a = e.target.closest('.fb-lang-item');
    if (!a) return;
    e.preventDefault();
    if (a.classList.contains('cur')) {
      setLangMenu(false);
      return;
    }
    const href = langHref(a.dataset.url); // página atual, mesmo que tenha mudado com o menu aberto
    // dentro da janela do site: troca sem criar entrada no histórico (o "voltar" continua fechando a janela)
    if (EMBED || INLINE) location.replace(href);
    else location.href = href;
  });

  el.langMenu.addEventListener('keydown', (e) => {
    const items = [...el.langMenu.querySelectorAll('.fb-lang-item')];
    const i = items.indexOf(document.activeElement);
    let to = -1;
    if (e.key === 'ArrowDown') to = (i + 1) % items.length;
    else if (e.key === 'ArrowUp') to = (i - 1 + items.length) % items.length;
    else if (e.key === 'Home') to = 0;
    else if (e.key === 'End') to = items.length - 1;
    else if (e.key === 'Escape') {
      e.preventDefault();
      e.stopPropagation();
      setLangMenu(false);
      el.langBtn.focus();
      return;
    } else if (e.key === 'Tab') {
      setLangMenu(false);
      return;
    } else return;
    e.preventDefault();
    e.stopPropagation();
    items[to].focus();
  });

  // clique fora do menu fecha
  document.addEventListener(
    'pointerdown',
    (e) => {
      if (!el.langMenu.hidden && !el.langBox.contains(e.target)) setLangMenu(false);
    },
    true
  );

  /* ---------------- sincronização da interface ---------------- */

  let thumbsMode = '';
  let lastPage = 0;

  function sync(info = book.info()) {
    el.pageLabel.textContent = info.label;
    el.pageRange.min = info.min;
    el.pageRange.max = info.max;
    el.pageRange.value = info.index;
    el.prev.disabled = info.first;
    el.next.disabled = info.last;
    const b = book.bounds(info.index);
    app.style.setProperty('--ax0', Math.round(b.x0 - 62) + 'px');
    app.style.setProperty('--ax1', Math.round(b.x1 + 12) + 'px');
    app.classList.toggle('no-arrows', book.sw < 720 || book.sh < 480);
    const p = info.pages[0];
    // só mexe no endereço quando a página muda (o Safari limita chamadas de replaceState)
    if ((pageFromHash() || 1) !== p) {
      try {
        history.replaceState(null, '', p > 1 ? '#p=' + p : location.pathname + location.search);
      } catch (_) {}
    }
    // aviso para estatísticas (o plugin do WordPress repassa ao Google Analytics, se houver)
    if (p !== lastPage) {
      lastPage = p;
      window.dispatchEvent(new CustomEvent('flipbook:page', { detail: { page: p, pages: info.pages } }));
    }
    markThumb(info.index);
    markResult(info.pages);
  }

  function buildThumbs() {
    const info = book.info();
    if (thumbsMode === info.mode) return;
    thumbsMode = info.mode;
    el.thumbs.classList.toggle('cols-2', info.mode === 'single');
    const frag = document.createDocumentFragment();
    for (let i = info.min; i <= info.max; i++) {
      const pages = book.pagesAt(i);
      const b = document.createElement('button');
      b.className = 'fb-thumb';
      b.dataset.index = i;
      b.dataset.page = pages[0];
      const imgs = document.createElement('span');
      imgs.className = 'fb-thumb-imgs';
      for (const n of pages) {
        const im = new Image();
        im.loading = 'lazy';
        im.decoding = 'async';
        im.alt = `${t('page')} ${n}`;
        im.width = meta.pageWidth;
        im.height = meta.pageHeight;
        im.src = book.thumbUrl(n);
        imgs.append(im);
      }
      const lab = document.createElement('span');
      lab.textContent = pages.join(' - ');
      b.append(imgs, lab);
      frag.append(b);
    }
    el.thumbs.replaceChildren(frag);
  }

  function markThumb(index, scroll) {
    if (!thumbsMode) return;
    let cur = null;
    for (const b of el.thumbs.children) {
      const on = +b.dataset.index === index;
      b.classList.toggle('cur', on);
      if (on) cur = b;
    }
    if (cur && scroll) cur.scrollIntoView({ block: 'center' });
  }

  /** Abre um painel ('thumbs' ou 'search') ou fecha o que estiver aberto (''). */
  function setPanel(name) {
    if (!el.langMenu.hidden) setLangMenu(false);
    if (name === panelName) return;
    const wasDocked = !!panelName && docked();
    panelName = name;
    const panels = { thumbs: el.panel, search: el.spanel };
    for (const [k, p] of Object.entries(panels)) {
      const on = k === name;
      p.classList.toggle('open', on);
      p.setAttribute('aria-hidden', String(!on));
    }
    if (name === 'thumbs') {
      if (thumbsMode !== book.info().mode) thumbsMode = '';
      buildThumbs();
      markThumb(book.targetIndex, true);
    } else if (name === 'search') {
      openSearch();
    }
    if (document.activeElement && !name) document.activeElement.blur();
    const dock = !!name && docked();
    app.classList.toggle('is-docked', dock);
    if (name && !dock) {
      el.scrim.hidden = false;
      void el.scrim.offsetWidth; // aplica o estado inicial antes de animar (senão o escurecido "pula")
      el.scrim.classList.add('on');
    } else {
      el.scrim.classList.remove('on');
      setTimeout(() => {
        if (!el.scrim.classList.contains('on')) el.scrim.hidden = true;
      }, 320);
    }
    // painel encaixado: o livro muda de lugar para dar espaço (e volta ao fechar)
    if (dock || wasDocked) {
      clearTimeout(setPanel.t);
      if (dock) book.layout();
      else setPanel.t = setTimeout(() => book.layout(), 200);
    }
  }

  /* ---------------- busca ---------------- */

  let lastQuery = null;
  let searchTimer = 0;
  let results = [];

  function openSearch() {
    if (!el.sInfo.textContent) el.sInfo.textContent = t('searchHint');
    finder.load().catch(() => {}); // já vai baixando o índice enquanto a pessoa digita
    // no celular, focar abre o teclado por cima do livro: só foca se a pessoa pediu a busca
    setTimeout(() => {
      el.sInput.focus();
      el.sInput.select();
    }, 60);
  }

  function runSearch() {
    const q = el.sInput.value.trim();
    el.sClear.hidden = !el.sInput.value;
    if (q === lastQuery) return Promise.resolve();
    lastQuery = q;
    if (q.replace(/\s+/g, '').length < 2) {
      results = [];
      el.sInfo.textContent = t('searchHint');
      el.sResults.replaceChildren();
      book.setHighlights({});
      return Promise.resolve();
    }
    return finder.load().then(
      () => {
        if (lastQuery !== q) return;
        results = finder.find(q);
        renderResults();
        const hl = {};
        for (const r of results) hl[r.n] = r.rects;
        book.setHighlights(hl);
      },
      () => {
        lastQuery = null;
        el.sInfo.textContent = t('searchError');
      }
    );
  }

  function renderResults() {
    const hits = results.reduce((a, r) => a + r.count, 0);
    el.sInfo.textContent = results.length
      ? `${fmt(results.length === 1 ? 'oneResult' : 'manyResults', results.length)} · ${fmt(hits === 1 ? 'oneHit' : 'manyHits', hits)}`
      : t('searchNone');
    const frag = document.createDocumentFragment();
    for (const r of results) {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = 'fb-result';
      b.dataset.page = r.n;
      const im = new Image();
      im.loading = 'lazy';
      im.decoding = 'async';
      im.alt = '';
      im.width = meta.pageWidth;
      im.height = meta.pageHeight;
      im.src = book.thumbUrl(r.n);
      const box = document.createElement('span');
      box.className = 'fb-result-text';
      const head = document.createElement('b');
      head.textContent = `${t('page')} ${r.n}`;
      if (r.count > 1) {
        const c = document.createElement('small');
        c.textContent = fmt('manyHits', r.count);
        head.append(c);
      }
      const snip = document.createElement('span');
      snip.className = 'fb-snippet';
      for (const part of r.snippet) {
        if (part.hit) {
          const m = document.createElement('mark');
          m.textContent = part.text;
          snip.append(m);
        } else {
          snip.append(part.text);
        }
      }
      box.append(head, snip);
      b.append(im, box);
      frag.append(b);
    }
    el.sResults.replaceChildren(frag);
    el.sResults.scrollTop = 0;
    markResult(book.info().pages);
  }

  function markResult(pages) {
    for (const b of el.sResults.children) b.classList.toggle('cur', pages.includes(+b.dataset.page));
  }

  function showResult(n) {
    book.goToPage(n);
    if (!docked()) setPanel(''); // tela estreita: fecha para a página aparecer
  }

  el.sInput.addEventListener('input', () => {
    el.sClear.hidden = !el.sInput.value;
    clearTimeout(searchTimer);
    searchTimer = setTimeout(runSearch, 180);
  });
  el.sForm.addEventListener('submit', (e) => {
    e.preventDefault();
    clearTimeout(searchTimer);
    runSearch().then(() => {
      if (!results.length) return;
      // Enter: vai para a próxima página com resultado (dá a volta no fim)
      const cur = book.info().pages;
      const next = results.find((r) => r.n > Math.max(...cur)) || results[0];
      if (!cur.includes(next.n) || results.length === 1) {
        el.sInput.blur(); // fecha o teclado do celular
        showResult(next.n);
      }
    });
  });
  el.sInput.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      e.preventDefault();
      e.stopPropagation();
      if (el.sInput.value) {
        el.sInput.value = '';
        runSearch();
      } else {
        setPanel('');
      }
    }
  });
  el.sResults.addEventListener('click', (e) => {
    const b = e.target.closest('.fb-result');
    if (b) showResult(+b.dataset.page);
  });

  function clearSearch() {
    el.sInput.value = '';
    runSearch();
    el.sInput.focus();
  }

  book.addEventListener('change', (e) => sync(e.detail));
  book.addEventListener('layout', (e) => {
    if (thumbsMode && thumbsMode !== e.detail.mode && el.panel.classList.contains('open')) {
      thumbsMode = '';
      buildThumbs();
    }
    sync(e.detail);
  });
  book.addEventListener('zoom', (e) => {
    const z = e.detail.z;
    const on = z > 1.001;
    app.classList.toggle('is-zoomed', on);
    el.tools.hidden = on;
    el.zoombar.hidden = !on;
    el.zoomRange.value = z;
  });
  sync();

  // a janela mudou de largura: o painel pode passar de "por cima" para "encaixado"
  window.addEventListener('resize', () => {
    if (!panelName) return;
    const dock = docked();
    if (dock === app.classList.contains('is-docked')) return;
    const name = panelName;
    panelName = '';
    app.classList.remove('is-docked');
    setPanel(name);
    if (!dock) book.layout();
  });

  /* ---------------- ações ---------------- */

  const canFs = !!(document.documentElement.requestFullscreen || document.documentElement.webkitRequestFullscreen);
  if (!canFs || (EMBED && !(document.fullscreenEnabled || document.webkitFullscreenEnabled))) el.full.hidden = true;

  function toggleFs() {
    const d = document;
    const root = d.documentElement;
    if (d.fullscreenElement || d.webkitFullscreenElement) {
      (d.exitFullscreen || d.webkitExitFullscreen).call(d);
    } else if (!el.full.hidden) {
      const p = (root.requestFullscreen || root.webkitRequestFullscreen).call(root);
      if (p && p.catch) p.catch(() => {});
    }
  }
  for (const ev of ['fullscreenchange', 'webkitfullscreenchange']) {
    document.addEventListener(ev, () => app.classList.toggle('is-full', !!(document.fullscreenElement || document.webkitFullscreenElement)));
  }

  /** Endereço desta página do catálogo, para compartilhar. */
  function pageUrl() {
    const p = book.info().pages[0];
    const hash = p > 1 ? '#p=' + p : '';
    if (CFG.shareUrl) return String(CFG.shareUrl).replace(/#.*$/, '') + hash;
    const u = new URL(location.href);
    u.searchParams.delete('embed');
    u.hash = hash;
    return u.toString();
  }

  async function share() {
    const url = pageUrl();
    if (navigator.share && matchMedia('(pointer: coarse)').matches) {
      try {
        await navigator.share({ title, url });
      } catch (_) {}
      return;
    }
    try {
      await navigator.clipboard.writeText(url);
      toast(t('copied'));
    } catch (_) {
      window.prompt(t('copyPrompt'), url);
    }
  }

  const actions = {
    thumbs: () => setPanel(panelName === 'thumbs' ? '' : 'thumbs'),
    'panel-close': () => setPanel(''),
    search: () => setPanel(panelName === 'search' ? '' : 'search'),
    'search-close': () => setPanel(''),
    'search-clear': clearSearch,
    share,
    lang: () => setLangMenu(el.langMenu.hidden),
    zoom: () => book.zoomAt(book.o.zoomStep),
    'zoom-in': () => book.zoomIn(),
    'zoom-out': () => book.zoomOut(),
    'zoom-reset': () => book.zoomReset(),
    fullscreen: toggleFs,
    close: closeEmbed,
  };

  app.addEventListener('click', (e) => {
    const t = e.target.closest('[data-act]');
    if (t && actions[t.dataset.act]) {
      actions[t.dataset.act]();
      return;
    }
    const th = e.target.closest('.fb-thumb');
    if (th) {
      book.goToPage(+th.dataset.page);
      if (!docked()) setPanel('');
    }
  });
  el.scrim.addEventListener('click', () => setPanel(''));
  el.prev.addEventListener('click', () => book.prev());
  el.next.addEventListener('click', () => book.next());

  el.zoomRange.addEventListener('input', () => book.zoomAt(parseFloat(el.zoomRange.value), null, null, false));

  /* controle de páginas com prévia */
  function showTip() {
    const i = +el.pageRange.value;
    const pages = book.pagesAt(i);
    const key = pages.join(',');
    if (el.tip.dataset.k !== key) {
      el.tip.dataset.k = key;
      el.tipLabel.textContent = `${t(pages.length > 1 ? 'pages' : 'page')} ${pages.join('-')}`;
      el.tipImgs.replaceChildren(
        ...pages.map((n) => {
          const im = new Image();
          im.alt = '';
          im.width = meta.pageWidth; // reserva o formato antes de a imagem chegar
          im.height = meta.pageHeight;
          im.src = book.thumbUrl(n);
          return im;
        })
      );
    }
    const min = +el.pageRange.min;
    const max = +el.pageRange.max;
    const pct = max > min ? (i - min) / (max - min) : 0;
    el.tip.hidden = false; // precisa estar visível para medir a largura
    const x = 7 + pct * (el.pageRange.offsetWidth - 14);
    const half = el.tip.offsetWidth / 2;
    const left = el.pageRange.getBoundingClientRect().left;
    // acompanha o controle, mas nunca sai da tela
    el.tip.style.left = Math.max(6 + half - left, Math.min(window.innerWidth - 6 - half - left, x)) + 'px';
  }
  const hideTip = () => {
    el.tip.hidden = true;
  };
  el.pageRange.addEventListener('input', showTip);
  el.pageRange.addEventListener('change', () => {
    hideTip();
    book.goToPage(book.pagesAt(+el.pageRange.value)[0]);
    el.pageRange.blur();
  });
  el.pageRange.addEventListener('pointerup', hideTip);
  el.pageRange.addEventListener('blur', hideTip);

  /* teclado */
  window.addEventListener('keydown', (e) => {
    // Ctrl+F / Cmd+F: as páginas são imagens, a busca do navegador não acharia nada
    if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.key === 'f' || e.key === 'F') && finder) {
      e.preventDefault();
      if (panelName !== 'search') setPanel('search');
      else el.sInput.select();
      return;
    }
    if (e.altKey || e.ctrlKey || e.metaKey) return;
    const tag = (e.target.tagName || '').toLowerCase();
    if (tag === 'input' || tag === 'textarea') return;
    if ((tag === 'button' || tag === 'a') && (e.key === ' ' || e.key === 'Enter')) return;
    // tecla segurada: uma página por animação (sem isso o livro dispara até o fim)
    const held = e.repeat && book.flip && book.flip.committed;
    switch (e.key) {
      case 'ArrowRight':
      case 'PageDown':
      case ' ':
        if (!held) book.next();
        break;
      case 'ArrowLeft':
      case 'PageUp':
        if (!held) book.prev();
        break;
      case 'Home':
        book.first();
        break;
      case 'End':
        book.last();
        break;
      case '+':
      case '=':
        book.zoomIn();
        break;
      case '-':
      case '_':
        book.zoomOut();
        break;
      case '0':
        book.zoomReset();
        break;
      case '/':
        if (!finder) return;
        setPanel('search');
        break;
      case 'Escape':
        if (!el.langMenu.hidden) {
          setLangMenu(false);
          el.langBtn.focus();
        } else if (panelName) setPanel('');
        else if (book.z > 1.001) book.zoomReset();
        else if (EMBED) closeEmbed();
        break;
      case 'f':
      case 'F':
        toggleFs();
        break;
      default:
        return;
    }
    e.preventDefault();
  });

  window.addEventListener('hashchange', () => {
    const p = pageFromHash() || 1;
    if (!book.info().pages.includes(p)) book.goToPage(p);
  });

  // pedidos de quem abriu o catálogo (janela sobreposta): ir para uma página
  window.addEventListener('message', (e) => {
    const d = e.data;
    if (!EMBED || e.source !== window.parent || !d || d.type !== 'catalogo-digital:goto') return;
    const p = parseInt(d.page, 10);
    if (p >= 1) book.goToPage(p, false);
  });

  // toque longo em imagem não deve abrir o menu do navegador
  let lastPointer = 'mouse';
  stage.addEventListener('pointerdown', (e) => (lastPointer = e.pointerType), true);
  stage.addEventListener('contextmenu', (e) => {
    if (lastPointer !== 'mouse') e.preventDefault();
  });

  /* ---------------- entrada em cena ---------------- */

  const need = new Set(book.pagesAt(book.index).filter((n) => !(book.pages.get(n) && book.pages.get(n).have)));
  let shown = false;
  const reveal = () => {
    if (shown) return;
    shown = true;
    app.classList.remove('is-loading');
    // levanta o cantinho da capa para mostrar que dá para folhear
    // (não para quem pediu menos animações no sistema)
    const calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    setTimeout(() => {
      if (!calm && book.index === book.minIndex && !document.hidden) book.hint();
    }, 1200);
  };
  book.addEventListener('pageimage', (e) => {
    need.delete(e.detail.n);
    if (!need.size) reveal();
  });
  if (!need.size) reveal();
  setTimeout(reveal, 6000);
}

main();
