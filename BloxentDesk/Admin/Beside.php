<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Admin;

use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Paymenter\Extensions\Others\BloxentDesk\Models\Label;
use Paymenter\Extensions\Others\BloxentDesk\Models\Matter;
use Paymenter\Extensions\Others\BloxentDesk\Models\Note;
use Paymenter\Extensions\Others\BloxentDesk\Models\Task;

/** On the page of a customer, a ticket or a service: labels, notes, what is to do, and open cases. */
class Beside extends Component
{
    #[Locked]
    public string $kind = 'user';

    #[Locked]
    public int $id = 0;

    public ?string $adds = null;

    public string $text = '';

    public bool $pinned = false;

    public string $title = '';

    public string $due = '';

    public string $again = '';

    public bool $all = false;

    public static function may(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxdesk.notes');
    }

    private function user(): ?User
    {
        return match ($this->kind) {
            'ticket' => Ticket::find($this->id)?->user, 'service' => Service::find($this->id)?->user, default => User::find($this->id),
        };
    }

    private function service(): ?int
    {
        return $this->kind === 'service' ? $this->id : ($this->kind === 'ticket' ? Ticket::find($this->id)?->service_id : null);
    }

    public function boot(): void
    {
        abort_unless(self::may(), 403);
    }

    public function add(string $what): void
    {
        $this->resetErrorBag();
        $this->adds = $this->adds === $what || ! in_array($what, ['note', 'task', 'label'], true) ? null : $what;
        $this->due = $this->due ?: today()->addDay()->toDateString();
    }

    public function note(): void
    {
        $this->validate(['text' => 'required|string|max:4000']);
        ($user = $this->user()) && Note::create(['user_id' => $user->id, 'service_id' => $this->service(), 'staff_id' => auth()->id(), 'text' => trim($this->text), 'is_pinned' => $this->pinned]);
        $this->reset('text', 'pinned', 'adds');
    }

    public function pin(int $id): void
    {
        $note = Note::where('user_id', $this->user()?->id)->find($id);
        $note?->update(['is_pinned' => ! $note->is_pinned]);
    }

    public function dropNote(int $id): void
    {
        Note::where('user_id', $this->user()?->id)->where('id', $id)->delete();
    }

    public function task(): void
    {
        $this->validate(['title' => 'required|string|max:200', 'due' => 'nullable|date', 'again' => 'nullable|in:'.implode(',', array_keys(Task::AGAIN))]);
        ($user = $this->user()) && Task::create(['title' => trim($this->title), 'user_id' => $user->id, 'service_id' => $this->service(), 'staff_id' => auth()->id(), 'maker_id' => auth()->id(), 'due_on' => $this->due ?: null, 'again' => $this->due ? ($this->again ?: null) : null]);
        $this->reset('title', 'due', 'again', 'adds');
    }

    public function done(int $id): void
    {
        Task::where('user_id', $this->user()?->id)->find($id)?->done();
    }

    public function label(int $id): void
    {
        $user = $this->user();
        $label = Label::find($id);
        if (! $user || ! $label || $label->byItself()) {
            return;
        }
        $row = ['label_id' => $label->id, 'user_id' => $user->id];
        DB::table('ext_bloxent_desk_label_user')->where($row)->delete() || DB::table('ext_bloxent_desk_label_user')->insert($row);
    }

    public function render()
    {
        $user = $this->user();
        if (! $user) {
            return '<div></div>';
        }
        $notes = Note::with(['staff', 'service.product'])->where('user_id', $user->id)->orderByDesc('is_pinned')->latest('id')->get();
        $labels = Label::of($user);

        return view('bxdesk::beside', [
            'user' => $user, 'labels' => $labels, 'rest' => Label::orderBy('name')->get()->reject->byItself(), 'notes' => $this->all ? $notes : $notes->take(3), 'more' => $notes->count() - 3,
            'tasks' => Task::with('staff')->whereNull('done_at')->where('user_id', $user->id)->orderByRaw('due_on is null')->orderBy('due_on')->limit(10)->get(),
            'cases' => auth()->user()->hasPermission('admin.bxdesk.view') ? Matter::with('topic')->where(fn ($q) => $q->where('customer_id', $user->id)->orWhere('user_id', $user->id))->where(fn ($q) => $q->where('state', '!=', 'closed')->orWhere(fn ($q) => $q->whereNotNull('paused_at')->whereNull('released_at')))->latest('id')->get() : collect(),
        ]);
    }
}
