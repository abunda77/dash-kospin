# Rekening Gabungan (Tabungan Berjangka Kelompok)

**Status:** menunggu persetujuan
**Tanggal:** 2026-08-08
**Panel:** admin/teller saja (`/admin`)

## 1. Intent

Sekelompok anggota koperasi menabung bersama dalam satu kontrak berjangka (misal 12 bulan). Tiap anggota punya target setoran bulanan sendiri sesuai kesepakatan dan kemampuan masing-masing. Selama kontrak hanya ada setoran masuk; tidak ada penarikan sewaktu-waktu. Saat jatuh tempo, penanggung jawab rekening mencairkan.

Rekening pribadi tiap anggota **tidak disentuh** dan tetap berjalan seperti sekarang. Setoran mandiri anggota lewat aplikasi (QRIS) tetap milik tabungan pribadi, bukan rekening kelompok ini.

## 2. Goals

- Satu rekening kelompok berisi N anggota, tiap anggota punya target bulanan berbeda.
- Teller mencatat setoran ke rekening kelompok, ditandai nama anggota penyetor.
- Bunga bulanan dihitung seperti tabungan reguler (saldo harian), dipecah ke anggota sesuai porsi.
- Cetak **buku tabungan kelompok** (gaya passbook).
- Cetak **rekening koran per anggota** dengan lampiran: porsi % dan saldo akhir berdasarkan porsi.
- Pencairan hanya saat jatuh tempo, dijalankan teller/admin.

## 3. Non-goals

- Panel `/user` tidak berubah. Anggota tidak bisa melihat atau menyetor ke rekening kelompok dari aplikasi.
- Tidak ada QRIS / upload bukti / antrean verifikasi untuk setoran kelompok.
- Tidak ada penarikan sebagian sebelum jatuh tempo.
- Tidak ada API mobile untuk fitur ini.

## 4. Anti-goals

- Menyentuh rumus `Tabungan::getSaldoAkhirAttribute()` atau tabel `tabungans`.
- Menyatukan rekening anggota ke dalam pool yang bisa ditarik per anggota.
- Menyalin bug `monthlyOn(date('t'))` dan `DATE_FORMAT` dari command bunga yang ada.

## 5. Constraints (terverifikasi dari kode)

| Hal | Lokasi |
|---|---|
| `tabungans` tidak punya relasi anggota — 1 rekening = 1 profile | `database/migrations/2024_11_08_115812_create_tabungans_table.php:11-20` |
| Saldo tidak disimpan, selalu turunan `saldo + (Σdebit − Σkredit)` | `app/Models/Tabungan.php:46-53` |
| Kepemilikan rekening dicek hardcoded ke satu profile | `app/Http/Controllers/Api/SetoranSimpananController.php:238-247`, `PenarikanSimpananController.php:237-242`, `app/Services/BuatSetoranTabunganService.php:40-49` |
| Bunga = saldo harian × rate% ÷ 365, ditulis `kode_transaksi='6'` | `app/Console/Commands/HitungBungaTabungan.php:155-180` |
| Rate bunga berasal dari `produkTabungan.beayaTabungan.persentase_bunga` | `app/Console/Commands/HitungBungaTabungan.php:142` |
| Scheduler pakai `monthlyOn(date('t'), '23:59')` — dihitung saat file di-load | `routes/console.php:11-16` |
| `DATE_FORMAT()` MySQL-only, padahal default koneksi `sqlite` | `app/Console/Commands/HitungBungaTabungan.php:203,221`; `config/database.php:19`; `.env.example:24` |
| dompdf sudah terpasang | `composer.json:10` |
| Analog kontrak berjangka: `jangka_waktu` → `tanggal_jatuh_tempo` | `app/Models/Deposito.php:66-77` |
| Analog pencairan manual admin | `app/Filament/Pages/PencairanDeposito.php:100-112` |
| Analog posting transaksi dalam DB transaction + lock | `app/Services/PostingSetoranKeTabunganService.php`, `app/Services/PostingPenarikanKeTabunganService.php` |
| Pola cetak PDF (dompdf + streamDownload) | `app/Filament/Pages/MutasiTabunganV2.php:355-430`, `app/Filament/Pages/PencairanDeposito.php:87-95` |

## 6. Approaches

| | Cara | Trade-off | Hasil |
|---|---|---|---|
| **A** | Tabel sendiri (kontrak + anggota + ledger) | 3 tabel baru, nol risiko ke jalur uang lama | **dipilih** |
| B | Menumpang `tabungans` + kolom `id_profile_anggota` | Mutasi/PDF/webhook/bunga ikut gratis, tapi 3 pengecekan kepemilikan harus dilonggarkan dan bunga bulanan harus memilih penerima | ditolak — menyentuh jalur uang yang sudah jalan |
| C | Grup sebagai kacamata, uang tetap di rekening anggota | Nol risiko, tapi tidak memenuhi konsep "rekening gabungan" | ditolak |

## 7. Skema

```sql
rekening_kelompoks
  id, no_rekening (unique), nama_kelompok,
  id_profile_ketua (FK profiles.id),
  produk_tabungan (FK produk_tabungans.id)   -- sumber rate bunga, tidak diketik ulang
  tenor_bulan (int), tanggal_mulai (date), tanggal_jatuh_tempo (date),
  status enum(draft, aktif, jatuh_tempo, selesai),
  notes, timestamps

anggota_rekening_kelompoks
  id, rekening_kelompok_id, id_profile (FK profiles.id),
  peran enum(ketua, anggota),
  target_setoran_bulanan decimal(15,2),
  tanggal_gabung (date), status enum(aktif, keluar),
  timestamps, unique(rekening_kelompok_id, id_profile)

transaksi_rekening_kelompoks
  id, rekening_kelompok_id,
  id_profile nullable          -- null = baris milik kelompok (bunga tanpa porsi)
  jenis_transaksi enum(debit, kredit),
  jumlah decimal(15,2), tanggal_transaksi datetime,
  keterangan, kode_transaksi, kode_teller,
  timestamps, index(rekening_kelompok_id, tanggal_transaksi)
```

`FK profiles.id` (bukan `id_user`) mengikuti konvensi `Tabungan.id_profile` di `database/migrations/2024_11_08_115812_create_tabungans_table.php:14`.

## 8. Rumus

Semua turunan, tidak ada kolom saldo tersimpan:

```
saldo_kelompok   = Σdebit − Σkredit
porsi_i          = Σdebit_i / Σdebit_semua           (persen, 2 desimal)
saldo_akhir_i    = porsi_i × saldo_kelompok
realisasi_bulan  = Σdebit_i pada periode YYYY-MM
```

Selisih pembulatan `porsi` dibebankan ke ketua agar `Σ porsi_i = 100%` dan `Σ saldo_akhir_i = saldo_kelompok`.

## 9. Bunga

Command baru: `rekening-kelompok:hitung-bunga {--all} {--hapus-duplikat}`.

Logika perhitungan **disalin polanya** dari `HitungBungaTabungan.php`, dengan tiga penyimpangan yang disengaja:

| Yang ada | Yang dipakai | Alasan |
|---|---|---|
| `monthlyOn(date('t'), '23:59')` | `lastDayOfMonth('23:59')` | `date('t')` dievaluasi saat file di-load, salah kalau worker tidak restart lintas bulan |
| `DATE_FORMAT(..., "%Y-%m")` | `whereBetween('tanggal_transaksi', [...])` | `DATE_FORMAT` MySQL-only, default koneksi sqlite |
| logika di dalam command | `App\Services\HitungBungaRekeningKelompokService` | command yang ada tidak bisa dites |

Alur satu bulan:

1. Hitung saldo harian kelompok dari `transaksi_rekening_kelompoks`, `bunga = Σ (saldo_hari × rate% ÷ 365)`.
2. Hitung porsi tiap anggota dari total debit **saat bunga dibukukan**.
3. Tulis satu baris per anggota (`id_profile` = anggota, `keterangan = 'Bunga'`, `kode_transaksi = '6'`) sebesar `porsi_i × bunga`.
4. Jika tidak ada setoran sama sekali di bulan itu → tulis **satu baris** `id_profile = null` sebesar seluruh bunga. Baris ini dibagi proporsional terhadap total setoran sepanjang kontrak saat pembagian akhir.
5. Idempoten: lewati rekening yang sudah punya `kode_transaksi = '6'` di bulan tersebut.

**Bunga tidak dibayar tunai di tengah kontrak** — ia menambah saldo kelompok dan ikut tercairkan saat jatuh tempo.

## 10. Cetak

| Dokumen | Isi | Basis |
|---|---|---|
| Buku tabungan kelompok | tanggal, keterangan, debit, kredit, saldo berjalan — semua transaksi kelompok | `resources/views/pdf/mutasi-tabungan-table-v2.blade.php` |
| Rekening koran anggota | setoran anggota tsb + baris bunga miliknya + lampiran porsi % dan saldo akhir | `app/Filament/Pages/MutasiTabunganV2.php:355-430` |

Keduanya `Pdf::loadView()` + `response()->streamDownload()`, pola `app/Filament/Pages/PencairanDeposito.php:87-95`.

## 11. Pencairan

Mengikuti `app/Filament/Pages/PencairanDeposito.php:100-112`, dengan penguatan:

- Hanya muncul untuk rekening `status = jatuh_tempo`.
- Tombol **Cairkan** membuat baris `transaksi_rekening_kelompoks` `jenis_transaksi = kredit` sebesar `saldo_kelompok`, di dalam `DB::transaction` + `lockForUpdate` (pola `app/Services/PostingPenarikanKeTabunganService.php`).
- Setelah itu `status = selesai`. Tidak bisa diulang (dicek keberadaan baris kredit).
- Mencetak rekening koran final semua anggota dengan angka pembagian akhir.

## 12. Pekerjaan

1. Migrasi 3 tabel + model + relasi + accessor saldo/porsi.
2. `RekeningKelompokResource` (admin, grup navigasi "Tabungan"): CRUD kontrak, repeater anggota + target, field tenor → jatuh tempo otomatis.
3. Halaman Setoran Kelompok: pilih rekening → pilih anggota penyetor → nominal → simpan.
4. Halaman Pencairan Kelompok.
5. Service + command bunga, didaftarkan di `routes/console.php`.
6. Dua blade PDF.
7. Feature test: pembagian bunga proporsional, idempotensi bulanan, `Σ saldo_akhir_i = saldo_kelompok`, pencairan tidak bisa diulang.

## 13. Keputusan yang diambil builder

Semua di bawah ini adalah panggilan saya, bukan permintaan Anda:

- `produk_tabungan` sebagai FK rate bunga, bukan kolom `rate_bunga` sendiri.
- Anggota berstatus `keluar` tetap menyimpan porsinya sampai jatuh tempo; tidak ada pengembalian di tengah jalan.
- Tidak ada bunga berbunga harian terpisah — mengikuti metode saldo harian yang sudah dipakai.
- Tidak ada notifikasi/reminder tunggakan di v1.
- Nomor rekening kelompok memakai prefiks `4444-XXXX`, mengikuti pola `8888-XXXX` di `app/Filament/Resources/TabunganResource.php:73-79`.

## 14. Risiko

- Bunga kelompok dan bunga tabungan reguler adalah dua command terpisah; kalau scheduler mati, keduanya sama-sama tidak jalan.
- Porsi anggota dihitung ulang tiap kali dicetak, jadi rekening koran lama bisa berubah angka bila ada koreksi transaksi. Kalau ini tidak diinginkan, perlu snapshot porsi bulanan — **belum diputuskan**.
- Koneksi DB produksi belum diverifikasi (hanya dibaca `.env.example`, yang berisi `sqlite`).

## 15. Terbuka

- Snapshot porsi bulanan (lihat poin 14) — belum diputuskan.
- Prefiks nomor rekening sudah ditetapkan `4444-`.
