<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Superadmin: hak aksesnya setara admin, tetapi tidak tampil di menu
 * Pengguna dan tidak bisa diubah/dihapus dari sana, juga lewat URL langsung.
 */
class SuperadminTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $super;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::create([
            'name' => 'Admin Sekolah', 'email' => 'admin@uji.test',
            'password' => 'rahasia123', 'role' => User::ROLE_ADMIN, 'is_aktif' => true,
        ]);

        $this->super = User::create([
            'name' => 'Super Tersembunyi', 'email' => 'super@uji.test',
            'password' => 'rahasia123', 'role' => User::ROLE_SUPERADMIN, 'is_aktif' => true,
        ]);
    }

    public function test_superadmin_setara_admin(): void
    {
        $this->assertTrue($this->super->isAdmin());

        $this->actingAs($this->super, 'web')
            ->get(route('pengguna.index'))
            ->assertOk();
    }

    public function test_superadmin_tidak_tampil_di_menu_pengguna(): void
    {
        $this->actingAs($this->admin, 'web')
            ->get(route('pengguna.index'))
            ->assertOk()
            ->assertSee('Admin Sekolah')
            ->assertDontSee('Super Tersembunyi')
            ->assertDontSee('super@uji.test');
    }

    public function test_superadmin_tidak_bisa_diubah_atau_dihapus_dari_menu_pengguna(): void
    {
        $this->actingAs($this->admin, 'web');

        $this->get(route('pengguna.edit', $this->super))->assertNotFound();
        $this->put(route('pengguna.update', $this->super), [
            'name' => 'Diubah', 'email' => 'super@uji.test', 'role' => 'operator',
        ])->assertNotFound();
        $this->delete(route('pengguna.destroy', $this->super))->assertNotFound();
        $this->delete(route('pengguna.hapus-massal'), ['ids' => [$this->super->id]]);

        $this->assertDatabaseHas('users', ['id' => $this->super->id, 'role' => User::ROLE_SUPERADMIN]);
    }
}
