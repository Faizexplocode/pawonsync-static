<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Support\PackagingService;
use App\Support\PawonSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SUC-5: Memeriksa Packaging Checklist.
 *
 * Boundary: PackagingChecklistPage (seller.packaging).
 */
class PackagingController extends Controller
{
    public function __construct(private PackagingService $packagingService) {}

    /**
     * 2 showChecklist(orderId).
     */
    public function showChecklist(Request $request, Pesanan $pesanan): View
    {
        $this->pastikanMilik($request, $pesanan);

        $data = $this->packagingService->getPackagingData($pesanan);

        return view('seller.packaging', [
            'order' => PawonSync::pesananDetail($pesanan),
            'pesanan' => $pesanan,
            'packaging' => $data['packaging'],
            'checklist' => $data['items'],
            'persen' => $data['persen'],
        ]);
    }

    /**
     * 16 savePackaging(orderId, checklist, boxCount).
     */
    public function savePackaging(Request $request, Pesanan $pesanan): RedirectResponse
    {
        $this->pastikanMilik($request, $pesanan);

        $total = $this->packagingService->getRequiredQuantities($pesanan);

        $data = $request->validate([
            'jumlah_box' => ['required', 'integer', 'min:0', 'max:'.$total],
            'selesai' => ['nullable', 'boolean'],
            'checklist' => ['nullable', 'array'],
            'checklist.*' => ['integer'],
        ]);

        $boxCount = (int) $data['jumlah_box'];
        $selesai = $request->boolean('selesai');
        $checklist = array_map('intval', $data['checklist'] ?? []);

        $this->packagingService->updatePackaging($pesanan, $checklist, $boxCount, $selesai);

        if (! $selesai) {
            return redirect()->route('seller.packaging', $pesanan)
                ->with('status', 'Progres packaging disimpan: '.$boxCount.' dari '.$total.' box.');
        }

        return redirect()->route('seller.kurir', $pesanan)
            ->with('status', 'Packaging siap. Pesanan bisa ditugaskan ke kurir.');
    }

    private function pastikanMilik(Request $request, Pesanan $pesanan): void
    {
        abort_unless($pesanan->seller_id === $request->user()->id, 403);
    }
}
