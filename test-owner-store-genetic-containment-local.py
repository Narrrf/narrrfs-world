"""Verify Apache containment denies legacy /api/store mutators and allows only exact Owner Control V1 routes."""
import pathlib
import re

text = (pathlib.Path(__file__).resolve().parent / 'deploy/apache/narrrfs-emergency-containment.conf').read_text(encoding='utf-8')
expressions = re.findall(r'<LocationMatch "([^"]+)">\s*Require all denied\s*</LocationMatch>', text)
assert expressions, 'containment directives not found'


def is_denied(path: str) -> bool:
    for expr in expressions:
        if expr.startswith('(?i)'):
            if re.search(expr[4:], path, flags=re.IGNORECASE):
                return True
        elif re.search(expr, path):
            return True
    return False


# 1. Legacy unauthenticated /api/store/* mutation routes must be denied (including case and path-info variants)
for legacy_store in (
    '/api/store/create-item.php',
    '/api/store/update-item.php',
    '/api/store/delete-item.php',
    '/api/store/toggle-item-status.php',
    '/API/STORE/CREATE-ITEM.PHP',
    '/api/store/delete-item.php/extra',
):
    assert is_denied(legacy_store), f'Expected denied: {legacy_store}'

# 2. Legitimate player-facing /api/store/* read & purchase routes must remain allowed
for allowed_store in (
    '/api/store/items.php',
    '/api/store/purchase.php',
    '/api/store/inventory.php',
):
    assert not is_denied(allowed_store), f'Expected allowed: {allowed_store}'

# 3. Exact new Owner Control V1 routes must be allowed, while variants/neighbors are denied
new_owner_routes = (
    '/api/owner-control/v1/store/items.php',
    '/api/owner-control/v1/store/csrf.php',
    '/api/owner-control/v1/store/item-save.php',
    '/api/owner-control/v1/store/item-toggle.php',
    '/api/owner-control/v1/store/media-upload.php',
    '/api/owner-control/v1/genetic/items.php',
    '/api/owner-control/v1/genetic/csrf.php',
    '/api/owner-control/v1/genetic/item-save.php',
    '/api/owner-control/v1/genetic/item-toggle.php',
    '/api/owner-control/v1/genetic/asset-upload.php',
    '/api/owner-control/v1/player-store-gift.php',
    '/api/owner-control/v1/player-genetic-gift.php',
)
for route in new_owner_routes:
    assert not is_denied(route), f'Expected allowed: {route}'
    assert is_denied(route + '/extra'), f'Expected path-info denied: {route}/extra'
    assert is_denied(route + 'x'), f'Expected suffix denied: {route}x'

for denied_admin in (
    '/api/admin/store-management.php',
    '/api/admin/upload-store-item-image.php',
    '/api/admin/update-genetic-catalog-item.php',
    '/api/admin/genetic-management.php',
    '/admin-interface.html',
):
    assert is_denied(denied_admin), f'Expected denied: {denied_admin}'

print('PASS: Store legacy mutator containment and exact Owner Control Store/Genetic/Gift exceptions')
