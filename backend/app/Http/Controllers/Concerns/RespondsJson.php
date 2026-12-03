<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\JsonResponse;

/**
 * Envelope tunggal untuk semua respons API:
 *   { "data": ..., "meta": ..., "errors": ... }
 * Sukses: data terisi, meta terisi bila paginasi/list, errors null.
 * Gagal: data null, errors terisi (field: [pesan] atau {message}).
 */
trait RespondsJson
{
    protected function ok(mixed $data, ?array $meta = null): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => $meta,
            'errors' => null,
        ]);
    }

    protected function paginated(iterable $items, \Illuminate\Contracts\Pagination\Paginator $paginator, ?array $extraMeta = null): JsonResponse
    {
        $meta = [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];

        return $this->ok($items, array_merge($meta, $extraMeta ?? []));
    }

    protected function fail(string $message, int $status = 400, ?array $errors = null): JsonResponse
    {
        return response()->json([
            'data' => null,
            'meta' => null,
            'errors' => $errors ?? ['message' => $message],
        ], $status);
    }

    protected function fieldErrors(array $errors, int $status = 422): JsonResponse
    {
        return response()->json([
            'data' => null,
            'meta' => null,
            'errors' => $errors,
        ], $status);
    }
}
