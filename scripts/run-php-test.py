"""Запуск PHP-сценариев проверки (test-*.php) в контейнере OJS.

    python scripts/run-php-test.py test-journal-rules.php all
    python scripts/run-php-test.py test-permissions.php all
"""
import re
import subprocess
import sys
from pathlib import Path

sys.stdout.reconfigure(encoding="utf-8")

ROOT = Path(__file__).resolve().parents[1]
CONFIG = ROOT / 'config.inc.php'
APP = 'vestnik_ojs_app'
TOOLS = '/var/www/html/tools'
# Помощники, которые копируются в контейнер вместе со сценарием.
HELPERS = ('workflow-fixtures.php', 'editorial-roles.php', 'journals.json')


def main():
    if len(sys.argv) < 2 or not re.fullmatch(r'test-[a-z0-9-]+\.php', sys.argv[1]):
        sys.exit(__doc__)
    script, args = sys.argv[1], sys.argv[2:]
    files = [script, *(h for h in HELPERS if (ROOT / 'scripts' / h).exists())]
    for name in files:
        subprocess.run(['docker', 'cp', str(ROOT / 'scripts' / name), f'{APP}:{TOOLS}/{name}'], check=True)
    original = CONFIG.read_bytes()
    text = original.decode('utf-8')
    CONFIG.write_bytes(re.sub(r'^(altcha_on_login\s*=\s*).*$', lambda m: m.group(1) + 'off', text, count=1, flags=re.M).encode('utf-8'))
    try:
        code = subprocess.run(['docker', 'exec', APP, 'php', f'{TOOLS}/{script}', *args]).returncode
    finally:
        CONFIG.write_bytes(original)
        subprocess.run(['docker', 'exec', '-u', 'root', APP, 'rm', '-f', *(f'{TOOLS}/{n}' for n in files)])
        print('config.inc.php восстановлен (ALTCHA на входе включена)')
    sys.exit(code)


if __name__ == '__main__':
    main()
