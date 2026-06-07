<?php

namespace App\Http\Controllers;

use App\Services\KHQRService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class BakongPaymentController extends Controller
{
    public function create(Request $request, KHQRService $khqr): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'currency' => ['required', 'in:USD,KHR'],
        ]);

        try {
            return response()->json($khqr->createPayment(
                (float) $validated['amount'],
                $validated['currency'],
            ));
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => app()->isLocal()
                    ? $exception->getMessage()
                    : 'Could not create the Bakong payment.',
            ], 500);
        }
    }

    public function status(Request $request, KHQRService $khqr): JsonResponse
    {
        $validated = $request->validate([
            'md5' => ['required', 'string', 'size:32', 'regex:/^[a-f0-9]+$/i'],
        ]);

        try {
            return response()->json($khqr->checkPayment($validated['md5']));
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => app()->isLocal()
                    ? $exception->getMessage()
                    : 'Could not verify the Bakong payment.',
            ], 500);
        }
    }
}
