<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LastActiveAdminException extends Exception
{
    public function __construct()
    {
        parent::__construct('Admin aktif terakhir tidak dapat dihapus, diturunkan, atau dinonaktifkan.');
    }

    public function render(Request $request): JsonResponse|false
    {
        if (! $request->expectsJson() && ! $request->is('api/*')) {
            return false;
        }

        return response()->json(['message' => $this->getMessage()], 422);
    }
}
