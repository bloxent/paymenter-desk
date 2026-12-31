@php
    use Paymenter\Extensions\Others\BloxentDesk\Cases;
    $report = $kind === 'report';
    $lines = array_values(array_filter(array_map('trim', explode(',', (string) (Cases::$is['address'] ?? '')))));
    $mail = filter_var(trim((string) (Cases::$is['write'] ?? '')), FILTER_VALIDATE_EMAIL) ?: null;
    $phone = trim((string) (Cases::$is['phone'] ?? ''));
    $hours = trim((string) (Cases::$is['hours'] ?? ''));
    $privacy = trim((string) (Cases::$is['privacy'] ?? ''));
    $chat = \Illuminate\Support\Facades\Route::has('bxchat.now');
    $other = $report ? 'contact' : 'report';
    $beside = $report || $lines || $mail || $phone || $hours || $chat || (Cases::$is['report'] ?? true);
@endphp
<div class="bx bx-page">
    @include('bxdesk::kit') @include('bxdesk::own')
    <div class="bx-text bx-stack is-close"><h1 class="bx-title">{{ __('bxdesk::t.title_'.$kind) }}</h1><p>{{ __('bxdesk::t.about_'.$kind) }}</p></div>
    <div @class(['bx-two' => $beside])>
        @if ($done)
            <div class="bx-box bx-stack" role="status">
                <h2 class="bx-head">{{ __('bxdesk::t.thanks') }}</h2>
                <p>{{ __('bxdesk::t.got_'.$kind) }}</p>
                @if ($case)
                    <p class="bxk-code">{{ $case->code }}</p>
                    <p class="bx-quiet">{{ __($case->mail() ? 'bxdesk::t.link_mail' : 'bxdesk::t.link_only') }}</p>
                    <div class="bx-in bxk-copy" x-data="{ done: false }"><code x-ref="link">{{ $case->link() }}</code><button type="button" class="bx-link" x-on:click="navigator.clipboard?.writeText($refs.link.textContent).then(() => { done = true; setTimeout(() => done = false, 2000) })"><span x-show="! done">{{ __('bxdesk::t.copy') }}</span><span x-show="done" x-cloak role="status">{{ __('bxdesk::t.copied') }}</span></button></div>
                    <div class="bx-fit"><x-button.primary type="button" x-on:click="location.href = '{{ $case->link() }}'">{{ __('bxdesk::t.see_case') }}</x-button.primary></div>
                @endif
            </div>
        @else
            <form class="bx-box bx-stack" wire:submit="send" novalidate>
                <fieldset class="bxk-kinds"><legend>{{ __('bxdesk::t.topic') }}</legend>
                    @foreach ($topics as $one) <label wire:key="k{{ $one->id }}"><input type="radio" name="topic" value="{{ $one->id }}" wire:model.live.number="topic"><span>{{ $one->called() }}</span></label> @endforeach
                </fieldset>
                @error('topic') <p class="bxk-bad">{{ $message }}</p> @enderror
                @if ($chosen && $chosen->hint() !== '') <p class="bx-quiet">{{ $chosen->hint() }}</p> @endif
                @if ($report)
                    <div class="bx-stack is-close"><x-form.input name="about" :label="__('bxdesk::t.about')" :placeholder="__('bxdesk::t.about_place')" wire:model="about" maxlength="500" dir="ltr" required /><p class="bx-quiet">{{ __('bxdesk::t.about_hint') }}</p></div>
                @endif
                @guest
                    <div class="bx-grid"><x-form.input name="name" :label="__('bxdesk::t.name').($report && $nameless ? ' ('.__('bxdesk::t.optional').')' : '')" placeholder=" " wire:model="name" autocomplete="name" maxlength="120" :required="! ($report && $nameless)" />
                    <x-form.input name="email" type="email" :label="__('bxdesk::t.email').($report && $nameless ? ' ('.__('bxdesk::t.optional').')' : '')" placeholder=" " wire:model="email" autocomplete="email" maxlength="190" :required="! ($report && $nameless)" /></div>
                    @if ($report) <p class="bx-quiet">{{ __($nameless ? 'bxdesk::t.nameless' : 'bxdesk::t.never_said') }}</p> @endif
                @endguest
                @if (! $report)
                    <x-form.input name="subject" :label="__('bxdesk::t.subject')" placeholder=" " wire:model.live.debounce.600ms="subject" maxlength="200" required />
                    @if ($near) <div class="bx-in bx-stack is-close" role="status"><p class="bx-quiet">{{ __('bxdesk::t.near') }}</p>@foreach ($near as $place) <a class="bx-link" href="{{ $place['url'] ?? '#' }}" target="_blank" rel="noopener">{{ $place['title'] ?? '' }}</a> @endforeach</div> @endif
                @endif
                <x-form.textarea name="text" :label="__($report ? 'bxdesk::t.what_happened' : 'bxdesk::t.text')" placeholder=" " wire:model="text" rows="7" maxlength="8000" required />
                @include('bxdesk::files', ['id' => 'bxdesk-files'])
                <label class="bxk-away" aria-hidden="true">Website <input type="text" wire:model="website" tabindex="-1" autocomplete="off"></label>
                @if ($report)
                    <label class="bx-row" style="flex-wrap: nowrap; align-items: flex-start"><input type="checkbox" wire:model="true" style="margin-top: .2rem"><span>{{ __('bxdesk::t.true') }}</span></label>
                    @error('true') <p class="bxk-bad">{{ $message }}</p> @enderror
                @endif
                @guest <x-captcha form="desk" /> @endguest
                @if ($privacy !== '' && preg_match('~^(?:/|https?://)~', $privacy)) <p class="bx-quiet">{{ __('bxdesk::t.privacy') }} <a class="bx-link" href="{{ $privacy }}">{{ __('bxdesk::t.privacy_page') }}</a></p> @endif
                <div class="bx-fit"><x-button.primary type="submit" wire:target="send" wire:loading.attr="disabled">{{ __($report ? 'bxdesk::t.send_report' : ($tickets ? 'bxdesk::t.send_ticket' : 'bxdesk::t.send')) }}</x-button.primary></div>
            </form>
        @endif
        @if ($beside)
        <aside class="bx-stack">
            @if ($report)
                <div class="bx-box bx-stack is-close"><h2 class="bx-head">{{ __('bxdesk::t.then') }}</h2><ol class="bx-stack is-close" style="list-style: decimal; padding-inline-start: 1.2rem">@foreach ([1, 2, 3] as $n) <li>{{ __("bxdesk::t.then_$n") }}</li> @endforeach</ol></div>
            @endif
            @if ($lines || $mail || $phone || $hours || $chat)
                <div class="bx-box bx-stack">
                    <h2 class="bx-head">{{ $lines[0] ?? config('settings.company_name', config('app.name')) }}</h2>
                    @if (count($lines) > 1) <address style="font-style: normal">@foreach (array_slice($lines, 1) as $line) {{ $line }}@if (! $loop->last)<br>@endif @endforeach</address> @endif
                    @if ($mail || $phone) <p>@if ($mail) <a class="bx-link" href="mailto:{{ $mail }}">{{ $mail }}</a>@if ($phone)<br>@endif @endif @if ($phone) <a class="bx-link" href="tel:{{ preg_replace('~[^+\d]~', '', $phone) }}"><bdi dir="ltr">{{ $phone }}</bdi></a> @endif</p> @endif
                    @if ($hours !== '') <p class="bx-quiet">{{ $hours }}</p> @endif
                    @if ($chat) <div class="bx-fit" x-data x-show="document.querySelector('.bxc-key button')"><x-button.secondary type="button" x-on:click="document.querySelector('.bxc-key button')?.click()">{{ __('bxdesk::t.chat') }}</x-button.secondary></div> @endif
                </div>
            @endif
            @if ((Cases::$is[$other] ?? true)) <div class="bx-box bx-stack is-close"><h2 class="bx-head">{{ __('bxdesk::t.else_'.$other) }}</h2><a class="bx-link" href="{{ route('bxdesk.'.$other) }}">{{ __('bxdesk::t.title_'.$other) }}</a></div> @endif
        </aside>
        @endif
    </div>
</div>
