<?php

namespace Zen\DependencyInjection;

/**
 * Contract for service providers.
 *
 * Providers are loaded in two distinct phases:
 *
 *  1. register() — bind services into the container. Do not resolve any
 *     services here; sibling providers may not have run yet.
 *
 *  2. boot() — runs after every provider has been registered. All bindings
 *     are in place; safe to resolve services and wire dependencies together.
 *
 * The container is passed through each method rather than the constructor,
 * so providers are plain objects with no dependencies until activated.
 *
 * @package Zen\DependencyInjection
 *
 * @example
 *   class CacheServiceProvider extends ServiceProvider
 *   {
 *       public function register(ContainerInterface $container): void
 *       {
 *           $container->singleton('cache', fn() => new ArrayCache());
 *       }
 *
 *       public function boot(ContainerInterface $container): void
 *       {
 *           $container->get('cache')->warmUp();
 *       }
 *   }
 */
interface ServiceProviderInterface
{
    /**
     * Binds services into the container.
     *
     * Called before boot(). Do not call $container->get() here — sibling
     * providers may not have registered their services yet.
     *
     * @param ContainerInterface $container The application container.
     */
    public function register(ContainerInterface $container): void;

    /**
     * Bootstraps services after all providers have been registered.
     *
     * Safe to call $container->get() here — all bindings are in place.
     *
     * @param ContainerInterface $container The application container.
     */
    public function boot(ContainerInterface $container): void;
}
