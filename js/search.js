/*
 * search.js — busca no texto do catálogo.
 *
 * O índice (search.json) é gerado por tools/pdf2book.py: para cada página, as palavras
 * na ordem de leitura e onde cada uma está (em % da página). Ele só é baixado quando a
 * busca é aberta pela primeira vez.
 *
 * A comparação ignora acentos e maiúsculas e aceita o começo das palavras ("flot" acha
 * "Flotador"); várias palavras precisam aparecer em sequência ("tratamento agua").
 */

const MARKS = /[\u0300-\u036f]/g;
const EDGE = /^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/gu;

/** Forma de comparar: sem acentos, minúsculas, sem pontuação nas pontas. */
export function fold(s) {
  return String(s).normalize('NFD').replace(MARKS, '').toLowerCase().replace(EDGE, '');
}

/** "Pré-Cozinhador" → ["pre-cozinhador", "pre", "cozinhador"]: acha também pelo pedaço. */
function parts(word) {
  const f = fold(word);
  const ps = f.split(/[-/–—.,;:()[\]]+/).filter(Boolean);
  return ps.length > 1 ? [f, ...ps] : [f];
}

export class BookSearch {
  constructor(url) {
    this.url = url;
    this.pages = null;
    this._loading = null;
  }

  /** Baixa e prepara o índice (uma vez só). */
  load() {
    if (!this._loading) {
      this._loading = fetch(this.url)
        .then((r) => {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.json();
        })
        .then((data) => {
          const pages = [];
          for (const [n, words] of Object.entries((data && data.pages) || {})) {
            pages.push({
              n: +n,
              words: words.map((w) => ({ t: w[0], x: w[1], y: w[2], w: w[3], h: w[4], b: w[5], p: parts(w[0]) })),
            });
          }
          pages.sort((a, b) => a.n - b.n);
          this.pages = pages;
          return this;
        })
        .catch((err) => {
          this._loading = null; // deixa tentar de novo
          throw err;
        });
    }
    return this._loading;
  }

  /**
   * Procura o texto. Devolve uma entrada por página com ocorrências:
   *   { n, count, snippet: [{ text, hit }], rects: [[x, y, w, h], ...] }
   */
  find(query) {
    if (!this.pages) return [];
    const toks = String(query).split(/\s+/).map(fold).filter(Boolean);
    if (!toks.length) return [];
    const out = [];
    for (const pg of this.pages) {
      const W = pg.words;
      const hits = [];
      for (let i = 0; i + toks.length <= W.length; i++) {
        let ok = true;
        for (let k = 0; k < toks.length && ok; k++) ok = W[i + k].p.some((p) => p.startsWith(toks[k]));
        if (ok) {
          hits.push(i);
          i += toks.length - 1;
        }
      }
      if (!hits.length) continue;
      const rects = [];
      for (const i of hits) rects.push(...this._rects(W.slice(i, i + toks.length)));
      out.push({ n: pg.n, count: hits.length, snippet: this._snippet(W, hits[0], toks.length), rects });
    }
    return out;
  }

  /** Retângulos de destaque: palavras vizinhas na mesma linha viram um só. */
  _rects(words) {
    const out = [];
    for (const w of words) {
      const last = out[out.length - 1];
      if (last && Math.abs(last[1] - w.y) < w.h * 0.4 && w.x - (last[0] + last[2]) < w.h * 1.2 && w.x >= last[0]) {
        const x1 = Math.max(last[0] + last[2], w.x + w.w);
        const y0 = Math.min(last[1], w.y);
        const y1 = Math.max(last[1] + last[3], w.y + w.h);
        last[1] = y0;
        last[2] = x1 - last[0];
        last[3] = y1 - y0;
      } else {
        out.push([w.x, w.y, w.w, w.h]);
      }
    }
    return out;
  }

  /** Trecho em volta da ocorrência, sem sair do bloco de texto dela. */
  _snippet(W, i, len) {
    const b = W[i].b;
    let a = i;
    while (a > 0 && i - a < 7 && W[a - 1].b === b) a--;
    let z = i + len - 1;
    while (z < W.length - 1 && z - i < len + 9 && W[z + 1].b === b) z++;
    const parts = [];
    if (a > 0 && W[a - 1].b === b) parts.push({ text: '… ', hit: false });
    for (let k = a; k <= z; k++) {
      parts.push({ text: W[k].t, hit: k >= i && k < i + len });
      if (k < z) parts.push({ text: ' ', hit: false });
    }
    if (z < W.length - 1 && W[z + 1].b === b) parts.push({ text: ' …', hit: false });
    return parts;
  }
}
