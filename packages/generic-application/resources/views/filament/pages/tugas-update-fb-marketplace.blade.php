<x-filament-panels::page>
    <x-fb-marketplace-workflow>
    @php($service = app(\App\Contracts\MarketplaceStaffRuntime::class))
    @php($work = $this->work())
    <section class="space-y-3">
        <h2 class="text-xl font-semibold">Perubahan sumber → update exact listing yang sudah ada</h2>
        <p>{{ $service->sourceClockGuidance() }}: freshness baseline mengikuti perubahan judul/harga/basis/jenis/visibility; edit foto atau metadata tidak membatalkan bukti judul/harga. Bukti owner/buyer tetap wajib setelah observasi negatif terbaru.</p>
        <p>Metadata clock: {{ \App\Models\Property::withTrashed()->count() }} sumber; {{ \App\Models\Property::withTrashed()->whereNull('fb_title_price_changed_at')->count() }} clock belum tersedia. Hanya diagnostik migrasi, bukan bukti approval.</p>
        <p>Issue update: {{ $work['issue_gate']['version'] }} — {{ $work['issue_gate']['allow_update_issue'] ? 'Ada perubahan judul/harga atau Sold/Cancel; eligible untuk task update exact offer.' : 'Tidak ada perubahan actionable; jangan membuat issue update atau komentar.' }} Pending: {{ $work['issue_gate']['pending_update_count'] }} (judul/harga: {{ $work['title_price_update_count'] }}; Sold/Cancel: {{ $work['availability_update_count'] }}).</p>
        <p>{{ $service->updateIssueGuidance() }}</p>
        <p>Bandingkan judul, harga, basis/periode, jenis transaksi dan price visibility dengan baseline terverifikasi atau titik awal histori yang secara eksplisit diterima owner. Acceptance bukan hasil readback/approval Facebook. Mengubah sumber tidak menyegarkan baseline otomatis. Semua listing lama tetap tercatat, termasuk &gt;3/profil.</p>
        <p>Ubah hanya judul/angka harga/unit/penyebutan harga yang memang berubah; pertahankan kode/varian, foto, lokasi, kontak dan field lain. Verifikasi saved owner + buyer sebelum menyimpan baseline baru. Tidak ada repost atau writer Facebook di server.</p>
        <p>Source non-Published: availability perlu diperiksa; jangan menyebut Cancel sebagai transaksi Sold. HTTP error bukan bukti status.</p>
        <p>{{ $work['baseline_count'] }} record memiliki baseline historis/belum terverifikasi, bukan mismatch yang sudah terbukti.</p>
        <p>{{ $work['other_review_count'] }} review baseline/status selain Sold/Cancel/metadata tetap dipertahankan; bukan perubahan actionable yang memicu issue. Semua skips/holds tetap untouched.</p>
        <label><input type="checkbox" wire:model.live="showBaselines"> Tampilkan verifikasi baseline awal</label>
        <p><a class="underline" href="{{ url('/dashboard/fb-marketplace-inventory') }}">Inventaris</a> · <a class="underline" href="{{ url('/dashboard/tugas-posting-fb-marketplace') }}">Tugas Posting</a></p>
    </section>
    <section class="space-y-3">
        <h2>Baseline historis diterima owner — {{ $service->historicalBaselineKey() }}</h2>
        <p>One-time: hanya legacy yang masih perlu baseline, sumber Published, profil aktif dan tidak protected. Status/approval/observasi/submit/bukti lama/source_snapshot tetap; tidak ada aksi Facebook, Sheet, posting atau pembukaan audit konten. Offer baru tetap memerlukan readback nyata.</p>
        @if($receipt = $this->historicalBaselineReceipt())
            <p>Acceptance selesai; tidak dapat mereset baseline atau menyembunyikan perubahan berikutnya.</p>
            <pre style="white-space:pre-wrap">{{ json_encode($receipt, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
        @else
            <x-filament::button wire:click="previewHistoricalBaselines" wire:loading.attr="disabled">Preview acceptance histori — tanpa simpan</x-filament::button>
            @if($historicalBaselinePreview)
                <pre style="white-space:pre-wrap">{{ json_encode($historicalBaselinePreview, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                <x-filament::button wire:click="acceptHistoricalBaselines" wire:loading.attr="disabled" wire:confirm="{{ $service->historicalBaselineConfirmation() }}">Terima titik awal histori sekali</x-filament::button>
            @endif
        @endif
        @error('historicalBaseline')<p role="alert">{{ $message }}</p>@enderror
    </section>
    <div style="overflow-x:auto"><table style="width:100%;text-align:left"><thead><tr><th>Properti / exact offer</th><th>Perubahan / verifikasi diperlukan</th><th>Berikutnya</th></tr></thead><tbody>
        @forelse($work['rows'] as $row)
            @php($listing = $row['listing'])
            <tr style="border-top:1px solid #ddd"><td style="padding:12px">#{{ $listing->property_id }} {{ $listing->property?->title }}<br>{{ $service->profiles()[$listing->seller_id]['facebookName'] }}<br><a class="underline" href="{{ $listing->url }}" target="_blank" rel="noopener noreferrer">{{ $listing->item_id }}</a></td>
                <td style="padding:12px">Baseline: {{ $row['baseline_kind'] ?? 'belum tersedia' }}<pre style="white-space:pre-wrap">{{ json_encode($row['diff'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></td>
                <td style="padding:12px"><a class="underline" href="{{ url('/dashboard/fb-marketplace-inventory?propertyId='.$listing->property_id) }}">Buka exact record &amp; catat verified readback</a></td></tr>
        @empty<tr><td colspan="3">Tidak ada perubahan terverifikasi pada filter ini. Baseline yang belum dicek bukan sertifikasi seluruh inventory.</td></tr>@endforelse
    </tbody></table></div>
    </x-fb-marketplace-workflow>
</x-filament-panels::page>
