@php
    $payments = $getState() ?? [];
@endphp

@if(count($payments) > 0)
    <div style="width: 100%; overflow-x: auto;">
        <table style="min-width: 100%; border-collapse: collapse; border-spacing: 0;">
            <thead style="background-color: #f9fafb;">
                <tr>
                    <th style="padding: 0.75rem 1.5rem; text-align: left; font-size: 0.75rem; font-weight: 500; color: #6b7280; letter-spacing: 0.05em; text-transform: uppercase; border-bottom: 1px solid #e5e7eb;">Date</th>
                    <th style="padding: 0.75rem 1.5rem; text-align: right; font-size: 0.75rem; font-weight: 500; color: #6b7280; letter-spacing: 0.05em; text-transform: uppercase; border-bottom: 1px solid #e5e7eb;">Amount</th>
                    <th style="padding: 0.75rem 1.5rem; text-align: left; font-size: 0.75rem; font-weight: 500; color: #6b7280; letter-spacing: 0.05em; text-transform: uppercase; border-bottom: 1px solid #e5e7eb;">Notes</th>
                </tr>
            </thead>
            <tbody style="background-color: white;">
                @foreach($payments as $payment)
                    <tr style="border-bottom: 1px solid #e5e7eb;">
                        <td style="padding: 1rem 1.5rem; white-space: nowrap; font-size: 0.875rem; color: #111827;">
                            {{ \Carbon\Carbon::parse($payment['date'])->format('d M Y') }}
                        </td>
                        <td style="padding: 1rem 1.5rem; white-space: nowrap; font-size: 0.875rem; color: #111827; text-align: right;">
                            Rp {{ number_format($payment['amount'], 0, ',', '.') }}
                        </td>
                        <td style="padding: 1rem 1.5rem; font-size: 0.875rem; color: #6b7280;">
                            {{ $payment['notes'] ?? '-' }}
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot style="background-color: #f9fafb; border-top: 1px solid #e5e7eb;">
                <tr>
                    <td style="padding: 0.75rem 1.5rem; font-size: 0.875rem; font-weight: 500; color: #111827;" colspan="2">Total</td>
                    <td style="padding: 0.75rem 1.5rem; font-size: 0.875rem; font-weight: 500; color: #111827; text-align: right;">
                        Rp {{ number_format(collect($payments)->sum('amount'), 0, ',', '.') }}
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>
@else
    <div class="text-sm text-gray-500">No commission payments recorded.</div>
@endif