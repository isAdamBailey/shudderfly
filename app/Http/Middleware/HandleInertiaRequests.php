<?php

namespace App\Http\Middleware;

use App\Models\SiteSetting;
use App\Models\User;
use App\Models\WorldClockSetting;
use App\Support\AiVoice;
use App\Support\ClonedVoices;
use App\Support\WorldClockState;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Tightenco\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     *
     * @return string|null
     */
    public function version(Request $request)
    {
        return parent::version($request);
    }

    public function handle(Request $request, \Closure $next)
    {
        if ($request->is('broadcasting/*')) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }

    /**
     * The seasonal themes the CSS, the Tailwind variants and ThemeBooks know
     * about. FORCE_THEME is checked against this so a typo falls back to the
     * month instead of shipping a theme name nothing styles.
     */
    public const THEMES = ['christmas', 'fireworks', 'halloween'];

    /**
     * Get the current theme based on the date, unless FORCE_THEME pins it.
     */
    public static function getCurrentTheme(): string
    {
        $forced = (string) config('app.force_theme');

        if (in_array($forced, self::THEMES, true)) {
            return $forced;
        }

        return match (now()->month) {
            12 => 'christmas',
            7 => 'fireworks',
            10 => 'halloween',
            default => '',
        };
    }

    /**
     * Define the props that are shared by default.
     *
     * @return mixed[]
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $userArray = null;
        if ($user) {
            // Make ID visible for authenticated user (needed for Echo channels)
            $user->makeVisible(['id']);
            $userArray = $user;
        }

        $siteSettings = SiteSetting::all();
        $settings = $siteSettings->mapWithKeys(function ($setting) {
            $rawValue = $setting->getAttributes()['value'] ?? $setting->value;

            return [$setting->key => $rawValue];
        });

        return array_merge(parent::share($request), [
            'auth' => [
                'user' => $userArray,
            ],
            'users' => fn () => $request->user()
                ? User::select('id', 'name')->orderBy('name')->get()->makeVisible(['id'])
                : [],
            'unread_notifications_count' => function () use ($request) {
                if (! $request->user()) {
                    return 0;
                }

                return $request->user()->unreadNotifications()->count();
            },
            'csrf_token' => csrf_token(),
            'ziggy' => function () use ($request) {
                return array_merge((new Ziggy)->toArray(), [
                    'location' => $request->url(),
                ]);
            },
            'settings' => $settings,
            'theme' => self::getCurrentTheme(),
            'childName' => config('app.child_name'),
            'locale' => app()->getLocale(),
            // POST /ai-voice is for signed-in users only, so guests get no
            // gate and speak with the device voice. The voices anyone may
            // pick now, who speaks for anyone who never picked
            // (resolveAiVoice() in aiVoice.js), and what the added
            // voices among them are called.
            'aiVoice' => fn () => $request->user() && AiVoice::enabled($siteSettings)
                ? [
                    'voices' => ClonedVoices::available(),
                    'default' => ClonedVoices::default(),
                    'names' => (object) ClonedVoices::addedNames(),
                ]
                : null,
            'collageMaxPages' => (int) config('collage.max_pages'),
            'voiceClipMaxSeconds' => (int) config('voice_messages.max_seconds'),
            'broadcastChannelPrefix' => fn () => (string) config('broadcasting.channel_prefix'),
            'worldClock' => fn () => $request->user()
                ? WorldClockState::payload(WorldClockSetting::instance())
                : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'quiet' => fn () => $request->session()->get('quiet'),
                'error' => fn () => $request->session()->get('error'),
                'warning' => fn () => $request->session()->get('warning'),
                'info' => fn () => $request->session()->get('info'),
                'quota_exceeded' => fn () => $request->session()->get('quota_exceeded'),
                'open_song_id' => fn () => $request->session()->get('open_song_id'),
            ],
            'translations' => function () {
                $locale = app()->getLocale();
                $messagesPath = lang_path("{$locale}/messages.php");

                if (file_exists($messagesPath)) {
                    return require $messagesPath;
                }

                $enPath = lang_path('en/messages.php');
                if (file_exists($enPath)) {
                    return require $enPath;
                }

                return [];
            },
        ]);
    }
}
