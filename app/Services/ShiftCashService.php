<?php

namespace App\Services;

use App\Models\CashTransfer;
use App\Models\Income;
use App\Models\Payment;
use App\Models\Shift;
use Carbon\CarbonInterface;

/**
 * Satu-satunya tempat perhitungan kas shift (single source of truth).
 *
 * Sebelumnya rumus ini disalin di 4 controller + 1 trait dan sempat berbeda:
 * jalur recalculate otomatis lupa mengurangkan setor/tukar tunai sehingga kas
 * shift berikutnya membengkak. Semua pemanggil wajib lewat kelas ini.
 *
 * Rumus:
 *   kas_akhir = kas_awal + uang_tunai_masuk - pengeluaran - setor_tukar_tunai
 *
 * "Uang tunai masuk" = pembayaran cash + bagian cash dari pembayaran split
 *                     + pemasukan manual (incomes) pada shift tersebut.
 * Pembayaran non-tunai (transfer penuh) TIDAK menambah isi laci.
 */
class ShiftCashService
{
    /**
     * Total uang tunai yang masuk ke laci selama shift.
     *
     * @param  CarbonInterface|null  $until  Batas akhir (default: end_time shift, atau sekarang bila shift masih terbuka)
     */
    public function cashIn(Shift $shift, ?CarbonInterface $until = null): float
    {
        $end = $until ?? $shift->end_time ?? now();

        $total = 0.0;

        $payments = Payment::query()
            ->where('created_by', $shift->user_id)
            ->where('created_at', '>=', $shift->start_time)
            ->where('created_at', '<=', $end)
            ->whereIn('method', ['cash', 'split'])
            ->get(['method', 'amount', 'cash_amount']);

        foreach ($payments as $payment) {
            $total += $payment->method === 'cash'
                ? (float) $payment->amount
                : (float) $payment->cash_amount;
        }

        $total += (float) Income::where('shift_id', $shift->id)->sum('amount');

        return round($total, 2);
    }

    /**
     * Total setor/tukar tunai (uang yang keluar dari laci).
     */
    public function transfers(Shift $shift, ?CarbonInterface $until = null): float
    {
        $query = CashTransfer::where('shift_id', $shift->id);

        if ($until !== null) {
            $query->where('created_at', '<=', $until);
        }

        return round((float) $query->sum('amount'), 2);
    }

    /**
     * Kas akhir shift.
     */
    public function finalCash(Shift $shift, ?CarbonInterface $until = null): float
    {
        return round(
            (float) $shift->initial_cash
            + $this->cashIn($shift, $until)
            - (float) $shift->expense_total
            - $this->transfers($shift, $until),
            2
        );
    }

    /**
     * Identitas service untuk container (memudahkan testing / injection).
     */
    public static function make(): self
    {
        return app(self::class);
    }
}
