<?php

namespace Paymenter\Extensions\Others\BloxentDesk;

use App\Models\Property;
use App\Models\Service;
use Closure;
use Illuminate\Support\Facades\Schema;
use Paymenter\Extensions\Servers\BloxentBridge\Models\Link;
use Paymenter\Extensions\Servers\BloxentDomains\Models\Name;
use Paymenter\Extensions\Servers\BloxentMachines\Models\Machine;
use Throwable;

/** From what somebody typed (an address, a domain, a link) to the service it belongs to. */
class Finder
{
    /** @var ?Closure(string): array<int, array{ip: string, port: ?int}> asks the DNS, another one in tests */
    public static ?Closure $dns = null;

    /** @return array<int, array{kind: string, value: string, port: ?int}> */
    public static function read(string $typed): array
    {
        // People who report write addresses so that nobody opens them by accident: hxxp://bad[.]example
        $text = preg_replace(['~h(?:xx|\*\*)p(s?)://~i', '~[\[({]\s*(?:\.|dot)\s*[\])}]~i', '~[\[({]\s*:\s*[\])}]~'], ['http$1://', '.', ':'], mb_substr($typed, 0, 4000)) ?? $typed;
        $out = [];
        $add = function (string $kind, string $value, mixed $port) use (&$out): void {
            $port = is_numeric($port) && $port > 0 && $port < 65536 ? (int) $port : null;
            $out["$value|$port"] ??= ['kind' => $kind, 'value' => $value, 'port' => $port];
        };
        foreach (preg_split('~[\s,;<>"\'|]+~u', $text) ?: [] as $word) {
            if ($word === '' || str_contains($word, '@') && ! str_contains($word, '://')) {
                continue;
            }
            $web = (bool) preg_match('~^[a-z][a-z0-9+.-]*://~i', $word);
            $rest = preg_replace(['~^[a-z][a-z0-9+.-]*://~i', '~^[^/@]*@~', '~[/?#].*$~s'], '', $word) ?? '';
            $rest = trim($rest, '.()');
            if (preg_match('~^\[([0-9a-f:.]+)\](?::(\d+))?$~i', $rest, $m) && filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
                $add('ip', self::plain($m[1]), $m[2] ?? null);
            } elseif (filter_var($rest, FILTER_VALIDATE_IP)) {
                $add('ip', self::plain($rest), null);
            } elseif (preg_match('~^(\d{1,3}(?:\.\d{1,3}){3})(?::(\d+))$~', $rest, $m) && filter_var($m[1], FILTER_VALIDATE_IP)) {
                $add('ip', $m[1], $m[2]);
            } elseif (preg_match('~^([^:]+)(?::(\d+))?$~u', $rest, $m) && ($host = self::host($m[1])) && ($web || self::looks($host))) {
                $add('host', $host, $m[2] ?? null);
            }
        }

        return array_slice(array_values($out), 0, 12);
    }

    /** The first address, the same for everybody who reports the same. */
    public static function key(string $typed): ?string
    {
        $one = self::read($typed)[0] ?? null;

        return $one ? mb_substr(preg_replace('~^www\.~', '', $one['value']).($one['port'] ? ':'.$one['port'] : ''), 0, 190) : null;
    }

    private static function plain(string $ip): string
    {
        return ($raw = @inet_pton($ip)) === false ? $ip : (string) inet_ntop($raw);
    }

    private static function host(string $typed): ?string
    {
        $host = rtrim(mb_strtolower($typed), '.');
        if (preg_match('~[^\x20-\x7e]~', $host)) {
            $host = function_exists('idn_to_ascii') ? (string) idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) : '';
        }

        return preg_match('~^(?=.{4,253}$)(?:[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})$~', $host) ? $host : null;
    }

    /** Words of a sentence such as "etc.and" or a file name are no address. */
    private static function looks(string $host): bool
    {
        return ! preg_match('~\.(?:php|html?|js|css|png|jpe?g|gif|webp|pdf|txt|log|zip|exe|jar|json|ya?ml|sh|conf|cfg)$~', $host);
    }

    /** @return array<int, array{service: int, why: string, sure: bool}> */
    public static function find(string $typed): array
    {
        $hits = [];
        $add = function (int|string|null $id, string $why, bool $sure) use (&$hits): void {
            if ($id && (! isset($hits[$id]) || ($sure && ! $hits[$id]['sure']))) {
                $hits[$id] = ['service' => (int) $id, 'why' => $why, 'sure' => $sure];
            }
        };
        foreach (self::read($typed) as $one) {
            if ($one['kind'] === 'ip') {
                foreach (self::at($one['value'], $one['port']) as $hit) {
                    $add($hit[0], $hit[1], $hit[2]);
                }

                continue;
            }
            foreach (self::named($one['value']) as $hit) {
                $add($hit[0], $hit[1], $hit[2]);
            }
            foreach (rescue(fn (): array => (self::$dns ?? self::ask(...))($one['value']), [], false) as $place) {
                foreach (self::at($place['ip'], $one['port'] ?? $place['port']) as $hit) {
                    $add($hit[0], "$one[value] leads to ".lcfirst($hit[1]), $hit[2]);
                }
            }
        }
        $live = Service::whereIn('id', array_keys($hits))->whereIn('status', [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED])->pluck('id')->all();
        $hits = array_values(array_filter($hits, fn (array $hit): bool => in_array($hit['service'], $live)));
        usort($hits, fn (array $a, array $b): int => $b['sure'] <=> $a['sure']);

        return array_slice($hits, 0, 20);
    }

    /** The one it has to be, or null when somebody has to decide. */
    public static function sure(array $found): ?int
    {
        $sure = array_values(array_filter($found, fn (array $one): bool => $one['sure']));

        return count($sure) === 1 ? $sure[0]['service'] : null;
    }

    /** Services at an address. Game servers share one, the port tells them apart. */
    private static function at(string $ip, ?int $port): array
    {
        $out = [];
        if (self::has(Machine::class, 'ext_bxmachines_machines')) {
            foreach (Machine::whereNotNull('service_id')->whereNotNull('places')->whereNotIn('state', ['ended', 'gone'])->get(['id', 'service_id', 'places']) as $machine) {
                foreach ((array) $machine->places as $place) {
                    if (is_string($place) && self::within($ip, $place)) {
                        $out[] = [$machine->service_id, "The machine at $place", true];
                    } elseif (is_string($place) && str_contains($place, ':') && self::within($ip, explode('/', $place)[0].'/64')) {
                        $out[] = [$machine->service_id, "The machine at $place, in the same /64", false];
                    }
                }
            }
        }
        if (self::has(Link::class, 'ext_bxbridge_links')) {
            $start = str_contains($ip, ':') ? "[$ip]" : $ip;
            $rows = Link::whereNotNull('service_id')->where(fn ($q) => $q->where('there->address', 'like', addcslashes($start, '%_\\').':%')->orWhere('there->address', 'like', addcslashes($ip, '%_\\').':%'))->limit(400)->get(['service_id', 'there']);
            foreach ($rows as $link) {
                $address = (string) ($link->there['address'] ?? '');
                $has = (int) substr($address, strrpos($address, ':') + 1);
                if ($port === null || $has === $port) {
                    $out[] = [$link->service_id, "The game server at $address", $port !== null || $rows->count() === 1];
                }
            }
        }
        foreach (self::kept([$ip]) as $id) {
            $out[] = [$id, "The service with the address $ip", true];
        }

        return $out;
    }

    /** Services that carry this name, or the domain above it. */
    private static function named(string $host): array
    {
        $names = [];
        for ($rest = $host; substr_count($rest, '.') > 0; $rest = substr($rest, strpos($rest, '.') + 1)) {
            $names[] = $rest;
        }
        $out = [];
        if (self::has(Name::class, 'ext_bxdomains_names')) {
            foreach (Name::whereNotNull('service_id')->whereIn('name', $names)->whereNotIn('state', ['ended', 'gone'])->get(['service_id', 'name']) as $name) {
                $out[] = [$name->service_id, "The domain $name->name", true];
            }
        }
        foreach (self::kept($names) as $value => $id) {
            $out[] = [$id, 'The service with the name '.$value, true];
        }
        if (self::has(Link::class, 'ext_bxbridge_links')) {
            foreach (Link::whereNotNull('service_id')->where('there->address', 'like', addcslashes($host, '%_\\').':%')->limit(50)->get(['service_id', 'there']) as $link) {
                $out[] = [$link->service_id, 'The game server at '.$link->there['address'], false];
            }
        }

        return $out;
    }

    /** What other extensions wrote down for a service: domain, host name, address. */
    private static function kept(array $values): array
    {
        $rows = Property::where('model_type', (new Service)->getMorphClass())->whereIn('value', $values)->limit(20)->get(['model_id', 'value']);

        return $rows->unique('model_id')->mapWithKeys(fn (Property $one): array => [$one->value.($rows->where('value', $one->value)->count() > 1 ? ' #'.$one->model_id : '') => (int) $one->model_id])->all();
    }

    private static function has(string $class, string $table): bool
    {
        return class_exists($class) && Schema::hasTable($table);
    }

    public static function within(string $ip, string $place): bool
    {
        [$net, $bits] = [...explode('/', $place, 2), null];
        $a = @inet_pton($ip);
        $b = @inet_pton($net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) {
            return false;
        }
        // A machine is written with the size of its net. For IPv4 that net belongs to many, for IPv6 to this one.
        if ($bits === null || strlen($a) === 4) {
            return $a === $b;
        }
        $bits = max(48, min(128, (int) $bits));
        $whole = intdiv($bits, 8);

        return substr($a, 0, $whole) === substr($b, 0, $whole) && ($bits % 8 === 0 || (ord($a[$whole]) >> (8 - $bits % 8)) === (ord($b[$whole]) >> (8 - $bits % 8)));
    }

    /** Where a name leads, with the port of a Minecraft server if it says one. */
    private static function ask(string $host): array
    {
        $out = [];
        try {
            foreach (@dns_get_record("_minecraft._tcp.$host", DNS_SRV) ?: [] as $one) {
                foreach (@dns_get_record((string) $one['target'], DNS_A | DNS_AAAA) ?: [] as $place) {
                    $out[] = ['ip' => self::plain((string) ($place['ip'] ?? $place['ipv6'] ?? '')), 'port' => (int) $one['port']];
                }
            }
            foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $place) {
                $out[] = ['ip' => self::plain((string) ($place['ip'] ?? $place['ipv6'] ?? '')), 'port' => null];
            }
        } catch (Throwable) {
            // No answer is no finding.
        }

        return array_slice(array_values(array_filter($out, fn (array $one): bool => $one['ip'] !== '')), 0, 8);
    }
}
