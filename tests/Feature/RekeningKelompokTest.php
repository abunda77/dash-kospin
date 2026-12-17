<?php

namespace Tests\Feature;

use App\Filament\Resources\RekeningKelompokResource\Pages\EditRekeningKelompok;
use App\Filament\Resources\RekeningKelompokResource\Pages\ListRekeningKelompoks;
use App\Filament\Resources\RekeningKelompokResource\RelationManagers\TransaksiRelationManager;
use App\Models\Admin;
use App\Models\AnggotaRekeningKelompok;
use App\Models\BeayaTabungan;
use App\Models\BiayaBungaPinjaman;
use App\Models\Denda;
use App\Models\JenisTabungan;
use App\Models\Pinjaman;
use App\Models\ProdukPinjaman;
use App\Models\ProdukTabungan;
use App\Models\RekeningKelompok;
use App\Models\TransaksiRekeningKelompok;
use App\Models\User;
use App\Services\HitungBungaRekeningKelompokService;
use App\Services\PorsiRekeningKelompokService;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class RekeningKelompokTest extends TestCase
{
    use DatabaseTransactions;

    private PorsiRekeningKelompokService $porsiService;

    private HitungBungaRekeningKelompokService $bungaService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->porsiService = app(PorsiRekeningKelompokService::class);
        $this->bungaService = app(HitungBungaRekeningKelompokService::class);
    }

    private function buatProduk(float $persentaseBunga = 6): ProdukTabungan
    {
        $beaya = BeayaTabungan::create([
            'name' => 'Beaya Test',
            'persentase_bunga' => $persentaseBunga,
            'biaya_administrasi' => 0,
        ]);

        $jenis = JenisTabungan::firstOrCreate(['name' => 'berjangka']);

        return ProdukTabungan::create([
            'kode_produk' => 'TST'.random_int(100, 999),
            'nama_produk' => 'Tabungan Kelompok Test',
            'jenis_tabungan_id' => $jenis->id,
            'bunga_beaya_id' => $beaya->id,
        ]);
    }

    /**
     * Profile memakai primary key `id_user`, jadi kolom `id` baru terbaca
     * setelah baris di-query ulang dari database.
     *
     * @return array<int, int> daftar profiles.id
     */
    private function buatAnggota(int $jumlah): array
    {
        return collect(range(1, $jumlah))
            ->map(fn () => $this->profileIdFor(User::factory()->create()))
            ->all();
    }

    private function idUserUntukProfile(int $profileId): int
    {
        return (int) DB::table('profiles')->where('id', $profileId)->value('id_user');
    }

    /**
     * Pinjaman terhubung ke profile.id_user, bukan profile.id.
     */
    private function buatPinjaman(int $idUser, string $status = 'approved'): Pinjaman
    {
        $bunga = BiayaBungaPinjaman::create([
            'name' => 'Bunga Pinjaman Test',
            'persentase_bunga' => 1,
            'biaya_administrasi' => 0,
        ]);

        $denda = Denda::create([
            'penalty_code' => 'DN'.random_int(100, 999),
            'rate_denda' => 0,
        ]);

        $produk = ProdukPinjaman::create([
            'kode_produk' => 'PT'.random_int(100, 999),
            'nama_produk' => 'Pinjaman Test',
            'beaya_bunga_id' => $bunga->id,
            'denda_id' => $denda->id,
        ]);

        return Pinjaman::create([
            'no_pinjaman' => 'PJ-'.random_int(1000, 9999).'-'.random_int(1000, 9999),
            'profile_id' => $idUser,
            'produk_pinjaman_id' => $produk->id,
            'jumlah_pinjaman' => 5000000,
            'beaya_bunga_pinjaman_id' => $bunga->id,
            'tanggal_pinjaman' => Carbon::parse('2026-01-15'),
            'jangka_waktu' => 12,
            'tanggal_jatuh_tempo' => Carbon::parse('2027-01-15'),
            'jangka_waktu_satuan' => 'bulan',
            'status_pinjaman' => $status,
        ]);
    }

    /**
     * @param  array<int, int>  $profiles  daftar profiles.id
     */
    private function buatRekening(array $profiles, ProdukTabungan $produk, array $target = []): RekeningKelompok
    {
        $rekening = RekeningKelompok::create([
            'no_rekening' => '4444-'.str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            'nama_kelompok' => 'Kelompok Uji',
            'id_profile_ketua' => $profiles[0],
            'produk_tabungan' => $produk->id,
            'tenor_bulan' => 12,
            'tanggal_mulai' => Carbon::parse('2026-01-01'),
            'status' => 'aktif',
        ]);

        foreach ($profiles as $index => $profileId) {
            AnggotaRekeningKelompok::create([
                'rekening_kelompok_id' => $rekening->id,
                'id_profile' => $profileId,
                'peran' => $index === 0 ? 'ketua' : 'anggota',
                'target_setoran_bulanan' => $target[$index] ?? 200000,
                'tanggal_gabung' => Carbon::parse('2026-01-01'),
                'status' => 'aktif',
            ]);
        }

        return $rekening->refresh();
    }

    public function test_tanggal_jatuh_tempo_dihitung_dari_tenor(): void
    {
        $produk = $this->buatProduk();
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->assertSame('2027-01-01', $rekening->tanggal_jatuh_tempo->format('Y-m-d'));
    }

    public function test_porsi_setoran_sesuai_proporsi_dan_total_saldo_akhir_sama_dengan_saldo_kelompok(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(3);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 1000000, 'Setoran ketua', 'ST', '1');
        $this->porsiService->catatSetoran($rekening, $profiles[1], 600000, 'Setoran anggota', 'ST', '1');
        $this->porsiService->catatSetoran($rekening, $profiles[2], 400000, 'Setoran anggota', 'ST', '1');

        $porsi = $this->porsiService->hitung($rekening->refresh());

        $this->assertEqualsWithDelta(1000000.0, $porsi->firstWhere('id_profile', $profiles[0])['setoran'], 0.01);
        $this->assertEqualsWithDelta(50.0, $porsi->firstWhere('id_profile', $profiles[0])['porsi'], 0.01);
        $this->assertEqualsWithDelta(30.0, $porsi->firstWhere('id_profile', $profiles[1])['porsi'], 0.01);
        $this->assertEqualsWithDelta(20.0, $porsi->firstWhere('id_profile', $profiles[2])['porsi'], 0.01);

        $this->assertEqualsWithDelta(100.0, $porsi->sum('porsi'), 0.01);
        $this->assertEqualsWithDelta(2000000.0, $porsi->sum('saldo_akhir'), 0.01);
        $this->assertEqualsWithDelta($rekening->refresh()->saldo, $porsi->sum('saldo_akhir'), 0.01);
        $this->assertEqualsWithDelta(1000000.0, $porsi->firstWhere('id_profile', $profiles[0])['saldo_akhir'], 0.01);
    }

    public function test_porsi_mengabaikan_baris_bunga(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 500000, 'Setoran', 'ST', '1');
        $this->porsiService->catatSetoran($rekening, $profiles[1], 500000, 'Setoran', 'ST', '1');

        TransaksiRekeningKelompok::create([
            'rekening_kelompok_id' => $rekening->id,
            'id_profile' => $profiles[0],
            'jenis_transaksi' => 'debit',
            'jumlah' => 999999,
            'tanggal_transaksi' => now(),
            'keterangan' => 'Bunga',
            'kode_transaksi' => RekeningKelompok::KODE_BUNGA,
        ]);

        $porsi = $this->porsiService->hitung($rekening->refresh());

        $this->assertEqualsWithDelta(50.0, $porsi->firstWhere('id_profile', $profiles[0])['porsi'], 0.01);
        $this->assertEqualsWithDelta(50.0, $porsi->firstWhere('id_profile', $profiles[1])['porsi'], 0.01);
    }

    public function test_setoran_ditolak_bila_rekening_bukan_aktif(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);
        $rekening->update(['status' => 'selesai']);

        $this->expectException(\RuntimeException::class);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 100000, 'Setoran', 'ST', '1');
    }

    public function test_setoran_ditolak_bila_anggota_bukan_peserta(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(3);
        $rekening = $this->buatRekening([$profiles[0], $profiles[1]], $produk);

        $this->expectException(\RuntimeException::class);

        $this->porsiService->catatSetoran($rekening, $profiles[2], 100000, 'Setoran', 'ST', '1');
    }

    public function test_bunga_dipecah_ke_anggota_sesuai_porsi_dan_totalnya_kembali(): void
    {
        $produk = $this->buatProduk(12);
        $profiles = $this->buatAnggota(3);
        $rekening = $this->buatRekening($profiles, $produk);

        $bulan = Carbon::parse('2026-01-01');

        foreach ($profiles as $index => $profileId) {
            TransaksiRekeningKelompok::create([
                'rekening_kelompok_id' => $rekening->id,
                'id_profile' => $profileId,
                'jenis_transaksi' => 'debit',
                'jumlah' => 1200000 - ($index * 300000),
                'tanggal_transaksi' => $bulan->copy()->startOfMonth(),
                'keterangan' => 'Setoran awal',
                'kode_transaksi' => 'ST',
            ]);
        }

        $totalBunga = $this->bungaService->hitung($rekening->refresh(), $bulan);

        $this->assertGreaterThan(0, $totalBunga);

        $barisBunga = TransaksiRekeningKelompok::query()
            ->where('rekening_kelompok_id', $rekening->id)
            ->where('kode_transaksi', RekeningKelompok::KODE_BUNGA)
            ->get();

        $this->assertCount(3, $barisBunga);
        $this->assertNull($barisBunga->firstWhere('id_profile', null));
        $this->assertEqualsWithDelta($totalBunga, (float) $barisBunga->sum('jumlah'), 0.01);
    }

    public function test_bunga_dibukukan_ke_kelompok_bila_belum_ada_setoran_anggota(): void
    {
        $produk = $this->buatProduk(12);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $bulan = Carbon::parse('2026-01-01');

        TransaksiRekeningKelompok::create([
            'rekening_kelompok_id' => $rekening->id,
            'id_profile' => null,
            'jenis_transaksi' => 'debit',
            'jumlah' => 5000000,
            'tanggal_transaksi' => $bulan->copy()->startOfMonth(),
            'keterangan' => 'Dana awal kelompok',
            'kode_transaksi' => 'ST',
        ]);

        $totalBunga = $this->bungaService->hitung($rekening->refresh(), $bulan);

        $barisBunga = TransaksiRekeningKelompok::query()
            ->where('rekening_kelompok_id', $rekening->id)
            ->where('kode_transaksi', RekeningKelompok::KODE_BUNGA)
            ->get();

        $this->assertGreaterThan(0, $totalBunga);
        $this->assertCount(1, $barisBunga);
        $this->assertNull($barisBunga->first()->id_profile);
        $this->assertEqualsWithDelta($totalBunga, (float) $barisBunga->sum('jumlah'), 0.01);
    }

    public function test_bunga_bulan_yang_sama_tidak_dihitung_dua_kali(): void
    {
        $produk = $this->buatProduk(12);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $bulan = Carbon::parse('2026-01-01');

        TransaksiRekeningKelompok::create([
            'rekening_kelompok_id' => $rekening->id,
            'id_profile' => $profiles[0],
            'jenis_transaksi' => 'debit',
            'jumlah' => 1000000,
            'tanggal_transaksi' => $bulan->copy()->startOfMonth(),
            'keterangan' => 'Setoran',
            'kode_transaksi' => 'ST',
        ]);

        $pertama = $this->bungaService->hitung($rekening->refresh(), $bulan);
        $kedua = $this->bungaService->hitung($rekening->refresh(), $bulan);

        $this->assertGreaterThan(0, $pertama);
        $this->assertEqualsWithDelta(0.0, $kedua, 0.01);
    }

    public function test_pencairan_hanya_sekali_dan_menutup_kontrak(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 700000, 'Setoran', 'ST', '1');

        $transaksi = $this->porsiService->cairkan($rekening->refresh(), '1');

        $this->assertEqualsWithDelta(700000.0, (float) $transaksi->jumlah, 0.01);
        $this->assertSame('kredit', $transaksi->jenis_transaksi);
        $this->assertSame('selesai', $rekening->refresh()->status);
        $this->assertEqualsWithDelta(0.0, $rekening->refresh()->saldo, 0.01);

        $this->expectException(\RuntimeException::class);

        $this->porsiService->cairkan($rekening->refresh(), '1');
    }

    public function test_command_bunga_non_interaktif_dengan_opsi_all(): void
    {
        $produk = $this->buatProduk(12);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 2400000, 'Setoran', 'ST', '1');

        $this->artisan('rekening-kelompok:hitung-bunga --all')->assertExitCode(0);
        $this->artisan('rekening-kelompok:hitung-bunga --hapus-duplikat')->assertExitCode(0);
    }

    public function test_command_tanpa_opsi_all_gagal(): void
    {
        $this->artisan('rekening-kelompok:hitung-bunga')->assertExitCode(1);
    }

    public function test_porsi_menyertakan_kewajiban_bulanan_anggota(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk, [300000, 150000]);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 300000, 'Setoran ketua', 'ST', '1');
        $this->porsiService->catatSetoran($rekening, $profiles[1], 100000, 'Setoran anggota', 'ST', '1');

        $porsi = $this->porsiService->hitung($rekening->refresh());

        $this->assertEqualsWithDelta(300000.0, $porsi->firstWhere('id_profile', $profiles[0])['target'], 0.01);
        $this->assertEqualsWithDelta(150000.0, $porsi->firstWhere('id_profile', $profiles[1])['target'], 0.01);
        $this->assertEqualsWithDelta(300000.0, $porsi->firstWhere('id_profile', $profiles[0])['saldo_akhir'], 0.01);
        $this->assertEqualsWithDelta(100000.0, $porsi->firstWhere('id_profile', $profiles[1])['saldo_akhir'], 0.01);
    }

    public function test_cetak_rekening_kelompok_dan_rekening_koran_berhasil_dirender(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk, [300000, 150000]);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 500000, 'Setoran', 'ST', '1');
        $this->porsiService->catatSetoran($rekening, $profiles[1], 250000, 'Setoran', 'ST', '1');

        $rekening = $rekening->refresh();
        $semuaPorsi = $this->porsiService->hitung($rekening);
        $transaksi = $rekening->transaksi()->orderBy('tanggal_transaksi')->orderBy('id')->get();

        $htmlRekeningKelompok = view('pdf.rekening-kelompok', [
            'rekening' => $rekening,
            'transaksi' => $transaksi,
            'semuaPorsi' => $semuaPorsi,
        ])->render();

        $buku = Pdf::loadView('pdf.rekening-kelompok', [
            'rekening' => $rekening,
            'transaksi' => $transaksi,
            'semuaPorsi' => $semuaPorsi,
        ])->output();

        $this->assertStringContainsString('REKENING KELOMPOK', $htmlRekeningKelompok);
        $this->assertStringNotContainsString('BUKU TABUNGAN', $htmlRekeningKelompok);

        $porsiKetua = $semuaPorsi->firstWhere('id_profile', $profiles[0]);

        $koran = Pdf::loadView('pdf.rekening-koran-anggota-kelompok', [
            'rekening' => $rekening,
            'porsi' => $porsiKetua,
            'transaksi' => $transaksi->where('id_profile', $profiles[0]),
        ])->output();

        $this->assertStringStartsWith('%PDF', $buku);
        $this->assertStringStartsWith('%PDF', $koran);
    }

    public function test_rekening_koran_anggota_tidak_menampilkan_anggota_lain(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk, [300000, 150000]);

        $this->porsiService->catatSetoran($rekening, $profiles[1], 250000, 'Setoran', 'ST', '1');

        $rekening = $rekening->refresh();
        $semuaPorsi = $this->porsiService->hitung($rekening);
        $porsiAnggota = $semuaPorsi->firstWhere('id_profile', $profiles[1]);
        $namaAnggotaLain = $semuaPorsi->firstWhere('id_profile', $profiles[0])['nama'];

        $html = view('pdf.rekening-koran-anggota-kelompok', [
            'rekening' => $rekening,
            'porsi' => $porsiAnggota,
            'transaksi' => $rekening->transaksi()->where('id_profile', $profiles[1])->get(),
        ])->render();

        $this->assertStringContainsString($porsiAnggota['nama'], $html);
        $this->assertStringNotContainsString($namaAnggotaLain, $html);
        $this->assertStringContainsString('Kewajiban / Bulan', $html);
    }

    public function test_cetak_formulir_pembukaan_memuat_identitas_anggota_dan_kolom_tanda_tangan(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(3);
        $rekening = $this->buatRekening($profiles, $produk, [300000, 150000, 100000]);

        $rekening = $rekening->refresh();
        $anggota = $rekening->anggota->sortByDesc(fn (AnggotaRekeningKelompok $row) => $row->peran === 'ketua');

        $view = 'pdf.formulir-pembukaan-rekening-kelompok';
        $data = ['rekening' => $rekening, 'anggota' => $anggota];

        $html = view($view, $data)->render();

        foreach ($rekening->anggota as $row) {
            $this->assertStringContainsString($row->nama_lengkap, $html);
        }

        $this->assertStringContainsString('FORMULIR PEMBUKAAN REKENING GABUNGAN', $html);
        $this->assertStringContainsString('INFORMASI JENIS REKENING YANG DIBUKA', $html);
        $this->assertStringContainsString('Pencairan rekening kelompok', $html);
        $this->assertStringContainsString('LEMBAR TANDA TANGAN ANGGOTA', $html);
        $this->assertStringContainsString('Ketua Kelompok / Penanggung Jawab', $html);
        $this->assertSame(3, substr_count($html, 'Tanda tangan &amp; tanggal'));

        $pdf = Pdf::loadView($view, $data)->output();
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_halaman_admin_menampilkan_rekening_kelompok(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $admin = Admin::query()->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        Livewire::test(ListRekeningKelompoks::class)
            ->assertStatus(200)
            ->assertCanSeeTableRecords([$rekening])
            ->assertTableActionHasLabel('cetakRekeningKelompok', 'Rekening Kelompok', $rekening);
    }

    public function test_halaman_edit_rekening_kelompok_dapat_dibuka(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $admin = Admin::query()->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        Livewire::test(EditRekeningKelompok::class, ['record' => $rekening->getKey()])
            ->assertStatus(200)
            ->assertFormSet(['no_rekening' => $rekening->no_rekening]);
    }

    public function test_aksi_catat_setoran_dari_panel_admin_menambah_transaksi(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $admin = Admin::query()->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        Livewire::test(ListRekeningKelompoks::class)
            ->callTableAction('catatSetoran', $rekening, data: [
                'id_profile' => $profiles[0],
                'jumlah' => 750000,
                'keterangan' => 'Setoran uji',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('transaksi_rekening_kelompoks', [
            'rekening_kelompok_id' => $rekening->id,
            'id_profile' => $profiles[0],
            'jenis_transaksi' => 'debit',
            'jumlah' => 750000,
        ]);
    }

    public function test_cek_pinjaman_anggota_hanya_mendeteksi_pinjaman_aktif_anggota_kelompok(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(4);
        $rekening = $this->buatRekening([$profiles[0], $profiles[1], $profiles[2]], $produk);

        $pinjamanAktif = $this->buatPinjaman($this->idUserUntukProfile($profiles[1]), 'approved');
        $this->buatPinjaman($this->idUserUntukProfile($profiles[2]), 'completed');
        $this->buatPinjaman($this->idUserUntukProfile($profiles[2]), 'pending');
        $this->buatPinjaman($this->idUserUntukProfile($profiles[3]), 'approved');

        $hasil = $this->porsiService->cekPinjamanAnggota($rekening->refresh());

        $this->assertCount(3, $hasil);
        $this->assertTrue(
            $hasil->firstWhere('id_profile', $profiles[1])['pinjaman_aktif']
                ->contains(fn (Pinjaman $pinjaman) => $pinjaman->id_pinjaman === $pinjamanAktif->id_pinjaman)
        );
        $this->assertTrue($hasil->firstWhere('id_profile', $profiles[0])['pinjaman_aktif']->isEmpty());
        $this->assertTrue($hasil->firstWhere('id_profile', $profiles[2])['pinjaman_aktif']->isEmpty());
    }

    public function test_pencairan_tetap_boleh_walau_ada_pinjaman_aktif_secara_default(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 500000, 'Setoran', 'ST', '1');
        $this->buatPinjaman($this->idUserUntukProfile($profiles[1]), 'approved');

        $this->assertFalse($this->porsiService->pencairanDiblokirKarenaPinjamanAktif($rekening->refresh()));

        $this->porsiService->cairkan($rekening->refresh(), '1');

        $this->assertSame('selesai', $rekening->refresh()->status);
    }

    public function test_pencairan_diblokir_bila_konfigurasi_blokir_diaktifkan(): void
    {
        config()->set('rekening_kelompok.cairkan.blokir_jika_pinjaman_aktif', true);

        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 500000, 'Setoran', 'ST', '1');
        $this->buatPinjaman($this->idUserUntukProfile($profiles[1]), 'approved');

        $this->assertTrue($this->porsiService->pencairanDiblokirKarenaPinjamanAktif($rekening->refresh()));

        try {
            $this->porsiService->cairkan($rekening->refresh(), '1');
            $this->fail('Pencairan seharusnya diblokir saat masih ada pinjaman aktif.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('diblokir', $e->getMessage());
        }

        $this->assertSame('aktif', $rekening->refresh()->status);
        $this->assertEqualsWithDelta(500000.0, $rekening->refresh()->saldo, 0.01);
    }

    public function test_popup_cek_pinjaman_tampil_sebelum_konfirmasi_pencairan(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 500000, 'Setoran', 'ST', '1');
        $pinjaman = $this->buatPinjaman($this->idUserUntukProfile($profiles[1]), 'approved');

        $admin = Admin::query()->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        $component = Livewire::test(ListRekeningKelompoks::class)
            ->mountTableAction('cairkan', $rekening->refresh())
            ->assertSee('Cek Pinjaman Anggota')
            ->assertSee('Konfirmasi Pencairan')
            ->assertSee('Perhatian.')
            ->assertSee($pinjaman->no_pinjaman);

        $this->assertStringContainsString('html.dark .cek-pinjaman-pinjaman', $component->html());

        $this->assertDoesNotMatchRegularExpression(
            '/disabled="disabled"[^>]*wire:target="dispatchFormEvent"/',
            $component->html()
        );

        $component->callMountedTableAction()
            ->assertHasNoTableActionErrors()
            ->assertNotified();

        $this->assertSame('selesai', $rekening->refresh()->status);
    }

    public function test_popup_cek_pinjaman_menampilkan_peringatan_blokir_bila_konfigurasi_aktif(): void
    {
        config()->set('rekening_kelompok.cairkan.blokir_jika_pinjaman_aktif', true);

        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 500000, 'Setoran', 'ST', '1');
        $this->buatPinjaman($this->idUserUntukProfile($profiles[1]), 'approved');

        $admin = Admin::query()->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        $component = Livewire::test(ListRekeningKelompoks::class)
            ->mountTableAction('cairkan', $rekening->refresh())
            ->assertSee('Pencairan diblokir.');

        $this->assertMatchesRegularExpression(
            '/disabled="disabled"[^>]*wire:target="dispatchFormEvent"/',
            $component->html()
        );

        $component->callMountedTableAction();

        $this->assertSame('aktif', $rekening->refresh()->status);
        $this->assertEqualsWithDelta(500000.0, $rekening->refresh()->saldo, 0.01);
    }

    public function test_popup_cek_pinjaman_menandai_aman_bila_tidak_ada_pinjaman_aktif(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $admin = Admin::query()->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        Livewire::test(ListRekeningKelompoks::class)
            ->mountTableAction('cairkan', $rekening->refresh())
            ->assertSee('Aman.')
            ->assertSee('Tidak ada anggota kelompok yang memiliki pinjaman aktif.');
    }

    public function test_porsi_setelah_pencairan_dihitung_dari_nominal_penarikan(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 700000, 'Setoran', 'ST', '1');
        $this->porsiService->catatSetoran($rekening, $profiles[1], 300000, 'Setoran', 'ST', '1');

        $pencairan = $this->porsiService->cairkan($rekening->refresh(), '1');
        $rekening = $rekening->refresh();

        $this->assertEqualsWithDelta(0.0, (float) $this->porsiService->hitung($rekening)->sum('saldo_akhir'), 0.01);

        $porsi = $this->porsiService->hitung($rekening, (float) $pencairan->jumlah);

        $this->assertEqualsWithDelta(1000000.0, $porsi->sum('saldo_akhir'), 0.01);
        $this->assertEqualsWithDelta(700000.0, $porsi->firstWhere('id_profile', $profiles[0])['saldo_akhir'], 0.01);
        $this->assertEqualsWithDelta(70.0, $porsi->firstWhere('id_profile', $profiles[0])['porsi'], 0.01);
        $this->assertEqualsWithDelta(300000.0, $porsi->firstWhere('id_profile', $profiles[1])['saldo_akhir'], 0.01);
    }

    public function test_slip_penarikan_dapat_diunduh_setelah_pencairan(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 700000, 'Setoran', 'ST', '1');
        $this->porsiService->cairkan($rekening->refresh(), '1');

        $admin = Admin::query()->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->get(route('rekening-kelompok.slip-penarikan', $rekening))
            ->assertOk()
            ->assertDownload('slip-penarikan-'.$rekening->no_rekening.'.pdf');
    }

    public function test_slip_penarikan_404_bila_rekening_belum_dicairkan(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 700000, 'Setoran', 'ST', '1');

        $admin = Admin::query()->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->get(route('rekening-kelompok.slip-penarikan', $rekening))
            ->assertNotFound();
    }

    public function test_slip_penarikan_memuat_nominal_komposisi_dan_ttd_ketua_teller(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 700000, 'Setoran', 'ST', '1');
        $this->porsiService->catatSetoran($rekening, $profiles[1], 300000, 'Setoran', 'ST', '1');

        $admin = Admin::query()->firstOrFail();
        $pencairan = $this->porsiService->cairkan($rekening->refresh(), (string) $admin->id);
        $rekening = $rekening->refresh();

        $data = [
            'rekening' => $rekening,
            'pencairan' => $pencairan,
            'semuaPorsi' => $this->porsiService->hitung($rekening, (float) $pencairan->jumlah),
            'teller' => $admin,
        ];

        $html = view('pdf.slip-penarikan-rekening-kelompok', $data)->render();

        $this->assertStringContainsString('SLIP PENARIKAN REKENING KELOMPOK', $html);
        $this->assertStringContainsString('Rp 1.000.000', $html);
        $this->assertStringContainsString('KOMPOSISI ANGGOTA', $html);
        $this->assertStringContainsString('70,00%', $html);
        $this->assertStringContainsString('700.000', $html);
        $this->assertStringContainsString('300.000', $html);
        $this->assertStringContainsString('Ketua / Penanggung Jawab', $html);
        $this->assertStringContainsString('Teller / Kasir', $html);
        $this->assertStringContainsString($admin->name, $html);
        $this->assertSame(2, substr_count($html, 'class="ttd-nama"'));

        $pdf = Pdf::loadView('pdf.slip-penarikan-rekening-kelompok', $data)->output();
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_aksi_slip_penarikan_tampil_setelah_pencairan_dan_tertaut_di_notifikasi(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 500000, 'Setoran', 'ST', '1');

        $admin = Admin::query()->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        $component = Livewire::test(ListRekeningKelompoks::class)
            ->assertTableActionHidden('slipPenarikan', $rekening->refresh())
            ->mountTableAction('cairkan', $rekening->refresh())
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors()
            ->assertTableActionVisible('slipPenarikan', $rekening->refresh());

        $this->assertStringContainsString(
            json_encode(route('rekening-kelompok.slip-penarikan', $rekening)),
            json_encode(session('filament.notifications'))
        );

        $component->assertNotified('Rekening kelompok dicairkan');
    }

    public function test_mutasi_kelompok_urut_terbaru_di_atas_dan_badge_anggota_berwarna_beda(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk);

        $lama = TransaksiRekeningKelompok::create([
            'rekening_kelompok_id' => $rekening->id,
            'id_profile' => $profiles[0],
            'jenis_transaksi' => 'debit',
            'jumlah' => 100000,
            'tanggal_transaksi' => Carbon::parse('2026-01-02 09:00:00'),
            'keterangan' => 'Setoran lama',
            'kode_transaksi' => 'ST',
        ]);

        $baru = TransaksiRekeningKelompok::create([
            'rekening_kelompok_id' => $rekening->id,
            'id_profile' => $profiles[1],
            'jenis_transaksi' => 'debit',
            'jumlah' => 200000,
            'tanggal_transaksi' => Carbon::parse('2026-03-10 09:00:00'),
            'keterangan' => 'Setoran baru',
            'kode_transaksi' => 'ST',
        ]);

        $admin = Admin::query()->firstOrFail();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin, 'admin');

        $baruBerikutnya = TransaksiRekeningKelompok::create([
            'rekening_kelompok_id' => $rekening->id,
            'id_profile' => $profiles[0],
            'jenis_transaksi' => 'debit',
            'jumlah' => 300000,
            'tanggal_transaksi' => Carbon::parse('2026-03-10 09:00:00'),
            'keterangan' => 'Setoran baru berikutnya',
            'kode_transaksi' => 'ST',
        ]);

        $component = Livewire::test(TransaksiRelationManager::class, [
            'ownerRecord' => $rekening->refresh(),
            'pageClass' => EditRekeningKelompok::class,
        ])->assertCanSeeTableRecords([$baruBerikutnya, $baru, $lama], inOrder: true);

        preg_match_all('/<span[^>]*style="[^"]*--c-600:\s*([^;"]+)[^"]*"[^>]*class="[^"]*fi-badge/', $component->html(), $matches);

        $warna = array_values(array_unique($matches[1] ?? []));

        $this->assertGreaterThanOrEqual(2, count($warna));
    }
}
