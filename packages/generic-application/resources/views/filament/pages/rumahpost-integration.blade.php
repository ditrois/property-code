<x-filament-panels::page>
    @php
        $configured = $this->isConfigured;
        $connection = $this->connection;
        $snapshot = $connection ? $this->syncSnapshot : ['properties' => [], 'rejected' => [], 'truncated' => 0, 'eligible' => 0];
        $rankedRows = $connection ? $this->rankedRows : [];
        $quota = $connection?->quota() ?? 0;

        $rejectionLabels = [
            'LOCATION_UNRESOLVED' => 'Lokasi tidak bisa dipetakan ke wilayah BPS',
            'NO_PHOTOS' => 'Tidak ada foto',
            'INVALID_PRICE' => 'Harga jual kosong atau tidak valid',
            'UNSUPPORTED_PROPERTY_TYPE' => 'Kategori belum dipetakan ke tipe RumahPost',
        ];
    @endphp

    {{--
        Scoped CSS: the Filament panel
        ships a pre-built CSS bundle whose JIT scanner never sees this view, so
        Tailwind utility classes used here would not exist in the final sheet.
    --}}
    <style>
        .rp-stack > * + * { margin-top: 1.5rem; }

        .rp-card {
            background: #fff;
            border-radius: 0.75rem;
            box-shadow: 0 0 0 1px rgb(15 23 42 / 0.05), 0 1px 2px rgb(0 0 0 / 0.04);
            padding: 1.5rem;
        }
        .dark .rp-card {
            background: rgb(17 24 39);
            box-shadow: 0 0 0 1px rgb(255 255 255 / 0.08), 0 1px 2px rgb(0 0 0 / 0.4);
        }

        .rp-card h2 { font-size: 1rem; font-weight: 600; color: rgb(15 23 42); margin: 0 0 0.25rem; }
        .dark .rp-card h2 { color: #fff; }
        .rp-card p { margin: 0; font-size: 0.875rem; line-height: 1.5; color: rgb(75 85 99); }
        .dark .rp-card p { color: rgb(156 163 175); }

        .rp-stats { display: flex; flex-wrap: wrap; gap: 1.5rem; margin-top: 1.25rem; }
        .rp-stat { min-width: 8rem; }
        .rp-stat dt { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.04em; color: rgb(107 114 128); margin: 0; }
        .rp-stat dd { margin: 0.25rem 0 0; font-size: 1.25rem; font-weight: 700; color: rgb(15 23 42); }
        .dark .rp-stat dd { color: #fff; }
        .rp-stat dd span { font-size: 0.875rem; font-weight: 500; color: rgb(107 114 128); }

        .rp-badge {
            display: inline-flex; align-items: center; gap: 0.25rem;
            padding: 0.125rem 0.5rem; border-radius: 9999px;
            font-size: 0.75rem; font-weight: 600;
        }
        .rp-badge.live { background: rgb(220 252 231); color: rgb(21 128 61); }
        .rp-badge.queued { background: rgb(241 245 249); color: rgb(71 85 105); }
        .dark .rp-badge.live { background: rgb(20 83 45); color: rgb(187 247 208); }
        .dark .rp-badge.queued { background: rgb(30 41 59); color: rgb(203 213 225); }

        .rp-alert { border-radius: 0.5rem; padding: 0.875rem 1rem; font-size: 0.875rem; line-height: 1.5; }
        .rp-alert.warn { background: rgb(254 249 195); color: rgb(133 77 14); }
        .rp-alert.error { background: rgb(254 226 226); color: rgb(153 27 27); }
        .dark .rp-alert.warn { background: rgb(66 32 6); color: rgb(253 230 138); }
        .dark .rp-alert.error { background: rgb(69 10 10); color: rgb(254 202 202); }

        .rp-table { width: 100%; border-collapse: collapse; font-size: 0.875rem; margin-top: 1rem; }
        .rp-table th {
            text-align: left; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.04em;
            color: rgb(107 114 128); font-weight: 600; padding: 0.5rem 0.75rem;
            border-bottom: 1px solid rgb(229 231 235);
        }
        .dark .rp-table th { border-bottom-color: rgb(55 65 81); }
        .rp-table td { padding: 0.625rem 0.75rem; border-bottom: 1px solid rgb(243 244 246); color: rgb(55 65 81); vertical-align: top; }
        .dark .rp-table td { border-bottom-color: rgb(31 41 55); color: rgb(209 213 219); }
        .rp-table td.rp-rank { font-variant-numeric: tabular-nums; color: rgb(107 114 128); width: 3rem; }
        .rp-table tr.rp-over td { opacity: 0.55; }
        .rp-table-scroll { overflow-x: auto; }

        .rp-empty { font-size: 0.875rem; color: rgb(107 114 128); margin-top: 0.75rem; }

        .rp-muted { color: rgb(156 163 175); font-size: 0.8125rem; }
        .rp-link { color: rgb(37 99 235); font-weight: 600; text-decoration: none; white-space: nowrap; }
        .rp-link:hover { text-decoration: underline; }
        .dark .rp-link { color: rgb(96 165 250); }
    </style>

    <div class="rp-stack">
        @unless ($configured)
            <div class="rp-card">
                <h2>Integrasi belum dikonfigurasi</h2>
                <p>
                    Setel <code>PROPERTY_CLIENT_ID</code>, <code>PROPERTY_CLIENT_SECRET</code> dan
                    <code>PROPERTY_REDIRECT_URI</code> di server, dengan nilai yang sama seperti yang
                    diset di RumahPost. Sampai itu terpasang, tombol hubungkan sengaja dinonaktifkan.
                </p>
            </div>
        @endunless

        @if ($configured && ! $connection)
            <div class="rp-card">
                <h2>Belum terhubung ke RumahPost</h2>
                <p>
                    Hubungkan akun RumahPost Anda untuk mengirim properti eligible ke sana secara otomatis.
                    Anda login dan menyetujui di RumahPost — kata sandi RumahPost tidak pernah masuk ke aplikasi ini.
                </p>
            </div>
        @endif

        @if ($connection)
            <div class="rp-card">
                <h2>{{ $connection->agent_name ?: 'Akun RumahPost' }}</h2>
                <p>
                    {{ $connection->agent_email }}
                    @if ($connection->plan_code)
                        · Paket <strong>{{ $connection->plan_code }}</strong>
                    @else
                        · <span>Tanpa paket aktif — RumahPost akan mengarsipkan semua iklan</span>
                    @endif
                </p>

                <dl class="rp-stats">
                    <div class="rp-stat">
                        <dt>Kuota iklan aktif</dt>
                        <dd>{{ $quota }}</dd>
                    </div>
                    <div class="rp-stat">
                        <dt>Properti eligible</dt>
                        <dd>{{ $snapshot['eligible'] }}</dd>
                    </div>
                    <div class="rp-stat">
                        <dt>Siap dikirim</dt>
                        <dd>{{ count($snapshot['properties']) }}</dd>
                    </div>
                    <div class="rp-stat">
                        <dt>Tersinkron terakhir</dt>
                        <dd>
                            {{ $connection->last_synced_count ?? '—' }}
                            @if ($connection->last_selected_count !== null)
                                <span>/ {{ $connection->last_selected_count }} terpilih</span>
                            @endif
                        </dd>
                    </div>
                    <div class="rp-stat">
                        <dt>Sync terakhir</dt>
                        <dd>
                            @if ($connection->last_synced_at)
                                <span>{{ $connection->last_synced_at->timezone('Asia/Makassar')->format('d M Y H:i') }} WITA</span>
                            @else
                                <span>Belum pernah</span>
                            @endif
                        </dd>
                    </div>
                </dl>
            </div>

            @if ($connection->last_error)
                <div class="rp-alert error">
                    <strong>Error terakhir</strong>
                    @if ($connection->last_error_at)
                        ({{ $connection->last_error_at->timezone('Asia/Makassar')->format('d M Y H:i') }} WITA)
                    @endif
                    <div style="margin-top: 0.375rem;">{{ $connection->last_error }}</div>
                </div>
            @endif

            @if ($snapshot['truncated'] > 0)
                <div class="rp-alert warn">
                    {{ $snapshot['truncated'] }} properti tidak ikut terkirim karena satu permintaan sync
                    dibatasi {{ \App\Services\Rumahpost\RumahpostConfig::fullSyncLimit() }} properti.
                    Yang terpotong adalah peringkat terbawah, jadi tidak ada yang seharusnya aktif ikut hilang.
                </div>
            @endif

            <div class="rp-card">
                <h2>Peringkat properti</h2>
                <p>
                    RumahPost menyimpan {{ $quota }} teratas sebagai iklan aktif dan mengarsipkan sisanya.
                    Urutannya: prioritas, lalu tanggal verifikasi, lalu tanggal perubahan terakhir.
                </p>

                @if (count($rankedRows) === 0)
                    <p class="rp-empty">Belum ada properti Published yang siap dikirim.</p>
                @else
                    <div class="rp-table-scroll">
                        <table class="rp-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Properti</th>
                                    <th>Alasan peringkat</th>
                                    <th>Status di RumahPost</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rankedRows as $row)
                                    <tr class="{{ $row['withinQuota'] ? '' : 'rp-over' }}">
                                        <td class="rp-rank">{{ $row['rank'] }}</td>
                                        <td>{{ $row['title'] }}</td>
                                        <td>{{ $row['reason'] }}</td>
                                        <td>
                                            @if ($row['withinQuota'])
                                                <span class="rp-badge live">Aktif</span>
                                            @else
                                                <span class="rp-badge queued">Diarsipkan (di luar kuota)</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            @php
                $rejected = $this->rejectedRows;
            @endphp

            @if (! empty($rejected))
                <div class="rp-card">
                    <h2>Properti yang ditolak</h2>
                    <p>
                        Properti ini tidak dikirim ke RumahPost sampai data sumbernya dilengkapi.
                        Sisanya tetap tersinkron seperti biasa.
                    </p>

                    <div class="rp-table-scroll">
                        <table class="rp-table">
                            <thead>
                                <tr>
                                    <th>Properti</th>
                                    <th>Alasan</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rejected as $item)
                                    <tr>
                                        <td>
                                            @if ($item['title'])
                                                {{ $item['title'] }}
                                                <span class="rp-muted">
                                                    #{{ $item['id'] }}@if ($item['trashed']) · sudah dihapus, akan berhenti dilaporkan setelah sync berikutnya @endif
                                                </span>
                                            @else
                                                {{ $item['id'] }}
                                                <span class="rp-muted">(properti tidak ditemukan)</span>
                                            @endif
                                        </td>
                                        <td>{{ $rejectionLabels[$item['reason']] ?? ($item['reason'] ?: '—') }}</td>
                                        <td>
                                            @if ($item['url'])
                                                <a class="rp-link" href="{{ $item['url'] }}">Perbaiki data →</a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
