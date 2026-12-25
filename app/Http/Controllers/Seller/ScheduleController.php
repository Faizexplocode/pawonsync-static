<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Support\ScheduleService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * SUC-7: Melihat Kalender & Jadwal Dapur.
 *
 * Boundary: KitchenCalendarPage (seller.kalender).
 */
class ScheduleController extends Controller
{
    public function __construct(private ScheduleService $scheduleService) {}

    /**
     * 2 getCalendar(month, year); 18 getDailySchedule(date) bila ?tanggal= diisi.
     */
    public function getCalendar(Request $request): View
    {
        $bulan = (string) $request->query('bulan', now()->format('Y-m'));
        if (! preg_match('/^\d{4}-\d{2}$/', $bulan)) {
            $bulan = now()->format('Y-m');
        }

        $awal = Carbon::createFromFormat('Y-m-d', $bulan.'-01')->startOfMonth();

        return view('seller.kalender', [
            ...$this->scheduleService->getKitchenSchedule($request->user(), $awal),
            'harian' => $this->getDailySchedule($request),
        ]);
    }

    /**
     * 18 getDailySchedule(date); opt [Tidak ada pesanan pada tanggal terpilih].
     *
     * @return array<string, mixed>|null
     */
    private function getDailySchedule(Request $request): ?array
    {
        $tanggal = (string) $request->query('tanggal', '');

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
            return null;
        }

        return $this->scheduleService->getDailyDetails($request->user(), Carbon::parse($tanggal));
    }
}
