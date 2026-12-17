<div class="space-y-3">
    <p>{{ $getRecord()->socialReviewLabel() }} · {{ $getRecord()->social_review_reason }}</p>
    <p>Pembatalan antrean: {{ $getRecord()->social_cleanup_status ?? 'Belum diperlukan / belum diperiksa' }} · {{ $getRecord()->social_cleanup_error }}</p>
    @foreach ($getRecord()->socialReviews()->with('user')->latest('id')->limit(20)->get() as $review)
        <p>{{ $review->created_at->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA — {{ $review->user?->name ?? 'Sistem / pengguna dihapus' }} — {{ $review->decision }}: {{ $review->reason }}</p>
    @endforeach
    <p>Posting yang sudah tayang tidak dihapus otomatis oleh verifikasi. Periksa tautan posting di Riwayat Posting Buffer sebelum meminta penarikan.</p>
</div>
