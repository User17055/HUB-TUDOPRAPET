"""Package the existing delivery game and the Night Run presentation as one offline HTML."""
from pathlib import Path

HERE = Path(__file__).resolve().parent
SOURCE = Path.home() / 'Downloads' / 'Entrega_Maluca.html'
base = HERE / 'base.html'
if not base.exists():
    base.write_text(SOURCE.read_text(encoding='utf-8'), encoding='utf-8')
html = base.read_text(encoding='utf-8')
html = html.replace('<title>Entrega Maluca</title>', '<title>Entrega Maluca — Night Run</title>')
html = html.replace('</style>', '\n' + (HERE / 'night-run.css').read_text(encoding='utf-8') + '\n</style>', 1)
html = html.replace('ctx.fillText(', 'paintText(')
html = html.replace('if(!g.over)update(dt)', 'if(!g.over&&!g.paused)update(dt)')
html = html.replace('renderMenu();requestAnimationFrame(loop);', (HERE / 'night-run.js').read_text(encoding='utf-8'))
html = html.replace('<canvas id="c"></canvas>', '<canvas id="c" role="img" aria-label="Corrida urbana. Use A e D para pilotar, W para nitro e Escape para pausar. No celular, arraste a moto."></canvas>')
(HERE / 'Entrega_Maluca_Night_Run.html').write_text(html, encoding='utf-8')
print('Built Entrega_Maluca_Night_Run.html')
