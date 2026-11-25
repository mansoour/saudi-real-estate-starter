<?php

namespace App\Http\Requests\Api;

use App\Models\Task;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Adding a task, renaming one, or ticking it done.
 */
class TaskRequest extends FormRequest
{
    public function authorize(): Response|bool
    {
        $task = $this->route('task');

        return $task instanceof Task ? Gate::inspect('update', $task) : true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->isMethod('post')
            ? ['title' => ['required', 'string', 'max:200']]
            : ['title' => ['sometimes', 'string', 'max:200'], 'done' => ['sometimes', 'boolean']];
    }
}
