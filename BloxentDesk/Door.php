<?php

namespace Paymenter\Extensions\Others\BloxentDesk;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Paymenter\Extensions\Others\BloxentDesk\Models\Line;
use Paymenter\Extensions\Others\BloxentDesk\Models\Matter;
use Paymenter\Extensions\Others\BloxentDesk\Models\Topic;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Door
{
    /** Which side of a case somebody is on, or null. */
    public static function side(Matter $matter, ?string $key): ?string
    {
        return match (true) {
            is_string($key) && $key !== '' && hash_equals($matter->key, $key) => 'writer',
            Auth::check() && $matter->user_id === Auth::id() => 'writer',
            Auth::check() && $matter->customer_id === Auth::id() && ($matter->asked || $matter->paused_at) => 'customer',
            default => null,
        };
    }

    /** A file is for the side it was written for, and for the team. */
    public function file(Request $request, Line $line, int $number): StreamedResponse
    {
        $side = self::side($line->matter, (string) $request->query('key'));
        abort_unless(($side && $line->isFor($side)) || Auth::user()?->hasPermission('admin.bxdesk.view'), 404);
        $file = $line->more['files'][$number] ?? null;
        abort_unless($file && Storage::exists($file['path']), 404);
        $head = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600', 'Content-Security-Policy' => "default-src 'none'; sandbox"];

        return self::shown($file) ? Storage::response($file['path'], $file['name'], ['Content-Type' => $file['mime']] + $head) : Storage::download($file['path'], $file['name'], ['Content-Type' => 'application/octet-stream'] + $head);
    }

    public static function shown(array $file): bool
    {
        return in_array($file['mime'] ?? '', ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], true);
    }

    /** RFC 9116: where to write about a hole in the shop. */
    public function security(): Response
    {
        $to = trim((string) (Cases::$is['security'] ?? ''));
        $to = filter_var($to, FILTER_VALIDATE_EMAIL) ? "mailto:$to" : (preg_match('~^https://\S+$~', $to) ? $to : null);
        abort_unless($to !== null, 404);

        return response("Contact: $to\nExpires: ".now()->addDays(30)->startOfDay()->utc()->format('Y-m-d\TH:i:s\Z')."\nPreferred-Languages: ".(app()->getLocale() === 'en' ? 'en' : app()->getLocale().', en')."\nCanonical: ".url('/.well-known/security.txt')."\n", 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** Reports from programs. Off until the owner switches it on. */
    public function send(Request $request): JsonResponse
    {
        abort_unless((bool) (Cases::$is['door'] ?? false), 404);
        $is = validator($request->json()->all(), ['kind' => 'required|string|max:20', 'about' => 'required|string|max:500', 'text' => 'required|string|min:10|max:8000', 'name' => 'nullable|string|max:120', 'email' => 'nullable|email:rfc|max:190'])->validate();
        $topic = Topic::where('kind', 'report')->where('is_on', true)->where('code', $is['kind'])->first();
        if (! $topic) {
            return response()->json(['message' => 'Unknown kind.', 'kinds' => Topic::where('kind', 'report')->where('is_on', true)->whereNotNull('code')->pluck('code')], 422);
        }
        $matter = Cases::open(['kind' => 'report', 'topic' => $topic] + $is);
        dispatch(fn () => Cases::look($matter))->afterResponse();

        return response()->json(['case' => $matter->code, 'follow' => $matter->link()], 201);
    }
}
