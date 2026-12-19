<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PostVisitService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PostVisitsPruneCommand extends Command
{
    protected $signature = 'orbita:post-visits-prune
        {--days= : Apaga visitas mais antigas que esse número de dias (padrão: config orbita.posts.visit_ttl_days)}
        {--dry-run : Só informa quantas visitas seriam apagadas}';

    protected $description = 'Apaga registros antigos de visitas a posts';

    public function handle(PostVisitService $visits): int
    {
        $days = (int) ($this->option('days') ?: config('orbita.posts.visit_ttl_days', 180));

        if ($this->option('dry-run')) {
            $count = DB::table('post_visits')->where('visited_at', '<', Carbon::now()->subDays($days))->count();
            $this->line("Seriam apagadas {$count} visitas com mais de {$days} dias");

            return self::SUCCESS;
        }

        $deleted = $visits->prune($days);
        $this->info("Apagadas {$deleted} visitas com mais de {$days} dias");

        return self::SUCCESS;
    }
}
