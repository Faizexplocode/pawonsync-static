<?php

namespace App\Support;

use App\Enums\StatusMilestone;
use App\Enums\StatusPesanan;
use App\Models\ItemPesanan;
use App\Models\Notifikasi;
use App\Models\PackagingChecklist;
use App\Models\Pesanan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SUC-5: Memeriksa Packaging Checklist (PackagingService).
 *
 * Entity: Pesanan [Order], ItemPesanan [OrderItem], PackagingChecklist [PackagingBatch / PkgChecklist],
 * ItemChecklist.
 */
class PackagingService
{
    /**
     * 3 getPackagingData(orderId): find, getItems, findByOrder, getChecklist.
     *
     * @return array{packaging: PackagingChecklist, items: array<int, array{id: int, nama: string, qty: int, dicentang: bool}>, persen: int}
     */
    public function getPackagingData(Pesanan $order): array
    {
        $packaging = $order->packagingChecklist()->firstOrNew([], ['selesai' => false, 'jumlah_box' => 0]);
        $dicentang = $packaging->exists
            ? $packaging->itemChecklist()->where('dicentang', true)->pluck('item_pesanan_id')->all()
            : [];

        $items = $order->itemPesanan()->with('menu')->get()
            ->map(fn (ItemPesanan $item) => [
                'id' => $item->id,
                'nama' => $item->menu?->nama ?? 'Menu',
                'qty' => (int) $item->qty,
                'dicentang' => in_array($item->id, $dicentang, true),
            ])->all();

        return [
            'packaging' => $packaging,
            'items' => $items,
            'persen' => $packaging->persen(),
        ];
    }

    /**
     * 17 updatePackaging(orderId, checklist, boxCount).
     *
     * @param  array<int, int>  $checklist  id item pesanan yang sudah dicentang
     */
    public function updatePackaging(Pesanan $order, array $checklist, int $boxCount, bool $selesai): void
    {
        if ($selesai) {
            $this->validatePackaging($order, $checklist, $boxCount);
        }

        DB::transaction(function () use ($order, $checklist, $boxCount, $selesai) {
            $packaging = $this->updateBoxCount($order, $boxCount, $selesai);
            $this->saveChecklist($packaging, $order, $checklist);

            if ($selesai) {
                $this->markAsReady($order);
            }
        });
    }

    /**
     * 18 getRequiredQuantities(orderId).
     */
    public function getRequiredQuantities(Pesanan $order): int
    {
        return (int) $order->itemPesanan()->sum('qty');
    }

    /**
     * 20 validatePackaging(); alt [Jumlah box atau item tidak sesuai] -> ValidationError.
     *
     * @param  array<int, int>  $checklist
     */
    private function validatePackaging(Pesanan $order, array $checklist, int $boxCount): void
    {
        if (! in_array($order->status, [StatusPesanan::Diproses, StatusPesanan::SiapKirim], true)) {
            throw ValidationException::withMessages(['selesai' => 'Pesanan belum berada di tahap produksi.']);
        }

        $total = $this->getRequiredQuantities($order);

        if ($boxCount < $total) {
            throw ValidationException::withMessages([
                'jumlah_box' => 'Box belum lengkap: '.$boxCount.' dari '.$total.'. Kurang '.($total - $boxCount).' box.',
            ]);
        }

        $belum = $checklist === []
            ? collect()
            : $order->itemPesanan()->whereNotIn('id', $checklist)->pluck('id');

        if ($checklist !== [] && $belum->isNotEmpty()) {
            throw ValidationException::withMessages(['checklist' => 'Masih ada item yang belum dicentang.']);
        }
    }

    /**
     * 24 saveChecklist(checklist) ke entity ItemChecklist.
     *
     * @param  array<int, int>  $checklist
     */
    private function saveChecklist(PackagingChecklist $packaging, Pesanan $order, array $checklist): void
    {
        foreach ($order->itemPesanan()->pluck('id') as $itemId) {
            $packaging->itemChecklist()->updateOrCreate(
                ['item_pesanan_id' => $itemId],
                ['dicentang' => in_array($itemId, $checklist, true)],
            );
        }
    }

    /**
     * 26 updateBoxCount(boxCount).
     */
    private function updateBoxCount(Pesanan $order, int $boxCount, bool $selesai): PackagingChecklist
    {
        return $order->packagingChecklist()->updateOrCreate([], [
            'jumlah_box' => $boxCount,
            'selesai' => $selesai,
        ]);
    }

    /**
     * 28 markAsReady(): Packaging READY, pesanan siap ditugaskan.
     */
    private function markAsReady(Pesanan $order): void
    {
        if ($order->status !== StatusPesanan::Diproses) {
            return;
        }

        $order->update(['status' => StatusPesanan::SiapKirim]);

        $order->milestoneDapur()->firstOrCreate(
            ['status' => StatusMilestone::SiapKirim->value],
            ['waktu' => now()],
        );

        Notifikasi::kirim($order->buyer_id, $order->id, 'Pesanan '.$order->kode().' sudah selesai di-packing dan siap dikirim.');
    }
}
