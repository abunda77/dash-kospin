<?php

namespace Tests;

use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    /**
     * Buat profile untuk user dan kembalikan profiles.id yang sebenarnya.
     *
     * Model Profile memakai primary key `id_user`, sehingga atribut `id`
     * belum terisi pada instance hasil factory()->create(). Kolom `id`
     * dibaca ulang dari database agar FK seperti tabungans.id_profile valid.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function profileIdFor(User $user, array $attributes = []): int
    {
        Profile::factory()->create(array_merge([
            'id_user' => $user->id,
            'is_active' => true,
        ], $attributes));

        return (int) DB::table('profiles')->where('id_user', $user->id)->value('id');
    }
}
