<?php

declare(strict_types=1);

/**
 * Behaviour of the threaded comment view (⚡comment-tree + comment-node).
 */

namespace Tests\Feature\Web;

use App\Models\Comment;
use App\Models\Post;
use App\Models\ReactionType;
use App\Models\User;
use App\Models\UserReaction;
use App\Services\CommentService;
use Database\Seeders\ReactionTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\seed;

uses(RefreshDatabase::class);

/**
 * Monotonic across the file: it drives both the hashid and the created_at
 * ordering the tree reads, so it must never repeat.
 */
function threadSeq(): int
{
    static $n = 0;

    return ++$n;
}

function threadPost(): Post
{
    $author = User::factory()->createOne(['username' => 'autor_thread', 'email_verified_at' => now()]);

    return Post::create([
        'user_id' => $author->id, 'hashid' => 'thr1', 'title' => 'Assunto', 'slug' => 'assunto',
        'content' => 'corpo', 'status' => 'published', 'allow_comments' => true, 'published_at' => now(),
    ]);
}

function threadComment(Post $post, string $text, ?Comment $parent = null): Comment
{
    $seq = threadSeq();

    return Comment::create([
        'user_id' => $post->user_id,
        'post_id' => $post->id,
        'parent_id' => $parent?->id,
        'hashid' => 'ch'.$seq,
        'content' => $text,
        'status' => 'visible',
        'nesting_level' => $parent ? $parent->nesting_level + 1 : 0,
        'created_at' => now()->addSeconds($seq),
    ]);
}

/** Gives the comment $n reactions of one slug and syncs the aggregates the tree reads. */
function reactToComment(Comment $comment, string $slug, int $n): void
{
    $type = ReactionType::where('slug', $slug)->firstOrFail();

    for ($i = 0; $i < $n; $i++) {
        UserReaction::create([
            'user_id' => User::factory()->createOne(['username' => 'v'.$slug.$comment->id.$i])->id,
            'reaction_type_id' => $type->id,
            'reactable_type' => 'comment',
            'reactable_id' => $comment->id,
        ]);
    }

    $comment->forceFill([
        'reaction_count' => $n,
        'score' => $n * (int) $type->score,
    ])->save();
}

/** Each sort control renders one class attribute and each ordering is its own URL. */
it('the sort control renders one class attribute per link', function () {
    $post = threadPost();
    threadComment($post, 'oi');

    $html = (string) get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))
        ->assertOk()->getContent();

    preg_match_all('/<a [^>]*href="[^"]*#comentarios"[^>]*rel="nofollow"[^>]*>/', $html, $m);

    expect($m[0])->toHaveCount(3, 'three sort links');

    foreach ($m[0] as $link) {
        expect(substr_count($link, ' class="'))
            ->toBe(1, "a second class attribute is dropped by the browser: {$link}");
        expect($link)->toContain('py-3');  // the control keeps its sizing
    }

    expect($html)->toContain('sort=oldest')   // each ordering is addressable
        ->toContain('sort=most_reactions');
});

/** A logged-in user's saved preference becomes the tree's initial sort. */
it('a users saved sort preference is used as the default', function () {
    $post = threadPost();
    threadComment($post, 'oi');
    $viewer = User::factory()->createOne(['default_comment_sort' => 'oldest', 'email_verified_at' => now()]);

    $sort = Livewire::actingAs($viewer)
        ->test('comment-tree', ['postId' => $post->id, 'allowComments' => true])
        ->instance()->sort;

    expect($sort)->toBe('oldest');
});

/** No saved preference (null) falls back to config('orbita.comments.default_sort'). */
it('no saved preference falls back to the site default', function () {
    $post = threadPost();
    threadComment($post, 'oi');
    $viewer = User::factory()->createOne(['default_comment_sort' => null, 'email_verified_at' => now()]);

    $sort = Livewire::actingAs($viewer)
        ->test('comment-tree', ['postId' => $post->id, 'allowComments' => true])
        ->instance()->sort;

    expect($sort)->toBe(config('orbita.comments.default_sort', 'newest'));
});

/** A ?sort= in the URL overrides the saved preference. */
it('the url sort beats the saved preference', function () {
    $post = threadPost();
    threadComment($post, 'oi');
    $viewer = User::factory()->createOne(['default_comment_sort' => 'oldest', 'email_verified_at' => now()]);

    $sort = Livewire::actingAs($viewer)
        ->withQueryParams(['sort' => 'most_reactions'])
        ->test('comment-tree', ['postId' => $post->id, 'allowComments' => true])
        ->instance()->sort;

    expect($sort)->toBe('most_reactions');
});

/** A junk ?sort= falls back rather than producing an unordered thread. */
it('an unknown url sort falls back to the preference', function () {
    $post = threadPost();
    threadComment($post, 'oi');
    $viewer = User::factory()->createOne(['default_comment_sort' => 'oldest', 'email_verified_at' => now()]);

    $sort = Livewire::actingAs($viewer)
        ->withQueryParams(['sort' => 'drop table'])
        ->test('comment-tree', ['postId' => $post->id, 'allowComments' => true])
        ->instance()->sort;

    expect($sort)->toBe('oldest');
});

/** "Populares" ranks by total reaction score, not by reaction count. */
it('populares ranks by reaction score not by reaction count', function () {
    seed(ReactionTypeSeeder::class);
    $post = threadPost();

    $liked = threadComment($post, 'comentario bem avaliado');
    $disliked = threadComment($post, 'comentario mal avaliado');

    reactToComment($liked, 'like', 4);        // score +4
    reactToComment($disliked, 'dislike', 5);  // score -5, but MORE reactions

    $tree = Livewire::withQueryParams(['sort' => 'most_reactions'])
        ->test('comment-tree', ['postId' => $post->id, 'allowComments' => true])
        ->instance()->tree;

    expect($tree[0]['id'])->toBe((int) $liked->id, 'the +4 comment must outrank the -5 one')
        ->and($tree[1]['id'])->toBe((int) $disliked->id);
});

/** The like button reacts, the summary names each count, and no signed score is printed beside it. */
it('the reaction summary names its counts and no second score is printed', function () {
    seed(ReactionTypeSeeder::class);
    $post = threadPost();
    $comment = threadComment($post, 'comentario com reacoes');
    reactToComment($comment, 'like', 3);

    $reader = User::factory()->createOne(['username' => 'leitor_chip', 'email_verified_at' => now()]);

    $html = (string) actingAs($reader)
        ->get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))
        ->assertOk()->getContent();

    expect($html)->toContain('wire:click="react(\'like\')"')        // the picker offers 👍
        ->toContain('aria-label="3 reações: Curtir 3"');               // the summary names itself and its count
    // The signed score must not be printed beside the summary.
    expect($html)->not->toContain('+3');
});

/** The summary lists reactions from the most to the least given. */
it('the reaction summary is ordered by popularity', function () {
    seed(ReactionTypeSeeder::class);
    $post = threadPost();
    $comment = threadComment($post, 'comentario popular');
    reactToComment($comment, 'like', 1);
    reactToComment($comment, 'insightful', 3);
    reactToComment($comment, 'love', 2);

    $html = (string) get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))
        ->assertOk()->getContent();

    expect($html)->toContain('aria-label="6 reações: Esclarecedor 3, Amei 2, Curtir 1"');
});

/** Staff moderate through their own menu, so the "report" menu is not offered to them. */
it('staff do not get the report menu, members do', function (string $role, bool $sees) {
    seed(ReactionTypeSeeder::class);
    $post = threadPost();
    threadComment($post, 'comentario qualquer');

    $viewer = User::factory()->createOne(['username' => 'v_'.$role, 'role' => $role, 'email_verified_at' => now()]);

    $html = (string) actingAs($viewer)
        ->get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))
        ->assertOk()->getContent();

    expect(str_contains($html, 'Reportar à moderação'))->toBe($sees);
})->with([
    'member' => ['user', true],
    'moderator' => ['moderator', false],
    'admin' => ['admin', false],
]);

/** The comment body must not depend on Alpine: x-cloak on it would hide it without JS. */
it('the comment body is visible without javascript', function () {
    $post = threadPost();
    threadComment($post, 'corpo que precisa aparecer sem js');

    $html = (string) get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))
        ->assertOk()->getContent();

    // The x-show="!collapsed" wrapper must carry no x-cloak or it hides without JS.
    preg_match('/<div x-show="!collapsed"[^>]*>/', $html, $m);

    expect($m)->not->toBeEmpty('the comment body wrapper is there');
    expect($m[0])->not->toContain('x-cloak');
    expect($html)->toContain('corpo que precisa aparecer sem js');
});

/** The load-more control disappears once the last page of roots is reached. */
it('load more is offered until the last page of roots', function () {
    config(['orbita.comments.per_page' => 5]);
    $post = threadPost();

    foreach (range(1, 8) as $i) {
        threadComment($post, 'comentario '.$i);
    }

    $component = Livewire::test('comment-tree', ['postId' => $post->id, 'allowComments' => true]);
    $component->assertSee('Carregar mais');

    $component->call('loadMore', 'comentarios');

    expect($component->instance()->roots->hasMorePages())
        ->toBeFalse('page 2 holds the last 3 of the 8 roots');
});

/** Each comment page is its own URL and serves only that page's roots. */
it('each comment page is addressable and serves only its own roots', function () {
    config(['orbita.comments.per_page' => 5]);
    $post = threadPost();

    foreach (range(1, 8) as $i) {
        threadComment($post, 'comentario '.$i);
    }

    $ids = fn (array $tree) => array_column($tree, 'id');

    $first = $ids(Livewire::test('comment-tree', ['postId' => $post->id, 'allowComments' => true])->instance()->tree);
    $second = $ids(Livewire::withQueryParams(['comentarios' => 2])
        ->test('comment-tree', ['postId' => $post->id, 'allowComments' => true])->instance()->tree);

    expect($first)->toHaveCount(5)
        ->and($second)->toHaveCount(3)
        ->and(array_intersect($first, $second))->toBe([], 'no root appears on two pages')
        ->and(array_unique([...$first, ...$second]))->toHaveCount(8, 'the two pages cover every root');
});

/** A new root comment arrives as a prepended island fragment. */
it('a new root comment arrives as a prepended island fragment', function () {
    config(['orbita.comments.per_page' => 5]);
    $post = threadPost();

    foreach (range(1, 8) as $i) {
        threadComment($post, 'comentario '.$i);
    }

    $reader = User::factory()->createOne(['username' => 'leitor_thread', 'email_verified_at' => now()]);
    actingAs($reader);

    $fresh = threadComment($post, 'comentario recem postado');

    $tree = Livewire::test('comment-tree', ['postId' => $post->id, 'allowComments' => true])
        ->dispatch('comment-created', postId: $post->id, parentId: null);

    $fragments = $tree->effects['islandFragments'] ?? [];

    expect($fragments)->not->toBeEmpty('the new comment comes back as island fragments');
    expect(implode('', $fragments))->toContain('mode=prepend')
        ->toContain('comentario recem postado')
        ->toContain('comment-'.$fresh->hashid);
});

it('a reply arrives as a morphed island fragment', function () {
    config(['orbita.comments.per_page' => 5]);
    $post = threadPost();

    $root = threadComment($post, 'comentario raiz');

    foreach (range(1, 3) as $i) {
        threadComment($post, 'comentario '.$i);
    }

    $reply = threadComment($post, 'resposta que precisa aparecer', $root);

    $tree = Livewire::test('comment-tree', ['postId' => $post->id, 'allowComments' => true])
        ->dispatch('comment-created', postId: $post->id, parentId: $root->id, commentId: $reply->id);

    $html = implode('', $tree->effects['islandFragments'] ?? []);

    expect($html)->toContain('name=comment-roots')
        ->toContain('mode=morph')
        ->toContain('resposta que precisa aparecer')
        ->toContain('comment-'.$reply->hashid)
        ->toContain('comment-'.$root->hashid);
});

/** The morph rebuilds every page the reader already pulled in, or it would erase them. */
it('a reply keeps the roots from earlier infinite-scroll pages', function () {
    config(['orbita.comments.per_page' => 5]);
    $post = threadPost();

    $first = threadComment($post, 'raiz da primeira pagina');

    foreach (range(1, 7) as $i) {
        threadComment($post, 'comentario '.$i);
    }

    $reply = threadComment($post, 'resposta na pagina dois', $first);

    $tree = Livewire::test('comment-tree', ['postId' => $post->id, 'allowComments' => true]);
    $tree->call('loadMore', 'comentarios');

    $tree->dispatch('comment-created', postId: $post->id, parentId: $first->id, commentId: $reply->id);

    $html = implode('', $tree->effects['islandFragments'] ?? []);

    expect($html)->toContain('resposta na pagina dois')
        ->toContain('comment-'.$first->hashid)
        ->toContain('data-page-marker="1"')
        ->toContain('data-page-marker="2"');
});

/** Prepending only makes sense when the sort actually puts the new root first. */
it('a new root under a non-default sort is morphed instead of prepended', function () {
    config(['orbita.comments.per_page' => 5]);
    $post = threadPost();

    foreach (range(1, 3) as $i) {
        threadComment($post, 'comentario '.$i);
    }

    $fresh = threadComment($post, 'raiz mais recente');

    $tree = Livewire::withQueryParams(['sort' => 'oldest'])
        ->test('comment-tree', ['postId' => $post->id, 'allowComments' => true])
        ->dispatch('comment-created', postId: $post->id, parentId: null, commentId: $fresh->id);

    $html = implode('', $tree->effects['islandFragments'] ?? []);

    expect($html)->toContain('name=comment-roots')
        ->toContain('mode=morph');

    expect($html)->not->toContain('mode=prepend');
});

/** An event for another post must not cost this component a render. */
it('ignores comment-created from another post', function () {
    $post = threadPost();
    threadComment($post, 'comentario 1');

    $tree = Livewire::test('comment-tree', ['postId' => $post->id, 'allowComments' => true])
        ->dispatch('comment-created', postId: $post->id + 999, parentId: null);

    expect($tree->effects['islandFragments'] ?? [])->toBeEmpty();
});

/** The reply form breaks out of the thread indent on phones. */
it('the reply form breaks out of the thread indent on phones', function () {
    $post = threadPost();
    $parent = null;
    foreach (range(0, 5) as $level) {
        $parent = threadComment($post, 'nivel '.$level, $parent);
    }

    $reader = User::factory()->createOne(['username' => 'leitor_recuo', 'email_verified_at' => now()]);

    $html = (string) actingAs($reader)
        ->get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))
        ->assertOk()->getContent();

    // Expected --reply-pad/--reply-gaps: 22/44/45/46/47px + gap-x-2 gaps at a 16px root.
    $expected = ['22px' => 1, '44px' => 2, '45px' => 3, '46px' => 4, '47px' => 5];
    foreach ($expected as $pad => $gaps) {
        expect(substr_count($html, '--reply-pad: '.$pad.'; --reply-gaps: '.$gaps))
            ->toBe(1, "level {$gaps} carries its own accumulated indent");
    }

    // A root emits no breakout (guards the range(1, 0) === [1, 0] trap).
    expect(substr_count($html, '--reply-pad'))->toBe(5, 'only the five nested levels are offset');
    expect(substr_count($html, 'x-data="{ replying: false, collapsed: false }"'))->toBe(6);

    expect(substr_count($html, "\$watch('replying'"))->toBe(6);

    // Match the full string: 'pl-[21px]' alone is a substring of 'pl-0 sm:pl-[21px]'.
    expect(substr_count($html, 'gap-x-2 sm:gap-x-5 pl-[21px]'))->toBe(2, 'levels 1-2 keep the inset');
    expect(substr_count($html, 'gap-x-2 sm:gap-x-5 pl-0 sm:pl-[21px]'))->toBe(3, 'levels 3-5 drop it on mobile');

    // One reply form per node that can still be replied to (level 5 is at max nesting).
    expect(substr_count($html, 'class="reply-breakout"'))->toBe(5);

    // Each "Responder" button focuses its own reply textarea once revealed.
    expect(substr_count($html, 'x-ref="replyForm"'))->toBe(5);
    expect(substr_count($html, "replying && \$nextTick(() => \$refs.replyForm.querySelector('textarea')?.focus())"))->toBe(5);
});

it('reply editors include the shared markdown and mention behaviors', function () {
    $post = threadPost();
    $parent = threadComment($post, 'comentario com resposta');
    threadComment($post, 'resposta existente', $parent);

    $reader = User::factory()->createOne(['username' => 'leitor_editor', 'email_verified_at' => now()]);

    $html = (string) actingAs($reader)
        ->get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))
        ->assertOk()->getContent();

    expect($html)->toContain('placeholder="Escreva uma resposta..."')
        ->toContain('@input="onInput()"')
        ->toContain('@drop="onDrop($event)"')
        ->toContain('x-data="markdownEditor');
});

it('every comment editor can be told to drop its preview', function () {
    $post = threadPost();
    $parent = threadComment($post, 'comentario com resposta');
    threadComment($post, 'resposta existente', $parent);

    $reader = User::factory()->createOne(['username' => 'leitor_reset', 'email_verified_at' => now()]);

    $html = (string) actingAs($reader)
        ->get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))
        ->assertOk()->getContent();

    $editors = substr_count($html, 'x-data="markdownEditor');

    expect($editors)->toBeGreaterThan(1)
        ->and(substr_count($html, 'x-on:editor-reset="resetEditor()"'))->toBe($editors);
});

it('publishing resets the editor while a rejected comment keeps it', function () {
    $post = threadPost();
    $reader = User::factory()->createOne(['username' => 'leitor_publica', 'email_verified_at' => now()]);

    actingAs($reader);

    Livewire::test('comment-form', ['postId' => $post->id])
        ->set('content', 'Comentario publicado a partir da pre-visualizacao.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('editor-reset');

    Livewire::test('comment-form', ['postId' => $post->id])
        ->set('content', '')
        ->call('save')
        ->assertHasErrors('content')
        ->assertNotDispatched('editor-reset');
});

/** An orphan promoted to a root gets no breakout offset. */
it('an orphan promoted to a root gets no breakout offset', function () {
    $post = threadPost();
    $parent = threadComment($post, 'pai que sera removido');
    $orphan = threadComment($post, 'filho orfao', $parent);

    expect((int) $orphan->nesting_level)->toBe(1);
    $parent->update(['status' => 'revision']);

    $reader = User::factory()->createOne(['username' => 'leitor_orfao', 'email_verified_at' => now()]);

    $html = (string) actingAs($reader)
        ->get(route('posts.show', ['hashid' => $post->hashid, 'slug' => $post->slug]))
        ->assertOk()->getContent();

    expect($html)->toContain('id="comment-'.$orphan->hashid.'"');
    // A promoted root is not indented.
    expect($html)->not->toContain('--reply-pad');
});

/** The tree scrolls to the new comment by its anchor, so the event has to carry the hashid. */
it('posting a comment or a reply hands the tree the anchor of the new comment', function () {
    $post = threadPost();
    config(['orbita.antispam.comment_cooldown' => 0]);
    $root = threadComment($post, 'comentario raiz');
    $reader = User::factory()->createOne(['username' => 'leitor_ancora', 'email_verified_at' => now()]);

    actingAs($reader);

    Livewire::test('comment-form', ['postId' => $post->id])
        ->set('content', 'Comentario que deve ser ancorado.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('comment-created', function (string $name, array $params) use ($post) {
            $comment = Comment::query()->where('content', 'Comentario que deve ser ancorado.')->firstOrFail();

            return $params['postId'] === $post->id
                && $params['parentId'] === null
                && $params['hashid'] === $comment->hashid;
        });

    Livewire::test('comment-form', ['postId' => $post->id, 'parentId' => $root->id])
        ->set('content', 'Resposta que deve ser ancorada.')
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('comment-created', function (string $name, array $params) use ($root) {
            $reply = Comment::query()->where('content', 'Resposta que deve ser ancorada.')->firstOrFail();

            return $params['parentId'] === $root->id && $params['hashid'] === $reply->hashid;
        });
});

it('the tree takes the anchor along with comment-created and listens for it', function () {
    $post = threadPost();
    $fresh = threadComment($post, 'comentario recem postado');

    $tree = Livewire::test('comment-tree', ['postId' => $post->id, 'allowComments' => true])
        ->assertSeeHtml('x-on:comment-created.window="$event.detail.postId === '.$post->id.' && anchorComment($event.detail.hashid)"')
        ->dispatch('comment-created', postId: $post->id, parentId: null, commentId: $fresh->id, hashid: $fresh->hashid);

    expect(implode('', $tree->effects['islandFragments'] ?? []))->toContain('comment-'.$fresh->hashid);
});

/** Saving an edit lands on the edited comment, on the page it lives on, not the top of the post. */
it('editing a comment redirects to its anchor', function () {
    config(['orbita.comments.per_page' => 2, 'orbita.comments.edit_time_limit' => 0]);
    $post = threadPost();

    $edited = threadComment($post, 'comentario antigo para editar');
    threadComment($post, 'comentario 2');
    threadComment($post, 'comentario 3');

    actingAs($post->user);

    $expected = app(CommentService::class)->permalinkFor($edited, $post);

    expect($expected)->toContain('?comentarios=2')->toEndWith('#comment-'.$edited->hashid);

    Livewire::test('comment-form', ['editHashid' => $edited->hashid])
        ->set('content', 'comentario editado')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect($expected);
});
