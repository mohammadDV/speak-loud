<?php

namespace App\Support;

use App\Models\User;

/**
 * Single source of truth for the onboarding product tour: section order, copy, and
 * the `data-tour` anchors each step points at. The browser engine only renders this.
 *
 * @phpstan-type TourStep array{anchor: string, title: string, body: string}
 * @phpstan-type TourSection array{route: string, label: string, title: string, body: string, steps: list<TourStep>}
 * @phpstan-type TourConfig array{
 *     user: string,
 *     welcome: array{title: string, body: string, start: string, skip: string},
 *     sections: list<array{route: string, path: string, label: string, title: string, body: string, steps: list<TourStep>}>,
 *     more: array{title: string, body: string, mobile_body: string},
 *     finish: array{title: string, body: string, done: string, action: array{label: string, path: string}},
 *     labels: array{next: string, back: string, tap: string, menu: string, go: string, progress: string},
 * }
 */
class ProductTour
{
    /**
     * The tour is only offered to signed-in users who can reach every section.
     */
    public static function isAvailableFor(?User $user): bool
    {
        return $user !== null && $user->hasVerifiedEmail();
    }

    public static function shouldAutoStartFor(?User $user): bool
    {
        return $user !== null
            && self::isAvailableFor($user)
            && $user->product_tour_seen_at === null;
    }

    /**
     * Sections in the order the tour visits them. `route` is both the page the section
     * lives on and the `data-tour-nav` key of the navigation button that leads to it.
     *
     * @return list<TourSection>
     */
    public static function sections(): array
    {
        return [
            [
                'route' => 'profile',
                'label' => 'Profile',
                'title' => 'Start with your profile',
                'body' => 'Your profile is what partners see before they practice with you.',
                'steps' => [
                    [
                        'anchor' => 'profile-identity',
                        'title' => 'Your public profile',
                        'body' => 'This is how you appear to partners. Share your profile link so people can find you and claim your practice time.',
                    ],
                    [
                        'anchor' => 'profile-matching',
                        'title' => 'Languages and interests',
                        'body' => 'Add the languages you speak and want to practice, plus a few interests. Discover uses them to match you with partners.',
                    ],
                    [
                        'anchor' => 'profile-edit',
                        'title' => 'Edit profile',
                        'body' => 'Change your photo, bio, languages and privacy here at any time.',
                    ],
                ],
            ],
            [
                'route' => 'schedule',
                'label' => 'Schedule',
                'title' => 'Publish practice hours',
                'body' => 'Schedule is where you add the times you are free to talk.',
                'steps' => [
                    [
                        'anchor' => 'schedule-new',
                        'title' => 'Create a slot',
                        'body' => 'Add a weekly or one-off time, pick the language, and describe how your session works.',
                    ],
                    [
                        'anchor' => 'schedule-list',
                        'title' => 'Your slots',
                        'body' => 'Your published slots are listed here. Other people find them on Discover and send you a claim.',
                    ],
                ],
            ],
            [
                'route' => 'discover',
                'label' => 'Discover',
                'title' => 'Find a partner',
                'body' => 'Discover lists the times other people are free to practice.',
                'steps' => [
                    [
                        'anchor' => 'discover-filters',
                        'title' => 'Filters',
                        'body' => 'Narrow the list by language, host level, country, slot type and shared interests.',
                    ],
                    [
                        'anchor' => 'discover-slot',
                        'title' => 'Practice slots',
                        'body' => 'Each card is a time someone is free to practice. Tap Claim on a card to ask to join. The host then accepts or declines.',
                    ],
                ],
            ],
            [
                'route' => 'claims',
                'label' => 'Claims',
                'title' => 'Track your claims',
                'body' => 'A claim is a request to join a slot. Claims keeps the ones you received and sent.',
                'steps' => [
                    [
                        'anchor' => 'claims-tabs',
                        'title' => 'Received and Sent',
                        'body' => 'Received shows people who want to join your slots, so you can accept or decline. Sent tracks the claims you made.',
                    ],
                    [
                        'anchor' => 'claims-filters',
                        'title' => 'Filter claims',
                        'body' => 'Filter by status or change the sort order to find a claim quickly.',
                    ],
                ],
            ],
            [
                'route' => 'messages',
                'label' => 'Messages',
                'title' => 'Talk and coordinate',
                'body' => 'Messages is where you chat with your partners.',
                'steps' => [
                    [
                        'anchor' => 'messages-list',
                        'title' => 'Conversations',
                        'body' => 'A chat opens when a claim is accepted. Use it to agree on the details before your call.',
                    ],
                ],
            ],
            [
                'route' => 'learn.index',
                'label' => 'Learn',
                'title' => 'Practice with Learn',
                'body' => 'Learn has German quizzes and grammar lessons for the time between conversations.',
                'steps' => [
                    [
                        'anchor' => 'learn-nav',
                        'title' => 'Learn sections',
                        'body' => 'Switch between your dashboard, the weekly rankings and your progress.',
                    ],
                    [
                        'anchor' => 'learn-goal',
                        'title' => 'Daily goal',
                        'body' => 'Set a daily XP target. Every quiz and lesson earns XP and keeps your streak going.',
                    ],
                    [
                        'anchor' => 'learn-practice',
                        'title' => 'Practice',
                        'body' => 'Start a quiz here: articles, plurals, vocabulary, prepositions and grammar lessons.',
                    ],
                ],
            ],
        ];
    }

    /**
     * Everything the browser engine needs, with section pages resolved to paths.
     *
     * @return TourConfig
     */
    public static function config(User $user): array
    {
        return [
            'user' => self::stateKeyFor($user),
            'welcome' => [
                'title' => 'Welcome to SpeakLoudMate',
                'body' => 'Take a two-minute tour of the app. You will tap through each section yourself, so you know where everything is.',
                'start' => 'Start tour',
                'skip' => 'Not now',
            ],
            'sections' => array_map(
                fn (array $section): array => [...$section, 'path' => route($section['route'], [], false)],
                self::sections(),
            ),
            'more' => [
                'title' => 'Blog, FAQ and support',
                'body' => 'Read the blog and the FAQ from here. Need help? Open Support from your profile.',
                'mobile_body' => 'Open the menu for Claims, the blog, the FAQ and your support tickets.',
            ],
            'finish' => [
                'title' => 'You are ready',
                'body' => 'Add your languages and publish your first slot to get started. Replay this tour any time with "Take the tour", in the menu or on your profile.',
                'done' => 'Done',
                'action' => [
                    'label' => 'Complete my profile',
                    'path' => route('profile.edit', [], false),
                ],
            ],
            'labels' => [
                'next' => 'Next',
                'back' => 'Back',
                'tap' => 'Tap :target to continue.',
                'menu' => ':label is in the menu. Tap the menu button to open it.',
                'go' => 'Go to :label',
                'progress' => ':current of :total',
            ],
        ];
    }

    /**
     * Opaque per-user key so tour progress kept in the browser tab is never
     * carried over to a different account that signs in on the same tab.
     */
    private static function stateKeyFor(User $user): string
    {
        return substr(hash('sha256', 'product-tour:'.$user->getKey()), 0, 16);
    }
}
