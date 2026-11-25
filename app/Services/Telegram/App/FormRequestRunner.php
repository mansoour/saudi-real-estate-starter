<?php

namespace App\Services\Telegram\App;

use App\Models\User;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\MessageBag;
use Illuminate\Validation\ValidationException;

/**
 * Checks what was typed in the chat with the very Form Request the app uses (its rules,
 * date handling, ownership check and messages), so an answer accepted in Telegram is one
 * the app accepts too.
 */
class FormRequestRunner
{
    /**
     * The validated data, or a ValidationException with the app's messages.
     *
     * @param  class-string<FormRequest>  $class
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $route  route parameters, e.g. the entry being edited
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(string $class, string $method, array $data, User $user, array $route = [], array $files = []): array
    {
        $request = $this->request($class, $method, $data, $user, $route, $files);
        $this->as($user, fn () => $request->validateResolved());

        return $request->validated();
    }

    /**
     * The messages for one answer only (the other questions may not be answered yet).
     *
     * @param  class-string<FormRequest>  $class
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $route
     */
    public function errorFor(string $class, string $method, array $data, User $user, string $key, array $route = []): ?string
    {
        $request = $this->request($class, $method, $data, $user, $route);
        $errors = new MessageBag;

        try {
            $this->as($user, fn () => $request->validateResolved());
        } catch (ValidationException $exception) {
            $errors = $exception->validator->errors();
        }

        foreach ($errors->messages() as $field => $messages) {
            if ($field === $key || str_starts_with($field, $key.'.')) {
                return $messages[0];
            }
        }

        return null;
    }

    /**
     * @param  class-string<FormRequest>  $class
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $route
     * @param  array<string, mixed>  $files
     */
    private function request(string $class, string $method, array $data, User $user, array $route, array $files = []): FormRequest
    {
        /** @var FormRequest $request */
        $request = $class::create('/telegram', $method, $data, [], $files);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->setUserResolver(fn () => $user);

        $bound = (new Route($method, '/telegram', []))->bind($request);
        foreach ($route as $name => $value) {
            $bound->setParameter($name, $value);
        }
        $request->setRouteResolver(fn () => $bound);

        return $request;
    }

    /**
     * Runs the check as the linked member (the request's ownership check asks who is signed in;
     * nobody is, on Telegram's webhook), and signs out again after.
     */
    private function as(User $user, callable $check): void
    {
        $previous = Auth::user();
        Auth::setUser($user);
        try {
            $check();
        } finally {
            $previous ? Auth::setUser($previous) : Auth::forgetUser();
        }
    }

    /** The first message of a failed check. */
    public static function firstMessage(ValidationException|Validator $failed): string
    {
        $errors = $failed instanceof ValidationException ? $failed->validator->errors() : $failed->errors();

        return (string) $errors->first();
    }
}
