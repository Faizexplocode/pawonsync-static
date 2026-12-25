<?php

namespace App\Support;

use App\Models\KalenderKapasitas;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * SUC-7: Melihat Kalender & Jadwal Dapur (ScheduleService).
 *
 * Entity: Seller + KalenderKapasitas [Kitchen], Pesanan [Order], ItemPesanan [OrderItem], Pengiriman [Delivery].
 */
class ScheduleService
{
    /**
     * 3 getKitchenSchedule(sellerId, month, year).
     *
     * @return array<string, mixed>
     */
    public function getKitchenSchedule(User $seller, Carbon $awal): array
    {
        $akhir = (clone $awal)->endOfMonth();
        $kapasitas = $this->findBySeller($seller, $awal, $akhir);
        $orders = $this->getOrdersByDateRange($seller, $awal, $akhir);

        $totalPorsi = $this->calculateDailyProductionLoad($orders)->sum();
        $kapasitasMaks = (int) $kapasitas->sum('kapasitas_maks');

        return [
            'bulanLabel' => $awal->locale('id')->translatedFormat('F Y'),
            'bulan' => $awal->format('Y-m'),
            'awal' => $awal,
            'hariDalamBulan' => (int) $awal->daysInMonth,
            'offsetHari' => (int) $awal->dayOfWeekIso,
            'events' => $orders->map(fn (Pesanan $order) => [
                'id' => $order->id,
                'date' => (int) $order->tanggal_acara->format('j'),
                'title' => $order->judul(),
                'load' => $order->jumlah_porsi.' box',
                'time' => substr((string) $order->waktu_acara, 0, 5),
                'tone' => $order->status->tone(),
                'delivery' => $order->pengiriman?->status?->value,
            ])->all(),
            'busy' => $orders->groupBy(fn (Pesanan $order) => (int) $order->tanggal_acara->format('j'))->map->count()->all(),
            'kapasitas' => $kapasitas,
            'sisaKapasitas' => $this->calculateRemainingCapacity($kapasitas),
            'totalPesanan' => $orders->count(),
            'totalPorsi' => $totalPorsi,
            'kapasitasPersen' => $kapasitasMaks > 0 ? (int) round($totalPorsi / $kapasitasMaks * 100) : 0,
        ];
    }

    /**
     * 19 getDailyDetails(sellerId, date): getOrdersByDate + getDeliveriesByDate.
     *
     * @return array{tanggal: Carbon, orders: Collection<int, Pesanan>, kapasitas: ?KalenderKapasitas}
     */
    public function getDailyDetails(User $seller, Carbon $tanggal): array
    {
        return [
            'tanggal' => $tanggal,
            'orders' => $this->getOrdersByDateRange($seller, $tanggal, $tanggal),
            'kapasitas' => KalenderKapasitas::query()
                ->where('seller_id', $seller->id)
                ->whereDate('tanggal', $tanggal->toDateString())
                ->first(),
        ];
    }

    /**
     * 4 findBySeller(sellerId): data dapur (KalenderKapasitas).
     *
     * @return Collection<int, KalenderKapasitas>
     */
    private function findBySeller(User $seller, Carbon $awal, Carbon $akhir): Collection
    {
        return KalenderKapasitas::query()
            ->where('seller_id', $seller->id)
            ->whereDate('tanggal', '>=', $awal->toDateString())
            ->whereDate('tanggal', '<=', $akhir->toDateString())
            ->orderBy('tanggal')
            ->get();
    }

    /**
     * 6 getOrdersByDateRange + 8 getItemsForOrders + 10 getDeliverySchedules.
     *
     * @return Collection<int, Pesanan>
     */
    private function getOrdersByDateRange(User $seller, Carbon $awal, Carbon $akhir): Collection
    {
        return $seller->pesananSebagaiSeller()
            ->with(['itemPesanan', 'pengiriman'])
            ->whereBetween('tanggal_acara', [$awal->toDateString(), $akhir->toDateString()])
            ->orderBy('tanggal_acara')
            ->get();
    }

    /**
     * 12 calculateDailyProductionLoad(): porsi per tanggal.
     *
     * @param  Collection<int, Pesanan>  $orders
     * @return Collection<string, int>
     */
    private function calculateDailyProductionLoad(Collection $orders): Collection
    {
        return $orders->groupBy(fn (Pesanan $order) => $order->tanggal_acara->toDateString())
            ->map(fn (Collection $harian) => (int) $harian->sum('jumlah_porsi'));
    }

    /**
     * 13 calculateRemainingCapacity().
     *
     * @param  Collection<int, KalenderKapasitas>  $kapasitas
     */
    private function calculateRemainingCapacity(Collection $kapasitas): int
    {
        return (int) $kapasitas->sum(fn (KalenderKapasitas $hari) => $hari->sisa());
    }
}
