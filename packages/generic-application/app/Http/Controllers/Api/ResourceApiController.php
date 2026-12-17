<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ResourceApiController extends Controller
{
    public function index(Request $request, string $resource): JsonResponse
    {
        $cfg = $this->config($resource);
        $modelClass = $cfg['model'];

        $perPage = (int) $request->query('per_page', 20);
        if ($perPage < 1 || $perPage > 100) {
            $perPage = 20;
        }

        $query = $modelClass::query()->with($cfg['with'] ?? []);

        $fillable = (new $modelClass)->getFillable();
        $filters = (array) $request->query('filter', []);
        foreach ($filters as $field => $value) {
            if (in_array($field, $fillable, true) || $field === 'id') {
                $query->where($field, $value);
            }
        }

        if ($q = $request->query('q')) {
            foreach (['title', 'name', 'caption', 'username'] as $col) {
                if (in_array($col, $fillable, true)) {
                    $query->orWhere($col, 'like', '%'.$q.'%');
                }
            }
        }

        $sortField = $request->query('sort_by');
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        if ($sortField && (in_array($sortField, $fillable, true) || $sortField === 'id' || $sortField === 'created_at' || $sortField === 'updated_at')) {
            $query->orderBy($sortField, $sortDir);
        } else {
            $query->latest('id');
        }

        $paginator = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'data' => $paginator->getCollection()->map(fn (Model $record) => $this->serialize($record, $resource)),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'links' => [
                'first' => $paginator->url(1),
                'last' => $paginator->url($paginator->lastPage()),
                'prev' => $paginator->previousPageUrl(),
                'next' => $paginator->nextPageUrl(),
            ],
        ]);
    }

    public function show(string $resource, string $id): JsonResponse
    {
        $cfg = $this->config($resource);
        $modelClass = $cfg['model'];

        $record = $modelClass::query()->with($cfg['with'] ?? [])->find($id);
        if (! $record) {
            return $this->notFound($resource);
        }

        return response()->json(['data' => $this->serialize($record, $resource)]);
    }

    public function store(Request $request, string $resource): JsonResponse
    {
        $cfg = $this->config($resource);
        $this->assertWritable($cfg, $resource);

        $modelClass = $cfg['model'];
        $payload = $this->extractFillable($request, new $modelClass, $cfg['write_excluded'] ?? []);

        try {
            $record = $modelClass::create($payload);
        } catch (QueryException $e) {
            return response()->json([
                'error' => 'Database rejected the payload.',
                'detail' => $e->getMessage(),
            ], 422);
        }

        $record->load($cfg['with'] ?? []);

        return response()->json(['data' => $this->serialize($record, $resource)], 201);
    }

    public function update(Request $request, string $resource, string $id): JsonResponse
    {
        $cfg = $this->config($resource);
        $this->assertWritable($cfg, $resource);

        $modelClass = $cfg['model'];
        $record = $modelClass::query()->find($id);
        if (! $record) {
            return $this->notFound($resource);
        }

        $payload = $this->extractFillable($request, $record, $cfg['write_excluded'] ?? []);

        try {
            $record->fill($payload)->save();
        } catch (QueryException $e) {
            return response()->json([
                'error' => 'Database rejected the payload.',
                'detail' => $e->getMessage(),
            ], 422);
        }

        $record->load($cfg['with'] ?? []);

        return response()->json(['data' => $this->serialize($record, $resource)]);
    }

    public function destroy(string $resource, string $id): JsonResponse
    {
        $cfg = $this->config($resource);
        $this->assertWritable($cfg, $resource);

        $modelClass = $cfg['model'];
        $record = $modelClass::query()->find($id);
        if (! $record) {
            return $this->notFound($resource);
        }

        $record->delete();

        return response()->json(['data' => ['id' => (int) $id, 'deleted' => true]]);
    }

    private function serialize(Model $record, string $resource): array
    {
        $fields = (array) config("api.response_fields.{$resource}", []);
        $data = array_intersect_key($record->attributesToArray(), array_flip($fields));

        foreach ($record->getRelations() as $name => $relation) {
            $allowed = (array) config("api.relation_response_fields.{$name}", []);
            if ($allowed === []) {
                continue;
            }
            $key = Str::snake($name);
            if ($relation === null) {
                $data[$key] = null;
            } elseif ($relation instanceof Model) {
                $data[$key] = array_intersect_key($relation->attributesToArray(), array_flip($allowed));
            } elseif ($relation instanceof Collection) {
                $data[$key] = $relation->map(fn (Model $item) => array_intersect_key($item->attributesToArray(), array_flip($allowed)))->all();
            }
        }

        return $data;
    }

    private function config(string $resource): array
    {
        $resources = (array) config('api.resources', []);
        if (! isset($resources[$resource])) {
            throw new HttpException(404, "Unknown resource: {$resource}");
        }

        return $resources[$resource];
    }

    private function assertWritable(array $cfg, string $resource): void
    {
        if (! empty($cfg['read_only'])) {
            throw new HttpException(405, "Resource '{$resource}' is read-only.");
        }
    }

    private function extractFillable(Request $request, Model $model, array $excluded = []): array
    {
        $fillable = array_values(array_diff($model->getFillable(), $excluded));
        $payload = $request->only($fillable);

        if (array_key_exists('password', $payload) && $payload['password'] !== null && $payload['password'] !== '') {
            $needsHash = ! preg_match('/^\$2[axy]\$/', $payload['password']);
            if ($needsHash && ! in_array('password', array_keys($model->getCasts()), true)) {
                $payload['password'] = Hash::make($payload['password']);
            }
        }

        return $payload;
    }

    private function notFound(string $resource): JsonResponse
    {
        return response()->json(['error' => "Record not found in {$resource}."], 404);
    }
}
