<?php
declare(strict_types=1);

/** Ensures Partner V1 stays explicitly gated and narrowly Apache-allowlisted. */
function partner_containment_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('ASSERTION FAILED: ' . $message);
    }
}

$root = __DIR__;
$policies = require $root . '/api/config/admin-route-policies.php';
$expected = [
    'owner_control.partner_management.ui.v1' => ['GET', 'HEAD'],
    'owner_control.partner_management.read.v1' => ['GET', 'HEAD'],
    'owner_control.partner_management.csrf.v1' => ['POST'],
    'owner_control.partner_management.save.v1' => ['POST'],
    'owner_control.partner_management.media_upload.v1' => ['POST'],
];
foreach ($expected as $route => $methods) {
    $policy = $policies['routes'][$route] ?? null;
    partner_containment_assert(is_array($policy), $route . ' is registered');
    partner_containment_assert(($policy['ownerOnly'] ?? false) === true, $route . ' is owner-only');
    partner_containment_assert(($policy['methods'] ?? null) === $methods, $route . ' has exact methods');
}
partner_containment_assert(($policies['routes']['owner_control.partner_management.save.v1']['csrf'] ?? false) === true, 'save requires CSRF');
partner_containment_assert(($policies['routes']['owner_control.partner_management.media_upload.v1']['csrf'] ?? false) === true, 'upload requires CSRF');
partner_containment_assert(($policies['routes']['owner_control.partner_management.save.v1']['contentTypes'] ?? null) === ['application/json'], 'save is JSON only');
partner_containment_assert(($policies['routes']['owner_control.partner_management.media_upload.v1']['contentTypes'] ?? null) === ['multipart/form-data'], 'upload is multipart only');

$containment = (string)file_get_contents($root . '/deploy/apache/narrrfs-emergency-containment.conf');
foreach (['partners.php', 'partner-csrf.php', 'partner-save.php', 'partner-media-upload.php'] as $endpoint) {
    partner_containment_assert(str_contains($containment, '/api/owner-control/v1/' . str_replace('.', '\\.', $endpoint)), $endpoint . ' is an exact Apache exception');
}
partner_containment_assert(!str_contains($containment, '/api/admin/partner-management'), 'legacy Partner Admin route remains contained');

echo "PASS owner partner policy and containment tests\n";
