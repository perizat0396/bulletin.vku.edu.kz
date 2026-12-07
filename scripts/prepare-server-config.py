"""Настройки config.inc.php для сервера за HTTPS-прокси (docker-compose.prod.yml).

    python scripts/prepare-server-config.py DOMAIN [путь к config.inc.php]
"""
import re
import shutil
import sys
from pathlib import Path

sys.stdout.reconfigure(encoding='utf-8')

DOMAIN_RE = re.compile(r'^(?=.{1,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$')


def settings(domain):
    return {
        'base_url': f'"https://{domain}"',
        'allowed_hosts': f'"[\\"{domain}\\"]"',
        'force_ssl': 'On',
        'force_login_ssl': 'On',
        'trust_x_forwarded_for': 'On',
    }


def apply(text, values):
    """Заменяет строку `ключ = ...` (не закомментированную) для каждого ключа."""
    for key, value in values.items():
        pattern = re.compile(rf'^{re.escape(key)}\s*=.*$', re.M)
        found = pattern.findall(text)
        if len(found) != 1:
            raise SystemExit(f'{key}: ожидалась одна строка в config.inc.php, найдено {len(found)}')
        text = pattern.sub(lambda m: f'{key} = {value}', text, count=1)
    return text


def main():
    if len(sys.argv) < 2:
        sys.exit(__doc__)
    domain = sys.argv[1].strip().lower().removeprefix('https://').removeprefix('http://').rstrip('/')
    if not DOMAIN_RE.match(domain):
        sys.exit(f'Не похоже на домен: {sys.argv[1]}')
    path = Path(sys.argv[2]) if len(sys.argv) > 2 else Path(__file__).resolve().parents[1] / 'config.inc.php'
    original = path.read_text(encoding='utf-8')
    values = settings(domain)
    updated = apply(original, values)
    if updated == original:
        print('Уже настроено, файл не менялся.')
        return
    backup = path.with_name(path.name + '.before-server')
    if not backup.exists():
        shutil.copy2(path, backup)
        print(f'Копия до изменений: {backup.name}')
    path.write_text(updated, encoding='utf-8', newline='')
    for key, value in values.items():
        print(f'  {key} = {value}')
    print('Готово. Дальше - [email] и секреты вручную (README, «Переезд на сервер»).')


if __name__ == '__main__':
    main()
