<?php

use App\Models\BlogPost;
use App\Models\User;
use App\Models\UserProfile;
use App\Repositories\Contracts\IBlogPostRepository;
use Livewire\Volt\Volt;

test('blog index hides draft and archived posts even when published_at is set', function () {
    $author = User::factory()->create();
    UserProfile::create([
        'user_id' => $author->id,
        'username' => 'blogvisauthor',
        'display_name' => 'Blog Vis Author',
        'profile_slug' => 'blogvisauthor',
    ]);

    BlogPost::create([
        'author_id' => $author->id,
        'title' => 'Visible published',
        'slug' => 'visible-published',
        'excerpt' => 'Excerpt',
        'body' => '<p>Published body</p>',
        'status' => 'published',
        'published_at' => now()->subHour(),
    ]);

    BlogPost::create([
        'author_id' => $author->id,
        'title' => 'Hidden draft',
        'slug' => 'hidden-draft',
        'excerpt' => 'Secret draft excerpt',
        'body' => '<p>Draft body should not leak</p>',
        'status' => 'draft',
        'published_at' => now()->subHour(),
    ]);

    BlogPost::create([
        'author_id' => $author->id,
        'title' => 'Hidden archived',
        'slug' => 'hidden-archived',
        'excerpt' => 'Archived excerpt',
        'body' => '<p>Archived body</p>',
        'status' => 'archived',
        'published_at' => now()->subHour(),
    ]);

    $this->get(route('blog.index'))
        ->assertOk()
        ->assertSee('Visible published')
        ->assertDontSee('Hidden draft')
        ->assertDontSee('Secret draft excerpt')
        ->assertDontSee('Hidden archived')
        ->assertDontSee('Draft body should not leak');

    $page = app(IBlogPostRepository::class)->published(1);
    expect($page->total())->toBe(1)
        ->and($page->items()[0]->title)->toBe('Visible published')
        ->and(array_key_exists('body', $page->items()[0]->getAttributes()))->toBeFalse();
});

test('blog show rejects unpublished and future-dated posts', function () {
    $author = User::factory()->create();

    BlogPost::create([
        'author_id' => $author->id,
        'title' => 'Public post',
        'slug' => 'public-post-hydrate',
        'excerpt' => 'Excerpt',
        'body' => '<p>Public</p>',
        'status' => 'published',
        'published_at' => now(),
    ]);

    $draft = BlogPost::create([
        'author_id' => $author->id,
        'title' => 'Draft post',
        'slug' => 'draft-post-hydrate',
        'excerpt' => 'Draft excerpt',
        'body' => '<p>Secret draft body</p>',
        'status' => 'draft',
        'published_at' => now(),
    ]);

    BlogPost::create([
        'author_id' => $author->id,
        'title' => 'Future post',
        'slug' => 'future-post-hydrate',
        'excerpt' => 'Future excerpt',
        'body' => '<p>Not live yet</p>',
        'status' => 'published',
        'published_at' => now()->addDay(),
    ]);

    expect(app(IBlogPostRepository::class)->findPublishedById($draft->id))->toBeNull()
        ->and(app(IBlogPostRepository::class)->findPublishedBySlug('future-post-hydrate'))->toBeNull();

    Volt::test('blog.show', ['slug' => 'public-post-hydrate'])
        ->assertOk()
        ->assertSee('Public');

    $this->get(route('blog.show', 'draft-post-hydrate'))->assertNotFound();
    $this->get(route('blog.show', 'future-post-hydrate'))->assertNotFound();
});
