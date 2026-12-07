"""Проверка серверной схемы (docker-compose.prod.yml) на этом компьютере.

    python scripts/test-server-https.py
"""
import http.client
import importlib.util
import os
import re
import ssl
import subprocess
import sys
import time
import urllib.parse
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')
ROOT = Path(__file__).resolve().parents[1]
CONFIG = ROOT / 'config.inc.php'
COMPOSE = ['docker', 'compose', '-f', 'docker-compose.yml', '-f', 'docker-compose.prod.yml']
results = []


def check(name, ok, detail=''):
    results.append((name, bool(ok)))
    print(('OK   ' if ok else 'FAIL ') + name + (f' - {detail}' if detail and not ok else ''))


def prepare_module():
    spec = importlib.util.spec_from_file_location('prep', ROOT / 'scripts' / 'prepare-server-config.py')
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


def request(method, url, follow=False):
    """Ответ без перехода по перенаправлению (follow=False): код, заголовки, тело."""
    parts = urllib.parse.urlsplit(url)
    if parts.scheme == 'https':
        conn = http.client.HTTPSConnection(parts.hostname, parts.port or 443, timeout=30,
                                           context=ssl._create_unverified_context())
    else:
        conn = http.client.HTTPConnection(parts.hostname, parts.port or 80, timeout=30)
    conn.request(method, parts.path + ('?' + parts.query if parts.query else ''))
    response = conn.getresponse()
    body = response.read().decode('utf-8', 'replace')
    return response.status, response.getheaders(), body


def wait_https(url, timeout=120):
    end = time.time() + timeout
    while time.time() < end:
        try:
            status, _, _ = request('GET', url)
            if status < 500:
                return True
        except OSError:
            pass
        time.sleep(3)
    return False


def run():
    status, headers, _ = request('GET', 'http://localhost/tfm/ru')
    location = dict(headers).get('Location', '')
    check('http перенаправляет на https', status in (301, 308) and location.startswith('https://localhost/'),
          f'{status} {location}')

    # Цепочка перенаправлений по https: не больше трёх (язык, косая черта).
    url, hops, status = 'https://localhost/tfm', 0, 0
    while hops < 6:
        status, headers, body = request('GET', url)
        location = dict(headers).get('Location')
        if status not in (301, 302, 303, 307, 308) or not location:
            break
        url = urllib.parse.urljoin(url, location)
        hops += 1
    check('страница серии открывается по https без зацикливания', status == 200 and hops <= 3 and url.startswith('https://'),
          f'{status} после {hops} перенаправлений, {url}')
    links = re.findall(r'href="(https?://localhost[^"]*)"', body)
    check('ссылки на странице - https', links and all(link.startswith('https://') for link in links),
          next((link for link in links if not link.startswith('https://')), ''))
    header_map = {k.lower(): v for k, v in headers}
    check('заголовок HSTS', 'max-age=' in header_map.get('strict-transport-security', ''))
    cookies = [v for k, v in headers if k.lower() == 'set-cookie' and v.startswith('OJSSID=')]
    check('cookie сессии с флагом Secure', cookies and all('secure' in c.lower() for c in cookies), '; '.join(cookies))

    try:
        request('GET', 'http://localhost:8081/')
        check('порт 8081 закрыт', False, 'ответил')
    except OSError:
        check('порт 8081 закрыт', True)
    running = subprocess.run(['docker', 'ps', '--format', '{{.Names}}'], capture_output=True, text=True).stdout.split()
    check('Mailpit не запущен', 'vestnik_ojs_mail' not in running and 'vestnik_ojs_proxy' in running)

    status, headers, body = request('GET', 'https://localhost/tfm/ru/login')
    action = re.search(r'id="login"[^>]*action="([^"]+)"|action="([^"]+)"[^>]*id="login"', body)
    target = (action.group(1) or action.group(2)) if action else ''
    check('форма входа отправляется по https', target.startswith('https://localhost/'), target)


def main():
    if not CONFIG.exists():
        sys.exit('Нет config.inc.php')
    original = CONFIG.read_bytes()
    prep = prepare_module()
    env = dict(os.environ, SITE_DOMAIN='localhost', ACME_EMAIL='noreply@example.org')
    try:
        CONFIG.write_bytes(prep.apply(original.decode('utf-8'), prep.settings('localhost')).encode('utf-8'))
        print('config.inc.php: серверные настройки для localhost (временно)')
        subprocess.run(COMPOSE + ['up', '-d', '--remove-orphans'], cwd=ROOT, env=env, check=True)
        # Сервис с профилем compose не запускает, но и уже запущенный не
        # останавливает: на сервере контейнера Mailpit не будет вовсе.
        subprocess.run(['docker', 'stop', 'vestnik_ojs_mail'], capture_output=True)
        if not wait_https('https://localhost/tfm/ru'):
            check('стенд за прокси поднялся', False, 'нет ответа https://localhost за 2 минуты')
        else:
            run()
    finally:
        CONFIG.write_bytes(original)
        print('config.inc.php восстановлен')
        subprocess.run(['docker', 'compose', 'up', '-d', '--remove-orphans'], cwd=ROOT, check=False)
        for volume in ('vestnik_caddy-data', 'vestnik_caddy-config'):
            subprocess.run(['docker', 'volume', 'rm', '-f', volume], capture_output=True)
        print('стенд снова на http://localhost:8081, тома прокси удалены')
    failed = [name for name, ok in results if not ok]
    print(f'\n{len(results) - len(failed)} of {len(results)} checks passed')
    sys.exit(1 if failed or not results else 0)


if __name__ == '__main__':
    main()
