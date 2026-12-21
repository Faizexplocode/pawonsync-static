<?php

namespace App\Http\Controllers\Seller;

use App\Enums\StatusMilestone;
use App\Http\Controllers\Controller;
use App\Models\Pesanan;
use App\Support\PawonSync;
use App\Support\ProductionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * SUC-4: Memperbarui Milestone Dapur.
 *
 * Boundary: ProductionProgressPage (seller.milestone).
 */
class ProductionController extends Controller
{
    public function __construct(private ProductionService $productionService) {}

    /**
     * 2 getProductionProgress(orderId).
     */
    public function getProductionProgress(Request $request, Pesanan $pesanan): View
    {
        $this->pastikanMilik($request, $pesanan);

        return view('seller.milestone', [
            'order' => PawonSync::pesananDetail($pesanan),
            'pesanan' => $pesanan,
            'milestones' => $this->productionService->getProgress($pesanan),
            'progress' => $pesanan->status->progress(),
        ]);
    }

    /**
     * 12 updateMilestone(orderId, status, photo).
     */
    public function updateMilestone(Request $request, Pesanan $pesanan): RedirectResponse
    {
        $this->pastikanMilik($request, $pesanan);

        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', StatusMilestone::values())],
            'catatan' => ['nullable', 'string', 'max:500'],
            'foto' => ['nullable', 'image', 'max:4096'],
        ]);

        $status = StatusMilestone::from($data['status']);

        $this->productionService->updateMilestone($pesanan, $status, $request->file('foto'), $data['catatan'] ?? null);

        return redirect()->route('seller.milestone', $pesanan)
            ->with('status', 'Milestone '.$status->label().' tersimpan.');
    }

    private function pastikanMilik(Request $request, Pesanan $pesanan): void
    {
        abort_unless($pesanan->seller_id === $request->user()->id, 403);
    }
}
