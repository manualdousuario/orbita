<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marca o início de cada visita ao site: depois de 1 h de ausência, os posts publicados
 * desde o último acesso passam a ser "novos" nas listagens até a próxima ausência.
 */
final class TrackSiteVisit
{
    public const SESSION_KEY = 'orbita.posts_new_since';

    /** Ausência mínima, em minutos, para começar uma nova visita. */
    private const ABSENCE_MINUTES = 60;

    /** Intervalo mínimo, em minutos, entre gravações de last_seen_at. */
    private const WRITE_EVERY_MINUTES = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $request->hasSession()) {
            return $next($request);
        }

        $now = Carbon::now();
        $lastSeen = $user->last_seen_at;
        $session = $request->session();

        $newVisit = $lastSeen === null || $lastSeen->lte($now->copy()->subMinutes(self::ABSENCE_MINUTES));

        if ($newVisit || ! $session->has(self::SESSION_KEY)) {
            $session->put(self::SESSION_KEY, $lastSeen?->toIso8601String());
        }

        if ($lastSeen === null || $lastSeen->lte($now->copy()->subMinutes(self::WRITE_EVERY_MINUTES))) {
            DB::table('users')->where('id', $user->id)->update(['last_seen_at' => $now]);
            $user->setAttribute('last_seen_at', $now);
            $user->syncOriginalAttribute('last_seen_at');
        }

        return $next($request);
    }

    /** Posts publicados depois deste momento são "novos" para o usuário atual. */
    public static function newSince(): ?Carbon
    {
        if (! auth()->check() || ! request()->hasSession()) {
            return null;
        }

        $value = request()->session()->get(self::SESSION_KEY);

        return is_string($value) ? Carbon::parse($value) : null;
    }
}
