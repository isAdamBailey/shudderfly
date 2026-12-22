<?php

namespace App\Http\Controllers;

use App\Events\MessageCreated;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Jobs\IncrementBookReadCount;
use App\Models\Book;
use App\Models\Category;
use App\Models\Message;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\Song;
use App\Models\User;
use App\Services\PopularityService;
use App\Services\UserTaggingService;
use App\Services\VoiceSearchService;
use App\Support\MonthBooks;
use App\Support\QuietFlash;
use App\Support\ReadThrottle;
use App\Support\ThemeBooks;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class BookController extends Controller
{
    /** How many books a page of category() holds. */
    public const PER_PAGE = 10;

    public function __construct(
        private PopularityService $popularityService,
        private VoiceSearchService $voiceSearchService,
        private UserTaggingService $userTaggingService
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        $search = $request->search;

        if ($search) {
            $queries = $this->voiceSearchService->expandQuery(
                $this->voiceSearchService->preprocessQuery($search)
            );

            $searchCategories = Category::query()
                ->with(['books' => function ($book) use ($queries) {
                    $book->where(function ($q) use ($queries) {
                        foreach ($queries as $term) {
                            $q->orWhere(function ($q2) use ($term) {
                                $q2->where('title', 'LIKE', '%'.$term.'%')
                                    ->orWhere('excerpt', 'LIKE', '%'.$term.'%');
                            });
                        }
                    })->with('coverImage');
                },
                ])
                ->orderBy('name')
                ->get();
        }

        $categories = Category::all()->map->only(['id', 'name'])->sortBy('name')->values()->toArray();

        // Get theme label if a theme is active, otherwise fall back to the current month
        $currentTheme = HandleInertiaRequests::getCurrentTheme();
        $themeLabel = null;
        if ($currentTheme) {
            $themeLabel = ThemeBooks::getLabel($currentTheme);
        }

        return Inertia::render('Books/Index', [
            'categories' => $categories,
            'searchCategories' => $searchCategories ?? null,
            'search' => $search,
            'themeLabel' => $themeLabel,
            'monthLabel' => MonthBooks::isActive() ? MonthBooks::getLabel() : null,
            // Only the new-book form reads it, so the page asks for it when the form opens.
            'authors' => Inertia::optional(fn () => $request->user()->can('edit pages')
                ? $this->authorOptions()
                : []),
        ]);
    }

    /**
     * Display books by category.
     */
    public function category(Request $request): JsonResponse
    {
        $categoryName = $request->categoryName;
        $books = match ($categoryName) {
            'popular' => Book::query()
                ->with('coverImage')
                ->orderBy('read_count', 'desc')
                ->orderBy('id')
                ->paginate(self::PER_PAGE),
            'forgotten' => Book::query()
                ->with('coverImage')
                ->orderBy('read_count')
                ->orderBy('id')
                ->paginate(self::PER_PAGE),
            'themed' => ThemeBooks::getBooksForThemePaginated(
                HandleInertiaRequests::getCurrentTheme() ?? '',
                self::PER_PAGE
            ),
            'month' => MonthBooks::getBooksForMonthPaginated(self::PER_PAGE),
            default => Category::where('name', $categoryName)->first()
                ?->books()
                ->with('coverImage')
                ->paginate(self::PER_PAGE)
                ?? Book::query()
                    ->with('coverImage')
                    ->paginate(self::PER_PAGE)
        };

        $books->appends($request->all())->links();

        return response()->json([
            'books' => $books,
        ]);
    }

    /**
     * Store a newly created resource in storage.
     *
     *
     * @throws ValidationException
     */
    public function store(StoreBookRequest $request): Redirector|RedirectResponse|Application
    {
        $book = Book::create($request->validated());

        return QuietFlash::on(redirect(route('books.show', $book)), __('messages.book.created', ['title' => $book->title]));
    }

    /**
     * Display the specified resource.
     */
    public function show(Book $book, Request $request): Response
    {
        $canEditPages = auth()->user()->can('edit pages');
        $canIncrement = auth()->user()->cannot('edit profile')
            && ! $request->has('page');

        if ($canIncrement) {
            // Per-actor throttle: only count one view per user/session/IP per 5 minutes (cache only)
            $cacheKey = ReadThrottle::cacheKey('book', $book->id, $request);
            $throttleSeconds = 5 * 60;
            $fingerprint = ReadThrottle::fingerprint($request);
            try {
                if (Cache::add($cacheKey, 1, now()->addSeconds($throttleSeconds))) {
                    // Added successfully => no recent view by this actor
                    ReadThrottle::dispatchJob(new IncrementBookReadCount($book, $fingerprint));
                }
            } catch (\Throwable $e) {
                // If cache is unavailable/misconfigured, skip increment to avoid inflation
            }
        }

        $youtubeEnabled = SiteSetting::where('key', 'youtube_enabled')->first()->value;
        $sort = $request->query('sort', 'newest');

        $pages = $book->pages()
            ->notBlocked()
            ->when(! $youtubeEnabled, fn ($query) => $query->whereNull('video_link'))
            ->when($sort === 'popular', fn ($query) => $query->reorder()->orderBy('read_count', 'desc'))
            ->when($sort === 'oldest', fn ($query) => $query->reorder()->orderBy('created_at', 'asc'))
            ->paginate();

        $similarBooks = null;
        $relatedSongs = null;
        if ($pages->currentPage() == $pages->lastPage()) {
            $similarBooks = $this->getSimilarBooks($book);
            $relatedSongs = $this->getRelatedSongs($book);
        }

        $categories = $canEditPages
            ? Category::all()->map->only(['id', 'name'])->sortBy('name')->values()->toArray()
            : null;

        $authors = $canEditPages
            ? $this->authorOptions()
            : [];

        $books = $canEditPages
            ? Book::all()->map->only(['id', 'title'])->sortBy('title')->values()->toArray()
            : [];

        // Add popularity percentage to the book
        $book->load(['coverImage', 'category']);
        $book->popularity_percentage = $this->popularityService->calculatePopularity($book);

        return Inertia::render('Book/Show', [
            'book' => $book,
            'pages' => $pages,
            'sort' => $sort,
            'authors' => $authors,
            'categories' => $categories,
            'books' => $books,
            'similarBooks' => Inertia::defer(fn () => $similarBooks),
            'relatedSongs' => Inertia::defer(fn () => $relatedSongs),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateBookRequest $request, Book $book): Application|RedirectResponse|Redirector
    {
        $book->update($request->validated());

        // If book location was updated, keep all pages in sync with the book's location
        if ($request->has('latitude') || $request->has('longitude')) {
            $book->pages()->update([
                'latitude' => $book->latitude,
                'longitude' => $book->longitude,
            ]);
        }

        return QuietFlash::on(redirect(route('books.show', Book::find($book->id))), __('messages.book.updated', ['title' => $book->title]));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Book $book): Redirector|RedirectResponse|Application
    {
        // Get all pages and delete their S3 assets
        foreach ($book->pages as $page) {
            // Get raw database values, not the accessor-transformed URLs
            $rawMediaPoster = $page->getAttributes()['media_poster'] ?? null;
            $rawMediaPath = $page->getAttributes()['media_path'] ?? null;

            if (! empty($rawMediaPoster)) {
                Storage::disk('s3')->delete($rawMediaPoster);
            }
            if (! empty($rawMediaPath)) {
                Storage::disk('s3')->delete($rawMediaPath);
            }
        }

        // Through the model, so each page is counted. The search index comes
        // last, in one call: if it can't be reached, no page is left behind
        // without its files.
        Page::withoutSyncingToSearch(fn () => $book->pages->each->delete());
        $book->delete();
        $book->pages->unsearchable();

        return QuietFlash::on(redirect(route('books.index')), __('messages.book.deleted', ['title' => $book->title]));
    }

    /**
     * Get books with similar words in title or excerpt.
     */
    private function getSimilarBooks(Book $book): ?Collection
    {
        $words = array_unique(array_merge(
            explode(' ', strtolower($book->title)),
            explode(' ', strtolower($book->excerpt))
        ));

        $ignoreWords = [
            'all', 'the', 'on', 'in', 'and', 'or', 'of', 'to', 'a', 'an', 'up', 'down', 'is', 'it', 'as', 'at', 'by',
            'for', 'from', 'with', 'be', 'are', 'were', 'was', 'will', 'can', 'may', 'have', 'has', 'had', 'do', 'does',
            'did', 'not', 'no', 'so', 'if', 'but', 'how', 'why', 'what', 'who', 'we', 'me', 'wa', 'ny', 'az', 'mo',
            'ca', 'la', 'out', 'over', 'under', 'again', 'further',
        ];
        $words = array_filter($words, fn ($word) => ! is_numeric($word) && ! empty($word) && ! in_array(strtolower($word), $ignoreWords));
        if (empty($words)) {
            return null;
        }

        $query = Book::query()
            ->where('id', '!=', $book->id)
            ->with('coverImage')
            ->where(function ($q) use ($words) {
                foreach ($words as $word) {
                    $q->orWhereRaw('LOWER(title) LIKE ?', ['%'.$word.'%']);
                }
            })
            ->orderByDesc('created_at');

        $similarBooks = $query->get();

        return $similarBooks->isEmpty() ? null : $similarBooks;
    }

    private function getRelatedSongs(Book $book): ?Collection
    {
        $musicEnabled = SiteSetting::where('key', 'music_enabled')->first()?->value ?? true;
        if (! $musicEnabled) {
            return null;
        }

        $title = trim($book->title);
        if (mb_strlen($title) < 3) {
            return null;
        }

        $songs = Song::query()
            ->whereRelatedToBookTitle($title)
            ->orderByDesc('read_count')
            ->limit(20)
            ->get();

        return $songs->isEmpty() ? null : $songs;
    }

    public function share(Book $book, Request $request): RedirectResponse
    {
        $setting = SiteSetting::where('key', 'messaging_enabled')->first();
        $messagingEnabled = $setting && ($setting->getAttributes()['value'] ?? $setting->value) === '1';

        if (! $messagingEnabled) {
            return back()->withErrors(['message' => __('messages.messaging.disabled')]);
        }

        $validated = $request->validate([
            'tagged_user_ids' => ['sometimes', 'array'],
            'tagged_user_ids.*' => ['integer', 'exists:users,id'],
        ]);

        $taggedUserIds = $validated['tagged_user_ids'] ?? [];
        if (! is_array($taggedUserIds)) {
            $taggedUserIds = [];
        }

        $taggedUser = null;
        if ($taggedUserIds !== []) {
            $taggedUser = User::select('id', 'name')->find($taggedUserIds[0]);
        }

        $shareMessage = __('messages.book_shared', ['title' => $book->title]);
        if ($taggedUser) {
            $shareMessage = $shareMessage.' @'.$taggedUser->name;
        }

        $message = Message::create([
            'user_id' => $request->user()->id,
            'message' => $shareMessage,
            'book_id' => $book->id,
        ]);

        $message->load(['book.coverImage', 'user']);

        if ($taggedUserIds !== []) {
            $this->userTaggingService->notifyTaggedUsers(
                $taggedUserIds,
                $request->user(),
                $message,
                'message'
            );
        }
        event(new MessageCreated($message));

        return redirect()->back()->with('success', __('messages.book.shared'));
    }

    /**
     * Everyone a book can be credited to, for the new- and edit-book forms
     * (they only show names).
     */
    private function authorOptions(): Collection
    {
        return User::orderBy('name')->get(['id', 'name']);
    }
}
