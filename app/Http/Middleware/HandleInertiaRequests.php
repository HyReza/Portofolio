<?php

namespace App\Http\Middleware;

use App\Models\Profile;
use App\Models\SiteSetting;
use App\Services\SeoService;
use Closure;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Symfony\Component\HttpFoundation\Response;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    public function handle(Request $request, Closure $next): Response
    {
        $response = parent::handle($request, $next);

        if (app(SeoService::class)->isNoIndexComponent('', $request)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'siteProfile' => fn () => Profile::ordered()->get()->keyBy('key')->map(fn ($p) => [
                'value_id' => $p->value_id,
                'value_en' => $p->value_en,
            ]),
            'seoBaseUrl' => fn () => app(SeoService::class)->baseUrl($request),
            'aiAssistantEnabled' => fn () => (bool) SiteSetting::getValue('ai_assistant_enabled', true),
        ];
    }
}
