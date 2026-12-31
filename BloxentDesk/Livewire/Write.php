<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Livewire;

use App\Livewire\Component;
use App\Models\Ticket;
use App\Models\User;
use App\Traits\Captchable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\BloxentAnswers\Finder as Pages;
use Paymenter\Extensions\Others\BloxentDesk\Cases;
use Paymenter\Extensions\Others\BloxentDesk\Models\Matter;
use Paymenter\Extensions\Others\BloxentDesk\Models\Topic;

/** The page Contact and the page Report. */
class Write extends Component
{
    use Captchable;
    use WithFileUploads;

    #[Locked]
    public string $kind = 'contact';

    public ?int $topic = null;

    public string $name = '';

    public string $email = '';

    public string $subject = '';

    #[Url(except: '')]
    public string $about = '';

    public string $text = '';

    public array $files = [];

    public bool $true = false;

    /** Nobody sees this field. Who fills it in is a program. */
    public string $website = '';

    #[Locked]
    public int $since = 0;

    #[Locked]
    public ?string $done = null;

    public function mount(string $kind = 'contact'): void
    {
        $this->kind = $kind === 'report' ? 'report' : 'contact';
        $this->since = now()->timestamp;
        $this->about = mb_substr($this->about, 0, 500);
    }

    private function topics(): Collection
    {
        return Topic::where('kind', $this->kind)->where('is_on', true)->orderBy('sort')->orderBy('id')->get();
    }

    public function send(): void
    {
        $user = Auth::user();
        $report = $this->kind === 'report';
        $named = ! $report || ! (Cases::$is['nameless'] ?? true);
        $this->validate([
            'topic' => ['required', Rule::in($this->topics()->modelKeys())],
            'name' => $user ? '' : [$named ? 'required' : 'nullable', 'string', 'max:120'],
            'email' => $user ? '' : [$named ? 'required' : 'nullable', 'email:rfc', 'max:190'],
            'subject' => $report ? '' : 'required|string|max:200',
            'about' => $report ? 'required|string|max:500' : '',
            'text' => 'required|string|min:10|max:8000',
            'files' => 'array|max:5', 'files.*' => 'file|max:5120|extensions:'.Cases::KINDS,
            'true' => $report ? 'accepted' : '',
        ], ['true.accepted' => __('bxdesk::t.true_must')], ['topic' => __('bxdesk::t.topic'), 'name' => __('bxdesk::t.name'), 'email' => __('bxdesk::t.email'), 'subject' => __('bxdesk::t.subject'), 'about' => __('bxdesk::t.about'), 'text' => __('bxdesk::t.text')]);
        $keys = ['bxdesk:'.($user ? 'u'.$user->id : request()->ip()), ...($user || $this->email === '' ? [] : ['bxdesk:'.Str::lower($this->email)])];
        foreach ($keys as $key) {
            if (RateLimiter::tooManyAttempts($key, 5)) {
                $this->addError('text', __('bxdesk::t.slow', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]));

                return;
            }
        }
        $user || $this->captcha();
        foreach ($keys as $key) {
            RateLimiter::hit($key, 3600);
        }
        // Programs fill in everything, and at once. They get the same answer and nothing is written.
        if ($this->website !== '' || now()->timestamp - $this->since < (app()->runningUnitTests() ? 0 : 2)) {
            $this->done = 'sent';

            return;
        }
        $topic = Topic::find($this->topic);
        if (! $report && $user && Cases::tickets()) {
            $this->redirect(route('tickets.show', $this->ticket($user, $topic)), true);

            return;
        }
        $matter = Cases::open(['kind' => $this->kind, 'topic' => $topic, 'subject' => $this->subject, 'about' => $this->about, 'text' => trim($this->text), 'name' => $this->name, 'email' => $this->email, 'user' => $user], $this->files);
        $report && dispatch(fn () => Cases::look($matter))->afterResponse();
        $this->done = $matter->code;
        $this->reset('text', 'files', 'subject', 'about', 'true', 'topic');
    }

    /** Customers have tickets, and they stay together there. */
    private function ticket(User $user, Topic $topic): Ticket
    {
        $all = array_values((array) config('settings.ticket_departments'));
        $ticket = Ticket::create(['user_id' => $user->id, 'subject' => $this->subject, 'priority' => $topic->urgent ? 'high' : 'medium', 'department' => in_array($topic->department, $all, true) ? $topic->department : ($all[0] ?? null)]);
        $message = $ticket->messages()->create(['user_id' => $user->id, 'message' => trim($this->text)]);
        foreach ($this->files as $file) {
            $new = Str::ulid().'.'.strtolower($file->getClientOriginalExtension());
            $is = ['path' => "tickets/uploads/$new", 'filename' => mb_substr(basename($file->getClientOriginalName()), -190), 'mime_type' => $file->getMimeType() ?: 'application/octet-stream', 'filesize' => $file->getSize()];
            $file->storeAs('tickets/uploads', $new);
            $message->attachments()->create($is);
        }

        return $ticket;
    }

    public function dropFile(int $at): void
    {
        unset($this->files[$at]);
        $this->files = array_values($this->files);
    }

    public function render()
    {
        $user = Auth::user();
        $near = [];
        if ($this->kind === 'contact' && mb_strlen($ask = trim($this->subject)) > 5 && class_exists(Pages::class) && Route::has('bxanswers.ask')) {
            $near = rescue(fn (): array => array_slice(Pages::find(mb_substr($ask, 0, 300), $user), 0, 3), []);
        }

        return view('bxdesk::write', [
            'topics' => $topics = $this->topics(), 'chosen' => $topics->firstWhere('id', $this->topic), 'near' => $near,
            'case' => $this->done && $this->done !== 'sent' ? Matter::where('code', $this->done)->first() : null,
            'tickets' => $this->kind === 'contact' && $user && Cases::tickets(),
            'nameless' => (bool) (Cases::$is['nameless'] ?? true),
        ])->layoutData(['title' => __('bxdesk::t.title_'.$this->kind)]);
    }
}
