"""Validate and publish the prepared Hub fixes over SSH stdin."""
import base64
from datetime import datetime, timezone
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile


def apply_release(payload):
    root = Path('/var/www/tudoprapet/current')
    files = {key: base64.b64decode(value) for key, value in payload['files'].items()}
    for name, expected in payload['expected'].items():
        destination = root / name
        if expected is None:
            if destination.exists() and destination.read_bytes() != files[name]:
                raise ValueError('New destination already has different content: ' + name)
        elif not destination.exists() or hashlib.sha256(destination.read_bytes()).hexdigest() != expected:
            raise ValueError('The inspected source changed: ' + name)

    with tempfile.TemporaryDirectory(prefix='tpp-photos-payments-') as temporary:
        stage = Path(temporary)
        for name, data in files.items():
            destination = stage / name
            destination.parent.mkdir(parents=True, exist_ok=True)
            destination.write_bytes(data)
            if name.endswith('.php'):
                subprocess.run(['php', '-l', str(destination)], check=True)
            elif name.endswith('.js'):
                subprocess.run(['node', '--check', '--input-type=module'], input=data, check=True)
        for name, data in payload['tests'].items():
            path = stage / 'backend/app' / name
            path.write_bytes(base64.b64decode(data))
            subprocess.run(['php', str(path)], check=True)
        subprocess.run(['php', str(root / 'backend/tests/profit_test.php')], check=True)

        # Exercise the staged repository against the live database in read-only mode.
        # No session, token refresh, sync or mutation endpoint is involved.
        probe = '''<?php
require ROOT . '/backend/app/Env.php';
foreach ([ROOT . '/.env', dirname(ROOT) . '/.env', '/etc/tudoprapet-hub.env'] as $env) {
    if (is_file($env)) { Env::load($env); break; }
}
foreach (['Database','Crypto','Http','Profit'] as $class) require ROOT . '/backend/app/' . $class . '.php';
require STAGE . '/backend/app/Repositories.php';
date_default_timezone_set('America/Sao_Paulo');
$db=Database::connection();
$db->exec('SET TRANSACTION READ ONLY');
$db->beginTransaction();
try {
    $companies=HubRepository::companyIds('all');
    $data=HubRepository::mlReceivables(date('Y-m-01'),date('Y-m-t'),$companies);
    foreach($data['items'] as $row){
        if($row['net']===null){if($row['deductions']!==null)throw new RuntimeException('Unconfirmed deduction.');continue;}
        if(abs($row['gross']-$row['deductions']-$row['net'])>0.005)throw new RuntimeException('Gross/net identity failed.');
    }
    $listings=HubRepository::mlListings($companies);
    echo json_encode(['state'=>'repository-verified','totals'=>$data['totals'],'pending'=>$data['pending_all'],'photos_missing'=>$listings['photos_missing']],JSON_UNESCAPED_SLASHES).PHP_EOL;
} finally { $db->rollBack(); }
'''
        definitions = '<?php\ndefine("ROOT",' + json.dumps(str(root)) + ');\ndefine("STAGE",' + json.dumps(str(stage)) + ');\n'
        subprocess.run(['php'], input=(definitions + probe.removeprefix('<?php')).encode(), check=True)
    if payload['validate_only']:
        print(json.dumps({'state': 'validated', 'files': list(files)}))
        return

    backup = root.parent / 'backups' / ('photos-payments-' + datetime.now(timezone.utc).strftime('%Y%m%dT%H%M%SZ'))
    backup.mkdir(parents=True, mode=0o700, exist_ok=False)
    for name in files:
        current = root / name
        if current.exists():
            path = backup / name
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(current.read_bytes())
    (backup / 'expected.json').write_text(json.dumps(payload['expected'], indent=2))

    def atomic(destination, content):
        destination.parent.mkdir(parents=True, exist_ok=True)
        fd, name = tempfile.mkstemp(prefix='.photos-payments-', dir=destination.parent)
        try:
            with os.fdopen(fd, 'wb') as stream:
                stream.write(content)
                stream.flush()
                os.fsync(stream.fileno())
            os.chmod(name, 0o644)
            os.replace(name, destination)
        finally:
            if os.path.exists(name): os.unlink(name)

    # Helper classes/assets precede their callers; HTML is always switched last.
    order = ['backend/app/PaymentDisplay.php', 'backend/app/ListingPhoto.php',
        'backend/app/Integrations.php', 'backend/app/Repositories.php']
    order += [name for name in files if name.startswith('dist/assets/')]
    order += ['dist/index.html']
    for name in order:
        destination = root / name
        expected = payload['expected'][name]
        if expected is not None and hashlib.sha256(destination.read_bytes()).hexdigest() != expected:
            raise ValueError('Source changed immediately before publication: ' + name)
        atomic(destination, files[name])
    source = root / 'deploy/hub-data'
    source.mkdir(parents=True, exist_ok=True)
    for name, encoded in payload['sources'].items():
        atomic(source / name, base64.b64decode(encoded))
    (backup / 'published.json').write_text(json.dumps({name: hashlib.sha256(data).hexdigest() for name, data in files.items()}, indent=2))
    print(json.dumps({'state': 'published', 'backup': str(backup), 'files': list(files)}))


if __name__ == '__main__':
    here = Path(__file__).resolve().parent
    workspace = here.parents[1]
    stage = workspace / '.local/hub-data-staged'
    expected = json.loads((stage / 'expected.json').read_text())
    payload = {
        'validate_only': '--validate-only' in sys.argv,
        'expected': expected,
        'files': {name: base64.b64encode((stage / name).read_bytes()).decode() for name in expected},
        'tests': {name: base64.b64encode((here / name).read_bytes()).decode() for name in ['payment_display_test.php', 'listing_photo_test.php']},
        'sources': {path.name: base64.b64encode(path.read_bytes()).decode() for path in here.iterdir() if path.is_file()},
    }
    encoded = base64.b64encode(json.dumps(payload).encode()).decode()
    source = Path(__file__).read_text().split("\nif __name__ == '__main__':", 1)[0]
    output = workspace / '.local/hub-data-release.py'
    output.write_text(source + f'\napply_release(json.loads(base64.b64decode("{encoded}")))\n', encoding='ascii')
    print(json.dumps({'script': str(output), 'validate_only': payload['validate_only']}))
