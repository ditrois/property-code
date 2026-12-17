<?php

namespace App\Filament\Resources\Transactions\Pages;

use App\Filament\Resources\Transactions\TransactionResource;
use App\Models\Kas;
use App\Models\KasUnit;
use App\Models\Property;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class EditTransaction extends EditRecord
{
    protected static string $resource = TransactionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->success()
            ->title('Transaksi berhasil disimpan');
    }

    protected function fillForm(): void
    {
        Log::info('Starting form fill', ['transaction_id' => $this->getRecord()->id]);

        $this->callHook('beforeFill');

        $data = $this->getRecord()->toArray();
        Log::debug('Initial form data', $data);

        // Get the property status and set the property_status field
        $property = $this->getRecord()->property;

        if ($property) {
            Log::debug('Found property', [
                'property_id' => $property->id,
                'current_status' => $property->status,
                'status_lowercase' => strtolower($property->status),
            ]);

            $data['property_status'] = strtolower($property->status) === 'sold' ? 'sold' : 'available';
            Log::info('Set property_status', [
                'property_status' => $data['property_status'],
                'condition' => strtolower($property->status) === 'sold' ? 'sold' : 'available',
            ]);
        } else {
            Log::warning('No property found for transaction', ['transaction_id' => $this->getRecord()->id]);
        }

        Log::debug('Filling form with data', $data);
        $this->form->fill($data);

        $this->callHook('afterFill');
        Log::info('Form fill completed', ['transaction_id' => $this->getRecord()->id]);
    }

    protected function afterSave(): void
    {
        $record = $this->record; // ✅ the saved Transaction model
        $data = $this->data;     // ✅ the submitted form data

        // Update property status
        if (isset($data['property_status'])) {
            $property = Property::find($record->property_id);

            if ($property) {
                $newStatus = $data['property_status'] === 'sold' ? 'Sold' : 'Published';

                $updated = $property->update([
                    'status' => $newStatus,
                    'status_updated_at' => now(),
                ]);
            }
        }

        // Sync commission payments with Kas
        // Delete existing Kas entries for this transaction
        Kas::where('transaction_id', $record->id)
            ->where('category', Kas::CATEGORY_COMMISSION)
            ->delete();

        // Add new commission payments to Kas
        if (isset($data['commission_payments']) && is_array($data['commission_payments'])) {
            foreach ($data['commission_payments'] as $payment) {
                if (isset($payment['amount']) && $payment['amount'] > 0) {
                    Kas::create([
                        'type' => Kas::TYPE_INCOME,
                        'amount' => $payment['amount'],
                        'description' => 'Komisi - '.($record->property->title ?? 'Transaksi #'.$record->id),
                        'notes' => $payment['notes'] ?? null,
                        'transaction_date' => $payment['date'] ?? now(),
                        'transaction_id' => $record->id,
                        'category' => Kas::CATEGORY_COMMISSION,
                        'kas_unit_id' => KasUnit::propertyId(),
                        'created_by' => Auth::id(),
                    ]);
                }
            }
        }

        $record->syncBagiHasilKas(Auth::id());
    }
}
