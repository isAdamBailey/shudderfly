<?php

use App\Http\Controllers\AddedVoiceController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AiVoiceController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CollageController;
use App\Http\Controllers\CollagePageController;
use App\Http\Controllers\CommentReactionController;
use App\Http\Controllers\GameController;
use App\Http\Controllers\MessageCommentController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MessageReactionController;
use App\Http\Controllers\MovieCastController;
use App\Http\Controllers\MusicController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SoundsController;
use App\Http\Controllers\UnblockRequestController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WaveController;
use App\Http\Controllers\WorldClockController;
use App\Http\Controllers\YouTubeProxyController;
use App\Support\ClonedVoices;
use App\Support\WhatsNew;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

Route::middleware('auth')->group(function () {
    Route::get('/', [BookController::class, 'index'])->name('books.index');
    // Books used to live at /books; keep old links (and their ?search=) working.
    Route::get('/books', fn () => redirect()->route('books.index', request()->query()));
    Route::get('/dashboard', [UserController::class, 'dashboard'])->name('dashboard');
    Route::get('/books-category', [BookController::class, 'category'])->name('books.category');
    Route::get('/categories/{categoryName}', [CategoryController::class, 'show'])->name('categories.show');
    Route::get('/book/{book}', [BookController::class, 'show'])->name('books.show');
    Route::post('/book/{book}/share', [BookController::class, 'share'])->name('books.share');
    Route::get('/rules', function () {
        return Inertia::render('Rules', [
            'appName' => config('app.name'),
            'whatsNew' => WhatsNew::translated(),
        ]);
    })->name('rules');

    Route::get('/users/{user:email}', [UserController::class, 'show'])->name('users.show');

    // Its own limit's name, so waves don't share a count with the other
    // throttled routes. The wait between waves at one person is the controller's.
    Route::post('/waves/{user}', [WaveController::class, 'store'])
        ->middleware('throttle:30,1,waves')
        ->name('waves.store');

    Route::get('/photos', [PageController::class, 'index'])->name('pictures.index');

    Route::get('/pages/{page}', [PageController::class, 'show'])->name('pages.show');
    Route::patch('/pages/{page}/block', [PageController::class, 'block'])->name('pages.block');
    Route::post('/pages/{page}/share', [PageController::class, 'share'])->name('pages.share');
    Route::post('/pages/snapshot', [PageController::class, 'snapshot'])->name('pages.snapshot');
    Route::post('/contact-admins-email', [ProfileController::class, 'contactAdminsEmail'])
        ->name('profile.contact-admins-email');

    // The once-a-day rule lives in the controller, which owns the friendly
    // 429. This is a per-minute abuse cap only, deliberately a different
    // shape so the two can't be mistaken for each other.
    Route::post('/unblock-requests', [UnblockRequestController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('unblock-requests.store');

    Route::post('/ai-voice', [AiVoiceController::class, 'speak'])
        ->middleware('throttle:60,1')
        ->name('ai-voice.speak');

    Route::post('/ai-voice/prefetch', [AiVoiceController::class, 'prefetch'])
        ->middleware('throttle:30,1')
        ->name('ai-voice.prefetch');

    Route::patch('/profile/avatar', [ProfileController::class, 'updateAvatar'])->name('profile.avatar.update');
    Route::patch('/profile/notifications/preferences', [ProfileController::class, 'updateNotificationPreferences'])
        ->name('profile.notifications.preferences');
    Route::patch('/profile/locale/preference', [ProfileController::class, 'updateLocalePreference'])
        ->name('profile.locale.preference');

    Route::get('/account', [ProfileController::class, 'edit'])->name('profile.edit');

    Route::group(['middleware' => ['can:edit profile']], function () {
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    });

    Route::get('/collages', [CollageController::class, 'index'])->name('collages.index');
    Route::get('/collages/archived', [CollageController::class, 'archived'])->name('collages.archived');
    Route::post('/collages/{collage}/share', [CollageController::class, 'share'])->name('collages.share');

    Route::get('/games', [GameController::class, 'index'])->name('games.index');
    Route::post('/games/invite', [GameController::class, 'invite'])
        ->middleware('throttle:10,1')
        ->name('games.invite');
    Route::get('/games/{game}', [GameController::class, 'oldPage'])->name('games.old-page');
    Route::post('/games/{game}/share-score', [GameController::class, 'shareScore'])->name('games.share-score');

    // The Movies page is the Library hall's podium now: an old link or
    // bookmark opens the world there, on the movie it named (GameController).
    Route::get('/movie-cast', fn (Request $request) => redirect()->route('games.index', [
        'movie' => $request->query('movieId', ''),
        'title' => $request->query('title'),
    ]))->name('movie-cast.index');
    Route::get('/api/movie-cast/search', [MovieCastController::class, 'search'])->name('movie-cast.search');
    Route::get('/api/movie-cast/{id}/credits', [MovieCastController::class, 'credits'])->name('movie-cast.credits');
    Route::get('/api/movie-cast/{id}/details', [MovieCastController::class, 'details'])->name('movie-cast.details');
    Route::get('/api/movie-cast/favorites', [MovieCastController::class, 'favoritesPage'])->name('movie-cast.favorites.index');
    Route::get('/api/movie-cast/favorites/all', [MovieCastController::class, 'favoritesList'])->name('movie-cast.favorites.list');
    Route::post('/movie-cast/favorites', [MovieCastController::class, 'storeFavorite'])->name('movie-cast.favorites.store');
    Route::delete('/movie-cast/favorites/{tmdbId}', [MovieCastController::class, 'destroyFavorite'])->name('movie-cast.favorites.destroy');
    Route::post('/movie-cast/share', [MovieCastController::class, 'share'])->name('movie-cast.share');

    Route::put('/api/world-clock/settings', [WorldClockController::class, 'updateSettings'])
        ->name('world-clock.settings.update');
    Route::put('/api/world-clock/logo', [WorldClockController::class, 'updateLogo'])
        ->name('world-clock.logo.update');
    Route::post('/api/world-clock/timer', [WorldClockController::class, 'startTimer'])
        ->name('world-clock.timer.start');
    Route::delete('/api/world-clock/timer', [WorldClockController::class, 'stopTimer'])
        ->name('world-clock.timer.stop');
    Route::get('/api/world-clock/cities/search', [WorldClockController::class, 'searchCities'])
        ->name('world-clock.cities.search');

    Route::post('/collage-page', [CollagePageController::class, 'store'])->name('collage-page.store');

    Route::get('/music', [MusicController::class, 'index'])->name('music.index');
    // Constrained so this wildcard cannot swallow literal /music/<verb> routes
    // registered later, such as music.sync-status below.
    Route::get('/music/{song}', [MusicController::class, 'show'])->whereNumber('song')->name('music.show');
    Route::post('/music/{song}/increment-read-count', [MusicController::class, 'incrementReadCount'])->name('music.increment-read-count');
    Route::post('/music/{song}/share', [MusicController::class, 'share'])->name('music.share');

    Route::get('/sounds', fn () => redirect()->route('games.index', ['scene' => 'guster-house.exhibit']))
        ->name('sounds.index');
    Route::patch('/sounds/{sound}/block', [SoundsController::class, 'block'])->name('sounds.block');
    Route::post('/sounds/{sound}/share', [SoundsController::class, 'share'])->name('sounds.share');

    Route::get('/api/youtube-iframe-api', [YouTubeProxyController::class, 'iframeApi'])->name('youtube.iframe-api');

    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/{message}', [MessageController::class, 'show'])->name('messages.show');
    Route::post('/messages', [MessageController::class, 'store'])->name('messages.store');
    Route::post('/messages/{message}/reactions', [MessageReactionController::class, 'store'])->name('messages.reactions.store');
    Route::delete('/messages/{message}/reactions', [MessageReactionController::class, 'destroy'])->name('messages.reactions.destroy');
    Route::post('/messages/{message}/comments', [MessageCommentController::class, 'store'])->name('messages.comments.store');
    Route::post('/messages/{message}/comments/{comment}/reactions', [CommentReactionController::class, 'store'])->name('messages.comments.reactions.store');
    Route::delete('/messages/{message}/comments/{comment}/reactions', [CommentReactionController::class, 'destroy'])->name('messages.comments.reactions.destroy');
    Route::get('/profile/notifications', [ProfileController::class, 'notifications'])->name('profile.notifications');
    Route::post('/notifications/{id}/read', [ProfileController::class, 'markNotificationAsRead'])->name('notifications.read');
    Route::post('/notifications/read-all', [ProfileController::class, 'markAllNotificationsAsRead'])->name('notifications.read-all');
    Route::delete('/notifications/{id}', [ProfileController::class, 'deleteNotification'])->name('notifications.delete');

    Route::group(['middleware' => ['can:edit pages']], function () {
        Route::post('/books', [BookController::class, 'store'])->name('books.store');
        Route::put('/books/{book}', [BookController::class, 'update'])->name('books.update');
        Route::delete('/books/{book}', [BookController::class, 'destroy'])->name('books.destroy');

        Route::post('/pages', [PageController::class, 'store'])->name('pages.store');
        Route::post('/pages/bulk-action', [PageController::class, 'bulkAction'])->name('pages.bulk-action');
        Route::post('/pages/unblock-all', [PageController::class, 'unblockAll'])->name('pages.unblock-all');
        // Bell-notification twin of the emailed link: scoped to the ask so it
        // cannot be honoured twice.
        Route::post('/unblock-requests/{unblockRequest}/unblock', [UnblockRequestController::class, 'unblock'])
            ->name('unblock-requests.unblock');
        Route::post('/pages/{page}', [PageController::class, 'update'])->name('pages.update');
        Route::delete('/pages/{page}', [PageController::class, 'destroy'])->name('pages.destroy');

        Route::delete('/collage-page/{collage}/{page}', [CollagePageController::class, 'destroy'])->name('collage-page.destroy');
        Route::patch('/collage-page/{collage}/{page}', [CollagePageController::class, 'update'])->name('collage-page.update');

        Route::post('/sounds', [SoundsController::class, 'store'])->name('sounds.store');
        Route::put('/sounds/{sound}', [SoundsController::class, 'update'])->name('sounds.update');
        Route::delete('/sounds/{sound}', [SoundsController::class, 'destroy'])->name('sounds.destroy');

        Route::put('/world-clock/labels', [WorldClockController::class, 'updateLabel'])
            ->name('world-clock.labels.update');

    });

    Route::group(['middleware' => ['can:admin']], function () {
        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
        Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

        Route::post('/collages', [CollageController::class, 'store'])->name('collages.store');
        Route::patch('/collages/{collage}/archive', [CollageController::class, 'archive'])->name('collages.archive');
        Route::delete('/collages/{collage}', [CollageController::class, 'destroy'])->name('collages.destroy');
        Route::patch('/collages/{collage}/restore', [CollageController::class, 'restore'])->name('collages.restore');
        Route::put('/collages/{collage}', [CollageController::class, 'update'])->name('collages.update');
        Route::post('/collages/{collage}/generate-pdf', [CollageController::class, 'generatePdf'])->name('collages.generate-pdf');

        Route::post('/music/sync', [MusicController::class, 'sync'])->name('music.sync');
        Route::get('/music/sync-status', [MusicController::class, 'syncStatus'])->name('music.sync-status');
        Route::post('/music', [MusicController::class, 'store'])->name('music.store');
        Route::delete('/music/{song}', [MusicController::class, 'destroy'])->name('music.destroy');

        Route::put('/admin/permissions', [AdminController::class, 'update'])->name('admin.permissions');
        Route::delete('/admin', [AdminController::class, 'destroy'])->name('admin.destroy');

        // Throttles with a prefix of their own: without one, every route's
        // counts share one tally per user, and the screen polls the list.
        Route::prefix('/admin/voices')->name('admin.added-voices.')->middleware('can:super admin')->group(function () {
            Route::middleware('throttle:120,1,added-voices')->group(function () {
                Route::get('/', [AddedVoiceController::class, 'index'])->name('index');
                Route::get('/{voice}/audio/{take}/{clip}', [AddedVoiceController::class, 'audio'])
                    ->whereIn('clip', ['sample', ...array_keys(ClonedVoices::AUDITION_LINES)])
                    ->name('audio');
            });

            // These send a recording to the provider, and are billed.
            Route::middleware('throttle:10,1,added-voices-make')->group(function () {
                Route::post('/', [AddedVoiceController::class, 'store'])->name('store');
                Route::post('/{voice}/sample', [AddedVoiceController::class, 'replace'])->name('replace');
                Route::post('/{voice}/retry', [AddedVoiceController::class, 'retry'])->name('retry');
            });

            Route::middleware('throttle:30,1,added-voices-change')->group(function () {
                Route::post('/{voice}/accept', [AddedVoiceController::class, 'accept'])->name('accept');
                Route::patch('/{voice}', [AddedVoiceController::class, 'rename'])->name('rename');
                Route::put('/{voice}/offer', [AddedVoiceController::class, 'offer'])->name('offer');
                Route::delete('/{voice}/offer', [AddedVoiceController::class, 'stopOffering'])->name('stop-offering');
                Route::delete('/{voice}', [AddedVoiceController::class, 'destroy'])->name('destroy');
            });
        });

        Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');

        Route::delete('/messages/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');
        Route::delete('/messages/{message}/comments/{comment}', [MessageCommentController::class, 'destroy'])->name('messages.comments.destroy');

        Route::post('/users/{user:email}/regenerate-weekly-overview', [UserController::class, 'regenerateWeeklyOverview'])
            ->name('users.regenerate-weekly-overview');
    });
});

/*
 * Reached from the admin alert email, so these must work for a logged-out
 * admin. The GET only renders a page that immediately POSTs, which keeps mail
 * scanners and link prefetchers from unblocking anything.
 *
 * Not the only way to consume an ask: the bell does it too, via the
 * authenticated `unblock-requests.unblock` route in the `edit pages` group.
 */
Route::middleware(['signed.guest', 'throttle:20,1'])->group(function () {
    Route::get('/unblock-requests/{unblockRequest}/approve/{user}', [UnblockRequestController::class, 'approve'])
        ->name('unblock-requests.approve');
    Route::post('/unblock-requests/{unblockRequest}/approve/{user}', [UnblockRequestController::class, 'perform'])
        ->name('unblock-requests.perform');
});

Route::fallback(function () {
    return Inertia::render('Error', ['status' => 404]);
})->name('404.show');

require __DIR__.'/auth.php';
