import base64
from datetime import datetime, timezone
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile


def publish(payload):
    root = Path('/var/www/tudoprapet/current')
    files = {name: base64.b64decode(data) for name, data in payload['files'].items()}

    def verify_sources():
        for name, expected in payload['expected'].items():
            path = root / name
            if expected is None:
                if path.exists() and path.read_bytes() != files[name]:
                    raise ValueError('Existing destination differs: ' + name)
            elif not path.exists() or hashlib.sha256(path.read_bytes()).hexdigest() != expected:
                raise ValueError('Source changed since inspection: ' + name)

    verify_sources()
    bundle = next(name for name in files if name.endswith('.js'))
    with tempfile.TemporaryDirectory(prefix='tpp-freight-') as temporary:
        stage = Path(temporary)
        for name, data in files.items():
            path = stage / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(data)
            if name.endswith('.php'): subprocess.run(['php', '-l', str(path)], check=True)
            if name.endswith('.js'): subprocess.run(['node', '--check', '--input-type=module'], input=data, check=True)
        for name, data in payload['tests'].items():
            path = stage / 'backend/app' / name
            path.write_bytes(base64.b64decode(data))
            if name.endswith('.php'): subprocess.run(['php', str(path)], check=True)
            else: subprocess.run(['node', str(path), str(stage / bundle)], check=True)
    if payload['validate_only']:
        print(json.dumps({'state': 'validated', 'bundle': bundle}))
        return

    backup = root.parent / 'backups' / ('freight-credits-' + datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
    backup.mkdir(parents=True, mode=0o700, exist_ok=False)
    for name in files:
        current = root / name
        if current.exists():
            target = backup / name
            target.parent.mkdir(parents=True, exist_ok=True)
            target.write_bytes(current.read_bytes())
    (backup / 'expected.json').write_text(json.dumps(payload['expected'], indent=2))
    # Snapshot only this import's existing rows, never credentials or other ledgers.
    snapshot = """<?php
require '/var/www/tudoprapet/current/backend/bootstrap.php';
echo json_encode(Database::connection()->query("SELECT * FROM marketplace_receivables WHERE provider='mercadopago_shipping'")->fetchAll());
"""
    result = subprocess.run(['php'], input=snapshot.encode(), capture_output=True, check=True)
    (backup / 'shipping-before.json').write_bytes(result.stdout)
    verify_sources()

    def atomic(destination, content):
        fd, temporary = tempfile.mkstemp(prefix='.freight-', dir=destination.parent)
        try:
            with os.fdopen(fd, 'wb') as stream:
                stream.write(content)
                stream.flush()
                os.fsync(stream.fileno())
            os.chmod(temporary, 0o644)
            os.replace(temporary, destination)
        finally:
            if os.path.exists(temporary): os.unlink(temporary)

    # Backend accepts the new fields before the frontend starts requesting them.
    order = ['backend/app/MercadoPagoShipping.php', 'backend/app/Repositories.php',
        'backend/app/Integrations.php', bundle, 'dist/index.html']
    for name in order:
        atomic(root / name, files[name])
    source = root / 'deploy/hub-freight'
    source.mkdir(parents=True, exist_ok=True)
    for name, data in payload['sources'].items(): atomic(source / name, base64.b64decode(data))
    (backup / 'published.json').write_text(json.dumps({name: hashlib.sha256(data).hexdigest() for name, data in files.items()}, indent=2))
    print(json.dumps({'state': 'published', 'backup': str(backup), 'bundle': bundle}))


if __name__ == '__main__':
    here = Path(__file__).resolve().parent
    workspace = here.parents[1]
    stage = workspace / '.local/hub-freight-staged'
    expected = json.loads((stage / 'expected.json').read_text())
    payload = {
        'validate_only': '--validate-only' in sys.argv,
        'expected': expected,
        'files': {name: base64.b64encode((stage / name).read_bytes()).decode() for name in expected},
        'tests': {name: base64.b64encode((here / name).read_bytes()).decode() for name in ['shipping_test.php', 'receivables_test.cjs']},
        'sources': {path.name: base64.b64encode(path.read_bytes()).decode() for path in here.iterdir() if path.is_file()},
    }
    encoded = base64.b64encode(json.dumps(payload).encode()).decode()
    source = Path(__file__).read_text().split("\nif __name__ == '__main__':", 1)[0]
    output = workspace / '.local/hub-freight-release.py'
    output.write_text(source + f'\npublish(json.loads(base64.b64decode("{encoded}")))\n', encoding='ascii')
    print(json.dumps({'script': str(output), 'validate_only': payload['validate_only']}))
