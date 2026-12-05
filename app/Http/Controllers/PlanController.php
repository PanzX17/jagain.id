<?php

namespace App\Http\Controllers;

use App\Models\ApiClient;
use Illuminate\Http\Request;

/**
 * Langganan SIMULASI: tidak ada pembayaran, data kartu, atau rekening yang diminta.
 */
class PlanController extends Controller
{
    public function index(Request $request)
    {
        if ($request->user()->isAdmin()) {
            return redirect()->route('dashboard');
        }

        return view('auth.plans', ['plans' => config('waf.plans'), 'current' => $request->user()->needsPlan() ? null : $request->user()->plan]);
    }

    public function checkout(Request $request, string $plan)
    {
        $info = config('waf.plans.' . $plan);
        abort_unless($info, 404);
        if ($request->user()->isAdmin() || $info['price'] === 0) {
            return redirect()->route('plans');
        }

        return view('auth.checkout', ['key' => $plan, 'plan' => $info]);
    }

    public function choose(Request $request, string $plan)
    {
        $info = config('waf.plans.' . $plan);
        abort_unless($info, 404);
        $note = '';
        if (!$request->user()->isAdmin()) {
            $request->user()->forceFill(['plan' => $plan, 'plan_chosen_at' => now()])->save();
            // Batas website langsung berlaku: yang melebihi paket baru dimatikan, yang terkunci dipulihkan saat naik paket.
            $r = ApiClient::enforcePlan($request->user()->fresh());
            if ($r['disabled'] > 0) {
                $note = " {$r['disabled']} website dinonaktifkan karena melebihi batas {$info['sites']} website.";
            } elseif ($r['restored'] > 0) {
                $note = " {$r['restored']} website aktif kembali.";
            }
        }

        return redirect()->route('dashboard')->with('status', "Paket {$info['label']} aktif (simulasi, tidak ada tagihan).{$note}");
    }
}
