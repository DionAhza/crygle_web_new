<?php

return [
    'default_passing_score' => (int) env('CRYGLE_DEFAULT_PASSING_SCORE', 75),
    'certificate_prefix' => env('CRYGLE_CERTIFICATE_PREFIX', 'CRYGLE-CERT-'),
    'video_storage_driver' => env('VIDEO_STORAGE_DRIVER', 'youtube'),

    // Disk penyimpanan berkas tugas siswa (private). Gunakan "s3" di produksi.
    'submission_disk' => env('SUBMISSION_DISK', 'local'),
    // Batas ukuran berkas tugas (KB). Default 10 MB.
    'submission_max_kb' => (int) env('SUBMISSION_MAX_KB', 10240),

    // Chat: lampiran disimpan di disk private; batas ukuran dalam KB.
    'chat_disk' => env('CHAT_DISK', 'local'),
    'chat_max_kb' => (int) env('CHAT_MAX_KB', 5120),

    // Afiliasi & poin: bonus untuk pereferal saat teman membeli kelas berbayar,
    // nilai 1 poin dalam rupiah, dan sisa tagihan minimum (batas minimal Midtrans).
    'referral_bonus_points' => (int) env('CRYGLE_REFERRAL_BONUS_POINTS', 500),
    'point_value_idr' => (int) env('CRYGLE_POINT_VALUE_IDR', 100),
    'min_payable_idr' => (int) env('CRYGLE_MIN_PAYABLE_IDR', 1000),
];
