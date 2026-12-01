import test from 'node:test';
import assert from 'node:assert/strict';
import { photoFrame } from '../src/photo.js';

// Foto w×h branca com pixels escuros nas posições dadas.
const photo = (w, h, dark = []) => {
  const px = new Uint8ClampedArray(w * h * 4).fill(255);
  for (const [x, y] of dark) px.set([20, 120, 40, 255], (y * w + x) * 4);
  return px;
};
const rect = (x0, x1, y0, y1) => { const out = []; for (let x = x0; x <= x1; x++) for (let y = y0; y <= y1; y++) out.push([x, y]); return out; };
const round = f => ({ cx: +f.cx.toFixed(2), cy: +f.cy.toFixed(2), side: +f.side.toFixed(2) });

test('produto fora do centro vira o centro do quadro', () => {
  assert.deepEqual(round(photoFrame(photo(6, 4, rect(1, 2, 1, 2)), 6, 4)), { cx: 2, cy: 2, side: 2.4 });
});

test('sombra fraca de um lado não puxa o centro', () => {
  // Produto 3×8 em x=1..3 e uma sombra de 1 pixel por coluna em x=4..6.
  const f = photoFrame(photo(12, 10, [...rect(1, 3, 1, 8), [4, 8], [5, 8], [6, 8]]), 12, 10);
  assert.deepEqual(round(f), { cx: 2.5, cy: 5, side: 9.6 });
});

test('selo grande com produto fino: mostra a foto inteira', () => {
  // Selo 4×4 no canto e um produto fino e comprido (linha de 14 px) que seria cortado.
  const line = Array.from({ length: 14 }, (_, i) => [i + 1, 10]);
  const f = photoFrame(photo(16, 12, [...rect(1, 4, 1, 4), ...line]), 16, 12);
  assert.deepEqual(round(f), { cx: 8, cy: 6, side: 15.4 });
});

test('foto branca, quase branca ou transparente não tem produto', () => {
  assert.equal(photoFrame(photo(3, 3), 3, 3), null);
  const noise = photo(3, 3); noise.set([245, 250, 248, 255], 4);
  assert.equal(photoFrame(noise, 3, 3), null);
  const clear = photo(3, 3); clear.set([0, 0, 0, 0], 4);
  assert.equal(photoFrame(clear, 3, 3), null);
});
