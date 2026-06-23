<?php

namespace Zen\DependencyInjection;

use ArrayAccess;
use Closure;
use Zen\DependencyInjection\Exceptions\ContainerException;
use Zen\DependencyInjection\Exceptions\NotFoundException;

/**
 * Service container with singleton, factory, decorator, and protect support.
 *
 * Services are registered via set(), singleton(), factory(), instance(), or
 * protect() and resolved via get(). Closures are treated as service definitions
 * unless registered with protect(), in which case they are returned as-is.
 *
 * Implements ArrayAccess as a convenience shorthand. Array syntax uses set()
 * semantics — use the named methods to register factories, singletons, or
 * protected closures.
 *
 * @package Zen\DependencyInjection
 *
 * @example
 *   $container = new Container();
 *
 *   $container->singleton('db', function (ContainerInterface $c) {
 *       return new PDO($c->get('db.dsn'));
 *   });
 *
 *   $container->set('db.dsn', 'mysql:host=localhost;dbname=app');
 *
 *   $db = $container->get('db');
 */
class Container implements ContainerInterface, ArrayAccess
{
    /** @var array<string, mixed> Raw bindings — closures or plain values. */
    protected array $values = [];

    /** @var array<string, mixed> Cached singleton instances. */
    protected array $instances = [];

    /** @var array<string, true> Keys registered as factories (never cached). */
    protected array $factories = [];

    /** @var array<string, true> Keys registered as protected (closures stored as values). */
    protected array $protected = [];

    /** @var array<string, true> Services currently being resolved. */
    protected array $resolving = [];

    /** @var ServiceProviderInterface[] Registered providers, in registration order. */
    protected array $providers = [];

    /**
     * Registers a raw value or closure under the given key.
     *
     * Clears any cached singleton, factory flag, or protected flag previously
     * associated with the key. For closures, prefer singleton(), factory(), or
     * protect() — set() alone cannot distinguish between them.
     *
     * @param string $key   The service identifier.
     * @param mixed  $value A plain value or closure service definition.
     *
     * @example
     *   $container->set('db.dsn', 'mysql:host=localhost;dbname=app');
     *   $container->set('logger', fn() => new NullLogger());
     */
    public function set(string $key, mixed $value): void
    {
        unset($this->instances[$key], $this->factories[$key], $this->protected[$key]);
        $this->values[$key] = $value;
    }

    /**
     * Resolves and returns the service bound to the given key.
     *
     * Closures are invoked with the container as their only argument, unless
     * they are protected — in which case they are returned as-is.
     * Singleton results are cached after the first invocation.
     * Factory closures are invoked on every resolution.
     *
     * @param string $key The service identifier.
     *
     * @return mixed The resolved service.
     *
     * @throws NotFoundException  If no service is registered under the key.
     * @throws ContainerException If a circular dependency is detected.
     *
     * @example
     *   $db  = $container->get('db');     // singleton — same instance every time
     *   $req = $container->get('request'); // factory — new instance every time
     */
    public function get(string $key): mixed
    {
        if (!array_key_exists($key, $this->values)) {
            throw new NotFoundException(
                sprintf('Service "%s" is not defined.', $key)
            );
        }

        if (isset($this->resolving[$key])) {
            throw new ContainerException(
                sprintf('Circular dependency detected for "%s".', $key)
            );
        }

        $value = $this->values[$key];

        if (!$value instanceof Closure || isset($this->protected[$key])) {
            return $value;
        }

        $this->resolving[$key] = true;

        try {
            if (isset($this->factories[$key])) {
                return $value($this);
            }

            return $this->instances[$key] ??= $value($this);
        } finally {
            unset($this->resolving[$key]);
        }
    }

    /**
     * Registers a closure as a shared singleton service.
     *
     * The closure is invoked once on first resolution and its result cached.
     * Every subsequent call to get() returns the same instance.
     *
     * @param string  $key     The service identifier.
     * @param Closure $closure fn(ContainerInterface $container): mixed
     *
     * @example
     *   $container->singleton('db', function (ContainerInterface $c) {
     *       return new PDO($c->get('db.dsn'));
     *   });
     */
    public function singleton(string $key, Closure $closure): void
    {
        $this->set($key, $closure);
    }

    /**
     * Registers a closure as a factory service.
     *
     * The closure is invoked on every call to get(), producing a fresh
     * value each time. Nothing is cached.
     *
     * @param string  $key     The service identifier.
     * @param Closure $closure fn(ContainerInterface $container): mixed
     *
     * @example
     *   $container->factory('request', function (ContainerInterface $c) {
     *       return new Request($_SERVER);
     *   });
     */
    public function factory(string $key, Closure $closure): void
    {
        $this->set($key, $closure);
        $this->factories[$key] = true;
    }

    /**
     * Registers a pre-built object instance under the given key.
     *
     * Stores the instance in both the binding and singleton cache so it is
     * treated as an already-resolved singleton. The closure flags are cleared.
     *
     * @param string $key      The service identifier.
     * @param mixed  $instance The instance to store.
     *
     * @example
     *   $container->instance('logger', new FileLogger('/var/log/app.log'));
     *
     *   $container->get('logger') === $container->get('logger'); // true
     */
    public function instance(string $key, mixed $instance): void
    {
        unset($this->factories[$key], $this->protected[$key]);
        $this->values[$key]    = $instance;
        $this->instances[$key] = $instance;
    }

    /**
     * Stores a closure as a plain value rather than a service definition.
     *
     * The closure is never invoked by the container — get() returns it as-is.
     * Useful for storing callables, event handlers, or validator functions
     * that the caller intends to invoke directly.
     *
     * @param string  $key     The service identifier.
     * @param Closure $closure The closure to protect.
     *
     * @example
     *   $container->protect('hash', function (string $value): string {
     *       return password_hash($value, PASSWORD_BCRYPT);
     *   });
     *
     *   $hash = $container->get('hash'); // returns the Closure itself
     *   echo $hash('secret');            // invoke it yourself
     */
    public function protect(string $key, Closure $closure): void
    {
        $this->set($key, $closure);
        $this->protected[$key] = true;
    }

    /**
     * Decorates an existing service by wrapping its closure definition.
     *
     * The original closure is resolved first; its result is passed to the
     * decorator alongside the container. The singleton cache for this key
     * is cleared so the full decorator chain runs on the next resolution.
     *
     * Factory services remain factories after being extended — the decorator
     * runs on every resolution. Multiple calls to extend() stack decorators
     * in registration order.
     *
     * Note: $this->factories[$key] is intentionally not modified — the factory
     * flag survives the wrap so factory services remain factories after decoration.
     *
     * @param string  $key     The service identifier to decorate.
     * @param Closure $closure fn(mixed $service, ContainerInterface $container): mixed
     *
     * @throws NotFoundException  If no service is registered under the key.
     * @throws ContainerException If the binding is not a closure or is protected.
     *
     * @example
     *   $container->singleton('logger', fn() => new FileLogger('/var/log/app.log'));
     *
     *   $container->extend('logger', function ($logger, ContainerInterface $c) {
     *       return new TimestampLogger($logger);
     *   });
     *
     *   $container->get('logger'); // TimestampLogger wrapping FileLogger
     */
    public function extend(string $key, Closure $closure): void
    {
        if (!array_key_exists($key, $this->values)) {
            throw new NotFoundException(
                sprintf('Service "%s" is not defined.', $key)
            );
        }

        $service = $this->values[$key];

        if (!$service instanceof Closure) {
            throw new ContainerException(
                sprintf('Service "%s" cannot be extended.', $key)
            );
        }

        if (isset($this->protected[$key])) {
            throw new ContainerException(
                sprintf('Protected service "%s" cannot be extended.', $key)
            );
        }

        $this->values[$key] = function ($container) use ($service, $closure) {
            return $closure($service($container), $container);
        };

        // $this->factories[$key] is intentionally preserved so that factory
        // services remain factories after being decorated.
        unset($this->instances[$key]);
    }

    /**
     * Registers a service provider and invokes its register() method.
     *
     * Providers are stored in registration order so boot() can replay
     * them in the same sequence.
     *
     * @param ServiceProviderInterface $provider The provider to register.
     *
     * @example
     *   $container->register(new DatabaseServiceProvider());
     *   $container->register(new CacheServiceProvider());
     *   $container->boot();
     */
    public function register(ServiceProviderInterface $provider): void
    {
        $provider->register($this);

        $this->providers[] = $provider;
    }

    /**
     * Boots all registered providers in registration order.
     *
     * Call once after all providers have been registered. Each provider's
     * boot() method receives the container and may safely resolve services.
     *
     * @example
     *   $container->register(new DatabaseServiceProvider());
     *   $container->boot();
     */
    public function boot(): void
    {
        foreach ($this->providers as $provider) {
            $provider->boot($this);
        }
    }

    /**
     * Returns whether a service has been registered under the given key.
     *
     * @param string $key The service identifier.
     *
     * @return bool True if the key is registered, false otherwise.
     *
     * @example
     *   $container->has('db'); // true
     *   $container->has('missing'); // false
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }

    /**
     * Removes a service binding and all associated state.
     *
     * Clears the binding, any cached singleton instance, and the factory
     * and protected flags for the given key.
     *
     * @param string $key The service identifier.
     *
     * @example
     *   $container->forget('db');
     *   $container->has('db'); // false
     */
    public function forget(string $key): void
    {
        unset(
            $this->values[$key],
            $this->instances[$key],
            $this->factories[$key],
            $this->protected[$key]
        );
    }

    /**
     * Returns whether a key is registered in the container.
     *
     * Part of the ArrayAccess interface. Delegates to has().
     *
     * @param mixed $offset The key to check.
     *
     * @return bool
     */
    public function offsetExists(mixed $offset): bool
    {
        return is_string($offset) && array_key_exists($offset, $this->values);
    }

    /**
     * Resolves and returns a service by key.
     *
     * Part of the ArrayAccess interface. Delegates to get().
     *
     * @param mixed $offset The service identifier.
     *
     * @return mixed
     *
     * @throws ContainerException If the key is not a string.
     * @throws NotFoundException  If the key is not registered.
     */
    public function offsetGet(mixed $offset): mixed
    {
        if (!is_string($offset)) {
            throw new ContainerException('Container keys must be strings.');
        }

        return $this->get($offset);
    }

    /**
     * Registers a value under the given key using set() semantics.
     *
     * Part of the ArrayAccess interface. Delegates to set().
     *
     * Note: to register a factory, singleton, or protected closure,
     * use the named methods — factory(), singleton(), protect() — directly.
     *
     * @param mixed $offset The service identifier.
     * @param mixed $value  A plain value or closure definition.
     *
     * @throws ContainerException If the key is not a string.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (!is_string($offset)) {
            throw new ContainerException('Container keys must be strings.');
        }

        $this->set($offset, $value);
    }

    /**
     * Removes a service binding by key.
     *
     * Part of the ArrayAccess interface. Delegates to forget().
     *
     * @param mixed $offset The service identifier.
     *
     * @throws ContainerException If the key is not a string.
     */
    public function offsetUnset(mixed $offset): void
    {
        if (!is_string($offset)) {
            throw new ContainerException('Container keys must be strings.');
        }

        $this->forget($offset);
    }
}
