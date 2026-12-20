<?php

use App\Domain\Dictionary\Models\DifficultyLevel;
use App\Domain\Learning\Services\ArticleQuizService;
use Database\Seeders\DictionaryReferenceSeeder;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    $this->seed(DictionaryReferenceSeeder::class);
});

test('article quiz levels survive a serializing cache round trip', function () {
    config([
        'cache.default' => 'file',
        'cache.serializable_classes' => false,
    ]);

    Cache::forget('article-quiz:levels:v1');
    Cache::forget('article-quiz:levels:v2');

    $service = app(ArticleQuizService::class);

    $first = $service->levels();
    $second = $service->levels();

    expect($first)->not->toBeEmpty()
        ->and($first->first())->toBeInstanceOf(DifficultyLevel::class)
        ->and($second)->toHaveCount($first->count())
        ->and($second->first())->toBeInstanceOf(DifficultyLevel::class)
        ->and($second->pluck('code')->all())->toBe($first->pluck('code')->all())
        ->and(Cache::get('article-quiz:levels:v2'))->toBeArray();
});
