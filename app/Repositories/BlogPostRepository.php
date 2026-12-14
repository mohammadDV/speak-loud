<?php

namespace App\Repositories;

use App\Models\BlogPost;
use App\Repositories\Contracts\IBlogPostRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BlogPostRepository implements IBlogPostRepository
{
    private const LISTING_COLUMNS = [
        'id',
        'author_id',
        'category_id',
        'title',
        'slug',
        'excerpt',
        'cover_image_path',
        'status',
        'published_at',
    ];

    public function findBySlug(string $slug): ?BlogPost
    {
        return BlogPost::query()
            ->with(['author.profile', 'category', 'tags'])
            ->where('slug', $slug)
            ->first();
    }

    public function findPublishedBySlug(string $slug): ?BlogPost
    {
        return $this->publishedQuery()
            ->with(['author.profile', 'category', 'tags'])
            ->where('slug', $slug)
            ->first();
    }

    public function findPublishedById(int $id): ?BlogPost
    {
        return $this->publishedQuery()
            ->with(['author.profile', 'category', 'tags'])
            ->whereKey($id)
            ->first();
    }

    public function published(int $page = 1): LengthAwarePaginator
    {
        return $this->publishedQuery()
            ->with(['author.profile', 'category'])
            ->orderByDesc('published_at')
            ->paginate(12, self::LISTING_COLUMNS, 'page', $page);
    }

    public function recentPublished(int $limit = 3): Collection
    {
        return $this->publishedQuery()
            ->with(['author.profile', 'category'])
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get(self::LISTING_COLUMNS);
    }

    /**
     * @return Builder<BlogPost>
     */
    private function publishedQuery()
    {
        return BlogPost::query()
            ->where('status', 'published')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function create(array $data): BlogPost
    {
        return BlogPost::create($data);
    }

    public function update(int $id, array $data): BlogPost
    {
        $post = BlogPost::findOrFail($id);
        $post->update($data);

        return $post->fresh();
    }
}
