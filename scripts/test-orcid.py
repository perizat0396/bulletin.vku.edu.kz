"""Проверка входа и привязки ORCID - всё, что проверяется без настоящего orcid.org.

    python scripts/test-orcid.py
"""
import html
import importlib.util
import re
import subprocess
import sys
import urllib.parse
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')
spec = importlib.util.spec_from_file_location('reg', Path(__file__).with_name('test-registration.py'))
reg = importlib.util.module_from_spec(spec)
spec.loader.exec_module(reg)
check, Browser, helper = reg.check, reg.Browser, reg.helper


class NoRedirect(reg.urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


def location(browser, path):
    """Куда перенаправляет адрес (без перехода)."""
    opener = reg.urllib.request.build_opener(reg.urllib.request.HTTPCookieProcessor(browser.jar), NoRedirect())
    try:
        opener.open(reg.BASE + path, timeout=30)
    except reg.urllib.error.HTTPError as error:
        return error.headers.get('Location', '')
    return ''


def callback(browser, query):
    """Возврат с orcid.org на общий адрес; OJS сначала добавляет язык."""
    loc = location(browser, '/index/orcidlogin/callback?' + query)
    if '/orcidlogin/callback' in loc:
        loc = location(browser, urllib.parse.urlparse(loc)._replace(scheme='', netloc='').geturl())
    return loc


def run():
    # Без ключей.
    b = Browser()
    _, page = b.get('/tfm/ru/login')
    check('без ключей ORCID кнопки входа нет', 'orcidlogin' not in page)
    check('без ключей «старт» ведёт на вход', location(b, '/tfm/ru/orcidlogin/start').endswith('/tfm/ru/login'))

    print(helper('orcid-dummy', 'on'))
    try:
        b = Browser()
        _, page = b.get('/tfm/ru/login')
        check('кнопка «Войти через ORCID» на входе', 'orcidlogin/start' in page and 'mode=login' in page)
        _, page = b.get('/tfm/kk/user/register')
        check('кнопка «Привязать ORCID» на регистрации', 'mode=register' in page)
        check('кнопки OJS (iD из поля формы) на регистрации нет', 'connect-orcid-button' not in page)
        _, page = b.get('/index/ru/user/register')
        check('на портале - тоже своя кнопка', 'mode=register' in page and 'connect-orcid-button' not in page)

        target = location(b, '/tfm/ru/orcidlogin/start?mode=login')
        parts = urllib.parse.urlparse(target)
        query = urllib.parse.parse_qs(parts.query)
        check('«старт» ведёт на sandbox.orcid.org/oauth/authorize',
              parts.netloc == 'sandbox.orcid.org' and parts.path == '/oauth/authorize', target)
        check('в запросе client_id, scope /authenticate, адрес возврата',
              query.get('client_id') == ['APP-VESTNIKTEST0000'] and query.get('scope') == ['/authenticate']
              and query.get('redirect_uri', [''])[0] == reg.BASE + '/index/orcidlogin/callback', str(query))
        state = query.get('state', [''])[0]
        check('state - случайный ключ', len(state) == 32)
        state2 = urllib.parse.parse_qs(urllib.parse.urlparse(location(b, '/tfm/ru/orcidlogin/start?mode=login')).query).get('state', [''])[0]
        check('state каждый раз новый', state2 and state2 != state)
        other = urllib.parse.parse_qs(urllib.parse.urlparse(location(Browser(), '/nat/kk/orcidlogin/start?mode=register')).query)
        check('адрес возврата тот же из другой серии и языка',
              other.get('redirect_uri') == query.get('redirect_uri'), str(other))

        intruder = Browser()
        loc = callback(intruder, 'code=abc&state=' + state2)
        check('чужой state (другая сессия) - отказ', 'vestnikOrcid=failed' in loc, loc)
        loc = callback(b, 'error=access_denied&state=' + state2)
        check('отказ на orcid.org - сообщение «отменён» на входе той же серии',
              'vestnikOrcid=denied' in loc and '/tfm/ru/login' in loc, loc)
        _, page = b.get(loc)
        check('сообщение «отменён» показано на входе', 'orcid.org' in page and 'pkp_form_error' in page)
        state3 = urllib.parse.parse_qs(urllib.parse.urlparse(location(b, '/tfm/ru/orcidlogin/start?mode=login')).query).get('state', [''])[0]
        loc = callback(b, 'code=not-a-real-code&state=' + state3)
        check('неверный код - сообщение «не удалось»', 'vestnikOrcid=failed' in loc and '/tfm/ru/login' in loc, loc)
        loc = callback(b, 'code=not-a-real-code&state=' + state3)
        check('state одноразовый', 'vestnikOrcid=failed' in loc, loc)

        # Привязка с регистрации в другой серии и на другом языке - возврат туда же.
        k = Browser()
        k.get('/nat/kk/user/register')
        state4 = urllib.parse.parse_qs(urllib.parse.urlparse(location(k, '/nat/kk/orcidlogin/start?mode=register')).query).get('state', [''])[0]
        loc = callback(k, 'error=access_denied&state=' + state4)
        check('отказ при привязке - на регистрацию той же серии и языка (nat, kk)',
              'vestnikOrcid=denied' in loc and '/nat/kk/user/register' in loc, loc)

        # iD, подставленный в форму вручную, не сохраняется.
        email, username, password = reg.new_identity('orcid')
        r = Browser()
        action, hidden, _ = r.form('/tfm/ru/user/register', 'register')
        r.post(action, reg.registration_fields(hidden, email, username, password,
                                               {'orcid': 'https://sandbox.orcid.org/0000-0002-1825-0097'}))
        state = helper('state', email)
        check('iD из поля формы не сохранён', state.get('exists') and not state.get('orcid') and not state.get('orcidVerified'),
              str(state))
    finally:
        print(helper('orcid-dummy', 'off'))


def main():
    subprocess.run(['docker', 'cp', str(reg.ROOT / 'scripts' / 'test-registration-state.php'), f'{reg.APP}:{reg.HELPER}'], check=True)
    original = reg.CONFIG.read_bytes()
    reg.CONFIG.write_bytes(reg.set_altcha(original.decode('utf-8'), False).encode('utf-8'))
    try:
        run()
    finally:
        reg.CONFIG.write_bytes(original)
        print('config.inc.php восстановлен (ALTCHA включена)')
        print(helper('cleanup'))
        ids = [m['ID'] for m in reg.mailpit('/api/v1/search?query=' + urllib.parse.quote('to:registration.test'))['messages']]
        if ids:
            reg.mailpit('/api/v1/messages', 'DELETE', {'IDs': ids})
        subprocess.run(['docker', 'exec', '-u', 'root', reg.APP, 'rm', '-f', reg.HELPER])
    failed = [name for name, ok in reg.results if not ok]
    print(f'\n{len(reg.results) - len(failed)} of {len(reg.results)} checks passed')
    sys.exit(1 if failed else 0)


if __name__ == '__main__':
    main()
