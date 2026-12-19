<?php

namespace Tests\Unit;

use App\Models\Shift;
use App\Models\User;
use App\Services\ShiftCashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Mengunci perbaikan bug kas: setor/tukar tunai WAJIB mengurangi kas akhir.
 *
 * Bug nyata (Des 2026): `ManagesPayments` menghitung ulang kas akhir shift
 * tertutup tanpa mengurangkan setor tunai; karena cascade, kas shift aktif
 * membengkak Rp 4.284.000. Test ini menjaga agar rumusnya tidak mundur lagi.
 */
class ShiftCashServiceTest extends TestCase
{
    use RefreshDatabase;

    private function makeShift(array $attrs = []): Shift
    {
        $user = User::factory()->create(['usertype' => 'owner', 'is_active' => true]);

        return Shift::create(array_merge([
            'user_id' => $user->id,
            'initial_cash' => 1_000_000,
            'cash_total' => 0,
            'expense_total' => 0,
            'income_total' => 0,
            'start_time' => now()->subHours(8),
            'end_time' => now()->subHour(),
            'status' => 'closed',
        ], $attrs));
    }

    private function addTransfer(Shift $shift, float $amount): void
    {
        DB::table('cash_transfers')->insert([
            'shift_id' => $shift->id,
            'amount' => $amount,
            'type' => 'setor',
            'description' => 'setor tunai',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_final_cash_without_activity_equals_initial_cash(): void
    {
        $shift = $this->makeShift();

        $this->assertSame(1_000_000.0, app(ShiftCashService::class)->finalCash($shift));
    }

    public function test_final_cash_subtracts_cash_transfers(): void
    {
        $shift = $this->makeShift();
        $this->addTransfer($shift, 200_000);

        // Inilah bug yang pernah terjadi: tanpa pengurangan setor hasilnya 1.000.000.
        $this->assertSame(800_000.0, app(ShiftCashService::class)->finalCash($shift));
    }

    public function test_final_cash_subtracts_expenses(): void
    {
        $shift = $this->makeShift(['expense_total' => 50_000]);

        $this->assertSame(950_000.0, app(ShiftCashService::class)->finalCash($shift));
    }

    public function test_transfers_are_summed(): void
    {
        $shift = $this->makeShift();
        $this->addTransfer($shift, 200_000);
        $this->addTransfer($shift, 50_000);

        $this->assertSame(250_000.0, app(ShiftCashService::class)->transfers($shift));
        $this->assertSame(750_000.0, app(ShiftCashService::class)->finalCash($shift));
    }

    public function test_model_helpers_delegate_to_service(): void
    {
        $shift = $this->makeShift();
        $this->addTransfer($shift, 100_000);

        // calculateFinalCash()/getExpectedCash() dulu punya rumus sendiri tanpa setor.
        $this->assertSame(900_000.0, $shift->calculateFinalCash());
        $this->assertSame(900_000.0, $shift->getExpectedCash());
    }
}
