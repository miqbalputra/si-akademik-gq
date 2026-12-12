<?php

namespace App\Http\Middleware;

use App\Services\GradeInputAccess;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class RequireOpenGradeInput
{
    public function __construct(private readonly GradeInputAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        try {
            return DB::transaction(function () use ($request, $next): Response {
                $this->access->ensureOpenForWrite();
                $response = $next($request);

                // The routing pipeline can return a rendered exception, including a validation redirect.
                if (isset($response->exception) || $response->getStatusCode() >= 400) {
                    throw new HttpResponseException($response);
                }

                return $response;
            });
        } catch (HttpResponseException $exception) {
            return $exception->getResponse();
        }
    }
}
