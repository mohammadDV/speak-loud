<?php

namespace App\Providers;

use App\Domain\Dictionary\Models\Lexeme;
use App\Domain\Dictionary\Models\Sense;
use App\Domain\Dictionary\Policies\LexemePolicy;
use App\Domain\Dictionary\Policies\SensePolicy;
use App\Repositories\BlogPostRepository;
use App\Repositories\ClaimRepository;
use App\Repositories\Contracts\IBlogPostRepository;
use App\Repositories\Contracts\IClaimRepository;
use App\Repositories\Contracts\IConversationRepository;
use App\Repositories\Contracts\IMessageRepository;
use App\Repositories\Contracts\IScheduleRepository;
use App\Repositories\Contracts\ITicketRepository;
use App\Repositories\Contracts\IUserRepository;
use App\Repositories\ConversationRepository;
use App\Repositories\MessageRepository;
use App\Repositories\ScheduleRepository;
use App\Repositories\TicketRepository;
use App\Repositories\UserRepository;
use App\Services\Uploads\S3UploadService;
use App\Support\FormFeedback;
use App\Support\Seo;
use Filament\Forms\Components\FileUpload;
use Filament\Tables\Columns\ImageColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use League\Flysystem\UnableToCheckFileExistence;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

use function Livewire\on;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(IUserRepository::class, UserRepository::class);
        $this->app->bind(IScheduleRepository::class, ScheduleRepository::class);
        $this->app->bind(IClaimRepository::class, ClaimRepository::class);
        $this->app->bind(IConversationRepository::class, ConversationRepository::class);
        $this->app->bind(IMessageRepository::class, MessageRepository::class);
        $this->app->bind(IBlogPostRepository::class, BlogPostRepository::class);
        $this->app->bind(ITicketRepository::class, TicketRepository::class);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        Gate::policy(Lexeme::class, LexemePolicy::class);
        Gate::policy(Sense::class, SensePolicy::class);

        Seo::share();

        on('exception', function (mixed $component, mixed $e, callable $stopPropagation): void {
            if (! $component instanceof Component || ! $e instanceof ValidationException) {
                return;
            }

            FormFeedback::report($component, $e);
        });

        // Public S3 is for intentional CDN assets (avatars, blog covers). Sensitive
        // uploads must use a private disk with signed URLs instead.
        FileUpload::configureUsing(function (FileUpload $component): void {
            $component
                ->disk('s3')
                ->visibility('public')
                ->saveUploadedFileUsing(function (FileUpload $component, TemporaryUploadedFile $file) {
                    try {
                        if (! $file->exists()) {
                            return null;
                        }
                    } catch (UnableToCheckFileExistence) {
                        return null;
                    }

                    /** @var S3UploadService $uploader */
                    $uploader = app(S3UploadService::class);

                    return $uploader->storeTemporaryFile(
                        $file,
                        $component->getDirectory(),
                        $component->getUploadedFileNameForStorage($file),
                    );
                });
        });

        ImageColumn::configureUsing(function (ImageColumn $column): void {
            $column
                ->disk('s3')
                ->visibility('public');
        });
    }
}
