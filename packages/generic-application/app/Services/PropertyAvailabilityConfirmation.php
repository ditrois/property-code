<?php

namespace App\Services;

use App\Models\Property;
use App\Models\PropertyStatusConfirmation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class PropertyAvailabilityConfirmation
{
    public static function canConfirm(Property $property, User $user): bool
    {
        return $property->status === 'Published' && (
            in_array($user->role, ['Admin', 'Property Lister'], true)
            || ($user->role === 'Promotor' && $property->property_lister_id === $user->id)
        );
    }

    public function confirm(Property $property, User $user, array $photos): PropertyStatusConfirmation
    {
        abort_unless(self::canConfirm($property, $user), 403);

        Validator::make(['photos' => $photos], [
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ])->validate();

        // Fresh uploads only, never client-supplied paths or existing gallery images.
        $directory = 'property/status-confirmations/'.$property->id.'/'.Str::uuid();
        $paths = [];
        try {
            foreach ($photos as $photo) {
                $path = $photo->store($directory, ['disk' => media_disk_name('private'), 'visibility' => 'private']);
                // Livewire's TemporaryUploadedFile may return a path even
                // when its underlying storage write returned false.
                if (! is_string($path) || $path === '' || ! media_disk('private')->exists($path)) {
                    throw new \RuntimeException('Evidence upload failed.');
                }
                $paths[] = $path;
            }
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages([
                'photos' => 'Bukti gagal disimpan. Coba unggah kembali; status properti belum dikonfirmasi.',
            ]);
        }

        return DB::transaction(function () use ($property, $user, $paths): PropertyStatusConfirmation {
            $current = Property::query()->lockForUpdate()->findOrFail($property->id);
            if (! self::canConfirm($current, $user)) {
                throw ValidationException::withMessages([
                    'photos' => 'Status atau penanggung jawab properti sudah berubah. Muat ulang halaman sebelum mengonfirmasi.',
                ]);
            }

            $confirmedAt = now();
            $confirmation = $current->statusConfirmations()->create([
                'confirmed_by' => $user->id,
                'photos' => $paths,
                'confirmed_at' => $confirmedAt,
                'confirmed_status' => 'Published',
            ]);
            $current->update(['status_updated_at' => $confirmedAt]);

            return $confirmation;
        });
    }

    public function confirmUnavailable(Property $property, User $user, string $status): PropertyStatusConfirmation
    {
        abort_unless(self::canConfirm($property, $user), 403);
        abort_unless(in_array($status, ['Sold', 'Cancel'], true), 422);

        return DB::transaction(function () use ($property, $user, $status): PropertyStatusConfirmation {
            $current = Property::query()->lockForUpdate()->findOrFail($property->id);
            abort_unless(self::canConfirm($current, $user), 403);
            $confirmedAt = now();
            $confirmation = $current->statusConfirmations()->create([
                'confirmed_by' => $user->id, 'photos' => [], 'confirmed_at' => $confirmedAt, 'confirmed_status' => $status,
            ]);
            $current->update(['status' => $status, 'status_updated_at' => $confirmedAt]);

            return $confirmation;
        });
    }
}
