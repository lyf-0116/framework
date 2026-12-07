<?php

namespace Illuminate\Routing;

use Generator;

class MiddlewarePriority
{
    /**
     * The framework's default priority-sorted list of middleware.
     *
     * Forces the listed non-global middleware to always be in the given order.
     *
     * @var string[]
     */
    public const DEFAULT = [
        \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
        \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
        \Illuminate\Routing\Middleware\SubstituteBindings::class,
        \Illuminate\Auth\Middleware\Authorize::class,
    ];

    /**
     * Create a new middleware priority map.
     *
     * @param  array  $priority
     */
    public function __construct(protected array $priority = [])
    {
    }

    /**
     * Get the raw priority map.
     *
     * @return array
     */
    public function all(): array
    {
        return $this->priority;
    }

    /**
     * Set the priority map.
     *
     * @param  array  $priority
     * @return $this
     */
    public function set(array $priority): static
    {
        $this->priority = $priority;

        return $this;
    }

    /**
     * Get the priority index of the given middleware when it is in the map.
     *
     * The middleware is matched by its parameter-stripped name and, when that
     * name refers to a class, by any interface it implements or parent class
     * it extends. This makes aliases, class names and hierarchy spellings
     * resolve to the same priority position.
     *
     * @param  string  $middleware
     * @return int|null
     */
    public function indexOf(string $middleware): ?int
    {
        foreach ($this->names($middleware) as $name) {
            $priorityIndex = array_search($name, $this->priority);

            if ($priorityIndex !== false) {
                return $priorityIndex;
            }
        }

        return null;
    }

    /**
     * Resolve the middleware names to look for in the priority array.
     *
     * @param  string  $middleware
     * @return Generator<string>
     */
    public function names(string $middleware): Generator
    {
        [$stripped] = MiddlewareNameResolver::parse($middleware);

        yield $stripped;

        $interfaces = @class_implements($stripped);

        if ($interfaces !== false) {
            foreach ($interfaces as $interface) {
                yield $interface;
            }
        }

        $parents = @class_parents($stripped);

        if ($parents !== false) {
            foreach ($parents as $parent) {
                yield $parent;
            }
        }
    }

    /**
     * Calculate the insertion index for a middleware added relative to references.
     *
     * The reference middleware are located with the same name and hierarchy
     * matching used while sorting. Returns null when none of the references
     * are present in the priority map, in which case the middleware should be
     * appended.
     *
     * @param  array|string  $existing
     * @param  bool  $after
     * @return int|null
     */
    public function relativeIndex(array|string $existing, bool $after = true): ?int
    {
        $index = null;

        foreach ((array) $existing as $existingMiddleware) {
            if (! is_string($existingMiddleware)) {
                continue;
            }

            $middlewareIndex = $this->indexOf($existingMiddleware);

            if (is_null($middlewareIndex)) {
                continue;
            }

            if ($after && (is_null($index) || $middlewareIndex >= $index)) {
                $index = $middlewareIndex + 1;
            } elseif (! $after && (is_null($index) || $middlewareIndex < $index)) {
                $index = $middlewareIndex;
            }
        }

        return $index;
    }
}
