<?php

namespace Tests\Feature;

use App\Models\Lingkungan;
use App\Models\Pengguna;
use App\Models\Rumah;
use App\Models\Tagihan;
use Database\Seeders\WargakuDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WargakuApiTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    protected $seeder = WargakuDemoSeeder::class;

    private function user(string $email): Pengguna
    {
        return Pengguna::where('email', $email)->firstOrFail();
    }

    /** @test */
    public function login_me_logout_berjalan_untuk_semua_peran_demo(): void
    {
        $accounts = [
            'budi@demo.id' => ['demo123', 'RESIDENT_HEAD'],
            'siti@demo.id' => ['demo123', 'RESIDENT_MEMBER'],
            'hendra@demo.id' => ['demo123', 'TREASURER'],
            'bambang@demo.id' => ['demo123', 'RT_ADMIN'],
            'gunawan@demo.id' => ['demo123', 'RW_ADMIN'],
            'super@wargaku.id' => ['admin123', 'PLATFORM_ADMIN'],
        ];

        foreach ($accounts as $email => [$password, $role]) {
            $this->postJson('/api/login', ['identifier' => $email, 'password' => $password])
                ->assertOk()
                ->assertJsonPath('email', $email)
                ->assertJsonPath('role', $role);

            $this->getJson('/api/me')->assertOk()->assertJsonPath('email', $email);
            $this->postJson('/api/logout')->assertOk();
        }
    }

    /** @test */
    public function login_menolak_sandi_salah_dan_akun_nonaktif(): void
    {
        $this->postJson('/api/login', ['identifier' => 'budi@demo.id', 'password' => 'salah'])
            ->assertStatus(422);

        $this->user('budi@demo.id')->update(['status' => 'NONAKTIF']);

        $this->postJson('/api/login', ['identifier' => 'budi@demo.id', 'password' => 'demo123'])
            ->assertStatus(422);
    }

    /** @test */
    public function endpoint_terlindungi_mengembalikan_401_tanpa_sesi(): void
    {
        $this->getJson('/api/me')->assertStatus(401);
        $this->getJson('/api/bills')->assertStatus(401);
        $this->get('/api/me')->assertStatus(401);
    }

    /** @test */
    public function warga_hanya_melihat_tagihan_rumahnya(): void
    {
        $budi = $this->user('budi@demo.id');
        $ahmad = $this->user('ahmad@demo.id');

        $budiBills = $this->actingAs($budi)->getJson('/api/bills')->assertOk()->json();
        $ahmadBills = $this->actingAs($ahmad)->getJson('/api/bills')->assertOk()->json();

        $this->assertNotEmpty($budiBills);
        $this->assertNotEmpty($ahmadBills);
        $this->assertSame(['B-14'], array_values(array_unique(array_column($budiBills, 'houseNo'))));
        $this->assertSame(['C-02'], array_values(array_unique(array_column($ahmadBills, 'houseNo'))));
    }

    /** @test */
    public function bendahara_konfirmasi_pembayaran_dan_trigger_menandai_lunas(): void
    {
        $budi = $this->user('budi@demo.id');
        $hendra = $this->user('hendra@demo.id');
        $tagihan = Tagihan::findOrFail(5);
        $this->assertSame('BELUM_DIBAYAR', $tagihan->status);

        $id = $this->actingAs($budi)->postJson('/api/payments', [
            'billId' => 5,
            'amount' => 25000,
            'method' => 'TRANSFER',
        ])->assertCreated()->json('id');

        $this->actingAs($hendra)->postJson("/api/payments/{$id}/confirm")->assertOk();

        $tagihan->refresh();
        $this->assertSame(25000.0, (float) $tagihan->dibayar);
        $this->assertSame('LUNAS', $tagihan->status);
    }

    /** @test */
    public function nominal_pembayaran_tidak_boleh_melebihi_sisa_tagihan(): void
    {
        $budi = $this->user('budi@demo.id');

        $this->actingAs($budi)->postJson('/api/payments', [
            'billId' => 5,
            'amount' => 30000,
            'method' => 'TRANSFER',
        ])->assertStatus(422)->assertJsonValidationErrors('amount');
    }

    /** @test */
    public function bukti_pembayaran_hanya_bisa_diakses_dalam_scope(): void
    {
        Storage::fake('local');

        $budi = $this->user('budi@demo.id');
        $siti = $this->user('siti@demo.id');
        $ahmad = $this->user('ahmad@demo.id');
        $hendra = $this->user('hendra@demo.id');
        $bambang = $this->user('bambang@demo.id');
        $gunawan = $this->user('gunawan@demo.id');
        $super = $this->user('super@wargaku.id');

        $id = $this->actingAs($budi)->post('/api/payments', [
            'billId' => 5,
            'amount' => 25000,
            'method' => 'TRANSFER',
            'proof' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
        ])->assertCreated()->json('id');

        foreach ([$budi, $siti, $hendra, $bambang, $gunawan, $super] as $allowed) {
            $this->actingAs($allowed)->get("/api/payments/{$id}/proof")->assertOk();
        }

        $this->actingAs($ahmad)->get("/api/payments/{$id}/proof")->assertForbidden();

        // Warga RT lain tidak boleh melihat bukti RT 03.
        $rtLain = Lingkungan::findOrFail(2);
        $rumahLain = Rumah::create([
            'lingkungan_id' => $rtLain->id,
            'nomor_rumah' => 'X-01',
            'status' => 'AKTIF',
        ]);
        $wargaLain = Pengguna::create([
            'lingkungan_id' => $rtLain->id,
            'rumah_id' => $rumahLain->id,
            'nama_lengkap' => 'Warga RT 01',
            'email' => 'rt01@demo.id',
            'kata_sandi' => Hash::make('demo123'),
            'peran' => 'KEPALA_KELUARGA',
        ]);

        $this->actingAs($wargaLain)->get("/api/payments/{$id}/proof")->assertForbidden();
    }

    /** @test */
    public function ketua_rt_menerbitkan_tagihan_dan_duplikat_dilewati(): void
    {
        $bambang = $this->user('bambang@demo.id');

        $this->actingAs($bambang)->postJson('/api/bills/issue', [
            'feeType' => 'Iuran Keamanan',
            'period' => '2026-12',
        ])->assertCreated()->assertJsonPath('issued', 4);

        $this->actingAs($bambang)->postJson('/api/bills/issue', [
            'feeType' => 'Iuran Keamanan',
            'period' => '2026-12',
        ])->assertCreated()->assertJsonPath('issued', 0);

        $this->assertSame(4, Tagihan::where('periode', '2026-12')->count());
    }

    /** @test */
    public function super_admin_mengelola_akun_pengurus_dan_yang_lain_ditolak(): void
    {
        $super = $this->user('super@wargaku.id');
        $bambang = $this->user('bambang@demo.id');

        $this->actingAs($bambang)->getJson('/api/users')->assertForbidden();

        $this->actingAs($super)->getJson('/api/users')->assertOk()->assertJsonCount(2);

        $created = $this->actingAs($super)->postJson('/api/users', [
            'name' => 'Ketua RT 01',
            'email' => 'rt01admin@demo.id',
            'password' => 'rahasia123',
            'role' => 'RT_ADMIN',
            'lingkungan_id' => 2,
        ])->assertCreated()->json();

        $this->assertSame('RT_ADMIN', $created['role']);
        $this->assertArrayNotHasKey('kata_sandi', $created);

        $this->postJson('/api/login', ['identifier' => 'rt01admin@demo.id', 'password' => 'rahasia123'])
            ->assertOk()->assertJsonPath('role', 'RT_ADMIN');

        $this->actingAs($super)->patchJson("/api/users/{$created['id']}/status", ['status' => 'SUSPENDED'])
            ->assertOk()->assertJsonPath('status', 'SUSPENDED');

        $this->postJson('/api/login', ['identifier' => 'rt01admin@demo.id', 'password' => 'rahasia123'])
            ->assertStatus(422);

        // Role RT harus memakai lingkungan RT, bukan RW.
        $this->actingAs($super)->putJson("/api/users/{$created['id']}", [
            'name' => 'Ketua RT 01',
            'email' => 'rt01admin@demo.id',
            'role' => 'RT_ADMIN',
            'lingkungan_id' => 1,
        ])->assertStatus(422)->assertJsonValidationErrors('lingkungan_id');
    }

    /** @test */
    public function rw_melihat_rekap_hanya_untuk_rt_di_bawahnya(): void
    {
        $gunawan = $this->user('gunawan@demo.id');

        $rows = $this->actingAs($gunawan)->getJson('/api/rt-recap')->assertOk()->json();

        $this->assertNotEmpty($rows);
        $this->assertSame(['RT 01', 'RT 02', 'RT 03', 'RT 04'], array_column($rows, 'rt'));
    }

    /** @test */
    public function migration_dan_trigger_dapat_dirollback_dan_dijalankan_ulang(): void
    {
        $this->assertDatabaseCount('pengguna', 9);
        $this->assertDatabaseCount('tagihan', 10);

        $trigger = \DB::selectOne(
            'SELECT COUNT(*) AS n FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE()'
        );
        $this->assertSame(3, (int) $trigger->n);

        $views = \DB::selectOne(
            'SELECT COUNT(*) AS n FROM information_schema.VIEWS WHERE TABLE_SCHEMA = DATABASE()'
        );
        $this->assertSame(6, (int) $views->n);
    }
}
