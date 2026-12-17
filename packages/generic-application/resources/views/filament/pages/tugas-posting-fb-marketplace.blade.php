<x-filament-panels::page>
    <x-fb-marketplace-workflow>
    @php($service = app(\App\Contracts\MarketplaceStaffRuntime::class))
    <section class="space-y-3">
        <h2 class="text-xl font-semibold">Target: 3 approved/active per profil — 9 total per properti</h2>
        <p>Prioritas properti terbaru yang belum diposting. Tidak ada issue posting harian acak. Property baru yang pertama menjadi Published memperoleh satu issue per property; verifikasi dan approval dilanjutkan pada issue yang sama.</p>
        <p>Tidak ada batas upload harian internal per profil. Jumlah submit hari ini hanya informasi, bukan kuota atau target. Maksimal 3 slot historis per properti/profil tetap berlaku; old listings &gt;3 dipertahankan. Review/rejected/unknown tidak menyelesaikan target dan bukan izin repost. Cek exact live owner, histori, reservasi dan seluruh skips/holds sebelum setiap submit; batas atau penolakan Facebook tetap dipatuhi.</p>
        @foreach($service->postingGuidance() as $guidance)
            @if(in_array($guidance['kind'], ['photo', 'poster', 'image-price', 'submission', 'authorization', 'owner-deletion'], true))
                <p data-{{ $guidance['kind'] }}-policy="{{ $guidance['version'] }}">{{ $guidance['text'] }}</p>
            @else
                <p>{{ $guidance['text'] }}</p>
            @endif
        @endforeach
        <a class="underline" href="{{ url('/dashboard/fb-marketplace-inventory') }}">Inventaris &amp; impor histori</a> · <a class="underline" href="{{ url('/dashboard/tugas-update-fb-marketplace') }}">Tugas Update</a>
        <label class="block"><input type="checkbox" wire:model.live="showCompleted"> Sertakan properti yang sudah memenuhi target semua profil</label>
        @unless($service->imported())<p role="alert">Impor legacy belum terverifikasi. Posting ditahan; nol record bukan nol histori.</p>@endunless
    </section>
    @php($properties = $this->properties())
    @foreach($properties as $property)
        @php($work = \App\Models\FbMarketplaceProperty::where('property_id', $property->id)->first())
        <section class="space-y-3 rounded-lg border p-4" wire:key="property-{{ $property->id }}">
            <h2 class="font-semibold">#{{ $property->id }} — {{ $property->title }}</h2>
            <a class="underline" href="{{ url('/dashboard/fb-marketplace-inventory?propertyId='.$property->id) }}">Lihat semua listing / catat hasil</a>
            @if($work?->issue_url)<a class="underline" href="{{ $work->issue_url }}" target="_blank" rel="noopener noreferrer">Issue properti ini</a>@endif
            @if($work?->origin === 'new' && $work->issue_state !== 'created')
                <p>Issue: {{ $work->issue_state }}. {{ $work->issue_error }}</p>
                <x-filament::button wire:click="reconcileIssue({{ $property->id }})" wire:loading.attr="disabled">Rekonsiliasi issue (tanpa blind retry)</x-filament::button>
            @endif
            <div class="fb-table-scroll"><table><thead><tr><th>Profil / Chrome</th><th>Approved aktif</th><th>Review</th><th>Histori item / submission tanpa URL</th><th>Kapasitas terpakai / owner-deleted dilepas / slot tersisa</th><th>Slot upload setelah guard (bukan izin otomatis)</th><th>Submit tercatat hari ini (informasi)</th><th>Berikutnya</th></tr></thead><tbody>
            @php($profileProgress = $service->progress($property))
            @foreach($profileProgress as $progress)<tr><td>{{ $progress['name'] }} / {{ $progress['chrome'] }}</td><td>{{ $progress['approved'] }}/3</td><td>{{ $progress['pending'] }}</td><td>{{ $progress['recorded'] }} / {{ $progress['reservations'] }}</td><td>{{ $progress['capacity_used'] }} / {{ $progress['owner_deleted_released'] }} / {{ $progress['remaining_slots'] }}@if($progress['linked_group_references'])<br>{{ $progress['linked_group_references'] }} group-only reference terhubung (bukan deleted/approval tambahan)@endif</td><td>{{ $progress['upload_slots'] }}</td><td>{{ $progress['daily_used'] }}</td><td>{{ $progress['next'] }}</td></tr>@endforeach
            </tbody></table></div>
            @foreach($profileProgress as $aliasProgress)
                @if($aliasProgress['reconciled_legacy_reservations'])<p>{{ $aliasProgress['name'] }}: {{ $aliasProgress['reconciled_legacy_reservations'] }} reservasi arsip direkonsiliasi sesuai receipt exact (identitas terverifikasi atau pengecualian unresolved dari owner); arsip tetap, bukan approval/deletion baru. Owner exception ceiling {{ $aliasProgress['historical_capacity_limit'] }} historis, target tetap3; permanent skips tidak diubah.</p>@endif
                @if($aliasProgress['linked_legacy_aliases'])<p>{{ $aliasProgress['name'] }}: {{ $aliasProgress['linked_legacy_aliases'] }} alias arsip terverifikasi dihitung satu underlying offer; raw histori tetap, bukan deleted/approval tambahan.</p>@endif
            @endforeach
        </section>
    @endforeach
    {{ $properties->links() }}
    </x-fb-marketplace-workflow>
</x-filament-panels::page>
