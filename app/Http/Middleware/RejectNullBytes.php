<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class RejectNullBytes
{
    /**
     * Reject NUL bytes in query/body keys, string values, and uploaded filenames before downstream parsing or TrimStrings.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->scan($request->query->all());
        $this->scanRawQueryString((string) $request->server->get('QUERY_STRING', ''));
        $this->scan($request->isJson() ? $request->json()->all() : $request->request->all());
        $this->scan($request->allFiles());

        return $next($request);
    }

    /**
     * PHP parse_str() truncates or alters query parameter keys containing %00 before $request->query sees them.
     */
    private function scanRawQueryString(string $queryString): void
    {
        if ($queryString === '') {
            return;
        }

        foreach (explode('&', $queryString) as $pair) {
            if ($pair === '') {
                continue;
            }

            [$rawKey, $rawValue] = array_pad(explode('=', $pair, 2), 2, '');
            $key = rawurldecode($rawKey);
            $value = rawurldecode($rawValue);

            if (str_contains($key, "\0") || str_contains($value, "\0")) {
                $this->fail($key !== '' ? $key : 'input');
            }
        }
    }

    /**
     * @param  array<mixed>  $data
     */
    private function scan(array $data, string $prefix = ''): void
    {
        foreach ($data as $key => $value) {
            $keyString = (string) $key;
            $dotPath = $prefix === '' ? $keyString : "{$prefix}.{$keyString}";

            if (is_string($key) && str_contains($key, "\0")) {
                $this->fail($dotPath);
            }

            if (is_array($value)) {
                $this->scan($value, $dotPath);

                continue;
            }

            if (is_string($value) && str_contains($value, "\0")) {
                $this->fail($dotPath);
            }

            if ($value instanceof UploadedFile && str_contains($value->getClientOriginalName(), "\0")) {
                $this->fail($dotPath);
            }
        }
    }

    private function fail(string $dotPath): never
    {
        $safeKey = str_replace("\0", '', $dotPath);
        $safeKey = trim($safeKey, '.') !== '' ? trim($safeKey, '.') : 'input';

        throw ValidationException::withMessages([
            $safeKey => 'Input tidak boleh berisi karakter NUL.',
        ]);
    }
}
