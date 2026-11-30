<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An account referenced by Create Konten data cannot be deleted while ON DELETE RESTRICT protects those records.
 * Such an account is deactivated instead.
 */
class AccountHasCreateKontenReferencesException extends Exception
{
    public function __construct()
    {
        parent::__construct('Akun ini masih direferensikan oleh data Create Konten dan tidak dapat dihapus. Nonaktifkan akun ini sebagai gantinya.');
    }

    public function render(Request $request): JsonResponse|false
    {
        if (! $request->expectsJson() && ! $request->is('api/*')) {
            return false;
        }

        return response()->json(['message' => $this->getMessage()], 422);
    }
}
