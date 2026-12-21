<?php

namespace App\Support;

use App\Enums\StatusMilestone;
use App\Enums\StatusPesanan;
use App\Models\MilestoneDapur;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SUC-4: Memperbarui Milestone Dapur (ProductionService).
 *
 * Entity: Order (Pesanan), ProductionMilestone (MilestoneDapur), FileStorage (SupabaseStorage),
 * NotificationService (Notifikasi).
 */
class ProductionService
{
    /**
     * 3 getProgress(orderId): find(orderId) + getMilestones(orderId).
     *
     * @return array<int, array{status: StatusMilestone, title: string, desc: string, time: string, done: bool, foto: ?string}>
     */
    public function getProgress(Pesanan $order): array
    {
        $sudah = $this->getMilestones($order);

        return collect(StatusMilestone::cases())->map(fn (StatusMilestone $status) => [
            'status' => $status,
            'title' => $status->label(),
            'desc' => match ($status) {
                StatusMilestone::Dikonfirmasi => 'Pesanan diterima dan masuk jadwal dapur',
                StatusMilestone::Belanja => 'Belanja bahan selesai dan dicek kualitasnya',
                StatusMilestone::Memasak => 'Dapur mulai memasak pesanan',
                StatusMilestone::Packing => 'Packing selesai dan box berlabel',
                StatusMilestone::SiapKirim => 'Pesanan menunggu diambil kurir',
            },
            'time' => $sudah->get($status->value)?->waktu?->locale('id')->translatedFormat('j M, H.i') ?? 'Belum',
            'done' => $sudah->has($status->value),
            'foto' => $sudah->get($status->value)?->foto_url,
        ])->all();
    }

    /**
     * 13 updateMilestone(orderId, status, photo).
     */
    public function updateMilestone(Pesanan $order, StatusMilestone $status, ?UploadedFile $photo, ?string $catatan = null): void
    {
        $this->validateProductionTransition($order, $status);

        DB::transaction(function () use ($order, $status, $photo, $catatan) {
            $photoUrl = $photo ? SupabaseStorage::upload($photo, 'milestone') : null;

            $this->createMilestone($order, $status, $photoUrl);
            $this->updateProductionStatus($order, $status);
            $this->notifyBuyer($order, $status, $catatan);
        });
    }

    /**
     * 14 validateProductionTransition(status); alt [Transisi tidak valid] -> ValidationError.
     */
    public function validateProductionTransition(Pesanan $order, StatusMilestone $status): void
    {
        if ($order->status === StatusPesanan::Dibatalkan) {
            throw ValidationException::withMessages(['status' => 'Pesanan sudah dibatalkan.']);
        }

        $sudah = $order->milestoneDapur()->pluck('status')->map(fn ($item) => $item->value)->all();

        if (in_array($status->value, $sudah, true)) {
            return;
        }

        $berikutnya = collect(StatusMilestone::cases())
            ->first(fn (StatusMilestone $tahap) => ! in_array($tahap->value, $sudah, true));

        if ($berikutnya !== null && $status !== $berikutnya) {
            throw ValidationException::withMessages([
                'status' => 'Milestone harus berurutan. Berikutnya: '.$berikutnya->label().'.',
            ]);
        }
    }

    /**
     * @return Collection<string, MilestoneDapur>
     */
    private function getMilestones(Pesanan $order)
    {
        return $order->milestoneDapur()->get()->keyBy(fn (MilestoneDapur $item) => $item->status->value);
    }

    /**
     * 20 createMilestone(orderId, status, photoUrl).
     */
    private function createMilestone(Pesanan $order, StatusMilestone $status, ?string $photoUrl): void
    {
        $order->milestoneDapur()->updateOrCreate(
            ['status' => $status->value],
            ['waktu' => now(), ...($photoUrl ? ['foto_url' => $photoUrl] : [])],
        );
    }

    /**
     * 22 updateProductionStatus(status).
     */
    private function updateProductionStatus(Pesanan $order, StatusMilestone $status): void
    {
        $statusBaru = match ($status) {
            StatusMilestone::Dikonfirmasi => StatusPesanan::Dikonfirmasi,
            StatusMilestone::SiapKirim => StatusPesanan::SiapKirim,
            default => StatusPesanan::Diproses,
        };

        if ($order->status === $statusBaru || $order->status->canTransitionTo($statusBaru)) {
            $order->update(['status' => $statusBaru]);
        }
    }

    /**
     * 24 notifyBuyer(orderId, status).
     */
    private function notifyBuyer(Pesanan $order, StatusMilestone $status, ?string $catatan): void
    {
        $pesan = 'Update dapur untuk pesanan '.$order->kode().': '.$status->label().'.';

        if (! empty($catatan)) {
            $pesan .= ' Catatan: '.$catatan;
        }

        Notifikasi::kirim($order->buyer_id, $order->id, $pesan);
    }
}
