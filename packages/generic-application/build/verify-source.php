<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$scope = json_decode(file_get_contents($root.'/BUILD_SCOPE.json'), true, flags: JSON_THROW_ON_ERROR);
if ($scope['full_application'] !== false || $scope['production_ready'] !== false
    || $scope['publication_scope'] !== 'generic_synthetic_slice_only'
    || $scope['private_runtime_publication_allowed'] !== false || $scope['generic_source_license'] !== 'MIT') {
    throw new RuntimeException('Wrong generic build scope');
}
$deny = ['.env', '.git/', 'runtime/', 'app/PrivateRuntime/', 'app/Filesystem/', 'database/data/',
    'database/migrations/', 'resources/recurring-issues/', 'resources/issue-operations/',
    'app/Services/RecurringIssues/', 'app/Services/IssueOperations/', 'app/Services/FbMarketplace',
    'public/products/', 'public/adminer.php', 'ops/', 'deploy/', '.github/'];
$seen = [];
foreach ($scope['files'] as $entry) {
    $name = $entry['path'];
    if (! preg_match('~\A[A-Za-z0-9_./-]+\z~D', $name) || str_starts_with($name, '/')
        || in_array('..', explode('/', $name), true) || isset($seen[$name])) {
        throw new RuntimeException('Invalid reviewed path');
    }
    foreach ($deny as $prefix) {
        if (str_starts_with($name, $prefix)) {
            throw new RuntimeException('Private path in generic module');
        }
    }
    $path = $root.'/'.$name;
    if (! is_file($path) || is_link($path) || realpath($path) !== $path
        || hash_file('sha256', $path) !== $entry['sha256']) {
        throw new RuntimeException('Reviewed source changed: '.$name);
    }
    $seen[$name] = true;
}
foreach (['PRIVATE_RUNTIME_SCOPE.json', 'runtime/private', 'app/PrivateRuntime', '.env', '.env.production', 'storage'] as $private) {
    if (file_exists($root.'/'.$private) || is_link($root.'/'.$private)) {
        throw new RuntimeException('Unexpected operating runtime');
    }
}
echo json_encode(['verified_source_files' => count($seen), 'generic_license' => 'MIT',
    'private_runtime_included' => false, 'full_application' => false, 'deployment_allowed' => false], JSON_THROW_ON_ERROR).PHP_EOL;
