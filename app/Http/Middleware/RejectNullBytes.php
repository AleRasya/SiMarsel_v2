<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class RejectNullBytes
{
    /**
     * PHP date parsing throws on NUL bytes, which turns a bad filter into a 500 instead of a validation error.
     */
    public function handle(Request $request, Closure $next): Response
    {
        foreach (Arr::dot($request->all()) as $key => $value) {
            if (is_string($value) && str_contains($value, "\0")) {
                throw ValidationException::withMessages([$key => 'Input tidak boleh berisi karakter NUL.']);
            }
        }

        return $next($request);
    }
}
