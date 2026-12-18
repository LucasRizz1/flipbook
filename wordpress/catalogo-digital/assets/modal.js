/*
 * Catálogo Digital — abre o catálogo numa janela sobre o site.
 *
 * Abrem a janela:
 *   - qualquer elemento com data-catalogo-digital (vazio = catálogo do idioma da página;
 *     ou um identificador/idioma: data-catalogo-digital="en"); data-pagina="12" abre na página 12
 *   - links para o endereço do catálogo (/catalogo/, /catalogo/en/ ...) e href="#catalogo"
 *   - os botões do catálogo antigo do tema (data-catalog-flipbook), se a opção estiver ligada
 * Ctrl/Cmd/Shift + clique num link abre a página inteira normalmente.
 */
(function () {
  'use strict';

  var C = window.CDIG || {};
  if (!C.url) return;

  var overlay = null;
  var frame = null;
  var current = '';
  var lastFocus = null;
  var pushed = false;
  var hideTimer = 0;

  var CSS =
    '.cdig-overlay{position:fixed;inset:0;z-index:2147483000;background:rgba(10,14,24,.55);opacity:0;transition:opacity .25s ease}' +
    '.cdig-overlay.cdig-on{opacity:1}' +
    '.cdig-overlay[hidden]{display:none}' +
    '.cdig-overlay iframe{position:absolute;inset:0;width:100%;height:100%;border:0;background:#e9e9e9;transform:scale(.985);transition:transform .3s cubic-bezier(.2,.7,.3,1)}' +
    '.cdig-overlay.cdig-on iframe{transform:none}' +
    'html.cdig-lock,html.cdig-lock body{overflow:hidden!important}' +
    '@media (prefers-reduced-motion:reduce){.cdig-overlay,.cdig-overlay iframe{transition:none}}';

  function build() {
    var st = document.createElement('style');
    st.textContent = CSS;
    document.head.appendChild(st);
    overlay = document.createElement('div');
    overlay.className = 'cdig-overlay';
    overlay.hidden = true;
    overlay.setAttribute('role', 'dialog');
    overlay.setAttribute('aria-modal', 'true');
    overlay.setAttribute('aria-label', C.label || 'Catálogo');
    document.body.appendChild(overlay);
  }

  /**
   * Carrega um catálogo num iframe novo. Trocar o src de um iframe que já existe cria
   * uma entrada no histórico do navegador: o "voltar" do celular trocaria de catálogo
   * em vez de fechar a janela.
   */
  function load(src) {
    var f = document.createElement('iframe');
    f.title = C.label || 'Catálogo';
    f.setAttribute('allow', 'fullscreen; clipboard-write; web-share; autoplay');
    f.setAttribute('allowfullscreen', '');
    f.src = src;
    if (frame) overlay.replaceChild(f, frame);
    else overlay.appendChild(f);
    frame = f;
  }

  /** O endereço é de uma página do catálogo deste site? */
  function viewerUrl(href) {
    if (!href) return '';
    if (href === '#catalogo') return C.url;
    var a = document.createElement('a');
    a.href = href;
    if (a.host !== location.host) return '';
    if (/[?&]catalogo_digital=/.test(a.search)) return a.href.split('#')[0];
    var home = (C.home || '/').replace(/\/?$/, '/');
    var path = a.pathname.indexOf(home) === 0 ? a.pathname.slice(home.length) : a.pathname.replace(/^\//, '');
    var slug = String(C.slug || 'catalogo').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    var re = new RegExp('^(?:[a-z]{2}/)?' + slug + '(?:/[a-z0-9_-]+)?/?$');
    return re.test(path) ? a.href.split('#')[0] : '';
  }

  function target(el) {
    var t = el.closest('[data-catalogo-digital]');
    if (t) {
      var id = t.getAttribute('data-catalogo-digital');
      var href = t.getAttribute('href');
      var url = (id && C.urls && C.urls[id]) || viewerUrl(href) || C.url;
      return { el: t, url: url, page: t.getAttribute('data-pagina') || pageOf(href) };
    }
    if (C.takeover) {
      t = el.closest('[data-catalog-flipbook]');
      if (t) return { el: t, url: C.url, page: '' };
    }
    if (C.links) {
      t = el.closest('a[href]');
      if (t && !t.target) {
        var u = viewerUrl(t.getAttribute('href'));
        if (u) return { el: t, url: u, page: pageOf(t.getAttribute('href')) };
      }
    }
    return null;
  }

  function pageOf(href) {
    var m = /#p=(\d+)/.exec(href || '');
    return m ? m[1] : '';
  }

  function open(url, page) {
    if (!overlay) build();
    clearTimeout(hideTimer);
    var src = url + (url.indexOf('?') < 0 ? '?' : '&') + 'embed=1' + (page ? '#p=' + page : '');
    if (current !== url || !frame) {
      // outro catálogo (ou a primeira vez): carrega; o mesmo de antes reabre onde parou
      load(src);
      current = url;
    } else if (page && frame.contentWindow) {
      frame.contentWindow.postMessage({ type: 'catalogo-digital:goto', page: +page }, '*');
    }
    lastFocus = document.activeElement;
    overlay.hidden = false;
    document.documentElement.classList.add('cdig-lock');
    // força o estado inicial antes de animar a entrada
    void overlay.offsetWidth;
    overlay.classList.add('cdig-on');
    setTimeout(function () {
      try {
        frame.focus();
        if (frame.contentWindow) frame.contentWindow.focus();
      } catch (e) {}
    }, 30);
    // o botão "voltar" do celular fecha o catálogo em vez de sair do site
    if (!pushed && window.history && history.pushState) {
      try {
        history.pushState({ cdig: 1 }, '');
        pushed = true;
      } catch (e) {}
    }
  }

  function close(fromHistory) {
    if (!overlay || overlay.hidden) return;
    overlay.classList.remove('cdig-on');
    document.documentElement.classList.remove('cdig-lock');
    hideTimer = setTimeout(function () {
      overlay.hidden = true;
    }, 260);
    if (lastFocus && lastFocus.focus) {
      try {
        lastFocus.focus({ preventScroll: true });
      } catch (e) {}
    }
    if (pushed) {
      pushed = false;
      if (!fromHistory) history.back();
    }
  }

  // captura: chega antes dos scripts do tema (que abririam o catálogo antigo)
  window.addEventListener(
    'click',
    function (e) {
      if (e.defaultPrevented || e.button !== 0 || !e.target || !e.target.closest) return;
      var t = target(e.target);
      if (!t) return;
      if ((e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) && t.el.tagName === 'A') return;
      e.preventDefault();
      e.stopPropagation();
      if (e.stopImmediatePropagation) e.stopImmediatePropagation();
      open(t.url, t.page);
    },
    true
  );

  // pré-carrega a página do catálogo quando o mouse passa por cima de um botão
  var warmed = {};
  document.addEventListener(
    'pointerover',
    function (e) {
      if (e.pointerType !== 'mouse' || !e.target || !e.target.closest) return;
      var t = target(e.target);
      if (!t || warmed[t.url]) return;
      warmed[t.url] = 1;
      var l = document.createElement('link');
      l.rel = 'prefetch';
      l.href = t.url + (t.url.indexOf('?') < 0 ? '?' : '&') + 'embed=1';
      document.head.appendChild(l);
    },
    { passive: true }
  );

  window.addEventListener('message', function (e) {
    if (frame && e.source === frame.contentWindow && e.data && e.data.type === 'catalogo-digital:close') close();
  });

  window.addEventListener('popstate', function () {
    if (pushed) {
      pushed = false;
      close(true);
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && overlay && !overlay.hidden) close();
  });

  // link direto: site.com.br/#catalogo abre o catálogo assim que a página carrega
  if (location.hash === '#catalogo') open(C.url, '');

  window.CatalogoDigital = {
    open: function (idOrLang, page) {
      open((idOrLang && C.urls && C.urls[idOrLang]) || C.url, page || '');
    },
    close: function () {
      close(false);
    },
  };
})();
