<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Admin\Pages;

use App\Models\Service;
use App\Models\User;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\BloxentDesk\Cases;
use Paymenter\Extensions\Others\BloxentDesk\Models\Label;
use Paymenter\Extensions\Others\BloxentDesk\Models\Matter;

/** The page of the team: what came in, the case, and what one has to know about it. */
class Board extends Page
{
    use WithFileUploads;

    protected string $view = 'bxdesk::board';

    protected static string|\BackedEnum|null $navigationIcon = 'ri-inbox-archive-line';

    protected static string|\UnitEnum|null $navigationGroup = 'Desk';

    protected static ?string $title = 'Cases';

    protected static ?string $slug = 'bloxent-desk';

    protected static ?int $navigationSort = 1;

    protected Width|string|null $maxContentWidth = Width::Full;

    #[Url]
    public string $tab = 'open';

    #[Url]
    public ?int $case = null;

    #[Url]
    public string $find = '';

    public string $text = '';

    /** Whom the text is for: writer, customer or note. */
    public string $to = 'writer';

    public array $files = [];

    public string $hours = '48';

    public bool $pauses = false;

    public bool $waits = false;

    public string $seek = '';

    /** Which of the two bigger steps is open: pause or finish. */
    public ?string $step = null;

    public string $why = '';

    public string $result = '';

    public string $writer = '';

    public string $customer = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('admin.bxdesk.view');
    }

    public static function getNavigationBadge(): ?string
    {
        return ((string) (Matter::whereIn('state', ['new', 'ours'])->whereNull('main_id')->count() ?: '')) ?: null;
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return Matter::whereIn('state', ['new', 'ours'])->where('urgent', true)->exists() ? 'danger' : 'primary';
    }

    private function mayWrite(): void
    {
        abort_unless((bool) auth()->user()?->hasPermission('admin.bxdesk.update'), 403);
    }

    private function one(): ?Matter
    {
        return $this->case ? Matter::with(['topic', 'user', 'customer', 'staff', 'service.product', 'main', 'ticket'])->find($this->case) : null;
    }

    private function told(string $title, bool $good = true): void
    {
        $one = Notification::make()->title($title);
        ($good ? $one->success() : $one->warning())->send();
    }

    public function mount(): void
    {
        $this->case && $this->fresh();
    }

    public function pick(int $id): void
    {
        $this->case = $id;
        $this->fresh();
    }

    private function fresh(): void
    {
        $this->reset('text', 'to', 'files', 'waits', 'seek', 'step', 'why', 'result', 'writer', 'customer', 'pauses');
        $this->resetErrorBag();
        $topic = $this->one()?->topic;
        $this->hours = (string) ($topic?->hours ?? 48);
        $this->pauses = (bool) $topic?->pauses;
    }

    public function whom(string $to): void
    {
        $matter = $this->one();
        if (! $matter || ! in_array($to, ['writer', 'customer', 'note'], true) || ($to === 'customer' && ! $matter->customer_id)) {
            return;
        }
        $was = $matter->customer_id ? Cases::letter($matter) : '';
        if ($to === 'customer' && trim($this->text) === '' && ! $matter->asked) {
            $this->text = $was;
        } elseif ($to !== 'customer' && $this->text === $was) {
            $this->text = '';
        }
        $this->to = $to;
    }

    public function take(): void
    {
        $this->mayWrite();
        ($one = $this->one()) && Cases::take($one, auth()->user());
    }

    public function give(int $id): void
    {
        $this->mayWrite();
        $who = User::whereNotNull('role_id')->find($id);
        if ($who?->hasPermission('admin.bxdesk.view') && ($one = $this->one())) {
            Cases::take($one, $who);
            $this->told('It is with '.$who->name.' now.');
        }
    }

    public function send(): void
    {
        $this->mayWrite();
        $this->validate(['text' => 'required|string|max:8000', 'files' => 'array|max:5', 'files.*' => 'file|max:5120|extensions:'.Cases::KINDS, 'hours' => 'required|integer|min:0|max:2160'], [], ['text' => 'text']);
        $one = $this->one();
        if (! $one) {
            return;
        }
        $text = trim($this->text);
        match (true) {
            $this->to === 'note' => Cases::say($one, 'note', null, $text, auth()->id()),
            $this->to === 'customer' => Cases::ask($one, auth()->user(), $text, (int) $this->hours, $this->pauses && ! $one->holds(), $this->files),
            default => Cases::answer($one, auth()->user(), $text, $this->files, $this->waits),
        };
        $this->reset('text', 'files', 'waits');
    }

    public function dropFile(int $at): void
    {
        unset($this->files[$at]);
        $this->files = array_values($this->files);
    }

    public function about(?int $id): void
    {
        $this->mayWrite();
        if ($one = $this->one()) {
            Cases::about($one, $id ? Service::find($id) : null);
            $this->seek = '';
            $this->to === 'customer' && $this->to = 'writer';
        }
    }

    public function look(): void
    {
        $this->mayWrite();
        $one = $this->one();
        if ($one) {
            Cases::look($one);
            $this->told($one->fresh()->found ? 'Found something.' : 'Nothing that runs with us was found.', (bool) $one->fresh()->found);
        }
    }

    public function urgent(): void
    {
        $this->mayWrite();
        ($one = $this->one()) && $one->update(['urgent' => ! $one->urgent]);
    }

    public function pause(): void
    {
        $this->mayWrite();
        $this->validate(['why' => 'required|string|min:5|max:4000'], [], ['why' => 'reason']);
        $one = $this->one();
        if ($one) {
            $done = Cases::pause($one, auth()->user(), trim($this->why));
            $this->told($done ? 'The service rests, and the customer knows why.' : 'This service does not run, so there is nothing to pause.', $done);
        }
        $this->reset('step', 'why');
    }

    public function release(): void
    {
        $this->mayWrite();
        ($one = $this->one()) && Cases::release($one, auth()->user());
        $this->told('The case no longer holds the service.');
    }

    public function finish(): void
    {
        $this->mayWrite();
        $one = $this->one();
        $this->validate(['result' => $one?->kind === 'report' ? 'required|in:'.implode(',', array_keys(Matter::RESULTS)) : '', 'writer' => 'nullable|string|max:4000', 'customer' => 'nullable|string|max:4000'], [], ['result' => 'result']);
        if ($one) {
            Cases::finish($one, auth()->user(), $this->result, trim($this->writer), trim($this->customer));
        }
        $this->reset('step', 'result', 'writer', 'customer');
    }

    public function again(): void
    {
        $this->mayWrite();
        ($one = $this->one()) && $one->state === 'closed' && $one->update(['state' => 'ours', 'closed_at' => null, 'staff_id' => auth()->id()]);
    }

    public function spam(): void
    {
        $this->mayWrite();
        ($one = $this->one()) && Cases::drop($one);
        $this->case = null;
        $this->told('Deleted. Nobody was told.');
    }

    public function ticket(): void
    {
        $this->mayWrite();
        $one = $this->one();
        $ticket = $one ? Cases::ticket($one, auth()->user()) : null;
        $this->told($ticket ? 'It goes on in the ticket.' : 'There is no account with this address, or tickets are off.', (bool) $ticket);
    }

    /** @return Builder<Matter> */
    private function rows(): Builder
    {
        $find = trim($this->find);
        $all = Matter::with(['topic', 'user', 'staff'])->withCount('same');
        if ($find !== '') {
            $like = '%'.addcslashes($find, '%_\\').'%';

            return $all->where(fn ($q) => $q->where('code', strtoupper($find))->orWhere('about', 'like', $like)->orWhere('subject', 'like', $like)->orWhere('email', 'like', $like)->orWhere('name', 'like', $like)
                ->orWhereHas('user', fn ($q) => $q->where('email', 'like', $like))->orWhereHas('customer', fn ($q) => $q->where('email', 'like', $like))->orWhereHas('lines', fn ($q) => $q->where('text', 'like', $like)))->orderByDesc('last');
        }
        $all->whereNull('main_id');

        return match ($this->tab) {
            'wait' => $all->whereIn('state', ['customer', 'writer'])->orderByRaw('due_at is null')->orderBy('due_at'),
            'over' => $all->where('state', 'closed')->orderByDesc('closed_at'),
            default => $all->whereIn('state', ['new', 'ours'])->orderByDesc('urgent')->orderBy('last'),
        };
    }

    /** @return Collection<int, Service> */
    private function services(Matter $one): Collection
    {
        $seek = trim($this->seek);
        if ($seek === '') {
            return Service::with(['product', 'user'])->whereIn('id', array_column($one->found ?? [], 'service'))->get();
        }
        $like = '%'.addcslashes($seek, '%_\\').'%';

        return Service::with(['product', 'user'])->where(fn ($q) => $q->when(ctype_digit(ltrim($seek, '#')), fn ($q) => $q->where('id', (int) ltrim($seek, '#')))->orWhereHas('user', fn ($q) => $q->where('email', 'like', $like)->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like)))->latest('id')->limit(12)->get();
    }

    protected function getViewData(): array
    {
        $one = $this->one();
        $count = fn (array $states): int => Matter::whereNull('main_id')->whereIn('state', $states)->count();

        return [
            'one' => $one, 'rows' => $this->rows()->limit(80)->get(), 'may' => (bool) auth()->user()?->hasPermission('admin.bxdesk.update'),
            'counts' => ['open' => $count(['new', 'ours']), 'wait' => $count(['customer', 'writer'])],
            'lines' => $one ? $one->lines()->with('user')->orderBy('id')->get() : collect(),
            'services' => $one && $one->kind === 'report' ? $this->services($one) : collect(),
            'same' => $one ? $one->same()->with(['user', 'lines' => fn ($q) => $q->where('who', 'writer')])->get() : collect(),
            'before' => $one?->customer_id ? Matter::with('topic')->where('customer_id', $one->customer_id)->where('id', '!=', $one->id)->latest('id')->limit(5)->get() : collect(),
            'labels' => $one && ($about = $one->customer ?? $one->user) ? Label::of($about) : collect(),
            'team' => User::whereNotNull('role_id')->get()->filter(fn (User $who): bool => $who->id !== auth()->id() && $who->hasPermission('admin.bxdesk.view'))->values(),
        ];
    }
}
