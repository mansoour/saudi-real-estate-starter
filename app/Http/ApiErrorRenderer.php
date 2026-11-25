<?php

namespace App\Http;

use App\Exceptions\ApiException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every /api/* failure as:
 *
 *   {"error": {"code": "not_found", "message": "<localized>", "params": {}, "fields": {...}}}
 *
 * `code` is stable and is what clients branch on; `message` is a convenience in the
 * request's language. Validation failures list per-field rule codes.
 */
class ApiErrorRenderer
{
    private const HTTP_CODES = [
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        419 => 'session_expired',
        429 => 'rate_limited',
    ];

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        return match (true) {
            $e instanceof ApiException => $this->respond($e->errorCode, $e->getStatusCode(), $e->params, headers: $e->getHeaders()),
            $e instanceof AuthenticationException => $this->respond('unauthenticated', 401),
            $e instanceof ValidationException => $this->validation($e),
            $e instanceof HttpExceptionInterface => $this->respond(
                self::HTTP_CODES[$e->getStatusCode()] ?? ($e->getStatusCode() >= 500 ? 'server_error' : 'request_failed'),
                $e->getStatusCode(),
                headers: $e->getHeaders(),
            ),
            default => $this->respond('server_error', 500, debug: config('app.debug') ? $e->getMessage() : null),
        };
    }

    private function validation(ValidationException $e): JsonResponse
    {
        $messages = $e->validator->errors();
        $fields = [];

        foreach ($e->validator->failed() as $field => $rules) {
            $fieldMessages = $messages->get($field);
            $index = 0;

            foreach ($rules as $rule => $parameters) {
                $fields[$field][] = [
                    'code' => Str::snake(class_basename($rule)),
                    'params' => array_values(array_filter($parameters, 'is_scalar')),
                    'message' => $fieldMessages[$index++] ?? null,
                ];
            }
        }

        // Errors added by after-validation hooks have no failed rule; report them generically.
        foreach ($messages->messages() as $field => $fieldMessages) {
            foreach (array_slice($fieldMessages, count($fields[$field] ?? [])) as $message) {
                $fields[$field][] = ['code' => 'invalid', 'params' => [], 'message' => $message];
            }
        }

        return $this->respond('validation_failed', $e->status, fields: $fields);
    }

    /**
     * @param  array<string, scalar>  $params
     * @param  array<string, list<array<string, mixed>>>  $fields
     * @param  array<string, string>  $headers
     */
    private function respond(string $code, int $status, array $params = [], array $fields = [], array $headers = [], ?string $debug = null): JsonResponse
    {
        $error = [
            'code' => $code,
            'message' => __("errors.{$code}", $params),
            'params' => (object) $params,
        ];

        if ($fields !== []) {
            $error['fields'] = $fields;
        }

        if ($debug !== null) {
            $error['debug'] = $debug;
        }

        return new JsonResponse(['error' => $error], $status, $headers);
    }
}
