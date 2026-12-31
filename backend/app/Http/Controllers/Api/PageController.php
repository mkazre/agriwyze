<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\Locked;
use App\Http\Controllers\Controller;
use App\Http\Controllers\FarmsController;
use App\Http\Middleware\KnownHost;
use App\Support\CurrentFarm;
use App\Support\Hq;
use App\Support\Journey;
use App\Support\Menu;
use App\Support\Native;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Page;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opens any page of the farm panel or of our own panel for the phone, or sends one of its forms.
 *
 * The page runs through its own route, so sign-in, role, package, limits and the chosen farm
 * (X-Farm-Id) are checked by the very same code as in the browser. There is no second set of rules.
 */
class PageController extends Controller
{
    /** Only for the browser: cookies, its session and the form token. The phone sends its own token each time. */
    private const BROWSER = [EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ValidateCsrfToken::class, KnownHost::class];

    public function __construct(private Router $router) {}

    /** What this person may open, in the same sections as on the website. */
    public function menu(Request $request)
    {
        $data = $request->validate(['panel' => 'nullable|in:farm,platform']);
        $platform = ($data['panel'] ?? 'farm') === 'platform';
        abort_if($platform && ! $request->user()->is_super, 404);
        if (! $platform) {
            $farm = $request->user()->farms()->when($request->header('X-Farm-Id'), fn ($q, $id) => $q->whereKey($id))->first();
            abort_unless($farm, 403, 'You do not have access to this farm.');
            app(CurrentFarm::class)->set($farm, $farm->pivot->role);
            abort_unless(app(\App\Support\Access::class)->has('mobile'), 403, 'Your package does not include the phone app.');
        }
        $shown = $platform ? null : collect(app(Journey::class)->menu($request->user())[0])->flatMap(fn ($s) => $s[1])->pluck(0);

        return ['menu' => collect($platform ? Menu::platform() : Menu::allowed())->map(fn ($s, $name) => ['name' => $name, 'icon' => $s[0], 'links' => array_map(fn ($l) => ['url' => $l[0], 'name' => $l[1], 'icon' => $l[3], 'about' => $l[6], 'ready' => $shown?->contains($l[0]) ?? true], $s[1])])->values()];
    }

    public function show(Request $request)
    {
        $url = $request->validate(['url' => 'required|string|max:2000'])['url'];
        if ($url === '/platform/books' && $request->user()->is_super) {
            // Our own books are a farm of their own, so the app changes to it.
            return ['farm' => Hq::join($request->user())->id, 'farms' => FarmsController::short($request->user())];
        }
        [$url, $response] = $this->open($request, 'GET', $url);

        return $this->answer($request, $url, $response);
    }

    /** "fields" keeps each box as [name, value], as a browser sends them. Files come beside it under their own names. */
    public function send(Request $request)
    {
        $d = $request->validate(['url' => 'required|string|max:2000', 'from' => 'nullable|string|max:2000', 'fields' => 'nullable|string|max:500000']);
        $pairs = array_filter((array) json_decode($d['fields'] ?? '[]', true), fn ($p) => is_array($p) && is_string($p[0] ?? null) && is_scalar($p[1] ?? null));
        parse_str(implode('&', array_map(fn ($p) => urlencode($p[0]).'='.urlencode((string) $p[1]), $pairs)), $fields);
        $method = strtoupper((string) ($fields['_method'] ?? 'POST'));
        abort_unless(in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true), 422);
        [$url, $response] = $this->open($request, $method, $d['url'], $fields, $request->allFiles(), $d['from'] ?? null);

        return $this->answer($request, $url, $response);
    }

    /** A picture or download that belongs to a page. */
    public function file(Request $request)
    {
        [, $response] = $this->open($request, 'GET', $request->validate(['url' => 'required|string|max:2000'])['url']);
        abort_if($this->isPage($response), 404);

        return $response;
    }

    /** The page as one document to print or keep as PDF. */
    public function paper(Request $request)
    {
        [, $response] = $this->open($request, 'GET', $request->validate(['url' => 'required|string|max:2000'])['url']);
        abort_unless($this->isPage($response), 404);
        $html = preg_replace(['~<script\b.*?</script>~s', '~<link\b[^>]*>~'], '', $response->getContent());

        return ['html' => str_replace('</head>', '<style>'.preg_replace('~@font-face\{[^}]*\}~', '', file_get_contents(public_path('css/app.css'))).'.side,.top .row:first-child button{display:none!important}.shell{display:block}</style></head>', $html)];
    }

    private function isPage(Response $r): bool
    {
        return $r instanceof Page && str_contains((string) $r->headers->get('Content-Type', 'text/html'), 'text/html');
    }

    private function answer(Request $request, string $url, Response $response)
    {
        if ($response instanceof RedirectResponse) {
            // Off our own pages, such as a payment page of a bank.
            return ['go' => $response->getTargetUrl()];
        }
        abort_unless($this->isPage($response), 422, 'This opens as a file.');

        return ['url' => $url, 'status' => $response->getStatusCode()] + Native::page($response->getContent());
    }

    /** @return array{0: string, 1: Response} the address it ended on, and the answer */
    private function open(Request $outer, string $method, string $url, array $fields = [], array $files = [], ?string $from = null): array
    {
        $app = app();
        $session = $app['session.store'];
        $session->flush();
        $session->setId(null);
        $redirect = $app['redirect'];
        $redirect->setSession($session);
        try {
            for ($hop = 0; $hop < 4; $hop++) {
                $path = $this->path($outer, $url);
                $sub = Request::create($outer->getSchemeAndHttpHost().$path, $method, $fields, [], $files, ['REMOTE_ADDR' => $outer->ip(), 'HTTP_ACCEPT' => 'text/html', 'HTTP_USER_AGENT' => $outer->userAgent() ?? 'app']);
                if ($farm = $outer->header('X-Farm-Id')) {
                    $sub->headers->set('X-Farm-Id', $farm);
                }
                $sub->headers->set('referer', $outer->getSchemeAndHttpHost().$this->path($outer, $from ?: $path));
                $sub->attributes->set('phone', true);
                $sub->setLaravelSession($session);
                $sub->setUserResolver(fn () => $outer->user());
                $app->instance('request', $sub);
                $response = $this->run($sub);
                if (! $response instanceof RedirectResponse) {
                    return [$path, $response];
                }
                $target = $response->getTargetUrl();
                if (! $this->ours($outer, $target)) {
                    return [$path, $response];
                }
                // What was flashed (a message, errors, what was typed) lasts for the next page only.
                $session->ageFlashData();
                [$url, $method, $fields, $files, $from] = [$target, 'GET', [], [], null];
            }
            abort(508, 'This page did not open. Please try again.');
        } finally {
            $session->flush();
            $app->instance('request', $outer);
        }
    }

    private function run(Request $sub): Response
    {
        /** @var Route $route */
        $route = $this->router->getRoutes()->match($sub);
        $sub->setRouteResolver(fn () => $route);
        $layers = array_filter($this->router->gatherRouteMiddleware($route), fn ($m) => ! is_string($m) || ! array_filter(self::BROWSER, fn ($b) => is_a(strtok($m, ':'), $b, true)));
        // Boxes left empty count as "nothing", as they do for every request from a browser.
        $layers = [TrimStrings::class, ConvertEmptyStringsToNull::class, ...$layers];
        try {
            return (new Pipeline(app()))->send($sub)->through($layers)->then(fn ($r) => Router::toResponse($r, $route->run()));
        } catch (ValidationException|Locked $e) {
            // Back to the form with what was typed, or the page that says what the package lacks.
            return app(ExceptionHandler::class)->render($sub, $e);
        }
    }

    private function ours(Request $outer, string $url): bool
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? null;
        // A farm's own address (its name before our domain) leads to the same pages.
        $known = $host === null || $host === $outer->getHost() || $host === config('farm.domain') || str_ends_with($host, '.'.config('farm.domain'));

        return $known && preg_match('~^/(admin|platform|pay|market|buyer)(/|$)~', $parts['path'] ?? '') === 1;
    }

    /** Only pages behind the sign-in, and the payment page they lead to. */
    private function path(Request $outer, string $url): string
    {
        abort_unless($this->ours($outer, $url) && ! str_contains($url, '..'), 404);
        $parts = parse_url($url);

        return $parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
