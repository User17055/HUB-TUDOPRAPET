"""Exercise the standalone game in Chromium, including existing special delivery rules."""
from pathlib import Path
import json
from playwright.sync_api import sync_playwright, expect

HERE = Path(__file__).resolve().parent
QA = HERE / 'qa'
QA.mkdir(exist_ok=True)
errors = []
with sync_playwright() as p:
    browser = p.chromium.launch(headless=True)
    page = browser.new_page(viewport={'width':1440, 'height':1000}, device_scale_factor=1)
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.goto((HERE / 'Entrega_Maluca_Night_Run.html').as_uri())
    expect(page.locator('#cards .go')).to_have_count(7)
    expect(page.locator('#menu svg')).not_to_have_count(0)
    page.wait_for_timeout(750)
    page.screenshot(path=str(QA/'garagem-desktop.png'),full_page=True,animations='disabled')
    page.locator('#tabO').click()
    expect(page.locator('#garage-title')).to_have_text('Prepare sua máquina')
    before=page.evaluate('save.money')
    page.locator('#cards button:not([disabled])').first.click()
    assert page.evaluate('save.money') < before
    expect(page.locator('.toast')).to_be_visible()
    page.locator('#tabE').click()
    page.locator('#cards .go').first.click()
    expect(page.locator('#gw')).to_be_visible()
    page.keyboard.down('d')
    page.wait_for_timeout(150)
    page.keyboard.up('d')
    assert page.evaluate('g.x') > 180
    page.keyboard.down('w')
    page.wait_for_timeout(200)
    assert page.evaluate('g.tbOn && NR.particles.length>0')
    page.keyboard.up('w')
    page.locator('#nr-pause').click()
    expect(page.locator('#pause-overlay')).to_be_visible()
    distance=page.evaluate('g.d')
    page.wait_for_timeout(120)
    assert page.evaluate('g.d') == distance
    page.locator('#nr-resume').click()
    expect(page.locator('#pause-overlay')).to_be_hidden()
    page.evaluate('requestAnimationFrame=()=>0')
    page.wait_for_timeout(40)
    page.evaluate('''() => {
      g.paused=false;g.d=800;g.x=177;g.inv=0;g.shake=0;g.hearts=3;g.rain=1;g.tbOn=true;g.tb=.72;
      g.maps=[{t:'rua',wy:0,len:5500,done:false,bd:[]}];g.obs=[{t:'cone',wy:1100,x:260},{t:'cone',wy:1230,x:260},{t:'hole',wy:1000,x:110},{t:'blitz',wy:1430,x:120}];
      g.rv={wy:1010,x:215,fin:false};NR.speed=164;draw();
    }''')
    page.screenshot(path=str(QA/'corrida-desktop.png'),animations='disabled')
    # Every cargo still starts, renders its SVG, and retains its own simulation.
    for cargo in ['ice','ele','fri','spk','bal','bol','mys']:
        page.evaluate('''id => {start(CARGO.find(c=>c.id===id));g.nomap=true;g.maps=[];g.obs=[];update(1);g.paused=true;draw()}''',cargo)
        assert page.evaluate('g && !g.over && Number.isFinite(g.x)')
    # Minigame transitions and SVGs remain operational.
    page.evaluate("start(CARGO.find(c=>c.id==='bol'));startPlank();g.paused=true;draw()")
    assert page.evaluate("g.ph==='plank'")
    page.screenshot(path=str(QA/'travessia.png'),animations='disabled')
    page.evaluate("start(CARGO.find(c=>c.id==='ele'));g.lava={m:{wy:100,len:220},st:[{x:180,y:450},{x:220,y:300}],i:0,px:180,py:545,tx:180,ty:545,t:0,fail:0,win:0};g.paused=true;draw()")
    page.screenshot(path=str(QA/'lava.png'),animations='disabled')
    page.evaluate("start(CARGO.find(c=>c.id==='fri'));startQuiz();g.paused=true;draw()")
    expect(page.locator('#quiz')).to_be_visible()
    expect(page.locator('#copface svg')).to_have_count(1)
    page.screenshot(path=str(QA/'blitz.png'),animations='disabled')
    page.evaluate("closeQuiz();start(CARGO.find(c=>c.id==='ele'));g.paused=true;startToll({t:'toll',wy:1000,x:180});draw()")
    expect(page.locator('#copface svg')).to_have_count(1)
    page.evaluate("closeQuiz();g.tollMode=0;g.maps=[];g.obs=[{t:'br',wy:g.d+40,len:450,cr:[{wy:g.d+200,s:1}]}];draw()")
    page.evaluate("closeQuiz();start(CARGO.find(c=>c.id==='bol'));g.paused=true;finish(true)")
    expect(page.locator('#res')).to_be_visible()
    page.locator('#rb').click()
    expect(page.locator('#menu')).to_be_visible()
    # No emoji remains in rendered DOM text; icons are actual SVG nodes.
    assert not page.evaluate("/[\\u{1F000}-\\u{1FAFF}\\u2600-\\u27BF]/u.test(document.body.innerText)")
    mobile=browser.new_context(viewport={'width':390,'height':844},is_mobile=True,has_touch=True,device_scale_factor=2)
    mp=mobile.new_page()
    mp.on('pageerror',lambda e:errors.append('mobile: '+str(e)))
    mp.goto((HERE / 'Entrega_Maluca_Night_Run.html').as_uri())
    expect(mp.locator('#cards .go')).to_have_count(7)
    assert mp.evaluate('document.documentElement.scrollWidth<=innerWidth')
    mp.wait_for_timeout(750)
    mp.screenshot(path=str(QA/'garagem-mobile.png'),full_page=True,animations='disabled')
    mp.locator('#cards .go').nth(2).click()
    mp.locator('#tbtn').dispatch_event('pointerdown',{'pointerId':1,'pointerType':'touch','clientX':40,'clientY':700})
    mp.wait_for_timeout(100)
    assert mp.evaluate('g.tbOn')
    mp.locator('#tbtn').dispatch_event('pointerup',{'pointerId':1,'pointerType':'touch'})
    mp.evaluate('requestAnimationFrame=()=>0')
    mp.wait_for_timeout(40)
    mp.evaluate('''() => {g.paused=false;g.d=650;g.x=175;g.inv=0;g.tbOn=false;g.rain=1;g.maps=[];g.obs=[{t:'cone',wy:1000,x:250},{t:'blitz',wy:1400,x:120}];NR.speed=98;draw()}''')
    mp.screenshot(path=str(QA/'corrida-mobile.png'),animations='disabled')
    # Reduced-motion and light graphics have separate working presentation paths.
    mp.emulate_media(reduced_motion='reduce')
    mp.reload()
    expect(mp.locator('#cards .go')).to_have_count(7)
    mp.locator('#nr-quality').select_option('low')
    mp.locator('#cards .go').first.click()
    mp.evaluate('g.paused=true;g.tbOn=true;update(1);draw()')
    assert mp.evaluate("NR.reduced && NR.quality==='low' && NR.particles.length===0")
    assert page.evaluate('Object.values(svgImages).every(i=>i.complete&&i.naturalWidth>0)')
    assert not errors, errors
    browser.close()
print(json.dumps({'status':'passed','checks':['seven cargo types','keyboard steering','nitro particles','pause/resume','workshop purchase','SVG DOM','bridge','lava','police quiz','finish/garage','mobile touch nitro','responsive width','reduced motion','low graphics'],'browser_errors':errors},indent=2))
