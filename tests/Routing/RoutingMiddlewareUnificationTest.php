<?php

namespace Illuminate\Tests\Routing;

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Routing\CallableDispatcher;
use Illuminate\Routing\Contracts\CallableDispatcher as CallableDispatcherContract;
use Illuminate\Routing\MiddlewareNameResolver;
use Illuminate\Routing\MiddlewarePriority;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use PHPUnit\Framework\TestCase;

interface UnificationAuthContract
{
}

class UnificationAuditMiddleware
{
    public function handle($request, $next)
    {
        UnificationExecutionLog::$order[] = 'audit';

        return $next($request);
    }
}

class UnificationAuthMiddleware implements UnificationAuthContract
{
    public function handle($request, $next)
    {
        return $next($request);
    }
}

class UnificationBindingMiddleware
{
    public function handle($request, $next)
    {
        UnificationExecutionLog::$order[] = 'binding';

        return $next($request);
    }
}

class UnificationExecutionLog
{
    public static array $order = [];
}

class RoutingMiddlewareUnificationTest extends TestCase
{
    protected function tearDown(): void
    {
        UnificationExecutionLog::$order = [];

        Container::setInstance(null);
    }

    protected function router(array $aliases = [], array $groups = [], ?array $priority = null): Router
    {
        $container = new Container;
        $router = new Router(new Dispatcher($container), $container);
        $container->bind(CallableDispatcherContract::class, fn ($app) => new CallableDispatcher($app));

        foreach ($aliases as $name => $class) {
            $router->aliasMiddleware($name, $class);
        }

        foreach ($groups as $name => $middleware) {
            $router->middlewareGroup($name, $middleware);
        }

        if ($priority !== null) {
            $router->middlewarePriority = $priority;
        }

        return $router;
    }

    public function testEmptyParametersAreNormalizedIdenticallyByBothResolutionPaths()
    {
        $map = ['auth' => UnificationAuthMiddleware::class];

        $this->assertSame(
            UnificationAuthMiddleware::class,
            MiddlewareNameResolver::resolve('auth:', $map, [])
        );
        $this->assertSame(
            UnificationAuthMiddleware::class,
            MiddlewareNameResolver::resolve('auth', $map, [])
        );

        $this->assertSame(
            [UnificationAuthMiddleware::class, UnificationAuthMiddleware::class],
            MiddlewareNameResolver::resolve('group', $map, ['group' => ['auth:', 'auth']])
        );

        $this->assertSame(
            UnificationAuthMiddleware::class.':web',
            MiddlewareNameResolver::resolve('auth:web', $map, [])
        );
        $this->assertSame(
            UnificationAuthMiddleware::class.':60,1',
            MiddlewareNameResolver::resolve('auth:60,1', $map, [])
        );
    }

    public function testTheSameGroupEnteredByDifferentEntriesIsOrderedIdentically()
    {
        $priority = [UnificationAuthContract::class, UnificationBindingMiddleware::class];
        $aliases = ['audit' => UnificationAuditMiddleware::class, 'auth' => UnificationAuthMiddleware::class];
        $group = [UnificationAuditMiddleware::class, UnificationBindingMiddleware::class, 'auth:'];

        $router = $this->router($aliases, ['partner' => $group], $priority);

        $byGroupName = $router->resolveMiddleware(['partner']);
        $byGroupContents = $router->resolveMiddleware($group);

        $route = new Route(['GET'], '/partner', [
            'middleware' => ['partner'],
            'uses' => fn () => 'ok',
        ]);
        $route->setRouter($router);
        $byRoute = $router->gatherRouteMiddleware($route);

        $this->assertSame($byGroupContents, $byGroupName);
        $this->assertSame($byRoute, $byGroupName);

        $this->assertSame([
            UnificationAuditMiddleware::class,
            UnificationAuthMiddleware::class,
            UnificationBindingMiddleware::class,
        ], $byGroupName);
    }

    public function testDuplicateSpellingsOfTheSameMiddlewareAreDeduplicated()
    {
        $router = $this->router(['auth' => UnificationAuthMiddleware::class], [], []);

        $this->assertSame(
            [UnificationAuthMiddleware::class],
            $router->resolveMiddleware(['auth', 'auth:', UnificationAuthMiddleware::class])
        );

        $this->assertSame([
            UnificationAuthMiddleware::class.':web',
            UnificationAuthMiddleware::class.':admin',
        ], $router->resolveMiddleware(['auth:web', 'auth:web', 'auth:admin']));
    }

    public function testStandaloneRouterSharesTheKernelsDefaultPriority()
    {
        $standaloneRouter = new Router(new Dispatcher);

        $this->assertSame(MiddlewarePriority::DEFAULT, $standaloneRouter->middlewarePriority);

        $router = new Router(new Dispatcher);
        $kernel = new Kernel(new Application, $router);

        $this->assertSame(MiddlewarePriority::DEFAULT, $kernel->getMiddlewarePriority());
        $this->assertSame(MiddlewarePriority::DEFAULT, $router->middlewarePriority);

        $middleware = [
            \Illuminate\Auth\Middleware\Authorize::class,
            \Illuminate\Auth\Middleware\Authenticate::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Session\Middleware\StartSession::class,
        ];

        $this->assertSame(
            (new Router(new Dispatcher))->resolveMiddleware($middleware),
            $router->resolveMiddleware($middleware)
        );

        $this->assertSame([
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\Auth\Middleware\Authenticate::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Auth\Middleware\Authorize::class,
        ], $router->resolveMiddleware($middleware));
    }

    public function testKernelPriorityInsertionMatchesConcreteClassesThroughHierarchy()
    {
        $router = new Router(new Dispatcher);
        $kernel = new Kernel(new Application, $router);

        $kernel->addToMiddlewarePriorityAfter(
            \Illuminate\Auth\Middleware\Authenticate::class,
            UnificationAuditMiddleware::class
        );

        $priority = $kernel->getMiddlewarePriority();

        $this->assertSame(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            $priority[5]
        );
        $this->assertSame(UnificationAuditMiddleware::class, $priority[6]);
        $this->assertSame($priority, $router->middlewarePriority);

        $beforeRouter = new Router(new Dispatcher);
        $beforeKernel = new Kernel(new Application, $beforeRouter);

        $beforeKernel->addToMiddlewarePriorityBefore(
            \Illuminate\Auth\Middleware\Authenticate::class,
            UnificationAuditMiddleware::class
        );

        $beforePriority = $beforeKernel->getMiddlewarePriority();

        $this->assertSame(UnificationAuditMiddleware::class, $beforePriority[5]);
        $this->assertSame(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            $beforePriority[6]
        );
    }

    public function testRouteMiddlewareGatheringReflectsLaterAdditions()
    {
        $router = $this->router();

        $route = new Route(['GET'], '/dynamic', [
            'middleware' => [UnificationAuditMiddleware::class],
            'uses' => fn () => 'ok',
        ]);
        $route->setRouter($router);

        $this->assertSame([UnificationAuditMiddleware::class], $route->gatherMiddleware());

        $route->middleware(UnificationAuthMiddleware::class);

        $this->assertSame([
            UnificationAuditMiddleware::class,
            UnificationAuthMiddleware::class,
        ], $route->gatherMiddleware());

        $this->assertSame([
            UnificationAuditMiddleware::class,
            UnificationAuthMiddleware::class,
        ], $router->gatherRouteMiddleware($route));
    }

    public function testNamedGroupChangesAfterFirstGatherTakeEffect()
    {
        $router = $this->router(
            ['auth' => UnificationAuthMiddleware::class],
            ['group' => [UnificationAuditMiddleware::class]]
        );

        $route = new Route(['GET'], '/group', [
            'middleware' => ['group'],
            'uses' => fn () => 'ok',
        ]);
        $route->setRouter($router);

        $this->assertSame([UnificationAuditMiddleware::class], $router->gatherRouteMiddleware($route));

        $router->pushMiddlewareToGroup('group', UnificationBindingMiddleware::class);

        $this->assertSame([
            UnificationAuditMiddleware::class,
            UnificationBindingMiddleware::class,
        ], $router->gatherRouteMiddleware($route));
    }

    public function testResolvedOrderIsTheOrderThatRuns()
    {
        UnificationExecutionLog::$order = [];

        $router = $this->router([
            'audit' => UnificationAuditMiddleware::class,
        ], [], [
            UnificationAuditMiddleware::class,
            UnificationBindingMiddleware::class,
        ]);

        $router->get('/run', [
            'middleware' => [UnificationBindingMiddleware::class, 'audit'],
            'uses' => fn () => 'ok',
        ]);

        $response = $router->dispatch(\Illuminate\Http\Request::create('/run', 'GET'));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['audit', 'binding'], UnificationExecutionLog::$order);
    }
}
