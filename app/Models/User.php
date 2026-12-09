<?php

namespace App\Models;

use App\Domain\Gamification\Models\ProcessedEvent;
use App\Domain\Gamification\Models\UserDailyActivity;
use App\Domain\Gamification\Models\UserGamificationProfile;
use App\Domain\Gamification\Models\XpTransaction;
use App\Domain\Learning\Models\ArticleQuizSession;
use App\Domain\Learning\Models\MeaningQuizSession;
use App\Domain\Learning\Models\PluralQuizSession;
use App\Domain\Learning\Models\UserSenseFlag;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use App\Support\SitemapBuilder;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class User extends Authenticatable implements FilamentUser, HasName, MustVerifyEmail
{
    use HasFactory, LogsActivity, Notifiable, SoftDeletes;

    protected static function booted(): void
    {
        static::saved(function (User $user): void {
            if ($user->wasRecentlyCreated || $user->wasChanged(['status'])) {
                SitemapBuilder::forgetCache();
            }
        });
        static::deleted(fn () => SitemapBuilder::forgetCache());
        static::restored(fn () => SitemapBuilder::forgetCache());
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return in_array($this->role, ['admin', 'moderator', 'editor', 'reviewer'], true)
            && $this->status === 'active';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin' && $this->status === 'active';
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['admin', 'moderator'], true);
    }

    public function isDictionaryStaff(): bool
    {
        return in_array($this->role, ['admin', 'editor', 'reviewer'], true)
            && $this->status === 'active';
    }

    public function canReviewDictionary(): bool
    {
        return in_array($this->role, ['admin', 'reviewer'], true)
            && $this->status === 'active';
    }

    public function getFilamentName(): string
    {
        $this->loadMissing('profile');

        $profile = $this->profile;

        if ($profile instanceof UserProfile && filled($profile->display_name)) {
            return $profile->display_name;
        }

        return $this->email ?? 'User';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['email', 'role', 'status', 'banned_at', 'ban_reason'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmail);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPassword($token));
    }

    protected $fillable = [
        'uuid',
        'email',
        'password',
        'terms_accepted_at',
        'terms_version',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'banned_at' => 'datetime',
            'last_login_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'product_tour_seen_at' => 'datetime',
            'role' => 'string',
            'status' => 'string',
        ];
    }

    /**
     * @return HasOne<UserProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function hasPassword(): bool
    {
        return filled($this->password);
    }

    public function hasGoogleAccount(): bool
    {
        return $this->socialAccounts()
            ->where('provider', SocialAccount::PROVIDER_GOOGLE)
            ->exists();
    }

    public function languages(): HasMany
    {
        return $this->hasMany(UserLanguage::class);
    }

    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Interest::class, 'user_interests');
    }

    public function tags(): HasMany
    {
        return $this->hasMany(UserTag::class);
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    public function sentClaims(): HasMany
    {
        return $this->hasMany(Claim::class, 'sender_id');
    }

    public function receivedClaims(): HasMany
    {
        return $this->hasMany(Claim::class, 'receiver_id');
    }

    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(UserNotificationPreference::class);
    }

    public function conversationsAsA(): HasMany
    {
        return $this->hasMany(Conversation::class, 'user_a_id');
    }

    public function conversationsAsB(): HasMany
    {
        return $this->hasMany(Conversation::class, 'user_b_id');
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class, 'reporter_id');
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function blogPosts(): HasMany
    {
        return $this->hasMany(BlogPost::class, 'author_id');
    }

    /**
     * @return HasMany<ArticleQuizSession, $this>
     */
    public function articleQuizSessions(): HasMany
    {
        return $this->hasMany(ArticleQuizSession::class);
    }

    /**
     * @return HasMany<PluralQuizSession, $this>
     */
    public function pluralQuizSessions(): HasMany
    {
        return $this->hasMany(PluralQuizSession::class);
    }

    /**
     * @return HasMany<MeaningQuizSession, $this>
     */
    public function meaningQuizSessions(): HasMany
    {
        return $this->hasMany(MeaningQuizSession::class);
    }

    /**
     * @return HasMany<UserSenseFlag, $this>
     */
    public function senseFlags(): HasMany
    {
        return $this->hasMany(UserSenseFlag::class);
    }

    /**
     * @return HasOne<UserGamificationProfile, $this>
     */
    public function gamificationProfile(): HasOne
    {
        return $this->hasOne(UserGamificationProfile::class);
    }

    /**
     * @return HasMany<XpTransaction, $this>
     */
    public function xpTransactions(): HasMany
    {
        return $this->hasMany(XpTransaction::class);
    }

    /**
     * @return HasMany<UserDailyActivity, $this>
     */
    public function dailyActivities(): HasMany
    {
        return $this->hasMany(UserDailyActivity::class);
    }

    /**
     * @return HasMany<ProcessedEvent, $this>
     */
    public function gamificationProcessedEvents(): HasMany
    {
        return $this->hasMany(ProcessedEvent::class);
    }

    public function blockedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_blocks', 'blocker_id', 'blocked_id');
    }

    public function blockedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_blocks', 'blocked_id', 'blocker_id');
    }
}
