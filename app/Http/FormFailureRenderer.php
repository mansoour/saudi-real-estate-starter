<?php

namespace App\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * A form on the website that fails unexpectedly does not end on an error page: the visitor
 * goes back to the form with what they typed and an alert (with a reference to quote), and
 * the failure is logged as usual. A page that fails while showing a form's previous input
 * again is shown once more without it. Validation, sign-in, permission and "not found"
 * answers keep their own handling; the API has its own (ApiErrorRenderer).
 */
class FormFailureRenderer
{
    public const FLASH_KEY = 'form_failure';

    /** Never sent back into a form. */
    private const NOT_KEPT = ['password', 'password_confirmation', 'current_password', '_token', '_method'];

    public function __invoke(Throwable $e, Request $request): ?RedirectResponse
    {
        if ($request->is('api/*') || $request->expectsJson() || ! $request->hasSession() || $this->handledElsewhere($e)) {
            return null;
        }

        $session = $request->session();

        if (! $request->isMethodSafe()) {
            return redirect()->to($this->backTo($request))
                ->withInput($request->except(self::NOT_KEPT))
                ->with(self::FLASH_KEY, $this->failure($e, $request));
        }

        // The page broke while filling a form with the previous input: show it again without that input, once.
        if ($session->has('_old_input') && ! $session->get('form_failure_retried')) {
            $session->forget('_old_input');
            $session->flash('form_failure_retried', true);

            return redirect()->to($request->fullUrl())->with(self::FLASH_KEY, $this->failure($e, $request));
        }

        return null;
    }

    private function handledElsewhere(Throwable $e): bool
    {
        return $e instanceof ValidationException
            || $e instanceof AuthenticationException
            || $e instanceof AuthorizationException
            || $e instanceof TokenMismatchException
            || $e instanceof ModelNotFoundException
            || $e instanceof HttpExceptionInterface;
    }

    /**
     * @return array{reference: string, detail: string|null}
     */
    private function failure(Throwable $e, Request $request): array
    {
        $reference = Str::upper(Str::random(8));
        Log::warning('Form failure shown to the visitor.', ['reference' => $reference, 'url' => $request->fullUrl(), 'exception' => $e::class, 'message' => $e->getMessage()]);

        return ['reference' => $reference, 'detail' => config('app.debug') ? class_basename($e).': '.Str::limit($e->getMessage(), 300) : null];
    }

    /** The page the form was on (same site only), else the home page. */
    private function backTo(Request $request): string
    {
        $previous = url()->previous(url('/'));
        $previous = Str::startsWith($previous, ['http://', 'https://']) ? $previous : url($previous);

        return parse_url($previous, PHP_URL_HOST) === $request->getHost() && $previous !== $request->fullUrl() ? $previous : url('/');
    }
}
