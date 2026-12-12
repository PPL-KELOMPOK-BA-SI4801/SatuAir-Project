<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Models\ServiceStatusLog;
use App\Models\WaterMeter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * PBI-24: Pengelolaan pemutusan dan penyambungan kembali layanan pelanggan.
 */
class LayananController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeBendahara();

        $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,disconnected'],
        ]);

        $baseQuery = WaterMeter::query()
            ->whereHas('user', fn ($query) => $query->where('role', 'masyarakat'));

        $totalPelanggan = (clone $baseQuery)->count();
        $totalAktif = (clone $baseQuery)->where('service_status', WaterMeter::SERVICE_ACTIVE)->count();
        $totalTerputus = (clone $baseQuery)->where('service_status', WaterMeter::SERVICE_DISCONNECTED)->count();

        $query = (clone $baseQuery)->with(['user', 'area']);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('meter_number', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($user) use ($search) {
                        $user->where('name', 'like', "%{$search}%")
                            ->orWhere('customer_id', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $query->where('service_status', $request->input('status'));
        }

        $meters = $query->orderBy('meter_number')->paginate(15)->withQueryString();
        $isFiltered = $request->filled('search') || $request->filled('status');

        return view('bendahara.layanan.index', compact(
            'meters', 'totalPelanggan', 'totalAktif', 'totalTerputus', 'isFiltered'
        ));
    }

    public function update(Request $request, int $meterId)
    {
        $this->authorizeBendahara();

        $validated = $request->validate([
            'action' => ['required', 'in:disconnect,reconnect'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'action.required' => 'Tindakan wajib dipilih.',
            'action.in' => 'Tindakan tidak valid.',
            'note.max' => 'Keterangan maksimal 255 karakter.',
        ]);

        $meter = WaterMeter::query()
            ->with('user')
            ->whereHas('user', fn ($query) => $query->where('role', 'masyarakat'))
            ->find($meterId);

        // E-01: pelanggan tidak ditemukan
        if (!$meter) {
            return redirect()->route('bendahara.layanan.index')
                ->with('error', 'Data pelanggan tidak ditemukan.');
        }

        $action = $validated['action'];
        $fromStatus = $action === 'disconnect' ? WaterMeter::SERVICE_ACTIVE : WaterMeter::SERVICE_DISCONNECTED;
        $toStatus = $action === 'disconnect' ? WaterMeter::SERVICE_DISCONNECTED : WaterMeter::SERVICE_ACTIVE;
        $nama = $meter->user->name;

        // E-02 / E-03: tindakan tidak sesuai status saat ini
        if ($meter->service_status !== $fromStatus) {
            return back()->with('warning', $this->invalidActionMessage($action, $nama));
        }

        try {
            $result = DB::transaction(function () use ($meter, $action, $fromStatus, $toStatus, $validated) {
                // Kunci baris supaya dua klik bersamaan tidak mengubah status dua kali
                $locked = WaterMeter::query()->lockForUpdate()->findOrFail($meter->id);
                if ($locked->service_status !== $fromStatus) {
                    return false;
                }

                $locked->update([
                    'service_status' => $toStatus,
                    'service_status_changed_at' => now(),
                    'service_status_note' => $validated['note'] ?? null,
                ]);

                ServiceStatusLog::create([
                    'water_meter_id' => $locked->id,
                    'action' => $action,
                    'from_status' => $fromStatus,
                    'to_status' => $toStatus,
                    'note' => $validated['note'] ?? null,
                    'changed_by' => Auth::id(),
                ]);

                return true;
            });
        } catch (Throwable $e) {
            // E-05: gagal menyimpan, transaksi di-rollback sehingga status tetap seperti sebelumnya
            report($e);

            return back()->with('error', 'Perubahan status layanan belum berhasil dilakukan. Silakan coba lagi.');
        }

        if ($result === false) {
            return back()->with('warning', $this->invalidActionMessage($action, $nama));
        }

        $message = $action === 'disconnect'
            ? "Layanan air {$nama} berhasil diputus."
            : "Layanan air {$nama} berhasil disambungkan kembali.";

        return back()->with('success', $message);
    }

    private function invalidActionMessage(string $action, string $nama): string
    {
        return $action === 'disconnect'
            ? "Layanan pelanggan {$nama} sudah dalam status terputus."
            : "Layanan pelanggan {$nama} masih aktif, tidak perlu disambungkan kembali.";
    }

    private function authorizeBendahara(): void
    {
        abort_unless(Auth::user()?->role === 'bendahara', 403, 'Akses ditolak.');
    }
}
