<?php

namespace Database\Factories;

use App\Models\BeayaTabungan;
use App\Models\JenisTabungan;
use App\Models\ProdukTabungan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProdukTabungan>
 */
class ProdukTabunganFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode_produk' => fake()->unique()->regexify('[A-Z]{3}[0-9]{3}'),
            'nama_produk' => fake()->words(3, true),
            'jenis_tabungan_id' => JenisTabungan::firstOrCreate(['name' => 'reguler'])->id,
            'bunga_beaya_id' => BeayaTabungan::query()->firstOrCreate(
                ['name' => 'Beaya Default'],
                ['persentase_bunga' => 6, 'biaya_administrasi' => 0]
            )->id,
            'keterangan' => fake()->sentence(),
        ];
    }
}
