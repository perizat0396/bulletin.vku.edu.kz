"""Сквозная проверка регистрации, подтверждения почты, входа и сброса пароля.

    python scripts/test-registration.py
"""
import html
import http.cookiejar
import json
import re
import secrets
import subprocess
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')

BASE = 'http://localhost:8081'
MAILPIT = 'http://localhost:8025'
ROOT = Path(__file__).resolve().parents[1]
CONFIG = ROOT / 'config.inc.php'
APP = 'vestnik_ojs_app'
HELPER = '/var/www/html/tools/test-registration-state.php'
DOMAIN = '@registration.test'
ALTCHA_KEYS = ('altcha_on_register', 'altcha_on_login', 'altcha_on_lost_password')
ROLE_READER = 1048576  # Role::ROLE_ID_READER

results = []


def check(name, ok, detail=''):
    results.append((name, bool(ok)))
    print(('OK   ' if ok else 'FAIL ') + name + (f' - {detail}' if detail and not ok else ''))


class LocalhostCookies(http.cookiejar.DefaultCookiePolicy):
    """OJS ставит куку сессии с domain=localhost; стандартная политика Python
    не отправляет её обратно на localhost (браузеры отправляют)."""

    def set_ok_domain(self, cookie, request):
        return True

    def return_ok_domain(self, cookie, request):
        return True

    def domain_return_ok(self, domain, request):
        return True


class Browser:
    """Отдельная сессия с куками, как у одного посетителя."""

    def __init__(self):
        self.jar = http.cookiejar.CookieJar(LocalhostCookies())
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))

    def get(self, url):
        with self.opener.open(url if url.startswith('http') else BASE + url, timeout=60) as r:
            return r.geturl(), r.read().decode('utf-8', 'replace')

    def post(self, url, fields):
        data = urllib.parse.urlencode(fields, doseq=True).encode()
        with self.opener.open(url if url.startswith('http') else BASE + url, data=data, timeout=60) as r:
            return r.geturl(), r.read().decode('utf-8', 'replace')

    def form(self, url, form_id=None):
        """Адрес формы и её скрытые поля (csrfToken и т. п.)."""
        final, page = self.get(url)
        forms = re.findall(r'<form\b[^>]*>.*?</form>', page, re.S)
        chosen = next((f for f in forms if form_id is None and 'method="post"' in f or form_id and f'id="{form_id}"' in f), None)
        if chosen is None:
            raise RuntimeError(f'form not found on {url}')
        action = html.unescape(re.search(r'action="([^"]*)"', chosen).group(1))
        hidden = dict(re.findall(r'<input[^>]*type="hidden"[^>]*name="([^"]+)"[^>]*value="([^"]*)"', chosen))
        return action, {k: html.unescape(v) for k, v in hidden.items()}, page


def helper(*args):
    out = subprocess.run(['docker', 'exec', APP, 'php', HELPER, *args], capture_output=True, text=True, encoding='utf-8')
    if out.returncode:
        raise RuntimeError(out.stderr.strip()[-500:])
    lines = [l for l in out.stdout.splitlines() if l.startswith('{') or l.startswith('Removed')]
    return json.loads(lines[-1]) if lines and lines[-1].startswith('{') else (lines[-1] if lines else '')


def mailpit(path, method='GET', body=None):
    req = urllib.request.Request(MAILPIT + path, method=method,
                                 data=json.dumps(body).encode() if body is not None else None,
                                 headers={'Content-Type': 'application/json'})
    with urllib.request.urlopen(req, timeout=30) as r:
        raw = r.read().decode('utf-8', 'replace')
        return json.loads(raw) if raw.strip().startswith(('{', '[')) else raw


def messages_to(address):
    q = urllib.parse.quote(f'to:"{address}"')
    return mailpit(f'/api/v1/search?query={q}').get('messages', [])


def wait_message(address, count=1, timeout=60):
    """Ждёт, пока очередь (контейнер jobs) отправит письмо."""
    end = time.time() + timeout
    while time.time() < end:
        found = messages_to(address)
        if len(found) >= count:
            return mailpit(f'/api/v1/message/{found[0]["ID"]}')
        time.sleep(2)
    return None


def link_in(message, *needles):
    text = (message.get('HTML') or '') + ' ' + (message.get('Text') or '')
    for url in re.findall(r'https?://[^\s"<>\']+', html.unescape(text)):
        if any(n in url for n in needles):
            return url
    return None


def set_altcha(source, enabled):
    value = 'on' if enabled else 'off'
    for key in ALTCHA_KEYS:
        source = re.sub(rf'^({key}\s*=\s*).*$', lambda m: m.group(1) + value, source, flags=re.M)
    return source


def registration_fields(hidden, email, username, password, extra=None):
    fields = dict(hidden)
    fields.update({
        'givenName': 'Тест', 'familyName': 'Регистрации', 'affiliation': 'ВКУ имени С. Аманжолова',
        'vestnikCity': 'Усть-Каменогорск', 'vestnikAcademicDegree': 'master', 'country': 'KZ',
        'email': email, 'username': username, 'password': password, 'password2': password,
        'privacyConsent': '1',
    })
    fields.update(extra or {})
    return fields


def new_identity(tag):
    suffix = secrets.token_hex(4)
    return f'qa-reg-{tag}-{suffix}{DOMAIN}', f'qa_reg_{tag}_{suffix}', secrets.token_urlsafe(12) + 'Aa1'


def run():
    # 1. Без ALTCHA регистрация не проходит.
    email, username, password = new_identity('altcha')
    b = Browser()
    action, hidden, _ = b.form('/tfm/ru/user/register', 'register')
    _, page = b.post(action, registration_fields(hidden, email, username, password))
    error = re.search(r'pkp_form_error.*?</div>', page, re.S)
    check('без ALTCHA регистрация отклонена (ошибка проверки на робота)',
          error and 'проверку' in html.unescape(error.group(0)) and not helper('state', email)['exists'],
          html.unescape(re.sub('<[^>]+>', ' ', error.group(0)))[:200] if error else 'no error')

    original = CONFIG.read_bytes()
    CONFIG.write_bytes(set_altcha(original.decode('utf-8'), False).encode('utf-8'))
    try:
        run_without_altcha()
    finally:
        CONFIG.write_bytes(original)
        print('config.inc.php восстановлен (ALTCHA включена)')


def activate(browser, link, email):
    """Ссылка из письма открывает «Подтверждение почты» с кнопкой
    «Активировать» (обычная ссылка activateUser) - как человек в браузере."""
    _, page = browser.get(link)
    check('страница подтверждения: заголовок и текст переведены',
          '<h1' in page and '##' not in page, ', '.join(sorted(set(re.findall(r'##[^#]+##', page)))))
    button = re.search(r'href="([^"]*user/activateUser/[^"]*)"', page)
    check('на странице подтверждения - кнопка «Активировать»', button)
    if not button:
        return
    _, page = browser.get(html.unescape(button.group(1)))
    state = helper('state', email)
    check('после «Активировать» учётная запись включена и подтверждена', not state['disabled'] and state['validated'], json.dumps(state))
    check('страница «Почта подтверждена» с заголовком и входом', '<h1' in page and '/login' in page and '##' not in page)


def run_without_altcha():
    # 2. Короткий и слишком простой пароль.
    email, username, _ = new_identity('weak')
    b = Browser()
    for label, pwd, marker in (('короткий пароль отклонён', 'Ab3xk9', '10'),
                               ('частый пароль отклонён', '1234567890', 'самых частых'),
                               ('пароль из одного символа отклонён', 'aaaaaaaaaaaa', 'одного повторяющегося'),
                               ('пароль = имя пользователя отклонён', username, 'совпадает с именем'),
                               # Вход OJS принимает не больше 32 символов пароля.
                               ('пароль длиннее 32 символов отклонён', 'Kx7-' * 9, 'не длиннее 32')):
        action, hidden, _ = b.form('/tfm/ru/user/register', 'register')
        _, page = b.post(action, registration_fields(hidden, email, username, pwd))
        error = re.search(r'pkp_form_error.*?</div>', page, re.S)
        check(label, error and marker in html.unescape(error.group(0)) and not helper('state', email)['exists'])

    # 3. Регистрация в серии ТФМ на русском.
    email, username, password = new_identity('ru')
    b = Browser()
    action, hidden, _ = b.form('/tfm/ru/user/register', 'register')
    started = time.time()
    _, page = b.post(action, registration_fields(hidden, email, username, password))
    elapsed = time.time() - started
    state = helper('state', email)
    check('учётная запись создана выключенной до подтверждения',
          state.get('exists') and state.get('disabled') and not state.get('validated'), json.dumps(state, ensure_ascii=False))
    check('пароль хранится как bcrypt', state.get('bcrypt'))
    check('город и учёная степень сохранены', state.get('city') == 'Усть-Каменогорск' and state.get('degree') == 'master')
    check('роль читателя в ТФМ', ROLE_READER in state.get('roles', {}).get('tfm', []), json.dumps(state.get('roles')))
    check('после регистрации - ссылка «не пришло письмо»', '/tfm/ru/validation' in page)
    check(f'ответ на регистрацию быстрый ({elapsed:.1f} с, письмо - в очереди)', elapsed < 5)

    check('без заявки в рецензенты заявки нет', not state.get('applications'), json.dumps(state.get('applications')))

    # 3а. Заявка в рецензенты при регистрации: роли нет, заявка ждёт решения.
    b0 = Browser()
    _, page = b0.get('/tfm/ru/user/register')
    check('на регистрации - заявка в рецензенты, а не выбор роли',
          'name="vestnikReviewerApply"' in page and 'name="reviewerGroup' not in page)
    email_r, username_r, password_r = new_identity('rev')
    action, hidden, _ = b0.form('/tfm/ru/user/register', 'register')
    _, page = b0.post(action, registration_fields(hidden, email_r, username_r, password_r,
                                                  {'vestnikReviewerApply': '1', 'interests': 'теплообмен'}))
    check('заявка магистра без опыта отклонена', 'pkp_form_error' in page and not helper('state', email_r)['exists'])
    action, hidden, _ = b0.form('/tfm/ru/user/register', 'register')
    b0.post(action, registration_fields(hidden, email_r, username_r, password_r,
                                        {'vestnikReviewerApply': '1', 'interests': 'теплообмен',
                                         'vestnikReviewerExperience': 'Пять статей о теплообмене в многослойных стенах.'}))
    state_r = helper('state', email_r)
    check('заявка при регистрации: роли рецензента нет, заявка ждёт решения',
          state_r.get('exists') and 4096 not in state_r.get('roles', {}).get('tfm', [])
          and state_r.get('applications') == {'tfm': 'pending'}, json.dumps(state_r, ensure_ascii=False))

    # 4. Тот же адрес в другом регистре - отказ.
    b2 = Browser()
    action, hidden, _ = b2.form('/tfm/ru/user/register', 'register')
    _, page = b2.post(action, registration_fields(hidden, email.upper().replace('@REGISTRATION.TEST', DOMAIN), username + 'x', password))
    check('дубль почты в другом регистре отклонён', 'id="register"' in page and 'pkp_form_error' in page)

    # 5. Вход до подтверждения - отказ и ссылка на повторное письмо.
    b3 = Browser()
    action, hidden, _ = b3.form('/tfm/ru/login', 'login')
    _, page = b3.post(action, dict(hidden, username=username, password=password))
    check('вход до подтверждения не пускает', 'signOut' not in page and 'pkp_form_error' in page)
    check('на входе - ссылка на повторное письмо', '/tfm/ru/validation' in page)

    # 6. Письмо из очереди, ссылка подтверждения.
    message = wait_message(email)
    check('письмо подтверждения пришло через очередь', message is not None)
    if not message:
        return
    sender = (message.get('From') or {}).get('Address', '')
    check('отправитель письма серии - адрес на vku.edu.kz', sender.endswith('@vku.edu.kz'))
    activation = link_in(message, '/invitation', 'activateUser', 'invitationId')
    check('в письме есть ссылка подтверждения', activation)
    if activation:
        activate(b3, activation, email)


    # 7. Вход после подтверждения.
    b4 = Browser()
    action, hidden, _ = b4.form('/tfm/ru/login', 'login')
    final, page = b4.post(action, dict(hidden, username=username, password=password))
    check('вход после подтверждения', 'signOut' in page, final)
    # Профиль - служебная страница OJS (меню рисует JavaScript): признак
    # входа - что она открылась, а не перенаправила на страницу входа.
    final, page = b4.get('/tfm/ru/user/profile')
    check('профиль открывается', final.endswith('/user/profile') and '<title>' in page and 'id="login"' not in page, final)

    # 7а. Подбор пароля (LoginThrottle): после 5 неверных паролей за 15 минут
    # вход закрыт даже с верным паролем, в том числе по почте; владельцу -
    # письмо.
    bl = Browser()
    for attempt in range(5):
        action, hidden, _ = bl.form('/tfm/ru/login', 'login')
        _, page = bl.post(action, dict(hidden, username=username, password=f'wrong-{attempt}-{password}'))
    check('пять неверных паролей - обычная ошибка входа',
          'pkp_form_error' in page and 'Слишком много' not in html.unescape(page))
    action, hidden, _ = bl.form('/tfm/ru/login', 'login')
    _, page = bl.post(action, dict(hidden, username=email, password=password))
    check('после пяти ошибок вход закрыт и с верным паролем (по почте - та же учётка)',
          'Слишком много неудачных попыток' in html.unescape(page) and 'signOut' not in page)
    locked = None
    end = time.time() + 60
    while time.time() < end and not locked:
        locked = next((m for m in messages_to(email) if 'неудачных попыток' in (m.get('Subject') or '')), None)
        time.sleep(0 if locked else 2)
    check('владельцу пришло письмо о блокировке со ссылкой на восстановление пароля',
          locked and link_in(mailpit(f'/api/v1/message/{locked["ID"]}'), 'lostPassword'))
    helper('login-clear', username)
    action, hidden, _ = bl.form('/tfm/ru/login', 'login')
    _, page = bl.post(action, dict(hidden, username=username, password=password))
    check('после снятия блокировки верный пароль пускает', 'signOut' in page)

    # 8. Другая серия: подача статьи в «Естественные науки».
    final, page = b4.get('/nat/ru/submission')
    title = re.search(r'<title>(.*?)</title>', page, re.S)
    print(f'     подача в другой серии: {final} - {html.unescape(title.group(1)).strip() if title else ""}')

    # 9. Повторное письмо: второй человек, письмо «потерялось».
    email2, username2, password2 = new_identity('kk')
    b5 = Browser()
    action, hidden, _ = b5.form('/tfm/kk/user/register', 'register')
    b5.post(action, registration_fields(hidden, email2, username2, password2))
    first = wait_message(email2)
    check('письмо регистрации на казахском пришло', first is not None)
    if first:
        ru_subject = message.get('Subject', '')
        check('тема письма на языке регистрации (kk ≠ ru)', first.get('Subject') and first.get('Subject') != ru_subject,
              f"{first.get('Subject')} / {ru_subject}")
        mailpit('/api/v1/messages', 'DELETE', {'IDs': [m['ID'] for m in messages_to(email2)]})
    b6 = Browser()
    action, hidden, _ = b6.form('/tfm/kk/validation', 'vestnikResendValidation')
    _, page = b6.post(action, dict(hidden, email=email2))
    check('повторная отправка: нейтральный ответ', 'role="status"' in page)
    again = wait_message(email2)
    check('повторное письмо пришло', again is not None)
    old_link = link_in(first, '/invitation', 'activateUser', 'invitationId') if first else None
    new_link = link_in(again, '/invitation', 'activateUser', 'invitationId') if again else None
    check('в повторном письме новая ссылка', new_link and new_link != old_link)
    action, hidden, _ = b6.form('/tfm/kk/validation', 'vestnikResendValidation')
    b6.post(action, dict(hidden, email=email2))
    time.sleep(12)
    check('вторая повторная отправка сразу - письма нет (раз в 10 минут)', len(messages_to(email2)) == 1)
    action, hidden, _ = b6.form('/tfm/kk/validation', 'vestnikResendValidation')
    _, page = b6.post(action, dict(hidden, email='nobody-' + secrets.token_hex(3) + DOMAIN))
    check('неизвестный адрес: тот же нейтральный ответ', 'role="status"' in page)

    # 10. Регистрация на портале: заявка в рецензенты с выбором серии;
    # отправитель - официальный адрес.
    email3, username3, password3 = new_identity('portal')
    b7 = Browser()
    action, hidden, page = b7.form('/index/ru/user/register', 'register')
    nat = re.search(r'<option value="(\d+)"[^>]*>[^<]*Естественные науки', page)
    check('на портале - выбор серии для заявки в рецензенты', 'id="vestnikReviewerContext"' in page and nat)
    apply = {'privacyConsent': [], 'vestnikReviewerApply': '1', 'interests': 'гидрология, экология',
             'vestnikReviewerExperience': 'Восемь лет в лаборатории гидрологии, 14 статей в рецензируемых журналах.'}
    _, page = b7.post(action, registration_fields(hidden, email3, username3, password3, apply))
    check('заявка на портале без серии - отказ', 'Выберите серию' in html.unescape(page) and not helper('state', email3)['exists'])
    action, hidden, _ = b7.form('/index/ru/user/register', 'register')
    apply['vestnikReviewerContext'] = nat.group(1) if nat else ''
    _, page = b7.post(action, registration_fields(hidden, email3, username3, password3, apply))
    state = helper('state', email3)
    check('заявка с портала ушла в выбранную серию, роли рецензента нет',
          state.get('applications') == {'nat': 'pending'}
          and 4096 not in (state.get('roles') or {}).get('nat', []),
          json.dumps(state, ensure_ascii=False))
    portal = wait_message(email3)
    check('регистрация на портале: письмо пришло', portal is not None, 'form error' if 'pkp_form_error' in page else '')
    if portal:
        sender = (portal.get('From') or {}).get('Address', '')
        check('отправитель письма портала - не gmail, адрес на vku.edu.kz', sender.endswith('@vku.edu.kz'))

    # 11. Сброс пароля.
    b8 = Browser()
    action, hidden, _ = b8.form('/tfm/ru/login/lostPassword', 'lostPasswordForm')
    b8.post(action, dict(hidden, email=email))
    reset = None
    end = time.time() + 60
    while time.time() < end and not reset:
        for m in messages_to(email):
            full = mailpit(f'/api/v1/message/{m["ID"]}')
            reset = link_in(full, 'resetPassword')
            if reset:
                break
        time.sleep(2)
    check('письмо сброса пароля пришло', reset)
    if reset:
        action, hidden, _ = b8.form(reset.replace('http://localhost:8081', BASE))
        _, page = b8.post(action, dict(hidden, password='qwertyuiop', password2='qwertyuiop'))
        check('сброс: частый пароль отклонён', 'pkp_form_error' in page)
        action, hidden, _ = b8.form(reset.replace('http://localhost:8081', BASE))
        newpass = secrets.token_urlsafe(12) + 'Bb2'
        b8.post(action, dict(hidden, password=newpass, password2=newpass))
        b9 = Browser()
        action, hidden, _ = b9.form('/tfm/ru/login', 'login')
        _, page = b9.post(action, dict(hidden, username=username, password=newpass))
        check('вход с новым паролем', 'signOut' in page)


def main():
    subprocess.run(['docker', 'cp', str(ROOT / 'scripts' / 'test-registration-state.php'), f'{APP}:{HELPER}'], check=True)
    try:
        run()
    finally:
        print(helper('cleanup'))
        ids = []
        for m in mailpit('/api/v1/search?query=' + urllib.parse.quote('to:' + DOMAIN.lstrip('@')))['messages']:
            ids.append(m['ID'])
        # Письма редакциям о заявках тестовых пользователей («Тест Регистрации»).
        for m in mailpit('/api/v1/search?query=' + urllib.parse.quote('subject:"Тест Регистрации"'))['messages']:
            ids.append(m['ID'])
        if ids:
            mailpit('/api/v1/messages', 'DELETE', {'IDs': ids})
        print(f'Removed test emails: {len(ids)}')
        subprocess.run(['docker', 'exec', '-u', 'root', APP, 'rm', '-f', HELPER])
    failed = [name for name, ok in results if not ok]
    print(f'\n{len(results) - len(failed)} of {len(results)} checks passed')
    sys.exit(1 if failed else 0)


if __name__ == '__main__':
    main()
