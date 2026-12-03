"""Browser checks against a staged build, with synthetic data and every API mocked."""
from functools import partial
from http.server import SimpleHTTPRequestHandler, ThreadingHTTPServer
import json
from pathlib import Path
import re
import sys
import threading
from urllib.parse import urlparse
from playwright.sync_api import sync_playwright, expect

dist=Path(sys.argv[1]).resolve()
artifacts=Path(sys.argv[2]).resolve()
artifacts.mkdir(parents=True,exist_ok=True)
state={'authenticated':True,'refreshed':False}
tax={'tax_regime':'real','tax_rate':None,'pis_cofins':9.25,'icms':18.0}
companies=[{'id':i,'name':name,'short':short,'color':'#15905a','logo_url':None,'connected':True,'via_concilia':False,'tax':tax} for i,name,short in [(1,'Empresa de teste','ET'),(2,'Segunda empresa','SE')]]
product={'id':1,'company_id':1,'sku':'OP1','title':'Produto de teste','cost':132.0,'extra_cost':5.0,'listings':1,'monofasico':True,'icms':True}

def profit():
    sales=[]
    for ref,at in [('ANTIGA','2026-11-28 08:00:00'),('RECENTE','2026-11-30 10:00:00'),('MEIO','2026-11-29 09:00:00')]+([('SYNC','2026-11-30 12:00:00')] if state['refreshed'] else []):
        sales.append({'id':ref,'order_ref':ref,'company_id':1,'sold_at':at,'customer':'Cliente de teste','channel':'Coleta / agência' if ref=='MEIO' else 'Full','tags':[],
            'items':[{'name':'Produto de teste','qty':1,'item_id':'MLBTEST','purchase_cost':132.0,'operational_cost':5.0,'cost':137.0}],
            'revenue':150.0,'purchase_cost':132.0,'operational_cost':5.0,'cost':137.0,'fee':0.0,'shipping':0.0,'freight':0.0,'tax':3.24,'profit':9.76,'margin':6.51,'missing_cost':0,'ml_pending':False})
    n=len(sales)
    totals={k:round(sum(x[k] for x in sales),2) for k in ['revenue','purchase_cost','operational_cost','cost','fee','shipping','freight','tax','profit']}
    totals.update(orders=n,margin=6.51,ml_pending=0,missing_cost_products=0,cancelled=0,icms_debit=27*n,icms_credit=23.76*n,icms_balance=round(3.24*n,2))
    p={'code':'OP1','name':'Produto de teste','item_id':'MLBTEST','abc':'A','units':n,'orders':n,'companies':[1],'channels':['Full'],'missing_cost':False,'margin':6.51,'unit_profit':9.76,**{k:totals[k] for k in ['revenue','purchase_cost','operational_cost','cost','fee','shipping','tax','profit']}}
    return {**tax,'totals':totals,'products':[p],'sales':sales,'channels':[{'channel':c,'revenue':150.0,'orders':1,'profit':9.76,'margin':6.51} for c in ('Full','Coleta / agência')],'ml_connected':True,'ml_orders_synced_at':'2026-11-30 12:00:00','tax_configured':True}

listing={'company_id':1,'item_id':'MLBTEST','variation_id':'','title':'Anúncio de teste','sku':'OP1','price':150.0,'available_quantity':10,'status':'active','listing_type':'gold_pro','logistic_type':'fulfillment','catalog_listing':0,'permalink':None,'thumbnail':None,
    'product_id':1,'product_name':'Produto de teste','product_sku':'OP1','product_cost':132.0,'product_extra':5.0,'units_per_sale':1.0,'link_source':'manual','sold_30d':3,'revenue_30d':450.0,'sale_purchase_cost':132.0,'sale_operational_cost':5.0,'sale_cost':137.0,
    'components':[{'product_id':1,'name':'Produto de teste','sku':'OP1','cost':137.0,'purchase_cost':132.0,'operational_cost':5.0,'units':1.0,'monofasico':True,'icms':True}],
    'fee_rate_30d':10.0,'promo':{'price':140.0,'regular_price':150.0,'discount':6.67,'campaigns':[{'type':'DEAL','name':'Festival Pet','ends_at':'2099-12-04T23:59:59'}]}}
plain={**listing,'item_id':'MLBPLAIN','title':'Anúncio sem promoção','logistic_type':'cross_docking','available_quantity':0,'promo':None,'fee_rate_30d':None}

def api(path):
    if path=='/api/auth/status':return {'authenticated':state['authenticated'],'email':'qa@example.invalid','csrf':'synthetic'}
    if path=='/api/auth/login':state['authenticated']=True;return {'ok':True}
    if path=='/api/integrations':return {'configured':True,'companies':companies}
    if path=='/api/sync-cursor':return {'cursor':'updated' if state['refreshed'] else 'initial'}
    if path=='/api/profit':return profit()
    if path=='/api/hub-products':return {'items':[product]}
    if path=='/api/ml/listings':return {'items':[listing,plain],'photos_missing':0,'totals':{'listings':2,'linked':2,'unlinked':0,'promo':1},'ml_connected':True,'promos_synced_at':'2026-11-30 12:00:00','listings_synced_at':'2026-11-30 12:00:00'}
    if path=='/api/ml/full':return {'items':[{**listing,'available':10,'unit_purchase_cost':132.0,'unit_operational_cost':5.0,'unit_cost':137.0,'stock_purchase_cost':1320.0,'stock_operational_cost':50.0,'stock_cost':1370.0,'sale_value':1500.0}],
        'totals':{'listings':1,'units':10,'stock_purchase_cost':1320.0,'stock_operational_cost':50.0,'stock_cost':1370.0,'sale_value':1500.0,'without_cost':0},'ml_connected':True}
    if path=='/api/dre':
        t=profit()['totals'];return {'lines':{**t,'net_revenue':round(t['revenue']-t['tax'],2),'gross_profit':t['profit'],'expenses':[],'expenses_total':0.0,'result':t['profit']},'expenses':[],'ml_connected':True,'missing_cost_products':0}
    if path=='/api/ml/receivables':return {'items':[{'company_id':1,'payment_id':'PAY','ref':'RECENTE','sold_at':'2026-11-30 10:00:00','buyer':'Cliente de teste','items':['Produto de teste'],'kind':'sale','gross':150.0,'deductions':0.0,'net':150.0,'release_at':'2026-11-30','status':'released'}],
        'totals':{'released':150.0,'released_count':1,'pending':0.0,'pending_count':0,'unconfirmed_count':0},'pending_all':{'amount':0.0,'count':0,'next_7_days':0},'ml_connected':True}
    if path=='/api/settings/reports':return {'daily':True,'weekly':True,'time':'08:00','numbers':[{'name':'Financeiro','phone':'5511900000000'}],'phone_number_id':'123456','waba_id':'654321','has_token':True,'pdfs':{'daily':'https://hub.example.invalid/api/relatorios/diario.pdf','weekly':'https://hub.example.invalid/api/relatorios/semanal.pdf'},'previews':{'daily':'*Bom dia, Financeiro.*\n\nOntem, *terça-feira, 01/12*, tivemos *8 vendas*.\n\nFaturamento: *R$ 1.580,40*\n\n*Descontos*\nTarifas: *R$ 210,00*\nFrete: *R$ 180,00*\nImpostos: *R$ 95,00*\nCusto dos produtos: *R$ 620,00 (7 sem custo)*\n\n*Faturamento líquido: R$ 475,40*\n\nO *relatório completo* está no botão abaixo.','weekly':'*Bom dia, Financeiro.*\n\nNa semana de *23/11 a 29/11*, tivemos *12 vendas*.\n\nFaturamento: *R$ 900,00*\n(6,2% acima da semana anterior)'},'log':[{'kind':'daily','ref_date':'2026-12-01','phone':'5511900000000','name':'Financeiro','sent':True,'error':None,'tried_at':'2026-12-02 08:00:10'},{'kind':'weekly','ref_date':'2026-11-29','phone':'5511900000000','name':'Financeiro','sent':False,'error':'O modelo ainda não existe ou não foi aprovado pela Meta.','tried_at':'2026-11-30 08:00:10'}]}
    if path=='/api/settings/reports/templates':return {'status':{'daily':'APPROVED','weekly':'PENDING'}}
    if path=='/api/settings/reports/send':return {'results':[{'phone':'5511900000000','name':'Financeiro','error':None}]}
    raise AssertionError('Unmocked API request: '+path)

class Quiet(SimpleHTTPRequestHandler):
    def log_message(self,*args):pass

server=ThreadingHTTPServer(('127.0.0.1',0),partial(Quiet,directory=str(dist)))
threading.Thread(target=server.serve_forever,daemon=True).start()
base=f'http://127.0.0.1:{server.server_port}'
errors=[]

with sync_playwright() as p:
    executables=list(Path('/opt/concilia/browsers').glob('chromium-*/**/chrome'))
    browser=p.chromium.launch(executable_path=str(executables[0]) if executables else None,headless=True,args=['--no-sandbox'])
    def context():
        ctx=browser.new_context(viewport={'width':1440,'height':1000},locale='pt-BR',timezone_id='America/Sao_Paulo',reduced_motion='reduce',accept_downloads=True)
        # Accelerate the existing 20s polling interval only; never contact the live APIs.
        ctx.add_init_script('const interval=window.setInterval;window.setInterval=(fn,ms,...args)=>interval(fn,ms===20000?200:ms,...args);')
        def route(r):
            path=urlparse(r.request.url).path
            if path.startswith('/api/'):
                r.fulfill(status=200,content_type='application/json',body=json.dumps(api(path)))
            elif r.request.url.startswith(base):r.continue_()
            else:r.abort()
        ctx.route('**/*',route)
        return ctx
    ctx=context();page=ctx.new_page();page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(base+'/?integration=mercadolivre&connected=1')
    expect(page.get_by_role('heading',name=re.compile('^Dashboard'))).to_be_visible()
    assert 'integration=' not in page.url
    assert page.locator('header').get_by_role('listbox').count()==0 and not page.locator('.header-company').is_visible()
    switch=page.locator('aside').get_by_role('button',name=re.compile('^Trocar empresa'));switch.click()
    options=page.get_by_role('listbox',name='Empresa');expect(options.get_by_role('option')).to_have_count(3);page.wait_for_timeout(300)
    page.screenshot(path=str(artifacts/'company-switch.png'))
    for o in options.get_by_role('option').all():
        box=o.bounding_box();assert page.evaluate('([x,y])=>!!document.elementFromPoint(x,y).closest("[role=option]")',[box['x']+box['width']-6,box['y']+box['height']/2]),'Company menu is cut off.'
    page.keyboard.press('Escape');expect(options).to_have_count(0)
    original=switch.get_attribute('aria-label');switch.click();options.get_by_role('option').filter(has_text='Segunda empresa').click()
    expect(switch).to_have_attribute('aria-label','Trocar empresa: Segunda empresa');expect(options).to_have_count(0)
    switch.click();options.get_by_role('option').filter(has_text=original.split(': ')[1]).click();expect(switch).to_have_attribute('aria-label',original)
    recent=page.get_by_role('region',name='Últimas vendas',exact=True)
    expect(recent.get_by_role('row').nth(1)).to_contain_text('#RECENTE')
    expect(recent.get_by_role('columnheader',name='OPERACIONAL',exact=True)).to_be_visible()
    expect(recent.get_by_role('row').nth(1)).to_contain_text(re.compile(r'5,00'))
    page.screenshot(path=str(artifacts/'dashboard.png'),full_page=True)
    page.get_by_role('button',name='Por período',exact=True).click()
    period=page.locator('.period-picker .date-field');calendar=page.locator('.date-popover:popover-open')
    period.click();page.keyboard.press('Escape');expect(calendar).to_have_count(0)
    period.click();calendar.get_by_role('button',name='Mês anterior').click()
    days=calendar.locator('[data-day]:not(.other)')
    last,first=days.nth(9).get_attribute('data-day'),days.nth(2).get_attribute('data-day')
    days.nth(9).click();expect(calendar).to_contain_text('escolha a data final')
    with page.expect_request(lambda r:f'from={first}' in r.url and f'to={last}' in r.url):days.nth(2).click()
    br=lambda d:'/'.join(reversed(d.split('-')))
    expect(period).to_have_text(f'{br(first)} – {br(last)}');expect(calendar).to_have_count(0)
    page.get_by_role('button',name='Por mês',exact=True).click()

    def navigate(name):
        page.locator('aside').get_by_role('button',name=name,exact=True).click()
        expect(page.get_by_role('heading',name=re.compile('^'+re.escape(name if name!='DRE' else 'DRE simplificado')))).to_be_visible()
    navigate('Vendas')
    table=page.locator('.sales-table')
    expect(table.get_by_role('columnheader',name='OPERACIONAL',exact=True)).to_be_visible()
    expect(table.get_by_role('row').nth(1)).to_contain_text('#RECENTE')
    expect(table.get_by_role('row').nth(1)).to_contain_text('137,00')
    with page.expect_download() as dl:page.get_by_role('button',name='Excel',exact=True).click()
    csv=Path(dl.value.path()).read_text(encoding='utf-8-sig')
    assert 'Custo operacional' in csv and '"5,00"' in csv and '"137,00"' in csv
    page.screenshot(path=str(artifacts/'sales.png'),full_page=True)
    page.get_by_role('button',name='Coleta / agência',exact=True).click()
    expect(table.locator('tbody tr')).to_have_count(1)
    expect(table.locator('tbody tr')).to_contain_text('#MEIO')
    expect(page.locator('.channel-chips > div')).to_have_count(1)
    navigate('Curva ABC');expect(page.get_by_role('columnheader',name='OPERACIONAL',exact=True)).to_be_visible()
    navigate('Anúncios');expect(page.get_by_role('columnheader',name='OPERACIONAL',exact=True)).to_be_visible()
    listings=page.locator('.listings-table tbody tr')
    expect(listings.first).to_contain_text('5,00')
    for text in ['−7% até 04/12','140,00','150,00']:expect(listings.first).to_contain_text(text)
    expect(listings.first.locator('.ml-tag.promo')).to_have_attribute('title','Festival Pet · até 04 de dez')
    page.screenshot(path=str(artifacts/'listings.png'),full_page=True)
    page.get_by_role('button',name='Em promoção',exact=True).click()
    expect(listings).to_have_count(1);expect(listings).to_contain_text('MLBTEST')
    page.get_by_role('button',name='Todos',exact=True).click()
    page.get_by_role('button',name='Coleta / agência',exact=True).click()
    expect(listings).to_have_count(1);expect(listings).to_contain_text('MLBPLAIN')
    page.get_by_role('button',name='Full',exact=True).click()
    expect(listings).to_have_count(1);expect(listings).to_contain_text('MLBTEST')
    page.get_by_role('button',name='Calcular lucro de Anúncio de teste',exact=True).click()
    expect(page.get_by_role('heading',name=re.compile('^Calculadora'))).to_be_visible()
    expect(page.get_by_label('Preço de venda (R$)')).to_have_value('140')
    expect(page.locator('.calc-result')).to_contain_text('-R$ 12,44')
    page.get_by_label('Preço de venda (R$)').fill('200')
    expect(page.locator('.calc-result')).to_contain_text('R$ 30,76')
    page.screenshot(path=str(artifacts/'calculator.png'),full_page=True)
    page.get_by_label('Custo de compra (R$)').fill('abc')
    expect(page.locator('.flow-inline-error')).to_be_visible()
    navigate('Inventário Full');expect(page.get_by_role('columnheader',name='OPERACIONAL/UN.',exact=True)).to_be_visible()
    expect(page.locator('.full-table tbody tr').first).to_contain_text('50,00')
    navigate('Produtos');expect(page.get_by_role('columnheader',name='OPERACIONAL/UN.',exact=True)).to_be_visible()
    navigate('DRE');expect(page.locator('.dre-table')).to_contain_text('Custo operacional das vendas')
    expect(page.locator('.dre-table')).to_contain_text('15,00')
    category=page.get_by_role('combobox',name='Categoria');category.click();category.fill('alu')
    page.keyboard.press('ArrowDown');page.keyboard.press('Enter');expect(category).to_have_value('Aluguel')
    assert page.locator('input[type=date],datalist').count()==0
    navigate('Recebimentos');expect(page.get_by_role('columnheader',name='OPERACIONAL',exact=True)).to_be_visible()
    expect(page.locator('.receivables-table tbody tr').first).to_contain_text('5,00')
    expect(page.locator('.receivables-table tbody tr').first).to_contain_text('150,00')
    page.locator('aside').get_by_role('button',name='Configurações',exact=True).click()
    expect(page.get_by_role('heading',name=re.compile('^Contas'))).to_be_visible()
    sections=page.get_by_role('navigation',name='Seções de Configurações')
    page.wait_for_timeout(500)
    assert sections.bounding_box()['x']>=page.locator('aside').bounding_box()['width'] and page.locator('main').bounding_box()['x']>=sections.bounding_box()['x']+sections.bounding_box()['width']
    page.screenshot(path=str(artifacts/'settings.png'))
    expect(page.locator('.tax-company-card, .reports')).to_have_count(0);expect(page.locator('.settings-nav')).not_to_contain_text('Todas as empresas')
    assert page.locator('aside').bounding_box()['width']<=80
    size=page.viewport_size;page.set_viewport_size({'width':1030,'height':640})
    assert page.locator('aside nav').evaluate('n=>n.scrollHeight<=n.clientHeight+1'),'Settings rail hides icons at 640px.'
    for section in ('Impostos','Relatórios','Contas'):
        sections.get_by_role('button',name=section).click();expect(page.locator('.page-heading h1')).to_contain_text(section)
        assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),f'{section} overflows at 1030px.'
        page.wait_for_timeout(700);page.screenshot(path=str(artifacts/f'settings-1030-{section}.png'))
    page.set_viewport_size(size)
    search=page.get_by_label('Pesquisar configurações');search.fill('whatsapp')
    expect(sections.get_by_role('button')).to_have_text(['Relatórios']);search.fill('xyz');expect(sections).to_contain_text('Nada encontrado')
    search.fill('icms');search.press('Enter');expect(page.get_by_role('heading',name=re.compile('^Impostos'))).to_be_visible();expect(sections.get_by_role('button')).to_have_count(3)
    page.get_by_role('button',name='Voltar',exact=True).click();
    page.wait_for_timeout(120);page.screenshot(path=str(artifacts/'settings-closing.png'))
    expect(page.locator('.settings-nav')).to_be_hidden();page.wait_for_timeout(500)
    size=page.viewport_size;page.set_viewport_size({'width':1366,'height':650});page.wait_for_timeout(300)
    assert page.locator('aside nav').evaluate('n=>n.scrollHeight<=n.clientHeight+1'),'Sidebar hides items at 650px.'
    assert not page.locator('aside').evaluate("a=>[...a.querySelectorAll('*')].some(n=>/auto|scroll/.test(getComputedStyle(n).overflowY)&&n.scrollHeight>n.clientHeight+1)"),'Unexpected scrollbar in the sidebar.'
    page.set_viewport_size(size);page.wait_for_timeout(300)
    active,mark=page.locator('aside nav button.active').bounding_box(),page.locator('.nav-mark').bounding_box()
    assert abs(active['y']-mark['y'])<2 and abs(active['width']-mark['width'])<2,'Active mark is off after leaving settings.'
    assert page.locator('aside').bounding_box()['width']==244
    page.locator('aside').get_by_role('button',name='Configurações',exact=True).click()
    page.wait_for_timeout(120);page.screenshot(path=str(artifacts/'settings-opening.png'))
    sections.get_by_role('button',name='Impostos').click();expect(page.locator('.integration-card')).to_have_count(0)
    page.locator('.tax-company-card').first.click()
    expect(page.get_by_role('heading',name='1. Imposto geral da Empresa de teste',exact=True)).to_be_visible()
    sections.get_by_role('button',name='Relatórios').click()
    reports=page.locator('.reports')
    expect(reports.get_by_label('WhatsApp com DDD')).to_have_value('(11) 90000-0000')
    expect(reports.locator('.report-log')).to_contain_text('não foi aprovado')
    expect(reports.get_by_role('link',name='Abrir relatório')).to_have_attribute('href','https://hub.example.invalid/api/relatorios/diario.pdf')
    expect(reports.locator('.report-chat strong')).to_have_text(['Bom dia, Financeiro.','terça-feira, 01/12','8 vendas','R$ 1.580,40','Descontos','R$ 210,00','R$ 180,00','R$ 95,00','R$ 620,00 (7 sem custo)','Faturamento líquido: R$ 475,40','relatório completo']);reports.locator('.report-preview').screenshot(path=str(artifacts/'report-preview.png'))
    reports.get_by_role('button',name='Adicionar número').click()
    reports.get_by_label('WhatsApp com DDD').nth(1).fill('11911112222')
    reports.get_by_role('switch',name='Fechamento da semana').uncheck()
    with page.expect_request(lambda r:r.url.endswith('/settings/reports') and r.method=='POST') as saved:reports.get_by_role('button',name='Salvar relatórios').click()
    sent=saved.value.post_data_json
    assert sent['weekly'] is False and sent['token']=='' and [n['phone'] for n in sent['numbers']]==['(11) 90000-0000','11911112222'],sent
    expect(reports).to_contain_text('Relatórios salvos.')
    reports.get_by_role('button',name='Criar ou verificar modelos').click();expect(reports).to_contain_text('em análise na Meta')
    reports.get_by_role('button',name='Semanal',exact=True).click();expect(reports.locator('.report-chat')).to_contain_text('R$ 900,00');expect(reports.get_by_role('link',name='Abrir relatório')).to_have_attribute('href','https://hub.example.invalid/api/relatorios/semanal.pdf')
    with page.expect_request(lambda r:r.url.endswith('/settings/reports/send') and r.post_data_json=={'kind':'weekly'}):reports.get_by_role('button',name='Enviar agora para 1 número').click()
    expect(reports).to_contain_text('Financeiro: enviado');expect(reports.locator('.profit-alerts')).to_be_in_viewport()
    reports.screenshot(path=str(artifacts/'reports.png'))
    page.set_viewport_size({'width':390,'height':844});reports.screenshot(path=str(artifacts/'reports-mobile.png'));page.set_viewport_size({'width':1440,'height':900})
    navigate('Dashboard')
    state['refreshed']=True
    expect(page.locator('.recent-sales tbody tr').first).to_contain_text('#SYNC',timeout=10000)
    page.set_viewport_size({'width':390,'height':844})
    expect(page.get_by_role('heading',name=re.compile('^Dashboard'))).to_be_visible()
    page.screenshot(path=str(artifacts/'dashboard-mobile.png'),full_page=True)
    expect(page.locator('.header-company')).to_be_visible();page.get_by_role('button',name='Abrir menu',exact=True).click()
    switch=page.locator('aside').get_by_role('button',name=re.compile('^Trocar empresa'));page.wait_for_timeout(350);switch.click();page.wait_for_timeout(300);page.screenshot(path=str(artifacts/'company-switch-mobile.png'))
    assert switch.bounding_box()['x']+switch.bounding_box()['width']<=page.get_by_role('button',name='Fechar menu',exact=True).bounding_box()['x'],'Company button touches the close button.'
    page.get_by_role('option').filter(has_text='Segunda empresa').click();expect(page.locator('.header-company')).to_have_text('Segunda empresa');expect(page.locator('aside.open')).to_have_count(0)
    for width in (900,390):
        page.set_viewport_size({'width':width,'height':844})
        for name in ['Dashboard','Vendas','Curva ABC','Recebimentos','DRE','Produtos','Anúncios','Inventário Full','Calculadora','Configurações','Vendas']:
            page.get_by_role('button',name='Abrir menu',exact=True).click()
            page.locator('aside').get_by_role('button',name=name,exact=True).click()
            expect(page.locator('.page-heading h1')).to_contain_text('Contas' if name=='Configurações' else name)
            assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),f'{name} overflows at {width}px.'
            if name=='Configurações':
                for section in ('Impostos','Relatórios'):
                    sections.get_by_role('button',name=section).click();expect(page.locator('.page-heading h1')).to_contain_text(section)
                    if section=='Relatórios':expect(page.locator('.reports-form')).to_be_visible()
                    assert page.evaluate('document.documentElement.scrollWidth<=innerWidth+1'),f'{section} overflows at {width}px.'
                page.screenshot(path=str(artifacts/f'settings-{width}.png'))
    expect(page.locator('.sales-table td[data-label="Operacional"]').first).to_be_visible()
    page.screenshot(path=str(artifacts/'sales-mobile.png'),full_page=True)
    ctx.close()

    state['authenticated']=False
    ctx=context();page=ctx.new_page();page.on('pageerror',lambda e:errors.append(str(e)))
    page.goto(base+'/')
    page.get_by_label('E-mail',exact=True).fill('qa@example.invalid')
    page.get_by_label('Senha',exact=True).fill('synthetic-test-password')
    page.get_by_role('button',name='Entrar no Hub',exact=True).click()
    expect(page.get_by_role('heading',name=re.compile('^Dashboard'))).to_be_visible()
    expect(page.get_by_role('region',name='Últimas vendas',exact=True)).to_be_visible()
    ctx.close();browser.close()
server.shutdown()
assert not errors,'Browser errors: '+repr(errors)
print(json.dumps({'state':'browser_checks_passed','checks':['dashboard entry','OAuth return','latest sales order','sales operational cost','CSV costs','ABC','listings','Full','products','DRE','receipts','promotions','shipping filter','period calendar','category suggestions','calculator','settings menu','reports','sync refresh','mobile','login entry'],'artifacts':str(artifacts)},ensure_ascii=False))
