<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Registra a última visita do usuário a cada post e conta comentários novos desde então.
 */
class PostVisitService
{
    /**
     * Grava a visita de agora e devolve a anterior (null se é a primeira).
     */
    public function record(int $userId, int $postId): ?Carbon
    {
        $previous = DB::table('post_visits')
            ->where('user_id', $userId)
            ->where('post_id', $postId)
            ->value('visited_at');

        DB::table('post_visits')->upsert(
            [['user_id' => $userId, 'post_id' => $postId, 'visited_at' => Carbon::now()]],
            ['user_id', 'post_id'],
            ['visited_at'],
        );

        return $previous === null ? null : Carbon::parse($previous);
    }

    /**
     * Comentários de outras pessoas publicados depois da última visita do usuário, por post.
     * Post nunca visitado conta todos os comentários.
     *
     * @param  list<int>  $postIds
     * @return array<int, int> post_id => quantidade (só posts com novidade)
     */
    public function unreadCountsFor(?int $userId, array $postIds): array
    {
        if ($userId === null || $postIds === []) {
            return [];
        }

        return DB::table('comments as c')
            ->join('posts as p', 'p.id', '=', 'c.post_id')
            ->leftJoin('post_visits as v', function ($join) use ($userId) {
                $join->on('v.post_id', '=', 'c.post_id')->where('v.user_id', '=', $userId);
            })
            ->whereIn('c.post_id', $postIds)
            // Filtro barato antes de olhar comentário por comentário.
            ->whereNotNull('p.last_comment_at')
            ->where(fn ($q) => $q->whereNull('v.visited_at')->orWhereColumn('p.last_comment_at', '>', 'v.visited_at'))
            ->where('c.status', 'visible')
            ->whereNull('c.deleted_at')
            ->whereNull('c.version_of')
            ->where(fn ($q) => $q->whereNull('c.user_id')->orWhere('c.user_id', '<>', $userId))
            ->where(fn ($q) => $q->whereNull('v.visited_at')->orWhereColumn('c.created_at', '>', 'v.visited_at'))
            ->groupBy('c.post_id')
            ->selectRaw('c.post_id, COUNT(*) as n')
            ->pluck('n', 'post_id')
            ->mapWithKeys(fn ($n, $id) => [(int) $id => (int) $n])
            ->all();
    }

    /**
     * Apaga visitas mais antigas que $days dias.
     */
    public function prune(int $days): int
    {
        return DB::table('post_visits')
            ->where('visited_at', '<', Carbon::now()->subDays($days))
            ->delete();
    }
}
