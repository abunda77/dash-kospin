<?php

namespace Tests\Feature;

use App\Filament\Resources\RekeningKelompokResource\Pages\EditRekeningKelompok;
use App\Filament\Resources\RekeningKelompokResource\Pages\ListRekeningKelompoks;
use App\Models\Admin;
use App\Models\AnggotaRekeningKelompok;
use App\Models\BeayaTabungan;
use App\Models\JenisTabungan;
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

    public function test_cetak_buku_tabungan_dan_rekening_koran_berhasil_dirender(): void
    {
        $produk = $this->buatProduk(0);
        $profiles = $this->buatAnggota(2);
        $rekening = $this->buatRekening($profiles, $produk, [300000, 150000]);

        $this->porsiService->catatSetoran($rekening, $profiles[0], 500000, 'Setoran', 'ST', '1');
        $this->porsiService->catatSetoran($rekening, $profiles[1], 250000, 'Setoran', 'ST', '1');

        $rekening = $rekening->refresh();
        $semuaPorsi = $this->porsiService->hitung($rekening);
        $transaksi = $rekening->transaksi()->orderBy('tanggal_transaksi')->orderBy('id')->get();

        $buku = Pdf::loadView('pdf.buku-tabungan-kelompok', [
            'rekening' => $rekening,
            'transaksi' => $transaksi,
            'semuaPorsi' => $semuaPorsi,
        ])->output();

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
        $this->assertStringContainsString('INFORMASI JENIS TABUNGAN YANG DIBUKA', $html);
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
            ->assertCanSeeTableRecords([$rekening]);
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
}
