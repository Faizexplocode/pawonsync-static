<?php

namespace App\Support;

use App\Enums\StatusPengiriman;
use App\Enums\StatusPesanan;
use App\Models\Notifikasi;
use App\Models\Pesanan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * SUC-6: Menugaskan Kurir (DeliveryService).
 *
 * Entity: Pesanan [Order], PackagingChecklist [PackagingBatch], Kurir/User [Courier], Pengiriman [Delivery],
 * Notifikasi [NotificationService].
 */
class DeliveryService
{
    private const ETA_DEFAULT_MENIT = 45;

    /**
     * 3 getAssignmentData(orderId): find, getPackagingStatus, getAvailableCouriers.
     *
     * @return array{packagingSiap: bool, couriers: array<int, array{id: int, name: string, vehicle: string, status: string}>}
     */
    public function getAssignmentData(Pesanan $order): array
    {
        return [
            'packagingSiap' => $this->isReady($order),
            'couriers' => $this->getAvailableCouriers($order),
        ];
    }

    /**
     * 15 assignCourier(orderId, courierId).
     *
     * @param  array{eta_menit?: int|null, instruksi?: string|null}  $opsi
     */
    public function assignCourier(Pesanan $order, int $courierId, array $opsi = []): User
    {
        if (! $this->isReady($order)) {
            throw ValidationException::withMessages(['kurir_id' => 'Pesanan belum siap dikirim. Selesaikan packaging dahulu.']);
        }

        $kurir = $this->validateCourier($order, $courierId);

        DB::transaction(function () use ($order, $kurir, $opsi) {
            $this->createAssignment($order, $kurir, $opsi['eta_menit'] ?? self::ETA_DEFAULT_MENIT);
            $this->notifyCourier($order, $kurir, $opsi['instruksi'] ?? null);
        });

        return $kurir;
    }

    /**
     * 16 isReady(): Packaging readiness.
     */
    private function isReady(Pesanan $order): bool
    {
        return $order->status === StatusPesanan::SiapKirim;
    }

    /**
     * 8 getAvailableCouriers(): kurir yang sedang bertugas di tanggal acara yang sama ditandai Sibuk.
     *
     * @return array<int, array{id: int, name: string, vehicle: string, status: string}>
     */
    private function getAvailableCouriers(Pesanan $order): array
    {
        return User::query()->where('role', 'kurir')->orderBy('nama')->get()
            ->map(fn (User $kurir) => [
                'id' => $kurir->id,
                'name' => $kurir->nama,
                'vehicle' => $kurir->email,
                'status' => $this->sedangBertugas($kurir, $order) ? 'Sibuk' : 'Tersedia',
            ])->all();
    }

    /**
     * 18 validateCourier(courierId); alt [Kurir tidak tersedia] -> CourierUnavailable.
     */
    private function validateCourier(Pesanan $order, int $courierId): User
    {
        $kurir = User::query()->where('role', 'kurir')->find($courierId);

        if (! $kurir) {
            throw ValidationException::withMessages(['kurir_id' => 'Kurir tidak ditemukan. Pilih kurir lain.']);
        }

        if ($this->sedangBertugas($kurir, $order)) {
            throw ValidationException::withMessages(['kurir_id' => 'Kurir '.$kurir->nama.' sedang bertugas di tanggal yang sama. Pilih kurir lain.']);
        }

        return $kurir;
    }

    /**
     * Kurir dianggap tidak tersedia bila punya tugas aktif lain untuk tanggal acara yang sama.
     */
    private function sedangBertugas(User $kurir, Pesanan $order): bool
    {
        return $kurir->pengirimanSebagaiKurir()
            ->where('pesanan_id', '!=', $order->id)
            ->whereIn('status', [StatusPengiriman::Ditugaskan->value, StatusPengiriman::Berangkat->value])
            ->whereHas('pesanan', fn ($query) => $query->whereDate('tanggal_acara', $order->tanggal_acara))
            ->exists();
    }

    /**
     * 26 createAssignment(orderId, courierId).
     */
    private function createAssignment(Pesanan $order, User $kurir, int $etaMenit): void
    {
        $order->pengiriman()->updateOrCreate([], [
            'kurir_id' => $kurir->id,
            'status' => StatusPengiriman::Ditugaskan,
            'eta_menit' => $etaMenit,
        ]);
    }

    /**
     * 28 notifyCourier(courierId, orderId).
     */
    private function notifyCourier(Pesanan $order, User $kurir, ?string $instruksi): void
    {
        Notifikasi::kirim($kurir->id, $order->id, 'Tugas baru: antar pesanan '.$order->kode().' ke '.$order->alamat_venue.'.');
        Notifikasi::kirim($order->buyer_id, $order->id, 'Kurir '.$kurir->nama.' ditugaskan untuk mengantar pesanan '.$order->kode().'.');

        if (! empty($instruksi)) {
            Notifikasi::kirim($kurir->id, $order->id, 'Instruksi seller: '.$instruksi);
        }
    }
}
