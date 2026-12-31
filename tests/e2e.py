#!/usr/bin/env python3
"""Tests de parcours de Bâtons dans un vrai navigateur (Chromium, via Playwright).

    pip install playwright && playwright install chromium
    python3 tests/e2e.py

Démarre le serveur PHP intégré sur une base neuve, joue les parcours principaux, puis vérifie la mise en page
(aucun débordement horizontal de 320 px à l'écran d'ordinateur, en clair et en sombre) et l'absence d'erreurs
JavaScript ou de violations de la politique de sécurité (CSP). Code de sortie non nul en cas d'échec.
"""
import os, re, shutil, socket, subprocess, sys, tempfile, time, traceback
from datetime import datetime, timedelta
from playwright.sync_api import sync_playwright

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
failures = []
console_errors = []


def free_port():
    s = socket.socket(); s.bind(('127.0.0.1', 0)); p = s.getsockname()[1]; s.close(); return p


def check(cond, what):
    if not cond:
        failures.append(what)
        print('  ÉCHEC :', what)


def step(name):
    def deco(fn):
        def run(*a):
            print('•', name)
            try:
                fn(*a)
            except Exception as e:  # noqa
                failures.append(f'{name} : {e}')
                print('  ERREUR :', e)
                traceback.print_exc(limit=2)
        return run
    return deco


def main():
    global DATA
    data = DATA = tempfile.mkdtemp(prefix='batons-e2e-')
    port = free_port()
    base = f'http://127.0.0.1:{port}/'
    env = dict(os.environ, BATONS_DATA_DIR=data, BATONS_AUTH='none', BATONS_TIMEZONE='Europe/Paris',
               BATONS_HTTP_FIXTURES=os.path.join(ROOT, 'tests/fixtures.php'))
    srv = subprocess.Popen(['php', '-S', f'127.0.0.1:{port}', '-t', os.path.join(ROOT, 'app/public')],
                           env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    try:
        for _ in range(50):
            try:
                socket.create_connection(('127.0.0.1', port), 0.2).close(); break
            except OSError:
                time.sleep(0.1)
        with sync_playwright() as p:
            browser = p.chromium.launch()
            ctx = browser.new_context(viewport={'width': 402, 'height': 874}, is_mobile=True, has_touch=True,
                                      accept_downloads=True)
            page = ctx.new_page()
            page.on('console', lambda m: m.type == 'error' and 'Failed to load resource' not in m.text
                    and console_errors.append(m.text))
            page.on('pageerror', lambda e: console_errors.append(str(e)))
            # Ressources en erreur (hors vignettes de catalogue, absentes des réponses figées des tests).
            page.on('response', lambda r: r.status >= 400 and r.request.resource_type != 'document'
                    and 'r=thumb' not in r.url and 'r=poster' not in r.url
                    and console_errors.append(f'{r.status} {r.url}'))
            run_flows(page, base)
            run_layout(browser, base)
            browser.close()
    finally:
        srv.terminate()
        shutil.rmtree(data, ignore_errors=True)

    errs = [e for e in console_errors if 'favicon' not in e]
    check(not errs, 'aucune erreur JavaScript ni violation CSP : ' + '; '.join(errs[:5]))
    print()
    if failures:
        print(f'{len(failures)} échec(s).')
        sys.exit(1)
    print('Tous les parcours passent.')


def create_category(page, base, name, group='', unit='', count_future=None, kind=None, periods=False, hue=None):
    page.goto(base + '?r=category_new')
    page.fill('input[name=label]', name)
    if periods:
        page.check('#f-periods')
    if hue:
        page.click(f'[data-hue="{hue}"]')
    if kind:
        page.check(f'input[name=kind][value={kind}]')
    if group:
        # Groupe existant : choisi dans la liste ; sinon « Nouveau groupe… » et son nom.
        if group in page.locator('[data-group-select] option').all_inner_texts():
            page.select_option('[data-group-select]', label=group)
        else:
            page.select_option('[data-group-select]', '__new')
            page.fill('input[name=group]', group)
    if unit:
        page.fill('input[name=unit]', unit)
    if count_future is not None:
        page.set_checked('#f-future', count_future)
    page.click('.form-actions button.accent')


def run_flows(page, base):
    @step('Créer des catégories et des groupes')
    def categories():
        create_category(page, base, 'Café', 'Maison')
        create_category(page, base, 'Fioul', 'Maison', unit='l')
        create_category(page, base, 'Course', 'Sport')
        page.goto(base)
        check(page.locator('.tile').count() == 3, '3 tuiles sur l\'accueil')
    categories()

    @step('Un appui sur une tuile ajoute un bâton')
    def tap():
        page.goto(base)
        page.locator('.tile', has_text='Café').locator('button.tap').click()
        check('Café' in page.inner_text('.flash'), 'message de confirmation')
        check('1' in page.locator('.tile', has_text='Café').inner_text(), 'compteur du jour à 1')
    tap()

    @step('Bâton à venir : non compté, annoncé comme « Prochain bâton »')
    def future():
        page.goto(base)
        page.locator('.tile', has_text='Fioul').locator('a.more').click()
        check(page.locator('.key-figures').count() == 0, 'saisie détaillée : pas de statistiques sur la page')
        later = (datetime.now() + timedelta(days=2)).strftime('%Y-%m-%dT%H:%M')
        check(not page.locator('input[name=occurred_at]').is_visible(), '« Quand » : date et heure masquées par défaut')
        page.locator('.chip', has_text='Autre date').click()
        page.fill('input[name=occurred_at]', later)
        page.fill('input[name=value]', '1000')
        page.click('form.add-form button.accent')
        page.locator('.flash', has_text='Fioul').wait_for()
        check('#t-' in page.url or page.url.rstrip('/').endswith(base.rstrip('/')) or '?r=' not in page.url, f'retour à l\'accueil ({page.url})')
        page.goto(base + '?r=stats')
        page.locator('.stats-list a', has_text='Fioul').click()
        text = page.inner_text('.key-figures')
        check('prochain bâton' in text.lower(), f'« Prochain bâton » affiché ({page.url} : {text[:120]!r})')
        check('à venir' in page.inner_text('body'), 'étiquette « à venir » dans l\'historique')
    future()

    @step('Saisie détaillée « Hier » et onglet Statistiques par groupe')
    def stats_tab():
        page.goto(base)
        g = page.locator('.group-head', has=page.locator('h2.group')).first
        gname = g.locator('h2.group').inner_text().strip()
        g.locator('a.group-stats').click()
        check('r=stats' in page.url, 'la pastille du groupe ouvre l\'onglet Statistiques')
        opened = page.locator('details.stats-group[open] .sg-name').all_inner_texts()
        check([o.strip().lower() for o in opened] == [gname.lower()], f'seul le groupe choisi est déplié ({opened} / {gname})')
        check(page.locator('.tabbar a[aria-current]', has_text='Statistiques').count() == 1, 'onglet Statistiques actif')
        page.goto(base)
        page.locator('.tile', has_text='Café').locator('a.more').click()
        page.locator('.chip', has_text='Hier').click()
        page.fill('input[name=note]', 'note hier')
        page.click('form.add-form button.accent')
        page.locator('.flash', has_text='Café').wait_for()
        page.goto(base + '?r=timeline&q=note+hier')
        check('Hier' in page.inner_text('main') or 'hier' in page.inner_text('main').lower(), 'bâton daté d\'hier')
    stats_tab()

    @step('Page d\'une catégorie : 5 derniers bâtons + lien vers la Chronologie filtrée')
    def last_events():
        page.goto(base + '?r=stats')
        page.locator('.stats-list a', has_text='Café').click()
        rows = page.locator('#last-title ~ * li, section[aria-labelledby=last-title] li').count()
        check(rows <= 5, f'au plus 5 bâtons ({rows})')
        page.locator('a.stats-link', has_text='Tout l\'historique').click()
        check('r=timeline' in page.url and ('c=' in page.url or 'g=' in page.url), f'Chronologie filtrée ({page.url})')
        check('Café' in page.inner_text('main'), 'bâtons de la catégorie affichés')
    last_events()

    @step('Filtrer la chronologie par groupe')
    def timeline_filter():
        page.goto(base + '?r=timeline')
        page.click('[data-filter-open]')
        page.locator('[data-filter-sheet] [data-group]', has_text='Maison').locator('[data-group-box]').check()
        page.click('[data-filter-sheet] [data-filter-submit]')
        check(re.search(r'[?&]g=\d', page.url) is not None, 'adresse courte avec g=')
        check('Maison' in page.inner_text('.tl-sum'), 'résumé du filtre')
        check(page.locator('.fs-x').count() == 1, 'croix dans la pastille')
        page.click('.fs-x')
        check('Toute la chronologie' in page.inner_text('.tl-sum'), 'filtre effacé')
    timeline_filter()

    @step('Chronologie : recherche dans les notes et période')
    def timeline_search():
        page.goto(base + '?r=timeline')
        page.locator('.events a.icon-btn').first.click()
        page.fill('input[name=note]', 'Vidange à l\'École')
        page.click('button:has-text("Mettre à jour")')
        page.goto(base + '?r=timeline')
        page.click('[data-filter-open]')
        page.fill('[data-filter-sheet] [data-filter-q]', 'ecole')
        page.locator('[data-filter-sheet] .chip', has_text='30 jours').click()
        check(page.inner_text('[data-filter-sheet] [data-filter-submit]') == 'Afficher', 'bouton sans nombre avec une recherche')
        page.click('[data-filter-sheet] [data-filter-submit]')
        check('q=ecole' in page.url and 'p=30' in page.url, 'adresse courte avec q= et p=')
        check(page.locator('.events li').count() == 1, 'un seul bâton trouvé')
        check(page.inner_text('.events mark') == 'École', 'mot surligné malgré l\'accent')
        check('« ecole »' in page.inner_text('.tl-sum') and '30 jours' in page.inner_text('.tl-sum'), 'résumé : recherche et période')
        check('· 2' in page.inner_text('.fs-main'), 'pastille : 2 critères')
        page.click('[data-filter-open]')
        page.locator('[data-filter-sheet] .chip', has_text='Dates').click()
        check(page.locator('[data-filter-sheet] [data-filter-dates]').is_visible(), 'champs de dates affichés')
        page.goto(base + '?r=timeline&p=dates&du=2000-01-02&au=2000-01-01')
        check('Aucun bâton' in page.inner_text('main'), 'intervalle sans bâton')
        page.click('.fs-x')
        check('Toute la chronologie' in page.inner_text('.tl-sum'), 'tout effacé')
    timeline_search()

    @step('Graphique : changer d\'échelle sans remonter en haut')
    def chart_scale():
        page.goto(base + '?r=stats')
        page.locator('.stats-list a', has_text='Fioul').click()
        page.set_viewport_size({'width': 390, 'height': 700})
        page.locator('[data-chart-card]').scroll_into_view_if_needed()
        y = page.evaluate('scrollY')
        page.click('[data-chart-card] .seg a:has-text("12 mois")')
        page.locator('[data-chart-card] .seg a[aria-current]', has_text='12 mois').wait_for()
        check(page.evaluate('scrollY') == y and y > 0, 'la page reste à la même hauteur')
        check('scale=month' in page.url, 'adresse mise à jour')
        page.set_viewport_size({'width': 1280, 'height': 900})
    chart_scale()

    @step('Réorganiser au clavier')
    def reorder():
        page.goto(base + '?r=category_order')
        h = page.locator('li[data-name="Fioul"] [data-handle]')
        h.focus()
        page.keyboard.press('ArrowUp')
        page.locator('[data-order-status]:not(:empty)').wait_for()   # pas de wait_for_function : la CSP interdit eval
        check('Fioul' in page.inner_text('[data-order-status]'), 'déplacement annoncé')
        page.reload()
        names = page.eval_on_selector_all('li[data-id]', 'els => els.map(e => e.dataset.name)')
        check(names.index('Fioul') < names.index('Café'), 'ordre enregistré')
        if page.locator('[data-fold-view]').count():
            page.click('[data-fold-view-btn=groups]')
            check(page.locator('section.order-group.folded').count() > 0, '« Groupes seuls » replie les groupes')
            check(page.locator('section.order-group.folded [data-count]').first.is_visible(), 'nombre de catégories visible sur un groupe plié')
            page.reload()
            check(page.get_attribute('[data-fold-view-btn=groups]', 'aria-pressed') == 'true', 'choix mémorisé')
            page.click('[data-fold-view-btn=all]')
            check(page.locator('section.order-group.folded').count() == 0, '« Tout » déplie les groupes')
    reorder()

    @step('Apparence : style Dégradé appliqué')
    def appearance():
        page.goto(base + '?r=appearance')
        page.click('.app-opt:has-text("Dégradé")')
        page.click('.form-actions button.accent')
        page.goto(base)
        bg = page.evaluate("getComputedStyle(document.querySelector('.grid .tile')).backgroundImage")
        check('gradient' in bg, 'dégradé visible sur les tuiles')
        # Coin : seul le triangle ouvre la page de la catégorie, la partie blanche ajoute un bâton.
        page.goto(base + '?r=appearance')
        page.click('.app-opt:has-text("Coin")')
        page.click('.form-actions button.accent')
        page.set_viewport_size({'width': 390, 'height': 800})
        page.goto(base)
        bb = page.locator('.grid .tile').first.bounding_box()
        hit = lambda dx, dy: page.evaluate(f"document.elementFromPoint({bb['x'] + bb['width'] - dx}, {bb['y'] + dy})?.closest('.more, .tap')?.className")
        check(hit(20, 20) == 'more', 'coin : le triangle ouvre la catégorie')
        check(hit(40, 38) == 'tap', 'coin : la partie blanche ajoute un bâton')
        # Pastille sur téléphone : rond au-dessus du nom, qui garde toute la largeur.
        page.goto(base + '?r=appearance')
        page.click('.app-opt:has-text("Pastille")')
        page.click('.form-actions button.accent')
        page.goto(base)
        t = page.locator('.grid .tile').first
        ic, nm = t.locator('.icon').bounding_box(), t.locator('.name').bounding_box()
        check(nm['y'] >= ic['y'] + ic['height'] - 1, 'pastille : le nom passe sous la pastille')
        page.set_viewport_size({'width': 1280, 'height': 900})
        page.goto(base + '?r=appearance')
        page.click('.app-opt:has-text("Liseré")')
        page.click('.form-actions button.accent')
    appearance()

    @step('Importer (Chronicling) : vérification puis import')
    def import_flow():
        f = tempfile.NamedTemporaryFile('w', suffix='_events_.csv', delete=False)
        f.write('DateTime,Category,Value,Note\n2026-01-10T08:00:00.000Z,Thé,,\n2026-01-11T08:00:00.000Z,Thé,,\n')
        f.close()
        page.goto(base + '?r=import')
        page.click('a.choice-card:has-text("Chronicling")')
        page.set_input_files('[data-file-input]', f.name)
        page.click('button:has-text("Vérifier")')
        check('2' in page.inner_text('.summary'), '2 bâtons annoncés')
        other = page.context.new_page()
        other.goto(base)
        check(other.locator('.tile', has_text='Thé').count() == 0, 'rien importé avant confirmation')
        other.close()
        page.click('button:has-text("Importer 2")')
        page.goto(base)
        check(page.locator('.tile', has_text='Thé').count() == 1, 'catégorie importée')
        os.unlink(f.name)
    import_flow()

    @step('Exporter une catégorie')
    def export():
        page.goto(base + '?r=export')
        page.check('#x-one')
        page.select_option('[data-export-cat]', label='Fioul')
        with page.expect_download() as d:
            page.click('button:has-text("Télécharger")')
        content = open(d.value.path(), encoding='utf-8-sig').read()
        check(content.startswith('date_locale;'), 'en-tête CSV')
        check('Fioul' in content and 'Café' not in content, 'seulement la catégorie choisie')
    export()

    @step('Série : recherche au catalogue, épisode, puis « ▶ épisode suivant »')
    def series():
        create_category(page, base, 'Séries', kind='serie')
        page.goto(base)
        page.locator('.tile', has_text='Séries').locator('a.tap').click()
        page.fill('input[name=q]', 'bear')
        page.press('input[name=q]', 'Enter')
        page.locator('button.work-pick', has_text='The Bear').first.click()
        page.click('button:has-text("J\'ai vu cet épisode")')
        page.goto(base)
        page.locator('.tile', has_text='Séries').locator('a.tap').click()
        nxt = page.locator('button.work-act').first
        check(nxt.count() == 1 and 'E02' in nxt.inner_text(), '« Continuer » propose l\'épisode suivant')
        row = page.locator('.work-list li', has_text='The Bear').first
        check(row.locator('.season-bar i').count() > 1 and row.locator('.season-bar i.seen').count() == 1, '« Continuer » : barre de la saison (1 épisode vu)')
        check('restants' in row.inner_text() or 'dernier épisode' in row.inner_text(), f'« Continuer » : épisodes restants ({row.inner_text()!r})')
        LAYOUT_EXTRA.append(page.url.replace(base, ''))
        nxt.click()
        page.locator('.flash', has_text='The Bear').wait_for()
        check(True, 'épisode suivant enregistré')
        page.goto(base + '?r=links')
        page.check('input[name="links[serie][]"][value=seriebox]')
        page.select_option('select[name=solutions]', 'gamefaqs')
        page.click('.links-form button.accent')
        page.locator('.flash', has_text='Liens enregistrés').wait_for()
        check(page.locator('input[name="links[serie][]"][value=seriebox]').is_checked(), 'Liens des fiches : réglage enregistré')
        page.goto(base)
        page.locator('.tile', has_text='Séries').locator('a.tap').click()
        page.locator('a', has_text='The Bear').first.click()
        labels = page.locator('.ext-links a.ext-link').all_inner_texts()
        check([l.split('\n')[0].strip() for l in labels] == ['TVmaze', 'SerieBox'], f'fiche : catalogue puis SerieBox ({labels})')
        check(page.locator('.ext-links a.ext-link').first.get_attribute('target') == '_blank', 'liens en nouvel onglet')
        check(page.locator('.work-actions .season-bar').count() == 1, 'fiche : barre de la saison sous l\'épisode suivant')
        tc = page.locator('.time-card')
        check(tc.count() == 1 and '1 h' in tc.inner_text() and 'reste' in tc.inner_text(), f'fiche : carte Temps ({tc.inner_text()!r})')
        # Dernier épisode diffusé (S02E10) : la saison 3 annoncée n'est pas proposée, la série est « À jour ».
        page.locator('a', has_text='Ajouter un épisode').first.click()
        page.fill('input[name=season]', '2')
        page.fill('input[name=episode]', '10')
        page.locator('button[data-log-submit]').click()
        page.locator('.flash', has_text='The Bear').wait_for()
        page.goto(base)
        page.locator('.tile', has_text='Séries').locator('a.tap').click()
        row = page.locator('.work-list li', has_text='The Bear').first
        check(row.locator('button.work-act').count() == 0, 'pas de S03E01 proposé (saison non diffusée)')
        check('À jour' in row.inner_text() and 'S03E01' in row.inner_text(), f'« À jour · S03E01 prévu le … » ({row.inner_text()!r})')
        # Temps passé (v0.46) : carte de la catégorie et graphique en heures.
        page.locator('a.stats-link').first.click()
        tc = page.locator('.time-card')
        check(tc.count() == 1 and 'cette semaine' in tc.inner_text() and 'à voir' in tc.inner_text(), 'catégorie : carte Temps passé')
        check('h' in tc.locator('.tf-n').first.inner_text(), f'catégorie : heures de la semaine ({tc.locator(".tf-n").first.inner_text()!r})')
        page.locator('#graph a', has_text='Heures').click()
        page.locator('#graph a[aria-current=true]', has_text='Heures').wait_for()
        check('Heures regardées' in page.locator('#graph caption').inner_text(), 'graphique en heures')
        LAYOUT_EXTRA.append(page.url.replace(base, ''))
    series()

    @step('Arcade : recherche (index MAME), score, record, courbe, sens du record')
    def arcade():
        create_category(page, base, 'Bornes', kind='arcade')
        page.goto(base)
        page.locator('.tile', has_text='Bornes').locator('a.tap').click()
        # Index MAME local (v0.48) : titre collé ou nom de ROM, sans réseau ni clé.
        for q_, t_ in (('digdug', 'Dig Dug'), ('slapfight', 'Slap Fight'), ('rolling thun', 'Rolling Thunder')):
            page.fill('input[name=q]', q_)
            page.press('input[name=q]', 'Enter')
            page.locator('button.work-pick').first.wait_for()
            check(page.locator('button.work-pick').first.inner_text().startswith(t_), f'« {q_} » trouve {t_} ({page.locator("button.work-pick").first.inner_text()!r})')
        check('liste des jeux MAME' in page.inner_text('main'), 'sources de la recherche indiquées')
        page.fill('input[name=q]', 'galaga')
        page.press('input[name=q]', 'Enter')
        page.locator('button.work-pick', has_text='Galaga').first.wait_for()
        picks = page.locator('button.work-pick')
        check('Galaga' in picks.first.inner_text() and 'Arcade' in picks.first.inner_text(), 'la version arcade en premier')
        picks.first.click()
        page.fill('input[name=score]', '84 350')
        page.fill('input[name=platform]', 'MiSTer')
        page.locator('button[data-log-submit]').click()
        page.locator('.flash', has_text='premier score').wait_for()
        page.goto(base)
        page.locator('.tile', has_text='Bornes').locator('a.tap').click()
        row = page.locator('.work-list li', has_text='Galaga').first
        check('record 84 350' in row.inner_text().replace('\u202f', ' ').replace('\u00a0', ' '), f'« Continuer » rappelle le record ({row.inner_text()!r})')
        row.locator('input[name=score]').fill('91200')
        row.locator('button.work-act').click()
        page.locator('.flash', has_text='Nouveau record').wait_for()
        check(True, 'nouveau record annoncé')
        page.locator('.work-list li', has_text='Galaga').first.locator('a.work-title').click()
        check(page.locator('.arcade-figures .kf-n').first.inner_text().replace('\u202f', ' ').replace('\u00a0', ' ').strip() == '91 200', 'fiche : record affiché')
        check(page.locator('.arcade-figures polyline').count() >= 1, 'fiche : courbe des scores')
        check(page.locator('.value svg.ui').count() == 1, 'fiche : trophée sur la partie record')
        check('MiSTer' in page.inner_text('main'), 'fiche : plateforme de la partie')
        # Images d'Arcade Database (v0.43) : hors ligne, on dépose des copies locales comme le ferait le serveur.
        fiche = page.url
        check(page.locator('.marquee').count() == 0 and page.locator('.arcade-shots').count() == 0, 'fiche : sans image, ni bandeau ni écrans')
        wid = int(re.search(r'work=(\d+)', fiche).group(1))
        subprocess.run(['php', '-r', '''
            [$d, $id] = [$argv[1], (int) $argv[2]];
            @mkdir("$d/posters", 0775, true);
            foreach (["marquee" => [1200, 431], "title" => [224, 288], "ingame" => [224, 288]] as $k => [$w, $h]) {
                $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, 0x3366cc); imagepng($im, "$d/posters/$id-$k.img");
            }
            $db = new PDO("sqlite:$d/batons.sqlite");
            $db->prepare("UPDATE works SET info = ? WHERE id = ?")->execute([json_encode(["art" => ["marquee", "title", "ingame"], "art_at" => time()]), $id]);
        ''', DATA, str(wid)], check=True)
        page.goto(fiche)
        check(page.locator('.marquee img').count() == 1, 'fiche : marquee en bandeau')
        check(page.locator('.arcade-shots img').count() == 2, 'fiche : écran-titre et écran de jeu')
        check(page.evaluate("[...document.querySelectorAll('.marquee img, .arcade-shots img')].every(i => i.complete && i.naturalWidth > 0)"), 'fiche : images servies par Bâtons')
        check('Arcade Database' in page.inner_text('main'), 'fiche : mention Arcade Database')
        LAYOUT_EXTRA.append(fiche.replace(base, ''))
        page.select_option('select[name=low]', '1')
        page.locator('form.score-dir button').click()
        page.locator('.flash', has_text='le plus bas').wait_for()
        check(page.locator('.arcade-figures .kf-n').first.inner_text().replace('\u202f', ' ').replace('\u00a0', ' ').strip() == '84 350', 'jeu au temps : record = le plus bas')
        page.goto(base + '?r=stats')
        page.locator('.stats-list a', has_text='Bornes').click()
        check('Somme' not in page.inner_text('main'), 'catégorie Arcade : les scores ne sont jamais additionnés')
        check(page.locator('.kf-periods .kf-n').first.inner_text().strip().isdigit(), 'catégorie Arcade : nombre de parties')
    arcade()

    @step('Carnet : chapitres préremplis, barre de mise en forme, aperçu, case cochée depuis la fiche')
    def notes():
        page.goto(base + next(u for u in LAYOUT_EXTRA if 'r=work&' in u))
        check(page.locator('.notes-card').count() == 1, 'fiche : carte Carnet')
        page.locator('.notes-edit-btn').click()
        ta = page.locator('textarea[name=notes]')
        check('## Réglages de la borne' in ta.input_value(), 'chapitres préremplis selon le type (arcade)')
        check(page.locator('[data-md-toolbar]').is_visible(), 'barre de mise en forme (avec JS)')
        check(page.locator('button[name=do][value=preview]').is_hidden(), 'bouton « Aperçu » sans JS masqué')
        ta.fill('## Astuces\nRester en bas.\n\n## Parcours\n')
        ta.press('End')
        page.locator('[data-md=task]').click()
        ta.type('Viser le stage 30')
        check('- [ ] Viser le stage 30' in ta.input_value(), 'bouton « Case » : case ajoutée')
        if page.locator('[data-notes-tab=preview]').is_visible():   # téléphone : onglets ; ordinateur : côte à côte
            page.locator('[data-notes-tab=preview]').click()
        page.locator('[data-notes-preview] .md-task', has_text='Viser le stage 30').wait_for()
        check(page.locator('[data-notes-preview] h2', has_text='Astuces').count() == 1, 'aperçu rendu par le serveur')
        LAYOUT_EXTRA.append(page.url.replace(base, ''))
        page.locator('.notes-form button.accent').click()
        page.locator('.flash', has_text='Carnet enregistré').wait_for()
        check(page.locator('.notes-card h3', has_text='Parcours').count() == 1, 'fiche : chapitre rendu')
        check('1 à faire' in page.inner_text('.notes-card'), 'fiche : 1 à faire')
        if page.locator('[data-flash-close]').count() and page.locator('[data-flash-close]').first.is_visible():
            page.locator('[data-flash-close]').first.click()   # le message « Carnet enregistré » occupe de la place
        page.locator('.md-check').first.scroll_into_view_if_needed()
        y = page.evaluate('window.scrollY')
        page.locator('.md-check').first.click()
        page.locator('.md-check[aria-checked=true]').wait_for()
        check('à faire' not in page.locator('.notes-head').inner_text(), 'case cochée depuis la fiche')
        check(abs(page.evaluate('window.scrollY') - y) < 5, f"la page ne remonte pas ({y} -> {page.evaluate('window.scrollY')}, url {page.url})")
        page.locator('.md-check').first.click()
        page.locator('.md-check[aria-checked=false]').wait_for()
        page.goto(base)
        page.locator('.tile', has_text='Bornes').locator('a.tap').click()
        check('1 à faire' in page.locator('.work-list li', has_text='Galaga').first.inner_text(), '« Continuer » : 1 à faire')
    notes()


    @step('Livre en tomes : une action à la fois, « Ne pas lire la suite » range dans « Lus »')
    def books():
        create_category(page, base, 'Livres', kind='livre')
        page.goto(base)
        page.locator('.tile', has_text='Livres').locator('a.tap').click()
        page.fill('input[name=q]', 'asterix')
        page.press('input[name=q]', 'Enter')
        page.locator('button.work-pick', has_text='Astérix').first.click()
        page.fill('input[name=volume]', '1')
        check(page.inner_text('[data-log-submit]').strip() == 'J\'ai commencé ce livre', 'bouton : « J\'ai commencé ce livre »')
        page.locator('.chip', has_text='La fin du livre').click()
        check(page.inner_text('[data-log-submit]').strip() == 'J\'ai fini ce livre', 'le bouton suit « Ce bâton marque »')
        page.locator('.chip', has_text='Le début du livre').click()
        page.click('[data-log-submit]')
        page.goto(base + '?r=stats')
        page.locator('.stats-list a', has_text='Livres').click()
        acts = page.locator('.work-list button.work-act')
        check(acts.count() == 1 and 'J\'ai fini le tome 1' in acts.first.inner_text(), 'une seule action : « J\'ai fini le tome 1 »')
        acts.first.click()
        page.locator('.flash', has_text='marqué comme lu').wait_for()
        flash = page.inner_text('.flash')
        check('Tome 1' in flash and 'marqué comme lu' in flash, 'message : tome 1 lu')
        check(page.locator('.flash button', has_text='Annuler « lu »').count() == 1, 'annuler dit ce qu\'il défait')
        acts = page.locator('.work-list button.work-act')
        check(acts.count() == 1 and 'Commencer le tome 2' in acts.first.inner_text(), 'puis une seule action : « Commencer le tome 2 »')
        page.click('.flash button:has-text("Commencer le tome 2")')
        page.locator('.flash', has_text='tome 2 commencé').wait_for()   # envoi « doux » : pas de rechargement
        check(True, 'tome 2 commencé depuis le message')
        page.locator('.work-list button.work-act', has_text='J\'ai fini le tome 2').click()
        page.locator('.work-list .work-title', has_text='Astérix').first.click()
        page.click('button:has-text("Ne pas lire la suite")')
        # Note de l'œuvre (v0.49) : proposée une fois quand on s'arrête, puis « Ma note » sur la fiche.
        page.locator('.rate-ask').wait_for()
        check('Quelle note' in page.inner_text('.rate-ask'), 'note finale proposée')
        page.locator('.rate-ask .rate-chip', has_text='8').first.click()
        page.locator('.flash', has_text='noté 8/10').wait_for()
        check(page.locator('.rate-ask').count() == 0 and page.locator('.rate-row .rate-chip[aria-pressed=true]').inner_text().startswith('8'), '« Ma note » : 8')
        check('Ma note' in page.inner_text('.work-head'), 'note dans l\'en-tête de la fiche')
        page.locator('.close-btn').click()
        check(page.locator('.works-more summary', has_text='Lus').count() == 1, 'rangé dans « Lus »')
        check(page.locator('.works-more summary', has_text='Arrêtés').count() == 0, 'pas dans « Arrêtés »')
    books()

    @step('Bâton éclair : la page reste à la même hauteur (accueil sur téléphone)')
    def tap_keeps_scroll():
        page.set_viewport_size({'width': 390, 'height': 500})
        page.goto(base)
        tile = page.locator('.tile:has(button.tap)').last
        tile.scroll_into_view_if_needed()
        y = page.evaluate('scrollY')
        before = page.locator('.flash').count()
        tile.locator('button.tap').click()
        page.locator('.flash', has_text='Bâton ajouté').wait_for()
        check(y > 0 and page.evaluate('scrollY') == y, 'pas de retour en haut après un bâton')
        page.click('.flash button:has-text("Annuler")')
        page.locator('.flash', has_text='annulé').wait_for()
        check(page.evaluate('scrollY') == y, 'ni après « Annuler »')
        # Disparition automatique : « Bâton annulé » (sans action) en 4 s ; en pause tant que la souris est dessus.
        page.mouse.move(5, 5)
        page.locator('.flash').wait_for(state='detached', timeout=7000)
        check(True, 'le message sans action disparaît seul')
        tile.locator('button.tap').click()
        page.locator('.flash', has_text='Bâton ajouté').wait_for()
        check(page.locator('.flash .flash-bar').is_visible(), 'barre de temps restant visible')
        page.hover('.flash .flash-msg')
        page.wait_for_timeout(9000)
        check(page.locator('.flash').count() == 1, 'en pause tant que la souris est dessus')
        page.mouse.move(5, 5)
        page.locator('.flash').wait_for(state='detached', timeout=10000)
        check(True, 'puis disparaît')
        page.set_viewport_size({'width': 1280, 'height': 900})
    tap_keeps_scroll()

    @step('Écran tactile : pas de cadre de focus posé par programme ; au clavier, le cadre revient')
    def focus_rings():
        ctx2 = page.context.browser.new_context(viewport={'width': 390, 'height': 800}, has_touch=True, is_mobile=True)
        m = ctx2.new_page()
        m.goto(base + '?r=timeline')
        m.tap('[data-filter-open]')
        m.tap('[data-filter-sheet] [data-filter-close]')
        check(m.evaluate("getComputedStyle(document.activeElement).outlineStyle") == 'none', 'retour sur « Filtrer » sans cadre')
        m.goto(base)
        m.locator('.tile:has(button.tap)').first.locator('button.tap').tap()
        m.locator('.flash').wait_for()
        check(m.evaluate("getComputedStyle(document.activeElement).outlineStyle") == 'none', 'tuile sans cadre après un bâton')
        m.keyboard.press('Tab')
        check(m.evaluate("getComputedStyle(document.activeElement).outlineStyle") == 'solid', 'cadre visible au clavier')
        ctx2.close()
    focus_rings()

    @step('Couleur en deux étapes et tuile « période » (en cours, puis finie)')
    def color_and_periods():
        page.goto(base + '?r=category_new')
        check(page.locator('[data-tones]:visible').count() == 1, 'une seule rangée de nuances visible')
        page.click('[data-hue="Violet"]')
        check(page.locator('[data-tones="Violet"]').is_visible(), 'la rangée de la teinte choisie')
        check(page.evaluate("document.querySelector('input[name=color]:checked').value") == '#7c3aed', 'nuance « Moyenne » gardée')
        page.locator('[data-tones="Violet"] .tone', has_text='Pâle').click()
        check(page.evaluate("document.querySelector('input[name=color]:checked').value") == '#d8b4fe', 'nuance « Pâle » choisie')
        create_category(page, base, 'Rhume', periods=True, hue='Émeraude')
        page.goto(base)
        tile = page.locator('.tile', has_text='Rhume')
        tile.locator('button.tap').click()
        page.locator('.flash').wait_for()
        check('En cours' in tile.inner_text(), 'tuile : « En cours »')
        tile.locator('button.tap').click()
        page.locator('.flash', has_text='').wait_for()
        page.locator('.tile', has_text='a duré').wait_for()
        check('Fini' in tile.inner_text() and 'a duré' in tile.inner_text(), 'tuile : « Fini … a duré … »')
    color_and_periods()

    @step('Groupe : liste des groupes existants + « Nouveau groupe… »')
    def group_select():
        page.goto(base + '?r=category_new')
        check(not page.locator('[data-group-new]').is_visible(), 'champ « nouveau groupe » caché par défaut')
        opts = page.locator('[data-group-select] option').all_inner_texts()
        check(opts[0] == 'Aucun groupe' and opts[-1] == 'Nouveau groupe…' and len(opts) > 2, 'groupes existants proposés')
        page.select_option('[data-group-select]', '__new')
        check(page.locator('[data-group-new]').is_visible(), 'champ affiché avec « Nouveau groupe… »')
        n_before = len(opts)
        page.fill('input[name=label]', 'Tension')
        page.fill('input[name=group]', opts[1].upper())    # même groupe, autre casse : pas de doublon
        page.click('.form-actions button.accent')
        page.goto(base + '?r=category_new')
        check(len(page.locator('[data-group-select] option').all_inner_texts()) == n_before, 'pas de groupe en double')
    group_select()

    @step('Formulaire de catégorie : sections, Unité/Périodes seulement pour Simple, pas de libellé « Nom »')
    def form_sections():
        page.goto(base + '?r=category_new')
        heads = page.locator('.form-sec > h2').all_inner_texts()
        check(heads == ['Apparence', 'Rangement', 'Comptage', 'Confidentialité'], f'sections dans l\'ordre, pas de titre « Catégorie » ({heads})')
        check(page.locator('input[name=periods]').is_visible() and page.locator('input[name=unit]').is_visible(), 'Simple : unité et périodes')
        check(page.locator('input[name=label]').get_attribute('type') == 'search' and page.locator('input[name=group]').get_attribute('type') == 'search', 'intitulés en type=search (pas de fiche Contact Safari)')
        page.check('input[name=kind][value=livre]')
        check(not page.locator('input[name=periods]').is_visible() and not page.locator('input[name=unit]').is_visible(), 'Livres : unité et périodes masquées')
        labels = ' '.join(page.locator('form label, form legend').all_inner_texts())
        check('Nom' not in labels.split() and 'Nom ' not in labels, 'aucun libellé « Nom » (Safari propose une fiche Contact)')
    form_sections()

    @step('Réorganiser : renommer un groupe (crayon)')
    def rename_group():
        page.goto(base + '?r=category_order')
        btn = page.locator('[data-rename]').first
        if btn.count():
            btn.click()
            check(page.evaluate("document.activeElement.name") == 'label', 'le champ du nouveau nom reçoit le focus')
    rename_group()

    @step('Pages du menu : croix pour fermer')
    def close_links():
        for r in ['archives', 'import', 'export', 'account', 'appearance', 'unlock', 'menu']:
            page.goto(base + '?r=' + r)
            check(page.locator('.close-btn').count() == 1, f'croix sur {r}')
    close_links()


DATA = ''          # dossier de données de l'instance de test
LAYOUT_EXTRA = []  # pages ajoutées par les parcours (fiche d'un jeu d'arcade avec images)


def run_layout(browser, base):
    print('• Mise en page : pas de débordement horizontal (320 → 1280 px, clair et sombre)')
    pages = ['', '?r=timeline', '?r=stats', '?r=category_order', '?r=appearance', '?r=import', '?r=export', '?r=account',
             '?r=category_new', '?r=archives', '?r=menu'] + LAYOUT_EXTRA
    for width, mobile in [(320, True), (402, True), (1280, False)]:
        for scheme in ['light', 'dark']:
            ctx = browser.new_context(viewport={'width': width, 'height': 800}, is_mobile=mobile, has_touch=mobile,
                                      color_scheme=scheme)
            pg = ctx.new_page()
            pg.on('pageerror', lambda e: console_errors.append(str(e)))
            pg.on('console', lambda m: m.type == 'error' and 'Failed to load resource' not in m.text
                  and console_errors.append(m.text))
            # catégories : aussi la page de chaque catégorie
            pg.goto(base)
            links = pg.eval_on_selector_all('.tile a.more', 'els => els.map(e => e.getAttribute("href"))')
            pg.goto(base + '?r=stats')
            links += pg.eval_on_selector_all('.stats-list a', 'els => els.map(e => e.getAttribute("href"))')[:2]
            for u in pages + [l.lstrip('./') for l in links[:2] + links[-2:]]:
                pg.goto(base + u)
                sw = pg.evaluate('document.documentElement.scrollWidth')
                check(sw <= width, f'débordement {sw}px > {width}px sur « {u or "accueil"} » ({scheme})')
            ctx.close()


if __name__ == '__main__':
    main()
