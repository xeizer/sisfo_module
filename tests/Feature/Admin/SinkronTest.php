<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Modules\Admin\Enums\Peran;
use App\Modules\Master\Exceptions\DapodikException;
use App\Modules\Master\Models\KoneksiDapodik;
use App\Modules\Master\Models\LogSync;
use App\Modules\Master\Models\Semester;
use App\Modules\Master\Services\SinkronDapodik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

class SinkronTest extends TestCase
{
    use RefreshDatabase;

    private const string KOMPONEN = 'admin::sinkron';

    /** @var array<string, array<string, int>> */
    private const array RINGKASAN = [
        'siswa' => ['total' => 1009, 'baru' => 12, 'dinonaktifkan' => 3, 'aktif_kembali' => 0, 'dihapus' => 0, 'dilewati' => 0],
    ];

    private function masukSebagaiAdmin(): User
    {
        $admin = User::factory()->create(['name' => 'Operator Satu'])->assignRole(Peran::Admin->value);
        $this->actingAs($admin);
        KoneksiDapodik::create(['alamat_ip' => '10.0.0.5', 'port' => 5774, 'npsn' => '12345678', 'token' => 'rahasia']);
        Semester::factory()->aktif()->create(['semester_id' => '20261']);

        return $admin;
    }

    public function test_akses_admin_dan_super_admin_saja(): void
    {
        $this->actingAs(User::factory()->create())->get('http://admin.sisfo.test/sinkron')->assertForbidden();

        $this->masukSebagaiAdmin();
        $this->get('http://admin.sisfo.test/sinkron')->assertOk()->assertSee('10.0.0.5:5774')->assertDontSee('rahasia');
        $this->get('http://admin.sisfo.test/')->assertSee('href="'.route('admin.sinkron').'"', false);

        $this->actingAs(User::factory()->superAdmin()->create())->get('http://admin.sisfo.test/sinkron')->assertOk();
    }

    public function test_sinkron_berhasil_meneruskan_semester_dan_pelaku_lalu_menampilkan_ringkasan(): void
    {
        $admin = $this->masukSebagaiAdmin();

        $this->mock(SinkronDapodik::class, fn (MockInterface $mock) => $mock->shouldReceive('jalankan')
            ->once()->with('20261', $admin->id, false)->andReturn(self::RINGKASAN));

        Livewire::test(self::KOMPONEN)
            ->assertSet('semester', '20261')
            ->call('mulai')
            ->assertSet('ringkasan', self::RINGKASAN)
            ->assertSee('Sinkron selesai.')
            ->assertSee('1.009');
    }

    public function test_sinkron_gagal_menampilkan_pesan(): void
    {
        $this->masukSebagaiAdmin();

        $this->mock(SinkronDapodik::class, fn (MockInterface $mock) => $mock->shouldReceive('jalankan')
            ->once()->andThrow(new DapodikException('Dapodik di 10.0.0.5:5774 tidak bisa dihubungi.')));

        Livewire::test(self::KOMPONEN)
            ->call('mulai')
            ->assertDispatched('toast', pesan: 'Sinkron gagal: Dapodik di 10.0.0.5:5774 tidak bisa dihubungi.', jenis: 'gagal')
            ->assertDontSee('Tetap jalankan');
    }

    public function test_dibatalkan_rem_pengaman_menampilkan_tombol_paksa(): void
    {
        $admin = $this->masukSebagaiAdmin();

        $this->mock(SinkronDapodik::class, function (MockInterface $mock) use ($admin): void {
            $mock->shouldReceive('jalankan')->once()->with('20261', $admin->id, false)
                ->andThrow(DapodikException::dibatalkan('Jumlah siswa aktif turun lebih dari 30%.'));
            $mock->shouldReceive('jalankan')->once()->with('20261', $admin->id, true)->andReturn(self::RINGKASAN);
        });

        Livewire::test(self::KOMPONEN)
            ->assertDontSee('Tetap jalankan')
            ->call('mulai')
            ->assertSee('dibatalkan oleh rem pengaman')
            ->assertSee('Tetap jalankan (abaikan rem pengaman)')
            ->call('paksa')
            ->assertSee('Sinkron selesai.')
            ->assertSet('pesanBatal', null);
    }

    public function test_kode_semester_tidak_valid_ditolak_tanpa_menjalankan_sinkron(): void
    {
        $this->masukSebagaiAdmin();
        $this->mock(SinkronDapodik::class, fn (MockInterface $mock) => $mock->shouldNotReceive('jalankan'));

        foreach (['2026', '20263', 'abcde', ''] as $kode) {
            Livewire::test(self::KOMPONEN)->set('semester', $kode)->call('mulai')->assertHasErrors('semester');
        }
    }

    public function test_riwayat_menyembunyikan_super_admin_dan_menandai_log_terhenti(): void
    {
        $this->masukSebagaiAdmin();
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Nama Rahasia Super']);
        $operator = User::factory()->create(['name' => 'Operator Dua']);

        LogSync::create(['user_id' => $superAdmin->id, 'mulai_at' => now()->subDay(), 'selesai_at' => now()->subDay()->addSeconds(21), 'status' => 'berhasil', 'ringkasan' => self::RINGKASAN]);
        LogSync::create(['user_id' => $operator->id, 'mulai_at' => now()->subHour(), 'status' => 'berjalan']);
        LogSync::create(['user_id' => null, 'mulai_at' => now()->subMinutes(2), 'selesai_at' => now()->subMinute(), 'status' => 'gagal', 'pesan_error' => 'Dapodik mati.']);

        Livewire::test(self::KOMPONEN)
            ->assertDontSee('Nama Rahasia Super')
            ->assertSee('oleh Admin sistem')
            ->assertSee('oleh Operator Dua')
            ->assertSee('Terhenti')
            ->assertSee('oleh Terminal (artisan)')
            ->assertSee('Dapodik mati.')
            ->assertSee('21 detik');
    }

    public function test_tanpa_koneksi_tombol_nonaktif_dan_ada_keterangan(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());

        Livewire::test(self::KOMPONEN)
            ->assertSee('Koneksi Dapodik belum diatur.')
            ->assertSee('Atur koneksi');
    }
}
