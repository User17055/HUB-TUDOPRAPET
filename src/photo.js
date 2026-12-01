// Fotos do ML às vezes têm mais fundo branco (ou sombra) de um lado: centraliza o produto no quadro.

const box = (counts, minShare) => {
  const min = Math.max(Math.max(...counts) * minShare, 1);
  return [counts.findIndex(n => n >= min), counts.findLastIndex(n => n >= min)];
};

// Quadrado da imagem RGBA a mostrar ({ cx, cy, side }, em pixels da foto), ou null se ela for toda branca.
// Centraliza o corpo do produto, ignorando linhas e colunas com menos de 30% dos pixels da mais cheia (sombra, reflexo).
// Se isso cortar mais de 5% do conteúdo (selo grande + produto fino, por exemplo), centraliza a foto inteira, sem cortar nada.
export function photoFrame(px, w, h) {
  const cols = new Array(w).fill(0), rows = new Array(h).fill(0);
  const filled = (x, y) => { const i = (y * w + x) * 4; return px[i + 3] > 16 && (px[i] < 240 || px[i + 1] < 240 || px[i + 2] < 240); };
  let total = 0;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) if (filled(x, y)) { cols[x]++; rows[y]++; total++; }
  if (!total) return null;
  const frame = (share, pad) => {
    const [x0, x1] = box(cols, share), [y0, y1] = box(rows, share);
    return { cx: (x0 + x1 + 1) / 2, cy: (y0 + y1 + 1) / 2, side: Math.max(x1 - x0 + 1, y1 - y0 + 1) * pad };
  };
  const body = frame(0.3, 1.2), half = body.side / 2;
  let cut = 0;
  for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
    if (filled(x, y) && (Math.abs(x + 0.5 - body.cx) > half || Math.abs(y + 0.5 - body.cy) > half)) cut++;
  }
  return cut > total * 0.05 ? frame(0, 1.1) : body;
}

const cache = new Map();

// Resolve com a foto centralizada (data URL) ou, se não der para ler os pixels, com a própria src.
export function centeredPhoto(src) {
  if (!cache.has(src)) cache.set(src, new Promise(resolve => {
    const img = new Image();
    img.crossOrigin = 'anonymous';
    img.onerror = () => resolve(src);
    img.onload = () => {
      try {
        const c = document.createElement('canvas');
        c.width = img.naturalWidth; c.height = img.naturalHeight;
        const ctx = c.getContext('2d');
        ctx.drawImage(img, 0, 0);
        const f = photoFrame(ctx.getImageData(0, 0, c.width, c.height).data, c.width, c.height);
        if (!f) return resolve(src);
        const side = Math.ceil(f.side), out = document.createElement('canvas');
        out.width = out.height = side;
        const o = out.getContext('2d');
        o.fillStyle = '#fff'; o.fillRect(0, 0, side, side);
        o.drawImage(c, side / 2 - f.cx, side / 2 - f.cy);
        resolve(out.toDataURL('image/jpeg', 0.92));
      } catch { resolve(src); }
    };
    img.src = src;
  }));
  return cache.get(src);
}
