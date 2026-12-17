<?php

return [
    'cairkan' => [
        // Bila true, pencairan rekening kelompok diblokir saat ada anggota
        // yang masih memiliki pinjaman aktif. Default: hanya peringatan.
        'blokir_jika_pinjaman_aktif' => env('REKENING_KELOMPOK_BLOKIR_PINJAMAN_AKTIF', false),
    ],
];
