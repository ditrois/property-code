<?php

declare(strict_types=1);

use App\Models\PropertyCategory;

return static function (Closure $request): array {
    $path = '/api/v1/property-categories';
    $credential = bin2hex(random_bytes(18));
    $headers = ['Authorization' => 'Bearer '.$credential];
    $payload = ['name' => 'Synthetic API Inventory', 'slug' => 'synthetic-api-inventory', 'id' => 10001];
    $previousConfig = config('api');
    $before = PropertyCategory::withTrashed()->count();
    config(['api' => [
        'resources' => ['property-categories' => ['model' => PropertyCategory::class, 'write_excluded' => ['image']]],
        'response_fields' => ['property-categories' => ['name', 'slug', 'id', 'full_path']],
    ]]);
    try {
        verify($request($path, 'POST', $payload)->getStatusCode() === 503, 'API writer failed open without a configured token');
        config(['api.write_token' => $credential]);
        verify($request($path, 'POST', $payload)->getStatusCode() === 401
            && $request($path, 'POST', $payload, ['X-API-Token' => 'invalid-fixture'])->getStatusCode() === 401
            && PropertyCategory::withTrashed()->count() === $before, 'Unauthorized API call modified fixture inventory');
        verify($request('/api/v1/users', 'POST', [], $headers)->getStatusCode() === 404, 'Unreviewed API resources must not be mounted');
        $response = $request($path, 'POST', $payload + ['image' => 'ignored-fixture.png'], $headers);
        verify($response->getStatusCode() === 201, 'Authorized resource create failed');
        $row = PropertyCategory::query()->where('slug', $payload['slug'])->sole();
        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR)['data'];
        verify($row->id !== $payload['id'] && $row->image === null && $row->id === $body['id']
            && $row->full_path === $payload['name'] && ! array_key_exists('image', $body),
            'Fixture create failed to apply explicit write and response fields');

        $item = $path.'/'.$row->id;
        verify($request($item, 'PATCH', ['name' => 'Denied Update'])->getStatusCode() === 401
            && $request($item, 'DELETE')->getStatusCode() === 401 && $row->fresh()->name === $payload['name'],
            'Unauthorized update or delete changed the category');
        verify($request($item, 'PATCH', ['name' => 'Renamed API Inventory'], $headers)->getStatusCode() === 200
            && $row->fresh()->full_path === 'Renamed API Inventory', 'Authorized update did not persist');
        verify($request($item, 'DELETE', [], $headers)->getStatusCode() === 200
            && PropertyCategory::query()->find($row->id) === null && PropertyCategory::withTrashed()->find($row->id)?->trashed()
            && PropertyCategory::query()->count() === $before, 'Authorized remove did not preserve the expected soft-deleted row');
    } finally {
        config(['api' => $previousConfig]);
    }

    return ['disabled_and_invalid_no_write', 'unreviewed_resources_not_mounted', 'create_with_field_allowlist',
        'unauthorized_patch_delete_no_write', 'authorized_update', 'authorized_soft_delete'];
};
