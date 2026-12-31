@php
    use Paymenter\Extensions\Others\BloxentDesk\{Cases, Door};
    $mine = $side === 'customer';
    [$look, $state] = match (true) {
        $one->state === 'closed' => ['is-good', 'over'],
        $one->state === $side => ['is-wait', 'your_turn'],
        $one->state === 'new' => ['', 'arrived'],
        default => ['is-wait', 'we_look'],
    };
@endphp
<div class="bx bx-page" @if ($one->state !== 'closed') wire:poll.20s.visible @endif>
    @include('bxdesk::kit') @include('bxdesk::own')
    <div class="bx-text bx-stack is-close"><h1 class="bx-title">{{ $mine ? __('bxdesk::t.ask_title', ['name' => Cases::service($one)]) : ($one->subject ?: $one->topic?->called() ?: __('bxdesk::t.case', ['code' => $one->code])) }}</h1><p class="bx-state {{ $look }}">{{ __("bxdesk::t.$state") }}</p></div>
    <div class="bx-two">
        <div class="bx-box bx-stack">
            @foreach ($lines as $line)
                @if ($line->who === 'word') <p class="bxk-word" wire:key="l{{ $line->id }}">{{ __('bxdesk::t.'.(str_starts_with((string) $line->text, 'r_') ? $line->text : 'w_'.$line->text)) }} · {{ Cases::day($line->created_at) }}</p>
                @else
                    <div @class(['bxk-line', 'is-me' => $line->who === $side]) wire:key="l{{ $line->id }}"><p class="bx-quiet">{{ $line->who === $side ? __('bxdesk::t.you') : config('settings.company_name', config('app.name')) }} · {{ Cases::day($line->created_at) }}</p>
                        <div>{{ $line->html() }}</div>
                        @foreach ($line->more['files'] ?? [] as $n => $file) @php $to = route('bxdesk.file', [$line->id, $n] + ($key !== '' ? ['key' => $key] : [])); @endphp <p><a class="bx-link" href="{{ $to }}" target="_blank" rel="noopener">@if (Door::shown($file)) <img src="{{ $to }}" alt="{{ $file['name'] }}" loading="lazy"> @else {{ $file['name'] }} @endif</a></p> @endforeach
                    </div>
                @endif
            @endforeach
            @if ($may)
                <form class="bx-stack" wire:submit="send">
                    @if ($one->state === 'closed') <p class="bx-quiet">{{ $mine ? __('bxdesk::t.object', ['days' => Cases::OBJECT]) : __('bxdesk::t.again') }}</p> @endif
                    <x-form.textarea name="text" :label="__('bxdesk::t.reply')" placeholder=" " wire:model="text" rows="4" maxlength="8000" required />
                    @include('bxdesk::files', ['id' => 'bxdesk-more'])
                    <div class="bx-fit"><x-button.primary type="submit" wire:target="send" wire:loading.attr="disabled">{{ __('bxdesk::t.send') }}</x-button.primary></div>
                </form>
            @endif
        </div>
        <aside class="bx-box bx-stack">
            <p class="bxk-code" style="font-size: 1.25rem">{{ $one->code }}</p>
            <dl class="bx-stack">
                <div><dt class="bx-quiet">{{ __('bxdesk::t.topic') }}</dt><dd>{{ $one->topic?->called() }}</dd></div>
                @if ($mine)
                    <div><dt class="bx-quiet">{{ __('bxdesk::t.service') }}</dt><dd>@if ($one->service) <a class="bx-link" href="{{ route('services.show', $one->service) }}">{{ Cases::service($one) }}</a> @else {{ Cases::service($one) }} @endif</dd></div>
                    @if ($one->holds()) <p class="bx-state is-bad">{{ __('bxdesk::t.rests') }}</p> @elseif ($one->due_at) <p class="bx-state is-wait">{{ __($one->pauses ? 'bxdesk::t.until_pause' : 'bxdesk::t.until', ['date' => Cases::day($one->due_at)]) }}</p> @endif
                @elseif ($one->about) <div><dt class="bx-quiet">{{ __('bxdesk::t.about') }}</dt><dd style="overflow-wrap: anywhere"><bdi dir="ltr">{{ $one->about }}</bdi></dd></div> @endif
                <div><dt class="bx-quiet">{{ __('bxdesk::t.since') }}</dt><dd>{{ Cases::day($one->created_at) }}</dd></div>
                @if (! $mine && $one->ticket_id && auth()->id() && $one->ticket?->user_id === auth()->id()) <a class="bx-link" href="{{ route('tickets.show', $one->ticket_id) }}">{{ __('bxdesk::t.w_ticket') }}</a> @endif
            </dl>
            <p class="bx-quiet">{{ __($mine ? 'bxdesk::t.who_not' : 'bxdesk::t.never_said') }}</p>
        </aside>
    </div>
</div>
