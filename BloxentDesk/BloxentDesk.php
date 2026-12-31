<?php

namespace Paymenter\Extensions\Others\BloxentDesk;

use App\Admin\Resources\ServiceResource\Pages\EditService;
use App\Admin\Resources\TicketResource\Pages\EditTicket;
use App\Admin\Resources\UserResource\Pages\EditUser;
use App\Attributes\ExtensionMeta;
use App\Classes\Extension\Extension;
use App\Helpers\ExtensionHelper;
use App\Livewire\Dashboard;
use App\Livewire\Services\Show;
use App\Models\Service;
use App\Models\User;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentDesk\Admin\Beside;
use Paymenter\Extensions\Others\BloxentDesk\Livewire\Asked;
use Paymenter\Extensions\Others\BloxentDesk\Livewire\Follow;
use Paymenter\Extensions\Others\BloxentDesk\Livewire\Write;
use Paymenter\Extensions\Others\BloxentDesk\Models\Label;
use Paymenter\Extensions\Others\BloxentDesk\Models\Line;
use Paymenter\Extensions\Others\BloxentDesk\Models\Matter;
use Paymenter\Extensions\Others\BloxentDesk\Models\Note;
use Paymenter\Extensions\Others\BloxentDesk\Models\Topic;

use function Livewire\on;

#[ExtensionMeta(
    name: 'Desk',
    description: 'A contact page, reports that find the server they are about by themselves, and notes, labels and things to do for your team.',
    version: '1.0.1',
    author: 'Bloxent by Zrzur',
    url: 'https://github.com/bloxent/paymenter-desk',
    icon: 'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAxMjggMTI4IiBmaWxsPSJub25lIj48cmVjdCB4PSIyNiIgeT0iMTAiIHdpZHRoPSI3NiIgaGVpZ2h0PSI2NiIgcng9IjExIiBmaWxsPSIjRUFFNkZDIi8+PHJlY3QgeD0iNDAiIHk9IjI2IiB3aWR0aD0iMzQiIGhlaWdodD0iOCIgcng9IjQiIGZpbGw9IiNGMkFCNjIiLz48cmVjdCB4PSI0MCIgeT0iNDIiIHdpZHRoPSI0OCIgaGVpZ2h0PSI4IiByeD0iNCIgZmlsbD0iI0Q5OEIzRiIvPjxwYXRoIGQ9Ik0xMCA2MmExMCAxMCAwIDAgMSAxMC0xMEgzOGE4IDggMCAwIDEgOCA3QzQ4IDY4IDU0IDczIDY0IDczUzgwIDY4IDgyIDU5YTggOCAwIDAgMSA4LTdIMTA4YTEwIDEwIDAgMCAxIDEwIDEwVjEwMmExNiAxNiAwIDAgMS0xNiAxNkgyNkExNiAxNiAwIDAgMSAxMCAxMDJaIiBmaWxsPSIjOEU4N0UwIi8+PHJlY3QgeD0iMjYiIHk9IjkyIiB3aWR0aD0iNzYiIGhlaWdodD0iOSIgcng9IjQuNSIgZmlsbD0iIzU3NTE5OSIvPjwvc3ZnPgo=',
)]
class BloxentDesk extends Extension
{
    private const string PATH = 'extensions/Others/BloxentDesk/database/migrations';

    public function getConfig($values = []): array
    {
        $text = fn (string $name, string $label, string $hint = '', string $place = ''): array => ['name' => $name, 'type' => 'text', 'label' => $label, 'required' => false] + array_filter(['description' => $hint, 'placeholder' => $place]);
        $tick = fn (string $name, string $label, bool $is, string $hint = ''): array => ['name' => $name, 'type' => 'checkbox', 'label' => $label, 'default' => $is, 'required' => false] + array_filter(['description' => $hint]);

        return [
            $tick('contact', 'Page Contact', true, 'At /contact. Customers get a ticket, everybody else a case they follow by a link.'),
            $tick('report', 'Page for reports', true, 'At /report. For phishing, attacks, copyright and other things that run on your servers.'),
            $tick('menu', 'Show Contact in the menu', true),
            $tick('nameless', 'Reports without a name', true, 'Who gives no address follows the case only by the link.'),
            $text('mail', 'Tell this address about every new case', '', 'abuse@example.com'),
            $text('address', 'Address of your company', 'Shown on the page Contact. Lines are separated by commas.', 'Kiesel Hosting, Main Street 1, 1010 Vienna'),
            $text('phone', 'Phone', '', '+43 1 234567'),
            $text('write', 'Email shown on the page', '', 'hello@example.com'),
            $text('hours', 'When you answer', '', 'Monday to Friday, 9:00 to 17:00'),
            $text('privacy', 'Address of your privacy page', '', '/privacy'),
            $text('security', 'For people who find a hole in your shop', 'An email or a page with https. It is written into /.well-known/security.txt, the place where such people look.', 'security@example.com'),
            $tick('door', 'Take reports from programs', false, 'They send them to /report/send. How it looks stands in the README.'),
            $tick('morning', 'Every morning by email what is to do today', true, 'To each of the team who has something on their list.'),
            ['name' => 'keep', 'type' => 'number', 'label' => 'Delete finished cases after so many days', 'default' => 730, 'required' => false],
        ];
    }

    public function boot(): void
    {
        foreach (['contact', 'report', 'menu', 'nameless', 'mail', 'address', 'phone', 'write', 'hours', 'privacy', 'security', 'door', 'morning', 'keep'] as $key) {
            Cases::$is[$key] = $this->config($key);
        }
        foreach (['contact', 'report', 'menu', 'nameless', 'morning'] as $key) {
            Cases::$is[$key] = (bool) (Cases::$is[$key] ?? true);
        }
        View::addNamespace('bxdesk', __DIR__.'/resources/views');
        Lang::addNamespace('bxdesk', __DIR__.'/lang');
        foreach (['write' => Write::class, 'follow' => Follow::class, 'asked' => Asked::class, 'beside' => Beside::class] as $name => $one) {
            Livewire::component("bxdesk.$name", $one);
        }
        foreach ([Topic::class, Matter::class, Label::class] as $one) {
            Gate::policy($one, DeskPolicy::class);
        }
        Event::listen('permissions', fn (): array => ['admin.bxdesk.view' => 'Read cases and reports', 'admin.bxdesk.update' => 'Answer cases, pause services because of them, change topics and labels', 'admin.bxdesk.notes' => 'Notes and labels on customers, and the list of things to do']);

        Route::middleware('web')->group(function (): void {
            Cases::$is['contact'] && Route::get('/contact', Write::class)->defaults('kind', 'contact')->name('bxdesk.contact');
            Cases::$is['report'] && Route::get('/report', Write::class)->defaults('kind', 'report')->name('bxdesk.report');
            Route::get('/case/{code}/{key}', Follow::class)->where(['code' => '[A-Z0-9]{7}', 'key' => '[A-Za-z0-9]{40}'])->middleware('throttle:60,1')->name('bxdesk.case');
            Route::get('/cases/{code}', Follow::class)->where('code', '[A-Z0-9]{7}')->middleware('auth')->name('bxdesk.mine');
            Route::get('/case-file/{line}/{number}', [Door::class, 'file'])->whereNumber(['line', 'number'])->name('bxdesk.file');
        });
        Route::get('/.well-known/security.txt', [Door::class, 'security'])->middleware('throttle:60,1');
        Route::post('/report/send', [Door::class, 'send'])->middleware('throttle:30,60')->name('bxdesk.send');

        Event::listen('navigation', fn (): ?array => Cases::$is['menu'] && Cases::$is['contact'] ? ['name' => __('bxdesk::t.title_contact'), 'url' => route('bxdesk.contact'), 'icon' => 'ri-mail-send', 'priority' => 80] : null);
// What we ask somebody stands on top, on the dashboard and on the page of the service it is about, in every theme.
        on('render', function ($component): ?\Closure {
            if (! Auth::check() || ! ($component instanceof Dashboard || $component instanceof Show)) {
                return null;
            }
            $service = $component instanceof Show ? (int) $component->service->id : null;

            return Asked::rows($service)->exists() ? function (string $html, callable $replace) use ($service): void {
                if (preg_match('/^\s*<[a-z][^>]*>/i', $html, $start)) {
                    $replace($start[0].view('bxdesk::on-page', ['service' => $service])->render().substr($html, strlen($start[0])));
                }
            } : null;
        });

        Event::listen('eloquent.updated: '.Service::class, fn (Service $service) => Cases::changed($service));

        // Notes, labels and tasks stand where the team already is: on the page of a person, a ticket or a service.
        foreach (['user' => EditUser::class, 'ticket' => EditTicket::class, 'service' => EditService::class] as $kind => $page) {
            FilamentView::registerRenderHook(PanelsRenderHook::PAGE_START, function () use ($kind): string {
                $id = request()->route('record');
                $id = $id instanceof \Illuminate\Database\Eloquent\Model ? $id->getKey() : $id;

                return Beside::may() && is_scalar($id) && ctype_digit((string) $id) ? Blade::render('@livewire("bxdesk.beside", ["kind" => $kind, "id" => $id])', ['kind' => $kind, 'id' => (int) $id]) : '';
            }, scopes: $page);
        }

        Event::listen('bxguard.data', fn (User $user): array => [
            'cases' => Matter::with('lines')->where('user_id', $user->id)->orWhere('customer_id', $user->id)->get()->map(function (Matter $one) use ($user): array {
                $side = $one->user_id === $user->id ? 'writer' : 'customer';

                return ['case' => $one->code, 'since' => (string) $one->created_at, 'lines' => $one->lines->filter->isFor($side)->filter(fn (Line $line): bool => $line->who !== 'word')->map(fn (Line $line): array => ['from' => $line->who, 'text' => $line->text, 'at' => (string) $line->created_at])->values()->all()];
            })->all(),
            'notes' => Note::where('user_id', $user->id)->get()->map(fn (Note $one): array => ['text' => $one->text, 'at' => (string) $one->created_at])->all(),
        ]);
        Event::listen('bxguard.forget', function (User $user): void {
            Matter::where('user_id', $user->id)->get()->each(fn (Matter $one) => Cases::drop($one));
            Note::where('user_id', $user->id)->delete();
            // What was asked of them and what they said. The report itself belongs to somebody else.
            Line::whereIn('matter_id', Matter::where('customer_id', $user->id)->select('id'))->where(fn ($q) => $q->where('who', 'customer')->orWhere('to', 'customer'))->delete();
        });

        if (app()->runningInConsole()) {
            Schedule::call(fn () => Cases::tick())->name('bxdesk-tick')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
            Schedule::call(fn () => Cases::forget())->name('bxdesk-forget')->dailyAt('04:50')->onOneServer();
            Cases::$is['morning'] && Schedule::call(fn () => Cases::morning())->name('bxdesk-morning')->dailyAt('07:00')->timezone((string) config('app.timezone'))->onOneServer();
        }
    }

    public function installed(): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function upgraded($old = null): void
    {
        ExtensionHelper::runMigrations(self::PATH);
    }

    public function uninstalled(): void
    {
        Matter::whereNotNull('paused_at')->whereNull('released_at')->get()->each(fn (Matter $one) => rescue(fn () => Cases::release($one, null)));
        Storage::deleteDirectory('desk');
        ExtensionHelper::rollbackMigrations(self::PATH);
    }
}
