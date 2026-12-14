<?php

namespace App\Domain\Gamification\DTOs;

final readonly class NextStepRecommendation
{
    /**
     * @param  array<string, scalar|null>  $parameters
     */
    public function __construct(
        public string $activityType,
        public string $title,
        public string $description,
        public string $reason,
        public string $url,
        public int $estimatedMinutes,
        public array $parameters = [],
    ) {}

    /**
     * @return array{
     *     activity_type: string,
     *     title: string,
     *     description: string,
     *     reason: string,
     *     url: string,
     *     estimated_minutes: int,
     *     parameters: array<string, scalar|null>
     * }
     */
    public function toArray(): array
    {
        return [
            'activity_type' => $this->activityType,
            'title' => $this->title,
            'description' => $this->description,
            'reason' => $this->reason,
            'url' => $this->url,
            'estimated_minutes' => $this->estimatedMinutes,
            'parameters' => $this->parameters,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        /** @var array<string, scalar|null> $parameters */
        $parameters = is_array($payload['parameters'] ?? null) ? $payload['parameters'] : [];

        return new self(
            activityType: (string) ($payload['activity_type'] ?? 'article_quiz'),
            title: (string) ($payload['title'] ?? 'Practice'),
            description: (string) ($payload['description'] ?? ''),
            reason: (string) ($payload['reason'] ?? ''),
            url: (string) ($payload['url'] ?? '/learn'),
            estimatedMinutes: (int) ($payload['estimated_minutes'] ?? 1),
            parameters: $parameters,
        );
    }
}
