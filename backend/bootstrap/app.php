<?php

use App\Exceptions\BusinessRuleException;
use App\Http\Middleware\CheckSessionActivity;
use App\Http\Middleware\RequirePasswordChange;
use App\Support\ErrorPage;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Exceptions\UnauthorizedException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // API only: there is no `login` page to redirect guests to. Without this,
        // a request that doesn't send Accept: application/json (e.g. a browser
        // tab) crashes with "Route [login] not defined" instead of a 401.
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'session.activity' => CheckSessionActivity::class,
            'password.change' => RequirePasswordChange::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API only: every error is JSON, even to a browser (no framework HTML error pages)
        $exceptions->shouldRenderJsonWhen(fn () => true);

        // a business rule refused the action: { message } with its status (422)
        $exceptions->render(
            fn (BusinessRuleException $e) => response()->json(['message' => $e->getMessage()], $e->status()),
        );

        // a missing permission / role: 403 — the SPA leaves it to the page and
        // only signs out on 401 (no or expired token)
        $exceptions->render(
            fn (UnauthorizedException $e) => response()->json(['message' => 'You do not have permission to do that.'], 403),
        );

        // a client error (404, 405, 429, abort(4xx)…): a browser gets a neutral HTML
        // page; everyone else { message } only. Never the
        // exception, file or trace, even with APP_DEBUG on. A missing record (route
        // model binding) says so; an unknown path just "Not Found." (no path echoed).
        // 5xx falls through to Laravel, so local debugging keeps its trace.
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            $status = $e->getStatusCode();
            if ($status >= 500) {
                return null;
            }

            // a person in a browser: a plain error page (App\Support\ErrorPage)
            if (ErrorPage::wanted($request)) {
                return ErrorPage::response($status, $e->getHeaders());
            }

            $message = match (true) {
                $e instanceof NotFoundHttpException => $request->is('api/*') && $e->getPrevious() instanceof ModelNotFoundException
                    ? 'Record not found.' : 'Not Found.',
                $e instanceof MethodNotAllowedHttpException => 'Method Not Allowed.',
                default => $e->getMessage() ?: (Response::$statusTexts[$status] ?? 'Error'),
            };

            return response()->json(['message' => $message], $status, $e->getHeaders());
        });
    })->create();
