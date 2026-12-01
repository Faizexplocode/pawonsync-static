<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class StorageException extends RuntimeException
{
    public function render(Request $request): RedirectResponse|JsonResponse
    {
        $message = $this->getMessage();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'errors' => ['foto' => [$message]],
            ], 422);
        }

        return back()->withErrors(['foto' => $message]);
    }
}
