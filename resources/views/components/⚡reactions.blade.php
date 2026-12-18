<?php

use App\Livewire\Attributes\RequiresActivatedAccount;
use App\Services\ReactionService;
use App\Services\ReportService;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    #[Locked]
    public string $type = 'post';

    #[Locked]
    public int $id = 0;

    /** @var array<string, int> slug => count */
    #[Locked]
    public array $reactions = [];

    #[Locked]
    public int $score = 0;

    /** Transient: filled by a reaction, empty otherwise. See announceScore(). */
    #[Locked]
    public string $announcement = '';

    #[Locked]
    public int $count = 0;

    #[Locked]
    public ?string $userReaction = null;

    #[Locked]
    public bool $compact = false;

    #[Locked]
    public bool $reported = false;

    public string $reason = '';

    #[Locked]
    public bool $showSummary = true;

    public function mount(string $type, int $id, bool $compact = false, ?array $summary = null, bool $showSummary = true, ?bool $reported = null): void
    {
        $this->type = $type;
        $this->id = $id;
        $this->compact = $compact;
        $this->showSummary = $showSummary;
        $this->reported = $reported ?? (
            auth()->check()
                ? app(ReportService::class)->hasReported((int) auth()->id(), $type, $id)
                : false
        );

        if ($summary !== null) {
            $this->reactions = $summary['reactions'] ?? [];
            $this->score = (int) ($summary['score'] ?? 0);
            $this->count = (int) ($summary['count'] ?? 0);
            $this->userReaction = $summary['user_reaction'] ?? null;

            return;
        }

        $this->refreshSummary();
    }

    /** @return array<int, array{slug: string, name: string, emoji: string}> */
    public function getAvailableProperty(): array
    {
        $role = auth()->user()?->role?->value ?? 'user';

        return app(ReactionService::class)->typesForRole($role)
            ->map(fn ($t) => ['slug' => $t->slug, 'name' => $t->name, 'emoji' => $t->emoji])
            ->all();
    }

    /** @return array<string, string> slug => emoji, for rendering summary badges */
    public function getEmojiMapProperty(): array
    {
        return collect($this->available)->pluck('emoji', 'slug')->all();
    }

    #[RequiresActivatedAccount]
    public function react(string $slug): void
    {
        $service = app(ReactionService::class);
        $user = auth()->user();
        $type = $service->usableType($slug, $user->role?->value ?? 'user');
        if ($type === null) {
            return;
        }

        $target = $service->findTarget($this->type, $this->id);
        if ($target === null) {
            return;
        }

        $result = $service->toggle((int) $user->id, $this->type, $this->id, $type, $target);
        $this->applySummary($result);
        $this->announceScore();
    }

    #[RequiresActivatedAccount(silent: true)]
    public function removeReaction(): void
    {
        app(ReactionService::class)->remove((int) auth()->id(), $this->type, $this->id);
        $this->refreshSummary();
        $this->announceScore();
    }

    #[RequiresActivatedAccount]
    public function report(): void
    {
        $this->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $report = app(ReportService::class)->report(
            (int) auth()->id(),
            $this->type,
            $this->id,
            $this->reason,
        );

        if ($report !== null) {
            $this->reported = true;
            $this->reason = '';
        }
    }

    /**
     * Reacting rewrites these buttons in place, so the count and the "you reacted" state used to
     * change with no announcement whatsoever.
     *
     * The message is transient — set by the action, empty on an ordinary render — because this
     * component is mounted once per post in the feed. A permanent live region here would mean
     * 25 of them on a page, each a candidate for spurious announcements; this way only the one
     * the user just operated has anything to say.
     */
    private function announceScore(): void
    {
        $name = $this->userReaction
            ? (collect($this->available)->firstWhere('slug', $this->userReaction)['name'] ?? $this->userReaction)
            : null;

        $this->announcement = trim(
            ($name !== null ? "Você reagiu com {$name}. " : 'Reação removida. ')
            .$this->count.' '.($this->count === 1 ? 'reação' : 'reações').' no total.'
        );

        $this->dispatch('reaction-score-updated', type: $this->type, id: $this->id, score: $this->score);
    }

    public function refreshSummary(): void
    {
        $this->applySummary(
            app(ReactionService::class)->summaryForUser($this->type, $this->id, auth()->id() ? (int) auth()->id() : null)
        );
    }

    /** @param array<string, mixed> $summary */
    private function applySummary(array $summary): void
    {
        $this->reactions = $summary['reactions'] ?? [];
        $this->score = (int) ($summary['score'] ?? 0);
        $this->count = (int) ($summary['count'] ?? 0);
        $this->userReaction = $summary['user_reaction'] ?? null;
    }
}; ?>

@php
    $reactor = auth()->user();
    $canReact = $reactor !== null && ! $reactor->isPendingActivation();
    // Staff act on content through their own menu; reporting to themselves is noise.
    $canReport = $canReact && ! $reactor->isStaff();
    $gateUrl = $reactor !== null
        ? route('verification.notice')
        : route('login', ['redirect_to' => url()->current()]);
    $gateVerb = $reactor !== null ? 'Ative sua conta para reagir' : 'Entrar para reagir';

    $types = collect($this->available)->keyBy('slug');
    $position = $types->keys()->flip();
    $likeSlug = $types->first(fn ($t) => \App\Support\ReactionIcon::isLike($t['emoji']))['slug'] ?? $types->keys()->first();
    $mine = $userReaction !== null ? $types->get($userReaction) : null;
    $mineColor = $mine ? (\App\Support\ReactionIcon::color($mine['emoji']) ?? null) : null;

    // Most popular first; ties keep the admin's display order.
    $sorted = array_filter($reactions, fn ($n) => $n > 0);
    uksort($sorted, fn ($a, $b) => [$sorted[$b], $position[$a] ?? PHP_INT_MAX] <=> [$sorted[$a], $position[$b] ?? PHP_INT_MAX]);
    $total = array_sum($sorted);
    $summaryLabel = $total.' '.($total === 1 ? 'reação' : 'reações').': '
        .collect($sorted)->map(fn ($n, $slug) => ($types[$slug]['name'] ?? $slug).' '.$n)->implode(', ');

    // In the comment row the menu sits near the left edge on small screens; in post rows it sits near the right.
    $menuSide = $type === 'comment' ? 'left-0 sm:left-auto sm:right-0' : 'right-0';
@endphp

<div class="contents">
    <div class="-ml-2 mr-auto flex min-w-0 items-center gap-1 text-sm">
    @if ($announcement !== '')
        <p role="status" aria-live="polite" class="sr-only">{{ $announcement }}</p>
    @endif

    @if ($canReact)
        <div class="relative"
             x-data="{
                 open: false,
                 hover: window.matchMedia('(hover: hover)').matches,
                 quiet: false,
                 timer: null,
                 show() { clearTimeout(this.timer); this.open = true },
                 hide() { clearTimeout(this.timer); this.timer = setTimeout(() => this.open = false, 200) },
             }"
             @mouseenter="hover && show()" @mouseleave="hover && hide()"
             @focusin="! quiet && $event.target.matches(':focus-visible') && show()"
             @focusout="$el.contains($event.relatedTarget) || (open = false)"
             @click.outside="open = false"
             @keydown.escape="open = false; quiet = true; $refs.like.focus(); quiet = false">
            <button type="button" x-ref="like"
                    @click="if (! hover && ! open) { open = true; return } open = false; {{ $mine ? '$wire.removeReaction()' : '$wire.react('.\Illuminate\Support\Js::from($likeSlug).')' }}"
                    aria-label="{{ $mine ? 'Remover reação ('.$mine['name'].')' : ($types[$likeSlug]['name'] ?? 'Curtir') }}"
                    aria-pressed="{{ $mine ? 'true' : 'false' }}"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-2 text-gray-500 transition hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-100">
                @if ($mine)
                    <x-reaction-icon :emoji="$mine['emoji']" class="h-5 w-5" />
                    <span class="hidden font-sans text-sm font-semibold sm:inline dark:brightness-150"
                          @if ($mineColor) style="color: {{ $mineColor }}" @endif>{{ $mine['name'] }}</span>
                @else
                    <x-heroicon-o-hand-thumb-up class="h-5 w-5" aria-hidden="true" />
                @endif
            </button>

            <div x-show="open" x-cloak x-transition.opacity.duration.100ms
                 role="group" aria-label="Escolher reação"
                 class="absolute bottom-full left-1.5 z-30 pb-1.5">
                <div class="flex items-center gap-1 rounded-full border border-gray-200 bg-white p-1 shadow-lg dark:border-gray-700 dark:bg-gray-800">
                    @foreach ($this->available as $reaction)
                        <button type="button" wire:click="react('{{ $reaction['slug'] }}')" @click="open = false"
                                title="{{ $reaction['name'] }}" aria-label="{{ $reaction['name'] }}"
                                aria-pressed="{{ $userReaction === $reaction['slug'] ? 'true' : 'false' }}"
                                @class([
                                    'flex rounded-full transition hover:-translate-y-0.5 hover:scale-110 focus-visible:scale-110 data-loading:pointer-events-none data-loading:opacity-50',
                                    'ring-2 ring-gray-300 ring-offset-1 dark:ring-gray-500 dark:ring-offset-gray-800' => $userReaction === $reaction['slug'],
                                ])>
                            <x-reaction-icon :emoji="$reaction['emoji']" class="h-9 w-9 text-2xl" />
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    @else
        <a href="{{ $gateUrl }}" rel="nofollow" aria-label="{{ $gateVerb }}"
           class="inline-flex min-h-11 items-center rounded-full px-2 text-gray-500 transition hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-100">
            <x-heroicon-o-hand-thumb-up class="h-5 w-5" aria-hidden="true" />
        </a>
    @endif

    @if ($showSummary && $sorted !== [])
        @if (count($sorted) === 1)
            {{-- Um só tipo: abrir não mostraria nada novo, então o resumo não é clicável. --}}
            @php $only = array_key_first($sorted); @endphp
            <span role="img" aria-label="{{ $summaryLabel }}" title="{{ $summaryLabel }}"
                  class="inline-flex min-h-9 items-center gap-1.5 px-1.5 font-mono text-sm tabular-nums text-gray-600 dark:text-gray-300">
                <x-reaction-icon :emoji="$types[$only]['emoji'] ?? ''" class="h-5 w-5 text-base" />
                <span aria-hidden="true">{{ $total }}</span>
            </span>
        @else
            {{-- Recolhido: ícones sobrepostos e o total. Aberto: cada ícone com sua contagem.
                 É o mesmo conjunto de elementos nos dois estados; só margens, larguras e opacidades
                 mudam, e com transição, para o bloco se abrir e fechar sem salto. --}}
            <div x-data="{ expanded: false }" class="min-w-0">
                <button type="button" @click="expanded = ! expanded"
                        aria-expanded="false" :aria-expanded="expanded ? 'true' : 'false'"
                        aria-label="{{ $summaryLabel }}" title="{{ $summaryLabel }}"
                        class="group inline-flex min-h-9 flex-wrap items-center gap-y-0.5 rounded-2xl px-1.5 font-mono text-sm tabular-nums text-gray-600 transition-colors duration-300 hover:bg-gray-100 aria-expanded:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800 dark:aria-expanded:bg-gray-800">
                    @foreach ($sorted as $slug => $n)
                        <span aria-hidden="true" @class([
                            'inline-flex items-center rounded-full transition-all duration-300 ease-out motion-reduce:transition-none',
                            '-ml-1 group-aria-expanded:ml-1' => ! $loop->first,
                            'group-aria-expanded:py-0.5 group-aria-expanded:pl-0.5 group-aria-expanded:pr-1.5',
                            'group-aria-expanded:bg-white group-aria-expanded:ring-1 group-aria-expanded:ring-gray-300 dark:group-aria-expanded:bg-gray-900 dark:group-aria-expanded:ring-gray-600' => $userReaction === $slug,
                        ])>
                            <x-reaction-icon :emoji="$types[$slug]['emoji'] ?? ''" class="h-5 w-5 text-base ring-2 ring-gray-50 transition-shadow duration-300 group-aria-expanded:ring-0 dark:ring-gray-950" />
                            <span class="max-w-0 overflow-hidden opacity-0 transition-all duration-300 ease-out group-aria-expanded:ml-1 group-aria-expanded:max-w-[6ch] group-aria-expanded:opacity-100 motion-reduce:transition-none">{{ $n }}</span>
                        </span>
                    @endforeach
                    <span aria-hidden="true" class="ml-1.5 max-w-[6ch] overflow-hidden transition-all duration-300 ease-out group-aria-expanded:ml-0 group-aria-expanded:max-w-0 group-aria-expanded:opacity-0 motion-reduce:transition-none">{{ $total }}</span>
                </button>
            </div>
        @endif
    @endif
    </div>

    {{-- No post, as ações chegam pelo slot e ficam num bloco só com o ⋯ de denúncia,
         para quebrarem de linha juntas quando não couberem ao lado das reações. --}}
    @if ($slots->has('default'))
        <div class="ml-auto flex items-center gap-x-3 sm:gap-x-4">
            {{ $slots['default'] }}
    @endif

    @if ($canReport)
        <div class="relative order-last" x-data="{ open: false, reportOpen: false }"
             @keydown.escape="open = false; $refs.more.focus()">
            <button type="button" x-ref="more" @click="open = !open"
                    aria-haspopup="true" :aria-expanded="open ? 'true' : 'false'" aria-label="Mais ações"
                    class="inline-flex items-center rounded-md px-1 py-3 text-sm text-gray-500 transition hover:text-primary-600 dark:text-gray-400 dark:hover:text-primary-400">
                <x-heroicon-o-ellipsis-horizontal class="h-5 w-5" aria-hidden="true" />
            </button>

            <div x-show="open" x-transition @click.outside="open = false; reportOpen = false" x-cloak
                 class="absolute {{ $menuSide }} z-20 w-64 overflow-hidden rounded-md border border-gray-200 bg-white font-sans shadow-lg dark:border-gray-700 dark:bg-gray-800">
                @if ($reported)
                    <span class="flex w-full items-center gap-2 px-3 py-3 text-sm font-medium text-amber-700 dark:text-amber-400">
                        <x-heroicon-s-flag class="h-4 w-4" aria-hidden="true" />
                        Reportado. A moderação vai olhar.
                    </span>
                @else
                    <button type="button" @click="reportOpen = !reportOpen"
                            :aria-expanded="reportOpen ? 'true' : 'false'"
                            class="flex w-full items-center gap-2 px-3 py-3 text-left text-sm font-medium text-gray-700 transition hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700">
                        <x-heroicon-o-flag class="h-4 w-4" aria-hidden="true" />
                        Reportar à moderação
                    </button>

                    <form x-show="reportOpen" x-cloak wire:submit="report" class="px-3 pb-3">
                        <label for="report-reason-{{ $this->getId() }}" class="mb-1 block text-sm text-gray-600 dark:text-gray-300">Motivo (opcional)</label>
                        <textarea id="report-reason-{{ $this->getId() }}" wire:model="reason" rows="2" maxlength="500"
                                  class="block w-full rounded-md border border-gray-300 bg-white px-2 py-1.5 text-sm text-gray-700 focus:border-primary-500 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200"></textarea>
                        @error('reason')
                            <p class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                        <div class="mt-2 flex items-center justify-end gap-1">
                            <button type="button" @click="reportOpen = false"
                                    class="rounded px-3 py-2 text-sm font-medium text-gray-600 hover:text-gray-900 dark:text-gray-300 dark:hover:text-gray-100">
                                Cancelar
                            </button>
                            <button type="submit" wire:loading.attr="disabled"
                                    class="rounded bg-amber-600 px-3 py-2 text-sm font-semibold text-white hover:bg-amber-700 disabled:opacity-50">
                                <span wire:loading.remove wire:target="report">Enviar</span>
                                <span wire:loading wire:target="report">Enviando…</span>
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @endif

    @if ($slots->has('default'))
        </div>
    @endif
</div>
