<?php

declare(strict_types=1);

/**
 * Destaque de comentários novos desde a última visita do usuário ao post.
 */

namespace Tests\Feature\Web;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Services\PostVisitService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\artisan;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

function visitReader(): User
{
    return User::factory()->createOne(['email_verified_at' => now()]);
}

function visitComment(Post $post, ?User $author, string $when, string $content = 'comentário'): Comment
{
    $comment = Comment::factory()->create([
        'post_id' => $post->id,
        'user_id' => ($author ?? User::factory()->createOne())->id,
        'content' => $content,
    ]);
    DB::table('comments')->where('id', $comment->id)->update(['created_at' => $when]);
    DB::table('posts')->where('id', $post->id)->update([
        'last_comment_at' => DB::table('comments')->where('post_id', $post->id)->max('created_at'),
    ]);

    return $comment->fresh();
}

function setVisit(User $user, Post $post, string $when): void
{
    DB::table('post_visits')->upsert(
        [['user_id' => $user->id, 'post_id' => $post->id, 'visited_at' => $when]],
        ['user_id', 'post_id'],
        ['visited_at'],
    );
}

it('abrir o post grava a visita e devolve a anterior', function () {
    $user = visitReader();
    $post = Post::factory()->create();
    $visits = app(PostVisitService::class);

    expect($visits->record($user->id, $post->id))->toBeNull();

    Carbon::setTestNow(now()->addHour());
    $previous = $visits->record($user->id, $post->id);

    expect($previous)->not->toBeNull()
        ->and(DB::table('post_visits')->count())->toBe(1);
    Carbon::setTestNow();
});

it('conta só comentários de outras pessoas depois da visita', function () {
    $user = visitReader();
    $post = Post::factory()->create();
    visitComment($post, null, '2026-12-01 10:00:00');
    setVisit($user, $post, '2026-12-02 10:00:00');
    visitComment($post, null, '2026-12-03 10:00:00');
    visitComment($post, null, '2026-12-03 11:00:00');
    visitComment($post, $user, '2026-12-03 12:00:00');

    $quiet = Post::factory()->create();
    visitComment($quiet, null, '2026-12-01 10:00:00');
    setVisit($user, $quiet, '2026-12-02 10:00:00');

    $never = Post::factory()->create();
    visitComment($never, null, '2026-12-01 10:00:00');

    $own = Post::factory()->create();
    setVisit($user, $own, '2026-12-02 10:00:00');
    visitComment($own, $user, '2026-12-03 10:00:00');

    $counts = app(PostVisitService::class)->unreadCountsFor($user->id, [$post->id, $quiet->id, $never->id, $own->id]);

    expect($counts)->toBe([$post->id => 2, $never->id => 1]);
    expect(app(PostVisitService::class)->unreadCountsFor(null, [$post->id]))->toBe([]);
});

it('a lista destaca o ícone de comentários quando há novidade', function () {
    config(['orbita.home.default_tab' => 'all']);
    $user = visitReader();
    $post = Post::factory()->create(['title' => 'Com novidade']);
    setVisit($user, $post, now()->subDay()->toDateTimeString());
    visitComment($post, null, now()->subHour()->toDateTimeString());
    DB::table('posts')->where('id', $post->id)->update(['comment_count' => 1]);

    actingAs($user);
    get('/all')->assertOk()->assertSee('1 comentário novo desde a sua última visita', false);

    setVisit($user, $post, now()->toDateTimeString());
    get('/all')->assertOk()->assertDontSee('desde a sua última visita', false);
});

it('visitante anônimo não vê destaque', function () {
    config(['orbita.home.default_tab' => 'all']);
    $post = Post::factory()->create();
    visitComment($post, null, now()->subHour()->toDateTimeString());
    DB::table('posts')->where('id', $post->id)->update(['comment_count' => 1]);

    get('/all')->assertOk()->assertDontSee('desde a sua última visita', false);
    get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))->assertOk();
    expect(DB::table('post_visits')->count())->toBe(0);
});

it('a página do post marca como novos os comentários depois da visita anterior', function () {
    $user = visitReader();
    $post = Post::factory()->create();
    visitComment($post, null, now()->subDays(2)->toDateTimeString(), 'comentário antigo');
    setVisit($user, $post, now()->subDay()->toDateTimeString());
    visitComment($post, null, now()->subHour()->toDateTimeString(), 'comentário recente');
    visitComment($post, $user, now()->subMinutes(30)->toDateTimeString(), 'meu comentário');

    actingAs($user);
    $url = route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]);

    $html = (string) get($url)->assertOk()->getContent();
    expect(substr_count($html, 'title="Publicado desde a sua última visita"'))->toBe(1)
        ->and($html)->toContain('1 novo');

    // Recarregar: a visita foi atualizada, nada é novo.
    get($url)->assertOk()->assertDontSee('Publicado desde a sua última visita', false);
});

it('na primeira visita nada é marcado como novo', function () {
    $user = visitReader();
    $post = Post::factory()->create();
    visitComment($post, null, now()->subHour()->toDateTimeString());

    actingAs($user);
    get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))
        ->assertOk()
        ->assertDontSee('Publicado desde a sua última visita', false);
});

it('a limpeza apaga visitas antigas', function () {
    $user = visitReader();
    $old = Post::factory()->create();
    $recent = Post::factory()->create();
    setVisit($user, $old, now()->subDays(200)->toDateTimeString());
    setVisit($user, $recent, now()->subDays(10)->toDateTimeString());

    artisan('orbita:post-visits-prune')->assertSuccessful();

    expect(DB::table('post_visits')->pluck('post_id')->all())->toBe([$recent->id]);
});

it('marca como novos os posts publicados desde a visita anterior ao site', function () {
    config(['orbita.home.default_tab' => 'all']);
    $user = visitReader();
    DB::table('users')->where('id', $user->id)->update(['last_seen_at' => now()->subHours(3)]);
    Post::factory()->create(['title' => 'Post antigo', 'published_at' => now()->subHours(5)]);
    Post::factory()->create(['title' => 'Post fresquinho', 'published_at' => now()->subHour()]);
    Post::factory()->create(['title' => 'Meu post', 'user_id' => $user->id, 'published_at' => now()->subHour()]);

    actingAs($user->refresh());
    $html = (string) get('/all')->assertOk()->getContent();

    expect(substr_count($html, 'title="Publicado desde a sua última visita"'))->toBe(1);
    expect(strpos($html, 'Publicado desde a sua última visita'))->toBeGreaterThan(strpos($html, 'Post fresquinho'));
    expect(DB::table('users')->where('id', $user->id)->value('last_seen_at'))->not->toBeNull();

    // Navegar de novo dentro da mesma visita mantém o destaque.
    $html = (string) get('/all')->assertOk()->getContent();
    expect(substr_count($html, 'title="Publicado desde a sua última visita"'))->toBe(1);
});

it('o primeiro acesso não marca posts como novos', function () {
    config(['orbita.home.default_tab' => 'all']);
    $user = visitReader();
    Post::factory()->create(['published_at' => now()->subMinutes(10)]);

    actingAs($user);
    get('/all')->assertOk()->assertDontSee('title="Publicado desde a sua última visita"', false);
});

it('após 1 h de ausência a referência passa a ser o último acesso', function () {
    config(['orbita.home.default_tab' => 'all']);
    $user = visitReader();
    DB::table('users')->where('id', $user->id)->update(['last_seen_at' => now()->subMinutes(20)]);
    Post::factory()->create(['published_at' => now()->subMinutes(10)]);

    actingAs($user->refresh());
    get('/all')->assertOk()->assertSee('title="Publicado desde a sua última visita"', false);
    // Ausência curta: dentro da mesma visita, o post continua novo.
    Carbon::setTestNow(now()->addMinutes(30));
    get('/all')->assertOk()->assertSee('title="Publicado desde a sua última visita"', false);
    // Ausência de mais de 1 h: começa uma visita nova e o post deixa de ser novo.
    Carbon::setTestNow(now()->addMinutes(90));
    get('/all')->assertOk()->assertDontSee('title="Publicado desde a sua última visita"', false);
    Carbon::setTestNow();
});
