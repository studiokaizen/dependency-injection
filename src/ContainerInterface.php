<?php

namespace Zen\DependencyInjection;

use Zen\DependencyInjection\Exceptions\ContainerException;
use Zen\DependencyInjection\Exceptions\NotFoundException;

/**
 * Describes the interface of a service container.
 *
 * Covers the resolution primitives (get, has) and the application
 * lifecycle methods (register, boot). Registration details such as
 * singleton(), factory(), and extend() are concrete concerns and
 * belong on the Container class rather than this interface.
 *
 * @package Zen\DependencyInjection
 */
interface ContainerInterface
{
    /**
     * Resolves and returns the service bound to the given key.
     *
     * @param string $key The service identifier.
     *
     * @return mixed The resolved service.
     *
     * @throws NotFoundException  If no service is registered under the key.
     * @throws ContainerException If the service cannot be resolved (e.g. circular dependency).
     *
     * @example
     *   $db = $container->get('db');
     */
    public function get(string $key): mixed;

    /**
     * Returns whether a service has been registered under the given key.
     *
     * @param string $key The service identifier.
     *
     * @return bool True if the key is registered, false otherwise.
     *
     * @example
     *   if ($container->has('db')) {
     *       $db = $container->get('db');
     *   }
     */
    public function has(string $key): bool;

    /**
     * Registers a service provider and invokes its register() method.
     *
     * Providers must be registered before boot() is called.
     *
     * @param ServiceProviderInterface $provider The provider to register.
     *
     * @example
     *   $container->register(new DatabaseServiceProvider());
     *   $container->register(new CacheServiceProvider());
     *   $container->boot();
     */
    public function register(ServiceProviderInterface $provider): void;

    /**
     * Boots all registered providers by invoking their boot() methods
     * in registration order.
     *
     * Call this once after all providers have been registered. At this
     * point every binding is in place and providers may safely resolve
     * services from the container.
     *
     * @example
     *   $container->register(new DatabaseServiceProvider());
     *   $container->boot();
     */
    public function boot(): void;
}
