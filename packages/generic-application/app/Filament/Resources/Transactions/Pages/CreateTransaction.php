<?php

namespace App\Filament\Resources\Transactions\Pages;

use App\Filament\Resources\Transactions\TransactionResource;
use App\Models\Kas;
use App\Models\KasUnit;
use App\Models\Property;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class CreateTransaction extends CreateRecord
{
    protected static string $resource = TransactionResource::class;

    protected function fillForm(): void
    {
        $data = [];

        if ($buyerId = request()->query('buyer_id')) {
            $data['buyer_id'] = (int) $buyerId;
        }

        if ($propertyId = request()->query('property_id')) {
            $data['property_id'] = (int) $propertyId;
        }

        $this->form->fill($data);
    }

    protected function afterCreate(): void
    {
        $record = $this->record; // ✅ The newly created Transaction model
        $data = $this->data;     // ✅ The submitted form data

        // Update property status
        if (isset($data['property_status'])) {
            $property = Property::find($record->property_id);

            if ($property) {
                $newStatus = $data['property_status'] === 'sold' ? 'Sold' : 'Published';

                $property->update([
                    'status' => $newStatus,
                    'status_updated_at' => now(),
                ]);
            }
        }

        // Add commission payments to Kas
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
