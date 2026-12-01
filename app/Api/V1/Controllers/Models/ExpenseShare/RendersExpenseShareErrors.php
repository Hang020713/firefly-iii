<?php

declare(strict_types=1);

namespace FireflyIII\Api\V1\Controllers\Models\ExpenseShare;

use FireflyIII\Exceptions\ExpenseShareException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

trait RendersExpenseShareErrors
{
    protected function renderExpenseShareError(ExpenseShareException $exception): JsonResponse
    {
        $status = in_array($exception->status, [403, 404, 409, 422], true) ? $exception->status : 422;
        if (422 === $status) {
            throw ValidationException::withMessages(['expense_share' => $exception->getMessage()]);
        }

        return response()->json(['message' => $exception->getMessage()], $status)->header('Content-Type', 'application/vnd.api+json');
    }
}
