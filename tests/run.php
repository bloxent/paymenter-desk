<?php
// tests/run.php: runs in a Paymenter with this extension in place, everything is rolled back at the end. Started by tests/run.sh.
chdir('/app');
require '/app/vendor/autoload.php';
require '/tmp/bx-assert.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Jobs\Server\{SuspendJob, UnsuspendJob};
use App\Models\{Category, Currency, Invoice, Order, Product, Role, Service, Ticket, User};
use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\{Auth, Bus, Cache, DB, Event, Mail, Notification, RateLimiter, Schema, Storage};
use Illuminate\Support\{Once, Str};
use Livewire\Livewire;
use Paymenter\Extensions\Others\BloxentDesk\{Cases, DeskMail, Door, Finder};
use Paymenter\Extensions\Others\BloxentDesk\Admin\Beside;
use Paymenter\Extensions\Others\BloxentDesk\Admin\Pages\{Board, Year};
use Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\LabelResource\Pages\ManageLabels;
use Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\TaskResource\Pages\ManageTasks;
use Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\TopicResource\Pages\ManageTopics;
use Paymenter\Extensions\Others\BloxentDesk\Livewire\{Asked, Follow, Write};
use Paymenter\Extensions\Others\BloxentDesk\Models\{Label, Line, Matter, Note, Task, Topic};

$good = $bad = 0;
function is(string $what, mixed $want, mixed $got): void
{
    global $good, $bad;
    if ($want === $got) { $good++; return; }
    $bad++; echo "WRONG  $what\n       want ".json_encode($want, 320)."\n       got  ".Str::limit(json_encode($got, 320), 500)."\n";
}
function has(string $what, string $needle, string $in, bool $want = true): void { is($what, $want, str_contains(html_entity_decode($in, ENT_QUOTES), $needle)); }

if (! Schema::hasTable('ext_bloxent_desk_cases')) { echo "Turn the extension on first.\n"; exit(1); }
$app->instance('db.transactions', $tm = new Illuminate\Foundation\Testing\DatabaseTransactionsManager([DB::getDefaultConnection()])); DB::connection()->setTransactionManager($tm);
DB::beginTransaction();
// What waits for the end of a request runs once, not again with every next one.
$end = fn () => (function () { [$all, $this->terminatingCallbacks] = [$this->terminatingCallbacks, []]; foreach ($all as $one) $this->call($one); })->call(app());
Event::listen(Illuminate\Foundation\Events\Terminating::class, $end);
try {
    Mail::fake(); Bus::fake([SuspendJob::class, UnsuspendJob::class]); Storage::fake(config('filesystems.default')); Cache::setDefaultDriver('array'); config(['cache.limiter' => 'array', 'settings.captcha' => 'disabled', 'settings.tickets_disabled' => false, 'settings.mail_disable' => false, 'settings.mail_must_verify' => false, 'settings.app_language' => 'en']);
    foreach ([Matter::class, Label::class, Note::class, Task::class] as $one) { $one::query()->delete(); }
    Cases::$is = ['contact' => true, 'report' => true, 'nameless' => true, 'mail' => 'abuse@example.com', 'keep' => 730, 'address' => 'Kiesel Hosting, Main Street 1, 1010 Vienna', 'phone' => '+43 1 234567', 'write' => 'hello@example.com', 'privacy' => '/privacy', 'security' => 'security@example.com', 'door' => false, 'morning' => true, 'menu' => true, 'hours' => '9 to 5'];
    Finder::$dns = fn (string $host): array => ['play.kiesel.example' => [['ip' => '198.51.100.7', 'port' => 25570]], 'web.kiesel.example' => [['ip' => '203.0.113.50', 'port' => null]]][$host] ?? [];
    $code = Currency::first()->code; config(['settings.default_currency' => $code]);
    $cat = Category::create(['name' => 'T', 'slug' => 't-'.Str::lower(Str::random(6))]);
    $product = tap(Product::create(['name' => 'Oak', 'slug' => 'b-'.Str::lower(Str::random(8)), 'category_id' => $cat->id]), fn ($p) => $p->plans()->create(['name' => 'm', 'type' => 'recurring', 'billing_period' => 1, 'billing_unit' => 'month'])->prices()->create(['price' => 5, 'currency_code' => $code]));
    $person = fn (?int $role = null, string $name = 'Anna') => tap(User::withoutEvents(fn () => User::create(['first_name' => $name, 'last_name' => 'Lang', 'email' => strtolower(Str::random(12)).'@example.com', 'password' => 'x', 'role_id' => $role])), fn ($u) => DB::table('users')->where('id', $u->id)->update(['email_verified_at' => now(), 'created_at' => now()->subDays(100)]))->fresh();
    $service = fn (User $u, string $status = 'active', $ends = null) => Order::create(['user_id' => $u->id, 'currency_code' => $code])->services()->create(['user_id' => $u->id, 'product_id' => $product->id, 'plan_id' => $product->plans()->first()->id, 'status' => $status, 'quantity' => 1, 'price' => 5, 'currency_code' => $code, 'expires_at' => $ends ?? now()->addDays(20)])->fresh();
    $as = function (?User $u): void { Once::flush(); session()->flush(); $u ? Auth::login($u) : Auth::logout(); Once::flush(); };
    $role = fn (array $may) => Role::create(['name' => 'R'.Str::random(5), 'permissions' => $may])->id;
    $chief = $person($role(['*']), 'Chief'); $reads = $person($role(['admin.bxdesk.view']), 'Reads'); $notes = $person($role(['admin.bxdesk.notes']), 'Notes');
    $topic = fn (string $kind, string $c) => Topic::where('kind', $kind)->where('code', $c)->first();
    $mails = fn (?string $to = null) => Mail::queued(DeskMail::class, fn ($m) => $to === null || $m->hasTo($to));
    $body = fn (string $to): string => $mails($to)->map(fn ($m) => $m->subject.' '.$m->render())->implode(' ');
    $open = fn (string $about, string $kind = 'phishing', array $more = []) => Cases::open(['kind' => 'report', 'topic' => $topic('report', $kind), 'about' => $about, 'text' => 'It asks people for their password.'] + $more);
    app()->forgetInstance(Illuminate\Cache\RateLimiter::class); app()->instance(Illuminate\Cache\RateLimiter::class, new Illuminate\Cache\RateLimiter(Cache::store('array'))); RateLimiter::clearResolvedInstance(Illuminate\Cache\RateLimiter::class); // counts nothing in the real cache
    $code2 = fn ($page): int => (function () use ($page) { foreach ([200, 403, 404] as $n) { try { $page->assertStatus($n); return $n; } catch (Throwable) {} } return 0; })();

    // Reading what somebody typed.
    $r = fn (string $t) => array_map(fn ($o) => $o['value'].($o['port'] ? ':'.$o['port'] : ''), Finder::read($t));
    foreach ([['https://Bad.Example/login?x=1', ['bad.example']], ['hxxps://bad[.]example/a', ['bad.example']], ['hxxp://198.51.100[.]7[:]8080/', ['198.51.100.7:8080']], ['198.51.100.7:25565', ['198.51.100.7:25565']], ['[2001:DB8::1]:443', ['2001:db8::1:443']], ['2001:db8:0:0::1', ['2001:db8::1']], ['mc.kiesel.example:25570', ['mc.kiesel.example:25570']], ['write to me@example.com please', []], ['Look at index.php and server.log', []], ['It is bad.', []], ['999.1.1.1', []], ['bad(dot)example', ['bad.example']], ['https://user:pw@bad.example/', ['bad.example']], ['bücher.example', ['xn--bcher-kva.example']], ['1.2.3.4 1.2.3.4', ['1.2.3.4']], ['bad.example:99999', ['bad.example']], ['', []]] as [$t, $want]) is("reads $t", $want, $r($t));
    is('one key for the same', Finder::key('https://www.bad.example/a'), Finder::key('hxxp://bad[.]example/b')); is('no key', null, Finder::key('your server'));
    is('nets', [true, true, false, true, false, false], [Finder::within('1.2.3.4', '1.2.3.4/24'), Finder::within('2001:db8::5', '2001:db8::1/64'), Finder::within('1.2.3.5', '1.2.3.4/24'), Finder::within('2001:db8:0:1:ff::1', '2001:db8:0:1::/64'), Finder::within('2001:db8:0:2::1', '2001:db8:0:1::/64'), Finder::within('x', '1.2.3.4')]);

    // Finding the service.
    $a = $person(); $b = $person(); $sa = $service($a); $sb = $service($b);
    $link = fn (Service $s, string $address) => DB::table('ext_bxbridge_links')->insert(array_filter(['service_id' => $s->id, 'there' => json_encode(['address' => $address]), 'created_at' => now(), 'updated_at' => now()] + collect(Schema::getColumns('ext_bxbridge_links'))->reject(fn ($c) => $c['nullable'] || $c['auto_increment'] || $c['default'] !== null || in_array($c['name'], ['service_id', 'there', 'created_at', 'updated_at']))->mapWithKeys(fn ($c) => [$c['name'] => match (true) { str_contains($c['type'], 'int') => random_int(1000000, 9000000), str_contains($c['type'], 'date') => now(), $c['type_name'] === 'longtext' || $c['type_name'] === 'json' => '{}', default => 'ready' }])->all()));
    $bridge = Schema::hasTable('ext_bxbridge_links') && class_exists('Paymenter\Extensions\Servers\BloxentBridge\Models\Link');
    if ($bridge) {
        Schema::disableForeignKeyConstraints(); $link($sa, '198.51.100.7:25565'); $link($sb, '198.51.100.7:25570'); Schema::enableForeignKeyConstraints();
        is('the port tells', $sa->id, Finder::sure(Finder::find('198.51.100.7:25565'))); is('without the port both are asked about', [null, 2], [Finder::sure($f = Finder::find('198.51.100.7')), count($f)]);
        is('wrong port', [], Finder::find('198.51.100.7:1')); is('by its name and SRV', $sb->id, Finder::sure(Finder::find('play.kiesel.example'))); is('not a longer address', [], Finder::find('98.51.100.7:25565'));
    }
    $sa->properties()->create(['key' => 'domain', 'name' => 'Domain', 'value' => 'shop.example']);
    is('a domain written down', $sa->id, Finder::sure(Finder::find('https://www.shop.example/login'))); is('somebody else\'s name', [], Finder::find('https://myshop.example'));
    if (Schema::hasTable('ext_bxmachines_machines') && class_exists('Paymenter\Extensions\Servers\BloxentMachines\Models\Machine')) {
        DB::table('ext_bxmachines_machines')->insert(['service_id' => $sb->id, 'state' => 'ready', 'what' => '{}', 'places' => json_encode(['203.0.113.50', '2001:db8:7:7::1']), 'created_at' => now(), 'updated_at' => now()]);
        is('a machine', $sb->id, Finder::sure(Finder::find('203.0.113.50'))); is('by its name', $sb->id, Finder::sure(Finder::find('web.kiesel.example'))); is('in the same net only offered', [null, 1], [Finder::sure($f = Finder::find('2001:db8:7:7::9')), count($f)]);
    }
    $old = $service($a, 'cancelled'); $old->properties()->create(['key' => 'domain', 'name' => 'Domain', 'value' => 'gone.example']); is('what is over is not found', [], Finder::find('gone.example'));
    is('a DNS that breaks', [], (function () { $was = Finder::$dns; Finder::$dns = fn () => throw new Exception('no'); try { return Finder::find('nowhere.example'); } finally { Finder::$dns = $was; } })());

    // The page Contact.
    $as(null); $t = Livewire::withCookies(['cart' => 'none'])->test(Write::class, ['kind' => 'contact']); has('the page', 'Contact', $t->html()); has('address of the company', 'Main Street 1', $t->html()); has('phone', 'tel:+431234567', $t->html()); has('to the reports', '/report', $t->html()); has('no report field', 'Where is it?', $t->html(), false);
    $t->call('send'); is('what is missing', ['email', 'name', 'subject', 'text', 'topic'], collect($t->errors()->keys())->sort()->values()->all());
    $fill = fn ($t, array $with) => array_reduce(array_keys($with), fn ($t, $k) => $t->set($k, $with[$k]), $t);
    $fill($t, ['topic' => $topic('contact', 'before')->id, 'name' => 'Nora', 'email' => 'Nora@Example.com', 'subject' => 'Is it for me?', 'text' => 'I would like to know <b>more</b>.']);
    $later = fn ($t) => (function () use ($t) { Illuminate\Support\Carbon::setTestNow(now()->addSeconds(5)); $t->call('send'); Illuminate\Support\Carbon::setTestNow(); return $t; })();
    $later($t); $m = Matter::latest('id')->first(); is('a case', ['contact', 'new', 'nora@example.com', 'Nora'], [$m?->kind, $m?->state, $m?->email, $m?->name]); has('the link', $m->link(), $t->html()); is('mail to them and to us', [1, 1], [$mails('nora@example.com')->count(), $mails('abuse@example.com')->count()]); has('link by mail', $m->link(), $body('nora@example.com'));
    $n = Matter::count(); $t = Livewire::test(Write::class, ['kind' => 'contact']); $fill($t, ['topic' => $topic('contact', 'before')->id, 'name' => 'Bot', 'email' => 'bot@example.com', 'subject' => 'x', 'text' => 'Buy my things now', 'website' => 'https://spam.example']); $later($t); is('a program fills the hidden field', [$n, true], [Matter::count(), str_contains($t->html(), 'Thank you')]);
    $t = Livewire::test(Write::class, ['kind' => 'contact']); $fill($t, ['topic' => $topic('report', 'spam')->id, 'name' => 'N', 'email' => 'n@example.com', 'subject' => 'x', 'text' => 'Something longer']); $later($t); is('a topic of the other page', ['topic'], $t->errors()->keys());
    try { Livewire::test(Write::class, ['kind' => 'contact'])->set('kind', 'report'); is('the kind is locked', 1, 0); } catch (Throwable $e) { is('the kind is locked', true, str_contains($e::class, 'Locked')); }
    $as($a); $t = Livewire::test(Write::class, ['kind' => 'contact']); has('no name asked', 'Your name', $t->html(), false); $fill($t, ['topic' => $topic('contact', 'help')->id, 'subject' => 'It stopped', 'text' => 'My server does not start.', 'files' => [UploadedFile::fake()->image('a.png')]]); try { $later($t); } catch (Throwable $e) { is('ticket', '', $e->getMessage()); } $ticket = Ticket::where('user_id', $a->id)->latest('id')->first();
    is('customers get a ticket', ['It stopped', 1, $n], [$ticket?->subject, $ticket?->messages()->count(), Matter::count()]); has('and go there', '/tickets/', (string) ($t->effects['redirect'] ?? ''));
    config(['settings.tickets_disabled' => true]); $t = Livewire::test(Write::class, ['kind' => 'contact']); $fill($t, ['topic' => $topic('contact', 'help')->id, 'subject' => 'Again', 'text' => 'My server does not start.']); $later($t); is('no tickets, then a case', [$a->id, null], [($m2 = Matter::latest('id')->first())->user_id, $m2->email]); config(['settings.tickets_disabled' => false]);

    // The page for reports.
    $as(null); RateLimiter::clear('bxdesk:127.0.0.1'); Mail::fake(); $t = Livewire::test(Write::class, ['kind' => 'report']); has('what happens', 'What happens then', $t->html()); $t->set('topic', $topic('report', 'phishing')->id); has('a hint for it', 'The full link helps most', $t->html());
    $fill($t, ['about' => 'hxxps://www.shop[.]example/login', 'text' => 'It copies my bank.']); $later($t); is('has to be true', ['true'], $t->errors()->keys()); $t->set('true', true); $later($t); $m = Matter::latest('id')->first();
    is('without a name', [null, null, 'shop.example', true], [$m->name, $m->email, $m->about_key, $m->urgent]); has('only the link', 'Keep this link', $t->html()); is('no mail to nobody', 1, $mails()->count());
    Cases::look($m); $m->refresh(); is('found by itself', [$sa->id, $a->id], [$m->service_id, $m->customer_id]); is('the customer was not told', 0, $mails($a->email)->count());
    Cases::$is['nameless'] = false; $t = Livewire::test(Write::class, ['kind' => 'report'])->call('send'); is('name wanted', true, $t->errors()->has('email')); Cases::$is['nameless'] = true;
    RateLimiter::clear('bxdesk:127.0.0.1'); foreach (range(1, 5) as $x) RateLimiter::hit('bxdesk:127.0.0.1', 3600); $t = Livewire::test(Write::class, ['kind' => 'report']); $fill($t, ['topic' => $topic('report', 'spam')->id, 'about' => '1.2.3.4', 'text' => 'Something longer', 'true' => true]); $later($t); has('slow down', 'a lot at once', $t->html()); RateLimiter::clear('bxdesk:127.0.0.1');
    $twin = $open('https://shop.example/other', 'phishing', ['name' => 'Tom', 'email' => 'tom@example.com']); is('the same is joined', $m->id, $twin->main_id); is('and written down', 'same', $m->lines()->latest('id')->value('text')); is('other addresses are not', null, $open('https://else.example')->main_id);

    // Sides: nobody sees the other one.
    is('key opens', ['writer', null, null], [Door::side($m, $m->key), Door::side($m, 'x'), Door::side($m, '')]); $as($a); is('the customer sees nothing before we ask', null, Door::side($m, null));
    $as($chief); $board = Livewire::test(Board::class)->call('pick', $m->id); has('the case', 'hxxps://www.shop[.]example/login', $board->html()); has('why', 'The service with the name shop.example', $board->html()); has('reported twice', 'Reported 2 times', $board->html()); has('nothing to click in a report', 'href="https://shop', $board->html(), false);
    is('hours of the topic', ['24', true], [$board->get('hours'), $board->get('pauses')]); $board->call('whom', 'customer'); has('a letter to start from', 'somebody told us about a problem with', $board->get('text')); $board->call('whom', 'writer'); is('goes again', '', $board->get('text'));
    Mail::fake(); $board->call('whom', 'customer')->set('text', 'Please remove the page.')->set('hours', '24')->call('send'); $m->refresh(); is('asked', ['customer', true, true, $chief->id], [$m->state, $m->asked, $m->pauses, $m->staff_id]); is('24 hours', 24, (int) round(now()->diffInHours($m->due_at)));
    has('mail to the customer', 'Without an answer the service is paused', $body($a->email)); has('nothing of who reported', 'tom@example', $body($a->email).' '.$body($a->email), false); is('and the bell', 1, DB::table('notifications')->where('user_id', $a->id)->where('url', 'like', '%'.$m->code)->count());
    $as($a); $page = Livewire::test(Follow::class, ['code' => $m->code]); has('reads what we wrote', 'Please remove the page.', $page->html()); has('not what was reported', 'copies my bank', $page->html(), false); has('nor the twin', 'Somebody else', $page->html(), false); has('nor the address with a key', $m->key, $page->html(), false); has('box on the dashboard', $m->code, Livewire::test(App\Livewire\Dashboard::class)->html()); has('and on the service', $m->code, Livewire::test(App\Livewire\Services\Show::class, ['service' => $sa])->html()); has('not on another', $m->code, Livewire::test(App\Livewire\Services\Show::class, ['service' => $service($a)])->html(), false);
    $as($b); is('somebody else', null, Door::side($m, null)); try { Livewire::test(Follow::class, ['code' => $m->code])->assertStatus(404); is('and no page', 1, 1); } catch (Throwable $e) { is('and no page', true, str_contains($e::class, 'NotFound')); }
    $as($a); $page = Livewire::test(Follow::class, ['code' => $m->code])->set('text', 'It was hacked, I removed it.')->set('files', [UploadedFile::fake()->create('log.txt', 4)])->call('send'); $m->refresh(); is('answered in time', ['ours', null, false], [$m->state, $m->due_at, $m->pauses]);
    $as(null); $seen = Livewire::test(Follow::class, ['code' => $m->code, 'key' => $m->key]); has('the writer reads their words', 'copies my bank', $seen->html()); has('not those of the customer', 'I removed it', $seen->html(), false); has('nor our letter', 'Please remove the page', $seen->html(), false); has('nor the name', 'Anna', $seen->html(), false);
    $file = $m->lines()->where('who', 'customer')->first(); $door = fn (Line $l, string $key = '') => (function () use ($l, $key) { try { return (new Door)->file(Request::create('/x', 'GET', ['key' => $key]), $l, 0)->getStatusCode(); } catch (Throwable $e) { return method_exists($e, 'getStatusCode') ? $e->getStatusCode() : $e->getMessage(); } })();
    is('files too', [404, 404], [$door($file, $m->key), $door($file)]); $as($a); is('own file', 200, $door($file)); $as($chief); is('team', 200, $door($file)); $as($notes); is('not everybody of the team', 404, $door($file));

    // Answers, results.
    $as($chief); Mail::fake(); $board = Livewire::test(Board::class)->call('pick', $m->id)->set('text', 'We are on it.')->call('send'); is('both who reported get it', [1, 1], [$m->lines()->where('text', 'We are on it.')->count(), $twin->lines()->where('text', 'We are on it.')->count()]); is('by mail who has one', 1, $mails('tom@example.com')->count());
    $board->call('whom', 'note')->set('text', 'Known already.')->call('send'); $as(null); has('notes stay inside', 'Known already', Livewire::test(Follow::class, ['code' => $m->code, 'key' => $m->key])->html(), false);
    $as($chief); $board = Livewire::test(Board::class)->call('pick', $m->id)->set('step', 'finish')->call('finish'); is('needs a result', ['result'], $board->errors()->keys()); Mail::fake(); $board->set('result', 'removed')->set('writer', 'Thank you.')->set('customer', 'All good.')->call('finish'); $m->refresh(); $twin->refresh();
    is('over, both', ['closed', 'removed', 'closed', 'removed'], [$m->state, $m->result, $twin->state, $twin->result]); has('who reported gets to know', 'It was removed.', $body('tom@example.com')); has('and the last word', 'Thank you.', $body('tom@example.com')); has('the customer too', 'All good.', $body($a->email)); has('not the word for the other', 'Thank you.', $body($a->email), false);
    $as($a); Livewire::test(Follow::class, ['code' => $m->code])->set('text', 'I still disagree.')->call('send'); $m->refresh(); is('does not agree', ['ours', true], [$m->state, $m->objects]);

    // Pausing: a paid bill does not wake it.
    $c = $person(); $sc = $service($c); $p = $open('nothing.example', 'malware'); Cases::about($p, $sc); Mail::fake(); Bus::fake([SuspendJob::class, UnsuspendJob::class]); is('pause', true, Cases::pause($p->fresh(), $chief, 'It spreads a virus.')); $p->refresh();
    is('rests', ['suspended', true], [$sc->fresh()->status, $p->holds()]); has('why, who and how to object', 'A person of our team decided it.', $body($c->email)); has('days to object', '180 days', $body($c->email)); is('not twice', false, Cases::pause($p, $chief, 'x'));
    $sc->fresh()->update(['status' => 'active']); is('woken by a bill, sleeps again', 'suspended', $sc->fresh()->status); is('written down', 'woke', $p->lines()->latest('id')->value('text')); Cases::about($p, $sb); is('the service stays while it rests', $sc->id, $p->fresh()->service_id);
    $q = $open('two.example', 'malware'); Cases::about($q, $sc); Cases::pause($q->fresh(), $chief, 'Second.'); Cases::release($p->fresh(), $chief); is('another case still holds it', 'suspended', $sc->fresh()->status); Cases::release($q->fresh(), $chief); is('now it runs', 'active', $sc->fresh()->status);
    $late = $service($c, 'active', now()->subDays(5)); $q = $open('three.example'); Cases::about($q, $late); Cases::pause($q->fresh(), $chief, 'Why.'); Cases::release($q->fresh(), $chief); is('not paid stays paused', 'suspended', $late->fresh()->status);
    $q = $open('four.example'); Cases::about($q, $sc); Cases::ask($q->fresh(), $chief, 'Remove it.', 1, true); Cases::tick(); is('not yet', 'customer', $q->fresh()->state); DB::table('ext_bloxent_desk_cases')->where('id', $q->id)->update(['due_at' => now()->subMinute()]); Mail::fake(); Cases::tick(); $q->refresh();
    is('time is over', ['ours', true, 'suspended'], [$q->state, $q->holds(), $sc->fresh()->status]); has('it says that a program did it', 'the program did it by itself', $body($c->email)); Cases::tick(); is('only once', 1, $q->lines()->where('text', 'paused')->count()); Cases::finish($q, $chief, 'paused', '', ''); has('stays', 'The service stays paused.', $body($c->email)); is('finished and still held', true, $q->fresh()->holds()); Cases::release($q->fresh(), $chief);
    $q = $open('five.example'); Cases::about($q, $sc); Cases::ask($q->fresh(), $chief, 'Remove it.', 5, true); Cases::reply($q->fresh(), 'writer', 'It is still there.', null); is('more from who reported does not end the time', ['customer', true, true], [$q->fresh()->state, $q->fresh()->pauses, $q->fresh()->due_at !== null]);
    is('cancelled ones are not touched', false, (function () use ($open, $old, $chief) { $x = $open('six.example'); Cases::about($x, $old); return Cases::pause($x->fresh(), $chief, 'x'); })());

    // Rights.
    $as($reads); has('may read', 'Choose a case', Livewire::test(Board::class)->html()); $board = Livewire::test(Board::class)->call('pick', $m->id); has('no buttons', 'wire:click="spam"', $board->html(), false);
    foreach (['take', 'send', 'pause', 'release', 'finish', 'again', 'spam', 'ticket', 'look', 'urgent'] as $do) { $x = Livewire::test(Board::class)->call('pick', $m->id)->call($do); is("not allowed: $do", 403, $code2($x)); } $x = Livewire::test(Board::class)->call('pick', $m->id)->call('about', $sb->id); is('not allowed: about', 403, $code2($x));
    $as($notes); is('pages', [false, false, true], [Board::canAccess(), Year::canAccess(), Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\TaskResource::canViewAny()]); $as($reads); is('no notes', [false, false], [Beside::may(), Paymenter\Extensions\Others\BloxentDesk\Admin\Resources\TaskResource::canViewAny()]); $as($a); is('customers', [false, false], [Board::canAccess(), Beside::may()]);

    // A ticket of it, spam, finding.
    $as($chief); $x = Cases::open(['kind' => 'contact', 'topic' => $topic('contact', 'bill'), 'subject' => 'A bill', 'text' => "Look [here](https://bad.example)\n# big", 'name' => 'B', 'email' => $b->email]); Cases::say($x, 'note', null, 'secret note', $chief->id); $ti = Cases::ticket($x, $chief); is('a ticket', [$b->id, 'A bill', 1], [$ti?->user_id, $ti?->subject, $ti?->messages()->count()]); has('its text is plain', '\\[here\\]', $ti->messages()->first()->message); is('over, once', ['closed', null], [$x->fresh()->state, Cases::ticket($x->fresh(), $chief)]);
    is('no account, no ticket', null, Cases::ticket(Cases::open(['kind' => 'contact', 'topic' => null, 'text' => 'Hello there', 'email' => 'who@example.com']), $chief));
    $one = $open('spam.example'); $two = $open('spam.example/2'); $three = $open('spam.example/3'); Livewire::test(Board::class)->call('pick', $one->id)->call('spam'); is('spam goes, the next one leads', [null, null, $two->id], [Matter::find($one->id), $two->fresh()->main_id, $three->fresh()->main_id]);
    $two->update(['urgent' => true]); $h = Livewire::test(Board::class)->html(); has('in the list', 'spam.example', $h); $h = Livewire::test(Board::class)->set('find', $two->code)->html(); has('by its number', 'spam.example', $h); $h = Livewire::test(Board::class)->set('find', 'no%thing_')->html(); has('nothing', 'Nothing found.', $h);
    $h = Livewire::test(Board::class)->call('pick', $two->id)->set('seek', $b->email); has('searching a service', 'number '.$sb->id, $h->html()); $h->call('about', $sb->id); is('chosen', $b->id, $two->fresh()->customer_id); $h->call('about', null); is('another one', null, $two->fresh()->customer_id); $h->call('give', $reads->id); is('given', $reads->id, $two->fresh()->staff_id); $h->call('give', $a->id); is('not to a customer', $reads->id, $two->fresh()->staff_id);
    foreach (['open', 'wait', 'over'] as $tab) is("tab $tab", 200, $code2(Livewire::test(Board::class)->set('tab', $tab)));

    // Beside: notes, labels, tasks.
    $as($notes); $s = Livewire::test(Beside::class, ['kind' => 'service', 'id' => $sa->id]); $s->call('add', 'note')->set('text', 'Calls often.')->set('pinned', true)->call('note'); is('a note', [$a->id, $sa->id, true], [($note = Note::latest('id')->first())->user_id, $note->service_id, $note->is_pinned]); has('stands on the customer too', 'Calls often.', Livewire::test(Beside::class, ['kind' => 'user', 'id' => $a->id])->html()); has('and on the ticket', 'Calls often.', Livewire::test(Beside::class, ['kind' => 'ticket', 'id' => $ticket->id])->html()); has('not on others', 'Calls often.', Livewire::test(Beside::class, ['kind' => 'user', 'id' => $b->id])->html(), false);
    Livewire::test(Beside::class, ['kind' => 'user', 'id' => $b->id])->call('dropNote', $note->id); is('not from another page', true, Note::find($note->id) !== null);
    $l = Label::create(['name' => 'Partner', 'look' => 'go']); $auto = Label::create(['name' => 'Regular', 'look' => 'good', 'days' => 50]); Label::create(['name' => 'Rich', 'look' => 'good', 'paid' => 1000]); $s->call('label', $l->id)->call('label', $auto->id); is('labels', ['Partner', 'Regular'], Label::of($a)->pluck('name')->all()); $s->call('label', $l->id); is('taken away', ['Regular'], Label::of($a)->pluck('name')->all());
    $lateBill = fn () => Invoice::withoutEvents(fn () => Invoice::create(['user_id' => $b->id, 'currency_code' => $code, 'status' => 'pending', 'due_at' => now()->subDays(3)])); Label::create(['name' => 'Pays late', 'look' => 'bad', 'late' => 2]); $lateBill(); is('one late bill', false, Label::of($b)->contains('name', 'Pays late')); $lateBill(); is('two', true, Label::of($b)->contains('name', 'Pays late'));
    $s->call('add', 'task')->set('title', 'Call back')->set('due', today()->toDateString())->set('again', 'week')->call('task'); $task = Task::latest('id')->first(); is('to do', [$notes->id, $a->id, 'week'], [$task->staff_id, $task->user_id, $task->again]); Mail::fake(); is('in the morning', 1, Cases::morning()); has('what', 'Call back', $body($notes->email));
    $s->call('done', $task->id); $next = Task::latest('id')->first(); is('comes again', [true, today()->addWeek()->toDateString()], [$task->fresh()->done_at !== null, $next->due_on->toDateString()]); $task->fresh()->done(); is('once', $next->id, Task::latest('id')->first()->id);
    $x = Task::create(['title' => 'M', 'due_on' => '2026-01-31', 'again' => 'month']); Illuminate\Support\Carbon::setTestNow('2026-02-10 10:00'); $x->done(); is('end of a month', '2026-02-28', Task::latest('id')->first()->due_on->toDateString()); Illuminate\Support\Carbon::setTestNow('2026-05-10 10:00'); $x->update(['done_at' => null]); $x->done(); is('nothing in the past', '2026-05-31', Task::latest('id')->first()->due_on->toDateString()); Illuminate\Support\Carbon::setTestNow();
    $form = function (string $list, array|string $action, array $data) { $x = Livewire::test($list); $x = is_string($action) ? $x->mountAction($action) : $x->mountTableAction(...$action); foreach ($data as $k => $v) $x->set("mountedActions.0.data.$k", $v); return $x->callMountedAction(); };
    $as($chief); foreach ([ManageTopics::class => 'Phishing or fraud', ManageLabels::class => 'customer for 50 days', ManageTasks::class => 'Call back'] as $list => $word) has("list $word", $word, Livewire::test($list)->html());
    $form(ManageTasks::class, 'create', ['title' => 'Look at the bills', 'due_on' => today()->toDateString(), 'staff_id' => $chief->id])->assertHasNoFormErrors(); is('made in the list', $chief->id, Task::where('title', 'Look at the bills')->value('maker_id'));
    $form(ManageTopics::class, 'create', ['kind' => 'report', 'names' => ['de' => 'Kinderschutz'], 'hours' => 6, 'is_on' => true])->assertHasNoFormErrors(); is('a topic of your own', ['Kinderschutz', 'Kinderschutz'], [($own = Topic::latest('id')->first())->called('de'), $own->called('ar')]); is('needs a name', true, $form(ManageTopics::class, 'create', ['kind' => 'report', 'hours' => 6])->errors()->isNotEmpty()); $form(ManageTopics::class, ['edit', $topic('report', 'spam')], ['hours' => 12])->assertHasNoFormErrors(); is('ours can be changed', [12, 'Unwanted email'], [($sp = $topic('report', 'spam'))->hours, $sp->called('en')]);

    // The year, security.txt, programs, forgetting.
    $is = Year::numbers(now()->year); is('counts', [Matter::count(), Matter::where('kind', 'report')->count()], [$is['came'], $is['reports']]); is('alone', 1, $is['alone']); is('did not agree', 1, $is['objects']); has('page', 'Phishing or fraud', Livewire::test(Year::class)->html()); is('times', ['30 min', '5 h', '3 days', 'None yet'], [Year::said(.5), Year::said(5.0), Year::said(72.0), Year::said(null)]);
    Topic::find($own->id)->update(['names' => ['en' => '=1+1']]); Cases::open(['kind' => 'report', 'topic' => $own->fresh(), 'about' => 'z.example', 'text' => 'x']); ob_start(); (fn () => $this->save()->sendContent())->call(tap(new Year, fn ($y) => $y->year = now()->year)); $csv = ob_get_clean(); has('table', "'=1+1", $csv);
    $as(null); has('security.txt', "Contact: mailto:security@example.com\nExpires: ", (string) (new Door)->security()->getContent()); Cases::$is['security'] = 'javascript:x'; try { (new Door)->security(); is('nothing wrong in it', 404, 200); } catch (Throwable $e) { is('nothing wrong in it', 404, $e->getStatusCode()); }
    $send = function (array $json) { $q = Request::create('/report/send', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($json)); try { $x = (new Door)->send($q); return [$x->getStatusCode(), $x->getData(true)]; } catch (Illuminate\Validation\ValidationException $e) { return [422, $e->errors()]; } catch (Throwable $e) { return [$e->getStatusCode(), []]; } };
    is('off', 404, $send([])[0]); Cases::$is['door'] = true; is('empty', 422, $send([])[0]); is('unknown kind', 422, $send(['kind' => 'x', 'about' => 'a.example', 'text' => 'Something long'])[0]); [$st, $x] = $send(['kind' => 'attack', 'about' => '1.2.3.4', 'text' => 'Sshd: many tries', 'email' => 'robot@example.com']); is('a program reports', [201, true], [$st, str_contains($x['follow'] ?? '', '/case/')]);
    $data = json_encode(Event::dispatch('bxguard.data', [$a]), 320); has('what we have about them', 'Please remove the page.', $data); has('and their notes', 'Calls often.', $data); has('not who reported', 'copies my bank', $data, false); Event::dispatch('bxguard.forget', [$a]); is('forgotten', [0, 0, 0], [Note::where('user_id', $a->id)->count(), Matter::where('user_id', $a->id)->count(), Line::where('matter_id', $m->id)->where('who', 'customer')->count()]); is('the report stays', true, $m->fresh() !== null);
    DB::table('ext_bloxent_desk_cases')->where('id', $twin->id)->update(['closed_at' => now()->subDays(800)]); Cases::forget(); is('old ones go', [null, true], [$twin->fresh(), $m->fresh() !== null]);

    // Seven languages.
    $as(null); foreach (['en', 'ar', 'de', 'es', 'fr', 'ru', 'zh'] as $x) { app()->setLocale($x); foreach (['contact', 'report'] as $k) { $h = Livewire::test(Write::class, ['kind' => $k])->html(); is("$k in $x", false, str_contains($h, 'bxdesk::')); } foreach ([$m, $two] as $y) { $h = Livewire::test(Follow::class, ['code' => $y->code, 'key' => $y->key])->html(); is("case in $x", false, str_contains($h, 'bxdesk::')); } $m->refresh(); $l = Cases::letter($p->fresh()); is("letter in $x", false, str_contains($l, ':about') || str_contains($l, 'bxdesk')); } app()->setLocale('en');
} catch (Throwable $e) {
    $bad++; echo 'BROKE  '.$e::class.': '.Str::limit($e->getMessage(), 600).' at '.$e->getFile().':'.$e->getLine()."\n".Str::limit($e->getTraceAsString(), 1400)."\n";
} finally {
    while (DB::transactionLevel()) DB::rollBack();
}
echo "$good right, $bad wrong\n"; exit($bad ? 1 : 0);
