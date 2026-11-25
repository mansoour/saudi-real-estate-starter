<?php

namespace App\Services\Telegram\App\Sections;

use App\Billing\FeatureUsage;
use App\Models\Task;
use App\Services\Telegram\App\FormField;
use App\Services\Telegram\App\FormStart;
use App\Services\Telegram\App\Screen;
use App\Services\Telegram\App\Section;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * The member's tasks in the chat (the starter's example feature): the list, ticking one done
 * or open again, adding one within the plan's allowance, and removing one. The same rules as
 * the app's TaskController.
 */
class TasksSection extends Section
{
    /** Tasks shown at a time, open ones first. */
    private const SHOWN = 15;

    public function __construct(private readonly FeatureUsage $usage) {}

    public function key(): string
    {
        return 'tsk';
    }

    public function feature(): ?string
    {
        return 'tasks';
    }

    public function title(string $form): string
    {
        return __('app.tasks.add');
    }

    public function show(string $action, string $argument): Screen|FormStart
    {
        return match ($action) {
            'add' => $this->usage->canUse($this->user, 'tasks') ? new FormStart('task') : $this->tasks(full: true),
            't' => $this->toggle((int) $argument),
            'd' => $this->delete((int) $argument),
            default => $this->tasks(),
        };
    }

    private function tasks(bool $full = false): Screen
    {
        $tasks = Task::query()->where('user_id', $this->user->id)->orderByRaw('completed_at is not null')->orderBy('id')->limit(self::SHOWN)->get();
        $lines = [e(__('app.tasks.intro')), ''];
        if ($full) {
            $lines[] = e(__('app.tasks.limit_reached'));
            $lines[] = '';
        }
        $buttons = [];
        foreach ($tasks as $task) {
            $lines[] = $this->mark($task->completed_at !== null).' '.e($task->title);
            $buttons[] = [
                $this->button($this->mark($task->completed_at === null).' '.Str::limit($task->title, 30), 't', $task->id),
                $this->button(__('app.tasks.delete'), 'd', $task->id),
            ];
        }
        if ($tasks->isEmpty()) {
            $lines[] = e(__('app.tasks.empty'));
        }
        $limit = $this->usage->limit($this->user, 'tasks');
        if ($limit !== null) {
            $lines[] = '';
            $lines[] = '<i>'.e(__('app.tasks.allowance', ['used' => $this->usage->used($this->user, 'tasks'), 'limit' => $limit])).'</i>';
        }

        return $this->screen(__('app.tasks.title'), $lines, [
            [$this->button(__('app.tasks.add'), 'add')],
            ...$buttons,
            $this->onWebsite('tasks'),
            $this->nav(),
        ]);
    }

    private function toggle(int $id): Screen
    {
        $task = Task::query()->where('user_id', $this->user->id)->findOrFail($id);
        $task->update(['completed_at' => $task->completed_at ? null : now()]);

        return $this->tasks();
    }

    private function delete(int $id): Screen
    {
        Task::query()->where('user_id', $this->user->id)->whereKey($id)->delete();

        return $this->tasks();
    }

    public function fields(string $form, ?int $ref, array $values): array
    {
        return ['title' => new FormField('title', __('app.tasks.title_label'), optional: false)];
    }

    public function check(string $form, ?int $ref, array $values, string $key): ?string
    {
        $validator = Validator::make(['title' => $values['title'] ?? null], ['title' => ['required', 'string', 'max:200']], [], ['title' => __('app.tasks.title_label')]);

        return $validator->fails() ? $validator->errors()->first('title') : null;
    }

    public function store(string $form, ?int $ref, array $data, ?string $key): ?int
    {
        if ($key === null && filled($data['title'] ?? null) && $this->usage->canUse($this->user, 'tasks')) {
            Task::query()->create(['user_id' => $this->user->id, 'title' => trim((string) $data['title'])]);
        }

        return null;
    }

    public function finished(string $form, ?int $ref): Screen
    {
        return $this->tasks();
    }
}
