<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Penegakan bukti wajib di SERVER
    |--------------------------------------------------------------------------
    | true  = POST /shipments/{id}/tracking menolak (422) tahap tanpa bukti wajibnya:
    |         - 'mulai'        : P2H berangkat lengkap (3 centang) + foto selfie_berangkat
    |         - 'selesai_muat' : foto surat_jalan + segel + sampel
    | false = tidak ditegakkan (perilaku lama; klien yang menjaga). Default false agar aplikasi
    |         klien lama (mis. Flutter) tidak tiba-tiba macet — nyalakan setelah semua klien siap.
    */
    'enforce_evidence' => (bool) env('POD_ENFORCE_EVIDENCE', false),

    /*
    |--------------------------------------------------------------------------
    | Batas awal tugas aktif
    |--------------------------------------------------------------------------
    | Format YYYY-MM-DD. Shipment dengan tanggal_loading sebelum tanggal ini dan belum pernah
    | disentuh lewat OSPOD tidak tampil sebagai tugas aktif (data lama SYOP yang flag
    | is_loaded/is_delivered-nya tidak pernah di-update). Kosong = tanpa batas.
    */
    'tasks_since' => env('POD_TASKS_SINCE'),

];
