<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Tours\TourRegistry;
use Illuminate\Http\Request;

/** Called by the tour engine when a tour is finished or skipped. */
class TourStateController extends Controller
{
    public function __invoke(Request $request, string $tour)
    {
        abort_unless(in_array($tour, TourRegistry::KEYS, true), 404);

        $data = $request->validate(['status' => ['required', 'in:completed,dismissed']]);
        $request->user()->markTour($tour, $data['status']);

        return response()->json(['ok' => true]);
    }
}
