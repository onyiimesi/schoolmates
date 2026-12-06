<?php

namespace App\Providers;

use App\Models\Result;
use App\Models\StudentScore;
use App\Observers\ResultObserver;
use App\Observers\StudentScoreObserver;
use App\Services\SlowQueryMonitor;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        RateLimiter::for('apis', fn (Request $request) => $request->user() ?
            Limit::perMinute(60)->by($request->ip())
            : Limit::perMinute(10)->by($request->ip()));

        $this->configureCommands();
        $this->configureModels();
        $this->configureClassQueries();
        $this->configureUrl();

        resolve(SlowQueryMonitor::class)->register();

        Result::observe(ResultObserver::class);
        StudentScore::observe(StudentScoreObserver::class);
    }

    /**
     * Configure the application's command.
     */
    private function configureCommands(): void
    {
        DB::prohibitDestructiveCommands(
            $this->app->isProduction(),
        );
    }

    /**
     * Configure the application's models.
     */
    private function configureModels(): void
    {
        // Model::shouldBeStrict();
        Model::unguard();
        Model::automaticallyEagerLoadRelationships();
    }

    /**
     * Configure class-name aware database queries.
     *
     * Class names are stored in several legacy formats (e.g. "Ss1", "SS1"
     * and "SS 1"). The whereClass macro compares values using a normalized
     * lookup key so existing data keeps working without a data migration.
     */
    private function configureClassQueries(): void
    {
        Builder::macro('whereClass', function (string $column, ?string $value, string $boolean = 'and') {
            /** @var Builder $this */
            if ($value === null) {
                return $this->whereNull($column, $boolean);
            }

            $key = classNameLookupKey($value);
            $wrapped = $this->getQuery()->getGrammar()->wrap($column);

            return $this->whereRaw(
                "REPLACE(UPPER(TRIM({$wrapped})), ' ', '') = ?",
                [$key],
                $boolean
            );
        });
    }

    /**
     * Configure the application's URL.
     */
    private function configureUrl(): void
    {
        URL::formatScheme(true);
    }
}
