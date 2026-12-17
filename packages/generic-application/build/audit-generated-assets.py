"""Verify only the assets emitted by the reviewed standalone rehearsal."""
import hashlib
import json
from pathlib import Path, PurePosixPath
import sys


def digest(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


package = Path(__file__).resolve().parents[1]
public = Path(sys.argv[1]).resolve(strict=True)
objects = list(public.rglob('*'))
assert not any(path.is_symlink() for path in objects)
files = {path.relative_to(public).as_posix(): path for path in objects if path.is_file()}

vite = json.loads(files['build/manifest.json'].read_bytes())
vite_files = set()
for entry in vite.values():
    for name in [entry['file'], *entry.get('css', []), *entry.get('assets', [])]:
        assert PurePosixPath(name).parent == PurePosixPath('assets')
        assert PurePosixPath(name).suffix in {'.js', '.css'}
        vite_files.add('build/'+name)
assert vite_files == {name for name in files if name.startswith('build/assets/')}
for name in ('resources/css/app.css', 'resources/js/app.js', 'resources/js/property-gallery.js'):
    assert vite[name]['isEntry']

assert digest(files['catalogue/illustration.svg']) == digest(package/'public/catalogue/illustration.svg')
remaining = set(files) - vite_files - {'build/manifest.json', 'catalogue/illustration.svg'}
vendor = package/'vendor/filament'
known = {digest(path) for path in vendor.rglob('*')
         if path.suffix in {'.css', '.js', '.woff2'} and path.is_file() and not path.is_symlink()}
fonts = set()
for name in remaining:
    assert name.startswith(('css/filament/', 'js/filament/', 'fonts/filament/filament/inter/')), name
    assert digest(files[name]) in known, name
    if name.endswith('.woff2'):
        assert files[name].read_bytes().startswith(b'wOF2')
        fonts.add(name)
assert len(remaining) == 41 and len(fonts) == 7

lock = json.loads((package/'package-lock.json').read_bytes())['packages']
expected_notices = {'filament-4.17.5.txt', 'inter-ofl.txt'}
for name in ('axios', 'glightbox', 'tailwindcss', 'rolldown', 'vite'):
    expected_notices.add(name+'-'+lock['node_modules/'+name]['version']+'.txt')
expected_notices.add('rolldown-'+lock['node_modules/rolldown']['version']+'-third-party.txt')
assert expected_notices == {path.name for path in (package/'notices').glob('*.txt') if path.stat().st_size}

print(json.dumps({
    'emitted_assets': len(files), 'vite_assets': len(vite_files), 'filament_assets_hash_matched': len(remaining),
    'inter_fonts_hash_matched': len(fonts), 'version_matched_notices': len(expected_notices),
    'legacy_media_used': False, 'full_application_asset_audit': False,
    'emitted_asset_manifest_sha256': hashlib.sha256(json.dumps(
        {name: digest(path) for name, path in files.items()}, sort_keys=True).encode()).hexdigest(),
}))
