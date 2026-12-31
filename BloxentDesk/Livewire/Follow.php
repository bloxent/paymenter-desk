<?php

namespace Paymenter\Extensions\Others\BloxentDesk\Livewire;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Paymenter\Extensions\Others\BloxentDesk\Cases;
use Paymenter\Extensions\Others\BloxentDesk\Door;
use Paymenter\Extensions\Others\BloxentDesk\Models\Matter;

/** A case as one of its two sides sees it: who wrote it, by the link; the customer it is about, signed in. */
class Follow extends Component
{
    use WithFileUploads;

    #[Locked]
    public string $code = '';

    #[Locked]
    public string $key = '';

    public string $text = '';

    public array $files = [];

    public function mount(string $code, string $key = ''): void
    {
        $this->code = $code;
        $this->key = $key;
        $this->side() ?? abort(404);
    }

    private function matter(): Matter
    {
        return Matter::where('code', $this->code)->firstOrFail();
    }

    private function side(): ?string
    {
        return Door::side($this->matter(), $this->key);
    }

    public function send(): void
    {
        $this->validate(['text' => 'required|string|min:2|max:8000', 'files' => 'array|max:5', 'files.*' => 'file|max:5120|extensions:'.Cases::KINDS], [], ['text' => __('bxdesk::t.text')]);
        $matter = $this->matter();
        $side = $this->side() ?? abort(404);
        if (! Cases::mayWrite($matter, $side)) {
            return;
        }
        $key = 'bxdesk-say:'.$matter->id.$side;
        if (RateLimiter::tooManyAttempts($key, 15)) {
            $this->addError('text', __('bxdesk::t.slow', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]));

            return;
        }
        RateLimiter::hit($key, 3600);
        Cases::reply($matter, $side, trim($this->text), Auth::user(), $this->files);
        $this->reset('text', 'files');
    }

    public function dropFile(int $at): void
    {
        unset($this->files[$at]);
        $this->files = array_values($this->files);
    }

    public function render()
    {
        $matter = $this->matter();
        $side = $this->side() ?? abort(404);
        $lines = $matter->lines()->orderBy('id')->get()->filter->isFor($side)->values();
        if (($last = (int) $lines->last()?->id) > $matter->{"read_$side"}) {
            $matter->update(["read_$side" => $last]);
        }

        return view('bxdesk::follow', ['one' => $matter, 'side' => $side, 'lines' => $lines, 'may' => Cases::mayWrite($matter, $side)])->layoutData(['title' => __('bxdesk::t.case', ['code' => $matter->code]), 'sidebar' => $side === 'customer']);
    }
}
