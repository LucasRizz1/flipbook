/*
 * Catálogo Digital — painel: envio do .zip em partes (não esbarra no limite de upload
 * do PHP), escolha de PDF na biblioteca de mídia, copiar link e confirmar exclusão.
 */
(function () {
  'use strict';

  var A = window.CDIG_ADMIN || {};
  var $ = function (s, r) {
    return (r || document).querySelector(s);
  };

  /* ---------------- envio ---------------- */

  var form = $('#cdig-upload-form');
  if (form) {
    var file = $('#cdig-file');
    var idIn = $('#cdig-id');
    var send = $('#cdig-send');
    var box = $('.cdig-progress', form);
    var bar = $('.cdig-bar i', form);
    var status = $('.cdig-status', form);
    var replace = $('.cdig-replace', form);
    var typed = false;

    var checkReplace = function () {
      replace.hidden = (A.books || []).indexOf(idIn.value) < 0;
    };

    // identificador sugerido pelo nome do arquivo: ...-pt.zip → pt
    file.addEventListener('change', function () {
      var f = file.files[0];
      if (!f || typed) return;
      var name = f.name.toLowerCase().replace(/\.zip$/, '');
      var m = /(?:^|[-_ .])(pt|en|es)$/.exec(name);
      idIn.value = m
        ? m[1]
        : name
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/[^a-z0-9_-]+/g, '-')
            .replace(/^-+|-+$/g, '')
            .slice(0, 64);
      checkReplace();
    });
    idIn.addEventListener('input', function () {
      typed = true;
      idIn.value = idIn.value.toLowerCase().replace(/[^a-z0-9_-]/g, '');
      checkReplace();
    });

    var setStatus = function (pct, text, kind) {
      box.hidden = false;
      box.className = 'cdig-progress' + (kind ? ' is-' + kind : '');
      bar.style.width = Math.round(pct) + '%';
      status.textContent = text;
    };

    var token = function () {
      var a = new Uint8Array(16);
      (window.crypto || window.msCrypto).getRandomValues(a);
      return Array.prototype.map
        .call(a, function (b) {
          return ('0' + b.toString(16)).slice(-2);
        })
        .join('');
    };

    var post = function (url, data) {
      return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'X-WP-Nonce': A.nonce },
        body: data,
      }).then(function (r) {
        return r.json().then(
          function (j) {
            if (!r.ok) {
              var err = new Error((j && j.message) || 'Erro ' + r.status);
              err.status = r.status;
              err.data = j && j.data;
              throw err;
            }
            return j;
          },
          function () {
            var err = new Error('Resposta inesperada do servidor (erro ' + r.status + ').');
            err.status = r.status;
            throw err;
          }
        );
      });
    };

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var f = file.files[0];
      var id = idIn.value.trim();
      if (!f || !id) return;
      if (!/\.zip$/i.test(f.name)) {
        setStatus(0, 'Escolha o arquivo .zip gerado pelo conversor.', 'error');
        return;
      }
      // mesma regra do servidor: confere antes de mandar dezenas de MB
      if (!/^[a-z0-9][a-z0-9_-]{0,63}$/.test(id) || /^\d+$/.test(id)) {
        setStatus(0, 'Identificador inválido: use letras minúsculas, números e hífen, começando por letra ou número (ex.: pt, en, catalogo-2027).', 'error');
        idIn.focus();
        return;
      }
      var tk = token();
      var size = f.size;
      var chunk = Math.max(262144, A.chunk || 2097152);
      var offset = 0;
      var tries = 0;
      send.disabled = true;
      file.disabled = true;
      window.onbeforeunload = function () {
        return true;
      };

      var done = function () {
        send.disabled = false;
        file.disabled = false;
        window.onbeforeunload = null;
      };

      var next = function () {
        if (offset >= size) {
          setStatus(100, 'Instalando o catálogo…');
          var d = new FormData();
          d.append('token', tk);
          d.append('size', String(size));
          d.append('id', id);
          return post(A.installUrl, d).then(function (r) {
            done();
            setStatus(100, '✓ "' + r.title + '" instalado (' + r.pages + ' páginas). Atualizando a lista…', 'ok');
            setTimeout(function () {
              location.reload();
            }, 1400);
          });
        }
        var part = f.slice(offset, Math.min(size, offset + chunk));
        var d = new FormData();
        d.append('token', tk);
        d.append('offset', String(offset));
        d.append('chunk', part, 'chunk.bin');
        return post(A.chunkUrl, d).then(
          function (r) {
            var got = +r.received;
            if (!(got > offset) || got > size) throw new Error('O servidor não gravou a parte enviada.');
            tries = 0;
            offset = got;
            setStatus((offset / size) * 97, 'Enviando… ' + Math.round((offset / size) * 100) + '% de ' + (size / 1048576).toFixed(1) + ' MB');
            return next();
          },
          function (err) {
            // a parte chegou, mas a resposta se perdeu: o servidor diz onde parou e o envio segue dali
            var have = err.status === 409 && err.data ? +err.data.have : NaN;
            if (have >= 0 && have <= size && have !== offset && ++tries <= 5) {
              offset = have;
              return next();
            }
            // conexão instável: tenta a mesma parte de novo algumas vezes
            if (++tries <= 3) {
              setStatus((offset / size) * 97, 'Conexão instável, tentando de novo…');
              return new Promise(function (ok) {
                setTimeout(ok, 1500 * tries);
              }).then(next);
            }
            throw err;
          }
        );
      };

      setStatus(0, 'Enviando…');
      next().catch(function (err) {
        done();
        setStatus(0, 'Não foi possível enviar: ' + err.message, 'error');
      });
    });
  }

  /* ---------------- PDF da biblioteca de mídia ---------------- */

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.cdig-media');
    if (!b || !window.wp || !wp.media) return;
    e.preventDefault();
    var frame = wp.media({ title: 'Escolha o PDF do catálogo', library: { type: 'application/pdf' }, multiple: false, button: { text: 'Usar este PDF' } });
    frame.on('select', function () {
      var att = frame.state().get('selection').first().toJSON();
      document.getElementById(b.getAttribute('data-target')).value = att.url;
    });
    frame.open();
  });

  /* ---------------- copiar link ---------------- */

  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.cdig-copy');
    if (!b) return;
    var url = b.getAttribute('data-url');
    var ok = function () {
      var t = b.textContent;
      b.textContent = 'Copiado!';
      setTimeout(function () {
        b.textContent = t;
      }, 1400);
    };
    if (navigator.clipboard) navigator.clipboard.writeText(url).then(ok, function () {
      window.prompt('Copie o link:', url);
    });
    else window.prompt('Copie o link:', url);
  });

  /* ---------------- confirmar exclusão ---------------- */

  document.addEventListener('submit', function (e) {
    var f = e.target.closest && e.target.closest('.cdig-del');
    if (f && !window.confirm('Excluir o catálogo "' + f.getAttribute('data-title') + '"? As imagens serão apagadas do servidor.')) e.preventDefault();
  });
})();
