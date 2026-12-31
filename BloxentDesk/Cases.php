<?php

namespace Paymenter\Extensions\Others\BloxentDesk;

use App\Jobs\Server\SuspendJob;
use App\Jobs\Server\UnsuspendJob;
use App\Models\Notification;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Paymenter\Extensions\Others\BloxentDesk\Models\Line;
use Paymenter\Extensions\Others\BloxentDesk\Models\Matter;
use Paymenter\Extensions\Others\BloxentDesk\Models\Task;
use Paymenter\Extensions\Others\BloxentDesk\Models\Topic;

/** Everything that happens to a case. All pages go through here. */
class Cases
{
    public const string KINDS = 'png,jpg,jpeg,webp,gif,pdf,txt,log,eml,csv';

    /** For so many days somebody may say that a decision was wrong. */
    public const int OBJECT = 180;

    /** @var array<string, mixed> the settings of the extension */
    public static array $is = [];

    /** A pause or its end comes from us, not from a paid bill. */
    private static bool $busy = false;

    public static function tickets(): bool
    {
        return ! config('settings.tickets_disabled', false);
    }

    /**
     * @param  array{kind: string, topic: ?Topic, text: string, subject?: ?string, about?: ?string, name?: ?string, email?: ?string, user?: ?User}  $what
     * @param  array<UploadedFile>  $files
     */
    public static function open(array $what, array $files = []): Matter
    {
        $about = trim((string) ($what['about'] ?? ''));
        $key = $what['kind'] === 'report' ? Finder::key($about) : null;
        $user = $what['user'] ?? null;
        do {
            $code = strtoupper(Str::password(7, symbols: false));
            $code = strtr($code, ['0' => 'X', 'O' => 'W', '1' => 'K', 'I' => 'H', 'L' => 'M']);
        } while (Matter::where('code', $code)->exists());
        $matter = DB::transaction(function () use ($what, $about, $key, $user, $code, $files): Matter {
            $main = $key ? Matter::where('kind', 'report')->where('about_key', $key)->whereNull('main_id')->where('state', '!=', 'closed')->oldest('id')->first() : null;
            $matter = Matter::create([
                'code' => $code, 'key' => Str::random(40), 'kind' => $what['kind'], 'topic_id' => $what['topic']?->id, 'subject' => mb_substr(trim((string) ($what['subject'] ?? '')), 0, 200) ?: null,
                'user_id' => $user?->id, 'name' => $user ? null : (mb_substr(trim((string) ($what['name'] ?? '')), 0, 120) ?: null), 'email' => $user ? null : (Str::lower(trim((string) ($what['email'] ?? ''))) ?: null),
                'language' => app()->getLocale(), 'about' => mb_substr($about, 0, 500) ?: null, 'about_key' => $key, 'urgent' => (bool) $what['topic']?->urgent, 'main_id' => $main?->id,
            ])->refresh();
            self::say($matter, 'writer', null, $what['text'], $user?->id, self::keep($files));
            // Reported before: the first one gets to know that there are more, and more of them make it urgent.
            if ($main) {
                self::say($main, 'word', null, 'same', null, ['code' => $code]);
                $main->update(['urgent' => $main->urgent || $matter->urgent || $main->same()->count() > 1]);
            }

            return $matter;
        });
        self::told($matter, 'got', __('bxdesk::t.got_'.$matter->kind));
        if (filter_var($to = trim((string) (self::$is['mail'] ?? '')), FILTER_VALIDATE_EMAIL)) {
            rescue(fn () => self::mail($to, null, new DeskMail(($matter->urgent ? 'Urgent: ' : '').$matter->topic?->called('en').' '.$matter->code, ($about !== '' ? "$about\n\n" : '').mb_substr($what['text'], 0, 600), self::team($matter), 'Open the case')));
        }

        return $matter;
    }

    public static function team(Matter $matter): string
    {
        return url('/admin/bloxent-desk?case='.$matter->id);
    }

    public static function say(Matter $matter, string $who, ?string $to, ?string $text, ?int $user = null, ?array $more = null): Line
    {
        $line = $matter->lines()->create(['who' => $who, 'to' => $to, 'text' => $text, 'user_id' => $user, 'more' => $more ?: null]);
        $matter->update(['last' => $line->id] + match ($who) {
            'writer' => ['read_writer' => $line->id], 'customer' => ['read_customer' => $line->id], default => []
        });

        return $line;
    }

    /** What the program found out about the address. Runs after the answer went out, because a DNS may be slow. */
    public static function look(Matter $matter): void
    {
        if ($matter->kind !== 'report') {
            return;
        }
        $found = Finder::find($matter->about."\n".$matter->lines()->where('who', 'writer')->oldest('id')->value('text'));
        $matter->update(['found' => $found]);
        if (! $matter->service_id && ($id = Finder::sure(Finder::find((string) $matter->about)))) {
            self::about($matter, Service::find($id));
        }
    }

    public static function about(Matter $matter, ?Service $service): void
    {
        if ($matter->asked || $matter->holds()) {
            return; // Somebody was written to already. Another service is another case.
        }
        $matter->update(['service_id' => $service?->id, 'customer_id' => $service?->user_id]);
    }

    public static function take(Matter $matter, ?User $user): void
    {
        $matter->update(['staff_id' => $user?->id] + ($matter->state === 'new' ? ['state' => 'ours'] : []));
    }

    /** To the one who wrote. Everybody who reported the same reads it too, each in a case of their own. */
    public static function answer(Matter $matter, User $by, string $text, array $files = [], bool $waits = false): void
    {
        $more = self::keep($files);
        foreach ([$matter, ...$matter->same()->where('state', '!=', 'closed')->get()] as $one) {
            self::say($one, 'team', 'writer', $text, $by->id, $more);
            self::told($one, 'answer', $text);
        }
        $matter->update(['staff_id' => $matter->staff_id ?? $by->id, 'first_at' => $matter->first_at ?? now(), 'state' => $waits ? 'writer' : ($matter->state === 'new' ? 'ours' : $matter->state)]);
    }

    /** What the team may start from when it writes to the customer, in the customer's language. */
    public static function letter(Matter $matter): string
    {
        return self::in(self::tongue($matter->customer), fn (): string => __('bxdesk::t.letter', ['name' => self::service($matter), 'topic' => $matter->topic?->called() ?? '', 'about' => $matter->about ?? '']));
    }

    /** The language somebody wrote in the last time, else that of the shop. */
    private static function tongue(?User $user): string
    {
        return ($user ? Matter::where('user_id', $user->id)->whereNotNull('language')->latest('id')->value('language') : null) ?: (string) (config('settings.app_language') ?: config('app.locale'));
    }

    private static function in(string $language, \Closure $what): mixed
    {
        $was = app()->getLocale();
        app()->setLocale($language);
        try {
            return $what();
        } finally {
            app()->setLocale($was);
        }
    }

    /** To the customer the report is about. Who reported it is never said. */
    public static function ask(Matter $matter, User $by, string $text, int $hours, bool $pauses, array $files = []): void
    {
        if (! $matter->customer_id || ! $matter->customer) {
            return;
        }
        $due = $hours > 0 ? now()->addHours(min(2160, $hours)) : null;
        self::say($matter, 'team', 'customer', $text, $by->id, self::keep($files));
        $matter->update(['staff_id' => $matter->staff_id ?? $by->id, 'first_at' => $matter->first_at ?? now(), 'asked' => true, 'state' => 'customer', 'due_at' => $due, 'pauses' => $pauses && $due !== null && $matter->service_id !== null]);
        self::warn($matter, fn (): string => __('bxdesk::t.ask_title', ['name' => self::service($matter)]), fn (): string => $text.($due ? "\n\n".__($matter->pauses ? 'bxdesk::t.until_pause' : 'bxdesk::t.until', ['date' => self::day($due)]) : ''));
    }

    public static function day($at): string
    {
        return $at->copy()->timezone(config('app.timezone'))->locale(app()->getLocale())->isoFormat('LLL');
    }

    public static function service(Matter $matter): string
    {
        return $matter->service?->baseLabel ?: ($matter->service?->product?->name ?: __('bxdesk::t.your_service'));
    }

    /** One of the two sides writes. */
    public static function reply(Matter $matter, string $side, string $text, ?User $user, array $files = []): void
    {
        $line = self::say($matter, $side, null, $text, $user?->id, self::keep($files));
        $object = $side === 'customer' && $matter->state === 'closed';
// More from the one who reported it does not end the time the customer has.
        $goes = $side === 'writer' && $matter->state === 'customer';
        $matter->update(['state' => $goes ? 'customer' : 'ours', 'closed_at' => null, 'due_at' => $goes ? $matter->due_at : null, 'pauses' => $goes && $matter->pauses, 'objects' => $matter->objects || $object]);
        $object && self::say($matter, 'word', null, 'objects');
        $staff = $matter->staff;
        if ($staff?->hasPermission('admin.bxdesk.view')) {
            rescue(fn () => self::mail($staff->email, null, new DeskMail("Case $matter->code: ".($side === 'customer' ? 'the customer answered' : 'a new message'), mb_substr((string) $line->text, 0, 600), self::team($matter), 'Open the case')));
        }
    }

    public static function mayWrite(Matter $matter, string $side): bool
    {
        return $matter->state !== 'closed' || $matter->closed_at?->gt(now()->subDays($side === 'customer' ? self::OBJECT : 30));
    }

    /** The service rests until this case lets it go. A paid bill does not wake it. */
    public static function pause(Matter $matter, ?User $by, string $why): bool
    {
        $service = $matter->service;
        if (! $service || $matter->holds() || ! in_array($service->status, [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED], true)) {
            return false;
        }
        $matter->update(['paused_at' => now(), 'released_at' => null, 'pauses' => false, 'due_at' => null]);
        self::rest($service);
        self::say($matter, 'word', 'customer', 'paused', $by?->id);
        $why !== '' && self::say($matter, 'team', 'customer', $why, $by?->id);
        self::reasons($matter, 'paused', $why, $by === null);

        return true;
    }

    private static function rest(Service $service): void
    {
        self::$busy = true;
        try {
            // Read again: while a model is being saved it still believes in its old state.
            Service::find($service->id)?->update(['status' => Service::STATUS_SUSPENDED]);
            $service->refresh();
        } finally {
            self::$busy = false;
        }
        $service->product?->server && DB::afterCommit(fn () => SuspendJob::dispatch($service, false));
    }

    public static function release(Matter $matter, ?User $by): void
    {
        if (! $matter->holds()) {
            return;
        }
        $matter->update(['released_at' => now()]);
        self::say($matter, 'word', 'customer', 'released', $by?->id);
        $service = $matter->service;
        // Another case may still hold it, or it was not paid in the meantime.
        if ($service?->status === Service::STATUS_SUSPENDED && ! self::held($service) && ! ($service->expires_at && $service->expires_at->copy()->endOfDay()->isPast())) {
            self::$busy = true;
            try {
                $service->update(['status' => Service::STATUS_ACTIVE]);
            } finally {
                self::$busy = false;
            }
            $service->product?->server && DB::afterCommit(fn () => UnsuspendJob::dispatch($service));
        }
        self::warn($matter, fn (): string => __('bxdesk::t.released_title', ['name' => self::service($matter)]), fn (): string => __('bxdesk::t.released_text'));
    }

    public static function held(Service $service): ?Matter
    {
        return Matter::where('service_id', $service->id)->whereNotNull('paused_at')->whereNull('released_at')->first();
    }

    /** Somebody else woke a service that a case holds: a paid bill, or the clock. Back to sleep. */
    public static function changed(Service $service): void
    {
        if (self::$busy || ! $service->wasChanged('status') || $service->status !== Service::STATUS_ACTIVE || ! ($matter = self::held($service))) {
            return;
        }
        self::rest($service);
        self::say($matter, 'word', null, 'woke');
        // With several workers the program that wakes it may come second, so we look once more.
        $id = $service->id;
        $service->product?->server && dispatch(static function () use ($id): void {
            $service = Service::find($id);
            $service && Cases::held($service) && SuspendJob::dispatch($service, false);
        })->delay(now()->addMinute());
    }

    /** What the customer has to know when something was done: what, why, by whom, and how to object. */
    private static function reasons(Matter $matter, string $result, string $why, bool $alone): void
    {
        self::warn($matter, fn (): string => __('bxdesk::t.did_'.$result, ['name' => self::service($matter)]), fn (): string => implode("\n\n", array_filter([
            $why, __('bxdesk::t.because', ['topic' => $matter->topic?->called() ?? '', 'date' => self::day($matter->created_at)]), __($alone ? 'bxdesk::t.by_clock' : 'bxdesk::t.by_person'), __('bxdesk::t.object', ['days' => self::OBJECT]),
        ])));
    }

    public static function finish(Matter $matter, User $by, ?string $result, string $writer = '', string $customer = ''): void
    {
        $result = $matter->kind === 'report' && isset(Matter::RESULTS[$result]) ? $result : null;
        if ($matter->state === 'closed') {
            return;
        }
        $all = [$matter, ...$matter->same()->where('state', '!=', 'closed')->get()];
        foreach ($all as $one) {
            $writer !== '' && self::say($one, 'team', 'writer', $writer, $by->id);
            self::say($one, 'word', 'writer', $result ? "r_$result" : 'closed', $by->id);
            $one->update(['state' => 'closed', 'result' => $result, 'closed_at' => now(), 'due_at' => null, 'pauses' => false, 'first_at' => $one->first_at ?? now(), 'staff_id' => $one->staff_id ?? $by->id]);
            ($result || $writer !== '') && self::told($one, 'end', trim(($result ? __("bxdesk::t.r_$result")."\n\n" : '').$writer));
        }
        if ($matter->asked || $matter->paused_at) {
            $customer !== '' && self::say($matter, 'team', 'customer', $customer, $by->id);
            self::say($matter, 'word', 'customer', 'closed', $by->id);
            in_array($result, ['ended'], true) ? self::reasons($matter, $result, $customer, false) : self::warn($matter, fn (): string => __('bxdesk::t.end_title', ['name' => self::service($matter)]), fn (): string => trim($customer."\n\n".__($matter->holds() ? 'bxdesk::t.still_paused' : 'bxdesk::t.end_text', ['days' => self::OBJECT])));
        }
    }

    public static function drop(Matter $matter): void
    {
        self::release($matter, null);
        // Those who reported the same keep their case, and the first of them leads from now on.
        if ($next = $matter->same()->oldest('id')->first()) {
            Matter::where('main_id', $matter->id)->where('id', '!=', $next->id)->update(['main_id' => $next->id]);
            $next->update(['main_id' => null]);
        }
        foreach ($matter->lines()->whereNotNull('more')->get() as $line) {
            foreach ($line->more['files'] ?? [] as $file) {
                // One file may stand in several cases about the same.
                Line::where('id', '!=', $line->id)->where('more', 'like', '%'.basename($file['path']).'%')->exists() || Storage::delete($file['path']);
            }
        }
        $matter->delete();
    }

    /** Somebody without an account wrote, and there is an account with that address: it goes on as a ticket. */
    public static function ticket(Matter $matter, User $by): ?Ticket
    {
        $user = $matter->user ?: User::where('email', $matter->email)->first();
        if (! $user || $matter->ticket_id || ! self::tickets()) {
            return null;
        }
        $said = $matter->lines()->whereIn('who', ['writer', 'team'])->where(fn ($q) => $q->where('who', 'writer')->orWhere('to', 'writer'))->oldest('id')->get();
        $all = array_values((array) config('settings.ticket_departments'));
        $ticket = Ticket::create(['user_id' => $user->id, 'subject' => $matter->subject ?: (string) $matter->topic?->called($matter->language), 'priority' => $matter->urgent ? 'high' : 'medium', 'department' => in_array($matter->topic?->department, $all, true) ? $matter->topic->department : ($all[0] ?? null)]);
        foreach ($said as $line) {
            $message = $ticket->messages()->make(['user_id' => $line->who === 'writer' ? $user->id : ($line->user_id ?? $by->id), 'message' => self::escaped((string) $line->text)]);
            // They wrote it themselves: nobody is told again.
            $message->saveQuietly();
        }
        $matter->update(['ticket_id' => $ticket->id, 'state' => 'closed', 'closed_at' => now(), 'staff_id' => $matter->staff_id ?? $by->id]);
        self::say($matter, 'word', 'writer', 'ticket', $by->id);

        return $ticket;
    }

    /** Tickets show Markdown. What a stranger typed stays plain text. */
    public static function escaped(string $text): string
    {
        return preg_replace('~([\\\\`*_{}\[\]<>#|!])~', '\\\\$1', $text) ?? '';
    }

    /** Every five minutes: what was due and got no answer. */
    public static function tick(): void
    {
        foreach (Matter::where('state', 'customer')->whereNotNull('due_at')->where('due_at', '<=', now())->get() as $matter) {
            rescue(function () use ($matter): void {
                $pauses = $matter->pauses;
                $matter->update(['state' => 'ours', 'due_at' => null, 'pauses' => false]);
                self::say($matter, 'word', null, 'due');
                $pauses && self::pause($matter, null, '');
            });
        }
    }

    /** Every morning, to everybody who has something to do today. */
    public static function morning(): int
    {
        $sent = 0;
        foreach (User::whereNotNull('role_id')->get() as $one) {
            if (! $one->hasPermission('admin.bxdesk.notes')) {
                continue;
            }
            $tasks = Task::with('user')->whereNull('done_at')->whereDate('due_on', '<=', today())->where('staff_id', $one->id)->orderBy('due_on')->limit(30)->get();
            if ($tasks->isNotEmpty()) {
                rescue(fn () => self::mail($one->email, null, new DeskMail('Today: '.$tasks->count().($tasks->count() === 1 ? ' thing to do' : ' things to do'), $tasks->map(fn (Task $task): string => $task->title.($task->user ? ' ('.$task->user->name.')' : '').($task->due_on->isToday() ? '' : ', since '.$task->due_on->isoFormat('LL')))->implode("\n"), url('/admin/bloxent-desk-tasks'), 'Open the list')));
                $sent++;
            }
        }

        return $sent;
    }

    /** What is over for long enough goes, with its files. */
    public static function forget(): void
    {
        $days = max(30, (int) (self::$is['keep'] ?? 730));
        Matter::where('state', 'closed')->where('closed_at', '<', now()->subDays($days))->where(fn ($q) => $q->whereNull('paused_at')->orWhereNotNull('released_at'))->orderByDesc('id')->get()->each(fn (Matter $one) => rescue(fn () => self::drop($one)));
        Task::whereNotNull('done_at')->where('done_at', '<', now()->subDays($days))->delete();
    }

    /** @param array<UploadedFile> $files */
    private static function keep(array $files): ?array
    {
        $out = [];
        foreach (array_slice($files, 0, 5) as $one) {
            $kind = strtolower($one->getClientOriginalExtension() ?: 'txt');
            $path = $one->storeAs('desk', Str::ulid().'.'.(in_array($kind, explode(',', self::KINDS), true) ? $kind : 'txt'));
            $path && $out[] = ['path' => $path, 'name' => mb_substr(basename($one->getClientOriginalName()), -120), 'mime' => (string) $one->getMimeType(), 'size' => (int) $one->getSize()];
        }

        return $out ? ['files' => $out] : null;
    }

    private static function mail(string $to, ?string $language, DeskMail $mail): void
    {
        config('settings.mail_disable') || Mail::to($to)->queue($language ? $mail->locale($language) : $mail);
    }

    /** By mail to the one who wrote, in the language they wrote in. */
    private static function told(Matter $matter, string $what, string $text): void
    {
        if (! $to = $matter->mail()) {
            return;
        }
        $was = app()->getLocale();
        app()->setLocale($matter->language ?: $was);
        try {
            // The words were put together in the language of the team.
            $text = match (true) {
                $what === 'got' => __('bxdesk::t.got_'.$matter->kind),
                $what === 'end' && $matter->result !== null => trim(__("bxdesk::t.r_$matter->result")."\n\n".implode("\n", array_slice(explode("\n\n", $text, 2), 1))),
                default => $text,
            };
            self::mail($to, $matter->language, new DeskMail(__("bxdesk::t.mail_$what", ['code' => $matter->code]), $text, $matter->link(), __('bxdesk::t.mail_go')));
        } catch (\Throwable $e) {
            report($e);
        } finally {
            app()->setLocale($was);
        }
    }

    /** To the customer: by mail and with the bell of the shop. */
    private static function warn(Matter $matter, \Closure $title, \Closure $text): void
    {
        if (! $user = $matter->customer) {
            return;
        }
        $language = self::tongue($user);
        [$title, $text, $go] = self::in($language, fn (): array => [$title(), $text(), __('bxdesk::t.mail_go')]);
        rescue(fn () => self::mail($user->email, $language, new DeskMail($title, $text, route('bxdesk.mine', $matter->code), $go)));
        rescue(fn () => Notification::create(['user_id' => $user->id, 'title' => mb_substr($title, 0, 190), 'body' => mb_substr($text, 0, 200), 'url' => route('bxdesk.mine', $matter->code)]));
    }
}
